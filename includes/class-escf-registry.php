<?php
defined( 'ABSPATH' ) || exit;

/**
 * Holds field types, field groups and options pages, and normalises anything
 * that comes in from code, JSON files or imports.
 */
final class ESCF_Registry {

	const LOCATION_PARAMS = array(
		'post_type', 'page_template', 'post_template', 'post_status', 'post_id', 'page_type', 'page_parent', 'post_category', 'post_format', 'post_taxonomy',
		'attachment', 'comment', 'nav_menu_item', 'current_user', 'user_role', 'options_page', 'user_form', 'edited_user_role', 'taxonomy', 'block',
	);

	/** Things a group can hide from the post edit screen. */
	const HIDE_ITEMS = array( 'editor', 'excerpt', 'discussion', 'comments', 'revisions', 'slug', 'author', 'format', 'page_attributes', 'featured_image', 'categories', 'tags', 'send_trackbacks', 'custom_fields' );
	const OPERATORS       = array( '==', '!=', 'empty', '!empty', 'contains', '!contains', '>', '<', 'matches' );

	/** Types whose value is not one plain thing a block could show. */
	const NOT_BINDABLE = array( 'repeater', 'flexible_content', 'gallery', 'group', 'clone', 'post_object', 'page_link', 'relationship', 'taxonomy', 'user', 'google_map' );
	const MAX_DEPTH       = 3; // A group's fields, their sub fields, and one more level.
	const OPTION_DB       = 'escf_groups_db';
	const OPTION_LEGACY   = 'escf_imported_groups';

	private static $types           = array();
	private static $groups          = array();
	private static $pages           = array();
	private static $external_loaded = false;

	/* Field types ------------------------------------------------------ */

	public static function register_type( ESCF_Field $type ) {
		self::$types[ $type->type ] = $type;
	}

	public static function get_type( $slug ) {
		return isset( self::$types[ $slug ] ) ? self::$types[ $slug ] : null;
	}

	public static function get_types() {
		return self::$types;
	}

	/* Field groups ----------------------------------------------------- */

	/**
	 * Registers a field group. Groups registered from code always win over
	 * JSON files and imports that use the same key.
	 *
	 * @param array  $group  Field group definition.
	 * @param string $source code|json|db.
	 * @return bool Whether the group was accepted.
	 */
	public static function register_group( array $group, $source = 'code' ) {
		$group = self::normalize_group( $group );

		if ( ! $group ) {
			return false;
		}

		$key = $group['key'];

		if ( isset( self::$groups[ $key ] ) && 'code' === self::$groups[ $key ]['source'] && 'code' !== $source ) {
			return false;
		}

		$group['source']    = $source;
		$group['fields']    = self::load_fields( $group['fields'] );
		self::$groups[ $key ] = $group;

		return true;
	}

	/**
	 * Field groups in order number order (ties keep the order they were registered in).
	 *
	 * @param bool $include_inactive Also return groups switched off. Screens and the data API never
	 *                               use those; the admin list and the editor do.
	 * @return array[] Groups by key.
	 */
	public static function get_groups( $include_inactive = false ) {
		if ( did_action( 'init' ) ) {
			self::load_external();
		}

		$out = array();

		foreach ( self::$groups as $key => $group ) {
			if ( ! $include_inactive && ! $group['active'] ) {
				continue;
			}

			$group['fields'] = self::expand_clones( $group['fields'], 1 );
			$out[ $key ]     = $group;
		}

		uasort(
			$out,
			function ( $a, $b ) {
				return $a['menu_order'] <=> $b['menu_order']; // PHP's sort is stable, so equal numbers keep their order.
			}
		);

		return $out;
	}

	/**
	 * Groups as registered, with seamless clones left as clone fields (what an export needs).
	 *
	 * @param bool $include_inactive Also return groups switched off.
	 * @return array[] Groups by key, in order-number order.
	 */
	public static function get_raw_groups( $include_inactive = true ) {
		if ( did_action( 'init' ) ) {
			self::load_external();
		}

		$out = array();

		foreach ( self::$groups as $key => $group ) {
			if ( $include_inactive || $group['active'] ) {
				$out[ $key ] = $group;
			}
		}

		uasort(
			$out,
			function ( $a, $b ) {
				return $a['menu_order'] <=> $b['menu_order'];
			}
		);

		return $out;
	}

