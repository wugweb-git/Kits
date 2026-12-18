<?php
/**
 * Review-queue rules checks, run by tests/run.php: sourceweb_ar_decide() (autoresolve-model.php) on neutral example rows and
 * the cases around them.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	if ( 'cli' !== PHP_SAPI ) {
		exit;
	}
	define( 'ABSPATH', __DIR__ . '/' );
}

/**
 * The decision's act.
 *
 * @param string $field Field.
 * @param string $now   Current.
 * @param string $value Waiting.
 * @param string $conf  Confidence.
 * @param array  $ctx   Context.
 * @return string
 */
function sourceweb_ar_act( $field, $now, $value, $conf = 'medium', array $ctx = array() ) {
	return sourceweb_ar_decide( $field, $now, $value, $conf, $ctx )['act'];
}

// ---- addresses ----
sourceweb_t( 'reject' === sourceweb_ar_act( 'address', '214/2/12, Mill Lane, Eastfield, Springfield 40012', '214/2/12, Mill Lane, Eastfield, Springfield 40012' ), 'address: the same address adds nothing' );
sourceweb_t( 'reject' === sourceweb_ar_act( 'address', '214 Mill Lane, Eastfield, Springfield', 'Mill Lane Eastfield, 214, Springfield' ), 'address: the same words in another order add nothing' );
sourceweb_t( 'approve' === sourceweb_ar_act( 'address', 'Market Square, Eastfield', 'Old Market Square, Eastfield, Springfield Region (Northgate)' ), 'address: a more specific one that keeps the place is approved' );
sourceweb_t( 'approve' === sourceweb_ar_act( 'address', 'Harbour Road Campus, Westbay', 'Harbour Road Campus, Quay, Westbay Springfield, Ruritania', 'low' ), 'address: the fuller one is approved, even from a low-tier source' );
sourceweb_t( 'leave' === sourceweb_ar_act( 'address', 'Harbour Road Campus, Westbay', 'Westbay, Orchard Avenue 137A, Hillside, Springfield' ), 'address: a different street at medium confidence is left for the owner' );
sourceweb_t( 'approve' === sourceweb_ar_act( 'address', '305 Garden Court, Fort', 'No.305, Gardens Court, Fort, Springfield' ), 'address: a spelling variant and a "No." prefix still count as the same place' );
sourceweb_t( 'reject' === sourceweb_ar_act( 'address', 'Town Hall, Eastfield', '26-1-17, Temple Street Kingsbridge, Springfield Region, Ruritania', 'low' ), 'address: a low-tier source that differs keeps the current address' );
sourceweb_t( 'leave' === sourceweb_ar_act( 'address', 'Millbrook', '788, Station Street Northbridge, Springfield', 'medium' ), 'address: a medium-tier difference is left' );
sourceweb_t( 'leave' === sourceweb_ar_act( 'address', '', 'Anywhere Road, Springfield' ), 'address: an empty field follows the plugin\'s own rules' );
sourceweb_t( 'leave' === sourceweb_ar_act( 'address', '12 Main Road, Fort 40001', '12 Main Road, Fort, Springfield 40002' ), 'address: a longer address with another postal code is left, never approved as the fuller one' );

// ---- postal code ----
sourceweb_t( 'reject' === sourceweb_ar_act( 'postal_code', '226007', '226 007' ), 'postal code: the same digits' );
sourceweb_t( 'reject' === sourceweb_ar_act( 'postal_code', 'SW1A 1AA', 'sw1a-1aa' ), 'postal code: the same letters and digits, case, spaces and hyphens aside' );
sourceweb_t( 'leave' === sourceweb_ar_act( 'postal_code', '226007', '226008' ), 'postal code: different digits are left' );
sourceweb_t( 'leave' === sourceweb_ar_act( 'postal_code', 'SW1A 1AA', 'EC1A 1BB' ), 'postal code: a different code with letters is left' );
sourceweb_t( ! function_exists( 'sourceweb_ar_pin' ), 'no postal code format is built into the plugin (no extraction function)' );

// ---- phone ----
sourceweb_t( 'approve' === sourceweb_ar_act( 'phone', '5550100, 5550101', '+44 5550102', 'low' ), 'phone: a low-tier number is added as an extra' );

// ---- social links ----
sourceweb_t( 'approve' === sourceweb_ar_act( 'facebook', 'https://www.facebook.com/people', 'https://www.facebook.com/people/Example-Community-Trust/100084151012690' ), 'facebook: a current link with no page name is replaced' );
sourceweb_t( 'approve' === sourceweb_ar_act( 'facebook', 'https://www.facebook.com/pages', 'https://www.facebook.com/examplegroup' ), 'facebook: /pages alone is not a page' );
sourceweb_t( 'reject' === sourceweb_ar_act( 'facebook', 'https://www.facebook.com/examplegroup', 'https://www.facebook.com/examplegroup/about' ), 'facebook: the same page with /about is the same link' );
sourceweb_t( 'reject' === sourceweb_ar_act( 'facebook', 'https://www.facebook.com/examplegroup', 'https://www.facebook.com/examplegroup/posts/thank-you-everyone' ), 'facebook: a post is not the page' );
sourceweb_t( 'reject' === sourceweb_ar_act( 'instagram', 'https://www.instagram.com/example_group_one', 'https://instagram.com/example.group.one/' ), 'instagram: the same handle with dots or underscores' );
sourceweb_t( 'leave' === sourceweb_ar_act( 'instagram', 'https://www.instagram.com/examplegroupone/', 'https://www.instagram.com/example_group_network', 'medium' ), 'instagram: a different handle at medium confidence is left' );
sourceweb_t( 'reject' === sourceweb_ar_act( 'instagram', 'https://www.instagram.com/examplegroupone/', 'https://www.instagram.com/other_group', 'low' ), 'instagram: a low-tier different handle keeps the current one' );

