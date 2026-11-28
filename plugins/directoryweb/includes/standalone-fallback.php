<?php
/**
 * DirectoryWeb's own helpers (phone and social-link rules, form lookup, REST permission check).
 * Provides plugin-specific fallback implementations for UI primitives, formats, and REST permissions.
 *
 * @package directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'DIRECTORYWEB_FF_SOCIAL' ) ) {
	define(
		'DIRECTORYWEB_FF_SOCIAL',
		array(
			'l_instagram' => array( 'directoryweb_instagram', 'https://www.instagram.com/%s/' ),
			'l_facebook'  => array( 'directoryweb_facebook', 'https://www.facebook.com/%s' ),
			'l_x'         => array( 'directoryweb_x', 'https://x.com/%s' ),
			'l_youtube'   => array( 'directoryweb_youtube', 'https://www.youtube.com/@%s' ),
			'l_linkedin'  => array( 'directoryweb_linkedin', 'https://www.linkedin.com/company/%s' ),
		)
	);
}

if ( ! defined( 'DIRECTORYWEB_FF_DATES' ) ) {
	define( 'DIRECTORYWEB_FF_DATES', array( 'l_reg_date' ) );
}

if ( ! defined( 'DIRECTORYWEB_FF_SOCIAL_HOSTS' ) ) {
	define(
		'DIRECTORYWEB_FF_SOCIAL_HOSTS',
		array(
			'l_instagram' => array( 'instagram\.com', '' ),
			'l_facebook'  => array( '(?:facebook|fb)\.com', '' ),
			'l_x'         => array( '(?:x|twitter)\.com', '' ),
			'l_youtube'   => array( 'youtube\.com', '@' ),
			'l_linkedin'  => array( 'linkedin\.com', 'company/' ),
		)
	);
}

if ( ! function_exists( 'directoryweb_ff_social_map' ) ) {
	/** Form field => [ listing meta key, profile link pattern ] for the social links: DirectoryWeb's own table. */
	function directoryweb_ff_social_map(): array {
		return DIRECTORYWEB_FF_SOCIAL;
	}
}

if ( ! function_exists( 'directoryweb_ff_ticked' ) ) {
	/** Whether a checkbox field was ticked in a Fluent Forms submission (any value but empty or "0"). */
	function directoryweb_ff_ticked( $data, $name ): bool {
		return (bool) array_filter( (array) ( $data[ $name ] ?? array() ), fn( $v ) => '' !== (string) $v && '0' !== (string) $v );
	}
}

if ( ! function_exists( 'directoryweb_ff_dates' ) ) {
	/** The claim form fields that hold a date (shown as "j M Y", stored as Y-m-d); a site adds its own with the `directoryweb_ff_dates` filter. */
	function directoryweb_ff_dates(): array {
		$dates = apply_filters( 'directoryweb_ff_dates', array( 'l_reg_date' ) );
		return is_array( $dates ) ? $dates : array( 'l_reg_date' );
	}
}

if ( ! function_exists( 'directoryweb_count' ) ) {
	/**
	 * Formats a count badge.
	 *
	 * @param int|float|string $n Count.
	 * @return string
	 */
	function directoryweb_count( $n ) {
		directoryweb_front_style();
		return '<span class="directoryweb-count">' . esc_html( number_format_i18n( (int) $n ) ) . '</span>';
	}
}

if ( ! function_exists( 'directoryweb_front_style' ) ) {
	/**
	 * Loads the plugin's own front-end stylesheet (buttons, tags, cards, fields, icons, filter sheet) on the page that
	 * prints its markup. Safe to call many times, and a no-op in wp-admin and outside WordPress (tests, CLI).
	 */
	function directoryweb_front_style(): void {
		if ( ! function_exists( 'wp_enqueue_style' ) || ( function_exists( 'is_admin' ) && is_admin() ) ) {
			return;
		}
		$file = defined( 'DIRECTORYWEB_DIR' ) ? DIRECTORYWEB_DIR . 'assets/css/directoryweb-front.css' : '';
		$ver  = ( defined( 'DIRECTORYWEB_VERSION' ) ? DIRECTORYWEB_VERSION : '1' ) . ( '' !== $file && is_readable( $file ) ? '-' . (string) filemtime( $file ) : '' );
		if ( ! wp_style_is( 'directoryweb-front', 'registered' ) ) {
			wp_register_style( 'directoryweb-front', defined( 'DIRECTORYWEB_FILE' ) ? plugins_url( 'assets/css/directoryweb-front.css', DIRECTORYWEB_FILE ) : '', array(), $ver );
		}
		wp_enqueue_style( 'directoryweb-front' );
	}
}

