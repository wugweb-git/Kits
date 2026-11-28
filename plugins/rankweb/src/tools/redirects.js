/**
 * RankWeb → Redirect tools, native. One list at a time: with Rank Math's Redirections on, the list is Rank Math's (this
 * screen says so, and imports, exports, shows its 404 log and writes .htaccess from it); without Rank Math, RankWeb keeps
 * the list and this screen edits it (add, edit, switch on or off, delete, search, pages) and shows RankWeb's own 404 log.
 *
 * GET rankweb/v1/redirects, redirects/items, redirects/404; POST/DELETE redirects/items[/id][/active], redirects/404/purge,
 * redirects/404/redirect; POST redirects/import (multipart: rankweb_csv and apply) and redirects/htaccess ({ confirm, remove }:
 * the server refuses without confirm, whatever this screen does). The exports are downloads: links to the nonce'd
 * admin-post addresses the server gives.
 */
import { useCallback, useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';
import {
	Button,
	ConfirmButton,
	DataList,
	ErrorState,
	Field,
	LoadingState,
	Notice,
	SectionCard,
	Select,
} from '@kits/shell'; // eslint-disable-line import/no-unresolved -- Kits Core's shell script (window.kits.shell), mapped in webpack.config.js
import { DryThenApply, Report, errText, num, path, useRun } from './common';

/**
 * Import a redirects CSV: pick a file, dry run, then add the redirects.
 *
 * @param {Object} props
 * @param {Object} props.info GET redirects.
 */
function Import( { info } ) {
	const [ file, setFile ] = useState( null );
	const [ pick, setPick ] = useState( 0 ); // a new key for the file input when the report is closed
	const run = useRun();
	const start = ( apply ) => {
		const body = new FormData();
		body.append( 'rankweb_csv', file );
		body.append( 'apply', apply ? '1' : '0' );
		return apiFetch( {
			path: path( 'redirects/import' ),
			method: 'POST',
			body,
		} );
	};
	return (
		<SectionCard
			id="redirects-import"
			title={ __( 'Export and import', 'rankweb' ) }
			description={ __(
				'Import a CSV with a “source” column, and target, code (301, 302, 307, 308, 410, 451), comparison (exact or regex) and category (a label of your own; it stays in RankWeb). Rows are added to the list in use. The dry run reports what would be added and writes nothing.',
				'rankweb'
			) }
			actions={
				<>
					<Button href={ info.export.redirects }>
						{ __( 'Export redirects CSV', 'rankweb' ) }
					</Button>
					<Button href={ info.export.log404 }>
						{ __( 'Export 404 log CSV', 'rankweb' ) }
					</Button>
				</>
			}
		>
			{ info.categories.length > 0 && (
				<p>
					{ __( 'Categories in the CSV:', 'rankweb' ) }{ ' ' }
					{ info.categories
						.map( ( c ) => `${ c.name } (${ num( c.count ) })` )
						.join( ', ' ) }
				</p>
			) }
			<Field
				label={ __( 'CSV file', 'rankweb' ) }
				render={ ( id ) => (
					<input
						key={ pick }
						id={ id }
						type="file"
						accept=".csv,text/csv"
						onChange={ ( e ) => {
							run.clear();
							setFile( e.target.files[ 0 ] || null );
						} }
					/>
				) }
			/>
			{ run.error && <Notice tone="error">{ run.error }</Notice> }
			{ run.report && (
				<Report
					report={ run.report }
					noun={ __( 'redirects', 'rankweb' ) }
					line={ ( c ) => c }
					onClose={ () => {
						run.clear();
						setPick( pick + 1 );
						setFile( null );
					} }
				/>
			) }
			<DryThenApply
				run={ run }
				noun={ __( 'redirects', 'rankweb' ) }
				start={ start }
				dryText={ __( 'Dry run', 'rankweb' ) }
				disabled={ ! file }
			/>
		</SectionCard>
	);
}

const CODES = () => [
	{ value: '301', label: __( '301 Moved permanently', 'rankweb' ) },
	{ value: '302', label: __( '302 Found (temporary)', 'rankweb' ) },
	{ value: '307', label: __( '307 Temporary (same method)', 'rankweb' ) },
	{ value: '308', label: __( '308 Permanent (same method)', 'rankweb' ) },
	{ value: '410', label: __( '410 Gone (no destination)', 'rankweb' ) },
	{
		value: '451',
		label: __( '451 Unavailable for legal reasons', 'rankweb' ),
	},
];

const BLANK = {
	source: '',
	match_type: 'exact',
	destination: '',
	status_code: '301',
	active: true,
};

/**
 * One redirect, to add or to change. The server checks every field again; its reasons are shown as they come.
 *
 * @param {Object}   props
 * @param {Object}   props.initial  The redirect (id when it exists) or BLANK.
 * @param {Function} props.onSaved  Called after a save.
 * @param {Function} props.onCancel Close the form.
 */
function RuleForm( { initial, onSaved, onCancel } ) {
	const [ v, setV ] = useState( {
		...initial,
		status_code: String( initial.status_code ),
	} );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const set = ( part ) => setV( ( o ) => ( { ...o, ...part } ) );
	const gone = [ '410', '451' ].includes( v.status_code );
	const save = () => {
		setBusy( true );
		setError( '' );
		apiFetch( {
			path: path(
				initial.id
					? `redirects/items/${ initial.id }`
					: 'redirects/items'
			),
			method: 'POST',
			data: {
				source: v.source,
				match_type: v.match_type,
				destination: gone ? '' : v.destination,
				status_code: Number( v.status_code ),
				active: !! v.active,
			},
		} )
			.then( onSaved )
			.catch( ( e ) => setError( errText( e ) ) )
			.finally( () => setBusy( false ) );
	};
	return (
		<div className="kits-shell-card__body">
			{ error && <Notice tone="error">{ error }</Notice> }
			<Field
				label={ __( 'Source', 'rankweb' ) }
				help={ __(
					'A path on this site (/old-page/, with ?id=5 to match one query), or with “Regular expression” a pattern such as ^news/(.*)$ (matched without the first slash).',
					'rankweb'
				) }
				render={ ( id, helpId ) => (
					<input
						id={ id }
						type="text"
						className="large-text code"
						maxLength={ 500 }
						value={ v.source }
						aria-describedby={ helpId }
						onChange={ ( e ) => set( { source: e.target.value } ) }
					/>
				) }
			/>
			<Field
				label={ __( 'Match', 'rankweb' ) }
				render={ ( id ) => (
					<Select
						id={ id }
						value={ v.match_type }
						options={ [
							{
								value: 'exact',
								label: __(
									'Exact path (ignores the trailing slash and case)',
									'rankweb'
								),
							},
							{
								value: 'regex',
								label: __( 'Regular expression', 'rankweb' ),
							},
						] }
						onChange={ ( kind ) => set( { match_type: kind } ) }
					/>
				) }
			/>
			<Field
				label={ __( 'Status', 'rankweb' ) }
				render={ ( id ) => (
					<Select
						id={ id }
						value={ v.status_code }
						options={ CODES() }
						onChange={ ( status ) =>
							set( { status_code: status } )
						}
					/>
				) }
			/>
			{ ! gone && (
				<Field
					label={ __( 'Destination', 'rankweb' ) }
					help={ __(
						'A path on this site (/new-page/) or a full address on this site or an allowed host. With a pattern, $1 is the first captured part.',
						'rankweb'
					) }
					render={ ( id, helpId ) => (
						<input
							id={ id }
							type="text"
							className="large-text code"
							maxLength={ 2000 }
							value={ v.destination }
							aria-describedby={ helpId }
							onChange={ ( e ) =>
								set( { destination: e.target.value } )
							}
						/>
					) }
				/>
			) }
			<label htmlFor="rankweb-redirect-active">
				<input
					id="rankweb-redirect-active"
					type="checkbox"
					checked={ !! v.active }
					onChange={ ( e ) => set( { active: e.target.checked } ) }
				/>{ ' ' }
				{ __( 'Active', 'rankweb' ) }
			</label>
			<div className="kits-shell-card__actions">
				<Button
					variant="primary"
					busy={ busy }
					disabled={ ! v.source }
					onClick={ save }
				>
					{ initial.id
						? __( 'Save the redirect', 'rankweb' )
						: __( 'Add the redirect', 'rankweb' ) }
				</Button>
				<Button onClick={ onCancel }>
					{ __( 'Cancel', 'rankweb' ) }
				</Button>
			</div>
		</div>
	);
}

const FIRST = {
	search: '',
	status: 'all',
	orderby: 'id',
	order: 'desc',
	page: 1,
};

/** RankWeb's own list: search, pages, add, edit, switch on or off, delete. Only when Rank Math's list is not in use. */
function Rules() {
	const [ q, setQ ] = useState( FIRST );
	const [ data, setData ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ loading, setLoading ] = useState( true );
	const [ form, setForm ] = useState( null );
	const [ msg, setMsg ] = useState( null );
	const load = useCallback( () => {
		setLoading( true );
		setError( '' );
		apiFetch( { path: path( 'redirects/items', q ) } )
			.then( setData )
			.catch( ( e ) => setError( errText( e ) ) )
			.finally( () => setLoading( false ) );
	}, [ q ] );
	useEffect( load, [ load ] );
	const set = ( part ) => setQ( ( o ) => ( { ...o, page: 1, ...part } ) );
	const call = ( route, method, data2 ) =>
		apiFetch( { path: path( route ), method, data: data2 } )
			.catch( ( e ) => setMsg( { tone: 'error', text: errText( e ) } ) )
			.finally( load );
	return (
		<SectionCard
			id="redirects-list"
			title={ __( 'Redirects', 'rankweb' ) }
			description={ __(
				'Rank Math is not active, so RankWeb keeps this list and serves it: an exact path first, then patterns; a chain is followed to its end; a loop gets no redirect. Hits count each time a redirect answered.',
				'rankweb'
			) }
			actions={
				<Button variant="primary" onClick={ () => setForm( BLANK ) }>
					{ __( 'Add a redirect', 'rankweb' ) }
				</Button>
			}
		>
			{ msg && (
				<Notice tone={ msg.tone } onDismiss={ () => setMsg( null ) }>
					{ msg.text }
				</Notice>
			) }
			{ form && (
				<RuleForm
					key={ form.id || 'new' }
					initial={ form }
					onCancel={ () => setForm( null ) }
					onSaved={ () => {
						setForm( null );
						setMsg( {
							tone: 'success',
							text: __( 'Saved.', 'rankweb' ),
						} );
						load();
					} }
				/>
			) }
			<DataList
				label={ __( 'Redirects', 'rankweb' ) }
				columns={ [
					{
						key: 'source',
						label: __( 'Source', 'rankweb' ),
						sortable: true,
						primary: true,
						render: ( r ) => (
							<code>
								{ r.source }
								{ 'regex' === r.match_type ? ' (regex)' : '' }
							</code>
						),
					},
					{
						key: 'destination',
						label: __( 'Destination', 'rankweb' ),
						render: ( r ) =>
							r.destination ? (
								<code>{ r.destination }</code>
							) : (
								'–'
							),
					},
					{
						key: 'status_code',
						label: __( 'Status', 'rankweb' ),
						render: ( r ) => r.status_code,
					},
					{
						key: 'hits',
						label: __( 'Hits', 'rankweb' ),
						sortable: true,
						render: ( r ) => num( r.hits ),
					},
					{
						key: 'last_hit',
						label: __( 'Last hit', 'rankweb' ),
						sortable: true,
						render: ( r ) => r.last_hit || '–',
					},
					{
						key: 'active',
						label: __( 'Active', 'rankweb' ),
						render: ( r ) => (
							<input
								type="checkbox"
								aria-label={ sprintf(
									/* translators: %s: a redirect's source. */
									__( 'Active: %s', 'rankweb' ),
									r.source
								) }
								checked={ !! r.active }
								onChange={ ( e ) =>
									call(
										`redirects/items/${ r.id }/active`,
										'POST',
										{ active: e.target.checked }
									)
								}
							/>
						),
					},
					{
						key: 'delete',
						label: __( 'Delete', 'rankweb' ),
						render: ( r ) => (
							<ConfirmButton
								label={ __( 'Delete', 'rankweb' ) }
								/* translators: %d: number of redirects (always 1). */
								question={ __(
									'Delete this redirect (%d)? This cannot be undone.',
									'rankweb'
								) }
								count={ 1 }
								tone="error"
								onConfirm={ () =>
									call(
										`redirects/items/${ r.id }`,
										'DELETE'
									)
								}
							/>
						),
					},
				] }
				rows={ data?.items || [] }
				total={ data?.total || 0 }
				page={ data?.page || 1 }
				pages={ data?.pages || 1 }
				onPage={ ( page ) => setQ( ( o ) => ( { ...o, page } ) ) }
				search={ q.search }
				onSearch={ ( search ) => set( { search } ) }
				searchOnEnter
				searchLabel={ __(
					'Search sources and destinations',
					'rankweb'
				) }
				filters={ [
					{
						key: 'status',
						label: __( 'Status', 'rankweb' ),
						options: [
							{ value: '', label: __( 'All', 'rankweb' ) },
							{
								value: 'active',
								label: __( 'Active', 'rankweb' ),
							},
							{
								value: 'inactive',
								label: __( 'Inactive', 'rankweb' ),
							},
						],
						value: 'all' === q.status ? '' : q.status,
					},
				] }
				onFilter={ ( key, value ) =>
					set( { [ key ]: value || 'all' } )
				}
				sort={ { key: q.orderby, dir: q.order } }
				onSort={ ( orderby, order ) => set( { orderby, order } ) }
				rowActions={ ( r ) => [
					{
						icon: 'edit',
						label: __( 'Edit', 'rankweb' ),
						onClick: () => setForm( r ),
					},
				] }
				loading={ loading && ! data }
				error={ error }
				onRetry={ load }
				emptyTitle={ __( 'No redirects yet.', 'rankweb' ) }
			/>
		</SectionCard>
	);
}

/**
 * The 404 log: Rank Math's when it is the list in use, otherwise RankWeb's own (paths and counts only). RankWeb's log
 * can be emptied (a confirm) and a path in it becomes a redirect from here.
 *
 * @param {Object} props
 * @param {Object} props.info GET redirects.
 */
function Log404( { info } ) {
	const [ log, setLog ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ making, setMaking ] = useState( null );
	const [ msg, setMsg ] = useState( null );
	const [ dest, setDest ] = useState( '' );
	const [ code, setCode ] = useState( '301' );
	const [ busy, setBusy ] = useState( false );
	const native = 'native' === info.store;
	const load = useCallback( () => {
		setError( '' );
		apiFetch( { path: path( 'redirects/404' ) } )
			.then( setLog )
			.catch( ( e ) => setError( errText( e ) ) );
	}, [] );
	useEffect( load, [ load ] );
	const purge = () => {
		setBusy( true );
		apiFetch( { path: path( 'redirects/404/purge' ), method: 'POST' } )
			.then( () =>
				setMsg( {
					tone: 'success',
					text: __( 'The 404 log is empty.', 'rankweb' ),
				} )
			)
			.catch( ( e ) => setMsg( { tone: 'error', text: errText( e ) } ) )
			.finally( () => {
				setBusy( false );
				load();
			} );
	};
	const create = () => {
		setBusy( true );
		apiFetch( {
			path: path( 'redirects/404/redirect' ),
			method: 'POST',
			data: {
				path: making,
				destination: [ '410', '451' ].includes( code ) ? '' : dest,
				status_code: Number( code ),
			},
		} )
			.then( () => {
				setMsg( {
					tone: 'success',
					text: __(
						'The redirect was added and the path left the log.',
						'rankweb'
					),
				} );
				setMaking( null );
				setDest( '' );
				load();
			} )
			.catch( ( e ) => setMsg( { tone: 'error', text: errText( e ) } ) )
			.finally( () => setBusy( false ) );
	};
	let body;
	if ( error ) {
		body = <ErrorState message={ error } onRetry={ load } />;
	} else if ( ! log ) {
		body = <LoadingState />;
	} else {
		body = (
			<>
				{ native && ! log.enabled && (
					<Notice tone="info">
						{ __(
							'The 404 log is off, so nothing new is logged. Turn it on in RankWeb → Settings → Redirect tools. It keeps the path and a count only: no visitor address, browser or referrer.',
							'rankweb'
						) }
					</Notice>
				) }
				{ making && (
					<div className="kits-shell-card__body">
						<p>
							{ sprintf(
								/* translators: %s: a missing address. */
								__( 'Redirect %s', 'rankweb' ),
								making
							) }
						</p>
						<Field
							label={ __( 'Status', 'rankweb' ) }
							render={ ( id ) => (
								<Select
									id={ id }
									value={ code }
									options={ CODES() }
									onChange={ setCode }
								/>
							) }
						/>
						{ ! [ '410', '451' ].includes( code ) && (
							<Field
								label={ __( 'Destination', 'rankweb' ) }
								render={ ( id ) => (
									<input
										id={ id }
										type="text"
										className="large-text code"
										maxLength={ 2000 }
										value={ dest }
										onChange={ ( e ) =>
											setDest( e.target.value )
										}
									/>
								) }
							/>
						) }
						<div className="kits-shell-card__actions">
							<Button
								variant="primary"
								busy={ busy }
								onClick={ create }
							>
								{ __( 'Create the redirect', 'rankweb' ) }
							</Button>
							<Button onClick={ () => setMaking( null ) }>
								{ __( 'Cancel', 'rankweb' ) }
							</Button>
						</div>
					</div>
				) }
				<DataList
					label={ __( 'The most recent 404s', 'rankweb' ) }
					columns={ [
						{
							key: 'uri',
							label: __( 'Address', 'rankweb' ),
							primary: true,
							render: ( r ) => <code>{ r.uri }</code>,
						},
						{
							key: 'hits',
							label: __( 'Hits', 'rankweb' ),
							render: ( r ) => num( r.hits ),
						},
						{
							key: 'last_seen',
							label: __( 'Last seen', 'rankweb' ),
							render: ( r ) => r.last_seen,
						},
						...( native
							? []
							: [
									{
										key: 'referer',
										label: __( 'Came from', 'rankweb' ),
										render: ( r ) => r.referer || '–',
									},
								] ),
					] }
					rows={ log.rows }
					rowKey="uri"
					total={ log.rows.length }
					rowActions={ ( r ) =>
						native
							? [
									{
										icon: 'edit',
										label: __(
											'Create redirect',
											'rankweb'
										),
										onClick: () => {
											setMaking( r.uri );
											setMsg( null );
										},
									},
								]
							: []
					}
					emptyTitle={
						log.exists
							? __( 'No 404s are logged.', 'rankweb' )
							: __(
									'Rank Math keeps no 404 log on this site.',
									'rankweb'
								)
					}
				/>
			</>
		);
	}
	return (
		<SectionCard
			id="redirects-404"
			title={ __( '404 log', 'rankweb' ) }
			description={
				native
					? __(
							'The 100 most recent addresses that answered “not found”. Create a redirect from one, or export the log.',
							'rankweb'
						)
					: __(
							'The 100 most recent addresses that answered “not found”, from Rank Math’s 404 monitor. Export the log for the rest.',
							'rankweb'
						)
			}
			actions={
				native && log && log.rows.length > 0 ? (
					<ConfirmButton
						label={ __( 'Purge the log', 'rankweb' ) }
						/* translators: %d: number of paths in the log. */
						question={ __(
							'Empty the 404 log (%d paths)? This cannot be undone.',
							'rankweb'
						) }
						count={ log.rows.length }
						tone="error"
						busy={ busy }
						onConfirm={ purge }
					/>
				) : undefined
			}
		>
			{ msg && (
				<Notice tone={ msg.tone } onDismiss={ () => setMsg( null ) }>
					{ msg.text }
				</Notice>
			) }
			{ body }
		</SectionCard>
	);
}

/**
 * The .htaccess block: download it, or (when the setting is on and the server reads .htaccess) write or remove it
 * behind a confirm. The confirm is sent as a flag the server checks.
 *
 * @param {Object} props
 * @param {Object} props.info GET redirects.
 */
function Htaccess( { info } ) {
	const [ busy, setBusy ] = useState( false );
	const [ msg, setMsg ] = useState( null );
	const h = info.htaccess;
	const send = ( remove ) => {
		setBusy( true );
		setMsg( null );
		apiFetch( {
			path: path( 'redirects/htaccess' ),
			method: 'POST',
			data: { confirm: true, remove },
		} )
			.then( ( r ) =>
				setMsg(
					r.error
						? { tone: 'error', text: r.error }
						: { tone: 'success', text: r.ok }
				)
			)
			.catch( ( e ) => setMsg( { tone: 'error', text: errText( e ) } ) )
			.finally( () => setBusy( false ) );
	};
	return (
		<SectionCard
			id="redirects-htaccess"
			title={ __( 'Apache .htaccess', 'rankweb' ) }
			description={ sprintf(
				/* translators: %d: number of redirects. */
				__(
					'%d exact redirects can go in .htaccess (regex rules are not written).',
					'rankweb'
				),
				h.count
			) }
			actions={
				<Button href={ info.export.htaccess }>
					{ __( 'Download the .htaccess block', 'rankweb' ) }
				</Button>
			}
		>
			{ msg && (
				<Notice tone={ msg.tone } onDismiss={ () => setMsg( null ) }>
					{ msg.text }
				</Notice>
			) }
			{ h.can ? (
				<div className="kits-shell-card__actions">
					<ConfirmButton
						label={ __( 'Write to .htaccess now', 'rankweb' ) }
						/* translators: %d: number of redirects. */
						question={ __(
							'Edit .htaccess? RankWeb writes %d exact redirects between its own markers. A backup is made first (.htaccess.rankweb-bak).',
							'rankweb'
						) }
						count={ h.count }
						tone="error"
						busy={ busy }
						onConfirm={ () => send( false ) }
					/>
					<ConfirmButton
						label={ __( 'Remove the block', 'rankweb' ) }
						/* translators: %d: number of blocks (always 1). */
						question={ __(
							'Edit .htaccess? RankWeb’s block is removed (%d block). A backup is made first.',
							'rankweb'
						) }
						count={ 1 }
						tone="error"
						busy={ busy }
						onConfirm={ () => send( true ) }
					/>
				</div>
			) : (
				<p className="kits-shell-field__help">
					{ __(
						'Writing to .htaccess is off, or this server is not Apache or LiteSpeed. Turn it on in RankWeb → Settings → Redirect tools. The downloaded block can be pasted by hand.',
						'rankweb'
					) }
				</p>
			) }
		</SectionCard>
	);
}

export function Redirects() {
	const [ info, setInfo ] = useState( null );
	const [ error, setError ] = useState( '' );
	const load = () => {
		setError( '' );
		apiFetch( { path: path( 'redirects' ) } )
			.then( setInfo )
			.catch( ( e ) => setError( errText( e ) ) );
	};
	useEffect( load, [] );
	if ( error ) {
		return <ErrorState message={ error } onRetry={ load } />;
	}
	if ( ! info ) {
		return <LoadingState />;
	}
	const native = 'native' === info.store;
	return (
		<>
			<Notice tone="info">
				{ native
					? __(
							'Using RankWeb’s own list. Rank Math is not active, so RankWeb stores the redirects, serves them and keeps the 404 log.',
							'rankweb'
						)
					: __(
							'Using Rank Math’s list. Add, edit and delete redirects in Rank Math → Redirections; the import here adds to that list.',
							'rankweb'
						) }
			</Notice>
			{ native && info.hosts.length > 0 && (
				<p className="kits-shell-field__help">
					{ __( 'Other sites a redirect may lead to:', 'rankweb' ) }{ ' ' }
					{ info.hosts.join( ', ' ) }
				</p>
			) }
			{ native && <Rules /> }
			<Import info={ info } />
			<Log404 info={ info } />
			<Htaccess info={ info } />
		</>
	);
}
