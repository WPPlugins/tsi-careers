<?php
/**
 * Plugin Name:       TSI Careers – Job Openings & Application Form
 * Plugin URI:        https://tsidigitalsolution.com/tsi-careers
 * Description:       Publish your open positions and collect job applications on your own site. Staff or freelance roles, a branded application form, CV uploads and a simple applicant inbox. Works with a shortcode, a block and Elementor.
 * Version:           1.2.6
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            TSI Digital Solution
 * Author URI:        https://tsidigitalsolution.com
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       tsi-careers
 * Domain Path:       /languages
 *
 * @package TSI_Careers
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TSICAR_VERSION', '1.2.6' );
define( 'TSICAR_FILE', __FILE__ );
define( 'TSICAR_DIR', plugin_dir_path( __FILE__ ) );
define( 'TSICAR_URL', plugin_dir_url( __FILE__ ) );
define( 'TSICAR_BASENAME', plugin_basename( __FILE__ ) );

require_once TSICAR_DIR . 'includes/class-tsicar-install.php';
register_activation_hook( __FILE__, array( 'TSICAR_Install', 'activate' ) );

/**
 * Boot the plugin once all plugins are loaded.
 *
 * Other TSI plugins (for example a future Pro add-on) should hook into
 * the `tsicar_loaded` action, which fires at the end of the boot.
 */
function tsicar_boot() {
	// The old internal "TSI Careers - Hiring" build must not run next to this one.
	if ( defined( 'TSI_C_VERSION' ) ) {
		add_action( 'admin_notices', 'tsicar_legacy_notice' );
		return;
	}

	require_once TSICAR_DIR . 'includes/class-tsicar-plugin.php';
	TSICAR_Plugin::instance();
}
add_action( 'plugins_loaded', 'tsicar_boot' );

/**
 * Tell the admin to deactivate the old build.
 */
function tsicar_legacy_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-warning"><p>' . esc_html__( 'TSI Careers cannot start while the older "TSI Careers - Hiring" plugin is active. Deactivate the old plugin, then use the Import button on Settings → TSI Careers. Your old data is not changed.', 'tsi-careers' ) . '</p></div>';
}
