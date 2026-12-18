<?php
/**
 * The Rules tab (admin.php?page=sourceweb-sourcing&tab=rules, under Setup): domain trust, feed tags to leave out, tag
 * rules and section rules. Their saves go through the same functions as the REST routes.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rules: domain trust, feed tags to leave out, tag rules and section rules. Summary rules, the enrichment field rules
 * and the review-queue rules are not here (said on the screen).
 */
function sourceweb_page_rules(): void {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- which row to open for editing; nothing is saved.
	$edit_tag     = isset( $_GET['sw_tag'] ) ? sanitize_title( wp_unslash( $_GET['sw_tag'] ) ) : '';
	$edit_section = isset( $_GET['sw_section'] ) ? sanitize_key( wp_unslash( $_GET['sw_section'] ) ) : '';
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	echo '<p>' . esc_html__( 'The rules the workers and this site follow when an item arrives. Every change is in the Change log with its value before and after.', 'sourceweb' ) . '</p>';

	sourceweb_section_rules_domains();
	sourceweb_section_rules_excluded();
	sourceweb_section_rules_tags( $edit_tag );
	sourceweb_section_rules_sections( $edit_section );

	echo '<h2>' . esc_html__( 'Not on this screen', 'sourceweb' ) . '</h2>';
	sourceweb_scr_limit( __( 'Summary rules (length and wording of summaries), the Directory enrichment field rules and trust order, and the review-queue rules for enrichment values are not editable on this screen. The workers use their built-in defaults for these.', 'sourceweb' ) );
}

/** Domain trust: the publishers marked Allowed or Blocked by hand. */
function sourceweb_section_rules_domains(): void {
	$rows = function_exists( 'sourceweb_rules_domain_overrides' ) ? sourceweb_rules_domain_overrides() : array();
	echo '<h2>' . esc_html__( 'Domain trust', 'sourceweb' ) . '</h2>';
	echo '<p>' . esc_html__( 'Allow a publisher (its items skip the keyword check), leave it neutral (items wait for review), or block it (its items are refused on arrival).', 'sourceweb' ) . '</p>';
	echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Domain', 'sourceweb' ) . '</th><th scope="col">' . esc_html__( 'Name', 'sourceweb' ) . '</th><th scope="col">' . esc_html__( 'Policy', 'sourceweb' ) . '</th><th scope="col">' . esc_html__( 'Last item', 'sourceweb' ) . '</th><th scope="col">' . esc_html__( 'Actions', 'sourceweb' ) . '</th></tr></thead><tbody>';
	if ( ! $rows ) {
		echo '<tr><td colspan="5">' . esc_html__( 'No publisher has been allowed or blocked by hand yet.', 'sourceweb' ) . '</td></tr>';
	}
	foreach ( $rows as $host => $r ) {
		echo '<tr><td><strong>' . esc_html( (string) $host ) . '</strong></td><td>' . esc_html( (string) $r['name'] ) . '</td><td>' . esc_html( (string) ( SOURCEWEB_DOMAIN_TRUST_STATUSES[ $r['status'] ] ?? $r['status'] ) ) . '</td><td>' . esc_html( '' !== (string) $r['last'] ? (string) $r['last'] : '–' ) . '</td><td>';
		sourceweb_scr_form( 'sourceweb_scr_rules_domain_reset', array( 'host' => (string) $host ), 'sourceweb-inline' );
		echo sourceweb_btn( __( 'Reset to neutral', 'sourceweb' ), 'restore', array( 'type' => 'submit', 'size' => 'sm' ) ) . '</form></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	echo '</tbody></table>';
	sourceweb_scr_form( 'sourceweb_scr_rules_domain' );
	echo '<table class="form-table" role="presentation"><tbody>';
	echo '<tr><th scope="row"><label for="sw_dom_host">' . esc_html__( 'Domain', 'sourceweb' ) . '</label></th><td><input type="text" id="sw_dom_host" name="host" class="regular-text" placeholder="example.com" required></td></tr>';
	echo '<tr><th scope="row"><label for="sw_dom_status">' . esc_html__( 'Policy', 'sourceweb' ) . '</label></th><td><select id="sw_dom_status" name="status">';
	foreach ( SOURCEWEB_DOMAIN_TRUST_STATUSES as $k => $l ) {
		echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $l ) . '</option>';
	}
	echo '</select></td></tr>';
	echo '<tr><th scope="row"><label for="sw_dom_name">' . esc_html__( 'Name (optional)', 'sourceweb' ) . '</label></th><td><input type="text" id="sw_dom_name" name="name" class="regular-text"></td></tr>';
	echo '</tbody></table>';
	sourceweb_scr_submit( __( 'Save domain', 'sourceweb' ), 'save', '' );
	echo '</form>';
}

