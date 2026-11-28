<?php
/**
 * Automatic review of ingested news and Legal Watch items (owner's decision, 7 Oct 2026: routine items that pass
 * the checks go live; only doubtful ones wait for a person).
 *
 * An item is published when every check passes; otherwise it stays Pending with the reason in `sourceweb_review`
 * (shown in the admin list). Checks: publisher on the allow list, a category, a real summary, not a thin format, relevant,
 * legal items from a legal source. The same event as a story published in the last 7 days is not published again:
 * its publisher is added to that story as "also reported by" (the workers add the facts it adds: same-story.php) and the
 * item is kept private. Nothing is deleted.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Publishers whose items count as legal sources for Legal Watch. */
/** The publishers whose Library items count as legal sources: none built in; a site adds them with the filter `sourceweb_legal_hosts`. */
function sourceweb_legal_hosts(): array {
	return array_values( array_filter( (array) apply_filters( 'sourceweb_legal_hosts', array() ), 'is_string' ) );
}

/**
 * Words of a title that carry meaning (for near-duplicate checks).
 *
 * @param string $title Title.
 * @return string[]
 */
function sourceweb_title_words( $title ) {
	$stop  = array( 'the', 'a', 'an', 'of', 'to', 'in', 'on', 'for', 'and', 'with', 'at', 'by', 'from', 'is', 'are', 'as', 'its', 'over', 'after', 'into' );
	$stop  = array_merge( $stop, array_map( 'mb_strtolower', sourceweb_site_words( 'sourceweb_title_stop_words' ) ) ); // a site adds its country's name and adjective
	$words = preg_split( '/[^\p{L}\p{N}]+/u', mb_strtolower( wp_strip_all_tags( $title ) ), -1, PREG_SPLIT_NO_EMPTY );
	return array_values( array_unique( array_filter( $words, fn( $w ) => mb_strlen( $w ) > 2 && ! in_array( $w, $stop, true ) ) ) );
}

/**
 * States and districts a title names (LGD names in capitalised words, one to three at a time), as 'd' => district
 * codes and 's' => state codes (a district's state included).
 *
 * @param string $title Title.
 * @return array{d:string[],s:string[]}
 */
function sourceweb_title_places( $title ) {
	static $index = null;
	if ( null === $index ) {
		$index = array();
		if ( function_exists( 'directoryweb_lgd' ) ) {
			$lgd = directoryweb_lgd();
			foreach ( $lgd['districts'] as $p ) {
				foreach ( array_unique( array( directoryweb_place_key( $p->name ), directoryweb_place_key( $p->lgd ) ) ) as $k ) { // common and LGD spelling (Angul, Anugola)
					$index[ $k ][] = array( 'd' . $p->code, 's' . $p->state );
				}
			}
			foreach ( $lgd['states'] as $p ) {
				$index[ directoryweb_place_key( $p->name, 'state' ) ][] = array( '', 's' . $p->code );
			}
		}
	}
	$out   = array( 'd' => array(), 's' => array() );
	$words = preg_split( '/[^\p{L}]+/u', wp_strip_all_tags( (string) $title ), -1, PREG_SPLIT_NO_EMPTY );
	$count = count( $words );
	for ( $i = 0; $i < $count; $i++ ) {
		for ( $n = 1; $n <= 3 && $i + $n <= $count; $n++ ) {
			$run = array_slice( $words, $i, $n );
			if ( array_filter( $run, fn( $w ) => ! preg_match( '/^\p{Lu}/u', $w ) ) ) {
				break; // place names are capitalised
			}
			foreach ( $index[ directoryweb_place_key( implode( ' ', $run ) ) ] ?? array() as $hit ) {
				if ( $hit[0] ) {
					$out['d'][] = $hit[0];
				}
				$out['s'][] = $hit[1];
			}
		}
	}
	return array( 'd' => array_values( array_unique( $out['d'] ) ), 's' => array_values( array_unique( $out['s'] ) ) );
}

