<?php
/**
 * The Sources tab (admin.php?page=sourceweb-sourcing): the list of feeds, the feed form (&feed=<id|new>) and the site's
 * list of types, in core WordPress admin markup. Each form posts to admin-post.php with a nonce and a capability check
 * (manage_options, the same as every settings page). Nothing here fetches anything: SourceWeb does not read feeds inside
 * WordPress. The external workers read the lists saved here and push the items to the ingest routes.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The item types a source can have: id => name (the site's own list, Sources → Types). */
function sourceweb_scr_basic_source_types(): array {
	return wp_list_pluck( sourceweb_item_kinds(), 'label' );
}

/**
 * The list controls of Sources from the address (read only): search, status, type, rows per page, page.
 *
 * @return array{s: string, status: string, type: string, per: int, page: int}
 */
function sourceweb_scr_basic_sources_query(): array {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- list controls only; nothing is saved.
	$status = sanitize_key( wp_unslash( $_GET['sw_status'] ?? '' ) );
	return array(
		's'      => sanitize_text_field( wp_unslash( $_GET['sw_s'] ?? '' ) ),
		'status' => in_array( $status, array( 'on', 'off' ), true ) ? $status : '',
		'type'   => sanitize_key( wp_unslash( $_GET['sw_type'] ?? '' ) ),
		'per'    => sourceweb_per_page_arg( 20 ),
		'page'   => max( 1, absint( $_GET['sw_page'] ?? 1 ) ),
	);
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
}

