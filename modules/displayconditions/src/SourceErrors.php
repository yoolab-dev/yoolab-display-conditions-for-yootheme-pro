<?php

declare(strict_types=1);

namespace DisplayConditions;

/**
 * Fields that failed while YOOtheme read them. YOOtheme turns a failure into an empty value, and "is empty" would then
 * show an element nobody could check.
 */
final class SourceErrors
{
    /** @var array<string, true> field paths without list positions, such as "posts.customPosts.title" */
    private static array $paths = [];

    /** Listener of YOOtheme's "source.error". */
    public static function note(mixed $errors): void
    {
        Guard::run('source errors', static function () use ($errors): void {
            foreach (is_iterable($errors) ? $errors : [] as $error) {
                $path = is_object($error) && method_exists($error, 'getPath') ? $error->getPath() : null;
                if (is_array($path)) {
                    self::$paths[implode('.', array_filter($path, is_string(...)))] = true;
                }
            }
        });
    }

    /** Errs on the safe side: the same field of another item or source counts too. Ask only about empty values. */
    public static function has(string $field): bool
    {
        foreach (self::$paths as $path => $_) {
            for ($part = $field; $part !== ''; $part = substr($part, 0, (int) strrpos($part, '.'))) {
                if (str_ends_with(".{$path}", ".{$part}")) {
                    return true;
                }
            }
        }

        return false;
    }

    public static function reset(): void
    {
        self::$paths = [];
    }
}
