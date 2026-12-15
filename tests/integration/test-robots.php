<?php
/**
 * B (P1): robots.txt parser tests (RFC 9309).
 *   wp eval-file tests/integration/test-robots.php
 *
 * @package Oblique_AI_Scout
 */

// phpcs:disable -- test script, not shipped in the plugin.

require __DIR__ . '/lib.php';

$allowed = function ( $txt, $ua, $path = '/' ) {
	return Oblique_Robots_Checker::is_path_allowed( $txt, $ua, $path );
};

oais_section( 'Multiple User-agent groups' );
$txt = "User-agent: GPTBot\nDisallow: /\n\nUser-agent: ClaudeBot\nDisallow: /private/\n\nUser-agent: *\nAllow: /\n";
oais_same( false, $allowed( $txt, 'GPTBot' ), 'GPTBot follows its own group (blocked)' );
oais_same( true, $allowed( $txt, 'ClaudeBot' ), 'ClaudeBot follows its own group (root allowed)' );
oais_same( false, $allowed( $txt, 'ClaudeBot', '/private/x' ), 'ClaudeBot path rule applies' );
oais_same( true, $allowed( $txt, 'CCBot', '/private/x' ), 'unnamed bot falls back to *' );
oais_same( false, $allowed( "User-agent: GPTBot\nUser-agent: CCBot\nDisallow: /\n", 'CCBot' ), 'consecutive User-agent lines share a group' );
oais_same( false, $allowed( "User-agent: GPTBot\nDisallow: /a\n\nUser-agent: GPTBot\nDisallow: /\n", 'GPTBot' ), 'groups naming the same bot are merged' );
oais_same( false, $allowed( "User-agent: GPTBot\n\nUser-agent: *\nDisallow: /\n", 'GPTBot', '/x' ), 'blank line between User-agent lines does not end the group' );
oais_same( true, $allowed( "User-agent: GPTBot\nCrawl-delay: 5\n\nUser-agent: *\nDisallow: /\n", 'GPTBot' ), 'a group naming the bot with no rules wins over *' );
oais_same( false, $allowed( "user-agent: gptbot\nDISALLOW: /\n", 'GPTBot' ), 'field names and product tokens are case-insensitive' );
oais_same( true, $allowed( "User-agent: GPTBot-Extra\nDisallow: /\n", 'GPTBot' ), 'other token sharing a prefix is not this bot' );

oais_section( 'Wildcard (*)' );
oais_same( false, $allowed( "User-agent: *\nDisallow: /*\n", 'GPTBot' ), 'Disallow: /* blocks the root' );
oais_same( false, $allowed( "User-agent: *\nDisallow: /*.pdf\n", 'GPTBot', '/docs/a.pdf' ), '/*.pdf matches a nested file' );
oais_same( false, $allowed( "User-agent: *\nDisallow: /*.pdf\n", 'GPTBot', '/a.pdf?x=1' ), '/*.pdf matches with a query string (no $)' );
oais_same( true, $allowed( "User-agent: *\nDisallow: /*.pdf\n", 'GPTBot', '/a.html' ), '/*.pdf leaves other files' );
oais_same( false, $allowed( "User-agent: *\nDisallow: /a*b*c\n", 'GPTBot', '/a-x-b-y-c-z' ), 'several wildcards' );
oais_same( false, $allowed( "User-agent: *\nDisallow: /*?\n", 'GPTBot', '/page?id=1' ), 'regex characters are literal' );
oais_same( true, $allowed( "User-agent: *\nDisallow: /a.c\n", 'GPTBot', '/abc' ), '. is a literal dot, not any character' );

oais_section( 'End-of-path ($)' );
oais_same( false, $allowed( "User-agent: *\nDisallow: /*.pdf$\n", 'GPTBot', '/a.pdf' ), '$ matches at the end' );
oais_same( true, $allowed( "User-agent: *\nDisallow: /*.pdf$\n", 'GPTBot', '/a.pdf?x=1' ), '$ does not match before a query string' );
oais_same( false, $allowed( "User-agent: *\nDisallow: /$\n", 'GPTBot', '/' ), 'Disallow: /$ blocks only the home page' );
oais_same( true, $allowed( "User-agent: *\nDisallow: /$\n", 'GPTBot', '/about/' ), 'Disallow: /$ leaves other pages' );
oais_same( false, $allowed( "User-agent: *\nDisallow: /a\$b\n", 'GPTBot', '/a$b' ), '$ inside a rule is literal' );

