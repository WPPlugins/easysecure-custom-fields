<?php
/**
 * Plugin Name:       EasySecure Custom Fields
 * Description:       Custom fields for posts and options pages: field groups, location rules, validation, conditional logic and JSON import/export.
 * Version:           0.18.3
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Text Domain:       easysecure-custom-fields
 * License:           GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

define( 'ESCF_VERSION', '0.18.3' );
define( 'ESCF_PATH', plugin_dir_path( __FILE__ ) );
define( 'ESCF_URL', plugin_dir_url( __FILE__ ) );

require_once ESCF_PATH . 'includes/class-escf-html.php';
require_once ESCF_PATH . 'includes/fields/class-escf-field.php';
require_once ESCF_PATH . 'includes/fields/class-escf-field-text.php';
require_once ESCF_PATH . 'includes/fields/class-escf-field-choice.php';
require_once ESCF_PATH . 'includes/fields/class-escf-field-media.php';
require_once ESCF_PATH . 'includes/fields/class-escf-field-wysiwyg.php';
require_once ESCF_PATH . 'includes/fields/class-escf-field-container.php';
require_once ESCF_PATH . 'includes/fields/class-escf-field-more.php';
require_once ESCF_PATH . 'includes/fields/class-escf-field-relational.php';
require_once ESCF_PATH . 'includes/class-escf-registry.php';
require_once ESCF_PATH . 'includes/class-escf-local-json.php';
require_once ESCF_PATH . 'includes/class-escf-php-export.php';
require_once ESCF_PATH . 'includes/class-escf-location.php';
require_once ESCF_PATH . 'includes/class-escf-conditional.php';
require_once ESCF_PATH . 'includes/class-escf-form.php';
require_once ESCF_PATH . 'includes/class-escf-post-screen.php';
require_once ESCF_PATH . 'includes/class-escf-meta-screens.php';
require_once ESCF_PATH . 'includes/class-escf-screens-extra.php';
require_once ESCF_PATH . 'includes/class-escf-options.php';
require_once ESCF_PATH . 'includes/class-escf-rest.php';
require_once ESCF_PATH . 'includes/class-escf-picker.php';
require_once ESCF_PATH . 'includes/class-escf-blocks.php';
require_once ESCF_PATH . 'includes/class-escf-content-types.php';
require_once ESCF_PATH . 'includes/class-escf-builder.php';
require_once ESCF_PATH . 'includes/class-escf-admin.php';
require_once ESCF_PATH . 'includes/class-escf-admin-types.php';
require_once ESCF_PATH . 'includes/class-escf-options-admin.php';
require_once ESCF_PATH . 'includes/class-escf-admin-blocks.php';
require_once ESCF_PATH . 'includes/class-escf-hooks.php';
require_once ESCF_PATH . 'includes/class-escf-api.php';
require_once ESCF_PATH . 'includes/class-escf-revisions.php';
require_once ESCF_PATH . 'includes/class-escf-bindings.php';
require_once ESCF_PATH . 'includes/class-escf-loop.php';
require_once ESCF_PATH . 'includes/functions.php';

/**
 * Registers the built-in field types and wires up the admin screens.
 */
