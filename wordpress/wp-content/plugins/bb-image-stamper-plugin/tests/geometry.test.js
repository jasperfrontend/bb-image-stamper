/* Run from the plugin folder: node --test tests/*.test.js */
'use strict';

const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const G = require( '../assets/js/bbis-geometry.js' );

const close = ( a, b, eps = 1e-9 ) => Math.abs( a - b ) < eps;

test( 'solid has 20 vertices on the unit sphere, 12 pentagons, 30 edges', () => {
	assert.equal( G.VERTICES.length, 20 );
	G.VERTICES.forEach( ( v ) => assert.ok( close( Math.hypot( ...v ), 1 ) ) );
	assert.equal( G.FACES.length, 12 );
	G.FACES.forEach( ( f ) => assert.equal( f.vertices.length, 5 ) );
	assert.equal( G.EDGES.length, 30 );
	G.EDGES.forEach( ( e ) => assert.equal( e.faces.length, 2 ) );
} );

test( 'every edge has the same length and every vertex has degree 3', () => {
	const len = ( e ) => Math.hypot( ...G.VERTICES[ e.a ].map( ( c, i ) => c - G.VERTICES[ e.b ][ i ] ) );
	const first = len( G.EDGES[ 0 ] );
	G.EDGES.forEach( ( e ) => assert.ok( close( len( e ), first ) ) );
	const degree = new Array( 20 ).fill( 0 );
	G.EDGES.forEach( ( e ) => { degree[ e.a ]++; degree[ e.b ]++; } );
	assert.deepEqual( degree, new Array( 20 ).fill( 3 ) );
} );

test( 'face windings are consecutive edges of a regular pentagon', () => {
	G.FACES.forEach( ( f ) => {
		f.vertices.forEach( ( a, i ) => {
			const b = f.vertices[ ( i + 1 ) % 5 ];
			const key = G.EDGES.find( ( e ) => e.a === Math.min( a, b ) && e.b === Math.max( a, b ) );
			assert.ok( key, `face edge ${ a }-${ b } missing from edge list` );
		} );
	} );
} );

test( 'quaternion rotation keeps length and matches a 90° turn about y', () => {
	const q = G.quat.fromAxisAngle( [ 0, 1, 0 ], Math.PI / 2 );
	const r = G.quat.rotate( q, [ 0, 0, 1 ] );
	assert.ok( close( r[ 0 ], 1 ) && close( r[ 1 ], 0 ) && close( r[ 2 ], 0 ) );
} );

