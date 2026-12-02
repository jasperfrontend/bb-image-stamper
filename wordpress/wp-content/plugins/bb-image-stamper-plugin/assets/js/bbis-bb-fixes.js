/**
 * Works around a Beaver Builder bug that makes new modules show up twice,
 * empty, or not at all in the builder preview (seen in 2.11.1). It affects
 * every module type, not only this plugin's.
 *
 * The bug: when a module is added while another settings form is open,
 * FLBuilder._addModuleComplete renders the new module right away, and then
 * opens its settings with the same layout data, which FLBuilderPreview
 * renders a second time. Both renders carry `nodeParent` ("append to this
 * column"), so the module is appended twice, and the second render first
 * empties the copy that is already there. When the column itself was
 * re-rendered in between, the module is appended to a column that is no
 * longer on the page, and it disappears.
 *
 * The fix runs at the last moment before Beaver Builder inserts the HTML of
 * a partial render (FLBuilderAJAXLayout#_addNewHTML), using the page as it
 * is then:
 *   - a "new" node that is already on the page is replaced instead of added
 *     again, and extra copies are removed;
 *   - a parent that is no longer on the page is looked up again by its node;
 *   - a node to replace that is no longer on the page is looked up again.
 * Nothing changes for renders that are already right.
 *
 * Loaded in both builder windows; the layout renderer may live in either.
 */
( function () {
	'use strict';

	var log = function ( msg, data ) {
		if ( window.BBISDebug ) {
			window.BBISDebug.warn( 'render', 'FIX: ' + msg, data );
		}
	};

	var connected = function ( doc, $set ) {
		return $set && $set.length && $set.toArray().every( function ( el ) {
			return doc.contains( el );
		} );
	};

	// Finds the live counterpart of an element that was removed from the
	// page: the same kind of element inside the same node, which is now a
	// fresh copy.
	var relocate = function ( $, doc, $gone ) {
		var holder = $gone.closest( '[data-node]' );
		var id = holder.attr( 'data-node' );
		if ( ! id ) {
			return null;
		}
		var live = $( doc ).find( '.fl-node-' + id ).filter( function () {
			return this.getAttribute( 'data-node' ) === id;
		} ).first();
		if ( ! live.length ) {
			return null;
		}
		if ( holder[ 0 ] === $gone[ 0 ] ) {
			return live;
		}
		var cls = $gone[ 0 ].classList[ 0 ];
		if ( ! cls ) {
			return null;
		}
		var match = live.find( '.' + cls ).filter( function () {
			return $( this ).closest( '[data-node]' )[ 0 ] === live[ 0 ];
		} ).first();
		return match.length ? match : null;
	};

	var repair = function ( layout, $ ) {
		var data = layout._data;
		if ( ! data || ! data.partial || ! data.nodeId || ! layout._body || ! layout._body[ 0 ] ) {
			return;
		}
		var doc = layout._body[ 0 ].ownerDocument;
		var live = $( doc ).find( '.fl-node-' + data.nodeId );

		if ( data.nodeParent ) {
			if ( live.length ) {
				if ( live.length > 1 ) {
					live.slice( 1 ).remove();
				}
				layout._content = live.first();
				data.nodeParent = null;
				log( 'node ' + data.nodeId + ' is already on the page; replacing it instead of adding it again', { copiesRemoved: live.length - 1 } );
			} else if ( ! connected( doc, data.nodeParent ) ) {
				var parent = relocate( $, doc, data.nodeParent );
				if ( parent ) {
					data.nodeParent = parent;
					log( 'the parent of node ' + data.nodeId + ' was re-rendered; using the parent that is on the page now' );
				} else {
					log( 'the parent of node ' + data.nodeId + ' is gone and could not be found again' );
				}
			}
			return;
		}

		if ( ! connected( doc, layout._content ) && live.length ) {
			if ( live.length > 1 ) {
				live.slice( 1 ).remove();
			}
			layout._content = live.first();
			log( 'node ' + data.nodeId + ' was replaced on the page in the meantime; updating the copy that is there now' );
		} else if ( live.length > 1 && connected( doc, layout._content ) ) {
			live.not( layout._content.first() ).remove();
			layout._content = layout._content.first();
			log( 'node ' + data.nodeId + ' was on the page ' + live.length + ' times; removed the extra copies' );
		}
	};

	var patch = function () {
		var Layout = window.FLBuilderAJAXLayout;
		var $ = window.jQuery;
		if ( ! Layout || ! Layout.prototype || ! $ ) {
			return false;
		}
		var P = Layout.prototype;
		if ( P.__bbisFixed || 'function' !== typeof P._addNewHTML ) {
			return true;
		}
		P.__bbisFixed = true;

		var orig = P._addNewHTML;
		P._addNewHTML = function () {
			try {
				repair( this, $ );
			} catch ( e ) {
				log( 'repair failed; leaving the render as it was', e );
			}
			return orig.apply( this, arguments );
		};
		return true;
	};

	var tries = 0;
	var timer = setInterval( function () {
		if ( patch() || ++tries > 600 ) {
			clearInterval( timer );
		}
	}, 50 );
}() );
