<?php
/**
 * Template: settings page.
 *
 * @package AHX\DMS
 * @var array<string, mixed> $options
 * @var array<int, string>   $categories
 * @var string               $inbox_dir
 * @var string               $storage_dir
 * @var bool                 $apache_reported
 * @var string               $apache_status
 * @var int[]                $retention_review
 * @var mixed                $mail_pending
 */

use AHX\DMS\Admin\Admin;
use AHX\DMS\Security\MimeValidator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap ahx-dms-wrap">
	<h1><?php esc_html_e( 'AHX DMS Settings', 'ahx-wp-dms' ); ?></h1>

	<h2><?php esc_html_e( 'Document storage', 'ahx-wp-dms' ); ?></h2>
	<p><?php esc_html_e( 'Current storage location:', 'ahx-wp-dms' ); ?> <code><?php echo esc_html( $storage_dir ); ?></code></p>
	<?php if ( $apache_reported ) : ?>
		<div class="notice notice-warning inline">
			<p><strong><?php esc_html_e( 'The server reports Apache.', 'ahx-wp-dms' ); ?></strong>
				<?php if ( 'managed' === $apache_status ) : ?>
					<?php esc_html_e( 'The AHX DMS .htaccess rules are present in the current storage directory.', 'ahx-wp-dms' ); ?>
				<?php elseif ( 'missing' === $apache_status ) : ?>
					<?php esc_html_e( 'The .htaccess file is missing from the current storage directory.', 'ahx-wp-dms' ); ?>
				<?php elseif ( 'custom' === $apache_status ) : ?>
					<?php esc_html_e( 'An existing .htaccess differs from the AHX DMS rules and has not been changed. Have its protection checked by the server administrator.', 'ahx-wp-dms' ); ?>
				<?php else : ?>
					<?php esc_html_e( 'The .htaccess file is not a readable regular file or is a symbolic link. Check it with the server administrator.', 'ahx-wp-dms' ); ?>
				<?php endif; ?>
			</p>
			<p><?php esc_html_e( 'The file alone does not prove protection. Verify that Apache applies the rules and that unauthenticated direct access to a harmless test file is denied, including through aliases and subdirectories. Protect old copies and backups separately.', 'ahx-wp-dms' ); ?></p>
			<?php if ( 'missing' === $apache_status ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="ahx_dms_storage_apache" />
					<?php wp_nonce_field( 'ahx_dms_storage_apache', 'ahx_dms_nonce' ); ?>
					<?php submit_button( __( 'Create Apache rules file', 'ahx-wp-dms' ), 'secondary', 'submit', false ); ?>
				</form>
			<?php endif; ?>
		</div>
	<?php else : ?>
		<div class="notice notice-warning inline"><p><?php esc_html_e( 'Apache was not identified from the server information. Verify storage protection for the actual web server independently.', 'ahx-wp-dms' ); ?></p></div>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="ahx_dms_storage_move" />
		<?php wp_nonce_field( 'ahx_dms_storage_move', 'ahx_dms_nonce' ); ?>
		<p><label for="storage_dir"><?php esc_html_e( 'New absolute storage directory', 'ahx-wp-dms' ); ?></label><br />
			<input type="text" id="storage_dir" name="storage_dir" class="large-text" required /></p>
		<p class="description"><?php esc_html_e( 'Choose an existing, empty, writable directory outside every publicly served path. Verify that aliases, other sites and backups cannot expose it. The check cannot detect every web server configuration.', 'ahx-wp-dms' ); ?></p>
		<p class="description"><?php esc_html_e( 'Stop the scanner and empty the current inbox first. Files are copied and checked before switching; the old files remain and must be protected. After a failed or interrupted copy, use another empty destination or clean the incomplete copy manually.', 'ahx-wp-dms' ); ?></p>
		<p><label><input type="checkbox" name="storage_confirm" value="1" required /> <?php esc_html_e( 'I verified the destination is private and stopped the scanner.', 'ahx-wp-dms' ); ?></label></p>
		<?php submit_button( __( 'Copy files and change storage location', 'ahx-wp-dms' ), 'secondary' ); ?>
	</form>

	<?php if ( null !== $mail_pending ) : ?>
		<div class="notice notice-error inline">
			<p><strong><?php esc_html_e( 'Mail fetch is paused until the previous message has been checked.', 'ahx-wp-dms' ); ?></strong></p>
			<?php if ( is_array( $mail_pending ) && isset( $mail_pending['token'] ) && is_string( $mail_pending['token'] ) ) : ?>
				<?php if ( ! empty( $mail_pending['receipt_duplicate'] ) ) : ?>
					<p><?php esc_html_e( 'This unread message already has a repeat-import block. It was not fetched again.', 'ahx-wp-dms' ); ?></p>
				<?php endif; ?>
				<p>
					<?php
					printf(
						/* translators: 1: UID, 2: server, 3: account, 4: mailbox, 5: UTC start time */
						esc_html__( 'Message UID %1$d; server: %2$s; account: %3$s; mailbox: %4$s; started: %5$s UTC.', 'ahx-wp-dms' ),
						(int) ( $mail_pending['uid'] ?? 0 ),
						esc_html( (string) ( $mail_pending['host'] ?? '' ) ),
						esc_html( (string) ( $mail_pending['user'] ?? '' ) ),
						esc_html( (string) ( $mail_pending['mailbox'] ?? '' ) ),
						esc_html( (string) ( $mail_pending['started'] ?? '' ) )
					);
					?>
				</p>
				<?php if ( isset( $mail_pending['port'] ) && is_int( $mail_pending['port'] ) && $mail_pending['port'] > 0 && $mail_pending['port'] <= 65535 ) : ?>
					<p><?php printf( /* translators: %d: IMAP server port */ esc_html__( 'Server port: %d.', 'ahx-wp-dms' ), (int) $mail_pending['port'] ); ?></p>
				<?php endif; ?>
				<?php
				$ahx_dms_uid_validity = $mail_pending['uidvalidity'] ?? null;
				if ( is_string( $ahx_dms_uid_validity ) && preg_match( '/^[1-9][0-9]{0,9}$/', $ahx_dms_uid_validity ) && ( strlen( $ahx_dms_uid_validity ) < 10 || strcmp( $ahx_dms_uid_validity, '4294967295' ) <= 0 ) ) :
					?>
					<p>
						<?php
						printf(
							/* translators: %s: IMAP UIDVALIDITY */
							esc_html__( 'Mailbox UIDVALIDITY: %s. Verify that it still matches before using the UID to identify the message.', 'ahx-wp-dms' ),
							esc_html( $ahx_dms_uid_validity )
						);
						?>
					</p>
				<?php else : ?>
					<p><?php esc_html_e( 'Mailbox UIDVALIDITY is unavailable. The UID alone may no longer identify the same message.', 'ahx-wp-dms' ); ?></p>
				<?php endif; ?>
				<p><?php esc_html_e( 'Check the mailbox and the DMS, including the trash, for already imported parts. Before resuming, resolve the message in the mailbox or ensure that importing it again is safe. A retry can create duplicates.', 'ahx-wp-dms' ); ?></p>
				<p><?php esc_html_e( 'After an interrupted import, check the document storage for leftover mail temporary files. Stop mail processing before removing them.', 'ahx-wp-dms' ); ?></p>
				<p><?php esc_html_e( 'An interrupted import can also leave stored files without a document record. Check references and backups before removing any files.', 'ahx-wp-dms' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="ahx_dms_mail_release" />
					<input type="hidden" name="mail_token" value="<?php echo esc_attr( $mail_pending['token'] ); ?>" />
					<?php wp_nonce_field( 'ahx_dms_mail_release', 'ahx_dms_nonce' ); ?>
					<?php if ( array_key_exists( 'receipt_token', $mail_pending ) ) : ?>
						<fieldset>
							<legend><?php esc_html_e( 'After checking this message', 'ahx-wp-dms' ); ?></legend>
							<p><label><input type="radio" name="mail_receipt_decision" value="keep" required /> <?php esc_html_e( 'Keep the repeat-import block. Resolve the unread message in the mailbox before resuming.', 'ahx-wp-dms' ); ?></label></p>
							<p><label><input type="radio" name="mail_receipt_decision" value="retry" required /> <?php esc_html_e( 'Allow this message to be imported again. This can create duplicates.', 'ahx-wp-dms' ); ?></label></p>
						</fieldset>
					<?php endif; ?>
					<p><label><input type="checkbox" name="mail_confirm" value="1" required /> <?php esc_html_e( 'I have checked the message and understand the risk of duplicate imports.', 'ahx-wp-dms' ); ?></label></p>
					<?php submit_button( __( 'Resume mail fetch', 'ahx-wp-dms' ), 'secondary' ); ?>
				</form>
			<?php else : ?>
				<p><?php esc_html_e( 'The review state is invalid and requires administrator investigation before mail fetch can resume.', 'ahx-wp-dms' ); ?></p>
			<?php endif; ?>
		</div>
	<?php endif; ?>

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
		<p><a href="<?php echo esc_url( add_query_arg( 'page', Admin::PAGE_MAILBOXES, admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Manage central mailboxes', 'ahx-wp-dms' ); ?></a></p>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Duplicate protection', 'ahx-wp-dms' ); ?></th>
				<td>
					<label><input type="checkbox" name="mail_deduplicate" value="1" <?php checked( ! empty( $options['mail_deduplicate'] ) ); ?> /> <?php esc_html_e( 'Protect new central imports against repeat imports.', 'ahx-wp-dms' ); ?></label>
					<p class="description"><?php esc_html_e( 'Applies to all central mailboxes. Earlier imports are not recognized. If the server does not supply a valid UIDVALIDITY, messages are imported without this protection and a warning is recorded. Disabling protection permits repeat imports.', 'ahx-wp-dms' ); ?></p>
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
						<?php esc_html_e( 'Delete documents, registered files and settings when the plugin is uninstalled. Old copies and inbox files are not removed.', 'ahx-wp-dms' ); ?>
					</label>
				</td>
			</tr>
		</table>

		<?php submit_button( __( 'Save settings', 'ahx-wp-dms' ) ); ?>
	</form>
</div>
