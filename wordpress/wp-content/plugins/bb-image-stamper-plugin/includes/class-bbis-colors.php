<?php
/**
 * Beaver Builder's global colours in the layer form's colour fields.
 *
 * Picking a global colour does not change a field's value. Beaver Builder
 * stores a field connection beside it instead, in the layer's `connections`
 * setting, with the colour's ID. That way a colour can be renamed or changed
 * later. Beaver Builder normally replaces connected settings by their values
 * before a module renders, but the plugin does it itself, because:
 *
 *   - in a repeated form, Beaver Builder only looks for connections when the
 *     first item has them, so one on the second layer would be ignored;
 *   - library previews in wp-admin never go through Beaver Builder.
 *
 * A global colour becomes a CSS variable with the current colour as its
 * fallback, because wp-admin does not define the variables.
 *
 * @package BBImageStamper
 */

defined( 'ABSPATH' ) || exit;

/**
 * Connected colours.
 */
class BBIS_Colors {

	/** The layer form's colour fields. */
	const FIELDS = array(
		'bbis_fill_color',
		'bbis_light_shadow',
		'bbis_light_color',
		'bbis_edge_color',
		'bbis_heading_color',
		'bbis_text_color',
	);

	/**
	 * Names of the connected colours seen so far, for summaries.
	 *
	 * @var string[] CSS colour => name.
	 */
	private static $names = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		// Before Beaver Builder's own callback, which runs at 10.
		add_action( 'fl_builder_before_control', array( __CLASS__, 'repair' ), 5, 4 );
	}

	/**
	 * Lets Beaver Builder read a connection that it returned with extra
	 * backslashes after a save, see BBIS_Stamps::decode(). Without this the
	 * reopened layer form would show, and then save, no global colour.
	 *
	 * @param string $name     Field name.
	 * @param mixed  $value    Field value.
	 * @param array  $field    Field configuration.
	 * @param object $settings Layer settings.
	 */
	public static function repair( $name, $value, $field, $settings ) {
		if ( ! in_array( $name, self::FIELDS, true ) || ! is_object( $settings ) || empty( $settings->connections ) ) {
			return;
		}
		$settings->connections = (array) $settings->connections;
		$connection            = isset( $settings->connections[ $name ] ) ? $settings->connections[ $name ] : '';
		if ( is_string( $connection ) && null === json_decode( $connection ) ) {
			$settings->connections[ $name ] = str_replace( '\\', '', $connection );
		}
	}

	/**
	 * Replaces the connected colours of a layer by CSS colours.
	 *
	 * @param object $raw Layer settings. Not changed: Beaver Builder may still save this object.
	 * @return object
	 */
	public static function connect( $raw ) {
		$connections = self::clean( isset( $raw->connections ) ? $raw->connections : null );
		if ( ! $connections ) {
			return $raw;
		}
		$raw = clone $raw;
		foreach ( $connections as $field => $connection ) {
			$color = self::value( $connection );
			// A colour that no longer exists leaves the field's own value.
			if ( '' !== $color ) {
				$raw->$field = $color;
			}
		}
		return $raw;
	}

	/**
	 * The valid connections of a layer's colour fields.
	 *
	 * @param mixed $connections The layer's `connections` setting: field => connection, each an array, object or JSON string.
	 * @return array[] Field => connection.
	 */
	public static function clean( $connections ) {
		$connections = is_string( $connections ) ? json_decode( $connections, true ) : json_decode( (string) wp_json_encode( $connections ), true );
		$out         = array();
		foreach ( self::FIELDS as $field ) {
			if ( empty( $connections[ $field ] ) ) {
				continue;
			}
			$connection = $connections[ $field ];
			if ( is_string( $connection ) ) {
				$json       = $connection;
				$connection = json_decode( $json, true );
				if ( ! is_array( $connection ) ) {
					// Extra backslashes after a save, see BBIS_Stamps::decode().
					$connection = json_decode( str_replace( '\\', '', $json ), true );
				}
			}
			if ( ! is_array( $connection ) || empty( $connection['object'] ) || empty( $connection['property'] ) || ! is_string( $connection['object'] ) || ! is_string( $connection['property'] ) ) {
				continue;
			}
			$out[ $field ] = array(
				'property' => sanitize_text_field( $connection['property'] ),
				'object'   => sanitize_key( $connection['object'] ),
				'field'    => 'color',
				'settings' => isset( $connection['settings'] ) && is_array( $connection['settings'] ) ? map_deep( $connection['settings'], 'sanitize_text_field' ) : null,
			);
		}
		return $out;
	}

	/**
	 * Name of a connected colour, e.g. "Brand red".
	 *
	 * @param string $color CSS colour that connect() put in a setting.
	 * @return string Empty for any other colour.
	 */
	public static function name( $color ) {
		return isset( self::$names[ $color ] ) ? self::$names[ $color ] : '';
	}

	/**
	 * The CSS colour a connection stands for.
	 *
	 * @param array $connection Connection from clean().
	 * @return string Empty when it does not exist or is not a colour.
	 */
	private static function value( $connection ) {
		if ( 'site' === $connection['object'] ) {
			foreach ( array(
				'global_color_' => 'global_color',
				'theme_color_'  => 'theme_color',
			) as $prefix => $method ) {
				if ( 0 === strpos( $connection['property'], $prefix ) ) {
					return self::$method( substr( $connection['property'], strlen( $prefix ) ) );
				}
			}
		}

		// Anything else that gives a colour, such as a custom field.
		if ( ! class_exists( 'FLPageData' ) ) {
			return '';
		}
		$value = FLPageData::get_value( $connection['object'], $connection['property'], $connection['settings'] ? (object) $connection['settings'] : null );
		return is_scalar( $value ) ? BBIS_Layers::css_color( $value ) : '';
	}

	/**
	 * One of Beaver Builder's global colours.
	 *
	 * @param string $uid The colour's ID.
	 * @return string
	 */
	private static function global_color( $uid ) {
		if ( ! class_exists( 'FLBuilderGlobalStyles' ) || ! method_exists( 'FLBuilderGlobalStyles', 'label_to_key' ) ) {
			return '';
		}
		$styles = FLBuilderGlobalStyles::get_settings( false );
		$prefix = ! empty( $styles->prefix ) ? FLBuilderGlobalStyles::label_to_key( $styles->prefix ) : 'fl-global';
		foreach ( ! empty( $styles->colors ) ? (array) $styles->colors : array() as $color ) {
			$color = (object) $color;
			if ( isset( $color->uid ) && (string) $color->uid === $uid && ! empty( $color->label ) && ! empty( $color->color ) ) {
				return self::variable( $prefix . '-' . FLBuilderGlobalStyles::label_to_key( $color->label ), $color->color, $color->label );
			}
		}
		return '';
	}

	/**
	 * A colour from the theme's or WordPress's palette, which Beaver Builder
	 * lists together with its global colours.
	 *
	 * @param string $slug The colour's slug.
	 * @return string
	 */
	private static function theme_color( $slug ) {
		if ( ! class_exists( 'FLBuilderGlobalStyles' ) || ! method_exists( 'FLBuilderGlobalStyles', 'get_theme_json_js_config' ) ) {
			return '';
		}
		$config = FLBuilderGlobalStyles::get_theme_json_js_config();
		foreach ( ! empty( $config['color']['palette'] ) ? $config['color']['palette'] : array() as $colors ) {
			foreach ( (array) $colors as $color ) {
				if ( isset( $color['slug'], $color['color'] ) && (string) $color['slug'] === $slug ) {
					return self::variable( 'wp--preset--color--' . _wp_to_kebab_case( $slug ), $color['color'], isset( $color['name'] ) ? $color['name'] : $slug );
				}
			}
		}
		return '';
	}

	/**
	 * A CSS variable with its current colour as the fallback.
	 *
	 * @param string $variable Name without the leading dashes.
	 * @param mixed  $color    Current colour.
	 * @param string $name     Name for people.
	 * @return string
	 */
	private static function variable( $variable, $color, $name ) {
		$color = is_scalar( $color ) ? BBIS_Layers::css_color( $color ) : '';
		$css   = BBIS_Layers::css_color( 'var(--' . $variable . ( '' !== $color ? ', ' . $color : '' ) . ')' );
		// A name without any usable character gives a variable CSS cannot use.
		if ( '' === $css ) {
			$css = $color;
		}
		self::$names[ $css ] = sanitize_text_field( $name );
		return $css;
	}
}
