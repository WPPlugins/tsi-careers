<?php
/**
 * Front end: assets, the [tsi_careers] shortcode, and the renderer shared by
 * the shortcode, the block and the Elementor widget.
 *
 * Markup lives in /templates and can be overridden from a theme by copying a
 * file to {theme}/tsi-careers/{name}.php.
 *
 * @package TSI_Careers
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TSICAR_Frontend {

	/**
	 * True while the widget is being printed (guards against rendering inside itself).
	 *
	 * @var bool
	 */
	private static $rendering = false;

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_shortcode( 'tsi_careers', array( __CLASS__, 'shortcode' ) );
	}

	public static function register_assets() {
		wp_register_style( 'tsicar-frontend', TSICAR_URL . 'assets/css/frontend.css', array(), TSICAR_VERSION );
		wp_register_script( 'tsicar-frontend', TSICAR_URL . 'assets/js/frontend.js', array(), TSICAR_VERSION, true );
	}

	/**
	 * [tsi_careers type="all|staff|freelance" max_width="1000px"]
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'type'      => 'all',
				'max_width' => '',
			),
			$atts,
			'tsi_careers'
		);
		return self::render( $atts );
	}

	/**
	 * Render the careers widget.
	 *
	 * @param array $args type (all or a job type slug), max_width (CSS length or empty).
	 * @return string HTML. All dynamic values are escaped inside the templates.
	 */
	public static function render( $args = array() ) {
		ob_start();
		self::display( $args );
		return (string) ob_get_clean();
	}

	/**
	 * Print the careers widget. Every dynamic value is escaped inside the templates.
	 *
	 * @param array $args type (all or a job type slug), max_width (CSS length or empty).
	 */
	public static function display( $args = array() ) {
		// Saving a page makes WordPress render its content for the REST response. The widget is only
		// needed on the site and in the editor's block preview, so skip it there: a save can then
		// never be slowed down or broken by the widget.
		if ( self::skip_rest_render() ) {
			return;
		}

		// Never render inside itself (for example a shortcode typed into a job description).
		if ( self::$rendering ) {
			return;
		}

		self::$rendering = true;
		try {
			self::output( $args );
		} finally {
			self::$rendering = false;
		}
	}

	/**
	 * Whether this is a REST request that does not need the widget.
	 *
	 * @return bool
	 */
	private static function skip_rest_render() {
		if ( ! defined( 'REST_REQUEST' ) || ! REST_REQUEST ) {
			return false;
		}

		$route = isset( $GLOBALS['wp']->query_vars['rest_route'] ) ? (string) $GLOBALS['wp']->query_vars['rest_route'] : '';
		if ( false !== strpos( $route, '/block-renderer/' ) ) {
			return false; // The block preview in the editor.
		}

		/**
		 * Filter whether the widget is rendered in REST responses (default: no).
		 *
		 * @param bool $render Whether to render.
		 */
		return ! (bool) apply_filters( 'tsicar_render_in_rest', false );
	}

	/**
	 * Print the widget.
	 *
	 * @param array $args Render arguments.
	 */
	private static function output( $args ) {
		$args = wp_parse_args( $args, array( 'type' => 'all', 'max_width' => '' ) );

		/**
		 * Filter the render arguments.
		 *
		 * @param array $args Arguments.
		 */
		$args = apply_filters( 'tsicar_render_args', $args );

		$types = TSICAR_Jobs::types();
		$type  = sanitize_key( (string) $args['type'] );
		$type  = ( 'all' === $type || isset( $types[ $type ] ) ) ? $type : 'all';

		$max_width = trim( (string) $args['max_width'] );
		if ( '' !== $max_width && ! preg_match( '/^\d+(\.\d+)?(px|%|rem|em|vw)$/', $max_width ) ) {
			$max_width = '';
		}

		$jobs = array();
		foreach ( TSICAR_Jobs::get_open_jobs( $type ) as $job ) {
			$has_content = '' !== trim( wp_strip_all_tags( $job->post_content ) );
			$jobs[]      = array(
				'post'        => $job,
				'data'        => TSICAR_Jobs::get_data( $job ),
				'excerpt'     => has_excerpt( $job ) ? get_the_excerpt( $job ) : wp_trim_words( wp_strip_all_tags( strip_shortcodes( $job->post_content ) ), 26 ),
				'description' => $has_content ? self::format_description( $job->post_content ) : '',
			);
		}

		// Filter buttons: only when showing all types and more than one is in use.
		$filters = array();
		if ( 'all' === $type ) {
			foreach ( $jobs as $job ) {
				$filters[ $job['data']['type'] ] = $job['data']['type_label'];
			}
			if ( count( $filters ) < 2 ) {
				$filters = array();
			}
		}

		$company       = (string) TSICAR_Settings::get( 'company_name' );
		$intro_title   = trim( (string) TSICAR_Settings::get( 'intro_title' ) );
		$intro_text    = trim( (string) TSICAR_Settings::get( 'intro_text' ) );
		$allow_general = (bool) TSICAR_Settings::get( 'allow_general' );

		$vars = array(
			'uid'           => wp_unique_id( 'tsicar-' ),
			'max_width'     => $max_width,
			'jobs'          => $jobs,
			'filters'       => $filters,
			'company'       => $company,
			'intro_title'   => '' !== $intro_title ? $intro_title : sprintf( /* translators: %s: company name */ __( 'Join the %s team', 'tsi-careers' ), $company ),
			'intro_text'    => '' !== $intro_text ? $intro_text : __( 'Browse our open positions below and apply directly.', 'tsi-careers' ),
			'logo_html'     => TSICAR_Settings::logo_html(),
			'country'       => (string) TSICAR_Settings::get( 'allowed_country' ),
			'allow_general' => $allow_general,
			'show_form'     => ! empty( $jobs ) || $allow_general,
			'fields'        => TSICAR_Fields::get( 0 ),
			'config'        => self::config(),
		);

		self::enqueue_assets();

		self::template( 'careers', $vars );
	}

	/**
	 * Format a job description.
	 *
	 * Uses WordPress's own formatting steps, not the full `the_content` filter, so themes and
	 * plugins that hook into `the_content` (embeds, page builders, share buttons, SEO tools)
	 * cannot slow down, change or loop through the job cards.
	 *
	 * @param string $content Raw job description.
	 * @return string
	 */
	private static function format_description( $content ) {
		$content = do_blocks( $content );
		$content = wptexturize( $content );
		$content = wpautop( $content );
		$content = shortcode_unautop( $content );
		$content = do_shortcode( $content );
		return wp_filter_content_tags( $content );
	}

	/**
	 * Settings the front-end script needs, printed on the widget element so it
	 * works wherever the markup ends up (cached pages, page builders, previews).
	 *
	 * @return array
	 */
	private static function config() {
		$extensions = array();
		foreach ( array_keys( TSICAR_Submission::allowed_file_types() ) as $pattern ) {
			foreach ( explode( '|', $pattern ) as $ext ) {
				$extensions[] = strtolower( $ext );
			}
		}

		return array(
			'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
			'maxFiles'    => TSICAR_Submission::max_files(),
			'maxFileSize' => TSICAR_Submission::max_file_size(),
			'extensions'  => $extensions,
			'country'     => (string) TSICAR_Settings::get( 'allowed_country' ),
			'phoneCode'   => (string) TSICAR_Settings::get( 'allowed_phone_code' ),
			'eligibility' => TSICAR_Submission::eligibility_messages(),
			'i18n'        => array(
				'readMore'      => __( 'Read full description', 'tsi-careers' ),
				'hideDesc'      => __( 'Hide description', 'tsi-careers' ),
				/* translators: %s: job title */
				'applyingFor'   => __( 'Applying for: %s', 'tsi-careers' ),
				'general'       => __( 'General application: no specific role selected', 'tsi-careers' ),
				'send'          => __( 'Send application', 'tsi-careers' ),
				'sending'       => __( 'Sending…', 'tsi-careers' ),
				/* translators: %d: maximum number of files */
				'tooMany'       => __( 'You can upload a maximum of %d files.', 'tsi-careers' ),
				/* translators: 1: file name, 2: maximum size */
				'tooLarge'      => __( '%1$s is larger than %2$s.', 'tsi-careers' ),
				/* translators: %s: file name */
				'badType'       => __( '%s is not an allowed file type.', 'tsi-careers' ),
				'remove'        => __( 'Remove file', 'tsi-careers' ),
				'networkError'  => __( 'Network error. Please check your connection and try again.', 'tsi-careers' ),
				'genericError'  => __( 'Something went wrong. Please try again.', 'tsi-careers' ),
				'maxSizeLabel'  => size_format( TSICAR_Submission::max_file_size() ),
			),
		);
	}

	private static function enqueue_assets() {
		static $inline_added = false;

		if ( ! wp_style_is( 'tsicar-frontend', 'registered' ) ) {
			self::register_assets();
		}

		wp_enqueue_style( 'tsicar-frontend' );
		wp_enqueue_script( 'tsicar-frontend' );

		if ( ! $inline_added ) {
			wp_add_inline_style( 'tsicar-frontend', wp_strip_all_tags( TSICAR_Settings::css_vars() ) );
			$inline_added = true;
		}
	}

	/**
	 * Load a template, allowing a theme override in {theme}/tsi-careers/.
	 *
	 * @param string $name Template name without extension.
	 * @param array  $vars Variables made available to the template.
	 */
	public static function template( $name, $vars = array() ) {
		$file = locate_template( array( 'tsi-careers/' . $name . '.php' ) );
		if ( ! $file ) {
			$file = TSICAR_DIR . 'templates/' . $name . '.php';
		}

		/**
		 * Filter the template file.
		 *
		 * @param string $file Absolute path.
		 * @param string $name Template name.
		 * @param array  $vars Template variables.
		 */
		$file = apply_filters( 'tsicar_template_file', $file, $name, $vars );

		if ( is_readable( $file ) ) {
			self::load( $file, $vars );
		}
	}

	private static function load( $tsicar_file, $tsicar_vars ) {
		extract( $tsicar_vars, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
		include $tsicar_file;
	}

	/**
	 * Small inline SVG icon markup (decorative, built from fixed strings).
	 *
	 * @param string $name pin, cash, calendar, upload, file, check, send.
	 * @return string
	 */
	private static function icon_markup( $name ) {
		$paths = array(
			'pin'      => '<path d="M12 21s-6-5.2-6-10a6 6 0 1 1 12 0c0 4.8-6 10-6 10z"/><circle cx="12" cy="11" r="2"/>',
			'cash'     => '<rect x="3" y="7" width="18" height="11" rx="2"/><circle cx="12" cy="12.5" r="2.5"/>',
			'calendar' => '<rect x="4" y="5" width="16" height="15" rx="2"/><path d="M4 10h16M9 3v4M15 3v4"/>',
			'upload'   => '<path d="M12 16V5M7 9l5-5 5 5M5 19h14"/>',
			'file'     => '<path d="M7 3h7l4 4v14H7z"/><path d="M14 3v4h4"/>',
			'check'    => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
			'send'     => '<path d="M4 12l16-8-6 16-3-7z"/>',
		);
		if ( ! isset( $paths[ $name ] ) ) {
			return '';
		}
		return '<svg class="tsicar-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
	}

	/**
	 * Print an icon, escaped with an allow-list of SVG elements and attributes.
	 *
	 * @param string $name Icon name.
	 */
	public static function the_icon( $name ) {
		echo wp_kses(
			self::icon_markup( $name ),
			array(
				'svg'    => array(
					'class'           => true,
					'viewbox'         => true,
					'width'           => true,
					'height'          => true,
					'fill'            => true,
					'stroke'          => true,
					'stroke-width'    => true,
					'stroke-linecap'  => true,
					'stroke-linejoin' => true,
					'aria-hidden'     => true,
					'focusable'       => true,
				),
				'path'   => array( 'd' => true ),
				'rect'   => array(
					'x'      => true,
					'y'      => true,
					'width'  => true,
					'height' => true,
					'rx'     => true,
				),
				'circle' => array(
					'cx' => true,
					'cy' => true,
					'r'  => true,
				),
			)
		);
	}
}
