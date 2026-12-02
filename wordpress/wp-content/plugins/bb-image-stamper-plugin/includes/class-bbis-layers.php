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
			// Not `type`: while a layer form is open, Beaver Builder's preview
			// sends the module form and the layer form together, and a layer
			// field named `type` replaces the module's own type, which makes
			// the module disappear from the page.
			'layer_type'  => 'stamp',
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
			'type'     => 'text' === self::kind( $raw ) ? 'text' : 'stamp',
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
	 * CSS for a layer's size, offset, rotation and opacity.
	 *
	 * @param array $layer Normalised layer.
	 * @return array Property => value; empty when the layer is untouched.
	 */
	public static function props( $layer ) {
		$parts = array();
		if ( $layer['x'] || $layer['y'] ) {
			// translate() percentages refer to the layer box, which is the square.
			$parts[] = sprintf( 'translate(%s%%, %s%%)', BBIS_Stamps::fmt( $layer['x'] ), BBIS_Stamps::fmt( $layer['y'] ) );
		}
		if ( $layer['rotation'] ) {
			$parts[] = sprintf( 'rotate(%sdeg)', BBIS_Stamps::fmt( $layer['rotation'] ) );
		}
		// Text is not scaled: for text, size is the width of the text block.
		if ( 'text' !== $layer['type'] && 100.0 !== (float) $layer['size'] ) {
			$parts[] = sprintf( 'scale(%s)', BBIS_Stamps::fmt( $layer['size'] / 100 ) );
		}

		$props = array();
		if ( $parts ) {
			$props['transform'] = implode( ' ', $parts );
		}
		if ( 100.0 !== (float) $layer['opacity'] ) {
			$props['opacity'] = BBIS_Stamps::fmt( $layer['opacity'] / 100 );
		}
		return $props;
	}

	/**
	 * Renders the layers of a stack, back to front.
	 *
	 * @param array[] $layers  Normalised layers.
	 * @param string  $node_id Beaver Builder node ID, for unique SVG ids.
	 * @param bool    $inline  Write each layer's position and opacity as a
	 *                         style attribute. The module writes them to its
	 *                         CSS file instead; wp-admin previews have none.
	 * @return string
	 */
	public static function render( $layers, $node_id, $inline = false ) {
		$html = '';
		foreach ( $layers as $layer ) {
			$classes = 'bbis-layer bbis-layer-' . $layer['type'] . ' bbis-layer-' . $layer['index'];
			$style   = '';
			if ( $inline ) {
				foreach ( self::props( $layer ) as $prop => $value ) {
					$style .= $prop . ':' . $value . ';';
				}
				$style = '' !== $style ? ' style="' . esc_attr( $style ) . '"' : '';
			}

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
				$text_style = $inline ? ' style="width:' . esc_attr( BBIS_Stamps::fmt( $layer['size'] ) ) . '%"' : '';
				$html      .= '<div class="' . esc_attr( $classes ) . '"' . $style . '><div class="bbis-text"' . $text_style . '>' . $inner . '</div></div>';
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
				$html .= '<div class="' . esc_attr( $classes ) . '"' . $style . '>' . $svg . '</div>';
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
	 * A layer's kind, `stamp` or `text`. Layers saved by 0.2.0 to 0.2.2 keep
	 * it in `type` instead of `layer_type`.
	 *
	 * @param object $raw Layer settings.
	 * @return string
	 */
	public static function kind( $raw ) {
		if ( isset( $raw->layer_type ) && is_scalar( $raw->layer_type ) ) {
			return (string) $raw->layer_type;
		}
		if ( isset( $raw->type ) && is_scalar( $raw->type ) ) {
			return (string) $raw->type;
		}
		return 'stamp';
	}

	/**
	 * Moves a layer's kind from `type` (0.2.0 to 0.2.2) to `layer_type`, so
	 * the layer form shows it and no layer setting is named `type`.
	 *
	 * @param object $layer Layer settings, changed in place.
	 */
	public static function upgrade( $layer ) {
		if ( ! is_object( $layer ) || ! isset( $layer->type ) ) {
			return;
		}
		if ( ! isset( $layer->layer_type ) ) {
			$layer->layer_type = $layer->type;
		}
		unset( $layer->type );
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
		$stamp_id = isset( $settings->stamp_id ) ? (int) $settings->stamp_id : 0;
		$stamp    = BBIS_Stamps::get( $stamp_id );
		if ( ! $stamp ) {
			return null;
		}

		$layer = self::layer_from_stamp( $stamp, get_the_title( $stamp_id ) );

		$layer->show_edges = isset( $settings->show_edges ) && 'yes' === $settings->show_edges ? 'yes' : 'no';
		$layer->edge_color = isset( $settings->edge_color ) && '' !== $settings->edge_color ? $settings->edge_color : 'ffffff';
		$layer->edge_width = isset( $settings->edge_width ) && '' !== $settings->edge_width ? (string) $settings->edge_width : '2';
		$layer->alt        = isset( $settings->alt ) ? (string) $settings->alt : '';

		return $layer;
	}

	/**
	 * Turns a stamp from the 0.1 library (a photo cut out by a dodecahedron)
	 * into the settings of one photo layer.
	 *
	 * @param array  $stamp Sanitised stamp data (BBIS_Stamps::sanitize()).
	 * @param string $label Layer label.
	 * @return object Layer settings, as the layer form stores them.
	 */
	public static function layer_from_stamp( $stamp, $label ) {
		$layer = (object) self::defaults();

		$layer->label = (string) $label;
		$layer->fill  = 'photo';
		$layer->photo = (string) $stamp['attachment_id'];
		// Beaver Builder's photo field shows its preview from this companion
		// setting, which it writes itself when a photo is picked in the UI.
		$layer->photo_src = (string) wp_get_attachment_image_url( $stamp['attachment_id'], 'full' );
		$layer->shape     = 'solid';
		$layer->stamp     = self::json(
			array(
				'crop'    => $stamp['crop'],
				'shape'   => $stamp['shape'],
				'polygon' => $stamp['polygon'],
				'edges'   => $stamp['edges'],
			)
		);

		return $layer;
	}

	/**
	 * Cleans one layer's settings for storage in the stack library: only
	 * the layer form's own settings, as strings (typography as nested
	 * arrays of strings), and the editor's result re-encoded from its
	 * sanitised parts.
	 *
	 * @param mixed $raw Layer settings (object, array or JSON string).
	 * @return array|null
	 */
	public static function clean( $raw ) {
		if ( is_string( $raw ) ) {
			$raw = json_decode( $raw, true );
		}
		if ( is_object( $raw ) ) {
			$raw = json_decode( wp_json_encode( $raw ), true );
		}
		if ( ! is_array( $raw ) ) {
			return null;
		}
		$raw['layer_type'] = self::kind( (object) $raw );

		$out = array();
		foreach ( self::defaults() as $key => $default ) {
			$value = isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) ? (string) $raw[ $key ] : $default;
			if ( 'text' === $key ) {
				$value = sanitize_textarea_field( $value );
			} elseif ( 'stamp' !== $key ) {
				$value = sanitize_text_field( $value );
			}
			$out[ $key ] = $value;
		}

		$out['photo']     = $out['photo'] ? (string) absint( $out['photo'] ) : '';
		$out['photo_src'] = $out['photo'] ? (string) wp_get_attachment_image_url( (int) $out['photo'], 'full' ) : '';

		if ( '' !== $out['stamp'] ) {
			$parts = BBIS_Stamps::sanitize_parts( json_decode( $out['stamp'], true ) );
			$keep  = array( 'shape' => $parts['shape'] );
			if ( $parts['crop'] ) {
				$keep['crop'] = $parts['crop'];
			}
			if ( count( $parts['polygon'] ) >= 3 ) {
				$keep['polygon'] = $parts['polygon'];
				$keep['edges']   = $parts['edges'];
			}
			$out['stamp'] = self::json( $keep );
		}

		// Text colours and typography, including the responsive variants.
		foreach ( $raw as $key => $value ) {
			if ( ! preg_match( '/^(heading|text)_(color|typography)(_large|_medium|_responsive)?$/', $key ) ) {
				continue;
			}
			$out[ $key ] = is_array( $value ) ? self::clean_tree( $value, 3 ) : sanitize_text_field( (string) $value );
		}

		return $out;
	}

	/**
	 * Sanitises a nested array of strings (typography values).
	 *
	 * @param array $value Value.
	 * @param int   $depth Levels left.
	 * @return array
	 */
	private static function clean_tree( $value, $depth ) {
		$out = array();
		foreach ( $value as $key => $item ) {
			$key = sanitize_key( $key );
			if ( is_array( $item ) ) {
				if ( $depth > 1 ) {
					$out[ $key ] = self::clean_tree( $item, $depth - 1 );
				}
			} elseif ( is_scalar( $item ) ) {
				$out[ $key ] = sanitize_text_field( (string) $item );
			}
		}
		return $out;
	}

	/**
	 * JSON with the shortest round-trip floats (0.31663, not
	 * 0.31663000000000002): some PHP setups default to 17 significant digits.
	 *
	 * @param mixed $data Data.
	 * @return string
	 */
	private static function json( $data ) {
		$precision = ini_get( 'serialize_precision' );
		ini_set( 'serialize_precision', '-1' ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		$json = wp_json_encode( $data );
		ini_set( 'serialize_precision', $precision ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		return (string) $json;
	}

	/**
	 * Describes a layer in one sentence, for the library's summary and as an
	 * automatic label. Examples:
	 *   Heading "Hello world" in 25px bold Comic Sans MS
	 *   Colour #1daaff, shaped as a pentagon, 45% opacity
	 *   photo-25.jpg cut out as a 600x600 square, shaped as a dodecahedron
	 *
	 * @param array $layer Normalised layer.
	 * @return string
	 */
	public static function describe( $layer ) {
		$extra = array();
		if ( $layer['rotation'] ) {
			/* translators: %s: rotation in degrees, e.g. "-12" */
			$extra[] = sprintf( __( 'rotated %s°', 'bb-image-stamper' ), BBIS_Stamps::fmt( $layer['rotation'] ) );
		}
		if ( 100.0 !== (float) $layer['opacity'] ) {
			/* translators: %s: opacity percentage, e.g. "45" */
			$extra[] = sprintf( __( '%s%% opacity', 'bb-image-stamper' ), BBIS_Stamps::fmt( $layer['opacity'] ) );
		}

		if ( 'text' === $layer['type'] ) {
			$parts = array();
			if ( '' !== $layer['heading'] ) {
				$style = self::describe_type( $layer['raw'], 'heading' );
				$parts[] = '' !== $style
					/* translators: 1: heading text, 2: its style, e.g. "25px bold Comic Sans MS" */
					? sprintf( __( 'Heading "%1$s" in %2$s', 'bb-image-stamper' ), self::excerpt( $layer['heading'] ), $style )
					/* translators: %s: heading text */
					: sprintf( __( 'Heading "%s"', 'bb-image-stamper' ), self::excerpt( $layer['heading'] ) );
			}
			if ( '' !== $layer['text'] ) {
				$style = self::describe_type( $layer['raw'], 'text' );
				$parts[] = '' !== $style
					/* translators: 1: start of the paragraph, 2: its style, e.g. "16px Georgia" */
					? sprintf( __( 'paragraph "%1$s" in %2$s', 'bb-image-stamper' ), self::excerpt( $layer['text'] ), $style )
					/* translators: %s: start of the paragraph */
					: sprintf( __( 'paragraph "%s"', 'bb-image-stamper' ), self::excerpt( $layer['text'] ) );
			}
			$sentence = implode( ', ', $parts );
			return ucfirst( implode( ', ', array_merge( array( $sentence ), $extra ) ) );
		}

		if ( 'photo' === $layer['fill'] ) {
			$file = wp_basename( (string) get_attached_file( $layer['attachment_id'] ) );
			$meta = wp_get_attachment_metadata( $layer['attachment_id'] );
			$side = ! empty( $meta['width'] ) ? (int) round( $layer['crop']['w'] * $meta['width'] ) : 0;
			$fill = $side
				/* translators: 1: file name, 2: side of the square crop in pixels */
				? sprintf( __( '%1$s cut out as a %2$dx%2$d square', 'bb-image-stamper' ), $file, $side )
				: $file;
		} else {
			/* translators: %s: CSS colour, e.g. "#1daaff" or "#1daaff at 45%" */
			$fill = sprintf( __( 'Colour %s', 'bb-image-stamper' ), self::color_name( $layer['color'] ) );
		}

		if ( 'solid' === $layer['shape'] ) {
			$shape = __( 'shaped as a dodecahedron', 'bb-image-stamper' );
		} elseif ( 'polygon' === $layer['shape'] ) {
			/* translators: %s: polygon name, e.g. "pentagon" */
			$shape = sprintf( __( 'shaped as a %s', 'bb-image-stamper' ), self::polygon_name( $layer['sides'] ) );
		} else {
			$shape = __( 'as a full square', 'bb-image-stamper' );
		}

		return implode( ', ', array_merge( array( $fill, $shape ), $extra ) );
	}

	/**
	 * Name of a regular polygon.
	 *
	 * @param int $sides Number of sides.
	 * @return string
	 */
	public static function polygon_name( $sides ) {
		$names = array(
			3  => __( 'triangle', 'bb-image-stamper' ),
			4  => __( 'diamond', 'bb-image-stamper' ),
			5  => __( 'pentagon', 'bb-image-stamper' ),
			6  => __( 'hexagon', 'bb-image-stamper' ),
			7  => __( 'heptagon', 'bb-image-stamper' ),
			8  => __( 'octagon', 'bb-image-stamper' ),
			9  => __( 'nonagon', 'bb-image-stamper' ),
			10 => __( 'decagon', 'bb-image-stamper' ),
			11 => __( 'hendecagon', 'bb-image-stamper' ),
			12 => __( 'dodecagon', 'bb-image-stamper' ),
		);
		return isset( $names[ $sides ] ) ? $names[ $sides ] : (string) $sides;
	}

	/**
	 * Short style description of a text part, e.g. "25px bold Comic Sans MS".
	 * Only what was set: an untouched typography field gives "".
	 *
	 * @param object $raw  Raw layer settings.
	 * @param string $part 'heading' or 'text'.
	 * @return string
	 */
	private static function describe_type( $raw, $part ) {
		$typo = isset( $raw->{ $part . '_typography' } ) ? json_decode( wp_json_encode( $raw->{ $part . '_typography' } ), true ) : array();
		$out  = array();

		if ( ! empty( $typo['font_size']['length'] ) ) {
			$out[] = $typo['font_size']['length'] . ( isset( $typo['font_size']['unit'] ) ? $typo['font_size']['unit'] : 'px' );
		}
		$weight = isset( $typo['font_weight'] ) ? (string) $typo['font_weight'] : '';
		if ( in_array( $weight, array( '600', '700', '800', '900', 'bold' ), true ) ) {
			$out[] = __( 'bold', 'bb-image-stamper' );
		} elseif ( in_array( $weight, array( '100', '200', '300' ), true ) ) {
			$out[] = __( 'light', 'bb-image-stamper' );
		}
		if ( isset( $typo['font_style'] ) && 'italic' === $typo['font_style'] ) {
			$out[] = __( 'italic', 'bb-image-stamper' );
		}
		if ( ! empty( $typo['font_family'] ) && 'Default' !== $typo['font_family'] ) {
			$out[] = $typo['font_family'];
		}
		$color = self::css_color( isset( $raw->{ $part . '_color' } ) ? $raw->{ $part . '_color' } : '' );
		if ( '' !== $color ) {
			$out[] = self::color_name( $color );
		}

		return sanitize_text_field( implode( ' ', $out ) );
	}

	/**
	 * A colour as people write it: lowercase hex, or rgba() with its alpha
	 * as a percentage.
	 *
	 * @param string $color CSS colour from css_color().
	 * @return string
	 */
	private static function color_name( $color ) {
		if ( preg_match( '/^rgba\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)\s*,\s*([\d.]+)\s*\)$/i', $color, $m ) ) {
			$hex = sprintf( '#%02x%02x%02x', min( 255, (int) $m[1] ), min( 255, (int) $m[2] ), min( 255, (int) $m[3] ) );
			/* translators: 1: hex colour, 2: alpha percentage */
			return sprintf( __( '%1$s at %2$s%%', 'bb-image-stamper' ), $hex, BBIS_Stamps::fmt( (float) $m[4] * 100 ) );
		}
		return strtolower( $color );
	}

	/**
	 * First words of a text, for summaries.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function excerpt( $text ) {
		return wp_trim_words( preg_replace( '/\s+/', ' ', $text ), 8, '…' );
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