if ( ! function_exists( 'directoryweb_icon_paths' ) ) {
	/**
	 * The plugin's own icon set: inner SVG markup (24x24 grid, 2px round strokes) by icon name. Static, trusted markup.
	 *
	 * @return array<string,string>
	 */
	function directoryweb_icon_paths(): array {
		static $set = null;
		if ( null === $set ) {
			$tag = '<path d="M12.6 2.6A2 2 0 0 0 11.2 2H4a2 2 0 0 0-2 2v7.2a2 2 0 0 0 .6 1.4l8.7 8.7a2.4 2.4 0 0 0 3.4 0l6.6-6.6a2.4 2.4 0 0 0 0-3.4z"/><circle cx="7.5" cy="7.5" r=".5" fill="currentColor"/>';
			$set = array(
				'map-pin'        => '<path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/>',
				'phone'          => '<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 1.9.7 2.8a2 2 0 0 1-.5 2.1L8.1 9.9a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.8.7a2 2 0 0 1 1.7 2Z"/>',
				'mail'           => '<rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/>',
				'world'          => '<circle cx="12" cy="12" r="10"/><path d="M2 12h20"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/>',
				'calendar'       => '<path d="M8 2v4M16 2v4"/><rect width="18" height="18" x="3" y="4" rx="2"/><path d="M3 10h18"/>',
				'search'         => '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
				'x'              => '<path d="M18 6 6 18M6 6l12 12"/>',
				'check'          => '<path d="M20 6 9 17l-5-5"/>',
				'clock'          => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
				'arrow-right'    => '<path d="M5 12h14M12 5l7 7-7 7"/>',
				'external-link'  => '<path d="M15 3h6v6M10 14 21 3M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>',
				'sliders'        => '<path d="M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3M1 14h6M9 8h6M17 16h6"/>',
				'star'           => '<path d="m12 2 3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21l1.2-6.8-5-4.9 6.9-1z"/>',
				'heart'          => '<path d="M19 14c1.5-1.5 3-3.2 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.8 0-3 .5-4.5 2-1.5-1.5-2.7-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4 3 5.5l7 7Z"/>',
				'name'           => '<path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
				'research'       => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M16 13H8M16 17H8M10 9H8"/>',
				'home'           => '<path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M9 22V12h6v10"/>',
				'alert'          => '<path d="m21.7 18-8-14a2 2 0 0 0-3.4 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.7-3Z"/><path d="M12 9v4M12 17h.01"/>',
				'link'           => '<path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/>',
				'instagram'      => '<rect width="20" height="20" x="2" y="2" rx="5"/><circle cx="12" cy="12" r="4"/><path d="M17.5 6.5h.01"/>',
				'facebook'       => '<path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"/>',
				'x-brand'        => '<path d="M4 4l16 16M20 4 4 20"/>',
				'youtube'        => '<path d="M2.5 17a24.1 24.1 0 0 1 0-10 2 2 0 0 1 1.4-1.4 49.6 49.6 0 0 1 16.2 0A2 2 0 0 1 21.5 7a24.1 24.1 0 0 1 0 10 2 2 0 0 1-1.4 1.4 49.6 49.6 0 0 1-16.2 0A2 2 0 0 1 2.5 17"/><path d="m10 15 5-3-5-3z"/>',
				'brand-whatsapp' => '<path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z"/>',
				'tag'            => $tag,
			);
		}
		return $set;
	}
}

