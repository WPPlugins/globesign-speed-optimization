<?php
/**
 * Tiny rotating debug log, stored as an option (no files exposed to the web).
 */

defined( 'ABSPATH' ) || exit;

class GSSO_Logger {

	const OPTION = 'gsso_log';
	const MAX    = 100;

	/**
	 * Errors are always logged; info messages only when debug logging is on.
	 */
	public static function log( $message, $level = 'info' ) {
		if ( 'info' === $level && ! GSSO_Settings::get( 'debug_log' ) ) {
			return;
		}
		$log   = get_option( self::OPTION, array() );
		$log   = is_array( $log ) ? $log : array();
		$log[] = array(
			'time'    => time(),
			'level'   => $level,
			'message' => wp_strip_all_tags( (string) $message ),
		);
		if ( count( $log ) > self::MAX ) {
			$log = array_slice( $log, -self::MAX );
		}
		update_option( self::OPTION, $log, false );
	}

	public static function error( $message ) {
		self::log( $message, 'error' );
	}

	/** Log a warning at most once a day per key, so a recurring problem can't flood the log. */
	public static function notice_once( $key, $message ) {
		$key = 'gsso_logged_' . md5( $key );
		if ( get_transient( $key ) ) {
			return;
		}
		set_transient( $key, 1, DAY_IN_SECONDS );
		self::log( $message, 'error' );
	}

	public static function entries() {
		$log = get_option( self::OPTION, array() );
		return is_array( $log ) ? array_reverse( $log ) : array();
	}

	public static function clear() {
		delete_option( self::OPTION );
	}
}
