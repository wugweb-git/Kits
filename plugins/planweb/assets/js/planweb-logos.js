/* PlanWeb: choose a channel logo from the Media Library. Plain buttons carry data-planweb-logo (channel slug) and data-act (choose, remove).
   A hidden form is posted to admin-post.php, so the buttons work inside other forms. */
( function () {
	'use strict';
	var cfg = window.planwebLogos;
	if ( ! cfg ) { return; }
	function post( fields ) {
		var f = document.createElement( 'form' );
		f.method = 'post';
		f.action = cfg.post;
		fields.action = 'planweb_logo';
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
		var b = e.target.closest ? e.target.closest( '[data-planweb-logo]' ) : null;
		if ( ! b ) { return; }
		e.preventDefault();
		var ch = b.getAttribute( 'data-planweb-logo' ), act = b.getAttribute( 'data-act' );
		if ( 'choose' === act ) {
			if ( ! window.wp || ! wp.media ) { return; }
			var frame = wp.media( { title: cfg.title, button: { text: cfg.use }, multiple: false, library: { type: 'image' } } );
			frame.on( 'select', function () {
				var a = frame.state().get( 'selection' ).first();
				if ( a ) { post( { channel: ch, act: 'choose', attachment: a.get( 'id' ) } ); }
			} );
			frame.open();
		} else if ( 'remove' === act ) {
			post( { channel: ch, act: 'remove' } );
		}
	} );
}() );
