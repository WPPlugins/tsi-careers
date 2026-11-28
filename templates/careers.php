<?php
/**
 * Careers widget: intro, filters, job cards and the application form.
 *
 * Override by copying to {theme}/tsi-careers/careers.php.
 *
 * @package TSI_Careers
 * @var array $vars
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$tsicar_style = '' !== $max_width ? 'max-width:' . $max_width . ';' : '';
?>
<div class="tsicar-wrap" id="<?php echo esc_attr( $uid ); ?>" data-tsicar-config="<?php echo esc_attr( wp_json_encode( $config ) ); ?>"<?php echo '' !== $tsicar_style ? ' style="' . esc_attr( $tsicar_style ) . '"' : ''; ?>>

	<div class="tsicar-intro">
		<?php if ( $logo_html ) : ?>
			<div class="tsicar-logo"><?php echo wp_kses_post( $logo_html ); ?></div>
		<?php endif; ?>
		<h2 class="tsicar-title"><?php echo esc_html( $intro_title ); ?></h2>
		<p class="tsicar-subtitle"><?php echo esc_html( $intro_text ); ?></p>
		<?php if ( '' !== $country ) : ?>
			<p class="tsicar-notice">
				<?php TSICAR_Frontend::the_icon( 'pin' ); ?>
				<span>
					<?php
					printf(
						/* translators: %s: country name */
						esc_html__( 'We are currently only accepting applications from %s.', 'tsi-careers' ),
						'<strong>' . esc_html( $country ) . '</strong>'
					);
					?>
				</span>
			</p>
		<?php endif; ?>
	</div>

	<?php do_action( 'tsicar_before_jobs' ); ?>

	<?php if ( ! empty( $filters ) ) : ?>
		<div class="tsicar-filters" role="group" aria-label="<?php esc_attr_e( 'Filter positions', 'tsi-careers' ); ?>">
			<button type="button" class="tsicar-filter is-active" data-tsicar-filter="all" aria-pressed="true"><?php esc_html_e( 'All positions', 'tsi-careers' ); ?></button>
			<?php foreach ( $filters as $tsicar_slug => $tsicar_label ) : ?>
				<button type="button" class="tsicar-filter" data-tsicar-filter="<?php echo esc_attr( $tsicar_slug ); ?>" aria-pressed="false"><?php echo esc_html( $tsicar_label ); ?></button>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

	<div class="tsicar-jobs">
		<?php if ( empty( $jobs ) ) : ?>
			<p class="tsicar-empty">
				<?php
				echo esc_html(
					$allow_general
						? __( 'There are no open positions right now. Please check back soon, or send us a general application below.', 'tsi-careers' )
						: __( 'There are no open positions right now. Please check back soon.', 'tsi-careers' )
				);
				?>
			</p>
		<?php else : ?>
			<?php foreach ( $jobs as $tsicar_job ) : ?>
				<?php TSICAR_Frontend::template( 'job-card', array( 'job' => $tsicar_job, 'uid' => $uid ) ); ?>
			<?php endforeach; ?>
		<?php endif; ?>
	</div>

	<?php
	if ( $show_form ) {
		TSICAR_Frontend::template( 'application-form', get_defined_vars() );
	}
	?>
</div>
