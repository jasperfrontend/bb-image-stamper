<?php
/**
 * Layer stack: turns the module's layer list into markup.
 *
 * A stack is a square. Every layer is one absolutely positioned element that
 * fills that square, written in stack order (first = back, last = front) and
 * without any z-index: positioned elements without a z-index paint in
 * document order (CSS 2.1, Appendix E), so the order of the list is the
 * order on screen. The wrapper isolates the stack, so nothing outside can
 * slide in between layers.
 *
 * Two layer types:
 *   - stamp: a fill (a colour or a photo) cut out by a shape (a flat polygon,
 *     a 3D solid, or none for the full square), drawn as an SVG;
 *   - text:  a heading and a paragraph, both optional, as HTML.
 *
 * Size, offset, rotation and opacity are CSS on the layer element, written by
 * the module's frontend.css.php.
 *
 * @package BBImageStamper
 */

defined( 'ABSPATH' ) || exit;

/**
 * Layer normalisation and rendering.
 */
class BBIS_Layers {

	/** Upper bound on layers per stack. */
	const MAX_LAYERS = 30;

	/** Polygon side limits. */
	const MIN_SIDES = 3;
	const MAX_SIDES = 12;

	/**
	 * A dodecahedron in the default pose, filling the square, for solid
	 * layers that have not been through the editor. Generated with
	 * assets/js/bbis-geometry.js (defaultShape() with cx 0.5, cy 0.5, r 0.47);
	 * tests/default-solid.test.js checks it still matches.
	 *
	 * @var array
	 */
	const DEFAULT_SOLID = array(
		'shape'   => array(
			'q'  => array( 0.941282, 0.200627, -0.265581, -0.056607 ),
			'cx' => 0.5,
			'cy' => 0.5,
			'r'  => 0.47,
		),
		'polygon' => array(
			array( 0.0506, 0.4657 ),
			array( 0.0995, 0.2733 ),
			array( 0.3518, 0.0475 ),
			array( 0.6574, 0.0979 ),
			array( 0.877, 0.2128 ),
			array( 0.9753, 0.5363 ),
			array( 0.8493, 0.6978 ),
			array( 0.6381, 0.9218 ),
			array( 0.5975, 0.9355 ),
			array( 0.2459, 0.8386 ),
			array( 0.1306, 0.7814 ),
		),
		'edges'   => array(
			array( 0.8493, 0.6978, 0.6381, 0.9218 ),
			array( 0.1306, 0.7814, 0.0506, 0.4657 ),
			array( 0.2459, 0.8386, 0.5975, 0.9355 ),
			array( 0.1306, 0.7814, 0.2459, 0.8386 ),
			array( 0.5975, 0.9355, 0.6381, 0.9218 ),
			array( 0.0995, 0.2733, 0.0506, 0.4657 ),
			array( 0.2459, 0.8386, 0.2314, 0.4994 ),
			array( 0.0995, 0.2733, 0.2314, 0.4994 ),
			array( 0.0995, 0.2733, 0.3518, 0.0475 ),
			array( 0.3518, 0.0475, 0.6574, 0.0979 ),
			array( 0.877, 0.2128, 0.6574, 0.0979 ),
			array( 0.8493, 0.6978, 0.9753, 0.5363 ),
			array( 0.9753, 0.5363, 0.877, 0.2128 ),
			array( 0.9753, 0.5363, 0.826, 0.6727 ),
			array( 0.5975, 0.9355, 0.826, 0.6727 ),
			array( 0.6066, 0.3862, 0.2314, 0.4994 ),
			array( 0.6066, 0.3862, 0.6574, 0.0979 ),
			array( 0.6066, 0.3862, 0.826, 0.6727 ),
		),
	);

