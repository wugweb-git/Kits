/**
 * Toasts (Radix Toast: announced to screen readers, Escape and F8 work, a close button). Wrap the screen in <ToastRegion> once, then
 * render <Toast open onOpenChange title closeLabel /> where something finished. The caller gives every word.
 */
import * as RadixToast from 'radix-ui/toast';

export function ToastRegion( { children, label } ) {
	return (
		<RadixToast.Provider label={ label } duration={ 5000 }>
			{ children }
			<RadixToast.Viewport className="mailweb-ui-toasts" />
		</RadixToast.Provider>
	);
}

export function Toast( { open, onOpenChange, title, tone = 'success', closeLabel } ) {
	return (
		<RadixToast.Root className={ `mailweb-ui-toast mailweb-ui-toast--${ tone }` } open={ open } onOpenChange={ onOpenChange }>
			<RadixToast.Title className="mailweb-ui-toast__title">{ title }</RadixToast.Title>
			<RadixToast.Close className="mailweb-ui-toast__close" aria-label={ closeLabel }><span aria-hidden="true">×</span></RadixToast.Close>
		</RadixToast.Root>
	);
}
