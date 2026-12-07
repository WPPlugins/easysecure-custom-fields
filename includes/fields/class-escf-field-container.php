<?php
defined( 'ABSPATH' ) || exit;

/**
 * Fields that hold other fields: repeater, flexible content and clone, plus
 * the gallery.
 *
 * Values are stored as one array in a single meta key (or option), each row an
 * array of sub field values, so they stay readable without this plugin. The
 * trade-off is that sub fields can't be searched with meta_query.
 *
 * Rows are keyed in the form (`escf[team][r0][name]`) rather than numbered, so
 * the browser can add, remove and reorder rows without renaming inputs.
 * PHP keeps the keys in the order they were posted, which is the on-screen order.
 */
abstract class ESCF_Field_Rows extends ESCF_Field {

	const MAX_ROWS = 500;

	public function settings() {
		return array( 'min', 'max', 'button_label' );
	}

	public function is_empty( $value ) {
		return ! is_array( $value ) || array() === $value;
	}

	/**
	 * Nesting level of an input name: escf[a] is 1, escf[a][r0][b] is 2.
	 */
	protected function depth( $name ) {
		return (int) ( ( substr_count( $name, '[' ) + 1 ) / 2 );
	}

	/**
	 * The placeholder the browser swaps for a fresh row key when it clones a template.
	 */
	protected function token( $name ) {
		return '__ESCFK' . $this->depth( $name ) . '__';
	}

	protected function min_rows( $field ) {
		return '' === $field['min'] ? 0 : max( 0, (int) $field['min'] );
	}

	protected function max_rows( $field ) {
		return '' === $field['max'] ? 0 : max( 0, (int) $field['max'] );
	}

	protected function button_label( $field, $fallback ) {
		return '' !== $field['button_label'] ? $field['button_label'] : $fallback;
	}

	/**
	 * Prints one row. `$layout` is set for flexible content.
	 */
	protected function render_row( array $fields, $key, array $values, $name, ?array $layout = null ) {
		$row_name = $name . '[' . $key . ']';
		$display  = $layout && in_array( $layout['display'], array( 'table', 'row' ), true ) ? ' escf-row--' . $layout['display'] : '';

		printf( '<div class="escf-row%1$s" data-key="%2$s">', esc_attr( $display ), esc_attr( $key ) );
		echo '<div class="escf-row-bar"><span class="escf-row-handle dashicons dashicons-menu" title="' . esc_attr__( 'Drag to reorder', 'easysecure-custom-fields' ) . '"></span>';
		echo '<strong class="escf-row-title"><span class="escf-row-index"></span>' . ( $layout ? ' &middot; ' . esc_html( $layout['label'] ) : '' ) . '</strong>';
		echo '<span class="escf-row-actions"><button type="button" class="button-link escf-row-toggle">' . esc_html__( 'Collapse', 'easysecure-custom-fields' ) . '</button> <button type="button" class="button-link escf-row-remove">' . esc_html__( 'Remove', 'easysecure-custom-fields' ) . '</button></span></div>';
		echo '<div class="escf-row-body">';

		if ( $layout ) {
			printf( '<input type="hidden" name="%s" value="%s" />', esc_attr( $row_name . '[_layout]' ), esc_attr( $layout['key'] ) );
		}

		ESCF_Form::render_fields( $fields, $values, array(), $row_name );
		echo '</div></div>';
	}

	/**
	 * Sanitises one row's posted values.
	 */
	protected function clean_row( array $fields, $row ) {
		$result = ESCF_Form::process( $fields, is_array( $row ) ? $row : array() );

		return $result['values'];
	}

