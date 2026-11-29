<?php
namespace TLDers\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Fixed-window, per-IP rate limiter backed by transients (uses the object cache when present).
 */
final class RateLimiter {

	public static function allow( string $bucket, int $limit, int $window ): bool {
		if ( $limit <= 0 ) {
			return true;
		}
		$key   = 'tlders_rl_' . md5( $bucket . '|' . self::client_id() . '|' . floor( time() / $window ) );
		$count = (int) get_transient( $key );
		if ( $count >= $limit ) {
			return false;
		}
		set_transient( $key, $count + 1, $window );
		return true;
	}

	/** Hashed client IP. Only REMOTE_ADDR is trusted; filter it if you sit behind a known proxy. */
	public static function client_id(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip = (string) apply_filters( 'tlders_client_ip', $ip );
		return hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) );
	}
}
