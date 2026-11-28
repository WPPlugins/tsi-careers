<?php
/**
 * Application form fields: one registry that drives rendering, validation,
 * sanitising, storage and the notification email.
 *
 * Add-ons extend the form through the `tsicar_form_fields` filter. Any field
 * whose key is not a column of the applications table is stored as meta
 * automatically, and is included in the email and the admin detail view.
 *
 * @package TSI_Careers
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TSICAR_Fields {

	/**
	 * Defaults applied to every field definition.
	 *
	 * @return array
	 */
	private static function field_defaults() {
		return array(
			'label'        => '',
			'type'         => 'text', // text, email, tel, url, textarea, select.
			'required'     => false,
			'width'        => 'half', // half or full.
			'maxlength'    => 255,
			'placeholder'  => '',
			'hint'         => '',
			'options'      => array(),
			'autocomplete' => '',
			'rows'         => 5,
		);
	}

	/**
	 * The form fields, in display order.
	 *
	 * @param int $job_id Job the form is used for (0 = general application).
	 * @return array key => definition
	 */
	public static function get( $job_id = 0 ) {
		$code    = (string) TSICAR_Settings::get( 'allowed_phone_code' );
		$country = (string) TSICAR_Settings::get( 'allowed_country' );

		$fields = array(
			'full_name'        => array(
				'label'        => __( 'Full name', 'tsi-careers' ),
				'required'     => true,
				'autocomplete' => 'name',
			),
			'email'            => array(
				'label'        => __( 'Email address', 'tsi-careers' ),
				'type'         => 'email',
				'required'     => true,
				'autocomplete' => 'email',
			),
			'phone'            => array(
				'label'        => __( 'Phone number', 'tsi-careers' ),
				'type'         => 'tel',
				'required'     => true,
				'maxlength'    => 50,
				'autocomplete' => 'tel',
				'placeholder'  => '' !== $code ? $code . '…' : '+1 555 0100',
				/* translators: %s: phone country code such as +62 */
				'hint'         => '' !== $code ? sprintf( __( 'Must start with %s', 'tsi-careers' ), $code ) : '',
			),
			'country'          => array(
				'label'        => __( 'Country', 'tsi-careers' ),
				'required'     => true,
				'autocomplete' => 'country-name',
				'placeholder'  => '' !== $country ? $country : '',
				/* translators: %s: country name */
				'hint'         => '' !== $country ? sprintf( __( 'Currently only accepting applications from %s', 'tsi-careers' ), $country ) : '',
			),
			'location'         => array(
				'label'       => __( 'Current location', 'tsi-careers' ),
				'placeholder' => __( 'City, country', 'tsi-careers' ),
			),
			'linkedin_url'     => array(
				'label'       => __( 'LinkedIn profile', 'tsi-careers' ),
				'type'        => 'url',
				'maxlength'   => 500,
				'placeholder' => 'https://linkedin.com/in/…',
			),
			'portfolio_url'    => array(
				'label'       => __( 'Portfolio / website', 'tsi-careers' ),
				'type'        => 'url',
				'maxlength'   => 500,
				'placeholder' => 'https://…',
			),
			'experience'       => array(
				'label'     => __( 'Years of experience', 'tsi-careers' ),
				'type'      => 'select',
				'maxlength' => 100,
				'options'   => array(
					'0-1'  => __( '0–1 years', 'tsi-careers' ),
					'1-3'  => __( '1–3 years', 'tsi-careers' ),
					'3-5'  => __( '3–5 years', 'tsi-careers' ),
					'5-10' => __( '5–10 years', 'tsi-careers' ),
					'10+'  => __( '10+ years', 'tsi-careers' ),
				),
			),
			'availability'     => array(
				'label'       => __( 'Availability', 'tsi-careers' ),
				'maxlength'   => 100,
				'placeholder' => __( 'e.g. Immediately, 1 month notice', 'tsi-careers' ),
			),
			'rate_expectation' => array(
				'label'       => __( 'Salary / rate expectation', 'tsi-careers' ),
				'width'       => 'full',
				'maxlength'   => 100,
				'placeholder' => __( 'e.g. 4,000 per month, or 25 per hour', 'tsi-careers' ),
			),
			'cover_letter'     => array(
				'label'     => __( 'Cover letter / why you are a great fit', 'tsi-careers' ),
				'type'      => 'textarea',
				'required'  => true,
				'width'     => 'full',
				'maxlength' => 5000,
			),
		);

		/**
		 * Filter the application form fields.
		 *
		 * @param array $fields Field definitions keyed by field name.
		 * @param int   $job_id Job the form is shown for (0 = general).
		 */
		$fields = apply_filters( 'tsicar_form_fields', $fields, (int) $job_id );

		foreach ( $fields as $key => $field ) {
			$fields[ $key ] = wp_parse_args( $field, self::field_defaults() );
		}
		return $fields;
	}

	/**
	 * Read, sanitise and validate the submitted values for a job.
	 *
	 * Runs after TSICAR_Submission::handle() has verified the nonce.
	 *
	 * @param int $job_id Job ID (0 = general application).
	 * @return array { values: array, errors: WP_Error }
	 */
	public static function validate( $job_id = 0 ) {
		$values = array();
		$errors = new WP_Error();

		foreach ( self::get( $job_id ) as $key => $field ) {
			list( $value, $provided ) = self::read( $key, $field );

			if ( ! $provided ) {
				if ( $field['required'] ) {
					/* translators: %s: field label */
					$errors->add( 'tsicar_required_' . $key, sprintf( __( 'Please fill in: %s.', 'tsi-careers' ), $field['label'] ) );
				}
				$values[ $key ] = '';
				continue;
			}

			if ( 'select' === $field['type'] && ! isset( $field['options'][ $value ] ) ) {
				$value = '';
			}
			if ( (int) $field['maxlength'] > 0 ) {
				$value = mb_substr( $value, 0, (int) $field['maxlength'] );
			}

			if ( '' === $value || ( 'email' === $field['type'] && ! is_email( $value ) ) ) {
				$errors->add( 'tsicar_invalid_' . $key, self::invalid_message( $field ) );
			}
			$values[ $key ] = $value;
		}

		return array(
			'values' => $values,
			'errors' => $errors,
		);
	}

	/**
	 * Read one posted value and sanitise it with the sanitiser for its type.
	 *
	 * @param string $key   Field key.
	 * @param array  $field Field definition.
	 * @return array { 0: sanitised value, 1: whether the visitor typed anything }
	 */
	private static function read( $key, $field ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is verified in TSICAR_Submission::handle() before this runs.
		if ( ! isset( $_POST[ $key ] ) || ! is_scalar( $_POST[ $key ] ) ) {
			return array( '', false );
		}

		switch ( $field['type'] ) {
			case 'email':
				$value = sanitize_email( wp_unslash( $_POST[ $key ] ) );
				break;
			case 'url':
				$value = preg_replace( '/(%20)+$/', '', esc_url_raw( wp_unslash( $_POST[ $key ] ), array( 'http', 'https' ) ) ); // Trailing spaces become %20; drop them.
				break;
			case 'textarea':
				$value = sanitize_textarea_field( wp_unslash( $_POST[ $key ] ) );
				break;
			default:
				$value = sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
		}

		// Something was typed, even if it did not survive sanitising (for example an invalid URL).
		$provided = '' !== sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		return array( $value, $provided );
	}

	private static function invalid_message( $field ) {
		switch ( $field['type'] ) {
			case 'email':
				return __( 'Please enter a valid email address.', 'tsi-careers' );
			case 'url':
				/* translators: %s: field label */
				return sprintf( __( 'Please enter a valid web address for "%s".', 'tsi-careers' ), $field['label'] );
			case 'select':
				/* translators: %s: field label */
				return sprintf( __( 'Please choose a valid option for "%s".', 'tsi-careers' ), $field['label'] );
			default:
				/* translators: %s: field label */
				return sprintf( __( 'Please check "%s".', 'tsi-careers' ), $field['label'] );
		}
	}

	/**
	 * Print one form field.
	 *
	 * @param string $key   Field key.
	 * @param array  $field Field definition.
	 * @param string $uid   Unique prefix of the form instance (for ids).
	 */
	public static function render( $key, $field, $uid ) {
		$field = wp_parse_args( $field, self::field_defaults() );
		$id    = $uid . '-' . $key;
		$hint  = '' !== $field['hint'] ? $id . '-hint' : '';

		$attrs = array(
			'id'               => $id,
			'name'             => $key,
			'required'         => (bool) $field['required'],
			'aria-required'    => $field['required'] ? 'true' : false,
			'aria-describedby' => $hint,
			'autocomplete'     => $field['autocomplete'],
			'placeholder'      => $field['placeholder'],
			'maxlength'        => 'select' === $field['type'] ? '' : (int) $field['maxlength'],
		);

		if ( 'tel' === $field['type'] ) {
			$attrs['inputmode'] = 'tel';
		}

		$class = 'tsicar-field' . ( 'full' === $field['width'] ? ' tsicar-field--full' : '' );
		?>
		<div class="<?php echo esc_attr( $class ); ?>">
			<label class="tsicar-label" for="<?php echo esc_attr( $id ); ?>">
				<?php echo esc_html( $field['label'] ); ?>
				<?php if ( $field['required'] ) : ?>
					<span class="tsicar-req" aria-hidden="true">*</span>
				<?php endif; ?>
			</label>
			<?php if ( 'textarea' === $field['type'] ) : ?>
				<textarea class="tsicar-input" rows="<?php echo (int) $field['rows']; ?>"<?php self::print_attrs( $attrs ); ?>></textarea>
			<?php elseif ( 'select' === $field['type'] ) : ?>
				<select class="tsicar-input"<?php self::print_attrs( $attrs ); ?>>
					<option value=""><?php esc_html_e( 'Select…', 'tsi-careers' ); ?></option>
					<?php foreach ( $field['options'] as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			<?php else : ?>
				<input class="tsicar-input" type="<?php echo esc_attr( $field['type'] ); ?>"<?php self::print_attrs( $attrs ); ?> />
			<?php endif; ?>
			<?php if ( '' !== $field['hint'] ) : ?>
				<span class="tsicar-hint" id="<?php echo esc_attr( $hint ); ?>"><?php echo esc_html( $field['hint'] ); ?></span>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Print HTML attributes, each name and value escaped as it is printed.
	 *
	 * @param array $attrs name => value. true = boolean attribute, false/''/null = omitted.
	 */
	private static function print_attrs( $attrs ) {
		foreach ( $attrs as $name => $value ) {
			if ( true === $value ) {
				echo ' ' . esc_attr( $name );
			} elseif ( false !== $value && null !== $value && '' !== $value ) {
				echo ' ' . esc_attr( $name ) . '="' . esc_attr( (string) $value ) . '"';
			}
		}
	}
}
