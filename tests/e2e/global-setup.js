/**
 * Logs in once on a real site (AIMG_E2E_URL) and keeps the cookies for every
 * test. Playground logs in by itself.
 */
const { chromium } = require( '@playwright/test' );
const path = require( 'path' );

module.exports = async () => {
	const url = process.env.AIMG_E2E_URL;
	if ( ! url ) {
		return;
	}

	const browser = await chromium.launch( {
		channel: process.env.AIMG_E2E_CHANNEL || undefined,
	} );
	const page = await browser.newPage();
	await page.goto( `${ url }/wp-login.php` );
	await page.fill( '#user_login', process.env.AIMG_E2E_USER || 'admin' );
	await page.fill(
		'#user_pass',
		process.env.AIMG_E2E_PASSWORD || 'password'
	);
	await Promise.all( [
		page.waitForURL( /wp-admin/ ),
		page.click( '#wp-submit' ),
	] );
	await page
		.context()
		.storageState( { path: path.join( __dirname, '.auth.json' ) } );
	await browser.close();
};
