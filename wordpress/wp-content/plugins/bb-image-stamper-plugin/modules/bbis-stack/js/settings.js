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
	 *   - the light fields: shape layers with a 3D shape and a colour;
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
				var shape = 'stamp' === val( 'bbis_layer_type' );
				var solid = shape && 'solid' === val( 'bbis_shape' );
				var canLight = solid && 'photo' !== val( 'bbis_fill' );

				form.find( '#fl-field-bbis_stamp' ).toggle( shape && ( solid || 'photo' === val( 'bbis_fill' ) ) );
				form.find( '#fl-field-bbis_light' ).toggle( canLight );
				form.find( '#fl-field-bbis_light_shadow, #fl-field-bbis_light_color, #fl-field-bbis_light_angle' ).toggle( canLight && 'yes' === val( 'bbis_light' ) );
				form.find( '#fl-field-bbis_show_edges' ).toggle( solid );
				form.find( '#fl-field-bbis_edge_color, #fl-field-bbis_edge_width' ).toggle( solid && 'yes' === val( 'bbis_show_edges' ) );
			};

			form.find( 'select[name="bbis_layer_type"], select[name="bbis_fill"], select[name="bbis_shape"], select[name="bbis_light"], select[name="bbis_show_edges"]' ).on( 'change', update );
			update();

			if ( ! editorEl ) {
				return;
			}
			if ( ! window.BBISEditor || ! window.BBISGeometry ) {
				// Translated message rendered by the field template (PHP), so it
				// works even when the editor script itself failed to load.
				editorEl.textContent = editorEl.getAttribute( 'data-bbis-missing' );
				return;
			}
			new window.BBISEditor( editorEl );
		}
	} );

	var config = window.BBISEditorConfig || { i18n: {} };
	var t = function ( key ) {
		return config.i18n[ key ] || key;
	};
	var fill = function ( template, values ) {
		return String( template ).replace( /%(\d)\$s/g, function ( m, n ) {
			return values[ n - 1 ];
		} );
	};

	// Beaver Builder cuts preview texts after 35 characters, at a word end.
	var short = function ( text ) {
		text = String( text ).replace( /\s+/g, ' ' );
		return text.length > 35 ? text.replace( /^(.{35}[^\s]*).*/, '$1' ) + '...' : text;
	};

	/**
	 * Name of the global colour a layer's fill is connected to, or ''. See
	 * BBIS_Colors in PHP. Beaver Builder has the names as HTML, with a prefix
	 * and a swatch around them, and the name also in a title when it comes
	 * from PHP.
	 */
	var globalColorName = function ( layer ) {
		var connection = layer.connections && layer.connections.bbis_fill_color;
		if ( 'string' === typeof connection ) {
			connection = parse( connection ) || parse( connection.replace( /\\/g, '' ) );
		}
		var labels = window.FLBuilderConfig && window.FLBuilderConfig.globalColorLabels;
		var html = connection && labels && labels[ connection.property ];
		if ( ! html ) {
			return '';
		}
		var label = $( '<div>' ).html( html );
		var title = label.find( '.prefix' ).attr( 'title' );
		return $.trim( title || label.find( '.prefix, .swatch' ).remove().end().text() );
	};

	/**
	 * Short automatic label for a layer without one, shown in the layer
	 * list: "Pentagon, #1daaff", "Dodecahedron, photo.jpg", "Hello world".
	 */
	var autoLabel = function ( layer ) {
		if ( ! layer ) {
			return '';
		}
		if ( 'text' === layer.bbis_layer_type ) {
			return short( layer.bbis_heading || layer.bbis_text || '' );
		}
		// The sides field accepts any number, the renderer clamps it to the
		// polygons that have a name.
		var names = config.i18n.polygons || {};
		var counts = Object.keys( names ).map( Number );
		var sides = parseInt( layer.bbis_sides, 10 );
		if ( counts.length && ! isNaN( sides ) ) {
			sides = Math.min( Math.max( sides, Math.min.apply( null, counts ) ), Math.max.apply( null, counts ) );
		}
		var shape = 'solid' === layer.bbis_shape ? t( 'shapeSolid' )
			: 'none' === layer.bbis_shape ? t( 'shapeNone' )
			: names[ sides ] || t( 'shapePolygon' );
		var what = 'photo' === layer.bbis_fill
			? ( layer.bbis_photo_src ? layer.bbis_photo_src.split( '/' ).pop() : t( 'photo' ) )
			: globalColorName( layer ) || ( layer.bbis_fill_color ? ( /^[0-9a-f]{3,8}$/i.test( layer.bbis_fill_color ) ? '#' : '' ) + layer.bbis_fill_color : '' );
		return short( what ? fill( t( 'autoLabel' ), [ shape, what ] ) : shape );
	};

	var parse = function ( value ) {
		try {
			return JSON.parse( String( value ).replace( /&#39;/g, "'" ) );
		} catch ( e ) {
			return null;
		}
	};

	/**
	 * The module form: the library (load a stack into the layer list, save
	 * the list as a stack) and automatic labels in the layer list.
	 */
	FLBuilder.registerModuleHelper( 'bbis-stack', {

		init: function () {
			var form = $( 'form.fl-builder-module-settings:visible' ).last();
			var table = form.find( '#fl-field-bbis_layers' );
			var lib = form.find( '.bbis-library' );
			var status = lib.find( '.bbis-status' );
			var select = lib.find( '.bbis-library-select' );
			var titleInput = lib.find( '.bbis-library-title' );
			var loadBtn = lib.find( '.bbis-library-load' );
			var saveBtn = lib.find( '.bbis-library-save' );
			var updateBtn = lib.find( '.bbis-library-update' );
			var busy = false;

			var rows = function () {
				return table.find( '.fl-builder-field-multiple' );
			};
			var input = function ( row ) {
				return $( row ).find( '.fl-form-field-edit' ).siblings( 'input' );
			};

			// Every row's text comes from its saved settings: the label, or an
			// automatic one. Beaver Builder only refreshes a row's text after
			// its layer form is saved when the row had a label or heading
			// when the list was drawn (ui-field-form.php only writes
			// data-preview-text then), so new and unlabelled rows went stale.
			var labelRows = function () {
				rows().each( function () {
					var layer = parse( input( this ).val() );
					var label = layer && layer.bbis_label ? $.trim( String( layer.bbis_label ) ) : '';
					$( this ).find( '.fl-form-field-preview-text' ).text( label ? short( label ) : autoLabel( layer ) );
				} );
			};
			table.on( 'change', 'input', function () {
				setTimeout( labelRows, 0 );
			} );
			labelRows();

			if ( ! lib.length ) {
				return;
			}

			var say = function ( text ) {
				status.text( text || '' );
			};
			var request = function ( action, data ) {
				return $.post( config.ajaxUrl, $.extend( { action: action, bbis_nonce: config.nonce }, data ) ).then( function ( res ) {
					if ( ! res || ! res.success ) {
						return $.Deferred().reject( res && res.data && res.data.message ).promise();
					}
					return res.data;
				}, function ( xhr ) {
					var msg = xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message;
					return $.Deferred().reject( msg ).promise();
				} );
			};
			var fail = function ( message ) {
				busy = false;
				say( message || t( 'requestFailed' ) );
			};
			var sync = function () {
				var chosen = select.val();
				loadBtn.prop( 'disabled', ! chosen || busy );
				updateBtn.prop( 'hidden', ! chosen );
			};
			var refresh = function ( selected ) {
				return request( 'bbis_list_stacks', {} ).then( function ( stacks ) {
					select.find( 'option' ).not( ':first' ).remove();
					$.each( stacks, function ( i, stack ) {
						$( '<option>' ).val( stack.id ).text( stack.title ).appendTo( select );
					} );
					select.val( selected ? String( selected ) : '' );
					sync();
				}, fail );
			};

			select.on( 'change', function () {
				var option = select.find( 'option:selected' );
				if ( select.val() ) {
					titleInput.val( option.text() );
				}
				say( '' );
				sync();
			} );

			loadBtn.on( 'click', function () {
				var id = select.val();
				if ( ! id || busy ) {
					return;
				}
				busy = true;
				say( t( 'loading' ) );
				request( 'bbis_get_stack', { bbis_id: id } ).then( function ( data ) {
					var list = rows();
					var first = list.first();
					list.not( first ).remove();

					$.each( data.layers, function ( i, layer ) {
						var row = 0 === i ? first : first.clone();
						if ( i > 0 ) {
							row.insertAfter( rows().last() );
						}
						input( row ).val( JSON.stringify( layer ) );
						row.find( '.fl-form-field-preview-text' ).text( layer.bbis_label || autoLabel( layer ) );
					} );

					FLBuilder._initMultipleFields();
					FLBuilder._renumberFields( table );
					FLBuilder._updateRepeaterFormState( table );
					input( rows().last() ).trigger( 'change' );

					busy = false;
					titleInput.val( data.title );
					say( fill( t( 'loaded' ), [ data.title ] ) );
					sync();
				}, fail );
			} );

			var save = function ( id ) {
				var title = $.trim( titleInput.val() );
				if ( busy ) {
					return;
				}
				if ( ! title ) {
					say( t( 'nameMissing' ) );
					titleInput.trigger( 'focus' );
					return;
				}
				var layers = [];
				rows().each( function () {
					var layer = parse( input( this ).val() );
					if ( layer ) {
						layers.push( layer );
					}
				} );
				busy = true;
				say( t( 'saving' ) );
				request( 'bbis_save_stack', { bbis_id: id || 0, bbis_title: title, bbis_layers: JSON.stringify( layers ) } ).then( function ( data ) {
					busy = false;
					refresh( data.id );
					say( fill( id ? t( 'updated' ) : t( 'saved' ), [ data.title ] ) );
				}, fail );
			};

			saveBtn.on( 'click', function () {
				save( 0 );
			} );
			updateBtn.on( 'click', function () {
				save( select.val() );
			} );

			refresh();
		}
	} );
}( jQuery ) );
