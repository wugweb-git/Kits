<?php
/**
 * Form kit (S5): the field dictionary (one definition per field, used by every form), clean-up helpers, the source
 * tag on every entry, a fresh form key for cached pages, and two patterns: the expandable form (S5.6) and the
 * multi-step form (S5.7). Field markup, the spam guard and messages live in forms.php; behaviour in assets/js/forms.js.
 *
 * @package kits-core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Enqueues the forms script (multi-step forms, the ALTCHA widget loader), deferred in the footer. */
function kits_forms_use_script(): void {
	$path = ANIMALWRITES_KITS_CORE_SITE_DIR . 'assets/js/forms.js';
	if ( ! is_readable( $path ) ) {
		return;
	}
	wp_enqueue_script(
		'kits-core-forms',
		plugins_url( 'assets/js/forms.js', ANIMALWRITES_KITS_CORE_SITE_DIR . 'kits-core-site.php' ),
		array(),
		(string) filemtime( $path ),
		array(
			'in_footer' => true,
			'strategy'  => 'defer',
		)
	);
}

/**
 * The phone calling code the site's numbers carry, as "+NN" (or '' when numbers are kept as typed). None by default: a
 * site sets it with the kits_phone_country_code filter ("+44", "44" and "+44 " all read the same).
 *
 * @return string
 */
function kits_phone_country_code() {
	$digits = preg_replace( '/\D+/', '', (string) apply_filters( 'kits_phone_country_code', '' ) );
	return '' === $digits ? '' : '+' . $digits;
}

/**
 * How a site's phone numbers are read, saved and worded. Neutral defaults: no calling code, 6 to 15 digits, no grouping,
 * one plain message. A site changes them with the kits_phone_settings filter (code is the calling code's filter's result).
 *
 * @param string $context Where the number is checked ('form' for the site's own forms, 'fluentforms' for Fluent Forms): a site may differ.
 * @return array{code:string,pattern:string,group:int,example:string,message:string,message_mobile:string,message_number:string}
 */
function kits_phone_settings( $context = 'form' ) {
	$s = array(
		'code'           => kits_phone_country_code(), // "+NN" or ''.
		'pattern'        => '/^\d{6,15}$/', // The national number's digits, with delimiters.
		'group'          => 0, // Saved as "+NN 12345 67890": digits in the first group (0: no grouping).
		'example'        => '', // The field's placeholder.
		'message'        => 'Enter a valid phone number',
		'message_mobile' => 'Enter a valid phone number', // Fluent Forms: a mobile number (phone, WhatsApp).
		'message_number' => 'Enter a valid phone number', // Fluent Forms: any other number.
	);
	$f = (array) apply_filters( 'kits_phone_settings', $s, $context );
	return array_merge( $s, $f );
}

/**
 * A phone number's national digits (the calling code and a leading 0 dropped when the site has a calling code), or ''
 * when it is not a valid number for the site.
 *
 * @param string $v       The phone number as typed.
 * @param string $context 'form' or 'fluentforms' (see kits_phone_settings()).
 * @return string
 */
function kits_phone_national( $v, $context = 'form' ) {
	$d    = preg_replace( '/\D+/', '', (string) $v );
	$s    = kits_phone_settings( $context );
	$re   = (string) $s['pattern'];
	$code = ltrim( (string) $s['code'], '+' );
	if ( '' !== $code && '' !== $d ) {
		if ( 0 === strpos( $d, $code ) && preg_match( $re, substr( $d, strlen( $code ) ) ) ) {
			return substr( $d, strlen( $code ) );
		}
		if ( '0' === $d[0] && preg_match( $re, substr( $d, 1 ) ) ) {
			return substr( $d, 1 );
		}
	}
	return preg_match( $re, $d ) ? $d : '';
}

/**
 * The phone rule as the browser reads it (forms.js): the calling code's digits and the number pattern as a JavaScript
 * regular expression source.
 *
 * @param string $context See kits_phone_settings().
 * @return array{code:string,pattern:string}
 */
function kits_phone_js_rule( $context = 'form' ) {
	$s = kits_phone_settings( $context );
	return array(
		'code'    => ltrim( (string) $s['code'], '+' ),
		'pattern' => (string) preg_replace( '/^\/(.*)\/[a-z]*$/s', '$1', (string) $s['pattern'] ),
	);
}

