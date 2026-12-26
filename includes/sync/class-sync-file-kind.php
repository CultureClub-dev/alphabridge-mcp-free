<?php
/**
 * The type rule of the files of the site (Z8b branch 7, L2; plan Z31): which
 * must-use, language and upload file a run may take over, at one place for
 * the report (by name, AB_MCP_Sync_Decision), the plan of Pro (by name,
 * asked again) and the stage of Pro (by content, with the path of the file
 * staged). It writes nothing.
 *
 * - A must-use file or folder is code that runs on every request: no rule of
 *   its type, released only by its number in accept (runs(); L3).
 * - A language file only by the list of WordPress's own: .mo, .po, .json
 *   and .l10n.php; .l10n.php runs (WordPress includes it), so it is released
 *   only by its number in accept. Any other file in the folder of the
 *   languages, above all another PHP file (WordPress loads
 *   languages/<locale>.php on every request), stays locked
 *   (files:language_type).
 * - A file of the uploads: no extension PHP runs in any part of its name
 *   (x.php.jpg as well, the parts after the first dot each; PHP_EXTENSIONS),
 *   no file of the server (.htaccess and every name beginning with .ht,
 *   .user.ini, php.ini, web.config), and a type the account may upload by its
 *   name (get_allowed_mime_types() of the account, as the media writer asks
 *   it, AB_MCP_Sync_Attachment_Writer); unfiltered_upload lifts nothing. Nor
 *   a type WordPress refuses by the content of every such file (PLAIN), where
 *   this server reads a type by the content.
 *   With the path of the file, its content as well
 *   (wp_check_filetype_and_ext()): a content of another type than its name
 *   is locked (files:code_in_uploads).
 * - A font file of the font library (Z8b branch 8; plan E14, Z32): one name
 *   without a path, with one of the four endings the core allows for fonts
 *   (otf, ttf, woff, woff2; WP_Font_Utils::get_allowed_font_mime_types()),
 *   no part of it an extension PHP runs, no file of the server, else
 *   font:file_type. With the path of the file, the check of the core by its
 *   content with those types (as the REST controller of the font faces
 *   uploads a font), which falls back on the name without the extension
 *   fileinfo, so then nothing passes (font:no_fileinfo); then its first
 *   bytes, the signature of its ending (FONT_SIGNATURES), else
 *   font:file_type. Neither the length nor the table directory of a font is
 *   read (GRENZEN-DATEIEN.md, G-8-2). Never released by accept: a font never
 *   runs. The stage and the plan of Pro ask this place alone.
 *
 * The keys name locks of AB_MCP_Sync_Env::CODE_LOCKS, each with its way.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * The calls of the type rule to the outside: the real ones.
 */
final class AB_MCP_Sync_File_Kind_Calls {

	/**
	 * Whether the check of the core can read the type of a file by its
	 * content (wp_check_filetype_and_ext() asks the extension fileinfo, else
	 * it keeps the type of the name).
	 *
	 * @return bool
	 */
	public function fileinfo() {
		return extension_loaded( 'fileinfo' ) && function_exists( 'finfo_open' );
	}
}

/**
 * Class AB_MCP_Sync_File_Kind
 */
final class AB_MCP_Sync_File_Kind {

	/** The kinds of the files of the site (Z8b branch 7, L1; the font files of branch 8). */
	const KINDS = array( 'mu_plugin', 'language', 'upload', 'font' );

	/**
	 * The first four bytes of a font file by its ending (plan E14, point 3):
	 * woff2 «wOF2» (W3C WOFF 2.0, 3.2), woff «wOFF» (W3C WOFF 1.0, 4), otf
	 * «OTTO», ttf 0x00010000 or «true» (OpenType 1.9.1, Table Directory).
	 */
	const FONT_SIGNATURES = array(
		'woff2' => array( 'wOF2' ),
		'woff'  => array( 'wOFF' ),
		'otf'   => array( 'OTTO' ),
		'ttf'   => array( "\x00\x01\x00\x00", 'true' ),
	);

	/** The calls to the outside (the seam); only the tests put another object here. */
	private static $naht_sync_file_kind = null;

	/**
	 * Extensions PHP runs, each part of a name after its first dot: the list
	 * of the stage of Pro (AB_MCP_Pro_Sync_Code_Stage::PHP_EXTENSIONS) and
	 * those its file tools refuse besides (phtm, phps, phpt).
	 */
	const PHP_EXTENSIONS = array( 'php', 'phtml', 'phtm', 'php3', 'php4', 'php5', 'php6', 'php7', 'php8', 'phps', 'pht', 'phpt', 'phar', 'inc' );

	/** Files of the server by their whole name (besides every name beginning with .ht). */
	const SERVER_FILES = array( '.user.ini', 'php.ini', 'web.config' );

	/** The endings of a language file of WordPress (by the end of its name). */
	const LANGUAGE_ENDINGS = array( '.mo', '.po', '.json', '.l10n.php' );

	/**
	 * The endings of the uploads whose files WordPress reads as plain text and
	 * so refuses, whatever they hold (wp_check_filetype_and_ext()). Not js: it
	 * knows the content of most scripts (GRENZEN-DATEIEN.md).
	 */
	const PLAIN = array( 'css' );

	/** The ending of a language file that runs: WordPress includes it (6.5). */
	const RUNS_ENDING = '.l10n.php';

