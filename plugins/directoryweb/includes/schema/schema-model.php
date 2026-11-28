<?php
/**
 * The canonical listing schema (pure: no WordPress, so tests/schema-tests.php checks it).
 *
 * One list of fields defines what a listing contains; listing types choose which of those fields they use. Forms
 * (a native one or an external plugin's) map INTO this schema: no form has a schema of its own.
 *
 * A field: key (letters, digits, underscore), label, group (which preset group it is listed in; empty = Other), type, required, help, options (for select and multiselect),
 * min and max (text length, the value for a number, or how many items for a list or images), integer (a number without decimals), pattern (a regular expression the text must match).
 * A listing type: id, label, fields (field keys, in order), post_type ('' = the directory's own).
 *
 * @package directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const DIRECTORYWEB_FIELD_TYPES = array( 'text', 'textarea', 'number', 'url', 'email', 'phone', 'date', 'boolean', 'select', 'multiselect', 'media', 'list' );

/**
 * One field tidied, or null when it cannot be one (no key, or an unknown type).
 *
 * @param array $f Raw field.
 * @return array|null
 */
function directoryweb_field_clean( array $f ): ?array {
	$key  = strtolower( preg_replace( '/[^a-z0-9_]/i', '', (string) ( $f['key'] ?? '' ) ) );
	$type = (string) ( $f['type'] ?? 'text' );
	if ( '' === $key || ! in_array( $type, DIRECTORYWEB_FIELD_TYPES, true ) ) {
		return null;
	}
	$options = array();
	foreach ( (array) ( $f['options'] ?? array() ) as $o ) {
		$o = trim( (string) $o );
		if ( '' !== $o && ! in_array( $o, $options, true ) ) {
			$options[] = $o;
		}
	}
	if ( in_array( $type, array( 'select', 'multiselect' ), true ) && ! $options ) {
		return null; // a choice field needs choices
	}
	$pattern = (string) ( $f['pattern'] ?? '' );
	if ( '' !== $pattern && ( strlen( $pattern ) > 200 || false === @preg_match( '~' . str_replace( '~', '\~', $pattern ) . '~u', '' ) ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- testing whether the pattern compiles
		$pattern = '';
	}
	return array(
		'key'      => $key,
		'label'    => '' !== trim( (string) ( $f['label'] ?? '' ) ) ? trim( (string) $f['label'] ) : $key,
		'group'    => strtolower( preg_replace( '/[^a-z0-9_-]/i', '', (string) ( $f['group'] ?? '' ) ) ),
		'type'     => $type,
		'required' => ! empty( $f['required'] ),
		'help'     => trim( (string) ( $f['help'] ?? '' ) ),
		'options'  => $options,
		'min'      => isset( $f['min'] ) && is_numeric( $f['min'] ) ? 0 + $f['min'] : null,
		'max'      => isset( $f['max'] ) && is_numeric( $f['max'] ) ? 0 + $f['max'] : null,
		'pattern'  => $pattern,
		'integer'  => ! empty( $f['integer'] ) && 'number' === $type,
	);
}

/**
 * A list of fields tidied; a later one with the same key replaces an earlier one.
 *
 * @param array $fields Raw fields.
 * @return array<string, array> key => field.
 */
function directoryweb_fields_clean( array $fields ): array {
	$out = array();
	foreach ( $fields as $f ) {
		$c = is_array( $f ) ? directoryweb_field_clean( $f ) : null;
		if ( $c ) {
			$out[ $c['key'] ] = $c;
		}
	}
	return $out;
}

/**
 * One listing type tidied, or null when it has no id. Its fields are limited to those that exist.
 *
 * @param array $t         Raw type.
 * @param array $field_keys Keys of the fields that exist.
 * @return array|null
 */
function directoryweb_listing_type_clean( array $t, array $field_keys ): ?array {
	$id = strtolower( preg_replace( '/[^a-z0-9_-]/i', '', (string) ( $t['id'] ?? '' ) ) );
	if ( '' === $id ) {
		return null;
	}
	$fields = array();
	foreach ( (array) ( $t['fields'] ?? array() ) as $k ) {
		$k = strtolower( preg_replace( '/[^a-z0-9_]/i', '', (string) $k ) );
		if ( '' !== $k && in_array( $k, $field_keys, true ) && ! in_array( $k, $fields, true ) ) {
			$fields[] = $k;
		}
	}
	return array(
		'id'        => $id,
		'label'     => '' !== trim( (string) ( $t['label'] ?? '' ) ) ? trim( (string) $t['label'] ) : $id,
		'fields'    => $fields,
		'post_type' => strtolower( preg_replace( '/[^a-z0-9_-]/i', '', (string) ( $t['post_type'] ?? '' ) ) ),
	);
}

/**
 * Listing types tidied; a later one with the same id replaces an earlier one.
 *
 * @param array $types      Raw types.
 * @param array $field_keys Keys of the fields that exist.
 * @return array<string, array> id => type.
 */
function directoryweb_listing_types_clean( array $types, array $field_keys ): array {
	$out = array();
	foreach ( $types as $t ) {
		$c = is_array( $t ) ? directoryweb_listing_type_clean( $t, $field_keys ) : null;
		if ( $c ) {
			$out[ $c['id'] ] = $c;
		}
	}
	return $out;
}

/**
 * The fields a seed schema (the plugin's existing meta list: key => [ type, post types, description ]) becomes: one text
 * field per key, with the prefix taken off. Nothing is lost: the stored meta keep their names.
 *
 * @param array  $meta   directoryweb_meta_schema().
 * @param string $prefix The meta prefix to take off.
 * @return array<string, array> key => field.
 */
/** A field type, or text when it is not one of DIRECTORYWEB_FIELD_TYPES (a preset from a filter must never break the screen). */
function directoryweb_field_type_or_text( string $type ): string {
	return in_array( $type, DIRECTORYWEB_FIELD_TYPES, true ) ? $type : 'text';
}

function directoryweb_fields_from_meta_schema( array $meta, string $prefix ): array {
	$raw = array();
	foreach ( $meta as $name => $def ) {
		$key   = 0 === strpos( (string) $name, $prefix ) ? substr( (string) $name, strlen( $prefix ) ) : (string) $name;
		$attrs = (array) ( $def[4] ?? array() );
		$raw[] = array_merge(
			$attrs,
			array(
				'key'   => $key,
				'label' => (string) ( $def[2] ?? $key ),
				'group' => (string) ( $def[3] ?? '' ),
				'type'  => directoryweb_field_type_or_text( (string) ( $attrs['type'] ?? ( 'boolean' === ( $def[0] ?? '' ) ? 'boolean' : 'text' ) ) ),
			)
		);
	}
	return directoryweb_fields_clean( $raw );
}

/**
 * Checks values against the fields of a listing type. Unknown keys are dropped; an empty optional field is left out.
 *
 * @param array $values Raw values: key => value (a list for multiselect).
 * @param array $fields key => field, the type's fields only.
 * @return array{0:array,1:array} The cleaned values, and the problems (key => message).
 */
function directoryweb_schema_validate( array $values, array $fields ): array {
	$clean = array();
	$bad   = array();
	foreach ( $fields as $key => $f ) {
		$raw   = $values[ $key ] ?? null;
		$empty = null === $raw || '' === $raw || array() === $raw;
		if ( 'boolean' === $f['type'] ) {
			$clean[ $key ] = in_array( $raw, array( true, 1, '1', 'true', 'yes', 'on' ), true ) ? 1 : 0;
			continue;
		}
		if ( $empty ) {
			if ( $f['required'] ) {
				$bad[ $key ] = $f['label'] . ' is required.';
			}
			continue;
		}
		$err = '';
		$val = $raw;
		switch ( $f['type'] ) {
			case 'number':
				if ( ! is_numeric( $raw ) ) {
					$err = 'must be a number.';
				} else {
					$val = 0 + $raw;
					if ( ! empty( $f['integer'] ) && (float) (int) $val !== (float) $val ) {
						$err = 'must be a whole number.';
					} elseif ( null !== $f['min'] && $val < $f['min'] ) {
						$err = 'must be at least ' . $f['min'] . '.';
					} elseif ( null !== $f['max'] && $val > $f['max'] ) {
						$err = 'must be at most ' . $f['max'] . '.';
					}
				}
				break;
			case 'url':
				$val = trim( (string) $raw );
				if ( ! preg_match( '~^https?://[^\s/$.?#][^\s]*$~i', $val ) ) {
					$err = 'must be a web address starting with http:// or https://.';
				}
				break;
			case 'email':
				$val = trim( (string) $raw );
				if ( false === filter_var( $val, FILTER_VALIDATE_EMAIL ) ) {
					$err = 'must be an email address.';
				}
				break;
			case 'phone':
				$val = trim( (string) $raw );
				if ( ! preg_match( '/^\+?[0-9 ()\-]{6,20}$/', $val ) ) {
					$err = 'must be a phone number.';
				}
				break;
			case 'date':
				$val = trim( (string) $raw );
				$d   = DateTime::createFromFormat( 'Y-m-d', $val );
				if ( ! $d || $d->format( 'Y-m-d' ) !== $val ) {
					$err = 'must be a date as YYYY-MM-DD.';
				}
				break;
			case 'media': // image IDs, comma separated; at most max (6 by default)
				$parts = array_values( array_filter( array_map( 'trim', is_array( $raw ) ? array_map( 'strval', $raw ) : explode( ',', (string) $raw ) ), 'strlen' ) );
				$ids   = array();
				foreach ( $parts as $x ) {
					if ( ! ctype_digit( $x ) || (int) $x < 1 ) {
						$ids = array();
						break;
					}
					$ids[ (int) $x ] = (int) $x;
				}
				$cap = null !== $f['max'] ? (int) $f['max'] : 6;
				if ( ! $ids ) {
					$err = 'must be image IDs separated by commas.';
				} elseif ( count( $ids ) > $cap ) {
					$err = 'can have at most ' . $cap . ' images.';
				} else {
					$val = implode( ',', array_values( $ids ) );
				}
				break;
			case 'list': // items separated by commas, kept as one comma separated string
				$items = array_values( array_unique( array_filter( array_map( 'trim', is_array( $raw ) ? array_map( 'strval', $raw ) : explode( ',', (string) $raw ) ), 'strlen' ) ) );
				if ( null !== $f['max'] && count( $items ) > $f['max'] ) {
					$err = 'can have at most ' . $f['max'] . ' items.';
				} else {
					$val = implode( ', ', $items );
				}
				break;
			case 'select':
				$val = trim( (string) $raw );
				if ( ! in_array( $val, $f['options'], true ) ) {
					$err = 'must be one of the choices.';
				}
				break;
			case 'multiselect':
				$val = array_values( array_unique( array_map( 'strval', (array) $raw ) ) );
				if ( array_diff( $val, $f['options'] ) ) {
					$err = 'has a choice that is not allowed.';
				}
				break;
			default: // text, textarea
				$val = trim( (string) $raw );
				$len = function_exists( 'mb_strlen' ) ? mb_strlen( $val ) : strlen( $val );
				if ( null !== $f['min'] && $len < $f['min'] ) {
					$err = 'must be at least ' . $f['min'] . ' characters.';
				} elseif ( null !== $f['max'] && $len > $f['max'] ) {
					$err = 'must be at most ' . $f['max'] . ' characters.';
				}
		}
		if ( '' === $err && '' !== $f['pattern'] && ! preg_match( '~' . str_replace( '~', '\~', $f['pattern'] ) . '~u', is_array( $val ) ? implode( ' ', $val ) : (string) $val ) ) {
			$err = 'is not in the expected format.';
		}
		if ( '' !== $err ) {
			$bad[ $key ] = $f['label'] . ' ' . $err;
		} else {
			$clean[ $key ] = $val;
		}
	}
	return array( $clean, $bad );
}

/**
 * The fields sorted into their groups, for the presets list on Listing Types (pure).
 *
 * A field's group is its own `group`; one that is empty or not in the list goes to "other", which is shown last and only when
 * something is in it. A group with no fields is left out. Fields keep their order inside a group.
 *
 * @param array<string, array> $fields key => field (directoryweb_fields_clean()).
 * @param array<string, string> $groups Group id => label, in display order.
 * @return array<int, array{id:string,label:string,fields:array<int,array{key:string,label:string,type:string}>}>
 */
function directoryweb_fields_grouped( array $fields, array $groups ): array {
	$other = isset( $groups['other'] ) ? (string) $groups['other'] : 'Other';
	unset( $groups['other'] );
	$buckets = array();
	foreach ( $groups as $id => $label ) {
		$buckets[ (string) $id ] = array( 'id' => (string) $id, 'label' => (string) $label, 'fields' => array() );
	}
	$buckets['other'] = array( 'id' => 'other', 'label' => $other, 'fields' => array() );
	foreach ( $fields as $key => $f ) {
		$g = (string) ( $f['group'] ?? '' );
		$g = isset( $buckets[ $g ] ) ? $g : 'other';
		$buckets[ $g ]['fields'][] = array( 'key' => (string) $key, 'label' => (string) ( $f['label'] ?? $key ), 'type' => directoryweb_field_type_or_text( (string) ( $f['type'] ?? 'text' ) ) );
	}
	return array_values( array_filter( $buckets, static fn( $b ) => (bool) $b['fields'] ) );
}

/**
 * The presets library: ready-made fields (key, label, group, type, limits) a site adds to its schema. A preset is a field
 * definition tidied like any other; one with a type this plugin does not know becomes text, one with no key is dropped.
 *
 * @param array $raw Raw presets (list of field definitions).
 * @return array<string, array> key => field.
 */
function directoryweb_presets_clean( array $raw ): array {
	$fixed = array();
	foreach ( $raw as $f ) {
		if ( is_array( $f ) ) {
			$f['type'] = directoryweb_field_type_or_text( (string) ( $f['type'] ?? 'text' ) );
			if ( in_array( $f['type'], array( 'select', 'multiselect' ), true ) && empty( $f['options'] ) ) {
				$f['type'] = 'text'; // a choice preset with no choices is a plain text field
			}
			$fixed[] = $f;
		}
	}
	return directoryweb_fields_clean( $fixed );
}

/**
 * Adds presets to a schema: each chosen preset becomes a real field with its own type and limits, once (a key already in the
 * schema is left exactly as it is, so adding twice, or adding over an edited field, changes nothing).
 *
 * @param array<string, array> $fields  The schema now (key => field).
 * @param array<string, array> $presets The library (directoryweb_presets_clean()).
 * @param string[]             $keys    The preset keys to add.
 * @return array<string, array>
 */
function directoryweb_presets_add( array $fields, array $presets, array $keys ): array {
	foreach ( $keys as $k ) {
		$k = (string) $k;
		if ( isset( $presets[ $k ] ) && ! isset( $fields[ $k ] ) ) {
			$fields[ $k ] = $presets[ $k ];
		}
	}
	return $fields;
}
