<?php
/**
 * Plugin Name: Yoolab Display Conditions for YOOtheme Pro
 * Plugin URI: https://github.com/yoolab-dev/yoolab-display-conditions-for-yootheme-pro
 * Description: Several display conditions per element, combined with AND or OR, on YOOtheme Pro's own dynamic fields. Not affiliated with YOOtheme GmbH.
 * Version: {{VERSION}}
 * Author: Yoolab
 * Author URI: https://yoolab.dev
 * License: MIT
 * License URI: https://opensource.org/license/mit
 * Text Domain: yoolab-display-conditions-for-yootheme-pro
 * Domain Path: /languages
 * Requires at least: 7.2
 * Requires PHP: 8.4
 * Update URI: https://github.com/yoolab-dev/yoolab-display-conditions-for-yootheme-pro
 */

defined('ABSPATH') || exit();

// WordPress reads the .mo file of the exact language only: German (formal), Mexican Spanish and the like get ours.
add_filter('load_textdomain_mofile', static function ($file, $domain) {
    if ($domain !== 'yoolab-display-conditions-for-yootheme-pro' || !is_string($file) || is_file($file) || preg_match('/-(de|es|pt)_\w+\.mo$/D', $file, $language) !== 1) {
        return $file;
    }

    return __DIR__ . '/languages/yoolab-display-conditions-for-yootheme-pro-' . ['de' => 'de_DE', 'es' => 'es_ES', 'pt' => 'pt_BR'][$language[1]] . '.mo';
}, 10, 2);

// First and on its own, so a release that breaks can still be replaced from the dashboard. Not in a WordPress.org build.
if (is_file(__DIR__ . '/modules/displayconditions-wordpress/src/Updates.php')) {
    require_once __DIR__ . '/modules/displayconditions-wordpress/src/Updates.php';
    (new \DisplayConditions\Wordpress\Updates(
        plugin_basename(__FILE__),
        'https://github.com/yoolab-dev/yoolab-display-conditions-for-yootheme-pro',
        'yoolab-display-conditions-for-yootheme-pro',
        'Yoolab Display Conditions for YOOtheme Pro',
    ))->register();
}

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
add_action('after_setup_theme', function () {
    // YOOtheme Pro is not the active theme: stay inert, tell administrators why.
    if (!class_exists(\YOOtheme\Application::class, false)) {
        add_action('admin_notices', function () {
            if (current_user_can('activate_plugins')) {
                printf(
                    '<div class="notice notice-warning"><p>%s</p></div>',
                    esc_html__('Yoolab Display Conditions for YOOtheme Pro does nothing: YOOtheme Pro is not the active theme.', 'yoolab-display-conditions-for-yootheme-pro'),
                );
            }
        });

        return;
    }

    try {
        foreach (['autoload.php', 'bootstrap.php'] as $file) {
            // Requiring a missing file ends the request; no catch would see it.
            is_file(__DIR__ . '/modules/displayconditions/' . $file) || throw new \RuntimeException('Missing file: ' . $file);
        }
        require_once __DIR__ . '/modules/displayconditions/autoload.php';

        \YOOtheme\Application::getInstance()->load(__DIR__ . '/modules/displayconditions/bootstrap.php');
    } catch (\Throwable $e) {
        // A damaged installation: the site goes on without the plugin.
        error_log('displayconditions ' . json_encode(['event' => 'failed', 'level' => 'error', 'where' => 'boot', 'error' => $e::class, 'message' => $e->getMessage(), 'at' => basename($e->getFile()) . ':' . $e->getLine()], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
        // Nobody can check the extra conditions now, so their elements stay hidden. Self-contained: no class of ours can
        // be relied on here.
        \YOOtheme\Application::getInstance()->extend(\YOOtheme\Builder::class, static function (\YOOtheme\Builder $builder): void {
            $builder->addTransform('prerender', static function (object $node): ?bool {
                $source = $node->source ?? null;
                $props = $source instanceof \stdClass ? $source->props ?? null : null;
                if (!$props instanceof \stdClass || !isset($props->_condition, $props->_yoolab_condition_2)) {
                    return null;
                }
                $filters = $props->_condition instanceof \stdClass ? (array) ($props->_condition->filters ?? []) : [];

                return empty($filters['show_empty']) ? false : null; // "show only if empty": the extra ones do not count
            }, 0);
        });
        add_action('admin_notices', function () {
            if (current_user_can('activate_plugins')) {
                printf(
                    '<div class="notice notice-error"><p>%s</p></div>',
                    esc_html__('Yoolab Display Conditions could not start. Elements with more than one display condition stay hidden until it works again. The PHP error log has the reason; installing the plugin again usually repairs it.', 'yoolab-display-conditions-for-yootheme-pro'),
                );
            }
        });
    }
}, 20);
