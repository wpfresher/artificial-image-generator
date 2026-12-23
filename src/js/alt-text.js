/**
 * "Write alt text" button in the attachment details of the media window and
 * on the attachment edit screen. The button is printed by PHP, so clicks are
 * handled on the document.
 */
const { __ } = wp.i18n;
const apiFetch = wp.apiFetch;

const FIELDS =
	'[data-setting="alt"] textarea, [data-setting="alt"] input, #attachment_alt';

function show( root, id, alt ) {
	const model = wp.media?.attachment?.( id );

	if ( model?.get( 'id' ) ) {
		model.set( 'alt', alt );
	}

	root.querySelectorAll( FIELDS ).forEach( ( field ) => {
		field.value = alt;
	} );
}

document.addEventListener( 'click', ( event ) => {
	const button = event.target.closest?.( '.aimg-alt-button' );

	if ( ! button || button.disabled ) {
		return;
	}

	event.preventDefault();

	const id = Number( button.dataset.id );
	const root =
		button.closest( '.media-modal, .media-sidebar, #poststuff' ) ||
		document;
	const status = button.parentNode.querySelector( '.aimg-alt-status' );

	button.disabled = true;
	status.textContent = __( 'Writing…', 'artificial-image-generator' );

	apiFetch( {
		path: `/aimg/v1/alt-text/${ id }`,
		method: 'POST',
		data: { replace: button.dataset.replace === '1' },
	} )
		.then( ( response ) => {
			show( root, id, response.alt );
			button.dataset.replace = '1';
			button.textContent = __(
				'Replace alt text',
				'artificial-image-generator'
			);
			status.textContent = __( 'Saved.', 'artificial-image-generator' );
		} )
		.catch( ( error ) => {
			status.textContent = error.message;
		} )
		.finally( () => {
			button.disabled = false;
		} );
} );