/** Feed categories and tags to leave out. */
function sourceweb_section_rules_excluded(): void {
	$tags = function_exists( 'sourceweb_rules_feed_excluded_tags' ) ? sourceweb_rules_feed_excluded_tags() : array();
	echo '<h2>' . esc_html__( 'Feed tags to leave out', 'sourceweb' ) . '</h2>';
	echo '<p>' . esc_html__( 'Category or tag slugs. A feed item that carries one of them is held for review instead of being published.', 'sourceweb' ) . '</p>';
	sourceweb_scr_form( 'sourceweb_scr_rules_excluded' );
	echo '<p><label for="sw_excl" class="screen-reader-text">' . esc_html__( 'Slugs to leave out', 'sourceweb' ) . '</label><textarea id="sw_excl" name="excluded_tags" rows="4" class="large-text code" placeholder="politics, gossip, sports">' . esc_textarea( implode( "\n", $tags ) ) . '</textarea></p>';
	echo '<p class="sourceweb-meta">' . esc_html__( 'One per line, or separated by commas.', 'sourceweb' ) . '</p>';
	sourceweb_scr_submit( __( 'Save', 'sourceweb' ), 'save', '' );
	echo '</form>';
}

/**
 * Tag rules: give an item a tag when its title or text has one of the phrases; hold it for a person when it matches a hold pattern.
 *
 * @param string $edit The rule's tag to put in the form ('' for a new rule).
 */
