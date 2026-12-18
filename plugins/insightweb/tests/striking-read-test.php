<?php
/**
 * The daily recommendations read only the search terms the striking rule can use, so a large site does not load every
 * term in striking distance into memory (audit B1-G4). The screens' read is unchanged.
 *
 * 1. The eligible set is the same: the terms the striking rule keeps are the same, in the same order, from the narrowed
 *    read as from the full read (checked on SQLite with the rule's own skips).
 * 2. The narrowed read returns no term the rule would skip, and it returns fewer rows than the full read when some are skipped.
 *
 * Plain PHP with stand-ins for WordPress; SQLite through PDO stands in for the database.
 * Usage: php plugins/insightweb/tests/striking-read-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
function __( $s ) { return $s; }
function apply_filters( $t, $v ) { return $v; }
function insightweb_si_table( $t ) { return 'kw'; }
function insightweb_si_ready() { return true; }
function add_action() {}
function add_filter() {}
if ( ! defined( 'INSIGHTWEB_REC_SCAN' ) ) {
	define( 'INSIGHTWEB_REC_SCAN', 500 ); // the screens' scan limit (stand-in)
}
require_once dirname( __DIR__ ) . '/includes/functions/recommendations.php';
class FakeWpdb {
	public $pdo;
	public function __construct( PDO $pdo ) { $this->pdo = $pdo; }
	public function prepare( $query, ...$args ) {
		$i = 0;
		return preg_replace_callback(
			'/%[sdi]/',
			function ( $m ) use ( &$i, $args ) {
				$v = $args[ $i++ ];
				if ( '%i' === $m[0] ) {
					return '"' . $v . '"';
				}
				return is_string( $v ) ? $this->pdo->quote( $v ) : (string) (int) $v;
			},
			$query
		);
	}
	public function get_results( $sql ) {
		return $this->pdo->query( $sql )->fetchAll( PDO::FETCH_OBJ );
	}
}

$pdo = new PDO( 'sqlite::memory:' );
$pdo->exec( 'CREATE TABLE kw (label TEXT, impr28 INTEGER, clicks28 INTEGER, pos28 REAL, roles INTEGER, dismissed INTEGER)' );
$seed = array(
	array( 'a', 300, 4, 9.5, 0, 0 ),     // eligible
	array( 'b', 49, 1, 9.0, 0, 0 ),      // under 50 impressions
	array( 'c', 500, 9, 5.0, 0, 0 ),     // above striking distance
	array( 'd', 120, 2, 21.0, 0, 0 ),    // below striking distance
	array( 'e', 80, 3, 12.0, 0, 1 ),     // dismissed
	array( 'f', 90, 3, 14.0, 128, 0 ),   // excluded role
	array( 'g', 75, 2, 18.0, 1, NULL ),  // eligible (NULL dismissed counts as not dismissed)
	array( 'h', 60, 1, NULL, 0, 0 ),     // no position
	array( 'i', 200, 7, 8.0, NULL, NULL ), // eligible (NULL roles and dismissed)
	array( 'j', 55, 1, 8.0, 0, 0 ),      // eligible at the edge
);
$ins = $pdo->prepare( 'INSERT INTO kw VALUES (?,?,?,?,?,?)' );
foreach ( $seed as $row ) {
	$ins->execute( $row );
}
$GLOBALS['wpdb'] = new FakeWpdb( $pdo );

$fail = 0;
$t    = function ( bool $ok, string $what ) use ( &$fail ): void {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$fail;
	}
};

// The rule's own skips, as insightweb_rec_build() applies them to each term.
$eligible = static function ( array $rows, int $from, int $to, int $min, int $exclude ): array {
	$out = array();
	foreach ( $rows as $k ) {
		$pos = isset( $k['pos'] ) && null !== $k['pos'] ? (float) $k['pos'] : null;
		if ( null === $pos || $pos < $from || $pos > $to || (int) $k['impr'] < $min || ! empty( $k['dismissed'] ) || ( (int) ( $k['roles'] ?? 0 ) & $exclude ) ) {
			continue;
		}
		$out[] = $k['label'];
	}
	return $out;
};

$full   = insightweb_rec_keyword_rows( 8, 20, 0 );
$narrow = insightweb_rec_keyword_rows( 8, 20, 50 );
$t( count( $full ) > count( $narrow ), 'the narrowed read returns fewer rows than the full read' );
$t( $eligible( $full, 8, 20, 50, 128 ) === $eligible( $narrow, 8, 20, 50, 128 ), 'the eligible terms, in order, are the same from both reads' );
$t( count( $narrow ) === count( $eligible( $narrow, 8, 20, 50, 128 ) ), 'the narrowed read returns no term the rule would skip' );
$t( array( 'a', 'i', 'g', 'j' ) === $eligible( $narrow, 8, 20, 50, 128 ), 'the eligible set is the four terms the rule keeps (a, i, g, j by impressions)' );

echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