	/**
	 * Validates already-sanitised rows and returns messages prefixed with the row number.
	 *
	 * @param array[] $rows   Rows of values.
	 * @param callable $fields Returns the sub fields for a row.
	 * @return string[]
	 */
	protected function row_errors( array $rows, callable $fields ) {
		$messages = array();

		foreach ( $rows as $index => $row ) {
			$result = ESCF_Form::process( $fields( $row ), $row );

			foreach ( $result['errors'] as $message ) {
				/* translators: 1: row number, 2: validation message */
				$messages[] = sprintf( __( 'Row %1$d: %2$s', 'easysecure-custom-fields' ), $index + 1, $message );
			}
		}

		return $messages;
	}

	/**
	 * Row limits for the browser; only repeaters and flexible content count rows.
	 */
	public function client_rules( $field ) {
		if ( ! in_array( $this->type, array( 'repeater', 'flexible_content' ), true ) ) {
			return array();
		}

		$rules = array();
		$min   = $this->min_rows( $field );
		$max   = $this->max_rows( $field );

		if ( $min ) {
			/* translators: 1: field label, 2: minimum number of rows */
			$rules['minCount'] = array( $min, sprintf( _n( '%1$s needs at least %2$d row.', '%1$s needs at least %2$d rows.', $min, 'easysecure-custom-fields' ), $field['label'], $min ) );
		}

		if ( $max ) {
			/* translators: 1: field label, 2: maximum number of rows */
			$rules['maxCount'] = array( $max, sprintf( _n( '%1$s allows at most %2$d row.', '%1$s allows at most %2$d rows.', $max, 'easysecure-custom-fields' ), $field['label'], $max ) );
		}

		return $rules;
	}

	protected function count_error( $count, $field ) {
		$min = $this->min_rows( $field );
		$max = $this->max_rows( $field );

		if ( $min && $count < $min ) {
			/* translators: 1: field label, 2: minimum number of rows */
			return sprintf( _n( '%1$s needs at least %2$d row.', '%1$s needs at least %2$d rows.', $min, 'easysecure-custom-fields' ), $field['label'], $min );
		}

		if ( $max && $count > $max ) {
			/* translators: 1: field label, 2: maximum number of rows */
			return sprintf( _n( '%1$s allows at most %2$d row.', '%1$s allows at most %2$d rows.', $max, 'easysecure-custom-fields' ), $field['label'], $max );
		}

		return '';
	}

	protected function join_errors( array $messages ) {
		if ( count( $messages ) > 5 ) {
			$messages   = array_slice( $messages, 0, 5 );
			$messages[] = '…';
		}

		return implode( ' ', $messages );
	}

	/**
	 * Formats the values of one row with each sub field's own format_value().
	 */
	protected function format_row( array $fields, array $row ) {
		$out = array();

		foreach ( $fields as $sub ) {
			$type = ESCF_Registry::get_type( $sub['type'] );

			if ( $type ) {
				$out[ $sub['name'] ] = $type->format_value( array_key_exists( $sub['name'], $row ) ? $row[ $sub['name'] ] : $sub['default'], $sub );
			}
		}

		return $out;
	}

	public function output( $value, $field ) {
		return ''; // Rows have no single HTML form; loop over escf_get_field() in the template.
	}
}

class ESCF_Field_Repeater extends ESCF_Field_Rows {

	public $type  = 'repeater';
	public $label = 'Repeater';
	public $category    = 'layout';
	public $icon        = 'dashicons-controls-repeat';
	public $description = 'A list of rows that share the same fields';

	public function settings() {
		return array( 'min', 'max', 'button_label', 'display', 'collapsed', 'pagination', 'rows_per_page', 'sub_fields' );
	}

