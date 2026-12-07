<?php
defined( 'ABSPATH' ) || exit;

/**
 * The "EasySecure Fields" admin menu: field group list, JSON export / import, and
 * the shared helpers the other admin screens use.
 */
final class ESCF_Admin {

	const CAPABILITY  = 'manage_options';
	const MAX_IMPORT  = 1048576; // 1 MB.
	const PAGE_GROUPS = 'escf-field-groups';
	const PAGE_TYPES  = 'escf-post-types';
	const PAGE_TAXES  = 'escf-taxonomies';
	const PAGE_BLOCKS = 'escf-blocks';
	const PAGE_OPTIONS = 'escf-options-pages';
	const PAGE_TOOLS  = 'escf-tools';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menus' ) );
		add_action( 'admin_post_escf_export', array( __CLASS__, 'handle_export' ) );
		add_action( 'admin_post_escf_import', array( __CLASS__, 'handle_import' ) );
		add_action( 'admin_post_escf_delete_group', array( __CLASS__, 'handle_delete' ) );
		add_action( 'admin_post_escf_toggle_group', array( __CLASS__, 'handle_toggle' ) );
		add_action( 'admin_post_escf_bulk_groups', array( __CLASS__, 'handle_bulk' ) );
		add_action( 'admin_post_escf_sync_json', array( __CLASS__, 'handle_sync' ) );
		add_action( 'admin_post_escf_local_json', array( __CLASS__, 'handle_local_json' ) );
	}

	public static function register_menus() {
		$cap = self::CAPABILITY;

		add_menu_page( __( 'EasySecure Fields', 'easysecure-custom-fields' ), __( 'EasySecure Fields', 'easysecure-custom-fields' ), $cap, self::PAGE_GROUPS, array( __CLASS__, 'render_groups' ), 'dashicons-forms', 80 );
		add_submenu_page( self::PAGE_GROUPS, __( 'Field Groups', 'easysecure-custom-fields' ), __( 'Field Groups', 'easysecure-custom-fields' ), $cap, self::PAGE_GROUPS, array( __CLASS__, 'render_groups' ) );
		add_submenu_page( self::PAGE_GROUPS, __( 'Post Types', 'easysecure-custom-fields' ), __( 'Post Types', 'easysecure-custom-fields' ), $cap, self::PAGE_TYPES, array( 'ESCF_Admin_Types', 'render_post_types' ) );
		add_submenu_page( self::PAGE_GROUPS, __( 'Taxonomies', 'easysecure-custom-fields' ), __( 'Taxonomies', 'easysecure-custom-fields' ), $cap, self::PAGE_TAXES, array( 'ESCF_Admin_Types', 'render_taxonomies' ) );
		add_submenu_page( self::PAGE_GROUPS, __( 'Options Pages', 'easysecure-custom-fields' ), __( 'Options Pages', 'easysecure-custom-fields' ), $cap, self::PAGE_OPTIONS, array( 'ESCF_Options_Admin', 'render' ) );
		add_submenu_page( self::PAGE_GROUPS, __( 'Blocks', 'easysecure-custom-fields' ), __( 'Blocks', 'easysecure-custom-fields' ), $cap, self::PAGE_BLOCKS, array( 'ESCF_Admin_Blocks', 'render' ) );
		add_submenu_page( self::PAGE_GROUPS, __( 'Tools', 'easysecure-custom-fields' ), __( 'Tools', 'easysecure-custom-fields' ), $cap, self::PAGE_TOOLS, array( __CLASS__, 'render_tools' ) );
	}

	/* Field group list ------------------------------------------------- */

	public static function render_groups() {
		self::require_cap();

		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

		if ( in_array( $action, array( 'add', 'edit' ), true ) ) {
			ESCF_Builder::render( 'edit' === $action && isset( $_GET['key'] ) ? sanitize_key( wp_unslash( $_GET['key'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}

		$groups = ESCF_Registry::get_groups( true );
		$add    = admin_url( 'admin.php?page=' . self::PAGE_GROUPS . '&action=add' );

		$source_labels = array(
			'code' => __( 'Code', 'easysecure-custom-fields' ),
			'json' => __( 'JSON file', 'easysecure-custom-fields' ),
			'db'   => __( 'Editor', 'easysecure-custom-fields' ),
		);

		$field_total = 0;
		$sources     = array();

		foreach ( $groups as $group ) {
			$field_total += count( $group['fields'] );
			$sources[ $group['source'] ] = true;
		}

		echo '<div class="wrap escfb-wrap escfs-wrap">';
		echo '<header class="escfs-header"><div><h1>' . esc_html__( 'Field Groups', 'easysecure-custom-fields' ) . '</h1>';

		if ( $groups ) {
			/* translators: 1: number of field groups, 2: number of fields */
			echo '<p class="escfs-sub">' . esc_html( sprintf( _n( '%1$d group, %2$d fields in total', '%1$d groups, %2$d fields in total', count( $groups ), 'easysecure-custom-fields' ), count( $groups ), $field_total ) ) . '</p>';
		}

		echo '</div><a href="' . esc_url( $add ) . '" class="button button-primary button-hero escfs-add"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span> ' . esc_html__( 'Add field group', 'easysecure-custom-fields' ) . '</a></header>';
		self::notices();

		if ( ! $groups ) {
			echo '<div class="escfs-empty"><span class="escfs-empty-icon"><span class="dashicons dashicons-forms" aria-hidden="true"></span></span>';
			echo '<h2>' . esc_html__( 'Create your first field group', 'easysecure-custom-fields' ) . '</h2>';
			echo '<p>' . esc_html__( 'A field group is a set of custom fields that appears on the posts, pages, users or options pages you choose. Add one here, register one in code, or import a JSON file under Tools.', 'easysecure-custom-fields' ) . '</p>';
			echo '<a href="' . esc_url( $add ) . '" class="button button-primary button-hero">' . esc_html__( 'Add field group', 'easysecure-custom-fields' ) . '</a></div></div>';
			return;
		}

		$pending = ESCF_Local_Json::pending();

		if ( $pending ) {
			echo '<div class="notice notice-warning inline escfs-sync-banner"><p>';
			/* translators: %d: number of field groups */
			echo esc_html( sprintf( _n( '%d field group has changes in the JSON files that are not in the editor yet.', '%d field groups have changes in the JSON files that are not in the editor yet.', count( $pending ), 'easysecure-custom-fields' ), count( $pending ) ) );
			echo ' <a class="button button-small" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=escf_sync_json&key=all' ), 'escf_sync_json_all' ) ) . '">' . esc_html__( 'Sync them all', 'easysecure-custom-fields' ) . '</a></p></div>';
		}

		echo '<form method="post" id="escfs-bulk" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="escf_bulk_groups" />';
		wp_nonce_field( 'escf_bulk_groups' );

		echo '<div class="escfs-toolbar"><div class="escfs-search"><span class="dashicons dashicons-search" aria-hidden="true"></span>';
		echo '<input type="search" id="escfs-search" placeholder="' . esc_attr__( 'Search by title, key or field…', 'easysecure-custom-fields' ) . '" aria-label="' . esc_attr__( 'Search field groups', 'easysecure-custom-fields' ) . '" autocomplete="off" /></div>';

		$inactive = count( array_filter( $groups, function ( $g ) { return ! $g['active']; } ) );

		if ( $inactive ) {
			echo '<div class="escfs-filters" role="group" aria-label="' . esc_attr__( 'Filter by status', 'easysecure-custom-fields' ) . '"><button type="button" class="escfs-filter escfs-status is-active" data-active="">' . esc_html__( 'Any status', 'easysecure-custom-fields' ) . '</button><button type="button" class="escfs-filter escfs-status" data-active="1">' . esc_html__( 'Active', 'easysecure-custom-fields' ) . '</button><button type="button" class="escfs-filter escfs-status" data-active="0">' . esc_html__( 'Inactive', 'easysecure-custom-fields' ) . '</button></div>';
		}

		if ( count( $sources ) > 1 ) {
			echo '<div class="escfs-filters" role="group" aria-label="' . esc_attr__( 'Filter by source', 'easysecure-custom-fields' ) . '"><button type="button" class="escfs-filter escfs-src is-active" data-source="">' . esc_html__( 'All', 'easysecure-custom-fields' ) . '</button>';

			foreach ( array_keys( $sources ) as $source ) {
				echo '<button type="button" class="escfs-filter escfs-src" data-source="' . esc_attr( $source ) . '">' . esc_html( isset( $source_labels[ $source ] ) ? $source_labels[ $source ] : $source ) . '</button>';
			}

			echo '</div>';
		}

		echo '</div>';

		echo '<div class="escfs-bulk"><label class="escfs-select-all"><input type="checkbox" id="escfs-select-all" /> ' . esc_html__( 'Select all', 'easysecure-custom-fields' ) . '</label>';
		echo '<select name="bulk" id="escfs-bulk-action" aria-label="' . esc_attr__( 'Bulk actions', 'easysecure-custom-fields' ) . '"><option value="">' . esc_html__( 'Bulk actions', 'easysecure-custom-fields' ) . '</option>';

		foreach ( self::bulk_actions() as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '">' . esc_html( $label ) . '</option>';
		}

		echo '</select> <button type="submit" class="button" id="escfs-bulk-apply">' . esc_html__( 'Apply', 'easysecure-custom-fields' ) . '</button> <span class="escfs-bulk-count" id="escfs-bulk-count" aria-live="polite"></span></div>';

		echo '<div class="escfs-list" id="escfs-list">';

		foreach ( $groups as $group ) {
			self::render_group_item( $group, $source_labels, $pending );
		}

		echo '</div><p class="escfs-none" id="escfs-none" hidden>' . esc_html__( 'No field groups match your search.', 'easysecure-custom-fields' ) . '</p></form></div>';
	}

	/**
	 * One field group as a card: title, field chips, where it appears, and its actions.
	 *
	 * @param array    $group         Normalised group.
	 * @param string[] $source_labels Source slug => label.
	 */
	private static function bulk_actions() {
		return array(
			'activate'    => __( 'Switch on', 'easysecure-custom-fields' ),
			'deactivate'  => __( 'Switch off', 'easysecure-custom-fields' ),
			'duplicate'   => __( 'Duplicate', 'easysecure-custom-fields' ),
			'sync'        => __( 'Sync from JSON files', 'easysecure-custom-fields' ),
			'export_json' => __( 'Download as JSON', 'easysecure-custom-fields' ),
			'export_php'  => __( 'Show as PHP code', 'easysecure-custom-fields' ),
			'delete'      => __( 'Delete', 'easysecure-custom-fields' ),
		);
	}

	private static function render_group_item( array $group, array $source_labels, array $pending = array() ) {
		$key      = $group['key'];
		$editable = 'db' === $group['source'];
		$edit     = admin_url( 'admin.php?page=' . self::PAGE_GROUPS . '&action=edit&key=' . rawurlencode( $key ) );
		$names    = wp_list_pluck( $group['fields'], 'name' );
		$haystack = strtolower( $group['title'] . ' ' . $key . ' ' . implode( ' ', $names ) . ' ' . implode( ' ', wp_list_pluck( $group['fields'], 'label' ) ) );
		$shown    = array_slice( $group['fields'], 0, 8 );
		$more     = count( $group['fields'] ) - count( $shown );
		$where    = ESCF_Builder::describe_location( $group['location'] );

		printf( '<article class="escfs-item%3$s" data-source="%1$s" data-search="%2$s" data-active="%4$d">', esc_attr( $group['source'] ), esc_attr( $haystack ), $group['active'] ? '' : ' is-inactive', $group['active'] ? 1 : 0 );
		echo '<label class="escfs-select"><input type="checkbox" name="keys[]" value="' . esc_attr( $key ) . '" aria-label="' . esc_attr( sprintf( /* translators: %s: field group title */ __( 'Select %s', 'easysecure-custom-fields' ), $group['title'] ) ) . '" /></label>';

		// Title, key and field chips.
		echo '<div class="escfs-main"><h2 class="escfs-title">';
		echo $editable ? '<a href="' . esc_url( $edit ) . '">' . esc_html( $group['title'] ) . '</a>' : esc_html( $group['title'] );
		echo '</h2><div class="escfs-meta"><code>' . esc_html( $key ) . '</code>';
		/* translators: %d: number of fields */
		echo '<span>' . esc_html( sprintf( _n( '%d field', '%d fields', count( $group['fields'] ), 'easysecure-custom-fields' ), count( $group['fields'] ) ) ) . '</span>';

		if ( ! $group['active'] ) {
			echo '<span class="escfs-tag escfs-tag-off" title="' . esc_attr__( 'Switched off: it does not appear on any screen', 'easysecure-custom-fields' ) . '">' . esc_html__( 'Inactive', 'easysecure-custom-fields' ) . '</span>';
		}

		if ( 0 !== $group['menu_order'] ) {
			/* translators: %d: order number */
			echo '<span class="escfs-tag" title="' . esc_attr__( 'Order number', 'easysecure-custom-fields' ) . '">' . esc_html( sprintf( __( 'Order %d', 'easysecure-custom-fields' ), $group['menu_order'] ) ) . '</span>';
		}

		if ( ! empty( $group['show_in_rest'] ) ) {
			echo '<span class="escfs-tag" title="' . esc_attr__( 'Shown in the REST API', 'easysecure-custom-fields' ) . '">REST</span>';
		}

		if ( isset( $pending[ $key ] ) ) {
			echo '<span class="escfs-tag escfs-tag-sync" title="' . esc_attr( 'new' === $pending[ $key ] ? __( 'In a JSON file, not in the editor yet', 'easysecure-custom-fields' ) : __( 'The JSON file is newer than the editor copy', 'easysecure-custom-fields' ) ) . '">' . esc_html( 'new' === $pending[ $key ] ? __( 'Not imported', 'easysecure-custom-fields' ) : __( 'Sync available', 'easysecure-custom-fields' ) ) . '</span>';
		}

		echo '</div>';

		if ( '' !== $group['description'] ) {
			echo '<p class="escfs-desc">' . esc_html( $group['description'] ) . '</p>';
		}

		echo '<div class="escfs-chips">';

		foreach ( $shown as $field ) {
			$type = ESCF_Registry::get_type( $field['type'] );

			printf(
				'<span class="escfs-chip" title="%1$s"><span class="escfb-badge escfb-cat-%2$s"><span class="dashicons %3$s" aria-hidden="true"></span></span>%4$s</span>',
				esc_attr( $type ? $type->label : $field['type'] ),
				esc_attr( $type ? $type->category : 'basic' ),
				esc_attr( $type ? $type->icon : 'dashicons-admin-generic' ),
				esc_html( '' !== $field['label'] ? $field['label'] : $field['name'] )
			);
		}

		if ( $more > 0 ) {
			/* translators: %d: number of fields not shown */
			echo '<span class="escfs-chip escfs-chip-more">' . esc_html( sprintf( __( '+%d more', 'easysecure-custom-fields' ), $more ) ) . '</span>';
		}

		echo '</div></div>';

		// Location rules in plain words.
		echo '<div class="escfs-where"><span class="escfs-label">' . esc_html__( 'Appears on', 'easysecure-custom-fields' ) . '</span>';

		if ( ! $where ) {
			echo '<span class="escfs-pill escfs-pill-warn">' . esc_html__( 'Not assigned', 'easysecure-custom-fields' ) . '</span>';
		}

		foreach ( $where as $index => $rules ) {
			if ( $index > 0 ) {
				echo '<span class="escfs-or">' . esc_html__( 'or', 'easysecure-custom-fields' ) . '</span>';
			}

			echo '<span class="escfs-rules">';

			foreach ( $rules as $rule_index => $rule ) {
				echo $rule_index > 0 ? '<span class="escfs-and">' . esc_html__( 'and', 'easysecure-custom-fields' ) . '</span>' : '';
				echo '<span class="escfs-pill"><span class="escfs-pill-param">' . esc_html( $rule['param'] ) . '</span> ' . esc_html( $rule['op'] ) . ' <strong>' . esc_html( $rule['value'] ) . '</strong></span>';
			}

			echo '</span>';
		}

		echo '</div>';

		// Source and actions.
		echo '<div class="escfs-side"><span class="escfs-source escfs-source-' . esc_attr( $group['source'] ) . '">' . esc_html( isset( $source_labels[ $group['source'] ] ) ? $source_labels[ $group['source'] ] : $group['source'] ) . '</span><div class="escfs-actions">';

		if ( isset( $pending[ $key ] ) ) {
			echo '<a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=escf_sync_json&key=' . rawurlencode( $key ) ), 'escf_sync_json_' . $key ) ) . '" class="button button-primary">' . esc_html( 'new' === $pending[ $key ] ? __( 'Import', 'easysecure-custom-fields' ) : __( 'Sync', 'easysecure-custom-fields' ) ) . '</a>';
		}

		if ( $editable ) {
			echo '<a href="' . esc_url( $edit ) . '" class="button">' . esc_html__( 'Edit', 'easysecure-custom-fields' ) . '</a>';
		} else {
			echo '<span class="escfs-readonly" title="' . esc_attr__( 'Defined in code or a JSON file, so it cannot be edited here. Duplicate it to get an editable copy.', 'easysecure-custom-fields' ) . '">' . esc_html__( 'Read-only', 'easysecure-custom-fields' ) . '</span>';
		}

		if ( $editable ) {
			$toggle = wp_nonce_url( admin_url( 'admin-post.php?action=escf_toggle_group&key=' . rawurlencode( $key ) ), 'escf_toggle_group_' . $key );
			$label  = $group['active'] ? __( 'Switch off', 'easysecure-custom-fields' ) : __( 'Switch on', 'easysecure-custom-fields' );
			echo '<a href="' . esc_url( $toggle ) . '" class="escfs-icon" title="' . esc_attr( $label ) . '" aria-label="' . esc_attr( $label ) . '"><span class="dashicons ' . ( $group['active'] ? 'dashicons-visibility' : 'dashicons-hidden' ) . '" aria-hidden="true"></span></a>';
		}

		$duplicate = wp_nonce_url( admin_url( 'admin-post.php?action=escf_duplicate_group&key=' . rawurlencode( $key ) ), 'escf_duplicate_group_' . $key );
		echo '<a href="' . esc_url( $duplicate ) . '" class="escfs-icon" title="' . esc_attr__( 'Duplicate', 'easysecure-custom-fields' ) . '" aria-label="' . esc_attr__( 'Duplicate', 'easysecure-custom-fields' ) . '"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span></a>';

		if ( $editable ) {
			$delete = wp_nonce_url( admin_url( 'admin-post.php?action=escf_delete_group&key=' . rawurlencode( $key ) ), 'escf_delete_group_' . $key );
			echo '<a href="' . esc_url( $delete ) . '" class="escfs-icon escfs-icon-delete" title="' . esc_attr__( 'Delete', 'easysecure-custom-fields' ) . '" aria-label="' . esc_attr__( 'Delete', 'easysecure-custom-fields' ) . '" onclick="return confirm(\'' . esc_js( __( 'Delete this field group? Saved values are kept.', 'easysecure-custom-fields' ) ) . '\');"><span class="dashicons dashicons-trash" aria-hidden="true"></span></a>';
		}

		echo '</div></div></article>';
	}

	/* Tools ------------------------------------------------------------ */

	public static function render_tools() {
		self::require_cap();

		$groups     = ESCF_Registry::get_groups( true );
		$post_types = ESCF_Content_Types::get_post_types();
		$taxonomies = ESCF_Content_Types::get_taxonomies();
		$blocks     = ESCF_Blocks::get_db();
		$pages      = ESCF_Options_Admin::get_stored();

		echo '<div class="wrap escfb-wrap escfs-wrap"><header class="escfs-header"><div><h1>' . esc_html__( 'Tools', 'easysecure-custom-fields' ) . '</h1><p class="escfs-sub">' . esc_html__( 'Export your definitions as JSON, or import a file from another site.', 'easysecure-custom-fields' ) . '</p></div></header>';
		self::notices();

		echo '<div class="escfs-cards"><div class="card"><h2>' . esc_html__( 'Export', 'easysecure-custom-fields' ) . '</h2>';

		if ( $groups || $post_types || $taxonomies || $blocks || $pages ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			echo '<input type="hidden" name="action" value="escf_export" />';
			wp_nonce_field( 'escf_export' );

			self::export_checklist( __( 'Field groups', 'easysecure-custom-fields' ), 'groups', wp_list_pluck( $groups, 'title', 'key' ) );
			self::export_checklist( __( 'Post types', 'easysecure-custom-fields' ), 'post_types', wp_list_pluck( $post_types, 'plural', 'slug' ) );
			self::export_checklist( __( 'Taxonomies', 'easysecure-custom-fields' ), 'taxonomies', wp_list_pluck( $taxonomies, 'plural', 'slug' ) );
			self::export_checklist( __( 'Blocks', 'easysecure-custom-fields' ), 'blocks', wp_list_pluck( $blocks, 'title', 'slug' ) );
			self::export_checklist( __( 'Options pages', 'easysecure-custom-fields' ), 'options_pages', wp_list_pluck( $pages, 'title', 'slug' ) );

			self::button( __( 'Download JSON', 'easysecure-custom-fields' ), 'format', 'json', 'primary' );
			echo ' ';
			self::button( __( 'Show as PHP code', 'easysecure-custom-fields' ), 'format', 'php', 'secondary', 'escf-export-php' );
			echo '<p class="description">' . esc_html__( 'PHP code covers field groups and options pages; post types, taxonomies and blocks export as JSON only.', 'easysecure-custom-fields' ) . '</p>';
			echo '</form>';
		} else {
			echo '<p>' . esc_html__( 'Nothing to export yet.', 'easysecure-custom-fields' ) . '</p>';
		}

		echo '</div><div class="card"><h2>' . esc_html__( 'Import', 'easysecure-custom-fields' ) . '</h2>';
		echo '<p>' . esc_html__( 'Upload a JSON file exported from this plugin. Imported items become editable in the admin. Field groups registered in code always take priority over an imported group with the same key.', 'easysecure-custom-fields' ) . '</p>';
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="escf_import" />';
		wp_nonce_field( 'escf_import' );
		echo '<p><input type="file" name="escf_import_file" accept=".json,application/json" required /></p>';
		submit_button( __( 'Import', 'easysecure-custom-fields' ), 'secondary', 'submit', false );
		echo '</form></div>';

		self::render_php_card();
		self::render_json_card();

		echo '</div></div>';
	}

	private static function export_checklist( $heading, $name, array $items ) {
		if ( ! $items ) {
			return;
		}

		echo '<h3>' . esc_html( $heading ) . '</h3>';

		foreach ( $items as $key => $label ) {
			echo '<p><label><input type="checkbox" name="' . esc_attr( $name ) . '[]" value="' . esc_attr( $key ) . '" checked /> ' . esc_html( $label ) . '</label></p>';
		}
	}

	/* Handlers --------------------------------------------------------- */

	/**
	 * The ticked items on the export form, by kind.
	 */
	private static function picked() {
		$picked = array();

		foreach ( array( 'groups', 'post_types', 'taxonomies', 'blocks', 'options_pages' ) as $name ) {
			$picked[ $name ] = isset( $_POST[ $name ] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST[ $name ] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput, WordPress.Security.NonceVerification
		}

		return $picked;
	}

	/**
	 * Field groups as exported: not expanded, no "source".
	 *
	 * @param string[] $keys Group keys.
	 * @return array[]
	 */
	public static function groups_for_export( array $keys ) {
		$out = array();

		foreach ( ESCF_Registry::get_raw_groups( true ) as $group ) {
			if ( in_array( $group['key'], $keys, true ) ) {
				unset( $group['source'] );
				$out[] = $group;
			}
		}

		return $out;
	}

	/**
	 * Keeps generated PHP for a short while so the Tools screen can show it.
	 *
	 * @param string[] $group_keys Field group keys.
	 * @param string[] $page_slugs Options page slugs (pages made in the admin).
	 * @return bool False when nothing was selected.
	 */
	private static function stash_php( array $group_keys, array $page_slugs ) {
		$groups = self::groups_for_export( $group_keys );
		$pages  = array_values( array_intersect_key( ESCF_Options_Admin::get_stored(), array_flip( $page_slugs ) ) );

		if ( ! $groups && ! $pages ) {
			return false;
		}

		set_transient( 'escf_php_export_' . get_current_user_id(), ESCF_Php_Export::file( $groups, $pages ), HOUR_IN_SECONDS );

		return true;
	}

	/**
	 * Sends an export as a JSON download.
	 *
	 * @param array $payload Export payload.
	 */
	private static function send_json( array $payload ) {
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="easysecure-custom-fields-export-' . gmdate( 'Y-m-d' ) . '.json"' );

		echo wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		exit;
	}

	public static function handle_export() {
		self::require_cap();
		check_admin_referer( 'escf_export' );

		$picked = self::picked();
		$php    = isset( $_POST['format'] ) && 'php' === $_POST['format']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput

		if ( $php ) {
			self::redirect( self::PAGE_TOOLS, array( 'escf-notice' => self::stash_php( $picked['groups'], $picked['options_pages'] ) ? 'php-ready' : 'nothing-selected' ) );
		}

		$payload = array(
			'escf_version'    => ESCF_VERSION,
			'groups'        => self::groups_for_export( $picked['groups'] ),
			'post_types'    => array_values( array_intersect_key( ESCF_Content_Types::get_post_types(), array_flip( $picked['post_types'] ) ) ),
			'taxonomies'    => array_values( array_intersect_key( ESCF_Content_Types::get_taxonomies(), array_flip( $picked['taxonomies'] ) ) ),
			'blocks'        => array_values( array_intersect_key( ESCF_Blocks::get_db(), array_flip( $picked['blocks'] ) ) ),
			'options_pages' => array_values( array_intersect_key( ESCF_Options_Admin::get_stored(), array_flip( $picked['options_pages'] ) ) ),
		);

		if ( ! $payload['groups'] && ! $payload['post_types'] && ! $payload['taxonomies'] && ! $payload['blocks'] && ! $payload['options_pages'] ) {
			self::redirect( self::PAGE_TOOLS, array( 'escf-notice' => 'nothing-selected' ) );
		}

		self::send_json( $payload );
	}
	public static function handle_import() {
		self::require_cap();
		check_admin_referer( 'escf_import' );

		$file = isset( $_FILES['escf_import_file'] ) ? $_FILES['escf_import_file'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput

		if ( ! $file || UPLOAD_ERR_OK !== $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
			self::redirect( self::PAGE_TOOLS, array( 'escf-notice' => 'upload-failed' ) );
		}

		if ( $file['size'] > self::MAX_IMPORT || 'json' !== strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) ) ) {
			self::redirect( self::PAGE_TOOLS, array( 'escf-notice' => 'bad-file' ) );
		}

		$data = json_decode( (string) file_get_contents( $file['tmp_name'] ), true );

		if ( ! is_array( $data ) ) {
			self::redirect( self::PAGE_TOOLS, array( 'escf-notice' => 'bad-file' ) );
		}

		$imported = 0;
		$skipped  = 0;

		foreach ( ESCF_Registry::extract_groups( $data ) as $group ) {
			$group = ESCF_Registry::normalize_group( $group );

			if ( $group ) {
				ESCF_Registry::save_db_group( $group );
				$imported++;
			} else {
				$skipped++;
			}
		}

		foreach ( isset( $data['options_pages'] ) && is_array( $data['options_pages'] ) ? $data['options_pages'] : array() as $input ) {
			list( $page ) = ESCF_Options_Admin::check( is_array( $input ) ? $input : array() );

			if ( $page && ! ESCF_Registry::get_options_page( $page['slug'] ) ) {
				ESCF_Options_Admin::save_stored( $page );
				$imported++;
			} else {
				$skipped++;
			}
		}

		foreach ( isset( $data['post_types'] ) && is_array( $data['post_types'] ) ? $data['post_types'] : array() as $input ) {
			list( $def ) = ESCF_Content_Types::check_post_type( is_array( $input ) ? $input : array() );

			if ( $def ) {
				ESCF_Content_Types::save_post_type( $def );
				$imported++;
			} else {
				$skipped++;
			}
		}

		foreach ( isset( $data['taxonomies'] ) && is_array( $data['taxonomies'] ) ? $data['taxonomies'] : array() as $input ) {
			list( $def ) = ESCF_Content_Types::check_taxonomy( is_array( $input ) ? $input : array() );

			if ( $def ) {
				ESCF_Content_Types::save_taxonomy( $def );
				$imported++;
			} else {
				$skipped++;
			}
		}

		foreach ( isset( $data['blocks'] ) && is_array( $data['blocks'] ) ? $data['blocks'] : array() as $input ) {
			list( $def ) = ESCF_Blocks::check( is_array( $input ) ? $input : array() );

			if ( $def ) {
				ESCF_Blocks::save_db( $def );
				$imported++;
			} else {
				$skipped++;
			}
		}

		self::redirect(
			self::PAGE_TOOLS,
			array(
				'escf-notice'   => 'imported',
				'escf-imported' => $imported,
				'escf-skipped'  => $skipped,
			)
		);
	}

	/**
	 * Bulk actions on the Field Groups list. Actions that change a group only touch groups
	 * built in the editor; the rest are counted as skipped.
	 */
	public static function handle_bulk() {
		self::require_cap();
		check_admin_referer( 'escf_bulk_groups' );

		$action = isset( $_POST['bulk'] ) ? sanitize_key( wp_unslash( $_POST['bulk'] ) ) : '';
		$keys   = isset( $_POST['keys'] ) ? array_values( array_unique( array_map( 'sanitize_key', (array) wp_unslash( $_POST['keys'] ) ) ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput

		if ( ! isset( self::bulk_actions()[ $action ] ) || ! $keys ) {
			self::redirect( self::PAGE_GROUPS, array( 'escf-notice' => 'bulk-none' ) );
		}

		if ( 'export_json' === $action ) {
			$groups = self::groups_for_export( $keys );

			if ( ! $groups ) {
				self::redirect( self::PAGE_GROUPS, array( 'escf-notice' => 'bulk-none' ) );
			}

			self::send_json( array( 'escf_version' => ESCF_VERSION, 'groups' => $groups ) );
		}

		if ( 'export_php' === $action ) {
			self::redirect( self::PAGE_TOOLS, array( 'escf-notice' => self::stash_php( $keys, array() ) ? 'php-ready' : 'bulk-none' ) );
		}

		$done    = 0;
		$skipped = 0;
		$stored  = ESCF_Registry::get_db_groups();
		$pending = 'sync' === $action ? ESCF_Local_Json::pending() : array();

		foreach ( $keys as $key ) {
			switch ( $action ) {
				case 'activate':
				case 'deactivate':
					if ( isset( $stored[ $key ] ) && is_array( $stored[ $key ] ) ) {
						$stored[ $key ]['active'] = 'activate' === $action;
						ESCF_Registry::save_db_group( $stored[ $key ] );
						$done++;
					} else {
						$skipped++;
					}
					break;

				case 'duplicate':
					ESCF_Builder::duplicate_group( $key ) ? $done++ : $skipped++;
					break;

				case 'delete':
					ESCF_Registry::delete_db_group( $key ) ? $done++ : $skipped++;
					break;

				case 'sync':
					isset( $pending[ $key ] ) && ESCF_Local_Json::sync( $key ) ? $done++ : $skipped++;
					break;
			}
		}

		self::redirect( self::PAGE_GROUPS, array( 'escf-notice' => 'bulk-done', 'escf-done' => $done, 'escf-skipped' => $skipped ) );
	}

	/**
	 * Imports one group (or every pending group, with key "all") from the JSON files.
	 */
	public static function handle_sync() {
		self::require_cap();

		$key = isset( $_GET['key'] ) ? sanitize_key( wp_unslash( $_GET['key'] ) ) : '';

		check_admin_referer( 'all' === $key ? 'escf_sync_json_all' : 'escf_sync_json_' . $key );

		$done    = 0;
		$pending = ESCF_Local_Json::pending();

		foreach ( 'all' === $key ? array_keys( $pending ) : array_intersect( array( $key ), array_keys( $pending ) ) as $item ) {
			if ( ESCF_Local_Json::sync( $item ) ) {
				$done++;
			}
		}

		self::redirect( self::PAGE_GROUPS, array( 'escf-notice' => $done ? 'bulk-done' : 'sync-none', 'escf-done' => $done, 'escf-skipped' => 0 ) );
	}

	/**
	 * The Local JSON card on Tools: switch it on or off, write every group now, or sync.
	 */
	public static function handle_local_json() {
		self::require_cap();
		check_admin_referer( 'escf_local_json' );

		$op     = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$notice = 'saved';

		if ( 'enable' === $op ) {
			ESCF_Local_Json::set_enabled( true );
			$result = ESCF_Local_Json::write_all();
			$notice = $result['failed'] ? 'json-failed' : 'json-on';
		} elseif ( 'disable' === $op ) {
			ESCF_Local_Json::set_enabled( false );
			$notice = 'json-off';
		} elseif ( 'write' === $op ) {
			$result = ESCF_Local_Json::write_all();
			$notice = $result['failed'] ? 'json-failed' : 'json-written';
		} elseif ( 'sync' === $op ) {
			$done = 0;

			foreach ( array_keys( ESCF_Local_Json::pending() ) as $key ) {
				$done += ESCF_Local_Json::sync( $key ) ? 1 : 0;
			}

			self::redirect( self::PAGE_TOOLS, array( 'escf-notice' => 'bulk-done', 'escf-done' => $done, 'escf-skipped' => 0 ) );
		}

		self::redirect( self::PAGE_TOOLS, array( 'escf-notice' => $notice ) );
	}

	public static function handle_delete() {
		self::require_cap();

		$key = isset( $_GET['key'] ) ? sanitize_key( wp_unslash( $_GET['key'] ) ) : '';

		check_admin_referer( 'escf_delete_group_' . $key );

		ESCF_Registry::delete_db_group( $key );

		self::redirect( self::PAGE_GROUPS, array( 'escf-notice' => 'deleted' ) );
	}

	/**
	 * Switches an editor-made group on or off.
	 */
	public static function handle_toggle() {
		self::require_cap();

		$key = isset( $_GET['key'] ) ? sanitize_key( wp_unslash( $_GET['key'] ) ) : '';

		check_admin_referer( 'escf_toggle_group_' . $key );

		$stored = ESCF_Registry::get_db_groups();
		$active = true;

		if ( isset( $stored[ $key ] ) && is_array( $stored[ $key ] ) ) {
			$active                   = isset( $stored[ $key ]['active'] ) ? ! $stored[ $key ]['active'] : false;
			$stored[ $key ]['active'] = $active;
			ESCF_Registry::save_db_group( $stored[ $key ] );
		}

		self::redirect( self::PAGE_GROUPS, array( 'escf-notice' => $active ? 'activated' : 'deactivated' ) );
	}

	/**
	 * A submit button that posts a name and a value. WordPress's submit_button() always posts the
	 * button text as the value, so it cannot tell two buttons in one form apart.
	 *
	 * @param string $label Button text.
	 * @param string $name  Field name.
	 * @param string $value Field value.
	 * @param string $style primary or secondary.
	 * @param string $id    Optional element id.
	 */
	private static function button( $label, $name, $value, $style = 'secondary', $id = '' ) {
		printf(
			'<button type="submit" name="%1$s" value="%2$s" class="button button-%3$s"%4$s>%5$s</button>',
			esc_attr( $name ),
			esc_attr( $value ),
			esc_attr( $style ),
			'' !== $id ? ' id="' . esc_attr( $id ) . '"' : '',
			esc_html( $label )
		);
	}

	/**
	 * Generated PHP, when an export asked for it.
	 */
	private static function render_php_card() {
		$code = get_transient( 'escf_php_export_' . get_current_user_id() );

		if ( ! is_string( $code ) || '' === $code ) {
			return;
		}

		echo '<div class="card escfs-card-wide" id="escf-php-card"><h2>' . esc_html__( 'PHP code', 'easysecure-custom-fields' ) . '</h2>';
		echo '<p>' . esc_html__( 'Put this in your theme\'s functions.php or in a plugin. Groups registered in code are read-only in the admin and win over an editor copy with the same key.', 'easysecure-custom-fields' ) . '</p>';
		echo '<textarea readonly rows="18" class="large-text code" id="escf-php-code" spellcheck="false">' . esc_textarea( $code ) . '</textarea>';
		echo '<p><button type="button" class="button button-primary" id="escf-copy-php">' . esc_html__( 'Copy to clipboard', 'easysecure-custom-fields' ) . '</button> <span id="escf-copy-done" class="escfs-copy-done" hidden>' . esc_html__( 'Copied.', 'easysecure-custom-fields' ) . '</span></p></div>';
	}

	private static function render_json_card() {
		$enabled = ESCF_Local_Json::enabled();
		$folder  = ESCF_Local_Json::folder();
		$pending = ESCF_Local_Json::pending();

		// The folder is made on the first write, so what has to be writable is the nearest folder that exists.
		$probe = $folder;

		while ( ! is_dir( $probe ) && dirname( $probe ) !== $probe ) {
			$probe = dirname( $probe );
		}

		$ready = wp_is_writable( $probe );
		$display = 0 === strpos( wp_normalize_path( $folder ), wp_normalize_path( ABSPATH ) ) ? '/' . ltrim( substr( wp_normalize_path( $folder ), strlen( wp_normalize_path( ABSPATH ) ) ), '/' ) : $folder;

		echo '<div class="card escfs-card-wide" id="escf-json-card"><h2>' . esc_html__( 'Local JSON', 'easysecure-custom-fields' ) . '</h2>';
		echo '<p>' . esc_html__( 'Keep every field group built in the editor as a file in a private folder inside the uploads folder, so groups can be copied between sites. Files in your theme\'s escf-json folder are read too, but never written to. When a file is changed outside the editor, for example one copied in from another site, the Field Groups list shows "Sync available" and you import it with one click.', 'easysecure-custom-fields' ) . '</p>';
		echo '<p><strong>' . esc_html__( 'Folder:', 'easysecure-custom-fields' ) . '</strong> <code>' . esc_html( $display ) . '</code> ';

		if ( $enabled ) {
			echo '<span class="escfs-pill ' . ( $ready ? '' : 'escfs-pill-warn' ) . '">' . esc_html( $ready ? __( 'On and writable', 'easysecure-custom-fields' ) : __( 'On, but the folder cannot be written to', 'easysecure-custom-fields' ) ) . '</span>';
		} else {
			echo '<span class="escfs-pill">' . esc_html__( 'Off', 'easysecure-custom-fields' ) . '</span>';
		}

		echo '</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="escf_local_json" />';
		wp_nonce_field( 'escf_local_json' );

		if ( $enabled ) {
			self::button( __( 'Write all groups to files now', 'easysecure-custom-fields' ), 'op', 'write', 'secondary' );
			echo ' ';
			self::button( __( 'Turn off', 'easysecure-custom-fields' ), 'op', 'disable', 'secondary' );
		} else {
			self::button( __( 'Turn on and write the files', 'easysecure-custom-fields' ), 'op', 'enable', 'primary' );
		}

		if ( $pending ) {
			echo ' ';
			/* translators: %d: number of groups */
			self::button( sprintf( __( 'Sync %d group(s) from files', 'easysecure-custom-fields' ), count( $pending ) ), 'op', 'sync', 'primary' );
		}

		echo '</form>';

		if ( ! $enabled ) {
			echo '<p class="description">' . esc_html__( 'Turning it on writes one .json file per group and keeps them up to date on every save and delete. Files can be read by anyone who knows the address, so keep secrets out of default values.', 'easysecure-custom-fields' ) . '</p>';
		}

		echo '</div>';
	}

	/* Helpers ---------------------------------------------------------- */

	/**
	 * Opens a screen: the wrapper, the title with an optional sub line, and the add button.
	 * The caller closes the wrapper div.
	 *
	 * @param string $title   Heading.
	 * @param string $sub     Line under the heading (already escaped text is not expected; it is escaped here).
	 * @param string $add_url Where the add button goes; empty for no button.
	 * @param string $add_label Button text.
	 */
	public static function header( $title, $sub = '', $add_url = '', $add_label = '' ) {
		echo '<div class="wrap escfb-wrap escfs-wrap"><header class="escfs-header"><div><h1>' . esc_html( $title ) . '</h1>';
		echo '' !== $sub ? '<p class="escfs-sub">' . esc_html( $sub ) . '</p>' : '';
		echo '</div>';

		if ( '' !== $add_url ) {
			echo '<a href="' . esc_url( $add_url ) . '" class="button button-primary button-hero escfs-add"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span> ' . esc_html( $add_label ) . '</a>';
		}

		echo '</header>';
	}

	/**
	 * The Edit button and delete icon at the end of a table row.
	 *
	 * @param string $edit   Edit URL; empty to leave it out.
	 * @param string $delete Delete URL (with nonce); empty to leave it out.
	 * @param string $prompt Confirmation text for the delete.
	 */
	public static function row_actions( $edit, $delete, $prompt ) {
		echo '<div class="escfs-actions">';

		if ( '' !== $edit ) {
			echo '<a href="' . esc_url( $edit ) . '" class="button">' . esc_html__( 'Edit', 'easysecure-custom-fields' ) . '</a>';
		}

		if ( '' !== $delete ) {
			echo '<a href="' . esc_url( $delete ) . '" class="escfs-icon escfs-icon-delete" title="' . esc_attr__( 'Delete', 'easysecure-custom-fields' ) . '" aria-label="' . esc_attr__( 'Delete', 'easysecure-custom-fields' ) . '" onclick="return confirm(\'' . esc_js( $prompt ) . '\');"><span class="dashicons dashicons-trash" aria-hidden="true"></span></a>';
		}

		echo '</div>';
	}

	public static function require_cap() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'easysecure-custom-fields' ), 403 );
		}
	}

	public static function redirect( $page, array $args = array() ) {
		wp_safe_redirect( add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function notices() {
		$notice = isset( $_GET['escf-notice'] ) ? sanitize_key( wp_unslash( $_GET['escf-notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

		if ( '' === $notice ) {
			return;
		}

		$imported = isset( $_GET['escf-imported'] ) ? absint( $_GET['escf-imported'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$skipped  = isset( $_GET['escf-skipped'] ) ? absint( $_GET['escf-skipped'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification

		$messages = array(
			'imported'         => array( 'success', sprintf( /* translators: 1: imported count, 2: skipped count */ __( 'Imported %1$d item(s), skipped %2$d invalid.', 'easysecure-custom-fields' ), $imported, $skipped ) ),
			'saved'            => array( 'success', __( 'Saved.', 'easysecure-custom-fields' ) ),
			'duplicated'       => array( 'success', __( 'Field group duplicated. You are editing the copy.', 'easysecure-custom-fields' ) ),
			'deleted'          => array( 'success', __( 'Deleted.', 'easysecure-custom-fields' ) ),
			'activated'        => array( 'success', __( 'Field group switched on.', 'easysecure-custom-fields' ) ),
			'bulk-done'        => array( 'success', sprintf( /* translators: 1: done count, 2: skipped count */ __( 'Done for %1$d field group(s); %2$d skipped (not built in the editor, or nothing to do).', 'easysecure-custom-fields' ), isset( $_GET['escf-done'] ) ? absint( $_GET['escf-done'] ) : 0, isset( $_GET['escf-skipped'] ) ? absint( $_GET['escf-skipped'] ) : 0 ) ), // phpcs:ignore WordPress.Security.NonceVerification
			'moved'            => array( 'success', __( 'The field was moved to the other group.', 'easysecure-custom-fields' ) ),
			'move-missing'     => array( 'error', __( 'The field could not be moved: save the group first, and pick a group built in the editor.', 'easysecure-custom-fields' ) ),
			'move-conflict'    => array( 'error', __( 'The other group already has a field with that name.', 'easysecure-custom-fields' ) ),
			'move-last'        => array( 'error', __( 'A group needs at least one field, so its last field cannot be moved out.', 'easysecure-custom-fields' ) ),
			'bulk-none'        => array( 'warning', __( 'Choose an action and tick at least one field group.', 'easysecure-custom-fields' ) ),
			'sync-none'        => array( 'warning', __( 'There was nothing to sync for that group.', 'easysecure-custom-fields' ) ),
			'php-ready'        => array( 'success', __( 'The PHP code is below.', 'easysecure-custom-fields' ) ),
			'json-on'          => array( 'success', __( 'Local JSON is on. Every group was written to its file.', 'easysecure-custom-fields' ) ),
			'json-off'         => array( 'success', __( 'Local JSON is off. Existing files were left where they are.', 'easysecure-custom-fields' ) ),
			'json-written'     => array( 'success', __( 'Every group was written to its file.', 'easysecure-custom-fields' ) ),
			'json-failed'      => array( 'error', __( 'Some files could not be written. Check that the folder exists and the server can write to it.', 'easysecure-custom-fields' ) ),
			'deactivated'      => array( 'success', __( 'Field group switched off. It no longer appears anywhere, and nothing stored was deleted.', 'easysecure-custom-fields' ) ),
			'nothing-selected' => array( 'warning', __( 'Select at least one item to export.', 'easysecure-custom-fields' ) ),
			'upload-failed'    => array( 'error', __( 'The file could not be uploaded.', 'easysecure-custom-fields' ) ),
			'bad-file'         => array( 'error', __( 'The file must be a JSON export under 1 MB.', 'easysecure-custom-fields' ) ),
		);

		if ( isset( $messages[ $notice ] ) ) {
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $messages[ $notice ][0] ), esc_html( $messages[ $notice ][1] ) );
		}
	}

	private static function summarize_location( array $location ) {
		$or = array();

		foreach ( $location as $and_group ) {
			$and = array();

			foreach ( $and_group as $rule ) {
				$and[] = $rule['param'] . ' ' . $rule['operator'] . ' ' . $rule['value'];
			}

			$or[] = implode( ' and ', $and );
		}

		return $or ? implode( ' or ', $or ) : __( 'Not assigned', 'easysecure-custom-fields' );
	}
}
