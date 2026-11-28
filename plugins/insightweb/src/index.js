/**
 * InsightWeb's new screens: Dashboard, Settings, and Keywords with the other tabs (from each tab's own output), drawn with the Kits admin shell (@kits/shell is
 * window.kits.shell from Kits Core) and fed by the insightweb/v1 routes. Data and the screen come from
 * window.insightwebApp (includes/insightweb-ui.php).
 */
import {
	createRoot,
	useCallback,
	useEffect,
	useState,
} from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';
import {
	AppShell,
	AppHeader,
	BlockParts,
	Button,
	ChipRow,
	ConfirmButton,
	DataList,
	EmptyState,
	ErrorState,
	Field,
	LoadingState,
	MiniChart,
	Notice,
	PageParts,
	SecretField,
	SectionCard,
	Select,
	SettingsBlock,
	SettingsGroup,
	Switch,
	Tile,
	TileGrid,
} from '@kits/shell'; // eslint-disable-line import/no-unresolved -- Kits Core's shell script (window.kits.shell), mapped in webpack.config.js

const app = window.insightwebApp || {};
const path = ( p ) => `/${ app.rest }/${ p }`;
const errText = ( e ) => ( e && e.message ) || String( e );

/** Header with the plugin's tabs and the way back to the current screen. */
function Header() {
	return (
		<AppHeader
			icon={ app.icon }
			name={ app.name }
			version={ app.version }
			tabs={ app.tabs }
		/>
	);
}

/* ---------- Dashboard ---------- */

const RANGES = [ 7, 28, 90 ];

const figureColumns = ( first ) => [
	{ key: 'title', label: first, primary: true },
	{ key: 'clicks', label: __( 'Clicks', 'insightweb' ) },
	{ key: 'impr', label: __( 'Impressions', 'insightweb' ) },
	{ key: 'pos', label: __( 'Position', 'insightweb' ) },
];

