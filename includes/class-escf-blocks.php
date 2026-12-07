<?php
defined( 'ABSPATH' ) || exit;

/**
 * Gutenberg blocks whose fields come from field groups.
 *
 * A block is a dynamic block named `easysecure-custom-fields/{slug}`. Its fields are the
 * groups with a location rule "Block is equal to easysecure-custom-fields/{slug}", so the
 * same group editor, field types and validation are used everywhere.
 *
 * In the editor the block shows the same form as a meta box. The form's
 * values are kept in a `data` attribute and the front end is rendered by PHP
 * from a theme template, `escf-blocks/{slug}.php` by default.
 */
final class ESCF_Blocks {

	const OPTION    = 'escf_blocks';
	const PREFIX     = 'easysecure-custom-fields';
	const CATEGORIES = array( 'text', 'media', 'design', 'widgets', 'theme', 'embed' );

	/** @var array[] Blocks registered from code, by slug. */
	private static $code = array();

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_all' ), 20 );
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue_editor' ) );
		add_action( 'enqueue_block_assets', array( __CLASS__, 'enqueue_iframe_styles' ) );
	}

	/**
	 * The editor canvas is an iframe that only receives styles enqueued on
	 * `enqueue_block_assets`, so the field styles are added here as well.
	 */
	public static function enqueue_iframe_styles() {
		if ( is_admin() && self::all() ) {
			wp_enqueue_style( 'escf-admin', ESCF_URL . 'assets/css/admin.css', array( 'dashicons' ), ESCF_VERSION );
		}
	}

	/* Definitions ------------------------------------------------------ */

	/**
	 * Registers a block from code. Takes the same keys as the Blocks screen
	 * (slug, title, description, icon, category, keywords) and an
	 * optional `render_callback( $fields, $block, $is_preview )`.
	 */
	public static function register( array $args ) {
		list( $def ) = self::check( $args );

		if ( ! $def ) {
			return false;
		}

		if ( isset( $args['render_callback'] ) && is_callable( $args['render_callback'] ) ) {
			$def['render_callback'] = $args['render_callback'];
		}

		self::$code[ $def['slug'] ] = $def;

		return true;
	}

	public static function get_db() {
		$blocks = get_option( self::OPTION, array() );

		return is_array( $blocks ) ? $blocks : array();
	}

	public static function save_db( array $def ) {
		$blocks               = self::get_db();
		$blocks[ $def['slug'] ] = $def;

		update_option( self::OPTION, $blocks, false );
	}

	public static function delete_db( $slug ) {
		$blocks = self::get_db();

		if ( ! isset( $blocks[ $slug ] ) ) {
			return false;
		}

		unset( $blocks[ $slug ] );
		update_option( self::OPTION, $blocks, false );

		return true;
	}

	/**
	 * Blocks from the database and from code. Code wins when a slug is in both.
	 *
	 * @return array[] By slug; each has a `source` of code or db.
	 */
	public static function all() {
		$out = array();

		foreach ( self::get_db() as $slug => $def ) {
			$def['source'] = 'db';
			$out[ $slug ]  = $def;
		}

		foreach ( self::$code as $slug => $def ) {
			$def['source'] = 'code';
			$out[ $slug ]  = $def;
		}

		return $out;
	}

	public static function full_name( $slug ) {
		return self::PREFIX . '/' . $slug;
	}

	/**
	 * Finds a block by `easysecure-custom-fields/slug` or by slug alone.
	 */
	public static function find( $name ) {
		$slug   = 0 === strpos( (string) $name, self::PREFIX . '/' ) ? substr( $name, strlen( self::PREFIX ) + 1 ) : (string) $name;
		$blocks = self::all();

		return isset( $blocks[ $slug ] ) ? $blocks[ $slug ] : null;
	}

	/**
	 * @param array $in Raw input from a form, an import file or code.
	 * @return array{0: array|null, 1: array} Clean definition (null when invalid) and messages by field.
	 */
	public static function check( array $in ) {
		$errors = array();
		$slug   = isset( $in['slug'] ) && is_scalar( $in['slug'] ) ? strtolower( trim( (string) $in['slug'] ) ) : '';
		$icon   = isset( $in['icon'] ) && is_scalar( $in['icon'] ) ? trim( (string) $in['icon'] ) : '';
		$icon   = 0 === strpos( $icon, 'dashicons-' ) ? substr( $icon, 10 ) : $icon;

		if ( 1 !== preg_match( '/^[a-z0-9-]{1,40}$/', $slug ) ) {
			$errors['slug'] = __( 'The slug must be 1 to 40 characters: lowercase letters, numbers and dashes.', 'easysecure-custom-fields' );
		}

		$title = sanitize_text_field( isset( $in['title'] ) && is_scalar( $in['title'] ) ? (string) $in['title'] : '' );

		if ( '' === $title ) {
			$errors['title'] = __( 'Enter a title.', 'easysecure-custom-fields' );
		}

		if ( '' !== $icon && 1 !== preg_match( '/^[a-z0-9-]+$/', $icon ) ) {
			$errors['icon'] = __( 'Use a Dashicons name such as calendar-alt, or leave it empty.', 'easysecure-custom-fields' );
		}

		$keywords = isset( $in['keywords'] ) ? $in['keywords'] : array();
		$keywords = is_array( $keywords ) ? $keywords : explode( ',', (string) $keywords );
		$keywords = array_slice( array_values( array_filter( array_map( 'sanitize_text_field', array_filter( $keywords, 'is_scalar' ) ), 'strlen' ) ), 0, 5 );

		$def = array(
			'slug'        => $slug,
			'title'       => $title,
			'description' => sanitize_text_field( isset( $in['description'] ) && is_scalar( $in['description'] ) ? (string) $in['description'] : '' ),
			'icon'        => $icon,
			'category'    => isset( $in['category'] ) && in_array( $in['category'], self::CATEGORIES, true ) ? $in['category'] : 'widgets',
			'keywords'    => $keywords,
		);

		return array( $errors ? null : $def, $errors );
	}

	/* Fields and rendering --------------------------------------------- */

	/**
	 * The fields of every field group that targets this block.
	 *
	 * @return array[]
	 */
	public static function fields_for( $name ) {
		$context = ESCF_Location::for_block( $name );
		$fields  = array();

		foreach ( ESCF_Registry::get_groups() as $group ) {
			if ( ESCF_Location::matches( $group['location'], $context ) ) {
				foreach ( $group['fields'] as $field ) {
					$fields[ $field['name'] ] = $field;
				}
			}
		}

		return array_values( $fields );
	}

	/**
	 * Renders a block's front-end HTML. Values are sanitised again here, so
	 * whatever is saved in the post content can't put anything unsafe on the page.
	 */
	public static function render( array $def, array $attrs, $is_preview = false ) {
		$name   = self::full_name( $def['slug'] );
		$fields = self::fields_for( $name );
		$data   = isset( $attrs['data'] ) && is_array( $attrs['data'] ) ? $attrs['data'] : array();
		$result = ESCF_Form::process( $fields, $data );
		$clean  = array_diff_key( $result['values'], $result['errors'] ); // A value that fails validation is treated as empty.
		$values = array();

		foreach ( $fields as $field ) {
			$type = ESCF_Registry::get_type( $field['type'] );

			if ( ! $type || ! $type->stores_value ) {
				continue; // Tabs, accordions and messages carry no value.
			}

			$values[ $field['name'] ] = $type->format_value( isset( $clean[ $field['name'] ] ) ? $clean[ $field['name'] ] : $field['default'], $field );
		}

		$block = array(
			'name'  => $name,
			'slug'  => $def['slug'],
			'title' => $def['title'],
		);

		if ( ! empty( $def['render_callback'] ) ) {
			ob_start();
			call_user_func( $def['render_callback'], $values, $block, $is_preview );

			return ob_get_clean();
		}

		$file = apply_filters( 'escf/block_template', locate_template( 'escf-blocks/' . $def['slug'] . '.php' ), $def );
		$file = self::theme_file( $file );

		if ( $file ) {
			ob_start();
			$template = function ( $fields, $block, $is_preview ) use ( $file ) {
				include $file;
			};
			$template( $values, $block, $is_preview );

			return ob_get_clean();
		}

		return self::default_markup( $def, $fields, $clean );
	}

	/**
	 * A template may only be a PHP file inside the active theme or its parent. The path is checked after links are
	 * resolved, so neither a setting nor the escf/block_template filter can point the include anywhere else.
	 *
	 * @param mixed $file Path from locate_template() or the escf/block_template filter.
	 * @return string The real path, or an empty string when it is not a PHP file in a theme folder.
	 */
	private static function theme_file( $file ) {
		if ( ! is_string( $file ) || '' === $file || 'php' !== strtolower( pathinfo( $file, PATHINFO_EXTENSION ) ) ) {
			return '';
		}

		$real = realpath( $file );

		if ( false === $real ) {
			return '';
		}

		foreach ( array_unique( array( get_stylesheet_directory(), get_template_directory() ) ) as $dir ) {
			$dir = realpath( $dir );

			if ( false !== $dir && 0 === strpos( wp_normalize_path( $real ), trailingslashit( wp_normalize_path( $dir ) ) ) ) {
				return $real;
			}
		}

		return '';
	}

	/**
	 * What a block prints when the theme has no template for it: each field's own HTML output.
	 */
	private static function default_markup( array $def, array $fields, array $clean ) {
		$html = '';

		foreach ( $fields as $field ) {
			$type = ESCF_Registry::get_type( $field['type'] );
			$out  = $type && isset( $clean[ $field['name'] ] ) ? $type->output( $clean[ $field['name'] ], $field ) : '';

			if ( '' !== $out ) {
				$html .= '<div class="escf-block__field escf-block__field--' . esc_attr( $field['name'] ) . '">' . $out . '</div>';
			}
		}

		return '<div class="escf-block escf-block--' . esc_attr( $def['slug'] ) . '">' . $html . '</div>';
	}

	/* Registration ----------------------------------------------------- */

	public static function register_all() {
		$registry = WP_Block_Type_Registry::get_instance();

		foreach ( self::all() as $def ) {
			$name = self::full_name( $def['slug'] );

			if ( $registry->is_registered( $name ) ) {
				continue;
			}

			register_block_type(
				$name,
				array(
					'api_version'     => 2,
					'title'           => $def['title'],
					'description'     => $def['description'],
					'category'        => $def['category'],
					'icon'            => '' !== $def['icon'] ? $def['icon'] : 'layout',
					'keywords'        => $def['keywords'],
					'attributes'      => array(
						'data' => array( 'type' => 'object', 'default' => array() ),
						'mode' => array( 'type' => 'string', 'default' => 'edit' ),
					),
					'render_callback' => function ( $attributes ) use ( $def ) {
						// WordPress prints what this returns, whether it came from a theme template, a callback or the default markup.
						return wp_kses( ESCF_Html::without_code( self::render( $def, is_array( $attributes ) ? $attributes : array() ) ), ESCF_Html::allowed( 'block' ) );
					},
				)
			);
		}
	}

	public static function enqueue_editor() {
		$blocks = array();

		foreach ( self::all() as $def ) {
			$blocks[] = array(
				'name'        => self::full_name( $def['slug'] ),
				'title'       => $def['title'],
				'description' => $def['description'],
				'category'    => $def['category'],
				'icon'        => '' !== $def['icon'] ? $def['icon'] : 'layout',
				'keywords'    => $def['keywords'],
			);
		}

		if ( ! $blocks ) {
			return;
		}

		escf_enqueue_field_assets();
		wp_enqueue_script( 'escf-blocks', ESCF_URL . 'assets/js/blocks.js', array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-api-fetch', 'jquery', 'escf-admin' ), ESCF_VERSION, true );
		wp_localize_script(
			'escf-blocks',
			'escfBlocks',
			array(
				'blocks' => $blocks,
				'i18n'   => array(
					'edit'    => __( 'Edit fields', 'easysecure-custom-fields' ),
					'preview' => __( 'Preview', 'easysecure-custom-fields' ),
					'loading' => __( 'Loading…', 'easysecure-custom-fields' ),
				),
			)
		);
	}

	/* REST routes used by the editor ----------------------------------- */

	public static function register_routes() {
		$routes = array(
			'block-form'    => 'rest_form',
			'block-values'  => 'rest_values',
			'block-preview' => 'rest_preview',
		);

		foreach ( $routes as $route => $callback ) {
			register_rest_route(
				ESCF_Rest::NAMESPACE_,
				'/' . $route,
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => function ( WP_REST_Request $request ) use ( $callback ) {
						// The IDs in these requests come from the browser, so each must be one the user may see.
						ESCF_Field_Relation::$check_access = true;

						try {
							return call_user_func( array( __CLASS__, $callback ), $request );
						} finally {
							ESCF_Field_Relation::$check_access = false;
						}
					},
					'permission_callback' => function () {
						return current_user_can( 'edit_posts' );
					},
				)
			);
		}
	}

	private static function block_from( WP_REST_Request $request ) {
		$def = self::find( (string) $request->get_param( 'block' ) );

		return $def ? $def : new WP_Error( 'escf_not_found', __( 'Unknown block.', 'easysecure-custom-fields' ), array( 'status' => 404 ) );
	}

	/**
	 * The form for a block, as HTML the editor puts inside the block.
	 */
	public static function rest_form( WP_REST_Request $request ) {
		$def = self::block_from( $request );

		if ( is_wp_error( $def ) ) {
			return $def;
		}

		$name   = self::full_name( $def['slug'] );
		$fields = self::fields_for( $name );
		$input  = $request->get_param( 'values' );

		if ( ! $fields ) {
			/* translators: %s: block name */
			return array( 'html' => '<p class="description">' . esc_html( sprintf( __( 'No field group targets this block yet. Add a group with the location rule "Block is equal to %s".', 'easysecure-custom-fields' ), $name ) ) . '</p>' );
		}

		ESCF_Form::$id_salt        = substr( preg_replace( '/[^a-z0-9]/i', '', (string) $request->get_param( 'uid' ) ), 0, 12 );
		ESCF_Field_Wysiwyg::$plain = true;

		ob_start();
		ESCF_Form::render_fields( $fields, ESCF_Form::process( $fields, is_array( $input ) ? $input : array() )['values'] );
		$html = ob_get_clean();

		ESCF_Form::$id_salt        = '';
		ESCF_Field_Wysiwyg::$plain = false;

		return array( 'html' => $html );
	}

	/**
	 * Turns the form's posted fields back into clean values, plus any validation messages.
	 */
	public static function rest_values( WP_REST_Request $request ) {
		$def = self::block_from( $request );

		if ( is_wp_error( $def ) ) {
			return $def;
		}

		parse_str( (string) $request->get_param( 'form' ), $parsed );

		$result = ESCF_Form::process( self::fields_for( self::full_name( $def['slug'] ) ), isset( $parsed[ ESCF_Form::INPUT_KEY ] ) && is_array( $parsed[ ESCF_Form::INPUT_KEY ] ) ? $parsed[ ESCF_Form::INPUT_KEY ] : array() );

		return array(
			'values' => (object) $result['values'],
			'errors' => array_values( $result['errors'] ),
		);
	}

	public static function rest_preview( WP_REST_Request $request ) {
		$def = self::block_from( $request );

		if ( is_wp_error( $def ) ) {
			return $def;
		}

		$input = $request->get_param( 'values' );

		return array( 'html' => wp_kses( ESCF_Html::without_code( self::render( $def, array( 'data' => is_array( $input ) ? $input : array() ), true ) ), ESCF_Html::allowed( 'block' ) ) );
	}
}
