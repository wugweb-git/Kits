/* RankWeb: choose a logo for a service named on a RankWeb screen from the Media Library. Plain buttons carry data-rankweb-logo (service id), data-act (choose, remove).
   A hidden form is posted to admin-post.php, so the buttons work inside other forms. */
( function () {
	'use strict';
	var cfg = window.rankwebLogos;
	if ( ! cfg ) { return; }
	function post( fields ) {
		var f = document.createElement( 'form' );
		f.method = 'post';
		f.action = cfg.post;
		fields.action = 'rankweb_logo';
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
		var b = e.target.closest ? e.target.closest( '[data-rankweb-logo]' ) : null;
		if ( ! b ) { return; }
		e.preventDefault();
		var svc = b.getAttribute( 'data-rankweb-logo' ), act = b.getAttribute( 'data-act' );
		if ( 'choose' === act ) {
			if ( ! window.wp || ! wp.media ) { return; }
			var frame = wp.media( { title: cfg.title, button: { text: cfg.use }, multiple: false, library: { type: 'image' } } );
			frame.on( 'select', function () {
				var a = frame.state().get( 'selection' ).first();
				if ( a ) { post( { service: svc, act: 'choose', attachment: a.get( 'id' ) } ); }
			} );
			frame.open();
		} else if ( 'remove' === act ) {
			post( { service: svc, act: act } );
		}
	} );
}() );
