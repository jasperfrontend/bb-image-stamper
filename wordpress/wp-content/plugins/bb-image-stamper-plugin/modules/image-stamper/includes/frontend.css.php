<?php
/**
 * Per-instance CSS for the Stack module: layout, and each layer's size,
 * offset, rotation, opacity and text style.
 *
 * Layers are addressed by their position in the list (.bbis-layer-{index}).
 * No z-index anywhere: the order of the elements is the stacking order.
 *
 * @var BBIS_Image_Stamper_Module $module
 * @var object                    $settings
 * @var string                    $id
 *
 * @package BBImageStamper
 */

defined( 'ABSPATH' ) || exit;

FLBuilderCSS::responsive_rule(
	array(
		'settings'     => $settings,
		'setting_name' => 'align',
		'selector'     => ".fl-node-$id .bbis-stamp-module",
		'prop'         => 'text-align',
	)
);

FLBuilderCSS::responsive_rule(
	array(
		'settings'     => $settings,
		'setting_name' => 'max_width',
		'selector'     => ".fl-node-$id .bbis-stamp-wrap",
		'prop'         => 'max-width',
	)
);

foreach ( $module->get_layers() as $bbis_layer ) {
	$bbis_sel   = ".fl-node-$id .bbis-layer-" . $bbis_layer['index'];
	$bbis_parts = array();

	if ( $bbis_layer['x'] || $bbis_layer['y'] ) {
		// translate() percentages refer to the layer box, which is the square.
		$bbis_parts[] = sprintf( 'translate(%s%%, %s%%)', BBIS_Stamps::fmt( $bbis_layer['x'] ), BBIS_Stamps::fmt( $bbis_layer['y'] ) );
	}
	if ( $bbis_layer['rotation'] ) {
		$bbis_parts[] = sprintf( 'rotate(%sdeg)', BBIS_Stamps::fmt( $bbis_layer['rotation'] ) );
	}
	// Text is not scaled: for text, size is the width of the text block.
	if ( 'text' !== $bbis_layer['type'] && 100.0 !== (float) $bbis_layer['size'] ) {
		$bbis_parts[] = sprintf( 'scale(%s)', BBIS_Stamps::fmt( $bbis_layer['size'] / 100 ) );
	}

	$bbis_props = array();
	if ( $bbis_parts ) {
		$bbis_props['transform'] = implode( ' ', $bbis_parts );
	}
	if ( 100.0 !== (float) $bbis_layer['opacity'] ) {
		$bbis_props['opacity'] = BBIS_Stamps::fmt( $bbis_layer['opacity'] / 100 );
	}
	if ( $bbis_props ) {
		FLBuilderCSS::rule(
			array(
				'selector' => $bbis_sel,
				'props'    => $bbis_props,
			)
		);
	}

	if ( 'text' !== $bbis_layer['type'] ) {
		continue;
	}

	FLBuilderCSS::rule(
		array(
			'selector' => "$bbis_sel .bbis-text",
			'props'    => array( 'width' => BBIS_Stamps::fmt( $bbis_layer['size'] ) . '%' ),
		)
	);

	foreach ( array(
		'heading' => '.bbis-text-heading',
		'text'    => '.bbis-text-body',
	) as $bbis_key => $bbis_class ) {
		$bbis_color = BBIS_Layers::css_color( isset( $bbis_layer['raw']->{ $bbis_key . '_color' } ) ? $bbis_layer['raw']->{ $bbis_key . '_color' } : '' );
		if ( '' !== $bbis_color ) {
			FLBuilderCSS::rule(
				array(
					'selector' => "$bbis_sel $bbis_class",
					'props'    => array( 'color' => $bbis_color ),
				)
			);
		}
		FLBuilderCSS::typography_field_rule(
			array(
				'settings'     => $bbis_layer['raw'],
				'setting_name' => $bbis_key . '_typography',
				'selector'     => "$bbis_sel $bbis_class",
			)
		);
	}
}
