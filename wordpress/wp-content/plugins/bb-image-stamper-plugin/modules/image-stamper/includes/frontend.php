<?php
/**
 * Stamped Image module output.
 *
 * @var BBIS_Image_Stamper_Module $module
 * @var object                    $settings
 * @var string                    $id
 *
 * @package BBImageStamper
 */

defined( 'ABSPATH' ) || exit;

$bbis_stamp = $module->get_stamp();
$bbis_svg   = $bbis_stamp ? BBIS_Stamps::render_svg(
	$bbis_stamp,
	array(
		'id'         => 'bbis-' . $id,
		'show_edges' => 'yes' === $settings->show_edges,
		'edge_color' => $module->edge_color(),
		'edge_width' => isset( $settings->edge_width ) && '' !== $settings->edge_width ? (float) $settings->edge_width : 2,
		'alt'        => isset( $settings->alt ) ? $settings->alt : '',
	)
) : '';
?>
<div class="bbis-stamp-module">
	<?php if ( $bbis_svg ) : ?>
		<div class="bbis-stamp-wrap">
			<?php echo $bbis_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in BBIS_Stamps::render_svg(). ?>
		</div>
	<?php elseif ( FLBuilderModel::is_builder_active() ) : ?>
		<div class="bbis-stamp-placeholder">
			<?php esc_html_e( 'Choose a photo, position the dodecahedron and press Stamp.', 'bb-image-stamper' ); ?>
		</div>
	<?php endif; ?>
</div>
