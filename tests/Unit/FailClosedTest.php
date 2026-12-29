<?php

declare(strict_types=1);

use DisplayConditions\ConditionTransform;
use DisplayConditions\Prepared;
use DisplayConditions\Slots;
use DisplayConditions\SourceErrors;
use DisplayConditions\Transforms;

/** An element as YOOtheme decodes it, with a source. @param array<string, mixed> $props */
function bound(array $props, array $settings = []): stdClass
{
    return json_decode((string) json_encode(['type' => 'text', 'props' => (object) $settings, 'source' => ['query' => ['name' => 'post'], 'props' => $props]]));
}

/** @return array<string, mixed> */
function check(string $field, string $operator = '!', string $mode = 'all'): array
{
    return ['name' => $field, 'filters' => ['condition' => $operator, 'yoolab_mode' => $mode]];
}

/** What YOOtheme does between our two steps, for the operators "is empty" and "is not empty". @param array<string, mixed> $data */
function rendered(stdClass $node, array $data): bool
{
    $params = ['context' => 'render'];
    Transforms::preload($node, $params);
    foreach (get_object_vars($node->source->props) as $slot => $prop) {
        $value = $data;
        foreach (explode('.', $prop->name) as $part) {
            $value = $value[$part] ?? null;
        }
        $result = $prop->filters->condition === '!' ? empty($value) : !empty($value);
        if ($slot === Slots::NATIVE && !$result) {
            return false;
        }
        $node->props[$slot] = $result;
    }

    return Transforms::prerender($node, $params + ['data' => $data]) !== false;
}

beforeEach(function () {
    SourceErrors::reset();
    (new ReflectionProperty(ConditionTransform::class, 'logged'))->setValue(null, []);
    $this->file = (string) tempnam(sys_get_temp_dir(), 'displayconditions');
    ini_set('error_log', $this->file);
    $this->log = fn(): string => (string) file_get_contents($this->file);
});
afterEach(fn() => unlink($this->file));

it('takes an empty value for what it is', function (array $data) {
    expect(rendered(bound(['_condition' => check('title', '!!'), '_yoolab_condition_2' => check('image.url')]), ['title' => 'x'] + $data))->toBeTrue()
        ->and(($this->log)())->toBe('');
})->with([
    'no image' => [['image' => null]],
    'an image without address' => [['image' => ['url' => null]]],
    'an empty text' => [['image' => ['url' => '']]],
]);

it('does not let a field that is gone count as empty', function (array $data) {
    expect(rendered(bound(['_condition' => check('title', '!!'), '_yoolab_condition_2' => check('image.url')]), ['title' => 'x'] + $data))->toBeFalse()
        ->and(($this->log)())->toContain('no field \"image.url\"');
})->with([[[]], [['image' => []]]]);

it('checks YOOtheme\'s own condition too when others are combined with it', function () {
    expect(rendered(bound(['_condition' => check('gone'), '_yoolab_condition_2' => check('title', '!!')]), ['title' => 'x']))->toBeFalse();
});

it('lets another condition match when one cannot be checked, with OR', function () {
    $props = ['_condition' => check('gone'), '_yoolab_condition_2' => check('title', '!!', 'any')];

    expect(rendered(bound($props), ['title' => 'x']))->toBeTrue()
        ->and(rendered(bound($props), ['title' => '']))->toBeFalse();
});

it('does not let a field that failed count as empty', function (array $path, bool $shown) {
    SourceErrors::note([new class ($path) extends Exception {
        /** @param list<int|string> $path */
        public function __construct(private readonly array $path)
        {
            parent::__construct('secret');
        }

        /** @return list<int|string> */
        public function getPath(): array
        {
            return $this->path;
        }
    }]);

    expect(rendered(bound(['_condition' => check('title', '!!'), '_yoolab_condition_2' => check('image.url')]), ['title' => 'x', 'image' => null]))->toBe($shown)
        ->and(($this->log)())->not->toContain('secret');
})->with([
    'the field' => [['posts', 'customPosts', 3, 'image', 'url'], false],
    'what holds the field' => [['posts', 'customPosts', 3, 'image'], false],
    'another field' => [['posts', 'customPosts', 3, 'myimage'], true],
]);

