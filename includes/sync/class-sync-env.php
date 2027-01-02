<?php
/**
 * The environment of a site for the report (Z8, decision 14 of the plan of
 * 01.11.2026, «Lesende Bestandsaufnahme der übrigen Arten»; branch 7): what
 * the takeover does not read as objects, read on both sides and compared by
 * what is known of it, never by its contents.
 *
 * WHAT IS READ, one line each (LINES says the fields of each):
 *
 *  - core: the version of WordPress, the language of the site (the stored
 *    row of WPLANG, past the filter of get_locale());
 *  - core_files (Z8b, E18): the core files of this site checked against the
 *    checksums of api.wordpress.org for its version and language
 *    (AB_MCP_Sync_Core_Compare): how many were checked, differ, are missing,
 *    or why not compared;
 *  - the units of code and files (Z8b, E1; UNITS, each a kind of line): a
 *    folder or a plugin of one file under the folder of the plugins
 *    (plugin), a folder of the standard root of the themes (theme), a file
 *    or folder at the top of the must-use folder (mu_plugin; the loader of
 *    AlphaBridge is group U), a language file (language), a file of the
 *    fonts (font), a file of the uploads at their top level or under a year
 *    folder outside the file lists of the attachments (upload). Each is read
 *    whole by AB_MCP_Sync_File_Manifest::unit() (every file by its path,
 *    size and SHA-256, the hash of the unit over them and its form, file or
 *    folder, ab-files/1), with its version and main files and which of them
 *    run (a plugin), its version (a theme), whether it is AlphaBridge itself
 *    (own, E12: shown, never taken over, not hashed); the files of a folder
 *    follow in lines of their own (entries, PER_LINE files a line). A theme
 *    of a further root of themes (register_theme_directory()) is locked
 *    (code:theme_root), not read (theme_root, E2);
 *  - theme_choice: which theme runs (the stored rows of stylesheet and
 *    template), a unit of its own (E2);
 *  - dropin: each drop-in of a single site (DROPINS) that is there, with its
 *    SHA-256 and size;
 *  - host (group U of the concept): the versions of PHP and of the database,
 *    whether an external object cache runs, the WordPress block of the
 *    .htaccess by its SHA-256, the must-use loader of AlphaBridge by its
 *    SHA-256, and the constants of CONSTANTS, none of which holds a secret
 *    (never a value of a key, a salt, a password or of the access to the
 *    database: NEVER, and no name AB_MCP_Redactor redacts, the names of the
 *    filter ab_mcp_redact_keys included; a constant of the staging site
 *    this site does not show with its value not shown, held_here());
 *  - table: each table with the prefix of the site that neither the core
 *    nor the takeover covers (the tables of $wpdb and of AB_MCP_Sync_Schema),
 *    by its name without the prefix, with its rows (COUNT) and the SHA-256 of
 *    SHOW CREATE TABLE with AUTO_INCREMENT and the prefix of the names of
 *    tables and constraints taken out, never of a column or an index
 *    (schema()); tables
 *    (one line) says whether the list was read whole. Nothing else of a
 *    table is read;
 *  - files: the root of ROOTS, counted and summed (files, bytes), never
 *    read: uploads, what of them is no unit (since Z8b limit 12 the caches
 *    of builders, UPLOAD_CACHES, and what WooCommerce writes there by
 *    itself, UPLOAD_FILES too; the files of the attachments counted
 *    apart; fonts and the folders of AlphaBridge left out). A link is not
 *    followed and counted as skipped; a folder that cannot be read makes its
 *    root incomplete (fail closed).
 *
 * Left out of the units (E1), as no unit: the .user.ini of the top of the
 * uploads (its .htaccess a unit since Z8b limit 12, a file of the server
 * that guards, GUARDS), the fonts (a root of their own), the folders of
 * AlphaBridge in the uploads (the store, undo), the caches of builders and
 * what WooCommerce writes there by itself (UPLOAD_CACHES, UPLOAD_FILES,
 * counted in the root); everything else under a root
 * of units is a unit or in one, with no list of names left out within a
 * unit.
 *
 * IN PARTS. read() goes on from a state within a budget of seconds and lines:
 * the lines of the site at once, then the check of the core, the tables one
 * by one, the units of each kind one by one (each whole within one call:
 * a unit that does not end in time is read anew by the next call, and is too
 * large only where it had a whole call, UNIT_BUDGET), then the root file by
 * file, in one order (order(): the folders of a root depth first, the names
 * of a folder by strcmp()), so the next call goes on after the last unit or
 * path it read. Each part begins with a line page (walk: one random id
 * for all parts of one reading, seq, last, files: the format of the
 * manifests), by which the production site holds the packages of the
 * staging site to one whole series.
 *
 * NAMES. A name of the site (a plugin, a theme, a must-use plugin, a
 * table: NAMED) goes, whole, through the check the import runs over the
 * names of a line of the inventory (held(): a field of a credential written
 * into it, or the name of one right before = or :, whatever follows, also
 * encoded, by the rules of the site with ab_mcp_redact_keys); one it holds
 * is in a line by its SHA-256 only, with why (held), and so is a name that
 * is no text a line holds (no UTF-8, a control character, longer than
 * MAX_TEXT). A name the staging site holds
 * is held in the lines of this site as well before the report stores them
 * (held_names(), held_there()). The place a part ends at (the state: the
 * cursor of wp_site_export, a part of a report) holds no name and no part
 * of one: the SHA-256 of each folder its path goes through and of the whole
 * path (place()), by which the next part finds it again among the names
 * where it lies (found()); one gone since leaves its root not counted to its
 * end, the tables not read whole (Codex, round 2 of branch 7, A1).
 *
 * WHAT IT SAYS (compare()): an entry per line of either side. A unit (and
 * the theme that runs) is decided by AB_MCP_Sync_Decision::unit_item() from
 * its lines and its pair: equal, differs with the paths, only on one side,
 * not compared, the states of a pair by its parts (E2), code:live_changed;
 * a drop-in is equal or differs by its SHA-256; the core files equal where
 * both sides are as shipped, else they differ by how many files; a value of
 * group U, the version of WordPress and the language show both values,
 * same_value where they are the same (what lies behind a value is not
 * compared), else differs; what is only counted or summed (tables with the
 * same rows and schema, the root with the same count and size) is
 * «counted, contents not compared», with the stage of the comparison of
 * their contents, never equal. Nothing of it is taken over in this version:
 * code, files and tables are locked with their reason and stage (LOCKS),
 * group U, the drop-ins and the core are changed at the host (action host,
 * whatever the result). What could not be read is not compared, with why
 * (fail closed). No hash and no value of a file in an entry; a held name by
 * its SHA-256 with held.
 *
 * Refusals and errors are gettext texts in the language of the site, each
 * naming the way; codes, states, kinds and parameters stay as the tools
 * name them. The words of the report (reasons of a lock, the why of a
 * decision, the words of the environment) stay English: they are compared
 * across the two sites and go into the hashes of the report and the plan.
 *
 * THE CALLS TO THE OUTSIDE of the series (plan 8.3, branch 2: the rows of
 * the options the lines take, the file lists of the attachments) go through
 * AB_MCP_Sync_Env_Calls, held by the seam of this class; only the tests put
 * another object there. No filter and no option reaches it. The files of
 * the units go through the seam of AB_MCP_Sync_File_Manifest, the
 * checksums of the core through that of AB_MCP_Sync_Core_Compare.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-sync-rows.php';
require_once __DIR__ . '/class-sync-canon.php';
require_once __DIR__ . '/class-sync-media.php';
require_once __DIR__ . '/class-sync-deadline.php';
require_once __DIR__ . '/class-sync-step.php';
require_once __DIR__ . '/class-sync-schema.php';
require_once __DIR__ . '/class-sync-exclusions.php';
require_once __DIR__ . '/class-sync-manifest.php';
require_once __DIR__ . '/class-sync-credentials.php';
require_once __DIR__ . '/class-sync-net.php';
require_once __DIR__ . '/class-sync-file-manifest.php';
require_once __DIR__ . '/class-sync-core-compare.php';
require_once dirname( __DIR__ ) . '/class-redactor.php';
require_once dirname( __DIR__ ) . '/class-store-inputs.php';

/**
 * The calls of the series of the environment to the rows of the site: the
 * real ones.
 */
final class AB_MCP_Sync_Env_Calls {

	/**
	 * A stored option row as it is, past every filter.
	 *
	 * @param string $name Option.
	 * @return array|false|null The row; false where there is none; null where it cannot be read.
	 */
	public function option( $name ) {
		return AB_MCP_Sync_Rows::option( (string) $name );
	}

	/**
	 * A page of the paths the file lists of the attachments name.
	 *
	 * @param int|null $after The attachment the page before ended with.
	 * @param int      $limit Attachments at most.
	 * @return array|null AB_MCP_Sync_Media::reverse().
	 */
	public function attached( $after, $limit ) {
		return AB_MCP_Sync_Media::reverse( $after, $limit );
	}

	/**
	 * The first bytes of a file, as get_file_data() reads them for its head.
	 *
	 * @param string $path File.
	 * @param int    $max  Bytes at most.
	 * @return string|false
	 */
	public function head_text( $path, $max ) {
		return @file_get_contents( $path, false, null, 0, $max ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the head of a local file.
	}
}

/**
 * Class AB_MCP_Sync_Env
 */
final class AB_MCP_Sync_Env {

	/** The calls to the rows of the site (the seam); only the tests put another object here. */
	private static $naht_sync_env = null;

	/**
	 * The calls object: the stand-in of a test, else the real calls.
	 *
	 * @return AB_MCP_Sync_Env_Calls
	 */
	private static function calls() {
		return self::$naht_sync_env ?? new AB_MCP_Sync_Env_Calls();
	}

	/**
	 * Back to the real calls.
	 */
	public static function forget() {
		self::$naht_sync_env = null;
	}

	/** The steps of a reading, in order. */
	const STEPS = array( 'site', 'core', 'tables', 'plugin', 'theme', 'theme_root', 'mu_plugin', 'language', 'font', 'upload', 'attached', 'uploads' );

	/** The roots of files, counted and summed. */
	const ROOTS = array( 'uploads' );

	/** The kinds of units (E1), each a kind of line and the kind of its pair. */
	const UNITS = array( 'plugin', 'theme', 'mu_plugin', 'language', 'font', 'upload' );

	/**
	 * What the state a staging copy begins from holds (began()), in order. The
	 * loose files of the uploads come last: a site may have many of them, and
	 * what was read before stays where they do not come to their end.
	 */
	const BEGAN = array( 'plugin', 'theme', 'language', 'theme_choice', 'font', 'upload' );

	/** The fields of the line of a unit. */
	const UNIT = array(
		'active'   => 'list?',
		'bytes'    => 'count',
		'complete' => 'bool',
		'files'    => 'count',
		'form'     => 'text',
		'hash'     => 'hash?',
		'lock'     => 'text?',
		'mains'    => 'list?',
		'mtime'    => 'count?',
		'own'      => 'bool',
		'sha256'   => 'hash?',
		'version'  => 'text?',
		'cause'    => 'text?',
		'update_uri' => 'text?',
		'requires' => 'list?',
	);

	/**
	 * The fields of the line of a unit a version before may lack (shaped()):
	 * update_uri before Z8b branch 4, requires before Z8b limit 6. A line
	 * without one is taken, the field not known (null).
	 */
	const UNIT_LATER = array( 'update_uri', 'requires' );

	/**
	 * The hosts of «Update URI» that name wordpress.org (the header of a
	 * plugin or theme the directory serves names w.org/plugin/<slug> or
	 * https://wordpress.org/plugins/<slug>/); any other host names another
	 * source of updates (Z8b branch 4, D1: no package from wordpress.org).
	 */
	const WPORG_HOSTS = array( 'wordpress.org', 'www.wordpress.org', 'w.org' );

	/** The forms of a unit: a folder, a file, what is neither (locked), AlphaBridge itself, a root not read. */
	const FORMS = array( 'folder', 'file', 'other', 'own', 'root' );

	/** Why a unit was not read whole (AB_MCP_Sync_File_Manifest::WHY and the root). */
	const UNIT_WHY = array( 'unreadable', 'changed', 'too_large', 'too_many', 'link', 'vcs', 'nonfile', 'theme_root', 'too_many_lines', 'unknown', 'by_code', 'not_a_folder', 'attachments_unreadable', 'attachments_too_many', 'moved' );

	/** Files of a unit in one line of entries at most. */
	const PER_LINE = 500;

	/**
	 * Seconds the first unit (and the check of the core) of a call has at
	 * least, past the budget of the call: as much as a call of wp_site_diff
	 * has for its work (AB_MCP_Sync_Inventory::BUDGET less
	 * AB_MCP_Sync_Proposal::RESERVE). A unit that does not end in them is too
	 * large for the hash of one call (F38).
	 */
	const UNIT_BUDGET = 45;

	/** Names at the top of the uploads that are no unit (E1); a file of the server of GUARDS among them is a unit all the same since Z8b limit 12 (upload_pick()). */
	const UPLOADS_TOP = array( '.htaccess', '.user.ini' );

	/**
	 * The fields of each kind of line besides env and ref, with their types:
	 * text (any text), text? (or null), bool, bool?, count (a whole number
	 * from 0), count?, hash? (64 hex or null), hex32, scalar? (text, whole
	 * number, bool or null), list? (a list of texts, or null), unit_keys (a
	 * list of AB_MCP_Sync_Gone::unit_key()), entries (a
	 * list of files: path, size, SHA-256, mtime).
	 */
	const LINES = array(
		'page'       => array(
			'files' => 'text',
			'gone'  => 'unit_keys',
			'last'  => 'bool',
			'seq'   => 'count',
			'walk'  => 'hex32',
		),
		'core'       => array( 'value' => 'text?' ),
		'core_files' => array(
			'cause'    => 'text?',
			'checked'  => 'count',
			'complete' => 'bool',
			'differs'  => 'count',
			'missing'  => 'count',
		),
		'plugin'     => self::UNIT,
		'theme'      => self::UNIT,
		'mu_plugin'  => self::UNIT,
		'language'   => self::UNIT,
		'font'       => self::UNIT,
		'upload'     => self::UNIT,
		'entries'    => array(
			'entries' => 'entries',
			'seq'     => 'count',
			'unit'    => 'text',
		),
		'theme_choice' => array(
			'stylesheet' => 'text?',
			'template'   => 'text?',
		),
		'dropin'    => array(
			'bytes'  => 'count?',
			'sha256' => 'hash?',
		),
		'host'      => array(
			'defined' => 'bool',
			'value'   => 'scalar?',
		),
		'table'     => array(
			'rows'   => 'count?',
			'schema' => 'hash?',
		),
		'tables'    => array(
			'complete' => 'bool',
			'count'    => 'count',
		),
		'files'     => array(
			'attached' => 'count',
			'bytes'    => 'count',
			'complete' => 'bool',
			'files'    => 'count',
			'guards'   => 'count',
			'skipped'  => 'count',
			'why'      => 'text?',
		),
		// The file lists of the attachments by folder (attached_line(); Z8b
		// branch 7, M2): each the SHA-256 of the folder, a colon, the SHA-256
		// of its paths; unsure the SHA-256 of each folder whose list holds a
		// path that does not map safely under the uploads (not complete).
		'attached'  => array(
			'cause'    => 'text?',
			'complete' => 'bool',
			'groups'   => 'list?',
			'unsure'   => 'list?',
		),
	);

	/** The refs of core. */
	const CORE = array( 'wordpress', 'locale' );

	/**
	 * The kinds of lines whose ref is a name of the site (a file, a folder,
	 * a table): checked for a credential (held()), held by its SHA-256 then.
	 */
	const NAMED = array( 'plugin', 'theme', 'mu_plugin', 'language', 'font', 'upload', 'table' );

	/**
	 * Why a name is held (held(); the codes of AB_MCP_Sync_Import for a name
	 * of a line): a field of a credential is written into it, or it does not
	 * read to its end, so nothing says what it holds.
	 */
	const HELD = array( 'credential_field', 'unreadable_name' );

	/** The form of a name held or too long for a line: its SHA-256. */
	const HASHED = '/^sha256:[0-9a-f]{64}\z/';

	/** The refs of group U besides the constants. */
	const HOST = array( 'php', 'database', 'object_cache', 'htaccess', 'mu_loader' );

	/** The drop-ins of a single site (_get_dropins() of WordPress 7.1.3). */
	const DROPINS = array( 'advanced-cache.php', 'db.php', 'db-error.php', 'install.php', 'maintenance.php', 'object-cache.php', 'php-error.php', 'fatal-error-handler.php' );

	/** The must-use loader of AlphaBridge (AB_MCP_Preview_Protection::LOADER_FILE): group U, not a must-use plugin. */
	const LOADER = 'alphabridge-preview-protection.php';

	/**
	 * The constants group U shows: how the site runs, none a secret. A
	 * text that is not a short plain word (a path, an address) is shown by
	 * its SHA-256 only, so both sides compare without showing it.
	 */
	const CONSTANTS = array( 'WP_DEBUG', 'WP_DEBUG_LOG', 'WP_DEBUG_DISPLAY', 'SCRIPT_DEBUG', 'SAVEQUERIES', 'WP_CACHE', 'CONCATENATE_SCRIPTS', 'COMPRESS_SCRIPTS', 'COMPRESS_CSS', 'WP_MEMORY_LIMIT', 'WP_MAX_MEMORY_LIMIT', 'WP_POST_REVISIONS', 'AUTOSAVE_INTERVAL', 'EMPTY_TRASH_DAYS', 'MEDIA_TRASH', 'IMAGE_EDIT_OVERWRITE', 'WP_AUTO_UPDATE_CORE', 'AUTOMATIC_UPDATER_DISABLED', 'DISABLE_WP_CRON', 'ALTERNATE_WP_CRON', 'WP_CRON_LOCK_TIMEOUT', 'DISALLOW_FILE_EDIT', 'DISALLOW_FILE_MODS', 'DISALLOW_UNFILTERED_HTML', 'ALLOW_UNFILTERED_UPLOADS', 'FORCE_SSL_ADMIN', 'WP_HTTP_BLOCK_EXTERNAL', 'WP_ENVIRONMENT_TYPE', 'WP_DEVELOPMENT_MODE', 'WP_DEFAULT_THEME', 'WP_DISABLE_FATAL_ERROR_HANDLER', 'DB_CHARSET', 'DB_COLLATE', 'FS_METHOD', 'WP_ALLOW_MULTISITE' );

