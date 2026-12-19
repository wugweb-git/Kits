<?php
/**
 * Settings → Connections saves, end to end through the real admin-post handlers, the way a browser posts them: the form is
 * rendered by the plugin, its fields, hidden fields, nonce and action are read from the rendered HTML, a value is typed into a
 * field, the clicked button's own name and value are added, and the result goes to the handler named by the form's hidden
 * `action` field (a button's formaction query is a GET argument, which the POST body's `action` overrides, as in WordPress).
 * The POST is slashed the way wp_magic_quotes() slashes a real request.
 *
 * Covers: a key typed into the field of each place the form is rendered (stored whole, 800 and 2,048 characters; other empty
 * fields of the same form leave other saved keys alone); what a saved key's row offers (a field to replace it?); what a Check
 * button does to a value typed in the same form; the Google service account form with a throwaway key pair made here (never a
 * real key): saved with the GA4 property and no Search Console property, with spaces and a byte-order mark around the JSON,
 * with line breaks inside the key string, with no property, with a bad Search Console property; a refused save (expired
 * nonce, invalid JSON) and what the admin sees after it.
 *
 * RUN ON A THROWAWAY INSTALL ONLY. It rewrites the key options:
 *   wp --path=/path/to/throwaway eval-file plugins/insightweb/tests/connections-save-wp-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test.
if ( ! defined( 'ABSPATH' ) ) {
	exit( "Run via: wp eval-file <this file>\n" );
}

$cs_fail = 0;
$cs_ok   = 0;
$ok      = function ( bool $c, string $what ) use ( &$cs_fail, &$cs_ok ): void {
	echo ( $c ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	$c ? ++$cs_ok : ++$cs_fail;
};
$info = function ( string $what ): void {
	echo 'info ' . $what . "\n";
};

class CsRedirect extends Exception {}
class CsDie extends Exception {
	public $code_http = 0;
}
add_filter( 'wp_redirect', function ( $l ) { throw new CsRedirect( (string) $l ); }, 1 );
add_filter( 'wp_die_handler', function () {
	return function ( $message, $title = '', $args = array() ) {
		$e            = new CsDie( is_string( $message ) ? wp_strip_all_tags( $message ) : 'wp_die' );
		$e->code_http = (int) ( is_array( $args ) ? ( $args['response'] ?? 0 ) : (int) $args );
		throw $e;
	};
} );

$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
if ( ! $admins ) {
	exit( "No administrator on this install.\n" );
}
wp_set_current_user( (int) $admins[0] );
$uid = get_current_user_id();
if ( ! function_exists( 'insightweb_conn_html' ) ) {
	exit( "The Connections screen is not loaded here.\n" );
}
if ( function_exists( 'insightweb_si_install' ) ) {
	insightweb_si_install();
}

/** Every <form> of an HTML string: action, controls in tree order. */
$forms_of = function ( string $html ): array {
	$doc = new DOMDocument();
	libxml_use_internal_errors( true );
	$doc->loadHTML( '<?xml encoding="utf-8" ?><body>' . $html . '</body>' );
	libxml_clear_errors();
	$out = array();
	foreach ( $doc->getElementsByTagName( 'form' ) as $f ) {
		$controls = array();
		foreach ( ( new DOMXPath( $doc ) )->query( './/input|.//textarea|.//select|.//button', $f ) as $c ) {
			$tag  = $c->nodeName;
			$type = strtolower( $c->getAttribute( 'type' ) );
			if ( 'button' === $tag && '' === $type ) {
				$type = 'submit';
			}
			$controls[] = array(
				'tag'        => $tag,
				'type'       => $type ?: ( 'textarea' === $tag ? 'textarea' : ( 'select' === $tag ? 'select' : 'text' ) ),
				'name'       => $c->getAttribute( 'name' ),
				'value'      => 'textarea' === $tag ? $c->textContent : $c->getAttribute( 'value' ),
				'checked'    => $c->hasAttribute( 'checked' ),
				'disabled'   => $c->hasAttribute( 'disabled' ),
				'maxlength'  => $c->getAttribute( 'maxlength' ),
				'formaction' => $c->getAttribute( 'formaction' ),
				'select'     => 'select' === $tag ? ( function () use ( $c ) {
					$v = '';
					foreach ( $c->getElementsByTagName( 'option' ) as $o ) {
						if ( '' === $v || $o->hasAttribute( 'selected' ) ) {
							$v = $o->getAttribute( 'value' );
						}
					}
					return $v;
				} )() : '',
			);
		}
		$action = '';
		foreach ( $controls as $c ) {
			if ( 'action' === $c['name'] ) {
				$action = $c['value'];
			}
		}
		$out[] = array( 'action' => $action, 'controls' => $controls );
	}
	return $out;
};

