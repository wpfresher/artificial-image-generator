/**
 * Keyboard support for a grid of role="radio" buttons: one tab stop, arrow
 * keys move and select by row and column, Enter selects and activates.
 */

const radios = ( group ) =>
	Array.from( group.querySelectorAll( '[role="radio"]:not(:disabled)' ) );

const columns = ( items ) => {
	const top = items[ 0 ].offsetTop;
	const count = items.findIndex( ( item ) => item.offsetTop !== top );
	return count === -1 ? items.length : count;
};

/**
 * Key handler for the radiogroup element.
 *
 * @param {(index: number) => void} onActivate Called with the focused radio's index on Enter.
 * @return {(event: KeyboardEvent) => void} onKeyDown handler.
 */
export function radioGridKeyDown( onActivate ) {
	return ( evt ) => {
		const items = radios( evt.currentTarget );
		const index = items.indexOf( evt.target );
		if ( index === -1 ) {
			return;
		}

		if ( evt.key === 'Enter' ) {
			evt.preventDefault();
			items[ index ].click();
			if ( onActivate ) {
				onActivate( index );
			}
			return;
		}

		const cols = columns( items );
		const moves = {
			ArrowRight: 1,
			ArrowLeft: -1,
			ArrowDown: cols,
			ArrowUp: -cols,
			Home: -index,
			End: items.length - 1 - index,
		};
		if ( ! ( evt.key in moves ) ) {
			return;
		}

		evt.preventDefault();
		const next =
			items[
				Math.min(
					items.length - 1,
					Math.max( 0, index + moves[ evt.key ] )
				)
			];
		next.focus();
		next.click();
	};
}

/**
 * tabIndex for a radio in the grid: the selected one, or the first when none is.
 *
 * @param {boolean} isSelected  Whether this radio is selected.
 * @param {boolean} hasSelected Whether any radio in the group is selected.
 * @param {number}  index       Position in the group.
 * @return {number} 0 or -1.
 */
export function radioTabIndex( isSelected, hasSelected, index ) {
	return isSelected || ( ! hasSelected && index === 0 ) ? 0 : -1;
}
