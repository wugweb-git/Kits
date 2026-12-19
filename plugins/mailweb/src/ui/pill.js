/** A status chip. The caller's `className` styles it (its own pill classes); without one it gets mailweb-ui-pill mailweb-ui-pill--<tone>. */
export function Pill( { tone = 'neutral', className, children } ) {
	return <span className={ className || `mailweb-ui-pill mailweb-ui-pill--${ tone }` }>{ children }</span>;
}
