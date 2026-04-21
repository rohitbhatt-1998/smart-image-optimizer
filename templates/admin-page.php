<?php
/**
 * Admin Page Template.
 *
 * @package SmartImageOptimizer
 * @var bool   $has_api_key
 * @var string $api_key_masked
 * @var bool   $auto_optimize
 * @var bool   $convert_webp
 * @var object $stats
 * @var int    $missing_alts
 * @var int    $compressions
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap sio-wrap" id="sio-app">

	<h1 class="iop-page-title">
		<span class="iop-logo">🖼️</span>
		<?php esc_html_e( 'Smart Image Optimizer', 'smart-image-optimizer' ); ?>
	</h1>

	<!-- ===== STATS BAR ===== -->
	<div class="iop-stats-bar">
		<div class="iop-stat-card">
			<span class="iop-stat-number" id="stat-optimized"><?php echo esc_html( (int) ( $stats->total_optimized ?? 0 ) ); ?></span>
			<span class="iop-stat-label"><?php esc_html_e( 'Optimized', 'smart-image-optimizer' ); ?></span>
		</div>
		<div class="iop-stat-card">
			<span class="iop-stat-number" id="stat-savings"><?php echo esc_html( size_format( (int) ( $stats->total_savings_bytes ?? 0 ) ) ); ?></span>
			<span class="iop-stat-label"><?php esc_html_e( 'Total Saved', 'smart-image-optimizer' ); ?></span>
		</div>
		<div class="iop-stat-card">
			<span class="iop-stat-number" id="stat-avg-savings"><?php echo esc_html( round( (float) ( $stats->avg_savings_percent ?? 0 ), 1 ) ); ?>%</span>
			<span class="iop-stat-label"><?php esc_html_e( 'Avg Reduction', 'smart-image-optimizer' ); ?></span>
		</div>
		<div class="iop-stat-card <?php echo $missing_alts > 0 ? 'iop-stat-warning' : ''; ?>">
			<span class="iop-stat-number" id="stat-missing-alts"><?php echo esc_html( $missing_alts ); ?></span>
			<span class="iop-stat-label"><?php esc_html_e( 'Missing ALTs', 'smart-image-optimizer' ); ?></span>
		</div>
		<div class="iop-stat-card <?php echo $compressions >= 490 ? 'iop-stat-danger' : ( $compressions >= 400 ? 'iop-stat-warning' : '' ); ?>">
			<span class="iop-stat-number" id="stat-compressions"><?php echo esc_html( $compressions ); ?>/500</span>
			<span class="iop-stat-label">
				<?php esc_html_e( 'API Calls Used', 'smart-image-optimizer' ); ?>
				<?php if ( $convert_webp ) : ?>
				<span class="iop-stat-note"><?php esc_html_e( '(WebP = 2 per image)', 'smart-image-optimizer' ); ?></span>
				<?php endif; ?>
			</span>
		</div>
	</div>

	<!-- ===== TABS ===== -->
	<nav class="iop-tabs" role="tablist">
		<button class="iop-tab iop-tab--active" data-tab="images" role="tab" aria-selected="true"><?php esc_html_e( 'Images', 'smart-image-optimizer' ); ?></button>
		<button class="iop-tab" data-tab="bulk" role="tab" aria-selected="false"><?php esc_html_e( 'Bulk Actions', 'smart-image-optimizer' ); ?></button>
		<button class="iop-tab" data-tab="settings" role="tab" aria-selected="false"><?php esc_html_e( 'API Settings', 'smart-image-optimizer' ); ?></button>
	</nav>

	<!-- ===== TAB: IMAGES ===== -->
	<div class="iop-tab-content iop-tab-content--active" id="tab-images">

		<?php if ( ! $has_api_key ) : ?>
		<div class="iop-notice iop-notice--warning">
			<p>
				<?php
				printf(
					/* translators: %s: link to settings tab */
					esc_html__( 'Please configure your Tinify API key in %s to enable optimization.', 'smart-image-optimizer' ),
					'<a href="#" class="iop-tab-link" data-tab="settings">' . esc_html__( 'API Settings', 'smart-image-optimizer' ) . '</a>'
				);
				?>
			</p>
		</div>
		<?php endif; ?>

		<!-- Filter bar -->
		<div class="iop-toolbar">
			<div class="iop-filter-group">
				<label for="iop-status-filter" class="screen-reader-text"><?php esc_html_e( 'Filter by status', 'smart-image-optimizer' ); ?></label>
				<select id="iop-status-filter" class="iop-select">
					<option value=""><?php esc_html_e( 'All Images', 'smart-image-optimizer' ); ?></option>
					<option value="not_optimized"><?php esc_html_e( 'Not Optimized', 'smart-image-optimizer' ); ?></option>
					<option value="optimized"><?php esc_html_e( 'Optimized', 'smart-image-optimizer' ); ?></option>
				</select>
				<button type="button" class="button" id="iop-filter-btn"><?php esc_html_e( 'Filter', 'smart-image-optimizer' ); ?></button>
			</div>
			<div class="iop-toolbar-info">
				<span id="iop-images-count"></span>
			</div>
		</div>

		<!-- Images table -->
		<div id="iop-table-container">
			<table class="wp-list-table widefat fixed striped iop-table" id="iop-images-table">
				<thead>
					<tr>
						<th class="iop-col-thumb"><?php esc_html_e( 'Preview', 'smart-image-optimizer' ); ?></th>
						<th class="iop-col-filename"><?php esc_html_e( 'Filename', 'smart-image-optimizer' ); ?></th>
						<th class="iop-col-alt"><?php esc_html_e( 'ALT Tag', 'smart-image-optimizer' ); ?></th>
						<th class="iop-col-size"><?php esc_html_e( 'Original Size', 'smart-image-optimizer' ); ?></th>
						<th class="iop-col-optimized"><?php esc_html_e( 'Optimized Size', 'smart-image-optimizer' ); ?></th>
						<th class="iop-col-savings"><?php esc_html_e( 'Savings', 'smart-image-optimizer' ); ?></th>
						<th class="iop-col-status"><?php esc_html_e( 'Status', 'smart-image-optimizer' ); ?></th>
						<th class="iop-col-actions"><?php esc_html_e( 'Actions', 'smart-image-optimizer' ); ?></th>
					</tr>
				</thead>
				<tbody id="iop-images-tbody">
					<tr>
						<td colspan="8" class="iop-loading">
							<span class="spinner is-active"></span>
							<?php esc_html_e( 'Loading images...', 'smart-image-optimizer' ); ?>
						</td>
					</tr>
				</tbody>
			</table>
		</div>

		<!-- Pagination -->
		<div class="iop-pagination" id="iop-pagination"></div>

	</div><!-- /#tab-images -->

	<!-- ===== TAB: BULK ACTIONS ===== -->
	<div class="iop-tab-content" id="tab-bulk">

		<div class="iop-bulk-grid">

			<!-- Bulk Optimization -->
			<div class="iop-panel">
				<h2 class="iop-panel-title">
					<span class="dashicons dashicons-performance"></span>
					<?php esc_html_e( 'Bulk Optimization', 'smart-image-optimizer' ); ?>
				</h2>
				<p><?php esc_html_e( 'Optimize all images that have not yet been processed. A backup will be created before each optimization.', 'smart-image-optimizer' ); ?></p>

				<div class="iop-bulk-progress" id="iop-bulk-progress" style="display:none;">
					<div class="iop-progress-bar-wrap">
						<div class="iop-progress-bar" id="iop-progress-bar" style="width:0%"></div>
					</div>
					<div class="iop-progress-text" id="iop-progress-text"></div>
					<div class="iop-progress-stats" id="iop-progress-stats"></div>
				</div>

				<div class="iop-bulk-actions">
					<button type="button" class="button button-primary button-large" id="iop-bulk-optimize-btn"
						<?php echo ! $has_api_key ? 'disabled' : ''; ?>>
						<span class="dashicons dashicons-update"></span>
						<?php esc_html_e( 'Optimize All Unoptimized Images', 'smart-image-optimizer' ); ?>
					</button>
					<button type="button" class="button" id="iop-bulk-stop-btn" style="display:none;">
						<?php esc_html_e( 'Stop', 'smart-image-optimizer' ); ?>
					</button>
				</div>

				<?php if ( ! $has_api_key ) : ?>
				<p class="description"><?php esc_html_e( 'Configure your API key in the Settings tab to enable optimization.', 'smart-image-optimizer' ); ?></p>
				<?php endif; ?>
			</div>

			<!-- Bulk ALT Tags -->
			<div class="iop-panel">
				<h2 class="iop-panel-title">
					<span class="dashicons dashicons-tag"></span>
					<?php esc_html_e( 'Bulk ALT Tags', 'smart-image-optimizer' ); ?>
				</h2>
				<p><?php esc_html_e( 'Auto-generate ALT tags for all images that are currently missing them. Tags are generated from image titles and filenames.', 'smart-image-optimizer' ); ?></p>

				<div class="iop-field-row">
					<label class="iop-checkbox-label">
						<input type="checkbox" id="iop-alt-overwrite" value="1">
						<?php esc_html_e( 'Overwrite existing ALT tags', 'smart-image-optimizer' ); ?>
					</label>
				</div>

				<button type="button" class="button button-primary" id="iop-bulk-alt-btn">
					<span class="dashicons dashicons-tag"></span>
					<?php esc_html_e( 'Generate ALT Tags', 'smart-image-optimizer' ); ?>
				</button>

				<div id="iop-bulk-alt-result" class="iop-notice" style="display:none;margin-top:12px;"></div>
			</div>

		</div><!-- /.iop-bulk-grid -->

	</div><!-- /#tab-bulk -->

	<!-- ===== TAB: SETTINGS ===== -->
	<div class="iop-tab-content" id="tab-settings">

		<div class="iop-settings-grid">

			<!-- API Key Settings -->
			<div class="iop-panel">
				<h2 class="iop-panel-title">
					<span class="dashicons dashicons-admin-network"></span>
					<?php esc_html_e( 'Tinify API Settings', 'smart-image-optimizer' ); ?>
				</h2>

				<p>
					<?php
					printf(
						/* translators: %s: link to TinyPNG */
						esc_html__( 'Get a free API key from %s (500 compressions/month free).', 'smart-image-optimizer' ),
						'<a href="https://tinypng.com/developers" target="_blank" rel="noopener noreferrer">TinyPNG.com</a>'
					);
					?>
				</p>

				<table class="form-table iop-form-table">
					<tr>
						<th scope="row">
							<label for="iop-api-key"><?php esc_html_e( 'API Key', 'smart-image-optimizer' ); ?></label>
						</th>
						<td>
							<div class="iop-api-key-row">
								<input type="password"
									id="iop-api-key"
									class="regular-text"
									placeholder="<?php echo $has_api_key ? esc_attr__( 'API key saved — enter a new key to replace', 'smart-image-optimizer' ) : esc_attr__( 'Enter your Tinify API key', 'smart-image-optimizer' ); ?>"
									value=""
									autocomplete="new-password"
								>
								<button type="button" class="button" id="iop-validate-btn">
									<?php esc_html_e( 'Validate Key', 'smart-image-optimizer' ); ?>
								</button>
							</div>

							<!-- Inline validation result message -->
							<div id="iop-api-status" class="iop-api-status"></div>

							<!-- Persistent "key is active" row — always visible when key is saved -->
							<p class="description iop-key-active-row" id="iop-api-key-status-row"
								<?php echo $has_api_key ? '' : 'style="display:none;"'; ?>>
								<span class="dashicons dashicons-yes-alt" style="color:#00a32a;vertical-align:middle;"></span>
								<?php esc_html_e( 'API key is active. Enter a new key above to replace it.', 'smart-image-optimizer' ); ?>
								<span class="iop-badge iop-badge--success" style="margin-left:6px;"><?php esc_html_e( 'Active', 'smart-image-optimizer' ); ?></span>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<?php esc_html_e( 'Auto-Optimize', 'smart-image-optimizer' ); ?>
						</th>
						<td>
							<label class="iop-toggle">
								<input type="checkbox" id="iop-auto-optimize" value="1" <?php checked( $auto_optimize ); ?>>
								<span class="iop-toggle-slider"></span>
							</label>
							<span class="iop-toggle-label"><?php esc_html_e( 'Automatically optimize images on upload', 'smart-image-optimizer' ); ?></span>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<?php esc_html_e( 'WebP Conversion', 'smart-image-optimizer' ); ?>
						</th>
						<td>
							<label class="iop-toggle">
								<input type="checkbox" id="iop-convert-webp" value="1" <?php checked( $convert_webp ); ?>>
								<span class="iop-toggle-slider"></span>
							</label>
							<span class="iop-toggle-label"><?php esc_html_e( 'Convert images to WebP format (smaller size, modern browsers)', 'smart-image-optimizer' ); ?></span>
						</td>
					</tr>
				</table>

				<div class="iop-settings-actions">
					<button type="button" class="button button-primary" id="iop-save-settings-btn">
						<?php esc_html_e( 'Save Settings', 'smart-image-optimizer' ); ?>
					</button>
					<span id="iop-save-status" class="iop-save-status"></span>
				</div>
			</div>

			<!-- API Usage Info -->
			<div class="iop-panel iop-panel--info">
				<h2 class="iop-panel-title">
					<span class="dashicons dashicons-chart-bar"></span>
					<?php esc_html_e( 'API Usage', 'smart-image-optimizer' ); ?>
				</h2>
				<div class="iop-usage-meter">
					<div class="iop-usage-bar-wrap">
						<?php $usage_pct = min( 100, ( $compressions / 500 ) * 100 ); ?>
						<?php
						$bar_class = '';
						if ( $usage_pct >= 90 ) {
							$bar_class = 'iop-usage-bar--danger';
						} elseif ( $usage_pct >= 70 ) {
							$bar_class = 'iop-usage-bar--warning';
						}
						?>
						<div id="iop-usage-bar"
							class="iop-usage-bar <?php echo esc_attr( $bar_class ); ?>"
							style="width: <?php echo esc_attr( $usage_pct ); ?>%">
						</div>
					</div>
					<p class="iop-usage-text">
						<span id="iop-usage-count">
						<?php
						printf(
							/* translators: 1: compressions used, 2: total free compressions */
							esc_html__( '%1$d of %2$d free monthly compressions used', 'smart-image-optimizer' ),
							(int) $compressions,
							500
						);
						?>
						</span>
					</p>
				</div>
				<p class="description">
					<a href="https://tinypng.com/dashboard/api" target="_blank" rel="noopener noreferrer">
						<?php esc_html_e( 'Upgrade for unlimited compressions →', 'smart-image-optimizer' ); ?>
					</a>
				</p>
			</div>

		</div><!-- /.iop-settings-grid -->

	</div><!-- /#tab-settings -->

</div><!-- /.sio-wrap -->
