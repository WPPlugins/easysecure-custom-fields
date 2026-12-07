<?php
defined( 'ABSPATH' ) || exit;

/**
 * Turns field groups and options pages into PHP that registers them, so they can live in a
 * theme or plugin. Settings that equal their defaults are left out, to keep the code short.
 */
final class ESCF_Php_Export {

	/**
	 * A whole file: field groups and options pages registered on "init".
	 *
	 * @param array[] $groups Normalised field groups (not expanded).
	 * @param array[] $pages  Options pages: slug, title, menu_title, capability, parent, icon, position.
	 * @return string PHP source.
	 */
	public static function file( array $groups, array $pages = array() ) {
		$body = '';

		foreach ( $pages as $page ) {
			$body .= "\t\tescf_register_options_page( " . self::value( self::minimal_page( $page ), 2 ) . " );\n\n";
		}

		foreach ( $groups as $group ) {
			$body .= "\t\tescf_register_field_group( " . self::group_literal( $group, 2 ) . " );\n\n";
		}

		$head  = "<?php\n";
		$head .= '/**' . "\n";
		/* translators: 1: plugin version, 2: date */
		$head .= ' * ' . sprintf( 'Field groups exported from EasySecure Custom Fields %1$s on %2$s.', ESCF_VERSION, gmdate( 'Y-m-d' ) ) . "\n";
		$head .= " * Put this in a theme's functions.php or in a plugin. Anything registered in code\n";
		$head .= " * is read-only in the admin and wins over a group saved there with the same key.\n";
		$head .= " */\n\n";

		return $head . "add_action(\n\t'init',\n\tfunction () {\n" . rtrim( $body ) . "\n\t}\n);\n";
	}

	/**
	 * The array literal for one group, ready for eval( 'return ...;' ).
	 *
	 * @param array $group Normalised group.
	 * @param int   $depth Indent depth of the line it starts on.
	 */
	public static function group_literal( array $group, $depth = 0 ) {
		return self::value( self::minimal_group( $group ), $depth );
	}

	/* Trimming ---------------------------------------------------------------- */

	/**
	 * A group with every setting that equals its default left out. Registering it again gives the same group.
	 *
	 * @param array $group Normalised group.
	 * @return array
	 */
	public static function minimal_group( array $group ) {
		$defaults = ESCF_Registry::normalize_group(
			array(
				'key'    => 'x',
				'fields' => array( array( 'name' => 'x', 'type' => 'text' ) ),
			)
		);

		$out = array(
			'key'   => $group['key'],
			'title' => $group['title'],
		);

		foreach ( array( 'position', 'priority', 'show_in_rest', 'active', 'menu_order', 'description', 'style', 'label_placement', 'instruction_placement', 'hide_on_screen' ) as $key ) {
			if ( array_key_exists( $key, $group ) && $group[ $key ] !== $defaults[ $key ] ) {
				$out[ $key ] = $group[ $key ];
			}
		}

		$out['location'] = $group['location'];
		$out['fields']   = array_map( array( __CLASS__, 'minimal_field' ), $group['fields'] );

		return $out;
	}

	private static function minimal_field( array $field ) {
		$defaults = ESCF_Registry::normalize_field( array( 'name' => $field['name'], 'type' => $field['type'] ) );
		$out      = array();

		foreach ( $field as $key => $value ) {
			if ( in_array( $key, array( 'name', 'type', 'label' ), true ) ) {
				$out[ $key ] = $value;
			} elseif ( 'sub_fields' === $key ) {
				if ( $value ) {
					$out[ $key ] = array_map( array( __CLASS__, 'minimal_field' ), $value );
				}
			} elseif ( 'layouts' === $key ) {
				if ( $value ) {
					$out[ $key ] = array_map( array( __CLASS__, 'minimal_layout' ), $value );
				}
			} elseif ( ! array_key_exists( $key, $defaults ) || $value !== $defaults[ $key ] ) {
				$out[ $key ] = $value;
			}
		}

		// Name, type and label first, as a person would write them.
		return array_merge( array_intersect_key( $out, array_flip( array( 'name', 'label', 'type' ) ) ), array_diff_key( $out, array_flip( array( 'name', 'label', 'type' ) ) ) );
	}

	private static function minimal_layout( array $layout ) {
		$out = array( 'key' => $layout['key'], 'label' => $layout['label'] );

		foreach ( array( 'display', 'min', 'max' ) as $key ) {
			if ( ! empty( $layout[ $key ] ) ) {
				$out[ $key ] = $layout[ $key ];
			}
		}

		$out['sub_fields'] = array_map( array( __CLASS__, 'minimal_field' ), $layout['sub_fields'] );

		return $out;
	}

	private static function minimal_page( array $page ) {
		$out = array( 'slug' => $page['slug'], 'title' => $page['title'] );

		if ( isset( $page['menu_title'] ) && '' !== $page['menu_title'] && $page['menu_title'] !== $page['title'] ) {
			$out['menu_title'] = $page['menu_title'];
		}

		foreach ( array( 'capability' => 'manage_options', 'parent' => '', 'icon' => 'dashicons-admin-generic' ) as $key => $default ) {
			if ( isset( $page[ $key ] ) && $page[ $key ] !== $default ) {
				$out[ $key ] = $page[ $key ];
			}
		}

		if ( isset( $page['position'] ) && null !== $page['position'] && '' !== $page['position'] ) {
			$out['position'] = (int) $page['position'];
		}

		return $out;
	}

	/* Printing -------------------------------------------------------------------- */

	/**
	 * Prints a value as PHP, in WordPress style: tabs, array( ... ), single quotes.
	 *
	 * @param mixed $value Scalar or array.
	 * @param int   $depth Indent depth of the line the value starts on.
	 */
	public static function value( $value, $depth = 0 ) {
		if ( is_array( $value ) ) {
			return self::array_code( $value, $depth );
		}

		if ( is_bool( $value ) ) {
			return $value ? 'true' : 'false';
		}

		if ( null === $value ) {
			return 'null';
		}

		if ( is_int( $value ) ) {
			return (string) $value;
		}

		if ( is_float( $value ) ) {
			return var_export( $value, true ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
		}

		return "'" . str_replace( array( '\\', "'" ), array( '\\\\', "\\'" ), (string) $value ) . "'";
	}

	private static function array_code( array $items, $depth ) {
		if ( ! $items ) {
			return 'array()';
		}

		$is_list = array_keys( $items ) === range( 0, count( $items ) - 1 );

		// Short lists of plain values stay on one line.
		if ( $is_list && ! array_filter( $items, 'is_array' ) ) {
			$inline = 'array( ' . implode( ', ', array_map( array( __CLASS__, 'value' ), $items ) ) . ' )';

			if ( strlen( $inline ) <= 90 ) {
				return $inline;
			}
		}

		$pad  = str_repeat( "\t", $depth + 1 );
		$code = "array(\n";

		foreach ( $items as $key => $item ) {
			$code .= $pad . ( $is_list ? '' : self::value( $key ) . ' => ' ) . self::value( $item, $depth + 1 ) . ",\n";
		}

		return $code . str_repeat( "\t", $depth ) . ')';
	}
}
