<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Definitions built in the admin are removed. Saved field values (post, user
// and term meta, escf_opt_* options), posts, terms and block content are left
// alone so no content is lost.
foreach ( array( 'escf_groups_db', 'escf_imported_groups', 'escf_post_types', 'escf_taxonomies', 'escf_blocks', 'escf_flush_rewrite', 'escf_local_json', 'escf_group_modified', 'escf_json_token', 'escf_migrated_from_mf' ) as $escf_option ) {
	delete_option( $escf_option );
}
