<?php
defined( 'ABSPATH' ) || exit;

/**
 * Registers a field group. Call it on the `escf/init` or `init` action.
 *
 * @param array $group Field group definition, see README.md.
 * @return bool
 */
function escf_register_field_group( array $group ) {
	return ESCF_Registry::register_group( $group, 'code' );
}

/**
 * Registers an options page. Call it on the `escf/init` or `init` action.
 *
 * @param array $args slug, title, menu_title, capability, parent, icon, position.
 * @return bool
 */
function escf_register_options_page( array $args ) {
	return ESCF_Registry::register_options_page( $args );
}

/**
 * Registers a Gutenberg block whose fields come from field groups.
 *
 * The block is named easysecure-custom-fields/{slug}. Give a field group the location rule
 * "Block is equal to easysecure-custom-fields/{slug}" to add its fields. Takes slug, title,
 * description, icon, category, keywords and an optional
 * `render_callback( $fields, $block, $is_preview )`. Call it on `escf/init` or `init`.
 *
 * @param array $args Block definition.
 * @return bool
 */
function escf_register_block( array $args ) {
	return ESCF_Blocks::register( $args );
}

/**
 * Returns a field value.
 *
 * @param string $name    Field name.
 * @param mixed  $post_id Post ID, WP_Post, WP_User, WP_Term, 'user_5', 'term_12', 'option', or omitted for the current post.
 * @param bool   $format  False to get the value as stored, without the field's return format.
 */
function escf_get_field( $name, $post_id = false, $format = true ) {
	return ESCF_API::get( $name, $post_id, $format );
}

/**
 * Prints a field value as escaped HTML.
 */
function escf_the_field( $name, $post_id = false ) {
	ESCF_API::the( $name, $post_id );
}

/**
 * Returns every field value for a post or for 'option', keyed by field name.
 */
function escf_get_fields( $post_id = false ) {
	return ESCF_API::get_all( $post_id );
}

/**
 * Sanitises and saves a field value.
 *
 * @return bool
 */
function escf_update_field( $name, $value, $post_id = false ) {
	return ESCF_API::update( $name, $value, $post_id );
}

/**
 * Returns a field's definition with its value added as 'value'.
 *
 * @param string $name    Field name.
 * @param mixed  $post_id Same as escf_get_field().
 * @param bool   $format  False for the stored value.
 * @return array|false False when no field has that name.
 */
function escf_get_field_object( $name, $post_id = false, $format = true ) {
	return ESCF_API::object( $name, $post_id, $format );
}

/**
 * Returns every field that applies to a post (or 'option', a user, a term) as escf_get_field_object() does, by name.
 */
function escf_get_field_objects( $post_id = false, $format = true ) {
	return ESCF_API::objects( $post_id, $format );
}

/**
 * Removes a field's stored value.
 *
 * @return bool
 */
function escf_delete_field( $name, $post_id = false ) {
	return ESCF_API::delete( $name, $post_id );
}

/**
 * Loops over the rows of a repeater, flexible content, group or clone field.
 *
 *     while ( escf_have_rows( 'team' ) ) {
 *         escf_the_row();
 *         echo esc_html( escf_get_sub_field( 'name' ) );
 *     }
 *
 * Inside a row, escf_have_rows( 'skills' ) loops over that row's own sub field. Use escf_reset_rows() after a break.
 *
 * @param string $selector Field name (or, in a nested loop, the sub field's name).
 * @param mixed  $post_id  Same as escf_get_field(); leave out in a nested loop.
 * @return bool Whether there is another row.
 */
function escf_have_rows( $selector, $post_id = false ) {
	return ESCF_Loop::have_rows( $selector, $post_id );
}

/**
 * Moves to the next row of the open loop and returns its formatted values.
 *
 * @return array|false
 */
function escf_the_row() {
	return ESCF_Loop::the_row();
}

/**
 * A sub field of the current row, formatted. Null outside a loop.
 */
function escf_get_sub_field( $name, $format = true ) {
	return ESCF_Loop::sub_field( $name, $format );
}

/**
 * Prints a sub field of the current row as escaped HTML.
 */
