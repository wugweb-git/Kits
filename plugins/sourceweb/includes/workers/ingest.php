<?php
/**
 * Ingest endpoint for the sourcing workers.
 *
 * POST /wp-json/sourceweb/v1/ingest  (Application Password auth, user needs edit_posts)
 * Everything lands as "pending" (Pending Review). Nothing is ever auto-published.
 * Terms (categories and tags from the section's lists, source_type, city) are only assigned if they already exist;
 * unknown ones are skipped and returned in "ignored_terms".
 *
 * Body (JSON):
 * {
 *   "type": "news|legal|research|listing",
 *   "title": "...", "summary": "2–3 lines in our own words",
 *   "source_url": "...", "source_name": "...", "source_date": "YYYY-MM-DD",
 *   "categories": ["..."], "tags": ["judgment"], "source_type": "Supreme Court", "city": "delhi",
 *   "court": "supreme-court", "document_url": "https://...pdf"   (Library only; its type is a tag, e.g. "judgment"),
 *   "listing": { "phone": "", "whatsapp": "", "email": "", "website": "", "area": "", "services": "" }
 * }
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Find an existing post by source URL (any status) to avoid duplicates.
 *
 * @param string $post_type Post type.
 * @param string $url       Source URL.
 * @return int Post ID or 0.
 */
function sourceweb_find_by_source( $post_type, $url ) {
	if ( ! $url ) {
		return 0;
	}
	$ids = get_posts(
		array(
			// Every section, not just $post_type: an item moved from Legal Watch to News must not come back as a new Legal item.
			'post_type'      => sourceweb_is_type( $post_type, 'listing' ) ? $post_type : sourceweb_item_types(),
			// Trash included (12 Oct 2026): a trashed item must not come back as new if the workers' memory is lost.
			'post_status'    => array( 'publish', 'pending', 'draft', 'private', 'future', 'trash' ),
			'meta_key'       => 'sourceweb_source_url', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- needed here and bounded; see the surrounding code.
			'meta_value'     => $url, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- needed here and bounded; see the surrounding code.
			'fields'         => 'ids',
			'posts_per_page' => 1,
			'no_found_rows'  => true,
		)
	);
	if ( $ids ) {
		return (int) $ids[0];
	}
	// A press release of a host the site named (filter sourceweb_release_hosts) under another address is a duplicate.
	$prid = function_exists( 'sourceweb_src_release_id' ) ? sourceweb_src_release_id( $url ) : '';
	$rel  = sourceweb_release_host_of( $url );
	if ( '' === $prid || ! $rel || sourceweb_is_type( $post_type, 'listing' ) ) {
		return 0;
	}
	$ids = get_posts(
		array(
			'post_type'      => sourceweb_item_types(),
			'post_status'    => array( 'publish', 'pending', 'draft', 'private', 'future', 'trash' ),
			'meta_key'       => 'sourceweb_source_url', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- needed here and bounded; see the surrounding code.
			'meta_value'     => '^https?://([a-z0-9-]+\\.)*' . preg_quote( $rel['host'] ) . '/.*[?&]' . preg_replace_callback( '/[a-z]/i', static fn( $c ) => '[' . strtoupper( $c[0] ) . strtolower( $c[0] ) . ']', $rel['id_param'] ) . '=' . $prid . '([^0-9]|$)', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- needed here and bounded; see the surrounding code.
			'meta_compare'   => 'REGEXP',
			'fields'         => 'ids',
			'posts_per_page' => 1,
			'no_found_rows'  => true,
		)
	);
	return $ids ? (int) $ids[0] : 0;
}

/**
 * Assign only terms that already exist (matched by slug, then name). Never creates terms.
 *
 * @param int    $post_id  Post ID.
 * @param array  $values   Term names or slugs as received.
 * @param string $taxonomy Taxonomy.
 * @param array  $ignored  Collects unknown values, keyed by taxonomy.
 */
function sourceweb_assign_existing_terms( $post_id, array $values, $taxonomy, array &$ignored ) {
	$ids = array();
	foreach ( $values as $value ) {
		$value = sanitize_text_field( (string) $value );
		if ( '' === $value ) {
			continue;
		}
		$term = get_term_by( 'slug', sanitize_title( $value ), $taxonomy );
		if ( ! $term ) {
			$term = get_term_by( 'name', $value, $taxonomy );
		}
		if ( $term ) {
			$ids[] = (int) $term->term_id;
		} else {
			$ignored[ $taxonomy ][] = $value;
		}
	}
	if ( $ids ) {
		wp_set_object_terms( $post_id, array_unique( $ids ), $taxonomy );
	}
}

/**
 * A Library item already holding this notification number ("G.S.R. 864(E)", "GSR 864 (E)" ... compared without spaces
 * and dots), in any state but the bin; 0 when none.
 *
 * @param string $number Notification number.
 * @return int
 */
