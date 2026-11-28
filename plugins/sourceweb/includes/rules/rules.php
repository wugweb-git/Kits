<?php
/**
 * Sourcing restructure, phase 3 (Rules; owner, 25 Oct 2026): the WordPress side of the Rules model (rules-model.php).
 *
 * - Sections come from WordPress: the registered public post types (not page or attachment) and the ones that opt in
 *   with add_post_type_support( $type, 'sourceweb-section' ). Media & PR (the press type, not public) opts in here (decision 12).
 * - The sourcing policy gains sections_v2 (one entry per section: post type, label, the workers' item type, allowed
 *   categories and tags, the tag rules it may use, the summary rule it follows) and schema.rules = 2.
 * - GET sourceweb/v1/summary-rules gains by_type; GET sourceweb/v1/enrich/config gains schema, priority and field_rules.
 * - All of it from the phase 3 migration on (wp sourceweb migrate --phase=3); before it, the site and its payloads are
 *   as they were.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The option holding the Directory enrichment field rules and trust order. */
const SOURCEWEB_ENRICH_RULES_OPTION = 'sourceweb_enrich_field_rules';

/** The listing's first ACF field group; every group whose key starts with it is a listing group (one box each). */
const SOURCEWEB_ENRICH_LISTING_GROUP = 'group_directoryweb_listing';

// Media & PR is a section (owner's decision 12): it is not public, so it opts in. After press.php registers it.
add_action(
	'init',
	function () {
		$press = sourceweb_type( 'press' );
		if ( '' !== $press && post_type_exists( $press ) ) {
			add_post_type_support( $press, 'sourceweb-section' );
		}
	},
	20
);

/** Whether the phase 3 migration has run on this site. */
function sourceweb_rules_live() {
	return function_exists( 'sourceweb_sourcing_phase' ) && sourceweb_sourcing_phase() >= 3;
}

/**
 * The sections: post type => [label, the workers' item type ('' = the workers never file items there)]. From the
 * phase 3 migration, the site's content types (public, or opted in); before it, the six of directoryweb_post_types() as before.
 *
 * @param bool $from_types The content types whatever the phase (the migration's dry run).
 * @return array<string, array{label: string, worker_type: string}>
 */
function sourceweb_rules_sections( $from_types = false ) {
	static $memo = array();
	$live = $from_types || sourceweb_rules_live();
	if ( isset( $memo[ (int) $live ] ) && did_action( 'init' ) ) {
		return $memo[ (int) $live ];
	}
	$order = function_exists( 'directoryweb_post_types' ) ? array_keys( directoryweb_post_types() ) : array();
	$types = $live ? sourceweb_rules_section_types( array_values( get_post_types( array( 'public' => true ) ) ), array_values( get_post_types_by_support( 'sourceweb-section' ) ), $order ) : $order;
	$out   = array();
	foreach ( $types as $t ) {
		$obj       = get_post_type_object( $t );
		$own       = function_exists( 'directoryweb_post_types' ) ? ( directoryweb_post_types()[ $t ][1] ?? '' ) : '';
		$out[ $t ] = array(
			'label'       => '' !== $own ? $own : ( $obj ? (string) $obj->labels->name : $t ),
			'worker_type' => (string) ( sourceweb_rules_worker_types()[ $t ] ?? '' ),
		);
	}
	if ( did_action( 'init' ) ) {
		$memo[ (int) $live ] = $out;
	}
	return $out;
}

/**
 * Section post type => label.
 *
 * @param bool $from_types As sourceweb_rules_sections().
 * @return array
 */
function sourceweb_rules_section_labels( $from_types = false ) {
	return array_map( fn( $s ) => $s['label'], sourceweb_rules_sections( $from_types ) );
}

/**
 * The address of a part of the Rules tab (before the phase 3 migration: the old tab).
 *
 * @param string $part sections, summary or enrich.
 * @param array  $args More query arguments.
 * @return string
 */
function sourceweb_rules_url( $part = 'sections', array $args = array() ) {
	$q = sourceweb_rules_live() ? array(
		'tab'  => 'rules',
		'part' => $part,
	) : array( 'tab' => $part );
	return add_query_arg( array_merge( array( 'page' => 'sourceweb-sourcing' ), $q, $args ), admin_url( 'admin.php' ) );
}

/* ---------- Summary rules by post type ---------- */

/**
 * Each section's summary rule (post type => rule), resolved: the old sections by their post type, and every other
 * section with its own rule or the inherited News rule.
 *
 * @return array
 */
function sourceweb_rules_summary_by_type() {
	$saved = get_option( SOURCEWEB_SUMMARY_RULES_OPTION );
	return sourceweb_rules_summary_resolve( sourceweb_summary_rules()['sections'], is_array( $saved ) ? (array) ( $saved['sections'] ?? array() ) : array(), sourceweb_rules_section_labels() );
}

