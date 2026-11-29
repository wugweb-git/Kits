/* Animal Writes blocks in the editor: each is rendered on the server (ServerSideRender) and has no settings of its own. */
( function ( wp ) {
	var el = wp.element.createElement;
	// post_id is the post being edited; in the Site Editor's template view the id is a name ("theme//slug"), not a number, which the
	// server refuses, so it is left out there and the block shows its name instead of an error.
	function postArgs() {
		var id = wp.data.select( 'core/editor' ).getCurrentPostId();
		return /^\d+$/.test( String( id ) ) ? { post_id: id } : {};
	}
	( window.awHubBlocks || [] ).forEach( function ( b ) {
		var note = function () { return el( 'p', { style: { opacity: 0.6 } }, b.title ); };
		wp.blocks.registerBlockType( b.name, {
			title: b.title,
			category: 'kits-cards',
			icon: 'pets',
			edit: function ( props ) {
				return el( 'div', wp.blockEditor.useBlockProps(), el( wp.serverSideRender, { block: b.name, attributes: props.attributes, urlQueryArgs: postArgs(), EmptyResponsePlaceholder: note, ErrorResponsePlaceholder: note } ) );
			},
			save: function () { return null; }
		} );
	} );
} )( window.wp );
