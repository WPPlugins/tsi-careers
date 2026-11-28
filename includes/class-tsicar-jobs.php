<?php
/**
 * Job openings: custom post type, details meta box, admin columns and the
 * queries used by the front end.
 *
 * Jobs are not public (no single pages) in the free version. A Pro add-on can
 * change that through the `tsicar_job_post_type_args` filter.
 *
 * @package TSI_Careers
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TSICAR_Jobs {

	const POST_TYPE = 'tsicar_job';

	public function __construct() {
		add_action( 'init', array( $this, 'register_post_type' ) );
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( $this, 'save_meta' ) );
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( $this, 'columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( $this, 'column_content' ), 10, 2 );
	}

	/**
	 * Available job types (slug => label).
	 *
	 * @return array
	 */
	public static function types() {
		$types = apply_filters(
			'tsicar_job_types',
			array(
				'staff'     => __( 'Staff', 'tsi-careers' ),
				'freelance' => __( 'Freelance', 'tsi-careers' ),
			)
		);
		return empty( $types ) ? array( 'staff' => __( 'Staff', 'tsi-careers' ) ) : $types;
	}

	public function register_post_type() {
		$labels = array(
			'name'               => __( 'Job Openings', 'tsi-careers' ),
			'singular_name'      => __( 'Job Opening', 'tsi-careers' ),
			'add_new'            => __( 'Add New Job', 'tsi-careers' ),
			'add_new_item'       => __( 'Add New Job Opening', 'tsi-careers' ),
			'edit_item'          => __( 'Edit Job Opening', 'tsi-careers' ),
			'new_item'           => __( 'New Job Opening', 'tsi-careers' ),
			'view_item'          => __( 'View Job Opening', 'tsi-careers' ),
			'all_items'          => __( 'Job Openings', 'tsi-careers' ),
			'search_items'       => __( 'Search Jobs', 'tsi-careers' ),
			'not_found'          => __( 'No job openings found. Click "Add New Job" to create your first vacancy.', 'tsi-careers' ),
			'not_found_in_trash' => __( 'No job openings found in the trash.', 'tsi-careers' ),
			'menu_name'          => __( 'Job Openings', 'tsi-careers' ),
		);

		$args = array(
			'labels'              => $labels,
			'public'              => false,
			'show_ui'             => true,
			'show_in_menu'        => false,
			'show_in_rest'        => false,
			'capability_type'     => 'post',
			'map_meta_cap'        => true,
			'hierarchical'        => false,
			'supports'            => array( 'title', 'editor', 'excerpt', 'page-attributes' ),
			'has_archive'         => false,
			'rewrite'             => false,
			'exclude_from_search' => true,
			'publicly_queryable'  => false,
		);

		/**
		 * Filter the job post type arguments.
		 *
		 * @param array $args Arguments for register_post_type().
		 */
		register_post_type( self::POST_TYPE, apply_filters( 'tsicar_job_post_type_args', $args ) );
	}

	/* ---------------------------------------------------------------
	 * Job data
	 * ------------------------------------------------------------- */

	/**
	 * Normalised job details.
	 *
	 * @param int|WP_Post $job Job.
	 * @return array
	 */
	public static function get_data( $job ) {
		$job   = get_post( $job );
		$id    = $job ? (int) $job->ID : 0;
		$types = self::types();
		$type  = (string) get_post_meta( $id, '_tsicar_type', true );
		if ( ! isset( $types[ $type ] ) ) {
			$type = (string) array_key_first( $types );
		}

		$data = array(
			'type'       => $type,
			'type_label' => $types[ $type ],
			'department' => (string) get_post_meta( $id, '_tsicar_department', true ),
			'location'   => (string) get_post_meta( $id, '_tsicar_location', true ),
			'remote'     => '1' === (string) get_post_meta( $id, '_tsicar_remote', true ),
			'salary'     => (string) get_post_meta( $id, '_tsicar_salary', true ),
			'deadline'   => (string) get_post_meta( $id, '_tsicar_deadline', true ),
			'status'     => 'closed' === get_post_meta( $id, '_tsicar_status', true ) ? 'closed' : 'open',
		);

		/**
		 * Filter the normalised job details.
		 *
		 * @param array   $data Job details.
		 * @param WP_Post $job  Job post.
		 */
		return apply_filters( 'tsicar_job_data', $data, $job );
	}

	/**
	 * Open, closed or expired (deadline passed).
	 *
	 * @param int|WP_Post $job Job.
	 * @return string
	 */
	public static function state( $job ) {
		$data = self::get_data( $job );
		if ( 'closed' === $data['status'] ) {
			return 'closed';
		}
		if ( '' !== $data['deadline'] && $data['deadline'] < wp_date( 'Y-m-d' ) ) {
			return 'expired';
		}
		return 'open';
	}

	/**
	 * Whether a job currently accepts applications.
	 *
	 * @param int|WP_Post $job Job.
	 * @return bool
	 */
	public static function is_open( $job ) {
		$job = get_post( $job );
		if ( ! $job || self::POST_TYPE !== $job->post_type || 'publish' !== $job->post_status ) {
			return false;
		}
		$open = 'open' === self::state( $job );

		/**
		 * Filter whether a job accepts applications.
		 *
		 * @param bool    $open Whether the job is open.
		 * @param WP_Post $job  Job post.
		 */
		return (bool) apply_filters( 'tsicar_job_is_open', $open, $job );
	}

	/**
	 * All jobs for the admin list (every status except trash).
	 *
	 * @return WP_Post[]
	 */
	public static function get_all() {
		return get_posts(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'numberposts' => (int) apply_filters( 'tsicar_admin_jobs_limit', 200 ),
				'orderby'     => array(
					'menu_order' => 'ASC',
					'date'       => 'DESC',
				),
			)
		);
	}

	/**
	 * Open jobs for the front end.
	 *
	 * @param string $type 'all' or a job type slug.
	 * @return WP_Post[]
	 */
	public static function get_open_jobs( $type = 'all' ) {
		$today = wp_date( 'Y-m-d' );

		$meta_query = array(
			'relation' => 'AND',
			array(
				'relation' => 'OR',
				array(
					'key'     => '_tsicar_status',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_tsicar_status',
					'value'   => 'closed',
					'compare' => '!=',
				),
			),
			array(
				'relation' => 'OR',
				array(
					'key'     => '_tsicar_deadline',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_tsicar_deadline',
					'value'   => '',
					'compare' => '=',
				),
				array(
					'key'     => '_tsicar_deadline',
					'value'   => $today,
					'compare' => '>=',
					'type'    => 'DATE',
				),
			),
		);

		if ( 'all' !== $type && isset( self::types()[ $type ] ) ) {
			$meta_query[] = array(
				'key'   => '_tsicar_type',
				'value' => $type,
			);
		}

		$query = new WP_Query(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => (int) apply_filters( 'tsicar_jobs_per_page', 100 ),
				'orderby'        => array(
					'menu_order' => 'ASC',
					'date'       => 'DESC',
				),
				'no_found_rows'  => true,
				'meta_query'     => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			)
		);

		/**
		 * Filter the open jobs shown on the front end.
		 *
		 * @param WP_Post[] $jobs Jobs.
		 * @param string    $type Requested type.
		 */
		return apply_filters( 'tsicar_open_jobs', $query->posts, $type );
	}

	/* ---------------------------------------------------------------
	 * Meta box
	 * ------------------------------------------------------------- */

	public function add_meta_box() {
		add_meta_box( 'tsicar_job_details', __( 'Job Details', 'tsi-careers' ), array( $this, 'render_meta_box' ), self::POST_TYPE, 'normal', 'high' );
	}

	public function render_meta_box( $post ) {
		wp_nonce_field( 'tsicar_save_job', 'tsicar_job_nonce' );
		$data = self::get_data( $post );
		?>
		<div class="tsicar-metabox">
			<div class="tsicar-metabox-row">
				<label for="tsicar_type"><?php esc_html_e( 'Type', 'tsi-careers' ); ?></label>
				<select name="tsicar_type" id="tsicar_type">
					<?php foreach ( self::types() as $slug => $label ) : ?>
						<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $data['type'], $slug ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<div class="tsicar-metabox-row">
				<label for="tsicar_department"><?php esc_html_e( 'Department / role area', 'tsi-careers' ); ?></label>
				<input type="text" name="tsicar_department" id="tsicar_department" value="<?php echo esc_attr( $data['department'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. Design, Sales, Support', 'tsi-careers' ); ?>" />
			</div>
			<div class="tsicar-metabox-row">
				<label for="tsicar_location"><?php esc_html_e( 'Location', 'tsi-careers' ); ?></label>
				<input type="text" name="tsicar_location" id="tsicar_location" value="<?php echo esc_attr( $data['location'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. Zürich, Switzerland', 'tsi-careers' ); ?>" />
			</div>
			<div class="tsicar-metabox-row">
				<span class="tsicar-metabox-label"><?php esc_html_e( 'Remote friendly', 'tsi-careers' ); ?></span>
				<label>
					<input type="checkbox" name="tsicar_remote" value="1" <?php checked( $data['remote'] ); ?> />
					<?php esc_html_e( 'This position can be done remotely', 'tsi-careers' ); ?>
				</label>
			</div>
			<div class="tsicar-metabox-row">
				<label for="tsicar_salary"><?php esc_html_e( 'Salary / rate indication', 'tsi-careers' ); ?></label>
				<input type="text" name="tsicar_salary" id="tsicar_salary" value="<?php echo esc_attr( $data['salary'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. Competitive, based on experience', 'tsi-careers' ); ?>" />
			</div>
			<div class="tsicar-metabox-row">
				<label for="tsicar_deadline"><?php esc_html_e( 'Application deadline', 'tsi-careers' ); ?></label>
				<input type="date" name="tsicar_deadline" id="tsicar_deadline" value="<?php echo esc_attr( $data['deadline'] ); ?>" />
			</div>
			<div class="tsicar-metabox-row">
				<label for="tsicar_status"><?php esc_html_e( 'Status', 'tsi-careers' ); ?></label>
				<select name="tsicar_status" id="tsicar_status">
					<option value="open" <?php selected( $data['status'], 'open' ); ?>><?php esc_html_e( 'Open: accepting applications', 'tsi-careers' ); ?></option>
					<option value="closed" <?php selected( $data['status'], 'closed' ); ?>><?php esc_html_e( 'Closed: hidden from the site', 'tsi-careers' ); ?></option>
				</select>
			</div>
			<p class="description"><?php esc_html_e( 'Use the editor above for the full description. The excerpt, if filled in, is used as the short teaser on the job card. A job closes automatically the day after its deadline.', 'tsi-careers' ); ?></p>
			<?php
			/**
			 * Fires at the end of the job details meta box.
			 *
			 * @param WP_Post $post Job post.
			 */
			do_action( 'tsicar_job_metabox_after', $post );
			?>
		</div>
		<?php
	}

	public function save_meta( $post_id ) {
		if ( ! isset( $_POST['tsicar_job_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tsicar_job_nonce'] ) ), 'tsicar_save_job' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$types = self::types();
		$type  = isset( $_POST['tsicar_type'] ) ? sanitize_key( wp_unslash( $_POST['tsicar_type'] ) ) : '';
		if ( ! isset( $types[ $type ] ) ) {
			$type = (string) array_key_first( $types );
		}
		update_post_meta( $post_id, '_tsicar_type', $type );

		$text_fields = array(
			'_tsicar_department' => 'tsicar_department',
			'_tsicar_location'   => 'tsicar_location',
			'_tsicar_salary'     => 'tsicar_salary',
		);
		foreach ( $text_fields as $meta_key => $field ) {
			$value = isset( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) : '';
			update_post_meta( $post_id, $meta_key, $value );
		}

		update_post_meta( $post_id, '_tsicar_remote', isset( $_POST['tsicar_remote'] ) ? '1' : '' );

		$deadline = isset( $_POST['tsicar_deadline'] ) ? sanitize_text_field( wp_unslash( $_POST['tsicar_deadline'] ) ) : '';
		$date     = DateTime::createFromFormat( 'Y-m-d', $deadline );
		if ( ! $date || $date->format( 'Y-m-d' ) !== $deadline ) {
			$deadline = '';
		}
		update_post_meta( $post_id, '_tsicar_deadline', $deadline );

		$status = isset( $_POST['tsicar_status'] ) ? sanitize_key( wp_unslash( $_POST['tsicar_status'] ) ) : 'open';
		update_post_meta( $post_id, '_tsicar_status', 'closed' === $status ? 'closed' : 'open' );

		/**
		 * Fires after the core job details were saved. Nonce and capability
		 * checks have already passed.
		 *
		 * @param int $post_id Job post ID.
		 */
		do_action( 'tsicar_job_saved', $post_id );
	}

	/* ---------------------------------------------------------------
	 * Admin list columns
	 * ------------------------------------------------------------- */

	public function columns( $columns ) {
		$new = array();
		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'title' === $key ) {
				$new['tsicar_type']       = __( 'Type', 'tsi-careers' );
				$new['tsicar_department'] = __( 'Department', 'tsi-careers' );
				$new['tsicar_state']      = __( 'Status', 'tsi-careers' );
				$new['tsicar_apps']       = __( 'Applications', 'tsi-careers' );
			}
		}
		return $new;
	}

	public function column_content( $column, $post_id ) {
		$data = self::get_data( $post_id );

		if ( 'tsicar_type' === $column ) {
			echo esc_html( $data['type_label'] );
		} elseif ( 'tsicar_department' === $column ) {
			echo esc_html( $data['department'] );
		} elseif ( 'tsicar_state' === $column ) {
			$state  = self::state( $post_id );
			$labels = array(
				'open'    => __( 'Open', 'tsi-careers' ),
				'closed'  => __( 'Closed', 'tsi-careers' ),
				'expired' => __( 'Expired', 'tsi-careers' ),
			);
			echo '<span class="tsicar-badge tsicar-badge--' . esc_attr( $state ) . '">' . esc_html( $labels[ $state ] ) . '</span>';
		} elseif ( 'tsicar_apps' === $column ) {
			$counts = TSICAR_Applications::counts_by_job();
			$count  = isset( $counts[ $post_id ] ) ? (int) $counts[ $post_id ] : 0;
			if ( $count > 0 ) {
				$url = TSICAR_Admin::url( array( 'job_id' => $post_id ) );
				echo '<a href="' . esc_url( $url ) . '">' . esc_html( number_format_i18n( $count ) ) . '</a>';
			} else {
				echo '0';
			}
		}
	}
}
