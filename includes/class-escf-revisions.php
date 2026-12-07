<?php
defined( 'ABSPATH' ) || exit;

/**
 * Keeps field values in post revisions.
 *
 * WordPress copies only a post's own columns into a revision. For every post type that keeps
 * revisions, the values of the post's top-level fields are saved on the revision as well, a
 * change to the fields alone makes a revision, restoring a revision puts the values back, and
 * the Revisions screen compares them.
 *
 * Options pages, users and terms have no revisions in WordPress, so they are not covered.
 */
final class ESCF_Revisions {

	const NAMES_KEY = '_escf_rev_names';
	const FRESH     = 15; // Seconds. A revision this young, by the same person, takes the new values instead of a second revision being made.

	/** @var array<int,int> Parent post ID => revision made for it during this request. */
	private static $created = array();

	/** @var bool While true, a revision is made even when the post's own columns did not change. */
	private static $force = false;

	public static function init() {
		add_action( '_wp_put_post_revision', array( __CLASS__, 'note_revision' ), 10, 1 );
		add_action( 'escf/save_post', array( __CLASS__, 'after_save' ), 20, 1 );
		add_action( 'wp_restore_post_revision', array( __CLASS__, 'restore' ), 10, 2 );
		add_filter( 'wp_save_post_revision_post_has_changed', array( __CLASS__, 'force_revision' ) );
		add_filter( '_wp_post_revision_fields', array( __CLASS__, 'diff_fields' ), 10, 2 );
	}

	/* Which fields ----------------------------------------------------------- */

	/**
	 * The top-level fields of the groups that apply to a post, by name.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string,array> Field definitions.
	 */
	public static function fields_for( $post_id ) {
		$ref = ESCF_API::resolve( (int) $post_id );
		$out = array();

		if ( ! $ref ) {
			return $out;
		}

		foreach ( ESCF_API::groups_for( $ref ) as $group ) {
			foreach ( $group['fields'] as $field ) {
				// A name WordPress already uses on posts would be read from the post, not from the revision's meta.
				if ( ESCF_Registry::stores_value( $field ) && ! isset( $out[ $field['name'] ] ) && ! property_exists( 'WP_Post', $field['name'] ) && ! in_array( $field['name'], array( 'ID', 'filter' ), true ) ) {
					$out[ $field['name'] ] = $field;
				}
			}
		}

		/**
		 * The fields whose values are kept in revisions.
		 *
		 * @param array<string,array> $out     Field definitions by name.
		 * @param int                 $post_id Post ID.
		 */
		return (array) apply_filters( 'escf/revision_fields', $out, (int) $post_id );
	}

	private static function enabled( $post_id ) {
		$post = get_post( $post_id );

		return $post && 'revision' !== $post->post_type && wp_revisions_enabled( $post );
	}

	/* Reading and writing snapshots -------------------------------------------- */

	/**
	 * The stored values of some fields on a post or revision. A field with nothing stored is left out.
	 *
	 * @param int      $id    Post or revision ID.
	 * @param string[] $names Field names.
	 * @return array<string,mixed>
	 */
	private static function read( $id, array $names ) {
		$out = array();

		foreach ( $names as $name ) {
			if ( metadata_exists( 'post', $id, $name ) ) {
				$out[ $name ] = get_post_meta( $id, $name, true );
			}
		}

		return $out;
	}

	/**
	 * Saves a snapshot on a revision.
	 *
	 * @param int      $revision_id Revision ID.
	 * @param string[] $names       Field names the snapshot covers.
	 * @param array    $values      Values by name; a name missing from here had nothing stored.
	 */
	private static function write( $revision_id, array $names, array $values ) {
		update_metadata( 'post', $revision_id, self::NAMES_KEY, $names );

		foreach ( $names as $name ) {
			if ( array_key_exists( $name, $values ) ) {
				update_metadata( 'post', $revision_id, $name, wp_slash( $values[ $name ] ) );
			} else {
				delete_metadata( 'post', $revision_id, $name );
			}
		}
	}

	/**
	 * The snapshot on a revision, or null when it has none (made before this plugin, or by another plugin).
	 *
	 * @return array{names: string[], values: array}|null
	 */
	public static function snapshot_of( $revision_id ) {
		$names = get_post_meta( $revision_id, self::NAMES_KEY, true );

		return is_array( $names ) ? array( 'names' => $names, 'values' => self::read( $revision_id, $names ) ) : null;
	}

	/* Making revisions ------------------------------------------------------------ */

	public static function note_revision( $revision_id ) {
		$parent = wp_get_post_parent_id( $revision_id );

		if ( $parent && ! wp_is_post_autosave( $revision_id ) ) {
			self::$created[ (int) $parent ] = (int) $revision_id;
		}
	}

	public static function force_revision( $changed ) {
		return self::$force ? true : $changed;
	}

