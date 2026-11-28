<?php
/**
 * The keyword table's rules as plain functions (sourcing restructure phase 2, owner 25 Oct 2026): role bits, the
 * normal form and language of a phrase, and the one role check every role change goes through. No WordPress calls
 * (bar wp_strip_all_tags, which the WordPress-free test runner provides), so SourceWeb's tests (plugins/sourceweb/tests/run.php) test
 * them without WordPress (owner rule: no local WordPress or MySQL).
 *
 * The table itself (wp_insightweb_keywords, the same name as before) and its map table live in keyword-table.php. Both
 * moved from Kits Core to InsightWeb on 18 Nov 2026 with the same names and results; SourceWeb reads and writes the
 * same records for its sourcing roles. Loaded once by keywords.php.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Roles (a bit field on each record). 1-16 are Search Insights' (1 was "Sourcing": the Include list); 32 and up
// arrived with phase 2. Include keeps bit 1, so Search Insights' "Sourcing" filter still finds the Include words.
const INSIGHTWEB_SI_ROLE_SOURCING = 1;    // Include: keeps an item on its own; an English one is also a Google News search.
const INSIGHTWEB_SI_ROLE_FOCUS    = 2;    // A Rank Math focus keyphrase (primary or secondary) on a post or term.
const INSIGHTWEB_SI_ROLE_TRACKED  = 4;    // Keyword map target, demand gap or the monthly check list.
const INSIGHTWEB_SI_ROLE_BRAND    = 8;    // Matches insightweb_si_brand_pattern().
const INSIGHTWEB_SI_ROLE_SEARCHED = 16;   // Seen in Search Console.
const INSIGHTWEB_KW_ROLE_INCLUDE  = 1;    // The same bit as INSIGHTWEB_SI_ROLE_SOURCING.
const INSIGHTWEB_KW_ROLE_ANIMAL   = 32;   // An animal word: keeps an item together with a context word.
const INSIGHTWEB_KW_ROLE_CONTEXT  = 64;   // A context word: keeps an item together with an animal word.
const INSIGHTWEB_KW_ROLE_EXCLUDE  = 128;  // Drops an item, whatever else it has (always, on the site as in the workers).
const INSIGHTWEB_KW_ROLE_SEARCH   = 256;  // Its own Google News search, besides (or instead of) Include.
const INSIGHTWEB_KW_ROLE_PRESS    = 512;  // A press-discovery query (coverage of the site).
const INSIGHTWEB_KW_ROLE_CATEGORY = 1024; // Files items into the categories it is mapped to.

/** The Sourcing roles (the ones the workers read, English only). */
const INSIGHTWEB_KW_SOURCING_ROLES = INSIGHTWEB_KW_ROLE_INCLUDE | INSIGHTWEB_KW_ROLE_ANIMAL | INSIGHTWEB_KW_ROLE_CONTEXT | INSIGHTWEB_KW_ROLE_EXCLUDE | INSIGHTWEB_KW_ROLE_SEARCH | INSIGHTWEB_KW_ROLE_CATEGORY;

/** Sourcing and Press: the roles the workers receive (lang = en only). */
const INSIGHTWEB_KW_WORKER_ROLES = INSIGHTWEB_KW_SOURCING_ROLES | INSIGHTWEB_KW_ROLE_PRESS;

/** Roles the owner sets by hand: kept when Search Insights' data is deleted, never rebuilt by its daily sync. */
const INSIGHTWEB_KW_OWNER_ROLES = INSIGHTWEB_KW_WORKER_ROLES | INSIGHTWEB_SI_ROLE_TRACKED;

/**
 * Search Insights' own columns, as a new record has them: "Delete Search Insights data" puts these back on the records
 * it keeps (Codex, PR #75). group_id goes back to the record itself. Never the owner's: label, norm, lang, roles (only
 * Search Insights' bits are cleared), variants, query, feed_id, search_on, dismissed, src_note, and the maps.
 */
const INSIGHTWEB_SI_RESET_COLUMNS = array(
	'topic'             => '',
	'page_type'         => '',
	'intent'            => '',
	'priority'          => '',
	'priority_override' => '',
	'status'            => '',
	'action'            => '',
	'entity'            => 0,
	'note'              => '',
	'page'              => '',
	'trends'            => null,
	'impr28'            => 0,
	'clicks28'          => 0,
	'pos28'             => null,
	'pos_prev'          => null,
	'live_pos'          => null,
	'live_txt'          => '',
	'live_date'         => null,
);

/**
 * The SET part of the reset (Search Insights' columns, its role bits off, group_id back to the record).
 *
 * @param int $keep Role bits kept (INSIGHTWEB_KW_OWNER_ROLES).
 * @return string
 */
