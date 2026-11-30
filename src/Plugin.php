<?php
namespace TLDers\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Core singleton: owns the top-level "TLDers" admin menu, shared assets and the module registry.
 */
final class Plugin {

	public const MENU_SLUG      = 'tlders';
	public const REST_NAMESPACE = 'tlders/v1';

	private static ?Plugin $instance = null;

	/** @var Module[] */
	private array $modules = array();

	public static function instance(): self {
		return self::$instance ??= new self();
	}

	public function boot(): void {
		add_action( 'init', array( $this, 'register_assets' ) );
		add_action( 'admin_menu', array( $this, 'admin_menu' ), 5 );
		( new Upgrade() )->boot();
	}

	public function register_module( Module $module ): void {
		$this->modules[ $module->slug() ] = $module;
	}

	/** @return Module[] */
	public function modules(): array {
		return $this->modules;
	}

	public function module( string $slug ): ?Module {
		return $this->modules[ $slug ] ?? null;
	}

	public function register_assets(): void {
		$base = plugins_url( 'assets/', TLDERS_CORE_FILE );
		wp_register_style( 'tlders-core', $base . 'css/tlders.css', array(), TLDERS_CORE_VERSION );
		wp_register_script( 'tlders-core', $base . 'js/tlders.js', array(), TLDERS_CORE_VERSION, true );
		wp_register_script( 'tlders-deals', $base . 'js/tlders-deals.js', array(), TLDERS_CORE_VERSION, true );
		wp_add_inline_script(
			'tlders-core',
			'window.TLDersConfig = ' . wp_json_encode(
				array(
					// No nonce on purpose: tool endpoints are public and a cached page would carry a stale nonce.
					'restUrl' => esc_url_raw( rest_url( self::REST_NAMESPACE . '/' ) ),
					'i18n'    => array(
						'loading' => __( 'Checking…', 'tlders-core' ),
						'error'   => __( 'Something went wrong. Please try again.', 'tlders-core' ),
						'none'    => __( 'No records found.', 'tlders-core' ),
					),
				)
			) . ';',
			'before'
		);
	}

	public function admin_menu(): void {
		add_menu_page(
			__( 'TLDers', 'tlders-core' ),
			__( 'TLDers', 'tlders-core' ),
			'manage_options',
			self::MENU_SLUG,
			array( $this, 'render_dashboard' ),
			'dashicons-admin-site-alt3',
			58
		);
		add_submenu_page( self::MENU_SLUG, __( 'TLDers Dashboard', 'tlders-core' ), __( 'Dashboard', 'tlders-core' ), 'manage_options', self::MENU_SLUG, array( $this, 'render_dashboard' ) );
	}

	public function render_dashboard(): void {
		echo '<div class="wrap"><h1>' . esc_html__( 'TLDers', 'tlders-core' ) . '</h1>';
		echo '<p>' . esc_html__( 'Active TLDers plugins on this site:', 'tlders-core' ) . '</p>';

		if ( ! $this->modules ) {
			echo '<p><em>' . esc_html__( 'No TLDers plugins are active yet.', 'tlders-core' ) . '</em></p>';
			Upgrade::render_data_setting();
			echo '</div>';
			return;
		}

		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Plugin', 'tlders-core' ) . '</th><th>' . esc_html__( 'Version', 'tlders-core' ) . '</th><th>' . esc_html__( 'Description', 'tlders-core' ) . '</th><th>' . esc_html__( 'Shortcodes', 'tlders-core' ) . '</th></tr></thead><tbody>';
		foreach ( $this->modules as $module ) {
			$link = $module->settings_fields() ? admin_url( 'admin.php?page=' . $module->page_slug() ) : '';
			echo '<tr><td>' . ( $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $module->name() ) . '</a>' : esc_html( $module->name() ) ) . '</td>';
			echo '<td>' . esc_html( $module->version() ) . '</td>';
			echo '<td>' . esc_html( $module->description() ) . '</td>';
			echo '<td>' . wp_kses( implode( ' ', array_map( static fn( $s ) => '<code>[' . esc_html( $s ) . ']</code>', $module->shortcodes() ) ), array( 'code' => array() ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
		Upgrade::render_data_setting();
		echo '</div>';
	}
}