	/**
	 * Runs escf/load_field on each field, including sub fields and layouts. A filter that returns
	 * false drops the field.
	 *
	 * @param array[] $fields Normalised fields.
	 * @return array[]
	 */
	private static function load_fields( array $fields ) {
		$out = array();

		foreach ( $fields as $field ) {
			$field = ESCF_Hooks::field( 'escf/load_field', $field );

			if ( ! $field ) {
				continue;
			}

			if ( ! empty( $field['sub_fields'] ) ) {
				$field['sub_fields'] = self::load_fields( $field['sub_fields'] );
			}

			foreach ( $field['layouts'] as $i => $layout ) {
				$field['layouts'][ $i ]['sub_fields'] = self::load_fields( $layout['sub_fields'] );
			}

			$out[] = $field;
		}

		return $out;
	}

	/**
	 * Replaces every "seamless" clone with the fields of the group it clones, so they
	 * behave like fields of the group itself and are stored under their own names.
	 *
	 * @param array[] $fields Normalised fields.
	 * @param int     $level  How many clones deep this list is; stops groups that clone each other.
	 * @return array[]
	 */
	private static function expand_clones( array $fields, $level ) {
		$out = array();

		foreach ( $fields as $field ) {
			if ( 'clone' === $field['type'] && 'seamless' === $field['display'] ) {
				$target = isset( self::$groups[ $field['clone_group'] ] ) ? self::$groups[ $field['clone_group'] ] : null;

				if ( $target && $level <= self::MAX_DEPTH ) {
					$subs = self::expand_clones( $target['fields'], $level + 1 );

					if ( $field['clone_fields'] ) {
						$subs = array_values( array_filter( $subs, function ( $sub ) use ( $field ) {
							return in_array( $sub['name'], $field['clone_fields'], true );
						} ) );
					}
					$map  = array();

					foreach ( $subs as $index => $sub ) {
						$map[ $sub['name'] ] = $field['prefix_name'] ? self::clean_key( $field['name'] . '_' . $sub['name'] ) : $sub['name'];
					}

					foreach ( $subs as $sub ) {
						$sub['name'] = $map[ $sub['name'] ];

						if ( $field['prefix_label'] ) {
							$sub['label'] = $field['label'] . ' ' . $sub['label'];
						}

						// Conditions point at sibling fields by name, so follow any renaming.
						foreach ( $sub['conditional'] as $i => $and_group ) {
							foreach ( $and_group as $j => $rule ) {
								if ( isset( $map[ $rule['field'] ] ) ) {
									$sub['conditional'][ $i ][ $j ]['field'] = $map[ $rule['field'] ];
								}
							}
						}

						$out[] = $sub;
					}
				}

				continue;
			}

			if ( ! empty( $field['sub_fields'] ) ) {
				$field['sub_fields'] = self::expand_clones( $field['sub_fields'], $level );
			}

			foreach ( $field['layouts'] as $i => $layout ) {
				$field['layouts'][ $i ]['sub_fields'] = self::expand_clones( $layout['sub_fields'], $level );
			}

			$out[] = $field;
		}

		// A name can only be used once in a list; the first one wins, as when a group is registered.
		$seen   = array();
		$unique = array();

		foreach ( $out as $field ) {
			if ( ! isset( $seen[ $field['name'] ] ) ) {
				$seen[ $field['name'] ] = true;
				$unique[]               = $field;
			}
		}

		return $unique;
	}

	public static function get_group( $key ) {
		$groups = self::get_groups( true ); // An inactive group can still be edited and cloned.

		return isset( $groups[ $key ] ) ? $groups[ $key ] : null;
	}

	public static function load_external() {
		if ( self::$external_loaded ) {
			return;
		}

		self::$external_loaded = true;

		$paths = apply_filters( 'escf/json_paths', array( ESCF_Local_Json::folder(), ESCF_Local_Json::theme_folder() ) );

		foreach ( (array) $paths as $path ) {
			$files = glob( trailingslashit( $path ) . '*.json' );

			foreach ( $files ? $files : array() as $file ) {
				$data = json_decode( (string) file_get_contents( $file ), true );

				foreach ( self::extract_groups( $data ) as $group ) {
					self::register_group( $group, 'json' );
				}
			}
		}

		foreach ( self::get_db_groups() as $group ) {
			if ( is_array( $group ) ) {
				self::register_group( $group, 'db' );
			}
		}
	}

