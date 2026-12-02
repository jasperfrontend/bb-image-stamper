<?php
/**
 * Stamped Image module.
 *
 * Slug is `image-stamper` (this file's name). The module passes its own
 * `url` and `dir` because the plugin may be symlinked/junctioned during
 * development, which breaks BB's ABSPATH-based URL guess.
 *
 * @package BBImageStamper
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stamped Image module.
 */
class BBIS_Image_Stamper_Module extends FLBuilderModule {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'name'            => __( 'Stamped Image', 'bb-image-stamper' ),
				'description'     => __( 'A photo cut out in the shape of a 3D dodecahedron.', 'bb-image-stamper' ),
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
	 * The stamp for this module instance, or null.
	 *
	 * @return array|null
	 */
	public function get_stamp() {
		return BBIS_Stamps::get( isset( $this->settings->stamp_id ) ? (int) $this->settings->stamp_id : 0 );
	}

	/**
	 * Edge colour as a CSS value.
	 *
	 * @return string
	 */
	public function edge_color() {
		$color = isset( $this->settings->edge_color ) ? $this->settings->edge_color : '';
		if ( '' === (string) $color ) {
			return '#ffffff';
		}
		return class_exists( 'FLBuilderColor' ) ? FLBuilderColor::hex_or_rgb( $color ) : '#' . ltrim( $color, '#' );
	}
}

FLBuilder::register_module(
	'BBIS_Image_Stamper_Module',
	array(
		'stamp'   => array(
			'title'    => _x( 'Stamp', 'noun: one saved stamp', 'bb-image-stamper' ),
			'sections' => array(
				'editor' => array(
					'title'  => '',
					'fields' => array(
						'stamp_id' => array(
							'type'    => 'bbis-stamp-editor',
							'label'   => '',
							'default' => '',
							'preview' => array( 'type' => 'refresh' ),
						),
					),
				),
			),
		),
		'display' => array(
			'title'    => __( 'Display', 'bb-image-stamper' ),
			'sections' => array(
				'edges'  => array(
					'title'  => __( 'Edge lines', 'bb-image-stamper' ),
					'fields' => array(
						'show_edges' => array(
							'type'    => 'select',
							'label'   => __( 'Show 3D edges', 'bb-image-stamper' ),
							'default' => 'no',
							'options' => array(
								'no'  => __( 'No', 'bb-image-stamper' ),
								'yes' => __( 'Yes', 'bb-image-stamper' ),
							),
							'toggle'  => array(
								'yes' => array( 'fields' => array( 'edge_color', 'edge_width' ) ),
							),
							'preview' => array( 'type' => 'refresh' ),
						),
						'edge_color' => array(
							'type'       => 'color',
							'label'      => __( 'Edge colour', 'bb-image-stamper' ),
							'default'    => 'ffffff',
							'show_reset' => true,
							'show_alpha' => true,
							'preview'    => array(
								'type'     => 'css',
								'selector' => '.bbis-stamp-edges',
								'property' => 'stroke',
							),
						),
						'edge_width' => array(
							'type'    => 'unit',
							'label'   => __( 'Edge width', 'bb-image-stamper' ),
							'default' => '2',
							'units'   => array( 'px' ),
							'slider'  => array(
								'min'  => 0.5,
								'max'  => 10,
								'step' => 0.5,
							),
							'preview' => array( 'type' => 'refresh' ),
						),
					),
				),
				'layout' => array(
					'title'  => __( 'Layout', 'bb-image-stamper' ),
					'fields' => array(
						'max_width' => array(
							'type'       => 'unit',
							'label'      => __( 'Max width', 'bb-image-stamper' ),
							'responsive' => true,
							'units'      => array( '%', 'px', 'em', 'vw' ),
							'slider'     => array(
								'px' => array(
									'min'  => 50,
									'max'  => 1200,
									'step' => 10,
								),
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
						'alt'       => array(
							'type'    => 'text',
							'label'   => __( 'Alt text', 'bb-image-stamper' ),
							'help'    => __( 'Leave empty to use the photo\'s alt text from the media library.', 'bb-image-stamper' ),
							'preview' => array( 'type' => 'refresh' ),
						),
					),
				),
			),
		),
	)
);
