'use strict';

// The light on a dodecahedron is worked out twice: in PHP for the page and in
// bbis-geometry.js for the editor's canvas. This checks the JavaScript against
// known values, and that both sides use the same numbers.

const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const G = require( '../assets/js/bbis-geometry.js' );

const rgb = ( hex ) => [ 1, 3, 5 ].map( ( i ) => parseInt( hex.slice( i, i + 2 ), 16 ) );
const hex = ( c ) => '#' + c.map( ( v ) => v.toString( 16 ).padStart( 2, '0' ) ).join( '' );

const { visibleFaces } = G.project( Object.assign( G.defaultShape(), { r: 0.47 } ) );
const SHADOW = rgb( '#7f2036' );
const MIDDLE = rgb( '#b5334a' );
const LIGHT = rgb( '#f2b48c' );

test( 'default pose: known places and colours for two light directions', () => {
	const known = {
		135: {
			places: [ 0.8382, 0, 1, 0.5354, 0.4355 ],
			colors: [ '#de8a77', '#7f2036', '#f2b48c', '#b93c4f', '#ae3147' ],
		},
		225: {
			places: [ 0.9901, 0.4482, 0.5233, 0.8727, 0.1884 ],
			colors: [ '#f1b18b', '#af3148', '#b8394d', '#e2937b', '#93273e' ],
		},
	};
	Object.keys( known ).forEach( ( angle ) => {
		const vector = G.lightVector( Number( angle ) );
		visibleFaces.forEach( ( f, i ) => {
			assert.ok( Math.abs( G.facePlace( f.n, vector ) - known[ angle ].places[ i ] ) < 1e-4, `angle ${ angle }, face ${ i }` );
		} );
		assert.deepEqual( G.shades( visibleFaces, SHADOW, MIDDLE, LIGHT, Number( angle ) ).map( hex ), known[ angle ].colors );
	} );
} );

test( 'without a shadow or light colour the middle colour gets darker and lighter', () => {
	const sum = ( c ) => c[ 0 ] + c[ 1 ] + c[ 2 ];
	const shades = G.shades( visibleFaces, null, MIDDLE, null, 135 );
	assert.ok( sum( shades[ 1 ] ) < sum( MIDDLE ) );
	assert.ok( sum( shades[ 2 ] ) > sum( MIDDLE ) );
} );

test( 'PHP uses the same numbers', () => {
	const source = fs.readFileSync( path.join( __dirname, '..', 'includes', 'class-bbis-layers.php' ), 'utf8' );
	Object.keys( G.LIGHT ).forEach( ( name ) => {
		const match = new RegExp( 'const ' + name + '\\s*=\\s*([-0-9.]+);' ).exec( source );
		assert.ok( match, name + ' is missing in PHP' );
		assert.equal( Number( match[ 1 ] ), G.LIGHT[ name ], name );
	} );
} );
