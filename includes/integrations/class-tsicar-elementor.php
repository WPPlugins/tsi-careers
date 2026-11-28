<?php
/**
 * Elementor integration. The widget class is only loaded when Elementor runs.
 *
 * @package TSI_Careers
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TSICAR_Elementor {

	public function __construct() {
		add_action( 'elementor/widgets/register', array( $this, 'register_widget' ) );
	}

	/**
	 * Register the widget.
	 *
	 * @param \Elementor\Widgets_Manager $widgets_manager Widgets manager.
	 */
	public function register_widget( $widgets_manager ) {
		require_once TSICAR_DIR . 'includes/integrations/class-tsicar-elementor-widget.php';
		$widgets_manager->register( new TSICAR_Elementor_Widget() );
	}
}
