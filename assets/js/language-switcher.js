/**
 * Language Switcher block: rendered on the server, with a preview in the
 * editor. It can also be added inside the Navigation block.
 *
 * Plain script on the wp.* globals, no build step yet.
 */
( function ( wp ) {
	const el = wp.element.createElement;
	const { InspectorControls, useBlockProps } = wp.blockEditor;
	const { Disabled, PanelBody, SelectControl, ToggleControl } = wp.components;
	const { __ } = wp.i18n;
	const ServerSideRender = wp.serverSideRender;

	const NAME = 'lang/language-switcher';

	function Edit( { attributes, setAttributes } ) {
		const toggle = ( key, label, help ) =>
			el( ToggleControl, {
				__nextHasNoMarginBottom: true,
				label,
				help,
				checked: attributes[ key ],
				onChange: ( value ) => setAttributes( { [ key ]: value } ),
			} );

		return el(
			'div',
			useBlockProps(),
			el(
				InspectorControls,
				null,
				el(
					PanelBody,
					{ title: __( 'Settings', 'lang' ) },
					el( SelectControl, {
						__next40pxDefaultSize: true,
						__nextHasNoMarginBottom: true,
						label: __( 'Show', 'lang' ),
						value: attributes.display,
						options: [
							{ label: __( 'Language names', 'lang' ), value: 'name' },
							{ label: __( 'Language codes', 'lang' ), value: 'code' },
						],
						onChange: ( display ) => setAttributes( { display } ),
					} ),
					toggle( 'showCurrent', __( 'Show the current language', 'lang' ) ),
					toggle(
						'hideUntranslated',
						__( 'Hide languages without a translation', 'lang' ),
						__( 'Otherwise they link to the home page of the language.', 'lang' )
					)
				)
			),
			// The links of the preview do nothing.
			el( Disabled, null, el( ServerSideRender, { block: NAME, attributes, skipBlockSupportAttributes: true } ) )
		);
	}

	wp.blocks.registerBlockType( NAME, {
		icon: 'translation',
		edit: Edit,
		save: () => null,
	} );

	// Allow the block inside the Navigation block.
	wp.hooks.addFilter( 'blocks.registerBlockType', 'lang/language-switcher/navigation', ( settings, name ) =>
		'core/navigation' === name && Array.isArray( settings.allowedBlocks ) && ! settings.allowedBlocks.includes( NAME )
			? Object.assign( {}, settings, { allowedBlocks: settings.allowedBlocks.concat( NAME ) } )
			: settings
	);
} )( window.wp );
