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
			wp_schedule_single_event( time() + 30, self::HOOK );
		}
	}

	public static function run() {
		if ( ! self::enabled() ) {
			delete_option( self::OPTION );
			return;
		}
		$queue = (array) get_option( self::OPTION, array() );
		$batch = array_splice( $queue, 0, (int) GSSO_Settings::get( 'preload_batch' ) );
		update_option( self::OPTION, $queue, false );

		$agents = array( self::AGENT . '; Mozilla/5.0 (Windows NT 10.0; Win64; x64)' );
		if ( GSSO_Settings::get( 'cache_mobile_separate' ) ) {
			$agents[] = self::AGENT . '; Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Mobile';
		}

		foreach ( $batch as $url ) {
			foreach ( $agents as $agent ) {
				wp_remote_get(
					$url,
					array(
						'timeout'    => 15,
						'blocking'   => true,
						'sslverify'  => false,
						'user-agent' => $agent,
						'cookies'    => array(),
					)
				);
			}
		}

		// Pause between batches so preloading never competes with visitors.
		if ( ! empty( $queue ) ) {
			wp_schedule_single_event( time() + 60, self::HOOK );
		}
	}

	public static function remaining() {
		return count( (array) get_option( self::OPTION, array() ) );
	}

	public static function stop() {
		delete_option( self::OPTION );
		wp_clear_scheduled_hook( self::HOOK );
	}
}
