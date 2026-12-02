<?php
/**
 * Stack module: a square of freely stacked layers (colours and photos cut
 * into shapes, and text).
 *
 * Slug is `image-stamper` (this file's name) and must stay that way:
 * layouts reference modules by slug, and the module was called Stamped Image
 * before layers existed. The module passes its own `url` and `dir` because
 * the plugin may be symlinked/junctioned during development, which breaks
 * BB's ABSPATH-based URL guess.
 *
 * @package BBImageStamper
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stack module.
 */
class BBIS_Image_Stamper_Module extends FLBuilderModule {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'name'            => __( 'Stack', 'bb-image-stamper' ),
				'description'     => __( 'Stacked layers in a square: colours and photos cut into shapes, and text.', 'bb-image-stamper' ),
				// Deliberately Beaver Builder's own string and text domain, so the
				// module joins BB's existing "Media" group in every language.
				'category'        => __( 'Media', 'fl-builder' ), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
				'dir'             => BBIS_DIR . 'modules/image-stamper/',
				'url'             => BBIS_URL . 'modules/image-stamper/',
				'partial_refresh' => true,
				'editor_export'   => false,
			)
		);
	}

	/**
	 * Modules saved before layers existed have a stamp and edge settings
	 * instead of a layer list. They get one photo layer built from those,
	 * before defaults are merged in (an absent `layers` would otherwise get
	 * the default layer).
	 *
	 * @param object $settings Raw settings.
	 * @param object $defaults Module defaults.
	 * @return object
	 */
	public function filter_raw_settings_defaults( $settings, $defaults ) {
		if ( ! isset( $settings->layers ) && ! empty( $settings->stamp_id ) ) {
			$layer = BBIS_Layers::legacy_layer( $settings );
			if ( $layer ) {
				$settings->layers = array( $layer );
			}
			BBIS_Debug::log( 'migrated 0.1 stamp ' . $settings->stamp_id . ' to layers', array( 'ok' => (bool) $layer ) );
		}
		return $settings;
	}

	/**
	 * Beaver Builder's photo field previews its image from `photo_src`, and
	 * only collects attachment data for a module's top-level photo fields,
	 * not for photos inside the layer list. A layer saved without
	 * `photo_src` would show the bare attachment ID as a broken image, so
	 * it is filled in here. Layers saved by 0.2.0 to 0.2.2 also get their
	 * kind moved from `type` to `layer_type` (BBIS_Layers::upgrade()).
	 *
	 * @param object $settings Settings with defaults merged.
	 * @param object $helper   Beaver Builder's module settings helper.
	 * @return object
	 */
	public function filter_settings( $settings, $helper ) {
		if ( isset( $settings->layers ) && is_array( $settings->layers ) ) {
			foreach ( $settings->layers as $layer ) {
				BBIS_Layers::upgrade( $layer );

				if ( is_object( $layer ) && ! empty( $layer->photo ) && is_numeric( $layer->photo ) && empty( $layer->photo_src ) ) {
					$src = wp_get_attachment_image_url( (int) $layer->photo, 'full' );
					if ( $src ) {
						$layer->photo_src = $src;
					}
				}
			}
		}
		return $settings;
	}

	/**
	 * The layers of this module, normalised, back to front.
	 *
	 * @return array[]
	 */
	public function get_layers() {
		return BBIS_Layers::from_settings( $this->settings );
	}
}

/**
 * Percentage slider settings for the layer form.
 *
 * @param int $min  Minimum.
 * @param int $max  Maximum.
 * @param int $step Step.
 * @return array
 */
function bbis_slider( $min, $max, $step = 1 ) {
	return array(
		'min'  => $min,
		'max'  => $max,
		'step' => $step,
	);
}