/** Sources: one compact row each (mark, name over its address, state, buttons), with the table toolbar, and add. */
function sourceweb_page_sources(): void {
	$cfg     = function_exists( 'sourceweb_sources_config' ) ? sourceweb_sources_config() : array();
	$all     = array_values( array_filter( (array) ( $cfg['sources'] ?? array() ), 'is_array' ) );
	$types   = sourceweb_scr_basic_source_types();
	$q       = sourceweb_scr_basic_sources_query();
	$kinds   = array_values( array_unique( array_filter( array_map( static fn( $s ) => (string) ( $s['type'] ?? '' ), $all ) ) ) );
	$sources = array_values(
		array_filter(
			$all,
			static function ( $s ) use ( $q ) {
				if ( 'on' === $q['status'] && empty( $s['on'] ) ) {
					return false;
				}
				if ( 'off' === $q['status'] && ! empty( $s['on'] ) ) {
					return false;
				}
				if ( '' !== $q['type'] && (string) ( $s['type'] ?? '' ) !== $q['type'] ) {
					return false;
				}
				return '' === $q['s'] || false !== stripos( (string) ( $s['name'] ?? '' ) . ' ' . (string) ( $s['url'] ?? '' ) . ' ' . (string) ( $s['type'] ?? '' ), $q['s'] );
			}
		)
	);
	$total = count( $sources );
	$pages = max( 1, (int) ceil( $total / $q['per'] ) );
	$page  = min( $pages, $q['page'] );

	echo '<p class="sourceweb-help">' . esc_html__( 'These are the feeds your workers read. WordPress does not fetch them: an external worker reads this list and sends each item to this site (SourceWeb → Workers).', 'sourceweb' ) . '</p>';
	$type_options = array( '' => __( 'All types', 'sourceweb' ) );
	foreach ( $kinds as $k ) {
		$type_options[ $k ] = $types[ $k ] ?? ucfirst( $k );
	}
	sourceweb_toolbar(
		array(
			'id'           => 'sw-src',
			'hidden'       => sourceweb_scr_args( 'sources' ),
			'search_label' => __( 'Search sources', 'sourceweb' ),
			'search'       => $q['s'],
			'filters'      => array(
				array(
					'name'    => 'sw_status',
					'label'   => __( 'Status', 'sourceweb' ),
					'value'   => $q['status'],
					'options' => array( '' => __( 'On and off', 'sourceweb' ), 'on' => __( 'On', 'sourceweb' ), 'off' => __( 'Off', 'sourceweb' ) ),
				),
				array(
					'name'    => 'sw_type',
					'label'   => __( 'Type', 'sourceweb' ),
					'value'   => $q['type'],
					'options' => $type_options,
				),
			),
			'per'          => $q['per'],
			'total'        => $total,
			'page'         => $page,
			'clear'        => sourceweb_scr_url( 'sources' ),
		)
	);

	if ( ! $all ) {
		echo sourceweb_state( 'empty', __( 'No sources yet', 'sourceweb' ), __( 'Add the first one below. The workers read it from their next run.', 'sourceweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	} elseif ( ! $sources ) {
		echo sourceweb_state( 'empty', __( 'No source matches', 'sourceweb' ), __( 'Change the search or the filters.', 'sourceweb' ), sourceweb_btn( __( 'Clear filters', 'sourceweb' ), 'x', array( 'href' => sourceweb_scr_url( 'sources' ) ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	} else {
		echo '<ul class="sourceweb-rows">';
		foreach ( array_slice( $sources, ( $page - 1 ) * $q['per'], $q['per'] ) as $s ) {
			$id   = (string) ( $s['id'] ?? '' );
			$name = (string) ( $s['name'] ?? $id );
			$host = (string) wp_parse_url( (string) ( $s['url'] ?? '' ), PHP_URL_HOST );
			$host = (string) preg_replace( '/^www\./', '', strtolower( $host ) );
			$icon = '' !== $host && function_exists( 'sourceweb_favicon_url' ) ? (string) sourceweb_favicon_url( $host ) : '';
			$on   = ! empty( $s['on'] );
			$kind = (string) ( $s['type'] ?? '' );
			echo '<li class="sourceweb-row"><span class="sourceweb-row__mark">' . sourceweb_brand_chip_img( '' !== $host ? $host : $id, $name, $icon ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
			$addr = (string) ( $s['url'] ?? '' );
			echo '<div class="sourceweb-row__main"><h3 class="sourceweb-row__name">' . esc_html( $name ) . '</h3><p class="sourceweb-row__desc" title="' . esc_attr( $addr ) . '">' . esc_html( $types[ $kind ] ?? ucfirst( $kind ) ) . ( '' !== $addr ? ' · <a href="' . esc_url( $addr ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $addr ) . '</a>' : '' ) . '</p></div>';
			echo '<div class="sourceweb-row__status">' . ( $on ? sourceweb_pill( 'success', __( 'On', 'sourceweb' ), 'play' ) : sourceweb_pill( 'neutral', __( 'Off', 'sourceweb' ), 'pause' ) ) . '</div><div class="sourceweb-row__actions">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
			foreach ( array( 'toggle' => $on ? __( 'Turn off', 'sourceweb' ) : __( 'Turn on', 'sourceweb' ), 'remove' => __( 'Remove', 'sourceweb' ) ) as $op => $label ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				echo '<input type="hidden" name="action" value="sourceweb_scr_source_op"><input type="hidden" name="op" value="' . esc_attr( $op ) . '"><input type="hidden" name="id" value="' . esc_attr( $id ) . '">';
				wp_nonce_field( 'sourceweb_scr_source_op' );
				/* translators: 1: action, 2: source name. */
				$aria = sprintf( __( '%1$s: %2$s', 'sourceweb' ), $label, $name );
				echo sourceweb_btn( $label, 'remove' === $op ? 'delete' : ( $on ? 'pause' : 'play' ), array( 'type' => 'submit', 'size' => 'sm', 'variant' => 'remove' === $op ? 'danger' : '', 'aria_label' => $aria, 'attrs' => 'remove' === $op ? ' data-sourceweb-confirm="' . esc_attr__( 'Remove this source?', 'sourceweb' ) . '"' : '' ) ) . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
			}
			echo sourceweb_logo_controls( '' !== $host ? $host : $id, $name ) . '</div></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
		echo '</ul>';
		sourceweb_scr_basic_pager( $total, $page, $pages, $q );
	}

	echo '<h2>' . esc_html__( 'Add a source', 'sourceweb' ) . '</h2>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	echo '<input type="hidden" name="action" value="sourceweb_scr_source_add">';
	wp_nonce_field( 'sourceweb_scr_source_add' );
	echo '<div class="sourceweb-card">';
	echo sourceweb_field( 'sw_src_name', __( 'Name', 'sourceweb' ), '<input type="text" id="sw_src_name" name="name" required>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo sourceweb_field( 'sw_src_url', __( 'Feed address', 'sourceweb' ), '<input type="url" id="sw_src_url" name="url" placeholder="https://example.com/feed" required>', __( 'The address of the RSS or Atom feed, starting with http or https.', 'sourceweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo sourceweb_field( 'sw_src_type', __( 'Type', 'sourceweb' ), '<select id="sw_src_type" name="type">' . sourceweb_item_kind_options() . '</select>', __( 'What its items are and where they land. The list is yours: Types, below.', 'sourceweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</div>';
	echo sourceweb_actions( sourceweb_btn( __( 'Add source', 'sourceweb' ), 'add', array( 'type' => 'submit', 'variant' => 'primary' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form>';
	sourceweb_section_sources_types();
}

/** The content types a type can land in: name => label. */
function sourceweb_scr_basic_post_types(): array {
	$out = array();
	foreach ( get_post_types( array( 'show_ui' => true ), 'objects' ) as $name => $o ) {
		if ( 'attachment' !== $name && ! preg_match( '/^(wp_|acf-)/', (string) $name ) ) { // not WordPress's or ACF's own admin types
			$out[ $name ] = (string) $o->labels->name;
		}
	}
	return $out;
}

/** Types: the site's own list of what sources bring in, each with the content type it lands in; add and remove. */
function sourceweb_section_sources_types(): void {
	$types = sourceweb_scr_basic_post_types();
	echo '<h2 id="sw-types">' . esc_html__( 'Types', 'sourceweb' ) . '</h2>';
	echo '<p class="sourceweb-help">' . esc_html__( 'What your sources bring in, and the content type each lands in. Name them as you like. A source keeps its type when the type is removed here; its items still arrive.', 'sourceweb' ) . '</p>';
	echo '<ul class="sourceweb-rows">';
	foreach ( sourceweb_item_kinds() as $id => $k ) {
		$pt   = sourceweb_item_kind_post_type( $id );
		$dest = '' !== $pt ? ( $types[ $pt ] ?? $pt ) : __( 'No content type on this site', 'sourceweb' );
		echo '<li class="sourceweb-row"><div class="sourceweb-row__main"><h3 class="sourceweb-row__name">' . esc_html( $k['label'] ) . '</h3><p class="sourceweb-row__desc">' . esc_html( $id . ' · ' . $dest ) . '</p></div><div class="sourceweb-row__actions">';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="sourceweb_scr_type_remove"><input type="hidden" name="id" value="' . esc_attr( $id ) . '">' . wp_nonce_field( 'sourceweb_scr_type_remove', '_wpnonce', true, false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the nonce field core built
		/* translators: %s: type name. */
		echo sourceweb_btn( __( 'Remove', 'sourceweb' ), 'delete', array( 'type' => 'submit', 'size' => 'sm', 'variant' => 'danger', 'aria_label' => sprintf( __( 'Remove type: %s', 'sourceweb' ), $k['label'] ), 'attrs' => ' data-sourceweb-confirm="' . esc_attr__( 'Remove this type?', 'sourceweb' ) . '"' ) ) . '</form></div></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	echo '</ul>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="sourceweb_scr_type_add">';
	wp_nonce_field( 'sourceweb_scr_type_add' );
	$opts = '';
	foreach ( $types as $v => $l ) {
		$opts .= '<option value="' . esc_attr( $v ) . '">' . esc_html( $l ) . '</option>';
	}
	echo '<div class="sourceweb-card">';
	echo sourceweb_field( 'sw_type_name', __( 'Name', 'sourceweb' ), '<input type="text" id="sw_type_name" name="label" maxlength="60" required>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo sourceweb_field( 'sw_type_pt', __( 'Lands in', 'sourceweb' ), '<select id="sw_type_pt" name="post_type">' . $opts . '</select>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</div>';
	echo sourceweb_actions( sourceweb_btn( __( 'Add type', 'sourceweb' ), 'add', array( 'type' => 'submit' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form>';
}

/**
 * Add or replace a type in the site's list, or remove one. Returns the notice code.
 *
 * @param string $op    add or remove.
 * @param array  $input label and post_type (add), id (remove).
 */
function sourceweb_scr_basic_type_save( string $op, array $input ): string {
	$list = array_values( sourceweb_item_kinds_clean( (array) get_option( SOURCEWEB_ITEM_KINDS_OPTION, SOURCEWEB_ITEM_KINDS ) ) );
	if ( 'remove' === $op ) {
		$id   = sanitize_key( (string) ( $input['id'] ?? '' ) );
		$list = array_values( array_filter( $list, static fn( $k ) => $k['id'] !== $id ) );
		update_option( SOURCEWEB_ITEM_KINDS_OPTION, $list, false );
		sourceweb_src_log( 'sources', 'removed type ' . $id );
		return 'type_removed';
	}
	$label = sanitize_text_field( (string) ( $input['label'] ?? '' ) );
	$pt    = sanitize_key( (string) ( $input['post_type'] ?? '' ) );
	$id    = sanitize_key( sanitize_title( $label ) );
	if ( '' === $label || '' === $id || ! post_type_exists( $pt ) ) {
		return 'type_bad';
	}
	$list   = array_values( array_filter( $list, static fn( $k ) => $k['id'] !== $id ) );
	$list[] = array( 'id' => $id, 'label' => $label, 'post_type' => $pt );
	update_option( SOURCEWEB_ITEM_KINDS_OPTION, $list, false );
	sourceweb_src_log( 'sources', 'added type ' . $label . ' (' . $pt . ')' );
	return 'type_added';
}

foreach ( array( 'add', 'remove' ) as $sourceweb_type_op ) {
	add_action(
		'admin_post_sourceweb_scr_type_' . $sourceweb_type_op,
		function () use ( $sourceweb_type_op ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'sourceweb' ), 403 );
			}
			check_admin_referer( 'sourceweb_scr_type_' . $sourceweb_type_op );
			sourceweb_scr_basic_back( 'sources', sourceweb_scr_basic_type_save( $sourceweb_type_op, wp_unslash( $_POST ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is sanitized in sourceweb_scr_basic_type_save()
		}
	);
}

/**
 * The page links under Sources (the toolbar's own choices are kept).
 *
 * @param int   $total Rows in all.
 * @param int   $page  Page now.
 * @param int   $pages Pages.
 * @param array $q     sourceweb_scr_basic_sources_query().
 */
function sourceweb_scr_basic_pager( int $total, int $page, int $pages, array $q ): void {
	if ( $pages < 2 ) {
		return;
	}
	$keep = array_filter(
		array(
			'sw_s'      => $q['s'],
			'sw_status' => $q['status'],
			'sw_type'   => $q['type'],
			'sw_per'    => (string) $q['per'],
		),
		'strlen'
	);
	echo '<div class="tablenav"><div class="tablenav-pages"><span class="displaying-num">' . esc_html( sprintf( /* translators: %s: number of rows. */ _n( '%s row', '%s rows', $total, 'sourceweb' ), number_format_i18n( $total ) ) ) . '</span> ' . wp_kses_post( (string) paginate_links( array( 'base' => add_query_arg( array_map( 'rawurlencode', $keep ), sourceweb_scr_url( 'sources' ) ) . '&sw_page=%#%', 'format' => '', 'current' => $page, 'total' => $pages, 'type' => 'plain', 'prev_text' => '&laquo;', 'next_text' => '&raquo;' ) ) ) . '</div></div>';
}

/** The feed in the address (Sources &feed=<id|new>), or ''. */
function sourceweb_ui_feed_arg(): string {
	return sanitize_key( wp_unslash( $_GET['feed'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which feed to show; nothing is saved here
}

/**
 * The feed form (Sources &feed=<id|new>, with &type= and &host=): sourceweb_sources_edit_form()'s output, so Add Feed and
 * Update post to the same admin-post handler (sourceweb_sourcing_save_feeds), with its nonce.
 */
function sourceweb_section_sources_feed(): void {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- which feed to show; nothing is saved here
	sourceweb_sources_edit_form( sourceweb_ui_feed_arg(), sanitize_key( wp_unslash( $_GET['type'] ?? '' ) ), sourceweb_sourcing_norm_host( sanitize_text_field( wp_unslash( $_GET['host'] ?? '' ) ) ) );
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
}

// Add a source.
add_action(
	'admin_post_sourceweb_scr_source_add',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'sourceweb' ), 403 );
		}
		check_admin_referer( 'sourceweb_scr_source_add' );
		$name  = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$url   = isset( $_POST['url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['url'] ) ), array( 'http', 'https' ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- esc_url_raw() cleans it; trimmed first so a trailing space does not become %20
		$type  = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : 'news';
		$type  = sourceweb_item_kind( $type ) ? $type : (string) array_key_first( sourceweb_item_kinds() );
		$cfg   = (array) sourceweb_sources_config();
		$list  = array_values( (array) ( $cfg['sources'] ?? array() ) );
		if ( '' === $name || '' === $url ) {
			sourceweb_scr_basic_back( 'sources', 'source_bad' );
		}
		if ( in_array( $url, array_column( $list, 'url' ), true ) ) {
			sourceweb_scr_basic_back( 'sources', 'source_dupe' );
		}
		$id = sanitize_key( sanitize_title( $name ) );
		$id = '' === $id ? 'source-' . substr( md5( $url ), 0, 8 ) : $id;
		while ( in_array( $id, array_column( $list, 'id' ), true ) ) {
			$id .= '-' . substr( md5( $url . $id ), 0, 4 );
		}
		$list[]          = array( 'id' => $id, 'name' => $name, 'kind' => 'rss', 'type' => $type, 'url' => $url, 'on' => true, 'filter' => false );
		$cfg['sources']  = $list;
		update_option( 'sourceweb_sources', $cfg, false );
		sourceweb_src_log( 'sources', 'added source ' . $name );
		sourceweb_scr_basic_back( 'sources', 'source_added' );
	}
);

// Switch a source on or off, or remove it.
add_action(
	'admin_post_sourceweb_scr_source_op',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'sourceweb' ), 403 );
		}
		check_admin_referer( 'sourceweb_scr_source_op' );
		$id  = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		$op  = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$cfg = (array) sourceweb_sources_config();
		$out = array();
		$did = '';
		foreach ( array_values( (array) ( $cfg['sources'] ?? array() ) ) as $s ) {
			if ( is_array( $s ) && (string) ( $s['id'] ?? '' ) === $id && '' !== $id ) {
				if ( 'remove' === $op ) {
					$did = 'removed source ' . (string) ( $s['name'] ?? $id );
					continue;
				}
				if ( 'toggle' === $op ) {
					$s['on'] = empty( $s['on'] );
					$did     = ( $s['on'] ? 'turned on source ' : 'turned off source ' ) . (string) ( $s['name'] ?? $id );
				}
			}
			$out[] = $s;
		}
		if ( '' !== $did ) {
			$cfg['sources'] = $out;
			update_option( 'sourceweb_sources', $cfg, false );
			sourceweb_src_log( 'sources', $did );
		}
		sourceweb_scr_basic_back( 'sources', 'remove' === $op ? 'source_removed' : 'source_toggled' );
	}
);
