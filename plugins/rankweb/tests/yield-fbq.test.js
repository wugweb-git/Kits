// Runs assets/public/rankweb-yield.js with the Meta pixel's base code and a later fbevents.js-style takeover, in a small
// fake window, and checks that PageView and Lead reach the pixel, with consent given and withheld.
// The base code below is Meta's snippet as sites print it (the script tag it adds is a stub here). The fake fbevents.js
// does what the real one does with the stub: it reads window.fbq, puts its own callMethod on it, then runs fbq.queue
// (with no queue on window.fbq it has nothing to run, and later calls stay in the stub's own queue: the old bug).
// Usage: node plugins/rankweb/tests/yield-fbq.test.js
const fs = require( 'fs' );
const path = require( 'path' );
const vm = require( 'vm' );
const assert = require( 'assert' );

const YIELD = fs.readFileSync( path.join( __dirname, '../assets/public/rankweb-yield.js' ), 'utf8' );

const BASE_CODE =
	"!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?" +
	"n.callMethod.apply(n,arguments):n.queue.push(arguments)};" +
	"if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';" +
	"n.queue=[];t=b.createElement(e);t.async=!0;" +
	"t.src=v;s=b.getElementsByTagName(e)[0];" +
	"s.parentNode.insertBefore(t,s)}(window, document,'script'," +
	"'https://connect.facebook.net/en_US/fbevents.js');";

// What fbevents.js does on load, cut down: take the stub, install callMethod, run the queue. Consent: after
// fbq('consent','revoke') events are held, and fbq('consent','grant') sends what was held, in order.
const FBEVENTS =
	'(function (f) {' +
	'  var fbq = f.fbq;' +
	'  if (!fbq) { return; }' +
	'  fbq.version = "2.9.999";' +
	'  var revoked = false, held = [];' +
	'  fbq.callMethod = function () {' +
	'    var a = Array.prototype.slice.call(arguments);' +
	'    handled.push(a.join(":"));' +
	'    if (a[0] === "consent") { revoked = a[1] === "revoke"; if (!revoked) { held.forEach(function (x) { sent.push(x); }); held = []; } return; }' +
	'    if (a[0] === "track") { (revoked ? held : sent).push(a[1]); }' +
	'  };' +
	'  var q = fbq.queue || []; fbq.queue = [];' +
	'  for (var i = 0; i < q.length; i++) { fbq.callMethod.apply(fbq, q[i]); }' +
	'})(window);';

function makeWindow() {
	const listeners = {};
	const timers = [];
	const frames = [];
	const doc = {
		visibilityState: 'visible',
		addEventListener( t, f ) { ( listeners[ 'doc:' + t ] = listeners[ 'doc:' + t ] || [] ).push( f ); },
		createElement() { return {}; },
		getElementsByTagName() { return [ { parentNode: { insertBefore() {} } } ]; },
	};
	const w = {
		document: doc,
		console,
		addEventListener( t, f ) { ( listeners[ t ] = listeners[ t ] || [] ).push( f ); },
		requestAnimationFrame( f ) { frames.push( f ); },
	};
	w.window = w;
	const ctx = { window: w, document: doc, setTimeout( f ) { timers.push( f ); }, Object, Array, Error, handled: [], sent: [] };
	ctx.fire = ( t ) => ( listeners[ t ] || [] ).forEach( ( f ) => f() );
	ctx.runTimers = () => { while ( timers.length ) timers.shift()(); };
	ctx.runFrames = () => { while ( frames.length ) frames.shift()(); };
	ctx.nextFrame = () => { ctx.runTimers(); ctx.runFrames(); ctx.runTimers(); };
	ctx.run = ( code ) => vm.runInContext( code, ctx );
	ctx.sentList = () => Array.from( ctx.sent );
	vm.createContext( ctx );
	ctx.run( YIELD );
	return ctx;
}

let ok = 0;
let failed = 0;
function check( name, fn ) {
	try {
		fn();
		ok++;
		console.log( 'ok   ' + name );
	} catch ( e ) {
		failed++;
		console.log( 'FAIL ' + name + '\n     ' + ( e && e.message ? e.message.split( '\n' )[ 0 ] : e ) );
	}
}

