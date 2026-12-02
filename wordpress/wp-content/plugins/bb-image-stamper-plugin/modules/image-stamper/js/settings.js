( function ( $ ) {
	'use strict';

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
}( jQuery ) );
