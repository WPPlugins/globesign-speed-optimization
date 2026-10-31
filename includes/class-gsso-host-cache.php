<?php
/**
 * Hosting-level page caches (SiteGround Dynamic Cache, Kinsta, Cloudflare,
 * Varnish, LiteSpeed...). These sit in front of WordPress, so if they hold an
 * old copy of a page, visitors and PageSpeed never see GlobeSign Speed's output.
 *
 * - detect(): looks at the response headers your own homepage returns
 *   (loopback request, admin only, cached for 12 hours).
 * - purge(): calls the host's own purge functions when they are available.
 * - nocache_header(): optional - tells the host cache not to store pages so
 *   GlobeSign Speed's own (automatically purged) page cache is used instead.
 */

defined( 'ABSPATH' ) || exit;

class GSSO_Host_Cache {

	const KEY = 'gsso_host_cache';

	public static function init() {
		add_action( 'gsso_after_purge_all', array( __CLASS__, 'purge' ) );
		add_action( 'gsso_after_purge_urls', array( __CLASS__, 'purge_urls' ) );
	}

	/**
	 * @param bool $fresh Ignore the cached result.
	 * @return array{name:string,status:string,purgeable:bool,how:string}|array{} Empty when no host cache was found.
	 */
	public static function detect( $fresh = false ) {
		$cached = $fresh ? false : get_transient( self::KEY );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$result   = array();
		$response = wp_remote_get(
			home_url( '/' ),
			array(
				'timeout'     => 8,
				'redirection' => 2,
				'cookies'     => array(),
				'headers'     => array( 'User-Agent' => 'Mozilla/5.0 (compatible; GS-Speed-Optimization host-cache check)' ),
			)
		);

		if ( ! is_wp_error( $response ) ) {
			$raw = wp_remote_retrieve_headers( $response );
			$raw = is_object( $raw ) && method_exists( $raw, 'getAll' ) ? $raw->getAll() : (array) $raw;
			$h   = array_change_key_case( $raw, CASE_LOWER );
			$v = function ( $key ) use ( $h ) {
				return isset( $h[ $key ] ) ? strtoupper( is_array( $h[ $key ] ) ? implode( ',', $h[ $key ] ) : (string) $h[ $key ] ) : '';
			};

			if ( '' !== $v( 'x-proxy-cache' ) && ( '' !== $v( 'host-header' ) || '' !== $v( 'x-httpd' ) ) ) {
				$result = array(
					'name'   => 'SiteGround Dynamic Cache',
					'status' => $v( 'x-proxy-cache' ),
					'how'    => 'In SiteGround Site Tools go to Speed → Caching → Dynamic Cache and click Flush Cache.',
				);
			} elseif ( '' !== $v( 'x-proxy-cache' ) ) {
				$result = array(
					'name'   => 'Nginx server cache',
					'status' => $v( 'x-proxy-cache' ),
					'how'    => 'Your host runs an Nginx page cache in front of WordPress (common on cPanel servers). Clear it from your hosting panel, for example cPanel → NGINX Manager → Clear cache, or ask your host. GlobeSign Speed still preloads its own cache past it.',
				);
			} elseif ( '' !== $v( 'x-kinsta-cache' ) ) {
				$result = array(
					'name'   => 'Kinsta server cache',
					'status' => $v( 'x-kinsta-cache' ),
					'how'    => 'In MyKinsta go to Sites → your site → Tools → Clear cache.',
				);
			} elseif ( '' !== $v( 'cf-cache-status' ) && in_array( $v( 'cf-cache-status' ), array( 'HIT', 'STALE', 'REVALIDATED', 'UPDATING' ), true ) ) {
				$result = array(
					'name'   => 'Cloudflare page cache',
					'status' => $v( 'cf-cache-status' ),
					'how'    => 'In the Cloudflare dashboard go to Caching → Configuration → Purge Everything.',
				);
			} elseif ( '' !== $v( 'x-litespeed-cache' ) ) {
				$result = array(
					'name'   => 'LiteSpeed server cache',
					'status' => $v( 'x-litespeed-cache' ),
					'how'    => 'Flush it from your hosting panel (LiteSpeed Web Cache Manager), or let the LiteSpeed Cache plugin purge it.',
				);
			} elseif ( '' !== $v( 'x-varnish' ) || false !== strpos( $v( 'via' ), 'VARNISH' ) ) {
				$result = array(
					'name'   => 'Varnish server cache',
					'status' => $v( 'x-cache' ) ? $v( 'x-cache' ) : 'ACTIVE',
					'how'    => 'Flush the Varnish cache from your hosting panel.',
				);
			} elseif ( '' !== $v( 'x-cache' ) && false !== strpos( $v( 'x-cache' ), 'HIT' ) && false === stripos( (string) wp_remote_retrieve_header( $response, 'x-gsso-cache' ), 'HIT' ) ) {
				$result = array(
					'name'   => 'Server / CDN page cache',
					'status' => $v( 'x-cache' ),
					'how'    => 'Flush the page cache from your hosting or CDN panel.',
				);
			}
		}

		if ( $result ) {
			$result['purgeable'] = self::can_purge();
		}
		set_transient( self::KEY, $result, 12 * HOUR_IN_SECONDS );
		return $result;
	}

