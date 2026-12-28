<?php

declare(strict_types=1);

namespace DisplayConditions;

use YOOtheme\Builder;
use YOOtheme\Config;

return [
    'events' => [
        // Before YOOtheme sends its locales to the editor (priority -20).
        'customizer.init' => [Translations::class => ['@handle', -10]],
        // Runs only when the element types are sent to the editor.
        'builder.type' => [EditorFields::class => 'keepOnTransform'],
    ],

    'extend' => [
        Builder::class => static function (Builder $builder, callable $app): void {
            EditorFields::register($app(Config::class));

            // Appended, not placed at a fixed offset: another plugin may have moved YOOtheme's source transform.
            $builder->addTransform('preload', [ConditionTransform::class, 'preload']);
            $builder->addTransform('prerender', [ConditionTransform::class, 'prerender']);
        },
    ],
];
