<?php
/**
 * Notification email sent to the hiring team.
 *
 * @package TSI_Careers
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TSICAR_Mailer {

	/**
	 * Send the new-application notification.
	 *
	 * @param int          $application_id Application ID.
	 * @param array        $values         Sanitised field values.
	 * @param array        $files          Files to attach: each array( path, name ).
	 * @param WP_Post|null $job            Job post, or null for a general application.
	 * @return bool
	 */
	public static function notify( $application_id, $values, $files, $job ) {
		$job_id = $job ? (int) $job->ID : 0;
		$role   = $job ? get_the_title( $job ) : __( 'General application', 'tsi-careers' );
		$name   = (string) $values['full_name'];
		$email  = (string) $values['email'];

		/* translators: 1: job title, 2: applicant name */
		$subject = sprintf( __( 'New application: %1$s – %2$s', 'tsi-careers' ), $role, $name );
		$subject = apply_filters( 'tsicar_notification_subject', $subject, $application_id, $values );

		$recipients = apply_filters( 'tsicar_notification_recipients', TSICAR_Settings::notify_emails(), $values, $job );

		$reply_name = str_replace( array( "\r", "\n", '<', '>', '"', ',' ), '', $name );
		$headers    = array(
			'Content-Type: text/html; charset=UTF-8',
			'Reply-To: ' . $reply_name . ' <' . $email . '>',
		);

		$attachments = array();
		foreach ( $files as $file ) {
			$attachments[] = $file['path'];
		}

		$body = self::build_body( $application_id, $values, $files, $job, $role );

		return (bool) wp_mail( $recipients, $subject, $body, $headers, $attachments );
	}

	private static function build_body( $application_id, $values, $files, $job, $role ) {
		$primary = sanitize_hex_color( (string) TSICAR_Settings::get( 'primary_color' ) );
		$primary = $primary ? $primary : '#5d4fff';
		$job_id  = $job ? (int) $job->ID : 0;

		$rows = array(
			array(
				'label' => __( 'Position', 'tsi-careers' ),
				'html'  => esc_html( $role ),
			),
		);
		if ( $job ) {
			$data   = TSICAR_Jobs::get_data( $job );
			$rows[] = array(
				'label' => __( 'Type', 'tsi-careers' ),
				'html'  => esc_html( $data['type_label'] ),
			);
		}

		foreach ( TSICAR_Fields::get( $job_id ) as $key => $field ) {
			$value = isset( $values[ $key ] ) ? (string) $values[ $key ] : '';
			if ( '' === $value ) {
				continue;
			}
			if ( 'email' === $field['type'] ) {
				$html = '<a href="mailto:' . esc_attr( $value ) . '">' . esc_html( $value ) . '</a>';
			} elseif ( 'url' === $field['type'] ) {
				$html = '<a href="' . esc_url( $value ) . '">' . esc_html( $value ) . '</a>';
			} elseif ( 'select' === $field['type'] && isset( $field['options'][ $value ] ) ) {
				$html = esc_html( $field['options'][ $value ] );
			} else {
				$html = nl2br( esc_html( $value ) );
			}
			$rows[] = array(
				'label' => $field['label'],
				'html'  => $html,
			);
		}

		$names = array();
		foreach ( $files as $file ) {
			$names[] = esc_html( $file['name'] );
		}
		$rows[] = array(
			'label' => __( 'Attachments', 'tsi-careers' ),
			'html'  => $names ? implode( '<br>', $names ) : esc_html__( 'None', 'tsi-careers' ),
		);

		/**
		 * Filter the rows of the notification email.
		 *
		 * @param array[] $rows           Each: array( label => string, html => escaped HTML ).
		 * @param int     $application_id Application ID.
		 * @param array   $values         Submitted values.
		 */
		$rows = apply_filters( 'tsicar_notification_rows', $rows, $application_id, $values );

		$admin_url = add_query_arg(
			array(
				'page'        => 'tsicar',
				'application' => (int) $application_id,
			),
			admin_url( 'options-general.php' )
		);

		ob_start();
		?>
		<div style="font-family:Arial,Helvetica,sans-serif;max-width:640px;margin:0 auto;color:#1a1a2e;">
			<div style="background:<?php echo esc_attr( $primary ); ?>;color:<?php echo esc_attr( TSICAR_Settings::contrast_color( $primary ) ); ?>;padding:18px 22px;border-radius:10px 10px 0 0;">
				<h2 style="margin:0;font-size:18px;"><?php esc_html_e( 'New job application', 'tsi-careers' ); ?></h2>
			</div>
			<table style="width:100%;border-collapse:collapse;border:1px solid #e2e8f0;border-top:0;">
				<?php foreach ( $rows as $row ) : ?>
					<tr>
						<td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;width:34%;font-weight:bold;vertical-align:top;background:#f8fafc;"><?php echo esc_html( $row['label'] ); ?></td>
						<td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;vertical-align:top;"><?php echo wp_kses_post( $row['html'] ); ?></td>
					</tr>
				<?php endforeach; ?>
			</table>
			<p style="font-size:13px;color:#54595f;">
				<a href="<?php echo esc_url( $admin_url ); ?>"><?php esc_html_e( 'Open this application in your dashboard', 'tsi-careers' ); ?></a>
			</p>
		</div>
		<?php
		return ob_get_clean();
	}
}
