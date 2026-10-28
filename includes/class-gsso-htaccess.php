<?php
/**
 * Browser caching + GZIP rules in .htaccess (Apache / LiteSpeed).
 *
 * Every directive is wrapped in <IfModule> so a missing module can never
 * cause a 500 error, the file is backed up first, and the change is verified
 * with a loopback request and reverted if the server rejects it.
 */

defined( 'ABSPATH' ) || exit;

class GSSO_Htaccess {

	const MARKER = 'GlobeSign Speed Optimizer';

	public static function path() {
		if ( ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		return get_home_path() . '.htaccess';
	}

	public static function supported() {
		return GSSO_Conflicts::is_apache_like();
	}

	public static function rules() {
		$rules = array();

		if ( GSSO_Settings::get( 'gzip' ) ) {
			$rules[] = '# GZIP compression';
			$rules[] = '<IfModule mod_deflate.c>';
			$rules[] = '  <IfModule mod_filter.c>';
			$rules[] = '    AddOutputFilterByType DEFLATE text/html text/plain text/css text/xml text/javascript';
			$rules[] = '    AddOutputFilterByType DEFLATE application/javascript application/x-javascript application/json application/xml application/rss+xml application/ld+json';
			$rules[] = '    AddOutputFilterByType DEFLATE image/svg+xml image/x-icon font/ttf font/otf application/vnd.ms-fontobject';
			$rules[] = '  </IfModule>';
			$rules[] = '  <IfModule mod_headers.c>';
			$rules[] = '    Header append Vary Accept-Encoding';
			$rules[] = '  </IfModule>';
			$rules[] = '</IfModule>';
		}

		if ( GSSO_Settings::get( 'browser_cache' ) ) {
			$rules[] = '# Correct types for modern fonts and images';
			$rules[] = '<IfModule mod_mime.c>';
			$rules[] = '  AddType font/woff2 .woff2';
			$rules[] = '  AddType font/woff .woff';
			$rules[] = '  AddType image/webp .webp';
			$rules[] = '  AddType image/avif .avif';
			$rules[] = '</IfModule>';
			$rules[] = '# Browser caching';
			$rules[] = '<IfModule mod_expires.c>';
			$rules[] = '  ExpiresActive On';
			$rules[] = '  ExpiresByType text/html "access plus 0 seconds"';
			$rules[] = '  ExpiresByType application/json "access plus 0 seconds"';
			$rules[] = '  ExpiresByType application/xml "access plus 0 seconds"';
			$rules[] = '  ExpiresByType text/xml "access plus 0 seconds"';
			$rules[] = '  ExpiresByType text/css "access plus 1 month"';
			$rules[] = '  ExpiresByType text/javascript "access plus 1 month"';
			$rules[] = '  ExpiresByType application/javascript "access plus 1 month"';
			$rules[] = '  ExpiresByType image/jpeg "access plus 1 year"';
			$rules[] = '  ExpiresByType image/png "access plus 1 year"';
			$rules[] = '  ExpiresByType image/gif "access plus 1 year"';
			$rules[] = '  ExpiresByType image/webp "access plus 1 year"';
			$rules[] = '  ExpiresByType image/avif "access plus 1 year"';
			$rules[] = '  ExpiresByType image/svg+xml "access plus 1 year"';
			$rules[] = '  ExpiresByType image/x-icon "access plus 1 year"';
			$rules[] = '  ExpiresByType image/vnd.microsoft.icon "access plus 1 year"';
			$rules[] = '  ExpiresByType video/mp4 "access plus 1 year"';
			$rules[] = '  ExpiresByType video/webm "access plus 1 year"';
			$rules[] = '  ExpiresByType font/woff2 "access plus 1 year"';
			$rules[] = '  ExpiresByType font/woff "access plus 1 year"';
			$rules[] = '  ExpiresByType font/ttf "access plus 1 year"';
			$rules[] = '  ExpiresByType font/otf "access plus 1 year"';
			$rules[] = '  ExpiresByType application/vnd.ms-fontobject "access plus 1 year"';
			$rules[] = '</IfModule>';
			$rules[] = '<IfModule mod_headers.c>';
			$rules[] = '  <FilesMatch "\.(woff2?|ttf|otf|eot|svg)$">';
			$rules[] = '    Header set Access-Control-Allow-Origin "*"';
			$rules[] = '  </FilesMatch>';
			$rules[] = '</IfModule>';
		}

		return $rules;
	}

	/** @return array{ok:bool,message:string} */
	public static function apply() {
		if ( ! self::supported() ) {
			return array( 'ok' => true, 'message' => '' ); // Nginx etc.: nothing to do.
		}
		$file = self::path();
		if ( file_exists( $file ) ? ! wp_is_writable( $file ) : ! wp_is_writable( dirname( $file ) ) ) {
			return array( 'ok' => false, 'message' => '.htaccess is not writable, so browser caching and GZIP rules could not be added.' );
		}

		$rules = self::rules();
		if ( empty( $rules ) ) {
			self::remove();
			return array( 'ok' => true, 'message' => '' );
		}
		$original = file_exists( $file ) ? (string) file_get_contents( $file ) : null;

		// Nothing changes? Skip the write and the health check.
		if ( null !== $original ) {
			if ( ! function_exists( 'extract_from_markers' ) ) {
				require_once ABSPATH . 'wp-admin/includes/misc.php';
			}
			if ( extract_from_markers( $file, self::MARKER ) === $rules ) {
				return array( 'ok' => true, 'message' => '' );
			}
		}

		if ( ! function_exists( 'insert_with_markers' ) ) {
			require_once ABSPATH . 'wp-admin/includes/misc.php';
		}

		return GSSO_Health::guarded(
			function () use ( $file, $rules ) {
				return insert_with_markers( $file, self::MARKER, $rules );
			},
			function () use ( $file, $original ) {
				if ( null === $original ) {
					wp_delete_file( $file );
				} else {
					@file_put_contents( $file, $original, LOCK_EX );
				}
			},
			'Browser caching / GZIP rules'
		);
	}

	public static function remove() {
		if ( ! self::supported() ) {
			return;
		}
		$file = self::path();
		if ( ! file_exists( $file ) || ! wp_is_writable( $file ) ) {
			return;
		}
		if ( ! function_exists( 'insert_with_markers' ) ) {
			require_once ABSPATH . 'wp-admin/includes/misc.php';
		}
		insert_with_markers( $file, self::MARKER, array() );
		// insert_with_markers leaves empty BEGIN/END lines; strip them for tidiness.
		$contents = (string) file_get_contents( $file );
		$clean    = preg_replace( '/\R?# BEGIN ' . preg_quote( self::MARKER, '/' ) . '.*?# END ' . preg_quote( self::MARKER, '/' ) . '\R?/s', "\n", $contents );
		if ( $clean && $clean !== $contents ) {
			@file_put_contents( $file, ltrim( $clean ), LOCK_EX );
		}
	}
}
