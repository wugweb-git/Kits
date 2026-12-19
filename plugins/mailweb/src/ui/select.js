/** A select (Radix Select). Pass the visible `label` (it names the control), `options` = [{ value, label }], `value`, `onValueChange`. */
import * as RadixSelect from 'radix-ui/select';
import { useId } from '@wordpress/element';

export function Select( { label, options, value, onValueChange, placeholder } ) {
	const id = useId();
	return (
		<div className="mailweb-ui-field">
			<label htmlFor={ id } className="mailweb-ui-field__label">{ label }</label>
			<RadixSelect.Root value={ value } onValueChange={ onValueChange }>
				<RadixSelect.Trigger id={ id } className="mailweb-ui-select"><RadixSelect.Value placeholder={ placeholder } /></RadixSelect.Trigger>
				<RadixSelect.Portal>
					<RadixSelect.Content className="mailweb-ui-menu" position="popper" sideOffset={ 4 }>
						<RadixSelect.Viewport>
							{ options.map( ( o ) => <RadixSelect.Item key={ o.value } value={ o.value } className="mailweb-ui-menu__item"><RadixSelect.ItemText>{ o.label }</RadixSelect.ItemText></RadixSelect.Item> ) }
						</RadixSelect.Viewport>
					</RadixSelect.Content>
				</RadixSelect.Portal>
			</RadixSelect.Root>
		</div>
	);
}
