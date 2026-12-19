/**
 * The Transport screen's "Copy from" picker, as a Radix Select. The server prints a native <select> first, so the form works
 * without JavaScript; this replaces it when the script runs. Radix's hidden input keeps the field name, so the form posts the same.
 */
import { createElement, createRoot, useState } from '@wordpress/element';
import * as Select from '@radix-ui/react-select';

function TransportSource( { options, initial, id } ) {
	const [ value, setValue ] = useState( initial );
	return createElement(
		Select.Root,
		{ name: 'source', value, onValueChange: setValue },
		createElement(
			Select.Trigger,
			{ id, className: 'rankweb-select__trigger' },
			createElement( Select.Value ),
			createElement( Select.Icon, { className: 'rankweb-select__icon', 'aria-hidden': 'true' }, '▾' )
		),
		createElement(
			Select.Portal,
			null,
			createElement(
				Select.Content,
				{ className: 'rankweb-select__content', position: 'popper' },
				createElement(
					Select.Viewport,
					null,
					options.map( ( o ) =>
						createElement(
							Select.Item,
							{ key: o.value, value: o.value, className: 'rankweb-select__item' },
							createElement( Select.ItemText, null, o.logo ? createElement( 'img', { src: o.logo, alt: '', width: 20, height: 20, className: 'rankweb-select__logo' } ) : null, o.label )
						)
					)
				)
			)
		)
	);
}

const native = document.getElementById( 'rankweb-transport-source' );
if ( native && 'SELECT' === native.tagName ) {
	const options = Array.from( native.options ).map( ( o ) => ( { value: o.value, label: o.text, logo: o.getAttribute( 'data-logo' ) || '' } ) );
	const mount = document.createElement( 'div' );
	mount.className = 'rankweb-select';
	native.parentNode.insertBefore( mount, native );
	native.remove();
	createRoot( mount ).render(
		createElement( TransportSource, { options, initial: native.value || ( options[ 0 ] ? options[ 0 ].value : '' ), id: 'rankweb-transport-source' } )
	);
}
