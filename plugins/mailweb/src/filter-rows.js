/** The same rule as mailweb_logs_filter() in PHP: status, word in to/subject/error/provider, inclusive days. */
export function filterRows( rows, { status = '', s = '', from = '', to = '' } ) {
	const day = /^\d{4}-\d{2}-\d{2}$/;
	const a = day.test( from ) ? `${ from } 00:00:00` : '';
	const b = day.test( to ) ? `${ to } 23:59:59` : '';
	const w = s.toLowerCase();
	return rows.filter( ( r ) => {
		const at = r.at || '';
		if ( status && status !== r.status ) {
			return false;
		}
		if ( ( a && at < a ) || ( b && at > b ) ) {
			return false;
		}
		return ! w || [ r.to, r.subject, r.error, r.provider ].join( ' ' ).toLowerCase().includes( w );
	} );
}