/** What a browser sends: every named control (checkboxes only when ticked), $typed over it, plus the clicked button. */
$browser_post = function ( array $form, array $typed, ?string $button = null ): array {
	$post   = array();
	$first  = null;
	$action = '';
	foreach ( $form['controls'] as $c ) {
		if ( '' === $c['name'] || $c['disabled'] ) {
			continue;
		}
		if ( in_array( $c['type'], array( 'submit', 'button', 'image' ), true ) ) {
			$first = $first ?? $c;
			if ( null !== $button && $c['name'] === explode( '=', $button )[0] && ( ! str_contains( $button, '=' ) || $c['value'] === explode( '=', $button, 2 )[1] ) ) {
				$pick = $c;
			}
			continue;
		}
		if ( in_array( $c['type'], array( 'checkbox', 'radio' ), true ) && ! $c['checked'] ) {
			continue;
		}
		$v = 'select' === $c['type'] ? $c['select'] : $c['value'];
		parse_str( $c['name'] . '=' . rawurlencode( $v ), $one );
		$post = array_replace_recursive( $post, $one );
	}
	foreach ( $typed as $name => $value ) {
		parse_str( $name . '=' . rawurlencode( $value ), $one );
		$post = array_replace_recursive( $post, $one );
	}
	$btn = isset( $pick ) ? $pick : ( null === $button ? $first : null );
	$get = array();
	if ( $btn && '' !== $btn['name'] ) {
		parse_str( $btn['name'] . '=' . rawurlencode( (string) $btn['value'] ), $one );
		$post = array_replace_recursive( $post, $one );
	}
	if ( $btn && '' !== $btn['formaction'] ) {
		parse_str( (string) parse_url( $btn['formaction'], PHP_URL_QUERY ), $get );
	}
	return array( 'post' => $post, 'get' => $get );
};

/** Run one browser submit. Returns array( redirect, died, http ). */
$submit = function ( array $form, array $typed = array(), ?string $button = null ) use ( $browser_post ): array {
	$b                         = $browser_post( $form, $typed, $button );
	$_POST                     = wp_slash( $b['post'] );
	$_GET                      = $b['get'];
	$_REQUEST                  = array_merge( $_GET, $_POST );
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$res                       = array( 'redirect' => '', 'died' => '', 'http' => 0 );
	try {
		do_action( 'admin_post_' . (string) ( $_REQUEST['action'] ?? '' ) );
		$res['died'] = 'handler returned without redirect';
	} catch ( CsRedirect $e ) {
		$res['redirect'] = $e->getMessage();
	} catch ( CsDie $e ) {
		$res['died'] = $e->getMessage();
		$res['http'] = $e->code_http;
	}
	$_POST = $_GET = $_REQUEST = array();
	return $res;
};

$render_conn = function (): string {
	return insightweb_conn_html();
};
$render_rows = function (): string {
	ob_start();
	do_action( 'insightweb_si_settings_rows' );
	return (string) ob_get_clean();
};
/** Forms posting $action that carry a field named like $needle. */
$find = function ( array $forms, string $action, string $needle ): array {
	$hits = array();
	foreach ( $forms as $f ) {
		if ( $action !== $f['action'] ) {
			continue;
		}
		foreach ( $f['controls'] as $c ) {
			if ( false !== strpos( $c['name'], $needle ) && ! in_array( $c['type'], array( 'submit', 'button' ), true ) ) {
				$hits[] = $f;
				break;
			}
		}
	}
	return $hits;
};
$stored = function ( string $name ): string {
	$o = get_option( INSIGHTWEB_KEYS_OPTION, array() );
	return is_array( $o ) ? (string) ( $o[ $name ] ?? '' ) : '';
};
$tok = function ( int $n, string $seed ): string {
	$s = '';
	while ( strlen( $s ) < $n ) {
		$s .= preg_replace( '/[^A-Za-z0-9]/', '', base64_encode( hash( 'sha256', $seed . strlen( $s ), true ) ) );
	}
	return substr( $s, 0, $n );
};

