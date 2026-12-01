<?php
/**
 * Plugin Name: Chatty by PersonaliAI
 * Plugin URI: https://chatty.personaliai.com
 * Description: Adds the Chatty AI chatbot widget to your WordPress site. No code editing required — just paste your Bot ID.
 * Version: 1.3.0
 * Author: PersonaliAI
 * Author URI: https://personaliai.com
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: chatty-by-personaliai
 * Requires at least: 5.8
 * Requires PHP: 7.2
 *
 * @package Chatty_Widget
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // No direct access.
}

if ( ! defined( 'CHATTY_WIDGET_VERSION' ) ) {
	define( 'CHATTY_WIDGET_VERSION', '1.3.0' );
}
if ( ! defined( 'CHATTY_WIDGET_OPTION' ) ) {
	define( 'CHATTY_WIDGET_OPTION', 'chatty_widget_settings' );
}
if ( ! defined( 'CHATTY_WIDGET_DEFAULT_HOST' ) ) {
	define( 'CHATTY_WIDGET_DEFAULT_HOST', 'https://chatty.personaliai.com' );
}
if ( ! defined( 'CHATTY_WIDGET_SCRIPT_URL' ) ) {
	define( 'CHATTY_WIDGET_SCRIPT_URL', CHATTY_WIDGET_DEFAULT_HOST . '/widget.js' );
}
if ( ! defined( 'CHATTY_WIDGET_FILE' ) ) {
	define( 'CHATTY_WIDGET_FILE', __FILE__ );
}

if ( ! class_exists( 'Chatty_Widget_Plugin' ) ) {
	require_once __DIR__ . '/includes/class-chatty-widget-plugin.php';
}

add_action( 'plugins_loaded', array( 'Chatty_Widget_Plugin', 'instance' ) );
add_action( 'before_woocommerce_init', array( 'Chatty_Widget_Plugin', 'declare_woocommerce_compatibility' ) );
