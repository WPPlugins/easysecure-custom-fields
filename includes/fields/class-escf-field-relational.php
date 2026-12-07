<?php
defined( 'ABSPATH' ) || exit;

/**
 * Fields that point at posts, users or terms.
 *
 * The value is stored as an ID (or an array of IDs when several can be picked).
 * The picker in the browser searches through ESCF_Picker, so sites with
 * thousands of posts or users stay usable.
 */
abstract class ESCF_Field_Relation extends ESCF_Field {

	const MAX_ITEMS = 500;

	public $category = 'relational';

	/** @return string post|user|term */
	abstract protected function kind();

	/** Whether the field holds several items. */
	protected function is_multiple( $field ) {
		return ! empty( $field['multiple'] );
	}

	/**
	 * The "return format" choices this type offers, first one is the default.
	 *
	 * @return array<string,string>
	 */
	public function formats() {
		return array(
			'id'     => __( 'ID', 'easysecure-custom-fields' ),
			'object' => __( 'Object', 'easysecure-custom-fields' ),
		);
	}

	/** Keeps the IDs that exist and are allowed for this field. */
	abstract protected function keep_valid( array $ids, $field );

	/** Plain-text label for a chosen item, plus a short secondary line. */
	abstract protected function describe( $id, $field );

	/** @return array<string,mixed> Query limits sent to the search endpoint. */
	abstract protected function scope( $field );

	/** One item in the form the field returns for a given format. */
	abstract protected function item( $id, $field, $format );

	/** Escaped HTML for one item on the front end. */
	abstract protected function item_html( $id, $field );

	/**
	 * Whether the current user may see this item: what its title or name says is not shown to anyone else.
	 *
	 * @param int   $id    Post, term or user ID.
	 * @param array $field Field.
	 * @return bool
	 */
	abstract protected function may_see( $id, $field );

	/** @var bool Set while the editor's REST routes run: their IDs come from the browser, so each must be one this user may see. */
	public static $check_access = false;

	/**
	 * The valid IDs, and while the editor's routes run only those the current user may see.
	 *
	 * @param int[] $ids   IDs.
	 * @param array $field Field.
	 * @return int[]
	 */
	protected function allowed( array $ids, $field ) {
		$ids = $this->keep_valid( $ids, $field );

		if ( ! self::$check_access ) {
			return $ids;
		}

		return array_values(
			array_filter(
				$ids,
				function ( $id ) use ( $field ) {
					return $this->may_see( $id, $field );
				}
			)
		);
	}

	protected function ids( $value ) {
		$ids = array();

		foreach ( is_array( $value ) ? $value : array( $value ) as $item ) {
			$id = is_scalar( $item ) ? absint( $item ) : 0;

			if ( $id && ! in_array( $id, $ids, true ) ) {
				$ids[] = $id;
			}

			if ( count( $ids ) >= self::MAX_ITEMS ) {
				break;
			}
		}

		return $ids;
	}

