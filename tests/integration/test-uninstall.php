<?php
/**
 * Uninstall: uninstall.php removes tables, options, cached results and the cron event. Run last.
 *   wp eval-file tests/integration/test-uninstall.php
 *
 * @package Oblique_AI_Scout
 */

// phpcs:disable -- test script, not shipped in the plugin.

require __DIR__ . '/lib.php';

global $wpdb;
update_option( 'oblique_ai_scout_settings', array( 'retention_days' => 30 ) );
wp_insert_post( array( 'post_status' => 'publish', 'post_title' => 'Uninstall test' ) );
Oblique_Blindspot_Analyzer::get_ignored_pages( 30 );
Oblique_Blindspot_Analyzer::get_ignored_pages( 45 );
set_transient( 'oblique_ai_scout_robots_txt', 'x', 60 );

oais_section( 'Uninstall' );
define( 'WP_UNINSTALL_PLUGIN', 'oblique-ai-crawler-monitor/oblique-ai-crawler-monitor.php' );
require dirname( __DIR__, 2 ) . '/uninstall.php';
wp_cache_flush();

$wpdb->suppress_errors( true );
foreach ( array( 'hits', 'requests' ) as $name ) {
	oais_same( null, $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', "{$wpdb->prefix}oblique_ai_{$name}" ) ), "{$name} table dropped" );
}
oais_same( array(), $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '%oblique_ai_scout%'" ), 'no options or cached results left' );
oais_same( false, wp_next_scheduled( 'oblique_ai_scout_daily_cleanup' ), 'daily cleanup unscheduled' );
oais_done();