function Dashboard() {
	const [ data, setData ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ days, setDays ] = useState( 28 );
	const [ note, setNote ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ tries, setTries ] = useState( 0 );
	const [ waitFor, setWaitFor ] = useState( null );
	const [ country, setCountry ] = useState( '' );
	const [ cdata, setCdata ] = useState( null );
	const [ cerror, setCerror ] = useState( '' );

	// One country's figures (clicks, impressions, click rate, position): read when one is chosen.
	useEffect( () => {
		setCdata( null );
		setCerror( '' );
		if ( ! country ) {
			return;
		}
		let stop = false;
		apiFetch( {
			path: `${ path( 'dashboard/country' ) }?code=${ encodeURIComponent(
				country
			) }`,
		} )
			.then( ( r ) => ! stop && setCdata( r ) )
			.catch( ( e ) => ! stop && setCerror( errText( e ) ) );
		return () => {
			stop = true;
		};
	}, [ country ] );

	const load = () => {
		setError( '' );
		apiFetch( { path: path( 'dashboard' ) } )
			.then( setData )
			.catch( ( e ) => setError( errText( e ) ) );
	};
	useEffect( load, [] );
	// While a count runs in the background, look again every 20 seconds (a read; nothing is counted).
	const waiting =
		!! data &&
		( data.counting || ( null !== waitFor && data.at === waitFor ) );
	useEffect( () => {
		if ( data && null !== waitFor && data.at !== waitFor ) {
			setWaitFor( null );
			setNote( '' );
		}
	}, [ data, waitFor ] );
	useEffect( () => {
		if ( ! waiting || tries >= 15 ) {
			return;
		}
		const t = setTimeout( () => {
			setTries( tries + 1 );
			load();
		}, 20000 );
		return () => clearTimeout( t );
	}, [ waiting, data, tries ] );

	const countNow = () => {
		setBusy( true );
		apiFetch( { path: path( 'dashboard/count' ), method: 'POST' } )
			.then( () => {
				setTries( 0 );
				setWaitFor( data?.at ?? 0 );
				setNote(
					__(
						'A count is running in the background. The numbers change when it is done.',
						'insightweb'
					)
				);
			} )
			.catch( ( e ) => setNote( errText( e ) ) )
			.finally( () => setBusy( false ) );
	};

	if ( error ) {
		return <ErrorState message={ error } onRetry={ load } />;
	}
	if ( ! data ) {
		return (
			<LoadingState
				label={ __( 'Loading the figures…', 'insightweb' ) }
			/>
		);
	}
	const bycountry = !! country && !! cdata;
	const range = bycountry
		? cdata.ranges?.[ String( days ) ]
		: data.ranges?.[ String( days ) ];
	let after = data.atText
		? sprintf(
				/* translators: 1: date of the newest figures, 2: date and time of the count. */
				__( 'Figures up to %1$s, counted %2$s.', 'insightweb' ),
				data.endText || '–',
				data.atText
			)
		: __( 'Counting for the first time…', 'insightweb' );
	if ( range && ! range.compared && ! data.counting ) {
		after +=
			' ' +
			sprintf(
				/* translators: %d: number of days. */
				__(
					'The %d days before are not all stored, so no change is shown.',
					'insightweb'
				),
				days
			);
	}
	if ( waiting && tries >= 15 ) {
		after +=
			' ' +
			__(
				'The count is taking longer than usual; reload this page later.',
				'insightweb'
			);
	}
	const health = data.health || { tiles: [], sources: [] };
	const attention = health.tiles.filter( ( t ) => t.tone );
	const noRows = ! data.counting && ! range;
	if ( data.overview?.setup ) {
		const st = data.overview.setup;
		return (
			<SectionCard id="setup" title={ __( 'Get started', 'insightweb' ) }>
				<p>{ st.text }</p>
				{ st.button && (
					<Button
						variant="primary"
						onClick={ () => window.location.assign( st.button.href ) }
					>
						{ st.button.label }
					</Button>
				) }
			</SectionCard>
		);
	}

	return (
		<>
			{ data.off && (
				<Notice tone="warning">
					{ __(
						'Search Insights is off: its data was deleted and nothing runs on schedule. Run the daily update on the current Settings to start it again.',
						'insightweb'
					) }
				</Notice>
			) }
			<ChipRow
				label={ __( 'Time range', 'insightweb' ) }
				value={ days }
				onChange={ setDays }
				chips={ RANGES.map( ( n ) => ( {
					value: n,
					/* translators: %d: number of days. */
					label: sprintf( __( 'Last %d days', 'insightweb' ), n ),
				} ) ) }
				after={
					<>
						{ after }{ ' ' }
						<Button
							variant="link"
							busy={ busy }
							onClick={ countNow }
						>
							{ __( 'Count now', 'insightweb' ) }
						</Button>
					</>
				}
			/>
			{ ( data.countries || [] ).length > 0 && (
				<Field
					label={ __( 'Country', 'insightweb' ) }
					help={ __(
						'Search Console figures for one country: clicks, impressions, click rate and position, and its top pages and searches. The page and search lists use the most-shown rows stored each day, so they may not add up to the totals.',
						'insightweb'
					) }
					render={ ( id, helpId ) => (
						<Select
							id={ id }
							aria-describedby={ helpId }
							value={ country }
							none={ __( 'All countries', 'insightweb' ) }
							options={ data.countries.map( ( c ) => ( {
								value: c.code,
								label: sprintf(
									/* translators: 1: country, 2: clicks in the last 90 days. */
									__( '%1$s (%2$s clicks)', 'insightweb' ),
									c.name,
									c.clicks.toLocaleString()
								),
							} ) ) }
							onChange={ setCountry }
						/>
					) }
				/>
			) }
			{ cerror && <Notice tone="error">{ cerror }</Notice> }
			{ country && ! cdata && ! cerror && (
				<LoadingState
					label={ __( 'Loading the country…', 'insightweb' ) }
				/>
			) }
			{ note && (
				<Notice tone="info" onDismiss={ () => setNote( '' ) }>
					{ note }
				</Notice>
			) }
			{ attention.length > 0 && (
				<Notice tone="warning">
					<strong>{ __( 'Needs attention', 'insightweb' ) }</strong>
					<ul>
						{ attention.map( ( t ) => (
							<li key={ t.key }>
								{ t.label }: { t.value }. { t.sub }
							</li>
						) ) }
					</ul>
				</Notice>
			) }
			<TileGrid
				label={ __( 'Search Insights at a glance', 'insightweb' ) }
			>
				{ ( range?.tiles || PLACEHOLDER ).map( ( t ) => (
					<Tile
						key={ t.key }
						label={ t.label }
						value={ noRows ? '–' : t.value }
						delta={ t.delta }
						sub={
							noRows
								? __(
										'No Search Console rows stored yet',
										'insightweb'
									)
								: t.sub
						}
						href={ t.href }
						loading={ data.counting }
					/>
				) ) }
			</TileGrid>
			{ ( data.overview?.counters || [] ).length > 0 && (
				<ul className="iw-counters">
					{ data.overview.counters.map( ( c ) => (
						<li key={ c.key } className="iw-counter">
							<strong className="iw-counter__value">
								{ c.value }
							</strong>
							<span className="iw-counter__body">
								<span className="iw-counter__label">
									{ c.label }
								</span>
								<span className="iw-counter__purpose">
									{ c.purpose }
								</span>
							</span>
							<Button
								variant="secondary"
								size="small"
								onClick={ () =>
									window.location.assign( c.button.href )
								}
							>
								{ c.button.label }
							</Button>
						</li>
					) ) }
				</ul>
			) }
			{ range && range.chart.length > 1 && (
				<SectionCard
					id="clicks-per-day"
					title={ __( 'Clicks per day', 'insightweb' ) }
				>
					<MiniChart
						label={ sprintf(
							/* translators: %d: number of days. */
							__( 'Clicks per day, last %d days', 'insightweb' ),
							days
						) }
						points={ range.chart }
						unit={ __( 'clicks', 'insightweb' ) }
					/>
				</SectionCard>
			) }
			{ ! data.counting && ( ! country || bycountry ) && (
				<>
					<SectionCard
						id="top-pages"
						title={ __( 'Top pages', 'insightweb' ) }
						description={ __(
							'The pages with the most clicks from Google in this range.',
							'insightweb'
						) }
						actions={
							<a href={ data.links?.pages }>
								{ __( 'All pages', 'insightweb' ) }
							</a>
						}
					>
						<DataList
							label={ __( 'Top pages', 'insightweb' ) }
							columns={ [
								{
									...figureColumns(
										__( 'Page', 'insightweb' )
									)[ 0 ],
									render: ( r ) =>
										r.url ? (
											<a href={ r.url }>{ r.title }</a>
										) : (
											r.title
										),
								},
								...figureColumns( '' ).slice( 1 ),
							] }
							rows={ range?.topPages || [] }
							emptyTitle={ __(
								'No page figures stored for this range yet.',
								'insightweb'
							) }
						/>
					</SectionCard>
					<SectionCard
						id="top-searches"
						title={ __( 'Top searches', 'insightweb' ) }
						description={ __(
							'The searches that brought the most clicks in this range.',
							'insightweb'
						) }
						actions={
							<a href={ data.links?.keywords }>
								{ __( 'All keywords', 'insightweb' ) }
							</a>
						}
					>
						<DataList
							label={ __( 'Top searches', 'insightweb' ) }
							columns={ figureColumns(
								__( 'Search', 'insightweb' )
							) }
							rows={ range?.topQueries || [] }
							emptyTitle={ __(
								'No search figures stored for this range yet.',
								'insightweb'
							) }
						/>
					</SectionCard>
				</>
			) }
			<OverviewBoxes />
		</>
	);
}

