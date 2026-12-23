const { __, _n, sprintf } = wp.i18n;
const { useEffect, useRef, useState } = wp.element;
const apiFetch = wp.apiFetch;
const { Button, Notice } = wp.components;

const PATH = '/aimg/v1/alt-text';

// Errors that would repeat for every image, so the run stops.
const FATAL = [ 'aimg_rate_limited', 'aimg_no_text_key', 'rest_forbidden' ];
const MAX_FAILURES_IN_A_ROW = 3;

/**
 * Writes alt text for images without any, one request at a time from this page.
 */
export default function AltText() {
	const [ total, setTotal ] = useState( null );
	const [ ready, setReady ] = useState( true );
	const [ running, setRunning ] = useState( false );
	const [ made, setMade ] = useState( [] );
	const [ failed, setFailed ] = useState( 0 );
	const [ message, setMessage ] = useState( null );
	const stop = useRef( false );

	const count = () =>
		apiFetch( { path: `${ PATH }?per_page=1` } ).then( ( response ) => {
			setTotal( response.total );
			setReady( response.ready );
		} );

	useEffect( () => {
		count().catch( () => {} );

		return () => {
			stop.current = true;
		};
	}, [] );

	const run = async () => {
		let after = 0;
		let inARow = 0;

		stop.current = false;
		setRunning( true );
		setMade( [] );
		setFailed( 0 );
		setMessage( null );

		try {
			while ( ! stop.current ) {
				const { ids } = await apiFetch( {
					path: `${ PATH }?after=${ after }&per_page=20`,
				} );

				if ( ! ids.length ) {
					break;
				}

				for ( const id of ids ) {
					if ( stop.current ) {
						break;
					}

					after = id;

					try {
						const item = await apiFetch( {
							path: `${ PATH }/${ id }`,
							method: 'POST',
						} );
						inARow = 0;
						setMade( ( items ) => [ item, ...items ] );
					} catch ( error ) {
						// Written by someone else in the meantime.
						if ( error.code === 'aimg_alt_exists' ) {
							continue;
						}

						inARow++;
						setFailed( ( number ) => number + 1 );

						if (
							FATAL.includes( error.code ) ||
							inARow >= MAX_FAILURES_IN_A_ROW
						) {
							throw error;
						}
					}
				}
			}
		} catch ( error ) {
			setMessage( error.message );
		}

		setRunning( false );
		count().catch( () => {} );
	};

	if ( total === null || ( total === 0 && ! made.length ) ) {
		return null;
	}

	return (
		<div className="aimg-bulk__card aimg-bulk__alt">
			<h2 className="aimg-bulk__alt-title">
				{ __( 'Missing alt text', 'artificial-image-generator' ) }
			</h2>
			<p>
				{ total > 0
					? sprintf(
							/* translators: %d: number of images */
							_n(
								'%d image in the Media Library has no alt text. AI can look at it and write one.',
								'%d images in the Media Library have no alt text. AI can look at each one and write it.',
								total,
								'artificial-image-generator'
							),
							total
						)
					: __(
							'Every image has alt text now.',
							'artificial-image-generator'
						) }
			</p>
			<p className="aimg-bulk__more">
				{ __(
					'Each image is one request to your OpenAI or Gemini key and counts towards the hourly AI limit. Alt text you wrote is never changed. Keep this page open while it runs. Check the results: AI can miss what matters about an image.',
					'artificial-image-generator'
				) }
			</p>
			{ ! ready && (
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'Add an OpenAI or Gemini API key under Settings → AI Service to write alt text.',
						'artificial-image-generator'
					) }
				</Notice>
			) }
			{ message && (
				<Notice status="error" onRemove={ () => setMessage( null ) }>
					{ message }
				</Notice>
			) }
			<div className="aimg-bulk__alt-actions">
				{ running ? (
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
						variant="primary"
						onClick={ run }
						disabled={ ! ready || total === 0 }
						__next40pxDefaultSize
					>
						{ __(
							'Write missing alt text',
							'artificial-image-generator'
						) }
					</Button>
				) }
				<span aria-live="polite">
					{ ( running || made.length > 0 || failed > 0 ) &&
						sprintf(
							/* translators: 1: number of alt texts written, 2: number of failures */
							__(
								'%1$d written, %2$d failed',
								'artificial-image-generator'
							),
							made.length,
							failed
						) }
				</span>
			</div>
			{ made.length > 0 && (
				<ul className="aimg-bulk__list aimg-bulk__alt-list">
					{ made.slice( 0, 50 ).map( ( item ) => (
						<li key={ item.id } className="aimg-bulk__row">
							<img src={ item.thumb } alt="" />
							<a
								href={ `post.php?post=${ item.id }&action=edit` }
							>
								{ item.alt }
							</a>
						</li>
					) ) }
				</ul>
			) }
		</div>
	);
}
