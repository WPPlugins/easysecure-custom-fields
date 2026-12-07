<?php
defined( 'ABSPATH' ) || exit;

/**
 * Options pages made in the admin (EasySecure Fields > Options Pages), kept in the database.
 * Pages registered in code with escf_register_options_page() are listed too, read-only, and win
 * over a stored page with the same slug.
 */
final class ESCF_Options_Admin {

	const PAGE   = 'escf-options-pages';
	const OPTION = 'escf_options_pages_db';

	/** @var array<string,bool> Slugs registered from the database (a code page with the same slug wins and is not in here). */
	private static $loaded = array();

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_stored' ), 20 );
		add_action( 'admin_post_escf_save_options_page', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_escf_delete_options_page', array( __CLASS__, 'handle_delete' ) );
	}

	/* Storage ---------------------------------------------------------- */

	/**
	 * @return array<string,array> Stored pages by slug.
	 */
	public static function get_stored() {
		$pages = get_option( self::OPTION, array() );

		return is_array( $pages ) ? array_filter( $pages, 'is_array' ) : array();
	}

	public static function save_stored( array $page ) {
		$pages                  = self::get_stored();
		$pages[ $page['slug'] ] = $page;

		update_option( self::OPTION, $pages, false );
	}

	public static function delete_stored( $slug ) {
		$pages = self::get_stored();

		if ( ! isset( $pages[ $slug ] ) ) {
			return false;
		}

		unset( $pages[ $slug ] );
		update_option( self::OPTION, $pages, false );

		return true;
	}

	/**
	 * Registers the stored pages, except any that code has already registered.
	 */
	public static function register_stored() {
		foreach ( self::get_stored() as $slug => $page ) {
			if ( ! ESCF_Registry::get_options_page( $slug ) && ESCF_Registry::register_options_page( $page ) ) {
				self::$loaded[ $slug ] = true;
			}
		}
	}

	/* Choices ------------------------------------------------------------ */

	private static function parents() {
		return array(
			''                    => __( 'Its own top-level menu', 'easysecure-custom-fields' ),
			'options-general.php' => __( 'Under Settings', 'easysecure-custom-fields' ),
			'tools.php'           => __( 'Under Tools', 'easysecure-custom-fields' ),
			'themes.php'          => __( 'Under Appearance', 'easysecure-custom-fields' ),
			'index.php'           => __( 'Under Dashboard', 'easysecure-custom-fields' ),
			'edit.php'            => __( 'Under Posts', 'easysecure-custom-fields' ),
			'upload.php'          => __( 'Under Media', 'easysecure-custom-fields' ),
			'users.php'           => __( 'Under Users', 'easysecure-custom-fields' ),
		);
	}

	private static function capabilities() {
		return array(
			'manage_options'     => __( 'Administrators (manage_options)', 'easysecure-custom-fields' ),
			'edit_theme_options' => __( 'Theme editors (edit_theme_options)', 'easysecure-custom-fields' ),
			'edit_others_posts'  => __( 'Editors (edit_others_posts)', 'easysecure-custom-fields' ),
			'edit_posts'         => __( 'Authors and up (edit_posts)', 'easysecure-custom-fields' ),
			'upload_files'       => __( 'Anyone who can upload (upload_files)', 'easysecure-custom-fields' ),
		);
	}

	private static function held_key( $slug ) {
		return 'escf_options_page_' . get_current_user_id() . '_' . ( '' === $slug ? 'new' : $slug );
	}

	/* Checking ------------------------------------------------------------ */

