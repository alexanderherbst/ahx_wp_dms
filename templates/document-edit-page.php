<?php
/**
 * Template: document detail/edit page.
 *
 * @package AHX\DMS
 * @var array<string, mixed>              $document
 * @var array<int, array<string, mixed>>  $versions
 * @var array<int, array<string, mixed>>  $audit
 * @var array<int, string>                $categories
 * @var array<int, array<string, mixed>>  $fields
 * @var bool                              $is_protected
 */

use AHX\DMS\Admin\Admin;
use AHX\DMS\Security\Capabilities;
use AHX\DMS\Storage\DownloadController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$ahx_dms_doc_id       = (int) $document['id'];
$ahx_dms_can_edit     = current_user_can( Capabilities::EDIT );
$ahx_dms_assigned_cat = wp_list_pluck( $document['categories'], 'id' );
?>
<div class="wrap ahx-dms-wrap">
	<h1>
		<?php echo esc_html( $document['title'] ); ?>
		<span class="ahx-dms-doc-id">#<?php echo (int) $ahx_dms_doc_id; ?></span>
	</h1>
	<p>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Admin::PAGE_DOCUMENTS ) ); ?>">&larr; <?php esc_html_e( 'Back to documents', 'ahx-wp-dms' ); ?></a>
	</p>

	<?php if ( $is_protected ) : ?>
		<div class="notice notice-info inline">
			<p>
				<?php
				printf(
					/* translators: %s: retention end date */
					esc_html__( 'This document is protected by a retention period until %s and cannot be deleted permanently before that date.', 'ahx-wp-dms' ),
					esc_html( (string) $document['retention_until'] )
				);
				?>
			</p>
		</div>
	<?php endif; ?>

	<div class="ahx-dms-columns">
		<div class="ahx-dms-col-main">
			<h2><?php esc_html_e( 'Metadata', 'ahx-wp-dms' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ahx_dms_save_document" />
				<input type="hidden" name="document_id" value="<?php echo (int) $ahx_dms_doc_id; ?>" />
				<?php wp_nonce_field( 'ahx_dms_save_document', 'ahx_dms_nonce' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="doc_title"><?php esc_html_e( 'Title', 'ahx-wp-dms' ); ?></label></th>
						<td><input type="text" class="regular-text" id="doc_title" name="doc_title" value="<?php echo esc_attr( $document['title'] ); ?>" <?php disabled( ! $ahx_dms_can_edit ); ?> required /></td>
					</tr>
					<tr>
						<th scope="row"><label for="doc_date"><?php esc_html_e( 'Document date', 'ahx-wp-dms' ); ?></label></th>
						<td><input type="date" id="doc_date" name="doc_date" value="<?php echo esc_attr( $document['doc_date'] ); ?>" <?php disabled( ! $ahx_dms_can_edit ); ?> /></td>
					</tr>
					<tr>
						<th scope="row"><label for="reference"><?php esc_html_e( 'Reference number', 'ahx-wp-dms' ); ?></label></th>
						<td><input type="text" class="regular-text" id="reference" name="reference" value="<?php echo esc_attr( $document['reference'] ); ?>" <?php disabled( ! $ahx_dms_can_edit ); ?> /></td>
					</tr>
					<tr>
						<th scope="row"><label for="amount"><?php esc_html_e( 'Amount', 'ahx-wp-dms' ); ?></label></th>
						<td>
							<input type="text" id="amount" name="amount" class="small-text" inputmode="decimal" value="<?php echo esc_attr( $document['amount'] ); ?>" <?php disabled( ! $ahx_dms_can_edit ); ?> />
							<label for="currency" class="screen-reader-text"><?php esc_html_e( 'Currency', 'ahx-wp-dms' ); ?></label>
							<input type="text" id="currency" name="currency" class="small-text" maxlength="3" placeholder="EUR" value="<?php echo esc_attr( $document['currency'] ); ?>" <?php disabled( ! $ahx_dms_can_edit ); ?> />
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="due_date"><?php esc_html_e( 'Due / follow-up date', 'ahx-wp-dms' ); ?></label></th>
						<td><input type="date" id="due_date" name="due_date" value="<?php echo esc_attr( $document['due_date'] ); ?>" <?php disabled( ! $ahx_dms_can_edit ); ?> /></td>
					</tr>
					<tr>
						<th scope="row"><label for="ahx-dms-categories"><?php esc_html_e( 'Categories', 'ahx-wp-dms' ); ?></label></th>
						<td>
							<select id="ahx-dms-categories" name="categories[]" multiple size="4" <?php disabled( ! $ahx_dms_can_edit ); ?>>
								<?php foreach ( $categories as $ahx_dms_term_id => $ahx_dms_term_name ) : ?>
									<option value="<?php echo (int) $ahx_dms_term_id; ?>" <?php selected( in_array( $ahx_dms_term_id, $ahx_dms_assigned_cat, true ) ); ?>>
										<?php echo esc_html( $ahx_dms_term_name ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="correspondents"><?php esc_html_e( 'Correspondents', 'ahx-wp-dms' ); ?></label></th>
						<td>
							<input type="text" class="regular-text" id="correspondents" name="correspondents" value="<?php echo esc_attr( implode( ', ', wp_list_pluck( $document['correspondents'], 'name' ) ) ); ?>" <?php disabled( ! $ahx_dms_can_edit ); ?> />
							<p class="description"><?php esc_html_e( 'Comma separated. New names are created automatically.', 'ahx-wp-dms' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="tags"><?php esc_html_e( 'Tags', 'ahx-wp-dms' ); ?></label></th>
						<td><input type="text" class="regular-text" id="tags" name="tags" value="<?php echo esc_attr( implode( ', ', wp_list_pluck( $document['tags'], 'name' ) ) ); ?>" <?php disabled( ! $ahx_dms_can_edit ); ?> /></td>
					</tr>
					<tr>
						<th scope="row"><label for="notes"><?php esc_html_e( 'Notes', 'ahx-wp-dms' ); ?></label></th>
						<td><textarea id="notes" name="notes" class="large-text" rows="4" <?php disabled( ! $ahx_dms_can_edit ); ?>><?php echo esc_textarea( $document['notes'] ); ?></textarea></td>
					</tr>
					<?php foreach ( $fields as $ahx_dms_field ) : ?>
						<tr>
							<th scope="row">
								<label for="cf_<?php echo esc_attr( $ahx_dms_field['field_key'] ); ?>"><?php echo esc_html( $ahx_dms_field['label'] ); ?></label>
							</th>
							<td>
								<?php
								$ahx_dms_cf_value = (string) ( $document['custom_fields'][ $ahx_dms_field['field_key'] ] ?? '' );
								$ahx_dms_cf_name  = 'custom_fields[' . $ahx_dms_field['field_key'] . ']';
								$ahx_dms_cf_id    = 'cf_' . $ahx_dms_field['field_key'];
								if ( 'select' === $ahx_dms_field['field_type'] ) :
									?>
									<select id="<?php echo esc_attr( $ahx_dms_cf_id ); ?>" name="<?php echo esc_attr( $ahx_dms_cf_name ); ?>" <?php disabled( ! $ahx_dms_can_edit ); ?>>
										<option value=""><?php esc_html_e( '— none —', 'ahx-wp-dms' ); ?></option>
										<?php foreach ( (array) $ahx_dms_field['field_options'] as $ahx_dms_option ) : ?>
											<option value="<?php echo esc_attr( $ahx_dms_option ); ?>" <?php selected( $ahx_dms_cf_value, $ahx_dms_option ); ?>><?php echo esc_html( $ahx_dms_option ); ?></option>
										<?php endforeach; ?>
									</select>
								<?php elseif ( 'date' === $ahx_dms_field['field_type'] ) : ?>
									<input type="date" id="<?php echo esc_attr( $ahx_dms_cf_id ); ?>" name="<?php echo esc_attr( $ahx_dms_cf_name ); ?>" value="<?php echo esc_attr( $ahx_dms_cf_value ); ?>" <?php disabled( ! $ahx_dms_can_edit ); ?> />
								<?php elseif ( 'number' === $ahx_dms_field['field_type'] ) : ?>
									<input type="number" step="any" id="<?php echo esc_attr( $ahx_dms_cf_id ); ?>" name="<?php echo esc_attr( $ahx_dms_cf_name ); ?>" value="<?php echo esc_attr( $ahx_dms_cf_value ); ?>" <?php disabled( ! $ahx_dms_can_edit ); ?> />
								<?php else : ?>
									<input type="text" class="regular-text" id="<?php echo esc_attr( $ahx_dms_cf_id ); ?>" name="<?php echo esc_attr( $ahx_dms_cf_name ); ?>" value="<?php echo esc_attr( $ahx_dms_cf_value ); ?>" <?php disabled( ! $ahx_dms_can_edit ); ?> />
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					<?php if ( current_user_can( Capabilities::MANAGE_SETTINGS ) ) : ?>
						<tr>
							<th scope="row"><label for="retention_until"><?php esc_html_e( 'Retention until', 'ahx-wp-dms' ); ?></label></th>
							<td>
								<input type="date" id="retention_until" name="retention_until" value="<?php echo esc_attr( $document['retention_until'] ); ?>" />
								<p class="description"><?php esc_html_e( 'Until this date the document cannot be deleted permanently.', 'ahx-wp-dms' ); ?></p>
							</td>
						</tr>
					<?php endif; ?>
				</table>
				<?php
				if ( $ahx_dms_can_edit ) {
					submit_button( __( 'Save document', 'ahx-wp-dms' ) );
				}
				?>
			</form>
		</div>

		<div class="ahx-dms-col-side">
			<h2><?php esc_html_e( 'File versions', 'ahx-wp-dms' ); ?></h2>
			<table class="widefat striped">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Version', 'ahx-wp-dms' ); ?></th>
						<th scope="col"><?php esc_html_e( 'File', 'ahx-wp-dms' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Size', 'ahx-wp-dms' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Captured', 'ahx-wp-dms' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Actions', 'ahx-wp-dms' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $versions as $ahx_dms_version ) : ?>
						<tr>
							<td>v<?php echo (int) $ahx_dms_version['version_no']; ?></td>
							<td><?php echo esc_html( (string) $ahx_dms_version['original_filename'] ); ?></td>
							<td><?php echo esc_html( size_format( (int) $ahx_dms_version['file_size'] ) ); ?></td>
							<td><?php echo esc_html( get_date_from_gmt( (string) $ahx_dms_version['created_at'], get_option( 'date_format' ) . ' H:i' ) ); ?></td>
							<td>
								<a href="<?php echo esc_url( DownloadController::url( (int) $ahx_dms_version['id'] ) ); ?>"><?php esc_html_e( 'Download', 'ahx-wp-dms' ); ?></a>
								<?php if ( in_array( (string) $ahx_dms_version['mime_type'], array( 'application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'text/plain' ), true ) ) : ?>
									· <a href="<?php echo esc_url( DownloadController::url( (int) $ahx_dms_version['id'], true ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Preview', 'ahx-wp-dms' ); ?></a>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<?php if ( current_user_can( Capabilities::UPLOAD ) ) : ?>
				<h3><?php esc_html_e( 'Upload new version', 'ahx-wp-dms' ); ?></h3>
				<div id="ahx-dms-version-upload" data-document-id="<?php echo (int) $ahx_dms_doc_id; ?>">
					<input type="file" id="ahx-dms-version-file" />
					<button type="button" class="button" id="ahx-dms-version-submit"><?php esc_html_e( 'Upload version', 'ahx-wp-dms' ); ?></button>
					<span id="ahx-dms-version-status" aria-live="polite"></span>
				</div>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Recent activity', 'ahx-wp-dms' ); ?></h2>
			<table class="widefat striped">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Date', 'ahx-wp-dms' ); ?></th>
						<th scope="col"><?php esc_html_e( 'User', 'ahx-wp-dms' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Action', 'ahx-wp-dms' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $audit as $ahx_dms_entry ) : ?>
						<tr>
							<td><?php echo esc_html( get_date_from_gmt( (string) $ahx_dms_entry['created_at'], get_option( 'date_format' ) . ' H:i' ) ); ?></td>
							<td>
								<?php
								$ahx_dms_user = get_userdata( (int) $ahx_dms_entry['user_id'] );
								echo esc_html( $ahx_dms_user ? $ahx_dms_user->display_name : __( 'System', 'ahx-wp-dms' ) );
								?>
							</td>
							<td><?php echo esc_html( (string) $ahx_dms_entry['action'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>
</div>
