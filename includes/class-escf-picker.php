<?php
defined( 'ABSPATH' ) || exit;

/**
 * Search endpoint behind the post, user, term and relationship pickers.
 *
 * It only reveals what the signed-in user could already see in WordPress
 * itself: posts they can read, users only if they may list users, terms only
 * if they may assign them.
 */
final class ESCF_Picker {

	const ACTION   = 'escf_picker_search';
	const NONCE    = 'escf_picker';
	const PER_PAGE = 20;

	public static function init() {
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'wp_ajax_escf_picker_create_term', array( __CLASS__, 'create_term' ) );
	}

	/**
	 * Post types a picker may offer: everything with an editor screen except attachments.
	 *
	 * @return array<string,WP_Post_Type>
	 */
	public static function post_types() {
		$types = get_post_types( array( 'show_ui' => true ), 'objects' );

		unset( $types['attachment'], $types['wp_block'], $types['wp_navigation'], $types['wp_template'], $types['wp_template_part'], $types['wp_global_styles'] );

		return $types;
	}

	public static function handle() {
		check_ajax_referer( self::NONCE, 'nonce' );

		$kind  = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : '';
		$query = isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : '';
		$page  = isset( $_POST['page'] ) ? max( 1, absint( $_POST['page'] ) ) : 1;
		$scope = isset( $_POST['scope'] ) ? json_decode( (string) wp_unslash( $_POST['scope'] ), true ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$scope = is_array( $scope ) ? $scope : array();

		switch ( $kind ) {
			case 'post':
				$result = self::search_posts( $query, $page, $scope );
				break;
			case 'user':
				$result = self::search_users( $query, $page, $scope );
				break;
			case 'term':
				$result = self::search_terms( $query, $page, $scope );
				break;
			default:
				wp_send_json_error( array( 'message' => __( 'Unknown search.', 'easysecure-custom-fields' ) ), 400 );
		}

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 403 );
		}

		wp_send_json_success( $result );
	}

	/**
	 * Creates a term typed into a taxonomy picker that allows new terms.
	 */
	public static function create_term() {
		check_ajax_referer( self::NONCE, 'nonce' );

		$taxonomy = isset( $_POST['taxonomy'] ) ? sanitize_key( wp_unslash( $_POST['taxonomy'] ) ) : '';
		$name     = isset( $_POST['name'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['name'] ) ) ) : '';
		$object   = '' !== $taxonomy ? get_taxonomy( $taxonomy ) : null;

		if ( ! $object || '' === $name || ! current_user_can( $object->cap->edit_terms ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot add terms here.', 'easysecure-custom-fields' ) ), 403 );
		}

		$result = wp_insert_term( $name, $taxonomy );

		if ( is_wp_error( $result ) ) {
			// An existing term of that name is fine: it is picked instead.
			$existing = $result->get_error_data( 'term_exists' );

			if ( ! $existing ) {
				wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
			}

			$result = array( 'term_id' => (int) $existing );
		}

		$term = get_term( (int) $result['term_id'], $taxonomy );

		wp_send_json_success(
			array(
				'id'    => (int) $result['term_id'],
				'title' => $term instanceof WP_Term ? $term->name : $name,
				'meta'  => $object->labels->singular_name,
			)
		);
	}

	/**
	 * A tax_query for "taxonomy:id" strings: a post matches when it has any of the terms.
	 *
	 * @param mixed $items Raw list from the request.
	 * @return array[]
	 */
	private static function tax_query( $items ) {
		$by_taxonomy = array();

		foreach ( is_array( $items ) ? $items : array() as $item ) {
			$parts = is_string( $item ) ? explode( ':', $item ) : array();

			if ( 2 === count( $parts ) && taxonomy_exists( sanitize_key( $parts[0] ) ) && absint( $parts[1] ) ) {
				$by_taxonomy[ sanitize_key( $parts[0] ) ][] = absint( $parts[1] );
			}
		}

		$query = array();

		foreach ( $by_taxonomy as $taxonomy => $ids ) {
			$query[] = array( 'taxonomy' => $taxonomy, 'field' => 'term_id', 'terms' => $ids );
		}

		if ( count( $query ) > 1 ) {
			$query['relation'] = 'OR';
		}

		return $query;
	}

	private static function strings( $value ) {
		return array_values( array_filter( array_map( 'sanitize_key', is_array( $value ) ? array_filter( $value, 'is_scalar' ) : array() ) ) );
	}

	private static function search_posts( $query, $page, array $scope ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return new WP_Error( 'escf_forbidden', __( 'You cannot search posts.', 'easysecure-custom-fields' ) );
		}

		$available = self::post_types();
		$types     = array_values( array_intersect( array_keys( $available ), self::strings( isset( $scope['types'] ) ? $scope['types'] : array() ) ) );
		$types     = $types ? $types : array_keys( $available );
		$allowed   = array( 'publish', 'future', 'draft', 'pending', 'private' );
		$statuses  = array_values( array_intersect( $allowed, self::strings( isset( $scope['statuses'] ) ? $scope['statuses'] : array() ) ) );
		$statuses  = $statuses ? $statuses : $allowed;

		$posts = new WP_Query(
			array(
				'post_type'              => $types,
				'post_status'            => $statuses,
				'tax_query'              => self::tax_query( isset( $scope['terms'] ) ? $scope['terms'] : array() ), // phpcs:ignore WordPress.DB.SlowDBQuery
				'perm'                   => 'readable',
				's'                      => $query,
				'posts_per_page'         => self::PER_PAGE,
				'paged'                  => $page,
				'orderby'                => '' === $query ? 'modified' : 'relevance',
				'order'                  => 'DESC',
				'no_found_rows'          => false,
				'ignore_sticky_posts'    => true,
				'update_post_meta_cache' => false,
			)
		);

		$items  = array();
		$thumbs = in_array( 'featured_image', self::strings( isset( $scope['elements'] ) ? $scope['elements'] : array() ), true );

		foreach ( $posts->posts as $post ) {
			$object  = get_post_type_object( $post->post_type );
			$title   = get_the_title( $post );
			$items[] = array(
				'id'    => (int) $post->ID,
				'title' => '' !== $title ? $title : __( '(no title)', 'easysecure-custom-fields' ),
				'meta'  => ( $object ? $object->labels->singular_name : '' ) . ( 'publish' === $post->post_status ? '' : ' · ' . get_post_status_object( $post->post_status )->label ),
				'thumb' => $thumbs ? (string) get_the_post_thumbnail_url( $post, 'thumbnail' ) : '',
			);
		}

		return array( 'items' => $items, 'more' => $page < $posts->max_num_pages );
	}

	private static function search_users( $query, $page, array $scope ) {
		if ( ! current_user_can( 'list_users' ) ) {
			return new WP_Error( 'escf_forbidden', __( 'You cannot search users.', 'easysecure-custom-fields' ) );
		}

		$args = array(
			'number'         => self::PER_PAGE,
			'paged'          => $page,
			'orderby'        => 'display_name',
			'search'         => '' === $query ? '' : '*' . $query . '*',
			'search_columns' => array( 'user_login', 'user_nicename', 'user_email', 'display_name' ),
			'count_total'    => true,
		);
		$roles = self::strings( isset( $scope['roles'] ) ? $scope['roles'] : array() );

		if ( $roles ) {
			$args['role__in'] = $roles;
		}

		$users = new WP_User_Query( $args );
		$items = array();

		foreach ( $users->get_results() as $user ) {
			$items[] = array(
				'id'    => (int) $user->ID,
				'title' => $user->display_name,
				'meta'  => $user->user_login,
			);
		}

		return array( 'items' => $items, 'more' => $page * self::PER_PAGE < $users->get_total() );
	}

	private static function search_terms( $query, $page, array $scope ) {
		$taxonomy = isset( $scope['taxonomy'] ) ? sanitize_key( $scope['taxonomy'] ) : '';
		$object   = '' !== $taxonomy ? get_taxonomy( $taxonomy ) : null;

		if ( ! $object || ! current_user_can( $object->cap->assign_terms ) ) {
			return new WP_Error( 'escf_forbidden', __( 'You cannot search these terms.', 'easysecure-custom-fields' ) );
		}

		$args = array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
			'number'     => self::PER_PAGE,
			'offset'     => ( $page - 1 ) * self::PER_PAGE,
			'search'     => $query,
			'orderby'    => 'name',
		);
		$terms = get_terms( $args );
		$total = (int) wp_count_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => false, 'search' => $query ) );
		$items = array();

		foreach ( is_wp_error( $terms ) ? array() : $terms as $term ) {
			$items[] = array(
				'id'    => (int) $term->term_id,
				'title' => $term->name,
				'meta'  => $object->labels->singular_name,
			);
		}

		return array( 'items' => $items, 'more' => $page * self::PER_PAGE < $total );
	}
}
