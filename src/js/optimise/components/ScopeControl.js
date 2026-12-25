const { __ } = wp.i18n;
const { SelectControl } = wp.components;

export default function ScopeControl( props ) {
	return (
		<SelectControl
			label={ __( 'Images', 'artificial-image-generator' ) }
			options={ [
				{
					value: 'generated',
					label: __(
						'Made by Image Generator',
						'artificial-image-generator'
					),
				},
				{
					value: 'all',
					label: __(
						'All images in the Media Library',
						'artificial-image-generator'
					),
				},
			] }
			__nextHasNoMarginBottom
			__next40pxDefaultSize
			{ ...props }
		/>
	);
}
