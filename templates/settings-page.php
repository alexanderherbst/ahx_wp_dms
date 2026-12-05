<?php
/**
 * Template: settings page.
 *
 * @package AHX\DMS
 * @var array<string, mixed> $options
 * @var array<int, string>   $categories
 * @var string               $inbox_dir
 * @var bool                 $sodium_available
 * @var int[]                $retention_review
 */

use AHX\DMS\Admin\Admin;
use AHX\DMS\Security\MimeValidator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap ahx-dms-wrap">
	<h1><?php esc_html_e( 'AHX DMS Settings', 'ahx-wp-dms' ); ?></h1>

	<?php if ( array() !== $retention_review ) : ?>
		<div class="notice notice-warning inline">
			<p>
				<?php
				printf(
					/* translators: %d: number of documents */
					esc_html__( '%d document(s) have passed their retention date and can be reviewed for deletion.', 'ahx-wp-dms' ),
					count( $retention_review )
				);
				?>
				<?php foreach ( array_slice( $retention_review, 0, 10 ) as $ahx_dms_review_id ) : ?>
					<a href="
					<?php
					echo esc_url(
						add_query_arg(
							array(
								'page' => Admin::PAGE_DOCUMENT,
								'doc'  => $ahx_dms_review_id,
							),
							admin_url( 'admin.php' )
						)
					);
					?>
								">#<?php echo (int) $ahx_dms_review_id; ?></a>
				<?php endforeach; ?>
			</p>
		</div>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="ahx_dms_save_settings" />
		<?php wp_nonce_field( 'ahx_dms_save_settings', 'ahx_dms_nonce' ); ?>

		<h2><?php esc_html_e( 'Capture', 'ahx-wp-dms' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Allowed file types', 'ahx-wp-dms' ); ?></th>
				<td>
					<fieldset>
						<legend class="screen-reader-text"><?php esc_html_e( 'Allowed file types', 'ahx-wp-dms' ); ?></legend>
						<?php
						$ahx_dms_group_labels = array(
							'pdf'     => __( 'PDF', 'ahx-wp-dms' ),
							'image'   => __( 'Images (JPG, PNG, TIFF, WebP)', 'ahx-wp-dms' ),
							'office'  => __( 'Office (DOCX, XLSX, ODT, ODS)', 'ahx-wp-dms' ),
							'text'    => __( 'Text (TXT, CSV, MD)', 'ahx-wp-dms' ),
							'email'   => __( 'E-mail (EML, MSG)', 'ahx-wp-dms' ),
							'archive' => __( 'ZIP archives', 'ahx-wp-dms' ),
						);
						foreach ( array_keys( MimeValidator::type_groups() ) as $ahx_dms_group ) :
							?>
							<label>
								<input type="checkbox" name="allowed_types[]" value="<?php echo esc_attr( $ahx_dms_group ); ?>" <?php checked( in_array( $ahx_dms_group, (array) $options['allowed_types'], true ) ); ?> />
								<?php echo esc_html( $ahx_dms_group_labels[ $ahx_dms_group ] ?? $ahx_dms_group ); ?>
							</label><br />
						<?php endforeach; ?>
					</fieldset>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="max_upload_mb"><?php esc_html_e( 'Maximum file size (MB)', 'ahx-wp-dms' ); ?></label></th>
				<td><input type="number" id="max_upload_mb" name="max_upload_mb" class="small-text" min="1" max="1024" value="<?php echo (int) $options['max_upload_mb']; ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Watched inbox directory', 'ahx-wp-dms' ); ?></th>
				<td>
					<label for="inbox_enabled">
						<input type="checkbox" id="inbox_enabled" name="inbox_enabled" value="1" <?php checked( (bool) $options['inbox_enabled'] ); ?> />
						<?php esc_html_e( 'Import files automatically from the inbox directory', 'ahx-wp-dms' ); ?>
					</label>
					<p class="description"><code><?php echo esc_html( $inbox_dir ); ?></code></p>
					<label for="inbox_default_category"><?php esc_html_e( 'Default category for imported files:', 'ahx-wp-dms' ); ?></label>
					<select id="inbox_default_category" name="inbox_default_category">
						<option value="0"><?php esc_html_e( '— none —', 'ahx-wp-dms' ); ?></option>
						<?php foreach ( $categories as $ahx_dms_term_id => $ahx_dms_term_name ) : ?>
							<option value="<?php echo (int) $ahx_dms_term_id; ?>" <?php selected( (int) $options['inbox_default_category'], $ahx_dms_term_id ); ?>><?php echo esc_html( $ahx_dms_term_name ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'E-mail capture (IMAP)', 'ahx-wp-dms' ); ?></h2>
		<?php if ( ! $sodium_available ) : ?>
			<div class="notice notice-error inline"><p><?php esc_html_e( 'The PHP sodium extension is missing. Mailbox passwords cannot be stored securely, therefore e-mail capture is unavailable.', 'ahx-wp-dms' ); ?></p></div>
		<?php endif; ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Enable', 'ahx-wp-dms' ); ?></th>
				<td>
					<label for="mail_enabled">
						<input type="checkbox" id="mail_enabled" name="mail_enabled" value="1" <?php checked( (bool) $options['mail_enabled'] ); ?> <?php disabled( ! $sodium_available ); ?> />
						<?php esc_html_e( 'Fetch documents from a mailbox every fifteen minutes', 'ahx-wp-dms' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="mail_host"><?php esc_html_e( 'IMAP server', 'ahx-wp-dms' ); ?></label></th>
				<td>
					<input type="text" id="mail_host" name="mail_host" class="regular-text" value="<?php echo esc_attr( (string) $options['mail_host'] ); ?>" autocomplete="off" />
					<label for="mail_port"><?php esc_html_e( 'Port', 'ahx-wp-dms' ); ?></label>
					<input type="number" id="mail_port" name="mail_port" class="small-text" value="<?php echo (int) $options['mail_port']; ?>" />
					<label for="mail_encryption"><?php esc_html_e( 'Encryption', 'ahx-wp-dms' ); ?></label>
					<select id="mail_encryption" name="mail_encryption">
						<option value="ssl" <?php selected( $options['mail_encryption'], 'ssl' ); ?>><?php esc_html_e( 'SSL/TLS', 'ahx-wp-dms' ); ?></option>
						<option value="tls" <?php selected( $options['mail_encryption'], 'tls' ); ?>><?php esc_html_e( 'STARTTLS', 'ahx-wp-dms' ); ?></option>
						<option value="none" <?php selected( $options['mail_encryption'], 'none' ); ?>><?php esc_html_e( 'None (not recommended)', 'ahx-wp-dms' ); ?></option>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="mail_username"><?php esc_html_e( 'Username', 'ahx-wp-dms' ); ?></label></th>
				<td><input type="text" id="mail_username" name="mail_username" class="regular-text" value="<?php echo esc_attr( (string) $options['mail_username'] ); ?>" autocomplete="off" /></td>
			</tr>
			<tr>
				<th scope="row"><label for="mail_password"><?php esc_html_e( 'Password', 'ahx-wp-dms' ); ?></label></th>
				<td>
					<input type="password" id="mail_password" name="mail_password" class="regular-text" value="" autocomplete="new-password" />
					<p class="description"><?php esc_html_e( 'Stored encrypted. Leave empty to keep the current password.', 'ahx-wp-dms' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="mail_mailbox"><?php esc_html_e( 'Mailbox folder', 'ahx-wp-dms' ); ?></label></th>
				<td><input type="text" id="mail_mailbox" name="mail_mailbox" value="<?php echo esc_attr( (string) $options['mail_mailbox'] ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label for="mail_mode"><?php esc_html_e( 'What to store', 'ahx-wp-dms' ); ?></label></th>
				<td>
					<select id="mail_mode" name="mail_mode">
						<option value="both" <?php selected( $options['mail_mode'], 'both' ); ?>><?php esc_html_e( 'Complete e-mail and attachments separately', 'ahx-wp-dms' ); ?></option>
						<option value="attachments" <?php selected( $options['mail_mode'], 'attachments' ); ?>><?php esc_html_e( 'Attachments only (whole e-mail when none)', 'ahx-wp-dms' ); ?></option>
						<option value="eml" <?php selected( $options['mail_mode'], 'eml' ); ?>><?php esc_html_e( 'Complete e-mail only (.eml)', 'ahx-wp-dms' ); ?></option>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="mail_after"><?php esc_html_e( 'After fetching', 'ahx-wp-dms' ); ?></label></th>
				<td>
					<select id="mail_after" name="mail_after">
						<option value="mark_seen" <?php selected( $options['mail_after'], 'mark_seen' ); ?>><?php esc_html_e( 'Mark message as read', 'ahx-wp-dms' ); ?></option>
						<option value="delete" <?php selected( $options['mail_after'], 'delete' ); ?>><?php esc_html_e( 'Delete message from mailbox', 'ahx-wp-dms' ); ?></option>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Connection', 'ahx-wp-dms' ); ?></th>
				<td>
					<a class="button" href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'action', 'ahx_dms_mail_test', admin_url( 'admin-post.php' ) ), 'ahx_dms_mail_test' ) ); ?>"><?php esc_html_e( 'Test connection', 'ahx-wp-dms' ); ?></a>
					<a class="button" href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'action', 'ahx_dms_mail_run', admin_url( 'admin-post.php' ) ), 'ahx_dms_mail_run' ) ); ?>"><?php esc_html_e( 'Fetch now', 'ahx-wp-dms' ); ?></a>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Archiving & privacy', 'ahx-wp-dms' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="retention_default_years"><?php esc_html_e( 'Default retention period (years)', 'ahx-wp-dms' ); ?></label></th>
				<td>
					<input type="number" id="retention_default_years" name="retention_default_years" class="small-text" min="0" max="100" value="<?php echo (int) $options['retention_default_years']; ?>" />
					<p class="description"><?php esc_html_e( '0 disables the automatic retention period for new documents.', 'ahx-wp-dms' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Audit log', 'ahx-wp-dms' ); ?></th>
				<td>
					<label for="store_ip_in_audit">
						<input type="checkbox" id="store_ip_in_audit" name="store_ip_in_audit" value="1" <?php checked( (bool) $options['store_ip_in_audit'] ); ?> />
						<?php esc_html_e( 'Also store the IP address in audit entries (privacy-relevant)', 'ahx-wp-dms' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Uninstall', 'ahx-wp-dms' ); ?></th>
				<td>
					<label for="delete_data_on_uninstall">
						<input type="checkbox" id="delete_data_on_uninstall" name="delete_data_on_uninstall" value="1" <?php checked( (bool) $options['delete_data_on_uninstall'] ); ?> />
						<?php esc_html_e( 'Delete ALL documents, files and settings when the plugin is uninstalled', 'ahx-wp-dms' ); ?>
					</label>
				</td>
			</tr>
		</table>

		<?php submit_button( __( 'Save settings', 'ahx-wp-dms' ) ); ?>
	</form>
</div>
