<?php
/**
 * Database handler.
 *
 * Creates and manages custom tables for optimization history.
 *
 * @package SmartImageOptimizer
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SIO_Database
 */
class SIO_Database {

	/**
	 * Singleton instance.
	 *
	 * @var SIO_Database
	 */
	private static $instance = null;

	/**
	 * Table name: optimization log.
	 *
	 * @var string
	 */
	public $log_table;

	/**
	 * Constructor.
	 */
	private function __construct() {
		global $wpdb;
		$this->log_table = $wpdb->prefix . 'sio_optimization_log';
	}

	/**
	 * Get instance.
	 *
	 * @return SIO_Database
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Create tables if they don't exist.
	 */
	public function maybe_create_tables() {
		$installed_version = get_option( 'sio_db_version', '0' );
		if ( version_compare( $installed_version, SIO_DB_VERSION, '<' ) ) {
			$this->create_tables();
		}
	}

	/**
	 * Create custom database tables.
	 */
	public function create_tables() {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE IF NOT EXISTS {$this->log_table} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			attachment_id BIGINT(20) UNSIGNED NOT NULL,
			original_filename VARCHAR(255) NOT NULL DEFAULT '',
			optimized_filename VARCHAR(255) NOT NULL DEFAULT '',
			original_size BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			optimized_size BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			savings_bytes BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			savings_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
			status VARCHAR(50) NOT NULL DEFAULT 'pending',
			backup_path VARCHAR(512) NOT NULL DEFAULT '',
			alt_tag_updated TINYINT(1) NOT NULL DEFAULT 0,
			filename_renamed TINYINT(1) NOT NULL DEFAULT 0,
			api_compressions_used INT(11) NOT NULL DEFAULT 0,
			error_message TEXT DEFAULT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY attachment_id (attachment_id),
			KEY status (status),
			KEY created_at (created_at)
		) $charset_collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		update_option( 'sio_db_version', SIO_DB_VERSION );
	}

	/**
	 * Drop tables on uninstall.
	 */
	public static function drop_tables() {
		global $wpdb;
		// Table name is a trusted constant — prefix + fixed string, safe to use directly.
		$wpdb->query( 'DROP TABLE IF EXISTS ' . esc_sql( $wpdb->prefix . 'sio_optimization_log' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Insert or update an optimization log entry.
	 *
	 * @param array $data Log data.
	 * @return int|false Inserted ID or false on failure.
	 */
	public function upsert_log( array $data ) {
		global $wpdb;

		$existing_id = $this->get_log_id_by_attachment( $data['attachment_id'] );

		$sanitized = array(
			'attachment_id'       => absint( $data['attachment_id'] ),
			'original_filename'   => sanitize_file_name( $data['original_filename'] ?? '' ),
			'optimized_filename'  => sanitize_file_name( $data['optimized_filename'] ?? '' ),
			'original_size'       => absint( $data['original_size'] ?? 0 ),
			'optimized_size'      => absint( $data['optimized_size'] ?? 0 ),
			'savings_bytes'       => absint( $data['savings_bytes'] ?? 0 ),
			'savings_percent'     => (float) ( $data['savings_percent'] ?? 0 ),
			'status'              => sanitize_key( $data['status'] ?? 'pending' ),
			'backup_path'         => sanitize_text_field( $data['backup_path'] ?? '' ),
			'alt_tag_updated'     => (int) ( $data['alt_tag_updated'] ?? 0 ),
			'filename_renamed'    => (int) ( $data['filename_renamed'] ?? 0 ),
			'api_compressions_used' => absint( $data['api_compressions_used'] ?? 0 ),
			'error_message'       => isset( $data['error_message'] ) ? sanitize_text_field( $data['error_message'] ) : null,
			'updated_at'          => current_time( 'mysql' ),
		);

		$formats = array( '%d', '%s', '%s', '%d', '%d', '%d', '%f', '%s', '%s', '%d', '%d', '%d', '%s', '%s' );

		$att_id = absint( $data['attachment_id'] );

		if ( $existing_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$this->log_table,
				$sanitized,
				array( 'id' => $existing_id ),
				$formats,
				array( '%d' )
			);
			$inserted = $existing_id;
		} else {
			$sanitized['created_at'] = current_time( 'mysql' );
			$formats[]               = '%s';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->insert( $this->log_table, $sanitized, $formats );
			$inserted = $wpdb->insert_id;
		}

		// Invalidate caches for this attachment and aggregate stats.
		wp_cache_delete( 'sio_log_id_' . $att_id, 'sio_db' );
		wp_cache_delete( 'sio_log_row_' . $att_id, 'sio_db' );
		wp_cache_delete( 'sio_stats', 'sio_db' );
		wp_cache_delete( 'sio_log_count_', 'sio_db' );
		wp_cache_delete( 'sio_log_count_optimized', 'sio_db' );

		return $inserted;
	}

	/**
	 * Get log entry ID by attachment ID.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return int|null
	 */
	public function get_log_id_by_attachment( $attachment_id ) {
		global $wpdb;
		$attachment_id = absint( $attachment_id );
		$cache_key     = 'sio_log_id_' . $attachment_id;
		$cached        = wp_cache_get( $cache_key, 'sio_db' );
		if ( false !== $cached ) {
			return $cached ?: null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$result = $wpdb->get_var(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				'SELECT id FROM ' . esc_sql( $this->log_table ) . ' WHERE attachment_id = %d LIMIT 1',
				$attachment_id
			)
		);
		wp_cache_set( $cache_key, $result ?? 0, 'sio_db', 300 );
		return $result;
	}

	/**
	 * Get log entry by attachment ID.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return object|null
	 */
	public function get_log_by_attachment( $attachment_id ) {
		global $wpdb;
		$attachment_id = absint( $attachment_id );
		$cache_key     = 'sio_log_row_' . $attachment_id;
		$cached        = wp_cache_get( $cache_key, 'sio_db' );
		if ( false !== $cached ) {
			return $cached ?: null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$result = $wpdb->get_row(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				'SELECT * FROM ' . esc_sql( $this->log_table ) . ' WHERE attachment_id = %d LIMIT 1',
				$attachment_id
			)
		);
		wp_cache_set( $cache_key, $result ?? 0, 'sio_db', 300 );
		return $result;
	}

	/**
	 * Get all log entries with optional filters.
	 *
	 * @param array $args Query args.
	 * @return array
	 */
	public function get_logs( array $args = array() ) {
		global $wpdb;

		$defaults = array(
			'status'   => '',
			'limit'    => 50,
			'offset'   => 0,
			'orderby'  => 'created_at',
			'order'    => 'DESC',
		);
		$args = wp_parse_args( $args, $defaults );

		// Validate orderby and order against allowlists — never use raw user input.
		$allowed_order  = array( 'ASC', 'DESC' );
		$allowed_fields = array( 'id', 'attachment_id', 'original_size', 'savings_percent', 'created_at', 'status' );
		$order   = in_array( strtoupper( $args['order'] ), $allowed_order, true ) ? strtoupper( $args['order'] ) : 'DESC';
		$orderby = in_array( $args['orderby'], $allowed_fields, true ) ? $args['orderby'] : 'created_at';

		$limit  = absint( $args['limit'] );
		$offset = absint( $args['offset'] );

		// esc_sql() is used for the table name (trusted constant), orderby and order
		// (validated against allowlists above). Status is passed as a %s placeholder
		// via prepare(). Two separate code paths avoid mixing dynamic WHERE clauses
		// with prepare() in a way that confuses static analysis.
		$table = esc_sql( $this->log_table );
		$col   = esc_sql( $orderby );
		$dir   = esc_sql( $order );

		if ( ! empty( $args['status'] ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			return $wpdb->get_results(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"SELECT * FROM {$table} WHERE status = %s ORDER BY {$col} {$dir} LIMIT %d OFFSET %d",
					sanitize_key( $args['status'] ),
					$limit,
					$offset
				)
			);
		}

		// No status filter — query is fully static apart from the validated + escaped values.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT * FROM {$table} ORDER BY {$col} {$dir} LIMIT %d OFFSET %d",
				$limit,
				$offset
			)
		);
	}

	/**
	 * Get total count of log entries.
	 *
	 * @param string $status Optional status filter.
	 * @return int
	 */
	public function get_log_count( $status = '' ) {
		global $wpdb;
		$cache_key = 'sio_log_count_' . sanitize_key( $status );
		$cached    = wp_cache_get( $cache_key, 'sio_db' );
		if ( false !== $cached ) {
			return (int) $cached;
		}

		if ( ! empty( $status ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$result = (int) $wpdb->get_var(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					'SELECT COUNT(*) FROM ' . esc_sql( $this->log_table ) . ' WHERE status = %s',
					sanitize_key( $status )
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.NotPrepared
			$result = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . esc_sql( $this->log_table ) );
		}

		wp_cache_set( $cache_key, $result, 'sio_db', 60 );
		return $result;
	}

	/**
	 * Get optimization summary stats.
	 *
	 * @return object
	 */
	public function get_stats() {
		global $wpdb;
		$cache_key = 'sio_stats';
		$cached    = wp_cache_get( $cache_key, 'sio_db' );
		if ( false !== $cached ) {
			return $cached;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
		$result = $wpdb->get_row(
			"SELECT
				COUNT(*) AS total,
				SUM(CASE WHEN status = 'optimized' THEN 1 ELSE 0 END) AS total_optimized,
				SUM(original_size) AS total_original_size,
				SUM(optimized_size) AS total_optimized_size,
				SUM(savings_bytes) AS total_savings_bytes,
				AVG(savings_percent) AS avg_savings_percent,
				SUM(api_compressions_used) AS total_api_calls
			FROM " . esc_sql( $this->log_table )
		);
		wp_cache_set( $cache_key, $result, 'sio_db', 60 );
		return $result;
	}

	/**
	 * Delete log entry by attachment ID.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return bool
	 */
	public function delete_log( $attachment_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (bool) $wpdb->delete(
			$this->log_table,
			array( 'attachment_id' => absint( $attachment_id ) ),
			array( '%d' )
		);
	}
}
