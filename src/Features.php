<?php
namespace TLDers\Core;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * The one gate for every TLDers Pro feature.
 *
 * Free plugins only *declare* their Pro features (for badges and the Free vs Pro page) and ask
 * Features::can_use() before doing anything Pro. They contain no Pro code. The TLDers Pro plugin
 * registers itself as the provider and decides, from its license state, which features are granted.
 *
 * Without TLDers Pro every check returns false, and the free plugins keep working as before.
 */
final class Features {

	/** @var array<string, array{plugin:string, label:string, description:string}> */
	private static array $features = array();

	private static ?ProProvider $provider = null;

	/** @var array<string, callable> Declarations not read yet, by plugin. */
	private static array $pending = array();

	/**
	 * Declare Pro features for a plugin.
	 *
	 * @param string         $plugin   Module slug, e.g. "links".
	 * @param array|callable $features id => [ 'label' => …, 'description' => … ]. Ids are global, e.g. "links.geo".
	 *                                 A callable returning that array is read on first use, so plugins
	 *                                 can declare early without loading translations before init.
	 */
	public static function declare( string $plugin, $features ): void {
		if ( is_callable( $features ) ) {
			self::$pending[ $plugin ] = $features;
			return;
		}
		foreach ( (array) $features as $id => $f ) {
			self::$features[ (string) $id ] = array(
				'plugin'      => $plugin,
				'label'       => (string) ( $f['label'] ?? $id ),
				'description' => (string) ( $f['description'] ?? '' ),
			);
		}
	}

	/** Read pending declarations. */
	private static function resolve(): void {
		while ( self::$pending ) {
			$plugin = (string) array_key_first( self::$pending );
			$cb     = self::$pending[ $plugin ];
			unset( self::$pending[ $plugin ] );
			self::declare( $plugin, (array) call_user_func( $cb ) );
		}
	}

	/** @return array<string, array{plugin:string, label:string, description:string}> */
	public static function all( string $plugin = '' ): array {
		self::resolve();
		return '' === $plugin ? self::$features : array_filter( self::$features, static fn( $f ) => $f['plugin'] === $plugin );
	}

	/** Called once by TLDers Pro. A second provider is ignored, so nothing can silently replace it. */
	public static function set_provider( ProProvider $provider ): bool {
		if ( null !== self::$provider ) {
			return false;
		}
		self::$provider = $provider;
		return true;
	}

	public static function provider(): ?ProProvider {
		return self::$provider;
	}

	/** TLDers Pro is installed (licensed or not). */
	public static function pro_installed(): bool {
		return null !== self::$provider;
	}

	/** TLDers Pro is installed and its license entitles this site to Pro features. */
	public static function pro_active(): bool {
		return null !== self::$provider && self::$provider->entitled();
	}

	/**
	 * Can this site use a Pro feature? Server-side check: use it in admin screens, REST and AJAX
	 * callbacks, form handlers and cron jobs alike, never only to hide a button.
	 */
	public static function can_use( string $feature ): bool {
		// Before init, declarations are not read yet (their labels need translations); the provider
		// only grants features of Pro modules whose free plugin is active, so it decides alone.
		if ( did_action( 'init' ) || ! self::$pending ) {
			self::resolve();
			$known = isset( self::$features[ $feature ] );
		} else {
			$known = isset( self::$features[ $feature ] ) || null !== self::$provider;
		}
		$ok = $known && null !== self::$provider && self::$provider->grants( $feature );
		// The filter can only take a feature away (e.g. per role), never grant one.
		return $ok && (bool) apply_filters( 'tlders_can_use_feature', true, $feature );
	}

	/** Standard refusal for REST and AJAX handlers. */
	public static function denied( string $feature ): WP_Error {
		self::resolve();
		$label = self::$features[ $feature ]['label'] ?? $feature;
		/* translators: %s feature name */
		return new WP_Error( 'tlders_pro_required', sprintf( __( '%s is a TLDers Pro feature.', 'tlders-core' ), $label ), array( 'status' => 403, 'feature' => $feature ) );
	}

	/** Stop a form handler or admin action when the feature isn't available. */
	public static function require( string $feature ): void {
		if ( ! self::can_use( $feature ) ) {
			wp_die( esc_html( self::denied( $feature )->get_error_message() ), esc_html__( 'TLDers Pro', 'tlders-core' ), array( 'response' => 403, 'back_link' => true ) );
		}
	}

	/* ------------------------------------------------------------------ Upgrade UI */

	/** Where "Upgrade to Pro" links go. Define TLDERS_PRO_URL in wp-config.php or use the filter to change it. */
	public static function upgrade_url( string $from = '' ): string {
		$url = defined( 'TLDERS_PRO_URL' ) ? (string) TLDERS_PRO_URL : 'https://www.tlders.com/products/tlders-pro';
		$url = $from ? add_query_arg( array( 'utm_source' => 'plugin', 'utm_medium' => 'upgrade', 'utm_campaign' => sanitize_key( $from ) ), $url ) : $url;
		return esc_url_raw( (string) apply_filters( 'tlders_pro_upgrade_url', $url, $from ) );
	}

	/** Small "Pro" label for headings and option labels. */
	public static function badge(): string {
		return '<span class="tlders-pro-badge" title="' . esc_attr__( 'TLDers Pro feature', 'tlders-core' ) . '">' . esc_html__( 'Pro', 'tlders-core' ) . '</span>';
	}

	/**
	 * Admin box for a Pro feature that isn't available: what it does and how to get it.
	 * Shows "Activate license" instead of "Upgrade" when TLDers Pro is installed but not licensed.
	 */
	public static function locked( string $feature, string $preview_html = '' ): string {
		self::resolve();
		$f = self::$features[ $feature ] ?? array( 'label' => $feature, 'description' => '' );
		if ( self::pro_installed() ) {
			$button = '<a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=tlders-pro-license' ) ) . '">' . esc_html__( 'Activate license', 'tlders-core' ) . '</a>';
		} else {
			$button = '<a class="button button-primary" href="' . esc_url( self::upgrade_url( $feature ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Upgrade to Pro', 'tlders-core' ) . '</a> <a class="button" href="' . esc_url( admin_url( 'admin.php?page=tlders-free-vs-pro' ) ) . '">' . esc_html__( 'View Pro features', 'tlders-core' ) . '</a>';
		}
		return '<div class="tlders-locked"><h3>' . esc_html( $f['label'] ) . ' ' . self::badge() . '</h3>'
			. ( $f['description'] ? '<p>' . esc_html( $f['description'] ) . '</p>' : '' )
			. ( $preview_html ? '<div class="tlders-locked__preview" aria-hidden="true">' . wp_kses_post( $preview_html ) . '</div>' : '' )
			. '<p>' . $button . '</p></div>';
	}
}
