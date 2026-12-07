<?php
defined( 'ABSPATH' ) || exit;

/**
 * Reading and writing field values. The escf_* functions in functions.php wrap this.
 *
 * A target is a post, a user, a term or the options page values. Metadata
 * targets are addressed as `$ref = array( 'kind' => 'post|user|term|comment|option', 'id' => int )`.
 */
final class ESCF_API {

	const MISSING = '__escf_missing__';

	/**
	 * @param mixed $target Post ID, WP_Post, WP_User, WP_Term, WP_Comment, 'user_5', 'term_12', 'comment_3', 'option',
	 *                      or false for the current post.
	 * @return array{kind: string, id: int}|null
	 */
	public static function resolve( $target = false ) {
		if ( 'option' === $target || 'options' === $target ) {
			return array(
				'kind' => 'option',
				'id'   => 0,
			);
		}

		if ( $target instanceof WP_User ) {
			return $target->ID > 0 ? array( 'kind' => 'user', 'id' => (int) $target->ID ) : null;
		}

		if ( $target instanceof WP_Term ) {
			return array( 'kind' => 'term', 'id' => (int) $target->term_id );
		}

		if ( $target instanceof WP_Comment ) {
			return array( 'kind' => 'comment', 'id' => (int) $target->comment_ID );
		}

		if ( is_string( $target ) && 1 === preg_match( '/^(user|term|comment)_(\d+)$/', $target, $match ) ) {
			return (int) $match[2] > 0 ? array( 'kind' => $match[1], 'id' => (int) $match[2] ) : null;
		}

		if ( $target instanceof WP_Post ) {
			$target = $target->ID;
		}

		if ( false === $target || null === $target ) {
			$target = get_the_ID();
		}

		$target = (int) $target;

		return $target > 0 ? array( 'kind' => 'post', 'id' => $target ) : null;
	}

	/**
	 * Finds a field definition by name. Groups that apply to the target are
	 * checked first; the first match across all groups is the fallback.
	 */
	public static function find_field( $name, array $ref ) {
		$groups = ESCF_Registry::get_groups();

		foreach ( array( self::groups_for( $ref ), $groups ) as $candidates ) {
			foreach ( $candidates as $group ) {
				foreach ( $group['fields'] as $field ) {
					if ( $field['name'] === $name ) {
						return $field;
					}
				}
			}
		}

		return null;
	}

	/**
	 * The field groups that apply to a target.
	 *
	 * Options values match any group with an options page rule. Users match
	 * on any user form, since there is no screen involved.
	 */
	public static function groups_for( array $ref ) {
		$groups = ESCF_Registry::get_groups();

		if ( 'option' === $ref['kind'] ) {
			return array_filter(
				$groups,
				function ( $group ) {
					return ESCF_Location::has_param( $group['location'], 'options_page' );
				}
			);
		}

		switch ( $ref['kind'] ) {
			case 'user':
				$context = ESCF_Location::for_user_any( $ref['id'] );
				break;

			case 'comment':
				$comment = get_comment( $ref['id'] );
				$context = $comment ? ESCF_Location::for_comment( $comment ) : null;
				break;

			case 'term':
				$term    = get_term( $ref['id'] );
				$context = $term instanceof WP_Term ? ESCF_Location::for_term( $term->taxonomy ) : null;
				break;

			default:
				$post    = get_post( $ref['id'] );
				$context = $post ? ESCF_Location::for_post( $post ) : null;
		}

		if ( ! $context ) {
			return array();
		}

		return array_filter(
			$groups,
			function ( $group ) use ( $context ) {
				return ESCF_Location::matches( $group['location'], $context );
			}
		);
	}

	/**
	 * The stored value of a field, passed through escf/load_value. Not formatted.
	 */
	public static function get_raw( $name, array $ref, $field = null ) {
		$value = self::read( $name, $ref, $field );

		return $field ? ESCF_Hooks::value( 'escf/load_value', $value, $field, self::target_of( $ref ) ) : $value;
	}

	private static function read( $name, array $ref, $field ) {
		$default = $field ? $field['default'] : null;

		if ( 'option' === $ref['kind'] ) {
			$value = get_option( ESCF_Options::OPTION_PREFIX . $name, self::MISSING );

			return self::MISSING === $value ? $default : $value;
		}

		$type = $field ? ESCF_Registry::get_type( $field['type'] ) : null;

		if ( $type ) {
			$loaded = $type->load_value( $ref['kind'], $ref['id'], $field );

			if ( null !== $loaded ) {
				return $loaded;
			}
		}

		return metadata_exists( $ref['kind'], $ref['id'], $name ) ? get_metadata( $ref['kind'], $ref['id'], $name, true ) : $default;
	}

