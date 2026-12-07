<?php
defined( 'ABSPATH' ) || exit;

/**
 * Field groups on user screens (profile, edit user, add user) and on the add
 * and edit screens of taxonomy terms.
 *
 * Users: a failed validation stops the save and WordPress shows our messages
 * in its own error list, because core gives us a hook to do that.
 * Terms: the add form can be stopped the same way. WordPress has no such hook
 * for editing a term, so there invalid fields are skipped and the messages
 * are shown under the fields on the next load.
 */
final class ESCF_Meta_Screens {

	/** @var string[] Validation messages from the current user save, by field name. */
	private static $user_errors = array();

	public static function init() {
		add_action( 'show_user_profile', array( __CLASS__, 'render_profile' ) );
		add_action( 'edit_user_profile', array( __CLASS__, 'render_edit_user' ) );
		add_action( 'user_new_form', array( __CLASS__, 'render_new_user' ) );
		add_action( 'personal_options_update', array( __CLASS__, 'save_user' ) );
		add_action( 'edit_user_profile_update', array( __CLASS__, 'save_user' ) );
		add_action( 'user_profile_update_errors', array( __CLASS__, 'user_errors' ), 10, 3 );
		add_action( 'user_register', array( __CLASS__, 'save_new_user' ) );

		add_action( 'admin_init', array( __CLASS__, 'register_term_hooks' ) );
		add_filter( 'pre_insert_term', array( __CLASS__, 'check_new_term' ), 10, 2 );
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

	/**
	 * Unslashed `$_POST['escf']`, or null when the form wasn't submitted.
	 */
	private static function posted() {
		// Sanitised per field type inside ESCF_Form::process().
		return isset( $_POST[ ESCF_Form::INPUT_KEY ] ) && is_array( $_POST[ ESCF_Form::INPUT_KEY ] ) ? wp_unslash( $_POST[ ESCF_Form::INPUT_KEY ] ) : null; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
	}

	private static function nonce_ok( $action ) {
		$nonce = isset( $_POST[ ESCF_Post_Screen::NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ ESCF_Post_Screen::NONCE_FIELD ] ) ) : '';

		return (bool) wp_verify_nonce( $nonce, $action );
	}

	/**
	 * Runs every group of a context over the posted values.
	 *
	 * @return array{values: array, errors: array}
	 */
	private static function process( array $context ) {
		$raw    = self::posted();
		$values = array();
		$errors = array();

		foreach ( self::matching( $context ) as $group ) {
			$result = ESCF_Form::process( $group['fields'], null === $raw ? array() : $raw );
			$values = array_merge( $values, $result['values'] );
			$errors = array_merge( $errors, $result['errors'] );
		}

		return array(
			'values' => array_diff_key( $values, $errors ),
			'errors' => $errors,
		);
	}

	private static function store_all( array $values, $kind, $id ) {
		$ref = array( 'kind' => $kind, 'id' => (int) $id );

		foreach ( $values as $name => $value ) {
			update_metadata( $kind, $id, $name, wp_slash( ESCF_Hooks::before_store( $value, $name, $ref ) ) );
		}

		if ( $values ) {
			do_action( 'escf/save_post', ESCF_API::target_of( $ref ) );
		}
	}

	/**
	 * Stored values for a group's fields, with a posted value taking priority.
	 */
	private static function current_values( array $group, $kind, $id, $posted ) {
		if ( null !== $posted ) {
			return ESCF_Form::process( $group['fields'], $posted )['values'];
		}

		$values = array();

		foreach ( $group['fields'] as $field ) {
			if ( $id && metadata_exists( $kind, $id, $field['name'] ) ) {
				$values[ $field['name'] ] = get_metadata( $kind, $id, $field['name'], true );
			}
		}

		return $values;
	}

	/* Users ------------------------------------------------------------ */

	public static function render_profile( $user ) {
		self::render_user( $user->ID, 'profile' );
	}

	public static function render_edit_user( $user ) {
		self::render_user( $user->ID, 'edit' );
	}

	public static function render_new_user() {
		self::render_user( 0, 'add' );
	}

	private static function render_user( $user_id, $form ) {
		$groups = self::matching( ESCF_Location::for_user( $user_id, $form ) );

		if ( ! $groups ) {
			return;
		}

		$posted = self::posted();

		wp_nonce_field( self::user_nonce( $user_id ), ESCF_Post_Screen::NONCE_FIELD );

		foreach ( $groups as $group ) {
			echo '<h2>' . esc_html( $group['title'] ) . '</h2><div class="escf-meta-box">';
			ESCF_Form::render_fields( $group['fields'], self::current_values( $group, 'user', $user_id, $posted ), array(), ESCF_Form::INPUT_KEY, $group );
			echo '</div>';
		}
	}

	/**
	 * Runs just before WordPress validates the profile. Valid values are saved
	 * here; if anything is invalid nothing is saved and user_errors() reports it.
	 */
	public static function save_user( $user_id ) {
		self::$user_errors = array();

		if ( ! self::nonce_ok( self::user_nonce( $user_id ) ) || ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}

		$form   = get_current_user_id() === (int) $user_id ? 'profile' : 'edit';
		$result = self::process( ESCF_Location::for_user( $user_id, $form ) );

		if ( $result['errors'] ) {
			self::$user_errors = $result['errors'];
			return;
		}

		self::store_all( $result['values'], 'user', $user_id );
	}

