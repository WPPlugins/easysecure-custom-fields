<?php
defined( 'ABSPATH' ) || exit;

/**
 * Looping over the rows of a repeater, flexible content, group or clone field in a template:
 *
 *     while ( escf_have_rows( 'team' ) ) {
 *         escf_the_row();
 *         echo escf_get_sub_field( 'name' );
 *     }
 *
 * Loops nest: inside a row, escf_have_rows( 'skills' ) loops over that row's own sub field.
 * Call escf_reset_rows() if you leave a loop early with break.
 */
final class ESCF_Loop {

	/**
	 * One entry per open loop: selector, ref, field, rows and the index of the current row.
	 *
	 * @var array[]
	 */
	private static $stack = array();

	/**
	 * Starts a loop, or asks whether the open one has another row.
	 *
	 * @param string $selector Field name.
	 * @param mixed  $target   Same as escf_get_field(); omit inside a nested loop.
	 */
	public static function have_rows( $selector, $target = false ) {
		$selector = ESCF_Registry::clean_key( $selector );
		$depth    = count( self::$stack );

		if ( $depth ) {
			$top = self::$stack[ $depth - 1 ];

			// The same loop asked again: is there another row?
			if ( $top['selector'] === $selector && ( false === $target || ESCF_API::resolve( $target ) === $top['ref'] ) ) {
				if ( $top['i'] + 1 < count( $top['rows'] ) ) {
					return true;
				}

				array_pop( self::$stack );

				return false;
			}

			// A sub field of the current row starts a nested loop.
			if ( false === $target && $top['i'] >= 0 ) {
				$sub = self::sub_field_def( $top, $selector );

				if ( $sub ) {
					$row = self::current_row( $top );

					return self::open( $sub, array_key_exists( $selector, $row ) ? $row[ $selector ] : $sub['default'], $selector, $top['ref'] );
				}
			}
		}

		$ref = ESCF_API::resolve( $target );

		if ( ! $ref ) {
			return false;
		}

		$field = ESCF_API::find_field( $selector, $ref );

		if ( ! $field ) {
			return false;
		}

		return self::open( $field, ESCF_API::get_raw( $selector, $ref, $field ), $selector, $ref );
	}

	private static function open( array $field, $raw, $selector, array $ref ) {
		if ( ! in_array( $field['type'], array( 'repeater', 'flexible_content', 'group', 'clone' ), true ) ) {
			return false;
		}

		if ( in_array( $field['type'], array( 'group', 'clone' ), true ) ) {
			$rows = array( is_array( $raw ) ? $raw : array() ); // One row, always.
		} else {
			$rows = is_array( $raw ) ? array_values( array_filter( $raw, 'is_array' ) ) : array();
		}

		if ( ! $rows ) {
			return false;
		}

		self::$stack[] = array(
			'selector' => $selector,
			'ref'      => $ref,
			'field'    => $field,
			'rows'     => $rows,
			'i'        => -1,
		);

		return true;
	}

	/**
	 * Moves to the next row and returns its values, formatted.
	 *
	 * @return array|false
	 */
	public static function the_row() {
		$depth = count( self::$stack );

		if ( ! $depth ) {
			return false;
		}

		$top = &self::$stack[ $depth - 1 ];

		if ( $top['i'] + 1 >= count( $top['rows'] ) ) {
			return false;
		}

		$top['i']++;

		$out = array();

		foreach ( self::sub_fields( $top ) as $sub ) {
			if ( ESCF_Registry::stores_value( $sub ) ) {
				$out[ $sub['name'] ] = self::value_of( $top, $sub, true );
			}
		}

		if ( 'flexible_content' === $top['field']['type'] ) {
			$out['_layout'] = self::row_layout();
		}

		return $out;
	}