	public function render( $field, $value, $name, $id ) {
		$rows = is_array( $value ) ? array_values( $value ) : array();

		while ( count( $rows ) < $this->min_rows( $field ) ) {
			$rows[] = array();
		}

		printf(
			'<div class="escf-rows-field escf-repeater escf-display-%5$s" id="%1$s" data-depth="%2$d" data-min="%3$d" data-max="%4$d"%6$s><div class="escf-rows">',
			esc_attr( $id ),
			(int) $this->depth( $name ),
			(int) $this->min_rows( $field ),
			(int) $this->max_rows( $field ),
			in_array( $field['display'], array( 'table', 'row' ), true ) ? esc_attr( $field['display'] ) : 'block',
			( '' !== $field['collapsed'] ? ' data-collapsed="' . esc_attr( $field['collapsed'] ) . '"' : '' ) . ( $field['pagination'] ? ' data-per-page="' . (int) $field['rows_per_page'] . '"' : '' ) // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
		);

		foreach ( $rows as $index => $row ) {
			$this->render_row( $field['sub_fields'], 'r' . $index, is_array( $row ) ? $row : array(), $name );
		}

		echo '</div><template class="escf-row-template">';
		$this->render_row( $field['sub_fields'], $this->token( $name ), array(), $name );
		echo '</template><p class="escf-rows-footer"><button type="button" class="button escf-add-row">' . esc_html( $this->button_label( $field, __( 'Add row', 'easysecure-custom-fields' ) ) ) . '</button></p></div>';
	}

	public function sanitize( $value, $field ) {
		$rows = array();

		foreach ( is_array( $value ) ? $value : array() as $row ) {
			if ( count( $rows ) >= self::MAX_ROWS ) {
				break;
			}

			if ( is_array( $row ) ) {
				$rows[] = $this->clean_row( $field['sub_fields'], $row );
			}
		}

		return $rows;
	}

	public function validate( $value, $field ) {
		$messages = array();
		$count    = $this->count_error( count( $value ), $field );

		if ( '' !== $count ) {
			$messages[] = $count;
		}

		$messages = array_merge(
			$messages,
			$this->row_errors(
				$value,
				function () use ( $field ) {
					return $field['sub_fields'];
				}
			)
		);

		return $messages ? $this->join_errors( $messages ) : true;
	}

	public function format_value( $value, $field ) {
		$rows = array();

		foreach ( is_array( $value ) ? $value : array() as $row ) {
			$rows[] = $this->format_row( $field['sub_fields'], is_array( $row ) ? $row : array() );
		}

		return $rows;
	}
}

class ESCF_Field_Flexible extends ESCF_Field_Rows {

	public $type  = 'flexible_content';
	public $label = 'Flexible Content';
	public $category    = 'layout';
	public $icon        = 'dashicons-layout';
	public $description = 'Rows that can each use a different layout';

	public function settings() {
		return array( 'min', 'max', 'button_label', 'layouts' );
	}

	private function layout( $field, $key ) {
		foreach ( $field['layouts'] as $layout ) {
			if ( $layout['key'] === $key ) {
				return $layout;
			}
		}

		return null;
	}

	public function render( $field, $value, $name, $id ) {
		$rows = is_array( $value ) ? array_values( $value ) : array();

		printf(
			'<div class="escf-rows-field escf-flexible" id="%1$s" data-depth="%2$d" data-min="%3$d" data-max="%4$d"><div class="escf-rows">',
			esc_attr( $id ),
			(int) $this->depth( $name ),
			(int) $this->min_rows( $field ),
			(int) $this->max_rows( $field )
		);

		foreach ( $rows as $index => $row ) {
			$layout = is_array( $row ) && isset( $row['_layout'] ) ? $this->layout( $field, (string) $row['_layout'] ) : null;

			if ( $layout ) {
				$this->render_row( $layout['sub_fields'], 'r' . $index, $row, $name, $layout );
			}
		}

		echo '</div>';

		foreach ( $field['layouts'] as $layout ) {
			printf( '<template class="escf-row-template" data-layout="%1$s" data-max="%2$d">', esc_attr( $layout['key'] ), (int) $layout['max'] );
			$this->render_row( $layout['sub_fields'], $this->token( $name ), array(), $name, $layout );
			echo '</template>';
		}

		echo '<p class="escf-rows-footer">';

		if ( count( $field['layouts'] ) > 1 ) {
			echo '<select class="escf-layout-select">';

			foreach ( $field['layouts'] as $layout ) {
				printf( '<option value="%s">%s</option>', esc_attr( $layout['key'] ), esc_html( $layout['label'] ) );
			}

			echo '</select> ';
		} elseif ( $field['layouts'] ) {
			printf( '<input type="hidden" class="escf-layout-select" value="%s" />', esc_attr( $field['layouts'][0]['key'] ) );
		}

		echo '<button type="button" class="button escf-add-row">' . esc_html( $this->button_label( $field, __( 'Add row', 'easysecure-custom-fields' ) ) ) . '</button></p></div>';
	}

