<?php
namespace TLDers\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Typed post-meta fields shared by TLDers plugins: register, render in a meta box, sanitize, save, read.
 *
 * A field schema is key => [
 *   'type'      => string|textarea|url|email|number|integer|boolean|select|date|color|post,
 *   'label'     => string,
 *   'public'    => bool   (exposed in REST / front end; default true),
 *   'help'      => string (optional),
 *   'options'   => array  (select),
 *   'post_type' => string (post: which posts to choose from),
 *   'default'   => mixed  (optional),
 *   'group'     => string (optional, for render_groups()),
 * ]
 */
final class Fields {

	public static function register( string $post_type, string $prefix, array $fields ): void {
		foreach ( $fields as $key => $field ) {
			$type = match ( $field['type'] ) {
				'number'           => 'number',
				'integer', 'post'  => 'integer',
				'boolean'          => 'boolean',
				default            => 'string',
			};
			register_post_meta(
				$post_type,
				$prefix . $key,
				array(
					'type'              => $type,
					'single'            => true,
					'show_in_rest'      => $field['public'] ?? true,
					'sanitize_callback' => static fn( $v ) => self::sanitize( $field, $v ),
					'auth_callback'     => static fn( $allowed, $meta_key, $post_id ) => current_user_can( 'edit_post', $post_id ),
				)
			);
		}
	}

