<?php
/**
 * Stamp library: a private post type that stores photo + crop + shape data,
 * and the SVG renderer that turns a stamp into markup.
 *
 * A stamp never touches the media library. It references an attachment by ID
 * and stores the square crop and the dodecahedron outline as numbers.
 *
 * @package BBImageStamper
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stamp storage and rendering.
 */
class BBIS_Stamps {

	const POST_TYPE = 'bbis_stamp';
	const META_KEY  = '_bbis_stamp';

	/** Size of the SVG viewBox. Stored coordinates are fractions (0..1) of it. */
	const VIEWBOX = 1000;

	/** Upper bounds keep stored data small and rendering predictable. */
	const MAX_POLYGON_POINTS = 32;
	const MAX_EDGES          = 30;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( __CLASS__, 'admin_columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( __CLASS__, 'admin_column_content' ), 10, 2 );
	}

	/**
	 * Registers the stamp post type. It is not public: stamps only exist
	 * to be placed with the Stamped Image module.
	 */
	public static function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Stamps', 'bb-image-stamper' ),
					'singular_name' => _x( 'Stamp', 'noun: one saved stamp', 'bb-image-stamper' ),
					'all_items'     => __( 'Stamps', 'bb-image-stamper' ),
					'edit_item'     => __( 'Edit stamp', 'bb-image-stamper' ),
					'search_items'  => __( 'Search stamps', 'bb-image-stamper' ),
					'not_found'     => __( 'No stamps yet. Make one with the Stamped Image module in Beaver Builder.', 'bb-image-stamper' ),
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
	 * Returns a stamp's sanitized data, or null when it is missing or broken.
	 *
	 * @param int $id Stamp post ID.
	 * @return array|null
	 */
	public static function get( $id ) {
		$id = absint( $id );
		if ( ! $id || self::POST_TYPE !== get_post_type( $id ) || 'publish' !== get_post_status( $id ) ) {
			return null;
		}
		return self::sanitize( get_post_meta( $id, self::META_KEY, true ) );
	}

	/**
	 * Creates or updates a stamp.
	 *
	 * @param int    $id    Existing stamp ID, or 0 to create one.
	 * @param array  $data  Unsanitized stamp data.
	 * @param string $title Stamp title.
	 * @return int|WP_Error Stamp ID.
	 */
	public static function save( $id, $data, $title ) {
		$clean = self::sanitize( $data );
		if ( ! $clean ) {
			return new WP_Error( 'bbis_invalid', __( 'The stamp data is incomplete or the photo no longer exists.', 'bb-image-stamper' ) );
		}

		$title = sanitize_text_field( $title );
		if ( '' === $title ) {
			$title = get_the_title( $clean['attachment_id'] );
		}

		$postarr = array(
			'post_type'   => self::POST_TYPE,
			'post_status' => 'publish',
			'post_title'  => $title,
		);

		if ( $id ) {
			if ( self::POST_TYPE !== get_post_type( $id ) ) {
				return new WP_Error( 'bbis_not_found', __( 'That stamp no longer exists.', 'bb-image-stamper' ) );
			}
			$postarr['ID'] = absint( $id );
			$result        = wp_update_post( $postarr, true );
		} else {
			$result = wp_insert_post( $postarr, true );
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		update_post_meta( $result, self::META_KEY, $clean );
		return (int) $result;
	}

	/**
	 * Validates and normalizes stamp data. Coordinates are fractions:
	 * crop is relative to the full photo, polygon and edges to the square crop.
	 *
	 * @param mixed $raw Raw data.
	 * @return array|null
	 */
	public static function sanitize( $raw ) {
		if ( ! is_array( $raw ) ) {
			return null;
		}

		$attachment_id = isset( $raw['attachment_id'] ) ? absint( $raw['attachment_id'] ) : 0;
		if ( ! $attachment_id || ! wp_attachment_is_image( $attachment_id ) ) {
			return null;
		}

		$crop = isset( $raw['crop'] ) && is_array( $raw['crop'] ) ? $raw['crop'] : array();
		$crop = array(
			'x' => self::num( $crop, 'x', 0, 1 ),
			'y' => self::num( $crop, 'y', 0, 1 ),
			'w' => self::num( $crop, 'w', 0.001, 1 ),
			'h' => self::num( $crop, 'h', 0.001, 1 ),
		);

		$shape = isset( $raw['shape'] ) && is_array( $raw['shape'] ) ? $raw['shape'] : array();
		$q     = isset( $shape['q'] ) && is_array( $shape['q'] ) ? array_values( $shape['q'] ) : array( 1, 0, 0, 0 );
		$q     = array_map(
			static function ( $v ) {
				return round( max( -1, min( 1, (float) $v ) ), 6 );
			},
			array_slice( array_pad( $q, 4, 0 ), 0, 4 )
		);
		$shape = array(
			'q'  => $q,
			'cx' => self::num( $shape, 'cx', -1, 2 ),
			'cy' => self::num( $shape, 'cy', -1, 2 ),
			'r'  => self::num( $shape, 'r', 0.01, 2 ),
		);

		$polygon = array();
		if ( isset( $raw['polygon'] ) && is_array( $raw['polygon'] ) ) {
			foreach ( array_slice( $raw['polygon'], 0, self::MAX_POLYGON_POINTS ) as $point ) {
				if ( is_array( $point ) && count( $point ) >= 2 ) {
					$point     = array_values( $point );
					$polygon[] = array( self::clamp( $point[0], -1, 2 ), self::clamp( $point[1], -1, 2 ) );
				}
			}
		}
		if ( count( $polygon ) < 3 ) {
			return null;
		}

		$edges = array();
		if ( isset( $raw['edges'] ) && is_array( $raw['edges'] ) ) {
			foreach ( array_slice( $raw['edges'], 0, self::MAX_EDGES ) as $edge ) {
				if ( is_array( $edge ) && count( $edge ) >= 4 ) {
					$edge    = array_values( $edge );
					$edges[] = array(
						self::clamp( $edge[0], -1, 2 ),
						self::clamp( $edge[1], -1, 2 ),
						self::clamp( $edge[2], -1, 2 ),
						self::clamp( $edge[3], -1, 2 ),
					);
				}
			}
		}

		return array(
			'v'             => 1,
			'attachment_id' => $attachment_id,
			'crop'          => $crop,
			'shape'         => $shape,
			'polygon'       => $polygon,
			'edges'         => $edges,
		);
	}

	/**
	 * Renders a stamp as an inline SVG: the photo, clipped to the
	 * dodecahedron outline inside the square crop, plus optional edge lines.
	 *
	 * @param array $stamp Sanitized stamp data.
	 * @param array $args  {
	 *     @type string $id         Unique ID for the clipPath (required to be unique on the page).
	 *     @type bool   $show_edges Draw the visible 3D edges over the photo.
	 *     @type string $edge_color CSS color for the edge lines.
	 *     @type float  $edge_width Edge line width in CSS pixels.
	 *     @type string $alt        Accessible label. Falls back to the attachment's alt text.
	 *     @type int    $target     Desired pixel size of the crop side, used to pick an image size.
	 * }
	 * @return string
	 */
	public static function render_svg( $stamp, $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'id'         => 'bbis-' . wp_unique_id(),
				'show_edges' => false,
				'edge_color' => '#ffffff',
				'edge_width' => 2,
				'alt'        => '',
				'target'     => 1200,
				'class'      => 'bbis-stamp',
			)
		);

