<?php
/**
 * Cache preloading: after the cache is cleared, visit pages in the background
 * (small batches via WP-Cron) so real visitors get cached pages right away.
 */

defined( 'ABSPATH' ) || exit;

class GSSO_Preload {

	const HOOK   = 'gsso_preload_run';
	const OPTION = 'gsso_preload_queue';
	const AGENT  = 'GSSO Preloader';

	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( 'wp_ajax_gsso_preload_tick', array( __CLASS__, 'ajax_tick' ) );
	}

	private static function enabled() {
		if ( defined( 'GSSO_DEACTIVATING' ) ) {
			return false;
		}
		return GSSO_Settings::get( 'preload_cache' ) && GSSO_Page_Cache::enabled();
	}

	/** Queue the most important URLs of the site. */
	public static function schedule_full() {
		if ( ! self::enabled() ) {
			return;
		}
		$urls = array( home_url( '/' ) );

		$posts_page = (int) get_option( 'page_for_posts' );
		if ( $posts_page ) {
			$urls[] = get_permalink( $posts_page );
		}

		$types = get_post_types( array( 'public' => true ), 'names' );
		unset( $types['attachment'] );

		$ids = get_posts(
			array(
				'post_type'        => array_values( $types ),
				'post_status'      => 'publish',
				'posts_per_page'   => 300,
				'orderby'          => 'modified',
				'order'            => 'DESC',
				'fields'           => 'ids',
				'has_password'     => false,
				'suppress_filters' => true,
				'no_found_rows'    => true,
			)
		);
		foreach ( $ids as $id ) {
			$urls[] = get_permalink( $id );
		}

		self::queue_urls( $urls, true );
	}

	public static function queue_urls( array $urls, $replace = false ) {
		if ( ! self::enabled() ) {
			return;
		}
		$queue = $replace ? array() : (array) get_option( self::OPTION, array() );
		$home  = wp_parse_url( home_url(), PHP_URL_HOST );
		foreach ( $urls as $url ) {
			if ( is_string( $url ) && '' !== $url && wp_parse_url( $url, PHP_URL_HOST ) === $home ) {
				$queue[] = $url;
			}
		}
		$queue = array_slice( array_values( array_unique( $queue ) ), 0, 1000 );
		update_option( self::OPTION, $queue, false );

		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time() + 5, self::HOOK );
		}
	}

	/**
	 * Work through the queue for up to ~20 seconds, then hand over to the next
	 * cron run. WP-Cron only runs when WordPress loads, which is rare once
	 * pages are cached, so the settings page also drives preloading over AJAX.
	 *
	 * @param int $max_seconds Time budget for this run.
	 */
	public static function run( $max_seconds = 20 ) {
		if ( ! self::enabled() ) {
			delete_option( self::OPTION );
			return;
		}
		if ( get_transient( 'gsso_preload_lock' ) ) {
			return; // Another run is in progress.
		}
		set_transient( 'gsso_preload_lock', 1, (int) $max_seconds + 30 );

		$start  = microtime( true );
		$agents = array( self::AGENT . '; Mozilla/5.0 (Windows NT 10.0; Win64; x64)' );
		if ( GSSO_Settings::get( 'cache_mobile_separate' ) ) {
			$agents[] = self::AGENT . '; Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Mobile';
		}
		$step = max( 1, (int) GSSO_Settings::get( 'preload_batch' ) );
		$done = 0;

		do {
			$queue = (array) get_option( self::OPTION, array() );
			$batch = array_splice( $queue, 0, $step );
			update_option( self::OPTION, $queue, false );

			foreach ( $batch as $url ) {
				// The extra parameter makes server caches in front of WordPress (Nginx, Varnish) pass the
				// request through; GlobeSign Speed ignores it and stores the page under its normal address.
				$fetch = add_query_arg( GSSO_Request::PRELOAD_PARAM, (string) time(), $url );
				foreach ( $agents as $agent ) {
					wp_remote_get(
						$fetch,
						array(
							'timeout'    => 15,
							'blocking'   => true,
							'sslverify'  => false,
							'user-agent' => $agent,
							'cookies'    => array(),
						)
					);
				}
				++$done;
			}
		} while ( ! empty( $queue ) && ( microtime( true ) - $start ) < $max_seconds );

		update_option( 'gsso_preload_last', time(), false );
		delete_transient( 'gsso_preload_lock' );

		if ( ! empty( $queue ) && ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time() + 30, self::HOOK );
		}
		return $done;
	}

	/** Admin AJAX: run a short preload burst while the settings page is open. */
	public static function ajax_tick() {
		if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'gsso_ajax', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => 'Your session expired.' ), 403 );
		}
		self::run( 12 );
		GSSO_Admin::forget_stats();
		$stats = GSSO_Admin::stats();
		wp_send_json_success(
			array(
				'remaining' => self::remaining(),
				'pages'     => number_format_i18n( $stats['pages']['files'] ),
				'size'      => size_format( $stats['pages']['size'] ) ? size_format( $stats['pages']['size'] ) : '0 B',
			)
		);
	}

	public static function remaining() {
		return count( (array) get_option( self::OPTION, array() ) );
	}

	public static function stop() {
		delete_option( self::OPTION );
		delete_transient( 'gsso_preload_lock' );
		wp_clear_scheduled_hook( self::HOOK );
	}
}
