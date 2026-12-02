<?php
/**
 * Per-instance CSS for the Stamped Image module.
 *
 * @var object $settings
 * @var string $id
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
