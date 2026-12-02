( function ( $ ) {
	'use strict';

	/**
	 * The module form. The stamp editor is mounted here when the form
	 * contains one (modules saved with the 0.1 field).
	 */
	FLBuilder.registerModuleHelper( 'image-stamper', {

		editor: null,

		init: function () {
			var form = $( '.fl-builder-settings:visible' );
			var el = form.find( '.bbis-editor' ).get( 0 );

			this.editor = null;
			if ( ! el ) {
				return;
			}
			if ( ! window.BBISEditor || ! window.BBISGeometry ) {
				// Translated message rendered by the field template (PHP), so it
				// works even when the editor script itself failed to load.
				el.textContent = el.getAttribute( 'data-missing' );
				return;
			}
			this.editor = new window.BBISEditor( el );
		},

		submit: function () {
			if ( this.editor && this.editor.blockSave() ) {
				return false;
			}
			this.editor = null;
			return true;
		}
	} );

	/**
	 * The layer form (a nested form; Beaver Builder runs the helper
	 * registered under the form's id).
	 *
	 * Edge lines only exist on 3D shapes. Beaver Builder's select toggles do
	 * not cascade: a toggle on a select that is itself hidden still shows its
	 * fields. So their visibility is worked out here from all three selects.
	 */
	FLBuilder.registerModuleHelper( 'bbis_layer', {

		init: function () {
			var form = $( '.fl-builder-settings:visible' ).last();
			var selects = form.find( 'select[name="type"], select[name="shape"], select[name="show_edges"]' );
			var update = function () {
				var solid = 'stamp' === form.find( 'select[name="type"]' ).val() &&
					'solid' === form.find( 'select[name="shape"]' ).val();
				var edges = solid && 'yes' === form.find( 'select[name="show_edges"]' ).val();

				form.find( '#fl-field-show_edges' ).toggle( solid );
				form.find( '#fl-field-edge_color, #fl-field-edge_width' ).toggle( edges );
			};

			selects.on( 'change', update );
			update();
		}
	} );
}( jQuery ) );
