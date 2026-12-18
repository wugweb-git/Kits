<?php
/**
 * PHP error-log reader for the Server tab's PHP errors column: finds the site's PHP error logs (Hostinger's per-domain
 * log, ini error_log, debug.log, error_log files), reads the end of each line by line, and keeps counts bounded.
 * Carried over from the earlier Kits Core error count so InsightWeb reads the logs on its own, with no other plugin.
 * Override the paths with the constant INSIGHTWEB_PHP_ERROR_LOG (a file or a folder) or the filter
 * insightweb_php_error_log_paths.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_ERRLOG_SAMPLES = 5;
const INSIGHTWEB_ERRLOG_KEYS    = 500; // distinct samples tracked while counting, per kind (memory bound)

/** The site root's parents: the domain folder (…/domains/example.com) and the account's home folder. */
function insightweb_errlog_dirs() {
	$root   = untrailingslashit( ABSPATH );
	$domain = dirname( $root );
	$home   = dirname( dirname( $domain ) );
	return array( 'root' => $root, 'domain' => $domain, 'home' => $home );
}

/**
 * PHP error-log candidates (files or folders). Every readable one is read (the same file only once).
 *
 * @return string[]
 */
function insightweb_errlog_php_candidates() {
	$d   = insightweb_errlog_dirs();
	$out = array();
	if ( defined( 'INSIGHTWEB_PHP_ERROR_LOG' ) && INSIGHTWEB_PHP_ERROR_LOG ) {
		$out[] = (string) INSIGHTWEB_PHP_ERROR_LOG;
	}
	$ini = (string) ini_get( 'error_log' );
	if ( '' !== $ini && 'syslog' !== $ini ) {
		$out[] = $ini;
	}
	if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
		$out[] = is_string( WP_DEBUG_LOG ) ? WP_DEBUG_LOG : WP_CONTENT_DIR . '/debug.log';
	}
	$out[] = WP_CONTENT_DIR . '/debug.log';
	$out[] = $d['root'] . '/error_log';
	$out[] = $d['root'] . '/wp-admin/error_log';
	$host  = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	if ( '' !== $host ) {
		$out[] = $d['home'] . '/.logs/error_log_' . str_replace( array( '.', '-' ), '_', $host ); // Hostinger's log for this domain only (the folder holds every domain's)
	}
	return array_values( array_unique( (array) apply_filters( 'insightweb_php_error_log_paths', $out ) ) );
}

/**
 * Whether PHP may open the path at all (open_basedir), so a check never raises a warning.
 *
 * @param string $path File or folder.
 * @return bool
 */
