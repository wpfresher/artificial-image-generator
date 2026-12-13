/**
 * Above the canvas: zoom controls, and align and distribute for the selected layers.
 */
import { align, distribute } from '../arrange';
import { ZOOM_MAX, ZOOM_MIN, stepZoom } from './zoom';

const { createElement: el } = wp.element;
const { Button, SelectControl } = wp.components;
const { __, sprintf } = wp.i18n;

// 20 × 20 icons: a guide line and two bars, drawn for each alignment.
const icon = ( lines ) =>
	el(
		'svg',
		{
			width: 20,
			height: 20,
			viewBox: '0 0 20 20',
			'aria-hidden': true,
			focusable: false,
		},
		lines.map( ( [ x, y, w, h ], i ) =>
			el( 'rect', {
				key: i,
				x,
				y,
				width: w,
				height: h,
				rx: i ? 1 : 0,
				fill: 'currentColor',
				opacity: i ? 1 : 0.6,
			} )
		)
	);

const ALIGN = [
	[
		'left',
		__( 'Align left', 'artificial-image-generator' ),
		[
			[ 3, 2, 1.5, 16 ],
			[ 5, 5, 11, 3 ],
			[ 5, 12, 7, 3 ],
		],
	],
	[
		'center',
		__( 'Align centers horizontally', 'artificial-image-generator' ),
		[
			[ 9.25, 2, 1.5, 16 ],
			[ 4, 5, 12, 3 ],
			[ 6, 12, 8, 3 ],
		],
	],
	[
		'right',
		__( 'Align right', 'artificial-image-generator' ),
		[
			[ 15.5, 2, 1.5, 16 ],
			[ 4, 5, 11, 3 ],
			[ 8, 12, 7, 3 ],
		],
	],
	[
		'top',
		__( 'Align top', 'artificial-image-generator' ),
		[
			[ 2, 3, 16, 1.5 ],
			[ 5, 5, 3, 11 ],
			[ 12, 5, 3, 7 ],
		],
	],
	[
		'middle',
		__( 'Align centers vertically', 'artificial-image-generator' ),
		[
			[ 2, 9.25, 16, 1.5 ],
			[ 5, 4, 3, 12 ],
			[ 12, 6, 3, 8 ],
		],
	],
	[
		'bottom',
		__( 'Align bottom', 'artificial-image-generator' ),
		[
			[ 2, 15.5, 16, 1.5 ],
			[ 5, 4, 3, 11 ],
			[ 12, 8, 3, 7 ],
		],
	],
];

const DISTRIBUTE = [
	[
		'x',
		__( 'Distribute horizontally', 'artificial-image-generator' ),
		[
			[ 1, 2, 1.5, 16 ],
			[ 4, 6, 3, 8 ],
			[ 13, 6, 3, 8 ],
			[ 17.5, 2, 1.5, 16 ],
		],
	],
	[
		'y',
		__( 'Distribute vertically', 'artificial-image-generator' ),
		[
			[ 2, 1, 16, 1.5 ],
			[ 6, 4, 8, 3 ],
			[ 6, 13, 8, 3 ],
			[ 2, 17.5, 16, 1.5 ],
		],
	],
];

const PRESETS = [ 0.25, 0.5, 1, 2, 4 ];

export default function CanvasBar( {
	scale,
	fit,
	onZoom,
	layers,
	canvas,
	onChangeLayers,
} ) {
	const percent = Math.round( scale * 100 );
	const options = [
		{
			value: 'fit',
			label: fit
				? sprintf(
						/* translators: %d: zoom percentage */
						__( 'Fit (%d%%)', 'artificial-image-generator' ),
						percent
					)
				: __( 'Fit to screen', 'artificial-image-generator' ),
		},
		...( fit || PRESETS.includes( scale )
			? []
			: [ { value: String( scale ), label: percent + '%' } ] ),
		...PRESETS.map( ( value ) => ( {
			value: String( value ),
			label: Math.round( value * 100 ) + '%',
		} ) ),
	];

	return el(
		'div',
		{
			className: 'aimg-studio__canvasbar',
			role: 'toolbar',
			'aria-label': __( 'Canvas', 'artificial-image-generator' ),
		},
		el(
			'div',
			{ className: 'aimg-studio__zoom' },
			el( Button, {
				icon: 'minus',
				size: 'small',
				label: __( 'Zoom out (Ctrl -)', 'artificial-image-generator' ),
				disabled: scale <= ZOOM_MIN,
				onClick: () => onZoom( stepZoom( scale, -1 ) ),
			} ),
			el( SelectControl, {
				label: __( 'Zoom', 'artificial-image-generator' ),
				hideLabelFromVision: true,
				size: 'compact',
				value: fit ? 'fit' : String( scale ),
				options,
				onChange: ( value ) =>
					onZoom( value === 'fit' ? 'fit' : Number( value ) ),
				__nextHasNoMarginBottom: true,
			} ),
			el( Button, {
				icon: 'plus',
				size: 'small',
				label: __( 'Zoom in (Ctrl +)', 'artificial-image-generator' ),
				disabled: scale >= ZOOM_MAX,
				onClick: () => onZoom( stepZoom( scale, 1 ) ),
			} )
		),
		el(
			'div',
			{ className: 'aimg-studio__arrange' },
			ALIGN.map( ( [ edge, label, lines ] ) =>
				el( Button, {
					key: edge,
					icon: icon( lines ),
					size: 'small',
					label:
						layers.length > 1
							? label
							: sprintf(
									/* translators: %s: alignment, e.g. Align left */
									__(
										'%s on the canvas',
										'artificial-image-generator'
									),
									label
								),
					disabled: ! layers.length || ! canvas,
					onClick: () =>
						onChangeLayers( align( layers, canvas, edge ) ),
				} )
			),
			el( 'span', { className: 'aimg-studio__arrange-sep' } ),
			DISTRIBUTE.map( ( [ axis, label, lines ] ) =>
				el( Button, {
					key: axis,
					icon: icon( lines ),
					size: 'small',
					label,
					disabled: layers.length < 3,
					onClick: () => onChangeLayers( distribute( layers, axis ) ),
				} )
			)
		)
	);
}
