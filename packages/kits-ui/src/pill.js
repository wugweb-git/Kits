/** A status chip. The caller's `className` styles it (its own pill classes); without one it gets kits-ui-pill kits-ui-pill--<tone>. */
export function Pill( { tone = 'neutral', className, children } ) {
	return <span className={ className || `kits-ui-pill kits-ui-pill--${ tone }` }>{ children }</span>;
}
