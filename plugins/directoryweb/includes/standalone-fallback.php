<?php
/**
 * Standalone compatibility layer for DirectoryWeb when Kits Core is inactive.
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
			'l_instagram' => array( 'aw_instagram', 'https://www.instagram.com/%s/' ),
			'l_facebook'  => array( 'aw_facebook', 'https://www.facebook.com/%s' ),
			'l_x'         => array( 'aw_x', 'https://x.com/%s' ),
			'l_youtube'   => array( 'aw_youtube', 'https://www.youtube.com/@%s' ),
			'l_linkedin'  => array( 'aw_linkedin', 'https://www.linkedin.com/company/%s' ),
		)
	);
}

if ( ! defined( 'DIRECTORYWEB_FF_DATES' ) ) {
	define( 'DIRECTORYWEB_FF_DATES', defined( 'KITS_FF_DATES' ) ? KITS_FF_DATES : array( 'l_reg_date' ) );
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
	/** Form field => [ listing meta key, profile link pattern ] for the social links: Kits Core's table when it is loaded, else DirectoryWeb's own. */
	function directoryweb_ff_social_map(): array {
		return defined( 'KITS_FF_SOCIAL' ) ? KITS_FF_SOCIAL : DIRECTORYWEB_FF_SOCIAL;
	}
}

if ( ! function_exists( 'directoryweb_ff_ticked' ) ) {
	/** Whether a checkbox field was ticked in a Fluent Forms submission (any value but empty or "0"). */
	function directoryweb_ff_ticked( $data, $name ): bool {
		if ( function_exists( 'kits_ff_ticked' ) ) {
			return kits_ff_ticked( $data, $name );
		}
		return (bool) array_filter( (array) ( $data[ $name ] ?? array() ), fn( $v ) => '' !== (string) $v && '0' !== (string) $v );
	}
}

if ( ! function_exists( 'directoryweb_ff_dates' ) ) {
	/** The claim form fields that hold a date (shown as "j M Y", stored as Y-m-d); a site adds its own with the `directoryweb_ff_dates` filter. */
	function directoryweb_ff_dates(): array {
		$dates = apply_filters( 'directoryweb_ff_dates', defined( 'KITS_FF_DATES' ) ? KITS_FF_DATES : array( 'l_reg_date' ) );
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
		if ( function_exists( 'kits_count' ) ) {
			return kits_count( $n );
		}
		return '<span class="kit-count">' . esc_html( number_format_i18n( (int) $n ) ) . '</span>';
	}
}

if ( ! function_exists( 'directoryweb_icon' ) ) {
	/**
	 * Renders an icon span.
	 *
	 * @param string $name  Icon name.
	 * @param string $class Additional CSS classes.
	 * @return string
	 */
	function directoryweb_icon( $name, $class = '' ) {
		if ( function_exists( 'kits_icon' ) ) {
			return kits_icon( $name, $class );
		}
		return '<span class="kit-ico kit-ico--' . esc_attr( $name ) . ( '' !== $class ? ' ' . esc_attr( $class ) : '' ) . '" aria-hidden="true"></span>';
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
		if ( function_exists( 'kits_date' ) ) {
			return kits_date( $when, $fmt, $class );
		}
		$when = preg_match( '/^\d{8}$/', (string) $when ) ? substr( $when, 0, 4 ) . '-' . substr( $when, 4, 2 ) . '-' . substr( $when, 6, 2 ) : $when;
		$ts   = is_numeric( $when ) ? (int) $when : strtotime( (string) $when );
		if ( ! $ts ) {
			return '';
		}
		$fmt = null === $fmt ? (string) get_option( 'date_format', 'Y-m-d' ) : (string) $fmt;
		return '<span class="kit-date' . ( '' !== $class ? ' ' . esc_attr( $class ) : '' ) . '">' . directoryweb_icon( 'calendar' ) . '<time datetime="' . esc_attr( wp_date( 'Y-m-d', $ts ) ) . '">' . esc_html( wp_date( $fmt, $ts ) ) . '</time></span>';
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
		if ( function_exists( 'kits_simple_table' ) ) {
			kits_simple_table( $plural, $cols, $rows, $opts );
			return;
		}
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
		if ( function_exists( 'kits_use_component_style' ) ) {
			kits_use_component_style( $handle );
		}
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
		if ( function_exists( 'kits_phone_settings' ) ) { // Kits Core's rule when it is active, so a site states it once.
			$k = kits_phone_settings( 'fluentforms' );
			$s = array(
				'code'    => (string) ( $k['code'] ?? '' ),
				'pattern' => (string) ( $k['pattern'] ?? $s['pattern'] ),
				'group'   => (int) ( $k['group'] ?? 0 ),
			);
		}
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
		if ( function_exists( 'kits_ff_phone10' ) ) {
			return kits_ff_phone10( $v );
		}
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
		if ( function_exists( 'kits_ff_phone_store' ) ) {
			return kits_ff_phone_store( $v );
		}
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
		if ( function_exists( 'kits_ff_social_user' ) ) {
			return kits_ff_social_user( $field, $v );
		}
		$v = trim( (string) $v );
		if ( preg_match( '#^(?:https?://)?(?:[a-z]+\.)?[a-z.]+\.[a-z]+/#i', $v ) ) {
			$hosts = defined( 'KITS_FF_SOCIAL_HOSTS' ) ? KITS_FF_SOCIAL_HOSTS : ( defined( 'DIRECTORYWEB_FF_SOCIAL_HOSTS' ) ? DIRECTORYWEB_FF_SOCIAL_HOSTS : array() );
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
			$listing = $ctx['listing'] ?? 0; // no working Fluent Forms claim form, with or without Kits Core: the built-in form
			return directoryweb_claim_native_form( is_object( $listing ) ? (int) $listing->ID : (int) $listing );
		}
		if ( function_exists( 'kits_ff_form' ) ) {
			return kits_ff_form( $key, $ctx );
		}
		$id = function_exists( 'kits_ff_id' ) ? (int) kits_ff_id( $key ) : 0;
		if ( ! $id ) {
			$forms = get_option( 'aw_ff_forms', array() );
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
		if ( function_exists( 'kits_private_dir' ) ) {
			return kits_private_dir();
		}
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
		if ( function_exists( 'kits_preview_only_ids' ) ) {
			return kits_preview_only_ids();
		}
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
		if ( function_exists( 'kits_scf_active' ) ) {
			return (bool) kits_scf_active();
		}
		return function_exists( 'acf_add_local_field_group' );
	}
}

if ( ! function_exists( 'directoryweb_rest_can' ) ) {
	/**
	 * Permission callback for DirectoryWeb REST routes.
	 * Delegates to Kits Core when present, or native WP check.
	 *
	 * @param string $cap Capability.
	 * @return callable
	 */
	function directoryweb_rest_can( string $cap ): callable {
		if ( function_exists( 'kits_shell_rest_can' ) ) {
			return kits_shell_rest_can( $cap );
		}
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
