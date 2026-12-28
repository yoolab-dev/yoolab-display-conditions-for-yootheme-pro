<?php

declare(strict_types=1);

use DisplayConditions\EditorFields;
use DisplayConditions\Translations;

it('picks the language file', function (string $locale, ?string $expected) {
    $file = Translations::file($locale);

    expect($file === null ? null : basename($file))->toBe($expected);
})->with([
    ['pt_BR', 'pt_BR.json'],
    ['pt-BR', 'pt_BR.json'],
    ['pt_PT', 'pt_BR.json'],
    ['de_DE_formal', 'de_DE.json'],
    ['fr', 'fr_FR.json'],
    ['en_US', null],
    ['nl_NL', null],
    ['../de', null],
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
