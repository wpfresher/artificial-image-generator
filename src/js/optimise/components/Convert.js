const { __, _n, sprintf } = wp.i18n;
const { useState } = wp.element;
const { RangeControl, SelectControl } = wp.components;

import fileSize from '../../components/file-size';
import useBatch from '../use-batch';
import BatchActions from './BatchActions';
import ScopeControl from './ScopeControl';

export default function Convert( { data } ) {
	const [ format, setFormat ] = useState(
		data.formats[ data.format ]
			? data.format
			: Object.keys( data.formats )[ 0 ] || ''
	);
	const [ quality, setQuality ] = useState( data.quality );
	const [ scope, setScope ] = useState( 'generated' );
	const batch = useBatch(
		{ task: 'convert', format, quality, scope },
		() => ( {
			method: 'POST',
			data: { format: format || 'same', quality },
		} )
	);
	const { result, total } = batch;
	const saved = result ? result.before - result.after : 0;

	return (
		<section className="aimg-optimise__card">
			<h2>
				{ __( 'Convert and compress', 'artificial-image-generator' ) }
			</h2>
			<p>
				{ __(
					'Make image files smaller, so pages load faster. Images that would not get smaller are left as they are. Your posts show the new files without being edited, and the originals are kept.',
					'artificial-image-generator'
				) }
			</p>
			<div className="aimg-optimise__fields">
				<SelectControl
					label={ __( 'Format', 'artificial-image-generator' ) }
					value={ format }
					options={ [
						...Object.keys( data.formats ).map( ( value ) => ( {
							value,
							label: data.formats[ value ],
						} ) ),
						{
							value: '',
							label: __(
								'Keep the format, only compress (JPEG and WebP)',
								'artificial-image-generator'
							),
						},
					] }
					onChange={ setFormat }
					disabled={ batch.running }
					__nextHasNoMarginBottom
					__next40pxDefaultSize
				/>
				<ScopeControl
					value={ scope }
					onChange={ setScope }
					disabled={ batch.running }
				/>
				<RangeControl
					label={ __( 'Quality', 'artificial-image-generator' ) }
					value={ quality }
					min={ 30 }
					max={ 100 }
					onChange={ setQuality }
					disabled={ batch.running }
					__nextHasNoMarginBottom
					__next40pxDefaultSize
				/>
			</div>
			{ total !== null && (
				<p className="aimg-optimise__count">
					{ total > 0
						? sprintf(
								/* translators: %d: number of images */
								_n(
									'%d image to convert.',
									'%d images to convert.',
									total,
									'artificial-image-generator'
								),
								total
							)
						: __(
								'Nothing left to convert.',
								'artificial-image-generator'
							) }
				</p>
			) }
			<BatchActions
				batch={ batch }
				label={ __( 'Convert images', 'artificial-image-generator' ) }
				summary={
					saved > 0 &&
					sprintf(
						/* translators: %s: file size */
						__(
							'Files are %s smaller.',
							'artificial-image-generator'
						),
						fileSize( saved )
					)
				}
			/>
		</section>
	);
}
