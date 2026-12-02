<?php
/**
 * Plugin Name:       BB Image Stamper
 * Description:       Stack layers in Beaver Builder: colours and photos cut into polygons or a 3D dodecahedron, and text. Save stacks to a library and reuse them. Original photos are never modified.
 * Version:           0.2.1
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Tested up to:      7.1
 * License:           GPL-2.0-or-later
 * Text Domain:       bb-image-stamper
 * Domain Path:       /languages
 * Update URI:        https://github.com/jasperfrontend/bb-image-stamper
 *
 * @package BBImageStamper
 */

defined( 'ABSPATH' ) || exit;

define( 'BBIS_VERSION', '0.2.1' );
define( 'BBIS_FILE', __FILE__ );
define( 'BBIS_DIR', plugin_dir_path( __FILE__ ) );
define( 'BBIS_URL', plugin_dir_url( __FILE__ ) );

// Public GitHub repository that releases (and updates) come from.
// Keep in sync with the Update URI header above.
define( 'BBIS_GITHUB_REPO', 'jasperfrontend/bb-image-stamper' );

require_once BBIS_DIR . 'includes/class-bbis-debug.php';
require_once BBIS_DIR . 'includes/class-bbis-stamps.php';
require_once BBIS_DIR . 'includes/class-bbis-layers.php';
require_once BBIS_DIR . 'includes/class-bbis-stacks.php';
require_once BBIS_DIR . 'includes/class-bbis-ajax.php';
require_once BBIS_DIR . 'includes/class-bbis-assets.php';
require_once BBIS_DIR . 'includes/class-bbis-updater.php';

/**
 * Loads translations from the plugin's languages/ folder. Files in
 * wp-content/languages/plugins/ (e.g. from a translation service) still win,
 * because WordPress checks that location first.
 */
function bbis_load_textdomain() {
	load_plugin_textdomain( 'bb-image-stamper', false, dirname( plugin_basename( BBIS_FILE ) ) . '/languages' );
}
add_action( 'init', 'bbis_load_textdomain', 0 );

BBIS_Debug::init();
BBIS_Stacks::init();
BBIS_Ajax::init();
BBIS_Assets::init();
BBIS_Updater::init();

/**
 * Registers the Beaver Builder module and its custom editor field.
 * Beaver Builder must be active; without it the stack library still works.
 */
function bbis_load_module() {
	if ( ! class_exists( 'FLBuilder' ) ) {
		return;
	}

	add_filter(
		'fl_builder_custom_fields',
		static function ( $fields ) {
			$fields['bbis-stamp-editor']  = BBIS_DIR . 'fields/stamp-editor.php';
			$fields['bbis-stack-library'] = BBIS_DIR . 'fields/stack-library.php';
			return $fields;
		}
	);

	require_once BBIS_DIR . 'modules/image-stamper/image-stamper.php';
}
add_action( 'init', 'bbis_load_module' );
