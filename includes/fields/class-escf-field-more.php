<?php
defined( 'ABSPATH' ) || exit;

/**
 * Password. Stored as typed (not hashed), so use it for API keys and the like,
 * never for passwords people log in with. Never echoed by escf_the_field().
 */
class ESCF_Field_Password extends ESCF_Field_Text {

	public $type        = 'password';
	public $label       = 'Password';
	public $category    = 'basic';
	public $icon        = 'dashicons-lock';
	public $description = 'A masked text input';

	protected $input_type = 'password';

	public function settings() {
		return array( 'placeholder', 'prepend', 'append', 'minlength', 'maxlength' );
	}

	protected function extra_attributes( $field ) {
		return array(
			'placeholder'  => $field['placeholder'],
			'maxlength'    => $field['maxlength'] > 0 ? $field['maxlength'] : null,
			'autocomplete' => 'new-password',
		);
	}

	/**
	 * Unlike other text fields, nothing is stripped or trimmed: passwords may contain any character.
	 */
	public function sanitize( $value, $field ) {
		return is_scalar( $value ) ? substr( (string) $value, 0, 255 ) : '';
	}

	public function output( $value, $field ) {
		return '';
	}

	/**
	 * Secrets never leave through the REST API, even when the group is exposed there.
	 */
	public function format_value( $value, $field ) {
		return self::$for_rest ? '' : $value;
	}
}

/**
 * A URL that is shown as an embed (YouTube, Vimeo, X, ...) on the front end.
 * Only providers WordPress itself allows are embedded; anything else becomes a link.
 */
class ESCF_Field_Oembed extends ESCF_Field_Url {

	public $type        = 'oembed';
	public $label       = 'oEmbed';
	public $category    = 'content';
	public $icon        = 'dashicons-video-alt3';
	public $description = 'Embed a video, tweet or other supported link';

	public function settings() {
		return array( 'placeholder', 'embed_width', 'embed_height' );
	}

	public function render( $field, $value, $name, $id ) {
		parent::render( $field, $value, $name, $id );

		$html = '' !== $this->scalar( $value ) ? $this->embed( $this->scalar( $value ), $field ) : '';

		echo '<div class="escf-embed-preview">' . wp_kses( $html, ESCF_Html::allowed( 'embed' ) ) . '</div>';
	}

	/**
	 * Embed HTML for a URL, cached for a day. Empty when the provider is unknown or unreachable.
	 */
	private function embed( $url, $field ) {
		$args = array( 'width' => $field['embed_width'] > 0 ? $field['embed_width'] : 560 );

		if ( $field['embed_height'] > 0 ) {
			$args['height'] = $field['embed_height'];
		}

		$key  = 'escf_oembed_' . md5( $url . wp_json_encode( $args ) );
		$html = get_transient( $key );

		if ( false === $html ) {
			$result = wp_oembed_get( $url, $args );
			$html   = $result ? $result : '';

			set_transient( $key, $html, $html ? DAY_IN_SECONDS : HOUR_IN_SECONDS );
		}

		// The markup comes from an outside provider. It is filtered on the way out, so a copy cached before this check is covered too.
		return trim( ESCF_Html::remote_frames_only( wp_kses( ESCF_Html::without_code( $html ), ESCF_Html::allowed( 'embed' ) ) ) );
	}

	public function output( $value, $field ) {
		$url = $this->scalar( $value );

		if ( '' === $url ) {
			return '';
		}

		$html = $this->embed( $url, $field );

		return '' !== $html ? $html : parent::output( $value, $field );
	}
}

/**
 * One choice shown as a row of buttons.
 */
class ESCF_Field_Button_Group extends ESCF_Field_Choice {

	public $type        = 'button_group';
	public $label       = 'Button Group';
	public $category    = 'choice';
	public $icon        = 'dashicons-align-center';
	public $description = 'Pick one choice from a row of buttons';

	public function settings() {
		return array( 'default', 'choices', 'layout', 'allow_null', 'return_format' );
	}