/** The Overview boxes (the same as the classic Overview), loaded one after another. */
function OverviewBoxes() {
	const boxes = app.boxes || [];
	const [ got, setGot ] = useState( {} );
	const load = ( key ) => {
		setGot( ( o ) => {
			const rest = { ...o };
			delete rest[ key ];
			return rest;
		} );
		return apiFetch( {
			path: `${ path( 'dashboard/box' ) }?key=${ encodeURIComponent( key ) }`,
		} )
			.then( ( r ) =>
				setGot( ( o ) => ( { ...o, [ key ]: { blocks: r.blocks } } ) )
			)
			.catch( ( e ) =>
				setGot( ( o ) => ( {
					...o,
					[ key ]: { error: errText( e ) },
				} ) )
			);
	};
	useEffect( () => {
		// Four boxes at a time, so the page fills in about four times faster than one by one.
		let stop = false;
		const queue = boxes.map( ( b ) => b.key );
		const worker = async () => {
			while ( ! stop && queue.length ) {
				await load( queue.shift() );
			}
		};
		for ( let i = 0; i < 4; i++ ) {
			worker();
		}
		return () => {
			stop = true;
		};
	}, [] ); // eslint-disable-line react-hooks/exhaustive-deps -- the list comes with the page
	return boxes.map( ( b ) => {
		const g = got[ b.key ];
		let body;
		if ( ! g ) {
			body = <LoadingState label={ __( 'Loading…', 'insightweb' ) } />;
		} else if ( g.error ) {
			body = (
				<>
					<Notice tone="error">{ g.error }</Notice>
					<p>
						<Button onClick={ () => load( b.key ) }>
							{ __( 'Try again', 'insightweb' ) }
						</Button>
					</p>
				</>
			);
		} else if (
			! g.blocks.length ||
			g.blocks.every(
				( x ) =>
					'p' === x.type &&
					/nothing yet|not run yet|not recorded|no .* yet|^no /i.test(
						x.text || ''
					)
			)
		) {
			return null; // no data: no card (owner: a card shows only when it has something to say)
		} else {
			body = <BlockParts blocks={ g.blocks } title={ b.title } />;
		}
		return (
			<SectionCard
				key={ b.key }
				id={ `box-${ b.key }` }
				title={ b.title }
			>
				<div aria-busy={ ! g }>{ body }</div>
			</SectionCard>
		);
	} );
}

// Tiles shown while the first count runs.
const PLACEHOLDER = [
	[ 'clicks', __( 'Clicks', 'insightweb' ) ],
	[ 'impr', __( 'Impressions', 'insightweb' ) ],
	[ 'ctr', __( 'Click rate', 'insightweb' ) ],
	[ 'pos', __( 'Average position', 'insightweb' ) ],
	[ 'pages', __( 'Pages in search', 'insightweb' ) ],
	[ 'queries', __( 'Searches', 'insightweb' ) ],
].map( ( [ key, label ] ) => ( { key, label, value: '', sub: '' } ) );

/* ---------- Settings ---------- */

const SERVICES = 'services';
const SCHEDULE = 'schedule';
const MORE = 'more'; // Run now, imports, Delete data: the Settings tab's own rows
const KEYS = 'keys'; // [A] admin: the service keys, administrators only

/**
 * The open group from the address (#numbers), so a link opens the right group.
 *
 * @param {Array} groups Groups.
 */
function hashGroup( groups ) {
	const h = window.location.hash.replace( '#', '' );
	if (
		SERVICES === h ||
		SCHEDULE === h ||
		MORE === h ||
		( KEYS === h && app.admin ) ||
		groups.some( ( g ) => g.slug === h )
	) {
		return h;
	}
	// Back from Run now, an import or a snapshot: open Runs and data, where its result shows.
	const first = ( app.more || [] )[ 0 ];
	if (
		new URLSearchParams( window.location.search ).has( 'ran' ) ||
		( first &&
			'notice' === first.type &&
			[ 'success', 'error' ].includes( first.tone ) )
	) {
		return MORE;
	}
	return SERVICES;
}

/**
 * A group's state as saved.
 *
 * @param {Object} group Group from the route.
 * @return {Object} { t: { CONST: text }, gdelt, seeds, deleteData }.
 */
function startOf( group ) {
	const t = {};
	group.blocks.forEach( ( b ) =>
		b.fields.forEach( ( f ) => ( t[ f.const ] = f.text ) )
	);
	return {
		t,
		gdelt: group.gdelt ? !! group.gdelt.on : null,
		seeds: group.seeds ? group.seeds.text : null,
		deleteData: !! group.deleteData,
	};
}

/**
 * A group with its own Save. Only the changed values are sent.
 *
 * @param {Object}   props
 * @param {Object}   props.group   Group from the route.
 * @param {Function} props.onSaved New group from the route after a save.
 * @param {Function} props.onDirty ( slug, unsaved ) when that changes.
 */
