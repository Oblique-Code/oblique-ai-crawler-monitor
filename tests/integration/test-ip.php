<?php
/**
 * A (P0): IP spoofing regression tests.
 *
 * Untrusted forwarding headers must never override REMOTE_ADDR.
 *   wp eval-file tests/integration/test-ip.php
 *
 * @package Oblique_AI_Scout
 */

// phpcs:disable -- test script, not shipped in the plugin.

require __DIR__ . '/lib.php';

$ip = function ( $server, $trusted = array(), $header = 'X-Forwarded-For' ) {
	return Oblique_Bot_Detector::resolve_client_ip( $server, $trusted, $header );
};

oais_section( 'Direct requests with a spoofed X-Forwarded-For' );
oais_same( '203.0.113.7', $ip( array( 'REMOTE_ADDR' => '203.0.113.7', 'HTTP_X_FORWARDED_FOR' => '1.2.3.4' ) ), 'XFF ignored when no proxy is trusted' );
oais_same( '203.0.113.7', $ip( array( 'REMOTE_ADDR' => '203.0.113.7', 'HTTP_X_FORWARDED_FOR' => '1.2.3.4' ), array( '10.0.0.1' ) ), 'XFF ignored when REMOTE_ADDR is not the trusted proxy' );
oais_same( '203.0.113.7', $ip( array( 'REMOTE_ADDR' => '203.0.113.7', 'HTTP_X_FORWARDED_FOR' => '127.0.0.1' ) ), 'XFF cannot claim localhost' );
oais_same( '2001:db8::5', $ip( array( 'REMOTE_ADDR' => '2001:db8::5', 'HTTP_X_FORWARDED_FOR' => '1.2.3.4' ) ), 'IPv6 REMOTE_ADDR kept' );

