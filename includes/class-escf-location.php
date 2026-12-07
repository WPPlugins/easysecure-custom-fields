<?php
defined( 'ABSPATH' ) || exit;

/**
 * Decides which field groups show on a given screen.
 *
 * A location is a list of OR groups, each holding AND rules. A rule whose
 * param is missing from the screen context never matches, so an
 * `options_page` rule can't leak onto a post screen or the reverse.
 */
final class ESCF_Location {

	public static function matches( array $location, array $context ) {
		foreach ( $location as $and_group ) {
			$all = true;

			foreach ( $and_group as $rule ) {
				if ( ! self::rule_matches( $rule, $context ) ) {
					$all = false;
					break;
				}
			}

			if ( $all && $and_group ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Context for a post edit screen (posts, pages, custom post types and attachments).
	 */
	public static function for_post( WP_Post $post ) {
		$template = get_page_template_slug( $post );
		$slug     = $template ? $template : 'default';

		$context = array(
			'post_type'     => $post->post_type,
			'post_id'       => (string) $post->ID,
			'post_status'   => $post->post_status,
			'page_template' => $slug,
			'post_template' => $slug,
			'page_type'     => self::page_types( $post ),
			'page_parent'   => (string) (int) $post->post_parent,
			'post_category' => self::term_slugs( $post, 'category' ),
			'post_taxonomy' => self::taxonomy_terms( $post ),
		);

		if ( post_type_supports( $post->post_type, 'post-formats' ) ) {
			$format                  = get_post_format( $post );
			$context['post_format'] = $format ? $format : 'standard';
		}

		if ( 'attachment' === $post->post_type ) {
			$mime                  = (string) $post->post_mime_type;
			$context['attachment'] = array_values( array_unique( array_filter( array( 'all', strtok( $mime, '/' ), $mime ) ) ) );
		}

		if ( 'nav_menu_item' === $post->post_type ) {
			// A menu item is a post; this lets escf_get_field() find its groups.
			$menus                   = wp_get_object_terms( $post->ID, 'nav_menu', array( 'fields' => 'ids' ) );
			$context['nav_menu_item'] = self::for_nav_menu_item( is_array( $menus ) && $menus ? (int) $menus[0] : 0 )['nav_menu_item'];
		}

		return array_merge( $context, self::user_context() );
	}

	public static function for_options( $slug ) {
		return array_merge( array( 'options_page' => $slug ), self::user_context() );
	}

	/**
	 * Context for a user screen.
	 *
	 * @param int    $user_id User being edited, 0 on the Add New User screen.
	 * @param string $form    add, edit (another user) or profile (your own).
	 */
	public static function for_user( $user_id, $form ) {
		$context = array_merge( array( 'user_form' => array( 'all', $form ) ), self::user_context() );

		if ( $user_id ) {
			$user                        = get_userdata( $user_id );
			$context['edited_user_role'] = $user ? array_values( (array) $user->roles ) : array();
		}

		return $context;
	}

	/**
	 * Context for code that reads or writes a user's values outside any screen:
	 * every user form counts.
	 */
	public static function for_user_any( $user_id ) {
		$context              = self::for_user( $user_id, 'edit' );
		$context['user_form'] = array( 'all', 'add', 'edit', 'profile' );

		return $context;
	}

	public static function for_term( $taxonomy ) {
		return array_merge( array( 'taxonomy' => $taxonomy ), self::user_context() );
	}

	public static function for_block( $name ) {
		return array_merge( array( 'block' => $name ), self::user_context() );
	}

	/**
	 * Context for a comment: "all", plus the post type of the post it was left on.
	 *
	 * @param WP_Comment|object|null $comment Comment, or null on a screen with no comment yet.
	 */
	public static function for_comment( $comment ) {
		$values = array( 'all' );

		if ( $comment && ! empty( $comment->comment_post_ID ) ) {
			$type = get_post_type( (int) $comment->comment_post_ID );

			if ( $type ) {
				$values[] = $type;
			}
		}

		return array_merge( array( 'comment' => $values ), self::user_context() );
	}

	/**
	 * Context for one item in a navigation menu: "all", plus the menu's slug.
	 *
	 * @param int $menu_id Menu (term) id.
	 */
	public static function for_nav_menu_item( $menu_id ) {
		$values = array( 'all' );
		$menu   = $menu_id ? wp_get_nav_menu_object( (int) $menu_id ) : false;

		if ( $menu ) {
			$values[] = $menu->slug;
		}

		return array_merge( array( 'nav_menu_item' => $values ), self::user_context() );
	}

	public static function has_param( array $location, $param ) {
		foreach ( $location as $and_group ) {
			foreach ( $and_group as $rule ) {
				if ( $param === $rule['param'] ) {
					return true;
				}
			}
		}

		return false;
	}

	private static function rule_matches( array $rule, array $context ) {
		if ( ! array_key_exists( $rule['param'], $context ) ) {
			return false;
		}

		$actual = $context[ $rule['param'] ];
		$equal  = is_array( $actual )
			? in_array( $rule['value'], $actual, true )
			: (string) $actual === $rule['value'];

		return '!=' === $rule['operator'] ? ! $equal : $equal;
	}

	/**
	 * Facts about whoever is looking at the screen; part of every context.
	 */
	private static function user_context() {
		$logged_in = is_user_logged_in();

		return array(
			'user_role'    => self::current_roles(),
			'current_user' => array_values( array_filter( array( $logged_in ? 'logged_in' : '', is_admin() ? 'viewing_back' : 'viewing_front' ) ) ),
		);
	}

	/**
	 * Which of front_page, posts_page, top_level, parent and child describe a post.
	 *
	 * @return string[]
	 */
	private static function page_types( WP_Post $post ) {
		global $wpdb;

		$types = array();

		if ( $post->ID && (int) get_option( 'page_on_front' ) === (int) $post->ID ) {
			$types[] = 'front_page';
		}

		if ( $post->ID && (int) get_option( 'page_for_posts' ) === (int) $post->ID ) {
			$types[] = 'posts_page';
		}

		$types[] = $post->post_parent ? 'child' : 'top_level';

		if ( $post->ID ) {
			$has_children = $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_parent = %d AND post_type = %s AND post_status NOT IN ('trash', 'auto-draft') LIMIT 1", $post->ID, $post->post_type ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

			if ( $has_children ) {
				$types[] = 'parent';
			}
		}

		return $types;
	}

	/**
	 * Slugs of the terms a post has in one taxonomy; empty when the post type doesn't use it.
	 *
	 * @return string[]
	 */
	private static function term_slugs( WP_Post $post, $taxonomy ) {
		if ( ! $post->ID || ! is_object_in_taxonomy( $post->post_type, $taxonomy ) ) {
			return array();
		}

		$slugs = wp_get_object_terms( $post->ID, $taxonomy, array( 'fields' => 'slugs' ) );

		return is_wp_error( $slugs ) ? array() : array_map( 'strval', $slugs );
	}

	/**
	 * "taxonomy:slug" for every term a post has, in any taxonomy.
	 *
	 * @return string[]
	 */
	private static function taxonomy_terms( WP_Post $post ) {
		$out = array();

		foreach ( get_object_taxonomies( $post->post_type ) as $taxonomy ) {
			foreach ( self::term_slugs( $post, $taxonomy ) as $slug ) {
				$out[] = $taxonomy . ':' . $slug;
			}
		}

		return $out;
	}

	private static function current_roles() {
		$user = wp_get_current_user();

		return $user && $user->exists() ? array_values( (array) $user->roles ) : array();
	}
}
