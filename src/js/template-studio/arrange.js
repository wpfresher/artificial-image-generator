/**
 * Align and distribute boxed layers. One layer aligns to the canvas, several
 * to the box around them. Rotation is ignored: boxes are aligned unrotated.
 */

/**
 * Box changes that align layers.
 *
 * @param {Object[]} layers Boxed layers.
 * @param {Object}   canvas Document canvas.
 * @param {string}   edge   left, center, right, top, middle or bottom.
 * @return {Object} Layer ID => { box }.
 */
export function align( layers, canvas, edge ) {
	const bounds =
		layers.length > 1
			? boundsOf( layers )
			: { x: 0, y: 0, w: canvas.width, h: canvas.height };
	const changes = {};

	layers.forEach( ( layer ) => {
		const box = { ...layer.box };
		switch ( edge ) {
			case 'left':
				box.x = bounds.x;
				break;
			case 'center':
				box.x = Math.round( bounds.x + ( bounds.w - box.w ) / 2 );
				break;
			case 'right':
				box.x = bounds.x + bounds.w - box.w;
				break;
			case 'top':
				box.y = bounds.y;
				break;
			case 'middle':
				box.y = Math.round( bounds.y + ( bounds.h - box.h ) / 2 );
				break;
			case 'bottom':
				box.y = bounds.y + bounds.h - box.h;
				break;
		}
		if ( box.x !== layer.box.x || box.y !== layer.box.y ) {
			changes[ layer.id ] = { box };
		}
	} );

	return changes;
}

/**
 * Box changes that space three or more layers evenly between the outer two.
 *
 * @param {Object[]} layers Boxed layers.
 * @param {string}   axis   x (horizontally) or y (vertically).
 * @return {Object} Layer ID => { box }.
 */
export function distribute( layers, axis ) {
	if ( layers.length < 3 ) {
		return {};
	}

	const size = axis === 'x' ? 'w' : 'h';
	const sorted = [ ...layers ].sort(
		( a, b ) => a.box[ axis ] - b.box[ axis ]
	);
	const first = sorted[ 0 ].box;
	const last = sorted[ sorted.length - 1 ].box;
	const used = sorted.reduce( ( sum, layer ) => sum + layer.box[ size ], 0 );
	const gap =
		( last[ axis ] + last[ size ] - first[ axis ] - used ) /
		( sorted.length - 1 );
	const changes = {};
	let position = first[ axis ];

	sorted.forEach( ( layer ) => {
		const value = Math.round( position );
		if ( value !== layer.box[ axis ] ) {
			changes[ layer.id ] = { box: { ...layer.box, [ axis ]: value } };
		}
		position += layer.box[ size ] + gap;
	} );

	return changes;
}

/**
 * Box changes that move layers by an offset.
 *
 * @param {Object[]} layers Boxed layers.
 * @param {number}   dx     Horizontal offset.
 * @param {number}   dy     Vertical offset.
 * @return {Object} Layer ID => { box }.
 */
export function move( layers, dx, dy ) {
	const changes = {};
	layers.forEach( ( layer ) => {
		changes[ layer.id ] = {
			box: { ...layer.box, x: layer.box.x + dx, y: layer.box.y + dy },
		};
	} );
	return changes;
}

/**
 * The box around layers.
 *
 * @param {Object[]} layers Boxed layers.
 * @return {Object} { x, y, w, h }.
 */
export function boundsOf( layers ) {
	const x = Math.min( ...layers.map( ( l ) => l.box.x ) );
	const y = Math.min( ...layers.map( ( l ) => l.box.y ) );
	const right = Math.max( ...layers.map( ( l ) => l.box.x + l.box.w ) );
	const bottom = Math.max( ...layers.map( ( l ) => l.box.y + l.box.h ) );
	return { x, y, w: right - x, h: bottom - y };
}
