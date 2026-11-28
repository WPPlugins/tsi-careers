<?php
/**
 * A single job card.
 *
 * Override by copying to {theme}/tsi-careers/job-card.php.
 *
 * @package TSI_Careers
 * @var array  $job View model: post, data, excerpt, description.
 * @var string $uid Widget instance id.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$tsicar_post = $job['post'];
$tsicar_d    = $job['data'];
$tsicar_pid  = (int) $tsicar_post->ID;
$tsicar_desc = $uid . '-desc-' . $tsicar_pid;
$tsicar_name = get_the_title( $tsicar_post );
?>
<article class="tsicar-job" data-type="<?php echo esc_attr( $tsicar_d['type'] ); ?>">
	<div class="tsicar-job__tags">
		<span class="tsicar-tag tsicar-tag--<?php echo esc_attr( sanitize_html_class( $tsicar_d['type'] ) ); ?>"><?php echo esc_html( $tsicar_d['type_label'] ); ?></span>
		<?php if ( $tsicar_d['remote'] ) : ?>
			<span class="tsicar-tag tsicar-tag--remote"><?php esc_html_e( 'Remote friendly', 'tsi-careers' ); ?></span>
		<?php endif; ?>
	</div>

	<h3 class="tsicar-job__title"><?php echo esc_html( $tsicar_name ); ?></h3>
	<?php if ( '' !== $tsicar_d['department'] ) : ?>
		<p class="tsicar-job__dept"><?php echo esc_html( $tsicar_d['department'] ); ?></p>
	<?php endif; ?>
	<?php if ( '' !== $job['excerpt'] ) : ?>
		<p class="tsicar-job__excerpt"><?php echo esc_html( $job['excerpt'] ); ?></p>
	<?php endif; ?>

	<ul class="tsicar-job__meta">
		<?php if ( '' !== $tsicar_d['location'] ) : ?>
			<li><?php TSICAR_Frontend::the_icon( 'pin' ); ?><span><?php echo esc_html( $tsicar_d['location'] ); ?></span></li>
		<?php endif; ?>
		<?php if ( '' !== $tsicar_d['salary'] ) : ?>
			<li><?php TSICAR_Frontend::the_icon( 'cash' ); ?><span><?php echo esc_html( $tsicar_d['salary'] ); ?></span></li>
		<?php endif; ?>
		<?php if ( '' !== $tsicar_d['deadline'] ) : ?>
			<li>
				<?php TSICAR_Frontend::the_icon( 'calendar' ); ?>
				<span>
					<?php
					/* translators: %s: deadline date */
					printf( esc_html__( 'Apply before %s', 'tsi-careers' ), esc_html( mysql2date( get_option( 'date_format' ), $tsicar_d['deadline'] . ' 00:00:00' ) ) );
					?>
				</span>
			</li>
		<?php endif; ?>
	</ul>

	<?php if ( '' !== $job['description'] ) : ?>
		<button type="button" class="tsicar-link-btn" data-tsicar-toggle aria-expanded="false" aria-controls="<?php echo esc_attr( $tsicar_desc ); ?>"><?php esc_html_e( 'Read full description', 'tsi-careers' ); ?></button>
		<div class="tsicar-job__desc" id="<?php echo esc_attr( $tsicar_desc ); ?>" hidden><?php echo wp_kses_post( $job['description'] ); ?></div>
	<?php endif; ?>

	<?php do_action( 'tsicar_job_card_after', $tsicar_post, $tsicar_d ); ?>

	<button type="button" class="tsicar-btn tsicar-btn--primary tsicar-job__apply" data-tsicar-apply data-job-id="<?php echo (int) $tsicar_pid; ?>" data-job-title="<?php echo esc_attr( $tsicar_name ); ?>">
		<?php
		esc_html_e( 'Apply for this role', 'tsi-careers' );
		?>
		<span class="tsicar-sr"><?php echo esc_html( ': ' . $tsicar_name ); ?></span>
	</button>
</article>