	public function sanitize( $value, $field ) {
		$rows = array();

		foreach ( is_array( $value ) ? $value : array() as $row ) {
			if ( count( $rows ) >= self::MAX_ROWS ) {
				break;
			}

			$layout = is_array( $row ) && isset( $row['_layout'] ) && is_scalar( $row['_layout'] ) ? $this->layout( $field, (string) $row['_layout'] ) : null;

			if ( $layout ) {
				$rows[] = array( '_layout' => $layout['key'] ) + $this->clean_row( $layout['sub_fields'], $row );
			}
		}

		return $rows;
	}

	public function validate( $value, $field ) {
		$messages = array();
		$count    = $this->count_error( count( $value ), $field );

		if ( '' !== $count ) {
			$messages[] = $count;
		}

		$messages = array_merge(
			$messages,
			$this->row_errors(
				$value,
				function ( $row ) use ( $field ) {
					$layout = $this->layout( $field, $row['_layout'] );

					return $layout ? $layout['sub_fields'] : array();
				}
			)
		);

		// Each layout can have its own minimum and maximum number of rows.
		foreach ( $field['layouts'] as $layout ) {
			$used = count( array_filter( $value, function ( $row ) use ( $layout ) {
				return isset( $row['_layout'] ) && $row['_layout'] === $layout['key'];
			} ) );

			if ( $layout['min'] && $used < $layout['min'] ) {
				/* translators: 1: layout label, 2: minimum number of rows */
				$messages[] = sprintf( _n( 'The "%1$s" layout needs at least %2$d row.', 'The "%1$s" layout needs at least %2$d rows.', $layout['min'], 'easysecure-custom-fields' ), $layout['label'], $layout['min'] );
			}

			if ( $layout['max'] && $used > $layout['max'] ) {
				/* translators: 1: layout label, 2: maximum number of rows */
				$messages[] = sprintf( _n( 'The "%1$s" layout allows at most %2$d row.', 'The "%1$s" layout allows at most %2$d rows.', $layout['max'], 'easysecure-custom-fields' ), $layout['label'], $layout['max'] );
			}
		}

		return $messages ? $this->join_errors( $messages ) : true;
	}

	public function format_value( $value, $field ) {
		$rows = array();

		foreach ( is_array( $value ) ? $value : array() as $row ) {
			$layout = is_array( $row ) && isset( $row['_layout'] ) ? $this->layout( $field, (string) $row['_layout'] ) : null;

			if ( $layout ) {
				$rows[] = array( '_layout' => $layout['key'] ) + $this->format_row( $layout['sub_fields'], $row );
			}
		}

		return $rows;
	}
}

/**
 * A list of image attachment IDs, picked and sorted in the browser.
 */
class ESCF_Field_Gallery extends ESCF_Field_Rows {

	public $type  = 'gallery';
	public $label = 'Gallery';
	public $category    = 'content';
	public $icon        = 'dashicons-format-gallery';
	public $description = 'Several images, sortable';

	public function settings() {
		return array( 'min', 'max', 'return_format', 'insert', 'library', 'mime_types', 'min_size', 'max_size', 'min_width', 'max_width', 'min_height', 'max_height', 'preview_size' );
	}

