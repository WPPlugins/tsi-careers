( function ( blocks, element, blockEditor, components, serverSideRender, i18n ) {
	'use strict';

	var el = element.createElement;
	var __ = i18n.__;

	blocks.registerBlockType( 'tsi-careers/jobs', {
		edit: function ( props ) {
			var attrs = props.attributes;
			var blockProps = blockEditor.useBlockProps();

			return el(
				element.Fragment,
				null,
				el(
					blockEditor.InspectorControls,
					null,
					el(
						components.PanelBody,
						{ title: __( 'Display', 'tsi-careers' ), initialOpen: true },
						el( components.SelectControl, {
							label: __( 'Show', 'tsi-careers' ),
							value: attrs.type,
							options: [
								{ label: __( 'All positions', 'tsi-careers' ), value: 'all' },
								{ label: __( 'Staff only', 'tsi-careers' ), value: 'staff' },
								{ label: __( 'Freelance only', 'tsi-careers' ), value: 'freelance' }
							],
							onChange: function ( value ) {
								props.setAttributes( { type: value } );
							}
						} ),
						el( components.TextControl, {
							label: __( 'Maximum width', 'tsi-careers' ),
							help: __( 'For example 1000px or 80%. Leave empty for the default.', 'tsi-careers' ),
							value: attrs.maxWidth,
							onChange: function ( value ) {
								props.setAttributes( { maxWidth: value } );
							}
						} )
					)
				),
				el(
					'div',
					blockProps,
					el( serverSideRender, { block: 'tsi-careers/jobs', attributes: attrs } )
				)
			);
		},
		save: function () {
			return null;
		}
	} );
} )(
	window.wp.blocks,
	window.wp.element,
	window.wp.blockEditor,
	window.wp.components,
	window.wp.serverSideRender,
	window.wp.i18n
);
