/**
 * Dodecahedron geometry for BB Image Stamper.
 *
 * Coordinates: the shape lives in a unit square (0..1 on both axes, y down),
 * which maps to the stamp's square crop. A shape is
 *   { q: [w, x, y, z] rotation quaternion, cx, cy: center, r: circumradius }
 * all in unit-square units.
 *
 * Works in the browser (window.BBISGeometry) and in Node (module.exports).
 */
( function ( root, factory ) {
	if ( typeof module === 'object' && module.exports ) {
		module.exports = factory();
	} else {
		root.BBISGeometry = factory();
	}
}( typeof self !== 'undefined' ? self : this, function () {
	'use strict';

	var PHI = ( 1 + Math.sqrt( 5 ) ) / 2;
	var INV = 1 / PHI;

	/** Camera distance in circumradii. Larger = flatter (closer to orthographic). */
	var CAMERA_DISTANCE = 6;

	function dot( a, b ) { return a[ 0 ] * b[ 0 ] + a[ 1 ] * b[ 1 ] + a[ 2 ] * b[ 2 ]; }
	function sub( a, b ) { return [ a[ 0 ] - b[ 0 ], a[ 1 ] - b[ 1 ], a[ 2 ] - b[ 2 ] ]; }
	function cross( a, b ) {
		return [ a[ 1 ] * b[ 2 ] - a[ 2 ] * b[ 1 ], a[ 2 ] * b[ 0 ] - a[ 0 ] * b[ 2 ], a[ 0 ] * b[ 1 ] - a[ 1 ] * b[ 0 ] ];
	}
	function scale( a, s ) { return [ a[ 0 ] * s, a[ 1 ] * s, a[ 2 ] * s ]; }
	function norm( a ) { var l = Math.sqrt( dot( a, a ) ) || 1; return scale( a, 1 / l ); }

	// ---- Solid -------------------------------------------------------------

	/** 20 vertices, scaled to circumradius 1. */
	var VERTICES = ( function () {
		var v = [], s = [ -1, 1 ], i, j, k, r = Math.sqrt( 3 );
		for ( i = 0; i < 2; i++ ) {
			for ( j = 0; j < 2; j++ ) {
				for ( k = 0; k < 2; k++ ) {
					v.push( [ s[ i ], s[ j ], s[ k ] ] );
				}
				v.push( [ 0, s[ i ] * INV, s[ j ] * PHI ] );
				v.push( [ s[ i ] * INV, s[ j ] * PHI, 0 ] );
				v.push( [ s[ i ] * PHI, 0, s[ j ] * INV ] );
			}
		}
		return v.map( function ( p ) { return scale( p, 1 / r ); } );
	}() );

	/** 12 pentagonal faces: vertex indices in winding order, plus outward normal. */
	var FACES = ( function () {
		var normals = [], s = [ -1, 1 ], i, j;
		for ( i = 0; i < 2; i++ ) {
			for ( j = 0; j < 2; j++ ) {
				normals.push( norm( [ 0, s[ i ] * PHI, s[ j ] ] ) );
				normals.push( norm( [ s[ i ], 0, s[ j ] * PHI ] ) );
				normals.push( norm( [ s[ i ] * PHI, s[ j ], 0 ] ) );
			}
		}
		return normals.map( function ( n ) {
			var dots = VERTICES.map( function ( v ) { return dot( v, n ); } );
			var max = Math.max.apply( null, dots );
			var idx = [];
			dots.forEach( function ( d, i ) { if ( d > max - 1e-9 ) { idx.push( i ); } } );

			var c = [ 0, 0, 0 ];
			idx.forEach( function ( i ) { c = [ c[ 0 ] + VERTICES[ i ][ 0 ], c[ 1 ] + VERTICES[ i ][ 1 ], c[ 2 ] + VERTICES[ i ][ 2 ] ]; } );
			c = scale( c, 1 / idx.length );
			var u = norm( sub( VERTICES[ idx[ 0 ] ], c ) );
			var w = cross( n, u );
			idx.sort( function ( a, b ) {
				var pa = sub( VERTICES[ a ], c ), pb = sub( VERTICES[ b ], c );
				return Math.atan2( dot( pa, w ), dot( pa, u ) ) - Math.atan2( dot( pb, w ), dot( pb, u ) );
			} );
			return { vertices: idx, normal: n, center: c };
		} );
	}() );

	/** 30 edges, each with the two faces that share it. */
	var EDGES = ( function () {
		var map = {}, list = [];
		FACES.forEach( function ( face, f ) {
			var vs = face.vertices;
			vs.forEach( function ( a, i ) {
				var b = vs[ ( i + 1 ) % vs.length ];
				var key = Math.min( a, b ) + '-' + Math.max( a, b );
				if ( ! map[ key ] ) {
					map[ key ] = { a: Math.min( a, b ), b: Math.max( a, b ), faces: [] };
					list.push( map[ key ] );
				}
				map[ key ].faces.push( f );
			} );
		} );
		return list;
	}() );

	// ---- Quaternions -------------------------------------------------------

	var quat = {
		identity: function () { return [ 1, 0, 0, 0 ]; },
		fromAxisAngle: function ( axis, angle ) {
			var a = norm( axis ), h = angle / 2, s = Math.sin( h );
			return [ Math.cos( h ), a[ 0 ] * s, a[ 1 ] * s, a[ 2 ] * s ];
		},
		multiply: function ( p, q ) {
			return [
				p[ 0 ] * q[ 0 ] - p[ 1 ] * q[ 1 ] - p[ 2 ] * q[ 2 ] - p[ 3 ] * q[ 3 ],
				p[ 0 ] * q[ 1 ] + p[ 1 ] * q[ 0 ] + p[ 2 ] * q[ 3 ] - p[ 3 ] * q[ 2 ],
				p[ 0 ] * q[ 2 ] - p[ 1 ] * q[ 3 ] + p[ 2 ] * q[ 0 ] + p[ 3 ] * q[ 1 ],
				p[ 0 ] * q[ 3 ] + p[ 1 ] * q[ 2 ] - p[ 2 ] * q[ 1 ] + p[ 3 ] * q[ 0 ]
			];
		},
		normalize: function ( q ) {
			var l = Math.sqrt( q[ 0 ] * q[ 0 ] + q[ 1 ] * q[ 1 ] + q[ 2 ] * q[ 2 ] + q[ 3 ] * q[ 3 ] ) || 1;
			return [ q[ 0 ] / l, q[ 1 ] / l, q[ 2 ] / l, q[ 3 ] / l ];
		},
		rotate: function ( q, v ) {
			// v' = v + 2w(u×v) + 2u×(u×v), with u = (x, y, z)
			var u = [ q[ 1 ], q[ 2 ], q[ 3 ] ];
			var t = scale( cross( u, v ), 2 );
			var r = cross( u, t );
			return [ v[ 0 ] + q[ 0 ] * t[ 0 ] + r[ 0 ], v[ 1 ] + q[ 0 ] * t[ 1 ] + r[ 1 ], v[ 2 ] + q[ 0 ] * t[ 2 ] + r[ 2 ] ];
		}
	};

	// ---- Projection --------------------------------------------------------

	/**
	 * Andrew's monotone chain. Returns the convex hull in order, no repeats.
	 */
	function convexHull( points ) {
		var pts = points.slice().sort( function ( a, b ) { return a[ 0 ] - b[ 0 ] || a[ 1 ] - b[ 1 ]; } );
		if ( pts.length < 3 ) { return pts; }
		function turn( o, a, b ) { return ( a[ 0 ] - o[ 0 ] ) * ( b[ 1 ] - o[ 1 ] ) - ( a[ 1 ] - o[ 1 ] ) * ( b[ 0 ] - o[ 0 ] ); }
		var lower = [], upper = [], i;
		for ( i = 0; i < pts.length; i++ ) {
			while ( lower.length >= 2 && turn( lower[ lower.length - 2 ], lower[ lower.length - 1 ], pts[ i ] ) <= 1e-12 ) { lower.pop(); }
			lower.push( pts[ i ] );
		}
		for ( i = pts.length - 1; i >= 0; i-- ) {
			while ( upper.length >= 2 && turn( upper[ upper.length - 2 ], upper[ upper.length - 1 ], pts[ i ] ) <= 1e-12 ) { upper.pop(); }
			upper.push( pts[ i ] );
		}
		upper.pop();
		lower.pop();
		return lower.concat( upper );
	}

	/**
	 * Projects a shape into the unit square.
	 *
	 * Each visible face has its five projected corners `p` in winding order (y
	 * down, like all projected points) and its rotated outward normal `n`,
	 * which stays in 3D space, where y points up.
	 *
	 * @return {{points: number[][], hull: number[][], visibleEdges: number[][], hiddenEdges: number[][], visibleFaces: {p: number[][], n: number[]}[]}}
	 */
	function project( shape ) {
		var q = quat.normalize( shape.q || quat.identity() );
		var cam = [ 0, 0, CAMERA_DISTANCE ];

		var rotated = VERTICES.map( function ( v ) { return quat.rotate( q, v ); } );
		var points = rotated.map( function ( p ) {
			var f = CAMERA_DISTANCE / ( CAMERA_DISTANCE - p[ 2 ] );
			return [ shape.cx + shape.r * p[ 0 ] * f, shape.cy - shape.r * p[ 1 ] * f ];
		} );

		var visibleFaces = [];
		var faceVisible = FACES.map( function ( face ) {
			var n = quat.rotate( q, face.normal );
			var c = quat.rotate( q, face.center );
			var visible = dot( n, sub( cam, c ) ) > 1e-9;
			if ( visible ) {
				visibleFaces.push( { p: face.vertices.map( function ( i ) { return points[ i ]; } ), n: n } );
			}
			return visible;
		} );

		var visibleEdges = [], hiddenEdges = [];
		EDGES.forEach( function ( e ) {
			var seg = [ points[ e.a ][ 0 ], points[ e.a ][ 1 ], points[ e.b ][ 0 ], points[ e.b ][ 1 ] ];
			( faceVisible[ e.faces[ 0 ] ] || faceVisible[ e.faces[ 1 ] ] ? visibleEdges : hiddenEdges ).push( seg );
		} );

		return {
			points: points,
			hull: convexHull( points ),
			visibleEdges: visibleEdges,
			hiddenEdges: hiddenEdges,
			visibleFaces: visibleFaces
		};
	}

	// ---- Light -------------------------------------------------------------

	/** The same rule and numbers as BBIS_Layers::shades() in PHP, see there. */
	var LIGHT_HEIGHT = 0.48;
	var SHADE_MIN = -0.62;
	var SHADE_MAX = 0.88;
	var AUTO_SHADOW = 0.4;
	var AUTO_LIGHT = 0.5;

	/** Unit vector pointing at the light. Degrees run counter-clockwise from the right. */
	function lightVector( angle ) {
		var a = angle * Math.PI / 180;
		var flat = Math.sqrt( 1 - LIGHT_HEIGHT * LIGHT_HEIGHT );
		return [ Math.cos( a ) * flat, Math.sin( a ) * flat, LIGHT_HEIGHT ];
	}

	/** Where a face sits between full shadow (0) and full light (1). */
	function facePlace( normal, light ) {
		return Math.max( 0, Math.min( 1, ( dot( normal, light ) - SHADE_MIN ) / ( SHADE_MAX - SHADE_MIN ) ) );
	}

	/** Mixes two [ r, g, b ] colours, t is the share of b. Rounded, like the hex colours PHP makes. */
	function mixColors( a, b, t ) {
		return a.map( function ( v, i ) { return Math.round( v * ( 1 - t ) + b[ i ] * t ); } );
	}

	/**
	 * One colour per face, on a scale from shadow through middle to light.
	 *
	 * @param {{n: number[]}[]} faces  Visible faces from project().
	 * @param {number[]|null}   shadow [ r, g, b ], or null for a darker middle colour.
	 * @param {number[]}        middle [ r, g, b ].
	 * @param {number[]|null}   light  [ r, g, b ], or null for a lighter middle colour.
	 * @param {number}          angle  Direction of the light in degrees.
	 * @return {number[][]} [ r, g, b ] per face.
	 */
	function shades( faces, shadow, middle, light, angle ) {
		var vector = lightVector( angle );
		shadow = shadow || mixColors( middle, [ 0, 0, 0 ], AUTO_SHADOW );
		light = light || mixColors( middle, [ 255, 255, 255 ], AUTO_LIGHT );
		return faces.map( function ( f ) {
			var place = facePlace( f.n, vector );
			return place < 0.5 ? mixColors( shadow, middle, place * 2 ) : mixColors( middle, light, place * 2 - 1 );
		} );
	}

	/** A pleasant starting pose: tilted so it clearly reads as a 3D solid. */
	function defaultShape() {
		var q = quat.multiply( quat.fromAxisAngle( [ 1, 0, 0 ], 0.42 ), quat.fromAxisAngle( [ 0, 1, 0 ], -0.55 ) );
		return { q: q, cx: 0.5, cy: 0.5, r: 0.42 };
	}

	return {
		VERTICES: VERTICES,
		FACES: FACES,
		EDGES: EDGES,
		CAMERA_DISTANCE: CAMERA_DISTANCE,
		quat: quat,
		convexHull: convexHull,
		project: project,
		LIGHT: { LIGHT_HEIGHT: LIGHT_HEIGHT, SHADE_MIN: SHADE_MIN, SHADE_MAX: SHADE_MAX, AUTO_SHADOW: AUTO_SHADOW, AUTO_LIGHT: AUTO_LIGHT },
		lightVector: lightVector,
		facePlace: facePlace,
		shades: shades,
		defaultShape: defaultShape
	};
} ) );
