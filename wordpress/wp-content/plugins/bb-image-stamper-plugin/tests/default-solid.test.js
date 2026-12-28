'use strict';

// BBIS_Layers::DEFAULT_SOLID (PHP) is a dodecahedron outline precomputed with
// the geometry module, so solid layers render before the editor has been used.
// This checks the stored numbers still match what the geometry produces.

const test = require( 'node:test' );
const assert = require( 'node:assert' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const G = require( '../assets/js/bbis-geometry.js' );

const source = fs.readFileSync( path.join( __dirname, '..', 'includes', 'class-bbis-layers.php' ), 'utf8' );
const block = source.slice( source.indexOf( 'const DEFAULT_SOLID' ), source.indexOf( 'const HEADING_TAGS' ) );

function section( name, next ) {
	const start = block.indexOf( "'" + name + "'" );
	const end = next ? block.indexOf( "'" + next + "'", start ) : block.length;
	return block.slice( start, end );
}

function tuples( text ) {
	return [ ...text.matchAll( /array\(\s*([-0-9.,\s]+?)\s*\)/g ) ]
		.map( ( m ) => m[ 1 ].split( ',' ).map( Number ) );
}

function number( text, key ) {
	return Number( new RegExp( "'" + key + "'\\s*=>\\s*([-0-9.]+)" ).exec( text )[ 1 ] );
}

test( 'DEFAULT_SOLID matches the geometry for its stored pose', () => {
	const shapeText = section( 'shape', 'polygon' );
	const shape = {
		q: tuples( shapeText )[ 0 ],
		cx: number( shapeText, 'cx' ),
		cy: number( shapeText, 'cy' ),
		r: number( shapeText, 'r' ),
	};
	const polygon = tuples( section( 'polygon', 'edges' ) );
	const edges = tuples( section( 'edges', 'faces' ) );
	const faces = tuples( section( 'faces' ) );
	const projected = G.project( shape );

	assert.strictEqual( polygon.length, projected.hull.length, 'outline corner count' );
	projected.hull.forEach( ( p, i ) => {
		assert.ok( Math.abs( p[ 0 ] - polygon[ i ][ 0 ] ) < 1e-3 && Math.abs( p[ 1 ] - polygon[ i ][ 1 ] ) < 1e-3, 'outline point ' + i );
	} );

	assert.strictEqual( edges.length, projected.visibleEdges.length, 'visible edge count' );
	projected.visibleEdges.forEach( ( e, i ) => {
		e.forEach( ( v, j ) => assert.ok( Math.abs( v - edges[ i ][ j ] ) < 1e-3, 'edge ' + i ) );
	} );

	// Every face is five corners followed by its normal.
	assert.strictEqual( faces.length, projected.visibleFaces.length * 6, 'visible face count' );
	projected.visibleFaces.forEach( ( f, i ) => {
		f.p.concat( [ f.n ] ).forEach( ( t, j ) => {
			const stored = faces[ i * 6 + j ];
			assert.strictEqual( stored.length, t.length, 'face ' + i );
			t.forEach( ( v, k ) => assert.ok( Math.abs( v - stored[ k ] ) < 1e-3, 'face ' + i ) );
		} );
	} );

	// It must fit the square, so a solid layer at 100% stays inside its box.
	polygon.forEach( ( p ) => assert.ok( p[ 0 ] >= 0 && p[ 0 ] <= 1 && p[ 1 ] >= 0 && p[ 1 ] <= 1 ) );
} );
