<?php
/**
 * Settings view.
 *
 * Sticky section menu + sections: General (saved options), robots.txt, Caching, Data, About.
 *
 * @package Oblique_AI_Scout
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Handle "Purge all data".
$oblique_purge_notice = '';
if ( isset( $_POST['oblique_purge'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['oblique_purge'] ) ) ) {
	check_admin_referer( 'oblique_settings_action', 'oblique_settings_nonce' );

	if ( current_user_can( 'manage_options' ) ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}oblique_ai_requests" );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}oblique_ai_hits" );
		Oblique_Blindspot_Analyzer::flush_cache();
		$oblique_purge_notice = __( 'All log data has been purged.', 'oblique-ai-crawler-monitor' );
	}
}

$oblique_settings   = Oblique_Admin_Page::get_settings();
$oblique_cat_labels = Oblique_Bot_Detector::get_category_labels();

// robots.txt: group the documented tokens by category; control tokens on their own.
$oblique_statuses = Oblique_Robots_Checker::get_all_bot_statuses();
$oblique_controls = Oblique_Robots_Checker::get_control_tokens();
$oblique_groups   = array();
$oblique_tally    = array(
	'allowed' => 0,
	'blocked' => 0,
	'unknown' => 0,
);
foreach ( $oblique_statuses as $oblique_bot => $oblique_status ) {
	$oblique_key = in_array( $oblique_bot, $oblique_controls, true ) ? 'control' : Oblique_Bot_Detector::get_bot_info( $oblique_bot )['category'];

	$oblique_groups[ $oblique_key ][ $oblique_bot ] = $oblique_status;
	++$oblique_tally[ isset( $oblique_tally[ $oblique_status['status'] ] ) ? $oblique_status['status'] : 'unknown' ];
}
$oblique_group_order  = array( 'training', 'search', 'user', 'agent', 'preview', 'general', 'other', 'control' );
$oblique_group_titles = $oblique_cat_labels + array( 'control' => __( 'robots.txt control tokens', 'oblique-ai-crawler-monitor' ) );

// Caching.
$oblique_detected_cache = '';
if ( defined( 'WP_ROCKET_VERSION' ) ) {
	$oblique_detected_cache = 'WP Rocket';
} elseif ( defined( 'LSCWP_V' ) || defined( 'LSCWP_VERSION' ) ) {
	$oblique_detected_cache = 'LiteSpeed Cache';
} elseif ( defined( 'W3TC' ) ) {
	$oblique_detected_cache = 'W3 Total Cache';
} elseif ( defined( 'WPCACHEHOME' ) ) {
	$oblique_detected_cache = 'WP Super Cache';
}
$oblique_patterns = Oblique_Bot_Detector::get_needles( array( 'official' ) );

// Data.
$oblique_total_requests = Oblique_Logger::get_total_all();
$oblique_total_bots     = count( Oblique_Logger::get_logged_bot_names() );
$oblique_status_counts  = Oblique_Bot_Detector::get_status_counts();

$oblique_export_url = add_query_arg(
	array(
		'page'           => 'oblique-ai-crawler-monitor',
		'oblique_export' => '1',
		'_oblique_nonce' => wp_create_nonce( 'oblique_export_csv' ),
	),
	admin_url( 'admin.php' )
);

$oblique_sections = array(
	'general' => array( __( 'General', 'oblique-ai-crawler-monitor' ), 'dashicons-admin-settings' ),
	'robots'  => array( __( 'robots.txt', 'oblique-ai-crawler-monitor' ), 'dashicons-shield' ),
	'caching' => array( __( 'Caching', 'oblique-ai-crawler-monitor' ), 'dashicons-performance' ),
	'data'    => array( __( 'Data', 'oblique-ai-crawler-monitor' ), 'dashicons-database' ),
	'about'   => array( __( 'About', 'oblique-ai-crawler-monitor' ), 'dashicons-info-outline' ),
);
?>

<div id="oblique-toast" class="oais-toast" role="status" aria-live="polite"></div>

<div class="wrap oais-wrap">

	<div class="oais-header">
		<div class="oais-header__left">
			<h1 class="oais-header__title">
				<span class="oais-mark" aria-hidden="true"><i></i><i></i></span>
				<?php echo esc_html__( 'AI Crawler Monitor Settings', 'oblique-ai-crawler-monitor' ); ?>
			</h1>
		</div>
		<div class="oais-header__right">
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=oblique-ai-crawler-monitor' ) ); ?>" class="button">
				<span aria-hidden="true">←</span> <?php echo esc_html__( 'Back to dashboard', 'oblique-ai-crawler-monitor' ); ?>
			</a>
		</div>
	</div>
	<hr class="wp-header-end">

	<?php settings_errors(); ?>

	<?php if ( '' !== $oblique_purge_notice ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $oblique_purge_notice ); ?></p></div>
	<?php endif; ?>

	<div class="oais-settings">

		<nav class="oais-nav" aria-label="<?php echo esc_attr__( 'Settings sections', 'oblique-ai-crawler-monitor' ); ?>">
			<ul>
				<?php foreach ( $oblique_sections as $oblique_id => $oblique_section ) : ?>
					<li>
						<a href="#oais-<?php echo esc_attr( $oblique_id ); ?>"<?php echo 'general' === $oblique_id ? ' class="is-current" aria-current="location"' : ''; ?>>
							<span class="dashicons <?php echo esc_attr( $oblique_section[1] ); ?>" aria-hidden="true"></span><?php echo esc_html( $oblique_section[0] ); ?>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
		</nav>

		<div>

			<!-- General -->
			<section id="oais-general" class="oais-panel oais-section" aria-labelledby="oais-general-title">
				<div class="oais-panel__head">
					<h2 id="oais-general-title"><?php echo esc_html__( 'General', 'oblique-ai-crawler-monitor' ); ?></h2>
				</div>
				<div class="oais-panel__body">
					<form method="post" action="options.php">
						<?php settings_fields( 'oblique_ai_scout' ); ?>

						<div class="oais-field">
							<label class="oais-field__label" for="oais-retention"><?php echo esc_html__( 'Keep visit logs for', 'oblique-ai-crawler-monitor' ); ?></label>
							<input type="number" id="oais-retention" name="oblique_ai_scout_settings[retention_days]" min="7" max="365" step="1" required value="<?php echo esc_attr( (int) $oblique_settings['retention_days'] ); ?>" aria-describedby="oais-retention-help">
							<?php echo esc_html__( 'days', 'oblique-ai-crawler-monitor' ); ?>
							<p id="oais-retention-help" class="oais-field__help"><?php echo esc_html__( 'Between 7 and 365 days. Older visits are deleted by a daily cleanup.', 'oblique-ai-crawler-monitor' ); ?></p>
						</div>

						<div class="oais-field">
							<fieldset>
								<legend class="oais-field__label"><?php echo esc_html__( 'Visitor IP addresses', 'oblique-ai-crawler-monitor' ); ?></legend>
								<label>
									<input type="radio" name="oblique_ai_scout_settings[ip_mode]" value="anonymize" <?php checked( 'anonymize', $oblique_settings['ip_mode'] ); ?>>
									<?php echo esc_html__( 'Store anonymized (last part removed, e.g. 192.0.2.0)', 'oblique-ai-crawler-monitor' ); ?>
								</label>
								<label>
									<input type="radio" name="oblique_ai_scout_settings[ip_mode]" value="none" <?php checked( 'none', $oblique_settings['ip_mode'] ); ?>>
									<?php echo esc_html__( 'Don’t store IP addresses', 'oblique-ai-crawler-monitor' ); ?>
								</label>
							</fieldset>
							<p class="oais-field__help"><?php echo esc_html__( 'Applies to new visits. Existing log entries are not changed.', 'oblique-ai-crawler-monitor' ); ?></p>
						</div>

						<div class="oais-field">
							<fieldset aria-describedby="oais-types-help">
								<legend class="oais-field__label"><?php echo esc_html__( 'Content Insights checks', 'oblique-ai-crawler-monitor' ); ?></legend>
								<?php foreach ( Oblique_Admin_Page::get_scannable_post_types() as $oblique_type => $oblique_label ) : ?>
									<label>
										<input type="checkbox" name="oblique_ai_scout_settings[post_types][]" value="<?php echo esc_attr( $oblique_type ); ?>" <?php checked( in_array( $oblique_type, $oblique_settings['post_types'], true ) ); ?>>
										<?php echo esc_html( $oblique_label ); ?>
									</label>
								<?php endforeach; ?>
							</fieldset>
							<p id="oais-types-help" class="oais-field__help"><?php echo esc_html__( 'Content types checked for AI visits. If none is selected, posts and pages are used.', 'oblique-ai-crawler-monitor' ); ?></p>
						</div>

						<div class="oais-form-actions">
							<?php submit_button( __( 'Save settings', 'oblique-ai-crawler-monitor' ), 'primary', 'submit', false ); ?>
						</div>
					</form>
				</div>
			</section>

			<!-- robots.txt -->
			<section id="oais-robots" class="oais-panel oais-section" aria-labelledby="oais-robots-title">
				<div class="oais-panel__head">
					<h2 id="oais-robots-title"><?php echo esc_html__( 'robots.txt status', 'oblique-ai-crawler-monitor' ); ?></h2>
					<a href="<?php echo esc_url( Oblique_Robots_Checker::get_robots_url() ); ?>" target="_blank" rel="noopener" class="oais-panel__sub"><?php echo esc_html__( 'View file', 'oblique-ai-crawler-monitor' ); ?> <span aria-hidden="true">↗</span></a>
				</div>
				<div class="oais-panel__body">
					<p><?php echo esc_html__( 'Whether your robots.txt allows each officially documented AI crawler to read the whole site. Checked hourly.', 'oblique-ai-crawler-monitor' ); ?></p>
					<div class="oais-robots-summary">
						<?php /* translators: %s = number of tokens. */ ?>
						<span class="oais-status oais-status--allowed"><?php echo esc_html( sprintf( __( '%s allowed', 'oblique-ai-crawler-monitor' ), number_format_i18n( $oblique_tally['allowed'] ) ) ); ?></span>
						<?php /* translators: %s = number of tokens. */ ?>
						<span class="oais-status oais-status--blocked"><?php echo esc_html( sprintf( __( '%s blocked', 'oblique-ai-crawler-monitor' ), number_format_i18n( $oblique_tally['blocked'] ) ) ); ?></span>
						<?php if ( $oblique_tally['unknown'] > 0 ) : ?>
							<?php /* translators: %s = number of tokens. */ ?>
							<span class="oais-status oais-status--unknown"><?php echo esc_html( sprintf( __( '%s unknown', 'oblique-ai-crawler-monitor' ), number_format_i18n( $oblique_tally['unknown'] ) ) ); ?></span>
						<?php endif; ?>
					</div>

					<?php
					foreach ( $oblique_group_order as $oblique_key ) :
						if ( empty( $oblique_groups[ $oblique_key ] ) ) {
							continue;
						}
						?>
						<div class="oais-robots-group">
							<h3><?php echo esc_html( $oblique_group_titles[ $oblique_key ] ); ?></h3>
							<?php
							foreach ( $oblique_groups[ $oblique_key ] as $oblique_bot => $oblique_status ) :
								$oblique_dot = 'allowed' === $oblique_status['status'] ? 'ok' : ( 'blocked' === $oblique_status['status'] ? 'blocked' : 'unknown' );
								?>
								<div class="oais-robots-row">
									<span class="oais-dot oais-dot--<?php echo esc_attr( $oblique_dot ); ?>" aria-hidden="true"></span>
									<span class="oais-robots-row__name"><?php echo esc_html( $oblique_bot ); ?></span>
									<span class="oais-hint"><?php echo esc_html( $oblique_status['message'] ); ?></span>
								</div>
							<?php endforeach; ?>
							<?php if ( 'control' === $oblique_key ) : ?>
								<p class="oais-field__help"><?php echo esc_html__( 'These never visit your site. They tell Google and Apple whether content their crawlers fetch may be used for AI training.', 'oblique-ai-crawler-monitor' ); ?></p>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				</div>
			</section>

			<!-- Caching -->
			<section id="oais-caching" class="oais-panel oais-section" aria-labelledby="oais-caching-title">
				<div class="oais-panel__head">
					<h2 id="oais-caching-title"><?php echo esc_html__( 'Caching', 'oblique-ai-crawler-monitor' ); ?></h2>
				</div>
				<div class="oais-panel__body">
					<?php if ( '' !== $oblique_detected_cache ) : ?>
						<div class="oais-notice">
							<?php
							/* translators: %s = cache plugin name. */
							echo esc_html( sprintf( __( '%s is active. Add the patterns below to its "never cache user agents" setting, otherwise cached pages hide bot visits from this plugin.', 'oblique-ai-crawler-monitor' ), $oblique_detected_cache ) );
							?>
						</div>
					<?php else : ?>
						<p><?php echo esc_html__( 'If you use page caching, exclude these user agents so bot visits reach WordPress and get logged.', 'oblique-ai-crawler-monitor' ); ?></p>
					<?php endif; ?>

					<div class="oais-ua-box" id="oblique-ua-patterns" role="region" tabindex="0" aria-label="<?php echo esc_attr__( 'User agent patterns', 'oblique-ai-crawler-monitor' ); ?>"><?php echo esc_html( implode( "\n", $oblique_patterns ) ); ?></div>

					<div class="oais-actions">
						<button type="button" class="button" id="oblique-copy-btn">
							<span class="dashicons dashicons-clipboard" aria-hidden="true"></span><?php echo esc_html__( 'Copy patterns', 'oblique-ai-crawler-monitor' ); ?>
						</button>
						<span class="oais-hint">
							<?php
							/* translators: %s = number of patterns. */
							echo esc_html( sprintf( __( '%s officially documented user agents.', 'oblique-ai-crawler-monitor' ), number_format_i18n( count( $oblique_patterns ) ) ) );
							?>
						</span>
					</div>
				</div>
			</section>

			<!-- Data -->
			<section id="oais-data" class="oais-panel oais-section" aria-labelledby="oais-data-title">
				<div class="oais-panel__head">
					<h2 id="oais-data-title"><?php echo esc_html__( 'Data', 'oblique-ai-crawler-monitor' ); ?></h2>
				</div>
				<div class="oais-panel__body">
					<div class="oais-stats">
						<div class="oais-stat">
							<span class="oais-stat__value"><?php echo esc_html( number_format_i18n( $oblique_total_requests ) ); ?></span>
							<span class="oais-stat__label"><?php echo esc_html__( 'Logged visits', 'oblique-ai-crawler-monitor' ); ?></span>
						</div>
						<div class="oais-stat">
							<span class="oais-stat__value"><?php echo esc_html( number_format_i18n( $oblique_total_bots ) ); ?></span>
							<span class="oais-stat__label"><?php echo esc_html__( 'Different bots seen', 'oblique-ai-crawler-monitor' ); ?></span>
						</div>
						<div class="oais-stat">
							<?php /* translators: %s = number of days. */ ?>
							<span class="oais-stat__value"><?php echo esc_html( sprintf( __( '%s days', 'oblique-ai-crawler-monitor' ), number_format_i18n( (int) $oblique_settings['retention_days'] ) ) ); ?></span>
							<span class="oais-stat__label"><?php echo esc_html__( 'Retention', 'oblique-ai-crawler-monitor' ); ?></span>
						</div>
					</div>
					<div class="oais-actions">
						<a href="<?php echo esc_url( $oblique_export_url ); ?>" class="button">
							<span class="dashicons dashicons-download" aria-hidden="true"></span><?php echo esc_html__( 'Export all as CSV', 'oblique-ai-crawler-monitor' ); ?>
						</a>
					</div>
				</div>
			</section>

			<section class="oais-panel oais-panel--danger" aria-labelledby="oais-danger-title">
				<div class="oais-panel__head">
					<h2 id="oais-danger-title"><?php echo esc_html__( 'Danger zone', 'oblique-ai-crawler-monitor' ); ?></h2>
				</div>
				<div class="oais-panel__body">
					<p><?php echo esc_html__( 'Permanently delete every logged visit. Settings are kept. This cannot be undone.', 'oblique-ai-crawler-monitor' ); ?></p>
					<form method="post" action="">
						<?php wp_nonce_field( 'oblique_settings_action', 'oblique_settings_nonce' ); ?>
						<input type="hidden" name="oblique_purge" value="1">
						<button type="submit" class="button oais-btn--danger oais-confirm" data-confirm="purge">
							<span class="dashicons dashicons-trash" aria-hidden="true"></span><?php echo esc_html__( 'Purge all data', 'oblique-ai-crawler-monitor' ); ?>
						</button>
					</form>
				</div>
			</section>

			<!-- About -->
			<section id="oais-about" class="oais-panel oais-section" aria-labelledby="oais-about-title">
				<div class="oais-panel__head">
					<h2 id="oais-about-title"><?php echo esc_html__( 'About', 'oblique-ai-crawler-monitor' ); ?></h2>
				</div>
				<div class="oais-panel__body">
					<dl class="oais-about">
						<dt><?php echo esc_html__( 'Version', 'oblique-ai-crawler-monitor' ); ?></dt>
						<dd><?php echo esc_html( OBLIQUE_AI_SCOUT_VERSION ); ?></dd>

						<dt><?php echo esc_html__( 'Bots identified', 'oblique-ai-crawler-monitor' ); ?></dt>
						<dd>
							<?php
							echo esc_html(
								sprintf(
									/* translators: 1: total, 2: official, 3: legacy, 4: reported. */
									__( '%1$s: %2$s official, %3$s legacy, %4$s reported by the community list ai.robots.txt', 'oblique-ai-crawler-monitor' ),
									number_format_i18n( Oblique_Bot_Detector::get_bot_count() ),
									number_format_i18n( $oblique_status_counts['official'] ),
									number_format_i18n( $oblique_status_counts['legacy'] ),
									number_format_i18n( $oblique_status_counts['reported'] )
								)
							);
							?>
						</dd>

						<dt><?php echo esc_html__( 'How bots are identified', 'oblique-ai-crawler-monitor' ); ?></dt>
						<dd><?php echo esc_html__( 'By user agent. A user agent can be faked, so a match is what a request claims to be, not a verified bot.', 'oblique-ai-crawler-monitor' ); ?></dd>

						<dt><?php echo esc_html__( 'Privacy', 'oblique-ai-crawler-monitor' ); ?></dt>
						<dd><?php echo esc_html__( 'Everything stays in your database. No external requests.', 'oblique-ai-crawler-monitor' ); ?></dd>

						<dt><?php echo esc_html__( 'Documentation', 'oblique-ai-crawler-monitor' ); ?></dt>
						<dd><a href="https://obliquecode.com/open-source/oblique-ai-crawler-monitor/docs" target="_blank" rel="noopener">obliquecode.com/open-source/oblique-ai-crawler-monitor/docs</a></dd>
					</dl>
				</div>
			</section>
		</div>
	</div>
</div>
