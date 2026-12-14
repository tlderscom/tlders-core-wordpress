<?php
namespace TLDers\Core;

use WP_Error;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * Base class every TLDers plugin extends.
 *
 * Gives each plugin: a settings page under the TLDers menu (from settings_fields()),
 * typed option access, rate-limited public REST routes and shared front-end assets.
 */
abstract class Module {

	protected string $file;

	public function __construct( string $file ) {
		$this->file = $file;
	}

	/** Short machine slug, e.g. "whois". */
	abstract public function slug(): string;

	abstract public function name(): string;

	abstract public function version(): string;

	public function description(): string {
		return '';
	}

	/** @return string[] Shortcode tags this module registers (shown on the dashboard). */
	public function shortcodes(): array {
		return array();
	}

	/**
	 * Settings schema: key => [ type, label, default, description?, options? ].
	 * Types: text, email, url, number, checkbox, select, textarea, html, multicheck.
	 */
	public function settings_fields(): array {
		return array();
	}

	/**
	 * What the free plugin does, one line each, for the Free vs Pro page.
	 *
	 * @return string[]
	 */
	public function free_features(): array {
		return array();
	}

	/**
	 * Pro features this plugin can gain from TLDers Pro: id => [ 'label' => …, 'description' => … ].
	 * Declared only; the code lives in TLDers Pro. Check them with Features::can_use( id ).
	 */
	public function pro_features(): array {
		return array();
	}

