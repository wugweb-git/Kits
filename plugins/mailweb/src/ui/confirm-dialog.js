/**
 * Ask before something that cannot be undone (Radix AlertDialog: focus is trapped, Escape cancels, the action is a real button).
 * The caller gives the words; the package has none.
 */
import * as AlertDialog from 'radix-ui/alert-dialog';

/**
 * @param {Object}   props
 * @param {boolean}  props.open
 * @param {Function} props.onOpenChange
 * @param {string}   props.title        What is about to happen ("Delete this log?").
 * @param {string}   props.description  What it affects and whether it can be undone.
 * @param {string}   props.confirmLabel
 * @param {string}   props.cancelLabel
 * @param {Function} props.onConfirm
 */
export function ConfirmDialog( { open, onOpenChange, title, description, confirmLabel, cancelLabel, onConfirm } ) {
	return (
		<AlertDialog.Root open={ open } onOpenChange={ onOpenChange }>
			<AlertDialog.Portal>
				<AlertDialog.Overlay className="mailweb-ui-dialog__overlay" />
				<AlertDialog.Content className="mailweb-ui-dialog">
					<AlertDialog.Title className="mailweb-ui-dialog__title">{ title }</AlertDialog.Title>
					<AlertDialog.Description className="mailweb-ui-dialog__text">{ description }</AlertDialog.Description>
					<div className="mailweb-ui-dialog__actions">
						<AlertDialog.Cancel asChild><button type="button" className="button">{ cancelLabel }</button></AlertDialog.Cancel>
						<AlertDialog.Action asChild><button type="button" className="button button-primary" onClick={ onConfirm }>{ confirmLabel }</button></AlertDialog.Action>
					</div>
				</AlertDialog.Content>
			</AlertDialog.Portal>
		</AlertDialog.Root>
	);
}
