<?php
namespace TLDers\Core;

use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Shared deals & coupons engine used by TLDers Domain Deals, Hosting Deals and Software Deals.
 *
 * A child plugin provides the post type, labels, shortcode tag and any extra fields/filters;
 * this class handles storage, admin UI, expiry, tracked links, listing, coupon reveal and rendering.
 */
abstract class DealsModule extends Module {

	public const PREFIX   = '_tlders_deal_';
	public const META_LINK = '_tlders_deal_link_id';

	abstract public function post_type(): string;

	/** [ 'singular' => …, 'plural' => … ] */
	abstract protected function labels(): array;

	abstract public function shortcode_tag(): string;

	/** Extra fields for this kind of deal (Fields schema; put them in group "extra"). */
	protected function extra_fields(): array {
		return array();
	}

	/** Title for the extra fields group in the meta box. */
	protected function extra_group_title(): string {
		return __( 'Details', 'tlders-core' );
	}

	/**
	 * Shortcode filters: attribute => field key. A deal matches when the field value
	 * (or any comma-separated part of it) equals any comma-separated attribute value.
	 */
	protected function filter_map(): array {
		return array( 'merchant' => 'merchant' );
	}

	/** URL slug for single deals. */
	protected function rewrite_slug(): string {
		return sanitize_title( $this->labels()['plural'] );
	}

	public function shortcodes(): array {
		return array( $this->shortcode_tag() );
	}

	public function free_features(): array {
		return array(
			__( 'Deals with coupon codes, prices, start and expiry dates, terms', 'tlders-core' ),
			__( '"Show code" coupon reveal that copies the code and opens the deal', 'tlders-core' ),
			__( 'Expired deals hidden at once and unpublished later', 'tlders-core' ),
			__( 'Tracked affiliate links, filters and sorting in the shortcode and block', 'tlders-core' ),
		);
	}

	/** Pro features of every deals plugin; ids are prefixed with the plugin's slug. */
	public function pro_features(): array {
		$s = $this->slug();
		return array(
			$s . '.csv'     => array( 'label' => __( 'CSV import and export', 'tlders-core' ), 'description' => __( 'Export every deal to a spreadsheet, and add or update deals in bulk from a CSV file.', 'tlders-core' ) ),
			$s . '.bulk'    => array( 'label' => __( 'Bulk actions', 'tlders-core' ), 'description' => __( 'Extend expiry dates, mark deals as verified today and duplicate deals from the deals list.', 'tlders-core' ) ),
			$s . '.layouts' => array( 'label' => __( 'Extra layouts and countdowns', 'tlders-core' ), 'description' => __( 'Compact table, grid and featured layouts, plus a live countdown for deals that end soon.', 'tlders-core' ) ),
		);
	}

	public function fields(): array {
		$base = array(
			'merchant'      => array( 'group' => 'deal', 'type' => 'string', 'label' => $this->merchant_label() ),
			'merchant_url'  => array( 'group' => 'deal', 'type' => 'url', 'label' => __( 'Merchant website', 'tlders-core' ) ),
			'deal_url'      => array( 'group' => 'deal', 'type' => 'url', 'label' => __( 'Deal / affiliate URL', 'tlders-core' ), 'public' => false, 'help' => __( 'Where the button goes. Tracked through the Link Manager when it is active.', 'tlders-core' ) ),
			'coupon'        => array( 'group' => 'deal', 'type' => 'string', 'label' => __( 'Coupon code', 'tlders-core' ), 'help' => __( 'Leave empty for deals that need no code.', 'tlders-core' ) ),
			'discount'      => array( 'group' => 'deal', 'type' => 'string', 'label' => __( 'Discount label', 'tlders-core' ), 'help' => __( 'e.g. 70% off, Free domain. Empty = calculated from the prices.', 'tlders-core' ) ),
			'deal_price'    => array( 'group' => 'deal', 'type' => 'number', 'label' => __( 'Deal price', 'tlders-core' ) ),
			'regular_price' => array( 'group' => 'deal', 'type' => 'number', 'label' => __( 'Regular price', 'tlders-core' ) ),
			'currency'      => array( 'group' => 'deal', 'type' => 'string', 'label' => __( 'Currency', 'tlders-core' ), 'help' => __( 'ISO code. Empty = site default.', 'tlders-core' ) ),
			'period'        => array( 'group' => 'deal', 'type' => 'select', 'label' => __( 'Price per', 'tlders-core' ), 'options' => array( '' => __( 'one-time', 'tlders-core' ), 'mo' => __( 'month', 'tlders-core' ), 'yr' => __( 'year', 'tlders-core' ) ), 'default' => '' ),
			'starts'        => array( 'group' => 'deal', 'type' => 'date', 'label' => __( 'Starts', 'tlders-core' ) ),
			'expires'       => array( 'group' => 'deal', 'type' => 'date', 'label' => __( 'Expires', 'tlders-core' ), 'help' => __( 'Empty = no expiry.', 'tlders-core' ) ),
			'exclusive'     => array( 'group' => 'deal', 'type' => 'boolean', 'label' => __( 'Exclusive deal', 'tlders-core' ) ),
			'verified'      => array( 'group' => 'deal', 'type' => 'date', 'label' => __( 'Last verified', 'tlders-core' ) ),
			'terms'         => array( 'group' => 'deal', 'type' => 'textarea', 'label' => __( 'Terms', 'tlders-core' ) ),
		);
		return apply_filters( 'tlders_deal_fields', array_merge( $base, $this->extra_fields() ), $this );
	}

