const { __, _n, sprintf } = wp.i18n;
const { useEffect, useMemo, useState } = wp.element;
const apiFetch = wp.apiFetch;
const { addQueryArgs } = wp.url;
const { speak } = wp.a11y;
const { Button, CheckboxControl, Modal, Notice, SearchControl, Spinner } =
	wp.components;

const config = window.aimgTemplates || {};

export default function TemplatesPage() {
	const [ data, setData ] = useState( null );
	const [ search, setSearch ] = useState( config.search || '' );
	const [ selected, setSelected ] = useState( [] );
	const [ busy, setBusy ] = useState( 0 );
	const [ notice, setNotice ] = useState( null );
	const [ confirm, setConfirm ] = useState( null );

	const load = () =>
		apiFetch( { path: '/aimg/v1/templates/library' } )
			.then( setData )
			.catch( ( error ) =>
				setNotice( { status: 'error', message: error.message } )
			);

	useEffect( () => {
		load();
	}, [] );

	useEffect( () => {
		window.history.replaceState(
			{},
			'',
			addQueryArgs( window.location.href, { s: search || undefined } )
		);
	}, [ search ] );

	const items = useMemo( () => {
		const term = search.trim().toLowerCase();
		return ( data?.items || [] ).filter(
			( item ) => ! term || item.title.toLowerCase().includes( term )
		);
	}, [ data, search ] );

	const done = ( message ) => {
		setNotice( { status: 'success', message } );
		speak( message );
	};

	const fail = ( error ) =>
		setNotice( { status: 'error', message: error.message } );

	const run = ( id, request ) => {
		setBusy( id );
		return request()
			.catch( fail )
			.finally( () => setBusy( 0 ) );
	};

	const duplicate = ( item ) =>
		run( item.id, () =>
			apiFetch( {
				path: `/aimg/v1/templates/${ item.id }/duplicate`,
				method: 'POST',
			} ).then( () =>
				load().then( () =>
					done(
						__(
							'Template duplicated as a draft.',
							'artificial-image-generator'
						)
					)
				)
			)
		);

	const setDefault = ( item, makeDefault ) =>
		run( item.id, () =>
			apiFetch( {
				path: `/aimg/v1/templates/${ item.id }/default`,
				method: makeDefault ? 'POST' : 'DELETE',
			} ).then( ( response ) => {
				setData( ( current ) => ( {
					...current,
					defaultId: response.defaultId,
				} ) );
				done(
					makeDefault
						? __(
								'Automatic featured images now use this template.',
								'artificial-image-generator'
							)
						: __(
								'Automatic featured images now use a random template.',
								'artificial-image-generator'
							)
				);
			} )
		);

	const remove = ( ids ) => {
		setConfirm( null );
		setBusy( -1 );
		Promise.all(
			ids.map( ( id ) =>
				apiFetch( {
					path: `/aimg/v1/templates/${ id }`,
					method: 'DELETE',
				} )
			)
		)
			.then( () => {
				setSelected( [] );
				return load().then( () =>
					done(
						sprintf(
							/* translators: %d: number of templates */
							_n(
								'%d template deleted.',
								'%d templates deleted.',
								ids.length,
								'artificial-image-generator'
							),
							ids.length
						)
					)
				);
			} )
			.catch( fail )
			.finally( () => setBusy( 0 ) );
	};

	const toggle = ( id, checked ) =>
		setSelected( ( current ) =>
			checked
				? [ ...current, id ]
				: current.filter( ( value ) => value !== id )
		);

	if ( ! data ) {
		return notice ? (
			<Notice status={ notice.status } isDismissible={ false }>
				{ notice.message }
			</Notice>
		) : (
			<Spinner />
		);
	}

	return (
		<>
			{ notice && (
				<Notice
					status={ notice.status }
					onRemove={ () => setNotice( null ) }
				>
					{ notice.message }
				</Notice>
			) }

			<div className="aimg-templates__bar">
				<div className="aimg-templates__bulk">
					<CheckboxControl
						label={ __(
							'Select all',
							'artificial-image-generator'
						) }
						checked={
							items.length > 0 &&
							items.every( ( item ) =>
								selected.includes( item.id )
							)
						}
						onChange={ ( checked ) =>
							setSelected(
								checked ? items.map( ( item ) => item.id ) : []
							)
						}
						__nextHasNoMarginBottom
					/>
					<Button
						variant="secondary"
						isDestructive
						disabled={ ! selected.length || busy !== 0 }
						onClick={ () => setConfirm( selected ) }
						__next40pxDefaultSize
					>
						{ selected.length
							? sprintf(
									/* translators: %d: number of selected templates */
									__(
										'Delete (%d)',
										'artificial-image-generator'
									),
									selected.length
								)
							: __( 'Delete', 'artificial-image-generator' ) }
					</Button>
				</div>
				<SearchControl
					className="aimg-templates__search"
					label={ __(
						'Search templates',
						'artificial-image-generator'
					) }
					value={ search }
					onChange={ setSearch }
					__nextHasNoMarginBottom
				/>
			</div>

			{ ! items.length ? (
				<div className="aimg-templates__empty">
					<p>
						{ search
							? __(
									'No templates match your search.',
									'artificial-image-generator'
								)
							: __(
									'No templates yet. Create one to make on-brand featured images.',
									'artificial-image-generator'
								) }
					</p>
					<Button variant="primary" href={ config.addUrl }>
						{ __(
							'Create a template',
							'artificial-image-generator'
						) }
					</Button>
				</div>
			) : (
				<ul className="aimg-templates__grid">
					{ items.map( ( item ) => (
						<Card
							key={ item.id }
							item={ item }
							isDefault={ data.defaultId === item.id }
							canSetDefault={ data.canSetDefault }
							selected={ selected.includes( item.id ) }
							busy={ busy === item.id || busy === -1 }
							onSelect={ ( checked ) =>
								toggle( item.id, checked )
							}
							onDuplicate={ () => duplicate( item ) }
							onDefault={ ( value ) => setDefault( item, value ) }
							onDelete={ () => setConfirm( [ item.id ] ) }
						/>
					) ) }
				</ul>
			) }

			{ confirm && (
				<Modal
					title={
						1 === confirm.length
							? __(
									'Delete this template?',
									'artificial-image-generator'
								)
							: __(
									'Delete these templates?',
									'artificial-image-generator'
								)
					}
					onRequestClose={ () => setConfirm( null ) }
					size="small"
				>
					<p>
						{ 1 === confirm.length
							? __(
									'Images already made with it stay in the Media Library.',
									'artificial-image-generator'
								)
							: __(
									'Images already made with them stay in the Media Library.',
									'artificial-image-generator'
								) }
					</p>
					<div className="aimg-templates__confirm">
						<Button
							variant="tertiary"
							onClick={ () => setConfirm( null ) }
						>
							{ __( 'Cancel', 'artificial-image-generator' ) }
						</Button>
						<Button
							variant="primary"
							isDestructive
							onClick={ () => remove( confirm ) }
						>
							{ __( 'Delete', 'artificial-image-generator' ) }
						</Button>
					</div>
				</Modal>
			) }
		</>
	);
}

