<?php
/**
 * The stage of a unit of code on the production site (Z8b branch 4; plan
 * E3, E11, 3.1 Z4 to Z6): a plugin or theme of the staging site, built
 * before anything is swapped, put into the area stage of the protected
 * store, checked, and only then «ready» for the swap (branch 5,
 * AB_MCP_Pro_Sync_Code_Swap::prepare() in Pro). Nothing of the site changes here.
 *
 * THE SIGNED MANIFEST (signed()): the unit as the staging site read it, from
 * the packages of its environment that the report of this site compared
 * (AB_MCP_Sync_Report::environment(): each package checked again against
 * its signature, AB_MCP_Sync_Import::taken()): its line and the lines of
 * its files (path, size, SHA-256), its version and the host its head names
 * for updates (update_uri, D1). The integrity of a stage hangs on it, never
 * on the source (E3).
 *
 * THE SOURCE (stage()): a unit live has bytewise needs none. Else
 *  (a) wordpress.org in the exact version (from_org(), the one place of Z5):
 *      only for a plugin or theme whose head names no other host for its
 *      updates (an unknown host counts as another), over https from
 *      downloads.wordpress.org at the exact address, through AB_MCP_Outbound,
 *      no redirect, at most ORG_MAX bytes, unpacked with unzip_file() of the
 *      core in a building folder of the store (the file system method
 *      direct), and taken only where its manifest is the signed one;
 *  (b) packages of code of the staging site (AB_MCP_Pro_Sync_Code_Package in Pro),
 *      with only the files whose SHA-256 the live unit lacks (need()): the
 *      rest is copied from the live unit, every file checked against the
 *      signed manifest, the whole only where its manifest is the signed one.
 * The unit is built in one call in a building folder of the store
 * (AB_MCP_Protected_Store::build_dir(); D4) and then goes into the area
 * stage through put_tree() (one call; the measurement of 13.11.2026 on a
 * hosted server, GRENZEN-CODE.md G-3-8), in a group bound to the run.
 *
 * THE CHECK (complete(), the one place of Z6 and of «ready»; E11): over as
 * many calls as it takes, each within CHECK_BUDGET seconds, its progress in
 * the state of the stage (state files in the group, the row stage.state):
 * the tree read back with its hash and that hash the signed one (Z4, the
 * early refusal; the swap checks it again); every PHP file the stage brings
 * new or changed (PHP_EXTENSIONS) through the parser of the PHP of this site
 * (parse_check(), a port of Pro's, without its filters): failed is
 * code:syntax with file and line, unavailable (no tokenizer) is
 * code:syntax_unavailable, skipped (over PARSE_MAX_BYTES, or too little
 * memory, both by the size the manifest names before a byte of the file is
 * read) is code:syntax_unchecked (E11 allows a skip only where the same
 * bytes ran on the staging site, which nothing proves here: D6); where this
 * host has a PHP command line of the same version, php -l
 * (compile_check(), a port of Pro's): failed is code:syntax, unavailable
 * gives no result and is named; then Requires PHP and Requires at least of
 * the heads of the new version against this site (code:requirements). Only
 * complete() writes the state ready.
 *
 * THE CALLS TO THE OUTSIDE (plan 8.3, branch 4: the download, unzip_file(),
 * the pieces of packages and their state, the tokenizer, the PHP command
 * line, the files of a building) go through AB_MCP_Sync_Code_Stage_Calls,
 * held by the seam of this class; only the tests put another object there.
 * No filter and no option reaches it.
 *
 * Messages are in gettext, in the language of the site; their translations
 * come with text/z8b. Codes stay as the tools name them.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/class-outbound.php';

/**
 * The calls of the stage to the outside: the real ones.
 */
final class AB_MCP_Sync_Code_Stage_Calls {

	/**
	 * GET an address through AB_MCP_Outbound (the addresses of its host
	 * checked and the connection tied to them).
	 *
	 * @param string $url  Address.
	 * @param array  $args Arguments.
	 * @return array|WP_Error
	 */
	public function get( $url, array $args ) {
		return AB_MCP_Outbound::get( $url, $args );
	}
}

/**
 * Class AB_MCP_Sync_Code_Stage
 */
final class AB_MCP_Sync_Code_Stage {

	/**
	 * Bytes of a package of wordpress.org at most (proposal of branch 4,
	 * checked by Codex): 64 MiB, the bytes of a package of the takeover
	 * (AB_MCP_Sync_Manifest::MAX_BYTES). The largest of the ten common
	 * packages measured on 13.11.2026 is Jetpack 16.4 with 33'067'984 bytes,
	 * about half of it.
	 */
	const ORG_MAX = 67108864;

