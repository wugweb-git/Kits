// The React Email Logs screen filters the way the PHP page does (mailweb_logs_filter): same rows for the same filters.
import { filterRows } from '../src/filter-rows.js';
let fails = 0;
const t = ( ok, label ) => { console.log( ( ok ? 'ok   ' : 'FAIL ' ) + label ); if ( ! ok ) fails++; };
const rows = [
	{ at: '2026-12-01 09:00:00', to: 'ann@example.org', subject: 'Invoice', status: 'sent', provider: 'smtp', error: '' },
	{ at: '2026-12-05 23:59:59', to: 'bob@example.org', subject: 'Hi', status: 'failed', provider: 'smtp', error: 'Connection timed out' },
	{ at: '2026-12-10 00:00:00', to: 'cy@example.org', subject: 'Hello', status: 'sent', provider: 'wordpress', error: '' },
];
t( filterRows( rows, {} ).length === 3, 'no filter keeps every row' );
t( filterRows( rows, { status: 'sent' } ).length === 2, 'status' );
t( filterRows( rows, { s: 'TIMED OUT' } ).length === 1, 'word, case ignored, found in the error' );
t( filterRows( rows, { from: '2026-12-05', to: '2026-12-10' } ).length === 2, 'dates inclusive' );
t( filterRows( rows, { from: 'nope', to: '2026-13-99x' } ).length === 3, 'a value that is not a date is ignored' );
t( filterRows( rows, { status: 'sent', s: 'bob' } ).length === 0, 'filters combine' );
process.exit( fails ? 1 : 0 );