function sourceweb_legal_by_number( $number ) {
	global $wpdb;
	$key = strtoupper( preg_replace( '/[^0-9A-Z]/i', '', (string) $number ) );
	if ( ! preg_match( '/\d/', $key ) || ! preg_match( '/(\d+)/', $key, $d ) ) {
		return 0;
	}
	if ( '' === sourceweb_type( 'library' ) ) {
		return 0; // no Library type on this site
	}
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT m.post_id, m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type = %s AND p.post_status <> 'trash' WHERE m.meta_key = 'sourceweb_legal_number' AND m.meta_value LIKE %s", sourceweb_type( 'library' ), '%' . $wpdb->esc_like( $d[1] ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( (array) $rows as $r ) {
		if ( strtoupper( preg_replace( '/[^0-9A-Z]/i', '', (string) $r->meta_value ) ) === $key ) {
			return (int) $r->post_id;
		}
	}
	return 0;
}

/**
 * Handle an ingest request.
 *
 * @param WP_REST_Request $req Request.
 * @return WP_REST_Response|WP_Error
 */
function sourceweb_ingest( WP_REST_Request $req ) {
	if ( 'press' === $req->get_param( 'type' ) && function_exists( 'sourceweb_press_ingest' ) ) {
		return sourceweb_press_ingest( $req ); // coverage of the site found by the press-discovery worker: drafts to review
	}
	// The worker's kind of item => the role the site gives a content type (post-type-roles.php); research is WordPress's own post.
	$roles = array(
		'news'        => 'news',
		'legal'       => 'library',
		'listing'     => 'listing',
		'opportunity' => 'opportunity',
	);
	$kind  = (string) $req->get_param( 'type' );
	if ( ! isset( $roles[ $kind ] ) && 'research' !== $kind ) {
		return new WP_Error( 'sourceweb_bad_type', 'type must be news, legal, research, listing or opportunity', array( 'status' => 400 ) );
	}
	$type = 'research' === $kind ? 'post' : sourceweb_type( $roles[ $kind ] ); // Resources; tagged Research below
	// This plugin does not register the News, Library, Directory or Opportunity types (a site's own plugin or DirectoryWeb do): a site without the type gets a clear answer, not an insert into a type that is not there.
	if ( '' === $type || ! post_type_exists( $type ) ) {
		return new WP_Error( 'sourceweb_type_missing', 'This site has no content type for that kind of item (' . $kind . ').', array( 'status' => 422 ) );
	}
	$is_listing     = sourceweb_is_type( $type, 'listing' );
	$is_library     = sourceweb_is_type( $type, 'library' );
	$is_opportunity = sourceweb_is_type( $type, 'opportunity' );
	$is_news        = sourceweb_is_type( $type, 'news' );

	$title      = sanitize_text_field( (string) $req->get_param( 'title' ) );
	$summary    = sanitize_textarea_field( (string) $req->get_param( 'summary' ) );
	// The workers mark legal summaries "[Needs legal review]": an internal flag, never part of the published text.
	$legal_flag = false !== strpos( $summary, '[Needs legal review]' );
	$summary    = trim( str_replace( '[Needs legal review]', '', $summary ) );
	if ( 'post' === $type || $is_news || $is_library ) {
		$summary = sourceweb_whole_sentences( $summary ); // never a tail cut off mid-sentence (content-helpers.php)
	}
	$source_url = esc_url_raw( (string) $req->get_param( 'source_url' ) );

	if ( '' === $title ) {
		return new WP_Error( 'sourceweb_no_title', 'title is required', array( 'status' => 400 ) );
	}
	if ( ! $is_listing && '' === $source_url ) {
		return new WP_Error( 'sourceweb_no_source', 'source_url is required for cards', array( 'status' => 400 ) );
	}

	$existing = sourceweb_find_by_source( $type, $source_url );
	if ( $existing ) {
		return new WP_REST_Response( array( 'status' => 'duplicate', 'id' => $existing ), 200 );
	}
	// A Gazette notification we already hold under the same number (G.S.R. / S.O. ...(E)), whatever its title or source
	// (the same draft rules can come in twice, from the Gazette and from the agency).
	$number = sanitize_text_field( (string) $req->get_param( 'legal_number' ) );
	if ( $is_library && '' !== $number ) {
		$held = sourceweb_legal_by_number( $number );
		if ( $held ) {
			return new WP_REST_Response( array( 'status' => 'duplicate', 'id' => $held ), 200 );
		}
	}
	// Same story: the same normalised title dated within a day either side, drafts included (relevance.php).
	if ( ! $is_listing && function_exists( 'sourceweb_find_by_title' ) ) {
		$existing = sourceweb_find_by_title( sourceweb_item_types(), $title, (string) $req->get_param( 'source_date' ) );
		if ( $existing ) {
			return new WP_REST_Response( array( 'status' => 'duplicate', 'id' => $existing ), 200 );
		}
	}

	// Sourcing policy (News → Sourcing): blocked publishers and, when switched on, the keyword filter.
	if ( function_exists( 'sourceweb_sourcing_gate' ) && function_exists( 'sourceweb_sourced_types' ) && in_array( $type, sourceweb_sourced_types(), true ) ) {
		$verdict = sourceweb_sourcing_gate( $source_url, (string) $req->get_param( 'source_name' ), (string) $req->get_param( 'feed' ), $title . ' ' . $summary );
		if ( $verdict ) {
			return new WP_REST_Response( array( 'status' => $verdict ), 200 );
		}
	}

	// Not News (owner, 20 Oct 2026): archive or tag pages, and job vacancies from sources that are not opportunity
	// sources, are never created; they go to the Rejected log (relevance.php).
	if ( ! $is_listing && function_exists( 'sourceweb_not_news_reason' ) ) {
		$why = sourceweb_not_news_reason( $title, $source_url, $type );
		if ( $why ) {
			sourceweb_relevance_log_one( $title, $source_url, $why, (string) $req->get_param( 'type' ), (string) $req->get_param( 'feed' ) );
			return new WP_REST_Response( array( 'status' => 'filtered', 'reason' => $why ), 200 );
		}
	}
	if ( $is_news && function_exists( 'sourceweb_news_title_tail' ) ) {
		$title = sourceweb_news_title_tail( $title, (string) $req->get_param( 'source_name' ) ); // no "| India News", "- Blog" tail
	}

	// Backfill (owner, 9 Oct 2026): older items for review only — never before the floor, never published or merged here.
	$backfill = (bool) $req->get_param( 'backfill' );
	if ( $backfill ) {
		$floor = (string) get_option( 'sourceweb_backfill_floor', '2025-11-01' );
		$day   = substr( (string) $req->get_param( 'source_date' ), 0, 10 );
		if ( $is_opportunity || ( $day && $day < $floor ) ) {
			return new WP_REST_Response( array( 'status' => 'filtered' ), 200 );
		}
	}

	$place_item = array(
		'title'       => $title,
		'summary'     => $summary,
		'source_url'  => $source_url,
		'source_name' => (string) $req->get_param( 'source_name' ),
		'feed'        => (string) $req->get_param( 'feed' ),
		'kind'        => (string) $req->get_param( 'type' ),
	);
	$target_type = function_exists( 'sourceweb_place_post_type' ) ? sourceweb_place_post_type( $type, $place_item ) : $type; // the place's type; the item's own when no route is set (places/places.php)
	if ( ! post_type_exists( $target_type ) ) {
		return new WP_Error( 'sourceweb_type_missing', 'This site has no content type "' . $target_type . '" for that kind of item.', array( 'status' => 422 ) );
	}
	$post_id    = wp_insert_post(
		array(
			'post_type'    => $target_type,
			// Opportunities from approved sources are factual listings (title, organisation, place, deadline, link)
			// and go live directly (owner's decision, 7 Oct 2026). Everything else waits for review.
			'post_status'  => $is_opportunity && sourceweb_publish_allowed() ? 'publish' : 'pending', // everything waits for review unless publishing is switched on (sourceweb-context.php)
			'post_title'   => $title,
			// A research paper's short keyword slug from its headline (research_titles.py, owner 20 Oct 2026).
			'post_name'    => 'research' === $req->get_param( 'type' ) ? sanitize_title( (string) $req->get_param( 'slug' ) ) : '',
			'post_excerpt' => $summary,
			'post_content' => $is_opportunity ? '<!-- wp:paragraph --><p>' . esc_html( $summary ) . '</p><!-- /wp:paragraph -->' : '',
		),
		true
	);
	if ( is_wp_error( $post_id ) ) {
		return $post_id;
	}

	update_post_meta( $post_id, 'sourceweb_source_url', $source_url );
	// Which source or search brought it in, and when (owner, 24 Oct 2026: per-keyword figures in Search Insights).
	// post_date becomes the source's date on publish, so the arrival time is kept apart.
	$feed = sanitize_text_field( (string) $req->get_param( 'feed' ) );
	if ( '' !== $feed ) {
		update_post_meta( $post_id, 'sourceweb_feed', $feed );
	}
	update_post_meta( $post_id, 'sourceweb_ingested_at', time() );
	if ( function_exists( 'sourceweb_relevance_store' ) ) {
		sourceweb_relevance_store( $post_id, $req->get_param( 'relevance' ) ); // the workers' relevance verdict
	}
	if ( $legal_flag ) {
		update_post_meta( $post_id, 'sourceweb_legal_review_flag', 1 );
	}
	$hold = sanitize_text_field( (string) $req->get_param( 'hold' ) );
	// A research item needs its own headline (three-field model: study title in Sources, headline, SEO title; owner
	// 24 Oct 2026): without one the paper's raw title would be published as the headline, so a person picks one.
	$is_research = 'research' === $req->get_param( 'type' );
	$raw_title   = $is_research && ( '' === trim( (string) $req->get_param( 'slug' ) ) || '' === trim( (string) $req->get_param( 'seo_title' ) )
		|| sourceweb_exists_norm_title( $title ) === sourceweb_exists_norm_title( (string) $req->get_param( 'study_title' ) ) );
	if ( $raw_title ) {
		$hold = trim( $hold . '; no headline (the paper\'s own title would be published as the headline)', '; ' );
	}
	if ( '' !== $hold ) { // the workers' topic rule, a research doubt or a missing headline: a person decides
		update_post_meta( $post_id, 'sourceweb_hold', $hold );
	}
	update_post_meta( $post_id, 'sourceweb_source_name', sanitize_text_field( (string) $req->get_param( 'source_name' ) ) );
	$source_date = sourceweb_sanitize_meta( (string) $req->get_param( 'source_date' ), 'sourceweb_source_date' );
	// A document dated in its own title ("Circular dated 05.06.2024") keeps that date when the source gave none or only
	// the day it was fetched (circulars once showed "5 minutes ago" in the Library).
	if ( ( '' === $source_date || wp_date( 'Y-m-d' ) === $source_date )
		&& preg_match( '/\b(\d{1,2})[.\/-](\d{1,2})[.\/-](20\d\d)\b/', $title, $m )
		&& checkdate( (int) $m[2], (int) $m[1], (int) $m[3] ) ) {
		$titled = sprintf( '%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1] );
		if ( $titled <= wp_date( 'Y-m-d' ) ) {
			$source_date = $titled;
		}
	}
	if ( '' === $source_date && $is_news ) {
		// Every News item carries a sort date (audit item 2, owner 25 Oct 2026): no date from the source = the day it came in.
		$source_date = wp_date( 'Y-m-d' );
	}
	update_post_meta( $post_id, 'sourceweb_source_date', $source_date );
	$image = esc_url_raw( (string) $req->get_param( 'image_url' ) );
	if ( $image && preg_match( '#^https://#', $image ) ) {
		update_post_meta( $post_id, 'sourceweb_source_image', $image ); // Linked, never downloaded.
	}

	$ignored = array();

	// Categories: only those the item's section uses (Sourcing → Sections).
	$cats    = array_values( array_unique( array_map( 'sanitize_title', array_filter( (array) $req->get_param( 'categories' ), 'is_scalar' ) ) ) );
	$allowed = function_exists( 'sourceweb_section_categories' ) ? sourceweb_section_categories( $type ) : $cats;
	foreach ( array_diff( $cats, $allowed ) as $bad ) {
		$ignored[] = 'category: ' . $bad;
	}
	if ( array_intersect( $cats, $allowed ) ) {
		sourceweb_assign_existing_terms( $post_id, array_values( array_intersect( $cats, $allowed ) ), 'category', $ignored );
	}
	$tags = array_filter( (array) $req->get_param( 'tags' ), 'is_scalar' );
	if ( $req->get_param( 'source_type' ) && $is_library ) {
		if ( ! function_exists( 'sourceweb_set_issuer' ) || ! sourceweb_set_issuer( $post_id, (string) $req->get_param( 'source_type' ) ) ) { // issuer: a label (issuers.php, Core)
			$ignored[] = 'issuer: ' . sanitize_text_field( (string) $req->get_param( 'source_type' ) );
		}
	}
	// Library documents: what it is (judgment, order, notification...) and, for judgments, the court.
	if ( $is_library ) {
		// The Library type is a tag; with none from the worker, a press release of a host the site named (sourceweb_release_hosts) takes that host's kind.
		$kind = ( array_intersect( array_map( 'sanitize_title', $tags ), array_keys( SOURCEWEB_LEGAL_KINDS ) ) ? '' : sourceweb_release_kind( (string) $req->get_param( 'source_type' ) ) );
		foreach ( array_merge( $kind ? array( $kind ) : array(), array_intersect( array_map( 'sanitize_title', $tags ), array_keys( SOURCEWEB_LEGAL_KINDS ) ) ) as $k ) {
			if ( ! term_exists( $k, 'post_tag' ) ) {
				wp_insert_term( SOURCEWEB_LEGAL_KINDS[ $k ] ?? $k, 'post_tag', array( 'slug' => $k ) );
			}
		}
		if ( $kind ) {
			$tags[] = $kind;
		}
		// A court is an issuer (8 Oct 2026): Supreme Court, High Court, National Green Tribunal.
		if ( $req->get_param( 'court' ) && ! $req->get_param( 'source_type' ) && function_exists( 'sourceweb_set_issuer' ) ) {
			sourceweb_set_issuer( $post_id, (string) $req->get_param( 'court' ) );
		}
	}
	// Place: names are matched to the LGD file (places.php); an unknown name is ignored, never added.
	if ( $req->get_param( 'city' ) && ( $is_listing || $is_news ) ) {
		$places = directoryweb_places_from_text( (string) $req->get_param( 'city' ) );
		if ( $places ) {
			directoryweb_set_item_places( $post_id, $places );
		} else {
			$ignored[] = 'city: ' . sanitize_text_field( (string) $req->get_param( 'city' ) );
		}
	}

	if ( $is_opportunity ) {
		update_post_meta( $post_id, 'sourceweb_org_name', sanitize_text_field( (string) $req->get_param( 'org_name' ) ) );
		sourceweb_link_opportunity_org( $post_id );
		update_post_meta( $post_id, 'sourceweb_apply_url', $source_url );
		$deadline = sourceweb_sanitize_meta( (string) $req->get_param( 'deadline' ), 'sourceweb_deadline' );
		if ( $deadline ) {
			update_post_meta( $post_id, 'sourceweb_deadline', $deadline );
		}
		// Employment type only as the source states it ("Type: Full time"); nothing is guessed (meta.php keeps Google's values).
		$emp = sourceweb_sanitize_meta( (string) $req->get_param( 'employment_type' ), 'sourceweb_employment_type' );
		if ( $emp ) {
			update_post_meta( $post_id, 'sourceweb_employment_type', $emp );
		}
		// Place as published ("CityA/CityB", "CityC, State D"): every part that names an LGD state or district.
		$places = directoryweb_places_from_text( (string) $req->get_param( 'place' ) );
		if ( $places ) {
			directoryweb_set_item_places( $post_id, $places );
		}
	}

	if ( $is_listing ) {
		$l = (array) $req->get_param( 'listing' );
		foreach ( array( 'email', 'website', 'area', 'services' ) as $f ) {
			if ( isset( $l[ $f ] ) ) {
				update_post_meta( $post_id, 'sourceweb_' . $f, sourceweb_sanitize_meta( $l[ $f ], 'sourceweb_' . $f ) );
			}
		}
		// Phone and WhatsApp go into the Phone numbers list (one row, marked WhatsApp, when they are the same number).
		if ( function_exists( 'directoryweb_listing_put_phone' ) ) {
			directoryweb_listing_put_phone( $post_id, (string) ( $l['phone'] ?? '' ), (string) ( $l['whatsapp'] ?? '' ) );
		} else {
			if ( ! empty( $l['phone'] ) ) {
				update_post_meta( $post_id, 'directoryweb_phone', sanitize_text_field( (string) $l['phone'] ) );
			}
			if ( ! empty( $l['whatsapp'] ) ) {
				update_post_meta( $post_id, 'directoryweb_whatsapp', sanitize_text_field( (string) $l['whatsapp'] ) );
			}
		}
		update_post_meta( $post_id, 'directoryweb_verified', false ); // Imports are never verified.
	}

	if ( $is_library && function_exists( 'sourceweb_mirror_gov_pdf' ) ) {
		$doc_url = esc_url_raw( (string) $req->get_param( 'document_url' ) ); // the PDF, when the source page is not the PDF itself
		sourceweb_mirror_gov_pdf( $post_id, $doc_url ? $doc_url : $source_url );
	}

	// Routine items go live when every check passes; the rest wait with the reason (auto-review.php).
	if ( 'research' === $req->get_param( 'type' ) ) {
		$tags[] = 'research';
	}
	// Tags: only those the item's section uses (Sourcing → Sections); unknown ones are ignored.
	$allowed = function_exists( 'sourceweb_section_tags' ) ? sourceweb_section_tags( $type ) : array();
	$tags    = array_values( array_unique( array_map( 'sanitize_title', array_filter( $tags, 'is_scalar' ) ) ) );
	// A campaign is not a tag (owner, 20 Oct 2026): campaign-* slugs file the item under its campaign (campaign-links.php).
	$camp = array_values( array_filter( $tags, fn( $t ) => 0 === strpos( $t, 'campaign-' ) ) );
	if ( $camp && function_exists( 'sourceweb_set_campaign_links' ) ) {
		sourceweb_set_campaign_links( $post_id, $camp );
	}
	$tags = array_values( array_diff( $tags, $camp ) );
	foreach ( array_diff( $tags, $allowed, array( 'research' ) ) as $bad ) {
		$ignored[] = 'tag: ' . $bad;
	}
	if ( array_intersect( $tags, $allowed ) ) {
		sourceweb_assign_existing_terms( $post_id, array_values( array_intersect( $tags, $allowed ) ), 'post_tag', $ignored );
	}
	if ( 'research' === $req->get_param( 'type' ) ) { // always, whatever the section's allowed tags: sourceweb/v1/exists finds papers by it
		wp_set_object_terms( $post_id, 'research', 'post_tag', true );
	}
	// A summary below its section's minimum after the workers' fallback (source re-read, other coverage merged) is
	// published like any other (owner, 15 Oct 2026); it is marked so a later rewrite pass can find it.
	if ( $req->get_param( 'title_flag' ) ) { // the worker kept the headline as published: its sentence-case version changed more than letter case (owner, 20 Oct 2026)
		update_post_meta( $post_id, 'sourceweb_title_case_flag', sanitize_text_field( (string) $req->get_param( 'title_flag' ) ) );
	}
	if ( $req->get_param( 'summary_short' ) ) {
		update_post_meta( $post_id, 'sourceweb_summary_short', current_time( 'Y-m-d' ) );
	}
	// A research paper's credit (research-citation.php): authors and journal from the worker, else from doi.org later.
	if ( 'research' === $req->get_param( 'type' ) && function_exists( 'sourceweb_research_save_citation' ) ) {
		sourceweb_research_save_citation( $post_id, (array) $req->get_param( 'authors' ), (string) ( $req->get_param( 'journal' ) ?: $req->get_param( 'source_name' ) ) );
		sourceweb_research_save_study_title( $post_id, (string) $req->get_param( 'study_title' ) ); // the paper's own title; the post title is the headline
		if ( ! get_post_meta( $post_id, 'sourceweb_authors', true ) || '' === sourceweb_research_study_title( $post_id ) ) {
			wp_schedule_single_event( time() + 60, 'sourceweb_research_citation', array( $post_id ) );
		}
		// The headline's SEO title and focus keyphrase (research_titles.py), stored as written so Rank Math shows them.
		$seo = sanitize_text_field( (string) $req->get_param( 'seo_title' ) );
		$kw  = sanitize_text_field( (string) $req->get_param( 'focus_keyword' ) );
		if ( '' !== $seo ) {
			update_post_meta( $post_id, 'rank_math_title', $seo );
		}
		if ( '' !== $kw ) {
			update_post_meta( $post_id, 'rank_math_focus_keyword', $kw );
		}
	}
	if ( $is_library && '' !== $number ) {
		update_post_meta( $post_id, 'sourceweb_legal_number', $number );
	}
	if ( $is_library && $req->get_param( 'draft' ) ) { // a draft published for objections, not rules in force
		$t = get_term_by( 'slug', 'draft', 'post_tag' );
		$t = $t ? (int) $t->term_id : (int) ( wp_insert_term( 'Draft', 'post_tag', array( 'slug' => 'draft' ) )['term_id'] ?? 0 );
		if ( $t ) {
			wp_set_object_terms( $post_id, $t, 'post_tag', true );
		}
		update_post_meta( $post_id, 'sourceweb_legal_force', 'NotInForce' );
	}
	if ( $backfill && '' !== $hold ) { // held: waits in To review like any other item (24 Oct 2026: backfill used to publish it)
		update_post_meta( $post_id, 'sourceweb_backfill', current_time( 'Y-m-d' ) );
		$review = 'held: ' . $hold;
		update_post_meta( $post_id, 'sourceweb_review', $review );
	} elseif ( $backfill && ! sourceweb_publish_allowed() ) { // publishing is off: a backfill item waits in To review like any other
		update_post_meta( $post_id, 'sourceweb_backfill', current_time( 'Y-m-d' ) );
		$review = 'held: publishing is off (SourceWeb → Settings)';
		update_post_meta( $post_id, 'sourceweb_review', $review );
	} elseif ( $backfill ) {
		update_post_meta( $post_id, 'sourceweb_backfill', current_time( 'Y-m-d' ) );
		$day = substr( (string) $req->get_param( 'source_date' ), 0, 10 );
		// Owner, 9 Oct 2026: backfilled items go live at once, with their own publication date (never the day fetched).
		$when = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) ? min( $day . ' 09:00:00', current_time( 'mysql' ) ) : current_time( 'mysql' ); // never in the future (would schedule, not publish)
		wp_update_post( array( 'ID' => $post_id, 'post_status' => 'publish', 'post_date' => $when, 'post_date_gmt' => get_gmt_from_date( $when ), 'edit_date' => true ) );
		delete_post_meta( $post_id, 'sourceweb_review' );
		$review = '';
	} else {
		$review = function_exists( 'sourceweb_auto_review' ) ? sourceweb_auto_review( $post_id ) : '';
		if ( '' === $review && '' !== $hold && 'publish' !== get_post_status( $post_id ) ) {
			// Auto-review skips some types (research is a post): the hold is still the reason a person sees in To review.
			$review = 'held: ' . $hold;
			update_post_meta( $post_id, 'sourceweb_review', $review );
		}
	}

	if ( function_exists( 'sourceweb_place_deliver' ) ) {
		sourceweb_place_deliver( $type, (int) $post_id, $place_item ); // a plugin, workflow or other place takes it (places/places.php)
	}

	return new WP_REST_Response(
		array(
			'status'        => 'created',
			'id'            => $post_id,
			// 'published', 'merged', or why it waits; the workers count published items for the heartbeat.
			'review'        => 'publish' === get_post_status( $post_id ) ? 'published' : (string) $review,
			'merged_into'   => (int) get_post_meta( $post_id, 'sourceweb_merged_into', true ), // same event: the workers add its facts there
			'ignored_terms' => (object) $ignored,
		),
		201
	);
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'sourceweb/v1',
			'/ingest',
			array(
				'methods'             => 'POST',
				'callback'            => 'sourceweb_ingest',
				'permission_callback' => 'sourceweb_ingest_can', // not edit_posts: Authors and Contributors may not push items in (sourceweb-context.php)
			)
		);
	}
);