const CS_CLARITY = 'INSIGHTWEB_CLARITY_TOKEN';
delete_option( INSIGHTWEB_KEYS_OPTION );
delete_option( INSIGHTWEB_GSA_OPTION );

// ---------- 1. Where a Clarity token can be typed, and what a saved one offers ----------
$conn_forms = $forms_of( $render_conn() );
$rows_forms = $forms_of( $render_rows() );
$places     = array( 'Connections row' => $find( $conn_forms, 'insightweb_save_keys', CS_CLARITY ), 'Other-keys table' => $find( $rows_forms, 'insightweb_save_keys', CS_CLARITY ) );
foreach ( $places as $label => $hits ) {
	$info( "no key saved: {$label} has " . count( $hits ) . ' form(s) with a Clarity field' );
}
$ok( 1 === count( $places['Connections row'] ), 'no key saved: the Clarity row has one form with the Clarity field' );
$info( 'the Other-keys table hook also renders the Connections rows, so a Clarity form there is that same row (the browser shows one Clarity form on the screen)' );
foreach ( $places['Connections row'][0]['controls'] ?? array() as $c ) {
	if ( false !== strpos( $c['name'], CS_CLARITY ) ) {
		$ok( '' === $c['maxlength'], 'the Clarity field has no maxlength (' . ( '' === $c['maxlength'] ? 'none' : $c['maxlength'] ) . ')' );
	}
}

// ---------- 2. Typed 800 characters, saved, whole ----------
$t800 = $tok( 800, 'new' );
$r    = $submit( $places['Connections row'][0], array( 'keys[' . CS_CLARITY . ']' => $t800 ) );
$ok( '' !== $r['redirect'] && false !== strpos( $r['redirect'], 'saved=keys' ), 'saving the Clarity row form redirects with saved=keys (' . ( $r['redirect'] ?: $r['died'] ) . ')' );
$ok( false !== strpos( $r['redirect'], 'iw_conn=saved' ) && false !== strpos( $r['redirect'], 'iw_row=clarity' ), 'FINDING: the redirect after a key save carries a confirmation (iw_conn=saved) and marks the row (iw_row=clarity): ' . $r['redirect'] );
$ok( $t800 === $stored( CS_CLARITY ), 'the stored Clarity token is the typed 800 characters, whole (' . strlen( $stored( CS_CLARITY ) ) . ')' );

// Enter in the field: the first submit button of the form is the default one.
delete_option( INSIGHTWEB_KEYS_OPTION );
$forms = $forms_of( $render_conn() );
$f     = $find( $forms, 'insightweb_save_keys', CS_CLARITY )[0];
$first = null;
foreach ( $f['controls'] as $c ) {
	if ( in_array( $c['type'], array( 'submit', 'button' ), true ) ) {
		$first = $c;
		break;
	}
}
$info( 'default (Enter) button of the Clarity form: name=' . $first['name'] . ' value=' . $first['value'] );
$ok( ! str_contains( (string) $first['name'], 'clear' ) && ! str_contains( (string) $first['name'], 'insightweb_test' ), 'Enter in the Clarity field presses a button that is neither Disconnect nor Check' );
$r = $submit( $f, array( 'keys[' . CS_CLARITY . ']' => $t800 ) ); // no button named: Enter
$ok( $t800 === $stored( CS_CLARITY ), 'Enter in the field stores the typed token whole' );

// 2,048 and over: kept to 2,048; spaces and line breaks inside a pasted token are removed.
$t3000 = $tok( 3000, 'long' );
delete_option( INSIGHTWEB_KEYS_OPTION );
$submit( $f, array( 'keys[' . CS_CLARITY . ']' => $t3000 ) );
$ok( 2048 === strlen( $stored( CS_CLARITY ) ), 'a 3,000-character value is stored cut at 2,048 (' . strlen( $stored( CS_CLARITY ) ) . ') with no message about it' );
delete_option( INSIGHTWEB_KEYS_OPTION );
$submit( $f, array( 'keys[' . CS_CLARITY . ']' => substr( $t800, 0, 400 ) . "\r\n  " . substr( $t800, 400 ) . '  ' ) );
$ok( $t800 === $stored( CS_CLARITY ), 'a token pasted with a line break and spaces is stored without them' );

