<?php
defined( 'ABSPATH' ) || exit;

/**
 * Stores a media library attachment ID. Preview and picker live in admin.js.
 */
class ESCF_Field_Image extends ESCF_Field {

	public $type  = 'image';
	public $label = 'Image';
	public $category    = 'content';
	public $icon        = 'dashicons-format-image';
	public $description = 'One image from the media library';

	protected $kind = 'image';

	public function settings() {
		return array( 'return_format', 'library', 'mime_types', 'min_size', 'max_size', 'min_width', 'max_width', 'min_height', 'max_height', 'preview_size' );
	}

	public function formats() {
		return array(
			'id'    => __( 'ID', 'easysecure-custom-fields' ),
			'url'   => __( 'URL', 'easysecure-custom-fields' ),
			'array' => __( 'Array (id, url, title, alt, size ...)', 'easysecure-custom-fields' ),
		);
	}

	/**
	 * One attachment in the shape a return format asks for.
	 *
	 * @param int    $id     Attachment ID.
	 * @param string $format id|url|array.
	 * @return int|string|array
	 */
	public static function shape_attachment( $id, $format ) {
		$id = (int) $id;

		if ( 'id' === $format ) {
			return $id;
		}

		$url = wp_get_attachment_url( $id );

		if ( 'url' === $format ) {
			return $url ? $url : '';
		}

		$meta = wp_get_attachment_metadata( $id );

		return array(
			'id'        => $id,
			'url'       => $url ? $url : '',
			'title'     => get_the_title( $id ),
			'alt'       => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
			'caption'   => (string) wp_get_attachment_caption( $id ),
			'filename'  => $url ? wp_basename( $url ) : '',
			'mime_type' => (string) get_post_mime_type( $id ),
			'width'     => is_array( $meta ) && isset( $meta['width'] ) ? (int) $meta['width'] : 0,
			'height'    => is_array( $meta ) && isset( $meta['height'] ) ? (int) $meta['height'] : 0,
		);
	}

	public function render( $field, $value, $name, $id ) {
		$attachment = (int) $value;

		printf(
			'<div class="escf-media%1$s escf-preview-%9$s" data-kind="%2$s" data-limits="%10$s" data-preview="%9$s"><input type="hidden" id="%3$s" name="%4$s" value="%5$d" /><div class="escf-media-preview">%6$s</div><button type="button" class="button escf-media-select">%7$s</button> <button type="button" class="button-link escf-media-remove">%8$s</button></div>',
			$attachment ? ' has-value' : '',
			esc_attr( $this->kind ),
			esc_attr( $id ),
			esc_attr( $name ),
			(int) $attachment,
			$attachment ? $this->preview( $attachment, $field ) : '', // phpcs:ignore WordPress.Security.EscapeOutput
			esc_html( $this->button_label() ),
			esc_html__( 'Remove', 'easysecure-custom-fields' ),
			esc_attr( $field['preview_size'] ),
			esc_attr( wp_json_encode( self::limits_for_script( $field, 'image' === $this->kind ) ) )
		);
	}

	/**
	 * The limits the media picker needs, as plain data for the browser.
	 *
	 * @param array $field Field.
	 * @param bool  $image Whether the field takes images only.
	 * @return array
	 */
	public static function limits_for_script( array $field, $image ) {
		return array(
			'library'  => $field['library'],
			'types'    => self::picker_types( $field, $image ),
			'ext'      => self::extensions( $field ),
			'minSize'  => '' === $field['min_size'] ? 0 : (float) $field['min_size'],
			'maxSize'  => '' === $field['max_size'] ? 0 : (float) $field['max_size'],
			'minWidth' => (int) $field['min_width'],
			'maxWidth' => (int) $field['max_width'],
			'minHeight' => (int) $field['min_height'],
			'maxHeight' => (int) $field['max_height'],
		);
	}

	/**
	 * Allowed extensions with their usual twins (jpg and jpeg).
	 *
	 * @return string[]
	 */
	public static function extensions( array $field ) {
		$out = array();

		foreach ( $field['mime_types'] as $ext ) {
			$out[] = $ext;

			if ( 'jpg' === $ext ) {
				$out[] = 'jpeg';
			} elseif ( 'jpeg' === $ext ) {
				$out[] = 'jpg';
			}
		}

		return array_values( array_unique( $out ) );
	}

	/**
	 * Mime types for the media picker's filter: those of the allowed extensions, or "image".
	 *
	 * @return string[]
	 */
	private static function picker_types( array $field, $image ) {
		$exts = self::extensions( $field );

		if ( ! $exts ) {
			return $image ? array( 'image' ) : array();
		}

		$types = array();

		foreach ( wp_get_mime_types() as $pattern => $mime ) {
			foreach ( explode( '|', $pattern ) as $ext ) {
				if ( in_array( $ext, $exts, true ) ) {
					$types[] = $mime;
				}
			}
		}

		return array_values( array_unique( $types ) );
	}

