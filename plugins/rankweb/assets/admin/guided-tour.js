/**
 * RankWeb's first-visit tour (Driver.js, bundled in assets/admin/vendor/driverjs). Runs only on RankWeb admin screens, once per
 * screen, and never on the front end. A finished or closed tour is remembered in this browser (localStorage) so it does not return.
 */
( function () {
	'use strict';
	var cfg = window.rankwebTour || {};
	var driverFn = window.driver && window.driver.js && window.driver.js.driver;
	if ( ! driverFn || ! cfg.steps || ! cfg.scope ) {
		return;
	}
	var key = 'rankweb_tour_' + cfg.scope;
	try {
		if ( window.localStorage.getItem( key ) ) {
			return;
		}
	} catch ( e ) {
		return;
	}
	// Keep only the steps whose element is on this screen; a step with no element is shown as a centred note.
	var steps = cfg.steps.filter( function ( s ) {
		return ! s.element || document.querySelector( s.element );
	} );
	if ( ! steps.length ) {
		return;
	}
	var remember = function () {
		try {
			window.localStorage.setItem( key, '1' );
		} catch ( e ) {}
	};
	var tour = driverFn( {
		showProgress: true,
		smoothScroll: true,
		showButtons: [ 'next', 'previous', 'close' ],
		nextBtnText: cfg.nextText,
		prevBtnText: cfg.prevText,
		doneBtnText: cfg.doneText,
		progressText: cfg.progressText,
		steps: steps.map( function ( s, i ) {
			var last = i === steps.length - 1;
			return {
				element: s.element,
				popover: {
					title: s.title,
					description: s.text,
					side: s.side || 'bottom',
					onNextClick: last ? function () { remember(); tour.destroy(); } : undefined,
				},
			};
		} ),
		onDestroyed: remember,
	} );
	window.setTimeout( function () {
		tour.drive();
	}, 300 );
} )();