// ---------- 3. A saved key: what does the row offer? ----------
update_option( INSIGHTWEB_KEYS_OPTION, array( CS_CLARITY => $tok( 512, 'old' ) ), false );
$forms = $forms_of( $render_conn() );
$have  = $find( $forms, 'insightweb_save_keys', CS_CLARITY );
$ok( 0 === count( $have ), 'FINDING: with a Clarity token saved, the Connections row has no field to type a new one (' . count( $have ) . ' form with the field); replacing it means Disconnect first' );
$_GET['iw_key'] = 'clarity'; // the row's "Edit credentials" link
$have = $find( $forms_of( $render_conn() ), 'insightweb_save_keys', CS_CLARITY );
unset( $_GET['iw_key'] );
$info( 'FINDING (not changed, a design choice for the owner): "Edit credentials" (iw_key=clarity) opens no field when a key is saved (' . count( $have ) . ' forms); the only way to replace a saved key is Manage → Disconnect (no confirmation, removes the key) → Add API key' );

// Disconnect on the row (the manage menu posts insightweb_conn do=disconnect), then type the new one: the 512 is replaced.
$conn = null;
foreach ( $forms_of( $render_conn() ) as $f2 ) {
	$has_id = false;
	foreach ( $f2['controls'] as $c ) {
		if ( 'id' === $c['name'] && 'clarity' === $c['value'] ) {
			$has_id = true;
		}
	}
	if ( 'insightweb_conn' === $f2['action'] && $has_id ) {
		$disc = $f2;
	}
}
$info( 'the Clarity row posts insightweb_conn with: ' . ( isset( $disc ) ? implode( ', ', array_map( fn( $c ) => $c['name'] . ( $c['value'] ? '=' . $c['value'] : '' ), array_filter( $disc['controls'], fn( $c ) => '' !== $c['name'] && '_wpnonce' !== $c['name'] ) ) ) : 'no form found' ) );
if ( isset( $disc ) ) {
	$r = $submit( $disc, array(), 'do=disconnect' );
	$ok( '' === $stored( CS_CLARITY ), 'Disconnect on the Clarity row removes the saved token (' . strlen( $stored( CS_CLARITY ) ) . ' left)' );
	$f = $find( $forms_of( $render_conn() ), 'insightweb_save_keys', CS_CLARITY );
	$ok( 1 === count( $f ), 'after Disconnect the Clarity field is back' );
	if ( $f ) {
		$submit( $f[0], array( 'keys[' . CS_CLARITY . ']' => $t800 ) );
		$ok( $t800 === $stored( CS_CLARITY ), 'then the new 800-character token is stored whole, in place of the old 512' );
	}
}

// ---------- 4. Other fields of the same form left empty; other saved keys stay ----------
update_option( INSIGHTWEB_KEYS_OPTION, array( 'INSIGHTWEB_PSI_KEY' => 'psi-made-up-key', 'INSIGHTWEB_AHREFS_KEY' => 'ahrefs-made-up-key' ), false );
$forms = $forms_of( $render_conn() );
$f     = $find( $forms, 'insightweb_save_keys', 'INSIGHTWEB_BRIGHTDATA_KEY' );
if ( $f ) {
	$submit( $f[0], array( 'keys[INSIGHTWEB_BRIGHTDATA_KEY]' => 'bd-made-up' ) ); // a form with two fields; the zone is left empty
	$ok( 'bd-made-up' === $stored( 'INSIGHTWEB_BRIGHTDATA_KEY' ), 'a key typed in a two-field form is stored' );
	$ok( 'psi-made-up-key' === $stored( 'INSIGHTWEB_PSI_KEY' ) && 'ahrefs-made-up-key' === $stored( 'INSIGHTWEB_AHREFS_KEY' ), 'the other saved keys stay when a different row is saved' );
}

