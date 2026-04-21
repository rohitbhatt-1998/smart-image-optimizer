<?php
/**
 * Image Processor.
 *
 * Handles backup, optimization, and restore of attachment files.
 *
 * @package SmartImageOptimizer
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SIO_Image_Processor
 */
class SIO_Image_Processor {

	/**
	 * Tinify API instance.
	 *
	 * @var SIO_Tinify_API
	 */
	private $api;

	/**
	 * Database instance.
	 *
	 * @var SIO_Database
	 */
	private $db;

	/**
	 * Backup subdirectory name inside uploads.
	 */
	const BACKUP_DIR = 'sio-backups';

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->api = new SIO_Tinify_API();
		$this->db  = SIO_Database::get_instance();
	}

	/**
	 * Optimize a single attachment by ID.
	 *
	 * @param int  $attachment_id Attachment post ID.
	 * @param bool $convert_webp  Whether to convert to WebP.
	 * @return array {
	 *   success: bool,
	 *   message: string,
	 *   data: array,
	 * }
	 */
	public function optimize_attachment( $attachment_id, $convert_webp = false ) {
		$attachment_id = absint( $attachment_id );

		if ( ! $this->api->has_api_key() ) {
			return array(
				'success' => false,
				'message' => __( 'No Tinify API key configured. Please add your API key in settings.', 'smart-image-optimizer' ),
			);
		}

		// Verify it's an image attachment.
		if ( ! wp_attachment_is_image( $attachment_id ) ) {
			return array(
				'success' => false,
				'message' => __( 'Attachment is not a valid image.', 'smart-image-optimizer' ),
			);
		}

		// Get file path.
		$file_path = get_attached_file( $attachment_id );
		if ( ! $file_path || ! file_exists( $file_path ) ) {
			return array(
				'success' => false,
				'message' => __( 'Image file not found on server.', 'smart-image-optimizer' ),
			);
		}

		$original_size    = filesize( $file_path );
		$original_filename = basename( $file_path );

		// Backup the original.
		$backup_path = $this->backup_image( $file_path, $attachment_id );
		if ( ! $backup_path ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup of original image.', 'smart-image-optimizer' ),
			);
		}

		// Log as pending.
		$this->db->upsert_log( array(
			'attachment_id'    => $attachment_id,
			'original_filename' => $original_filename,
			'original_size'    => $original_size,
			'status'           => 'processing',
			'backup_path'      => $backup_path,
		) );

		// Call API.
		if ( $convert_webp ) {
			$result = $this->api->convert_to_webp( $file_path );
		} else {
			$result = $this->api->compress_image( $file_path );
		}

		if ( ! $result['success'] ) {
			$this->db->upsert_log( array(
				'attachment_id' => $attachment_id,
				'original_filename' => $original_filename,
				'original_size'    => $original_size,
				'status'           => 'failed',
				'backup_path'      => $backup_path,
				'error_message'    => $result['error'],
			) );

			return array(
				'success' => false,
				'message' => $result['error'],
			);
		}

		// Write optimized data back to original path.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$written = file_put_contents( $file_path, $result['output_data'] );
		if ( false === $written ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to write optimized image to disk.', 'smart-image-optimizer' ),
			);
		}

		$optimized_size   = filesize( $file_path );
		$savings_bytes    = max( 0, $original_size - $optimized_size );
		$savings_percent  = $original_size > 0 ? round( ( $savings_bytes / $original_size ) * 100, 2 ) : 0;

		// Handle WebP: new file extension needed.
		if ( $convert_webp && isset( $result['output_type'] ) && 'image/webp' === $result['output_type'] ) {
			$new_file_path = $this->change_extension( $file_path, 'webp' );
			if ( $new_file_path && $new_file_path !== $file_path ) {
				// Use WP_Filesystem instead of rename() to follow WordPress standards.
				if ( ! function_exists( 'WP_Filesystem' ) ) {
					require_once ABSPATH . 'wp-admin/includes/file.php';
				}
				global $wp_filesystem;
				if ( empty( $wp_filesystem ) ) {
					WP_Filesystem();
				}
				$wp_filesystem->move( $file_path, $new_file_path, true );
				update_attached_file( $attachment_id, $new_file_path );
				$file_path = $new_file_path;
			}
		}

		// Regenerate metadata.
		$this->regenerate_attachment_metadata( $attachment_id, $file_path, $result );

		// ── Update compression counter ────────────────────────────────────────
		// api_calls_made = 1 for a plain compress, 2 for compress + WebP convert.
		// We MUST add the actual number of calls made, NOT always +1.
		$api_calls_made = (int) ( $result['api_calls_made'] ?? 1 );

		// Prefer the authoritative live count from Tinify's response header.
		// It already reflects all calls made this month on the account, so we
		// can sync directly rather than risk drift from counting manually.
		$tinify_live_count = (int) ( $result['compressions_used'] ?? 0 );

		if ( $tinify_live_count > 0 ) {
			// Tinify returned a live count — use it as the source of truth.
			update_option( 'sio_compressions_this_month', $tinify_live_count, false );
		} else {
			// Fallback: increment locally by the correct number of calls made.
			$current_count = (int) get_option( 'sio_compressions_this_month', 0 );
			update_option( 'sio_compressions_this_month', $current_count + $api_calls_made, false );
		}

		// Update post meta to mark as optimized.
		update_post_meta( $attachment_id, '_sio_optimized', 1 );
		update_post_meta( $attachment_id, '_sio_original_size', $original_size );
		update_post_meta( $attachment_id, '_sio_optimized_size', $optimized_size );
		update_post_meta( $attachment_id, '_sio_savings_percent', $savings_percent );

		// Save log — store actual API calls made for this image for audit purposes.
		$this->db->upsert_log( array(
			'attachment_id'         => $attachment_id,
			'original_filename'     => $original_filename,
			'optimized_filename'    => basename( $file_path ),
			'original_size'         => $original_size,
			'optimized_size'        => $optimized_size,
			'savings_bytes'         => $savings_bytes,
			'savings_percent'       => $savings_percent,
			'status'                => 'optimized',
			'backup_path'           => $backup_path,
			'api_compressions_used' => $api_calls_made, // 1 or 2 — what was actually charged
		) );

		return array(
			'success'         => true,
			'message'         => sprintf(
				/* translators: 1: savings percent, 2: savings in KB */
				__( 'Optimized! Saved %1$s%% (%2$s KB)', 'smart-image-optimizer' ),
				$savings_percent,
				round( $savings_bytes / 1024, 1 )
			),
			'data'            => array(
				'original_size'   => $original_size,
				'optimized_size'  => $optimized_size,
				'savings_bytes'   => $savings_bytes,
				'savings_percent' => $savings_percent,
				'attachment_id'   => $attachment_id,
			),
		);
	}

	/**
	 * Restore an image from backup.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array
	 */
	public function restore_original( $attachment_id ) {
		$attachment_id = absint( $attachment_id );
		$log           = $this->db->get_log_by_attachment( $attachment_id );

		if ( ! $log || empty( $log->backup_path ) ) {
			return array(
				'success' => false,
				'message' => __( 'No backup found for this image.', 'smart-image-optimizer' ),
			);
		}

		$backup_path = $log->backup_path;
		if ( ! file_exists( $backup_path ) ) {
			return array(
				'success' => false,
				'message' => __( 'Backup file not found on disk.', 'smart-image-optimizer' ),
			);
		}

		$file_path = get_attached_file( $attachment_id );
		if ( ! $file_path ) {
			return array(
				'success' => false,
				'message' => __( 'Could not determine current file path.', 'smart-image-optimizer' ),
			);
		}

		if ( ! copy( $backup_path, $file_path ) ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to restore backup.', 'smart-image-optimizer' ),
			);
		}

		// Clear optimization meta.
		delete_post_meta( $attachment_id, '_sio_optimized' );
		delete_post_meta( $attachment_id, '_sio_original_size' );
		delete_post_meta( $attachment_id, '_sio_optimized_size' );
		delete_post_meta( $attachment_id, '_sio_savings_percent' );

		// Update log.
		$this->db->upsert_log( array(
			'attachment_id'  => $attachment_id,
			'original_filename' => basename( $file_path ),
			'status'         => 'restored',
			'original_size'  => filesize( $file_path ),
			'optimized_size' => 0,
			'savings_bytes'  => 0,
			'savings_percent' => 0,
			'backup_path'    => $backup_path,
		) );

		// Regenerate metadata for restored file.
		$metadata = wp_generate_attachment_metadata( $attachment_id, $file_path );
		wp_update_attachment_metadata( $attachment_id, $metadata );

		return array(
			'success' => true,
			'message' => __( 'Original image restored successfully.', 'smart-image-optimizer' ),
		);
	}

	/**
	 * Backup an image before optimization.
	 *
	 * @param string $file_path     Absolute path to original image.
	 * @param int    $attachment_id Attachment ID.
	 * @return string|false Backup path on success, false on failure.
	 */
	public function backup_image( $file_path, $attachment_id ) {
		$upload_dir  = wp_upload_dir();
		$backup_base = trailingslashit( $upload_dir['basedir'] ) . self::BACKUP_DIR;

		// Create backup directory if needed.
		if ( ! file_exists( $backup_base ) ) {
			wp_mkdir_p( $backup_base );
			// Protect with .htaccess.
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $backup_base . '/.htaccess', 'deny from all' );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $backup_base . '/index.php', '<?php // Silence is golden.' );
		}

		$backup_filename = $attachment_id . '_' . basename( $file_path );
		$backup_path     = trailingslashit( $backup_base ) . $backup_filename;

		if ( ! copy( $file_path, $backup_path ) ) {
			return false;
		}

		return $backup_path;
	}

	/**
	 * Regenerate attachment metadata after optimization.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $file_path     Path to optimized file.
	 * @param array  $api_result    API result data.
	 */
	private function regenerate_attachment_metadata( $attachment_id, $file_path, $api_result ) {
		// Update file size in metadata without full regeneration (faster).
		$meta = wp_get_attachment_metadata( $attachment_id );
		if ( is_array( $meta ) ) {
			$meta['filesize'] = filesize( $file_path );
			wp_update_attachment_metadata( $attachment_id, $meta );
		}
	}

	/**
	 * Change file extension.
	 *
	 * @param string $file_path Original file path.
	 * @param string $new_ext   New extension (without dot).
	 * @return string New file path.
	 */
	private function change_extension( $file_path, $new_ext ) {
		$info = pathinfo( $file_path );
		return $info['dirname'] . '/' . $info['filename'] . '.' . $new_ext;
	}

	/**
	 * Get all media library images with optimization status.
	 *
	 * @param array $args Query args.
	 * @return array
	 */
	public function get_media_images( array $args = array() ) {
		$defaults = array(
			'posts_per_page' => 20,
			'paged'          => 1,
			'status_filter'  => '', // 'optimized', 'not_optimized', 'failed'.
		);
		$args = wp_parse_args( $args, $defaults );

		$query_args = array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'post_mime_type' => array( 'image/jpeg', 'image/png', 'image/webp' ),
			'posts_per_page' => absint( $args['posts_per_page'] ),
			'paged'          => absint( $args['paged'] ),
			'fields'         => 'ids',
			'no_found_rows'  => false,
		);

		if ( 'optimized' === $args['status_filter'] ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			$query_args['meta_query'] = array(
				array(
					'key'     => '_sio_optimized',
					'value'   => '1',
					'compare' => '=',
				),
			);
		} elseif ( 'not_optimized' === $args['status_filter'] ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			$query_args['meta_query'] = array(
				array(
					'key'     => '_sio_optimized',
					'compare' => 'NOT EXISTS',
				),
			);
		}

		$query   = new WP_Query( $query_args );
		$ids     = $query->posts;
		$images  = array();

		foreach ( $ids as $id ) {
			$images[] = $this->get_image_data( $id );
		}

		return array(
			'images'      => $images,
			'total'       => $query->found_posts,
			'total_pages' => $query->max_num_pages,
		);
	}

	/**
	 * Get structured data for a single attachment.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array
	 */
	public function get_image_data( $attachment_id ) {
		$attachment_id = absint( $attachment_id );
		$file_path     = get_attached_file( $attachment_id );
		$file_size     = $file_path && file_exists( $file_path ) ? filesize( $file_path ) : 0;
		$is_optimized  = (bool) get_post_meta( $attachment_id, '_sio_optimized', true );
		$log           = $this->db->get_log_by_attachment( $attachment_id );

		return array(
			'id'                => $attachment_id,
			'title'             => get_the_title( $attachment_id ),
			'filename'          => $file_path ? basename( $file_path ) : '',
			'url'               => wp_get_attachment_url( $attachment_id ),
			'thumbnail'         => wp_get_attachment_image_url( $attachment_id, 'thumbnail' ),
			'alt'               => get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ),
			'file_size'         => $file_size,
			'file_size_human'   => size_format( $file_size ),
			'is_optimized'      => $is_optimized,
			'original_size'     => $log ? (int) $log->original_size : $file_size,
			'optimized_size'    => $log ? (int) $log->optimized_size : 0,
			'savings_bytes'     => $log ? (int) $log->savings_bytes : 0,
			'savings_percent'   => $log ? (float) $log->savings_percent : 0,
			'status'            => $log ? $log->status : 'not_optimized',
			'has_backup'        => $log && ! empty( $log->backup_path ) && file_exists( $log->backup_path ),
			'optimized_at'      => $log ? $log->updated_at : '',
		);
	}

	/**
	 * Get IDs of all unoptimized images.
	 *
	 * @param int $limit Max IDs to return. 0 = all.
	 * @return int[]
	 */
	public function get_unoptimized_ids( $limit = 0 ) {
		$args = array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'post_mime_type' => array( 'image/jpeg', 'image/png', 'image/webp' ),
			'posts_per_page' => $limit > 0 ? $limit : -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'meta_query'     => array(
				array(
					'key'     => '_sio_optimized',
					'compare' => 'NOT EXISTS',
				),
			),
		);

		return get_posts( $args );
	}
}
