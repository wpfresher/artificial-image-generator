/**
 * End-to-end tests: `npm run test:e2e`.
 *
 * By default they run against a throwaway WordPress Playground site with this
 * plugin mounted. Playground's FreeType draws no text, so the canvas/GD parity
 * test needs a real site: set AIMG_E2E_URL (and AIMG_E2E_USER / AIMG_E2E_PASSWORD),
 * as CI does. AIMG_E2E_CHANNEL=chrome uses an installed Chrome.
 */
const { defineConfig } = require( '@playwright/test' );
const path = require( 'path' );

const root = path.resolve( __dirname, '../..' );
const port = process.env.AIMG_E2E_PORT || 9400;
const external = process.env.AIMG_E2E_URL;

module.exports = defineConfig( {
	testDir: './specs',
	outputDir: './test-results',
	timeout: 90_000,
	workers: 1,
	retries: process.env.CI ? 1 : 0,
	reporter: process.env.CI ? [ [ 'list' ], [ 'github' ] ] : 'list',
	globalSetup: require.resolve( './global-setup' ),
	use: {
		baseURL: external || `http://127.0.0.1:${ port }`,
		channel: process.env.AIMG_E2E_CHANNEL || undefined,
		storageState: external
			? path.join( __dirname, '.auth.json' )
			: undefined,
		viewport: { width: 1440, height: 900 },
		trace: 'retain-on-failure',
	},
	webServer: external
		? undefined
		: {
				command: `npx wp-playground-cli server --port=${ port } --mount-dir "${ root }" /wordpress/wp-content/plugins/artificial-image-generator --blueprint="${ path.join(
					__dirname,
					'blueprint.json'
				) }"`,
				port: Number( port ),
				reuseExistingServer: ! process.env.CI,
				timeout: 300_000,
			},
} );
