import TemplatesPage from './components/TemplatesPage';

const { createRoot, render } = wp.element;

wp.domReady( () => {
	const root = document.getElementById( 'aimg-templates' );

	if ( ! root ) {
		return;
	}

	if ( createRoot ) {
		createRoot( root ).render( <TemplatesPage /> );
	} else {
		render( <TemplatesPage />, root );
	}
} );