// ---- website ----
sourceweb_t( 'reject' === sourceweb_ar_act( 'website', 'https://www.example.org/', 'http://example.org/contact' ), 'website: the same site' );
sourceweb_t( 'leave' === sourceweb_ar_act( 'donate_url', 'https://x.example/donate', 'https://x.example/give' ), 'a link field the plugin no longer names has no rule: left' );

// ---- email ----
sourceweb_t( 'approve' === sourceweb_ar_act( 'email', 'acme4x@gmail.com', 'acmex@gmail.com', 'medium', array( 'own_site' => true, 'site_stem' => 'acmex' ) ), 'email: a typo fixed from the organisation\'s own website name' );
sourceweb_t( 'reject' === sourceweb_ar_act( 'email', 'acme4x@gmail.com', 'acmex@gmail.com', 'medium', array( 'own_site' => false, 'site_stem' => 'acmex' ) ), 'email: the same near-identical pair from another source is not a clear fix' );
sourceweb_t( 'reject' === sourceweb_ar_act( 'email', 'contact.exampleorg@gmail.com', '20contact.exampleorg@gmail.com', 'medium', array( 'own_site' => true, 'site_stem' => 'exampleorg' ) ), 'email: a stray "20" prefix does not replace the good address' );
sourceweb_t( 'approve' === sourceweb_ar_act( 'email', 'pat2000@yaho.com', 'pat2000@yahoo.com' ), 'email: a typo in the domain is fixed' );
sourceweb_t( 'leave' === sourceweb_ar_act( 'email', 'info@a.org', 'office@b.org' ), 'email: a different address is left' );
sourceweb_t( 'leave' === sourceweb_ar_act( 'email', 'someone@gmail.com', 'someone@gmail.co' ), 'email: a near-identical domain that is not a known mail domain is left' );
sourceweb_t( 'approve' === sourceweb_ar_act( 'email', 'info@acmeo.org', 'info@acmex.org', 'medium', array( 'site_host' => 'acmex.org' ) ), 'email: a domain typo fixed to the organisation\'s own website domain' );
sourceweb_t( 'reject' === sourceweb_ar_act( 'email', 'Info@A.org', 'info@a.org' ), 'email: the same address in another case' );

// ---- fields without a rule ----
sourceweb_t( 'leave' === sourceweb_ar_act( 'founded', '1998', '1999' ), 'a field without a rule is left' );

// ---- the rules as rows (add, edit, delete, reorder, switch off) ----
$ar_rows = sourceweb_ar_default_rules();
sourceweb_t( 17 === count( $ar_rows ) && 'address-adds_nothing' === $ar_rows[1]['id'], 'rules: the built-in list has 17 rows with stable ids' );
sourceweb_t( ! array_filter( $ar_rows, fn( $r ) => false !== strpos( $r['id'], 'pin' ) || in_array( $r['field'], array( 'adopt_url', 'donate_url' ), true ) ), 'rules: no row for a postal-code format, a donate link or an adopt link' );
$ar_cond = sourceweb_ar_conditions();
$ar_bad  = array_filter( $ar_rows, fn( $r ) => ! isset( $ar_cond[ $r['cond'] ] ) || ! in_array( $r['field'], $ar_cond[ $r['cond'] ]['fields'], true ) || ! isset( SOURCEWEB_AR_ACTIONS[ $r['action'] ] ) );
sourceweb_t( ! $ar_bad, 'rules: every built-in row uses a condition that fits its field and a known action' );
$ar_off = array_map( fn( $r ) => 'address-fuller' === $r['id'] ? array_merge( $r, array( 'on' => false ) ) : $r, $ar_rows );
sourceweb_t( 'leave' === sourceweb_ar_decide( 'address', '305 Garden Court, Fort', 'No.305, Gardens Court, Fort, Springfield', 'medium', array(), $ar_off )['act'], 'rules: switching a rule off lets the value fall through to a person' );
$ar_edit = array_map( fn( $r ) => 'phone-any' === $r['id'] ? array_merge( $r, array( 'action' => 'leave' ) ) : $r, $ar_rows );
sourceweb_t( 'leave' === sourceweb_ar_decide( 'phone', '5550100', '+44 5550102', 'low', array(), $ar_edit )['act'], 'rules: an edited rule changes the action' );
$ar_none = array_values( array_filter( $ar_rows, fn( $r ) => 'phone' !== $r['field'] ) );
sourceweb_t( 'leave' === sourceweb_ar_decide( 'phone', '5550100', '+44 5550102', 'low', array(), $ar_none )['act'], 'rules: a deleted rule no longer applies' );
$ar_new = array_merge( array( array( 'id' => 'email-any', 'field' => 'email', 'cond' => 'any', 'action' => 'reject', 'on' => true ) ), $ar_rows );
sourceweb_t( 'reject' === sourceweb_ar_decide( 'email', 'info@a.org', 'office@b.org', 'medium', array(), $ar_new )['act'], 'rules: an added rule that comes first decides' );
sourceweb_t( 'leave' === sourceweb_ar_decide( 'email', 'info@a.org', 'office@b.org', 'medium', array(), array_merge( $ar_rows, array( array( 'id' => 'x', 'field' => 'email', 'cond' => 'nonsense', 'action' => 'reject', 'on' => true ) ) ) )['act'], 'rules: a row with an unknown condition is ignored' );
sourceweb_t( 'approve' === sourceweb_ar_decide( 'instagram', 'https://www.instagram.com/p', 'https://www.instagram.com/realpage', 'medium', array(), $ar_rows )['act'], 'rules: the social rules cover Instagram too' );
