<?php
defined( 'ABSPATH' ) || exit;

class ESCF_Field_Text extends ESCF_Field {

	public $type  = 'text';
	public $label = 'Text';
	public $category    = 'basic';
	public $icon        = 'dashicons-editor-textcolor';
	public $description = 'A single line of text';

	protected $input_type = 'text';

	public function settings() {
		return array( 'default', 'placeholder', 'prepend', 'append', 'minlength', 'maxlength', 'pattern' );
	}

	public function render( $field, $value, $name, $id ) {
		$prepend = '' !== $field['prepend'] ? '<span class="escf-prepend">' . esc_html( $field['prepend'] ) . '</span>' : '';
		$append  = '' !== $field['append'] ? '<span class="escf-append">' . esc_html( $field['append'] ) . '</span>' : '';

		echo '' !== $prepend . $append ? '<span class="escf-input-group">' . $prepend : ''; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped text above.

		printf(
			'<input type="%1$s" id="%2$s" name="%3$s" value="%4$s" class="widefat"%5$s />',
			esc_attr( $this->input_type ),
			esc_attr( $id ),
			esc_attr( $name ),
			esc_attr( $this->scalar( $value ) ),
			$this->attributes( $this->extra_attributes( $field ) ) // phpcs:ignore WordPress.Security.EscapeOutput
		);

		echo '' !== $prepend . $append ? $append . '</span>' : ''; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	/**
	 * Re-formats a stored date / time for templates, using the field's return format.
	 * The stored text is wall-clock time, so it is formatted in UTC to avoid any shift.
	 *
	 * @param string $value  Stored value.
	 * @param array  $field  Field.
	 * @param string $stored Format the value is stored in.
	 */
	protected function reformat_date( $value, $field, $stored ) {
		$format = $this->chosen_format( $field );

		if ( self::$for_rest || '' === (string) $value || $format === $stored ) {
			return $value;
		}

		$date = DateTimeImmutable::createFromFormat( '!' . $stored, (string) $value, new DateTimeZone( 'UTC' ) );

		return $date ? wp_date( $format, $date->getTimestamp(), new DateTimeZone( 'UTC' ) ) : $value;
	}

	/**
	 * Presets for a date / time return format, each labelled with an example.
	 *
	 * @param string[] $formats PHP date formats.
	 * @param string   $sample  A fixed moment to show them with.
	 * @return array<string,string>
	 */
	protected function format_examples( array $formats, $sample ) {
		$out  = array();
		$date = new DateTimeImmutable( $sample, new DateTimeZone( 'UTC' ) );

		foreach ( $formats as $format ) {
			$out[ $format ] = wp_date( $format, $date->getTimestamp(), new DateTimeZone( 'UTC' ) ) . '  (' . $format . ')';
		}

		return $out;
	}

	protected function extra_attributes( $field ) {
		return array(
			'placeholder' => $field['placeholder'],
			'maxlength'   => $field['maxlength'] > 0 ? $field['maxlength'] : null,
		);
	}

	public function client_rules( $field ) {
		$rules = array();

		if ( $field['minlength'] > 0 ) {
			/* translators: 1: field label, 2: minimum length */
			$rules['minlength'] = array( (int) $field['minlength'], sprintf( __( '%1$s must be at least %2$d characters.', 'easysecure-custom-fields' ), $field['label'], $field['minlength'] ) );
		}

		if ( $field['maxlength'] > 0 ) {
			/* translators: 1: field label, 2: maximum length */
			$rules['maxlength'] = array( (int) $field['maxlength'], sprintf( __( '%1$s must be at most %2$d characters.', 'easysecure-custom-fields' ), $field['label'], $field['maxlength'] ) );
		}

		if ( '' !== $field['pattern'] ) {
			/* translators: %s: field label */
			$rules['pattern'] = array( $field['pattern'], sprintf( __( '%s is not in the expected format.', 'easysecure-custom-fields' ), $field['label'] ) );
		}

		return $rules;
	}

	public function validate( $value, $field ) {
		$length = mb_strlen( $this->scalar( $value ) );

		if ( $field['minlength'] > 0 && $length < $field['minlength'] ) {
			/* translators: 1: field label, 2: minimum length */
			return sprintf( __( '%1$s must be at least %2$d characters.', 'easysecure-custom-fields' ), $field['label'], $field['minlength'] );
		}

		if ( $field['maxlength'] > 0 && $length > $field['maxlength'] ) {
			/* translators: 1: field label, 2: maximum length */
			return sprintf( __( '%1$s must be at most %2$d characters.', 'easysecure-custom-fields' ), $field['label'], $field['maxlength'] );
		}

		if ( '' !== $field['pattern'] && 1 !== preg_match( ESCF_Registry::regex( $field['pattern'] ), $this->scalar( $value ) ) ) {
			/* translators: %s: field label */
			return sprintf( __( '%s is not in the expected format.', 'easysecure-custom-fields' ), $field['label'] );
		}

		return true;
	}
}

class ESCF_Field_Textarea extends ESCF_Field_Text {