/**
 * The postal code field's rules and words. Neutral by default (a short code of letters, digits, spaces and hyphens, no
 * lookup); a site sets its own with the kits_postal_code_settings filter.
 *
 * @return array{label:string,placeholder:string,inputmode:string,maxlength:int,pattern:string,regex:string,message:string,lookup:bool}
 */
function kits_postal_code_settings() {
	$s = array(
		'label'       => 'Postal code',
		'placeholder' => '',
		'inputmode'   => '', // 'numeric' for digit-only codes.
		'maxlength'   => 12,
		'pattern'     => '', // The HTML pattern attribute ('' for none).
		'regex'       => '/^[A-Za-z0-9][A-Za-z0-9 \-]{1,9}[A-Za-z0-9]$/', // The server rule, with delimiters.
		'message'     => 'Enter a valid postal code',
		'lookup'      => false, // Whether the site's script fills the place fields from the code.
	);
	return array_merge( $s, (array) apply_filters( 'kits_postal_code_settings', $s ) );
}

/**
 * Field definitions: key => label, type, icon, placeholder, attrs, rules, messages, required.
 * A site sets its own example values with the kits_field_dict filter.
 *
 * @return array
 */
function kits_field_dict() {
	$ph    = kits_phone_settings( 'form' );
	$js    = kits_phone_js_rule( 'form' );
	$phone = array(
		'autocomplete'       => 'tel',
		'inputmode'          => 'tel',
		'maxlength'          => 16,
		'data-rule'          => 'phone',
		'data-msg-phone'     => $ph['message'],
		'data-phone-pattern' => $js['pattern'],
	);
	if ( '' !== $js['code'] ) {
		$phone['data-phone-code'] = $js['code'];
	}
	$pc    = kits_postal_code_settings();
	$d     = array(
		'name'         => array(
			'label'       => 'Your name',
			'icon'        => 'name',
			'placeholder' => 'Your name',
			'attrs'       => array(
				'autocomplete' => 'name',
				'maxlength'    => 80,
			),
			'rules'       => array( 'max:80' ),
			'messages'    => array( 'required' => 'Enter your name' ),
		),
		'email'        => array(
			'label'       => 'Email',
			'type'        => 'email',
			'icon'        => 'mail',
			'placeholder' => 'you@example.com',
			'required'    => true,
			'attrs'       => array(
				'autocomplete' => 'email',
				'inputmode'    => 'email',
				'maxlength'    => 254,
			),
			'rules'       => array( 'email' ),
			'messages'    => array(
				'required' => 'Enter your email address',
				'email'    => 'Enter a full email address, like you@example.com',
			),
		),
		'phone'        => array(
			'label'       => 'Phone',
			'type'        => 'tel',
			'icon'        => 'phone',
			'placeholder' => $ph['example'],
			'attrs'       => $phone,
			'rules'       => array( 'phone' ),
			'messages'    => array(
				'required' => 'Enter your phone number',
				'phone'    => $ph['message'],
			),
		),
		'whatsapp'     => array(
			'label'       => 'WhatsApp',
			'type'        => 'tel',
			'icon'        => 'brand-whatsapp',
			'placeholder' => $ph['example'],
			'attrs'       => $phone,
			'rules'       => array( 'phone' ),
			'messages'    => array( 'phone' => $ph['message'] ),
		),
		'organisation' => array(
			'label'       => 'Organisation',
			'icon'        => 'building',
			'placeholder' => 'Example Trust',
			'attrs'       => array(
				'autocomplete' => 'organization',
				'maxlength'    => 120,
			),
			'rules'       => array( 'max:120' ),
		),
		'role'         => array(
			'label'    => 'Your role here',
			'type'     => 'select',
			'required' => true,
			'messages' => array( 'required' => 'Choose your role' ),
		),
		'pincode'      => array(
			'label'       => $pc['label'],
			'icon'        => 'map-pin',
			'placeholder' => $pc['placeholder'],
			'attrs'       => array_filter(
				array(
					'inputmode'        => $pc['inputmode'],
					'maxlength'        => $pc['maxlength'],
					'autocomplete'     => 'postal-code',
					'pattern'          => $pc['pattern'],
					'data-pin-lookup'  => $pc['lookup'] ? '1' : '',
					'data-msg-pattern' => $pc['message'],
				),
				fn( $v ) => '' !== (string) $v
			),
			'rules'       => array( 'pin' ),
		),
		'state'        => array(
			'label'    => 'State',
			'type'     => 'select',
			'attrs'    => array( 'autocomplete' => 'address-level1' ),
			'messages' => array( 'required' => 'Choose a state' ),
		),
		'district'     => array(
			'label'    => 'District',
			'type'     => 'select',
			'attrs'    => array( 'autocomplete' => 'address-level2' ),
			'messages' => array( 'required' => 'Choose a district' ),
		),
		'area'         => array(
			'label'       => 'Area or locality',
			'placeholder' => '',
			'attrs'       => array(
				'autocomplete' => 'address-level3',
				'maxlength'    => 120,
			),
			'rules'       => array( 'max:120' ),
		),
		'website'      => array(
			'label'       => 'Website',
			'type'        => 'url',
			'icon'        => 'world',
			'placeholder' => 'https://example.org',
			'attrs'       => array(
				'autocomplete' => 'url',
				'inputmode'    => 'url',
				'maxlength'    => 200,
				'data-rule'    => 'url',
				'data-msg-url' => 'Enter a web address, like https://example.org',
			),
			'rules'       => array( 'url' ),
			'messages'    => array( 'url' => 'Enter a web address, like https://example.org' ),
		),
		'reason'       => array(
			'label'    => 'What\'s this about?',
			'type'     => 'select',
			'required' => true,
			'messages' => array( 'required' => 'Choose what this is about' ),
		),
		'message'      => array(
			'label'    => 'Message',
			'type'     => 'textarea',
			'attrs'    => array(
				'maxlength'    => 3000,
				'rows'         => 5,
				'data-counter' => 2500,
			),
			'rules'    => array( 'max:3000' ),
			'messages' => array( 'required' => 'Enter your message' ),
		),
		'logo'         => array(
			'label' => 'Logo',
			'type'  => 'file',
			'attrs' => array(
				'accept'         => 'image/png,image/jpeg,image/webp',
				'data-max-bytes' => 8 * MB_IN_BYTES,
				'data-msg-file'  => 'Use a PNG, JPG or WebP.',
			),
		),
		'consent'      => array(
			'label'    => '',
			'type'     => 'checkbox',
			'required' => true,
			'messages' => array( 'required' => 'Tick the box to agree' ),
		),
	);
	return (array) apply_filters( 'kits_field_dict', $d );
}

