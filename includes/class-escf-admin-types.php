<?php
defined( 'ABSPATH' ) || exit;

/**
 * Admin screens for custom post types and taxonomies.
 *
 * Both share one list/form/save/delete flow, driven by $kind
 * ('post_type' or 'taxonomy').
 */
final class ESCF_Admin_Types {

	public static function init() {
		add_action( 'admin_post_escf_save_post_type', array( __CLASS__, 'save_post_type' ) );
		add_action( 'admin_post_escf_save_taxonomy', array( __CLASS__, 'save_taxonomy' ) );
		add_action( 'admin_post_escf_delete_post_type', array( __CLASS__, 'delete_post_type' ) );
		add_action( 'admin_post_escf_delete_taxonomy', array( __CLASS__, 'delete_taxonomy' ) );
	}

	public static function render_post_types() {
		self::render( 'post_type' );
	}

	public static function render_taxonomies() {
		self::render( 'taxonomy' );
	}

	public static function save_post_type() {
		self::handle_save( 'post_type' );
	}

	public static function save_taxonomy() {
		self::handle_save( 'taxonomy' );
	}

	public static function delete_post_type() {
		self::handle_delete( 'post_type' );
	}

	public static function delete_taxonomy() {
		self::handle_delete( 'taxonomy' );
	}

	/* Config ----------------------------------------------------------- */

	private static function page( $kind ) {
		return 'post_type' === $kind ? ESCF_Admin::PAGE_TYPES : ESCF_Admin::PAGE_TAXES;
	}

	private static function items( $kind ) {
		return 'post_type' === $kind ? ESCF_Content_Types::get_post_types() : ESCF_Content_Types::get_taxonomies();
	}

	private static function defaults( $kind ) {
		if ( 'post_type' === $kind ) {
			return array(
				'slug' => '', 'singular' => '', 'plural' => '', 'description' => '',
				'public' => true, 'has_archive' => false, 'hierarchical' => false, 'show_in_rest' => true,
				'supports' => array( 'title', 'editor', 'thumbnail' ), 'menu_icon' => '', 'menu_position' => '', 'rewrite_slug' => '',
				'labels' => array(), 'taxonomies' => array(), 'exclude_from_search' => null, 'publicly_queryable' => null, 'show_in_menu' => 'top',
				'show_in_admin_bar' => null, 'show_in_nav_menus' => null, 'rest_base' => '', 'capability_type' => 'post', 'query_var' => '', 'can_export' => null, 'delete_with_user' => 'default',
			);
		}

		return array(
			'slug' => '', 'singular' => '', 'plural' => '', 'object_types' => array( 'post' ),
			'hierarchical' => false, 'public' => true, 'show_admin_column' => true, 'show_in_rest' => true, 'rewrite_slug' => '',
			'labels' => array(), 'publicly_queryable' => null, 'show_in_menu' => null, 'show_in_nav_menus' => null, 'show_tagcloud' => null, 'show_in_quick_edit' => null,
			'rest_base' => '', 'meta_box' => 'default', 'cap_manage_terms' => '', 'cap_edit_terms' => '', 'cap_delete_terms' => '', 'cap_assign_terms' => '',
		);
	}

	private static function held_key( $kind, $slug ) {
		return 'escf_types_' . $kind . '_' . get_current_user_id() . '_' . ( '' === $slug ? 'new' : $slug );
	}

	/* Screens ---------------------------------------------------------- */

