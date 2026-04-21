<?php
/**
 * Uninstall Script.
 *
 * Runs when the plugin is deleted via the WordPress admin.
 * Removes all plugin data: options, custom tables, post meta.
 *
 * @package SmartImageOptimizer
 */

// Exit if not called by WordPress during uninstall.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Only proceed if user selected "Delete plugin data" (optional setting).
$delete_data = get_option( 'sio_delete_data_on_uninstall', false );

if ( ! $delete_data ) {
	// Leave data intact unless user opted in.
	return;
}

global $wpdb;

// 1. Delete plugin options.
$options_to_delete = array(
	'sio_tinify_api_key',
	'sio_auto_optimize',
	'sio_convert_webp',
	'sio_db_version',
	'sio_compressions_this_month',
	'sio_delete_data_on_uninstall',
);

foreach ( $options_to_delete as $option ) {
	delete_option( $option );
}

// 2. Delete post meta added by the plugin.
$post_meta_keys = array(
	'_sio_optimized',
	'_sio_original_size',
	'_sio_optimized_size',
	'_sio_savings_percent',
);

foreach ( $post_meta_keys as $meta_key ) {
	// Direct delete on uninstall is intentional — no cache needed during plugin removal.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
	$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => $meta_key ), array( '%s' ) );
}

// 3. Drop custom tables.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared
$wpdb->query( 'DROP TABLE IF EXISTS ' . esc_sql( $wpdb->prefix . 'sio_optimization_log' ) );

// 4. Remove backup directory.
$upload_dir  = wp_upload_dir();
$backup_dir  = trailingslashit( $upload_dir['basedir'] ) . 'sio-backups';

if ( is_dir( $backup_dir ) ) {
	sio_uninstall_rmdir( $backup_dir );
}

/**
 * Recursively remove a directory.
 *
 * @param string $dir Directory path.
 */
function sio_uninstall_rmdir( $dir ) {
	if ( ! is_dir( $dir ) ) {
		return;
	}

	$files = array_diff( scandir( $dir ), array( '.', '..' ) );
	foreach ( $files as $file ) {
		$path = $dir . '/' . $file;
		if ( is_dir( $path ) ) {
			sio_uninstall_rmdir( $path );
		} else {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			unlink( $path );
		}
	}

	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	rmdir( $dir );
}