// ---------- 5. A Check click with a value typed in the same form ----------
// The Other-keys table holds the keys that have no Connections row. One saved (Context.dev), one empty (Amplitude): type in the empty one, press Check on the saved one.
update_option( INSIGHTWEB_KEYS_OPTION, array( 'INSIGHTWEB_CONTEXT_DEV_KEY' => 'ctx-made-up-key' ), false );
$f5 = null;
foreach ( $forms_of( $render_rows() ) as $f ) {
	foreach ( $f['controls'] as $c ) {
		if ( 'insightweb_test' === $c['name'] && 'INSIGHTWEB_CONTEXT_DEV_KEY' === $c['value'] ) {
			$f5 = $f;
		}
	}
}
$ok( null !== $f5, 'the Other-keys table has a Check button for a saved key (Context.dev) in a form with an empty key field' );
if ( $f5 ) {
	set_transient( 'insightweb_keytest_' . $uid, 'x', 1 );
	delete_transient( 'insightweb_keytest_' . $uid );
	add_filter( 'pre_http_request', function () { return new WP_Error( 'http_request_failed', 'no network in this test' ); } );
	$r = $submit( $f5, array( 'keys[INSIGHTWEB_AMPLITUDE_API_KEY]' => 'typed-not-saved-yet' ), 'insightweb_test=INSIGHTWEB_CONTEXT_DEV_KEY' );
	remove_all_filters( 'pre_http_request' );
	$kt = get_transient( 'insightweb_keytest_' . $uid );
	$info( 'Check redirect: ' . $r['redirect'] . ' ; result note: ' . wp_json_encode( $kt ) );
	$ok( '' === $stored( 'INSIGHTWEB_AMPLITUDE_API_KEY' ), 'Check does not save what is typed in another field of the form (it only runs the test)' );
	$ok( is_array( $kt ) && false !== stripos( (string) $kt['message'], 'not saved' ), 'FINDING: Check tells the admin that the value typed in the other field was not saved (' . ( is_array( $kt ) ? $kt['message'] : 'no note' ) . ')' );
}

// ---------- 6. Refused saves: what the admin sees ----------
$f = $find( $forms_of( $render_conn() ), 'insightweb_save_keys', 'INSIGHTWEB_BING_WEBMASTER_KEY' );
if ( $f ) {
	$bad = $f[0];
	foreach ( $bad['controls'] as &$c ) {
		if ( '_wpnonce' === $c['name'] ) {
			$c['value'] = 'expired000';
		}
	}
	unset( $c );
	$r = $submit( $bad, array( 'keys[INSIGHTWEB_BING_WEBMASTER_KEY]' => 'bing-made-up' ) );
	$ok( '' === $r['redirect'] && 403 === $r['http'], 'an expired nonce on the keys form stops with a 403 page: "' . $r['died'] . '"' );
	$ok( '' === $stored( 'INSIGHTWEB_BING_WEBMASTER_KEY' ), 'and nothing is stored' );
}
delete_option( INSIGHTWEB_KEYS_OPTION );
$af = $find( $forms_of( $render_conn() ), 'insightweb_save_keys', 'INSIGHTWEB_AI_URL' );
if ( $af ) {
	$r = $submit( $af[0], array( 'keys[INSIGHTWEB_AI_URL]' => 'http://not-https.example/v1' ) );
	$ok( '' === $stored( 'INSIGHTWEB_AI_URL' ), 'an address that is not https is not stored' );
	$ok( false !== strpos( $r['redirect'], 'iw_conn=error' ), 'FINDING: and the admin is told (iw_conn=error): ' . urldecode( $r['redirect'] ) );
}
$r = $submit( $find( $forms_of( $render_conn() ), 'insightweb_save_keys', CS_CLARITY )[0], array( 'keys[' . CS_CLARITY . ']' => '   ' ) );
$ok( '' === $stored( CS_CLARITY ) && false !== strpos( $r['redirect'], 'iw_conn=error' ), 'FINDING: a spaces-only token stores nothing and the admin is told: ' . urldecode( $r['redirect'] ) );

