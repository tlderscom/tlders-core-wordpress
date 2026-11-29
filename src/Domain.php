<?php
namespace TLDers\Core;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Domain-name helpers: normalisation, IDN, validation and safe resolution.
 */
final class Domain {

	/**
	 * Turn user input ("https://Www.Exämple.com/path") into an ASCII hostname ("www.xn--exmple-cua.com").
	 *
	 * @return string|WP_Error
	 */
	public static function normalize( string $input, bool $strip_www = false ) {
		$host = strtolower( trim( $input ) );

		if ( str_contains( $host, '://' ) ) {
			$host = (string) wp_parse_url( $host, PHP_URL_HOST );
		}
		$host = preg_replace( '~[/?#].*$~', '', $host );   // Path, query, fragment.
		$host = preg_replace( '~^[^@]*@~', '', $host );     // Userinfo.
		$host = preg_replace( '~:\d+$~', '', $host );       // Port.
		$host = rtrim( $host, '.' );

		if ( $strip_www && str_starts_with( $host, 'www.' ) ) {
			$host = substr( $host, 4 );
		}

		if ( preg_match( '/[^\x20-\x7e]/', $host ) && function_exists( 'idn_to_ascii' ) ) {
			$ascii = idn_to_ascii( $host, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46 );
			$host  = false === $ascii ? $host : $ascii;
		}

		if ( ! self::is_valid( $host ) ) {
			return new WP_Error( 'tlders_invalid_domain', __( 'Please enter a valid domain name, e.g. example.com.', 'tlders-core' ), array( 'status' => 400 ) );
		}
		return $host;
	}

	public static function is_valid( string $host ): bool {
		if ( '' === $host || strlen( $host ) > 253 ) {
			return false;
		}
		$labels = explode( '.', $host );
		if ( count( $labels ) < 2 ) {
			return false;
		}
		foreach ( $labels as $label ) {
			if ( ! preg_match( '/^(?!-)[a-z0-9-]{1,63}(?<!-)$/', $label ) ) {
				return false;
			}
		}
		return (bool) preg_match( '/^([a-z]{2,63}|xn--[a-z0-9-]{1,59})$/', end( $labels ) );
	}

	public static function tld( string $host ): string {
		$parts = explode( '.', $host );
		return (string) end( $parts );
	}

	/** Unicode form for display, when intl is available. */
	public static function to_unicode( string $host ): string {
		if ( str_contains( $host, 'xn--' ) && function_exists( 'idn_to_utf8' ) ) {
			$u = idn_to_utf8( $host, IDNA_NONTRANSITIONAL_TO_UNICODE, INTL_IDNA_VARIANT_UTS46 );
			return false === $u ? $host : $u;
		}
		return $host;
	}

	public static function is_public_ip( string $ip ): bool {
		return false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
	}

	/**
	 * Resolve a host and refuse it if ANY address is private/reserved (SSRF guard).
	 * Callers should connect to a returned IP, not re-resolve the name.
	 *
	 * @return string[]|WP_Error
	 */
	public static function resolve_public( string $host ) {
		$ips = array();
		foreach ( (array) @dns_get_record( $host, DNS_A | DNS_AAAA ) as $rr ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			if ( isset( $rr['ip'] ) ) {
				$ips[] = $rr['ip'];
			} elseif ( isset( $rr['ipv6'] ) ) {
				$ips[] = $rr['ipv6'];
			}
		}
		if ( ! $ips ) {
			$ips = (array) gethostbynamel( $host );
		}
		$ips = array_values( array_unique( array_filter( $ips ) ) );

		if ( ! $ips ) {
			return new WP_Error( 'tlders_no_dns', __( 'This domain does not resolve to an IP address.', 'tlders-core' ), array( 'status' => 422 ) );
		}
		foreach ( $ips as $ip ) {
			if ( ! self::is_public_ip( $ip ) ) {
				return new WP_Error( 'tlders_private_ip', __( 'This domain points to a private or reserved address and cannot be checked.', 'tlders-core' ), array( 'status' => 422 ) );
			}
		}
		return $ips;
	}
}
