<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 *
 * Data is only removed when "Remove all job openings, applications and
 * settings" is ticked in the plugin settings.
 *
 * @package TSI_Careers
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Clean up one site.
 */
function tsicar_uninstall_site() {
	global $wpdb;

	$settings = get_option( 'tsicar_settings', array() );
	if ( empty( $settings['delete_data'] ) ) {
		return;
	}

	// Job openings.
	$jobs = get_posts(
		array(
			'post_type'        => 'tsicar_job',
			'post_status'      => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ),
			'numberposts'      => -1,
			'fields'           => 'ids',
		)
	);
	foreach ( $jobs as $job_id ) {
		wp_delete_post( $job_id, true );
	}

	// Tables.
	$tables = array(
		$wpdb->prefix . 'tsicar_applications',
		$wpdb->prefix . 'tsicar_application_meta',
	);
	foreach ( $tables as $table ) {
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	// Options.
	$options = array(
		'tsicar_settings',
		'tsicar_db_version',
		'tsicar_legacy_imported',
	);
	foreach ( $options as $option ) {
		delete_option( $option );
	}

	// Rate-limit transients.
	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->esc_like( '_transient_tsicar_rl_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_tsicar_rl_' ) . '%'
		)
	);
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids' ) ) as $tsicar_site_id ) {
		switch_to_blog( $tsicar_site_id );
		tsicar_uninstall_site();
		restore_current_blog();
	}
} else {
	tsicar_uninstall_site();
}
