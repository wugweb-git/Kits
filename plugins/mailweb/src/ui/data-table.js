/**
 * A sortable, paged table on TanStack Table. Real <table> markup with scope="col", aria-sort on the sorted header, and Previous/Next
 * buttons. The caller gives columns (TanStack column defs), rows, the page size and the words (so the package has none of its own).
 */
import { useReactTable, getCoreRowModel, getSortedRowModel, getPaginationRowModel, flexRender } from '@tanstack/react-table';
import { useState } from '@wordpress/element';

/**
 * @param {Object}   props
 * @param {Array}    props.columns  TanStack column defs; `meta: { className }` is added to the cell.
 * @param {Array}    props.data     Rows.
 * @param {number}   props.pageSize Rows per page.
 * @param {string}   props.caption  Visible-to-screen-readers table name.
 * @param {Object}   props.words    { previous, next, page(n, total), empty, sortBy(column) }.
 * @param {Array}    [props.initialSort] TanStack sorting state.
 */
export function DataTable( { columns, data, pageSize, caption, words, initialSort = [] } ) {
	const [ sorting, setSorting ] = useState( initialSort );
	const table = useReactTable( {
		columns,
		data,
		state: { sorting },
		onSortingChange: setSorting,
		getCoreRowModel: getCoreRowModel(),
		getSortedRowModel: getSortedRowModel(),
		getPaginationRowModel: getPaginationRowModel(),
		initialState: { pagination: { pageSize } },
	} );
	const pages = table.getPageCount();
	const index = table.getState().pagination.pageIndex;
	if ( ! data.length ) {
		return <p className="mailweb-ui-table__empty">{ words.empty }</p>;
	}
	return (
		<div className="mailweb-ui-table">
			<div className="mailweb-ui-table__scroll">
				<table className="widefat striped mailweb-ui-table__table">
					<caption className="screen-reader-text">{ caption }</caption>
					<thead>
						{ table.getHeaderGroups().map( ( group ) => (
							<tr key={ group.id }>
								{ group.headers.map( ( header ) => {
									const sorted = header.column.getIsSorted();
									const can = header.column.getCanSort();
									return (
										<th key={ header.id } scope="col" aria-sort={ sorted ? ( 'asc' === sorted ? 'ascending' : 'descending' ) : undefined }>
											{ can ? (
												<button type="button" className="mailweb-ui-table__sort" onClick={ header.column.getToggleSortingHandler() } aria-label={ words.sortBy( String( header.column.columnDef.header ) ) }>
													{ flexRender( header.column.columnDef.header, header.getContext() ) }
													<span aria-hidden="true">{ sorted ? ( 'asc' === sorted ? ' ↑' : ' ↓' ) : '' }</span>
												</button>
											) : (
												flexRender( header.column.columnDef.header, header.getContext() )
											) }
										</th>
									);
								} ) }
							</tr>
						) ) }
					</thead>
					<tbody>
						{ table.getRowModel().rows.map( ( row ) => (
							<tr key={ row.id }>
								{ row.getVisibleCells().map( ( cell ) => (
									<td key={ cell.id } className={ cell.column.columnDef.meta?.className }>
										{ flexRender( cell.column.columnDef.cell, cell.getContext() ) }
									</td>
								) ) }
							</tr>
						) ) }
					</tbody>
				</table>
			</div>
			{ pages > 1 && (
				<nav className="mailweb-ui-table__pager" aria-label={ caption }>
					<button type="button" className="button" onClick={ () => table.previousPage() } disabled={ ! table.getCanPreviousPage() }>{ words.previous }</button>
					<span aria-live="polite">{ words.page( index + 1, pages ) }</span>
					<button type="button" className="button" onClick={ () => table.nextPage() } disabled={ ! table.getCanNextPage() }>{ words.next }</button>
				</nav>
			) }
		</div>
	);
}