oais_section( 'Longest-match precedence' );
$txt = "User-agent: *\nDisallow: /shop/\nAllow: /shop/public/\nDisallow: /shop/public/secret\n";
oais_same( false, $allowed( $txt, 'GPTBot', '/shop/cart' ), 'shorter Disallow applies' );
oais_same( true, $allowed( $txt, 'GPTBot', '/shop/public/item' ), 'longer Allow overrides' );
oais_same( false, $allowed( $txt, 'GPTBot', '/shop/public/secret/1' ), 'longest Disallow overrides again' );
oais_same( true, $allowed( "User-agent: *\nAllow: /shop/public/\nDisallow: /shop/\n", 'GPTBot', '/shop/public/x' ), 'order in the file does not matter' );
oais_same( true, $allowed( "User-agent: *\nDisallow: /\nAllow: /blog\n", 'GPTBot', '/blog/post' ), 'Allow of a section inside a blocked site' );
oais_same( false, $allowed( "User-agent: *\nDisallow: /\nAllow: /blog\n", 'GPTBot' ), 'root still blocked' );

oais_section( 'Allow versus Disallow conflicts' );
oais_same( true, $allowed( "User-agent: *\nDisallow: /\nAllow: /\n", 'GPTBot' ), 'equal length: Allow wins' );
oais_same( true, $allowed( "User-agent: *\nAllow: /\nDisallow: /\n", 'GPTBot' ), 'equal length, Allow listed second: still Allow' );
oais_same( true, $allowed( "User-agent: *\nDisallow: /page\nAllow: /pag*\n", 'GPTBot', '/page' ), 'equal-length wildcard Allow wins' );
oais_same( false, $allowed( "User-agent: *\nAllow: /p\nDisallow: /page\n", 'GPTBot', '/page' ), 'longer Disallow beats shorter Allow' );

oais_section( 'Empty and malformed rules' );
oais_same( true, $allowed( '', 'GPTBot' ), 'empty file allows everything' );
oais_same( true, $allowed( "User-agent: *\nDisallow:\n", 'GPTBot' ), 'empty Disallow allows everything' );
oais_same( false, $allowed( "User-agent: *\nDisallow: /\nAllow:\n", 'GPTBot' ), 'empty Allow is ignored' );
oais_same( true, $allowed( "Disallow: /\nUser-agent: *\nAllow: /\n", 'GPTBot' ), 'rules before any User-agent are ignored' );
oais_same( true, $allowed( "User-agent: *\nDisallow /\nNonsense line\n:::\n", 'GPTBot' ), 'lines without "field: value" are ignored' );
oais_same( false, $allowed( "User-agent: *   # everyone\r\nDisallow: /  # all\r\n", 'GPTBot' ), 'comments and CRLF line endings' );
oais_same( false, $allowed( "\xEF\xBB\xBFUser-agent: *\nDisallow: /\n", 'GPTBot' ), 'UTF-8 BOM at the start' );
oais_same( false, $allowed( "  User-agent :  GPTBot  \n\tDisallow :  /  \n", 'GPTBot' ), 'extra whitespace around fields' );
oais_same( true, $allowed( "User-agent: *\nSitemap: https://example.com/s.xml\nCrawl-delay: 10\n", 'GPTBot' ), 'unknown fields ignored' );
oais_same( true, $allowed( "<html><body>Not found</body></html>", 'GPTBot' ), 'HTML instead of robots.txt allows everything' );

oais_section( 'Status list (whole-site block)' );
set_transient( 'oblique_ai_scout_robots_txt', "User-agent: GPTBot\nDisallow: /\n\nUser-agent: ClaudeBot\nDisallow: /wp-admin/\n", HOUR_IN_SECONDS );
$s = Oblique_Robots_Checker::get_all_bot_statuses();
oais_same( 'blocked', $s['GPTBot']['status'], 'GPTBot shown as blocked' );
oais_same( 'allowed', $s['ClaudeBot']['status'], 'path-only rule is not a whole-site block' );
oais_same( 'allowed', $s['CCBot']['status'], 'bot without rules allowed' );
oais_same( 'unknown', Oblique_Robots_Checker::check_bot_status( 'NoSuchBot' )['status'], 'unknown bot' );
delete_transient( 'oblique_ai_scout_robots_txt' );

oais_done();
