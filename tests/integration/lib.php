<?php
/**
 * Shared helpers for the integration tests. Loaded by each test file.
 *
 * @package Oblique_AI_Scout
 */

// phpcs:disable -- test script, not shipped in the plugin.

if ( ! function_exists( 'oais_check' ) ) {
	$GLOBALS['oais_failures'] = 0;
	$GLOBALS['oais_checks']   = 0;

	function oais_check( $ok, $message ) {
		$GLOBALS['oais_checks']++;
		if ( $ok ) {
			echo "  ok    {$message}\n";
		} else {
			$GLOBALS['oais_failures']++;
			echo "  FAIL  {$message}\n";
		}
	}

	function oais_same( $expected, $actual, $message ) {
		$ok = $expected === $actual;
		oais_check( $ok, $ok ? $message : $message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
	}

	function oais_section( $title ) {
		echo "\n{$title}\n";
	}

	function oais_done() {
		$f = $GLOBALS['oais_failures'];
		$n = $GLOBALS['oais_checks'];
		echo "\n" . ( $f ? "{$f} of {$n} checks failed" : "{$n} checks passed" ) . "\n";
		exit( $f ? 1 : 0 );
	}
}
