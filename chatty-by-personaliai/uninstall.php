<?php
/**
 * Fired when the plugin is uninstalled via the Plugins screen.
 *
 * Removes plugin settings on single-site installs and across every site in
 * a WordPress multisite network.
 *
 * @package Chatty_Widget
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( is_multisite() ) {
	$chatty_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( $chatty_site_ids as $chatty_site_id ) {
		switch_to_blog( (int) $chatty_site_id );
		delete_option( 'chatty_widget_settings' );
		restore_current_blog();
	}

	delete_site_option( 'chatty_widget_settings' );
} else {
	delete_option( 'chatty_widget_settings' );
}
