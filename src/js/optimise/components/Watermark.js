const { __, _n, sprintf } = wp.i18n;
const { createInterpolateElement, useState } = wp.element;

import useBatch from '../use-batch';
import BatchActions from './BatchActions';
import ScopeControl from './ScopeControl';

export default function Watermark( { data } ) {
	const [ scope, setScope ] = useState( 'generated' );
	const batch = useBatch( { task: 'watermark', scope }, () => ( {
		method: 'POST',
		data: { watermark: true },
	} ) );
	const { total } = batch;

	return (
		<section className="aimg-optimise__card">
			<h2>{ __( 'Watermark', 'artificial-image-generator' ) }</h2>
			<p>
				{ createInterpolateElement(
					data.watermarkReady
						? __(
								'Add your text or logo to images. Change how it looks under <a>Settings → Optimize</a>, then run this again to update images with the old watermark. Your site logo and icon are left out.',
								'artificial-image-generator'
							)
						: __(
								'Set up a text or logo under <a>Settings → Optimize</a> to add it to your images.',
								'artificial-image-generator'
							),
					{
						// eslint-disable-next-line jsx-a11y/anchor-has-content
						a: <a href={ data.settingsUrl } />,
					}
				) }
			</p>
			{ data.watermarkReady && (
				<>
					<div className="aimg-optimise__fields">
						<ScopeControl
							value={ scope }
							onChange={ setScope }
							disabled={ batch.running }
						/>
					</div>
					{ total !== null && (
						<p className="aimg-optimise__count">
							{ total > 0
								? sprintf(
										/* translators: %d: number of images */
										_n(
											'%d image without the current watermark.',
											'%d images without the current watermark.',
											total,
											'artificial-image-generator'
										),
										total
									)
								: __(
										'All of these images have the watermark.',
										'artificial-image-generator'
									) }
						</p>
					) }
					<BatchActions
						batch={ batch }
						label={ __(
							'Add watermark',
							'artificial-image-generator'
						) }
					/>
				</>
			) }
		</section>
	);
}