	/**
	 * Whether a run may take a file of its kind over, by its name (and by its
	 * content where $file names it): null where it may, else the key of the
	 * lock (AB_MCP_Sync_Env::CODE_LOCKS).
	 *
	 * @param string      $kind A kind of KINDS.
	 * @param string      $ref  The path of the unit below the folder of its kind.
	 * @param string|null $file The path of the file to check by its content (the stage), or null.
	 * @return string|null
	 */
	public static function admit( $kind, $ref, $file = null ) {
		$name = strtolower( basename( str_replace( '\\', '/', (string) $ref ) ) );
		if ( 'font' === $kind ) {
			return self::font( (string) $ref, $name, $file );
		}
		if ( 'mu_plugin' === $kind ) {
			return null;
		}
		if ( 'language' === $kind ) {
			$ending = null;
			foreach ( self::LANGUAGE_ENDINGS as $end ) {
				if ( strlen( $name ) > strlen( $end ) && substr( $name, -strlen( $end ) ) === $end ) {
					$ending = $end;
				}
			}
			// .l10n.php ends in .php: only that last part may name PHP.
			$rest = self::RUNS_ENDING === $ending ? substr( $name, 0, -4 ) : $name;
			return null === $ending || self::php_in( $rest ) ? 'files:language_type' : null;
		}
		if ( 'upload' !== $kind ) {
			return 'files:code_in_uploads';
		}
		if ( '' === $name || 0 === strpos( $name, '.ht' ) || in_array( $name, self::SERVER_FILES, true ) || self::php_in( $name ) ) {
			return 'files:code_in_uploads';
		}
		$mimes = get_allowed_mime_types( wp_get_current_user() );
		$type  = wp_check_filetype( $name, $mimes );
		if ( empty( $type['type'] ) || empty( $type['ext'] ) || ( in_array( strtolower( $type['ext'] ), self::PLAIN, true ) && self::calls()->fileinfo() ) ) {
			return 'files:code_in_uploads';
		}
		if ( null !== $file ) {
			$check = wp_check_filetype_and_ext( (string) $file, $name, $mimes );
			if ( ! empty( $check['proper_filename'] ) || empty( $check['type'] ) || empty( $check['ext'] ) ) {
				return 'files:code_in_uploads';
			}
		}
		return null;
	}

	/**
	 * Whether a file of the site is code that runs on this site, so that a
	 * run releases it only by its number in accept (L3): every must-use file
	 * or folder, a language file .l10n.php; no file of the uploads.
	 *
	 * @param string $kind A kind of KINDS.
	 * @param string $ref  The path of the unit below the folder of its kind.
	 * @return bool
	 */
	public static function runs( $kind, $ref ) {
		if ( 'mu_plugin' === $kind ) {
			return true;
		}
		$name = strtolower( basename( str_replace( '\\', '/', (string) $ref ) ) );
		return 'language' === $kind && substr( $name, -strlen( self::RUNS_ENDING ) ) === self::RUNS_ENDING;
	}

	/**
	 * The type rule of a font file (the class comment): null where a run may
	 * take it over, else font:file_type or font:no_fileinfo.
	 *
	 * @param string      $ref  The unit: its name in the folder of the fonts.
	 * @param string      $name Its name in lower case.
	 * @param string|null $file The path of the file to check by its content, or null.
	 * @return string|null
	 */
	private static function font( $ref, $name, $file ) {
		$dot    = strrpos( $name, '.' );
		$ending = false === $dot ? '' : substr( $name, $dot + 1 );
		if ( '' === $ref || false !== strpbrk( $ref, '/\\' ) || ! isset( self::FONT_SIGNATURES[ $ending ] ) || 0 === strpos( $name, '.ht' ) || in_array( $name, self::SERVER_FILES, true ) || self::php_in( $name ) ) {
			return 'font:file_type';
		}
		if ( null === $file ) {
			return null;
		}
		if ( true !== self::calls()->fileinfo() ) {
			return 'font:no_fileinfo';
		}
		if ( ! class_exists( 'WP_Font_Utils' ) ) {
			return 'font:file_type';
		}
		// As the REST controller of the font faces checks an upload: the
		// types of the fonts alone, also as the types this request allows.
		$types = array( 'WP_Font_Utils', 'get_allowed_font_mime_types' );
		add_filter( 'upload_mimes', $types );
		$check = wp_check_filetype_and_ext( (string) $file, $name, WP_Font_Utils::get_allowed_font_mime_types() );
		remove_filter( 'upload_mimes', $types );
		if ( ! empty( $check['proper_filename'] ) || empty( $check['type'] ) || empty( $check['ext'] ) ) {
			return 'font:file_type';
		}
		$handle = @fopen( (string) $file, 'rb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- the first bytes of a local file; one that does not open is locked.
		$head   = false === $handle ? false : fread( $handle, 4 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- as above.
		if ( false !== $handle ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- as above.
		}
		return is_string( $head ) && in_array( $head, self::FONT_SIGNATURES[ $ending ], true ) ? null : 'font:file_type';
	}

	/**
	 * The calls object: the stand-in of a test, else the real calls.
	 *
	 * @return AB_MCP_Sync_File_Kind_Calls
	 */
	private static function calls() {
		return self::$naht_sync_file_kind ?? new AB_MCP_Sync_File_Kind_Calls();
	}

	/**
	 * Back to the real calls.
	 */
	public static function forget() {
		self::$naht_sync_file_kind = null;
	}

	/**
	 * Whether a part of a name after its first dot is an extension PHP runs
	 * (trailing dots and spaces of a part left out: "x.php." and "x.php ").
	 *
	 * @param string $name A name in lower case.
	 * @return bool
	 */
	private static function php_in( $name ) {
		$parts = explode( '.', $name );
		array_shift( $parts );
		foreach ( $parts as $part ) {
			if ( in_array( rtrim( $part, ". \t" ), self::PHP_EXTENSIONS, true ) ) {
				return true;
			}
		}
		return false;
	}
}
