<?php
/**
 * Robots Checker Class
 *
 * Parses robots.txt to check if AI bots are allowed or blocked.
 * Caches the robots.txt content for 1 hour to avoid repeated HTTP calls.
 *
 * @package Oblique_AI_Scout
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Oblique_Robots_Checker
 */
class Oblique_Robots_Checker {

	/**
	 * Tokens shown in the robots.txt status list: display name => token.
	 *
	 * Officially documented tokens (see docs/bots.md), plus Bytespider for its reach.
	 * Google-Extended and Applebot-Extended are robots.txt-only control tokens: they are
	 * never sent as a User-Agent, so they appear here but not in the bot detector.
	 *
	 * @var array
	 */
	private static $bot_ua_map = array(
		'GPTBot'                => 'GPTBot',
		'OAI-SearchBot'         => 'OAI-SearchBot',
		'ChatGPT-User'          => 'ChatGPT-User',
		'ClaudeBot'             => 'ClaudeBot',
		'Claude-SearchBot'      => 'Claude-SearchBot',
		'Claude-User'           => 'Claude-User',
		'PerplexityBot'         => 'PerplexityBot',
		'Perplexity-User'       => 'Perplexity-User',
		'Google-Extended'       => 'Google-Extended',
		'Google-CloudVertexBot' => 'Google-CloudVertexBot',
		'Applebot-Extended'     => 'Applebot-Extended',
		'Amazonbot'             => 'Amazonbot',
		'Amzn-SearchBot'        => 'Amzn-SearchBot',
		'Meta-ExternalAgent'    => 'Meta-ExternalAgent',
		'Meta-WebIndexer'       => 'Meta-WebIndexer',
		'MistralAI-Training'    => 'MistralAI-Training',
		'MistralAI-Index'       => 'MistralAI-Index',
		'CCBot'                 => 'CCBot',
		'DuckAssistBot'         => 'DuckAssistBot',
		'AI2Bot'                => 'AI2Bot',
		'ExaSearchBot'          => 'ExaSearchBot',
		'ShapBot'               => 'ShapBot',
		'Bytespider'            => 'Bytespider',
	);

	/**
	 * Check if a specific bot is blocked by robots.txt.
	 *
	 * @param string $bot_name The bot display name.
	 * @return array Associative array with 'status' and 'message'.
	 */
	public static function check_bot_status( $bot_name ) {
		$user_agent = isset( self::$bot_ua_map[ $bot_name ] ) ? self::$bot_ua_map[ $bot_name ] : null;

		if ( ! $user_agent ) {
			return array(
				'status'  => 'unknown',
				'message' => __( 'Unknown bot', 'oblique-ai-crawler-monitor' ),
			);
		}

		$robots_content = self::fetch_robots_txt();

		if ( false === $robots_content ) {
			return array(
				'status'  => 'unknown',
				'message' => __( 'Could not fetch robots.txt', 'oblique-ai-crawler-monitor' ),
			);
		}

		$is_blocked = self::parse_robots_txt( $robots_content, $user_agent );

		return array(
			'status'  => $is_blocked ? 'blocked' : 'allowed',
			'message' => $is_blocked
				? __( 'Blocked by robots.txt', 'oblique-ai-crawler-monitor' )
				: __( 'Allowed', 'oblique-ai-crawler-monitor' ),
		);
	}

	/**
	 * Fetch robots.txt content with 1-hour transient cache.
	 *
	 * @return string|false Content or false on error.
	 */
	private static function fetch_robots_txt() {
		$cache_key = 'oblique_ai_scout_robots_txt';
		$cached    = get_transient( $cache_key );

		if ( false !== $cached ) {
			return $cached;
		}

		$robots_url = home_url( '/robots.txt' );

		$response = wp_remote_get(
			$robots_url,
			array(
				'timeout' => 5,
			)
		);

		if ( is_wp_error( $response ) ) {
			return false;
		}

		$status_code = wp_remote_retrieve_response_code( $response );

		if ( 200 !== $status_code ) {
			return false;
		}

		$body = wp_remote_retrieve_body( $response );

		set_transient( $cache_key, $body, HOUR_IN_SECONDS );

		return $body;
	}

	/**
	 * Whether robots.txt blocks a user agent from the whole site.
	 *
	 * "Blocked" means the site root "/" is disallowed for the bot (see is_path_allowed()).
	 *
	 * @param string $content   robots.txt content.
	 * @param string $target_ua User agent token to check.
	 * @return bool True if blocked, false if allowed.
	 */
	private static function parse_robots_txt( $content, $target_ua ) {
		return ! self::is_path_allowed( $content, $target_ua, '/' );
	}

