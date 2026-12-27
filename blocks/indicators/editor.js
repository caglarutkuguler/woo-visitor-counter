( function ( blocks, element, blockEditor, components, i18n ) {
	'use strict';

	var el = element.createElement;
	var __ = i18n.__;

	blocks.registerBlockType( 'meg-visitor-counter/indicators', {
		edit: function ( props ) {
			return el(
				element.Fragment,
				null,
				el(
					blockEditor.InspectorControls,
					null,
					el(
						components.PanelBody,
						{ title: __( 'Product', 'meg-visitor-counter' ) },
						el( components.TextControl, {
							label: __( 'Product ID', 'meg-visitor-counter' ),
							help: __( 'Leave at 0 to use the product of the page.', 'meg-visitor-counter' ),
							type: 'number',
							min: 0,
							value: props.attributes.productId,
							onChange: function ( value ) {
								props.setAttributes( { productId: Math.max( 0, parseInt( value, 10 ) || 0 ) } );
							}
						} )
					)
				),
				el(
					'div',
					blockEditor.useBlockProps(),
					el( 'p', null, __( 'Live product figures appear here on the shop when the real numbers reach your thresholds.', 'meg-visitor-counter' ) )
				)
			);
		},
		save: function () {
			return null;
		}
	} );
}( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.i18n ) );
