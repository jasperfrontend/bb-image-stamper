<?php
/**
 * Stack module: a square of freely stacked layers (colours and photos cut
 * into shapes, and text).
 *
 * Slug is `bbis-stack` (this folder's and file's name). Beaver Builder's
 * module guide asks for a prefixed folder and file name, so the module
 * cannot clash with a core or third-party module.
 *
 * The module passes its own `url` and `dir` because the plugin may be
 * symlinked/junctioned during development, which breaks BB's ABSPATH-based
 * URL guess.
 *
 * Every setting, tab and section name starts with BBIS_Layers::PREFIX.
 *
 * @package BBImageStamper
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stack module.
 */
class BBIS_Stack_Module extends FLBuilderModule {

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
				'dir'             => BBIS_DIR . 'modules/bbis-stack/',
				'url'             => BBIS_URL . 'modules/bbis-stack/',
				'partial_refresh' => true,
				'editor_export'   => false,
				// No fl-module-content wrapper: includes/frontend.php prints the
				// module's root element itself, with render_attributes().
				'include_wrapper' => false,
			)
		);
	}

	/**
	 * Beaver Builder's photo field previews its image from `bbis_photo_src`,
	 * and only collects attachment data for a module's top-level photo
	 * fields, not for photos inside the layer list. A layer saved without
	 * it would show the bare attachment ID as a broken image, so it is
	 * filled in here.
	 *
	 * @param object $settings Settings with defaults merged.
	 * @param object $helper   Beaver Builder's module settings helper.
	 * @return object
	 */
	public function filter_settings( $settings, $helper ) {
		if ( isset( $settings->bbis_layers ) && is_array( $settings->bbis_layers ) ) {
			foreach ( $settings->bbis_layers as $layer ) {
				if ( is_object( $layer ) && ! empty( $layer->bbis_photo ) && is_numeric( $layer->bbis_photo ) && empty( $layer->bbis_photo_src ) ) {
					$src = wp_get_attachment_image_url( (int) $layer->bbis_photo, 'full' );
					if ( $src ) {
						$layer->bbis_photo_src = $src;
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

	/**
	 * HTML attributes for the link around the square, or an empty array
	 * when it gets no link: none is set, or the builder is open, where a
	 * click on the module has to select it instead of leaving the page.
	 *
	 * Beaver Builder 2.11 has FLBuilderModuleUtils::get_link_attributes()
	 * for this, but the module also runs on 2.9 and 2.10, so this is the
	 * same logic written out: rel="noopener" for a new window, nofollow and
	 * download from their checkboxes.
	 *
	 * @return array Attribute name => value. A value of true is a boolean attribute.
	 */
	public function get_link_attributes() {
		$link = isset( $this->settings->bbis_link ) ? trim( (string) $this->settings->bbis_link ) : '';
		if ( '' === $link || FLBuilderModel::is_builder_active() ) {
			return array();
		}

		$href = esc_url( do_shortcode( $link ) );
		if ( '' === $href ) {
			return array();
		}

		$attributes = array( 'href' => $href );
		$rel        = array();
		if ( isset( $this->settings->bbis_link_target ) && '_blank' === $this->settings->bbis_link_target ) {
			$attributes['target'] = '_blank';
			$rel[]                = 'noopener';
		}
		if ( isset( $this->settings->bbis_link_nofollow ) && 'yes' === $this->settings->bbis_link_nofollow ) {
			$rel[] = 'nofollow';
		}
		if ( $rel ) {
			$attributes['rel'] = implode( ' ', $rel );
		}
		if ( isset( $this->settings->bbis_link_download ) && 'yes' === $this->settings->bbis_link_download ) {
			$attributes['download'] = true;
		}
		return $attributes;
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
	'BBIS_Stack_Module',
	array(
		'bbis_tab_layers'  => array(
			'title'    => __( 'Layers', 'bb-image-stamper' ),
			'sections' => array(
				'bbis_section_layers'  => array(
					'title'       => '',
					'description' => __( 'The first layer is at the back, the last one in front. Drag layers to restack them.', 'bb-image-stamper' ),
					'fields'      => array(
						'bbis_layers' => array(
							'type'         => 'form',
							'label'        => __( 'Layer', 'bb-image-stamper' ),
							'form'         => 'bbis_layer',
							'preview_text' => array( 'bbis_label', 'bbis_heading' ),
							'multiple'     => true,
							'default'      => array( (object) BBIS_Layers::defaults() ),
						),
					),
				),
				'bbis_section_library' => array(
					'title'     => __( 'Library', 'bb-image-stamper' ),
					'collapsed' => true,
					'fields'    => array(
						'bbis_library' => array(
							'type'  => 'bbis-stack-library',
							'label' => '',
						),
					),
				),
			),
		),
		'bbis_tab_display' => array(
			'title'    => __( 'Display', 'bb-image-stamper' ),
			'sections' => array(
				'bbis_section_layout' => array(
					'title'  => __( 'Layout', 'bb-image-stamper' ),
					'fields' => array(
						'bbis_max_width' => array(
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
						'bbis_align'     => array(
							'type'       => 'align',
							'label'      => __( 'Alignment', 'bb-image-stamper' ),
							'default'    => 'center',
							'responsive' => true,
							'preview'    => array(
								'type'     => 'css',
								// {node} is the module's root element itself.
								'selector' => '{node}.bbis-stamp-module',
								'property' => 'text-align',
							),
						),
					),
				),
				'bbis_section_link'   => array(
					'title'     => __( 'Link', 'bb-image-stamper' ),
					'collapsed' => true,
					'fields'    => array(
						// Beaver Builder's own link field, the one its Button module
						// uses. It saves the checkboxes beside it as bbis_link_target,
						// bbis_link_nofollow and bbis_link_download.
						'bbis_link' => array(
							'type'          => 'link',
							'label'         => __( 'Link', 'bb-image-stamper' ),
							'placeholder'   => 'https://www.example.com',
							'help'          => __( 'Makes the whole square clickable. Leave empty for no link.', 'bb-image-stamper' ),
							'show_target'   => true,
							'show_nofollow' => true,
							'show_download' => true,
							'connections'   => array( 'url' ),
							'preview'       => array( 'type' => 'none' ),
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
			'bbis_tab_layer'      => array(
				'title'    => __( 'Layer', 'bb-image-stamper' ),
				'sections' => array(
					'bbis_section_kind'  => array(
						'title'  => '',
						'fields' => array(
							'bbis_layer_type' => array(
								'type'    => 'select',
								'label'   => __( 'Type', 'bb-image-stamper' ),
								'default' => 'stamp',
								'options' => array(
									'stamp' => __( 'Shape', 'bb-image-stamper' ),
									'text'  => __( 'Text', 'bb-image-stamper' ),
								),
								'toggle'  => array(
									'stamp' => array( 'sections' => array( 'bbis_section_fill', 'bbis_section_shape' ) ),
									'text'  => array(
										'sections' => array( 'bbis_section_text' ),
										'tabs'     => array( 'bbis_tab_text_style' ),
									),
								),
							),
							'bbis_label'      => array(
								'type'        => 'text',
								'label'       => __( 'Label', 'bb-image-stamper' ),
								'placeholder' => __( 'For example: back pentagon, coral', 'bb-image-stamper' ),
								'help'        => __( 'Only shown in the layer list.', 'bb-image-stamper' ),
							),
						),
					),
					'bbis_section_fill'  => array(
						'title'  => __( 'Fill', 'bb-image-stamper' ),
						'fields' => array(
							'bbis_fill'       => array(
								'type'    => 'select',
								'label'   => __( 'Fill', 'bb-image-stamper' ),
								'default' => 'color',
								'options' => array(
									'color' => __( 'Colour', 'bb-image-stamper' ),
									'photo' => __( 'Photo', 'bb-image-stamper' ),
								),
								'toggle'  => array(
									'color' => array( 'fields' => array( 'bbis_fill_color' ) ),
									'photo' => array( 'fields' => array( 'bbis_photo', 'bbis_alt' ) ),
								),
							),
							'bbis_fill_color' => array(
								'type'        => 'color',
								'label'       => __( 'Colour', 'bb-image-stamper' ),
								'default'     => 'a8c5c0',
								'show_reset'  => true,
								'show_alpha'  => true,
								'connections' => array( 'color' ),
							),
							'bbis_photo'      => array(
								'type'        => 'photo',
								'label'       => __( 'Photo', 'bb-image-stamper' ),
								'show_remove' => true,
							),
							'bbis_alt'        => array(
								'type'  => 'text',
								'label' => __( 'Alt text', 'bb-image-stamper' ),
								'help'  => __( 'Leave empty to use the photo\'s alt text from the media library.', 'bb-image-stamper' ),
							),
						),
					),
					'bbis_section_shape' => array(
						'title'  => __( 'Shape', 'bb-image-stamper' ),
						'fields' => array(
							'bbis_shape'        => array(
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
									'polygon' => array( 'fields' => array( 'bbis_sides' ) ),
								),
							),
							'bbis_sides'        => array(
								'type'    => 'unit',
								'label'   => __( 'Number of sides', 'bb-image-stamper' ),
								'default' => '5',
								'slider'  => bbis_slider( BBIS_Layers::MIN_SIDES, BBIS_Layers::MAX_SIDES ),
							),
							'bbis_stamp'        => array(
								'type'    => 'bbis-stamp-editor',
								'label'   => '',
								'default' => '',
							),
							// Shown by js/settings.js, like the edge fields.
							'bbis_light'        => array(
								'type'    => 'select',
								'label'   => __( 'Light', 'bb-image-stamper' ),
								'default' => 'no',
								'options' => array(
									'no'  => __( 'No', 'bb-image-stamper' ),
									'yes' => __( 'Yes', 'bb-image-stamper' ),
								),
								'help'    => __( 'For transparency, use Opacity on the Position tab.', 'bb-image-stamper' ),
							),
							'bbis_light_shadow' => array(
								'type'        => 'color',
								'label'       => __( 'Shadow colour', 'bb-image-stamper' ),
								'show_reset'  => true,
								'help'        => __( 'Leave empty for a darker version of the fill colour.', 'bb-image-stamper' ),
								'connections' => array( 'color' ),
							),
							'bbis_light_color'  => array(
								'type'        => 'color',
								'label'       => __( 'Light colour', 'bb-image-stamper' ),
								'show_reset'  => true,
								'help'        => __( 'Leave empty for a lighter version of the fill colour.', 'bb-image-stamper' ),
								'connections' => array( 'color' ),
							),
							'bbis_light_angle'  => array(
								'type'    => 'unit',
								'label'   => __( 'Light direction', 'bb-image-stamper' ),
								'default' => '135',
								'units'   => array( 'deg' ),
								'slider'  => bbis_slider( 0, 360 ),
								'help'    => __( '135 is top left, 90 is top, 0 is right.', 'bb-image-stamper' ),
							),
							'bbis_show_edges'   => array(
								'type'    => 'select',
								'label'   => __( 'Show 3D edges', 'bb-image-stamper' ),
								'default' => 'no',
								'options' => array(
									'no'  => __( 'No', 'bb-image-stamper' ),
									'yes' => __( 'Yes', 'bb-image-stamper' ),
								),
							),
							'bbis_edge_color'   => array(
								'type'        => 'color',
								'label'       => __( 'Edge colour', 'bb-image-stamper' ),
								'default'     => 'ffffff',
								'show_reset'  => true,
								'show_alpha'  => true,
								'connections' => array( 'color' ),
							),
							'bbis_edge_width'   => array(
								'type'    => 'unit',
								'label'   => __( 'Edge width', 'bb-image-stamper' ),
								'default' => '2',
								'units'   => array( 'px' ),
								'slider'  => bbis_slider( 0.5, 10, 0.5 ),
							),
						),
					),
					'bbis_section_text'  => array(
						'title'  => __( 'Text', 'bb-image-stamper' ),
						'fields' => array(
							'bbis_heading'     => array(
								'type'  => 'text',
								'label' => __( 'Heading', 'bb-image-stamper' ),
								'help'  => __( 'Leave empty for no heading. It takes no space then.', 'bb-image-stamper' ),
							),
							'bbis_heading_tag' => array(
								'type'    => 'select',
								'label'   => __( 'Heading tag', 'bb-image-stamper' ),
								'default' => 'h2',
								'options' => array_combine( BBIS_Layers::HEADING_TAGS, BBIS_Layers::HEADING_TAGS ),
							),
							'bbis_text'        => array(
								'type'  => 'textarea',
								'label' => __( 'Paragraph', 'bb-image-stamper' ),
								'rows'  => 4,
								'help'  => __( 'Leave empty for no paragraph. It takes no space then.', 'bb-image-stamper' ),
							),
						),
					),
				),
			),
			'bbis_tab_position'   => array(
				'title'    => __( 'Position', 'bb-image-stamper' ),
				'sections' => array(
					'bbis_section_transform' => array(
						'title'       => '',
						'description' => __( 'Offsets and size are percentages of the square. For text, size is the width of the text block.', 'bb-image-stamper' ),
						'fields'      => array(
							'bbis_size'     => array(
								'type'    => 'unit',
								'label'   => __( 'Size', 'bb-image-stamper' ),
								'default' => '100',
								'units'   => array( '%' ),
								'slider'  => bbis_slider( 5, 200 ),
							),
							'bbis_offset_x' => array(
								'type'    => 'unit',
								'label'   => __( 'Horizontal offset', 'bb-image-stamper' ),
								'default' => '0',
								'units'   => array( '%' ),
								'slider'  => bbis_slider( -100, 100 ),
							),
							'bbis_offset_y' => array(
								'type'    => 'unit',
								'label'   => __( 'Vertical offset', 'bb-image-stamper' ),
								'default' => '0',
								'units'   => array( '%' ),
								'slider'  => bbis_slider( -100, 100 ),
							),
							'bbis_rotation' => array(
								'type'    => 'unit',
								'label'   => __( 'Rotation', 'bb-image-stamper' ),
								'default' => '0',
								'units'   => array( 'deg' ),
								'slider'  => bbis_slider( -180, 180 ),
							),
							'bbis_opacity'  => array(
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
			'bbis_tab_text_style' => array(
				'title'    => __( 'Text style', 'bb-image-stamper' ),
				'sections' => array(
					'bbis_section_heading_style' => array(
						'title'  => __( 'Heading', 'bb-image-stamper' ),
						'fields' => array(
							'bbis_heading_color'      => array(
								'type'        => 'color',
								'label'       => __( 'Colour', 'bb-image-stamper' ),
								'show_reset'  => true,
								'show_alpha'  => true,
								'connections' => array( 'color' ),
							),
							'bbis_heading_typography' => array(
								'type'       => 'typography',
								'label'      => __( 'Typography', 'bb-image-stamper' ),
								'responsive' => true,
							),
						),
					),
					'bbis_section_text_style'    => array(
						'title'  => __( 'Paragraph', 'bb-image-stamper' ),
						'fields' => array(
							'bbis_text_color'      => array(
								'type'        => 'color',
								'label'       => __( 'Colour', 'bb-image-stamper' ),
								'show_reset'  => true,
								'show_alpha'  => true,
								'connections' => array( 'color' ),
							),
							'bbis_text_typography' => array(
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
