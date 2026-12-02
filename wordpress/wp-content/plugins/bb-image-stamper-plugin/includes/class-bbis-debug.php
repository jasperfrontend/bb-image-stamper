<?php
/**
 * Debug logging, off by default. Turn it on from a theme's functions.php:
 *
 *     add_filter( 'bbis_debug', '__return_true' );
 *
 * or with `define( 'BBIS_DEBUG', true );` in wp-config.php.
 *
 * When on:
 *   - PHP logs every Beaver Builder ajax request (action, node, time, peak
 *     memory, fatal errors, and which modules the returned HTML contains),
 *     every render of a Stack module, and the plugin's own ajax calls, to the
 *     PHP error log (wp-content/debug.log when WP_DEBUG_LOG is on). Lines
 *     start with "[bbis <request id>]".
 *   - Builder pages load assets/js/bbis-debug.js, which logs Beaver Builder's
 *     requests, hooks and layout rendering to the browser console, and
 *     watches the layout for modules that disappear or appear twice.
 *   - Responses carry an X-BBIS-Debug header with the request id, which the
 *     console shows, so console lines and log lines can be matched.
 *
 * @package BBImageStamper
 */

defined( 'ABSPATH' ) || exit;

/**
 * Debug switch and logger.
 */
class BBIS_Debug {

	/** Request id, shared by every log line of one request. */
	private static $id = '';

	/** What this request is, for the closing line. */
	private static $label = '';

	/** Start time of the logged request. */
	private static $start = 0.0;

	/** Response output, collected by the output buffer. */
	private static $output = '';

	/** Whether shutdown logging is set up for this request. */
	private static $tracking = false;

	/** Render start times per module node. */
	private static $renders = array();

	/**
	 * Hooks. The switch is read on `init`, after the theme's functions.php
	 * has had the chance to add the filter.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'setup' ), 99 );
	}

	/**
	 * Whether debug logging is on.
	 *
	 * @return bool
	 */
	public static function enabled() {
		$on = defined( 'BBIS_DEBUG' ) && BBIS_DEBUG;
		return (bool) apply_filters( 'bbis_debug', $on );
	}