	/**
	 * @param array $input Posted values.
	 * @return array{0: array|null, 1: string[]} A clean page (or null) and error messages by field.
	 */
	public static function check( array $input ) {
		$errors = array();
		$title  = sanitize_text_field( isset( $input['title'] ) && is_scalar( $input['title'] ) ? (string) $input['title'] : '' );
		$slug   = ESCF_Registry::clean_key( isset( $input['slug'] ) && is_scalar( $input['slug'] ) ? (string) $input['slug'] : '' );

		if ( '' === $title ) {
			$errors['title'] = __( 'Enter a title.', 'easysecure-custom-fields' );
		}

		if ( '' === $slug ) {
			$errors['slug'] = __( 'Enter a slug (letters, numbers and underscores).', 'easysecure-custom-fields' );
		} elseif ( strlen( $slug ) > 60 ) {
			$errors['slug'] = __( 'The slug can have at most 60 characters.', 'easysecure-custom-fields' );
		}

		$parent     = isset( $input['parent'] ) && is_scalar( $input['parent'] ) ? (string) $input['parent'] : '';
		$capability = isset( $input['capability'] ) && is_scalar( $input['capability'] ) ? (string) $input['capability'] : 'manage_options';
		$icon       = isset( $input['icon'] ) && is_scalar( $input['icon'] ) ? sanitize_html_class( (string) $input['icon'] ) : '';
		$position   = isset( $input['position'] ) && is_numeric( $input['position'] ) ? max( 1, min( 100, (int) $input['position'] ) ) : null;

		if ( $icon && 0 !== strpos( $icon, 'dashicons-' ) ) {
			$errors['icon'] = __( 'Use a Dashicons class, such as dashicons-admin-generic.', 'easysecure-custom-fields' );
		}

		if ( $errors ) {
			return array( null, $errors );
		}

		return array(
			array(
				'slug'       => $slug,
				'title'      => $title,
				'menu_title' => sanitize_text_field( isset( $input['menu_title'] ) && is_scalar( $input['menu_title'] ) ? (string) $input['menu_title'] : '' ),
				'parent'     => isset( self::parents()[ $parent ] ) ? $parent : '',
				'capability' => isset( self::capabilities()[ $capability ] ) ? $capability : 'manage_options',
				'icon'       => '' !== $icon ? $icon : 'dashicons-admin-generic',
				'position'   => $position,
			),
			array(),
		);
	}

	/* Screens -------------------------------------------------------------- */

