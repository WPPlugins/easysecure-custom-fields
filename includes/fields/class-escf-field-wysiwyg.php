<?php
defined( 'ABSPATH' ) || exit;

class ESCF_Field_Wysiwyg extends ESCF_Field {

	public $type  = 'wysiwyg';
	public $label = 'Rich Text Editor';
	public $category    = 'content';
	public $icon        = 'dashicons-edit';
	public $description = 'Formatted text with the WordPress editor';

	public function settings() {
		return array( 'default', 'rows', 'media_buttons', 'editor_tabs', 'toolbar', 'delay' );
	}

	public function input_id( $field ) {
		return 'escf_editor_' . $field['name'];
	}

	/**
	 * Set while a form is built for a block: the visual editor can't be started inside HTML that was loaded by script.
	 *
	 * @var bool
	 */
	public static $plain = false;

	public function render( $field, $value, $name, $id ) {
		// Inside a repeater, flexible content row, clone or block the editor can't be started on markup added in the browser, so it falls back to a plain box that accepts the same HTML.
		if ( self::$plain || substr_count( $name, '[' ) > 1 ) {
			printf(
				'<textarea id="%1$s" name="%2$s" rows="%3$d" class="widefat">%4$s</textarea>',
				esc_attr( $id ),
				esc_attr( $name ),
				(int) max( 6, (int) $field['rows'] ),
				esc_textarea( $this->scalar( $value ) )
			);
			return;
		}

		// "Start the editor when clicked": a plain box now, the editor on the first click.
		if ( $field['delay'] ) {
			wp_enqueue_editor();

			printf(
				'<div class="escf-editor-delay" data-media="%1$d" data-tabs="%2$s" data-toolbar="%3$s"><textarea id="%4$s" name="%5$s" rows="%6$d" class="widefat escf-editor-lazy">%7$s</textarea><p class="description escf-editor-hint">%8$s</p></div>',
				$field['media_buttons'] ? 1 : 0,
				esc_attr( $field['editor_tabs'] ),
				esc_attr( $field['toolbar'] ),
				esc_attr( $id ),
				esc_attr( $name ),
				(int) max( 8, (int) $field['rows'] ),
				esc_textarea( $this->scalar( $value ) ),
				esc_html__( 'Click in the box to start the visual editor.', 'easysecure-custom-fields' )
			);

			return;
		}

		wp_editor(
			$this->scalar( $value ),
			$id,
			array(
				'textarea_name' => $name,
				'textarea_rows' => max( 8, (int) $field['rows'] ),
				'media_buttons' => $field['media_buttons'],
				'tinymce'       => 'text' !== $field['editor_tabs'],
				'quicktags'     => 'visual' !== $field['editor_tabs'],
				'teeny'         => 'basic' === $field['toolbar'],
			)
		);
	}

	public function sanitize( $value, $field ) {
		return is_string( $value ) ? wp_kses_post( $value ) : '';
	}

	public function is_empty( $value ) {
		$value = $this->scalar( $value );

		return '' === trim( wp_strip_all_tags( $value ) ) && false === stripos( $value, '<img' );
	}

	public function output( $value, $field ) {
		return wpautop( wp_kses_post( $this->scalar( $value ) ) );
	}
}
