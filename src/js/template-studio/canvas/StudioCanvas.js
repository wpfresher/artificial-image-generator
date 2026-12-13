/**
 * The design canvas: draws the document with Konva and turns drag, resize and
 * rotate on the selected layers into store updates. Zoom 10–400 % (Ctrl/⌘ +
 * wheel, Ctrl/⌘ + = / - / 0 / 1), Space + drag to pan, Shift + click or drag a
 * box on the canvas to select several layers.
 */
import Konva from './konva';
import { drawLayer, isBoxed } from '../registry';
import { attachmentUrl } from '../api';
import { ensureFont, fontFamily } from './fonts';
import { move } from '../arrange';
import CanvasBar from './CanvasBar';
import { ZOOM_MAX, ZOOM_MIN, stepZoom } from './zoom';

const { createElement: el, useEffect, useRef, useState } = wp.element;
const { __ } = wp.i18n;

const inField = ( target ) =>
	!! target.closest(
		'input, textarea, select, [contenteditable="true"], .media-modal'
	);

export default function StudioCanvas( {
	doc,
	selectedId,
	selectedIds = selectedId ? [ selectedId ] : [],
	onSelect,
	onSelectMany = () => {},
	onChangeLayer,
	onChangeLayers = () => {},
	data,
	tags,
	images: sources,
	fonts,
} ) {
	const [ zoom, setZoom ] = useState( 'fit' );
	const [ panning, setPanning ] = useState( false );
	const scaleRef = useRef( 1 );
	const container = useRef( null );
	const stage = useRef( null );
	const content = useRef( null );
	const ui = useRef( null );
	const transformer = useRef( null );
	const images = useRef( new Map() );
	const [ width, setWidth ] = useState( 0 );
	const [ version, setVersion ] = useState( 0 );
	const refresh = () => setVersion( ( v ) => v + 1 );
	const guides = useRef( [] );

	const clearGuides = () => {
		guides.current.forEach( ( line ) => line.destroy() );
		guides.current = [];
		if ( ui.current ) {
			ui.current.batchDraw();
		}
	};

	// Snap the dragged layer's edges and center to the canvas and other layers.
	const snap = ( node, layer, current, scale, disabled ) => {
		clearGuides();
		if ( disabled ) {
			return;
		}
		const { width: cw, height: ch } = current.canvas;
		const threshold = 6 / scale;
		const targets = { x: [ 0, cw / 2, cw ], y: [ 0, ch / 2, ch ] };
		current.layers.forEach( ( other ) => {
			if ( other.id !== layer.id && other.visible && other.box ) {
				const ob = other.box;
				targets.x.push( ob.x, ob.x + ob.w / 2, ob.x + ob.w );
				targets.y.push( ob.y, ob.y + ob.h / 2, ob.y + ob.h );
			}
		} );

		const { w, h } = layer.box;
		const axis = ( center, half, list ) => {
			let best = null;
			[ -half, 0, half ].forEach( ( offset ) =>
				list.forEach( ( target ) => {
					const delta = target - ( center + offset );
					if (
						Math.abs( delta ) <= threshold &&
						( ! best || Math.abs( delta ) < Math.abs( best.delta ) )
					) {
						best = { delta, target };
					}
				} )
			);
			return best;
		};

		const sx = axis( node.x(), w / 2, targets.x );
		const sy = axis( node.y(), h / 2, targets.y );
		if ( sx ) {
			node.x( node.x() + sx.delta );
		}
		if ( sy ) {
			node.y( node.y() + sy.delta );
		}

		const style = {
			stroke: '#e0457b',
			strokeWidth: 1 / scale,
			dash: [ 4 / scale, 4 / scale ],
			listening: false,
		};
		if ( sx ) {
			guides.current.push(
				new Konva.Line( {
					points: [ sx.target, 0, sx.target, ch ],
					...style,
				} )
			);
		}
		if ( sy ) {
			guides.current.push(
				new Konva.Line( {
					points: [ 0, sy.target, cw, sy.target ],
					...style,
				} )
			);
		}
		guides.current.forEach( ( line ) => ui.current.add( line ) );
		ui.current.batchDraw();
	};

	useEffect( () => {
		stage.current = new Konva.Stage( {
			container: container.current,
			width: 1,
			height: 1,
		} );
		content.current = new Konva.Layer();
		ui.current = new Konva.Layer();
		transformer.current = new Konva.Transformer( {
			rotateEnabled: true,
			keepRatio: false,
			rotationSnaps: [ 0, 90, 180, 270 ],
			borderStroke: '#3858e9',
			anchorStroke: '#3858e9',
			anchorSize: 9,
		} );
		ui.current.add( transformer.current );
		stage.current.add( content.current, ui.current );

		// Drag a box on the empty canvas to select the layers it touches.
		let marquee = null;
		stage.current.on( 'mousedown touchstart', ( event ) => {
			if ( event.target !== stage.current ) {
				return;
			}
			const start = stage.current.getRelativePointerPosition();
			marquee = {
				start,
				add: !! ( event.evt && event.evt.shiftKey ),
				rect: new Konva.Rect( {
					x: start.x,
					y: start.y,
					fill: 'rgba(56,88,233,0.12)',
					stroke: '#3858e9',
					strokeWidth: 1 / scaleRef.current,
					listening: false,
				} ),
			};
			ui.current.add( marquee.rect );
		} );
		stage.current.on( 'mousemove touchmove', () => {
			if ( ! marquee ) {
				return;
			}
			const point = stage.current.getRelativePointerPosition();
			marquee.rect.setAttrs( {
				x: Math.min( point.x, marquee.start.x ),
				y: Math.min( point.y, marquee.start.y ),
				width: Math.abs( point.x - marquee.start.x ),
				height: Math.abs( point.y - marquee.start.y ),
			} );
			ui.current.batchDraw();
		} );
		const endMarquee = () => {
			if ( ! marquee ) {
				return;
			}
			const box = {
				x: marquee.rect.x(),
				y: marquee.rect.y(),
				w: marquee.rect.width(),
				h: marquee.rect.height(),
			};
			const add = marquee.add;
			marquee.rect.destroy();
			marquee = null;
			ui.current.batchDraw();

			const current = latest.current;
			if ( box.w * current.scale < 3 && box.h * current.scale < 3 ) {
				if ( ! add ) {
					current.onSelect( null );
				}
				return;
			}
			const hits = current.doc.layers
				.filter(
					( layer ) =>
						layer.visible &&
						isBoxed( layer.type ) &&
						layer.box &&
						layer.box.x < box.x + box.w &&
						layer.box.x + layer.box.w > box.x &&
						layer.box.y < box.y + box.h &&
						layer.box.y + layer.box.h > box.y
				)
				.map( ( layer ) => layer.id );
			current.onSelectMany(
				add
					? [
							...current.selectedIds.filter(
								( id ) => ! hits.includes( id )
							),
							...hits,
						]
					: hits
			);
		};
		stage.current.on( 'mouseup touchend', endMarquee );
		window.addEventListener( 'mouseup', endMarquee );

		const observer = new window.ResizeObserver( ( entries ) =>
			setWidth( Math.floor( entries[ 0 ].contentRect.width ) )
		);
		observer.observe( container.current );

		return () => {
			observer.disconnect();
			window.removeEventListener( 'mouseup', endMarquee );
			stage.current.destroy();
		};
	}, [] );

	useEffect( () => {
		if ( ! doc || ! width ) {
			return;
		}

		const { canvas } = doc;
		const scale =
			zoom === 'fit' ? Math.min( 1, width / canvas.width ) : zoom;
		scaleRef.current = scale;
		stage.current.size( {
			width: Math.round( canvas.width * scale ),
			height: Math.round( canvas.height * scale ),
		} );
		stage.current.scale( { x: scale, y: scale } );

		let background = canvas.background;
		const ctx = {
			canvas,
			merge: ( text ) =>
				String( text ).replace(
					/\{([a-z_]+)(?::([A-Za-z0-9_\-]+))?\}/g,
					( match, name, key ) =>
						name === 'custom_field' && key
							? ( tags[ `custom_field:${ key }` ] ??
								`[${ key }]` )
							: ( tags[ name ] ?? '' )
				),
			fontFamily: ( id ) => {
				ensureFont(
					fonts.find( ( font ) => font.id === id ),
					refresh
				);
				return fontFamily( id );
			},
			backgroundColor: () => background,
			sourceLabel: ( layer ) =>
				( data.capabilities.imageSources || {} )[
					layer.source || 'media'
				] || __( 'Image', 'artificial-image-generator' ),
			imageFor: ( layer ) => {
				const source = layer.source || 'media';
				let key = '';
				let url = null;
				if ( source === 'media' ) {
					key = ( layer.attachments || [] )[ 0 ];
				} else if ( sources && sources[ source ] ) {
					url = sources[ source ];
					key = url;
				}
				if ( ! key ) {
					return null;
				}
				const cached = images.current.get( key );
				if ( cached ) {
					return cached === 'loading' || cached === 'missing'
						? null
						: cached;
				}
				images.current.set( key, 'loading' );
				Promise.resolve( url || attachmentUrl( key ) ).then(
					( src ) => {
						if ( ! src ) {
							images.current.set( key, 'missing' );
							return;
						}
						const img = new window.Image();
						img.onload = () => {
							images.current.set( key, img );
							refresh();
						};
						img.onerror = () =>
							images.current.set( key, 'missing' );
						img.src = src;
					}
				);
				return null;
			},
		};

		content.current.destroyChildren();
		content.current.add(
			new Konva.Rect( {
				width: canvas.width,
				height: canvas.height,
				fill: canvas.background,
				listening: false,
			} )
		);

		const selected = new Set( selectedIds );
		const nodes = new Map();
		doc.layers.forEach( ( layer ) => {
			if ( layer.type === 'background' && layer.fill ) {
				background =
					layer.fill.kind === 'palette'
						? layer.fill.colors[ 0 ]
						: layer.fill.color ||
							( layer.fill.stops || [ {} ] )[ 0 ].color ||
							background;
			}

			let node = null;
			try {
				node = drawLayer( layer, ctx );
			} catch ( error ) {
				// One broken layer must not take the editor down.
				window.console.warn(
					'Template Studio: could not draw layer',
					layer.id,
					error
				);
			}
			if ( ! node ) {
				return;
			}

			const boxed = isBoxed( layer.type );
			node.on( 'mousedown touchstart', ( event ) => {
				event.cancelBubble = true;
				if ( event.evt && event.evt.shiftKey ) {
					onSelect( layer.id, true );
				} else if ( ! selected.has( layer.id ) ) {
					onSelect( layer.id );
				}
			} );
			node.on( 'click tap', ( event ) => {
				if (
					! ( event.evt && event.evt.shiftKey ) &&
					selected.size > 1
				) {
					onSelect( layer.id );
				}
			} );

			if ( boxed && selected.has( layer.id ) ) {
				nodes.set( layer.id, { node, layer } );
				node.draggable( true );
			}

			content.current.add( node );
		} );

		// Turn the nodes' new positions, sizes and rotations into box changes.
		const commit = ( transformed ) => {
			const changes = {};
			nodes.forEach( ( { node, layer } ) => {
				const w = transformed
					? Math.max(
							1,
							Math.round(
								layer.box.w * Math.abs( node.scaleX() )
							)
						)
					: layer.box.w;
				const h = transformed
					? Math.max(
							1,
							Math.round(
								layer.box.h * Math.abs( node.scaleY() )
							)
						)
					: layer.box.h;
				changes[ layer.id ] = {
					box: {
						x: Math.round( node.x() - w / 2 ),
						y: Math.round( node.y() - h / 2 ),
						w,
						h,
					},
				};
				if ( transformed ) {
					changes[ layer.id ].rotation =
						Math.round( node.rotation() * 10 ) / 10;
				}
			} );
			if ( nodes.size === 1 ) {
				const [ id ] = nodes.keys();
				onChangeLayer( id, changes[ id ] );
			} else if ( nodes.size > 1 ) {
				onChangeLayers( changes );
			}
		};

		nodes.forEach( ( { node, layer } ) => {
			if ( nodes.size === 1 ) {
				node.on( 'dragmove', ( event ) =>
					snap( node, layer, doc, scale, event.evt.altKey )
				);
			}
			node.on( 'dragend', () => {
				clearGuides();
				commit( false );
			} );
		} );

		transformer.current.off( 'transformend.aimg' );
		transformer.current.on( 'transformend.aimg', () => commit( true ) );
		transformer.current.nodes(
			[ ...nodes.values() ].map( ( { node } ) => node )
		);
		stage.current.batchDraw();
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ doc, selectedIds, width, zoom, version, tags, sources, fonts ] );

	// Arrow keys nudge the selected layers; Shift moves 10 px. Zoom shortcuts.
	const latest = useRef( {} );
	latest.current = {
		doc,
		selectedIds,
		onSelect,
		onSelectMany,
		onChangeLayers,
		scale: scaleRef.current,
	};
	useEffect( () => {
		const nudge = ( event ) => {
			const steps = {
				ArrowLeft: [ -1, 0 ],
				ArrowRight: [ 1, 0 ],
				ArrowUp: [ 0, -1 ],
				ArrowDown: [ 0, 1 ],
			};
			if ( inField( event.target ) ) {
				return;
			}
			const current = latest.current;
			const mod = event.ctrlKey || event.metaKey;

			if ( mod && ( event.key === '=' || event.key === '+' ) ) {
				event.preventDefault();
				setZoom( stepZoom( current.scale, 1 ) );
				return;
			}
			if ( mod && event.key === '-' ) {
				event.preventDefault();
				setZoom( stepZoom( current.scale, -1 ) );
				return;
			}
			if ( mod && event.key === '0' ) {
				event.preventDefault();
				setZoom( 'fit' );
				return;
			}
			if ( mod && event.key === '1' ) {
				event.preventDefault();
				setZoom( 1 );
				return;
			}
			if (
				event.key === ' ' &&
				( event.target === document.body ||
					event.target.closest( '.aimg-studio__stage' ) )
			) {
				if ( event.repeat ) {
					event.preventDefault();
					return;
				}
				event.preventDefault();
				setPanning( true );
				return;
			}
			if ( ! steps[ event.key ] || ! current.doc ) {
				return;
			}
			const layers = current.doc.layers.filter(
				( l ) =>
					current.selectedIds.includes( l.id ) && isBoxed( l.type )
			);
			if ( ! layers.length ) {
				return;
			}
			event.preventDefault();
			const [ dx, dy ] = steps[ event.key ];
			const amount = event.shiftKey ? 10 : 1;
			current.onChangeLayers( move( layers, dx * amount, dy * amount ) );
		};
		const release = ( event ) => {
			if ( event.key === ' ' ) {
				setPanning( false );
			}
		};
		window.addEventListener( 'keydown', nudge );
		window.addEventListener( 'keyup', release );
		window.addEventListener( 'blur', release );
		return () => {
			window.removeEventListener( 'keydown', nudge );
			window.removeEventListener( 'keyup', release );
			window.removeEventListener( 'blur', release );
		};
	}, [] );

	// Ctrl/⌘ + wheel zooms.
	useEffect( () => {
		const node = container.current;
		const wheel = ( event ) => {
			if ( ! event.ctrlKey && ! event.metaKey ) {
				return;
			}
			event.preventDefault();
			setZoom(
				Math.min(
					ZOOM_MAX,
					Math.max(
						ZOOM_MIN,
						scaleRef.current * ( event.deltaY < 0 ? 1.1 : 1 / 1.1 )
					)
				)
			);
		};
		node.addEventListener( 'wheel', wheel, { passive: false } );
		return () => node.removeEventListener( 'wheel', wheel );
	}, [] );

	// Space + drag scrolls the canvas.
	const pan = useRef( null );
	const startPan = ( event ) => {
		if ( ! panning ) {
			return;
		}
		event.preventDefault();
		pan.current = {
			x: event.clientX,
			y: event.clientY,
			left: container.current.scrollLeft,
			top: container.current.scrollTop,
		};
	};
	const movePan = ( event ) => {
		if ( ! pan.current ) {
			return;
		}
		container.current.scrollLeft =
			pan.current.left - ( event.clientX - pan.current.x );
		container.current.scrollTop =
			pan.current.top - ( event.clientY - pan.current.y );
	};
	const endPan = () => {
		pan.current = null;
	};

	const selectedLayers = doc
		? doc.layers.filter(
				( l ) => selectedIds.includes( l.id ) && isBoxed( l.type )
			)
		: [];

	return el(
		'div',
		{ className: 'aimg-studio__workspace' },
		el( CanvasBar, {
			scale: scaleRef.current,
			fit: zoom === 'fit',
			onZoom: setZoom,
			layers: selectedLayers,
			canvas: doc ? doc.canvas : null,
			onChangeLayers: ( changes ) =>
				Object.keys( changes ).length && onChangeLayers( changes ),
		} ),
		el( 'div', {
			className: 'aimg-studio__stage' + ( panning ? ' is-panning' : '' ),
			ref: container,
			onMouseDown: startPan,
			onMouseMove: movePan,
			onMouseUp: endPan,
			onMouseLeave: endPan,
		} )
	);
}
