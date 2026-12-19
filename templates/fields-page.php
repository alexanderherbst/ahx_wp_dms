<?php
/**
 * Template: custom fields management page.
 *
 * @package AHX\DMS
 * @var array<int, array<string, mixed>>      $fields
 * @var array<string, mixed>|null             $edit_field
 */

use AHX\DMS\Admin\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$ahx_dms_editing = null !== $edit_field;
?>
<div class="wrap ahx-dms-wrap">
	<h1><?php esc_html_e( 'Custom Fields', 'ahx-wp-dms' ); ?></h1>
	<p><?php esc_html_e( 'Define additional index fields that appear on every document.', 'ahx-wp-dms' ); ?></p>

	<div class="ahx-dms-columns">
		<div class="ahx-dms-col-main">
			<table class="widefat striped">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Label', 'ahx-wp-dms' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Key', 'ahx-wp-dms' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Type', 'ahx-wp-dms' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Active', 'ahx-wp-dms' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Actions', 'ahx-wp-dms' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( array() === $fields ) : ?>
						<tr><td colspan="5"><?php esc_html_e( 'No custom fields defined yet.', 'ahx-wp-dms' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $fields as $ahx_dms_field ) : ?>
						<tr>
							<td><?php echo esc_html( $ahx_dms_field['label'] ); ?></td>
							<td><code><?php echo esc_html( $ahx_dms_field['field_key'] ); ?></code></td>
							<td><?php echo esc_html( $ahx_dms_field['field_type'] ); ?></td>
							<td><?php echo $ahx_dms_field['is_active'] ? esc_html__( 'Yes', 'ahx-wp-dms' ) : esc_html__( 'No', 'ahx-wp-dms' ); ?></td>
							<td>
								<a href="
								<?php
								echo esc_url(
									add_query_arg(
										array(
											'page'  => Admin::PAGE_FIELDS,
											'field' => (int) $ahx_dms_field['id'],
										),
										admin_url( 'admin.php' )
									)
								);
								?>
											"><?php esc_html_e( 'Edit', 'ahx-wp-dms' ); ?></a>
								|
								<a href="
								<?php
								echo esc_url(
									wp_nonce_url(
										add_query_arg(
											array(
												'action' => 'ahx_dms_field_delete',
												'field'  => (int) $ahx_dms_field['id'],
											),
											admin_url( 'admin-post.php' )
										),
										'ahx_dms_field_delete_' . (int) $ahx_dms_field['id']
									)
								);
								?>
											"
									onclick="return confirm('<?php echo esc_js( __( 'Delete this field definition? Stored document values remain.', 'ahx-wp-dms' ) ); ?>');">
									<?php esc_html_e( 'Delete', 'ahx-wp-dms' ); ?>
								</a>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>

		<div class="ahx-dms-col-side">
			<h2><?php echo $ahx_dms_editing ? esc_html__( 'Edit field', 'ahx-wp-dms' ) : esc_html__( 'Add field', 'ahx-wp-dms' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ahx_dms_field_save" />
				<?php wp_nonce_field( 'ahx_dms_field_save', 'ahx_dms_nonce' ); ?>
				<?php if ( $ahx_dms_editing ) : ?>
					<input type="hidden" name="field_id" value="<?php echo (int) $edit_field['id']; ?>" />
				<?php endif; ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="label"><?php esc_html_e( 'Label', 'ahx-wp-dms' ); ?></label></th>
						<td><input type="text" id="label" name="label" class="regular-text" required value="<?php echo esc_attr( $ahx_dms_editing ? (string) $edit_field['label'] : '' ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="field_key"><?php esc_html_e( 'Key', 'ahx-wp-dms' ); ?></label></th>
						<td>
							<input type="text" id="field_key" name="field_key" class="regular-text" pattern="[a-z0-9_]+" <?php echo $ahx_dms_editing ? 'readonly' : 'required'; ?> value="<?php echo esc_attr( $ahx_dms_editing ? (string) $edit_field['field_key'] : '' ); ?>" />
							<p class="description"><?php esc_html_e( 'Lowercase letters, numbers and underscores. Cannot be changed later.', 'ahx-wp-dms' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="field_type"><?php esc_html_e( 'Type', 'ahx-wp-dms' ); ?></label></th>
						<td>
							<select id="field_type" name="field_type">
								<?php
								foreach ( array(
									'text'   => __( 'Text', 'ahx-wp-dms' ),
									'number' => __( 'Number', 'ahx-wp-dms' ),
									'date'   => __( 'Date', 'ahx-wp-dms' ),
									'select' => __( 'Selection', 'ahx-wp-dms' ),
									'iban'   => __( 'IBAN', 'ahx-wp-dms' ),
									'payment_status' => __( 'Payment status', 'ahx-wp-dms' ),
								) as $ahx_dms_type => $ahx_dms_type_label ) :
									?>
									<option value="<?php echo esc_attr( $ahx_dms_type ); ?>" <?php selected( $ahx_dms_editing && $ahx_dms_type === $edit_field['field_type'] ); ?>><?php echo esc_html( $ahx_dms_type_label ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'IBAN fields check the general format and checksum locally, but do not check country-specific formats or account details.', 'ahx-wp-dms' ); ?></p>
							<p class="description"><?php esc_html_e( 'Payment status has fixed options; the selection options below do not apply.', 'ahx-wp-dms' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="field_options"><?php esc_html_e( 'Options (one per line, for Selection)', 'ahx-wp-dms' ); ?></label></th>
						<td><textarea id="field_options" name="field_options" rows="4" class="large-text"><?php echo esc_textarea( $ahx_dms_editing ? implode( "\n", (array) $edit_field['field_options'] ) : '' ); ?></textarea></td>
					</tr>
					<tr>
						<th scope="row"><label for="sort_order"><?php esc_html_e( 'Sort order', 'ahx-wp-dms' ); ?></label></th>
						<td><input type="number" id="sort_order" name="sort_order" class="small-text" value="<?php echo esc_attr( $ahx_dms_editing ? (string) $edit_field['sort_order'] : '0' ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Active', 'ahx-wp-dms' ); ?></th>
						<td>
							<label for="is_active">
								<input type="checkbox" id="is_active" name="is_active" value="1" <?php checked( ! $ahx_dms_editing || ! empty( $edit_field['is_active'] ) ); ?> />
								<?php esc_html_e( 'Show this field on documents', 'ahx-wp-dms' ); ?>
							</label>
						</td>
					</tr>
				</table>
				<?php submit_button( $ahx_dms_editing ? __( 'Update field', 'ahx-wp-dms' ) : __( 'Add field', 'ahx-wp-dms' ) ); ?>
			</form>
		</div>
	</div>
</div>