	/**
	 * A target in the form escf_get_field() takes: a post ID, 'user_5', 'term_12' or 'option'.
	 *
	 * @param array $ref array( 'kind' => ..., 'id' => ... ).
	 * @return int|string
	 */
	public static function target_of( array $ref ) {
		switch ( $ref['kind'] ) {
			case 'option':
				return 'option';
			case 'user':
			case 'term':
			case 'comment':
				return $ref['kind'] . '_' . $ref['id'];
			default:
				return (int) $ref['id'];
		}
	}

	/**
	 * A stored value as templates receive it: the type's own formatting, then escf/format_value.
	 */
	public static function format( $value, array $field, array $ref ) {
		$type = ESCF_Registry::get_type( $field['type'] );

		if ( $type ) {
			$value = $type->format_value( $value, $field );
		}

		return ESCF_Hooks::value( 'escf/format_value', $value, $field, self::target_of( $ref ) );
	}

	/**
	 * Writes an already sanitised value. Metadata strips slashes, so they are added back first.
	 */
	public static function store( $name, $value, array $ref ) {
		$value = ESCF_Hooks::before_store( $value, $name, $ref );

		if ( 'option' === $ref['kind'] ) {
			return update_option( ESCF_Options::OPTION_PREFIX . $name, $value, false );
		}

		$stored = (bool) update_metadata( $ref['kind'], $ref['id'], $name, wp_slash( $value ) );
		$field  = self::find_field( $name, $ref );
		$type   = $field ? ESCF_Registry::get_type( $field['type'] ) : null;

		if ( $type ) {
			$type->after_save( $ref['kind'], $ref['id'], $value, $field );
		}

		return $stored;
	}

	/**
	 * @param string $name   Field name.
	 * @param mixed  $target Post ID, WP_Post, WP_User, WP_Term, 'user_5', 'term_12', 'option' or false for the current post.
	 * @param bool   $format False to get the value as stored, with no return format applied.
	 */
	public static function get( $name, $target = false, $format = true ) {
		$ref = self::resolve( $target );

		if ( ! $ref ) {
			return null;
		}

		$name  = ESCF_Registry::clean_key( $name );
		$field = self::find_field( $name, $ref );
		$value = self::get_raw( $name, $ref, $field );

		return $field && $format ? self::format( $value, $field, $ref ) : $value;
	}

	/**
	 * A field's definition with its value added as 'value' (and the target as 'target').
	 *
	 * @return array|false False when the field is not defined.
	 */
	public static function object( $name, $target = false, $format = true ) {
		$ref = self::resolve( $target );

		if ( ! $ref ) {
			return false;
		}

		$name  = ESCF_Registry::clean_key( $name );
		$field = self::find_field( $name, $ref );

		if ( ! $field ) {
			return false;
		}

		$value = self::get_raw( $name, $ref, $field );

		$field['value']  = $format ? self::format( $value, $field, $ref ) : $value;
		$field['target'] = self::target_of( $ref );

		return $field;
	}

	/**
	 * Every field that applies to a target, by name, each as escf_get_field_object() returns it.
	 *
	 * @return array[]
	 */
	public static function objects( $target = false, $format = true ) {
		$ref = self::resolve( $target );
		$out = array();

		if ( ! $ref ) {
			return $out;
		}

		foreach ( self::groups_for( $ref ) as $group ) {
			foreach ( $group['fields'] as $field ) {
				if ( ESCF_Registry::stores_value( $field ) ) {
					$out[ $field['name'] ] = self::object( $field['name'], $target, $format );
				}
			}
		}

		return $out;
	}

	/**
	 * Removes a field's stored value.
	 */
	public static function delete( $name, $target = false ) {
		$ref = self::resolve( $target );

		if ( ! $ref ) {
			return false;
		}

		$name = ESCF_Registry::clean_key( $name );

		if ( 'option' === $ref['kind'] ) {
			return delete_option( ESCF_Options::OPTION_PREFIX . $name );
		}

		return (bool) delete_metadata( $ref['kind'], $ref['id'], $name );
	}

