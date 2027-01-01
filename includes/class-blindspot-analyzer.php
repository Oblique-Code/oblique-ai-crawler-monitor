<?php
/**
 * Blindspot Analyzer Class
 *
 * Identifies published pages that have NOT been crawled by AI bots
 * and calculates an AI Discovery Score for each.
 *
 * @package Oblique_AI_Scout
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Oblique_Blindspot_Analyzer
 */
class Oblique_Blindspot_Analyzer {

	/**
	 * Transient key prefix; the look-back in days is appended.
	 */
	const CACHE_PREFIX = 'oblique_ai_scout_blindspots_';

	/**
	 * Option listing the look-back values (days) that have a cached result.
	 */
	const CACHE_INDEX_OPTION = 'oblique_ai_scout_blindspot_days';

	/**
	 * Most recent posts scanned, so very large sites stay fast.
	 */
	const MAX_POSTS = 2000;

	/**
	 * Posts loaded at a time.
	 */
	const BATCH_SIZE = 100;

	/**
	 * Look-back values the plugin's own screens use.
	 *
	 * @var int[]
	 */
	private static $default_days = array( 7, 30, 90, 365 );

	/**
	 * Clear cached results when the set of published content changes.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'transition_post_status', array( __CLASS__, 'on_status_change' ), 10, 3 );
		add_action( 'after_delete_post', array( __CLASS__, 'on_delete' ), 10, 2 );
		// The content types to scan are a setting.
		add_action( 'add_option_oblique_ai_scout_settings', array( __CLASS__, 'flush_cache' ), 10, 0 );
		add_action( 'update_option_oblique_ai_scout_settings', array( __CLASS__, 'flush_cache' ), 10, 0 );
	}

	/**
	 * Clear the cache when a scanned post enters, leaves or changes while published.
	 *
	 * Covers publish, unpublish (draft, pending, private, future), trash, and edits
	 * to a published post (title, slug and content feed the list and its scores).
	 *
	 * @param string  $new_status New status.
	 * @param string  $old_status Old status.
	 * @param WP_Post $post       Post.
	 * @return void
	 */
	public static function on_status_change( $new_status, $old_status, $post ) {
		if ( 'publish' !== $new_status && 'publish' !== $old_status ) {
			return;
		}
		if ( $post instanceof WP_Post && self::is_scanned_type( $post->post_type ) ) {
			self::flush_cache();
		}
	}

	/**
	 * Clear the cache when a scanned post is deleted.
	 *
	 * Deleting skips transition_post_status, so a published post deleted without
	 * going through the trash would otherwise stay listed.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post (passed since WordPress 6.2).
	 * @return void
	 */
	public static function on_delete( $post_id, $post = null ) {
		if ( ! $post instanceof WP_Post || self::is_scanned_type( $post->post_type ) ) {
			self::flush_cache();
		}
	}

	/**
	 * Delete every cached Content Insights result.
	 *
	 * @since 1.0.2
	 *
	 * @return void
	 */
	public static function flush_cache() {
		$days = array_merge( self::$default_days, array_map( 'absint', (array) get_option( self::CACHE_INDEX_OPTION, array() ) ) );
		foreach ( array_unique( $days ) as $day ) {
			delete_transient( self::CACHE_PREFIX . $day );
		}
	}

	/**
	 * Whether Content Insights scans a post type.
	 *
	 * @param string $post_type Post type.
	 * @return bool
	 */
	private static function is_scanned_type( $post_type ) {
		$args = self::get_post_args();
		return in_array( $post_type, (array) $args['post_type'], true ) || 'any' === $args['post_type'];
	}

	/**
	 * Query args for the posts Content Insights scans.
	 *
	 * @return array
	 */
	private static function get_post_args() {
		$settings  = Oblique_Admin_Page::get_settings();
		$post_args = array(
			'post_type'      => $settings['post_types'],
			'post_status'    => 'publish',
			'posts_per_page' => self::MAX_POSTS,
			'orderby'        => 'date',
			'order'          => 'DESC',
		);

		/**
		 * Filter the post query args for blind spot analysis.
		 *
		 * Only the most recent posts are scanned; change 'posts_per_page' to scan
		 * more or fewer (-1 for all).
		 *
		 * @param array $post_args WP_Query args.
		 */
		$post_args = (array) apply_filters( 'oblique_ai_scout_blindspot_post_args', $post_args );
		if ( ! isset( $post_args['post_type'] ) ) {
			$post_args['post_type'] = 'post';
		}
		$post_args['fields'] = 'ids'; // Posts are loaded in batches afterwards.
		return $post_args;
	}

