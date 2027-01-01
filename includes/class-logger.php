<?php
/**
 * Logger Class
 *
 * Handles dual-table database operations for bot visit logging.
 * Table 1 (hits): aggregated daily counts per bot + URL.
 * Table 2 (requests): individual raw request rows for detailed views.
 *
 * @package Oblique_AI_Scout
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Oblique_Logger
 */
class Oblique_Logger {

	/**
	 * Initialize the logger.
	 *
	 * @return void
	 */
	public static function init() {
		// No specific initialization needed.
	}

	/**
	 * Get the aggregate hits table name.
	 *
	 * @return string
	 */
	public static function get_hits_table() {
		global $wpdb;
		return $wpdb->prefix . 'oblique_ai_hits';
	}

	/**
	 * Get the raw requests table name.
	 *
	 * @return string
	 */
	public static function get_requests_table() {
		global $wpdb;
		return $wpdb->prefix . 'oblique_ai_requests';
	}

	/**
	 * Log a bot hit into both tables.
	 *
	 * @param string $bot_name   Detected bot label.
	 * @param string $url_path   Normalized URL path.
	 * @param string $user_agent Full user agent string.
	 * @param string $ip_address Anonymized IP address.
	 * @return void
	 */
	public static function log_hit( $bot_name, $url_path, $user_agent, $ip_address ) {
		global $wpdb;

		$date = current_time( 'Y-m-d' );
		$hash = md5( $url_path );

		$hits_table     = self::get_hits_table();
		$requests_table = self::get_requests_table();

		// Atomic upsert into aggregate table.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->query(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix is safe.
				"INSERT INTO {$hits_table} (hit_date, bot_name, url_path, url_hash, hits) VALUES (%s, %s, %s, %s, 1) ON DUPLICATE KEY UPDATE hits = hits + 1",
				$date,
				$bot_name,
				$url_path,
				$hash
			)
		);

		// Raw request row for detailed log view.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$requests_table,
			array(
				'hit_at'     => current_time( 'mysql' ),
				'bot_name'   => $bot_name,
				'url_path'   => $url_path,
				'url_hash'   => $hash,
				'user_agent' => $user_agent,
				'ip_address' => $ip_address,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s' )
		);
	}

	// ------------------------------------------------------------------
	// Dashboard statistics
	// ------------------------------------------------------------------

	/**
	 * Total visits between two site-local dates, both included.
	 *
	 * Reads the daily totals table, which stays small on busy sites.
	 *
	 * @since 1.1.0
	 *
	 * @param string $from_date Y-m-d.
	 * @param string $to_date   Y-m-d.
	 * @return int
	 */
	public static function get_total_for_dates( $from_date, $to_date ) {
		global $wpdb;
		$table = self::get_hits_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$result = $wpdb->get_var(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix is safe.
			$wpdb->prepare( "SELECT SUM(hits) FROM {$table} WHERE hit_date BETWEEN %s AND %s", $from_date, $to_date )
		);

		return (int) $result;
	}

	/**
	 * Visits per bot between two site-local dates (both included), busiest first.
	 *
	 * @since 1.1.0
	 *
	 * @param string $from_date Y-m-d.
	 * @param string $to_date   Y-m-d.
	 * @return array bot_name => visits.
	 */
	public static function get_bot_totals( $from_date, $to_date ) {
		global $wpdb;
		$table = self::get_hits_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix is safe.
				"SELECT bot_name, SUM(hits) AS c FROM {$table} WHERE hit_date BETWEEN %s AND %s GROUP BY bot_name ORDER BY c DESC, bot_name ASC",
				$from_date,
				$to_date
			)
		);

		$totals = array();
		foreach ( (array) $rows as $row ) {
			$totals[ (string) $row->bot_name ] = (int) $row->c;
		}
		return $totals;
	}

	/**
	 * Visits per day between two site-local dates (both included), for the chart.
	 *
	 * Days without visits are returned as 0, so the chart keeps an even time scale.
	 *
	 * @since 1.1.0
	 *
	 * @param string $from_date Y-m-d.
	 * @param string $to_date   Y-m-d.
	 * @return array Y-m-d => visits, oldest first.
	 */
	public static function get_daily_totals( $from_date, $to_date ) {
		global $wpdb;
		$table = self::get_hits_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix is safe.
				"SELECT hit_date AS d, SUM(hits) AS c FROM {$table} WHERE hit_date BETWEEN %s AND %s GROUP BY hit_date",
				$from_date,
				$to_date
			)
		);

		$days = array();
		// Plain calendar dates, so step through them in UTC: no daylight-saving gaps.
		$end = strtotime( $to_date . ' UTC' );
		for ( $day = strtotime( $from_date . ' UTC' ); $day <= $end; $day += DAY_IN_SECONDS ) {
			$days[ gmdate( 'Y-m-d', $day ) ] = 0;
		}
		foreach ( (array) $rows as $row ) {
			$days[ substr( (string) $row->d, 0, 10 ) ] = (int) $row->c;
		}
		return $days;
	}

	/**
	 * Rebuild the daily totals from the request log.
	 *
	 * Before 1.1.0, deleting log entries left the daily totals unchanged.
	 *
	 * @since 1.1.0
	 *
	 * @return void
	 */
	public static function rebuild_daily_totals() {
		global $wpdb;
		$hits     = self::get_hits_table();
		$requests = self::get_requests_table();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table names from $wpdb->prefix are safe.
		$wpdb->query( "DELETE FROM {$hits}" );
		// IGNORE: a visit logged between the two queries already has its row.
		$wpdb->query(
			"INSERT IGNORE INTO {$hits} (hit_date, bot_name, url_path, url_hash, hits)
			SELECT DATE(hit_at), bot_name, MIN(url_path), url_hash, COUNT(*) FROM {$requests} GROUP BY DATE(hit_at), bot_name, url_hash"
		);
		// phpcs:enable
	}

	/**
	 * Get total request count (all time).
	 *
	 * @return int
	 */
	public static function get_total_all() {
		global $wpdb;
		$table = self::get_requests_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name from $wpdb->prefix is safe.
		$result = $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );

		return $result ? (int) $result : 0;
	}

	// ------------------------------------------------------------------
	// Filterable request log with pagination
	// ------------------------------------------------------------------

	/**
	 * Build WHERE clause and args array from filter parameters.
	 *
	 * @param array $filters Associative array of filter values: 'bot' (part of a name), 'bots'
	 *                       (list of exact names, since 1.1.0), 'path', 'ip', 'from', 'to'.
	 * @return array Array with 'where' and 'args' keys.
	 */
	public static function build_query_filters( $filters ) {
		global $wpdb;

		$where = array();
		$args  = array();

		if ( ! empty( $filters['bot'] ) ) {
			$where[] = 'bot_name LIKE %s';
			$args[]  = '%' . $wpdb->esc_like( $filters['bot'] ) . '%';
		}
		if ( isset( $filters['bots'] ) ) {
			$bots = array_values( (array) $filters['bots'] );
			if ( empty( $bots ) ) {
				$where[] = '1=0'; // An empty list matches nothing, not everything.
			} else {
				$where[] = 'bot_name IN (' . implode( ',', array_fill( 0, count( $bots ), '%s' ) ) . ')';
				$args    = array_merge( $args, $bots );
			}
		}
		if ( ! empty( $filters['path'] ) ) {
			$where[] = 'url_path LIKE %s';
			$args[]  = '%' . $wpdb->esc_like( $filters['path'] ) . '%';
		}
		if ( ! empty( $filters['ip'] ) ) {
			$where[] = 'ip_address LIKE %s';
			$args[]  = '%' . $wpdb->esc_like( $filters['ip'] ) . '%';
		}
		if ( ! empty( $filters['from'] ) ) {
			$where[] = 'hit_at >= %s';
			$args[]  = $filters['from'] . ' 00:00:00';
		}
		if ( ! empty( $filters['to'] ) ) {
			$where[] = 'hit_at <= %s';
			$args[]  = $filters['to'] . ' 23:59:59';
		}

		return array(
			'where' => $where,
			'args'  => $args,
		);
	}

	/**
	 * Get filtered request rows with pagination.
	 *
	 * @param array $filters  Associative filter values (bot, path, ip, from, to).
	 * @param int   $per_page Rows per page.
	 * @param int   $paged    Current page number.
	 * @return array Array with 'rows', 'total', and 'total_pages'.
	 */
	public static function get_filtered_requests( $filters, $per_page = 50, $paged = 1 ) {
		global $wpdb;
		$table = self::get_requests_table();

		$query_parts = self::build_query_filters( $filters );
		$where_parts = ! empty( $query_parts['where'] ) ? $query_parts['where'] : array( '1=1' );
		$args        = $query_parts['args'];
		$offset      = ( $paged - 1 ) * $per_page;

		$where_sql = implode( ' AND ', $where_parts );

		// Total count.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name and dynamic where parts are safe.
		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
		if ( ! empty( $args ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
			$total = (int) $wpdb->get_var( $wpdb->prepare( $count_sql, $args ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
			$total = (int) $wpdb->get_var( $count_sql );
		}

		// Fetch page.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name and dynamic where parts are safe.
		$list_sql  = "SELECT id, hit_at, bot_name, url_path, ip_address FROM {$table} WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d";
		$list_args = array_merge( $args, array( $per_page, $offset ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows = (array) $wpdb->get_results( $wpdb->prepare( $list_sql, $list_args ) );

		return array(
			'rows'        => $rows,
			'total'       => $total,
			'total_pages' => max( 1, (int) ceil( $total / $per_page ) ),
		);
	}

	/**
	 * Get distinct bot names that exist in the requests table.
	 *
	 * @return array List of bot name strings.
	 */
	public static function get_logged_bot_names() {
		global $wpdb;
		$table = self::get_requests_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name from $wpdb->prefix is safe.
		$results = $wpdb->get_col( "SELECT DISTINCT bot_name FROM {$table} ORDER BY bot_name ASC LIMIT 200" );

		return is_array( $results ) ? $results : array();
	}

	/**
	 * Logged bot names grouped by category.
	 *
	 * @since 1.1.0
	 *
	 * @return array category key => list of bot names; only categories with visits.
	 */
	public static function get_logged_bots_by_category() {
		$groups = array();
		foreach ( self::get_logged_bot_names() as $bot ) {
			$groups[ Oblique_Bot_Detector::get_category( $bot ) ][] = $bot;
		}
		return $groups;
	}

	// ------------------------------------------------------------------
	// Delete operations
	// ------------------------------------------------------------------

	/**
	 * Take requests that are about to be deleted out of the daily totals.
	 *
	 * @param string $where_sql WHERE conditions with placeholders.
	 * @param array  $args      Values for the placeholders.
	 * @return void
	 */
	private static function subtract_from_daily_totals( $where_sql, $args ) {
		global $wpdb;
		$hits     = self::get_hits_table();
		$requests = self::get_requests_table();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table names from $wpdb->prefix are safe; conditions use placeholders.
		$sql    = "SELECT DATE(hit_at) AS d, bot_name, url_hash, COUNT(*) AS c FROM {$requests} WHERE {$where_sql} GROUP BY DATE(hit_at), bot_name, url_hash";
		$groups = $wpdb->get_results( empty( $args ) ? $sql : $wpdb->prepare( $sql, $args ) );

		foreach ( (array) $groups as $group ) {
			$count = (int) $group->c;
			// The column is unsigned: remove rows that would reach 0, lower the rest.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$hits} WHERE hit_date = %s AND bot_name = %s AND url_hash = %s AND hits <= %d", $group->d, $group->bot_name, $group->url_hash, $count ) );
			$wpdb->query( $wpdb->prepare( "UPDATE {$hits} SET hits = hits - %d WHERE hit_date = %s AND bot_name = %s AND url_hash = %s", $count, $group->d, $group->bot_name, $group->url_hash ) );
		}
		// phpcs:enable
	}

	/**
	 * Delete selected request rows by ID.
	 *
	 * @param array $ids Array of integer IDs.
	 * @return int Number of rows deleted.
	 */
	public static function delete_selected( $ids ) {
		global $wpdb;
		$table = self::get_requests_table();

		$ids = array_map( 'absint', $ids );
		$ids = array_values(
			array_filter(
				$ids,
				function ( $i ) {
					return $i > 0;
				}
			)
		);

		if ( empty( $ids ) ) {
			return 0;
		}

		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		self::subtract_from_daily_totals( "id IN ({$placeholders})", $ids );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$deleted = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id IN ({$placeholders})", $ids ) );
		if ( $deleted > 0 ) {
			Oblique_Blindspot_Analyzer::flush_cache();
		}

		return $deleted;
	}

	/**
	 * Delete request rows matching filters.
	 *
	 * @param array $filters Associative filter values.
	 * @return int Number of rows deleted.
	 */
	public static function delete_filtered( $filters ) {
		global $wpdb;
		$table = self::get_requests_table();

		$query_parts = self::build_query_filters( $filters );
		$where_parts = ! empty( $query_parts['where'] ) ? $query_parts['where'] : array( '1=1' );
		$args        = $query_parts['args'];

		self::subtract_from_daily_totals( implode( ' AND ', $where_parts ), $args );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix is safe.
		$sql = "DELETE FROM {$table} WHERE " . implode( ' AND ', $where_parts );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$deleted = (int) $wpdb->query( $wpdb->prepare( $sql, $args ) );
		if ( $deleted > 0 ) {
			Oblique_Blindspot_Analyzer::flush_cache();
		}

		return $deleted;
	}

	/**
	 * Get visited URL paths within a time period (for blind spots analysis).
	 *
	 * @param int $days Number of days to look back.
	 * @return array List of URL path strings.
	 */
	public static function get_visited_paths( $days = 30 ) {
		global $wpdb;
		$table = self::get_requests_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$results = $wpdb->get_col(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix is safe.
				"SELECT DISTINCT url_path FROM {$table} WHERE hit_at >= %s",
				// hit_at is stored in site-local time; the database clock may be in another zone.
				wp_date( 'Y-m-d H:i:s', time() - absint( $days ) * DAY_IN_SECONDS )
			)
		);

		return is_array( $results ) ? $results : array();
	}

	/**
	 * Check if the requests table exists.
	 *
	 * @return bool
	 */
	public static function table_exists() {
		global $wpdb;
		$table = self::get_requests_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
		return $result === $table;
	}
}
