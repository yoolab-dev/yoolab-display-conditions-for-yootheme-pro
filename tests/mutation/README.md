# Mutation testing

The unit tests and the code have one author, so a green suite says little by itself. This check asks the other
question: **when the code is wrong, does a test fail?**

Pest changes one detail of the code at a time (a *mutant*: `>` becomes `>=`, a call is removed, a `return` comes too
early) and runs the tests that execute that line. A mutant no test notices *survived*: the suite would let that wrong
answer through. The **score** is the share of mutants that were noticed. Code that no test runs counts against it.

## Run it

```bash
composer mutate                                                                      # everything, about 20 seconds on 8 threads
tests/mutation/run.sh --path=modules/displayconditions/src/SourceErrors.php --min=0  # one class, while you write its tests
tests/mutation/run.sh --id=0d5e6da712b64a4b                                          # one mutant again, by the id printed with it
```

It needs PHP with a coverage driver (pcov). Where PHP has none, the script starts itself again in a PHP 8.4 container
(`Dockerfile`, built on first use on top of the lab's WordPress image). The container gets a copy of the repo, no
network and no privileges: a mutant is this plugin with a fault put in, and one of them can write or delete files. CI
installs pcov itself (job *Mutation tests*) and needs no container.

Mutated: `modules/displayconditions/src` (the core: which conditions count, how they combine, what happens when one
cannot be checked, the fields in the editor) and `modules/displayconditions-wordpress/src/Updates.php` (the update
notice). The adapters are tested against the CMSs' own code by PHPStan and on real sites (`tests/e2e/`), not here. A new
path goes into `paths` in `settings` **and** into `<source>` in `phpunit.xml`; without the second, every mutant in it
counts as not covered.

## The number

`min` in `settings` (beside `run.sh`) is the lowest score a run may have; below it the command fails. It only moves up:
raise it when the score has risen by a whole percent.

| Run | Mutants | Noticed | Survived | Not covered | Score |
|---|---|---|---|---|---|
| 2026-12-31, with the tests of `DecisionTest.php` | 572 | 542 | 25 | 5 | 94.76 % |
| 2026-12-31, with tests for the place of an item in a list and for settings that are an object | 572 | 544 | 23 | 5 | 95.10 % |

"Noticed" includes the mutants that made a test run forever and were stopped (2 in both runs).

What a survivor showed, now with its test: **a field that could not be read is known by its path without the place of
its item in the list** (`posts.author.image`, not `posts.3.author.image`). With that filter gone, "is empty" could have
shown an element nobody could check, and no test noticed.

## When the score falls

A change came in without a test that would notice it going wrong.

1. Read the list above the score: every survivor has its file and line, the change that was made, and an id.
2. For each one in the code you changed, write the test that fails with that change. Compare whole results (`toBe`):
   a look at one field lets output through that is wrong beside it.
3. A mutant that no input can tell from the code is *equivalent*. Add it to the list below, with the reason.
4. Never lower `min` to get a push through. If the score fell because code was removed, say so in the commit.

## Survivors that stay

**Not covered, 5.** All on lines PHP does not execute, constants: the list of extra conditions in `Slots` (3; a test
compares it value by value) and the size limit of the update file in `Updates` (2; tested through the code that reads
it). Pest reports a mutant there as not covered whatever the tests do.

**Survived, 23.** Read one by one on 2026-12-31:

| Where | Mutants | Why no input can tell them apart, or whose they are |
|---|---|---|
| `Translations::file()`, line 34 | 7 | The file with exactly the language's name is looked for first, then the first of the same language. Each language has one file today, so both ways end at the same one. A second file of one language (`pt_PT` beside `pt_BR`) needs a test here |
| `Translations::handle()`, line 18 | 1 | The cast of "no language" to an empty text. Without it PHP throws, `Guard` catches it, and nothing is loaded either way; it differs by a line in the log. No site is without a language |
| `ConditionTransform` lines 29, 104, 168, `Transforms` line 25, `EditorFields` line 86 | 5 | A default that is only compared with one word, or only asked whether it is a text |
| `ConditionTransform` line 85, 204, `SourceErrors` line 23 | 3 | `true` becomes `false` in a set of which only the keys are read |
| `ConditionTransform::valid()`, line 159, `Slots::at()`, line 72 | 2 | The question "is it an object" before `->name ?? null`, which says null for everything else |
| `ConditionTransform::problem()`, line 190 | 1 | `break` becomes `continue`: the value stays what it is, so each further step ends the same way |
| `EditorFields::fieldset()`, line 87 | 1 | A cast that matters only if YOOtheme gave a field attributes that are not a list |
| `Updates`, lines 50, 92 and 157 | 3 | A shared file with a shared test (the same in every Yoolab plugin; they change at the source, not here): two defaults that can never equal what they are compared with, and an `&&` after which `??` gives the same answer |

## Traps

- **Never pass `--processes`.** Pest hands it to the run of every mutant, PHPUnit refuses the unknown option, and a run
  that fails counts as a mutant noticed: 100 % of the covered code, meaning nothing. `--parallel` alone uses the CPUs
  the process may use.
- **Every test file must run alone.** `--parallel` gives each file its own process; a class or function defined in
  another test file is not there. Helpers shared by test files are in
  `tests/Support/`.
- **`composer mutate` has no time limit** (Composer stops other scripts after 300 seconds).
- Ids change with the path of the repo and with every edit of the file: they are good for one sitting.
