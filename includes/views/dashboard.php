<?php
/**
 * Dashboard view.
 *
 * Header, KPI cards with trends, category breakdown, daily chart and bot leaderboard for the chosen range,
 * recent activity, content insights. Bots are identified by user agent, never verified.
 *
 * @package Oblique_AI_Scout
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Handle "Delete selected" first, so every number below reflects it.
$oblique_notice = '';
if ( isset( $_POST['oblique_action'] ) ) {
	check_admin_referer( 'oblique_log_action', 'oblique_log_nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Unauthorized.', 'oblique-ai-crawler-monitor' ) );
	}

	if ( 'delete_selected' === sanitize_text_field( wp_unslash( $_POST['oblique_action'] ) ) ) {
		$oblique_ids     = isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ? array_map( 'absint', $_POST['ids'] ) : array();
		$oblique_deleted = Oblique_Logger::delete_selected( $oblique_ids );
		$oblique_notice  = sprintf(
			/* translators: %d = number of deleted entries. */
			_n( '%d entry removed.', '%d entries removed.', $oblique_deleted, 'oblique-ai-crawler-monitor' ),
			$oblique_deleted
		);
	}
}

// View options from the URL. They only change what is shown, so no nonce is needed.
// phpcs:disable WordPress.Security.NonceVerification.Recommended
$oblique_ranges   = array( 7, 30, 90 );
$oblique_range    = isset( $_GET['range'] ) ? absint( $_GET['range'] ) : 30;
$oblique_range    = in_array( $oblique_range, $oblique_ranges, true ) ? $oblique_range : 30;
$oblique_category = isset( $_GET['category'] ) ? sanitize_key( wp_unslash( $_GET['category'] ) ) : '';
$oblique_per_page = isset( $_GET['per_page'] ) ? max( 10, min( 100, absint( $_GET['per_page'] ) ) ) : 15;
$oblique_paged    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
// phpcs:enable

// Daily totals are stored per site-local date. A range is today plus the days before it.
$oblique_now   = time();
$oblique_date  = static function ( $days_ago ) {
	return current_datetime()->modify( '-' . (int) $days_ago . ' days' )->format( 'Y-m-d' );
};
$oblique_today = $oblique_date( 0 );
$oblique_from  = $oblique_date( $oblique_range - 1 );

$oblique_bot_counts = Oblique_Logger::get_bot_totals( $oblique_from, $oblique_today );
$oblique_total      = array_sum( $oblique_bot_counts );
$oblique_daily      = Oblique_Logger::get_daily_totals( $oblique_from, $oblique_today );
$oblique_top_bots   = array_slice( $oblique_bot_counts, 0, 6, true );
$oblique_visits_1   = Oblique_Logger::get_total_for_dates( $oblique_today, $oblique_today );
$oblique_visits_2   = Oblique_Logger::get_total_for_dates( $oblique_date( 1 ), $oblique_date( 1 ) );

// Compare with the previous period only when its visits are still kept in full.
$oblique_retention  = Oblique_Admin_Page::get_retention_days();
$oblique_comparable = $oblique_retention >= 2 * $oblique_range;
$oblique_previous   = $oblique_comparable
	? Oblique_Logger::get_total_for_dates( $oblique_date( 2 * $oblique_range - 1 ), $oblique_date( $oblique_range ) )
	: 0;

/* translators: %s = number of days. */
$oblique_range_label = sprintf( __( 'Last %s days', 'oblique-ai-crawler-monitor' ), number_format_i18n( $oblique_range ) );

// Visits per category in the range, in the registry's category order.
$oblique_cat_labels = Oblique_Bot_Detector::get_category_labels();
$oblique_cat_counts = array_fill_keys( array( 'training', 'search', 'user', 'agent', 'preview', 'general' ), 0 );
foreach ( $oblique_bot_counts as $oblique_bot => $oblique_n ) {
	$oblique_info = Oblique_Bot_Detector::get_bot_info( $oblique_bot );
	if ( isset( $oblique_cat_counts[ $oblique_info['category'] ] ) ) {
		$oblique_cat_counts[ $oblique_info['category'] ] += $oblique_n;
	}
}

