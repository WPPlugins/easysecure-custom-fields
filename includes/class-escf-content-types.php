<?php
defined( 'ABSPATH' ) || exit;

/**
 * Custom post types and taxonomies built in the admin.
 *
 * Definitions live in two options and are registered on `init`. The check_*
 * methods are the single place where input from forms and imports is
 * validated and cleaned.
 */
final class ESCF_Content_Types {

	const OPTION_POST_TYPES = 'escf_post_types';
	const OPTION_TAXONOMIES = 'escf_taxonomies';
	const OPTION_FLUSH      = 'escf_flush_rewrite';

	const RESERVED_POST_TYPES = array(
		'post', 'page', 'attachment', 'revision', 'nav_menu_item', 'custom_css', 'customize_changeset',
		'oembed_cache', 'user_request', 'wp_block', 'wp_template', 'wp_template_part', 'wp_global_styles',
		'wp_navigation', 'wp_font_family', 'wp_font_face', 'action', 'author', 'order', 'theme',
	);

	const RESERVED_TAXONOMIES = array(
		'attachment', 'attachment_id', 'author', 'author_name', 'calendar', 'cat', 'category', 'category__and',
		'category__in', 'category__not_in', 'category_name', 'comments_per_page', 'comments_popup', 'custom',
		'customize_messenger_channel', 'customized', 'cpage', 'day', 'debug', 'embed', 'error', 'exact', 'feed',
		'fields', 'hour', 'link_category', 'm', 'minute', 'monthnum', 'more', 'name', 'nav_menu', 'nav_menu_item',
		'nopaging', 'offset', 'order', 'orderby', 'p', 'page', 'page_id', 'paged', 'pagename', 'pb', 'perm', 'post',
		'post__in', 'post__not_in', 'post_format', 'post_mime_type', 'post_status', 'post_tag', 'post_type', 'posts',
		'posts_per_archive_page', 'posts_per_page', 'preview', 'robots', 's', 'search', 'second', 'sentence',
		'showposts', 'static', 'status', 'subpost', 'subpost_id', 'tag', 'tag__and', 'tag__in', 'tag__not_in',
		'tag_id', 'tag_slug__and', 'tag_slug__in', 'taxonomy', 'tb', 'term', 'terms', 'theme', 'type', 'types', 'w',
		'withcomments', 'withoutcomments', 'year',
	);

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ), 5 );
		add_action( 'init', array( __CLASS__, 'attach_taxonomies' ), 20 );
		add_action( 'init', array( __CLASS__, 'maybe_flush' ), 99 );
	}

	public static function supports_choices() {
		return array(
			'title'           => __( 'Title', 'easysecure-custom-fields' ),
			'editor'          => __( 'Editor', 'easysecure-custom-fields' ),
			'thumbnail'       => __( 'Featured image', 'easysecure-custom-fields' ),
			'excerpt'         => __( 'Excerpt', 'easysecure-custom-fields' ),
			'author'          => __( 'Author', 'easysecure-custom-fields' ),
			'comments'        => __( 'Comments', 'easysecure-custom-fields' ),
			'revisions'       => __( 'Revisions', 'easysecure-custom-fields' ),
			'custom-fields'   => __( 'Custom fields (WordPress default box)', 'easysecure-custom-fields' ),
			'page-attributes' => __( 'Page attributes', 'easysecure-custom-fields' ),
			'trackbacks'      => __( 'Trackbacks', 'easysecure-custom-fields' ),
			'post-formats'    => __( 'Post formats', 'easysecure-custom-fields' ),
		);
	}

	/* Storage ---------------------------------------------------------- */

	public static function get_post_types() {
		return self::stored( self::OPTION_POST_TYPES );
	}

	public static function get_taxonomies() {
		return self::stored( self::OPTION_TAXONOMIES );
	}

	public static function save_post_type( array $def ) {
		self::store( self::OPTION_POST_TYPES, $def );
	}

	public static function save_taxonomy( array $def ) {
		self::store( self::OPTION_TAXONOMIES, $def );
	}

	public static function delete_post_type( $slug ) {
		return self::remove( self::OPTION_POST_TYPES, $slug );
	}

	public static function delete_taxonomy( $slug ) {
		return self::remove( self::OPTION_TAXONOMIES, $slug );
	}

	private static function stored( $option ) {
		$items = get_option( $option, array() );

		return is_array( $items ) ? $items : array();
	}

	private static function store( $option, array $def ) {
		$items                = self::stored( $option );
		$items[ $def['slug'] ] = $def;

		update_option( $option, $items, false );
		update_option( self::OPTION_FLUSH, 1, false );
	}

	private static function remove( $option, $slug ) {
		$items = self::stored( $option );

		if ( ! isset( $items[ $slug ] ) ) {
			return false;
		}

		unset( $items[ $slug ] );
		update_option( $option, $items, false );
		update_option( self::OPTION_FLUSH, 1, false );

		return true;
	}

	/* Choices the forms offer ------------------------------------------------- */

	/**
	 * Menus a post type can sit under, as admin menu file => label.
	 */
	public static function menu_parents() {
		return array(
			'index.php'            => __( 'Dashboard', 'easysecure-custom-fields' ),
			'edit.php'             => __( 'Posts', 'easysecure-custom-fields' ),
			'upload.php'           => __( 'Media', 'easysecure-custom-fields' ),
			'edit.php?post_type=page' => __( 'Pages', 'easysecure-custom-fields' ),
			'edit-comments.php'    => __( 'Comments', 'easysecure-custom-fields' ),
			'themes.php'           => __( 'Appearance', 'easysecure-custom-fields' ),
			'plugins.php'          => __( 'Plugins', 'easysecure-custom-fields' ),
			'users.php'            => __( 'Users', 'easysecure-custom-fields' ),
			'tools.php'            => __( 'Tools', 'easysecure-custom-fields' ),
			'options-general.php'  => __( 'Settings', 'easysecure-custom-fields' ),
		);
	}

	/**
	 * Every label WordPress takes, with the wording used when none is typed. {singular}, {plural}
	 * and their _lower forms are filled in from the item's names.
	 *
	 * @param string $kind post_type or taxonomy.
	 * @return array<string,string> Label key => template.
	 */
	public static function label_templates( $kind ) {
		if ( 'post_type' === $kind ) {
			return array(
				'name'                     => '{plural}',
				'singular_name'            => '{singular}',
				'menu_name'                => '{plural}',
				'name_admin_bar'           => '{singular}',
				'add_new'                  => __( 'Add New', 'easysecure-custom-fields' ),
				'add_new_item'             => __( 'Add New {singular}', 'easysecure-custom-fields' ),
				'edit_item'                => __( 'Edit {singular}', 'easysecure-custom-fields' ),
				'new_item'                 => __( 'New {singular}', 'easysecure-custom-fields' ),
				'view_item'                => __( 'View {singular}', 'easysecure-custom-fields' ),
				'view_items'               => __( 'View {plural}', 'easysecure-custom-fields' ),
				'search_items'             => __( 'Search {plural}', 'easysecure-custom-fields' ),
				'not_found'                => __( 'No {plural_lower} found.', 'easysecure-custom-fields' ),
				'not_found_in_trash'       => __( 'No {plural_lower} found in Trash.', 'easysecure-custom-fields' ),
				'parent_item_colon'        => __( 'Parent {singular}:', 'easysecure-custom-fields' ),
				'all_items'                => __( 'All {plural}', 'easysecure-custom-fields' ),
				'archives'                 => __( '{singular} Archives', 'easysecure-custom-fields' ),
				'attributes'               => __( '{singular} Attributes', 'easysecure-custom-fields' ),
				'insert_into_item'         => __( 'Insert into {singular_lower}', 'easysecure-custom-fields' ),
				'uploaded_to_this_item'    => __( 'Uploaded to this {singular_lower}', 'easysecure-custom-fields' ),
				'featured_image'           => __( 'Featured image', 'easysecure-custom-fields' ),
				'set_featured_image'       => __( 'Set featured image', 'easysecure-custom-fields' ),
				'remove_featured_image'    => __( 'Remove featured image', 'easysecure-custom-fields' ),
				'use_featured_image'       => __( 'Use as featured image', 'easysecure-custom-fields' ),
				'filter_items_list'        => __( 'Filter {plural_lower} list', 'easysecure-custom-fields' ),
				'filter_by_date'           => __( 'Filter by date', 'easysecure-custom-fields' ),
				'items_list_navigation'    => __( '{plural} list navigation', 'easysecure-custom-fields' ),
				'items_list'               => __( '{plural} list', 'easysecure-custom-fields' ),
				'item_published'           => __( '{singular} published.', 'easysecure-custom-fields' ),
				'item_published_privately' => __( '{singular} published privately.', 'easysecure-custom-fields' ),
				'item_reverted_to_draft'   => __( '{singular} reverted to draft.', 'easysecure-custom-fields' ),
				'item_scheduled'           => __( '{singular} scheduled.', 'easysecure-custom-fields' ),
				'item_updated'             => __( '{singular} updated.', 'easysecure-custom-fields' ),
				'item_link'                => __( '{singular} Link', 'easysecure-custom-fields' ),
				'item_link_description'    => __( 'A link to a {singular_lower}.', 'easysecure-custom-fields' ),
			);
		}

		return array(
			'name'                       => '{plural}',
			'singular_name'              => '{singular}',
			'menu_name'                  => '{plural}',
			'search_items'               => __( 'Search {plural}', 'easysecure-custom-fields' ),
			'popular_items'              => __( 'Popular {plural}', 'easysecure-custom-fields' ),
			'all_items'                  => __( 'All {plural}', 'easysecure-custom-fields' ),
			'parent_item'                => __( 'Parent {singular}', 'easysecure-custom-fields' ),
			'parent_item_colon'          => __( 'Parent {singular}:', 'easysecure-custom-fields' ),
			'name_field_description'     => __( 'The name is how it appears on your site.', 'easysecure-custom-fields' ),
			'slug_field_description'     => __( 'The slug is the URL-friendly version of the name. It is usually all lowercase and contains only letters, numbers, and hyphens.', 'easysecure-custom-fields' ),
			'parent_field_description'   => __( 'Assign a parent term to create a hierarchy.', 'easysecure-custom-fields' ),
			'desc_field_description'     => __( 'The description is not prominent by default; however, some themes may show it.', 'easysecure-custom-fields' ),
			'edit_item'                  => __( 'Edit {singular}', 'easysecure-custom-fields' ),
			'view_item'                  => __( 'View {singular}', 'easysecure-custom-fields' ),
			'update_item'                => __( 'Update {singular}', 'easysecure-custom-fields' ),
			'add_new_item'               => __( 'Add New {singular}', 'easysecure-custom-fields' ),
			'new_item_name'              => __( 'New {singular} Name', 'easysecure-custom-fields' ),
			'separate_items_with_commas' => __( 'Separate {plural_lower} with commas', 'easysecure-custom-fields' ),
			'add_or_remove_items'        => __( 'Add or remove {plural_lower}', 'easysecure-custom-fields' ),
			'choose_from_most_used'      => __( 'Choose from the most used {plural_lower}', 'easysecure-custom-fields' ),
			'not_found'                  => __( 'No {plural_lower} found.', 'easysecure-custom-fields' ),
			'no_terms'                   => __( 'No {plural_lower}', 'easysecure-custom-fields' ),
			'filter_by_item'             => __( 'Filter by {singular_lower}', 'easysecure-custom-fields' ),
			'items_list_navigation'      => __( '{plural} list navigation', 'easysecure-custom-fields' ),
			'items_list'                 => __( '{plural} list', 'easysecure-custom-fields' ),
			'most_used'                  => __( 'Most Used', 'easysecure-custom-fields' ),
			'back_to_items'              => __( '&larr; Go to {plural}', 'easysecure-custom-fields' ),
			'item_link'                  => __( '{singular} Link', 'easysecure-custom-fields' ),
			'item_link_description'      => __( 'A link to a {singular_lower}.', 'easysecure-custom-fields' ),
		);
	}

	/**
	 * Fills a label template.
	 */
	public static function fill_label( $template, $singular, $plural ) {
		return str_replace(
			array( '{singular_lower}', '{plural_lower}', '{singular}', '{plural}' ),
			array( strtolower( $singular ), strtolower( $plural ), $singular, $plural ),
			$template
		);
	}

	/**
	 * Every label for an item: the standard wording, then any the author typed.
	 *
	 * @param string   $kind     post_type or taxonomy.
	 * @param string   $singular Singular name.
	 * @param string   $plural   Plural name.
	 * @param string[] $custom   Labels typed by the author, by key.
	 * @return string[]
	 */
	public static function labels_for( $kind, $singular, $plural, array $custom = array() ) {
		$labels = array();

		foreach ( self::label_templates( $kind ) as $key => $template ) {
			$labels[ $key ] = isset( $custom[ $key ] ) && '' !== $custom[ $key ] ? $custom[ $key ] : self::fill_label( $template, $singular, $plural );
		}

		return $labels;
	}

	/**
	 * Keeps only the labels this kind knows, as plain text, and drops empty ones.
	 *
	 * @param mixed  $input Posted labels by key.
	 * @return string[]
	 */
	private static function clean_labels( $kind, $input ) {
		$known = self::label_templates( $kind );
		$out   = array();

		foreach ( is_array( $input ) ? $input : array() as $key => $value ) {
			if ( is_string( $key ) && isset( $known[ $key ] ) && is_scalar( $value ) ) {
				$text = mb_substr( sanitize_text_field( (string) $value ), 0, 200 );

				if ( '' !== $text ) {
					$out[ $key ] = $text;
				}
			}
		}

		return $out;
	}

	/* Validation ------------------------------------------------------- */

	/**
	 * A yes / no setting. A key missing from the input is "not set" (null), so WordPress keeps its own
	 * default for definitions made before the setting existed.
	 *
	 * @return bool|null
	 */
	private static function flag( array $in, $key ) {
		if ( ! array_key_exists( $key, $in ) || null === $in[ $key ] ) {
			return null;
		}

		return ! empty( $in[ $key ] ) && '0' !== $in[ $key ];
	}

	/**
	 * @param array $in Raw input from a form or an import file.
	 * @return array{0: array|null, 1: array} Clean definition (null when invalid) and error messages by field.
	 */
	public static function check_post_type( array $in ) {
		$errors = array();
		$slug   = self::text_key( $in, 'slug' );

		if ( 1 !== preg_match( '/^[a-z0-9_-]{1,20}$/', $slug ) ) {
			$errors['slug'] = __( 'The slug must be 1 to 20 characters: lowercase letters, numbers, dashes and underscores.', 'easysecure-custom-fields' );
		} elseif ( in_array( $slug, self::RESERVED_POST_TYPES, true ) ) {
			$errors['slug'] = __( 'That slug is reserved by WordPress.', 'easysecure-custom-fields' );
		}

		$def = array(
			'slug'                => $slug,
			'singular'            => self::label( $in, 'singular' ),
			'plural'              => self::label( $in, 'plural' ),
			'description'         => sanitize_text_field( isset( $in['description'] ) ? (string) $in['description'] : '' ),
			'public'              => ! empty( $in['public'] ),
			'has_archive'         => ! empty( $in['has_archive'] ),
			'hierarchical'        => ! empty( $in['hierarchical'] ),
			'show_in_rest'        => ! empty( $in['show_in_rest'] ),
			'supports'            => self::clean_supports( isset( $in['supports'] ) ? $in['supports'] : array() ),
			'menu_icon'           => self::text_key( $in, 'menu_icon', false ),
			'menu_position'       => isset( $in['menu_position'] ) ? trim( (string) $in['menu_position'] ) : '',
			'rewrite_slug'        => sanitize_title( isset( $in['rewrite_slug'] ) ? (string) $in['rewrite_slug'] : '' ),
			'labels'              => self::clean_labels( 'post_type', isset( $in['labels'] ) ? $in['labels'] : array() ),
			'taxonomies'          => self::slug_list( isset( $in['taxonomies'] ) ? $in['taxonomies'] : array(), 32 ),
			'exclude_from_search' => self::flag( $in, 'exclude_from_search' ),
			'publicly_queryable'  => self::flag( $in, 'publicly_queryable' ),
			'show_in_menu'        => self::clean_menu( isset( $in['show_in_menu'] ) ? $in['show_in_menu'] : 'top' ),
			'show_in_admin_bar'   => self::flag( $in, 'show_in_admin_bar' ),
			'show_in_nav_menus'   => self::flag( $in, 'show_in_nav_menus' ),
			'rest_base'           => self::clean_key_text( $in, 'rest_base', 40 ),
			'capability_type'     => self::clean_key_text( $in, 'capability_type', 20 ),
			'query_var'           => isset( $in['query_var'] ) && is_scalar( $in['query_var'] ) ? strtolower( trim( (string) $in['query_var'] ) ) : '',
			'can_export'          => self::flag( $in, 'can_export' ),
			'delete_with_user'    => isset( $in['delete_with_user'] ) && in_array( $in['delete_with_user'], array( 'yes', 'no' ), true ) ? $in['delete_with_user'] : 'default',
		);

		if ( '' === $def['singular'] ) {
			$errors['singular'] = __( 'Enter a singular label.', 'easysecure-custom-fields' );
		}

		if ( '' === $def['plural'] ) {
			$errors['plural'] = __( 'Enter a plural label.', 'easysecure-custom-fields' );
		}

		if ( '' !== $def['menu_icon'] && 1 !== preg_match( '/^dashicons-[a-z0-9-]+$/', $def['menu_icon'] ) ) {
			$errors['menu_icon'] = __( 'Use a Dashicons class such as dashicons-calendar-alt, or leave it empty.', 'easysecure-custom-fields' );
		}

		if ( '' !== $def['menu_position'] && ( ! ctype_digit( $def['menu_position'] ) || (int) $def['menu_position'] < 1 || (int) $def['menu_position'] > 100 ) ) {
			$errors['menu_position'] = __( 'Menu position must be a whole number from 1 to 100, or empty.', 'easysecure-custom-fields' );
		}

		if ( null === $def['show_in_menu'] ) {
			$errors['show_in_menu'] = __( 'Choose where in the admin menu it goes.', 'easysecure-custom-fields' );
			$def['show_in_menu']    = 'top';
		}

		if ( '' === $def['capability_type'] ) {
			$def['capability_type'] = 'post';
		} elseif ( 1 !== preg_match( '/^[a-z0-9_]{1,20}$/', $def['capability_type'] ) ) {
			$errors['capability_type'] = __( 'The capability type can use lowercase letters, numbers and underscores.', 'easysecure-custom-fields' );
		}

		if ( '' !== $def['query_var'] && '0' !== $def['query_var'] && ( 1 !== preg_match( '/^[a-z0-9_-]{1,40}$/', $def['query_var'] ) || in_array( $def['query_var'], self::RESERVED_TAXONOMIES, true ) ) ) {
			$errors['query_var'] = __( 'That query variable is not allowed. Use letters, numbers, dashes or underscores that WordPress does not already use, "0" to turn it off, or leave it empty.', 'easysecure-custom-fields' );
		}

		if ( '' !== $def['rest_base'] && 1 !== preg_match( '/^[a-z0-9_-]+$/', $def['rest_base'] ) ) {
			$errors['rest_base'] = __( 'The REST base can use lowercase letters, numbers, dashes and underscores.', 'easysecure-custom-fields' );
		}

		if ( '' === $def['rewrite_slug'] ) {
			$def['rewrite_slug'] = $slug;
		}

		return array( $errors ? null : $def, $errors );
	}

	/**
	 * @param array $in Raw input from a form or an import file.
	 * @return array{0: array|null, 1: array}
	 */
	public static function check_taxonomy( array $in ) {
		$errors = array();
		$slug   = self::text_key( $in, 'slug' );

		if ( 1 !== preg_match( '/^[a-z0-9_-]{1,32}$/', $slug ) ) {
			$errors['slug'] = __( 'The slug must be 1 to 32 characters: lowercase letters, numbers, dashes and underscores.', 'easysecure-custom-fields' );
		} elseif ( in_array( $slug, self::RESERVED_TAXONOMIES, true ) ) {
			$errors['slug'] = __( 'That slug is reserved by WordPress.', 'easysecure-custom-fields' );
		}

		$object_types = array();

		foreach ( isset( $in['object_types'] ) && is_array( $in['object_types'] ) ? $in['object_types'] : array() as $type ) {
			$type = is_scalar( $type ) ? strtolower( trim( (string) $type ) ) : '';

			if ( 1 === preg_match( '/^[a-z0-9_-]{1,20}$/', $type ) ) {
				$object_types[] = $type;
			}
		}

		$def = array(
			'slug'               => $slug,
			'singular'           => self::label( $in, 'singular' ),
			'plural'             => self::label( $in, 'plural' ),
			'object_types'       => array_values( array_unique( $object_types ) ),
			'hierarchical'       => ! empty( $in['hierarchical'] ),
			'public'             => ! empty( $in['public'] ),
			'show_admin_column'  => ! empty( $in['show_admin_column'] ),
			'show_in_rest'       => ! empty( $in['show_in_rest'] ),
			'rewrite_slug'       => sanitize_title( isset( $in['rewrite_slug'] ) ? (string) $in['rewrite_slug'] : '' ),
			'labels'             => self::clean_labels( 'taxonomy', isset( $in['labels'] ) ? $in['labels'] : array() ),
			'publicly_queryable' => self::flag( $in, 'publicly_queryable' ),
			'show_in_menu'       => self::flag( $in, 'show_in_menu' ),
			'show_in_nav_menus'  => self::flag( $in, 'show_in_nav_menus' ),
			'show_tagcloud'      => self::flag( $in, 'show_tagcloud' ),
			'show_in_quick_edit' => self::flag( $in, 'show_in_quick_edit' ),
			'rest_base'          => self::clean_key_text( $in, 'rest_base', 40 ),
			'meta_box'           => isset( $in['meta_box'] ) && in_array( $in['meta_box'], array( 'none', 'radio' ), true ) ? $in['meta_box'] : 'default',
		);

		foreach ( array( 'manage_terms', 'edit_terms', 'delete_terms', 'assign_terms' ) as $cap ) {
			$def[ 'cap_' . $cap ] = self::clean_key_text( $in, 'cap_' . $cap, 40 );

			if ( '' !== $def[ 'cap_' . $cap ] && 1 !== preg_match( '/^[a-z0-9_]+$/', $def[ 'cap_' . $cap ] ) ) {
				$errors[ 'cap_' . $cap ] = __( 'A capability name can use lowercase letters, numbers and underscores.', 'easysecure-custom-fields' );
			}
		}

		if ( '' === $def['singular'] ) {
			$errors['singular'] = __( 'Enter a singular label.', 'easysecure-custom-fields' );
		}

		if ( '' === $def['plural'] ) {
			$errors['plural'] = __( 'Enter a plural label.', 'easysecure-custom-fields' );
		}

		if ( ! $def['object_types'] ) {
			$errors['object_types'] = __( 'Choose at least one post type.', 'easysecure-custom-fields' );
		}

		if ( '' !== $def['rest_base'] && 1 !== preg_match( '/^[a-z0-9_-]+$/', $def['rest_base'] ) ) {
			$errors['rest_base'] = __( 'The REST base can use lowercase letters, numbers, dashes and underscores.', 'easysecure-custom-fields' );
		}

		if ( '' === $def['rewrite_slug'] ) {
			$def['rewrite_slug'] = $slug;
		}

		return array( $errors ? null : $def, $errors );
	}

	private static function text_key( array $in, $key, $lower = true ) {
		$value = isset( $in[ $key ] ) && is_scalar( $in[ $key ] ) ? trim( (string) $in[ $key ] ) : '';

		return $lower ? strtolower( $value ) : $value;
	}

	/**
	 * A lowercase identifier typed into a form; anything beyond letters, numbers, dashes and underscores is left in so the
	 * check can report it instead of silently changing what was typed.
	 */
	private static function clean_key_text( array $in, $key, $max ) {
		return substr( strtolower( self::text_key( $in, $key ) ), 0, $max );
	}

	/**
	 * A list of slugs, such as taxonomies to attach.
	 *
	 * @param mixed $list Posted list.
	 * @param int   $max  Longest slug.
	 * @return string[]
	 */
	private static function slug_list( $list, $max ) {
		$out = array();

		foreach ( is_array( $list ) ? $list : array() as $item ) {
			$item = is_scalar( $item ) ? strtolower( trim( (string) $item ) ) : '';

			if ( 1 === preg_match( '/^[a-z0-9_-]{1,' . (int) $max . '}$/', $item ) ) {
				$out[] = $item;
			}
		}

		return array_values( array_unique( $out ) );
	}

	/**
	 * Where a post type sits in the admin menu: "top" (its own menu), "none" (hidden) or the file of a menu to go under.
	 *
	 * @return string|null Null when the choice is not valid.
	 */
	private static function clean_menu( $value ) {
		$value = is_scalar( $value ) ? trim( (string) $value ) : 'top';

		if ( in_array( $value, array( 'top', 'none' ), true ) || isset( self::menu_parents()[ $value ] ) || 1 === preg_match( '/^edit\.php\?post_type=[a-z0-9_-]{1,20}$/', $value ) ) {
			return $value;
		}

		return null;
	}

	private static function label( array $in, $key ) {
		return sanitize_text_field( isset( $in[ $key ] ) && is_scalar( $in[ $key ] ) ? (string) $in[ $key ] : '' );
	}

	private static function clean_supports( $supports ) {
		$supports = is_array( $supports ) ? array_map( 'strval', array_filter( $supports, 'is_scalar' ) ) : array();

		return array_values( array_intersect( array_keys( self::supports_choices() ), $supports ) );
	}

	/* Registration ----------------------------------------------------- */

	public static function register() {
		foreach ( self::get_taxonomies() as $def ) {
			if ( ! empty( $def['slug'] ) && ! taxonomy_exists( $def['slug'] ) ) {
				register_taxonomy( $def['slug'], $def['object_types'], self::taxonomy_args( $def ) );
				self::grant_taxonomy_caps( $def );
			}
		}

		foreach ( self::get_post_types() as $def ) {
			if ( ! empty( $def['slug'] ) && ! post_type_exists( $def['slug'] ) ) {
				register_post_type( $def['slug'], self::post_type_args( $def ) );
				self::grant_post_type_caps( $def );
			}
		}
	}

	/**
	 * Attaches the taxonomies chosen on a post type, once everything has had a chance to register.
	 */
	public static function attach_taxonomies() {
		foreach ( self::get_post_types() as $def ) {
			foreach ( isset( $def['taxonomies'] ) && is_array( $def['taxonomies'] ) ? $def['taxonomies'] : array() as $taxonomy ) {
				if ( post_type_exists( $def['slug'] ) && taxonomy_exists( $taxonomy ) ) {
					register_taxonomy_for_object_type( $taxonomy, $def['slug'] );
				}
			}
		}
	}

	public static function maybe_flush() {
		if ( get_option( self::OPTION_FLUSH ) ) {
			flush_rewrite_rules( false );
			delete_option( self::OPTION_FLUSH );
		}
	}

	/**
	 * Gives administrators the capabilities of a post type with its own capability type, once per
	 * type, so choosing one cannot lock the site's owners out of the new content.
	 */
	private static function grant_post_type_caps( array $d ) {
		$type = isset( $d['capability_type'] ) ? $d['capability_type'] : 'post';

		if ( in_array( $type, array( 'post', 'page' ), true ) ) {
			return;
		}

		$object = get_post_type_object( $d['slug'] );

		if ( $object ) {
			self::grant( 'pt:' . $d['slug'], $type, array_diff_key( (array) $object->cap, array_flip( array( 'edit_post', 'read_post', 'delete_post' ) ) ) );
		}
	}

	private static function grant_taxonomy_caps( array $d ) {
		$caps = array();

		foreach ( array( 'manage_terms', 'edit_terms', 'delete_terms', 'assign_terms' ) as $cap ) {
			if ( ! empty( $d[ 'cap_' . $cap ] ) ) {
				$caps[ $cap ] = $d[ 'cap_' . $cap ];
			}
		}

		if ( $caps ) {
			self::grant( 'tx:' . $d['slug'], md5( implode( ',', $caps ) ), $caps );
		}
	}

	/**
	 * @param string   $id        Item id, such as pt:event.
	 * @param string   $signature Changes when the capabilities change, so they are granted again.
	 * @param string[] $caps      Capability names.
	 */
	private static function grant( $id, $signature, array $caps ) {
		$done = get_option( 'escf_caps_granted', array() );
		$done = is_array( $done ) ? $done : array();

		if ( isset( $done[ $id ] ) && $done[ $id ] === $signature ) {
			return;
		}

		$role = get_role( 'administrator' );

		if ( ! $role ) {
			return;
		}

		foreach ( $caps as $cap ) {
			if ( is_string( $cap ) && '' !== $cap ) {
				$role->add_cap( $cap );
			}
		}

		$done[ $id ] = $signature;
		update_option( 'escf_caps_granted', $done, false );

		// The person making this request was loaded before the grant; let them use it straight away.
		$user = wp_get_current_user();

		if ( $user && $user->exists() && in_array( 'administrator', (array) $user->roles, true ) ) {
			$user->get_role_caps();
		}
	}

	/**
	 * Adds the settings that are only passed on when they were set.
	 */
	private static function optional( array $args, array $d, array $map ) {
		foreach ( $map as $key => $arg ) {
			if ( isset( $d[ $key ] ) && null !== $d[ $key ] ) {
				$args[ $arg ] = $d[ $key ];
			}
		}

		return $args;
	}

	private static function post_type_args( array $d ) {
		$custom = isset( $d['labels'] ) && is_array( $d['labels'] ) ? $d['labels'] : array();

		$args = array(
			'labels'          => self::labels_for( 'post_type', $d['singular'], $d['plural'], $custom ),
			'description'     => $d['description'],
			'public'          => $d['public'],
			'show_ui'         => true,
			'show_in_menu'    => true,
			'has_archive'     => $d['has_archive'],
			'hierarchical'    => $d['hierarchical'],
			'show_in_rest'    => $d['show_in_rest'],
			'supports'        => $d['supports'],
			'menu_icon'       => '' === $d['menu_icon'] ? null : $d['menu_icon'],
			'menu_position'   => '' === $d['menu_position'] ? null : (int) $d['menu_position'],
			'rewrite'         => $d['public'] ? array( 'slug' => $d['rewrite_slug'] ) : false,
			'capability_type' => ! empty( $d['capability_type'] ) ? $d['capability_type'] : 'post',
			'map_meta_cap'    => true,
		);

		$args = self::optional(
			$args,
			$d,
			array(
				'exclude_from_search' => 'exclude_from_search',
				'publicly_queryable'  => 'publicly_queryable',
				'show_in_admin_bar'   => 'show_in_admin_bar',
				'show_in_nav_menus'   => 'show_in_nav_menus',
				'can_export'          => 'can_export',
			)
		);

		if ( isset( $d['show_in_menu'] ) && 'top' !== $d['show_in_menu'] ) {
			$args['show_in_menu'] = 'none' === $d['show_in_menu'] ? false : $d['show_in_menu'];
		}

		if ( ! empty( $d['rest_base'] ) ) {
			$args['rest_base'] = $d['rest_base'];
		}

		if ( isset( $d['query_var'] ) && '' !== $d['query_var'] ) {
			$args['query_var'] = '0' === $d['query_var'] ? false : $d['query_var'];
		}

		if ( isset( $d['delete_with_user'] ) && in_array( $d['delete_with_user'], array( 'yes', 'no' ), true ) ) {
			$args['delete_with_user'] = 'yes' === $d['delete_with_user'];
		}

		if ( ! empty( $d['taxonomies'] ) ) {
			$args['taxonomies'] = array_values( array_filter( $d['taxonomies'], 'taxonomy_exists' ) );
		}

		return $args;
	}

	private static function taxonomy_args( array $d ) {
		$custom = isset( $d['labels'] ) && is_array( $d['labels'] ) ? $d['labels'] : array();

		$args = array(
			'labels'            => self::labels_for( 'taxonomy', $d['singular'], $d['plural'], $custom ),
			'public'            => $d['public'],
			'hierarchical'      => $d['hierarchical'],
			'show_ui'           => true,
			'show_admin_column' => $d['show_admin_column'],
			'show_in_rest'      => $d['show_in_rest'],
			'rewrite'           => $d['public'] ? array( 'slug' => $d['rewrite_slug'] ) : false,
		);

		$args = self::optional(
			$args,
			$d,
			array(
				'publicly_queryable' => 'publicly_queryable',
				'show_in_menu'       => 'show_in_menu',
				'show_in_nav_menus'  => 'show_in_nav_menus',
				'show_tagcloud'      => 'show_tagcloud',
				'show_in_quick_edit' => 'show_in_quick_edit',
			)
		);

		if ( ! empty( $d['rest_base'] ) ) {
			$args['rest_base'] = $d['rest_base'];
		}

		$caps = array();

		foreach ( array( 'manage_terms', 'edit_terms', 'delete_terms', 'assign_terms' ) as $cap ) {
			if ( ! empty( $d[ 'cap_' . $cap ] ) ) {
				$caps[ $cap ] = $d[ 'cap_' . $cap ];
			}
		}

		if ( $caps ) {
			$args['capabilities'] = $caps;
		}

		if ( isset( $d['meta_box'] ) && 'none' === $d['meta_box'] ) {
			$args['meta_box_cb'] = false;
		} elseif ( isset( $d['meta_box'] ) && 'radio' === $d['meta_box'] ) {
			$args['meta_box_cb'] = array( __CLASS__, 'radio_box' );
		}

		return $args;
	}

	/**
	 * A meta box that lets one term be picked with radio buttons.
	 *
	 * @param WP_Post $post Post being edited.
	 * @param array   $box  Meta box arguments; $box['args']['taxonomy'] names the taxonomy.
	 */
	public static function radio_box( $post, $box ) {
		$taxonomy = isset( $box['args']['taxonomy'] ) ? sanitize_key( $box['args']['taxonomy'] ) : '';
		$object   = '' !== $taxonomy ? get_taxonomy( $taxonomy ) : null;

		if ( ! $object || ! current_user_can( $object->cap->assign_terms ) ) {
			return;
		}

		$terms   = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => false, 'number' => 500 ) );
		$current = wp_get_object_terms( (int) $post->ID, $taxonomy, array( 'fields' => 'ids' ) );
		$current = is_wp_error( $current ) || ! $current ? 0 : (int) $current[0];
		$name    = 'tax_input[' . $taxonomy . '][]';
		$none    = $object->hierarchical ? '0' : '';

		// WordPress wants term IDs for a hierarchical taxonomy and names for a flat one.
		echo '<div class="escf-term-radios"><input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $none ) . '" />';
		echo '<label><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $none ) . '"' . checked( 0, $current, false ) . ' /> ' . esc_html__( 'None', 'easysecure-custom-fields' ) . '</label><br />';

		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			printf(
				'<label><input type="radio" name="%1$s" value="%2$s"%3$s /> %4$s</label><br />',
				esc_attr( $name ),
				esc_attr( $object->hierarchical ? (string) $term->term_id : $term->name ),
				checked( (int) $term->term_id, $current, false ),
				esc_html( $term->name )
			);
		}

		echo '</div>';
	}
}
