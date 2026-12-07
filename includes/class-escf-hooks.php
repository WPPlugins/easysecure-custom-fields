<?php
defined( 'ABSPATH' ) || exit;

/**
 * The filters and actions themes and plugins can hook into.
 *
 * Value and field filters run three times, from general to specific, the way
 * ACF's do: `escf/format_value`, then `escf/format_value/type=image`, then
 * `escf/format_value/name=hero_image`.
 *
 * Filters
 *   escf/load_field          ( $field )                       Change or drop (return false) a field when its group is registered.
 *   escf/prepare_field       ( $field )                       Change or hide (return false) a field just before it is drawn in a form.
 *   escf/load_value          ( $value, $target, $field )      The stored value, before it is formatted.
 *   escf/format_value        ( $value, $target, $field )      What escf_get_field() returns.
 *   escf/update_value        ( $value, $target, $field )      A cleaned value, just before it is stored.
 *   escf/validate_value      ( $valid, $value, $field )       True, or a message (or false) to refuse a value on a form.
 *
 * Actions
 *   escf/save_post           ( $target )                      After a form saved fields. $target is a post ID, 'user_5', 'term_12' or 'option'.
 *
 * `$target` is what you pass to escf_get_field(): a post ID, 'user_5', 'term_12' or 'option'.
 */
final class ESCF_Hooks {

	/**
	 * Runs a value filter: the general hook, then its type and name variants.
	 * The field is always the last argument.
	 *
	 * @param string $hook  Filter name, such as escf/format_value.
	 * @param mixed  $value Value being filtered.
	 * @param array  $field Normalised field.
	 * @param mixed  ...$args Extra arguments that go between the value and the field.
	 * @return mixed
	 */
	public static function value( $hook, $value, array $field, ...$args ) {
		$value = apply_filters( $hook, $value, ...array_merge( $args, array( $field ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- $hook always starts with escf/.
		$value = apply_filters( $hook . '/type=' . $field['type'], $value, ...array_merge( $args, array( $field ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- $hook always starts with escf/.

		return apply_filters( $hook . '/name=' . $field['name'], $value, ...array_merge( $args, array( $field ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- $hook always starts with escf/.
	}

	/**
	 * Runs a field filter (escf/load_field, escf/prepare_field). Returning false drops the field.
	 *
	 * @return array|false
	 */
	public static function field( $hook, array $field ) {
		foreach ( array( $hook, $hook . '/type=' . $field['type'], $hook . '/name=' . $field['name'] ) as $name ) {
			$field = apply_filters( $name, $field ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- each name is $hook or a variant of it, and $hook always starts with escf/.

			if ( ! is_array( $field ) ) {
				return false;
			}
		}

		return $field;
	}

	/**
	 * Applies escf/update_value to a value about to be written for a target.
	 *
	 * @param mixed  $value Cleaned value.
	 * @param string $name  Field name.
	 * @param array  $ref   array( 'kind' => ..., 'id' => ... ).
	 * @return mixed
	 */
	public static function before_store( $value, $name, array $ref ) {
		$field = ESCF_API::find_field( $name, $ref );

		return $field ? self::value( 'escf/update_value', $value, $field, ESCF_API::target_of( $ref ) ) : $value;
	}
}