	public $type  = 'textarea';
	public $label = 'Text Area';
	public $category    = 'basic';
	public $icon        = 'dashicons-text-page';
	public $description = 'Several lines of plain text';

	public function settings() {
		return array( 'default', 'placeholder', 'rows', 'new_lines', 'minlength', 'maxlength' );
	}

	public function render( $field, $value, $name, $id ) {
		printf(
			'<textarea id="%1$s" name="%2$s" rows="%3$d" class="widefat"%4$s>%5$s</textarea>',
			esc_attr( $id ),
			esc_attr( $name ),
			(int) $field['rows'],
			$this->attributes( $this->extra_attributes( $field ) ), // phpcs:ignore WordPress.Security.EscapeOutput
			esc_textarea( $this->scalar( $value ) )
		);
	}

	public function sanitize( $value, $field ) {
		// Browsers post line breaks as \r\n; store one form so a save never changes the value by itself.
		return is_scalar( $value ) ? trim( sanitize_textarea_field( str_replace( array( "\r\n", "\r" ), "\n", (string) $value ) ) ) : '';
	}

	/**
	 * Applies the "new lines" setting. Empty means "as typed": templates get the plain text.
	 */
	public function format_value( $value, $field ) {
		$text = $this->scalar( $value );

		if ( self::$for_rest || '' === $field['new_lines'] || 'none' === $field['new_lines'] ) {
			return $value;
		}

		return 'wpautop' === $field['new_lines'] ? wpautop( esc_html( $text ) ) : nl2br( esc_html( $text ) );
	}

	public function output( $value, $field ) {
		$text = esc_html( $this->scalar( $value ) );

		if ( 'wpautop' === $field['new_lines'] ) {
			return wpautop( $text );
		}

		return 'none' === $field['new_lines'] ? $text : nl2br( $text );
	}
}

class ESCF_Field_Number extends ESCF_Field_Text {

	public $type  = 'number';
	public $label = 'Number';
	public $category    = 'basic';
	public $icon        = 'dashicons-editor-ol';
	public $description = 'A number with optional limits';

	protected $input_type = 'number';

	public function settings() {
		return array( 'default', 'placeholder', 'prepend', 'append', 'min', 'max', 'step' );
	}

	protected function extra_attributes( $field ) {
		return array(
			'placeholder' => $field['placeholder'],
			'min'         => $field['min'],
			'max'         => $field['max'],
			'step'        => '' === $field['step'] ? 'any' : $field['step'],
		);
	}

	public function client_rules( $field ) {
		/* translators: %s: field label */
		$rules = array( 'number' => sprintf( __( '%s must be a number.', 'easysecure-custom-fields' ), $field['label'] ) );

		if ( '' !== $field['min'] ) {
			/* translators: 1: field label, 2: minimum value */
			$rules['min'] = array( $field['min'], sprintf( __( '%1$s must be at least %2$s.', 'easysecure-custom-fields' ), $field['label'], $field['min'] ) );
		}

		if ( '' !== $field['max'] ) {
			/* translators: 1: field label, 2: maximum value */
			$rules['max'] = array( $field['max'], sprintf( __( '%1$s must be at most %2$s.', 'easysecure-custom-fields' ), $field['label'], $field['max'] ) );
		}

		return $rules;
	}

