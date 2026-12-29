<?php
/**
 * Daily totals, category filter, Content Insights scan and score, CSV rows, dashboard view.
 *   wp eval-file tests/integration/test-stats.php
 *
 * @package Oblique_AI_Scout
 */

// phpcs:disable -- test script, not shipped in the plugin.

require __DIR__ . '/lib.php';

global $wpdb;
$requests = Oblique_Logger::get_requests_table();
$hits     = Oblique_Logger::get_hits_table();
$reset    = function () use ( $wpdb, $requests, $hits ) {
	$wpdb->query( "DELETE FROM {$requests}" );
	$wpdb->query( "DELETE FROM {$hits}" );
};
$day    = function ( $ago ) {
	return current_datetime()->modify( "-{$ago} days" )->format( 'Y-m-d' );
};
$insert = function ( $ago, $bot, $path, $n = 1 ) use ( $wpdb, $requests, $day ) {
	for ( $i = 0; $i < $n; $i++ ) {
		$wpdb->insert( $requests, array( 'hit_at' => $day( $ago ) . ' 00:00:05', 'bot_name' => $bot, 'url_path' => $path, 'url_hash' => md5( $path ), 'user_agent' => $bot . '/1.0', 'ip_address' => '' ) );
	}
};

oais_section( 'Daily totals' );
$reset();
$insert( 0, 'GPTBot', '/a/', 3 );
$insert( 0, 'GPTBot', '/b/' );
$insert( 6, 'ClaudeBot', '/a/', 2 );
$insert( 7, 'ClaudeBot', '/a/', 5 );
$wpdb->insert( $hits, array( 'hit_date' => $day( 0 ), 'bot_name' => 'GPTBot', 'url_path' => '/stale/', 'url_hash' => md5( '/stale/' ), 'hits' => 99 ) );
update_option( 'oblique_ai_scout_db_version', '1.0.0' );
oblique_ai_scout_maybe_upgrade_db();
oais_same( '1.1.0', get_option( 'oblique_ai_scout_db_version' ), 'upgrade from 1.0.0 recorded' );
oais_same( 11, Oblique_Logger::get_total_for_dates( $day( 7 ), $day( 0 ) ), 'upgrade rebuilds the totals from the log (stale row gone)' );
oais_same( 6, Oblique_Logger::get_total_for_dates( $day( 6 ), $day( 0 ) ), '7-day range: today plus 6 days, both ends included' );
oais_same( array( 'GPTBot' => 4, 'ClaudeBot' => 2 ), Oblique_Logger::get_bot_totals( $day( 6 ), $day( 0 ) ), 'per bot, busiest first' );
$daily = Oblique_Logger::get_daily_totals( $day( 6 ), $day( 0 ) );
oais_same( array( 2, 0, 0, 0, 0, 0, 4 ), array_values( $daily ), 'every day present, 0 when there were no visits' );
oais_same( 90, count( Oblique_Logger::get_daily_totals( $day( 89 ), $day( 0 ) ) ), '90 days give 90 points' );
Oblique_Logger::log_hit( 'GPTBot', '/a/', 'GPTBot/1.0', '' );
oais_same( 5, Oblique_Logger::get_total_for_dates( $day( 0 ), $day( 0 ) ), 'a new visit counts at once' );