	/* Groups stored in the database (built in the admin or imported) ---- */

	public static function get_db_groups() {
		$legacy = get_option( self::OPTION_LEGACY, false );

		if ( is_array( $legacy ) ) {
			// 0.1.x stored imports under another option; fold them into the editable store once.
			$current = get_option( self::OPTION_DB, array() );
			update_option( self::OPTION_DB, array_merge( $legacy, is_array( $current ) ? $current : array() ), false );
			delete_option( self::OPTION_LEGACY );
		}

		$groups = get_option( self::OPTION_DB, array() );

		return is_array( $groups ) ? $groups : array();
	}

	/**
	 * @param array    $group    Group to store.
	 * @param int|null $modified Time of the file it was imported from; null for an edit made now.
	 */
	public static function save_db_group( array $group, $modified = null ) {
		if ( empty( $group['key'] ) || ! is_string( $group['key'] ) ) {
			return; // A group without a key would be stored under "" and break the editor.
		}

		$groups                  = self::get_db_groups();
		$groups[ $group['key'] ] = $group;

		update_option( self::OPTION_DB, $groups, false );

		if ( self::$external_loaded ) {
			self::register_group( $group, 'db' );
		}

		if ( class_exists( 'ESCF_Local_Json' ) ) {
			ESCF_Local_Json::after_save( $group, $modified );
		}
	}

	public static function delete_db_group( $key ) {
		$groups = self::get_db_groups();

		if ( ! isset( $groups[ $key ] ) ) {
			return false;
		}

		unset( $groups[ $key ] );
		update_option( self::OPTION_DB, $groups, false );

		if ( isset( self::$groups[ $key ] ) && 'db' === self::$groups[ $key ]['source'] ) {
			unset( self::$groups[ $key ] );
		}

		if ( class_exists( 'ESCF_Local_Json' ) ) {
			ESCF_Local_Json::after_delete( $key );
		}

		return true;
	}

	/**
	 * Accepts a single group, a list of groups or an export file payload.
	 *
	 * @param mixed $data Decoded JSON.
	 * @return array[]
	 */
	public static function extract_groups( $data ) {
		if ( ! is_array( $data ) ) {
			return array();
		}

		if ( isset( $data['groups'] ) && is_array( $data['groups'] ) ) {
			return array_filter( $data['groups'], 'is_array' );
		}

		if ( isset( $data['key'] ) ) {
			return array( $data );
		}

		return array_filter( $data, 'is_array' );
	}

	/* Options pages ---------------------------------------------------- */

	public static function register_options_page( array $args ) {
		$args = wp_parse_args(
			$args,
			array(
				'slug'       => '',
				'title'      => '',
				'menu_title' => '',
				'capability' => 'manage_options',
				'parent'     => '',
				'icon'       => 'dashicons-admin-generic',
				'position'   => null,
			)
		);

		$slug = self::clean_key( $args['slug'] );

		if ( '' === $slug ) {
			return false;
		}

		$title = '' !== $args['title'] ? sanitize_text_field( $args['title'] ) : __( 'Options', 'easysecure-custom-fields' );

		self::$pages[ $slug ] = array(
			'slug'       => $slug,
			'page_slug'  => 'escf-options-' . $slug,
			'title'      => $title,
			'menu_title' => '' !== $args['menu_title'] ? sanitize_text_field( $args['menu_title'] ) : $title,
			'capability' => sanitize_key( $args['capability'] ),
			'parent'     => sanitize_text_field( $args['parent'] ),
			'icon'       => sanitize_text_field( $args['icon'] ),
			'position'   => null === $args['position'] ? null : (int) $args['position'],
		);

		return true;
	}

	public static function get_options_pages() {
		return self::$pages;
	}

	public static function get_options_page( $slug ) {
		return isset( self::$pages[ $slug ] ) ? self::$pages[ $slug ] : null;
	}

	/* Normalising ------------------------------------------------------ */

