<?php
/**
 * Core logic: bot detection, settings, query filters, visited paths, cleanup.
 *   wp eval-file tests/integration/test-core.php
 *
 * @package Oblique_AI_Scout
 */

// phpcs:disable -- test script, not shipped in the plugin.

require __DIR__ . '/lib.php';

global $wpdb;
$requests = Oblique_Logger::get_requests_table();
$hits     = Oblique_Logger::get_hits_table();
$wpdb->query( "DELETE FROM {$requests}" );
$wpdb->query( "DELETE FROM {$hits}" );

oais_section( 'Bot detection' );
$cases = array(
	'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; GPTBot/1.2; +https://openai.com/gptbot)' => 'GPTBot',
	'Mozilla/5.0 (compatible; ClaudeBot/1.0; +claudebot@anthropic.com)'                                       => 'ClaudeBot',
	'Mozilla/5.0 (compatible; OAI-SearchBot/1.0; +https://openai.com/searchbot)'                               => 'OAI-SearchBot',
	'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; ChatGPT-User/1.0; +https://openai.com/bot)' => 'ChatGPT-User',
	'Mozilla/5.0 (compatible; PerplexityBot/1.0; +https://perplexity.ai/perplexitybot)'                        => 'PerplexityBot',
	'CCBot/2.0 (https://commoncrawl.org/faq/)'                                                                 => 'CCBot',
	'GPTBOT/1.0'                                                                                               => 'GPTBot',
	'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36' => '',
	'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'                                 => '',
	''                                                                                                         => '',
);
foreach ( $cases as $ua => $expected ) {
	oais_same( $expected, Oblique_Bot_Detector::detect_bot_name( $ua ), 'UA ' . ( '' === $ua ? '(empty)' : substr( $ua, 0, 50 ) ) );
}
oais_check( Oblique_Bot_Detector::get_bot_count() >= 110, 'registry has 110+ bots (' . Oblique_Bot_Detector::get_bot_count() . ')' );
$info = Oblique_Bot_Detector::get_bot_info( 'GPTBot' );
oais_same( array( 'training', 'official' ), array( $info['category'], $info['status'] ), 'GPTBot info: training, official' );
foreach ( Oblique_Robots_Checker::get_control_tokens() as $token ) {
	oais_same( '', Oblique_Bot_Detector::detect_bot_name( "Mozilla/5.0 ({$token})" ), "{$token} is robots.txt-only, not detected as a visitor" );
}
oais_check( count( Oblique_Bot_Detector::get_needles() ) > 0, 'get_needles() returns entries' );

oais_section( 'Settings sanitising' );
oais_same( array( 'retention_days' => 90, 'ip_mode' => 'anonymize', 'post_types' => array( 'post', 'page' ) ), Oblique_Admin_Page::sanitize_settings( 'junk' ), 'non-array input gives defaults' );
oais_same( 7, Oblique_Admin_Page::sanitize_settings( array( 'retention_days' => 1 ) )['retention_days'], 'retention clamped to 7' );
oais_same( 365, Oblique_Admin_Page::sanitize_settings( array( 'retention_days' => 9999 ) )['retention_days'], 'retention clamped to 365' );
oais_same( 30, Oblique_Admin_Page::sanitize_settings( array( 'retention_days' => '30' ) )['retention_days'], 'retention string accepted' );
oais_same( 'none', Oblique_Admin_Page::sanitize_settings( array( 'ip_mode' => 'none' ) )['ip_mode'], 'ip_mode none accepted' );
oais_same( 'anonymize', Oblique_Admin_Page::sanitize_settings( array( 'ip_mode' => 'full' ) )['ip_mode'], 'unknown ip_mode rejected' );

oais_same( array( 'page' ), Oblique_Admin_Page::sanitize_settings( array( 'post_types' => array( 'page', 'attachment', 'nope' ) ) )['post_types'], 'only public, non-media content types accepted' );
register_post_type( 'oais_shop', array( 'public' => true, 'label' => 'Shop' ) );
register_post_type( 'oais_tpl', array( 'public' => true, 'show_in_nav_menus' => false, 'label' => 'Templates' ) );
oais_same( array( 'post', 'page', 'oais_shop' ), array_keys( Oblique_Admin_Page::get_scannable_post_types() ), 'page builder templates are not offered as content types' );
oais_same( array( 'oais_shop' ), Oblique_Admin_Page::sanitize_settings( array( 'post_types' => array( 'oais_shop', 'oais_tpl' ) ) )['post_types'], 'page builder templates are not accepted as content types' );
unregister_post_type( 'oais_shop' );
unregister_post_type( 'oais_tpl' );
oais_same( array( 'post', 'page' ), Oblique_Admin_Page::sanitize_settings( array( 'post_types' => array() ) )['post_types'], 'no content type selected: posts and pages' );

