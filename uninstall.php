<?php
/**
 * Removes the plugin's settings and email log when it is deleted.
 *
 * @package Atheer_SMTP
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove the current site's data.
 */
function atheer_smtp_uninstall_site() {
	global $wpdb;

	delete_option( 'atheer_smtp_settings' );
	delete_option( 'atheer_smtp_db_version' );
	delete_option( 'atheer_smtp_oauth' );
	delete_option( 'atheer_smtp_alert_suppressed' );
	delete_transient( 'atheer_smtp_alert_throttle' );
	wp_clear_scheduled_hook( 'atheer_smtp_log_cleanup' );
	wp_clear_scheduled_hook( 'atheer_smtp_weekly_summary' );
	wp_unschedule_hook( 'atheer_smtp_retry' );
	wp_unschedule_hook( 'atheer_smtp_send_alert' );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQLPlaceholders.UnsupportedIdentifierPlaceholder -- Dropping our own table on uninstall.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'atheer_smtp_log' ) );
}

if ( is_multisite() ) {
	delete_site_option( 'atheer_smtp_network_settings' );
	delete_site_option( 'atheer_smtp_network_oauth' );

	$atheer_smtp_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $atheer_smtp_site_ids as $atheer_smtp_site_id ) {
		switch_to_blog( $atheer_smtp_site_id );
		atheer_smtp_uninstall_site();
		restore_current_blog();
	}
} else {
	atheer_smtp_uninstall_site();
}
