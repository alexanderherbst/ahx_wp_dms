<?php
/**
 * Template: capture/upload page.
 *
 * @package AHX\DMS
 * @var array<int, string> $categories
 * @var int                $max_mb
 * @var string[]           $extensions
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap ahx-dms-wrap">
	<h1><?php esc_html_e( 'Capture Documents', 'ahx-wp-dms' ); ?></h1>

	<p>
		<?php
		printf(
			/* translators: 1: maximum file size in MB, 2: allowed extensions */
			esc_html__( 'Maximum file size: %1$d MB. Allowed types: %2$s.', 'ahx-wp-dms' ),
			(int) $max_mb,
			esc_html( implode( ', ', $extensions ) )
		);
		?>
	</p>

	<div id="ahx-dms-dropzone" class="ahx-dms-dropzone" tabindex="0" role="button"
		aria-label="<?php esc_attr_e( 'Drop files here or press Enter to choose files', 'ahx-wp-dms' ); ?>">
		<p class="ahx-dms-dropzone-text"><?php esc_html_e( 'Drag files here or click to select', 'ahx-wp-dms' ); ?></p>
		<input type="file" id="ahx-dms-file-input" multiple class="ahx-dms-visually-hidden"
			accept="<?php echo esc_attr( '.' . implode( ',.', $extensions ) ); ?>" />
	</div>

	<p>
		<label for="ahx-dms-upload-category"><?php esc_html_e( 'Assign category to new uploads:', 'ahx-wp-dms' ); ?></label>
		<select id="ahx-dms-upload-category">
			<option value="0"><?php esc_html_e( '— none —', 'ahx-wp-dms' ); ?></option>
			<?php foreach ( $categories as $ahx_dms_term_id => $ahx_dms_term_name ) : ?>
				<option value="<?php echo (int) $ahx_dms_term_id; ?>"><?php echo esc_html( $ahx_dms_term_name ); ?></option>
			<?php endforeach; ?>
		</select>
	</p>
	<p>
		<label for="ahx-dms-upload-visibility"><?php esc_html_e( 'Document visibility', 'ahx-wp-dms' ); ?></label>
		<select id="ahx-dms-upload-visibility">
			<option value="shared"><?php esc_html_e( 'Shared with DMS users', 'ahx-wp-dms' ); ?></option>
			<option value="private"><?php esc_html_e( 'Private to me and site administrators', 'ahx-wp-dms' ); ?></option>
		</select>
	</p>

	<ul id="ahx-dms-upload-list" class="ahx-dms-upload-list" aria-live="polite"></ul>

	<noscript>
		<h2><?php esc_html_e( 'Upload without JavaScript', 'ahx-wp-dms' ); ?></h2>
	</noscript>
	<details class="ahx-dms-fallback">
		<summary><?php esc_html_e( 'Classic upload form (no JavaScript required)', 'ahx-wp-dms' ); ?></summary>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
			<input type="hidden" name="action" value="ahx_dms_upload" />
			<?php wp_nonce_field( 'ahx_dms_upload', 'ahx_dms_nonce' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="ahx_dms_files"><?php esc_html_e( 'Files', 'ahx-wp-dms' ); ?></label></th>
					<td><input type="file" id="ahx_dms_files" name="ahx_dms_files[]" multiple required /></td>
				</tr>
				<tr>
					<th scope="row"><label for="ahx_dms_category"><?php esc_html_e( 'Category', 'ahx-wp-dms' ); ?></label></th>
					<td>
						<select id="ahx_dms_category" name="category">
							<option value="0"><?php esc_html_e( '— none —', 'ahx-wp-dms' ); ?></option>
							<?php foreach ( $categories as $ahx_dms_term_id => $ahx_dms_term_name ) : ?>
								<option value="<?php echo (int) $ahx_dms_term_id; ?>"><?php echo esc_html( $ahx_dms_term_name ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="ahx_dms_visibility"><?php esc_html_e( 'Document visibility', 'ahx-wp-dms' ); ?></label></th>
					<td>
						<select id="ahx_dms_visibility" name="visibility">
							<option value="shared"><?php esc_html_e( 'Shared with DMS users', 'ahx-wp-dms' ); ?></option>
							<option value="private"><?php esc_html_e( 'Private to me and site administrators', 'ahx-wp-dms' ); ?></option>
						</select>
					</td>
				</tr>
			</table>
			<?php submit_button( __( 'Upload', 'ahx-wp-dms' ) ); ?>
		</form>
	</details>
</div>
