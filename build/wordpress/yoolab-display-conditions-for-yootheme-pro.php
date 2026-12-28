<?php
/**
 * Plugin Name: Yoolab Display Conditions for YOOtheme Pro
 * Plugin URI: https://github.com/yoolab-dev/yoolab-display-conditions-for-yootheme-pro
 * Description: Several display conditions per element, combined with AND or OR, on YOOtheme Pro's own dynamic fields. Not affiliated with YOOtheme GmbH.
 * Version: {{VERSION}}
 * Author: Lucas C.S.
 * Author URI: https://github.com/lucascouts
 * License: MIT
 * Text Domain: yoolab-display-conditions-for-yootheme-pro
 * Requires at least: 6.4
 * Requires PHP: 8.3
 */

defined('ABSPATH') || exit();

use YOOtheme\Application;

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
add_action('after_setup_theme', function () {
    // YOOtheme Pro is not the active theme: stay inert, tell administrators why.
    if (!class_exists(Application::class, false)) {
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

    require_once __DIR__ . '/modules/displayconditions/autoload.php';

    Application::getInstance()->load(__DIR__ . '/modules/displayconditions/bootstrap.php');
}, 20);
