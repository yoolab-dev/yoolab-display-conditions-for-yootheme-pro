<?php

declare(strict_types=1);

namespace DisplayConditions;

use YOOtheme\Builder;
use YOOtheme\Config;

// Loaded inside WordPress or Joomla only.
if (!defined('ABSPATH')) {
    defined('_JEXEC') || exit;
}

return [
    'events' => [
        // After YOOtheme loaded its own language (priority 0), before it sends the element types and the languages to the
        // editor (-10 and -20).
        'customizer.init' => [Translations::class => ['@handle', -5]],
        // Runs only when the element types are sent to the editor.
        'builder.type' => [EditorFields::class => 'keepOnTransform'],
        // Runs while YOOtheme reads the fields, so before prerender asks.
        'source.error' => [SourceErrors::class => 'note'],
    ],

    'extend' => [
        Builder::class => static function (Builder $builder, callable $app): void {
            // Appended, not placed at a fixed offset: another plugin may have moved YOOtheme's source transform.
            $builder->addTransform('preload', [Transforms::class, 'preload']);
            $builder->addTransform('prerender', [Transforms::class, 'prerender']);

            Guard::run('editor fields', static function () use ($app): void {
                $config = $app(Config::class);
                if ($config instanceof Config) {
                    EditorFields::register($config);
                }
            });
        },
    ],
];