it('accepts anything as an error list', function (mixed $errors) {
    SourceErrors::note($errors);
    expect(SourceErrors::has('title'))->toBeFalse()->and(($this->log)())->toBe('');
})->with([[null], [[null, 'x', new Exception()]]]);

it('logs a reason once, not once per item', function () {
    foreach (range(1, 3) as $_) {
        rendered(bound(['_condition' => check('title', '!!'), '_yoolab_condition_2' => check('gone')]), ['title' => 'x']);
    }
    expect(substr_count(($this->log)(), "\n"))->toBe(1);
});

it('hides an element whose saved condition is damaged and keeps it away from YOOtheme', function (string $slot, mixed $damaged) {
    $node = bound([$slot => $damaged] + ['_condition' => check('title', '!!'), '_yoolab_condition_2' => check('title', '!!')]);
    $params = ['context' => 'render'];
    Transforms::preload($node, $params);

    expect(get_object_vars($node->source->props))->toBe([])
        ->and(Transforms::prerender($node, $params + ['data' => ['title' => 'x']]))->toBeFalse()
        ->and(($this->log)())->toContain('is damaged');
})->with(['_condition', '_yoolab_condition_2'])->with([
    'a text' => ['title'],
    'a list as field' => [['name' => ['title']]],
    'a list as value' => [['name' => 'title', 'filters' => ['condition' => '~=', 'condition_value' => ['x']]]],
    'a list as operator' => [['name' => 'title', 'filters' => ['condition' => ['=']]]],
    'a text as filters' => [['name' => 'title', 'filters' => 'x']],
]);

it('does not believe a layout that says it was prepared', function (mixed $forged) {
    $node = bound(['_condition' => check('title', '!!'), '_yoolab_condition_2' => check('title')], [Slots::MODE => $forged]);

    expect(rendered($node, ['title' => 'x']))->toBeFalse();
})->with(['any', [['mode' => 'any', 'conditions' => []]]]);

it('hides an element that another plugin added after the conditions were prepared', function () {
    $node = (object) ['type' => 'text', 'props' => ['content' => 'x', '_yoolab_condition_2' => true]];

    expect(Transforms::prerender($node, []))->toBeFalse()->and(($this->log)())->toContain('without its conditions being prepared');
});

it('hides the element when YOOtheme mapped nothing for a source that is there', function () {
    $node = bound(['_condition' => check('a', '!!'), '_yoolab_condition_2' => check('b', '!!')]);
    $params = ['context' => 'render'];
    Transforms::preload($node, $params);

    expect(Transforms::prerender($node, $params))->toBeFalse();
});

it('hides only the elements with extra conditions after a fault of its own', function () {
    // Two objects PHP refuses to change make preload and prerender throw.
    $locked = new class {
        public readonly object $source;
        public readonly array $props;

        public function __construct()
        {
            $this->props = [Slots::MODE => new Prepared('any', [])];
        }
    };

    expect(Transforms::prerender($locked, []))->toBeFalse()->and(($this->log)())->toContain('"where":"prerender"')
        ->and(Transforms::prerender((object) ['type' => 'text', 'props' => ['content' => 'x']], []))->toBeNull();
});

it('closes an element for good', function () {
    $node = bound(['_condition' => check('a'), '_yoolab_condition_2' => check('b')], ['content' => 'x']);
    Slots::close($node);
    Transforms::preload($node, ['context' => 'render']);

    expect(Transforms::prerender($node, ['data' => ['a' => null, 'b' => null]]))->toBeFalse()->and(Slots::used($node))->toBeFalse();
});

it('starts only when all of its files are there', function () {
    $folder = dirname(__DIR__, 2) . '/modules/displayconditions';
    preg_match('/foreach \(\[(.*?)\] as/', (string) file_get_contents($folder . '/autoload.php'), $match);
    $files = array_map(static fn(string $file): string => "'" . basename($file, '.php') . "'", glob($folder . '/src/*.php') ?: []);

    expect($match[1])->toBe(implode(', ', $files));
});
