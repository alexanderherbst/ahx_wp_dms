<?php
/**
 * Template: import page (media library + inbox).
 *
 * @package AHX\DMS
 * @var \WP_Post[] $attachments
 * @var string     $inbox_dir
 * @var bool       $inbox_enabled
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap ahx-dms-wrap">
	<h1><?php esc_html_e( 'Import', 'ahx-wp-dms' ); ?></h1>

	<h2><?php esc_html_e( 'Watched inbox directory', 'ahx-wp-dms' ); ?></h2>
	<p>
		<?php
		printf(
			/* translators: %s: directory path */
			esc_html__( 'Files placed into %s (e.g. by a network scanner) are imported automatically every five minutes.', 'ahx-wp-dms' ),
			'<code>' . esc_html( $inbox_dir ) . '</code>'
		);
		?>
		<?php if ( ! $inbox_enabled ) : ?>
			<strong><?php esc_html_e( 'The automatic import is currently disabled in the settings.', 'ahx-wp-dms' ); ?></strong>
		<?php endif; ?>
	</p>
	<p>
		<a class="button" href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'action', 'ahx_dms_inbox_run', admin_url( 'admin-post.php' ) ), 'ahx_dms_inbox_run' ) ); ?>">
			<?php esc_html_e( 'Import now', 'ahx-wp-dms' ); ?>
		</a>
	</p>

	<hr />

	<h2><?php esc_html_e( 'Import from media library', 'ahx-wp-dms' ); ?></h2>
	<?php if ( array() === $attachments ) : ?>
		<p><?php esc_html_e( 'The media library contains no files.', 'ahx-wp-dms' ); ?></p>
	<?php else : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ahx_dms_media_import" />
			<?php wp_nonce_field( 'ahx_dms_media_import', 'ahx_dms_nonce' ); ?>
			<table class="widefat striped">
				<thead>
					<tr>
						<td class="check-column"><input type="checkbox" onclick="document.querySelectorAll('.ahx-dms-media-cb').forEach(function(c){c.checked=this.checked;}, this)" aria-label="<?php esc_attr_e( 'Select all', 'ahx-wp-dms' ); ?>" /></td>
						<th scope="col"><?php esc_html_e( 'File', 'ahx-wp-dms' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Type', 'ahx-wp-dms' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Date', 'ahx-wp-dms' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $attachments as $ahx_dms_attachment ) : ?>
						<tr>
							<th scope="row" class="check-column">
								<input type="checkbox" class="ahx-dms-media-cb" name="attachment_ids[]" value="<?php echo (int) $ahx_dms_attachment->ID; ?>" aria-label="<?php echo esc_attr( $ahx_dms_attachment->post_title ); ?>" />
							</th>
							<td><?php echo esc_html( $ahx_dms_attachment->post_title ); ?></td>
							<td><?php echo esc_html( (string) $ahx_dms_attachment->post_mime_type ); ?></td>
							<td><?php echo esc_html( get_date_from_gmt( $ahx_dms_attachment->post_date_gmt, (string) get_option( 'date_format' ) ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<?php submit_button( __( 'Import selected files', 'ahx-wp-dms' ) ); ?>
		</form>
	<?php endif; ?>
</div>
