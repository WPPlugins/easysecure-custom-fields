<?php
defined( 'ABSPATH' ) || exit;

/**
 * Renders a set of fields and turns submitted data into clean values plus
 * validation errors. Shared by post meta boxes and options pages.
 */
final class ESCF_Form {

	const INPUT_KEY = 'escf';

	/**
	 * Appended to every element id. Several block forms can be on one page, so
	 * each gets its own salt to keep ids (and label targets) unique.
	 *
	 * @var string
	 */
	public static $id_salt = '';

	/**
	 * @param array $fields Normalised fields.
	 * @param array $values Stored values by field name; missing names fall back to the default.
	 * @param array $errors Error messages by field name.
	 * @param string $prefix Input name prefix. Fields inside a repeater row or a clone use that row's name.
	 * @param array  $layout Optional label_placement (top|left) and instruction_placement (label|field), as set on a field group.
	 */
	public static function render_fields( array $fields, array $values = array(), array $errors = array(), $prefix = self::INPUT_KEY, array $layout = array() ) {
		$left        = isset( $layout['label_placement'] ) && 'left' === $layout['label_placement'];
		$below_field = isset( $layout['instruction_placement'] ) && 'field' === $layout['instruction_placement'];

		echo '<div class="escf-fields' . ( $left ? ' escf-fields--labels-left' : '' ) . ( $below_field ? ' escf-fields--instructions-below' : '' ) . '">';

		// A tab or accordion field owns the fields after it, up to the next tab (or accordion).
		$tab       = '';
		$accordion = '';
		$tabs_done = false;

		foreach ( array_values( $fields ) as $position => $field ) {
			$type = ESCF_Registry::get_type( $field['type'] );

			if ( ! $type ) {
				continue;
			}

			// A filter can change the field just before it is drawn, or return false to leave it out.
			$field = ESCF_Hooks::field( 'escf/prepare_field', $field );

			if ( ! $field ) {
				continue;
			}

			if ( 'tab' === $field['type'] ) {
				if ( ! empty( $field['endpoint'] ) ) {
					// An endpoint closes the tabs above it; later tabs start a new set.
					$tab       = '';
					$accordion = '';
					$tabs_done = false;
					continue;
				}

				if ( ! $tabs_done ) {
					self::render_tab_bar( array_values( $fields ), $position );
					$tabs_done = true;
				}

				$tab       = $field['name'];
				$accordion = '';
				continue;
			}

			if ( 'accordion' === $field['type'] ) {
				if ( ! empty( $field['endpoint'] ) ) {
					$accordion = ''; // Closes the accordion above; draws nothing.
					continue;
				}

				$accordion = $field['name'];
				printf(
					'<div class="escf-field escf-field--accordion%1$s" data-name="%2$s" data-type="accordion" data-open="%3$d" data-multi="%6$d"%4$s><button type="button" class="escf-accordion-head" aria-expanded="false"><span class="escf-accordion-title">%5$s</span><span class="escf-accordion-arrow dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button></div>',
					'' !== $field['wrapper']['class'] ? ' ' . esc_attr( $field['wrapper']['class'] ) : '',
					esc_attr( $field['name'] ),
					$field['open'] ? 1 : 0,
					'' !== $tab ? ' data-tab="' . esc_attr( $tab ) . '"' : '',
					esc_html( $field['label'] ),
					! empty( $field['multi_expand'] ) ? 1 : 0
				);
				continue;
			}

			$name    = $field['name'];
			$value   = array_key_exists( $name, $values ) ? $values[ $name ] : $field['default'];
			$id      = self::INPUT_KEY === $prefix ? $type->input_id( $field ) : self::nested_id( $prefix, $name );
			$id     .= '' !== self::$id_salt ? '-' . self::$id_salt : '';
			$classes = array( 'escf-field', 'escf-field--' . $field['type'] );

			if ( '' !== $field['wrapper']['class'] ) {
				$classes[] = $field['wrapper']['class'];
			}

			if ( isset( $errors[ $name ] ) ) {
				$classes[] = 'escf-field--error';
			}

			$width = (int) $field['wrapper']['width'];
			$style = $width > 0 && $width < 100 ? sprintf( ' style="flex-basis:%1$d%%;max-width:%1$d%%"', $width ) : '';
			$cond  = $field['conditional'] ? ' data-conditional="' . esc_attr( wp_json_encode( $field['conditional'] ) ) . '"' : '';
			$cond .= self::rules_attribute( $field, $type );

			// An id repeated in every row of a repeater would not be an id, so only top-level fields take one.
			if ( self::INPUT_KEY === $prefix && '' !== $field['wrapper']['id'] ) {
				$cond .= ' id="' . esc_attr( $field['wrapper']['id'] ) . '"';
			}

			$where  = '' !== $tab ? ' data-tab="' . esc_attr( $tab ) . '"' : '';
			$where .= '' !== $accordion ? ' data-accordion="' . esc_attr( $accordion ) . '"' : '';

			// $cond, $style and $where are built from escaped / integer values only.
			printf(
				'<div class="%1$s" data-name="%2$s" data-type="%3$s"%4$s%5$s%6$s>',
				esc_attr( implode( ' ', $classes ) ),
				esc_attr( $name ),
				esc_attr( $field['type'] ),
				$cond, // phpcs:ignore WordPress.Security.EscapeOutput
				$style, // phpcs:ignore WordPress.Security.EscapeOutput
				$where // phpcs:ignore WordPress.Security.EscapeOutput
			);

			echo '<label class="escf-label" for="' . esc_attr( $id ) . '">' . esc_html( $field['label'] );

			if ( $field['required'] ) {
				echo ' <span class="escf-required">*</span>';
			}

			echo '</label>';

			$instructions = '' !== $field['instructions'] ? '<p class="description">' . esc_html( $field['instructions'] ) . '</p>' : '';

			if ( ! $below_field ) {
				echo $instructions; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
			}

			echo '<div class="escf-input">';
			$type->render( $field, $value, $prefix . '[' . $name . ']', $id );
			echo '</div>';

			if ( $below_field ) {
				echo $instructions; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
			}

			if ( isset( $errors[ $name ] ) ) {
				echo '<p class="escf-error">' . esc_html( $errors[ $name ] ) . '</p>';
			}

			echo '</div>';
		}

		echo '</div>';
	}

