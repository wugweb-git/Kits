<?php
/**
 * RankWeb's block editor sidebar and the classic editor's box: the SEO title, description and focus keyword, the page's
 * SEO Score with its six parts (worked out on the server when the page is saved), the search and share previews, and,
 * only when RankWeb writes the page head, the robots, canonical, schema and share fields. Under Rank Math those fields
 * would save and do nothing, so they are left out and Rank Math's own panel sets them.
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/../titles-meta/class-rankweb-robots.php';
require_once __DIR__ . '/../titles-meta/class-rankweb-post-overrides.php';

/**
 * Post types the sidebar and its meta are registered for. Default post, page and the press type; filterable.
 *
 * @return string[]
 */
function rankweb_sidebar_post_types(): array {
	return array_values( array_filter( array_map( 'sanitize_key', (array) apply_filters( 'rankweb_sidebar_post_types', rankweb_types_with( array( 'press' ), array( 'post', 'page' ) ) ) ) ) );
}

/**
 * Register post meta fields for block editor.
 */
add_action(
	'init',
	function () {
		$screens = rankweb_sidebar_post_types();
		foreach ( $screens as $type ) {
			register_post_meta(
				$type,
				'rank_math_focus_keyword',
				array(
					'show_in_rest'  => true,
					'single'        => true,
					'type'          => 'string',
					'auth_callback' => fn() => current_user_can( 'edit_posts' ),
				)
			);
			foreach ( array( 'rank_math_title', 'rank_math_description' ) as $key ) { // Rank Math's own fields: the sidebar edits what the page prints.
				register_post_meta(
					$type,
					$key,
					array(
						'show_in_rest'      => true,
						'single'            => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'auth_callback'     => fn() => current_user_can( 'edit_posts' ),
					)
				);
			}
			register_post_meta(
				$type,
				'_rankweb_score',
				array(
					'show_in_rest'  => true,
					'single'        => true,
					'type'          => 'integer',
					'auth_callback' => fn() => current_user_can( 'edit_posts' ),
				)
			);
			register_post_meta(
				$type,
				'_rankweb_schema_type',
				array(
					'show_in_rest'      => true,
					'single'            => true,
					'type'              => 'string',
					'sanitize_callback' => fn( $v ) => function_exists( 'rankweb_schema_types' ) && in_array( $v, rankweb_schema_types(), true ) ? $v : '',
					'auth_callback'     => fn() => current_user_can( 'edit_posts' ),
				)
			);
			register_post_meta(
				$type,
				'_rankweb_description',
				array(
					'show_in_rest'      => true,
					'single'            => true,
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_textarea_field',
					'auth_callback'     => fn() => current_user_can( 'edit_posts' ),
				)
			);
			register_post_meta(
				$type,
				'_rankweb_noindex',
				array(
					'show_in_rest'      => true,
					'single'            => true,
					'type'              => 'string',
					'sanitize_callback' => fn( $v ) => '1' === (string) $v ? '1' : '',
					'auth_callback'     => fn() => current_user_can( 'edit_posts' ),
				)
			);
			foreach ( RankWeb_Post_Overrides::KEYS as $override_key ) {
				register_post_meta(
					$type,
					$override_key,
					array(
						'show_in_rest'      => true,
						'single'            => true,
						'type'              => 'string',
						'sanitize_callback' => array( 'RankWeb_Post_Overrides', 'clean_url' ),
						'auth_callback'     => fn() => current_user_can( 'edit_posts' ),
					)
				);
			}
			foreach ( RankWeb_Post_Overrides::TEXT_KEYS as $text_key ) {
				register_post_meta(
					$type,
					$text_key,
					array(
						'show_in_rest'      => true,
						'single'            => true,
						'type'              => 'string',
						'sanitize_callback' => array( 'RankWeb_Post_Overrides', 'clean_text' ),
						'auth_callback'     => fn() => current_user_can( 'edit_posts' ),
					)
				);
			}
			foreach ( array( '_rankweb_nofollow', '_rankweb_noarchive', '_rankweb_nosnippet' ) as $flag_key ) {
				register_post_meta(
					$type,
					$flag_key,
					array(
						'show_in_rest'      => true,
						'single'            => true,
						'type'              => 'string',
						'sanitize_callback' => fn( $v ) => '1' === (string) $v ? '1' : '',
						'auth_callback'     => fn() => current_user_can( 'edit_posts' ),
					)
				);
			}
			register_post_meta(
				$type,
				'_rankweb_max_snippet',
				array(
					'show_in_rest'      => true,
					'single'            => true,
					'type'              => 'string',
					'sanitize_callback' => fn( $v ) => null === RankWeb_Robots::max_snippet( $v ) ? '' : (string) RankWeb_Robots::max_snippet( $v ),
					'auth_callback'     => fn() => current_user_can( 'edit_posts' ),
				)
			);
		}
	}
);

