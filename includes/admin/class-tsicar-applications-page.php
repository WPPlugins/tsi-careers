<?php
/**
 * Applications screen: list, detail view, status changes and deletion.
 *
 * @package TSI_Careers
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TSICAR_Applications_Page {

	/**
	 * Admin page hook suffix.
	 *
	 * @var string
	 */
	private $hook = '';

	public function __construct() {
		add_action( 'admin_post_tsicar_update_status', array( $this, 'handle_update_status' ) );
		add_action( 'admin_post_tsicar_delete_application', array( $this, 'handle_delete' ) );
	}

	public function set_hook( $hook ) {
		$this->hook = (string) $hook;
		add_action( 'load-' . $this->hook, array( $this, 'load' ) );
	}

	/* ---------------------------------------------------------------
	 * Shared helpers
	 * ------------------------------------------------------------- */

	public static function status_badge( $status ) {
		$statuses = TSICAR_Applications::statuses();
		$label    = isset( $statuses[ $status ] ) ? $statuses[ $status ] : $status;
		return '<span class="tsicar-badge tsicar-badge--' . esc_attr( sanitize_html_class( $status ) ) . '">' . esc_html( $label ) . '</span>';
	}

	/**
	 * Format a stored GMT datetime in the site's timezone and format.
	 *
	 * @param string $gmt MySQL datetime in GMT.
	 * @return string
	 */
	public static function format_date( $gmt ) {
		$time = strtotime( $gmt . ' UTC' );
		return $time ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time ) : '';
	}

	private function can_manage() {
		return current_user_can( TSICAR_Admin::cap( 'applications' ) );
	}

	private function list_url( $args = array() ) {
		return TSICAR_Admin::url( $args );
	}

	/* ---------------------------------------------------------------
	 * Actions
	 * ------------------------------------------------------------- */

	/**
	 * Runs before the page renders: handle bulk actions.
	 */
	public function load() {
		if ( ! $this->can_manage() || 'applications' !== TSICAR_Admin::current_tab() ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		require_once TSICAR_DIR . 'includes/admin/class-tsicar-applications-list-table.php';

		$table  = new TSICAR_Applications_List_Table();
		$action = $table->current_action();
		if ( ! $action ) {
			return;
		}

		check_admin_referer( 'bulk-applications' );

		$ids = isset( $_REQUEST['application'] ) ? array_filter( array_map( 'absint', (array) $_REQUEST['application'] ) ) : array();
		$ok  = 0;

		foreach ( $ids as $id ) {
			if ( 'delete' === $action ) {
				$ok += TSICAR_Applications::delete( $id ) ? 1 : 0;
			} elseif ( 0 === strpos( $action, 'status_' ) ) {
				$ok += TSICAR_Applications::update_status( $id, substr( $action, 7 ) ) ? 1 : 0;
			}
		}

		wp_safe_redirect(
			$this->list_url(
				array(
					'tsicar_notice' => 'delete' === $action ? 'deleted' : 'updated',
					'count'         => $ok,
				)
			)
		);
		exit;
	}

	public function handle_update_status() {
		$id = isset( $_POST['application'] ) ? absint( $_POST['application'] ) : 0;
		check_admin_referer( 'tsicar_status_' . $id );
		if ( ! $this->can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'tsi-careers' ) );
		}

		$status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
		$ok     = TSICAR_Applications::update_status( $id, $status );

		wp_safe_redirect( $this->list_url( array( 'application' => $id, 'tsicar_notice' => $ok ? 'updated' : 'error' ) ) );
		exit;
	}

	public function handle_delete() {
		$id = isset( $_GET['application'] ) ? absint( $_GET['application'] ) : 0;
		check_admin_referer( 'tsicar_delete_' . $id );
		if ( ! $this->can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'tsi-careers' ) );
		}

		$ok = TSICAR_Applications::delete( $id );
		wp_safe_redirect( $this->list_url( array( 'tsicar_notice' => $ok ? 'deleted' : 'error' ) ) );
		exit;
	}

	/* ---------------------------------------------------------------
	 * Rendering
	 * ------------------------------------------------------------- */

	public function render() {
		if ( ! $this->can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'tsi-careers' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only.
		if ( isset( $_GET['application'] ) && ! is_array( $_GET['application'] ) ) {
			$this->render_detail( absint( $_GET['application'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$this->render_list();
	}

	private function render_notice() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		$notice = isset( $_GET['tsicar_notice'] ) ? sanitize_key( wp_unslash( $_GET['tsicar_notice'] ) ) : '';
		$count  = isset( $_GET['count'] ) ? absint( $_GET['count'] ) : 0;
		// phpcs:enable

		$messages = array(
			'updated' => array( 'success', __( 'Status updated.', 'tsi-careers' ) ),
			'deleted' => array( 'success', __( 'Application deleted.', 'tsi-careers' ) ),
			'error'   => array( 'error', __( 'That did not work. Please try again.', 'tsi-careers' ) ),
		);
		if ( ! isset( $messages[ $notice ] ) ) {
			return;
		}

		$text = $messages[ $notice ][1];
		if ( $count > 1 ) {
			/* translators: %s: number of applications */
			$text = sprintf( _n( '%s application updated.', '%s applications updated.', $count, 'tsi-careers' ), number_format_i18n( $count ) );
			if ( 'deleted' === $notice ) {
				/* translators: %s: number of applications */
				$text = sprintf( _n( '%s application deleted.', '%s applications deleted.', $count, 'tsi-careers' ), number_format_i18n( $count ) );
			}
		}
		echo '<div class="notice notice-' . esc_attr( $messages[ $notice ][0] ) . ' is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
	}

	private function render_list() {
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		require_once TSICAR_DIR . 'includes/admin/class-tsicar-applications-list-table.php';

		$table = new TSICAR_Applications_List_Table();
		$table->prepare_items();
		$filters = TSICAR_Applications_List_Table::filters();
		?>
		<div class="tsicar-applications">
			<h2 class="screen-reader-text"><?php esc_html_e( 'Applications', 'tsi-careers' ); ?></h2>
			<?php $this->render_notice(); ?>

			<?php if ( $filters['job_id'] ) : ?>
				<p class="tsicar-filter-note">
					<?php
					printf(
						/* translators: %s: job title */
						esc_html__( 'Showing applications for: %s', 'tsi-careers' ),
						'<strong>' . esc_html( get_the_title( $filters['job_id'] ) ) . '</strong>'
					);
					?>
					<a href="<?php echo esc_url( $this->list_url() ); ?>"><?php esc_html_e( 'Show all', 'tsi-careers' ); ?></a>
				</p>
			<?php endif; ?>

			<?php $table->views(); ?>

			<form method="get">
				<input type="hidden" name="page" value="tsicar" />
				<?php if ( $filters['status'] ) : ?>
					<input type="hidden" name="status" value="<?php echo esc_attr( $filters['status'] ); ?>" />
				<?php endif; ?>
				<?php if ( $filters['job_id'] ) : ?>
					<input type="hidden" name="job_id" value="<?php echo esc_attr( (string) $filters['job_id'] ); ?>" />
				<?php endif; ?>
				<?php
				$table->search_box( __( 'Search applications', 'tsi-careers' ), 'tsicar-search' );
				$table->display();
				?>
			</form>
		</div>
		<?php
	}

	private function render_detail( $id ) {
		$row = TSICAR_Applications::get( $id );
		if ( ! $row ) {
			echo '<div class="tsicar-applications"><h2>' . esc_html__( 'Application not found', 'tsi-careers' ) . '</h2><p><a href="' . esc_url( $this->list_url() ) . '">' . esc_html__( 'Back to applications', 'tsi-careers' ) . '</a></p></div>';
			return;
		}

		$meta  = TSICAR_Applications::get_all_meta( $id );
		$files = TSICAR_Applications::attachment_names( $row );

		// Label the values with the same field definitions the form uses.
		$definitions = TSICAR_Fields::get( (int) $row['job_id'] );
		$rows        = array(
			array( __( 'Position', 'tsi-careers' ), '' !== (string) $row['job_title'] ? $row['job_title'] : __( 'General application', 'tsi-careers' ) ),
		);
		if ( ! empty( $row['job_type'] ) ) {
			$rows[] = array( __( 'Type', 'tsi-careers' ), TSICAR_Applications::type_label( $row['job_type'] ) );
		}
		foreach ( $definitions as $key => $field ) {
			$value = isset( $row[ $key ] ) ? (string) $row[ $key ] : ( isset( $meta[ $key ] ) && is_scalar( $meta[ $key ] ) ? (string) $meta[ $key ] : '' );
			if ( '' === $value ) {
				continue;
			}
			if ( 'select' === $field['type'] && isset( $field['options'][ $value ] ) ) {
				$value = $field['options'][ $value ];
			}
			$rows[] = array( $field['label'], $value, $field['type'] );
		}
		$rows[] = array( __( 'Received', 'tsi-careers' ), self::format_date( $row['created_at'] ) );

		if ( ! empty( $meta['consent']['given_at'] ) ) {
			$consent_time = strtotime( (string) $meta['consent']['given_at'] );
			$rows[]       = array( __( 'Consent given', 'tsi-careers' ), $consent_time ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $consent_time ) : '' );
		}

		/**
		 * Filter the rows of the application detail view.
		 *
		 * @param array[] $rows Each: array( label, plain-text value, [field type] ).
		 * @param array   $row  Application row.
		 * @param array   $meta Application meta.
		 */
		$rows = apply_filters( 'tsicar_application_details', $rows, $row, $meta );

		$delete_url = wp_nonce_url(
			add_query_arg(
				array(
					'action'      => 'tsicar_delete_application',
					'application' => $id,
				),
				admin_url( 'admin-post.php' )
			),
			'tsicar_delete_' . $id
		);
		?>
		<div class="tsicar-applications">
			<h2 class="tsicar-detail-title">
				<?php echo esc_html( $row['full_name'] ); ?>
				<a href="<?php echo esc_url( $this->list_url() ); ?>" class="button"><?php esc_html_e( 'Back to applications', 'tsi-careers' ); ?></a>
			</h2>
			<?php $this->render_notice(); ?>

			<?php if ( ! empty( $meta['mail_failed'] ) ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'The notification email for this application could not be sent. Check your site email settings. The details below were saved.', 'tsi-careers' ); ?></p></div>
			<?php endif; ?>

			<div class="tsicar-detail">
				<div class="tsicar-box tsicar-detail__main">
					<table class="tsicar-detail-table">
						<?php foreach ( $rows as $item ) : ?>
							<tr>
								<th scope="row"><?php echo esc_html( $item[0] ); ?></th>
								<td>
									<?php
									$type = isset( $item[2] ) ? $item[2] : 'text';
									if ( 'email' === $type ) {
										echo '<a href="mailto:' . esc_attr( $item[1] ) . '">' . esc_html( $item[1] ) . '</a>';
									} elseif ( 'url' === $type ) {
										echo '<a href="' . esc_url( $item[1] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $item[1] ) . '</a>';
									} else {
										echo nl2br( esc_html( $item[1] ) );
									}
									?>
								</td>
							</tr>
						<?php endforeach; ?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Files', 'tsi-careers' ); ?></th>
							<td>
								<?php if ( $files ) : ?>
									<?php echo esc_html( implode( ', ', $files ) ); ?>
									<p class="description"><?php esc_html_e( 'Files were sent with the notification email and are not stored on this website.', 'tsi-careers' ); ?></p>
								<?php else : ?>
									<?php esc_html_e( 'None', 'tsi-careers' ); ?>
								<?php endif; ?>
							</td>
						</tr>
					</table>
				</div>

				<div class="tsicar-detail__side">
					<div class="tsicar-box">
						<h2><?php esc_html_e( 'Status', 'tsi-careers' ); ?></h2>
						<p><?php echo wp_kses_post( self::status_badge( $row['status'] ) ); ?></p>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="tsicar_update_status" />
							<input type="hidden" name="application" value="<?php echo esc_attr( (string) $id ); ?>" />
							<?php wp_nonce_field( 'tsicar_status_' . $id ); ?>
							<label class="screen-reader-text" for="tsicar-status"><?php esc_html_e( 'Change status', 'tsi-careers' ); ?></label>
							<select name="status" id="tsicar-status">
								<?php foreach ( TSICAR_Applications::statuses() as $slug => $label ) : ?>
									<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $row['status'], $slug ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
							<?php submit_button( __( 'Update status', 'tsi-careers' ), 'primary', 'submit', false ); ?>
						</form>
					</div>

					<div class="tsicar-box">
						<h2><?php esc_html_e( 'Reply', 'tsi-careers' ); ?></h2>
						<p><a class="button" href="<?php echo esc_url( 'mailto:' . $row['email'] ); ?>"><?php esc_html_e( 'Email applicant', 'tsi-careers' ); ?></a></p>
					</div>

					<?php
					/**
					 * Fires in the sidebar of the application detail view. Add-ons
					 * can add boxes such as notes or ratings.
					 *
					 * @param array $row  Application row.
					 * @param array $meta Application meta.
					 */
					do_action( 'tsicar_application_detail_sidebar', $row, $meta );
					?>

					<div class="tsicar-box">
						<h2><?php esc_html_e( 'Delete', 'tsi-careers' ); ?></h2>
						<p><a class="submitdelete" data-tsicar-confirm href="<?php echo esc_url( $delete_url ); ?>"><?php esc_html_e( 'Delete this application', 'tsi-careers' ); ?></a></p>
					</div>
				</div>
			</div>

			<?php do_action( 'tsicar_application_detail_after', $row, $meta ); ?>
		</div>
		<?php
	}
}