/* ---------- Directory enrichment field rules and schema ---------- */

/** The enrichment source keys. */
function sourceweb_enrich_source_keys() {
	return array_keys( sourceweb_enrich_sources() );
}

/**
 * The field rules and trust order in force: the option from phase 3, else the seed (today's constants).
 * Every stored rule is read through the same checks as a form.
 *
 * @return array{priority: string[], fields: array}
 */
function sourceweb_enrich_field_rules() {
	static $memo = array();
	$saved = sourceweb_rules_live() ? get_option( SOURCEWEB_ENRICH_RULES_OPTION ) : false; // before phase 3 (or after its rollback): the code's rules
	$key   = md5( (string) wp_json_encode( $saved ) );
	if ( isset( $memo[ $key ] ) ) {
		return $memo[ $key ]; // read once per request (the results endpoint asks for each proposal)
	}
	$seed = sourceweb_enrich_field_rules_seed( array_keys( sourceweb_enrich_fields() ) );
	if ( ! is_array( $saved ) || empty( $saved['fields'] ) ) {
		$memo[ $key ] = $seed;
		return $seed;
	}
	$src = sourceweb_enrich_source_keys();
	$out = array(
		'priority' => array_values( array_intersect( array_map( 'strval', (array) ( $saved['priority'] ?? array() ) ), $src ) ),
		'fields'   => array(),
	);
	if ( ! $out['priority'] ) {
		$out['priority'] = $seed['priority'];
	}
	foreach ( (array) $saved['fields'] as $f => $r ) {
		$base                = $seed['fields'][ $f ] ?? sourceweb_enrich_rule_off();
		$out['fields'][ $f ] = sourceweb_enrich_rule_clean( (string) $f, (array) $r, $src, $base );
	}
	foreach ( $seed['fields'] as $f => $r ) { // an enrichment field added in code later: its seeded rule
		if ( ! isset( $out['fields'][ $f ] ) ) {
			$out['fields'][ $f ] = $r;
		}
	}
	$memo[ $key ] = $out;
	return $out;
}

/**
 * One field's rule (the seed for an enrichment field without one; off for any other field).
 *
 * @param string $field Field key.
 * @return array
 */
function sourceweb_enrich_field_rule( $field ) {
	$rules = sourceweb_enrich_field_rules()['fields'];
	if ( isset( $rules[ $field ] ) ) {
		return $rules[ $field ];
	}
	return isset( sourceweb_enrich_fields()[ $field ] ) ? sourceweb_enrich_rule_seed( $field ) : sourceweb_enrich_rule_off();
}

/**
 * The listing's fields across its field groups (the first group and its address, … groups; one box each), in
 * menu_order: from ACF (Secure Custom Fields) when it is active, so a field added in wp-admin is there; else from the
 * groups' local JSON.
 *
 * @return array
 */
function sourceweb_enrich_listing_acf_fields() {
	if ( function_exists( 'acf_get_field_groups' ) && function_exists( 'acf_get_fields' ) ) {
		$groups = array();
		foreach ( (array) acf_get_field_groups() as $g ) {
			if ( is_array( $g ) && 0 === strpos( (string) ( $g['key'] ?? '' ), SOURCEWEB_ENRICH_LISTING_GROUP ) ) {
				$g['fields'] = (array) acf_get_fields( $g['key'] );
				$groups[]    = $g;
			}
		}
		$f = sourceweb_enrich_listing_groups_fields( $groups, SOURCEWEB_ENRICH_LISTING_GROUP );
		if ( $f ) {
			return $f;
		}
	}
	$groups = array();
	$dir    = ( defined( 'DIRECTORYWEB_DIR' ) ? DIRECTORYWEB_DIR : dirname( __DIR__, 3 ) . '/directoryweb/' ) . 'acf-json/'; // the listing field groups are DirectoryWeb's
	foreach ( (array) glob( $dir . SOURCEWEB_ENRICH_LISTING_GROUP . '*.json' ) as $file ) {
		$json = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions -- a local file
		if ( is_array( $json ) ) {
			$groups[] = $json;
		}
	}
	return sourceweb_enrich_listing_groups_fields( $groups, SOURCEWEB_ENRICH_LISTING_GROUP );
}

