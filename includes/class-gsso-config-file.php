<?php
/**
 * Writes the JSON settings file read by the advanced-cache.php drop-in, so the
 * drop-in can decide whether to serve cache without touching the database.
 * It only holds page-cache rules (no paths, credentials or other secrets).
 */

defined( 'ABSPATH' ) || exit;

class GSSO_Config_File {

	public static function path() {
		return GSSO_CONFIG_DIR . '/config.json';
	}

	public static function build() {
		$s = GSSO_Settings::all();
		return array(
			'enabled'         => (bool) $s['page_cache'] && ! GSSO_Conflicts::blocks( 'page_cache' ),
			'lifespan'        => (int) $s['cache_lifespan'] * HOUR_IN_SECONDS,
			'mobile_separate' => (bool) $s['cache_mobile_separate'],
			'exclude_urls'    => GSSO_Settings::lines( 'cache_exclude_urls' ),
			'exclude_cookies' => GSSO_Settings::lines( 'cache_exclude_cookies' ),
			'exclude_agents'  => GSSO_Settings::lines( 'cache_exclude_agents' ),
			'ignore_params'   => GSSO_Settings::lines( 'cache_ignore_params' ),
		);
	}

	public static function write() {
		if ( ! GSSO_Filesystem::mkdir( GSSO_CONFIG_DIR ) ) {
			return false;
		}
		$json = wp_json_encode( self::build(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		return is_string( $json ) && GSSO_Filesystem::write( self::path(), $json );
	}

	public static function delete() {
		if ( file_exists( self::path() ) ) {
			wp_delete_file( self::path() );
		}
	}
}
