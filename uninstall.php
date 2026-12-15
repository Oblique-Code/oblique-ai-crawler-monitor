<?php
/**
 * Uninstall script for Oblique AI Crawler Monitor
 *
 * Runs when the plugin is deleted from WordPress.
 * Removes all database tables, options, transients, and cron jobs.
 *
 * @package Oblique_AI_Scout
 */

// Prevent direct access.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

// Drop custom database tables.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- required for uninstall cleanup.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}oblique_ai_hits" );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- required for uninstall cleanup.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}oblique_ai_requests" );

// Legacy table from v1.0.0.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- required for uninstall cleanup.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}oblique_ai_log" );

// Delete plugin options.
delete_option( 'oblique_ai_scout_version' );
delete_option( 'oblique_ai_scout_db_version' );
delete_option( 'oblique_ai_scout_settings' );

// Clear scheduled cron jobs.
wp_clear_scheduled_hook( 'oblique_ai_scout_daily_cleanup' );

// Legacy cron from v1.0.0.
wp_clear_scheduled_hook( 'oblique_prune_logs' );

// Delete transients.
delete_transient( 'oblique_ai_scout_robots_txt' );

// Delete blind spot transients (various day values).
$oblique_days_cached = array_map( 'absint', (array) get_option( 'oblique_ai_scout_blindspot_days', array() ) );
foreach ( array_unique( array_merge( array( 7, 30, 90, 365 ), $oblique_days_cached ) ) as $oblique_days ) {
	delete_transient( 'oblique_ai_scout_blindspots_' . $oblique_days );
}
delete_option( 'oblique_ai_scout_blindspot_days' );
