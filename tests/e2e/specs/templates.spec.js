const { test, expect } = require( '@playwright/test' );
const { rest } = require( './helpers' );

test.describe( 'Template list', () => {
	test( 'duplicates, sets the default and deletes', async ( { page } ) => {
		await page.goto( '/wp-admin/admin.php?page=image-generator' );
		const { items } = await rest( page, {
			path: '/aimg/v1/templates/library',
		} );
		const source = items.find( ( item ) => item.status === 'publish' );
		const card = ( id ) =>
			page.locator( '.aimg-card', {
				has: page.locator( `.aimg-card__title[href$="edit=${ id }"]` ),
			} );
		const original = card( source.id );

		await original.getByRole( 'button', { name: 'Duplicate' } ).click();
		await expect(
			page
				.locator( '.components-notice' )
				.getByText( 'Template duplicated as a draft.' )
		).toBeVisible();
		const after = await rest( page, {
			path: '/aimg/v1/templates/library',
		} );
		const added = after.items.find(
			( item ) => ! items.some( ( old ) => old.id === item.id )
		);
		expect( added.title ).toBe( `${ source.title } (copy)` );
		expect( added.status ).toBe( 'draft' );
		const copy = card( added.id );
		await expect( copy ).toBeVisible();
		await expect(
			copy.getByRole( 'button', { name: 'Set as default' } )
		).toHaveCount( 0 );

		await original
			.getByRole( 'button', { name: 'Set as default' } )
			.click();
		await expect(
			original.getByText( 'Default', { exact: true } )
		).toBeVisible();
		await original
			.getByRole( 'button', { name: 'Use a random template' } )
			.click();
		await expect(
			original.getByText( 'Default', { exact: true } )
		).toHaveCount( 0 );

		const exportUrl = await copy
			.getByRole( 'link', { name: 'Export' } )
			.getAttribute( 'href' );
		const exported = await page.evaluate(
			( url ) => fetch( url ).then( ( r ) => r.json() ),
			exportUrl
		);
		expect( exported.document.layers.length ).toBeGreaterThan( 0 );

		await copy.getByRole( 'button', { name: 'Delete' } ).click();
		await page
			.getByRole( 'dialog' )
			.getByRole( 'button', { name: 'Delete' } )
			.click();
		await expect(
			page
				.locator( '.components-notice' )
				.getByText( '1 template deleted.' )
		).toBeVisible();
		await expect( copy ).toHaveCount( 0 );

		const library = await rest( page, {
			path: '/aimg/v1/templates/library',
		} );
		expect( library.items.some( ( item ) => item.id === added.id ) ).toBe(
			false
		);
	} );
} );
