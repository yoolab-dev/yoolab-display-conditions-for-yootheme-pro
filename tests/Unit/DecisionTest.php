<?php

declare(strict_types=1);

use DisplayConditions\ConditionTransform;
use DisplayConditions\Prepared;
use DisplayConditions\Slots;
use DisplayConditions\SourceErrors;
use DisplayConditions\Tests\Support\LogFile;
use DisplayConditions\Transforms;

require_once dirname(__DIR__) . '/Support/elements.php';
require_once dirname(__DIR__) . '/Support/yootheme.php';

// The edges of the decision: what counts as a condition, what is known about a field, and the exact line in the log.

/** An element whose settings cannot be written the first $faults times, as after a fault of the plugin's own. */
final class FaultyElement extends stdClass
{
    public string $type = 'text';

    public mixed $props = ['content' => 'x'] {
        set(mixed $value) {
            if ($this->faults-- > 0) {
                throw new LogicException('injected');
            }
            $this->props = $value;
        }
    }

    public function __construct(public mixed $source, private int $faults = 1) {}
}

/** @param list<string> $path */
function sourceError(array $path): object
{
    return new class ($path) {
        /** @param list<string|int> $path */
        public function __construct(private readonly array $path) {}

        /** @return list<string|int> */
        public function getPath(): array
        {
            return $this->path;
        }
    };
}

function logged(string $reason): string
{
    return 'displayconditions {"event":"failed","level":"error","where":"condition","error":"UnexpectedValueException","message":"' . $reason . '. The condition counts as not met.","at":"ConditionTransform.php:';
}

beforeEach(function () {
    SourceErrors::reset();
    (new ReflectionProperty(ConditionTransform::class, 'logged'))->setValue(null, []);
    $this->log = new LogFile();
});
afterEach(fn() => $this->log->close());

it('reads what counts as a condition, and what the editor saves for "None"', function (mixed $second, array $left) {
    $node = bound(['content' => ['name' => 'title'], '_condition' => check('title', '!!'), '_yoolab_condition_2' => $second, '_yoolab_condition_3' => check('title', '!!')]);
    Transforms::preload($node, ['context' => 'render']);

    expect(array_keys(get_object_vars($node->source->props)))->toBe($left)->and($this->log->lines())->toBe([]);
})->with([
    'nothing' => [null, ['content', '_condition']],
    'an empty text' => ['', ['content', '_condition']],
    'an empty list' => [[], ['content', '_condition']],
    'an object without a field' => [new stdClass(), ['content', '_condition']],
    'a field without a name' => [['name' => ''], ['content', '_condition']],
    'a condition' => [check('title', '!!'), ['content', '_condition', '_yoolab_condition_2', '_yoolab_condition_3']],
]);

it('combines nothing with "show only if empty", and only with that', function (mixed $setting, bool $combined) {
    $node = bound(['_condition' => ['name' => 'title', 'filters' => ['condition' => '!!', 'show_empty' => $setting]], '_yoolab_condition_2' => check('title', '!!')]);
    Transforms::preload($node, ['context' => 'render']);

    expect(Slots::used($node))->toBe($combined)->and(Slots::pending($node))->toBe($combined);
})->with([[true, false], [1, false], [false, true], ['', true], [null, true]]);

it('accepts every shape of a condition that YOOtheme saves', function (mixed $filters, array $expected) {
    $node = bound(['_condition' => check('title', '!!'), '_yoolab_condition_2' => $filters === 'none' ? ['name' => 'title'] : ['name' => 'title', 'filters' => $filters]]);
    Transforms::preload($node, ['context' => 'render']);

    expect((array) $node->source->props->_yoolab_condition_2->filters)->toBe($expected)->and($this->log->lines())->toBe([]);
})->with([
    'no filters' => ['none', ['condition' => '!!']],
    'an empty list' => [[], ['condition' => '!!']],
    'only a mode' => [['yoolab_mode' => 'any'], ['yoolab_mode' => 'any', 'condition' => '!!']],
    'a number as value' => [['condition' => '>', 'condition_value' => 3], ['condition' => '>', 'condition_value' => 3]],
    'no value' => [['condition' => '!', 'condition_value' => null], ['condition' => '!', 'condition_value' => null]],
]);