/**
 * Server rules and messages for a set of fields: [field => dictionary key], with the required ones listed.
 *
 * @param array $fields Fields: [field => dictionary key].
 * @param array $required Names of the required fields.
 *
 * @return array{0: array, 1: array} rules, messages.
 */
function kits_dict_rules( $fields, $required = array() ) {
	$dict  = kits_field_dict();
	$rules = array();
	$msgs  = array();
	foreach ( $fields as $name => $key ) {
		$name           = is_int( $name ) ? $key : $name;
		$rules[ $name ] = array_merge( in_array( $name, $required, true ) ? array( 'required' ) : array(), (array) ( $dict[ $key ]['rules'] ?? array() ) );
		$msgs[ $name ]  = (array) ( $dict[ $key ]['messages'] ?? array() );
	}
	return array( $rules, $msgs );
}

/**
 * A phone number as the site's national digits (the calling code and a leading 0 dropped when the site has a calling
 * code; see kits_phone_settings()), or '' when it is not a valid number.
 *
 * @param string $v The phone number as typed.
 */
function kits_clean_phone( $v ) {
	return kits_phone_national( $v, 'form' );
}

/**
 * A web address with https:// added when it has none.
 *
 * @param string $v The web address as typed.
 */
function kits_clean_url( $v ) {
	$v = trim( (string) $v );
	return ( '' === $v || preg_match( '#^https?://#i', $v ) ) ? $v : 'https://' . $v;
}