	private static function render( $kind ) {
		ESCF_Admin::require_cap();

		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$slug   = isset( $_GET['slug'] ) ? sanitize_text_field( wp_unslash( $_GET['slug'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

		if ( 'add' === $action || ( 'edit' === $action && isset( self::items( $kind )[ $slug ] ) ) ) {
			self::render_form( $kind, 'edit' === $action ? $slug : '' );
			return;
		}

		self::render_list( $kind );
	}

	private static function render_list( $kind ) {
		$is_pt = 'post_type' === $kind;
		$page  = self::page( $kind );
		$items = self::items( $kind );

		ESCF_Admin::header(
			$is_pt ? __( 'Post Types', 'easysecure-custom-fields' ) : __( 'Taxonomies', 'easysecure-custom-fields' ),
			$is_pt ? __( 'Your own kinds of content, such as Events or Recipes.', 'easysecure-custom-fields' ) : __( 'Ways to group content, such as Genres or Regions.', 'easysecure-custom-fields' ),
			admin_url( 'admin.php?page=' . $page . '&action=add' ),
			$is_pt ? __( 'Add post type', 'easysecure-custom-fields' ) : __( 'Add taxonomy', 'easysecure-custom-fields' )
		);
		ESCF_Admin::notices();

		if ( ! $items ) {
			echo '<div class="escfs-empty"><span class="escfs-empty-icon"><span class="dashicons ' . ( $is_pt ? 'dashicons-admin-post' : 'dashicons-category' ) . '" aria-hidden="true"></span></span>';
			echo '<h2>' . esc_html( $is_pt ? __( 'No custom post types yet', 'easysecure-custom-fields' ) : __( 'No custom taxonomies yet', 'easysecure-custom-fields' ) ) . '</h2>';
			echo '<p>' . esc_html( $is_pt ? __( 'A post type is a new kind of content with its own menu and editor, for example Events, Recipes or Team members.', 'easysecure-custom-fields' ) : __( 'A taxonomy groups content, for example Genres, Regions or Skill levels. Attach it to one or more post types.', 'easysecure-custom-fields' ) ) . '</p>';
			echo '<a href="' . esc_url( admin_url( 'admin.php?page=' . $page . '&action=add' ) ) . '" class="button button-primary button-hero">' . esc_html( $is_pt ? __( 'Add post type', 'easysecure-custom-fields' ) : __( 'Add taxonomy', 'easysecure-custom-fields' ) ) . '</a></div></div>';
			return;
		}

		echo '<table class="widefat striped escfs-table"><thead><tr>';
		foreach ( array( __( 'Label', 'easysecure-custom-fields' ), __( 'Slug', 'easysecure-custom-fields' ), $is_pt ? __( 'Supports', 'easysecure-custom-fields' ) : __( 'Post types', 'easysecure-custom-fields' ), '' ) as $heading ) {
			echo '<th>' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';

		foreach ( $items as $slug => $item ) {
			$detail = $is_pt ? implode( ', ', $item['supports'] ) : implode( ', ', $item['object_types'] );
			$edit   = admin_url( 'admin.php?page=' . $page . '&action=edit&slug=' . rawurlencode( $slug ) );
			$delete = wp_nonce_url( admin_url( 'admin-post.php?action=escf_delete_' . $kind . '&slug=' . rawurlencode( $slug ) ), 'escf_delete_' . $kind . '_' . $slug );
			$prompt = $is_pt
				? __( 'Delete this post type? Its posts stay in the database but are not reachable until it is registered again.', 'easysecure-custom-fields' )
				: __( 'Delete this taxonomy? Its terms stay in the database.', 'easysecure-custom-fields' );

			echo '<tr><td><strong><a href="' . esc_url( $edit ) . '">' . esc_html( $item['plural'] ) . '</a></strong></td>';
			echo '<td><code>' . esc_html( $slug ) . '</code></td>';
			echo '<td>' . esc_html( $detail ) . '</td>';
			echo '<td class="escf-row-actions">';
			ESCF_Admin::row_actions( $edit, $delete, $prompt );
			echo '</td></tr>';
		}

		echo '</tbody></table></div>';
	}

	private static function render_form( $kind, $slug ) {
		$is_pt  = 'post_type' === $kind;
		$items  = self::items( $kind );
		$values = self::defaults( $kind );
		$errors = array();

		if ( '' !== $slug ) {
			$values = array_merge( $values, $items[ $slug ] );
		}

		$held = get_transient( self::held_key( $kind, $slug ) );

		if ( $held ) {
			delete_transient( self::held_key( $kind, $slug ) );
			$values = array_merge( $values, $held['input'] );
			$errors = $held['errors'];

			// Unchecked boxes are absent from the input, so they must not fall back to the stored value.
			foreach ( array( 'public', 'hierarchical', 'show_in_rest', 'has_archive', 'show_admin_column' ) as $flag ) {
				if ( array_key_exists( $flag, $values ) ) {
					$values[ $flag ] = isset( $held['input'][ $flag ] );
				}
			}

			foreach ( array( 'supports', 'object_types', 'taxonomies', 'labels' ) as $list ) {
				if ( array_key_exists( $list, $values ) && ! isset( $held['input'][ $list ] ) ) {
					$values[ $list ] = array();
				}
			}
		}

		$editing = '' !== $slug;
		$title   = $is_pt
			? ( $editing ? __( 'Edit Post Type', 'easysecure-custom-fields' ) : __( 'Add Post Type', 'easysecure-custom-fields' ) )
			: ( $editing ? __( 'Edit Taxonomy', 'easysecure-custom-fields' ) : __( 'Add Taxonomy', 'easysecure-custom-fields' ) );

		echo '<div class="wrap escfb-wrap escfs-wrap escf-types-wrap"><h1>' . esc_html( $title ) . '</h1>';

		if ( $errors ) {
			echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Not saved:', 'easysecure-custom-fields' ) . '</strong></p><ul>';
			foreach ( $errors as $message ) {
				echo '<li>' . esc_html( $message ) . '</li>';
			}
			echo '</ul></div>';
		}

		echo '<form method="post" id="escf-types-form" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="escf_save_' . esc_attr( $kind ) . '" />';
		echo '<input type="hidden" name="escf_orig" value="' . esc_attr( $slug ) . '" />';
		wp_nonce_field( 'escf_save_' . $kind );
		echo '<table class="form-table" role="presentation">';

		self::row( __( 'Singular label', 'easysecure-custom-fields' ), self::input( 'singular', $values['singular'], array( 'required' => true, 'placeholder' => $is_pt ? 'Event' : 'Genre', 'data-escf-source' => 'singular' ) ), isset( $errors['singular'] ) ? $errors['singular'] : '' );
		self::row( __( 'Plural label', 'easysecure-custom-fields' ), self::input( 'plural', $values['plural'], array( 'required' => true, 'placeholder' => $is_pt ? 'Events' : 'Genres', 'data-escf-plural' => '1' ) ), isset( $errors['plural'] ) ? $errors['plural'] : '' );

		$slug_attrs = array( 'required' => true, 'maxlength' => $is_pt ? 20 : 32, 'data-escf-slug' => $editing ? '' : '1' );
		if ( $editing ) {
			$slug_attrs['readonly'] = true;
		}
		self::row(
			__( 'Slug', 'easysecure-custom-fields' ),
			self::input( 'slug', $values['slug'], $slug_attrs ),
			isset( $errors['slug'] ) ? $errors['slug'] : ( $editing ? __( 'The slug cannot change after creation, because existing content is stored under it.', 'easysecure-custom-fields' ) : __( 'Lowercase letters, numbers, dashes and underscores.', 'easysecure-custom-fields' ) )
		);

		if ( $is_pt ) {
			self::row( __( 'Description', 'easysecure-custom-fields' ), self::input( 'description', $values['description'], array( 'placeholder' => $is_pt ? __( 'e.g. Concerts, workshops and meetups', 'easysecure-custom-fields' ) : __( 'e.g. The style of music', 'easysecure-custom-fields' ) ) ) );
			self::row( __( 'Menu icon', 'easysecure-custom-fields' ), self::input( 'menu_icon', $values['menu_icon'], array( 'placeholder' => 'dashicons-calendar-alt' ) ), isset( $errors['menu_icon'] ) ? $errors['menu_icon'] : __( 'A Dashicons class. Optional.', 'easysecure-custom-fields' ) );
			self::row( __( 'Menu position', 'easysecure-custom-fields' ), self::input( 'menu_position', $values['menu_position'], array( 'type' => 'number', 'min' => 1, 'max' => 100, 'placeholder' => __( 'e.g. 5', 'easysecure-custom-fields' ) ) ), isset( $errors['menu_position'] ) ? $errors['menu_position'] : __( 'Optional. 5 is below Posts, 20 is below Pages.', 'easysecure-custom-fields' ) );
		}

		self::row( __( 'URL slug', 'easysecure-custom-fields' ), self::input( 'rewrite_slug', $values['rewrite_slug'], array( 'placeholder' => __( 'Same as the slug', 'easysecure-custom-fields' ) ) ), __( 'Used in public URLs.', 'easysecure-custom-fields' ) );

		if ( ! $is_pt ) {
			$choices = array();
			foreach ( get_post_types( array( 'show_ui' => true ), 'objects' ) as $name => $object ) {
				$choices[ $name ] = $object->labels->singular_name;
			}
			self::row( __( 'Used by', 'easysecure-custom-fields' ), self::checklist( 'object_types', $choices, $values['object_types'] ), isset( $errors['object_types'] ) ? $errors['object_types'] : '' );
		}

		$flags = array(
			'public'       => __( 'Public (has front-end URLs)', 'easysecure-custom-fields' ),
			'hierarchical' => $is_pt ? __( 'Hierarchical (like pages)', 'easysecure-custom-fields' ) : __( 'Hierarchical (like categories)', 'easysecure-custom-fields' ),
			'show_in_rest' => __( 'Show in REST API and block editor', 'easysecure-custom-fields' ),
		);

		if ( $is_pt ) {
			$flags['has_archive'] = __( 'Has an archive page', 'easysecure-custom-fields' );
		} else {
			$flags['show_admin_column'] = __( 'Show a column in the post list', 'easysecure-custom-fields' );
		}

		$boxes = '';
		foreach ( $flags as $name => $text ) {
			$boxes .= '<label class="escf-check"><input type="checkbox" name="escf_def[' . esc_attr( $name ) . ']" value="1"' . checked( ! empty( $values[ $name ] ), true, false ) . ' /> ' . esc_html( $text ) . '</label><br />';
		}
		self::row( __( 'Options', 'easysecure-custom-fields' ), $boxes );

		if ( $is_pt ) {
			self::row( __( 'Supports', 'easysecure-custom-fields' ), self::checklist( 'supports', ESCF_Content_Types::supports_choices(), $values['supports'] ) );
		}

		echo '</table>';

		self::render_advanced( $kind, $values, $errors, $slug );

		echo '<p class="submit"><button type="submit" class="button button-primary button-large">' . esc_html__( 'Save', 'easysecure-custom-fields' ) . '</button> <a class="button button-large" href="' . esc_url( admin_url( 'admin.php?page=' . self::page( $kind ) ) ) . '">' . esc_html__( 'Cancel', 'easysecure-custom-fields' ) . '</a></p></form></div>';
	}

	/* Advanced settings --------------------------------------------------- */

	/**
	 * The sections under the main form: visibility, taxonomies, REST, capabilities and labels.
	 *
	 * @param string $kind   post_type or taxonomy.
	 * @param array  $values Current values (null means "not set": WordPress's default).
	 * @param array  $errors Messages by field.
	 * @param string $slug   Item being edited, empty for a new one.
	 */
	private static function render_advanced( $kind, array $values, array $errors, $slug ) {
		$is_pt  = 'post_type' === $kind;
		$public = ! empty( $values['public'] );

		// A setting that was never set shows what WordPress does by default.
		$on = function ( $key, $default ) use ( $values ) {
			return isset( $values[ $key ] ) && null !== $values[ $key ] ? (bool) $values[ $key ] : $default;
		};

		if ( $is_pt ) {
			self::section_open( __( 'Visibility and menu', 'easysecure-custom-fields' ), __( 'Where it shows up: search, URLs, menus and exports.', 'easysecure-custom-fields' ), isset( $errors['show_in_menu'] ) );
			self::bool_row( 'publicly_queryable', __( 'Publicly queryable', 'easysecure-custom-fields' ), $on( 'publicly_queryable', $public ), __( 'Visitors can request single items by URL and query for them.', 'easysecure-custom-fields' ) );
			self::bool_row( 'exclude_from_search', __( 'Exclude from search', 'easysecure-custom-fields' ), $on( 'exclude_from_search', ! $public ), __( 'Keep these out of the site search results.', 'easysecure-custom-fields' ) );
			self::bool_row( 'show_in_nav_menus', __( 'Show in navigation menus', 'easysecure-custom-fields' ), $on( 'show_in_nav_menus', $public ), __( 'Items can be added to menus in Appearance > Menus.', 'easysecure-custom-fields' ) );
			self::bool_row( 'show_in_admin_bar', __( 'Show in the admin bar', 'easysecure-custom-fields' ), $on( 'show_in_admin_bar', true ), __( 'Adds it to the "+ New" menu in the admin bar.', 'easysecure-custom-fields' ) );
			self::bool_row( 'can_export', __( 'Can be exported', 'easysecure-custom-fields' ), $on( 'can_export', true ), __( 'Included in Tools > Export.', 'easysecure-custom-fields' ) );
			self::row( __( 'Admin menu', 'easysecure-custom-fields' ), self::select( 'show_in_menu', self::menu_choices( $slug ), isset( $values['show_in_menu'] ) ? $values['show_in_menu'] : 'top' ), isset( $errors['show_in_menu'] ) ? $errors['show_in_menu'] : __( 'Its own top-level menu, hidden, or under another menu.', 'easysecure-custom-fields' ) );
			self::row(
				__( 'When its author is deleted', 'easysecure-custom-fields' ),
				self::select(
					'delete_with_user',
					array(
						'default' => __( 'WordPress default', 'easysecure-custom-fields' ),
						'yes'     => __( 'Delete their items', 'easysecure-custom-fields' ),
						'no'      => __( 'Keep their items (reassign them)', 'easysecure-custom-fields' ),
					),
					isset( $values['delete_with_user'] ) ? $values['delete_with_user'] : 'default'
				)
			);
			self::section_close();

			$choices = array();

			foreach ( get_taxonomies( array( 'show_ui' => true ), 'objects' ) as $name => $object ) {
				$choices[ $name ] = $object->labels->singular_name . ' (' . $name . ')';
			}

			self::section_open( __( 'Attach taxonomies', 'easysecure-custom-fields' ), __( 'Existing taxonomies, such as categories and tags, that can be used on this post type.', 'easysecure-custom-fields' ) );
			self::row( __( 'Taxonomies', 'easysecure-custom-fields' ), self::checklist( 'taxonomies', $choices, isset( $values['taxonomies'] ) ? $values['taxonomies'] : array() ), __( 'Taxonomies you create here choose their post types on their own form.', 'easysecure-custom-fields' ) );
			self::section_close();

			self::section_open( __( 'REST and URLs', 'easysecure-custom-fields' ), '', isset( $errors['rest_base'] ) || isset( $errors['query_var'] ) );
			self::row( __( 'REST base', 'easysecure-custom-fields' ), self::input( 'rest_base', $values['rest_base'], array( 'placeholder' => __( 'Same as the slug', 'easysecure-custom-fields' ) ) ), isset( $errors['rest_base'] ) ? $errors['rest_base'] : __( 'The address segment under /wp-json/wp/v2/. Only used when shown in the REST API.', 'easysecure-custom-fields' ) );
			self::row( __( 'Query variable', 'easysecure-custom-fields' ), self::input( 'query_var', $values['query_var'], array( 'placeholder' => __( 'Same as the slug', 'easysecure-custom-fields' ) ) ), isset( $errors['query_var'] ) ? $errors['query_var'] : __( 'Used in addresses like ?event=my-event. Type 0 to turn it off.', 'easysecure-custom-fields' ) );
			self::section_close();

			self::section_open( __( 'Capabilities', 'easysecure-custom-fields' ), '', isset( $errors['capability_type'] ) );
			self::row( __( 'Capability type', 'easysecure-custom-fields' ), self::input( 'capability_type', $values['capability_type'], array( 'placeholder' => 'post' ) ), isset( $errors['capability_type'] ) ? $errors['capability_type'] : __( '"post" or "page" use the usual permissions. Anything else, such as "event", creates its own set (edit_events, publish_events ...) that you can give to roles. Administrators get them automatically.', 'easysecure-custom-fields' ) );
			self::section_close();
		} else {
			self::section_open( __( 'Visibility and menu', 'easysecure-custom-fields' ), __( 'Where it shows up: URLs, the admin menu and the editor.', 'easysecure-custom-fields' ) );
			self::bool_row( 'publicly_queryable', __( 'Publicly queryable', 'easysecure-custom-fields' ), $on( 'publicly_queryable', $public ), __( 'Visitors can view archives of this taxonomy by URL.', 'easysecure-custom-fields' ) );
			self::bool_row( 'show_in_menu', __( 'Show in the admin menu', 'easysecure-custom-fields' ), $on( 'show_in_menu', true ), __( 'A link under each post type it is used on.', 'easysecure-custom-fields' ) );
			self::bool_row( 'show_in_nav_menus', __( 'Show in navigation menus', 'easysecure-custom-fields' ), $on( 'show_in_nav_menus', $public ), __( 'Terms can be added to menus in Appearance > Menus.', 'easysecure-custom-fields' ) );
			self::bool_row( 'show_tagcloud', __( 'Allow a tag cloud', 'easysecure-custom-fields' ), $on( 'show_tagcloud', true ), __( 'The Tag Cloud widget can list its terms.', 'easysecure-custom-fields' ) );
			self::bool_row( 'show_in_quick_edit', __( 'Show in quick edit', 'easysecure-custom-fields' ), $on( 'show_in_quick_edit', true ), __( 'Terms can be changed from the list of posts with Quick Edit.', 'easysecure-custom-fields' ) );
			self::row(
				__( 'Box on the edit screen', 'easysecure-custom-fields' ),
				self::select(
					'meta_box',
					array(
						'default' => __( 'WordPress default (tick boxes, or a tag box)', 'easysecure-custom-fields' ),
						'radio'   => __( 'Radio buttons: one term only', 'easysecure-custom-fields' ),
						'none'    => __( 'None: do not show a box', 'easysecure-custom-fields' ),
					),
					isset( $values['meta_box'] ) ? $values['meta_box'] : 'default'
				),
				__( '"Radio buttons" changes the classic editor; the block editor draws its own panel from the REST API. "None" hides the box in both.', 'easysecure-custom-fields' )
			);
			self::section_close();

			self::section_open( __( 'REST', 'easysecure-custom-fields' ), '', isset( $errors['rest_base'] ) );
			self::row( __( 'REST base', 'easysecure-custom-fields' ), self::input( 'rest_base', $values['rest_base'], array( 'placeholder' => __( 'Same as the slug', 'easysecure-custom-fields' ) ) ), isset( $errors['rest_base'] ) ? $errors['rest_base'] : __( 'The address segment under /wp-json/wp/v2/. Only used when shown in the REST API.', 'easysecure-custom-fields' ) );
			self::section_close();

			$cap_errors = array_intersect_key( $errors, array_flip( array( 'cap_manage_terms', 'cap_edit_terms', 'cap_delete_terms', 'cap_assign_terms' ) ) );
			self::section_open( __( 'Capabilities', 'easysecure-custom-fields' ), __( 'Leave a box empty for the standard permission. A name you type is given to administrators automatically; give it to other roles yourself.', 'easysecure-custom-fields' ), (bool) $cap_errors );

			foreach ( array( 'cap_manage_terms' => 'manage_terms', 'cap_edit_terms' => 'edit_terms', 'cap_delete_terms' => 'delete_terms', 'cap_assign_terms' => 'assign_terms' ) as $key => $label ) {
				self::row( $label, self::input( $key, $values[ $key ], array( 'placeholder' => 'manage_categories' ) ), isset( $errors[ $key ] ) ? $errors[ $key ] : '' );
			}

			self::section_close();
		}

		self::labels_section( $kind, $values );
	}

	private static function section_open( $title, $help = '', $open = false ) {
		echo '<details class="escf-advanced"' . ( $open ? ' open' : '' ) . '><summary>' . esc_html( $title ) . '</summary>';

		if ( '' !== $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}

		echo '<table class="form-table" role="presentation">';
	}

	private static function section_close() {
		echo '</table></details>';
	}

	/**
	 * A yes / no row. The hidden 0 makes an unticked box post "no" instead of nothing, so a saved "no" is told apart from "never set".
	 */
	private static function bool_row( $name, $label, $checked, $help = '' ) {
		self::row(
			$label,
			'<input type="hidden" name="escf_def[' . esc_attr( $name ) . ']" value="0" /><label class="escf-check"><input type="checkbox" name="escf_def[' . esc_attr( $name ) . ']" value="1"' . checked( $checked, true, false ) . ' /> ' . esc_html__( 'Yes', 'easysecure-custom-fields' ) . '</label>',
			$help
		);
	}

	private static function select( $name, array $choices, $current ) {
		$html = '<select name="escf_def[' . esc_attr( $name ) . ']">';

		foreach ( $choices as $value => $label ) {
			$html .= '<option value="' . esc_attr( $value ) . '"' . selected( (string) $value, (string) $current, false ) . '>' . esc_html( $label ) . '</option>';
		}

		return $html . '</select>';
	}

	/**
	 * Where a post type can go in the admin menu.
	 */
	private static function menu_choices( $own_slug ) {
		$choices = array(
			'top'  => __( 'Its own top-level menu', 'easysecure-custom-fields' ),
			'none' => __( 'Hidden: no menu item (still reachable by address)', 'easysecure-custom-fields' ),
		);

		foreach ( ESCF_Content_Types::menu_parents() as $file => $label ) {
			/* translators: %s: name of an admin menu */
			$choices[ $file ] = sprintf( __( 'Under %s', 'easysecure-custom-fields' ), $label );
		}

		foreach ( ESCF_Content_Types::get_post_types() as $other => $def ) {
			if ( $other !== $own_slug ) {
				/* translators: %s: plural name of another post type */
				$choices[ 'edit.php?post_type=' . $other ] = sprintf( __( 'Under %s', 'easysecure-custom-fields' ), $def['plural'] );
			}
		}

		return $choices;
	}

	/**
	 * Every label WordPress takes, each with the wording used when it is left empty.
	 */
	private static function labels_section( $kind, array $values ) {
		$templates = ESCF_Content_Types::label_templates( $kind );
		$custom    = isset( $values['labels'] ) && is_array( $values['labels'] ) ? $values['labels'] : array();

		echo '<details class="escf-advanced escf-labels"><summary>' . esc_html__( 'Labels', 'easysecure-custom-fields' ) . '</summary>';
		echo '<p class="description">' . esc_html__( 'The words WordPress shows in menus, buttons and messages. Leave a box empty to use the grey wording, which follows the names you typed above.', 'easysecure-custom-fields' ) . '</p>';
		echo '<div class="escf-label-grid">';

		foreach ( $templates as $key => $template ) {
			$placeholder = ESCF_Content_Types::fill_label( $template, $values['singular'], $values['plural'] );

			printf(
				'<p><label for="escf-label-%1$s"><code>%1$s</code></label><input type="text" id="escf-label-%1$s" class="regular-text" name="escf_def[labels][%1$s]" value="%2$s" placeholder="%3$s" data-escf-template="%4$s" maxlength="200" /></p>',
				esc_attr( $key ),
				esc_attr( isset( $custom[ $key ] ) ? $custom[ $key ] : '' ),
				esc_attr( $placeholder ),
				esc_attr( $template )
			);
		}

		echo '</div></details>';
	}

	/**
	 * Prints one table row. $control is trusted markup built by input()/checklist().
	 */
	private static function row( $label, $control, $help = '' ) {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . $control; // phpcs:ignore WordPress.Security.EscapeOutput

		if ( '' !== $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}

		echo '</td></tr>';
	}

	private static function input( $name, $value, array $attrs = array() ) {
		$attrs = array_merge( array( 'type' => 'text', 'class' => 'regular-text' ), $attrs );
		$html  = '<input name="escf_def[' . esc_attr( $name ) . ']" value="' . esc_attr( is_scalar( $value ) ? (string) $value : '' ) . '"';

		foreach ( $attrs as $key => $attr ) {
			if ( false === $attr || null === $attr || '' === $attr ) {
				continue;
			}

			$html .= true === $attr ? ' ' . esc_attr( $key ) : ' ' . esc_attr( $key ) . '="' . esc_attr( $attr ) . '"';
		}

		return $html . ' />';
	}

	private static function checklist( $name, array $choices, array $selected ) {
		$html = '';

		foreach ( $choices as $value => $label ) {
			$html .= '<label class="escf-check"><input type="checkbox" name="escf_def[' . esc_attr( $name ) . '][]" value="' . esc_attr( $value ) . '"' . checked( in_array( (string) $value, array_map( 'strval', $selected ), true ), true, false ) . ' /> ' . esc_html( $label ) . '</label><br />';
		}

		return $html;
	}

	/* Handlers --------------------------------------------------------- */

	private static function handle_save( $kind ) {
		ESCF_Admin::require_cap();
		check_admin_referer( 'escf_save_' . $kind );

		$orig  = isset( $_POST['escf_orig'] ) ? sanitize_text_field( wp_unslash( $_POST['escf_orig'] ) ) : '';
		$input = isset( $_POST['escf_def'] ) && is_array( $_POST['escf_def'] ) ? wp_unslash( $_POST['escf_def'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$items = self::items( $kind );

		if ( '' !== $orig ) {
			if ( ! isset( $items[ $orig ] ) ) {
				wp_die( esc_html__( 'That item no longer exists.', 'easysecure-custom-fields' ), 404 );
			}

			$input['slug'] = $orig; // The slug is fixed once created.
		}

		list( $def, $errors ) = 'post_type' === $kind ? ESCF_Content_Types::check_post_type( $input ) : ESCF_Content_Types::check_taxonomy( $input );

		if ( '' === $orig && ! isset( $errors['slug'] ) ) {
			$slug   = strtolower( trim( (string) ( isset( $input['slug'] ) ? $input['slug'] : '' ) ) );
			$exists = isset( $items[ $slug ] ) || ( 'post_type' === $kind ? post_type_exists( $slug ) : taxonomy_exists( $slug ) );

			if ( $exists ) {
				$errors['slug'] = __( 'That slug is already in use by WordPress, a theme or another plugin.', 'easysecure-custom-fields' );
				$def            = null;
			}
		}

		if ( $errors || ! $def ) {
			set_transient( self::held_key( $kind, $orig ), array( 'input' => self::clean_input( $input ), 'errors' => $errors ), MINUTE_IN_SECONDS * 10 );
			ESCF_Admin::redirect( self::page( $kind ), '' === $orig ? array( 'action' => 'add' ) : array( 'action' => 'edit', 'slug' => $orig ) );
		}

		if ( 'post_type' === $kind ) {
			ESCF_Content_Types::save_post_type( $def );
		} else {
			ESCF_Content_Types::save_taxonomy( $def );
		}

		ESCF_Admin::redirect( self::page( $kind ), array( 'escf-notice' => 'saved' ) );
	}

	private static function handle_delete( $kind ) {
		ESCF_Admin::require_cap();

		$slug = isset( $_GET['slug'] ) ? sanitize_text_field( wp_unslash( $_GET['slug'] ) ) : '';

		check_admin_referer( 'escf_delete_' . $kind . '_' . $slug );

		if ( 'post_type' === $kind ) {
			ESCF_Content_Types::delete_post_type( $slug );
		} else {
			ESCF_Content_Types::delete_taxonomy( $slug );
		}

		ESCF_Admin::redirect( self::page( $kind ), array( 'escf-notice' => 'deleted' ) );
	}

	private static function clean_input( array $input ) {
		$out = array();

		foreach ( $input as $key => $value ) {
			$out[ sanitize_key( $key ) ] = is_array( $value ) ? array_map( 'sanitize_text_field', array_filter( $value, 'is_scalar' ) ) : sanitize_text_field( (string) $value );
		}

		return $out;
	}
}