	protected function merchant_label(): string {
		return __( 'Merchant', 'tlders-core' );
	}

	public function settings_fields(): array {
		return array(
			'currency'      => array( 'type' => 'text', 'label' => __( 'Default currency', 'tlders-core' ), 'default' => 'USD' ),
			'cta_text'      => array( 'type' => 'text', 'label' => __( 'Deal button text', 'tlders-core' ), 'default' => __( 'Get deal', 'tlders-core' ) ),
			'coupon_text'   => array( 'type' => 'text', 'label' => __( 'Coupon button text', 'tlders-core' ), 'default' => __( 'Show code', 'tlders-core' ) ),
			'auto_link'     => array( 'type' => 'checkbox', 'label' => __( 'Tracked links', 'tlders-core' ), 'default' => true, 'description' => __( 'Give each deal a /go/ link in the TLDers Affiliate Link Manager (when active).', 'tlders-core' ) ),
			'unpublish_after' => array( 'type' => 'number', 'label' => __( 'Unpublish expired deals after (days)', 'tlders-core' ), 'default' => 30, 'description' => __( 'Expired deals are hidden from lists right away and moved to drafts after this many days. 0 = never.', 'tlders-core' ) ),
			'single_box'    => array( 'type' => 'checkbox', 'label' => __( 'Deal box on deal pages', 'tlders-core' ), 'default' => true ),
		);
	}

