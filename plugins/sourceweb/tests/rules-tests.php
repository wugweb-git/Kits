<?php
/**
 * Phase 3 (Rules) checks, run by tests/run.php: the Rules model (rules-model.php) against the live values of 25 Oct
 * 2026 (fixtures/phase3_live_sample.json), the field rules seed against the workers' constants
 * (fixtures/enrich_field_rules_seed.json, the same file as the workers' tests), and the listing field group's local JSON.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) && 'cli' === PHP_SAPI ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput -- a command-line test runner.

$p3     = json_decode( file_get_contents( __DIR__ . '/fixtures/phase3_live_sample.json' ), true );
$seedfx = json_decode( file_get_contents( __DIR__ . '/fixtures/enrich_field_rules_seed.json' ), true );
$acf_gs = array_map( fn( $f ) => json_decode( file_get_contents( $f ), true ), glob( dirname( __DIR__, 2 ) . '/directoryweb/acf-json/group_directoryweb_listing*.json' ) );
$acf    = array( 'fields' => sourceweb_enrich_listing_groups_fields( $acf_gs, 'group_aw_listing' ) );
$fields = array_keys( $p3['enrich_fields'] );
$p3_order = array( 'sourceweb_news', 'sourceweb_legal', 'post', 'sourceweb_campaign', 'sourceweb_opportunity', 'sourceweb_listing' ); // The order of directoryweb_post_types().

// ---- sections from the post types ----
$types = sourceweb_rules_section_types( $p3['public_types'], array( 'sourceweb_press' ), $p3_order );
sourceweb_t( array( 'sourceweb_news', 'sourceweb_legal', 'post', 'sourceweb_campaign', 'sourceweb_opportunity', 'sourceweb_listing', 'sourceweb_press' ) === $types, 'sections: the 6 public content types (no page, no attachment) plus sourceweb_press, which opts in' );
sourceweb_t( array( 'sourceweb_news', 'sourceweb_legal', 'post', 'sourceweb_campaign', 'sourceweb_opportunity', 'sourceweb_listing', 'sourceweb_reports', 'sourceweb_press' ) === sourceweb_rules_section_types( array_merge( $p3['public_types'], array( 'sourceweb_reports' ) ), array( 'sourceweb_press' ), $p3_order ), 'a new public content type is a section by itself' );

// ---- the migration plan on live data ----
$src  = array(
	'sections'   => $p3['sections'],
	'topic_tags' => $p3['topic_tags'],
	'live'       => true,
);
$plan = sourceweb_rules_phase3_plan( $src, $p3['summary_rules'], false, $types, $fields );
sourceweb_t( 6 === count( $p3['sections'] ) && 7 === count( $plan['sources']['sections'] ), 'section rules: 6 before, 7 after' );
sourceweb_t(
	array( 'sourceweb_press' ) === $plan['added'] && array(
		'categories' => array(),
		'tags'       => array(),
	) === $plan['sources']['sections']['sourceweb_press'],
	'sourceweb_press added empty (every category)'
);
$same = true;
foreach ( $p3['sections'] as $t => $sec ) {
	$same = $same && $plan['sources']['sections'][ $t ] === $sec;
}
sourceweb_t( $same && array_keys( $p3['sections'] ) === array_slice( array_keys( $plan['sources']['sections'] ), 0, 6 ), 'the 6 section rules copied unchanged, in their order' );
$cats = array_map( fn( $s ) => count( $s['categories'] ), $plan['sources']['sections'] );
$tags = array_map( fn( $s ) => count( $s['tags'] ), $plan['sources']['sections'] );
sourceweb_t(
	array(
		'sourceweb_legal'       => 19,
		'post'           => 19,
		'sourceweb_opportunity' => 11,
		'sourceweb_listing'     => 8,
		'sourceweb_news'        => 19,
		'sourceweb_campaign'    => 19,
		'sourceweb_press'       => 0,
	) === $cats,
	'categories per section: 19/19/11/8/19/19, sourceweb_press every category'
);
sourceweb_t(
	array(
		'sourceweb_legal'       => 9,
		'post'           => 3,
		'sourceweb_opportunity' => 7,
		'sourceweb_listing'     => 29,
		'sourceweb_news'        => 0,
		'sourceweb_campaign'    => 0,
		'sourceweb_press'       => 0,
	) === $tags,
	'tags per section as live'
);
sourceweb_t( $plan['sources']['topic_tags'] === $p3['topic_tags'] && 1 === count( $p3['topic_tags'] ), 'the 1 tag rule unchanged' );
sourceweb_t( array( 'sourceweb_news', 'sourceweb_legal', 'post' ) === array_keys( $plan['summary']['sections'] ), 'summary rules keyed by post type' );
sourceweb_t(
	array(
		'news'     => 'sourceweb_news',
		'library'  => 'sourceweb_legal',
		'research' => 'post',
	) === $plan['rekeyed'],
	'news → sourceweb_news, library → sourceweb_legal, research → post'
);
sourceweb_t( 'news' === $plan['summary']['sections']['sourceweb_news']['alias'] && 100 === $plan['summary']['sections']['sourceweb_news']['min_words'] && 300 === $plan['summary']['sections']['post']['max_words'], 'alias kept, word counts kept (News 100–200, Research 160–300)' );
sourceweb_t( sourceweb_rules_summary_legacy( $plan['summary']['sections'] ) === $p3['summary_rules']['sections'], 'summary sections read by their old names: identical to live (sentence counts too)' );
$g_old = $p3['summary_rules'];
$g_new = $plan['summary'];
unset( $g_old['sections'], $g_new['sections'] );
sourceweb_t( $g_old === $g_new && 15 === count( $g_old ), 'the 15 global summary keys unchanged' );
sourceweb_t( $plan['seeded'] && 42 === count( $plan['field_rules']['fields'] ), 'field rules seeded: 42 fields' );

// The seed equals the workers' constants (the shared fixture) exactly.
sourceweb_tl( $seedfx['priority'] === $plan['field_rules']['priority'] && array( 'claim', 'website', 'darpan', 'wikidata', 'osm', 'social', 'awbi', 'google_places' ) === apply_filters( 'sourceweb_enrich_seed_priority', SOURCEWEB_ENRICH_SEED_PRIORITY ) && array( 'claim', 'website', 'wikidata', 'osm', 'social', 'google_places' ) === SOURCEWEB_ENRICH_SEED_PRIORITY, 'trust order = PRIORITY with a site layer (its bodies in their places); the plugin\'s own is generic' );
sourceweb_tl( $seedfx['field_rules'] === $plan['field_rules']['fields'], 'every seeded field rule equals the workers\' constants (enrich_field_rules_seed.json)' );
sourceweb_tl( 2 === $plan['field_rules']['fields']['phone']['multi'] && 'awbi' === $plan['field_rules']['fields']['pincode']['official'] && $plan['field_rules']['fields']['head']['ai'] && $plan['field_rules']['fields']['hours']['invite'] && $plan['field_rules']['fields']['linkedin']['social'], 'MULTI, OFFICIAL_AWBI, AI_FIELDS, INVITE_FIELDS, SOCIAL_FIELDS in the seed' );

// Running it twice changes nothing; a stored field rule is kept.
$again = sourceweb_rules_phase3_plan( $plan['sources'], $plan['summary'], $plan['field_rules'], $types, $fields );
sourceweb_t( $again['sources'] === $plan['sources'] && $again['summary'] === $plan['summary'] && ! $again['added'] && ! $again['rekeyed'] && ! $again['seeded'], 'migrating twice changes nothing' );
sourceweb_t( false === sourceweb_rules_phase3_plan( $src, false, false, $types, $fields )['summary'], 'no saved summary rules: nothing to rekey' );

// Verify: 0 differences; lost or changed values found.
$cmp = sourceweb_rules_phase3_compare( $src, $p3['summary_rules'], $plan['sources'], $plan['summary'], $plan['field_rules'], $types, $fields );
sourceweb_t( array() === $cmp['diffs'], 'verify: 0 differences (' . implode( '; ', $cmp['diffs'] ) . ')' );
sourceweb_t( 4 === count( $cmp['planned'] ), 'verify lists the 4 planned changes' );
$bad = $plan;
$bad['sources']['sections']['sourceweb_news']['tags'] = array( 'x' );
unset( $bad['sources']['sections']['post'] );
$bad['summary']['sections']['sourceweb_legal']['max_words'] = 250;
$bad['field_rules']['fields']['phone']['multi']      = 1;
$cmp = sourceweb_rules_phase3_compare( $src, $p3['summary_rules'], $bad['sources'], $bad['summary'], $bad['field_rules'], $types, $fields );
sourceweb_t( 5 === count( $cmp['diffs'] ), 'verify finds a changed and a lost section rule, a missing section, a changed summary rule and a changed field rule: ' . implode( '; ', $cmp['diffs'] ) );

// Rollback (undo) gives back the options of before, keeping a section rule filled in since.
$undo = sourceweb_rules_phase3_undo( $plan['sources'], $plan['summary'], $plan['added'] );
sourceweb_t( $undo['sources'] === $src && $undo['summary'] === $p3['summary_rules'] && array( 'sourceweb_press' ) === $undo['removed'], 'undo: section rules and summary rules as before' );
$filled = $plan['sources'];
$filled['sections']['sourceweb_press']['categories'][] = 'wildlife';
sourceweb_t( array( 'sourceweb_press' ) === sourceweb_rules_phase3_undo( $filled, $plan['summary'], $plan['added'] )['kept'], 'undo keeps a section rule filled in since' );

// ---- summary rules by post type ----
$v1     = $p3['summary_rules']['sections'];
$labels = array(
	'sourceweb_news'        => 'News',
	'sourceweb_legal'       => 'Library',
	'post'           => 'Resources',
	'sourceweb_campaign'    => 'Campaign Hub',
	'sourceweb_opportunity' => 'Opportunities',
	'sourceweb_listing'     => 'Directory',
	'sourceweb_press'       => 'Media & PR',
);
$by     = sourceweb_rules_summary_resolve( $v1, $plan['summary']['sections'], $labels );
sourceweb_t( array_keys( $labels ) === array_keys( $by ), 'by_type: one rule per section' );
sourceweb_t( 'news' === $by['sourceweb_news']['alias'] && 'research' === $by['post']['alias'] && 160 === $by['post']['min_words'], 'the old sections by their post type' );
sourceweb_t( 'sourceweb_news' === $by['sourceweb_press']['inherit'] && 100 === $by['sourceweb_press']['min_words'] && 200 === $by['sourceweb_campaign']['max_words'] && 'Media & PR' === $by['sourceweb_press']['label'], 'a section without its own rule inherits News' );
sourceweb_t( ! isset( $by['sourceweb_news']['min_sentences'] ), 'sentence counts are not sent by type' );
$own = $plan['summary']['sections'] + array(
	'sourceweb_campaign' => array(
		'label'     => 'Campaign Hub',
		'inherit'   => '',
		'min_words' => 40,
		'max_words' => 80,
	),
);
$by2 = sourceweb_rules_summary_resolve( $v1, $own, $labels );
sourceweb_t( '' === $by2['sourceweb_campaign']['inherit'] && 80 === $by2['sourceweb_campaign']['max_words'] && $by2['sourceweb_campaign']['structure'] === $v1['news']['structure'], 'a section with its own rule: its values, the rest from News' );

// ---- the Directory schema from the listing field groups ----
$orders = array_map( fn( $g ) => (int) $g['menu_order'], $acf_gs );
sort( $orders );
sourceweb_t( 8 === count( $acf_gs ) && range( 0, 7 ) === $orders && $acf['fields'] === sourceweb_enrich_listing_groups_fields( array_reverse( $acf_gs ), 'group_aw_listing' ), 'listing fields: 8 groups, read in menu_order whatever the file order' );
// The plugin alone (DirectoryWeb's acf-json, the enrichment fields SourceWeb itself names) and, when a site layer is given
// (SOURCEWEB_SITE_LAYER_DIR, see run.php), with the acf-json group that holds the fields a site adds. The second must equal
// the plugin as it was before DirectoryWeb 1.4.0, so the layer loses nothing.
$sourceweb_dir     = $GLOBALS['sw_layer_on'] ? (string) getenv( 'SOURCEWEB_SITE_LAYER_DIR' ) . '/directoryweb/acf-json/' : '';
$sourceweb_groups  = ( '' !== $sourceweb_dir && is_file( $sourceweb_dir . 'group_removed_in.json' ) ) ? array( json_decode( file_get_contents( $sourceweb_dir . 'group_removed_in.json' ), true ) ) : array();
$sourceweb_enrich  = array( 'registration', 'donate_url', 'volunteer_url', 'darpan_id', 'reg_80g', 'reg_12a', 'fcra' ); // named by the site layer, not by the plugin
$acf_aw     = array( 'fields' => sourceweb_enrich_listing_groups_fields( array_merge( $acf_gs, $sourceweb_groups ), 'group_aw_listing' ) );
$enrich_pl  = array_diff_key( $p3['enrich_fields'], array_flip( $sourceweb_enrich ) ); // plugin alone
$enrich_aw  = $p3['enrich_fields']; // plugin + site layer: the 42 of 25 Oct 2026
$names_pl   = array_column( $acf['fields'], 'name' );
$names_aw   = array_column( $acf_aw['fields'], 'name' );
sourceweb_t( 'directoryweb_email' === $acf['fields'][0]['name'] && 'field_aw_listing_msg_gov_state' === end( $acf['fields'] )['key'] && 51 === count( $acf['fields'] ), 'listing fields (plugin alone): Contact first, the government records message last, 51 fields and messages' );
sourceweb_tl( 'directoryweb_email' === $acf_aw['fields'][0]['name'] && 'field_aw_listing_msg_gov_state' === end( $acf_aw['fields'] )['key'] && 54 === count( $acf_aw['fields'] ), 'listing fields (with a site layer): Contact first, the government records message last, 54 fields and messages' );
sourceweb_tl( ! array_intersect( array( 'sourceweb_registration', 'sourceweb_donate_url', 'sourceweb_volunteer_url' ), $names_pl ) && array( 'sourceweb_volunteer_url', 'sourceweb_donate_url', 'sourceweb_registration' ) === array_values( array_diff( $names_aw, $names_pl ) ) && count( $names_pl ) + 3 === count( $names_aw ), 'old vs new: the layer returns exactly the registration number, Donate link and Volunteer link, nothing else' );
$schema_pl = sourceweb_enrich_schema_build( $acf['fields'], $enrich_pl, 'group_aw_listing', $p3['sections']['sourceweb_listing']['tags'], array( 'rescue' => 'Rescue' ) );
$schema    = sourceweb_enrich_schema_build( $acf_aw['fields'], $enrich_aw, 'group_aw_listing', $p3['sections']['sourceweb_listing']['tags'], array( 'rescue' => 'Rescue' ) );
$mapped_pl = array_filter( $schema_pl['fields'], fn( $f ) => (bool) $f['enrich'] );
$direct_pl = array_filter( $enrich_pl, fn( $e ) => in_array( $e[1], array_column( $schema_pl['fields'], 'name' ), true ) );
$mapped    = array_filter( $schema['fields'], fn( $f ) => (bool) $f['enrich'] );
$direct    = array_filter( $enrich_aw, fn( $e ) => in_array( $e[1], array_column( $schema['fields'], 'name' ), true ) );
sourceweb_t( 35 === count( $enrich_pl ) && count( $enrich_pl ) === count( $direct_pl ) + count( $schema_pl['special'] ) && 23 === count( $direct_pl ) && 12 === count( $schema_pl['special'] ), 'schema (plugin alone): ' . count( $direct_pl ) . ' of the ' . count( $enrich_pl ) . ' enrichment fields stored in an ACF field, ' . count( $schema_pl['special'] ) . ' in a special store' );
sourceweb_tl( 26 === count( $direct ) && 16 === count( $schema['special'] ), 'schema (with a site layer): 26 of the 42 enrichment fields stored in an ACF field, 16 in a special store (the four registration fields have no ACF field in the plugin)' );
sourceweb_tl( 26 === count( $mapped_pl ) && array( 'phone', 'whatsapp', 'emergency' ) === array_column( $schema_pl['fields'], 'enrich', 'name' )['directoryweb_phones'], 'the special stores Phone numbers, Opening hours and Photos are their listing fields too (plugin alone)' );
sourceweb_tl( 29 === count( $mapped ) && array( 'phone', 'whatsapp', 'emergency' ) === array_column( $schema['fields'], 'enrich', 'name' )['directoryweb_phones'], 'the special stores Phone numbers, Opening hours and Photos are their listing fields too (with a site layer)' );
sourceweb_tl( array( 'phone', 'whatsapp', 'emergency', 'pincode', 'hours', 'logo', 'photos', 'description', 'darpan_id', 'reg_80g', 'reg_12a', 'fcra', 'services', 'closed', 'place', 'merge_into' ) === array_column( $schema['special'], 'field' ), 'the 16 kept by code (with a site layer)' );
sourceweb_t( array( 'phone', 'whatsapp', 'emergency', 'pincode', 'hours', 'logo', 'photos', 'description', 'services', 'closed', 'place', 'merge_into' ) === array_column( $schema_pl['special'], 'field' ), 'the 12 kept by code (plugin alone)' );
sourceweb_t( 29 === count( $schema['listing_types'] ) && ! in_array( 'tab', array_column( $schema['fields'], 'type' ), true ), 'listing types; tabs and messages left out' );
$rows_pl = sourceweb_enrich_field_rule_rows( $schema_pl, $enrich_pl, $plan['field_rules']['fields'] );
$only_pl = array_filter( $rows_pl, fn( $r ) => 'Listing field' === $r['group'] );
sourceweb_t( 35 + count( $only_pl ) === count( $rows_pl ) && count( $only_pl ) === count( $schema_pl['fields'] ) - 26, 'field rules (plugin alone): 35 enrichment fields plus every listing field no enrichment fills (' . count( $only_pl ) . ')' );
$rows = sourceweb_enrich_field_rule_rows( $schema, $enrich_aw, $plan['field_rules']['fields'] );
$only = array_filter( $rows, fn( $r ) => 'Listing field' === $r['group'] );
sourceweb_tl( 42 + count( $only ) === count( $rows ) && count( $only ) === count( $schema['fields'] ) - 29 && 20 === count( $only ), 'field rules: 42 enrichment fields plus every listing field no enrichment fills (' . count( $only ) . ')' );
sourceweb_t( ! array_filter( $only, fn( $r ) => $r['rule']['on'] || $r['set'] ), 'listing fields without an enrichment field: rule off, not set' );
$acf2   = $acf['fields'];
$acf2[] = array(
	'name'  => 'sourceweb_tiktok',
	'label' => 'TikTok',
	'type'  => 'url',
);
$rows2  = sourceweb_enrich_field_rule_rows( sourceweb_enrich_schema_build( $acf2, $p3['enrich_fields'], 'g', array(), array() ), $p3['enrich_fields'], $plan['field_rules']['fields'] );
sourceweb_t( isset( $rows2['sourceweb_tiktok'] ) && false === $rows2['sourceweb_tiktok']['rule']['on'], 'a field added in wp-admin shows in Field rules with its rule off' );
sourceweb_t( ! isset( $rows2['directoryweb_gallery'] ) && ! isset( $rows2['directoryweb_email'] ) && isset( $rows2['photos'] ) && isset( $rows2['email'] ), 'a field filled by enrichment shows once, under its enrichment key' );

// ---- field rules from a form ----
$sk = $p3['source_keys'];
$r  = sourceweb_enrich_rule_clean(
	'founded',
	array(
		'apply'    => 'both',
		'official' => 'nowhere',
		'multi'    => 9,
		'sources'  => array( 'wikidata', 'x' ),
	),
	$sk,
	sourceweb_enrich_rule_seed( 'founded' )
);
sourceweb_t( 'empty' === $r['apply'] && '' === $r['official'] && 5 === $r['multi'] && array( 'wikidata' ) === $r['sources'], 'a field rule is checked: no "both" for a one-value field, a known official source, at most 5 values, known sources' );
sourceweb_t( sourceweb_enrich_rule_clean( 'email', sourceweb_enrich_rule_seed( 'email' ), $sk, sourceweb_enrich_rule_seed( 'email' ) ) === sourceweb_enrich_rule_seed( 'email' ), 'a field rule saved unchanged is unchanged' );
$pos = array();
foreach ( SOURCEWEB_ENRICH_SEED_PRIORITY as $i => $k ) {
	$pos[ $k ] = (string) ( $i + 1 );
}
sourceweb_t( SOURCEWEB_ENRICH_SEED_PRIORITY === sourceweb_enrich_priority_from_positions( $pos, $sk, SOURCEWEB_ENRICH_SEED_PRIORITY ), 'trust order saved unchanged is unchanged' );
$pos['osm'] = '1';
sourceweb_t( 'osm' === sourceweb_enrich_priority_from_positions( $pos, $sk, SOURCEWEB_ENRICH_SEED_PRIORITY )[0], 'trust order: a source moved to 1 comes first' );
sourceweb_t( SOURCEWEB_ENRICH_SEED_PRIORITY === sourceweb_enrich_priority_from_positions( array(), $sk, SOURCEWEB_ENRICH_SEED_PRIORITY ), 'trust order: nothing numbered keeps the order' );

// ---- the apply rule: the seeded rules decide exactly as the code did before phase 3 ----
$before = function ( $field, $conf, $protected, $empty, $phones, $alt, $place ) {
	if ( $protected || 'low' === $conf || 'closed' === $field || 'merge_into' === $field ) {
		return 'queue';
	}
	if ( 'place' === $field ) {
		return $place ? 'apply' : 'queue';
	}
	if ( in_array( $field, array( 'phone', 'whatsapp', 'emergency' ), true ) ) {
		return $phones ? 'both' : 'apply';
	}
	if ( $empty ) {
		return 'apply';
	}
	if ( in_array( $field, array( 'services', 'animals', 'areas_served' ), true ) ) {
		return 'both';
	}
	if ( in_array( $field, array( 'email', 'website' ), true ) && $alt ) {
		return 'both';
	}
	return 'queue';
};
$same   = true;
$n      = 0;
foreach ( $fields as $f ) {
	foreach ( array( 'high', 'medium', 'low' ) as $conf ) {
		foreach ( array( false, true ) as $prot ) {
			foreach ( array( false, true ) as $empty ) {
				foreach ( array( false, true ) as $phones ) {
					foreach ( array( false, true ) as $alt ) {
						foreach ( array( false, true ) as $place ) {
							$want = $before( $f, $conf, $prot, in_array( $f, array( 'whatsapp', 'emergency' ), true ) ? true : $empty, $phones, $alt, $place );
							$got  = sourceweb_enrich_mode_decide( $f, $plan['field_rules']['fields'][ $f ]['apply'], $conf, $prot, fn() => in_array( $f, array( 'whatsapp', 'emergency' ), true ) ? true : $empty, fn() => $phones, fn() => $alt, fn() => $place );
							$same = $same && $want === $got;
							++$n;
						}
					}
				}
			}
		}
	}
}
sourceweb_t( $same, "apply rules: the seeded field rules decide as the code did, in all $n cases" );
sourceweb_t( 'queue' === sourceweb_enrich_mode_decide( 'email', 'review', 'high', false, fn() => true, fn() => false, fn() => true, fn() => true ), 'apply rule "review": always a person' );
sourceweb_t( 'queue' === sourceweb_enrich_mode_decide( 'phone', 'empty', 'high', false, fn() => false, fn() => true, fn() => true, fn() => true ), 'apply rule "empty" on phones: a second number waits' );

sourceweb_t( 'queue' === sourceweb_enrich_mode_decide( 'merge_into', 'empty', 'high', false, fn() => true, fn() => false, fn() => true, fn() => true ), 'merge_into: always a person, whatever its rule says' );
sourceweb_t( 'review' === sourceweb_enrich_rule_clean( 'closed', array( 'apply' => 'empty' ), $sk, sourceweb_enrich_rule_seed( 'closed' ) )['apply'], 'closed and merge_into cannot be given another apply rule' );

// ---- tag rules ----
$live_rule        = $p3['topic_tags']['campaign-lab-animals-2026'];
list( $tr, $bad ) = sourceweb_rules_tag_rule_clean(
	array(
		'any'         => implode( "\n", $live_rule['any'] ),
		'hold'        => implode( "\r\n", $live_rule['hold'] ),
		'unless'      => implode( "\n", $live_rule['unless'] ),
		'hold_reason' => $live_rule['hold_reason'],
	)
);
sourceweb_t( $tr === $live_rule && ! $bad, 'the lab campaign tag rule saved unchanged from the form is unchanged' );
list( $tr, $bad ) = sourceweb_rules_tag_rule_clean(
	array(
		'any'  => 'a',
		'hold' => "ok\nbad(",
	)
);
sourceweb_t( array( 'bad(' ) === $bad && array( 'ok' ) === $tr['hold'] && ! isset( $tr['hold_reason'] ), 'a hold pattern that does not compile is refused' );
sourceweb_t( ! sourceweb_rules_pattern_ok( '\\h+lab' ) && ! sourceweb_rules_pattern_ok( 'foo++' ) && ! sourceweb_rules_pattern_ok( '(?>a)' ), 'PCRE-only patterns the workers cannot read are refused' );
sourceweb_t( sourceweb_rules_pattern_ok( 'a\\~b' ) && sourceweb_rules_pattern_ok( 'laboratory animals\\)? rules,? 2026' ) && sourceweb_rules_pattern_ok( 'a~b' ), 'patterns with ~ and the live hold pattern are accepted' );
sourceweb_t( ! sourceweb_rules_pattern_ok( '\\x{1F600}' ) && ! sourceweb_rules_pattern_ok( '\\e' ) && ! sourceweb_rules_pattern_ok( '\\cA' ) && ! sourceweb_rules_pattern_ok( '(?<n>a)' ) && ! sourceweb_rules_pattern_ok( '(?R)' ), 'escapes and groups Python re cannot compile are refused (Codex, #77)' );
sourceweb_t( sourceweb_rules_pattern_ok( '\\x41\\d+\\s\\bG\\.S\\.R\\.' ) && sourceweb_rules_pattern_ok( '\\\\d' ) && sourceweb_rules_pattern_ok( '(?P<n>a)(?<=b)(?<!c)' ), 'Python-compatible escapes and lookbehinds are accepted' );
$en_src = (string) file_get_contents( dirname( __DIR__ ) . '/includes/enhance/directory/enrichment.php' );
$pp_at  = strpos( $en_src, 'function sourceweb_enrich_policy_pass' );
$pp_src = false === $pp_at ? '' : substr( $en_src, $pp_at, 2500 );
sourceweb_t( false !== strpos( $pp_src, 'sourceweb_enrich_field_rule( $r[\'field\'] )' ) && false !== strpos( $pp_src, 'sourceweb_enrich_allowed_sources(' ), 'the policy pass rechecks the field rule and its sources before applying queued rows (Codex, #77)' );

// ---- listing fields added in wp-admin: which can be enabled, and how their values are written ----
// WordPress's sanitizers, as plain stand-ins (no WordPress here).
if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $v ) { // phpcs:ignore Universal.Files.SeparateFunctionsFromOO.Mixed, WordPress.NamingConventions.PrefixAllGlobals -- a test stand-in for core's function
		return trim( strip_tags( (string) $v ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- test stand-in
	}
}
if ( ! function_exists( 'sanitize_textarea_field' ) ) {
	function sanitize_textarea_field( $v ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- a test stand-in for core's function
		return trim( strip_tags( (string) $v ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- test stand-in
	}
}
if ( ! function_exists( 'esc_url_raw' ) ) {
	function esc_url_raw( $v ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- a test stand-in for core's function
		return preg_match( '#^https?://#', (string) $v ) ? (string) $v : '';
	}
}
if ( ! function_exists( 'sanitize_email' ) ) {
	function sanitize_email( $v ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- a test stand-in for core's function
		return filter_var( $v, FILTER_VALIDATE_EMAIL ) ? (string) $v : '';
	}
}
sourceweb_t( '' === sourceweb_enrich_acf_not_writable( 'url' ) && '' !== sourceweb_enrich_acf_not_writable( 'repeater' ) && '' !== sourceweb_enrich_acf_not_writable( 'gallery' ), 'text-like ACF fields can be enabled; repeaters and galleries cannot' );
sourceweb_t( 'https://tiktok.com/@bc' === sourceweb_enrich_acf_value( 'url', ' https://tiktok.com/@bc ' ) && '' === sourceweb_enrich_acf_value( 'url', 'javascript:x' ), 'URL values cleaned' );
sourceweb_t( '20261025' === sourceweb_enrich_acf_value( 'date_picker', '2026-10-25' ) && '' === sourceweb_enrich_acf_value( 'date_picker', '2026-02-30' ), 'dates stored as ACF does (Ymd), impossible dates refused' );
sourceweb_t( '12' === sourceweb_enrich_acf_value( 'number', '12' ) && '' === sourceweb_enrich_acf_value( 'number', 'twelve' ) && '' === sourceweb_enrich_acf_value( 'repeater', 'x' ), 'numbers checked; other types never written' );
$acf3   = $acf['fields'];
$acf3[] = array( 'name' => 'sourceweb_tiktok', 'label' => 'TikTok', 'type' => 'url' );
$acf3[] = array( 'name' => 'sourceweb_branches', 'label' => 'Branches', 'type' => 'repeater' );
$set    = $plan['field_rules']['fields'] + array( 'sourceweb_tiktok' => array_merge( sourceweb_enrich_rule_off(), array( 'on' => true, 'apply' => 'empty' ) ), 'sourceweb_branches' => array_merge( sourceweb_enrich_rule_off(), array( 'on' => true ) ) );
$rows3  = sourceweb_enrich_field_rule_rows( sourceweb_enrich_schema_build( $acf3, $p3['enrich_fields'], 'g', array(), array() ), $p3['enrich_fields'], $set );
sourceweb_t( $rows3['sourceweb_tiktok']['rule']['on'] && '' === $rows3['sourceweb_tiktok']['why'], 'a URL field added in wp-admin can be switched on' );
sourceweb_t( false === $rows3['sourceweb_branches']['rule']['on'] && '' !== $rows3['sourceweb_branches']['why'], 'a repeater added in wp-admin stays off, with the reason shown' );
$g = array( array( 'key' => 'google_places' ), array( 'key' => 'website' ) );
sourceweb_t( array() === sourceweb_enrich_allowed_sources( array( array( 'key' => 'google_places' ) ), array( 'website' ) ) && array( array( 'key' => 'website' ) ) === sourceweb_enrich_allowed_sources( $g, array( 'website' ) ), 'a source allow list without Google drops Google (place ID and Maps link too)' );
sourceweb_t( $g === sourceweb_enrich_allowed_sources( $g, array() ) && 2 === count( sourceweb_enrich_allowed_sources( $g, array( 'google_places', 'website' ) ) ), 'no allow list keeps every source; an allow list naming Google keeps it' );
$sra_src = (string) file_get_contents( dirname( __DIR__ ) . '/includes/enhance/summary-rules-admin.php' );
sourceweb_t( false === strpos( $sra_src, 'saved (no change)' ), 'an unchanged summary rules save writes no change-log entry (round trip)' );
