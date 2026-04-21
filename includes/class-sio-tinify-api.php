<?php
/**
 * Tinify API Integration.
 *
 * Handles all communication with the TinyPNG/TinyJPG Tinify API.
 * Docs: https://tinypng.com/developers/reference
 *
 * @package SmartImageOptimizer
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SIO_Tinify_API
 */
class SIO_Tinify_API {

	/**
	 * API endpoint for shrinking (compression).
	 */
	const API_SHRINK_URL = 'https://api.tinify.com/shrink';

	/**
	 * API endpoint base.
	 */
	const API_BASE_URL = 'https://api.tinify.com';

	/**
	 * API key option name.
	 */
	const OPTION_API_KEY = 'sio_tinify_api_key';

	/**
	 * Cached API key.
	 *
	 * @var string
	 */
	private $api_key = '';

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->api_key = $this->get_api_key();
	}

	/**
	 * Get the stored API key (decrypted).
	 *
	 * @return string
	 */
	public function get_api_key() {
		$key = get_option( self::OPTION_API_KEY, '' );
		return sanitize_text_field( $key );
	}

	/**
	 * Store API key securely.
	 *
	 * @param string $api_key The API key to store.
	 * @return bool
	 */
	public function save_api_key( $api_key ) {
		$sanitized = sanitize_text_field( trim( $api_key ) );
		if ( empty( $sanitized ) ) {
			return false;
		}
		return update_option( self::OPTION_API_KEY, $sanitized, false );
	}

	/**
	 * Build Basic Auth header value.
	 *
	 * Tinify uses HTTP Basic Auth: user = "api", password = <api_key>.
	 *
	 * @param string $api_key Optional override key.
	 * @return string
	 */
	private function get_auth_header( $api_key = '' ) {
		$key = ! empty( $api_key ) ? $api_key : $this->api_key;
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		return 'Basic ' . base64_encode( 'api:' . $key );
	}

	/**
	 * Validate an API key by making a test request.
	 *
	 * @param string $api_key The key to validate.
	 * @return array { valid: bool, message: string, compressions_this_month: int }
	 */
	public function validate_api_key( $api_key ) {
		// Send a minimal 1x1 pixel PNG to test the key.
		$test_image = $this->get_test_image_data();

		$response = wp_remote_post(
			self::API_SHRINK_URL,
			array(
				'headers' => array(
					'Authorization' => $this->get_auth_header( $api_key ),
					'Content-Type'  => 'image/png',
				),
				'body'    => $test_image,
				'timeout' => 15,
				'sslverify' => true,
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'valid'   => false,
				'message' => $response->get_error_message(),
			);
		}

		$code    = wp_remote_retrieve_response_code( $response );
		$headers = wp_remote_retrieve_headers( $response );

		// 201 = created (compressed OK) or 400 = input error (but key is valid).
		if ( in_array( $code, array( 201, 400 ), true ) ) {
			$compressions = isset( $headers['compression-count'] ) ? (int) $headers['compression-count'] : 0;
			return array(
				'valid'                    => true,
				'message'                  => __( 'API key is valid.', 'smart-image-optimizer' ),
				'compressions_this_month'  => $compressions,
			);
		}

		if ( 401 === $code ) {
			return array(
				'valid'   => false,
				'message' => __( 'Invalid API key. Please check your Tinify API key.', 'smart-image-optimizer' ),
			);
		}

		if ( 429 === $code ) {
			return array(
				'valid'   => true,
				'message' => __( 'API key valid but monthly compression limit reached (500 free/month).', 'smart-image-optimizer' ),
				'compressions_this_month' => 500,
			);
		}

		$body  = wp_remote_retrieve_body( $response );
		$error = json_decode( $body, true );
		return array(
			'valid'   => false,
			'message' => isset( $error['message'] ) ? sanitize_text_field( $error['message'] ) : __( 'Unknown error.', 'smart-image-optimizer' ),
		);
	}

	/**
	 * Compress an image file via Tinify API.
	 *
	 * Uploads the file, receives the compressed version URL,
	 * then downloads the optimized binary.
	 *
	 * @param string $file_path Absolute path to the image file.
	 * @return array {
	 *   success: bool,
	 *   data: array { output_url, output_size, input_size, ratio },
	 *   error: string,
	 *   http_code: int,
	 * }
	 */
	public function compress_image( $file_path ) {
		if ( empty( $this->api_key ) ) {
			return array(
				'success' => false,
				'error'   => __( 'No API key configured.', 'smart-image-optimizer' ),
			);
		}

		if ( ! file_exists( $file_path ) || ! is_readable( $file_path ) ) {
			return array(
				'success' => false,
				'error'   => __( 'Image file not found or not readable.', 'smart-image-optimizer' ),
			);
		}

		// Validate file type.
		$mime = wp_check_filetype( $file_path );
		if ( ! in_array( $mime['type'], array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
			return array(
				'success' => false,
				'error'   => __( 'Unsupported image type. Only JPEG, PNG, and WebP are supported.', 'smart-image-optimizer' ),
			);
		}

		// Read file contents.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$image_data = file_get_contents( $file_path );
		if ( false === $image_data ) {
			return array(
				'success' => false,
				'error'   => __( 'Could not read image file.', 'smart-image-optimizer' ),
			);
		}

		// Step 1: Upload to Tinify (POST binary).
		$upload_response = wp_remote_post(
			self::API_SHRINK_URL,
			array(
				'headers'   => array(
					'Authorization' => $this->get_auth_header(),
					'Content-Type'  => $mime['type'],
				),
				'body'      => $image_data,
				'timeout'   => 60,
				'sslverify' => true,
			)
		);

		if ( is_wp_error( $upload_response ) ) {
			return array(
				'success' => false,
				'error'   => $upload_response->get_error_message(),
			);
		}

		$code = wp_remote_retrieve_response_code( $upload_response );
		$body = wp_remote_retrieve_body( $upload_response );
		$api_response_headers = wp_remote_retrieve_headers( $upload_response );

		// Handle error responses.
		if ( 201 !== $code ) {
			return $this->handle_api_error( $code, $body );
		}

		$result = json_decode( $body, true );
		if ( JSON_ERROR_NONE !== json_last_error() || ! isset( $result['output']['url'] ) ) {
			return array(
				'success' => false,
				'error'   => __( 'Invalid response from Tinify API.', 'smart-image-optimizer' ),
			);
		}

		// Step 2: Download the optimized image.
		$output_url    = esc_url_raw( $result['output']['url'] );
		$download      = $this->download_optimized_image( $output_url );

		if ( ! $download['success'] ) {
			return $download;
		}

		$compressions_used = isset( $api_response_headers['compression-count'] )
			? (int) $api_response_headers['compression-count']
			: 0;

		return array(
			'success'              => true,
			'output_data'          => $download['data'],
			'input_size'           => (int) $result['input']['size'],
			'output_size'          => (int) $result['output']['size'],
			'ratio'                => isset( $result['output']['ratio'] ) ? (float) $result['output']['ratio'] : 1.0,
			'output_url'           => $output_url,
			'compressions_used'    => $compressions_used,
			'api_calls_made'       => 1,                  // plain compress = 1 call
			'output_type'          => $result['output']['type'] ?? $mime['type'],
		);
	}

	/**
	 * Compress an image AND convert to WebP via Tinify API.
	 *
	 * This makes TWO API calls (shrink + convert), which Tinify counts as
	 * TWO compressions against your monthly quota. The returned
	 * `compressions_used` value reflects the count after the second call,
	 * and `api_calls_made` is explicitly set to 2 so callers can track
	 * the correct number of uses.
	 *
	 * Tinify flow:
	 *   1. POST binary  → api.tinify.com/shrink        (1 compression used)
	 *   2. POST JSON    → {output_url}?convert=webp    (1 more compression used)
	 *
	 * @param string $file_path Absolute path to the image.
	 * @return array {
	 *   success: bool,
	 *   output_data: string,
	 *   input_size: int,
	 *   output_size: int,
	 *   output_type: string,
	 *   compressions_used: int   -- live count from Tinify response header after step 2
	 *   api_calls_made: int      -- always 2 for WebP conversion
	 * }
	 */
	public function convert_to_webp( $file_path ) {
		if ( empty( $this->api_key ) ) {
			return array(
				'success' => false,
				'error'   => __( 'No API key configured.', 'smart-image-optimizer' ),
			);
		}

		if ( ! file_exists( $file_path ) || ! is_readable( $file_path ) ) {
			return array(
				'success' => false,
				'error'   => __( 'Image file not found.', 'smart-image-optimizer' ),
			);
		}

		$mime = wp_check_filetype( $file_path );
		if ( ! in_array( $mime['type'], array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
			return array(
				'success' => false,
				'error'   => __( 'Unsupported image type. Only JPEG, PNG, and WebP are supported.', 'smart-image-optimizer' ),
			);
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$image_data = file_get_contents( $file_path );
		if ( false === $image_data ) {
			return array(
				'success' => false,
				'error'   => __( 'Could not read image file.', 'smart-image-optimizer' ),
			);
		}

		// ── Step 1: Shrink (compression #1) ──────────────────────────────────
		$shrink_response = wp_remote_post(
			self::API_SHRINK_URL,
			array(
				'headers'   => array(
					'Authorization' => $this->get_auth_header(),
					'Content-Type'  => $mime['type'],
				),
				'body'      => $image_data,
				'timeout'   => 60,
				'sslverify' => true,
			)
		);

		if ( is_wp_error( $shrink_response ) ) {
			return array(
				'success' => false,
				'error'   => $shrink_response->get_error_message(),
			);
		}

		$shrink_code = wp_remote_retrieve_response_code( $shrink_response );
		if ( 201 !== $shrink_code ) {
			return $this->handle_api_error( $shrink_code, wp_remote_retrieve_body( $shrink_response ) );
		}

		$shrink_data = json_decode( wp_remote_retrieve_body( $shrink_response ), true );
		$output_url  = $shrink_data['output']['url'] ?? '';

		if ( empty( $output_url ) ) {
			return array(
				'success' => false,
				'error'   => __( 'No output URL returned from Tinify shrink step.', 'smart-image-optimizer' ),
			);
		}

		// ── Step 2: Convert to WebP (compression #2) ─────────────────────────
		$convert_response = wp_remote_request(
			esc_url_raw( $output_url ),
			array(
				'method'    => 'POST',
				'headers'   => array(
					'Authorization' => $this->get_auth_header(),
					'Content-Type'  => 'application/json',
				),
				'body'      => wp_json_encode( array( 'convert' => array( 'type' => 'image/webp' ) ) ),
				'timeout'   => 30,
				'sslverify' => true,
			)
		);

		if ( is_wp_error( $convert_response ) ) {
			return array(
				'success' => false,
				'error'   => $convert_response->get_error_message(),
			);
		}

		$convert_code    = wp_remote_retrieve_response_code( $convert_response );
		$convert_headers = wp_remote_retrieve_headers( $convert_response );
		$convert_body    = wp_remote_retrieve_body( $convert_response );

		if ( 200 !== $convert_code ) {
			return $this->handle_api_error( $convert_code, $convert_body );
		}

		// The compression-count header after step 2 reflects the REAL current
		// total (shrink + convert both counted). This is the authoritative value.
		$compressions_used = isset( $convert_headers['compression-count'] )
			? (int) $convert_headers['compression-count']
			: 0;

		return array(
			'success'          => true,
			'output_data'      => $convert_body,
			'input_size'       => (int) ( $shrink_data['input']['size'] ?? 0 ),
			'output_size'      => strlen( $convert_body ),
			'output_type'      => 'image/webp',
			'compressions_used' => $compressions_used, // live count from Tinify (already includes both calls)
			'api_calls_made'   => 2,                   // explicit: shrink + convert = 2
		);
	}

	/**
	 * Download optimized image from Tinify output URL.
	 *
	 * @param string $url The Tinify output URL.
	 * @return array
	 */
	private function download_optimized_image( $url ) {
		$response = wp_remote_get(
			$url,
			array(
				'headers'   => array(
					'Authorization' => $this->get_auth_header(),
				),
				'timeout'   => 30,
				'sslverify' => true,
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'success' => false,
				'error'   => $response->get_error_message(),
			);
		}

		$code = wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			return array(
				'success' => false,
				'error'   => sprintf(
					/* translators: %d: HTTP status code */
					__( 'Failed to download optimized image. HTTP %d.', 'smart-image-optimizer' ),
					$code
				),
			);
		}

		return array(
			'success' => true,
			'data'    => wp_remote_retrieve_body( $response ),
		);
	}

	/**
	 * Map API HTTP error codes to user-friendly messages.
	 *
	 * @param int    $code HTTP status code.
	 * @param string $body Response body.
	 * @return array
	 */
	private function handle_api_error( $code, $body ) {
		$error_data = json_decode( $body, true );
		$api_message = isset( $error_data['message'] ) ? sanitize_text_field( $error_data['message'] ) : '';

		switch ( $code ) {
			case 401:
				$message = __( 'Unauthorized: Invalid API key.', 'smart-image-optimizer' );
				break;
			case 415:
				$message = __( 'Unsupported media type. Only JPEG, PNG, and WebP are supported.', 'smart-image-optimizer' );
				break;
			case 429:
				$message = __( 'Monthly compression limit reached. Upgrade your Tinify plan or wait until next month.', 'smart-image-optimizer' );
				break;
			case 503:
				$message = __( 'Tinify service temporarily unavailable. Please try again later.', 'smart-image-optimizer' );
				break;
			default:
				$message = $api_message ?: sprintf(
					/* translators: %d: HTTP status code */
					__( 'API error with HTTP status %d.', 'smart-image-optimizer' ),
					$code
				);
		}

		return array(
			'success'   => false,
			'error'     => $message,
			'http_code' => $code,
		);
	}

	/**
	 * Get a minimal 1×1 transparent PNG for API key testing.
	 *
	 * @return string Binary PNG data.
	 */
	private function get_test_image_data() {
		// Minimal valid 1x1 transparent PNG (base64 encoded).
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		return base64_decode(
			'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
		);
	}

	/**
	 * Check if API key is configured.
	 *
	 * @return bool
	 */
	public function has_api_key() {
		return ! empty( $this->api_key );
	}

	/**
	 * Get compressions used this month (from last API response header).
	 *
	 * @return int
	 */
	public function get_compressions_count() {
		return (int) get_option( 'sio_compressions_this_month', 0 );
	}
}
