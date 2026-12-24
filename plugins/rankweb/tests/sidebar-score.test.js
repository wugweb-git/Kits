// Runs assets/admin/editor-sidebar.js against a stubbed `wp` and checks the score breakdown it builds from the server's
// result. Usage: node plugins/rankweb/tests/sidebar-score.test.js
const fs = require( 'fs' );
const path = require( 'path' );
const vm = require( 'vm' );

const source = fs.readFileSync( path.join( __dirname, '../assets/admin/editor-sidebar.js' ), 'utf8' );
const wp = {
	plugins: { registerPlugin() {} },
	editPost: { PluginSidebar: {}, PluginSidebarMoreMenuItem: {} },
	components: { TextControl: {}, TextareaControl: {}, ToggleControl: {}, SelectControl: {}, Button: {} },
	data: { useSelect() {}, useDispatch() {} },
	element: { useState() {}, useEffect() {}, useRef() {}, createElement() {}, Fragment: {} },
	i18n: {
		__: ( s ) => s,
		sprintf: ( f, ...a ) => { let i = 0; return f.replace( /%d|%s/g, () => String( a[ i++ ] ) ); },
	},
};
const ctx = { wp, window: { wp, rankwebEditorData: { siteUrl: 'https://example.org' }, location: { origin: 'https://example.org', hostname: 'example.org' } }, URL, console };
vm.createContext( ctx );
vm.runInContext( source, ctx );
const breakdown = wp.rankweb.breakdown;

let pass = 0, fail = 0;
const check = ( ok, name ) => { ok ? pass++ : fail++; console.log( ( ok ? '  ok  ' : 'FAIL  ' ) + name ); };

check( typeof breakdown === 'function', 'the breakdown builder is exposed' );
check( breakdown( null, {} ).length === 0, 'no result gives no rows' );

const labels = { parts: { C1: 'Content and on-page', C2: 'Technical and indexing', C6: 'AI-made content' }, checks: { title: 'Title', length: 'Length', cwv: 'Core Web Vitals' } };
const model = {
	cohorts: { C1: { score: 72.4 }, C2: { score: null }, C3: { score: null } },
	checks: { C1: { title: 100, length: 'missing', readability: 'na' }, C2: { cwv: 30 } },
	governance: { score: 88 },
};
const rows = breakdown( model, labels );
check( rows.map( ( r ) => r.key ).join( ',' ) === 'C1,C2,C6', 'parts with a score or checks are listed in order; an empty part (C3) is left out' );
check( rows[ 0 ].name === 'Content and on-page' && rows[ 0 ].score === 72, 'a part has its name and its rounded score' );
check( rows[ 1 ].score === null && rows[ 1 ].checks.length === 1, 'a part with checks but no score still lists its checks' );
const c1 = rows[ 0 ].checks;
check( c1[ 0 ].name === 'Title' && c1[ 0 ].state === 'good' && c1[ 0 ].value === 100, 'a check gets its name, value and band' );
check( c1[ 1 ].state === 'missing' && c1[ 1 ].value === null, 'a check with no data reads as missing' );
check( c1[ 2 ].state === 'na' && c1[ 2 ].name === 'readability', 'a check that does not apply reads as na; an unnamed check keeps its key' );
check( rows[ 1 ].checks[ 0 ].state === 'bad', 'a check under 50 is bad' );
check( rows[ 2 ].score === 88, 'Governance (C6) shows its own figure' );

// The old client-side score (a 600-word rule, a base of 10) is gone: the server's six parts are the only score.
check( ! /calculateSeoScore|600\+? words/.test( source ), 'the old client-side score rules are gone' );
// Under Rank Math, the fields only RankWeb's own head prints are not offered.
check(
	( /printsHead \? el\(/.test( source ) || /printsHead \? \[/.test( source ) ) &&
	source.includes( 'const schemaTab = printsHead ?' ) &&
	source.includes( '_rankweb_schema_type' ) &&
	source.includes( 'printsHead ? el(' ) &&
	source.includes( '_rankweb_noindex' ) &&
	source.includes( '_rankweb_og_image' ) &&
	source.includes( '_rankweb_canonical' ),
	'robots, canonical, schema and share fields sit behind printsHead'
);
check( /\?fresh=0/.test( source ), 'the sidebar reads the stored score; saving works it out once' );
check( ! /help: __\(/.test( source ), 'help text sits in a "?" tip, not under the field' );

console.log( `\n${ pass } passed, ${ fail } failed` );
process.exit( fail ? 1 : 0 );
