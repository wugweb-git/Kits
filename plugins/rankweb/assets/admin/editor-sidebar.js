/**
 * RankWeb editor sidebar (block editor): the SEO title, description and focus keyword, the page's SEO Score with its
 * six-part breakdown as the server works it out, and the search and share previews.
 *
 * When Rank Math writes the page head (data.printsHead false), RankWeb does not print robots, canonical, schema or share
 * tags, so those fields are left out here: they would save and do nothing. Rank Math's own panel sets them.
 */
( function( wp ) {
	const { registerPlugin } = wp.plugins;
	// PluginSidebar moved from wp.editPost to wp.editor in WordPress 6.6; the old place only warns.
	const { PluginSidebar, PluginSidebarMoreMenuItem } = wp.editor && wp.editor.PluginSidebar ? wp.editor : wp.editPost;
	const { TextControl, TextareaControl, ToggleControl, SelectControl, Button, TabPanel } = wp.components;
	const { useSelect, useDispatch } = wp.data;
	const { useState, useEffect, useRef, createElement: el, Fragment } = wp.element;
	const { __, sprintf } = wp.i18n;
	const data = window.rankwebEditorData || {};
	// wp_localize_script sends false as "" and true as "1"; with no value, RankWeb writes the head.
	const printsHead = undefined === data.printsHead ? true : ( !! data.printsHead && '0' !== data.printsHead );
	// The site's own host, for the previews; no site name is hard-coded.
	const siteHost = data.siteHost || ( function() {
		try {
			return new URL( data.siteUrl || window.location.origin ).hostname.replace( /^www\./, '' );
		} catch ( e ) {
			return ( window.location && window.location.hostname ? window.location.hostname : '' ).replace( /^www\./, '' );
		}
	}() );
	const TITLE_MAX = 60;
	const DESC_MAX = 160;
	const PART_ORDER = [ 'C1', 'C2', 'C3', 'C4', 'C5' ];

	/**
	 * The server's result as rows for the breakdown: one per part, each with its checks. Pure, so it can be tested.
	 *
	 * @param {Object} model  The REST result: { cohorts: { C1: { score } }, checks: { C1: { title: 100 } }, governance: { score } }.
	 * @param {Object} labels { parts: { C1: name }, checks: { title: name } }.
	 * @return {Array} [ { key, name, score, checks: [ { key, name, value, state } ] } ]; state is good, ok, bad, na or missing.
	 */
	function breakdown( model, labels ) {
		if ( ! model || 'object' !== typeof model ) {
			return [];
		}
		const parts = ( labels && labels.parts ) || {};
		const names = ( labels && labels.checks ) || {};
		const cohorts = model.cohorts || {};
		const checks = model.checks || {};
		const rows = [];
		PART_ORDER.concat( [ 'C6' ] ).forEach( function( key ) {
			const own = checks[ key ] || {};
			const cohort = cohorts[ key ] || {};
			let score = null !== cohort.score && undefined !== cohort.score ? Math.round( cohort.score ) : null;
			if ( 'C6' === key && model.governance && null !== model.governance.score && undefined !== model.governance.score ) {
				score = Math.round( model.governance.score );
			}
			const list = Object.keys( own ).map( function( c ) {
				const v = own[ c ];
				let state = 'missing';
				if ( 'na' === v ) {
					state = 'na';
				} else if ( 'number' === typeof v ) {
					state = v >= 80 ? 'good' : ( v >= 50 ? 'ok' : 'bad' );
				}
				return { key: c, name: names[ c ] || c, value: 'number' === typeof v ? Math.round( v ) : null, state: state };
			} );
			if ( null === score && ! list.length ) {
				return;
			}
			rows.push( { key: key, name: parts[ key ] || key, score: score, checks: list } );
		} );
		return rows;
	}

	wp.rankweb = Object.assign( wp.rankweb || {}, { breakdown: breakdown } ); // read by tests/sidebar-score.test.js

	/** The text a check's value reads as. */
	function checkValue( c ) {
		if ( 'na' === c.state ) {
			return __( 'does not apply', 'rankweb' );
		}
		if ( 'missing' === c.state ) {
			return __( 'no data', 'rankweb' );
		}
		return sprintf( /* translators: %d: a check's score, 0 to 100. */ __( '%d / 100', 'rankweb' ), c.value );
	}

	/**
	 * A field label with a "?" beside it: the help is one sentence, shown on hover, keyboard focus and tap, and tied to
	 * the control through aria-describedby (the control gets the same id).
	 */
	function HelpLabel( props ) {
		const [ open, setOpen ] = useState( false );
		return el(
			'span',
			{ className: 'rankweb-help-label' },
			props.text,
			el(
				'span',
				{ className: 'rankweb-tip' + ( open ? ' is-open' : '' ) },
				el(
					'button',
					{
						type: 'button',
						className: 'rankweb-tip__button',
						'aria-label': sprintf( /* translators: %s: a field's label. */ __( 'About %s', 'rankweb' ), props.text ),
						'aria-describedby': props.id,
						'aria-expanded': open,
						onClick: function( e ) {
							e.preventDefault();
							e.stopPropagation();
							setOpen( ! open );
						},
						onBlur: function() { setOpen( false ); },
					},
					'?'
				),
				el( 'span', { className: 'rankweb-tip__text', role: 'tooltip', id: props.id }, props.help )
			)
		);
	}

	/** A field's label and the props that tie its control to the help. */
	function helped( id, text, help ) {
		const tipId = 'rankweb-tip-' + id;
		return { label: el( HelpLabel, { id: tipId, text: text, help: help } ), 'aria-describedby': tipId };
	}

	function RankWebSidebar() {
		const meta = useSelect( ( select ) => select( 'core/editor' ).getEditedPostAttribute( 'meta' ) || {} );
		const title = useSelect( ( select ) => select( 'core/editor' ).getEditedPostAttribute( 'title' ) || '' );
		const content = useSelect( ( select ) => select( 'core/editor' ).getEditedPostContent() || '' );
		const excerpt = useSelect( ( select ) => select( 'core/editor' ).getEditedPostAttribute( 'excerpt' ) || '' );
		const slug = useSelect( ( select ) => select( 'core/editor' ).getEditedPostAttribute( 'slug' ) || '' );
		const featuredId = useSelect( ( select ) => select( 'core/editor' ).getEditedPostAttribute( 'featured_media' ) || 0 );
		const featured = useSelect( ( select ) => ( featuredId ? select( 'core' ).getMedia( featuredId ) : null ), [ featuredId ] );
		const categoryIds = useSelect( ( select ) => select( 'core/editor' ).getEditedPostAttribute( 'categories' ) || [] );
		const categories = useSelect( ( select ) => ( categoryIds.length > 1 ? select( 'core' ).getEntityRecords( 'taxonomy', 'category', { include: categoryIds, per_page: 100 } ) : null ), [ categoryIds.join( ',' ) ] );
		const { editPost } = useDispatch( 'core/editor' );
		const postId = useSelect( ( select ) => select( 'core/editor' ).getCurrentPostId() );
		const saving = useSelect( ( select ) => select( 'core/editor' ).isSavingPost() );
		const autosaving = useSelect( ( select ) => select( 'core/editor' ).isAutosavingPost() );

		// The SEO Score as stored: saving a page works it out once on the server, so the sidebar only reads it (fresh=0).
		// The server works it out when nothing is stored yet.
		const [ model, setModel ] = useState( null );
		const wasSaving = useRef( false );
		useEffect( function() {
			const justSaved = wasSaving.current && ! saving && ! autosaving;
			wasSaving.current = saving && ! autosaving;
			if ( ! postId || saving || ! wp.apiFetch || ( null !== model && ! justSaved ) ) {
				return;
			}
			wp.apiFetch( { path: '/rankweb/v1/seo-score/' + postId + '?fresh=0' } ).then( setModel ).catch( function() { setModel( false ); } );
		}, [ postId, saving, autosaving ] );

		const [ previewMode, setPreviewMode ] = useState( 'desktop' );
		const keyword = meta.rank_math_focus_keyword || '';
		const schemaType = meta._rankweb_schema_type || ( data.postType === 'page' ? 'WebPage' : 'Article' );
		const schemaTypes = data.schemaTypes || [ 'Article', 'BlogPosting', 'NewsArticle', 'WebPage' ];
		const seoTitle = meta.rank_math_title || '';
		const seoDesc = meta.rank_math_description || '';
		const shownTitle = seoTitle || title;
		const plainContent = ( content || '' ).replace( /<[^>]*>?/gm, ' ' ).replace( /\s+/g, ' ' ).trim();
		const autoDesc = excerpt ? excerpt : plainContent;
		const shownDesc = seoDesc || ( autoDesc ? autoDesc.substring( 0, DESC_MAX - 5 ) + ( autoDesc.length > DESC_MAX - 5 ? '...' : '' ) : __( 'Add an excerpt or introduction to see the description here.', 'rankweb' ) );
		const imageUrl = printsHead && meta._rankweb_og_image ? meta._rankweb_og_image : ( featured && featured.source_url ? featured.source_url : '' );

		let modelText = __( 'Save to score', 'rankweb' );
		let modelClass = 'rankweb-score-pill--ok';
		let modelNote = '';
		if ( model ) {
			const cov = null === model.coverage || undefined === model.coverage ? '' : sprintf( /* translators: %d: share of the checks that had data. */ __( 'coverage %d%%', 'rankweb' ), model.coverage );
			if ( 'scored' === model.status ) {
				modelText = model.score + ' / 100';
				modelClass = model.score >= 80 ? 'rankweb-score-pill--good' : ( model.score >= 50 ? 'rankweb-score-pill--ok' : 'rankweb-score-pill--bad' );
			} else {
				const labels = {
					not_enough_data: __( 'Not enough data', 'rankweb' ),
					not_indexable: __( 'Not indexable', 'rankweb' ),
					redirects: __( 'Redirects', 'rankweb' ),
					removed: __( 'Removed', 'rankweb' )
				};
				modelText = labels[ model.status ] || model.status;
				modelClass = 'rankweb-score-pill--bad';
			}
			modelNote = cov;
			if ( model.flags && model.flags.indexOf( 'not_indexed' ) !== -1 ) {
				modelNote = ( modelNote ? modelNote + ' · ' : '' ) + __( 'Not indexed by Google', 'rankweb' );
			}
		}
		const rows = breakdown( model, data.scoreLabels );

		const base = data.siteUrl || '';
		const displayUrl = base + '/' + ( slug || 'sample-post' ) + '/';

		function setMeta( key, value ) {
			const next = {};
			next[ key ] = value;
			editPost( { meta: Object.assign( {}, meta, next ) } );
		}

		function counter( len, max ) {
			return el( 'span', { className: 'rankweb-count' + ( len > max ? ' rankweb-count--over' : '' ) }, sprintf( /* translators: 1: characters used, 2: the most that shows. */ __( '%1$d of %2$d characters', 'rankweb' ), len, max ) );
		}

		function toggle( key, label, help ) {
			return el( ToggleControl, Object.assign( helped( key, label, help ), {
				checked: '1' === meta[ key ],
				onChange: function( on ) { setMeta( key, on ? '1' : '' ); }
			} ) );
		}

		function text( key, label, help, type ) {
			return el( TextControl, Object.assign( helped( key, label, help ), {
				type: type || 'text',
				value: meta[ key ] || '',
				onChange: function( v ) { setMeta( key, v ); }
			} ) );
		}

		const ownerNote = el( 'p', { key: 'owner', className: 'rankweb-owner-note' }, __( 'Rank Math writes this page\'s head: set robots, canonical, schema and the share card in Rank Math\'s panel.', 'rankweb' ) );

		const generalTab = el(
			Fragment,
			null,
			el(
				'div',
				{ className: 'rankweb-score-card' },
				el( 'span', { className: 'rankweb-score-card__label' }, __( 'SEO Score', 'rankweb' ) ),
				el( 'span', { className: 'rankweb-score-pill ' + modelClass }, modelText )
			),
			modelNote ? el( 'p', { className: 'rankweb-score-note' }, modelNote ) : null,
			rows.length ? el(
				'ul',
				{ className: 'rankweb-parts', 'aria-label': __( 'Score by part', 'rankweb' ) },
				rows.map( function( r ) {
					return el(
						'li',
						{ key: r.key, className: 'rankweb-part' },
						el(
							'details',
							null,
							el(
								'summary',
								{ className: 'rankweb-part__head' },
								el( 'span', { className: 'rankweb-part__name' }, 'C6' === r.key ? __( 'Governance (shown, not counted)', 'rankweb' ) : r.name ),
								el( 'span', { className: 'rankweb-part__score' }, null === r.score ? __( 'no data', 'rankweb' ) : r.score )
							),
							r.checks.length ? el(
								'ul',
								{ className: 'rankweb-checklist' },
								r.checks.map( function( c ) {
									return el(
										'li',
										{ key: c.key, className: 'rankweb-check-item' },
										el( 'span', { className: 'rankweb-check-icon rankweb-check-icon--' + c.state, 'aria-hidden': 'true' } ),
										el( 'span', null, c.name + ': ' + checkValue( c ) )
									);
								} )
							) : null
						)
					);
				} )
			) : null,
			el( TextControl, Object.assign( helped( 'rank_math_title', __( 'SEO title', 'rankweb' ), __( 'The title shown in search results; empty uses the page title.', 'rankweb' ) ), {
				value: seoTitle,
				placeholder: title,
				help: counter( shownTitle.length, TITLE_MAX ),
				onChange: function( v ) { setMeta( 'rank_math_title', v ); }
			} ) ),
			el( TextareaControl, Object.assign( helped( 'rank_math_description', __( 'Meta description', 'rankweb' ), __( 'The text shown under the title in search results.', 'rankweb' ) ), {
				value: seoDesc,
				help: counter( shownDesc.length, DESC_MAX ),
				onChange: function( v ) { setMeta( 'rank_math_description', v ); }
			} ) ),
			text( 'rank_math_focus_keyword', __( 'Focus keyword', 'rankweb' ), __( 'The main search this page aims to rank for.', 'rankweb' ) ),
			data.postType === 'post' && categories && categories.length > 1 && el(
				SelectControl,
				Object.assign( helped( '_rankweb_primary_category', __( 'Primary category', 'rankweb' ), __( 'Used in the address and the breadcrumbs.', 'rankweb' ) ), {
					value: meta._rankweb_primary_category || '',
					options: [ { label: __( 'Automatic', 'rankweb' ), value: '' } ].concat( categories.map( function( c ) { return { label: c.name, value: String( c.id ) }; } ) ),
					onChange: function( v ) { setMeta( '_rankweb_primary_category', v ); }
				} )
			),
			el(
				'div',
				{ className: 'rankweb-block' },
				el( 'strong', { className: 'rankweb-block__title' }, __( 'Google SERP Preview', 'rankweb' ) ),
				el(
					'div',
					{ className: 'rankweb-mode', role: 'group', 'aria-label': __( 'Preview size', 'rankweb' ) },
					el( Button, { size: 'small', variant: previewMode === 'desktop' ? 'primary' : 'secondary', 'aria-pressed': previewMode === 'desktop', onClick: function() { setPreviewMode( 'desktop' ); } }, __( 'Desktop', 'rankweb' ) ),
					el( Button, { size: 'small', variant: previewMode === 'mobile' ? 'primary' : 'secondary', 'aria-pressed': previewMode === 'mobile', onClick: function() { setPreviewMode( 'mobile' ); } }, __( 'Mobile', 'rankweb' ) )
				),
				el(
					'div',
					{ className: 'rankweb-serp-preview' + ( previewMode === 'mobile' ? ' rankweb-serp-preview--mobile' : '' ) },
					el( 'div', { className: 'rankweb-serp-preview__url' }, displayUrl ),
					el( 'div', { className: 'rankweb-serp-preview__title' }, shownTitle || __( 'Post Title Example', 'rankweb' ) ),
					el( 'div', { className: 'rankweb-serp-preview__desc' }, shownDesc )
				)
			)
		);

		const schemaTab = printsHead ? el(
			Fragment,
			null,
			el( SelectControl, Object.assign( { key: 'schema' }, helped( 'schema', __( 'Schema type', 'rankweb' ), __( 'The type printed in the page\'s structured data (JSON-LD).', 'rankweb' ) ), {
				value: schemaType,
				options: schemaTypes.map( function( t ) { return { label: t, value: t }; } ),
				onChange: function( v ) { setMeta( '_rankweb_schema_type', v ); }
			} ) ),
			el( 'p', { className: 'rankweb-owner-note' }, __( 'RankWeb emits valid JSON-LD @graph automatically for this page. Edit custom templates under RankWeb → Schema.', 'rankweb' ) )
		) : ownerNote;

		const socialTab = el(
			Fragment,
			null,
			printsHead ? el(
				Fragment,
				null,
				text( '_rankweb_og_image', __( 'Share image address', 'rankweb' ), __( 'Used when the page is shared; empty uses the featured image.', 'rankweb' ), 'url' ),
				text( '_rankweb_og_title', __( 'Share title', 'rankweb' ), __( 'Used in Open Graph and Twitter tags; empty uses the page title.', 'rankweb' ) ),
				text( '_rankweb_og_description', __( 'Share description', 'rankweb' ), __( 'Used in Open Graph and Twitter tags; empty uses the description.', 'rankweb' ) )
			) : ownerNote,
			el(
				'div',
				{ className: 'rankweb-block' },
				el( 'strong', { className: 'rankweb-block__title' }, __( 'Social share preview', 'rankweb' ) ),
				el(
					'div',
					{ className: 'rankweb-social-preview' },
					imageUrl
						? el( 'img', { className: 'rankweb-social-preview__image', src: imageUrl, alt: '' } )
						: el( 'div', { className: 'rankweb-social-preview__image rankweb-social-preview__image--empty' }, __( 'No featured image: the share card falls back to the site image.', 'rankweb' ) ),
					el(
						'div',
						{ className: 'rankweb-social-preview__body' },
						el( 'div', { className: 'rankweb-social-preview__host' }, siteHost.toUpperCase() ),
						el( 'div', { className: 'rankweb-social-preview__title' }, shownTitle || __( 'Post Title Example', 'rankweb' ) ),
						el( 'div', { className: 'rankweb-social-preview__desc' }, shownDesc )
					)
				)
			)
		);

		const advancedTab = el(
			Fragment,
			null,
			printsHead ? el(
				Fragment,
				null,
				toggle( '_rankweb_noindex', __( 'Keep out of search results', 'rankweb' ), __( 'Adds noindex and leaves the page out of the sitemap.', 'rankweb' ) ),
				toggle( '_rankweb_nofollow', __( 'Do not follow links on this page', 'rankweb' ), __( 'Adds nofollow: search engines are asked not to follow the links on the page.', 'rankweb' ) ),
				toggle( '_rankweb_noarchive', __( 'Do not show a cached copy', 'rankweb' ), __( 'Adds noarchive.', 'rankweb' ) ),
				toggle( '_rankweb_nosnippet', __( 'Do not show a text snippet', 'rankweb' ), __( 'Adds nosnippet, which also overrides the longest snippet.', 'rankweb' ) ),
				el( TextControl, Object.assign( helped( '_rankweb_max_snippet', __( 'Longest text snippet (characters)', 'rankweb' ), __( 'Adds max-snippet. Leave empty for no rule, -1 for no limit.', 'rankweb' ) ), {
					type: 'number',
					min: -1,
					value: meta._rankweb_max_snippet || '',
					onChange: function( v ) { setMeta( '_rankweb_max_snippet', v ); }
				} ) ),
				text( '_rankweb_canonical', __( 'Canonical address', 'rankweb' ), __( 'Leave empty for the page itself; set it when this page repeats another.', 'rankweb' ), 'url' )
			) : ownerNote,
			text( '_rankweb_redirect', __( 'Send visitors to (301 redirect)', 'rankweb' ), __( 'Visitors and search engines go to this address: this site, or a site listed in Redirect tools settings. Leave empty for none.', 'rankweb' ), 'url' )
		);

		const tabs = [
			{ name: 'general', title: __( 'General', 'rankweb' ) },
			{ name: 'schema', title: __( 'Schema', 'rankweb' ) },
			{ name: 'social', title: __( 'Social', 'rankweb' ) },
			{ name: 'advanced', title: __( 'Advanced', 'rankweb' ) }
		];

		function renderTab( tab ) {
			if ( 'schema' === tab.name ) {
				return schemaTab;
			}
			if ( 'social' === tab.name ) {
				return socialTab;
			}
			if ( 'advanced' === tab.name ) {
				return advancedTab;
			}
			return generalTab;
		}

		return el(
			Fragment,
			null,
			el(
				PluginSidebarMoreMenuItem,
				{ target: 'rankweb-seo-sidebar', icon: 'search' },
				'RankWeb SEO'
			),
			el(
				PluginSidebar,
				{ name: 'rankweb-seo-sidebar', title: 'RankWeb SEO', icon: 'search' },
				el(
					'div',
					{ className: 'rankweb-sidebar-content' },
					TabPanel
						? el( TabPanel, { className: 'rankweb-sidebar-tabs', activeClass: 'is-active', tabs: tabs }, renderTab )
						: el( Fragment, null, generalTab, schemaTab, socialTab, advancedTab )
				)
			)
		);
	}

	registerPlugin( 'rankweb-seo', {
		render: RankWebSidebar,
		icon: 'search'
	} );
} )( window.wp );