// Recent activity, optionally for one bot category.
$oblique_logged_cats = Oblique_Logger::get_logged_bots_by_category();
$oblique_category    = isset( $oblique_cat_labels[ $oblique_category ] ) ? $oblique_category : '';
$oblique_filters     = array();
if ( '' !== $oblique_category ) {
	$oblique_filters['bots'] = isset( $oblique_logged_cats[ $oblique_category ] ) ? $oblique_logged_cats[ $oblique_category ] : array();
}
$oblique_result     = Oblique_Logger::get_filtered_requests( $oblique_filters, $oblique_per_page, $oblique_paged );
$oblique_feed_rows  = $oblique_result['rows'];
$oblique_feed_total = $oblique_result['total'];
$oblique_feed_pages = $oblique_result['total_pages'];

// Content insights and coverage.
$oblique_radar        = Oblique_Blindspot_Analyzer::get_ignored_pages( 30, 1, 6 );
$oblique_undiscovered = $oblique_radar['total'];
$oblique_scanned      = $oblique_radar['scanned'];
$oblique_coverage     = $oblique_scanned > 0
	? (int) round( ( ( $oblique_scanned - $oblique_undiscovered ) / $oblique_scanned ) * 100 )
	: 0;

/**
 * Trend pill markup comparing a value with the previous period.
 *
 * @param int $current  This period.
 * @param int $previous Previous period.
 * @return string Escaped HTML, or '' when there is no previous data.
 */
$oblique_trend = static function ( $current, $previous ) {
	if ( $previous <= 0 ) {
		return '';
	}
	$change = (int) round( ( ( $current - $previous ) / $previous ) * 100 );
	if ( 0 === $change ) {
		return '<span class="oais-trend oais-trend--flat">' . esc_html__( '0%', 'oblique-ai-crawler-monitor' ) . '</span>';
	}
	$up    = $change > 0;
	$label = $up
		/* translators: %d = percentage increase. */
		? sprintf( __( '%d%% more than the previous period', 'oblique-ai-crawler-monitor' ), $change )
		/* translators: %d = percentage decrease. */
		: sprintf( __( '%d%% less than the previous period', 'oblique-ai-crawler-monitor' ), abs( $change ) );
	return '<span class="oais-trend oais-trend--' . ( $up ? 'up' : 'down' ) . '" title="' . esc_attr( $label ) . '">'
		. '<span aria-hidden="true">' . ( $up ? '▲ ' : '▼ ' ) . esc_html( number_format_i18n( abs( $change ) ) ) . '%</span>'
		. '<span class="screen-reader-text">' . esc_html( $label ) . '</span></span>';
};

/**
 * Category text + status marker for a bot.
 *
 * @param string $bot Bot label.
 * @return string Escaped HTML.
 */
$oblique_bot_meta = static function ( $bot ) use ( $oblique_cat_labels ) {
	$info     = Oblique_Bot_Detector::get_bot_info( $bot );
	$category = isset( $oblique_cat_labels[ $info['category'] ] ) ? $oblique_cat_labels[ $info['category'] ] : $oblique_cat_labels['other'];
	$statuses = array(
		'official' => __( 'Official', 'oblique-ai-crawler-monitor' ),
		'legacy'   => __( 'Legacy', 'oblique-ai-crawler-monitor' ),
		'reported' => __( 'Reported', 'oblique-ai-crawler-monitor' ),
		'custom'   => __( 'Custom', 'oblique-ai-crawler-monitor' ),
	);
	$status   = isset( $statuses[ $info['status'] ] ) ? $info['status'] : 'custom';
	return '<span>' . esc_html( $category ) . '</span>'
		. '<span class="oais-status oais-status--' . esc_attr( $status ) . '">' . esc_html( $statuses[ $status ] ) . '</span>';
};

// Links on this screen keep the other view options.
$oblique_view_url = static function ( $args ) use ( $oblique_range, $oblique_category, $oblique_per_page ) {
	return add_query_arg(
		array_filter(
			array_merge(
				array(
					'page'     => 'oblique-ai-crawler-monitor',
					'range'    => $oblique_range,
					'category' => $oblique_category,
					'per_page' => $oblique_per_page,
				),
				$args
			)
		),
		admin_url( 'admin.php' )
	);
};