	public static function clean_key( $key ) {
		return strtolower( preg_replace( '/[^a-z0-9_]/i', '_', trim( (string) $key ) ) );
	}

	public static function regex( $pattern ) {
		return '~' . str_replace( '~', '\~', $pattern ) . '~u';
	}

	/**
	 * @return array|null Normalised group, or null when it has no key or no usable fields.
	 */
	public static function normalize_group( array $group ) {
		$group = wp_parse_args(
			$group,
			array(
				'key'      => '',
				'title'    => '',
				'fields'   => array(),
				'location' => array(),
				'position' => 'normal',
				'priority' => 'default',
				'show_in_rest' => false,
				'active'       => true,
				'menu_order'   => 0,
				'description'  => '',
				'style'        => 'default',
				'label_placement'       => 'top',
				'instruction_placement' => 'label',
				'hide_on_screen'        => array(),
			)
		);

		$key = self::clean_key( $group['key'] );

		if ( '' === $key || ! is_array( $group['fields'] ) ) {
			return null;
		}

		$fields = self::normalize_fields( $group['fields'], 1 );

		if ( ! $fields ) {
			return null;
		}

		return array(
			'key'      => $key,
			'title'    => '' !== $group['title'] ? sanitize_text_field( $group['title'] ) : $key,
			'fields'   => $fields,
			'location' => self::normalize_location( $group['location'] ),
			'position' => in_array( $group['position'], array( 'after_title', 'normal', 'side', 'advanced' ), true ) ? $group['position'] : 'normal',
			'priority' => in_array( $group['priority'], array( 'high', 'core', 'default', 'low' ), true ) ? $group['priority'] : 'default',
			'show_in_rest' => ! empty( $group['show_in_rest'] ),
			'active'       => false !== $group['active'] && 0 !== $group['active'] && '0' !== $group['active'] && '' !== $group['active'],
			'menu_order'   => is_numeric( $group['menu_order'] ) ? max( -9999, min( 9999, (int) $group['menu_order'] ) ) : 0,
			'description'  => sanitize_text_field( is_scalar( $group['description'] ) ? (string) $group['description'] : '' ),
			'style'        => 'seamless' === $group['style'] ? 'seamless' : 'default',
			'label_placement'       => 'left' === $group['label_placement'] ? 'left' : 'top',
			'instruction_placement' => 'field' === $group['instruction_placement'] ? 'field' : 'label',
			'hide_on_screen'        => array_values( array_intersect( self::HIDE_ITEMS, self::key_list( $group['hide_on_screen'] ) ) ),
		);
	}

	/**
	 * Normalises a list of fields, dropping invalid ones and repeated names.
	 * Inside repeaters, layouts and clones, names starting with an underscore
	 * are dropped because `_layout` is reserved for flexible content rows.
	 *
	 * @param mixed $fields Raw fields.
	 * @param int   $depth  1 for a group's own fields, 2 for their sub fields, and so on.
	 * @return array[]
	 */
	public static function normalize_fields( $fields, $depth = 1 ) {
		$out = array();

		foreach ( is_array( $fields ) ? $fields : array() as $field ) {
			$field = self::normalize_field( $field, $depth );

			if ( ! $field || isset( $out[ $field['name'] ] ) || ( $depth > 1 && 0 === strpos( $field['name'], '_' ) ) ) {
				continue;
			}

			$out[ $field['name'] ] = $field;
		}

		return array_values( $out );
	}

