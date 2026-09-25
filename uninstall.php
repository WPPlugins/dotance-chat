<?php
/**
 * Uninstall: remove every trace of Dotance Chat.
 *
 * Runs only when the user deletes the plugin, never on deactivation.
 *
 * @package Dotance_Chat
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Drop the tables and delete the options for the current site.
 */
function dotance_chat_uninstall_site() {
	global $wpdb;

	// Askora until 3.2.0, Sitereply until 3.3.0: a site that never got as far as a
	// rename migration is still carrying that name's tables, options and events.
	$prefixes = array( 'dotance_chat_', 'askora_', 'sitereply_' );
	$options  = array();

	foreach ( $prefixes as $prefix ) {
		foreach ( array( 'chunks', 'conversations', 'leads', 'pins' ) as $name ) {
			$table = $wpdb->prefix . $prefix . $name;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall removes the plugin's own tables; names are built from the WP prefix.
			$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" );
		}

		foreach ( array( 'index_pending_event', 'prune_log_event', 'license_check' ) as $hook ) {
			wp_clear_scheduled_hook( $prefix . $hook );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall cleanup; no core API for prefix deletes.
		$found = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options}
				 WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( $prefix ) . '%',
				$wpdb->esc_like( '_transient_' . $prefix ) . '%',
				$wpdb->esc_like( '_transient_timeout_' . $prefix ) . '%'
			)
		);

		$options = array_merge( $options, $found );
	}

	foreach ( $options as $option ) {
		delete_option( $option );
	}
}

if ( is_multisite() ) {
	$dotance_chat_sites = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );

	foreach ( $dotance_chat_sites as $dotance_chat_site_id ) {
		switch_to_blog( (int) $dotance_chat_site_id );
		dotance_chat_uninstall_site();
		restore_current_blog();
	}
} else {
	dotance_chat_uninstall_site();
}
