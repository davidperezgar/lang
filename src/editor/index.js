/**
 * Language rows in the post summary panel: the language of the post (with a
 * popover to change it) and one row per other site language, with the
 * translation or an "Add translation" button.
 */

/**
 * WordPress dependencies
 */
import { registerPlugin } from '@wordpress/plugins';
import { PluginPostStatusInfo } from '@wordpress/editor';

/**
 * Internal dependencies
 */
import LanguageRows from './components/language-rows';
import settings from './settings';

if ( settings ) {
	registerPlugin( 'lang-language', {
		render: () => (
			<PluginPostStatusInfo className="lang-language-info">
				<LanguageRows />
			</PluginPostStatusInfo>
		),
	} );
}