	public function render( $field, $value, $name, $id ) {
		printf( '<div id="%s" class="escf-button-group%s" role="radiogroup">', esc_attr( $id ), 'vertical' === $field['layout'] ? ' escf-button-group--vertical' : '' );

		if ( $field['allow_null'] ) {
			printf(
				'<label class="escf-button-group-item"><input type="radio" name="%1$s" value=""%2$s /><span>%3$s</span></label>',
				esc_attr( $name ),
				checked( '', $this->scalar( $value ), false ),
				esc_html__( 'None', 'easysecure-custom-fields' )
			);
		}

		foreach ( $field['choices'] as $key => $label ) {
			printf(
				'<label class="escf-button-group-item"><input type="radio" name="%1$s" value="%2$s"%3$s /><span>%4$s</span></label>',
				esc_attr( $name ),
				esc_attr( $key ),
				checked( (string) $key, $this->scalar( $value ), false ),
				esc_html( $label )
			);
		}

		echo '</div>';
	}

	public function sanitize( $value, $field ) {
		return $this->pick_one( $value, $field );
	}

	public function output( $value, $field ) {
		return $this->labels( $value, $field );
	}
}

/**
 * A link: URL, text and whether it opens in a new tab. Stored as an array.
 */
class ESCF_Field_Link extends ESCF_Field {

	public $type        = 'link';
	public $label       = 'Link';
	public $category    = 'relational';
	public $icon        = 'dashicons-external';
	public $description = 'A URL with link text and a new-tab option';

	public function settings() {
		return array( 'return_format' );
	}

	public function formats() {
		return array(
			'array' => __( 'Link array (url, title, target)', 'easysecure-custom-fields' ),
			'url'   => __( 'URL only', 'easysecure-custom-fields' ),
		);
	}

	private function parts( $value ) {
		$value = is_array( $value ) ? $value : array();

		return array(
			'url'    => isset( $value['url'] ) ? $this->scalar( $value['url'] ) : '',
			'title'  => isset( $value['title'] ) ? $this->scalar( $value['title'] ) : '',
			'target' => isset( $value['target'] ) && '_blank' === $value['target'] ? '_blank' : '',
		);
	}

	public function render( $field, $value, $name, $id ) {
		$v = $this->parts( $value );

		echo '<div class="escf-link" id="' . esc_attr( $id ) . '">';
		printf( '<input type="url" name="%1$s[url]" value="%2$s" class="widefat" placeholder="%3$s" />', esc_attr( $name ), esc_attr( $v['url'] ), esc_attr__( 'https://', 'easysecure-custom-fields' ) );
		printf( '<input type="text" name="%1$s[title]" value="%2$s" class="widefat" placeholder="%3$s" />', esc_attr( $name ), esc_attr( $v['title'] ), esc_attr__( 'Link text', 'easysecure-custom-fields' ) );
		printf( '<input type="hidden" name="%s[target]" value="" />', esc_attr( $name ) );
		printf(
			'<label><input type="checkbox" name="%1$s[target]" value="_blank"%2$s /> %3$s</label>',
			esc_attr( $name ),
			checked( '_blank', $v['target'], false ),
			esc_html__( 'Open in a new tab', 'easysecure-custom-fields' )
		);
		echo '</div>';
	}

	public function sanitize( $value, $field ) {
		$v = $this->parts( $value );

		$text  = trim( sanitize_text_field( $v['url'] ) );
		$clean = 1 === preg_match( '~^[a-z][a-z0-9+.-]*:~i', $text ) ? esc_url_raw( $text ) : '';

		return array(
			'url'    => '' !== $clean ? $clean : $text,
			'title'  => trim( sanitize_text_field( $v['title'] ) ),
			'target' => $v['target'],
		);
	}

	public function is_empty( $value ) {
		$v = $this->parts( $value );

		return '' === $v['url'] && '' === $v['title'];
	}

	public function validate( $value, $field ) {
		$v = $this->parts( $value );

		if ( '' === $v['url'] || '' === esc_url_raw( $v['url'] ) || 1 !== preg_match( '~^[a-z][a-z0-9+.-]*:(//)?[^\s/]+~i', $v['url'] ) ) {
			/* translators: %s: field label */
			return sprintf( __( '%s needs a valid link address, including http:// or https://.', 'easysecure-custom-fields' ), $field['label'] );
		}

		return true;
	}

