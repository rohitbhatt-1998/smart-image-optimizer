<?php
/**
 * AJAX Handler.
 *
 * Registers and handles all plugin AJAX actions.
 *
 * @package SmartImageOptimizer
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SIO_Ajax_Handler
 */
class SIO_Ajax_Handler {

	/**
	 * Register AJAX hooks.
	 */
	public function init() {
		$ajax_actions = array(
			'sio_validate_api_key',
			'sio_save_api_key',
			'sio_optimize_image',
			'sio_bulk_optimize',
			'sio_restore_image',
			'sio_update_alt',
			'sio_rename_file',
			'sio_get_images',
			'sio_get_stats',
			'sio_bulk_alt',
		);

		foreach ( $ajax_actions as $action ) {
			add_action( 'wp_ajax_' . $action, array( $this, 'dispatch' ) );
		}
	}

	/**
	 * Dispatch AJAX requests to the appropriate handler.
	 *
	 * Nonce is verified here BEFORE any handler method is called.
	 * All private handle_*() methods below are only reachable through
	 * this dispatcher, so their $_POST access is already nonce-protected.
	 * The phpcs:ignore comments on individual $_POST reads acknowledge this.
	 */
	public function dispatch() {
		// Strip 'wp_ajax_' prefix from current_action().
		$action = str_replace( 'wp_ajax_', '', current_action() );

		// Verify nonce first — all handler methods below rely on this check.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified here centrally.
		$nonce = isset( $_REQUEST['nonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['nonce'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! wp_verify_nonce( $nonce, 'sio_ajax_nonce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'smart-image-optimizer' ) ), 403 );
		}

		// Check capabilities.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'smart-image-optimizer' ) ), 403 );
		}

		$method = 'handle_' . $action;
		if ( method_exists( $this, $method ) ) {
			$this->$method();
		} else {
			wp_send_json_error( array( 'message' => __( 'Unknown action.', 'smart-image-optimizer' ) ), 400 );
		}
	}

	// -----------------------------------------------------------------------
	// Handler Methods
	// Note: nonce verification for all methods below is performed centrally
	// in dispatch() before any handler is invoked. The phpcs:disable below
	// suppresses false-positive nonce warnings on $_POST reads.
	// phpcs:disable WordPress.Security.NonceVerification.Missing
	// -----------------------------------------------------------------------

	/**
	 * Validate Tinify API key.
	 */
	private function handle_sio_validate_api_key() {
		$api_key = isset( $_POST['api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) : '';

		if ( empty( $api_key ) ) {
			wp_send_json_error( array( 'message' => __( 'API key cannot be empty.', 'smart-image-optimizer' ) ) );
		}

		$tinify = new SIO_Tinify_API();
		$result = $tinify->validate_api_key( $api_key );

		if ( $result['valid'] ) {
			// Save the validated key immediately so it persists.
			$tinify->save_api_key( $api_key );

			// Sync the live compression count from Tinify into our option
			// so both the inline status AND the API Usage card show the same number.
			$compressions = (int) ( $result['compressions_this_month'] ?? 0 );
			update_option( 'sio_compressions_this_month', $compressions, false );

			wp_send_json_success( array(
				'message'                 => $result['message'],
				'compressions_this_month' => $compressions,
			) );
		} else {
			wp_send_json_error( array( 'message' => $result['message'] ) );
		}
	}

	/**
	 * Save plugin settings (toggles only).
	 *
	 * The API key is saved automatically on successful validation.
	 * This action only persists the Auto-Optimize and WebP toggles,
	 * so users never need to re-enter or re-validate their key just
	 * to flip a setting.
	 */
	private function handle_sio_save_api_key() {
		// Save toggle settings — these are independent of the API key.
		update_option( 'sio_auto_optimize', isset( $_POST['auto_optimize'] ) ? (int) $_POST['auto_optimize'] : 0, false );
		update_option( 'sio_convert_webp',  isset( $_POST['convert_webp'] )  ? (int) $_POST['convert_webp']  : 0, false );

		// If a NEW (non-masked) API key was explicitly submitted alongside,
		// save it too — but this is optional; validation already saved it.
		if ( isset( $_POST['api_key'] ) ) {
			$submitted_key = sanitize_text_field( wp_unslash( $_POST['api_key'] ) );
			// Only update if it looks like a real key (not the masked placeholder).
			if ( ! empty( $submitted_key ) && strpos( $submitted_key, '*' ) === false ) {
				$tinify = new SIO_Tinify_API();
				$tinify->save_api_key( $submitted_key );
			}
		}

		wp_send_json_success( array( 'message' => __( 'Settings saved successfully.', 'smart-image-optimizer' ) ) );
	}

	/**
	 * Optimize a single image.
	 */
	private function handle_sio_optimize_image() {
		$attachment_id = isset( $_POST['attachment_id'] ) ? absint( $_POST['attachment_id'] ) : 0;
		$convert_webp  = isset( $_POST['convert_webp'] ) ? (bool) $_POST['convert_webp'] : (bool) get_option( 'sio_convert_webp', 0 );

		if ( ! $attachment_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid attachment ID.', 'smart-image-optimizer' ) ) );
		}

		$processor = new SIO_Image_Processor();
		$result    = $processor->optimize_attachment( $attachment_id, $convert_webp );

		if ( $result['success'] ) {
			wp_send_json_success( array(
				'message' => $result['message'],
				'data'    => $result['data'],
				'html'    => $this->get_row_html( $attachment_id ),
			) );
		} else {
			wp_send_json_error( array( 'message' => $result['message'] ) );
		}
	}

	/**
	 * Bulk optimize: returns next batch of IDs or processes one.
	 */
	private function handle_sio_bulk_optimize() {
		$mode = isset( $_POST['mode'] ) ? sanitize_key( $_POST['mode'] ) : 'get_ids';

		$processor = new SIO_Image_Processor();

		if ( 'get_ids' === $mode ) {
			// Return all unoptimized IDs for client-side batching.
			$ids = $processor->get_unoptimized_ids();
			wp_send_json_success( array(
				'ids'   => array_map( 'absint', $ids ),
				'total' => count( $ids ),
			) );
			return;
		}

		// Single-image mode during bulk (called per image).
		$attachment_id = isset( $_POST['attachment_id'] ) ? absint( $_POST['attachment_id'] ) : 0;
		$convert_webp  = isset( $_POST['convert_webp'] ) ? (bool) $_POST['convert_webp'] : (bool) get_option( 'sio_convert_webp', 0 );

		if ( ! $attachment_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid attachment ID.', 'smart-image-optimizer' ) ) );
		}

		$result = $processor->optimize_attachment( $attachment_id, $convert_webp );

		wp_send_json( array(
			'success'       => $result['success'],
			'attachment_id' => $attachment_id,
			'message'       => $result['message'],
			'data'          => $result['data'] ?? array(),
		) );
	}

	/**
	 * Restore an image from backup.
	 */
	private function handle_sio_restore_image() {
		$attachment_id = isset( $_POST['attachment_id'] ) ? absint( $_POST['attachment_id'] ) : 0;

		if ( ! $attachment_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid attachment ID.', 'smart-image-optimizer' ) ) );
		}

		$processor = new SIO_Image_Processor();
		$result    = $processor->restore_original( $attachment_id );

		if ( $result['success'] ) {
			wp_send_json_success( array(
				'message' => $result['message'],
				'html'    => $this->get_row_html( $attachment_id ),
			) );
		} else {
			wp_send_json_error( array( 'message' => $result['message'] ) );
		}
	}

	/**
	 * Update ALT tag.
	 */
	private function handle_sio_update_alt() {
		$attachment_id = isset( $_POST['attachment_id'] ) ? absint( $_POST['attachment_id'] ) : 0;
		$alt_text      = isset( $_POST['alt_text'] ) ? sanitize_text_field( wp_unslash( $_POST['alt_text'] ) ) : '';

		if ( ! $attachment_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid attachment ID.', 'smart-image-optimizer' ) ) );
		}

		$alt_manager = new SIO_Alt_Manager();
		$result      = $alt_manager->set_alt( $attachment_id, $alt_text );

		if ( $result['success'] ) {
			wp_send_json_success( array(
				'message' => $result['message'],
				'alt'     => $result['alt'],
			) );
		} else {
			wp_send_json_error( array( 'message' => $result['message'] ) );
		}
	}

	/**
	 * Rename image file.
	 */
	private function handle_sio_rename_file() {
		$attachment_id = isset( $_POST['attachment_id'] ) ? absint( $_POST['attachment_id'] ) : 0;
		$new_name      = isset( $_POST['new_name'] ) ? sanitize_text_field( wp_unslash( $_POST['new_name'] ) ) : '';

		if ( ! $attachment_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid attachment ID.', 'smart-image-optimizer' ) ) );
		}

		$renamer = new SIO_File_Renamer();

		if ( empty( $new_name ) ) {
			// Auto-rename.
			$result = $renamer->auto_rename( $attachment_id );
		} else {
			$result = $renamer->rename_attachment( $attachment_id, $new_name );
		}

		if ( $result['success'] ) {
			wp_send_json_success( array(
				'message'      => $result['message'],
				'new_filename' => $result['new_filename'] ?? '',
				'new_url'      => $result['new_url'] ?? '',
				'html'         => $this->get_row_html( $attachment_id ),
			) );
		} else {
			wp_send_json_error( array( 'message' => $result['message'] ) );
		}
	}

	/**
	 * Get paginated image list.
	 */
	private function handle_sio_get_images() {
		$paged         = isset( $_POST['paged'] ) ? absint( $_POST['paged'] ) : 1;
		$per_page      = isset( $_POST['per_page'] ) ? min( absint( $_POST['per_page'] ), 100 ) : 20;
		$status_filter = isset( $_POST['status_filter'] ) ? sanitize_key( $_POST['status_filter'] ) : '';

		$processor = new SIO_Image_Processor();
		$result    = $processor->get_media_images( array(
			'paged'         => $paged,
			'posts_per_page' => $per_page,
			'status_filter' => $status_filter,
		) );

		// Render HTML for each row.
		ob_start();
		foreach ( $result['images'] as $image ) {
			include SIO_PLUGIN_DIR . 'templates/image-row.php';
		}
		$html = ob_get_clean();

		wp_send_json_success( array(
			'html'        => $html,
			'total'       => $result['total'],
			'total_pages' => $result['total_pages'],
			'current_page' => $paged,
		) );
	}

	/**
	 * Get optimization stats.
	 */
	private function handle_sio_get_stats() {
		$db    = SIO_Database::get_instance();
		$stats = $db->get_stats();

		$alt_manager  = new SIO_Alt_Manager();
		$missing_alts = $alt_manager->get_missing_alt_count();

		// Compressions used = the authoritative count synced from Tinify's
		// compression-count header. This is already correct (includes WebP calls).
		$compressions_used = (int) get_option( 'sio_compressions_this_month', 0 );
		$webp_enabled      = (bool) get_option( 'sio_convert_webp', 0 );

		// Total API calls logged in our DB (sum of api_compressions_used column).
		$total_api_calls = (int) ( $stats->total_api_calls ?? 0 );

		wp_send_json_success( array(
			'total'               => (int) ( $stats->total ?? 0 ),
			'total_optimized'     => (int) ( $stats->total_optimized ?? 0 ),
			'total_original_size' => size_format( (int) ( $stats->total_original_size ?? 0 ) ),
			'total_savings'       => size_format( (int) ( $stats->total_savings_bytes ?? 0 ) ),
			'avg_savings'         => round( (float) ( $stats->avg_savings_percent ?? 0 ), 1 ),
			'missing_alts'        => $missing_alts,
			'compressions_used'   => $compressions_used,
			'total_api_calls'     => $total_api_calls,
			'webp_enabled'        => $webp_enabled,
		) );
	}

	/**
	 * Bulk generate ALT tags.
	 */
	private function handle_sio_bulk_alt() {
		$overwrite   = isset( $_POST['overwrite'] ) ? (bool) $_POST['overwrite'] : false;
		$alt_manager = new SIO_Alt_Manager();
		$result      = $alt_manager->bulk_generate_alt( $overwrite );

		wp_send_json_success( array(
			'message' => $result['message'],
			'updated' => $result['updated'],
			'skipped' => $result['skipped'],
		) );
	}

	// phpcs:enable WordPress.Security.NonceVerification.Missing
	// -----------------------------------------------------------------------
	// Helper Methods
	// -----------------------------------------------------------------------

	/**
	 * Get rendered HTML for a single image table row.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string
	 */
	private function get_row_html( $attachment_id ) {
		$processor = new SIO_Image_Processor();
		$image     = $processor->get_image_data( $attachment_id );

		ob_start();
		include SIO_PLUGIN_DIR . 'templates/image-row.php';
		return ob_get_clean();
	}
}
