<?php
/**
 * Document type configuration.
 *
 * @package AHX\DMS
 */

use AHX\DMS\Admin\Admin;
use AHX\DMS\Domain\FilingPlan;
use AHX\DMS\Domain\FilingService;
use AHX\DMS\Security\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @var int  $filing_batch_after Cursor for the next existing-document batch.
 * @var bool $filing_batch_more  Whether a previous batch has a continuation.
 */
$ahx_dms_labels = array(
	'doc_date'  => __( 'Document date', 'ahx-wp-dms' ),
	'reference' => __( 'Reference number', 'ahx-wp-dms' ),
	'amount'    => __( 'Amount', 'ahx-wp-dms' ),
	'currency'  => __( 'Currency', 'ahx-wp-dms' ),
	'due_date'  => __( 'Due / follow-up date', 'ahx-wp-dms' ),
	'notes'     => __( 'Notes', 'ahx-wp-dms' ),
);
$ahx_dms_modes = array(
	'hidden'   => __( 'Hidden', 'ahx-wp-dms' ),
	'optional' => __( 'Optional', 'ahx-wp-dms' ),
	'required' => __( 'Required', 'ahx-wp-dms' ),
);
$ahx_dms_filing_json = wp_json_encode( $editing['filing_rules'] ?? array(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
$ahx_dms_filing_dates = array(
	array( 'value' => 'doc_date', 'label' => __( 'Document date', 'ahx-wp-dms' ) ),
	array( 'value' => 'due_date', 'label' => __( 'Due / follow-up date', 'ahx-wp-dms' ) ),
	array( 'value' => 'retention_until', 'label' => __( 'Retention until', 'ahx-wp-dms' ) ),
);
$ahx_dms_filing_choices = array();
$ahx_dms_folder_map = array();
foreach ( $folders as $ahx_dms_folder ) {
	$ahx_dms_folder_map[ (int) $ahx_dms_folder->term_id ] = $ahx_dms_folder;
}
$ahx_dms_filing_roots = array();
foreach ( $folders as $ahx_dms_folder ) {
	$ahx_dms_parts = array();
	$ahx_dms_seen  = array();
	$ahx_dms_current = $ahx_dms_folder;
	while ( isset( $ahx_dms_folder_map[ (int) $ahx_dms_current->term_id ] ) && ! isset( $ahx_dms_seen[ (int) $ahx_dms_current->term_id ] ) ) {
		$ahx_dms_seen[ (int) $ahx_dms_current->term_id ] = true;
		array_unshift( $ahx_dms_parts, $ahx_dms_current->name );
		$ahx_dms_parent = (int) $ahx_dms_current->parent;
		if ( ! isset( $ahx_dms_folder_map[ $ahx_dms_parent ] ) ) {
			break;
		}
		$ahx_dms_current = $ahx_dms_folder_map[ $ahx_dms_parent ];
	}
	$ahx_dms_filing_roots[] = array(
		'value' => (string) $ahx_dms_folder->term_id,
		'label' => implode( ' / ', $ahx_dms_parts ) . ' (#' . $ahx_dms_folder->term_id . ')',
	);
}
foreach ( $fields as $ahx_dms_field ) {
	if ( empty( $ahx_dms_field['is_active'] ) ) {
		continue;
	}
	$ahx_dms_source = array(
		'value' => 'custom.' . $ahx_dms_field['field_key'],
		'label' => $ahx_dms_field['label'] . ' (' . $ahx_dms_field['field_key'] . ')',
	);
	if ( 'date' === $ahx_dms_field['field_type'] ) {
		$ahx_dms_filing_dates[] = $ahx_dms_source;
	} elseif ( in_array( $ahx_dms_field['field_type'], array( 'select', 'payment_status' ), true ) ) {
		$ahx_dms_filing_choices[] = $ahx_dms_source;
	}
}
$ahx_dms_filing_editor = array(
	'maxRules'  => FilingPlan::MAX_RULES,
	'maxLevels' => FilingPlan::MAX_LEVELS,
	'roots'     => $ahx_dms_filing_roots,
	'dates'     => $ahx_dms_filing_dates,
	'choices'   => $ahx_dms_filing_choices,
	'types'     => array(
		array( 'value' => 'fixed', 'label' => __( 'Fixed folder name', 'ahx-wp-dms' ) ),
		array( 'value' => 'year', 'label' => __( 'Year', 'ahx-wp-dms' ) ),
		array( 'value' => 'month', 'label' => __( 'Month', 'ahx-wp-dms' ) ),
		array( 'value' => 'document_type', 'label' => __( 'Document type', 'ahx-wp-dms' ) ),
		array( 'value' => 'correspondent', 'label' => __( 'Correspondent', 'ahx-wp-dms' ) ),
		array( 'value' => 'category', 'label' => __( 'Category', 'ahx-wp-dms' ) ),
		array( 'value' => 'tag', 'label' => __( 'Tag', 'ahx-wp-dms' ) ),
		array( 'value' => 'choice', 'label' => __( 'Selection field', 'ahx-wp-dms' ) ),
	),
	'labels' => array(
		'rule'       => __( 'Filing rule', 'ahx-wp-dms' ),
		'root'       => __( 'Root folder', 'ahx-wp-dms' ),
		'level'      => __( 'Folder level', 'ahx-wp-dms' ),
		'levelType'  => __( 'Level type', 'ahx-wp-dms' ),
		'name'       => __( 'Folder name', 'ahx-wp-dms' ),
		'source'     => __( 'Data source', 'ahx-wp-dms' ),
		'mode'       => __( 'Correspondents to use', 'ahx-wp-dms' ),
		'all'        => __( 'All assigned correspondents', 'ahx-wp-dms' ),
		'primary'    => __( 'Primary correspondent', 'ahx-wp-dms' ),
		'select'     => __( '— Select —', 'ahx-wp-dms' ),
		'unavailable'=> __( 'Unavailable selection', 'ahx-wp-dms' ),
		'addRule'    => __( 'Add filing rule', 'ahx-wp-dms' ),
		'removeRule' => __( 'Remove filing rule', 'ahx-wp-dms' ),
		'addLevel'   => __( 'Add folder level', 'ahx-wp-dms' ),
		'removeLevel'=> __( 'Remove folder level', 'ahx-wp-dms' ),
		'up'         => __( 'Move up', 'ahx-wp-dms' ),
		'down'       => __( 'Move down', 'ahx-wp-dms' ),
		'preview'    => __( 'Folder structure', 'ahx-wp-dms' ),
		'empty'      => __( 'No folder levels; the root folder is used directly.', 'ahx-wp-dms' ),
		'failed'     => __( 'The visual editor cannot display these rules. The original JSON remains available below.', 'ahx-wp-dms' ),
	),
);
?>
<div class="wrap ahx-dms-wrap">
	<h1><?php esc_html_e( 'Document types', 'ahx-wp-dms' ); ?></h1>
	<p><?php esc_html_e( 'Document type changes apply to existing documents when they are next edited. Use the filing reconciliation below to apply filing rules to existing shared documents. Hidden values are preserved.', 'ahx-wp-dms' ); ?></p>
	<h2><?php esc_html_e( 'Reconcile existing shared documents', 'ahx-wp-dms' ); ?></h2>
	<p>
		<?php
		printf(
			/* translators: %d: maximum number of documents in one batch */
			esc_html__( 'Process up to %d published shared documents per request. Private documents are always excluded; failed documents remain marked for attention.', 'ahx-wp-dms' ),
			(int) FilingService::BATCH_SIZE
		);
		?>
	</p>
	<?php if ( current_user_can( Capabilities::READ ) ) : ?>
		<p>
			<a href="<?php echo esc_url( add_query_arg( array( 'page' => Admin::PAGE_DOCUMENTS, 'filing_attention' => '1' ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Documents needing filing attention', 'ahx-wp-dms' ); ?></a>
			|
			<a href="<?php echo esc_url( add_query_arg( array( 'page' => Admin::PAGE_DOCUMENTS, 'view' => 'emails', 'filing_attention' => '1' ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Archived e-mails needing filing attention', 'ahx-wp-dms' ); ?></a>
		</p>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="ahx_dms_reconcile_filing_batch" />
		<?php $ahx_dms_batch_cursor = $filing_batch_more ? $filing_batch_after : 0; ?>
		<input type="hidden" name="after_id" value="<?php echo (int) $ahx_dms_batch_cursor; ?>" />
		<?php wp_nonce_field( 'ahx_dms_reconcile_filing_batch_' . $ahx_dms_batch_cursor, 'ahx_dms_batch_nonce' ); ?>
		<?php
		submit_button(
			$filing_batch_more
				? __( 'Continue automatic filing reconciliation', 'ahx-wp-dms' )
				: __( 'Start automatic filing reconciliation', 'ahx-wp-dms' ),
			'secondary',
			'submit',
			false
		);
		?>
	</form>
	<ul>
		<?php foreach ( $types as $ahx_dms_key => $ahx_dms_type ) : ?>
			<li><a href="<?php echo esc_url( add_query_arg( array( 'page' => Admin::PAGE_TYPES, 'type' => $ahx_dms_key ), admin_url( 'admin.php' ) ) ); ?>"><?php echo esc_html( $ahx_dms_type['label'] ); ?></a></li>
		<?php endforeach; ?>
	</ul>
	<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Admin::PAGE_TYPES ) ); ?>"><?php esc_html_e( 'Add document type', 'ahx-wp-dms' ); ?></a></p>
	<?php if ( isset( $types['invoice'] ) && ! $invoice_fields_configured ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ahx_dms_invoice_fields">
			<input type="hidden" name="revision" value="<?php echo esc_attr( $invoice_revision ); ?>">
			<?php wp_nonce_field( 'ahx_dms_invoice_fields', 'ahx_dms_nonce' ); ?>
			<p><?php esc_html_e( 'Create invoice payment fields and require the settlement date for partial or full payment. Existing field keys and conditions are not overwritten.', 'ahx-wp-dms' ); ?></p>
			<p class="description"><?php esc_html_e( 'Custom fields are available to all documents by default. Hide them in other document types if needed.', 'ahx-wp-dms' ); ?></p>
			<?php submit_button( __( 'Set up invoice fields', 'ahx-wp-dms' ), 'secondary', 'submit', false ); ?>
		</form>
	<?php elseif ( $invoice_fields_configured ) : ?>
		<p><?php esc_html_e( 'Invoice fields are already configured.', 'ahx-wp-dms' ); ?></p>
	<?php endif; ?>
	<h2><?php echo null === $editing ? esc_html__( 'Add document type', 'ahx-wp-dms' ) : esc_html__( 'Edit document type', 'ahx-wp-dms' ); ?></h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="ahx_dms_type_save">
		<input type="hidden" name="revision" value="<?php echo esc_attr( $revision ); ?>">
		<?php wp_nonce_field( 'ahx_dms_type_save', 'ahx_dms_nonce' ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="type_key"><?php esc_html_e( 'Key', 'ahx-wp-dms' ); ?></label></th>
				<td><input id="type_key" name="type_key" type="text" required maxlength="64" pattern="[a-z0-9_-]+" value="<?php echo esc_attr( $edit_key ); ?>" <?php echo null !== $editing ? 'readonly' : ''; ?>></td>
			</tr>
			<tr>
				<th scope="row"><label for="type_label"><?php esc_html_e( 'Label', 'ahx-wp-dms' ); ?></label></th>
				<td><input id="type_label" name="label" type="text" required maxlength="190" value="<?php echo esc_attr( $editing['label'] ?? '' ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="title_template"><?php esc_html_e( 'Title template', 'ahx-wp-dms' ); ?></label></th>
				<td>
					<input id="title_template" name="title_template" class="regular-text" type="text" maxlength="500" value="<?php echo esc_attr( $editing['title_template'] ?? '' ); ?>">
					<p class="description"><?php esc_html_e( 'Leave empty for a manual title. Use field placeholders, for example Invoice {reference}.', 'ahx-wp-dms' ); ?></p>
				</td>
			</tr>
		</table>
		<h3><?php esc_html_e( 'Automatic filing rules', 'ahx-wp-dms' ); ?></h3>
		<p><?php esc_html_e( 'Rules are applied when shared documents are created or saved. Missing source data preserves earlier automatic assignments. Private documents are not automatically filed yet; existing documents are reconciled on their next save.', 'ahx-wp-dms' ); ?></p>
		<?php if ( ! $folders ) : ?>
			<p class="notice notice-warning inline"><?php esc_html_e( 'No visible folders are available. Create a folder before configuring a rule.', 'ahx-wp-dms' ); ?></p>
		<?php endif; ?>
		<div id="ahx-filing-editor" data-config="<?php echo esc_attr( wp_json_encode( $ahx_dms_filing_editor ) ); ?>" hidden></div>
		<div id="ahx-filing-json">
			<p class="description"><?php esc_html_e( 'Without the visual editor, enter a JSON list of filing rules. Existing rules are preserved.', 'ahx-wp-dms' ); ?></p>
			<p class="description"><?php esc_html_e( 'Enter a JSON list of up to 16 rules. Each rule has a unique id, a root folder ID and up to 8 ordered levels. Available roots:', 'ahx-wp-dms' ); ?></p>
			<ul>
				<?php foreach ( $folders as $ahx_dms_folder ) : ?>
					<li><code><?php echo (int) $ahx_dms_folder->term_id; ?></code> — <?php echo esc_html( $ahx_dms_folder->name ); ?></li>
				<?php endforeach; ?>
			</ul>
			<p class="description"><?php esc_html_e( 'Level types: fixed (value), year/month (source), document_type, correspondent (mode all or primary), category, tag, and choice (source). Date sources are doc_date, due_date, retention_until or an active custom date field. Choice sources are active custom selection or payment-status fields.', 'ahx-wp-dms' ); ?></p>
			<p class="description"><?php esc_html_e( 'Example rule: {"id":"invoice-year","root":12,"levels":[{"type":"year","source":"doc_date"},{"type":"month","source":"doc_date"},{"type":"correspondent","mode":"all"}]}. Replace root with an available folder ID.', 'ahx-wp-dms' ); ?></p>
			<p><label for="filing_rules"><?php esc_html_e( 'Filing rules JSON', 'ahx-wp-dms' ); ?></label></p>
			<textarea id="filing_rules" name="filing_rules" class="large-text code" rows="10"><?php echo esc_textarea( false === $ahx_dms_filing_json ? '[]' : $ahx_dms_filing_json ); ?></textarea>
		</div>
		<h3><?php esc_html_e( 'Field rules', 'ahx-wp-dms' ); ?></h3>
		<table class="widefat striped">
			<thead><tr><th scope="col"><?php esc_html_e( 'Field', 'ahx-wp-dms' ); ?></th><th scope="col"><?php esc_html_e( 'Placeholder', 'ahx-wp-dms' ); ?></th><th scope="col"><?php esc_html_e( 'Rule', 'ahx-wp-dms' ); ?></th></tr></thead>
			<tbody>
				<?php foreach ( $ahx_dms_labels as $ahx_dms_key => $ahx_dms_label ) : ?>
					<?php $ahx_dms_current = $editing['fields'][ $ahx_dms_key ] ?? ( in_array( $ahx_dms_key, array( 'amount', 'currency' ), true ) ? 'hidden' : 'optional' ); ?>
					<tr>
						<th scope="row"><label for="rule_<?php echo esc_attr( $ahx_dms_key ); ?>"><?php echo esc_html( $ahx_dms_label ); ?></label></th>
						<td><code>{<?php echo esc_html( $ahx_dms_key ); ?>}</code></td>
						<td><select id="rule_<?php echo esc_attr( $ahx_dms_key ); ?>" name="rules[standard][<?php echo esc_attr( $ahx_dms_key ); ?>]"><?php foreach ( $ahx_dms_modes as $ahx_dms_mode => $ahx_dms_mode_label ) : ?><option value="<?php echo esc_attr( $ahx_dms_mode ); ?>" <?php selected( $ahx_dms_current, $ahx_dms_mode ); ?>><?php echo esc_html( $ahx_dms_mode_label ); ?></option><?php endforeach; ?></select></td>
					</tr>
				<?php endforeach; ?>
				<?php foreach ( $fields as $ahx_dms_field ) : ?>
					<?php
					$ahx_dms_key = (string) $ahx_dms_field['field_key'];
					$ahx_dms_current = $editing['fields'][ 'custom.' . $ahx_dms_key ] ?? 'default';
					?>
					<tr>
						<th scope="row"><label for="rule_custom_<?php echo esc_attr( $ahx_dms_key ); ?>"><?php echo esc_html( $ahx_dms_field['label'] ); ?></label></th>
						<td><code>{custom.<?php echo esc_html( $ahx_dms_key ); ?>}</code></td>
						<td><select id="rule_custom_<?php echo esc_attr( $ahx_dms_key ); ?>" name="rules[custom][<?php echo esc_attr( $ahx_dms_key ); ?>]"><option value="default" <?php selected( $ahx_dms_current, 'default' ); ?>><?php esc_html_e( 'Default', 'ahx-wp-dms' ); ?></option><?php foreach ( $ahx_dms_modes as $ahx_dms_mode => $ahx_dms_mode_label ) : ?><option value="<?php echo esc_attr( $ahx_dms_mode ); ?>" <?php selected( $ahx_dms_current, $ahx_dms_mode ); ?> <?php disabled( ! $ahx_dms_field['is_active'] && 'hidden' !== $ahx_dms_mode ); ?>><?php echo esc_html( $ahx_dms_mode_label ); ?></option><?php endforeach; ?></select></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<h3><?php esc_html_e( 'Conditional required field', 'ahx-wp-dms' ); ?></h3>
		<p><?php esc_html_e( 'Optionally require a custom field when a selection field has any of the specified options. Both fields must have an explicit visible rule above.', 'ahx-wp-dms' ); ?></p>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="conditional_target"><?php esc_html_e( 'Required field', 'ahx-wp-dms' ); ?></label></th>
				<td><select id="conditional_target" name="conditional_target">
					<option value=""><?php esc_html_e( '— none —', 'ahx-wp-dms' ); ?></option>
					<?php foreach ( $fields as $ahx_dms_field ) : ?>
						<?php if ( $ahx_dms_field['is_active'] ) : ?>
							<?php $ahx_dms_field_key = 'custom.' . $ahx_dms_field['field_key']; ?>
							<option value="<?php echo esc_attr( $ahx_dms_field_key ); ?>" <?php selected( $editing['conditional_required']['field'] ?? '', $ahx_dms_field_key ); ?>><?php echo esc_html( $ahx_dms_field['label'] ); ?></option>
						<?php endif; ?>
					<?php endforeach; ?>
				</select></td>
			</tr>
			<tr>
				<th scope="row"><label for="conditional_source"><?php esc_html_e( 'Selection field', 'ahx-wp-dms' ); ?></label></th>
				<td><select id="conditional_source" name="conditional_source">
					<option value=""><?php esc_html_e( '— none —', 'ahx-wp-dms' ); ?></option>
					<?php foreach ( $fields as $ahx_dms_field ) : ?>
						<?php if ( $ahx_dms_field['is_active'] && in_array( $ahx_dms_field['field_type'], array( 'select', 'payment_status' ), true ) ) : ?>
							<?php $ahx_dms_field_key = 'custom.' . $ahx_dms_field['field_key']; ?>
							<option value="<?php echo esc_attr( $ahx_dms_field_key ); ?>" <?php selected( $editing['conditional_required']['source'] ?? '', $ahx_dms_field_key ); ?>><?php echo esc_html( $ahx_dms_field['label'] ); ?></option>
						<?php endif; ?>
					<?php endforeach; ?>
				</select></td>
			</tr>
			<tr>
				<th scope="row"><label for="conditional_values"><?php esc_html_e( 'Selection options', 'ahx-wp-dms' ); ?></label></th>
				<td>
					<?php $ahx_dms_condition_values = $editing['conditional_required']['values'] ?? ( isset( $editing['conditional_required']['value'] ) ? array( $editing['conditional_required']['value'] ) : array() ); ?>
					<textarea id="conditional_values" name="conditional_values" rows="3" class="large-text"><?php echo esc_textarea( implode( "\n", $ahx_dms_condition_values ) ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Enter one existing option per line. The field is required if any option matches. To remove the condition, clear all three inputs.', 'ahx-wp-dms' ); ?></p></td>
			</tr>
		</table>
		<p class="description"><?php esc_html_e( 'For a payment status field, use the stored value open, partial or paid.', 'ahx-wp-dms' ); ?></p>
		<?php submit_button( __( 'Save document type', 'ahx-wp-dms' ) ); ?>
	</form>
</div>