	/**
	 * Runs after the fields of a post were saved: puts the values on the revision this save made, or, when
	 * only the fields changed, makes a revision for them.
	 *
	 * @param int|string $target Post ID (other kinds of target are ignored).
	 */
	public static function after_save( $target ) {
		if ( ! is_int( $target ) || $target < 1 || ! self::enabled( $target ) ) {
			return;
		}

		$fields = self::fields_for( $target );

		if ( ! $fields ) {
			return;
		}

		$names  = array_keys( $fields );
		$values = self::read( $target, $names );

		// This very save already made a revision: it just needs the values.
		if ( isset( self::$created[ $target ] ) ) {
			self::write( self::$created[ $target ], $names, $values );
			unset( self::$created[ $target ] ); // One revision takes one save's values.

			return;
		}

		$latest = self::latest( $target );

		if ( $latest ) {
			$kept = self::snapshot_of( $latest->ID );

			if ( $kept && $kept['names'] === $names && $kept['values'] == $values ) { // phpcs:ignore Universal.Operators.StrictComparisons -- 1 and "1" are the same stored value.
				return; // Nothing changed since the last revision.
			}

			// The block editor saves the post, then its meta boxes a moment later: both belong to one revision,
			// which has no values yet because the first request made it before the fields were saved.
			if ( (int) $latest->post_author === get_current_user_id() && ( time() - strtotime( $latest->post_modified_gmt . ' UTC' ) ) <= self::FRESH && self::same_content( $latest, get_post( $target ) ) ) {
				self::write( $latest->ID, $names, $values );
				return;
			}
		}

		self::$force = true;
		$new         = wp_save_post_revision( $target );
		self::$force = false;

		unset( self::$created[ $target ] );

		if ( $new && ! is_wp_error( $new ) ) {
			self::write( (int) $new, $names, $values );
		}
	}

	/**
	 * The newest revision of a post, not counting autosaves.
	 *
	 * @return WP_Post|null
	 */
	private static function latest( $post_id ) {
		foreach ( wp_get_post_revisions( $post_id, array( 'order' => 'DESC', 'orderby' => 'ID' ) ) as $revision ) {
			if ( ! wp_is_post_autosave( $revision ) ) {
				return $revision;
			}
		}

		return null;
	}

	private static function same_content( WP_Post $revision, $post ) {
		return $post && $revision->post_title === $post->post_title && $revision->post_content === $post->post_content && $revision->post_excerpt === $post->post_excerpt;
	}

	/* Restoring ------------------------------------------------------------------------ */

	/**
	 * Puts the values kept on a revision back on the post.
	 *
	 * @param int $post_id     Post ID.
	 * @param int $revision_id Revision restored.
	 */
	public static function restore( $post_id, $revision_id ) {
		$kept = self::snapshot_of( $revision_id );

		if ( ! $kept ) {
			return; // A revision from before this plugin kept values: leave the fields as they are.
		}

		$fields = self::fields_for( $post_id );

		foreach ( $kept['names'] as $name ) {
			if ( ! isset( $fields[ $name ] ) ) {
				continue; // The field no longer applies to this post.
			}

			if ( array_key_exists( $name, $kept['values'] ) ) {
				update_post_meta( $post_id, $name, wp_slash( $kept['values'][ $name ] ) );
			} else {
				delete_post_meta( $post_id, $name );
			}

			$type = ESCF_Registry::get_type( $fields[ $name ]['type'] );

			if ( $type && array_key_exists( $name, $kept['values'] ) ) {
				$type->after_save( 'post', (int) $post_id, $kept['values'][ $name ], $fields[ $name ] );
			}
		}

		// Restoring made a revision of the restored post; it should carry the restored values too.
		if ( isset( self::$created[ (int) $post_id ] ) ) {
			self::write( self::$created[ (int) $post_id ], array_keys( $fields ), self::read( $post_id, array_keys( $fields ) ) );
			unset( self::$created[ (int) $post_id ] );
		}
	}

	/* The Revisions screen ------------------------------------------------------------------ */

	/**
	 * Adds the fields to the columns the Revisions screen compares.
	 *
	 * @param array $fields Column => label.
	 * @param mixed $post   The post (or revision) as an array.
	 */
	public static function diff_fields( $fields, $post = null ) {
		$post = is_array( $post ) ? $post : (array) $post;
		$id   = isset( $post['post_type'] ) && 'revision' === $post['post_type'] ? (int) $post['post_parent'] : ( isset( $post['ID'] ) ? (int) $post['ID'] : 0 );

		if ( ! $id || ! is_array( $fields ) ) {
			return $fields;
		}

		foreach ( self::fields_for( $id ) as $name => $field ) {
			if ( ! isset( $fields[ $name ] ) ) {
				$fields[ $name ] = '' !== $field['label'] ? $field['label'] : $name;

				if ( ! has_filter( "_wp_post_revision_field_{$name}", array( __CLASS__, 'show_value' ) ) ) {
					add_filter( "_wp_post_revision_field_{$name}", array( __CLASS__, 'show_value' ), 10, 1 );
				}
			}
		}

		return $fields;
	}

	/**
	 * A stored value as text for the comparison: plain values as they are, lists and rows as indented lines.
	 */
	public static function show_value( $value ) {
		if ( is_array( $value ) ) {
			return (string) wp_json_encode( $value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		}

		return is_scalar( $value ) ? (string) $value : '';
	}
}
