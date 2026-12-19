/** A "more actions" menu for a table row (Radix DropdownMenu: arrow keys, Escape, typeahead). `items` = [{ label, onSelect, danger }]. */
import * as Menu from 'radix-ui/dropdown-menu';

export function RowActions( { label, items } ) {
	return (
		<Menu.Root>
			<Menu.Trigger asChild>
				<button type="button" className="button button-small kits-ui-rowactions" aria-label={ label }><span aria-hidden="true">⋯</span></button>
			</Menu.Trigger>
			<Menu.Portal>
				<Menu.Content className="kits-ui-menu" align="end" sideOffset={ 4 }>
					{ items.map( ( item ) => (
						<Menu.Item key={ item.label } className={ `kits-ui-menu__item${ item.danger ? ' kits-ui-menu__item--danger' : '' }` } onSelect={ item.onSelect }>
							{ item.label }
						</Menu.Item>
					) ) }
				</Menu.Content>
			</Menu.Portal>
		</Menu.Root>
	);
}
