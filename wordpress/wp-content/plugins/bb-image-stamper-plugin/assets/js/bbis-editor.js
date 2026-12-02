/**
 * Stamp editor for the Stamped Image module's settings panel.
 *
 * Runs in Beaver Builder's top-level window (where module settings forms
 * live since BB 2.9). Vanilla JS; uses wp.media for the photo picker.
 *
 * Internal controls have no `name`, so BB never serializes them. Their
 * `change` events are stopped at the editor root, so only the hidden
 * stamp ID input triggers BB's preview refresh.
 */
( function ( root ) {
	'use strict';

	var G = root.BBISGeometry;
	var CFG = root.BBISEditorConfig || { i18n: {} };

	function t( key ) {
		return ( CFG.i18n && CFG.i18n[ key ] ) || key;
	}

	function clamp( v, min, max ) {
		return Math.max( min, Math.min( max, v ) );
	}

	function round( v ) {
		return Math.round( v * 1e5 ) / 1e5;
	}

	function post( action, data ) {
		var body = new FormData();
		body.append( 'action', action );
		body.append( 'nonce', CFG.nonce );
		Object.keys( data || {} ).forEach( function ( k ) { body.append( k, data[ k ] ); } );
		return fetch( CFG.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' } )
			.then( function ( res ) { return res.json(); } )
			.then( function ( json ) {
				if ( ! json || ! json.success ) {
					throw new Error( ( json && json.data && json.data.message ) || t( 'requestFailed' ) );
				}
				return json.data;
			} );
	}

	var MIN_ZOOM = 1;
	var MAX_ZOOM = 10;
	var MIN_R = 0.05;
	var MAX_R = 0.7;

	/**
	 * @param {HTMLElement} el The .bbis-editor element rendered by the field template.
	 */
	function Editor( el ) {
		this.el = el;
		this.q = function ( sel ) { return el.querySelector( sel ); };

		this.input = this.q( '.bbis-stamp-id' );
		this.stage = this.q( '.bbis-stage' );
		this.canvas = this.q( '.bbis-canvas' );
		this.ctx = this.canvas.getContext( '2d' );
		this.statusEl = this.q( '.bbis-status' );
		this.noticeEl = this.q( '.bbis-notice' );
		this.titleEl = this.q( '.bbis-title' );
		this.librarySel = this.q( '.bbis-library-select' );
		this.zoomEl = this.q( '[data-bbis="zoom"]' );
		this.sizeEl = this.q( '[data-bbis="size"]' );
		this.stampBtn = this.q( '.bbis-stamp-btn' );
		this.copyBtn = this.q( '.bbis-copy-btn' );

		this.mode = 'rotate';
		this.image = null; // { id, url, width, height, el }
		this.frame = null; // square crop in full-image pixels: { x, y, s }
		this.shape = G.defaultShape();
		this.stampId = parseInt( this.input.value, 10 ) || 0;
		this.dirty = false;
		this.warned = false;
		this.size = 0;

		this.bind();
		this.resize();
		this.loadLibrary();

		if ( this.stampId ) {
			this.loadStamp( this.stampId );
		} else {
			this.render();
		}
		this.syncButtons();
	}

	Editor.prototype = {

		// ---- Setup --------------------------------------------------------

		bind: function () {
			var self = this;

			// Keep internal control changes away from BB's preview/refresh logic.
			this.el.addEventListener( 'change', function ( e ) {
				if ( e.target !== self.input ) {
					e.stopPropagation();
				}
			} );

			this.el.addEventListener( 'click', function ( e ) {
				var btn = e.target.closest( 'button' );
				if ( ! btn || ! self.el.contains( btn ) ) {
					return;
				}
				e.preventDefault();
				if ( btn.dataset.mode ) {
					self.setMode( btn.dataset.mode );
				} else if ( btn.classList.contains( 'bbis-choose-btn' ) ) {
					self.choosePhoto();
				} else if ( btn.classList.contains( 'bbis-stamp-btn' ) ) {
					self.stamp( false );
				} else if ( btn.classList.contains( 'bbis-copy-btn' ) ) {
					self.stamp( true );
				} else if ( btn.classList.contains( 'bbis-reset-btn' ) ) {
					self.shape.q = G.defaultShape().q;
					self.changed();
				}
			} );

			this.librarySel.addEventListener( 'change', function () {
				var id = parseInt( self.librarySel.value, 10 ) || 0;
				if ( id ) {
					self.loadStamp( id, true );
				} else {
					self.startNew();
				}
			} );

			this.zoomEl.addEventListener( 'input', function () {
				self.setZoom( parseFloat( self.zoomEl.value ) );
			} );
			this.sizeEl.addEventListener( 'input', function () {
				self.shape.r = clamp( parseFloat( self.sizeEl.value ) / 100, MIN_R, MAX_R );
				self.changed();
			} );

			this.titleEl.addEventListener( 'keydown', function ( e ) {
				if ( 'Enter' === e.key ) {
					e.preventDefault();
				}
			} );
			this.titleEl.addEventListener( 'input', function () {
				if ( self.stampId ) {
					self.changed( true );
				}
			} );

			this.bindPointer();
			this.bindKeys();

			if ( root.ResizeObserver ) {
				new root.ResizeObserver( function () { self.resize(); } ).observe( this.stage );
			}
		},

		bindPointer: function () {
			var self = this, last = null;

			this.canvas.addEventListener( 'pointerdown', function ( e ) {
				if ( ! self.image ) {
					return;
				}
				try {
					self.canvas.setPointerCapture( e.pointerId );
				} catch ( err ) {
					// Not an active pointer (e.g. a synthetic event); dragging still works inside the canvas.
				}
				last = { x: e.clientX, y: e.clientY };
				self.canvas.classList.add( 'is-dragging' );
			} );
			this.canvas.addEventListener( 'pointermove', function ( e ) {
				if ( ! last ) {
					return;
				}
				var dx = e.clientX - last.x, dy = e.clientY - last.y;
				last = { x: e.clientX, y: e.clientY };
				self.drag( dx, dy, e.shiftKey );
			} );
			var end = function () {
				last = null;
				self.canvas.classList.remove( 'is-dragging' );
			};
			this.canvas.addEventListener( 'pointerup', end );
			this.canvas.addEventListener( 'pointercancel', end );
		},

		bindKeys: function () {
			var self = this;
			this.canvas.addEventListener( 'keydown', function ( e ) {
				var step = e.shiftKey ? 10 : 3;
				var map = { ArrowLeft: [ -step, 0 ], ArrowRight: [ step, 0 ], ArrowUp: [ 0, -step ], ArrowDown: [ 0, step ] };
				if ( ! self.image || ! map[ e.key ] ) {
					return;
				}
				e.preventDefault();
				self.drag( map[ e.key ][ 0 ], map[ e.key ][ 1 ], e.altKey );
			} );
		},

		// ---- Interaction --------------------------------------------------

		/**
		 * Applies a drag of (dx, dy) CSS pixels in the current mode.
		 * In rotate mode, `roll` (Shift) spins the shape around the view axis.
		 */
		drag: function ( dx, dy, roll ) {
			var C = this.size || 1;

			if ( 'frame' === this.mode && this.frame ) {
				var k = this.frame.s / C;
				this.frame.x -= dx * k;
				this.frame.y -= dy * k;
				this.clampFrame();
			} else if ( 'move' === this.mode ) {
				this.shape.cx = clamp( this.shape.cx + dx / C, 0, 1 );
				this.shape.cy = clamp( this.shape.cy + dy / C, 0, 1 );
			} else {
				var rot;
				if ( roll ) {
					rot = G.quat.fromAxisAngle( [ 0, 0, 1 ], -dx * 0.01 );
				} else {
					var len = Math.sqrt( dx * dx + dy * dy );
					if ( ! len ) {
						return;
					}
					// Screen y points down, world y points up: drag right turns
					// the front face right, drag down turns it down.
					rot = G.quat.fromAxisAngle( [ dy, dx, 0 ], len * 0.01 );
				}
				this.shape.q = G.quat.normalize( G.quat.multiply( rot, this.shape.q ) );
			}
			this.changed();
		},

		setMode: function ( mode ) {
			this.mode = mode;
			Array.prototype.forEach.call( this.el.querySelectorAll( '[data-mode]' ), function ( b ) {
				var on = b.dataset.mode === mode;
				b.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
				b.setAttribute( 'data-selected', on ? '1' : '0' );
			} );
			this.stage.dataset.mode = mode;
			this.render();
		},

		/** Zoom = shortest photo side / crop side. 1 shows as much as fits. */
		zoom: function () {
			if ( ! this.image || ! this.frame ) {
				return 1;
			}
			return Math.min( this.image.width, this.image.height ) / this.frame.s;
		},

		setZoom: function ( z ) {
			if ( ! this.image || ! this.frame ) {
				return;
			}
			z = clamp( z, MIN_ZOOM, MAX_ZOOM );
			var cx = this.frame.x + this.frame.s / 2;
			var cy = this.frame.y + this.frame.s / 2;
			this.frame.s = Math.min( this.image.width, this.image.height ) / z;
			this.frame.x = cx - this.frame.s / 2;
			this.frame.y = cy - this.frame.s / 2;
			this.clampFrame();
			this.changed();
		},

		clampFrame: function () {
			var W = this.image.width, H = this.image.height, f = this.frame;
			f.s = clamp( f.s, Math.min( W, H ) / MAX_ZOOM, Math.min( W, H ) );
			f.x = clamp( f.x, 0, W - f.s );
			f.y = clamp( f.y, 0, H - f.s );
		},

		changed: function ( silent ) {
			if ( ! this.dirty ) {
				this.dirty = true;
				this.warned = false;
			}
			this.status( this.image ? t( 'unstamped' ) : '' );
			this.syncControls();
			this.syncButtons();
			if ( ! silent ) {
				this.render();
			}
		},

		syncControls: function () {
			this.zoomEl.value = this.zoom().toFixed( 2 );
			this.sizeEl.value = Math.round( this.shape.r * 100 );
			this.zoomEl.disabled = ! this.image;
			this.sizeEl.disabled = ! this.image;
		},

		syncButtons: function () {
			this.stampBtn.disabled = ! this.image;
			this.copyBtn.hidden = ! this.stampId;
			this.noticeEl.hidden = ! this.stampId;
			this.noticeEl.textContent = this.stampId ? t( 'sharedWarning' ) : '';
		},

		// ---- Photo --------------------------------------------------------

		choosePhoto: function () {
			var self = this;
			if ( ! root.wp || ! root.wp.media ) {
				this.status( t( 'editorMissing' ), true );
				return;
			}
			if ( ! this.mediaFrame ) {
				this.mediaFrame = root.wp.media( {
					title: t( 'choosePhoto' ),
					button: { text: t( 'usePhoto' ) },
					library: { type: 'image' },
					multiple: false
				} );
				this.mediaFrame.on( 'select', function () {
					var a = self.mediaFrame.state().get( 'selection' ).first().toJSON();
					var sizes = a.sizes || {};
					var src = ( sizes.large || sizes.full || a ).url;
					if ( ! self.titleEl.value ) {
						self.titleEl.value = a.title || '';
					}
					self.setImage( { id: a.id, url: src, width: a.width, height: a.height }, null );
				} );
			}
			this.mediaFrame.open();
		},

		/**
		 * @param {Object} image { id, url, width, height } (width/height of the full-size original)
		 * @param {Object|null} crop Stored crop fractions, or null to center a fresh crop.
		 * @param {boolean} fromStamp True when loading a saved stamp (not a user edit).
		 */
		setImage: function ( image, crop, fromStamp ) {
			var self = this;
			var img = new Image();
			this.status( t( 'loading' ) );
			img.onload = function () {
				image.el = img;
				self.image = image;
				var W = image.width, H = image.height;
				if ( crop ) {
					self.frame = { x: crop.x * W, y: crop.y * H, s: crop.w * W };
				} else {
					var s = Math.min( W, H );
					self.frame = { x: ( W - s ) / 2, y: ( H - s ) / 2, s: s };
				}
				self.clampFrame();
				self.stage.classList.add( 'has-image' );
				if ( fromStamp ) {
					self.dirty = false;
					self.status( '' );
					self.syncControls();
					self.syncButtons();
					self.render();
				} else {
					self.changed();
				}
			};
			img.onerror = function () {
				self.status( t( 'requestFailed' ), true );
			};
			img.src = image.url;
		},

		// ---- Library ------------------------------------------------------

		loadLibrary: function () {
			var self = this;
			post( 'bbis_list_stamps' ).then( function ( list ) {
				var sel = self.librarySel;
				sel.innerHTML = '';
				var none = document.createElement( 'option' );
				none.value = '';
				none.textContent = t( 'newStamp' );
				sel.appendChild( none );
				list.forEach( function ( s ) {
					var o = document.createElement( 'option' );
					o.value = String( s.id );
					o.textContent = s.title || ( '#' + s.id );
					sel.appendChild( o );
				} );
				sel.value = self.stampId ? String( self.stampId ) : '';
			} ).catch( function ( err ) {
				self.status( err.message, true );
			} );
		},

		loadStamp: function ( id, select ) {
			var self = this;
			this.status( t( 'loading' ) );
			post( 'bbis_get_stamp', { id: id } ).then( function ( data ) {
				var s = data.stamp;
				self.stampId = data.id;
				self.titleEl.value = data.title || '';
				self.shape = { q: s.shape.q, cx: s.shape.cx, cy: s.shape.cy, r: s.shape.r };
				self.librarySel.value = String( data.id );
				if ( select ) {
					self.setInput( data.id );
				}
				self.setImage( data.image, s.crop, true );
			} ).catch( function ( err ) {
				self.status( err.message, true );
			} );
		},

		startNew: function () {
			this.stampId = 0;
			this.titleEl.value = '';
			this.setInput( '' );
			if ( this.image ) {
				this.changed();
			} else {
				this.syncButtons();
			}
		},

		// ---- Stamp --------------------------------------------------------

		stamp: function ( asNew ) {
			var self = this;
			if ( ! this.image ) {
				this.status( t( 'needPhoto' ), true );
				return;
			}

			var W = this.image.width, H = this.image.height, f = this.frame;
			var geo = G.project( this.shape );
			var payload = {
				attachment_id: this.image.id,
				crop: { x: round( f.x / W ), y: round( f.y / H ), w: round( f.s / W ), h: round( f.s / H ) },
				shape: { q: this.shape.q.map( round ), cx: round( this.shape.cx ), cy: round( this.shape.cy ), r: round( this.shape.r ) },
				polygon: geo.hull.map( function ( p ) { return [ round( p[ 0 ] ), round( p[ 1 ] ) ]; } ),
				edges: geo.visibleEdges.map( function ( e ) { return e.map( round ); } )
			};

			this.stampBtn.disabled = true;
			this.status( t( 'stamping' ) );

			post( 'bbis_save_stamp', {
				id: asNew ? 0 : this.stampId,
				title: this.titleEl.value,
				stamp: JSON.stringify( payload )
			} ).then( function ( data ) {
				self.stampId = data.id;
				self.titleEl.value = data.title;
				self.dirty = false;
				self.setInput( data.id, true );
				self.loadLibrary();
				self.syncButtons();
				self.status( t( 'stamped' ) );
			} ).catch( function ( err ) {
				self.syncButtons();
				self.status( err.message, true );
			} );
		},

		/** Sets the module setting and lets BB refresh the preview. */
		setInput: function ( value, force ) {
			var v = value ? String( value ) : '';
			if ( this.input.value === v && ! force ) {
				return;
			}
			this.input.value = v;
			this.input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		},

		/**
		 * Called from the module helper's submit(). Returns true to block the
		 * first Save while there are unstamped changes.
		 */
		blockSave: function () {
			if ( this.dirty && this.image && ! this.warned ) {
				this.warned = true;
				this.status( t( 'unsavedWarning' ), true );
				return true;
			}
			return false;
		},

		status: function ( msg, isError ) {
			this.statusEl.textContent = msg || '';
			// BB styles `.fl-builder-settings .error` with its own error colour.
			this.statusEl.classList.toggle( 'error', !! isError );
		},

		// ---- Drawing ------------------------------------------------------

		resize: function () {
			var size = Math.floor( this.stage.clientWidth );
			if ( ! size || size === this.size ) {
				return;
			}
			var dpr = root.devicePixelRatio || 1;
			this.size = size;
			this.canvas.width = Math.round( size * dpr );
			this.canvas.height = Math.round( size * dpr );
			this.render();
		},

		render: function () {
			var ctx = this.ctx, C = this.size, dpr = root.devicePixelRatio || 1;
			if ( ! C ) {
				return;
			}
			ctx.setTransform( dpr, 0, 0, dpr, 0, 0 );
			ctx.clearRect( 0, 0, C, C );

			if ( ! this.image ) {
				return;
			}

			var img = this.image.el, f = this.frame;
			var kx = img.naturalWidth / this.image.width;
			var ky = img.naturalHeight / this.image.height;
			ctx.drawImage( img, f.x * kx, f.y * ky, f.s * kx, f.s * ky, 0, 0, C, C );

			var geo = G.project( this.shape );
			var px = function ( p ) { return [ p[ 0 ] * C, p[ 1 ] * C ]; };

			// Dim everything outside the outline.
			ctx.beginPath();
			ctx.rect( 0, 0, C, C );
			geo.hull.forEach( function ( p, i ) {
				var q = px( p );
				if ( i ) { ctx.lineTo( q[ 0 ], q[ 1 ] ); } else { ctx.moveTo( q[ 0 ], q[ 1 ] ); }
			} );
			ctx.closePath();
			ctx.fillStyle = 'frame' === this.mode ? 'rgba(0,0,0,0.35)' : 'rgba(0,0,0,0.6)';
			ctx.fill( 'evenodd' );

			var line = function ( segs, style, width, dash ) {
				ctx.beginPath();
				segs.forEach( function ( s ) {
					ctx.moveTo( s[ 0 ] * C, s[ 1 ] * C );
					ctx.lineTo( s[ 2 ] * C, s[ 3 ] * C );
				} );
				ctx.setLineDash( dash || [] );
				ctx.strokeStyle = style;
				ctx.lineWidth = width;
				ctx.lineCap = 'round';
				ctx.stroke();
			};

			line( geo.hiddenEdges, 'rgba(255,255,255,0.3)', 1, [ 4, 4 ] );
			line( geo.visibleEdges, 'rgba(255,255,255,0.95)', 1.5 );
			ctx.setLineDash( [] );
		}
	};

	root.BBISEditor = Editor;
}( window ) );
