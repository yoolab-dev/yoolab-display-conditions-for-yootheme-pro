<?php

declare(strict_types=1);

use DisplayConditions\EditorFields;
use DisplayConditions\Slots;

const NATIVE_FIELDS = [
    'condition' => ['label' => 'Condition', 'type' => 'select', 'enable' => '!show_empty'],
    'condition_value' => ['label' => 'Value', 'enable' => "!show_empty && \$match(condition, '=|<')"],
];

it('offers one field and one operator set per extra condition', function () {
    $fields = EditorFields::fieldset(NATIVE_FIELDS)['fields'];

    expect(array_keys($fields))->toBe([
        '_yoolab_condition_2_field', '_yoolab_condition_2_filters',
        '_yoolab_condition_3_field', '_yoolab_condition_3_filters',
        '_yoolab_condition_4_field', '_yoolab_condition_4_filters',
    ])
        ->and($fields['_yoolab_condition_3_field']['prop'])->toBe('_yoolab_condition_3')
        ->and($fields['_yoolab_condition_3_field']['show'])->toContain("'_yoolab_condition_2'");
});

it('asks for AND or OR once', function () {
    $fields = EditorFields::fieldset(NATIVE_FIELDS)['fields'];

    expect($fields['_yoolab_condition_2_filters']['fields'])->toHaveKey(Slots::MODE_FILTER)
        ->and($fields['_yoolab_condition_3_filters']['fields'])->not->toHaveKey(Slots::MODE_FILTER);
});

it('drops the "show only if empty" rule, which extra conditions do not have', function () {
    $operator = EditorFields::fieldset(NATIVE_FIELDS)['fields']['_yoolab_condition_2_filters']['fields']['_grid']['fields'];

    expect($operator['condition'])->not->toHaveKey('enable')
        ->and($operator['condition_value']['enable'])->toBe("\$match(condition, '=|<')");
});

it('makes our names known to element types with dynamic content only', function () {
    $with = EditorFields::keepOnTransform(['fields' => ['source' => [], 'content' => ['type' => 'editor']]]);
    $without = ['fields' => ['content' => ['type' => 'editor']]];

    expect(array_keys($with['fields']))->toBe(['source', 'content', ...Slots::EXTRA])
        ->and(EditorFields::keepOnTransform($without))->toBe($without);
});

it('never changes the names saved in layouts', function () {
    expect(Slots::EXTRA)->toBe(['_yoolab_condition_2', '_yoolab_condition_3', '_yoolab_condition_4'])
        ->and(Slots::MODE_FILTER)->toBe('yoolab_mode')
        ->and([Slots::ALL, Slots::ANY])->toBe(['all', 'any']);
});
