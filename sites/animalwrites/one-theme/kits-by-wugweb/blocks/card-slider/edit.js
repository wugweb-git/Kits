( function ( wp ) {
	var el = wp.element.createElement, be = wp.blockEditor, c = wp.components;
	wp.blocks.registerBlockType( 'kits/card-slider', {
		edit: function ( props ) {
			var a = props.attributes;
			var blockProps = be.useBlockProps( { className: 'kits-card-slider' + ( a.dark ? ' is-dark' : '' ) } );
			var inner = be.useInnerBlocksProps( { className: 'kits-card-slider__track' }, {
				allowedBlocks: [ 'kits/industry-card', 'kits/topic-card', 'kits/story-card', 'core/query' ],
				orientation: 'horizontal',
				template: [ [ 'kits/industry-card', { title: 'Artificial Intelligence', text: 'A short line about this industry.' } ], [ 'kits/industry-card', { tone: 'image', title: 'Fintech' } ] ],
			} );
			return el( 'section', blockProps,
				el( be.InspectorControls, null, el( c.PanelBody, { title: 'Appearance' }, el( c.ToggleControl, { label: 'Dark background', checked: !! a.dark, onChange: function ( v ) { props.setAttributes( { dark: v } ); } } ) ) ),
				el( 'header', { className: 'kits-card-slider__head' },
					el( 'div', { className: 'kits-card-slider__intro' },
						el( be.RichText, { tagName: 'h2', className: 'kits-card-slider__title', value: a.heading, onChange: function ( v ) { props.setAttributes( { heading: v } ); }, placeholder: 'Heading', allowedFormats: [] } ),
						el( be.RichText, { tagName: 'p', className: 'kits-card-slider__lead', value: a.intro, onChange: function ( v ) { props.setAttributes( { intro: v } ); }, placeholder: 'Short intro', allowedFormats: [] } )
					),
					el( 'div', { className: 'kits-card-slider__nav' }, el( 'span', { className: 'kits-card-slider__btn kits-card-slider__btn--prev' } ), el( 'span', { className: 'kits-card-slider__btn kits-card-slider__btn--next' } ) )
				),
				el( 'div', inner )
			);
		},
		save: function () { return el( be.InnerBlocks.Content ); },
	} );
} )( window.wp );
