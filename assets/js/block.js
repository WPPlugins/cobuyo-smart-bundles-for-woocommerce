/**
 * Cobuyo – block editor script for the "Cobuyo Bundle" block.
 *
 * Plain JavaScript (no build step). The block is rendered by PHP; the
 * editor shows a live preview through ServerSideRender.
 */
( function ( wp ) {
	'use strict';

	var el                = wp.element.createElement;
	var __                = wp.i18n.__;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps     = wp.blockEditor.useBlockProps;
	var PanelBody         = wp.components.PanelBody;
	var TextControl       = wp.components.TextControl;
	var SelectControl     = wp.components.SelectControl;
	var ServerSideRender  = wp.serverSideRender;


	/* ---------- 01. Settings in the sidebar ---------- */

	function Settings( props ) {
		var attributes    = props.attributes;
		var setAttributes = props.setAttributes;

		return el(
			InspectorControls,
			null,
			el(
				PanelBody,
				{ title: __( 'Bundle', 'cobuyo-smart-bundles-for-woocommerce' ), initialOpen: true },
				el( TextControl, {
					label: __( 'Product ID', 'cobuyo-smart-bundles-for-woocommerce' ),
					help: __( 'Leave empty on product pages and templates to use the current product.', 'cobuyo-smart-bundles-for-woocommerce' ),
					type: 'number',
					value: attributes.productId || '',
					onChange: function ( value ) {
						setAttributes( { productId: parseInt( value, 10 ) || 0 } );
					}
				} ),
				el( TextControl, {
					label: __( 'Title', 'cobuyo-smart-bundles-for-woocommerce' ),
					help: __( 'Leave empty to use the title from Cobuyo settings.', 'cobuyo-smart-bundles-for-woocommerce' ),
					value: attributes.title,
					onChange: function ( value ) {
						setAttributes( { title: value } );
					}
				} ),
				el( SelectControl, {
					label: __( 'Layout', 'cobuyo-smart-bundles-for-woocommerce' ),
					value: attributes.layout,
					options: [
						{ label: __( 'From Cobuyo settings', 'cobuyo-smart-bundles-for-woocommerce' ), value: '' },
						{ label: __( 'Cards with plus signs', 'cobuyo-smart-bundles-for-woocommerce' ), value: 'cards' },
						{ label: __( 'Compact list', 'cobuyo-smart-bundles-for-woocommerce' ), value: 'list' }
					],
					onChange: function ( value ) {
						setAttributes( { layout: value } );
					}
				} )
			)
		);
	}


	/* ---------- 02. Register the block ---------- */

	wp.blocks.registerBlockType( 'cobuyo/bundle', {
		edit: function ( props ) {
			return el(
				'div',
				useBlockProps(),
				el( Settings, props ),
				el( ServerSideRender, {
					block: 'cobuyo/bundle',
					attributes: props.attributes
				} )
			);
		},

		// Rendered by PHP.
		save: function () {
			return null;
		}
	} );

} )( window.wp );
