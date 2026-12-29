<?php

declare(strict_types=1);

namespace DisplayConditions;

/**
 * What YOOtheme calls for each element. After a fault of ours an element with extra conditions stays hidden, because
 * nobody checked it; every other element is left alone.
 */
final class Transforms
{
    /**
     * @param \stdClass $node
     * @param array<mixed> $params
     */
    public static function preload(object $node, array $params): void
    {
        $done = Guard::run('preload', static function () use ($node, $params): true {
            ConditionTransform::preload($node, $params);

            return true;
        }, false);

        if (!$done && ($params['context'] ?? '') === 'render' && Slots::used($node)) {
            Slots::close($node);
        }
    }

    /**
     * @param \stdClass $node
     * @param array<mixed> $params
     *
     * @return false|null false removes the element
     */
    public static function prerender(object $node, array $params): ?bool
    {
        $closed = Slots::pending($node) ? false : null;

        return Guard::run('prerender', static fn(): ?bool => ConditionTransform::prerender($node, $params), $closed);
    }
}