	public function validate( $value, $field ) {
		if ( ! is_numeric( $value ) ) {
			/* translators: %s: field label */
			return sprintf( __( '%s must be a number.', 'easysecure-custom-fields' ), $field['label'] );
		}

		if ( '' !== $field['min'] && $value < $field['min'] ) {
			/* translators: 1: field label, 2: minimum value */
			return sprintf( __( '%1$s must be at least %2$s.', 'easysecure-custom-fields' ), $field['label'], $field['min'] );
		}

		if ( '' !== $field['max'] && $value > $field['max'] ) {
			/* translators: 1: field label, 2: maximum value */
			return sprintf( __( '%1$s must be at most %2$s.', 'easysecure-custom-fields' ), $field['label'], $field['max'] );
		}

		return true;
	}

	public function format_value( $value, $field ) {
		return is_numeric( $value ) ? $value + 0 : $value;
	}
}

class ESCF_Field_Range extends ESCF_Field_Number {

	public $type  = 'range';
	public $label = 'Range';
	public $category    = 'basic';
	public $icon        = 'dashicons-leftright';
	public $description = 'A slider between two numbers';

	protected $input_type = 'range';

	public function settings() {
		return array( 'default', 'min', 'max', 'step', 'prepend', 'append' );
	}

	public function render( $field, $value, $name, $id ) {
		$value = is_numeric( $value ) ? $value : ( '' !== $field['min'] ? $field['min'] : 0 );

		parent::render( $field, $value, $name, $id );

		echo ' <output class="escf-range-value">' . esc_html( (string) $value ) . '</output>';
	}

	protected function extra_attributes( $field ) {
		return array(
			'min'  => '' === $field['min'] ? 0 : $field['min'],
			'max'  => '' === $field['max'] ? 100 : $field['max'],
			'step' => '' === $field['step'] ? 1 : $field['step'],
		);
	}
}

class ESCF_Field_Email extends ESCF_Field_Text {

	public $type  = 'email';
	public $label = 'Email';
	public $category    = 'basic';
	public $icon        = 'dashicons-email';
	public $description = 'An email address';

	protected $input_type = 'email';

	public function settings() {
		return array( 'default', 'placeholder', 'prepend', 'append' );
	}

	public function client_rules( $field ) {
		/* translators: %s: field label */
		return array_merge( parent::client_rules( $field ), array( 'format' => 'email', 'formatMessage' => sprintf( __( '%s must be a valid email address.', 'easysecure-custom-fields' ), $field['label'] ) ) );
	}

	public function validate( $value, $field ) {
		if ( ! is_email( $value ) ) {
			/* translators: %s: field label */
			return sprintf( __( '%s must be a valid email address.', 'easysecure-custom-fields' ), $field['label'] );
		}

		return parent::validate( $value, $field );
	}

	public function output( $value, $field ) {
		return '<a href="' . esc_url( 'mailto:' . $this->scalar( $value ) ) . '">' . esc_html( $this->scalar( $value ) ) . '</a>';
	}
}

class ESCF_Field_Url extends ESCF_Field_Text {

	public $type  = 'url';
	public $label = 'URL';
	public $category    = 'basic';
	public $icon        = 'dashicons-admin-links';
	public $description = 'A web address';

	protected $input_type = 'url';

	public function settings() {
		return array( 'default', 'placeholder' );
	}

	/**
	 * Keeps the raw text when it isn't a usable URL, so validate() can reject it.
	 * esc_url_raw() would otherwise turn "not a url" into http://notaurl.
	 */
	public function sanitize( $value, $field ) {
		$text = parent::sanitize( $value, $field );

		if ( 1 !== preg_match( '~^[a-z][a-z0-9+.-]*://~i', $text ) ) {
			return $text;
		}

		$clean = esc_url_raw( $text );

		return '' !== $clean ? $clean : $text;
	}

	public function client_rules( $field ) {
		/* translators: %s: field label */
		return array_merge( parent::client_rules( $field ), array( 'format' => 'url', 'formatMessage' => sprintf( __( '%s must be a valid URL, including http:// or https://.', 'easysecure-custom-fields' ), $field['label'] ) ) );
	}

	public function validate( $value, $field ) {
		if ( '' === esc_url_raw( $value ) || 1 !== preg_match( '~^[a-z][a-z0-9+.-]*://[^\s/]+~i', $value ) ) {
			/* translators: %s: field label */
			return sprintf( __( '%s must be a valid URL, including http:// or https://.', 'easysecure-custom-fields' ), $field['label'] );
		}

		return parent::validate( $value, $field );
	}

