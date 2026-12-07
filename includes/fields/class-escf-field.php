<?php
defined( 'ABSPATH' ) || exit;

/**
 * Base class for field types.
 *
 * To add a type, extend this class, set `$type` and `$label`, implement
 * `render()`, and register an instance on the `escf/register_types` action.
 */
abstract class ESCF_Field {

	/** @var string Machine name used in field definitions. */
	public $type = '';

	/** @var string Human readable name. */
	public $label = '';

	/** @var string Group in the type picker: basic, content, choice, relational, advanced or layout. */
	public $category = 'basic';

	/** @var string Dashicons class shown beside the type in the group editor. */
	public $icon = 'dashicons-admin-generic';

	/** @var string One line shown in the "Browse fields" window. */
	public $description = '';

	/** @var bool False for display-only types (message, tab, accordion): nothing is posted or stored. */
	public $stores_value = true;

	/** @var bool True when `return_format` may be any PHP date format instead of one of formats(). */
	public $open_formats = false;

	/**
	 * Applies the field's return format to a value. Types with a `return_format`
	 * setting use this from format_value(); REST responses always get the stored value.
	 *
	 * @return string The chosen format, or the first one the type offers.
	 */
	protected function chosen_format( $field ) {
		$formats = array_keys( $this->formats() );

		if ( ! $formats ) {
			return '';
		}

		if ( $this->open_formats ) {
			return '' !== $field['return_format'] ? $field['return_format'] : $formats[0];
		}

		return in_array( $field['return_format'], $formats, true ) ? $field['return_format'] : $formats[0];
	}

	/**
	 * True while a REST response is built, so relational fields return plain IDs
	 * instead of WP_Post / WP_User / WP_Term objects.
	 *
	 * @var bool
	 */
	public static $for_rest = false;

	/**
	 * Optional settings the field group builder offers for this type.
	 *
	 * Label, name, instructions, required, width, class and conditional logic
	 * are always available. Possible keys: default, placeholder, minlength,
	 * maxlength, pattern, rows, min, max, step, choices, multiple, allow_null,
	 * layout, message, media_buttons.
	 *
	 * @return string[]
	 */
	public function settings() {
		return array( 'default' );
	}

	/**
	 * Return formats the group editor offers when `return_format` is a setting.
	 * The first one is the default.
	 *
	 * @return array<string,string> Value => label.
	 */
	public function formats() {
		return array();
	}

	/**
	 * A value that lives outside the field's own meta, for types that mirror something else
	 * (a taxonomy field can read the post's real terms). Null means "use the stored meta".
	 *
	 * @param string $kind  post|user|term.
	 * @param int    $id    Object ID.
	 * @param array  $field Field.
	 * @return mixed|null
	 */
	public function load_value( $kind, $id, $field ) {
		return null;
	}

	/**
	 * Runs after a value has been stored, for types that also write somewhere else.
	 *
	 * @param string $kind  post|user|term.
	 * @param int    $id    Object ID.
	 * @param mixed  $value Sanitised value that was stored.
	 * @param array  $field Field.
	 */
	public function after_save( $kind, $id, $value, $field ) {
	}

	/**
	 * Display formats the group editor offers (date fields), value => label. Empty when the type has none.
	 * An empty-string key means "the browser's own input".
	 *
	 * @return array<string,string>
	 */
	public function display_formats() {
		return array();
	}

	/**
	 * Prints the input markup.
	 *
	 * @param array  $field Normalised field definition.
	 * @param mixed  $value Current value.
	 * @param string $name  Value for the input's name attribute.
	 * @param string $id    Value for the input's id attribute.
	 */
	abstract public function render( $field, $value, $name, $id );

	/**
	 * Cleans a submitted value. `null` means the input was absent from the request.
	 */
	public function sanitize( $value, $field ) {
		return is_scalar( $value ) ? trim( sanitize_text_field( (string) $value ) ) : '';
	}

	/**
	 * What the browser can check before the form is sent: rules for this field with the message to show for
	 * each, worded exactly as validate() words them. The server stays the authority; this only saves a round trip.
	 *
	 * Keys (each value is the message, or array( limit, message )): minlength, maxlength, pattern, number, min, max,
	 * format (email, url, date, datetime, time, hex or hexa) with formatMessage, minCount, maxCount.
	 *
	 * @param array $field Normalised field.
	 * @return array
	 */
	public function client_rules( $field ) {
		return array();
	}

	/**
	 * Checks a sanitised, non-empty value.
	 *
	 * @return true|string True when valid, otherwise an error message.
	 */
	public function validate( $value, $field ) {
		return true;
	}

	public function is_empty( $value ) {
		return null === $value || '' === $value || array() === $value;
	}

	/**
	 * Converts a stored value into what `escf_get_field()` returns.
	 */
	public function format_value( $value, $field ) {
		return $value;
	}

	/**
	 * Returns escaped HTML for `escf_the_field()`.
	 */
	public function output( $value, $field ) {
		return is_scalar( $value ) ? esc_html( (string) $value ) : '';
	}

	public function input_id( $field ) {
		return 'escf-' . $field['name'];
	}

	/**
	 * Builds an escaped attribute string, skipping null, false and empty values.
	 *
	 * @param array $attrs Attribute name => value; `true` prints a bare attribute.
	 */
	protected function attributes( array $attrs ) {
		$out = '';

		foreach ( $attrs as $key => $value ) {
			if ( null === $value || false === $value || '' === $value ) {
				continue;
			}

			$out .= true === $value ? ' ' . esc_attr( $key ) : sprintf( ' %s="%s"', esc_attr( $key ), esc_attr( $value ) );
		}

		return $out;
	}

	protected function scalar( $value ) {
		return is_scalar( $value ) ? (string) $value : '';
	}
}