$oblique_export_url = add_query_arg(
	array(
		'page'           => 'oblique-ai-crawler-monitor',
		'oblique_export' => '1',
		'_oblique_nonce' => wp_create_nonce( 'oblique_export_csv' ),
	),
	admin_url( 'admin.php' )
);
?>

<div class="wrap oais-wrap">

	<div class="oais-header">
		<div class="oais-header__left">
			<h1 class="oais-header__title">
				<span class="oais-mark" aria-hidden="true"><i></i><i></i></span>
				<?php echo esc_html__( 'AI Crawler Monitor', 'oblique-ai-crawler-monitor' ); ?>
			</h1>
			<span class="oais-badge"><?php echo esc_html( 'v' . OBLIQUE_AI_SCOUT_VERSION ); ?></span>
		</div>
		<div class="oais-header__right">
			<nav class="oais-range" aria-label="<?php echo esc_attr__( 'Date range', 'oblique-ai-crawler-monitor' ); ?>">
				<?php foreach ( $oblique_ranges as $oblique_days ) : ?>
					<a class="button<?php echo $oblique_days === $oblique_range ? ' button-primary' : ''; ?>" href="<?php echo esc_url( $oblique_view_url( array( 'range' => $oblique_days ) ) ); ?>"<?php echo $oblique_days === $oblique_range ? ' aria-current="true"' : ''; ?>>
						<?php
						/* translators: %s = number of days. */
						echo esc_html( sprintf( __( '%s days', 'oblique-ai-crawler-monitor' ), number_format_i18n( $oblique_days ) ) );
						?>
					</a>
				<?php endforeach; ?>
			</nav>
			<a href="<?php echo esc_url( $oblique_export_url ); ?>" class="button">
				<span class="dashicons dashicons-download" aria-hidden="true"></span><?php echo esc_html__( 'Export CSV', 'oblique-ai-crawler-monitor' ); ?>
			</a>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=oblique-ai-crawler-monitor-settings' ) ); ?>" class="button">
				<span class="dashicons dashicons-admin-generic" aria-hidden="true"></span><?php echo esc_html__( 'Settings', 'oblique-ai-crawler-monitor' ); ?>
			</a>
		</div>
	</div>
	<hr class="wp-header-end">

	<?php if ( '' !== $oblique_notice ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $oblique_notice ); ?></p></div>
	<?php endif; ?>

	<!-- KPI cards -->
	<div class="oais-kpis">
		<div class="oais-kpi">
			<span class="oais-kpi__label">
				<?php
				/* translators: %s = number of days. */
				echo esc_html( sprintf( __( 'Visits, last %s days', 'oblique-ai-crawler-monitor' ), number_format_i18n( $oblique_range ) ) );
				?>
			</span>
			<div class="oais-kpi__row">
				<span class="oais-kpi__value"><?php echo esc_html( number_format_i18n( $oblique_total ) ); ?></span>
				<?php echo $oblique_trend( $oblique_total, $oblique_previous ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
			</div>
			<span class="oais-kpi__hint">
				<?php
				if ( $oblique_comparable ) {
					/* translators: %s = number of days. */
					echo esc_html( sprintf( __( 'vs previous %s days', 'oblique-ai-crawler-monitor' ), number_format_i18n( $oblique_range ) ) );
				} else {
					/* translators: %s = number of days. */
					echo esc_html( sprintf( __( 'visits are kept for %s days', 'oblique-ai-crawler-monitor' ), number_format_i18n( $oblique_retention ) ) );
				}
				?>
			</span>
		</div>
		<div class="oais-kpi">
			<span class="oais-kpi__label"><?php echo esc_html__( 'Visits today', 'oblique-ai-crawler-monitor' ); ?></span>
			<div class="oais-kpi__row">
				<span class="oais-kpi__value"><?php echo esc_html( number_format_i18n( $oblique_visits_1 ) ); ?></span>
			</div>
			<span class="oais-kpi__hint">
				<?php
				/* translators: %s = number of visits. */
				echo esc_html( sprintf( __( '%s yesterday', 'oblique-ai-crawler-monitor' ), number_format_i18n( $oblique_visits_2 ) ) );
				?>
			</span>
		</div>
		<div class="oais-kpi">
			<span class="oais-kpi__label">
				<?php
				/* translators: %s = number of days. */
				echo esc_html( sprintf( __( 'Unique bots, last %s days', 'oblique-ai-crawler-monitor' ), number_format_i18n( $oblique_range ) ) );
				?>
			</span>
			<div class="oais-kpi__row">
				<span class="oais-kpi__value"><?php echo esc_html( number_format_i18n( count( $oblique_bot_counts ) ) ); ?></span>
			</div>
			<span class="oais-kpi__hint">
				<?php
				/* translators: %s = number of bot signatures. */
				echo esc_html( sprintf( __( 'of %s we can identify', 'oblique-ai-crawler-monitor' ), number_format_i18n( Oblique_Bot_Detector::get_bot_count() ) ) );
				?>
			</span>
		</div>
		<div class="oais-kpi">
			<span class="oais-kpi__label"><?php echo esc_html__( 'AI coverage, last 30 days', 'oblique-ai-crawler-monitor' ); ?></span>
			<div class="oais-kpi__row">
				<span class="oais-kpi__value"><?php echo esc_html( number_format_i18n( $oblique_coverage ) ); ?>%</span>
			</div>
			<span class="oais-kpi__hint">
				<?php
				echo esc_html(
					$oblique_radar['limited']
						/* translators: %s = number of pages. */
						? sprintf( __( 'of the %s newest pages visited by AI bots', 'oblique-ai-crawler-monitor' ), number_format_i18n( $oblique_scanned ) )
						: __( 'of published pages visited by AI bots', 'oblique-ai-crawler-monitor' )
				);
				?>
			</span>
		</div>
	</div>

	<!-- Category breakdown -->
	<section class="oais-panel" aria-labelledby="oais-cats-title">
		<div class="oais-panel__head">
			<h2 id="oais-cats-title"><?php echo esc_html__( 'Visits by bot type', 'oblique-ai-crawler-monitor' ); ?></h2>
			<span class="oais-panel__sub"><?php echo esc_html( $oblique_range_label ); ?></span>
		</div>
		<div class="oais-cats">
			<?php
			foreach ( $oblique_cat_counts as $oblique_cat => $oblique_n ) :
				$oblique_share = $oblique_total > 0 ? (int) round( $oblique_n / $oblique_total * 100 ) : 0;
				?>
				<div class="oais-cat">
					<span class="oais-cat__label"><?php echo esc_html( $oblique_cat_labels[ $oblique_cat ] ); ?></span>
					<span class="oais-cat__value"><?php echo esc_html( number_format_i18n( $oblique_n ) ); ?></span>
					<div class="oais-bar" role="img" aria-label="<?php /* translators: %d = percent of visits. */ echo esc_attr( sprintf( __( '%d%% of visits', 'oblique-ai-crawler-monitor' ), $oblique_share ) ); ?>">
						<span style="width: <?php echo (int) $oblique_share; ?>%"></span>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
	</section>

	<!-- Chart + leaderboard -->
	<div class="oais-grid">
		<section class="oais-panel" aria-labelledby="oais-chart-title">
			<div class="oais-panel__head">
				<h2 id="oais-chart-title">
					<?php
					/* translators: %s = number of days. */
					echo esc_html( sprintf( __( '%s-day activity', 'oblique-ai-crawler-monitor' ), number_format_i18n( $oblique_range ) ) );
					?>
				</h2>
				<span class="oais-panel__sub"><?php echo esc_html__( 'Visits per day', 'oblique-ai-crawler-monitor' ); ?></span>
			</div>
			<div class="oais-panel__body oais-chart">
				<?php
				$oblique_max = max( $oblique_daily );

				if ( $oblique_max > 0 ) :
					$oblique_w  = 640;
					$oblique_h  = 200;
					$oblique_ml = 36;
					$oblique_mr = 8;
					$oblique_mt = 12;
					$oblique_mb = 20;
					$oblique_pw = $oblique_w - $oblique_ml - $oblique_mr;
					$oblique_ph = $oblique_h - $oblique_mt - $oblique_mb;
					$oblique_st = $oblique_pw / ( $oblique_range - 1 );
					$oblique_cx = $oblique_ml;

					$oblique_pts = array();
					foreach ( $oblique_daily as $oblique_day => $oblique_n ) {
						$oblique_cy    = $oblique_mt + $oblique_ph - ( $oblique_n / $oblique_max ) * $oblique_ph;
						$oblique_pts[] = array( round( $oblique_cx, 1 ), round( $oblique_cy, 1 ), $oblique_day, $oblique_n );
						$oblique_cx   += $oblique_st;
					}

					$oblique_line = array();
					foreach ( $oblique_pts as $oblique_p ) {
						$oblique_line[] = $oblique_p[0] . ',' . $oblique_p[1];
					}
					$oblique_base = $oblique_mt + $oblique_ph;
					$oblique_last = end( $oblique_pts );
					$oblique_area = 'M ' . $oblique_pts[0][0] . ' ' . $oblique_base;
					foreach ( $oblique_pts as $oblique_p ) {
						$oblique_area .= ' L ' . $oblique_p[0] . ' ' . $oblique_p[1];
					}
					$oblique_area .= ' L ' . $oblique_last[0] . ' ' . $oblique_base . ' Z';
					?>
					<svg role="img" aria-labelledby="oais-chart-title" viewBox="0 0 <?php echo (int) $oblique_w; ?> <?php echo (int) $oblique_h; ?>">
						<defs>
							<linearGradient id="oaisArea" x1="0" y1="0" x2="0" y2="1">
								<stop offset="0%" stop-color="currentColor" stop-opacity="0.22"/>
								<stop offset="100%" stop-color="currentColor" stop-opacity="0"/>
							</linearGradient>
						</defs>
						<?php
						for ( $oblique_g = 0; $oblique_g <= 3; $oblique_g++ ) :
							$oblique_gy = $oblique_mt + $oblique_ph - $oblique_ph * ( $oblique_g / 3 );
							?>
							<line class="oais-chart__grid" x1="<?php echo (int) $oblique_ml; ?>" y1="<?php echo (int) $oblique_gy; ?>" x2="<?php echo (int) ( $oblique_ml + $oblique_pw ); ?>" y2="<?php echo (int) $oblique_gy; ?>"/>
							<text class="oais-chart__axis" x="<?php echo (int) ( $oblique_ml - 8 ); ?>" y="<?php echo (int) ( $oblique_gy + 4 ); ?>" text-anchor="end"><?php echo esc_html( number_format_i18n( round( $oblique_max * $oblique_g / 3 ) ) ); ?></text>
						<?php endfor; ?>
						<path d="<?php echo esc_attr( $oblique_area ); ?>" fill="url(#oaisArea)"/>
						<polyline points="<?php echo esc_attr( implode( ' ', $oblique_line ) ); ?>" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"/>
						<?php foreach ( $oblique_pts as $oblique_p ) : ?>
							<circle cx="<?php echo esc_attr( $oblique_p[0] ); ?>" cy="<?php echo esc_attr( $oblique_p[1] ); ?>" r="<?php echo 90 === $oblique_range ? 2 : 3; ?>" fill="currentColor"><title><?php echo esc_html( $oblique_p[2] . ': ' . number_format_i18n( $oblique_p[3] ) ); ?></title></circle>
						<?php endforeach; ?>
					</svg>
				<?php else : ?>
					<div class="oais-empty">
						<span class="dashicons dashicons-chart-area" aria-hidden="true"></span>
						<p><?php echo esc_html__( 'No AI bot visits in this period.', 'oblique-ai-crawler-monitor' ); ?></p>
					</div>
				<?php endif; ?>
			</div>
		</section>

		<section class="oais-panel" aria-labelledby="oais-board-title">
			<div class="oais-panel__head">
				<h2 id="oais-board-title"><?php echo esc_html__( 'Bot leaderboard', 'oblique-ai-crawler-monitor' ); ?></h2>
				<span class="oais-panel__sub"><?php echo esc_html( $oblique_range_label ); ?></span>
			</div>
			<div class="oais-panel__body--flush">
				<?php if ( ! empty( $oblique_top_bots ) ) : ?>
					<ol class="oais-leaderboard">
						<?php
						$oblique_rank = 0;
						foreach ( $oblique_top_bots as $oblique_bot => $oblique_n ) :
							$oblique_bot = (string) $oblique_bot;
							++$oblique_rank;
							?>
							<li class="oais-leaderboard__item">
								<span class="oais-leaderboard__rank">#<?php echo (int) $oblique_rank; ?></span>
								<span class="oais-bot-badge" aria-hidden="true"><?php echo esc_html( Oblique_Bot_Detector::get_bot_initials( $oblique_bot ) ); ?></span>
								<span class="oais-leaderboard__main">
									<span class="oais-leaderboard__name"><?php echo esc_html( $oblique_bot ); ?></span>
									<span class="oais-meta"><?php echo $oblique_bot_meta( $oblique_bot ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?></span>
								</span>
								<span class="oais-count"><?php echo esc_html( number_format_i18n( $oblique_n ) ); ?></span>
							</li>
						<?php endforeach; ?>
					</ol>
				<?php else : ?>
					<div class="oais-empty">
						<span class="dashicons dashicons-groups" aria-hidden="true"></span>
						<p><?php echo esc_html__( 'No bots identified in this period.', 'oblique-ai-crawler-monitor' ); ?></p>
					</div>
				<?php endif; ?>
			</div>
		</section>
	</div>

	<!-- Recent activity -->
	<section class="oais-panel" aria-labelledby="oais-activity-title">
		<div class="oais-panel__head">
			<h2 id="oais-activity-title"><?php echo esc_html__( 'Recent activity', 'oblique-ai-crawler-monitor' ); ?></h2>
			<span class="oais-panel__sub">
				<?php
				/* translators: %s = number of logged visits. */
				echo esc_html( sprintf( __( '%s visits logged', 'oblique-ai-crawler-monitor' ), number_format_i18n( $oblique_feed_total ) ) );
				?>
			</span>
		</div>
		<div class="oais-panel__body--flush">
			<?php if ( '' !== $oblique_category || count( $oblique_logged_cats ) > 1 ) : ?>
				<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="oais-filter">
					<input type="hidden" name="page" value="oblique-ai-crawler-monitor">
					<input type="hidden" name="range" value="<?php echo (int) $oblique_range; ?>">
					<input type="hidden" name="per_page" value="<?php echo (int) $oblique_per_page; ?>">
					<label for="oais-category" class="screen-reader-text"><?php echo esc_html__( 'Bot type', 'oblique-ai-crawler-monitor' ); ?></label>
					<select id="oais-category" name="category">
						<option value=""><?php echo esc_html__( 'All bot types', 'oblique-ai-crawler-monitor' ); ?></option>
						<?php
						foreach ( $oblique_cat_labels as $oblique_cat => $oblique_label ) :
							if ( ! isset( $oblique_logged_cats[ $oblique_cat ] ) && $oblique_cat !== $oblique_category ) {
								continue;
							}
							?>
							<option value="<?php echo esc_attr( $oblique_cat ); ?>" <?php selected( $oblique_cat, $oblique_category ); ?>><?php echo esc_html( $oblique_label ); ?></option>
						<?php endforeach; ?>
					</select>
					<button type="submit" class="button"><?php echo esc_html__( 'Filter', 'oblique-ai-crawler-monitor' ); ?></button>
				</form>
			<?php endif; ?>
			<?php if ( ! empty( $oblique_feed_rows ) ) : ?>
				<form method="post" action="">
					<?php wp_nonce_field( 'oblique_log_action', 'oblique_log_nonce' ); ?>
					<?php
					foreach ( $oblique_feed_rows as $oblique_row ) :
						$oblique_bot    = (string) $oblique_row->bot_name;
						$oblique_path   = (string) $oblique_row->url_path;
						$oblique_hit_dt = date_create( (string) $oblique_row->hit_at, wp_timezone() );
						$oblique_hit_ts = $oblique_hit_dt ? $oblique_hit_dt->getTimestamp() : $oblique_now;
						$oblique_ago    = ( $oblique_now - $oblique_hit_ts ) < MINUTE_IN_SECONDS
							? __( 'Just now', 'oblique-ai-crawler-monitor' )
							/* translators: %s = human-readable time difference, e.g. "5 mins". */
							: sprintf( __( '%s ago', 'oblique-ai-crawler-monitor' ), human_time_diff( $oblique_hit_ts, $oblique_now ) );
						?>
						<div class="oais-timeline__row">
							<label class="oais-timeline__check">
								<input type="checkbox" name="ids[]" value="<?php echo (int) $oblique_row->id; ?>">
								<span class="screen-reader-text">
									<?php
									/* translators: 1: bot name, 2: URL path. */
									echo esc_html( sprintf( __( 'Select %1$s visit to %2$s', 'oblique-ai-crawler-monitor' ), $oblique_bot, $oblique_path ) );
									?>
								</span>
							</label>
							<span class="oais-bot-badge" aria-hidden="true"><?php echo esc_html( Oblique_Bot_Detector::get_bot_initials( $oblique_bot ) ); ?></span>
							<div class="oais-timeline__content">
								<span class="oais-timeline__bot"><?php echo esc_html( $oblique_bot ); ?></span>
								<a href="<?php echo esc_url( home_url( $oblique_path ) ); ?>" class="oais-timeline__path" target="_blank" rel="noopener"><?php echo esc_html( $oblique_path ); ?></a>
								<span class="oais-meta"><?php echo $oblique_bot_meta( $oblique_bot ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?></span>
							</div>
							<div class="oais-timeline__meta">
								<?php if ( '' !== (string) $oblique_row->ip_address ) : ?>
									<span class="oais-timeline__ip"><?php echo esc_html( (string) $oblique_row->ip_address ); ?></span>
								<?php endif; ?>
								<span class="oais-timeline__time" title="<?php echo esc_attr( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (string) $oblique_row->hit_at ) ); ?>"><?php echo esc_html( $oblique_ago ); ?></span>
							</div>
						</div>
					<?php endforeach; ?>

					<div class="oais-timeline__actions">
						<button type="submit" name="oblique_action" value="delete_selected" class="button oais-confirm" data-confirm="delete">
							<span class="dashicons dashicons-trash" aria-hidden="true"></span><?php echo esc_html__( 'Delete selected', 'oblique-ai-crawler-monitor' ); ?>
						</button>
						<?php if ( $oblique_feed_pages > 1 ) : ?>
							<nav class="oais-timeline__paging" aria-label="<?php echo esc_attr__( 'Activity pages', 'oblique-ai-crawler-monitor' ); ?>">
								<?php
								if ( $oblique_paged > 1 ) :
									?>
									<a class="button" href="<?php echo esc_url( $oblique_view_url( array( 'paged' => $oblique_paged - 1 ) ) ); ?>"><span aria-hidden="true">←</span> <?php echo esc_html__( 'Newer', 'oblique-ai-crawler-monitor' ); ?></a>
								<?php endif; ?>
								<span class="oais-timeline__page"><?php echo esc_html( number_format_i18n( $oblique_paged ) . ' / ' . number_format_i18n( $oblique_feed_pages ) ); ?></span>
								<?php if ( $oblique_paged < $oblique_feed_pages ) : ?>
									<a class="button" href="<?php echo esc_url( $oblique_view_url( array( 'paged' => $oblique_paged + 1 ) ) ); ?>"><?php echo esc_html__( 'Older', 'oblique-ai-crawler-monitor' ); ?> <span aria-hidden="true">→</span></a>
								<?php endif; ?>
							</nav>
						<?php endif; ?>
					</div>
				</form>
			<?php else : ?>
				<div class="oais-empty">
					<span class="dashicons dashicons-clock" aria-hidden="true"></span>
					<p>
						<?php
						echo '' !== $oblique_category
							? esc_html__( 'No visits from this type of bot.', 'oblique-ai-crawler-monitor' )
							: esc_html__( 'No bot visits recorded yet. Activity will appear here as AI crawlers visit your site.', 'oblique-ai-crawler-monitor' );
						?>
					</p>
				</div>
			<?php endif; ?>
		</div>
	</section>

	<!-- Content insights -->
	<?php if ( $oblique_undiscovered > 0 ) : ?>
		<section class="oais-panel" aria-labelledby="oais-insights-title">
			<div class="oais-panel__head">
				<h2 id="oais-insights-title"><?php echo esc_html__( 'Content insights', 'oblique-ai-crawler-monitor' ); ?></h2>
				<span class="oais-panel__sub">
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: number of undiscovered pages, 2: coverage percent. */
							__( '%1$s pages not yet found by AI · %2$s%% coverage', 'oblique-ai-crawler-monitor' ),
							number_format_i18n( $oblique_undiscovered ),
							number_format_i18n( $oblique_coverage )
						)
					);
					?>
				</span>
			</div>
			<div class="oais-panel__body">
				<div class="oais-insight-grid">
					<?php
					foreach ( $oblique_radar['pages'] as $oblique_pg ) :
						$oblique_score = (int) $oblique_pg['ai_score'];
						$oblique_level = $oblique_score >= 70 ? 'good' : ( $oblique_score >= 40 ? 'mid' : 'low' );
						?>
						<div class="oais-insight-card">
							<svg class="oais-score oais-score--<?php echo esc_attr( $oblique_level ); ?>" width="48" height="48" viewBox="0 0 48 48" role="img" aria-label="<?php /* translators: %d = score out of 100. */ echo esc_attr( sprintf( __( 'AI Discovery Score %d of 100', 'oblique-ai-crawler-monitor' ), $oblique_score ) ); ?>">
								<circle class="oais-score__track" cx="24" cy="24" r="20" fill="none" stroke-width="4"/>
								<circle cx="24" cy="24" r="20" fill="none" stroke="currentColor" stroke-width="4" stroke-dasharray="<?php echo esc_attr( round( 125.66 * $oblique_score / 100, 2 ) ); ?> 125.66" stroke-linecap="round" transform="rotate(-90 24 24)"/>
								<text class="oais-score__value" x="24" y="28" text-anchor="middle"><?php echo (int) $oblique_score; ?></text>
							</svg>
							<div class="oais-insight-card__info">
								<a href="<?php echo esc_url( get_edit_post_link( $oblique_pg['id'] ) ); ?>" class="oais-insight-card__title"><?php echo esc_html( $oblique_pg['title'] ? $oblique_pg['title'] : __( '(untitled)', 'oblique-ai-crawler-monitor' ) ); ?></a>
								<span class="oais-insight-card__type"><?php echo esc_html( $oblique_pg['type'] ); ?></span>
							</div>
							<a href="<?php echo esc_url( $oblique_pg['permalink'] ); ?>" target="_blank" rel="noopener" class="button button-small" aria-label="<?php /* translators: %s = page title. */ echo esc_attr( sprintf( __( 'View %s', 'oblique-ai-crawler-monitor' ), $oblique_pg['title'] ) ); ?>"><span class="dashicons dashicons-external" aria-hidden="true"></span></a>
						</div>
					<?php endforeach; ?>
				</div>
				<?php if ( $oblique_undiscovered > 6 ) : ?>
					<p class="oais-insight-more">
						<?php
						/* translators: %s = remaining pages. */
						echo esc_html( sprintf( __( '+ %s more pages need attention.', 'oblique-ai-crawler-monitor' ), number_format_i18n( $oblique_undiscovered - 6 ) ) );
						?>
					</p>
				<?php endif; ?>
			</div>
		</section>
	<?php endif; ?>

	<div class="oais-footer">
		<p>
			<?php
			printf(
				/* translators: 1: Oblique Code link, 2: number of bot signatures. */
				esc_html__( 'Built by %1$s · Identifying %2$s AI bots by user agent, locally. A match is what a request claims, not a verified bot.', 'oblique-ai-crawler-monitor' ),
				'<a href="https://obliquecode.com" target="_blank" rel="noopener">Oblique Code</a>',
				esc_html( number_format_i18n( Oblique_Bot_Detector::get_bot_count() ) )
			);
			?>
		</p>
	</div>
</div>
