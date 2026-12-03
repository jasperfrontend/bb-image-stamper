/**
 * Stack edit page: drag the handle on the preview's right edge (or focus it
 * and use the arrow keys) to make the preview wider or narrower. The stack
 * scales with it, text included.
 */
( function () {
	'use strict';

	var MIN = 120;

	document.querySelectorAll( '.bbis-resizable' ).forEach( function ( box ) {
		var preview = box.querySelector( '.bbis-admin-preview' );
		var handle  = box.querySelector( '.bbis-resize-handle' );
		if ( ! preview || ! handle ) {
			return;
		}

		var startX = 0;
		var startW = 0;

		// As wide as the meta box allows, keeping room for the handle.
		function max() {
			return Math.max( MIN, box.parentNode.clientWidth - ( box.offsetWidth - preview.offsetWidth ) );
		}

		function set( width ) {
			var limit = max();
			width     = Math.round( Math.min( limit, Math.max( MIN, width ) ) );
			preview.style.width = width + 'px';
			handle.setAttribute( 'aria-valuemin', MIN );
			handle.setAttribute( 'aria-valuemax', Math.round( limit ) );
			handle.setAttribute( 'aria-valuenow', width );
		}

		handle.addEventListener( 'pointerdown', function ( e ) {
			if ( 0 !== e.button ) {
				return;
			}
			e.preventDefault();
			startX = e.clientX;
			startW = preview.offsetWidth;
			handle.setPointerCapture( e.pointerId );
			box.classList.add( 'is-resizing' );
		} );

		handle.addEventListener( 'pointermove', function ( e ) {
			if ( handle.hasPointerCapture( e.pointerId ) ) {
				set( startW + e.clientX - startX );
			}
		} );

		handle.addEventListener( 'lostpointercapture', function () {
			box.classList.remove( 'is-resizing' );
		} );

		handle.addEventListener( 'keydown', function ( e ) {
			var step = e.shiftKey ? 50 : 10;
			if ( 'ArrowRight' === e.key || 'ArrowUp' === e.key ) {
				set( preview.offsetWidth + step );
			} else if ( 'ArrowLeft' === e.key || 'ArrowDown' === e.key ) {
				set( preview.offsetWidth - step );
			} else if ( 'Home' === e.key ) {
				set( MIN );
			} else if ( 'End' === e.key ) {
				set( max() );
			} else {
				return;
			}
			e.preventDefault();
		} );

		set( preview.offsetWidth );
	} );
}() );
