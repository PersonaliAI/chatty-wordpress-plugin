<?php
/**
 * PHPUnit bootstrap for the Chatty Widget plugin's unit tests.
 *
 * We do NOT load a full WordPress test environment here. Instead we:
 *  - autoload Composer deps (PHPUnit, Brain\Monkey, Mockery).
 *  - define the ABSPATH guard and plugin constants so the plugin class loads cleanly.
 *  - require the class file once so its methods can be exercised directly,
 *    with WordPress core functions mocked per-test via Brain\Monkey.
 *
 * @package Chatty_Widget
 */

require_once __DIR__ . '/../vendor/autoload.php';

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

if ( ! defined( 'CHATTY_WIDGET_OPTION' ) ) {
	define( 'CHATTY_WIDGET_OPTION', 'chatty_widget_settings' );
}

if ( ! defined( 'CHATTY_WIDGET_VERSION' ) ) {
	define( 'CHATTY_WIDGET_VERSION', '1.3.0' );
}

if ( ! defined( 'CHATTY_WIDGET_DEFAULT_HOST' ) ) {
	define( 'CHATTY_WIDGET_DEFAULT_HOST', 'https://chatty.personaliai.com' );
}

if ( ! defined( 'CHATTY_WIDGET_SCRIPT_URL' ) ) {
	define( 'CHATTY_WIDGET_SCRIPT_URL', CHATTY_WIDGET_DEFAULT_HOST . '/widget.js' );
}

if ( ! defined( 'CHATTY_WIDGET_FILE' ) ) {
	define( 'CHATTY_WIDGET_FILE', dirname( __DIR__ ) . '/chatty-by-personaliai/chatty-by-personaliai.php' );
}

require_once __DIR__ . '/../chatty-by-personaliai/includes/class-chatty-widget-plugin.php';