	public function boot(): void {
		Plugin::instance()->register_module( $this );
		Features::declare( $this->slug(), array( $this, 'pro_features' ) ); // Read on first use (after init), as the labels are translated.

		// settings_fields() uses translations, so only call it after init (WP 6.7+ warns otherwise).
		add_action( 'admin_menu', array( $this, 'add_settings_page' ), 20 );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'init', array( $this, 'init' ) );
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		$this->hooks();
	}

	/** Register extra hooks. */
	protected function hooks(): void {}

	public function init(): void {}

	public function register_routes(): void {}

	/* ---------------------------------------------------------------------
	 * Settings
	 * ------------------------------------------------------------------- */

	public function option_name(): string {
		return 'tlders_' . str_replace( '-', '_', $this->slug() );
	}

	public function page_slug(): string {
		return 'tlders-' . $this->slug();
	}

	public function get_settings(): array {
		$defaults = array();
		foreach ( $this->settings_fields() as $key => $field ) {
			$defaults[ $key ] = $field['default'] ?? '';
		}
		$saved = get_option( $this->option_name(), array() );
		return array_merge( $defaults, is_array( $saved ) ? $saved : array() );
	}

	/** @return mixed */
	public function setting( string $key ) {
		return $this->get_settings()[ $key ] ?? null;
	}

	public function add_settings_page(): void {
		if ( ! $this->settings_fields() ) {
			return;
		}
		add_submenu_page( Plugin::MENU_SLUG, $this->name(), $this->menu_title(), 'manage_options', $this->page_slug(), array( $this, 'render_settings_page' ) );
	}

	protected function menu_title(): string {
		return trim( str_replace( 'TLDers', '', $this->name() ) );
	}

	public function register_settings(): void {
		if ( ! $this->settings_fields() ) {
			return;
		}
		$group = $this->page_slug();
		register_setting( $group, $this->option_name(), array( 'sanitize_callback' => array( $this, 'sanitize_settings' ) ) );
		add_settings_section( 'main', '', '__return_null', $group );

		foreach ( $this->settings_fields() as $key => $field ) {
			add_settings_field(
				$key,
				esc_html( $field['label'] ),
				function () use ( $key, $field ) {
					$this->render_field( $key, $field );
				},
				$group,
				'main',
				array( 'label_for' => $this->option_name() . '_' . $key )
			);
		}
	}

	public function sanitize_settings( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$clean = array();

		foreach ( $this->settings_fields() as $key => $field ) {
			$value = $input[ $key ] ?? null;
			switch ( $field['type'] ) {
				case 'checkbox':
					$clean[ $key ] = ! empty( $value );
					break;
				case 'number':
					$clean[ $key ] = max( (int) ( $field['min'] ?? 0 ), (int) $value );
					break;
				case 'email':
					$clean[ $key ] = sanitize_email( (string) $value );
					break;
				case 'url':
					$clean[ $key ] = esc_url_raw( (string) $value );
					break;
				case 'select':
					$clean[ $key ] = array_key_exists( (string) $value, $field['options'] ) ? (string) $value : $field['default'];
					break;
				case 'multicheck':
					$clean[ $key ] = array_values( array_intersect( array_keys( $field['options'] ), array_map( 'strval', (array) $value ) ) );
					break;
				case 'textarea':
					$clean[ $key ] = sanitize_textarea_field( (string) $value );
					break;
				case 'html':
					$clean[ $key ] = wp_kses_post( (string) $value );
					break;
				default:
					$clean[ $key ] = sanitize_text_field( (string) $value );
			}
		}

		return $this->after_sanitize( $clean );
	}

	/** Hook for modules that need to react to saved settings. */
	protected function after_sanitize( array $clean ): array {
		return $clean;
	}

	protected function render_field( string $key, array $field ): void {
		$id    = $this->option_name() . '_' . $key;
		$name  = $this->option_name() . '[' . $key . ']';
		$value = $this->setting( $key );

		switch ( $field['type'] ) {
			case 'checkbox':
				printf( '<label><input type="checkbox" id="%s" name="%s" value="1" %s> %s</label>', esc_attr( $id ), esc_attr( $name ), checked( (bool) $value, true, false ), esc_html( $field['description'] ?? '' ) );
				return;
			case 'select':
				printf( '<select id="%s" name="%s">', esc_attr( $id ), esc_attr( $name ) );
				foreach ( $field['options'] as $opt => $label ) {
					printf( '<option value="%s" %s>%s</option>', esc_attr( $opt ), selected( (string) $value, (string) $opt, false ), esc_html( $label ) );
				}
				echo '</select>';
				break;
			case 'multicheck':
				foreach ( $field['options'] as $opt => $label ) {
					printf( '<label style="margin-right:1em"><input type="checkbox" name="%s[]" value="%s" %s> %s</label>', esc_attr( $name ), esc_attr( $opt ), checked( in_array( $opt, (array) $value, true ), true, false ), esc_html( $label ) );
				}
				break;
			case 'textarea':
			case 'html':
				printf( '<textarea id="%s" name="%s" rows="5" class="large-text">%s</textarea>', esc_attr( $id ), esc_attr( $name ), esc_textarea( (string) $value ) );
				break;
			default:
				$type = in_array( $field['type'], array( 'email', 'url', 'number' ), true ) ? $field['type'] : 'text';
				printf( '<input type="%s" id="%s" name="%s" value="%s" class="%s">', esc_attr( $type ), esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ), 'number' === $type ? 'small-text' : 'regular-text' );
		}

		if ( ! empty( $field['description'] ) ) {
			echo '<p class="description">' . esc_html( $field['description'] ) . '</p>';
		}
	}

	public function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<div class="wrap"><h1>' . esc_html( $this->name() ) . '</h1>';
		if ( $this->shortcodes() ) {
			echo '<p>' . esc_html__( 'Shortcodes:', 'tlders-core' ) . ' ' . wp_kses( implode( ' ', array_map( static fn( $s ) => '<code>[' . esc_html( $s ) . ']</code>', $this->shortcodes() ) ), array( 'code' => array() ) ) . '</p>';
		}
		echo '<form method="post" action="options.php">';
		settings_fields( $this->page_slug() );
		do_settings_sections( $this->page_slug() );
		submit_button();
		echo '</form>';
		$this->render_settings_extra();
		echo '</div>';
	}

	/** Extra admin output below the settings form (reports, watchlists…). */
	protected function render_settings_extra(): void {}

	/* ---------------------------------------------------------------------
	 * REST + assets
	 * ------------------------------------------------------------------- */

	/**
	 * Register a public, rate-limited GET route under tlders/v1.
	 */
	protected function public_route( string $route, callable $callback, array $args = array() ): void {
		register_rest_route(
			Plugin::REST_NAMESPACE,
			$route,
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'args'                => $args,
				'callback'            => function ( WP_REST_Request $request ) use ( $callback ) {
					$limit = (int) ( $this->setting( 'rate_limit' ) ?: 30 );
					if ( ! current_user_can( 'manage_options' ) && ! RateLimiter::allow( $this->slug(), $limit, MINUTE_IN_SECONDS ) ) {
						return new WP_Error( 'tlders_rate_limited', __( 'Too many requests. Please wait a minute and try again.', 'tlders-core' ), array( 'status' => 429 ) );
					}
					return rest_ensure_response( $callback( $request ) );
				},
			)
		);
	}

	public function url( string $path = '' ): string {
		return plugins_url( $path, $this->file );
	}

	/** Enqueue core assets plus assets/{slug}.js|css from the module, if present. */
	protected function enqueue_assets(): void {
		wp_enqueue_style( 'tlders-core' );
		wp_enqueue_script( 'tlders-core' );

		$dir = plugin_dir_path( $this->file ) . 'assets/';
		if ( file_exists( $dir . $this->slug() . '.css' ) ) {
			wp_enqueue_style( 'tlders-' . $this->slug(), $this->url( 'assets/' . $this->slug() . '.css' ), array( 'tlders-core' ), $this->version() );
		}
		if ( file_exists( $dir . $this->slug() . '.js' ) ) {
			wp_enqueue_script( 'tlders-' . $this->slug(), $this->url( 'assets/' . $this->slug() . '.js' ), array( 'tlders-core' ), $this->version(), true );
		}
	}

	/**
	 * Allow-list for HTML that filters (for example from TLDers Pro) can return into shortcodes and content.
	 * Post-content tags plus the form controls the tools use; scripts and inline event handlers are never allowed.
	 */
	public static function allowed_html(): array {
		static $allowed = null;
		if ( null === $allowed ) {
			$g       = array( 'class' => true, 'id' => true, 'style' => true, 'title' => true, 'hidden' => true, 'role' => true, 'tabindex' => true, 'data-*' => true,
				// wp_kses() only has a wildcard for data-*, so ARIA attributes are named one by one.
				'aria-label' => true, 'aria-labelledby' => true, 'aria-describedby' => true, 'aria-hidden' => true, 'aria-live' => true, 'aria-expanded' => true, 'aria-controls' => true );
			$allowed = wp_kses_allowed_html( 'post' );
			$allowed['form']     = $g + array( 'action' => true, 'method' => true, 'novalidate' => true, 'enctype' => true );
			$allowed['input']    = $g + array( 'type' => true, 'name' => true, 'value' => true, 'placeholder' => true, 'checked' => true, 'min' => true, 'max' => true, 'step' => true, 'required' => true, 'disabled' => true, 'for' => true, 'autocomplete' => true, 'accept' => true, 'size' => true, 'maxlength' => true, 'spellcheck' => true, 'inputmode' => true );
			$allowed['select']   = $g + array( 'name' => true, 'required' => true, 'disabled' => true, 'multiple' => true );
			$allowed['option']   = $g + array( 'value' => true, 'selected' => true );
			$allowed['textarea'] = $g + array( 'name' => true, 'rows' => true, 'cols' => true, 'placeholder' => true, 'required' => true, 'disabled' => true, 'maxlength' => true, 'spellcheck' => true );
			$allowed['label']    = $g + array( 'for' => true );
			$allowed['button']   = $g + array( 'type' => true, 'name' => true, 'value' => true, 'disabled' => true );
			$allowed['svg']      = $g + array( 'xmlns' => true, 'viewbox' => true, 'width' => true, 'height' => true, 'fill' => true, 'focusable' => true, 'preserveaspectratio' => true );
			$allowed['rect']     = $g + array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'fill' => true );
			$allowed['title']    = array();
			foreach ( array( 'path' => array( 'd' => true ), 'circle' => array( 'cx' => true, 'cy' => true, 'r' => true ), 'g' => array() ) as $tag => $extra ) {
				$allowed[ $tag ] = $g + $extra + array( 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'transform' => true );
			}
		}
		return $allowed;
	}

	/** Filter markup through the allow-list above. */
	public static function kses( string $html ): string {
		$allowed = self::allowed_html();
		// Banners set their colours through CSS custom properties, and admin tables use a few layout properties; allow those for this call only.
		$custom = static fn( array $props ): array => array_merge( $props, array( '--*', 'display' ) );
		add_filter( 'safe_style_css', $custom );
		$out = wp_kses( $html, $allowed );
		remove_filter( 'safe_style_css', $custom );
		return $out;
	}

	/** Standard markup for a tool form; the module JS binds to it. */
	protected function tool_markup( string $class, string $fields_html, string $button ): string {
		return sprintf(
			'<div class="tlders-tool %1$s"><form class="tlders-tool__form" novalidate>%2$s<button type="submit" class="tlders-btn">%3$s</button></form><div class="tlders-tool__results" aria-live="polite"></div></div>',
			esc_attr( $class ),
			$fields_html,
			esc_html( $button )
		);
	}
}
