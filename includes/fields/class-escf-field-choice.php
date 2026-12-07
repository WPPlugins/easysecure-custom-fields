<?php
defined( 'ABSPATH' ) || exit;

/**
 * Shared behaviour for fields that pick from `choices`.
 *
 * Values that aren't one of the choices are dropped during sanitising (unless the
 * field allows custom values), so validate() has nothing left to check.
 */
abstract class ESCF_Field_Choice extends ESCF_Field {

	const SAVED_OPTION = 'escf_saved_choices';
	const MAX_CUSTOM   = 200; // Longest custom value, and how many saved custom values a field keeps.

	protected function keys( $field ) {
		return array_map( 'strval', array_keys( $field['choices'] ) );
	}

	/**
	 * Adds the custom values earlier edits saved, for fields with "save custom values".
	 */
	protected function with_saved( array $field ) {
		$on = ( 'checkbox' === $this->type && $field['save_custom'] ) || ( 'radio' === $this->type && $field['save_other_choice'] );

		if ( ! $on ) {
			return $field;
		}

		$saved = get_option( self::SAVED_OPTION, array() );
		$extra = is_array( $saved ) && isset( $saved[ $field['name'] ] ) && is_array( $saved[ $field['name'] ] ) ? $saved[ $field['name'] ] : array();

		foreach ( $extra as $value ) {
			if ( is_scalar( $value ) && ! in_array( (string) $value, $this->keys( $field ), true ) ) {
				$field['choices'][ (string) $value ] = (string) $value;
			}
		}

		return $field;
	}

	/**
	 * Keeps custom values that are not in the list, so they are offered next time.
	 *
	 * @param array    $field  Field.
	 * @param string[] $values Values just saved.
	 */
	protected function remember( array $field, array $values ) {
		$known = $this->keys( $this->with_saved( $field ) );
		$new   = array_values( array_diff( array_map( 'strval', $values ), $known, array( '' ) ) );

		if ( ! $new ) {
			return;
		}

		$saved                   = get_option( self::SAVED_OPTION, array() );
		$saved                   = is_array( $saved ) ? $saved : array();
		$current                 = isset( $saved[ $field['name'] ] ) && is_array( $saved[ $field['name'] ] ) ? $saved[ $field['name'] ] : array();
		$saved[ $field['name'] ] = array_slice( array_values( array_unique( array_merge( $current, $new ) ) ), -self::MAX_CUSTOM );

		update_option( self::SAVED_OPTION, $saved, false );
	}

	protected function custom_text( $value ) {
		return is_scalar( $value ) ? trim( mb_substr( sanitize_text_field( (string) $value ), 0, self::MAX_CUSTOM ) ) : '';
	}

	protected function pick_one( $value, $field, $allow_custom = false ) {
		$value = $this->scalar( $value );

		if ( in_array( $value, $this->keys( $field ), true ) ) {
			return $value;
		}

		return $allow_custom ? $this->custom_text( $value ) : '';
	}

	protected function pick_many( $value, $field, $allow_custom = false ) {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$keys = $this->keys( $field );
		$out  = array();

		foreach ( array_filter( $value, 'is_scalar' ) as $item ) {
			$item = (string) $item;

			if ( in_array( $item, $keys, true ) ) {
				$out[] = $item;
			} elseif ( $allow_custom && '' !== $this->custom_text( $item ) ) {
				$out[] = $this->custom_text( $item );
			}
		}

		return array_values( array_unique( $out ) );
	}

	/**
	 * What the field hands to templates: the stored value, its label, or both,
	 * as the "return value" setting says. REST always gets the stored value.
	 */
	public function format_value( $value, $field ) {
		$format = self::$for_rest ? 'value' : $this->chosen_format( $field );

		if ( 'value' === $format ) {
			return $value;
		}

		$convert = function ( $item ) use ( $field, $format ) {
			$item  = (string) $item;
			$label = isset( $field['choices'][ $item ] ) ? $field['choices'][ $item ] : $item;

			return 'label' === $format ? $label : array( 'value' => $item, 'label' => $label );
		};

		if ( is_array( $value ) ) {
			return array_map( $convert, $value );
		}

		return '' === (string) $value ? '' : $convert( $value );
	}

	public function formats() {
		return array(
			'value' => __( 'Value', 'easysecure-custom-fields' ),
			'label' => __( 'Label', 'easysecure-custom-fields' ),
			'array' => __( 'Both (array)', 'easysecure-custom-fields' ),
		);
	}