	public function format_value( $value, $field ) {
		$parts = $this->parts( $value );

		return ! self::$for_rest && 'url' === $this->chosen_format( $field ) ? $parts['url'] : $parts;
	}

	public function output( $value, $field ) {
		$v = $this->parts( $value );

		if ( '' === $v['url'] ) {
			return '';
		}

		$rel = '_blank' === $v['target'] ? ' target="_blank" rel="noopener"' : '';

		return '<a href="' . esc_url( $v['url'] ) . '"' . $rel . '>' . esc_html( '' !== $v['title'] ? $v['title'] : $v['url'] ) . '</a>';
	}
}

/**
 * Date and time, stored as "Y-m-d H:i" in the site's timezone.
 */
class ESCF_Field_Date_Time extends ESCF_Field_Text {

	public $type        = 'date_time_picker';
	public $label       = 'Date Time Picker';
	public $category    = 'advanced';
	public $icon        = 'dashicons-calendar';
	public $description = 'Pick a date and a time';

	protected $input_type = 'datetime-local';

	public $open_formats = true;

	public function settings() {
		return array( 'default', 'display_format', 'first_day', 'return_format' );
	}

	/**
	 * How the date part is typed and shown while editing; the time keeps the browser's time input.
	 */
	public function display_formats() {
		return array( '' => __( 'Browser default', 'easysecure-custom-fields' ) ) + $this->format_examples( array( 'd/m/Y', 'm/d/Y', 'F j, Y', 'Y-m-d' ), '2026-12-25 12:00:00' );
	}

	public function formats() {
		return $this->format_examples( array( 'Y-m-d H:i', 'd/m/Y g:i a', 'm/d/Y g:i a', 'F j, Y g:i a', 'j M Y H:i' ), '2026-12-25 18:30:00' );
	}

	public function format_value( $value, $field ) {
		return $this->reformat_date( $value, $field, 'Y-m-d H:i' );
	}

	protected function extra_attributes( $field ) {
		return array();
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
		$stored = $this->scalar( $value );

		// Blocks load their forms by script, where the date picker pop-up cannot be placed, so they keep the browser's input.
		if ( '' === $field['display_format'] || ESCF_Field_Wysiwyg::$plain ) {
			parent::render( $field, str_replace( ' ', 'T', $stored ), $name, $id );
			return;
		}

		$moment = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $stored, new DateTimeZone( 'UTC' ) );
		$show   = $moment ? wp_date( $field['display_format'], $moment->getTimestamp(), new DateTimeZone( 'UTC' ) ) : '';

		printf(
			'<span class="escf-datetime"><input type="text" id="%1$s" value="%2$s" class="escf-datepicker" data-format="%3$s" data-first-day="%4$d" data-alt="%1$s-alt" autocomplete="off" /><input type="hidden" id="%1$s-alt" value="%5$s" class="escf-date-alt" /><input type="time" class="escf-time-part" value="%6$s" aria-label="%7$s" /><input type="hidden" name="%8$s" value="%9$s" class="escf-datetime-value" /></span>',
			esc_attr( $id ),
			esc_attr( $show ),
			esc_attr( $this->picker_format( $field['display_format'] ) ),
			(int) $field['first_day'],
			esc_attr( $moment ? $moment->format( 'Y-m-d' ) : '' ),
			esc_attr( $moment ? $moment->format( 'H:i' ) : '' ),
			esc_attr__( 'Time', 'easysecure-custom-fields' ),
			esc_attr( $name ),
			esc_attr( $stored )
		);
	}

	public function sanitize( $value, $field ) {
		$text = trim( sanitize_text_field( $this->scalar( $value ) ) );

		foreach ( array( 'Y-m-d\TH:i', 'Y-m-d H:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i:s' ) as $format ) {
			$date = DateTime::createFromFormat( '!' . $format, $text );

			if ( $date && $date->format( $format ) === $text ) {
				return $date->format( 'Y-m-d H:i' );
			}
		}

		return $text; // Left as typed so validate() can reject it.
	}

	public function client_rules( $field ) {
		/* translators: %s: field label */
		return array( 'format' => 'datetime', 'formatMessage' => sprintf( __( '%s must be a valid date and time.', 'easysecure-custom-fields' ), $field['label'] ) );
	}

	public function validate( $value, $field ) {
		$date = DateTime::createFromFormat( '!Y-m-d H:i', $value );

		if ( ! $date || $date->format( 'Y-m-d H:i' ) !== $value ) {
			/* translators: %s: field label */
			return sprintf( __( '%s must be a valid date and time.', 'easysecure-custom-fields' ), $field['label'] );
		}

		return true;
	}

	public function output( $value, $field ) {
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $this->scalar( $value ), wp_timezone() );

		return $date ? esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $date->getTimestamp() ) ) : '';
	}
}

