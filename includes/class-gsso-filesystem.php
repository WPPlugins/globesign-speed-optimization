<?php
/**
 * File helpers. All destructive operations are confined to the plugin's own
 * cache directories so a bad path can never delete anything else.
 */

defined( 'ABSPATH' ) || exit;

class GSSO_Filesystem {

	/**
	 * Write a file atomically (temp file + rename) so visitors never get a
	 * half-written cache file.
	 */
	public static function write( $file, $contents ) {
		$dir = dirname( $file );
		if ( ! self::mkdir( $dir ) ) {
			return false;
		}
		$tmp = $file . '.' . uniqid( 'tmp', true );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		if ( false === @file_put_contents( $tmp, $contents, LOCK_EX ) ) {
			return false;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Atomic replace of our own cache file. WP_Filesystem may need FTP credentials and is not loaded on front-end requests; cache files must be written/removed directly and atomically inside the plugin's own cache folder.
		if ( ! @rename( $tmp, $file ) ) {
			wp_delete_file( $tmp );
			return false;
		}
		@chmod( $file, 0644 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Own cache file, see write().
		return true;
	}

	public static function mkdir( $dir ) {
		if ( is_dir( $dir ) ) {
			return true;
		}
		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		self::protect_dir( $dir );
		return true;
	}

	/** Drop an index.html so directories are never listable. */
	private static function protect_dir( $dir ) {
		$index = trailingslashit( $dir ) . 'index.html';
		if ( ! file_exists( $index ) ) {
			@file_put_contents( $index, '' );
		}
	}

	/** Is $path inside one of our own directories? */
	public static function is_ours( $path ) {
		$real = realpath( $path );
		if ( false === $real ) {
			return false;
		}
		foreach ( array( GSSO_CACHE_DIR, GSSO_CONFIG_DIR, GSSO_LEGACY_CONFIG_DIR ) as $base ) {
			$base_real = realpath( $base );
			if ( $base_real && ( $real === $base_real || 0 === strpos( $real, $base_real . DIRECTORY_SEPARATOR ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Recursively delete a directory, but only if it lives inside our cache dirs.
	 */
	public static function rrmdir( $dir, $keep_root = false ) {
		if ( ! is_dir( $dir ) || ! self::is_ours( $dir ) ) {
			return false;
		}
		$items = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $items as $item ) {
			if ( $item->isDir() && ! $item->isLink() ) {
				@rmdir( $item->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Removing our own cache folders only.
			} else {
				wp_delete_file( $item->getPathname() );
			}
		}
		if ( ! $keep_root ) {
			@rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Removing our own cache folder only.
		}
		return true;
	}

	/** @return array{files:int,size:int} */
	public static function stats( $dir ) {
		$files = 0;
		$size  = 0;
		if ( is_dir( $dir ) ) {
			try {
				$items = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
				foreach ( $items as $item ) {
					// Skip the empty index.html files that protect directories from listing.
					if ( $item->isFile() && $item->getSize() > 0 ) {
						$files++;
						$size += $item->getSize();
					}
				}
			} catch ( Exception $e ) {
				// Unreadable dir - just report zero.
			}
		}
		return array( 'files' => $files, 'size' => $size );
	}
}