	/**
	 * The data-rules attribute the browser validates a field with: required, plus whatever the type offers.
	 *
	 * @param array    $field Normalised field.
	 * @param ESCF_Field $type  Its type.
	 * @return string Attribute markup, escaped; empty when there is nothing to check.
	 */
	public static function rules_attribute( array $field, ESCF_Field $type ) {
		$rules = $type->stores_value ? $type->client_rules( $field ) : array();

		if ( $field['required'] && $type->stores_value ) {
			/* translators: %s: field label */
			$rules = array_merge( array( 'required' => sprintf( __( '%s is required.', 'easysecure-custom-fields' ), $field['label'] ) ), $rules );
		}

		return $rules ? ' data-rules="' . esc_attr( wp_json_encode( $rules ) ) . '"' : '';
	}

	/**
	 * The row of tab buttons, printed where the first tab field sits.
	 */
	private static function render_tab_bar( array $fields, $from = 0 ) {
		$left = false;

		foreach ( array_slice( $fields, $from ) as $field ) {
			if ( 'tab' === $field['type'] ) {
				$left = empty( $field['endpoint'] ) && 'left' === $field['placement']; // The first tab of a set decides.
				break;
			}
		}

		echo '<div class="escf-tabs-nav' . ( $left ? ' escf-tabs-nav--left' : '' ) . '" role="tablist">';

		foreach ( array_slice( $fields, $from ) as $field ) {
			if ( 'tab' === $field['type'] && ! empty( $field['endpoint'] ) ) {
				break; // The next set of tabs gets its own bar.
			}

			if ( 'tab' === $field['type'] ) {
				printf( '<button type="button" class="escf-tab-button" role="tab" data-tab="%1$s">%2$s</button>', esc_attr( $field['name'] ), esc_html( $field['label'] ) );
			}
		}

		echo '</div>';
	}

	/**
	 * A unique, valid element id for a field inside a repeater row or clone.
	 */
	private static function nested_id( $prefix, $name ) {
		// Keep a row-key placeholder such as __ESCFK1__ intact: the browser swaps it for a real key when it clones a row.
		$parts = preg_split( '/(__ESCFK\d+__)/', $prefix . '-' . $name, -1, PREG_SPLIT_DELIM_CAPTURE );

		foreach ( $parts as $index => $part ) {
			if ( 0 === $index % 2 ) {
				$parts[ $index ] = preg_replace( '/[^a-z0-9]+/i', '-', $part );
			}
		}

		return 'escf-' . trim( implode( '', $parts ), '-' );
	}

	/**
	 * Sanitises and validates submitted input for one group's fields.
	 *
	 * Required checks are skipped for fields hidden by conditional logic.
	 *
	 * @param array $fields Normalised fields.
	 * @param mixed $raw    Unslashed `$_POST['escf']`.
	 * @return array{values: array, errors: array}
	 */
	public static function process( array $fields, $raw ) {
		$raw    = is_array( $raw ) ? $raw : array();
		$values = array();
		$errors = array();

		foreach ( $fields as $field ) {
			$type = ESCF_Registry::get_type( $field['type'] );

			if ( $type && $type->stores_value ) {
				$input                   = array_key_exists( $field['name'], $raw ) ? $raw[ $field['name'] ] : null;
				$values[ $field['name'] ] = $type->sanitize( $input, $field );
			}
		}

		foreach ( $fields as $field ) {
			$type = ESCF_Registry::get_type( $field['type'] );

			if ( ! $type || ! $type->stores_value || ! ESCF_Conditional::passes( $field, $values ) ) {
				continue;
			}

			$value = $values[ $field['name'] ];

			if ( $type->is_empty( $value ) ) {
				if ( $field['required'] ) {
					/* translators: %s: field label */
					$errors[ $field['name'] ] = sprintf( __( '%s is required.', 'easysecure-custom-fields' ), $field['label'] );
				}

				continue;
			}

			$result = $type->validate( $value, $field );

			// escf/validate_value can refuse a value the type accepted: return a message, or false.
			$result = ESCF_Hooks::value( 'escf/validate_value', $result, $field, $value );

			if ( true !== $result ) {
				/* translators: %s: field label */
				$errors[ $field['name'] ] = is_string( $result ) && '' !== $result ? $result : sprintf( __( '%s is not valid.', 'easysecure-custom-fields' ), $field['label'] );
			}
		}

		return array(
			'values' => $values,
			'errors' => $errors,
		);
	}
}