/**
 * Time of day, stored as "H:i".
 */
class ESCF_Field_Time extends ESCF_Field_Text {

	public $type        = 'time_picker';
	public $label       = 'Time Picker';
	public $category    = 'advanced';
	public $icon        = 'dashicons-clock';
	public $description = 'Pick a time of day';

	protected $input_type = 'time';

	public $open_formats = true;

	public function settings() {
		return array( 'default', 'display_format', 'return_format' );
	}

	/**
	 * How the time is typed and shown while editing. An empty format uses the browser's time input.
	 */
	public function display_formats() {
		return array( '' => __( 'Browser default', 'easysecure-custom-fields' ) ) + $this->format_examples( array( 'g:i a', 'g:i A', 'H:i', 'H:i:s' ), '2026-12-25 18:30:00' );
	}

	public function render( $field, $value, $name, $id ) {
		$stored = $this->scalar( $value );

		if ( '' === $field['display_format'] || ESCF_Field_Wysiwyg::$plain ) {
			parent::render( $field, $value, $name, $id );
			return;
		}

		$moment = DateTimeImmutable::createFromFormat( '!H:i', $stored, new DateTimeZone( 'UTC' ) );
		$show   = $moment ? wp_date( $field['display_format'], $moment->getTimestamp(), new DateTimeZone( 'UTC' ) ) : $stored;

		printf(
			'<span class="escf-timefmt"><input type="text" id="%1$s" value="%2$s" class="escf-time-display widefat" data-format="%3$s" autocomplete="off" /><input type="hidden" name="%4$s" value="%5$s" class="escf-time-value" /></span>',
			esc_attr( $id ),
			esc_attr( $show ),
			esc_attr( $field['display_format'] ),
			esc_attr( $name ),
			esc_attr( $stored )
		);
	}

	public function formats() {
		return $this->format_examples( array( 'H:i', 'g:i a', 'g:i A', 'H:i:s' ), '2026-12-25 18:30:00' );
	}

	public function format_value( $value, $field ) {
		return $this->reformat_date( $value, $field, 'H:i' );
	}

	protected function extra_attributes( $field ) {
		return array();
	}

	public function sanitize( $value, $field ) {
		$text = trim( sanitize_text_field( $this->scalar( $value ) ) );

		foreach ( array( 'H:i', 'H:i:s' ) as $format ) {
			$time = DateTime::createFromFormat( '!' . $format, $text );

			if ( $time && $time->format( $format ) === $text ) {
				return $time->format( 'H:i' );
			}
		}

		return $text;
	}

	public function client_rules( $field ) {
		/* translators: %s: field label */
		return array( 'format' => 'time', 'formatMessage' => sprintf( __( '%s must be a valid time.', 'easysecure-custom-fields' ), $field['label'] ) );
	}

	public function validate( $value, $field ) {
		$time = DateTime::createFromFormat( '!H:i', $value );

		if ( ! $time || $time->format( 'H:i' ) !== $value ) {
			/* translators: %s: field label */
			return sprintf( __( '%s must be a valid time.', 'easysecure-custom-fields' ), $field['label'] );
		}

		return true;
	}

	public function output( $value, $field ) {
		$time = DateTimeImmutable::createFromFormat( '!H:i', $this->scalar( $value ), wp_timezone() );

		return $time ? esc_html( wp_date( get_option( 'time_format' ), $time->getTimestamp() ) ) : '';
	}
}

/**
 * A place: address plus coordinates. There is no map picker (that would need a
 * Google API key); the address and coordinates are typed in, and the front end
 * shows an embedded map built from them.
 */