	/**
	 * Constants never shown, whatever a list says: the access to the
	 * database, the keys and salts of wp-config.php, the salt of a cache.
	 */
	const NEVER = array( 'DB_NAME', 'DB_USER', 'DB_PASSWORD', 'DB_HOST', 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT', 'WP_CACHE_KEY_SALT', 'COOKIEHASH' );

	/**
	 * The words of SHOW CREATE TABLE right before a name that has the prefix
	 * of the site (schema()): CREATE TABLE, CONSTRAINT, REFERENCES.
	 */
	const SCHEMA_NAMES = array( 'TABLE', 'CONSTRAINT', 'REFERENCES' );

	/** A text of a constant shown as it is. */
	const PLAIN = '/^[A-Za-z0-9_.\-]{0,64}\z/';

	/** The folders of AlphaBridge in the uploads, left out of its count. */
	const OWN_UPLOADS = array( 'ab-mcp-undo' );

	/** The beginning of the name of the protected store in the uploads (AB_MCP_Protected_Store::UPLOADS_PREFIX). */
	const OWN_UPLOADS_PREFIX = 'ab-mcp-store-';

	/**
	 * The caches a page builder writes under the uploads for each post by
	 * its ID (Z8b limit 12): no unit, counted in the root of the uploads
	 * only, never taken over, as the same ID may be another post on the
	 * other site. Each folder with its source; the builder writes them anew.
	 * So too what WooCommerce writes there by itself for the site it runs
	 * on: its logs, its receipts that expire, the reports it gives out for
	 * download, the list of the customers among them, the files a person
	 * gave it to import and the lists it makes for other channels. It is no
	 * change of the site a person made, and the data of the customers and
	 * their orders stays on its site. Only these folders at their place
	 * right in the uploads; the rest of woocommerce_uploads, the files a
	 * product sells, is compared as before. An entry of the media library
	 * whose file lies in one of these folders is none of the takeover
	 * either (AB_MCP_Sync_Kind_Attachment::rows()).
	 */
	const UPLOAD_CACHES = array(
		'elementor/css'               => 'Elementor: post-<ID>.css per post ID (Tools, Regenerate CSS & Data).',
		'bb-plugin/cache'             => 'Beaver Builder: <ID>-layout.css and .js per post ID (Settings, Tools, Clear Cache).',
		'bricks/css'                  => 'Bricks: post-<ID>.min.css per post ID with the CSS loading method External files (Settings, Performance, Regenerate CSS files).',
		'oxygen/css'                  => 'Oxygen: the CSS of each post by its ID (Settings, CSS Cache, Regenerate).',
		'generateblocks'              => 'GenerateBlocks: style-<ID>.css per post ID, written anew when the post is saved.',
		'uag-plugin/assets'           => 'Spectra: uag-css-<ID>.css and uag-js-<ID>.js per post ID (Settings, Asset Generation, Regenerate Assets).',
		'wc-logs'                     => 'WooCommerce: the logs, one file per source and day (WooCommerce, Status, Logs).',
		'woocommerce_transient_files' => 'WooCommerce: receipts of orders, each until it expires (TransientFilesEngine).',
		'woocommerce_uploads/reports' => 'WooCommerce: the reports given out for download, the list of the customers among them (Analytics, Download).',
		'wc-imports'                  => 'WooCommerce: the files given to an import, of products or of orders sent, each with a private entry in the media library until it is cleaned up (CSVUploadHelper).',
		'product-feeds'               => 'WooCommerce: the lists of the products for other channels, written anew (JsonFileFeed).',
	);

	/**
	 * The files WooCommerce writes by itself beside others, each at its place
	 * and nowhere else, as its folders in UPLOAD_CACHES: right in the uploads
	 * an export of the products until it is downloaded (Products, Export;
	 * WC_CSV_Batch_Exporter) and the one with its first row beside it, by the
	 * beginning of the name; right in woocommerce_uploads the database of the
	 * countries, which each site fetches for itself (Settings, Integration,
	 * MaxMind Geolocation), by the end of its name.
	 */
	const UPLOAD_FILES = '#^(?:wc-product-export-[^/]*\.csv(?:\.headers)?|woocommerce_uploads/[^/]*-GeoLite2-Country\.mmdb)\z#i';

	/**
	 * The files of the server that guard a folder of the uploads from being
	 * read over the web (Z8b limit 12; the type rule never takes them over,
	 * AB_MCP_Sync_File_Kind::SERVER_FILES and a PHP file).
	 */
	const GUARDS = array( '.htaccess', 'web.config', 'index.php' );

	/**
	 * The form of the capture of the guards this version writes into the
	 * line of the uploads (files_line(), field guards): each file of GUARDS
	 * a unit, in every folder and at the top (upload_pick(); Z8b limit 12).
	 * A line without it comes from a version before, which named no guard
	 * outside the year folders: the report then knows none there
	 * (guards_of(); Codex at the end of the Free bundle).
	 */
	const GUARDS_FORM = 1;

	/**
	 * The fields of the line of a root of files a version before may lack
	 * (shaped()): guards before GUARDS_FORM. A line without it is taken,
	 * the guards outside the year folders not known.
	 */
	const FILES_LATER = array( 'guards' );

	/**
	 * The form of the choice of the files of the uploads this version writes
	 * into the same field: what lies in a folder of UPLOAD_PRIVATE or in a
	 * protected one (protected_folder()) is no unit, and each protected
	 * folder has its line (protected_line()). A line with less comes from a
	 * version before, whose choice says nothing of these folders: the report
	 * then takes no file out of a folder at the top of the uploads other than
	 * a year folder (left_out()).
	 */
	const UPLOADS_FORM = 2;

	/**
	 * The types of a file of the uploads that belong to the look of a site,
	 * by the ending of its name: only these go live where the file is in no
	 * file list of an attachment (look()). Images, videos and fonts of a
	 * slider, a gallery or a theme, and styles. No script (it belongs into a
	 * plugin or theme), no JSON (exports and settings), no sound (in a folder
	 * of a plugin rather a message someone left), no document, table, archive,
	 * database or log. Whether this site takes the type at all is asked beside
	 * it (AB_MCP_Sync_File_Kind::admit()).
	 */
	const UPLOAD_LOOK = array( 'jpg', 'jpeg', 'jpe', 'png', 'gif', 'webp', 'avif', 'ico', 'svg', 'mp4', 'm4v', 'webm', 'ogv', 'mov', 'woff2', 'woff', 'ttf', 'otf', 'css' );

	/**
	 * The files by which a plugin protects its folder in the uploads: what
	 * lies in the folder of one of them or below is data of its site
	 * (protected_folder()). A list of its own beside GUARDS, whose files are
	 * units of the comparison: here a page that shows no list of the folder
	 * counts as well.
	 */
	const UPLOAD_GUARDS = array( '.htaccess', 'web.config', 'index.php', 'index.html', 'index.htm' );

	/**
	 * The folders right in the uploads in which a plugin keeps what people
	 * sent it, or a backup, each with its source: a name in any spelling, *
	 * for the rest of a name. Nothing of them leaves the staging site, on no
	 * way, and this site takes nothing of them (private_upload()), whether a
	 * file protects them or not: what someone sent may be a photo.
	 */
	const UPLOAD_PRIVATE = array(
		'cfdb7_uploads'                => 'Database Addon for Contact Form 7: files sent with a form (contact-form-cfdb-7.php).',
		'forminator'                   => 'Forminator: files sent with a form, <form>_<key>/uploads (seen on a site).',
		'wpcf7_uploads'                => 'Contact Form 7: files sent with a form, until the mail is out (includes/file.php).',
		'wpforms'                      => 'WPForms: files sent with a form, and its cache (src/Migrations/Upgrade182.php).',
		'mailpoet'                     => 'MailPoet: exports of the subscribers (seen on a site).',
		'ithemes-security'             => 'Kadence Security: backups of the database and logs (core/core.php).',
		'backwpup*'                    => 'BackWPup: backups and logs, and backwpup-restore-<key> (seen on a site).',
		'wpo_wcpdf_*'                  => 'PDF Invoices & Packing Slips for WooCommerce: invoices (includes/Main.php).',
		'everest_forms_uploads'        => 'Everest Forms: files sent with a form (includes/evf-core-functions.php).',
		'everes-froms-entries-csv-file' => 'Everest Forms: exports of the entries; the plugin spells it so.',
		'ninja-forms*'                 => 'Ninja Forms: exports of the submissions, ninja-forms-tmp (includes/Admin/Processes/ExportSubmissions.php).',
		'nf-field-exports'             => 'Ninja Forms: exports of the fields.',
		'fluentform'                   => 'Fluent Forms: files taken over from other forms.',
		'gravity_forms'                => 'Gravity Forms: files sent with a form (its documentation; not read in its source).',
		'formidable'                   => 'Formidable Forms: files sent with a form; not formidable/css, its styles (UPLOAD_PRIVATE_BUT).',
		'elementor/forms'              => 'Elementor Pro: files sent with a form (its documentation; not read in its source).',
		'kadence_form*'                => 'Kadence Blocks: files sent with a form (includes/advanced-form/advanced-form-ajax.php).',
		'eael-lr-private*'             => 'Essential Addons for Elementor: files sent with a registration (includes/Classes/Registration_Uploads.php).',
		'wp-file-manager-pro'          => 'WP File Manager: backups of older versions, fm_backup (classes/backup-storage.php).',
	);

	/** The one folder below one of UPLOAD_PRIVATE that is not private: the styles of Formidable Forms. */
	const UPLOAD_PRIVATE_BUT = 'formidable/css';

	/** The meta key by which Essential Addons for Elementor marks an attachment someone sent with a registration (includes/Classes/Registration_Uploads.php): it stays on its site, wherever its file lies (AB_MCP_Sync_Media::left_to_its_site()). */
	const PRIVATE_META = '_eael_lr_private_upload';

	/** The folder of WooCommerce with the files its products sell: neither UPLOAD_GUARDS nor UPLOAD_LOOK is asked of it. */
	const UPLOAD_SHOP = 'woocommerce_uploads';

	/** Paths of the file lists of attachments held at most to count the uploads. */
	const MAX_ATTACHED = 500000;

	/** Folders of the file lists of the attachments in the line attached at most (attached_line()). */
	const MAX_GROUPS = 500;

	/** Characters of a text in a line at most (a version, a value). */
	const MAX_TEXT = 1024;

	/** Entries of the walk between two looks at the clock. */
	const TICK = 64;

	/**
	 * What is locked of each kind of line, with the art of the concept, the
	 * stage that brings it and why. The drop-ins and group U are not locked
	 * but changed at the host; the language is shown only (the option WPLANG
	 * is compared with the options).
	 */
	const LOCKS = array(
		'plugin'          => array(
			'key'    => 'env:plugin',
			'art'    => 'A11',
			'stage'  => 'Z8b',
			'reason' => 'A plugin is code: its files are compared by their contents and whether it runs by its main files; it is taken over with the code of the site.',
		),
		'theme'           => array(
			'key'    => 'env:theme',
			'art'    => 'A11',
			'stage'  => 'Z8b',
			'reason' => 'A theme is code: its files are compared by their contents; it is taken over with the code of the site.',
		),
		'theme_choice'    => array(
			'key'    => 'env:theme_choice',
			'art'    => 'A9',
			'stage'  => 'Z8b',
			'reason' => 'Which theme runs is a phase of the code: it is taken over with the code of the site.',
		),
		'mu_plugin'       => array(
			'key'    => 'env:mu_plugin',
			'art'    => 'A21',
			'stage'  => 'Z8b',
			'reason' => 'A must-use file or folder is compared by the contents of its files and taken over with the files of the site.',
		),
		'language'        => array(
			'key'    => 'env:languages',
			'art'    => 'A21',
			'stage'  => 'Z8b',
			'reason' => 'A language file is compared by its contents and taken over with the files of the site.',
		),
		'font'            => array(
			'key'    => 'env:fonts',
			'art'    => 'A20',
			'stage'  => 'Z8b',
			'reason' => 'A file of the font library is compared by its contents; it comes with the fonts of the font library.',
		),
		'upload'          => array(
			'key'    => 'env:upload_files',
			'art'    => 'A22',
			'stage'  => 'Z8b',
			'reason' => 'A file of the uploads outside the file lists of attachments is compared by its contents and taken over with the files of the site.',
		),
		'table'           => array(
			'key'    => 'env:table',
			'art'    => 'A16',
			'stage'  => 'Z8d',
			'reason' => 'A table of a plugin without an adapter: shown by its rows and schema, its rows are not read; taken over only through an adapter, or as a whole on a confirmation per table.',
		),
		// Since Z8b limit 12 the caches of builders only (UPLOAD_CACHES); the
		// reason of the key env:uploads stays as it was stored.
		'files:uploads'   => array(
			'key'    => 'env:upload_caches',
			'art'    => 'A22',
			'stage'  => 'Z8',
			'reason' => 'The caches a page builder writes under uploads for each post by its ID (such as elementor/css) are counted and summed, never compared nor taken over: a file there belongs to a post by its number, and on this site the same number may be another post. So are the files WooCommerce writes there by itself, such as logs, reports and imports. Every other folder of uploads is compared file by file. Check the pages on this site after the run; where one looks wrong, let its builder write its files anew (Elementor: Tools → Regenerate CSS & Data), then make a new report.',
		),
	);

	/**
	 * Locks of a unit that no stage lifts (stage Z8: a person resolves them),
	 * each with its way.
	 */
	const CODE_LOCKS = array(
		'code:live_extra'  => array(
			'stage'  => 'Z8',
			'reason' => 'The unit holds on this site what no manifest holds (a folder .git, .svn or .hg, a symbolic link, or something that is no regular file): it is never taken over. Remove it on this site (or take the unit over by hand), then make a new report.',
		),
		'code:link'        => array(
			'stage'  => 'Z8',
			'reason' => 'The unit holds on the staging site what no manifest holds (a folder .git, .svn or .hg, a symbolic link, or something that is no regular file): it is never taken over. Remove it on the staging site (or take the unit over by hand), then make a new report.',
		),
		'code:theme_root'  => array(
			'stage'  => 'Z8',
			'reason' => 'The theme lies in a further root of themes (register_theme_directory()), not in the folder of the themes: it is never taken over. Take it over by hand.',
		),
		'code:own'         => array(
			'stage'  => 'Z8',
			'reason' => 'AlphaBridge itself is shown, never taken over: bring both sites to the same version of AlphaBridge (wp-admin, Plugins → Update), then make a new report.',
		),
		'code:live_changed' => array(
			'stage'  => 'Z8',
			'reason' => 'The files of the unit changed on this site since the base of its pair, and on the staging site as well: the files written on this site would leave their folder, so there is no choice «staging wins». Bring both sides to the same version (the same files), then make a new report. A plugin that keeps writing into its own folder (logs, caches, backups) changes again after every write: update it by hand in wp-admin (Plugins → Update) instead.',
		),
		'code:main_gone'   => array(
			'stage'  => 'Z8',
			'reason' => 'The new version on the staging site no longer has the main file this plugin runs with on this site, so the plugin would stop here. Install the new version on this site yourself under Plugins and activate it, then make a new report.',
		),
		// The type rule of the files of the site (Z8b branch 7, L2;
		// AB_MCP_Sync_File_Kind::admit()).
		'files:code_in_uploads' => array(
			'stage'  => 'Z8',
			'reason' => 'A file of the uploads is taken over only where it is of a type this account may upload, by its name and by its content: no part of its name is an extension PHP runs (also x.php.jpg), it is no file of the server (.htaccess, .user.ini, web.config), and its type is one WordPress lets this account upload; unfiltered_upload lifts none of it. Code does not belong in the uploads: put it into a plugin or theme; copy any other file by hand (SFTP) if it is needed on this site, then make a new report.',
		),
		'files:language_type' => array(
			'stage'  => 'Z8',
			'reason' => 'In the folder of the languages only the language files of WordPress are taken over: .mo, .po, .json and .l10n.php (this one only by its number in accept, as WordPress runs it). Any other file there, above all a PHP file (WordPress loads languages/<locale>.php on every request), is never taken over: copy it by hand (SFTP) if it is needed on this site, then make a new report.',
		),
		// The type rule of the font files and their removal (Z8b branch 8;
		// AB_MCP_Sync_File_Kind::admit(), AB_MCP_Sync_Decision::unit_gone()).
		'font:file_type' => array(
			'stage'  => 'Z8',
			'reason' => 'A font file is taken over only where it is of one of the four types WordPress lets the font library upload (otf, ttf, woff, woff2), by its name and by its content: one name without a folder, no part of it an extension PHP runs, no file of the server, its content of the type of its name, and its first bytes the signature of that format. Check the file on the staging site; where it is a font, install it here by hand in the font library (Appearance → Editor → Styles → Typography), then make a new report.',
		),
		'font:no_fileinfo' => array(
			'stage'  => 'Z8',
			'reason' => 'This site cannot read the type of a file by its content (the PHP extension fileinfo is not loaded), and without it the check of WordPress reads only the name, so no font file is taken over here. Install the font here by hand in the font library (Appearance → Editor → Styles → Typography), then make a new report; or make one once the extension is there.',
		),
		'font:no_remove' => array(
			'stage'  => 'Z8',
			'reason' => 'A font file removed on the staging site is never removed here: a font face of this site may still name it, and its font would go. Leave it here, or remove it by hand over SFTP once the font library of this site (Appearance → Editor → Styles → Typography) shows no font that uses it; delete no font face for it, as the font library deletes the files a face names with the face, also a file another face names. Then make a new report.',
		),
		// A file of the uploads that is, or may be, a file of an attachment
		// on one site (Z8b branch 7, M2; compare()).
		'files:media_file' => array(
			'stage'  => 'Z8',
			'reason' => 'The file is in the file list of an attachment on one site, or may be: the file lists of the attachments in its folder differ between the sites, were not read whole on one of them, or were not sent by the staging site. A file of an attachment comes with its attachment, so this file is neither made nor removed here. Take the attachments of that folder over first (their entries in this report), then make a new report; where the lists stay apart, copy or remove the file by hand (SFTP). The staging site sends its file lists only when asked: where both sites run AlphaBridge MCP 4.22.0 or later, export the environment on the staging site again with wp_site_export, purpose=env and attachment_lists=true, then make a new report with that package.',
		),
		// A folder of the uploads a file of the server guards on the staging
		// site and not here (Z8b limit 12; guarded()).
		'files:guarded_folder' => array(
			'stage'  => 'Z8',
			'reason' => 'A file of the server (.htaccess, web.config or index.php) guards this folder of uploads on the staging site, in it, in a folder above it or, for a folder other than a year folder, at the top of uploads, and this site does not hold the same file at that place: taken over, its files would lie open here (the downloads of a shop, the entries of forms). Nothing of the folder is taken over. Set up the plugin that owns the folder on this site so that it writes that file here, or copy the file by hand (SFTP), or remove it on the staging site where the folder needs no guard; then make a new report.',
		),
		// A folder of the uploads a file of UPLOAD_GUARDS protects
		// (protected_folder()).
		'files:protected_folder' => array(
			'stage'  => 'Z8',
			'reason' => 'Files in this folder stay on the copy, because the folder is protected: %s. If they belong to the look of your site, bring them to the live site yourself, in the plugin that uses them.',
		),
	);

	/** What each result says. */
	const WORDS = array(
		'equal'        => 'Equal on both sides, by the SHA-256 of the file.',
		'core_equal'   => 'Equal on both sides: the core files of each site are those api.wordpress.org gives for its version and language.',
		'core_differs' => 'Differs: core files of a site are not those api.wordpress.org gives for its version and language. WordPress itself is never taken over: install it anew in wp-admin (Dashboard → Updates → Re-install).',
		'same_value'   => 'The same value on both sides, shown only: what lies behind it (how the host builds and sets up PHP, the database or the server) is not compared.',
		'differs'      => 'Differs between the sides.',
		'counted'      => 'Counted, contents not compared: the same version, rows or count on both sides says nothing about the contents.',
		'only_staging' => 'Only on staging.',
		'only_live'    => 'Only on this site.',
		'not_compared' => 'Not compared: one side could not be read whole.',
	);

	/** What the action host says. */
	const HOST_WORDS = 'Change this on the server or in the settings of your hosting: nothing of it is taken over.';

	/** The order of the kinds of entries. */
	const ORDER = array( 'environment', 'core', 'core_files', 'plugin', 'theme', 'mu_plugin', 'language', 'font', 'upload', 'theme_choice', 'dropin', 'host', 'table', 'files' );

	/** The clock of the budget; a callable returning seconds, null for microtime(). Set by tests only. */
	public static $clock = null;

	/** Whether what this request reads is the arrival of a staging copy this site made of itself (AB_MCP_Sync_Pickup::arrival()); in such a copy it always counts as that (unit_step()). */
	public static $arrival = false;

	/* ------------------------------------------------------------ reading */

	/**
	 * Read the environment of this site from a state, as far as a budget of
	 * seconds and lines reaches. The first line is the page.
	 *
	 * @param array|null $state  The state of the part before (null: begin).
	 * @param int|float  $budget Seconds.
	 * @param int        $max    Lines at most (the page and one more at least).
	 * @param string     $side   live (this is the production site: wp_site_diff)
	 *                           or staging (wp_site_export): which lock a unit
	 *                           that holds what no manifest holds gets (E1).
	 * @param bool       $attached Whether the line attached is read (its step):
	 *                           always on this site for its own report; for
	 *                           a package only where wp_site_export asks for
	 *                           it (attachment_lists), since a production site
	 *                           before 4.22.0 refuses a package with a kind of
	 *                           line it does not know (shaped()). Without it,
	 *                           the production site locks every file of the
	 *                           uploads only one side has (media_maybe()).
	 * @return array{lines:array[],state:array|null}|WP_Error state null: done.
	 */
	public static function read( $state, $budget, $max = 4000, $side = 'live', $attached = true ) {
		if ( null === $state ) {
			try {
				$walk = bin2hex( random_bytes( 16 ) );
			} catch ( Throwable $e ) {
				return new WP_Error( 'ab_mcp_sync_env_random', __( 'The environment was not read: PHP has no source of random bytes on this server. Once PHP has one, call again.', 'alphabridge-mcp' ) );
			}
			$state = self::fresh( $walk, 1 );
		} elseif ( ! self::state_shaped( $state ) ) {
			return new WP_Error( 'ab_mcp_sync_env_state', __( 'The place to go on from in the environment is not one this site wrote. Begin anew: call wp_site_export with purpose=env without a cursor, or wp_site_diff with the packages again.', 'alphabridge-mcp' ) );
		}
		$deadline = self::now() + (float) $budget;
		$max      = max( 2, (int) $max );
		$lines    = array();
		// The first unit of a call is read to its end, with UNIT_BUDGET
		// seconds of its own at least, so that every call moves on; one that
		// does not end even so is too large.
		$first = true;
		while ( $state['step'] < count( self::STEPS ) ) {
			$step = self::STEPS[ $state['step'] ];
			if ( 'site' === $step ) {
				$lines = array_merge( $lines, self::site_lines() );
				$state = self::next( $state );
			} elseif ( 'core' === $step ) {
				// The core is checked once a series, with UNIT_BUDGET seconds of
				// its own at least, so that the step moves on: where it does not
				// end in them, its line says so (too_slow) and the rest of the
				// environment is read (GitHub-Codex on ec0d088, G-M7).
				$check = AB_MCP_Sync_Core_Compare::check( max( $deadline, self::now() + self::UNIT_BUDGET ), $first );
				if ( null === $check ) {
					break;
				}
				$lines[] = self::line( 'core_files', 'files', $check );
				$state   = self::next( $state );
			} elseif ( 'tables' === $step ) {
				$read  = self::table_lines( $state['after'], $deadline, $max - 1 - count( $lines ) );
				$lines = array_merge( $lines, $read['lines'] );
				if ( ! $read['done'] ) {
					$state['after'] = $read['after'];
					break;
				}
				$state = self::next( $state );
			} elseif ( 'attached' === $step ) {
				if ( $attached ) {
					$lines[] = self::attached_line( $deadline );
				}
				$state = self::next( $state );
			} elseif ( in_array( $step, self::UNITS, true ) || 'theme_root' === $step ) {
				$read  = self::unit_step( $step, $state['after'], $deadline, $max - 1 - count( $lines ), $side, $first, array() === $lines );
				$lines = array_merge( $lines, $read['lines'] );
				if ( ! $read['done'] ) {
					$state['after'] = $read['after'];
					break;
				}
				$state = self::next( $state );
			} else {
				$read = self::root( $step, $state, $deadline );
				if ( ! $read['done'] ) {
					$state = $read['state'];
					break;
				}
				$lines[] = $read['line'];
				$state   = self::next( $state );
			}
			if ( self::now() >= $deadline || count( $lines ) + 1 >= $max ) {
				break;
			}
		}
		$done = $state['step'] >= count( self::STEPS );
		array_unshift(
			$lines,
			array(
				'env'   => 'page',
				'files' => AB_MCP_Sync_File_Manifest::FORMAT,
				'last'  => $done,
				'ref'   => 'page',
				'seq'   => (int) $state['seq'],
				'walk'  => (string) $state['walk'],
			)
		);
		if ( $done ) {
			return array(
				'lines' => $lines,
				'state' => null,
			);
		}
		$state['seq'] = (int) $state['seq'] + 1;
		return array(
			'lines' => $lines,
			'state' => $state,
		);
	}

	/**
	 * The plugins, the themes, the files of translations, the theme that runs,
	 * the fonts and the loose files of the uploads of this site, for the
	 * state a staging copy begins from (AB_MCP_Sync_Start): their lines as
	 * read() reads them, without those of their files, as far as $budget
	 * seconds reach. A folder of a kind that could not be listed gives its
	 * line (form root), as there. Of the uploads only a file a click may put
	 * live (noted_upload()): no other is opened, and none is named. The call
	 * that reads them reads nothing else, so that its caller keeps the others
	 * first.
	 *
	 * @param array{step:int,after:array|null}|null $at     Where the call before ended; null: begin.
	 * @param float                                 $budget Seconds.
	 * @param float|null                            $own    Seconds the first unit has at least; one that does not end in them is not read whole. Null: none of its own, one that does not end is left to the next call.
	 * @return array{lines:array[],at:array{step:int,after:array|null}|null} step: of BEGAN; at null: done.
	 */
	public static function began( $at, $budget, $own ) {
		$at       = $at ?? array( 'step' => 0, 'after' => null );
		$deadline = self::now() + (float) $budget;
		$first    = null !== $own;
		$lines    = array();
		while ( isset( self::BEGAN[ $at['step'] ] ) ) {
			$kind = self::BEGAN[ $at['step'] ];
			if ( 'upload' === $kind && array() !== $lines ) {
				return array( 'lines' => $lines, 'at' => $at );
			}
			$read  = 'theme_choice' === $kind ? self::units_done( array( self::theme_choice() ) ) : self::unit_step( $kind, $at['after'], $deadline, PHP_INT_MAX, 'live', $first, array() === $lines, (float) $own );
			$lines = array_merge( $lines, $read['lines'] );
			if ( ! $read['done'] ) {
				return array( 'lines' => $lines, 'at' => array( 'step' => $at['step'], 'after' => $read['after'] ) );
			}
			$at = array( 'step' => $at['step'] + 1, 'after' => null );
		}
		return array( 'lines' => $lines, 'at' => null );
	}

	/**
	 * Whether the state a staging copy begins from holds a file of the
	 * uploads, and the fetching gives it a pair: one a click may put live
	 * (loose_upload()), but none of the files a product sells, whose folder
	 * WooCommerce protects.
	 *
	 * @param string $path A path below the uploads.
	 * @return bool
	 */
	public static function noted_upload( $path ) {
		return ! self::in_shop( $path ) && self::loose_upload( $path );
	}

	/**
	 * Whether a list of the pairs may name a file of the uploads: in no
	 * private folder and in none either site protects. Where nothing tells
	 * which folders the staging site protects, in none that may be protected.
	 *
	 * @param string                  $path  A path below the uploads.
	 * @param array<string,true>|null $there protected_in() of the staging site, null where not known.
	 * @return bool
	 */
	public static function listed_upload( $path, $there ) {
		if ( self::private_upload( $path ) || self::protected_upload( $path, (array) $there ) ) {
			return false;
		}
		for ( $up = dirname( (string) $path ); null === $there && '.' !== $up && '/' !== $up; $up = dirname( $up ) ) {
			if ( self::may_protect( $up ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * A state at the beginning of a step.
	 *
	 * @param string $walk Walk.
	 * @param int    $seq  Part.
	 * @param int    $step Step.
	 * @return array
	 */
	private static function fresh( $walk, $seq, $step = 0 ) {
		return array(
			'after'    => null,
			'attached' => 0,
			'bytes'    => 0,
			'files'    => 0,
			'seq'      => (int) $seq,
			'skipped'  => 0,
			'step'     => (int) $step,
			'walk'     => (string) $walk,
		);
	}

	/**
	 * The state at the beginning of the next step, in the same part.
	 *
	 * @param array $state State.
	 * @return array
	 */
	private static function next( array $state ) {
		return self::fresh( $state['walk'], $state['seq'], $state['step'] + 1 );
	}

	/**
	 * Whether a state is one read() writes.
	 *
	 * @param mixed $state State.
	 * @return bool
	 */
	public static function state_shaped( $state ) {
		if ( ! is_array( $state ) ) {
			return false;
		}
		$keys = array_keys( $state );
		sort( $keys );
		if ( array( 'after', 'attached', 'bytes', 'files', 'seq', 'skipped', 'step', 'walk' ) !== $keys ) {
			return false;
		}
		foreach ( array( 'attached', 'bytes', 'files', 'skipped' ) as $count ) {
			if ( ! is_int( $state[ $count ] ) || $state[ $count ] < 0 ) {
				return false;
			}
		}
		return is_int( $state['seq'] ) && $state['seq'] >= 1
			&& is_int( $state['step'] ) && $state['step'] >= 0 && $state['step'] < count( self::STEPS )
			&& is_string( $state['walk'] ) && 1 === preg_match( '/^[0-9a-f]{32}\z/', $state['walk'] )
			&& ( null === $state['after'] || self::place_shaped( $state['after'] ) );
	}

	/**
	 * Whether a place is one place() writes: a list of SHA-256, 64 hex each.
	 *
	 * @param mixed $place Place.
	 * @return bool
	 */
	private static function place_shaped( $place ) {
		if ( ! is_array( $place ) || array() === $place || ! array_is_list( $place ) ) {
			return false;
		}
		foreach ( $place as $hash ) {
			if ( ! is_string( $hash ) || 1 !== preg_match( '/^[0-9a-f]{64}\z/', $hash ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The place a part ended at, as a state keeps it (after): no name and no
	 * part of one, only the SHA-256 of each folder the path goes through and,
	 * last, of the whole path (of a table: of its whole name), so that no
	 * state (the cursor of wp_site_export, a part of a report) carries a name
	 * in any spelling, a credential written into it or not (Codex, rounds 1
	 * and 2 of branch 7, A1 and C5). One SHA-256 per folder, so that the next
	 * part finds it again folder by folder (found()), without reading again
	 * what the parts before counted.
	 *
	 * @param string|null $path  A path of a root, or the name of a table.
	 * @param bool        $split Whether it is a path (through its folders),
	 *                           not the name of a table («/» in it too).
	 * @return string[]|null
	 */
	public static function place( $path, $split = true ) {
		if ( null === $path ) {
			return null;
		}
		$out = array();
		$at  = null;
		foreach ( $split ? explode( '/', (string) $path ) : array( (string) $path ) as $part ) {
			$at    = null === $at ? $part : $at . '/' . $part;
			$out[] = hash( 'sha256', $at );
		}
		return $out;
	}

	/**
	 * The path a place names, found again folder by folder: in the folder of
	 * the path found so far, the name whose path has the next SHA-256; null
	 * where one is no longer there (gone, renamed, moved).
	 *
	 * @param string[] $place place().
	 * @param callable $names function( string $path ): string[]|null, the
	 *                        names in the folder of a path ('' the root).
	 * @return string|null
	 */
	public static function found( array $place, callable $names ) {
		$path = null;
		foreach ( $place as $hash ) {
			$hit = null;
			foreach ( (array) $names( (string) $path ) as $name ) {
				$at = null === $path ? (string) $name : $path . '/' . $name;
				if ( hash_equals( (string) $hash, hash( 'sha256', $at ) ) ) {
					$hit = $at;
					break;
				}
			}
			if ( null === $hit ) {
				return null;
			}
			$path = $hit;
		}
		return $path;
	}

	/* ------------------------------------------------------ the lines of the site */

	/**
	 * The lines of core, plugins, themes, must-use plugins, drop-ins and
	 * group U.
	 *
	 * @return array[]
	 */
	public static function site_lines() {
		$lines = array();
		$wordpress = AB_MCP_Sync_Manifest::wordpress();
		$lines[]   = self::line( 'core', 'wordpress', array( 'value' => '' === $wordpress ? null : $wordpress ) );
		$lines[] = self::line( 'core', 'locale', array( 'value' => self::locale() ) );
		$lines[] = self::theme_choice();
		$content = defined( 'WP_CONTENT_DIR' ) ? (string) WP_CONTENT_DIR : '';
		foreach ( self::DROPINS as $name ) {
			$path = $content . '/' . $name;
			if ( '' !== $content && file_exists( $path ) ) {
				$lines[] = self::line( 'dropin', $name, self::file_hash( $path ) );
			}
		}
		foreach ( self::host() as $ref => $value ) {
			$lines[] = self::line(
				'host',
				$ref,
				array(
					'defined' => true,
					'value'   => $value,
				)
			);
		}
		foreach ( self::constants() as $name => $shown ) {
			$lines[] = self::line( 'host', 'constant:' . $name, $shown );
		}
		return $lines;
	}

	/**
	 * The language of the site as stored (WPLANG; empty is en_US), past the
	 * filter of get_locale(); null where the row could not be read.
	 *
	 * @return string|null
	 */
	public static function locale() {
		$row = self::calls()->option( 'WPLANG' );
		if ( null === $row ) {
			return null;
		}
		$value = false === $row ? '' : $row['value'];
		return '' === $value ? 'en_US' : self::text( $value, null );
	}

	/**
	 * The plugins in a folder as get_plugins() finds them: each PHP file of
	 * its top level and of its folders one level down whose head names a
	 * plugin (Plugin Name), by its path relative to the folder, with the
	 * version its head names (null without one); no name beginning with a dot.
	 *
	 * @param string $dir The folder of the plugins.
	 * @return array<string,string|null>
	 */
	public static function plugin_files( $dir ) {
		$out = array();
		if ( '' === $dir || ! is_dir( $dir ) ) {
			return $out;
		}
		foreach ( (array) self::names( $dir ) as $name ) {
			if ( '.' === $name[0] ) {
				continue;
			}
			$inner = is_dir( $dir . '/' . $name ) ? (array) self::names( $dir . '/' . $name ) : array( null );
			foreach ( $inner as $file ) {
				$rel = null === $file ? $name : $name . '/' . $file;
				// head() reads files only: a folder named *.php names no plugin.
				if ( ( null !== $file && '.' === $file[0] ) || '.php' !== substr( $rel, -4 ) ) {
					continue;
				}
				$head = self::head( $dir . '/' . $rel, array( 'Plugin Name', 'Version' ) );
				if ( '' !== $head['Plugin Name'] ) {
					$out[ $rel ] = '' === $head['Version'] ? null : self::name( $head['Version'] );
				}
			}
		}
		return $out;
	}

	/**
	 * The host each file names in its head as «Update URI» (Z8b branch 4,
	 * D1), as WordPress reads it to choose the source of updates
	 * (wp_update_plugins(), wp_update_themes(): the host of the address,
	 * sanitize_url() first): '' where the head names none; the host in lower
	 * case, or what stands before the first "/", "?" or "#" where none is
	 * read (an address of those signs only: itself, the host of none). Only
	 * the host goes into a line: an address may carry a key of a licence.
	 * A file that is no name is left out (its unit is unknown, unit_host());
	 * a head that does not read whole is unknown (null), never a head that
	 * names none (Codex round 1 of branch 4, A2).
	 *
	 * @param string   $dir   The folder the files lie in.
	 * @param string[] $files The files, relative to it.
	 * @return array<string,string|null> file => host, or null (unknown).
	 */
	public static function update_hosts( $dir, array $files ) {
		$out = array();
		foreach ( $files as $file ) {
			if ( ! is_string( $dir ) || ! is_string( $file ) ) {
				continue;
			}
			$out[ $file ] = self::host_of_head( self::head_read( rtrim( $dir, '/' ) . '/' . $file, array( 'Update URI' ) ) );
		}
		return $out;
	}

	/**
	 * The plugins each main file names in its head as «Requires Plugins»
	 * (Z8b limit 6), each slug as WordPress takes it
	 * (WP_Plugin_Dependencies::sanitize_dependency_slugs(), without its
	 * filter: lower case letters and digits in words joined by single
	 * hyphens), each once, sorted; what is no slug is left out. A head that
	 * does not read whole is unknown (null), never one that names none.
	 *
	 * @param string   $dir   The folder the files lie in.
	 * @param string[] $files The main files, relative to it.
	 * @return array<string,string[]|null> file => slugs, or null (unknown).
	 */
	public static function requires_of( $dir, array $files ) {
		$out = array();
		foreach ( $files as $file ) {
			if ( ! is_string( $dir ) || ! is_string( $file ) ) {
				continue;
			}
			$head = self::head_read( rtrim( $dir, '/' ) . '/' . $file, array( 'Requires Plugins' ) );
			if ( null === $head ) {
				$out[ $file ] = null;
				continue;
			}
			$slugs = array();
			foreach ( explode( ',', $head['Requires Plugins'] ) as $slug ) {
				$slug = trim( $slug );
				if ( 1 === preg_match( '/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug ) ) {
					$slugs[ $slug ] = true;
				}
			}
			$slugs = array_keys( $slugs );
			sort( $slugs, SORT_STRING );
			$out[ $file ] = $slugs;
		}
		return $out;
	}

	/**
	 * The plugins one unit needs (unit_lines()): requires_of() over the heads
	 * of its main files, each slug once and sorted; null where a head of
	 * them was not read, or not read whole (unknown).
	 *
	 * @param array    $ctx   unit_context().
	 * @param string[] $files Its main files, as unit_context() names them.
	 * @return string[]|null
	 */
	private static function unit_requires( array $ctx, array $files ) {
		if ( ! isset( $ctx['requires'] ) || array() !== array_diff_key( array_flip( $files ), $ctx['requires'] ) ) {
			return null;
		}
		$all = array();
		foreach ( array_intersect_key( $ctx['requires'], array_flip( $files ) ) as $slugs ) {
			if ( null === $slugs ) {
				return null;
			}
			$all = array_merge( $all, $slugs );
		}
		$all = array_values( array_unique( $all ) );
		sort( $all, SORT_STRING );
		return $all;
	}

	/**
	 * The host a head names for its updates (update_hosts()): the head in the
	 * form of its row stage.update_head of AB_MCP_Store_Inputs::TABLE, else
	 * unknown (null); '' where it names none.
	 *
	 * @param mixed $raw The head as head_read() gave it.
	 * @return string|null
	 */
	public static function host_of_head( $raw ) {
		$head = AB_MCP_Store_Inputs::read( 'stage.update_head', $raw );
		if ( null === $head ) {
			return null;
		}
		$uri = $head['Update URI'];
		if ( '' === $uri ) {
			return '';
		}
		$host = wp_parse_url( function_exists( 'sanitize_url' ) ? sanitize_url( $uri ) : $uri, PHP_URL_HOST );
		if ( ! is_string( $host ) || '' === $host ) {
			// No host read: what stands before its first "/", "?" or "#"
			// (w.org/plugin/x), never the whole address.
			$first = strtok( $uri, '/?#' );
			$host  = false === $first ? $uri : $first;
		}
		return self::name( strtolower( $host ) );
	}

	/**
	 * The host of updates of one unit (unit_lines()): update_host_of() over
	 * the heads of its main files (a plugin) or of its style.css (a theme);
	 * null where a head of them was not read, or not read whole (unknown:
	 * from_org() refuses).
	 *
	 * @param array    $ctx   unit_context().
	 * @param string[] $files Its main files or style.css, as unit_context() names them.
	 * @return string|null
	 */
	private static function unit_host( array $ctx, array $files ) {
		if ( ! isset( $ctx['uris'] ) || array() !== array_diff_key( array_flip( $files ), $ctx['uris'] ) ) {
			return null;
		}
		$hosts = array_values( array_intersect_key( $ctx['uris'], array_flip( $files ) ) );
		return in_array( null, $hosts, true ) ? null : self::update_host_of( $hosts );
	}

	/**
	 * The host of the heads of one unit (a plugin may have several main
	 * files): one that names a host other than wordpress.org first, else one
	 * that names wordpress.org, else '' (none names one).
	 *
	 * @param string[] $hosts update_hosts() of its main files.
	 * @return string
	 */
	private static function update_host_of( array $hosts ) {
		$named = array_values( array_filter( $hosts, static fn( $host ) => '' !== $host ) );
		foreach ( $named as $host ) {
			if ( ! in_array( $host, self::WPORG_HOSTS, true ) ) {
				return $host;
			}
		}
		return array() === $named ? '' : $named[0];
	}

	/**
	 * The themes in the folders of themes as search_theme_directories()
	 * finds them: each folder with a style.css, else each folder in it with
	 * one (one level down), by its path relative to its root, with the
	 * version the head of style.css names (null without one); no name
	 * beginning with a dot. A stylesheet in two roots counts once, from the
	 * first.
	 *
	 * @param string[] $roots The folders of themes.
	 * @return array<string,string|null>
	 */
	public static function theme_dirs( array $roots ) {
		$out = array();
		foreach ( $roots as $root ) {
			$root = rtrim( $root, '/' );
			foreach ( is_dir( $root ) ? (array) self::names( $root ) : array() as $name ) {
				if ( '.' === $name[0] || ! is_dir( $root . '/' . $name ) ) {
					continue;
				}
				$found = is_file( $root . '/' . $name . '/style.css' ) ? array( $name ) : array();
				if ( array() === $found ) {
					foreach ( (array) self::names( $root . '/' . $name ) as $sub ) {
						if ( '.' !== $sub[0] && is_file( $root . '/' . $name . '/' . $sub . '/style.css' ) ) {
							$found[] = $name . '/' . $sub;
						}
					}
				}
				foreach ( $found as $stylesheet ) {
					if ( ! array_key_exists( $stylesheet, $out ) ) {
						$version            = self::head( $root . '/' . $stylesheet . '/style.css', array( 'Version' ) )['Version'];
						$out[ $stylesheet ] = '' === $version ? null : self::name( $version );
					}
				}
			}
		}
		return $out;
	}

	/**
	 * The headers of a file as get_file_data() reads them: its first 8 KiB,
	 * each header the first line that names it, without the end of a comment
	 * or of PHP; '' for a header it does not name.
	 *
	 * @param string   $path    File.
	 * @param string[] $headers Names.
	 * @return array<string,string>
	 */
	public static function head( $path, array $headers ) {
		$text = is_file( $path ) && is_readable( $path ) ? @file_get_contents( $path, false, null, 0, 8192 ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the head of a local file.
		return self::head_fields( is_string( $text ) ? $text : '', $headers );
	}

	/**
	 * The headers of a file read whole (Z8b branch 4, Codex round 1, A2 and
	 * A4): as head(), but null where the file is not there, cannot be read
	 * or reads shorter than its first 8 KiB (or its size): unknown, never a
	 * head that names nothing.
	 *
	 * With a deadline (AB_MCP_Sync_Deadline, R12 of Z8b branch 5: the heads
	 * of the swap of the code in Pro, its not_down()) the file is asked
	 * (is_file(), is_readable()), its size read, its head read and each
	 * header taken from it only while it is not over, and so is the answer;
	 * once it is over, null, and the caller passes the stop on
	 * (AB_MCP_Sync_Deadline::stop()). Reading the head (8 KiB at most) is
	 * one call, so is taking one header from it (named limits).
	 *
	 * @param string     $path     File.
	 * @param string[]   $headers  Names.
	 * @param mixed|null $deadline Null, or a deadline of AB_MCP_Sync_Deadline::at().
	 * @return array<string,string>|null
	 */
	public static function head_read( $path, array $headers, $deadline = null ) {
		if ( true !== AB_MCP_Sync_Deadline::left( $deadline ) || ! is_string( $path ) ) {
			return null;
		}
		// Each step of the disk through the helper of the steps (R12b), which
		// asks the deadline again: where it is over there, null as well.
		$is = AB_MCP_Sync_Step::is_file( $deadline, $path );
		if ( true !== $is ) {
			return null;
		}
		if ( true !== AB_MCP_Sync_Deadline::left( $deadline ) ) {
			return null;
		}
		$is = AB_MCP_Sync_Step::is_readable( $deadline, $path );
		if ( true !== $is ) {
			return null;
		}
		clearstatcache( true, $path );
		if ( true !== AB_MCP_Sync_Deadline::left( $deadline ) ) {
			return null;
		}
		$size = @AB_MCP_Sync_Step::filesize( $deadline, $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a file that went is answered.
		if ( is_wp_error( $size ) ) {
			return null;
		}
		if ( true !== AB_MCP_Sync_Deadline::left( $deadline ) ) {
			return null;
		}
		$text = self::calls()->head_text( $path, 8192 );
		if ( ! is_int( $size ) || ! is_string( $text ) || strlen( $text ) !== min( $size, 8192 ) ) {
			return null;
		}
		$fields = self::head_fields( $text, $headers, $deadline );
		if ( null === $fields || true !== AB_MCP_Sync_Deadline::left( $deadline ) ) {
			return null;
		}
		return $fields;
	}

	/**
	 * The headers in the text of a head (head(), head_read()). With a
	 * deadline (head_read()) each header only while it is not over; once
	 * it is, null.
	 *
	 * @param string     $text     The first bytes of the file.
	 * @param string[]   $headers  Names.
	 * @param mixed|null $deadline Null, or a deadline of AB_MCP_Sync_Deadline::at().
	 * @return array<string,string>|null Null only under a deadline that is over.
	 */
	private static function head_fields( $text, array $headers, $deadline = null ) {
		$text = str_replace( "\r", "\n", $text );
		$out  = array();
		foreach ( $headers as $header ) {
			if ( true !== AB_MCP_Sync_Deadline::left( $deadline ) ) {
				return null;
			}
			$out[ $header ] =1 === preg_match( '/^(?:[ \t]*<\?(?:php)?)?[ \t\/*#@]*' . preg_quote( $header, '/' ) . ':(.*)$/mi', $text, $m ) ? trim( (string) preg_replace( '/\s*(?:\*\/|\?>).*/', '', $m[1] ) ) : '';
		}
		return $out;
	}

	/**
	 * A stored option that is a list of texts, unpacked without classes;
	 * null where it cannot be read as one.
	 *
	 * @param string $name Option.
	 * @return string[]|null
	 */
	private static function stored_list( $name ) {
		$row = self::calls()->option( $name );
		if ( false === $row ) {
			return array();
		}
		if ( null === $row ) {
			return null;
		}
		$read = AB_MCP_Sync_Canon::unserialized( $row['value'] );
		if ( ! $read['ok'] ) {
			return null;
		}
		if ( '' === $read['value'] ) {
			return array();
		}
		if ( ! is_array( $read['value'] ) ) {
			return null;
		}
		return array_values( array_map( 'strval', array_filter( $read['value'], 'is_scalar' ) ) );
	}

	/**
	 * The SHA-256 and size of a file, null where it cannot be read.
	 *
	 * @param string $path Path.
	 * @return array{bytes:int|null,sha256:string|null}
	 */
	public static function file_hash( $path ) {
		$sha  = is_file( $path ) && is_readable( $path ) ? @hash_file( 'sha256', $path ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a file that cannot be read is not compared.
		$size = is_string( $sha ) ? @filesize( $path ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		return array(
			'bytes'  => is_int( $size ) ? $size : null,
			'sha256' => is_string( $sha ) && is_int( $size ) ? $sha : null,
		);
	}

	/**
	 * Group U but the constants: the versions of PHP and of the database,
	 * whether an external object cache runs, the WordPress block of the
	 * .htaccess and the must-use loader of AlphaBridge by their SHA-256
	 * (absent where there is none; null where it cannot be read).
	 *
	 * @return array<string,mixed>
	 */
	private static function host() {
		global $wpdb;
		$database = null;
		if ( isset( $wpdb ) && is_object( $wpdb ) ) {
			$info     = method_exists( $wpdb, 'db_server_info' ) ? $wpdb->db_server_info() : null;
			$database = is_string( $info ) && '' !== $info ? self::text( $info, null ) : null;
		}
		$mu = defined( 'WPMU_PLUGIN_DIR' ) ? (string) WPMU_PLUGIN_DIR . '/' . self::LOADER : '';
		$loader = '' === $mu || ! file_exists( $mu ) ? 'absent' : self::file_hash( $mu )['sha256'];
		return array(
			'php'          => PHP_VERSION,
			'database'     => $database,
			'object_cache' => (bool) wp_using_ext_object_cache(),
			'htaccess'     => self::htaccess(),
			'mu_loader'    => $loader,
		);
	}

	/**
	 * The WordPress block of the .htaccess beside WordPress, by its SHA-256:
	 * absent without the file, no_block without the block; null where the
	 * file cannot be read or the site lives in another folder than
	 * WordPress (get_home_path() would ask the script of the request); home
	 * and siteurl as stored, past their filters.
	 *
	 * @return string|null
	 */
	public static function htaccess() {
		$paths = array();
		foreach ( array( 'home', 'siteurl' ) as $option ) {
			$row = self::calls()->option( $option );
			if ( ! is_array( $row ) ) {
				return null;
			}
			$paths[] = rtrim( (string) wp_parse_url( $row['value'], PHP_URL_PATH ), '/' );
		}
		if ( $paths[0] !== $paths[1] ) {
			return null;
		}
		$path = ABSPATH . '.htaccess';
		if ( ! file_exists( $path ) ) {
			return 'absent';
		}
		$text = is_file( $path ) && is_readable( $path ) ? @file_get_contents( $path, false, null, 0, 1048577 ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file, read up to a limit.
		if ( ! is_string( $text ) || strlen( $text ) > 1048576 ) {
			return null;
		}
		$block = self::block( $text );
		return null === $block ? 'no_block' : hash( 'sha256', $block );
	}

	/**
	 * The lines between # BEGIN WordPress and # END WordPress, as
	 * extract_from_markers() takes them (each line without its end, joined by
	 * a line feed); null without the block.
	 *
	 * @param string $text The file.
	 * @return string|null
	 */
	public static function block( $text ) {
		$inside = false;
		$out    = array();
		foreach ( explode( "\n", (string) $text ) as $line ) {
			$line = rtrim( $line, "\r" );
			if ( $inside && false !== strpos( $line, '# END WordPress' ) ) {
				return implode( "\n", $out );
			}
			if ( $inside ) {
				$out[] = $line;
			} elseif ( false !== strpos( $line, '# BEGIN WordPress' ) ) {
				$inside = true;
			}
		}
		return null;
	}

	/**
	 * The constants of CONSTANTS this site shows, each defined or not with
	 * its value (shown()); none of NEVER and none whose name AB_MCP_Redactor
	 * redacts (the filter ab_mcp_redact_keys included).
	 *
	 * @return array<string,array{defined:bool,value:mixed}>
	 */
	public static function constants() {
		$extra = AB_MCP_Redactor::extra_keys();
		$out   = array();
		foreach ( self::CONSTANTS as $name ) {
			if ( ! self::shown( $name, $extra ) ) {
				continue;
			}
			$out[ $name ] = array(
				'defined' => defined( $name ),
				'value'   => defined( $name ) ? self::constant_value( constant( $name ) ) : null,
			);
		}
		return $out;
	}

	/**
	 * Whether a constant may be shown: not of NEVER, not a name of a
	 * credential.
	 *
	 * @param string   $name  Constant.
	 * @param string[] $extra AB_MCP_Redactor::extra_keys().
	 * @return bool
	 */
	public static function shown( $name, array $extra ) {
		return ! in_array( strtoupper( (string) $name ), self::NEVER, true ) && ! AB_MCP_Redactor::redacts_key( (string) $name, $extra );
	}

	/**
	 * The value of a constant as a line holds it: a whole number, a bool or
	 * null as it is; a float as its text; a short plain text (PLAIN) as it
	 * is; any other text or value by its SHA-256 only (sha256:…).
	 *
	 * @param mixed $value Value.
	 * @return string|int|bool|null
	 */
	public static function constant_value( $value ) {
		if ( null === $value || is_bool( $value ) || is_int( $value ) ) {
			return $value;
		}
		if ( is_float( $value ) ) {
			return (string) $value;
		}
		if ( is_string( $value ) && 1 === preg_match( self::PLAIN, $value ) ) {
			return $value;
		}
		return 'sha256:' . hash( 'sha256', is_string( $value ) ? $value : AB_MCP_Sync_Canon::encode( $value ) );
	}

	/* ----------------------------------------------------------- units */

	/**
	 * The line of the theme that runs (E2: a unit of its own): the stored
	 * rows of stylesheet and template, each a name of the site (by its
	 * SHA-256 where a credential holds it, held()); null where a row cannot
	 * be read or holds none. The stylesheet is read again after the
	 * template: where it changed in between (a switch of the theme while it
	 * is read), both are null, so that no pair of rows that never stood
	 * together is compared.
	 *
	 * @return array
	 */
	public static function theme_choice() {
		$read = array();
		foreach ( array( 'stylesheet', 'template', 'again' ) as $option ) {
			$row             = self::calls()->option( 'again' === $option ? 'stylesheet' : $option );
			$read[ $option ] = is_array( $row ) && is_string( $row['value'] ) && '' !== $row['value'] ? $row['value'] : null;
		}
		$same = $read['again'] === $read['stylesheet'];
		$out  = array();
		foreach ( array( 'stylesheet', 'template' ) as $option ) {
			$out[ $option ] = null === $read[ $option ] || ! $same ? null : self::path_name( $read[ $option ] );
		}
		return self::line( 'theme_choice', 'theme_choice', $out );
	}

	/**
	 * Whether the theme that runs, and its parent, are the same here as on
	 * the staging copy, each in the same version: here as style.css says now,
	 * there as the lines of its environment say (version of the line of the
	 * theme). The line of a folder that holds several themes names one of
	 * them only, so a theme below such a folder counts as not read.
	 *
	 * @param array[] $staging Lines of the staging site: at least theme_choice and those of kind theme; others are left out.
	 * @return array{is:string,themes:array<string,string>} is: same;
	 *               different, with the themes in another version (folder =>
	 *               name, as style.css here names it), or none of them where
	 *               another theme or parent runs there; unread where one of
	 *               the four versions, or which theme runs, is not known.
	 */
	public static function theme_versions( array $staging ) {
		$answer = static fn( $is, array $themes = array() ): array => array(
			'is'     => $is,
			'themes' => $themes,
		);
		$runs   = array();
		$there  = array();
		foreach ( $staging as $line ) {
			$kind = is_array( $line ) ? $line['env'] ?? '' : '';
			if ( 'theme_choice' === $kind ) {
				$runs[] = $line;
			} elseif ( 'theme' === $kind ) {
				$there[ (string) ( $line['ref'] ?? '' ) ][] = $line['version'] ?? null;
			}
		}
		$here = self::theme_choice();
		$base = self::unit_base( 'theme' );
		if ( 1 !== count( $runs ) || '' !== $base['why'] ) {
			return $answer( 'unread' );
		}
		$other = false;
		foreach ( array( 'stylesheet', 'template' ) as $field ) {
			if ( ! is_string( $here[ $field ] ) || ! is_string( $runs[0][ $field ] ?? null ) ) {
				return $answer( 'unread' );
			}
			$other = $other || $here[ $field ] !== $runs[0][ $field ];
		}
		if ( $other ) {
			return $answer( 'different' );
		}
		$versions = self::theme_dirs( array( $base['dir'] ) );
		$themes   = array();
		foreach ( array_unique( array( $here['stylesheet'], $here['template'] ) ) as $theme ) {
			$mine = $versions[ $theme ] ?? null;
			if ( null === $mine || 1 !== count( $there[ $theme ] ?? array() ) || ! is_string( $there[ $theme ][0] ) || '' === $there[ $theme ][0] ) {
				return $answer( 'unread' );
			}
			if ( $mine !== $there[ $theme ][0] ) {
				$name             = self::head( $base['dir'] . '/' . $theme . '/style.css', array( 'Theme Name' ) )['Theme Name'];
				$themes[ $theme ] = '' === $name ? (string) $theme : $name;
			}
		}
		return $answer( array() === $themes ? 'same' : 'different', $themes );
	}

	/**
	 * One step of units (UNITS, and theme_root): the units of a kind one by
	 * one after the place the part before ended at, each read whole
	 * (read_unit()), with its line and the lines of its entries, as far as the
	 * clock and the room reach. A unit that does not end in time, or whose
	 * lines do not fit, is read anew by the next call (where it had the call
	 * to itself: too large).
	 *
	 * @param string     $kind     A kind of UNITS, or theme_root.
	 * @param array|null $place    Where the part before ended (place()).
	 * @param float      $deadline Until when.
	 * @param int        $room     Lines at most.
	 * @param string     $side     live or staging.
	 * @param bool       $first    No unit read yet in this call (cleared here): it has UNIT_BUDGET seconds of its own at least.
	 * @param bool       $empty    No line in this part yet: a unit whose lines do not fit even so is too large for a part.
	 * @param float|null $own      For began(): the seconds of the first unit instead of UNIT_BUDGET, and only the line of each unit, without those of its files.
	 * @return array{lines:array[],done:bool,after:array|null}
	 */
	private static function unit_step( $kind, $place, $deadline, $room, $side, &$first, $empty, $own = null ) {
		$alone = $first;
		$least = null === $own ? self::UNIT_BUDGET : $own;
		if ( 'theme_root' === $kind ) {
			// The themes of the further roots page by page, by strcmp() of
			// their stylesheets, after the one the part before ended with
			// (by its SHA-256): none left out where they do not fit into one
			// part (GitHub-Codex on free#147, P2).
			$themes = self::theme_roots( $side, $deadline );
			$names  = array_map( 'strval', array_keys( $themes ) );
			$after  = null === $place ? null : self::found(
				$place,
				static function ( $rel ) use ( $names ) {
					return '' === $rel ? $names : array();
				}
			);
			if ( null !== $place && null === $after ) {
				return self::units_done( array( self::root_unit( 'theme', 'moved' ) ) );
			}
			$lines = array();
			$last  = $after;
			foreach ( $themes as $name => $line ) {
				if ( null !== $after && strcmp( (string) $name, $after ) <= 0 ) {
					continue;
				}
				if ( count( $lines ) >= $room ) {
					return array(
						'lines' => $lines,
						'done'  => false,
						'after' => self::place( (string) $last, false ),
					);
				}
				$lines[] = $line;
				$last    = (string) $name;
			}
			return self::units_done( $lines );
		}
		$base = self::unit_base( $kind );
		if ( '' !== $base['why'] ) {
			return self::units_done( array( self::root_unit( $kind, $base['why'] ) ) );
		}
		$dir = $base['dir'];
		if ( ! is_dir( $dir ) ) {
			// No folder of this kind on this site: no units (a site without a
			// must-use folder) where the folder above lists without it; its
			// place no folder, or not to be addressed (rights, open_basedir),
			// its line says so: not read is not absent (Fable M1, branch 7).
			if ( file_exists( $dir ) || is_link( $dir ) ) {
				return self::units_done( array( self::root_unit( $kind, 'not_a_folder' ) ) );
			}
			return self::units_done( self::absent( $dir ) ? array() : array( self::root_unit( $kind, 'unreadable' ) ) );
		}
		$after = null === $place ? null : self::found(
			$place,
			static function ( $rel ) use ( $dir ) {
				return self::names( '' === $rel ? $dir : $dir . '/' . $rel );
			}
		);
		if ( null !== $place && null === $after ) {
			return self::units_done( array( self::root_unit( $kind, 'moved' ) ) );
		}
		$ctx = self::unit_context( $kind, $dir, $deadline );
		if ( 'attachments_too_many' === $ctx && ! $empty && ( self::$arrival || defined( 'AB_MCP_OWN_COPY' ) ) ) {
			// The next part begins with them and has more time; here its line would say that they were not read.
			return array(
				'lines' => array(),
				'done'  => false,
				'after' => $place,
			);
		}
		if ( is_string( $ctx ) ) {
			return self::units_done( array( self::root_unit( $kind, $ctx ) ) );
		}
		$ctx['began'] = null !== $own;
		$lines = array();
		$last  = $after;
		// The walk of a root of files: with UNIT_BUDGET of its own as the
		// first unit of a call has it, then the time of the call; where it
		// stops, after the last entry it visited (nested()).
		$walk = array(
			'until'   => $alone ? max( (float) $deadline, self::now() + $least ) : (float) $deadline,
			'visited' => 0,
			'last'    => null,
		);
		foreach ( self::candidates( $kind, $dir, $after, $ctx, $walk ) as $candidate ) {
			list( $name, $flag ) = $candidate;
			if ( 'root' === $flag ) {
				// The folder of the kind could not be listed: its line says so,
				// so that no unit of the other side is taken as only there.
				$lines[] = self::root_unit( $kind, 'unreadable' );
				return self::units_done( $lines );
			}
			// Where to go on: after the last entry the walk visited before
			// this one (a skipped one too), else after the last unit read.
			$at = null !== $walk['last'] ? $walk['last'] : $last;
			if ( 'time' === $flag ) {
				return self::units_stop( $lines, $at );
			}
			if ( ( ( array() !== $lines || ! $alone ) && self::now() >= $deadline ) || count( $lines ) >= $room ) {
				return self::units_stop( $lines, $at );
			}
			$until = $alone ? max( (float) $deadline, self::now() + $least ) : $deadline;
			$read  = 'protected' === $flag ? self::protected_read( $dir, $name, $until, $alone, $ctx['attached'] ) : self::read_unit( $kind, $dir, $name, $flag, $side, $until, $alone );
			if ( $read['stopped'] ) {
				return self::units_stop( $lines, $at );
			}
			$of = 'protected' === $flag ? array( self::protected_line( $name, $read ) ) : self::unit_lines( $kind, $name, $read, $ctx );
			$of = null === $own ? $of : array_slice( $of, 0, 1 );
			if ( count( $lines ) + count( $of ) > $room ) {
				if ( array() !== $lines || ! $empty ) {
					return self::units_stop( $lines, $at );
				}
				// Alone in a part its lines do not fit: no entries, no hash.
				$read['complete'] = false;
				$read['hash']     = null;
				$read['cause']    = 'too_many_lines';
				$of               = array_slice( self::unit_lines( $kind, $name, $read, $ctx ), 0, 1 );
			}
			$lines = array_merge( $lines, $of );
			$last  = $name;
			$first = false;
			$alone = false;
			$empty = false;
			// After the first unit, the time of the call bounds the walk too.
			$walk['until'] = (float) $deadline;
		}
		return self::units_done( $lines );
	}

	/**
	 * Whether the folder of a kind that is no folder here is absent for
	 * sure: a folder above it lists without the way to it. A place not to
	 * be addressed (is_dir() and file_exists() false through rights or
	 * open_basedir) is not absent but not read (Fable M1 of branch 7).
	 *
	 * @param string $dir The folder of the kind.
	 * @return bool
	 */
	private static function absent( $dir ) {
		$child = rtrim( (string) $dir, '/' );
		while ( '' !== $child && dirname( $child ) !== $child ) {
			$parent = dirname( $child );
			$names  = self::names( $parent );
			if ( null !== $names ) {
				return ! in_array( basename( $child ), $names, true );
			}
			if ( file_exists( $parent ) || is_link( $parent ) ) {
				return false;
			}
			$child = $parent;
		}
		return false;
	}

	/**
	 * @param array[] $lines Lines.
	 * @return array{lines:array[],done:bool,after:null} A step of units read to its end.
	 */
	private static function units_done( array $lines ) {
		return array(
			'lines' => $lines,
			'done'  => true,
			'after' => null,
		);
	}

	/**
	 * @param array[]     $lines Lines.
	 * @param string|null $last  The last unit read.
	 * @return array{lines:array[],done:bool,after:array|null} A step of units that goes on after $last.
	 */
	private static function units_stop( array $lines, $last ) {
		return array(
			'lines' => $lines,
			'done'  => false,
			'after' => self::place( $last ),
		);
	}

	/**
	 * The hash of the files of a unit of this site, read now and whole as the
	 * report reads it (AB_MCP_Sync_File_Manifest::unit(), the budget of one
	 * unit, UNIT_BUDGET): the hash a plan of the code binds for a plugin or
	 * theme a person chose staging_wins for (Z8b limit 13,
	 * AB_MCP_Sync_Push::chosen_code()). Null where its folder or the unit is
	 * not read whole, or it is locked by what it holds.
	 *
	 * @param string $kind A kind of UNITS.
	 * @param string $ref  The unit, below the folder of its kind.
	 * @return string|null
	 */
	public static function unit_hash_now( $kind, $ref ) {
		$base = in_array( $kind, self::UNITS, true ) ? self::unit_base( $kind ) : array( 'dir' => '', 'why' => 'unknown' );
		$now  = self::now();
		if ( '' !== $base['why'] || '' === $base['dir'] || '' === (string) $ref || ! is_finite( $now ) ) {
			return null;
		}
		$read = AB_MCP_Sync_File_Manifest::unit( $base['dir'], (string) $ref, 'live', $now + self::UNIT_BUDGET, true, $kind );
		return true === $read['complete'] && null === $read['lock'] && is_string( $read['hash'] ) ? $read['hash'] : null;
	}

	/**
	 * The folder of a kind of units, or why it is not read: the folder of
	 * the plugins, the standard root of the themes, the must-use folder, the
	 * languages, the fonts, the uploads (root_dir()).
	 *
	 * @param string $kind A kind of UNITS.
	 * @return array{dir:string,why:string}
	 */
	public static function unit_base( $kind ) {
		$constant = array(
			'plugin'    => 'WP_PLUGIN_DIR',
			'mu_plugin' => 'WPMU_PLUGIN_DIR',
		);
		if ( isset( $constant[ $kind ] ) ) {
			return defined( $constant[ $kind ] ) ? array( 'dir' => rtrim( (string) constant( $constant[ $kind ] ), '/' ), 'why' => '' ) : array( 'dir' => '', 'why' => 'unknown' );
		}
		if ( 'theme' === $kind ) {
			// The one root a theme is read from, as the manifest takes it (E2).
			$root = AB_MCP_Sync_File_Manifest::theme_root();
			return null !== $root ? array( 'dir' => rtrim( $root, '/' ), 'why' => '' ) : array( 'dir' => '', 'why' => 'unknown' );
		}
		$root = array(
			'language' => 'languages',
			'font'     => 'fonts',
			'upload'   => 'uploads',
		);
		return self::root_dir( $root[ $kind ] );
	}

	/**
	 * What the units of a kind need besides their files, read once a step:
	 * the main files of the plugins with their versions and which run; the
	 * versions of the themes; the paths of the file lists of the attachments
	 * (the uploads). A text where it cannot be read (why).
	 *
	 * @param string $kind     Kind.
	 * @param string $dir      Its folder.
	 * @param float  $deadline Until when.
	 * @return array|string
	 */
	private static function unit_context( $kind, $dir, $deadline ) {
		if ( 'plugin' === $kind ) {
			$mains = self::plugin_files( $dir );
			return array(
				'mains'    => $mains,
				'active'   => self::stored_list( 'active_plugins' ),
				'uris'     => self::update_hosts( $dir, array_keys( $mains ) ),
				'requires' => self::requires_of( $dir, array_keys( $mains ) ),
			);
		}
		if ( 'theme' === $kind ) {
			$versions = self::theme_dirs( array( $dir ) );
			$files    = array();
			foreach ( array_keys( $versions ) as $stylesheet ) {
				$files[] = $stylesheet . '/style.css';
			}
			return array(
				'versions' => $versions,
				'uris'     => self::update_hosts( $dir, $files ),
			);
		}
		if ( 'upload' === $kind ) {
			// A path of a list that does not map safely, where the core finds
			// the file (AB_MCP_Sync_Media::unsure()), is a file of an
			// attachment as well: never a unit of the uploads, on one side or
			// on both (GitHub Codex on 3d0ad26f, P1).
			$unsure = array();
			$known  = self::attached( $deadline, $unsure );
			return is_string( $known ) ? $known : array( 'attached' => $known + $unsure );
		}
		return array();
	}

	/**
	 * The units of a kind in the order of the walk (order()), after a path:
	 * each with what it is (unit; unreadable: a folder below the root that
	 * cannot be read; root: the folder of the kind itself cannot be listed,
	 * so what is not there is not known; protected: a protected folder of the
	 * uploads, of which only its line is made, protected_line()). A folder of
	 * version control is a unit, which unit() locks.
	 *
	 * @param string      $kind  Kind.
	 * @param string      $dir   Its folder.
	 * @param string|null $after The last unit the part before read.
	 * @param array       $ctx   unit_context().
	 * @param array       $walk  The walk of a root of files (nested()): until
	 *                           when, how many entries visited, the last one.
	 * @return Generator<array{0:string,1:string}>
	 */
	private static function candidates( $kind, $dir, $after, array $ctx, array &$walk ) {
		if ( in_array( $kind, array( 'plugin', 'theme', 'mu_plugin' ), true ) ) {
			$names = self::names( $dir );
			if ( null === $names ) {
				yield array( '', 'root' );
				return;
			}
			foreach ( $names as $name ) {
				if ( null !== $after && strcmp( $name, $after ) <= 0 ) {
					continue;
				}
				$full = $dir . '/' . $name;
				if ( 'mu_plugin' === $kind ) {
					if ( self::LOADER !== $name ) {
						yield array( $name, 'unit' );
					}
					continue;
				}
				// Plugins and themes as WordPress finds them: no name beginning
				// with a dot; a folder (or a link); a plugin of one file by the
				// head that names it.
				if ( '.' === $name[0] ) {
					continue;
				}
				if ( is_link( $full ) || is_dir( $full ) || ( 'plugin' === $kind && array_key_exists( $name, $ctx['mains'] ) ) ) {
					yield array( $name, 'unit' );
				}
			}
			return;
		}
		$pick = static function ( $rel, $name, $full ) use ( $kind, $ctx ) {
			if ( 'upload' === $kind ) {
				$what = self::upload_pick( $rel, $name, $full, $ctx['attached'] );
				return empty( $ctx['began'] ) || 'into' === $what || ( 'unit' === $what && self::noted_upload( '' === $rel ? $name : $rel . '/' . $name ) ) ? $what : 'skip';
			}
			if ( is_dir( $full ) && ! is_link( $full ) ) {
				// A folder of version control is a unit, which unit() locks.
				return in_array( $name, AB_MCP_Sync_File_Manifest::VCS, true ) ? 'unit' : 'into';
			}
			return 'unit';
		};
		yield from self::nested( $dir, '', $after, $pick, $walk );
	}

	/**
	 * What candidates() does with an entry of the uploads: unit, into or
	 * skip. A file of the server that guards its folder (GUARDS) is a unit
	 * first, wherever it lies, also at the top and where a file list of an
	 * attachment names it, so that the comparison sees it (guarded(); Z8b
	 * limit 12, Codex on F1). Left out: what E1 leaves out at the top
	 * (UPLOADS_TOP, the fonts, the folders of AlphaBridge), a cache of a
	 * builder or a folder WooCommerce writes by itself (UPLOAD_CACHES in any
	 * spelling, as a file system that does not tell the cases apart names it;
	 * counted in the root; Z8b limit 12) and a file WooCommerce writes by
	 * itself beside others (UPLOAD_FILES). Every other folder is gone into,
	 * the year folders and since limit 12 the folders of plugins and themes
	 * as well; a folder of version control is a unit, which unit() locks. A
	 * file is a unit only outside the file lists of the attachments, at the
	 * top as well (a site without year and month folders; GitHub-Codex on
	 * free#147, P2). Before all of it: what lies in a folder of
	 * UPLOAD_PRIVATE is left out, and a protected folder (protected_folder())
	 * is not gone into, protected, so that no name in it is in a line.
	 *
	 * @param string             $rel      The folder of the entry ('' the top).
	 * @param string             $name     Its name.
	 * @param string             $full     Its path.
	 * @param array<string,true> $attached The paths of the file lists of the attachments.
	 * @return string unit, into, protected or skip.
	 */
	private static function upload_pick( $rel, $name, $full, array $attached ) {
		$path   = '' === $rel ? $name : $rel . '/' . $name;
		$folder = is_dir( $full ) && ! is_link( $full );
		if ( self::private_upload( $path, $folder ) ) {
			return 'skip';
		}
		if ( in_array( strtolower( $name ), self::GUARDS, true ) && ! $folder ) {
			return 'unit';
		}
		if ( isset( self::UPLOAD_CACHES[ strtolower( $path ) ] ) || ( '' === $rel && ( in_array( $name, self::UPLOADS_TOP, true ) || 'fonts' === $name || in_array( $name, self::OWN_UPLOADS, true ) || 0 === strpos( $name, self::OWN_UPLOADS_PREFIX ) ) ) ) {
			return 'skip';
		}
		if ( 1 === preg_match( self::UPLOAD_FILES, $path ) && ! $folder ) {
			return 'skip';
		}
		if ( $folder ) {
			return in_array( $name, AB_MCP_Sync_File_Manifest::VCS, true ) ? 'unit' : ( self::protected_folder( $path, $full ) ? 'protected' : 'into' );
		}
		return isset( $attached[ $path ] ) ? 'skip' : 'unit';
	}

	/**
	 * The units below one folder of a root of files, depth first in order(),
	 * after a path. The time of the call is asked before each entry once one
	 * is visited (so that every call moves on): where it is over, the walk
	 * ends with time and the last entry visited, a folder, a skipped entry or
	 * a unit, so that the next call goes on after it; a tree of empty folders
	 * or of files of attachments, which gives no unit, is walked over parts
	 * as well (GitHub-Codex on e9db02d).
	 *
	 * @param string      $base  The root.
	 * @param string      $rel   This folder ('' the root).
	 * @param string|null $after The last unit the part before read.
	 * @param callable    $pick  function( $rel, $name, $full ): unit, into, protected or skip.
	 * @param array       $walk  until, visited, last (candidates()).
	 * @return Generator<array{0:string,1:string}>
	 */
	private static function nested( $base, $rel, $after, callable $pick, array &$walk ) {
		$dir   = '' === $rel ? $base : $base . '/' . $rel;
		$list = self::names( $dir );
		if ( null === $list ) {
			if ( '' === $rel ) {
				// The root itself: what is not there is not known.
				yield array( '', 'root' );
			} elseif ( null === $after || self::order( $rel, $after ) > 0 ) {
				yield array( $rel, 'unreadable' );
			}
			return;
		}
		foreach ( $list as $name ) {
			$path = '' === $rel ? $name : $rel . '/' . $name;
			$into = null;
			if ( null !== $after ) {
				if ( str_starts_with( $after, $path . '/' ) ) {
					$into = $after;
				} elseif ( 0 >= self::order( $path, $after ) ) {
					continue;
				}
			}
			if ( $walk['visited'] > 0 && self::now() >= $walk['until'] ) {
				yield array( (string) $walk['last'], 'time' );
				return;
			}
			++$walk['visited'];
			$what = $pick( $rel, $name, $base . '/' . $path );
			if ( 'skip' === $what ) {
				$walk['last'] = $path;
				continue;
			}
			if ( 'into' === $what ) {
				yield from self::nested( $base, $path, $into, $pick, $walk );
				$walk['last'] = $path;
				continue;
			}
			yield array( $path, $what );
			$walk['last'] = $path;
		}
	}

	/**
	 * Read one unit: AlphaBridge itself shown, not hashed (own, E12); a folder
	 * below a root that cannot be read without a hash; any other through
	 * AB_MCP_Sync_File_Manifest::unit(), which also locks what no manifest
	 * holds.
	 *
	 * @param string $kind     Kind.
	 * @param string $dir      Its folder.
	 * @param string $name     The unit.
	 * @param string $flag     What candidates() said of it.
	 * @param string $side     live or staging.
	 * @param float  $deadline Until when.
	 * @param bool   $first    See unit_step().
	 * @return array As AB_MCP_Sync_File_Manifest::unit(), with own.
	 */
	private static function read_unit( $kind, $dir, $name, $flag, $side, $deadline, $first ) {
		$none = array(
			'form'     => 'other',
			'complete' => false,
			'stopped'  => false,
			'cause'    => null,
			'lock'     => null,
			'hash'     => null,
			'files'    => 0,
			'bytes'    => 0,
			'entries'  => array(),
			'own'      => false,
		);
		if ( in_array( $kind, array( 'plugin', 'mu_plugin' ), true ) && self::own( $dir . '/' . $name ) ) {
			return array(
				'form'     => 'own',
				'complete' => true,
				'own'      => true,
				'version'  => self::own_version( $dir . '/' . $name ),
			) + $none;
		}
		if ( 'unreadable' === $flag ) {
			return array( 'cause' => 'unreadable' ) + $none;
		}
		return array( 'own' => false ) + AB_MCP_Sync_File_Manifest::unit( $dir, $name, $side, $deadline, $first, $kind );
	}

	/**
	 * The version of AlphaBridge itself at a path, from the head of its file
	 * (Version), or of a folder from the first file at its top (by strcmp())
	 * that names a plugin and its version; null where none says it (GitHub-
	 * Codex on ed1e512: a version not known is never «the same»).
	 *
	 * @param string $path Path.
	 * @return string|null
	 */
	private static function own_version( $path ) {
		$files = array( (string) $path );
		if ( is_dir( $path ) ) {
			$files = array();
			foreach ( (array) self::names( $path ) as $name ) {
				if ( '.php' === substr( (string) $name, -4 ) ) {
					$files[] = $path . '/' . $name;
				}
			}
		}
		foreach ( $files as $file ) {
			$head = self::head( $file, array( 'Plugin Name', 'Version' ) );
			if ( '' !== $head['Version'] && ( ! is_dir( $path ) || '' !== $head['Plugin Name'] ) ) {
				return self::name( $head['Version'] );
			}
		}
		return null;
	}

	/**
	 * Whether a path is AlphaBridge itself (Free, Pro, the owner drop-in), by
	 * its identity (AB_MCP_Own_Files::own_file_refusal(), E12).
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	private static function own( $path ) {
		return class_exists( 'AB_MCP_Own_Files' ) && is_wp_error( AB_MCP_Own_Files::own_file_refusal( (string) $path ) );
	}

	/**
	 * What of a protected folder of the uploads belongs to the look of a site
	 * (look()): the size of each such file by its path, for the count and the
	 * sum of its line. No file is opened. A file of an attachment does not
	 * count: it goes with its entry (AB_MCP_Sync_Media::leave()); nor does one
	 * in a private folder below it (kept_entry()).
	 *
	 * @param string             $dir      The folder of the uploads.
	 * @param string             $name     The protected folder, below it.
	 * @param float              $deadline Until when.
	 * @param bool               $first    See unit_step(): not read whole by then, it is not read again.
	 * @param array<string,true> $attached The paths of the file lists of the attachments.
	 * @return array{stopped:bool,sizes:array<string,int>|null} sizes null: not read whole.
	 */
	private static function protected_read( $dir, $name, $deadline, $first, array $attached ) {
		$sizes = array();
		$acc   = array_fill_keys( array( 'attached', 'bytes', 'files', 'skipped' ), 0 ) + array( 'after' => null );
		$end   = self::walk(
			$dir . '/' . $name,
			null,
			$acc,
			$deadline,
			static function ( $in, $file, $rel = '' ) use ( &$sizes, $name, $attached ) {
				$path = $name . '/' . ( '' === $rel ? '' : $rel . '/' ) . $file;
				$full = $in . '/' . $file;
				if ( self::look( $path ) && ! isset( $attached[ $path ] ) && ! self::kept_entry( $path ) && ! is_link( $full ) && is_file( $full ) ) {
					$sizes[ $path ] = (int) @filesize( $full ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a file gone in between has no size.
				}
				return false;
			},
			null,
			true
		);
		return array(
			'stopped' => 'stopped' === $end && ! $first,
			'sizes'   => 'done' === $end ? $sizes : null,
		);
	}

	/**
	 * One sum over the paths and sizes of files, in the order of the walk.
	 *
	 * @param array<string,int> $sizes Path below the uploads => bytes.
	 * @return string SHA-256.
	 */
	private static function sum_of( array $sizes ) {
		uksort( $sizes, array( __CLASS__, 'order' ) );
		$text = '';
		foreach ( $sizes as $path => $size ) {
			$text .= $path . "\0" . (int) $size . "\n";
		}
		return hash( 'sha256', $text );
	}

	/**
	 * The line of a protected folder of the uploads (protected_folder()), so
	 * that the report says that its files stay and takes none of them for
	 * deleted (left_out()): by the SHA-256 of its path, with the name a person
	 * knows it by (shown_folder()) as version, and as mains one sum over the
	 * files of the look in it (none where they were not read whole). No name
	 * of a file and no sum of one. A line of a unit in its form, so that a
	 * version before takes the package: it finds a folder that was not read.
	 *
	 * @param string $name The folder, below the uploads.
	 * @param array  $read protected_read().
	 * @return array
	 */
	private static function protected_line( $name, array $read ) {
		$shown = self::shown_folder( $name );
		return self::line(
			'upload',
			self::hashed( $name ),
			array(
				'active'     => null,
				'bytes'      => 0,
				'complete'   => false,
				'files'      => count( (array) $read['sizes'] ),
				'form'       => 'folder',
				'hash'       => null,
				'lock'       => null,
				'mains'      => null === $read['sizes'] ? array() : array( self::sum_of( $read['sizes'] ) ),
				'mtime'      => null,
				'own'        => false,
				'sha256'     => null,
				'version'    => self::private_upload( $shown ) || self::name( $shown ) !== $shown || null !== self::held( $shown ) ? null : $shown,
				'cause'      => 'by_code',
				'update_uri' => null,
				'requires'   => null,
			)
		);
	}

	/**
	 * The name a person knows a protected folder by: the folder at the top of
	 * the uploads it lies in, as a name further down may be one of a person;
	 * below a year folder the folder itself, three names at most.
	 *
	 * @param string $name The folder, below the uploads.
	 * @return string
	 */
	private static function shown_folder( $name ) {
		$styles = 0 === strpos( strtolower( (string) $name ) . '/', self::UPLOAD_PRIVATE_BUT . '/' );
		return implode( '/', array_slice( explode( '/', (string) $name ), 0, $styles ? 2 : ( self::in_folder( $name . '/' ) ? 1 : 3 ) ) );
	}

	/**
	 * The lines of a unit: its line (named(): by its SHA-256 where its name
	 * holds a credential), then, for a folder read whole under a name a line
	 * holds as it is, its files PER_LINE a line (entries), each path by its
	 * SHA-256 where a credential holds it.
	 *
	 * @param string $kind Kind.
	 * @param string $name The unit.
	 * @param array  $read read_unit().
	 * @param array  $ctx  unit_context().
	 * @return array[]
	 */
	private static function unit_lines( $kind, $name, array $read, array $ctx ) {
		$file   = 'file' === $read['form'] && $read['complete'] && null !== $read['hash'] && isset( $read['entries'][0] ) ? $read['entries'][0] : null;
		$fields = array(
			'active'   => null,
			'bytes'    => (int) $read['bytes'],
			'complete' => (bool) $read['complete'],
			'files'    => (int) $read['files'],
			'form'     => (string) $read['form'],
			'hash'     => $read['hash'],
			'lock'     => $read['lock'],
			'mains'    => null,
			'mtime'    => null === $file ? null : (int) $file[3],
			'own'      => (bool) $read['own'],
			'sha256'   => null === $file ? null : (string) $file[2],
			'version'  => null,
			'cause'    => $read['cause'],
			// The host the head of the unit names for its updates (Z8b branch
			// 4, D1): '' for none; null where it was not read (no plugin or
			// theme, or a unit of a further root of themes).
			'update_uri' => null,
			// The plugins a plugin needs by its heads (Z8b limit 6): null
			// where not read, and for any other kind.
			'requires' => null,
		);
		if ( 'plugin' === $kind ) {
			// Each main file by its name in the unit, with its full reference
			// as active_plugins holds it (a folder loader.php with a main file
			// loader.php: loader.php/loader.php, never loader.php alone;
			// GitHub-Codex on f25da74).
			$mains = array();
			$refs  = array();
			foreach ( $ctx['mains'] as $rel => $version ) {
				$rel = (string) $rel;
				if ( $rel === $name ) {
					$main = $rel;
				} elseif ( 0 === strpos( $rel, $name . '/' ) ) {
					$main = (string) substr( $rel, strlen( $name ) + 1 );
				} else {
					continue;
				}
				$mains[ $main ] = $version;
				$refs[ $main ]  = $rel;
			}
			ksort( $mains, SORT_STRING );
			$fields['mains']      = array_map( array( __CLASS__, 'path_name' ), array_map( 'strval', array_keys( $mains ) ) );
			$fields['version']    = array() === $mains ? null : reset( $mains );
			$fields['update_uri'] = self::unit_host( $ctx, array_values( $refs ) );
			$fields['requires']   = self::unit_requires( $ctx, array_values( $refs ) );
			if ( null !== $ctx['active'] ) {
				$active = array();
				foreach ( array_keys( $mains ) as $main ) {
					if ( in_array( $refs[ $main ], $ctx['active'], true ) ) {
						$active[] = self::path_name( (string) $main );
					}
				}
				$fields['active'] = $active;
			}
		} elseif ( 'mu_plugin' === $kind && ! empty( $read['own'] ) ) {
			$fields['version'] = $read['version'] ?? null;
		} elseif ( 'theme' === $kind ) {
			foreach ( $ctx['versions'] as $stylesheet => $version ) {
				if ( (string) $stylesheet === $name || 0 === strpos( (string) $stylesheet, $name . '/' ) ) {
					$fields['version'] = $version;
					$fields['update_uri'] = self::unit_host( $ctx, array( $stylesheet . '/style.css' ) );
					break;
				}
			}
		}
		$unit  = self::named( $kind, $name, $fields );
		$lines = array( $unit );
		if ( isset( $unit['held'] ) || $unit['ref'] !== $name || 'folder' !== $read['form'] || ! $read['complete'] || null === $read['hash'] ) {
			return $lines;
		}
		foreach ( array_chunk( $read['entries'], self::PER_LINE ) as $i => $chunk ) {
			$entries = array();
			foreach ( $chunk as $entry ) {
				$entries[] = array( self::path_name( (string) $entry[0] ), (int) $entry[1], (string) $entry[2], (int) $entry[3] );
			}
			$lines[] = self::line(
				'entries',
				$kind . ':' . $name . '#' . ( $i + 1 ),
				array(
					'entries' => $entries,
					'seq'     => $i + 1,
					'unit'    => $kind . ':' . $name,
				)
			);
		}
		return $lines;
	}

	/**
	 * The line of a kind of units whose folder was not read (form root, ref
	 * *), with why: so that what was not read shows (fail closed).
	 *
	 * @param string $kind Kind.
	 * @param string $why  A code of UNIT_WHY.
	 * @return array
	 */
	private static function root_unit( $kind, $why ) {
		return self::line(
			$kind,
			'*',
			array(
				'active'   => null,
				'bytes'    => 0,
				'complete' => false,
				'files'    => 0,
				'form'     => 'root',
				'hash'     => null,
				'lock'     => null,
				'mains'    => null,
				'mtime'    => null,
				'own'      => false,
				'sha256'   => null,
				'version'  => null,
				'cause'    => (string) $why,
				'update_uri' => null,
				'requires' => null,
			)
		);
	}

	/**
	 * The lines of the themes of the further roots of themes
	 * (register_theme_directory(), $GLOBALS['wp_theme_directories'] besides
	 * the standard root), each through AB_MCP_Sync_File_Manifest::unit(),
	 * which locks it (code:theme_root, E2) and reads nothing; one whose
	 * stylesheet the standard root has as well is that one. Only that very
	 * stylesheet: an external collection/two beside collection/one of the
	 * standard root is a theme of its own, with its lock (GitHub-Codex on
	 * f25da74).
	 *
	 * @param string $side     live or staging.
	 * @param float  $deadline Until when.
	 * @return array<string,array> Stylesheet => its line, by strcmp().
	 */
	private static function theme_roots( $side, $deadline ) {
		$standard = self::unit_base( 'theme' );
		if ( '' !== $standard['why'] || ! isset( $GLOBALS['wp_theme_directories'] ) || ! is_array( $GLOBALS['wp_theme_directories'] ) ) {
			return array();
		}
		$home   = realpath( $standard['dir'] );
		$others = array();
		foreach ( $GLOBALS['wp_theme_directories'] as $root ) {
			$root = rtrim( (string) $root, '/' );
			$real = realpath( $root );
			if ( false !== $real && $real !== $home ) {
				$others[] = $root;
			}
		}
		$lines = array();
		$seen  = array();
		$here  = self::theme_dirs( array( $standard['dir'] ) );
		foreach ( $others as $root ) {
			$versions = self::theme_dirs( array( $root ) );
			foreach ( $versions as $stylesheet => $version ) {
				if ( array_key_exists( (string) $stylesheet, $here ) || isset( $seen[ (string) $stylesheet ] ) ) {
					continue;
				}
				$seen[ (string) $stylesheet ] = true;
				$read                         = array( 'own' => false ) + AB_MCP_Sync_File_Manifest::unit( $root, (string) $stylesheet, $side, $deadline, false, 'theme' );
				$lines[ (string) $stylesheet ] = self::unit_lines( 'theme', (string) $stylesheet, $read, array( 'versions' => $versions ) )[0];
			}
		}
		uksort( $lines, 'strcmp' );
		return $lines;
	}

	/**
	 * A name of the site in a field or an entry: as it is, or by its SHA-256
	 * where a credential holds it (held()) or a line does not hold it as it
	 * is (name()).
	 *
	 * @param string $name Name.
	 * @return string
	 */
	public static function path_name( $name ) {
		$name = (string) $name;
		return null === self::held( $name ) && self::name( $name ) === $name && 1 !== preg_match( self::HASHED, $name ) ? $name : self::hashed( $name );
	}

	/* ---------------------------------------------------------- tables */

	/**
	 * The tables with the prefix of this site that neither the core nor the
	 * takeover covers, after a name, as far as the clock and the lines
	 * reach; the line tables once the list is read to its end (or could not
	 * be read).
	 *
	 * @param array|null $place    Where the part before ended: the table
	 *                            (without the prefix) as place() keeps it,
	 *                            by the SHA-256 of its name.
	 * @param float      $deadline Until when.
	 * @param int        $room     Lines at most.
	 * @return array{lines:array[],done:bool,after:array|null} after as place() keeps it.
	 */
	public static function table_lines( $place, $deadline, $room ) {
		$names = self::tables();
		// The table the part before ended at, gone since: the list is not read
		// whole (fail closed), as where SHOW TABLES fails.
		$after = null === $names || null === $place ? null : self::found( $place, static fn() => $names );
		if ( null === $names || ( null !== $place && null === $after ) ) {
			return array(
				'lines' => array(
					self::line(
						'tables',
						'tables',
						array(
							'complete' => false,
							'count'    => 0,
						)
					),
				),
				'done'  => true,
				'after' => null,
			);
		}
		global $wpdb;
		$lines = array();
		$last  = $after;
		foreach ( $names as $short ) {
			if ( null !== $after && strcmp( $short, $after ) <= 0 ) {
				continue;
			}
			// One table a part at least, so that each part moves on.
			if ( array() !== $lines && ( count( $lines ) >= (int) $room - 1 || self::now() >= $deadline ) ) {
				return array(
					'lines' => $lines,
					'done'  => false,
					'after' => self::place( $last, false ),
				);
			}
			$table   = $wpdb->prefix . $short;
			$quoted  = '`' . str_replace( '`', '``', $table ) . '`';
			$rows    = $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $quoted ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery -- a name SHOW TABLES gave, quoted.
			$rows    = '' === (string) $wpdb->last_error && is_numeric( $rows ) ? (int) $rows : null;
			$create  = $wpdb->get_row( 'SHOW CREATE TABLE ' . $quoted, ARRAY_N ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery -- the same.
			$schema  = '' === (string) $wpdb->last_error && is_array( $create ) && isset( $create[1] ) && is_string( $create[1] ) ? self::schema( $create[1], $wpdb->prefix ) : null;
			$lines[] = self::named(
				'table',
				$short,
				array(
					'rows'   => $rows,
					'schema' => $schema,
				)
			);
			$last    = $short;
		}
		$lines[] = self::line(
			'tables',
			'tables',
			array(
				'complete' => true,
				'count'    => count( $names ),
			)
		);
		return array(
			'lines' => $lines,
			'done'  => true,
			'after' => null,
		);
	}

	/**
	 * The names (without the prefix) of the tables with the prefix of this
	 * site that are neither of the core ($wpdb->tables()) nor of this plugin
	 * (every one that begins with ab_mcp_: the takeover, the restore points;
	 * each site keeps its own), by strcmp(); null where SHOW TABLES fails.
	 *
	 * @return string[]|null
	 */
	public static function tables() {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
			return null;
		}
		$found = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( '' !== (string) $wpdb->last_error || ! is_array( $found ) ) {
			return null;
		}
		$known = array();
		foreach ( (array) $wpdb->tables( 'all', true ) as $table ) {
			$known[ (string) $table ] = true;
		}
		$out = array();
		foreach ( $found as $table ) {
			$table = (string) $table;
			if ( isset( $known[ $table ] ) || 0 !== strpos( $table, $wpdb->prefix ) || strlen( $table ) === strlen( $wpdb->prefix ) || 0 === strpos( $table, $wpdb->prefix . 'ab_mcp_' ) || AB_MCP_Sync_Exclusions::table( substr( $table, strlen( $wpdb->prefix ) ) ) ) {
				continue;
			}
			$out[] = (string) substr( $table, strlen( $wpdb->prefix ) );
		}
		usort( $out, 'strcmp' );
		return $out;
	}

	/**
	 * The SHA-256 of a SHOW CREATE TABLE without what differs between two
	 * copies of one schema: AUTO_INCREMENT, and the prefix of the site at the
	 * beginning of a name of a table (SCHEMA_NAMES: the table itself, the
	 * table a foreign key references) and of a constraint (MySQL names one
	 * after its table, <table>_ibfk_1). A column, an index and what a text in
	 * quotes says keep their names: a column wp_id is no column id under
	 * another prefix (GitHub-Codex, PR #136, P2).
	 *
	 * @param string $create The statement.
	 * @param string $prefix The prefix of the site.
	 * @return string
	 */
	public static function schema( $create, $prefix ) {
		$text   = (string) preg_replace( '/ AUTO_INCREMENT=[0-9]+/', '', (string) $create );
		$prefix = '`' . (string) $prefix;
		$before = null;
		// A text in quotes, a name in backticks (`` within it), a word: a
		// name right after a word of SCHEMA_NAMES loses the prefix.
		$text = (string) preg_replace_callback(
			"/'(?:[^'\\\\]|\\\\.)*'|`(?:[^`]|``)*`|[A-Za-z_]+/",
			static function ( $match ) use ( $prefix, &$before ) {
				$token = $match[0];
				if ( '`' !== $token[0] ) {
					if ( "'" !== $token[0] ) {
						$before = $token;
					}
					return $token;
				}
				$word   = $before;
				$before = null;
				return in_array( $word, self::SCHEMA_NAMES, true ) && 0 === strpos( $token, $prefix ) ? '`' . substr( $token, strlen( $prefix ) ) : $token;
			},
			$text
		);
		return hash( 'sha256', $text );
	}

	/* ---------------------------------------------------------- roots */

	/**
	 * Count one root as far as the clock reaches.
	 *
	 * @param string $root     A root of ROOTS.
	 * @param array  $state    The state (after, files, bytes, skipped, attached).
	 * @param float  $deadline Until when.
	 * @return array{done:bool,line?:array,state?:array}
	 */
	private static function root( $root, array $state, $deadline ) {
		$place = self::root_dir( $root );
		if ( '' !== $place['why'] ) {
			return array(
				'done' => true,
				'line' => self::files_line( $root, $state, false, $place['why'] ),
			);
		}
		$known = null;
		if ( 'uploads' === $root ) {
			$known = self::attached( $deadline );
			if ( is_string( $known ) ) {
				return array(
					'done' => true,
					'line' => self::files_line( $root, $state, false, $known ),
				);
			}
		}
		if ( ! is_dir( $place['dir'] ) ) {
			return array(
				'done' => true,
				'line' => self::files_line( $root, $state, ! file_exists( $place['dir'] ), file_exists( $place['dir'] ) ? 'not_a_folder' : null ),
			);
		}
		// The place of the part before, found again by its SHA-256; gone
		// since, the root is not counted to its end.
		$dir   = $place['dir'];
		$after = null === $state['after'] ? null : self::found(
			$state['after'],
			static function ( $rel ) use ( $dir ) {
				return self::names( '' === $rel ? $dir : $dir . '/' . $rel );
			}
		);
		if ( null !== $state['after'] && null === $after ) {
			return array(
				'done' => true,
				'line' => self::files_line( $root, $state, false, 'moved' ),
			);
		}
		$state['after'] = $after;
		$walked         = self::walk( $dir, $after, $state, $deadline, self::skip_of( $root ), $known, true );
		if ( 'stopped' === $walked ) {
			$state['after'] = self::place( $state['after'] );
			return array(
				'done'  => false,
				'state' => $state,
			);
		}
		return array(
			'done' => true,
			'line' => self::files_line( $root, $state, 'done' === $walked, 'done' === $walked ? null : 'unreadable' ),
		);
	}

	/**
	 * The line of a root, with the form of the choice of its files
	 * (UPLOADS_FORM, and with it GUARDS_FORM).
	 *
	 * @param string      $root     Root.
	 * @param array       $acc      files, bytes, skipped, attached.
	 * @param bool        $complete Read to its end.
	 * @param string|null $why      Why not.
	 * @return array
	 */
	private static function files_line( $root, array $acc, $complete, $why ) {
		return self::line(
			'files',
			$root,
			array(
				'attached' => (int) $acc['attached'],
				'bytes'    => (int) $acc['bytes'],
				'complete' => (bool) $complete,
				'files'    => (int) $acc['files'],
				'guards'   => self::UPLOADS_FORM,
				'skipped'  => (int) $acc['skipped'],
				'why'      => $complete ? null : $why,
			)
		);
	}

	/**
	 * The folder of a root, or why it is not counted: by_code where code
	 * decides where the uploads or fonts lie (AB_MCP_Sync_Media::uploads(),
	 * a filter on font_dir), unknown where WordPress names no such folder.
	 *
	 * @param string $root Root.
	 * @return array{dir:string,why:string}
	 */
	public static function root_dir( $root ) {
		if ( 'languages' === $root ) {
			return defined( 'WP_LANG_DIR' ) ? array( 'dir' => rtrim( (string) WP_LANG_DIR, '/' ), 'why' => '' ) : array( 'dir' => '', 'why' => 'unknown' );
		}
		if ( 'mu-plugins' === $root ) {
			return defined( 'WPMU_PLUGIN_DIR' ) ? array( 'dir' => rtrim( (string) WPMU_PLUGIN_DIR, '/' ), 'why' => '' ) : array( 'dir' => '', 'why' => 'unknown' );
		}
		$uploads = AB_MCP_Sync_Media::uploads();
		if ( '' !== $uploads['problem'] ) {
			return array(
				'dir' => '',
				'why' => 'by_code' === $uploads['problem'] ? 'by_code' : 'unreadable',
			);
		}
		if ( 'fonts' === $root ) {
			return has_filter( 'font_dir' ) ? array( 'dir' => '', 'why' => 'by_code' ) : array( 'dir' => rtrim( $uploads['dir'], '/' ) . '/fonts', 'why' => '' );
		}
		return array(
			'dir' => rtrim( $uploads['dir'], '/' ),
			'why' => '',
		);
	}

	/**
	 * What of a root is not counted in it (walk() asks it on every level):
	 * in the uploads everything but the caches of builders and what
	 * WooCommerce writes by itself (UPLOAD_CACHES, UPLOAD_FILES; Z8b
	 * limit 12), and what lies in a private or protected folder
	 * (private_upload(), protected_folder()), which are no unit; the rest is
	 * a unit or in one, or left out (the fonts, a root of their own; the
	 * folders of AlphaBridge; what E1 leaves out at the top, UPLOADS_TOP).
	 *
	 * @param string $root Root.
	 * @return callable(string $dir, string $name, string $rel): bool
	 */
	private static function skip_of( $root ) {
		if ( 'uploads' === $root ) {
			$last = array( null, false );
			return static function ( $dir, $name, $rel = '' ) use ( &$last ) {
				$full   = $dir . '/' . $name;
				$path   = '' === $rel ? $name : $rel . '/' . $name;
				$folder = is_dir( $full ) && ! is_link( $full );
				if ( self::cache_way( $path, $folder ) ) {
					return false;
				}
				if ( $folder ) {
					// A protected folder may lie in any other: gone into, but for a root of its own.
					return '' === $rel && ( 'fonts' === $name || in_array( $name, self::OWN_UPLOADS, true ) || 0 === strpos( $name, self::OWN_UPLOADS_PREFIX ) );
				}
				if ( $rel !== $last[0] ) {
					// Asked once for the files of a folder.
					$last = array( $rel, null !== self::protected_above( $path, substr( $dir, 0, strlen( $dir ) - strlen( $rel ) ) ) );
				}
				return ! $last[1] && ! self::private_upload( $path );
			};
		}
		return static function () {
			return false;
		};
	}

	/**
	 * Whether a path of the uploads is a cache of a builder or a folder of
	 * WooCommerce (UPLOAD_CACHES), lies in one, or is a folder on the way to
	 * one, or a file WooCommerce writes by itself beside others
	 * (UPLOAD_FILES), in any spelling.
	 *
	 * @param string $path   A path below the uploads.
	 * @param bool   $folder Whether it is a folder (no link).
	 * @return bool
	 */
	public static function cache_way( $path, $folder ) {
		// In any spelling, as upload_pick() asks (Codex on F1).
		$path = strtolower( (string) $path );
		foreach ( array_keys( self::UPLOAD_CACHES ) as $cache ) {
			if ( $path === $cache || 0 === strpos( $path, $cache . '/' ) || ( $folder && 0 === strpos( $cache, $path . '/' ) ) ) {
				return true;
			}
		}
		return ! $folder && 1 === preg_match( self::UPLOAD_FILES, $path );
	}

	/**
	 * Whether a path of the uploads is a folder of UPLOAD_PRIVATE or lies in
	 * one, in any spelling. An image right in the uploads is no folder,
	 * whatever its name begins with.
	 *
	 * @param string $path   A path below the uploads.
	 * @param bool   $folder Whether it is a folder (no link): one on the way to UPLOAD_PRIVATE_BUT is not private itself, what lies right in it is.
	 * @return bool
	 */
	public static function private_upload( $path, $folder = false ) {
		static $private = null;
		$path = strtolower( (string) $path );
		if ( ! $folder && false === strpos( $path, '/' ) && self::look( $path ) ) {
			return false;
		}
		if ( $path === self::UPLOAD_PRIVATE_BUT || 0 === strpos( $path, self::UPLOAD_PRIVATE_BUT . '/' ) || ( $folder && 0 === strpos( self::UPLOAD_PRIVATE_BUT, $path . '/' ) ) ) {
			return false;
		}
		$private = $private ?? '#^(?:' . implode( '|', array_map( static fn( $name ): string => str_replace( '\*', '[^/]*', preg_quote( $name, '#' ) ), array_keys( self::UPLOAD_PRIVATE ) ) ) . ')(?:/|\z)#';
		return 1 === preg_match( $private, $path );
	}

	/**
	 * Whether a file of UPLOAD_GUARDS lies right in a folder of the uploads
	 * and protects it with all below: not at the top, in a year folder or in
	 * a month folder of one, where a host or a plugin for security lays such
	 * a file for the whole media library, nor in the folder of the files a
	 * product sells (UPLOAD_SHOP). A folder is listed once in a request for
	 * all that lies in it, and again once it changed: its time says so, but
	 * for one of this very second.
	 *
	 * @param string $path The folder, below the uploads.
	 * @param string $full Its path on this server.
	 * @return bool
	 */
	private static function protected_folder( $path, $full ) {
		static $known = array();
		if ( ! self::may_protect( $path ) ) {
			return false;
		}
		clearstatcache( true, $full );
		$at = @filemtime( $full ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a folder that is not there protects nothing.
		if ( isset( $known[ $full ] ) && $known[ $full ][0] === $at ) {
			return $known[ $full ][1];
		}
		$is = false;
		foreach ( (array) self::names( $full ) as $name ) {
			if ( in_array( strtolower( (string) $name ), self::UPLOAD_GUARDS, true ) && ( is_link( $full . '/' . $name ) || ! is_dir( $full . '/' . $name ) ) ) {
				$is = true;
				break;
			}
		}
		if ( false !== $at && $at < time() - 1 ) {
			$known[ $full ] = array( $at, $is );
		}
		return $is;
	}

	/**
	 * Whether a file of UPLOAD_GUARDS in a folder of the uploads protects it
	 * (protected_folder()): not at the top, in a year folder, in a month
	 * folder of one or in UPLOAD_SHOP.
	 *
	 * @param string $path The folder, below the uploads.
	 * @return bool
	 */
	private static function may_protect( $path ) {
		return '' !== (string) $path && 1 !== preg_match( '#^[0-9]{4}(?:/[0-9]{2})?\z#', (string) $path ) && ! self::in_shop( $path );
	}

	/**
	 * The first folder on the way to a file of the uploads that is protected
	 * on this site (protected_folder()), or null.
	 *
	 * @param string      $path A path below the uploads.
	 * @param string|null $dir  The folder of the uploads; null: of this site.
	 * @return string|null
	 */
	private static function protected_above( $path, $dir = null ) {
		$above = '';
		foreach ( array_slice( explode( '/', (string) $path ), 0, -1 ) as $name ) {
			$above = '' === $above ? $name : $above . '/' . $name;
			if ( ! self::may_protect( $above ) ) {
				continue;
			}
			// Asked only here: an ordinary image lies in no such folder.
			$dir = null === $dir ? self::root_dir( 'uploads' )['dir'] : $dir;
			if ( '' !== $dir && self::protected_folder( $above, rtrim( $dir, '/' ) . '/' . $above ) ) {
				return $above;
			}
		}
		return null;
	}

	/**
	 * Whether the takeover leaves an attachment to its site for the folder
	 * its file lies in, whatever shows it: a cache of a builder or a folder
	 * of WooCommerce (cache_way()), or a private folder (private_upload()).
	 * Its type is not asked: what a person laid in the media library goes
	 * live. One in a protected folder goes where a page shows it
	 * (protected_upload(), AB_MCP_Sync_Media::leave()).
	 *
	 * @param string $path The file, below the uploads.
	 * @return bool
	 */
	public static function kept_entry( $path ) {
		return self::cache_way( $path, false ) || self::private_upload( $path );
	}

	/**
	 * Whether a file of the uploads lies in a folder this site or the other
	 * one protects (protected_folder(), protected_in()).
	 *
	 * @param string             $path  The file, below the uploads.
	 * @param array<string,true> $there protected_in() of the other site.
	 * @return bool
	 */
	public static function protected_upload( $path, array $there = array() ) {
		if ( null !== self::protected_above( $path ) ) {
			return true;
		}
		for ( $up = dirname( (string) $path ); array() !== $there && '.' !== $up && '/' !== $up; $up = dirname( $up ) ) {
			if ( isset( $there[ self::hashed( $up ) ] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The folders of the uploads a site has protected (protected_folder()),
	 * as its lines of the environment and the field guards of its inventory
	 * (AB_MCP_Sync_Media::guards_field()) say it: each by its SHA-256. A
	 * version before has no line of such a folder, but one of each file in it.
	 *
	 * @param array[]      $lines Its lines of the environment (none without one).
	 * @param array[]|null $field The field guards, null without it.
	 * @return array<string,true>
	 */
	public static function protected_in( array $lines, $field = null ) {
		$out = array();
		foreach ( $lines as $line ) {
			if ( 'upload' !== ( $line['env'] ?? null ) || ! isset( $line['ref'] ) ) {
				continue;
			}
			$ref = (string) $line['ref'];
			if ( self::names_folder( $line ) ) {
				$out[ $ref ] = true;
			} elseif ( in_array( strtolower( basename( $ref ) ), self::UPLOAD_GUARDS, true ) && false !== strpos( $ref, '/' ) && self::may_protect( dirname( $ref ) ) ) {
				$out[ self::hashed( dirname( $ref ) ) ] = true;
			}
		}
		foreach ( (array) $field as $entry ) {
			$folder = rtrim( (string) $entry[0], '/' );
			if ( self::may_protect( $folder ) ) {
				$out[ self::hashed( $folder ) ] = true;
			}
		}
		return $out;
	}

	/**
	 * Whether a line of the uploads is that of a protected folder
	 * (protected_line()).
	 *
	 * @param array $line The line.
	 * @return bool
	 */
	private static function names_folder( array $line ) {
		return 'folder' === ( $line['form'] ?? null ) && is_array( $line['mains'] ?? null );
	}

	/**
	 * Whether a path of the uploads lies in the folder of the files a product
	 * sells (UPLOAD_SHOP), or is it, in any spelling.
	 *
	 * @param string $path A path below the uploads.
	 * @return bool
	 */
	private static function in_shop( $path ) {
		return 0 === strpos( strtolower( (string) $path ) . '/', self::UPLOAD_SHOP . '/' );
	}

	/**
	 * Whether a file of the uploads in no file list of an attachment is of a
	 * type that belongs to the look of a site (UPLOAD_LOOK), by its name.
	 *
	 * @param string $path A path below the uploads.
	 * @return bool
	 */
	public static function look( $path ) {
		return self::in_shop( $path ) || in_array( strtolower( (string) pathinfo( (string) $path, PATHINFO_EXTENSION ) ), self::UPLOAD_LOOK, true );
	}

	/**
	 * Whether a file of the uploads in no file list of an attachment may go
	 * from the staging site to the live site, as this site has it: of a type
	 * of the look, in no private folder, none protected here, no cache. A
	 * package of the staging site holds no other (AB_MCP_Sync_Export), and
	 * the live site takes no other.
	 *
	 * @param string $path A path below the uploads.
	 * @return bool
	 */
	public static function loose_upload( $path ) {
		return self::look( $path ) && ! self::kept_entry( $path ) && ! self::protected_upload( $path );
	}

	/**
	 * The paths (relative to the uploads) the file lists of the attachments
	 * of this site name (AB_MCP_Sync_Media::reverse()), or why the uploads
	 * cannot be counted against them: attachments_unreadable where a list
	 * could not be read whole, attachments_too_many past MAX_ATTACHED or
	 * where reading them takes more than half of what is left of the budget.
	 *
	 * @param float              $deadline Until when.
	 * @param array<string,true> $unsure   Set to the paths of files of a list
	 *                                     that do not map safely under the
	 *                                     uploads (AB_MCP_Sync_Media::unsure()).
	 * @return array<string,true>|string
	 */
	private static function attached( $deadline, &$unsure = array() ) {
		$unsure = array();

		$start = self::now();
		$half  = $start + max( 0.0, ( $deadline - $start ) / 2 );
		$paths = array();
		$after = 0;
		do {
			$page = self::calls()->attached( $after, AB_MCP_Sync_Rows::MAX_PAGE );
			if ( null === $page || ! $page['complete'] ) {
				return 'attachments_unreadable';
			}
			foreach ( array_keys( $page['paths'] ) as $path ) {
				$paths[ (string) $path ] = true;
			}
			foreach ( $page['unsure'] ?? array() as $path ) {
				$unsure[ (string) $path ] = true;
			}
			if ( count( $paths ) > self::MAX_ATTACHED || ( null !== $page['cursor'] && self::now() >= $half ) ) {
				return 'attachments_too_many';
			}
			$after = $page['cursor'];
		} while ( null !== $after );
		return $paths;
	}

	/**
	 * The line of the file lists of the attachments by folder: a file of the
	 * uploads is a unit only outside them (candidates()), so the side
	 * without its line may hold it as a file of an attachment (compare(),
	 * M2 of Z8b branch 7). Each folder a file may be a unit in (the top, the
	 * first two folders of a path, also outside the year folders since Z8b
	 * limit 12: attached_group()) by its SHA-256,
	 * with the SHA-256 of its paths; complete false with why where they are
	 * not read whole or are more than MAX_GROUPS. A folder that holds a path
	 * of a list that does not map safely under the uploads is unsure: its
	 * list is not complete (Codex, astra round of branch 7, point 1).
	 *
	 * @param float $deadline Until when.
	 * @return array
	 */
	private static function attached_line( $deadline ) {
		$unsure = array();
		$known  = self::attached( $deadline, $unsure );
		$by     = self::attached_groups( is_array( $known ) ? array_keys( $known ) : array() );
		$open   = self::attached_groups( array_keys( $unsure ) );
		$why    = is_string( $known ) ? $known : ( count( $by + $open ) > self::MAX_GROUPS ? 'attachments_too_many' : null );
		$groups = array();
		foreach ( null === $why ? $by : array() as $group => $paths ) {
			sort( $paths, SORT_STRING );
			$groups[] = hash( 'sha256', (string) $group ) . ':' . hash( 'sha256', implode( "\0", $paths ) );
		}
		sort( $groups, SORT_STRING );
		$folders = array_map( static fn( $group ) => hash( 'sha256', (string) $group ), array_keys( $open ) );
		sort( $folders, SORT_STRING );
		return self::line(
			'attached',
			'uploads',
			array(
				'cause'    => $why,
				'complete' => null === $why,
				'groups'   => null === $why ? $groups : null,
				'unsure'   => null === $why ? $folders : null,
			)
		);
	}

	/**
	 * The paths of the uploads by the folder they are summed in
	 * (attached_group()): every path, as a file may be a unit in every
	 * folder (candidates(); outside the year folders since Z8b limit 12, so
	 * that a list there is never left out, and two left out never the same).
	 *
	 * @param string[] $paths Paths below the uploads.
	 * @return array<string,string[]>
	 */
	private static function attached_groups( array $paths ) {
		$by = array();
		foreach ( $paths as $path ) {
			$by[ self::attached_group( (string) $path ) ][] = (string) $path;
		}
		return $by;
	}

	/**
	 * The folder a path of the uploads is summed in with the file lists of
	 * the attachments (attached_line()): its first two folders, '' at the top.
	 *
	 * @param string $path A path below the uploads.
	 * @return string
	 */
	private static function attached_group( $path ) {
		$parts = explode( '/', (string) $path );
		array_pop( $parts );
		return implode( '/', array_slice( $parts, 0, 2 ) );
	}

	/**
	 * Count the files under a folder, depth first in order(), after a path,
	 * until the clock says stop: each regular file (one of $known counted as
	 * attached instead), each link (not followed) and anything else as
	 * skipped. $acc carries the counts and, where it stopped, after.
	 *
	 * @param string                  $base     The folder of the root.
	 * @param string|null             $after    The path the part before ended with.
	 * @param array                   $acc      files, bytes, skipped, attached, after.
	 * @param float                   $deadline Until when.
	 * @param callable                $skip     What not to count: of the top level, or of every level with $deep.
	 * @param array<string,true>|null $known    Paths counted as attached.
	 * @param bool                    $deep     Whether $skip is asked below the top level as well, with the folder of the entry.
	 * @return string done, stopped or unreadable.
	 */
	public static function walk( $base, $after, array &$acc, $deadline, callable $skip, $known = null, $deep = false ) {
		$tick = 0;
		$from = null === $after ? null : (string) $after;
		return self::walk_in( rtrim( (string) $base, '/' ), '', $from, $acc, (float) $deadline, $skip, $known, $tick, $from, (bool) $deep );
	}

	/**
	 * One folder of walk().
	 *
	 * @param string                  $base     Root folder.
	 * @param string                  $rel      This folder, relative ('' the root).
	 * @param string|null             $after    See walk().
	 * @param array                   $acc      See walk().
	 * @param float                   $deadline See walk().
	 * @param callable                $skip     See walk().
	 * @param array<string,true>|null $known    See walk().
	 * @param int                     $tick     Entries since the clock was asked.
	 * @param string|null             $from     Where this call began: it stops only once it moved on from there.
	 * @param bool                    $deep     See walk().
	 * @return string
	 */
	private static function walk_in( $base, $rel, $after, array &$acc, $deadline, callable $skip, $known, &$tick, $from, $deep = false ) {
		$dir   = '' === $rel ? $base : $base . '/' . $rel;
		$names = self::names( $dir );
		if ( null === $names ) {
			return 'unreadable';
		}
		foreach ( $names as $name ) {
			if ( ( '' === $rel || $deep ) && $skip( $dir, $name, $rel ) ) {
				continue;
			}
			$path = '' === $rel ? $name : $rel . '/' . $name;
			$full = $base . '/' . $path;
			$into = null;
			if ( null !== $after ) {
				if ( 0 === strpos( $after, $path . '/' ) ) {
					$into = $after;
				} elseif ( self::order( $path, $after ) <= 0 ) {
					continue;
				}
			}
			if ( ++$tick >= self::TICK ) {
				$tick = 0;
				// Only once it moved on: a call that counted nothing yet (a
				// tree of folders without a file) goes on until it has.
				if ( self::now() >= $deadline && $acc['after'] !== $from ) {
					return 'stopped';
				}
			}
			if ( is_link( $full ) ) {
				++$acc['skipped'];
				$acc['after'] = $path;
				continue;
			}
			if ( is_dir( $full ) ) {
				$in = self::walk_in( $base, $path, $into, $acc, $deadline, $skip, $known, $tick, $from, $deep );
				if ( 'done' !== $in ) {
					return $in;
				}
				// A folder counted to its end: the next part goes on after it.
				$acc['after'] = $path;
				continue;
			}
			if ( is_file( $full ) ) {
				if ( null !== $known && isset( $known[ $path ] ) ) {
					++$acc['attached'];
				} else {
					$size = @filesize( $full ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a file gone in between counts as skipped.
					if ( is_int( $size ) ) {
						++$acc['files'];
						$acc['bytes'] += $size;
					} else {
						++$acc['skipped'];
					}
				}
			} else {
				++$acc['skipped'];
			}
			$acc['after'] = $path;
		}
		return 'done';
	}

	/**
	 * The order of the walk: two relative paths by their parts, each part
	 * by strcmp(), a folder before what is in it.
	 *
	 * @param string $a Path.
	 * @param string $b Path.
	 * @return int -1, 0 or 1.
	 */
	public static function order( $a, $b ) {
		$x = explode( '/', (string) $a );
		$y = explode( '/', (string) $b );
		$n = min( count( $x ), count( $y ) );
		for ( $i = 0; $i < $n; $i++ ) {
			$by = strcmp( $x[ $i ], $y[ $i ] );
			if ( 0 !== $by ) {
				return $by < 0 ? -1 : 1;
			}
		}
		return count( $x ) <=> count( $y );
	}

	/**
	 * The names in a folder by strcmp(), without . and ..; null where it
	 * cannot be read.
	 *
	 * @param string $dir Folder.
	 * @return string[]|null
	 */
	private static function names( $dir ) {
		$names = @scandir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a folder that cannot be read makes its root incomplete.
		if ( ! is_array( $names ) ) {
			return null;
		}
		$names = array_values( array_diff( array_map( 'strval', $names ), array( '.', '..' ) ) );
		usort( $names, 'strcmp' );
		return $names;
	}

	/* ------------------------------------------------------------ lines */

	/**
	 * A line.
	 *
	 * @param string $env    Kind.
	 * @param string $ref    Ref.
	 * @param array  $fields Fields.
	 * @return array
	 */
	private static function line( $env, $ref, array $fields ) {
		$line = array(
			'env' => (string) $env,
			'ref' => (string) $ref,
		) + $fields;
		ksort( $line );
		return $line;
	}

	/**
	 * Lines by ref, strcmp().
	 *
	 * @param array[] $lines Lines.
	 * @return array[]
	 */
	private static function sorted( array $lines ) {
		usort(
			$lines,
			static function ( $a, $b ) {
				return strcmp( $a['ref'], $b['ref'] );
			}
		);
		return $lines;
	}

	/**
	 * A text as a line holds it: as it is where it is UTF-8 without a
	 * control character and no longer than MAX_TEXT, else by its SHA-256
	 * (hashed(): the same on both sides, and itself such a text, so that a
	 * line with it keeps its structure; Codex, round 1 of branch 7, C6).
	 *
	 * @param string $name Name or value.
	 * @return string
	 */
	public static function name( $name ) {
		$name = (string) $name;
		return 1 === preg_match( '//u', $name ) && 1 !== preg_match( '/[\x00-\x1F\x7F]/', $name ) && strlen( $name ) <= self::MAX_TEXT ? $name : self::hashed( $name );
	}

	/**
	 * A name or a value by its SHA-256: sha256: and the hex.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	public static function hashed( $name ) {
		return 'sha256:' . hash( 'sha256', (string) $name );
	}

	/**
	 * Why a name of the site is held by the rules of this site, or null:
	 * over the whole name (a path with its folders, a table with its whole
	 * name), the check the import runs over each name of a line of the
	 * inventory (AB_MCP_Sync_Import::held_code(): the content check of the
	 * credential check and the net over the raw name, with the names of the
	 * filter ab_mcp_redact_keys): a field of a credential written into it
	 * (password=…, also encoded), or a name that does not read to its end
	 * (deeper than the check or the net reads); and, a name of the site
	 * being no prose, the name of a credential at any place in it right
	 * before an =, a :, a ; or a quote, whatever follows
	 * (AB_MCP_Sync_Net::keyed(): note:password:…, password:;…, x.token = …,
	 * s:8:"password";…; Codex, rounds 2 and 3 of branch 7, A1). The content
	 * check holds what neither holds: a field of a form as the HTML API of
	 * the core reads it (<button name=password>). A name is the name of a file, a folder or a table, as a
	 * slug is that of a post: «reset-password» or «woocommerce_api_keys»
	 * holds nothing (Codex, round 1 of branch 7, A1); «reset-password:guide.php»
	 * is held as well (fail closed).
	 *
	 * @param string        $name  Name.
	 * @param string[]|null $extra AB_MCP_Redactor::extra_keys() (read when null).
	 * @return string|null A code of HELD.
	 */
	public static function held( $name, $extra = null ) {
		$extra = is_array( $extra ) ? $extra : AB_MCP_Redactor::extra_keys();
		$check = AB_MCP_Sync_Credentials::unit( '', (string) $name, $extra );
		if ( 'mixed' === $check['state'] ) {
			return 'credential_field';
		}
		if ( 'unreadable' === $check['state'] ) {
			return 'unreadable_name';
		}
		$net = AB_MCP_Sync_Net::over_name( (string) $name, $extra, true );
		if ( 'credential' === $net ) {
			return 'credential_field';
		}
		return 'unreadable' === $net ? 'unreadable_name' : null;
	}

	/**
	 * The line of a name of the site (NAMED): its ref the name where nothing
	 * holds it (held()) and a line holds it as it is (name(), not of the form
	 * of a hash), else its SHA-256 (hashed()), with held, why, where a
	 * credential holds it.
	 *
	 * @param string $env    Kind.
	 * @param string $name   Name.
	 * @param array  $fields Fields.
	 * @return array
	 */
	private static function named( $env, $name, array $fields ) {
		$name = (string) $name;
		$held = self::held( $name );
		if ( null !== $held ) {
			return self::reduced( self::line( $env, self::hashed( $name ), $fields ), $held );
		}
		return self::line( $env, '' !== $name && self::name( $name ) === $name && 1 !== preg_match( self::HASHED, $name ) ? $name : self::hashed( $name ), $fields );
	}

	/**
	 * A line whose name is held, by the SHA-256 of its name and why.
	 *
	 * @param array  $line Line, its ref the name.
	 * @param string $code A code of HELD.
	 * @return array
	 */
	private static function reduced( array $line, $code ) {
		if ( 1 !== preg_match( self::HASHED, (string) $line['ref'] ) ) {
			$line['ref'] = self::hashed( $line['ref'] );
		}
		$line['held'] = (string) $code;
		ksort( $line );
		return $line;
	}

	/**
	 * Why a line of a package of the environment is held on this site, or
	 * null: a line of a name the staging site held already says why; another
	 * one by its name (held()), by the rules of this site. For the import
	 * (AB_MCP_Sync_Import, its list of held objects).
	 *
	 * @param array    $line  Line (shaped()).
	 * @param string[] $extra AB_MCP_Redactor::extra_keys().
	 * @return string|null
	 */
	public static function held_line( array $line, array $extra ) {
		if ( ! in_array( $line['env'], self::NAMED, true ) ) {
			return null;
		}
		if ( isset( $line['held'] ) ) {
			return (string) $line['held'];
		}
		return 1 === preg_match( self::HASHED, $line['ref'] ) ? null : self::held( $line['ref'], $extra );
	}

	/**
	 * The lines of a package of the environment as this site shows them:
	 * a line the import listed as held here (kind, SHA-256 of its ref in the
	 * spelling of AB_MCP_Sync_Canon::encode(), code) by the SHA-256 of its
	 * name, with why; a constant this site does not show (shown(), by its
	 * rules) with its value not shown, whatever the staging site showed
	 * (GitHub-Codex, PR #136, P2). For the report, before it stores or shows
	 * a line (AB_MCP_Sync_Report::environment()).
	 *
	 * With a deadline (AB_MCP_Sync_Deadline, R12 of Z8b branch 5) each entry
	 * of the list and each line, and each name checked by the rules
	 * (names_held()), only while it is not over; its stop is the answer (a
	 * WP_Error), never lines held or shown otherwise. The check of one name
	 * by the rules (held()) is one step.
	 *
	 * @param array[]       $lines    Lines.
	 * @param array[]       $held     The list of held objects of the import.
	 * @param string[]|null $extra    AB_MCP_Redactor::extra_keys() (read when null).
	 * @param mixed|null    $deadline Null, or a deadline of AB_MCP_Sync_Deadline::at().
	 * @return array[]|WP_Error
	 */
	public static function held_here( array $lines, array $held, $extra = null, $deadline = null ) {
		$left = AB_MCP_Sync_Deadline::left( $deadline );
		if ( true !== $left ) {
			return $left;
		}
		$extra = is_array( $extra ) ? $extra : AB_MCP_Redactor::extra_keys();
		$codes = array();
		foreach ( $held as $one ) {
			$left = AB_MCP_Sync_Deadline::left( $deadline );
			if ( true !== $left ) {
				return $left;
			}
			if ( is_array( $one ) && isset( $one[0], $one[1], $one[2] ) ) {
				$codes[ $one[0] . "\0" . $one[1] ] = (string) $one[2];
			}
		}
		$out = array();
		foreach ( $lines as $line ) {
			$left = AB_MCP_Sync_Deadline::left( $deadline );
			if ( true !== $left ) {
				return $left;
			}
			$key   = is_array( $line ) && isset( $line['env'], $line['ref'] ) ? $line['env'] . "\0" . hash( 'sha256', AB_MCP_Sync_Canon::encode( $line['ref'] ) ) : null;
			if ( null !== $key && 'host' === $line['env'] && 0 === strpos( (string) $line['ref'], 'constant:' ) && ! self::shown( substr( (string) $line['ref'], 9 ), $extra ) ) {
				$line['value'] = 'not shown';
			}
			$out[] = null !== $key && ! isset( $line['held'] ) && isset( $codes[ $key ] ) && in_array( $line['env'], self::NAMED, true ) ? self::reduced( $line, $codes[ $key ] ) : $line;
		}
		return self::names_held( $out, static fn( $name ) => null !== self::held( $name, $extra ), $deadline );
	}

	/**
	 * The names inside lines held by a rule (the paths of entries, the themes
	 * of the theme that runs, the main files of a plugin and those that run):
	 * each such name by its SHA-256, and no entries of a unit whose line is
	 * held (its paths would name it again). Under a deadline (R12 of Z8b
	 * branch 5) each line and each name of an entry only while it is not
	 * over; its stop is the answer.
	 *
	 * @param array[]    $lines    Lines.
	 * @param callable   $held     function( string $name ): bool, whether a rule holds a name.
	 * @param mixed|null $deadline Null, or a deadline of AB_MCP_Sync_Deadline::at().
	 * @return array[]|WP_Error
	 */
	private static function names_held( array $lines, callable $held, $deadline = null ) {
		$units = array();
		foreach ( $lines as $line ) {
			$left = AB_MCP_Sync_Deadline::left( $deadline );
			if ( true !== $left ) {
				return $left;
			}
			if ( is_array( $line ) && isset( $line['env'], $line['held'] ) && in_array( $line['env'], self::UNITS, true ) ) {
				$units[ (string) $line['ref'] ] = $line['env'];
			}
		}
		$hash = static function ( $name ) use ( $held ) {
			$name = (string) $name;
			return 1 !== preg_match( self::HASHED, $name ) && $held( $name ) ? self::hashed( $name ) : $name;
		};
		$out = array();
		foreach ( $lines as $line ) {
			$left = AB_MCP_Sync_Deadline::left( $deadline );
			if ( true !== $left ) {
				return $left;
			}
			if ( is_array( $line ) && 'entries' === ( $line['env'] ?? null ) && is_array( $line['entries'] ?? null ) ) {
				$unit = explode( ':', (string) $line['unit'], 2 );
				if ( 2 === count( $unit ) && ( $held( $unit[1] ) || isset( $units[ self::hashed( $unit[1] ) ] ) ) ) {
					continue;
				}
				foreach ( $line['entries'] as $i => $entry ) {
					$left = AB_MCP_Sync_Deadline::left( $deadline );
					if ( true !== $left ) {
						return $left;
					}
					$line['entries'][ $i ][0] = $hash( $entry[0] );
				}
			} elseif ( is_array( $line ) && 'theme_choice' === ( $line['env'] ?? null ) ) {
				foreach ( array( 'stylesheet', 'template' ) as $field ) {
					if ( is_string( $line[ $field ] ?? null ) ) {
						$line[ $field ] = $hash( $line[ $field ] );
					}
				}
			} elseif ( is_array( $line ) && 'plugin' === ( $line['env'] ?? null ) ) {
				// The main files of a plugin and those that run (GitHub-Codex, P1).
				foreach ( array( 'mains', 'active' ) as $field ) {
					if ( is_array( $line[ $field ] ?? null ) ) {
						foreach ( $line[ $field ] as $i => $name ) {
							$left = AB_MCP_Sync_Deadline::left( $deadline );
							if ( true !== $left ) {
								return $left;
							}
							$line[ $field ][ $i ] = $hash( $name );
						}
					}
				}
			}
			$out[] = $line;
		}
		$left = AB_MCP_Sync_Deadline::left( $deadline );
		return true === $left ? $out : $left;
	}

	/**
	 * The names the lines of the staging site hold (NAMED, with held): the
	 * SHA-256 of each name (its ref, hashed()) with why, by strcmp(). For the
	 * report, which keeps them with its group (AB_MCP_Sync_Report) and holds
	 * the lines of this site by them before it stores them (held_there()).
	 *
	 * @param array[] $lines Lines of the staging site.
	 * @return array<string,string> hashed() => a code of HELD.
	 */
	public static function held_names( array $lines ) {
		$out = array();
		foreach ( $lines as $line ) {
			if ( is_array( $line ) && isset( $line['env'], $line['ref'], $line['held'] ) && in_array( $line['env'], self::NAMED, true ) && 1 === preg_match( self::HASHED, (string) $line['ref'] ) ) {
				$out[ (string) $line['ref'] ] = (string) $line['held'];
			}
			// A path of entries, a theme of the theme that runs or a main file
			// of a plugin the staging site holds by its SHA-256.
			$inside = array();
			if ( is_array( $line ) && 'entries' === ( $line['env'] ?? null ) && is_array( $line['entries'] ?? null ) ) {
				$inside = array_column( $line['entries'], 0 );
			} elseif ( is_array( $line ) && 'theme_choice' === ( $line['env'] ?? null ) ) {
				$inside = array( $line['stylesheet'] ?? null, $line['template'] ?? null );
			} elseif ( is_array( $line ) && 'plugin' === ( $line['env'] ?? null ) ) {
				$inside = array_merge( is_array( $line['mains'] ?? null ) ? $line['mains'] : array(), is_array( $line['active'] ?? null ) ? $line['active'] : array() );
			}
			foreach ( $inside as $name ) {
				if ( is_string( $name ) && 1 === preg_match( self::HASHED, $name ) && ! isset( $out[ $name ] ) ) {
					$out[ $name ] = 'credential_field';
				}
			}
		}
		ksort( $out, SORT_STRING );
		return $out;
	}

	/**
	 * The lines of this site with a name the staging site holds (held_names(),
	 * of whatever kind of NAMED) by its SHA-256 with why, before a part of
	 * them is stored: the rules of both sites hold what this site keeps, not
	 * only those of this one (Codex, round 2 of branch 7, A1). A line held
	 * here already stays as it is.
	 *
	 * @param array[]              $lines Lines of this site.
	 * @param array<string,string> $names held_names() of the staging site.
	 * @return array[]
	 */
	public static function held_there( array $lines, array $names ) {
		foreach ( $lines as $i => $line ) {
			if ( ! is_array( $line ) || ! isset( $line['env'], $line['ref'] ) || isset( $line['held'] ) || ! in_array( $line['env'], self::NAMED, true ) ) {
				continue;
			}
			$ref    = (string) $line['ref'];
			$hashed = 1 === preg_match( self::HASHED, $ref ) ? $ref : self::hashed( $ref );
			if ( isset( $names[ $hashed ] ) ) {
				$lines[ $i ] = self::reduced( $line, (string) $names[ $hashed ] );
			}
		}
		return self::names_held( $lines, static fn( $name ) => isset( $names[ self::hashed( $name ) ] ) );
	}

	/**
	 * A text as a line holds it (name()), $none where it is no text.
	 *
	 * @param mixed       $value Value.
	 * @param string|null $none  For a value that is no text.
	 * @return string|null
	 */
	private static function text( $value, $none ) {
		return is_string( $value ) ? self::name( $value ) : $none;
	}

	/**
	 * Whether a line has the structure read() writes: env of LINES, ref a
	 * text (core and host of their lists, files of ROOTS, page and tables
	 * their own name, a drop-in of DROPINS), exactly the fields of its kind,
	 * each of its type. For the lines of a package of the environment of the
	 * staging site (AB_MCP_Sync_Import).
	 *
	 * @param array $line Line.
	 * @return bool
	 */
	public static function shaped( array $line ) {
		if ( ! isset( $line['env'], $line['ref'] ) || ! is_string( $line['env'] ) || ! isset( self::LINES[ $line['env'] ] ) || ! is_string( $line['ref'] ) || '' === $line['ref'] || self::name( $line['ref'] ) !== $line['ref'] ) {
			return false;
		}
		$fields = self::fields_of( $line );
		$keys   = array_keys( $line );
		sort( $keys );
		// A name held (NAMED): by its SHA-256, with why.
		$held = array_key_exists( 'held', $line );
		if ( $held && ( ! in_array( $line['env'], self::NAMED, true ) || ! in_array( $line['held'], self::HELD, true ) || 1 !== preg_match( self::HASHED, $line['ref'] ) ) ) {
			return false;
		}
		$want = array_merge( array_keys( $fields ), array( 'env', 'ref' ), $held ? array( 'held' ) : array() );
		sort( $want );
		if ( $keys !== $want ) {
			return false;
		}
		foreach ( $fields as $field => $type ) {
			if ( ! self::typed( $line[ $field ], $type ) ) {
				return false;
			}
		}
		$ref = $line['ref'];
		if ( in_array( $line['env'], self::UNITS, true ) ) {
			return self::unit_shaped( $line );
		}
		switch ( $line['env'] ) {
			case 'page':
				return 'page' === $ref && $line['seq'] >= 1 && AB_MCP_Sync_File_Manifest::FORMAT === $line['files'];
			case 'entries':
				$unit = explode( ':', (string) $line['unit'], 2 );
				return $line['seq'] >= 1 && $ref === $line['unit'] . '#' . $line['seq'] && 2 === count( $unit ) && in_array( $unit[0], self::UNITS, true ) && '' !== $unit[1];
			case 'theme_choice':
				return 'theme_choice' === $ref;
			case 'core_files':
				return 'files' === $ref && ( null === $line['cause'] ) === $line['complete'] && ( null === $line['cause'] || in_array( $line['cause'], AB_MCP_Sync_Core_Compare::WHY, true ) );
			case 'tables':
				return 'tables' === $ref;
			case 'core':
				return in_array( $ref, self::CORE, true );
			case 'dropin':
				return in_array( $ref, self::DROPINS, true );
			case 'files':
				return in_array( $ref, self::ROOTS, true ) && ( null === $line['why'] ) === $line['complete'];
			case 'attached':
				if ( 'uploads' !== $ref || ( null === $line['cause'] ) !== $line['complete'] || ( null === $line['groups'] ) === $line['complete'] || ( null === $line['unsure'] ) === $line['complete'] || ( null !== $line['cause'] && ! in_array( $line['cause'], self::UNIT_WHY, true ) ) ) {
					return false;
				}
				foreach ( (array) $line['groups'] as $group ) {
					if ( 1 !== preg_match( '/^[0-9a-f]{64}:[0-9a-f]{64}\z/', $group ) ) {
						return false;
					}
				}
				foreach ( (array) $line['unsure'] as $folder ) {
					if ( 1 !== preg_match( '/^[0-9a-f]{64}\z/', $folder ) ) {
						return false;
					}
				}
				return true;
			case 'host':
				$constant = 0 === strpos( $ref, 'constant:' ) ? substr( $ref, 9 ) : null;
				return null === $constant ? in_array( $ref, self::HOST, true ) && true === $line['defined'] : in_array( $constant, self::CONSTANTS, true ) && ( $line['defined'] || null === $line['value'] );
		}
		return true;
	}

	/**
	 * The fields a line of its kind has (LINES): the line of a unit of a
	 * version before Z8b branch 4 has no update_uri, taken, its host unknown
	 * (D1: no package of wordpress.org for it); one before Z8b limit 6 has
	 * no requires, taken, the plugins it needs not known (UNIT_LATER); the
	 * line of a root of files before GUARDS_FORM has no guards (FILES_LATER);
	 * a page names what was deleted there (gone) only where it was asked for.
	 *
	 * @param array $line Line, its env a kind of LINES.
	 * @return array<string,string> Field => type.
	 */
	private static function fields_of( array $line ) {
		$fields = self::LINES[ $line['env'] ];
		foreach ( in_array( $line['env'], self::UNITS, true ) ? self::UNIT_LATER : ( array( 'files' => self::FILES_LATER, 'page' => array( 'gone' ) )[ $line['env'] ] ?? array() ) as $later ) {
			if ( ! array_key_exists( $later, $line ) ) {
				unset( $fields[ $later ] );
			}
		}
		return $fields;
	}

	/**
	 * Whether a value is of a type of LINES.
	 *
	 * @param mixed  $value Value.
	 * @param string $type  Type.
	 * @return bool
	 */
	private static function typed( $value, $type ) {
		$null = '?' === substr( $type, -1 );
		if ( null === $value ) {
			return $null;
		}
		switch ( rtrim( $type, '?' ) ) {
			case 'text':
				return is_string( $value ) && self::name( $value ) === $value;
			case 'bool':
				return is_bool( $value );
			case 'count':
				return is_int( $value ) && $value >= 0;
			case 'hash':
				return is_string( $value ) && 1 === preg_match( '/^[0-9a-f]{64}\z/', $value );
			case 'hex32':
				return is_string( $value ) && 1 === preg_match( '/^[0-9a-f]{32}\z/', $value );
			case 'scalar':
				return is_bool( $value ) || is_int( $value ) || ( is_string( $value ) && self::name( $value ) === $value );
			case 'list':
				if ( ! is_array( $value ) || ! array_is_list( $value ) ) {
					return false;
				}
				foreach ( $value as $item ) {
					if ( ! is_string( $item ) || '' === $item || self::name( $item ) !== $item ) {
						return false;
					}
				}
				return true;
			case 'unit_keys':
				return is_array( $value ) && array_is_list( $value ) && array() === array_filter( $value, static fn( $key ): bool => ! is_string( $key ) || 1 !== preg_match( AB_MCP_Sync_Gone::UNIT_KEY, $key ) );
			case 'entries':
				if ( ! is_array( $value ) || ! array_is_list( $value ) || array() === $value || count( $value ) > self::PER_LINE ) {
					return false;
				}
				foreach ( $value as $entry ) {
					if ( ! is_array( $entry ) || ! array_is_list( $entry ) || 4 !== count( $entry ) || ! self::typed( $entry[0], 'text' ) || '' === $entry[0] || ! self::typed( $entry[1], 'count' ) || ! self::typed( $entry[2], 'hash' ) || ! self::typed( $entry[3], 'count' ) ) {
						return false;
					}
				}
				return true;
		}
		return false;
	}

	/**
	 * Whether the line of a unit has the structure unit_lines() writes: a
	 * form of FORMS, the ref * for a root not read and only there, why and
	 * lock of their lists, a hash only for a folder or file read whole and
	 * not locked, the SHA-256 and mtime of its file only for a file.
	 *
	 * @param array $line Line, its fields typed.
	 * @return bool
	 */
	private static function unit_shaped( array $line ) {
		if ( ! in_array( $line['form'], self::FORMS, true ) || ( '*' === $line['ref'] ) !== ( 'root' === $line['form'] ) ) {
			return false;
		}
		if ( null !== $line['cause'] && ! in_array( $line['cause'], self::UNIT_WHY, true ) ) {
			return false;
		}
		if ( null !== $line['lock'] && ! isset( self::CODE_LOCKS[ $line['lock'] ] ) ) {
			return false;
		}
		if ( null !== $line['hash'] && ( ! $line['complete'] || null !== $line['lock'] || ! in_array( $line['form'], array( 'folder', 'file' ), true ) ) ) {
			return false;
		}
		return ( null === $line['sha256'] && null === $line['mtime'] ) || ( 'file' === $line['form'] && null !== $line['hash'] );
	}

	/* ------------------------------------------------------------ compare */

	/**
	 * The entries of the environment: one per line of either side (the
	 * pages and the entries of the units left out), in ORDER, then by ref;
	 * with their counts and what is locked. A unit and the theme that runs
	 * are decided with their pairs (AB_MCP_Sync_Decision::unit_item()).
	 *
	 * @param array[] $staging The lines of the staging site.
	 * @param array[] $live    The lines of this site.
	 * @param array[] $pairs   The pairs of the source (AB_MCP_Sync_Pairs::decode()).
	 * @param string[] $gone   What the staging site says was deleted there (AB_MCP_Sync_Gone::units()).
	 * @param string[] $here   What this site says was deleted here since the copy was made (AB_MCP_Sync_Gone::units_here()).
	 * @return array{entries:array[],counts:array,blocked:array[],guarded:string[],guards_known:bool} guarded: the folders of the uploads the media path lays no file of an attachment in (AB_MCP_Sync_Decision::guard_locks(), guards_path()); guards_known: whether staging named its guards in every folder (guards_of()).
	 */
	public static function compare( array $staging, array $live, array $pairs = array(), array $gone = array(), array $here = array() ) {
		$s = self::by_ref( $staging );
		$l = self::by_ref( $live );
		// A name one site holds by its rules and the other not: by its
		// SHA-256 on both sides, so it is one entry and no side shows it.
		$l     = self::held_alike( $s, $l );
		$s     = self::held_alike( $l, $s );
		$whole = array(
			's' => isset( $s['tables']['tables'] ) && true === $s['tables']['tables']['complete'],
			'l' => isset( $l['tables']['tables'] ) && true === $l['tables']['tables']['complete'],
		);
		$files = array(
			's' => self::entries_of( $staging, $s ),
			'l' => self::entries_of( $live, $l ),
		);
		// The folders of units a side did not list whole: a unit the other
		// side has there is not only on that side, it is not compared.
		$unread  = array(
			's' => self::unread( $s ),
			'l' => self::unread( $l ),
		);
		// The file lists of the attachments of each side by folder: a file of
		// the uploads one side lacks may be a file of an attachment there,
		// which its walk leaves out (M2 of Z8b branch 7).
		$media   = array(
			's' => self::groups_of( $s ),
			'l' => self::groups_of( $l ),
		);
		$guarded = self::guarded( $s, $l );
		$stays   = self::left_out( $s, $l );
		$by_pair = array();
		foreach ( $pairs as $pair ) {
			if ( in_array( $pair['kind'], AB_MCP_Sync_Decision::UNIT_KINDS, true ) ) {
				$by_pair[ $pair['kind'] ][ (string) $pair['staging_ref'] ] = $pair;
			}
		}
		$entries = array();
		foreach ( self::ORDER as $env ) {
			if ( 'environment' === $env ) {
				continue;
			}
			if ( 'table' === $env && ( ! $whole['s'] || ! $whole['l'] ) ) {
				// The list itself, so that what was not read shows also
				// where neither side names a table (fail closed).
				$entries[] = self::entry( 'table', '*', null, null, $whole );
			}
			$refs = array_keys( ( $s[ $env ] ?? array() ) + ( $l[ $env ] ?? array() ) );
			$refs = array_map( 'strval', $refs );
			usort( $refs, 'strcmp' );
			foreach ( $refs as $ref ) {
				if ( in_array( $env, self::UNITS, true ) || 'theme_choice' === $env ) {
					$item = AB_MCP_Sync_Decision::unit_item(
						$env,
						$ref,
						$s[ $env ][ $ref ] ?? null,
						$l[ $env ][ $ref ] ?? null,
						$by_pair[ $env ][ $ref ] ?? null,
						array(
							's' => $files['s'][ $env . ':' . $ref ] ?? null,
							'l' => $files['l'][ $env . ':' . $ref ] ?? null,
						),
						array(
							's' => isset( $s[ $env ][ $ref ] ) ? null : self::unread_at( $unread['s'][ $env ] ?? array(), $ref ),
							'l' => isset( $l[ $env ][ $ref ] ) ? null : self::unread_at( $unread['l'][ $env ] ?? array(), $ref ),
						),
						'upload' === $env ? self::upload_lock( $ref, isset( $s[ $env ][ $ref ] ), isset( $l[ $env ][ $ref ] ), $media, $guarded ) : null
					);
					if ( 'only_live' === $item['result'] && array() !== $gone && in_array( AB_MCP_Sync_Gone::unit_key( $env, $ref ), $gone, true ) ) {
						// The copy had it: no tool left it out.
						$item['deleted'] = true;
					}
					if ( 'only_staging' === $item['result'] && 'create' === $item['action'] && in_array( AB_MCP_Sync_Gone::unit_key( $env, $ref ), $here, true ) ) {
						// No pair says it: the removal holds, as of one the copy changed since.
						$item = array(
							'result'  => 'deleted_live_changed_staging',
							'action'  => 'keep',
							'deleted' => true,
							'words'   => 'Deleted on this site since the copy was made: the removal holds here, nothing of staging is brought back.',
						) + $item;
					}
					foreach ( AB_MCP_Sync_Decision::paged( $item ) as $one ) {
						$entries[] = $one;
					}
					continue;
				}
				$entries[] = self::entry( $env, $ref, $s[ $env ][ $ref ] ?? null, $l[ $env ][ $ref ] ?? null, $whole );
			}
		}
		foreach ( $stays as $folder ) {
			$entries[] = array(
				'kind'    => 'environment',
				'subtype' => 'upload_folder',
				'ref'     => $folder,
				'result'  => 'differs',
				'action'  => 'locked',
				'staging' => null,
				'live'    => null,
				'locks'   => array( array( 'key' => 'files:protected_folder', 'reason' => sprintf( self::CODE_LOCKS['files:protected_folder']['reason'], 'uploads/' . $folder ) ) + self::CODE_LOCKS['files:protected_folder'] ),
				'words'   => self::WORDS['differs'],
			);
		}
		return self::counted( $entries ) + self::guards_of( $s, $guarded, $unread );
	}

	/**
	 * Take out of the lines of both sides every file of the uploads that no
	 * side compares, so that no entry, no number and no name comes of it and
	 * nothing counts as deleted, whatever a pair says of it: in a private
	 * folder (private_upload()), and in one either side has protected
	 * (protected_line()). Of a staging site with a version before
	 * (UPLOADS_FORM) every file in a folder at the top other than a year
	 * folder, as it names neither these folders nor each file that protects
	 * one; below a year folder those of a folder whose protection it names.
	 *
	 * @param array<string,array<string,array>> $s Lines of the staging site by kind and ref (by_ref()).
	 * @param array<string,array<string,array>> $l Lines of this site by kind and ref.
	 * @return string[] The folders of which the staging site has files of the look that are others here, as a person knows them (shown_folder()): their files stay.
	 */
	private static function left_out( array &$s, array &$l ) {
		$older   = self::UPLOADS_FORM > (int) ( $s['files']['uploads']['guards'] ?? 0 );
		$folders = array();
		$lines   = array( 's' => $s['upload'] ?? array(), 'l' => $l['upload'] ?? array() );
		foreach ( $lines as $side => $of ) {
			foreach ( $of as $ref => $line ) {
				$dir = dirname( (string) $ref );
				if ( self::names_folder( $line ) ) {
					$folders[ (string) $ref ][ $side ] = $line;
					unset( $lines[ $side ][ $ref ] );
				} elseif ( $older && 's' === $side && in_array( strtolower( basename( (string) $ref ) ), self::UPLOAD_GUARDS, true ) && 1 === preg_match( '#^[0-9]{4}/(?![0-9]{2}\z)#', $dir ) ) {
					$folders += array( self::hashed( $dir ) => array() );
				}
			}
		}
		// The protected folder a file lies in; '' for one left out by its place alone, null for one that is compared.
		$above = array();
		$find  = static function ( $ref ) use ( &$above, $folders, $older ) {
			$dir = dirname( $ref );
			if ( ! array_key_exists( $dir, $above ) ) {
				$above[ $dir ] = self::private_upload( $dir ) || ( $older && self::in_folder( $ref ) ) ? '' : null;
				for ( $up = $dir; null === $above[ $dir ] && '.' !== $up; $up = dirname( $up ) ) {
					$above[ $dir ] = isset( $folders[ self::hashed( $up ) ] ) ? self::hashed( $up ) : null;
				}
			}
			return $above[ $dir ];
		};
		$sizes = array();
		foreach ( $lines as $side => $of ) {
			foreach ( $of as $ref => $line ) {
				$ref = (string) $ref;
				$in  = 1 !== preg_match( self::HASHED, $ref ) ? $find( $ref ) : ( $older ? '' : null );
				if ( null === $in ) {
					continue;
				}
				unset( $lines[ $side ][ $ref ] );
				if ( '' !== $in && self::look( $ref ) ) {
					$sizes[ $in ][ $side ][ $ref ] = (int) ( $line['bytes'] ?? 0 );
				}
			}
		}
		$s['upload'] = $lines['s'];
		$l['upload'] = $lines['l'];
		$out         = array();
		foreach ( $older ? array() : $folders as $hash => $of ) {
			$is = array();
			foreach ( array( 's', 'l' ) as $side ) {
				$files       = $sizes[ $hash ][ $side ] ?? array();
				$is[ $side ] = isset( $of[ $side ] ) ? array( (int) $of[ $side ]['files'], $of[ $side ]['mains'][0] ?? null ) : array( count( $files ), self::sum_of( $files ) );
			}
			$shown = $of['s']['version'] ?? ( $of['l']['version'] ?? null );
			if ( is_string( $shown ) && $is['s'][0] > 0 && null !== $is['s'][1] && null !== $is['l'][1] && $is['s'][1] !== $is['l'][1] && ! self::private_upload( $shown ) && null === self::held( $shown ) ) {
				$out[ $shown ] = $shown;
			}
		}
		sort( $out, SORT_STRING );
		return $out;
	}

	/**
	 * What compare() gives for the media path (guards_path()): guarded, the
	 * folders the files of an attachment are not laid in (those guarded,
	 * and those whose units staging did not list whole), and guards_known,
	 * whether the staging site named its guards in every folder of the
	 * uploads (GUARDS_FORM on its line of the uploads; a version before
	 * named none outside the year folders: AB_MCP_Sync_Media::guarded_of()
	 * locks those then, Codex at the end of the Free bundle).
	 *
	 * @param array<string,array<string,array>> $s       Lines of the staging site by kind and ref (by_ref()).
	 * @param string[]                          $guarded guarded().
	 * @param array                             $unread  unread() of both sides.
	 * @return array{guarded:string[],guards_known:bool}
	 */
	private static function guards_of( array $s, array $guarded, array $unread ) {
		return array(
			'guarded'      => array_merge( $guarded, array_keys( $unread['s']['upload'] ?? array() ) ),
			'guards_known' => self::GUARDS_FORM <= (int) ( $s['files']['uploads']['guards'] ?? 0 ),
		);
	}

	/**
	 * The folders of units a side did not list whole, by kind: the folder of
	 * the kind itself (its line of form root, '' for every unit of it), and a
	 * folder below a root of files that could not be read (the path of its
	 * line and a slash, for the units below it), each with why.
	 *
	 * @param array<string,array<string,array>> $by Lines of a side by kind and ref (by_ref()).
	 * @return array<string,array<string,string>> Kind => prefix => a code of UNIT_WHY.
	 */
	private static function unread( array $by ) {
		$out = array();
		foreach ( self::UNITS as $env ) {
			foreach ( $by[ $env ] ?? array() as $ref => $line ) {
				if ( isset( $line['held'] ) || ! empty( $line['complete'] ) ) {
					continue;
				}
				if ( 'root' === ( $line['form'] ?? null ) ) {
					$out[ $env ][''] = (string) $line['cause'];
				} elseif ( 'unreadable' === ( $line['cause'] ?? null ) ) {
					$out[ $env ][ (string) $ref . '/' ] = 'unreadable';
				}
			}
		}
		return $out;
	}

	/**
	 * The file lists of the attachments of a side by folder (attached_line()):
	 * the SHA-256 of the folder => the SHA-256 of its paths, false for a
	 * folder whose list is unsure; null where its line is not there or not
	 * complete.
	 *
	 * @param array<string,array<string,array>> $by Lines of a side by kind and ref (by_ref()).
	 * @return array<string,string>|null
	 */
	private static function groups_of( array $by ) {
		$line = $by['attached']['uploads'] ?? null;
		if ( ! is_array( $line ) || true !== ( $line['complete'] ?? null ) || ! is_array( $line['groups'] ?? null ) ) {
			return null;
		}
		$out = array();
		foreach ( $line['groups'] as $group ) {
			$out[ substr( (string) $group, 0, 64 ) ] = substr( (string) $group, 65 );
		}
		foreach ( (array) ( $line['unsure'] ?? array() ) as $folder ) {
			$out[ (string) $folder ] = false;
		}
		return $out;
	}

	/**
	 * The lock of a file of the uploads where a takeover would write it
	 * (AB_MCP_Sync_Decision::unit_item()), or null: files:guarded_folder in
	 * a folder a file of the server guards on staging and not here
	 * (guarded(), Z8b limit 12), on one side or both; files:media_file for
	 * a file only one side has that may be a file of an attachment on the
	 * other (media_maybe()), and for one both sides have in a folder other
	 * than a year folder where the file lists of its folder are not read
	 * whole, not sent or unsure on a side (never taken over; Codex on F1).
	 *
	 * @param string   $ref     The file.
	 * @param bool     $s       Whether the staging site has it.
	 * @param bool     $l       Whether this site has it.
	 * @param array    $media   's' and 'l': groups_of().
	 * @param string[] $guarded guarded().
	 * @return string|null A key of CODE_LOCKS.
	 */
	private static function upload_lock( $ref, $s, $l, array $media, array $guarded ) {
		if ( self::guards_path( $ref, $guarded ) ) {
			return 'files:guarded_folder';
		}
		if ( $s !== $l ) {
			return self::media_maybe( $media, $ref, $s ) ? 'files:media_file' : null;
		}
		// On both sides: the lists of both read whole and sure, as for a file only on staging.
		return self::in_folder( $ref ) && self::media_maybe( $media, $ref, true ) ? 'files:media_file' : null;
	}

	/**
	 * The folders of the uploads that a file of the server (GUARDS) guards
	 * on the staging site where this site does not hold the same file at
	 * the same path (missing, or other contents, or either not read whole):
	 * each with a slash at its end, for what lies in it and below, wherever
	 * it lies (also below a year folder); '' for one at the top of the
	 * uploads, which guards every folder other than the year folders
	 * (upload_lock(); Z8b limit 12, Steuerung 14.12. 07:35 (5), Codex on
	 * F1). Its files taken over, they would lie open here.
	 *
	 * @param array<string,array<string,array>> $s Lines of the staging site by kind and ref (by_ref()).
	 * @param array<string,array<string,array>> $l Lines of this site by kind and ref.
	 * @return string[]
	 */
	private static function guarded( array $s, array $l ) {
		$out = array();
		foreach ( $s['upload'] ?? array() as $ref => $line ) {
			$ref  = (string) $ref;
			$here = $l['upload'][ $ref ]['hash'] ?? null;
			if ( in_array( strtolower( basename( $ref ) ), self::GUARDS, true ) && ! ( is_string( $line['hash'] ?? null ) && is_string( $here ) && hash_equals( $line['hash'], $here ) ) ) {
				$cut   = strrpos( $ref, '/' );
				$out[] = false === $cut ? '' : substr( $ref, 0, $cut + 1 );
			}
		}
		return $out;
	}

	/**
	 * Whether a path of the uploads lies in one of these folders (guarded(),
	 * each with a slash at its end, for what lies in it and below); '' the
	 * top of the uploads, which guards the folders other than the year
	 * folders; null, no environment of the staging site known, as ''. For a
	 * unit (upload_lock()) and for the files of an attachment
	 * (AB_MCP_Sync_Decision::guard_locks(); Z8b, the media path after limit
	 * 12).
	 *
	 * @param string        $path    A path below the uploads.
	 * @param string[]|null $folders The folders.
	 * @return bool
	 */
	public static function guards_path( $path, $folders ) {
		foreach ( null === $folders ? array( '' ) : $folders as $folder ) {
			if ( '' === $folder ? self::in_folder( $path ) : 0 === strpos( (string) $path, (string) $folder ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a file of the uploads lies in a folder at their top other than
	 * a year folder (Z8b limits 11 and 12: the folders of plugins and
	 * themes); a held name (its SHA-256, no folder known) never.
	 *
	 * @param string $ref A path below the uploads.
	 * @return bool
	 */
	public static function in_folder( $ref ) {
		return false !== strpos( (string) $ref, '/' ) && 1 !== preg_match( '/^[0-9]{4}\//', (string) $ref );
	}

	/**
	 * Whether a file of the uploads only one side has may be a file of an
	 * attachment on the other: where the file lists of the attachments in
	 * its folder were not read whole or not sent on a side (two lists not
	 * there are never the same), and a held name has no folder known, and
	 * an unsure list of its folder on a side is not read whole (fail
	 * closed). A file only on staging is made where both are read whole
	 * and sure (Z8b limit 11): staging holds it outside its lists, and
	 * whether a list here names its path the plan of Pro asks (named_by()).
	 * One removed on staging only where the lists of its folder are the
	 * same on both sides (this site holds it outside them, so staging does
	 * too).
	 *
	 * @param array  $media  's' and 'l': groups_of().
	 * @param string $ref    The file.
	 * @param bool   $create Whether only the staging site has it.
	 * @return bool
	 */
	private static function media_maybe( array $media, $ref, $create = false ) {
		if ( null === $media['s'] || null === $media['l'] || 1 === preg_match( self::HASHED, (string) $ref ) ) {
			return true;
		}
		$group = hash( 'sha256', self::attached_group( (string) $ref ) );
		if ( false === ( $media['s'][ $group ] ?? null ) || false === ( $media['l'][ $group ] ?? null ) ) {
			return true;
		}
		if ( $create ) {
			return false;
		}
		return ( $media['s'][ $group ] ?? null ) !== ( $media['l'][ $group ] ?? null );
	}

	/**
	 * Why the folder a unit would lie in was not listed whole, or null.
	 *
	 * @param array<string,string> $prefixes Prefix => why (unread()).
	 * @param string               $ref      The unit.
	 * @return string|null
	 */
	private static function unread_at( array $prefixes, $ref ) {
		foreach ( $prefixes as $prefix => $why ) {
			if ( '' === (string) $prefix || 0 === strpos( (string) $ref, (string) $prefix ) ) {
				return $why;
			}
		}
		return null;
	}

	/**
	 * The files of each unit of a side read whole, from its lines of entries
	 * in their order: kind:name => [path, size, SHA-256, mtime], only where
	 * every line of entries of the unit is there (seq 1 to n without a gap,
	 * as many files as its line says), else null for that unit (its paths
	 * not shown, fail closed). A folder read whole without a file, not
	 * locked nor held, has no line of entries: its manifest is empty, so
	 * that the files of the other side show as only there (GitHub-Codex on
	 * f25da74); a line of entries of it after all makes the count differ
	 * (null).
	 *
	 * @param array[]                           $lines Lines of a side.
	 * @param array<string,array<string,array>> $by    Its lines by kind and ref (by_ref(), held_alike()).
	 * @return array<string,array[]|null>
	 */
	private static function entries_of( array $lines, array $by ) {
		$parts = array();
		foreach ( $lines as $line ) {
			if ( is_array( $line ) && 'entries' === ( $line['env'] ?? null ) && is_array( $line['entries'] ?? null ) ) {
				$parts[ (string) $line['unit'] ][ (int) $line['seq'] ] = $line['entries'];
			}
		}
		$out = array();
		foreach ( self::UNITS as $kind ) {
			foreach ( $by[ $kind ] ?? array() as $ref => $line ) {
				if ( 'folder' === ( $line['form'] ?? null ) && true === ( $line['complete'] ?? null ) && is_string( $line['hash'] ?? null ) && null === ( $line['lock'] ?? null ) && ! isset( $line['held'] ) && 0 === ( $line['files'] ?? null ) ) {
					$out[ $kind . ':' . $ref ] = array();
				}
			}
		}
		foreach ( $parts as $unit => $seqs ) {
			list( $kind, $name ) = array_pad( explode( ':', $unit, 2 ), 2, '' );
			$line                = $by[ $kind ][ $name ] ?? null;
			ksort( $seqs );
			$files = array();
			$want  = 1;
			foreach ( $seqs as $seq => $list ) {
				if ( $seq !== $want ) {
					$files = null;
					break;
				}
				++$want;
				foreach ( $list as $entry ) {
					$files[] = $entry;
				}
			}
			$out[ $unit ] = null !== $files && is_array( $line ) && ! isset( $line['held'] ) && count( $files ) === (int) $line['files'] ? $files : null;
		}
		return $out;
	}

	/**
	 * The entry where no package of the environment of the staging site was
	 * given: the environment not compared, with the way.
	 *
	 * @return array{entries:array[],counts:array,blocked:array[]}
	 */
	public static function without() {
		return self::counted(
			array(
				array(
					'kind'    => 'environment',
					'subtype' => 'environment',
					'ref'     => 'environment',
					'result'  => 'not_compared',
					'action'  => 'none',
					'staging' => null,
					'live'    => null,
					'why'     => 'No package of the environment of the staging site was given, so plugins, themes, files, tables and the host are not compared. 1. On the staging site, call wp_site_export with purpose=env (and its cursor until it gives none). 2. Here, take each package over with wp_site_import_chunk (purpose=env). 3. Call wp_site_diff with packages and environment.',
					'words'   => self::WORDS['not_compared'],
				),
			)
		);
	}

	/**
	 * Entries numbered from 1 within the environment, with the counts by
	 * result and action and the locks with how many entries each.
	 *
	 * @param array[] $entries Entries.
	 * @return array{entries:array[],counts:array,blocked:array[]}
	 */
	private static function counted( array $entries ) {
		$results = array();
		$actions = array();
		$blocked = array();
		foreach ( $entries as $entry ) {
			$results[ $entry['result'] ] = ( $results[ $entry['result'] ] ?? 0 ) + 1;
			$actions[ $entry['action'] ] = ( $actions[ $entry['action'] ] ?? 0 ) + 1;
			foreach ( $entry['locks'] ?? array() as $lock ) {
				if ( ! isset( $blocked[ $lock['key'] ] ) ) {
					$blocked[ $lock['key'] ] = $lock + array( 'entries' => 0 );
				}
				++$blocked[ $lock['key'] ]['entries'];
			}
		}
		ksort( $results );
		ksort( $actions );
		ksort( $blocked );
		return array(
			'entries' => $entries,
			'counts'  => array(
				'entries' => count( $entries ),
				'results' => $results,
				'actions' => $actions,
			),
			'blocked' => array_values( $blocked ),
		);
	}

	/**
	 * Lines by kind and ref (a page is of no kind of ORDER, so no entry).
	 *
	 * @param array[] $lines Lines.
	 * @return array<string,array<string,array>>
	 */
	private static function by_ref( array $lines ) {
		$out = array();
		foreach ( $lines as $line ) {
			if ( ! is_array( $line ) || ! isset( $line['env'], $line['ref'] ) || 'entries' === $line['env'] ) {
				continue;
			}
			$out[ (string) $line['env'] ][ (string) $line['ref'] ] = $line;
		}
		return $out;
	}

	/**
	 * The lines of side b with a name side a holds (NAMED: a line with held,
	 * its ref the SHA-256 of the name) by that SHA-256 as well, held for the
	 * same reason.
	 *
	 * @param array<string,array<string,array>> $a Lines by kind and ref (by_ref()).
	 * @param array<string,array<string,array>> $b The same of the other side.
	 * @return array<string,array<string,array>> $b.
	 */
	private static function held_alike( array $a, array $b ) {
		foreach ( self::NAMED as $env ) {
			$codes = array();
			foreach ( $a[ $env ] ?? array() as $ref => $line ) {
				if ( isset( $line['held'] ) ) {
					$codes[ (string) $ref ] = (string) $line['held'];
				}
			}
			if ( array() === $codes ) {
				continue;
			}
			foreach ( $b[ $env ] ?? array() as $ref => $line ) {
				$hashed = self::hashed( (string) $ref );
				if ( ! isset( $line['held'] ) && isset( $codes[ $hashed ] ) && ! isset( $b[ $env ][ $hashed ] ) ) {
					unset( $b[ $env ][ $ref ] );
					$b[ $env ][ $hashed ] = self::reduced( $line, $codes[ $hashed ] );
				}
			}
		}
		return $b;
	}

	/**
	 * The entry of one ref.
	 *
	 * @param string     $env   Kind.
	 * @param string     $ref   Ref.
	 * @param array|null $s     The line of the staging site.
	 * @param array|null $l     The line of this site.
	 * @param array      $whole Whether the list of tables was read whole on each side.
	 * @return array
	 */
	private static function entry( $env, $ref, $s, $l, array $whole ) {
		$why     = null;
		$differs = array();
		if ( 'table' === $env && ( ! $whole['s'] || ! $whole['l'] ) ) {
			$result = 'not_compared';
			$why    = 'The list of tables could not be read whole on ' . ( $whole['s'] ? 'this site' : 'the staging site' ) . '.';
		} elseif ( null === $s || null === $l ) {
			$result = null === $s ? 'only_live' : 'only_staging';
		} else {
			list( $result, $differs, $why ) = self::judged( $env, $ref, $s, $l );
		}
		$key   = 'files' === $env ? 'files:' . $ref : $env;
		$entry = array(
			'kind'    => 'environment',
			'subtype' => $env,
			'ref'     => $ref,
			'result'  => $result,
			'action'  => 'none',
			'staging' => null === $s ? null : self::show( $env, $s ),
			'live'    => null === $l ? null : self::show( $env, $l ),
		);
		if ( array() !== $differs ) {
			$entry['differs'] = $differs;
		}
		if ( null !== $why ) {
			$entry['why'] = $why;
		}
		$held = $s['held'] ?? ( $l['held'] ?? null );
		if ( null !== $held ) {
			$entry['held'] = $held;
		}
		$words = self::WORDS[ $result ];
		if ( 'core_files' === $env ) {
			$words = self::WORDS[ 'equal' === $result ? 'core_equal' : ( 'differs' === $result ? 'core_differs' : $result ) ];
			$entry['action'] = 'host';
		} elseif ( 'core' === $env && 'locale' === $ref ) {
			$words .= ' Shown only: the language is the option WPLANG, compared with the options; its files are compared under languages.';
		} elseif ( 'core' === $env ) {
			// WordPress itself is never taken over (A17): changed at the host.
			$entry['action'] = 'host';
			$words          .= ' WordPress itself is never taken over: where staging is newer, this site is updated first (wp_update_core).';
		} elseif ( in_array( $env, array( 'dropin', 'host' ), true ) ) {
			// Group U (the drop-ins with it): changed at the host, whatever
			// the result.
			$entry['action'] = 'host';
			$words          .= ' ' . self::HOST_WORDS;
		} elseif ( isset( self::LOCKS[ $key ] ) ) {
			// What entry() decides is never equal (counted, a value shown).
			$lock            = self::LOCKS[ $key ];
			$entry['action'] = 'locked';
			$entry['locks']  = array(
				array(
					'key'    => $lock['key'],
					'stage'  => $lock['stage'],
					'reason' => $lock['reason'],
				),
			);
			if ( 'counted' === $result ) {
				$entry['contents'] = 'not compared';
				$entry['stage']    = $lock['stage'];
				// Not classified (Z8, Ü5 of branch 7): no stage compares them,
				// the reason says the way.
				$words            .= 'Z8' === $lock['stage'] ? '' : sprintf( ' Their contents are compared from %s.', $lock['stage'] );
			}
		}
		if ( null !== $held ) {
			$words .= sprintf( ' Its name holds a credential by the rules of a site (held: %s), so it is shown by its SHA-256 only.', $held );
		}
		$entry['words'] = $words;
		return $entry;
	}

	/**
	 * What both lines of a ref say: the result, what differs, why not
	 * compared. Equal only where the contents of a file were read (a
	 * must-use plugin, a drop-in: its SHA-256); a value of group U and the
	 * language the same on both sides are same_value, shown only (decision
	 * 14: group U is changed at the host; Codex, round 1 of branch 7, B4);
	 * what is only counted is counted; none of them equal.
	 *
	 * @param string $env Kind.
	 * @param string $ref Ref.
	 * @param array  $s   Staging.
	 * @param array  $l   This site.
	 * @return array{0:string,1:string[],2:string|null}
	 */
	private static function judged( $env, $ref, array $s, array $l ) {
		$unread = static function ( array $fields ) use ( $s, $l ) {
			foreach ( $fields as $field ) {
				if ( null === $s[ $field ] || null === $l[ $field ] ) {
					return 'A value of it could not be read on ' . ( null === $s[ $field ] ? 'the staging site' : 'this site' ) . '.';
				}
			}
			return null;
		};
		$differ = static function ( array $fields ) use ( $s, $l ) {
			$out = array();
			foreach ( $fields as $field ) {
				if ( $s[ $field ] !== $l[ $field ] ) {
					$out[] = $field;
				}
			}
			return $out;
		};
		switch ( $env ) {
			case 'core':
				$fields = array( 'value' );
				$same   = 'same_value';
				break;
			case 'core_files':
				if ( ! $s['complete'] || ! $l['complete'] ) {
					return array( 'not_compared', array(), sprintf( $s['complete'] ? 'The core files could not be checked on this site (%s).' : 'The core files could not be checked on the staging site (%s).', self::why_core( (string) ( $s['complete'] ? $l['cause'] : $s['cause'] ) ) ) );
				}
				$differs = array();
				foreach ( array( 'differs', 'missing' ) as $field ) {
					if ( 0 !== $s[ $field ] || 0 !== $l[ $field ] ) {
						$differs[] = $field;
					}
				}
				return array( array() === $differs ? 'equal' : 'differs', $differs, null );
			case 'dropin':
				$fields = array( 'sha256' );
				$same   = 'equal';
				break;
			case 'host':
				if ( $s['defined'] !== $l['defined'] ) {
					return array( 'differs', array( 'defined' ), null );
				}
				if ( ! $s['defined'] ) {
					return array( 'same_value', array(), null );
				}
				$fields = array( 'value' );
				$same   = 'same_value';
				break;
			case 'table':
				$fields = array( 'rows', 'schema' );
				$same   = 'counted';
				break;
			case 'files':
				if ( ! $s['complete'] || ! $l['complete'] ) {
					$side = $s['complete'] ? $l : $s;
					// One whole sentence a side, as AB_MCP_Sync_Said knows it.
					return array( 'not_compared', array(), sprintf( $s['complete'] ? 'The %1$s could not be counted to its end on this site (%2$s).' : 'The %1$s could not be counted to its end on the staging site (%2$s).', $ref, self::why_files( (string) $side['why'] ) ) );
				}
				$fields = array( 'files', 'bytes' );
				$same   = 'counted';
				break;
			default:
				return array( 'not_compared', array(), 'This kind of line is not known here.' );
		}
		$why = $unread( $fields );
		if ( null !== $why ) {
			return array( 'not_compared', array(), $why );
		}
		$differs = $differ( $fields );
		return array( array() === $differs ? $same : 'differs', array_map( static fn( $f ) => 'sha256' === $f ? 'contents' : $f, $differs ), null );
	}

	/**
	 * Why the core files of a side were not checked, in words.
	 *
	 * @param string $why A code of AB_MCP_Sync_Core_Compare::WHY.
	 * @return string
	 */
	private static function why_core( $why ) {
		$say = array(
			'unreachable'     => 'api.wordpress.org was not reached',
			'answer'          => 'the answer of api.wordpress.org held no checksums',
			'unknown_version' => 'api.wordpress.org knows no checksums of its version and language',
			'no_version'      => 'its version of WordPress could not be read',
			'too_slow'        => 'they could not all be checked within the time of one call; check them on the server (wp core verify-checksums), or make the report again (wp_site_diff)',
		);
		return $say[ $why ] ?? 'not known why';
	}

	/**
	 * Why a root was not counted, in words.
	 *
	 * @param string $why The code of the line.
	 * @return string
	 */
	private static function why_files( $why ) {
		$say = array(
			'by_code'                => 'code decides where these files lie, a filter or a network of sites',
			'unreadable'             => 'a folder of it could not be read',
			'unknown'                => 'WordPress names no such folder',
			'not_a_folder'           => 'its place is no folder',
			'attachments_unreadable' => 'the file list of an attachment could not be read whole',
			'attachments_too_many'   => 'the file lists of the attachments are too many to hold within one call',
			'moved'                  => 'the file or folder the call before stopped at (kept by its SHA-256 only, never by its name) is gone since, so where to go on is not known',
		);
		return $say[ $why ] ?? 'not known why';
	}

	/**
	 * A side of an entry as the report shows it: no hash (a value held by
	 * its SHA-256 is not shown), the rest of its line.
	 *
	 * @param string $env  Kind.
	 * @param array  $line Line.
	 * @return array
	 */
	private static function show( $env, array $line ) {
		unset( $line['env'], $line['ref'], $line['sha256'], $line['schema'], $line['held'] );
		// The form of the capture of the guards (files_line()) is no value of the site.
		unset( $line['guards'] );
		if ( 'host' === $env && is_string( $line['value'] ) && 1 === preg_match( '/^[0-9a-f]{64}\z/', $line['value'] ) ) {
			$line['value'] = 'present';
		}
		// A value held by its SHA-256 (a constant that is no plain word, a
		// version longer than a line holds): not shown.
		foreach ( $line as $field => $value ) {
			if ( is_string( $value ) && 0 === strpos( $value, 'sha256:' ) ) {
				$line[ $field ] = 'not shown';
			}
		}
		if ( 'files' === $env && null === $line['why'] ) {
			unset( $line['why'] );
		}
		return $line;
	}

	/* ------------------------------------------------------------ helpers */

	/**
	 * @return float Seconds.
	 */
	private static function now() {
		return null !== self::$clock ? (float) call_user_func( self::$clock ) : microtime( true );
	}
}
