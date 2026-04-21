<?php
/**
 * Image Row Template.
 *
 * Used in the images table. Expects $image variable.
 *
 * @package SmartImageOptimizer
 * @var array $image Image data from SIO_Image_Processor::get_image_data()
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$row_class   = $image['is_optimized'] ? 'iop-row--optimized' : '';
$status_map  = array(
	'optimized'     => array( 'label' => __( 'Optimized', 'smart-image-optimizer' ), 'class' => 'iop-badge--success' ),
	'processing'    => array( 'label' => __( 'Processing…', 'smart-image-optimizer' ), 'class' => 'iop-badge--info' ),
	'failed'        => array( 'label' => __( 'Failed', 'smart-image-optimizer' ), 'class' => 'iop-badge--danger' ),
	'restored'      => array( 'label' => __( 'Restored', 'smart-image-optimizer' ), 'class' => 'iop-badge--neutral' ),
	'not_optimized' => array( 'label' => __( 'Not Optimized', 'smart-image-optimizer' ), 'class' => 'iop-badge--neutral' ),
);
$status_key  = isset( $status_map[ $image['status'] ] ) ? $image['status'] : 'not_optimized';
$status_info = $status_map[ $status_key ];
?>
<tr class="iop-image-row <?php echo esc_attr( $row_class ); ?>"
	id="iop-row-<?php echo esc_attr( $image['id'] ); ?>"
	data-id="<?php echo esc_attr( $image['id'] ); ?>">

	<!-- Thumbnail -->
	<td class="iop-col-thumb">
		<?php if ( $image['thumbnail'] ) : ?>
		<a href="<?php echo esc_url( get_edit_post_link( $image['id'] ) ); ?>" target="_blank" rel="noopener">
			<img src="<?php echo esc_url( $image['thumbnail'] ); ?>"
				alt="<?php echo esc_attr( $image['alt'] ); ?>"
				class="iop-thumb"
				width="60"
				height="60"
				loading="lazy">
		</a>
		<?php else : ?>
		<div class="iop-thumb-placeholder">
			<span class="dashicons dashicons-format-image"></span>
		</div>
		<?php endif; ?>
	</td>

	<!-- Filename -->
	<td class="iop-col-filename">
		<span class="iop-filename" title="<?php echo esc_attr( $image['filename'] ); ?>">
			<?php echo esc_html( $image['filename'] ); ?>
		</span>
		<div class="iop-row-actions">
			<a href="<?php echo esc_url( $image['url'] ); ?>" target="_blank" rel="noopener" class="iop-link">
				<?php esc_html_e( 'View', 'smart-image-optimizer' ); ?>
			</a>
			&nbsp;|&nbsp;
			<a href="<?php echo esc_url( get_edit_post_link( $image['id'] ) ); ?>" target="_blank" rel="noopener" class="iop-link">
				<?php esc_html_e( 'Edit', 'smart-image-optimizer' ); ?>
			</a>
		</div>
	</td>

	<!-- ALT Tag -->
	<td class="iop-col-alt">
		<div class="iop-alt-display" data-id="<?php echo esc_attr( $image['id'] ); ?>">
			<?php if ( ! empty( $image['alt'] ) ) : ?>
			<span class="iop-alt-text" title="<?php echo esc_attr( $image['alt'] ); ?>">
				<?php echo esc_html( wp_trim_words( $image['alt'], 6, '…' ) ); ?>
			</span>
			<?php else : ?>
			<span class="iop-alt-missing">
				<span class="dashicons dashicons-warning"></span>
				<?php esc_html_e( 'Missing', 'smart-image-optimizer' ); ?>
			</span>
			<?php endif; ?>
		</div>
	</td>

	<!-- Original Size -->
	<td class="iop-col-size">
		<span class="iop-size-original">
			<?php echo esc_html( size_format( $image['original_size'] ) ); ?>
		</span>
	</td>

	<!-- Optimized Size -->
	<td class="iop-col-optimized">
		<?php if ( $image['is_optimized'] && $image['optimized_size'] > 0 ) : ?>
		<span class="iop-size-optimized">
			<?php echo esc_html( size_format( $image['optimized_size'] ) ); ?>
		</span>
		<?php else : ?>
		<span class="iop-size-na">—</span>
		<?php endif; ?>
	</td>

	<!-- Savings -->
	<td class="iop-col-savings">
		<?php if ( $image['is_optimized'] && $image['savings_percent'] > 0 ) : ?>
		<div class="iop-savings">
			<span class="iop-savings-percent iop-badge iop-badge--success">
				<?php echo esc_html( $image['savings_percent'] ); ?>%
			</span>
			<span class="iop-savings-bytes">
				<?php echo esc_html( '-' . size_format( $image['savings_bytes'] ) ); ?>
			</span>
		</div>
		<?php else : ?>
		<span class="iop-size-na">—</span>
		<?php endif; ?>
	</td>

	<!-- Status -->
	<td class="iop-col-status">
		<span class="iop-badge <?php echo esc_attr( $status_info['class'] ); ?>">
			<?php echo esc_html( $status_info['label'] ); ?>
		</span>
	</td>

	<!-- Actions -->
	<td class="iop-col-actions">
		<div class="iop-actions">

			<?php if ( ! $image['is_optimized'] ) : ?>
			<button type="button"
				class="button button-small iop-btn-optimize"
				data-id="<?php echo esc_attr( $image['id'] ); ?>"
				title="<?php esc_attr_e( 'Optimize this image', 'smart-image-optimizer' ); ?>">
				<span class="dashicons dashicons-performance"></span>
				<?php esc_html_e( 'Optimize', 'smart-image-optimizer' ); ?>
			</button>
			<?php else : ?>
			<button type="button"
				class="button button-small iop-btn-reoptimize"
				data-id="<?php echo esc_attr( $image['id'] ); ?>"
				title="<?php esc_attr_e( 'Re-optimize this image', 'smart-image-optimizer' ); ?>">
				<span class="dashicons dashicons-update"></span>
				<?php esc_html_e( 'Re-Opt', 'smart-image-optimizer' ); ?>
			</button>
			<?php endif; ?>

			<button type="button"
				class="button button-small iop-btn-alt"
				data-id="<?php echo esc_attr( $image['id'] ); ?>"
				data-current-alt="<?php echo esc_attr( $image['alt'] ); ?>"
				title="<?php esc_attr_e( 'Edit ALT tag', 'smart-image-optimizer' ); ?>">
				<span class="dashicons dashicons-tag"></span>
				<?php esc_html_e( 'ALT', 'smart-image-optimizer' ); ?>
			</button>

			<button type="button"
				class="button button-small iop-btn-rename"
				data-id="<?php echo esc_attr( $image['id'] ); ?>"
				data-current-name="<?php echo esc_attr( pathinfo( $image['filename'], PATHINFO_FILENAME ) ); ?>"
				title="<?php esc_attr_e( 'Rename file', 'smart-image-optimizer' ); ?>">
				<span class="dashicons dashicons-edit"></span>
				<?php esc_html_e( 'Rename', 'smart-image-optimizer' ); ?>
			</button>

			<?php if ( $image['has_backup'] ) : ?>
			<button type="button"
				class="button button-small iop-btn-restore"
				data-id="<?php echo esc_attr( $image['id'] ); ?>"
				title="<?php esc_attr_e( 'Restore original image', 'smart-image-optimizer' ); ?>">
				<span class="dashicons dashicons-undo"></span>
				<?php esc_html_e( 'Restore', 'smart-image-optimizer' ); ?>
			</button>
			<?php endif; ?>

		</div><!-- /.iop-actions -->

		<!-- Inline spinner/message per row -->
		<div class="iop-row-status" style="display:none;">
			<span class="spinner is-active"></span>
			<span class="iop-row-message"></span>
		</div>
	</td>

</tr>
