<?php

declare(strict_types=1);

// Loaded inside WordPress or Joomla only.
if (!defined('ABSPATH')) {
    defined('_JEXEC') || exit;
}

// The packages have no third-party code, so this replaces Composer's vendor/ folder.
spl_autoload_register(static function (string $class): void {
    $prefix = 'DisplayConditions\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

// All of it or nothing: an update that stopped halfway leaves files out or cuts them short. The entry files catch this
// and hide the elements whose conditions cannot be checked.
foreach (['ConditionTransform', 'EditorFields', 'Guard', 'Prepared', 'Slots', 'SourceErrors', 'Transforms', 'Translations'] as $name) {
    class_exists('DisplayConditions\\' . $name) || throw new RuntimeException("Missing file: {$name}.php");
}