oais_section( 'Deleting log entries lowers the totals' );
$ids = $wpdb->get_col( "SELECT id FROM {$requests} WHERE bot_name = 'GPTBot' AND url_path = '/a/' ORDER BY id LIMIT 2" );
oais_same( 2, Oblique_Logger::delete_selected( $ids ), 'two entries deleted' );
oais_same( 3, Oblique_Logger::get_total_for_dates( $day( 0 ), $day( 0 ) ), 'two visits fewer' );
Oblique_Logger::delete_filtered( array( 'bot' => 'ClaudeBot' ) );
oais_same( array( 'GPTBot' => 3 ), Oblique_Logger::get_bot_totals( $day( 30 ), $day( 0 ) ), 'a bot with no entries left disappears' );
oais_same( (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$requests}" ), (int) $wpdb->get_var( "SELECT SUM(hits) FROM {$hits}" ), 'log and totals agree' );

oais_section( 'Category filter' );
$reset();
$insert( 0, 'GPTBot', '/a/', 2 );
$insert( 0, 'ChatGPT-User', '/a/' );
$insert( 0, 'My Custom Bot', '/a/' );
$groups = Oblique_Logger::get_logged_bots_by_category();
oais_same( array( 'GPTBot' ), $groups['training'], 'training: GPTBot' );
oais_same( array( 'ChatGPT-User' ), $groups['user'], 'user-triggered: ChatGPT-User' );
oais_same( array( 'My Custom Bot' ), $groups['other'], 'custom bots are "other"' );
oais_same( 2, Oblique_Logger::get_filtered_requests( array( 'bots' => $groups['training'] ) )['total'], 'filter returns only that category' );
oais_same( 0, Oblique_Logger::get_filtered_requests( array( 'bots' => array() ) )['total'], 'an empty list matches nothing' );

oais_section( 'CSV rows' );
$out = fopen( 'php://memory', 'w+' );
Oblique_CSV_Exporter::write_rows( $out, $wpdb->get_results( "SELECT * FROM {$requests} WHERE bot_name <> 'ChatGPT-User' ORDER BY id" ) );
rewind( $out );
$csv = array();
while ( ( $line = fgetcsv( $out, 0, ',', '"', '\\' ) ) !== false ) {
	$csv[] = $line;
}
oais_same( array( 'Date/Time', 'Bot Name', 'URL Path', 'IP Address', 'User Agent', 'Category' ), $csv[0], 'header: Category added last' );
oais_same( array( 'GPTBot', 'AI training crawler' ), array( $csv[1][1], $csv[1][5] ), 'known bot has its category' );
oais_same( 'Other', $csv[3][5], 'custom bot is Other' );

$cell = function ( $ua ) {
	$out = fopen( 'php://memory', 'w+' );
	Oblique_CSV_Exporter::write_rows( $out, array( (object) array( 'hit_at' => '2026-01-01 00:00:00', 'bot_name' => 'GPTBot', 'url_path' => '/a/', 'ip_address' => '', 'user_agent' => $ua ) ) );
	rewind( $out );
	fgetcsv( $out, 0, ',', '"', '\\' );
	return fgetcsv( $out, 0, ',', '"', '\\' )[4];
};
foreach ( array( '=1+1 GPTBot', '+1 GPTBot', '-1 GPTBot', '@SUM(1) GPTBot', "\t=1 GPTBot", ' =1 GPTBot' ) as $ua ) {
	oais_same( "'" . $ua, $cell( $ua ), 'formula made harmless: ' . trim( $ua ) );
}
oais_same( 'Mozilla/5.0 (compatible; GPTBot/1.2)', $cell( 'Mozilla/5.0 (compatible; GPTBot/1.2)' ), 'normal user agent unchanged' );

oais_section( 'Content Insights scan' );
$reset();
register_post_type( 'oais_doc', array( 'public' => true, 'label' => 'Docs' ) );
$made = array();
for ( $i = 0; $i < 105; $i++ ) {
	$made[] = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => "Scan {$i}", 'post_content' => 'Body' ) );
}
$made[] = $doc = wp_insert_post( array( 'post_type' => 'oais_doc', 'post_status' => 'publish', 'post_title' => 'A doc', 'post_content' => 'Body' ) );
$scan   = function () {
	return Oblique_Blindspot_Analyzer::get_ignored_pages( 30, 1, 1000 );
};
$r = $scan();
oais_check( $r['scanned'] > 105 && ! $r['limited'], 'more than one batch scanned, not limited' );
oais_check( ! array_diff( array_slice( $made, 0, 105 ), wp_list_pluck( $r['pages'], 'id' ) ), 'every post of every batch listed' );
oais_check( ! in_array( $doc, wp_list_pluck( $r['pages'], 'id' ), true ), 'other content types left out by default' );
update_option( 'oblique_ai_scout_settings', array( 'post_types' => array( 'oais_doc' ) ) );
oais_same( array( $doc ), wp_list_pluck( $scan()['pages'], 'id' ), 'saving the setting clears the cache and changes what is scanned' );
delete_option( 'oblique_ai_scout_settings' );
$limit = function ( $args ) {
	$args['posts_per_page'] = 10;
	return $args;
};
add_filter( 'oblique_ai_scout_blindspot_post_args', $limit );
Oblique_Blindspot_Analyzer::flush_cache();
$r = $scan();
oais_check( 10 === $r['scanned'] && $r['limited'], 'limit respected and reported' );
remove_filter( 'oblique_ai_scout_blindspot_post_args', $limit );
set_transient( Oblique_Blindspot_Analyzer::CACHE_PREFIX . '30', array( array( 'id' => 1 ) ), 60 );
oais_check( $scan()['scanned'] > 105, 'a result cached by 1.0.x is rebuilt' );

