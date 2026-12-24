const { __, sprintf } = wp.i18n;
const { useEffect, useState } = wp.element;
const apiFetch = wp.apiFetch;
const { addQueryArgs } = wp.url;
const { Button, Notice, SelectControl, Spinner } = wp.components;
const { dateI18n, getSettings } = wp.date;

const PATH = '/aimg/v1/log';
const PER_PAGE = 50;

const SOURCES = {
	template: __( 'Template', 'artificial-image-generator' ),
	ai: __( 'AI', 'artificial-image-generator' ),
	stock: __( 'Stock', 'artificial-image-generator' ),
	prompt: __( 'AI', 'artificial-image-generator' ),
	auto: __( 'AI', 'artificial-image-generator' ),
	alt: __( 'Alt text', 'artificial-image-generator' ),
};

export default function GenerationLog() {
	const [ status, setStatus ] = useState( '' );
	const [ page, setPage ] = useState( 1 );
	const [ data, setData ] = useState( null );
	const [ error, setError ] = useState( null );
	const [ clearing, setClearing ] = useState( false );

	useEffect( () => {
		setData( null );
		apiFetch( {
			path: addQueryArgs( PATH, { status, page, per_page: PER_PAGE } ),
		} )
			.then( setData )
			.catch( ( e ) => setError( e.message ) );
	}, [ status, page ] );

	const clear = () => {
		setClearing( true );
		apiFetch( { path: PATH, method: 'DELETE' } )
			.then( ( response ) => {
				setData( response );
				setPage( 1 );
			} )
			.catch( ( e ) => setError( e.message ) )
			.finally( () => setClearing( false ) );
	};

	const pages = data ? Math.max( 1, Math.ceil( data.total / PER_PAGE ) ) : 1;
	const format = getSettings().formats.datetime;

	return (
		<div className="aimg-log">
			<p className="aimg-log__intro">
				{ __(
					'The last 500 attempts to make an image: automatic, bulk, from the editor or by an AI agent. Use it to see why a post has no image.',
					'artificial-image-generator'
				) }
			</p>
			{ error && (
				<Notice status="error" onRemove={ () => setError( null ) }>
					{ error }
				</Notice>
			) }
			<div className="aimg-log__toolbar">
				<SelectControl
					label={ __( 'Show', 'artificial-image-generator' ) }
					value={ status }
					options={ [
						{
							value: '',
							label: __( 'All', 'artificial-image-generator' ),
						},
						{
							value: 'error',
							label: __( 'Failed', 'artificial-image-generator' ),
						},
						{
							value: 'success',
							label: __( 'Made', 'artificial-image-generator' ),
						},
					] }
					onChange={ ( value ) => {
						setStatus( value );
						setPage( 1 );
					} }
					__next40pxDefaultSize
					__nextHasNoMarginBottom
				/>
				<Button
					variant="secondary"
					onClick={ clear }
					isBusy={ clearing }
					disabled={ clearing || ! data?.total }
					__next40pxDefaultSize
				>
					{ __( 'Clear log', 'artificial-image-generator' ) }
				</Button>
			</div>
			{ ! data && <Spinner /> }
			{ data && ! data.items.length && (
				<p className="aimg-log__empty">
					{ __(
						'Nothing logged yet.',
						'artificial-image-generator'
					) }
				</p>
			) }
			{ data && data.items.length > 0 && (
				<table className="widefat striped aimg-log__table">
					<thead>
						<tr>
							<th>
								{ __( 'Date', 'artificial-image-generator' ) }
							</th>
							<th>
								{ __( 'Post', 'artificial-image-generator' ) }
							</th>
							<th>
								{ __( 'Source', 'artificial-image-generator' ) }
							</th>
							<th>
								{ __( 'Result', 'artificial-image-generator' ) }
							</th>
						</tr>
					</thead>
					<tbody>
						{ data.items.map( ( item ) => (
							<tr key={ item.id }>
								<td>
									{ dateI18n( format, item.date ) }
									{ item.user && (
										<span className="aimg-log__meta">
											{ item.user }
										</span>
									) }
								</td>
								<td>
									{ item.post ? (
										<a href={ item.post.link || undefined }>
											{ item.post.title ||
												sprintf(
													/* translators: %d: post ID */
													__(
														'Post #%d',
														'artificial-image-generator'
													),
													item.post.id
												) }
										</a>
									) : (
										'—'
									) }
								</td>
								<td>
									{ SOURCES[ item.source ] || item.source }
									{ ( item.provider || item.model ) && (
										<span className="aimg-log__meta">
											{ [ item.provider, item.model ]
												.filter( Boolean )
												.join( ' · ' ) }
										</span>
									) }
								</td>
								<td>
									{ 'success' === item.status ? (
										<span className="aimg-log__ok">
											{ item.image && (
												<img
													src={ item.image }
													alt=""
													width="32"
													height="32"
												/>
											) }
											{ __(
												'Made',
												'artificial-image-generator'
											) }
										</span>
									) : (
										<span className="aimg-log__error">
											{ item.message || item.code }
										</span>
									) }
								</td>
							</tr>
						) ) }
					</tbody>
				</table>
			) }
			{ data && pages > 1 && (
				<div className="aimg-log__pages">
					<Button
						variant="tertiary"
						disabled={ page <= 1 }
						onClick={ () => setPage( page - 1 ) }
					>
						{ __( 'Newer', 'artificial-image-generator' ) }
					</Button>
					<span>
						{ sprintf(
							/* translators: 1: page, 2: number of pages */
							__(
								'Page %1$d of %2$d',
								'artificial-image-generator'
							),
							page,
							pages
						) }
					</span>
					<Button
						variant="tertiary"
						disabled={ page >= pages }
						onClick={ () => setPage( page + 1 ) }
					>
						{ __( 'Older', 'artificial-image-generator' ) }
					</Button>
				</div>
			) }
		</div>
	);
}
