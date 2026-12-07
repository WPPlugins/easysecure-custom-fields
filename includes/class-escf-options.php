<?php
defined( 'ABSPATH' ) || exit;

/**
 * Options pages registered with escf_register_options_page().
 *
 * Values live in wp_options as `escf_opt_{field name}`. When validation fails
 * the submitted values and messages are held in a transient so the form can
 * be shown again with the user's input.
 */
final class ESCF_Options {

	const OPTION_PREFIX = 'escf_opt_';

	private static $hooks = array();

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menus' ) );
		add_action( 'admin_post_escf_save_options', array( __CLASS__, 'handle_save' ) );
	}

	public static function hook_suffixes() {
		return self::$hooks;
	}

	public static function register_menus() {
		foreach ( ESCF_Registry::get_options_pages() as $page ) {
			$callback = function () use ( $page ) {
				ESCF_Options::render( $page );
			};

			if ( '' !== $page['parent'] ) {
				$hook = add_submenu_page( $page['parent'], $page['title'], $page['menu_title'], $page['capability'], $page['page_slug'], $callback );
			} else {
				$hook = add_menu_page( $page['title'], $page['menu_title'], $page['capability'], $page['page_slug'], $callback, $page['icon'], $page['position'] );
			}

			if ( $hook ) {
				self::$hooks[] = $hook;
			}
		}
	}

	public static function groups_for( $slug ) {
		$context = ESCF_Location::for_options( $slug );

		return array_filter(
			ESCF_Registry::get_groups(),
			function ( $group ) use ( $context ) {
				return ESCF_Location::matches( $group['location'], $context );
			}
		);
	}

	public static function render( array $page ) {
		if ( ! current_user_can( $page['capability'] ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'easysecure-custom-fields' ), 403 );
		}

		$held   = get_transient( self::held_key( $page['slug'] ) );
		$errors = $held ? $held['errors'] : array();
		$values = $held ? $held['values'] : array();

		if ( $held ) {
			delete_transient( self::held_key( $page['slug'] ) );
		}

		echo '<div class="wrap"><h1>' . esc_html( $page['title'] ) . '</h1>';

		if ( isset( $_GET['escf-saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'easysecure-custom-fields' ) . '</p></div>';
		}

		if ( $errors ) {
			echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Some fields were not saved:', 'easysecure-custom-fields' ) . '</strong></p><ul>';

			foreach ( $errors as $message ) {
				echo '<li>' . esc_html( $message ) . '</li>';
			}

			echo '</ul></div>';
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="escf_save_options" />';
		echo '<input type="hidden" name="escf_page" value="' . esc_attr( $page['slug'] ) . '" />';
		wp_nonce_field( self::nonce_action( $page['slug'] ), ESCF_Post_Screen::NONCE_FIELD );

		$groups = self::groups_for( $page['slug'] );

		if ( ! $groups ) {
			echo '<p>' . esc_html__( 'No field groups are assigned to this page yet.', 'easysecure-custom-fields' ) . '</p>';
		}

		foreach ( $groups as $group ) {
			$stored = $values;

			foreach ( $group['fields'] as $field ) {
				$key = self::OPTION_PREFIX . $field['name'];

				if ( ! array_key_exists( $field['name'], $stored ) ) {
					$value = get_option( $key, ESCF_API::MISSING );

					if ( ESCF_API::MISSING !== $value ) {
						$stored[ $field['name'] ] = $value;
					}
				}
			}

			$seamless = 'seamless' === $group['style'];

			echo '<div class="postbox' . ( $seamless ? ' escf-seamless' : '' ) . '"><h2 class="hndle"><span>' . esc_html( $group['title'] ) . '</span></h2><div class="inside">';
			ESCF_Form::render_fields( $group['fields'], $stored, $errors, ESCF_Form::INPUT_KEY, $group );
			echo '</div></div>';
		}

		if ( $groups ) {
			submit_button();
		}

		echo '</form></div>';
	}

	public static function handle_save() {
		$slug = isset( $_POST['escf_page'] ) ? sanitize_key( wp_unslash( $_POST['escf_page'] ) ) : '';
		$page = ESCF_Registry::get_options_page( $slug );

		if ( ! $page ) {
			wp_die( esc_html__( 'Unknown options page.', 'easysecure-custom-fields' ), 400 );
		}

		check_admin_referer( self::nonce_action( $slug ), ESCF_Post_Screen::NONCE_FIELD );

		if ( ! current_user_can( $page['capability'] ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'easysecure-custom-fields' ), 403 );
		}

		// Sanitised per field type inside ESCF_Form::process().
		$raw    = isset( $_POST[ ESCF_Form::INPUT_KEY ] ) ? wp_unslash( $_POST[ ESCF_Form::INPUT_KEY ] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$errors = array();
		$values = array();

		foreach ( self::groups_for( $slug ) as $group ) {
			$result = ESCF_Form::process( $group['fields'], $raw );
			$errors = array_merge( $errors, $result['errors'] );
			$values = array_merge( $values, $result['values'] );

			foreach ( $result['values'] as $name => $value ) {
				if ( ! isset( $result['errors'][ $name ] ) ) {
					update_option( self::OPTION_PREFIX . $name, ESCF_Hooks::before_store( $value, $name, array( 'kind' => 'option', 'id' => 0 ) ), false );
				}
			}
		}

		do_action( 'escf/save_post', 'option' );

		$back = remove_query_arg( array( 'escf-saved' ), wp_get_referer() ? wp_get_referer() : admin_url() );

		if ( $errors ) {
			set_transient( self::held_key( $slug ), compact( 'errors', 'values' ), MINUTE_IN_SECONDS * 2 );
		} else {
			$back = add_query_arg( 'escf-saved', '1', $back );
		}

		wp_safe_redirect( $back );
		exit;
	}

	private static function nonce_action( $slug ) {
		return 'escf_save_options_' . $slug;
	}

	private static function held_key( $slug ) {
		return 'escf_held_' . get_current_user_id() . '_' . $slug;
	}
}