FLBuilder::register_module(
	'BBIS_Image_Stamper_Module',
	array(
		'layers'  => array(
			'title'    => __( 'Layers', 'bb-image-stamper' ),
			'sections' => array(
				'layers' => array(
					'title'       => '',
					'description' => __( 'The first layer is at the back, the last one in front. Drag layers to restack them.', 'bb-image-stamper' ),
					'fields'      => array(
						'layers' => array(
							'type'         => 'form',
							'label'        => __( 'Layer', 'bb-image-stamper' ),
							'form'         => 'bbis_layer',
							'preview_text' => array( 'label', 'heading' ),
							'multiple'     => true,
							'default'      => array( (object) BBIS_Layers::defaults() ),
						),
					),
				),
				'library' => array(
					'title'     => __( 'Library', 'bb-image-stamper' ),
					'collapsed' => true,
					'fields'    => array(
						'library' => array(
							'type'  => 'bbis-stack-library',
							'label' => '',
						),
					),
				),
			),
		),
		'display' => array(
			'title'    => __( 'Display', 'bb-image-stamper' ),
			'sections' => array(
				'layout' => array(
					'title'  => __( 'Layout', 'bb-image-stamper' ),
					'fields' => array(
						'max_width' => array(
							'type'       => 'unit',
							'label'      => __( 'Max width', 'bb-image-stamper' ),
							'responsive' => true,
							'units'      => array( '%', 'px', 'em', 'vw' ),
							'slider'     => array(
								'px' => bbis_slider( 50, 1200, 10 ),
							),
							'preview'    => array(
								'type'     => 'css',
								'selector' => '.bbis-stamp-wrap',
								'property' => 'max-width',
							),
						),
						'align'     => array(
							'type'       => 'align',
							'label'      => __( 'Alignment', 'bb-image-stamper' ),
							'default'    => 'center',
							'responsive' => true,
							'preview'    => array(
								'type'     => 'css',
								'selector' => '.bbis-stamp-module',
								'property' => 'text-align',
							),
						),
					),
				),
			),
		),
	)
);

