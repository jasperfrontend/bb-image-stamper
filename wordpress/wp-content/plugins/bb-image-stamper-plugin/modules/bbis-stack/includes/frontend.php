<?php
/**
 * Stack module output.
 *
 * @var BBIS_Stack_Module $module
 * @var object                    $settings
 * @var string                    $id
 *
 * @package BBImageStamper
 */

defined( 'ABSPATH' ) || exit;

$bbis_layers = $module->get_layers();
$bbis_html   = $bbis_layers ? BBIS_Layers::render( $bbis_layers, $id ) : '';

// With a link, the square's wrapper is the link itself. A stack holds no
// links of its own, so a real <a> is safe here (Beaver Builder's Box module
// needs a scripted div instead, because a box can contain other links).
$bbis_link     = $module->get_link_attributes();
$bbis_wrap_tag = $bbis_link ? 'a' : 'div';
$bbis_wrap_att = '';
foreach ( $bbis_link as $bbis_att => $bbis_val ) {
	$bbis_wrap_att .= true === $bbis_val ? ' ' . $bbis_att : ' ' . $bbis_att . '="' . esc_attr( $bbis_val ) . '"';
}
?>
<div <?php $module->render_attributes( array( 'class' => array( 'bbis-stamp-module' ) ) ); ?>>
	<?php if ( '' !== $bbis_html ) : ?>
		<<?php echo $bbis_wrap_tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 'a' or 'div'. ?> class="bbis-stamp-wrap"<?php echo $bbis_wrap_att; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>>
			<div class="bbis-stack">
				<?php echo $bbis_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in BBIS_Layers::render(). ?>
			</div>
		</<?php echo $bbis_wrap_tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 'a' or 'div'. ?>>
	<?php elseif ( FLBuilderModel::is_builder_active() ) : ?>
		<div class="bbis-stamp-placeholder">
			<?php esc_html_e( 'Add a layer: a colour or a photo cut into a shape, or text.', 'bb-image-stamper' ); ?>
		</div>
	<?php endif; ?>
</div>