class ESCF_Field_Google_Map extends ESCF_Field {

	public $type        = 'google_map';
	public $label       = 'Google Map';
	public $category    = 'advanced';
	public $icon        = 'dashicons-location-alt';
	public $description = 'An address with coordinates, shown as a map';

	public function settings() {
		return array();
	}

	private function parts( $value ) {
		$value = is_array( $value ) ? $value : array();

		return array(
			'address' => isset( $value['address'] ) ? $this->scalar( $value['address'] ) : '',
			'lat'     => isset( $value['lat'] ) ? $this->scalar( $value['lat'] ) : '',
			'lng'     => isset( $value['lng'] ) ? $this->scalar( $value['lng'] ) : '',
		);
	}

	public function render( $field, $value, $name, $id ) {
		$v = $this->parts( $value );

		echo '<div class="escf-map" id="' . esc_attr( $id ) . '">';
		printf( '<input type="text" name="%1$s[address]" value="%2$s" class="widefat" placeholder="%3$s" />', esc_attr( $name ), esc_attr( $v['address'] ), esc_attr__( 'Address', 'easysecure-custom-fields' ) );
		echo '<div class="escf-map-coords">';
		printf( '<input type="text" inputmode="decimal" name="%1$s[lat]" value="%2$s" placeholder="%3$s" />', esc_attr( $name ), esc_attr( $v['lat'] ), esc_attr__( 'Latitude', 'easysecure-custom-fields' ) );
		printf( '<input type="text" inputmode="decimal" name="%1$s[lng]" value="%2$s" placeholder="%3$s" />', esc_attr( $name ), esc_attr( $v['lng'] ), esc_attr__( 'Longitude', 'easysecure-custom-fields' ) );
		printf( '<a class="escf-map-open button" href="%1$s" target="_blank" rel="noopener">%2$s</a>', esc_url( $this->maps_url( $v ) ), esc_html__( 'Open in Google Maps', 'easysecure-custom-fields' ) );
		echo '</div></div>';
	}

	private function maps_url( array $v ) {
		$query = '' !== $v['lat'] && '' !== $v['lng'] ? $v['lat'] . ',' . $v['lng'] : $v['address'];

		return 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $query );
	}

	public function sanitize( $value, $field ) {
		$v = $this->parts( $value );

		foreach ( array( 'lat', 'lng' ) as $key ) {
			$v[ $key ] = is_numeric( trim( $v[ $key ] ) ) ? (string) round( (float) trim( $v[ $key ] ), 6 ) : trim( sanitize_text_field( $v[ $key ] ) );
		}

		$v['address'] = trim( sanitize_text_field( $v['address'] ) );

		return $v;
	}

	public function is_empty( $value ) {
		$v = $this->parts( $value );

		return '' === $v['address'] && '' === $v['lat'] && '' === $v['lng'];
	}

	public function validate( $value, $field ) {
		$v = $this->parts( $value );

		if ( ( '' !== $v['lat'] ) !== ( '' !== $v['lng'] ) ) {
			/* translators: %s: field label */
			return sprintf( __( '%s needs both a latitude and a longitude, or neither.', 'easysecure-custom-fields' ), $field['label'] );
		}

		if ( '' !== $v['lat'] && ( ! is_numeric( $v['lat'] ) || ! is_numeric( $v['lng'] ) || abs( (float) $v['lat'] ) > 90 || abs( (float) $v['lng'] ) > 180 ) ) {
			/* translators: %s: field label */
			return sprintf( __( '%s needs a latitude between -90 and 90 and a longitude between -180 and 180.', 'easysecure-custom-fields' ), $field['label'] );
		}

		return true;
	}

	public function format_value( $value, $field ) {
		$v = $this->parts( $value );

		return array(
			'address' => $v['address'],
			'lat'     => is_numeric( $v['lat'] ) ? (float) $v['lat'] : null,
			'lng'     => is_numeric( $v['lng'] ) ? (float) $v['lng'] : null,
		);
	}

	public function output( $value, $field ) {
		$v = $this->parts( $value );

		if ( '' !== $v['lat'] && '' !== $v['lng'] && is_numeric( $v['lat'] ) && is_numeric( $v['lng'] ) ) {
			$query = (float) $v['lat'] . ',' . (float) $v['lng'];
		} else {
			$query = $v['address'];
		}

		if ( '' === $query ) {
			return '';
		}

		$src = 'https://maps.google.com/maps?output=embed&z=15&q=' . rawurlencode( $query );

		return '<iframe class="escf-map-embed" src="' . esc_url( $src ) . '" width="600" height="320" style="border:0;max-width:100%" loading="lazy" referrerpolicy="no-referrer-when-downgrade" title="' . esc_attr( $v['address'] ) . '"></iframe>';
	}
}