/**
 * Two titles name different places (both name districts and share none, or both name states and share none), so they
 * are different stories however many words they share ("stray dog attack in X / in Y", audit of 12 Oct 2026).
 *
 * @param string $a Title.
 * @param string $b Title.
 * @return bool
 */
function sourceweb_titles_differ_in_place( $a, $b ) {
	$pa = sourceweb_title_places( $a );
	$pb = sourceweb_title_places( $b );
	if ( $pa['d'] && $pb['d'] ) {
		return ! array_intersect( $pa['d'], $pb['d'] );
	}
	if ( $pa['s'] && $pb['s'] ) {
		return ! array_intersect( $pa['s'], $pb['s'] );
	}
	return false;
}

/**
 * The workers' relevance check (stored on the item as sourceweb_relevance) said: on topic, and about the site's own market (the verdict key the workers write is sourceweb_relevance_market_key()).
 *
 * @param int $id Post ID.
 * @return array|null The verdict when it passed, else null.
 */
function sourceweb_ai_passed( $id ) {
	$v = json_decode( (string) get_post_meta( $id, 'sourceweb_relevance', true ), true );
	return is_array( $v ) && ! empty( $v['relevant'] ) && ! empty( $v[ sourceweb_relevance_market_key() ] ) ? $v : null;
}

/**
 * Why an item must wait for a person, or '' when it can go live.
 *
 * @param int $id Post ID.
 * @return string
 */