if ( ! function_exists( 'directoryweb_icon' ) ) {
	/**
	 * Renders an inline SVG icon (decorative: aria-hidden). Unknown names, and every `type-*` name, get the generic tag icon.
	 *
	 * @param string $name  Icon name.
	 * @param string $class Additional CSS classes.
	 * @return string
	 */
	function directoryweb_icon( $name, $class = '' ) {
		directoryweb_front_style();
		$name  = (string) $name;
		$set   = directoryweb_icon_paths();
		$inner = $set[ $name ] ?? $set['tag'];
		$cls   = 'directoryweb-ico directoryweb-ico--' . preg_replace( '/[^a-z0-9_-]/i', '', $name ) . ( '' !== $class ? ' ' . esc_attr( $class ) : '' );
		return '<svg class="' . $cls . '" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="1em" height="1em" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $inner . '</svg>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $inner is static markup from the table above.
	}
}

if ( ! function_exists( 'directoryweb_date' ) ) {
	/**
	 * Formats a date with standard calendar markup.
	 *
	 * @param string|int  $when  Timestamp or date string.
	 * @param string|null $fmt   Date format (null for site default).
	 * @param string      $class CSS class.
	 * @return string
	 */
	function directoryweb_date( $when, $fmt = null, $class = '' ) {
		$when = preg_match( '/^\d{8}$/', (string) $when ) ? substr( $when, 0, 4 ) . '-' . substr( $when, 4, 2 ) . '-' . substr( $when, 6, 2 ) : $when;
		$ts   = is_numeric( $when ) ? (int) $when : strtotime( (string) $when );
		if ( ! $ts ) {
			return '';
		}
		$fmt = null === $fmt ? (string) get_option( 'date_format', 'Y-m-d' ) : (string) $fmt;
		return '<span class="directoryweb-date' . ( '' !== $class && 'directoryweb-date' !== $class ? ' ' . esc_attr( $class ) : '' ) . '">' . directoryweb_icon( 'calendar' ) . '<time datetime="' . esc_attr( wp_date( 'Y-m-d', $ts ) ) . '">' . esc_html( wp_date( $fmt, $ts ) ) . '</time></span>';
	}
}

if ( ! function_exists( 'directoryweb_simple_table' ) ) {
	/**
	 * Fallback table renderer when Kits_Simple_Table is absent.
	 *
	 * @param string $plural Table identifier.
	 * @param array  $cols   Columns (key => label).
	 * @param array  $rows   Data rows (array of key => html).
	 * @param array  $opts   Options (empty, caption, etc.).
	 */
	function directoryweb_simple_table( $plural, array $cols, array $rows, array $opts = array() ) {
		echo '<table class="widefat striped ' . esc_attr( $plural ) . '">';
		if ( ! empty( $opts['caption'] ) ) {
			echo '<caption class="screen-reader-text">' . esc_html( $opts['caption'] ) . '</caption>';
		}
		echo '<thead><tr>';
		foreach ( $cols as $key => $label ) {
			echo '<th scope="col" class="manage-column column-' . esc_attr( $key ) . '">' . $label . '</th>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- callers pass HTML labels (as Kits_Simple_Table does)
		}
		echo '</tr></thead><tbody>';
		if ( empty( $rows ) ) {
			$msg = $opts['empty'] ?? __( 'No items found.', 'directoryweb' );
			echo '<tr><td colspan="' . esc_attr( (string) count( $cols ) ) . '">' . esc_html( $msg ) . '</td></tr>';
		} else {
			foreach ( $rows as $row ) {
				echo '<tr>';
				foreach ( $cols as $key => $label ) {
					$val = $row[ $key ] ?? '';
					echo '<td>' . $val . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- cells are HTML the caller already escaped
				}
				echo '</tr>';
			}
		}
		echo '</tbody></table>';
	}
}

if ( ! function_exists( 'directoryweb_use_component_style' ) ) {
	/**
	 * Fallback for component style registration.
	 *
	 * @param string $handle Style handle.
	 */
	function directoryweb_use_component_style( string $handle ): void {
	}
}