	protected function labels( $values, $field ) {
		$labels = array();

		foreach ( (array) $values as $value ) {
			if ( isset( $field['choices'][ $value ] ) ) {
				$labels[] = esc_html( $field['choices'][ $value ] );
			} elseif ( '' !== (string) $value && ( $field['allow_custom'] || $field['other_choice'] ) ) {
				$labels[] = esc_html( (string) $value ); // A custom value is its own label.
			}
		}

		return implode( ', ', $labels );
	}
}

class ESCF_Field_Select extends ESCF_Field_Choice {

	public $type  = 'select';
	public $label = 'Select';
	public $category    = 'choice';
	public $icon        = 'dashicons-arrow-down-alt2';
	public $description = 'A drop-down list of choices';

	public function settings() {
		return array( 'default', 'choices', 'multiple', 'allow_null', 'ui', 'ajax', 'return_format' );
	}

	public function render( $field, $value, $name, $id ) {
		$multiple = $field['multiple'];
		$selected = array_map( 'strval', (array) $value );
		$ajax     = $field['ui'] && $field['ajax'];
		$classes  = $field['ui'] ? ' class="escf-select-ui"' : '';

		if ( $multiple ) {
			printf( '<input type="hidden" name="%s[]" value="" />', esc_attr( $name ) );
		}

		printf(
			'<select id="%1$s" name="%2$s"%3$s%4$s%5$s data-placeholder="%6$s">',
			esc_attr( $id ),
			esc_attr( $multiple ? $name . '[]' : $name ),
			$multiple ? ' multiple' : '',
			$classes, // phpcs:ignore WordPress.Security.EscapeOutput -- fixed markup.
			$ajax ? ' data-ajax="' . esc_attr( $field['name'] ) . '"' : '',
			esc_attr__( '- Select -', 'easysecure-custom-fields' )
		);

		if ( ! $multiple && $field['allow_null'] ) {
			echo '<option value="">' . esc_html__( '- Select -', 'easysecure-custom-fields' ) . '</option>';
		}

		foreach ( $field['choices'] as $key => $label ) {
			$is_selected = in_array( (string) $key, $selected, true );

			// With "load choices as you type" only what is chosen is sent down; the rest is searched on the server.
			if ( $ajax && ! $is_selected ) {
				continue;
			}

			printf(
				'<option value="%1$s"%2$s>%3$s</option>',
				esc_attr( $key ),
				selected( $is_selected, true, false ),
				esc_html( $label )
			);
		}

		echo '</select>';
	}

	public function sanitize( $value, $field ) {
		return $field['multiple'] ? $this->pick_many( $value, $field ) : $this->pick_one( $value, $field );
	}

	public function output( $value, $field ) {
		return $this->labels( $value, $field );
	}
}

class ESCF_Field_Checkbox extends ESCF_Field_Choice {

	public $type  = 'checkbox';
	public $label = 'Checkbox';
	public $category    = 'choice';
	public $icon        = 'dashicons-yes';
	public $description = 'Tick any number of choices';

	public function settings() {
		return array( 'default', 'choices', 'layout', 'toggle_all', 'allow_custom', 'save_custom', 'return_format' );
	}

	public function render( $field, $value, $name, $id ) {
		$field   = $this->with_saved( $field );
		$checked = array_map( 'strval', (array) $value );
		$choices = $field['choices'];

		// Custom values saved earlier on this post are listed too, or they could not be unticked.
		if ( $field['allow_custom'] ) {
			foreach ( $checked as $item ) {
				if ( '' !== $item && ! isset( $choices[ $item ] ) ) {
					$choices[ $item ] = $item;
				}
			}
		}

		printf( '<input type="hidden" name="%s[]" value="" />', esc_attr( $name ) );
		printf( '<div id="%s" class="escf-choices escf-choices--%s">', esc_attr( $id ), esc_attr( $field['layout'] ) );

		if ( $field['toggle_all'] && $choices ) {
			echo '<label class="escf-toggle-all"><input type="checkbox" class="escf-toggle-all-input" /> <strong>' . esc_html__( 'Toggle all', 'easysecure-custom-fields' ) . '</strong></label>';
		}

		foreach ( $choices as $key => $label ) {
			printf(
				'<label><input type="checkbox" name="%1$s[]" value="%2$s"%3$s /> %4$s</label>',
				esc_attr( $name ),
				esc_attr( $key ),
				checked( in_array( (string) $key, $checked, true ), true, false ),
				esc_html( $label )
			);
		}

		if ( $field['allow_custom'] ) {
			printf(
				'<span class="escf-custom-add" data-name="%1$s[]"><input type="text" class="escf-custom-input" placeholder="%2$s" maxlength="%4$d" /> <button type="button" class="button escf-custom-button">%3$s</button></span>',
				esc_attr( $name ),
				esc_attr__( 'Another choice', 'easysecure-custom-fields' ),
				esc_html__( 'Add', 'easysecure-custom-fields' ),
				(int) self::MAX_CUSTOM
			);
		}

		echo '</div>';
	}