check( 'the base code keeps its own fbq: _fbq is the same object, its fields are on it', () => {
	const c = makeWindow();
	c.run( BASE_CODE );
	assert.strictEqual( c.run( 'window._fbq === window.fbq' ), true, 'window._fbq === window.fbq' );
	assert.strictEqual( c.run( 'window.fbq.loaded' ), true );
	assert.strictEqual( c.run( 'window.fbq.version' ), '2.0' );
	assert.strictEqual( c.run( 'window.fbq.push === window.fbq' ), true );
	assert.strictEqual( c.run( 'Array.isArray(window.fbq.queue)' ), true );
} );

check( 'PageView before fbevents.js loads is queued, then sent when it loads; Lead after it is sent at once', () => {
	const c = makeWindow();
	c.run( BASE_CODE + 'window.fbq("init","123"); window.fbq("track","PageView");' );
	assert.strictEqual( c.run( 'window.fbq.queue.length' ), 2, 'init and PageView wait in fbq.queue' );
	c.run( FBEVENTS );
	assert.deepStrictEqual( c.sentList(), [ 'PageView' ] );
	c.run( 'window.fbq("track","Lead");' );
	assert.deepStrictEqual( c.sentList(), [ 'PageView', 'Lead' ] );
	assert.strictEqual( c.run( 'window.fbq.queue.length' ), 0, 'nothing left in the queue' );
} );

check( 'Lead during a click waits for the next frame, then is sent (as dataLayer does)', () => {
	const c = makeWindow();
	c.run( BASE_CODE + 'window.fbq("init","123"); window.fbq("track","PageView");' );
	c.run( FBEVENTS );
	c.fire( 'click' );
	c.run( 'window.fbq("track","Lead");' );
	assert.deepStrictEqual( c.sentList(), [ 'PageView' ], 'Lead waits during the click' );
	assert.strictEqual( c.run( 'window.rankwebYield.pending()' ), 1 );
	c.nextFrame();
	assert.deepStrictEqual( c.sentList(), [ 'PageView', 'Lead' ] );
} );

check( 'Lead during a click before fbevents.js loads goes to fbq.queue and is sent when it loads', () => {
	const c = makeWindow();
	c.run( BASE_CODE + 'window.fbq("init","123"); window.fbq("track","PageView");' );
	c.fire( 'click' );
	c.run( 'window.fbq("track","Lead");' );
	c.nextFrame();
	c.run( FBEVENTS );
	assert.deepStrictEqual( c.sentList(), [ 'PageView', 'Lead' ] );
} );

check( 'consent withheld: events are held by the pixel, a click still waits a frame, grant sends PageView then Lead', () => {
	const c = makeWindow();
	c.run( BASE_CODE + 'window.fbq("consent","revoke"); window.fbq("init","123"); window.fbq("track","PageView");' );
	c.run( FBEVENTS );
	assert.deepStrictEqual( c.sentList(), [], 'nothing sent while consent is withheld' );
	c.fire( 'click' );
	c.run( 'window.fbq("track","Lead");' );
	assert.strictEqual( c.run( 'handled.indexOf("track:Lead")' ), -1, 'Lead waits during the click' );
	c.nextFrame();
	assert.notStrictEqual( c.run( 'handled.indexOf("track:Lead")' ), -1, 'Lead reached the pixel after the frame' );
	assert.deepStrictEqual( c.sentList(), [], 'still held: consent withheld' );
	c.fire( 'click' );
	c.run( 'window.fbq("consent","grant");' );
	c.nextFrame();
	assert.deepStrictEqual( c.sentList(), [ 'PageView', 'Lead' ] );
} );

check( 'leaving the page sends a Lead made during the click', () => {
	const c = makeWindow();
	c.run( BASE_CODE + 'window.fbq("init","123"); window.fbq("track","PageView");' );
	c.run( FBEVENTS );
	c.fire( 'click' );
	c.run( 'window.fbq("track","Lead");' );
	c.fire( 'pagehide' );
	assert.deepStrictEqual( c.sentList(), [ 'PageView', 'Lead' ] );
} );

console.log( ok + ' fbq yield checks passed, ' + failed + ' failed' );
if ( failed ) {
	process.exit( 1 );
}
