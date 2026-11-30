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
		for ( var k in fn ) { // fbq keeps its queue and version on the function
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
	watch( 'fbq', wrap );
	watch( '_fbq', wrap );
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