function insightweb_errlog_allowed( $path ) {
	$base = (string) ini_get( 'open_basedir' );
	if ( '' === $base ) {
		return true;
	}
	foreach ( explode( PATH_SEPARATOR, $base ) as $b ) {
		$b = rtrim( $b, '/' );
		if ( '' !== $b && ( $path === $b || 0 === strpos( $path, $b . '/' ) ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Turn candidates into log files: every readable file, and in a folder the files with "error" in the name.
 *
 * @param string[] $candidates Files or folders.
 * @return array{files:string[],tried:array<string,string>,unreadable:bool}
 */
function insightweb_errlog_resolve( array $candidates ) {
	$files      = array();
	$tried      = array();
	$unreadable = false;
	foreach ( $candidates as $c ) {
		$c = (string) $c;
		if ( ! insightweb_errlog_allowed( $c ) || ! file_exists( $c ) ) {
			$tried[ $c ] = 'not found';
			continue;
		}
		$found = array();
		if ( is_dir( $c ) ) {
			$names = is_readable( $c ) ? (array) scandir( $c ) : array();
			foreach ( $names as $n ) {
				$p     = $c . '/' . $n;
				$error = false !== stripos( (string) $n, 'error' );
				if ( '.' === $n[0] || ! is_file( $p ) || ! $error ) {
					continue;
				}
				if ( is_readable( $p ) ) {
					$found[] = $p;
				} else {
					$unreadable = true;
				}
			}
			$tried[ $c ] = $found ? 'folder: ' . count( $found ) . ' file(s)' : ( is_readable( $c ) ? 'folder: no matching files' : 'folder not readable' );
			$unreadable  = $unreadable || ! is_readable( $c );
		} elseif ( is_readable( $c ) ) {
			$found[]     = $c;
			$tried[ $c ] = 'found';
		} else {
			$tried[ $c ] = 'not readable';
			$unreadable  = true;
		}
		foreach ( $found as $f ) {
			$real           = (string) realpath( $f );
			$files[ $real ] = $f;
		}
	}
	return array( 'files' => array_values( $files ), 'tried' => $tried, 'unreadable' => $unreadable );
}

/**
 * Call $cb for every line of a log: the last $tail bytes of a plain file, or all of a .gz file (streamed).
 *
 * @param string   $file Path.
 * @param callable $cb   function( string $line ).
 * @return array{lines:int,cut:bool} Lines read; cut = the start of the file was skipped.
 */
function insightweb_errlog_each_line( $file, callable $cb ) {
	$lines = 0;
	$cut   = false;
	// phpcs:disable WordPress.WP.AlternativeFunctions -- reads server log files line by line; WP_Filesystem cannot stream or seek
	if ( '.gz' === substr( $file, -3 ) ) {
		$h = function_exists( 'gzopen' ) ? gzopen( $file, 'rb' ) : false;
		if ( ! $h ) {
			return array( 'lines' => 0, 'cut' => false );
		}
		while ( ! gzeof( $h ) ) {
			$line = gzgets( $h, 65536 );
			if ( false === $line ) {
				break;
			}
			++$lines;
			$cb( $line );
		}
		gzclose( $h );
		return array( 'lines' => $lines, 'cut' => false );
	}
	$h = fopen( $file, 'rb' );
	if ( ! $h ) {
		return array( 'lines' => 0, 'cut' => false );
	}
	$tail = max( 1048576, (int) apply_filters( 'insightweb_php_error_log_tail_bytes', 32 * 1048576 ) );
	$size = (int) filesize( $file );
	if ( $size > $tail ) {
		fseek( $h, $size - $tail );
		fgets( $h, 65536 ); // drop the partial first line
		$cut = true;
	}
	while ( false !== ( $line = fgets( $h, 65536 ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- standard read loop
		++$lines;
		$cb( $line );
	}
	fclose( $h );
	// phpcs:enable WordPress.WP.AlternativeFunctions
	return array( 'lines' => $lines, 'cut' => $cut );
}

/**
 * Add one to a sample's count, keeping the number of distinct samples bounded.
 *
 * @param array  $samples Sample => count (changed in place).
 * @param string $key     Sample.
 */
function insightweb_errlog_tally( array &$samples, $key ) {
	if ( isset( $samples[ $key ] ) ) {
		++$samples[ $key ];
	} elseif ( count( $samples ) < INSIGHTWEB_ERRLOG_KEYS ) {
		$samples[ $key ] = 1;
	}
}

/**
 * The most frequent samples.
 *
 * @param array $samples Sample => count.
 * @return array Sample => count.
 */
function insightweb_errlog_top( array $samples ) {
	arsort( $samples );
	return array_slice( $samples, 0, INSIGHTWEB_ERRLOG_SAMPLES, true );
}

/**
 * A fatal-error message for display: site paths made relative, single line, at most 200 characters.
 *
 * @param string $msg Message from the log.
 * @return string
 */
function insightweb_errlog_clean_message( $msg ) {
	$root = trailingslashit( insightweb_errlog_dirs()['root'] );
	$real = realpath( $root );
	$msg  = str_replace( array( $root, $real ? trailingslashit( $real ) : $root ), '', (string) $msg );
	$msg  = trim( preg_replace( '/\s+/', ' ', $msg ) );
	return mb_strlen( $msg ) > 200 ? mb_substr( $msg, 0, 199 ) . '…' : $msg;
}