/** Where a form is on the site (S5.8): the page path ("home" on the front page). A page can set data-source. */
function kits_form_source() {
	$path = trim( (string) wp_parse_url( (string) wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	return '' === $path ? 'home' : $path;
}

/** The source a submission came with (hidden field aw_source). */
function kits_submitted_source() {
	return substr( sanitize_text_field( wp_unslash( $_POST['aw_source'] ?? '' ) ), 0, 120 ); // phpcs:ignore WordPress.Security.NonceVerification
}

/**
 * The nonce for a form key, or '' (1.4.1). The key must name a real form: one with an admin-post handler
 * (admin_post_nopriv_{key} or admin_post_{key}) or one a site layer lists with the filter kits_form_nonce_actions.
 * Before, any string got a nonce, so the endpoint minted a valid nonce for any action name to anyone.
 *
 * @param string $form Form key (the admin-post action and nonce action).
 * @return string
 */
function kits_form_nonce_for( $form ) {
	$form = sanitize_key( (string) $form );
	if ( '' === $form ) {
		return '';
	}
	$known = has_action( 'admin_post_nopriv_' . $form ) || has_action( 'admin_post_' . $form ) || in_array( $form, (array) apply_filters( 'kits_form_nonce_actions', array() ), true );
	return $known ? wp_create_nonce( $form ) : '';
}

// A fresh form key when a cached page's key has expired: forms.js asks once, then sends again.
add_action( 'wp_ajax_nopriv_kits_form_nonce', 'kits_form_nonce_json' );
add_action( 'wp_ajax_kits_form_nonce', 'kits_form_nonce_json' );
/**
 * Answer with a fresh form key (AJAX).
 */
function kits_form_nonce_json() {
	nocache_headers();
	wp_send_json( array( 'nonce' => kits_form_nonce_for( wp_unslash( $_GET['form'] ?? '' ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- the answer is the nonce for a known form; sanitized in kits_form_nonce_for()
}

/**
 * Expandable form (S5.6): <details> that opens in place (works without JavaScript); the label becomes "Close" when
 * open; #id opens it and puts focus in the first field; in a group only one is open at a time.
 *
 * @param string $id      Anchor, e.g. "volunteer".
 * @param string $label   Button label.
 * @param string $content The form.
 * @param string $variant '' (primary) or 'secondary'.
 * @param string $group   Group name: one open at a time.
 * @return string
 */
function kits_disclosure( $id, $label, $content, $variant = '', $group = '' ) {
	kits_forms_use_script();
	$open = ! empty( $_GET['aw_err'] ) && false !== strpos( $content, 'aria-invalid' ); // phpcs:ignore WordPress.Security.NonceVerification -- reopen after a failed plain POST
	return '<details class="kit-disclosure" id="' . esc_attr( $id ) . '"' . ( $group ? ' data-group="' . esc_attr( $group ) . '"' : '' ) . ( $open ? ' open' : '' ) . '>'
		. '<summary class="kit-btn' . ( $variant ? ' kit-btn--' . esc_attr( $variant ) : '' ) . '"><span class="kit-disclosure-open">' . esc_html( $label ) . '</span><span class="kit-disclosure-close">Close</span></summary>'
		. '<div class="kit-disclosure-body">' . $content . '</div></details>';
}

/**
 * Multi-step form (S5.7): "Step 1 of 2", Back / Next, values kept between steps, the last step sends.
 * Without JavaScript every step shows and the form sends as one.
 *
 * @param array  $steps  List of [title, fields HTML].
 * @param string $submit Send button label.
 * @return string
 */
function kits_form_steps( $steps, $submit ) {
	kits_forms_use_script();
	$steps = array_values( $steps );
	$n     = count( $steps );
	$out   = '<div class="kit-steps" data-steps="' . (int) $n . '">';
	foreach ( $steps as $i => $s ) {
		$last = $i === $n - 1;
		$out .= '<fieldset class="kit-step" data-step="' . ( $i + 1 ) . '"><legend><span class="kit-step-count">Step ' . ( $i + 1 ) . ' of ' . (int) $n . '</span> ' . esc_html( $s[0] ) . '</legend>' . $s[1]
			. '<div class="kit-step-nav">' . ( $last ? '<button type="submit" class="kit-btn">' . esc_html( $submit ) . '</button>' : '<button type="button" class="kit-btn" data-step-next>Next</button>' )
			. ( $i > 0 ? '<button type="button" class="kit-btn kit-btn--secondary" data-step-back>Back</button>' : '' ) . '</div></fieldset>';
	}
	return $out . '</div>';
}
