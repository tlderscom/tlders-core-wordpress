<?php
/**
 * Plugin Name:       TLDers Core
 * Plugin URI:        https://tlders.com/
 * Description:       Shared framework for all TLDers plugins: admin menu, settings, typed fields, deals engine, the TLDers Pro feature gate, HTTP caching, domain helpers and rate limiting.
 * Version:           0.3.2
 * Requires at least: 6.5
 * Requires PHP:      8.0
 * Author:            TLDers
 * License:           GPL-2.0-or-later
 * Text Domain:       tlders-core
 */

defined( 'ABSPATH' ) || exit;

define( 'TLDERS_CORE_VERSION', '0.3.2' );
define( 'TLDERS_CORE_FILE', __FILE__ );
define( 'TLDERS_CORE_DIR', plugin_dir_path( __FILE__ ) );

spl_autoload_register(
	static function ( string $class ): void {
		$prefix = 'TLDers\\Core\\';
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}
		$relative = str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) );
		$file     = TLDERS_CORE_DIR . 'src/' . $relative . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

TLDers\Core\Plugin::instance()->boot();

/**
 * Fired after the core is loaded. Child plugins hook here to register themselves.
 */
add_action(
	'plugins_loaded',
	static function (): void {
		do_action( 'tlders_core_loaded', TLDers\Core\Plugin::instance() );
	},
	5
);

/**
 * Is TLDers Pro installed and licensed on this site? For a specific feature use
 * TLDers\Core\Features::can_use( 'feature-id' ) instead.
 */
function tlders_is_pro_active(): bool {
	return TLDers\Core\Features::pro_active();
}
