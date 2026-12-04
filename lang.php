<?php
/**
 * Plugin Name:       Lang
 * Plugin URI:        https://github.com/davidperezgar/lang
 * Description:       Feature plugin exploring multilingual content for WordPress core: site languages, a language per post, and posts linked as translations.
 * Version:           0.1.0
 * Requires at least: 6.9
 * Requires PHP:      7.4
 * Author:            David Pérez
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       lang
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

define( 'LANG_VERSION', '0.1.0' );
define( 'LANG_FILE', __FILE__ );
define( 'LANG_DIR', plugin_dir_path( __FILE__ ) );

require_once LANG_DIR . 'includes/languages.php';
require_once LANG_DIR . 'includes/taxonomies.php';
require_once LANG_DIR . 'includes/translations.php';
require_once LANG_DIR . 'includes/rest-api.php';
require_once LANG_DIR . 'includes/abilities.php';
require_once LANG_DIR . 'includes/editor.php';
require_once LANG_DIR . 'includes/frontend.php';
require_once LANG_DIR . 'includes/settings.php';
