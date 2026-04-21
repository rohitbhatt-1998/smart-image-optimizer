<?php
/**
 * File Renamer.
 *
 * Renames image files to SEO-friendly names and updates all references.
 *
 * @package SmartImageOptimizer
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SIO_File_Renamer
 */
class SIO_File_Renamer {

	/**
	 * Get initialised WP_Filesystem instance.
	 *
	 * @return WP_Filesystem_Base
	 */
	private function get_filesystem() {
		global $wp_filesystem;
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( empty( $wp_filesystem ) ) {
			WP_Filesystem();
		}
		return $wp_filesystem;
	}

	/**
	 * Rename an attachment file and update all references.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $new_name      New filename (without extension).
	 * @return array
	 */
	public function rename_attachment( $attachment_id, $new_name ) {
		$attachment_id = absint( $attachment_id );

		if ( ! $attachment_id || 'attachment' !== get_post_type( $attachment_id ) ) {
			return array(
				'success' => false,
				'message' => __( 'Invalid attachment ID.', 'smart-image-optimizer' ),
			);
		}

		$current_path = get_attached_file( $attachment_id );
		if ( ! $current_path || ! file_exists( $current_path ) ) {
			return array(
				'success' => false,
				'message' => __( 'Original file not found.', 'smart-image-optimizer' ),
			);
		}

		$path_info    = pathinfo( $current_path );
		$dir          = $path_info['dirname'];
		$extension    = strtolower( $path_info['extension'] );
		$old_basename = $path_info['basename'];
		$old_filename = $path_info['filename'];

		// Sanitize and slugify the new name.
		$sanitized_name = $this->sanitize_filename( $new_name );
		if ( empty( $sanitized_name ) ) {
			return array(
				'success' => false,
				'message' => __( 'New filename is empty after sanitization.', 'smart-image-optimizer' ),
			);
		}

		// Same name, nothing to do.
		if ( $sanitized_name === $old_filename ) {
			return array(
				'success' => true,
				'message' => __( 'Filename is already the same.', 'smart-image-optimizer' ),
				'skipped' => true,
			);
		}

		$new_basename = $sanitized_name . '.' . $extension;
		$new_path     = $dir . '/' . $new_basename;

		// Avoid overwriting existing files.
		$new_path = $this->get_unique_path( $new_path );
		$new_basename = basename( $new_path );
		$new_filename = pathinfo( $new_path, PATHINFO_FILENAME );

		// Collect all size paths before rename.
		$all_old_paths = $this->get_all_size_paths( $current_path, $attachment_id );

		// Rename main file using WP_Filesystem (avoids direct rename() call).
		$fs = $this->get_filesystem();
		if ( ! $fs || ! $fs->move( $current_path, $new_path, true ) ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to rename the image file.', 'smart-image-optimizer' ),
			);
		}

		// Rename thumbnail sizes.
		$renamed_sizes = $this->rename_thumbnail_sizes( $all_old_paths, $old_filename, $new_filename, $dir );

		// Update attachment meta.
		update_attached_file( $attachment_id, $new_path );

		// Update attachment post title and slug.
		wp_update_post( array(
			'ID'         => $attachment_id,
			'post_title' => $sanitized_name,
			'post_name'  => $sanitized_name,
		) );

		// Update metadata file references.
		$this->update_attachment_metadata( $attachment_id, $old_filename, $new_filename );

		// Update URLs in post content.
		$upload_dir   = wp_upload_dir();
		$old_url      = str_replace( $upload_dir['basedir'], $upload_dir['baseurl'], $current_path );
		$new_url      = str_replace( $upload_dir['basedir'], $upload_dir['baseurl'], $new_path );
		$replaced     = $this->update_content_urls( $old_url, $new_url, $old_filename, $new_filename );

		// Update log.
		$db  = SIO_Database::get_instance();
		$log = $db->get_log_by_attachment( $attachment_id );
		if ( $log ) {
			$db->upsert_log( array_merge( (array) $log, array(
				'attachment_id'    => $attachment_id,
				'optimized_filename' => $new_basename,
				'filename_renamed' => 1,
			) ) );
		}

