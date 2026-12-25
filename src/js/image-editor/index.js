/**
 * Image editor: opens from the button in an image's details in the media window and on
 * the attachment edit screen. The button is printed by PHP, so clicks are handled on
 * the document.
 */
import EditModal from './EditModal';

const { createRoot, render, unmountComponentAtNode } = wp.element;

function refresh( image ) {
	const model = wp.media?.attachment?.( image.id );

	if ( model?.get( 'id' ) ) {
		model.fetch().done( () => {
			// The details window of the grid view does not follow changes to the file.
			const frame = wp.media.frames?.edit;

			if ( frame?.rerender && frame.model?.get( 'id' ) === image.id ) {
				frame.rerender( frame.model );
			}
		} );
	}

	document
		.querySelectorAll( `#thumbnail-head-${ image.id } img` )
		.forEach( ( img ) => {
			img.removeAttribute( 'srcset' );
			img.src = image.url;
		} );
}

function open( id ) {
	const node = document.createElement( 'div' );
	const root = createRoot ? createRoot( node ) : null;

	document.body.appendChild( node );

	const close = () => {
		if ( root ) {
			root.unmount();
		} else {
			unmountComponentAtNode( node );
		}
		node.remove();
	};
	const modal = <EditModal id={ id } onClose={ close } onSave={ refresh } />;

	if ( root ) {
		root.render( modal );
	} else {
		render( modal, node );
	}
}

document.addEventListener( 'click', ( event ) => {
	const button = event.target.closest?.( '.aimg-edit-button' );

	if ( button ) {
		event.preventDefault();
		open( Number( button.dataset.id ) );
	}
} );
