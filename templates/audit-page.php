<?php
/**
 * Template: audit log page.
 *
 * @package AHX\DMS
 * @var array<int, array<string, mixed>> $rows
 * @var int                              $total
 * @var array<string, mixed>             $filters
 */

use AHX\DMS\Admin\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$ahx_dms_pages = (int) ceil( $total / max( 1, (int) $filters['per_page'] ) );
?>
<div class="wrap ahx-dms-wrap">
	<h1><?php esc_html_e( 'Audit Log', 'ahx-wp-dms' ); ?></h1>

	<form method="get">
		<input type="hidden" name="page" value="<?php echo esc_attr( Admin::PAGE_AUDIT ); ?>" />
		<p class="search-box ahx-dms-audit-filters">
			<label for="ahx-dms-audit-doc"><?php esc_html_e( 'Document ID', 'ahx-wp-dms' ); ?></label>
			<input type="number" id="ahx-dms-audit-doc" name="doc" min="0" value="<?php echo (int) $filters['document_id'] > 0 ? (int) $filters['document_id'] : ''; ?>" />
			<label for="ahx-dms-audit-action"><?php esc_html_e( 'Action', 'ahx-wp-dms' ); ?></label>
			<select id="ahx-dms-audit-action" name="audit_action">
				<option value=""><?php esc_html_e( 'All actions', 'ahx-wp-dms' ); ?></option>
				<?php
				$ahx_dms_actions = array( 'created', 'updated', 'version_added', 'downloaded', 'trashed', 'restored', 'deleted', 'indexed', 'index_retry', 'imported', 'mail_fetched', 'mail_released', 'settings_saved' );
				foreach ( $ahx_dms_actions as $ahx_dms_action ) :
					?>
					<option value="<?php echo esc_attr( $ahx_dms_action ); ?>" <?php selected( $filters['action'], $ahx_dms_action ); ?>><?php echo 'index_retry' === $ahx_dms_action ? esc_html__( 'Indexing retry requested', 'ahx-wp-dms' ) : ( 'mail_released' === $ahx_dms_action ? esc_html__( 'Mail review released', 'ahx-wp-dms' ) : esc_html( $ahx_dms_action ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php submit_button( __( 'Filter', 'ahx-wp-dms' ), '', '', false ); ?>
		</p>
	</form>

	<table class="widefat striped">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Date', 'ahx-wp-dms' ); ?></th>
				<th scope="col"><?php esc_html_e( 'User', 'ahx-wp-dms' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Action', 'ahx-wp-dms' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Document', 'ahx-wp-dms' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Details', 'ahx-wp-dms' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( array() === $rows ) : ?>
				<tr><td colspan="5"><?php esc_html_e( 'No audit entries found.', 'ahx-wp-dms' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $rows as $ahx_dms_row ) : ?>
				<tr>
					<td><?php echo esc_html( get_date_from_gmt( (string) $ahx_dms_row['created_at'], get_option( 'date_format' ) . ' H:i:s' ) ); ?></td>
					<td>
						<?php
						$ahx_dms_user = get_userdata( (int) $ahx_dms_row['user_id'] );
						echo esc_html( $ahx_dms_user ? $ahx_dms_user->display_name : __( 'System', 'ahx-wp-dms' ) );
						?>
					</td>
					<td><?php echo 'index_retry' === $ahx_dms_row['action'] ? esc_html__( 'Indexing retry requested', 'ahx-wp-dms' ) : ( 'mail_released' === $ahx_dms_row['action'] ? esc_html__( 'Mail review released', 'ahx-wp-dms' ) : esc_html( (string) $ahx_dms_row['action'] ) ); ?></td>
					<td>
						<?php if ( (int) $ahx_dms_row['document_id'] > 0 ) : ?>
							<a href="
							<?php
							echo esc_url(
								add_query_arg(
									array(
										'page' => Admin::PAGE_DOCUMENT,
										'doc'  => (int) $ahx_dms_row['document_id'],
									),
									admin_url( 'admin.php' )
								)
							);
							?>
										">
								#<?php echo (int) $ahx_dms_row['document_id']; ?>
							</a>
						<?php else : ?>
							&#8211;
						<?php endif; ?>
					</td>
					<td><code class="ahx-dms-audit-details"><?php echo esc_html( (string) ( $ahx_dms_row['details'] ?? '' ) ); ?></code></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>

	<?php if ( $ahx_dms_pages > 1 ) : ?>
		<div class="tablenav"><div class="tablenav-pages">
			<?php
			echo wp_kses_post(
				paginate_links(
					array(
						'base'    => add_query_arg( 'paged', '%#%' ),
						'format'  => '',
						'current' => (int) $filters['paged'],
						'total'   => $ahx_dms_pages,
					)
				) ?? ''
			);
			?>
		</div></div>
	<?php endif; ?>
</div>