function escf_boot() {
	$types = array(
		'ESCF_Field_Text',
		'ESCF_Field_Textarea',
		'ESCF_Field_Number',
		'ESCF_Field_Range',
		'ESCF_Field_Email',
		'ESCF_Field_Url',
		'ESCF_Field_Date',
		'ESCF_Field_Color',
		'ESCF_Field_Select',
		'ESCF_Field_Checkbox',
		'ESCF_Field_Radio',
		'ESCF_Field_True_False',
		'ESCF_Field_Image',
		'ESCF_Field_File',
		'ESCF_Field_Wysiwyg',
		'ESCF_Field_Gallery',
		'ESCF_Field_Repeater',
		'ESCF_Field_Flexible',
		'ESCF_Field_Clone',
		'ESCF_Field_Password',
		'ESCF_Field_Oembed',
		'ESCF_Field_Button_Group',
		'ESCF_Field_Link',
		'ESCF_Field_Date_Time',
		'ESCF_Field_Time',
		'ESCF_Field_Google_Map',
		'ESCF_Field_Message',
		'ESCF_Field_Tab',
		'ESCF_Field_Accordion',
		'ESCF_Field_Group',
		'ESCF_Field_Post_Object',
		'ESCF_Field_Page_Link',
		'ESCF_Field_Relationship',
		'ESCF_Field_Taxonomy',
		'ESCF_Field_User',
	);

	foreach ( $types as $class ) {
		ESCF_Registry::register_type( new $class() );
	}

	/**
	 * Register custom field types here: ESCF_Registry::register_type( new My_Field() ).
	 */
	do_action( 'escf/register_types' );

	add_action( 'init', array( 'ESCF_Registry', 'load_external' ), 99 );
	add_action( 'admin_enqueue_scripts', 'escf_enqueue_admin_assets' );

	ESCF_Content_Types::init();
	ESCF_Post_Screen::init();
	ESCF_Meta_Screens::init();
	ESCF_Screens_Extra::init();
	ESCF_Revisions::init();
	ESCF_Bindings::init();
	ESCF_Options::init();
	ESCF_Rest::init();
	ESCF_Picker::init();
	ESCF_Select_Search::init();
	ESCF_Blocks::init();
	ESCF_Admin::init();
	ESCF_Admin_Types::init();
	ESCF_Options_Admin::init();
	ESCF_Admin_Blocks::init();
	ESCF_Builder::init();

	/**
	 * Register field groups and options pages here, from code or from your theme.
	 */
	do_action( 'escf/init' );
}
add_action( 'plugins_loaded', 'escf_boot' );

/**
 * Loads admin CSS/JS on post edit screens and on options pages.
 *
 * @param string $hook Current admin page hook suffix.
 */
function escf_enqueue_admin_assets( $hook ) {
	$page   = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

	if ( in_array( $page, array( ESCF_Admin::PAGE_GROUPS, ESCF_Admin::PAGE_TYPES, ESCF_Admin::PAGE_TAXES, ESCF_Admin::PAGE_BLOCKS, ESCF_Admin::PAGE_TOOLS, ESCF_Admin::PAGE_OPTIONS ), true ) ) {
		// builder.css supplies the colours and type badges the screens share.
		wp_enqueue_style( 'escf-builder', ESCF_URL . 'assets/css/builder.css', array(), ESCF_VERSION );
		wp_enqueue_style( 'escf-screens', ESCF_URL . 'assets/css/screens.css', array( 'escf-builder', 'dashicons' ), ESCF_VERSION );
		wp_enqueue_script( 'escf-screens', ESCF_URL . 'assets/js/screens.js', array(), ESCF_VERSION, true );
	}

	if ( in_array( $action, array( 'add', 'edit' ), true ) ) {
		if ( ESCF_Admin::PAGE_GROUPS === $page ) {
			ESCF_Builder::enqueue();
		} elseif ( in_array( $page, array( ESCF_Admin::PAGE_TYPES, ESCF_Admin::PAGE_TAXES, ESCF_Admin::PAGE_BLOCKS, ESCF_Admin::PAGE_OPTIONS ), true ) ) {
			wp_enqueue_script( 'escf-types', ESCF_URL . 'assets/js/types.js', array( 'jquery' ), ESCF_VERSION, true );
		}
	}

	// A post edit screen needs the files only when a group is shown on it; the others are the screens fields can be placed on.
	$load = ( in_array( $hook, array( 'post.php', 'post-new.php' ), true ) && ESCF_Post_Screen::has_boxes() )
		|| in_array( $hook, array( 'profile.php', 'user-edit.php', 'user-new.php', 'edit-tags.php', 'term.php' ), true )
		|| in_array( $hook, ESCF_Options::hook_suffixes(), true );

	if ( $load ) {
		escf_enqueue_field_assets();
	}
}

