/**
 * REST call made in the page, with WordPress's nonce.
 *
 * @param {import('@playwright/test').Page} page    Page on a wp-admin screen.
 * @param {Object}                          options apiFetch options.
 * @return {Promise<Object>} Response body.
 */
async function rest( page, options ) {
	await page.waitForFunction( () => window.wp && window.wp.apiFetch );
	return page.evaluate( ( opts ) => window.wp.apiFetch( opts ), options );
}

/**
 * Create a published post without a featured image.
 *
 * @param {import('@playwright/test').Page} page  Page on a wp-admin screen.
 * @param {string}                          title Post title.
 * @return {Promise<number>} Post ID.
 */
async function createPost( page, title ) {
	const post = await rest( page, {
		path: '/wp/v2/posts',
		method: 'POST',
		data: { title, status: 'publish', content: 'E2E' },
	} );
	return post.id;
}

module.exports = { rest, createPost };
