<?php

declare(strict_types=1);

use DisplayConditions\Slots;
use DisplayConditions\Transforms;

// Elements with conditions, and what YOOtheme does with them between the plugin's two steps. Here and not in a test file,
// because a mutation run loads each test file alone.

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