/**
 * Which research papers the site already has (owner, 24 Oct 2026: the Research worker summarised a year of papers with AI
 * before the ingest answered "duplicate"). POST sourceweb/v1/exists {dois: [], urls: []} with the workers' login (edit_others_posts); up to 500 of
 * each per call. Matches DOI first (case-insensitive, from the item's doi.org source link), then the normalised URL,
 * across research items (Resources tagged research) that are published, draft or pending.
 * Returns {dois: [the asked DOIs that exist], urls: [the asked URLs that exist]}, each as sent. With "index": true it
 * also returns "studies": [{id, title, first_author, year, url}] for the same items, so the worker can spot the same study
 * under another DOI or URL (preprint and journal versions) before any AI step.
 */
function sourceweb_exists_norm_url( $url ) {
	// Scheme, www. and host ignore case; the path and query keep theirs (two papers can differ only by case there).
	$u = preg_replace( '~#.*$~', '', trim( (string) $url ) );
	if ( preg_match( '~^(?:https?://)?(?:www\.)?([^/?]+)(.*)$~i', $u, $m ) ) {
		$u = strtolower( $m[1] ) . $m[2];
	}
	return rtrim( $u, '/' );
}

function sourceweb_exists_norm_doi( $doi ) {
	$d = strtolower( trim( rawurldecode( (string) $doi ) ) );
	return rtrim( preg_replace( '~^(https?://(dx\.)?doi\.org/|doi:)~', '', $d ), '/' );
}