	/** Can we purge the host cache from WordPress? */
	public static function can_purge() {
		return function_exists( 'sg_cachepress_purge_everything' )
			|| function_exists( 'sg_cachepress_purge_cache' )
			|| ( class_exists( 'WpeCommon' ) && method_exists( 'WpeCommon', 'purge_varnish_cache' ) )
			|| has_action( 'rt_nginx_helper_purge_all' );
	}

	/** Purge every host cache we know how to reach. Never throws. */
	public static function purge() {
		try {
			if ( function_exists( 'sg_cachepress_purge_everything' ) ) {
				sg_cachepress_purge_everything();
			} elseif ( function_exists( 'sg_cachepress_purge_cache' ) ) {
				sg_cachepress_purge_cache();
			}
			if ( class_exists( 'WpeCommon' ) ) {
				if ( method_exists( 'WpeCommon', 'purge_memcached' ) ) {
					WpeCommon::purge_memcached();
				}
				if ( method_exists( 'WpeCommon', 'purge_varnish_cache' ) ) {
					WpeCommon::purge_varnish_cache();
				}
			}
			do_action( 'rt_nginx_helper_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Calling Nginx Helper's public purge hook.
		} catch ( \Throwable $e ) {
			GSSO_Logger::error( 'Host cache purge failed: ' . $e->getMessage() );
		}
	}

	/** @param string[] $urls */
	public static function purge_urls( $urls ) {
		if ( ! function_exists( 'sg_cachepress_purge_cache' ) || ! is_array( $urls ) ) {
			return;
		}
		try {
			foreach ( array_slice( $urls, 0, 50 ) as $url ) {
				sg_cachepress_purge_cache( $url );
			}
		} catch ( \Throwable $e ) {
			GSSO_Logger::error( 'Host cache purge failed: ' . $e->getMessage() );
		}
	}

	/** A reminder to show after saving/clearing when the host cache can't be purged automatically. */
	public static function reminder() {
		if ( GSSO_Settings::get( 'host_cache_nocache' ) ) {
			return '';
		}
		$host = get_transient( self::KEY );
		if ( ! is_array( $host ) || empty( $host['name'] ) || ! empty( $host['purgeable'] ) ) {
			return '';
		}
		return sprintf( 'Your host\'s %1$s may still serve the old pages. %2$s', $host['name'], $host['how'] );
	}

	/** Send a no-cache header so a host page cache does not store this page. */
	public static function nocache_header() {
		if ( ! headers_sent() ) {
			header( 'Cache-Control: no-cache, must-revalidate, max-age=0' );
		}
	}
}
