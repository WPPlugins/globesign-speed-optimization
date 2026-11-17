<?php
/**
 * CSS / JS file minification.
 *
 * Uses the battle-tested matthiasmullie/minify library. Every file is
 * processed independently. Combining is limited to stylesheets, is opt-in,
 * and only ever merges files that were already loading one after the other
 * with the same media, so the cascade order never changes. If anything looks
 * wrong, the original files are used.
 */

defined( 'ABSPATH' ) || exit;

class GSSO_Minifier {

	const FAIL_OPTION = 'gsso_minify_failures';

	private static $loaded = null;

	/** Load the bundled library only when needed, and never clash with another copy. */
	private static function load() {
		if ( null !== self::$loaded ) {
			return self::$loaded;
		}
		try {
			$base = GSSO_DIR . 'vendor/';
			$map  = array(
				'MatthiasMullie\\PathConverter\\ConverterInterface' => 'path-converter/src/ConverterInterface.php',
				'MatthiasMullie\\PathConverter\\Converter'          => 'path-converter/src/Converter.php',
				'MatthiasMullie\\PathConverter\\NoConverter'        => 'path-converter/src/NoConverter.php',
				'MatthiasMullie\\Minify\\Exception'                 => 'minify/src/Exception.php',
				'MatthiasMullie\\Minify\\Exceptions\\BasicException' => 'minify/src/Exceptions/BasicException.php',
				'MatthiasMullie\\Minify\\Exceptions\\FileImportException' => 'minify/src/Exceptions/FileImportException.php',
				'MatthiasMullie\\Minify\\Exceptions\\IOException'   => 'minify/src/Exceptions/IOException.php',
				'MatthiasMullie\\Minify\\Exceptions\\PatternMatchException' => 'minify/src/Exceptions/PatternMatchException.php',
				'MatthiasMullie\\Minify\\Minify'                    => 'minify/src/Minify.php',
				'MatthiasMullie\\Minify\\CSS'                       => 'minify/src/CSS.php',
				'MatthiasMullie\\Minify\\JS'                        => 'minify/src/JS.php',
			);
			foreach ( $map as $class => $file ) {
				if ( ! class_exists( $class, false ) && ! interface_exists( $class, false ) && file_exists( $base . $file ) ) {
					require_once $base . $file;
				}
			}
			self::$loaded = class_exists( 'MatthiasMullie\\Minify\\CSS' ) && class_exists( 'MatthiasMullie\\Minify\\JS' );
		} catch ( \Throwable $e ) {
			GSSO_Logger::error( 'Minify library could not load: ' . $e->getMessage() );
			self::$loaded = false;
		}
		return self::$loaded;
	}

	/**
	 * Map a URL to a local file inside the WordPress install.
	 * Returns '' for external, missing or suspicious files.
	 */
	public static function local_path( $url ) {
		$url = html_entity_decode( (string) $url );
		if ( 0 === strpos( $url, '//' ) ) {
			$url = ( is_ssl() ? 'https:' : 'http:' ) . $url;
		}
		$url_host  = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$site_host = strtolower( (string) wp_parse_url( site_url(), PHP_URL_HOST ) );
		$home_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );

		if ( '' !== $url_host && $url_host !== $site_host && $url_host !== $home_host ) {
			return ''; // External / CDN file.
		}

		$path      = rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		$site_path = (string) wp_parse_url( site_url(), PHP_URL_PATH );
		if ( '' !== $site_path && 0 === strpos( $path, $site_path ) ) {
			$path = substr( $path, strlen( $site_path ) );
		}

