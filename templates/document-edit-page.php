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
 * @var array<int, array<string, mixed>>  $filing_preview
 * @var string                            $filing_preview_error
 * @var bool                              $filing_private_notice
 * @var bool                              $filing_pending
 */

use AHX\DMS\Admin\Admin;
use AHX\DMS\Domain\VersionRepository;
use AHX\DMS\Security\Capabilities;
use AHX\DMS\Storage\DownloadController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$ahx_dms_doc_id       = (int) $document['id'];
$ahx_dms_can_edit     = current_user_can( Capabilities::EDIT );
$ahx_dms_assigned_cat = wp_list_pluck( $document['categories'], 'id' );
$ahx_dms_type_rules   = $types[ $document['document_type'] ]['fields'] ?? array();
$ahx_dms_condition    = $types[ $document['document_type'] ]['conditional_required'] ?? null;
$ahx_dms_required_marker = static function ( string $field ) use ( $ahx_dms_type_rules, $ahx_dms_condition, $document ): void {
	$condition_values = is_array( $ahx_dms_condition ) ? ( $ahx_dms_condition['values'] ?? array( $ahx_dms_condition['value'] ?? '' ) ) : array();
	$conditional = is_array( $ahx_dms_condition ) && is_array( $condition_values ) && $field === $ahx_dms_condition['field'] && in_array( $document['custom_fields'][ substr( $ahx_dms_condition['source'], 7 ) ] ?? '', $condition_values, true );
	if ( 'title' === $field || 'required' === ( $ahx_dms_type_rules[ $field ] ?? '' ) || $conditional ) {
		echo '<span class="ahx-required-marker" aria-hidden="true"> *</span>';
	}
};
?>
<div class="wrap ahx-dms-wrap">
	<h1>
		<?php echo esc_html( $document['title'] ); ?>
		<span class="ahx-dms-doc-id">#<?php echo (int) $ahx_dms_doc_id; ?></span>
	</h1>
	<p>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Admin::PAGE_DOCUMENTS ) ); ?>">&larr; <?php esc_html_e( 'Back to documents', 'ahx-wp-dms' ); ?></a>
	</p>
	<?php if ( $original_id > 0 ) : ?>
		<p><a href="<?php echo esc_url( add_query_arg( array( 'page' => Admin::PAGE_DOCUMENT, 'doc' => $original_id ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Original e-mail', 'ahx-wp-dms' ); ?></a></p>
	<?php endif; ?>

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

	<?php if ( $filing_private_notice ) : ?>
		<div class="notice notice-info inline"><p><?php esc_html_e( 'Automatic filing is not applied to private documents yet. No automatic folder assignments were changed.', 'ahx-wp-dms' ); ?></p></div>
	<?php endif; ?>
	<?php if ( $filing_pending ) : ?>
		<div class="notice notice-error inline"><p><?php esc_html_e( 'Automatic filing needs attention. Review the preview, correct the issue, then run reconciliation again.', 'ahx-wp-dms' ); ?></p></div>
	<?php endif; ?>
	<?php if ( $ahx_dms_can_edit && 'publish' === $document['status'] && ! $filing_private_notice ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ahx_dms_reconcile_filing" />
			<input type="hidden" name="document_id" value="<?php echo (int) $ahx_dms_doc_id; ?>" />
			<?php wp_nonce_field( 'ahx_dms_reconcile_filing_' . $ahx_dms_doc_id, 'ahx_dms_reconcile_nonce' ); ?>
			<?php submit_button( __( 'Reconcile automatic filing', 'ahx-wp-dms' ), 'secondary', 'submit', false ); ?>
			<p class="description"><?php esc_html_e( 'Check and apply filing rules for this document without changing its metadata.', 'ahx-wp-dms' ); ?></p>
		</form>
	<?php endif; ?>

	<?php if ( $filing_preview || '' !== $filing_preview_error ) : ?>
		<?php
		$ahx_dms_filing_sources = array(
			'doc_date'             => __( 'Document date', 'ahx-wp-dms' ),
			'due_date'             => __( 'Due / follow-up date', 'ahx-wp-dms' ),
			'retention_until'      => __( 'Retention until', 'ahx-wp-dms' ),
			'document_type'        => __( 'Document type', 'ahx-wp-dms' ),
			'primary_correspondent' => __( 'Primary correspondent', 'ahx-wp-dms' ),
			'correspondents'       => __( 'Correspondents', 'ahx-wp-dms' ),
			'categories'           => __( 'Categories', 'ahx-wp-dms' ),
			'tags'                 => __( 'Tags', 'ahx-wp-dms' ),
		);
		foreach ( $fields as $ahx_dms_filing_field ) {
			$ahx_dms_filing_sources[ 'custom.' . $ahx_dms_filing_field['field_key'] ] = $ahx_dms_filing_field['label'];
		}
		?>
		<h2><?php esc_html_e( 'Automatic filing preview', 'ahx-wp-dms' ); ?></h2>
		<p class="description"><?php esc_html_e( 'This is a read-only preview. It does not create folders or change document assignments.', 'ahx-wp-dms' ); ?></p>
		<?php if ( $ahx_dms_can_edit && 'publish' === $document['status'] && ! $filing_private_notice ) : ?>
			<p class="description"><?php esc_html_e( 'Removing an exception affects every rule for that path and immediately reconciles the entire document.', 'ahx-wp-dms' ); ?></p>
		<?php endif; ?>
		<?php if ( '' !== $filing_preview_error ) : ?>
			<div class="notice notice-error inline"><p><?php echo esc_html( $filing_preview_error ); ?></p></div>
		<?php else : ?>
			<table class="widefat striped">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Rule ID', 'ahx-wp-dms' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Root folder', 'ahx-wp-dms' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Result', 'ahx-wp-dms' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $filing_preview as $ahx_dms_rule_preview ) : ?>
						<tr>
							<th scope="row"><code><?php echo esc_html( $ahx_dms_rule_preview['rule_id'] ); ?></code></th>
							<td><?php echo esc_html( $ahx_dms_rule_preview['root_name'] ); ?></td>
							<td>
								<?php if ( 'incomplete' === $ahx_dms_rule_preview['status'] ) : ?>
									<strong><?php esc_html_e( 'Incomplete', 'ahx-wp-dms' ); ?></strong>
									<p><?php esc_html_e( 'No proposed paths; existing automatic assignments would be preserved.', 'ahx-wp-dms' ); ?></p>
									<p>
										<?php esc_html_e( 'Missing data:', 'ahx-wp-dms' ); ?>
										<?php
										$ahx_dms_missing_labels = array_map(
											static fn( string $source ): string => $ahx_dms_filing_sources[ $source ] ?? $source,
											$ahx_dms_rule_preview['missing']
										);
										echo esc_html( implode( ', ', $ahx_dms_missing_labels ) );
										?>
									</p>
								<?php else : ?>
									<strong><?php esc_html_e( 'Ready', 'ahx-wp-dms' ); ?></strong>
									<ul>
										<?php foreach ( $ahx_dms_rule_preview['paths'] as $ahx_dms_path_index => $ahx_dms_path ) : ?>
											<?php
											$ahx_dms_path_labels = array( $ahx_dms_rule_preview['root_name'] );
											foreach ( $ahx_dms_path as $ahx_dms_segment ) {
												$ahx_dms_path_labels[] = $ahx_dms_segment['label'];
											}
											?>
											<li>
												<?php echo esc_html( implode( ' / ', $ahx_dms_path_labels ) ); ?>
												<?php if ( $ahx_dms_rule_preview['suppressed'][ $ahx_dms_path_index ] ) : ?>
													<p><strong><?php esc_html_e( 'Automatic assignment suppressed by a manual removal. A manual assignment, if any, remains unaffected.', 'ahx-wp-dms' ); ?></strong></p>
													<?php if ( $ahx_dms_can_edit && 'publish' === $document['status'] && ! $filing_private_notice ) : ?>
														<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
															<input type="hidden" name="action" value="ahx_dms_release_filing_exception" />
															<input type="hidden" name="document_id" value="<?php echo (int) $ahx_dms_doc_id; ?>" />
															<input type="hidden" name="filing_token" value="<?php echo esc_attr( $ahx_dms_rule_preview['release_tokens'][ $ahx_dms_path_index ] ); ?>" />
															<?php wp_nonce_field( 'ahx_dms_release_filing_exception_' . $ahx_dms_doc_id, 'ahx_dms_release_nonce' ); ?>
															<?php
															submit_button(
																__( 'Remove exception and reconcile', 'ahx-wp-dms' ),
																'secondary',
																'submit',
																false,
																array(
																	'aria-label' => sprintf(
																		/* translators: %s: filing path */
																		__( 'Remove exception and reconcile: %s', 'ahx-wp-dms' ),
																		implode( ' / ', $ahx_dms_path_labels )
																	),
																)
															);
															?>
														</form>
													<?php endif; ?>
												<?php endif; ?>
												<ul>
													<?php foreach ( $ahx_dms_path as $ahx_dms_segment ) : ?>
														<li>
															<code><?php echo esc_html( $ahx_dms_segment['label'] ); ?></code> —
															<?php
															if ( $ahx_dms_segment['folder_exists'] ) {
																esc_html_e( 'Folder exists', 'ahx-wp-dms' );
															} else {
																esc_html_e( 'No matching visible folder', 'ahx-wp-dms' );
															}
															?>
														</li>
													<?php endforeach; ?>
												</ul>
											</li>
										<?php endforeach; ?>
									</ul>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	<?php endif; ?>

	<div class="ahx-dms-columns">
		<div class="ahx-dms-col-main">
			<h2><?php esc_html_e( 'Metadata', 'ahx-wp-dms' ); ?></h2>
			<form class="ahx-dms-type-form" data-type-definitions="<?php echo esc_attr( wp_json_encode( $types ) ); ?>" data-type-editable="<?php echo $ahx_dms_can_edit ? '1' : '0'; ?>" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<p><?php esc_html_e( '* Required field', 'ahx-wp-dms' ); ?></p>
				<input type="hidden" name="action" value="ahx_dms_save_document" />
				<input type="hidden" name="document_id" value="<?php echo (int) $ahx_dms_doc_id; ?>" />
				<?php foreach ( $type_revisions as $ahx_dms_key => $ahx_dms_revision ) : ?>
					<input type="hidden" name="type_revisions[<?php echo esc_attr( $ahx_dms_key ); ?>]" value="<?php echo esc_attr( $ahx_dms_revision ); ?>" />
				<?php endforeach; ?>
				<?php wp_nonce_field( 'ahx_dms_save_document', 'ahx_dms_nonce' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="document_type"><?php esc_html_e( 'Document type', 'ahx-wp-dms' ); ?></label></th>
						<td>
							<select id="document_type" name="document_type" <?php disabled( ! $ahx_dms_can_edit ); ?>>
								<option value=""><?php esc_html_e( 'Not assigned', 'ahx-wp-dms' ); ?></option>
								<?php if ( '' !== $document['document_type'] && ! isset( $types[ $document['document_type'] ] ) ) : ?>
									<option value="<?php echo esc_attr( $document['document_type'] ); ?>" selected><?php echo esc_html__( 'Unavailable document type:', 'ahx-wp-dms' ) . ' ' . esc_html( $document['document_type'] ); ?></option>
								<?php endif; ?>
								<?php foreach ( $types as $ahx_dms_key => $ahx_dms_type ) : ?>
									<option value="<?php echo esc_attr( $ahx_dms_key ); ?>" <?php selected( $document['document_type'], $ahx_dms_key ); ?>><?php echo esc_html( $ahx_dms_type['label'] ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="ahx-type-automatic-title description" hidden><?php esc_html_e( 'The title is generated automatically when saving.', 'ahx-wp-dms' ); ?></p>
						</td>
					</tr>
					<tr data-type-field="title">
						<th scope="row"><label for="doc_title"><?php esc_html_e( 'Title', 'ahx-wp-dms' ); ?><?php $ahx_dms_required_marker( 'title' ); ?></label></th>
						<td><input type="text" class="regular-text" id="doc_title" name="doc_title" value="<?php echo esc_attr( $document['title'] ); ?>" <?php disabled( ! $ahx_dms_can_edit ); ?> required /></td>
					</tr>
					<tr data-type-field="doc_date">
						<th scope="row"><label for="doc_date"><?php esc_html_e( 'Document date', 'ahx-wp-dms' ); ?><?php $ahx_dms_required_marker( 'doc_date' ); ?></label></th>
						<td><input type="date" id="doc_date" name="doc_date" value="<?php echo esc_attr( $document['doc_date'] ); ?>" <?php disabled( ! $ahx_dms_can_edit ); ?> /></td>
					</tr>
					<tr data-type-field="reference">
						<th scope="row"><label for="reference"><?php esc_html_e( 'Reference number', 'ahx-wp-dms' ); ?><?php $ahx_dms_required_marker( 'reference' ); ?></label></th>
						<td><input type="text" class="regular-text" id="reference" name="reference" value="<?php echo esc_attr( $document['reference'] ); ?>" <?php disabled( ! $ahx_dms_can_edit ); ?> /></td>
					</tr>
					<tr data-type-field="amount">
						<th scope="row"><label for="amount"><?php esc_html_e( 'Amount', 'ahx-wp-dms' ); ?><?php $ahx_dms_required_marker( 'amount' ); ?></label></th>
						<td>
							<input type="text" id="amount" name="amount" class="small-text" inputmode="decimal" value="<?php echo esc_attr( $document['amount'] ); ?>" <?php disabled( ! $ahx_dms_can_edit ); ?> />
						</td>
					</tr>
					<tr data-type-field="currency">
						<th scope="row"><label for="currency"><?php esc_html_e( 'Currency', 'ahx-wp-dms' ); ?><?php $ahx_dms_required_marker( 'currency' ); ?></label></th>
						<td><input type="text" id="currency" name="currency" class="small-text" maxlength="3" placeholder="EUR" value="<?php echo esc_attr( $document['currency'] ); ?>" <?php disabled( ! $ahx_dms_can_edit ); ?> /></td>
					</tr>
					<tr data-type-field="due_date">
						<th scope="row"><label for="due_date"><?php esc_html_e( 'Due / follow-up date', 'ahx-wp-dms' ); ?><?php $ahx_dms_required_marker( 'due_date' ); ?></label></th>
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
					<tr data-type-field="notes">
						<th scope="row"><label for="notes"><?php esc_html_e( 'Notes', 'ahx-wp-dms' ); ?><?php $ahx_dms_required_marker( 'notes' ); ?></label></th>
						<td><textarea id="notes" name="notes" class="large-text" rows="4" <?php disabled( ! $ahx_dms_can_edit ); ?>><?php echo esc_textarea( $document['notes'] ); ?></textarea></td>
					</tr>
					<?php foreach ( $fields as $ahx_dms_field ) : ?>
						<tr data-type-field="custom.<?php echo esc_attr( $ahx_dms_field['field_key'] ); ?>">
							<th scope="row">
								<label for="cf_<?php echo esc_attr( $ahx_dms_field['field_key'] ); ?>"><?php echo esc_html( $ahx_dms_field['label'] ); ?><?php $ahx_dms_required_marker( 'custom.' . $ahx_dms_field['field_key'] ); ?></label>
							</th>
							<td>
								<?php
								$ahx_dms_cf_value = (string) ( $document['custom_fields'][ $ahx_dms_field['field_key'] ] ?? '' );
								$ahx_dms_cf_name  = 'custom_fields[' . $ahx_dms_field['field_key'] . ']';
								$ahx_dms_cf_id    = 'cf_' . $ahx_dms_field['field_key'];
								if ( in_array( $ahx_dms_field['field_type'], array( 'select', 'payment_status' ), true ) ) :
									?>
									<select id="<?php echo esc_attr( $ahx_dms_cf_id ); ?>" name="<?php echo esc_attr( $ahx_dms_cf_name ); ?>" <?php disabled( ! $ahx_dms_can_edit ); ?>>
										<option value=""><?php esc_html_e( '— none —', 'ahx-wp-dms' ); ?></option>
										<?php foreach ( (array) $ahx_dms_field['field_options'] as $ahx_dms_option ) : ?>
											<option value="<?php echo esc_attr( $ahx_dms_option ); ?>" <?php selected( $ahx_dms_cf_value, $ahx_dms_option ); ?>><?php echo esc_html( $ahx_dms_field['field_option_labels'][ $ahx_dms_option ] ?? $ahx_dms_option ); ?></option>
										<?php endforeach; ?>
										<?php if ( '' !== $ahx_dms_cf_value && ! in_array( $ahx_dms_cf_value, (array) $ahx_dms_field['field_options'], true ) ) : ?>
											<option value="<?php echo esc_attr( $ahx_dms_cf_value ); ?>" selected><?php echo esc_html( $ahx_dms_cf_value ); ?></option>
										<?php endif; ?>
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
			<h2><?php esc_html_e( 'Primary correspondent', 'ahx-wp-dms' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ahx_dms_save_primary" />
				<input type="hidden" name="document_id" value="<?php echo (int) $ahx_dms_doc_id; ?>" />
				<input type="hidden" name="expected" value="<?php echo esc_attr( $primary_correspondent['revision'] ); ?>" />
				<?php wp_nonce_field( 'ahx_dms_save_primary', 'ahx_dms_primary_nonce' ); ?>
				<label for="ahx-primary-correspondent"><?php esc_html_e( 'Primary correspondent', 'ahx-wp-dms' ); ?></label>
				<select id="ahx-primary-correspondent" name="primary" <?php disabled( ! $ahx_dms_can_edit || 'publish' !== $document['status'] ); ?>>
					<option value="0"><?php esc_html_e( 'Not assigned', 'ahx-wp-dms' ); ?></option>
					<?php foreach ( $document['correspondents'] as $ahx_dms_correspondent ) : ?>
						<option value="<?php echo (int) $ahx_dms_correspondent['id']; ?>" <?php selected( $primary_correspondent['primary'], $ahx_dms_correspondent['id'] ); ?>><?php echo esc_html( $ahx_dms_correspondent['name'] ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php if ( $primary_correspondent['unavailable'] ) : ?>
					<p class="notice notice-warning inline"><?php esc_html_e( 'The previously selected correspondent is no longer assigned. Select an assigned correspondent or save Not assigned.', 'ahx-wp-dms' ); ?></p>
				<?php endif; ?>
				<p class="description"><?php esc_html_e( 'Save document changes before using this separate form.', 'ahx-wp-dms' ); ?> <?php esc_html_e( 'Save correspondent assignments first. Change or clear the primary correspondent before removing its assignment.', 'ahx-wp-dms' ); ?></p>
				<?php if ( $ahx_dms_can_edit && 'publish' === $document['status'] ) : ?>
					<?php submit_button( __( 'Save primary correspondent', 'ahx-wp-dms' ) ); ?>
				<?php endif; ?>
			</form>
		</div>

		<div class="ahx-dms-col-side">
			<h2><?php esc_html_e( 'File versions', 'ahx-wp-dms' ); ?></h2>
			<?php
			$ahx_dms_index_labels = array(
				VersionRepository::INDEX_PENDING     => __( 'Awaiting indexing', 'ahx-wp-dms' ),
				VersionRepository::INDEX_DONE        => __( 'Indexed', 'ahx-wp-dms' ),
				VersionRepository::INDEX_FAILED      => __( 'Indexing failed', 'ahx-wp-dms' ),
				VersionRepository::INDEX_UNSUPPORTED => __( 'Indexing not supported', 'ahx-wp-dms' ),
			);
			?>
			<?php if ( $ahx_dms_can_edit && 'publish' === $document['status'] && array_filter( $versions, static fn( $version ) => VersionRepository::INDEX_FAILED === $version['index_status'] ) ) : ?>
				<p class="description"><?php esc_html_e( 'Retrying indexing does not save metadata changes. Save any changes first.', 'ahx-wp-dms' ); ?></p>
			<?php endif; ?>
			<table class="widefat striped">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Version', 'ahx-wp-dms' ); ?></th>
						<th scope="col"><?php esc_html_e( 'File', 'ahx-wp-dms' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Size', 'ahx-wp-dms' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Captured', 'ahx-wp-dms' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Index status', 'ahx-wp-dms' ); ?></th>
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
							<td><?php echo esc_html( $ahx_dms_index_labels[ $ahx_dms_version['index_status'] ] ?? __( 'Unknown indexing status', 'ahx-wp-dms' ) ); ?></td>
							<td>
								<a href="<?php echo esc_url( DownloadController::url( (int) $ahx_dms_version['id'] ) ); ?>"><?php esc_html_e( 'Download', 'ahx-wp-dms' ); ?></a>
								<?php if ( 'eml' === strtolower( pathinfo( (string) $ahx_dms_version['original_filename'], PATHINFO_EXTENSION ) ) || in_array( (string) $ahx_dms_version['mime_type'], array( 'application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'text/plain' ), true ) ) : ?>
									· <a href="<?php echo esc_url( DownloadController::url( (int) $ahx_dms_version['id'], true ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Preview', 'ahx-wp-dms' ); ?></a>
								<?php endif; ?>
								<?php if ( $ahx_dms_can_edit && 'publish' === $document['status'] && VersionRepository::INDEX_FAILED === $ahx_dms_version['index_status'] ) : ?>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
										<input type="hidden" name="action" value="ahx_dms_retry_index" />
										<input type="hidden" name="document_id" value="<?php echo (int) $ahx_dms_doc_id; ?>" />
										<input type="hidden" name="version_id" value="<?php echo (int) $ahx_dms_version['id']; ?>" />
										<?php wp_nonce_field( 'ahx_dms_retry_index_' . $ahx_dms_doc_id . '_' . (int) $ahx_dms_version['id'], 'ahx_dms_index_nonce' ); ?>
										<?php
										submit_button(
											__( 'Retry indexing', 'ahx-wp-dms' ),
											'secondary',
											'submit',
											false,
											array(
												'aria-label' => sprintf(
													/* translators: %d: version number */
													__( 'Retry indexing version %d', 'ahx-wp-dms' ),
													(int) $ahx_dms_version['version_no']
												),
											)
										);
										?>
									</form>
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
							<td><?php echo 'index_retry' === $ahx_dms_entry['action'] ? esc_html__( 'Indexing retry requested', 'ahx-wp-dms' ) : esc_html( (string) $ahx_dms_entry['action'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>
</div>
