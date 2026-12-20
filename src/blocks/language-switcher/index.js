/**
 * Language Switcher block: rendered on the server, with a preview in the
 * editor. It can also be added inside the Navigation block.
 */

/**
 * WordPress dependencies
 */
import { registerBlockType } from '@wordpress/blocks';
import { addFilter } from '@wordpress/hooks';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, SelectControl, ToggleControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import ServerSideRender from '@wordpress/server-side-render';
import { language as icon } from '@wordpress/icons';

/**
 * Internal dependencies
 */
import metadata from '../../../blocks/language-switcher/block.json';

function Edit( { attributes, setAttributes } ) {
	const { display, showCurrent, hideUntranslated } = attributes;

	return (
		<div { ...useBlockProps() }>
			<InspectorControls>
				<PanelBody title={ __( 'Settings', 'lang' ) }>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Show', 'lang' ) }
						value={ display }
						options={ [
							{
								label: __( 'Language names', 'lang' ),
								value: 'name',
							},
							{
								label: __( 'Language codes', 'lang' ),
								value: 'code',
							},
						] }
						onChange={ ( value ) =>
							setAttributes( { display: value } )
						}
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Show the current language', 'lang' ) }
						checked={ showCurrent }
						onChange={ ( value ) =>
							setAttributes( { showCurrent: value } )
						}
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Hide languages without a translation',
							'lang'
						) }
						help={ __(
							'Otherwise they link to the home page of the language.',
							'lang'
						) }
						checked={ hideUntranslated }
						onChange={ ( value ) =>
							setAttributes( { hideUntranslated: value } )
						}
					/>
				</PanelBody>
			</InspectorControls>
			<ServerSideRender
				block={ metadata.name }
				attributes={ attributes }
				skipBlockSupportAttributes
			/>
		</div>
	);
}

registerBlockType( metadata.name, {
	icon,
	edit: Edit,
	save: () => null,
} );

// Allow the block inside the Navigation block.
addFilter(
	'blocks.registerBlockType',
	'lang/language-switcher/navigation',
	( settings, name ) => {
		if (
			'core/navigation' !== name ||
			! Array.isArray( settings.allowedBlocks ) ||
			settings.allowedBlocks.includes( metadata.name )
		) {
			return settings;
		}

		return {
			...settings,
			allowedBlocks: [ ...settings.allowedBlocks, metadata.name ],
		};
	}
);
