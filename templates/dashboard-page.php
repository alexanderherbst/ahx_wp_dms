<?php
/**
 * Template: installation dashboard.
 *
 * @package AHX\DMS
 * @var array<string, array<string, string>> $sections
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap ahx-dms-wrap">
	<h1><?php esc_html_e( 'AHX DMS Dashboard', 'ahx-wp-dms' ); ?></h1>
	<p><?php esc_html_e( 'Server details describe the server handling this request and may vary between requests.', 'ahx-wp-dms' ); ?></p>
	<?php foreach ( $sections as $section => $rows ) : ?>
		<h2><?php echo esc_html( $section ); ?></h2>
		<table class="widefat striped ahx-dms-system-table">
			<tbody>
				<?php foreach ( $rows as $label => $value ) : ?>
					<tr>
						<th scope="row"><?php echo esc_html( $label ); ?></th>
						<td><?php echo esc_html( $value ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endforeach; ?>
</div>
