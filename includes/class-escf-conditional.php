<?php
defined( 'ABSPATH' ) || exit;

/**
 * Server-side twin of the conditional logic in assets/js/admin.js.
 *
 * A field's `conditional` is a list of OR groups, each holding AND rules
 * (field, operator, value). Both sides compare values as strings, so a
 * true/false field is checked with `== 1`, not `!empty`.
 */
final class ESCF_Conditional {

	public static function passes( array $field, array $values ) {
		if ( empty( $field['conditional'] ) ) {
			return true;
		}

		foreach ( $field['conditional'] as $and_group ) {
			$all = true;

			foreach ( $and_group as $rule ) {
				if ( ! self::rule_passes( $rule, $values ) ) {
					$all = false;
					break;
				}
			}

			if ( $all ) {
				return true;
			}
		}

		return false;
	}

	private static function rule_passes( array $rule, array $values ) {
		$actual   = self::stringify( isset( $values[ $rule['field'] ] ) ? $values[ $rule['field'] ] : '' );
		$expected = (string) $rule['value'];

		switch ( $rule['operator'] ) {
			case '!=':
				return ! self::equals( $actual, $expected );
			case 'empty':
				return self::is_empty( $actual );
			case '!empty':
				return ! self::is_empty( $actual );
			case 'contains':
				return self::contains( $actual, $expected );
			case '!contains':
				return ! self::contains( $actual, $expected );
			case '>':
				return self::compare( $actual, $expected, 1 );
			case '<':
				return self::compare( $actual, $expected, -1 );
			case 'matches':
				return self::matches( $actual, $expected );
			default:
				return self::equals( $actual, $expected );
		}
	}

	private static function contains( $actual, $expected ) {
		if ( is_array( $actual ) ) {
			return in_array( $expected, $actual, true );
		}

		return '' !== $expected && false !== strpos( $actual, $expected );
	}

	/**
	 * Greater than ($direction 1) or less than (-1), as numbers. A list (several ticked boxes) passes when
	 * any item does; anything that is not a number never passes.
	 */
	private static function compare( $actual, $expected, $direction ) {
		$expected = trim( $expected );

		if ( ! is_numeric( $expected ) ) {
			return false;
		}

		foreach ( (array) $actual as $item ) {
			$item = trim( $item );

			if ( is_numeric( $item ) && ( $direction > 0 ? (float) $item > (float) $expected : (float) $item < (float) $expected ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the value matches a regular expression, written the way a field's own pattern setting is.
	 * A pattern that cannot be read never matches.
	 */
	private static function matches( $actual, $expected ) {
		$regex = ESCF_Registry::regex( $expected );

		if ( '' === $expected || false === @preg_match( $regex, '' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			return false;
		}

		foreach ( (array) $actual as $item ) {
			if ( 1 === preg_match( $regex, $item ) ) {
				return true;
			}
		}

		return false;
	}

	private static function equals( $actual, $expected ) {
		return is_array( $actual ) ? in_array( $expected, $actual, true ) : $actual === $expected;
	}

	private static function is_empty( $actual ) {
		return '' === $actual || array() === $actual;
	}

	private static function stringify( $value ) {
		if ( is_array( $value ) ) {
			return array_map( 'strval', array_filter( $value, 'is_scalar' ) );
		}

		return is_scalar( $value ) ? (string) $value : '';
	}
}