oais_section( 'Query filters' );
$q = Oblique_Logger::build_query_filters( array( 'bot' => 'GPT%_', 'path' => '/a', 'ip' => '1.2', 'from' => '2026-01-01', 'to' => '2026-01-31' ) );
oais_same( 5, count( $q['where'] ), 'five conditions' );
oais_same( '%' . $wpdb->esc_like( 'GPT%_' ) . '%', $q['args'][0], 'LIKE wildcards in input are escaped' );
oais_same( array( '2026-01-01 00:00:00', '2026-01-31 23:59:59' ), array_slice( $q['args'], 3 ), 'date range covers whole days' );
oais_same( array( 'where' => array(), 'args' => array() ), Oblique_Logger::build_query_filters( array() ), 'no filters, no conditions' );

oais_section( 'Logging' );
Oblique_Logger::log_hit( 'GPTBot', '/core-test/', 'GPTBot/1.0', '198.51.100.0' );
Oblique_Logger::log_hit( 'GPTBot', '/core-test/', 'GPTBot/1.0', '198.51.100.0' );
oais_same( '2', (string) $wpdb->get_var( $wpdb->prepare( "SELECT hits FROM {$hits} WHERE url_path = %s", '/core-test/' ) ), 'repeat hit on the same day increments the daily total' );
oais_same( '2', (string) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$requests} WHERE url_path = %s", '/core-test/' ) ), 'each request gets its own row' );

oais_section( 'Visited paths use site-local time' );
$tz = get_option( 'timezone_string' );
update_option( 'timezone_string', 'Pacific/Kiritimati' ); // UTC+14: far from the database clock.
$wpdb->query( "DELETE FROM {$requests}" );
$wpdb->insert( $requests, array( 'hit_at' => wp_date( 'Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS ), 'bot_name' => 'GPTBot', 'url_path' => '/two-days/', 'url_hash' => md5( '/two-days/' ), 'user_agent' => 'GPTBot', 'ip_address' => '' ) );
$wpdb->insert( $requests, array( 'hit_at' => wp_date( 'Y-m-d H:i:s', time() - 3 * DAY_IN_SECONDS - HOUR_IN_SECONDS ), 'bot_name' => 'GPTBot', 'url_path' => '/three-days/', 'url_hash' => md5( '/three-days/' ), 'user_agent' => 'GPTBot', 'ip_address' => '' ) );
$paths = Oblique_Logger::get_visited_paths( 3 );
oais_check( in_array( '/two-days/', $paths, true ), 'visit 2 days ago is inside a 3-day window' );
oais_check( ! in_array( '/three-days/', $paths, true ), 'visit 3 days 1 hour ago is outside it' );
update_option( 'timezone_string', $tz );

oais_section( 'Daily cleanup' );
$wpdb->query( "DELETE FROM {$requests}" );
$wpdb->query( "DELETE FROM {$hits}" );
$old = wp_date( 'Y-m-d H:i:s', time() - 200 * DAY_IN_SECONDS );
$new = wp_date( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );
$wpdb->query( 'BEGIN' );
for ( $i = 0; $i < 2100; $i++ ) {
	$wpdb->insert( $requests, array( 'hit_at' => $old, 'bot_name' => 'GPTBot', 'url_path' => '/old/', 'url_hash' => md5( '/old/' ), 'user_agent' => 'GPTBot', 'ip_address' => '' ) );
}
$wpdb->query( 'COMMIT' );
$wpdb->insert( $requests, array( 'hit_at' => $new, 'bot_name' => 'GPTBot', 'url_path' => '/new/', 'url_hash' => md5( '/new/' ), 'user_agent' => 'GPTBot', 'ip_address' => '' ) );
$wpdb->insert( $hits, array( 'hit_date' => substr( $old, 0, 10 ), 'bot_name' => 'GPTBot', 'url_path' => '/old/', 'url_hash' => md5( '/old/' ), 'hits' => 5 ) );
$wpdb->insert( $hits, array( 'hit_date' => substr( $new, 0, 10 ), 'bot_name' => 'GPTBot', 'url_path' => '/new/', 'url_hash' => md5( '/new/' ), 'hits' => 1 ) );
oblique_ai_scout_cleanup_old_data();
oais_same( '0', (string) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$requests} WHERE url_path = %s", '/old/' ) ), 'all 2,100 expired rows removed (more than one batch)' );
oais_same( '1', (string) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$requests} WHERE url_path = %s", '/new/' ) ), 'recent row kept' );
oais_same( '/new/', (string) $wpdb->get_var( "SELECT url_path FROM {$hits}" ), 'expired daily totals pruned, recent kept' );

oais_section( 'Activation' );
oais_check( Oblique_Logger::table_exists(), 'requests table exists' );
oais_check( false !== wp_next_scheduled( 'oblique_ai_scout_daily_cleanup' ), 'daily cleanup scheduled' );

$wpdb->query( "DELETE FROM {$requests}" );
$wpdb->query( "DELETE FROM {$hits}" );
oais_done();