test( 'hull is convex, bounded, and its corners are exactly the silhouette-edge endpoints', () => {
	const sizes = new Set();
	for ( let i = 0; i < 200; i++ ) {
		const axis = [ Math.sin( i ), Math.cos( i * 1.7 ), Math.sin( i * 0.3 + 1 ) ];
		const shape = { q: G.quat.fromAxisAngle( axis, i * 0.37 ), cx: 0.5, cy: 0.5, r: 0.4 };
		const { hull, visibleEdges, hiddenEdges } = G.project( shape );

		assert.equal( visibleEdges.length + hiddenEdges.length, 30 );
		sizes.add( hull.length );

		// Silhouette edges: exactly one adjacent face visible. Their endpoints must be the hull corners.
		const q = G.quat.normalize( shape.q );
		const cam = [ 0, 0, G.CAMERA_DISTANCE ];
		const vis = G.FACES.map( ( f ) => {
			const n = G.quat.rotate( q, f.normal );
			const c = G.quat.rotate( q, f.center );
			return n[ 0 ] * ( cam[ 0 ] - c[ 0 ] ) + n[ 1 ] * ( cam[ 1 ] - c[ 1 ] ) + n[ 2 ] * ( cam[ 2 ] - c[ 2 ] ) > 0;
		} );
		const { points } = G.project( shape );
		const silhouette = new Set();
		G.EDGES.forEach( ( e ) => {
			if ( vis[ e.faces[ 0 ] ] !== vis[ e.faces[ 1 ] ] ) { silhouette.add( e.a ); silhouette.add( e.b ); }
		} );
		const key = ( p ) => p[ 0 ].toFixed( 9 ) + ',' + p[ 1 ].toFixed( 9 );
		const hullKeys = new Set( hull.map( key ) );
		const silKeys = new Set( [ ...silhouette ].map( ( i ) => key( points[ i ] ) ) );
		assert.deepEqual( hullKeys, silKeys, `hull/silhouette mismatch at i=${ i }` );

		// Perspective can push points slightly past r; the camera bound is r * D / (D - 1).
		const bound = 0.4 * G.CAMERA_DISTANCE / ( G.CAMERA_DISTANCE - 1 ) + 1e-9;
		hull.forEach( ( p ) => assert.ok( Math.hypot( p[ 0 ] - 0.5, p[ 1 ] - 0.5 ) <= bound ) );

		// Convex: all cross products share one sign.
		let sign = 0;
		hull.forEach( ( a, k ) => {
			const b = hull[ ( k + 1 ) % hull.length ];
			const c = hull[ ( k + 2 ) % hull.length ];
			const z = ( b[ 0 ] - a[ 0 ] ) * ( c[ 1 ] - b[ 1 ] ) - ( b[ 1 ] - a[ 1 ] ) * ( c[ 0 ] - b[ 0 ] );
			if ( Math.abs( z ) > 1e-12 ) {
				if ( ! sign ) { sign = Math.sign( z ); }
				assert.equal( Math.sign( z ), sign );
			}
		} );
	}
	// Sanity: a dodecahedron outline has 6..12 corners depending on the view.
	[ ...sizes ].forEach( ( n ) => assert.ok( n >= 6 && n <= 12, `hull size ${ n }` ) );
} );

test( 'visible faces: 4 to 6 pentagons with unit normals, inside the outline', () => {
	const inHull = ( p, hull ) => {
		// The hull's winding is fixed, so an inside point is on the same side of every edge.
		const sides = hull.map( ( a, k ) => {
			const b = hull[ ( k + 1 ) % hull.length ];
			return ( b[ 0 ] - a[ 0 ] ) * ( p[ 1 ] - a[ 1 ] ) - ( b[ 1 ] - a[ 1 ] ) * ( p[ 0 ] - a[ 0 ] );
		} );
		return sides.every( ( s ) => s >= -1e-9 ) || sides.every( ( s ) => s <= 1e-9 );
	};
	// Seeded, so a failure can be repeated.
	let seed = 12345;
	const random = () => {
		seed = ( seed * 16807 ) % 2147483647;
		return seed / 2147483647;
	};
	for ( let i = 0; i < 200; i++ ) {
		const q = G.quat.normalize( [ random() - 0.5, random() - 0.5, random() - 0.5, random() - 0.5 ] );
		const { visibleFaces, hull } = G.project( { q, cx: 0.5, cy: 0.5, r: 0.47 } );
		assert.ok( visibleFaces.length >= 4 && visibleFaces.length <= 6, `${ visibleFaces.length } faces at i=${ i }` );
		visibleFaces.forEach( ( f ) => {
			assert.equal( f.p.length, 5 );
			assert.equal( f.n.length, 3 );
			assert.ok( close( Math.hypot( ...f.n ), 1 ) );
			f.p.forEach( ( p ) => assert.ok( inHull( p, hull ), `corner outside the outline at i=${ i }` ) );
		} );
	}
} );

test( 'face-on view: 6 visible faces (20 edges) and a 10-corner outline', () => {
	// Rotate so face 0's normal points at the camera (+z).
	const n = G.FACES[ 0 ].normal;
	const axis = [ n[ 1 ], -n[ 0 ], 0 ]; // n × z
	const angle = Math.acos( n[ 2 ] );
	const q = Math.hypot( ...axis ) < 1e-9 ? G.quat.identity() : G.quat.fromAxisAngle( axis, angle );
	const { visibleEdges, hull } = G.project( { q, cx: 0.5, cy: 0.5, r: 0.4 } );
	// Front face + its 5 neighbours are visible: 5 + 5 + 10 = 20 edges.
	assert.equal( visibleEdges.length, 20 );
	assert.equal( hull.length, 10 );
} );