	/** @return mixed */
	public static function sanitize( array $field, $value ) {
		switch ( $field['type'] ) {
			case 'number':
				$value = str_replace( ',', '.', trim( (string) $value ) );
				return is_numeric( $value ) ? round( max( $field['min'] ?? 0, (float) $value ), 2 ) : ''; // "abc" must not become 0.
			case 'integer':
			case 'post':
				$value = trim( (string) $value );
				return is_numeric( $value ) ? max( (int) ( $field['min'] ?? 0 ), (int) $value ) : '';
			case 'boolean':
				return (bool) $value;
			case 'url':
				return esc_url_raw( trim( (string) $value ), array( 'http', 'https' ) );
			case 'email':
				return sanitize_email( (string) $value );
			case 'textarea':
				return sanitize_textarea_field( (string) $value );
			case 'html':
				return wp_kses_post( (string) $value );
			case 'date':
				$value = trim( (string) $value );
				return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) && checkdate( (int) substr( $value, 5, 2 ), (int) substr( $value, 8, 2 ), (int) substr( $value, 0, 4 ) ) ? $value : '';
			case 'color':
				return (string) sanitize_hex_color( (string) $value );
			case 'select':
				return array_key_exists( (string) $value, $field['options'] ) ? (string) $value : (string) ( $field['default'] ?? array_key_first( $field['options'] ) );
			default:
				return sanitize_text_field( (string) $value );
		}
	}

	/** Save posted values; empty values delete the meta so "NOT EXISTS" queries stay meaningful. */
	public static function save( int $post_id, string $prefix, array $fields, array $input ): void {
		foreach ( $fields as $key => $field ) {
			$raw   = $input[ $key ] ?? ( 'boolean' === $field['type'] ? false : '' );
			$value = self::sanitize( $field, $raw );
			if ( '' === $value || false === $value ) {
				delete_post_meta( $post_id, $prefix . $key );
			} else {
				update_post_meta( $post_id, $prefix . $key, $value );
			}
		}
	}

	public static function values( int $post_id, string $prefix, array $fields, bool $include_private = false ): array {
		$out = array();
		foreach ( $fields as $key => $field ) {
			if ( ( $field['public'] ?? true ) || $include_private ) {
				$v           = get_post_meta( $post_id, $prefix . $key, true );
				$out[ $key ] = '' === $v && isset( $field['default'] ) ? $field['default'] : $v;
			}
		}
		return $out;
	}

	/** Render fields as a form table. Inputs are named "{$input_name}[key]". */
	public static function render_table( int $post_id, string $prefix, array $fields, string $input_name ): void {
		echo '<table class="form-table" role="presentation">';
		foreach ( $fields as $key => $field ) {
			$stored = get_post_meta( $post_id, $prefix . $key, true );
			$value  = '' === $stored && isset( $field['default'] ) && 'auto-draft' === get_post_status( $post_id ) ? $field['default'] : $stored;
			echo '<tr><th><label for="' . esc_attr( $input_name . '_' . $key ) . '">' . esc_html( $field['label'] ) . '</label></th><td>';
			self::render_input( $input_name . '_' . $key, $input_name . '[' . $key . ']', $field, $value );
			if ( ! empty( $field['help'] ) ) {
				echo '<p class="description">' . esc_html( $field['help'] ) . '</p>';
			}
			echo '</td></tr>';
		}
		echo '</table>';
	}

	/** Render fields split into titled groups (field['group'] => title). */
	public static function render_groups( int $post_id, string $prefix, array $fields, string $input_name, array $groups ): void {
		foreach ( $groups as $group => $title ) {
			$subset = array_filter( $fields, static fn( $f ) => ( $f['group'] ?? '' ) === $group );
			if ( $subset ) {
				echo '<h3 style="margin:1.5em 0 .25em">' . esc_html( $title ) . '</h3>';
				self::render_table( $post_id, $prefix, $subset, $input_name );
			}
		}
	}

	/** @param mixed $value */
	public static function render_input( string $id, string $name, array $field, $value ): void {
		switch ( $field['type'] ) {
			case 'boolean':
				printf( '<input type="checkbox" id="%s" name="%s" value="1" %s>', esc_attr( $id ), esc_attr( $name ), checked( (bool) $value, true, false ) );
				return;
			case 'textarea':
			case 'html':
				printf( '<textarea id="%s" name="%s" rows="4" class="large-text">%s</textarea>', esc_attr( $id ), esc_attr( $name ), esc_textarea( (string) $value ) );
				return;
			case 'select':
				printf( '<select id="%s" name="%s">', esc_attr( $id ), esc_attr( $name ) );
				foreach ( $field['options'] as $opt => $label ) {
					printf( '<option value="%s" %s>%s</option>', esc_attr( (string) $opt ), selected( (string) $value, (string) $opt, false ), esc_html( $label ) );
				}
				echo '</select>';
				return;
			case 'post':
				$posts = get_posts( array( 'post_type' => $field['post_type'], 'post_status' => array( 'publish', 'draft', 'private' ), 'numberposts' => 500, 'orderby' => 'title', 'order' => 'ASC' ) );
				printf( '<select id="%s" name="%s"><option value="">%s</option>', esc_attr( $id ), esc_attr( $name ), esc_html__( '— Select —', 'tlders-core' ) );
				foreach ( $posts as $p ) {
					printf( '<option value="%d" %s>%s</option>', (int) $p->ID, selected( (int) $value, $p->ID, false ), esc_html( get_the_title( $p ) ) );
				}
				echo '</select>';
				if ( ! $posts ) {
					echo ' <em>' . esc_html__( 'None yet.', 'tlders-core' ) . '</em>';
				}
				return;
		}
		$type  = array( 'number' => 'number', 'integer' => 'number', 'url' => 'url', 'email' => 'email', 'date' => 'date', 'color' => 'color' )[ $field['type'] ] ?? 'text';
		$step  = 'number' === $field['type'] ? '0.01' : ( 'integer' === $field['type'] ? '1' : '' );
		$min   = (string) ( $field['min'] ?? 0 );
		$extra = '' === $step ? '' : sprintf( ' step="%s" min="%s"', esc_attr( $step ), esc_attr( $min ) );
		$class = in_array( $type, array( 'text', 'url', 'email' ), true ) ? 'regular-text' : ( 'number' === $type ? 'small-text' : '' );
		echo wp_kses( sprintf( '<input type="%s" id="%s" name="%s" value="%s" class="%s"%s>', esc_attr( $type ), esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ), esc_attr( $class ), $extra ), array( 'input' => array( 'type' => true, 'id' => true, 'name' => true, 'value' => true, 'class' => true, 'step' => true, 'min' => true ) ) );
	}

	/** Read the posted array for a meta box (nonce must already be verified by the caller). */
	public static function posted( string $input_name ): array {
		// The nonce is verified by Fields::can_save(), which every save handler calls before this.
		if ( ! isset( $_POST[ $input_name ] ) || ! is_array( $_POST[ $input_name ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return array();
		}
		// Strip unsafe markup from every value here; save() then applies the per-field sanitizer.
		return map_deep( wp_unslash( $_POST[ $input_name ] ), static fn( $v ) => is_string( $v ) ? wp_kses_post( $v ) : $v ); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- nonce checked by the caller; values sanitized here.
	}

	/** Standard guard for save_post handlers. */
	public static function can_save( int $post_id, string $nonce_field, string $nonce_action ): bool {
		if ( ! isset( $_POST[ $nonce_field ] ) || ! wp_verify_nonce( sanitize_key( $_POST[ $nonce_field ] ), $nonce_action ) ) {
			return false;
		}
		return ! wp_is_post_autosave( $post_id ) && ! wp_is_post_revision( $post_id ) && current_user_can( 'edit_post', $post_id );
	}
}
