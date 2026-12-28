<?php

declare(strict_types=1);

use DisplayConditions\ConditionTransform;
use DisplayConditions\Slots;

/** @param array<string, mixed> $props */
function element(array $props): object
{
    return (object) ['type' => 'headline', 'props' => ['title_element' => 'h2'], 'source' => json_decode((string) json_encode(['props' => $props]))];
}

/** @return array<string, mixed> */
function condition(string $field, ?string $mode = null, ?string $operator = '='): array
{
    return ['name' => $field, 'filters' => array_filter(['condition' => $operator, Slots::MODE_FILTER => $mode], is_string(...))];
}

/**
 * Preload, then what YOOtheme does with the mapped fields (`_condition` false hides the element, any other result is
 * written to the props), then prerender. Returns whether the element is shown.
 *
 * @param array<string, bool> $results per field
 */
function shown(object $node, array $results): bool
{
    $params = ['context' => 'render'];
    ConditionTransform::preload($node, $params);
    foreach (get_object_vars($node->source->props) as $slot => $prop) {
        if ($slot === Slots::NATIVE && !$results[$prop->name]) {
            return false;
        }
        $node->props[$slot] = $results[$prop->name];
    }

    return ConditionTransform::prerender($node, $params) !== false;
}

it('combines two conditions', function (?string $mode, bool $a, bool $b, bool $expected) {
    $node = element(['_condition' => condition('a'), '_yoolab_condition_2' => condition('b', $mode)]);

    expect(shown($node, ['a' => $a, 'b' => $b]))->toBe($expected);
})->with([
    'AND by default, both' => [null, true, true, true],
    'AND by default, one' => [null, true, false, false],
    'AND, both' => ['all', true, true, true],
    'AND, first only' => ['all', true, false, false],
    'AND, second only' => ['all', false, true, false],
    'OR, both' => ['any', true, true, true],
    'OR, first only' => ['any', true, false, true],
    'OR, second only' => ['any', false, true, true],
    'OR, none' => ['any', false, false, false],
    'an unknown mode means AND' => ['xor', true, false, false],
]);

it('uses every condition, up to four', function (string $mode, array $results, bool $expected) {
    $node = element([
        '_condition' => condition('a'),
        '_yoolab_condition_2' => condition('b', $mode),
        '_yoolab_condition_3' => condition('c'),
        '_yoolab_condition_4' => condition('d'),
    ]);

    expect(shown($node, array_combine(['a', 'b', 'c', 'd'], $results)))->toBe($expected);
})->with([
    ['all', [true, true, true, true], true],
    ['all', [true, true, true, false], false],
    ['any', [false, false, false, true], true],
    ['any', [false, false, false, false], false],
]);

it('leaves an element without extra conditions alone', function (array $props) {
    $node = element($props);
    $before = json_encode($node);
    $params = ['context' => 'render'];

    ConditionTransform::preload($node, $params);

    expect(json_encode($node))->toBe($before)
        ->and(ConditionTransform::prerender($node, $params))->toBeNull();
})->with([
    'no condition' => [['content' => ['name' => 'title']]],
    'only YOOtheme\'s' => [['_condition' => condition('a')]],
]);

it('ignores extra conditions the editor does not show', function (array $props, array $left) {
    $node = element($props);
    $params = ['context' => 'render'];

    ConditionTransform::preload($node, $params);

    expect(array_keys(get_object_vars($node->source->props)))->toBe($left)
        ->and($node->props)->not->toHaveKey(Slots::MODE);
})->with([
    'YOOtheme\'s condition was removed' => [['content' => ['name' => 'title'], '_yoolab_condition_2' => condition('b')], ['content']],
    'the second was removed, the third stayed' => [['_condition' => condition('a'), '_yoolab_condition_3' => condition('c')], ['_condition']],
    'show only if empty' => [['_condition' => ['name' => 'a', 'filters' => ['show_empty' => true]], '_yoolab_condition_2' => condition('b')], ['_condition']],
]);

it('adds the default operator the editor does not save', function () {
    $node = element(['_condition' => ['name' => 'a'], '_yoolab_condition_2' => ['name' => 'b', 'filters' => [Slots::MODE_FILTER => 'any']]]);
    $params = ['context' => 'render'];

    ConditionTransform::preload($node, $params);

    expect($node->source->props->{Slots::FIRST}->filters->condition)->toBe('!!')
        ->and($node->source->props->_yoolab_condition_2->filters->condition)->toBe('!!');
});

it('gives the editor the saved layout unchanged', function () {
    $node = element(['_condition' => condition('a'), '_yoolab_condition_2' => condition('b', 'any'), '_yoolab_condition_4' => condition('d')]);
    $before = json_encode($node);
    $params = ['context' => 'content'];

    ConditionTransform::preload($node, $params);

    expect(json_encode($node))->toBe($before);
});

it('gives the same result when it runs twice', function (string $mode, bool $expected) {
    $node = element(['_condition' => condition('a'), '_yoolab_condition_2' => condition('b', $mode)]);
    $params = ['context' => 'render'];
    ConditionTransform::preload($node, $params);

    expect(shown($node, ['a' => false, 'b' => true]))->toBe($expected);
})->with([['any', true], ['all', false]]);

it('shows the element when YOOtheme checked nothing, as YOOtheme does', function (string $mode) {
    $node = element(['_condition' => condition('a'), '_yoolab_condition_2' => condition('b', $mode)]);
    $params = ['context' => 'render'];
    ConditionTransform::preload($node, $params);

    expect(ConditionTransform::prerender($node, $params))->toBeNull()
        ->and($node->props)->toBe(['title_element' => 'h2']);
})->with(['all', 'any']);

it('leaves none of its names in the element settings', function () {
    $node = element(['_condition' => condition('a'), '_yoolab_condition_2' => condition('b', 'any')]);
    shown($node, ['a' => false, 'b' => true]);

    expect($node->props)->toBe(['title_element' => 'h2']);
});

it('accepts nodes without a source or settings', function (object $node) {
    $params = ['context' => 'render'];
    ConditionTransform::preload($node, $params);

    expect(ConditionTransform::prerender($node, $params))->toBeNull();
})->with([
    [(object) ['type' => 'row']],
    [(object) ['type' => 'text', 'source' => (object) []]],
    [(object) ['type' => 'text', 'source' => (object) ['props' => []]]],
]);
