const { __ } = wp.i18n;
const { useRef } = wp.element;

const CORNERS = [ 'nw', 'ne', 'sw', 'se' ];
const MIN = 0.03;
const STEP = 0.01;

const clamp = ( value, min, max ) => Math.max( min, Math.min( max, value ) );

/**
 * A crop box over an image. Drag it, drag a corner, or use the arrow keys on either.
 *
 * @param {Object}      props
 * @param {string}      props.src      Image address.
 * @param {Object}      props.box      { x, y, w, h }, 0–1.
 * @param {number|null} props.ratio    Width / height to keep, relative to the image's own shape.
 * @param {Function}    props.onChange Receives the new box.
 */
export default function CropBox( { src, box, ratio, onChange } ) {
	const stage = useRef();
	const drag = useRef( null );

	const move = ( start, dx, dy ) =>
		onChange( {
			...start,
			x: clamp( start.x + dx, 0, 1 - start.w ),
			y: clamp( start.y + dy, 0, 1 - start.h ),
		} );

	const resize = ( start, corner, dx, dy ) => {
		const west = corner.includes( 'w' );
		const north = corner.includes( 'n' );
		const right = start.x + start.w;
		const bottom = start.y + start.h;
		const maxW = west ? right : 1 - start.x;
		const maxH = north ? bottom : 1 - start.y;
		let w = clamp( start.w + ( west ? -dx : dx ), MIN, maxW );
		let h = clamp( start.h + ( north ? -dy : dy ), MIN, maxH );

		if ( ratio ) {
			w = Math.min(
				Math.abs( dx ) >= Math.abs( dy ) ? w : h * ratio,
				maxW,
				maxH * ratio
			);
			h = w / ratio;
		}

		onChange( {
			x: west ? right - w : start.x,
			y: north ? bottom - h : start.y,
			w,
			h,
		} );
	};

	const change = ( start, corner, dx, dy ) =>
		corner ? resize( start, corner, dx, dy ) : move( start, dx, dy );

	const onPointerDown = ( corner ) => ( event ) => {
		event.preventDefault();
		event.stopPropagation();
		event.currentTarget.focus();
		event.currentTarget.setPointerCapture( event.pointerId );
		drag.current = {
			corner,
			start: box,
			x: event.clientX,
			y: event.clientY,
		};
	};

	const onPointerMove = ( event ) => {
		if ( ! drag.current ) {
			return;
		}

		const { width, height } = stage.current.getBoundingClientRect();
		const { corner, start, x, y } = drag.current;

		change(
			start,
			corner,
			( event.clientX - x ) / width,
			( event.clientY - y ) / height
		);
	};

	const onPointerUp = () => {
		drag.current = null;
	};

	const onKeyDown = ( corner ) => ( event ) => {
		const keys = {
			ArrowLeft: [ -STEP, 0 ],
			ArrowRight: [ STEP, 0 ],
			ArrowUp: [ 0, -STEP ],
			ArrowDown: [ 0, STEP ],
		};

		if ( keys[ event.key ] ) {
			event.preventDefault();
			event.stopPropagation();
			change( box, corner, ...keys[ event.key ] );
		}
	};

	const handlers = ( corner ) => ( {
		onPointerDown: onPointerDown( corner ),
		onPointerMove,
		onPointerUp,
		onPointerCancel: onPointerUp,
		onKeyDown: onKeyDown( corner ),
	} );

	return (
		<div className="aimg-editor__stage" ref={ stage }>
			<img src={ src } alt="" draggable={ false } />
			<div
				className="aimg-editor__crop"
				role="button"
				tabIndex={ 0 }
				aria-label={ __(
					'Crop area. Use the arrow keys to move it.',
					'artificial-image-generator'
				) }
				style={ {
					left: `${ box.x * 100 }%`,
					top: `${ box.y * 100 }%`,
					width: `${ box.w * 100 }%`,
					height: `${ box.h * 100 }%`,
				} }
				{ ...handlers( '' ) }
			>
				{ CORNERS.map( ( corner ) => (
					<span
						key={ corner }
						className={ `aimg-editor__handle is-${ corner }` }
						role="button"
						tabIndex={ 0 }
						aria-label={ __(
							'Crop corner. Use the arrow keys to resize.',
							'artificial-image-generator'
						) }
						{ ...handlers( corner ) }
					/>
				) ) }
			</div>
		</div>
	);
}