	/**
	 * Get pages not visited by AI bots, with pagination.
	 *
	 * @param int  $days          Number of days to look back.
	 * @param int  $page          Current page number.
	 * @param int  $per_page      Items per page.
	 * @param bool $force_refresh Force cache refresh.
	 * @return array Array with pages, total, per_page, current_page, total_pages, scanned (posts
	 *               looked at) and limited (true when older posts were left out).
	 */
	public static function get_ignored_pages( $days = 30, $page = 1, $per_page = 50, $force_refresh = false ) {
		$days      = absint( $days );
		$cache_key = self::CACHE_PREFIX . $days;

		if ( ! $force_refresh ) {
			$cached = get_transient( $cache_key );
			// Results cached before 1.1.0 have no 'scanned' key: build them again.
			if ( is_array( $cached ) && isset( $cached['scanned'], $cached['ignored'], $cached['limited'] ) ) {
				return self::paginate( $cached, $page, $per_page );
			}
		}

		$post_args = self::get_post_args();
		$all_ids   = get_posts( $post_args );
		$limit     = isset( $post_args['posts_per_page'] ) ? (int) $post_args['posts_per_page'] : 0;

		if ( empty( $all_ids ) ) {
			return self::paginate(
				array(
					'scanned' => 0,
					'limited' => false,
					'ignored' => array(),
				),
				$page,
				$per_page
			);
		}

		// Paths visited by AI bots, as keys for fast lookups.
		$visited_paths = array_flip( Oblique_Logger::get_visited_paths( $days ) );

		// Find pages whose permalink path is NOT in visited set.
		$ignored = array();

		foreach ( array_chunk( $all_ids, self::BATCH_SIZE ) as $batch ) {
			// One query per batch for posts, terms (permalinks) and meta (scores).
			_prime_post_caches( $batch, true, true );

			foreach ( $batch as $post_id ) {
				$permalink = get_permalink( $post_id );
				$path      = (string) wp_parse_url( $permalink, PHP_URL_PATH );

				if ( isset( $visited_paths[ $path ] ) ) {
					continue;
				}
				$post = get_post( $post_id );
				if ( ! $post ) {
					continue;
				}

				$ignored[] = array(
					'id'        => $post_id,
					'title'     => $post->post_title,
					'type'      => $post->post_type,
					'date'      => $post->post_date,
					'permalink' => $permalink,
					'ai_score'  => self::calculate_score( $post ),
				);
			}
		}

		// Sort by score ascending (lowest = needs most attention).
		usort(
			$ignored,
			function ( $a, $b ) {
				return $a['ai_score'] - $b['ai_score'];
			}
		);

		$result = array(
			'scanned' => count( $all_ids ),
			'limited' => $limit > 0 && count( $all_ids ) >= $limit,
			'ignored' => $ignored,
		);

		// Cache for 6 hours, and note the look-back so flush_cache() can find it.
		set_transient( $cache_key, $result, 6 * HOUR_IN_SECONDS );
		$cached_days = array_map( 'absint', (array) get_option( self::CACHE_INDEX_OPTION, array() ) );
		if ( ! in_array( $days, $cached_days, true ) && ! in_array( $days, self::$default_days, true ) ) {
			$cached_days[] = $days;
			update_option( self::CACHE_INDEX_OPTION, $cached_days, false );
		}

		return self::paginate( $result, $page, $per_page );
	}

	/**
	 * Calculate AI Discovery Score for a post (0–100).
	 *
	 * Higher score = better optimized for AI discovery.
	 *
	 * @param WP_Post $post The post object.
	 * @return int Score from 0 to 100.
	 */
	public static function calculate_score( $post ) {
		$score = 100;

		// Content length.
		$word_count = str_word_count( wp_strip_all_tags( $post->post_content ) );
		if ( $word_count < 100 ) {
			$score -= 30;
		} elseif ( $word_count < 300 ) {
			$score -= 20;
		} elseif ( $word_count < 500 ) {
			$score -= 10;
		}

		// Title quality.
		if ( empty( $post->post_title ) || strlen( $post->post_title ) < 10 ) {
			$score -= 15;
		}

		// Excerpt presence.
		if ( empty( $post->post_excerpt ) ) {
			$score -= 10;
		}

		// Featured image.
		if ( ! has_post_thumbnail( $post->ID ) ) {
			$score -= 5;
		}

		// Post age penalty.
		$age_days = ( time() - strtotime( $post->post_date ) ) / DAY_IN_SECONDS;
		if ( $age_days > 365 ) {
			$score -= 5;
		}

		// Yoast SEO checks (if available).
		if ( class_exists( 'WPSEO_Meta' ) && method_exists( 'WPSEO_Meta', 'get_value' ) ) {
			$meta_desc = WPSEO_Meta::get_value( 'metadesc', $post->ID );
			if ( empty( $meta_desc ) ) {
				$score -= 15;
			}
			$noindex = WPSEO_Meta::get_value( 'meta-robots-noindex', $post->ID );
			if ( '1' === $noindex ) {
				$score -= 40;
			}
		}

		/**
		 * Filter the AI discovery score for a post.
		 *
		 * @param int     $score   Calculated score.
		 * @param WP_Post $post    The post object.
		 */
		$score = (int) apply_filters( 'oblique_ai_scout_discovery_score', $score, $post );

		return max( 0, min( 100, $score ) );
	}

	/**
	 * One page of an analysis result.
	 *
	 * @param array $result   Array with 'scanned', 'limited' and 'ignored'.
	 * @param int   $page     Current page.
	 * @param int   $per_page Items per page.
	 * @return array
	 */
	private static function paginate( $result, $page, $per_page ) {
		$total = count( $result['ignored'] );

		return array(
			'pages'        => array_slice( $result['ignored'], ( $page - 1 ) * $per_page, $per_page ),
			'total'        => $total,
			'per_page'     => $per_page,
			'current_page' => $page,
			'total_pages'  => (int) ceil( $total / $per_page ),
			'scanned'      => $result['scanned'],
			'limited'      => $result['limited'],
		);
	}
}
