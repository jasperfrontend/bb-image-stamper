<?php
/**
 * Underscore template for the `bbis-stamp-editor` custom field.
 * Beaver Builder prints this inside <script type="text/html"> and renders it
 * with wp.template; {{data.name}} / {{data.value}} are the field's name and
 * saved value (the stamp ID). The interactive editor is attached by the
 * module's js/settings.js.
 *
 * @package BBImageStamper
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="bbis-editor" data-missing="<?php esc_attr_e( 'The stamp editor could not load. Reload the builder.', 'bb-image-stamper' ); ?>">
	<input type="hidden" class="bbis-stamp-id" name="{{data.name}}" value="{{data.value}}" />

	<div class="bbis-row">
		<select class="bbis-library-select" aria-label="<?php esc_attr_e( 'Stamp library', 'bb-image-stamper' ); ?>">
			<option value=""><?php esc_html_e( 'Loading…', 'bb-image-stamper' ); ?></option>
		</select>
		<button type="button" class="fl-builder-button fl-builder-button-small bbis-choose-btn"><?php esc_html_e( 'Choose photo', 'bb-image-stamper' ); ?></button>
	</div>

	<div class="bbis-stage" data-mode="rotate">
		<canvas class="bbis-canvas" tabindex="0" aria-label="<?php esc_attr_e( 'Stamp preview. Drag to adjust; arrow keys work too.', 'bb-image-stamper' ); ?>"></canvas>
		<div class="bbis-empty"><?php esc_html_e( 'Choose a photo to start', 'bb-image-stamper' ); ?></div>
	</div>

	<?php
	/*
	 * Beaver Builder's own button-group markup, so it gets BB's styling (incl.
	 * dark mode). There is no input inside, so BB's button-group script only
	 * toggles data-selected; the editor reads the mode from data-mode.
	 */
	?>
	<div class="fl-button-group-field fl-flex-grow bbis-modes" data-allow-empty="false" role="group" aria-label="<?php esc_attr_e( 'Drag mode', 'bb-image-stamper' ); ?>">
		<div class="fl-button-group-field-options fl-dividers">
			<button type="button" class="fl-button-group-field-option" data-mode="frame" data-selected="0" aria-pressed="false"><?php esc_html_e( 'Frame photo', 'bb-image-stamper' ); ?></button>
			<button type="button" class="fl-button-group-field-option" data-mode="rotate" data-selected="1" aria-pressed="true"><?php esc_html_e( 'Rotate shape', 'bb-image-stamper' ); ?></button>
			<button type="button" class="fl-button-group-field-option" data-mode="move" data-selected="0" aria-pressed="false"><?php esc_html_e( 'Move shape', 'bb-image-stamper' ); ?></button>
		</div>
	</div>
	<p class="fl-field-description bbis-hint"><?php esc_html_e( 'Drag on the preview. In Rotate, hold Shift to spin. Use the sliders to zoom the photo and resize the shape.', 'bb-image-stamper' ); ?></p>

	<label class="bbis-slider">
		<span><?php esc_html_e( 'Photo zoom', 'bb-image-stamper' ); ?></span>
		<input type="range" data-bbis="zoom" min="1" max="10" step="0.01" value="1" disabled />
	</label>
	<label class="bbis-slider">
		<span><?php esc_html_e( 'Shape size', 'bb-image-stamper' ); ?></span>
		<input type="range" data-bbis="size" min="5" max="70" step="1" value="42" disabled />
	</label>

	<div class="bbis-row">
		<input type="text" class="bbis-title" placeholder="<?php esc_attr_e( 'Stamp name', 'bb-image-stamper' ); ?>" aria-label="<?php esc_attr_e( 'Stamp name', 'bb-image-stamper' ); ?>" />
		<button type="button" class="fl-builder-button fl-builder-button-small bbis-reset-btn"><?php esc_html_e( 'Reset rotation', 'bb-image-stamper' ); ?></button>
	</div>

	<p class="fl-field-description bbis-notice" hidden></p>

	<div class="bbis-row">
		<button type="button" class="fl-builder-button fl-builder-button-primary bbis-stamp-btn" disabled><?php echo esc_html_x( 'Stamp', 'verb: button that saves the photo + shape', 'bb-image-stamper' ); ?></button>
		<button type="button" class="fl-builder-button bbis-copy-btn" hidden><?php esc_html_e( 'Save as new', 'bb-image-stamper' ); ?></button>
		<span class="bbis-status" role="status" aria-live="polite"></span>
	</div>
</div>