	/**
	 * Attaches the loggers when debugging is on.
	 */
	public static function setup() {
		if ( ! self::enabled() ) {
			return;
		}

		self::$id = substr( md5( uniqid( '', true ) ), 0, 6 );

		add_action( 'fl_ajax_before_call_action', array( __CLASS__, 'bb_ajax_start' ) );
		add_action( 'fl_builder_before_render_module', array( __CLASS__, 'module_start' ) );
		add_action( 'fl_builder_after_render_module', array( __CLASS__, 'module_end' ) );

		// The plugin's own admin-ajax endpoints.
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only, for logging.
		if ( wp_doing_ajax() && 0 === strpos( $action, 'bbis_' ) ) {
			self::track( 'admin-ajax ' . $action, array( 'id' => isset( $_POST['bbis_id'] ) ? absint( $_POST['bbis_id'] ) : null ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- read only, for logging.
		}
	}

	/**
	 * Writes one line to the PHP error log.
	 *
	 * @param string $message Message.
	 * @param mixed  $context Extra data, JSON-encoded.
	 */
	public static function log( $message, $context = null ) {
		if ( ! self::enabled() ) {
			return;
		}
		$line = '[bbis ' . ( self::$id ? self::$id : '------' ) . '] ' . $message;
		if ( null !== $context ) {
			$line .= ' ' . wp_json_encode( $context, JSON_UNESCAPED_SLASHES );
		}
		error_log( $line ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}

	/**
	 * A Beaver Builder ajax request starts.
	 *
	 * @param string $action Beaver Builder action.
	 */
	public static function bb_ajax_start( $action ) {
		$post = class_exists( 'FLBuilderModel' ) ? FLBuilderModel::get_post_data() : array();

		$context = array(
			'post_id'         => isset( $post['post_id'] ) ? $post['post_id'] : null,
			'node_id'         => isset( $post['node_id'] ) ? $post['node_id'] : null,
			'node_preview_id' => isset( $post['node_preview_id'] ) ? $post['node_preview_id'] : null,
			'has_preview'     => isset( $post['node_preview'] ),
			'keys'            => array_keys( $post ),
		);
		if ( isset( $post['node_preview']['bbis_layers'] ) ) {
			$layers                    = $post['node_preview']['bbis_layers'];
			$context['preview_layers'] = is_array( $layers ) ? count( $layers ) : gettype( $layers );
		}
		self::track( 'BB ajax ' . $action, $context );
	}

	/**
	 * Starts logging one request: an opening line now, a closing line with
	 * time, memory and a summary of the response at the end.
	 *
	 * @param string $label   What the request is.
	 * @param array  $context Extra data for the opening line.
	 */
	private static function track( $label, $context ) {
		if ( self::$tracking ) {
			return;
		}
		self::$tracking = true;
		self::$label    = $label;
		self::$start    = microtime( true );

		self::log( '> ' . $label, $context );

		if ( ! headers_sent() ) {
			header( 'X-BBIS-Debug: ' . self::$id );
		}
		ob_start( array( __CLASS__, 'capture' ) );
		register_shutdown_function( array( __CLASS__, 'shutdown' ) );
	}

	/**
	 * Output buffer callback: keeps a copy of the response and summarises it
	 * when the request ends. Returns the output unchanged.
	 *
	 * @param string $buffer Output.
	 * @param int    $phase  PHP_OUTPUT_HANDLER_* flags.
	 * @return string
	 */
	public static function capture( $buffer, $phase ) {
		self::$output .= $buffer;
		if ( $phase & PHP_OUTPUT_HANDLER_FINAL ) {
			self::log( '< ' . self::$label . ' response', self::describe_response( self::$output ) );
		}
		return $buffer;
	}

	/**
	 * Closing line: time, memory, and any fatal error.
	 */
	public static function shutdown() {
		$error = error_get_last();
		if ( $error && in_array( $error['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR ), true ) ) {
			self::log( '!! FATAL during ' . self::$label, $error );
		}
		self::log(
			'= ' . self::$label . ' done',
			array(
				'ms'           => (int) round( ( microtime( true ) - self::$start ) * 1000 ),
				'peak_mem'     => size_format( memory_get_peak_usage( true ) ),
				'memory_limit' => ini_get( 'memory_limit' ),
				'status'       => http_response_code(),
			)
		);
	}

	/**
	 * What a response contains: its size and, for layout renders, which
	 * modules its HTML holds and whether its JS finishes the render.
	 *
	 * @param string $output Response body.
	 * @return array
	 */
	private static function describe_response( $output ) {
		$out  = array( 'bytes' => strlen( $output ) );
		$data = json_decode( $output, true );
		if ( ! is_array( $data ) ) {
			$out['json'] = false;
			$out['head'] = substr( wp_strip_all_tags( $output ), 0, 200 );
			return $out;
		}

		foreach ( array( 'partial', 'nodeId', 'nodeType', 'oldNodeId', 'success' ) as $key ) {
			if ( isset( $data[ $key ] ) ) {
				$out[ $key ] = $data[ $key ];
			}
		}
		if ( isset( $data['html'] ) && is_string( $data['html'] ) ) {
			preg_match_all( '/class="fl-module [^"]*?fl-module-([a-z0-9-]+)[^"]*?fl-node-([a-z0-9]+)/', $data['html'], $m );
			$out['html_bytes']   = strlen( $data['html'] );
			$out['html_modules'] = array();
			foreach ( $m[2] as $i => $node ) {
				$out['html_modules'][] = $m[1][ $i ] . ':' . $node;
			}
		}
		if ( isset( $data['js'] ) && is_string( $data['js'] ) ) {
			$out['js_bytes']            = strlen( $data['js'] );
			$out['js_completes_render'] = false !== strpos( $data['js'], '_renderLayoutComplete' );
		}
		if ( isset( $data['mem_usage'] ) ) {
			$out['bb_mem'] = $data['mem_usage'];
		}
		return $out;
	}

	/**
	 * A module starts rendering.
	 *
	 * @param FLBuilderModule $module Module.
	 */
	public static function module_start( $module ) {
		if ( ! isset( $module->slug ) || 'image-stamper' !== $module->slug ) {
			return;
		}
		$raw = isset( $module->settings->bbis_layers ) ? $module->settings->bbis_layers : null;

		self::$renders[ $module->node ] = microtime( true );
		self::log(
			'render Stack ' . $module->node,
			array(
				'raw_layers'    => is_array( $raw ) ? count( $raw ) : gettype( $raw ),
				'usable_layers' => count( $module->get_layers() ),
				'legacy_stamp'  => isset( $module->settings->stamp_id ) ? $module->settings->stamp_id : null,
				'mem'           => size_format( memory_get_usage( true ) ),
			)
		);
	}

	/**
	 * A module finished rendering.
	 *
	 * @param FLBuilderModule $module Module.
	 */
	public static function module_end( $module ) {
		if ( ! isset( $module->slug ) || 'image-stamper' !== $module->slug || ! isset( self::$renders[ $module->node ] ) ) {
			return;
		}
		self::log( 'rendered Stack ' . $module->node . ' in ' . (int) round( ( microtime( true ) - self::$renders[ $module->node ] ) * 1000 ) . 'ms' );
	}
}
