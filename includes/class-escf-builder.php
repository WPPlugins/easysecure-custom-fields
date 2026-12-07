<?php
defined( 'ABSPATH' ) || exit;

/**
 * The visual field group editor.
 *
 * The browser holds the whole group as JSON and posts it in one hidden field.
 * Nothing in that JSON is trusted: validate() checks it and
 * ESCF_Registry::normalize_group() cleans it before it is stored.
 */
final class ESCF_Builder {

	const PAGE = 'escf-field-groups';

	public static function init() {
		add_action( 'admin_post_escf_save_group', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_escf_duplicate_group', array( __CLASS__, 'handle_duplicate' ) );
		add_action( 'admin_post_escf_move_field', array( __CLASS__, 'handle_move_field' ) );
	}

	/* Screen ----------------------------------------------------------- */

	public static function render( $key ) {
		$group = null;

		if ( '' !== $key ) {
			$stored = ESCF_Registry::get_db_groups();
			$group  = isset( $stored[ $key ] ) ? $stored[ $key ] : null;

			if ( ! $group ) {
				echo '<div class="wrap"><h1>' . esc_html__( 'Field Group', 'easysecure-custom-fields' ) . '</h1><div class="notice notice-error"><p>' . esc_html__( 'That field group is defined in code or a JSON file, so it cannot be edited here. Use Duplicate on the list to make an editable copy.', 'easysecure-custom-fields' ) . '</p></div></div>';
				return;
			}
		}

		$held = get_transient( self::held_key( $key ) );

		if ( $held ) {
			delete_transient( self::held_key( $key ) );
		}

		echo '<div class="wrap escfb-wrap"><h1>' . esc_html( $group ? __( 'Edit Field Group', 'easysecure-custom-fields' ) : __( 'Add Field Group', 'easysecure-custom-fields' ) ) . '</h1>';
		ESCF_Admin::notices();

		if ( $held && $held['errors'] ) {
			echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'The field group was not saved:', 'easysecure-custom-fields' ) . '</strong></p><ul>';

			foreach ( $held['errors'] as $message ) {
				echo '<li>' . esc_html( $message ) . '</li>';
			}

			echo '</ul></div>';
		}

		echo '<form id="escf-builder-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="escf_save_group" />';
		echo '<input type="hidden" name="escf_group_key" value="' . esc_attr( $key ) . '" />';
		echo '<input type="hidden" name="escf_group_json" id="escf-group-json" value="" />';
		wp_nonce_field( 'escf_save_group' );
		echo '<div id="escf-builder"><noscript><p>' . esc_html__( 'The field group editor needs JavaScript.', 'easysecure-custom-fields' ) . '</p></noscript></div>';
		echo '</form></div>';
	}