	public function render( $field, $value, $name, $id ) {
		$multiple = $this->is_multiple( $field );
		$ids      = $this->allowed( $this->ids( $value ), $field );
		$style    = 'relationship' === $this->type ? 'list' : 'search';
		$scope    = $this->scope( $field );

		printf(
			'<div class="escf-picker escf-picker--%1$s" id="%2$s" data-kind="%3$s" data-multiple="%4$d" data-max="%5$d" data-name="%6$s" data-scope="%7$s"%8$s>',
			esc_attr( $style ),
			esc_attr( $id ),
			esc_attr( $this->kind() ),
			$multiple ? 1 : 0,
			$multiple && '' !== $field['max'] ? (int) $field['max'] : ( $multiple ? 0 : 1 ),
			esc_attr( $name ),
			esc_attr( wp_json_encode( $scope ) ),
			$this->extra_attributes( $field ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- already escaped: it is built by attributes(), which escapes every value.
		);

		// Always posted, so clearing the last item is saved as "nothing".
		printf( '<input type="hidden" name="%s" value="" />', esc_attr( $multiple ? $name . '[]' : $name ) );
		echo '<ul class="escf-picker-chosen">';

		foreach ( $ids as $item ) {
			$info = $this->may_see( $item, $field ) ? $this->describe( $item, $field ) : array( 'title' => __( '(not available)', 'easysecure-custom-fields' ), 'meta' => '', 'thumb' => '' );

			printf(
				'<li class="escf-picker-item" data-id="%1$d"><span class="escf-picker-handle dashicons dashicons-menu" aria-hidden="true"></span>' . ( ! empty( $info['thumb'] ) ? '<img class="escf-picker-thumb" src="' . esc_url( $info['thumb'] ) . '" alt="" />' : '' ) . '<span class="escf-picker-text"><span class="escf-picker-title">%2$s</span><span class="escf-picker-meta">%3$s</span></span><input type="hidden" name="%4$s" value="%1$d" /><button type="button" class="escf-picker-remove" aria-label="%5$s">&times;</button></li>',
				(int) $item,
				esc_html( $info['title'] ),
				esc_html( $info['meta'] ),
				esc_attr( $multiple ? $name . '[]' : $name ),
				esc_attr__( 'Remove', 'easysecure-custom-fields' )
			);
		}

		echo '</ul><div class="escf-picker-search">';

		$types = $this->type_options( $field );

		if ( in_array( 'post_type', $this->filters( $field ), true ) && count( $types ) > 1 ) {
			echo '<select class="escf-picker-type" aria-label="' . esc_attr__( 'Filter by post type', 'easysecure-custom-fields' ) . '"><option value="">' . esc_html__( 'All types', 'easysecure-custom-fields' ) . '</option>';

			foreach ( $types as $slug => $label ) {
				printf( '<option value="%1$s">%2$s</option>', esc_attr( $slug ), esc_html( $label ) );
			}

			echo '</select>';
		}

		$term_menu = $this->term_options( $field );

		if ( in_array( 'taxonomy', $this->filters( $field ), true ) && $term_menu ) {
			echo '<select class="escf-picker-term" aria-label="' . esc_attr__( 'Filter by term', 'easysecure-custom-fields' ) . '"><option value="">' . esc_html__( 'All terms', 'easysecure-custom-fields' ) . '</option>';

			foreach ( $term_menu as $value => $label ) {
				printf( '<option value="%1$s">%2$s</option>', esc_attr( $value ), esc_html( $label ) );
			}

			echo '</select>';
		}

		if ( in_array( 'search', $this->filters( $field ), true ) ) {
			printf( '<input type="search" class="escf-picker-input" autocomplete="off" placeholder="%s" />', esc_attr__( 'Search…', 'easysecure-custom-fields' ) );
		}

		echo '<ul class="escf-picker-results" hidden></ul></div></div>';
	}

	/** Extra attributes for the picker's wrapper element, already escaped. */
	protected function extra_attributes( $field ) {
		return '';
	}

	/** Which controls the picker shows above its results: "search" and "post_type". */
	protected function filters( $field ) {
		return array( 'search' );
	}

	/** Post types the picker's type filter offers, slug => label. */
	protected function type_options( $field ) {
		return array();
	}

	/** Terms the picker's taxonomy menu offers, "taxonomy:id" => name. */
	protected function term_options( $field ) {
		return array();
	}

	public function sanitize( $value, $field ) {
		$ids = $this->allowed( $this->ids( $value ), $field );

		return $this->is_multiple( $field ) ? $ids : ( $ids ? $ids[0] : '' );
	}

	public function is_empty( $value ) {
		return ! $this->ids( $value );
	}

	public function client_rules( $field ) {
		if ( ! $this->is_multiple( $field ) ) {
			return array();
		}

		$rules = array();
		$min   = '' === $field['min'] ? 0 : (int) $field['min'];
		$max   = '' === $field['max'] ? 0 : (int) $field['max'];

		if ( $min ) {
			/* translators: 1: field label, 2: minimum number of items */
			$rules['minCount'] = array( $min, sprintf( _n( '%1$s needs at least %2$d item.', '%1$s needs at least %2$d items.', $min, 'easysecure-custom-fields' ), $field['label'], $min ) );
		}

		if ( $max ) {
			/* translators: 1: field label, 2: maximum number of items */
			$rules['maxCount'] = array( $max, sprintf( _n( '%1$s allows at most %2$d item.', '%1$s allows at most %2$d items.', $max, 'easysecure-custom-fields' ), $field['label'], $max ) );
		}

		return $rules;
	}

	public function validate( $value, $field ) {
		if ( ! $this->is_multiple( $field ) ) {
			return true;
		}

		$count = count( $this->ids( $value ) );
		$min   = '' === $field['min'] ? 0 : (int) $field['min'];
		$max   = '' === $field['max'] ? 0 : (int) $field['max'];

		if ( $min && $count < $min ) {
			/* translators: 1: field label, 2: minimum number of items */
			return sprintf( _n( '%1$s needs at least %2$d item.', '%1$s needs at least %2$d items.', $min, 'easysecure-custom-fields' ), $field['label'], $min );
		}

		if ( $max && $count > $max ) {
			/* translators: 1: field label, 2: maximum number of items */
			return sprintf( _n( '%1$s allows at most %2$d item.', '%1$s allows at most %2$d items.', $max, 'easysecure-custom-fields' ), $field['label'], $max );
		}

		return true;
	}

	public function format_value( $value, $field ) {
		$ids    = $this->allowed( $this->ids( $value ), $field );
		$format = self::$for_rest ? 'id' : $this->format_name( $field );
		$items  = array();

		foreach ( $ids as $id ) {
			$item = $this->item( $id, $field, $format );

			if ( null !== $item ) {
				$items[] = $item;
			}
		}

		if ( $this->is_multiple( $field ) ) {
			return $items;
		}

		return $items ? $items[0] : null;
	}

	protected function format_name( $field ) {
		$formats = array_keys( $this->formats() );

		return in_array( $field['return_format'], $formats, true ) ? $field['return_format'] : $formats[0];
	}

	public function output( $value, $field ) {
		$html = array();

		foreach ( $this->allowed( $this->ids( $value ), $field ) as $id ) {
			$html[] = $this->item_html( $id, $field );
		}

		return implode( ', ', array_filter( $html ) );
	}
}

/**
 * One or several posts of any (or chosen) post types.
 */
class ESCF_Field_Post_Object extends ESCF_Field_Relation {