if ( ! function_exists( 'directoryweb_phone_settings' ) ) {
	/**
	 * How a site's phone numbers are read and saved. Neutral defaults: no calling code, 6 to 15 digits, no grouping. A site
	 * changes them with the filter directoryweb_phone_settings, for example for a country with a calling code:
	 *
	 *     add_filter( 'directoryweb_phone_settings', fn( $s ) => array_merge( $s, array( 'code' => '+44', 'pattern' => '/^[1-9]\d{9}$/', 'group' => 5 ) ) );
	 *
	 * @return array{code:string,pattern:string,group:int} code is "+NN" or ''; pattern matches the national digits; group is
	 *                                                      how many digits come before the space when saved (0: none).
	 */
	function directoryweb_phone_settings() {
		$s = array(
			'code'    => '',
			'pattern' => '/^\d{6,15}$/',
			'group'   => 0,
		);
		$f = apply_filters( 'directoryweb_phone_settings', $s );
		$f = is_array( $f ) ? array_merge( $s, $f ) : $s;
		$d = preg_replace( '/\D+/', '', (string) $f['code'] );
		return array(
			'code'    => '' === $d ? '' : '+' . $d,
			'pattern' => '' === (string) $f['pattern'] ? $s['pattern'] : (string) $f['pattern'],
			'group'   => max( 0, (int) $f['group'] ),
		);
	}
}

