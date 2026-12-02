( function ( $ ) {
	'use strict';

	/**
	 * The layer form (a nested form; Beaver Builder runs the helper
	 * registered under the form's id, see FLBuilder._renderFormFieldSettings).
	 *
	 * Beaver Builder's select toggles do not cascade: a toggle on a select
	 * that is itself hidden still shows its fields. So the fields that depend
	 * on more than one select are shown and hidden here:
	 *
	 *   - the editor: shape layers with a photo, or with a 3D shape;
	 *   - the edge-line fields: shape layers with a 3D shape.
	 */
	FLBuilder.registerModuleHelper( 'bbis_layer', {

		init: function () {
			var form = $( '.fl-builder-settings:visible' ).last();
			var editorEl = form.find( '.bbis-editor' ).get( 0 );
			var val = function ( name ) {
				return form.find( 'select[name="' + name + '"]' ).val();
			};
			var update = function () {
				var shape = 'stamp' === val( 'type' );
				var solid = shape && 'solid' === val( 'shape' );

				form.find( '#fl-field-stamp' ).toggle( shape && ( solid || 'photo' === val( 'fill' ) ) );
				form.find( '#fl-field-show_edges' ).toggle( solid );
				form.find( '#fl-field-edge_color, #fl-field-edge_width' ).toggle( solid && 'yes' === val( 'show_edges' ) );
			};

			form.find( 'select[name="type"], select[name="fill"], select[name="shape"], select[name="show_edges"]' ).on( 'change', update );
			update();

			if ( ! editorEl ) {
				return;
			}
			if ( ! window.BBISEditor || ! window.BBISGeometry ) {
				// Translated message rendered by the field template (PHP), so it
				// works even when the editor script itself failed to load.
				editorEl.textContent = editorEl.getAttribute( 'data-missing' );
				return;
			}
			new window.BBISEditor( editorEl );
		}
	} );
}( jQuery ) );