	/**
	 * Whether robots.txt allows a user agent to fetch a path (RFC 9309).
	 *
	 * - Consecutive User-agent lines share one group; groups naming the same bot
	 *   are merged. A bot obeys the group(s) naming it, or the "*" group if none does,
	 *   even when its own group has no rules.
	 * - Product tokens are compared case-insensitively; rules are case-sensitive.
	 * - "*" in a rule matches any characters; a trailing "$" anchors the end.
	 * - The longest matching rule wins; on equal length, Allow wins.
	 * - Empty rules and lines without "field: value" are ignored. No matching rule
	 *   means allowed.
	 *
	 * @since 1.0.2
	 *
	 * @param string $content   robots.txt content.
	 * @param string $target_ua User agent token, e.g. "GPTBot".
	 * @param string $path      URL path, with query string if any; starts with "/".
	 * @return bool
	 */
	public static function is_path_allowed( $content, $target_ua, $path = '/' ) {
		$target       = strtolower( trim( $target_ua ) );
		$groups       = array();
		$in_ua_header = false;

		// A UTF-8 byte order mark at the start of the file is not part of the first line.
		$content = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $content );

		foreach ( preg_split( '/\r\n|\r|\n/', (string) $content ) as $line ) {
			$line = trim( (string) preg_replace( '/#.*$/', '', $line ) );
			if ( '' === $line || false === strpos( $line, ':' ) ) {
				continue;
			}

			list( $key, $value ) = array_map( 'trim', explode( ':', $line, 2 ) );
			$key                 = strtolower( $key );

			if ( 'user-agent' === $key ) {
				if ( ! $in_ua_header ) {
					$groups[] = array(
						'agents' => array(),
						'rules'  => array(),
					);
				}
				$groups[ count( $groups ) - 1 ]['agents'][] = strtolower( $value );
				$in_ua_header                               = true;
				continue;
			}

			$in_ua_header = false;
			if ( ( 'allow' === $key || 'disallow' === $key ) && '' !== $value && ! empty( $groups ) ) {
				$groups[ count( $groups ) - 1 ]['rules'][] = array( $key, $value );
			}
		}

		// Rules from groups naming this bot; fall back to "*" only if no group names it.
		$rules = array();
		foreach ( array( $target, '*' ) as $agent ) {
			$named = false;
			foreach ( $groups as $group ) {
				if ( in_array( $agent, $group['agents'], true ) ) {
					$named = true;
					$rules = array_merge( $rules, $group['rules'] );
				}
			}
			if ( $named ) {
				break;
			}
		}

		$best_length = -1;
		$allowed     = true;
		foreach ( $rules as $rule ) {
			if ( ! self::rule_matches( $rule[1], $path ) ) {
				continue;
			}
			$length = strlen( $rule[1] );
			if ( $length > $best_length || ( $length === $best_length && 'allow' === $rule[0] ) ) {
				$best_length = $length;
				$allowed     = 'allow' === $rule[0];
			}
		}

		return $allowed;
	}

	/**
	 * Whether a robots.txt rule pattern matches the start of a path.
	 *
	 * @param string $pattern Rule value, may contain "*" and a trailing "$".
	 * @param string $path    URL path.
	 * @return bool
	 */
	private static function rule_matches( $pattern, $path ) {
		$anchored = '$' === substr( $pattern, -1 );
		if ( $anchored ) {
			$pattern = substr( $pattern, 0, -1 );
		}
		$regex = '#^' . str_replace( '\*', '.*', preg_quote( $pattern, '#' ) ) . ( $anchored ? '$' : '' ) . '#';
		return 1 === preg_match( $regex, $path );
	}

	/**
	 * Get status for all bots in the map.
	 *
	 * @return array Associative array of bot_name => status info.
	 */
	public static function get_all_bot_statuses() {
		$statuses = array();

		foreach ( self::$bot_ua_map as $bot_name => $ua ) {
			$statuses[ $bot_name ] = self::check_bot_status( $bot_name );
		}

		return $statuses;
	}

	/**
	 * Control tokens that exist only in robots.txt (never sent as a User-Agent).
	 *
	 * @return array
	 */
	public static function get_control_tokens() {
		return array( 'Google-Extended', 'Applebot-Extended' );
	}

	/**
	 * Get the robots.txt URL for the current site.
	 *
	 * @return string
	 */
	public static function get_robots_url() {
		return home_url( '/robots.txt' );
	}
}
