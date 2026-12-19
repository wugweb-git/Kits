/**
 * Email Logs on the shared Kits UI: the rows come from GET /mailweb/v1/logs, are narrowed by the same status, word and date
 * filters the page's form sends (read from the address), and are shown in a sortable, paged table. The PHP table inside the
 * root stays as the fallback and is replaced when this runs.
 */
import { createRoot, useEffect, useMemo, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __, _n, sprintf } from '@wordpress/i18n';
import { DataTable, Pill, HelpTip, ConfirmDialog, RowActions, Toast, ToastRegion } from './ui';
import { filterRows } from './filter-rows';

const cfg = window.mailwebLogs || {};

function Logs() {
	const [ rows, setRows ] = useState( null );
	const [ failed, setFailed ] = useState( false );
	useEffect( () => {
		apiFetch( { path: '/mailweb/v1/logs?limit=200' } ).then( ( r ) => setRows( r.logs || [] ) ).catch( () => setFailed( true ) );
	}, [] );
	const shown = useMemo( () => filterRows( rows || [], cfg.query || {} ), [ rows ] );
	const [ selected, setSelected ] = useState( () => new Set() );
	const [ ask, setAsk ] = useState( false );
	const [ toast, setToast ] = useState( { open: false, title: '', tone: 'success' } );
	const say = ( title, tone = 'success' ) => setToast( { open: true, title, tone } );
	const toggle = ( key ) => setSelected( ( s ) => {
		const next = new Set( s );
		next.has( key ) ? next.delete( key ) : next.add( key );
		return next;
	} );
	const allShown = shown.length > 0 && shown.every( ( r ) => selected.has( r.key ) );
	const toggleAll = () => setSelected( allShown ? new Set() : new Set( shown.map( ( r ) => r.key ) ) );
	const picked = ( rows || [] ).filter( ( r ) => selected.has( r.key ) );
	const resendable = picked.filter( ( r ) => r.can_resend );
	const resendOne = async ( row ) => {
		try {
			const res = await apiFetch( { path: '/mailweb/v1/queue/resend', method: 'POST', data: { id: row.queue_id } } );
			if ( res.requeued ) {
				gone( row );
				say( __( 'Put back in the queue.', 'mailweb' ) );
			} else {
				say( __( 'Not resent: it is no longer waiting to be retried.', 'mailweb' ), 'warning' );
			}
		} catch ( e ) {
			say( __( 'Could not resend. Reload the page and try again.', 'mailweb' ), 'error' );
		}
	};
	const removeOne = ( row ) => {
		setSelected( new Set( [ row.key ] ) );
		setAsk( true );
	};
	const resendPicked = async () => {
		let done = 0;
		for ( const row of resendable ) {
			try {
				const res = await apiFetch( { path: '/mailweb/v1/queue/resend', method: 'POST', data: { id: row.queue_id } } );
				if ( res.requeued ) {
					done++;
					gone( row );
				}
			} catch ( e ) {
				break;
			}
		}
		say( sprintf( /* translators: %d: number of emails. */ _n( '%d email put back in the queue.', '%d emails put back in the queue.', done, 'mailweb' ), done ), done ? 'success' : 'warning' );
		setSelected( new Set() );
	};
	const deletePicked = async () => {
		setAsk( false );
		try {
			const res = await apiFetch( { path: '/mailweb/v1/logs/delete', method: 'POST', data: { keys: picked.map( ( r ) => r.key ) } } );
			setRows( ( all ) => all.filter( ( r ) => ! selected.has( r.key ) ) );
			say( sprintf( /* translators: %d: number of log rows. */ _n( '%d row removed from the log.', '%d rows removed from the log.', res.removed, 'mailweb' ), res.removed ) );
			setSelected( new Set() );
		} catch ( e ) {
			say( __( 'Could not remove them. Reload the page and try again.', 'mailweb' ), 'error' );
		}
	};
	const gone = ( row ) => setRows( ( all ) => all.map( ( r ) => ( r === row ? { ...r, can_resend: false, status: 'queued' } : r ) ) );
	const columns = useMemo(
		() => [
			...( cfg.admin
				? [
					{
						id: 'pick',
						enableSorting: false,
						header: () => <input type="checkbox" checked={ allShown } onChange={ toggleAll } aria-label={ __( 'Select all shown emails', 'mailweb' ) } />,
						cell: ( { row } ) => <input type="checkbox" checked={ selected.has( row.original.key ) } onChange={ () => toggle( row.original.key ) } aria-label={ sprintf( /* translators: %s: the email's subject. */ __( 'Select: %s', 'mailweb' ), row.original.subject ) } />,
					},
				]
				: [] ),
			{ accessorKey: 'at', header: __( 'Time (UTC)', 'mailweb' ) },
			{ accessorKey: 'to', header: __( 'To', 'mailweb' ) },
			{ accessorKey: 'subject', header: __( 'Subject', 'mailweb' ) },
			{
				accessorKey: 'status',
				header: __( 'Status', 'mailweb' ),
				cell: ( { getValue } ) => {
					const st = getValue();
					const t = ( cfg.status || {} )[ st ] || { label: st, tone: 'neutral' };
					return (
						<Pill className={ `mailweb-status mailweb-status--${ t.tone } mailweb-status--sm` }>
							{ t.icon ? <span aria-hidden="true" dangerouslySetInnerHTML={ { __html: t.icon } } /> : null } { t.label }
						</Pill>
					);
				},
			},
			{ accessorKey: 'provider', header: __( 'Sent through', 'mailweb' ) },
			{ accessorKey: 'error', header: __( 'Error', 'mailweb' ) },
			{
				id: 'action',
				header: __( 'Action', 'mailweb' ),
				enableSorting: false,
				cell: ( { row } ) => {
					if ( ! cfg.admin ) {
						return null;
					}
					const r = row.original;
					return (
						<RowActions
							label={ sprintf( /* translators: %s: the email's subject. */ __( 'Actions for: %s', 'mailweb' ), r.subject ) }
							items={ [
								...( r.can_resend ? [ { label: __( 'Resend', 'mailweb' ), onSelect: () => resendOne( r ) } ] : [] ),
								{ label: __( 'Remove from log', 'mailweb' ), onSelect: () => removeOne( r ), danger: true },
							] }
						/>
					);
				},
			},
		],
		[ selected, allShown, shown ]
	);
	if ( failed ) {
		return <p role="alert">{ __( 'The log could not be loaded. Reload the page, or check that you are signed in.', 'mailweb' ) }</p>;
	}
	if ( null === rows ) {
		return <p role="status">{ __( 'Loading the log…', 'mailweb' ) }</p>;
	}
	return (
		<ToastRegion label={ __( 'Notifications', 'mailweb' ) }>
			<Toast open={ toast.open } onOpenChange={ ( open ) => setToast( ( t ) => ( { ...t, open } ) ) } title={ toast.title } tone={ toast.tone } closeLabel={ __( 'Close', 'mailweb' ) } />
			<p className="mailweb-ui-count" role="status">
				{ sprintf( /* translators: %d: number of emails. */ _n( '%d email', '%d emails', shown.length, 'mailweb' ), shown.length ) }{ ' ' }
				<HelpTip label={ __( 'Help: what the log keeps', 'mailweb' ) } text={ __( 'The newest 200 emails. The text of an email is never logged.', 'mailweb' ) } />
			</p>
			{ cfg.admin && picked.length > 0 ? (
				<div className="mailweb-ui-bulk" role="group" aria-label={ __( 'Actions for the selected emails', 'mailweb' ) }>
					<span role="status">{ sprintf( /* translators: %d: number of emails. */ __( '%d selected', 'mailweb' ), picked.length ) }</span>
					{ picked.length > 0 ? (
						<>
							<button type="button" className="button button-small" onClick={ resendPicked } disabled={ ! resendable.length }>
								{ sprintf( /* translators: %d: number of emails. */ __( 'Resend %d', 'mailweb' ), resendable.length ) }
							</button>
							<button type="button" className="button button-small" onClick={ () => setAsk( true ) }>{ __( 'Remove from log', 'mailweb' ) }</button>
							<button type="button" className="button-link" onClick={ () => setSelected( new Set() ) }>{ __( 'Clear selection', 'mailweb' ) }</button>
						</>
					) : null }
				</div>
			) : null }
			<ConfirmDialog
				open={ ask }
				onOpenChange={ setAsk }
				title={ sprintf( /* translators: %d: number of emails. */ _n( 'Remove %d email from the log?', 'Remove %d emails from the log?', picked.length, 'mailweb' ), picked.length ) }
				description={ __( 'Only the log lines go. The emails are not unsent, and this cannot be undone.', 'mailweb' ) }
				confirmLabel={ __( 'Remove from log', 'mailweb' ) }
				cancelLabel={ __( 'Cancel', 'mailweb' ) }
				onConfirm={ deletePicked }
			/>
			<DataTable
				columns={ columns }
				data={ shown }
				pageSize={ cfg.perPage || 25 }
				caption={ __( 'Emails the site sent', 'mailweb' ) }
				initialSort={ [ { id: 'at', desc: true } ] }
				words={ {
					previous: __( 'Previous', 'mailweb' ),
					next: __( 'Next', 'mailweb' ),
					page: ( n, total ) => sprintf( /* translators: 1: page, 2: pages. */ __( 'Page %1$d of %2$d', 'mailweb' ), n, total ),
					empty: __( 'No log entries match. Try another word, status or dates.', 'mailweb' ),
					sortBy: ( c ) => sprintf( /* translators: %s: column name. */ __( 'Sort by %s', 'mailweb' ), c ),
				} }
			/>
		</ToastRegion>
	);
}

const root = document.getElementById( 'mailweb-logs-root' );
if ( root ) {
	createRoot( root ).render( <Logs /> );
}
