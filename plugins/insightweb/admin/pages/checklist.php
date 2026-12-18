<?php
/**
 * Check list tab and the monthly live Google check (plan §5.4). Nothing here searches Google from the server: the
 * owner runs the check in their own browser with a bookmarklet on google.com.
 *
 * - The list (option insightweb_si_checklist, keyword record IDs) starts from the keyword map's P1/P2, brand terms, the
 *   current quick wins and the 130 queries of the 21 Oct rankings; the owner adds and removes keywords.
 * - "Start live check" makes a one-time token (2 hours) and shows the bookmarklet. On google.com the bookmarklet opens
 *   a small Search Insights window (this site, logged in), which hands it the keywords not yet checked this month. The
 *   bookmarklet loads each search (gl and hl of the site's market, num=20, pws=0) in a hidden frame on google.com, reads our position
 *   in the top 20, the top 3 domains and "People also ask", and posts the result back to the window, which saves it.
 *   It waits 8–15 seconds between searches and stops on Google's "unusual traffic" page; the next click resumes.
 * - Results are stored in obs as src live, period month, d = the day of the check: position (value, txt "#n" or
 *   ">20"), ours (how many of our links in the top 20; 2 or more on a brand search = sitelinks), top3, paa, url.
 *   Nothing is sent to GA4.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_SI_LIVE_TOKEN = 'insightweb_live_token';
const INSIGHTWEB_SI_LIVE_TTL   = 2 * HOUR_IN_SECONDS;

add_filter(
	'insightweb_si_tabs',
	function ( $tabs ) {
		$tabs['checklist'] = __( 'Check list', 'insightweb' );
		return $tabs;
	},
	6
);

/** First day of the current month (Y-m-d): a keyword with a live result from this date on is checked this month. */
function insightweb_si_live_month(): string {
	return wp_date( 'Y-m-01' );
}

/**
 * The check list's keyword record IDs. Built from the rules the first time.
 *
 * @return int[]
 */
function insightweb_si_checklist(): array {
	$ids = get_option( 'insightweb_checklist', null );
	if ( ! is_array( $ids ) ) {
		$ids = insightweb_si_checklist_defaults();
		if ( $ids ) { // Not stored while the keyword table is still empty, so the list fills once it is seeded.
			update_option( 'insightweb_checklist', $ids, false );
		}
	}
	return array_values( array_unique( array_map( 'intval', $ids ) ) );
}

/**
 * The starting list: keyword map P1/P2, brand terms, quick wins, and the 21 Oct rankings queries (live results in the
 * seed). At most 300 keywords.
 *
 * @return int[]
 */