		return array(
			'success'       => true,
			'message'       => sprintf(
				/* translators: 1: old filename, 2: new filename */
				__( 'File renamed from "%1$s" to "%2$s".', 'smart-image-optimizer' ),
				$old_basename,
				$new_basename
			),
			'old_filename'  => $old_basename,
			'new_filename'  => $new_basename,
			'old_url'       => $old_url,
			'new_url'       => $new_url,
			'sizes_renamed' => $renamed_sizes,
			'posts_updated' => $replaced,
		);
	}

	/**
	 * Auto-rename file to SEO-friendly slug from current name.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array
	 */
	public function auto_rename( $attachment_id ) {
		$attachment_id = absint( $attachment_id );
		$file_path     = get_attached_file( $attachment_id );

		if ( ! $file_path ) {
			return array( 'success' => false, 'message' => __( 'File not found.', 'smart-image-optimizer' ) );
		}

		$old_filename   = pathinfo( $file_path, PATHINFO_FILENAME );
		$sanitized_name = $this->sanitize_filename( $old_filename );

		if ( $sanitized_name === $old_filename ) {
			return array(
				'success' => true,
				'message' => __( 'Filename is already SEO-friendly.', 'smart-image-optimizer' ),
				'skipped' => true,
			);
		}

		return $this->rename_attachment( $attachment_id, $sanitized_name );
	}

	/**
	 * Sanitize a filename to be SEO-friendly.
	 *
	 * - Lowercase
	 * - Replace spaces/underscores with hyphens
	 * - Remove special characters
	 * - Limit length
	 *
	 * @param string $name Raw filename (without extension).
	 * @return string
	 */
	public function sanitize_filename( $name ) {
		// Remove dimension suffixes like -1024x768.
		$name = preg_replace( '/-\d+x\d+$/', '', $name );
		// Lowercase.
		$name = strtolower( $name );
		// Replace underscores and spaces with hyphens.
		$name = preg_replace( '/[\s_]+/', '-', $name );
		// Remove characters not suitable for filenames.
		$name = preg_replace( '/[^a-z0-9\-]/', '', $name );
		// Replace multiple hyphens with single.
		$name = preg_replace( '/-+/', '-', $name );
		// Trim hyphens.
		$name = trim( $name, '-' );
		// Limit length to 80 chars.
		if ( strlen( $name ) > 80 ) {
			$name = substr( $name, 0, 80 );
			$name = rtrim( $name, '-' );
		}

		return $name;
	}

	/**
	 * Get a unique file path (appends -2, -3, etc. if file exists).
	 *
	 * @param string $path Desired path.
	 * @return string
	 */
	private function get_unique_path( $path ) {
		if ( ! file_exists( $path ) ) {
			return $path;
		}

		$info      = pathinfo( $path );
		$dir       = $info['dirname'];
		$filename  = $info['filename'];
		$extension = $info['extension'];
		$counter   = 2;

		while ( file_exists( $dir . '/' . $filename . '-' . $counter . '.' . $extension ) ) {
			++$counter;
		}

		return $dir . '/' . $filename . '-' . $counter . '.' . $extension;
	}

	/**
	 * Collect all size variant paths for an attachment.
	 *
	 * @param string $main_path     Path to main image.
	 * @param int    $attachment_id Attachment ID.
	 * @return array
	 */
	private function get_all_size_paths( $main_path, $attachment_id ) {
		$paths = array( $main_path );
		$meta  = wp_get_attachment_metadata( $attachment_id );

		if ( isset( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
			$dir = dirname( $main_path );
			foreach ( $meta['sizes'] as $size ) {
				if ( ! empty( $size['file'] ) ) {
					$paths[] = $dir . '/' . $size['file'];
				}
			}
		}

		return $paths;
	}

	/**
	 * Rename thumbnail size files.
	 *
	 * @param array  $old_paths    All old size paths.
	 * @param string $old_filename Old base filename (no ext).
	 * @param string $new_filename New base filename (no ext).
	 * @param string $dir          Directory path.
	 * @return int Number of files renamed.
	 */
	private function rename_thumbnail_sizes( $old_paths, $old_filename, $new_filename, $dir ) {
		$count = 0;

		foreach ( $old_paths as $old_path ) {
			if ( $old_path === $dir . '/' . $old_filename || ! file_exists( $old_path ) ) {
				continue;
			}

			$old_base = basename( $old_path );
			$new_base = str_replace( $old_filename, $new_filename, $old_base );
			$new_path = $dir . '/' . $new_base;

			$fs = $this->get_filesystem();
			if ( $fs && $fs->move( $old_path, $new_path, true ) ) {
				++$count;
			}
		}

		return $count;
	}

	/**
	 * Update file references in attachment metadata.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $old_filename  Old filename (no ext).
	 * @param string $new_filename  New filename (no ext).
	 */
	private function update_attachment_metadata( $attachment_id, $old_filename, $new_filename ) {
		$meta = wp_get_attachment_metadata( $attachment_id );

		if ( ! is_array( $meta ) ) {
			return;
		}

		// Update main file reference.
		if ( isset( $meta['file'] ) ) {
			$meta['file'] = str_replace( $old_filename, $new_filename, $meta['file'] );
		}

		// Update size file references.
		if ( isset( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
			foreach ( $meta['sizes'] as $size_key => $size_data ) {
				if ( isset( $size_data['file'] ) ) {
					$meta['sizes'][ $size_key ]['file'] = str_replace( $old_filename, $new_filename, $size_data['file'] );
				}
			}
		}

		wp_update_attachment_metadata( $attachment_id, $meta );
	}

	/**
	 * Update image URLs in all post content.
	 *
	 * @param string $old_url      Old image URL.
	 * @param string $new_url      New image URL.
	 * @param string $old_filename Old filename (no ext).
	 * @param string $new_filename New filename (no ext).
	 * @return int Number of posts updated.
	 */
	private function update_content_urls( $old_url, $new_url, $old_filename, $new_filename ) {
		global $wpdb;

		$old_escaped = esc_url_raw( $old_url );
		$new_escaped = esc_url_raw( $new_url );

		if ( $old_escaped === $new_escaped ) {
			return 0;
		}

		// Update post content.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->posts} SET post_content = REPLACE(post_content, %s, %s) WHERE post_content LIKE %s",
				$old_escaped,
				$new_escaped,
				'%' . $wpdb->esc_like( $old_filename ) . '%'
			)
		);

		// Update post meta (e.g., Gutenberg gallery blocks, ACF fields).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->postmeta} SET meta_value = REPLACE(meta_value, %s, %s) WHERE meta_value LIKE %s",
				$old_escaped,
				$new_escaped,
				'%' . $wpdb->esc_like( $old_filename ) . '%'
			)
		);

		return (int) $updated;
	}
}
