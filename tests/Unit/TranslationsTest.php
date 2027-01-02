<?php

declare(strict_types=1);

use DisplayConditions\EditorFields;
use DisplayConditions\Tests\Support\FakeConfig;
use DisplayConditions\Tests\Support\FakeTranslator;
use DisplayConditions\Tests\Support\LogFile;
use DisplayConditions\Translations;

require_once dirname(__DIR__) . '/Support/yootheme.php';

it('picks the language file', function (string $locale, ?string $expected) {
    $file = Translations::file($locale);

    expect($file === null ? null : basename($file))->toBe($expected);
})->with([
    ['pt_BR', 'pt_BR.json'],
    ['pt-BR', 'pt_BR.json'],
    ['pt_PT', 'pt_BR.json'],
    ['de_DE_formal', 'de_DE.json'],
    ['de-AT', 'de_DE.json'],
    ['es_MX', 'es_ES.json'],
    ['fr', 'fr_FR.json'],
    ['en_US', null],
    ['nl_NL', null],
    ['../de', null],
    ['de/../fr', null],
    ['d', null],
    ['DE', null],
    ['', null],
]);

it('translates every label in every language', function (string $file) {
    $texts = [];
    $native = ['condition' => [], 'condition_value' => []];
    foreach (EditorFields::fieldset($native)['fields'] as $field) {
        $mode = $field['fields']['yoolab_mode'] ?? [];
        array_push($texts, $field['label'] ?? null, $mode['label'] ?? null, $mode['description'] ?? null, ...array_keys($mode['options'] ?? []));
    }
    $texts = array_values(array_filter($texts));
    $translations = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);

    expect(array_keys($translations))->toEqualCanonicalizing($texts)
        ->and(array_filter($translations))->toHaveCount(count($texts));
})->with(glob(dirname(__DIR__, 2) . '/modules/displayconditions/languages/*.json') ?: []);

it('hands the language file to YOOtheme, then names the selects in that language', function (string $locale, array $files, string $name) {
    $native = 'builder.source.fields._sourceCondition.fields._sourceConditionArgs.fields._grid.fields';
    $config = new FakeConfig([$native => ['condition' => ['type' => 'select', 'label' => 'Condition'], 'condition_value' => []]]);
    EditorFields::register($config);
    $translator = new FakeTranslator($locale, ['Condition' => 'Condição']);
    (new Translations($translator, $config))->handle();

    expect(array_map(basename(...), $translator->files))->toBe($files)
        ->and($config->values['builder.source.fields._yoolabConditions']['fields']['_yoolab_condition_2_filters']['fields']['_grid']['fields']['condition']['attrs'])->toBe(['aria-label' => $name]);
})->with([
    'a language we have' => ['pt_BR', ['pt_BR.json'], 'Condição de Exibição 2: Condição'],
    'a language we do not have' => ['nl_NL', [], 'Display Condition 2: Condição'],
]);

it('leaves the editor alone after a fault, and says so in the log', function () {
    $log = new LogFile();
    try {
        $translator = new class implements YOOtheme\Translator {
            public function getLocale(): ?string
            {
                throw new RuntimeException('no locale');
            }

            public function addResource(string $resource, ?string $locale = null): static
            {
                return $this;
            }

            public function trans(string $id, array $parameters = [], ?string $locale = null): string
            {
                return $id;
            }
        };
        (new Translations($translator, new FakeConfig()))->handle();
        $lines = $log->lines();
    } finally {
        $log->close();
    }

    expect($lines)->toHaveCount(1)->and($lines[0])->toContain('"where":"translations"')->toContain('no locale');
});