	protected function after_sanitize( array $clean ): array {
		$clean['currency'] = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $clean['currency'] ) ) ?: 'USD';
		return $clean;
	}

	public function cron_hook(): string {
		return 'tlders_deals_cleanup_' . $this->slug();
	}

	protected function hooks(): void {
		add_action( 'add_meta_boxes_' . $this->post_type(), array( $this, 'add_meta_box' ) );
		add_action( 'save_post_' . $this->post_type(), array( $this, 'save_meta' ), 10, 2 );
		add_filter( 'manage_' . $this->post_type() . '_posts_columns', array( $this, 'columns' ) );
		add_action( 'manage_' . $this->post_type() . '_posts_custom_column', array( $this, 'column' ), 10, 2 );
		add_filter( 'the_content', array( $this, 'single_content' ), 15 );
		add_action( $this->cron_hook(), array( $this, 'cleanup' ) );
	}

	public function init(): void {
		$labels = $this->labels();
		register_post_type(
			$this->post_type(),
			array(
				'labels'       => array(
					'name'          => $labels['plural'],
					'singular_name' => $labels['singular'],
					/* translators: %s singular label */
					'add_new_item'  => sprintf( __( 'Add %s', 'tlders-core' ), $labels['singular'] ),
					/* translators: %s singular label */
					'edit_item'     => sprintf( __( 'Edit %s', 'tlders-core' ), $labels['singular'] ),
					'all_items'     => $labels['plural'],
					'featured_image'     => __( 'Merchant logo', 'tlders-core' ),
					'set_featured_image' => __( 'Set merchant logo', 'tlders-core' ),
				),
				'public'       => true,
				'show_in_rest' => true,
				'show_in_menu' => Plugin::MENU_SLUG,
				'has_archive'  => true,
				'rewrite'      => array( 'slug' => $this->rewrite_slug(), 'with_front' => false ),
				'supports'     => array( 'title', 'editor', 'excerpt', 'thumbnail', 'custom-fields' ),
			)
		);
		Fields::register( $this->post_type(), self::PREFIX, $this->fields() );
		$this->register_taxonomies();

		$flag = 'tlders_flush_' . $this->slug();
		if ( get_option( $flag ) ) {
			flush_rewrite_rules( false );
			delete_option( $flag );
		}
		if ( ! wp_next_scheduled( $this->cron_hook() ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', $this->cron_hook() );
		}

		add_shortcode( $this->shortcode_tag(), array( $this, 'shortcode' ) );
	}

	protected function register_taxonomies(): void {}

	/* ------------------------------------------------------------------ Data */

	public function currency(): string {
		return (string) ( $this->setting( 'currency' ) ?: 'USD' );
	}

	/** @param int|WP_Post $post */
	public function deal( $post, bool $include_private = false ): ?array {
		$post = get_post( $post );
		if ( ! $post || $this->post_type() !== $post->post_type ) {
			return null;
		}
		$d = array_merge(
			array(
				'id'      => $post->ID,
				'title'   => get_the_title( $post ),
				'url'     => get_permalink( $post ),
				'excerpt' => has_excerpt( $post ) ? get_the_excerpt( $post ) : '',
				'logo'    => get_the_post_thumbnail_url( $post, 'thumbnail' ) ?: '',
				'date'    => get_post_time( 'U', true, $post ),
			),
			Fields::values( $post->ID, self::PREFIX, $this->fields(), $include_private )
		);
		$d['currency']  = $d['currency'] ?: $this->currency();
		$d['days_left'] = $d['expires'] ? Format::days_until( $d['expires'] ) : null;
		$d['expired']   = null !== $d['days_left'] && $d['days_left'] < 0;
		$d['upcoming']  = $d['starts'] && Format::days_until( $d['starts'] ) > 0;
		$d['percent']   = ( (float) $d['regular_price'] > 0 && '' !== $d['deal_price'] && (float) $d['deal_price'] < (float) $d['regular_price'] )
			? (int) round( ( 1 - (float) $d['deal_price'] / (float) $d['regular_price'] ) * 100 )
			: 0;
		$d['visit_url'] = $this->visit_url( $post );
		return apply_filters( 'tlders_deal_data', $d, $post, $this );
	}

	public function visit_url( WP_Post $post ): string {
		$tracked = LinkSync::url( $post->ID, self::META_LINK );
		if ( $tracked ) {
			return $tracked;
		}
		$url = (string) get_post_meta( $post->ID, self::PREFIX . 'deal_url', true );
		return $url ?: (string) get_post_meta( $post->ID, self::PREFIX . 'merchant_url', true );
	}

	/**
	 * @param array $args limit, orderby (newest|ending|discount|price), show_expired (bool), plus filter_map() keys.
	 */
	public function query( array $args = array() ): array {
		$args  = wp_parse_args( $args, array( 'limit' => 12, 'orderby' => 'newest', 'show_expired' => false ) );
		$posts = get_posts( array( 'post_type' => $this->post_type(), 'post_status' => 'publish', 'numberposts' => 500, 'orderby' => 'date', 'order' => 'DESC', 'no_found_rows' => true ) );
		$deals = array();

		foreach ( $posts as $post ) {
			$d = $this->deal( $post );
			if ( ! $d || $d['upcoming'] || ( $d['expired'] && ! $args['show_expired'] ) ) {
				continue;
			}
			foreach ( $this->filter_map() as $attr => $field ) {
				if ( empty( $args[ $attr ] ) ) {
					continue;
				}
				$wanted = array_filter( array_map( static fn( $v ) => strtolower( trim( $v, " .\t" ) ), explode( ',', (string) $args[ $attr ] ) ) );
				$have   = array_map( static fn( $v ) => strtolower( trim( $v, " .\t" ) ), is_array( $d[ $field ] ?? '' ) ? $d[ $field ] : explode( ',', (string) ( $d[ $field ] ?? '' ) ) );
				if ( ! array_intersect( $wanted, $have ) ) {
					continue 2;
				}
			}
			$deals[] = $d;
		}

		switch ( $args['orderby'] ) {
			case 'ending':
				usort( $deals, static fn( $a, $b ) => ( $a['days_left'] ?? PHP_INT_MAX ) <=> ( $b['days_left'] ?? PHP_INT_MAX ) );
				break;
			case 'discount':
				usort( $deals, static fn( $a, $b ) => $b['percent'] <=> $a['percent'] );
				break;
			case 'price':
				usort( $deals, static fn( $a, $b ) => ( '' === $a['deal_price'] ? PHP_FLOAT_MAX : (float) $a['deal_price'] ) <=> ( '' === $b['deal_price'] ? PHP_FLOAT_MAX : (float) $b['deal_price'] ) );
				break;
		}
		return array_slice( $deals, 0, max( 1, min( 100, (int) $args['limit'] ) ) );
	}

	/** Move long-expired deals to drafts. */
	public function cleanup(): void {
		$days = (int) $this->setting( 'unpublish_after' );
		if ( $days <= 0 ) {
			return;
		}
		$cutoff = wp_date( 'Y-m-d', time() - $days * DAY_IN_SECONDS );
		$ids    = get_posts(
			array(
				'post_type'   => $this->post_type(),
				'post_status' => 'publish',
				'numberposts' => 200,
				'fields'      => 'ids',
				'meta_query'  => array( array( 'key' => self::PREFIX . 'expires', 'value' => $cutoff, 'compare' => '<', 'type' => 'DATE' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		foreach ( $ids as $id ) {
			wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
		}
	}

	/* -------------------------------------------------------------- Admin UI */

	public function add_meta_box(): void {
		add_meta_box( 'tlders_deal', __( 'Deal details', 'tlders-core' ), array( $this, 'render_meta_box' ), $this->post_type(), 'normal', 'high' );
	}

	public function render_meta_box( WP_Post $post ): void {
		wp_nonce_field( 'tlders_deal_save', 'tlders_deal_nonce' );
		Fields::render_groups( $post->ID, self::PREFIX, $this->fields(), 'tlders_deal', array( 'extra' => $this->extra_group_title(), 'deal' => __( 'Offer', 'tlders-core' ) ) );
		$clicks = LinkSync::clicks( $post->ID, self::META_LINK );
		if ( null !== $clicks ) {
			/* translators: 1: URL, 2: clicks */
			echo '<p>' . esc_html( sprintf( __( 'Tracked link: %1$s · %2$d clicks', 'tlders-core' ), LinkSync::url( $post->ID, self::META_LINK ), $clicks ) ) . '</p>';
		}
	}

	public function save_meta( int $post_id, WP_Post $post ): void {
		if ( ! Fields::can_save( $post_id, 'tlders_deal_nonce', 'tlders_deal_save' ) ) {
			return;
		}
		Fields::save( $post_id, self::PREFIX, $this->fields(), Fields::posted( 'tlders_deal' ) );
		if ( $this->setting( 'auto_link' ) && 'publish' === $post->post_status ) {
			LinkSync::ensure( $post_id, self::META_LINK, $post->post_title, $post->post_name, (string) get_post_meta( $post_id, self::PREFIX . 'deal_url', true ) );
		}
	}

	public function columns( array $cols ): array {
		$date = $cols['date'] ?? null;
		unset( $cols['date'] );
		$cols['tlders_merchant'] = $this->merchant_label();
		$cols['tlders_offer']    = __( 'Offer', 'tlders-core' );
		$cols['tlders_coupon']   = __( 'Coupon', 'tlders-core' );
		$cols['tlders_expires']  = __( 'Expires', 'tlders-core' );
		$cols['tlders_clicks']   = __( 'Clicks', 'tlders-core' );
		if ( $date ) {
			$cols['date'] = $date;
		}
		return $cols;
	}

	public function column( string $col, int $post_id ): void {
		$d = $this->deal( $post_id );
		if ( ! $d ) {
			return;
		}
		switch ( $col ) {
			case 'tlders_merchant':
				echo esc_html( $d['merchant'] ?: '—' );
				break;
			case 'tlders_offer':
				echo esc_html( $this->discount_label( $d ) ?: Format::price( $d['deal_price'], $d['currency'], $d['period'] ) ?: '—' );
				break;
			case 'tlders_coupon':
				echo $d['coupon'] ? '<code>' . esc_html( $d['coupon'] ) . '</code>' : '—';
				break;
			case 'tlders_expires':
				if ( ! $d['expires'] ) {
					echo '—';
				} else {
					printf( '<span style="color:%s">%s</span>', $d['expired'] ? '#b32d2e' : ( $d['days_left'] <= 7 ? '#996800' : 'inherit' ), esc_html( Format::date( $d['expires'] ) ) );
				}
				break;
			case 'tlders_clicks':
				$c = LinkSync::clicks( $post_id, self::META_LINK );
				echo null === $c ? '—' : (int) $c;
				break;
		}
	}

	/* ------------------------------------------------------------ Rendering */

	public function discount_label( array $d ): string {
		if ( $d['discount'] ) {
			return $d['discount'];
		}
		/* translators: %d percent */
		return $d['percent'] > 0 ? sprintf( __( '%d%% off', 'tlders-core' ), $d['percent'] ) : '';
	}

	protected function expiry_text( array $d ): string {
		if ( null === $d['days_left'] ) {
			return __( 'No expiry date', 'tlders-core' );
		}
		if ( $d['expired'] ) {
			return __( 'Expired', 'tlders-core' );
		}
		if ( 0 === $d['days_left'] ) {
			return __( 'Ends today', 'tlders-core' );
		}
		/* translators: %d days */
		return sprintf( _n( 'Ends in %d day', 'Ends in %d days', $d['days_left'], 'tlders-core' ), $d['days_left'] );
	}

	public function action( array $d ): string {
		if ( ! $d['visit_url'] ) {
			return '';
		}
		$rel = '' !== (string) get_post_meta( $d['id'], self::PREFIX . 'deal_url', true ) ? 'sponsored nofollow noopener' : 'noopener';
		if ( $d['coupon'] && ! $d['expired'] ) {
			return sprintf(
				'<button type="button" class="tlders-btn tlders-deal__reveal" data-code="%s" data-href="%s" data-copy="%s" data-copied="%s">%s</button>',
				esc_attr( $d['coupon'] ),
				esc_url( $d['visit_url'] ),
				esc_attr__( 'Copy', 'tlders-core' ),
				esc_attr__( 'Copied', 'tlders-core' ),
				esc_html( $this->setting( 'coupon_text' ) ?: __( 'Show code', 'tlders-core' ) )
			);
		}
		return sprintf( '<a class="tlders-btn tlders-deal__go" href="%s" target="_blank" rel="%s">%s</a>', esc_url( $d['visit_url'] ), esc_attr( $rel ), esc_html( $this->setting( 'cta_text' ) ?: __( 'Get deal', 'tlders-core' ) ) );
	}

	/** Extra lines under the title (child plugins add TLD, provider, platform…). */
	protected function meta_line( array $d ): string {
		return '';
	}

	public function card( array $d, bool $link_title = true ): string {
		$logo = $d['logo']
			? '<img class="tlders-deal__logo" src="' . esc_url( $d['logo'] ) . '" alt="" loading="lazy">'
			: '<span class="tlders-deal__logo tlders-deal__logo--text" aria-hidden="true">' . esc_html( mb_substr( $d['merchant'] ?: $d['title'], 0, 1 ) ) . '</span>';

		$badges = '';
		if ( $label = $this->discount_label( $d ) ) {
			$badges .= '<span class="tlders-deal__badge">' . esc_html( $label ) . '</span>';
		}
		if ( $d['exclusive'] ) {
			$badges .= '<span class="tlders-deal__badge tlders-deal__badge--excl">' . esc_html__( 'Exclusive', 'tlders-core' ) . '</span>';
		}

		$price = '';
		if ( '' !== $d['deal_price'] ) {
			$price = '<p class="tlders-deal__price">';
			if ( (float) $d['regular_price'] > (float) $d['deal_price'] ) {
				$price .= '<del>' . esc_html( Format::price( $d['regular_price'], $d['currency'], $d['period'] ) ) . '</del> ';
			}
			$price .= '<strong>' . esc_html( Format::price( $d['deal_price'], $d['currency'], $d['period'] ) ) . '</strong></p>';
		}

		$title = $link_title ? '<a href="' . esc_url( $d['url'] ) . '">' . esc_html( $d['title'] ) . '</a>' : esc_html( $d['title'] );
		$html  = '<article class="tlders-deal' . ( $d['expired'] ? ' is-expired' : '' ) . '" data-deal="' . (int) $d['id'] . '">';
		$html .= $logo . '<div class="tlders-deal__body">';
		$html .= $d['merchant'] ? '<p class="tlders-deal__merchant">' . esc_html( $d['merchant'] ) . '</p>' : '';
		$html .= '<h3 class="tlders-deal__title">' . $title . '</h3>';
		$html .= $badges ? '<p class="tlders-deal__badges">' . $badges . '</p>' : '';
		$html .= $this->meta_line( $d ) . $price;
		$html .= $d['excerpt'] ? '<p class="tlders-deal__excerpt">' . esc_html( $d['excerpt'] ) . '</p>' : '';
		$html .= $d['terms'] ? '<details class="tlders-deal__terms"><summary>' . esc_html__( 'Terms', 'tlders-core' ) . '</summary><p>' . nl2br( esc_html( $d['terms'] ) ) . '</p></details>' : '';
		$html .= '</div><div class="tlders-deal__action">' . $this->action( $d );
		$html .= '<small class="tlders-deal__expiry">' . esc_html( $this->expiry_text( $d ) ) . '</small>';
		if ( $d['verified'] ) {
			/* translators: %s date */
			$html .= '<small class="tlders-deal__verified">' . esc_html( sprintf( __( 'Verified %s', 'tlders-core' ), Format::date( $d['verified'] ) ) ) . '</small>';
		}
		return $html . '</div></article>';
	}

	protected function enqueue_deal_assets(): void {
		$this->enqueue_assets();
		wp_enqueue_script( 'tlders-deals' );
	}

	public function shortcode( $atts ): string {
		$defaults = array( 'limit' => 12, 'orderby' => 'newest', 'show_expired' => 'no', 'ids' => '', 'layout' => 'cards', 'countdown' => 'no' );
		foreach ( array_keys( $this->filter_map() ) as $attr ) {
			$defaults[ $attr ] = '';
		}
		$atts = shortcode_atts( $defaults, $atts, $this->shortcode_tag() );
		$args = array_merge( $atts, array( 'show_expired' => 'yes' === $atts['show_expired'] ) );

		if ( $atts['ids'] ) {
			$deals = array_values( array_filter( array_map( array( $this, 'deal' ), array_map( 'intval', explode( ',', $atts['ids'] ) ) ) ) );
			$deals = array_values( array_filter( $deals, static fn( $d ) => 'publish' === get_post_status( $d['id'] ) ) );
		} else {
			$deals = $this->query( $args );
		}

		if ( ! $deals ) {
			return self::kses( '<p class="tlders-deals-empty">' . esc_html__( 'No active deals right now. Check back soon.', 'tlders-core' ) . '</p>' );
		}
		$this->enqueue_deal_assets();
		/**
		 * Render deals another way (TLDers Pro adds table, grid and featured layouts and countdowns).
		 * Return null to keep the standard cards. Without Pro, layout and countdown are ignored.
		 */
		$html = apply_filters( 'tlders_deals_render', null, $deals, $atts, $this );
		if ( is_string( $html ) && '' !== $html ) {
			return self::kses( $html );
		}
		return self::kses( '<div class="tlders-tool tlders-deals">' . implode( '', array_map( array( $this, 'card' ), $deals ) ) . '</div>' );
	}

	/** Pro previews on the deals settings page (TLDers Pro adds the real tools here). */
	protected function render_settings_extra(): void {
		/** TLDers Pro adds import, export and other tools for this deals plugin here. */
		do_action( 'tlders_deals_settings_extra', $this );
		foreach ( array_keys( $this->pro_features() ) as $id ) {
			if ( ! Features::can_use( $id ) ) {
				echo wp_kses( Features::locked( $id ), \TLDers\Core\Module::allowed_html() );
			}
		}
	}

	public function single_content( string $content ): string {
		if ( post_password_required() || ! $this->setting( 'single_box' ) || ! is_singular( $this->post_type() ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$d = $this->deal( get_the_ID() );
		if ( ! $d ) {
			return $content;
		}
		$this->enqueue_deal_assets();
		return self::kses( '<div class="tlders-tool tlders-deals tlders-deals--single">' . $this->card( $d, false ) . '</div>' ) . $content;
	}
}
