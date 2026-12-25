const { __, sprintf } = wp.i18n;
const { Button, Notice } = wp.components;

/**
 * Start or stop button, progress and errors of a task.
 *
 * @param {Object}   props
 * @param {Object}   props.batch    From useBatch().
 * @param {string}   props.label    Button label.
 * @param {boolean}  props.disabled Whether the task cannot start.
 * @param {string}   props.summary  Extra text after the numbers.
 * @param {Function} props.onStart  Called instead of starting right away.
 */
export default function BatchActions( {
	batch,
	label,
	disabled,
	summary,
	onStart,
} ) {
	const { result, running, total } = batch;
	const seen = result ? result.done + result.skipped + result.failed : 0;

	return (
		<>
			{ batch.error && (
				<Notice status="error" onRemove={ batch.clearError }>
					{ batch.error }
				</Notice>
			) }
			{ running && result.of > 0 && (
				<div className="aimg-optimise__bar">
					<span
						style={ {
							width: `${ Math.min(
								100,
								( seen / result.of ) * 100
							) }%`,
						} }
					/>
				</div>
			) }
			<div className="aimg-optimise__actions">
				{ running ? (
					<Button
						variant="secondary"
						onClick={ batch.cancel }
						__next40pxDefaultSize
					>
						{ __( 'Stop', 'artificial-image-generator' ) }
					</Button>
				) : (
					<Button
						variant="primary"
						onClick={ onStart || batch.run }
						disabled={ disabled || ! total }
						__next40pxDefaultSize
					>
						{ label }
					</Button>
				) }
				<span aria-live="polite">
					{ result &&
						sprintf(
							/* translators: 1: number of images changed, 2: number left as they are, 3: number of failures */
							__(
								'%1$d done, %2$d left as they are, %3$d failed.',
								'artificial-image-generator'
							),
							result.done,
							result.skipped,
							result.failed
						) }{ ' ' }
					{ result && result.done > 0 && summary }
				</span>
			</div>
		</>
	);
}
