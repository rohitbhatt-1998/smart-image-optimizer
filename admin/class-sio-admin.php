<?php
/**
 * Admin Panel.
 *
 * Registers the admin menu, settings pages, and enqueues assets.
 *
 * @package SmartImageOptimizer
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SIO_Admin
 */
class SIO_Admin {

	/**
	 * Admin page slug.
	 */
	const PAGE_SLUG = 'smart-image-optimizer';

	/**
	 * Register admin hooks.
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_filter( 'plugin_action_links_' . SIO_PLUGIN_BASENAME, array( $this, 'add_plugin_links' ) );
		add_action( 'attachment_submitbox_misc_actions', array( $this, 'add_media_editor_info' ) );
	}

	/**
	 * Register admin menu items.
	 */
	public function register_menu() {
		add_media_page(
			__( 'Smart Image Optimizer', 'smart-image-optimizer' ),
			__( 'Image Optimizer', 'smart-image-optimizer' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Enqueue admin assets.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_assets( $hook ) {
		if ( 'media_page_' . self::PAGE_SLUG !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'sio-admin',
			SIO_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			SIO_VERSION
		);

		wp_enqueue_script(
			'sio-admin',
			SIO_PLUGIN_URL . 'assets/js/admin.js',
			array( 'jquery', 'wp-util' ),
			SIO_VERSION,
			true
		);

		wp_localize_script( 'sio-admin', 'SIO', array(
			'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
			'nonce'     => wp_create_nonce( 'sio_ajax_nonce' ),
			'pluginUrl' => SIO_PLUGIN_URL,
			'i18n'      => array(
				'optimizing'              => __( 'Optimizing...', 'smart-image-optimizer' ),
				'restoring'               => __( 'Restoring...', 'smart-image-optimizer' ),
				'validating'              => __( 'Validating...', 'smart-image-optimizer' ),
				'saving'                  => __( 'Saving...', 'smart-image-optimizer' ),
				'save_settings'           => __( 'Save Settings', 'smart-image-optimizer' ),
				'validate_key'            => __( 'Validate Key', 'smart-image-optimizer' ),
				'confirm_bulk'            => __( 'Optimize all unoptimized images? This cannot be undone without backups.', 'smart-image-optimizer' ),
				'confirm_restore'         => __( 'Restore original image? Current optimized version will be replaced.', 'smart-image-optimizer' ),
				'confirm_bulk_alt'        => __( 'Auto-generate ALT tags for all images missing them?', 'smart-image-optimizer' ),
				'error_generic'           => __( 'An error occurred. Please try again.', 'smart-image-optimizer' ),
				// translators: 1: number of images done, 2: total number of images.
				'bulk_progress'           => __( 'Optimizing %1$d of %2$d images...', 'smart-image-optimizer' ),
				// translators: %d: number of images optimized.
				'bulk_complete'           => __( 'Bulk optimization complete! %d images optimized.', 'smart-image-optimizer' ),
				'loading'                 => __( 'Loading...', 'smart-image-optimizer' ),
				'no_images'               => __( 'No images found.', 'smart-image-optimizer' ),
				'enter_alt'               => __( 'Enter ALT tag text:', 'smart-image-optimizer' ),
				'enter_filename'          => __( 'Enter new filename (without extension):', 'smart-image-optimizer' ),
				// API key / settings tab strings.
				'enter_new_key'           => __( 'Please clear the field and enter a new API key to validate.', 'smart-image-optimizer' ),
				'key_saved_placeholder'   => __( 'API key saved — enter a new key to replace', 'smart-image-optimizer' ),
				'used_this_month'         => __( 'used this month', 'smart-image-optimizer' ),
				'free_compressions_used'  => __( 'of 500 free compressions used', 'smart-image-optimizer' ),
			),
		) );
	}

	/**
	 * Render the main admin page.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'smart-image-optimizer' ) );
		}

		$tinify          = new SIO_Tinify_API();
		$has_api_key     = $tinify->has_api_key();
		$api_key_masked  = $has_api_key ? $this->mask_api_key( $tinify->get_api_key() ) : '';
		$auto_optimize   = (bool) get_option( 'sio_auto_optimize', 0 );
		$convert_webp    = (bool) get_option( 'sio_convert_webp', 0 );

		$db              = SIO_Database::get_instance();
		$stats           = $db->get_stats();
		$alt_manager     = new SIO_Alt_Manager();
		$missing_alts    = $alt_manager->get_missing_alt_count();
		$compressions    = (int) get_option( 'sio_compressions_this_month', 0 );

		include SIO_PLUGIN_DIR . 'templates/admin-page.php';
	}

	/**
	 * Add optimization info to media editor.
	 *
	 * @param WP_Post $post Current attachment post.
	 */
	public function add_media_editor_info( $post ) {
		if ( ! wp_attachment_is_image( $post->ID ) ) {
			return;
		}

		$is_optimized    = get_post_meta( $post->ID, '_sio_optimized', true );
		$original_size   = get_post_meta( $post->ID, '_sio_original_size', true );
		$optimized_size  = get_post_meta( $post->ID, '_sio_optimized_size', true );
		$savings_percent = get_post_meta( $post->ID, '_sio_savings_percent', true );

		if ( ! $is_optimized ) {
			return;
		}
		?>
		<div class="misc-pub-section iop-media-info">
			<span class="dashicons dashicons-yes-alt" style="color:#00a32a;"></span>
			<strong><?php esc_html_e( 'Optimized by Smart Image Optimizer', 'smart-image-optimizer' ); ?></strong><br>
			<?php
			printf(
				/* translators: 1: savings percent, 2: original size, 3: optimized size */
				esc_html__( 'Saved %1$s%% (%2$s → %3$s)', 'smart-image-optimizer' ),
				esc_html( $savings_percent ),
				esc_html( size_format( $original_size ) ),
				esc_html( size_format( $optimized_size ) )
			);
			?>
		</div>
		<?php
	}

	/**
	 * Add settings link to plugins page.
	 *
	 * @param array $links Action links.
	 * @return array
	 */
	public function add_plugin_links( $links ) {
		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'upload.php?page=' . self::PAGE_SLUG ) ),
			esc_html__( 'Settings', 'smart-image-optimizer' )
		);
		array_unshift( $links, $settings_link );
		return $links;
	}

	/**
	 * Mask API key for display (show last 4 chars only).
	 *
	 * @param string $api_key Full API key.
	 * @return string
	 */
	private function mask_api_key( $api_key ) {
		$len = strlen( $api_key );
		if ( $len <= 4 ) {
			return str_repeat( '*', $len );
		}
		return str_repeat( '*', $len - 4 ) . substr( $api_key, -4 );
	}
}
