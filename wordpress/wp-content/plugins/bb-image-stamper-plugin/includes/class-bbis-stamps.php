<?php
/**
 * Stamp data: a photo's square crop plus a 3D shape's pose, outline, edges
 * and visible faces, all as fractions. Layers store it as the editor's result
 * (`bbis_stamp`). Also image helpers shared by the renderer and the editor.
 *
 * Stamp data never touches the media library. The layer references its
 * photo by attachment ID, and the stamp stores the crop and outline as
 * numbers.
 *
 * @package BBImageStamper
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stamp data and image helpers.
 */
class BBIS_Stamps {

	/** Size of the SVG viewBox. Stored coordinates are fractions (0..1) of it. */
	const VIEWBOX = 1000;

	/** Upper bounds keep stored data small and rendering predictable. */
	const MAX_POLYGON_POINTS = 32;
	const MAX_EDGES          = 30;
	const MAX_FACES          = 6;

	/**
	 * Decodes a layer's `bbis_stamp` setting. After a save, Beaver Builder
	 * hands the settings back with extra backslashes until the builder is
	 * reloaded. Stamp data is only numbers and fixed keys, so it never has
	 * backslashes of its own and they can all go.
	 *
	 * @param string $json Setting value.
	 * @return array|null
	 */
	public static function decode( $json ) {
		$data = json_decode( str_replace( '\\', '', (string) $json ), true );
		return is_array( $data ) ? $data : null;
	}

	/**
	 * Sanitizes whatever parts of stamp data are present, without requiring
	 * any of them: the editor's result (crop, pose, outline, edges, faces)
	 * may be missing until the editor has been used. Coordinates are
	 * fractions: crop is relative to the full photo, polygon, edges and the
	 * corners of faces to the square crop. A face also has its normal, the
	 * direction it looks in, with y pointing up.
	 *
	 * @param mixed $raw Raw data.
	 * @return array {crop: array|null, shape: array, polygon: array, edges: array, faces: array}
	 */
	public static function sanitize_parts( $raw ) {
		$raw = is_array( $raw ) ? $raw : array();

		$crop = null;
		if ( isset( $raw['crop'] ) && is_array( $raw['crop'] ) ) {
			$crop = array(
				'x' => self::num( $raw['crop'], 'x', 0, 1 ),
				'y' => self::num( $raw['crop'], 'y', 0, 1 ),
				'w' => self::num( $raw['crop'], 'w', 0.001, 1 ),
				'h' => self::num( $raw['crop'], 'h', 0.001, 1 ),
			);
		}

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
			'cx' => isset( $shape['cx'] ) ? self::num( $shape, 'cx', -1, 2 ) : 0.5,
			'cy' => isset( $shape['cy'] ) ? self::num( $shape, 'cy', -1, 2 ) : 0.5,
			'r'  => isset( $shape['r'] ) ? self::num( $shape, 'r', 0.01, 2 ) : 0.42,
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

		$faces = array();
		if ( isset( $raw['faces'] ) && is_array( $raw['faces'] ) ) {
			foreach ( array_slice( $raw['faces'], 0, self::MAX_FACES ) as $face ) {
				$face = self::sanitize_face( $face );
				if ( $face ) {
					$faces[] = $face;
				}
			}
		}

		return array(
			'crop'    => $crop,
			'shape'   => $shape,
			'polygon' => $polygon,
			'edges'   => $edges,
			'faces'   => $faces,
		);
	}

	/**
	 * Sanitizes one visible face: exactly five corners and a normal of three
	 * numbers.
	 *
	 * @param mixed $face Raw face.
	 * @return array|null {p: array, n: array}, or null when it is not valid.
	 */
	private static function sanitize_face( $face ) {
		if ( ! is_array( $face ) || ! isset( $face['p'], $face['n'] ) || ! is_array( $face['p'] ) || ! is_array( $face['n'] ) ) {
			return null;
		}
		if ( 5 !== count( $face['p'] ) || 3 !== count( $face['n'] ) ) {
			return null;
		}

		$points = array();
		foreach ( $face['p'] as $point ) {
			if ( ! is_array( $point ) || 2 !== count( $point ) ) {
				return null;
			}
			$point    = array_values( $point );
			$points[] = array( self::clamp( $point[0], -1, 2 ), self::clamp( $point[1], -1, 2 ) );
		}

		$normal = array();
		foreach ( $face['n'] as $v ) {
			if ( ! is_numeric( $v ) ) {
				return null;
			}
			$normal[] = self::clamp( $v, -1, 1 );
		}

		return array(
			'p' => $points,
			'n' => $normal,
		);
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
	public static function fmt( $v ) {
		$s = number_format( (float) $v, 2, '.', '' );
		return rtrim( rtrim( $s, '0' ), '.' );
	}
}
