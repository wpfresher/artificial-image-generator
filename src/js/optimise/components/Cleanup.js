const { __, _n, sprintf } = wp.i18n;
const { useEffect, useRef, useState } = wp.element;
const apiFetch = wp.apiFetch;
const { Button, CheckboxControl, Modal, Notice, Spinner } = wp.components;

import fileSize from '../../components/file-size';

const PATH = '/aimg/v1/cleanup';

/**
 * Lists generated images nothing uses, and deletes the ones a person picked and confirmed.
 */
export default function Cleanup() {
	const [ items, setItems ] = useState( null );
	const [ left, setLeft ] = useState( 0 );
	const [ trash, setTrash ] = useState( false );
	const [ picked, setPicked ] = useState( [] );
	const [ busy, setBusy ] = useState( '' );
	const [ asking, setAsking ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	const stop = useRef( false );

	useEffect(
		() => () => {
			stop.current = true;
		},
		[]
	);

	const scan = async () => {
		let after = 0;

		stop.current = false;
		setBusy( 'scan' );
		setNotice( null );
		setItems( [] );
		setPicked( [] );

		try {
			do {
				const response = await apiFetch( {
					path: `${ PATH }?after=${ after }`,
				} );
				after = response.next;
				setTrash( response.trash );
				setLeft( response.left );
				setItems( ( current ) => [ ...current, ...response.unused ] );
			} while ( after && ! stop.current );
		} catch ( e ) {
			setNotice( { status: 'error', message: e.message } );
		}

		setBusy( '' );
	};

	const remove = async () => {
		const deleted = [];
		const errors = [];

		setAsking( false );
		setBusy( 'delete' );
		setNotice( null );

		for ( const id of picked ) {
			try {
				await apiFetch( {
					path: `${ PATH }/${ id }`,
					method: 'DELETE',
				} );
				deleted.push( id );
			} catch ( e ) {
				errors.push( e.message );
			}
		}

		setItems( ( current ) =>
			current.filter( ( item ) => ! deleted.includes( item.id ) )
		);
		setPicked( [] );
		setBusy( '' );
		setNotice( {
			status: errors.length ? 'warning' : 'success',
			message: [
				sprintf(
					/* translators: %d: number of images */
					_n(
						'%d image deleted.',
						'%d images deleted.',
						deleted.length,
						'artificial-image-generator'
					),
					deleted.length
				),
				...new Set( errors ),
			].join( ' ' ),
		} );
	};

	const toggle = ( id, on ) =>
		setPicked( ( current ) =>
			on
				? [ ...current, id ]
				: current.filter( ( other ) => other !== id )
		);

	const size = ( items || [] )
		.filter( ( item ) => picked.includes( item.id ) )
		.reduce( ( sum, item ) => sum + item.bytes, 0 );

	const deleteLabel = sprintf(
		/* translators: %d: number of images */
		_n(
			'Delete %d image',
			'Delete %d images',
			picked.length,
			'artificial-image-generator'
		),
		picked.length
	);

	return (
		<section className="aimg-optimise__card">
			<h2>
				{ __( 'Clean up unused images', 'artificial-image-generator' ) }
			</h2>
			<p>
				{ __(
					'Find images made by Image Generator that nothing on your site uses, such as featured images you replaced. Posts, custom fields, menus, widgets and settings are searched. Images made in the last 24 hours are left out. Nothing is deleted until you choose the images and confirm.',
					'artificial-image-generator'
				) }
			</p>
			{ notice && (
				<Notice
					status={ notice.status }
					onRemove={ () => setNotice( null ) }
				>
					{ notice.message }
				</Notice>
			) }
			{ items && items.length > 0 && (
				<>
					<div className="aimg-optimise__all">
						<CheckboxControl
							label={ __(
								'Select all',
								'artificial-image-generator'
							) }
							checked={ picked.length === items.length }
							indeterminate={
								picked.length > 0 &&
								picked.length < items.length
							}
							disabled={ !! busy }
							onChange={ ( on ) =>
								setPicked(
									on ? items.map( ( item ) => item.id ) : []
								)
							}
							__nextHasNoMarginBottom
						/>
					</div>
					<ul className="aimg-optimise__images">
						{ items.map( ( item ) => (
							<li key={ item.id }>
								<CheckboxControl
									label={ item.title || String( item.id ) }
									checked={ picked.includes( item.id ) }
									disabled={ !! busy }
									onChange={ ( on ) => toggle( item.id, on ) }
									__nextHasNoMarginBottom
								/>
								<a
									href={ item.url }
									target="_blank"
									rel="noopener noreferrer"
								>
									<img
										src={ item.thumb }
										alt=""
										loading="lazy"
									/>
								</a>
								<span>
									{ [
										item.source,
										item.date,
										fileSize( item.bytes ),
									].join( ' · ' ) }
								</span>
								{ item.parent && (
									<span>
										{ sprintf(
											/* translators: %s: post title */
											__(
												'Made for: %s',
												'artificial-image-generator'
											),
											item.parent
										) }
									</span>
								) }
							</li>
						) ) }
					</ul>
				</>
			) }
			<div className="aimg-optimise__actions">
				{ busy === 'scan' ? (
					<Button
						variant="secondary"
						onClick={ () => {
							stop.current = true;
						} }
						__next40pxDefaultSize
					>
						{ __( 'Stop', 'artificial-image-generator' ) }
					</Button>
				) : (
					<Button
						variant="secondary"
						onClick={ scan }
						disabled={ !! busy }
						__next40pxDefaultSize
					>
						{ items
							? __( 'Search again', 'artificial-image-generator' )
							: __(
									'Find unused images',
									'artificial-image-generator'
								) }
					</Button>
				) }
				{ items && items.length > 0 && (
					<Button
						variant="primary"
						isDestructive
						onClick={ () => setAsking( true ) }
						disabled={ !! busy || ! picked.length }
						__next40pxDefaultSize
					>
						{ deleteLabel }
					</Button>
				) }
				<span aria-live="polite">
					{ busy && <Spinner /> }
					{ busy === 'scan' &&
						sprintf(
							/* translators: %d: number of images */
							__(
								'%d images left to check.',
								'artificial-image-generator'
							),
							left
						) }
					{ ! busy &&
						items &&
						! items.length &&
						! notice &&
						__(
							'No unused images found.',
							'artificial-image-generator'
						) }
				</span>
			</div>
			{ asking && (
				<Modal
					title={ deleteLabel }
					onRequestClose={ () => setAsking( false ) }
					size="small"
				>
					<p>
						{ trash
							? __(
									'The images go to the Media Library trash.',
									'artificial-image-generator'
								)
							: __(
									'The images and all their sizes are deleted for good. This cannot be undone.',
									'artificial-image-generator'
								) }{ ' ' }
						{ sprintf(
							/* translators: %s: file size */
							__( 'Total: %s.', 'artificial-image-generator' ),
							fileSize( size )
						) }
					</p>
					<div className="aimg-optimise__actions">
						<Button
							variant="primary"
							isDestructive
							onClick={ remove }
							__next40pxDefaultSize
						>
							{ deleteLabel }
						</Button>
						<Button
							variant="tertiary"
							onClick={ () => setAsking( false ) }
							__next40pxDefaultSize
						>
							{ __( 'Cancel', 'artificial-image-generator' ) }
						</Button>
					</div>
				</Modal>
			) }
		</section>
	);
}