	public $type        = 'post_object';
	public $label       = 'Post Object';
	public $icon        = 'dashicons-admin-post';
	public $description = 'Pick one or more posts, pages or custom posts';

	public function settings() {
		return array( 'post_types', 'post_status', 'terms', 'multiple', 'min', 'max', 'return_format' );
	}

	protected function kind() {
		return 'post';
	}

	protected function type_options( $field ) {
		$out = array();

		foreach ( ESCF_Picker::post_types() as $slug => $object ) {
			if ( in_array( $slug, $this->allowed_types( $field ), true ) ) {
				$out[ $slug ] = $object->labels->singular_name;
			}
		}

		return $out;
	}

	/** Statuses a search may return: the field's choice, or every status except trash and auto-draft. */
	protected function allowed_statuses( $field ) {
		return ! empty( $field['post_status'] ) ? $field['post_status'] : array( 'publish', 'future', 'draft', 'pending', 'private' );
	}

	/** Post types a search may return: the field's choice, or every type with an editor screen. */
	protected function allowed_types( $field ) {
		$all = array_keys( ESCF_Picker::post_types() );

		if ( ! empty( $field['post_types'] ) ) {
			return array_values( array_intersect( $all, $field['post_types'] ) );
		}

		return $all;
	}

	protected function scope( $field ) {
		return array(
			'types'    => $this->allowed_types( $field ),
			'statuses' => $this->allowed_statuses( $field ),
			'terms'    => $field['terms'],
			'elements' => $field['elements'],
		);
	}