function Group( { group, onSaved, onDirty } ) {
	const [ state, setState ] = useState( () => startOf( group ) );
	const [ msg, setMsg ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	useEffect( () => setState( startOf( group ) ), [ group ] );

	const changedFields = {};
	group.blocks.forEach( ( b ) =>
		b.fields.forEach( ( f ) => {
			if ( state.t[ f.const ] !== f.text ) {
				changedFields[ f.const ] = state.t[ f.const ];
			}
		} )
	);
	const body = {};
	if ( Object.keys( changedFields ).length ) {
		body.fields = changedFields;
	}
	if ( group.gdelt && state.gdelt !== group.gdelt.on ) {
		body.gdelt = state.gdelt;
	}
	if ( group.seeds && state.seeds !== group.seeds.text ) {
		body.seeds = state.seeds;
	}
	if (
		undefined !== group.deleteData &&
		state.deleteData !== !! group.deleteData
	) {
		body.delete_data = state.deleteData;
	}
	const dirty = Object.keys( body ).length > 0;
	useEffect(
		() => onDirty( group.slug, dirty ),
		[ group.slug, dirty, onDirty ]
	);

	const save = ( data ) => {
		setBusy( true );
		setMsg( null );
		return apiFetch( {
			path: path( `settings/${ group.slug }` ),
			method: 'POST',
			data,
		} )
			.then( ( r ) => {
				onSaved( r.group );
				setMsg( { tone: 'success', text: r.message } );
			} )
			.catch( ( e ) => setMsg( { tone: 'error', text: errText( e ) } ) )
			.finally( () => setBusy( false ) );
	};
	const setText = ( k, v ) =>
		setState( ( s ) => ( { ...s, t: { ...s.t, [ k ]: v } } ) );

	const footer = (
		<>
			<Button
				variant="primary"
				busy={ busy }
				disabled={ ! dirty }
				onClick={ () => save( body ) }
			>
				{ __( 'Save changes', 'insightweb' ) }
			</Button>
			<ConfirmButton
				label={ __( 'Reset this section', 'insightweb' ) }
				question={ __(
					'Reset this section to its defaults?',
					'insightweb'
				) }
				count={ 1 }
				busy={ busy }
				onConfirm={ () => save( { reset: true } ) }
			/>
			<span aria-live="polite">
				{ msg && 'success' === msg.tone ? msg.text : '' }
			</span>
		</>
	);

	return (
		<SettingsGroup
			id={ `insightweb-group-${ group.slug }` }
			title={ group.label }
			footer={ footer }
		>
			{ msg && 'error' === msg.tone && (
				<Notice tone="error" onDismiss={ () => setMsg( null ) }>
					{ msg.text }
				</Notice>
			) }
			{ group.blocks.map( ( b ) => (
				<SettingsBlock
					key={ b.key }
					title={ b.label }
					description={ b.desc }
				>
					{ b.fields.map( ( f ) => (
						<Field
							key={ f.const }
							label={ f.label }
							help={ f.help }
							changed={ state.t[ f.const ] !== f.defaultText }
							onReset={ () => setText( f.const, f.defaultText ) }
							render={ ( id, helpId ) => (
								<input
									id={ id }
									type="number"
									min="0"
									value={ state.t[ f.const ] ?? '' }
									aria-describedby={ helpId }
									onChange={ ( e ) =>
										setText( f.const, e.target.value )
									}
								/>
							) }
						/>
					) ) }
					{ 'keep' === b.key && undefined !== group.deleteData && (
						<label htmlFor="insightweb-delete-data">
							<input
								id="insightweb-delete-data"
								type="checkbox"
								checked={ state.deleteData }
								onChange={ ( e ) => {
									const v = e.target.checked;
									setState( ( s ) => ( {
										...s,
										deleteData: v,
									} ) );
								} }
							/>{ ' ' }
							{ __(
								"Delete this plugin's data when it is deleted",
								'insightweb'
							) }
						</label>
					) }
				</SettingsBlock>
			) ) }
			{ group.gdelt && (
				<SettingsBlock title={ __( 'News (GDELT)', 'insightweb' ) }>
					<Switch
						label={ __(
							'Use GDELT for Rising (news counts, daily)',
							'insightweb'
						) }
						checked={ !! state.gdelt }
						help={ group.gdelt.help }
						onChange={ ( v ) =>
							setState( ( s ) => ( { ...s, gdelt: v } ) )
						}
					/>
				</SettingsBlock>
			) }
			{ group.seeds && (
				<SettingsBlock
					title={ __( 'Seeds for keyword tools', 'insightweb' ) }
				>
					<Field
						label={ __( 'Searches', 'insightweb' ) }
						help={ group.seeds.help }
						render={ ( id, helpId ) => (
							<textarea
								id={ id }
								rows={ 8 }
								value={ state.seeds ?? '' }
								spellCheck="false"
								aria-describedby={ helpId }
								onChange={ ( e ) => {
									const v = e.target.value;
									setState( ( s ) => ( { ...s, seeds: v } ) );
								} }
							/>
						) }
					/>
				</SettingsBlock>
			) }
		</SettingsGroup>
	);
}

/**
 * One connection: icon, name, provider line, status and the button at the right. No loose links: every action is a button.
 *
 * @param {Object}   props
 * @param {Object}   props.row      A row from insightweb/v1/connections.
 * @param {Function} props.onChange ( row ) when an action returned the new row.
 */
function ConnectionRow( { row, onChange, onEdit, onRemoved } ) {
	const [ busy, setBusy ] = useState( '' );
	const [ confirm, setConfirm ] = useState( false );
	const [ msg, setMsg ] = useState( null );
	const post = ( action ) => {
		setBusy( action );
		setMsg( null );
		apiFetch( {
			path: path( `connections/${ row.id }/${ action }` ),
			method: 'POST',
		} )
			.then( ( r ) => {
				onChange( r.row );
				setMsg(
					r.check
						? { ok: r.check.ok, text: r.check.message }
						: { ok: true, text: r.message }
				);
			} )
			.catch( ( e ) => setMsg( { ok: false, text: errText( e ) } ) )
			.finally( () => setBusy( '' ) );
	};
	const press = () => {
		const b = row.button;
		if ( ! b ) {
			return;
		}
		if ( [ 'connect', 'disconnect' ].includes( b.kind ) ) {
			post( b.kind );
		} else if ( 'keys' === b.kind ) {
			window.location.hash = KEYS;
		} else if ( b.href ) {
			window.location.assign( b.href );
		}
	};
	const detail =
		'connected' === row.state
			? row.last
				? sprintf(
						/* translators: %s: date and time. */
						__( 'Last data %s', 'insightweb' ),
						row.last
				  )
				: __( 'No data yet. The first read is at the next run.', 'insightweb' )
			: row.note;
	return (
		<li className="iw-conn">
			<img
				className="iw-conn__icon"
				src={ row.icon }
				alt=""
				width="36"
				height="36"
			/>
			<div className="iw-conn__main">
				<strong className="iw-conn__name">{ row.label }</strong>
				<span className="iw-conn__meta">
					{ row.provider } · { row.summary }
				</span>
				{ detail && (
					<span
						className={ `iw-conn__detail iw-conn__detail--${ row.tone }` }
					>
						{ detail }
					</span>
				) }
				{ msg && (
					<span
						className={ `iw-conn__detail iw-conn__detail--${
							msg.ok ? 'ok' : 'error'
						}` }
						aria-live="polite"
					>
						{ msg.text }
					</span>
				) }
			</div>
			<span className={ `iw-status iw-status--${ row.tone || 'none' }` }>
				{ row.status }
			</span>
			<div className="iw-conn__actions">
				{ row.button && (
					<Button
						variant={
							'disconnect' === row.button.kind
								? 'secondary'
								: 'primary'
						}
						busy={ busy === row.button.kind }
						disabled={
							!! busy ||
							( [ 'install', 'activate', 'signin' ].includes(
								row.button.kind
							) &&
								! row.button.href )
						}
						onClick={ press }
					>
						{ row.button.label }
					</Button>
				) }
				{ row.canCheck && (
					<Button
						variant="secondary"
						size="small"
						busy={ 'check' === busy }
						disabled={ !! busy }
						onClick={ () => post( 'check' ) }
					>
						{ row.custom
							? __( 'Test', 'insightweb' )
							: __( 'Check now', 'insightweb' ) }
					</Button>
				) }
				{ row.custom && ! confirm && (
					<>
						<Button
							variant="secondary"
							size="small"
							onClick={ () => onEdit( row ) }
						>
							{ __( 'Edit', 'insightweb' ) }
						</Button>
						<Button
							variant="secondary"
							size="small"
							onClick={ () => setConfirm( true ) }
						>
							{ __( 'Remove', 'insightweb' ) }
						</Button>
					</>
				) }
				{ row.custom && confirm && (
					<span className="iw-confirm">
						{ __( 'Remove it and its saved key?', 'insightweb' ) }{ ' ' }
						<Button
							variant="primary"
							size="small"
							busy={ 'remove' === busy }
							onClick={ () => {
								setBusy( 'remove' );
								apiFetch( {
									path: path(
										`integrations/${ row.id.replace(
											/^custom-/,
											''
										) }`
									),
									method: 'DELETE',
								} )
									.then( ( r ) => onRemoved( r ) )
									.catch( ( e ) => {
										setMsg( { ok: false, text: errText( e ) } );
										setBusy( '' );
										setConfirm( false );
									} );
							} }
						>
							{ __( 'Yes, remove', 'insightweb' ) }
						</Button>{ ' ' }
						<Button
							variant="secondary"
							size="small"
							onClick={ () => setConfirm( false ) }
						>
							{ __( 'Cancel', 'insightweb' ) }
						</Button>
					</span>
				) }
			</div>
		</li>
	);
}

const BLANK = {
	label: '',
	type: 'key',
	value: '',
	test_url: '',
	header: '',
	icon: 'key',
	module: '',
};

/**
 * Add or edit an integration of your own. The key or token is masked, sent once and never shown again; leaving it empty
 * when editing keeps the saved one.
 *
 * @param {Object}   props
 * @param {Object}   props.edit   The row being edited, or null when adding.
 * @param {Object}   props.icons  Bundled icons: name => url.
 * @param {Function} props.onDone ( response ) after a save.
 * @param {Function} props.onCancel
 */
function IntegrationForm( { edit, icons, onDone, onCancel } ) {
	const [ f, setF ] = useState(
		edit ? { ...BLANK, ...edit.edit, value: '' } : BLANK
	);
	const [ err, setErr ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const set = ( k ) => ( e ) => setF( { ...f, [ k ]: e.target.value } );
	const save = ( e ) => {
		e.preventDefault();
		setBusy( true );
		setErr( '' );
		apiFetch( {
			path: path(
				edit ? `integrations/${ edit.id.replace( /^custom-/, '' ) }` : 'integrations'
			),
			method: 'POST',
			data: f,
		} )
			.then( onDone )
			.catch( ( x ) => setErr( errText( x ) ) )
			.finally( () => setBusy( false ) );
	};
	const kind = f.type;
	return (
		<form className="iw-form" onSubmit={ save }>
			<p className="iw-form__help">
				{ __(
					'The plugin stores it, tests it, and hands it to code or another plugin through the insightweb_custom_integration_data filter. It does not map or import any data by itself.',
					'insightweb'
				) }
			</p>
			{ err && <Notice tone="error">{ err }</Notice> }
			<label>
				{ __( 'Name', 'insightweb' ) }
				<input
					type="text"
					value={ f.label }
					maxLength="60"
					disabled={ !! edit }
					onChange={ set( 'label' ) }
					required
				/>
			</label>
			<label>
				{ __( 'Type', 'insightweb' ) }
				<select
					value={ kind }
					disabled={ !! edit }
					onChange={ set( 'type' ) }
				>
					<option value="key">
						{ __( 'API key or token', 'insightweb' ) }
					</option>
					<option value="url">
						{ __( 'Feed or endpoint address', 'insightweb' ) }
					</option>
					<option value="sitekit">
						{ __( 'Site Kit service', 'insightweb' ) }
					</option>
				</select>
			</label>
			{ 'sitekit' === kind ? (
				<label>
					{ __( 'Site Kit service name', 'insightweb' ) }
					<input
						type="text"
						value={ f.module }
						placeholder="adsense"
						onChange={ set( 'module' ) }
					/>
				</label>
			) : (
				<label>
					{ 'url' === kind
						? __( 'Address', 'insightweb' )
						: __( 'Key or token', 'insightweb' ) }
					<input
						type="password"
						autoComplete="new-password"
						value={ f.value }
						placeholder={
							edit && edit.edit?.hasValue
								? __( 'Saved. Leave empty to keep it.', 'insightweb' )
								: ''
						}
						onChange={ set( 'value' ) }
					/>
				</label>
			) }
			{ 'sitekit' !== kind && (
				<>
					<label>
						{ __( 'Test address (optional)', 'insightweb' ) }
						<input
							type="url"
							value={ f.test_url }
							onChange={ set( 'test_url' ) }
						/>
					</label>
					{ 'key' === kind && (
						<label>
							{ __(
								'Header name for the key (optional, else Authorization: Bearer)',
								'insightweb'
							) }
							<input
								type="text"
								value={ f.header }
								placeholder="X-API-Key"
								onChange={ set( 'header' ) }
							/>
						</label>
					) }
				</>
			) }
			<fieldset className="iw-icons">
				<legend>{ __( 'Icon', 'insightweb' ) }</legend>
				{ Object.entries( icons ).map( ( [ name, url ] ) => (
					<label
						key={ name }
						className={ name === f.icon ? 'is-on' : '' }
						title={ name }
					>
						<input
							type="radio"
							name="iw-icon"
							checked={ name === f.icon }
							onChange={ () => setF( { ...f, icon: name } ) }
						/>
						<img src={ url } alt={ name } width="28" height="28" />
					</label>
				) ) }
			</fieldset>
			<div className="iw-form__actions">
				<Button variant="primary" type="submit" busy={ busy }>
					{ edit
						? __( 'Save changes', 'insightweb' )
						: __( 'Add integration', 'insightweb' ) }
				</Button>
				<Button variant="secondary" onClick={ onCancel }>
					{ __( 'Cancel', 'insightweb' ) }
				</Button>
			</div>
		</form>
	);
}

function Connections() {
	const [ list, setList ] = useState( null );
	const [ icons, setIcons ] = useState( {} );
	const [ form, setForm ] = useState( null ); // null | { edit: row|null }
	const [ error, setError ] = useState( '' );
	const take = ( r ) => {
		setList( r.connections );
		setIcons( r.icons || {} );
	};
	const load = () => {
		setError( '' );
		apiFetch( { path: path( 'connections' ) } )
			.then( take )
			.catch( ( e ) => setError( errText( e ) ) );
	};
	useEffect( load, [] );
	if ( error ) {
		return <ErrorState message={ error } onRetry={ load } />;
	}
	if ( ! list ) {
		return <LoadingState />;
	}
	return (
		<SectionCard
			id={ `insightweb-group-${ SERVICES }` }
			title={ __( 'Connections', 'insightweb' ) }
			description={ __(
				'Where the figures come from. Connect to keep reading a service every day; Disconnect pauses it and keeps what is stored. Keys are set under Keys.',
				'insightweb'
			) }
		>
			<div className="iw-conn-head">
				<Button
					variant="secondary"
					onClick={ () => setForm( { edit: null } ) }
				>
					{ __( 'Add integration', 'insightweb' ) }
				</Button>
			</div>
			{ form && (
				<IntegrationForm
					key={ form.edit ? form.edit.id : 'new' }
					edit={ form.edit }
					icons={ icons }
					onDone={ ( r ) => {
						take( r );
						setForm( null );
					} }
					onCancel={ () => setForm( null ) }
				/>
			) }
			<ul className="iw-conn-list">
				{ list.map( ( row ) => (
					<ConnectionRow
						key={ row.id }
						row={ row }
						onEdit={ ( r ) => setForm( { edit: r } ) }
						onRemoved={ take }
						onChange={ ( nr ) =>
							setList( ( l ) =>
								l.map( ( x ) => ( x.id === nr.id ? nr : x ) )
							)
						}
					/>
				) ) }
			</ul>
		</SectionCard>
	);
}

/** The Schedule: one table from the job registry and the real cron events (insightweb/v1/jobs). */
function Schedule() {
	const [ data, setData ] = useState( null );
	const [ error, setError ] = useState( '' );
	const load = () => {
		setError( '' );
		apiFetch( { path: path( 'jobs' ) } )
			.then( setData )
			.catch( ( e ) => setError( errText( e ) ) );
	};
	useEffect( load, [] );
	if ( error ) {
		return <ErrorState message={ error } onRetry={ load } />;
	}
	if ( ! data ) {
		return <LoadingState />;
	}
	return (
		<SectionCard
			id={ `insightweb-group-${ SCHEDULE }` }
			title={ __( 'Schedule', 'insightweb' ) }
			description={ data.note }
		>
			<div className="iw-table-wrap">
				<table className="iw-table">
					<thead>
						<tr>
							<th scope="col">{ __( 'Job', 'insightweb' ) }</th>
							<th scope="col">{ __( 'When', 'insightweb' ) }</th>
							<th scope="col">
								{ __( 'Last run', 'insightweb' ) }
							</th>
							<th scope="col">{ __( 'Status', 'insightweb' ) }</th>
						</tr>
					</thead>
					{ data.groups.map( ( g ) => (
						<tbody key={ g.key }>
							<tr className="iw-table__group">
								<th colSpan="4" scope="colgroup">
									{ g.label }
								</th>
							</tr>
							{ g.rows.map( ( r ) => (
								<tr key={ r.id }>
									<td>{ r.job }</td>
									<td>{ r.when }</td>
									<td>{ r.last }</td>
									<td title={ r.why }>
										<span
											className={ `iw-status iw-status--${
												r.tone || 'none'
											}` }
										>
											{ r.status }
										</span>
									</td>
								</tr>
							) ) }
						</tbody>
					) ) }
				</table>
			</div>
		</SectionCard>
	);
}

/**
 * [A] admin. The service keys (insightweb/v1/keys): each key's state only, never its value. A new value replaces the
 * saved one, an empty box keeps it, "Remove" clears it; a key set in wp-config.php cannot be changed here.
 */
/**
 * @param {Object}   props
 * @param {Function} props.onDirty ( slug, unsaved ) when that changes.
 */
function KeyTest( { k } ) {
	const [ res, setRes ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const run = () => {
		setBusy( true );
		setRes( null );
		apiFetch( {
			path: path( 'keys/test' ),
			method: 'POST',
			data: { id: k.name },
		} )
			.then( ( r ) => setRes( r ) )
			.catch( ( e ) => setRes( { ok: false, message: errText( e ) } ) )
			.finally( () => setBusy( false ) );
	};
	return (
		<div className="iw-keytest">
			<span
				className={ `iw-status iw-status--${
					'' === k.where ? 'none' : 'ok'
				}` }
			>
				{ '' === k.where
					? __( 'Not set', 'insightweb' )
					: __( 'Saved', 'insightweb' ) }
			</span>
			{ k.usedBy && (
				<span className="iw-keytest__by">
					{ sprintf(
						/* translators: %s: service name. */
						__( 'Used by %s', 'insightweb' ),
						k.usedBy
					) }
				</span>
			) }
			{ k.testable && (
				<Button
					variant="secondary"
					size="small"
					busy={ busy }
					disabled={ busy || '' === k.where }
					onClick={ run }
				>
					{ __( 'Test', 'insightweb' ) }
				</Button>
			) }
			<span aria-live="polite">
				{ res && (
					<span
						className={ `iw-conn__detail iw-conn__detail--${
							res.ok ? 'ok' : 'error'
						}` }
					>
						{ res.message }
					</span>
				) }
			</span>
		</div>
	);
}

function Keys( { onDirty } ) {
	const [ list, setList ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ values, setValues ] = useState( {} );
	const [ clear, setClear ] = useState( {} );
	const [ msg, setMsg ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const load = () => {
		setError( '' );
		apiFetch( { path: path( 'keys' ) } )
			.then( ( r ) => setList( r.keys ) )
			.catch( ( e ) => setError( errText( e ) ) );
	};
	useEffect( load, [] );
	const cleared = Object.keys( clear ).filter( ( k ) => clear[ k ] );
	// A ticked Remove wins, so a value typed for that key is not sent.
	const typed = Object.fromEntries(
		Object.entries( values ).filter(
			( [ k, v ] ) => '' !== v.trim() && ! clear[ k ]
		)
	);
	const dirty = Object.keys( typed ).length > 0 || cleared.length > 0;
	useEffect( () => onDirty( KEYS, dirty ), [ dirty, onDirty ] );
	if ( error ) {
		return <ErrorState message={ error } onRetry={ load } />;
	}
	if ( ! list ) {
		return <LoadingState />;
	}
	const save = () => {
		setBusy( true );
		setMsg( null );
		apiFetch( {
			path: path( 'keys' ),
			method: 'POST',
			data: { keys: typed, clear: cleared },
		} )
			.then( ( r ) => {
				setList( r.keys );
				setValues( {} );
				setClear( {} );
				setMsg( { tone: 'success', text: r.message } );
			} )
			.catch( ( e ) => setMsg( { tone: 'error', text: errText( e ) } ) )
			.finally( () => setBusy( false ) );
	};
	const footer = (
		<>
			<Button
				variant="primary"
				busy={ busy }
				disabled={ ! dirty }
				onClick={ save }
			>
				{ __( 'Save keys', 'insightweb' ) }
			</Button>
			<span aria-live="polite">
				{ msg && 'success' === msg.tone ? msg.text : '' }
			</span>
		</>
	);
	return (
		<SettingsGroup
			id={ `insightweb-group-${ KEYS }` }
			title={ __( 'Keys', 'insightweb' ) }
			footer={ footer }
		>
			{ msg && 'error' === msg.tone && (
				<Notice tone="error" onDismiss={ () => setMsg( null ) }>
					{ msg.text }
				</Notice>
			) }
			<SettingsBlock
				title={ __( 'Service keys', 'insightweb' ) }
				description={ __(
					'Paste a key and save; it is never shown again, only whether it is set. A wp-config.php constant of the same name always wins. Test makes one light call with the saved key and says OK or what went wrong.',
					'insightweb'
				) }
			>
				{ list.map( ( k ) => (
					<div key={ k.name }>
						<SecretField
							label={ k.label }
							help={ k.help }
							isSet={ '' !== k.where }
							stateText={ k.state }
							value={ values[ k.name ] ?? '' }
							disabled={
								'config' === k.where || !! clear[ k.name ]
							}
							onChange={ ( v ) =>
								setValues( ( o ) => ( {
									...o,
									[ k.name ]: v,
								} ) )
							}
						/>
						<KeyTest k={ k } />
						{ 'insightweb' === k.where && (
							<label
								htmlFor={ `insightweb-key-clear-${ k.name }` }
							>
								<input
									id={ `insightweb-key-clear-${ k.name }` }
									type="checkbox"
									checked={ !! clear[ k.name ] }
									onChange={ ( e ) => {
										const on = e.target.checked;
										setClear( ( o ) => ( {
											...o,
											[ k.name ]: on,
										} ) );
									} }
								/>{ ' ' }
								{ sprintf(
									/* translators: %s: key label. */
									__( 'Remove the %s', 'insightweb' ),
									k.label
								) }
							</label>
						) }
					</div>
				) ) }
			</SettingsBlock>
		</SettingsGroup>
	);
}

function Settings() {
	const [ data, setData ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ open, setOpen ] = useState( SERVICES );
	const [ dirty, setDirty ] = useState( {} );
	const markDirty = useCallback(
		( slug, d ) =>
			setDirty( ( o ) =>
				o[ slug ] === d ? o : { ...o, [ slug ]: d }
			),
		[]
	);
	const replaceGroup = useCallback(
		( ng ) =>
			setData( ( d ) => ( {
				...d,
				groups: d.groups.map( ( x ) =>
					x.slug === ng.slug ? ng : x
				),
			} ) ),
		[]
	);
	const load = () => {
		setError( '' );
		apiFetch( { path: path( 'settings' ) } )
			.then( ( r ) => {
				setData( r );
				setOpen( hashGroup( r.groups ) );
			} )
			.catch( ( e ) => setError( errText( e ) ) );
	};
	useEffect( load, [] );
	useEffect( () => {
		const onHash = () => data && setOpen( hashGroup( data.groups ) );
		window.addEventListener( 'hashchange', onHash );
		return () => window.removeEventListener( 'hashchange', onHash );
	}, [ data ] );
	const anyDirty = Object.values( dirty ).some( Boolean );
	useEffect( () => {
		const warn = ( e ) => {
			if ( anyDirty ) {
				e.preventDefault();
				e.returnValue = '';
			}
		};
		window.addEventListener( 'beforeunload', warn );
		return () => window.removeEventListener( 'beforeunload', warn );
	}, [ anyDirty ] );

	if ( error ) {
		return <ErrorState message={ error } onRetry={ load } />;
	}
	if ( ! data ) {
		return (
			<LoadingState
				label={ __( 'Loading the settings…', 'insightweb' ) }
			/>
		);
	}
	const chips = [
		{
			value: SERVICES,
			label: __( 'Connections', 'insightweb' ),
			href: `#${ SERVICES }`,
		},
		{
			value: SCHEDULE,
			label: __( 'Schedule', 'insightweb' ),
			href: `#${ SCHEDULE }`,
		},
		...( app.admin
			? [
					{
						value: KEYS,
						label: __( 'Keys', 'insightweb' ),
						href: `#${ KEYS }`,
					},
				]
			: [] ),
		...data.groups.map( ( g ) => ( {
			value: g.slug,
			label: dirty[ g.slug ] ? `${ g.label } •` : g.label,
			href: `#${ g.slug }`,
		} ) ),
		{
			value: MORE,
			label: __( 'Runs and data', 'insightweb' ),
			href: `#${ MORE }`,
		},
	];
	return (
		<>
			<ChipRow
				label={ __( 'Settings groups', 'insightweb' ) }
				chips={ chips }
				value={ open }
				onChange={ setOpen }
			/>
			{ SERVICES === open && <Connections /> }
			{ SCHEDULE === open && <Schedule /> }
			{ app.admin && (
				<div hidden={ KEYS !== open }>
					<Keys onDirty={ markDirty } />
				</div>
			) }
			{ MORE === open && (
				<SectionCard
					id={ MORE }
					title={ __( 'Runs and data', 'insightweb' ) }
					description={ __(
						'The schedule, Run now, snapshots, imports and Delete data.',
						'insightweb'
					) }
				>
					<PageParts
						parts={ app.more || [] }
						title={ __( 'Runs and data', 'insightweb' ) }
					/>
				</SectionCard>
			) }
			{ data.groups.map( ( g ) => (
				<div key={ g.slug } hidden={ g.slug !== open }>
					<Group
						group={ g }
						onSaved={ replaceGroup }
						onDirty={ markDirty }
					/>
				</div>
			) ) }
		</>
	);
}

/** Keywords or another tab: its own output, part by part. */
function TabScreen() {
	const parts = app.parts || [];
	return (
		<SectionCard id={ app.screen } title={ app.title }>
			{ 0 === parts.length && (
				<p>
					{ __( 'Nothing to show on this tab yet.', 'insightweb' ) }
				</p>
			) }
			<PageParts parts={ parts } title={ app.title } />
		</SectionCard>
	);
}

function App() {
	return (
		<AppShell header={ <Header /> }>
			{ 'settings' === app.screen && <Settings /> }
			{ 'dashboard' === app.screen && <Dashboard /> }
			{ 'settings' !== app.screen && 'dashboard' !== app.screen && (
				<TabScreen />
			) }
		</AppShell>
	);
}

const root = document.getElementById( 'insightweb-app' );
if ( root ) {
	createRoot( root ).render( <App /> );
}
