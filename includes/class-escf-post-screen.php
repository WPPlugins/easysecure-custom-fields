<?php
defined( 'ABSPATH' ) || exit;

/**
 * Meta boxes and saving for post edit screens.
 *
 * Fields that fail validation are not saved. The messages are kept in a
 * short-lived transient and shown on the next edit screen load.
 */
final class ESCF_Post_Screen {

	const NONCE_FIELD = 'escf_nonce';

	const AFTER_TITLE = 'escf_after_title';

	/**
	 * What each "hide on screen" item removes: post type features, meta boxes (by id), block editor
	 * panels, and CSS selectors for parts of the classic screen that are not meta boxes.
	 */
	const HIDE_MAP = array(
		'editor'          => array( 'supports' => array( 'editor' ), 'boxes' => array(), 'panels' => array(), 'css' => array( '#postdivrich' ), 'classic_only' => true ),
		'excerpt'         => array( 'supports' => array( 'excerpt' ), 'boxes' => array( 'postexcerpt' ), 'panels' => array( 'post-excerpt' ), 'css' => array() ),
		'discussion'      => array( 'supports' => array(), 'boxes' => array( 'commentstatusdiv' ), 'panels' => array( 'discussion-panel' ), 'css' => array() ),
		'comments'        => array( 'supports' => array( 'comments' ), 'boxes' => array( 'commentsdiv' ), 'panels' => array( 'discussion-panel' ), 'css' => array() ),
		'revisions'       => array( 'supports' => array( 'revisions' ), 'boxes' => array( 'revisionsdiv' ), 'panels' => array(), 'css' => array() ),
		'slug'            => array( 'supports' => array(), 'boxes' => array( 'slugdiv' ), 'panels' => array( 'post-link' ), 'css' => array( '#edit-slug-box' ) ),
		'author'          => array( 'supports' => array( 'author' ), 'boxes' => array( 'authordiv' ), 'panels' => array(), 'css' => array() ),
		'format'          => array( 'supports' => array( 'post-formats' ), 'boxes' => array( 'formatdiv' ), 'panels' => array(), 'css' => array() ),
		'page_attributes' => array( 'supports' => array( 'page-attributes' ), 'boxes' => array( 'pageparentdiv' ), 'panels' => array( 'page-attributes' ), 'css' => array() ),
		'featured_image'  => array( 'supports' => array( 'thumbnail' ), 'boxes' => array( 'postimagediv' ), 'panels' => array( 'featured-image' ), 'css' => array() ),
		'categories'      => array( 'supports' => array(), 'boxes' => array( 'categorydiv' ), 'panels' => array( 'taxonomy-panel-category' ), 'css' => array() ),
		'tags'            => array( 'supports' => array(), 'boxes' => array( 'tagsdiv-post_tag' ), 'panels' => array( 'taxonomy-panel-post_tag' ), 'css' => array() ),
		'send_trackbacks' => array( 'supports' => array( 'trackbacks' ), 'boxes' => array( 'trackbacksdiv' ), 'panels' => array(), 'css' => array() ),
		'custom_fields'   => array( 'supports' => array( 'custom-fields' ), 'boxes' => array( 'postcustom' ), 'panels' => array(), 'css' => array() ),
	);

	private static $nonce_printed = false;

	/** @var string[] Hide-on-screen items asked for by the groups on the current edit screen. */
	private static $hidden = array();

	/** @var string[] Block editor panels of taxonomies set to show no edit box, on the current screen. */
	private static $taxonomy_panels = array();

	/** @var bool Whether the current edit screen is the block editor. */
	private static $block = false;

