<?php
/**
 * SourceWeb's own keyword store, the rules as plain functions: the normal form of a phrase, the one role check, other
 * spellings, and the role slugs the workers read. No WordPress calls (bar wp_strip_all_tags, which the WordPress-free
 * test runner provides), so tests/run.php checks them without WordPress or MySQL. The table itself is in keyword-store.php.
 *
 * The role bits (SOURCEWEB_KW_ROLE_*) are defined in sourceweb.php.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Words ending in s that are not plurals: never folded ("news" must not become "new").
const SOURCEWEB_KW_NOT_PLURAL = array( 'news', 'series', 'always', 'perhaps', 'whereas', 'christmas' );

/**
 * The words ending in s that are never folded: the list above plus a site's own (filter sourceweb_kw_not_plural_words).
 *
 * @return string[]
 */
function sourceweb_kw_not_plural_words() {
	$extra = function_exists( 'apply_filters' ) ? apply_filters( 'sourceweb_kw_not_plural_words', array() ) : array();
	return array_merge( SOURCEWEB_KW_NOT_PLURAL, is_array( $extra ) ? $extra : array() );
}

/**
 * The worker roles by bit: bit => slug the workers read (sourcing policy keywords_v2[].roles).
 *
 * @return array<int, string>
 */
function sourceweb_kw_role_slugs() {
	return array(
		SOURCEWEB_KW_ROLE_INCLUDE  => 'include',
		SOURCEWEB_KW_ROLE_CONTEXT  => 'context',
		SOURCEWEB_KW_ROLE_EXCLUDE  => 'exclude',
		SOURCEWEB_KW_ROLE_SEARCH   => 'search',
		SOURCEWEB_KW_ROLE_PRESS    => 'press',
		SOURCEWEB_KW_ROLE_CATEGORY => 'category',
	);
}

/**
 * The worker role slugs a bit field holds, in the order of sourceweb_kw_role_slugs().
 *
 * @param int $roles Bit field.
 * @return string[]
 */
function sourceweb_kw_roles_to_slugs( $roles ) {
	$out = array();
	foreach ( sourceweb_kw_role_slugs() as $bit => $slug ) {
		if ( (int) $roles & $bit ) {
			$out[] = $slug;
		}
	}
	return $out;
}

/**
 * Normalised form: lower case, dots dropped (g.s.r. becomes gsr), other punctuation as spaces ({placeholders} kept),
 * single spaces, and each English word's plural folded (books becomes book). Spellings that differ only in these ways
 * share one record.
 *
 * @param string $s Phrase as written.
 */
function sourceweb_kw_norm( string $s ): string {
	$s = mb_strtolower( wp_strip_all_tags( $s ) );
	$s = str_replace( array( '.', "'", '’' ), '', $s );
	$s = (string) preg_replace( '/[^\p{L}\p{M}\p{N}{}]+/u', ' ', $s );
	$w = preg_split( '/\s+/u', trim( $s ) );
	foreach ( (array) $w as $i => $word ) {
		if ( preg_match( '/^[a-z]{4,}s$/', $word ) && ! preg_match( '/(ss|us|is|ous)$/', $word ) && ! in_array( $word, sourceweb_kw_not_plural_words(), true ) ) {
			$w[ $i ] = substr( $word, 0, -1 );
		}
	}
	return mb_substr( trim( implode( ' ', (array) $w ) ), 0, 191 );
}

/**
 * The one role check: every role change of a record goes through it. Include and Exclude on one record is refused.
 *
 * @param int $roles  The record's roles now.
 * @param int $add    Bits to add.
 * @param int $remove Bits to remove.
 * @return array{0: int, 1: string} The new roles (unchanged when refused), and why it was refused ('' when allowed).
 */
function sourceweb_kw_roles_check( $roles, $add, $remove ) {
	$roles = (int) $roles;
	$new   = ( $roles | (int) $add ) & ~(int) $remove;
	if ( ( $new & SOURCEWEB_KW_ROLE_INCLUDE ) && ( $new & SOURCEWEB_KW_ROLE_EXCLUDE ) ) {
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
function sourceweb_kw_variants_list( $text ) {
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
function sourceweb_kw_spellings( array $row ) {
	return sourceweb_kw_variants_list( array_merge( array( (string) ( $row['label'] ?? '' ) ), sourceweb_kw_variants_list( $row['variants'] ?? array() ) ) );
}
