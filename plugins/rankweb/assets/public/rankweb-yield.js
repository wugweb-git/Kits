/**
 * RankWeb: trackers wait for the page to answer (Settings → Page speed → "Let trackers wait until the page has responded").
 *
 * When a visitor clicks, taps or types, tags pushed to Google Tag Manager or Google Analytics (dataLayer), Microsoft
 * Advertising (uetq), Meta (fbq) and TikTok (ttq) wait until the browser has drawn the page's answer, then run in the
 * order they came. Calls made outside a click, tap or key press (the page view, for example) run at once. Anything
 * still waiting runs at once when the page is hidden or left, so a click that opens another page is still counted.
 * Printed first in the head, before any tracker, for signed-out visitors only.
 */
( function ( w, d ) {
	'use strict';
	if ( w.rankwebYield ) {
		return;
	}
	var queue = [];
	var busy = false; // inside a click, tap or key press
	var planned = false;

	function flush() {
		planned = false;
		var jobs = queue;
		queue = [];
		for ( var i = 0; i < jobs.length; i++ ) {
			try {
				jobs[ i ]();
			} catch ( e ) {
				if ( w.console ) {
					w.console.error( e );
				}
			}
		}
	}

	function plan() {
		if ( planned ) {
			return;
		}
		planned = true;
		// The next frame is drawn, then a task: the visitor sees the answer before the tags run.
		( w.requestAnimationFrame || function ( f ) { return setTimeout( f, 16 ); } )( function () {
			setTimeout( flush, 0 );
		} );
	}

	function wrap( fn ) {
		if ( typeof fn !== 'function' || fn.rankwebYield ) {
			return fn;
		}
		var wrapped = function () {
			var self = this;
			var args = arguments;
			if ( ! busy ) {
				return fn.apply( self, args );
			}
			queue.push( function () {
				fn.apply( self, args );
			} );
			plan();
			return true;
		};
		wrapped.rankwebYield = true;
		for ( var k in fn ) { // keep any fields the tracker set on the function
			if ( Object.prototype.hasOwnProperty.call( fn, k ) ) {
				try {
					wrapped[ k ] = fn[ k ];
				} catch ( e ) {}
			}
		}
		return wrapped;
	}

	// A list the tracker reads (dataLayer, uetq): its push waits, also after the tracker puts its own push in place.
	function hookList( list ) {
		if ( ! list || typeof list !== 'object' || list.rankwebYield ) {
			return list;
		}
		var current = wrap( list.push );
		try {
			Object.defineProperty( list, 'push', {
				configurable: true,
				enumerable: false,
				get: function () {
					return current;
				},
				set: function ( f ) {
					current = wrap( f );
				},
			} );
			Object.defineProperty( list, 'rankwebYield', { value: true } );
		} catch ( e ) {}
		return list;
	}

	// An object with methods (ttq): track and page wait.
	function hookMethods( obj ) {
		if ( ! obj || typeof obj !== 'object' || obj.rankwebYield ) {
			return obj;
		}
		[ 'track', 'page' ].forEach( function ( m ) {
			if ( typeof obj[ m ] === 'function' ) {
				obj[ m ] = wrap( obj[ m ] );
			}
		} );
		try {
			Object.defineProperty( obj, 'rankwebYield', { value: true } );
		} catch ( e ) {}
		return obj;
	}

	// Meta (fbq): the pixel's own function stays in place. Its base code makes window.fbq a stub, then sets queue, loaded,
	// version and push on that stub (not on window.fbq) and points window._fbq at it; fbevents.js reads those fields and
	// puts its own callMethod on it. A wrapper in place of fbq has none of the fields and is a second object, so the
	// events stay in the stub's queue. So fbq and _fbq are left as they are, and only callMethod waits, also after
	// fbevents.js puts it in place (as push does for dataLayer). Calls made before fbevents.js loads only go into
	// fbq.queue, which fbevents.js runs when it loads.
	function hookPixel( fn ) {
		if ( typeof fn !== 'function' || fn.rankwebYield ) {
			return fn;
		}
		var current = wrap( fn.callMethod );
		try {
			Object.defineProperty( fn, 'callMethod', {
				configurable: true,
				enumerable: true,
				get: function () {
					return current;
				},
				set: function ( f ) {
					current = wrap( f );
				},
			} );
			Object.defineProperty( fn, 'rankwebYield', { value: true } );
		} catch ( e ) {}
		return fn;
	}

	function watch( name, hook ) {
		var value = hook( w[ name ] );
		try {
			Object.defineProperty( w, name, {
				configurable: true,
				enumerable: true,
				get: function () {
					return value;
				},
				set: function ( v ) {
					value = hook( v );
				},
			} );
		} catch ( e ) {}
	}

	watch( 'dataLayer', hookList );
	watch( 'uetq', hookList );
	watch( 'fbq', hookPixel ); // _fbq is the same function as fbq: not watched, so it stays that function
	watch( 'ttq', hookMethods );

	function start() {
		busy = true;
		setTimeout( function () { // after every handler of this event has run
			busy = false;
		}, 0 );
	}
	[ 'pointerdown', 'pointerup', 'mousedown', 'mouseup', 'click', 'touchstart', 'touchend', 'keydown', 'keyup', 'input', 'change', 'submit' ].forEach( function ( t ) {
		w.addEventListener( t, start, { capture: true, passive: true } );
	} );

	// Leaving or hiding the page: nothing is left waiting.
	w.addEventListener( 'pagehide', flush, { capture: true } );
	d.addEventListener( 'visibilitychange', function () {
		if ( d.visibilityState === 'hidden' ) {
			flush();
		}
	}, { capture: true } );

	w.rankwebYield = { flush: flush, pending: function () { return queue.length; } };
}( window, document ) );
