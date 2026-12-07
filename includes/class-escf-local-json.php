<?php
defined( 'ABSPATH' ) || exit;

/**
 * Local JSON: every field group built in the editor is also kept as a file in a private folder inside the uploads
 * folder, so groups can be copied between sites. Files in a theme's escf-json folder are read, never written to.
 *
 * The database stays the working copy. A file that was changed outside the editor (a
 * deploy, a git pull) shows as "sync available" on the Field Groups list until it is
 * imported. Turned off by default; nothing is written until it is switched on under Tools.
 */
final class ESCF_Local_Json {

	const OPTION   = 'escf_local_json';
	const MODIFIED = 'escf_group_modified';
	const MAX_FILE = 1048576; // 1 MB.
	const TOKEN    = 'escf_json_token';

	public static function enabled() {
		$settings = get_option( self::OPTION, array() );

		return is_array( $settings ) && ! empty( $settings['enabled'] );
	}

	public static function set_enabled( $on ) {
		update_option( self::OPTION, array( 'enabled' => (bool) $on ), false );
	}

	/**
	 * The folder files are written to and read from: a folder with a random name inside "easysecure-custom-fields"
	 * in the uploads folder, the place WordPress sets aside for files a plugin makes. The random name means the files
	 * cannot be fetched by guessing a path, even on a server that ignores the .htaccess rule. The folder does not
	 * exist until Local JSON is switched on and a group is saved. Files are only ever written here.
	 *
	 * @param bool $create Make the random name when there is none yet (only when writing).
	 * @return string Absolute path, without a trailing slash.
	 */
	public static function folder( $create = false ) {
		$uploads = wp_upload_dir( null, false );
		$token   = (string) get_option( self::TOKEN, '' );

		if ( '' === $token && $create ) {
			$token = strtolower( wp_generate_password( 20, false, false ) );
			update_option( self::TOKEN, $token, false );
		}

		return untrailingslashit( trailingslashit( $uploads['basedir'] ) . 'easysecure-custom-fields/json-' . ( '' !== $token ? $token : 'none' ) );
	}

	/**
	 * A folder in the active theme. Groups in its files are loaded, never written to.
	 */
	public static function theme_folder() {
		return untrailingslashit( get_stylesheet_directory() . '/escf-json' );
	}