	public function formats() {
		return array(
			'id'    => __( 'Array of IDs', 'easysecure-custom-fields' ),
			'url'   => __( 'Array of URLs', 'easysecure-custom-fields' ),
			'array' => __( 'Array of image arrays', 'easysecure-custom-fields' ),
		);
	}

	public function render( $field, $value, $name, $id ) {
		$ids = $this->clean_ids( $value );

		printf(
			'<div class="escf-gallery" id="%1$s" data-name="%2$s" data-min="%3$d" data-max="%4$d" data-insert="%5$s" data-preview="%6$s" data-limits="%7$s">',
			esc_attr( $id ),
			esc_attr( $name ),
			(int) $this->min_rows( $field ),
			(int) $this->max_rows( $field ),
			esc_attr( $field['insert'] ),
			esc_attr( $field['preview_size'] ),
			esc_attr( wp_json_encode( ESCF_Field_Image::limits_for_script( $field, true ) ) )
		);
		printf( '<input type="hidden" name="%s[]" value="" /><ul class="escf-gallery-items">', esc_attr( $name ) );

		foreach ( $ids as $attachment ) {
			printf(
				'<li class="escf-gallery-item">%1$s<input type="hidden" name="%2$s[]" value="%3$d" /><button type="button" class="escf-gallery-remove" aria-label="%4$s">&times;</button></li>',
				wp_get_attachment_image( $attachment, $field['preview_size'] ), // phpcs:ignore WordPress.Security.EscapeOutput
				esc_attr( $name ),
				(int) $attachment,
				esc_attr__( 'Remove', 'easysecure-custom-fields' )
			);
		}

		echo '</ul><button type="button" class="button escf-gallery-add">' . esc_html__( 'Add images', 'easysecure-custom-fields' ) . '</button></div>';
	}

	private function clean_ids( $value ) {
		$ids = array();

		foreach ( is_array( $value ) ? $value : array() as $item ) {
			$attachment = absint( $this->scalar( $item ) );

			if ( $attachment && ! in_array( $attachment, $ids, true ) && 'attachment' === get_post_type( $attachment ) && wp_attachment_is_image( $attachment ) ) {
				$ids[] = $attachment;
			}

			if ( count( $ids ) >= self::MAX_ROWS ) {
				break;
			}
		}

		return $ids;
	}

	public function sanitize( $value, $field ) {
		return $this->clean_ids( $value );
	}

	public function client_rules( $field ) {
		$rules = array();
		$min   = $this->min_rows( $field );
		$max   = $this->max_rows( $field );

		if ( $min ) {
			/* translators: 1: field label, 2: minimum number of images */
			$rules['minCount'] = array( $min, sprintf( _n( '%1$s needs at least %2$d image.', '%1$s needs at least %2$d images.', $min, 'easysecure-custom-fields' ), $field['label'], $min ) );
		}

		if ( $max ) {
			/* translators: 1: field label, 2: maximum number of images */
			$rules['maxCount'] = array( $max, sprintf( _n( '%1$s allows at most %2$d image.', '%1$s allows at most %2$d images.', $max, 'easysecure-custom-fields' ), $field['label'], $max ) );
		}

		return $rules;
	}

	public function validate( $value, $field ) {
		$min = $this->min_rows( $field );
		$max = $this->max_rows( $field );

		if ( $min && count( $value ) < $min ) {
			/* translators: 1: field label, 2: minimum number of images */
			return sprintf( _n( '%1$s needs at least %2$d image.', '%1$s needs at least %2$d images.', $min, 'easysecure-custom-fields' ), $field['label'], $min );
		}

		if ( $max && count( $value ) > $max ) {
			/* translators: 1: field label, 2: maximum number of images */
			return sprintf( _n( '%1$s allows at most %2$d image.', '%1$s allows at most %2$d images.', $max, 'easysecure-custom-fields' ), $field['label'], $max );
		}

		foreach ( $value as $attachment ) {
			$result = ESCF_Field_Image::check_limits( (int) $attachment, $field );

			if ( true !== $result ) {
				return $field['label'] . ': ' . $result;
			}
		}

		return true;
	}