// ---------- 7. Google service account ----------
$pem  = '';
$pair = function_exists( 'openssl_pkey_new' ) ? @openssl_pkey_new( array( 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA ) ) : false;
if ( $pair ) {
	@openssl_pkey_export( $pair, $pem );
}
if ( '' === (string) $pem ) { // no OpenSSL configuration here (Playground): a made-up PEM body is enough for a save, which parses the shape only
	$pem = "-----BEGIN PRIVATE KEY-----\n" . chunk_split( base64_encode( random_bytes( 96 ) ), 64, "\n" ) . "-----END PRIVATE KEY-----\n";
}
$sa   = array(
	'type'           => 'service_account',
	'project_id'     => 'throwaway-test',
	'client_email'   => 'iw-test@throwaway-test.iam.gserviceaccount.com',
	'private_key'    => $pem,
	'token_uri'      => 'https://oauth2.googleapis.com/token',
);
$json = wp_json_encode( $sa, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
$ok( function_exists( 'sodium_crypto_secretbox' ), 'sodium is available here (the key is stored encrypted with it)' );
$gform = function () use ( $forms_of, $render_rows, $find ) {
	$h = $find( $forms_of( $render_rows() ), 'insightweb_save_gsa', 'gsa_json' );
	return $h ? $h[0] : null;
};
$ok( null !== $gform(), 'the service account form is rendered with a pasted-key field' );
$g = $gform();
$r = $submit( $g, array( 'gsa_json' => $json, 'gsa_ga4' => '123456789', 'gsa_gsc' => '' ) );
$o = get_option( INSIGHTWEB_GSA_OPTION, null );
$ok( is_array( $o ) && '' !== $o['blob'] && $o['email'] === $sa['client_email'] && '123456789' === $o['ga4'] && '' === $o['gsc'], 'GA4 only: the option exists with blob, email and ga4 (' . ( is_array( $o ) ? implode( ',', array_keys( array_filter( $o ) ) ) : 'missing' ) . ')' );
$ok( true === insightweb_gsa_active( 'analytics-4' ) && false === insightweb_gsa_active( 'search-console' ), 'insightweb_gsa_active: analytics-4 true, search-console false' );
$ok( false !== strpos( $render_rows(), $sa['client_email'] ), 'the screen shows the account email after the save' );
$note = get_transient( 'insightweb_gsa_note_' . $uid );
$ok( is_array( $note ) && $note['ok'] && 'Saved.' === $note['message'], 'the confirmation is "Saved." (' . wp_json_encode( $note ) . ')' );
$ok( false !== strpos( $r['redirect'], '#iw-gsa' ), 'the redirect goes to the service account row (#iw-gsa)' );
$ok( false !== strpos( $render_rows(), 'Saved.' ), 'the row shows the confirmation pill' );
$blob = $o['blob'] ?? '';
$ok( false === strpos( (string) wp_json_encode( get_option( INSIGHTWEB_GSA_OPTION ) ), 'PRIVATE KEY' ), 'the private key is not stored in the clear' );

// The Connections row for GA4 reads through the service account, with or without Site Kit.
$row = null;
foreach ( insightweb_connections() as $e ) {
	if ( 'analytics-4' === ( $e['module'] ?? '' ) ) {
		insightweb_conn_set( (string) $e['id'], true );
		$row = insightweb_conn_row( $e );
	}
}
$ok( is_array( $row ) && 'connected' === $row['state'] && false === stripos( (string) $row['status'], 'needs' ), 'FINDING: the GA4 Connections row shows connected once the service account reads it (state "' . ( $row['state'] ?? '?' ) . '", status "' . ( $row['status'] ?? '?' ) . '")' );

// Variants. Each starts from no option.
$variants = array(
	'spaces and a byte-order mark around the JSON' => array( "\xEF\xBB\xBF  \n" . $json . "\n  ", true ),
	'a Windows line-break file'                    => array( str_replace( "\n", "\r\n", $json ), true ),
	'line breaks inside the key string (a mangled paste)' => array( str_replace( '\n', "\n", $json ), false ),
	'the key with its \\n turned into spaces'      => array( str_replace( '\n', ' ', $json ), null ),
	'not JSON'                                     => array( 'not json at all', false ),
	'a different JSON type'                        => array( '{"type":"authorized_user"}', false ),
);
foreach ( $variants as $label => $v ) {
	delete_option( INSIGHTWEB_GSA_OPTION );
	delete_transient( 'insightweb_gsa_note_' . $uid );
	$r    = $submit( $gform(), array( 'gsa_json' => $v[0], 'gsa_ga4' => '123456789' ) );
	$o    = get_option( INSIGHTWEB_GSA_OPTION, null );
	$note = get_transient( 'insightweb_gsa_note_' . $uid );
	$info( "{$label}: option " . ( is_array( $o ) && '' !== $o['blob'] ? 'saved' : 'not saved' ) . ', note "' . ( is_array( $note ) ? $note['message'] : 'none' ) . '"' );
	if ( true === $v[1] ) {
		$ok( is_array( $o ) && '' !== $o['blob'], "{$label}: saved" );
	} elseif ( false === $v[1] ) {
		$ok( ( ! is_array( $o ) || '' === $o['blob'] ) && is_array( $note ) && ! $note['ok'] && '' !== $note['message'], "{$label}: refused, and the screen says why (\"" . ( $note['message'] ?? '' ) . '")' );
		$ok( false !== strpos( $render_rows(), esc_html( (string) ( $note['message'] ?? '?' ) ) ), "{$label}: the refusal is shown on the service account row" );
	}
}
// No property id at all.
delete_option( INSIGHTWEB_GSA_OPTION );
delete_transient( 'insightweb_gsa_note_' . $uid );
$submit( $gform(), array( 'gsa_json' => $json ) );
$o    = get_option( INSIGHTWEB_GSA_OPTION, null );
$note = get_transient( 'insightweb_gsa_note_' . $uid );
$ok( is_array( $o ) && '' !== $o['blob'], 'no property at all: the key is saved' );
$ok( ! insightweb_gsa_active( 'analytics-4' ) && ! insightweb_gsa_active( 'search-console' ), 'no property at all: nothing is active' );
$ok( is_array( $note ) && ( false !== stripos( $note['message'], 'property' ) || false !== stripos( $note['message'], 'no ' ) ), 'FINDING: with a key and no property the confirmation says only "' . ( $note['message'] ?? '' ) . '"; it does not say nothing will be read until a property is added' );
// A bad Search Console property: the whole save is refused, the key too.
delete_option( INSIGHTWEB_GSA_OPTION );
delete_transient( 'insightweb_gsa_note_' . $uid );
$submit( $gform(), array( 'gsa_json' => $json, 'gsa_ga4' => '123456789', 'gsa_gsc' => 'example.com' ) );
$o    = get_option( INSIGHTWEB_GSA_OPTION, null );
$note = get_transient( 'insightweb_gsa_note_' . $uid );
$ok( ! is_array( $o ) && is_array( $note ) && ! $note['ok'], 'a Search Console property typed as example.com refuses the whole save (the key and GA4 id too) with "' . ( $note['message'] ?? '' ) . '"' );
// Expired nonce on the service account form.
$bad = $gform();
foreach ( $bad['controls'] as &$c ) {
	if ( '_wpnonce' === $c['name'] ) {
		$c['value'] = 'expired000';
	}
}
unset( $c );
$r = $submit( $bad, array( 'gsa_json' => $json, 'gsa_ga4' => '123456789' ) );
$ok( '' === $r['redirect'] && 403 === $r['http'] && ! is_array( get_option( INSIGHTWEB_GSA_OPTION, null ) ), 'an expired nonce on the service account form stops with a 403 page and stores nothing: "' . $r['died'] . '"' );
// Saved with test: no network here, the test fails after a good save; the key must stay.
delete_option( INSIGHTWEB_GSA_OPTION );
$submit( $gform(), array( 'gsa_json' => $json, 'gsa_ga4' => '123456789' ) ); // first save, so that the Save and test button is drawn
add_filter( 'pre_http_request', function () { return new WP_Error( 'http_request_failed', 'no network in this test' ); } );
$submit( $gform(), array( 'gsa_json' => '', 'gsa_ga4' => '123456789' ), 'gsa_test=1' );
remove_all_filters( 'pre_http_request' );
$o    = get_option( INSIGHTWEB_GSA_OPTION, null );
$note = get_transient( 'insightweb_gsa_note_' . $uid );
$ok( is_array( $o ) && '' !== $o['blob'], 'Save and test: the key is saved even when the test then fails' );
$ok( is_array( $note ) && ! $note['ok'] && '' !== $note['message'], 'Save and test: the failure is shown ("' . ( $note['message'] ?? '' ) . '")' );
// The key typed again with the saved key present, field left empty: the saved key stays.
$g = $gform();
$submit( $g, array( 'gsa_json' => '', 'gsa_ga4' => '555' ) );
$o = get_option( INSIGHTWEB_GSA_OPTION, null );
$ok( is_array( $o ) && '' !== $o['blob'] && '555' === $o['ga4'], 'saving with the key field left empty keeps the saved key and takes the new GA4 id' );

delete_option( INSIGHTWEB_KEYS_OPTION );
delete_option( INSIGHTWEB_GSA_OPTION );
echo "\n{$cs_ok} ok, {$cs_fail} failed\n";
echo $cs_fail ? "FAILED\n" : "all ok\n";