	/** Seconds the download may take. */
	const ORG_TIMEOUT = 30;

	/** The hosts and the address of the packages of wordpress.org. */
	const ORG_URL = 'https://downloads.wordpress.org/';

	/** A version as wordpress.org names the ZIP of it (as AB_MCP_Update_Guard::previous_package()). */
	const ORG_VERSION = '/^[0-9A-Za-z._-]{1,64}\z/';

	/** A slug of wordpress.org. */
	const ORG_SLUG = '/^[a-z0-9-]{1,191}\z/';

	/** The calls to the outside (the seam); only the tests put another object here. */
	private static $naht_sync_code_stage = null;

	/**
	 * The calls object: the stand-in of a test, else the real calls.
	 *
	 * @return AB_MCP_Sync_Code_Stage_Calls
	 */
	private static function calls() {
		return self::$naht_sync_code_stage ?? new AB_MCP_Sync_Code_Stage_Calls();
	}

	/**
	 * Back to the real calls.
	 */
	public static function forget() {
		self::$naht_sync_code_stage = null;
	}

	/**
	 * The shared downloader of a ZIP (D2; from_org() and the version of
	 * wp_install_plugin and wp_install_theme): only an https address, through
	 * AB_MCP_Outbound, no redirect, into $to; refused where the answer is not
	 * 200, holds more than $max bytes (it reads $max + 1 and refuses more
	 * than $max: V2), is empty or is no ZIP.
	 *
	 * @param string $url Address (https).
	 * @param string $to  The file to write.
	 * @param int    $max Bytes at most.
	 * @return true|WP_Error
	 */
	public static function fetch_zip( $url, $to, $max ) {
		if ( ! is_string( $url ) || ! is_string( $to ) || 0 !== strpos( $url, 'https://' ) || ! is_int( $max ) || $max < 1 ) {
			return self::refusal( 'code:org_address', __( 'A package is fetched only over https, with a limit of its size.', 'alphabridge-mcp' ) );
		}
		$answer = self::calls()->get(
			$url,
			array(
				'timeout'             => self::ORG_TIMEOUT,
				'redirection'         => 0,
				'stream'              => true,
				'filename'            => $to,
				'limit_response_size' => $max + 1,
			)
		);
		if ( is_wp_error( $answer ) ) {
			/* translators: %s: why the download failed. */
			return self::refusal( 'code:org_fetch', sprintf( __( 'The package could not be fetched from wordpress.org (%s). Try again later. If the connection is the reason, it works once this server reaches downloads.wordpress.org over https.', 'alphabridge-mcp' ), $answer->get_error_message() ) );
		}
		$status = wp_remote_retrieve_response_code( $answer );
		if ( 200 !== $status ) {
			/* translators: %s: HTTP status. */
			return self::refusal( 'code:org_fetch', sprintf( __( 'wordpress.org answered %s for the package in this version (it does not keep it, or it redirects). Use a version that wordpress.org keeps for this plugin or theme.', 'alphabridge-mcp' ), is_scalar( $status ) ? (string) $status : '?' ), array( 'status' => $status ) );
		}
		clearstatcache( true, $to );
		$size = @filesize( $to ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- no file is answered.
		if ( ! is_int( $size ) || $size < 1 || $size > $max ) {
			/* translators: %d: the most bytes a package may have. */
			return self::refusal( 'code:org_too_large', sprintf( __( 'The package is empty or larger than %d bytes, so it is not used. Update the plugin or theme by hand in wp-admin.', 'alphabridge-mcp' ), $max ), array( 'max' => $max ) );
		}
		$head = @file_get_contents( $to, false, null, 0, 4 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the magic bytes.
		if ( "PK\x03\x04" !== $head && "PK\x05\x06" !== $head ) {
			return self::refusal( 'code:org_fetch', __( 'The answer is no ZIP archive, so it is not used. Try again later; if it happens again, install or update the plugin or theme by hand in wp-admin.', 'alphabridge-mcp' ) );
		}
		return true;
	}

	/**
	 * @param string $code    Code.
	 * @param string $message Why, with the way.
	 * @param array  $data    More.
	 * @return WP_Error
	 */
	private static function refusal( $code, $message, array $data = array() ) {
		return new WP_Error( $code, $message, $data );
	}
}