	/* Rows of a repeater or flexible content field ------------------------------------------------------ */

	/**
	 * Applies a change to a field's rows and stores the cleaned result.
	 *
	 * @param callable $change function ( array $rows, array $field ): array|false
	 */
	private static function change_rows( $selector, $target, callable $change ) {
		$ref = self::resolve( $target );

		if ( ! $ref ) {
			return false;
		}

		$name  = ESCF_Registry::clean_key( $selector );
		$field = self::find_field( $name, $ref );

		if ( ! $field || ! in_array( $field['type'], array( 'repeater', 'flexible_content' ), true ) ) {
			return false;
		}

		$rows = self::get_raw( $name, $ref, $field );
		$rows = $change( is_array( $rows ) ? array_values( $rows ) : array(), $field );

		return false === $rows ? false : self::update( $name, $rows, $target );
	}

	/**
	 * Adds a row at the end. A flexible content row needs a '_layout' key.
	 *
	 * @return int|false The new row's 1-based number, or false.
	 */
	public static function add_row( $selector, array $row, $target = false ) {
		$count = 0;

		$done = self::change_rows(
			$selector,
			$target,
			function ( $rows ) use ( $row, &$count ) {
				$rows[] = $row;
				$count  = count( $rows );

				return $rows;
			}
		);

		if ( ! $done ) {
			return false;
		}

		// A row the field type refused (for example a flexible row with an unknown layout) is dropped when cleaned.
		$stored = self::get_raw( ESCF_Registry::clean_key( $selector ), self::resolve( $target ) );

		return is_array( $stored ) && count( $stored ) === $count ? $count : false;
	}

	/**
	 * Changes the values you give in a row (1-based), keeping the others.
	 */
	public static function update_row( $selector, $index, array $row, $target = false ) {
		return self::change_rows(
			$selector,
			$target,
			function ( $rows ) use ( $index, $row ) {
				$i = (int) $index - 1;

				if ( ! isset( $rows[ $i ] ) || ! is_array( $rows[ $i ] ) ) {
					return false;
				}

				$rows[ $i ] = array_merge( $rows[ $i ], $row );

				return $rows;
			}
		);
	}

	/**
	 * Removes a row (1-based).
	 */
	public static function delete_row( $selector, $index, $target = false ) {
		return self::change_rows(
			$selector,
			$target,
			function ( $rows ) use ( $index ) {
				$i = (int) $index - 1;

				if ( ! isset( $rows[ $i ] ) ) {
					return false;
				}

				array_splice( $rows, $i, 1 );

				return $rows;
			}
		);
	}

	/**
	 * Prints a field as escaped HTML.
	 */
	public static function the( $name, $target = false ) {
		$ref = self::resolve( $target );

		if ( ! $ref ) {
			return;
		}

		$name  = ESCF_Registry::clean_key( $name );
		$field = self::find_field( $name, $ref );
		$value = self::get_raw( $name, $ref, $field );
		$type  = $field ? ESCF_Registry::get_type( $field['type'] ) : null;

		$html = $type ? $type->output( $value, $field ) : ( is_scalar( $value ) ? esc_html( (string) $value ) : '' );

		echo wp_kses( ESCF_Html::without_code( $html ), ESCF_Html::allowed( 'field' ) );
	}

	/**
	 * @return array Formatted values by field name, for every group that applies.
	 */
	public static function get_all( $target = false ) {
		$ref = self::resolve( $target );
		$out = array();

		if ( ! $ref ) {
			return $out;
		}

		foreach ( self::groups_for( $ref ) as $group ) {
			foreach ( $group['fields'] as $field ) {
				if ( ! ESCF_Registry::stores_value( $field ) ) {
					continue;
				}

				$out[ $field['name'] ] = self::format( self::get_raw( $field['name'], $ref, $field ), $field, $ref );
			}
		}

		return $out;
	}

	/**
	 * Sanitises a value for its field type and stores it. Validation rules such
	 * as "required" are only enforced on the admin forms, not here.
	 */
	public static function update( $name, $value, $target = false ) {
		$ref = self::resolve( $target );

		if ( ! $ref ) {
			return false;
		}

		$name  = ESCF_Registry::clean_key( $name );
		$field = self::find_field( $name, $ref );

		if ( ! $field ) {
			return false;
		}

		return self::store( $name, ESCF_Registry::get_type( $field['type'] )->sanitize( $value, $field ), $ref );
	}
}
