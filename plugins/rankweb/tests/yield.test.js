// Runs assets/public/rankweb-yield.js against a stubbed window and checks that tracker calls made during a click wait for
// the next frame, calls outside a click run at once, and nothing waits once the page is hidden.
// In the stub the page's globals are read through window (in a browser they are the same object).
// Usage: node plugins/rankweb/tests/yield.test.js
const fs = require( 'fs' );
const path = require( 'path' );
const vm = require( 'vm' );
const assert = require( 'assert' );

function makeWindow() {
	const listeners = {};
	const timers = [];
	const frames = [];
	const doc = { visibilityState: 'visible', addEventListener( t, f ) { ( listeners[ 'doc:' + t ] = listeners[ 'doc:' + t ] || [] ).push( f ); } };
	const w = {
		document: doc,
		console,
		addEventListener( t, f ) { ( listeners[ t ] = listeners[ t ] || [] ).push( f ); },
		requestAnimationFrame( f ) { frames.push( f ); },
	};
	w.window = w;
	const ctx = {
		window: w,
		document: doc,
		setTimeout( f ) { timers.push( f ); },
		Object,
		Array,
	};
	ctx.fire = ( t ) => ( listeners[ t ] || [] ).forEach( ( f ) => f() );
	ctx.fireDoc = ( t ) => ( listeners[ 'doc:' + t ] || [] ).forEach( ( f ) => f() );
	ctx.runTimers = () => { while ( timers.length ) timers.shift()(); };
	ctx.runFrames = () => { while ( frames.length ) frames.shift()(); };
	vm.createContext( ctx );
	vm.runInContext( fs.readFileSync( path.join( __dirname, '../assets/public/rankweb-yield.js' ), 'utf8' ), ctx );
	return ctx;
}

let ok = 0;
function check( name, fn ) {
	fn();
	ok++;
	console.log( 'ok   ' + name );
}

check( 'a push outside a click runs at once', () => {
	const c = makeWindow();
	vm.runInContext( 'window.dataLayer = window.dataLayer || []; window.dataLayer.push({event:"page_view"});', c );
	assert.strictEqual( c.window.dataLayer.length, 1 );
} );

check( 'a push during a click waits for the next frame, then runs in order', () => {
	const c = makeWindow();
	vm.runInContext( 'window.dataLayer = [];', c );
	c.fire( 'click' ); // busy until the timers run
	vm.runInContext( 'window.dataLayer.push({event:"a"}); window.dataLayer.push({event:"b"});', c );
	assert.strictEqual( c.window.dataLayer.length, 0, 'nothing ran during the click' );
	c.runTimers(); // the click is over; the flush waits for a frame
	assert.strictEqual( c.window.dataLayer.length, 0 );
	c.runFrames();
	c.runTimers();
	assert.deepStrictEqual( Array.from( c.window.dataLayer, ( e ) => e.event ), [ 'a', 'b' ] );
} );

check( 'a push the tracker installs later still waits', () => {
	const c = makeWindow();
	vm.runInContext( 'window.dataLayer = []; var seen = []; window.dataLayer.push = function (e) { seen.push(e.event); };', c );
	c.fire( 'pointerdown' );
	vm.runInContext( 'window.dataLayer.push({event:"gtm.click"});', c );
	assert.deepStrictEqual( Array.from( vm.runInContext( 'seen', c ) ), [] );
	c.runTimers();
	c.runFrames();
	c.runTimers();
	assert.deepStrictEqual( Array.from( vm.runInContext( 'seen', c ) ), [ 'gtm.click' ] );
} );

check( 'fbq (through its callMethod) and ttq.track wait too; fbq stays the same function', () => {
	const c = makeWindow();
	// fbq as the pixel shapes it: the function hands calls to callMethod, which fbevents.js puts on it (tests/yield-fbq.test.js has the full base code).
	vm.runInContext( 'var calls = []; var stub = function () { stub.callMethod.apply(stub, arguments); }; window.fbq = stub; window.fbq.version = "2.0"; window.fbq.callMethod = function () { calls.push("fbq"); }; window.ttq = { track: function () { calls.push("ttq"); } };', c );
	assert.strictEqual( vm.runInContext( 'window.fbq === stub && window.fbq.version', c ), '2.0' );
	c.fire( 'keydown' );
	vm.runInContext( 'window.fbq("track","Lead"); window.ttq.track("Click");', c );
	assert.strictEqual( vm.runInContext( 'calls.length', c ), 0 );
	c.runTimers();
	c.runFrames();
	c.runTimers();
	assert.deepStrictEqual( Array.from( vm.runInContext( 'calls', c ) ), [ 'fbq', 'ttq' ] );
} );

check( 'leaving or hiding the page runs what waits', () => {
	const c = makeWindow();
	vm.runInContext( 'window.uetq = [];', c );
	c.fire( 'click' );
	vm.runInContext( 'window.uetq.push("event","purchase");', c );
	assert.strictEqual( c.window.uetq.length, 0 );
	c.fire( 'pagehide' );
	assert.strictEqual( c.window.uetq.length, 2 );
	c.fire( 'click' );
	vm.runInContext( 'window.uetq.push("x");', c );
	c.document.visibilityState = 'hidden';
	c.fireDoc( 'visibilitychange' );
	assert.strictEqual( c.window.uetq.length, 3 );
} );

console.log( ok + ' yield checks passed' );