function sourceweb_review_reason( $id ) {
	$post  = get_post( $id );
	$type  = $post->post_type;
	$url   = (string) get_post_meta( $id, 'sourceweb_source_url', true );
	$host  = function_exists( 'sourceweb_host' ) ? sourceweb_host( $url ) : (string) wp_parse_url( $url, PHP_URL_HOST );
	$words = str_word_count( wp_strip_all_tags( $post->post_excerpt ) );

	// A topic rule in the workers asked for a person (sources.yaml topic_tags "hold"): held whatever else passes.
	$hold = (string) get_post_meta( $id, 'sourceweb_hold', true );
	if ( '' !== $hold ) {
		return 'flagged: ' . $hold;
	}

	// The owner can be offline for more than a day (12 Oct 2026): an item the AI check passed (on topic, in the market)
	// goes live from a neutral publisher too, without the keyword test. Blocked publishers never do.
	$ai = sourceweb_ai_passed( $id );
	// 0. A publisher on the allow list (News > Sourcing); other publishers wait for a person unless the AI check passed.
	if ( function_exists( 'sourceweb_publishers' ) ) {
		$status = sourceweb_publishers()[ $host ]['status'] ?? 'neutral';
		if ( 'block' === $status ) {
			return 'publisher blocked (' . $host . ')';
		}
		if ( 'allow' !== $status && ! $ai ) {
			return 'publisher not on the allow list (' . $host . ')';
		}
	}
	// 0a. Excluded category or feed tag check.
	if ( function_exists( 'sourceweb_rules_feed_excluded_tags' ) ) {
		$excluded = sourceweb_rules_feed_excluded_tags( $type );
		if ( $excluded ) {
			$item_terms = wp_get_object_terms( $id, array( 'category', 'post_tag' ), array( 'fields' => 'slugs' ) );
			$matching   = is_array( $item_terms ) ? array_intersect( $item_terms, $excluded ) : array();
			if ( $matching ) {
				return 'excluded feed tag or category: ' . implode( ', ', $matching );
			}
		}
	}
	// 0b. At least one category: the AI check's category when the workers sent none.
	if ( ! wp_get_object_terms( $id, 'category', array( 'fields' => 'ids' ) ) ) {
		$term = $ai && ! empty( $ai['category'] ) ? get_term_by( 'slug', sanitize_title( $ai['category'] ), 'category' ) : null;
		if ( ! $term ) {
			return 'no category';
		}
		wp_set_object_terms( $id, array( (int) $term->term_id ), 'category' );
	}
	// 1. Summary follows the summary rules of its section (Sourcing → Summary rules): maximum, plain text.
	// Below the minimum is never a reason to hold (owner, 15 Oct 2026): the workers already re-read the source and other
	// coverage of the same story; accurate and complete beats long.
	$section = function_exists( 'sourceweb_summary_section' ) ? sourceweb_summary_section( $post ) : '';
	if ( '' !== $section ) {
		$why = sourceweb_summary_problem( $post->post_excerpt, $section, true );
		if ( '' !== $why ) {
			return $why;
		}
	} elseif ( $words < 5 || $words > 90 ) {
		return "summary length ({$words} words)";
	}
	if ( preg_match( '/\b(I cannot|I can\'t|as an AI|unable to (access|summari[sz]e)|no information)\b/i', $post->post_excerpt ) ) {
		return 'summary reads like an error';
	}
	// 2. Thin formats.
	if ( preg_match( '#/(web-?stories|videos?|video-news|short-videos?|photos?|photogallery|gallery|slideshow)/#i', $url ) ) {
		return 'thin format (web story / video / gallery)';
	}
	// 3. Relevance (owner's keyword lists in News → Sourcing), unless the AI check already passed it.
	if ( ! $ai && function_exists( 'sourceweb_relevance_verdict' ) ) {
		list( $ok, $why ) = sourceweb_relevance_verdict( $post->post_title . ' ' . $post->post_excerpt );
		if ( ! $ok ) {
			return 'not clearly about this site\'s subject (' . $why . ')';
		}
	}
	// 4. Legal Watch: a legal or government source.
	if ( sourceweb_is_type( $type, 'library' ) ) {
		$legal = function_exists( 'sourceweb_item_issuer' ) && sourceweb_item_issuer( $id ); // issuers.php (Core)
		foreach ( sourceweb_legal_hosts() as $h ) {
			$legal = $legal || $host === $h || str_ends_with( (string) $host, '.' . $h );
		}
		if ( ! $legal ) {
			return 'legal item from a non-legal source (' . $host . ')';
		}
	}
	// 5. Near-duplicate of a story published in the last 7 days.
	$mine = sourceweb_title_words( $post->post_title );
	if ( count( $mine ) >= 3 ) {
		$recent = get_posts(
			array(
				'post_type'   => $type,
				'post_status' => 'publish', // compare with what readers already see, not with items still waiting
				'date_query'  => array( array( 'after' => '7 days ago' ) ),
				'exclude'     => array( $id ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- needed here and bounded; see the surrounding code.
				'numberposts' => 200,
			)
		);
		foreach ( $recent as $r ) {
			$other  = sourceweb_title_words( $r->post_title );
			$shared = count( array_intersect( $mine, $other ) );
			$union  = count( array_unique( array_merge( $mine, $other ) ) );
			// 0.45 merged different stories ("stray dog attack in X / in Y"); different places are never the same story.
			if ( $union && $shared / $union >= 0.6 && ! sourceweb_titles_differ_in_place( $post->post_title, $r->post_title ) ) {
				return 'same story as #' . $r->ID . ' (' . wp_trim_words( $r->post_title, 8 ) . ')';
			}
		}
	}
	return '';
}

/**
 * Which sourcing rule and keyword an item met (S3.4), kept on the item and shown in the admin list:
 * "Publisher allowed (news.example.com) · strong term: stray dog".
 *
 * @param int $id Post ID.
 */
function sourceweb_record_match( $id ) {
	$host = function_exists( 'sourceweb_host' ) ? sourceweb_host( (string) get_post_meta( $id, 'sourceweb_source_url', true ) ) : '';
	$st   = function_exists( 'sourceweb_publishers' ) ? ( sourceweb_publishers()[ $host ]['status'] ?? 'neutral' ) : '';
	$word = function_exists( 'sourceweb_relevance_verdict' ) ? sourceweb_relevance_verdict( get_the_title( $id ) . ' ' . get_post_field( 'post_excerpt', $id ) )[1] : '';
	update_post_meta( $id, 'sourceweb_match', trim( 'Publisher ' . ( 'allow' === $st ? 'allowed' : ( 'block' === $st ? 'blocked' : 'not yet allowed' ) ) . ( $host ? ' (' . $host . ')' : '' ) . ' · ' . $word, ' ·' ) );
}

/**
 * Review one ingested item: publish it, or keep it Pending with the reason.
 *
 * @param int $id Post ID.
 * @return string 'published' or the reason it is held.
 */
function sourceweb_auto_review( $id ) {
	if ( ! sourceweb_is_any_type( get_post_type( $id ), array( 'news', 'library' ) ) || 'pending' !== get_post_status( $id ) ) {
		return '';
	}
	sourceweb_record_match( $id );
	$reason = sourceweb_review_reason( $id );
	// Same event as a published story: credit this publisher on that story instead of publishing a second copy.
	if ( preg_match( '/^same story as #(\d+)/', $reason, $m ) ) {
		// The facts it adds are written by the workers, which have the report's own text (same-story.php).
		$keep = (int) $m[1];
		sourceweb_same_story_fold( $keep, (string) get_post_meta( $id, 'sourceweb_source_url', true ), (string) get_post_meta( $id, 'sourceweb_source_name', true ) );
		wp_update_post( array( 'ID' => $id, 'post_status' => 'private' ) );
		update_post_meta( $id, 'sourceweb_merged_into', $keep );
		update_post_meta( $id, 'sourceweb_review', 'merged into #' . $keep . ' as "also reported by" ' . wp_date( 'Y-m-d H:i' ) );
		return 'merged';
	}
	if ( '' === $reason && ! sourceweb_publish_allowed() ) { // nothing goes live without a person unless publishing is switched on (sourceweb-context.php)
		$reason = 'publishing is off (SourceWeb → Settings)';
	}
	if ( '' === $reason ) {
		// The story's own date (owner, 12 Oct 2026), never later than now: an older story is not shown as today's.
		$day  = substr( (string) get_post_meta( $id, 'sourceweb_source_date', true ), 0, 10 );
		$now  = current_time( 'mysql' );
		$when = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) ? min( $day . ' ' . substr( $now, 11 ), $now ) : $now;
		wp_update_post( array( 'ID' => $id, 'post_status' => 'publish', 'post_date' => $when, 'post_date_gmt' => get_gmt_from_date( $when ), 'edit_date' => true ) );
		update_post_meta( $id, 'sourceweb_review', 'auto-published ' . wp_date( 'Y-m-d H:i' ) );
		return 'published';
	}
	update_post_meta( $id, 'sourceweb_review', 'held: ' . $reason );
	return $reason;
}

// Admin list: why an item is waiting (Resources too: a held research paper shows its reason; 24 Oct 2026).
add_action(
	'init',
	function () {
		foreach ( sourceweb_types_with( array( 'news', 'library' ), array( 'post' ) ) as $sourceweb_rt ) {
			add_filter( "manage_{$sourceweb_rt}_posts_columns", fn( $c ) => $c + array( 'sourceweb_review' => 'Review' ) );
			add_action(
				"manage_{$sourceweb_rt}_posts_custom_column",
				function ( $col, $id ) {
					if ( 'sourceweb_review' === $col ) {
						echo esc_html( (string) get_post_meta( $id, 'sourceweb_review', true ) );
						$m = (string) get_post_meta( $id, 'sourceweb_match', true );
						if ( '' !== $m ) {
							echo '<br><small>' . esc_html( $m ) . '</small>';
						}
					}
				},
				10,
				2
			);
		}
	},
	20
);
