<?php
/**
 * Admin: one entry under Settings → TSI Careers (like TSI Visitor Blocker), with
 * tabs for Applications, Job Openings, Settings and Help.
 *
 * @package TSI_Careers
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TSICAR_Admin {

	const MENU_SLUG = 'tsicar';

	/**
	 * @var TSICAR_Applications_Page
	 */
	private $applications_page;

	/**
	 * @var TSICAR_Settings_Page
	 */
	private $settings_page;

	/**
	 * Capability required for an admin area.
	 *
	 * @param string $context applications or settings.
	 * @return string
	 */
	public static function cap( $context = 'applications' ) {
		/**
		 * Filter the capability needed for a TSI Careers admin area.
		 *
		 * @param string $cap     Capability. Default manage_options.
		 * @param string $context applications or settings.
		 */
		return (string) apply_filters( 'tsicar_capability', 'manage_options', $context );
	}

	/**
	 * URL of a TSI Careers screen (Settings → TSI Careers).
	 *
	 * @param array $args Extra query arguments, for example array( 'tab' => 'settings' ).
	 * @return string
	 */
	public static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::MENU_SLUG ), $args ), admin_url( 'options-general.php' ) );
	}

	/**
	 * The active tab of the TSI Careers page.
	 *
	 * @return string applications, settings or help.
	 */
	public static function current_tab() {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'applications'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		return in_array( $tab, array( 'applications', 'jobs', 'settings', 'help' ), true ) ? $tab : 'applications';
	}

	/**
	 * Whether the current screen belongs to the job openings post type.
	 *
	 * @return bool
	 */
	private static function is_job_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && TSICAR_Jobs::POST_TYPE === $screen->post_type;
	}

	public function __construct() {
		$this->applications_page = new TSICAR_Applications_Page();
		$this->settings_page     = new TSICAR_Settings_Page();
		new TSICAR_Legacy();

		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'in_admin_header', array( $this, 'job_screen_tabs' ) );
		add_filter( 'parent_file', array( $this, 'parent_file' ) );
		add_filter( 'submenu_file', array( $this, 'submenu_file' ) );
		add_filter( 'plugin_action_links_' . TSICAR_BASENAME, array( $this, 'action_links' ) );
	}

	public function menu() {
		$hook = add_options_page(
			__( 'TSI Careers', 'tsi-careers' ),
			__( 'TSI Careers', 'tsi-careers' ),
			self::cap( 'applications' ),
			self::MENU_SLUG,
			array( $this, 'render_page' )
		);
		$this->applications_page->set_hook( $hook );
	}

	/**
	 * Keep "Settings → TSI Careers" highlighted while editing job openings.
	 *
	 * @param string $parent_file Current parent menu file.
	 * @return string
	 */
	public function parent_file( $parent_file ) {
		return self::is_job_screen() ? 'options-general.php' : $parent_file;
	}

	/**
	 * @param string|null $submenu_file Current submenu file.
	 * @return string|null
	 */
	public function submenu_file( $submenu_file ) {
		return self::is_job_screen() ? self::MENU_SLUG : $submenu_file;
	}

	/**
	 * Tabs above the job openings list and editor, so the plugin screens stay connected.
	 */
	public function job_screen_tabs() {
		if ( ! self::is_job_screen() ) {
			return;
		}
		echo '<div class="tsicar-admin tsicar-tabs-standalone">';
		self::render_tabs( 'jobs' );
		echo '</div>';
	}

	/**
	 * Print the tab navigation.
	 *
	 * @param string $active applications, jobs, settings or help.
	 */
	public static function render_tabs( $active ) {
		$tabs = array();

		if ( current_user_can( self::cap( 'applications' ) ) ) {
			$tabs['applications'] = array( __( 'Applications', 'tsi-careers' ), self::url() );
		}
		if ( current_user_can( 'edit_posts' ) ) {
			$tabs['jobs'] = array( __( 'Job Openings', 'tsi-careers' ), self::url( array( 'tab' => 'jobs' ) ) );
		}
		if ( current_user_can( self::cap( 'settings' ) ) ) {
			$tabs['settings'] = array( __( 'Settings', 'tsi-careers' ), self::url( array( 'tab' => 'settings' ) ) );
		}
		if ( current_user_can( self::cap( 'applications' ) ) ) {
			$tabs['help'] = array( __( 'Help', 'tsi-careers' ), self::url( array( 'tab' => 'help' ) ) );
		}

		echo '<nav class="nav-tab-wrapper tsicar-tabs" aria-label="' . esc_attr__( 'TSI Careers', 'tsi-careers' ) . '">';
		foreach ( $tabs as $key => $tab ) {
			printf(
				'<a href="%1$s" class="nav-tab%2$s"%3$s>%4$s</a>',
				esc_url( $tab[1] ),
				$active === $key ? ' nav-tab-active' : '',
				$active === $key ? ' aria-current="page"' : '',
				esc_html( $tab[0] )
			);
		}
		echo '</nav>';
	}

	/**
	 * The Settings → TSI Careers page.
	 */
	public function render_page() {
		if ( ! current_user_can( self::cap( 'applications' ) ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'tsi-careers' ) );
		}

		$tab = self::current_tab();
		?>
		<div class="wrap tsicar-admin">
			<h1><?php esc_html_e( 'TSI Careers', 'tsi-careers' ); ?></h1>
			<hr class="wp-header-end" />
			<?php self::render_tabs( $tab ); ?>

			<?php TSICAR_Legacy::render_notice(); ?>

			<?php
			if ( 'settings' === $tab ) {
				$this->settings_page->render();
			} elseif ( 'jobs' === $tab ) {
				$this->render_jobs();
			} elseif ( 'help' === $tab ) {
				$this->render_help();
			} else {
				$this->applications_page->render();
			}
			?>
		</div>
		<?php
	}

	public function assets( $hook ) {
		$is_plugin_page = false !== strpos( (string) $hook, 'tsicar' );
		$is_job_screen  = self::is_job_screen();

		if ( ! $is_plugin_page && ! $is_job_screen ) {
			return;
		}

		wp_enqueue_style( 'tsicar-admin', TSICAR_URL . 'assets/css/admin.css', array(), TSICAR_VERSION );

		$deps = array( 'jquery' );
		if ( $is_plugin_page && 'settings' === self::current_tab() ) {
			wp_enqueue_media();
			wp_enqueue_style( 'wp-color-picker' );
			$deps[] = 'wp-color-picker';
		}

		wp_enqueue_script( 'tsicar-admin', TSICAR_URL . 'assets/js/admin.js', $deps, TSICAR_VERSION, true );
		wp_localize_script(
			'tsicar-admin',
			'tsicarAdmin',
			array(
				'selectLogo'    => __( 'Select logo', 'tsi-careers' ),
				'changeLogo'    => __( 'Change logo', 'tsi-careers' ),
				'frameTitle'    => __( 'Select or upload your logo', 'tsi-careers' ),
				'frameButton'   => __( 'Use this logo', 'tsi-careers' ),
				'confirmDelete' => __( 'Delete this application permanently? This cannot be undone.', 'tsi-careers' ),
				'confirmBulk'   => __( 'Delete the selected applications permanently? This cannot be undone.', 'tsi-careers' ),
			)
		);
	}

	public function action_links( $links ) {
		$extra = array(
			'<a href="' . esc_url( self::url( array( 'tab' => 'settings' ) ) ) . '">' . esc_html__( 'Settings', 'tsi-careers' ) . '</a>',
			'<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Applications', 'tsi-careers' ) . '</a>',
		);
		return array_merge( $extra, $links );
	}

	/**
	 * Job Openings tab: our own list, so it works wherever this page works.
	 */
	public function render_jobs() {
		$trashed = isset( $_GET['trashed'] ) ? absint( $_GET['trashed'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$jobs    = TSICAR_Jobs::get_all();
		$counts  = TSICAR_Applications::counts_by_job();
		$add_url = admin_url( 'post-new.php?post_type=' . TSICAR_Jobs::POST_TYPE );
		$states  = array(
			'open'    => __( 'Open', 'tsi-careers' ),
			'closed'  => __( 'Closed', 'tsi-careers' ),
			'expired' => __( 'Expired', 'tsi-careers' ),
		);
		?>
		<div class="tsicar-jobs-tab">
			<h2 class="tsicar-detail-title">
				<?php esc_html_e( 'Job Openings', 'tsi-careers' ); ?>
				<a href="<?php echo esc_url( $add_url ); ?>" class="button button-primary"><?php esc_html_e( 'Add New Job', 'tsi-careers' ); ?></a>
			</h2>

			<?php if ( $trashed ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Job moved to the Trash.', 'tsi-careers' ); ?></p></div>
			<?php endif; ?>

			<?php if ( empty( $jobs ) ) : ?>
				<div class="tsicar-box tsicar-empty">
					<h3><?php esc_html_e( 'No job openings yet', 'tsi-careers' ); ?></h3>
					<p><?php esc_html_e( 'Add your first vacancy, then show your open positions on any page with the shortcode [tsi_careers].', 'tsi-careers' ); ?></p>
					<p><a href="<?php echo esc_url( $add_url ); ?>" class="button button-primary"><?php esc_html_e( 'Add your first job', 'tsi-careers' ); ?></a></p>
				</div>
			<?php else : ?>
				<table class="wp-list-table widefat striped tsicar-jobs-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Job', 'tsi-careers' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Type', 'tsi-careers' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Department', 'tsi-careers' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Status', 'tsi-careers' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Applications', 'tsi-careers' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Date', 'tsi-careers' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $jobs as $tsicar_job ) : ?>
							<?php
							$tsicar_id   = (int) $tsicar_job->ID;
							$tsicar_data = TSICAR_Jobs::get_data( $tsicar_job );
							$tsicar_edit = get_edit_post_link( $tsicar_id, 'raw' );
							$tsicar_del  = get_delete_post_link( $tsicar_id, '', false );
							$tsicar_apps = isset( $counts[ $tsicar_id ] ) ? (int) $counts[ $tsicar_id ] : 0;
							$tsicar_name = '' !== get_the_title( $tsicar_job ) ? get_the_title( $tsicar_job ) : __( '(no title)', 'tsi-careers' );

							if ( 'publish' === $tsicar_job->post_status ) {
								$tsicar_state = TSICAR_Jobs::state( $tsicar_job );
								$tsicar_label = $states[ $tsicar_state ];
							} else {
								$tsicar_state = 'closed';
								$status_obj   = get_post_status_object( $tsicar_job->post_status );
								$tsicar_label = $status_obj ? $status_obj->label : $tsicar_job->post_status;
							}
							?>
							<tr>
								<td>
									<strong>
										<?php if ( $tsicar_edit ) : ?>
											<a class="row-title" href="<?php echo esc_url( $tsicar_edit ); ?>"><?php echo esc_html( $tsicar_name ); ?></a>
										<?php else : ?>
											<?php echo esc_html( $tsicar_name ); ?>
										<?php endif; ?>
									</strong>
									<div class="row-actions visible">
										<?php if ( $tsicar_edit ) : ?>
											<a href="<?php echo esc_url( $tsicar_edit ); ?>"><?php esc_html_e( 'Edit', 'tsi-careers' ); ?></a>
										<?php endif; ?>
										<?php if ( $tsicar_edit && $tsicar_del ) : ?> | <?php endif; ?>
										<?php if ( $tsicar_del ) : ?>
											<a class="submitdelete" href="<?php echo esc_url( $tsicar_del ); ?>"><?php echo esc_html( EMPTY_TRASH_DAYS ? __( 'Trash', 'tsi-careers' ) : __( 'Delete permanently', 'tsi-careers' ) ); ?></a>
										<?php endif; ?>
									</div>
								</td>
								<td><?php echo esc_html( $tsicar_data['type_label'] ); ?></td>
								<td><?php echo esc_html( $tsicar_data['department'] ); ?></td>
								<td><span class="tsicar-badge tsicar-badge--<?php echo esc_attr( $tsicar_state ); ?>"><?php echo esc_html( $tsicar_label ); ?></span></td>
								<td>
									<?php if ( $tsicar_apps > 0 ) : ?>
										<a href="<?php echo esc_url( self::url( array( 'job_id' => $tsicar_id ) ) ); ?>"><?php echo esc_html( number_format_i18n( $tsicar_apps ) ); ?></a>
									<?php else : ?>
										0
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( mysql2date( get_option( 'date_format' ), $tsicar_job->post_date ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p class="description"><?php esc_html_e( 'Show your open positions on any page with the shortcode [tsi_careers].', 'tsi-careers' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Help tab.
	 */
	public function render_help() {
		?>
		<div class="tsicar-help-tab">
			<div class="tsicar-box">
				<h2><?php esc_html_e( 'Get started in four steps', 'tsi-careers' ); ?></h2>
				<ol>
					<li>
						<?php
						printf(
							/* translators: %s: link to the settings tab */
							esc_html__( 'Open the %s tab and set who receives applications, plus your logo and colours.', 'tsi-careers' ),
							'<a href="' . esc_url( self::url( array( 'tab' => 'settings' ) ) ) . '">' . esc_html__( 'Settings', 'tsi-careers' ) . '</a>'
						);
						?>
					</li>
					<li>
						<?php
						printf(
							/* translators: %s: link to the job openings list */
							esc_html__( 'Add your vacancies under %s. Fill in the details and set the status to Open.', 'tsi-careers' ),
							'<a href="' . esc_url( admin_url( 'post-new.php?post_type=' . TSICAR_Jobs::POST_TYPE ) ) . '">' . esc_html__( 'Job Openings', 'tsi-careers' ) . '</a>'
						);
						?>
					</li>
					<li><?php esc_html_e( 'Show the careers page on any page with the shortcode below, the TSI Careers block, or the Elementor widget.', 'tsi-careers' ); ?></li>
					<li><?php esc_html_e( 'Applications arrive by email with the CV attached, and are listed under the Applications tab so you can follow up.', 'tsi-careers' ); ?></li>
				</ol>
			</div>

			<div class="tsicar-box">
				<h2><?php esc_html_e( 'Shortcode', 'tsi-careers' ); ?></h2>
				<p><code>[tsi_careers]</code> &nbsp; <?php esc_html_e( 'shows all open positions and the application form.', 'tsi-careers' ); ?></p>
				<p><code>[tsi_careers type="freelance"]</code> &nbsp; <?php esc_html_e( 'shows only one type of position. The type is "staff" or "freelance".', 'tsi-careers' ); ?></p>
				<p><code>[tsi_careers max_width="800px"]</code> &nbsp; <?php esc_html_e( 'limits the width of the block.', 'tsi-careers' ); ?></p>
			</div>

			<div class="tsicar-box">
				<h2><?php esc_html_e( 'Good to know', 'tsi-careers' ); ?></h2>
				<ul class="tsicar-list">
					<li><?php esc_html_e( 'CV files are sent by email and are not kept on your website. Applicant details and the cover letter are stored in the Applications list.', 'tsi-careers' ); ?></li>
					<li><?php esc_html_e( 'A job closes automatically the day after its deadline, or immediately when you set its status to Closed.', 'tsi-careers' ); ?></li>
					<li><?php esc_html_e( 'You can change the look of the careers page by copying the files from the plugin templates folder to a folder named tsi-careers in your theme.', 'tsi-careers' ); ?></li>
					<li><?php esc_html_e( 'Applications contain personal data. Mention this in your privacy policy and select that page in the settings.', 'tsi-careers' ); ?></li>
				</ul>
			</div>
		</div>
		<?php
	}
}