oais_section( 'Spoofed Forwarded' );
oais_same( '203.0.113.7', $ip( array( 'REMOTE_ADDR' => '203.0.113.7', 'HTTP_FORWARDED' => 'for=1.2.3.4' ) ), 'Forwarded ignored with no trusted proxy' );
oais_same( '203.0.113.7', $ip( array( 'REMOTE_ADDR' => '203.0.113.7', 'HTTP_FORWARDED' => 'for=1.2.3.4' ), array(), 'Forwarded' ), 'Forwarded ignored even when it is the configured header' );
oais_same( '10.0.0.1', $ip( array( 'REMOTE_ADDR' => '10.0.0.1', 'HTTP_FORWARDED' => 'for=1.2.3.4' ), array( '10.0.0.1' ) ), 'Forwarded ignored when the proxy uses X-Forwarded-For' );
oais_same( '10.0.0.1', $ip( array( 'REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => '1.2.3.4' ), array( '10.0.0.1' ), 'Forwarded' ), 'X-Forwarded-For ignored when the proxy uses Forwarded' );

oais_section( 'Explicitly trusted proxies' );
oais_same( '198.51.100.9', $ip( array( 'REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9' ), array( '10.0.0.1' ) ), 'XFF client read behind a trusted proxy' );
oais_same( '198.51.100.9', $ip( array( 'REMOTE_ADDR' => '10.1.2.3', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9' ), array( '10.0.0.0/8' ) ), 'IPv4 CIDR range' );
oais_same( '10.1.2.3', $ip( array( 'REMOTE_ADDR' => '10.1.2.3', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9' ), array( '10.0.0.0/16' ) ), 'address outside the CIDR range is not trusted' );
oais_same( '198.51.100.9', $ip( array( 'REMOTE_ADDR' => '172.16.5.4', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9' ), array( '172.16.0.0/12' ) ), 'CIDR prefix not on a byte boundary' );
oais_same( '198.51.100.9', $ip( array( 'REMOTE_ADDR' => '2001:db8::1', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9' ), array( '2001:db8::/32' ) ), 'IPv6 CIDR range' );
oais_same( '2001:db8:1::9', $ip( array( 'REMOTE_ADDR' => '10.0.0.1', 'HTTP_FORWARDED' => 'for="[2001:db8:1::9]:4711";proto=https' ), array( '10.0.0.1' ), 'Forwarded' ), 'Forwarded: quoted IPv6 with port' );
oais_same( '198.51.100.9', $ip( array( 'REMOTE_ADDR' => '10.0.0.1', 'HTTP_FORWARDED' => 'For=198.51.100.9:8080;by=10.0.0.1' ), array( '10.0.0.1' ), 'forwarded' ), 'Forwarded: IPv4 with port, case-insensitive names' );
oais_same( '10.0.0.1', $ip( array( 'REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9' ), array( '' , 'not-an-ip', '10.0.0.0/99' ) ), 'invalid entries in the trusted list are ignored' );

oais_section( 'Multiple forwarded addresses' );
oais_same( '198.51.100.9', $ip( array( 'REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => '6.6.6.6, 198.51.100.9' ), array( '10.0.0.1' ) ), 'client-prepended address is ignored; nearest untrusted hop wins' );
oais_same( '198.51.100.9', $ip( array( 'REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => '6.6.6.6, 198.51.100.9, 10.0.0.2' ), array( '10.0.0.0/24' ) ), 'chain of trusted proxies is skipped' );
oais_same( '198.51.100.9', $ip( array( 'REMOTE_ADDR' => '10.0.0.1', 'HTTP_FORWARDED' => 'for=6.6.6.6, for=198.51.100.9, for=10.0.0.2' ), array( '10.0.0.0/24' ), 'Forwarded' ), 'Forwarded: multiple elements' );
oais_same( '10.0.0.3', $ip( array( 'REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => '10.0.0.3, 10.0.0.2' ), array( '10.0.0.0/24' ) ), 'all hops trusted: leftmost trusted hop, never beyond' );

oais_section( 'Invalid or malformed headers' );
oais_same( '10.0.0.1', $ip( array( 'REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => 'garbage' ), array( '10.0.0.1' ) ), 'non-IP value: REMOTE_ADDR' );
oais_same( '10.0.0.1', $ip( array( 'REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => '' ), array( '10.0.0.1' ) ), 'empty header: REMOTE_ADDR' );
oais_same( '10.0.0.1', $ip( array( 'REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => '999.1.1.1' ), array( '10.0.0.1' ) ), 'out-of-range IPv4: REMOTE_ADDR' );
oais_same( '10.0.0.1', $ip( array( 'REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => '1.2.3.4, ' ), array( '10.0.0.1' ) ), 'trailing empty entry stops the walk' );
oais_same( '10.0.0.2', $ip( array( 'REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => '1.2.3.4, bogus, 10.0.0.2' ), array( '10.0.0.0/24' ) ), 'malformed hop stops the walk at the last trusted hop' );
oais_same( '10.0.0.1', $ip( array( 'REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => '1.2.3.4:80' ), array( '10.0.0.1' ) ), 'XFF with a port is not an address' );
oais_same( '10.0.0.1', $ip( array( 'REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => "1.2.3.4\r\nX-Evil: 1" ), array( '10.0.0.1' ) ), 'header injection attempt' );
oais_same( '10.0.0.1', $ip( array( 'REMOTE_ADDR' => '10.0.0.1', 'HTTP_FORWARDED' => 'for=unknown' ), array( '10.0.0.1' ), 'Forwarded' ), 'Forwarded: for=unknown' );
oais_same( '10.0.0.1', $ip( array( 'REMOTE_ADDR' => '10.0.0.1', 'HTTP_FORWARDED' => 'for=_hidden' ), array( '10.0.0.1' ), 'Forwarded' ), 'Forwarded: obfuscated node' );
oais_same( '10.0.0.1', $ip( array( 'REMOTE_ADDR' => '10.0.0.1', 'HTTP_FORWARDED' => 'proto=https' ), array( '10.0.0.1' ), 'Forwarded' ), 'Forwarded without for=' );
oais_same( '10.0.0.1', $ip( array( 'REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => array( '1.2.3.4' ) ), array( '10.0.0.1' ) ), 'non-string header value' );
oais_same( '', $ip( array( 'HTTP_X_FORWARDED_FOR' => '1.2.3.4' ) ), 'missing REMOTE_ADDR: no address, header not used' );
oais_same( '', $ip( array( 'REMOTE_ADDR' => 'not-an-ip', 'HTTP_X_FORWARDED_FOR' => '1.2.3.4' ), array( 'not-an-ip' ) ), 'invalid REMOTE_ADDR: no address' );

oais_section( 'Anonymisation of what is stored' );
oais_same( '198.51.100.0', Oblique_Bot_Detector::anonymize_ip( '198.51.100.9' ), 'IPv4 last octet zeroed' );
oais_same( '2001:0db8:0001:0002::', Oblique_Bot_Detector::anonymize_ip( '2001:db8:1:2:3:4:5:6' ), 'IPv6 keeps the first 4 groups' );
oais_same( '', Oblique_Bot_Detector::anonymize_ip( '<script>' ), 'invalid value is not stored' );
oais_same( '', Oblique_Bot_Detector::anonymize_ip( '' ), 'empty stays empty' );

oais_done();
