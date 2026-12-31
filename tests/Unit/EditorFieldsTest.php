<?php

declare(strict_types=1);

use DisplayConditions\EditorFields;
use DisplayConditions\Slots;
use DisplayConditions\Tests\Support\FakeConfig;
use DisplayConditions\Tests\Support\FakeTranslator;
use DisplayConditions\Tests\Support\LogFile;

require_once dirname(__DIR__) . '/Support/yootheme.php';

const NATIVE_FIELDS = [
    'condition' => ['label' => 'Condition', 'type' => 'select', 'enable' => '!show_empty'],
    'condition_value' => ['label' => 'Value', 'enable' => "!show_empty && \$match(condition, '=|<')"],
];
const NATIVE_PATH = 'builder.source.fields._sourceCondition.fields._sourceConditionArgs.fields._grid.fields';
const OUR_PATH = 'builder.source.fields._yoolabConditions';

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

it('builds the whole fieldset, value by value', function () {
    $prop = static fn(string $slot): string => "yootheme.builder.helpers.Source.getProp(this.node, '{$slot}')";
    $show = static fn(string $before): string => $prop($before) . '.name && !' . $prop('_condition') . '.filters.show_empty';
    $grid = static fn(int $number): array => ['type' => 'grid', 'width' => '1-2', 'fields' => [
        'condition' => ['label' => 'Condition', 'type' => 'select', 'attrs' => ['aria-label' => "Display Condition {$number}: Condition"]],
        'condition_value' => ['label' => 'Value', 'enable' => "\$match(condition, '=|<')"],
    ]];
    $field = static fn(int $number, string $before): array => [
        'label' => "Display Condition {$number}", 'prop' => "_yoolab_condition_{$number}", 'type' => 'source-prop-select', 'show' => $show($before),
    ];
    $filters = static fn(int $number, string $before, array $more = []): array => [
        'type' => 'source-prop-filters', 'prop' => "_yoolab_condition_{$number}", 'fields' => ['_grid' => $grid($number)] + $more,
        'show' => $show($before) . ' && ' . $prop("_yoolab_condition_{$number}") . '.name',
    ];

    expect(EditorFields::fieldset(NATIVE_FIELDS))->toBe([
        'type' => 'fields',
        'fields' => [
            '_yoolab_condition_2_field' => $field(2, '_condition'),
            '_yoolab_condition_2_filters' => $filters(2, '_condition', ['yoolab_mode' => [
                'label' => 'Combine Conditions',
                'attrs' => ['aria-label' => 'Combine Conditions'],
                'description' => 'Applies to all display conditions of this element. They are checked after the items are loaded, so a list can show fewer items than its limit.',
                'type' => 'select',
                'default' => 'all',
                'options' => ['All conditions must match (AND)' => 'all', 'Any condition can match (OR)' => 'any'],
            ]]),
            '_yoolab_condition_3_field' => $field(3, '_yoolab_condition_2'),
            '_yoolab_condition_3_filters' => $filters(3, '_yoolab_condition_2'),
            '_yoolab_condition_4_field' => $field(4, '_yoolab_condition_3'),
            '_yoolab_condition_4_filters' => $filters(4, '_yoolab_condition_3'),
        ],
        'show' => 'yootheme.builder.helpers.Source.getSourceField(this.builder.path(this.node))',
    ]);
});

it('names a select and leaves every other field to YOOtheme', function (mixed $native, mixed $expected) {
    expect(EditorFields::fieldset(['x' => $native])['fields']['_yoolab_condition_4_filters']['fields']['_grid']['fields'])->toBe(['x' => $expected]);
})->with([
    'a select keeps its other attributes' => [
        ['type' => 'select', 'label' => 'A', 'attrs' => ['class' => 'x', 'aria-label' => 'old']],
        ['type' => 'select', 'label' => 'A', 'attrs' => ['aria-label' => 'Display Condition 4: A', 'class' => 'x']],
    ],
    'a select without a label' => [['type' => 'select'], ['type' => 'select']],
    'a text field' => [['type' => 'text', 'label' => 'A'], ['type' => 'text', 'label' => 'A']],
    'a field without a type' => [['label' => 'A'], ['label' => 'A']],
    'the name of a field somewhere else' => ['name', 'name'],
]);