/** The DOI of a doi.org link, normalised ('' when the URL is not one); the same pattern as sourceweb_research_doi(). */
function sourceweb_exists_doi_of( $url ) {
	return preg_match( '~^https?://(?:dx\.)?doi\.org/(10\.[^\s?#]+)~i', (string) $url, $m ) ? sourceweb_exists_norm_doi( $m[1] ) : '';
}

/** A title compared for "is this the paper's own title": letters and digits only, lower case. */
function sourceweb_exists_norm_title( $t ) {
	return trim( preg_replace( '~[^a-z0-9]+~', ' ', strtolower( html_entity_decode( (string) $t, ENT_QUOTES ) ) ) );
}

function sourceweb_exists( WP_REST_Request $req ) {
	global $wpdb;
	$list = fn( $v ) => array_slice( array_values( array_filter( array_map( 'strval', array_filter( (array) $v, 'is_scalar' ) ) ) ), 0, 500 );
	$dois = $list( $req->get_param( 'dois' ) );
	$urls = $list( $req->get_param( 'urls' ) );
	$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		"SELECT p.ID, MAX(pm.meta_value) AS meta_value FROM {$wpdb->postmeta} pm
		 JOIN {$wpdb->posts} p ON p.ID = pm.post_id
		 JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
		 JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'post_tag'
		 JOIN {$wpdb->terms} t ON t.term_id = tt.term_id AND t.slug = 'research'
		 WHERE pm.meta_key = 'sourceweb_source_url' AND p.post_type = 'post' AND p.post_status IN ('publish', 'draft', 'pending')
		 GROUP BY p.ID"
	);
	$held     = wp_list_pluck( $rows, 'meta_value' );
	$have_doi = array();
	$have_url = array();
	foreach ( $held as $src ) {
		$doi = sourceweb_exists_doi_of( $src );
		if ( '' !== $doi ) {
			$have_doi[ $doi ] = true;
		}
		$have_url[ sourceweb_exists_norm_url( $src ) ] = true;
	}
	$found_dois = array_values( array_filter( $dois, fn( $d ) => isset( $have_doi[ sourceweb_exists_norm_doi( $d ) ] ) ) );
	$found_urls = array_values(
		array_filter(
			$urls,
			function ( $u ) use ( $have_url, $have_doi ) {
				$doi = sourceweb_exists_doi_of( $u );
				if ( '' !== $doi && isset( $have_doi[ $doi ] ) ) {
					return true; // a doi.org link: its DOI decides
				}
				return isset( $have_url[ sourceweb_exists_norm_url( $u ) ] );
			}
		)
	);
	$out = array( 'dois' => $found_dois, 'urls' => $found_urls );
	if ( $req->get_param( 'index' ) ) {
		$out['studies'] = array();
		$ids            = array_map( 'intval', wp_list_pluck( $rows, 'ID' ) );
		_prime_post_caches( $ids, false, true ); // posts and their meta in two queries, not four per item
		foreach ( $rows as $r ) {
			$id      = (int) $r->ID;
			$authors = array_values( (array) get_post_meta( $id, 'sourceweb_authors', true ) );
			$study   = function_exists( 'sourceweb_research_study_title' ) ? sourceweb_research_study_title( $id ) : '';
			$out['studies'][] = array(
				'id'           => $id,
				'title'        => '' !== $study ? $study : get_the_title( $id ),
				'first_author' => (string) ( $authors[0] ?? '' ),
				'year'         => substr( (string) get_post_meta( $id, 'sourceweb_source_date', true ), 0, 4 ),
				'url'          => get_permalink( $id ), // the link in a "possible duplicate" hold (To review)
			);
		}
	}
	return new WP_REST_Response( $out, 200 );
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'sourceweb/v1',
			'/exists',
			array(
				'methods'             => 'POST',
				'callback'            => 'sourceweb_exists',
				'permission_callback' => function () {
					// Reviewers only, like To review: the index lists draft and pending research (the workers' login is an Editor).
					return current_user_can( 'edit_others_posts' );
				},
			)
		);
	}
);