	public static function render() {
		ESCF_Admin::require_cap();

		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$slug   = isset( $_GET['slug'] ) ? ESCF_Registry::clean_key( sanitize_text_field( wp_unslash( $_GET['slug'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

		if ( 'add' === $action || ( 'edit' === $action && isset( self::get_stored()[ $slug ] ) ) ) {
			self::render_form( 'edit' === $action ? $slug : '' );
			return;
		}

		self::render_list();
	}

	private static function render_list() {
		$add    = admin_url( 'admin.php?page=' . self::PAGE . '&action=add' );
		$pages  = ESCF_Registry::get_options_pages();
		$stored = self::get_stored();

		ESCF_Admin::header( __( 'Options Pages', 'easysecure-custom-fields' ), __( 'Admin pages that hold site-wide settings. Assign field groups to them with the "Options page" location rule.', 'easysecure-custom-fields' ), $add, __( 'Add options page', 'easysecure-custom-fields' ) );
		ESCF_Admin::notices();

		if ( ! $pages ) {
			echo '<div class="escfs-empty"><span class="escfs-empty-icon"><span class="dashicons dashicons-admin-settings" aria-hidden="true"></span></span>';
			echo '<h2>' . esc_html__( 'No options pages yet', 'easysecure-custom-fields' ) . '</h2>';
			echo '<p>' . esc_html__( 'An options page is a settings screen in the admin menu, for things like a phone number, a footer message or social links. Create one here, then show a field group on it.', 'easysecure-custom-fields' ) . '</p>';
			echo '<a href="' . esc_url( $add ) . '" class="button button-primary button-hero">' . esc_html__( 'Add options page', 'easysecure-custom-fields' ) . '</a></div></div>';
			return;
		}

		echo '<table class="widefat striped escfs-table"><thead><tr>';

		foreach ( array( __( 'Title', 'easysecure-custom-fields' ), __( 'Slug', 'easysecure-custom-fields' ), __( 'Menu', 'easysecure-custom-fields' ), __( 'Who can edit', 'easysecure-custom-fields' ), __( 'Field groups', 'easysecure-custom-fields' ), __( 'Source', 'easysecure-custom-fields' ), '' ) as $heading ) {
			echo '<th>' . esc_html( $heading ) . '</th>';
		}

		echo '</tr></thead><tbody>';

		foreach ( $pages as $slug => $page ) {
			$editable = isset( $stored[ $slug ], self::$loaded[ $slug ] );
			$edit     = admin_url( 'admin.php?page=' . self::PAGE . '&action=edit&slug=' . rawurlencode( $slug ) );
			$delete   = wp_nonce_url( admin_url( 'admin-post.php?action=escf_delete_options_page&slug=' . rawurlencode( $slug ) ), 'escf_delete_options_page_' . $slug );
			$groups   = ESCF_Options::groups_for( $slug );
			$parents  = self::parents();
			$menu     = isset( $parents[ $page['parent'] ] ) ? $parents[ $page['parent'] ] : $page['parent'];
			$view     = admin_url( 'admin.php?page=' . $page['page_slug'] );

			echo '<tr><td><strong>' . ( $editable ? '<a href="' . esc_url( $edit ) . '">' . esc_html( $page['title'] ) . '</a>' : esc_html( $page['title'] ) ) . '</strong>';
			echo ' <a href="' . esc_url( $view ) . '" class="escfs-view-link">' . esc_html__( 'Open', 'easysecure-custom-fields' ) . '</a></td>';
			echo '<td><code>' . esc_html( $slug ) . '</code></td>';
			echo '<td>' . esc_html( $menu ) . '</td>';
			echo '<td><code>' . esc_html( $page['capability'] ) . '</code></td>';
			echo '<td>' . ( $groups ? esc_html( implode( ', ', wp_list_pluck( $groups, 'title' ) ) ) : '<span class="escfs-pill escfs-pill-warn">' . esc_html__( 'None yet', 'easysecure-custom-fields' ) . '</span>' ) . '</td>';
			echo '<td>' . esc_html( $editable ? __( 'Editor', 'easysecure-custom-fields' ) : __( 'Code', 'easysecure-custom-fields' ) ) . '</td><td class="escf-row-actions">';

			if ( $editable ) {
				ESCF_Admin::row_actions( $edit, $delete, __( 'Delete this options page? Values already saved are kept.', 'easysecure-custom-fields' ) );
			} else {
				echo '<span class="escfs-readonly" title="' . esc_attr__( 'Registered in code, so it cannot be edited here.', 'easysecure-custom-fields' ) . '">' . esc_html__( 'Read-only', 'easysecure-custom-fields' ) . '</span>';
			}

			echo '</td></tr>';
		}

		echo '</tbody></table></div>';
	}

	private static function render_form( $slug ) {
		$values = array(
			'slug' => '', 'title' => '', 'menu_title' => '', 'parent' => '', 'capability' => 'manage_options', 'icon' => 'dashicons-admin-generic', 'position' => '',
		);
		$errors = array();

		if ( '' !== $slug ) {
			$values = array_merge( $values, self::get_stored()[ $slug ] );
		}

		$held = get_transient( self::held_key( $slug ) );

		if ( $held ) {
			delete_transient( self::held_key( $slug ) );
			$values = array_merge( $values, $held['input'] );
			$errors = $held['errors'];
		}

		$editing = '' !== $slug;

		echo '<div class="wrap escfb-wrap escfs-wrap escf-types-wrap"><h1>' . esc_html( $editing ? __( 'Edit Options Page', 'easysecure-custom-fields' ) : __( 'Add Options Page', 'easysecure-custom-fields' ) ) . '</h1>';

		if ( $errors ) {
			echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Not saved:', 'easysecure-custom-fields' ) . '</strong></p><ul>';

			foreach ( $errors as $message ) {
				echo '<li>' . esc_html( $message ) . '</li>';
			}

			echo '</ul></div>';
		}

		echo '<form method="post" id="escf-types-form" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="escf_save_options_page" />';
		echo '<input type="hidden" name="escf_orig" value="' . esc_attr( $slug ) . '" />';
		wp_nonce_field( 'escf_save_options_page' );
		echo '<table class="form-table" role="presentation">';

		self::row( __( 'Title', 'easysecure-custom-fields' ), self::input( 'title', $values['title'], array( 'required' => true, 'placeholder' => 'Site settings', 'data-escf-source' => 'singular' ) ), isset( $errors['title'] ) ? $errors['title'] : __( 'The heading on the page.', 'easysecure-custom-fields' ) );
		self::row( __( 'Menu title', 'easysecure-custom-fields' ), self::input( 'menu_title', $values['menu_title'], array( 'placeholder' => 'Site settings' ) ), __( 'The text in the admin menu. Empty uses the title.', 'easysecure-custom-fields' ) );

		$slug_attrs = array( 'required' => true, 'maxlength' => 60, 'placeholder' => 'site_settings', 'data-escf-slug' => $editing ? '' : '1' );

		if ( $editing ) {
			$slug_attrs['readonly'] = true;
		}

		self::row( __( 'Slug', 'easysecure-custom-fields' ), self::input( 'slug', $values['slug'], $slug_attrs ), isset( $errors['slug'] ) ? $errors['slug'] : ( $editing ? __( 'The slug cannot change after creation, because field groups and saved values point at it.', 'easysecure-custom-fields' ) : __( 'Lowercase letters, numbers and underscores. The "Options page" location rule uses it.', 'easysecure-custom-fields' ) ) );
		self::row( __( 'Where it appears', 'easysecure-custom-fields' ), self::select( 'parent', self::parents(), $values['parent'] ) );
		self::row( __( 'Who can edit it', 'easysecure-custom-fields' ), self::select( 'capability', self::capabilities(), $values['capability'] ) );
		self::row( __( 'Menu icon', 'easysecure-custom-fields' ), self::input( 'icon', $values['icon'], array( 'placeholder' => 'dashicons-admin-generic' ) ), isset( $errors['icon'] ) ? $errors['icon'] : __( 'A Dashicons class. Only used for a top-level menu.', 'easysecure-custom-fields' ) );
		self::row( __( 'Menu position', 'easysecure-custom-fields' ), self::input( 'position', $values['position'], array( 'type' => 'number', 'min' => 1, 'max' => 100, 'placeholder' => __( 'e.g. 60', 'easysecure-custom-fields' ) ) ), __( 'Optional. Only used for a top-level menu.', 'easysecure-custom-fields' ) );

		echo '</table><p class="submit"><button type="submit" class="button button-primary button-large">' . esc_html__( 'Save', 'easysecure-custom-fields' ) . '</button> <a class="button button-large" href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Cancel', 'easysecure-custom-fields' ) . '</a></p></form></div>';
	}

	private static function row( $label, $control, $help = '' ) {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . $control; // phpcs:ignore WordPress.Security.EscapeOutput -- built by input() / select().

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

	private static function select( $name, array $choices, $current ) {
		$html = '<select name="escf_def[' . esc_attr( $name ) . ']">';

		foreach ( $choices as $value => $label ) {
			$html .= '<option value="' . esc_attr( $value ) . '"' . selected( (string) $value, (string) $current, false ) . '>' . esc_html( $label ) . '</option>';
		}

		return $html . '</select>';
	}

	/* Handlers --------------------------------------------------------------- */

	public static function handle_save() {
		ESCF_Admin::require_cap();
		check_admin_referer( 'escf_save_options_page' );

		$orig   = isset( $_POST['escf_orig'] ) ? ESCF_Registry::clean_key( sanitize_text_field( wp_unslash( $_POST['escf_orig'] ) ) ) : '';
		$input  = isset( $_POST['escf_def'] ) && is_array( $_POST['escf_def'] ) ? wp_unslash( $_POST['escf_def'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$stored = self::get_stored();

		if ( '' !== $orig ) {
			if ( ! isset( $stored[ $orig ] ) ) {
				wp_die( esc_html__( 'That options page no longer exists.', 'easysecure-custom-fields' ), 404 );
			}

			$input['slug'] = $orig; // The slug is fixed once created.
		}

		list( $page, $errors ) = self::check( $input );

		if ( $page && '' === $orig && ( isset( $stored[ $page['slug'] ] ) || ESCF_Registry::get_options_page( $page['slug'] ) ) ) {
			$errors['slug'] = __( 'An options page with that slug already exists.', 'easysecure-custom-fields' );
			$page           = null;
		}

		if ( ! $page || $errors ) {
			$clean = array();

			foreach ( $input as $key => $value ) {
				$clean[ sanitize_key( $key ) ] = is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
			}

			set_transient( self::held_key( $orig ), array( 'input' => $clean, 'errors' => $errors ), MINUTE_IN_SECONDS * 10 );
			ESCF_Admin::redirect( self::PAGE, '' === $orig ? array( 'action' => 'add' ) : array( 'action' => 'edit', 'slug' => $orig ) );
		}

		self::save_stored( $page );
		ESCF_Admin::redirect( self::PAGE, array( 'escf-notice' => 'saved' ) );
	}

	public static function handle_delete() {
		ESCF_Admin::require_cap();

		$slug = isset( $_GET['slug'] ) ? ESCF_Registry::clean_key( sanitize_text_field( wp_unslash( $_GET['slug'] ) ) ) : '';

		check_admin_referer( 'escf_delete_options_page_' . $slug );

		self::delete_stored( $slug );
		ESCF_Admin::redirect( self::PAGE, array( 'escf-notice' => 'deleted' ) );
	}
}
