<?php
/**
 * GitHub update checker for Ecowitt Weather.
 *
 * @package EcowittWeather
	 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WordPress dashboard updates from GitHub releases or repository `main`.
	 */
class Ecowitt_Weather_Updater {

	/**
	 * Plugin slug / installed folder.
	 */
	const SLUG = 'ecowitt-weather';

	/**
	 * Main plugin file name.
	 */
	const PLUGIN_FILE_NAME = 'ecowitt-weather.php';

	/**
	 * Public GitHub repository, `owner/name`.
	 */
	const GITHUB_REPO = 'MM0ZIF-WX/ecowitt-weather';

	/**
	 * GitHub branch checked when no newer GitHub Release exists.
	 */
	const GITHUB_BRANCH = 'main';

	/**
	 * Update metadata cache key.
	 */
	const CACHE_KEY = 'ecowitt_weather_github_update';

	/**
	 * Cache lifetime in seconds.
	 */
	const CACHE_TTL = 43200; // 12 hours.

	/**
	 * Failed/short-lived result cache lifetime.
	 */
	const EMPTY_CACHE_TTL = 900; // 15 minutes.

	/**
	 * Optional separate setting for forcing auto-updates.
	 */
	const AUTO_UPDATE_OPTION = 'ecowitt_weather_auto_update';

