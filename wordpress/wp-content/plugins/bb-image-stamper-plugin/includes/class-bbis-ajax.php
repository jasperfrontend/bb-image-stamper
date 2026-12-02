<?php
/**
 * Admin-ajax endpoints used by the stamp editor inside Beaver Builder.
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
		add_action( 'wp_ajax_bbis_list_stamps', array( __CLASS__, 'list_stamps' ) );
		add_action( 'wp_ajax_bbis_get_stamp', array( __CLASS__, 'get_stamp' ) );
		add_action( 'wp_ajax_bbis_save_stamp', array( __CLASS__, 'save_stamp' ) );
		add_action( 'wp_ajax_bbis_editor_image', array( __CLASS__, 'editor_image' ) );
	}

	/**
	 * Returns what the layer editor needs to show a photo: a display URL and
	 * the size of the original, which crop fractions refer to.
	 */
	public static function editor_image() {
		self::guard();

		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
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
	 * Lists stamps for the library dropdown.
	 */
	public static function list_stamps() {
		self::guard();

		$posts = get_posts(
			array(
				'post_type'      => BBIS_Stamps::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);

		$out = array();
		foreach ( $posts as $post ) {
			$out[] = array(
				'id'    => $post->ID,
				'title' => get_the_title( $post ),
			);
		}
		wp_send_json_success( $out );
	}

	/**
	 * Returns one stamp with what the editor needs to display it.
	 */
	public static function get_stamp() {
		self::guard();

		$id    = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
		$stamp = BBIS_Stamps::get( $id );
		$image = $stamp ? BBIS_Stamps::editor_image( $stamp['attachment_id'] ) : null;

		if ( ! $stamp || ! $image ) {
			wp_send_json_error( array( 'message' => __( 'That stamp or its photo no longer exists.', 'bb-image-stamper' ) ), 404 );
		}

		wp_send_json_success(
			array(
				'id'    => $id,
				'title' => get_the_title( $id ),
				'stamp' => $stamp,
				'image' => $image,
			)
		);
	}

	/**
	 * Creates or updates a stamp.
	 */
	public static function save_stamp() {
		self::guard();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in guard().
		$id    = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$title = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$json  = isset( $_POST['stamp'] ) ? wp_unslash( $_POST['stamp'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- decoded and sanitized by BBIS_Stamps::sanitize().
		// phpcs:enable

		if ( $id && ! current_user_can( 'edit_post', $id ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to edit this stamp.', 'bb-image-stamper' ) ), 403 );
		}

		$data = json_decode( (string) $json, true );
		if ( isset( $data['attachment_id'] ) && ! current_user_can( 'read_post', absint( $data['attachment_id'] ) ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to use this photo.', 'bb-image-stamper' ) ), 403 );
		}

		$result = BBIS_Stamps::save( $id, $data, $title );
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
		if ( ! check_ajax_referer( self::NONCE, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session expired. Reload the builder and try again.', 'bb-image-stamper' ) ), 403 );
		}
		if ( ! current_user_can( 'edit_posts' ) || ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to manage stamps.', 'bb-image-stamper' ) ), 403 );
		}
	}
}
