<?php
defined( 'ABSPATH' ) || exit;

/**
 * REST API access to field values.
 *
 * Only field groups with "show in REST" switched on are exposed. They appear
 * as an `escf` object on posts, terms and users, and under
 * `/easysecure-custom-fields/v1/options/{page}` for options pages. Writes go through the
 * same sanitising and validation as the admin forms, and WordPress has
 * already checked that the caller may edit the post, term or user.
 */
final class ESCF_Rest {

	const NAMESPACE_ = 'easysecure-custom-fields/v1';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register' ) );
	}

	public static function register() {
		foreach ( get_post_types( array( 'show_in_rest' => true ) ) as $post_type ) {
			register_rest_field( $post_type, 'escf', self::field_args( 'post' ) );
		}

		foreach ( get_taxonomies( array( 'show_in_rest' => true ) ) as $taxonomy ) {
			register_rest_field( $taxonomy, 'escf', self::field_args( 'term' ) );
		}

		register_rest_field( 'user', 'escf', self::field_args( 'user' ) );

		register_rest_route(
			self::NAMESPACE_,
			'/options/(?P<slug>[a-z0-9_]+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_options' ),
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( __CLASS__, 'update_options' ),
					'permission_callback' => array( __CLASS__, 'can_edit_options' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_,
			'/groups',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_groups' ),
				'permission_callback' => function () {
					return current_user_can( 'edit_posts' );
				},
			)
		);
	}

	/* Posts, terms, users ---------------------------------------------- */

	private static function field_args( $kind ) {
		return array(
			'get_callback'    => function ( $object ) use ( $kind ) {
				// Some core responses that share a post type's fields (for example a theme's global styles) have no id.
				if ( empty( $object['id'] ) ) {
					return (object) array();
				}

				return self::read( array( 'kind' => $kind, 'id' => (int) $object['id'] ) );
			},
			'update_callback' => function ( $value, $object ) use ( $kind ) {
				$id = isset( $object->term_id ) ? $object->term_id : $object->ID;

				return self::write( array( 'kind' => $kind, 'id' => (int) $id ), $value );
			},
			'schema'          => array(
				'description'          => __( 'Custom field values from EasySecure Custom Fields.', 'easysecure-custom-fields' ),
				'type'                 => 'object',
				'context'              => array( 'view', 'edit' ),
				'additionalProperties' => true,
			),
		);
	}

	/**
	 * Field groups for a target that are switched on for REST.
	 */
	public static function exposed_groups( array $ref ) {
		return array_filter(
			ESCF_API::groups_for( $ref ),
			function ( $group ) {
				return ! empty( $group['show_in_rest'] );
			}
		);
	}

	/**
	 * @return object Formatted values by field name.
	 */
	public static function read( array $ref ) {
		$out = array();

		ESCF_Field::$for_rest = true;

		foreach ( self::exposed_groups( $ref ) as $group ) {
			foreach ( $group['fields'] as $field ) {
				if ( ! ESCF_Registry::stores_value( $field ) ) {
					continue;
				}

				$type                  = ESCF_Registry::get_type( $field['type'] );
				$out[ $field['name'] ] = ESCF_API::format( ESCF_API::get_raw( $field['name'], $ref, $field ), $field, $ref );
			}
		}

		ESCF_Field::$for_rest = false;

		return (object) $out;
	}

	/**
	 * Sanitises and validates posted values against groups, field by field.
	 * Only fields that are present in `$input` are looked at, so a request
	 * can update some fields without touching the rest.
	 *
	 * @param array[] $groups Field groups.
	 * @param array   $input  Values keyed by field name.
	 * @return array{values: array, errors: array}
	 */
	public static function apply( array $groups, array $input ) {
		$values = array();
		$errors = array();

		foreach ( $groups as $group ) {
			$fields = array_values(
				array_filter(
					$group['fields'],
					function ( $field ) use ( $input ) {
						return array_key_exists( $field['name'], $input );
					}
				)
			);

			if ( $fields ) {
				$result = ESCF_Form::process( $fields, $input );
				$values = array_merge( $values, $result['values'] );
				$errors = array_merge( $errors, $result['errors'] );
			}
		}

		return array(
			'values' => $values,
			'errors' => $errors,
		);
	}

	/**
	 * @return true|WP_Error
	 */
	public static function write( array $ref, $input ) {
		if ( ! is_array( $input ) ) {
			return new WP_Error( 'escf_invalid', __( 'The escf value must be an object.', 'easysecure-custom-fields' ), array( 'status' => 400 ) );
		}

		$result = self::apply( self::exposed_groups( $ref ), $input );

		if ( $result['errors'] ) {
			return new WP_Error(
				'escf_invalid',
				implode( ' ', $result['errors'] ),
				array(
					'status' => 400,
					'errors' => $result['errors'],
				)
			);
		}

		foreach ( $result['values'] as $name => $value ) {
			ESCF_API::store( $name, $value, $ref );
		}

		return true;
	}

	/* Options pages ---------------------------------------------------- */

	public static function can_edit_options( WP_REST_Request $request ) {
		$page = ESCF_Registry::get_options_page( $request['slug'] );

		return $page && current_user_can( $page['capability'] );
	}

	public static function get_options( WP_REST_Request $request ) {
		if ( ! ESCF_Registry::get_options_page( $request['slug'] ) ) {
			return new WP_Error( 'escf_not_found', __( 'Unknown options page.', 'easysecure-custom-fields' ), array( 'status' => 404 ) );
		}

		return rest_ensure_response( self::read_options( $request['slug'] ) );
	}

	public static function update_options( WP_REST_Request $request ) {
		if ( ! ESCF_Registry::get_options_page( $request['slug'] ) ) {
			return new WP_Error( 'escf_not_found', __( 'Unknown options page.', 'easysecure-custom-fields' ), array( 'status' => 404 ) );
		}

		$ref    = array( 'kind' => 'option', 'id' => 0 );
		$groups = self::exposed_options_groups( $request['slug'] );
		$input  = $request->get_json_params();
		$result = self::apply( $groups, is_array( $input ) ? $input : array() );

		if ( $result['errors'] ) {
			return new WP_Error( 'escf_invalid', implode( ' ', $result['errors'] ), array( 'status' => 400, 'errors' => $result['errors'] ) );
		}

		foreach ( $result['values'] as $name => $value ) {
			ESCF_API::store( $name, $value, $ref );
		}

		return rest_ensure_response( self::read_options( $request['slug'] ) );
	}

	private static function exposed_options_groups( $slug ) {
		return array_filter(
			ESCF_Options::groups_for( $slug ),
			function ( $group ) {
				return ! empty( $group['show_in_rest'] );
			}
		);
	}

	private static function read_options( $slug ) {
		$ref = array( 'kind' => 'option', 'id' => 0 );
		$out = array();

		ESCF_Field::$for_rest = true;

		foreach ( self::exposed_options_groups( $slug ) as $group ) {
			foreach ( $group['fields'] as $field ) {
				if ( ! ESCF_Registry::stores_value( $field ) ) {
					continue;
				}

				$type                  = ESCF_Registry::get_type( $field['type'] );
				$out[ $field['name'] ] = ESCF_API::format( ESCF_API::get_raw( $field['name'], $ref, $field ), $field, $ref );
			}
		}

		ESCF_Field::$for_rest = false;

		return (object) $out;
	}

	/* Definitions ------------------------------------------------------ */

	/**
	 * Field group definitions, for headless front ends that build forms or
	 * validate input from the schema.
	 */
	public static function get_groups() {
		$out = array();

		foreach ( ESCF_Registry::get_groups() as $group ) {
			if ( ! empty( $group['show_in_rest'] ) ) {
				unset( $group['source'] );
				$out[] = $group;
			}
		}

		return rest_ensure_response( $out );
	}
}