if ( ! function_exists( 'directoryweb_ff_phone10' ) ) {
	/**
	 * A number's national digits ('' when it is not a valid number for the site): the calling code or a leading 0 before it
	 * is dropped when the site has a calling code (directoryweb_phone_settings).
	 *
	 * @param mixed $v Value.
	 * @return string
	 */
	function directoryweb_ff_phone10( $v ) {
		$d    = preg_replace( '/\D+/', '', (string) $v );
		$s    = directoryweb_phone_settings();
		$re   = $s['pattern'];
		$code = ltrim( $s['code'], '+' );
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
}

if ( ! function_exists( 'directoryweb_ff_phone_store' ) ) {
	/**
	 * A number as the site saves it: "+NN 12345 67890" when the site has a calling code; anything else unchanged.
	 *
	 * @param mixed $v Value.
	 * @return string
	 */
	function directoryweb_ff_phone_store( $v ) {
		$d = directoryweb_ff_phone10( $v );
		$s = directoryweb_phone_settings();
		if ( '' === $d || '' === $s['code'] ) {
			return trim( (string) $v );
		}
		$g = $s['group'];
		return $s['code'] . ' ' . ( $g > 0 && strlen( $d ) > $g ? substr( $d, 0, $g ) . ' ' . substr( $d, $g ) : $d );
	}
}

if ( ! function_exists( 'directoryweb_ff_social_user' ) ) {
	/**
	 * Extracts a social platform username.
	 *
	 * @param string $field Field key.
	 * @param mixed  $v     Value.
	 * @return string
	 */
	function directoryweb_ff_social_user( $field, $v ) {
		$v = trim( (string) $v );
		if ( preg_match( '#^(?:https?://)?(?:[a-z]+\.)?[a-z.]+\.[a-z]+/#i', $v ) ) {
			$hosts = ( defined( 'DIRECTORYWEB_FF_SOCIAL_HOSTS' ) ? DIRECTORYWEB_FF_SOCIAL_HOSTS : array() );
			$h     = $hosts[ $field ] ?? null;
			if ( ! $h || ! preg_match( '#^(?:https?://)?(?:[a-z]+\.)?' . $h[0] . '/' . preg_quote( $h[1], '#' ) . '([A-Za-z0-9._-]{1,100})/?(?:[?\#].*)?$#i', $v, $m ) ) {
				return '';
			}
			$v = $m[1];
		}
		$v = ltrim( $v, '@' );
		return preg_match( '/^[A-Za-z0-9._-]{1,100}$/', $v ) ? $v : '';
	}
}

if ( ! function_exists( 'directoryweb_ff_form' ) ) {
	/**
	 * Renders a Fluent Forms form.
	 *
	 * @param string $key Form key.
	 * @param array  $ctx Context.
	 * @return string
	 */
	function directoryweb_ff_form( $key, $ctx = array() ) {
		if ( 'claim' === $key && function_exists( 'directoryweb_claim_native_form' ) && function_exists( 'directoryweb_claim_native_active' ) && directoryweb_claim_native_active() ) {
			$listing = $ctx['listing'] ?? 0; // no working Fluent Forms claim form: the built-in form
			return directoryweb_claim_native_form( is_object( $listing ) ? (int) $listing->ID : (int) $listing );
		}
		$id = 0;
		if ( ! $id ) {
			$forms = get_option( 'directoryweb_ff_forms', array() );
			$id    = absint( $forms[ $key ] ?? 0 );
		}
		if ( ! $id && 'claim' === $key && function_exists( 'directoryweb_claim_native_form' ) ) {
			$listing = $ctx['listing'] ?? 0;
			return directoryweb_claim_native_form( is_object( $listing ) ? (int) $listing->ID : (int) $listing ); // no Fluent Forms form: the built-in claim form
		}
		if ( ! $id ) {
			return current_user_can( 'manage_options' ) ? '<p class="notice notice-warning">' . esc_html__( 'Claim form not configured. Select a form in DirectoryWeb Settings.', 'directoryweb' ) . '</p>' : '';
		}
		return do_shortcode( '[fluentform id="' . $id . '"]' );
	}
}

if ( ! function_exists( 'directoryweb_private_dir' ) ) {
	/**
	 * Returns the private upload directory path.
	 *
	 * @return string
	 */
	function directoryweb_private_dir(): string {
		$upload = wp_upload_dir();
		$dir    = $upload['basedir'] . '/kits-private';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( function_exists( 'directoryweb_evidence_protect_dir' ) ) {
			directoryweb_evidence_protect_dir( $dir ); // never a folder the web server will list or serve
		}
		return $dir;
	}
}

if ( ! function_exists( 'directoryweb_preview_only_ids' ) ) {
	/**
	 * Preview IDs fallback.
	 *
	 * @return array
	 */
	function directoryweb_preview_only_ids(): array {
		return array();
	}
}

if ( ! function_exists( 'directoryweb_scf_active' ) ) {
	/**
	 * Checks if SCF or ACF is active.
	 *
	 * @return bool
	 */
	function directoryweb_scf_active(): bool {
		return function_exists( 'acf_add_local_field_group' );
	}
}

if ( ! function_exists( 'directoryweb_rest_can' ) ) {
	/**
	 * Permission callback for DirectoryWeb REST routes.
	 * The native WP check.
	 *
	 * @param string $cap Capability.
	 * @return callable
	 */
	function directoryweb_rest_can( string $cap ): callable {
		return function ( $request ) use ( $cap ) {
			if ( ! is_user_logged_in() ) {
				return new WP_Error( 'rest_not_logged_in', __( 'Sign in to use this.', 'directoryweb' ), array( 'status' => 401 ) );
			}
			$app = function_exists( 'rest_get_authenticated_app_password' ) && null !== rest_get_authenticated_app_password();
			if ( ! $app ) {
				$nonce = '';
				if ( $request instanceof WP_REST_Request ) {
					$nonce = (string) ( $request->get_header( 'X-WP-Nonce' ) ?? $request->get_param( '_wpnonce' ) ?? '' );
				} elseif ( is_object( $request ) && isset( $request->headers ) && is_array( $request->headers ) ) {
					$nonce = (string) ( $request->headers['X-WP-Nonce'] ?? '' );
				}
				if ( ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
					return new WP_Error( 'rest_cookie_invalid_nonce', __( 'The page has expired. Reload it and try again.', 'directoryweb' ), array( 'status' => 403 ) );
				}
			}
			if ( ! current_user_can( $cap ) ) {
				return new WP_Error( 'rest_forbidden', __( 'You are not allowed to do this.', 'directoryweb' ), array( 'status' => 403 ) );
			}
			return true;
		};
	}
}