	public function output( $value, $field ) {
		return '<a href="' . esc_url( $this->scalar( $value ) ) . '">' . esc_html( $this->scalar( $value ) ) . '</a>';
	}
}

class ESCF_Field_Date extends ESCF_Field_Text {

	public $type  = 'date';
	public $label = 'Date Picker';
	public $category    = 'advanced';
	public $icon        = 'dashicons-calendar-alt';
	public $description = 'Pick a calendar date';

	protected $input_type = 'date';

	public $open_formats = true;

	public function settings() {
		return array( 'default', 'display_format', 'first_day', 'return_format' );
	}

	public function formats() {
		return $this->format_examples( array( 'Y-m-d', 'd/m/Y', 'm/d/Y', 'F j, Y', 'j M Y', 'Ymd' ), '2026-12-25 12:00:00' );
	}

	/**
	 * How the date is typed and shown while editing. An empty format uses the browser's own date input.
	 */
	public function display_formats() {
		return array( '' => __( 'Browser default', 'easysecure-custom-fields' ) ) + $this->format_examples( array( 'd/m/Y', 'm/d/Y', 'F j, Y', 'Y-m-d' ), '2026-12-25 12:00:00' );
	}

	/**
	 * Converts a PHP date format to the jQuery UI datepicker's.
	 */
	private function picker_format( $php ) {
		$map = array( 'd' => 'dd', 'j' => 'd', 'm' => 'mm', 'n' => 'm', 'M' => 'M', 'F' => 'MM', 'Y' => 'yy', 'y' => 'y', 'D' => 'D', 'l' => 'DD' );
		$out = '';

		for ( $i = 0, $n = strlen( $php ); $i < $n; $i++ ) {
			$char = $php[ $i ];

			if ( '\\' === $char && $i + 1 < $n ) {
				$out .= "'" . $php[ ++$i ] . "'";
			} elseif ( isset( $map[ $char ] ) ) {
				$out .= $map[ $char ];
			} elseif ( preg_match( '/[A-Za-z]/', $char ) ) {
				$out .= "'" . $char . "'";
			} else {
				$out .= $char;
			}
		}

		return $out;
	}

	public function render( $field, $value, $name, $id ) {
		// Blocks load their forms by script, where the date picker pop-up cannot be placed, so they keep the browser's input.
		if ( '' === $field['display_format'] || ESCF_Field_Wysiwyg::$plain ) {
			parent::render( $field, $value, $name, $id );
			return;
		}

		$stored  = $this->scalar( $value );
		$date    = DateTimeImmutable::createFromFormat( '!Y-m-d', $stored, new DateTimeZone( 'UTC' ) );
		$display = $date ? wp_date( $field['display_format'], $date->getTimestamp(), new DateTimeZone( 'UTC' ) ) : $stored;

		printf(
			'<span class="escf-date"><input type="text" id="%1$s" value="%2$s" class="widefat escf-datepicker" data-format="%3$s" data-first-day="%4$d" data-alt="%5$s-alt" autocomplete="off" /><input type="hidden" id="%5$s-alt" name="%6$s" value="%7$s" class="escf-date-alt" /></span>',
			esc_attr( $id ),
			esc_attr( $display ),
			esc_attr( $this->picker_format( $field['display_format'] ) ),
			(int) $field['first_day'],
			esc_attr( $id ),
			esc_attr( $name ),
			esc_attr( $stored )
		);
	}

	public function format_value( $value, $field ) {
		return $this->reformat_date( $value, $field, 'Y-m-d' );
	}

	protected function extra_attributes( $field ) {
		return array();
	}

	public function client_rules( $field ) {
		/* translators: %s: field label */
		return array( 'format' => 'date', 'formatMessage' => sprintf( __( '%s must be a valid date.', 'easysecure-custom-fields' ), $field['label'] ) );
	}

	public function validate( $value, $field ) {
		$date = DateTime::createFromFormat( '!Y-m-d', $value );

		if ( ! $date || $date->format( 'Y-m-d' ) !== $value ) {
			/* translators: %s: field label */
			return sprintf( __( '%s must be a valid date.', 'easysecure-custom-fields' ), $field['label'] );
		}

		return true;
	}