it('names the damaged condition in one line', function () {
    Transforms::preload(bound(['_condition' => check('title', '!!'), '_yoolab_condition_2' => 'x']), ['context' => 'render']);

    expect($this->log->lines())->toHaveCount(1)->and($this->log->lines()[0])->toStartWith(logged('The saved condition _yoolab_condition_2 is damaged'));
});

it('names each field that is gone once, and each reason of its own', function () {
    foreach (['gone', 'gone', 'lost'] as $field) {
        rendered(bound(['_condition' => check('title', '!!'), '_yoolab_condition_2' => check($field)]), ['title' => 'x']);
    }
    $lines = $this->log->lines();

    expect($lines)->toHaveCount(2)
        ->and($lines[0])->toStartWith(logged('The dynamic content has no field \"gone\"'))
        ->and($lines[1])->toStartWith(logged('The dynamic content has no field \"lost\"'));
});

it('says which field could not be read', function () {
    SourceErrors::note([sourceError(['posts', 'image'])]);

    expect(rendered(bound(['_condition' => check('title', '!!'), '_yoolab_condition_2' => check('image')]), ['title' => 'x', 'image' => null]))->toBeFalse()
        ->and($this->log->lines()[0] ?? '')->toStartWith(logged('Reading the field \"image\" failed'));
});

it('says that an element came in unprepared', function () {
    Transforms::prerender((object) ['type' => 'text', 'props' => ['_yoolab_condition_4' => true]], []);

    expect($this->log->lines()[0] ?? '')->toStartWith(logged('An element was rendered without its conditions being prepared'));
});

it('knows the value of a field however YOOtheme names it', function (string $field, array $data, bool $shown) {
    expect(rendered(bound(['_condition' => check('title', '!!'), '_yoolab_condition_2' => check($field)]), ['title' => 'x'] + $data))->toBe($shown);
})->with([
    'a path three levels deep, empty' => ['a.b.c', ['a' => ['b' => ['c' => '']]], true],
    'a path that ends early in a text' => ['a.b.c', ['a' => ['b' => 'text']], true],
    'a path whose last step is gone' => ['a.b.c', ['a' => ['b' => ['d' => '']]], false],
    'a path whose second step is gone' => ['a.b.c', ['a' => ['x' => ['c' => '']]], false],
    'a name with a point in it' => ['a.b', ['a.b' => ''], true],
]);

it('counts a failed field only while it has no value', function (mixed $value, string $operator, bool $shown) {
    SourceErrors::note([sourceError(['posts', 'image'])]);

    expect(rendered(bound(['_condition' => check('title', '!!'), '_yoolab_condition_2' => check('image', $operator)]), ['title' => 'x', 'image' => $value]))->toBe($shown);
})->with([
    'another item has the value' => ['a.jpg', '!!', true],
    'another item has an empty text' => ['', '!', true],
    'no value' => [null, '!', false],
]);

it('knows a failed field by its whole path, whatever the place of its item in the list', function () {
    SourceErrors::note([sourceError(['posts', 3, 'author', 0, 'image'])]);

    expect(SourceErrors::has('posts.author.image'))->toBeTrue()->and(SourceErrors::has('author.image'))->toBeTrue();
});

it('decides about an element whose settings are an object, as in decoded JSON', function (mixed $result, bool $shown) {
    $node = bound(['_condition' => check('a', '!!'), '_yoolab_condition_2' => check('b', '!!')]);
    Transforms::preload($node, ['context' => 'render']);
    $node->props = (object) ($node->props + ['content' => 'x', '_yoolab_condition_2' => $result]);

    expect(Transforms::prerender($node, []) !== false)->toBe($shown)->and($node->props)->toBe(['content' => 'x']);
})->with([[true, true], [false, false]]);

