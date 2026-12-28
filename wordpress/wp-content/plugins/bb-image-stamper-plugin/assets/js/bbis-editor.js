/**
 * Layer editor for the Stack module's layer form.
 *
 * Runs in Beaver Builder's top-level window (where settings forms live since
 * BB 2.9). Vanilla JS. It edits what is inside a shape layer's cutout:
 *
 *   - Frame photo: which square of the photo the layer shows (photo fills);
 *   - Rotate / Move shape: the pose of a 3D solid (solid shapes).
 *
 * The layer's fill, photo and shape are ordinary fields of the same form; the
 * editor reads them and follows their changes. Its result is written straight
 * into the field's hidden input as JSON, so the layer always stores its own
 * result and there is nothing separate to save.
 *
 * Internal controls have no `name`, so BB never serializes them. Their
 * `change` events are stopped at the editor root, so only the hidden input
 * triggers BB's preview refresh.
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
		body.append( 'bbis_nonce', CFG.nonce );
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

	/** A colour from a Beaver Builder colour field, usable on a canvas. */
	function cssColor( v ) {
		v = String( v || '' ).trim();
		return /^[0-9a-f]{3,8}$/i.test( v ) ? '#' + v : v;
	}

	/** Shown when there is no fill colour, or none that a canvas can use. */
	var NEUTRAL = '#a8c5c0';

	/**
	 * The window with the layout. Beaver Builder's global colours are CSS
	 * variables that only exist there, not in the window with the settings.
	 */
	function layoutWindow() {
		var ui = root.FLBuilder && root.FLBuilder.UIIFrame;
		try {
			return ( ui && ui.getIFrameWindow && ui.getIFrameWindow() ) || root;
		} catch ( e ) {
			return root;
		}
	}

	/**
	 * Any CSS colour, variables included, as [ r, g, b, a ]. Null when it is
	 * empty, not a colour, or a variable that does not exist.
	 */
	function resolveColor( color ) {
		var win = layoutWindow(), doc = win.document;
		if ( ! color || ! doc || ! doc.body ) {
			return null;
		}
		var probe = doc.createElement( 'span' );
		probe.style.backgroundColor = color;
		if ( ! probe.style.backgroundColor ) {
			return null;
		}
		probe.style.display = 'none';
		doc.body.appendChild( probe );
		var m = /^rgba?\(([^)]+)\)$/.exec( win.getComputedStyle( probe ).backgroundColor );
		doc.body.removeChild( probe );
		var c = m ? m[ 1 ].split( /[\s,\/]+/ ).map( Number ) : [];
		// A variable that does not exist computes to transparent.
		return c.length < 3 || 0 === c[ 3 ] ? null : [ c[ 0 ], c[ 1 ], c[ 2 ], c.length > 3 ? c[ 3 ] : 1 ];
	}

	/** Same regular polygon as BBIS_Layers::polygon() in PHP. */
	function regularPolygon( sides ) {
		var pts = [];
		sides = clamp( parseInt( sides, 10 ) || 5, 3, 12 );
		for ( var k = 0; k < sides; k++ ) {
			var a = ( -90 + k * 360 / sides ) * Math.PI / 180;
			pts.push( [ 0.5 + 0.5 * Math.cos( a ), 0.5 + 0.5 * Math.sin( a ) ] );
		}
		return pts;
	}

	/** Pose of a solid that has not been edited: matches BBIS_Layers::DEFAULT_SOLID. */
	function defaultShape() {
		var s = G.defaultShape();
		s.cx = 0.5;
		s.cy = 0.5;
		s.r = 0.47;
		return s;
	}

	var MIN_ZOOM = 1;
	var MAX_ZOOM = 10;
	var MIN_R = 0.05;
	var MAX_R = 0.7;
	var COMMIT_DELAY = 350;

	/**
	 * @param {HTMLElement} el The .bbis-editor element rendered by the field template.
	 */
	function Editor( el ) {
		var stored = {};
		var input = el.querySelector( '.bbis-stamp-data' );
		// After a save, Beaver Builder hands the value back with extra
		// backslashes, see BBIS_Stamps::decode() in PHP. Without this the
		// editor would start from the default pose and overwrite the real one.
		if ( -1 !== input.value.indexOf( '\\' ) ) {
			input.value = input.value.replace( /\\/g, '' );
		}
		try {
			stored = JSON.parse( input.value || '{}' ) || {};
		} catch ( e ) {
			stored = {};
		}

		this.el = el;
		this.form = el.closest( 'form' ) || document;
		this.q = function ( sel ) { return el.querySelector( sel ); };

		this.input = input;
		this.stage = this.q( '.bbis-stage' );
		this.canvas = this.q( '.bbis-canvas' );
		this.ctx = this.canvas.getContext( '2d' );
		this.statusEl = this.q( '.bbis-status' );
		this.zoomEl = this.q( '[data-bbis="zoom"]' );
		this.sizeEl = this.q( '[data-bbis="size"]' );

		this.mode = 'frame';
		this.image = null; // { id, url, width, height, el }
		this.frame = null; // square crop in full-image pixels: { x, y, s }
		this.storedCrop = stored.crop || null;
		this.storedPhoto = 0;
		this.shape = stored.shape && stored.shape.q ? {
			q: stored.shape.q, cx: stored.shape.cx, cy: stored.shape.cy, r: stored.shape.r
		} : defaultShape();
		this.hasFaces = !! ( stored.faces && stored.faces.length );
		this.colors = {};
		this.size = 0;
		this.timer = null;

		this.readLayer();
		this.storedPhoto = this.layer.photo;
		this.bind();
		this.resize();
		this.applyLayer();
	}

	Editor.prototype = {

		// ---- Layer fields -------------------------------------------------

		field: function ( name ) {
			var f = this.form.querySelector( '[name="' + name + '"]' );
			return f ? f.value : '';
		},

		/**
		 * The value of a colour field. A global colour is stored beside the
		 * field instead of in it (see BBIS_Colors in PHP), and Beaver Builder
		 * shows it with a swatch, which has its current colour.
		 */
		colorField: function ( name ) {
			var connection = this.form.querySelector( '[name="connections[][' + name + ']"]' );
			if ( connection && connection.value ) {
				var field = connection.closest( '.fl-field' );
				var swatch = field && field.querySelector( '.fl-field-connection-label .swatch' );
				return swatch ? swatch.style.backgroundColor : '';
			}
			return cssColor( this.field( name ) );
		},

		readLayer: function () {
			this.layer = {
				fill: this.field( 'bbis_fill' ) || 'color',
				color: this.colorField( 'bbis_fill_color' ),
				photo: parseInt( this.field( 'bbis_photo' ), 10 ) || 0,
				shape: this.field( 'bbis_shape' ) || 'polygon',
				sides: this.field( 'bbis_sides' ),
				light: this.field( 'bbis_light' ),
				lightShadow: this.colorField( 'bbis_light_shadow' ),
				lightColor: this.colorField( 'bbis_light_color' ),
				lightAngle: this.field( 'bbis_light_angle' )
			};
		},

		isPhoto: function () {
			return 'photo' === this.layer.fill;
		},

		isSolid: function () {
			return 'solid' === this.layer.shape;
		},

		isLit: function () {
			return this.isSolid() && ! this.isPhoto() && 'yes' === this.layer.light;
		},

		/** Follows the layer's fill, photo, shape and light. */
		applyLayer: function () {
			var self = this;
			var photo = this.isPhoto() ? this.layer.photo : 0;

			this.colors = {
				fill: resolveColor( this.layer.color ),
				shadow: resolveColor( this.layer.lightShadow ),
				light: resolveColor( this.layer.lightColor )
			};

			if ( photo && ( ! this.image || this.image.id !== photo ) ) {
				// The stored crop belongs to the photo the layer was saved with.
				var crop = photo === this.storedPhoto ? this.storedCrop : null;
				this.status( t( 'loading' ) );
				post( 'bbis_editor_image', { bbis_id: photo } ).then( function ( image ) {
					self.setImage( image, crop );
				} ).catch( function ( err ) {
					self.status( err.message, true );
				} );
			} else if ( ! photo ) {
				this.image = null;
				this.frame = null;
			}

			var modes = { frame: this.isPhoto(), rotate: this.isSolid(), move: this.isSolid() };
			Array.prototype.forEach.call( this.el.querySelectorAll( 'button[data-bbis-mode]' ), function ( b ) {
				b.hidden = ! modes[ b.dataset.bbisMode ];
			} );
			this.q( '.bbis-modes' ).hidden = 1 >= Object.keys( modes ).filter( function ( m ) { return modes[ m ]; } ).length;
			Array.prototype.forEach.call( this.el.querySelectorAll( '[data-bbis-for]' ), function ( n ) {
				n.hidden = 'photo' === n.dataset.bbisFor ? ! self.isPhoto() : ! self.isSolid();
			} );
			if ( ! modes[ this.mode ] ) {
				this.setMode( this.isSolid() ? 'rotate' : 'frame' );
			}

			this.stage.classList.toggle( 'is-empty', this.isPhoto() && ! photo );
			this.syncControls();
			this.render();

			// Layers from 0.2.10 and older have no stored faces, and without
			// them the page shows no light.
			if ( this.isLit() && ! this.hasFaces ) {
				this.commit();
			}
		},

		// ---- Setup --------------------------------------------------------

		bind: function () {
			var self = this;

			// Keep internal control changes away from BB's preview/refresh logic.
			this.el.addEventListener( 'change', function ( e ) {
				if ( e.target !== self.input ) {
					e.stopPropagation();
				}
			} );

			// Follow the layer's own fields. BB updates some of them (photo,
			// colour) with jQuery, which does not fire native events, so poll
			// cheaply as well.
			var watch = function () {
				var before = JSON.stringify( self.layer );
				self.readLayer();
				if ( before !== JSON.stringify( self.layer ) ) {
					self.applyLayer();
				}
			};
			this.form.addEventListener( 'change', watch );
			this.form.addEventListener( 'input', watch );
			this.poll = root.setInterval( function () {
				if ( ! self.el.isConnected ) {
					root.clearInterval( self.poll );
					return;
				}
				watch();
			}, 400 );

			this.el.addEventListener( 'click', function ( e ) {
				var btn = e.target.closest( 'button' );
				if ( ! btn || ! self.el.contains( btn ) ) {
					return;
				}
				e.preventDefault();
				if ( btn.dataset.bbisMode ) {
					self.setMode( btn.dataset.bbisMode );
				} else if ( btn.classList.contains( 'bbis-reset-btn' ) ) {
					self.shape.q = defaultShape().q;
					self.changed( true );
				}
			} );

			this.zoomEl.addEventListener( 'input', function () {
				self.setZoom( parseFloat( self.zoomEl.value ) );
			} );
			this.sizeEl.addEventListener( 'input', function () {
				self.shape.r = clamp( parseFloat( self.sizeEl.value ) / 100, MIN_R, MAX_R );
				self.changed();
			} );

			this.bindPointer();
			this.bindKeys();

			if ( root.ResizeObserver ) {
				new root.ResizeObserver( function () { self.resize(); } ).observe( this.stage );
			}
		},

		canDrag: function () {
			return 'frame' === this.mode ? !! this.image : this.isSolid();
		},

		bindPointer: function () {
			var self = this, last = null;

			this.canvas.addEventListener( 'pointerdown', function ( e ) {
				if ( ! self.canDrag() ) {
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
				if ( last ) {
					self.commit();
				}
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
				if ( ! self.canDrag() || ! map[ e.key ] ) {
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

			if ( 'frame' === this.mode ) {
				if ( ! this.frame ) {
					return;
				}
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
			Array.prototype.forEach.call( this.el.querySelectorAll( 'button[data-bbis-mode]' ), function ( b ) {
				var on = b.dataset.bbisMode === mode;
				b.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
				b.setAttribute( 'data-selected', on ? '1' : '0' );
			} );
			this.stage.dataset.bbisMode = mode;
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

		/** Redraws now and writes the result a moment later (or now). */
		changed: function ( now ) {
			var self = this;
			this.syncControls();
			this.render();
			root.clearTimeout( this.timer );
			if ( now ) {
				this.commit();
			} else {
				this.timer = root.setTimeout( function () { self.commit(); }, COMMIT_DELAY );
			}
		},

		syncControls: function () {
			this.zoomEl.value = this.zoom().toFixed( 2 );
			this.sizeEl.value = Math.round( this.shape.r * 100 );
			this.zoomEl.disabled = ! this.image;
		},

		// ---- Photo --------------------------------------------------------

		/**
		 * @param {Object} image { id, url, width, height } (width/height of the full-size original)
		 * @param {Object|null} crop Stored crop fractions, or null to center a fresh crop.
		 */
		setImage: function ( image, crop ) {
			var self = this;
			var img = new Image();
			img.onload = function () {
				if ( ! self.isPhoto() || self.layer.photo !== image.id ) {
					return; // The photo changed again while this one loaded.
				}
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
				self.status( '' );
				self.syncControls();
				self.render();
				if ( ! crop ) {
					self.commit();
				}
			};
			img.onerror = function () {
				self.status( t( 'requestFailed' ), true );
			};
			img.src = image.url;
		},

		// ---- Result -------------------------------------------------------

		/** Writes the editor's result into the layer setting. */
		commit: function () {
			root.clearTimeout( this.timer );
			var data = {
				shape: { q: this.shape.q.map( round ), cx: round( this.shape.cx ), cy: round( this.shape.cy ), r: round( this.shape.r ) }
			};
			if ( this.image && this.frame ) {
				var W = this.image.width, H = this.image.height, f = this.frame;
				data.crop = { x: round( f.x / W ), y: round( f.y / H ), w: round( f.s / W ), h: round( f.s / H ) };
				this.storedCrop = data.crop;
				this.storedPhoto = this.image.id;
			} else if ( this.storedCrop ) {
				data.crop = this.storedCrop;
			}
			if ( this.isSolid() ) {
				var geo = G.project( this.shape );
				data.polygon = geo.hull.map( function ( p ) { return [ round( p[ 0 ] ), round( p[ 1 ] ) ]; } );
				data.edges = geo.visibleEdges.map( function ( e ) { return e.map( round ); } );
				data.faces = geo.visibleFaces.map( function ( f ) {
					return { p: f.p.map( function ( p ) { return p.map( round ); } ), n: f.n.map( round ) };
				} );
			}
			this.hasFaces = !! data.faces;

			var value = JSON.stringify( data );
			if ( this.input.value !== value ) {
				this.input.value = value;
				this.input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			}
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

		outline: function () {
			if ( this.isSolid() ) {
				return G.project( this.shape ).hull;
			}
			return 'polygon' === this.layer.shape ? regularPolygon( this.layer.sides ) : null;
		},

		render: function () {
			var ctx = this.ctx, C = this.size, dpr = root.devicePixelRatio || 1;
			if ( ! C ) {
				return;
			}
			ctx.setTransform( dpr, 0, 0, dpr, 0, 0 );
			ctx.clearRect( 0, 0, C, C );

			var outline = this.outline();
			var path = function ( points ) {
				ctx.beginPath();
				points.forEach( function ( p, i ) {
					if ( i ) { ctx.lineTo( p[ 0 ] * C, p[ 1 ] * C ); } else { ctx.moveTo( p[ 0 ] * C, p[ 1 ] * C ); }
				} );
				ctx.closePath();
			};

			if ( this.isPhoto() ) {
				if ( ! this.image ) {
					return;
				}
				var img = this.image.el, f = this.frame;
				var kx = img.naturalWidth / this.image.width;
				var ky = img.naturalHeight / this.image.height;
				ctx.drawImage( img, f.x * kx, f.y * ky, f.s * kx, f.s * ky, 0, 0, C, C );

				if ( outline ) {
					// Dim everything outside the outline.
					ctx.beginPath();
					ctx.rect( 0, 0, C, C );
					outline.forEach( function ( p, i ) {
						if ( i ) { ctx.lineTo( p[ 0 ] * C, p[ 1 ] * C ); } else { ctx.moveTo( p[ 0 ] * C, p[ 1 ] * C ); }
					} );
					ctx.closePath();
					ctx.fillStyle = 'frame' === this.mode ? 'rgba(0,0,0,0.35)' : 'rgba(0,0,0,0.6)';
					ctx.fill( 'evenodd' );
				}
			} else if ( outline ) {
				path( outline );
				ctx.fillStyle = this.colors.fill ? 'rgba(' + this.colors.fill.join( ',' ) + ')' : NEUTRAL;
				ctx.fill();
			}

			if ( ! this.isSolid() ) {
				return;
			}

			var geo = G.project( this.shape );

			// The canvas does not show the layer's rotation, so unlike the page
			// it needs no correction of the angle. Without a usable fill colour
			// the shape stays flat.
			if ( this.isLit() && this.colors.fill ) {
				var rgb = function ( c ) { return c ? c.slice( 0, 3 ) : null; };
				var angle = parseFloat( this.layer.lightAngle );
				var shades = G.shades(
					geo.visibleFaces,
					rgb( this.colors.shadow ),
					rgb( this.colors.fill ),
					rgb( this.colors.light ),
					isNaN( angle ) ? 135 : clamp( angle, -360, 360 )
				);
				geo.visibleFaces.forEach( function ( face, i ) {
					path( face.p );
					ctx.fillStyle = ctx.strokeStyle = 'rgb(' + shades[ i ].join( ',' ) + ')';
					ctx.lineWidth = 1;
					ctx.lineJoin = 'round';
					ctx.fill();
					ctx.stroke();
				} );
			}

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
