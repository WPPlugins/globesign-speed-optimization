<?php
/**
 * Loopback health checks.
 *
 * Every change to a server file (.htaccess, wp-config.php) is verified by
 * requesting the homepage before and after. If the site worked before and
 * fails after, the change is reverted automatically.
 */

defined( 'ABSPATH' ) || exit;

class GSSO_Health {

	const OK      = 'ok';
	const BROKEN  = 'broken';
	const UNKNOWN = 'unknown'; // Loopback not possible on this host.

	/**
	 * Make PHP pick up a rewritten file immediately. Without this, OPcache can
	 * keep serving the old compiled version for several seconds, so a broken
	 * change would pass the health check.
	 */
	public static function refresh( $file ) {
		clearstatcache();
		if ( $file && function_exists( 'opcache_invalidate' ) ) {
			@opcache_invalidate( $file, true );
		}
	}

	public static function check() {
		$url = add_query_arg( 'gsso_health', wp_rand( 1000, 999999 ), home_url( '/' ) );

		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 15,
				'redirection' => 3,
				'sslverify'   => false,
				'headers'     => array( 'Cache-Control' => 'no-cache' ),
				'user-agent'  => 'GSSO Health Check; ' . home_url(),
				'cookies'     => array(),
			)
		);

		if ( is_wp_error( $response ) ) {
			return self::UNKNOWN;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code >= 500 ) {
			return self::BROKEN;
		}
		if ( 200 === $code && false === stripos( wp_remote_retrieve_body( $response ), '</html>' ) ) {
			// 200 but a truncated/blank page usually means a fatal error mid-render.
			return self::BROKEN;
		}
		return self::OK;
	}

	/**
	 * Run $change, verify the site, and run $revert if the site broke.
	 *
	 * @param callable    $change Applies the change. Return false if it could not be written.
	 * @param callable    $revert Restores the original.
	 * @param string      $label  Human-readable name for messages.
	 * @param string|null $file   PHP file being changed, so OPcache can be refreshed.
	 * @return array{ok:bool,message:string}
	 */
	public static function guarded( callable $change, callable $revert, $label, $file = null ) {
		$before = self::check();
		$result = call_user_func( $change );
		self::refresh( $file );

		if ( false === $result ) {
			return array( 'ok' => false, 'message' => sprintf( '%s: could not write the file (permissions).', $label ) );
		}

		if ( self::OK !== $before ) {
			GSSO_Logger::log( $label . ': loopback unavailable, change applied without verification.' );
			return array( 'ok' => true, 'message' => '' );
		}

		$after = self::check();
		if ( self::OK === $after ) {
			return array( 'ok' => true, 'message' => '' );
		}

		call_user_func( $revert );
		self::refresh( $file );
		GSSO_Logger::error( $label . ': site failed the health check after the change, so it was automatically reverted.' );
		return array( 'ok' => false, 'message' => sprintf( '%s: your server rejected this change, so it was automatically reverted. Your site is unaffected.', $label ) );
	}
}