	protected function keep_valid( array $ids, $field ) {
		$types    = $this->allowed_types( $field );
		$statuses = $this->allowed_statuses( $field );
		$terms    = $field['terms'];

		return array_values( array_filter( $ids, function ( $id ) use ( $types, $statuses, $terms ) {
			$post = get_post( $id );

			if ( ! $post || ! in_array( $post->post_type, $types, true ) || ! in_array( $post->post_status, $statuses, true ) ) {
				return false;
			}

			if ( ! $terms ) {
				return true;
			}

			foreach ( $terms as $term ) {
				list( $taxonomy, $term_id ) = explode( ':', $term );

				if ( has_term( (int) $term_id, $taxonomy, $post ) ) {
					return true;
				}
			}

			return false;
		} ) );
	}

	protected function may_see( $id, $field ) {
		$post = get_post( (int) $id );

		// A visitor has no "read" capability, so a post anyone may view counts too.
		return $post && ( is_post_publicly_viewable( $post ) || current_user_can( 'read_post', $post->ID ) );
	}

	protected function describe( $id, $field ) {
		$post   = get_post( $id );
		$object = $post ? get_post_type_object( $post->post_type ) : null;
		$title  = $post ? get_the_title( $post ) : '';

		return array(
			'title' => '' !== $title ? $title : __( '(no title)', 'easysecure-custom-fields' ),
			'meta'  => $object ? $object->labels->singular_name : '',
			'thumb' => $post && ! empty( $field['elements'] ) && in_array( 'featured_image', $field['elements'], true ) ? (string) get_the_post_thumbnail_url( $post, 'thumbnail' ) : '',
		);
	}

	protected function item( $id, $field, $format ) {
		return 'object' === $format ? get_post( $id ) : (int) $id;
	}

	protected function item_html( $id, $field ) {
		if ( ! $this->may_see( $id, $field ) ) {
			return '';
		}

		$info = $this->describe( $id, $field );

		if ( 'publish' !== get_post_status( $id ) ) {
			return esc_html( $info['title'] );
		}

		return '<a href="' . esc_url( get_permalink( $id ) ) . '">' . esc_html( $info['title'] ) . '</a>';
	}
}

/**
 * Like a post object, but the value reads back as the post's address.
 */
class ESCF_Field_Page_Link extends ESCF_Field_Post_Object {

	public $type        = 'page_link';
	public $label       = 'Page Link';
	public $icon        = 'dashicons-admin-page';
	public $description = 'Pick a page or post and use its address';

	public function formats() {
		return array(
			'url' => __( 'URL', 'easysecure-custom-fields' ),
			'id'  => __( 'ID', 'easysecure-custom-fields' ),
		);
	}

	protected function item( $id, $field, $format ) {
		return 'id' === $format ? (int) $id : get_permalink( $id );
	}
}

/**
 * Pick and order several posts with a search list beside the chosen list.
 */
class ESCF_Field_Relationship extends ESCF_Field_Post_Object {

	public $type        = 'relationship';
	public $label       = 'Relationship';
	public $icon        = 'dashicons-networking';
	public $description = 'Search and order a list of related posts';

	public function settings() {
		return array( 'post_types', 'post_status', 'terms', 'filters', 'elements', 'min', 'max', 'return_format' );
	}

	protected function is_multiple( $field ) {
		return true;
	}

	protected function filters( $field ) {
		return $field['filters'];
	}

	protected function term_options( $field ) {
		$out = array();

		foreach ( $field['terms'] as $item ) {
			list( $taxonomy, $term_id ) = explode( ':', $item );
			$term                       = get_term( (int) $term_id, $taxonomy );

			if ( $term instanceof WP_Term ) {
				$out[ $item ] = $term->name;
			}
		}

		return $out;
	}
}

/**
 * Terms of one taxonomy.
 */
class ESCF_Field_Taxonomy extends ESCF_Field_Relation {

	public $type        = 'taxonomy';
	public $label       = 'Taxonomy';
	public $icon        = 'dashicons-category';
	public $description = 'Pick terms from one taxonomy';

	public function settings() {
		return array( 'taxonomy', 'field_type', 'create_terms', 'save_terms', 'load_terms', 'multiple', 'min', 'max', 'return_format' );
	}