FLBuilder::register_settings_form(
	'bbis_layer',
	array(
		'title' => __( 'Layer', 'bb-image-stamper' ),
		'tabs'  => array(
			'layer'    => array(
				'title'    => __( 'Layer', 'bb-image-stamper' ),
				'sections' => array(
					'kind'  => array(
						'title'  => '',
						'fields' => array(
							// Not `type`, see BBIS_Layers::defaults().
							'layer_type' => array(
								'type'    => 'select',
								'label'   => __( 'Type', 'bb-image-stamper' ),
								'default' => 'stamp',
								'options' => array(
									'stamp' => __( 'Shape', 'bb-image-stamper' ),
									'text'  => __( 'Text', 'bb-image-stamper' ),
								),
								'toggle'  => array(
									'stamp' => array( 'sections' => array( 'fill', 'shape' ) ),
									'text'  => array(
										'sections' => array( 'text' ),
										'tabs'     => array( 'text_style' ),
									),
								),
							),
							'label' => array(
								'type'        => 'text',
								'label'       => __( 'Label', 'bb-image-stamper' ),
								'placeholder' => __( 'For example: back pentagon, coral', 'bb-image-stamper' ),
								'help'        => __( 'Only shown in the layer list.', 'bb-image-stamper' ),
							),
						),
					),
					'fill'  => array(
						'title'  => __( 'Fill', 'bb-image-stamper' ),
						'fields' => array(
							'fill'       => array(
								'type'    => 'select',
								'label'   => __( 'Fill', 'bb-image-stamper' ),
								'default' => 'color',
								'options' => array(
									'color' => __( 'Colour', 'bb-image-stamper' ),
									'photo' => __( 'Photo', 'bb-image-stamper' ),
								),
								'toggle'  => array(
									'color' => array( 'fields' => array( 'fill_color' ) ),
									'photo' => array( 'fields' => array( 'photo', 'alt' ) ),
								),
							),
							'fill_color' => array(
								'type'       => 'color',
								'label'      => __( 'Colour', 'bb-image-stamper' ),
								'default'    => 'a8c5c0',
								'show_reset' => true,
								'show_alpha' => true,
							),
							'photo'      => array(
								'type'        => 'photo',
								'label'       => __( 'Photo', 'bb-image-stamper' ),
								'show_remove' => true,
							),
							'alt'        => array(
								'type'  => 'text',
								'label' => __( 'Alt text', 'bb-image-stamper' ),
								'help'  => __( 'Leave empty to use the photo\'s alt text from the media library.', 'bb-image-stamper' ),
							),
						),
					),
					'shape' => array(
						'title'  => __( 'Shape', 'bb-image-stamper' ),
						'fields' => array(
							'shape'      => array(
								'type'    => 'select',
								'label'   => __( 'Shape', 'bb-image-stamper' ),
								'default' => 'polygon',
								'options' => array(
									'polygon' => __( 'Flat polygon', 'bb-image-stamper' ),
									'solid'   => __( 'Dodecahedron (3D)', 'bb-image-stamper' ),
									'none'    => __( 'None (full square)', 'bb-image-stamper' ),
								),
								// The edge fields are shown by js/settings.js: Beaver
								// Builder's toggles do not cascade, so a select toggle
								// here would show them on text layers too.
								'toggle'  => array(
									'polygon' => array( 'fields' => array( 'sides' ) ),
								),
							),
							'sides'      => array(
								'type'    => 'unit',
								'label'   => __( 'Number of sides', 'bb-image-stamper' ),
								'default' => '5',
								'slider'  => bbis_slider( BBIS_Layers::MIN_SIDES, BBIS_Layers::MAX_SIDES ),
							),
							'stamp'      => array(
								'type'    => 'bbis-stamp-editor',
								'label'   => '',
								'default' => '',
							),
							'show_edges' => array(
								'type'    => 'select',
								'label'   => __( 'Show 3D edges', 'bb-image-stamper' ),
								'default' => 'no',
								'options' => array(
									'no'  => __( 'No', 'bb-image-stamper' ),
									'yes' => __( 'Yes', 'bb-image-stamper' ),
								),
							),
							'edge_color' => array(
								'type'       => 'color',
								'label'      => __( 'Edge colour', 'bb-image-stamper' ),
								'default'    => 'ffffff',
								'show_reset' => true,
								'show_alpha' => true,
							),
							'edge_width' => array(
								'type'    => 'unit',
								'label'   => __( 'Edge width', 'bb-image-stamper' ),
								'default' => '2',
								'units'   => array( 'px' ),
								'slider'  => bbis_slider( 0.5, 10, 0.5 ),
							),
						),
					),
					'text'  => array(
						'title'  => __( 'Text', 'bb-image-stamper' ),
						'fields' => array(
							'heading'     => array(
								'type'  => 'text',
								'label' => __( 'Heading', 'bb-image-stamper' ),
								'help'  => __( 'Leave empty for no heading. It takes no space then.', 'bb-image-stamper' ),
							),
							'heading_tag' => array(
								'type'    => 'select',
								'label'   => __( 'Heading tag', 'bb-image-stamper' ),
								'default' => 'h2',
								'options' => array_combine( BBIS_Layers::HEADING_TAGS, BBIS_Layers::HEADING_TAGS ),
							),
							'text'        => array(
								'type'  => 'textarea',
								'label' => __( 'Paragraph', 'bb-image-stamper' ),
								'rows'  => 4,
								'help'  => __( 'Leave empty for no paragraph. It takes no space then.', 'bb-image-stamper' ),
							),
						),
					),
				),
			),
			'position'   => array(
				'title'    => __( 'Position', 'bb-image-stamper' ),
				'sections' => array(
					'transform' => array(
						'title'       => '',
						'description' => __( 'Offsets and size are percentages of the square. For text, size is the width of the text block.', 'bb-image-stamper' ),
						'fields'      => array(
							'size'     => array(
								'type'    => 'unit',
								'label'   => __( 'Size', 'bb-image-stamper' ),
								'default' => '100',
								'units'   => array( '%' ),
								'slider'  => bbis_slider( 5, 200 ),
							),
							'offset_x' => array(
								'type'    => 'unit',
								'label'   => __( 'Horizontal offset', 'bb-image-stamper' ),
								'default' => '0',
								'units'   => array( '%' ),
								'slider'  => bbis_slider( -100, 100 ),
							),
							'offset_y' => array(
								'type'    => 'unit',
								'label'   => __( 'Vertical offset', 'bb-image-stamper' ),
								'default' => '0',
								'units'   => array( '%' ),
								'slider'  => bbis_slider( -100, 100 ),
							),
							'rotation' => array(
								'type'    => 'unit',
								'label'   => __( 'Rotation', 'bb-image-stamper' ),
								'default' => '0',
								'units'   => array( 'deg' ),
								'slider'  => bbis_slider( -180, 180 ),
							),
							'opacity'  => array(
								'type'    => 'unit',
								'label'   => __( 'Opacity', 'bb-image-stamper' ),
								'default' => '100',
								'units'   => array( '%' ),
								'slider'  => bbis_slider( 0, 100 ),
							),
						),
					),
				),
			),
			'text_style' => array(
				'title'    => __( 'Text style', 'bb-image-stamper' ),
				'sections' => array(
					'heading_style' => array(
						'title'  => __( 'Heading', 'bb-image-stamper' ),
						'fields' => array(
							'heading_color'      => array(
								'type'       => 'color',
								'label'      => __( 'Colour', 'bb-image-stamper' ),
								'show_reset' => true,
								'show_alpha' => true,
							),
							'heading_typography' => array(
								'type'       => 'typography',
								'label'      => __( 'Typography', 'bb-image-stamper' ),
								'responsive' => true,
							),
						),
					),
					'text_style'    => array(
						'title'  => __( 'Paragraph', 'bb-image-stamper' ),
						'fields' => array(
							'text_color'      => array(
								'type'       => 'color',
								'label'      => __( 'Colour', 'bb-image-stamper' ),
								'show_reset' => true,
								'show_alpha' => true,
							),
							'text_typography' => array(
								'type'       => 'typography',
								'label'      => __( 'Typography', 'bb-image-stamper' ),
								'responsive' => true,
							),
						),
					),
				),
			),
		),
	)
);
