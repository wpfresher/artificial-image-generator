/**
 * Settings app. The mount point holds a server-rendered message that stays
 * visible if the app cannot start. Mounting waits for domReady so scripts
 * loaded after this one can still add `aimg.settings.tab` filters.
 */
import SettingsPage from './components/SettingsPage';

const { createRoot } = wp.element;
const domReady = wp.domReady;

domReady( () => {
	const root = document.getElementById( 'aimg-settings' );

	if ( root ) {
		createRoot( root ).render( <SettingsPage /> );
	}
} );
