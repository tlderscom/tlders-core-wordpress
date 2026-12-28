<?php
namespace TLDers\Core;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Cached outbound HTTP helpers. Uses wp_safe_remote_get so private/local hosts are refused.
 */
final class Http {

	/**
	 * @param string[] $keep Top-level keys the caller uses; everything else is dropped. Empty keeps all.
	 * @return array|WP_Error Decoded and sanitized JSON. A 404 becomes WP_Error code "tlders_http_404".
	 */
	public static function get_json( string $url, int $ttl = HOUR_IN_SECONDS, array $headers = array(), array $keep = array() ) {
		$headers = array_merge( array( 'Accept' => 'application/json' ), $headers );
		$key     = 'tlders_http_' . md5( $url . wp_json_encode( $headers ) );

		if ( $ttl > 0 ) {
			$cached = get_transient( $key );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'     => 10,
				'redirection' => 3,
				'headers'     => $headers,
				'user-agent'  => 'TLDers/' . TLDERS_CORE_VERSION . ' (WordPress)',
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error( 'tlders_http_' . $code, sprintf( /* translators: %d HTTP status */ __( 'Upstream service returned HTTP %d.', 'tlders-core' ), $code ), array( 'status' => 404 === $code ? 404 : 502 ) );
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'tlders_bad_json', __( 'Upstream service returned an invalid response.', 'tlders-core' ), array( 'status' => 502 ) );
		}

		if ( $keep ) {
			$data = array_intersect_key( $data, array_flip( $keep ) );
		}
		$data = self::sanitize( $data ); // Before it is cached or used.

		if ( $ttl > 0 ) {
			set_transient( $key, $data, $ttl );
		}
		return $data;
	}

	/**
	 * Sanitizes data received from a remote server, key by key and by type: URLs with esc_url_raw(),
	 * other text with sanitize_text_field(). Numbers and booleans are kept, anything else becomes null.
	 *
	 * @param mixed $value
	 * @return mixed
	 */
	public static function sanitize( $value ) {
		if ( is_array( $value ) ) {
			$clean = array();
			foreach ( $value as $key => $item ) {
				$clean[ is_int( $key ) ? $key : sanitize_text_field( $key ) ] = self::sanitize( $item );
			}
			return $clean;
		}
		if ( is_int( $value ) || is_float( $value ) || is_bool( $value ) ) {
			return $value;
		}
		if ( ! is_string( $value ) ) {
			return null;
		}
		return preg_match( '#^https?://\S+$#i', $value ) ? esc_url_raw( $value, array( 'http', 'https' ) ) : sanitize_text_field( $value );
	}
}
