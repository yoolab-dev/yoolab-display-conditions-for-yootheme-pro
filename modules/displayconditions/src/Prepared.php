<?php

declare(strict_types=1);

namespace DisplayConditions;

/**
 * What preload() leaves for prerender() in the element's props. An object of this class cannot come from a saved
 * layout, so a layout cannot pretend that its conditions were prepared.
 */
final readonly class Prepared
{
    /** @param array<string, \stdClass> $conditions slot => YOOtheme's mapped field; empty = the element stays hidden */
    public function __construct(public string $mode, public array $conditions) {}
}
