<?php
/**
 * Updates from GitHub releases.
 *
 * The plugin header sets `Update URI` to the GitHub repository, so WordPress
 * (5.8+) never offers a wordpress.org plugin with the same slug, and asks us
 * through the `update_plugins_github.com` filter instead.
 *
 * Each release (built by .github/workflows/release.yml) carries two assets:
 *   - bb-image-stamper-plugin.zip   the installable plugin
 *   - bb-image-stamper.json         manifest with version, package URL, notes
 *
 * The manifest is read from GitHub's stable "latest release" download URL,
 * which is a plain redirect to the asset, not an API call, so it is not
 * subject to the GitHub API rate limit. The repository must stay public.
 *
 * @package BBImageStamper
 */

defined( 'ABSPATH' ) || exit;

/**
 * GitHub release updater.
 */
class BBIS_Updater {

	const CACHE_KEY   = 'bbis_update_manifest';
	const CACHE_TTL   = 6 * HOUR_IN_SECONDS;
	const FAILURE_TTL = 30 * MINUTE_IN_SECONDS;
	const MANIFEST    = 'bb-image-stamper.json';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'update_plugins_github.com', array( __CLASS__, 'check' ), 10, 3 );
		add_filter( 'plugins_api', array( __CLASS__, 'details' ), 20, 3 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'flush' ), 10, 0 );
		add_action( 'load-update-core.php', array( __CLASS__, 'maybe_flush_on_force_check' ) );
	}

	/**
	 * Basename of this plugin, e.g. bb-image-stamper-plugin/bb-image-stamper.php.
	 *
	 * @return string
	 */
	public static function basename() {
		return plugin_basename( BBIS_FILE );
	}

	/**
	 * Slug WordPress uses for this plugin (its folder name).
	 *
	 * @return string
	 */
	public static function slug() {
		return dirname( self::basename() );
	}

	/**
	 * Answers WordPress' update check for this plugin.
	 *
	 * @param array|false $update      Update data from earlier filters.
	 * @param array       $plugin_data Plugin header data.
	 * @param string      $plugin_file Plugin basename.
	 * @return array|false
	 */
	public static function check( $update, $plugin_data, $plugin_file ) {
		if ( self::basename() !== $plugin_file ) {
			return $update;
		}

		$manifest = self::manifest();
		if ( ! $manifest ) {
			return $update;
		}

		// WordPress compares `version` with the installed version itself.
		return array(
			'id'           => $plugin_data['UpdateURI'],
			'slug'         => self::slug(),
			'plugin'       => $plugin_file,
			'version'      => $manifest['version'],
			'url'          => 'https://github.com/' . BBIS_GITHUB_REPO,
			'package'      => $manifest['package'],
			'requires'     => $manifest['requires'],
			'requires_php' => $manifest['requires_php'],
			'tested'       => $manifest['tested'],
		);
	}

	/**
	 * Fills the "View details" dialog for this plugin.
	 *
	 * @param false|object|array $result Result from earlier filters.
	 * @param string             $action API action.
	 * @param object             $args   Request arguments.
	 * @return false|object|array
	 */
	public static function details( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || ! isset( $args->slug ) || self::slug() !== $args->slug ) {
			return $result;
		}

		$manifest = self::manifest();
		if ( ! $manifest ) {
			return $result;
		}

		$data = get_plugin_data( BBIS_FILE, false, true );

		return (object) array(
			'name'          => $data['Name'],
			'slug'          => self::slug(),
			'version'       => $manifest['version'],
			'author'        => '',
			'homepage'      => 'https://github.com/' . BBIS_GITHUB_REPO,
			'requires'      => $manifest['requires'],
			'requires_php'  => $manifest['requires_php'],
			'tested'        => $manifest['tested'],
			'last_updated'  => $manifest['released'],
			'download_link' => $manifest['package'],
			'sections'      => array(
				'description' => wpautop( esc_html( $data['Description'] ) ),
				'changelog'   => self::markdown_to_html( $manifest['notes'] ),
			),
		);
	}

	/**
	 * The latest release manifest, cached. Returns null when unavailable.
	 *
	 * @return array|null
	 */
	public static function manifest() {
		$cached = get_site_transient( self::CACHE_KEY );
		if ( is_array( $cached ) ) {
			return ! empty( $cached['version'] ) ? $cached : null;
		}

		$url      = 'https://github.com/' . BBIS_GITHUB_REPO . '/releases/latest/download/' . self::MANIFEST;
		$response = wp_remote_get(
			$url,
			array(
				'timeout' => 10,
				'headers' => array( 'Accept' => 'application/json' ),
			)
		);

		$manifest = null;
		if ( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ) {
			$manifest = self::sanitize_manifest( json_decode( wp_remote_retrieve_body( $response ), true ) );
		}

		// Cache failures briefly too, so an outage or a repo without releases
		// does not cost a request on every admin page load.
		set_site_transient( self::CACHE_KEY, $manifest ? $manifest : array(), $manifest ? self::CACHE_TTL : self::FAILURE_TTL );
		return $manifest;
	}

	/**
	 * Validates a decoded manifest. The package must be a release asset of
	 * this repository, so a tampered manifest cannot point elsewhere.
	 *
	 * @param mixed $raw Decoded JSON.
	 * @return array|null
	 */
	public static function sanitize_manifest( $raw ) {
		if ( ! is_array( $raw ) || empty( $raw['version'] ) || empty( $raw['package'] ) ) {
			return null;
		}

		$version = (string) $raw['version'];
		if ( ! preg_match( '/^\d+\.\d+\.\d+(?:[-+][0-9A-Za-z.-]+)?$/', $version ) ) {
			return null;
		}

		$package = (string) $raw['package'];
		$prefix  = 'https://github.com/' . BBIS_GITHUB_REPO . '/releases/download/';
		if ( 0 !== strpos( $package, $prefix ) ) {
			return null;
		}

		return array(
			'version'      => $version,
			'package'      => esc_url_raw( $package ),
			'requires'     => isset( $raw['requires'] ) ? sanitize_text_field( $raw['requires'] ) : '',
			'requires_php' => isset( $raw['requires_php'] ) ? sanitize_text_field( $raw['requires_php'] ) : '',
			'tested'       => isset( $raw['tested'] ) ? sanitize_text_field( $raw['tested'] ) : '',
			'released'     => isset( $raw['released'] ) ? sanitize_text_field( $raw['released'] ) : '',
			'notes'        => isset( $raw['notes'] ) ? (string) $raw['notes'] : '',
		);
	}

	/**
	 * Very small Markdown subset for release notes: headings, bullets, links,
	 * inline code and bold. Everything else is escaped text.
	 *
	 * @param string $md Markdown.
	 * @return string HTML.
	 */
	public static function markdown_to_html( $md ) {
		$html    = '';
		$in_list = false;

		foreach ( preg_split( '/\R/', (string) $md ) as $line ) {
			$line = rtrim( $line );

			if ( preg_match( '/^\s*[-*]\s+(.*)$/', $line, $m ) ) {
				if ( ! $in_list ) {
					$html   .= '<ul>';
					$in_list = true;
				}
				$html .= '<li>' . self::inline( $m[1] ) . '</li>';
				continue;
			}

			if ( $in_list ) {
				$html   .= '</ul>';
				$in_list = false;
			}

			if ( preg_match( '/^#{1,6}\s+(.*)$/', $line, $m ) ) {
				$html .= '<h4>' . self::inline( $m[1] ) . '</h4>';
			} elseif ( '' !== trim( $line ) ) {
				$html .= '<p>' . self::inline( $line ) . '</p>';
			}
		}

		if ( $in_list ) {
			$html .= '</ul>';
		}

		return '' !== $html ? $html : '<p>' . esc_html__( 'See the release notes on GitHub.', 'bb-image-stamper' ) . '</p>';
	}

	/**
	 * Inline Markdown on one escaped line.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function inline( $text ) {
		$text = esc_html( $text );
		$text = preg_replace( '/`([^`]+)`/', '<code>$1</code>', $text );
		$text = preg_replace( '/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $text );
		$text = preg_replace_callback(
			'/\[([^\]]+)\]\((https?:\/\/[^)\s]+)\)/',
			static function ( $m ) {
				return '<a href="' . esc_url( html_entity_decode( $m[2] ) ) . '">' . $m[1] . '</a>';
			},
			$text
		);
		// Bare GitHub links that release notes generate.
		return preg_replace( '/(?<![">])(https:\/\/github\.com\/[^\s<]+)/', '<a href="$1">$1</a>', $text );
	}

	/**
	 * Drops the cached manifest.
	 */
	public static function flush() {
		delete_site_transient( self::CACHE_KEY );
	}

	/**
	 * "Check again" on Dashboard > Updates should really check again.
	 */
	public static function maybe_flush_on_force_check() {
		if ( isset( $_GET['force-check'] ) && current_user_can( 'update_plugins' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only cache flush; WordPress verifies the force-check itself.
			self::flush();
		}
	}
}