	/**
	 * Register WordPress hooks.
	 */
	public static function init() {
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'inject_update' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'plugins_api' ), 10, 3 );
		add_filter( 'auto_update_plugin', array( __CLASS__, 'auto_update' ), 10, 2 );
		add_filter( 'upgrader_source_selection', array( __CLASS__, 'source_selection' ), 10, 4 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'clear_cache' ), 10, 0 );
	}

	/**
	 * Add Ecowitt Weather to WordPress’ plugin update response.
	 *
	 * @param object $transient Update transient.
	 * @return object
	 */
	public static function inject_update( $transient ) {
		if ( ! is_object( $transient ) ) {
			return $transient;
		}
		if ( ! isset( $transient->checked ) || ! is_array( $transient->checked ) ) {
			$transient->checked = array();
		}

		$plugin_basename = self::plugin_basename();
		$installed       = self::current_version();
		$transient->checked[ $plugin_basename ] = $installed;

		$force_refresh = isset( $_GET['force-check'] ) && '1' === (string) $_GET['force-check']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only WordPress update-check trigger.
		$metadata      = self::remote_metadata( $force_refresh );

		if ( empty( $metadata['version'] ) ) {
			return $transient;
		}

		$version = (string) $metadata['version'];
		if ( ! isset( $transient->response ) || ! is_array( $transient->response ) ) {
			$transient->response = array();
		}
		if ( ! isset( $transient->no_update ) || ! is_array( $transient->no_update ) ) {
			$transient->no_update = array();
		}

		if ( version_compare( $version, $installed, '>' ) ) {
			$transient->response[ $plugin_basename ] = self::update_object( $metadata );
			unset( $transient->no_update[ $plugin_basename ] );
		} else {
			$transient->no_update[ $plugin_basename ] = self::update_object( $metadata );
			unset( $transient->response[ $plugin_basename ] );
		}

		return $transient;
	}

	/**
	 * WordPress “View details” / update API.
	 *
	 * @param mixed  $result Existing result.
	 * @param string $action API action.
	 * @param object $args   Request args.
	 * @return mixed
	 */
	public static function plugins_api( $result, $action, $args ) {
		if ( 'plugin_information' !== $action ) {
			return $result;
		}

		$slug = '';
		if ( is_object( $args ) && isset( $args->slug ) ) {
			$slug = (string) $args->slug;
		} elseif ( is_array( $args ) && isset( $args->slug ) ) {
			$slug = (string) $args->slug;
		} elseif ( is_array( $args ) && isset( $args['slug'] ) ) {
			$slug = (string) $args['slug'];
		}

		if ( self::SLUG !== $slug ) {
			return $result;
		}

		$metadata = self::remote_metadata( false );
		if ( empty( $metadata['version'] ) ) {
			return $result;
		}

		$update = self::update_object( $metadata );
		$update->sections = array(
			'description'  => isset( $metadata['description'] ) ? (string) $metadata['description'] : 'Ecowitt Weather.',
			'installation' => 'Back up, install, activate, and configure Ecowitt Weather. Existing settings are retained.',
			'changelog'    => 'See the GitHub repository and readme changelog.',
		);
		$update->description = isset( $metadata['description'] ) ? (string) $metadata['description'] : '';
		$update->version    = (string) $metadata['version'];

		return $update;
	}

	/**
	 * Optional auto-update integration; WordPress core per-plugin toggles also work.
	 *
	 * @param bool  $update Whether WordPress would auto-update.
	 * @param mixed $item   Update item.
	 * @return bool
	 */
	public static function auto_update( $update, $item ) {
		if ( ! self::is_ecowitt_update( $item ) ) {
			return $update;
		}

		$override = null;
		if ( function_exists( 'apply_filters' ) ) {
			$override = apply_filters( 'ecowitt_weather_auto_update', null, $item, $update );
		}

		if ( null !== $override ) {
			return (bool) $override;
		}

		if ( defined( 'ECOWITT_WEATHER_AUTO_UPDATE' ) && ECOWITT_WEATHER_AUTO_UPDATE ) {
			return true;
		}

		if ( function_exists( 'get_option' ) && get_option( self::AUTO_UPDATE_OPTION, false ) ) {
			return true;
		}

		// Preserve WordPress core’s per-plugin auto-update choice.
		return $update;
	}

	/**
	 * Fetch + cache remote version metadata.
	 *
	 * @param bool $force_refresh Bypass cache.
	 * @return array
	 */
	public static function remote_metadata( $force_refresh = false ) {
		$cache_key = self::cache_key();

		if ( ! $force_refresh && function_exists( 'get_transient' ) ) {
			$cached = get_transient( $cache_key );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$metadata = self::fetch_remote_metadata();

		if ( function_exists( 'apply_filters' ) ) {
			$metadata = apply_filters( 'ecowitt_weather_update_metadata', $metadata );
		}
		if ( ! is_array( $metadata ) ) {
			$metadata = array();
		}
		if ( empty( $metadata['version'] ) || ! is_scalar( $metadata['version'] ) ) {
			$metadata = array();
		} else {
			$metadata['version'] = self::clean_version( (string) $metadata['version'] );
			if ( '' === $metadata['version'] ) {
				$metadata = array();
			}
		}

		if ( function_exists( 'set_transient' ) ) {
			$ttl = ! empty( $metadata ) ? self::cache_ttl() : self::EMPTY_CACHE_TTL;
			if ( ! empty( $metadata ) && function_exists( 'apply_filters' ) ) {
				$ttl = max( 30, (int) apply_filters( 'ecowitt_weather_update_cache_ttl', $ttl ) );
			}
			set_transient( $cache_key, $metadata, $ttl );
		}

		return $metadata;
	}

	/**
	 * Retrieve highest available version from GitHub Release + repository `main`.
	 *
	 * @return array
	 */
	private static function fetch_remote_metadata() {
		$candidates = array();

		$release = self::fetch_json( 'https://api.github.com/repos/' . self::repository() . '/releases/latest' );
		if ( is_array( $release ) && ! empty( $release['tag_name'] ) ) {
			$version = self::clean_version( (string) $release['tag_name'] );
			if ( '' !== $version ) {
				$package = self::release_package_url( $release );
				if ( '' === $package && ! empty( $release['zipball_url'] ) ) {
					$package = (string) $release['zipball_url'];
				}
				if ( '' === $package ) {
					$package = self::repository_url() . '/archive/refs/tags/' . rawurlencode( (string) $release['tag_name'] ) . '.zip';
				}

				$candidates[] = array(
					'version'      => $version,
					'package'      => self::filter_package_url( $package, $version ),
					'url'          => ! empty( $release['html_url'] ) ? (string) $release['html_url'] : self::repository_url(),
					'description'  => ! empty( $release['body'] ) ? (string) $release['body'] : '',
					'requires'     => self::local_header( 'Requires at least' ),
					'requires_php' => self::local_header( 'Requires PHP' ),
					'tested'       => self::local_readme( 'Tested up to' ),
					'source'       => 'release',
				);
			}
		}

		$plugin_header = self::fetch_text(
			'https://raw.githubusercontent.com/' . self::repository() . '/' . self::branch() . '/' . self::PLUGIN_FILE_NAME
		);
		if ( is_string( $plugin_header ) && '' !== $plugin_header ) {
			$version = self::version_from_plugin_header( $plugin_header );
			if ( '' !== $version ) {
				$package = self::repository_url() . '/archive/refs/heads/' . rawurlencode( self::branch() ) . '.zip';
				$candidates[] = array(
					'version'      => $version,
					'package'      => self::filter_package_url( $package, $version ),
					'url'          => self::repository_url(),
					'description'  => self::header_value( $plugin_header, 'Description' ),
					'requires'     => self::header_value( $plugin_header, 'Requires at least' ),
					'requires_php' => self::header_value( $plugin_header, 'Requires PHP' ),
					'tested'       => self::local_readme( 'Tested up to' ),
					'source'       => 'repository',
				);
			}
		}

		if ( empty( $candidates ) ) {
			return array();
		}

		$best = $candidates[0];
		foreach ( array_slice( $candidates, 1 ) as $candidate ) {
			if ( version_compare( (string) $candidate['version'], (string) $best['version'], '>' ) ) {
				$best = $candidate;
			}
		}

		// If release + repository report the same version, prefer a release asset.
		if ( count( $candidates ) > 1 ) {
			foreach ( $candidates as $candidate ) {
				if ( 'release' !== $candidate['source'] ) {
					continue;
				}
				if ( version_compare( (string) $candidate['version'], (string) $best['version'], '==' ) ) {
					$best = $candidate;
					break;
				}
			}
		}

		return $best;
	}

	/**
	 * Select a properly packaged ZIP attached to a GitHub Release.
	 *
	 * @param array $release GitHub release.
	 * @return string
	 */
	private static function release_package_url( array $release ) {
		if ( empty( $release['assets'] ) || ! is_array( $release['assets'] ) ) {
			return '';
		}

		$preferred_names = array(
			'ecowitt-weather.zip',
			'ecowitt-weather-plugin.zip',
		);
		$zip_urls = array();
		foreach ( $release['assets'] as $asset ) {
			if ( ! is_array( $asset ) || empty( $asset['browser_download_url'] ) ) {
				continue;
			}
			$name = isset( $asset['name'] ) ? strtolower( (string) $asset['name'] ) : '';
			$url  = (string) $asset['browser_download_url'];
			if ( '.zip' !== strtolower( substr( $name, -4 ) ) ) {
				continue;
			}
			if ( in_array( $name, $preferred_names, true ) ) {
				return $url;
			}
			$zip_urls[] = $url;
		}

		return empty( $zip_urls ) ? '' : $zip_urls[0];
	}

	/**
	 * Build normalized update object.
	 *
	 * @param array $metadata Remote metadata.
	 * @return object
	 */
	private static function update_object( array $metadata ) {
		$repo_url = self::repository_url();
		$version  = isset( $metadata['version'] ) ? (string) $metadata['version'] : '';

		$update = array(
			'id'           => $repo_url,
			'slug'         => self::SLUG,
			'plugin'       => self::plugin_basename(),
			'new_version'  => $version,
			'version'      => $version,
			'package'      => isset( $metadata['package'] ) ? (string) $metadata['package'] : '',
			'download'     => isset( $metadata['package'] ) ? (string) $metadata['package'] : '',
			'url'          => isset( $metadata['url'] ) ? (string) $metadata['url'] : $repo_url,
			'homepage'     => isset( $metadata['url'] ) ? (string) $metadata['url'] : $repo_url,
			'requires'     => isset( $metadata['requires'] ) ? (string) $metadata['requires'] : self::local_header( 'Requires at least' ),
			'requires_php' => isset( $metadata['requires_php'] ) ? (string) $metadata['requires_php'] : self::local_header( 'Requires PHP' ),
			'tested'       => isset( $metadata['tested'] ) ? (string) $metadata['tested'] : self::local_readme( 'Tested up to' ),
			'compatibility' => array(),
			'banners'      => array(),
			'icons'        => array(),
		);

		return (object) $update;
	}

	/**
	 * Normalize GitHub source / release directory name for WordPress.
	 *
	 * @param string $source        Current source directory.
	 * @param string $remote_source Remote temp directory.
	 * @param object $upgrader      Upgrader instance.
	 * @param array  $hook_extra    Hook data.
	 * @return string
	 */
	public static function source_selection( $source, $remote_source, $upgrader, $hook_extra = array() ) {
		if ( ! is_string( $source ) || ! is_dir( $source ) || ! is_array( $hook_extra ) ) {
			return $source;
		}
		if ( ! self::is_ecowitt_update( $hook_extra ) ) {
			// `upgrader_source_selection` passes hook_extra; older calls may pass only plugin.
			if ( ! isset( $hook_extra['plugin'] ) || self::plugin_basename() !== $hook_extra['plugin'] ) {
				return $source;
			}
		}

		if ( is_file( trailingslashit( $source ) . self::PLUGIN_FILE_NAME ) ) {
			return $source;
		}

		$nested = array();
		$children = glob( trailingslashit( $source ) . '*', GLOB_ONLYDIR );
		if ( is_array( $children ) ) {
			foreach ( $children as $child ) {
				if ( is_file( trailingslashit( $child ) . self::PLUGIN_FILE_NAME ) ) {
					$nested[] = $child;
				}
			}
		}

		if ( empty( $nested ) ) {
			return $source;
		}

		$original = $nested[0];
		if ( ! is_string( $remote_source ) || '' === $remote_source ) {
			return $original;
		}

		$desired = trailingslashit( $remote_source ) . self::SLUG;
		if ( is_dir( $desired ) ) {
			return $original;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Upgrader source directory normalization.
		if ( @rename( $original, $desired ) ) {
			return trailingslashit( $desired );
		}

		return $original;
	}

	/**
	 * Whether an update item refers to this plugin.
	 *
	 * @param mixed $item Update item or hook extra.
	 * @return bool
	 */
	private static function is_ecowitt_update( $item ) {
		$plugin_basename = self::plugin_basename();

		if ( is_object( $item ) ) {
			if ( isset( $item->plugin ) && $plugin_basename === (string) $item->plugin ) {
				return true;
			}
			if ( isset( $item->slug ) && self::SLUG === (string) $item->slug ) {
				return true;
			}
			return false;
		}

		if ( ! is_array( $item ) ) {
			return false;
		}
		if ( isset( $item['plugin'] ) && $plugin_basename === (string) $item['plugin'] ) {
			return true;
		}
		if ( isset( $item['slug'] ) && self::SLUG === (string) $item['slug'] ) {
			return true;
		}
		if ( isset( $item['id'] ) && ( $plugin_basename === (string) $item['id'] || self::SLUG === (string) $item['id'] ) ) {
			return true;
		}

		return false;
	}

	/**
	 * `owner/repository` source.
	 *
	 * @return string
	 */
	private static function repository() {
		$repo = self::GITHUB_REPO;
		if ( function_exists( 'apply_filters' ) ) {
			$repo = apply_filters( 'ecowitt_weather_update_repo', $repo );
		}
		$repo = trim( (string) $repo );
		$repo = preg_replace( '#^https?://github\.com/#i', '', $repo );
		$repo = preg_replace( '#\.git$#i', '', (string) $repo );
		$repo = trim( (string) $repo, '/' );
		return '' !== $repo ? $repo : self::GITHUB_REPO;
	}

	/**
	 * GitHub repository URL.
	 *
	 * @return string
	 */
	private static function repository_url() {
		return 'https://github.com/' . self::repository();
	}

	/**
	 * GitHub branch name.
	 *
	 * @return string
	 */
	private static function branch() {
		$branch = self::GITHUB_BRANCH;
		if ( function_exists( 'apply_filters' ) ) {
			$branch = apply_filters( 'ecowitt_weather_update_branch', $branch );
		}
		$branch = trim( (string) $branch );
		return '' !== $branch ? $branch : self::GITHUB_BRANCH;
	}

	/**
	 * Installed version.
	 *
	 * @return string
	 */
	private static function current_version() {
		if ( defined( 'ECOWITT_WEATHER_VERSION' ) ) {
			return (string) ECOWITT_WEATHER_VERSION;
		}
		if ( class_exists( 'Ecowitt_Weather_Plugin' ) && defined( 'Ecowitt_Weather_Plugin::VERSION' ) ) {
			return (string) Ecowitt_Weather_Plugin::VERSION;
		}
		return '0.0.0';
	}

	/**
	 * Installed plugin basename.
	 *
	 * @return string
	 */
	private static function plugin_basename() {
		$file = defined( 'ECOWITT_WEATHER_FILE' ) ? (string) ECOWITT_WEATHER_FILE : dirname( __DIR__ ) . '/' . self::PLUGIN_FILE_NAME;
		if ( function_exists( 'plugin_basename' ) ) {
			return (string) plugin_basename( $file );
		}

		$normalized = str_replace( '\\', '/', $file );
		$parts      = explode( '/', $normalized );
		$count      = count( $parts );
		if ( $count >= 2 ) {
			return $parts[ $count - 2 ] . '/' . $parts[ $count - 1 ];
		}
		return self::SLUG . '/' . self::PLUGIN_FILE_NAME;
	}

	/**
	 * Read a value from the installed plugin header.
	 *
	 * @param string $field Header field.
	 * @return string
	 */
	private static function local_header( $field ) {
		$file = defined( 'ECOWITT_WEATHER_FILE' ) ? (string) ECOWITT_WEATHER_FILE : dirname( __DIR__ ) . '/' . self::PLUGIN_FILE_NAME;
		if ( ! is_readable( $file ) ) {
			return '';
		}
		$data = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading local plugin header.
		if ( false === $data ) {
			return '';
		}
		return self::header_value( $data, $field );
	}

	/**
	 * Read `Tested up to` from local readme.
	 *
	 * @param string $field Field.
	 * @return string
	 */
	private static function local_readme( $field ) {
		$file = dirname( __DIR__ ) . '/' . self::PLUGIN_FILE_NAME;
		$readme = ( defined( 'ECOWITT_WEATHER_PATH' ) ? (string) ECOWITT_WEATHER_PATH : dirname( __DIR__ ) . '/' ) . 'readme.txt';
		unset( $file );
		if ( ! is_readable( $readme ) ) {
			return '';
		}
		$data = file_get_contents( $readme ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading local readme.
		if ( false === $data ) {
			return '';
		}
		if ( preg_match( '/^' . preg_quote( $field, '/' ) . '\s*:\s*(.+?)\s*$/mi', $data, $match ) ) {
			return trim( (string) $match[1] );
		}
		return '';
	}

	/**
	 * Parse plugin header value.
	 *
	 * @param string $data  File data.
	 * @param string $field Header field.
	 * @return string
	 */
	private static function header_value( $data, $field ) {
		if ( preg_match( '/^\s*(?:\*\s*)?' . preg_quote( $field, '/' ) . '\s*:\s*(.+?)\s*$/mi', (string) $data, $match ) ) {
			return trim( (string) $match[1] );
		}
		return '';
	}

	/**
	 * Parse `Version` from remote plugin header.
	 *
	 * @param string $data Plugin file.
	 * @return string
	 */
	public static function version_from_plugin_header( $data ) {
		$version = self::header_value( $data, 'Version' );
		if ( '' === $version ) {
			return '';
		}
		return self::clean_version( $version );
	}

	/**
	 * Normalize version tag (`v1.2.3`, `1.2.3`).
	 *
	 * @param string $version Raw version.
	 * @return string
	 */
	public static function clean_version( $version ) {
		$version = trim( (string) $version );
		$version = preg_replace( '/^v(?=\d)/i', '', $version );
		$version = trim( (string) $version );
		if ( '' === $version || ! preg_match( '/^\d+(?:\.\d+)*(?:[-+][A-Za-z0-9.\-]+)?$/', $version ) ) {
			return '';
		}
		return $version;
	}

	/**
	 * Filter final package URL.
	 *
	 * @param string $package Package URL.
	 * @param string $version Version.
	 * @return string
	 */
	private static function filter_package_url( $package, $version ) {
		if ( function_exists( 'apply_filters' ) ) {
			$package = apply_filters( 'ecowitt_weather_update_package', $package, $version );
		}
		return is_string( $package ) ? trim( $package ) : '';
	}

	/**
	 * GET JSON from GitHub.
	 *
	 * @param string $url URL.
	 * @return array|null
	 */
	private static function fetch_json( $url ) {
		$body = self::fetch_text( $url, 'application/vnd.github+json' );
		if ( null === $body || '' === $body ) {
			return null;
		}
		$decoded = json_decode( $body, true );
		return is_array( $decoded ) ? $decoded : null;
	}

	/**
	 * GET text from GitHub.
	 *
	 * @param string $url    URL.
	 * @param string $accept Accept header.
	 * @return string|null
	 */
	private static function fetch_text( $url, $accept = '' ) {
		if ( ! function_exists( 'wp_remote_get' ) ) {
			return null;
		}

		$headers = array(
			'User-Agent' => 'EcowittWeatherWordPress/' . self::current_version(),
		);
		if ( '' !== $accept ) {
			$headers['Accept'] = $accept;
		}

		$token = '';
		if ( defined( 'ECOWITT_WEATHER_GITHUB_TOKEN' ) ) {
			$token = (string) ECOWITT_WEATHER_GITHUB_TOKEN;
		} elseif ( false !== getenv( 'ECOWITT_WEATHER_GITHUB_TOKEN' ) ) {
			$token = (string) getenv( 'ECOWITT_WEATHER_GITHUB_TOKEN' );
		}
		if ( function_exists( 'apply_filters' ) ) {
			$token = (string) apply_filters( 'ecowitt_weather_github_token', $token );
		}
		if ( '' !== trim( $token ) ) {
			$headers['Authorization'] = 'Bearer ' . trim( $token );
		}

		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 15,
				'redirection' => 3,
				'headers'     => $headers,
			)
		);

		if ( function_exists( 'is_wp_error' ) && is_wp_error( $response ) ) {
			return null;
		}
		if ( function_exists( 'wp_remote_retrieve_response_code' ) ) {
			$code = (int) wp_remote_retrieve_response_code( $response );
			if ( $code < 200 || $code >= 300 ) {
				return null;
			}
		}

		$body = function_exists( 'wp_remote_retrieve_body' ) ? wp_remote_retrieve_body( $response ) : '';
		return is_string( $body ) ? $body : null;
	}

	/**
	 * Cache TTL.
	 *
	 * @return int
	 */
	private static function cache_ttl() {
		return max( 30, (int) self::CACHE_TTL );
	}

	/**
	 * Update cache key.
	 *
	 * @return string
	 */
	public static function cache_key() {
		return self::CACHE_KEY . '_' . md5( self::repository() . '|' . self::branch() );
	}

	/**
	 * Clear cached update data.
	 */
	public static function clear_cache() {
		if ( ! function_exists( 'delete_transient' ) ) {
			return;
		}
		$cache_key = self::cache_key();
		delete_transient( $cache_key );
	}
}
