<?php
/**
 * Applications list table (search, status views, sorting, bulk actions).
 *
 * Loaded on demand, after WP_List_Table is available.
 *
 * @package TSI_Careers
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TSICAR_Applications_List_Table extends WP_List_Table {

	const PER_PAGE = 20;

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'application',
				'plural'   => 'applications',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Current filters from the request.
	 *
	 * @return array status, job_id, search
	 */
	public static function filters() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		if ( ! isset( TSICAR_Applications::statuses()[ $status ] ) ) {
			$status = '';
		}
		return array(
			'status' => $status,
			'job_id' => isset( $_GET['job_id'] ) ? absint( $_GET['job_id'] ) : 0,
			'search' => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
		);
		// phpcs:enable
	}

	public function get_columns() {
		return array(
			'cb'         => '<input type="checkbox" />',
			'full_name'  => __( 'Applicant', 'tsi-careers' ),
			'job_title'  => __( 'Position', 'tsi-careers' ),
			'status'     => __( 'Status', 'tsi-careers' ),
			'created_at' => __( 'Received', 'tsi-careers' ),
		);
	}

	protected function get_sortable_columns() {
		return array(
			'full_name'  => array( 'full_name', false ),
			'job_title'  => array( 'job_title', false ),
			'status'     => array( 'status', false ),
			'created_at' => array( 'created_at', true ),
		);
	}

	protected function get_bulk_actions() {
		$actions = array( 'delete' => __( 'Delete', 'tsi-careers' ) );
		foreach ( TSICAR_Applications::statuses() as $slug => $label ) {
			/* translators: %s: status label */
			$actions[ 'status_' . $slug ] = sprintf( __( 'Mark as %s', 'tsi-careers' ), $label );
		}
		return $actions;
	}

	protected function get_views() {
		$counts  = TSICAR_Applications::count_by_status();
		$current = self::filters()['status'];
		$base    = TSICAR_Admin::url();
		$views   = array();

		$views['all'] = sprintf(
			'<a href="%s"%s>%s <span class="count">(%d)</span></a>',
			esc_url( $base ),
			'' === $current ? ' class="current" aria-current="page"' : '',
			esc_html__( 'All', 'tsi-careers' ),
			array_sum( $counts )
		);

		foreach ( TSICAR_Applications::statuses() as $slug => $label ) {
			$views[ $slug ] = sprintf(
				'<a href="%s"%s>%s <span class="count">(%d)</span></a>',
				esc_url( add_query_arg( 'status', $slug, $base ) ),
				$current === $slug ? ' class="current" aria-current="page"' : '',
				esc_html( $label ),
				isset( $counts[ $slug ] ) ? (int) $counts[ $slug ] : 0
			);
		}
		return $views;
	}

	public function no_items() {
		esc_html_e( 'No applications yet. They appear here as soon as someone applies.', 'tsi-careers' );
	}

	public function prepare_items() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only sorting.
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'created_at';
		$order   = ( isset( $_GET['order'] ) && 'asc' === strtolower( sanitize_key( wp_unslash( $_GET['order'] ) ) ) ) ? 'ASC' : 'DESC';
		// phpcs:enable

		$result = TSICAR_Applications::query(
			array_merge(
				self::filters(),
				array(
					'orderby'  => $orderby,
					'order'    => $order,
					'per_page' => self::PER_PAGE,
					'paged'    => $this->get_pagenum(),
				)
			)
		);

		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns() );
		$this->items           = $result['items'];
		$this->set_pagination_args(
			array(
				'total_items' => $result['total'],
				'per_page'    => self::PER_PAGE,
			)
		);
	}

	protected function column_cb( $item ) {
		return '<input type="checkbox" name="application[]" value="' . (int) $item['id'] . '" />';
	}

	protected function column_full_name( $item ) {
		$id       = (int) $item['id'];
		$view_url = TSICAR_Admin::url( array( 'application' => $id ) );
		$delete   = wp_nonce_url(
			add_query_arg(
				array(
					'action'      => 'tsicar_delete_application',
					'application' => $id,
				),
				admin_url( 'admin-post.php' )
			),
			'tsicar_delete_' . $id
		);

		$actions = array(
			'view'   => '<a href="' . esc_url( $view_url ) . '">' . esc_html__( 'View', 'tsi-careers' ) . '</a>',
			'delete' => '<a href="' . esc_url( $delete ) . '" class="submitdelete" data-tsicar-confirm>' . esc_html__( 'Delete', 'tsi-careers' ) . '</a>',
		);

		return '<strong><a class="row-title" href="' . esc_url( $view_url ) . '">' . esc_html( $item['full_name'] ) . '</a></strong><br><span class="tsicar-muted">' . esc_html( $item['email'] ) . '</span>' . $this->row_actions( $actions );
	}

	protected function column_job_title( $item ) {
		if ( '' === (string) $item['job_title'] ) {
			return '<span class="tsicar-muted">' . esc_html__( 'General application', 'tsi-careers' ) . '</span>';
		}
		$out = esc_html( $item['job_title'] );
		if ( ! empty( $item['job_type'] ) ) {
			$out .= '<br><span class="tsicar-muted">' . esc_html( TSICAR_Applications::type_label( $item['job_type'] ) ) . '</span>';
		}
		return $out;
	}

	protected function column_status( $item ) {
		return TSICAR_Applications_Page::status_badge( $item['status'] );
	}

	protected function column_created_at( $item ) {
		return esc_html( TSICAR_Applications_Page::format_date( $item['created_at'] ) );
	}

	protected function column_default( $item, $column_name ) {
		return isset( $item[ $column_name ] ) ? esc_html( (string) $item[ $column_name ] ) : '';
	}
}