	protected function kind() {
		return 'term';
	}

	/** Check boxes and a multi-select hold several terms, radios and a drop-down one; the search box follows "multiple". */
	protected function is_multiple( $field ) {
		switch ( $field['field_type'] ) {
			case 'checkbox':
			case 'multi_select':
				return true;
			case 'radio':
			case 'select':
				return false;
		}

		return ! empty( $field['multiple'] );
	}

	public function render( $field, $value, $name, $id ) {
		if ( 'picker' === $field['field_type'] ) {
			parent::render( $field, $value, $name, $id );
			return;
		}

		$taxonomy = $this->taxonomy( $field );
		$terms    = '' === $taxonomy ? array() : get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => false, 'number' => self::MAX_ITEMS, 'orderby' => 'name' ) );
		$terms    = is_array( $terms ) ? $terms : array();
		$chosen   = array_map( 'strval', $this->allowed( $this->ids( $value ), $field ) );
		$multiple = $this->is_multiple( $field );
		$post     = $multiple ? $name . '[]' : $name;

		// Always posted, so clearing everything is saved as "nothing".
		printf( '<input type="hidden" name="%s" value="" />', esc_attr( $post ) );

		if ( in_array( $field['field_type'], array( 'select', 'multi_select' ), true ) ) {
			printf( '<select id="%1$s" name="%2$s"%3$s>', esc_attr( $id ), esc_attr( $post ), $multiple ? ' multiple' : '' );
			echo $multiple ? '' : '<option value="">' . esc_html__( '- Select -', 'easysecure-custom-fields' ) . '</option>'; // phpcs:ignore WordPress.Security.EscapeOutput

			foreach ( $terms as $term ) {
				printf( '<option value="%1$d"%2$s>%3$s</option>', (int) $term->term_id, selected( in_array( (string) $term->term_id, $chosen, true ), true, false ), esc_html( $term->name ) );
			}

			echo '</select>';

			return;
		}

		printf( '<div id="%s" class="escf-choices escf-choices--vertical">', esc_attr( $id ) );

		if ( 'radio' === $field['field_type'] ) {
			printf( '<label><input type="radio" name="%1$s" value=""%2$s /> %3$s</label>', esc_attr( $post ), checked( ! $chosen, true, false ), esc_html__( 'None', 'easysecure-custom-fields' ) );
		}

		foreach ( $terms as $term ) {
			printf(
				'<label><input type="%1$s" name="%2$s" value="%3$d"%4$s /> %5$s</label>',
				'radio' === $field['field_type'] ? 'radio' : 'checkbox',
				esc_attr( $post ),
				(int) $term->term_id,
				checked( in_array( (string) $term->term_id, $chosen, true ), true, false ),
				esc_html( $term->name )
			);
		}