oais_section( 'calculate_score()' );
$post  = function ( $words, $args = array() ) {
	return new WP_Post( (object) array_merge( array( 'ID' => 0, 'post_title' => 'A long enough title', 'post_excerpt' => 'x', 'post_content' => str_repeat( 'word ', $words ), 'post_date' => current_time( 'mysql' ) ), $args ) );
};
$score = array( 'Oblique_Blindspot_Analyzer', 'calculate_score' );
oais_same( 95, $score( $post( 600 ) ), 'good post without a featured image: 95' );
oais_same( array( 65, 75, 85 ), array( $score( $post( 50 ) ), $score( $post( 200 ) ), $score( $post( 400 ) ) ), 'shorter content lowers the score' );
oais_same( 70, $score( $post( 600, array( 'post_title' => 'Short', 'post_excerpt' => '' ) ) ), 'short title and no excerpt: -25' );
oais_same( 90, $score( $post( 600, array( 'post_date' => '2001-01-01 00:00:00' ) ) ), 'older than a year: -5' );
add_filter( 'oblique_ai_scout_discovery_score', $over = function () { return 400; } );
oais_same( 100, $score( $post( 600 ) ), 'filtered score is kept within 0-100' );
remove_filter( 'oblique_ai_scout_discovery_score', $over );

oais_section( 'Dashboard view' );
$insert( 0, 'GPTBot', '/a/', 2 );
$insert( 0, 'ChatGPT-User', '/user-only/' );
$insert( 40, 'ClaudeBot', '/old/', 4 );
Oblique_Logger::rebuild_daily_totals();
require_once ABSPATH . 'wp-admin/includes/template.php';
wp_set_current_user( 1 );
$render = function ( $get ) {
	$_GET = $get;
	ob_start();
	( function () {
		include OBLIQUE_AI_SCOUT_PLUGIN_DIR . 'includes/views/dashboard.php';
	} )();
	$_GET = array();
	return ob_get_clean();
};
$html = $render( array() );
oais_check( false !== strpos( $html, 'Visits, last 30 days' ), 'default range is 30 days' );
oais_same( 30, substr_count( $html, '<circle cx' ) - substr_count( $html, 'stroke-dasharray' ), 'chart has 30 points' );
oais_check( false !== strpos( $html, 'vs previous 30 days' ), '30 days compared: 90 days are kept' );
$html = $render( array( 'range' => '90', 'category' => 'user' ) );
oais_check( false !== strpos( $html, 'visits are kept for 90 days' ), '90 days not compared: older visits are gone' );
oais_check( false !== strpos( $html, '/user-only/' ) && false === strpos( $html, '>/a/<' ), 'activity shows only the chosen type' );
oais_check( false !== strpos( $html, 'range=7&#038;category=user' ), 'range links keep the filter' );
oais_check( false !== strpos( $render( array( 'range' => '12', 'category' => 'nope' ) ), 'Visits, last 30 days' ), 'unknown values fall back to the defaults' );

foreach ( $made as $id ) {
	wp_delete_post( $id, true );
}
$reset();
Oblique_Blindspot_Analyzer::flush_cache();
oais_done();
