<?php
/**
 * Text files the site serves at its root (RankWeb → Settings → Search engines and crawlers), such as security.txt,
 * .well-known/security.txt, humans.txt or ai-context.txt. Pure functions, no WordPress, so the rules can be tested alone.
 *
 * In the settings field each file starts with a line "=== name.txt"; the lines after it, up to the next such line, are
 * the file. robots.txt and llms.txt are left out: their own modules build them.
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Text files. */
final class RankWeb_Text_Files {

	/** The line that starts a file in the settings field. */
	const MARK = '===';

	/** Largest file kept, in bytes. */
	const MAX_BYTES = 65536;

	/** Most files kept. */
	const MAX_FILES = 20;

	/** Names other modules or WordPress answer for. */
	const RESERVED = array( 'robots.txt', 'llms.txt', 'llms-full.txt', 'wp-config.txt' );

	/**
	 * A file name as stored, or '' when it may not be used: lower case, at the root or in .well-known/, letters, digits,
	 * dots, dashes and underscores, ending in .txt.
	 *
	 * @param string $name The name as typed, with or without a leading slash.
	 */
	public static function name( string $name ): string {
		$n = strtolower( ltrim( trim( $name ), '/' ) );
		if ( ! preg_match( '#^(?:\.well-known/)?[a-z0-9][a-z0-9._-]{0,80}\.txt$#', $n ) || false !== strpos( $n, '..' ) ) {
			return '';
		}
		return in_array( $n, self::RESERVED, true ) ? '' : $n;
	}

	/**
	 * One file's text, cleaned: UTF-8, line ends as \n, no control characters but tabs, no trailing blank lines, at most
	 * MAX_BYTES.
	 *
	 * @param string $text The text.
	 */
	public static function body( string $text ): string {
		$t = str_replace( array( "\r\n", "\r" ), "\n", $text );
		$t = (string) preg_replace( '/[\x00-\x08\x0B-\x1F\x7F]/', '', $t );
		if ( function_exists( 'mb_check_encoding' ) && ! mb_check_encoding( $t, 'UTF-8' ) ) {
			$t = (string) mb_convert_encoding( $t, 'UTF-8', 'UTF-8' );
		}
		$t = rtrim( $t );
		if ( strlen( $t ) > self::MAX_BYTES ) {
			$t = substr( $t, 0, self::MAX_BYTES );
			if ( function_exists( 'mb_convert_encoding' ) ) {
				$t = (string) mb_convert_encoding( $t, 'UTF-8', 'UTF-8' ); // a character cut in half is dropped
			}
		}
		return '' === $t ? '' : $t . "\n";
	}

	/**
	 * The settings field as files: name => text. Bad names, empty files and repeats (the first one stays) are left out.
	 *
	 * @param string $text The field.
	 * @return array<string,string>
	 */
	public static function parse( string $text ): array {
		$out  = array();
		$name = null;
		$buf  = array();
		$keep = static function () use ( &$out, &$name, &$buf ) {
			if ( null !== $name && '' !== $name && ! isset( $out[ $name ] ) && count( $out ) < self::MAX_FILES ) {
				$body = self::body( implode( "\n", $buf ) );
				if ( '' !== $body ) {
					$out[ $name ] = $body;
				}
			}
			$buf = array();
		};
		foreach ( preg_split( '/\r\n|\r|\n/', $text ) as $line ) {
			if ( 0 === strpos( ltrim( $line ), self::MARK ) ) {
				$keep();
				$name = self::name( trim( substr( ltrim( $line ), strlen( self::MARK ) ), " \t=" ) );
				continue;
			}
			if ( null !== $name ) {
				$buf[] = $line;
			}
		}
		$keep();
		return $out;
	}

	/**
	 * Stored files back to the settings field.
	 *
	 * @param array $files name => text.
	 */
	public static function to_text( array $files ): string {
		$parts = array();
		foreach ( self::clean( $files ) as $name => $body ) {
			$parts[] = self::MARK . ' ' . $name . "\n" . rtrim( $body );
		}
		return implode( "\n\n", $parts );
	}

	/**
	 * Stored files cleaned again (names and texts), for values read back from the database.
	 *
	 * @param mixed $files name => text.
	 * @return array<string,string>
	 */
	public static function clean( $files ): array {
		$out = array();
		foreach ( (array) $files as $name => $body ) {
			$n = self::name( (string) $name );
			$b = is_string( $body ) ? self::body( $body ) : '';
			if ( '' !== $n && '' !== $b && ! isset( $out[ $n ] ) && count( $out ) < self::MAX_FILES ) {
				$out[ $n ] = $b;
			}
		}
		return $out;
	}

	/**
	 * The file a request asks for, or null.
	 *
	 * @param string $path  The request path (no query).
	 * @param string $base  The site's own path ('/' at the root, '/blog/' for a site in a folder).
	 * @param array  $files name => text.
	 */
	public static function match( string $path, string $base, array $files ): ?string {
		$base = '/' . trim( $base, '/' );
		$base = '/' === $base ? '/' : $base . '/';
		if ( 0 !== strpos( $path, $base ) ) {
			return null;
		}
		$rest = substr( $path, strlen( $base ) );
		$name = self::name( $rest );
		if ( '' === $name || $rest !== $name ) {
			return null; // only the exact lower-case address
		}
		return $files[ $name ] ?? null;
	}
}
