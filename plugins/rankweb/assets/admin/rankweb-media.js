/* RankWeb: Choose image / Remove beside an image setting (rankweb_media_control). Buttons carry data-rankweb-media (the input's id)
   and data-act; the Media Library sets the attachment number in that input and shows a preview. Saving the form keeps it. */
( function () {
	'use strict';
	var cfg = window.rankwebMedia || {};
	function set( id, value, src ) {
		var input = document.getElementById( id );
		var prev = document.querySelector( '[data-rankweb-media-preview="' + id + '"]' );
		if ( input ) {
			input.value = value;
		}
		if ( prev ) {
			prev.src = src || '';
			prev.hidden = ! src;
		}
	}
	document.addEventListener( 'click', function ( e ) {
		var b = e.target.closest ? e.target.closest( '[data-rankweb-media]' ) : null;
		if ( ! b ) {
			return;
		}
		e.preventDefault();
		var id = b.getAttribute( 'data-rankweb-media' );
		if ( 'remove' === b.getAttribute( 'data-act' ) ) {
			set( id, '0', '' );
			return;
		}
		if ( ! window.wp || ! wp.media ) {
			return;
		}
		var frame = wp.media( { title: cfg.title || '', button: { text: cfg.use || '' }, multiple: false, library: { type: 'image' } } );
		frame.on( 'select', function () {
			var a = frame.state().get( 'selection' ).first();
			if ( a ) {
				var sizes = a.get( 'sizes' ) || {};
				set( id, String( a.get( 'id' ) ), ( sizes.thumbnail || sizes.full || {} ).url || a.get( 'url' ) );
			}
		} );
		frame.open();
	} );
}() );