function insightweb_si_reset_sql( $keep ) {
	$out = array( 'roles = roles & ' . (int) $keep, 'group_id = id' );
	$cols = INSIGHTWEB_SI_RESET_COLUMNS;
	if ( function_exists( 'insightweb_kw_ready' ) && insightweb_kw_ready() ) {
		$cols['quick_win'] = 0; // Keyword table version 3: the stored quick-win flag goes too.
	}
	foreach ( $cols as $col => $v ) {
		$out[] = $col . ' = ' . ( null === $v ? 'NULL' : ( is_int( $v ) ? (string) $v : "''" ) );
	}
	return implode( ', ', $out );
}

// Words ending in s that are not plurals: never folded ("news" must not become "new").
const INSIGHTWEB_SI_NOT_PLURAL = array( 'news', 'species', 'series', 'scabies', 'diabetes', 'herpes', 'mumps', 'measles', 'always', 'perhaps', 'whereas', 'christmas' );

/**
 * The words ending in s that are never folded: the list above plus a site's own (filter insightweb_si_not_plural_words, e.g. a
 * subject's disease names).
 *
 * @return string[]
 */
function insightweb_si_not_plural_words() {
	$extra = function_exists( 'apply_filters' ) ? apply_filters( 'insightweb_si_not_plural_words', array() ) : array();
	return array_merge( INSIGHTWEB_SI_NOT_PLURAL, is_array( $extra ) ? $extra : array() );
}

/**
 * The worker roles by bit: bit => slug the workers read (sourcing policy keywords_v2[].roles).
 *
 * @return array<int, string>
 */
function insightweb_kw_role_slugs() {
	return array(
		INSIGHTWEB_KW_ROLE_INCLUDE  => 'include',
		INSIGHTWEB_KW_ROLE_ANIMAL   => 'animal',
		INSIGHTWEB_KW_ROLE_CONTEXT  => 'context',
		INSIGHTWEB_KW_ROLE_EXCLUDE  => 'exclude',
		INSIGHTWEB_KW_ROLE_SEARCH   => 'search',
		INSIGHTWEB_KW_ROLE_PRESS    => 'press',
		INSIGHTWEB_KW_ROLE_CATEGORY => 'category',
	);
}

/**
 * The worker role slugs a bit field holds, in the order of insightweb_kw_role_slugs().
 *
 * @param int $roles Bit field.
 * @return string[]
 */
function insightweb_kw_roles_to_slugs( $roles ) {
	$out = array();
	foreach ( insightweb_kw_role_slugs() as $bit => $slug ) {
		if ( (int) $roles & $bit ) {
			$out[] = $slug;
		}
	}
	return $out;
}

/**
 * The pattern that marks a brand search: the site's name and its host name, with or without spaces or hyphens. A site
 * with other spellings or earlier names adds them with the filter insightweb_brand_pattern (a full regular expression,
 * or '' to match nothing).
 */
function insightweb_si_brand_pattern(): string {
	static $cache = null;
	if ( null !== $cache && ! has_filter( 'insightweb_brand_pattern' ) ) {
		return $cache;
	}
	$names = array();
	$name  = trim( wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) );
	$host  = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	foreach ( array( $name, $host ) as $n ) {
		$n = preg_replace( '/[^\p{L}\p{N}]+/u', '', strtolower( $n ) );
		if ( strlen( $n ) >= 4 ) {
			$names[] = implode( '[\s\-.]*', array_map( fn( $c ) => preg_quote( $c, '/' ), preg_split( '//u', $n, -1, PREG_SPLIT_NO_EMPTY ) ) );
		}
	}
	$pattern = $names ? '/' . implode( '|', array_unique( $names ) ) . '/iu' : '';
	$pattern = (string) apply_filters( 'insightweb_brand_pattern', $pattern );
	$cache   = $pattern;
	return $pattern;
}

/**
 * Whether a phrase is a brand search (insightweb_si_brand_pattern()).
 *
 * @param string $s Phrase.
 */
function insightweb_si_is_brand( string $s ): bool {
	$p = insightweb_si_brand_pattern();
	return '' !== $p && (bool) preg_match( $p, $s );
}

/**
 * Normalised form: lower case, dots dropped (g.s.r. → gsr), other punctuation as spaces ({placeholders} kept), single
 * spaces, and each English word's plural folded (dogs → dog, ngos → ngo, gaushalas → gaushala). Variants that differ only
 * in these ways share one record.
 *
 * @param string $s Phrase as written.
 */
