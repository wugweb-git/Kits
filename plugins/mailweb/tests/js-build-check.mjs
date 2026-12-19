// Each built screen must take React and the WordPress packages from WordPress, not carry its own copy.
import { readdirSync, readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
const dir = fileURLToPath( new URL( '../build/', import.meta.url ) );
let fails = 0;
const t = ( ok, label ) => { console.log( ( ok ? 'ok   ' : 'FAIL ' ) + label ); if ( ! ok ) fails++; };
const names = readdirSync( dir ).filter( ( f ) => f.endsWith( '.asset.php' ) ).map( ( f ) => f.replace( '.asset.php', '' ) );
t( names.length > 0, 'there is a built screen' );
for ( const n of names ) {
	const asset = readFileSync( dir + n + '.asset.php', 'utf8' );
	for ( const dep of [ 'react', 'react-dom', 'react-jsx-runtime' ] ) {
		t( asset.includes( `'${ dep }'` ), `${ n }: depends on WordPress's ${ dep }` );
	}
	const js = readFileSync( dir + n + '.js', 'utf8' );
	t( ! /react\.transitional\.element|react\.element|__SECRET_INTERNALS|react\.production/.test( js ), `${ n }: the bundle carries no copy of React` );
}
process.exit( fails ? 1 : 0 );