it('registers the fieldset beside YOOtheme\'s own', function () {
    $config = new FakeConfig([NATIVE_PATH => NATIVE_FIELDS]);
    EditorFields::register($config);

    expect($config->values)->toBe([NATIVE_PATH => NATIVE_FIELDS, OUR_PATH => EditorFields::fieldset(NATIVE_FIELDS)]);
});

it('offers nothing when YOOtheme changed its own condition, and tells the owner in the editor only', function (mixed $native, array $site, array $log) {
    $file = new LogFile();
    try {
        $config = new FakeConfig([NATIVE_PATH => $native] + $site);
        EditorFields::register($config);
        EditorFields::translate($config, new FakeTranslator('de_DE'));
        $lines = $file->lines();
    } finally {
        $file->close();
    }

    expect($config->values)->not->toHaveKey(OUR_PATH)->and($lines)->toBe($log);
})->with([
    'no operator' => [['condition_value' => []], ['app.isCustomizer' => true, 'theme.version' => '5.1.0-beta.4'], ['event=displayconditions.native_fields_missing level=WARN theme=5.1.0-beta.4']],
    'no value' => [['condition' => []], ['app.isCustomizer' => true, 'theme.version' => '5.0.61'], ['event=displayconditions.native_fields_missing level=WARN theme=5.0.61']],
    'something else' => ['x', ['app.isCustomizer' => true], ['event=displayconditions.native_fields_missing level=WARN theme=unknown']],
    'a version that is no version' => [null, ['app.isCustomizer' => true, 'theme.version' => "5.0\nforged"], ['event=displayconditions.native_fields_missing level=WARN theme=unknown']],
    'a version longer than any' => [null, ['app.isCustomizer' => true, 'theme.version' => str_repeat('5', 33)], ['event=displayconditions.native_fields_missing level=WARN theme=unknown']],
    'the longest version' => [null, ['app.isCustomizer' => true, 'theme.version' => str_repeat('5', 32)], ['event=displayconditions.native_fields_missing level=WARN theme=' . str_repeat('5', 32)]],
    'a visitor\'s page' => [null, ['theme.version' => '5.0.61'], []],
]);

it('names the selects in the administrator\'s language', function () {
    $config = new FakeConfig([NATIVE_PATH => NATIVE_FIELDS]);
    EditorFields::register($config);
    $english = $config->values[OUR_PATH];
    EditorFields::translate($config, new FakeTranslator('de_DE', ['Condition' => 'Bedingung', 'Display Condition 3' => 'Anzeige Bedingung 3', 'Combine Conditions' => 'Bedingungen kombinieren']));
    $fields = $config->values[OUR_PATH]['fields'];

    expect($fields['_yoolab_condition_3_filters']['fields']['_grid']['fields']['condition']['attrs']['aria-label'])->toBe('Anzeige Bedingung 3: Bedingung')
        ->and($fields['_yoolab_condition_2_filters']['fields']['yoolab_mode']['attrs']['aria-label'])->toBe('Bedingungen kombinieren')
        // YOOtheme translates the labels itself, in the browser: they stay as they are.
        ->and($fields['_yoolab_condition_2_filters']['fields']['yoolab_mode']['label'])->toBe('Combine Conditions')
        ->and($fields['_yoolab_condition_3_field'])->toBe($english['fields']['_yoolab_condition_3_field']);
});

it('keeps the names of an element type that already knows them', function () {
    $type = ['name' => 'x', 'fields' => ['source' => [], '_yoolab_condition_2' => ['type' => 'text']]];

    expect(EditorFields::keepOnTransform($type))->toBe(['name' => 'x', 'fields' => ['source' => [], '_yoolab_condition_2' => ['type' => 'text'],
        '_yoolab_condition_3' => ['type' => 'hidden'], '_yoolab_condition_4' => ['type' => 'hidden']]])
        ->and(EditorFields::keepOnTransform(['fields' => 'x']))->toBe(['fields' => 'x'])
        ->and(EditorFields::keepOnTransform([]))->toBe([]);
});
