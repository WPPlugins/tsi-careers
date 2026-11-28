<?php
/**
 * Plugin bootstrap: loads every component once.
 *
 * @package TSI_Careers
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class TSICAR_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var TSICAR_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get the plugin instance.
	 *
	 * @return TSICAR_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->includes();

		// Create or update tables on every site that runs the plugin.
		TSICAR_Install::maybe_upgrade();

		TSICAR_Settings::init();
		new TSICAR_Jobs();
		TSICAR_Frontend::init();
		new TSICAR_Submission();
		new TSICAR_Block();
		new TSICAR_Elementor();

		if ( is_admin() ) {
			new TSICAR_Admin();
		}

		/**
		 * Fires when TSI Careers is fully loaded.
		 *
		 * Add-ons should register their hooks here.
		 *
		 * @param TSICAR_Plugin $plugin The plugin instance.
		 */
		do_action( 'tsicar_loaded', $this );
	}

	/**
	 * Load class files.
	 */
	private function includes() {
		$files = array(
			'class-tsicar-settings.php',
			'class-tsicar-jobs.php',
			'class-tsicar-applications.php',
			'class-tsicar-fields.php',
			'class-tsicar-spam.php',
			'class-tsicar-mailer.php',
			'class-tsicar-submission.php',
			'class-tsicar-frontend.php',
			'class-tsicar-block.php',
			'integrations/class-tsicar-elementor.php',
		);

		foreach ( $files as $file ) {
			require_once TSICAR_DIR . 'includes/' . $file;
		}

		if ( is_admin() ) {
			require_once TSICAR_DIR . 'includes/admin/class-tsicar-admin.php';
			require_once TSICAR_DIR . 'includes/admin/class-tsicar-settings-page.php';
			require_once TSICAR_DIR . 'includes/admin/class-tsicar-applications-page.php';
			require_once TSICAR_DIR . 'includes/admin/class-tsicar-legacy.php';
		}
	}
}