	/**
	 * Adds our messages to WordPress's own list, which stops the save.
	 */
	public static function user_errors( $errors, $update, $user ) {
		if ( ! $update ) {
			if ( ! self::nonce_ok( self::user_nonce( 0 ) ) ) {
				return;
			}

			self::$user_errors = self::process( ESCF_Location::for_user( 0, 'add' ) )['errors'];
		}

		foreach ( self::$user_errors as $name => $message ) {
			$errors->add( 'escf_' . $name, esc_html( $message ) );
		}
	}

	public static function save_new_user( $user_id ) {
		if ( ! self::nonce_ok( self::user_nonce( 0 ) ) || ! current_user_can( 'create_users' ) ) {
			return;
		}

		self::store_all( self::process( ESCF_Location::for_user( 0, 'add' ) )['values'], 'user', $user_id );
	}

	private static function user_nonce( $user_id ) {
		return 'escf_save_user_' . (int) $user_id;
	}

	/* Terms ------------------------------------------------------------ */

	public static function register_term_hooks() {
		foreach ( get_taxonomies( array( 'show_ui' => true ) ) as $taxonomy ) {
			add_action(
				$taxonomy . '_add_form_fields',
				function () use ( $taxonomy ) {
					self::render_term( $taxonomy, 0 );
				}
			);
			add_action(
				$taxonomy . '_edit_form_fields',
				function ( $term ) use ( $taxonomy ) {
					self::render_term( $taxonomy, $term->term_id );
				}
			);
			add_action(
				'created_' . $taxonomy,
				function ( $term_id ) use ( $taxonomy ) {
					self::save_term( $taxonomy, $term_id, true );
				}
			);
			add_action(
				'edited_' . $taxonomy,
				function ( $term_id ) use ( $taxonomy ) {
					self::save_term( $taxonomy, $term_id, false );
				}
			);
		}
	}

	private static function render_term( $taxonomy, $term_id ) {
		$groups = self::matching( ESCF_Location::for_term( $taxonomy ) );

		if ( ! $groups ) {
			return;
		}

		$held   = $term_id ? get_transient( self::term_key( $term_id ) ) : false;
		$errors = $held ? $held['errors'] : array();
		$edit   = $term_id > 0;

		echo $edit ? '<tr class="form-field escf-term-fields"><td colspan="2">' : '<div class="form-field escf-term-fields">'; // phpcs:ignore WordPress.Security.EscapeOutput
		wp_nonce_field( self::term_nonce( $term_id ), ESCF_Post_Screen::NONCE_FIELD );

		foreach ( $groups as $group ) {
			$values = self::current_values( $group, 'term', $term_id, null );

			if ( $held ) {
				$values = array_merge( $values, $held['values'] );
			}

			echo '<h2>' . esc_html( $group['title'] ) . '</h2>';
			ESCF_Form::render_fields( $group['fields'], $values, $errors, ESCF_Form::INPUT_KEY, $group );
		}

		echo $edit ? '</td></tr>' : '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	/**
	 * Stops a new term from being created when its fields are invalid. The add
	 * form is submitted in the background, and this message is what it shows.
	 */
	public static function check_new_term( $term, $taxonomy ) {
		if ( ! self::nonce_ok( self::term_nonce( 0 ) ) ) {
			return $term;
		}

		$errors = self::process( ESCF_Location::for_term( $taxonomy ) )['errors'];

		return $errors ? new WP_Error( 'escf_invalid', implode( ' ', $errors ) ) : $term;
	}

	private static function save_term( $taxonomy, $term_id, $created ) {
		if ( ! self::nonce_ok( self::term_nonce( $created ? 0 : $term_id ) ) || ! current_user_can( 'edit_term', $term_id ) ) {
			return;
		}

		$context  = ESCF_Location::for_term( $taxonomy );
		$raw      = self::posted();
		$rejected = array();
		$errors   = array();

		delete_transient( self::term_key( $term_id ) );

		foreach ( self::matching( $context ) as $group ) {
			$result = ESCF_Form::process( $group['fields'], null === $raw ? array() : $raw );
			$errors = array_merge( $errors, $result['errors'] );

			foreach ( $result['values'] as $name => $value ) {
				if ( isset( $result['errors'][ $name ] ) ) {
					$rejected[ $name ] = $value;
				} else {
					self::store_all( array( $name => $value ), 'term', $term_id );
				}
			}
		}

		if ( $errors && ! $created ) {
			set_transient( self::term_key( $term_id ), array( 'errors' => $errors, 'values' => $rejected ), MINUTE_IN_SECONDS * 5 );
		}
	}

	private static function term_nonce( $term_id ) {
		return 'escf_save_term_' . ( $term_id ? (int) $term_id : 'new' );
	}

	private static function term_key( $term_id ) {
		return 'escf_term_' . get_current_user_id() . '_' . (int) $term_id;
	}
}
