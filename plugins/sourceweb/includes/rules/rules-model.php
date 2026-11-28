<?php
/**
 * Sourcing restructure, phase 3 (Rules; owner, 25 Oct 2026): the Rules model as plain functions over the stored arrays,
 * with no WordPress calls, so tests/run.php checks them without WordPress (owner rule: no local WordPress or MySQL).
 *
 * - Sections are the site's content types: every registered public post type except page and attachment, plus the
 *   ones that opt in with add_post_type_support( $type, 'sourceweb-section' ) (the press role's type). A new content type is a new section
 *   by itself: its section rule is empty (every category) and its summary rule inherits News.
 * - Section rules stay in sourceweb_sources['sections'] (post type => categories, tags); the migration adds the missing types
 *   with empty lists. Tag rules stay in sourceweb_sources['topic_tags'] (tag slug => any, hold, unless, hold_reason).
 * - Summary rules: sourceweb_summary_rules['sections'] is keyed by post type from phase 3 (the news and library types, post), each
 *   with its old name as alias (news, library, research), so sourceweb_summary_rules() and the workers' v1 reader see the same
 *   rules. A section without a row of its own inherits News (inherit: the news type).
 * - Directory enrichment field rules: option sourceweb_enrich_field_rules {priority: [source keys], fields: {field: rule}},
 *   seeded from the workers' constants (sourceweb_workers/directory/merge.py), which tests/fixtures/enrich_field_rules_seed.json
 *   holds in both repositories. A field rule: on, sources (which may fill it; [] = any), multi (0 = one value; n = up
 *   to n different values), official (the source whose value alone is high), ai (read by the AI: at most medium),
 *   invite (Invite to claim when only Google has it), social (a profile link), apply (the site's apply rule: empty =
 *   fill an empty field, both = keep it next to what is there, review = always a person).
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/compat/post-type-roles.php'; // which post type plays which role (the site says, through a filter)

/**
 * Summary rule sections of before phase 3, by the post type that now holds them: post type => the old section name.
 * Built from the site's type roles; a role with no type has no section. WordPress's own post is always research.
 *
 * @return array<string,string>
 */
function sourceweb_rules_summary_alias(): array {
	$out = array();
	foreach ( array( 'news' => 'news', 'library' => 'library' ) as $role => $alias ) {
		$type = sourceweb_type( $role );
		if ( '' !== $type ) {
			$out[ $type ] = $alias;
		}
	}
	$out['post'] = 'research';
	return $out;
}

/**
 * The post type a section without its own summary rule inherits from: the news type (post when the site has none).
 *
 * @return string
 */
function sourceweb_rules_summary_inherit(): string {
	$type = sourceweb_type( 'news' );
	return '' !== $type ? $type : 'post';
}

/**
 * The workers' item type for each post type they file items into (sources.py SITE_TYPES; press: "file as press").
 *
 * @return array<string,string>
 */
function sourceweb_rules_worker_types(): array {
	$out = array();
	foreach ( array( 'news' => 'news', 'library' => 'legal', 'opportunity' => 'opportunity', 'press' => 'press' ) as $role => $worker ) {
		$type = sourceweb_type( $role );
		if ( '' !== $type ) {
			$out[ $type ] = $worker;
		}
	}
	$out['post'] = 'research';
	return $out;
}

/** Post types that are never sections, even when public. */
const SOURCEWEB_RULES_NOT_SECTIONS = array( 'page', 'attachment' );

/*
 * The workers' constants (sourceweb_workers/directory/merge.py, 25 Oct 2026): the seed of the field rules, and what the
 * workers use when the site sends none.
 */
const SOURCEWEB_ENRICH_SEED_MULTI    = array(
	'phone'     => 2,
	'whatsapp'  => 1,
	'emergency' => 1,
);
const SOURCEWEB_ENRICH_SEED_AI       = array( 'services', 'animals', 'areas_served', 'description', 'reg_type', 'head' );
const SOURCEWEB_ENRICH_SEED_PRIORITY = array( 'claim', 'website', 'wikidata', 'osm', 'social', 'google_places' ); // a site's own sources: filter sourceweb_enrich_seed_priority
const SOURCEWEB_ENRICH_SEED_INVITE   = array( 'phone', 'hours', 'address', 'website' );
const SOURCEWEB_ENRICH_SEED_SOCIAL   = array( 'instagram', 'facebook', 'x', 'youtube', 'linkedin' );
const SOURCEWEB_ENRICH_SEED_OFFICIAL = array(); // field => the official source for it: a site's own, filter sourceweb_enrich_seed_official

/** Phone fields (one list on the listing), and fields that can keep a second value (enrichment.php SOURCEWEB_ENRICH_ALT, list fields). */
const SOURCEWEB_ENRICH_PHONE_FIELDS = array( 'phone', 'whatsapp', 'emergency' );
const SOURCEWEB_ENRICH_TWO_FIELDS   = array( 'phone', 'whatsapp', 'emergency', 'email', 'website', 'services', 'animals', 'areas_served' );

/** Fields a person always decides (enrichment.php sourceweb_enrich_mode before phase 3). */
const SOURCEWEB_ENRICH_REVIEW_FIELDS = array( 'closed', 'merge_into' );

