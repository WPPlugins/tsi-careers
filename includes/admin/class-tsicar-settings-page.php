<?php
/**
 * Settings page (WordPress Settings API, a single form).
 *
 * @package TSI_Careers
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TSICAR_Settings_Page {

	/**
	 * Name attribute for a field.
	 *
	 * @param string $key Setting key.
	 * @return string
	 */
	private function name( $key ) {
		return TSICAR_Settings::OPTION . '[' . $key . ']';
	}

	private function text_row( $key, $label, $description = '', $placeholder = '' ) {
		$value = (string) TSICAR_Settings::get( $key );
		?>
		<tr>
			<th scope="row"><label for="tsicar-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<input type="text" class="regular-text" id="tsicar-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $this->name( $key ) ); ?>" value="<?php echo esc_attr( $value ); ?>" placeholder="<?php echo esc_attr( $placeholder ); ?>" />
				<?php if ( '' !== $description ) : ?>
					<p class="description"><?php echo esc_html( $description ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	private function checkbox_row( $key, $label, $checkbox_label, $description = '' ) {
		?>
		<tr>
			<th scope="row"><?php echo esc_html( $label ); ?></th>
			<td>
				<label>
					<input type="checkbox" name="<?php echo esc_attr( $this->name( $key ) ); ?>" value="1" <?php checked( (int) TSICAR_Settings::get( $key ), 1 ); ?> />
					<?php echo esc_html( $checkbox_label ); ?>
				</label>
				<?php if ( '' !== $description ) : ?>
					<p class="description"><?php echo esc_html( $description ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	public function render() {
		if ( ! current_user_can( TSICAR_Admin::cap( 'settings' ) ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'tsi-careers' ) );
		}

		$logo_id  = (int) TSICAR_Settings::get( 'logo_id' );
		$logo_url = $logo_id ? wp_get_attachment_image_url( $logo_id, 'medium' ) : '';
		?>
		<div class="tsicar-settings">
			<form method="post" action="options.php">
				<?php settings_fields( TSICAR_Settings::GROUP ); ?>
				<input type="hidden" name="<?php echo esc_attr( $this->name( '_form' ) ); ?>" value="1" />

				<h2 class="title"><?php esc_html_e( 'General', 'tsi-careers' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					$this->text_row( 'notify_email', __( 'Send applications to', 'tsi-careers' ), __( 'One or more email addresses, separated by commas.', 'tsi-careers' ) );
					$this->text_row( 'company_name', __( 'Company name', 'tsi-careers' ), __( 'Shown in the heading and in messages to applicants.', 'tsi-careers' ) );
					?>
				</table>

				<h2 class="title"><?php esc_html_e( 'Look and feel', 'tsi-careers' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Logo', 'tsi-careers' ); ?></th>
						<td>
							<input type="hidden" id="tsicar-logo-id" name="<?php echo esc_attr( $this->name( 'logo_id' ) ); ?>" value="<?php echo esc_attr( (string) $logo_id ); ?>" />
							<div id="tsicar-logo-preview" class="tsicar-logo-preview">
								<?php if ( $logo_url ) : ?>
									<img src="<?php echo esc_url( $logo_url ); ?>" alt="" />
								<?php endif; ?>
							</div>
							<button type="button" class="button" id="tsicar-logo-select"><?php echo esc_html( $logo_url ? __( 'Change logo', 'tsi-careers' ) : __( 'Select logo', 'tsi-careers' ) ); ?></button>
							<button type="button" class="button-link button-link-delete" id="tsicar-logo-remove" <?php echo $logo_url ? '' : 'style="display:none"'; ?>><?php esc_html_e( 'Remove', 'tsi-careers' ); ?></button>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="tsicar-primary_color"><?php esc_html_e( 'Main colour', 'tsi-careers' ); ?></label></th>
						<td><input type="text" class="tsicar-color" id="tsicar-primary_color" name="<?php echo esc_attr( $this->name( 'primary_color' ) ); ?>" value="<?php echo esc_attr( (string) TSICAR_Settings::get( 'primary_color' ) ); ?>" data-default-color="#5d4fff" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="tsicar-hover_color"><?php esc_html_e( 'Hover colour', 'tsi-careers' ); ?></label></th>
						<td><input type="text" class="tsicar-color" id="tsicar-hover_color" name="<?php echo esc_attr( $this->name( 'hover_color' ) ); ?>" value="<?php echo esc_attr( (string) TSICAR_Settings::get( 'hover_color' ) ); ?>" data-default-color="#4a3ed6" /></td>
					</tr>
					<?php $this->text_row( 'intro_title', __( 'Heading', 'tsi-careers' ), __( 'Leave empty for "Join the [company] team".', 'tsi-careers' ) ); ?>
					<tr>
						<th scope="row"><label for="tsicar-intro_text"><?php esc_html_e( 'Intro text', 'tsi-careers' ); ?></label></th>
						<td>
							<textarea class="large-text" rows="3" id="tsicar-intro_text" name="<?php echo esc_attr( $this->name( 'intro_text' ) ); ?>"><?php echo esc_textarea( (string) TSICAR_Settings::get( 'intro_text' ) ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Shown under the heading. Leave empty for a short default text.', 'tsi-careers' ); ?></p>
						</td>
					</tr>
				</table>

				<h2 class="title"><?php esc_html_e( 'Application form', 'tsi-careers' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					$this->checkbox_row( 'allow_general', __( 'General applications', 'tsi-careers' ), __( 'Allow applications that are not tied to a position', 'tsi-careers' ) );
					$this->checkbox_row( 'require_cv', __( 'CV', 'tsi-careers' ), __( 'Require a CV upload', 'tsi-careers' ) );
					$this->text_row( 'allowed_country', __( 'Only accept applicants from', 'tsi-careers' ), __( 'Country name exactly as applicants type it, for example "Indonesia". Leave empty to accept everyone.', 'tsi-careers' ), 'Indonesia' );
					$this->text_row( 'allowed_phone_code', __( 'Required phone prefix', 'tsi-careers' ), __( 'For example +62. Leave empty for no restriction.', 'tsi-careers' ), '+62' );
					$this->checkbox_row( 'consent_required', __( 'Consent', 'tsi-careers' ), __( 'Applicants must tick a consent checkbox', 'tsi-careers' ), __( 'The time and wording of the consent are saved with each application.', 'tsi-careers' ) );
					$this->text_row( 'consent_text', __( 'Consent wording', 'tsi-careers' ), __( 'Leave empty for the default sentence.', 'tsi-careers' ), TSICAR_Settings::consent_text() );
					?>
					<tr>
						<th scope="row"><label for="tsicar-privacy_page_id"><?php esc_html_e( 'Privacy policy page', 'tsi-careers' ); ?></label></th>
						<td>
							<select id="tsicar-privacy_page_id" name="<?php echo esc_attr( $this->name( 'privacy_page_id' ) ); ?>">
								<option value="0"><?php esc_html_e( '— None —', 'tsi-careers' ); ?></option>
								<?php foreach ( get_pages() as $tsicar_page ) : ?>
									<option value="<?php echo esc_attr( (string) $tsicar_page->ID ); ?>" <?php selected( (int) TSICAR_Settings::get( 'privacy_page_id' ), (int) $tsicar_page->ID ); ?>><?php echo esc_html( $tsicar_page->post_title ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'Linked next to the consent checkbox.', 'tsi-careers' ); ?></p>
						</td>
					</tr>
				</table>

				<h2 class="title"><?php esc_html_e( 'Spam protection', 'tsi-careers' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="tsicar-rate_limit_max"><?php esc_html_e( 'Applications per visitor', 'tsi-careers' ); ?></label></th>
						<td>
							<input type="number" min="0" max="100" class="small-text" id="tsicar-rate_limit_max" name="<?php echo esc_attr( $this->name( 'rate_limit_max' ) ); ?>" value="<?php echo esc_attr( (string) TSICAR_Settings::get( 'rate_limit_max' ) ); ?>" />
							<?php esc_html_e( 'per hour. Use 0 to switch the limit off.', 'tsi-careers' ); ?>
							<p class="description"><?php esc_html_e( 'A hidden field and a minimum fill time are always active. The visitor IP is only used as a one-way hash for up to one hour.', 'tsi-careers' ); ?></p>
							<p class="description">
								<?php if ( TSICAR_Spam::visitor_blocker_active() ) : ?>
									<?php esc_html_e( 'TSI Visitor Blocker is active, so your blocked emails, domains, IPs and rate limits also apply to this form.', 'tsi-careers' ); ?>
								<?php else : ?>
									<?php
									printf(
										/* translators: %s: link to the TSI Visitor Blocker plugin search */
										esc_html__( 'Tip: %s adds IP, country and email blocking on top of this.', 'tsi-careers' ),
										'<a href="' . esc_url( admin_url( 'plugin-install.php?s=tsi-visitor-blocker&tab=search&type=term' ) ) . '">TSI Visitor Blocker</a>'
									);
									?>
								<?php endif; ?>
							</p>
						</td>
					</tr>
				</table>

				<h2 class="title"><?php esc_html_e( 'Data', 'tsi-careers' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php $this->checkbox_row( 'delete_data', __( 'When the plugin is deleted', 'tsi-careers' ), __( 'Remove all job openings, applications and settings', 'tsi-careers' ), __( 'Leave this off to keep your data if you reinstall later. Deactivating the plugin never removes data.', 'tsi-careers' ) ); ?>
				</table>

				<?php
				/**
				 * Fires before the save button on the settings page. Add-ons can
				 * print their own sections here (their settings are registered
				 * with the tsicar_settings_schema filter).
				 */
				do_action( 'tsicar_settings_sections' );

				submit_button();
				?>
			</form>
		</div>
		<?php
	}
}