function insightweb_si_checklist_defaults(): array {
	global $wpdb;
	if ( ! insightweb_si_ready() ) {
		return array();
	}
	$k   = insightweb_si_table( 'keywords' );
	$o   = insightweb_si_table( 'obs' );
	// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- constants and insightweb_si_view_sql() (fixed SQL from a map, no %).
	$ids = array_merge(
		(array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE roles & %d AND ( ' . insightweb_si_view_sql( 'p1' ) . ' OR ' . insightweb_si_view_sql( 'p2' ) . ' ) AND entity = 0', $k, INSIGHTWEB_SI_ROLE_TRACKED ) ),
		(array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE roles & %d', $k, INSIGHTWEB_SI_ROLE_BRAND ) ),
		(array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE ' . insightweb_si_view_sql( 'quick' ) . ' AND entity = 0 ORDER BY impr28 DESC LIMIT 100', $k ) ),
		(array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT kw_id FROM %i WHERE src = 'live' AND metric = 'position' AND kw_id > 0", $o ) )
	);
	// phpcs:enable
	return array_slice( array_values( array_unique( array_map( 'intval', $ids ) ) ), 0, 300 );
}

/**
 * Keywords of the list still to check this month, as [id, query].
 *
 * @return array<int, array{id: int, q: string}>
 */
function insightweb_si_live_pending(): array {
	global $wpdb;
	$ids = insightweb_si_checklist();
	if ( ! $ids || ! insightweb_si_ready() ) {
		return array();
	}
	$k    = insightweb_si_table( 'keywords' );
	$o    = insightweb_si_table( 'obs' );
	$in   = implode( ',', array_map( 'intval', $ids ) );
	$done = array_flip( array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT kw_id FROM %i WHERE src = 'live' AND metric = 'position' AND period = 'month' AND d >= %s AND kw_id IN ({$in})", $o, insightweb_si_live_month() ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- integers.
	$out  = array();
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, label FROM %i WHERE id IN ({$in}) ORDER BY id", $k ) ) as $r ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- integers.
		if ( ! isset( $done[ (int) $r->id ] ) && false === strpos( $r->label, '{' ) ) { // Directory patterns such as {district} are not searchable.
			$out[] = array(
				'id' => (int) $r->id,
				'q'  => (string) $r->label,
			);
		}
	}
	return $out;
}

/** Make a new live-check token (valid 2 hours) and return it. Only its hash is stored. */
function insightweb_si_live_token_new(): string {
	$token = wp_generate_password( 32, false );
	update_option(
		INSIGHTWEB_SI_LIVE_TOKEN,
		array(
			'hash'    => hash_hmac( 'sha256', $token, wp_salt( 'auth' ) ),
			'expires' => time() + INSIGHTWEB_SI_LIVE_TTL,
			'user'    => get_current_user_id(),
		),
		false
	);
	return $token;
}

/**
 * Whether a token is the current, unexpired one, for the user who made it.
 *
 * @param string $token Token from the request.
 */
function insightweb_si_live_token_ok( string $token ): bool {
	$t = get_option( INSIGHTWEB_SI_LIVE_TOKEN );
	return is_array( $t ) && '' !== $token && time() < (int) $t['expires'] && get_current_user_id() === (int) $t['user']
		&& hash_equals( (string) $t['hash'], hash_hmac( 'sha256', $token, wp_salt( 'auth' ) ) );
}

/**
 * The Google addresses the live check talks to: google.com and the country domains of the site's market (google.co.in,
 * google.com.au, google.de ...), so a run started from the local Google is not ignored.
 *
 * @return string[]
 */
function insightweb_si_live_origins(): array {
	$cc   = strtolower( (string) ( function_exists( 'insightweb_si_rising_market' ) ? ( insightweb_si_rising_market()['country'] ?? '' ) : '' ) );
	$list = array( 'https://www.google.com' );
	if ( preg_match( '/^[a-z]{2}$/', $cc ) && 'us' !== $cc ) {
		$tld  = 'gb' === $cc ? 'uk' : $cc;
		$list = array_merge( $list, array( 'https://www.google.co.' . $tld, 'https://www.google.com.' . $tld, 'https://www.google.' . $tld ) );
	}
	return array_values( array_unique( (array) apply_filters( 'insightweb_si_live_origins', $list ) ) );
}

/**
 * The bookmarklet for a token. It runs on google.com in the owner's browser.
 *
 * @param string $token Live-check token.
 */
function insightweb_si_bookmarklet( string $token ): string {
	$win  = add_query_arg(
		array(
			'page'  => INSIGHTWEB_SI_SLUG,
			'tab'   => 'checklist',
			'live'  => 1,
			'token' => $token,
		),
		admin_url( 'admin.php' )
	);
	$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	$host = preg_replace( '/^www\./', '', $host );
	$mkt  = insightweb_si_rising_market(); // the live check asks Google for the site's own market
	$gl   = preg_replace( '/[^a-z]/', '', strtolower( $mkt['country'] ) );
	$hl   = preg_replace( '/[^A-Za-z-]/', '', $mkt['language'] );
	// phpcs:disable Generic.Strings.UnnecessaryStringConcat -- readable JavaScript.
	$js = '(()=>{if(!/\.google\./.test(location.hostname)){alert("Open google.com first, then click this again.");return;}'
		. 'const W=' . wp_json_encode( $win ) . ',H=' . wp_json_encode( $host ) . ',O=new URL(W).origin;'
		. 'const w=window.open(W,"awsilive","width=560,height=680");if(!w){alert("Allow pop-ups for Google, then click again.");return;}'
		. 'let q=[],stop=false;'
		. 'const sleep=t=>new Promise(r=>setTimeout(r,t));'
		. 'const one=s=>new Promise(res=>{const f=document.createElement("iframe");f.style.cssText="position:fixed;left:-10000px;top:0;width:1280px;height:2400px";'
		. 'f.src="/search?q="+encodeURIComponent(s)+"&gl=' . $gl . '&hl=' . $hl . '&num=20&pws=0";'
		. 'f.onload=()=>setTimeout(()=>{let r;try{const d=f.contentDocument,u=f.contentWindow.location.href;'
		. 'if(u.includes("/sorry/")||/unusual traffic/i.test(d.body.innerText)){r={captcha:true};}else{'
		. 'const L=[...d.querySelectorAll("#search a h3")].map(h=>h.closest("a")).filter(a=>a&&/^https?:/.test(a.href)).map(a=>a.href).filter(h=>!/(^|\.)google\./.test(new URL(h).hostname));'
		. 'const D=L.map(h=>new URL(h).hostname.replace(/^www\./,""));let p=null,n=0,url="";'
		. 'D.forEach((h,j)=>{if(h===H||h.endsWith("."+H)){n++;if(p===null){p=j+1;url=L[j];}}});'
		. 'r={pos:p!==null&&p<=20?p:null,ours:n,url:url,top3:[...new Set(D)].slice(0,3),paa:[...d.querySelectorAll("[data-q]")].map(x=>x.getAttribute("data-q")).filter(Boolean).slice(0,6)};}'
		. '}catch(e){r={error:String(e)};}f.remove();res(r);},1500);document.body.appendChild(f);});'
		. 'const run=async()=>{for(let i=0;i<q.length&&!stop;i++){const r=await one(q[i].q);'
		. 'if(r.captcha){w.postMessage({type:"insightweb-captcha"},O);return;}'
		. 'w.postMessage({type:"insightweb-result",id:q[i].id,r:r},O);if(i<q.length-1)await sleep(8000+Math.random()*7000);}'
		. 'if(!stop)w.postMessage({type:"insightweb-done"},O);};'
		. 'window.addEventListener("message",e=>{if(e.origin!==O)return;const d=e.data||{};'
		. 'if(d.type==="insightweb-list"&&!q.length){q=d.queries||[];run();}if(d.type==="insightweb-stop")stop=true;});'
		. '})();';
	// phpcs:enable
	return 'javascript:' . rawurlencode( $js );
}

/**
 * Save one live result (from the window the bookmarklet opened). Logged-in owner + nonce + live token.
 */
function insightweb_si_live_save(): void {
	check_ajax_referer( 'insightweb_live', 'nonce' );
	if ( ! current_user_can( insightweb_si_cap() ) || ! insightweb_si_live_token_ok( isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '' ) ) {
		wp_send_json_error( array( 'message' => __( 'The live-check token has expired. Start a new live check.', 'insightweb' ) ), 403 );
	}
	$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	if ( ! $id || ! in_array( $id, insightweb_si_checklist(), true ) ) {
		wp_send_json_error( array( 'message' => __( 'Not on the check list.', 'insightweb' ) ), 400 );
	}
	$pos   = isset( $_POST['pos'] ) && '' !== $_POST['pos'] ? absint( $_POST['pos'] ) : 0;
	$pos   = $pos >= 1 && $pos <= 20 ? $pos : 0;
	$ours  = isset( $_POST['ours'] ) ? min( 20, absint( $_POST['ours'] ) ) : 0;
	$top3  = isset( $_POST['top3'] ) ? array_slice( array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['top3'] ) ), 0, 3 ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised per item.
	$paa   = isset( $_POST['paa'] ) ? array_slice( array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['paa'] ) ), 0, 6 ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised per item.
	$url   = isset( $_POST['url'] ) ? insightweb_si_page_key( esc_url_raw( wp_unslash( $_POST['url'] ) ) ) : '';
	$month = wp_date( 'Y-m-d' ); // The day of the check, so it is newer than any earlier check (the seed's is 22 Oct).
	$ok    = insightweb_si_obs_put(
		$id,
		'',
		'live',
		'position',
		'month',
		$month,
		array(
			'value' => $pos ? (float) $pos : null,
			'txt'   => $pos ? '#' . $pos : '>20',
		)
	);
	$ok    = $ok && insightweb_si_obs_put( $id, '', 'live', 'ours', 'month', $month, array( 'value' => (float) $ours ) );
	$ok    = $ok && insightweb_si_obs_put( $id, '', 'live', 'top3', 'month', $month, array( 'txt' => implode( ', ', $top3 ) ) );
	$ok    = $ok && insightweb_si_obs_put( $id, '', 'live', 'paa', 'month', $month, array( 'txt' => implode( ' | ', $paa ) ) );
	if ( '' !== $url ) {
		$ok = $ok && insightweb_si_obs_put( $id, '', 'live', 'url', 'month', $month, array( 'txt' => $url ) );
	}
	if ( ! $ok ) {
		wp_send_json_error( array( 'message' => __( 'The result could not be saved.', 'insightweb' ) ), 500 );
	}
	insightweb_si_run_ok(
		'live',
		array(
			'rows'  => count( insightweb_si_checklist() ) - count( insightweb_si_live_pending() ),
			'up_to' => wp_date( 'Y-m-d' ),
		)
	);
	wp_send_json_success( array( 'pending' => count( insightweb_si_live_pending() ) ) );
}
add_action( 'wp_ajax_insightweb_live_save', 'insightweb_si_live_save' );

add_action(
	'insightweb_si_load_tab_checklist',
	function () {
		add_screen_option(
			'per_page',
			array(
				'label'   => __( 'Keywords per page', 'insightweb' ),
				'default' => 50,
				'option'  => 'insightweb_checklist_per_page',
			)
		);
		require_once __DIR__ . '/../tables/class-insightweb-checklist-table.php';
		insightweb_si_checklist_handle();
	}
);

add_filter(
	'set_screen_option_insightweb_checklist_per_page',
	function ( $keep, $option, $value ) {
		return max( 10, min( 500, (int) $value ) );
	},
	10,
	3
);

/**
 * Add keywords to the Check list: each becomes (or stays) a keyword with the Tracked role.
 *
 * @param int[]    $list   The list as stored (keyword record IDs).
 * @param string[] $labels Searches to add.
 * @return int[] The list with the new keywords.
 */
function insightweb_si_checklist_merge( array $list, array $labels ): array {
	$ids = insightweb_si_kw_ids( array_values( array_filter( array_map( 'trim', $labels ), 'strlen' ) ), INSIGHTWEB_SI_ROLE_TRACKED );
	return array_values( array_unique( array_merge( $list, array_map( 'intval', $ids ) ) ) );
}

/** Changes from the Check list tab: add keywords, remove (row or bulk), rebuild from the rules, start a live check. */
function insightweb_si_checklist_handle(): void {
	$action = '';
	foreach ( array( 'insightweb_cl', 'action', 'action2' ) as $field ) {
		$v = isset( $_REQUEST[ $field ] ) ? sanitize_key( wp_unslash( $_REQUEST[ $field ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- checked below before any change.
		if ( in_array( $v, array( 'remove', 'add', 'rebuild', 'start' ), true ) ) {
			$action = $v;
			break;
		}
	}
	if ( ! $action ) {
		return;
	}
	check_admin_referer( 'bulk-checklist' );
	if ( ! current_user_can( insightweb_si_cap() ) ) {
		wp_die( esc_html__( 'Not allowed.', 'insightweb' ), 403 );
	}
	$list = insightweb_si_checklist();
	$msg  = '';
	if ( 'remove' === $action ) {
		$ids  = array_map( 'intval', (array) wp_unslash( $_REQUEST['kw'] ?? array() ) );
		$list = array_values( array_diff( $list, $ids ) );
		$msg  = 'removed';
	} elseif ( 'add' === $action ) {
		$lines = preg_split( '/[\r\n]+/', isset( $_POST['keywords'] ) ? sanitize_textarea_field( insightweb_si_import_decode( (string) wp_unslash( $_POST['keywords'] ) ) ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- decoded, then sanitized.
		$list  = insightweb_si_checklist_merge( $list, (array) $lines ); // The same step the Import screen's keyword list takes.
		$msg   = 'added';
	} elseif ( 'rebuild' === $action ) {
		$list = insightweb_si_checklist_defaults();
		$msg  = 'rebuilt';
	} elseif ( 'start' === $action ) {
		set_transient( 'insightweb_live_new_' . get_current_user_id(), insightweb_si_live_token_new(), INSIGHTWEB_SI_LIVE_TTL );
		$msg = 'started';
	}
	update_option( 'insightweb_checklist', array_slice( $list, 0, 500 ), false );
	wp_safe_redirect( add_query_arg( 'cl', $msg, insightweb_si_return_url( 'checklist' ) ) );
	exit;
}

/** The small window the bookmarklet opens: hands over the keywords to check, saves each result, shows progress. */
function insightweb_si_live_window(): void {
	$token = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- the live token is checked here.
	if ( ! insightweb_si_live_token_ok( $token ) ) {
		wp_admin_notice( esc_html__( 'This live-check link has expired or is not yours. Start a new live check on the Check list tab.', 'insightweb' ), array( 'type' => 'error', 'additional_classes' => array( 'inline' ) ) );
		return;
	}
	$pending = insightweb_si_live_pending();
	echo '<h2>' . esc_html__( 'Live Google check', 'insightweb' ) . '</h2>';
	/* translators: %d: keywords left to check this month. */
	echo '<p id="insightweb-live-status">' . esc_html( sprintf( __( '%d keywords to check this month. Keep this window and the Google tab open.', 'insightweb' ), count( $pending ) ) ) . '</p>';
	echo '<p class="insightweb-actions">' . insightweb_btn( __( 'Stop', 'insightweb' ), 'pause', array( 'attrs' => ' id="insightweb-live-stop"' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<ol id="insightweb-live-log"></ol>';
	$cfg = array(
		'ajax'    => admin_url( 'admin-ajax.php' ),
		'nonce'   => wp_create_nonce( 'insightweb_live' ),
		'token'   => $token,
		'queries' => $pending,
		'google'  => insightweb_si_live_origins(),
		'text'    => array(
			/* translators: %d: keywords left. */
			'left'    => __( '%d left.', 'insightweb' ),
			'done'    => __( 'All done for this month. You can close this window.', 'insightweb' ),
			'captcha' => __( 'Google asked for a check ("unusual traffic"), so the run stopped. Solve it or wait a few hours, then click the bookmarklet again: it carries on where it stopped.', 'insightweb' ),
			'stopped' => __( 'Stopped. Click the bookmarklet again to carry on.', 'insightweb' ),
			'nopos'   => __( 'not in the top 20', 'insightweb' ),
			'failed'  => __( 'not saved', 'insightweb' ),
			'noread'  => __( 'could not be read in the Google tab, not saved (it stays on the list)', 'insightweb' ),
		),
	);
	wp_print_inline_script_tag(
		'(function(c){var left=c.queries.length,log=document.getElementById("insightweb-live-log"),st=document.getElementById("insightweb-live-status");'
		. 'function say(t){st.textContent=t;}'
		. 'function line(t){var li=document.createElement("li");li.textContent=t;log.insertBefore(li,log.firstChild);}'
		. 'function send(m){if(!window.opener)return;c.google.forEach(function(o){try{window.opener.postMessage(m,o);}catch(e){}});}'
		. 'var names={};c.queries.forEach(function(q){names[q.id]=q.q;});'
		. 'if(!left){say(c.text.done);}else{send({type:"insightweb-list",queries:c.queries});}'
		. 'document.getElementById("insightweb-live-stop").addEventListener("click",function(){send({type:"insightweb-stop"});say(c.text.stopped);});'
		. 'window.addEventListener("message",function(e){if(c.google.indexOf(e.origin)<0)return;var d=e.data||{};'
		. 'if(d.type==="insightweb-captcha"){say(c.text.captcha);return;}'
		. 'if(d.type==="insightweb-done"){say(c.text.done);return;}'
		. 'if(d.type!=="insightweb-result"||!names[d.id])return;var r=d.r||{};'
		. 'if(r.error){line(names[d.id]+": "+c.text.noread);return;}'
		. 'var b=new URLSearchParams();b.append("action","insightweb_live_save");b.append("nonce",c.nonce);b.append("token",c.token);b.append("id",d.id);'
		. 'b.append("pos",r.pos||"");b.append("ours",r.ours||0);b.append("url",r.url||"");'
		. '(r.top3||[]).forEach(function(x){b.append("top3[]",x);});(r.paa||[]).forEach(function(x){b.append("paa[]",x);});'
		. 'fetch(c.ajax,{method:"POST",credentials:"same-origin",body:b}).then(function(x){return x.json();}).then(function(j){'
		. 'left--;line(names[d.id]+": "+(r.pos?"#"+r.pos:c.text.nopos)+(j&&j.success?"":" ("+c.text.failed+")"));say(c.text.left.replace("%d",left));})'
		. '.catch(function(){line(names[d.id]+": "+c.text.failed);});});'
		. '})(' . wp_json_encode( $cfg ) . ');'
	);
}

add_action(
	'insightweb_si_tab_checklist',
	function () {
		if ( isset( $_GET['live'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- the live token is checked in insightweb_si_live_window().
			insightweb_si_live_window();
			return;
		}
		$msgs = array(
			'removed' => __( 'Removed from the check list.', 'insightweb' ),
			'added'   => __( 'Added to the check list.', 'insightweb' ),
			'rebuilt' => __( 'Check list rebuilt from the rules (P1/P2, brand, quick wins, the first rankings import).', 'insightweb' ),
		);
		$cl   = isset( $_GET['cl'] ) ? sanitize_key( wp_unslash( $_GET['cl'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- message only.
		if ( isset( $msgs[ $cl ] ) ) {
			wp_admin_notice( esc_html( $msgs[ $cl ] ), array( 'type' => 'success', 'additional_classes' => array( 'inline' ) ) );
		}
		global $wpdb;
		$pending  = count( insightweb_si_live_pending() );
		$ids      = insightweb_si_checklist();
		$patterns = $ids && insightweb_si_ready() ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE label LIKE %s AND id IN (' . implode( ',', array_map( 'intval', $ids ) ) . ')', insightweb_si_table( 'keywords' ), '%{%' ) ) : 0; // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- integers.
		$total    = count( $ids ) - $patterns;
		echo '<h2>' . esc_html__( 'Monthly live check', 'insightweb' ) . '</h2>';
		/* translators: 1: keywords checked this month, 2: searchable keywords on the list. */
		$line = sprintf( __( '%1$d of %2$d keywords checked this month.', 'insightweb' ), $total - $pending, $total );
		if ( $patterns ) {
			/* translators: %d: Directory patterns such as "{type} {district}". */
			$line .= ' ' . sprintf( _n( '%d Directory pattern ({district}) is on the list but is not searched.', '%d Directory patterns ({district}) are on the list but are not searched.', $patterns, 'insightweb' ), $patterns );
		}
		echo '<p>' . esc_html( $line ) . '</p>';
		$token = get_transient( 'insightweb_live_new_' . get_current_user_id() );
		if ( $token && insightweb_si_live_token_ok( (string) $token ) ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'Drag this button to your bookmarks bar (it works for 2 hours), open google.com in this browser and click it. A small window opens here and the check runs in the Google tab, 8–15 seconds per keyword. Nothing is sent to GA4.', 'insightweb' ) . '</p>';
			// The javascript: link is the bookmarklet itself; esc_url() would strip it, so it is built from rawurlencode() only.
			echo '<p class="insightweb-actions"><a class="insightweb-btn insightweb-btn--primary" href="' . esc_attr( insightweb_si_bookmarklet( (string) $token ) ) . '">' . insightweb_label( 'play', __( 'Live check', 'insightweb' ) ) . '</a></p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
		echo '<form method="post">';
		wp_nonce_field( 'bulk-checklist' );
		echo '<p class="insightweb-actions">' . insightweb_btn( __( 'Start live check', 'insightweb' ), 'play', array( 'type' => 'submit', 'name' => 'insightweb_cl', 'value' => 'start', 'variant' => 'primary' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo insightweb_btn( __( 'Rebuild the list from the rules', 'insightweb' ), 'refresh', array( 'type' => 'submit', 'name' => 'insightweb_cl', 'value' => 'rebuild' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo '<div class="insightweb-card"><div class="insightweb-field"><label for="insightweb-add">' . esc_html__( 'Add keywords', 'insightweb' ) . '</label><div class="insightweb-field__body">';
		echo '<textarea id="insightweb-add" name="keywords" rows="3" placeholder="' . esc_attr__( 'One keyword per line', 'insightweb' ) . '"></textarea>';
		echo '<span class="insightweb-actions">' . insightweb_btn( __( 'Add to the list', 'insightweb' ), 'add', array( 'type' => 'submit', 'name' => 'insightweb_cl', 'value' => 'add' ) ) . '</span></div></div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo '</form>';
		$table = new InsightWeb_SI_Checklist_Table();
		$table->prepare_items();
		echo '<form method="post"><input type="hidden" name="page" value="' . esc_attr( INSIGHTWEB_SI_SLUG ) . '"><input type="hidden" name="tab" value="checklist">';
		insightweb_table_toolbar( $table, __( 'Search the list', 'insightweb' ), 'insightweb-cl' );
		echo '</form>';
	}
);