/** Special stores kept in a listing field by code: store => the ACF field (Phone numbers, Opening hours, Photos). */
const SOURCEWEB_ENRICH_SPECIAL_ACF = array(
	'phones' => 'directoryweb_phones',
	'hours'  => 'directoryweb_opening_hours',
	'photos' => 'directoryweb_gallery',
);

/**
 * ACF field types enrichment can write into a listing field added in wp-admin (one text value in post meta, as the
 * built-in fields are written). Repeaters, galleries, files, images, choices and relations are left to people.
 */
const SOURCEWEB_ENRICH_ACF_WRITABLE = array( 'text', 'textarea', 'url', 'email', 'number', 'date_picker' );

/**
 * Why a listing field cannot be filled by enrichment ('' when it can).
 *
 * @param string $type ACF field type.
 * @return string
 */
function sourceweb_enrich_acf_not_writable( $type ) {
	return in_array( (string) $type, SOURCEWEB_ENRICH_ACF_WRITABLE, true ) ? '' : sprintf( 'a %s field cannot be filled by enrichment (only text, text area, URL, email, number and date fields)', str_replace( '_', ' ', (string) $type ) );
}

/**
 * A value for a listing field from the field group, cleaned by its ACF type ('' when it is not usable). Dates are
 * stored as ACF stores them (Ymd). Uses WordPress's sanitizers (stubbed in tests/rules-tests.php).
 *
 * @param string $type  ACF field type.
 * @param string $value Value.
 * @return string
 */
