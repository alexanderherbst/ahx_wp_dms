<?php
/**
 * Personal mailbox configuration.
 *
 * @package AHX\DMS
 * @var array<string, mixed>|null|WP_Error $config
 * @var array<string, mixed>|null|WP_Error $list
 * @var array<string, mixed>|null|WP_Error $preview
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$ahx_dms_invalid = is_wp_error( $config );
$ahx_dms_exists  = null !== $config;
$ahx_dms_config  = is_array( $config ) ? $config : array();
?>
<div class="wrap ahx-dms-wrap">
	<h1><?php esc_html_e( 'Personal mailbox', 'ahx-wp-dms' ); ?></h1>
	<div class="notice notice-warning inline"><p><?php esc_html_e( 'Personal messages and their attachments can be inspected, but cannot yet be imported. This mailbox is not fetched automatically.', 'ahx-wp-dms' ); ?></p></div>
	<p><?php esc_html_e( "Your mailbox settings are separate from other users and this site's central mailboxes. The password is stored encrypted and is never displayed.", 'ahx-wp-dms' ); ?></p>
	<?php if ( $ahx_dms_exists && ! $ahx_dms_invalid ) : ?>
		<h2><?php esc_html_e( 'Messages', 'ahx-wp-dms' ); ?></h2>
		<?php if ( is_wp_error( $preview ) ) : ?>
			<div class="notice notice-error inline"><p><?php echo esc_html( $preview->get_error_message() ); ?></p></div>
		<?php elseif ( is_array( $preview ) ) : ?>
			<h3><?php esc_html_e( 'Selected message', 'ahx-wp-dms' ); ?></h3>
			<dl>
				<dt><?php esc_html_e( 'Date', 'ahx-wp-dms' ); ?></dt><dd><?php echo esc_html( $preview['date'] ); ?></dd>
				<dt><?php esc_html_e( 'From', 'ahx-wp-dms' ); ?></dt><dd><?php echo esc_html( $preview['from'] ); ?></dd>
				<dt><?php esc_html_e( 'Subject', 'ahx-wp-dms' ); ?></dt><dd><?php echo esc_html( $preview['subject'] ); ?></dd>
			</dl>
			<h4><?php esc_html_e( 'Attachments', 'ahx-wp-dms' ); ?></h4>
			<?php if ( array() === $preview['attachments'] ) : ?>
				<p><?php esc_html_e( 'This message has no attachments.', 'ahx-wp-dms' ); ?></p>
			<?php else : ?>
				<ul>
					<?php foreach ( $preview['attachments'] as $ahx_dms_attachment ) : ?>
						<li><?php echo esc_html( $ahx_dms_attachment['filename'] ); ?> (<?php echo esc_html( $ahx_dms_attachment['mime'] ); ?>, <?php echo esc_html( size_format( $ahx_dms_attachment['bytes'] ) ); ?>)</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=ahx-dms-personal-mail' ) ); ?>">
			<?php wp_nonce_field( 'ahx_dms_personal_list', 'ahx_dms_nonce' ); ?>
			<input type="hidden" name="ahx_dms_list_messages" value="1" />
			<input type="hidden" name="mail_page" value="1" />
			<label for="mail_filter"><?php esc_html_e( 'Show messages', 'ahx-wp-dms' ); ?></label>
			<select id="mail_filter" name="mail_filter">
				<option value="all" <?php selected( is_array( $list ) && $list['unseen_only'], false ); ?>><?php esc_html_e( 'All messages', 'ahx-wp-dms' ); ?></option>
				<option value="unseen" <?php selected( is_array( $list ) && $list['unseen_only'], true ); ?>><?php esc_html_e( 'Unread messages', 'ahx-wp-dms' ); ?></option>
			</select>
			<?php submit_button( __( 'Load messages', 'ahx-wp-dms' ), 'secondary', 'submit', false ); ?>
		</form>
		<?php if ( is_wp_error( $list ) ) : ?>
			<div class="notice notice-error inline"><p><?php echo esc_html( $list->get_error_message() ); ?></p></div>
		<?php elseif ( is_array( $list ) ) : ?>
			<table class="widefat striped">
				<thead><tr>
					<th scope="col"><?php esc_html_e( 'Status', 'ahx-wp-dms' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Date', 'ahx-wp-dms' ); ?></th>
					<th scope="col"><?php esc_html_e( 'From', 'ahx-wp-dms' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Subject', 'ahx-wp-dms' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Details', 'ahx-wp-dms' ); ?></th>
				</tr></thead>
				<tbody>
				<?php if ( array() === $list['rows'] ) : ?>
					<tr><td colspan="5"><?php esc_html_e( 'No messages on this page.', 'ahx-wp-dms' ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $list['rows'] as $ahx_dms_row ) : ?>
						<tr>
							<td><?php echo esc_html( $ahx_dms_row['unread'] ? __( 'Unread', 'ahx-wp-dms' ) : __( 'Read', 'ahx-wp-dms' ) ); ?></td>
							<td><?php echo esc_html( $ahx_dms_row['date'] ); ?></td>
							<td><?php echo esc_html( $ahx_dms_row['from'] ); ?></td>
							<td><?php echo esc_html( $ahx_dms_row['subject'] ); ?></td>
							<td>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=ahx-dms-personal-mail' ) ); ?>">
									<?php wp_nonce_field( 'ahx_dms_personal_preview', 'ahx_dms_nonce' ); ?>
									<input type="hidden" name="ahx_dms_preview_message" value="1" />
									<input type="hidden" name="selection" value="<?php echo esc_attr( $ahx_dms_row['selection'] ); ?>" />
									<?php submit_button( __( 'Show details', 'ahx-wp-dms' ), 'secondary', 'submit', false ); ?>
								</form>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
				</tbody>
			</table>
			<p>
				<?php
				printf(
					/* translators: 1: current page, 2: matching message count */
					esc_html__( 'Page %1$d; %2$d matching messages.', 'ahx-wp-dms' ),
					(int) $list['page'],
					(int) $list['total']
				);
				?>
			</p>
			<?php
			foreach ( array(
				'previous' => (int) $list['page'] - 1,
				'next'     => (int) $list['page'] + 1,
			) as $ahx_dms_direction => $ahx_dms_page ) :
				?>
				<?php if ( ( 'previous' === $ahx_dms_direction && $ahx_dms_page >= 1 ) || ( 'next' === $ahx_dms_direction && (int) $list['page'] * 10 < (int) $list['total'] ) ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=ahx-dms-personal-mail' ) ); ?>" style="display:inline-block">
						<?php wp_nonce_field( 'ahx_dms_personal_list', 'ahx_dms_nonce' ); ?>
						<input type="hidden" name="ahx_dms_list_messages" value="1" />
						<input type="hidden" name="mail_filter" value="<?php echo $list['unseen_only'] ? 'unseen' : 'all'; ?>" />
						<input type="hidden" name="mail_page" value="<?php echo (int) $ahx_dms_page; ?>" />
						<?php submit_button( 'previous' === $ahx_dms_direction ? __( 'Previous page', 'ahx-wp-dms' ) : __( 'Next page', 'ahx-wp-dms' ), 'secondary', 'submit', false ); ?>
					</form>
				<?php endif; ?>
			<?php endforeach; ?>
		<?php endif; ?>
	<?php endif; ?>
	<h2><?php esc_html_e( 'Mailbox settings', 'ahx-wp-dms' ); ?></h2>
	<?php if ( $ahx_dms_invalid ) : ?>
		<div class="notice notice-error inline"><p><?php echo esc_html( $config->get_error_message() ); ?></p></div>
	<?php else : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ahx_dms_personal_save" />
			<?php wp_nonce_field( 'ahx_dms_personal_save', 'ahx_dms_nonce' ); ?>
			<table class="form-table" role="presentation">
				<tr><th scope="row"><label for="mail_host"><?php esc_html_e( 'IMAP server', 'ahx-wp-dms' ); ?></label></th>
					<td><input required class="regular-text" id="mail_host" name="mail_host" value="<?php echo esc_attr( (string) ( $ahx_dms_config['mail_host'] ?? '' ) ); ?>" />
						<label for="mail_port"><?php esc_html_e( 'Port', 'ahx-wp-dms' ); ?></label>
						<input required type="number" min="1" max="65535" class="small-text" id="mail_port" name="mail_port" value="<?php echo (int) ( $ahx_dms_config['mail_port'] ?? 993 ); ?>" />
						<label for="mail_encryption"><?php esc_html_e( 'Encryption', 'ahx-wp-dms' ); ?></label>
						<select id="mail_encryption" name="mail_encryption">
							<option value="ssl" <?php selected( $ahx_dms_config['mail_encryption'] ?? 'ssl', 'ssl' ); ?>><?php esc_html_e( 'SSL/TLS', 'ahx-wp-dms' ); ?></option>
							<option value="tls" <?php selected( $ahx_dms_config['mail_encryption'] ?? 'ssl', 'tls' ); ?>><?php esc_html_e( 'STARTTLS', 'ahx-wp-dms' ); ?></option>
						</select></td></tr>
				<tr><th scope="row"><label for="mail_username"><?php esc_html_e( 'Username', 'ahx-wp-dms' ); ?></label></th>
					<td><input required class="regular-text" id="mail_username" name="mail_username" value="<?php echo esc_attr( (string) ( $ahx_dms_config['mail_username'] ?? '' ) ); ?>" autocomplete="off" /></td></tr>
				<tr><th scope="row"><label for="mail_password"><?php esc_html_e( 'Password', 'ahx-wp-dms' ); ?></label></th>
					<td><input type="password" class="regular-text" id="mail_password" name="mail_password" autocomplete="new-password" <?php echo $ahx_dms_exists ? '' : 'required'; ?> />
						<p class="description"><?php esc_html_e( 'Stored encrypted. Leave empty to keep the current password.', 'ahx-wp-dms' ); ?></p>
						<p class="description"><?php esc_html_e( 'Enter the password again when changing the server, port, encryption or username.', 'ahx-wp-dms' ); ?></p></td></tr>
				<tr><th scope="row"><label for="mail_mailbox"><?php esc_html_e( 'Mailbox folder', 'ahx-wp-dms' ); ?></label></th>
					<td><input required id="mail_mailbox" name="mail_mailbox" value="<?php echo esc_attr( (string) ( $ahx_dms_config['mail_mailbox'] ?? 'INBOX' ) ); ?>" /></td></tr>
				<tr><th scope="row"><label for="mail_mode"><?php esc_html_e( 'What to store', 'ahx-wp-dms' ); ?></label></th>
					<td><select id="mail_mode" name="mail_mode">
						<option value="attachments" <?php selected( $ahx_dms_config['mail_mode'] ?? 'attachments', 'attachments' ); ?>><?php esc_html_e( 'Attachments only (whole e-mail when none)', 'ahx-wp-dms' ); ?></option>
						<option value="both" <?php selected( $ahx_dms_config['mail_mode'] ?? 'attachments', 'both' ); ?>><?php esc_html_e( 'Complete e-mail and attachments separately', 'ahx-wp-dms' ); ?></option>
					</select></td></tr>
				<tr><th scope="row"><label for="mail_after"><?php esc_html_e( 'After fetching', 'ahx-wp-dms' ); ?></label></th>
					<td><select id="mail_after" name="mail_after">
						<option value="unchanged" <?php selected( $ahx_dms_config['mail_after'] ?? 'unchanged', 'unchanged' ); ?>><?php esc_html_e( 'Leave message unchanged', 'ahx-wp-dms' ); ?></option>
						<option value="mark_seen" <?php selected( $ahx_dms_config['mail_after'] ?? 'unchanged', 'mark_seen' ); ?>><?php esc_html_e( 'Mark message as read', 'ahx-wp-dms' ); ?></option>
						<option value="delete" <?php selected( $ahx_dms_config['mail_after'] ?? 'unchanged', 'delete' ); ?>><?php esc_html_e( 'Delete message from mailbox', 'ahx-wp-dms' ); ?></option>
					</select><p class="description"><?php esc_html_e( 'These import settings are saved for a future feature and currently have no effect.', 'ahx-wp-dms' ); ?></p></td></tr>
			</table>
			<?php submit_button( __( 'Save mailbox', 'ahx-wp-dms' ) ); ?>
		</form>
	<?php endif; ?>
	<?php if ( $ahx_dms_exists ) : ?>
		<?php if ( ! $ahx_dms_invalid ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ahx_dms_personal_test" />
				<?php wp_nonce_field( 'ahx_dms_personal_test', 'ahx_dms_nonce' ); ?>
				<?php submit_button( __( 'Test connection', 'ahx-wp-dms' ), 'secondary' ); ?>
			</form>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ahx_dms_personal_delete" />
			<?php wp_nonce_field( 'ahx_dms_personal_delete', 'ahx_dms_nonce' ); ?>
			<label><input type="checkbox" name="confirm" value="1" required /> <?php esc_html_e( 'Confirm removal', 'ahx-wp-dms' ); ?></label>
			<?php submit_button( __( 'Remove', 'ahx-wp-dms' ), 'secondary' ); ?>
		</form>
	<?php endif; ?>
</div>
