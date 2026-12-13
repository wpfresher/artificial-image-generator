/**
 * Unsaved Studio work is kept in the browser (localStorage), one draft per
 * template, so a closed tab or a crash doesn't lose it. Saving clears it.
 */
const { useEffect, useState } = wp.element;

const PREFIX = 'aimg-studio-draft-';
const DELAY = 1000;

const keyFor = ( templateId ) => PREFIX + ( templateId || 'new' );

function storage() {
	try {
		return window.localStorage;
	} catch {
		return null;
	}
}

/**
 * The stored draft of a template.
 *
 * @param {number} templateId Template ID, 0 for a new one.
 * @return {Object|null} { title, status, document, time }.
 */
export function readDraft( templateId ) {
	const store = storage();
	try {
		const draft =
			store && JSON.parse( store.getItem( keyFor( templateId ) ) );
		return draft && draft.document ? draft : null;
	} catch {
		return null;
	}
}

/**
 * Forget a template's draft.
 *
 * @param {number} templateId Template ID, 0 for a new one.
 */
export function clearDraft( templateId ) {
	const store = storage();
	if ( store ) {
		store.removeItem( keyFor( templateId ) );
	}
}

/**
 * Keep the draft up to date while there are unsaved changes, and offer the
 * draft found when the Studio opened if it differs from the saved template.
 *
 * @param {Object} state Studio state.
 * @return {Object|null} The draft to offer, or null.
 */
export default function useAutosave( state ) {
	const [ offer ] = useState( () => {
		const draft = readDraft( state.templateId );
		if (
			! draft ||
			( JSON.stringify( draft.document ) ===
				JSON.stringify( state.document ) &&
				draft.title === state.title )
		) {
			clearDraft( state.templateId );
			return null;
		}
		return draft;
	} );

	useEffect( () => {
		if ( ! state.dirty || ! state.document ) {
			return;
		}
		const timer = window.setTimeout( () => {
			const store = storage();
			try {
				if ( store ) {
					store.setItem(
						keyFor( state.templateId ),
						JSON.stringify( {
							title: state.title,
							status: state.status,
							document: state.document,
							time: Date.now(),
						} )
					);
				}
			} catch {
				// Storage full or blocked: the beforeunload warning still protects the work.
			}
		}, DELAY );
		return () => window.clearTimeout( timer );
	}, [
		state.dirty,
		state.document,
		state.title,
		state.status,
		state.templateId,
	] );

	return offer;
}
