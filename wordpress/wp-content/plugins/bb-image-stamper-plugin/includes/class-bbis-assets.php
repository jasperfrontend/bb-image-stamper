<?php
/**
 * Loads the layer editor into the builder.
 *
 * Since Beaver Builder 2.9 the settings panel lives in the top-level window
 * while the layout renders in an iframe. Module settings.js files run in the
 * top-level window, so the editor must be enqueued there through
 * `fl_builder_ui_enqueue_scripts` (BB clears every other script in that
 * window). We also enqueue on `wp_enqueue_scripts` while the builder is
 * active, which covers BB's legacy non-iframe UI; in the iframe that copy is
 * unused but harmless.
 *
 * @package BBImageStamper
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builder assets.
 */
class BBIS_Assets {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'fl_builder_ui_enqueue_scripts', array( __CLASS__, 'enqueue_editor' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue_editor' ) );
	}

	/**
	 * Enqueues the editor when the builder is active.
	 */
	public static function maybe_enqueue_editor() {
		if ( class_exists( 'FLBuilderModel' ) && FLBuilderModel::is_builder_active() ) {
			self::enqueue_editor();
		}
	}

	/**
	 * Enqueues the editor scripts and styles.
	 */
	public static function enqueue_editor() {
		wp_enqueue_media();

		// Debug logging (BBIS_Debug), in the head so it is there before
		// Beaver Builder starts. It loads in both builder windows.
		if ( BBIS_Debug::enabled() && ! wp_script_is( 'bbis-debug', 'enqueued' ) ) {
			wp_enqueue_script( 'bbis-debug', BBIS_URL . 'assets/js/bbis-debug.js', array(), self::ver( 'assets/js/bbis-debug.js' ), false );
		}

		// Workaround for Beaver Builder adding new modules twice, or into a
		// column that is no longer on the page (see the file for details).
		if ( ! wp_script_is( 'bbis-bb-fixes', 'enqueued' ) ) {
			wp_enqueue_script( 'bbis-bb-fixes', BBIS_URL . 'assets/js/bbis-bb-fixes.js', array(), self::ver( 'assets/js/bbis-bb-fixes.js' ), false );
		}

		// Both hooks can fire in the same request (BB's top-level UI clears the
		// queue and asks again), so only attach the config once.
		if ( wp_script_is( 'bbis-editor', 'registered' ) ) {
			wp_enqueue_script( 'bbis-geometry' );
			wp_enqueue_script( 'bbis-editor' );
			wp_enqueue_style( 'bbis-editor' );
			return;
		}

		wp_enqueue_script( 'bbis-geometry', BBIS_URL . 'assets/js/bbis-geometry.js', array(), self::ver( 'assets/js/bbis-geometry.js' ), true );
		wp_enqueue_script( 'bbis-editor', BBIS_URL . 'assets/js/bbis-editor.js', array( 'bbis-geometry' ), self::ver( 'assets/js/bbis-editor.js' ), true );
		wp_enqueue_style( 'bbis-editor', BBIS_URL . 'assets/css/bbis-editor.css', array(), self::ver( 'assets/css/bbis-editor.css' ) );

		wp_localize_script(
			'bbis-editor',
			'BBISEditorConfig',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( BBIS_Ajax::NONCE ),
				'i18n'    => array(
					'loading'       => __( 'Loading…', 'bb-image-stamper' ),
					'requestFailed' => __( 'Something went wrong. Please try again.', 'bb-image-stamper' ),
					'editorMissing' => __( 'The editor could not load. Reload the builder.', 'bb-image-stamper' ),
					'saving'        => __( 'Saving…', 'bb-image-stamper' ),
					/* translators: %1$s: stack name */
					'loaded'        => __( 'Loaded "%1$s".', 'bb-image-stamper' ),
					/* translators: %1$s: stack name */
					'saved'         => __( 'Saved "%1$s" to the library.', 'bb-image-stamper' ),
					/* translators: %1$s: stack name */
					'updated'       => __( 'Updated "%1$s" in the library.', 'bb-image-stamper' ),
					'nameMissing'   => __( 'Give the stack a name first.', 'bb-image-stamper' ),
					/* translators: automatic layer label. 1: shape, e.g. "Pentagon", 2: fill, e.g. "#1daaff" or a file name */
					'autoLabel'     => __( '%1$s, %2$s', 'bb-image-stamper' ),
					'shapeSolid'    => __( 'Dodecahedron', 'bb-image-stamper' ),
					'shapeNone'     => __( 'Full square', 'bb-image-stamper' ),
					'shapePolygon'  => __( 'Polygon', 'bb-image-stamper' ),
					'photo'         => __( 'Photo', 'bb-image-stamper' ),
					'polygons'      => self::polygon_names(),
				),
			)
		);
	}

	/**
	 * Polygon names by number of sides, capitalised, for layer labels.
	 *
	 * @return array
	 */
	private static function polygon_names() {
		$names = array();
		for ( $sides = BBIS_Layers::MIN_SIDES; $sides <= BBIS_Layers::MAX_SIDES; $sides++ ) {
			$names[ $sides ] = ucfirst( BBIS_Layers::polygon_name( $sides ) );
		}
		return $names;
	}

	/**
	 * Cache-busting version: the plugin version plus the file's mtime, so
	 * edited assets are never served stale.
	 *
	 * @param string $rel Path relative to the plugin root.
	 * @return string
	 */
	private static function ver( $rel ) {
		$mtime = @filemtime( BBIS_DIR . $rel ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		return BBIS_VERSION . ( $mtime ? '.' . $mtime : '' );
	}
}