		$url = self::image_url( $stamp['attachment_id'], $stamp['crop']['w'], (int) $args['target'] );
		if ( ! $url ) {
			return '';
		}

		$vb   = self::VIEWBOX;
		$crop = $stamp['crop'];
		$img  = array(
			'width'  => $vb / $crop['w'],
			'height' => $vb / $crop['h'],
		);
		$img['x'] = -$crop['x'] * $img['width'];
		$img['y'] = -$crop['y'] * $img['height'];

		$points = array();
		foreach ( $stamp['polygon'] as $p ) {
			$points[] = self::fmt( $p[0] * $vb ) . ',' . self::fmt( $p[1] * $vb );
		}

		$alt = '' !== trim( (string) $args['alt'] )
			? $args['alt']
			: (string) get_post_meta( $stamp['attachment_id'], '_wp_attachment_image_alt', true );

		$clip_id = sanitize_html_class( $args['id'] ) . '-clip';

		$svg  = '<svg class="' . esc_attr( $args['class'] ) . '" viewBox="0 0 ' . $vb . ' ' . $vb . '" xmlns="http://www.w3.org/2000/svg"';
		$svg .= '' !== $alt ? ' role="img" aria-label="' . esc_attr( $alt ) . '"' : ' aria-hidden="true" focusable="false"';
		$svg .= '>';
		$svg .= '<defs><clipPath id="' . esc_attr( $clip_id ) . '" clipPathUnits="userSpaceOnUse"><polygon points="' . esc_attr( implode( ' ', $points ) ) . '"/></clipPath></defs>';
		$svg .= sprintf(
			'<image href="%1$s" x="%2$s" y="%3$s" width="%4$s" height="%5$s" preserveAspectRatio="none" clip-path="url(#%6$s)"/>',
			esc_url( $url ),
			self::fmt( $img['x'] ),
			self::fmt( $img['y'] ),
			self::fmt( $img['width'] ),
			self::fmt( $img['height'] ),
			esc_attr( $clip_id )
		);

