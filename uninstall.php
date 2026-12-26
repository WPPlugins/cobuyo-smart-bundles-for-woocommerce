<?php
/**
 * Runs when Cobuyo is deleted from the Plugins screen.
 *
 * Data is removed only when "Delete data on uninstall" is turned on.
 *
 * @package Cobuyo
 */

// Only WordPress may run this file.
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$cobuyo_settings = get_option( 'cobuyo_settings', array() );

if ( ! is_array( $cobuyo_settings ) || empty( $cobuyo_settings['delete_data'] ) || 'yes' !== $cobuyo_settings['delete_data'] ) {
	return;
}

global $wpdb;

// Tables: learned pairs, daily counters, revenue.
foreach ( array( 'cobuyo_pairs', 'cobuyo_events', 'cobuyo_conversions' ) as $cobuyo_table ) {
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $cobuyo_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
}

// Options.
foreach ( array( 'cobuyo_settings', 'cobuyo_db_version', 'cobuyo_cache_version', 'cobuyo_last_rebuild', 'cobuyo_rebuild_orders' ) as $cobuyo_option ) {
	delete_option( $cobuyo_option );
}

// Product settings.
foreach ( array( '_cobuyo_mode', '_cobuyo_ids', '_cobuyo_discount' ) as $cobuyo_meta ) {
	delete_post_meta_by_key( $cobuyo_meta );
}

// Cached bundles and rate-limit counters.
$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_cobuyo_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_cobuyo_' ) . '%'
	)
);

wp_clear_scheduled_hook( 'cobuyo_daily' );
