<?php
/**
 * Import of data left by the older "TSI Careers - Hiring" plugin (1.0.x / 1.1.x).
 *
 * The import only COPIES. The old plugin's job openings, applications and options are
 * never changed or removed, so going back to the old plugin always works. Nothing is
 * imported automatically: an administrator has to click the Import button.
 *
 * @package TSI_Careers
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TSICAR_Legacy {

	/**
	 * Option that remembers a finished import.
	 */
	const FLAG = 'tsicar_legacy_imported';

	/**
	 * Cached result of detect().
	 *
	 * @var array|false|null
	 */
	private static $found = null;

	public function __construct() {
		add_action( 'admin_post_tsicar_import_legacy', array( $this, 'handle_import' ) );
	}

	/**
	 * Name of the old applications table.
	 *
	 * @return string
	 */
	private static function old_table() {
		global $wpdb;
		return $wpdb->prefix . 'tsi_c_applications';
	}

	private static function old_table_exists() {
		global $wpdb;
		$table = self::old_table();
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-time check; caching does not apply.
	}

	/**
	 * What the old plugin left behind, or false when there is nothing to import.
	 *
	 * @return array|false jobs, applications.
	 */
	public static function detect() {
		global $wpdb;

		if ( null !== self::$found ) {
			return self::$found;
		}
		self::$found = false;

		if ( get_option( self::FLAG ) ) {
			return self::$found;
		}

		// The old post type is not registered any more, so ask the database through WP_Query.
		$query = new WP_Query(
			array(
				'post_type'      => 'tsi_job',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		$jobs  = (int) $query->found_posts;

		$apps = 0;
		if ( self::old_table_exists() ) {
			$table = self::old_table();
			$apps  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is $wpdb->prefix plus a literal.
		}

		if ( $jobs > 0 || $apps > 0 ) {
			self::$found = array(
				'jobs'         => $jobs,
				'applications' => $apps,
			);
		}
		return self::$found;
	}

	/**
	 * Notices for the TSI Careers page: the import offer, or the result of an import.
	 */
	public static function render_notice() {
		if ( ! current_user_can( TSICAR_Admin::cap( 'settings' ) ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		if ( isset( $_GET['tsicar_imported'] ) ) {
			$jobs = isset( $_GET['jobs'] ) ? absint( $_GET['jobs'] ) : 0;
			$apps = isset( $_GET['count'] ) ? absint( $_GET['count'] ) : 0;
			// phpcs:enable
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(
				sprintf(
					/* translators: 1: number of job openings, 2: number of applications */
					__( 'Import finished: %1$d job openings and %2$d applications were copied. The data of the old plugin was not changed.', 'tsi-careers' ),
					$jobs,
					$apps
				)
			) . '</p></div>';
			return;
		}

		$found = self::detect();
		if ( ! $found ) {
			return;
		}
		?>
		<div class="notice notice-info tsicar-import">
			<p><strong><?php esc_html_e( 'Data from the older "TSI Careers - Hiring" plugin was found.', 'tsi-careers' ); ?></strong></p>
			<p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: number of job openings, 2: number of applications */
						__( '%1$d job openings and %2$d applications can be copied into this plugin. Importing only makes a copy: the old data stays exactly as it is, so you can always go back to the old plugin.', 'tsi-careers' ),
						$found['jobs'],
						$found['applications']
					)
				);
				?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="tsicar_import_legacy" />
				<?php wp_nonce_field( 'tsicar_import_legacy' ); ?>
				<p><?php submit_button( __( 'Import data now', 'tsi-careers' ), 'primary', 'submit', false ); ?></p>
			</form>
		</div>
		<?php
	}

	public function handle_import() {
		check_admin_referer( 'tsicar_import_legacy' );
		if ( ! current_user_can( TSICAR_Admin::cap( 'settings' ) ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'tsi-careers' ) );
		}

		// Already imported: nothing to do (and no misleading "0 copied" message).
		if ( get_option( self::FLAG ) ) {
			wp_safe_redirect( TSICAR_Admin::url() );
			exit;
		}

		$result = self::import();

		wp_safe_redirect(
			TSICAR_Admin::url(
				array(
					'tsicar_imported' => 1,
					'jobs'            => $result['jobs'],
					'count'           => $result['applications'],
				)
			)
		);
		exit;
	}

	/**
	 * Copy settings, job openings and applications. The old data is only read.
	 *
	 * @return array jobs, applications, settings (number of items copied).
	 */
	public static function import() {
		global $wpdb;

		$result = array(
			'jobs'         => 0,
			'applications' => 0,
			'settings'     => 0,
		);

		// An import runs only once, so pressing the button twice cannot create duplicates.
		if ( get_option( self::FLAG ) ) {
			return $result;
		}

		// 1. Settings.
		$setting_map = array(
			'tsi_c_to_email'           => 'notify_email',
			'tsi_c_agency_name'        => 'company_name',
			'tsi_c_logo_id'            => 'logo_id',
			'tsi_c_primary_color'      => 'primary_color',
			'tsi_c_hover_color'        => 'hover_color',
			'tsi_c_allowed_country'    => 'allowed_country',
			'tsi_c_allowed_phone_code' => 'allowed_phone_code',
		);
		$values      = array();
		foreach ( $setting_map as $old => $new ) {
			$value = get_option( $old );
			if ( false !== $value ) {
				$values[ $new ] = $value;
			}
		}
		if ( $values ) {
			TSICAR_Settings::update( $values );
			$result['settings'] = count( $values );
		}

		// 2. Job openings: new posts, the old ones are left alone.
		$meta_map = array(
			'_tsi_job_type'       => '_tsicar_type',
			'_tsi_job_department' => '_tsicar_department',
			'_tsi_job_location'   => '_tsicar_location',
			'_tsi_job_remote'     => '_tsicar_remote',
			'_tsi_job_salary'     => '_tsicar_salary',
			'_tsi_job_deadline'   => '_tsicar_deadline',
			'_tsi_job_status'     => '_tsicar_status',
		);
		$job_map  = array();
		$old_jobs = get_posts(
			array(
				'post_type'   => 'tsi_job',
				'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'numberposts' => -1,
				'orderby'     => 'ID',
				'order'       => 'ASC',
			)
		);
		foreach ( $old_jobs as $job ) {
			$new_id = wp_insert_post(
				wp_slash(
					array(
						'post_type'     => TSICAR_Jobs::POST_TYPE,
						'post_title'    => $job->post_title,
						'post_content'  => $job->post_content,
						'post_excerpt'  => $job->post_excerpt,
						'post_status'   => $job->post_status,
						'post_date'     => $job->post_date,
						'post_date_gmt' => $job->post_date_gmt,
						'menu_order'    => $job->menu_order,
					)
				),
				true
			);
			if ( is_wp_error( $new_id ) || ! $new_id ) {
				continue;
			}
			foreach ( $meta_map as $old => $new ) {
				$value = get_post_meta( $job->ID, $old, true );
				if ( '' !== $value && false !== $value ) {
					update_post_meta( $new_id, $new, wp_slash( $value ) );
				}
			}
			update_post_meta( $new_id, '_tsicar_legacy_id', (int) $job->ID );
			$job_map[ (int) $job->ID ] = (int) $new_id;
			++$result['jobs'];
		}

		// 3. Applications: copied into the new table, linked to the new job posts.
		if ( self::old_table_exists() ) {
			$table = self::old_table();
			$rows  = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id ASC", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is $wpdb->prefix plus a literal.

			foreach ( (array) $rows as $row ) {
				$data           = array_intersect_key( $row, array_flip( TSICAR_Applications::columns() ) );
				$old_job        = isset( $row['job_id'] ) ? (int) $row['job_id'] : 0;
				$data['job_id'] = isset( $job_map[ $old_job ] ) ? $job_map[ $old_job ] : 0;
				if ( isset( $row['created_at'] ) ) {
					$data['created_at'] = $row['created_at'];
				}

				$id = TSICAR_Applications::insert( $data );
				if ( ! is_wp_error( $id ) ) {
					TSICAR_Applications::update_meta( $id, 'legacy_id', (int) $row['id'] );
					++$result['applications'];
				}
			}
		}

		update_option(
			self::FLAG,
			array(
				'time'         => time(),
				'jobs'         => $result['jobs'],
				'applications' => $result['applications'],
			),
			false
		);
		self::$found = false;

		return $result;
	}
}
