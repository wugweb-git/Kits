/* InsightWeb: choose a service logo from the Media Library. Plain buttons carry data-insightweb-logo (service id), data-act (choose, remove, fetch).
   A hidden form is posted to admin-post.php, so the buttons work inside other forms. */
( function () {
	'use strict';
	var cfg = window.insightwebLogos;
	if ( ! cfg ) { return; }
	function post( fields ) {
		var f = document.createElement( 'form' );
		f.method = 'post';
		f.action = cfg.post;
		fields.action = 'insightweb_logo';
		fields._wpnonce = cfg.nonce;
		Object.keys( fields ).forEach( function ( k ) {
			var i = document.createElement( 'input' );
			i.type = 'hidden';
			i.name = k;
			i.value = fields[ k ];
			f.appendChild( i );
		} );
		document.body.appendChild( f );
		f.submit();
	}
	document.addEventListener( 'click', function ( e ) {
		var b = e.target.closest ? e.target.closest( '[data-insightweb-logo]' ) : null;
		if ( ! b ) { return; }
		e.preventDefault();
		var svc = b.getAttribute( 'data-insightweb-logo' ), act = b.getAttribute( 'data-act' );
		if ( 'choose' === act ) {
			if ( ! window.wp || ! wp.media ) { return; }
			var frame = wp.media( { title: cfg.title, button: { text: cfg.use }, multiple: false, library: { type: 'image' } } );
			frame.on( 'select', function () {
				var a = frame.state().get( 'selection' ).first();
				if ( a ) { post( { service: svc, act: 'choose', attachment: a.get( 'id' ) } ); }
			} );
			frame.open();
		} else if ( 'remove' === act || 'fetch' === act ) {
			post( { service: svc, act: act } );
		}
	} );
}() );