		echo '</div>';
	}

	protected function taxonomy( $field ) {
		return '' !== $field['taxonomy'] && taxonomy_exists( $field['taxonomy'] ) ? $field['taxonomy'] : '';
	}

	protected function scope( $field ) {
		return array( 'taxonomy' => $this->taxonomy( $field ) );
	}

	protected function extra_attributes( $field ) {
		return $field['create_terms'] ? ' data-create="1" data-taxonomy="' . esc_attr( $this->taxonomy( $field ) ) . '"' : '';
	}

	/**
	 * With "load terms" the value is the post's real terms, so changing them elsewhere shows up here.
	 */
	public function load_value( $kind, $id, $field ) {
		$taxonomy = $this->taxonomy( $field );

		if ( 'post' !== $kind || ! $field['load_terms'] || '' === $taxonomy ) {
			return null;
		}

		$ids = wp_get_object_terms( (int) $id, $taxonomy, array( 'fields' => 'ids' ) );

		if ( is_wp_error( $ids ) ) {
			return null;
		}

		$ids = array_map( 'intval', $ids );

		return $this->is_multiple( $field ) ? $ids : ( $ids ? $ids[0] : '' );
	}

	/**
	 * With "save terms" the chosen terms are also set on the post, so they show in the
	 * post's own taxonomy box and in term archives.
	 */
	public function after_save( $kind, $id, $value, $field ) {
		$taxonomy = $this->taxonomy( $field );

		if ( 'post' === $kind && $field['save_terms'] && '' !== $taxonomy ) {
			wp_set_object_terms( (int) $id, $this->ids( $value ), $taxonomy );
		}
	}

	protected function keep_valid( array $ids, $field ) {
		$taxonomy = $this->taxonomy( $field );

		if ( '' === $taxonomy ) {
			return array();
		}

		return array_values( array_filter( $ids, function ( $id ) use ( $taxonomy ) {
			$term = get_term( $id, $taxonomy );

			return $term && ! is_wp_error( $term );
		} ) );
	}

	protected function may_see( $id, $field ) {
		$taxonomy = get_taxonomy( $this->taxonomy( $field ) );

		return $taxonomy && ( $taxonomy->public || current_user_can( $taxonomy->cap->assign_terms ) );
	}

	protected function describe( $id, $field ) {
		$term     = get_term( $id, $this->taxonomy( $field ) );
		$taxonomy = get_taxonomy( $this->taxonomy( $field ) );

		return array(
			'title' => $term && ! is_wp_error( $term ) ? $term->name : '',
			'meta'  => $taxonomy ? $taxonomy->labels->singular_name : '',
		);
	}

	protected function item( $id, $field, $format ) {
		if ( 'object' === $format ) {
			$term = get_term( $id, $this->taxonomy( $field ) );

			return $term && ! is_wp_error( $term ) ? $term : null;
		}

		return (int) $id;
	}

	protected function item_html( $id, $field ) {
		$term = get_term( $id, $this->taxonomy( $field ) );

		if ( ! $term || is_wp_error( $term ) ) {
			return '';
		}

		$link = get_term_link( $term );

		return is_wp_error( $link ) ? esc_html( $term->name ) : '<a href="' . esc_url( $link ) . '">' . esc_html( $term->name ) . '</a>';
	}
}

/**
 * One or several users, optionally limited to some roles.
 */
class ESCF_Field_User extends ESCF_Field_Relation {

	public $type        = 'user';
	public $label       = 'User';
	public $icon        = 'dashicons-admin-users';
	public $description = 'Pick one or more users';

	public function settings() {
		return array( 'roles', 'multiple', 'min', 'max', 'return_format' );
	}

	protected function kind() {
		return 'user';
	}

	protected function scope( $field ) {
		return array( 'roles' => array_values( $field['roles'] ) );
	}

	protected function keep_valid( array $ids, $field ) {
		return array_values( array_filter( $ids, function ( $id ) use ( $field ) {
			$user = get_userdata( $id );

			return $user && ( ! $field['roles'] || array_intersect( $field['roles'], (array) $user->roles ) );
		} ) );
	}

	protected function may_see( $id, $field ) {
		return current_user_can( 'list_users' );
	}

	protected function describe( $id, $field ) {
		$user = get_userdata( $id );

		return array(
			'title' => $user ? $user->display_name : '',
			'meta'  => $user ? $user->user_login : '',
		);
	}

	public function formats() {
		return array(
			'id'     => __( 'User ID', 'easysecure-custom-fields' ),
			'object' => __( 'User object', 'easysecure-custom-fields' ),
			'array'  => __( 'User array', 'easysecure-custom-fields' ),
		);
	}

	protected function item( $id, $field, $format ) {
		$user = get_userdata( $id );

		if ( 'object' === $format ) {
			return $user;
		}

		if ( 'array' === $format && $user ) {
			return array(
				'ID'            => (int) $user->ID,
				'user_login'    => $user->user_login,
				'user_nicename' => $user->user_nicename,
				'display_name'  => $user->display_name,
				'user_email'    => $user->user_email,
				'user_url'      => $user->user_url,
			);
		}

		return (int) $id;
	}

	protected function item_html( $id, $field ) {
		$user = get_userdata( $id );

		return $user ? esc_html( $user->display_name ) : '';
	}
}
