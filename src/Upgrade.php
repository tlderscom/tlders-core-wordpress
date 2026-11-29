<?php
namespace TLDers\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Upgrade experience shared by every TLDers plugin: the Free vs Pro page, one dismissible
 * upgrade notice on TLDers screens, Pro badge styles, and the "delete data on uninstall" choice.
 */
final class Upgrade {

	public const PAGE        = 'tlders-free-vs-pro';
	public const DATA_OPTION = 'tlders_delete_data';
	private const DISMISS    = 'tlders_upgrade_dismissed';

	public function boot(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 90 );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'styles' ) );
		add_action( 'admin_notices', array( $this, 'notice' ) );
		add_action( 'admin_post_tlders_dismiss_upgrade', array( $this, 'dismiss' ) );
	}

	/** True on TLDers admin screens only: upgrade prompts never appear elsewhere in wp-admin. */
	public static function on_tlders_screen(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return false;
		}
		return str_contains( (string) $screen->id, 'tlders' ) || str_starts_with( (string) $screen->post_type, 'tlders_' );
	}

	public function menu(): void {
		$title = Features::pro_active() ? __( 'TLDers Pro', 'tlders-core' ) : __( 'Free vs Pro', 'tlders-core' );
		add_submenu_page( Plugin::MENU_SLUG, __( 'Free vs Pro', 'tlders-core' ), $title, 'manage_options', self::PAGE, array( $this, 'render' ) );
	}

	public function register_setting(): void {
		register_setting( 'tlders-core-data', self::DATA_OPTION, array( 'type' => 'boolean', 'sanitize_callback' => static fn( $v ) => ! empty( $v ) ) );
	}

	public function styles(): void {
		if ( self::on_tlders_screen() ) {
			wp_enqueue_style( 'tlders-admin', plugins_url( 'assets/css/tlders-admin.css', TLDERS_CORE_FILE ), array(), TLDERS_CORE_VERSION );
		}
	}

	/** Modules that declare Pro features, in menu order. */
	private static function pro_modules(): array {
		return array_filter( Plugin::instance()->modules(), static fn( Module $m ) => (bool) Features::all( $m->slug() ) );
	}

	public function notice(): void {
		if ( Features::pro_installed() || ! current_user_can( 'manage_options' ) || ! self::on_tlders_screen() ) {
			return;
		}
		$screen = get_current_screen();
		if ( $screen && str_ends_with( (string) $screen->id, self::PAGE ) ) {
			return;
		}
		$count = count( Features::all() );
		$until = (int) get_user_meta( get_current_user_id(), self::DISMISS, true );
		if ( ! $count || $until > time() ) {
			return;
		}
		$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=tlders_dismiss_upgrade' ), 'tlders_dismiss_upgrade' );
		echo '<div class="notice notice-info tlders-upgrade-notice"><p>';
		/* translators: %d number of features */
		echo esc_html( sprintf( _n( 'Unlock %d more feature for your TLDers plugins with TLDers Pro: automation, reports, integrations and priority support.', 'Unlock %d more features for your TLDers plugins with TLDers Pro: automation, reports, integrations and priority support.', $count, 'tlders-core' ), $count ) );
		echo ' <a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'View Pro features', 'tlders-core' ) . '</a>';
		echo ' · <a href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Not now', 'tlders-core' ) . '</a></p></div>';
	}

	/** "Not now" hides the notice for 90 days, for this user only. */
	public function dismiss(): void {
		check_admin_referer( 'tlders_dismiss_upgrade' );
		update_user_meta( get_current_user_id(), self::DISMISS, time() + 90 * DAY_IN_SECONDS );
		wp_safe_redirect( wp_get_referer() ?: admin_url( 'admin.php?page=' . Plugin::MENU_SLUG ) );
		exit;
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$provider = Features::provider();
		echo '<div class="wrap tlders-fvp"><h1>' . esc_html__( 'TLDers Free vs Pro', 'tlders-core' ) . '</h1>';

		echo '<div class="tlders-fvp__status">';
		if ( $provider && $provider->entitled() ) {
			$s = $provider->state();
			echo '<p><strong>' . esc_html__( 'TLDers Pro is active.', 'tlders-core' ) . '</strong> ' . esc_html( $s['label'] ) . '</p>';
			echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=tlders-pro-license' ) ) . '">' . esc_html__( 'Manage license', 'tlders-core' ) . '</a></p>';
		} elseif ( $provider ) {
			$s = $provider->state();
			echo '<p><strong>' . esc_html__( 'TLDers Pro is installed but not activated.', 'tlders-core' ) . '</strong> ' . esc_html( $s['label'] ) . '</p>';
			echo '<p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=tlders-pro-license' ) ) . '">' . esc_html__( 'Activate license', 'tlders-core' ) . '</a></p>';
		} else {
			echo '<p>' . esc_html__( 'Every TLDers plugin is complete and free. TLDers Pro is one add-on that adds automation, reports, integrations and priority support to all of them, with one license.', 'tlders-core' ) . '</p>';
			echo '<p><a class="button button-primary" href="' . esc_url( Features::upgrade_url( 'free-vs-pro' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Upgrade to Pro', 'tlders-core' ) . '</a></p>';
		}
		echo '</div>';

		$modules = self::pro_modules();
		if ( ! $modules ) {
			echo '<p>' . esc_html__( 'None of your active TLDers plugins has Pro features yet.', 'tlders-core' ) . '</p></div>';
			return;
		}
		$yes = '<span class="tlders-yes" aria-label="' . esc_attr__( 'Included', 'tlders-core' ) . '">✓</span>';
		$no  = '<span class="tlders-no" aria-label="' . esc_attr__( 'Not included', 'tlders-core' ) . '">—</span>';
		foreach ( $modules as $m ) {
			echo '<h2>' . esc_html( $m->name() ) . '</h2>';
			echo '<table class="widefat tlders-fvp__table"><thead><tr><th>' . esc_html__( 'Feature', 'tlders-core' ) . '</th><th>' . esc_html__( 'Free', 'tlders-core' ) . '</th><th>' . esc_html__( 'Pro', 'tlders-core' ) . '</th></tr></thead><tbody>';
			foreach ( $m->free_features() as $line ) {
				echo '<tr><td>' . esc_html( $line ) . '</td><td>' . $yes . '</td><td>' . $yes . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- static markup.
			}
			foreach ( Features::all( $m->slug() ) as $id => $f ) {
				$state = $provider ? ( Features::can_use( $id ) ? ' <em class="tlders-on">' . esc_html__( 'Unlocked', 'tlders-core' ) . '</em>' : ' <em class="tlders-off">' . esc_html__( 'Locked', 'tlders-core' ) . '</em>' ) : '';
				echo '<tr><td><strong>' . esc_html( $f['label'] ) . '</strong> ' . Features::badge() . $state . ( $f['description'] ? '<br><span class="description">' . esc_html( $f['description'] ) . '</span>' : '' ) . '</td><td>' . $no . '</td><td>' . $yes . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '<tr><td>' . esc_html__( 'Priority support', 'tlders-core' ) . '</td><td>' . $no . '</td><td>' . $yes . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '</tbody></table>';
		}
		echo '<p class="description">' . esc_html__( 'If a Pro license expires, Pro features you already have keep working; renew to get new versions and support. Free features never depend on a license, and no data is ever deleted.', 'tlders-core' ) . '</p>';
		echo '</div>';
	}

	/** Dashboard section: what happens to data when a TLDers plugin is deleted. */
	public static function render_data_setting(): void {
		echo '<h2>' . esc_html__( 'Your data', 'tlders-core' ) . '</h2><form method="post" action="options.php">';
		settings_fields( 'tlders-core-data' );
		printf(
			'<label><input type="checkbox" name="%s" value="1" %s> %s</label><p class="description">%s</p>',
			esc_attr( self::DATA_OPTION ),
			checked( (bool) get_option( self::DATA_OPTION ), true, false ),
			esc_html__( 'Delete a TLDers plugin\'s data when the plugin is deleted', 'tlders-core' ),
			esc_html__( 'Off by default: deactivating or deleting a plugin keeps its posts, settings and history, so reinstalling brings everything back. Turn this on before deleting to remove that plugin\'s data for good.', 'tlders-core' )
		);
		submit_button( __( 'Save', 'tlders-core' ), 'secondary' );
		echo '</form>';
	}
}
