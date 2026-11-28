// Checks the Insights chart width rule (src/chart-layout.js). Usage: node plugins/rankweb/tests/chart-layout.test.js
const fs = require( 'fs' );
const path = require( 'path' );

const src = fs.readFileSync( path.join( __dirname, '../src/chart-layout.js' ), 'utf8' ).replace( /export /g, '' );
const { chartWidthRem, SLOT_REM } = new Function( src + '; return { chartWidthRem, SLOT_REM };' )();

let pass = 0, fail = 0;
const check = ( ok, name ) => { ok ? pass++ : fail++; console.log( ( ok ? '  ok  ' : 'FAIL  ' ) + name ); };

check( chartWidthRem( 1 ) === SLOT_REM, 'one point gets one slot' );
check( chartWidthRem( 2 ) === 2 * SLOT_REM, 'two points get two slots, not the whole card' );
check( chartWidthRem( 3 ) === 3 * SLOT_REM, 'three points get three slots' );
check( chartWidthRem( 30 ) === 30 * SLOT_REM, 'many points scale up (the card width caps it in CSS)' );
check( chartWidthRem( 0 ) === SLOT_REM && chartWidthRem( -4 ) === SLOT_REM, 'zero or negative counts give one slot' );
check( chartWidthRem( undefined ) === SLOT_REM && chartWidthRem( NaN ) === SLOT_REM, 'a missing count gives one slot' );
check( chartWidthRem( 2.9 ) === 2 * SLOT_REM, 'a fractional count is floored' );
// A bar is 70% of its slot in MiniChart: its width does not depend on how many points there are.
const bar = ( n ) => ( chartWidthRem( n ) / Math.max( 1, n ) ) * 0.7;
check( bar( 1 ) === bar( 2 ) && bar( 2 ) === bar( 3 ), 'bar width is the same for 1, 2 and 3 points' );

console.log( `${ pass } passed, ${ fail } failed` );
process.exit( fail ? 1 : 0 );
