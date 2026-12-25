/**
 * Optimize Images app. The mount point holds a server-rendered message that stays
 * visible if the app cannot start.
 */
import OptimisePage from './components/OptimisePage';

const { createRoot } = wp.element;

wp.domReady( () => {
	const root = document.getElementById( 'aimg-optimise' );

	if ( root ) {
		createRoot( root ).render( <OptimisePage /> );
	}
} );
