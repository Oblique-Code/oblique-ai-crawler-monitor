<?php
/**
 * C (P1): Content Insights (blind spot) cache invalidation.
 *
 * A cached list must never keep a page that is no longer published, nor miss one
 * that now is. Creates its own posts; never run it on a live site.
 *   wp eval-file tests/integration/test-cache.php
 *
 * @package Oblique_AI_Scout
 */

// phpcs:disable -- test script, not shipped in the plugin.

require __DIR__ . '/lib.php';

function oais_listed_ids( $days = 30 ) {
	// Normal (cached) read, as the dashboard does it.
	$r = Oblique_Blindspot_Analyzer::get_ignored_pages( $days, 1, 1000 );
	return wp_list_pluck( $r['pages'], 'id' );
}

function oais_cached( $days = 30 ) {
	return false !== get_transient( Oblique_Blindspot_Analyzer::CACHE_PREFIX . $days );
}

function oais_new_post( $status, $type = 'post' ) {
	return wp_insert_post( array( 'post_type' => $type, 'post_status' => $status, 'post_title' => 'Cache test ' . wp_generate_password( 6, false ), 'post_content' => 'Body' ) );
}

$published = oais_new_post( 'publish' );
$page      = oais_new_post( 'publish', 'page' );
$draft     = oais_new_post( 'draft' );

oais_section( 'Cache is used' );
$ids = oais_listed_ids();
oais_check( oais_cached(), 'result cached after the first read' );
oais_check( in_array( $published, $ids, true ) && in_array( $page, $ids, true ), 'published post and page listed' );
oais_check( ! in_array( $draft, $ids, true ), 'draft not listed' );

oais_section( 'Published → draft' );
wp_update_post( array( 'ID' => $published, 'post_status' => 'draft' ) );
oais_check( ! oais_cached(), 'cache cleared' );
oais_check( ! in_array( $published, oais_listed_ids(), true ), 'no longer listed' );

oais_section( 'Draft → published' );
wp_update_post( array( 'ID' => $draft, 'post_status' => 'publish' ) );
oais_check( ! oais_cached(), 'cache cleared' );
oais_check( in_array( $draft, oais_listed_ids(), true ), 'now listed' );

oais_section( 'Published → private' );
wp_update_post( array( 'ID' => $page, 'post_status' => 'private' ) );
oais_check( ! oais_cached(), 'cache cleared' );
oais_check( ! in_array( $page, oais_listed_ids(), true ), 'no longer listed' );

oais_section( 'Published → trash, and permanent deletion' );
$trashed = oais_new_post( 'publish' );
oais_listed_ids();
wp_trash_post( $trashed );
oais_check( ! oais_cached(), 'trash clears the cache' );
oais_check( ! in_array( $trashed, oais_listed_ids(), true ), 'trashed post not listed' );
$deleted = oais_new_post( 'publish' );
oais_check( in_array( $deleted, oais_listed_ids(), true ), 'new post listed' );
wp_delete_post( $deleted, true );
oais_check( ! oais_cached(), 'force delete (skips the trash) clears the cache' );
oais_check( ! in_array( $deleted, oais_listed_ids(), true ), 'deleted post not listed' );

oais_section( 'Edits to a published post' );
oais_listed_ids();
wp_update_post( array( 'ID' => $draft, 'post_title' => 'Renamed while published' ) );
oais_check( ! oais_cached(), 'cache cleared' );
$titles = wp_list_pluck( Oblique_Blindspot_Analyzer::get_ignored_pages( 30, 1, 1000 )['pages'], 'title', 'id' );
oais_same( 'Renamed while published', isset( $titles[ $draft ] ) ? $titles[ $draft ] : null, 'new title shown' );

oais_section( 'Changes that must not clear the cache' );
oais_listed_ids();
$other = oais_new_post( 'draft' );
wp_update_post( array( 'ID' => $other, 'post_title' => 'Still a draft' ) );
oais_check( oais_cached(), 'saving a draft keeps the cache' );
wp_insert_post( array( 'post_type' => 'nav_menu_item', 'post_status' => 'publish', 'post_title' => 'menu' ) );
oais_check( oais_cached(), 'publishing a type that is not scanned keeps the cache' );

oais_section( 'Visit data changes' );
oais_listed_ids();
$path = (string) wp_parse_url( get_permalink( $draft ), PHP_URL_PATH );
Oblique_Logger::log_hit( 'GPTBot', $path, 'GPTBot/1.0', '' );
$row = $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( 'SELECT id FROM ' . Oblique_Logger::get_requests_table() . ' WHERE url_path = %s', $path ) );
$fresh = Oblique_Blindspot_Analyzer::get_ignored_pages( 30, 1, 1000, true );
oais_check( ! in_array( $draft, wp_list_pluck( $fresh['pages'], 'id' ), true ), 'visited page drops off on refresh' );
Oblique_Logger::delete_selected( array( (int) $row ) );
oais_check( ! oais_cached(), '"Delete selected" clears the cache' );
oais_check( in_array( $draft, oais_listed_ids(), true ), 'page is unvisited again' );

Oblique_Logger::log_hit( 'GPTBot', $path, 'GPTBot/1.0', '' );
Oblique_Blindspot_Analyzer::get_ignored_pages( 30, 1, 1000, true );
Oblique_Logger::delete_filtered( array( 'path' => $path ) );
oais_check( ! oais_cached(), 'deleting by filter clears the cache' );

oais_listed_ids();
oblique_ai_scout_cleanup_old_data();
oais_check( ! oais_cached(), 'daily cleanup clears the cache' );

oais_section( 'Manual data purge' );
oais_listed_ids( 30 );
oais_listed_ids( 7 );
oais_listed_ids( 45 );
oais_check( oais_cached( 30 ) && oais_cached( 7 ) && oais_cached( 45 ), 'several look-backs cached, including a custom one (45 days)' );
Oblique_Blindspot_Analyzer::flush_cache();
oais_check( ! oais_cached( 30 ) && ! oais_cached( 7 ) && ! oais_cached( 45 ), 'flush clears every look-back' );

// The Settings screen's "Purge All Data" form, as an administrator submits it.
oais_listed_ids( 30 );
oais_listed_ids( 45 );
require_once ABSPATH . 'wp-admin/includes/template.php';
wp_set_current_user( 1 );
$_POST['oblique_purge']          = '1';
$_POST['oblique_settings_nonce'] = wp_create_nonce( 'oblique_settings_action' );
$_REQUEST                        = $_POST;
ob_start();
include OBLIQUE_AI_SCOUT_PLUGIN_DIR . 'includes/views/settings.php';
ob_end_clean();
$_POST = $_REQUEST = array();
oais_check( ! oais_cached( 30 ) && ! oais_cached( 45 ), '"Purge All Data" clears every look-back' );
oais_same( '0', (string) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM ' . Oblique_Logger::get_requests_table() ), '"Purge All Data" empties the log' );

// Clean up fixtures.
foreach ( array( $published, $page, $draft, $trashed, $other ) as $id ) {
	wp_delete_post( $id, true );
}
Oblique_Blindspot_Analyzer::flush_cache();

oais_done();