it('finds an error on the field or on what holds it', function (string $field, bool $expected) {
    SourceErrors::note([sourceError(['posts', 'customPosts', 'author', 'image']), sourceError(['posts', 'title'])]);

    expect(SourceErrors::has($field))->toBe($expected);
})->with([
    ['image', true], ['author.image', true], ['author.image.url', true], ['author.image.url.x', true], ['title', true],
    ['image.author', true], ['author', false], ['author.name', false], ['age', false], ['subtitle', false], ['', false],
]);

it('hides an element with data of its own when YOOtheme mapped nothing', function () {
    $node = bound(['_condition' => check('a', '!!'), '_yoolab_condition_2' => check('b', '!!')]);
    unset($node->source->query);
    $node->source->data = new stdClass();
    Transforms::preload($node, ['context' => 'render']);

    expect(Transforms::prerender($node, []))->toBeFalse();
});

it('takes a result only when it is true', function (mixed $result, bool $shown) {
    $node = bound(['_condition' => check('a', '!!'), '_yoolab_condition_2' => check('b', '!!')]);
    Transforms::preload($node, ['context' => 'render']);
    $node->props['_yoolab_condition_2'] = $result;

    expect(Transforms::prerender($node, []) !== false)->toBe($shown);
})->with([[true, true], [false, false], [null, false], ['text', false], [1, false]]);

it('leaves the layout alone when nobody says it is rendered', function () {
    $node = bound(['_condition' => check('a'), '_yoolab_condition_2' => 'damaged', '_yoolab_condition_4' => check('d')]);
    $before = json_encode($node);
    Transforms::preload($node, []);

    expect(json_encode($node))->toBe($before)->and($this->log->lines())->toBe([]);
});

it('closes an element with extra conditions after a fault in preload, and no other', function (array $props, array $params, bool $closed) {
    // The setting is written only for an element with extra conditions, so the first case is the fault itself.
    $node = new FaultyElement(json_decode((string) json_encode(['props' => $props])));
    Transforms::preload($node, $params);

    expect(($node->props[Slots::MODE] ?? null) instanceof Prepared)->toBe($closed)
        ->and($closed ? Transforms::prerender($node, []) : false)->toBeFalse()
        ->and(count($this->log->lines()))->toBe($closed ? 1 : 0);
})->with([
    'extra conditions, rendered' => [['_condition' => check('a'), '_yoolab_condition_2' => check('b')], ['context' => 'render'], true],
    'extra conditions, in the editor' => [['_condition' => check('a'), '_yoolab_condition_2' => check('b')], ['context' => 'content'], false],
    'no extra conditions' => [['_condition' => check('a')], ['context' => 'render'], false],
]);

it('closes an element whatever its settings and its source are', function (mixed $props, mixed $source, array $settings) {
    $node = (object) ['type' => 'text', 'props' => $props, 'source' => $source];
    Slots::close($node);

    expect($node->props[Slots::MODE])->toEqual(new Prepared('all', []))
        ->and(array_diff_key($node->props, [Slots::MODE => true]))->toBe($settings)
        ->and($node->source)->toEqual($source instanceof stdClass ? (object) (['props' => new stdClass()] + (array) $source) : $source)
        ->and(Slots::pending($node))->toBeTrue()
        ->and(Transforms::prerender($node, []))->toBeFalse();
})->with([
    'an object' => [(object) ['content' => 'x'], (object) ['query' => 1, 'props' => (object) ['_condition' => 1]], ['content' => 'x']],
    'a list that says it was prepared' => [['content' => 'x', Slots::MODE => 'any'], null, ['content' => 'x']],
    'nothing' => [null, 'x', []],
]);
