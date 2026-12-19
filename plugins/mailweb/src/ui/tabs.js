/** Tabs (Radix Tabs: arrow keys move, panels are labelled). `tabs` = [{ value, label, content }]. */
import * as RadixTabs from 'radix-ui/tabs';

export function Tabs( { tabs, defaultValue, label } ) {
	return (
		<RadixTabs.Root className="mailweb-ui-tabs" defaultValue={ defaultValue || tabs[ 0 ]?.value }>
			<RadixTabs.List className="mailweb-ui-tabs__list" aria-label={ label }>
				{ tabs.map( ( t ) => <RadixTabs.Trigger key={ t.value } value={ t.value } className="mailweb-ui-tabs__tab">{ t.label }</RadixTabs.Trigger> ) }
			</RadixTabs.List>
			{ tabs.map( ( t ) => <RadixTabs.Content key={ t.value } value={ t.value } className="mailweb-ui-tabs__panel">{ t.content }</RadixTabs.Content> ) }
		</RadixTabs.Root>
	);
}
