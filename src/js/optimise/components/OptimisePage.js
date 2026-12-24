const { __ } = wp.i18n;
const { applyFilters } = wp.hooks;

import Cleanup from './Cleanup';
import Convert from './Convert';
import Restore from './Restore';
import Watermark from './Watermark';

function panels( data ) {
	try {
		return applyFilters( 'aimg.optimise.panels', null, data );
	} catch ( e ) {
		// eslint-disable-next-line no-console
		console.error( e );
		return null;
	}
}

export default function OptimisePage() {
	const data = window.aimgOptimise;

	return (
		<div className="aimg-optimise">
			<div className="aimg-page__header">
				<div>
					<h1 className="aimg-page__title">
						{ __(
							'Optimize Images',
							'artificial-image-generator'
						) }
					</h1>
					<p className="aimg-page__subtitle">
						{ __(
							'Smaller files, watermarks and a tidy Media Library. Originals are always kept. Keep this page open while a task runs.',
							'artificial-image-generator'
						) }
					</p>
				</div>
			</div>
			<Convert data={ data } />
			<Watermark data={ data } />
			{ panels( data ) }
			<Cleanup />
			<Restore />
		</div>
	);
}