	/**
	 * Whether an attachment is inside a field's file type, size and dimension limits.
	 *
	 * Facts that cannot be read (no file on disk, no stored dimensions) pass, so a missing
	 * value never blocks a save by itself.
	 *
	 * @param int   $id    Attachment ID.
	 * @param array $field Field.
	 * @return true|string True, or a message saying which limit failed (without the field label).
	 */
	public static function check_limits( $id, array $field ) {
		$exts = self::extensions( $field );

		// Most fields have no limits; don't touch the file or its metadata for them.
		if ( ! $exts && '' === $field['min_size'] && '' === $field['max_size'] && '' === $field['min_width'] && '' === $field['max_width'] && '' === $field['min_height'] && '' === $field['max_height'] ) {
			return true;
		}

		$file = get_attached_file( $id );
		$name = $file ? wp_basename( $file ) : '';

		if ( $exts ) {
			$ext = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );

			if ( ! in_array( $ext, $exts, true ) ) {
				/* translators: 1: file name, 2: allowed extensions */
				return sprintf( __( '%1$s is not an allowed file type (allowed: %2$s).', 'easysecure-custom-fields' ), $name, implode( ', ', $field['mime_types'] ) );
			}
		}

		if ( $file && ( '' !== $field['min_size'] || '' !== $field['max_size'] ) && is_readable( $file ) ) {
			$mb = filesize( $file ) / 1048576;

			if ( '' !== $field['min_size'] && $mb < $field['min_size'] ) {
				/* translators: 1: file name, 2: smallest size in MB */
				return sprintf( __( '%1$s is too small (at least %2$s MB).', 'easysecure-custom-fields' ), $name, $field['min_size'] );
			}

			if ( '' !== $field['max_size'] && $mb > $field['max_size'] ) {
				/* translators: 1: file name, 2: largest size in MB */
				return sprintf( __( '%1$s is too large (at most %2$s MB).', 'easysecure-custom-fields' ), $name, $field['max_size'] );
			}
		}

		$meta   = wp_get_attachment_metadata( $id );
		$width  = is_array( $meta ) && isset( $meta['width'] ) ? (int) $meta['width'] : 0;
		$height = is_array( $meta ) && isset( $meta['height'] ) ? (int) $meta['height'] : 0;

		$checks = array(
			/* translators: 1: file name, 2: minimum width in pixels */
			array( $width, 'min_width', -1, __( '%1$s is too narrow (at least %2$d px wide).', 'easysecure-custom-fields' ) ),
			/* translators: 1: file name, 2: maximum width in pixels */
			array( $width, 'max_width', 1, __( '%1$s is too wide (at most %2$d px wide).', 'easysecure-custom-fields' ) ),
			/* translators: 1: file name, 2: minimum height in pixels */
			array( $height, 'min_height', -1, __( '%1$s is too short (at least %2$d px tall).', 'easysecure-custom-fields' ) ),
			/* translators: 1: file name, 2: maximum height in pixels */
			array( $height, 'max_height', 1, __( '%1$s is too tall (at most %2$d px tall).', 'easysecure-custom-fields' ) ),
		);

		foreach ( $checks as $check ) {
			list( $actual, $key, $direction, $message ) = $check;

			if ( $actual && '' !== $field[ $key ] && ( $direction < 0 ? $actual < $field[ $key ] : $actual > $field[ $key ] ) ) {
				return sprintf( $message, $name, $field[ $key ] );
			}
		}

		return true;
	}

	public function validate( $value, $field ) {
		$result = self::check_limits( (int) $value, $field );

		return true === $result ? true : $field['label'] . ': ' . $result;
	}

	protected function preview( $attachment, $field = null ) {
		$size = $field && 'full' === $field['preview_size'] ? 'full' : ( $field ? $field['preview_size'] : 'thumbnail' );

		return wp_get_attachment_image( $attachment, $size );
	}

	protected function button_label() {
		return __( 'Select image', 'easysecure-custom-fields' );
	}

	protected function is_valid_attachment( $id ) {
		return 'attachment' === get_post_type( $id ) && wp_attachment_is_image( $id );
	}

	public function sanitize( $value, $field ) {
		$id = absint( $this->scalar( $value ) );

		return $id && $this->is_valid_attachment( $id ) ? $id : 0;
	}

	public function is_empty( $value ) {
		return empty( $value );
	}

	public function format_value( $value, $field ) {
		if ( ! $value ) {
			return '';
		}

		return self::shape_attachment( $value, self::$for_rest ? 'id' : $this->chosen_format( $field ) );
	}

	public function output( $value, $field ) {
		return $value ? wp_get_attachment_image( (int) $value, 'medium' ) : '';
	}
}

class ESCF_Field_File extends ESCF_Field_Image {

	public $type  = 'file';
	public $label = 'File';
	public $category    = 'content';
	public $icon        = 'dashicons-media-default';
	public $description = 'One file from the media library';

	protected $kind = 'file';

	public function settings() {
		return array( 'return_format', 'library', 'mime_types', 'min_size', 'max_size' );
	}

	protected function preview( $attachment, $field = null ) {
		$url = wp_get_attachment_url( $attachment );

		return $url ? '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( wp_basename( $url ) ) . '</a>' : '';
	}

	protected function button_label() {
		return __( 'Select file', 'easysecure-custom-fields' );
	}

	protected function is_valid_attachment( $id ) {
		return 'attachment' === get_post_type( $id );
	}

	public function output( $value, $field ) {
		return $value ? $this->preview( (int) $value ) : '';
	}
}
