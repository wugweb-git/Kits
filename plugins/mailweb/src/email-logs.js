/**
 * Email Logs on the shared Kits UI: the rows come from GET /mailweb/v1/logs, are narrowed by the same status, word and date
 * filters the page's form sends (read from the address), and are shown in a sortable, paged table. The PHP table inside the
 * root stays as the fallback and is replaced when this runs.
 */
import { createRoot, useEffect, useMemo, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';
import { DataTable, Pill, HelpTip } from './ui';
import { filterRows } from './filter-rows';

const cfg = window.mailwebLogs || {};

function Resend( { row, onDone } ) {
	const [ busy, setBusy ] = useState( false );
	const [ note, setNote ] = useState( '' );
	if ( ! row.can_resend ) {
		return null;
	}
	const go = async () => {
		setBusy( true );
		try {
			const res = await apiFetch( { path: '/mailweb/v1/queue/resend', method: 'POST', data: { id: row.queue_id } } );
			setNote( res.requeued ? __( 'Put back in the queue.', 'mailweb' ) : __( 'Not resent: it is no longer waiting to be retried.', 'mailweb' ) );
			if ( res.requeued ) {
				onDone( row );
			}
		} catch ( e ) {
			setNote( __( 'Could not resend. Reload the page and try again.', 'mailweb' ) );
		}
		setBusy( false );
	};
	return (
		<>
			<button type="button" className="button button-small" onClick={ go } disabled={ busy } aria-label={ sprintf( /* translators: %s: the email's subject. */ __( 'Resend: %s', 'mailweb' ), row.subject ) }>
				{ __( 'Resend', 'mailweb' ) }
			</button>
			<span role="status" className="mailweb-ui-note">{ note }</span>
		</>
	);
}

function Logs() {
	const [ rows, setRows ] = useState( null );
	const [ failed, setFailed ] = useState( false );
	useEffect( () => {
		apiFetch( { path: '/mailweb/v1/logs?limit=200' } ).then( ( r ) => setRows( r.logs || [] ) ).catch( () => setFailed( true ) );
	}, [] );
	const shown = useMemo( () => filterRows( rows || [], cfg.query || {} ), [ rows ] );
	const gone = ( row ) => setRows( ( all ) => all.map( ( r ) => ( r === row ? { ...r, can_resend: false, status: 'queued' } : r ) ) );
	const columns = useMemo(
		() => [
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
			{ id: 'action', header: __( 'Action', 'mailweb' ), enableSorting: false, cell: ( { row } ) => <Resend row={ row.original } onDone={ gone } /> },
		],
		[]
	);
	if ( failed ) {
		return <p role="alert">{ __( 'The log could not be loaded. Reload the page, or check that you are signed in.', 'mailweb' ) }</p>;
	}
	if ( null === rows ) {
		return <p role="status">{ __( 'Loading the log…', 'mailweb' ) }</p>;
	}
	return (
		<>
			<p className="mailweb-ui-count" role="status">
				{ sprintf( /* translators: %d: number of emails. */ __( '%d emails', 'mailweb' ), shown.length ) }{ ' ' }
				<HelpTip label={ __( 'Help: what the log keeps', 'mailweb' ) } text={ __( 'The newest 200 emails. The text of an email is never logged.', 'mailweb' ) } />
			</p>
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
		</>
	);
}

const root = document.getElementById( 'mailweb-logs-root' );
if ( root ) {
	createRoot( root ).render( <Logs /> );
}
