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
			return 0;
		}
		if ( get_transient( 'gsso_preload_lock' ) || get_transient( 'gsso_preload_pause' ) ) {
			if ( ! wp_next_scheduled( self::HOOK ) && self::remaining() ) {
				wp_schedule_single_event( time() + 120, self::HOOK );
			}
			return 0; // Another run is in progress, or the server asked us to slow down.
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

			foreach ( $batch as $i => $url ) {
				if ( $done && ( microtime( true ) - $start ) >= $max_seconds ) {
					// Out of time: put the rest back for the next run (keeps well inside PHP's time limit).
					$queue = array_merge( array_slice( $batch, $i ), $queue );
					update_option( self::OPTION, array_values( array_unique( $queue ) ), false );
					break 2;
				}
				// The extra parameter makes server caches in front of WordPress (Nginx, Varnish) pass the
				// request through; GlobeSign Speed ignores it and stores the page under its normal address.
				$fetch = add_query_arg( GSSO_Request::PRELOAD_PARAM, (string) time(), $url );
				foreach ( $agents as $agent ) {
					$began    = microtime( true );
					$response = wp_remote_get(
						$fetch,
						array(
							'timeout'    => 15,
							'blocking'   => true,
							'sslverify'  => false,
							'user-agent' => $agent,
							'cookies'    => array(),
						)
					);
					$code = (int) wp_remote_retrieve_response_code( $response );
					if ( is_wp_error( $response ) || in_array( $code, array( 429, 500, 502, 503, 504, 508 ), true ) ) {
						// The server is struggling: put the rest back, pause for 10 minutes and say so.
						$queue = array_merge( array_slice( $batch, $i ), $queue );
						update_option( self::OPTION, array_values( array_unique( $queue ) ), false );
						set_transient( 'gsso_preload_pause', 1, 10 * MINUTE_IN_SECONDS );
						delete_transient( 'gsso_preload_lock' );
						GSSO_Logger::notice_once( 'preload-pause', sprintf( 'Preloading paused for 10 minutes because the server answered %s. It resumes automatically at a gentler pace.', is_wp_error( $response ) ? 'with an error (' . $response->get_error_message() . ')' : 'HTTP ' . $code ) );
						wp_schedule_single_event( time() + 10 * MINUTE_IN_SECONDS + 5, self::HOOK );
						return $done;
					}
					// Rest as long as the page took to build, so preloading uses at most half the server's time.
					usleep( (int) min( 3000000, max( 250000, ( microtime( true ) - $began ) * 1000000 ) ) );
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
		self::run( 10 );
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