/**
 * Display-only text shown in the form. Nothing is stored.
 */
class ESCF_Field_Message extends ESCF_Field {

	public $type         = 'message';
	public $label        = 'Message';
	public $category     = 'layout';
	public $icon         = 'dashicons-format-status';
	public $description  = 'Show a note or instructions; stores nothing';
	public $stores_value = false;

	public function settings() {
		return array( 'message', 'new_lines' );
	}

	public function render( $field, $value, $name, $id ) {
		$text = esc_html( $field['message'] );

		if ( 'wpautop' === $field['new_lines'] ) {
			$text = wpautop( $text );
		} elseif ( 'br' === $field['new_lines'] || '' === $field['new_lines'] ) {
			$text = nl2br( $text );
		}

		echo '<div class="escf-message" id="' . esc_attr( $id ) . '">' . $text . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
	}

	public function is_empty( $value ) {
		return true;
	}
}

/**
 * Splits the fields that follow it into a tab. ESCF_Form draws the tab bar.
 */
class ESCF_Field_Tab extends ESCF_Field {

	public $type         = 'tab';
	public $label        = 'Tab';
	public $category     = 'layout';
	public $icon         = 'dashicons-index-card';
	public $description  = 'Start a new tab; the fields after it belong to it';
	public $stores_value = false;

	public function settings() {
		return array( 'endpoint', 'placement' );
	}

	public function render( $field, $value, $name, $id ) {
		// Drawn by ESCF_Form::render_fields().
	}

	public function is_empty( $value ) {
		return true;
	}
}

/**
 * A collapsible section around the fields that follow it, up to the next
 * accordion or tab. ESCF_Form draws the header.
 */
class ESCF_Field_Accordion extends ESCF_Field {

	public $type         = 'accordion';
	public $label        = 'Accordion';
	public $category     = 'layout';
	public $icon         = 'dashicons-list-view';
	public $description  = 'A collapsible section for the fields after it';
	public $stores_value = false;

	public function settings() {
		return array( 'open', 'multi_expand', 'endpoint' );
	}

	public function render( $field, $value, $name, $id ) {
		// Drawn by ESCF_Form::render_fields().
	}

	public function is_empty( $value ) {
		return true;
	}
}

/**
 * Sub fields kept together in one array under this field's name.
 */
class ESCF_Field_Group extends ESCF_Field_Rows {

	public $type        = 'group';
	public $label       = 'Group';
	public $category    = 'layout';
	public $icon        = 'dashicons-screenoptions';
	public $description = 'Several fields stored together as one value';

	public function settings() {
		return array( 'display', 'sub_fields' );
	}

	public function render( $field, $value, $name, $id ) {
		echo '<div class="escf-group escf-display-' . ( in_array( $field['display'], array( 'table', 'row' ), true ) ? esc_attr( $field['display'] ) : 'block' ) . '" id="' . esc_attr( $id ) . '">';
		ESCF_Form::render_fields( $field['sub_fields'], is_array( $value ) ? $value : array(), array(), $name );
		echo '</div>';
	}

	public function sanitize( $value, $field ) {
		return $this->clean_row( $field['sub_fields'], $value );
	}

	public function is_empty( $value ) {
		return ! is_array( $value );
	}

	public function validate( $value, $field ) {
		$result = ESCF_Form::process( $field['sub_fields'], $value );

		return $result['errors'] ? $this->join_errors( array_values( $result['errors'] ) ) : true;
	}

	public function format_value( $value, $field ) {
		return $this->format_row( $field['sub_fields'], is_array( $value ) ? $value : array() );
	}
}