	/** @var bool Whether a field group was added to the screen being shown. */
	private static $has_boxes = false;

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_boxes' ), 10, 2 );
		add_action( 'save_post', array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'edit_attachment', array( __CLASS__, 'save_attachment' ) ); // WordPress does not fire save_post when a media file is edited.
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'edit_form_after_title', array( __CLASS__, 'render_after_title' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_hide_css' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_hide_script' ), 100 ); // After the block editor's scripts are queued.
	}

	/**
	 * Whether a field group is shown on the edit screen that is loading. Asked when scripts are queued,
	 * so a post edit screen with no group of ours does not load our files.
	 *
	 * @return bool
	 */
	public static function has_boxes() {
		return self::$has_boxes;
	}

	public static function add_boxes( $post_type, $post ) {
		if ( ! $post instanceof WP_Post ) {
			return;
		}

		$context = ESCF_Location::for_post( $post );
		$screen  = get_current_screen();
		$page    = $screen ? $screen->id : $post_type;
		$block   = function_exists( 'use_block_editor_for_post' ) && use_block_editor_for_post( $post );

		self::$hidden    = array();
		self::$block     = $block;
		self::$has_boxes = false;

		// A taxonomy made with "no box" is also left out of the block editor's sidebar.
		self::$taxonomy_panels = array();

		foreach ( ESCF_Content_Types::get_taxonomies() as $taxonomy ) {
			if ( isset( $taxonomy['meta_box'] ) && 'none' === $taxonomy['meta_box'] && in_array( $post_type, $taxonomy['object_types'], true ) ) {
				self::$taxonomy_panels[] = 'taxonomy-panel-' . $taxonomy['slug'];
			}
		}

		foreach ( ESCF_Registry::get_groups() as $group ) {
			if ( ! ESCF_Location::matches( $group['location'], $context ) ) {
				continue;
			}

			$where    = $group['position'];
			$priority = $group['priority'];

			if ( 'after_title' === $where ) {
				// WordPress has no "after title" place in the block editor, so the box goes to the top of the main column.
				$where    = $block ? 'normal' : self::AFTER_TITLE;
				$priority = $block ? 'high' : $priority;
			}

			$box_id = 'escf-group-' . $group['key'];

			add_meta_box( $box_id, $group['title'], array( __CLASS__, 'render_box' ), $post_type, $where, $priority, array( 'group' => $group ) );
			self::$has_boxes = true;

			if ( 'seamless' === $group['style'] ) {
				add_filter(
					'postbox_classes_' . $page . '_' . $box_id,
					function ( $classes ) {
						$classes[] = 'escf-seamless';

						return $classes;
					}
				);
			}

			self::$hidden = array_merge( self::$hidden, $group['hide_on_screen'] );
		}

		self::$hidden = array_values( array_unique( self::$hidden ) );

		self::hide_features( $post_type, $block );
	}

	/**
	 * Draws the groups placed "High (after title)" on the classic editor, under the title field.
	 */
	public static function render_after_title( $post ) {
		$screen = get_current_screen();

		if ( ! $screen || ! $post instanceof WP_Post ) {
			return;
		}

		echo '<div class="escf-after-title">';
		do_meta_boxes( $screen, self::AFTER_TITLE, $post );
		echo '</div>';
	}

	/**
	 * Takes the hidden items out of the edit screen: post type features and meta boxes here,
	 * the rest by CSS (classic editor) or editor panel removal (block editor) later on.
	 */
	private static function hide_features( $post_type, $block ) {
		foreach ( self::$hidden as $item ) {
			$map = self::HIDE_MAP[ $item ];

			if ( ! empty( $map['classic_only'] ) && $block ) {
				continue; // The block editor has no separate content field to take away.
			}

			foreach ( $map['supports'] as $feature ) {
				remove_post_type_support( $post_type, $feature );
			}

			foreach ( $map['boxes'] as $box ) {
				foreach ( array( 'normal', 'side', 'advanced' ) as $context ) {
					remove_meta_box( $box, $post_type, $context );
				}
			}
		}
	}

	/**
	 * Hides what a group asked to hide on the classic edit screen, as inline CSS on a registered style.
	 */
	public static function enqueue_hide_css() {
		$selectors = array();

		foreach ( self::$hidden as $item ) {
			if ( self::$block && ! empty( self::HIDE_MAP[ $item ]['classic_only'] ) ) {
				continue;
			}

			$selectors = array_merge( $selectors, self::HIDE_MAP[ $item ]['css'] );
		}

		if ( $selectors ) {
			wp_register_style( 'escf-hide-on-screen', false, array(), ESCF_VERSION );
			wp_enqueue_style( 'escf-hide-on-screen' );
			wp_add_inline_style( 'escf-hide-on-screen', implode( ',', $selectors ) . '{display:none !important}' );
		}
	}

	/**
	 * Removes the block editor's panels a group asked to hide, as inline script after the editor's own.
	 */
	public static function enqueue_hide_script() {
		$panels = array();

		foreach ( self::$hidden as $item ) {
			$panels = array_merge( $panels, self::HIDE_MAP[ $item ]['panels'] );
		}

		$panels = array_merge( $panels, self::$taxonomy_panels );

		if ( ! $panels || ! wp_script_is( 'wp-edit-post', 'enqueued' ) ) {
			return;
		}

		// The editor store starts after this script runs, so wait for a post to be loaded, then remove the panels once.
		$script = '( function () { var panels = ' . wp_json_encode( array_values( array_unique( $panels ) ) ) . ', done = false;' .
			'var stop = wp.data.subscribe( function () { if ( done ) { return; } var ed = wp.data.select( "core/editor" ), tools = wp.data.dispatch( "core/editor" ); if ( ! ed || ! ed.getCurrentPostId || ! ed.getCurrentPostId() || ! tools || ! tools.removeEditorPanel ) { return; } done = true; panels.forEach( function ( id ) { tools.removeEditorPanel( id ); } ); setTimeout( function () { stop(); }, 0 ); } ); }() );';

		wp_add_inline_script( 'wp-edit-post', $script );
	}

	public static function render_box( $post, $box ) {
		if ( ! self::$nonce_printed ) {
			wp_nonce_field( self::nonce_action( $post->ID ), self::NONCE_FIELD );
			self::$nonce_printed = true;
		}

		$held   = self::held( $post->ID );
		$values = array();

		foreach ( $box['args']['group']['fields'] as $field ) {
			$name = $field['name'];

			if ( array_key_exists( $name, $held['values'] ) ) {
				$values[ $name ] = $held['values'][ $name ];
			} else {
				$type   = ESCF_Registry::get_type( $field['type'] );
				$loaded = $type ? $type->load_value( 'post', $post->ID, $field ) : null;

				if ( null !== $loaded ) {
					$values[ $name ] = $loaded;
				} elseif ( metadata_exists( 'post', $post->ID, $name ) ) {
					$values[ $name ] = get_post_meta( $post->ID, $name, true );
				}
			}
		}

		ESCF_Form::render_fields( $box['args']['group']['fields'], $values, $held['errors'], ESCF_Form::INPUT_KEY, $box['args']['group'] );
	}

	public static function save_attachment( $post_id ) {
		$post = get_post( $post_id );

		if ( $post ) {
			self::save( $post_id, $post );
		}
	}

	public static function save( $post_id, $post ) {
		$nonce = isset( $_POST[ self::NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, self::nonce_action( $post_id ) ) ) {
			return;
		}

		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		delete_transient( self::held_key( $post_id ) );

		// Sanitised per field type inside ESCF_Form::process().
		$raw     = isset( $_POST[ ESCF_Form::INPUT_KEY ] ) ? wp_unslash( $_POST[ ESCF_Form::INPUT_KEY ] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$context = ESCF_Location::for_post( $post );
		$errors  = array();
		$rejected = array();

		foreach ( ESCF_Registry::get_groups() as $group ) {
			if ( ! ESCF_Location::matches( $group['location'], $context ) ) {
				continue;
			}

			$result = ESCF_Form::process( $group['fields'], $raw );
			$errors = array_merge( $errors, $result['errors'] );

			foreach ( $result['values'] as $name => $value ) {
				if ( isset( $result['errors'][ $name ] ) ) {
					$rejected[ $name ] = $value;
				} else {
					// update_post_meta() strips slashes, so add them back first.
					$value = ESCF_Hooks::before_store( $value, $name, array( 'kind' => 'post', 'id' => (int) $post_id ) );
					update_post_meta( $post_id, $name, wp_slash( $value ) );

					foreach ( $group['fields'] as $field ) {
						if ( $field['name'] === $name && ESCF_Registry::get_type( $field['type'] ) ) {
							ESCF_Registry::get_type( $field['type'] )->after_save( 'post', $post_id, $value, $field );
						}
					}
				}
			}
		}

		do_action( 'escf/save_post', (int) $post_id );

		if ( $errors ) {
			set_transient(
				self::held_key( $post_id ),
				array(
					'errors' => $errors,
					'values' => $rejected,
				),
				MINUTE_IN_SECONDS * 5
			);
		}
	}

	/**
	 * Validation messages and rejected input from the last save of this post.
	 *
	 * They are never consumed by viewing: the block editor saves meta boxes in
	 * background requests that render the edit screen and throw it away, so a
	 * "show once" rule would lose them. They expire after a few minutes and are
	 * cleared by the next save of the post.
	 *
	 * @return array{errors: array, values: array}
	 */
	private static function held( $post_id ) {
		$held = get_transient( self::held_key( $post_id ) );

		return $held ? $held : array(
			'errors' => array(),
			'values' => array(),
		);
	}

	public static function notices() {
		$screen = get_current_screen();
		$post   = get_post();

		if ( ! $screen || 'post' !== $screen->base || ! $post ) {
			return;
		}

		$errors = self::held( $post->ID )['errors'];

		if ( ! $errors ) {
			return;
		}

		echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Some fields were not saved:', 'easysecure-custom-fields' ) . '</strong></p><ul>';

		foreach ( $errors as $message ) {
			echo '<li>' . esc_html( $message ) . '</li>';
		}

		echo '</ul></div>';
	}

	private static function nonce_action( $post_id ) {
		return 'escf_save_post_' . (int) $post_id;
	}

	private static function held_key( $post_id ) {
		return 'escf_held_' . get_current_user_id() . '_' . (int) $post_id;
	}
}
