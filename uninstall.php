<?php
/**
 * Removes the plugin's settings when it is deleted.
 *
 * @package Atheer_SMTP
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'atheer_smtp_settings' );

if ( is_multisite() ) {
	delete_site_option( 'atheer_smtp_network_settings' );

	$atheer_smtp_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $atheer_smtp_site_ids as $atheer_smtp_site_id ) {
		delete_blog_option( $atheer_smtp_site_id, 'atheer_smtp_settings' );
	}
}