		$candidates = array( ABSPATH . ltrim( $path, '/' ) );
		// wp-content may live outside ABSPATH.
		$content_path = (string) wp_parse_url( content_url(), PHP_URL_PATH );
		if ( $content_path && 0 === strpos( rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) ), $content_path ) ) {
			$candidates[] = WP_CONTENT_DIR . substr( rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) ), strlen( $content_path ) );
		}

		foreach ( $candidates as $candidate ) {
			$real = realpath( $candidate );
			if ( ! $real || ! is_file( $real ) ) {
				continue;
			}
			$roots = array_filter( array( realpath( ABSPATH ), realpath( WP_CONTENT_DIR ) ) );
			foreach ( $roots as $root ) {
				if ( 0 === strpos( $real, $root . DIRECTORY_SEPARATOR ) ) {
					return $real;
				}
			}
		}
		return '';
	}

	/**
	 * Return the URL of a minified copy of $url, or '' to keep the original.
	 *
	 * @param string $url  Original asset URL.
	 * @param string $type 'css' or 'js'.
	 */
	public static function minified_url( $url, $type ) {
		$file = self::local_path( $url );
		if ( ! $file ) {
			return '';
		}
		$ext = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
		if ( $ext !== $type || preg_match( '/[.\-]min\.(css|js)$/i', $file ) ) {
			return ''; // Wrong type, or already minified - nothing to gain.
		}
		$size = (int) @filesize( $file );
		// Theme stylesheets can be large (1-2 MB); scripts that big are usually bundles best left alone.
		if ( $size < 1 || $size > ( 'css' === $type ? 3145728 : 1048576 ) ) {
			return '';
		}

		$swap     = 'css' === $type && GSSO_Settings::get( 'font_display_swap' ) ? '|fd' : '';
		$key      = md5( $file . '|' . filemtime( $file ) . '|' . $size . '|' . GSSO_VERSION . $swap );
		$failures = get_option( self::FAIL_OPTION, array() );
		if ( isset( $failures[ $key ] ) ) {
			return '';
		}

		$name   = sanitize_file_name( pathinfo( $file, PATHINFO_FILENAME ) );
		$name   = substr( $name, 0, 40 ) . '-' . substr( $key, 0, 12 ) . '.' . $type;
		$target = GSSO_CACHE_DIR . '/assets/' . $type . '/' . $name;
		$public = GSSO_CACHE_URL . '/assets/' . $type . '/' . $name;

		if ( is_file( $target ) ) {
			// Mark as in use so daily pruning never removes a file a cached page needs.
			if ( time() - (int) @filemtime( $target ) > DAY_IN_SECONDS ) {
				@touch( $target ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch -- Own minified file in wp-content/cache/gsso; marks it as in use.
			}
			return $public;
		}

		$output = self::minify_file( $file, $target, $type );
		if ( '' === $output ) {
			$failures         = is_array( $failures ) ? $failures : array();
			$failures[ $key ] = time();
			update_option( self::FAIL_OPTION, array_slice( $failures, -500, null, true ), false );
			return '';
		}

		return GSSO_Filesystem::write( $target, $output ) ? $public : '';
	}

	/**
	 * Can this stylesheet join a combined file? Local .css under 1 MB, no
	 * @import, balanced braces. A file that can't is left as its own link and
	 * simply splits the group around it.
	 */
	public static function can_combine( $url ) {
		static $seen = array();
		if ( isset( $seen[ $url ] ) ) {
			return $seen[ $url ];
		}
		$ok   = false;
		$file = self::local_path( $url );
		if ( $file && 'css' === strtolower( pathinfo( $file, PATHINFO_EXTENSION ) ) ) {
			$size = (int) @filesize( $file );
			if ( $size > 0 && $size <= 1048576 ) {
				$css = (string) file_get_contents( $file );
				$ok  = ! preg_match( '/@import\s/i', $css ) && substr_count( $css, '{' ) === substr_count( $css, '}' );
			}
		}
		$seen[ $url ] = $ok;
		return $ok;
	}

	/**
	 * Return the URL of one minified file combining $urls in order, or '' to
	 * keep the originals. All files must be local CSS without @import.
	 *
	 * @param string[] $urls Stylesheet URLs, in page order.
	 */
	public static function combined_url( array $urls ) {
		$files = array();
		$total = 0;
		$sig   = '';
		foreach ( $urls as $url ) {
			$file = self::local_path( $url );
			if ( ! $file || 'css' !== strtolower( pathinfo( $file, PATHINFO_EXTENSION ) ) ) {
				return '';
			}
			$size   = (int) @filesize( $file );
			$total += $size;
			$files[] = $file;
			$sig    .= $file . '|' . filemtime( $file ) . '|' . $size . ';';
		}
		if ( count( $files ) < 2 || $total < 1 || $total > 3145728 ) {
			return '';
		}

		$swap     = GSSO_Settings::get( 'font_display_swap' ) ? '|fd' : '';
		$key      = md5( 'combine|' . $sig . GSSO_VERSION . $swap );
		$failures = get_option( self::FAIL_OPTION, array() );
		if ( isset( $failures[ $key ] ) ) {
			return '';
		}

		// ".min" in the name keeps the per-file minifier from processing it again.
		$name   = 'combined-' . substr( $key, 0, 16 ) . '.min.css';
		$target = GSSO_CACHE_DIR . '/assets/css/' . $name;
		$public = GSSO_CACHE_URL . '/assets/css/' . $name;

		if ( is_file( $target ) ) {
			if ( time() - (int) @filemtime( $target ) > DAY_IN_SECONDS ) {
				@touch( $target ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch -- Own combined file in wp-content/cache/gsso; marks it as in use.
			}
			return $public;
		}

		$output = self::combine_files( $files, $target, $total );
		if ( '' === $output ) {
			$failures         = is_array( $failures ) ? $failures : array();
			$failures[ $key ] = time();
			update_option( self::FAIL_OPTION, array_slice( $failures, -500, null, true ), false );
			return '';
		}
		return GSSO_Filesystem::write( $target, $output ) ? $public : '';
	}

	/** @return string combined, minified CSS, or '' on failure / suspicious output. */
	private static function combine_files( array $files, $target, $total ) {
		if ( ! self::load() ) {
			return '';
		}
		$braces = 0;
		foreach ( $files as $file ) {
			$css = (string) file_get_contents( $file );
			// @import must come first in a stylesheet, so a file using it cannot be merged safely.
			if ( preg_match( '/@import\s/i', $css ) ) {
				return '';
			}
			$braces += substr_count( $css, '{' ) - substr_count( $css, '}' );
		}
		if ( 0 !== $braces ) {
			return ''; // A source file is already broken; don't let it affect the others.
		}
		try {
			$minifier = new \MatthiasMullie\Minify\CSS();
			$minifier->setMaxImportSize( 0 );
			$minifier->setImportExtensions( array() );
			foreach ( $files as $file ) {
				$minifier->add( $file ); // Each file keeps its own path for url() rewriting.
			}
			GSSO_Filesystem::mkdir( dirname( $target ) );
			$out = $minifier->minify( $target );
			wp_delete_file( $target );
		} catch ( \Throwable $e ) {
			GSSO_Logger::error( 'Combining stylesheets failed: ' . $e->getMessage() );
			return '';
		}

		// Only one @charset is allowed, at the very start; WordPress sites are UTF-8.
		$out = trim( (string) preg_replace( '/@charset\s+[^;]+;/i', '', (string) $out ) );
		if ( '' === $out || ( $total > 2048 && strlen( $out ) < $total * 0.15 ) || substr_count( $out, '{' ) !== substr_count( $out, '}' ) ) {
			GSSO_Logger::error( 'Combined stylesheet looked wrong, original files kept.' );
			return '';
		}
		if ( GSSO_Settings::get( 'font_display_swap' ) ) {
			$out = self::font_display_swap( $out );
		}
		return $out;
	}

	/** @return string minified code, or '' on failure / suspicious output. */
	private static function minify_file( $file, $target, $type ) {
		if ( ! self::load() ) {
			return '';
		}
		$original = (string) file_get_contents( $file );
		try {
			if ( 'css' === $type ) {
				$minifier = new \MatthiasMullie\Minify\CSS();
				$minifier->setMaxImportSize( 0 );      // Never inline images as data URIs.
				$minifier->setImportExtensions( array() );
				$minifier->add( $file );
				// Passing the target path makes relative url() references get rewritten correctly.
				GSSO_Filesystem::mkdir( dirname( $target ) );
				$out = $minifier->minify( $target );
				wp_delete_file( $target ); // minify() writes the file; we write it ourselves atomically.
			} else {
				$minifier = new \MatthiasMullie\Minify\JS();
				$minifier->add( $original );
				$out = $minifier->minify();
			}
		} catch ( \Throwable $e ) {
			GSSO_Logger::error( sprintf( 'Minify failed for %s: %s', basename( $file ), $e->getMessage() ) );
			return '';
		}

		$out = trim( (string) $out );

		// Sanity checks: empty output, or an implausibly large reduction, means
		// something went wrong. Keep the original.
		if ( '' === $out ) {
			return '';
		}
		if ( strlen( $original ) > 2048 && strlen( $out ) < strlen( $original ) * 0.15 ) {
			GSSO_Logger::error( sprintf( 'Minified %s looked wrong (too small), original kept.', basename( $file ) ) );
			return '';
		}
		if ( 'css' === $type && substr_count( $out, '{' ) !== substr_count( $out, '}' ) ) {
			GSSO_Logger::error( sprintf( 'Minified %s had unbalanced braces, original kept.', basename( $file ) ) );
			return '';
		}

		if ( 'js' === $type ) {
			$out = self::js_restore_empty_bodies( $out );
		}

		if ( 'css' === $type && GSSO_Settings::get( 'font_display_swap' ) ) {
			$out = self::font_display_swap( $out );
		}

		if ( 'js' === $type ) {
			// Guarantee statement termination and preserve the source for debugging.
			$out = "/* GSSO minified: " . basename( $file ) . " */\n" . $out . "\n;";
		}

		return $out;
	}

	/**
	 * Add font-display:swap to @font-face rules that don't set font-display,
	 * so text and icons don't stay invisible while fonts download.
	 */
	public static function font_display_swap( $css ) {
		if ( false === stripos( $css, '@font-face' ) ) {
			return $css;
		}
		$out = preg_replace_callback(
			'/@font-face\s*\{([^{}]*)\}/i',
			function ( $m ) {
				if ( false !== stripos( $m[1], 'font-display' ) ) {
					return $m[0];
				}
				$body = rtrim( $m[1] );
				$sep  = ( '' === $body || ';' === substr( $body, -1 ) ) ? '' : ';';
				return '@font-face{' . $body . $sep . 'font-display:swap}';
			},
			$css
		);
		return is_string( $out ) ? $out : $css;
	}

	public static function clear_failures() {
		delete_option( self::FAIL_OPTION );
	}

	/* ---------- JavaScript safety pass ---------- */

	/**
	 * The minifier drops the ";" in front of "}". When that ";" was the empty
	 * body of an if/for/while, as in  if ( x.on( 'click', function () { ... } ) ) ;
	 * the result "if(...)}" is a syntax error and the browser rejects the whole
	 * file. This pass finds every if/for/while condition and puts the ";" back
	 * when no statement follows it. Strings, template literals, comments and
	 * regular expressions are skipped so their contents are never touched.
	 */
	public static function js_restore_empty_bodies( $js ) {
		$len    = strlen( $js );
		$out    = '';
		$i      = 0;
		$prev   = ''; // Last significant character emitted (for regex detection).
		$word   = ''; // Last identifier/keyword emitted.
		while ( $i < $len ) {
			$c = $js[ $i ];

			$skip = self::js_skip_literal( $js, $i, $len, $prev, $word );
			if ( $skip > $i ) {
				$out .= substr( $js, $i, $skip - $i );
				$prev = $js[ $skip - 1 ];
				$word = '';
				$i    = $skip;
				continue;
			}

			// Keyword if / for / while that starts a condition.
			if ( ( 'i' === $c || 'f' === $c || 'w' === $c ) && ! self::js_is_ident_char( $i > 0 ? $js[ $i - 1 ] : '' ) && ( $i === 0 || '.' !== $js[ $i - 1 ] ) ) {
				foreach ( array( 'if', 'for', 'while' ) as $kw ) {
					$kl = strlen( $kw );
					if ( substr( $js, $i, $kl ) !== $kw || self::js_is_ident_char( $i + $kl < $len ? $js[ $i + $kl ] : '' ) ) {
						continue;
					}
					$j = $i + $kl;
					while ( $j < $len && ctype_space( $js[ $j ] ) ) {
						$j++;
					}
					if ( $j >= $len || '(' !== $js[ $j ] ) {
						break;
					}
					$close = self::js_match_paren( $js, $j, $len );
					if ( $close < 0 ) {
						break; // Unbalanced: leave the code exactly as it is.
					}
					$k = $close + 1;
					while ( $k < $len && ctype_space( $js[ $k ] ) ) {
						$k++;
					}
					// A condition must be followed by a statement. "}" , ")" or the
					// end of the code means its empty ";" body was stripped.
					$out .= substr( $js, $i, $close + 1 - $i );
					if ( $k >= $len || '}' === $js[ $k ] || ')' === $js[ $k ] ) {
						$out .= ';';
					}
					$prev = ')';
					$word = '';
					$i    = $close + 1;
					continue 2;
				}
			}

			$out .= $c;
			if ( ! ctype_space( $c ) ) {
				if ( self::js_is_ident_char( $c ) ) {
					$word = ( self::js_is_ident_char( $prev ) ? $word : '' ) . $c;
				} else {
					$word = '';
				}
				$prev = $c;
			}
			$i++;
		}
		return $out;
	}

	private static function js_is_ident_char( $c ) {
		return '' !== $c && ( ctype_alnum( $c ) || '_' === $c || '$' === $c || ord( $c ) > 127 );
	}

	/**
	 * If a string, template literal, comment or regular expression starts at $i,
	 * return the index just after it; otherwise return $i.
	 */
	private static function js_skip_literal( $js, $i, $len, $prev, $word ) {
		$c = $js[ $i ];
		if ( '"' === $c || "'" === $c || '`' === $c ) {
			for ( $j = $i + 1; $j < $len; $j++ ) {
				if ( '\\' === $js[ $j ] ) {
					$j++;
					continue;
				}
				if ( $js[ $j ] === $c ) {
					return $j + 1;
				}
			}
			return $len;
		}
		if ( '/' === $c && $i + 1 < $len ) {
			$n = $js[ $i + 1 ];
			if ( '*' === $n ) {
				$end = strpos( $js, '*/', $i + 2 );
				return false === $end ? $len : $end + 2;
			}
			if ( '/' === $n ) {
				$end = strpos( $js, "\n", $i + 2 );
				return false === $end ? $len : $end;
			}
			// Regular expression literal (rather than division)?
			$regex_prev = '' === $prev || false !== strpos( '(,=:[!&|?{};+-*%<>~^', $prev );
			$regex_word = in_array( $word, array( 'return', 'typeof', 'case', 'do', 'else', 'in', 'of', 'void', 'delete', 'throw', 'new' ), true );
			if ( $regex_prev || $regex_word ) {
				$class = false;
				for ( $j = $i + 1; $j < $len; $j++ ) {
					$d = $js[ $j ];
					if ( '\\' === $d ) {
						$j++;
						continue;
					}
					if ( "\n" === $d ) {
						return $i; // Not a regex after all.
					}
					if ( '[' === $d ) {
						$class = true;
					} elseif ( ']' === $d ) {
						$class = false;
					} elseif ( '/' === $d && ! $class ) {
						$j++;
						while ( $j < $len && ctype_alpha( $js[ $j ] ) ) {
							$j++; // Flags.
						}
						return $j;
					}
				}
			}
		}
		return $i;
	}

	/** Index of the ")" matching the "(" at $open, or -1. */
	private static function js_match_paren( $js, $open, $len ) {
		$depth = 0;
		$prev  = '';
		$word  = '';
		for ( $i = $open; $i < $len; ) {
			$skip = self::js_skip_literal( $js, $i, $len, $prev, $word );
			if ( $skip > $i ) {
				$prev = $js[ $skip - 1 ];
				$word = '';
				$i    = $skip;
				continue;
			}
			$c = $js[ $i ];
			if ( '(' === $c ) {
				$depth++;
			} elseif ( ')' === $c ) {
				$depth--;
				if ( 0 === $depth ) {
					return $i;
				}
			}
			if ( ! ctype_space( $c ) ) {
				$word = self::js_is_ident_char( $c ) ? ( self::js_is_ident_char( $prev ) ? $word : '' ) . $c : '';
				$prev = $c;
			}
			$i++;
		}
		return -1;
	}
}
