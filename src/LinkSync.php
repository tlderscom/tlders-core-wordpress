<?php
namespace TLDers\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Gives any post (deal, banner, listing…) a tracked TLDers Affiliate Link Manager link.
 * Does nothing when the Link Manager plugin is not active.
 */
final class LinkSync {

	public const LINK_CPT = 'tlders_link';

	public static function available(): bool {
		return null !== Plugin::instance()->module( 'links' ) && post_type_exists( self::LINK_CPT );
	}

	/**
	 * Create or update the tracked link for $owner_id and store its ID in $meta_key.
	 * An empty $url keeps an existing link (and its click history) untouched.
	 */
	public static function ensure( int $owner_id, string $meta_key, string $title, string $slug, string $url ): int {
		if ( ! self::available() ) {
			return 0;
		}
		$link_id = (int) get_post_meta( $owner_id, $meta_key, true );
		$link    = $link_id ? get_post( $link_id ) : null;
		if ( $link && self::LINK_CPT !== $link->post_type ) {
			$link = null;
		}
		if ( '' === $url ) {
			return $link ? $link->ID : 0;
		}

		if ( ! $link ) {
			$links   = Plugin::instance()->module( 'links' );
			$link_id = wp_insert_post(
				array(
					'post_type'   => self::LINK_CPT,
					'post_status' => 'publish',
					'post_title'  => $title,
					'post_name'   => wp_unique_post_slug( sanitize_title( $slug ?: $title ), 0, 'publish', self::LINK_CPT, 0 ),
				),
				true
			);
			if ( is_wp_error( $link_id ) ) {
				return 0;
			}
			foreach ( array( 'nofollow', 'sponsored', 'newtab' ) as $flag ) {
				update_post_meta( $link_id, '_tlders_' . $flag, $links->setting( $flag ) ? 1 : 0 );
			}
			update_post_meta( $owner_id, $meta_key, $link_id );
			$link = get_post( $link_id );
		}

		if ( get_post_meta( $link->ID, '_tlders_url', true ) !== $url ) {
			update_post_meta( $link->ID, '_tlders_url', $url );
		}
		return $link->ID;
	}

	/** The /go/ URL for the stored link, or '' if there is none. */
	public static function url( int $owner_id, string $meta_key ): string {
		$links   = Plugin::instance()->module( 'links' );
		$link_id = (int) get_post_meta( $owner_id, $meta_key, true );
		if ( ! $links || ! $link_id || ! method_exists( $links, 'short_url' ) ) {
			return '';
		}
		$link = get_post( $link_id );
		return $link && 'publish' === $link->post_status ? $links->short_url( $link ) : '';
	}

	public static function clicks( int $owner_id, string $meta_key ): ?int {
		$link_id = (int) get_post_meta( $owner_id, $meta_key, true );
		return $link_id ? (int) get_post_meta( $link_id, '_tlders_clicks', true ) : null;
	}
}
