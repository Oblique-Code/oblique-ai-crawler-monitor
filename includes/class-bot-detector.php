<?php
/**
 * Bot Detector Class
 *
 * Detects AI/LLM crawler user agents on front-end requests
 * and triggers logging via Oblique_Logger.
 *
 * @package Oblique_AI_Scout
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Oblique_Bot_Detector
 */
class Oblique_Bot_Detector {

	/**
	 * Initialize the bot detector.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_log_hit' ), 1 );
	}

	/**
	 * Detect an AI bot on the current request and log the visit.
	 *
	 * Skips admin, AJAX, cron, REST API, feed, and 404 requests.
	 *
	 * @return void
	 */
	public static function maybe_log_hit() {
		// Skip non-frontend contexts.
		if ( is_admin() || wp_doing_ajax() || ( defined( 'DOING_CRON' ) && DOING_CRON ) ) {
			return;
		}
		if ( function_exists( 'wp_is_json_request' ) && wp_is_json_request() ) {
			return;
		}
		if ( function_exists( 'is_feed' ) && is_feed() ) {
			return;
		}
		// Skip 404s — no value in logging error pages.
		if ( function_exists( 'is_404' ) && is_404() ) {
			return;
		}

		$user_agent = self::get_user_agent();
		if ( '' === $user_agent ) {
			return;
		}

		$bot_name = self::detect_bot_name( $user_agent );
		if ( '' === $bot_name ) {
			return;
		}

		// Build normalized URL path (no query string).
		$request_uri = isset( $_SERVER['REQUEST_URI'] )
			? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) )
			: '/';

		$path = (string) wp_parse_url( home_url( $request_uri ), PHP_URL_PATH );
		if ( '' === $path ) {
			$path = '/';
		}

		// Resolve IP address (best-effort through proxies).
		$ip = self::resolve_ip();

		Oblique_Logger::log_hit( $bot_name, $path, $user_agent, $ip );
	}

	/**
	 * Get the user agent string from server variables.
	 *
	 * @return string Sanitized user agent or empty string.
	 */
	private static function get_user_agent() {
		return isset( $_SERVER['HTTP_USER_AGENT'] )
			? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) )
			: '';
	}

	/**
	 * Resolve the client IP address.
	 *
	 * Checks X-Forwarded-For first (first token), then falls back to REMOTE_ADDR.
	 * Anonymizes by zeroing the last IPv4 octet for privacy.
	 *
	 * @return string Anonymized IP address.
	 */
	private static function resolve_ip() {
		$ip = '';

		if ( isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			$xff   = sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) );
			$parts = array_map( 'trim', explode( ',', $xff ) );
			if ( ! empty( $parts[0] ) ) {
				$ip = $parts[0];
			}
		}

		if ( '' === $ip && isset( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		}

		return self::anonymize_ip( $ip );
	}

	/**
	 * Anonymize an IP address for GDPR-style privacy.
	 *
	 * IPv4: zeros the last octet (192.168.1.42 → 192.168.1.0).
	 * IPv6: keeps first 4 groups and zeros the rest.
	 *
	 * @param string $ip Raw IP address.
	 * @return string Anonymized IP.
	 */
	private static function anonymize_ip( $ip ) {
		$ip = trim( $ip );
		if ( '' === $ip ) {
			return '';
		}

		// IPv4.
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			$parts = explode( '.', $ip );
			if ( 4 === count( $parts ) ) {
				$parts[3] = '0';
				return implode( '.', $parts );
			}
			return $ip;
		}

		// IPv6.
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			$packed = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( false === $packed ) {
				return $ip;
			}
			$hex = unpack( 'H*', $packed );
			$hex = is_array( $hex ) && isset( $hex[1] ) ? $hex[1] : '';
			if ( '' === $hex || 32 !== strlen( $hex ) ) {
				return $ip;
			}
			$groups = str_split( $hex, 4 );
			$out    = array_slice( $groups, 0, 4 );
			return strtolower( implode( ':', $out ) ) . '::';
		}

		return $ip;
	}

	/**
	 * Match a user agent string against known AI/LLM bot signatures.
	 *
	 * The list is built (and filtered) once per request.
	 *
	 * @param string $user_agent The raw user agent string.
	 * @return string Bot label if matched, empty string otherwise.
	 */
	public static function detect_bot_name( $user_agent ) {
		if ( empty( $user_agent ) ) {
			return '';
		}

		static $bots = null;
		if ( null === $bots ) {
			/**
			 * Filter the bot detection list.
			 *
			 * Needles must be lowercase. The first matching needle wins, so list
			 * specific needles before generic ones.
			 *
			 * @param array $bots Associative array of needle => label.
			 */
			$bots = (array) apply_filters( 'oblique_ai_scout_bot_list', self::get_default_bots() );
		}

		$ua = strtolower( $user_agent );

		foreach ( $bots as $needle => $label ) {
			if ( false !== strpos( $ua, (string) $needle ) ) {
				return (string) $label;
			}
		}

		return '';
	}

	/**
	 * Default bot signatures: lowercase needle => display label.
	 *
	 * @return array
	 */
	private static function get_default_bots() {
		return array(
			// OpenAI.
			'gptbot'                => 'GPTBot',
			'chatgpt-user'          => 'ChatGPT-User',
			'chatgpt-browser'       => 'ChatGPT-Browser',
			'oai-searchbot'         => 'OAI-SearchBot',
			// Anthropic.
			'claudebot'             => 'ClaudeBot',
			'claude-web'            => 'Claude-Web',
			'claude-searchbot'      => 'Claude-SearchBot',
			'claude-user'           => 'Claude-User',
			'anthropic-ai'          => 'Anthropic-AI',
			// Perplexity.
			'perplexitybot'         => 'PerplexityBot',
			'perplexity-user'       => 'Perplexity-User',
			// Google.
			'google-extended'       => 'Google-Extended',
			'google-cloudvertexbot' => 'Google-CloudVertexBot',
			'googleagent-mariner'   => 'GoogleAgent-Mariner',
			'gemini-deep-research'  => 'Gemini-Deep-Research',
			'gemini-ai'             => 'Gemini-AI',
			'bard-ai'               => 'Bard-AI',
			'apis-google'           => 'APIs-Google',
			// Meta.
			'meta-externalagent'    => 'Meta-ExternalAgent',
			'meta-externalfetcher'  => 'Meta-ExternalFetcher',
			'facebookexternalhit'   => 'FacebookExternalHit',
			'facebookbot'           => 'FacebookBot',
			'linkedinbot'           => 'LinkedInBot',
			// Mistral.
			'mistralai-user'        => 'MistralAI-User',
			'mistral le chat'       => 'Mistral-Le-Chat',
			// xAI / Grok.
			'xai-bot'               => 'xAI-Bot',
			// DeepSeek.
			'deepseekbot'           => 'DeepSeekBot',
			// ByteDance.
			'bytespider'            => 'Bytespider',
			// Amazon.
			'amazonbot'             => 'Amazonbot',
			'novaact'               => 'NovaAct',
			// Apple.
			'applebot-extended'     => 'Applebot-Extended',
			// Common Crawl.
			'ccbot'                 => 'CCBot',
			// Search & AI aggregators.
			'omgilibot'             => 'Omgilibot',
			'omgili'                => 'Omgili',
			'youbot'                => 'YouBot',
			'timpibot'              => 'Timpibot',
			'diffbot'               => 'Diffbot',
			'ai2bot'                => 'AI2Bot',
			'cohere-ai'             => 'Cohere-AI',
			'cohere-command'        => 'Cohere-Command',
			'duckassistbot'         => 'DuckAssistBot',
			'andibot'               => 'Andibot',
			'pangubot'              => 'PanguBot',
			'petalbot'              => 'PetalBot',
			// Infrastructure & tools.
			'devin'                 => 'Devin',
			'linerbot'              => 'LinerBot',
			'qualifiedbot'          => 'QualifiedBot',
			'proratainc'            => 'ProRataInc',
			'firecrawlagent'        => 'FirecrawlAgent',
			'huggingface-bot'       => 'HuggingFace-Bot',
			'character-ai'          => 'Character-AI',
			'groq-bot'              => 'Groq-Bot',
			'together-bot'          => 'Together-Bot',
			'replicate-bot'         => 'Replicate-Bot',
			'runpod-bot'            => 'RunPod-Bot',
			'brightbot'             => 'BrightBot',
			'webzio-extended'       => 'Webzio-Extended',
			'imagesiftbot'          => 'ImagesiftBot',
			'bigsur.ai'             => 'BigSur-AI',
		);
	}

	/**
	 * Two-letter mark used as the bot's icon in the admin (no images, no external requests).
	 *
	 * @param string $bot_name The bot label, e.g. "GPTBot".
	 * @return string Uppercase initials, e.g. "GP".
	 */
	public static function get_bot_initials( $bot_name ) {
		$clean = preg_replace( '/[^A-Za-z0-9]/', '', (string) $bot_name );
		return '' === $clean ? '?' : strtoupper( substr( $clean, 0, 2 ) );
	}

	/**
	 * Former favicon-domain lookup for Google's favicon service.
	 *
	 * @deprecated 1.0.1 Bot icons are now self-contained lettermarks.
	 *
	 * @return string Always an empty string.
	 */
	public static function get_bot_favicon_domain() {
		_deprecated_function( __METHOD__, '1.0.1', 'Oblique_Bot_Detector::get_bot_initials()' );
		return '';
	}
}