	/**
	 * The formatted (or raw) value of a sub field in the current row.
	 *
	 * @param string $name   Sub field name.
	 * @param bool   $format False for the stored value.
	 * @return mixed|null Null when there is no loop or no such sub field.
	 */
	public static function sub_field( $name, $format = true ) {
		$top = self::top();

		if ( ! $top || $top['i'] < 0 ) {
			return null;
		}

		$sub = self::sub_field_def( $top, ESCF_Registry::clean_key( $name ) );

		if ( ! $sub ) {
			return null;
		}

		return self::value_of( $top, $sub, $format );
	}

	/**
	 * Prints a sub field of the current row as escaped HTML.
	 */
	public static function the_sub_field( $name ) {
		$top = self::top();

		if ( ! $top || $top['i'] < 0 ) {
			return;
		}

		$sub  = self::sub_field_def( $top, ESCF_Registry::clean_key( $name ) );
		$type = $sub ? ESCF_Registry::get_type( $sub['type'] ) : null;

		if ( $type ) {
			echo wp_kses( ESCF_Html::without_code( $type->output( self::value_of( $top, $sub, false ), $sub ) ), ESCF_Html::allowed( 'field' ) );
		}
	}

	/**
	 * A sub field's definition with the current row's value added as 'value'.
	 *
	 * @return array|false
	 */
	public static function sub_field_object( $name, $format = true ) {
		$top = self::top();

		if ( ! $top || $top['i'] < 0 ) {
			return false;
		}

		$sub = self::sub_field_def( $top, ESCF_Registry::clean_key( $name ) );

		if ( ! $sub ) {
			return false;
		}

		$sub['value']  = self::value_of( $top, $sub, $format );
		$sub['target'] = ESCF_API::target_of( $top['ref'] );

		return $sub;
	}

	/** 1-based number of the current row, or 0 outside a loop. */
	public static function row_index() {
		$top = self::top();

		return $top ? $top['i'] + 1 : 0;
	}

	/** The layout key of the current flexible content row, or false. */
	public static function row_layout() {
		$top = self::top();

		if ( ! $top || $top['i'] < 0 || 'flexible_content' !== $top['field']['type'] ) {
			return false;
		}

		$row = self::current_row( $top );

		return isset( $row['_layout'] ) ? (string) $row['_layout'] : false;
	}

	public static function reset() {
		self::$stack = array();
	}

	/* Helpers ---------------------------------------------------------- */

	private static function top() {
		$depth = count( self::$stack );

		return $depth ? self::$stack[ $depth - 1 ] : null;
	}

	private static function current_row( array $loop ) {
		return isset( $loop['rows'][ $loop['i'] ] ) ? $loop['rows'][ $loop['i'] ] : array();
	}

	/**
	 * The sub fields that apply to the loop's current row.
	 */
	private static function sub_fields( array $loop ) {
		$field = $loop['field'];

		switch ( $field['type'] ) {
			case 'flexible_content':
				$row = self::current_row( $loop );

				foreach ( $field['layouts'] as $layout ) {
					if ( isset( $row['_layout'] ) && $layout['key'] === $row['_layout'] ) {
						return $layout['sub_fields'];
					}
				}

				return array();

			case 'clone':
				$fields = ESCF_Registry::get_type( 'clone' )->fields_of( $field );

				return is_array( $fields ) ? $fields : array();

			default:
				return $field['sub_fields'];
		}
	}

	private static function sub_field_def( array $loop, $name ) {
		foreach ( self::sub_fields( $loop ) as $sub ) {
			if ( $sub['name'] === $name ) {
				return $sub;
			}
		}

		return null;
	}

	/**
	 * A sub field's value in the current row: the stored one, or the field's default.
	 */
	private static function value_of( array $loop, array $sub, $format ) {
		$row = self::current_row( $loop );
		$raw = array_key_exists( $sub['name'], $row ) ? $row[ $sub['name'] ] : $sub['default'];

		return $format ? ESCF_API::format( $raw, $sub, $loop['ref'] ) : $raw;
	}
}
