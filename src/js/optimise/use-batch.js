const { useCallback, useEffect, useRef, useState } = wp.element;
const apiFetch = wp.apiFetch;
const { addQueryArgs } = wp.url;

const PATH = '/aimg/v1/optimise';
const MAX_FAILURES_IN_A_ROW = 3;

// Sent when a task ends, so the other tasks count again.
const DONE = 'aimg-optimise-done';

/**
 * Goes through the images of a task, one request at a time from this page.
 *
 * @param {Object}   query Query of the task.
 * @param {Function} send  Receives an image ID, returns the request for it.
 */
export default function useBatch( query, send ) {
	const [ total, setTotal ] = useState( null );
	const [ running, setRunning ] = useState( false );
	const [ result, setResult ] = useState( null );
	const [ error, setError ] = useState( null );
	const stop = useRef( false );
	const key = JSON.stringify( query );

	const count = useCallback(
		() =>
			apiFetch( {
				path: addQueryArgs( PATH, {
					...JSON.parse( key ),
					per_page: 1,
				} ),
			} ).then( ( response ) => response.total ),
		[ key ]
	);

	useEffect( () => {
		let current = true;
		const refresh = () =>
			count()
				.then( ( number ) => current && setTotal( number ) )
				.catch( ( e ) => current && setError( e.message ) );

		setTotal( null );
		refresh();
		window.addEventListener( DONE, refresh );

		return () => {
			current = false;
			window.removeEventListener( DONE, refresh );
		};
	}, [ count ] );

	useEffect(
		() => () => {
			stop.current = true;
		},
		[]
	);

	const run = async () => {
		const tally = { done: 0, skipped: 0, failed: 0, before: 0, after: 0 };
		let after = 0;
		let inARow = 0;

		stop.current = false;
		setRunning( true );
		setError( null );
		setResult( { ...tally, of: total } );

		try {
			while ( ! stop.current ) {
				const { ids } = await apiFetch( {
					path: addQueryArgs( PATH, { ...query, after } ),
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
						const image = await apiFetch( {
							...send( id ),
							path: `${ PATH }/${ id }`,
						} );
						inARow = 0;
						tally.done++;
						tally.before += image.original.bytes;
						tally.after += image.bytes;
					} catch ( e ) {
						if (
							e.code === 'aimg_not_smaller' ||
							e.code === 'aimg_animated'
						) {
							inARow = 0;
							tally.skipped++;
						} else {
							inARow++;
							tally.failed++;

							if ( inARow >= MAX_FAILURES_IN_A_ROW ) {
								throw e;
							}
						}
					}

					setResult( { ...tally, of: total } );
				}
			}
		} catch ( e ) {
			setError( e.message );
		}

		setRunning( false );
		window.dispatchEvent( new Event( DONE ) );
	};

	return {
		total,
		running,
		result,
		error,
		run,
		cancel: () => {
			stop.current = true;
		},
		clearError: () => setError( null ),
	};
}
