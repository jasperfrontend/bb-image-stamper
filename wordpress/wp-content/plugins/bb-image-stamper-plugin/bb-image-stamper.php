<?php
/**
 * Plugin Name:       BB Image Stamper
 * Description:       Stack layers in Beaver Builder: colours and photos cut into polygons or a 3D dodecahedron, and text. Save stacks to a library and reuse them. Original photos are never modified.
 * Version:           0.3.0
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

define( 'BBIS_VERSION', '0.3.0' );
define( 'BBIS_FILE', __FILE__ );
define( 'BBIS_DIR', plugin_dir_path( __FILE__ ) );
define( 'BBIS_URL', plugin_dir_url( __FILE__ ) );

// Public GitHub repository that releases (and updates) come from.
// Keep in sync with the Update URI header above.
define( 'BBIS_GITHUB_REPO', 'jasperfrontend/bb-image-stamper' );

require_once BBIS_DIR . 'includes/class-bbis-stamps.php';
require_once BBIS_DIR . 'includes/class-bbis-colors.php';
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

BBIS_Colors::init();
BBIS_Stacks::init();
BBIS_Ajax::init();
BBIS_Assets::init();
BBIS_Updater::init();

/**
 * Oldest Beaver Builder the module runs on: 2.9 added modules without a
 * wrapper div (`include_wrapper`, `render_attributes()`) and the nested
 * form flow the layer list relies on.
 */
define( 'BBIS_MIN_BB_VERSION', '2.9' );

/**
 * Whether the active Beaver Builder can run the module. Only meaningful from
 * `init` on: plugins load alphabetically, so this plugin loads before
 * Beaver Builder does.
 *
 * @return bool
 */
function bbis_bb_supported() {
	return class_exists( 'FLBuilder' )
		&& defined( 'FL_BUILDER_VERSION' )
		&& version_compare( FL_BUILDER_VERSION, BBIS_MIN_BB_VERSION, '>=' );
}

/**
 * Registers the Beaver Builder module and its custom editor field.
 * Beaver Builder must be active; without it the stack library still works.
 * On a Beaver Builder older than BBIS_MIN_BB_VERSION the module is not
 * registered at all (it would crash rendering) and admins see a notice.
 */
function bbis_load_module() {
	if ( ! class_exists( 'FLBuilder' ) ) {
		return;
	}
	if ( ! bbis_bb_supported() ) {
		add_action( 'admin_notices', 'bbis_bb_version_notice' );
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

	require_once BBIS_DIR . 'modules/bbis-stack/bbis-stack.php';
}
add_action( 'init', 'bbis_load_module' );

/**
 * Tells admins why the Stack module is missing on an old Beaver Builder.
 */
function bbis_bb_version_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	printf(
		'<div class="notice notice-error"><p>%s</p></div>',
		esc_html(
			sprintf(
				/* translators: 1: required Beaver Builder version, 2: installed Beaver Builder version */
				__( 'BB Image Stamper needs Beaver Builder %1$s or later, and this site has %2$s. The Stack module is switched off until Beaver Builder is updated. Saved stacks stay in the library.', 'bb-image-stamper' ),
				BBIS_MIN_BB_VERSION,
				defined( 'FL_BUILDER_VERSION' ) ? FL_BUILDER_VERSION : '?'
			)
		)
	);
}