	public function output( $value, $field ) {
		$time = strtotime( $this->scalar( $value ) . ' 12:00:00' );

		return $time ? esc_html( wp_date( get_option( 'date_format' ), $time ) ) : '';
	}
}

class ESCF_Field_Color extends ESCF_Field_Text {

	public $type  = 'color';
	public $label = 'Color Picker';
	public $category    = 'advanced';
	public $icon        = 'dashicons-art';
	public $description = 'Pick a colour';

	public function settings() {
		return array( 'default', 'enable_opacity', 'return_format' );
	}

	public function formats() {
		return array(
			'hex'  => __( 'Hex string (#fe4164)', 'easysecure-custom-fields' ),
			'rgba' => __( 'RGBA array (r, g, b, a)', 'easysecure-custom-fields' ),
		);
	}

	public function format_value( $value, $field ) {
		if ( self::$for_rest || 'rgba' !== $this->chosen_format( $field ) ) {
			return $value;
		}

		$parts = self::parse_rgba( (string) $value );

		if ( $parts ) {
			return array( 'r' => $parts[0], 'g' => $parts[1], 'b' => $parts[2], 'a' => $parts[3] );
		}

		if ( 1 !== preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', (string) $value ) ) {
			return $value;
		}

		$hex = ltrim( $value, '#' );
		$hex = 3 === strlen( $hex ) ? $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2] : $hex;

		return array(
			'r' => hexdec( substr( $hex, 0, 2 ) ),
			'g' => hexdec( substr( $hex, 2, 2 ) ),
			'b' => hexdec( substr( $hex, 4, 2 ) ),
			'a' => 1,
		);
	}

	/**
	 * Reads "rgba(r, g, b, a)" (or "rgb(r, g, b)").
	 *
	 * @return array|null array( r, g, b, a ) or null when it is not a valid colour.
	 */
	public static function parse_rgba( $text ) {
		if ( 1 !== preg_match( '/^rgba?\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*(?:,\s*(0|1|0?\.\d+|1\.0+)\s*)?\)$/', $text, $m ) || max( (int) $m[1], (int) $m[2], (int) $m[3] ) > 255 ) {
			return null;
		}

		return array( (int) $m[1], (int) $m[2], (int) $m[3], isset( $m[4] ) ? (float) $m[4] : 1 );
	}

	public function render( $field, $value, $name, $id ) {
		if ( $field['enable_opacity'] ) {
			$text  = $this->scalar( $value );
			$parts = self::parse_rgba( $text );
			$hex   = $parts ? sprintf( '#%02x%02x%02x', $parts[0], $parts[1], $parts[2] ) : $text;
			$alpha = $parts ? $parts[3] : 1;

			printf(
				'<span class="escf-color-alpha"><input type="text" id="%1$s" value="%2$s" class="escf-color-picker escf-color-base" /> <label class="escf-alpha"><span>%3$s</span> <input type="range" class="escf-alpha-range" min="0" max="1" step="0.01" value="%4$s" /> <output class="escf-alpha-value">%4$s</output></label><input type="hidden" name="%5$s" value="%6$s" class="escf-color-value" /></span>',
				esc_attr( $id ),
				esc_attr( $hex ),
				esc_html__( 'Opacity', 'easysecure-custom-fields' ),
				esc_attr( (string) $alpha ),
				esc_attr( $name ),
				esc_attr( $text )
			);

			return;
		}

		printf(
			'<input type="text" id="%1$s" name="%2$s" value="%3$s" class="escf-color-picker" />',
			esc_attr( $id ),
			esc_attr( $name ),
			esc_attr( $this->scalar( $value ) )
		);
	}

	public function client_rules( $field ) {
		/* translators: %s: field label */
		return array( 'format' => $field['enable_opacity'] ? 'hexa' : 'hex', 'formatMessage' => sprintf( __( '%s must be a hex color such as #fe4164.', 'easysecure-custom-fields' ), $field['label'] ) );
	}

	public function validate( $value, $field ) {
		if ( $field['enable_opacity'] && null !== self::parse_rgba( $value ) ) {
			return true;
		}

		if ( 1 !== preg_match( '/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/i', $value ) ) {
			/* translators: %s: field label */
			return sprintf( __( '%s must be a hex color such as #fe4164.', 'easysecure-custom-fields' ), $field['label'] );
		}

		return true;
	}
}
