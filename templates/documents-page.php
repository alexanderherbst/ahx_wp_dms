<?php
/**
 * Template: documents list page.
 *
 * @package AHX\DMS
 * @var \AHX\DMS\Admin\DocumentsListTable $list_table
 */

use AHX\DMS\Admin\Admin;
use AHX\DMS\Security\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap ahx-dms-wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Documents', 'ahx-wp-dms' ); ?></h1>
	<?php if ( current_user_can( Capabilities::UPLOAD ) ) : ?>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Admin::PAGE_UPLOAD ) ); ?>" class="page-title-action"><?php esc_html_e( 'Capture new', 'ahx-wp-dms' ); ?></a>
	<?php endif; ?>
	<hr class="wp-header-end" />

	<?php $list_table->views(); ?>

	<form method="get">
		<input type="hidden" name="page" value="<?php echo esc_attr( Admin::PAGE_DOCUMENTS ); ?>" />
		<?php
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter passthrough.
		$ahx_dms_status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		if ( 'trash' === $ahx_dms_status ) :
			?>
			<input type="hidden" name="status" value="trash" />
		<?php endif; ?>
		<?php
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter passthrough.
		if ( isset( $_GET['view'] ) && is_string( $_GET['view'] ) && 'emails' === sanitize_key( wp_unslash( $_GET['view'] ) ) ) :
			?>
			<input type="hidden" name="view" value="emails" />
		<?php endif; ?>
		<?php $list_table->search_box( __( 'Search documents', 'ahx-wp-dms' ), 'ahx-dms-search' ); ?>
		<?php $list_table->display(); ?>
	</form>
</div>
