<?php
/**
 * Admin-ajax endpoints used by the Stack module inside Beaver Builder: the
 * layer editor's photo, and the stack library.
 *
 * @package BBImageStamper
 */

defined( 'ABSPATH' ) || exit;

/**
 * Ajax handlers.
 */
class BBIS_Ajax {

	const NONCE = 'bbis_editor';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_ajax_bbis_list_stacks', array( __CLASS__, 'list_stacks' ) );
		add_action( 'wp_ajax_bbis_get_stack', array( __CLASS__, 'get_stack' ) );
		add_action( 'wp_ajax_bbis_save_stack', array( __CLASS__, 'save_stack' ) );
		add_action( 'wp_ajax_bbis_editor_image', array( __CLASS__, 'editor_image' ) );
	}

	/**
	 * Returns what the layer editor needs to show a photo: a display URL and
	 * the size of the original, which crop fractions refer to.
	 */
	public static function editor_image() {
		self::guard();

		$id = isset( $_POST['bbis_id'] ) ? absint( $_POST['bbis_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
		if ( ! $id || ! wp_attachment_is_image( $id ) || ! current_user_can( 'read_post', $id ) ) {
			wp_send_json_error( array( 'message' => __( 'That photo no longer exists.', 'bb-image-stamper' ) ), 404 );
		}

		$image = BBIS_Stamps::editor_image( $id );
		if ( ! $image ) {
			wp_send_json_error( array( 'message' => __( 'That photo no longer exists.', 'bb-image-stamper' ) ), 404 );
		}
		wp_send_json_success( $image );
	}

	/**
	 * Lists the library's stacks.
	 */
	public static function list_stacks() {
		self::guard();
		wp_send_json_success( BBIS_Stacks::all() );
	}

	/**
	 * Returns one stack's layers, as layer settings for the module.
	 */
	public static function get_stack() {
		self::guard();

		$id     = isset( $_POST['bbis_id'] ) ? absint( $_POST['bbis_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
		$layers = BBIS_Stacks::get_layers( $id );
		if ( ! $layers ) {
			wp_send_json_error( array( 'message' => __( 'That stack no longer exists.', 'bb-image-stamper' ) ), 404 );
		}

		wp_send_json_success(
			array(
				'id'     => $id,
				'title'  => get_the_title( $id ),
				'layers' => $layers,
			)
		);
	}

	/**
	 * Creates or updates a stack from the module's layers.
	 */
	public static function save_stack() {
		self::guard();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in guard().
		$id    = isset( $_POST['bbis_id'] ) ? absint( $_POST['bbis_id'] ) : 0;
		$title = isset( $_POST['bbis_title'] ) ? sanitize_text_field( wp_unslash( $_POST['bbis_title'] ) ) : '';
		$json  = isset( $_POST['bbis_layers'] ) ? wp_unslash( $_POST['bbis_layers'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- decoded and cleaned per layer by BBIS_Layers::clean().
		// phpcs:enable

		if ( $id && ! current_user_can( 'edit_post', $id ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to edit this stack.', 'bb-image-stamper' ) ), 403 );
		}

		$layers = json_decode( (string) $json, true );
		if ( ! is_array( $layers ) ) {
			wp_send_json_error( array( 'message' => __( 'This stack has no layers to save.', 'bb-image-stamper' ) ), 400 );
		}
		foreach ( $layers as $layer ) {
			// clean() also brings settings with old, unprefixed names up to date.
			$layer = BBIS_Layers::clean( $layer );
			if ( $layer && '' !== $layer['bbis_photo'] && ! current_user_can( 'read_post', (int) $layer['bbis_photo'] ) ) {
				wp_send_json_error( array( 'message' => __( 'You are not allowed to use this photo.', 'bb-image-stamper' ) ), 403 );
			}
		}

		$result = BBIS_Stacks::save( $id, $layers, $title );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}

		wp_send_json_success(
			array(
				'id'    => $result,
				'title' => get_the_title( $result ),
			)
		);
	}

	/**
	 * Nonce and capability check shared by all endpoints.
	 */
	private static function guard() {
		if ( ! check_ajax_referer( self::NONCE, 'bbis_nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session expired. Reload the builder and try again.', 'bb-image-stamper' ) ), 403 );
		}
		if ( ! current_user_can( 'edit_posts' ) || ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to manage stacks.', 'bb-image-stamper' ) ), 403 );
		}
	}
}