/** The Directory schema (rules-model.php sourceweb_enrich_schema_build) for enrich/config; built once per request. */
function sourceweb_enrich_schema() {
	static $memo = null;
	if ( null !== $memo && did_action( 'init' ) ) {
		return $memo;
	}
	$secs  = function_exists( 'sourceweb_sources_config' ) ? (array) ( sourceweb_sources_config()['sections'] ?? array() ) : array();
	$listing = sourceweb_type( 'listing' );
	$types   = '' !== $listing ? (array) ( $secs[ $listing ]['tags'] ?? array() ) : array();
	$out   = sourceweb_enrich_schema_build( sourceweb_enrich_listing_acf_fields(), sourceweb_enrich_fields(), SOURCEWEB_ENRICH_LISTING_GROUP, $types, (array) apply_filters( 'sourceweb_enrich_services', array() ) ); // slug => name of the services a listing can offer; a site supplies them
	if ( did_action( 'init' ) ) {
		$memo = $out;
	}
	return $out;
}

/**
 * Listing fields added in wp-admin whose field rule is on (phase 3): field name => [label, meta key, group, ACF type],
 * the shape of sourceweb_enrich_fields(). Only types enrichment can write (SOURCEWEB_ENRICH_ACF_WRITABLE).
 *
 * @return array
 */
function sourceweb_enrich_listing_extra_fields() {
	if ( ! sourceweb_rules_live() ) {
		return array();
	}
	$rules = sourceweb_enrich_field_rules()['fields'];
	$out   = array();
	foreach ( sourceweb_enrich_schema()['fields'] as $f ) {
		if ( $f['enrich'] || isset( sourceweb_enrich_fields()[ $f['name'] ] ) || empty( $rules[ $f['name'] ]['on'] ) || '' !== sourceweb_enrich_acf_not_writable( $f['type'] ) ) {
			continue;
		}
		$out[ $f['name'] ] = array( $f['label'], $f['name'], 'Listing field', $f['type'] );
	}
	return $out;
}

/** Every field enrichment may fill: the built-in fields and the listing fields switched on in Field rules. */
function sourceweb_enrich_fields_all() {
	return sourceweb_enrich_fields() + sourceweb_enrich_listing_extra_fields();
}


/* ---------- The sourcing policy: sections_v2 ---------- */

/**
 * One entry per section for the workers (beside the v1 sections dict, built from the same option).
 *
 * @return array[]
 */
function sourceweb_rules_sections_v2() {
	$c    = sourceweb_sources_config();
	$secs = (array) ( $c['sections'] ?? array() );
	$tags = (array) ( $c['topic_tags'] ?? array() );
	$by   = sourceweb_rules_summary_by_type();
	$out  = array();
	foreach ( sourceweb_rules_sections() as $t => $s ) {
		$allowed_tags = array_values( array_map( 'strval', (array) ( $secs[ $t ]['tags'] ?? array() ) ) );
		$out[]        = array(
			'post_type'   => $t,
			'label'       => $s['label'],
			'worker_type' => $s['worker_type'],
			'categories'  => array_values( array_map( 'strval', (array) ( $secs[ $t ]['categories'] ?? array() ) ) ),
			'tags'        => $allowed_tags,
			'tag_rules'   => array_values( array_intersect( array_map( 'strval', array_keys( $tags ) ), $allowed_tags ) ),
			'summary'     => '' !== (string) ( $by[ $t ]['inherit'] ?? '' ) ? (string) $by[ $t ]['inherit'] : $t,
		);
	}
	return $out;
}

add_filter(
	'sourceweb_sourcing_policy',
	function ( $data ) {
		if ( ! sourceweb_rules_live() || ! isset( $data['config'] ) || ! is_array( $data['config'] ) ) {
			return $data;
		}
		$schema                        = isset( $data['config']['schema'] ) && is_array( $data['config']['schema'] ) ? $data['config']['schema'] : array();
		$data['config']['schema']      = $schema + array( 'rules' => 2 );
		$data['config']['sections_v2'] = sourceweb_rules_sections_v2();
		return $data;
	},
	20 // after the lists (sourcing-lists.php) build config
);

/*
 * Sources sync copies the summary rules and the Directory schema too (phase 3): a save of either starts it, as a save
 * of the lists does (sourcing-lists.php sourceweb_sources_sync_soon).
 */
foreach ( array( 'sourceweb_summary_rules', SOURCEWEB_ENRICH_RULES_OPTION ) as $sourceweb_rules_sync_option ) {
	add_action( 'add_option_' . $sourceweb_rules_sync_option, fn() => function_exists( 'sourceweb_sources_sync_soon' ) && sourceweb_rules_live() ? sourceweb_sources_sync_soon() : null );
	add_action( 'update_option_' . $sourceweb_rules_sync_option, fn() => function_exists( 'sourceweb_sources_sync_soon' ) && sourceweb_rules_live() ? sourceweb_sources_sync_soon() : null );
}
unset( $sourceweb_rules_sync_option );
