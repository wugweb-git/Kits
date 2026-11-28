/* RankWeb FAQ: the question button opens and closes its answer. Without this script every answer stays open. */
( function () {
	'use strict';
	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest ? e.target.closest( '.rankweb-faq-btn' ) : null;
		if ( ! btn ) {
			return;
		}
		var panel = document.getElementById( btn.getAttribute( 'aria-controls' ) );
		if ( ! panel ) {
			return;
		}
		var open = 'true' === btn.getAttribute( 'aria-expanded' );
		btn.setAttribute( 'aria-expanded', open ? 'false' : 'true' );
		panel.hidden = open;
	} );
}() );
