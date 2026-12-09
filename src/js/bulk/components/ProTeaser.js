const { __ } = wp.i18n;
const { useState } = wp.element;
const { Button } = wp.components;
const apiFetch = wp.apiFetch;

import { PATH } from '../path';

const config = window.aimgBulk || {};

export default function ProTeaser() {
	const [ visible, setVisible ] = useState( !! config.proTeaser );

	if ( ! visible ) {
		return null;
	}

	const dismiss = () => {
		setVisible( false );
		apiFetch( {
			path: PATH.replace( /\/bulk$/, '/prompts/bulk_schedule/dismiss' ),
			method: 'POST',
		} ).catch( () => {} );
	};

	return (
		<div className="aimg-bulk__teaser">
			<span
				className="dashicons dashicons-calendar-alt"
				aria-hidden="true"
			/>
			<div className="aimg-bulk__teaser-text">
				<strong>
					{ __(
						'Run this on a schedule',
						'artificial-image-generator'
					) }
					<span className="aimg-bulk__pro-badge">
						{ __( 'Pro', 'artificial-image-generator' ) }
					</span>
				</strong>
				<span>
					{ __(
						'Image Generator Pro saves these filters as a daily or weekly schedule, with a monthly AI spend cap. Also in the All Access bundle.',
						'artificial-image-generator'
					) }
				</span>
			</div>
			<a
				className="components-button is-secondary"
				href={ config.proUrl }
				target="_blank"
				rel="noopener noreferrer"
			>
				{ __( 'See Pro', 'artificial-image-generator' ) }
			</a>
			<Button
				icon="no-alt"
				label={ __( 'Dismiss', 'artificial-image-generator' ) }
				onClick={ dismiss }
			/>
		</div>
	);
}