	public function format_value( $value, $field ) {
		$format = self::$for_rest ? 'id' : $this->chosen_format( $field );

		return array_map(
			function ( $id ) use ( $format ) {
				return ESCF_Field_Image::shape_attachment( $id, $format );
			},
			array_map( 'intval', is_array( $value ) ? $value : array() )
		);
	}

	public function output( $value, $field ) {
		$html = '';

		foreach ( $this->clean_ids( $value ) as $attachment ) {
			$html .= '<div class="escf-gallery-image">' . wp_get_attachment_image( $attachment, 'medium' ) . '</div>';
		}

		return $html;
	}
}

/**
 * Re-uses another field group's fields as one nested block. The values are
 * stored under this field's name, as an array keyed by the cloned field names.
 */
class ESCF_Field_Clone extends ESCF_Field_Rows {

	public $type  = 'clone';
	public $label = 'Clone';
	public $category    = 'layout';
	public $icon        = 'dashicons-images-alt2';
	public $description = 'Re-use another field group';

	/** @var int Guards against groups that clone each other. */
	private static $depth = 0;

	public function settings() {
		return array( 'clone_group', 'clone_fields', 'display', 'clone_layout', 'prefix_label', 'prefix_name' );
	}

	public function fields_of( $field ) {
		$group = '' !== $field['clone_group'] ? ESCF_Registry::get_group( $field['clone_group'] ) : null;

		if ( ! $group ) {
			return null;
		}

		if ( ! $field['clone_fields'] ) {
			return $group['fields'];
		}

		return array_values( array_filter( $group['fields'], function ( $f ) use ( $field ) {
			return in_array( $f['name'], $field['clone_fields'], true );
		} ) );
	}

	public function render( $field, $value, $name, $id ) {
		$fields = $this->fields_of( $field );

		if ( null === $fields ) {
			echo '<p class="description">' . esc_html__( 'The field group this clones no longer exists.', 'easysecure-custom-fields' ) . '</p>';
			return;
		}

		if ( self::$depth >= ESCF_Registry::MAX_DEPTH ) {
			return;
		}

		self::$depth++;
		echo '<div class="escf-clone escf-clone--' . esc_attr( $field['clone_layout'] ) . '" id="' . esc_attr( $id ) . '">';
		ESCF_Form::render_fields( $fields, is_array( $value ) ? $value : array(), array(), $name, 'row' === $field['clone_layout'] ? array( 'label_placement' => 'left' ) : array() );
		echo '</div>';
		self::$depth--;
	}

	public function sanitize( $value, $field ) {
		$fields = $this->fields_of( $field );

		if ( null === $fields || self::$depth >= ESCF_Registry::MAX_DEPTH ) {
			return array();
		}

		self::$depth++;
		$clean = $this->clean_row( $fields, $value );
		self::$depth--;

		return $clean;
	}

	public function validate( $value, $field ) {
		$fields = $this->fields_of( $field );

		if ( null === $fields || self::$depth >= ESCF_Registry::MAX_DEPTH ) {
			return true;
		}

		self::$depth++;
		$result = ESCF_Form::process( $fields, $value );
		self::$depth--;

		return $result['errors'] ? $this->join_errors( array_values( $result['errors'] ) ) : true;
	}

	public function format_value( $value, $field ) {
		$fields = $this->fields_of( $field );

		if ( null === $fields || self::$depth >= ESCF_Registry::MAX_DEPTH ) {
			return array();
		}

		self::$depth++;
		$out = $this->format_row( $fields, is_array( $value ) ? $value : array() );
		self::$depth--;

		return $out;
	}
}
