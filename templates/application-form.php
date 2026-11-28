<?php
/**
 * Application form card.
 *
 * Override by copying to {theme}/tsi-careers/application-form.php.
 *
 * @package TSI_Careers
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$tsicar_privacy_id  = (int) TSICAR_Settings::get( 'privacy_page_id' );
$tsicar_privacy_url = $tsicar_privacy_id ? get_permalink( $tsicar_privacy_id ) : '';
$tsicar_accept      = '.' . implode( ',.', $config['extensions'] );
?>
<section class="tsicar-card" id="<?php echo esc_attr( $uid ); ?>-apply" aria-labelledby="<?php echo esc_attr( $uid ); ?>-form-title">
	<div class="tsicar-card__head">
		<h3 class="tsicar-card__title" id="<?php echo esc_attr( $uid ); ?>-form-title"><?php esc_html_e( 'Application form', 'tsi-careers' ); ?></h3>
		<p class="tsicar-card__sub" data-tsicar-selected aria-live="polite"><?php esc_html_e( 'General application: no specific role selected', 'tsi-careers' ); ?></p>
	</div>

	<form class="tsicar-form" data-tsicar-form enctype="multipart/form-data" novalidate>
		<div class="tsicar-alert" data-tsicar-error role="alert" hidden></div>

		<div class="tsicar-panel">
			<input type="hidden" name="job_id" value="" data-tsicar-job-id />

			<?php if ( ! empty( $jobs ) ) : ?>
				<div class="tsicar-field tsicar-field--full">
					<label class="tsicar-label" for="<?php echo esc_attr( $uid ); ?>-role"><?php esc_html_e( 'Position you are applying for', 'tsi-careers' ); ?></label>
					<select class="tsicar-input" id="<?php echo esc_attr( $uid ); ?>-role" data-tsicar-role<?php if ( ! $allow_general ) : ?> required<?php endif; ?>>
						<option value=""><?php echo esc_html( $allow_general ? __( 'General application', 'tsi-careers' ) : __( 'Select a position…', 'tsi-careers' ) ); ?></option>
						<?php foreach ( $jobs as $tsicar_job ) : ?>
							<option value="<?php echo (int) $tsicar_job['post']->ID; ?>" data-title="<?php echo esc_attr( get_the_title( $tsicar_job['post'] ) ); ?>">
								<?php echo esc_html( get_the_title( $tsicar_job['post'] ) . ' (' . $tsicar_job['data']['type_label'] . ')' ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</div>
			<?php endif; ?>

			<div class="tsicar-fields">
				<?php foreach ( $fields as $tsicar_key => $tsicar_field ) : ?>
					<?php TSICAR_Fields::render( $tsicar_key, $tsicar_field, $uid ); ?>
				<?php endforeach; ?>
			</div>

			<?php do_action( 'tsicar_form_after_fields', $uid ); ?>

			<h4 class="tsicar-section-title"><?php esc_html_e( 'CV / Resume & portfolio', 'tsi-careers' ); ?></h4>
			<p class="tsicar-help">
				<?php
				printf(
					/* translators: 1: maximum number of files, 2: maximum size per file */
					esc_html__( 'Upload your CV and, if you like, work samples. Maximum %1$d files, %2$s each (PDF, Word, image or ZIP).', 'tsi-careers' ),
					(int) $config['maxFiles'],
					esc_html( $config['i18n']['maxSizeLabel'] )
				);
				?>
			</p>

			<div class="tsicar-dropzone" data-tsicar-dropzone role="button" tabindex="0" aria-label="<?php esc_attr_e( 'Add files. Press Enter to browse or drop files here.', 'tsi-careers' ); ?>">
				<input type="file" class="tsicar-sr" data-tsicar-file-input multiple accept="<?php echo esc_attr( $tsicar_accept ); ?>" tabindex="-1" aria-hidden="true" />
				<?php TSICAR_Frontend::the_icon( 'upload' ); ?>
				<p class="tsicar-dropzone__text"><?php esc_html_e( 'Drag & drop files here, or', 'tsi-careers' ); ?> <span class="tsicar-browse"><?php esc_html_e( 'browse', 'tsi-careers' ); ?></span></p>
			</div>
			<p class="tsicar-file-error" data-tsicar-file-error role="alert" hidden></p>
			<ul class="tsicar-files" data-tsicar-file-list></ul>

			<?php if ( TSICAR_Settings::get( 'consent_required' ) ) : ?>
				<div class="tsicar-consent">
					<label>
						<input type="checkbox" name="consent" value="1" required />
						<span>
							<?php echo esc_html( TSICAR_Settings::consent_text() ); ?>
							<?php if ( $tsicar_privacy_url ) : ?>
								<a href="<?php echo esc_url( $tsicar_privacy_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Privacy policy', 'tsi-careers' ); ?></a>
							<?php endif; ?>
						</span>
					</label>
				</div>
			<?php endif; ?>

			<div class="tsicar-hp" aria-hidden="true">
				<label><?php esc_html_e( 'Leave this field empty', 'tsi-careers' ); ?>
					<input type="text" name="tsicar_hp" value="" tabindex="-1" autocomplete="off" />
				</label>
			</div>
		</div>

		<div class="tsicar-actions">
			<button type="submit" class="tsicar-btn tsicar-btn--primary tsicar-btn--submit" data-tsicar-submit><?php esc_html_e( 'Send application', 'tsi-careers' ); ?></button>
		</div>
	</form>

	<div class="tsicar-success" data-tsicar-success tabindex="-1" hidden>
		<div class="tsicar-success__icon"><?php TSICAR_Frontend::the_icon( 'check' ); ?></div>
		<h3 class="tsicar-success__title"><?php esc_html_e( 'Application received', 'tsi-careers' ); ?></h3>
		<p class="tsicar-success__text">
			<?php
			/* translators: %s: company name */
			printf( esc_html__( 'Thank you for applying to %s. Our team will review your application and get back to you soon.', 'tsi-careers' ), esc_html( $company ) );
			?>
		</p>
		<button type="button" class="tsicar-btn tsicar-btn--primary" data-tsicar-reset><?php esc_html_e( 'Send another application', 'tsi-careers' ); ?></button>
	</div>
</section>
