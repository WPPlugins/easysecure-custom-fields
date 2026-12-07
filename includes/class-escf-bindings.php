<?php
defined( 'ABSPATH' ) || exit;

/**
 * Block Bindings: lets a core block (paragraph, heading, image, button) show the value of a field.
 *
 * Only fields with "Allow access in Block Bindings" switched on can be read, so a binding can never
 * reach into a field the author did not offer. In the block editor's code view, or in a block
 * pattern, a block is bound like this:
 *
 *   <!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"easysecure-custom-fields/field","args":{"key":"tagline"}}}}} -->
 *
 * `key` is the field name; `post_id` is optional and defaults to the post being shown. Needs WordPress 6.5 or later.
 */
final class ESCF_Bindings {

	const SOURCE = 'easysecure-custom-fields/field';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ), 21 );
	}

	public static function register() {
		if ( ! function_exists( 'register_block_bindings_source' ) || ( function_exists( 'get_block_bindings_source' ) && get_block_bindings_source( self::SOURCE ) ) ) {
			return;
		}

		register_block_bindings_source(
			self::SOURCE,
			array(
				'label'              => __( 'EasySecure Custom Fields', 'easysecure-custom-fields' ),
				'get_value_callback' => array( __CLASS__, 'get_value' ),
				'uses_context'       => array( 'postId', 'postType' ),
			)
		);
	}

	/**
	 * The field a binding asks for, if it applies to the post and its author allowed bindings.
	 *
	 * @return array|null Normalised field.
	 */
	private static function allowed_field( $name, $post_id ) {
		$ref = ESCF_API::resolve( (int) $post_id );

		if ( '' === $name || ! $ref ) {
			return null;
		}

		foreach ( ESCF_API::groups_for( $ref ) as $group ) {
			foreach ( $group['fields'] as $field ) {
				if ( $field['name'] === $name ) {
					return ! empty( $field['allow_binding'] ) ? $field : null;
				}
			}
		}

		return null;
	}

	/**
	 * The value a bound attribute gets.
	 *
	 * @param array         $args      The binding's arguments: key, and optionally post_id.
	 * @param WP_Block|null $block     The block being rendered.
	 * @param string        $attribute The block attribute being filled: content, url, alt ...
	 * @return string|null Null leaves the block as it was written.
	 */
	public static function get_value( $args, $block = null, $attribute = 'content' ) {
		$args    = is_array( $args ) ? $args : array();
		$name    = ESCF_Registry::clean_key( isset( $args['key'] ) && is_scalar( $args['key'] ) ? (string) $args['key'] : '' );
		$post_id = isset( $args['post_id'] ) ? absint( $args['post_id'] ) : 0;

		if ( ! $post_id && $block instanceof WP_Block && ! empty( $block->context['postId'] ) ) {
			$post_id = absint( $block->context['postId'] );
		}

		if ( ! $post_id ) {
			$post_id = (int) get_the_ID();
		}

		$post = $post_id ? get_post( $post_id ) : null;

		// Never hand out a field of a post the visitor could not read.
		if ( ! $post || post_password_required( $post ) || ( ! is_post_publicly_viewable( $post ) && ! current_user_can( 'read_post', $post_id ) ) ) {
			return null;
		}

		$field = self::allowed_field( $name, $post_id );
		$type  = $field ? ESCF_Registry::get_type( $field['type'] ) : null;

		if ( ! $type ) {
			return null;
		}

		$raw = ESCF_API::get_raw( $name, ESCF_API::resolve( $post_id ), $field );

		return self::text_for( $raw, $field, $type, (string) $attribute );
	}

	/**
	 * A field value as the plain text (or address) a block attribute takes.
	 *
	 * @param mixed    $raw       Stored value.
	 * @param array    $field     Field.
	 * @param ESCF_Field $type      Its type.
	 * @param string   $attribute Block attribute.
	 */
	public static function text_for( $raw, array $field, ESCF_Field $type, $attribute ) {
		switch ( $field['type'] ) {
			case 'image':
			case 'file':
				$id = (int) $raw;

				if ( ! $id || 'attachment' !== get_post_type( $id ) ) {
					return null;
				}

				if ( 'alt' === $attribute ) {
					return (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
				}

				if ( 'title' === $attribute ) {
					return get_the_title( $id );
				}

				$url = wp_get_attachment_url( $id );

				return $url ? $url : null;

			case 'link':
				$link = is_array( $raw ) ? $raw : array();

				if ( in_array( $attribute, array( 'url', 'href' ), true ) ) {
					return isset( $link['url'] ) ? esc_url_raw( (string) $link['url'] ) : null;
				}

				if ( 'linkTarget' === $attribute ) {
					return ! empty( $link['target'] ) ? (string) $link['target'] : null;
				}

				return isset( $link['title'] ) ? self::for_attribute( (string) $link['title'], $attribute, true ) : null;

			case 'wysiwyg':
				return 'content' === $attribute ? wp_kses_post( (string) $raw ) : wp_strip_all_tags( (string) $raw );
		}

		if ( is_array( $raw ) && ! in_array( $field['type'], array( 'checkbox' ), true ) ) {
			return null; // Rows, groups and lists of items have no single value to show.
		}

		if ( in_array( $field['type'], array( 'repeater', 'flexible_content', 'gallery', 'group', 'clone', 'post_object', 'page_link', 'relationship', 'taxonomy', 'user', 'google_map' ), true ) ) {
			return null;
		}

		// output() is escaped HTML for a template: take the words back out of it.
		$text = html_entity_decode( wp_strip_all_tags( $type->output( $raw, $field ) ), ENT_QUOTES, 'UTF-8' );

		if ( '' === $text && ! in_array( $field['type'], array( 'true_false' ), true ) ) {
			return null;
		}

		return self::for_attribute( $text, $attribute, true );
	}

	/**
	 * Plain text, escaped when it goes into a block's rich text.
	 */
	private static function for_attribute( $text, $attribute, $plain ) {
		// content, a button's text and a caption are rich text (HTML); WordPress escapes the other attributes itself.
		return $plain && in_array( $attribute, array( 'content', 'text', 'caption' ), true ) ? esc_html( $text ) : $text;
	}
}
