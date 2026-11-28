<?php
/**
 * Gutenberg block. It is rendered on the server by the same renderer as the
 * shortcode, so there is nothing to build or compile.
 *
 * @package TSI_Careers
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TSICAR_Block {

	public function __construct() {
		add_action( 'init', array( $this, 'register' ) );
	}

	public function register() {
		register_block_type(
			TSICAR_DIR . 'blocks/jobs',
			array( 'render_callback' => array( $this, 'render' ) )
		);
	}

	/**
	 * Render the block on the front end and in the editor preview.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public function render( $attributes ) {
		return TSICAR_Frontend::render(
			array(
				'type'      => isset( $attributes['type'] ) ? $attributes['type'] : 'all',
				'max_width' => isset( $attributes['maxWidth'] ) ? $attributes['maxWidth'] : '',
			)
		);
	}
}
