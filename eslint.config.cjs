/**
 * ESLint config: the WordPress defaults from @wordpress/scripts.
 *
 * WordPress packages are loaded from the `wp.*` globals at runtime (see
 * build/editor.asset.php), so they are not installed and cannot be resolved.
 */
const wordpress = require( '@wordpress/scripts/config/eslint.config.cjs' );

module.exports = [
	...wordpress,
	{
		settings: {
			'import/core-modules': [
				'@wordpress/api-fetch',
				'@wordpress/block-editor',
				'@wordpress/blocks',
				'@wordpress/components',
				'@wordpress/core-data',
				'@wordpress/data',
				'@wordpress/editor',
				'@wordpress/element',
				'@wordpress/hooks',
				'@wordpress/i18n',
				'@wordpress/plugins',
				'@wordpress/server-side-render',
			],
		},
	},
];
