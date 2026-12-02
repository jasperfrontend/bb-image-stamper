<?php
/**
 * Underscore template for the `bbis-stamp-editor` custom field, used in the
 * layer form. Beaver Builder prints this inside <script type="text/html"> and
 * renders it with wp.template; {{data.name}} / {{data.value}} are the field's
 * name and saved value: the editor's result as JSON (photo crop, 3D pose,
 * outline and edges). The interactive editor is attached by the module's
 * js/settings.js and reads the layer's fill, photo and shape from the form.
 *
 * @package BBImageStamper
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="bbis-editor" data-bbis-missing="<?php esc_attr_e( 'The editor could not load. Reload the builder.', 'bb-image-stamper' ); ?>">
	<input type="hidden" class="bbis-stamp-data" name="{{data.name}}" value="{{data.value}}" />

	<div class="bbis-stage" data-bbis-mode="frame">
		<canvas class="bbis-canvas" tabindex="0" aria-label="<?php esc_attr_e( 'Layer preview. Drag to adjust; arrow keys work too.', 'bb-image-stamper' ); ?>"></canvas>
		<div class="bbis-empty"><?php esc_html_e( 'Choose a photo under Fill', 'bb-image-stamper' ); ?></div>
	</div>

	<?php
	/*
	 * Beaver Builder's own button-group markup, so it gets BB's styling (incl.
	 * dark mode). There is no input inside, so BB's button-group script only
	 * toggles data-selected; the editor reads the mode from data-bbis-mode.
	 */
	?>
	<div class="fl-button-group-field fl-flex-grow bbis-modes" data-allow-empty="false" role="group" aria-label="<?php esc_attr_e( 'Drag mode', 'bb-image-stamper' ); ?>">
		<div class="fl-button-group-field-options fl-dividers">
			<button type="button" class="fl-button-group-field-option" data-bbis-mode="frame" data-selected="1" aria-pressed="true"><?php esc_html_e( 'Frame photo', 'bb-image-stamper' ); ?></button>
			<button type="button" class="fl-button-group-field-option" data-bbis-mode="rotate" data-selected="0" aria-pressed="false"><?php esc_html_e( 'Rotate shape', 'bb-image-stamper' ); ?></button>
			<button type="button" class="fl-button-group-field-option" data-bbis-mode="move" data-selected="0" aria-pressed="false"><?php esc_html_e( 'Move shape', 'bb-image-stamper' ); ?></button>
		</div>
	</div>
	<p class="fl-field-description bbis-hint"><?php esc_html_e( 'Drag on the preview. In Rotate, hold Shift to spin. Changes apply right away.', 'bb-image-stamper' ); ?></p>

	<label class="bbis-slider" data-bbis-for="photo">
		<span><?php esc_html_e( 'Photo zoom', 'bb-image-stamper' ); ?></span>
		<input type="range" data-bbis="zoom" min="1" max="10" step="0.01" value="1" />
	</label>
	<label class="bbis-slider" data-bbis-for="solid">
		<span><?php esc_html_e( 'Shape size', 'bb-image-stamper' ); ?></span>
		<input type="range" data-bbis="size" min="5" max="70" step="1" value="47" />
	</label>

	<div class="bbis-row" data-bbis-for="solid">
		<button type="button" class="fl-builder-button fl-builder-button-small bbis-reset-btn"><?php esc_html_e( 'Reset rotation', 'bb-image-stamper' ); ?></button>
	</div>

	<p class="fl-field-description bbis-status" role="status" aria-live="polite"></p>
</div>
