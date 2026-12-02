<?php
/**
 * Loads the stamp editor into the builder.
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

		// Both hooks can fire in the same request (BB's top-level UI clears the
		// queue and asks again), so only attach the config once.
		if ( wp_script_is( 'bbis-editor', 'registered' ) ) {
			wp_enqueue_script( 'bbis-geometry' );
			wp_enqueue_script( 'bbis-editor' );
			wp_enqueue_style( 'bbis-editor' );
			return;
		}

		wp_enqueue_script( 'bbis-geometry', BBIS_URL . 'assets/js/bbis-geometry.js', array(), self::ver( 'assets/js/bbis-geometry.js' ), true );
		wp_enqueue_script( 'bbis-editor', BBIS_URL . 'assets/js/bbis-editor.js', array( 'bbis-geometry', 'media-editor' ), self::ver( 'assets/js/bbis-editor.js' ), true );
		wp_enqueue_style( 'bbis-editor', BBIS_URL . 'assets/css/bbis-editor.css', array(), self::ver( 'assets/css/bbis-editor.css' ) );

		wp_localize_script(
			'bbis-editor',
			'BBISEditorConfig',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( BBIS_Ajax::NONCE ),
				'i18n'    => array(
					'choosePhoto'     => __( 'Choose a photo', 'bb-image-stamper' ),
					'usePhoto'        => __( 'Use this photo', 'bb-image-stamper' ),
					'emptyStage'      => __( 'Choose a photo to start', 'bb-image-stamper' ),
					/* translators: First option in the stamp library dropdown: start a new stamp instead of loading a saved one. */
					'newStamp'        => __( 'New stamp', 'bb-image-stamper' ),
					'loading'         => __( 'Loading…', 'bb-image-stamper' ),
					'stamping'        => __( 'Stamping…', 'bb-image-stamper' ),
					'stamped'         => __( 'Stamped. Save the module to keep it on this page.', 'bb-image-stamper' ),
					'unstamped'       => __( 'Unstamped changes', 'bb-image-stamper' ),
					'needPhoto'       => __( 'Choose a photo first.', 'bb-image-stamper' ),
					'unsavedWarning'  => __( 'You have unstamped changes. Press Stamp to keep them, or Save again to discard them.', 'bb-image-stamper' ),
					'sharedWarning'   => __( 'Stamp updates this stamp everywhere it is used. Use “Save as new” to keep the original.', 'bb-image-stamper' ),
					'requestFailed'   => __( 'Something went wrong. Please try again.', 'bb-image-stamper' ),
					'editorMissing'   => __( 'The stamp editor could not load. Reload the builder.', 'bb-image-stamper' ),
				),
			)
		);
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
