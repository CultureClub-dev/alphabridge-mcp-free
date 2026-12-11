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
 *   it, AB_MCP_Sync_Attachment_Writer); unfiltered_upload lifts nothing.
 *   With the path of the file, its content as well
 *   (wp_check_filetype_and_ext()): a content of another type than its name
 *   is locked (files:code_in_uploads).
 *
 * The keys name locks of AB_MCP_Sync_Env::CODE_LOCKS, each with its way.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AB_MCP_Sync_File_Kind
 */
final class AB_MCP_Sync_File_Kind {

	/** The kinds of the files of the site (Z8b branch 7, L1). */
	const KINDS = array( 'mu_plugin', 'language', 'upload' );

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
		if ( empty( $type['type'] ) || empty( $type['ext'] ) ) {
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
