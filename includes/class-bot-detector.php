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

		// Resolve IP address (best-effort through proxies), unless the site opted out.
		$settings = Oblique_Admin_Page::get_settings();
		$ip       = 'none' === $settings['ip_mode'] ? '' : self::resolve_ip();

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
	 * Resolve the client IP address of the current request, anonymized.
	 *
	 * @return string Anonymized IP address, or '' when none is valid.
	 */
	private static function resolve_ip() {
		/**
		 * Filter the reverse proxies whose forwarding header may be trusted.
		 *
		 * By default none: REMOTE_ADDR is used as it is, because X-Forwarded-For and
		 * Forwarded are set by the client and can say anything. Behind a load balancer
		 * or CDN, list its addresses or CIDR ranges (e.g. '10.0.0.0/8').
		 *
		 * @since 1.0.2
		 *
		 * @param string[] $proxies IP addresses or CIDR ranges.
		 */
		$proxies = (array) apply_filters( 'oblique_ai_scout_trusted_proxies', array() );

		/**
		 * Filter which header a trusted proxy puts the client address in.
		 *
		 * @since 1.0.2
		 *
		 * @param string $header 'X-Forwarded-For' (default) or 'Forwarded'.
		 */
		$header = (string) apply_filters( 'oblique_ai_scout_trusted_proxy_header', 'X-Forwarded-For' );

		$server = array();
		foreach ( array( 'REMOTE_ADDR', 'HTTP_X_FORWARDED_FOR', 'HTTP_FORWARDED' ) as $key ) {
			if ( isset( $_SERVER[ $key ] ) ) {
				$server[ $key ] = sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) );
			}
		}

		return self::anonymize_ip( self::resolve_client_ip( $server, $proxies, $header ) );
	}

	/**
	 * Find the client IP address from server variables.
	 *
	 * REMOTE_ADDR is the only address the web server saw for itself. A forwarding
	 * header is read only when REMOTE_ADDR is one of $trusted_proxies; it is then walked
	 * from the right (the hop nearest this server), skipping trusted proxies, and the
	 * first other address is the client. A malformed entry stops the walk and the
	 * last trusted hop is used, so a forged or broken header never yields an address
	 * the proxy did not see.
	 *
	 * @since 1.0.2
	 *
	 * @param array    $server          Server variables, like $_SERVER (unslashed).
	 * @param string[] $trusted_proxies IP addresses or CIDR ranges of trusted proxies.
	 * @param string   $header          'X-Forwarded-For' or 'Forwarded'.
	 * @return string Valid IP address, or '' when REMOTE_ADDR is missing or invalid.
	 */
	public static function resolve_client_ip( $server, $trusted_proxies = array(), $header = 'X-Forwarded-For' ) {
		$remote = isset( $server['REMOTE_ADDR'] ) && is_string( $server['REMOTE_ADDR'] ) ? trim( $server['REMOTE_ADDR'] ) : '';
		if ( ! filter_var( $remote, FILTER_VALIDATE_IP ) ) {
			return '';
		}

		$trusted_proxies = array_values( array_filter( array_map( 'strval', (array) $trusted_proxies ) ) );
		if ( empty( $trusted_proxies ) || ! self::ip_matches( $remote, $trusted_proxies ) ) {
			return $remote;
		}

		$is_forwarded = 'forwarded' === strtolower( trim( $header ) );
		$key          = $is_forwarded ? 'HTTP_FORWARDED' : 'HTTP_X_FORWARDED_FOR';
		if ( empty( $server[ $key ] ) || ! is_string( $server[ $key ] ) ) {
			return $remote;
		}

		$hops   = $is_forwarded ? self::parse_forwarded( $server[ $key ] ) : array_map( 'trim', explode( ',', $server[ $key ] ) );
		$client = $remote;
		foreach ( array_reverse( $hops ) as $hop ) {
			if ( ! filter_var( $hop, FILTER_VALIDATE_IP ) ) {
				break;
			}
			$client = $hop;
			if ( ! self::ip_matches( $hop, $trusted_proxies ) ) {
				break;
			}
		}

		return $client;
	}

	/**
	 * Read the for= addresses from an RFC 7239 Forwarded header, in order.
	 *
	 * Ports and IPv6 brackets are removed. Obfuscated or "unknown" nodes come back
	 * as they are, so they fail IP validation.
	 *
	 * @param string $value Header value.
	 * @return string[]
	 */
	private static function parse_forwarded( $value ) {
		$hops = array();
		foreach ( explode( ',', $value ) as $element ) {
			$node = '';
			foreach ( explode( ';', $element ) as $pair ) {
				$pair = explode( '=', $pair, 2 );
				if ( 2 === count( $pair ) && 'for' === strtolower( trim( $pair[0] ) ) ) {
					$node = trim( trim( $pair[1] ), '"' );
				}
			}
			if ( preg_match( '/^\[([^\]]+)\](?::\d+)?$/', $node, $m ) ) {
				$node = $m[1];
			} elseif ( preg_match( '/^(\d{1,3}(?:\.\d{1,3}){3}):\d+$/', $node, $m ) ) {
				$node = $m[1];
			}
			$hops[] = $node;
		}
		return $hops;
	}

	/**
	 * Whether an IP address is one of a list of addresses or CIDR ranges.
	 *
	 * @param string   $ip     Valid IP address.
	 * @param string[] $ranges IP addresses or CIDR ranges.
	 * @return bool
	 */
	private static function ip_matches( $ip, $ranges ) {
		$packed = inet_pton( $ip );
		foreach ( $ranges as $range ) {
			$parts  = explode( '/', trim( $range ), 2 );
			$subnet = filter_var( $parts[0], FILTER_VALIDATE_IP ) ? inet_pton( $parts[0] ) : false;
			if ( false === $subnet || strlen( $subnet ) !== strlen( $packed ) ) {
				continue;
			}
			$max  = strlen( $packed ) * 8;
			$bits = isset( $parts[1] ) && ctype_digit( $parts[1] ) ? (int) $parts[1] : ( isset( $parts[1] ) ? -1 : $max );
			if ( $bits < 0 || $bits > $max ) {
				continue;
			}
			$bytes = intdiv( $bits, 8 );
			$rest  = $bits % 8;
			if ( substr( $packed, 0, $bytes ) !== substr( $subnet, 0, $bytes ) ) {
				continue;
			}
			if ( 0 === $rest ) {
				return true;
			}
			$mask = ( 0xFF << ( 8 - $rest ) ) & 0xFF;
			if ( ( ord( $packed[ $bytes ] ) & $mask ) === ( ord( $subnet[ $bytes ] ) & $mask ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Anonymize an IP address for GDPR-style privacy.
	 *
	 * IPv4: zeros the last octet (192.168.1.42 → 192.168.1.0).
	 * IPv6: keeps first 4 groups and zeros the rest.
	 *
	 * @param string $ip Raw IP address.
	 * @return string Anonymized IP, or '' when $ip is not a valid IP address.
	 */
	public static function anonymize_ip( $ip ) {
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

		return '';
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
	 * Number of bot signatures currently detected (after the bot list filter).
	 *
	 * @return int
	 */
	public static function get_bot_count() {
		/** This filter is documented in includes/class-bot-detector.php */
		return count( (array) apply_filters( 'oblique_ai_scout_bot_list', self::get_default_bots() ) );
	}

	/**
	 * Default bot signatures: lowercase needle => display label.
	 *
	 * Derived from get_bot_registry(); this is the shape the oblique_ai_scout_bot_list
	 * filter has always received.
	 *
	 * @return array
	 */
	private static function get_default_bots() {
		return array_map(
			function ( $entry ) {
				return $entry[0];
			},
			self::get_bot_registry()
		);
	}

	/**
	 * Category and verification status for a bot label.
	 *
	 * Categories: training, search, user (user-triggered fetcher), agent (browser agent),
	 * preview (social/link preview), general (general-purpose crawler).
	 * Status: official (documented by the provider), legacy (formerly documented),
	 * reported (community-reported only), custom (added through the bot list filter).
	 *
	 * A user agent can be spoofed, so a match identifies what a request claims to be,
	 * not a verified bot.
	 *
	 * @param string $bot_name Bot label, e.g. "GPTBot".
	 * @return array { @type string $category, @type string $status }
	 */
	public static function get_bot_info( $bot_name ) {
		static $by_label = null;
		if ( null === $by_label ) {
			$by_label = array();
			foreach ( self::get_bot_registry() as $entry ) {
				$by_label[ $entry[0] ] = array(
					'category' => $entry[1],
					'status'   => $entry[2],
				);
			}
		}

		$info = isset( $by_label[ $bot_name ] ) ? $by_label[ $bot_name ] : array(
			'category' => 'other',
			'status'   => 'custom',
		);

		/**
		 * Filter a bot's category and verification status.
		 *
		 * @param array  $info     Array with 'category' and 'status'.
		 * @param string $bot_name Bot label.
		 */
		return (array) apply_filters( 'oblique_ai_scout_bot_info', $info, $bot_name );
	}

	/**
	 * A bot's category key, always one of the get_category_labels() keys.
	 *
	 * @since 1.1.0
	 *
	 * @param string $bot_name Bot label.
	 * @return string
	 */
	public static function get_category( $bot_name ) {
		$info = self::get_bot_info( $bot_name );
		return isset( $info['category'], self::get_category_labels()[ $info['category'] ] ) ? $info['category'] : 'other';
	}

	/**
	 * Lowercase user-agent needles, optionally only those with the given statuses.
	 *
	 * @param array $statuses e.g. array( 'official', 'legacy' ); empty for all.
	 * @return array
	 */
	public static function get_needles( $statuses = array() ) {
		$needles = array();
		foreach ( self::get_bot_registry() as $needle => $entry ) {
			if ( empty( $statuses ) || in_array( $entry[2], $statuses, true ) ) {
				$needles[] = $needle;
			}
		}
		return $needles;
	}

	/**
	 * Count of registry entries per status.
	 *
	 * @return array status => count.
	 */
	public static function get_status_counts() {
		$counts = array(
			'official' => 0,
			'legacy'   => 0,
			'reported' => 0,
		);
		foreach ( self::get_bot_registry() as $entry ) {
			++$counts[ $entry[2] ];
		}
		return $counts;
	}

	/**
	 * Translated names for the bot categories.
	 *
	 * @return array category key => label.
	 */
	public static function get_category_labels() {
		return array(
			'training' => __( 'AI training crawler', 'oblique-ai-crawler-monitor' ),
			'search'   => __( 'AI search crawler', 'oblique-ai-crawler-monitor' ),
			'user'     => __( 'User-triggered fetcher', 'oblique-ai-crawler-monitor' ),
			'agent'    => __( 'Browser agent', 'oblique-ai-crawler-monitor' ),
			'preview'  => __( 'Social preview bot', 'oblique-ai-crawler-monitor' ),
			'general'  => __( 'General-purpose crawler', 'oblique-ai-crawler-monitor' ),
			'other'    => __( 'Other', 'oblique-ai-crawler-monitor' ),
		);
	}

	/**
	 * Every detected user-agent signature: lowercase needle => array( label, category, status ).
	 *
	 * Matching is a case-insensitive substring test and the first match wins, so a needle
	 * must come before any shorter needle it contains. Sources for every "official" entry
	 * are listed in docs/bots.md. robots.txt-only control tokens (Google-Extended,
	 * Applebot-Extended) never appear in a request and live in Oblique_Robots_Checker.
	 *
	 * @return array
	 */
	private static function get_bot_registry() {
		return array(
			// OpenAI — https://developers.openai.com/api/docs/bots.
			'gptbot'                       => array( 'GPTBot', 'training', 'official' ),
			'oai-searchbot'                => array( 'OAI-SearchBot', 'search', 'official' ),
			'chatgpt-user'                 => array( 'ChatGPT-User', 'user', 'official' ),
			'oai-adsbot'                   => array( 'OAI-AdsBot', 'general', 'official' ),
			// Anthropic — support.claude.com articles 8896518 (crawlers) and 18234133 (hosted browsers).
			'claudebot'                    => array( 'ClaudeBot', 'training', 'official' ),
			'claude-searchbot'             => array( 'Claude-SearchBot', 'search', 'official' ),
			'claude-user'                  => array( 'Claude-User', 'user', 'official' ),
			'claude-agent'                 => array( 'Claude-Agent', 'agent', 'official' ),
			'claude-web'                   => array( 'Claude-Web', 'user', 'legacy' ),
			'anthropic-ai'                 => array( 'Anthropic-AI', 'training', 'legacy' ),
			// Perplexity — https://docs.perplexity.ai/guides/bots.
			'perplexitybot'                => array( 'PerplexityBot', 'search', 'official' ),
			'perplexity-user'              => array( 'Perplexity-User', 'user', 'official' ),
			// Google — https://developers.google.com/crawling/docs/crawlers-fetchers/ (Google-Extended is robots.txt-only: see Oblique_Robots_Checker).
			'google-cloudvertexbot'        => array( 'Google-CloudVertexBot', 'search', 'official' ),
			'google-gemininotebook'        => array( 'Google-GeminiNotebook', 'user', 'official' ),
			'google-notebooklm'            => array( 'Google-NotebookLM', 'user', 'legacy' ),
			'google-agent'                 => array( 'Google-Agent', 'agent', 'official' ),
			'googleagent-mariner'          => array( 'GoogleAgent-Mariner', 'agent', 'reported' ),
			'googleagent-urlcontext'       => array( 'GoogleAgent-URLContext', 'user', 'reported' ),
			'gemini-deep-research'         => array( 'Gemini-Deep-Research', 'user', 'reported' ),
			'google-gemini-cli'            => array( 'Google-Gemini-CLI', 'user', 'reported' ),
			'google-firebase'              => array( 'Google-Firebase', 'user', 'reported' ),
			// Meta — https://developers.facebook.com/docs/sharing/webmasters/web-crawlers.
			'meta-externalagent'           => array( 'Meta-ExternalAgent', 'training', 'official' ),
			'meta-webindexer'              => array( 'Meta-WebIndexer', 'search', 'official' ),
			'meta-externalfetcher'         => array( 'Meta-ExternalFetcher', 'user', 'official' ),
			'meta-externalads'             => array( 'Meta-ExternalAds', 'general', 'official' ),
			'facebookexternalhit'          => array( 'FacebookExternalHit', 'preview', 'official' ),
			'facebookbot'                  => array( 'FacebookBot', 'training', 'legacy' ),
			// Mistral — https://docs.mistral.ai/robots.
			'mistralai-training'           => array( 'MistralAI-Training', 'training', 'official' ),
			'mistralai-index'              => array( 'MistralAI-Index', 'search', 'official' ),
			'mistralai-user'               => array( 'MistralAI-User', 'user', 'official' ),
			// Amazon — https://developer.amazon.com/amazonbot and AWS Bedrock web crawler docs.
			'amazonbot'                    => array( 'Amazonbot', 'general', 'official' ),
			'amzn-searchbot'               => array( 'Amzn-SearchBot', 'search', 'official' ),
			'amzn-user'                    => array( 'Amzn-User', 'user', 'official' ),
			'bedrockbot'                   => array( 'bedrockbot', 'search', 'official' ),
			'novaact'                      => array( 'NovaAct', 'agent', 'reported' ),
			'amazonbuyforme'               => array( 'AmazonBuyForMe', 'agent', 'reported' ),
			'amazon-qbusiness'             => array( 'Amazon-QBusiness', 'search', 'reported' ),
			'amazon-kendra'                => array( 'Amazon-Kendra', 'search', 'reported' ),
			// Other providers with official crawler pages.
			'ccbot'                        => array( 'CCBot', 'general', 'official' ),
			'duckassistbot'                => array( 'DuckAssistBot', 'search', 'official' ),
			'ai2bot-dolma'                 => array( 'Ai2Bot-Dolma', 'training', 'reported' ),
			'ai2bot-deepresearcheval'      => array( 'AI2Bot-DeepResearchEval', 'user', 'reported' ),
			'ai2bot'                       => array( 'AI2Bot', 'training', 'official' ),
			'exasearchbot'                 => array( 'ExaSearchBot', 'search', 'official' ),
			'exauser'                      => array( 'ExaUser', 'user', 'official' ),
			'exabot'                       => array( 'ExaBot', 'search', 'reported' ),
			'shap-user'                    => array( 'Shap-User', 'user', 'reported' ),
			'shapbot'                      => array( 'ShapBot', 'search', 'official' ),
			// Reported by the community list ai.robots.txt (no official page found).
			'xai-grok'                     => array( 'xAI-Grok', 'search', 'reported' ),
			'grokbot'                      => array( 'GrokBot', 'search', 'reported' ),
			'grokappandroid'               => array( 'GrokAppAndroid', 'user', 'reported' ),
			'kimi-searchbot'               => array( 'Kimi-SearchBot', 'search', 'reported' ),
			'kimi-agent'                   => array( 'Kimi-Agent', 'agent', 'reported' ),
			'kimi-user'                    => array( 'Kimi-User', 'user', 'reported' ),
			'kimibot'                      => array( 'KimiBot', 'training', 'reported' ),
			'moonshotbot'                  => array( 'MoonshotBot', 'training', 'reported' ),
			'qwenbot'                      => array( 'QwenBot', 'training', 'reported' ),
			'tongyibot'                    => array( 'TongyiBot', 'user', 'reported' ),
			'erniebot'                     => array( 'ERNIEBot', 'training', 'reported' ),
			'yiyanbot'                     => array( 'YiyanBot', 'user', 'reported' ),
			'hunyuan'                      => array( 'Hunyuan', 'training', 'reported' ),
			'yandexadditional'             => array( 'YandexAdditional', 'training', 'reported' ),
			'yibot'                        => array( 'YiBot', 'training', 'reported' ),
			'minimaxagent'                 => array( 'MiniMaxAgent', 'agent', 'reported' ),
			'deepseekbot'                  => array( 'DeepSeekBot', 'training', 'reported' ),
			'bytespider'                   => array( 'Bytespider', 'training', 'reported' ),
			'doubaobot'                    => array( 'DoubaoBot', 'search', 'reported' ),
			'tiktokspider'                 => array( 'TikTokSpider', 'training', 'reported' ),
			'omgilibot'                    => array( 'Omgilibot', 'general', 'reported' ),
			'omgili'                       => array( 'Omgili', 'general', 'reported' ),
			'youbot'                       => array( 'YouBot', 'search', 'reported' ),
			'timpibot'                     => array( 'Timpibot', 'training', 'reported' ),
			'diffbot-user'                 => array( 'Diffbot-User', 'user', 'reported' ),
			'diffbot'                      => array( 'Diffbot', 'general', 'reported' ),
			'cohere-training-data-crawler' => array( 'Cohere-Training-Data-Crawler', 'training', 'reported' ),
			'cohere-ai'                    => array( 'Cohere-AI', 'training', 'reported' ),
			'andibot'                      => array( 'Andibot', 'search', 'reported' ),
			'pangubot'                     => array( 'PanguBot', 'training', 'reported' ),
			'petalbot'                     => array( 'PetalBot', 'general', 'reported' ),
			'devin'                        => array( 'Devin', 'agent', 'reported' ),
			'linerbot'                     => array( 'LinerBot', 'user', 'reported' ),
			'qualifiedbot'                 => array( 'QualifiedBot', 'user', 'reported' ),
			'firecrawlagent'               => array( 'FirecrawlAgent', 'general', 'reported' ),
			'brightbot'                    => array( 'BrightBot', 'training', 'reported' ),
			'webzio-extended'              => array( 'Webzio-Extended', 'training', 'reported' ),
			'imagesiftbot'                 => array( 'ImagesiftBot', 'training', 'reported' ),
			'bigsur.ai'                    => array( 'BigSur-AI', 'training', 'reported' ),
			'phindbot'                     => array( 'PhindBot', 'user', 'reported' ),
			'tavilybot'                    => array( 'TavilyBot', 'search', 'reported' ),
			'bravebot'                     => array( 'Bravebot', 'search', 'reported' ),
			'kagi-fetcher'                 => array( 'Kagi-Fetcher', 'user', 'reported' ),
			'linkupbot'                    => array( 'LinkupBot', 'search', 'reported' ),
			'keenablebot'                  => array( 'KeenableBot', 'search', 'reported' ),
			'iaskspider'                   => array( 'iAskSpider', 'search', 'reported' ),
			'iaskbot'                      => array( 'iAskBot', 'search', 'reported' ),
			'cloudflare-autorag'           => array( 'Cloudflare-AutoRAG', 'search', 'reported' ),
			'azureai-searchbot'            => array( 'AzureAI-SearchBot', 'search', 'reported' ),
			'manus-user'                   => array( 'Manus-User', 'agent', 'reported' ),
			'elevenlabsbot'                => array( 'ElevenlabsBot', 'user', 'reported' ),
			'elevenlabscrawler'            => array( 'ElevenlabsCrawler', 'training', 'reported' ),
			'atlassian-bot'                => array( 'Atlassian-Bot', 'search', 'reported' ),
			'klaviyoaibot'                 => array( 'KlaviyoAIBot', 'user', 'reported' ),
			'laiondownloader'              => array( 'LAIONDownloader', 'training', 'reported' ),
			'img2dataset'                  => array( 'img2dataset', 'training', 'reported' ),
			'icc-crawler'                  => array( 'ICC-Crawler', 'training', 'reported' ),
			'velenpublicwebcrawler'        => array( 'VelenPublicWebCrawler', 'general', 'reported' ),
			'friendlycrawler'              => array( 'FriendlyCrawler', 'training', 'reported' ),
			'sbintuitionsbot'              => array( 'SBIntuitionsBot', 'training', 'reported' ),
			'cotoyogi'                     => array( 'Cotoyogi', 'training', 'reported' ),
			'reflectionbot'                => array( 'Reflectionbot', 'training', 'reported' ),
			'panscient'                    => array( 'Panscient', 'general', 'reported' ),
			'crawl4ai'                     => array( 'Crawl4AI', 'general', 'reported' ),
			'scrybot'                      => array( 'ScryBot', 'user', 'reported' ),
			'echoboxbot'                   => array( 'EchoboxBot', 'general', 'reported' ),
			'factset_spyderbot'            => array( 'Factset_spyderbot', 'training', 'reported' ),
			'isscyberriskcrawler'          => array( 'ISSCyberRiskCrawler', 'training', 'reported' ),
			'semrushbot-ocob'              => array( 'SemrushBot-OCOB', 'user', 'reported' ),
			'semrushbot-swa'               => array( 'SemrushBot-SWA', 'user', 'reported' ),
			'quillbot'                     => array( 'QuillBot', 'user', 'reported' ),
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