function insightweb_si_norm( string $s ): string {
	$s = mb_strtolower( wp_strip_all_tags( $s ) );
	$s = str_replace( array( '.', "'", '’' ), '', $s );
	$s = (string) preg_replace( '/[^\p{L}\p{M}\p{N}{}]+/u', ' ', $s );
	$w = preg_split( '/\s+/u', trim( $s ) );
	foreach ( (array) $w as $i => $word ) {
		if ( preg_match( '/^[a-z]{4,}s$/', $word ) && ! preg_match( '/(ss|us|is|ous)$/', $word ) && ! in_array( $word, insightweb_si_not_plural_words(), true ) ) {
			$w[ $i ] = substr( $word, 0, -1 );
		}
	}
	return mb_substr( trim( implode( ' ', (array) $w ) ), 0, 191 );
}

/**
 * Language: hi (Devanagari), hinglish (Latin-script Hindi) or en. Hinglish needs one clear Hindi word, or two of the
 * short ones that are also English-looking ("ke", "se").
 *
 * @param string $s Phrase as written.
 */
function insightweb_si_lang( string $s ): string {
	if ( preg_match( '/\p{Devanagari}/u', $s ) ) {
		return 'hi';
	}
	static $strong = array( 'kutta', 'kutte', 'kutton', 'billi', 'gaay', 'gai', 'gau', 'janwar', 'jaanwar', 'janwaron', 'pashu', 'pashuon', 'chikitsa', 'aspatal', 'kaatna', 'kaata', 'kaat', 'kaise', 'kare', 'karein', 'kya', 'kahan', 'kab', 'manaya', 'jata', 'hota', 'hoti', 'nahi', 'nahin', 'sarkari', 'niyam', 'kanoon', 'kanun', 'shikayat', 'bachao', 'suchna', 'mein', 'liye' );
	static $weak   = array( 'ke', 'ki', 'ka', 'se', 'hai', 'ko', 'aur', 'par' );
	$words         = preg_split( '/\s+/', mb_strtolower( $s ) );
	$weak_hits     = 0;
	foreach ( (array) $words as $w ) {
		if ( in_array( $w, $strong, true ) ) {
			return 'hinglish';
		}
		if ( in_array( $w, $weak, true ) ) {
			++$weak_hits;
		}
	}
	return $weak_hits >= 2 ? 'hinglish' : 'en';
}

/**
 * The one role check (owner, 25 Oct 2026): every role change of a record goes through it.
 * - Sourcing and Press roles are English only (the standing rule: no Hindi or Hinglish sourcing). A record in another
 *   language keeps its other roles; asking for a Sourcing or Press role is refused.
 * - Include and Exclude on one record is refused.
 *
 * @param int    $roles  The record's roles now.
 * @param int    $add    Bits to add.
 * @param int    $remove Bits to remove.
 * @param string $lang   The record's language (en, hi, hinglish).
 * @return array{0: int, 1: string} The new roles (unchanged when refused), and why it was refused ('' when allowed).
 */
function insightweb_kw_roles_check( $roles, $add, $remove, $lang ) {
	$roles = (int) $roles;
	$new   = ( $roles | (int) $add ) & ~(int) $remove;
	$gain  = $new & ~$roles;
	if ( 'en' !== (string) $lang && ( $gain & INSIGHTWEB_KW_WORKER_ROLES ) ) {
		return array( $roles, 'Sourcing and Press roles are for English keywords only (this one is ' . ( 'hi' === $lang ? 'Hindi' : ( 'hinglish' === $lang ? 'Hinglish' : (string) $lang ) ) . ').' );
	}
	if ( ( $new & INSIGHTWEB_KW_ROLE_INCLUDE ) && ( $new & INSIGHTWEB_KW_ROLE_EXCLUDE ) ) {
		return array( $roles, 'A keyword cannot be both Include and Exclude.' );
	}
	return array( $new, '' );
}

/**
 * Other spellings as stored (one per line) to a list: trimmed, no empties, no repeats (case-insensitive), in order.
 *
 * @param string|array $text Lines, or a list.
 * @return string[]
 */
function insightweb_kw_variants_list( $text ) {
	$list = is_array( $text ) ? $text : preg_split( '/\r\n|\r|\n/', (string) $text );
	$out  = array();
	$seen = array();
	foreach ( (array) $list as $v ) {
		$v = trim( (string) preg_replace( '/\s+/u', ' ', (string) $v ) );
		$k = mb_strtolower( $v );
		if ( '' !== $v && ! isset( $seen[ $k ] ) ) {
			$seen[ $k ] = true;
			$out[]      = $v;
		}
	}
	return $out;
}

/**
 * Every spelling of a record that matching uses: its label, then its other spellings (a trailing * on a spelling
 * matches the start of a word).
 *
 * @param array $row Record: label, variants (list or lines).
 * @return string[]
 */
function insightweb_kw_spellings( array $row ) {
	return insightweb_kw_variants_list( array_merge( array( (string) ( $row['label'] ?? '' ) ), insightweb_kw_variants_list( $row['variants'] ?? array() ) ) );
}
