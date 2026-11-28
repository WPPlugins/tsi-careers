<?php
/**
 * Handles the public application form (AJAX).
 *
 * Pipeline: spam check -> job -> fields -> consent -> eligibility ->
 * add-on validation -> attachments -> save -> notify.
 *
 * @package TSI_Careers
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TSICAR_Submission {

	public function __construct() {
		add_action( 'wp_ajax_tsicar_submit', array( $this, 'handle' ) );
		add_action( 'wp_ajax_nopriv_tsicar_submit', array( $this, 'handle' ) );
		add_action( 'wp_ajax_tsicar_nonce', array( $this, 'send_nonce' ) );
		add_action( 'wp_ajax_nopriv_tsicar_nonce', array( $this, 'send_nonce' ) );
	}

	/**
	 * Hand out a fresh nonce when the form is sent. The nonce is not printed in
	 * the page, so cached copies of the page never carry a stale one.
	 */
	public function send_nonce() {
		nocache_headers();
		wp_send_json_success( array( 'nonce' => wp_create_nonce( 'tsicar_submit' ) ) );
	}

	/**
	 * Messages shown when the visitor is outside the allowed country or phone code.
	 *
	 * @return array country, phone (empty string = no restriction)
	 */
	public static function eligibility_messages() {
		$company = (string) TSICAR_Settings::get( 'company_name' );
		$country = (string) TSICAR_Settings::get( 'allowed_country' );
		$code    = (string) TSICAR_Settings::get( 'allowed_phone_code' );

		return array(
			/* translators: 1: company name, 2: country name */
			'country' => '' !== $country ? sprintf( __( '%1$s is currently only recruiting from %2$s. Please make sure your country matches exactly.', 'tsi-careers' ), $company, $country ) : '',
			/* translators: %s: phone country code such as +62 */
			'phone'   => '' !== $code ? sprintf( __( 'Please enter a phone number that starts with %s.', 'tsi-careers' ), $code ) : '',
		);
	}

	/**
	 * Check the country and phone restrictions.
	 *
	 * @param array $values Sanitised values.
	 * @return string Error message, or an empty string when eligible.
	 */
	public static function check_eligibility( $values ) {
		$messages = self::eligibility_messages();
		$country  = trim( (string) TSICAR_Settings::get( 'allowed_country' ) );
		$code     = (string) TSICAR_Settings::get( 'allowed_phone_code' );

		if ( '' !== $country && 0 !== strcasecmp( trim( (string) $values['country'] ), $country ) ) {
			return $messages['country'];
		}

		if ( '' !== $code ) {
			$phone = preg_replace( '/[\s\-().]/', '', (string) $values['phone'] );
			if ( 0 !== strpos( (string) $phone, $code ) ) {
				return $messages['phone'];
			}
		}
		return '';
	}

	/**
	 * Maximum number of uploaded files.
	 *
	 * @return int
	 */
	public static function max_files() {
		return max( 0, (int) apply_filters( 'tsicar_max_files', 3 ) );
	}

	/**
	 * Maximum size per uploaded file, in bytes.
	 *
	 * @return int
	 */
	public static function max_file_size() {
		return max( 1, (int) apply_filters( 'tsicar_max_file_size', 10 * MB_IN_BYTES ) );
	}

	/**
	 * Allowed upload types (extension pattern => MIME type).
	 *
	 * @return array
	 */
	public static function allowed_file_types() {
		return (array) apply_filters(
			'tsicar_allowed_file_types',
			array(
				'pdf'      => 'application/pdf',
				'doc'      => 'application/msword',
				'docx'     => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
				'jpg|jpeg' => 'image/jpeg',
				'png'      => 'image/png',
				'zip'      => 'application/zip',
			)
		);
	}

	public function handle() {
		// Nonce (also for visitors: it is requested fresh by the form script, see send_nonce()).
		$nonce = isset( $_POST['_tsicar_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_tsicar_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'tsicar_submit' ) ) {
			$this->fail( __( 'Your session has expired. Please reload the page and try again.', 'tsi-careers' ), 403 );
		}

		// The form is public by design (job applicants are not logged in), so no capability is required.
		$honeypot = isset( $_POST['tsicar_hp'] ) ? sanitize_text_field( wp_unslash( $_POST['tsicar_hp'] ) ) : '';
		$elapsed  = isset( $_POST['tsicar_elapsed'] ) ? absint( $_POST['tsicar_elapsed'] ) : 0;

		$spam = TSICAR_Spam::check( $honeypot, $elapsed );
		if ( is_wp_error( $spam ) ) {
			$this->fail( $spam->get_error_message(), 429 );
		}

		// Job: title and type always come from the database, never from the request.
		$job    = null;
		$job_id = isset( $_POST['job_id'] ) ? absint( $_POST['job_id'] ) : 0;
		if ( $job_id ) {
			if ( ! TSICAR_Jobs::is_open( $job_id ) ) {
				$this->fail( __( 'This position is no longer open. Please choose another one.', 'tsi-careers' ), 422 );
			}
			$job = get_post( $job_id );
		} elseif ( ! TSICAR_Settings::get( 'allow_general' ) ) {
			$this->fail( __( 'Please choose the position you are applying for.', 'tsi-careers' ), 422 );
		}

		// Fields.
		$result = TSICAR_Fields::validate( $job_id );
		$values = $result['values'];
		$errors = $result['errors'];

		// Consent.
		if ( TSICAR_Settings::get( 'consent_required' ) && empty( $_POST['consent'] ) ) {
			$errors->add( 'tsicar_consent', __( 'Please confirm the consent checkbox to send your application.', 'tsi-careers' ) );
		}

		// Eligibility.
		if ( ! $errors->has_errors() ) {
			$eligibility = self::check_eligibility( $values );
			if ( '' !== $eligibility ) {
				$errors->add( 'tsicar_eligibility', $eligibility );
			}
		}

		/**
		 * Filter validation errors. Add-ons can add their own rules.
		 *
		 * @param WP_Error     $errors Errors so far.
		 * @param array        $values Sanitised values.
		 * @param WP_Post|null $job    Job, or null for a general application.
		 */
		$errors = apply_filters( 'tsicar_validate_submission', $errors, $values, $job );

		// Attachments.
		$upload = $this->prepare_files();
		foreach ( $upload['errors'] as $message ) {
			$errors->add( 'tsicar_file', $message );
		}
		if ( TSICAR_Settings::get( 'require_cv' ) && empty( $upload['files'] ) && empty( $upload['errors'] ) ) {
			$errors->add( 'tsicar_cv', __( 'Please upload your CV.', 'tsi-careers' ) );
		}

		if ( $errors->has_errors() ) {
			$this->cleanup( $upload );
			$this->fail( $errors->get_error_message(), 422 );
		}

		// Save.
		$row                = $values;
		$row['job_id']      = $job_id;
		$row['job_title']   = $job ? get_the_title( $job ) : '';
		$row['job_type']    = $job ? TSICAR_Jobs::get_data( $job )['type'] : '';
		$row['attachments'] = wp_json_encode( wp_list_pluck( $upload['files'], 'name' ) );

		$id = TSICAR_Applications::insert( $row );
		if ( is_wp_error( $id ) ) {
			$this->cleanup( $upload );
			$this->fail( __( 'Your application could not be saved. Please try again later.', 'tsi-careers' ), 500 );
		}

		// Fields without a column (add-on fields) are stored as meta.
		$columns = TSICAR_Applications::columns();
		foreach ( $values as $key => $value ) {
			if ( ! in_array( $key, $columns, true ) && '' !== $value ) {
				TSICAR_Applications::update_meta( $id, $key, $value );
			}
		}

		if ( TSICAR_Settings::get( 'consent_required' ) ) {
			TSICAR_Applications::update_meta(
				$id,
				'consent',
				array(
					'given_at' => gmdate( 'c' ),
					'text'     => TSICAR_Settings::consent_text(),
				)
			);
		}

		/**
		 * Fires after an application was saved. Uploaded files still exist in a
		 * temporary folder at this point: COPY them if you want to keep them,
		 * they are removed (and emailed) right after this action.
		 *
		 * @param int          $id     Application ID.
		 * @param array        $values Sanitised values.
		 * @param array        $files  Each: array( path, name ).
		 * @param WP_Post|null $job    Job, or null for a general application.
		 */
		do_action( 'tsicar_application_saved', $id, $values, $upload['files'], $job );

		// Notify. The application is already saved, so a mail problem is recorded, not shown.
		$sent = TSICAR_Mailer::notify( $id, $values, $upload['files'], $job );
		if ( ! $sent ) {
			TSICAR_Applications::update_meta( $id, 'mail_failed', 1 );
		}

		$this->cleanup( $upload );
		TSICAR_Spam::hit();

		/**
		 * Filter the success message returned to the form.
		 *
		 * @param string $message Message.
		 * @param int    $id      Application ID.
		 */
		wp_send_json_success(
			array(
				'message' => apply_filters( 'tsicar_success_message', __( 'Thank you! Your application has been received.', 'tsi-careers' ), $id ),
			)
		);
	}

	/**
	 * Validate uploads and move them to a private temporary folder.
	 *
	 * @return array { files: array[], dir: string, errors: string[] }
	 */
	private function prepare_files() {
		$out = array(
			'files'  => array(),
			'dir'    => '',
			'errors' => array(),
		);

		// phpcs:disable WordPress.Security.ValidatedSanitizedInput, WordPress.Security.NonceVerification.Missing -- nonce verified in handle(); file names are sanitised below, tmp_name is a server path.
		if ( empty( $_FILES['attachments']['name'] ) || ! is_array( $_FILES['attachments']['name'] ) ) {
			return $out;
		}

		$max_files = self::max_files();
		$max_size  = self::max_file_size();
		$allowed   = self::allowed_file_types();

		$names  = $_FILES['attachments']['name'];
		$tmp    = isset( $_FILES['attachments']['tmp_name'] ) ? (array) $_FILES['attachments']['tmp_name'] : array();
		$errors = isset( $_FILES['attachments']['error'] ) ? (array) $_FILES['attachments']['error'] : array();
		// phpcs:enable

		$dir = trailingslashit( get_temp_dir() ) . 'tsicar-' . wp_generate_password( 12, false );
		if ( ! wp_mkdir_p( $dir ) ) {
			$out['errors'][] = __( 'Your files could not be processed. Please try again later.', 'tsi-careers' );
			return $out;
		}
		$out['dir'] = $dir;

		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		// Send wp_handle_upload() to the private temp folder instead of the public uploads folder.
		$dir_filter = static function ( $uploads ) use ( $dir ) {
			$uploads['path']    = $dir;
			$uploads['url']     = '';
			$uploads['subdir']  = '';
			$uploads['basedir'] = $dir;
			$uploads['baseurl'] = '';
			$uploads['error']   = false;
			return $uploads;
		};
		add_filter( 'upload_dir', $dir_filter );

		$accepted = 0;
		foreach ( $names as $i => $original ) {
			$code = isset( $errors[ $i ] ) ? (int) $errors[ $i ] : UPLOAD_ERR_NO_FILE;
			if ( UPLOAD_ERR_NO_FILE === $code ) {
				continue;
			}

			$name = sanitize_file_name( wp_unslash( (string) $original ) );

			if ( UPLOAD_ERR_OK !== $code ) {
				/* translators: %s: file name */
				$out['errors'][] = sprintf( __( 'The file "%s" could not be uploaded.', 'tsi-careers' ), $name );
				continue;
			}

			++$accepted;
			if ( $accepted > $max_files ) {
				/* translators: %d: maximum number of files */
				$out['errors'][] = sprintf( __( 'You can upload a maximum of %d files.', 'tsi-careers' ), $max_files );
				break;
			}

			$path = isset( $tmp[ $i ] ) ? (string) $tmp[ $i ] : '';
			if ( '' === $path || ! is_uploaded_file( $path ) ) {
				continue;
			}

			if ( filesize( $path ) > $max_size ) {
				/* translators: 1: file name, 2: maximum size such as 10 MB */
				$out['errors'][] = sprintf( __( 'The file "%1$s" is larger than %2$s.', 'tsi-careers' ), $name, size_format( $max_size ) );
				continue;
			}

			$type = wp_check_filetype( $name, $allowed );
			if ( empty( $type['ext'] ) ) {
				/* translators: %s: file name */
				$out['errors'][] = sprintf( __( 'The file type of "%s" is not allowed. Use PDF, Word, JPG, PNG or ZIP.', 'tsi-careers' ), $name );
				continue;
			}

			// wp_handle_upload() takes the file by reference, so it must be a variable.
			$upload_file = array(
				'name'     => $name,
				'type'     => $type['type'],
				'tmp_name' => $path,
				'error'    => UPLOAD_ERR_OK,
				'size'     => filesize( $path ),
			);
			$moved       = wp_handle_upload(
				$upload_file,
				array(
					'test_form' => false,
					'test_type' => false, // The extension was checked above against our own allow-list.
				)
			);

			if ( ! empty( $moved['error'] ) || empty( $moved['file'] ) ) {
				/* translators: %s: file name */
				$out['errors'][] = sprintf( __( 'The file "%s" could not be uploaded.', 'tsi-careers' ), $name );
				continue;
			}

			$out['files'][] = array(
				'path' => $moved['file'],
				'name' => wp_basename( $moved['file'] ),
			);
		}

		remove_filter( 'upload_dir', $dir_filter );

		return $out;
	}

	/**
	 * Remove the temporary upload folder.
	 *
	 * @param array $upload Result of prepare_files().
	 */
	private function cleanup( $upload ) {
		foreach ( $upload['files'] as $file ) {
			wp_delete_file( $file['path'] );
		}
		if ( ! empty( $upload['dir'] ) && is_dir( $upload['dir'] ) ) {
			@rmdir( $upload['dir'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}
	}

	private function fail( $message, $status = 400 ) {
		wp_send_json_error( array( 'message' => $message ), $status );
	}
}