function sourceweb_section_rules_tags( string $edit ): void {
	$rules = function_exists( 'sourceweb_rules_tag_rules' ) ? sourceweb_rules_tag_rules() : array();
	$r     = '' !== $edit && isset( $rules[ $edit ] ) ? (array) $rules[ $edit ] : array();
	$edit  = $r ? $edit : '';
	$lines = static fn( $k ) => implode( "\n", array_map( 'strval', (array) ( $r[ $k ] ?? array() ) ) );
	echo '<h2>' . esc_html__( 'Tag rules', 'sourceweb' ) . '</h2>';
	echo '<p>' . esc_html__( 'Give an item a tag when its title or text has one of the phrases. An item that also matches a "hold" pattern, and has none of the "unless" words, waits for a person.', 'sourceweb' ) . '</p>';
	echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Tag', 'sourceweb' ) . '</th><th scope="col">' . esc_html__( 'Any of these phrases', 'sourceweb' ) . '</th><th scope="col">' . esc_html__( 'Hold when', 'sourceweb' ) . '</th><th scope="col">' . esc_html__( 'Unless', 'sourceweb' ) . '</th><th scope="col">' . esc_html__( 'Actions', 'sourceweb' ) . '</th></tr></thead><tbody>';
	if ( ! $rules ) {
		echo '<tr><td colspan="5">' . esc_html__( 'No tag rules yet.', 'sourceweb' ) . '</td></tr>';
	}
	foreach ( $rules as $slug => $row ) {
		$slug = (string) $slug;
		echo '<tr><td><code>' . esc_html( urldecode( $slug ) ) . '</code></td><td>' . esc_html( implode( ', ', array_map( 'strval', (array) ( $row['any'] ?? array() ) ) ) ) . '</td><td>' . esc_html( implode( ', ', array_map( 'strval', (array) ( $row['hold'] ?? array() ) ) ) ) . '</td><td>' . esc_html( implode( ', ', array_map( 'strval', (array) ( $row['unless'] ?? array() ) ) ) ) . '</td><td><span class="sourceweb-btn-group">' . sourceweb_btn( __( 'Edit', 'sourceweb' ), 'edit', array( 'href' => sourceweb_scr_url( 'rules', array( 'sw_tag' => $slug ) ) . '#sw-tag-form', 'size' => 'sm' ) ) . ' '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		sourceweb_scr_form( 'sourceweb_scr_rules_tag_delete', array( 'tag' => $slug ), 'sourceweb-inline' );
		echo sourceweb_btn( __( 'Delete', 'sourceweb' ), 'delete', array( 'type' => 'submit', 'size' => 'sm', 'variant' => 'danger', 'attrs' => ' data-sourceweb-confirm="' . esc_attr__( 'Delete this tag rule? The tag itself stays.', 'sourceweb' ) . '"' ) ) . '</form></span></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	echo '</tbody></table>';
	echo '<h3 id="sw-tag-form">' . esc_html( '' !== $edit ? __( 'Edit the tag rule', 'sourceweb' ) : __( 'Add a tag rule', 'sourceweb' ) ) . '</h3>';
	sourceweb_scr_form( 'sourceweb_scr_rules_tag', array( 'original' => $edit ) );
	echo '<table class="form-table" role="presentation"><tbody>';
	echo '<tr><th scope="row"><label for="sw_tr_tag">' . esc_html__( 'Tag (slug)', 'sourceweb' ) . '</label></th><td><input type="text" id="sw_tr_tag" name="tag" class="regular-text" list="sw_tr_tags" value="' . esc_attr( $edit ) . '" required><datalist id="sw_tr_tags">';
	foreach ( (array) get_terms( array( 'taxonomy' => 'post_tag', 'hide_empty' => false, 'number' => 300, 'orderby' => 'name' ) ) as $t ) {
		if ( $t instanceof WP_Term ) {
			echo '<option value="' . esc_attr( $t->slug ) . '">' . esc_html( $t->name ) . '</option>';
		}
	}
	echo '</datalist></td></tr>';
	echo '<tr><th scope="row"><label for="sw_tr_any">' . esc_html__( 'Any of these phrases', 'sourceweb' ) . '</label></th><td><textarea id="sw_tr_any" name="any" rows="4" class="large-text code" required>' . esc_textarea( $lines( 'any' ) ) . '</textarea><p class="sourceweb-meta">' . esc_html__( 'One per line.', 'sourceweb' ) . '</p></td></tr>';
	echo '<tr><th scope="row"><label for="sw_tr_hold">' . esc_html__( 'Hold when (patterns)', 'sourceweb' ) . '</label></th><td><textarea id="sw_tr_hold" name="hold" rows="3" class="large-text code">' . esc_textarea( $lines( 'hold' ) ) . '</textarea><p class="sourceweb-meta">' . esc_html__( 'Regular expressions, one per line. Optional.', 'sourceweb' ) . '</p></td></tr>';
	echo '<tr><th scope="row"><label for="sw_tr_unless">' . esc_html__( 'Unless these words', 'sourceweb' ) . '</label></th><td><textarea id="sw_tr_unless" name="unless" rows="3" class="large-text code">' . esc_textarea( $lines( 'unless' ) ) . '</textarea></td></tr>';
	echo '<tr><th scope="row"><label for="sw_tr_reason">' . esc_html__( 'Hold reason', 'sourceweb' ) . '</label></th><td><input type="text" id="sw_tr_reason" name="hold_reason" class="large-text" value="' . esc_attr( (string) ( $r['hold_reason'] ?? '' ) ) . '"></td></tr>';
	echo '</tbody></table>';
	sourceweb_scr_submit( '' !== $edit ? __( 'Save tag rule', 'sourceweb' ) : __( 'Add tag rule', 'sourceweb' ), 'add' );
	echo '</form>';
}

/**
 * Section rules: which categories and tags each section (content type) may use.
 *
 * @param string $edit The section to open for editing ('' none).
 */
function sourceweb_section_rules_sections( string $edit ): void {
	$secs   = function_exists( 'sourceweb_rules_sections' ) ? sourceweb_rules_sections( true ) : array();
	$stored = (array) ( sourceweb_sources_config()['sections'] ?? array() );
	echo '<h2>' . esc_html__( 'Section rules', 'sourceweb' ) . '</h2>';
	echo '<p>' . esc_html__( 'Which categories and tags the workers may file each kind of item under. A section with no category ticked uses every category.', 'sourceweb' ) . '</p>';
	echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Section', 'sourceweb' ) . '</th><th scope="col">' . esc_html__( 'Categories', 'sourceweb' ) . '</th><th scope="col">' . esc_html__( 'Tags', 'sourceweb' ) . '</th><th scope="col">' . esc_html__( 'Actions', 'sourceweb' ) . '</th></tr></thead><tbody>';
	if ( ! $secs ) {
		echo '<tr><td colspan="4">' . esc_html__( 'This site has no content types for sourced items yet.', 'sourceweb' ) . '</td></tr>';
	}
	foreach ( $secs as $type => $def ) {
		$cats = array_values( (array) ( $stored[ $type ]['categories'] ?? array() ) );
		$tags = array_values( (array) ( $stored[ $type ]['tags'] ?? array() ) );
		echo '<tr><td>' . esc_html( (string) $def['label'] ) . '</td><td>' . esc_html( $cats ? implode( ', ', sourceweb_rules_names( $cats, 'category' ) ) : __( 'Every category', 'sourceweb' ) ) . '</td><td>' . esc_html( $tags ? implode( ', ', sourceweb_rules_names( $tags, 'post_tag' ) ) : '—' ) . '</td><td><a class="button button-small" href="' . esc_url( sourceweb_scr_url( 'rules', array( 'sw_section' => (string) $type ) ) . '#sw-section-form' ) . '">' . esc_html__( 'Edit', 'sourceweb' ) . '</a></td></tr>';
	}
	echo '</tbody></table>';
	if ( '' === $edit || ! isset( $secs[ $edit ] ) ) {
		return;
	}
	$sec  = (array) ( $stored[ $edit ] ?? array() );
	$have = array(
		'categories' => array_map( 'strval', (array) ( $sec['categories'] ?? array() ) ),
		'tags'       => array_map( 'strval', (array) ( $sec['tags'] ?? array() ) ),
	);
	/* translators: %s: section name. */
	echo '<h3 id="sw-section-form">' . esc_html( sprintf( __( 'Section: %s', 'sourceweb' ), (string) $secs[ $edit ]['label'] ) ) . '</h3>';
	sourceweb_scr_form( 'sourceweb_scr_rules_section', array( 'type' => $edit ) );
	foreach ( array( 'categories' => 'category', 'tags' => 'post_tag' ) as $key => $tax ) {
		$terms = get_terms( array( 'taxonomy' => $tax, 'hide_empty' => false, 'orderby' => 'name', 'number' => 500 ) );
		$terms = is_array( $terms ) ? $terms : array();
		$slugs = array();
		foreach ( $terms as $t ) {
			$slugs[ $t->slug ] = $t->name;
		}
		foreach ( $have[ $key ] as $slug ) { // a ticked slug past the 500 shown, or with no term, still shows
			if ( ! isset( $slugs[ $slug ] ) ) {
				$t             = get_term_by( 'slug', $slug, $tax );
				$slugs[ $slug ] = $t ? $t->name : urldecode( $slug ) . ' (' . __( 'no such term', 'sourceweb' ) . ')';
				if ( ! $t ) {
					echo '<input type="hidden" name="' . esc_attr( 'gone_' . $key ) . '[]" value="' . esc_attr( $slug ) . '">';
				}
			}
		}
		echo '<fieldset><legend><strong>' . esc_html( 'categories' === $key ? __( 'Categories', 'sourceweb' ) : __( 'Tags', 'sourceweb' ) ) . '</strong></legend><div class="sourceweb-scrollbox">';
		if ( ! $slugs ) {
			echo '<span class="sourceweb-meta">' . esc_html__( 'None yet.', 'sourceweb' ) . '</span>';
		}
		foreach ( $slugs as $slug => $name ) {
			$term = get_term_by( 'slug', (string) $slug, $tax );
			if ( ! $term ) {
				continue; // a slug with no term travels in the hidden field above
			}
			echo sourceweb_check( $key . '[]', (string) $name, in_array( (string) $slug, $have[ $key ], true ), (string) $term->term_id, '', $key . '_' . (int) $term->term_id ) . '<br>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
		echo '</div></fieldset>';
	}
	sourceweb_scr_submit( __( 'Save section', 'sourceweb' ), 'save' );
	echo '</form>';
}

add_action( 'admin_post_sourceweb_scr_rules_domain', 'sourceweb_scr_handle_rules_domain' );
add_action( 'admin_post_sourceweb_scr_rules_domain_reset', 'sourceweb_scr_handle_rules_domain_reset' );
add_action( 'admin_post_sourceweb_scr_rules_excluded', 'sourceweb_scr_handle_rules_excluded' );
add_action( 'admin_post_sourceweb_scr_rules_tag', 'sourceweb_scr_handle_rules_tag' );
add_action( 'admin_post_sourceweb_scr_rules_tag_delete', 'sourceweb_scr_handle_rules_tag_delete' );
add_action( 'admin_post_sourceweb_scr_rules_section', 'sourceweb_scr_handle_rules_section' );

/** Save a domain's policy. */
function sourceweb_scr_handle_rules_domain(): void {
	sourceweb_scr_guard( 'sourceweb_scr_rules_domain', sourceweb_scr_cap() );
	$status = sanitize_key( sourceweb_scr_post_text( 'status' ) );
	$ok     = sourceweb_rules_domain_override_save( sourceweb_scr_post_text( 'host' ), $status, sourceweb_scr_post_text( 'name' ) );
	sourceweb_scr_back( 'rules', $ok ? 'success' : 'error', $ok ? __( 'Domain saved.', 'sourceweb' ) : __( 'Not saved: give a domain and a policy.', 'sourceweb' ) );
}

/** Put a domain back to neutral. */
function sourceweb_scr_handle_rules_domain_reset(): void {
	sourceweb_scr_guard( 'sourceweb_scr_rules_domain_reset', sourceweb_scr_cap() );
	$ok = sourceweb_rules_domain_override_delete( sourceweb_scr_post_text( 'host' ) );
	sourceweb_scr_back( 'rules', $ok ? 'success' : 'info', $ok ? __( 'Domain put back to neutral.', 'sourceweb' ) : __( 'Nothing changed.', 'sourceweb' ) );
}

/**
 * Slugs from a posted list (one per line or separated by commas).
 *
 * @param string $text The text.
 * @return string[]
 */
function sourceweb_scr_slugs( string $text ): array {
	return array_values( array_unique( array_filter( array_map( 'sanitize_title', (array) preg_split( '/[\r\n,]+/', $text, -1, PREG_SPLIT_NO_EMPTY ) ) ) ) );
}

/** Save the feed tags to leave out. */
function sourceweb_scr_handle_rules_excluded(): void {
	sourceweb_scr_guard( 'sourceweb_scr_rules_excluded', sourceweb_scr_cap() );
	$new = sourceweb_scr_slugs( sourceweb_scr_post_lines( 'excluded_tags' ) );
	if ( $new === sourceweb_rules_feed_excluded_tags() ) {
		sourceweb_scr_back( 'rules', 'info', __( 'Nothing changed.', 'sourceweb' ) );
	}
	sourceweb_rules_feed_excluded_tags_save( $new );
	sourceweb_scr_back( 'rules', 'success', __( 'Saved. The workers use this from their next run.', 'sourceweb' ) );
}

/** Add or change a tag rule. */
function sourceweb_scr_handle_rules_tag(): void {
	sourceweb_scr_guard( 'sourceweb_scr_rules_tag', sourceweb_scr_cap() );
	$res = sourceweb_rules_tag_save(
		sanitize_title( sourceweb_scr_post_text( 'tag' ) ),
		sanitize_title( sourceweb_scr_post_text( 'original' ) ),
		array(
			'any'         => sourceweb_scr_post_lines( 'any' ),
			'hold'        => sourceweb_scr_post_lines( 'hold' ),
			'unless'      => sourceweb_scr_post_lines( 'unless' ),
			'hold_reason' => sourceweb_scr_post_text( 'hold_reason' ),
		)
	);
	list( $tone, $text ) = sourceweb_rules_message( (string) $res[0], (string) $res[1] );
	sourceweb_scr_back( 'rules', 'warn' === $tone ? 'warning' : $tone, $text );
}

/** Delete a tag rule. */
function sourceweb_scr_handle_rules_tag_delete(): void {
	sourceweb_scr_guard( 'sourceweb_scr_rules_tag_delete', sourceweb_scr_cap() );
	$res = sourceweb_rules_tag_delete( sanitize_title( sourceweb_scr_post_text( 'tag' ) ) );
	list( $tone, $text ) = sourceweb_rules_message( (string) $res[0], (string) $res[1] );
	sourceweb_scr_back( 'rules', $tone, $text );
}

/** Save one section's categories and tags. */
function sourceweb_scr_handle_rules_section(): void {
	sourceweb_scr_guard( 'sourceweb_scr_rules_section', sourceweb_scr_cap() );
	$type = sanitize_key( sourceweb_scr_post_text( 'type' ) );
	if ( ! isset( sourceweb_rules_sections( true )[ $type ] ) ) {
		sourceweb_scr_back( 'rules', 'error', __( 'No such section.', 'sourceweb' ) );
	}
	$ids  = static fn( string $k ): array => isset( $_POST[ $k ] ) ? array_map( 'absint', (array) wp_unslash( $_POST[ $k ] ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked by sourceweb_scr_guard(); whole numbers.
	$gone = static fn( string $k ): array => isset( $_POST[ $k ] ) ? array_map( 'sanitize_title', array_map( 'strval', (array) wp_unslash( $_POST[ $k ] ) ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked by sourceweb_scr_guard(); each is sanitized as a slug.
	$done = sourceweb_sourcing_section_save(
		$type,
		array(
			'categories' => $ids( 'categories' ),
			'tags'       => $ids( 'tags' ),
		),
		array(
			'categories' => $gone( 'gone_categories' ),
			'tags'       => $gone( 'gone_tags' ),
		)
	);
	sourceweb_scr_back( 'rules', 'saved' === $done ? 'success' : 'info', 'saved' === $done ? __( 'Section saved. The workers use it from their next run.', 'sourceweb' ) : __( 'Nothing changed.', 'sourceweb' ) );
}

/* ============================== Places ============================== */
