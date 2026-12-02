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

	/**
	 * Prefix of every setting name this plugin stores (module settings,
	 * layer settings, library data). Beaver Builder's own forms use names
	 * like `text`, `size` and `photo`, and its preview merges an open layer
	 * form into the module's settings, so nothing of ours goes unprefixed.
	 * Settings saved before 0.2.4 had no prefix: see prefix_legacy().
	 */
	const PREFIX = 'bbis_';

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
			'bbis_layer_type'  => 'stamp',
			'bbis_label'       => '',
			'bbis_fill'        => 'color',
			'bbis_fill_color'  => 'a8c5c0',
			'bbis_photo'       => '',
			'bbis_alt'         => '',
			'bbis_shape'       => 'polygon',
			'bbis_sides'       => '5',
			'bbis_stamp'       => '',
			'bbis_show_edges'  => 'no',
			'bbis_edge_color'  => 'ffffff',
			'bbis_edge_width'  => '2',
			'bbis_heading'     => '',
			'bbis_heading_tag' => 'h2',
			'bbis_text'        => '',
			'bbis_size'        => '100',
			'bbis_offset_x'    => '0',
			'bbis_offset_y'    => '0',
			'bbis_rotation'    => '0',
			'bbis_opacity'     => '100',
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
		$list = isset( $settings->bbis_layers ) ? $settings->bbis_layers : array();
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
		$raw = self::upgrade( clone $raw );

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
			'type'     => 'text' === $get( 'bbis_layer_type' ) ? 'text' : 'stamp',
			'label'    => sanitize_text_field( (string) $get( 'bbis_label' ) ),
			'size'     => self::number( $get( 'bbis_size' ), 1, 400, 100 ),
			'x'        => self::number( $get( 'bbis_offset_x' ), -200, 200, 0 ),
			'y'        => self::number( $get( 'bbis_offset_y' ), -200, 200, 0 ),
			'rotation' => self::number( $get( 'bbis_rotation' ), -360, 360, 0 ),
			'opacity'  => self::number( $get( 'bbis_opacity' ), 0, 100, 100 ),
		);

		if ( 'text' === $layer['type'] ) {
			$tag                  = strtolower( (string) $get( 'bbis_heading_tag' ) );
			$layer['heading']     = trim( (string) $get( 'bbis_heading' ) );
			$layer['heading_tag'] = in_array( $tag, self::HEADING_TAGS, true ) ? $tag : 'h2';
			$layer['text']        = trim( (string) $get( 'bbis_text' ) );
			if ( '' === $layer['heading'] && '' === $layer['text'] ) {
				return null;
			}
			return $layer;
		}

		$layer['fill']  = 'photo' === $get( 'bbis_fill' ) ? 'photo' : 'color';
		$layer['shape'] = in_array( $get( 'bbis_shape' ), array( 'polygon', 'solid', 'none' ), true ) ? $get( 'bbis_shape' ) : 'polygon';
		$layer['sides'] = (int) self::number( $get( 'bbis_sides' ), self::MIN_SIDES, self::MAX_SIDES, 5 );
		$layer['alt']   = sanitize_text_field( (string) $get( 'bbis_alt' ) );

		$data = $get( 'bbis_stamp' );
		if ( is_string( $data ) && '' !== $data ) {
			$data = json_decode( $data, true );
		}
		$data = BBIS_Stamps::sanitize_parts( is_object( $data ) ? json_decode( wp_json_encode( $data ), true ) : $data );

		if ( 'photo' === $layer['fill'] ) {
			$attachment_id = absint( $get( 'bbis_photo' ) );
			if ( ! $attachment_id && ! empty( $data['attachment_id'] ) ) {
				$attachment_id = $data['attachment_id'];
			}
			if ( ! $attachment_id || ! wp_attachment_is_image( $attachment_id ) ) {
				return null;
			}
			$layer['attachment_id'] = $attachment_id;
			$layer['crop']          = $data['crop'] ? $data['crop'] : self::cover_crop( $attachment_id );
		} else {
			$layer['color'] = self::css_color( $get( 'bbis_fill_color' ) );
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
			$layer['show_edges'] = 'yes' === $get( 'bbis_show_edges' );
			$layer['edge_color'] = self::css_color( $get( 'bbis_edge_color' ) );
			$layer['edge_width'] = self::number( $get( 'bbis_edge_width' ), 0, 50, 2 );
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
	 * Renames settings saved before 0.2.4, which had no prefix, in place.
	 * A property is renamed when its name is one of $names, or one of them
	 * followed by "_" (responsive and unit variants, `photo_src`). When the
	 * prefixed property already exists, it wins. $aliases maps old names
	 * that also changed apart from getting the prefix.
	 *
	 * @param object   $settings Settings, changed in place.
	 * @param string[] $names    Current names without the prefix (legacy_names()).
	 * @param array    $aliases  Old name => current name without the prefix.
	 * @return object The same settings.
	 */
	public static function prefix_legacy( $settings, $names, $aliases = array() ) {
		if ( ! is_object( $settings ) ) {
			return $settings;
		}
		foreach ( get_object_vars( $settings ) as $key => $value ) {
			$name = isset( $aliases[ $key ] ) ? $aliases[ $key ] : (string) $key;
			if ( 0 === strpos( $name, self::PREFIX ) || ! self::matches( $name, $names ) ) {
				continue;
			}
			$new = self::PREFIX . $name;
			if ( ! property_exists( $settings, $new ) ) {
				$settings->$new = $value;
			}
			unset( $settings->$key );
		}
		return $settings;
	}

	/**
	 * The prefixed names in a list without their prefix, which are the
	 * names those settings had before 0.2.4. Other names are left out.
	 *
	 * @param string[] $keys Setting names.
	 * @return string[]
	 */
	public static function legacy_names( $keys ) {
		$names = array();
		foreach ( $keys as $key ) {
			if ( 0 === strpos( (string) $key, self::PREFIX ) ) {
				$names[] = substr( $key, strlen( self::PREFIX ) );
			}
		}
		return $names;
	}

	/**
	 * Brings one layer's settings up to date, in place: prefixes the names
	 * from before 0.2.4, including the layer's kind, which 0.2.0 to 0.2.2
	 * stored as `type` and 0.2.3 as `layer_type`.
	 *
	 * @param object $layer Layer settings.
	 * @return object The same settings.
	 */
	public static function upgrade( $layer ) {
		return self::prefix_legacy( $layer, self::legacy_names( array_keys( self::defaults() ) ), array( 'type' => 'layer_type' ) );
	}

	/**
	 * Whether a name is one of $names, or one of them followed by "_".
	 *
	 * @param string   $name  Name.
	 * @param string[] $names Names.
	 * @return bool
	 */
	private static function matches( $name, $names ) {
		foreach ( $names as $base ) {
			if ( $name === $base || 0 === strpos( $name, $base . '_' ) ) {
				return true;
			}
		}
		return false;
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

		// 0.1's own module settings, only read here to build the layer.
		$layer->bbis_show_edges = isset( $settings->show_edges ) && 'yes' === $settings->show_edges ? 'yes' : 'no';
		$layer->bbis_edge_color = isset( $settings->edge_color ) && '' !== $settings->edge_color ? $settings->edge_color : 'ffffff';
		$layer->bbis_edge_width = isset( $settings->edge_width ) && '' !== $settings->edge_width ? (string) $settings->edge_width : '2';
		$layer->bbis_alt        = isset( $settings->alt ) ? (string) $settings->alt : '';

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

		$layer->bbis_label = (string) $label;
		$layer->bbis_fill  = 'photo';
		$layer->bbis_photo = (string) $stamp['attachment_id'];
		// Beaver Builder's photo field shows its preview from this companion
		// setting, which it writes itself when a photo is picked in the UI.
		$layer->bbis_photo_src = (string) wp_get_attachment_image_url( $stamp['attachment_id'], 'full' );
		$layer->bbis_shape     = 'solid';
		$layer->bbis_stamp     = self::json(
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
			$raw = json_decode( $raw );
		}
		if ( is_array( $raw ) ) {
			$raw = (object) $raw;
		}
		if ( ! is_object( $raw ) ) {
			return null;
		}
		$raw = json_decode( wp_json_encode( self::upgrade( clone $raw ) ), true );

		$out = array();
		foreach ( self::defaults() as $key => $default ) {
			$value = isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) ? (string) $raw[ $key ] : $default;
			if ( 'bbis_text' === $key ) {
				$value = sanitize_textarea_field( $value );
			} elseif ( 'bbis_stamp' !== $key ) {
				$value = sanitize_text_field( $value );
			}
			$out[ $key ] = $value;
		}

		$out['bbis_photo']     = $out['bbis_photo'] ? (string) absint( $out['bbis_photo'] ) : '';
		$out['bbis_photo_src'] = $out['bbis_photo'] ? (string) wp_get_attachment_image_url( (int) $out['bbis_photo'], 'full' ) : '';

		if ( '' !== $out['bbis_stamp'] ) {
			$parts = BBIS_Stamps::sanitize_parts( json_decode( $out['bbis_stamp'], true ) );
			$keep  = array( 'shape' => $parts['shape'] );
			if ( $parts['crop'] ) {
				$keep['crop'] = $parts['crop'];
			}
			if ( count( $parts['polygon'] ) >= 3 ) {
				$keep['polygon'] = $parts['polygon'];
				$keep['edges']   = $parts['edges'];
			}
			$out['bbis_stamp'] = self::json( $keep );
		}

		// Text colours and typography, including the responsive variants.
		foreach ( $raw as $key => $value ) {
			if ( ! preg_match( '/^bbis_(heading|text)_(color|typography)(_large|_medium|_responsive)?$/', $key ) ) {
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
		$typo = isset( $raw->{ self::PREFIX . $part . '_typography' } ) ? json_decode( wp_json_encode( $raw->{ self::PREFIX . $part . '_typography' } ), true ) : array();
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
		$color = self::css_color( isset( $raw->{ self::PREFIX . $part . '_color' } ) ? $raw->{ self::PREFIX . $part . '_color' } : '' );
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
