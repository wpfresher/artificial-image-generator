const { __, sprintf } = wp.i18n;
const { useEffect, useState } = wp.element;
const apiFetch = wp.apiFetch;
const { applyFilters } = wp.hooks;
const {
	Button,
	FocalPointPicker,
	Modal,
	Notice,
	RangeControl,
	SelectControl,
	Spinner,
	TabPanel,
	TextControl,
	ToggleControl,
} = wp.components;

import fileSize from '../components/file-size';
import CropBox from './CropBox';

const WHOLE = { x: 0, y: 0, w: 1, h: 1 };
const CENTER = { x: 0.5, y: 0.5 };

const RATIOS = {
	'16:9': 16 / 9,
	'1200:630': 1200 / 630,
	'3:2': 3 / 2,
	'4:3': 4 / 3,
	'1:1': 1,
	'4:5': 4 / 5,
	'2:3': 2 / 3,
	'9:16': 9 / 16,
};

/**
 * Crop, resize, focal point, format and watermark for one image.
 *
 * @param {Object}   props
 * @param {number}   props.id      Attachment ID.
 * @param {Function} props.onClose Closes the modal.
 * @param {Function} props.onSave  Receives the image after a change.
 */
export default function EditModal( { id, onClose, onSave } ) {
	const [ image, setImage ] = useState( null );
	const [ edits, setEdits ] = useState( null );
	const [ ratio, setRatio ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ notice, setNotice ] = useState( null );

	const load = ( response ) => {
		setImage( response );
		setEdits( response.edits );
	};
	const fail = ( error ) =>
		setNotice( { status: 'error', message: error.message } );

	useEffect( () => {
		apiFetch( { path: `/aimg/v1/optimise/${ id }` } )
			.then( load )
			.catch( fail );
	}, [ id ] );

	const update = ( changes ) =>
		setEdits( ( current ) => ( { ...current, ...changes } ) );

	const send = ( request, message ) => {
		setBusy( true );
		setNotice( null );
		apiFetch( { path: `/aimg/v1/optimise/${ id }`, ...request } )
			.then( ( response ) => {
				load( response );
				onSave( response );
				setNotice( { status: 'success', message } );
			} )
			.catch( fail )
			.finally( () => setBusy( false ) );
	};

	const title = __( 'Edit image', 'artificial-image-generator' );

	if ( ! edits ) {
		return (
			<Modal
				title={ title }
				onRequestClose={ onClose }
				overlayClassName="aimg-editor-overlay"
			>
				{ notice ? (
					<Notice status="error" isDismissible={ false }>
						{ notice.message }
					</Notice>
				) : (
					<Spinner />
				) }
			</Modal>
		);
	}

	const { original } = image;
	const box = edits.crop || WHOLE;
	const cropped = Math.round( box.w * original.width );
	const shape = original.width / original.height;
	const relative = RATIOS[ ratio ] ? RATIOS[ ratio ] / shape : null;
	const changed = JSON.stringify( edits ) !== JSON.stringify( image.edits );

	const pickRatio = ( value ) => {
		setRatio( value );

		if ( ! value ) {
			return;
		}

		if ( value === 'whole' ) {
			update( { crop: null } );
			return;
		}

		if ( RATIOS[ value ] ) {
			const r = RATIOS[ value ] / shape;
			const w = Math.min( 1, r );
			const h = w / r;
			const focal = edits.focal || CENTER;

			update( {
				crop: {
					x: Math.max( 0, Math.min( 1 - w, focal.x - w / 2 ) ),
					y: Math.max( 0, Math.min( 1 - h, focal.y - h / 2 ) ),
					w,
					h,
				},
			} );
		}
	};

	const tools = applyFilters(
		'aimg.editor.tools',
		[
			{
				name: 'crop',
				title: __( 'Crop and resize', 'artificial-image-generator' ),
			},
			{
				name: 'focal',
				title: __( 'Focal point', 'artificial-image-generator' ),
			},
			{
				name: 'format',
				title: __( 'Format', 'artificial-image-generator' ),
			},
			{
				name: 'watermark',
				title: __( 'Watermark', 'artificial-image-generator' ),
			},
		],
		image
	);

	const panel = ( tool ) => {
		const Tool = tool.component;

		if ( Tool ) {
			return <Tool image={ image } onClose={ onClose } />;
		}

		if ( tool.name === 'crop' ) {
			return (
				<div className="aimg-editor__columns">
					<CropBox
						src={ original.url }
						box={ box }
						ratio={ relative }
						onChange={ ( crop ) => update( { crop } ) }
					/>
					<div className="aimg-editor__controls">
						<SelectControl
							label={ __(
								'Shape',
								'artificial-image-generator'
							) }
							value={ ratio }
							options={ [
								{
									value: '',
									label: __(
										'Free',
										'artificial-image-generator'
									),
								},
								{
									value: 'whole',
									label: __(
										'Whole image',
										'artificial-image-generator'
									),
								},
								...Object.keys( RATIOS ).map( ( value ) => ( {
									value,
									label:
										value === '1200:630'
											? __(
													'1200 × 630 (social)',
													'artificial-image-generator'
												)
											: value,
								} ) ),
							] }
							onChange={ pickRatio }
							__nextHasNoMarginBottom
							__next40pxDefaultSize
						/>
						<TextControl
							label={ __(
								'Largest width in pixels',
								'artificial-image-generator'
							) }
							type="number"
							min={ 16 }
							max={ cropped }
							value={ edits.width || '' }
							placeholder={ String( cropped ) }
							help={ __(
								'Images are only made smaller, never larger.',
								'artificial-image-generator'
							) }
							onChange={ ( value ) =>
								update( { width: Number( value ) || 0 } )
							}
							__nextHasNoMarginBottom
							__next40pxDefaultSize
						/>
					</div>
				</div>
			);
		}

		if ( tool.name === 'focal' ) {
			return (
				<div className="aimg-editor__focal">
					<p>
						{ __(
							'WordPress cuts some sizes, such as thumbnails, from the middle of an image. Click what should stay in view, and those sizes are cut around it.',
							'artificial-image-generator'
						) }
					</p>
					<FocalPointPicker
						label={ __(
							'Focal point',
							'artificial-image-generator'
						) }
						url={ original.url }
						value={ edits.focal || CENTER }
						onChange={ ( focal ) => update( { focal } ) }
						__nextHasNoMarginBottom
					/>
				</div>
			);
		}

		if ( tool.name === 'format' ) {
			const own = image.formats[ original.format ];

			return (
				<div className="aimg-editor__controls">
					<SelectControl
						label={ __( 'Format', 'artificial-image-generator' ) }
						value={ edits.format }
						options={ [
							{
								value: '',
								label: sprintf(
									/* translators: %s: image format, e.g. PNG */
									__(
										'As uploaded (%s)',
										'artificial-image-generator'
									),
									own
								),
							},
							...Object.keys( image.formats ).map(
								( value ) => ( {
									value,
									label:
										value === original.format
											? sprintf(
													/* translators: %s: image format, e.g. JPEG */
													__(
														'%s, compressed again',
														'artificial-image-generator'
													),
													own
												)
											: image.formats[ value ],
								} )
							),
						] }
						onChange={ ( format ) => update( { format } ) }
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
					{ ( edits.format || original.format ) !== 'png' && (
						<RangeControl
							label={ __(
								'Quality',
								'artificial-image-generator'
							) }
							value={ edits.quality }
							min={ 1 }
							max={ 100 }
							onChange={ ( quality ) => update( { quality } ) }
							__nextHasNoMarginBottom
							__next40pxDefaultSize
						/>
					) }
				</div>
			);
		}

		return (
			<div className="aimg-editor__controls">
				<ToggleControl
					label={ __(
						'Add the watermark',
						'artificial-image-generator'
					) }
					help={
						image.watermarkReady
							? __(
									'Your text or logo is drawn on the image when you save.',
									'artificial-image-generator'
								)
							: __(
									'No watermark is set up yet. An administrator can do that under Image Generator → Settings → Optimize.',
									'artificial-image-generator'
								)
					}
					checked={ edits.watermark }
					disabled={ ! image.watermarkReady && ! edits.watermark }
					onChange={ ( watermark ) => update( { watermark } ) }
					__nextHasNoMarginBottom
				/>
				{ image.settingsUrl && (
					<a
						href={ image.settingsUrl }
						target="_blank"
						rel="noreferrer"
					>
						{ __(
							'Watermark settings',
							'artificial-image-generator'
						) }
					</a>
				) }
			</div>
		);
	};

	return (
		<Modal
			title={ title }
			onRequestClose={ onClose }
			className="aimg-editor"
			overlayClassName="aimg-editor-overlay"
		>
			{ notice && (
				<Notice
					status={ notice.status }
					onRemove={ () => setNotice( null ) }
				>
					{ notice.message }
				</Notice>
			) }
			<TabPanel tabs={ tools }>{ panel }</TabPanel>
			<div className="aimg-editor__footer">
				<span>
					{ sprintf(
						/* translators: 1: width, 2: height, 3: format, 4: file size */
						__(
							'Now: %1$d × %2$d, %3$s, %4$s',
							'artificial-image-generator'
						),
						image.width,
						image.height,
						image.format,
						fileSize( image.bytes )
					) }
					{ image.edited &&
						' · ' +
							sprintf(
								/* translators: 1: width, 2: height, 3: file size */
								__(
									'Original: %1$d × %2$d, %3$s',
									'artificial-image-generator'
								),
								original.width,
								original.height,
								fileSize( original.bytes )
							) }
				</span>
				{ image.edited && (
					<Button
						variant="tertiary"
						disabled={ busy }
						onClick={ () =>
							send(
								{ method: 'DELETE' },
								__(
									'The original is back.',
									'artificial-image-generator'
								)
							)
						}
						__next40pxDefaultSize
					>
						{ __(
							'Restore original',
							'artificial-image-generator'
						) }
					</Button>
				) }
				<Button
					variant="primary"
					isBusy={ busy }
					disabled={ busy || ! changed }
					onClick={ () =>
						send(
							{ method: 'POST', data: edits },
							__(
								'Saved. The original is kept.',
								'artificial-image-generator'
							)
						)
					}
					__next40pxDefaultSize
				>
					{ __( 'Save', 'artificial-image-generator' ) }
				</Button>
			</div>
		</Modal>
	);
}