	/** Heading tags a text layer may use. */
	const HEADING_TAGS = array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'div' );

	/**
	 * Default settings of one layer, as stored by the layer form.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'type'        => 'stamp',
			'label'       => '',
			'fill'        => 'color',
			'fill_color'  => 'a8c5c0',
			'photo'       => '',
			'alt'         => '',
			'shape'       => 'polygon',
			'sides'       => '5',
			'stamp'       => '',
			'show_edges'  => 'no',
			'edge_color'  => 'ffffff',
			'edge_width'  => '2',
			'heading'     => '',
			'heading_tag' => 'h2',
			'text'        => '',
			'size'        => '100',
			'offset_x'    => '0',
			'offset_y'    => '0',
			'rotation'    => '0',
			'opacity'     => '100',
		);
	}

	/**
	 * The module's layers, normalised, in stack order (back to front).
	 * Each keeps its position in the list as `index`, used for CSS classes,
	 * and the raw settings object as `raw`, for Beaver Builder's CSS helpers.
	 *
	 * @param object $settings Module settings.
	 * @return array[]
	 */
	public static function from_settings( $settings ) {
		$list = isset( $settings->layers ) ? $settings->layers : array();
		if ( is_string( $list ) ) {
			$list = json_decode( $list );
		}
		if ( ! is_array( $list ) ) {
			return array();
		}

		$layers = array();
		foreach ( array_slice( array_values( $list ), 0, self::MAX_LAYERS ) as $index => $raw ) {
			$layer = self::normalize( $raw, $index );
			if ( $layer ) {
				$layers[] = $layer;
			}
		}
		return $layers;
	}

	/**
	 * Normalises one layer. Returns null for empty or unusable items.
	 *
	 * @param mixed $raw   Layer settings (object, array or JSON string).
	 * @param int   $index Position in the list.
	 * @return array|null
	 */
	public static function normalize( $raw, $index = 0 ) {
		if ( is_string( $raw ) ) {
			$raw = json_decode( $raw );
		}
		if ( is_array( $raw ) ) {
			$raw = (object) $raw;
		}
		if ( ! is_object( $raw ) ) {
			return null;
		}

		// Missing keys fall back to the defaults. Empty values stay empty:
		// numbers and selects are clamped below, and a cleared colour means
		// "no fill", which skips the layer.
		$defaults = self::defaults();
		$get      = static function ( $key ) use ( $raw, $defaults ) {
			return isset( $raw->$key ) ? $raw->$key : $defaults[ $key ];
		};

		$layer = array(
			'index'    => (int) $index,
			'raw'      => $raw,
			'type'     => 'text' === $get( 'type' ) ? 'text' : 'stamp',
			'label'    => sanitize_text_field( (string) $get( 'label' ) ),
			'size'     => self::number( $get( 'size' ), 1, 400, 100 ),
			'x'        => self::number( $get( 'offset_x' ), -200, 200, 0 ),
			'y'        => self::number( $get( 'offset_y' ), -200, 200, 0 ),
			'rotation' => self::number( $get( 'rotation' ), -360, 360, 0 ),
			'opacity'  => self::number( $get( 'opacity' ), 0, 100, 100 ),
		);

		if ( 'text' === $layer['type'] ) {
			$tag                  = strtolower( (string) $get( 'heading_tag' ) );
			$layer['heading']     = trim( (string) $get( 'heading' ) );
			$layer['heading_tag'] = in_array( $tag, self::HEADING_TAGS, true ) ? $tag : 'h2';
			$layer['text']        = trim( (string) $get( 'text' ) );
			if ( '' === $layer['heading'] && '' === $layer['text'] ) {
				return null;
			}
			return $layer;
		}

		$layer['fill']  = 'photo' === $get( 'fill' ) ? 'photo' : 'color';
		$layer['shape'] = in_array( $get( 'shape' ), array( 'polygon', 'solid', 'none' ), true ) ? $get( 'shape' ) : 'polygon';
		$layer['sides'] = (int) self::number( $get( 'sides' ), self::MIN_SIDES, self::MAX_SIDES, 5 );
		$layer['alt']   = sanitize_text_field( (string) $get( 'alt' ) );

		$data = $get( 'stamp' );
		if ( is_string( $data ) && '' !== $data ) {
			$data = json_decode( $data, true );
		}
		$data = BBIS_Stamps::sanitize_parts( is_object( $data ) ? json_decode( wp_json_encode( $data ), true ) : $data );

		if ( 'photo' === $layer['fill'] ) {
			$attachment_id = absint( $get( 'photo' ) );
			if ( ! $attachment_id && ! empty( $data['attachment_id'] ) ) {
				$attachment_id = $data['attachment_id'];
			}
			if ( ! $attachment_id || ! wp_attachment_is_image( $attachment_id ) ) {
				return null;
			}
			$layer['attachment_id'] = $attachment_id;
			$layer['crop']          = $data['crop'] ? $data['crop'] : self::cover_crop( $attachment_id );
		} else {
			$layer['color'] = self::css_color( $get( 'fill_color' ) );
			if ( '' === $layer['color'] ) {
				return null;
			}
		}

		if ( 'solid' === $layer['shape'] ) {
			if ( count( $data['polygon'] ) >= 3 ) {
				$layer['solid']   = $data['shape'];
				$layer['outline'] = $data['polygon'];
				$layer['edges']   = $data['edges'];
			} else {
				$layer['solid']   = self::DEFAULT_SOLID['shape'];
				$layer['outline'] = self::DEFAULT_SOLID['polygon'];
				$layer['edges']   = self::DEFAULT_SOLID['edges'];
			}
			$layer['show_edges'] = 'yes' === $get( 'show_edges' );
			$layer['edge_color'] = self::css_color( $get( 'edge_color' ) );
			$layer['edge_width'] = self::number( $get( 'edge_width' ), 0, 50, 2 );
			if ( '' === $layer['edge_color'] ) {
				$layer['edge_color'] = '#ffffff';
			}
		} elseif ( 'polygon' === $layer['shape'] ) {
			$layer['outline'] = self::polygon( $layer['sides'] );
			$layer['edges']   = array();
		} else {
			$layer['outline'] = null;
			$layer['edges']   = array();
		}

		return $layer;
	}

	/**
	 * Renders the layers of a stack, back to front.
	 *
	 * @param array[] $layers  Normalised layers.
	 * @param string  $node_id Beaver Builder node ID, for unique SVG ids.
	 * @return string
	 */
	public static function render( $layers, $node_id ) {
		$html = '';
		foreach ( $layers as $layer ) {
			$classes = 'bbis-layer bbis-layer-' . $layer['type'] . ' bbis-layer-' . $layer['index'];

			if ( 'text' === $layer['type'] ) {
				$inner = '';
				if ( '' !== $layer['heading'] ) {
					$inner .= sprintf(
						'<%1$s class="bbis-text-heading">%2$s</%1$s>',
						$layer['heading_tag'],
						esc_html( $layer['heading'] )
					);
				}
				if ( '' !== $layer['text'] ) {
					$inner .= '<p class="bbis-text-body">' . nl2br( esc_html( $layer['text'] ) ) . '</p>';
				}
				$html .= '<div class="' . esc_attr( $classes ) . '"><div class="bbis-text">' . $inner . '</div></div>';
				continue;
			}

			$svg = self::svg(
				array(
					'id'            => 'bbis-' . $node_id . '-' . $layer['index'],
					'outline'       => $layer['outline'],
					'fill'          => $layer['fill'],
					'color'         => isset( $layer['color'] ) ? $layer['color'] : '',
					'attachment_id' => isset( $layer['attachment_id'] ) ? $layer['attachment_id'] : 0,
					'crop'          => isset( $layer['crop'] ) ? $layer['crop'] : null,
					'edges'         => $layer['edges'],
					'show_edges'    => ! empty( $layer['show_edges'] ),
					'edge_color'    => isset( $layer['edge_color'] ) ? $layer['edge_color'] : '',
					'edge_width'    => isset( $layer['edge_width'] ) ? $layer['edge_width'] : 0,
					'alt'           => $layer['alt'],
				)
			);
			if ( '' !== $svg ) {
				$html .= '<div class="' . esc_attr( $classes ) . '">' . $svg . '</div>';
			}
		}
		return $html;
	}

	/**
	 * Renders one stamp as an inline SVG in the 0..VIEWBOX square: a colour
	 * or a photo, clipped to an outline when there is one, plus optional
	 * edge lines.
	 *
	 * @param array $args {
	 *     @type string     $id            Unique id prefix (clip path ids derive from it).
	 *     @type array|null $outline       Outline points as fractions of the square, or null for the full square.
	 *     @type string     $fill          'color' or 'photo'.
	 *     @type string     $color         CSS colour, for a colour fill.
	 *     @type int        $attachment_id Image, for a photo fill.
	 *     @type array      $crop          Square crop of the photo, fractions x, y, w, h.
	 *     @type array      $edges         Edge lines, each x1, y1, x2, y2 as fractions.
	 *     @type bool       $show_edges    Draw the edges.
	 *     @type string     $edge_color    CSS colour of the edges.
	 *     @type float      $edge_width    Edge width in CSS pixels.
	 *     @type string     $alt           Accessible label. For photos it falls back to the attachment's alt text.
	 *     @type int        $target        Desired pixels across the crop, used to pick an image size.
	 *     @type string     $class         Class of the svg element.
	 * }
	 * @return string
	 */
	public static function svg( $args ) {
		$args = wp_parse_args(
			$args,
			array(
				'id'            => 'bbis-' . wp_unique_id(),
				'outline'       => null,
				'fill'          => 'color',
				'color'         => '',
				'attachment_id' => 0,
				'crop'          => null,
				'edges'         => array(),
				'show_edges'    => false,
				'edge_color'    => '#ffffff',
				'edge_width'    => 2,
				'alt'           => '',
				'target'        => 1200,
				'class'         => 'bbis-stamp',
			)
		);

		$vb      = BBIS_Stamps::VIEWBOX;
		$clip_id = sanitize_html_class( $args['id'] ) . '-clip';
		$points  = '';
		if ( is_array( $args['outline'] ) && count( $args['outline'] ) >= 3 ) {
			$pairs = array();
			foreach ( $args['outline'] as $p ) {
				$pairs[] = BBIS_Stamps::fmt( $p[0] * $vb ) . ',' . BBIS_Stamps::fmt( $p[1] * $vb );
			}
			$points = implode( ' ', $pairs );
		}

		$alt  = trim( (string) $args['alt'] );
		$body = '';

		if ( 'photo' === $args['fill'] ) {
			$crop = is_array( $args['crop'] ) ? $args['crop'] : self::cover_crop( $args['attachment_id'] );
			$url  = $crop ? BBIS_Stamps::image_url( $args['attachment_id'], $crop['w'], (int) $args['target'] ) : false;
			if ( ! $url ) {
				return '';
			}
			if ( '' === $alt ) {
				$alt = trim( (string) get_post_meta( $args['attachment_id'], '_wp_attachment_image_alt', true ) );
			}
			$width  = $vb / $crop['w'];
			$height = $vb / $crop['h'];
			if ( '' !== $points ) {
				$body .= '<defs><clipPath id="' . esc_attr( $clip_id ) . '" clipPathUnits="userSpaceOnUse"><polygon points="' . esc_attr( $points ) . '"/></clipPath></defs>';
			}
			$body .= sprintf(
				'<image href="%1$s" x="%2$s" y="%3$s" width="%4$s" height="%5$s" preserveAspectRatio="none"%6$s/>',
				esc_url( $url ),
				BBIS_Stamps::fmt( -$crop['x'] * $width ),
				BBIS_Stamps::fmt( -$crop['y'] * $height ),
				BBIS_Stamps::fmt( $width ),
				BBIS_Stamps::fmt( $height ),
				'' !== $points ? ' clip-path="url(#' . esc_attr( $clip_id ) . ')"' : ''
			);
		} else {
			if ( '' === $args['color'] ) {
				return '';
			}
			$body .= '' !== $points
				? '<polygon class="bbis-fill" points="' . esc_attr( $points ) . '" fill="' . esc_attr( $args['color'] ) . '"/>'
				: '<rect class="bbis-fill" width="' . $vb . '" height="' . $vb . '" fill="' . esc_attr( $args['color'] ) . '"/>';
		}

		if ( $args['show_edges'] && ! empty( $args['edges'] ) && (float) $args['edge_width'] > 0 ) {
			$d = '';
			foreach ( $args['edges'] as $e ) {
				$d .= 'M' . BBIS_Stamps::fmt( $e[0] * $vb ) . ' ' . BBIS_Stamps::fmt( $e[1] * $vb ) . 'L' . BBIS_Stamps::fmt( $e[2] * $vb ) . ' ' . BBIS_Stamps::fmt( $e[3] * $vb );
			}
			$body .= sprintf(
				'<path class="bbis-stamp-edges" d="%1$s" fill="none" stroke="%2$s" stroke-width="%3$s" stroke-linecap="round" stroke-linejoin="round" vector-effect="non-scaling-stroke"/>',
				esc_attr( $d ),
				esc_attr( $args['edge_color'] ),
				esc_attr( BBIS_Stamps::fmt( max( 0, (float) $args['edge_width'] ) ) )
			);
		}

		$svg  = '<svg class="' . esc_attr( $args['class'] ) . '" viewBox="0 0 ' . $vb . ' ' . $vb . '" xmlns="http://www.w3.org/2000/svg"';
		$svg .= ( 'photo' === $args['fill'] && '' !== $alt ) ? ' role="img" aria-label="' . esc_attr( $alt ) . '"' : ' aria-hidden="true" focusable="false"';
		$svg .= '>' . $body . '</svg>';
		return $svg;
	}

	/**
	 * A regular polygon with one corner at the top, filling the square
	 * (circumradius half the side), as fractions of the square.
	 *
	 * @param int $sides Number of sides.
	 * @return array
	 */
	public static function polygon( $sides ) {
		$sides  = max( self::MIN_SIDES, min( self::MAX_SIDES, (int) $sides ) );
		$points = array();
		for ( $k = 0; $k < $sides; $k++ ) {
			$angle    = deg2rad( -90 + $k * 360 / $sides );
			$points[] = array( round( 0.5 + 0.5 * cos( $angle ), 5 ), round( 0.5 + 0.5 * sin( $angle ), 5 ) );
		}
		return $points;
	}

	/**
	 * The largest centred square of a photo, as crop fractions.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array|null
	 */
	public static function cover_crop( $attachment_id ) {
		$meta = wp_get_attachment_metadata( $attachment_id );
		if ( empty( $meta['width'] ) || empty( $meta['height'] ) ) {
			return null;
		}
		$w = (float) $meta['width'];
		$h = (float) $meta['height'];
		if ( $w >= $h ) {
			$cw = $h / $w;
			return array(
				'x' => round( ( 1 - $cw ) / 2, 5 ),
				'y' => 0.0,
				'w' => round( $cw, 5 ),
				'h' => 1.0,
			);
		}
		$ch = $w / $h;
		return array(
			'x' => 0.0,
			'y' => round( ( 1 - $ch ) / 2, 5 ),
			'w' => 1.0,
			'h' => round( $ch, 5 ),
		);
	}

	/**
	 * A layer for a module saved before layers existed (version 0.1), built
	 * from its stamp and edge settings. The stamp's data is copied into the
	 * layer, so the module no longer depends on the library entry once saved.
	 *
	 * @param object $settings Raw module settings.
	 * @return object|null
	 */
	public static function legacy_layer( $settings ) {
		$stamp = BBIS_Stamps::get( isset( $settings->stamp_id ) ? (int) $settings->stamp_id : 0 );
		if ( ! $stamp ) {
			return null;
		}

		$layer = (object) self::defaults();

		$layer->label      = get_the_title( (int) $settings->stamp_id );
		$layer->fill       = 'photo';
		$layer->photo      = (string) $stamp['attachment_id'];
		// Beaver Builder's photo field shows its preview from this companion
		// setting, which it writes itself when a photo is picked in the UI.
		$layer->photo_src = (string) wp_get_attachment_image_url( $stamp['attachment_id'], 'full' );
		$layer->shape      = 'solid';
		// Shortest round-trip floats (0.31663, not 0.31663000000000002), as
		// some PHP setups default to 17 significant digits.
		$precision = ini_get( 'serialize_precision' );
		ini_set( 'serialize_precision', '-1' ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		$layer->stamp = wp_json_encode(
			array(
				'crop'    => $stamp['crop'],
				'shape'   => $stamp['shape'],
				'polygon' => $stamp['polygon'],
				'edges'   => $stamp['edges'],
			)
		);
		ini_set( 'serialize_precision', $precision ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		$layer->show_edges = isset( $settings->show_edges ) && 'yes' === $settings->show_edges ? 'yes' : 'no';
		$layer->edge_color = isset( $settings->edge_color ) && '' !== $settings->edge_color ? $settings->edge_color : 'ffffff';
		$layer->edge_width = isset( $settings->edge_width ) && '' !== $settings->edge_width ? (string) $settings->edge_width : '2';
		$layer->alt        = isset( $settings->alt ) ? (string) $settings->alt : '';

		return $layer;
	}

	/**
	 * A CSS colour from a Beaver Builder colour field: hex with or without #,
	 * rgb(a) / hsl(a), or a CSS variable (global colours). Anything else
	 * becomes an empty string.
	 *
	 * @param mixed $value Colour setting.
	 * @return string
	 */
	public static function css_color( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		if ( preg_match( '/^#?([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $value, $m ) ) {
			return '#' . strtolower( $m[1] );
		}
		if ( preg_match( '/^(rgba?|hsla?)\([0-9.,%\s\/deg]+\)$/i', $value ) ) {
			return $value;
		}
		if ( preg_match( '/^var\(--[A-Za-z0-9_-]+\)$/', $value ) ) {
			return $value;
		}
		return '';
	}

	/**
	 * A clamped number from a setting.
	 *
	 * @param mixed $value    Value.
	 * @param float $min      Minimum.
	 * @param float $max      Maximum.
	 * @param float $fallback Used when the value is not numeric.
	 * @return float
	 */
	public static function number( $value, $min, $max, $fallback ) {
		if ( ! is_numeric( $value ) ) {
			return (float) $fallback;
		}
		return max( (float) $min, min( (float) $max, (float) $value ) );
	}
}
