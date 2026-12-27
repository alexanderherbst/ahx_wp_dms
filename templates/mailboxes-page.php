<?php
/**
 * Central mailbox administration.
 *
 * @package AHX\DMS
 * @var array<string, array<string, mixed>> $mailboxes
 * @var array<string, mixed> $editing
 * @var string $edit_id
 * @var mixed $pending
 * @var bool $cron_secret_configured
 * @var string $cron_endpoint
 * @var bool $sodium_available
 * @var array<string, mixed>|null|WP_Error $mail_run_status
 */

use AHX\DMS\Admin\Admin;
use AHX\DMS\Mail\CentralMailboxes;
use AHX\DMS\Setup\Cron;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$ahx_dms_settings_url = add_query_arg( 'page', Admin::PAGE_SETTINGS, admin_url( 'admin.php' ) );
$ahx_dms_page_url     = add_query_arg( 'page', Admin::PAGE_MAILBOXES, admin_url( 'admin.php' ) );
?>
<div class="wrap ahx-dms-wrap">
	<h1><?php esc_html_e( 'Central mailboxes', 'ahx-wp-dms' ); ?></h1>
	<p><?php esc_html_e( 'All mailboxes share one review lock. If an import needs review, all fetches and changes to these mailboxes pause until the review is resolved in the general settings. Configure each mailbox only once to reduce duplicate imports.', 'ahx-wp-dms' ); ?></p>
	<p><?php esc_html_e( 'Directly matching additional mailboxes are rejected, including disabled ones. A disabled original central mailbox does not block another mailbox, but cannot be fetched manually or enabled while a matching additional mailbox exists. Server and account aliases cannot be detected automatically.', 'ahx-wp-dms' ); ?></p>
	<div class="notice notice-warning inline"><p><?php esc_html_e( 'E-mail capture is not yet verified for production: MIME support is incomplete and failures may create duplicates or leave mailbox status uncertain. Test only with a disposable mailbox and copies of messages.', 'ahx-wp-dms' ); ?></p></div>
	<?php if ( ! $sodium_available ) : ?>
		<div class="notice notice-error inline"><p><?php esc_html_e( 'The PHP sodium extension is missing. Mailbox passwords cannot be stored securely, therefore e-mail capture is unavailable.', 'ahx-wp-dms' ); ?></p></div>
	<?php endif; ?>
	<p><?php esc_html_e( 'The complete encoded e-mail is limited to 32 MiB, regardless of the file size setting. Larger messages remain unread.', 'ahx-wp-dms' ); ?></p>
	<?php if ( null !== $pending ) : ?>
		<div class="notice notice-error inline"><p><?php esc_html_e( 'Mail fetch is paused until the previous message has been checked.', 'ahx-wp-dms' ); ?> <a href="<?php echo esc_url( $ahx_dms_settings_url ); ?>"><?php esc_html_e( 'General settings', 'ahx-wp-dms' ); ?></a></p></div>
	<?php endif; ?>

	<h2><?php esc_html_e( 'Scheduled mail run status', 'ahx-wp-dms' ); ?></h2>
	<p><?php esc_html_e( 'Shows the latest WP-Cron or external scheduled run, not manual mailbox fetches. Check this page and configure independent monitoring; this display does not send alerts.', 'ahx-wp-dms' ); ?></p>
	<?php if ( is_wp_error( $mail_run_status ) ) : ?>
		<div class="notice notice-error inline"><p><?php echo esc_html( $mail_run_status->get_error_message() ); ?></p></div>
	<?php elseif ( null === $mail_run_status ) : ?>
		<div class="notice notice-warning inline"><p><?php esc_html_e( 'No scheduled mail run has been recorded yet.', 'ahx-wp-dms' ); ?></p></div>
	<?php else : ?>
		<?php
		$ahx_dms_timestamp = 'running' === $mail_run_status['state'] ? $mail_run_status['started_at'] : $mail_run_status['finished_at'];
		$ahx_dms_stale = $ahx_dms_timestamp > time() || time() - $ahx_dms_timestamp > Cron::MAIL_STATUS_STALE_SECONDS;
		$ahx_dms_notice = 'error' === $mail_run_status['state'] ? 'error' : ( $ahx_dms_stale || 'review_required' === $mail_run_status['state'] ? 'warning' : 'info' );
		$ahx_dms_date = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $ahx_dms_timestamp );
		?>
		<div class="notice notice-<?php echo esc_attr( $ahx_dms_notice ); ?> inline">
			<p>
				<?php if ( 'running' === $mail_run_status['state'] ) : ?>
					<?php printf( /* translators: %s: local date and time */ esc_html__( 'The latest scheduled run started at %s. It may still be running or may have been interrupted.', 'ahx-wp-dms' ), esc_html( $ahx_dms_date ) ); ?>
				<?php else : ?>
					<?php printf( /* translators: %s: local date and time */ esc_html__( 'The latest scheduled run finished at %s.', 'ahx-wp-dms' ), esc_html( $ahx_dms_date ) ); ?>
					<?php if ( 'error' === $mail_run_status['state'] ) : ?>
						<?php esc_html_e( 'The run failed. Check the server logs.', 'ahx-wp-dms' ); ?>
					<?php elseif ( 'review_required' === $mail_run_status['state'] ) : ?>
						<?php esc_html_e( 'Review is required: check the mail review state and server logs.', 'ahx-wp-dms' ); ?>
					<?php else : ?>
						<?php esc_html_e( 'The run reported no errors.', 'ahx-wp-dms' ); ?>
					<?php endif; ?>
				<?php endif; ?>
			</p>
			<?php if ( $ahx_dms_stale ) : ?>
				<p><?php esc_html_e( 'The recorded time is more than one hour old or in the future. Check scheduling, the server clock and whether the run was interrupted.', 'ahx-wp-dms' ); ?></p>
			<?php endif; ?>
			<?php if ( in_array( $mail_run_status['state'], array( 'completed', 'review_required' ), true ) ) : ?>
				<p>
					<?php
					printf(
						/* translators: 1: attempted mailboxes, 2: fetched messages, 3: documents, 4: failures, 5: unprotected mailboxes */
						esc_html__( 'Mailboxes attempted: %1$d; messages fetched: %2$d; documents created: %3$d; failures: %4$d; mailboxes without verified repeat protection: %5$d.', 'ahx-wp-dms' ),
						(int) $mail_run_status['mailboxes'],
						(int) $mail_run_status['fetched'],
						(int) $mail_run_status['documents'],
						(int) $mail_run_status['failed'],
						(int) $mail_run_status['unprotected']
					);
					?>
				</p>
				<?php if ( isset( $mail_run_status['observed_mailboxes'], $mail_run_status['unseen_at_start'] ) ) : ?>
					<p>
						<?php
						printf(
							/* translators: 1: unread messages at search time, 2: mailboxes returning a result */
							esc_html__( 'Unread messages at search time: %1$d across %2$d mailboxes that returned a result. This is not the current remaining count.', 'ahx-wp-dms' ),
							(int) $mail_run_status['unseen_at_start'],
							(int) $mail_run_status['observed_mailboxes']
						);
						?>
					</p>
				<?php endif; ?>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<h2><?php esc_html_e( 'External cron-job.org trigger', 'ahx-wp-dms' ); ?></h2>
	<p><?php esc_html_e( 'Configure cron-job.org to send HTTPS POST requests to this endpoint with the header Authorization: Bearer <secret>. The secret is displayed only once; store it securely. The endpoint processes enabled central mailboxes and is limited to one request per minute.', 'ahx-wp-dms' ); ?></p>
	<p><strong><?php esc_html_e( 'Endpoint:', 'ahx-wp-dms' ); ?></strong> <code><?php echo esc_url( $cron_endpoint ); ?></code></p>
	<p><?php echo $cron_secret_configured ? esc_html__( 'A bearer secret is configured.', 'ahx-wp-dms' ) : esc_html__( 'No bearer secret is configured; the external endpoint is disabled.', 'ahx-wp-dms' ); ?></p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="ahx_dms_mail_cron_secret" />
		<input type="hidden" name="operation" value="generate" />
		<?php wp_nonce_field( 'ahx_dms_mail_cron_secret', 'ahx_dms_nonce' ); ?>
		<?php submit_button( $cron_secret_configured ? __( 'Rotate bearer secret', 'ahx-wp-dms' ) : __( 'Generate bearer secret', 'ahx-wp-dms' ), 'secondary', 'submit', false ); ?>
	</form>
	<?php if ( $cron_secret_configured ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ahx_dms_mail_cron_secret" />
			<input type="hidden" name="operation" value="revoke" />
			<?php wp_nonce_field( 'ahx_dms_mail_cron_secret', 'ahx_dms_nonce' ); ?>
			<label><input type="checkbox" name="confirm" value="1" required /> <?php esc_html_e( 'Confirm revocation', 'ahx-wp-dms' ); ?></label>
			<?php submit_button( __( 'Revoke bearer secret', 'ahx-wp-dms' ), 'secondary', 'submit', false ); ?>
		</form>
	<?php endif; ?>

	<h2><?php esc_html_e( 'Configured mailboxes', 'ahx-wp-dms' ); ?></h2>
	<div style="overflow-x:auto">
	<table class="widefat striped">
		<thead><tr>
			<th scope="col"><?php esc_html_e( 'Name', 'ahx-wp-dms' ); ?></th>
			<th scope="col"><?php esc_html_e( 'IMAP server', 'ahx-wp-dms' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Username', 'ahx-wp-dms' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Automatic fetch', 'ahx-wp-dms' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Actions', 'ahx-wp-dms' ); ?></th>
		</tr></thead>
		<tbody>
		<?php foreach ( $mailboxes as $ahx_dms_mailbox_id => $ahx_dms_mailbox ) : ?>
			<tr>
				<td><?php echo esc_html( is_string( $ahx_dms_mailbox['name'] ?? null ) ? $ahx_dms_mailbox['name'] : '' ); ?></td>
				<td><?php echo esc_html( is_string( $ahx_dms_mailbox['mail_host'] ?? null ) ? $ahx_dms_mailbox['mail_host'] : '' ); ?></td>
				<td><?php echo esc_html( is_string( $ahx_dms_mailbox['mail_username'] ?? null ) ? $ahx_dms_mailbox['mail_username'] : '' ); ?></td>
				<td><?php echo ! empty( $ahx_dms_mailbox['mail_enabled'] ) ? esc_html__( 'Enabled', 'ahx-wp-dms' ) : esc_html__( 'Disabled', 'ahx-wp-dms' ); ?></td>
				<td>
					<a class="button" href="<?php echo esc_url( add_query_arg( 'mailbox', $ahx_dms_mailbox_id, $ahx_dms_page_url ) ); ?>"><?php esc_html_e( 'Edit', 'ahx-wp-dms' ); ?></a>
					<?php
					foreach ( array(
						'test' => __( 'Test connection', 'ahx-wp-dms' ),
						'run'  => __( 'Fetch now', 'ahx-wp-dms' ),
					) as $ahx_dms_action => $ahx_dms_label ) :
						?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block">
							<input type="hidden" name="action" value="<?php echo esc_attr( 'ahx_dms_mailbox_' . $ahx_dms_action ); ?>" />
							<input type="hidden" name="mailbox_id" value="<?php echo esc_attr( $ahx_dms_mailbox_id ); ?>" />
												<?php wp_nonce_field( 'ahx_dms_mailbox_' . $ahx_dms_action, 'ahx_dms_nonce' ); ?>
							<button type="submit" class="button"><?php echo esc_html( $ahx_dms_label ); ?></button>
						</form>
					<?php endforeach; ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block">
						<input type="hidden" name="action" value="ahx_dms_mailbox_delete" />
						<input type="hidden" name="mailbox_id" value="<?php echo esc_attr( $ahx_dms_mailbox_id ); ?>" />
						<?php wp_nonce_field( 'ahx_dms_mailbox_delete', 'ahx_dms_nonce' ); ?>
						<label><input type="checkbox" name="confirm" value="1" required /> <?php esc_html_e( 'Confirm removal', 'ahx-wp-dms' ); ?></label>
						<button type="submit" class="button"><?php esc_html_e( 'Remove', 'ahx-wp-dms' ); ?></button>
					</form>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	</div>

	<h2><?php echo '' === $edit_id ? esc_html__( 'Add central mailbox', 'ahx-wp-dms' ) : esc_html__( 'Edit central mailbox', 'ahx-wp-dms' ); ?></h2>
	<?php if ( CentralMailboxes::ORIGINAL_ID === $edit_id ) : ?>
		<p><strong><?php esc_html_e( 'Original central mailbox', 'ahx-wp-dms' ); ?></strong></p>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="ahx_dms_mailbox_save" />
		<input type="hidden" name="mailbox_id" value="<?php echo esc_attr( $edit_id ); ?>" />
		<?php wp_nonce_field( 'ahx_dms_mailbox_save', 'ahx_dms_nonce' ); ?>
		<table class="form-table" role="presentation">
			<?php if ( CentralMailboxes::ORIGINAL_ID !== $edit_id ) : ?>
			<tr><th scope="row"><label for="name"><?php esc_html_e( 'Name', 'ahx-wp-dms' ); ?></label></th>
				<td><input required class="regular-text" id="name" name="name" maxlength="190" value="<?php echo esc_attr( (string) ( $editing['name'] ?? '' ) ); ?>" /></td></tr>
			<?php endif; ?>
			<tr><th scope="row"><?php esc_html_e( 'Automatic fetch', 'ahx-wp-dms' ); ?></th>
				<td><label><input type="checkbox" name="mail_enabled" value="1" <?php checked( ! empty( $editing['mail_enabled'] ) ); ?> /> <?php esc_html_e( 'Fetch documents from a mailbox every fifteen minutes', 'ahx-wp-dms' ); ?></label></td></tr>
			<tr><th scope="row"><label for="mail_host"><?php esc_html_e( 'IMAP server', 'ahx-wp-dms' ); ?></label></th>
				<td><input required class="regular-text" id="mail_host" name="mail_host" value="<?php echo esc_attr( (string) ( $editing['mail_host'] ?? '' ) ); ?>" />
					<label for="mail_port"><?php esc_html_e( 'Port', 'ahx-wp-dms' ); ?></label>
					<input required type="number" min="1" max="65535" class="small-text" id="mail_port" name="mail_port" value="<?php echo (int) ( $editing['mail_port'] ?? 993 ); ?>" />
					<label for="mail_encryption"><?php esc_html_e( 'Encryption', 'ahx-wp-dms' ); ?></label>
					<select id="mail_encryption" name="mail_encryption">
						<option value="ssl" <?php selected( $editing['mail_encryption'] ?? 'ssl', 'ssl' ); ?>><?php esc_html_e( 'SSL/TLS', 'ahx-wp-dms' ); ?></option>
						<option value="tls" <?php selected( $editing['mail_encryption'] ?? 'ssl', 'tls' ); ?>><?php esc_html_e( 'STARTTLS', 'ahx-wp-dms' ); ?></option>
						<?php if ( CentralMailboxes::ORIGINAL_ID === $edit_id ) : ?>
							<option value="none" <?php selected( $editing['mail_encryption'] ?? 'ssl', 'none' ); ?>><?php esc_html_e( 'None (not recommended)', 'ahx-wp-dms' ); ?></option>
						<?php endif; ?>
					</select></td></tr>
			<tr><th scope="row"><label for="mail_username"><?php esc_html_e( 'Username', 'ahx-wp-dms' ); ?></label></th>
				<td><input required class="regular-text" id="mail_username" name="mail_username" value="<?php echo esc_attr( (string) ( $editing['mail_username'] ?? '' ) ); ?>" autocomplete="off" /></td></tr>
			<tr><th scope="row"><label for="mail_password"><?php esc_html_e( 'Password', 'ahx-wp-dms' ); ?></label></th>
				<td><input type="password" class="regular-text" id="mail_password" name="mail_password" autocomplete="new-password" <?php echo '' === $edit_id ? 'required' : ''; ?> />
					<p class="description"><?php esc_html_e( 'Stored encrypted. Leave empty to keep the current password.', 'ahx-wp-dms' ); ?></p>
					<p class="description"><?php esc_html_e( 'Enter the password again when changing the server, port, encryption or username.', 'ahx-wp-dms' ); ?></p>
					<?php if ( CentralMailboxes::ORIGINAL_ID === $edit_id ) : ?>
						<label><input type="checkbox" name="mail_clear_password" value="1" /> <?php esc_html_e( 'Remove the stored mailbox password (automatic fetch must be disabled).', 'ahx-wp-dms' ); ?></label>
					<?php endif; ?></td></tr>
			<tr><th scope="row"><label for="mail_mailbox"><?php esc_html_e( 'Mailbox folder', 'ahx-wp-dms' ); ?></label></th>
				<td><input required id="mail_mailbox" name="mail_mailbox" value="<?php echo esc_attr( (string) ( $editing['mail_mailbox'] ?? 'INBOX' ) ); ?>" /></td></tr>
			<tr><th scope="row"><label for="mail_mode"><?php esc_html_e( 'What to store', 'ahx-wp-dms' ); ?></label></th>
				<td><select id="mail_mode" name="mail_mode">
					<option value="both" <?php selected( $editing['mail_mode'] ?? 'both', 'both' ); ?>><?php esc_html_e( 'Complete e-mail and attachments separately', 'ahx-wp-dms' ); ?></option>
					<option value="attachments" <?php selected( $editing['mail_mode'] ?? 'both', 'attachments' ); ?>><?php esc_html_e( 'Attachments only (whole e-mail when none)', 'ahx-wp-dms' ); ?></option>
					<option value="eml" <?php selected( $editing['mail_mode'] ?? 'both', 'eml' ); ?>><?php esc_html_e( 'Complete e-mail only (.eml)', 'ahx-wp-dms' ); ?></option>
				</select></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Original e-mail', 'ahx-wp-dms' ); ?></th>
				<td><label><input type="checkbox" name="mail_link_original" value="1" <?php checked( ! empty( $editing['mail_link_original'] ) ); ?> /> <?php esc_html_e( 'Link the original e-mail to its attachments and show it in the e-mail archive instead of the document list.', 'ahx-wp-dms' ); ?></label>
					<p class="description"><?php esc_html_e( 'Only applies when storing the complete e-mail and attachments separately. E-mails without attachments remain in the document list.', 'ahx-wp-dms' ); ?></p></td></tr>
			<tr><th scope="row"><label for="mail_after"><?php esc_html_e( 'After fetching', 'ahx-wp-dms' ); ?></label></th>
				<td><select id="mail_after" name="mail_after">
					<option value="mark_seen" <?php selected( $editing['mail_after'] ?? 'mark_seen', 'mark_seen' ); ?>><?php esc_html_e( 'Mark message as read', 'ahx-wp-dms' ); ?></option>
					<option value="delete" <?php selected( $editing['mail_after'] ?? 'mark_seen', 'delete' ); ?>><?php esc_html_e( 'Delete message from mailbox', 'ahx-wp-dms' ); ?></option>
					<?php if ( CentralMailboxes::ORIGINAL_ID !== $edit_id ) : ?>
						<option value="move" <?php selected( $editing['mail_after'] ?? 'mark_seen', 'move' ); ?>><?php esc_html_e( 'Move message to another IMAP folder', 'ahx-wp-dms' ); ?></option>
					<?php endif; ?>
				</select><p class="description"><?php esc_html_e( 'Deletion requires UIDPLUS. Moving uses UID MOVE or a UIDPLUS-safe copy and delete; check both folders after any failed operation.', 'ahx-wp-dms' ); ?></p></td></tr>
			<?php if ( CentralMailboxes::ORIGINAL_ID !== $edit_id ) : ?>
			<tr><th scope="row"><label for="mail_move_to"><?php esc_html_e( 'Move destination folder', 'ahx-wp-dms' ); ?></label></th>
				<td><input id="mail_move_to" name="mail_move_to" class="regular-text" value="<?php echo esc_attr( (string) ( $editing['mail_move_to'] ?? '' ) ); ?>" />
					<p class="description"><?php esc_html_e( 'Required only when moving messages. A missing destination folder is created in the same IMAP account if permitted by the server. Only printable ASCII folder names up to 255 bytes are supported.', 'ahx-wp-dms' ); ?></p></td></tr>
			<?php endif; ?>
		</table>
		<?php submit_button( __( 'Save mailbox', 'ahx-wp-dms' ) ); ?>
		<?php
		if ( '' !== $edit_id ) :
			?>
			<a href="<?php echo esc_url( $ahx_dms_page_url ); ?>"><?php esc_html_e( 'Cancel', 'ahx-wp-dms' ); ?></a><?php endif; ?>
	</form>
</div>
