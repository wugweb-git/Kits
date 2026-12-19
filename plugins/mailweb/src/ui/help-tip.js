/**
 * A "?" button that shows one short sentence on hover, keyboard focus and tap (Radix Popover, opened on hover and focus too), and
 * names the sentence with aria-describedby on the control it explains.
 */
import * as Popover from 'radix-ui/popover';
import { useState, useId } from '@wordpress/element';

/**
 * @param {Object} props
 * @param {string} props.label  Accessible name of the button, e.g. "Help: Status".
 * @param {string} props.text   The one sentence.
 * @param {string} [props.describes] id of the control this explains; it gets aria-describedby by the caller via `id`.
 * @param {string} [props.id]   id for the sentence, so the control can point at it with aria-describedby.
 */
export function HelpTip( { label, text, id } ) {
	const auto = useId();
	const tipId = id || `mailweb-ui-tip-${ auto }`;
	const [ open, setOpen ] = useState( false );
	return (
		<Popover.Root open={ open } onOpenChange={ setOpen }>
			<Popover.Trigger asChild>
				<button
					type="button"
					className="mailweb-ui-help"
					aria-label={ label }
					aria-describedby={ tipId }
					onMouseEnter={ () => setOpen( true ) }
					onMouseLeave={ () => setOpen( false ) }
					onFocus={ () => setOpen( true ) }
					onBlur={ () => setOpen( false ) }
				>
					<span aria-hidden="true">?</span>
				</button>
			</Popover.Trigger>
			<Popover.Portal>
				<Popover.Content className="mailweb-ui-help__content" id={ tipId } role="tooltip" sideOffset={ 6 } onOpenAutoFocus={ ( e ) => e.preventDefault() }>
					{ text }
					<Popover.Arrow className="mailweb-ui-help__arrow" />
				</Popover.Content>
			</Popover.Portal>
		</Popover.Root>
	);
}