	/**
	 * @param mixed $field Raw field.
	 * @param int   $depth Nesting level, 1 for a group's own fields.
	 * @return array|null
	 */
	public static function normalize_field( $field, $depth = 1 ) {
		if ( ! is_array( $field ) ) {
			return null;
		}

		$name = self::clean_key( isset( $field['name'] ) ? $field['name'] : '' );
		$type = isset( $field['type'] ) ? sanitize_key( $field['type'] ) : 'text';

		if ( '' === $name || ! self::get_type( $type ) ) {
			return null;
		}

		$pattern = isset( $field['pattern'] ) ? (string) $field['pattern'] : '';

		if ( '' !== $pattern && false === @preg_match( self::regex( $pattern ), '' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			$pattern = '';
		}

		$wrapper = isset( $field['wrapper'] ) && is_array( $field['wrapper'] ) ? $field['wrapper'] : array();
		$classes = preg_split( '/\s+/', isset( $wrapper['class'] ) ? (string) $wrapper['class'] : '' );

		return array(
			'name'          => $name,
			'type'          => $type,
			'label'         => sanitize_text_field( isset( $field['label'] ) ? $field['label'] : $name ),
			'instructions'  => sanitize_text_field( isset( $field['instructions'] ) ? $field['instructions'] : '' ),
			'required'      => ! empty( $field['required'] ),
			'default'       => 'wysiwyg' === $type && isset( $field['default'] ) && is_string( $field['default'] ) ? wp_kses_post( $field['default'] ) : self::normalize_default( isset( $field['default'] ) ? $field['default'] : '' ),
			'placeholder'   => sanitize_text_field( isset( $field['placeholder'] ) ? $field['placeholder'] : '' ),
			'wrapper'       => array(
				'width' => isset( $wrapper['width'] ) ? min( 100, absint( $wrapper['width'] ) ) : 0,
				'class' => implode( ' ', array_filter( array_map( 'sanitize_html_class', $classes ) ) ),
				'id'    => substr( preg_replace( '/[^A-Za-z0-9_\-]/', '', isset( $wrapper['id'] ) && is_scalar( $wrapper['id'] ) ? (string) $wrapper['id'] : '' ), 0, 60 ),
			),
			'allow_binding' => ! empty( $field['allow_binding'] ) && self::bindable_type( $type ),
			'conditional'   => self::normalize_conditional( isset( $field['conditional'] ) ? $field['conditional'] : array() ),
			'choices'       => self::normalize_choices( isset( $field['choices'] ) ? $field['choices'] : array() ),
			'min'           => self::number_or_blank( $field, 'min' ),
			'max'           => self::number_or_blank( $field, 'max' ),
			'step'          => self::number_or_blank( $field, 'step' ),
			'minlength'     => isset( $field['minlength'] ) ? absint( $field['minlength'] ) : 0,
			'maxlength'     => isset( $field['maxlength'] ) ? absint( $field['maxlength'] ) : 0,
			'pattern'       => $pattern,
			'rows'          => isset( $field['rows'] ) ? max( 1, absint( $field['rows'] ) ) : 4,
			'multiple'      => ! empty( $field['multiple'] ),
			'allow_null'    => ! empty( $field['allow_null'] ),
			'message'       => sanitize_textarea_field( isset( $field['message'] ) && is_scalar( $field['message'] ) ? (string) $field['message'] : '' ),
			'layout'        => isset( $field['layout'] ) && in_array( $field['layout'], array( 'horizontal', 'vertical' ), true ) ? $field['layout'] : ( 'button_group' === $type ? 'horizontal' : 'vertical' ),
			'media_buttons' => isset( $field['media_buttons'] ) ? (bool) $field['media_buttons'] : true,
			'button_label'  => sanitize_text_field( isset( $field['button_label'] ) ? $field['button_label'] : '' ),
			'post_types'    => self::key_list( isset( $field['post_types'] ) ? $field['post_types'] : array() ),
			'taxonomy'      => sanitize_key( isset( $field['taxonomy'] ) && is_scalar( $field['taxonomy'] ) ? $field['taxonomy'] : '' ),
			'roles'         => self::key_list( isset( $field['roles'] ) ? $field['roles'] : array() ),
			'return_format' => self::return_format( $type, isset( $field['return_format'] ) ? $field['return_format'] : '' ),
			'open'          => ! empty( $field['open'] ),
			'display'       => isset( $field['display'] ) && is_scalar( $field['display'] ) && in_array( $field['display'], array( 'block', 'table', 'row', 'seamless', 'group' ), true ) ? $field['display'] : '',
			'create_terms'  => ! empty( $field['create_terms'] ),
			'save_terms'    => ! empty( $field['save_terms'] ),
			'load_terms'    => ! empty( $field['load_terms'] ),
			'display_format' => self::return_format( $type, isset( $field['display_format'] ) ? $field['display_format'] : '' ),
			'first_day'     => isset( $field['first_day'] ) && is_numeric( $field['first_day'] ) ? min( 6, max( 0, (int) $field['first_day'] ) ) : 1,
			'multi_expand'  => ! empty( $field['multi_expand'] ),
			'library'       => isset( $field['library'] ) && 'uploaded' === $field['library'] ? 'uploaded' : 'all',
			'mime_types'    => self::key_list( isset( $field['mime_types'] ) ? $field['mime_types'] : array() ),
			'min_size'      => self::positive_or_blank( $field, 'min_size' ),
			'max_size'      => self::positive_or_blank( $field, 'max_size' ),
			'min_width'     => self::positive_or_blank( $field, 'min_width', true ),
			'max_width'     => self::positive_or_blank( $field, 'max_width', true ),
			'min_height'    => self::positive_or_blank( $field, 'min_height', true ),
			'max_height'    => self::positive_or_blank( $field, 'max_height', true ),
			'preview_size'  => isset( $field['preview_size'] ) && in_array( $field['preview_size'], array( 'thumbnail', 'medium', 'large', 'full' ), true ) ? $field['preview_size'] : 'thumbnail',
			'insert'        => isset( $field['insert'] ) && 'prepend' === $field['insert'] ? 'prepend' : 'append',
			'allow_custom'  => ! empty( $field['allow_custom'] ),
			'save_custom'   => ! empty( $field['save_custom'] ),
			'toggle_all'    => ! empty( $field['toggle_all'] ),
			'other_choice'  => ! empty( $field['other_choice'] ),
			'save_other_choice' => ! empty( $field['save_other_choice'] ),
			'enable_opacity' => ! empty( $field['enable_opacity'] ),
			'ui'            => ! empty( $field['ui'] ),
			'ajax'          => ! empty( $field['ajax'] ),
			'ui_on_text'    => sanitize_text_field( isset( $field['ui_on_text'] ) && is_scalar( $field['ui_on_text'] ) ? substr( (string) $field['ui_on_text'], 0, 40 ) : '' ),
			'ui_off_text'   => sanitize_text_field( isset( $field['ui_off_text'] ) && is_scalar( $field['ui_off_text'] ) ? substr( (string) $field['ui_off_text'], 0, 40 ) : '' ),
			'field_type'    => isset( $field['field_type'] ) && in_array( $field['field_type'], array( 'checkbox', 'radio', 'select', 'multi_select' ), true ) ? $field['field_type'] : 'picker',
			'elements'      => array_values( array_intersect( array( 'featured_image' ), self::key_list( isset( $field['elements'] ) ? $field['elements'] : array() ) ) ),
			'placement'     => isset( $field['placement'] ) && 'left' === $field['placement'] ? 'left' : 'top',
			'delay'         => ! empty( $field['delay'] ),
			'collapsed'     => self::clean_key( isset( $field['collapsed'] ) && is_scalar( $field['collapsed'] ) ? $field['collapsed'] : '' ),
			'pagination'    => ! empty( $field['pagination'] ),
			'rows_per_page' => isset( $field['rows_per_page'] ) && is_numeric( $field['rows_per_page'] ) ? max( 1, min( 200, (int) $field['rows_per_page'] ) ) : 20,
			'clone_layout'  => isset( $field['clone_layout'] ) && in_array( $field['clone_layout'], array( 'table', 'row' ), true ) ? $field['clone_layout'] : 'block',
			'endpoint'      => ! empty( $field['endpoint'] ),
			'terms'         => self::term_list( isset( $field['terms'] ) ? $field['terms'] : array() ),
			'clone_fields'  => self::key_list( isset( $field['clone_fields'] ) ? $field['clone_fields'] : array() ),
			'prefix_label'  => ! empty( $field['prefix_label'] ),
			'prefix_name'   => ! empty( $field['prefix_name'] ),
			'new_lines'     => isset( $field['new_lines'] ) && in_array( $field['new_lines'], array( 'wpautop', 'br', 'none' ), true ) ? $field['new_lines'] : '',
			'prepend'       => sanitize_text_field( isset( $field['prepend'] ) && is_scalar( $field['prepend'] ) ? (string) $field['prepend'] : '' ),
			'append'        => sanitize_text_field( isset( $field['append'] ) && is_scalar( $field['append'] ) ? (string) $field['append'] : '' ),
			'editor_tabs'   => isset( $field['editor_tabs'] ) && in_array( $field['editor_tabs'], array( 'all', 'visual', 'text' ), true ) ? $field['editor_tabs'] : 'all',
			'toolbar'       => isset( $field['toolbar'] ) && 'basic' === $field['toolbar'] ? 'basic' : 'full',
			'embed_width'   => isset( $field['embed_width'] ) && is_numeric( $field['embed_width'] ) && (int) $field['embed_width'] > 0 ? min( 2000, max( 100, (int) $field['embed_width'] ) ) : 0,
			'embed_height'  => isset( $field['embed_height'] ) && is_numeric( $field['embed_height'] ) && (int) $field['embed_height'] > 0 ? min( 2000, max( 100, (int) $field['embed_height'] ) ) : 0,
			'post_status'   => self::key_list( isset( $field['post_status'] ) ? $field['post_status'] : array() ),
			'filters'       => self::key_list( isset( $field['filters'] ) ? $field['filters'] : array( 'search', 'post_type' ) ),
			'clone_group'   => self::clean_key( isset( $field['clone_group'] ) ? $field['clone_group'] : '' ),
			'sub_fields'    => $depth < self::MAX_DEPTH ? self::normalize_fields( isset( $field['sub_fields'] ) ? $field['sub_fields'] : array(), $depth + 1 ) : array(),
			'layouts'       => $depth < self::MAX_DEPTH ? self::normalize_layouts( isset( $field['layouts'] ) ? $field['layouts'] : array(), $depth + 1 ) : array(),
		);
	}

	/**
	 * A list of "taxonomy:term id" strings, such as "category:4".
	 *
	 * @param mixed $list Posted list.
	 * @return string[]
	 */
	private static function term_list( $list ) {
		$out = array();

		foreach ( is_array( $list ) ? $list : array() as $item ) {
			if ( is_string( $item ) && 1 === preg_match( '/^[a-z0-9_\-]{1,32}:\d{1,10}$/', $item ) && ! in_array( $item, $out, true ) ) {
				$out[] = $item;
			}
		}

		return $out;
	}

	/**
	 * A list of slugs (post types, roles), in the order given, without repeats.
	 *
	 * @param mixed $list Array of slugs, or a comma separated string.
	 * @return string[]
	 */
	private static function key_list( $list ) {
		if ( is_string( $list ) ) {
			$list = explode( ',', $list );
		}

		return array_values( array_unique( array_filter( array_map( 'sanitize_key', is_array( $list ) ? array_filter( $list, 'is_scalar' ) : array() ) ) ) );
	}

	/**
	 * Cleans a return format. Most types pick from a short list of slugs; date and
	 * time types take any PHP date format, so case and punctuation are kept.
	 *
	 * @param string $type  Field type slug.
	 * @param mixed  $value Posted value.
	 */
	public static function return_format( $type, $value ) {
		$object = self::get_type( $type );

		if ( ! is_scalar( $value ) ) {
			return '';
		}

		if ( $object && $object->open_formats ) {
			return substr( preg_replace( '/[^A-Za-z0-9 :\/\-.,\\\\_]/', '', (string) $value ), 0, 40 );
		}

		return sanitize_key( (string) $value );
	}

	/**
	 * Whether a field type holds one plain value a block could show through Block Bindings.
	 *
	 * @param string $slug Field type slug.
	 */
	public static function bindable_type( $slug ) {
		$type = self::get_type( $slug );

		return $type && $type->stores_value && ! in_array( $slug, self::NOT_BINDABLE, true );
	}

	/**
	 * Whether a field holds a value. Messages, tabs and accordions only draw something.
	 *
	 * @param array $field Normalised field.
	 */
	public static function stores_value( array $field ) {
		$type = self::get_type( $field['type'] );

		return $type && $type->stores_value;
	}

	private static function normalize_layouts( $layouts, $depth ) {
		$out = array();

		foreach ( is_array( $layouts ) ? $layouts : array() as $layout ) {
			$key = is_array( $layout ) && isset( $layout['key'] ) ? self::clean_key( $layout['key'] ) : '';

			if ( '' === $key || isset( $out[ $key ] ) ) {
				continue;
			}

			$out[ $key ] = array(
				'key'        => $key,
				'label'      => sanitize_text_field( isset( $layout['label'] ) && '' !== $layout['label'] ? $layout['label'] : $key ),
				'display'    => isset( $layout['display'] ) && in_array( $layout['display'], array( 'block', 'table', 'row' ), true ) ? $layout['display'] : '',
				'min'        => isset( $layout['min'] ) ? absint( $layout['min'] ) : 0,
				'max'        => isset( $layout['max'] ) ? absint( $layout['max'] ) : 0,
				'sub_fields' => self::normalize_fields( isset( $layout['sub_fields'] ) ? $layout['sub_fields'] : array(), $depth ),
			);
		}

		return array_values( $out );
	}

	private static function normalize_default( $value ) {
		if ( is_array( $value ) ) {
			return array_map( 'sanitize_text_field', array_filter( $value, 'is_scalar' ) );
		}

		return is_scalar( $value ) ? sanitize_textarea_field( (string) $value ) : '';
	}

	/**
	 * A limit: blank when unset, zero or not a number; otherwise a positive number (whole when $whole).
	 *
	 * @return int|float|string
	 */
	private static function positive_or_blank( array $field, $key, $whole = false ) {
		if ( ! isset( $field[ $key ] ) || ! is_numeric( $field[ $key ] ) || $field[ $key ] <= 0 ) {
			return '';
		}

		$value = min( 1000000, $field[ $key ] + 0 );

		$value = $whole ? round( $value ) : round( $value, 3 );

		return $value == (int) $value ? (int) $value : $value; // phpcs:ignore Universal.Operators.StrictComparisons -- 5.0 and 5 are the same limit; keep whole numbers whole.
	}

	private static function number_or_blank( array $field, $key ) {
		return isset( $field[ $key ] ) && is_numeric( $field[ $key ] ) ? $field[ $key ] + 0 : '';
	}

	private static function normalize_choices( $choices ) {
		$out = array();

		if ( ! is_array( $choices ) ) {
			return $out;
		}

		$is_list = $choices === array_values( $choices );

		foreach ( $choices as $value => $label ) {
			if ( is_array( $label ) || ! is_scalar( $label ) ) {
				continue;
			}

			$value         = $is_list ? (string) $label : (string) $value;
			$out[ sanitize_text_field( $value ) ] = sanitize_text_field( (string) $label );
		}

		return $out;
	}

	private static function normalize_location( $location ) {
		$out = array();

		if ( ! is_array( $location ) ) {
			return $out;
		}

		foreach ( $location as $and_group ) {
			$rules = array();

			foreach ( is_array( $and_group ) ? $and_group : array() as $rule ) {
				if ( ! is_array( $rule ) || ! isset( $rule['param'] ) || ! in_array( $rule['param'], self::LOCATION_PARAMS, true ) ) {
					continue;
				}

				$value = sanitize_text_field( isset( $rule['value'] ) ? (string) $rule['value'] : '' );

				// Options page slugs are stored through clean_key(), so rules must match that form.
				if ( 'options_page' === $rule['param'] ) {
					$value = self::clean_key( $value );
				}

				$rules[] = array(
					'param'    => $rule['param'],
					'operator' => isset( $rule['operator'] ) && '!=' === $rule['operator'] ? '!=' : '==',
					'value'    => $value,
				);
			}

			if ( $rules ) {
				$out[] = $rules;
			}
		}

		return $out;
	}

	public static function normalize_conditional( $conditional ) {
		$out = array();

		if ( ! is_array( $conditional ) ) {
			return $out;
		}

		foreach ( $conditional as $and_group ) {
			$rules = array();

			foreach ( is_array( $and_group ) ? $and_group : array() as $rule ) {
				if ( ! is_array( $rule ) || empty( $rule['field'] ) ) {
					continue;
				}

				$operator = isset( $rule['operator'] ) ? $rule['operator'] : '==';

				$rules[] = array(
					'field'    => self::clean_key( $rule['field'] ),
					'operator' => in_array( $operator, self::OPERATORS, true ) ? $operator : '==',
					'value'    => sanitize_text_field( isset( $rule['value'] ) ? (string) $rule['value'] : '' ),
				);
			}

			if ( $rules ) {
				$out[] = $rules;
			}
		}

		return $out;
	}
}
