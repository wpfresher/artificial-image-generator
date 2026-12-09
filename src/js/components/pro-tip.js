/**
 * Contextual, dismissible Pro prompt. Rendered only while `url` is set, which
 * the server leaves empty when Pro is active or the user dismissed it.
 */
const { __ } = wp.i18n;
const { createElement: el, useState } = wp.element;
const { Button } = wp.components;
const apiFetch = wp.apiFetch;

export default function ProTip( { id, url, icon, title, text } ) {
	const [ visible, setVisible ] = useState( !! url );

	if ( ! visible ) {
		return null;
	}

	const dismiss = () => {
		setVisible( false );
		apiFetch( {
			path: `aimg/v1/prompts/${ id }/dismiss`,
			method: 'POST',
		} ).catch( () => {} );
	};

	return el(
		'div',
		{ className: 'aimg-pro-tip' },
		el( 'span', {
			className: `aimg-pro-tip__icon dashicons dashicons-${
				icon || 'star-filled'
			}`,
			'aria-hidden': 'true',
		} ),
		el(
			'div',
			{ className: 'aimg-pro-tip__text' },
			el(
				'strong',
				null,
				title,
				el(
					'span',
					{ className: 'aimg-pro-tip__badge' },
					__( 'Pro', 'artificial-image-generator' )
				)
			),
			el( 'span', null, text )
		),
		el(
			'a',
			{
				className: 'components-button is-secondary',
				href: url,
				target: '_blank',
				rel: 'noopener noreferrer',
			},
			__( 'See Pro', 'artificial-image-generator' )
		),
		el( Button, {
			icon: 'no-alt',
			label: __( 'Dismiss', 'artificial-image-generator' ),
			onClick: dismiss,
		} )
	);
}
