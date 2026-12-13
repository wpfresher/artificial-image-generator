/**
 * Canvas zoom levels.
 */
export const ZOOM_MIN = 0.1;
export const ZOOM_MAX = 4;
const ZOOM_LEVELS = [ 0.1, 0.25, 0.5, 0.75, 1, 1.5, 2, 3, 4 ];

/**
 * The next zoom level up or down from a scale.
 *
 * @param {number} scale     Current scale.
 * @param {number} direction 1 to zoom in, -1 to zoom out.
 * @return {number} Scale.
 */
export function stepZoom( scale, direction ) {
	const next =
		direction > 0
			? ZOOM_LEVELS.find( ( level ) => level > scale + 0.001 )
			: [ ...ZOOM_LEVELS ]
					.reverse()
					.find( ( level ) => level < scale - 0.001 );
	return next || ( direction > 0 ? ZOOM_MAX : ZOOM_MIN );
}
