<?php
/**
 * Install and upgrade routines: database tables and default settings.
 * Nothing else happens on activation: data from the older "TSI Careers - Hiring"
 * plugin is only copied when an administrator clicks Import (see TSICAR_Legacy).
 *
 * @package TSI_Careers
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TSICAR_Install {

	/**
	 * Bump when the database schema changes.
	 */
	const DB_VERSION = '1';

	/**
	 * Activation hook.
	 */
	public static function activate() {
		require_once TSICAR_DIR . 'includes/class-tsicar-settings.php';
		self::install();
	}

	/**
	 * Run the installer when the stored schema version is out of date.
	 */
	public static function maybe_upgrade() {
		if ( self::DB_VERSION !== get_option( 'tsicar_db_version' ) ) {
			self::install();
		}
	}

	private static function install() {
		self::create_tables();

		if ( false === get_option( TSICAR_Settings::OPTION ) ) {
			add_option( TSICAR_Settings::OPTION, TSICAR_Settings::defaults() );
		}

		update_option( 'tsicar_db_version', self::DB_VERSION );
	}

	private static function create_tables() {
		global $wpdb;

		$charset = $wpdb->get_charset_collate();
		$apps    = $wpdb->prefix . 'tsicar_applications';
		$meta    = $wpdb->prefix . 'tsicar_application_meta';

		$sql_apps = "CREATE TABLE {$apps} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  job_id bigint(20) unsigned DEFAULT NULL,
  job_title varchar(255) DEFAULT NULL,
  job_type varchar(50) DEFAULT NULL,
  full_name varchar(255) NOT NULL,
  email varchar(255) NOT NULL,
  phone varchar(50) DEFAULT NULL,
  country varchar(255) DEFAULT NULL,
  location varchar(255) DEFAULT NULL,
  linkedin_url varchar(500) DEFAULT NULL,
  portfolio_url varchar(500) DEFAULT NULL,
  experience varchar(100) DEFAULT NULL,
  availability varchar(100) DEFAULT NULL,
  rate_expectation varchar(100) DEFAULT NULL,
  cover_letter text,
  attachments text,
  status varchar(50) NOT NULL DEFAULT 'new',
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY job_id (job_id),
  KEY status (status),
  KEY email (email(100)),
  KEY created_at (created_at)
) {$charset};";

		$sql_meta = "CREATE TABLE {$meta} (
  meta_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  application_id bigint(20) unsigned NOT NULL,
  meta_key varchar(191) NOT NULL,
  meta_value longtext,
  PRIMARY KEY  (meta_id),
  KEY application_id (application_id),
  KEY meta_key (meta_key)
) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql_apps );
		dbDelta( $sql_meta );
	}
}
