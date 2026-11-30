/**
 * Editor side of the Model finder block. Plain script with WordPress globals: no build step.
 */
( function ( blocks, element, blockEditor, components, i18n, ServerSideRender ) {
	'use strict';

	var el = element.createElement;
	var __ = i18n.__;

	blocks.registerBlockType( 'drovne-fitment/finder', {
		edit: function ( props ) {
			var blockProps = blockEditor.useBlockProps();

			return el(
				'div',
				blockProps,
				el(
					blockEditor.InspectorControls,
					null,
					el(
						components.PanelBody,
						{ title: __( 'Settings', 'drovne-fitment-for-woocommerce' ) },
						el( components.TextControl, {
							label: __( 'Title', 'drovne-fitment-for-woocommerce' ),
							help: __( 'Leave empty for the default title.', 'drovne-fitment-for-woocommerce' ),
							value: props.attributes.title,
							onChange: function ( value ) {
								props.setAttributes( { title: value } );
							},
						} ),
						el( components.ToggleControl, {
							label: __( 'Stay on this page after choosing', 'drovne-fitment-for-woocommerce' ),
							help: __( 'Off: customers go to the shop page with the parts that fit.', 'drovne-fitment-for-woocommerce' ),
							checked: !! props.attributes.stay,
							onChange: function ( value ) {
								props.setAttributes( { stay: value } );
							},
						} )
					)
				),
				el( components.Disabled, null, el( ServerSideRender, { block: 'drovne-fitment/finder', attributes: props.attributes } ) )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.i18n, window.wp.serverSideRender );
