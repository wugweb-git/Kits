/**
 * Layout of RankWeb's small bar charts. The shell's chart stretches its bars over whatever width the drawing has, so one
 * to three data points became a few huge slabs. The drawing is given exactly one slot of room per point, so a bar is
 * always the same width, however few there are; the caption (first and last label) stays under it.
 */

/** Width of one bar's slot, in rem. */
export const SLOT_REM = 3;

/**
 * The width the drawing needs, in rem.
 *
 * @param {number} count Points in the chart.
 * @return {number} At least one slot.
 */
export function chartWidthRem( count ) {
	const n = Number( count );
	return ( Number.isFinite( n ) && n > 1 ? Math.floor( n ) : 1 ) * SLOT_REM;
}