	/**
	 * Keeps the files from being served: an .htaccess rule and an index.php in the plugin's uploads folder.
	 */
	private static function protect() {
		$uploads = wp_upload_dir( null, false );
		$root    = trailingslashit( $uploads['basedir'] ) . 'easysecure-custom-fields';

		if ( ! is_dir( $root ) ) {
			return;
		}

		if ( ! is_file( $root . '/index.php' ) ) {
			file_put_contents( $root . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}

		if ( ! is_file( $root . '/.htaccess' ) ) {
			file_put_contents( $root . '/.htaccess', "# Field group files are read by the plugin, not by visitors.\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
	}

	public static function file_for( $key ) {
		return self::folder() . '/' . ESCF_Registry::clean_key( $key ) . '.json';
	}

	/* Modification times ------------------------------------------------------- */

	public static function modified( $key ) {
		$all = get_option( self::MODIFIED, array() );

		return is_array( $all ) && isset( $all[ $key ] ) ? (int) $all[ $key ] : 0;
	}

	private static function remember( $key, $time ) {
		$all         = get_option( self::MODIFIED, array() );
		$all         = is_array( $all ) ? $all : array();
		$all[ $key ] = (int) $time;

		update_option( self::MODIFIED, $all, false );
	}

	/**
	 * Called by ESCF_Registry after a group is stored. A group saved from the editor is written to
	 * its file; a group that was just imported from a file (a time is given) is not written back.
	 *
	 * @param array    $group    Stored group.
	 * @param int|null $modified Time of the file it came from, or null for a fresh edit.
	 */
	public static function after_save( array $group, $modified = null ) {
		$time = null === $modified ? time() : (int) $modified;

		self::remember( $group['key'], $time );

		if ( null === $modified && self::enabled() ) {
			self::write( $group, $time );
		}
	}

	public static function after_delete( $key ) {
		$all = get_option( self::MODIFIED, array() );

		if ( is_array( $all ) && isset( $all[ $key ] ) ) {
			unset( $all[ $key ] );
			update_option( self::MODIFIED, $all, false );
		}

		if ( self::enabled() && is_file( self::file_for( $key ) ) ) {
			wp_delete_file( self::file_for( $key ) );
		}
	}

	/* Writing ------------------------------------------------------------------- */

	/**
	 * Writes one group to its file.
	 *
	 * @param array    $group Group.
	 * @param int|null $time  Value for "modified"; now when null.
	 * @return true|WP_Error
	 */
	public static function write( array $group, $time = null ) {
		$folder = self::folder( true );

		if ( ! wp_mkdir_p( $folder ) || ! wp_is_writable( $folder ) ) {
			/* translators: %s: folder path */
			return new WP_Error( 'escf_json_folder', sprintf( __( 'The folder %s cannot be written to.', 'easysecure-custom-fields' ), $folder ) );
		}

		if ( ! is_file( $folder . '/index.php' ) ) {
			file_put_contents( $folder . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}

		self::protect();

		$normal = ESCF_Registry::normalize_group( $group );
		$group  = $normal ? ESCF_Php_Export::minimal_group( $normal ) : $group;

		unset( $group['source'] );
		$group['modified'] = null === $time ? self::modified( $group['key'] ) : (int) $time;

		$json = wp_json_encode( $group, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

		if ( false === $json || false === file_put_contents( self::file_for( $group['key'] ), $json . "\n", LOCK_EX ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			return new WP_Error( 'escf_json_write', __( 'The file could not be written.', 'easysecure-custom-fields' ) );
		}

		return true;
	}

	/**
	 * Writes every group built in the editor.
	 *
	 * @return array{written: int, failed: int, message: string}
	 */
	public static function write_all() {
		$written = 0;
		$failed  = 0;
		$message = '';

		foreach ( ESCF_Registry::get_db_groups() as $group ) {
			if ( ! is_array( $group ) || empty( $group['key'] ) ) {
				continue;
			}

			$result = self::write( $group, self::modified( $group['key'] ) ? self::modified( $group['key'] ) : time() );

			if ( is_wp_error( $result ) ) {
				$failed++;
				$message = $result->get_error_message();
			} else {
				$written++;
			}
		}

		return array( 'written' => $written, 'failed' => $failed, 'message' => $message );
	}

	/* Reading and syncing ------------------------------------------------------- */

	/**
	 * Groups found in the JSON folder.
	 *
	 * @return array<string,array{file: string, modified: int, raw: array}> By group key.
	 */
	public static function files() {
		$out   = array();
		$files = glob( self::folder() . '/*.json' );

		foreach ( $files ? $files : array() as $file ) {
			if ( ! is_readable( $file ) || filesize( $file ) > self::MAX_FILE ) {
				continue;
			}

			$data = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions

			if ( ! is_array( $data ) || empty( $data['key'] ) || ! is_string( $data['key'] ) ) {
				continue;
			}

			$key = ESCF_Registry::clean_key( $data['key'] );

			if ( '' === $key ) {
				continue;
			}

			$out[ $key ] = array(
				'file'     => $file,
				'modified' => isset( $data['modified'] ) && is_numeric( $data['modified'] ) ? (int) $data['modified'] : (int) filemtime( $file ),
				'raw'      => $data,
			);
		}

		return $out;
	}

	/**
	 * Which groups a file would change: "new" (not in the editor yet) or "newer" (the file differs and is newer).
	 *
	 * @return array<string,string> Group key => new|newer.
	 */
	public static function pending() {
		if ( ! is_dir( self::folder() ) ) {
			return array();
		}

		$stored  = ESCF_Registry::get_db_groups();
		$current = ESCF_Registry::get_groups( true );
		$out     = array();

		foreach ( self::files() as $key => $info ) {
			if ( isset( $current[ $key ] ) && 'code' === $current[ $key ]['source'] ) {
				continue; // Code always wins; a file cannot change it.
			}

			$file_group = ESCF_Registry::normalize_group( $info['raw'] );

			if ( ! $file_group ) {
				continue;
			}

			if ( ! isset( $stored[ $key ] ) || ! is_array( $stored[ $key ] ) ) {
				$out[ $key ] = 'new';
				continue;
			}

			$db_group = ESCF_Registry::normalize_group( $stored[ $key ] );

			if ( $db_group && $db_group !== $file_group && $info['modified'] > self::modified( $key ) ) {
				$out[ $key ] = 'newer';
			}
		}

		return $out;
	}

	/**
	 * Imports one group from its file into the editor.
	 *
	 * @return bool False when there is no usable file for the key.
	 */
	public static function sync( $key ) {
		$files = self::files();

		if ( ! isset( $files[ $key ] ) ) {
			return false;
		}

		$group = ESCF_Registry::normalize_group( $files[ $key ]['raw'] );

		if ( ! $group ) {
			return false;
		}

		ESCF_Registry::save_db_group( $group, $files[ $key ]['modified'] );

		return true;
	}
}
