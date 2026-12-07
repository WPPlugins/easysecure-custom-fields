<?php
defined( 'ABSPATH' ) || exit;

/**
 * The Blocks screen: list, add, edit and delete blocks defined in the admin.
 * Blocks registered from code are listed but can't be edited here.
 */
final class ESCF_Admin_Blocks {

	public static function init() {
		add_action( 'admin_post_escf_save_block', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_escf_delete_block', array( __CLASS__, 'handle_delete' ) );
	}

	public static function render() {
		ESCF_Admin::require_cap();

		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$slug   = isset( $_GET['slug'] ) ? sanitize_text_field( wp_unslash( $_GET['slug'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

		if ( 'add' === $action || ( 'edit' === $action && isset( ESCF_Blocks::get_db()[ $slug ] ) ) ) {
			self::render_form( 'edit' === $action ? $slug : '' );
			return;
		}

		self::render_list();
	}

	private static function render_list() {
		$blocks = ESCF_Blocks::all();

		ESCF_Admin::header(
			__( 'Blocks', 'easysecure-custom-fields' ),
			__( 'A block gets its fields from field groups whose location rule is "Block is equal to" that block. Its front-end HTML comes from a template in your theme.', 'easysecure-custom-fields' ),
			admin_url( 'admin.php?page=' . ESCF_Admin::PAGE_BLOCKS . '&action=add' ),
			__( 'Add block', 'easysecure-custom-fields' )
		);
		ESCF_Admin::notices();

		if ( ! $blocks ) {
			echo '<div class="escfs-empty"><span class="escfs-empty-icon"><span class="dashicons dashicons-block-default" aria-hidden="true"></span></span>';
			echo '<h2>' . esc_html__( 'No blocks yet', 'easysecure-custom-fields' ) . '</h2>';
			echo '<p>' . esc_html__( 'A block is a piece of content people add in the block editor, with its own form. Create one, give it fields, and print it from a theme template.', 'easysecure-custom-fields' ) . '</p>';
			echo '<a href="' . esc_url( admin_url( 'admin.php?page=' . ESCF_Admin::PAGE_BLOCKS . '&action=add' ) ) . '" class="button button-primary button-hero">' . esc_html__( 'Add block', 'easysecure-custom-fields' ) . '</a></div></div>';
			return;
		}

		echo '<table class="widefat striped escfs-table"><thead><tr>';
		foreach ( array( 'Title', 'Name', 'Fields', 'Theme template', 'Source', '' ) as $heading ) {
			echo '<th>' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';

		foreach ( $blocks as $slug => $def ) {
			$name     = ESCF_Blocks::full_name( $slug );
			$count    = count( ESCF_Blocks::fields_for( $name ) );
			$template = 'escf-blocks/' . $slug . '.php';
			$found    = ! empty( $def['render_callback'] ) || locate_template( $template );
			$add      = admin_url( 'admin.php?page=' . ESCF_Admin::PAGE_GROUPS . '&action=add&block=' . rawurlencode( $name ) );

			echo '<tr><td><strong>' . esc_html( $def['title'] ) . '</strong></td>';
			echo '<td><code>' . esc_html( $name ) . '</code></td>';
			echo '<td>' . esc_html( (string) $count ) . ' &middot; <a href="' . esc_url( $add ) . '">' . esc_html__( 'Add field group', 'easysecure-custom-fields' ) . '</a></td>';
			echo '<td>' . ( ! empty( $def['render_callback'] ) ? esc_html__( 'Code callback', 'easysecure-custom-fields' ) : '<code>' . esc_html( $template ) . '</code> ' . ( $found ? '' : '<em>' . esc_html__( '(not found: shows each field instead)', 'easysecure-custom-fields' ) . '</em>' ) ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<td>' . esc_html( 'db' === $def['source'] ? __( 'Editor', 'easysecure-custom-fields' ) : __( 'Code', 'easysecure-custom-fields' ) ) . '</td><td class="escf-row-actions">';

			if ( 'db' === $def['source'] ) {
				$delete = wp_nonce_url( admin_url( 'admin-post.php?action=escf_delete_block&slug=' . rawurlencode( $slug ) ), 'escf_delete_block_' . $slug );
				ESCF_Admin::row_actions(
					admin_url( 'admin.php?page=' . ESCF_Admin::PAGE_BLOCKS . '&action=edit&slug=' . rawurlencode( $slug ) ),
					$delete,
					__( 'Delete this block? Posts that use it keep their saved values but show nothing until it is registered again.', 'easysecure-custom-fields' )
				);
			}

			echo '</td></tr>';
		}

		echo '</tbody></table></div>';
	}

	private static function render_form( $slug ) {
		$editing = '' !== $slug;
		$values  = array(
			'slug' => '', 'title' => '', 'description' => '', 'icon' => '', 'category' => 'widgets', 'keywords' => array(),
		);
		$errors  = array();

		if ( $editing ) {
			$values = array_merge( $values, ESCF_Blocks::get_db()[ $slug ] );
		}

		$held = get_transient( self::held_key( $slug ) );

		if ( $held ) {
			delete_transient( self::held_key( $slug ) );
			$values = array_merge( $values, $held['input'] );
			$errors = $held['errors'];
		}

		$keywords = is_array( $values['keywords'] ) ? implode( ', ', $values['keywords'] ) : (string) $values['keywords'];

		echo '<div class="wrap escfb-wrap escfs-wrap escf-types-wrap"><h1>' . esc_html( $editing ? __( 'Edit Block', 'easysecure-custom-fields' ) : __( 'Add Block', 'easysecure-custom-fields' ) ) . '</h1>';

		if ( $errors ) {
			echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Not saved:', 'easysecure-custom-fields' ) . '</strong></p><ul>';
			foreach ( $errors as $message ) {
				echo '<li>' . esc_html( $message ) . '</li>';
			}
			echo '</ul></div>';
		}

		echo '<form method="post" id="escf-types-form" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="escf_save_block" />';
		echo '<input type="hidden" name="escf_orig" value="' . esc_attr( $slug ) . '" />';
		wp_nonce_field( 'escf_save_block' );
		echo '<table class="form-table" role="presentation">';

		self::row( __( 'Title', 'easysecure-custom-fields' ), self::input( 'title', $values['title'], array( 'required' => true, 'data-escf-source' => 'title', 'placeholder' => __( 'e.g. Hero banner', 'easysecure-custom-fields' ) ) ), isset( $errors['title'] ) ? $errors['title'] : '' );
		self::row(
			__( 'Slug', 'easysecure-custom-fields' ),
			self::input( 'slug', $values['slug'], array( 'required' => true, 'placeholder' => 'hero-banner', 'maxlength' => 40, 'readonly' => $editing, 'data-escf-slug' => $editing ? '' : '1', 'data-escf-sep' => '-' ) ),
			isset( $errors['slug'] ) ? $errors['slug'] : sprintf( /* translators: %s: example block name */ __( 'The block is named %s. It cannot change once created.', 'easysecure-custom-fields' ), 'easysecure-custom-fields/' . ( '' !== $values['slug'] ? $values['slug'] : 'slug' ) )
		);
		self::row( __( 'Description', 'easysecure-custom-fields' ), self::input( 'description', $values['description'], array( 'placeholder' => __( 'e.g. A large image with a heading and a button', 'easysecure-custom-fields' ) ) ) );
		self::row( __( 'Icon', 'easysecure-custom-fields' ), self::input( 'icon', $values['icon'], array( 'placeholder' => 'calendar-alt' ) ), isset( $errors['icon'] ) ? $errors['icon'] : __( 'A Dashicons name. Optional.', 'easysecure-custom-fields' ) );

		$options = '';
		foreach ( ESCF_Blocks::CATEGORIES as $category ) {
			$options .= '<option value="' . esc_attr( $category ) . '"' . selected( $values['category'], $category, false ) . '>' . esc_html( $category ) . '</option>';
		}
		self::row( __( 'Category', 'easysecure-custom-fields' ), '<select name="escf_def[category]">' . $options . '</select>' );

		self::row( __( 'Keywords', 'easysecure-custom-fields' ), self::input( 'keywords', $keywords, array( 'placeholder' => __( 'e.g. banner, hero, header', 'easysecure-custom-fields' ) ) ), __( 'Comma separated, up to five. They help people find the block.', 'easysecure-custom-fields' ) );

		echo '</table><p class="submit"><button type="submit" class="button button-primary button-large">' . esc_html__( 'Save', 'easysecure-custom-fields' ) . '</button> <a class="button button-large" href="' . esc_url( admin_url( 'admin.php?page=' . ESCF_Admin::PAGE_BLOCKS ) ) . '">' . esc_html__( 'Cancel', 'easysecure-custom-fields' ) . '</a></p></form></div>';
	}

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

	public static function handle_save() {
		ESCF_Admin::require_cap();
		check_admin_referer( 'escf_save_block' );

		$orig  = isset( $_POST['escf_orig'] ) ? sanitize_text_field( wp_unslash( $_POST['escf_orig'] ) ) : '';
		$input = isset( $_POST['escf_def'] ) && is_array( $_POST['escf_def'] ) ? wp_unslash( $_POST['escf_def'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$db    = ESCF_Blocks::get_db();

		if ( '' !== $orig ) {
			if ( ! isset( $db[ $orig ] ) ) {
				wp_die( esc_html__( 'That block no longer exists.', 'easysecure-custom-fields' ), 404 );
			}

			$input['slug'] = $orig;
		}

		list( $def, $errors ) = ESCF_Blocks::check( $input );

		if ( '' === $orig && ! isset( $errors['slug'] ) ) {
			$slug = strtolower( trim( (string) ( isset( $input['slug'] ) ? $input['slug'] : '' ) ) );

			if ( isset( ESCF_Blocks::all()[ $slug ] ) || WP_Block_Type_Registry::get_instance()->is_registered( ESCF_Blocks::full_name( $slug ) ) ) {
				$errors['slug'] = __( 'A block with that slug already exists.', 'easysecure-custom-fields' );
				$def            = null;
			}
		}

		if ( $errors || ! $def ) {
			$clean = array();

			foreach ( $input as $key => $value ) {
				$clean[ sanitize_key( $key ) ] = is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
			}

			set_transient( self::held_key( $orig ), array( 'input' => $clean, 'errors' => $errors ), MINUTE_IN_SECONDS * 10 );
			ESCF_Admin::redirect( ESCF_Admin::PAGE_BLOCKS, '' === $orig ? array( 'action' => 'add' ) : array( 'action' => 'edit', 'slug' => $orig ) );
		}

		ESCF_Blocks::save_db( $def );
		ESCF_Admin::redirect( ESCF_Admin::PAGE_BLOCKS, array( 'escf-notice' => 'saved' ) );
	}

	public static function handle_delete() {
		ESCF_Admin::require_cap();

		$slug = isset( $_GET['slug'] ) ? sanitize_text_field( wp_unslash( $_GET['slug'] ) ) : '';

		check_admin_referer( 'escf_delete_block_' . $slug );
		ESCF_Blocks::delete_db( $slug );
		ESCF_Admin::redirect( ESCF_Admin::PAGE_BLOCKS, array( 'escf-notice' => 'deleted' ) );
	}

	private static function held_key( $slug ) {
		return 'escf_block_' . get_current_user_id() . '_' . ( '' === $slug ? 'new' : $slug );
	}
}
