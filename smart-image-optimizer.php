<?php
/**
 * Plugin Name:       Smart Image Optimizer
 * Plugin URI:        https://github.com/rohitbhatt-1998/smart-image-optimizer
 * Description:       Optimize images with TinyPNG/TinyJPG API, manage ALT tags, rename files for SEO, and compress images with before/after comparison.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Rohit Bhatt
 * Author URI:        https://rohitbhatt.online
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       smart-image-optimizer
 * Domain Path:       /languages
 *
 * @package SmartImageOptimizer
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Plugin constants.
define( 'SIO_VERSION', '1.0.0' );
define( 'SIO_PLUGIN_FILE', __FILE__ );
define( 'SIO_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SIO_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SIO_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'SIO_DB_VERSION', '1.0.0' );

/**
 * Main plugin class (singleton).
 */
final class Smart_Image_Optimizer {

	/**
	 * Single instance.
	 *
	 * @var Smart_Image_Optimizer
	 */
	private static $instance = null;

	/**
	 * Get singleton instance.
	 *
	 * @return Smart_Image_Optimizer
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->load_dependencies();
		$this->init_hooks();
	}

	/**
	 * Load required files.
	 */
	private function load_dependencies() {
		require_once SIO_PLUGIN_DIR . 'includes/class-sio-database.php';
		require_once SIO_PLUGIN_DIR . 'includes/class-sio-tinify-api.php';
		require_once SIO_PLUGIN_DIR . 'includes/class-sio-image-processor.php';
		require_once SIO_PLUGIN_DIR . 'includes/class-sio-alt-manager.php';
		require_once SIO_PLUGIN_DIR . 'includes/class-sio-file-renamer.php';
		require_once SIO_PLUGIN_DIR . 'includes/class-sio-ajax-handler.php';
		require_once SIO_PLUGIN_DIR . 'admin/class-sio-admin.php';
	}

	/**
	 * Register hooks.
	 */
	private function init_hooks() {
		add_action( 'init', array( $this, 'init' ) );

		// Auto-optimize on upload (if enabled).
		add_filter( 'wp_handle_upload', array( $this, 'maybe_auto_optimize' ), 10, 2 );

		// Admin.
		if ( is_admin() ) {
			$admin = new SIO_Admin();
			$admin->init();
		}

		// AJAX handlers.
		$ajax = new SIO_Ajax_Handler();
		$ajax->init();
	}

	/**
	 * Plugin init.
	 */
	public function init() {
		// Init database if needed.
		SIO_Database::get_instance()->maybe_create_tables();
	}

	/**
	 * Auto-optimize on upload if setting is enabled.
	 *
	 * @param array  $upload   Upload data.
	 * @param string $context  Upload context.
	 * @return array
	 */
	public function maybe_auto_optimize( $upload, $context ) {
		if ( 'upload' !== $context ) {
			return $upload;
		}

		$auto_optimize = get_option( 'sio_auto_optimize', 0 );
		if ( ! $auto_optimize ) {
			return $upload;
		}

		$allowed_types = array( 'image/jpeg', 'image/png', 'image/webp' );
		if ( ! in_array( $upload['type'], $allowed_types, true ) ) {
			return $upload;
		}

		$api_key = get_option( 'sio_tinify_api_key', '' );
		if ( empty( $api_key ) ) {
			return $upload;
		}

		// Schedule async optimization to avoid blocking upload.
		wp_schedule_single_event(
			time() + 5,
			'sio_async_optimize_file',
			array( $upload['file'] )
		);

		return $upload;
	}
}

/**
 * Activation hook.
 */
function sio_activate() {
	require_once SIO_PLUGIN_DIR . 'includes/class-sio-database.php';
	SIO_Database::get_instance()->create_tables();
	flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'sio_activate' );

/**
 * Deactivation hook.
 */
function sio_deactivate() {
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'sio_deactivate' );

/**
 * Bootstrap the plugin.
 */
function sio_run() {
	return Smart_Image_Optimizer::get_instance();
}
add_action( 'plugins_loaded', 'sio_run', 0 );
