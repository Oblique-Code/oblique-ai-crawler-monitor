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
	 * Mapping of bot display names to their robots.txt user-agent directives.
	 *
	 * Only includes major bots that typically have robots.txt rules.
	 *
	 * @var array
	 */
	private static $bot_ua_map = array(
		'GPTBot'             => 'GPTBot',
		'ChatGPT-User'       => 'ChatGPT-User',
		'OAI-SearchBot'      => 'OAI-SearchBot',
		'ClaudeBot'          => 'ClaudeBot',
		'Claude-Web'         => 'Claude-Web',
		'Anthropic-AI'       => 'Anthropic-AI',
		'PerplexityBot'      => 'PerplexityBot',
		'Google-Extended'    => 'Google-Extended',
		'Gemini-AI'          => 'Gemini-AI',
		'Bytespider'         => 'Bytespider',
		'CCBot'              => 'CCBot',
		'Amazonbot'          => 'Amazonbot',
		'Applebot-Extended'  => 'Applebot-Extended',
		'Meta-ExternalAgent' => 'Meta-ExternalAgent',
		'xAI-Bot'            => 'xAI-Bot',
		'DeepSeekBot'        => 'DeepSeekBot',
		'Diffbot'            => 'Diffbot',
		'FacebookBot'        => 'FacebookBot',
		'Cohere-AI'          => 'Cohere-AI',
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
				'message' => __( 'Unknown bot', 'oblique-ai-scout' ),
			);
		}

		$robots_content = self::fetch_robots_txt();

		if ( false === $robots_content ) {
			return array(
				'status'  => 'unknown',
				'message' => __( 'Could not fetch robots.txt', 'oblique-ai-scout' ),
			);
		}

		$is_blocked = self::parse_robots_txt( $robots_content, $user_agent );

		return array(
			'status'  => $is_blocked ? 'blocked' : 'allowed',
			'message' => $is_blocked
				? __( 'Blocked by robots.txt', 'oblique-ai-scout' )
				: __( 'Allowed', 'oblique-ai-scout' ),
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
	 * Parse robots.txt content to determine if a user agent is blocked from the whole site.
	 *
	 * Follows RFC 9309 grouping: consecutive User-agent lines share one group; a bot
	 * obeys the group(s) naming it, or the "*" group if none does. "Blocked" means
	 * the group disallows "/" without also allowing "/" (on equal length, Allow wins).
	 *
	 * @param string $content   robots.txt content.
	 * @param string $target_ua User agent token to check.
	 * @return bool True if blocked, false if allowed.
	 */
	private static function parse_robots_txt( $content, $target_ua ) {
		$target       = strtolower( trim( $target_ua ) );
		$groups       = array();
		$in_ua_header = false;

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
			if ( ( 'allow' === $key || 'disallow' === $key ) && ! empty( $groups ) ) {
				$groups[ count( $groups ) - 1 ]['rules'][] = array( $key, $value );
			}
		}

		// Rules from groups naming this bot; fall back to "*" only if none do.
		$rules = array();
		foreach ( array( $target, '*' ) as $agent ) {
			foreach ( $groups as $group ) {
				if ( in_array( $agent, $group['agents'], true ) ) {
					$rules = array_merge( $rules, $group['rules'] );
				}
			}
			if ( ! empty( $rules ) ) {
				break;
			}
		}

		$disallow_root = false;
		$allow_root    = false;
		foreach ( $rules as $rule ) {
			if ( '/' === $rule[1] ) {
				if ( 'disallow' === $rule[0] ) {
					$disallow_root = true;
				} else {
					$allow_root = true;
				}
			}
		}

		return $disallow_root && ! $allow_root;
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
	 * Get the robots.txt URL for the current site.
	 *
	 * @return string
	 */
	public static function get_robots_url() {
		return home_url( '/robots.txt' );
	}
}
