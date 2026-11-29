<?php
namespace TLDers\Core;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Cached outbound HTTP helpers. Uses wp_safe_remote_get so private/local hosts are refused.
 */
final class Http {

	/**
	 * @return array|WP_Error Decoded JSON. A 404 becomes WP_Error code "tlders_http_404".
	 */
	public static function get_json( string $url, int $ttl = HOUR_IN_SECONDS, array $headers = array() ) {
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

		if ( $ttl > 0 ) {
			set_transient( $key, $data, $ttl );
		}
		return $data;
	}
}