	public function sanitize( $value, $field ) {
		return $this->pick_many( $value, $this->with_saved( $field ), $field['allow_custom'] );
	}

	public function after_save( $kind, $id, $value, $field ) {
		if ( $field['save_custom'] && $field['allow_custom'] && is_array( $value ) ) {
			$this->remember( $field, $value );
		}
	}

	public function output( $value, $field ) {
		return $this->labels( $value, $this->with_saved( $field ) );
	}
}

class ESCF_Field_Radio extends ESCF_Field_Choice {

	public $type  = 'radio';
	public $label = 'Radio Button';
	public $category    = 'choice';
	public $icon        = 'dashicons-marker';
	public $description = 'Pick exactly one choice';

	public function settings() {
		return array( 'default', 'choices', 'layout', 'allow_null', 'other_choice', 'save_other_choice', 'return_format' );
	}

	public function render( $field, $value, $name, $id ) {
		$field   = $this->with_saved( $field );
		$current = $this->scalar( $value );
		$known   = in_array( $current, $this->keys( $field ), true );

		printf( '<div id="%s" class="escf-choices escf-choices--%s">', esc_attr( $id ), esc_attr( $field['layout'] ) );

		if ( $field['allow_null'] ) {
			printf(
				'<label><input type="radio" name="%1$s" value=""%2$s /> %3$s</label>',
				esc_attr( $name ),
				checked( '', $current, false ),
				esc_html__( 'None', 'easysecure-custom-fields' )
			);
		}

		foreach ( $field['choices'] as $key => $label ) {
			printf(
				'<label><input type="radio" name="%1$s" value="%2$s"%3$s /> %4$s</label>',
				esc_attr( $name ),
				esc_attr( $key ),
				checked( (string) $key, $current, false ),
				esc_html( $label )
			);
		}

		if ( $field['other_choice'] ) {
			$other = '' !== $current && ! $known ? $current : '';

			printf(
				'<label class="escf-radio-other"><input type="radio" name="%1$s" value="%2$s"%3$s /> %4$s <input type="text" class="escf-radio-other-text" value="%2$s" maxlength="%5$d" aria-label="%4$s" /></label>',
				esc_attr( $name ),
				esc_attr( $other ),
				checked( '' !== $other, true, false ),
				esc_html__( 'Other', 'easysecure-custom-fields' ),
				(int) self::MAX_CUSTOM
			);
		}

		echo '</div>';
	}

	public function sanitize( $value, $field ) {
		return $this->pick_one( $value, $this->with_saved( $field ), $field['other_choice'] );
	}

	public function after_save( $kind, $id, $value, $field ) {
		if ( $field['save_other_choice'] && $field['other_choice'] && is_string( $value ) && '' !== $value ) {
			$this->remember( $field, array( $value ) );
		}
	}

	public function output( $value, $field ) {
		return $this->labels( $value, $this->with_saved( $field ) );
	}
}

class ESCF_Field_True_False extends ESCF_Field {

	public $type  = 'true_false';
	public $label = 'True / False';
	public $category    = 'choice';
	public $icon        = 'dashicons-saved';
	public $description = 'A single yes / no switch';

	public function settings() {
		return array( 'default', 'message', 'ui', 'ui_on_text', 'ui_off_text' );
	}

