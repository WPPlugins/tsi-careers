<?php
/**
 * Settings: one option row, one schema. The schema drives defaults and
 * sanitising, so adding a setting (for example from a Pro add-on through the
 * `tsicar_settings_schema` filter) never needs new plumbing.
 *
 * @package TSI_Careers
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TSICAR_Settings {

	const OPTION = 'tsicar_settings';
	const GROUP  = 'tsicar_settings_group';

	/**
	 * Per-request cache of merged settings.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'add_option_' . self::OPTION, array( __CLASS__, 'flush' ) );
		add_action( 'update_option_' . self::OPTION, array( __CLASS__, 'flush' ) );
		add_action( 'delete_option_' . self::OPTION, array( __CLASS__, 'flush' ) );
	}

	public static function flush() {
		self::$cache = null;
	}

	public static function register() {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => array(),
			)
		);
	}

	/**
	 * Setting definitions.
	 *
	 * Types: text, textarea, emails, color, int, bool, phone_code, page.
	 *
	 * @return array
	 */
	public static function schema() {
		$schema = array(
			'notify_email'       => array( 'type' => 'emails', 'default' => (string) get_option( 'admin_email' ) ),
			'company_name'       => array( 'type' => 'text', 'default' => (string) get_bloginfo( 'name' ) ),
			'logo_id'            => array( 'type' => 'int', 'default' => 0 ),
			'primary_color'      => array( 'type' => 'color', 'default' => '#5d4fff' ),
			'hover_color'        => array( 'type' => 'color', 'default' => '#4a3ed6' ),
			'intro_title'        => array( 'type' => 'text', 'default' => '' ),
			'intro_text'         => array( 'type' => 'textarea', 'default' => '' ),
			'allow_general'      => array( 'type' => 'bool', 'default' => 1 ),
			'allowed_country'    => array( 'type' => 'text', 'default' => '' ),
			'allowed_phone_code' => array( 'type' => 'phone_code', 'default' => '' ),
			'require_cv'         => array( 'type' => 'bool', 'default' => 0 ),
			'consent_required'   => array( 'type' => 'bool', 'default' => 1 ),
			'consent_text'       => array( 'type' => 'text', 'default' => '' ),
			'privacy_page_id'    => array( 'type' => 'page', 'default' => (int) get_option( 'wp_page_for_privacy_policy' ) ),
			'rate_limit_max'     => array( 'type' => 'int', 'default' => 5, 'min' => 0, 'max' => 100 ),
			'delete_data'        => array( 'type' => 'bool', 'default' => 0 ),
		);

		/**
		 * Filter the settings schema. Add-ons can register their own settings.
		 *
		 * @param array $schema Setting key => array( type, default, [min], [max] ).
		 */
		return apply_filters( 'tsicar_settings_schema', $schema );
	}

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public static function defaults() {
		$defaults = array();
		foreach ( self::schema() as $key => $def ) {
			$defaults[ $key ] = $def['default'];
		}
		return $defaults;
	}

	/**
	 * Read one setting, or all of them.
	 *
	 * @param string|null $key Setting key.
	 * @return mixed
	 */
	public static function get( $key = null ) {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			$stored      = is_array( $stored ) ? $stored : array();
			self::$cache = wp_parse_args( $stored, self::defaults() );
		}

		if ( null === $key ) {
			return self::$cache;
		}
		return isset( self::$cache[ $key ] ) ? self::$cache[ $key ] : null;
	}

	/**
	 * Merge values into the stored settings (used by code, not by the form).
	 *
	 * @param array $values Key => value.
	 */
	public static function update( array $values ) {
		$current = get_option( self::OPTION, array() );
		$current = is_array( $current ) ? $current : array();
		update_option( self::OPTION, self::sanitize( array_merge( self::defaults(), $current, $values ) ) );
	}

	/**
	 * Sanitise submitted settings.
	 *
	 * Checkboxes only count as "off" when the request came from the settings
	 * form (marked with `_form`); programmatic updates keep existing values.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input     = is_array( $input ) ? $input : array();
		$from_form = isset( $input['_form'] );
		$current   = get_option( self::OPTION, array() );
		$current   = is_array( $current ) ? $current : array();
		$current   = wp_parse_args( $current, self::defaults() );
		$clean     = $current;

		foreach ( self::schema() as $key => $def ) {
			if ( 'bool' === $def['type'] ) {
				if ( isset( $input[ $key ] ) ) {
					$clean[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
				} elseif ( $from_form ) {
					$clean[ $key ] = 0;
				}
				continue;
			}

			if ( ! isset( $input[ $key ] ) ) {
				continue;
			}
			$clean[ $key ] = self::sanitize_value( $def, $input[ $key ], $current[ $key ] );
		}

		/**
		 * Filter sanitised settings before they are saved.
		 *
		 * @param array $clean Sanitised settings.
		 * @param array $input Raw input.
		 */
		return apply_filters( 'tsicar_sanitize_settings', $clean, $input );
	}

	private static function sanitize_value( $def, $value, $fallback ) {
		$value = is_scalar( $value ) ? (string) $value : '';

		switch ( $def['type'] ) {
			case 'textarea':
				return sanitize_textarea_field( $value );

			case 'emails':
				$valid = array();
				foreach ( preg_split( '/[\s,;]+/', $value, -1, PREG_SPLIT_NO_EMPTY ) as $email ) {
					$email = sanitize_email( $email );
					if ( is_email( $email ) ) {
						$valid[] = $email;
					}
				}
				$valid = array_values( array_unique( $valid ) );
				if ( empty( $valid ) ) {
					if ( function_exists( 'add_settings_error' ) ) {
						add_settings_error( self::OPTION, 'tsicar_email', __( 'Please enter at least one valid email address for notifications.', 'tsi-careers' ) );
					}
					return $fallback;
				}
				return implode( ', ', $valid );

			case 'color':
				$color = sanitize_hex_color( $value );
				return $color ? $color : $def['default'];

			case 'int':
				$int = absint( $value );
				if ( isset( $def['min'] ) ) {
					$int = max( (int) $def['min'], $int );
				}
				if ( isset( $def['max'] ) ) {
					$int = min( (int) $def['max'], $int );
				}
				return $int;

			case 'phone_code':
				$digits = preg_replace( '/\D/', '', $value );
				return '' === $digits ? '' : '+' . $digits;

			case 'page':
				$id = absint( $value );
				return ( $id && 'page' === get_post_type( $id ) ) ? $id : 0;

			case 'text':
			default:
				return sanitize_text_field( $value );
		}
	}

	/* ---------------------------------------------------------------
	 * Convenience accessors
	 * ------------------------------------------------------------- */

	/**
	 * Notification recipients as an array.
	 *
	 * @return string[]
	 */
	public static function notify_emails() {
		$emails = preg_split( '/[\s,;]+/', (string) self::get( 'notify_email' ), -1, PREG_SPLIT_NO_EMPTY );
		$emails = array_filter( array_map( 'sanitize_email', $emails ), 'is_email' );
		return empty( $emails ) ? array( (string) get_option( 'admin_email' ) ) : array_values( $emails );
	}

	/**
	 * Consent checkbox label (custom or built-in).
	 *
	 * @return string
	 */
	public static function consent_text() {
		$text = trim( (string) self::get( 'consent_text' ) );
		return '' !== $text ? $text : __( 'I agree that my details are stored and used to handle my application.', 'tsi-careers' );
	}

	/**
	 * Logo <img> markup, or an empty string.
	 *
	 * @param string $size Image size.
	 * @return string
	 */
	public static function logo_html( $size = 'medium' ) {
		$id = (int) self::get( 'logo_id' );
		return $id ? wp_get_attachment_image( $id, $size, false, array( 'class' => 'tsicar-logo-img' ) ) : '';
	}

	/**
	 * Hex colour to array( r, g, b ).
	 *
	 * @param string $hex Colour.
	 * @return int[]
	 */
	public static function rgb( $hex ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( 6 !== strlen( $hex ) || ! ctype_xdigit( $hex ) ) {
			return array( 93, 79, 255 );
		}
		return array( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) );
	}

	/**
	 * Readable text colour (dark or white) for a background colour.
	 *
	 * @param string $hex Background colour.
	 * @return string
	 */
	public static function contrast_color( $hex ) {
		list( $r, $g, $b ) = self::rgb( $hex );
		return ( ( 0.299 * $r + 0.587 * $g + 0.114 * $b ) / 255 ) > 0.62 ? '#1a1a2e' : '#ffffff';
	}

	/**
	 * CSS custom properties for the brand colours. Values are validated hex
	 * colours and integers, so the string is safe for inline CSS.
	 *
	 * @return string
	 */
	public static function css_vars() {
		$primary = (string) self::get( 'primary_color' );
		$hover   = (string) self::get( 'hover_color' );

		return sprintf(
			'.tsicar-wrap{--tsicar-primary:%1$s;--tsicar-hover:%2$s;--tsicar-rgb:%3$s;--tsicar-hover-rgb:%4$s;--tsicar-on-primary:%5$s;}',
			sanitize_hex_color( $primary ) ? $primary : '#5d4fff',
			sanitize_hex_color( $hover ) ? $hover : '#4a3ed6',
			implode( ',', self::rgb( $primary ) ),
			implode( ',', self::rgb( $hover ) ),
			self::contrast_color( $primary )
		);
	}
}