/**
 * Loads the scripts and styles that field inputs need. Safe to call more than once.
 */
function escf_enqueue_field_assets() {
	static $done = false;

	if ( $done ) {
		return;
	}

	$done = true;

	wp_enqueue_media();
	wp_enqueue_style( 'wp-color-picker' );
	wp_enqueue_style( 'escf-admin', ESCF_URL . 'assets/css/admin.css', array(), ESCF_VERSION );
	wp_enqueue_script( 'escf-admin', ESCF_URL . 'assets/js/admin.js', array( 'jquery', 'jquery-ui-sortable', 'jquery-ui-datepicker', 'wp-color-picker' ), ESCF_VERSION, true );
	wp_localize_script(
		'escf-admin',
		'escfAdmin',
		array(
			'selectImage'  => __( 'Select image', 'easysecure-custom-fields' ),
			'selectFile'   => __( 'Select file', 'easysecure-custom-fields' ),
			'selectImages' => __( 'Select images', 'easysecure-custom-fields' ),
			'validationNotice' => __( 'Some fields need attention before this can be saved:', 'easysecure-custom-fields' ),
			'validationEditor' => __( 'Some fields need attention before this can be updated.', 'easysecure-custom-fields' ),
			'showMe'       => __( 'Show me', 'easysecure-custom-fields' ),
			/* translators: 1: current page number, 2: total number of pages */
			'pageOf'       => __( 'Page %1$d of %2$d', 'easysecure-custom-fields' ),
			/* translators: 1: file name, 2: list of allowed file types */
			'limitType'    => __( '%1$s is not an allowed file type (allowed: %2$s).', 'easysecure-custom-fields' ),
			/* translators: 1: file name, 2: minimum size in megabytes */
			'limitSmall'   => __( '%1$s is too small (at least %2$s MB).', 'easysecure-custom-fields' ),
			/* translators: 1: file name, 2: maximum size in megabytes */
			'limitLarge'   => __( '%1$s is too large (at most %2$s MB).', 'easysecure-custom-fields' ),
			/* translators: 1: file name, 2: minimum width in pixels */
			'limitNarrow'  => __( '%1$s is too narrow (at least %2$d px wide).', 'easysecure-custom-fields' ),
			/* translators: 1: file name, 2: maximum width in pixels */
			'limitWide'    => __( '%1$s is too wide (at most %2$d px wide).', 'easysecure-custom-fields' ),
			/* translators: 1: file name, 2: minimum height in pixels */
			'limitShort'   => __( '%1$s is too short (at least %2$d px tall).', 'easysecure-custom-fields' ),
			/* translators: 1: file name, 2: maximum height in pixels */
			'limitTall'    => __( '%1$s is too tall (at most %2$d px tall).', 'easysecure-custom-fields' ),
			'use'          => __( 'Use this', 'easysecure-custom-fields' ),
			'addImages'    => __( 'Add to gallery', 'easysecure-custom-fields' ),
			'collapse'     => __( 'Collapse', 'easysecure-custom-fields' ),
			'expand'       => __( 'Expand', 'easysecure-custom-fields' ),
			'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
			'pickerNonce'  => wp_create_nonce( ESCF_Picker::NONCE ),
			'noResults'    => __( 'Nothing found', 'easysecure-custom-fields' ),
			/* translators: %s: the term name typed */
			'addTerm'      => __( 'Add "%s"', 'easysecure-custom-fields' ),
			'searching'    => __( 'Searching…', 'easysecure-custom-fields' ),
			'loadMore'     => __( 'Load more', 'easysecure-custom-fields' ),
			'maxReached'   => __( 'You have picked the maximum number of items.', 'easysecure-custom-fields' ),
			'searchFailed' => __( 'The search failed. Reload the page and try again.', 'easysecure-custom-fields' ),
		)
	);
}
