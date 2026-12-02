<?php
/**
 * Underscore template for the `bbis-stack-library` custom field: load a
 * stack from the library into the module, or save the module's layers to
 * the library. The controls have no name, so nothing here is saved with the
 * module; the module's js/settings.js does the work.
 *
 * @package BBImageStamper
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="bbis-library">
	<div class="bbis-library-row">
		<select class="bbis-library-select" aria-label="<?php esc_attr_e( 'Stack from the library', 'bb-image-stamper' ); ?>">
			<option value=""><?php esc_html_e( 'Choose a stack…', 'bb-image-stamper' ); ?></option>
		</select>
		<button type="button" class="fl-builder-button fl-builder-button-small bbis-library-load" disabled><?php esc_html_e( 'Load', 'bb-image-stamper' ); ?></button>
	</div>
	<p class="fl-field-description"><?php esc_html_e( "Loading replaces this module's layers. Cancel these settings to undo it.", 'bb-image-stamper' ); ?></p>

	<div class="bbis-library-row">
		<input type="text" class="bbis-library-title" placeholder="<?php esc_attr_e( 'Name of the stack', 'bb-image-stamper' ); ?>" aria-label="<?php esc_attr_e( 'Name of the stack', 'bb-image-stamper' ); ?>" />
	</div>
	<div class="bbis-library-row">
		<button type="button" class="fl-builder-button fl-builder-button-small bbis-library-save"><?php esc_html_e( 'Save as new stack', 'bb-image-stamper' ); ?></button>
		<button type="button" class="fl-builder-button fl-builder-button-small bbis-library-update" hidden><?php esc_html_e( 'Update chosen stack', 'bb-image-stamper' ); ?></button>
	</div>

	<p class="fl-field-description bbis-status" role="status" aria-live="polite"></p>
</div>
