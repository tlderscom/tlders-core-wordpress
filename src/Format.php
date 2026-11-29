<?php
namespace TLDers\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Shared display formatting.
 */
final class Format {

	public static function price( $amount, string $currency = 'USD', string $period = '' ): string {
		if ( '' === $amount || null === $amount ) {
			return '';
		}
		$symbols = apply_filters( 'tlders_currency_symbols', array( 'USD' => '$', 'EUR' => '€', 'GBP' => '£', 'INR' => '₹', 'JPY' => '¥', 'CAD' => 'CA$', 'AUD' => 'A$', 'BRL' => 'R$' ) );
		$code    = strtoupper( $currency ?: 'USD' );
		$amount  = (float) $amount;
		$decimals = ( 'JPY' === $code || ( floor( $amount ) === $amount && $amount >= 100 ) ) ? 0 : 2;
		$number  = number_format_i18n( $amount, $decimals );
		$price   = isset( $symbols[ $code ] ) ? $symbols[ $code ] . $number : $number . ' ' . $code;

		return match ( $period ) {
			/* translators: %s price */
			'mo'    => sprintf( __( '%s/mo', 'tlders-core' ), $price ),
			/* translators: %s price */
			'yr'    => sprintf( __( '%s/yr', 'tlders-core' ), $price ),
			default => $price,
		};
	}

	/** "in 3 days", "today", "2 days ago" for a Y-m-d date, in the site timezone. */
	public static function days_until( string $ymd ): ?int {
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $ymd ) ) {
			return null;
		}
		$today  = new \DateTimeImmutable( 'today', wp_timezone() );
		$target = new \DateTimeImmutable( $ymd, wp_timezone() );
		return (int) $today->diff( $target )->format( '%r%a' );
	}

	public static function date( string $ymd ): string {
		$ts = strtotime( $ymd );
		return $ts ? wp_date( get_option( 'date_format' ), $ts, new \DateTimeZone( 'UTC' ) ) : '';
	}

	public static function stars( $rating, float $max = 5 ): string {
		if ( '' === $rating || null === $rating ) {
			return '';
		}
		$value = max( 0, min( $max, (float) $rating ) );
		$full  = (int) round( $value );
		/* translators: 1: rating, 2: maximum */
		$label = sprintf( __( 'Rated %1$s out of %2$s', 'tlders-core' ), number_format_i18n( $value, 1 ), number_format_i18n( $max ) );
		return sprintf(
			'<span class="tlders-stars" role="img" aria-label="%s"><span aria-hidden="true">%s%s</span> <span class="tlders-stars__num" aria-hidden="true">%s</span></span>',
			esc_attr( $label ),
			str_repeat( '★', $full ),
			str_repeat( '☆', max( 0, (int) $max - $full ) ),
			esc_html( number_format_i18n( $value, 1 ) )
		);
	}
}
