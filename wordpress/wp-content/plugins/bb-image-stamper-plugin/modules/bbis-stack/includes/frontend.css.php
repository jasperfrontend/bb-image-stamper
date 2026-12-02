<?php
/**
 * Per-instance CSS for the Stack module: layout, and each layer's size,
 * offset, rotation, opacity and text style.
 *
 * Layers are addressed by their position in the list (.bbis-layer-{index}).
 * No z-index anywhere: the order of the elements is the stacking order.
 *
 * @var BBIS_Stack_Module $module
 * @var object                    $settings
 * @var string                    $id
 *
 * @package BBImageStamper
 */

defined( 'ABSPATH' ) || exit;

FLBuilderCSS::responsive_rule(
	array(
		'settings'     => $settings,
		'setting_name' => 'bbis_align',
		// The module's root element carries both classes.
		'selector'     => ".fl-node-$id.bbis-stamp-module",
		'prop'         => 'text-align',
	)
);

FLBuilderCSS::responsive_rule(
	array(
		'settings'     => $settings,
		'setting_name' => 'bbis_max_width',
		'selector'     => ".fl-node-$id .bbis-stamp-wrap",
		'prop'         => 'max-width',
	)
);

foreach ( $module->get_layers() as $bbis_layer ) {
	$bbis_sel   = ".fl-node-$id .bbis-layer-" . $bbis_layer['index'];
	$bbis_props = BBIS_Layers::props( $bbis_layer );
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
		$bbis_color = BBIS_Layers::css_color( isset( $bbis_layer['raw']->{ BBIS_Layers::PREFIX . $bbis_key . '_color' } ) ? $bbis_layer['raw']->{ BBIS_Layers::PREFIX . $bbis_key . '_color' } : '' );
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
				'setting_name' => BBIS_Layers::PREFIX . $bbis_key . '_typography',
				'selector'     => "$bbis_sel $bbis_class",
			)
		);
	}
}