function escf_the_sub_field( $name ) {
	ESCF_Loop::the_sub_field( $name );
}

/**
 * A sub field's definition with the current row's value added as 'value'.
 */
function escf_get_sub_field_object( $name, $format = true ) {
	return ESCF_Loop::sub_field_object( $name, $format );
}

/**
 * The number of the current row, starting at 1 (0 before the first escf_the_row()).
 */
function escf_get_row_index() {
	return ESCF_Loop::row_index();
}

/**
 * The layout key of the current flexible content row, or false.
 */
function escf_get_row_layout() {
	return ESCF_Loop::row_layout();
}

/**
 * Closes any open loops. Call it after leaving a while ( escf_have_rows() ) loop with break.
 */
function escf_reset_rows() {
	ESCF_Loop::reset();
}

/**
 * Adds a row to a repeater or flexible content field. Flexible content rows need a '_layout' key.
 *
 * @return int|false The new row's number (from 1), or false.
 */
function escf_add_row( $selector, array $row, $post_id = false ) {
	return ESCF_API::add_row( $selector, $row, $post_id );
}

/**
 * Changes the values you give in one row (counting from 1) and keeps the rest of it.
 *
 * @return bool
 */
function escf_update_row( $selector, $index, array $row, $post_id = false ) {
	return ESCF_API::update_row( $selector, $index, $row, $post_id );
}

/**
 * Removes one row (counting from 1).
 *
 * @return bool
 */
function escf_delete_row( $selector, $index, $post_id = false ) {
	return ESCF_API::delete_row( $selector, $index, $post_id );
}

/**
 * Registers a field group in code. Same as escf_register_field_group().
 */
function escf_add_local_field_group( array $group ) {
	return escf_register_field_group( $group );
}

/**
 * Field groups, as arrays. With a 'post_id' (or 'user', 'term', 'option' target) only the groups that apply to it.
 *
 * @param array $filter Optional: array( 'post_id' => 12 ).
 * @return array[]
 */
function escf_get_field_groups( array $filter = array() ) {
	if ( isset( $filter['post_id'] ) ) {
		$ref = ESCF_API::resolve( $filter['post_id'] );

		return $ref ? array_values( ESCF_API::groups_for( $ref ) ) : array();
	}

	return array_values( ESCF_Registry::get_groups() );
}

/**
 * [escf_field name="subtitle"] prints a field's value as escaped HTML.
 *
 *   name     Field name (field= also works).
 *   post_id  A post ID, 'user_5', 'term_12' or 'option'. Leave out for the current post.
 *
 * Fields that hold several values (repeaters, galleries, maps) print what their type prints,
 * which can be nothing: use a template for those. Unpublished or password protected posts, and other
 * users' fields, are only shown to people who may already see them.
 */
function escf_shortcode_field( $atts ) {
	$atts = shortcode_atts(
		array(
			'name'    => '',
			'field'   => '',
			'post_id' => '',
		),
		$atts,
		'escf_field'
	);

	$name = '' !== $atts['name'] ? $atts['name'] : $atts['field'];

	if ( '' === $name ) {
		return '';
	}

	$target = '' === $atts['post_id'] || 'current' === $atts['post_id'] ? false : ( ctype_digit( (string) $atts['post_id'] ) ? (int) $atts['post_id'] : $atts['post_id'] );
	$ref    = ESCF_API::resolve( $target );

	if ( ! $ref ) {
		return '';
	}

	if ( 'post' === $ref['kind'] ) {
		$post = get_post( $ref['id'] );

		if ( ! $post || ( ( 'publish' !== $post->post_status || post_password_required( $post ) ) && ! current_user_can( 'read_post', $post->ID ) ) ) {
			return '';
		}
	} elseif ( 'user' === $ref['kind'] && ! current_user_can( 'edit_user', $ref['id'] ) ) {
		return '';
	}

	ob_start();
	ESCF_API::the( $name, $target );

	return wp_kses( ESCF_Html::without_code( ob_get_clean() ), ESCF_Html::allowed( 'field' ) );
}
add_shortcode( 'escf_field', 'escf_shortcode_field' );
