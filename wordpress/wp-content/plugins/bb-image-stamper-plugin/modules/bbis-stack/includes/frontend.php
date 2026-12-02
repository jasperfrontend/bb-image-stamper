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
?>
<div <?php $module->render_attributes( array( 'class' => array( 'bbis-stamp-module' ) ) ); ?>>
	<?php if ( '' !== $bbis_html ) : ?>
		<div class="bbis-stamp-wrap">
			<div class="bbis-stack">
				<?php echo $bbis_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in BBIS_Layers::render(). ?>
			</div>
		</div>
	<?php elseif ( FLBuilderModel::is_builder_active() ) : ?>
		<div class="bbis-stamp-placeholder">
			<?php esc_html_e( 'Add a layer: a colour or a photo cut into a shape, or text.', 'bb-image-stamper' ); ?>
		</div>
	<?php endif; ?>
</div>
