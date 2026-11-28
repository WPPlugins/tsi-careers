<?php
/**
 * Applications data layer. Everything that touches the application tables
 * goes through this class, so storage can evolve without touching the UI.
 *
 * Two tables:
 *  - tsicar_applications:     one row per application (core fields).
 *  - tsicar_application_meta: key/value rows for anything else (consent
 *    record, custom answers, notes, ratings, stored files ...).
 *
 * @package TSI_Careers
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TSICAR_Applications {

	/**
	 * Cached applications-per-job counts.
	 *
	 * @var array|null
	 */
	private static $job_counts = null;

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'tsicar_applications';
	}

	public static function meta_table() {
		global $wpdb;
		return $wpdb->prefix . 'tsicar_application_meta';
	}

	/**
	 * Application statuses (slug => label).
	 *
	 * @return array
	 */
	public static function statuses() {
		return apply_filters(
			'tsicar_application_statuses',
			array(
				'new'       => __( 'New', 'tsi-careers' ),
				'reviewing' => __( 'Reviewing', 'tsi-careers' ),
				'interview' => __( 'Interview', 'tsi-careers' ),
				'hired'     => __( 'Hired', 'tsi-careers' ),
				'rejected'  => __( 'Rejected', 'tsi-careers' ),
				'archived'  => __( 'Archived', 'tsi-careers' ),
			)
		);
	}

	/**
	 * Columns that can be written on insert. Anything else goes to meta.
	 *
	 * @return string[]
	 */
	public static function columns() {
		return array(
			'job_id',
			'job_title',
			'job_type',
			'full_name',
			'email',
			'phone',
			'country',
			'location',
			'linkedin_url',
			'portfolio_url',
			'experience',
			'availability',
			'rate_expectation',
			'cover_letter',
			'attachments',
			'status',
		);
	}

	/* ---------------------------------------------------------------
	 * Create / read
	 * ------------------------------------------------------------- */

	/**
	 * Insert an application.
	 *
	 * @param array $data Column => value. Unknown keys are ignored.
	 * @return int|WP_Error New application ID.
	 */
	public static function insert( array $data ) {
		global $wpdb;

		$row = array_intersect_key( $data, array_flip( self::columns() ) );

		if ( empty( $row['full_name'] ) || empty( $row['email'] ) ) {
			return new WP_Error( 'tsicar_invalid', __( 'An application needs a name and an email address.', 'tsi-careers' ) );
		}

		$statuses      = self::statuses();
		$row['status'] = ( isset( $row['status'] ) && isset( $statuses[ $row['status'] ] ) ) ? $row['status'] : 'new';
		$row['job_id'] = empty( $row['job_id'] ) ? null : (int) $row['job_id'];

		$created           = ( isset( $data['created_at'] ) && is_string( $data['created_at'] ) && preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $data['created_at'] ) ) ? $data['created_at'] : current_time( 'mysql', true );
		$row['created_at'] = $created;

		/**
		 * Filter the row before it is inserted.
		 *
		 * @param array $row  Row to insert.
		 * @param array $data Original data.
		 */
		$row = apply_filters( 'tsicar_application_row', $row, $data );

		$inserted = $wpdb->insert( self::table(), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
		if ( false === $inserted ) {
			return new WP_Error( 'tsicar_db', __( 'The application could not be saved.', 'tsi-careers' ) );
		}

		self::$job_counts = null;
		return (int) $wpdb->insert_id;
	}

	/**
	 * Get one application.
	 *
	 * @param int $id Application ID.
	 * @return array|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$table = self::table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return $row ? $row : null;
	}

	/**
	 * Query applications.
	 *
	 * @param array $args status, job_id, search, orderby, order, per_page, paged.
	 * @return array { items: array[], total: int }
	 */
	public static function query( $args = array() ) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'status'   => '',
				'job_id'   => 0,
				'search'   => '',
				'orderby'  => 'created_at',
				'order'    => 'DESC',
				'per_page' => 20,
				'paged'    => 1,
			)
		);

		$table  = self::table();
		$where  = array();
		$params = array();

		if ( '' !== $args['status'] ) {
			$where[]  = 'status = %s';
			$params[] = $args['status'];
		}
		if ( ! empty( $args['job_id'] ) ) {
			$where[]  = 'job_id = %d';
			$params[] = (int) $args['job_id'];
		}
		if ( '' !== $args['search'] ) {
			$like     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[]  = '(full_name LIKE %s OR email LIKE %s OR job_title LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$where_sql = $where ? 'WHERE ' . implode( ' AND ', $where ) : '';

		$orderby = in_array( $args['orderby'], array( 'id', 'full_name', 'job_title', 'status', 'created_at' ), true ) ? $args['orderby'] : 'created_at';
		$order   = 'ASC' === strtoupper( (string) $args['order'] ) ? 'ASC' : 'DESC';
		$tie     = 'id' === $orderby ? '' : ', id DESC';

		$per_page = max( 1, (int) $args['per_page'] );
		$offset   = ( max( 1, (int) $args['paged'] ) - 1 ) * $per_page;

		$count_sql = "SELECT COUNT(*) FROM {$table} {$where_sql}";
		$list_sql  = "SELECT * FROM {$table} {$where_sql} ORDER BY {$orderby} {$order}{$tie} LIMIT %d OFFSET %d";

		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$total = (int) ( $params ? $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) : $wpdb->get_var( $count_sql ) );
		$items = $wpdb->get_results( $wpdb->prepare( $list_sql, array_merge( $params, array( $per_page, $offset ) ) ), ARRAY_A );
		// phpcs:enable

		return array(
			'items' => is_array( $items ) ? $items : array(),
			'total' => $total,
		);
	}

	/**
	 * Number of applications per status.
	 *
	 * @return int[] status => count
	 */
	public static function count_by_status() {
		global $wpdb;
		$table = self::table();
		$rows  = $wpdb->get_results( "SELECT status, COUNT(*) AS total FROM {$table} GROUP BY status", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter

		$counts = array();
		foreach ( (array) $rows as $row ) {
			$counts[ $row['status'] ] = (int) $row['total'];
		}
		return $counts;
	}

	/**
	 * Number of applications per job (job ID => count).
	 *
	 * @return int[]
	 */
	public static function counts_by_job() {
		global $wpdb;

		if ( null === self::$job_counts ) {
			$table = self::table();
			$rows  = $wpdb->get_results( "SELECT job_id, COUNT(*) AS total FROM {$table} WHERE job_id IS NOT NULL GROUP BY job_id", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter

			self::$job_counts = array();
			foreach ( (array) $rows as $row ) {
				self::$job_counts[ (int) $row['job_id'] ] = (int) $row['total'];
			}
		}
		return self::$job_counts;
	}

	/* ---------------------------------------------------------------
	 * Update / delete
	 * ------------------------------------------------------------- */

	/**
	 * Change the status of an application.
	 *
	 * @param int    $id     Application ID.
	 * @param string $status New status slug.
	 * @return bool
	 */
	public static function update_status( $id, $status ) {
		global $wpdb;

		$statuses = self::statuses();
		$row      = self::get( $id );
		if ( ! $row || ! isset( $statuses[ $status ] ) ) {
			return false;
		}
		if ( $row['status'] === $status ) {
			return true;
		}

		$updated = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
			self::table(),
			array(
				'status'     => $status,
				'updated_at' => current_time( 'mysql', true ),
			),
			array( 'id' => (int) $id ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		if ( false === $updated ) {
			return false;
		}

		/**
		 * Fires after an application status changed.
		 *
		 * @param int    $id         Application ID.
		 * @param string $status     New status.
		 * @param string $old_status Previous status.
		 */
		do_action( 'tsicar_application_status_changed', (int) $id, $status, $row['status'] );
		return true;
	}

	/**
	 * Delete an application and its meta.
	 *
	 * @param int $id Application ID.
	 * @return bool
	 */
	public static function delete( $id ) {
		global $wpdb;

		$id = (int) $id;
		if ( ! self::get( $id ) ) {
			return false;
		}

		/**
		 * Fires before an application is deleted. Remove stored files here.
		 *
		 * @param int $id Application ID.
		 */
		do_action( 'tsicar_before_delete_application', $id );

		$wpdb->delete( self::meta_table(), array( 'application_id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$deleted = $wpdb->delete( self::table(), array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter

		self::$job_counts = null;
		return (bool) $deleted;
	}

	/* ---------------------------------------------------------------
	 * Meta (values are stored as JSON, never as PHP-serialised data)
	 * ------------------------------------------------------------- */

	/**
	 * Read a meta value.
	 *
	 * @param int    $id      Application ID.
	 * @param string $key     Meta key.
	 * @param mixed  $default Value when the key does not exist.
	 * @return mixed
	 */
	public static function get_meta( $id, $key, $default = '' ) {
		global $wpdb;
		$table = self::meta_table();
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$table} WHERE application_id = %d AND meta_key = %s ORDER BY meta_id DESC LIMIT 1", (int) $id, $key ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return null === $value ? $default : json_decode( $value, true );
	}

	/**
	 * All meta of an application.
	 *
	 * @param int $id Application ID.
	 * @return array key => value
	 */
	public static function get_all_meta( $id ) {
		global $wpdb;
		$table = self::meta_table();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$table} WHERE application_id = %d ORDER BY meta_id ASC", (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter

		$meta = array();
		foreach ( (array) $rows as $row ) {
			$meta[ $row['meta_key'] ] = json_decode( $row['meta_value'], true );
		}
		return $meta;
	}

	/**
	 * Create or replace a meta value.
	 *
	 * @param int    $id    Application ID.
	 * @param string $key   Meta key.
	 * @param mixed  $value Any JSON-encodable value.
	 */
	public static function update_meta( $id, $key, $value ) {
		global $wpdb;

		self::delete_meta( $id, $key );
		// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- own indexed table, not postmeta.
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
			self::meta_table(),
			array(
				'application_id' => (int) $id,
				'meta_key'       => (string) $key,
				'meta_value'     => wp_json_encode( $value ),
			),
			array( '%d', '%s', '%s' )
		);
		// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
	}

	public static function delete_meta( $id, $key ) {
		global $wpdb;
		$wpdb->delete( self::meta_table(), array( 'application_id' => (int) $id, 'meta_key' => (string) $key ), array( '%d', '%s' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}

	/* ---------------------------------------------------------------
	 * Helpers
	 * ------------------------------------------------------------- */

	/**
	 * File names stored with an application.
	 *
	 * @param array $row Application row.
	 * @return string[]
	 */
	public static function attachment_names( $row ) {
		$names = ! empty( $row['attachments'] ) ? json_decode( $row['attachments'], true ) : array();
		return is_array( $names ) ? array_map( 'strval', $names ) : array();
	}

	/**
	 * Human label for a stored job type slug.
	 *
	 * @param string $type Slug.
	 * @return string
	 */
	public static function type_label( $type ) {
		$types = TSICAR_Jobs::types();
		return isset( $types[ $type ] ) ? $types[ $type ] : (string) $type;
	}
}
