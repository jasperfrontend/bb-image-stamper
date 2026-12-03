<?php
/**
 * Stack library: a private post type in which every item is a whole stack
 * of layers, stored as the layer settings the module itself uses.
 *
 * @package BBImageStamper
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stack storage and the wp-admin screens.
 */
class BBIS_Stacks {

	const POST_TYPE = 'bbis_stack';
	const META_KEY  = '_bbis_stack';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( __CLASS__, 'admin_columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( __CLASS__, 'admin_column_content' ), 10, 2 );
		add_action( 'add_meta_boxes_' . self::POST_TYPE, array( __CLASS__, 'add_meta_box' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_styles' ) );
	}

	/**
	 * Registers the library post type. It is not public: stacks only exist
	 * to be loaded into the Stack module.
	 */
	public static function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Stacks', 'bb-image-stamper' ),
					'singular_name' => _x( 'Stack', 'noun: one saved stack of layers', 'bb-image-stamper' ),
					'all_items'     => __( 'Stacks', 'bb-image-stamper' ),
					'edit_item'     => __( 'Edit stack', 'bb-image-stamper' ),
					'search_items'  => __( 'Search stacks', 'bb-image-stamper' ),
					'not_found'     => __( 'No stacks yet. Save one from the Stack module in Beaver Builder.', 'bb-image-stamper' ),
				),
				'public'              => false,
				'show_ui'             => true,
				'show_in_menu'        => 'upload.php',
				'show_in_rest'        => false,
				'exclude_from_search' => true,
				'publicly_queryable'  => false,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array( 'title' ),
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
				'capabilities'        => array( 'create_posts' => 'do_not_allow' ),
			)
		);
	}

	/**
	 * A stack's layers, as stored (back to front), or null when the stack is
	 * missing or empty.
	 *
	 * @param int $id Stack post ID.
	 * @return object[]|null Layer settings objects.
	 */
	public static function get_layers( $id ) {
		$id = absint( $id );
		if ( ! $id || self::POST_TYPE !== get_post_type( $id ) || 'publish' !== get_post_status( $id ) ) {
			return null;
		}

		$stored = get_post_meta( $id, self::META_KEY, true );
		if ( ! is_array( $stored ) ) {
			return null;
		}
		$layers = array();
		foreach ( $stored as $layer ) {
			$clean = BBIS_Layers::clean( $layer );
			if ( $clean ) {
				$layers[] = json_decode( wp_json_encode( $clean ) );
			}
		}
		return $layers ? $layers : null;
	}

	/**
	 * Creates or updates a stack.
	 *
	 * @param int    $id     Existing stack ID, or 0 to create one.
	 * @param array  $layers Layer settings, back to front.
	 * @param string $title  Stack title.
	 * @return int|WP_Error Stack ID.
	 */
	public static function save( $id, $layers, $title ) {
		$clean = array();
		foreach ( array_slice( is_array( $layers ) ? array_values( $layers ) : array(), 0, BBIS_Layers::MAX_LAYERS ) as $layer ) {
			$layer = BBIS_Layers::clean( $layer );
			if ( $layer ) {
				$clean[] = $layer;
			}
		}
		if ( ! $clean ) {
			return new WP_Error( 'bbis_empty', __( 'This stack has no layers to save.', 'bb-image-stamper' ) );
		}

		$title = sanitize_text_field( $title );
		if ( '' === $title ) {
			$title = __( 'Untitled stack', 'bb-image-stamper' );
		}

		$postarr = array(
			'post_type'   => self::POST_TYPE,
			'post_status' => 'publish',
			// wp_insert_post() unslashes its input.
			'post_title'  => wp_slash( $title ),
		);

		if ( $id ) {
			if ( self::POST_TYPE !== get_post_type( $id ) ) {
				return new WP_Error( 'bbis_not_found', __( 'That stack no longer exists.', 'bb-image-stamper' ) );
			}
			$postarr['ID'] = absint( $id );
			$result        = wp_update_post( $postarr, true );
		} else {
			$result = wp_insert_post( $postarr, true );
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		// update_post_meta() unslashes; layer text may contain backslashes.
		update_post_meta( $result, self::META_KEY, wp_slash( $clean ) );
		return (int) $result;
	}

	/**
	 * Published stacks, newest change first.
	 *
	 * @return array[] Each with id and title.
	 */
	public static function all() {
		$posts = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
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
		return $out;
	}

	/**
	 * The stack's layers, normalised (back to front).
	 *
	 * @param int $id Stack post ID.
	 * @return array[]
	 */
	public static function normalized( $id ) {
		return BBIS_Layers::from_settings( (object) array( 'bbis_layers' => (array) self::get_layers( $id ) ) );
	}

	/**
	 * Renders a stack preview for wp-admin.
	 *
	 * @param int  $id      Stack post ID.
	 * @param int  $size    Width in CSS pixels.
	 * @param bool $compact Show text layers as a marker instead of their
	 *                      text: T for a title, P for a paragraph, TP for
	 *                      both. For previews too small to read text in.
	 * @return string
	 */
	public static function preview( $id, $size, $compact = false ) {
		$layers = self::normalized( $id );
		if ( ! $layers ) {
			return '';
		}
		if ( $compact ) {
			foreach ( $layers as $i => $layer ) {
				if ( 'text' !== $layer['type'] ) {
					continue;
				}
				// Not translated: Title/Titel and Paragraph/Paragraaf both
				// start with T and P.
				$layers[ $i ]['heading']     = ( '' !== $layer['heading'] ? 'T' : '' ) . ( '' !== $layer['text'] ? 'P' : '' );
				$layers[ $i ]['heading_tag'] = 'p';
				$layers[ $i ]['text']        = '';
			}
		}
		return sprintf(
			'<div class="bbis-admin-preview" style="width:%1$dpx"><div class="bbis-stack">%2$s</div></div>',
			(int) $size,
			BBIS_Layers::render( $layers, 'admin-' . (int) $id . '-' . (int) $size, true )
		);
	}

	/**
	 * The library's edit page shows the stack and a read-only summary of its
	 * layers. Stacks are changed in Beaver Builder: load, edit, save.
	 *
	 * @param WP_Post $post Stack.
	 */
	public static function add_meta_box( $post ) {
		add_meta_box( 'bbis-stack-summary', __( 'Layers', 'bb-image-stamper' ), array( __CLASS__, 'render_meta_box' ), self::POST_TYPE, 'normal', 'high' );
	}

	/**
	 * Renders the summary meta box.
	 *
	 * @param WP_Post $post Stack.
	 */
	public static function render_meta_box( $post ) {
		$layers = self::normalized( $post->ID );
		if ( ! $layers ) {
			echo '<p>' . esc_html__( 'This stack has no layers that can be shown. A photo it used may have been deleted.', 'bb-image-stamper' ) . '</p>';
			return;
		}

		echo '<div class="bbis-summary"><div class="bbis-resizable">';
		// preview() escapes every attribute it builds.
		echo self::preview( $post->ID, 240 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		// assets/js/bbis-admin.js makes the handle work and sets its aria values.
		printf(
			'<div class="bbis-resize-handle" role="separator" aria-orientation="vertical" tabindex="0" aria-label="%1$s" title="%1$s"></div>',
			esc_attr__( 'Drag to resize the preview', 'bb-image-stamper' )
		);
		echo '</div><ol class="bbis-summary-list">';
		foreach ( self::summary( $layers ) as $line ) {
			printf( '<li><strong>%1$s:</strong> %2$s</li>', esc_html( $line['position'] ), esc_html( $line['text'] ) );
		}
		echo '</ol></div>';
		echo '<p class="description">' . esc_html__( 'To change this stack, load it into a Stack module in Beaver Builder, edit it there and save it to the library again.', 'bb-image-stamper' ) . '</p>';
	}

	/**
	 * One line per layer, front first.
	 *
	 * @param array[] $layers Normalised layers, back to front.
	 * @return array[] Each with position ("Top layer", "Layer 2", ...) and text.
	 */
	public static function summary( $layers ) {
		$count = count( $layers );
		$out   = array();
		foreach ( array_values( array_reverse( $layers ) ) as $i => $layer ) {
			if ( 1 === $count ) {
				$position = __( 'Only layer', 'bb-image-stamper' );
			} elseif ( 0 === $i ) {
				$position = __( 'Top layer', 'bb-image-stamper' );
			} elseif ( $count - 1 === $i ) {
				$position = __( 'Bottom layer', 'bb-image-stamper' );
			} else {
				/* translators: %d: layer number, counted from the top */
				$position = sprintf( __( 'Layer %d', 'bb-image-stamper' ), $i + 1 );
			}
			$text = BBIS_Layers::describe( $layer );
			if ( '' !== $layer['label'] && $layer['label'] !== $text ) {
				$text = $layer['label'] . ': ' . $text;
			}
			$out[] = array(
				'position' => $position,
				'text'     => $text,
			);
		}
		return $out;
	}

	/**
	 * Adds preview and layer-count columns to the library list.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function admin_columns( $columns ) {
		$out = array();
		foreach ( $columns as $key => $label ) {
			if ( 'title' === $key ) {
				$out['bbis_preview'] = __( 'Preview', 'bb-image-stamper' );
			}
			$out[ $key ] = $label;
			if ( 'title' === $key ) {
				$out['bbis_layers'] = __( 'Layers', 'bb-image-stamper' );
			}
		}
		return $out;
	}

	/**
	 * Renders the extra columns.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Stack ID.
	 */
	public static function admin_column_content( $column, $post_id ) {
		if ( 'bbis_preview' === $column ) {
			$html = self::preview( $post_id, 64, true );
			// preview() escapes every attribute it builds.
			echo '' !== $html ? $html : '&mdash;'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} elseif ( 'bbis_layers' === $column ) {
			echo esc_html( number_format_i18n( count( self::normalized( $post_id ) ) ) );
		}
	}

	/**
	 * The module's stack styles plus a few admin-only rules, on the library
	 * screens only.
	 *
	 * @param string $hook Admin page.
	 */
	public static function admin_styles( $hook ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || self::POST_TYPE !== $screen->post_type ) {
			return;
		}
		wp_enqueue_style( 'bbis-stack', BBIS_URL . 'modules/bbis-stack/css/frontend.css', array(), BBIS_VERSION );
		wp_add_inline_style(
			'bbis-stack',
			'.bbis-admin-preview{max-width:100%}'
			. '.column-bbis_preview{width:80px}'
			. '.bbis-admin-preview .bbis-text{font-size:10px;line-height:1.2}'
			. '.column-bbis_preview .bbis-text{font-size:13px;font-weight:600;white-space:nowrap}'
			// Text scales with the preview: 16px at its starting 240px.
			. '.bbis-summary .bbis-admin-preview{container-type:inline-size;flex:0 1 auto;min-width:0}'
			. '.bbis-summary .bbis-admin-preview .bbis-text{font-size:6.6667cqw}'
			// The id outranks wp-admin's own sizes for p and h2 in meta boxes.
			. '#bbis-stack-summary .bbis-text-heading{font-size:1.4em;line-height:1.2;padding:0}'
			. '#bbis-stack-summary .bbis-text-body{font-size:1em}'
			. '.bbis-summary{display:flex;gap:24px;align-items:flex-start;flex-wrap:wrap}'
			. '.bbis-resizable{display:flex;align-items:stretch;max-width:100%}'
			. '.bbis-resize-handle{flex:none;width:12px;margin-left:4px;cursor:ew-resize;touch-action:none;border-radius:2px;'
			. 'background:linear-gradient(#c3c4c7,#c3c4c7) center/2px 100% no-repeat}'
			. '.bbis-resize-handle:hover,.bbis-resize-handle:focus,.is-resizing .bbis-resize-handle{background-image:linear-gradient(#2271b1,#2271b1);background-size:4px 100%}'
			. '.bbis-resize-handle:focus{outline:2px solid #2271b1;outline-offset:2px}'
			. '.is-resizing{user-select:none}'
			. '.bbis-summary-list{margin:0 0 0 1.5em;flex:1 1 280px}'
			. '.bbis-summary-list li{margin-bottom:.6em}'
		);
		if ( 'post' === $screen->base ) {
			wp_enqueue_script( 'bbis-admin', BBIS_URL . 'assets/js/bbis-admin.js', array(), BBIS_Assets::ver( 'assets/js/bbis-admin.js' ), true );
		}
	}
}
