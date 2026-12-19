/** An on/off switch with its label (Radix Switch: a real button, role="switch", Space toggles). */
import * as RadixSwitch from 'radix-ui/switch';
import { useId } from '@wordpress/element';

export function Switch( { label, checked, onCheckedChange } ) {
	const id = useId();
	return (
		<div className="mailweb-ui-switchrow">
			<RadixSwitch.Root id={ id } className="mailweb-ui-switch" checked={ checked } onCheckedChange={ onCheckedChange }>
				<RadixSwitch.Thumb className="mailweb-ui-switch__thumb" />
			</RadixSwitch.Root>
			<label htmlFor={ id }>{ label }</label>
		</div>
	);
}
