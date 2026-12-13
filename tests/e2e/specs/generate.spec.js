const { test, expect } = require( '@playwright/test' );
const { rest, createPost } = require( './helpers' );

test.describe( 'Generating images', () => {
	test( 'a new post gets a featured image automatically', async ( {
		page,
	} ) => {
		await page.goto( '/wp-admin/' );
		const id = await createPost( page, 'E2E automatic image' );
		const post = await rest( page, { path: `/wp/v2/posts/${ id }` } );
		expect( post.featured_media ).toBeGreaterThan( 0 );

		const media = await rest( page, {
			path: `/wp/v2/media/${ post.featured_media }`,
		} );
		expect( media.mime_type ).toMatch( /^image\// );
	} );

	test( 'the Media Library modal makes an image from a template', async ( {
		page,
	} ) => {
		await page.goto( '/wp-admin/upload.php?mode=list' );
		const before = (
			await rest( page, { path: '/wp/v2/media?per_page=100' } )
		).length;

		await page
			.getByRole( 'button', { name: 'Generate Image' } )
			.first()
			.click();
		const modal = page.getByRole( 'dialog' );
		await modal.getByRole( 'radio' ).first().click();
		await modal
			.getByRole( 'textbox', { name: 'Title text (optional)' } )
			.fill( 'E2E modal' );
		await modal.getByRole( 'button', { name: 'Generate Image' } ).click();
		await expect( modal ).toHaveCount( 0, { timeout: 60_000 } );

		await expect
			.poll(
				async () =>
					(
						await rest( page, {
							path: '/wp/v2/media?per_page=100',
						} )
					).length
			)
			.toBe( before + 1 );
	} );

	test( 'Bulk Generate fills posts in the background', async ( { page } ) => {
		await page.goto( '/wp-admin/admin.php?page=aimg-bulk' );
		const ids = [
			await createPost( page, 'E2E bulk one' ),
			await createPost( page, 'E2E bulk two' ),
		];
		const before = await Promise.all(
			ids.map( ( id ) => rest( page, { path: `/wp/v2/posts/${ id }` } ) )
		);

		await page.reload();
		await page
			.getByRole( 'checkbox', {
				name: 'Replace existing featured images',
			} )
			.check();
		await page.getByRole( 'button', { name: 'Preview' } ).click();
		await page
			.getByRole( 'button', { name: /^Generate \d+ images?$/ } )
			.click();

		await expect
			.poll(
				async () =>
					( await rest( page, { path: '/aimg/v1/bulk' } ) ).run
						?.status,
				{ timeout: 90_000, intervals: [ 2_000 ] }
			)
			.toBe( 'done' );

		const after = await Promise.all(
			ids.map( ( id ) => rest( page, { path: `/wp/v2/posts/${ id }` } ) )
		);
		after.forEach( ( post, i ) =>
			expect( post.featured_media ).not.toBe( before[ i ].featured_media )
		);
	} );
} );