function Card( {
	item,
	isDefault,
	canSetDefault,
	selected,
	busy,
	onSelect,
	onDuplicate,
	onDefault,
	onDelete,
} ) {
	const title =
		item.title || __( '(no title)', 'artificial-image-generator' );
	const draft = 'publish' !== item.status;

	return (
		<li className={ `aimg-card${ draft ? ' is-draft' : '' }` }>
			<a
				className="aimg-card__preview"
				href={ item.editUrl }
				tabIndex="-1"
				aria-hidden="true"
			>
				{ item.preview ? (
					<img src={ item.preview } alt="" loading="lazy" />
				) : (
					<span>
						{ __( 'No preview yet', 'artificial-image-generator' ) }
					</span>
				) }
			</a>
			<div className="aimg-card__body">
				<span className="aimg-card__check">
					<CheckboxControl
						label={
							<span className="screen-reader-text">
								{ title }
							</span>
						}
						checked={ selected }
						onChange={ onSelect }
						__nextHasNoMarginBottom
					/>
				</span>
				<a className="aimg-card__title" href={ item.editUrl }>
					{ title }
				</a>
				<p className="aimg-card__meta">
					{ draft && (
						<span className="aimg-badge">
							{ __( 'Draft', 'artificial-image-generator' ) }
						</span>
					) }
					{ isDefault && (
						<span className="aimg-badge is-default">
							{ __( 'Default', 'artificial-image-generator' ) }
						</span>
					) }
					{ item.width > 0 && item.height > 0 && (
						<span>{ `${ item.width } × ${ item.height }` }</span>
					) }
					{ busy && <Spinner /> }
				</p>
				<p className="aimg-card__actions">
					<a href={ item.editUrl }>
						{ __( 'Edit', 'artificial-image-generator' ) }
					</a>
					<Button
						variant="link"
						onClick={ onDuplicate }
						disabled={ busy }
					>
						{ __( 'Duplicate', 'artificial-image-generator' ) }
					</Button>
					{ canSetDefault && isDefault && (
						<Button
							variant="link"
							onClick={ () => onDefault( false ) }
							disabled={ busy }
						>
							{ __(
								'Use a random template',
								'artificial-image-generator'
							) }
						</Button>
					) }
					{ canSetDefault && ! isDefault && ! draft && (
						<Button
							variant="link"
							onClick={ () => onDefault( true ) }
							disabled={ busy }
						>
							{ __(
								'Set as default',
								'artificial-image-generator'
							) }
						</Button>
					) }
					<a href={ item.exportUrl }>
						{ __( 'Export', 'artificial-image-generator' ) }
					</a>
					<Button
						variant="link"
						isDestructive
						onClick={ onDelete }
						disabled={ busy }
					>
						{ __( 'Delete', 'artificial-image-generator' ) }
					</Button>
				</p>
			</div>
		</li>
	);
}