	public static function enqueue() {
		$key    = isset( $_GET['key'] ) ? sanitize_key( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$stored = ESCF_Registry::get_db_groups();
		$held   = get_transient( self::held_key( $key ) );

		if ( $held && ! empty( $held['data'] ) ) {
			$group = $held['data'];
		} elseif ( '' !== $key && isset( $stored[ $key ] ) ) {
			$group = self::to_builder( $stored[ $key ] );
		} else {
			$group = self::blank_group();
		}

		wp_enqueue_style( 'escf-builder', ESCF_URL . 'assets/css/builder.css', array(), ESCF_VERSION );
		wp_enqueue_script( 'escf-builder', ESCF_URL . 'assets/js/builder.js', array( 'jquery', 'jquery-ui-sortable' ), ESCF_VERSION, true );
		$targets = array();

		foreach ( $stored as $other_key => $other ) {
			if ( $other_key !== $key && is_array( $other ) && isset( $other['title'] ) ) {
				$targets[] = array( 'value' => $other_key, 'label' => $other['title'] );
			}
		}

		wp_localize_script(
			'escf-builder',
			'escfBuilder',
			array_merge(
				self::script_data( $group ),
				array(
					'groupKey'    => isset( $stored[ $key ] ) ? $key : '',
					'moveTargets' => $targets,
					'moveUrl'     => admin_url( 'admin-post.php' ),
					'moveNonce'   => wp_create_nonce( 'escf_move_field' ),
				)
			)
		);
	}

	private static function script_data( array $group ) {
		$types = array();

		foreach ( ESCF_Registry::get_types() as $slug => $type ) {
			$formats = array();

			foreach ( $type->formats() as $value => $label ) {
				$formats[] = array( 'value' => $value, 'label' => $label );
			}

			$types[ $slug ] = array(
				'label'    => $type->label,
				'category' => $type->category,
				'icon'     => $type->icon,
				'desc'     => $type->description,
				'stores'   => (bool) $type->stores_value,
				'bindable' => ESCF_Registry::bindable_type( $slug ),
				'openFormats' => (bool) $type->open_formats,
				'formats'  => $formats,
				'displayFormats' => self::format_list( $type->display_formats() ),
				'settings' => array_values( $type->settings() ),
			);
		}

		$groups = array();

		foreach ( ESCF_Registry::get_groups( true ) as $key => $other ) {
			$groups[] = array(
				'value'  => $key,
				'label'  => $other['title'],
				'fields' => array_map(
					function ( $f ) {
						return array( 'value' => $f['name'], 'label' => '' !== $f['label'] ? $f['label'] : $f['name'] );
					},
					array_values( array_filter( $other['fields'], function ( $f ) { return ESCF_Registry::stores_value( $f ); } ) )
				),
			);
		}

		return array(
			'group'          => $group,
			'groups'         => $groups,
			'types'          => $types,
			'categories'     => self::categories(),
			'lists'          => self::lists(),
			'cancelUrl'      => admin_url( 'admin.php?page=' . self::PAGE ),
			'locationParams' => self::location_params(),
			'locationValues' => self::location_values(),
			'i18n'           => self::strings(),
		);
	}

	/**
	 * Location rules in plain words, for the field group list.
	 *
	 * @param array $location OR groups of AND rules.
	 * @return array[] Same shape; each rule is array( 'param' => label, 'op' => 'is'|'is not', 'value' => label ).
	 */
	public static function describe_location( array $location ) {
		static $params = null;
		static $values = null;

		if ( null === $params ) {
			$params = array();

			foreach ( self::location_params() as $item ) {
				$params[ $item['value'] ] = $item['label'];
			}

			$values = self::location_values();
		}

		$out = array();

		foreach ( $location as $and_group ) {
			$rules = array();

			foreach ( $and_group as $rule ) {
				$value = (string) $rule['value'];

				foreach ( isset( $values[ $rule['param'] ] ) ? $values[ $rule['param'] ] : array() as $option ) {
					if ( (string) $option['value'] === $value ) {
						$value = $option['label'];
						break;
					}
				}

				$rules[] = array(
					'param' => isset( $params[ $rule['param'] ] ) ? $params[ $rule['param'] ] : $rule['param'],
					'op'    => '!=' === $rule['operator'] ? __( 'is not', 'easysecure-custom-fields' ) : __( 'is', 'easysecure-custom-fields' ),
					'value' => $value,
				);
			}

			if ( $rules ) {
				$out[] = $rules;
			}
		}

		return $out;
	}

	/**
	 * The groups in the type picker, in display order.
	 */
	private static function categories() {
		return array(
			array( 'value' => 'basic', 'label' => __( 'Basic', 'easysecure-custom-fields' ) ),
			array( 'value' => 'content', 'label' => __( 'Content', 'easysecure-custom-fields' ) ),
			array( 'value' => 'choice', 'label' => __( 'Choice', 'easysecure-custom-fields' ) ),
			array( 'value' => 'relational', 'label' => __( 'Relational', 'easysecure-custom-fields' ) ),
			array( 'value' => 'advanced', 'label' => __( 'Advanced', 'easysecure-custom-fields' ) ),
			array( 'value' => 'layout', 'label' => __( 'Layout', 'easysecure-custom-fields' ) ),
		);
	}

	/**
	 * The lists that per-field settings pick from.
	 */
	private static function lists() {
		$post_types = array();

		foreach ( ESCF_Picker::post_types() as $slug => $object ) {
			$post_types[] = array( 'value' => $slug, 'label' => $object->labels->singular_name );
		}

		$taxonomies = array();

		foreach ( get_taxonomies( array( 'show_ui' => true ), 'objects' ) as $slug => $object ) {
			$taxonomies[] = array( 'value' => $slug, 'label' => $object->labels->singular_name );
		}

		$roles = array();

		foreach ( wp_roles()->get_names() as $slug => $name ) {
			$roles[] = array( 'value' => $slug, 'label' => translate_user_role( $name ) );
		}

		$statuses = array(
			array( 'value' => 'publish', 'label' => __( 'Published', 'easysecure-custom-fields' ) ),
			array( 'value' => 'future', 'label' => __( 'Scheduled', 'easysecure-custom-fields' ) ),
			array( 'value' => 'draft', 'label' => __( 'Draft', 'easysecure-custom-fields' ) ),
			array( 'value' => 'pending', 'label' => __( 'Pending review', 'easysecure-custom-fields' ) ),
			array( 'value' => 'private', 'label' => __( 'Private', 'easysecure-custom-fields' ) ),
		);

		// Terms a post picker can be limited to; capped so a site with thousands of terms stays usable.
		$terms = array();

		foreach ( get_taxonomies( array( 'show_ui' => true ), 'objects' ) as $slug => $object ) {
			foreach ( get_terms( array( 'taxonomy' => $slug, 'hide_empty' => false, 'number' => 200 ) ) as $term ) {
				if ( $term instanceof WP_Term ) {
					$terms[] = array( 'value' => $slug . ':' . $term->term_id, 'label' => $object->labels->singular_name . ': ' . $term->name );
				}
			}
		}

		return array(
			'post_types' => $post_types,
			'taxonomies' => $taxonomies,
			'roles'      => $roles,
			'statuses'   => $statuses,
			'terms'      => $terms,
		);
	}

	private static function blank_group() {
		$rule = array(
			'param'    => 'post_type',
			'operator' => '==',
			'value'    => 'post',
		);

		// The Blocks screen links here to start a group for one block.
		$block = isset( $_GET['block'] ) ? sanitize_text_field( wp_unslash( $_GET['block'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

		if ( '' !== $block ) {
			$rule = array(
				'param'    => 'block',
				'operator' => '==',
				'value'    => $block,
			);
		}

		return array(
			'title'        => '',
			'position'     => 'normal',
			'priority'     => 'default',
			'show_in_rest' => false,
			'active'       => true,
			'menu_order'   => 0,
			'description'  => '',
			'style'        => 'default',
			'label_placement'       => 'top',
			'instruction_placement' => 'label',
			'hide_on_screen'        => array(),
			'fields'       => array(),
			'location'     => array( array( $rule ) ),
		);
	}

	private static function location_params() {
		return array(
			array( 'value' => 'post_type', 'label' => __( 'Post type', 'easysecure-custom-fields' ) ),
			array( 'value' => 'page_template', 'label' => __( 'Page template', 'easysecure-custom-fields' ) ),
			array( 'value' => 'post_template', 'label' => __( 'Post template', 'easysecure-custom-fields' ) ),
			array( 'value' => 'page_type', 'label' => __( 'Page type', 'easysecure-custom-fields' ) ),
			array( 'value' => 'page_parent', 'label' => __( 'Page parent', 'easysecure-custom-fields' ) ),
			array( 'value' => 'post_status', 'label' => __( 'Post status', 'easysecure-custom-fields' ) ),
			array( 'value' => 'post_format', 'label' => __( 'Post format', 'easysecure-custom-fields' ) ),
			array( 'value' => 'post_category', 'label' => __( 'Post category', 'easysecure-custom-fields' ) ),
			array( 'value' => 'post_taxonomy', 'label' => __( 'Post taxonomy (term)', 'easysecure-custom-fields' ) ),
			array( 'value' => 'post_id', 'label' => __( 'Post ID', 'easysecure-custom-fields' ) ),
			array( 'value' => 'attachment', 'label' => __( 'Attachment type', 'easysecure-custom-fields' ) ),
			array( 'value' => 'comment', 'label' => __( 'Comment', 'easysecure-custom-fields' ) ),
			array( 'value' => 'nav_menu_item', 'label' => __( 'Menu item', 'easysecure-custom-fields' ) ),
			array( 'value' => 'current_user', 'label' => __( 'Current user', 'easysecure-custom-fields' ) ),
			array( 'value' => 'user_role', 'label' => __( 'Current user role', 'easysecure-custom-fields' ) ),
			array( 'value' => 'options_page', 'label' => __( 'Options page', 'easysecure-custom-fields' ) ),
			array( 'value' => 'user_form', 'label' => __( 'User screen', 'easysecure-custom-fields' ) ),
			array( 'value' => 'edited_user_role', 'label' => __( 'Role of the user being edited', 'easysecure-custom-fields' ) ),
			array( 'value' => 'taxonomy', 'label' => __( 'Taxonomy (term screens)', 'easysecure-custom-fields' ) ),
			array( 'value' => 'block', 'label' => __( 'Block', 'easysecure-custom-fields' ) ),
		);
	}

	private static function location_values() {
		$post_types = array();

		foreach ( get_post_types( array( 'show_ui' => true ), 'objects' ) as $slug => $object ) {
			$post_types[] = array( 'value' => $slug, 'label' => $object->labels->singular_name );
		}

		$templates      = array( array( 'value' => 'default', 'label' => __( 'Default template', 'easysecure-custom-fields' ) ) );
		$post_templates = $templates;

		foreach ( wp_get_theme()->get_page_templates() as $file => $name ) {
			$templates[] = array( 'value' => $file, 'label' => $name );
		}

		// Templates for other post types, from the theme's files and (block themes) the custom templates in theme.json.
		foreach ( get_post_types( array( 'show_ui' => true ) ) as $type ) {
			if ( 'page' === $type ) {
				continue;
			}

			foreach ( wp_get_theme()->get_page_templates( null, $type ) as $file => $name ) {
				$post_templates[ $file ] = array( 'value' => $file, 'label' => $name );
			}
		}

		if ( function_exists( 'get_block_templates' ) ) {
			foreach ( get_block_templates( array(), 'wp_template' ) as $block_template ) {
				if ( empty( $block_template->is_custom ) ) {
					continue;
				}

				$entry  = array( 'value' => $block_template->slug, 'label' => $block_template->title );
				$for    = (array) $block_template->post_types;

				if ( ! $for || in_array( 'page', $for, true ) ) {
					$templates[ $block_template->slug ] = $entry;
				}

				if ( ! $for || array_diff( $for, array( 'page' ) ) ) {
					$post_templates[ $block_template->slug ] = $entry;
				}
			}
		}

		$templates      = array_values( $templates );
		$post_templates = array_values( $post_templates );

		$statuses = array();

		foreach ( get_post_stati( array(), 'objects' ) as $slug => $object ) {
			$statuses[] = array( 'value' => $slug, 'label' => $object->label );
		}

		$roles = array();

		foreach ( wp_roles()->get_names() as $slug => $name ) {
			$roles[] = array( 'value' => $slug, 'label' => translate_user_role( $name ) );
		}

		$pages = array();

		foreach ( ESCF_Registry::get_options_pages() as $slug => $page ) {
			$pages[] = array( 'value' => $slug, 'label' => $page['title'] );
		}

		$taxonomies = array();

		foreach ( get_taxonomies( array( 'show_ui' => true ), 'objects' ) as $slug => $object ) {
			$taxonomies[] = array( 'value' => $slug, 'label' => $object->labels->singular_name );
		}

		$blocks = array();

		foreach ( ESCF_Blocks::all() as $slug => $def ) {
			$blocks[] = array( 'value' => ESCF_Blocks::full_name( $slug ), 'label' => $def['title'] );
		}

		$formats = array( array( 'value' => 'standard', 'label' => __( 'Standard', 'easysecure-custom-fields' ) ) );

		foreach ( get_post_format_strings() as $slug => $label ) {
			if ( 'standard' !== $slug ) {
				$formats[] = array( 'value' => $slug, 'label' => $label );
			}
		}

		// Pages a rule can name as the parent; capped so a very large site stays usable.
		$parents = array( array( 'value' => '0', 'label' => __( '(no parent: top level)', 'easysecure-custom-fields' ) ) );

		foreach ( get_posts( array( 'post_type' => 'page', 'post_status' => array( 'publish', 'draft', 'private', 'pending', 'future' ), 'numberposts' => 200, 'orderby' => 'title', 'order' => 'ASC' ) ) as $page ) {
			$parents[] = array( 'value' => (string) $page->ID, 'label' => '' !== $page->post_title ? $page->post_title : '#' . $page->ID );
		}

		$categories = array();

		foreach ( get_terms( array( 'taxonomy' => 'category', 'hide_empty' => false, 'number' => 200 ) ) as $term ) {
			if ( $term instanceof WP_Term ) {
				$categories[] = array( 'value' => $term->slug, 'label' => $term->name );
			}
		}

		$post_terms = array();

		foreach ( get_taxonomies( array( 'show_ui' => true ), 'objects' ) as $slug => $object ) {
			foreach ( get_terms( array( 'taxonomy' => $slug, 'hide_empty' => false, 'number' => 200 ) ) as $term ) {
				if ( $term instanceof WP_Term ) {
					$post_terms[] = array( 'value' => $slug . ':' . $term->slug, 'label' => $object->labels->singular_name . ': ' . $term->name );
				}
			}
		}

		$comment_types = array( array( 'value' => 'all', 'label' => __( 'All comments', 'easysecure-custom-fields' ) ) );

		foreach ( get_post_types( array( 'show_ui' => true ), 'objects' ) as $slug => $object ) {
			if ( post_type_supports( $slug, 'comments' ) ) {
				/* translators: %s: post type name */
				$comment_types[] = array( 'value' => $slug, 'label' => sprintf( __( 'On a %s', 'easysecure-custom-fields' ), $object->labels->singular_name ) );
			}
		}

		$menus = array( array( 'value' => 'all', 'label' => __( 'All menus', 'easysecure-custom-fields' ) ) );

		foreach ( wp_get_nav_menus() as $menu ) {
			$menus[] = array( 'value' => $menu->slug, 'label' => $menu->name );
		}

		return array(
			'post_type'        => $post_types,
			'page_template'    => $templates,
			'post_template'    => $post_templates,
			'page_type'        => array(
				array( 'value' => 'front_page', 'label' => __( 'Front page', 'easysecure-custom-fields' ) ),
				array( 'value' => 'posts_page', 'label' => __( 'Posts page', 'easysecure-custom-fields' ) ),
				array( 'value' => 'top_level', 'label' => __( 'Top level page (no parent)', 'easysecure-custom-fields' ) ),
				array( 'value' => 'parent', 'label' => __( 'Parent page (has children)', 'easysecure-custom-fields' ) ),
				array( 'value' => 'child', 'label' => __( 'Child page (has a parent)', 'easysecure-custom-fields' ) ),
			),
			'page_parent'      => $parents,
			'post_format'      => $formats,
			'post_category'    => $categories,
			'post_taxonomy'    => $post_terms,
			'attachment'       => array(
				array( 'value' => 'all', 'label' => __( 'All file types', 'easysecure-custom-fields' ) ),
				array( 'value' => 'image', 'label' => __( 'Images', 'easysecure-custom-fields' ) ),
				array( 'value' => 'video', 'label' => __( 'Video', 'easysecure-custom-fields' ) ),
				array( 'value' => 'audio', 'label' => __( 'Audio', 'easysecure-custom-fields' ) ),
				array( 'value' => 'application/pdf', 'label' => __( 'PDF documents', 'easysecure-custom-fields' ) ),
				array( 'value' => 'image/jpeg', 'label' => __( 'JPEG images', 'easysecure-custom-fields' ) ),
				array( 'value' => 'image/png', 'label' => __( 'PNG images', 'easysecure-custom-fields' ) ),
			),
			'comment'          => $comment_types,
			'nav_menu_item'    => $menus,
			'current_user'     => array(
				array( 'value' => 'logged_in', 'label' => __( 'Logged in', 'easysecure-custom-fields' ) ),
				array( 'value' => 'viewing_front', 'label' => __( 'Viewing the front end', 'easysecure-custom-fields' ) ),
				array( 'value' => 'viewing_back', 'label' => __( 'Viewing the admin', 'easysecure-custom-fields' ) ),
			),
			'post_status'      => $statuses,
			'user_role'        => $roles,
			'options_page'     => $pages,
			'user_form'        => array(
				array( 'value' => 'all', 'label' => __( 'All user screens', 'easysecure-custom-fields' ) ),
				array( 'value' => 'add', 'label' => __( 'Add New User', 'easysecure-custom-fields' ) ),
				array( 'value' => 'edit', 'label' => __( 'Edit another user', 'easysecure-custom-fields' ) ),
				array( 'value' => 'profile', 'label' => __( 'Your own profile', 'easysecure-custom-fields' ) ),
			),
			'edited_user_role' => $roles,
			'taxonomy'         => $taxonomies,
			'block'            => $blocks,
		);
	}

	private static function strings() {
		return array(
			'showInRest'      => __( 'Show these fields in the REST API', 'easysecure-custom-fields' ),
			'showInRestHelp'  => __( 'Adds them to the "escf" object on posts, terms and users, and to the options endpoint. Anyone who can read the post, term or user can read these values, so leave it off for private data.', 'easysecure-custom-fields' ),
			'subFields'       => __( 'Sub fields', 'easysecure-custom-fields' ),
			'layouts'         => __( 'Layouts', 'easysecure-custom-fields' ),
			'layoutLabel'     => __( 'Layout label', 'easysecure-custom-fields' ),
			'layoutKey'       => __( 'Layout key', 'easysecure-custom-fields' ),
			'addLayout'       => __( 'Add layout', 'easysecure-custom-fields' ),
			'removeLayout'    => __( 'Remove layout', 'easysecure-custom-fields' ),
			'buttonLabel'     => __( 'Add button text', 'easysecure-custom-fields' ),
			'minRows'         => __( 'Minimum rows', 'easysecure-custom-fields' ),
			'maxRows'         => __( 'Maximum rows', 'easysecure-custom-fields' ),
			'minImages'       => __( 'Minimum images', 'easysecure-custom-fields' ),
			'maxImages'       => __( 'Maximum images', 'easysecure-custom-fields' ),
			'cloneGroup'      => __( 'Field group to clone', 'easysecure-custom-fields' ),
			'cloneSelect'     => __( '- Select a field group -', 'easysecure-custom-fields' ),
			'cloneHelp'       => __( 'The cloned fields appear as one block and are stored together under this field\'s name.', 'easysecure-custom-fields' ),
			'nestingLimit'    => __( 'This field is nested as deep as allowed, so it cannot hold more fields.', 'easysecure-custom-fields' ),
			'groupTitle'      => __( 'Field group title', 'easysecure-custom-fields' ),
			'fields'          => __( 'Fields', 'easysecure-custom-fields' ),
			'addField'        => __( 'Add field', 'easysecure-custom-fields' ),
			'noFields'        => __( 'No fields yet. Add the first one.', 'easysecure-custom-fields' ),
			'label'           => __( 'Label', 'easysecure-custom-fields' ),
			'name'            => __( 'Name', 'easysecure-custom-fields' ),
			'type'            => __( 'Type', 'easysecure-custom-fields' ),
			'nameHelp'        => __( 'Lowercase letters, numbers and underscores. This is the meta key your theme reads.', 'easysecure-custom-fields' ),
			'unnamed'         => __( '(no label)', 'easysecure-custom-fields' ),
			'edit'            => __( 'Edit', 'easysecure-custom-fields' ),
			'close'           => __( 'Close', 'easysecure-custom-fields' ),
			'duplicate'       => __( 'Duplicate', 'easysecure-custom-fields' ),
			'delete'          => __( 'Delete', 'easysecure-custom-fields' ),
			'confirmDelete'   => __( 'Delete this field? Saved values in posts are not removed.', 'easysecure-custom-fields' ),
			'dragToReorder'   => __( 'Drag to reorder', 'easysecure-custom-fields' ),
			'required'        => __( 'Required', 'easysecure-custom-fields' ),
			'instructions'    => __( 'Instructions', 'easysecure-custom-fields' ),
			'default'         => __( 'Default value', 'easysecure-custom-fields' ),
			'defaultMulti'    => __( 'Default value (comma separated)', 'easysecure-custom-fields' ),
			'placeholder'     => __( 'Placeholder', 'easysecure-custom-fields' ),
			'minlength'       => __( 'Minimum length', 'easysecure-custom-fields' ),
			'maxlength'       => __( 'Maximum length', 'easysecure-custom-fields' ),
			'pattern'         => __( 'Pattern (regular expression)', 'easysecure-custom-fields' ),
			'patternHelp'     => __( 'Written without delimiters, for example ^[a-z]+$', 'easysecure-custom-fields' ),
			'rows'            => __( 'Rows', 'easysecure-custom-fields' ),
			'min'             => __( 'Minimum value', 'easysecure-custom-fields' ),
			'max'             => __( 'Maximum value', 'easysecure-custom-fields' ),
			'step'            => __( 'Step', 'easysecure-custom-fields' ),
			'choices'         => __( 'Choices', 'easysecure-custom-fields' ),
			'choiceValue'     => __( 'Value', 'easysecure-custom-fields' ),
			'choiceLabel'     => __( 'Label', 'easysecure-custom-fields' ),
			'addChoice'       => __( 'Add choice', 'easysecure-custom-fields' ),
			'multiple'        => __( 'Allow multiple selections', 'easysecure-custom-fields' ),
			'allowNull'       => __( 'Allow an empty choice', 'easysecure-custom-fields' ),
			'layout'          => __( 'Layout', 'easysecure-custom-fields' ),
			'vertical'        => __( 'Vertical', 'easysecure-custom-fields' ),
			'horizontal'      => __( 'Horizontal', 'easysecure-custom-fields' ),
			'message'         => __( 'Checkbox text', 'easysecure-custom-fields' ),
			'mediaButtons'    => __( 'Show the Add Media button', 'easysecure-custom-fields' ),
			'width'           => __( 'Wrapper width (%)', 'easysecure-custom-fields' ),
			'wrapperClass'    => __( 'Wrapper CSS class', 'easysecure-custom-fields' ),
			'conditional'     => __( 'Conditional logic', 'easysecure-custom-fields' ),
			'enableCond'      => __( 'Show this field only if', 'easysecure-custom-fields' ),
			'orGroup'         => __( 'or', 'easysecure-custom-fields' ),
			'and'             => __( 'and', 'easysecure-custom-fields' ),
			'addOrGroup'      => __( 'Add rule group', 'easysecure-custom-fields' ),
			'selectField'     => __( '- Select a field -', 'easysecure-custom-fields' ),
			'isEqual'         => __( 'is equal to', 'easysecure-custom-fields' ),
			'isNotEqual'      => __( 'is not equal to', 'easysecure-custom-fields' ),
			'isEmpty'         => __( 'is empty', 'easysecure-custom-fields' ),
			'isNotEmpty'      => __( 'is not empty', 'easysecure-custom-fields' ),
			'contains'        => __( 'contains', 'easysecure-custom-fields' ),
			'notContains'     => __( 'does not contain', 'easysecure-custom-fields' ),
			'greaterThan'     => __( 'is greater than', 'easysecure-custom-fields' ),
			'lessThan'        => __( 'is less than', 'easysecure-custom-fields' ),
			'matchesPattern'  => __( 'matches pattern', 'easysecure-custom-fields' ),
			'wrapperId'       => __( 'Wrapper id', 'easysecure-custom-fields' ),
			'wrapperIdHelp'   => __( 'An id for the box around the field, for your own CSS or script. Letters, numbers, dashes and underscores. It is left off fields inside repeaters and other rows, where it would repeat.', 'easysecure-custom-fields' ),
			'allowBinding'    => __( 'Allow access in Block Bindings', 'easysecure-custom-fields' ),
			'allowBindingHelp' => __( 'Lets a paragraph, heading, image or button block show this field\'s value, with the "easysecure-custom-fields/field" binding source. Leave it off for private data.', 'easysecure-custom-fields' ),
			'condValue'       => __( 'Value', 'easysecure-custom-fields' ),
			'condHint'        => __( 'For a true/false field, use "is equal to" 1.', 'easysecure-custom-fields' ),
			'location'        => __( 'Location rules', 'easysecure-custom-fields' ),
			'showIf'          => __( 'Show this field group if', 'easysecure-custom-fields' ),
			'noOptions'       => __( '(none available)', 'easysecure-custom-fields' ),
			'remove'          => __( 'Remove', 'easysecure-custom-fields' ),
			'settings'        => __( 'Group settings', 'easysecure-custom-fields' ),
			'position'        => __( 'Position', 'easysecure-custom-fields' ),
			'posNormal'       => __( 'Normal (below the editor)', 'easysecure-custom-fields' ),
			'posSide'         => __( 'Side', 'easysecure-custom-fields' ),
			'posAdvanced'     => __( 'Advanced', 'easysecure-custom-fields' ),
			'allowCustom'     => __( 'Allow custom values', 'easysecure-custom-fields' ),
			'allowCustomHelp' => __( 'Editors can type a value that is not in the list.', 'easysecure-custom-fields' ),
			'saveCustom'      => __( 'Save custom values', 'easysecure-custom-fields' ),
			'saveCustomHelp'  => __( 'Add the typed values to the list for every later edit. Works on fields at the top level of a group.', 'easysecure-custom-fields' ),
			'toggleAll'       => __( 'Show a "toggle all" box', 'easysecure-custom-fields' ),
			'otherChoice'     => __( 'Add an "Other" choice', 'easysecure-custom-fields' ),
			'otherChoiceHelp' => __( 'Shows an extra option with a text box for any other answer.', 'easysecure-custom-fields' ),
			'saveOther'       => __( 'Save "Other" values', 'easysecure-custom-fields' ),
			'layoutLabel'     => __( 'Layout', 'easysecure-custom-fields' ),
			'layoutHoriz'     => __( 'Horizontal', 'easysecure-custom-fields' ),
			'layoutVert'      => __( 'Vertical', 'easysecure-custom-fields' ),
			'opacity'         => __( 'Allow opacity', 'easysecure-custom-fields' ),
			'opacityHelp'     => __( 'Adds an opacity slider. A colour with opacity is stored as rgba(r, g, b, a).', 'easysecure-custom-fields' ),
			'selectUi'        => __( 'Stylised select (searchable)', 'easysecure-custom-fields' ),
			'selectAjax'      => __( 'Load choices as you type', 'easysecure-custom-fields' ),
			'selectAjaxHelp'  => __( 'Best for very long lists. Needs the stylised select. Choices are searched on the server.', 'easysecure-custom-fields' ),
			'tfUi'            => __( 'Show as an on / off switch', 'easysecure-custom-fields' ),
			'tfOn'            => __( 'Text when on', 'easysecure-custom-fields' ),
			'tfOff'           => __( 'Text when off', 'easysecure-custom-fields' ),
			'termAppearance'  => __( 'Appearance', 'easysecure-custom-fields' ),
			'termPicker'      => __( 'Search box (best for many terms)', 'easysecure-custom-fields' ),
			'termCheckbox'    => __( 'Checkboxes (several terms)', 'easysecure-custom-fields' ),
			'termRadio'       => __( 'Radio buttons (one term)', 'easysecure-custom-fields' ),
			'termSelect'      => __( 'Drop-down (one term)', 'easysecure-custom-fields' ),
			'termMulti'       => __( 'Multi-select drop-down (several terms)', 'easysecure-custom-fields' ),
			'elementsLabel'   => __( 'Show in the list', 'easysecure-custom-fields' ),
			'elementThumb'    => __( 'Featured image', 'easysecure-custom-fields' ),
			'tabPlacement'    => __( 'Placement', 'easysecure-custom-fields' ),
			'tabTop'          => __( 'Across the top', 'easysecure-custom-fields' ),
			'tabLeft'         => __( 'Down the left', 'easysecure-custom-fields' ),
			'delayInit'       => __( 'Start the editor when clicked', 'easysecure-custom-fields' ),
			'delayHelp'       => __( 'Keeps the page quick when there are many editors: each one starts when you click it.', 'easysecure-custom-fields' ),
			'moveLabel'       => __( 'Move to another group', 'easysecure-custom-fields' ),
			'moveSelect'      => __( '- Choose a group -', 'easysecure-custom-fields' ),
			'moveButton'      => __( 'Move', 'easysecure-custom-fields' ),
			'moveHelp'        => __( 'Moves this field, as last saved, to the end of the other group. Save this group first if the field is new or changed. Conditional logic that points at fields left behind will need a look.', 'easysecure-custom-fields' ),
			'moveConfirm'     => __( 'Move this field now? Changes in the editor that are not saved are lost.', 'easysecure-custom-fields' ),
			'moveNoName'      => __( 'Save the group first: this field has no saved name yet.', 'easysecure-custom-fields' ),
			'cloneLayoutLabel' => __( 'How the fields are laid out', 'easysecure-custom-fields' ),
			'collapsedLabel'  => __( 'Collapsed row title', 'easysecure-custom-fields' ),
			'collapsedHelp'   => __( 'The sub field whose value is shown as the row title when the row is closed.', 'easysecure-custom-fields' ),
			'collapsedNone'   => __( '- Row number -', 'easysecure-custom-fields' ),
			'paginate'        => __( 'Show rows a page at a time', 'easysecure-custom-fields' ),
			'perPage'         => __( 'Rows per page', 'easysecure-custom-fields' ),
			'newLinesAsTyped' => __( 'As typed (no formatting)', 'easysecure-custom-fields' ),
			'mediaLibrary'    => __( 'Library', 'easysecure-custom-fields' ),
			'libAll'          => __( 'All media', 'easysecure-custom-fields' ),
			'libUploaded'     => __( 'Uploaded to this post', 'easysecure-custom-fields' ),
			'libHelp'         => __( 'Limits what the media picker lists. It does not stop a value being saved from elsewhere.', 'easysecure-custom-fields' ),
			'mimeTypes'       => __( 'Allowed file types', 'easysecure-custom-fields' ),
			'mimeTypesHelp'   => __( 'File extensions separated by commas. Leave empty to allow every type the field accepts.', 'easysecure-custom-fields' ),
			'minSize'         => __( 'Smallest file (MB)', 'easysecure-custom-fields' ),
			'maxSize'         => __( 'Largest file (MB)', 'easysecure-custom-fields' ),
			'minWidth'        => __( 'Narrowest (px)', 'easysecure-custom-fields' ),
			'maxWidth'        => __( 'Widest (px)', 'easysecure-custom-fields' ),
			'minHeight'       => __( 'Shortest (px)', 'easysecure-custom-fields' ),
			'maxHeight'       => __( 'Tallest (px)', 'easysecure-custom-fields' ),
			'limitsHelp'      => __( 'Leave a limit empty for no limit. Files outside the limits are refused in the picker and again when the post is saved.', 'easysecure-custom-fields' ),
			'previewSize'     => __( 'Preview size', 'easysecure-custom-fields' ),
			'previewHelp'     => __( 'How big the picked image looks in the editor. It does not change what the theme receives.', 'easysecure-custom-fields' ),
			'previewThumb'    => __( 'Thumbnail', 'easysecure-custom-fields' ),
			'previewMedium'   => __( 'Medium', 'easysecure-custom-fields' ),
			'previewLarge'    => __( 'Large', 'easysecure-custom-fields' ),
			'previewFull'     => __( 'Full size', 'easysecure-custom-fields' ),
			'insertLabel'     => __( 'Add new images', 'easysecure-custom-fields' ),
			'insertAppend'    => __( 'At the end', 'easysecure-custom-fields' ),
			'insertPrepend'   => __( 'At the start', 'easysecure-custom-fields' ),
			'posAfterTitle'   => __( 'High (after the title)', 'easysecure-custom-fields' ),
			'posAfterTitleHelp' => __( '"High (after the title)" shows the group under the title on the classic editor. The block editor has no such place, so there it goes to the top of the main column.', 'easysecure-custom-fields' ),
			'active'          => __( 'Active', 'easysecure-custom-fields' ),
			'activeHelp'      => __( 'Switch off to stop this group appearing and to leave its fields out of the data functions and REST API. Nothing stored is deleted.', 'easysecure-custom-fields' ),
			'menuOrder'       => __( 'Order number', 'easysecure-custom-fields' ),
			'menuOrderHelp'   => __( 'Groups with a lower number come first when several show on one screen.', 'easysecure-custom-fields' ),
			'description'     => __( 'Description', 'easysecure-custom-fields' ),
			'descriptionHelp' => __( 'A note for admins, shown in the field group list. Visitors and editors never see it.', 'easysecure-custom-fields' ),
			'style'           => __( 'Style', 'easysecure-custom-fields' ),
			'styleStandard'   => __( 'Standard (metabox)', 'easysecure-custom-fields' ),
			'styleSeamless'   => __( 'Seamless (no metabox)', 'easysecure-custom-fields' ),
			'labelPlacement'  => __( 'Label placement', 'easysecure-custom-fields' ),
			'labelTop'        => __( 'Top aligned', 'easysecure-custom-fields' ),
			'labelLeft'       => __( 'Left aligned', 'easysecure-custom-fields' ),
			'instrPlacement'  => __( 'Instruction placement', 'easysecure-custom-fields' ),
			'instrLabel'      => __( 'Below labels', 'easysecure-custom-fields' ),
			'instrField'      => __( 'Below fields', 'easysecure-custom-fields' ),
			'hideOnScreen'    => __( 'Hide on screen', 'easysecure-custom-fields' ),
			'hideOnScreenHelp' => __( 'Tick the parts of the post edit screen to take away when this group shows. The block editor cannot hide the content area, the slug, the author or the format.', 'easysecure-custom-fields' ),
			'hideItems'       => array(
				'editor'          => __( 'Content editor', 'easysecure-custom-fields' ),
				'excerpt'         => __( 'Excerpt', 'easysecure-custom-fields' ),
				'discussion'      => __( 'Discussion', 'easysecure-custom-fields' ),
				'comments'        => __( 'Comments', 'easysecure-custom-fields' ),
				'revisions'       => __( 'Revisions', 'easysecure-custom-fields' ),
				'slug'            => __( 'Slug', 'easysecure-custom-fields' ),
				'author'          => __( 'Author', 'easysecure-custom-fields' ),
				'format'          => __( 'Format', 'easysecure-custom-fields' ),
				'page_attributes' => __( 'Page attributes', 'easysecure-custom-fields' ),
				'featured_image'  => __( 'Featured image', 'easysecure-custom-fields' ),
				'categories'      => __( 'Categories', 'easysecure-custom-fields' ),
				'tags'            => __( 'Tags', 'easysecure-custom-fields' ),
				'send_trackbacks' => __( 'Send trackbacks', 'easysecure-custom-fields' ),
				'custom_fields'   => __( 'Custom fields', 'easysecure-custom-fields' ),
			),
			'locationNote'    => __( 'Rules are checked when the screen loads and when it is saved. Changing a template, parent, format or category in the editor applies after you save.', 'easysecure-custom-fields' ),
			'priority'        => __( 'Priority', 'easysecure-custom-fields' ),
			'prioHigh'        => __( 'High', 'easysecure-custom-fields' ),
			'prioDefault'     => __( 'Default', 'easysecure-custom-fields' ),
			'prioLow'         => __( 'Low', 'easysecure-custom-fields' ),
			'is'              => __( 'is', 'easysecure-custom-fields' ),
			'save'            => __( 'Save field group', 'easysecure-custom-fields' ),
			'eg'              => __( 'e.g.', 'easysecure-custom-fields' ),
			'tabValidation'   => __( 'Validation', 'easysecure-custom-fields' ),
			'choicesHelp'     => __( 'One choice per line. Write value : Label to set both, for example red : Red. A line without a colon uses the same text for both.', 'easysecure-custom-fields' ),
			'defaultNone'     => __( '- None -', 'easysecure-custom-fields' ),
			'returnValue'     => __( 'Return value', 'easysecure-custom-fields' ),
			'returnValueHelp' => __( 'What escf_get_field() gives back on the front end.', 'easysecure-custom-fields' ),
			'formatCustom'    => __( 'Custom', 'easysecure-custom-fields' ),
			'formatCustomHelp' => __( 'Any PHP date format, for example d M Y.', 'easysecure-custom-fields' ),
			'display'         => __( 'Layout', 'easysecure-custom-fields' ),
			'displayBlock'    => __( 'Block', 'easysecure-custom-fields' ),
			'displayTable'    => __( 'Table', 'easysecure-custom-fields' ),
			'displayRow'      => __( 'Row', 'easysecure-custom-fields' ),
			'displayHelp'     => __( 'Block stacks the fields. Table puts them in columns with one set of labels. Row puts them side by side with labels in every row.', 'easysecure-custom-fields' ),
			'cloneDisplay'    => __( 'Display', 'easysecure-custom-fields' ),
			'cloneAsGroup'    => __( 'Group (shown as one block)', 'easysecure-custom-fields' ),
			'cloneSeamless'   => __( 'Seamless (the cloned fields join this group)', 'easysecure-custom-fields' ),
			'cloneDisplayHelp' => __( 'A group is stored as one value under this field\'s name. Seamless replaces this field with the cloned fields, each stored under its own name.', 'easysecure-custom-fields' ),
			'prefixLabel'     => __( 'Prefix field labels', 'easysecure-custom-fields' ),
			'prefixLabelHelp' => __( 'Seamless only. Puts this field\'s label before each cloned label.', 'easysecure-custom-fields' ),
			'prefixName'      => __( 'Prefix field names', 'easysecure-custom-fields' ),
			'prefixNameHelp'  => __( 'Seamless only. Puts this field\'s name before each cloned name, for example contact_phone.', 'easysecure-custom-fields' ),
			'prepend'         => __( 'Prepend', 'easysecure-custom-fields' ),
			'prependHelp'     => __( 'Text shown before the input, for example $.', 'easysecure-custom-fields' ),
			'append'          => __( 'Append', 'easysecure-custom-fields' ),
			'appendHelp'      => __( 'Text shown after the input, for example kg.', 'easysecure-custom-fields' ),
			'editorTabs'      => __( 'Editor tabs', 'easysecure-custom-fields' ),
			'tabsAll'         => __( 'Visual and Text', 'easysecure-custom-fields' ),
			'tabsVisual'      => __( 'Visual only', 'easysecure-custom-fields' ),
			'tabsText'        => __( 'Text only', 'easysecure-custom-fields' ),
			'toolbar'         => __( 'Toolbar', 'easysecure-custom-fields' ),
			'toolbarFull'     => __( 'Full', 'easysecure-custom-fields' ),
			'toolbarBasic'    => __( 'Basic', 'easysecure-custom-fields' ),
			'newLines'        => __( 'New lines', 'easysecure-custom-fields' ),
			'newLinesAuto'    => __( 'Add paragraphs automatically', 'easysecure-custom-fields' ),
			'newLinesBr'      => __( 'Add line breaks automatically', 'easysecure-custom-fields' ),
			'newLinesNone'    => __( 'No formatting', 'easysecure-custom-fields' ),
			'embedWidth'      => __( 'Embed width', 'easysecure-custom-fields' ),
			'embedHeight'     => __( 'Embed height', 'easysecure-custom-fields' ),
			'pixelsHelp'      => __( 'In pixels. Leave empty for the default.', 'easysecure-custom-fields' ),
			'postStatus'      => __( 'Post status', 'easysecure-custom-fields' ),
			'postStatusHelp'  => __( 'Leave all unticked to allow every status.', 'easysecure-custom-fields' ),
			'filtersLabel'    => __( 'Filters', 'easysecure-custom-fields' ),
			'filterSearch'    => __( 'Search box', 'easysecure-custom-fields' ),
			'filterType'      => __( 'Post type menu', 'easysecure-custom-fields' ),
			'filtersHelp'     => __( 'Controls shown above the list of posts to choose from.', 'easysecure-custom-fields' ),
			/* translators: %s: field type name */
			'typeSettings'    => __( '%s settings', 'easysecure-custom-fields' ),
			'ticked'          => __( 'Ticked by default', 'easysecure-custom-fields' ),
			'createTerms'     => __( 'Create terms', 'easysecure-custom-fields' ),
			'createTermsHelp' => __( 'Allow new terms to be created while editing.', 'easysecure-custom-fields' ),
			'saveTerms'       => __( 'Save terms', 'easysecure-custom-fields' ),
			'saveTermsHelp'   => __( 'Also connect the chosen terms to the post itself.', 'easysecure-custom-fields' ),
			'loadTerms'       => __( 'Load terms', 'easysecure-custom-fields' ),
			'loadTermsHelp'   => __( 'Read the value from the post\'s own terms instead of the saved value.', 'easysecure-custom-fields' ),
			'displayFormat'   => __( 'Display format', 'easysecure-custom-fields' ),
			'displayFormatHelp' => __( 'How the date is typed and shown while editing.', 'easysecure-custom-fields' ),
			'firstDay'        => __( 'Week starts on', 'easysecure-custom-fields' ),
			'daySun'          => __( 'Sunday', 'easysecure-custom-fields' ),
			'dayMon'          => __( 'Monday', 'easysecure-custom-fields' ),
			'dayTue'          => __( 'Tuesday', 'easysecure-custom-fields' ),
			'dayWed'          => __( 'Wednesday', 'easysecure-custom-fields' ),
			'dayThu'          => __( 'Thursday', 'easysecure-custom-fields' ),
			'dayFri'          => __( 'Friday', 'easysecure-custom-fields' ),
			'daySat'          => __( 'Saturday', 'easysecure-custom-fields' ),
			'multiExpand'     => __( 'Multi-expand', 'easysecure-custom-fields' ),
			'multiExpandHelp' => __( 'Allow this accordion to open without closing the others.', 'easysecure-custom-fields' ),
			'endpoint'        => __( 'Endpoint', 'easysecure-custom-fields' ),
			'tabEndpointHelp' => __( 'Ends the tabs above it. This tab is not shown, and the fields after it are always visible.', 'easysecure-custom-fields' ),
			'accordionEndpointHelp' => __( 'Ends the accordion above it. This accordion is not shown, and the fields after it are not tucked away.', 'easysecure-custom-fields' ),
			'termsFilter'     => __( 'Filter by terms', 'easysecure-custom-fields' ),
			'termsFilterHelp' => __( 'Only posts that have one of these terms can be chosen. Hold Ctrl or Cmd to pick several. Leave empty for no limit.', 'easysecure-custom-fields' ),
			'filterTerm'      => __( 'Term menu', 'easysecure-custom-fields' ),
			'cloneFields'     => __( 'Fields to clone', 'easysecure-custom-fields' ),
			'cloneFieldsHelp' => __( 'Leave all unticked to clone every field of the group.', 'easysecure-custom-fields' ),
			'layoutMin'       => __( 'Minimum rows', 'easysecure-custom-fields' ),
			'layoutMax'       => __( 'Maximum rows', 'easysecure-custom-fields' ),
			'preview'         => __( 'Preview', 'easysecure-custom-fields' ),
			'previewHelp'     => __( 'How this field will look when someone fills it in.', 'easysecure-custom-fields' ),
			'rowsHelpEditor'  => __( 'Height of the editor, in lines.', 'easysecure-custom-fields' ),
			'addRow'          => __( 'Add row', 'easysecure-custom-fields' ),
			'selectImage'     => __( 'Select image', 'easysecure-custom-fields' ),
			'selectFile'      => __( 'Select file', 'easysecure-custom-fields' ),
			'addImages'       => __( 'Add images', 'easysecure-custom-fields' ),
			'noGroup'         => __( '(no group chosen)', 'easysecure-custom-fields' ),
			/* translators: %s: title of the field group */
			'fieldsFrom'      => __( 'Fields from: %s', 'easysecure-custom-fields' ),
			'choiceOne'       => __( 'First choice', 'easysecure-custom-fields' ),
			'choiceTwo'       => __( 'Second choice', 'easysecure-custom-fields' ),
			'subFieldSample'  => __( 'Sub field', 'easysecure-custom-fields' ),
			'instructionsHelp' => __( 'A hint shown under the label while someone fills this in. It is not a rule.', 'easysecure-custom-fields' ),
			'defaultHelp'     => __( 'Used until a value has been saved.', 'easysecure-custom-fields' ),
			'placeholderHelp' => __( 'Grey text inside the empty input. It disappears when typing starts.', 'easysecure-custom-fields' ),
			'requiredToggle'  => __( 'Make this field required', 'easysecure-custom-fields' ),
			'requiredHelp'    => __( 'Saving is refused with a message while it is empty.', 'easysecure-custom-fields' ),
			'messageHelp'     => __( 'Shown in the form exactly as written. Line breaks are kept.', 'easysecure-custom-fields' ),
			'minlengthHelp'   => __( 'Fewest characters allowed.', 'easysecure-custom-fields' ),
			'maxlengthHelp'   => __( 'Most characters allowed.', 'easysecure-custom-fields' ),
			'rowsHelp'        => __( 'How many lines tall the box is.', 'easysecure-custom-fields' ),
			'minHelp'         => __( 'Smallest allowed. Leave empty for no limit.', 'easysecure-custom-fields' ),
			'maxHelp'         => __( 'Largest allowed. Leave empty for no limit.', 'easysecure-custom-fields' ),
			'stepHelp'        => __( 'The amount the value moves by, for example 1 or 0.5.', 'easysecure-custom-fields' ),
			'widthHelp'       => __( 'Percent of the row. 50 puts two fields side by side. Leave empty for full width.', 'easysecure-custom-fields' ),
			'classHelp'       => __( 'Added to the field\'s wrapper so your CSS can target it.', 'easysecure-custom-fields' ),
			'cancel'          => __( 'Cancel', 'easysecure-custom-fields' ),
			/* translators: %d: number of fields */
			'fieldCount'      => __( '%d fields', 'easysecure-custom-fields' ),
			'fieldOne'        => __( '1 field', 'easysecure-custom-fields' ),
			'emptyTitle'      => __( 'Add your first field', 'easysecure-custom-fields' ),
			'emptyText'       => __( 'Fields are the inputs people fill in. Choose a type, give it a label, and you are done.', 'easysecure-custom-fields' ),
			'tabGeneral'      => __( 'General', 'easysecure-custom-fields' ),
			'tabSettings'     => __( 'Settings', 'easysecure-custom-fields' ),
			'tabPresentation' => __( 'Presentation', 'easysecure-custom-fields' ),
			'tabLogic'        => __( 'Conditional logic', 'easysecure-custom-fields' ),
			'fieldType'       => __( 'Field type', 'easysecure-custom-fields' ),
			'searchTypes'     => __( 'Type to search…', 'easysecure-custom-fields' ),
			'browseFields'    => __( 'Browse fields', 'easysecure-custom-fields' ),
			'allTypes'        => __( 'All', 'easysecure-custom-fields' ),
			'noTypes'         => __( 'No field types match.', 'easysecure-custom-fields' ),
			'closeBrowse'     => __( 'Close', 'easysecure-custom-fields' ),
			'postTypes'       => __( 'Post types', 'easysecure-custom-fields' ),
			'postTypesHelp'   => __( 'Leave all unticked to allow every post type.', 'easysecure-custom-fields' ),
			'rolesLabel'      => __( 'Roles', 'easysecure-custom-fields' ),
			'rolesHelp'       => __( 'Leave all unticked to allow every user.', 'easysecure-custom-fields' ),
			'taxonomyLabel'   => __( 'Taxonomy', 'easysecure-custom-fields' ),
			'taxonomySelect'  => __( '- Select a taxonomy -', 'easysecure-custom-fields' ),
			'returnFormat'    => __( 'Return format', 'easysecure-custom-fields' ),
			'returnHelp'      => __( 'What escf_get_field() gives back.', 'easysecure-custom-fields' ),
			'minItems'        => __( 'Minimum items', 'easysecure-custom-fields' ),
			'maxItems'        => __( 'Maximum items', 'easysecure-custom-fields' ),
			'openByDefault'   => __( 'Open when the page loads', 'easysecure-custom-fields' ),
			'badgeRequired'   => __( 'Required', 'easysecure-custom-fields' ),
			'badgeLogic'      => __( 'Conditional', 'easysecure-custom-fields' ),
			'messageBody'     => __( 'Message', 'easysecure-custom-fields' ),
			'noSettings'      => __( 'This field type has no extra settings.', 'easysecure-custom-fields' ),
			'locationHelp'    => __( 'Choose where this group of fields appears.', 'easysecure-custom-fields' ),
			'addCondition'    => __( 'Add condition', 'easysecure-custom-fields' ),
			'categories'      => __( 'Categories', 'easysecure-custom-fields' ),
			'isNot'           => __( 'is not', 'easysecure-custom-fields' ),
		);
	}

	/* Saving ----------------------------------------------------------- */

	public static function handle_save() {
		self::require_cap();
		check_admin_referer( 'escf_save_group' );

		$key    = isset( $_POST['escf_group_key'] ) ? sanitize_key( wp_unslash( $_POST['escf_group_key'] ) ) : '';
		$json   = isset( $_POST['escf_group_json'] ) ? wp_unslash( $_POST['escf_group_json'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$data   = json_decode( (string) $json, true );
		$stored = ESCF_Registry::get_db_groups();

		if ( '' !== $key && ! isset( $stored[ $key ] ) ) {
			wp_die( esc_html__( 'That field group cannot be edited.', 'easysecure-custom-fields' ), 400 );
		}

		if ( ! is_array( $data ) ) {
			self::fail( $key, array(), array( __( 'The editor sent data that could not be read. Reload the page and try again.', 'easysecure-custom-fields' ) ) );
		}

		list( $group, $errors ) = self::validate( $data );

		if ( $errors ) {
			self::fail( $key, $data, $errors );
		}

		$group['key'] = '' !== $key ? $key : self::unique_key( $group['title'] );

		ESCF_Registry::save_db_group( $group );
		ESCF_Admin::redirect( self::PAGE, array( 'escf-notice' => 'saved' ) );
	}

	/**
	 * Makes an editable copy of any field group (editor, code or JSON file).
	 *
	 * @param string $key Group key.
	 * @return string|null The new group's key, or null when the group does not exist.
	 */
	public static function duplicate_group( $key ) {
		$source = ESCF_Registry::get_group( $key );

		if ( ! $source ) {
			return null;
		}

		unset( $source['source'] );

		/* translators: %s: field group title */
		$source['title'] = sprintf( __( '%s (copy)', 'easysecure-custom-fields' ), $source['title'] );
		$source['key']   = self::unique_key( $source['title'] );

		ESCF_Registry::save_db_group( $source );

		return $source['key'];
	}

	public static function handle_duplicate() {
		self::require_cap();

		$key = isset( $_GET['key'] ) ? sanitize_key( wp_unslash( $_GET['key'] ) ) : '';

		check_admin_referer( 'escf_duplicate_group_' . $key );

		$copy = self::duplicate_group( $key );

		if ( ! $copy ) {
			wp_die( esc_html__( 'Field group not found.', 'easysecure-custom-fields' ), 404 );
		}

		ESCF_Admin::redirect( self::PAGE, array( 'action' => 'edit', 'key' => $copy, 'escf-notice' => 'duplicated' ) );
	}

	/**
	 * Moves one top-level field from a group built in the editor to another. The field is taken from
	 * the saved copy, so it has to be saved first.
	 */
	public static function handle_move_field() {
		self::require_cap();
		check_admin_referer( 'escf_move_field' );

		$key    = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
		$name   = isset( $_POST['field'] ) ? ESCF_Registry::clean_key( sanitize_text_field( wp_unslash( $_POST['field'] ) ) ) : '';
		$target = isset( $_POST['target'] ) ? sanitize_key( wp_unslash( $_POST['target'] ) ) : '';
		$result = self::move_field( $key, $name, $target );

		ESCF_Admin::redirect( self::PAGE, array( 'action' => 'edit', 'key' => $key, 'escf-notice' => $result ) );
	}

	/**
	 * @return string Notice slug: moved, move-missing, move-conflict or move-last.
	 */
	public static function move_field( $key, $name, $target ) {
		$stored = ESCF_Registry::get_db_groups();

		if ( '' === $name || $key === $target || ! isset( $stored[ $key ], $stored[ $target ] ) || ! is_array( $stored[ $key ] ) || ! is_array( $stored[ $target ] ) ) {
			return 'move-missing';
		}

		$source = $stored[ $key ];
		$dest   = $stored[ $target ];
		$index  = null;

		foreach ( $source['fields'] as $i => $field ) {
			if ( $field['name'] === $name ) {
				$index = $i;
			}
		}

		if ( null === $index ) {
			return 'move-missing'; // Not saved yet, or not at the top level.
		}

		if ( count( $source['fields'] ) < 2 ) {
			return 'move-last';
		}

		foreach ( $dest['fields'] as $field ) {
			if ( $field['name'] === $name ) {
				return 'move-conflict';
			}
		}

		$moving           = $source['fields'][ $index ];
		$dest['fields'][] = $moving;
		array_splice( $source['fields'], $index, 1 );

		ESCF_Registry::save_db_group( $dest );
		ESCF_Registry::save_db_group( $source );

		return 'moved';
	}

	private static function fail( $key, array $data, array $errors ) {
		set_transient( self::held_key( $key ), array( 'data' => $data, 'errors' => $errors ), MINUTE_IN_SECONDS * 10 );

		ESCF_Admin::redirect( self::PAGE, '' === $key ? array( 'action' => 'add' ) : array( 'action' => 'edit', 'key' => $key ) );
	}

	/**
	 * @param array $data Group as posted by the editor.
	 * @return array{0: array|null, 1: string[]} Normalised group (key not yet set) and error messages.
	 */
	public static function validate( array $data ) {
		$errors = array();
		$title  = sanitize_text_field( isset( $data['title'] ) && is_scalar( $data['title'] ) ? (string) $data['title'] : '' );

		if ( '' === $title ) {
			$errors[] = __( 'Enter a title for the field group.', 'easysecure-custom-fields' );
		}

		$input_fields = isset( $data['fields'] ) && is_array( $data['fields'] ) ? array_values( $data['fields'] ) : array();

		if ( ! $input_fields ) {
			$errors[] = __( 'Add at least one field.', 'easysecure-custom-fields' );
		}

		$fields   = self::validate_fields( $input_fields, 1, $errors, '' );
		$location = self::validate_location( isset( $data['location'] ) ? $data['location'] : array(), $errors );

		if ( $errors ) {
			return array( null, $errors );
		}

		$group = ESCF_Registry::normalize_group(
			array(
				'key'      => 'pending',
				'title'    => $title,
				'position' => isset( $data['position'] ) ? $data['position'] : 'normal',
				'priority' => isset( $data['priority'] ) ? $data['priority'] : 'default',
				'show_in_rest' => ! empty( $data['show_in_rest'] ),
				'active'       => ! isset( $data['active'] ) || ! empty( $data['active'] ),
				'menu_order'   => isset( $data['menu_order'] ) ? $data['menu_order'] : 0,
				'description'  => isset( $data['description'] ) ? $data['description'] : '',
				'style'        => isset( $data['style'] ) ? $data['style'] : 'default',
				'label_placement'       => isset( $data['label_placement'] ) ? $data['label_placement'] : 'top',
				'instruction_placement' => isset( $data['instruction_placement'] ) ? $data['instruction_placement'] : 'label',
				'hide_on_screen'        => isset( $data['hide_on_screen'] ) ? $data['hide_on_screen'] : array(),
				'fields'   => $fields,
				'location' => $location,
			)
		);

		if ( ! $group ) {
			return array( null, array( __( 'The field group could not be saved.', 'easysecure-custom-fields' ) ) );
		}

		return array( $group, array() );
	}

	/**
	 * Validates one list of fields: a group's own fields, a repeater's sub
	 * fields or one flexible content layout's sub fields.
	 *
	 * @param array  $input_fields Posted fields.
	 * @param int    $depth        Nesting level, 1 for a group's own fields.
	 * @param array  $errors       Collects messages.
	 * @param string $prefix       Parent field description, for messages.
	 * @return array[] Valid fields (not yet normalised).
	 */
	private static function validate_fields( array $input_fields, $depth, array &$errors, $prefix ) {
		$fields = array();
		$names  = array();

		foreach ( array_values( $input_fields ) as $index => $input ) {
			$field = self::validate_field( is_array( $input ) ? $input : array(), $index + 1, $names, $errors, $depth, $prefix );

			if ( $field ) {
				$fields[] = $field;
			}
		}

		foreach ( $fields as $field ) {
			foreach ( $field['conditional'] as $and_group ) {
				foreach ( $and_group as $rule ) {
					if ( ! in_array( $rule['field'], $names, true ) || $rule['field'] === $field['name'] ) {
						/* translators: 1: field label, 2: referenced field name */
						$errors[] = sprintf( __( '%1$s: the conditional logic refers to "%2$s", which is not another field in the same list.', 'easysecure-custom-fields' ), $prefix . self::describe( $field ), $rule['field'] );
					}
				}
			}
		}

		return $fields;
	}

	private static function validate_field( array $input, $number, array &$names, array &$errors, $depth = 1, $prefix = '' ) {
		$label = sanitize_text_field( isset( $input['label'] ) && is_scalar( $input['label'] ) ? (string) $input['label'] : '' );
		$name  = isset( $input['name'] ) && is_scalar( $input['name'] ) ? trim( (string) $input['name'] ) : '';
		$type  = isset( $input['type'] ) && is_scalar( $input['type'] ) ? sanitize_key( (string) $input['type'] ) : '';
		/* translators: %d: position of the field in its list */
		$ref   = $prefix . ( '' !== $label ? $label : sprintf( __( 'Field %d', 'easysecure-custom-fields' ), $number ) );
		$ok    = true;

		if ( '' === $label ) {
			$errors[] = sprintf( /* translators: %s: field reference */ __( '%s needs a label.', 'easysecure-custom-fields' ), $ref );
			$ok       = false;
		}

		if ( '' === $name ) {
			$errors[] = sprintf( /* translators: %s: field reference */ __( '%s needs a name.', 'easysecure-custom-fields' ), $ref );
			$ok       = false;
		} elseif ( 1 !== preg_match( '/^[a-z0-9_]+$/', $name ) ) {
			$errors[] = sprintf( /* translators: %s: field reference */ __( '%s: the name may only contain lowercase letters, numbers and underscores.', 'easysecure-custom-fields' ), $ref );
			$ok       = false;
		} elseif ( 0 === strpos( $name, '_' ) ) {
			$errors[] = sprintf( /* translators: %s: field reference */ __( '%s: the name cannot start with an underscore.', 'easysecure-custom-fields' ), $ref );
			$ok       = false;
		} elseif ( in_array( $name, $names, true ) ) {
			$errors[] = sprintf( /* translators: 1: field reference, 2: field name */ __( '%1$s: the name "%2$s" is used by another field in the same list.', 'easysecure-custom-fields' ), $ref, $name );
			$ok       = false;
		} else {
			$names[] = $name;
		}

		$object = ESCF_Registry::get_type( $type );

		if ( ! $object ) {
			$errors[] = sprintf( /* translators: %s: field reference */ __( '%s has an unknown field type.', 'easysecure-custom-fields' ), $ref );
			return null;
		}

		$settings = $object->settings();
		$field    = array(
			'name'         => $name,
			'label'        => $label,
			'type'         => $type,
			'instructions' => isset( $input['instructions'] ) ? $input['instructions'] : '',
			'required'     => ! empty( $input['required'] ),
			'wrapper'      => array(
				'width' => isset( $input['width'] ) ? (int) $input['width'] : 0,
				'class' => isset( $input['class'] ) && is_scalar( $input['class'] ) ? (string) $input['class'] : '',
				'id'    => isset( $input['wrapper_id'] ) && is_scalar( $input['wrapper_id'] ) ? (string) $input['wrapper_id'] : '',
			),
			'conditional'  => ESCF_Registry::normalize_conditional( isset( $input['conditional'] ) ? $input['conditional'] : array() ),
			'allow_binding' => ! empty( $input['allow_binding'] ),
		);

		// Conditional logic that could never work is better refused now than silently ignored later.
		foreach ( $field['conditional'] as $and_group ) {
			foreach ( $and_group as $rule ) {
				if ( 'matches' === $rule['operator'] && ( '' === $rule['value'] || false === @preg_match( ESCF_Registry::regex( $rule['value'] ), '' ) ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
					$errors[] = sprintf( /* translators: %s: field reference */ __( '%s has conditional logic with a pattern that is not valid.', 'easysecure-custom-fields' ), $ref );
					$ok       = false;
				}

				if ( in_array( $rule['operator'], array( '>', '<' ), true ) && ! is_numeric( trim( $rule['value'] ) ) ) {
					$errors[] = sprintf( /* translators: %s: field reference */ __( '%s has conditional logic that compares with something that is not a number.', 'easysecure-custom-fields' ), $ref );
					$ok       = false;
				}
			}
		}

		foreach ( array( 'placeholder', 'minlength', 'maxlength', 'pattern', 'rows', 'min', 'max', 'step', 'multiple', 'allow_null', 'layout', 'message', 'media_buttons', 'button_label' ) as $option ) {
			if ( in_array( $option, $settings, true ) && isset( $input[ $option ] ) && is_scalar( $input[ $option ] ) ) {
				$field[ $option ] = $input[ $option ];
			}
		}

		if ( in_array( 'post_types', $settings, true ) ) {
			$field['post_types'] = self::pick_slugs( isset( $input['post_types'] ) ? $input['post_types'] : array(), array_keys( ESCF_Picker::post_types() ) );
		}

		if ( in_array( 'roles', $settings, true ) ) {
			$field['roles'] = self::pick_slugs( isset( $input['roles'] ) ? $input['roles'] : array(), array_keys( wp_roles()->get_names() ) );
		}

		if ( in_array( 'taxonomy', $settings, true ) ) {
			$taxonomy = isset( $input['taxonomy'] ) && is_scalar( $input['taxonomy'] ) ? sanitize_key( (string) $input['taxonomy'] ) : '';

			if ( '' === $taxonomy || ! taxonomy_exists( $taxonomy ) ) {
				$errors[] = sprintf( /* translators: %s: field reference */ __( '%s needs a taxonomy.', 'easysecure-custom-fields' ), $ref );
				$ok       = false;
			}

			$field['taxonomy'] = $taxonomy;
		}

		if ( in_array( 'return_format', $settings, true ) ) {
			$format = ESCF_Registry::return_format( $type, isset( $input['return_format'] ) ? $input['return_format'] : '' );

			// Date and time types take any date format; the others must pick one the type offers.
			$field['return_format'] = $object->open_formats || in_array( $format, array_keys( $object->formats() ), true ) ? $format : '';
		}

		if ( in_array( 'open', $settings, true ) ) {
			$field['open'] = ! empty( $input['open'] );
		}

		foreach ( array( 'create_terms', 'save_terms', 'load_terms', 'multi_expand', 'endpoint' ) as $flag ) {
			if ( in_array( $flag, $settings, true ) ) {
				$field[ $flag ] = ! empty( $input[ $flag ] );
			}
		}

		if ( in_array( 'display_format', $settings, true ) ) {
			$field['display_format'] = ESCF_Registry::return_format( $type, isset( $input['display_format'] ) ? $input['display_format'] : '' );
		}

		// Simple flags, texts and choices: normalize_field() cleans them; only offer what the type uses.
		foreach ( array( 'allow_custom', 'save_custom', 'toggle_all', 'other_choice', 'save_other_choice', 'enable_opacity', 'ui', 'ajax', 'ui_on_text', 'ui_off_text', 'field_type', 'elements', 'placement', 'delay', 'collapsed', 'pagination', 'rows_per_page', 'clone_layout' ) as $extra ) {
			if ( in_array( $extra, $settings, true ) && isset( $input[ $extra ] ) && ( is_scalar( $input[ $extra ] ) || is_array( $input[ $extra ] ) ) ) {
				$field[ $extra ] = $input[ $extra ];
			}
		}

		// Media limits: normalize_field() cleans them; only offer what the type uses.
		foreach ( array( 'library', 'mime_types', 'min_size', 'max_size', 'min_width', 'max_width', 'min_height', 'max_height', 'preview_size', 'insert' ) as $media ) {
			if ( in_array( $media, $settings, true ) && isset( $input[ $media ] ) && ( is_scalar( $input[ $media ] ) || is_array( $input[ $media ] ) ) ) {
				$field[ $media ] = $input[ $media ];
			}
		}

		if ( in_array( 'first_day', $settings, true ) ) {
			$field['first_day'] = isset( $input['first_day'] ) && is_numeric( $input['first_day'] ) ? (int) $input['first_day'] : 1;
		}

		if ( in_array( 'terms', $settings, true ) ) {
			$field['terms'] = array();

			foreach ( isset( $input['terms'] ) && is_array( $input['terms'] ) ? $input['terms'] : array() as $item ) {
				$parts = is_string( $item ) ? explode( ':', $item ) : array();

				if ( 2 === count( $parts ) && taxonomy_exists( $parts[0] ) && get_term( (int) $parts[1], $parts[0] ) instanceof WP_Term ) {
					$field['terms'][] = $parts[0] . ':' . (int) $parts[1];
				}
			}
		}

		if ( in_array( 'display', $settings, true ) ) {
			$allowed          = 'clone' === $type ? array( 'group', 'seamless' ) : array( 'block', 'table', 'row' );
			$field['display'] = isset( $input['display'] ) && is_scalar( $input['display'] ) && in_array( $input['display'], $allowed, true ) ? $input['display'] : '';
		}

		foreach ( array( 'prefix_label', 'prefix_name' ) as $flag ) {
			if ( in_array( $flag, $settings, true ) ) {
				$field[ $flag ] = ! empty( $input[ $flag ] );
			}
		}

		foreach ( array( 'new_lines' => array( '', 'wpautop', 'br', 'none' ), 'editor_tabs' => array( 'all', 'visual', 'text' ), 'toolbar' => array( 'full', 'basic' ) ) as $option => $allowed ) {
			if ( in_array( $option, $settings, true ) && isset( $input[ $option ] ) && is_scalar( $input[ $option ] ) && in_array( $input[ $option ], $allowed, true ) ) {
				$field[ $option ] = $input[ $option ];
			}
		}

		foreach ( array( 'prepend', 'append', 'embed_width', 'embed_height' ) as $option ) {
			if ( in_array( $option, $settings, true ) && isset( $input[ $option ] ) && is_scalar( $input[ $option ] ) ) {
				$field[ $option ] = $input[ $option ];
			}
		}

		if ( in_array( 'post_status', $settings, true ) ) {
			$field['post_status'] = self::pick_slugs( isset( $input['post_status'] ) ? $input['post_status'] : array(), array( 'publish', 'future', 'draft', 'pending', 'private' ) );
		}

		if ( in_array( 'filters', $settings, true ) ) {
			$field['filters'] = self::pick_slugs( isset( $input['filters'] ) ? $input['filters'] : array(), array( 'search', 'post_type', 'taxonomy' ) );
		}

		$field['pattern'] = isset( $field['pattern'] ) ? (string) $field['pattern'] : '';

		if ( '' !== $field['pattern'] && false === @preg_match( ESCF_Registry::regex( $field['pattern'] ), '' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			$errors[] = sprintf( /* translators: %s: field reference */ __( '%s: the pattern is not a valid regular expression.', 'easysecure-custom-fields' ), $ref );
			$ok       = false;
		}

		if ( isset( $field['min'], $field['max'] ) && is_numeric( $field['min'] ) && is_numeric( $field['max'] ) && $field['min'] > $field['max'] ) {
			$errors[] = sprintf( /* translators: %s: field reference */ __( '%s: the minimum value is larger than the maximum.', 'easysecure-custom-fields' ), $ref );
			$ok       = false;
		}

		if ( ! empty( $field['minlength'] ) && ! empty( $field['maxlength'] ) && (int) $field['minlength'] > (int) $field['maxlength'] ) {
			$errors[] = sprintf( /* translators: %s: field reference */ __( '%s: the minimum length is larger than the maximum.', 'easysecure-custom-fields' ), $ref );
			$ok       = false;
		}

		if ( in_array( 'choices', $settings, true ) ) {
			$choices = self::choices_from_pairs( isset( $input['choices'] ) ? $input['choices'] : array(), $ref, $errors );

			if ( ! $choices && $ok ) {
				$errors[] = sprintf( /* translators: %s: field reference */ __( '%s needs at least one choice.', 'easysecure-custom-fields' ), $ref );
				$ok       = false;
			}

			$field['choices'] = $choices;
		}

		if ( in_array( 'default', $settings, true ) && isset( $input['default'] ) && is_scalar( $input['default'] ) ) {
			$default          = (string) $input['default'];
			$multi            = 'checkbox' === $type || ( 'select' === $type && ! empty( $field['multiple'] ) );
			$field['default'] = $multi && '' !== trim( $default ) ? array_values( array_filter( array_map( 'trim', explode( ',', $default ) ), 'strlen' ) ) : $default;
		}

		if ( in_array( 'sub_fields', $settings, true ) ) {
			if ( $depth >= ESCF_Registry::MAX_DEPTH ) {
				$errors[] = sprintf( /* translators: %s: field reference */ __( '%s is nested too deeply to hold sub fields.', 'easysecure-custom-fields' ), $ref );
				$ok       = false;
			} else {
				$field['sub_fields'] = self::validate_fields( isset( $input['sub_fields'] ) && is_array( $input['sub_fields'] ) ? $input['sub_fields'] : array(), $depth + 1, $errors, $ref . ' › ' );

				if ( ! $field['sub_fields'] && $ok ) {
					$errors[] = sprintf( /* translators: %s: field reference */ __( '%s needs at least one sub field.', 'easysecure-custom-fields' ), $ref );
					$ok       = false;
				}
			}
		}

		if ( in_array( 'layouts', $settings, true ) ) {
			if ( $depth >= ESCF_Registry::MAX_DEPTH ) {
				$errors[] = sprintf( /* translators: %s: field reference */ __( '%s is nested too deeply to hold layouts.', 'easysecure-custom-fields' ), $ref );
				$ok       = false;
			} else {
				$field['layouts'] = self::validate_layouts( isset( $input['layouts'] ) && is_array( $input['layouts'] ) ? $input['layouts'] : array(), $depth, $errors, $ref );

				if ( ! $field['layouts'] && $ok ) {
					$errors[] = sprintf( /* translators: %s: field reference */ __( '%s needs at least one layout.', 'easysecure-custom-fields' ), $ref );
					$ok       = false;
				}
			}
		}

		if ( in_array( 'clone_group', $settings, true ) ) {
			$target = isset( $input['clone_group'] ) && is_scalar( $input['clone_group'] ) ? ESCF_Registry::clean_key( (string) $input['clone_group'] ) : '';

			if ( '' === $target || ! ESCF_Registry::get_group( $target ) ) {
				$errors[] = sprintf( /* translators: %s: field reference */ __( '%s needs a field group to clone.', 'easysecure-custom-fields' ), $ref );
				$ok       = false;
			}

			$field['clone_group'] = $target;

			if ( in_array( 'clone_fields', $settings, true ) ) {
				$source               = $target ? ESCF_Registry::get_group( $target ) : null;
				$field['clone_fields'] = $source ? self::pick_slugs( isset( $input['clone_fields'] ) ? $input['clone_fields'] : array(), array_column( $source['fields'], 'name' ) ) : array();
			}
		}

		return $ok ? $field : null;
	}

	/**
	 * Keeps the slugs that are in the allowed list.
	 *
	 * @param mixed    $posted  Posted list.
	 * @param string[] $allowed Valid slugs.
	 * @return string[]
	 */
	/**
	 * Value => label pairs as the list shape the editor expects.
	 *
	 * @param array<string,string> $formats Formats.
	 * @return array[]
	 */
	private static function format_list( array $formats ) {
		$out = array();

		foreach ( $formats as $value => $label ) {
			$out[] = array( 'value' => (string) $value, 'label' => $label );
		}

		return $out;
	}

	private static function pick_slugs( $posted, array $allowed ) {
		$posted = is_array( $posted ) ? array_filter( $posted, 'is_scalar' ) : array();

		return array_values( array_intersect( $allowed, array_map( 'strval', $posted ) ) );
	}

	private static function validate_layouts( array $layouts, $depth, array &$errors, $ref ) {
		$out  = array();
		$keys = array();

		foreach ( array_values( $layouts ) as $index => $layout ) {
			$layout = is_array( $layout ) ? $layout : array();
			$label  = sanitize_text_field( isset( $layout['label'] ) && is_scalar( $layout['label'] ) ? (string) $layout['label'] : '' );
			$key    = isset( $layout['key'] ) && is_scalar( $layout['key'] ) ? trim( (string) $layout['key'] ) : '';
			/* translators: 1: field reference, 2: layout position */
			$where  = '' !== $label ? $ref . ' › ' . $label : sprintf( __( '%1$s › layout %2$d', 'easysecure-custom-fields' ), $ref, $index + 1 );

			if ( '' === $label ) {
				$errors[] = sprintf( /* translators: %s: layout reference */ __( '%s needs a label.', 'easysecure-custom-fields' ), $where );
			}

			if ( 1 !== preg_match( '/^[a-z0-9_]+$/', $key ) ) {
				$errors[] = sprintf( /* translators: %s: layout reference */ __( '%s needs a key of lowercase letters, numbers and underscores.', 'easysecure-custom-fields' ), $where );
				continue;
			}

			if ( isset( $keys[ $key ] ) ) {
				$errors[] = sprintf( /* translators: 1: layout reference, 2: layout key */ __( '%1$s: the layout key "%2$s" is used twice.', 'easysecure-custom-fields' ), $where, $key );
				continue;
			}

			$keys[ $key ] = true;
			$sub_fields   = self::validate_fields( isset( $layout['sub_fields'] ) && is_array( $layout['sub_fields'] ) ? $layout['sub_fields'] : array(), $depth + 1, $errors, $where . ' › ' );

			if ( ! $sub_fields ) {
				$errors[] = sprintf( /* translators: %s: layout reference */ __( '%s needs at least one sub field.', 'easysecure-custom-fields' ), $where );
				continue;
			}

			$out[] = array(
				'key'        => $key,
				'label'      => $label,
				'display'    => isset( $layout['display'] ) && is_scalar( $layout['display'] ) ? $layout['display'] : '',
				'min'        => isset( $layout['min'] ) && is_numeric( $layout['min'] ) ? $layout['min'] : 0,
				'max'        => isset( $layout['max'] ) && is_numeric( $layout['max'] ) ? $layout['max'] : 0,
				'sub_fields' => $sub_fields,
			);
		}

		return $out;
	}

	private static function choices_from_pairs( $pairs, $ref, array &$errors ) {
		$choices = array();

		foreach ( is_array( $pairs ) ? $pairs : array() as $pair ) {
			if ( ! is_array( $pair ) ) {
				continue;
			}

			$value = isset( $pair['value'] ) && is_scalar( $pair['value'] ) ? trim( (string) $pair['value'] ) : '';
			$label = isset( $pair['label'] ) && is_scalar( $pair['label'] ) ? trim( (string) $pair['label'] ) : '';

			if ( '' === $value && '' === $label ) {
				continue;
			}

			$value = '' === $value ? $label : $value;

			if ( isset( $choices[ $value ] ) ) {
				$errors[] = sprintf( /* translators: 1: field reference, 2: choice value */ __( '%1$s: the choice value "%2$s" is listed twice.', 'easysecure-custom-fields' ), $ref, $value );
				continue;
			}

			$choices[ $value ] = '' === $label ? $value : $label;
		}

		return $choices;
	}

	private static function validate_location( $location, array &$errors ) {
		$out = array();

		foreach ( is_array( $location ) ? $location : array() as $and_group ) {
			$rules = array();

			foreach ( is_array( $and_group ) ? $and_group : array() as $rule ) {
				if ( ! is_array( $rule ) || ! isset( $rule['param'] ) || ! in_array( $rule['param'], ESCF_Registry::LOCATION_PARAMS, true ) ) {
					continue;
				}

				$value = isset( $rule['value'] ) && is_scalar( $rule['value'] ) ? trim( (string) $rule['value'] ) : '';

				if ( '' === $value ) {
					$errors[] = __( 'Every location rule needs a value.', 'easysecure-custom-fields' );
					continue;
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

		if ( ! $out && ! $errors ) {
			$errors[] = __( 'Add at least one location rule, otherwise the group never appears.', 'easysecure-custom-fields' );
		}

		return $out;
	}

	private static function describe( array $field ) {
		return '' !== $field['label'] ? $field['label'] : $field['name'];
	}

	/* Conversion ------------------------------------------------------- */

	/**
	 * Turns a stored group into the shape the editor works with.
	 */
	public static function to_builder( array $group ) {
		// A group stored by an older version lacks the settings added since; fill them in first.
		$group = ESCF_Registry::normalize_group( $group );

		return array(
			'title'    => $group['title'],
			'position' => $group['position'],
			'priority' => $group['priority'],
			'show_in_rest' => $group['show_in_rest'],
			'active'       => $group['active'],
			'menu_order'   => $group['menu_order'],
			'description'  => $group['description'],
			'style'        => $group['style'],
			'label_placement'       => $group['label_placement'],
			'instruction_placement' => $group['instruction_placement'],
			'hide_on_screen'        => $group['hide_on_screen'],
			'fields'   => array_map( array( __CLASS__, 'field_to_builder' ), $group['fields'] ),
			'location' => $group['location'],
		);
	}

	private static function field_to_builder( array $field ) {
		$choices = array();

		foreach ( $field['choices'] as $value => $label ) {
			$choices[] = array( 'value' => (string) $value, 'label' => (string) $label );
		}

		$layouts = array();

		foreach ( $field['layouts'] as $layout ) {
			$layouts[] = array(
				'key'        => $layout['key'],
				'label'      => $layout['label'],
				'display'    => $layout['display'],
				'min'        => $layout['min'] ? $layout['min'] : '',
				'max'        => $layout['max'] ? $layout['max'] : '',
				'sub_fields' => array_map( array( __CLASS__, 'field_to_builder' ), $layout['sub_fields'] ),
			);
		}

		return array(
			'name'          => $field['name'],
			'label'         => $field['label'],
			'type'          => $field['type'],
			'required'      => $field['required'],
			'instructions'  => $field['instructions'],
			'default'       => is_array( $field['default'] ) ? implode( ',', $field['default'] ) : $field['default'],
			'placeholder'   => $field['placeholder'],
			'width'         => $field['wrapper']['width'],
			'class'         => $field['wrapper']['class'],
			'wrapper_id'    => $field['wrapper']['id'],
			'allow_binding' => $field['allow_binding'],
			'choices'       => $choices,
			'min'           => $field['min'],
			'max'           => $field['max'],
			'step'          => $field['step'],
			'minlength'     => $field['minlength'] ? $field['minlength'] : '',
			'maxlength'     => $field['maxlength'] ? $field['maxlength'] : '',
			'pattern'       => $field['pattern'],
			'rows'          => $field['rows'],
			'multiple'      => $field['multiple'],
			'allow_null'    => $field['allow_null'],
			'message'       => $field['message'],
			'layout'        => $field['layout'],
			'media_buttons' => $field['media_buttons'],
			'conditional'   => $field['conditional'],
			'button_label'  => $field['button_label'],
			'clone_group'   => $field['clone_group'],
			'post_types'    => $field['post_types'],
			'taxonomy'      => $field['taxonomy'],
			'roles'         => $field['roles'],
			'return_format' => $field['return_format'],
			'open'          => $field['open'],
			'display'       => $field['display'],
			'create_terms'  => $field['create_terms'],
			'save_terms'    => $field['save_terms'],
			'load_terms'    => $field['load_terms'],
			'display_format' => $field['display_format'],
			'first_day'     => $field['first_day'],
			'allow_custom'  => $field['allow_custom'],
			'save_custom'   => $field['save_custom'],
			'toggle_all'    => $field['toggle_all'],
			'other_choice'  => $field['other_choice'],
			'save_other_choice' => $field['save_other_choice'],
			'enable_opacity' => $field['enable_opacity'],
			'ui'            => $field['ui'],
			'ajax'          => $field['ajax'],
			'ui_on_text'    => $field['ui_on_text'],
			'ui_off_text'   => $field['ui_off_text'],
			'field_type'    => $field['field_type'],
			'elements'      => $field['elements'],
			'placement'     => $field['placement'],
			'delay'         => $field['delay'],
			'collapsed'     => $field['collapsed'],
			'pagination'    => $field['pagination'],
			'rows_per_page' => $field['rows_per_page'],
			'clone_layout'  => $field['clone_layout'],
			'library'       => $field['library'],
			'mime_types'    => implode( ', ', $field['mime_types'] ),
			'min_size'      => $field['min_size'],
			'max_size'      => $field['max_size'],
			'min_width'     => $field['min_width'],
			'max_width'     => $field['max_width'],
			'min_height'    => $field['min_height'],
			'max_height'    => $field['max_height'],
			'preview_size'  => $field['preview_size'],
			'insert'        => $field['insert'],
			'multi_expand'  => $field['multi_expand'],
			'endpoint'      => $field['endpoint'],
			'terms'         => $field['terms'],
			'clone_fields'  => $field['clone_fields'],
			'prefix_label'  => $field['prefix_label'],
			'prefix_name'   => $field['prefix_name'],
			'new_lines'     => $field['new_lines'],
			'prepend'       => $field['prepend'],
			'append'        => $field['append'],
			'editor_tabs'   => $field['editor_tabs'],
			'toolbar'       => $field['toolbar'],
			'embed_width'   => $field['embed_width'] ? $field['embed_width'] : '',
			'embed_height'  => $field['embed_height'] ? $field['embed_height'] : '',
			'post_status'   => $field['post_status'],
			'filters'       => $field['filters'],
			'sub_fields'    => array_map( array( __CLASS__, 'field_to_builder' ), $field['sub_fields'] ),
			'layouts'       => $layouts,
		);
	}

	private static function unique_key( $title ) {
		$base = trim( strtolower( preg_replace( '/[^a-z0-9]+/i', '_', remove_accents( (string) $title ) ) ), '_' );
		$base = '' === $base ? 'group' : $base;
		$taken = array_merge( array_keys( ESCF_Registry::get_groups( true ) ), array_keys( ESCF_Registry::get_db_groups() ) );
		$key   = $base;
		$i     = 2;

		while ( in_array( $key, $taken, true ) ) {
			$key = $base . '_' . $i++;
		}

		return $key;
	}

	private static function held_key( $key ) {
		return 'escf_builder_' . get_current_user_id() . '_' . ( '' === $key ? 'new' : $key );
	}

	private static function require_cap() {
		if ( ! current_user_can( ESCF_Admin::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'easysecure-custom-fields' ), 403 );
		}
	}
}
