<?php
/**
 * Elementor widget: renders the careers widget.
 *
 * The widget name stays `tsi_careers`, so pages built with the older plugin
 * keep working.
 *
 * @package TSI_Careers
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TSICAR_Elementor_Widget extends \Elementor\Widget_Base {

	public function get_name() {
		return 'tsi_careers';
	}

	public function get_title() {
		return esc_html__( 'TSI Careers', 'tsi-careers' );
	}

	public function get_icon() {
		return 'eicon-person';
	}

	public function get_categories() {
		return array( 'general', 'basic' );
	}

	public function get_keywords() {
		return array( 'tsi', 'careers', 'jobs', 'hiring', 'vacancy', 'application' );
	}

	public function get_style_depends() {
		return array( 'tsicar-frontend' );
	}

	public function get_script_depends() {
		return array( 'tsicar-frontend' );
	}

	protected function register_controls() {
		$this->start_controls_section(
			'section_layout',
			array(
				'label' => esc_html__( 'Layout', 'tsi-careers' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'info_notice',
			array(
				'type'            => \Elementor\Controls_Manager::RAW_HTML,
				'raw'             => esc_html__( 'This widget lists your open jobs and the application form. Manage jobs, the notification email, logo and colours under Settings → TSI Careers in the admin menu.', 'tsi-careers' ),
				'content_classes' => 'elementor-panel-alert elementor-panel-alert-info',
			)
		);

		$options = array( 'all' => esc_html__( 'All positions', 'tsi-careers' ) );
		foreach ( TSICAR_Jobs::types() as $slug => $label ) {
			/* translators: %s: job type label */
			$options[ $slug ] = sprintf( esc_html__( '%s only', 'tsi-careers' ), $label );
		}

		$this->add_control(
			'job_type',
			array(
				'label'   => esc_html__( 'Show', 'tsi-careers' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'all',
				'options' => $options,
			)
		);

		$this->add_responsive_control(
			'max_width',
			array(
				'label'      => esc_html__( 'Maximum width', 'tsi-careers' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%' ),
				'range'      => array(
					'px' => array(
						'min'  => 400,
						'max'  => 1400,
						'step' => 10,
					),
					'%'  => array(
						'min' => 30,
						'max' => 100,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 1000,
				),
				'selectors'  => array(
					'{{WRAPPER}} .tsicar-wrap' => 'max-width: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	protected function render() {
		$settings = $this->get_settings_for_display();

		// Width is applied by Elementor's own stylesheet (see the control selectors).
		$type = ! empty( $settings['job_type'] ) ? sanitize_key( $settings['job_type'] ) : 'all';

		TSICAR_Frontend::display(
			array(
				'type'      => $type,
				'max_width' => '',
			)
		);
	}
}
