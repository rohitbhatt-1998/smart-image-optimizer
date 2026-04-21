<?php
/**
 * ALT Tag Manager.
 *
 * Handles reading, setting, and auto-generating ALT tags for images.
 *
 * @package SmartImageOptimizer
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SIO_Alt_Manager
 */
class SIO_Alt_Manager {

	/**
	 * Meta key for ALT tag.
	 */
	const ALT_META_KEY = '_wp_attachment_image_alt';

	/**
	 * Set ALT tag for an attachment.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $alt_text      ALT text to set.
	 * @return array
	 */
	public function set_alt( $attachment_id, $alt_text ) {
		$attachment_id = absint( $attachment_id );

		if ( ! $attachment_id || 'attachment' !== get_post_type( $attachment_id ) ) {
			return array(
				'success' => false,
				'message' => __( 'Invalid attachment ID.', 'smart-image-optimizer' ),
			);
		}

		$sanitized_alt = sanitize_text_field( $alt_text );
		update_post_meta( $attachment_id, self::ALT_META_KEY, $sanitized_alt );

		// Log the change in optimization log.
		$db  = SIO_Database::get_instance();
		$log = $db->get_log_by_attachment( $attachment_id );
		if ( $log ) {
			$db->upsert_log( array_merge(
				(array) $log,
				array(
					'attachment_id'  => $attachment_id,
					'alt_tag_updated' => 1,
				)
			) );
		}

		return array(
			'success' => true,
			'message' => __( 'ALT tag updated successfully.', 'smart-image-optimizer' ),
			'alt'     => $sanitized_alt,
		);
	}

	/**
	 * Get ALT tag for an attachment.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string
	 */
	public function get_alt( $attachment_id ) {
		return (string) get_post_meta( absint( $attachment_id ), self::ALT_META_KEY, true );
	}

	/**
	 * Auto-generate ALT tag from filename or title.
	 *
	 * @param int  $attachment_id Attachment ID.
	 * @param bool $overwrite     Whether to overwrite existing ALT tags.
	 * @return array
	 */
	public function auto_generate_alt( $attachment_id, $overwrite = false ) {
		$attachment_id = absint( $attachment_id );

		$existing_alt = $this->get_alt( $attachment_id );
		if ( ! empty( $existing_alt ) && ! $overwrite ) {
			return array(
				'success'  => true,
				'message'  => __( 'ALT tag already exists (skipped).', 'smart-image-optimizer' ),
				'alt'      => $existing_alt,
				'skipped'  => true,
			);
		}

		// Generate from attachment title first.
		$title = get_the_title( $attachment_id );
		if ( ! empty( $title ) ) {
			$generated_alt = $this->title_to_alt( $title );
		} else {
			// Fall back to filename.
			$file_path = get_attached_file( $attachment_id );
			if ( $file_path ) {
				$filename      = pathinfo( $file_path, PATHINFO_FILENAME );
				$generated_alt = $this->filename_to_alt( $filename );
			} else {
				return array(
					'success' => false,
					'message' => __( 'Could not determine ALT text source.', 'smart-image-optimizer' ),
				);
			}
		}

		$result = $this->set_alt( $attachment_id, $generated_alt );
		$result['generated'] = true;

		return $result;
	}

	/**
	 * Bulk update missing ALT tags.
	 *
	 * @param bool $overwrite Overwrite existing tags.
	 * @return array
	 */
	public function bulk_generate_alt( $overwrite = false ) {
		$args = array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'post_mime_type' => array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif' ),
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		);

		if ( ! $overwrite ) {
			// meta_query is necessary here to find attachments with missing/empty ALT tags.
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			$args['meta_query'] = array(
				'relation' => 'OR',
				array(
					'key'     => self::ALT_META_KEY,
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => self::ALT_META_KEY,
					'value'   => '',
					'compare' => '=',
				),
			);
		}

		$ids     = get_posts( $args );
		$updated = 0;
		$skipped = 0;
		$failed  = 0;

		foreach ( $ids as $id ) {
			$result = $this->auto_generate_alt( $id, $overwrite );
			if ( $result['success'] ) {
				if ( ! empty( $result['skipped'] ) ) {
					++$skipped;
				} else {
					++$updated;
				}
			} else {
				++$failed;
			}
		}

		return array(
			'success' => true,
			'updated' => $updated,
			'skipped' => $skipped,
			'failed'  => $failed,
			'total'   => count( $ids ),
			'message' => sprintf(
				/* translators: 1: updated count, 2: skipped count */
				__( 'ALT tags processed: %1$d updated, %2$d skipped.', 'smart-image-optimizer' ),
				$updated,
				$skipped
			),
		);
	}

	/**
	 * Get count of images missing ALT tags.
	 *
	 * @return int
	 */
	public function get_missing_alt_count() {
		// meta_query is necessary to find images with missing/empty ALT tags.
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		$args = array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'post_mime_type' => array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif' ),
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'relation' => 'OR',
				array(
					'key'     => self::ALT_META_KEY,
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => self::ALT_META_KEY,
					'value'   => '',
					'compare' => '=',
				),
			),
		);

		return count( get_posts( $args ) );
	}

	/**
	 * Convert a title string to clean ALT text.
	 *
	 * @param string $title Attachment title.
	 * @return string
	 */
	private function title_to_alt( $title ) {
		// Remove common WordPress auto-generated suffixes like "-2", "-3".
		$alt = preg_replace( '/-\d+$/', '', $title );
		return sanitize_text_field( trim( $alt ) );
	}

	/**
	 * Convert a filename to readable ALT text.
	 *
	 * e.g. "my-product-image-1024x768" → "My Product Image"
	 *
	 * @param string $filename Filename without extension.
	 * @return string
	 */
	private function filename_to_alt( $filename ) {
		// Remove dimension suffixes like -1024x768.
		$alt = preg_replace( '/-\d+x\d+$/', '', $filename );
		// Replace dashes and underscores with spaces.
		$alt = str_replace( array( '-', '_' ), ' ', $alt );
		// Title case.
		$alt = ucwords( strtolower( $alt ) );
		return sanitize_text_field( trim( $alt ) );
	}
}
