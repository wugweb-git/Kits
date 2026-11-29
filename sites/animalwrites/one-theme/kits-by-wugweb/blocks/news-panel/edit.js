( function ( wp ) {
	var el = wp.element.createElement;
	var be = wp.blockEditor;
	var icons = [ [ 'list', 'Compact view' ], [ 'refresh', 'Refresh' ], [ 'target', 'Focus' ], [ 'check', 'Mark all as read' ] ];
	wp.blocks.registerBlockType( 'kits/news-panel', {
		edit: function ( props ) {
			var blockProps = be.useBlockProps( { className: 'kits-news-panel' } );
			var inner = be.useInnerBlocksProps( { className: 'kits-news-panel__list' }, {
				allowedBlocks: [ 'kits/news-row', 'core/query', 'core/group' ],
				template: [ [ 'kits/news-row', { source: 'Source', date: 'Date', title: 'Headline of the story', excerpt: 'A short summary of the story.' } ], [ 'kits/news-row', { source: 'Source', date: 'Date', title: 'Headline of the story', excerpt: 'A short summary of the story.' } ] ],
			} );
			return el( 'section', blockProps,
				el( 'header', { className: 'kits-news-panel__head' },
					el( be.RichText, { tagName: 'h2', className: 'kits-news-panel__title', value: props.attributes.heading, onChange: function ( v ) { props.setAttributes( { heading: v } ); }, placeholder: 'Heading', allowedFormats: [] } ),
					el( 'div', { className: 'kits-news-panel__actions' }, icons.map( function ( i ) { return el( 'span', { key: i[ 0 ], className: 'kits-news-panel__btn kits-news-panel__btn--' + i[ 0 ], 'aria-label': i[ 1 ] } ); } ) )
				),
				el( 'div', inner )
			);
		},
		save: function () { return el( be.InnerBlocks.Content ); },
	} );
} )( window.wp );
