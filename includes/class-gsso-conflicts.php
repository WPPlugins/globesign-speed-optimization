<?php
/**
 * Detects other caching / optimization plugins. Running two page caches or two
 * minifiers at once is the most common way sites break, so overlapping
 * features are switched off automatically while a conflict exists.
 */

defined( 'ABSPATH' ) || exit;

class GSSO_Conflicts {

	/** plugin file => [ name, features it overlaps with ] */
	private static $known = array(
		'wp-rocket/wp-rocket.php'                          => array( 'WP Rocket', array( 'page_cache', 'files', 'lazy' ) ),
		'wp-fastest-cache/wpFastestCache.php'              => array( 'WP Fastest Cache', array( 'page_cache', 'files' ) ),
		'w3-total-cache/w3-total-cache.php'                => array( 'W3 Total Cache', array( 'page_cache', 'files' ) ),
		'wp-super-cache/wp-cache.php'                      => array( 'WP Super Cache', array( 'page_cache' ) ),
		'litespeed-cache/litespeed-cache.php'              => array( 'LiteSpeed Cache', array( 'page_cache', 'files', 'lazy' ) ),
		'sg-cachepress/sg-cachepress.php'                  => array( 'Speed Optimizer (SiteGround)', array( 'page_cache', 'files' ) ),
		'hummingbird-performance/wp-hummingbird.php'       => array( 'Hummingbird', array( 'page_cache', 'files' ) ),
		'breeze/breeze.php'                                => array( 'Breeze', array( 'page_cache', 'files' ) ),
		'cache-enabler/cache-enabler.php'                  => array( 'Cache Enabler', array( 'page_cache' ) ),
		'comet-cache/comet-cache.php'                      => array( 'Comet Cache', array( 'page_cache' ) ),
		'swift-performance-lite/performance.php'           => array( 'Swift Performance', array( 'page_cache', 'files' ) ),
		'nitropack/main.php'                               => array( 'NitroPack', array( 'page_cache', 'files', 'lazy' ) ),
		'autoptimize/autoptimize.php'                      => array( 'Autoptimize', array( 'files' ) ),
		'perfmatters/perfmatters.php'                      => array( 'Perfmatters', array( 'files' ) ),
		'flying-press/flying-press.php'                    => array( 'FlyingPress', array( 'page_cache', 'files', 'lazy' ) ),
	);

	/** @return array<int,array{name:string,features:array}> */
	public static function active() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$found = array();
		foreach ( self::$known as $file => $info ) {
			if ( is_plugin_active( $file ) && ! empty( $info[1] ) ) {
				$found[] = array( 'name' => $info[0], 'features' => $info[1] );
			}
		}
		return $found;
	}

	/** Is a given feature group owned by another active plugin? */
	public static function blocks( $feature ) {
		static $cache = array();
		if ( ! isset( $cache[ $feature ] ) ) {
			$cache[ $feature ] = false;
			foreach ( self::active() as $plugin ) {
				if ( in_array( $feature, $plugin['features'], true ) ) {
					$cache[ $feature ] = $plugin['name'];
					break;
				}
			}
		}
		return $cache[ $feature ];
	}

	/** Server-level cache (LiteSpeed, Varnish, Nginx FastCGI) hints. */
	public static function server_cache() {
		$software = isset( $_SERVER['SERVER_SOFTWARE'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) ) : '';
		if ( false !== strpos( $software, 'litespeed' ) ) {
			return 'LiteSpeed';
		}
		if ( isset( $_SERVER['HTTP_X_VARNISH'] ) ) {
			return 'Varnish';
		}
		return '';
	}

	public static function is_apache_like() {
		$software = isset( $_SERVER['SERVER_SOFTWARE'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) ) : '';
		return false !== strpos( $software, 'apache' ) || false !== strpos( $software, 'litespeed' ) || false !== strpos( $software, 'openlitespeed' );
	}
}
