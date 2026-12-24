const { __ } = wp.i18n;
const { useEffect, useState } = wp.element;
const apiFetch = wp.apiFetch;
const { Notice, Spinner } = wp.components;
const { applyFilters } = wp.hooks;

import AltText from './AltText';
import Filters from './Filters';
import Progress from './Progress';
import ProTeaser from './ProTeaser';

import { PATH } from '../path';

const ACTIVE = [ 'running', 'paused' ];

function panels( context ) {
	try {
		return applyFilters( 'aimg.bulk.panels', null, context );
	} catch ( e ) {
		// eslint-disable-next-line no-console
		console.error( e );
		return null;
	}
}

export default function BulkPage() {
	const [ data, setData ] = useState( null );
	const [ run, setRun ] = useState( null );
	const [ error, setError ] = useState( null );

	useEffect( () => {
		apiFetch( { path: PATH } )
			.then( ( response ) => {
				setData( response );
				setRun( response.run );
			} )
			.catch( ( e ) => setError( e.message ) );
	}, [] );

	const active = run && ACTIVE.includes( run.status );

	useEffect( () => {
		if ( ! active ) {
			return;
		}

		const timer = setInterval( () => {
			apiFetch( { path: PATH } )
				.then( ( response ) => setRun( response.run ) )
				.catch( () => {} );
		}, 3000 );

		return () => clearInterval( timer );
	}, [ active ] );

	let body;

	if ( ! data ) {
		body = error ? (
			<Notice status="error" isDismissible={ false }>
				{ error }
			</Notice>
		) : (
			<div className="aimg-bulk__loading">
				<Spinner />
			</div>
		);
	} else if ( run && run.status !== 'idle' ) {
		body = <Progress run={ run } onChange={ setRun } />;
	} else {
		body = (
			<>
				<Filters data={ data } onStart={ setRun } />
				<AltText />
				<ProTeaser />
			</>
		);
	}

	return (
		<div className="aimg-bulk">
			<div className="aimg-page__header">
				<div>
					<h1 className="aimg-page__title">
						{ __( 'Bulk Generate', 'artificial-image-generator' ) }
					</h1>
					<p className="aimg-page__subtitle">
						{ __(
							'Create featured images for posts you already have, in the background, and write missing alt text.',
							'artificial-image-generator'
						) }
					</p>
				</div>
			</div>
			{ body }
			{ data && panels( { data, run, active, setRun } ) }
		</div>
	);
}
