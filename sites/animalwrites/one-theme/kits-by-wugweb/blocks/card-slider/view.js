( function () {
	document.querySelectorAll( '.kits-card-slider' ).forEach( function ( root ) {
		var track = root.querySelector( '.kits-card-slider__track' );
		if ( ! track ) { return; }
		function step( dir ) {
			var first = track.firstElementChild;
			var w = first ? first.getBoundingClientRect().width + 24 : track.clientWidth * 0.8;
			track.scrollBy( { left: dir * w, behavior: 'smooth' } );
		}
		var prev = root.querySelector( '.kits-card-slider__btn--prev' );
		var next = root.querySelector( '.kits-card-slider__btn--next' );
		if ( prev ) { prev.addEventListener( 'click', function () { step( -1 ); } ); }
		if ( next ) { next.addEventListener( 'click', function () { step( 1 ); } ); }
	} );
}() );