/**
 * Enqueue Block Editor Sidebar Assets.
 */
add_action(
	'enqueue_block_editor_assets',
	function () {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->post_type, rankweb_sidebar_post_types(), true ) ) {
			return;
		}

		$dir = plugin_dir_path( dirname( __FILE__, 3 ) );
		$uri = plugin_dir_url( dirname( __FILE__, 3 ) );

		wp_enqueue_script(
			'rankweb-editor-sidebar',
			$uri . 'assets/admin/editor-sidebar.js',
			array( 'wp-plugins', 'wp-editor', 'wp-edit-post', 'wp-core-data', 'wp-element', 'wp-components', 'wp-data', 'wp-compose', 'wp-i18n', 'wp-api-fetch' ),
			(string) filemtime( $dir . 'assets/admin/editor-sidebar.js' ),
			true
		);

		wp_enqueue_style(
			'rankweb-editor-sidebar',
			$uri . 'assets/admin/editor-sidebar.css',
			array( 'wp-components' ),
			(string) filemtime( $dir . 'assets/admin/editor-sidebar.css' )
		);

		wp_localize_script(
			'rankweb-editor-sidebar',
			'rankwebEditorData',
			array(
				'siteUrl'    => untrailingslashit( get_site_url() ),
				'siteHost'   => (string) wp_parse_url( get_site_url(), PHP_URL_HOST ),
				'siteName'   => get_bloginfo( 'name' ),
				'postType'   => $screen->post_type,
				'postId'     => get_the_ID(),
				'pluginName' => 'RankWeb SEO',
				'schemaTypes' => function_exists( 'rankweb_schema_types' ) ? rankweb_schema_types() : array( 'Article' ),
				'printsHead'  => rankweb_sidebar_prints_head(),
				'scoreLabels' => rankweb_sidebar_score_labels(),
			)
		);
	}
);

/** Whether RankWeb writes the page head here; when Rank Math does, RankWeb's robots, canonical, schema and share fields do nothing. */
function rankweb_sidebar_prints_head(): bool {
	return function_exists( 'rankweb_prints_head' ) && rankweb_prints_head();
}

/** The names of the score's parts and checks, as the SEO Score screen shows them. */
function rankweb_sidebar_score_labels(): array {
	if ( ! function_exists( 'rankweb_score_parts' ) ) {
		require_once dirname( __DIR__, 3 ) . '/admin/pages/score.php';
	}
	return array(
		'parts'  => array_map( fn( $p ) => $p[0], rankweb_score_parts() ),
		'checks' => rankweb_score_check_names(),
	);
}

/* ---------- Classic editor: the same robots choices as the block editor sidebar, in a meta box ---------- */

add_action(
	'add_meta_boxes',
	function ( $post_type, $post = null ) {
		if ( ! $post instanceof WP_Post || ! in_array( (string) $post_type, rankweb_sidebar_post_types(), true ) || ! current_user_can( 'edit_post', (int) $post->ID ) ) {
			return;
		}
		add_meta_box(
			'rankweb-robots',
			__( 'Search engines (RankWeb)', 'rankweb' ),
			'rankweb_robots_box',
			$post_type,
			'side',
			'default',
			array( '__back_compat_meta_box' => true ) // the block editor has these in the RankWeb sidebar, so it hides this box
		);
	},
	10,
	2
);