/**
 * Link an opportunity to its organisation's directory listing (exact name match), so the organisation's profile
 * lists it. Leaves it unlinked when there is no listing of that name, or more than one.
 *
 * @param int $post_id Opportunity.
 */
function sourceweb_link_opportunity_org( $post_id ) {
	$name = trim( (string) get_post_meta( $post_id, 'sourceweb_org_name', true ) );
	if ( '' === $name || get_post_meta( $post_id, 'sourceweb_organisation', true ) ) {
		return;
	}
	if ( '' === sourceweb_type( 'listing' ) ) {
		return; // no Directory on this site
	}
	$ids = get_posts( array( 'post_type' => sourceweb_type( 'listing' ), 'post_status' => 'publish', 'title' => $name, 'numberposts' => 2, 'fields' => 'ids' ) );
	if ( 1 === count( $ids ) ) {
		add_post_meta( $post_id, 'sourceweb_organisation', (int) $ids[0] );
	}
}

/**
 * Record a retry backoff interval for an upstream feed/source endpoint.
 *
 * @param string $feed_url  Feed URL or endpoint host.
 * @param int    $http_code HTTP status or error code (e.g. 429, 502, 503).
 * @return array
 */
function sourceweb_feed_retry_backoff( $feed_url, $http_code = 0 ) {
	$key   = 'sourceweb_f_backoff_' . substr( md5( (string) $feed_url ), 0, 16 );
	$state = get_transient( $key );
	if ( ! is_array( $state ) ) {
		$state = array( 'attempts' => 0, 'until' => 0, 'code' => 0 );
	}
	$steps    = array( 60, 300, 900, 3600 );
	$attempts = (int) ( $state['attempts'] ?? 0 ) + 1;
	$idx      = min( $attempts - 1, count( $steps ) - 1 );
	$delay    = $steps[ $idx ];
	$until    = time() + $delay;
	$new_state = array(
		'feed'     => $feed_url,
		'attempts' => $attempts,
		'until'    => $until,
		'delay'    => $delay,
		'code'     => (int) $http_code,
	);
	set_transient( $key, $new_state, max( $delay * 2, 7200 ) );
	return $new_state;
}

/**
 * Check if a feed URL is currently inside a retry backoff window.
 *
 * @param string   $feed_url Feed URL.
 * @param int|null $now      Current timestamp.
 * @return bool
 */
function sourceweb_feed_is_in_backoff( $feed_url, $now = null ) {
	$key   = 'sourceweb_f_backoff_' . substr( md5( (string) $feed_url ), 0, 16 );
	$state = get_transient( $key );
	if ( ! is_array( $state ) || empty( $state['until'] ) ) {
		return false;
	}
	$now = null === $now ? time() : (int) $now;
	return $now < (int) $state['until'];
}

/**
 * Clear a feed's backoff state upon successful ingestion.
 *
 * @param string $feed_url Feed URL.
 * @return bool
 */
function sourceweb_feed_clear_backoff( $feed_url ) {
	$key = 'sourceweb_f_backoff_' . substr( md5( (string) $feed_url ), 0, 16 );
	return delete_transient( $key );
}
