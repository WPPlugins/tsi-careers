<?php
/**
 * Lightweight, cache-safe spam protection for the public form.
 *
 * - Honeypot field that real visitors never see.
 * - Minimum fill time, measured by the front-end script (also proves JS ran).
 * - Per-visitor rate limit using a hashed IP in a short-lived transient.
 *
 * The security nonce is not printed in the page (a cached copy would carry a
 * stale one). The form script requests a fresh one when the form is sent.
 *
 * @package TSI_Careers
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TSICAR_Spam {

	/**
	 * Run all checks on a submission.
	 *
	 * @param string $honeypot Value of the hidden field (sanitised, must be empty).
	 * @param int    $elapsed  Seconds the visitor spent on the form (sanitised).
	 * @return true|WP_Error
	 */
	public static function check( $honeypot, $elapsed ) {
		// Honeypot.
		if ( '' !== $honeypot ) {
			return new WP_Error( 'tsicar_spam', __( 'Your application could not be sent. Please try again.', 'tsi-careers' ) );
		}

		// Minimum time on the form.
		$min = (int) apply_filters( 'tsicar_min_fill_seconds', 3 );
		if ( (int) $elapsed < $min ) {
			return new WP_Error( 'tsicar_fast', __( 'That was very quick. Please check your details and send the form again.', 'tsi-careers' ) );
		}

		// Rate limit.
		if ( self::rate_limited() ) {
			return new WP_Error( 'tsicar_rate', __( 'You have sent several applications recently. Please try again later.', 'tsi-careers' ) );
		}

		/**
		 * Filter the spam check result. Add-ons can plug in a captcha here.
		 *
		 * The nonce has already been verified. Read and sanitise your own
		 * request fields (for example a captcha token) from $_POST yourself.
		 *
		 * @param true|WP_Error $result Current result.
		 */
		return apply_filters( 'tsicar_spam_check', true );
	}

	public static function rate_limited() {
		$max = (int) TSICAR_Settings::get( 'rate_limit_max' );
		if ( $max < 1 ) {
			return false;
		}
		return (int) get_transient( self::rate_key() ) >= $max;
	}

	/**
	 * Count one successful submission for the current visitor.
	 */
	public static function hit() {
		if ( (int) TSICAR_Settings::get( 'rate_limit_max' ) < 1 ) {
			return;
		}
		$key = self::rate_key();
		set_transient( $key, (int) get_transient( $key ) + 1, HOUR_IN_SECONDS );
	}

	private static function rate_key() {
		return 'tsicar_rl_' . md5( self::client_ip() . wp_salt( 'nonce' ) );
	}

	/**
	 * Visitor IP. Only REMOTE_ADDR is trusted; sites behind a proxy can use the filter.
	 *
	 * @return string
	 */
	public static function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		/**
		 * Filter the visitor IP used for rate limiting.
		 *
		 * @param string $ip IP address.
		 */
		return (string) apply_filters( 'tsicar_client_ip', $ip );
	}

	/**
	 * Whether the TSI Visitor Blocker plugin is active.
	 *
	 * @return bool
	 */
	public static function visitor_blocker_active() {
		return defined( 'TSIVIBL_ACTIVE' );
	}
}
