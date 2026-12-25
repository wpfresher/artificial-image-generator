const { __, _n, sprintf } = wp.i18n;
const { useState } = wp.element;
const { Button, Modal } = wp.components;

import useBatch from '../use-batch';
import BatchActions from './BatchActions';

export default function Restore() {
	const [ asking, setAsking ] = useState( false );
	const batch = useBatch( { task: 'restore', scope: 'all' }, () => ( {
		method: 'DELETE',
	} ) );
	const { total } = batch;

	if ( ! total && ! batch.result ) {
		return null;
	}

	return (
		<section className="aimg-optimise__card">
			<h2>{ __( 'Restore originals', 'artificial-image-generator' ) }</h2>
			<p>
				{ __(
					'Undo every conversion, crop, resize and watermark. To restore a single image, open it in the Media Library.',
					'artificial-image-generator'
				) }
			</p>
			{ total !== null && (
				<p className="aimg-optimise__count">
					{ sprintf(
						/* translators: %d: number of images */
						_n(
							'%d changed image has its original kept.',
							'%d changed images have their originals kept.',
							total,
							'artificial-image-generator'
						),
						total
					) }
				</p>
			) }
			<BatchActions
				batch={ batch }
				label={ __( 'Restore all…', 'artificial-image-generator' ) }
				onStart={ () => setAsking( true ) }
			/>
			{ asking && (
				<Modal
					title={ __(
						'Restore all originals?',
						'artificial-image-generator'
					) }
					onRequestClose={ () => setAsking( false ) }
					size="small"
				>
					<p>
						{ __(
							'All changes made here and in the image editor are undone, including watermarks.',
							'artificial-image-generator'
						) }
					</p>
					<div className="aimg-optimise__actions">
						<Button
							variant="primary"
							onClick={ () => {
								setAsking( false );
								batch.run();
							} }
							__next40pxDefaultSize
						>
							{ __(
								'Restore originals',
								'artificial-image-generator'
							) }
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