function sourceweb_enrich_acf_value( $type, $value ) {
	$value = trim( (string) $value );
	switch ( $type ) {
		case 'url':
			return (string) esc_url_raw( $value );
		case 'email':
			return (string) sanitize_email( $value );
		case 'number':
			return is_numeric( $value ) ? (string) ( $value + 0 ) : '';
		case 'date_picker':
			return preg_match( '/^(\d{4})-?(\d{2})-?(\d{2})$/', $value, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? $m[1] . $m[2] . $m[3] : '';
		case 'textarea':
			return sanitize_textarea_field( $value );
		case 'text':
			return sanitize_text_field( $value );
		default:
			return ''; // not a type enrichment writes
	}
}

/**
 * A proposal's sources that its field rule allows: all of them when the rule names none, else only the named ones
 * (Google too: a place ID or Maps link from Google is kept only when the rule allows Google).
 *
 * @param array    $srcs  Sources ({key, ...} each).
 * @param string[] $allow The rule's sources ([] = any).
 * @return array
 */
function sourceweb_enrich_allowed_sources( array $srcs, array $allow ) {
	if ( ! $allow ) {
		return $srcs;
	}
	return array_values( array_filter( $srcs, fn( $s ) => in_array( (string) ( $s['key'] ?? '' ), $allow, true ) ) );
}

/** The apply rules a field rule may have. */
const SOURCEWEB_ENRICH_APPLY = array(
	'empty'  => 'Fill an empty field (a value already there waits for review)',
	'both'   => 'Keep it next to the value already there (both unverified)',
	'review' => 'Always wait for review',
);

/**
 * The sections in order: the site's own content types first (directoryweb_post_types() order), then any other public type,
 * then the opted-in ones.
 *
 * @param string[] $public Public post types (get_post_types( public )).
 * @param string[] $opt_in Post types with sourceweb-section support.
 * @param string[] $order  Preferred order (the site's own types).
 * @return string[]
 */
function sourceweb_rules_section_types( array $public, array $opt_in, array $order = array() ) {
	$all = array_values( array_unique( array_merge( array_diff( $public, SOURCEWEB_RULES_NOT_SECTIONS ), $opt_in ) ) );
	$out = array_values( array_intersect( $order, $all ) );
	foreach ( $all as $t ) {
		if ( ! in_array( $t, $out, true ) ) {
			$out[] = $t;
		}
	}
	return $out;
}

/**
 * The summary rule sections keyed by post type: legacy names (news, library, research) become their post type with
 * the old name as alias; every value is kept as stored (sentence counts too). A key that is already a post type, or
 * that has no post type, stays as it is.
 *
 * @param array $sections sourceweb_summary_rules['sections'].
 * @return array
 */
function sourceweb_rules_summary_by_post_type( array $sections ) {
	$by_alias = array_flip( sourceweb_rules_summary_alias() );
	$out      = array();
	foreach ( $sections as $name => $sec ) {
		if ( isset( $by_alias[ $name ] ) && is_array( $sec ) && ! isset( $sections[ $by_alias[ $name ] ] ) ) {
			$out[ $by_alias[ $name ] ] = array( 'alias' => (string) $name ) + $sec;
		} else {
			$out[ $name ] = $sec;
		}
	}
	return $out;
}

/**
 * The summary rule sections as they were before phase 3 (keyed by the old names, without alias): what verify compares
 * with the backup and rollback puts back. Sections of new post types (no alias) are dropped.
 *
 * @param array $sections sourceweb_summary_rules['sections'].
 * @return array
 */
function sourceweb_rules_summary_legacy( array $sections ) {
	$out   = array();
	$alias = sourceweb_rules_summary_alias();
	foreach ( $sections as $name => $sec ) {
		if ( is_array( $sec ) && isset( $sec['alias'] ) && isset( $alias[ $name ] ) ) {
			$old = (string) $sec['alias'];
			unset( $sec['alias'] );
			$out[ $old ] = $sec;
		} elseif ( ! isset( $alias[ $name ] ) && in_array( $name, $alias, true ) ) {
			$out[ $name ] = $sec; // still a legacy key
		}
	}
	return $out;
}

/**
 * Each section's summary rule, resolved: aliased sections take the rule in force for their old name; a section with
 * its own stored rule (inherit '') has it over News; any other inherits News.
 *
 * @param array    $v1     sourceweb_summary_rules()['sections'] (news, library, research), the rules in force.
 * @param array    $stored sourceweb_summary_rules option's 'sections' (by post type).
 * @param string[] $labels post type => label, for every section.
 * @return array post type => {label, min_words, max_words, structure, attribution, alias?|inherit?}
 */
function sourceweb_rules_summary_resolve( array $v1, array $stored, array $labels ) {
	$out     = array();
	$alias   = sourceweb_rules_summary_alias();
	$inherit = sourceweb_rules_summary_inherit();
	$base    = $v1[ $alias[ $inherit ] ?? 'news' ] ?? array(); // the News rule in force (the old name 'news' when the site has no news type)
	foreach ( $labels as $pt => $label ) {
		if ( isset( $alias[ $pt ] ) && isset( $v1[ $alias[ $pt ] ] ) ) {
			$out[ $pt ] = sourceweb_rules_summary_fields( $v1[ $alias[ $pt ] ] ) + array( 'alias' => $alias[ $pt ] );
			continue;
		}
		$own = is_array( $stored[ $pt ] ?? null ) ? $stored[ $pt ] : array();
		if ( $own && '' === (string) ( $own['inherit'] ?? $inherit ) ) {
			$rule          = sourceweb_rules_summary_fields( array_merge( $base, array_filter( $own, fn( $x ) => '' !== $x && array() !== $x ) ) );
			$rule['label'] = (string) ( $own['label'] ?? $label );
			$out[ $pt ]    = $rule + array( 'inherit' => '' );
			continue;
		}
		$out[ $pt ] = array_merge(
			sourceweb_rules_summary_fields( $base ),
			array(
				'label'   => (string) $label,
				'inherit' => $inherit,
			)
		);
	}
	return $out;
}

/**
 * The fields of a summary rule, as the workers read them (word counts as numbers, never a minimum above the maximum).
 *
 * @param array $sec A section's rule.
 * @return array
 */
function sourceweb_rules_summary_fields( array $sec ) {
	$out = array(
		'label'       => (string) ( $sec['label'] ?? '' ),
		'min_words'   => (int) ( $sec['min_words'] ?? 0 ),
		'max_words'   => (int) ( $sec['max_words'] ?? 0 ),
		'structure'   => (string) ( $sec['structure'] ?? '' ),
		'attribution' => (string) ( $sec['attribution'] ?? '' ),
	);
	if ( $out['max_words'] > 0 ) {
		$out['min_words'] = min( $out['min_words'], $out['max_words'] );
	}
	return $out;
}

/**
 * A field's rule as the workers' constants give it (the seed).
 *
 * @param string $field Enrichment field key.
 * @return array
 */
function sourceweb_enrich_rule_seed( $field ) {
	if ( in_array( $field, SOURCEWEB_ENRICH_REVIEW_FIELDS, true ) ) {
		$apply = 'review';
	} elseif ( in_array( $field, SOURCEWEB_ENRICH_TWO_FIELDS, true ) ) {
		$apply = 'both';
	} else {
		$apply = 'empty';
	}
	return array(
		'on'       => true,
		'sources'  => array(),
		'multi'    => (int) ( SOURCEWEB_ENRICH_SEED_MULTI[ $field ] ?? 0 ),
		'official' => (string) ( ( (array) apply_filters( 'sourceweb_enrich_seed_official', SOURCEWEB_ENRICH_SEED_OFFICIAL ) )[ $field ] ?? '' ),
		'ai'       => in_array( $field, SOURCEWEB_ENRICH_SEED_AI, true ),
		'invite'   => in_array( $field, SOURCEWEB_ENRICH_SEED_INVITE, true ),
		'social'   => in_array( $field, SOURCEWEB_ENRICH_SEED_SOCIAL, true ),
		'apply'    => $apply,
	);
}

/**
 * The seeded option sourceweb_enrich_field_rules: the trust order and one rule per enrichment field.
 *
 * @param string[] $fields Enrichment field keys (sourceweb_enrich_fields()).
 * @return array
 */
function sourceweb_enrich_field_rules_seed( array $fields ) {
	$out = array(
		'priority' => array_values( array_map( 'strval', (array) apply_filters( 'sourceweb_enrich_seed_priority', SOURCEWEB_ENRICH_SEED_PRIORITY ) ) ),
		'fields'   => array(),
	);
	foreach ( $fields as $f ) {
		$out['fields'][ $f ] = sourceweb_enrich_rule_seed( $f );
	}
	return $out;
}

/**
 * A rule for a field that is not an enrichment field (a field added to the listing field group in wp-admin): off.
 *
 * @return array
 */
function sourceweb_enrich_rule_off() {
	return array(
		'on'       => false,
		'sources'  => array(),
		'multi'    => 0,
		'official' => '',
		'ai'       => false,
		'invite'   => false,
		'social'   => false,
		'apply'    => 'review',
	);
}

/**
 * A field rule from a form or the option, every value checked against what it may be.
 *
 * @param string   $field   Field key.
 * @param array    $in      Posted or stored rule.
 * @param string[] $sources Source keys (sourceweb_enrich_sources()).
 * @param array    $base    The rule that missing values come from.
 * @return array
 */
function sourceweb_enrich_rule_clean( $field, array $in, array $sources, array $base ) {
	$out = $base;
	foreach ( array( 'on', 'ai', 'invite', 'social' ) as $k ) {
		if ( array_key_exists( $k, $in ) ) {
			$out[ $k ] = (bool) $in[ $k ];
		}
	}
	if ( array_key_exists( 'multi', $in ) ) {
		$out['multi'] = max( 0, min( 5, (int) $in['multi'] ) );
	}
	if ( array_key_exists( 'official', $in ) ) {
		$out['official'] = in_array( (string) $in['official'], $sources, true ) ? (string) $in['official'] : '';
	}
	if ( array_key_exists( 'sources', $in ) ) {
		$out['sources'] = array_values( array_intersect( $sources, array_map( 'strval', (array) $in['sources'] ) ) );
	}
	if ( array_key_exists( 'apply', $in ) ) {
		$apply        = (string) $in['apply'];
		$out['apply'] = isset( SOURCEWEB_ENRICH_APPLY[ $apply ] ) ? $apply : $out['apply'];
	}
	if ( 'both' === $out['apply'] && ! in_array( $field, SOURCEWEB_ENRICH_TWO_FIELDS, true ) ) {
		$out['apply'] = 'empty'; // only phones, email, website and the list fields can keep two values
	}
	if ( in_array( $field, SOURCEWEB_ENRICH_REVIEW_FIELDS, true ) ) {
		$out['apply'] = 'review'; // closed and merge_into: always a person
	}
	return $out;
}

/**
 * The trust order from a form: the sources given a position, sorted by it (1 = trusted most; on a tie the source that
 * was moved comes first, then the order of before); a source with no position is left out of the order (the workers rank it after every listed source). An
 * empty result keeps the order as it is.
 *
 * @param array    $positions source key => position.
 * @param string[] $sources   Source keys.
 * @param string[] $current   The order now.
 * @return string[]
 */
function sourceweb_enrich_priority_from_positions( array $positions, array $sources, array $current ) {
	$rank = array();
	foreach ( $sources as $i => $k ) {
		$p = isset( $positions[ $k ] ) ? trim( (string) $positions[ $k ] ) : '';
		if ( '' === $p || (int) $p < 1 ) {
			continue;
		}
		$was        = array_search( $k, $current, true );
		$moved      = false === $was || (int) $p !== (int) $was + 1; // a source given a new position goes before one already there
		$rank[ $k ] = array( (int) $p, $moved ? 0 : 1, false === $was ? 100 + $i : (int) $was );
	}
	if ( ! $rank ) {
		return array_values( $current );
	}
	uksort( $rank, fn( $a, $b ) => $rank[ $a ] <=> $rank[ $b ] );
	return array_keys( $rank );
}

/**
 * What the site does with a sourced value (enrichment.php sourceweb_enrich_mode), by the field's apply rule. The listing's
 * facts are callables, so only what the decision needs is read.
 *
 * @param string   $field       Field key.
 * @param string   $apply       The field rule's apply (empty, both, review).
 * @param string   $conf        high, medium or low.
 * @param bool     $protected   A claimed or verified listing.
 * @param callable $is_empty    Whether the field is empty on the listing.
 * @param callable $has_phones  Whether the listing has a phone number.
 * @param callable $alt_empty   Whether the field's second-value slot is empty (email, website).
 * @param callable $place_fills Whether a place value fills the listing's place.
 * @return string apply, both or queue.
 */
function sourceweb_enrich_mode_decide( $field, $apply, $conf, $protected, callable $is_empty, callable $has_phones, callable $alt_empty, callable $place_fills ) {
	if ( $protected || 'low' === $conf || 'review' === $apply || in_array( $field, SOURCEWEB_ENRICH_REVIEW_FIELDS, true ) ) {
		return 'queue'; // closed and merge_into: always a person, whatever the rule says (a merge is the owner's decision)
	}
	if ( 'place' === $field ) {
		return $place_fills() ? 'apply' : 'queue';
	}
	if ( in_array( $field, SOURCEWEB_ENRICH_PHONE_FIELDS, true ) ) {
		if ( ! $has_phones() ) {
			return 'apply';
		}
		return 'both' === $apply ? 'both' : 'queue';
	}
	if ( $is_empty() ) {
		return 'apply';
	}
	if ( 'both' === $apply && in_array( $field, array( 'services', 'animals', 'areas_served' ), true ) ) {
		return 'both'; // the value is the union: it only adds
	}
	if ( 'both' === $apply && in_array( $field, array( 'email', 'website' ), true ) && $alt_empty() ) {
		return 'both';
	}
	return 'queue';
}

/**
 * The listing's fields across its field groups (one box each on the edit screen): the groups whose key starts with
 * $prefix, in menu_order (then key), their fields one after another.
 *
 * @param array  $groups Field groups (acf_get_field_groups or the local JSON files): key, menu_order, fields.
 * @param string $prefix Key prefix of the listing groups.
 * @return array
 */
function sourceweb_enrich_listing_groups_fields( array $groups, $prefix ) {
	$own = array_values( array_filter( $groups, fn( $g ) => is_array( $g ) && 0 === strpos( (string) ( $g['key'] ?? '' ), (string) $prefix ) ) );
	usort( $own, fn( $a, $b ) => array( (int) ( $a['menu_order'] ?? 0 ), (string) $a['key'] ) <=> array( (int) ( $b['menu_order'] ?? 0 ), (string) $b['key'] ) );
	$out = array();
	foreach ( $own as $g ) {
		foreach ( (array) ( $g['fields'] ?? array() ) as $f ) {
			$out[] = $f;
		}
	}
	return $out;
}

/**
 * The Directory schema the workers get with enrich/config: the listing field groups' fields (from ACF), the enrichment
 * fields kept in special stores, listing types and services.
 *
 * @param array  $acf_fields The groups' fields (sourceweb_enrich_listing_groups_fields): name, label, type, sub_fields.
 * @param array  $enrich     sourceweb_enrich_fields(): key => [label, store, group].
 * @param string $group      Field group key.
 * @param array  $types      Listing types (tag slugs allowed for the listing type).
 * @param array  $services   Service slug => name.
 * @return array
 */
function sourceweb_enrich_schema_build( array $acf_fields, array $enrich, $group, array $types, array $services ) {
	$by_store = array(); // listing field name => the enrichment fields that fill it
	foreach ( $enrich as $k => $e ) {
		$store               = (string) $e[1];
		$name                = SOURCEWEB_ENRICH_SPECIAL_ACF[ $store ] ?? $store;
		$by_store[ $name ][] = $k;
	}
	$fields = array();
	foreach ( $acf_fields as $f ) {
		$name = (string) ( $f['name'] ?? '' );
		if ( '' === $name || in_array( $f['type'] ?? '', array( 'tab', 'message', 'accordion' ), true ) ) {
			continue;
		}
		$fields[] = array(
			'name'    => $name,
			'label'   => (string) ( $f['label'] ?? $name ),
			'type'    => (string) ( $f['type'] ?? '' ),
			'repeats' => in_array( $f['type'] ?? '', array( 'repeater', 'gallery', 'flexible_content' ), true ) || ! empty( $f['multiple'] ),
			'enrich'  => (array) ( $by_store[ $name ] ?? array() ),
		);
	}
	$names   = array_column( $fields, 'name' );
	$special = array();
	foreach ( $enrich as $k => $e ) {
		if ( ! in_array( (string) $e[1], $names, true ) ) {
			$special[] = array(
				'field' => $k,
				'label' => (string) $e[0],
				'store' => (string) $e[1],
			);
		}
	}
	return array(
		'group'         => (string) $group,
		'fields'        => $fields,
		'special'       => $special,
		'listing_types' => array_values( array_map( 'strval', $types ) ),
		'services'      => $services,
	);
}

/**
 * Every row of Field rules: each enrichment field with its rule, then each listing field no enrichment field fills
 * (its rule off until set).
 *
 * @param array $schema sourceweb_enrich_schema_build().
 * @param array $enrich sourceweb_enrich_fields().
 * @param array $rules  sourceweb_enrich_field_rules()['fields'].
 * @return array field key => {label, group, store, acf, rule, set}
 */
function sourceweb_enrich_field_rule_rows( array $schema, array $enrich, array $rules ) {
	$acf  = array();
	$rows = array();
	foreach ( $schema['fields'] as $f ) {
		$acf[ $f['name'] ] = $f;
	}
	foreach ( $enrich as $k => $e ) {
		$rows[ $k ] = array(
			'label' => (string) $e[0],
			'group' => (string) $e[2],
			'store' => (string) $e[1],
			'acf'   => isset( $acf[ SOURCEWEB_ENRICH_SPECIAL_ACF[ $e[1] ] ?? $e[1] ] ),
			'rule'  => isset( $rules[ $k ] ) ? $rules[ $k ] : sourceweb_enrich_rule_seed( $k ),
			'set'   => isset( $rules[ $k ] ),
		);
	}
	foreach ( $schema['fields'] as $f ) {
		if ( $f['enrich'] || isset( $rows[ $f['name'] ] ) ) {
			continue;
		}
		$rows[ $f['name'] ] = array(
			'label' => $f['label'],
			'group' => 'Listing field',
			'store' => $f['name'],
			'acf'   => true,
			'rule'  => isset( $rules[ $f['name'] ] ) && '' === sourceweb_enrich_acf_not_writable( $f['type'] ) ? $rules[ $f['name'] ] : sourceweb_enrich_rule_off(),
			'set'   => isset( $rules[ $f['name'] ] ),
			'type'  => $f['type'],
			'why'   => sourceweb_enrich_acf_not_writable( $f['type'] ),
		);
	}
	return $rows;
}

/**
 * Whether a hold pattern compiles and the workers (Python re) can use it. PCRE-only syntax is refused: the escapes
 * h, H, R, K, X, p, P, Q, E, G and z, possessive quantifiers, branch resets, atomic groups and verbs.
 *
 * @param string $p Pattern.
 * @return bool
 */
function sourceweb_rules_pattern_ok( $p ) {
	if ( preg_match( '/[+*?}]\\+|\\(\\?[|>R0-9&+-]|\\(\\?P>|\\(\\?<(?![=!])|\\(\\*/', $p ) ) {
		return false;
	}
	// Escapes: only what Python re compiles (Codex, #77). A letter escape must be one Python knows; \x takes exactly
	// two hex digits, \u four, \U eight (so PCRE's \x{1F600}, \o{..}, \cX, \e, \g, \k and \N without {name} fail).
	if ( preg_match_all( '/\\\\(.)/su', $p, $m, PREG_OFFSET_CAPTURE ) ) {
		foreach ( $m[1] as $e ) {
			$c    = $e[0];
			$rest = substr( $p, $e[1] + strlen( $c ) );
			if ( ! ctype_alpha( $c ) ) {
				continue; // a digit (group reference) or an escaped symbol
			}
			if ( 'x' === $c ) {
				$ok = (bool) preg_match( '/^[0-9a-fA-F]{2}/', $rest );
			} elseif ( 'u' === $c ) {
				$ok = (bool) preg_match( '/^[0-9a-fA-F]{4}/', $rest );
			} elseif ( 'U' === $c ) {
				$ok = (bool) preg_match( '/^[0-9a-fA-F]{8}/', $rest );
			} elseif ( 'N' === $c ) {
				$ok = (bool) preg_match( '/^\\{[A-Z0-9 \\-]+\\}/', $rest );
			} else {
				$ok = false !== strpos( 'AbBdDsSwWZafnrtv', $c );
			}
			if ( ! $ok ) {
				return false;
			}
		}
	}
	return false !== @preg_match( "\x01" . $p . "\x01iu", '' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- testing whether a pattern compiles
}

/**
 * A tag rule from the form: phrases, hold patterns (each a valid regular expression), unless words, the hold reason.
 *
 * @param array $in Posted values (any, hold, unless as text, one per line; hold_reason).
 * @return array{0: array, 1: string[]} The rule, and the hold patterns refused.
 */
function sourceweb_rules_tag_rule_clean( array $in ) {
	$lines = fn( $v ) => array_values( array_unique( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', is_array( $v ) ? implode( "\n", $v ) : (string) $v ) ), 'strlen' ) ) );
	$hold  = array();
	$bad   = array();
	foreach ( $lines( $in['hold'] ?? '' ) as $p ) {
		if ( sourceweb_rules_pattern_ok( $p ) ) {
			$hold[] = $p;
		} else {
			$bad[] = $p;
		}
	}
	$rule = array(
		'any'    => $lines( $in['any'] ?? '' ),
		'hold'   => $hold,
		'unless' => $lines( $in['unless'] ?? '' ),
	);
	$why  = trim( (string) ( $in['hold_reason'] ?? '' ) );
	if ( '' !== $why ) {
		$rule['hold_reason'] = $why;
	}
	return array( $rule, $bad );
}

/* ---------- The phase 3 migration ---------- */

/**
 * What the phase 3 migration writes, from the options as they are.
 *
 * @param array       $sources_opt sourceweb_sources.
 * @param array|false $summary_opt sourceweb_summary_rules (false: none saved; the defaults apply).
 * @param array|false $rules_opt   sourceweb_enrich_field_rules (false: not seeded yet).
 * @param string[]    $types       The sections (sourceweb_rules_section_types).
 * @param string[]    $fields      Enrichment field keys.
 * @return array{sources: array, summary: array|false, field_rules: array, added: string[], rekeyed: array, seeded: bool}
 */
function sourceweb_rules_phase3_plan( array $sources_opt, $summary_opt, $rules_opt, array $types, array $fields ) {
	$secs  = (array) ( $sources_opt['sections'] ?? array() );
	$added = array();
	foreach ( $types as $t ) {
		if ( ! array_key_exists( $t, $secs ) ) {
			$secs[ $t ] = array(
				'categories' => array(),
				'tags'       => array(),
			); // empty: every category
			$added[]    = $t;
		}
	}
	$sources_opt['sections'] = $secs;
	$rekeyed                 = array();
	if ( is_array( $summary_opt ) && isset( $summary_opt['sections'] ) && is_array( $summary_opt['sections'] ) ) {
		$by = sourceweb_rules_summary_by_post_type( $summary_opt['sections'] );
		foreach ( sourceweb_rules_summary_alias() as $pt => $alias ) {
			if ( isset( $summary_opt['sections'][ $alias ] ) && isset( $by[ $pt ] ) ) {
				$rekeyed[ $alias ] = $pt;
			}
		}
		$summary_opt['sections'] = $by;
	}
	$seeded = ! is_array( $rules_opt ) || empty( $rules_opt['fields'] );
	return array(
		'sources'     => $sources_opt,
		'summary'     => $summary_opt,
		'field_rules' => $seeded ? sourceweb_enrich_field_rules_seed( $fields ) : $rules_opt,
		'added'       => $added,
		'rekeyed'     => $rekeyed,
		'seeded'      => $seeded,
	);
}

/**
 * Verify phase 3 against the backup: the planned changes by name, and any other difference.
 *
 * @param array       $old_sources  sourceweb_sources in the backup.
 * @param array|false $old_summary  sourceweb_summary_rules in the backup.
 * @param array       $new_sources  sourceweb_sources now.
 * @param array|false $new_summary  sourceweb_summary_rules now.
 * @param array|false $field_rules  sourceweb_enrich_field_rules now.
 * @param string[]    $types        The sections now.
 * @param string[]    $fields       Enrichment field keys.
 * @return array{planned: string[], diffs: string[]}
 */
function sourceweb_rules_phase3_compare( array $old_sources, $old_summary, array $new_sources, $new_summary, $field_rules, array $types, array $fields ) {
	$planned = array();
	$diffs   = array();
	$o       = (array) ( $old_sources['sections'] ?? array() );
	$n       = (array) ( $new_sources['sections'] ?? array() );
	foreach ( $o as $t => $sec ) {
		if ( ! array_key_exists( $t, $n ) ) {
			$diffs[] = "section rule $t lost";
		} elseif ( $n[ $t ] !== $sec ) {
			$diffs[] = "section rule $t changed";
		}
	}
	foreach ( array_diff( array_keys( $n ), array_keys( $o ) ) as $t ) {
		if ( array(
			'categories' => array(),
			'tags'       => array(),
		) === $n[ $t ] && in_array( $t, $types, true ) ) {
			$planned[] = "section rule added for $t (empty: every category)";
		} else {
			$diffs[] = "section rule $t added with values";
		}
	}
	foreach ( $types as $t ) {
		if ( ! array_key_exists( $t, $n ) ) {
			$diffs[] = "section $t has no section rule";
		}
	}
	$rest_o = $old_sources;
	$rest_n = $new_sources;
	unset( $rest_o['sections'], $rest_n['sections'] );
	if ( $rest_o !== $rest_n ) {
		$diffs[] = 'sourceweb_sources (other than sections) changed';
	} else {
		$planned[] = 'tag rules unchanged (' . count( (array) ( $old_sources['topic_tags'] ?? array() ) ) . ')';
	}
	if ( is_array( $old_summary ) && isset( $old_summary['sections'] ) ) {
		$legacy = sourceweb_rules_summary_legacy( (array) ( $new_summary['sections'] ?? array() ) );
		if ( $legacy !== $old_summary['sections'] ) {
			$diffs[] = 'summary rules: the sections read by their old names differ from the backup';
		} else {
			$planned[] = 'summary rules keyed by post type (' . implode( ', ', array_map( fn( $a, $p ) => "$a → $p", sourceweb_rules_summary_alias(), array_keys( sourceweb_rules_summary_alias() ) ) ) . '), every value kept';
		}
		$go = $old_summary;
		$gn = is_array( $new_summary ) ? $new_summary : array();
		unset( $go['sections'], $gn['sections'] );
		if ( $go !== $gn ) {
			$diffs[] = 'summary rules: a global key changed';
		}
	} elseif ( $old_summary !== $new_summary ) {
		$diffs[] = 'summary rules changed (none were saved)';
	}
	if ( ! is_array( $field_rules ) ) {
		$diffs[] = 'field rules not seeded';
	} else {
		$seed = sourceweb_enrich_field_rules_seed( $fields );
		if ( $field_rules['priority'] !== $seed['priority'] ) {
			$diffs[] = 'trust order differs from the constants';
		}
		foreach ( $seed['fields'] as $f => $r ) {
			if ( ( $field_rules['fields'][ $f ] ?? null ) !== $r ) {
				$diffs[] = "field rule $f differs from the constants";
			}
		}
		if ( count( $seed['fields'] ) === count( (array) $field_rules['fields'] ) ) {
			$planned[] = 'field rules seeded: ' . count( $seed['fields'] ) . ' fields and a trust order of ' . count( $seed['priority'] ) . ' sources, equal to the workers\' constants';
		} else {
			$planned[] = 'field rules: ' . ( count( (array) $field_rules['fields'] ) - count( $seed['fields'] ) ) . ' set since for listing fields';
		}
	}
	return array(
		'planned' => $planned,
		'diffs'   => $diffs,
	);
}

/**
 * Undo phase 3 on the options as they are now: section rules the migration added and nobody filled are removed; the
 * summary rule sections go back to their old names; the field rules are removed (the code's rules apply again).
 *
 * @param array       $sources_opt sourceweb_sources now.
 * @param array|false $summary_opt sourceweb_summary_rules now.
 * @param string[]    $added       The section rules the migration added.
 * @return array{sources: array, summary: array|false, removed: string[], kept: string[]}
 */
function sourceweb_rules_phase3_undo( array $sources_opt, $summary_opt, array $added ) {
	$removed = array();
	$kept    = array();
	foreach ( $added as $t ) {
		if ( array(
			'categories' => array(),
			'tags'       => array(),
		) === ( $sources_opt['sections'][ $t ] ?? null ) ) {
			unset( $sources_opt['sections'][ $t ] );
			$removed[] = $t;
		} elseif ( isset( $sources_opt['sections'][ $t ] ) ) {
			$kept[] = $t; // filled in since: kept (it does no harm to the old code)
		}
	}
	if ( is_array( $summary_opt ) && isset( $summary_opt['sections'] ) && is_array( $summary_opt['sections'] ) ) {
		$summary_opt['sections'] = sourceweb_rules_summary_legacy( $summary_opt['sections'] );
	}
	return array(
		'sources' => $sources_opt,
		'summary' => $summary_opt,
		'removed' => $removed,
		'kept'    => $kept,
	);
}

/* ---------- Domain Trust Overrides & Feed Filtering ---------- */

/** Domain trust override choices. */
const SOURCEWEB_DOMAIN_TRUST_STATUSES = array(
	'allow'   => 'Allow (Auto-approve if checks pass)',
	'neutral' => 'Require Review (Hold in Review Queue)',
	'block'   => 'Discard (Block and Reject)',
);

/**
 * Return all domain trust overrides (keyed by host).
 *
 * @return array<string, array>
 */
function sourceweb_rules_domain_overrides() {
	if ( ! function_exists( 'sourceweb_publishers' ) ) {
		return array();
	}
	$all = sourceweb_publishers();
	$out = array();
	foreach ( $all as $host => $data ) {
		$st = (string) ( $data['status'] ?? 'neutral' );
		if ( in_array( $st, array( 'allow', 'block' ), true ) || ! empty( $data['manual_override'] ) ) {
			$out[ $host ] = array(
				'host'   => $host,
				'name'   => (string) ( $data['name'] ?? $host ),
				'status' => $st,
				'last'   => (string) ( $data['last'] ?? '' ),
			);
		}
	}
	return $out;
}

/**
 * Save a domain trust override.
 *
 * @param string $host   Domain host.
 * @param string $status 'allow', 'neutral', or 'block'.
 * @param string $name   Optional display name.
 * @return bool
 */
function sourceweb_rules_domain_override_save( $host, $status, $name = '' ) {
	$host = function_exists( 'sourceweb_host' ) ? sourceweb_host( $host ) : strtolower( trim( (string) $host ) );
	if ( '' === $host || ! in_array( $status, array( 'allow', 'neutral', 'block' ), true ) ) {
		return false;
	}
	$pubs = function_exists( 'sourceweb_publishers' ) ? sourceweb_publishers() : array();
	$prev = $pubs[ $host ] ?? array();
	$pubs[ $host ] = array_merge(
		array(
			'name'            => '' !== $name ? $name : $host,
			'count'           => 0,
			'first'           => function_exists( 'current_time' ) ? current_time( 'Y-m-d' ) : gmdate( 'Y-m-d' ),
			'last'            => '',
		),
		$prev,
		array(
			'status'          => $status,
			'manual_override' => true,
		)
	);
	if ( '' !== $name ) {
		$pubs[ $host ]['name'] = $name;
	}
	if ( function_exists( 'update_option' ) ) {
		update_option( defined( 'SOURCEWEB_PUB_OPTION' ) ? SOURCEWEB_PUB_OPTION : 'sourceweb_publishers', $pubs, false );
	}
	if ( function_exists( 'sourceweb_src_log' ) ) {
		sourceweb_src_log( 'publishers', "$host domain override → $status", $prev['status'] ?? 'neutral', $status );
	}
	return true;
}

/**
 * Delete a domain trust override.
 *
 * @param string $host Domain host.
 * @return bool
 */
function sourceweb_rules_domain_override_delete( $host ) {
	$host = function_exists( 'sourceweb_host' ) ? sourceweb_host( $host ) : strtolower( trim( (string) $host ) );
	$pubs = function_exists( 'sourceweb_publishers' ) ? sourceweb_publishers() : array();
	if ( ! isset( $pubs[ $host ] ) ) {
		return false;
	}
	unset( $pubs[ $host ]['manual_override'] );
	$pubs[ $host ]['status'] = 'neutral';
	if ( function_exists( 'update_option' ) ) {
		update_option( defined( 'SOURCEWEB_PUB_OPTION' ) ? SOURCEWEB_PUB_OPTION : 'sourceweb_publishers', $pubs, false );
	}
	if ( function_exists( 'sourceweb_src_log' ) ) {
		sourceweb_src_log( 'publishers', "$host domain override reset to neutral", '', 'neutral' );
	}
	return true;
}

/**
 * Return excluded tag or category filters for feeds.
 *
 * @param string $section Optional section (post type).
 * @return string[]
 */
function sourceweb_rules_feed_excluded_tags( $section = '' ) {
	$cfg = function_exists( 'sourceweb_sources_config' ) ? sourceweb_sources_config() : ( function_exists( 'get_option' ) ? (array) get_option( 'sourceweb_sources', array() ) : array() );
	if ( '' !== $section && isset( $cfg['sections'][ $section ]['excluded_tags'] ) ) {
		return array_values( (array) $cfg['sections'][ $section ]['excluded_tags'] );
	}
	return array_values( (array) ( $cfg['excluded_tags'] ?? array() ) );
}

/**
 * Save excluded tag or category filters for feeds.
 *
 * @param array  $tags    Array of tag slugs.
 * @param string $section Optional section.
 * @return bool
 */
function sourceweb_rules_feed_excluded_tags_save( array $tags, $section = '' ) {
	$cfg   = function_exists( 'sourceweb_sources_config' ) ? sourceweb_sources_config() : ( function_exists( 'get_option' ) ? (array) get_option( 'sourceweb_sources', array() ) : array() );
	$slugs = array_values( array_unique( array_filter( array_map( 'sanitize_title', $tags ) ) ) );
	if ( '' !== $section ) {
		if ( ! isset( $cfg['sections'][ $section ] ) ) {
			$cfg['sections'][ $section ] = array();
		}
		$cfg['sections'][ $section ]['excluded_tags'] = $slugs;
	} else {
		$cfg['excluded_tags'] = $slugs;
	}
	if ( function_exists( 'update_option' ) ) {
		update_option( 'sourceweb_sources', $cfg, false );
	}
	if ( function_exists( 'sourceweb_src_log' ) ) {
		sourceweb_src_log( 'rules', 'Excluded feed tags updated: ' . implode( ', ', $slugs ) );
	}
	return true;
}