		if ( $args['show_edges'] && ! empty( $stamp['edges'] ) ) {
			$d = '';
			foreach ( $stamp['edges'] as $e ) {
				$d .= 'M' . self::fmt( $e[0] * $vb ) . ' ' . self::fmt( $e[1] * $vb ) . 'L' . self::fmt( $e[2] * $vb ) . ' ' . self::fmt( $e[3] * $vb );
			}
			$svg .= sprintf(
				'<path class="bbis-stamp-edges" d="%1$s" fill="none" stroke="%2$s" stroke-width="%3$s" stroke-linecap="round" stroke-linejoin="round" vector-effect="non-scaling-stroke"/>',
				esc_attr( $d ),
				esc_attr( $args['edge_color'] ),
				esc_attr( self::fmt( max( 0, (float) $args['edge_width'] ) ) )
			);
		}

		$svg .= '</svg>';
		return $svg;
	}

	/**
	 * Picks the smallest image size that still gives the crop enough pixels.
	 * Only sizes with the same aspect ratio as the original qualify, because
	 * hard-cropped sizes would shift the stored crop fractions.
	 *
	 * @param int   $attachment_id Attachment ID.
	 * @param float $crop_w        Crop side as a fraction of the photo width.
	 * @param int   $target        Desired pixels across the crop side.
	 * @return string|false
	 */
	public static function image_url( $attachment_id, $crop_w, $target ) {
		$full = wp_get_attachment_image_src( $attachment_id, 'full' );
		if ( ! $full ) {
			return false;
		}

		$meta = wp_get_attachment_metadata( $attachment_id );
		if ( empty( $meta['width'] ) || empty( $meta['height'] ) || empty( $meta['sizes'] ) ) {
			return $full[0];
		}

		$ratio      = $meta['width'] / $meta['height'];
		$candidates = array();
		foreach ( $meta['sizes'] as $name => $size ) {
			if ( empty( $size['width'] ) || empty( $size['height'] ) ) {
				continue;
			}
			if ( abs( $size['width'] / $size['height'] - $ratio ) / $ratio > 0.01 ) {
				continue;
			}
			$candidates[ $name ] = (int) $size['width'];
		}
		asort( $candidates );

		foreach ( $candidates as $name => $width ) {
			if ( $width * $crop_w >= $target ) {
				$src = wp_get_attachment_image_src( $attachment_id, $name );
				if ( $src ) {
					return $src[0];
				}
			}
		}
		return $full[0];
	}

	/**
	 * Data the editor needs to show a stamp's photo.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array|null
	 */
	public static function editor_image( $attachment_id ) {
		$meta  = wp_get_attachment_metadata( $attachment_id );
		$large = wp_get_attachment_image_src( $attachment_id, 'large' );
		if ( ! $large || empty( $meta['width'] ) || empty( $meta['height'] ) ) {
			return null;
		}
		return array(
			'id'     => (int) $attachment_id,
			// wp_get_attachment_url() skips its https fix inside admin-ajax,
			// which would make the canvas load mixed content on https sites.
			'url'    => set_url_scheme( $large[0] ),
			'width'  => (int) $meta['width'],
			'height' => (int) $meta['height'],
		);
	}

	/**
	 * Adds a preview column to the Stamps list in wp-admin.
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
		}
		return $out;
	}

	/**
	 * Renders the preview column.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Stamp ID.
	 */
	public static function admin_column_content( $column, $post_id ) {
		if ( 'bbis_preview' !== $column ) {
			return;
		}
		$stamp = self::get( $post_id );
		if ( ! $stamp ) {
			echo '&mdash;';
			return;
		}
		// render_svg escapes every attribute it builds.
		echo '<div style="width:64px;height:64px">' . self::render_svg( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			$stamp,
			array(
				'id'     => 'bbis-admin-' . $post_id,
				'target' => 128,
				'alt'    => get_the_title( $post_id ),
			)
		) . '</div>';
	}

	/**
	 * Reads a float from an array and clamps it.
	 *
	 * @param array  $arr Source.
	 * @param string $key Key.
	 * @param float  $min Minimum.
	 * @param float  $max Maximum.
	 * @return float
	 */
	private static function num( $arr, $key, $min, $max ) {
		return self::clamp( isset( $arr[ $key ] ) ? $arr[ $key ] : $min, $min, $max );
	}

	/**
	 * Clamps and rounds a number.
	 *
	 * @param mixed $v   Value.
	 * @param float $min Minimum.
	 * @param float $max Maximum.
	 * @return float
	 */
	private static function clamp( $v, $min, $max ) {
		$v = is_numeric( $v ) ? (float) $v : $min;
		return round( max( $min, min( $max, $v ) ), 5 );
	}

	/**
	 * Formats a number for SVG output.
	 *
	 * @param float $v Value.
	 * @return string
	 */
	private static function fmt( $v ) {
		$s = number_format( (float) $v, 2, '.', '' );
		return rtrim( rtrim( $s, '0' ), '.' );
	}
}
