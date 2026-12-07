<?php
defined( 'ABSPATH' ) || exit;

/**
 * Field groups on two more WordPress screens: the comment editor
 * (Comments > Edit) and the items of a navigation menu (Appearance > Menus).
 *
 * Comment values are stored as comment meta; menu item values are post meta on
 * the menu item, so escf_get_field( 'name', $menu_item_id ) reads them.
 * Invalid fields are skipped rather than blocking the save, because WordPress gives
 * neither screen a place to show our messages.
 */
final class ESCF_Screens_Extra {

	const MENU_KEY = 'escf_menu';

	public static function init() {
		add_action( 'add_meta_boxes_comment', array( __CLASS__, 'add_comment_boxes' ) );
		add_action( 'edit_comment', array( __CLASS__, 'save_comment' ) );

		add_action( 'wp_nav_menu_item_custom_fields', array( __CLASS__, 'render_menu_item' ), 10, 4 );
		add_action( 'wp_update_nav_menu_item', array( __CLASS__, 'save_menu_item' ), 10, 2 );
	}

	/* Shared ----------------------------------------------------------- */

	private static function matching( array $context ) {
		return array_filter(
			ESCF_Registry::get_groups(),
			function ( $group ) use ( $context ) {
				return ESCF_Location::matches( $group['location'], $context );
			}
		);
	}

	private static function nonce_ok( $action ) {
		$nonce = isset( $_POST[ ESCF_Post_Screen::NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ ESCF_Post_Screen::NONCE_FIELD ] ) ) : '';

		return (bool) wp_verify_nonce( $nonce, $action );
	}

	/**
	 * Stored values for a group's fields on one metadata object.
	 */
	private static function stored( array $group, $kind, $id ) {
		$values = array();

		foreach ( $group['fields'] as $field ) {
			if ( $id && metadata_exists( $kind, $id, $field['name'] ) ) {
				$values[ $field['name'] ] = get_metadata( $kind, $id, $field['name'], true );
			}
		}

		return $values;
	}

	/**
	 * Validates and stores the posted values of every group in a context, skipping invalid fields.
	 *
	 * @param array  $context Location context.
	 * @param array  $raw     Unslashed posted values by field name.
	 * @param string $kind    comment or post.
	 * @param int    $id      Object id.
	 */
	private static function save_values( array $context, array $raw, $kind, $id ) {
		$ref = array( 'kind' => $kind, 'id' => (int) $id );

		foreach ( self::matching( $context ) as $group ) {
			$result = ESCF_Form::process( $group['fields'], $raw );

			foreach ( $result['values'] as $name => $value ) {
				if ( isset( $result['errors'][ $name ] ) ) {
					continue;
				}

				update_metadata( $kind, $id, $name, wp_slash( ESCF_Hooks::before_store( $value, $name, $ref ) ) );
			}
		}

		do_action( 'escf/save_post', ESCF_API::target_of( $ref ) );
	}

	/* Comments --------------------------------------------------------- */

	public static function add_comment_boxes( $comment ) {
		foreach ( self::matching( ESCF_Location::for_comment( $comment ) ) as $group ) {
			add_meta_box(
				'escf-group-' . $group['key'],
				$group['title'],
				array( __CLASS__, 'render_comment_box' ),
				'comment',
				'side' === $group['position'] ? 'side' : 'normal',
				$group['priority'],
				array( 'group' => $group )
			);
		}
	}

	public static function render_comment_box( $comment, $box ) {
		static $nonce = false;

		if ( ! $nonce ) {
			wp_nonce_field( self::comment_nonce( $comment->comment_ID ), ESCF_Post_Screen::NONCE_FIELD );
			$nonce = true;
		}

		$group = $box['args']['group'];

		ESCF_Form::render_fields( $group['fields'], self::stored( $group, 'comment', (int) $comment->comment_ID ), array(), ESCF_Form::INPUT_KEY, $group );
	}

	public static function save_comment( $comment_id ) {
		if ( ! self::nonce_ok( self::comment_nonce( $comment_id ) ) || ! current_user_can( 'edit_comment', $comment_id ) ) {
			return;
		}

		$comment = get_comment( $comment_id );
		$raw     = isset( $_POST[ ESCF_Form::INPUT_KEY ] ) && is_array( $_POST[ ESCF_Form::INPUT_KEY ] ) ? wp_unslash( $_POST[ ESCF_Form::INPUT_KEY ] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput, WordPress.Security.NonceVerification.Missing -- sanitised per field type in ESCF_Form::process(); the nonce is checked above by nonce_ok().

		if ( $comment ) {
			self::save_values( ESCF_Location::for_comment( $comment ), $raw, 'comment', $comment_id );
		}
	}

	private static function comment_nonce( $comment_id ) {
		return 'escf_save_comment_' . (int) $comment_id;
	}

	/* Menu items ------------------------------------------------------- */

	/**
	 * Draws the fields inside one menu item of the Menus screen.
	 *
	 * @param int      $item_id   Menu item (post) id.
	 * @param WP_Post  $menu_item Menu item.
	 * @param int      $depth     Depth in the menu.
	 * @param stdClass $args      Walker arguments.
	 */
	public static function render_menu_item( $item_id, $menu_item = null, $depth = 0, $args = null ) {
		global $nav_menu_selected_id;

		$groups = self::matching( ESCF_Location::for_nav_menu_item( (int) $nav_menu_selected_id ) );

		foreach ( $groups as $group ) {
			if ( ! self::$menu_nonce ) {
				wp_nonce_field( 'escf_save_menu_items', ESCF_Post_Screen::NONCE_FIELD );
				self::$menu_nonce = true;
			}

			echo '<div class="escf-menu-item-fields">';
			ESCF_Form::render_fields( $group['fields'], self::stored( $group, 'post', (int) $item_id ), array(), self::MENU_KEY . '[' . (int) $item_id . ']', $group );
			echo '</div>';
		}
	}

	/** @var bool Whether the nonce field has been printed on this screen. */
	private static $menu_nonce = false;

	public static function save_menu_item( $menu_id, $item_id ) {
		if ( empty( $_POST[ self::MENU_KEY ][ $item_id ] ) || ! is_array( $_POST[ self::MENU_KEY ][ $item_id ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- checked below.
			return;
		}

		if ( ! self::nonce_ok( 'escf_save_menu_items' ) || ! current_user_can( 'edit_theme_options' ) ) {
			return;
		}

		$raw = wp_unslash( $_POST[ self::MENU_KEY ][ $item_id ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput, WordPress.Security.NonceVerification.Missing -- sanitised per field type in ESCF_Form::process(); the nonce is checked above by nonce_ok().

		self::save_values( ESCF_Location::for_nav_menu_item( (int) $menu_id ), $raw, 'post', $item_id );
	}
}
