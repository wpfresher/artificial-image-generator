const { test, expect } = require( '@playwright/test' );
const fs = require( 'fs' );
const { rest } = require( './helpers' );

test.describe( 'Template Studio', () => {
	test( 'creates a template from a starter, saves it and lists it', async ( {
		page,
	} ) => {
		const name = `E2E studio ${ Date.now() }`;
		await page.goto( '/wp-admin/admin.php?page=image-generator&add' );
		await page.locator( '.aimg-studio__starter' ).first().click();
		await expect(
			page.locator( '.aimg-studio__stage canvas' ).first()
		).toBeVisible();

		await page
			.getByRole( 'textbox', { name: 'Template name' } )
			.fill( name );
		await page.getByRole( 'button', { name: 'Save', exact: true } ).click();
		await expect(
			page.locator( '.components-notice' ).getByText( 'Template saved.' )
		).toBeVisible();
		await expect( page ).toHaveURL( /edit=\d+/ );

		const id = Number( new URL( page.url() ).searchParams.get( 'edit' ) );
		const saved = await rest( page, {
			path: `/aimg/v1/templates/${ id }?context=edit`,
		} );
		expect( saved.title ).toBe( name );
		expect( saved.document.layers.length ).toBeGreaterThan( 0 );

		await page.goto( '/wp-admin/admin.php?page=image-generator' );
		await expect(
			page.locator( `.aimg-card__title[href$="edit=${ id }"]` )
		).toBeVisible();
	} );

	test( 'the canvas matches the server renderer', async ( {
		page,
	}, testInfo ) => {
		test.skip(
			! process.env.AIMG_E2E_URL,
			"WordPress Playground's FreeType draws no text; run against a real site."
		);

		await page.goto( '/wp-admin/admin.php?page=image-generator&add' );
		await page.locator( '.aimg-studio__starter' ).first().click();
		await page.waitForFunction( () =>
			document.querySelector( '.aimg-studio__stage canvas' )
		);

		// Starters without a post photo: the Studio and the server use different
		// sample photos. Mean difference per channel, 0–255.
		const labels = [
			'Classic centered',
			'Bold headline',
			'Magazine serif',
			'Minimal frame',
			'Quote card',
		];
		const diffs = await page.evaluate( async ( names ) => {
			const store = window.wp.data.select( 'aimg/template-studio' );
			const { setDocument, setSample } = window.wp.data.dispatch(
				'aimg/template-studio'
			);
			const pixels = ( source, width, height ) => {
				const canvas = document.createElement( 'canvas' );
				canvas.width = width;
				canvas.height = height;
				const context = canvas.getContext( '2d' );
				context.drawImage( source, 0, 0, width, height );
				return context.getImageData( 0, 0, width, height ).data;
			};
			const result = {};

			for ( const name of names ) {
				const starter = window.aimgStudio.starters.find(
					( item ) => item.label === name
				);
				// A palette picks a color at random; keep its first one.
				const pinned = JSON.parse(
					JSON.stringify( starter.document ),
					( key, value ) =>
						value &&
						value.kind === 'palette' &&
						Array.isArray( value.colors )
							? { ...value, colors: value.colors.slice( 0, 1 ) }
							: value
				);
				setDocument( pinned );
				// One word: where GD breaks a line near the box edge depends on its FreeType version.
				setSample( {
					key: 'parity',
					tags: {
						...window.aimgStudio.sampleTags,
						title: 'Tomatoes',
					},
				} );
				// Let the Studio request the template's fonts, then redraw once they are in.
				await new Promise( ( resolve ) => setTimeout( resolve, 300 ) );
				await document.fonts.ready;
				await new Promise( ( resolve ) => setTimeout( resolve, 1500 ) );

				const doc = store.getDocument();
				const preview = await window.wp.apiFetch( {
					path: '/aimg/v1/templates/preview',
					method: 'POST',
					data: { document: doc, title: 'Tomatoes' },
				} );
				const image = new window.Image();
				image.src = preview.image;
				await image.decode();

				const width = 300;
				const height = Math.round(
					( width * doc.canvas.height ) / doc.canvas.width
				);
				const a = pixels(
					document.querySelector( '.aimg-studio__stage canvas' ),
					width,
					height
				);
				const b = pixels( image, width, height );
				let total = 0;
				for ( let i = 0; i < a.length; i += 4 ) {
					total +=
						Math.abs( a[ i ] - b[ i ] ) +
						Math.abs( a[ i + 1 ] - b[ i + 1 ] ) +
						Math.abs( a[ i + 2 ] - b[ i + 2 ] );
				}
				result[ name ] = {
					diff: total / ( ( a.length / 4 ) * 3 ),
					canvas: document
						.querySelector( '.aimg-studio__stage canvas' )
						.toDataURL(),
					server: preview.image,
				};
			}
			return result;
		}, labels );

		for ( const name of labels ) {
			if ( diffs[ name ].diff >= 6 ) {
				for ( const side of [ 'canvas', 'server' ] ) {
					const file = testInfo.outputPath(
						`${ name }-${ side }.png`
					);
					fs.writeFileSync(
						file,
						Buffer.from(
							diffs[ name ][ side ].split( ',' )[ 1 ],
							'base64'
						)
					);
					await testInfo.attach( `${ name } (${ side })`, {
						path: file,
						contentType: 'image/png',
					} );
				}
			}
			expect( diffs[ name ].diff, name ).toBeLessThan( 6 );
		}
	} );
} );