/** The classic robots box. */
function rankweb_robots_box( WP_Post $post ): void {
	$id = (int) $post->ID;
	wp_nonce_field( 'rankweb_robots_' . $id, 'rankweb_robots_nonce' );
	if ( ! rankweb_sidebar_prints_head() ) {
		echo '<p class="description">' . esc_html__( 'Rank Math writes this page\'s head: set robots, canonical and the share card in Rank Math\'s box.', 'rankweb' ) . '</p>';
		echo '<p><label for="rankweb-redirect">' . esc_html__( 'Send visitors to (301 redirect)', 'rankweb' ) . '</label><br /><input type="url" class="widefat" id="rankweb-redirect" name="rankweb_robots[redirect]" value="' . esc_attr( (string) get_post_meta( $id, RankWeb_Post_Overrides::KEYS['redirect'], true ) ) . '" /></p>';
		echo '<input type="hidden" name="rankweb_robots_only" value="redirect" />';
		do_action( 'rankweb_robots_box_after', $post );
		return;
	}
	$rows = array(
		'noindex'   => __( 'Keep out of search results', 'rankweb' ),
		'nofollow'  => __( 'Do not follow links on this page', 'rankweb' ),
		'noarchive' => __( 'Do not show a cached copy', 'rankweb' ),
		'nosnippet' => __( 'Do not show a text snippet', 'rankweb' ),
	);
	foreach ( $rows as $key => $label ) {
		echo '<p><label><input type="checkbox" name="rankweb_robots[' . esc_attr( $key ) . ']" value="1"' . checked( '1', (string) get_post_meta( $id, '_rankweb_' . $key, true ), false ) . ' /> ' . esc_html( $label ) . '</label></p>';
	}
	echo '<p><label for="rankweb-max-snippet">' . esc_html__( 'Longest text snippet (characters)', 'rankweb' ) . '</label><br /><input type="number" min="-1" id="rankweb-max-snippet" name="rankweb_robots[max_snippet]" value="' . esc_attr( (string) get_post_meta( $id, '_rankweb_max_snippet', true ) ) . '" aria-describedby="rankweb-max-snippet-help" /></p>';
	foreach ( array( 'og_title' => __( 'Share title (leave empty for the page title)', 'rankweb' ), 'og_description' => __( 'Share description (leave empty for the description)', 'rankweb' ) ) as $field => $label ) {
		echo '<p><label for="rankweb-' . esc_attr( $field ) . '">' . esc_html( $label ) . '</label><br /><input type="text" class="widefat" id="rankweb-' . esc_attr( $field ) . '" name="rankweb_robots[' . esc_attr( $field ) . ']" value="' . esc_attr( (string) get_post_meta( $id, RankWeb_Post_Overrides::TEXT_KEYS[ $field ], true ) ) . '" /></p>';
	}
	foreach ( array( 'canonical' => __( 'Canonical address (leave empty for the page itself)', 'rankweb' ), 'redirect' => __( 'Send visitors to (301 redirect)', 'rankweb' ), 'og_image' => __( 'Share image address', 'rankweb' ) ) as $field => $label ) {
		echo '<p><label for="rankweb-' . esc_attr( $field ) . '">' . esc_html( $label ) . '</label><br /><input type="url" class="widefat" id="rankweb-' . esc_attr( $field ) . '" name="rankweb_robots[' . esc_attr( $field ) . ']" value="' . esc_attr( (string) get_post_meta( $id, RankWeb_Post_Overrides::KEYS[ $field ], true ) ) . '" /></p>';
	}
	do_action( 'rankweb_robots_box_after', $post );
	echo '<p class="description" id="rankweb-max-snippet-help">' . esc_html__( 'Leave empty for no rule, -1 for no limit.', 'rankweb' ) . '</p>';
}

add_action(
	'save_post',
	function ( $post_id ) {
		$post_id = (int) $post_id;
		if ( wp_is_post_revision( $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || empty( $_POST['rankweb_robots_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['rankweb_robots_nonce'] ) ), 'rankweb_robots_' . $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$form   = isset( $_POST['rankweb_robots'] ) && is_array( $_POST['rankweb_robots'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['rankweb_robots'] ) ) : array();
		$values = array_merge( RankWeb_Robots::clean_form( $form ), RankWeb_Post_Overrides::clean_form( $form ) );
		if ( ! empty( $_POST['rankweb_robots_only'] ) ) { // the box showed the redirect alone (Rank Math writes the head): keep every other field as it was
			$values = array_intersect_key( $values, array( RankWeb_Post_Overrides::KEYS['redirect'] => true ) );
		}
		foreach ( $values as $key => $value ) {
			if ( '' === $value ) {
				delete_post_meta( $post_id, $key );
			} else {
				update_post_meta( $post_id, $key, $value );
			}
		}
	}
);