	public function render( $field, $value, $name, $id ) {
		$on = ! empty( $value ) && '0' !== (string) $value;

		printf( '<input type="hidden" name="%s" value="0" />', esc_attr( $name ) );

		if ( $field['ui'] ) {
			$on_text  = '' !== $field['ui_on_text'] ? $field['ui_on_text'] : __( 'Yes', 'easysecure-custom-fields' );
			$off_text = '' !== $field['ui_off_text'] ? $field['ui_off_text'] : __( 'No', 'easysecure-custom-fields' );

			printf(
				'<label class="escf-switch-wrap"><input type="checkbox" class="escf-switch-input" id="%1$s" name="%2$s" value="1"%3$s /><span class="escf-switch-track" aria-hidden="true"><span class="escf-switch-knob"></span></span><span class="escf-switch-state" data-on="%4$s" data-off="%5$s"></span>%6$s</label>',
				esc_attr( $id ),
				esc_attr( $name ),
				checked( $on, true, false ),
				esc_attr( $on_text ),
				esc_attr( $off_text ),
				'' !== $field['message'] ? '<span class="escf-switch-text">' . esc_html( $field['message'] ) . '</span>' : '' // phpcs:ignore WordPress.Security.EscapeOutput
			);

			return;
		}

		printf(
			'<label><input type="checkbox" id="%1$s" name="%2$s" value="1"%3$s /> %4$s</label>',
			esc_attr( $id ),
			esc_attr( $name ),
			checked( $on, true, false ),
			esc_html( $field['message'] )
		);
	}

	public function sanitize( $value, $field ) {
		return empty( $value ) || '0' === $value ? 0 : 1;
	}

	public function is_empty( $value ) {
		return empty( $value );
	}

	public function format_value( $value, $field ) {
		return ! empty( $value ) && '0' !== (string) $value;
	}

	public function output( $value, $field ) {
		if ( $this->format_value( $value, $field ) ) {
			return esc_html( '' !== $field['ui_on_text'] ? $field['ui_on_text'] : __( 'Yes', 'easysecure-custom-fields' ) );
		}

		return esc_html( '' !== $field['ui_off_text'] ? $field['ui_off_text'] : __( 'No', 'easysecure-custom-fields' ) );
	}
}

/**
 * Searches the choices of a select field that loads them as you type.
 */
final class ESCF_Select_Search {

	const ACTION = 'escf_select_choices';
	const LIMIT  = 50;

	public static function init() {
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'handle' ) );
	}

	/**
	 * Finds a select field by name anywhere in the field groups, sub fields included.
	 *
	 * @param array[] $fields Fields to look through.
	 * @return array|null
	 */
	private static function find( array $fields, $name ) {
		foreach ( $fields as $field ) {
			if ( $field['name'] === $name && 'select' === $field['type'] && $field['ui'] && $field['ajax'] ) {
				return $field;
			}

			$nested = $field['sub_fields'];

			foreach ( $field['layouts'] as $layout ) {
				$nested = array_merge( $nested, $layout['sub_fields'] );
			}

			$found = $nested ? self::find( $nested, $name ) : null;

			if ( $found ) {
				return $found;
			}
		}

		return null;
	}

	public static function handle() {
		check_ajax_referer( ESCF_Picker::NONCE, 'nonce' );

		if ( ! current_user_can( 'read' ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot search these choices.', 'easysecure-custom-fields' ) ), 403 );
		}

		$name  = isset( $_POST['field'] ) ? ESCF_Registry::clean_key( sanitize_text_field( wp_unslash( $_POST['field'] ) ) ) : '';
		$query = isset( $_POST['q'] ) ? strtolower( sanitize_text_field( wp_unslash( $_POST['q'] ) ) ) : '';
		$field = null;

		foreach ( ESCF_Registry::get_groups() as $group ) {
			$field = self::find( $group['fields'], $name );

			if ( $field ) {
				break;
			}
		}

		if ( ! $field ) {
			wp_send_json_error( array( 'message' => __( 'Unknown field.', 'easysecure-custom-fields' ) ), 404 );
		}

		$items = array();
		$more  = false;

		foreach ( $field['choices'] as $value => $label ) {
			if ( '' !== $query && false === strpos( strtolower( (string) $label ), $query ) && false === strpos( strtolower( (string) $value ), $query ) ) {
				continue;
			}

			if ( count( $items ) >= self::LIMIT ) {
				$more = true;
				break;
			}

			$items[] = array( 'value' => (string) $value, 'label' => (string) $label );
		}

		wp_send_json_success( array( 'items' => $items, 'more' => $more ) );
	}
}
