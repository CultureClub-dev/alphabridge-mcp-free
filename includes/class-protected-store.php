<?php
/**
 * The protected store of the takeover (Z8, decisions 7, 8 and 20 of the plan
 * of 01.11.2026): where packages (out, in), reports and the backups of a run
 * lie, in a folder of this installation that no web request reaches.
 *
 * Where (decision 7), in this order:
 *
 *  1. dirname( ABSPATH )/ab-mcp-store/<install_id>/ ("outside"), when the
 *     resolved folder is writable and does not lie under the resolved
 *     document root of the web server. "Under" is decided by identity
 *     (device and inode along the chain of parents, holds()), not by the
 *     text of the paths, so neither a link nor another spelling of a path
 *     gets past it; the parents are checked before anything is created.
 *     A staging copy this site made of itself (AB_MCP_OWN_COPY) lies in the
 *     folder of this site, so what is beside it is inside the web root: it
 *     takes the folder beside this site, where this site keeps its own
 *     store (beside()).
 *  2. Otherwise uploads/ab-mcp-store-<32 hex>/ ("uploads"), with .htaccess,
 *     index.php and web.config, used only after a self-check: three test
 *     files in it, asked without a login and past every cache through
 *     AB_MCP_Outbound (the way the site fetches any address), must each be
 *     answered with 403 or 404, and a fourth file beside it must be served
 *     with its content (otherwise the uploads are not served at the address
 *     WordPress names, and a 404 there would prove nothing). The check is
 *     made again after RECHECK seconds and whenever one of the guard files
 *     is missing (it is written again first); a failed check is made again
 *     after RETRY seconds.
 *  3. Otherwise there is no store: proof() names why and the way, and
 *     nothing is stored (no export, no import, no run).
 *
 * The place chosen is bound (the option OPTION_PROOF): the next requests use
 * it while it can be used, so get() and the budgets never look into another
 * folder than the one that holds the groups. Another place is taken only
 * when the bound one cannot be used any more.
 *
 * The record of the proof is versioned (rev) and read from the table every
 * time, never from a cache: the place bound and, for each place, the
 * youngest success (when its check began and ended) and the youngest
 * failure (when it ended). A place is proved only by a success whose check
 * began after the last failure there ended (usable()); a tie counts as not
 * protected. Every change is a new version stored only where the stored
 * one is still the one read (swap(), a conditional UPDATE by its bytes);
 * otherwise it is read again and what this request observed is merged into
 * it (decide(), merged()): a failure observed is never lost (where the
 * conditional attempts are spent, it is stored without a condition,
 * revoke()), and a success older than a failure another request saw is
 * never stored. A change is stored under the lock
 * of the place bound so far, and every writer checks the record afresh
 * under the lock of its place (writing(), admitted()): the place is the
 * bound one and its proof is valid (valid()). Readers check it too. The
 * proof a request keeps (proof()) is a hint where to look, never the
 * release.
 *
 * Only a request that knows the document root (the web server sets
 * DOCUMENT_ROOT) chooses the place. A request without it (WP-CLI, a cron job
 * from the shell) uses a proof a web request made in the last RECHECK
 * seconds, or none: so it never picks another place than the web does.
 *
 * Whose (decision 7, finding R2-3): install_id is a random id in an option of
 * its own, without autoload, made once with INSERT IGNORE, so two first
 * requests agree on it (add_option() would let the second overwrite it). The
 * folder holds an ownership manifest, owner.json: the id, the resolved
 * ABSPATH, a hash of DB_NAME and the table prefix, and the address of the
 * site (compared without its scheme, comparable()). Use, clean-up and
 * uninstall work only in a folder whose manifest is
 * this installation's, so two installations side by side (two sites in one
 * parent folder, a copy a host made of the files and the database) each see
 * and clean only their own. A folder at the place of this id whose manifest
 * is another's means this installation is a copy that kept the id: it gets a
 * new id (a conditional UPDATE, so two requests agree again) and a folder of
 * its own, and the other folder is left as it is.
 *
 * What (decisions 7 and 20): five areas, out and in (packages), reports, base
 * (the state of this site a staging copy began from, AB_MCP_Sync_Start) and
 * backups. A group is one package, one report or the backups of one run: a
 * sidecar <area>/<G>.json and a folder <area>/<G>/ with its files, where G is
 * derived from the group's id and the installation's id
 * (AB_MCP_Payload_File::name()), so an id seen in an answer names no path. A
 * file is written once, through a temp file renamed into place, compressed,
 * and read only against the SHA-256 put() returned (AB_MCP_Payload_File).
 * Every read, write and removal goes through way(): from the folder of the
 * store to the file no step is a link (lstat()), and the end lies under the
 * folder by device and inode, so neither a linked area nor a linked group
 * reaches outside it. What a package holds is counted from the files that
 * are there as well (held()), so a file left by a request that died before
 * it was counted still counts; where they cannot all be counted, no file is
 * written (Behebung 4 of Z8b branch 3: a count that fails is no 0).
 * Packages and reports are kept a day; a group bound to a run that is not
 * closed is not cleaned while it is not (AB_MCP_Sync_Schema::open_runs()).
 * The backups of a run follow the retention contract of decision 20
 * (AB_MCP_Sync_Schema::backup_rows(): the last three qualified closes
 * without an age, every closed run until the keep_until its close stored
 * from ab_mcp_staging_backup_days (BACKUP_DAYS, 0 in Free; Pro sets 30:
 * a qualified close 30 days, one that does not qualify 7 days in Free and
 * 30 in Pro, the period staying with the run when the edition changes),
 * every run a way back that is not closed needs), never pushed out by the
 * undo store; the backups of a run without a row are kept by their age as
 * a close that does not qualify (kept(), keep()). The clean-up runs when a
 * group is opened and once a day (CRON).
 *
 * How much (decision 8): AB_MCP_Store_Budget, counted under locked(), a
 * flock() on a file of the folder (the pattern of Pro's upload sessions).
 *
 * TREES (Z8b, plan E4, Z7; branch 3): a folder or file of code, a unit, in a
 * group of the area stage (what a run puts in place) or backups (the old
 * version). put_tree() is the one way a tree comes into the store: never
 * over another, never renamed or changed in the store, only where the
 * store and the folder the tree stands for are on one device
 * (code:store_device), and with a file that configures the web server or
 * PHP (.htaccess, .user.ini, php.ini, web.config) only beside WordPress;
 * in the uploads only without such a file and only where the self-check
 * found a PHP file below stage and below backups answered 403 or 404,
 * not run (code:store_web). What went in comes back byte for byte (tree():
 * its manifest, AB_MCP_Sync_File_Manifest::unit(), the hash put_tree()
 * gave). A tree lives as long as its group (kept(): trees count as rows).
 *
 * MARKS (plan E6, the part of branch 3): a swap writes before its first
 * rename a mark (put_mark(): the unit, its folder, the trees with device,
 * inode and hash, the main files active at the beginning) and beside it an
 * instruction WIEDERHERSTELLEN.txt with the commands that put the old state
 * back by hand at each point of an abort (guide()); both are read back.
 *
 * THE ONE REMOVER (Z37): nothing in the store is removed but through
 * delete_path(), which reads the marks first and leaves what an open mark
 * names, every folder above it, the mark and its instruction; while a mark
 * cannot be read it removes nothing in stage, backups and marks. Every
 * file of the store is written by write_file(), through a temp file of
 * temp_file() in the area tmp/ with the prefix TMP_PREFIX, renamed into
 * place only where tmp/ and the folder of the file report one device; a
 * temp file goes only where it is this store's own (made by this request,
 * or old with its prefix in tmp/), never by its ending. The store is made
 * in one step from a building folder beside it with that prefix (ensure()).
 * AB_MCP_Payload_File::write() writes only outside the store (the undo
 * store, the control file of the self-check).
 *
 * THE CALLS TO THE OUTSIDE of trees, the remover, the writer and the
 * self-check (plan 8.3, branch 3) go through AB_MCP_Protected_Store_Calls,
 * held by the seam of this class; only the tests put another object there.
 * No filter and no option reaches it.
 *
 * Messages are English, as the other classes of the takeover; each names
 * the way. The ones of Z8b (trees, places, the instruction) carry the text
 * domain; their translations come with text/z8b.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-payload-file.php';
require_once __DIR__ . '/class-staging.php';
require_once __DIR__ . '/class-store-budget.php';
require_once __DIR__ . '/class-store-inputs.php';
require_once __DIR__ . '/sync/class-sync-schema.php';
require_once __DIR__ . '/sync/class-sync-file-manifest.php';
require_once __DIR__ . '/sync/class-sync-deadline.php';
require_once __DIR__ . '/sync/class-sync-step.php';

/**
 * The calls of the protected store to the outside (Z8b branch 3, plan 8.3):
 * the real ones. Writing and reading a tree, folders, the device of a
 * folder, the temp files, every removal and the requests of the self-check.
 */
final class AB_MCP_Protected_Store_Calls {

	/**
	 * What lstat() says of a path (a link is not followed).
	 *
	 * @param string $path Path.
	 * @return array|false
	 */
	public function lstat( $path ) {
		clearstatcache( true, (string) $path );
		$stat = @lstat( (string) $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- gone or not readable: false.
		return is_array( $stat ) ? $stat : false;
	}

	/**
	 * What stat() says of a folder: its device.
	 *
	 * @param string $path Path.
	 * @return array|false
	 */
	public function stat( $path ) {
		clearstatcache( true, (string) $path );
		$stat = @stat( (string) $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- gone or not readable: false.
		return is_array( $stat ) ? $stat : false;
	}

	/**
	 * The free bytes of the disk of a folder (disk_free_space()).
	 *
	 * @param string $dir Folder.
	 * @return float|false
	 */
	public function free( $dir ) {
		return function_exists( 'disk_free_space' ) ? @disk_free_space( (string) $dir ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- not allowed or not known: false.
	}

	/**
	 * The names in a folder.
	 *
	 * @param string $dir Folder.
	 * @return string[]|false
	 */
	public function scandir( $dir ) {
		$names = @scandir( (string) $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a folder that cannot be read: false.
		return is_array( $names ) ? array_map( 'strval', $names ) : false;
	}

	/**
	 * Make a folder.
	 *
	 * @param string $path Folder.
	 * @param int    $mode Mode.
	 * @return bool
	 */
	public function mkdir( $path, $mode ) {
		return @mkdir( (string) $path, (int) $mode ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
	}

	/**
	 * Remove an empty folder (delete_path() only).
	 *
	 * @param string $path Folder.
	 * @return bool
	 */
	public function rmdir( $path ) {
		return @rmdir( (string) $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}

	/**
	 * Remove a file or a link (delete_path() only).
	 *
	 * @param string $path File.
	 * @return bool
	 */
	public function unlink( $path ) {
		return @unlink( (string) $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
	}

	/**
	 * Rename a path.
	 *
	 * @param string $from Path.
	 * @param string $to   Path.
	 * @return bool
	 */
	public function rename( $from, $to ) {
		return @rename( (string) $from, (string) $to ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename
	}

	/**
	 * Set the mode of a path.
	 *
	 * @param string $path Path.
	 * @param int    $mode Mode.
	 * @return bool
	 */
	public function chmod( $path, $mode ) {
		return @chmod( (string) $path, (int) $mode ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_chmod
	}

	/**
	 * Make an empty file that is not there yet (fopen 'x').
	 *
	 * @param string $path File.
	 * @return bool
	 */
	public function create( $path ) {
		$handle = @fopen( (string) $path, 'x' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( false === $handle ) {
			return false;
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return true;
	}

	/**
	 * Write bytes into a file (a temp file of write_file()).
	 *
	 * @param string $path  File.
	 * @param string $bytes Bytes.
	 * @return int|false Bytes written; false where fewer (a full disk) or none.
	 */
	public function put( $path, $bytes ) {
		return @file_put_contents( (string) $path, (string) $bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}

	/**
	 * Copy the bytes of a file into a file (a temp file of write_file()), a
	 * piece at a time.
	 *
	 * @param string $from File read.
	 * @param string $to   File written.
	 * @return int|false Bytes copied.
	 */
	public function copy_into( $from, $to ) {
		$in = @fopen( (string) $from, 'rb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( false === $in ) {
			return false;
		}
		$out = @fopen( (string) $to, 'wb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( false === $out ) {
			fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return false;
		}
		$copied = @stream_copy_to_stream( $in, $out ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$closed = fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return ( false === $copied || ! $closed ) ? false : (int) $copied;
	}

	/**
	 * Read a small file whole (a mark, an instruction, a sidecar). Composed
	 * of two steps of the disk (R12b of Z8b branch 5, section 3.1 of the
	 * order): with a deadline it is asked before lstat() and the bytes are
	 * read through the helper of the steps, which asks it again; once it is
	 * over, its stop is the answer at once, and nothing more is read.
	 * Without a deadline (null) as before, without a reading of the clock.
	 *
	 * @param string     $path     File.
	 * @param int        $max      Bytes at most.
	 * @param mixed|null $deadline Null, or a deadline of AB_MCP_Sync_Deadline::at().
	 * @return string|false|WP_Error The stop of the deadline as a WP_Error.
	 */
	public function read( $path, $max, $deadline = null ) {
		$left = AB_MCP_Sync_Deadline::left( $deadline );
		if ( true !== $left ) {
			return $left;
		}
		$stat = $this->lstat( $path );
		if ( false === $stat || 0100000 !== ( $stat['mode'] & 0170000 ) || $stat['size'] > (int) $max ) {
			return false;
		}
		return @AB_MCP_Sync_Step::file_get_contents( $deadline, $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}

	/**
	 * One request of the self-check.
	 *
	 * @param string      $url     Address.
	 * @param array       $args    Arguments of the request.
	 * @param object|null $fetcher An object whose get( $url, $args ) asks an
	 *                             address; null for AB_MCP_Outbound.
	 * @return array|WP_Error
	 */
	public function ask( $url, array $args, $fetcher ) {
		return is_object( $fetcher ) ? $fetcher->get( $url, $args ) : AB_MCP_Outbound::get( $url, $args );
	}
}

/**
 * Class AB_MCP_Protected_Store
 */
final class AB_MCP_Protected_Store {

	/** The option of the installation's id (32 hex, no autoload). */
	const OPTION_ID = 'ab_mcp_install_id';

	/** The option of the last proof: where, when, and with what result. */
	const OPTION_PROOF = 'ab_mcp_store_proof';

	/** The daily WP-Cron event of the clean-up. */
	const CRON = 'ab_mcp_store_cleanup';

	/** Days the backups of a run are kept, and its filter (Pro sets 30). */
	const BACKUP_DAYS        = 0;
	const BACKUP_DAYS_FILTER = 'ab_mcp_staging_backup_days';

	/** The format of the manifest and of the sidecars. */
	const FORMAT = 'ab-mcp-store/1';

	/** The parent folder beside the WordPress folder. */
	const PARENT = 'ab-mcp-store';

	/** The folder in the uploads: this and 32 hex. */
	const UPLOADS_PREFIX = 'ab-mcp-store-';

	/** The ownership manifest in the folder. */
	const OWNER = 'owner.json';

	/** So many folders beside a site its staging copy looks at for the one of that site, at most (site_keeps()). */
	const SITES_MAX = 50;

	/** The file of the lock, in the folder. */
	const LOCK_FILE = 'store.lock';

	/** The areas of groups: packages, reports, backups and the stage of trees (Z8b, E4). */
	const AREAS = array( 'out', 'in', 'reports', 'base', 'backups', 'stage' );

	/** The areas whose groups hold trees (E4): the stage of a run and the old versions. */
	const TREE_AREAS = array( 'stage', 'backups' );

	/** The areas of packages, which the budgets count. */
	const PACKAGES = array( 'out', 'in' );

	/** The area of the temp files of the store (Z37): only temp_file() makes one there. */
	const TMP = 'tmp';

	/** The beginning of the name of every temp file and of the building folder (Z37). */
	const TMP_PREFIX = '.ab-tmp-';

	/** The folder of the marks of a swap, one folder per mark (E6). */
	const MARKS = 'marks';

	/** The mark in the folder of a mark. */
	const MARK_FILE = 'mark.json';

	/** The instruction beside it, for the way back by hand (E6). */
	const GUIDE_FILE = 'WIEDERHERSTELLEN.txt';

	/** The format of a mark. */
	const MARK_FORMAT = 'ab-mcp-mark/1';

	/** The bytes of a mark and of an instruction at most. */
	const MARK_MAX = 65536;

	/** The roles of a tree a mark names: the old version, the new one. */
	const MARK_ROLES = array( 'backup', 'stage' );

	/**
	 * Files that change how the web server or PHP serve the folder they lie
	 * in and every folder below (E4; Pro's AB_MCP_Pro_Deploy_Guard::
	 * CONFIG_NAMES), compared by name in lower case.
	 */
	const SERVER_CONFIG = array( '.htaccess', '.user.ini', 'php.ini', 'web.config' );

	/** The areas below which the self-check of the uploads asks a PHP file in a folder (E4). */
	const PHP_PROBES = array( 'stage', 'backups' );

	/** Seconds the whole uninstall asks for the locks of its folders at most (uninstall_locked(); B3 of Behebung 1). */
	const UNINSTALL_WAIT = 10;

	/** Seconds the reading of a tree may take (as a unit of the environment, AB_MCP_Sync_Env::UNIT_BUDGET). */
	const TREE_BUDGET = 45;

	/** Seconds a group is kept, by area; backups by backup_days(); a closed mark. */
	const KEEP = array(
		'out'     => 86400,
		'in'      => 86400,
		'reports' => 86400,
		// The state a staging copy began from (AB_MCP_Sync_Start): until its
		// first fetching used it up or a new one replaced it; 180 days at most.
		'base'    => 15552000,
		'stage'   => 86400,
		'marks'   => 86400,
	);

	/**
	 * What a sidecar holds, per area (Behebung 2 of Z8b branch 3, A1): the one
	 * table of its fields, each with its type and the range of its values,
	 * read by sidecar() and kept() and checked by open() and bind() before
	 * they write (whole()). Every writer sets every field of its area's row:
	 * open() writes all of them, put(), bind() and close() the entry they
	 * read with one field changed. A sidecar that lacks a field, holds null
	 * there or a value of another type or outside its range is 'unknown',
	 * and its group stays: nothing is made up.
	 *
	 * The types: 'format' (FORMAT), 'gid' (32 hex), 'area' (the area of the
	 * row), 'time' (a whole number above 0), 'count' (a whole number of 0 or
	 * more), 'run' (a whole number of 1 or more), 'label' (the rule of
	 * open()), 'text' (a string), 'bool'. The run of a group: open() writes
	 * run_id in every area, 0 where no run is given, a group without a run.
	 * An area whose row says 'count' knows such groups: out, reports and base
	 * (a package, a report of no run, the state of a copy), in (a package bound to its run later,
	 * AB_MCP_Sync_Push::bind_package()). An area whose row says 'run' knows
	 * groups of a run only, so 0 is 'unknown' there: backups (a backup
	 * belongs to its run, AB_MCP_Sync_Backup::group()) and stage (the stage
	 * of a run, plan E4).
	 */
	const SIDECAR = array(
		'out'     => array( 'format' => 'format', 'gid' => 'gid', 'area' => 'area', 'created' => 'time', 'user_id' => 'count', 'run_id' => 'count', 'declared' => 'count', 'used' => 'count', 'label' => 'label', 'closed' => 'bool', 'binding' => 'text' ),
		'in'      => array( 'format' => 'format', 'gid' => 'gid', 'area' => 'area', 'created' => 'time', 'user_id' => 'count', 'run_id' => 'count', 'declared' => 'count', 'used' => 'count', 'label' => 'label', 'closed' => 'bool', 'binding' => 'text' ),
		'reports' => array( 'format' => 'format', 'gid' => 'gid', 'area' => 'area', 'created' => 'time', 'user_id' => 'count', 'run_id' => 'count', 'declared' => 'count', 'used' => 'count', 'label' => 'label', 'closed' => 'bool', 'binding' => 'text' ),
		'base'    => array( 'format' => 'format', 'gid' => 'gid', 'area' => 'area', 'created' => 'time', 'user_id' => 'count', 'run_id' => 'count', 'declared' => 'count', 'used' => 'count', 'label' => 'label', 'closed' => 'bool', 'binding' => 'text' ),
		'backups' => array( 'format' => 'format', 'gid' => 'gid', 'area' => 'area', 'created' => 'time', 'user_id' => 'count', 'run_id' => 'run', 'declared' => 'count', 'used' => 'count', 'label' => 'label', 'closed' => 'bool', 'binding' => 'text' ),
		'stage'   => array( 'format' => 'format', 'gid' => 'gid', 'area' => 'area', 'created' => 'time', 'user_id' => 'count', 'run_id' => 'run', 'declared' => 'count', 'used' => 'count', 'label' => 'label', 'closed' => 'bool', 'binding' => 'text' ),
	);

	/**
	 * The inputs of the retention decision (Behebung 3 of Z8b branch 3): the
	 * one list of what kept() decides by. Each input gives its value as read
	 * and checked whole, or null where it cannot be read, is missing or is
	 * not valid ("unknown"); none makes a value up for such a case. kept()
	 * takes exactly these, keyed so, and keeps a group
	 * where one this group needs is null; sweep() reads them through
	 * inputs() and sidecar(). Each entry names its source.
	 */
	const RETENTION_INPUTS = array(
		'entry'   => 'AB_MCP_Protected_Store::sidecar',
		'now'     => 'AB_MCP_Protected_Store::cleanup',
		'open'    => 'AB_MCP_Sync_Schema::open_runs',
		'backups' => 'AB_MCP_Sync_Schema::backup_rows',
		'keep'    => 'AB_MCP_Protected_Store::keeps',
	);

	/** Seconds after which a proof is made again. */
	const RECHECK = 86400;

	/** Seconds after which a failed self-check is made again. */
	const RETRY = 900;

	/** Seconds each request of the self-check may take. */
	const PROBE_TIMEOUT = 5;

	/** Raw bytes of one file at most (16 MiB): larger payloads go in parts. */
	const FILE_MAX = 16777216;

	/** Seconds after which a temp file left by an interrupted write goes. */
	const TMP_AGE = 3600;

	/**
	 * The guard files in the folder: Apache and LiteSpeed read .htaccess (2.2
	 * and 2.4), IIS web.config, and index.php answers a request for the
	 * folder itself. Whether the server honours them only the self-check
	 * shows.
	 */
	const GUARDS = array(
		'.htaccess'  => "# AlphaBridge MCP: this folder is never served.\n<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tOrder deny,allow\n\tDeny from all\n</IfModule>\n",
		'index.php'  => "<?php // Silence is golden.\n",
		'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration>\n\t<system.webServer>\n\t\t<security>\n\t\t\t<authorization>\n\t\t\t\t<remove users=\"*\" roles=\"\" verbs=\"\" />\n\t\t\t\t<add accessType=\"Deny\" users=\"*\" />\n\t\t\t</authorization>\n\t\t</security>\n\t</system.webServer>\n</configuration>\n",
	);

	/**
	 * The three test files of the self-check: where in the folder and with
	 * which extension, as the store writes its files (manifest and sidecars
	 * as .json, packages with their names, backups without an extension).
	 */
	const PROBES = array(
		array( '', '.json' ),
		array( 'out', '.bin' ),
		array( 'backups', '' ),
	);

	/**
	 * What each finding means, beside WordPress ("outside") and in the
	 * uploads, for the message of proof(): one sentence each, in the
	 * language of the site.
	 *
	 * @return array<string,array<string,string>> Place => finding => sentence.
	 */
	public static function findings() {
		return array(
			'outside' => array(
				'docroot'      => __( 'Beside WordPress: the folder ab-mcp-store beside the WordPress folder would lie inside the web root.', 'alphabridge-mcp' ),
				'not_writable' => __( 'Beside WordPress: the folder ab-mcp-store beside the WordPress folder cannot be created or written, or a part of it is a link.', 'alphabridge-mcp' ),
				'foreign'      => __( 'Beside WordPress: the folder for this installation there belongs to another installation.', 'alphabridge-mcp' ),
			),
			'uploads' => array(
				'no_uploads'       => __( 'In the uploads folder: there is no uploads folder.', 'alphabridge-mcp' ),
				'not_writable'     => __( 'In the uploads folder: the folder ab-mcp-store-… in it cannot be created or written, or a part of it is a link.', 'alphabridge-mcp' ),
				'foreign'          => __( 'In the uploads folder: the folder for this installation there belongs to another installation.', 'alphabridge-mcp' ),
				'self_unreachable' => __( 'In the uploads folder: this site cannot fetch its own files to check them (its address is local or private, or the request failed).', 'alphabridge-mcp' ),
				'control'          => __( 'In the uploads folder: a test file beside the folder was not served at the address of the uploads folder, so the check would prove nothing.', 'alphabridge-mcp' ),
				'served'           => __( 'In the uploads folder: a test file in the folder was served: the web server does not honour its .htaccess or web.config.', 'alphabridge-mcp' ),
			),
		);
	}

	/** @var string|null The id read in this request. */
	private static $id = null;

	/** @var bool|null Whether the site this copy lies in keeps its store beside itself, as this request found it (site_keeps()). */
	private static $site_keeps = null;

	/** @var array|null The proof of this request. */
	private static $proof = null;

	/** The calls to the outside (the seam); only the tests put another object here. */
	private static $naht_protected_store = null;

	/**
	 * @var array<string,true> What this request made and noted (temp files,
	 *                         the building folder, the files of the
	 *                         self-check, a tree being copied): it may
	 *                         remove them (delete_path()).
	 */
	private static $noted = array();

	/** @var array<string,true> The trees put_tree() copies right now: only into them write_file() writes below a tree. */
	private static $building = array();

	/**
	 * The calls object: the stand-in of a test, else the real calls.
	 *
	 * @return AB_MCP_Protected_Store_Calls
	 */
	private static function calls() {
		return self::$naht_protected_store ?? new AB_MCP_Protected_Store_Calls();
	}

	/**
	 * The free bytes of the disk of the store, in the form of their row of
	 * AB_MCP_Store_Inputs::TABLE, or null where they are not known
	 * (AB_MCP_Store_Budget::book()).
	 *
	 * @param string $root Folder of the store.
	 * @return int|float|null
	 */
	public static function free_space( $root ) {
		return AB_MCP_Store_Inputs::read( 'budget.free', self::calls()->free( $root ) );
	}

	/**
	 * Back to the real calls.
	 */
	public static function real_calls() {
		self::$naht_protected_store = null;
	}

	/* ------------------------------------------------------- place and proof */

	/**
	 * Whether the store can be used, as this request found it: a hint for a
	 * caller (no export, no import, no run without it), never the release
	 * of a write, which every writer and reader checks afresh (admitted()).
	 *
	 * @param object|null $fetcher See proof().
	 * @return bool
	 */
	public static function available( $fetcher = null ) {
		return self::proof( $fetcher )['available'];
	}

	/**
	 * Where the store is and why it is there, or why there is none (decision
	 * 7). Decided once per request; with a fetcher or force, anew.
	 *
	 * @param object|null $fetcher Object whose get( $url, $args ) asks an
	 *                             address as AB_MCP_Outbound::get() does;
	 *                             null for AB_MCP_Outbound itself.
	 * @param bool        $force   Make the self-check now, whatever the
	 *                             record says.
	 * @return array{available:bool,where:string|null,checked:int,reason:string|null,findings:array<string,string>,detail:array,php:bool|null,message:string|null}
	 *         where 'outside' or 'uploads'; reason (without a store) 'no_id',
	 *         'no_document_root' or 'none' with a finding per place
	 *         (findings()); detail the statuses or the error code of the
	 *         last self-check; php in the uploads whether that check found
	 *         a PHP file below stage and backups refused without running it
	 *         (null where it did not ask, and beside WordPress; E4); message
	 *         the reason and the way.
	 */
	public static function proof( $fetcher = null, $force = false ) {
		if ( null !== self::$proof && null === $fetcher && ! $force ) {
			return self::$proof;
		}
		self::$proof = self::decide( $fetcher, (bool) $force, true );
		return self::$proof;
	}

	/**
	 * Whether there is no store only as nothing can be written: beside
	 * WordPress a folder would lie in the web, and the one in the uploads,
	 * the other place, takes no file (its rights, or a full disk). No rule of
	 * the hosting helps there.
	 *
	 * @param array $proof proof(), or the data of refusal(): reason and findings.
	 * @return bool
	 */
	public static function unwritable( array $proof ) {
		$found = (array) ( $proof['findings'] ?? array() );
		return 'none' === ( $proof['reason'] ?? null ) && 'docroot' === ( $found['outside'] ?? null ) && 'not_writable' === ( $found['uploads'] ?? null );
	}

	/**
	 * The refusal while there is no store: the reason and the way.
	 *
	 * @return WP_Error
	 */
	public static function refusal() {
		$proof = self::proof();
		return new WP_Error(
			'ab_mcp_store_unavailable',
			(string) $proof['message'],
			array(
				'reason'   => $proof['reason'],
				'findings' => $proof['findings'],
			)
		);
	}

	/**
	 * The folder of the store, when there is one.
	 *
	 * @return string|WP_Error
	 */
	public static function root() {
		$proof = self::proof();
		if ( ! $proof['available'] ) {
			return self::refusal();
		}
		return self::candidates( self::install_id() )[ $proof['where'] ];
	}

	/**
	 * The id of this installation, made where there is none.
	 *
	 * @param bool $make Make it where there is none.
	 * @return string 32 hex, or '' where it cannot be stored (or $make is false and there is none).
	 */
	public static function install_id( $make = true ) {
		if ( null !== self::$id && '' !== self::$id ) {
			return self::$id;
		}
		$raw = self::read_id();
		if ( null === $raw && $make ) {
			self::insert_id( self::new_id() );
			$raw = self::read_id();
		} elseif ( null !== $raw && ! self::valid_id( $raw ) && $make ) {
			self::replace_id( $raw );
			$raw = self::read_id();
		}
		self::$id = ( null !== $raw && self::valid_id( $raw ) ) ? $raw : '';
		return self::$id;
	}

	/**
	 * Forget what this request read (after a change of the option or the
	 * folders in this request).
	 */
	public static function forget() {
		self::$id         = null;
		self::$proof      = null;
		self::$site_keeps = null;
	}

	/**
	 * What the ownership manifest of this installation holds for an id. The
	 * address is the one of the option home, which no filter of home_url()
	 * changes (a plugin that gives each language its own address).
	 *
	 * @param string $id Id.
	 * @return array<string,string>
	 */
	public static function identity( $id ) {
		global $wpdb;
		$abspath = realpath( ABSPATH );
		$home    = AB_MCP_Staging::normalize_url( get_option( 'home' ) );
		return array(
			'format'     => self::FORMAT,
			'install_id' => (string) $id,
			'abspath'    => false === $abspath ? untrailingslashit( ABSPATH ) : $abspath,
			'database'   => hash( 'sha256', ( defined( 'DB_NAME' ) ? (string) DB_NAME : '' ) . '|' . ( isset( $wpdb->prefix ) ? (string) $wpdb->prefix : '' ) ),
			'address'    => '' === $home ? AB_MCP_Staging::normalize_url( home_url() ) : $home,
		);
	}

	/**
	 * Whether a folder is this installation's: a folder, no link, with an
	 * ownership manifest whose every field is this installation's.
	 *
	 * @param string $dir Folder.
	 * @param string $id  Id of this installation.
	 * @return bool
	 */
	public static function owns( $dir, $id ) {
		return 'own' === self::owner_of( $dir, $id );
	}

	/**
	 * Whose folder it is: own (owns()); foreign, where its manifest is there and
	 * read and is not this installation's, or is surely not there; unread, where
	 * that could not be read now, or not whole, or the file system says both of
	 * it: such a folder is never taken for another
	 * installation's, which would give this one a new id and leave its backups
	 * behind (decide()).
	 *
	 * @param string     $dir Folder.
	 * @param string     $id  Id of this installation.
	 * @param array|null $is  What the manifest has to hold; null for what
	 *                        identity() says (uninstall_copy() asks for a copy).
	 * @return string own, foreign or unread.
	 */
	private static function owner_of( $dir, $id, ?array $is = null ) {
		$file = $dir . '/' . self::OWNER;
		if ( '' === (string) $id || is_link( $dir ) || is_link( $file ) ) {
			return 'foreign';
		}
		if ( ! is_file( $file ) ) {
			return is_file( $dir ) || is_dir( $file ) || ( ! file_exists( $file ) && self::absent( $file ) ) ? 'foreign' : 'unread';
		}
		clearstatcache( true, $file );
		$size = @filesize( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( $size > 4096 ) {
			return 'foreign';
		}
		// Fewer bytes than the file holds are no manifest of another installation.
		$text = self::calls()->read( $file, 4096 );
		if ( ! is_string( $text ) || '' === $text || strlen( $text ) !== $size ) {
			return 'unread';
		}
		$found = json_decode( $text, true );
		if ( ! is_array( $found ) ) {
			return 'foreign';
		}
		foreach ( $is ?? self::identity( $id ) as $key => $value ) {
			if ( ! isset( $found[ $key ] ) || ! is_string( $found[ $key ] ) || ! hash_equals( self::comparable( $key, $value ), self::comparable( $key, $found[ $key ] ) ) ) {
				if ( 'address' === $key && isset( $found[ $key ] ) && is_string( $found[ $key ] ) && self::address_of_before( $value, $found[ $key ] ) ) {
					continue;
				}
				// The address or the folder of WordPress not read now says nothing.
				return '' === $value || ( 'abspath' === $key && false === realpath( ABSPATH ) ) ? 'unread' : 'foreign';
			}
		}
		return 'own';
	}

	/**
	 * Whether the address of a manifest is the one home_url() gave this
	 * installation when its store was made, by a filter: what it gives now, or
	 * a path below the address of the option home (one language of it). Every
	 * other field of the manifest is this installation's (owner_of()).
	 *
	 * @param string $home  The address now (identity()).
	 * @param string $found The address of the manifest.
	 * @return bool
	 */
	private static function address_of_before( $home, $found ) {
		$found = self::comparable( 'address', $found );
		$below = self::comparable( 'address', $home ) . '/';
		return '/' !== $below && ( 0 === strpos( $found, $below ) || $found === self::comparable( 'address', AB_MCP_Staging::normalize_url( home_url() ) ) );
	}

	/**
	 * A field of the manifest as owns() compares it. The address without its
	 * scheme: a site that moves from http to https is the same installation
	 * (host, port and path still count), and its store must not become a
	 * stranger's folder; another host or path is another installation.
	 *
	 * @param string $key   Field.
	 * @param string $value Value.
	 * @return string
	 */
	private static function comparable( $key, $value ) {
		return 'address' === $key ? (string) preg_replace( '#^https?://#', '', $value ) : $value;
	}

	/**
	 * Whether a folder holds a path: the path is the folder or lies below it,
	 * by device and inode along the resolved chain of the path's parents (so
	 * a link or another spelling of a path is seen through). False when
	 * either cannot be read, and under a deadline that is over (R12 of Z8b
	 * branch 5: each stat() only while it is not; the caller passes the
	 * stop on, AB_MCP_Sync_Deadline::stop()). Each stat() and the realpath()
	 * through the helper of the steps (R12b), which asks the deadline first:
	 * where it is over there, false as well.
	 *
	 * @param string     $dir      Folder.
	 * @param string     $path     Path.
	 * @param mixed|null $deadline Null, or a deadline of AB_MCP_Sync_Deadline::at().
	 * @return bool
	 */
	public static function holds( $dir, $path, $deadline = null ) {
		if ( true !== AB_MCP_Sync_Deadline::left( $deadline ) ) {
			return false;
		}
		$target = @AB_MCP_Sync_Step::stat( $deadline, $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( is_wp_error( $target ) ) {
			return false;
		}
		$at = false;
		if ( true === AB_MCP_Sync_Deadline::left( $deadline ) ) {
			$at = @AB_MCP_Sync_Step::realpath( $deadline, $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		if ( is_wp_error( $at ) ) {
			return false;
		}
		if ( false === $target || false === $at ) {
			return false;
		}
		while ( true ) {
			if ( true !== AB_MCP_Sync_Deadline::left( $deadline ) ) {
				return false;
			}
			$here = @AB_MCP_Sync_Step::stat( $deadline, $at ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( is_wp_error( $here ) ) {
				return false;
			}
			if ( false !== $here && $here['dev'] === $target['dev'] && $here['ino'] === $target['ino'] ) {
				return true;
			}
			$up = dirname( $at );
			if ( $up === $at ) {
				return false;
			}
			$at = $up;
		}
	}

	/**
	 * Whether a proof must be made anew: none for this place, older than
	 * RECHECK, or a guard file missing. A failed one is kept RETRY seconds.
	 *
	 * @param array|null $record  The record of the last proof (record()).
	 * @param string     $where   'outside' or 'uploads'.
	 * @param int        $now     Time.
	 * @param bool       $guarded Whether every guard file is there.
	 * @return bool
	 */
	public static function needs_check( $record, $where, $now, $guarded ) {
		if ( ! $guarded || ! is_array( $record ) || $where !== $record['where'] ) {
			return true;
		}
		return ( $now - (int) $record['checked'] ) >= ( $record['ok'] ? self::RECHECK : self::RETRY );
	}

	/**
	 * What the answers of the self-check prove: the control file served with
	 * its content, each test file answered 403 or 404 without its content.
	 * Where those prove the folder, and the PHP files below stage and backups
	 * were asked (E4), the detail says php: true only where each of them was
	 * answered 403 or 404 without its content and without what it prints
	 * when it runs (both hold the content), false otherwise. The folder is
	 * proved for packages and rows either way; a tree goes into it only with
	 * php true (put_tree()).
	 *
	 * @param array|WP_Error   $control The answer for the file beside the folder.
	 * @param array[]|WP_Error $probes  The answers for the three test files.
	 * @param string           $token   The content of the files.
	 * @param array[]|null     $php     The answers for the PHP files below
	 *                                  stage and backups; null where not asked.
	 * @return array{ok:bool,reason:string|null,detail:array}
	 */
	public static function judge( $control, array $probes, $token, $php = null ) {
		if ( is_wp_error( $control ) ) {
			return array(
				'ok'     => false,
				'reason' => 'self_unreachable',
				'detail' => array( 'error' => $control->get_error_code() ),
			);
		}
		$status = (int) wp_remote_retrieve_response_code( $control );
		if ( 200 !== $status || (string) $token !== (string) wp_remote_retrieve_body( $control ) ) {
			return array(
				'ok'     => false,
				'reason' => 'control',
				'detail' => array( 'control' => $status ),
			);
		}
		$statuses = array();
		$served   = false;
		foreach ( $probes as $answer ) {
			if ( is_wp_error( $answer ) ) {
				return array(
					'ok'     => false,
					'reason' => 'self_unreachable',
					'detail' => array( 'error' => $answer->get_error_code() ),
				);
			}
			$code       = (int) wp_remote_retrieve_response_code( $answer );
			$statuses[] = $code;
			if ( ! in_array( $code, array( 403, 404 ), true ) || false !== strpos( (string) wp_remote_retrieve_body( $answer ), (string) $token ) ) {
				$served = true;
			}
		}
		if ( $served || 3 !== count( $statuses ) ) {
			return array(
				'ok'     => false,
				'reason' => 'served',
				'detail' => array( 'probes' => $statuses ),
			);
		}
		$detail = array( 'probes' => $statuses );
		if ( is_array( $php ) ) {
			$answered = array();
			$refused  = count( self::PHP_PROBES ) === count( $php );
			foreach ( $php as $answer ) {
				if ( is_wp_error( $answer ) ) {
					$answered[] = $answer->get_error_code();
					$refused    = false;
					continue;
				}
				$code       = (int) wp_remote_retrieve_response_code( $answer );
				$answered[] = $code;
				if ( ! in_array( $code, array( 403, 404 ), true ) || false !== strpos( (string) wp_remote_retrieve_body( $answer ), (string) $token ) ) {
					$refused = false;
				}
			}
			$detail['php']        = $refused;
			$detail['php_probes'] = $answered;
		}
		return array(
			'ok'     => true,
			'reason' => null,
			'detail' => $detail,
		);
	}

	/* -------------------------------------------------------------- groups */

	/**
	 * Open a group: a package (out, in), a report or the backups of a run.
	 * A package is counted against the budgets under the lock and needs the
	 * bytes it will hold ('declared'). The clean-up runs first, under the
	 * same lock.
	 *
	 * @param string $area Area.
	 * @param array  $meta 'declared' (bytes, packages), 'run_id' (the run it
	 *                     belongs to), 'label' (up to 191 of A-Z a-z 0-9 . _ : -),
	 *                     'binding' (the trust a package was begun with, as
	 *                     the print of a pair; one of another binding counts
	 *                     as open no more, AB_MCP_Store_Budget::package_refusal()).
	 * @return string|WP_Error The id of the group (32 hex).
	 */
	public static function open( $area, array $meta = array() ) {
		$bad = self::bad_area( $area );
		if ( null !== $bad ) {
			return $bad;
		}
		$label = isset( $meta['label'] ) ? (string) $meta['label'] : '';
		if ( ! preg_match( '/^[A-Za-z0-9._:-]{0,191}\z/', $label ) ) {
			return new WP_Error( 'ab_mcp_store_label', 'The label of a group holds up to 191 of the characters A-Z, a-z, 0-9, ".", "_", ":" and "-". Pass one of those, or none.' );
		}
		// The bytes a package declares, in the form of their row of
		// AB_MCP_Store_Inputs::TABLE; none given declares none (a package
		// that declares none is refused by its budget).
		$declared = array_key_exists( 'declared', $meta ) ? AB_MCP_Store_Inputs::read( 'budget.declared', $meta['declared'] ) : 0;
		if ( null === $declared ) {
			return new WP_Error( 'ab_mcp_store_declare', __( 'The bytes a group declares are a whole number of 0 or more. Pass them so, or none.', 'alphabridge-mcp' ) );
		}
		$root = self::root();
		if ( is_wp_error( $root ) ) {
			return $root;
		}
		// The time of the group, later the age the retention reads
		// (sidecar.time), and of the clean-up that comes with it: the one
		// checked clock (Behebung 5b); where it gives no time, no group is
		// made.
		require_once __DIR__ . '/sync/class-sync-run.php';
		$now = AB_MCP_Sync_Run::now();
		if ( null === $now ) {
			return self::clock_unknown();
		}
		$entry = array(
			'format'   => self::FORMAT,
			'gid'      => bin2hex( AB_MCP_Payload_File::random_bytes( 16 ) ),
			'area'     => (string) $area,
			'created'  => $now,
			'user_id'  => (int) get_current_user_id(),
			// No run given: 0, a group without a run; a run given is taken
			// as it is, and whole() below refuses one the table does not
			// hold (Behebung 2, A1: never made 0).
			'run_id'   => array_key_exists( 'run_id', $meta ) ? $meta['run_id'] : 0,
			'declared' => $declared,
			'used'     => 0,
			'label'    => $label,
			'closed'   => false,
			'binding'  => self::binding( isset( $meta['binding'] ) ? $meta['binding'] : '' ),
		);
		if ( ! self::whole( $entry ) ) {
			return self::bad_run();
		}
		$id     = self::install_id();
		$result = self::writing(
			$root,
			static function () use ( $root, $id, $entry, $now ) {
				self::sweep( $root, $id, $now );
				if ( in_array( $entry['area'], self::PACKAGES, true ) ) {
					// The packages counted only where both areas were read
					// whole (Behebung 4: a sidecar that cannot be read was
					// left out of the count); an area that is no plain
					// folder is refused as such.
					if ( null === self::way( $root, array( 'out' ) ) || null === self::way( $root, array( 'in' ) ) ) {
						return self::unsafe();
					}
					$out = self::entries( $root, $id, 'out', $out_whole );
					$in  = self::entries( $root, $id, 'in', $in_whole );
					if ( true !== $out_whole || true !== $in_whole ) {
						return self::unknown_stock( true !== $out_whole ? 'out' : 'in' );
					}
					$refusal = AB_MCP_Store_Budget::package_refusal( array_merge( $out, $in ), $entry['area'], $entry['user_id'], $entry['declared'], $entry['label'], $entry['binding'] );
					if ( null !== $refusal ) {
						return $refusal;
					}
				}
				$area_dir = self::way( $root, array( $entry['area'] ) );
				if ( null === $area_dir ) {
					return self::unsafe();
				}
				$name = self::group_name( $entry['area'], $entry['gid'], $id );
				$side = $area_dir . '/' . $name . '.json';
				// The sidecar first: a folder without one stays (the clean-up
				// counts it unknown), a sidecar without a folder is an empty
				// group.
				if ( true !== self::write_entry( $root, $side, $entry ) || ! self::calls()->mkdir( $area_dir . '/' . $name, 0700 ) ) {
					self::delete_path( $root, $side );
					return new WP_Error( 'ab_mcp_store_write', 'The group could not be made in the protected store. What you can do: free some space, for example by deleting files you no longer need, or give the protected folder (ab-mcp-store) write permission. Then try again.' );
				}
				return $entry['gid'];
			}
		);
		if ( ! is_wp_error( $result ) ) {
			self::schedule();
		}
		return $result;
	}

	/**
	 * Write one file of a group, once: compressed, through a temp file
	 * renamed into place, under the lock. A package takes no more than it
	 * declared, counted as the larger of what its sidecar booked and what its
	 * files hold (held()): a file a request put in place before it died,
	 * without counting it, still counts. Where the files cannot all be
	 * counted (held() null), nothing is written: what the group holds is not
	 * known, for the package's declared bytes nor for the backups of a run.
	 *
	 * @param string $area    Area.
	 * @param string $gid     Group.
	 * @param string $name    File name: a-z, 0-9, ".", "_", "-", up to 64.
	 * @param string $payload Bytes.
	 * @return array{name:string,sha256:string,bytes:int,stored:int}|WP_Error
	 */
	public static function put( $area, $gid, $name, $payload ) {
		$bad = self::bad_ref( $area, $gid, $name );
		if ( null !== $bad ) {
			return $bad;
		}
		$payload = (string) $payload;
		if ( strlen( $payload ) > self::FILE_MAX ) {
			return new WP_Error( 'ab_mcp_store_too_large', sprintf( 'One file of the protected store holds at most %d bytes. Split it into parts and use a name of its own for each.', self::FILE_MAX ) );
		}
		$root = self::root();
		if ( is_wp_error( $root ) ) {
			return $root;
		}
		$id = self::install_id();
		return self::writing(
			$root,
			static function () use ( $root, $id, $area, $gid, $name, $payload ) {
				$found = self::group( $root, $area, self::group_name( $area, $gid, $id ), $gid );
				if ( ! is_array( $found ) ) {
					return $found;
				}
				list( $side, $dir, $entry ) = $found;
				$path = $dir . '/' . $name;
				if ( false !== @lstat( $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					return new WP_Error( 'ab_mcp_store_exists', 'This group holds a file of that name already, and a file of the protected store is written once. Use another name for it.' );
				}
				$bytes = strlen( $payload );
				$held  = self::held( $dir );
				if ( null === $held ) {
					return self::used_unknown();
				}
				$used = max( $entry['used'], $held );
				if ( in_array( $area, self::PACKAGES, true ) && $used + $bytes > $entry['declared'] ) {
					return new WP_Error( 'ab_mcp_store_over_declared', sprintf( 'The package was opened for %1$d bytes and holds %2$d; this file (%3$d bytes) would take it past them. Use a package opened with the size it needs.', $entry['declared'], $used, $bytes ) );
				}
				$blob    = AB_MCP_Payload_File::compress( $payload );
				$written = self::write_file( $root, $path, $blob, array( 'exclusive' => true ) );
				if ( true !== $written ) {
					return 'ab_mcp_store_device' === $written->get_error_code() ? $written : new WP_Error( 'ab_mcp_store_write', 'The file could not be written to the protected store. What you can do: free some space, for example by deleting files you no longer need, or give the protected folder (ab-mcp-store) write permission. Then try again.' );
				}
				$entry['used'] = $used + $bytes;
				if ( true !== self::write_entry( $root, $side, $entry ) ) {
					self::delete_path( $root, $path );
					return new WP_Error( 'ab_mcp_store_write', 'The file could not be recorded in the protected store, so it was taken out again. What you can do: free some space, for example by deleting files you no longer need, or give the protected folder (ab-mcp-store) write permission. Then try again.' );
				}
				return array(
					'name'   => $name,
					'sha256' => hash( 'sha256', $payload ),
					'bytes'  => $bytes,
					'stored' => strlen( $blob ),
				);
			}
		);
	}

	/**
	 * Read one file of a group, verified against the SHA-256 put() returned.
	 * With a deadline (R12 of Z8b branch 5; read_gate()) each step of the
	 * way and of the file begins only while it is not over, and its stop is
	 * the answer, never a file missing, unread or damaged.
	 *
	 * @param string     $area     Area.
	 * @param string     $gid      Group.
	 * @param string     $name     File name.
	 * @param string     $sha256   SHA-256 of the raw bytes.
	 * @param mixed|null $deadline Null, or a deadline of AB_MCP_Sync_Deadline::at().
	 * @return string|WP_Error
	 */
	public static function get( $area, $gid, $name, $sha256, $deadline = null ) {
		$bad = self::bad_ref( $area, $gid, $name );
		if ( null !== $bad ) {
			return $bad;
		}
		$gate = self::read_gate( $deadline );
		if ( true !== $gate ) {
			return $gate;
		}
		$root = self::root();
		if ( is_wp_error( $root ) ) {
			return $root;
		}
		$admitted = self::admitted( $root );
		if ( true !== $admitted ) {
			return $admitted;
		}
		$found = self::group( $root, $area, self::group_name( $area, $gid, self::install_id() ), $gid, $deadline );
		if ( ! is_array( $found ) ) {
			return $found;
		}
		$path = $found[1] . '/' . $name;
		$gate = AB_MCP_Sync_Deadline::left( $deadline );
		if ( true !== $gate ) {
			return $gate;
		}
		// Each step through the helper of the steps (R12b): lstat() of the
		// path, then plain() with its own lstat(), each after its check.
		$there = @AB_MCP_Sync_Step::lstat( $deadline, $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( is_wp_error( $there ) ) {
			return $there;
		}
		if ( false !== $there ) {
			$plain = self::plain( $path, 'file', $deadline );
			if ( is_wp_error( $plain ) ) {
				return $plain;
			}
			if ( ! $plain ) {
				return self::unsafe();
			}
		}
		$raw = AB_MCP_Payload_File::read( $path, $sha256, self::FILE_MAX + 65536, self::FILE_MAX, $deadline );
		if ( ! is_wp_error( $raw ) ) {
			return $raw;
		}
		$stop = AB_MCP_Sync_Deadline::stop( $deadline );
		if ( null !== $stop ) {
			return $stop;
		}
		switch ( $raw->get_error_code() ) {
			case 'missing':
				return new WP_Error( 'ab_mcp_store_missing', __( 'The file was not found in its group of the protected store, or it could not be inspected there; the store does not tell which. Where it belongs to a package or a report whose source is still there, make that anew. A backup of what a run already replaced cannot be made anew: check the object in wp-admin, or look for it in a backup of the site. Where the file should still be there, give the protected folder (ab-mcp-store) and everything in it read and write permission in the file manager of your hosting, then try again.', 'alphabridge-mcp' ) );
			case 'read':
				return new WP_Error( 'ab_mcp_store_read', 'The file of the protected store could not be read. Try again. If it keeps failing, give the protected folder (ab-mcp-store) and everything in it read and write permission in the file manager of your hosting.' );
			default:
				return new WP_Error( 'ab_mcp_store_corrupt', 'The file of the protected store failed its check against its SHA-256, so it is not used. Make it again. If it keeps failing, something else may be writing into the protected folder (ab-mcp-store); once that is over, try again.' );
		}
	}

	/**
	 * The groups of an area, oldest first. With a deadline (R12 of Z8b
	 * branch 5; read_gate()) the way, the listing, each sidecar and each
	 * entry only while it is not over, and its stop is the answer, never an
	 * area not listed or a group left out.
	 *
	 * @param string     $area     Area.
	 * @param mixed|null $deadline Null, or a deadline of AB_MCP_Sync_Deadline::at().
	 * @return array[]|WP_Error Entries: gid, area, created, user_id, run_id, declared, used, label, closed, expires.
	 */
	public static function groups( $area, $deadline = null ) {
		$bad = self::bad_area( $area );
		if ( null !== $bad ) {
			return $bad;
		}
		$gate = self::read_gate( $deadline );
		if ( true !== $gate ) {
			return $gate;
		}
		$root = self::root();
		if ( is_wp_error( $root ) ) {
			return $root;
		}
		$admitted = self::admitted( $root );
		if ( true !== $admitted ) {
			return $admitted;
		}
		if ( null === self::way( $root, array( $area ), $deadline ) ) {
			return self::stopped_or( $deadline, self::unsafe() );
		}
		$out     = array();
		$entries = self::entries( $root, self::install_id(), $area, $whole, $deadline );
		if ( null === $whole || null !== AB_MCP_Sync_Deadline::stop( $deadline ) ) {
			return self::stopped_or( $deadline, self::unlisted( $area ) );
		}
		foreach ( $entries as $entry ) {
			$gate = AB_MCP_Sync_Deadline::left( $deadline );
			if ( true !== $gate ) {
				return $gate;
			}
			unset( $entry['format'] );
			$keep             = self::keep( $area );
			$entry['expires'] = null === $keep ? null : $entry['created'] + $keep;
			$out[]            = $entry;
		}
		$gate = AB_MCP_Sync_Deadline::left( $deadline );
		return true === $gate ? $out : $gate;
	}

	/**
	 * The gate of a reader under a deadline (R12 of Z8b branch 5), before
	 * the store is asked where it is: true without a deadline; the stop
	 * where the deadline is over or is no deadline; and, where this request
	 * has not decided the store yet ($proof null), a refusal of its own,
	 * kept as the stop of the deadline (halt()): a reader under a deadline
	 * never starts the decision and its self-check (proof()), which no
	 * deadline interrupts. The caller decides it before its deadline
	 * (checked() of the swap of the code in Pro); the fresh admission (admitted())
	 * stays.
	 *
	 * @param mixed|null $deadline Null, or a deadline.
	 * @return true|WP_Error
	 */
	private static function read_gate( $deadline ) {
		$left = AB_MCP_Sync_Deadline::left( $deadline );
		if ( true !== $left || null === $deadline || null !== self::$proof ) {
			return $left;
		}
		return AB_MCP_Sync_Deadline::halt( $deadline, new WP_Error( 'ab_mcp_store_undecided', __( 'Where the protected store is was not decided yet in this request, and this reading has a time limit, so it does not decide it now (its check can take longer than the time left) and reads nothing of the store. Call again. Where it keeps failing, it is a fault of AlphaBridge MCP, not of the site (the caller decides the store before such a reading): update AlphaBridge MCP.', 'alphabridge-mcp' ) ) );
	}

	/**
	 * The stop of a reading under a deadline where a helper answered «not
	 * read», else the refusal of the reader.
	 *
	 * @param mixed|null $deadline Null, or a deadline.
	 * @param WP_Error   $refusal  The refusal of the reader.
	 * @return WP_Error
	 */
	private static function stopped_or( $deadline, WP_Error $refusal ) {
		$stop = AB_MCP_Sync_Deadline::stop( $deadline );
		return null === $stop ? $refusal : $stop;
	}

	/**
	 * The entry of one group of an area, as its sidecar holds it (gid, area,
	 * created, user_id, run_id, declared, used, label, closed), read whole,
	 * or the refusal: a sidecar that cannot be read, is not there or is not
	 * an entry of its area whole (sidecar()) is an error of its own, never
	 * left out as a group not listed (Z8b branch 5, K2: the stage reads the
	 * run its group is bound to, complete() of the stage of the code in Pro).
	 *
	 * With a deadline (R12 of Z8b branch 5; read_gate()) the way and the
	 * sidecar only while it is not over, and its stop is the answer.
	 *
	 * @param string     $area     Area.
	 * @param string     $gid      Group.
	 * @param mixed|null $deadline Null, or a deadline of AB_MCP_Sync_Deadline::at().
	 * @return array|WP_Error
	 */
	public static function entry( $area, $gid, $deadline = null ) {
		$bad = self::bad_ref( $area, $gid, 'x' );
		if ( null !== $bad ) {
			return $bad;
		}
		$gate = self::read_gate( $deadline );
		if ( true !== $gate ) {
			return $gate;
		}
		$root = self::root();
		if ( is_wp_error( $root ) ) {
			return $root;
		}
		$admitted = self::admitted( $root );
		if ( true !== $admitted ) {
			return $admitted;
		}
		$area_dir = self::way( $root, array( $area ), $deadline );
		if ( null === $area_dir ) {
			return self::stopped_or( $deadline, self::unsafe() );
		}
		$read = self::sidecar( $area_dir . '/' . self::group_name( $area, $gid, self::install_id() ) . '.json', $area, $deadline );
		$stop = AB_MCP_Sync_Deadline::stop( $deadline );
		if ( null !== $stop ) {
			return $stop;
		}
		if ( 'own' !== $read[0] || $gid !== $read[1]['gid'] ) {
			return new WP_Error( 'ab_mcp_store_entry', __( 'The entry of the group could not be read whole in the protected store (its sidecar cannot be read, is not there, or is not of its form), so what the group is bound to is not known. Try again. If it keeps failing, give the protected folder (ab-mcp-store) and everything in it read and write permission in the file manager of your hosting.', 'alphabridge-mcp' ) );
		}
		$entry = $read[1];
		unset( $entry['format'] );
		return $entry;
	}

	/**
	 * The groups of an area for a budget: only where the area was read whole
	 * (entries()), else the refusal with the cause and the way (Behebung 4:
	 * a sidecar that cannot be read, or a listing that failed, left a group
	 * out of the count).
	 *
	 * @param string $area Area.
	 * @return array[]|WP_Error Entries as the table SIDECAR holds them.
	 */
	public static function stock( $area ) {
		$bad = self::bad_area( $area );
		if ( null !== $bad ) {
			return $bad;
		}
		$root = self::root();
		if ( is_wp_error( $root ) ) {
			return $root;
		}
		$admitted = self::admitted( $root );
		if ( true !== $admitted ) {
			return $admitted;
		}
		if ( null === self::way( $root, array( $area ) ) ) {
			return self::unsafe();
		}
		$entries = self::entries( $root, self::install_id(), $area, $whole );
		return true === $whole ? $entries : self::unknown_stock( $area );
	}

	/**
	 * The refusal where an area cannot be listed.
	 *
	 * @param string $area Area.
	 * @return WP_Error
	 */
	private static function unlisted( $area ) {
		/* translators: %s: an area of the protected store (out, in, reports, backups or stage). */
		return new WP_Error( 'ab_mcp_store_unlisted', sprintf( __( 'The area %s of the protected store could not be listed, so none of its groups is read and nothing was changed. What you can do: in the file manager of your hosting, give the protected folder (ab-mcp-store) and everything in it read and write permission. Then try again.', 'alphabridge-mcp' ), $area ) );
	}

	/**
	 * The refusal where the groups of an area cannot all be read, for a
	 * budget: what they hold is not known.
	 *
	 * @param string $area Area.
	 * @return WP_Error
	 */
	private static function unknown_stock( $area ) {
		/* translators: %s: an area of the protected store (out, in, reports, backups or stage). */
		return new WP_Error( 'ab_mcp_store_stock_unknown', sprintf( __( 'The area %s of the protected store could not be read whole (it cannot be listed, or the sidecar of a group in it cannot be read), so what its groups hold is not known and nothing is counted against a budget or written. What you can do: in the file manager of your hosting, give the protected folder (ab-mcp-store) and everything in it read and write permission. Then try again. If that does not help, something else may be writing into that folder; the daily clean-up leaves such a group as it is.', 'alphabridge-mcp' ), $area ) );
	}

	/**
	 * The files of a group, by name, with their size on disk. With a
	 * deadline (R12 of Z8b branch 5; read_gate()) the way, the listing and
	 * each file only while it is not over, and its stop is the answer.
	 *
	 * @param string     $area     Area.
	 * @param string     $gid      Group.
	 * @param mixed|null $deadline Null, or a deadline of AB_MCP_Sync_Deadline::at().
	 * @return array<string,int>|WP_Error
	 */
	public static function files( $area, $gid, $deadline = null ) {
		$bad = self::bad_ref( $area, $gid, 'x' );
		if ( null !== $bad ) {
			return $bad;
		}
		$gate = self::read_gate( $deadline );
		if ( true !== $gate ) {
			return $gate;
		}
		$root = self::root();
		if ( is_wp_error( $root ) ) {
			return $root;
		}
		$admitted = self::admitted( $root );
		if ( true !== $admitted ) {
			return $admitted;
		}
		$found = self::group( $root, $area, self::group_name( $area, $gid, self::install_id() ), $gid, $deadline );
		if ( ! is_array( $found ) ) {
			return $found;
		}
		$dir   = $found[1];
		$out   = array();
		$names = array();
		$gate  = AB_MCP_Sync_Deadline::left( $deadline );
		// The listing, plain() and each size through the helper of the steps
		// (R12b); a listing that fails lists no file, as before (no cast: C1).
		if ( true === $gate ) {
			$names = AB_MCP_Sync_Step::scandir( $deadline, $dir );
		}
		if ( is_wp_error( $names ) ) {
			return $names;
		}
		if ( ! is_array( $names ) ) {
			$names = array();
		}
		foreach ( $names as $file ) {
			$gate = AB_MCP_Sync_Deadline::left( $deadline );
			if ( true !== $gate ) {
				break;
			}
			$file = (string) $file;
			if ( ! self::valid_name( $file ) ) {
				continue;
			}
			$plain = self::plain( $dir . '/' . $file, 'file', $deadline );
			if ( is_wp_error( $plain ) ) {
				return $plain;
			}
			if ( ! $plain ) {
				continue;
			}
			$size = AB_MCP_Sync_Step::filesize( $deadline, $dir . '/' . $file );
			if ( is_wp_error( $size ) ) {
				return $size;
			}
			$out[ $file ] = false === $size ? 0 : $size;
		}
		if ( true !== $gate ) {
			return $gate;
		}
		ksort( $out );
		$gate = AB_MCP_Sync_Deadline::left( $deadline );
		return true === $gate ? $out : $gate;
	}

	/**
	 * Bind a group to a run: while the run is not closed, the clean-up keeps
	 * the group.
	 *
	 * @param string $area   Area.
	 * @param string $gid    Group.
	 * @param int    $run_id Run: a whole number of 1 or more, or 0 to unbind
	 *                       where the area knows groups without a run (SIDECAR).
	 * @return true|WP_Error
	 */
	public static function bind( $area, $gid, $run_id ) {
		$bad = self::bad_ref( $area, $gid, 'x' );
		if ( null !== $bad ) {
			return $bad;
		}
		$root = self::root();
		if ( is_wp_error( $root ) ) {
			return $root;
		}
		$id = self::install_id();
		return self::writing(
			$root,
			static function () use ( $root, $id, $area, $gid, $run_id ) {
				$found = self::group( $root, $area, self::group_name( $area, $gid, $id ), $gid );
				if ( ! is_array( $found ) ) {
					return $found;
				}
				list( $side, , $entry ) = $found;
				$entry['run_id'] = $run_id;
				if ( ! self::whole( $entry ) ) {
					// A run the table does not hold for the area: refused,
					// never made 0 (Behebung 2, A1).
					return self::bad_run();
				}
				return true === self::write_entry( $root, $side, $entry ) ? true : new WP_Error( 'ab_mcp_store_write', 'The group could not be bound to its run in the protected store. What you can do: free some space, for example by deleting files you no longer need, or give the protected folder (ab-mcp-store) write permission. Then try again.' );
			}
		);
	}

	/**
	 * Close a package: its use is done (an import checked whole), so it no
	 * longer counts as open for the budgets of packages and exports
	 * (AB_MCP_Store_Budget::package_refusal()); its bytes count until it is
	 * removed, a day after it was made.
	 *
	 * @param string $area Area.
	 * @param string $gid  Group.
	 * @return true|WP_Error
	 */
	public static function close( $area, $gid ) {
		$bad = self::bad_ref( $area, $gid, 'x' );
		if ( null !== $bad ) {
			return $bad;
		}
		$root = self::root();
		if ( is_wp_error( $root ) ) {
			return $root;
		}
		$id = self::install_id();
		return self::writing(
			$root,
			static function () use ( $root, $id, $area, $gid ) {
				$found = self::group( $root, $area, self::group_name( $area, $gid, $id ), $gid );
				if ( ! is_array( $found ) ) {
					return $found;
				}
				list( $side, , $entry ) = $found;
				$entry['closed'] = true;
				return true === self::write_entry( $root, $side, $entry ) ? true : new WP_Error( 'ab_mcp_store_write', 'The group could not be closed in the protected store. What you can do: free some space, for example by deleting files you no longer need, or give the protected folder (ab-mcp-store) write permission. Then try again.' );
			}
		);
	}

	/**
	 * Remove a group with its files, in every folder of this installation,
	 * through delete_path() (Z37): what an open mark names stays, and with it
	 * the group's folder and its sidecar.
	 *
	 * @param string $area Area.
	 * @param string $gid  Group.
	 * @return bool Whether a group was removed whole.
	 */
	public static function remove( $area, $gid ) {
		if ( null !== self::bad_ref( $area, $gid, 'x' ) ) {
			return false;
		}
		$id      = self::install_id( false );
		$removed = false;
		foreach ( self::own_folders( $id ) as $root ) {
			$name    = self::group_name( $area, $gid, $id );
			$removed = self::locked(
				$root,
				static function () use ( $root, $area, $name, $gid ) {
					// Under the lock, the whole way checked: a linked area or
					// group is never followed.
					if ( ! is_array( self::group( $root, $area, $name, $gid ) ) ) {
						return false;
					}
					return self::delete_group( $root, $area, $name );
				}
			) === true || $removed;
		}
		return $removed;
	}

	/**
	 * Make room for a package its budgets refuse, with groups of the area in
	 * their caller needs no more: the oldest first, only as many as the
	 * budgets ask for (an open one where the packages are too many, any
	 * where the bytes are), and none where all of them would not be enough.
	 * Counted and removed under one lock of the store, and the runs are read
	 * under it: a group of a run that is not closed stays, and where the runs
	 * cannot be read, every group does. No other area is touched.
	 *
	 * @param string[] $gids     Groups of the area in that may go.
	 * @param int      $declared The bytes the package will declare.
	 * @param string   $binding  Its binding (open()).
	 * @return bool Whether the budgets take the package now.
	 */
	public static function make_room( array $gids, $declared, $binding = '' ) {
		$root = self::root();
		if ( is_wp_error( $root ) ) {
			return false;
		}
		$id = self::install_id();
		return true === self::writing(
			$root,
			static function () use ( $root, $id, $gids, $declared, $binding ) {
				$runs  = AB_MCP_Sync_Schema::open_runs();
				$out   = self::entries( $root, $id, 'out', $out_whole );
				$in    = self::entries( $root, $id, 'in', $in_whole );
				$go    = array();
				$check = static function () use ( $out, &$in, $declared, $binding ) {
					return AB_MCP_Store_Budget::package_refusal( array_merge( $out, $in ), 'in', (int) get_current_user_id(), $declared, '', $binding );
				};
				if ( null === $runs || true !== $out_whole || true !== $in_whole ) {
					return false;
				}
				for ( $refusal = $check(); null !== $refusal; $refusal = $check() ) {
					$data = $refusal->get_error_data();
					$open = 'packages' === ( is_array( $data ) ? $data['quota'] ?? null : null );
					$next = null;
					foreach ( $in as $i => $entry ) {
						if ( in_array( $entry['gid'], $gids, true ) && ! in_array( $entry['run_id'], $runs, true ) && ! ( $open && $entry['closed'] ) ) {
							$next = $i;
							break;
						}
					}
					if ( 'ab_mcp_store_quota' !== $refusal->get_error_code() || null === $next ) {
						return false;
					}
					$go[] = $in[ $next ]['gid'];
					unset( $in[ $next ] );
				}
				foreach ( $go as $gid ) {
					if ( ! self::delete_group( $root, 'in', self::group_name( 'in', $gid, $id ) ) ) {
						return false;
					}
				}
				return true;
			}
		);
	}

	/**
	 * Remove a group, its folder first and its sidecar last, the sidecar only
	 * where the folder went whole (delete_path()).
	 *
	 * @param string $root Folder of the store.
	 * @param string $area Area.
	 * @param string $name Name of the group on disk.
	 * @return bool Whether it is gone.
	 */
	private static function delete_group( $root, $area, $name, &$unread = null ) {
		$unread = false;
		$dir    = self::way( $root, array( $area ) );
		if ( null === $dir ) {
			return false;
		}
		return self::delete_path( $root, $dir . '/' . $name, array( 'with' => $dir . '/' . $name . '.json' ), $unread );
	}

	/**
	 * The clean-up (also the daily CRON): in every folder of this installation,
	 * under its lock, the groups the retention lets go (sweep(), kept()), the
	 * temp files of interrupted writes and closed marks.
	 *
	 * @param int|null $now Time (for tests); now when null.
	 * @return array{removed:int,kept:int,unknown:int} Groups removed, groups
	 *         kept for a run beyond their age, and what stays because an
	 *         input of the decision is not known: a sidecar that cannot be
	 *         read, is no plain file or is not as the table SIDECAR says, a
	 *         group whose inputs are not known, a folder without its
	 *         sidecar, an area that cannot be listed or is no plain folder
	 *         (Behebung 3 of Z8b branch 3).
	 */
	public static function cleanup( $now = null ) {
		// The time as given (a test) or the one checked clock (Behebung 5b);
		// one that is no whole number above 0 is unknown, and the clean-up
		// removes no group by it (inputs(), Behebung 3).
		if ( null === $now ) {
			require_once __DIR__ . '/sync/class-sync-run.php';
			$now = AB_MCP_Sync_Run::now();
		}
		$id  = self::install_id( false );
		$sum = array(
			'removed' => 0,
			'kept'    => 0,
			'unknown' => 0,
		);
		foreach ( self::own_folders( $id ) as $root ) {
			$done = self::locked(
				$root,
				static function () use ( $root, $id, $now ) {
					return self::sweep( $root, $id, $now );
				}
			);
			if ( is_array( $done ) ) {
				$sum['removed'] += $done['removed'];
				$sum['kept']    += $done['kept'];
				$sum['unknown'] += $done['unknown'];
			}
		}
		return $sum;
	}

	/**
	 * Whether the clean-up keeps a group: bound to a run that is not closed,
	 * or younger than its area keeps groups. The backups of a run whose row
	 * is there follow the retention contract as the row holds it (decision
	 * 20; AB_MCP_Sync_Schema::backup_rows(): kept, or gone whatever their
	 * age). The backups of a run without a row (a run that was never made, a
	 * row gone with a database put back from an older copy) are kept by
	 * their age, as a close that does not qualify (keep()).
	 *
	 * Trees count as rows (Z8, plan E4 and section 6): a tree lies in a
	 * group (stage or backups) and lives as long as its group, so a backup
	 * tree stays until the retention of its run actually lets it go (the
	 * rule of AB_MCP_Sync_Schema::backup_runs(), read here as backup_rows()),
	 * and a tree of the stage as long as its run is not closed, then a day.
	 * That an open mark keeps a tree beyond this is Z37 (delete_path()), not
	 * this function.
	 *
	 * The inputs (Behebung 3 of Z8b branch 3): exactly those of
	 * RETENTION_INPUTS, each as read and checked whole or null (unknown).
	 * Where one this group needs is null, the group stays and the answer is
	 * null (the clean-up counts it as unknown); one it does not need decides
	 * nothing: a group of no run needs no runs, a group outside backups not
	 * the retention of backups. Any other set of inputs is unknown too, so
	 * no value reaches the decision but through the list.
	 *
	 * @param array $in The inputs, keyed as RETENTION_INPUTS.
	 * @return bool|null True: kept; false: it goes; null: unknown, kept.
	 */
	public static function kept( array $in ) {
		$names = array_keys( $in );
		$list  = array_keys( self::RETENTION_INPUTS );
		sort( $names );
		sort( $list );
		if ( $names !== $list ) {
			return null;
		}
		$entry = $in['entry'];
		if ( ! is_array( $entry ) || ! self::whole( $entry, array( 'area', 'created', 'run_id' ) ) ) {
			return null;
		}
		// Each input in the form of its row of AB_MCP_Store_Inputs::TABLE,
		// read where this group needs it (Behebung 4).
		$run = $entry['run_id'];
		if ( $run > 0 ) {
			$open = AB_MCP_Store_Inputs::read( 'retention.open', $in['open'] );
			if ( null === $open ) {
				return null;
			}
			if ( in_array( $run, $open, true ) ) {
				return true;
			}
			if ( 'backups' === $entry['area'] ) {
				$backups = AB_MCP_Store_Inputs::read( 'retention.backups', $in['backups'] );
				if ( null === $backups ) {
					return null;
				}
				if ( array_key_exists( $run, $backups ) ) {
					return $backups[ $run ];
				}
			}
		}
		$keep = AB_MCP_Store_Inputs::read( 'retention.keep', AB_MCP_Shape::field( $in['keep'], $entry['area'] ) );
		$now  = AB_MCP_Store_Inputs::read( 'retention.now', $in['now'] );
		if ( null === $keep || null === $now ) {
			return null;
		}
		return ( $now - $entry['created'] ) < $keep;
	}

	/**
	 * The inputs of the clean-up of one folder (RETENTION_INPUTS but the
	 * entry of a group, which sweep() reads per group), each read once.
	 *
	 * @param mixed $now The time of the clean-up.
	 * @return array{now:int|null,open:int[]|null,backups:array<int,bool>|null,keep:array<string,int|null>}
	 */
	private static function inputs( $now ) {
		$now = AB_MCP_Store_Inputs::read( 'retention.now', $now );
		return array(
			'now'     => $now,
			'open'    => AB_MCP_Sync_Schema::open_runs(),
			'backups' => null === $now ? null : AB_MCP_Sync_Schema::backup_rows( $now ),
			'keep'    => self::keeps(),
		);
	}

	/**
	 * Seconds each area keeps a group (keep()), by area of the table SIDECAR.
	 *
	 * @return array<string,int|null>
	 */
	private static function keeps() {
		$out = array();
		foreach ( array_keys( self::SIDECAR ) as $area ) {
			$out[ $area ] = self::keep( $area );
		}
		return $out;
	}

	/**
	 * Seconds an area keeps a group of no run, and a backup whose run has
	 * no row (kept()): a backup as a close that does not qualify,
	 * UNQUALIFIED_DAYS or the days of the filter where more (decision 20,
	 * rule 5, as AB_MCP_Sync_Schema::keep_until() stores them). Null for an
	 * area the store has not, and for backups where the days of the filter
	 * are not known (backup_days()).
	 *
	 * @param string $area Area.
	 * @return int|null
	 */
	public static function keep( $area ) {
		if ( 'backups' === $area ) {
			$days = self::backup_days();
			return null === $days ? null : max( AB_MCP_Sync_Schema::UNQUALIFIED_DAYS, $days ) * 86400;
		}
		return is_string( $area ) && isset( self::KEEP[ $area ] ) && in_array( $area, self::AREAS, true ) ? self::KEEP[ $area ] : null;
	}

	/**
	 * Days a qualified close keeps its backups besides the last three
	 * (decision 20, rule 3): BACKUP_DAYS, or what the filter
	 * ab_mcp_staging_backup_days says, a whole number of 0 to 3650 (Pro sets
	 * 30). Null where the filter gives anything else: the days are not known,
	 * and no period is made up from them (Behebung 3 of Z8b branch 3, A2).
	 *
	 * @return int|null
	 */
	public static function backup_days() {
		return AB_MCP_Store_Inputs::read( 'period.days', apply_filters( self::BACKUP_DAYS_FILTER, self::BACKUP_DAYS ) );
	}

	/**
	 * Run $fn under the lock of the store's folder, where there is one: what
	 * $fn does is then ordered against the clean-up, which reads the runs
	 * whose backups it keeps under the same lock right before it removes
	 * groups (sweep()). A way back for a closed run is made here, so no
	 * sweep that read the runs before it removes the backups it needs
	 * (decision 20, rule 4; Codex round 1 of branch 8, A6). Without a folder
	 * there is nothing a sweep could remove, and $fn runs as it is.
	 *
	 * @param callable $fn What runs under the lock.
	 * @return mixed What $fn returns, or WP_Error where the lock could not be taken.
	 */
	public static function under_lock( callable $fn ) {
		$root = self::root();
		if ( is_wp_error( $root ) ) {
			return $fn();
		}
		return self::locked( $root, $fn );
	}

	/**
	 * Take the lock of a folder of the store for $fn, waiting for its holder
	 * (flock(), the pattern of Pro's upload sessions). Not reentrant: $fn
	 * takes no lock of the store.
	 *
	 * @param string   $root Folder of the store.
	 * @param callable $fn   What runs under the lock.
	 * @return mixed What $fn returns, or WP_Error.
	 */
	public static function locked( $root, callable $fn ) {
		$file   = $root . '/' . self::LOCK_FILE;
		$handle = is_link( $file ) ? false : @fopen( $file, 'c' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $handle || ! flock( $handle, LOCK_EX ) ) {
			if ( $handle ) {
				fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			}
			return new WP_Error( 'ab_mcp_store_lock', 'The lock of the protected store could not be taken. Try again in a moment. If it keeps failing, give the protected folder (ab-mcp-store) write permission in the file manager of your hosting; it must also lie on a disk where PHP can lock files.' );
		}
		try {
			return $fn();
		} finally {
			flock( $handle, LOCK_UN );
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
	}

	/**
	 * The lock of a folder of the store for the uninstall alone (Z9; B3 of
	 * Behebung 1): asked again and again without waiting for the holder
	 * (LOCK_NB) until $until, the end of the time the whole uninstall gives
	 * all its folders. Where the lock file cannot be opened (or is a link),
	 * the lock fails for another reason than a holder, or the holder keeps it
	 * until then, $fn does not run: nothing goes back and nothing goes, so
	 * the folder keeps its ownership manifest, marks, backups and
	 * instructions for the way back by hand. locked() waits for the holder
	 * for every other call.
	 *
	 * @param string   $root  Folder of the store.
	 * @param callable $fn    What runs under the lock.
	 * @param float    $until Time (microtime()) after which it asks no more.
	 * @return bool Whether $fn ran under the lock.
	 */
	private static function uninstall_locked( $root, callable $fn, $until ) {
		$file   = $root . '/' . self::LOCK_FILE;
		$handle = is_link( $file ) ? false : @fopen( $file, 'c' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $handle ) {
			return false;
		}
		$busy = 0;
		while ( ! flock( $handle, LOCK_EX | LOCK_NB, $busy ) ) {
			if ( ! $busy || microtime( true ) >= $until ) {
				fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
				return false;
			}
			usleep( 100000 );
		}
		try {
			$fn();
			return true;
		} finally {
			flock( $handle, LOCK_UN );
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
	}

	/**
	 * The lock of a folder of the store for a writer, and under it the record
	 * of the proof read afresh from the table (admitted()): the proof this
	 * request keeps is a hint only, never the release. A request that chose
	 * its place before another request moved the store, or took its proof
	 * back, writes nothing.
	 *
	 * @param string   $root Folder of the store.
	 * @param callable $fn   What writes.
	 * @return mixed What $fn returns, or WP_Error.
	 */
	public static function writing( $root, callable $fn ) {
		return self::locked(
			$root,
			static function () use ( $root, $fn ) {
				$admitted = self::admitted( $root );
				return true === $admitted ? $fn() : $admitted;
			}
		);
	}

	/**
	 * Whether a folder may be used now, by the record as it is in the table:
	 * it is the place bound for this installation's id, and that place holds
	 * a valid proof (valid()). Writers ask under the lock of the folder
	 * (writing()), readers before they read.
	 *
	 * @param string $root Folder of the store.
	 * @return true|WP_Error
	 */
	public static function admitted( $root ) {
		$id    = self::install_id( false );
		$where = array_search( $root, self::candidates( $id ), true );
		$state = self::state( self::stored()['rec'], $id );
		if ( false === $where || $where !== $state['bound'] ) {
			return new WP_Error( 'ab_mcp_store_moved', 'The protected store is no longer in the place this request chose: another request moved it, because that place could not be used any more. Nothing was read or written. Call it again.' );
		}
		if ( ! self::valid( $state, time() ) ) {
			return new WP_Error( 'ab_mcp_store_unproved', 'The protection of the store is not proved any more: a later check failed, or the last proof is older than a day. Nothing was read or written. Call it again over the web, through the MCP endpoint or in wp-admin: that request checks the store anew.' );
		}
		return true;
	}

	/**
	 * Whether a state of the record holds a valid proof of its bound place
	 * (usable()).
	 *
	 * @param array $state state().
	 * @param float $now   Time.
	 * @return bool
	 */
	public static function valid( array $state, $now ) {
		return null !== $state['bound'] && self::usable( $state['seen'][ $state['bound'] ], $now );
	}

	/**
	 * Whether what is known of a place proves it: a success whose check
	 * began after the last failure seen there ended (a tie counts as not
	 * protected), and that ended less than RECHECK seconds ago.
	 *
	 * @param array{ok:array|null,fail:array|null} $at What is known of the place.
	 * @param float                                $now Time.
	 * @return bool
	 */
	public static function usable( array $at, $now ) {
		return null !== $at['ok']
			&& ( null === $at['fail'] || $at['ok']['start'] > $at['fail']['end'] )
			&& ( $now - $at['ok']['end'] ) < self::RECHECK;
	}

	/**
	 * Uninstall (Z9; Free uninstall.php and Pro's uninstall call this and
	 * nothing else of the store): in each folder of this installation, only
	 * where its ownership manifest is this installation's and only under its
	 * lock (uninstall_locked(): where it cannot be taken within the
	 * UNINSTALL_WAIT seconds of the whole uninstall, the folder stays as it
	 * is, limit G-3-9), first every original an open mark names goes back
	 * where its identity is proved (put_back()); then the folder goes through delete_path()
	 * (Z37): what an open mark still names stays, the tree, every folder
	 * above it, the mark and its instruction, and with them the ownership
	 * manifest, the guard files and the lock, so the folder stays this
	 * installation's and, in the uploads, closed to the web. The parent
	 * beside WordPress goes when nothing else is in it; the daily event goes.
	 * The options go with the list of uninstall.php.
	 */
	public static function uninstall() {
		$id    = self::install_id( false );
		$until = microtime( true ) + self::UNINSTALL_WAIT;
		// Before the own folder goes, which says where it is (beside()).
		$parent = self::beside( $id );
		foreach ( self::own_folders( $id ) as $root ) {
			$work = static function () use ( $root ) {
				try {
					self::put_back( $root );
				} catch ( Throwable $e ) {
					// Nothing more goes back; what a mark names stays (Z37).
					unset( $e );
				}
				return self::delete_path(
					$root,
					$root,
					array(
						'all_tmp' => true,
						'last'    => array_merge( array( self::OWNER, self::LOCK_FILE ), array_keys( self::GUARDS ) ),
					)
				);
			};
			// Without the lock nothing runs: a lock that cannot be taken
			// proves no writer away, and another request may be writing
			// there right now; the folder stays with its marks, backups and
			// instructions for the way back by hand (limit G-3-9).
			self::uninstall_locked( $root, $work, $until );
		}
		if ( '' !== $id && is_dir( $parent ) && ! is_link( $parent ) ) {
			// Only when empty: another installation's folder keeps it.
			self::delete_path( $parent, $parent, array( 'empty' => true ) );
		}
		if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
			wp_clear_scheduled_hook( self::CRON );
		}
		self::forget();
	}

	/**
	 * Remove the store of a staging copy this site made of itself, as that copy
	 * goes (AB_MCP_Own_Copy_Remove): the folder of its id beside this site, and
	 * each store in the uploads of the copy. Only one whose ownership manifest
	 * has that id, the folder of the copy and the database with the prefix of
	 * the copy goes, and never the one of this site; the address is not asked,
	 * as somebody may have changed it in the copy. It goes under its own lock,
	 * in pieces: group after group, then the rest, its manifest last, so that
	 * the next request knows it again. What an open mark names stays, and so
	 * does its folder (delete_path()). Nothing goes back to its place, as the
	 * copy has none any more. The folder above goes where nothing is in it.
	 *
	 * @param string            $name    The name of the folder of the copy, in
	 *                                   that of WordPress.
	 * @param string            $prefix  The prefix of its tables.
	 * @param string|null|false $id      Its id, as its tables have it; null or
	 *                                   false where they do not say.
	 * @param string|null       $uploads The folder of its uploads; null for none.
	 * @param float             $until   When the time is used up
	 *                                   (microtime( true )), after one group at
	 *                                   least.
	 * @return array{over:bool,left:array<string,string>} over: call it again;
	 *         left: why a folder stays, by its path: store (an open mark keeps
	 *         something in it), stuck (it does not go), unknown (it does not
	 *         say whose it is).
	 */
	public static function uninstall_copy( $name, $prefix, $id, $uploads, $until ) {
		$said = array(
			'over' => false,
			'left' => array(),
		);
		$site = realpath( ABSPATH );
		if ( false === $site || '' === (string) $name || '' === (string) $prefix ) {
			return $said;
		}
		$calls  = self::calls();
		$parent = self::beside( '' );
		$is     = array(
			'format'   => self::FORMAT,
			'abspath'  => rtrim( $site, '/\\' ) . DIRECTORY_SEPARATOR . $name,
			'database' => hash( 'sha256', DB_NAME . '|' . $prefix ),
		);
		$roots  = self::valid_id( $id ) ? array( $parent . '/' . $id => $id ) : array();
		foreach ( null === $uploads ? array() : (array) $calls->scandir( $uploads ) as $entry ) {
			// Its name is made of the id, so a store says there itself which one it has.
			$found = is_string( $entry ) && 0 === strpos( $entry, self::UPLOADS_PREFIX ) ? json_decode( (string) $calls->read( $uploads . '/' . $entry . '/' . self::OWNER, 4096 ), true ) : null;
			$its   = is_array( $found ) ? $found['install_id'] ?? null : null;
			if ( self::valid_id( $its ) && $entry === self::uploads_name( $its ) ) {
				$roots[ $uploads . '/' . $entry ] = $its;
			}
		}
		foreach ( $roots as $root => $its ) {
			$is['install_id'] = $its;
			if ( $its === self::install_id( false ) || is_link( $root ) || ! is_dir( $root ) ) {
				continue;
			}
			$whose = self::owner_of( $root, $its, $is );
			if ( 'own' !== $whose ) {
				if ( 'unread' === $whose ) {
					$said['left'][ $root ] = 'unknown';
				} elseif ( array( '.', '..' ) === $calls->scandir( $root ) ) {
					// A request ended between the manifest and the folder.
					self::delete_path( $root, $root, array( 'empty' => true ) );
				}
				continue;
			}
			$gone = false;
			$ran  = self::uninstall_locked(
				$root,
				static function () use ( $root, $its, $is, $until, &$said, &$gone ) {
					$gone = self::clear_copy( $root, $its, $is, $until, $said['over'] );
				},
				$until
			);
			$lock = $root . '/' . self::LOCK_FILE;
			if ( ! $ran && ! is_link( $lock ) && is_writable( file_exists( $lock ) ? $lock : $root ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable
				// A request of the copy that began before it was shut still works there.
				$said['over'] = true;
			}
			if ( $said['over'] ) {
				return $said;
			}
			if ( ! $gone ) {
				$said['left'][ $root ] = array() === self::guard( $root )['named'] ? 'stuck' : 'store';
			}
		}
		if ( self::valid_id( $id ) && is_dir( $parent ) && ! is_link( $parent ) ) {
			// Only when empty: the store of this site keeps it.
			self::delete_path( $parent, $parent, array( 'empty' => true ) );
		}
		return $said;
	}

	/**
	 * A piece of uninstall_copy(), under the lock of the folder.
	 *
	 * @param string $root  Folder of the store.
	 * @param string $id    Its id.
	 * @param array  $is    What its manifest has to hold.
	 * @param float  $until When the time is used up.
	 * @param bool   $over  Gets whether it is, with groups left.
	 * @return bool Whether the folder is gone.
	 */
	private static function clear_copy( $root, $id, array $is, $until, &$over ) {
		if ( 'own' !== self::owner_of( $root, $id, $is ) ) {
			return ! is_dir( $root );
		}
		$calls = self::calls();
		$how   = array( 'all_tmp' => true );
		$went  = false;
		foreach ( self::AREAS as $area ) {
			// A link goes itself, with the rest below: what it leads to is somebody else's.
			foreach ( is_link( $root . '/' . $area ) ? array() : array_diff( (array) $calls->scandir( $root . '/' . $area ), array( false, '.', '..' ) ) as $entry ) {
				if ( '.json' === substr( $entry, -5 ) ) {
					// It goes with its group.
					continue;
				}
				$path = $root . '/' . $area . '/' . $entry;
				$went = self::delete_path( $root, $path, $how + array( 'with' => $path . '.json' ) ) || $went;
				if ( $went && microtime( true ) >= $until ) {
					$over = true;
					return false;
				}
			}
		}
		$all = true;
		foreach ( array_diff( (array) $calls->scandir( $root ), array( false, '.', '..', self::OWNER, self::LOCK_FILE ), array_keys( self::GUARDS ) ) as $entry ) {
			$all = self::delete_path( $root, $root . '/' . $entry, $how ) && $all;
		}
		return $all && self::delete_path( $root, $root, $how + array( 'last' => array( self::OWNER ) ) );
	}

	/**
	 * Put back the originals the open marks of a folder name, where their
	 * identity is proved (Z9, E4): the old version lies whole in its backup
	 * (device, inode and, where the mark has it, the hash of its manifest as
	 * the mark says), and the target is missing, or holds the new version of
	 * the swap (its identity as the mark says, and its place in stage is
	 * free): then the new version goes back to its place in stage and the old
	 * one to the target, and the mark is closed. Otherwise nothing is moved,
	 * and the tree, the mark and its instruction stay (delete_path()). Under
	 * the lock of the folder (uninstall()).
	 *
	 * @param string $root Folder of the store.
	 * @return string[] The marks closed.
	 */
	private static function put_back( $root ) {
		$calls  = self::calls();
		$closed = array();
		$names  = $calls->scandir( $root . '/' . self::MARKS );
		foreach ( false === $names ? array() : $names as $mid ) {
			if ( ! preg_match( '/^[0-9a-f]{32}\z/', $mid ) ) {
				continue;
			}
			$mark = self::read_mark( $root, $mid );
			if ( ! is_array( $mark ) || 'closed' === $mark['state'] ) {
				continue;
			}
			$old = null;
			$new = null;
			foreach ( $mark['trees'] as $tree ) {
				if ( 'backup' === $tree['role'] ) {
					$old = $tree;
				} elseif ( 'stage' === $tree['role'] ) {
					$new = $tree;
				}
			}
			$target = $mark['target'];
			if ( null === $old || ! self::is_tree( $root . '/' . $old['path'], $old ) ) {
				continue;
			}
			if ( ! self::listed( $target ) ) {
				// The target is missing (its folder lists it not): the old
				// version goes back to it.
				if ( ! $calls->rename( $root . '/' . $old['path'], $target ) ) {
					continue;
				}
			} elseif ( null !== $new && self::is_tree( $target, $new ) && false === $calls->lstat( $root . '/' . $new['path'] ) ) {
				// The new version is at the target: back to its place, the
				// old one to the target.
				if ( ! $calls->rename( $target, $root . '/' . $new['path'] ) || ! $calls->rename( $root . '/' . $old['path'], $target ) ) {
					continue;
				}
			} else {
				continue;
			}
			if ( true === self::close_mark_in( $root, $mid, $mark ) ) {
				$closed[] = $mid;
			}
		}
		return $closed;
	}

	/**
	 * Whether a path is the tree a mark names: a folder or file (no link) of
	 * its form with its device and inode, and, where the mark holds one, the
	 * hash of its manifest read now.
	 *
	 * @param string $path Path.
	 * @param array  $tree The tree as the mark names it.
	 * @return bool
	 */
	private static function is_tree( $path, array $tree ) {
		$stat = self::calls()->lstat( $path );
		if ( false === $stat || (int) $stat['dev'] !== (int) $tree['dev'] || (int) $stat['ino'] !== (int) $tree['ino'] ) {
			return false;
		}
		$type = $stat['mode'] & 0170000;
		if ( ( 'folder' === $tree['form'] ? 0040000 : 0100000 ) !== $type ) {
			return false;
		}
		if ( null === $tree['hash'] ) {
			return true;
		}
		$read = self::read_tree( $path );
		return $read['complete'] && null !== $read['hash'] && hash_equals( (string) $tree['hash'], (string) $read['hash'] );
	}

	/**
	 * Whether the folder of a path lists it: a path that is missing only by a
	 * failed lstat() is no free target (fail closed).
	 *
	 * @param string $path Path.
	 * @return bool True where listed, or where its folder cannot be listed.
	 */
	private static function listed( $path ) {
		$names = self::calls()->scandir( dirname( $path ) );
		return false === $names || in_array( basename( $path ), $names, true ) || false !== self::calls()->lstat( $path );
	}

	/* --------------------------------------------------------------- trees */

	/**
	 * Put a tree into a group of the area stage or backups (Z7, plan E4): the
	 * one way a tree comes into the store, and the one place of its rules:
	 *
	 * - never over another: the place of the tree is free, and a tree is
	 *   never renamed or changed in the store afterwards (write_file() writes
	 *   below a tree only while this function copies it; the store renames
	 *   nothing of a tree but where uninstall() puts an original back);
	 * - the store and the folder the tree stands for ($target, the folder or
	 *   file of the unit in the site) are on one device, else
	 *   code:store_device: a rename between them would copy, not move;
	 * - a tree with a file that configures the web server or PHP
	 *   (SERVER_CONFIG, at any depth) only in the store beside WordPress; in
	 *   the uploads only without one, and only where the self-check answered
	 *   a PHP file below stage and below backups with 403 or 404 without
	 *   running it, else code:store_web;
	 * - what goes in comes back byte for byte: the manifest of the copy
	 *   (AB_MCP_Sync_File_Manifest::unit()) is the one of the source, read
	 *   whole before, else the call does not take it (ab_mcp_store_tree_changed:
	 *   it differs, or it was not read back whole, as when the time of the
	 *   reading runs out) and tries to remove it (delete_path(), whose result
	 *   is not asked: the message claims no more).
	 *
	 * With a source the tree is a copy of it, file by file through
	 * write_file(), with the modes of the source. Without one only the place
	 * is checked and given, for the old version itself, which the swap
	 * (branch 5) renames from $target into it under its mark: the same rules,
	 * read from $target.
	 *
	 * @param string      $area   'stage' or 'backups'.
	 * @param string      $gid    A group of that area (open()).
	 * @param string      $name   Name of the tree in the group: the name of the folder or
	 *                            file of the unit in the site, up to 255 bytes, by the
	 *                            rule of is_tree_name() (not valid_name(), which names
	 *                            the store's own files).
	 * @param string      $target The folder or file of the unit in the site (absolute; its folder exists).
	 * @param string|null $source A folder or file to copy; null for the place only.
	 * @return array{path:string,hash:string,form:string,files:int,bytes:int,where:string,copied:bool}|WP_Error
	 */
	public static function put_tree( $area, $gid, $name, $target, $source = null ) {
		$bad = self::bad_tree_ref( $area, $gid, $name );
		if ( null !== $bad ) {
			return $bad;
		}
		$target = (string) $target;
		$source = null === $source ? null : (string) $source;
		foreach ( null === $source ? array( $target ) : array( $target, $source ) as $path ) {
			if ( ! self::absolute( $path ) ) {
				return new WP_Error( 'ab_mcp_store_tree_path', __( 'A tree names the folder of its unit and its source by an absolute path without "." or ".." in it. Pass such a path.', 'alphabridge-mcp' ) );
			}
		}
		$root = self::root();
		if ( is_wp_error( $root ) ) {
			return $root;
		}
		// A store in the uploads proved before PHP was asked below stage and
		// backups (an older version of this plugin): asked now, so the tree
		// does not wait a day for the next check.
		$proof = self::proof();
		if ( 'uploads' === $proof['where'] && null === $proof['php'] ) {
			self::proof( null, true );
			$root = self::root();
			if ( is_wp_error( $root ) ) {
				return $root;
			}
		}
		$id = self::install_id();
		return self::writing(
			$root,
			static function () use ( $root, $id, $area, $gid, $name, $target, $source ) {
				$found = self::group( $root, $area, self::group_name( $area, $gid, $id ), $gid );
				if ( ! is_array( $found ) ) {
					return $found;
				}
				$calls = self::calls();
				$place = $found[1] . '/' . $name;
				if ( false !== $calls->lstat( $place ) ) {
					return new WP_Error( 'ab_mcp_store_tree_exists', __( 'This group holds a tree or file of that name already, and a tree is never put over another. Use a new group for the tree.', 'alphabridge-mcp' ) );
				}
				// One device (E4): a rename between the store and the folder
				// of the unit moves, never copies.
				$here  = $calls->stat( $found[1] );
				$there = $calls->stat( dirname( $target ) );
				if ( false === $here || false === $there || (int) $here['dev'] !== (int) $there['dev'] ) {
					return new WP_Error(
						'code:store_device',
						/* translators: %s: the folder of the unit, relative to the folder of WordPress where it lies there. */
						sprintf( __( 'The protected store lies on another device (file system) than the folder %s, or the device of one of them could not be read, so nothing of this unit goes into the store: a rename between two devices copies and deletes instead of moving in one step. Once the folder ab-mcp-store beside WordPress (or the uploads folder) lies on the file system of wp-content, try again; until then, update the plugin or theme by hand in wp-admin.', 'alphabridge-mcp' ), self::shown_path( dirname( $target ) ) ),
						array( 'folder' => self::shown_path( dirname( $target ) ) )
					);
				}
				$read = self::read_tree( null === $source ? $target : $source );
				if ( $read['complete'] && 'file' === $read['form'] && basename( $target ) !== $name ) {
					// The manifest of a file holds its name: a tree of one file
					// is named as the file of its unit, so that it reads the
					// same in the store and at the target.
					return new WP_Error( 'ab_mcp_store_tree_name', __( 'A tree of one file is named as the file of its unit (the last part of its path in the site). Pass that name.', 'alphabridge-mcp' ) );
				}
				if ( ! $read['complete'] || null === $read['hash'] ) {
					return new WP_Error(
						'ab_mcp_store_tree_unread',
						/* translators: %s: why it was not read whole (a code of the manifest, as unreadable, changed, link, vcs). */
						sprintf( __( 'The folder or file for the tree could not be read whole (%s), so nothing of it went into the protected store. Check that it holds only plain files and folders (no link, no .git) and that nothing writes into it right now, then try again.', 'alphabridge-mcp' ), (string) $read['cause'] ),
						array( 'cause' => $read['cause'] )
					);
				}
				$where = (string) array_search( $root, self::candidates( $id ), true );
				if ( 'outside' !== $where ) {
					$config = self::server_config( $read['entries'] );
					if ( array() !== $config ) {
						return new WP_Error(
							'code:store_web',
							/* translators: %s: the files, relative to the unit, comma-separated. */
							sprintf( __( 'The unit holds a file that configures the web server or PHP (%s), and the protected store of this site lies in the uploads folder, where such a file could open its folder to the web; so it does not go into the store while the store lies there. Ask the person to update the plugin or theme by hand in wp-admin.', 'alphabridge-mcp' ), implode( ', ', array_slice( $config, 0, 5 ) ) ),
							array(
								'why'   => 'server_config',
								'files' => array_slice( $config, 0, 20 ),
							)
						);
					}
					if ( true !== self::php_proved( $id ) ) {
						return new WP_Error(
							'code:store_web',
							__( 'The protected store is in the uploads folder. On this access, the store could not confirm that the web server returns 403 or 404 for a PHP file beneath both stage and backups without running it. Try again. If PHP protection still cannot be confirmed, block web access to folders whose name begins with ab-mcp-store in the settings of your hosting, requests for PHP files included. On a later access, the store repeats the self-check when it is due. With the same store location and all guard files in place, the usual interval is 15 minutes after a failed store self-check and one day after a successful one. Once the PHP check passes, the store takes units that also meet its other requirements. Until then, update the plugin or theme by hand in wp-admin.', 'alphabridge-mcp' ),
							array( 'why' => 'php_proof' )
						);
					}
				}
				$out = array(
					'path'   => $place,
					'hash'   => (string) $read['hash'],
					'form'   => (string) $read['form'],
					'files'  => (int) $read['files'],
					'bytes'  => (int) $read['bytes'],
					'where'  => $where,
					'copied' => false,
				);
				if ( null === $source ) {
					return $out;
				}
				self::$noted[ $place ]    = true;
				self::$building[ $place ] = true;
				try {
					$made = self::copy_tree( $root, $source, $place );
				} catch ( Throwable $e ) {
					$made = new WP_Error( 'ab_mcp_store_write', __( 'The tree could not be written to the protected store. What you can do: free some space, for example by deleting files you no longer need, or give the protected folder (ab-mcp-store) write permission. Then try again.', 'alphabridge-mcp' ) );
				}
				unset( self::$building[ $place ] );
				if ( true === $made ) {
					$back = self::read_tree( $place );
					// A folder by its hash; a file by its size and SHA-256, its
					// name in the store being the one of its unit.
					$same = $back['complete'] && null !== $back['hash'] && ( 'file' === $out['form']
						? isset( $back['entries'][0], $read['entries'][0] ) && 1 === count( $back['entries'] ) && $back['entries'][0][1] === $read['entries'][0][1] && hash_equals( (string) $read['entries'][0][2], (string) $back['entries'][0][2] )
						: hash_equals( $out['hash'], (string) $back['hash'] ) );
					if ( $same ) {
						unset( self::$noted[ $place ] );
						$out['hash']   = (string) $back['hash'];
						$out['copied'] = true;
						return $out;
					}
					$made = new WP_Error( 'ab_mcp_store_tree_changed', __( 'The copy in the protected store could not be confirmed as what was read from the source before it: it differs, or it could not be read back whole. So the call does not take it and tried to remove it; whether all of it is gone was not checked. Check that nothing writes into the source right now, then put the tree anew. If it keeps happening, something else may be writing into the protected folder (ab-mcp-store), or its disk is slow; try again later. If part of the copy remains, use a new group (for a unit of wp_site_push, start a new run).', 'alphabridge-mcp' ) );
				}
				// What this request made of it goes again (delete_path()).
				self::delete_path( $root, $place );
				return $made;
			}
		);
	}

	/**
	 * A new building folder of the store (Z8b branch 4, D4; Auftrag
	 * «Anschluss an die Ablage»): an empty folder right in tmp/ with the
	 * prefix TMP_PREFIX, made by this request and noted. A unit is built
	 * there (a package of wordpress.org downloaded and unpacked, what is
	 * copied from the live unit and out of packages) before it goes into the
	 * store, through put_tree() only, all in one call (D4, decided after the
	 * measurement of 13.11.2026: put_tree() stays in one call). The one way
	 * such a folder is made; it goes through delete_path() only: by the
	 * request that made it, or once its age (its own time, tmp.build_mtime)
	 * passes TMP_AGE, by the clean-up with what is in it. A building of one
	 * call never grows that old while it runs.
	 *
	 * @return string|WP_Error The path.
	 */
	public static function build_dir() {
		$root = self::root();
		if ( is_wp_error( $root ) ) {
			return $root;
		}
		return self::writing(
			$root,
			static function () use ( $root ) {
				if ( null === self::way( $root, array( self::TMP ) ) ) {
					return new WP_Error( 'ab_mcp_store_tmp', __( 'The folder tmp of the protected store is missing or is a link, so nothing is written there. What you can do: in the file manager of your hosting, create a folder named tmp in the protected folder, beside its file owner.json, and give it write permission; remove a link of that name first. Then try again.', 'alphabridge-mcp' ) );
				}
				$tmp = $root . '/' . self::TMP;
				for ( $attempt = 0; $attempt < 3; $attempt++ ) {
					$path = $tmp . '/' . self::TMP_PREFIX . bin2hex( AB_MCP_Payload_File::random_bytes( 8 ) );
					if ( self::calls()->mkdir( $path, 0700 ) ) {
						self::$noted[ $path ] = true;
						return $path;
					}
				}
				return new WP_Error( 'ab_mcp_store_write', __( 'A building folder could not be made in the protected store. What you can do: free some space, for example by deleting files you no longer need, or give the protected folder (ab-mcp-store) write permission. Then try again.', 'alphabridge-mcp' ) );
			}
		);
	}

	/**
	 * Whether this request may remove a path as its own (delete_path()): it
	 * made and noted it, or it lies in a building folder of build_dir() this
	 * request made, or one this call found past its age (D4: what lies in a
	 * building folder goes with it, never by its own time or name).
	 *
	 * @param string $p       Path.
	 * @param string $tmp_dir The folder tmp of the store.
	 * @param array  $aged    The building folders found past their age in this call.
	 * @return bool
	 */
	private static function own_temp( $p, $tmp_dir, array $aged ) {
		$build = self::build_of( $p, $tmp_dir );
		return isset( self::$noted[ $p ] ) || ( null !== $build && ( isset( self::$noted[ $build ] ) || isset( $aged[ $build ] ) ) );
	}

	/**
	 * Whether a path in tmp/ that this request did not make may go
	 * (delete_path(), Z37): only right in tmp/, with the prefix, past
	 * TMP_AGE; never by its ending. The age of a temp file only from its time
	 * in the form of its row of AB_MCP_Store_Inputs::TABLE (Behebung 4: no
	 * cast) and the one checked clock (young(), Behebung 5); of a building
	 * folder by its own row (tmp.build_mtime, Z8b branch 4), and a building
	 * folder past its age takes what is in it with it ($aged).
	 *
	 * @param string $p       Path in tmp/.
	 * @param array  $stat    Its lstat().
	 * @param string $tmp_dir The folder tmp of the store.
	 * @param array  $aged    The building folders found past their age in this call.
	 * @return bool
	 */
	private static function temp_gone( $p, array $stat, $tmp_dir, array &$aged ) {
		$folder = 0040000 === ( $stat['mode'] & 0170000 ) && dirname( $p ) === $tmp_dir;
		$mtime  = $folder ? AB_MCP_Store_Inputs::read( 'tmp.build_mtime', AB_MCP_Shape::field( $stat, 'mtime' ) ) : AB_MCP_Store_Inputs::read( 'file.mtime', AB_MCP_Shape::field( $stat, 'mtime' ) );
		if ( ( dirname( $p ) !== $tmp_dir || 0 !== strpos( basename( $p ), self::TMP_PREFIX ) || self::young( $mtime ) ) ) {
			return false;
		}
		if ( $folder ) {
			$aged[ $p ] = true;
		}
		return true;
	}

	/**
	 * Whether a tree of these paths could go into the store as it lies, asked
	 * before anything of it is written, even into a building folder (Z8b
	 * branch 4, Codex round 1, A1): in the uploads no file that configures
	 * the web server or PHP, and only with the PHP proof below stage and
	 * backups; the same refusals as put_tree() (code:store_web), which asks
	 * them again of the tree it reads.
	 *
	 * @param string[] $paths Paths of the unit (or names in a ZIP).
	 * @return true|WP_Error
	 */
	public static function web_ready( array $paths ) {
		$root = self::root();
		if ( is_wp_error( $root ) ) {
			return $root;
		}
		// A store in the uploads proved before PHP was asked below stage and
		// backups: asked now, as put_tree() does.
		$proof = self::proof();
		if ( null === $proof['php'] && 'uploads' === $proof['where'] ) {
			self::proof( null, true );
			$root = self::root();
			if ( is_wp_error( $root ) ) {
				return $root;
			}
		}
		$id = self::install_id();
		if ( 'outside' === (string) array_search( $root, self::candidates( $id ), true ) ) {
			return true;
		}
		$config = self::server_config( array_map( static fn( $path ) => array( $path ), array_values( array_filter( $paths, 'is_string' ) ) ) );
		if ( array() !== $config || count( $paths ) !== count( array_filter( $paths, 'is_string' ) ) ) {
			return new WP_Error(
				'code:store_web',
				/* translators: %s: the files, relative to the unit, comma-separated. */
				sprintf( __( 'The unit holds a file that configures the web server or PHP (%s), and the protected store of this site lies in the uploads folder, where such a file could open its folder to the web; so it does not go into the store while the store lies there. Ask the person to update the plugin or theme by hand in wp-admin.', 'alphabridge-mcp' ), implode( ', ', array_slice( $config, 0, 5 ) ) ),
				array(
					'why'   => 'server_config',
					'files' => array_slice( $config, 0, 20 ),
				)
			);
		}
		if ( true !== self::locked( $root, static fn() => self::php_proved( $id ) ) ) {
			return new WP_Error(
				'code:store_web',
				__( 'The protected store is in the uploads folder. On this access, the store could not confirm that the web server returns 403 or 404 for a PHP file beneath both stage and backups without running it. Try again. If PHP protection still cannot be confirmed, block web access to folders whose name begins with ab-mcp-store in the settings of your hosting, requests for PHP files included. On a later access, the store repeats the self-check when it is due. With the same store location and all guard files in place, the usual interval is 15 minutes after a failed store self-check and one day after a successful one. Once the PHP check passes, the store takes units that also meet its other requirements. Until then, update the plugin or theme by hand in wp-admin.', 'alphabridge-mcp' ),
				array( 'why' => 'php_proof' )
			);
		}
		return true;
	}

	/**
	 * The building folder a path lies below (delete_path()): a folder right in
	 * tmp/ with the prefix TMP_PREFIX that holds the path; null for a path
	 * right in tmp/ or elsewhere.
	 *
	 * @param string $path    Path.
	 * @param string $tmp_dir The folder tmp of the store.
	 * @return string|null
	 */
	private static function build_of( $path, $tmp_dir ) {
		if ( ! is_string( $path ) || 0 !== strpos( $path, $tmp_dir . '/' ) ) {
			return null;
		}
		$first = strtok( substr( $path, strlen( $tmp_dir ) + 1 ), '/' );
		$top   = $tmp_dir . '/' . $first;
		return false !== $first && $top !== $path && 0 === strpos( $first, self::TMP_PREFIX ) ? $top : null;
	}

	/**
	 * Remove a building folder of build_dir() with what is in it, under the
	 * lock of the store, through delete_path() (no remover of its own): by the
	 * request that made it, else only once its age passes TMP_AGE.
	 *
	 * @param string $path The building folder.
	 * @return bool Whether it is gone.
	 */
	public static function drop_build( $path ) {
		$root = self::root();
		if ( ! is_string( $path ) || is_wp_error( $root ) || dirname( $path ) !== $root . '/' . self::TMP || 0 !== strpos( basename( $path ), self::TMP_PREFIX ) ) {
			return false;
		}
		return true === self::writing(
			$root,
			static function () use ( $root, $path ) {
				return self::delete_path( $root, $path );
			}
		);
	}

	/**
	 * A tree read back: its place where its manifest is the one put_tree()
	 * gave (what went in comes back byte for byte, Z7).
	 *
	 * With a deadline (R12 of Z8b branch 5; read_gate()) the way to its
	 * group, the sidecar of the group, the tree asked at its place and its
	 * reading (read_tree(): until the earlier of the deadline and
	 * TREE_BUDGET) each begin only while it is not over, and so does the
	 * answer; its stop is the answer, never a tree missing, changed or not
	 * read whole (the end of TREE_BUDGET stays tree_changed).
	 *
	 * @param string     $area     Area ('stage' or 'backups').
	 * @param string     $gid      Group.
	 * @param string     $name     Name of the tree (is_tree_name(): up to 255 bytes).
	 * @param string     $hash     The hash put_tree() gave.
	 * @param mixed|null $deadline Null, or a deadline of AB_MCP_Sync_Deadline::at().
	 * @return array{path:string,hash:string,form:string,files:int,bytes:int}|WP_Error
	 */
	public static function tree( $area, $gid, $name, $hash, $deadline = null ) {
		$bad = self::bad_tree_ref( $area, $gid, $name );
		if ( null !== $bad ) {
			return $bad;
		}
		$gate = self::read_gate( $deadline );
		if ( true !== $gate ) {
			return $gate;
		}
		$root = self::root();
		if ( is_wp_error( $root ) ) {
			return $root;
		}
		$admitted = self::admitted( $root );
		if ( true !== $admitted ) {
			return $admitted;
		}
		$found = self::group( $root, $area, self::group_name( $area, $gid, self::install_id() ), $gid, $deadline );
		if ( ! is_array( $found ) ) {
			return $found;
		}
		$place = $found[1] . '/' . $name;
		$gate  = AB_MCP_Sync_Deadline::left( $deadline );
		if ( true !== $gate ) {
			return $gate;
		}
		$stat = self::calls()->lstat( $place );
		if ( false === $stat ) {
			return new WP_Error( 'ab_mcp_store_tree_missing', __( 'The tree is not in its group of the protected store: it was never put there, or its group was removed after its time. Use put_tree() to put it there again.', 'alphabridge-mcp' ) );
		}
		if ( ! in_array( $stat['mode'] & 0170000, array( 0040000, 0100000 ), true ) ) {
			return self::unsafe();
		}
		$read = self::read_tree( $place, $deadline );
		$stop = AB_MCP_Sync_Deadline::stop( $deadline );
		if ( null !== $stop ) {
			return $stop;
		}
		if ( ! $read['complete'] || null === $read['hash'] || ! hash_equals( (string) $hash, (string) $read['hash'] ) ) {
			return new WP_Error( 'ab_mcp_store_tree_changed', __( 'The tree in the protected store could not be confirmed against the hash it was asked with: its manifest differs, or it could not be read whole (as when the time of the call runs out). So it is not given out. Try again. If it keeps failing, something else may be writing into the protected folder (ab-mcp-store), or its disk is slow; try again later.', 'alphabridge-mcp' ) );
		}
		$gate = AB_MCP_Sync_Deadline::left( $deadline );
		if ( true !== $gate ) {
			return $gate;
		}
		return array(
			'path'  => $place,
			'hash'  => (string) $read['hash'],
			'form'  => (string) $read['form'],
			'files' => (int) $read['files'],
			'bytes' => (int) $read['bytes'],
		);
	}

	/**
	 * Whether a name may name a tree in its group, the folder or file of a
	 * unit, under its own name (Behebung 1, B1): what WordPress itself takes
	 * as the name of a file (validate_file()), with only the dangerous left
	 * out: an empty name, a part of a path ("." and ".."), a slash or
	 * backslash, a control character or NUL, and more than the 255 bytes a
	 * file system gives a name. A unit keeps its name as the site has it
	 * (upper case, dots, "_", "-", blanks, umlauts in UTF-8; a language file,
	 * a plugin of one file); server_config() is a rule of its own. The names
	 * of the store's own files keep valid_name().
	 *
	 * @param mixed $name Name.
	 * @return bool
	 */
	private static function is_tree_name( $name ) {
		if ( ! is_string( $name ) || '' === $name || '.' === $name || '..' === $name || strlen( $name ) > 255 || preg_match( '#[/\\\\\x00-\x1F\x7F]#', $name ) ) {
			return false;
		}
		return function_exists( 'validate_file' ) && 0 === validate_file( $name );
	}

	/**
	 * The references of a tree, checked before anything: its area (stage or
	 * backups), its group and its name (is_tree_name()).
	 *
	 * @param mixed $area Area.
	 * @param mixed $gid  Group.
	 * @param mixed $name Name of the tree.
	 * @return WP_Error|null
	 */
	private static function bad_tree_ref( $area, $gid, $name ) {
		$bad = self::bad_ref( $area, $gid, 'x' );
		if ( null !== $bad ) {
			return $bad;
		}
		if ( ! in_array( $area, self::TREE_AREAS, true ) ) {
			return new WP_Error( 'ab_mcp_store_area', __( 'A tree lies in the area stage or backups of the protected store. Use one of them.', 'alphabridge-mcp' ) );
		}
		if ( ! self::is_tree_name( $name ) ) {
			return new WP_Error( 'ab_mcp_store_tree_bad_name', __( 'A tree is named as the folder or file of its unit in the site: not empty, not "." or "..", of 255 bytes at most, without a slash, a backslash or a control character. Pass the name the unit has in the site.', 'alphabridge-mcp' ) );
		}
		return null;
	}

	/**
	 * Copy a folder or file into the place of a tree: folders made with the
	 * mode 0700 while it is filled, each file through write_file() (a temp
	 * file of tmp/, renamed into place, never over another) with its mode,
	 * then the modes of the folders, the deepest first. Never through a
	 * link: the source was read whole by its manifest before, which locks a
	 * link.
	 *
	 * @param string $root   Folder of the store.
	 * @param string $source Folder or file.
	 * @param string $place  The place of the tree (free).
	 * @return true|WP_Error
	 */
	private static function copy_tree( $root, $source, $place ) {
		$calls = self::calls();
		$stat  = $calls->lstat( $source );
		if ( false === $stat ) {
			return new WP_Error( 'ab_mcp_store_tree_unread', __( 'The source of the tree is gone. Check that nothing removes it right now, then try again.', 'alphabridge-mcp' ) );
		}
		$type = $stat['mode'] & 0170000;
		if ( 0100000 === $type ) {
			return self::write_file(
				$root,
				$place,
				'',
				array(
					'from'      => $source,
					'size'      => (int) $stat['size'],
					'mode'      => $stat['mode'] & 0777,
					'exclusive' => true,
				)
			);
		}
		if ( 0040000 !== $type ) {
			return self::unsafe();
		}
		$dirs  = array( array( $place, $stat['mode'] & 0777 ) );
		$queue = array( array( $source, $place ) );
		if ( ! $calls->mkdir( $place, 0700 ) ) {
			return new WP_Error( 'ab_mcp_store_write', __( 'A folder of the tree could not be made in the protected store. What you can do: free some space, for example by deleting files you no longer need, or give the protected folder (ab-mcp-store) write permission. Then try again.', 'alphabridge-mcp' ) );
		}
		while ( array() !== $queue ) {
			list( $from, $to ) = array_shift( $queue );
			$names             = $calls->scandir( $from );
			if ( false === $names ) {
				return new WP_Error( 'ab_mcp_store_tree_unread', __( 'A folder of the source of the tree could not be read. Check its rights, then try again.', 'alphabridge-mcp' ) );
			}
			foreach ( $names as $entry ) {
				if ( '.' === $entry || '..' === $entry ) {
					continue;
				}
				$at = $calls->lstat( $from . '/' . $entry );
				if ( false === $at ) {
					return new WP_Error( 'ab_mcp_store_tree_unread', __( 'A file of the source of the tree could not be read. Check its rights, then try again.', 'alphabridge-mcp' ) );
				}
				$kind = $at['mode'] & 0170000;
				if ( 0040000 === $kind ) {
					if ( ! $calls->mkdir( $to . '/' . $entry, 0700 ) ) {
						return new WP_Error( 'ab_mcp_store_write', __( 'A folder of the tree could not be made in the protected store. What you can do: free some space, for example by deleting files you no longer need, or give the protected folder (ab-mcp-store) write permission. Then try again.', 'alphabridge-mcp' ) );
					}
					$dirs[]  = array( $to . '/' . $entry, $at['mode'] & 0777 );
					$queue[] = array( $from . '/' . $entry, $to . '/' . $entry );
				} elseif ( 0100000 === $kind ) {
					$written = self::write_file(
						$root,
						$to . '/' . $entry,
						'',
						array(
							'from'      => $from . '/' . $entry,
							'size'      => (int) $at['size'],
							'mode'      => $at['mode'] & 0777,
							'exclusive' => true,
						)
					);
					if ( true !== $written ) {
						return $written;
					}
				} else {
					return self::unsafe();
				}
			}
		}
		foreach ( array_reverse( $dirs ) as $dir ) {
			if ( ! $calls->chmod( $dir[0], $dir[1] ) ) {
				return new WP_Error( 'ab_mcp_store_write', __( 'The mode of a folder of the tree could not be set in the protected store. What you can do: in the file manager of your hosting, give the protected folder (ab-mcp-store) and everything in it read and write permission. Then try again.', 'alphabridge-mcp' ) );
			}
		}
		return true;
	}

	/**
	 * Read a tree whole, as a unit (AB_MCP_Sync_File_Manifest::unit(), Z1):
	 * its manifest, or why not. Within TREE_BUDGET from now and, with the
	 * deadline of a reading (R12 of Z8b branch 5), within it too: read
	 * until the earlier of the two, the deadline asked before each step
	 * (unit()); where it is over first, the reading is stopped and the
	 * caller passes its stop on (AB_MCP_Sync_Deadline::stop()), where
	 * TREE_BUDGET is, the tree is too large as without a deadline.
	 *
	 * @param string     $path     Folder or file.
	 * @param mixed|null $deadline Null, or a deadline of AB_MCP_Sync_Deadline::at().
	 * @return array As AB_MCP_Sync_File_Manifest::unit().
	 */
	private static function read_tree( $path, $deadline = null ) {
		$now = class_exists( 'AB_MCP_Sync_Env', false ) && null !== AB_MCP_Sync_Env::$clock ? (float) call_user_func( AB_MCP_Sync_Env::$clock ) : microtime( true );
		return AB_MCP_Sync_File_Manifest::unit( dirname( (string) $path ), basename( (string) $path ), 'live', $now + self::TREE_BUDGET, true, 'tree', $deadline );
	}

	/**
	 * The files of a manifest that configure the web server or PHP
	 * (SERVER_CONFIG), by their name in lower case, a dot or blank at its end
	 * left out (Windows ignores them).
	 *
	 * @param array[] $entries Entries of a manifest: [path, size, sha256, mtime].
	 * @return string[] Their paths, relative to the unit.
	 */
	private static function server_config( array $entries ) {
		$out = array();
		foreach ( $entries as $entry ) {
			$path = (string) $entry[0];
			if ( in_array( strtolower( rtrim( basename( str_replace( '\\', '/', $path ) ), ". \t" ) ), self::SERVER_CONFIG, true ) ) {
				$out[] = $path;
			}
		}
		return $out;
	}

	/**
	 * Whether the proof of the uploads, as the table holds it now, showed a
	 * PHP file below stage and below backups answered 403 or 404 without
	 * running it (E4). Asked under the lock of the store (put_tree()).
	 *
	 * @param string $id Id.
	 * @return bool
	 */
	private static function php_proved( $id ) {
		$state = self::state( self::stored()['rec'], $id );
		$ok    = $state['seen']['uploads']['ok'];
		return 'uploads' === $state['bound'] && self::valid( $state, time() ) && is_array( $ok ) && isset( $ok['detail']['php'] ) && true === $ok['detail']['php'];
	}

	/**
	 * A path as a message names it: relative to the folder of WordPress
	 * where it lies there, else its last two parts.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	private static function shown_path( $path ) {
		$base = untrailingslashit( ABSPATH );
		$path = (string) $path;
		if ( 0 === strpos( $path, $base . '/' ) ) {
			return substr( $path, strlen( $base ) + 1 );
		}
		return basename( dirname( $path ) ) . '/' . basename( $path );
	}

	/**
	 * Whether a path is absolute and plain: no ".", "..", empty part, NUL or
	 * line break.
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	private static function absolute( $path ) {
		$path = (string) $path;
		if ( '' === $path || '/' !== $path[0] || preg_match( '/[\x00\r\n]/', $path ) ) {
			return false;
		}
		$parts = explode( '/', substr( $path, 1 ) );
		return ! in_array( '', $parts, true ) && ! in_array( '.', $parts, true ) && ! in_array( '..', $parts, true );
	}

	/* --------------------------------------------------------------- marks */

	/**
	 * Write the mark of a swap and its instruction (plan E6, the part of
	 * branch 3), before the first rename of the swap (branch 5): the folder
	 * marks/<mid>/ with mark.json and WIEDERHERSTELLEN.txt, each through
	 * write_file() and read back. While the mark is open, delete_path() leaves
	 * the trees it names, every folder above them, the mark and the
	 * instruction (Z37), and uninstall() puts the original back only where
	 * its identity is proved (Z9).
	 *
	 * @param array $mark run_id, seq (int); op (a-z and "_"); unit
	 *                    {kind, ref: its name, up to AB_MCP_Sync_Pairs::MAX_REF
	 *                    (191) characters, as a pair holds it}; target
	 *                    (absolute path of the unit's folder or file); trees
	 *                    (one or two: {role: backup|stage, path (absolute, a
	 *                    tree of stage or backups of this store, named by
	 *                    is_tree_name(): up to 255 bytes), form: folder|file,
	 *                    dev, ino, hash (64 hex, or null)}); active (the main
	 *                    files of the unit active at the beginning, each up to
	 *                    MAX_REF characters); note (optional).
	 * @return array{mid:string,mark:string,guide:string}|WP_Error
	 */
	public static function put_mark( array $mark ) {
		$root = self::root();
		if ( is_wp_error( $root ) ) {
			return $root;
		}
		$fields = self::mark_fields( $mark, $root );
		if ( is_wp_error( $fields ) ) {
			return $fields;
		}
		$id = self::install_id();
		return self::writing(
			$root,
			static function () use ( $root, $id, $fields ) {
				$dir = self::way( $root, array( self::MARKS ) );
				if ( null === $dir ) {
					return self::unsafe();
				}
				$mid  = bin2hex( AB_MCP_Payload_File::random_bytes( 16 ) );
				$mark = array(
					'format' => self::MARK_FORMAT,
					'mid'    => $mid,
					'state'  => 'open',
					'begun'  => time(),
					'closed' => 0,
					'store'  => $root,
					'where'  => (string) array_search( $root, self::candidates( $id ), true ),
				) + $fields;
				if ( ! self::calls()->mkdir( $dir . '/' . $mid, 0700 ) ) {
					return new WP_Error( 'ab_mcp_store_write', __( 'The mark could not be written to the protected store. What you can do: free some space, for example by deleting files you no longer need, or give the protected folder (ab-mcp-store) write permission. Then try again.', 'alphabridge-mcp' ) );
				}
				$text  = (string) json_encode( $mark, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
				$guide = self::guide( $mark );
				foreach ( array( self::MARK_FILE => $text, self::GUIDE_FILE => $guide ) as $file => $bytes ) {
					$path    = $dir . '/' . $mid . '/' . $file;
					$written = self::write_file( $root, $path, $bytes );
					if ( true !== $written ) {
						return $written;
					}
					if ( self::calls()->read( $path, self::MARK_MAX ) !== $bytes ) {
						return new WP_Error( 'ab_mcp_store_mark_read', __( 'The mark or its instruction did not read back as written, so the swap must not begin. Something else may be writing into the protected folder (ab-mcp-store). Once that is over, try again.', 'alphabridge-mcp' ) );
					}
				}
				return array(
					'mid'   => $mid,
					'mark'  => $dir . '/' . $mid . '/' . self::MARK_FILE,
					'guide' => $dir . '/' . $mid . '/' . self::GUIDE_FILE,
				);
			}
		);
	}

	/**
	 * Close a mark: its swap ended (branch 5) or its original went back
	 * (uninstall()). The trees it named are then a matter of their group
	 * (kept()); the folder of the mark goes a day after (cleanup()).
	 *
	 * @param string $mid Mark (32 hex).
	 * @return true|WP_Error
	 */
	public static function close_mark( $mid ) {
		if ( ! is_string( $mid ) || ! preg_match( '/^[0-9a-f]{32}\z/', $mid ) ) {
			return new WP_Error( 'ab_mcp_store_no_mark', __( 'A mark of the protected store is named by the 32 hex characters put_mark() returned. Pass that id.', 'alphabridge-mcp' ) );
		}
		$root = self::root();
		if ( is_wp_error( $root ) ) {
			return $root;
		}
		return self::writing(
			$root,
			static function () use ( $root, $mid ) {
				$mark = self::read_mark( $root, $mid );
				if ( ! is_array( $mark ) ) {
					return null === $mark
						? new WP_Error( 'ab_mcp_store_no_mark', __( 'There is no such mark in the protected store. Pass the id put_mark() returned.', 'alphabridge-mcp' ) )
						: new WP_Error( 'ab_mcp_store_mark_read', __( 'The mark could not be read: its folder or its file cannot be read, or the file is not a mark of this id and form. Whether the mark is open or closed is not known, and it was not closed now. What you can do: in the file manager of your hosting, give the protected folder (ab-mcp-store) and everything in it read and write permission. Then try again. If everything there can be read and this message returns, the file mark.json is damaged: it holds no mark with the expected ID and format.', 'alphabridge-mcp' ) );
				}
				return self::close_mark_in( $root, $mid, $mark );
			}
		);
	}

	/**
	 * The marks of the store: each readable one, and the ids of those that
	 * cannot be read (while one cannot, nothing in stage, backups and marks
	 * is removed).
	 *
	 * @return array{marks:array[],unreadable:string[]}|WP_Error
	 */
	public static function marks() {
		$root = self::root();
		if ( is_wp_error( $root ) ) {
			return $root;
		}
		$admitted = self::admitted( $root );
		if ( true !== $admitted ) {
			return $admitted;
		}
		return self::marks_in( $root );
	}

	/**
	 * The marks of a folder of the store, read: the one reader of marks() and
	 * marks_recorded() (Z8b branch 10).
	 *
	 * @param string $root Folder of the store.
	 * @return array{marks:array[],unreadable:string[]}|WP_Error
	 */
	private static function marks_in( $root ) {
		$out   = array(
			'marks'      => array(),
			'unreadable' => array(),
		);
		$names = self::calls()->scandir( $root . '/' . self::MARKS );
		if ( false === $names ) {
			return new WP_Error( 'ab_mcp_store_mark_read', __( 'The marks of the protected store could not be read. What you can do: in the file manager of your hosting, give the protected folder (ab-mcp-store) and everything in it read and write permission. Then try again.', 'alphabridge-mcp' ) );
		}
		foreach ( $names as $mid ) {
			if ( ! preg_match( '/^[0-9a-f]{32}\z/', $mid ) ) {
				continue;
			}
			$mark = self::read_mark( $root, $mid );
			if ( is_array( $mark ) ) {
				$out['marks'][] = $mark;
			} elseif ( false === $mark ) {
				$out['unreadable'][] = $mid;
			}
		}
		return $out;
	}

	/**
	 * The store as the table records it (Z8b branch 10, P1): the proof the
	 * option holds for this installation, read and not checked anew. Reads
	 * only: no id is made, no folder made or asked over the web, no proof
	 * renewed (that stays with proof(), which the page «Staging» calls).
	 *
	 * @return array{recorded:bool,where:string|null,checked:int,proved:bool,code:bool}
	 *         recorded: a place is recorded for this installation; where:
	 *         outside or uploads; checked: when its last check ended (0 for
	 *         none); proved: whether that proof still holds (valid()); code:
	 *         whether plugins and themes go into the store there (beside
	 *         WordPress, or in the uploads with the PHP check passed).
	 */
	public static function recorded() {
		$root = self::recorded_root();
		if ( null === $root ) {
			return array(
				'recorded' => false,
				'where'    => null,
				'checked'  => 0,
				'proved'   => false,
				'code'     => false,
			);
		}
		$ok = $root['state']['seen'][ $root['where'] ]['ok'];
		return array(
			'recorded' => true,
			'where'    => $root['where'],
			'checked'  => null === $ok ? 0 : (int) $ok['end'],
			'proved'   => self::valid( $root['state'], time() ),
			'code'     => 'outside' === $root['where'] || true === self::php_of( $root['where'], $ok ),
		);
	}

	/**
	 * The open marks of the place the table records (Z8b branch 10, P1),
	 * where its folder is this installation's (owns()), also where the proof
	 * is older than a day, and of every other folder of this installation
	 * (own_folders()): where decide() bound another place, a mark left open
	 * in the one before is still named (the fix after the Codex round at the
	 * end of branch 10); each mark once, the place recorded first. Reads only
	 * (lstat, scandir, the files of the marks). Each open mark with its
	 * fields, the absolute places of the old version (old: the tree of the
	 * backup), of the new one (new: the tree of the stage) and of its
	 * instruction (guide, null where that file does not read), case: the
	 * section of the instruction that the state on the disk is surely the one
	 * of (mark_case()), or null, and says: the case of the head of the
	 * instruction that names it (head_cases()), or null.
	 *
	 * @return array{recorded:bool,open:array[],unreadable:string[]}|WP_Error
	 *         recorded false, nothing open, where no place is recorded; a
	 *         store of before the marks (no folder marks) has none open. The
	 *         refusal where the folder is not this installation's or the
	 *         marks cannot be read.
	 */
	public static function marks_recorded() {
		$out  = array(
			'recorded'   => false,
			'open'       => array(),
			'unreadable' => array(),
		);
		$root = self::recorded_root();
		if ( null === $root ) {
			return $out;
		}
		if ( ! self::owns( $root['dir'], $root['id'] ) ) {
			return new WP_Error( 'ab_mcp_store_mark_read', __( 'The folder of the protected store recorded for this site is not there, cannot be read, or is not this installation\'s, so its marks were not read. What you can do: in the file manager of your hosting, check that the protected folder (ab-mcp-store) is there and that its file owner.json can be read; the page AlphaBridge → Staging checks the store anew.', 'alphabridge-mcp' ) );
		}
		$out['recorded'] = true;
		$seen            = array();
		foreach ( array_unique( array_merge( array( $root['dir'] ), self::own_folders( $root['id'] ) ) ) as $dir ) {
			$read = self::open_in( $dir );
			if ( is_wp_error( $read ) ) {
				return $read;
			}
			foreach ( $read['open'] as $mark ) {
				if ( ! isset( $seen[ $mark['mid'] ] ) ) {
					$seen[ $mark['mid'] ] = true;
					$out['open'][]        = $mark;
				}
			}
			foreach ( $read['unreadable'] as $mid ) {
				if ( ! isset( $seen[ $mid ] ) ) {
					$seen[ $mid ]        = true;
					$out['unreadable'][] = $mid;
				}
			}
		}
		return $out;
	}

	/**
	 * The open marks of one folder of the store, with their places
	 * (mark_places()), and the ids of its marks that do not read: none where
	 * its folder marks is surely not there (a store of before the marks,
	 * absent()); the refusal of marks_in() where it does not read.
	 *
	 * @param string $dir Folder of the store.
	 * @return array{open:array[],unreadable:string[]}|WP_Error
	 */
	private static function open_in( $dir ) {
		$out = array(
			'open'       => array(),
			'unreadable' => array(),
		);
		if ( false === self::calls()->lstat( $dir . '/' . self::MARKS ) && self::absent( $dir . '/' . self::MARKS ) ) {
			return $out;
		}
		$read = self::marks_in( $dir );
		if ( is_wp_error( $read ) ) {
			return $read;
		}
		$out['unreadable'] = $read['unreadable'];
		foreach ( $read['marks'] as $mark ) {
			if ( 'open' === $mark['state'] ) {
				$out['open'][] = self::mark_places( $dir, $mark );
			}
		}
		return $out;
	}

	/**
	 * Whether a path lstat() found nothing at is surely absent: the folder
	 * above it lists, without its name. lstat() says false as well where a
	 * folder on the way cannot be read; that is never an absence (the fix
	 * after the Codex round at the end of branch 10).
	 *
	 * @param string $path Path, absolute.
	 * @return bool
	 */
	private static function absent( $path ) {
		$cut   = strrpos( (string) $path, '/' );
		$names = false === $cut ? false : self::calls()->scandir( substr( $path, 0, $cut ) );
		return false !== $names && ! in_array( substr( $path, $cut + 1 ), $names, true );
	}

	/**
	 * The place the table records for this installation, read only
	 * (install_id( false ), stored(), state()); null where none is.
	 *
	 * @return array{id:string,where:string,dir:string,state:array}|null
	 */
	private static function recorded_root() {
		$id    = self::install_id( false );
		$state = self::state( self::stored()['rec'], $id );
		$paths = '' === $id ? array() : self::candidates( $id );
		if ( null === $state['bound'] || ! isset( $paths[ $state['bound'] ] ) ) {
			return null;
		}
		return array(
			'id'    => $id,
			'where' => $state['bound'],
			'dir'   => $paths[ $state['bound'] ],
			'state' => $state,
		);
	}

	/**
	 * An open mark with its places: old, new and guide absolute, case, and
	 * says: the case of the head of its instruction that names that section,
	 * in the language of the site now (head_cases()), null where case is null.
	 *
	 * @param string $root Folder of the store.
	 * @param array  $mark The mark as read_mark() reads it.
	 * @return array
	 */
	private static function mark_places( $root, array $mark ) {
		$trees = array(
			'backup' => null,
			'stage'  => null,
		);
		foreach ( $mark['trees'] as $tree ) {
			$trees[ $tree['role'] ] = $tree;
		}
		$mark['old']   = null === $trees['backup'] ? null : $root . '/' . $trees['backup']['path'];
		$mark['new']   = null === $trees['stage'] ? null : $root . '/' . $trees['stage']['path'];
		$mark['guide'] = $root . '/' . self::MARKS . '/' . $mark['mid'] . '/' . self::GUIDE_FILE;
		$mark['guide'] = is_readable( $mark['guide'] ) ? $mark['guide'] : null;
		$mark['case']  = self::mark_case( (string) $mark['target'], $root, $trees['backup'], $trees['stage'] );
		$mark['says']  = null === $mark['case'] ? null : self::head_cases( $trees['backup'], $trees['stage'] )[ $mark['case'] ];
		return $mark;
	}

	/**
	 * The section of the instruction of a mark that the state on the disk is
	 * surely the one of, by the cases guide_head() names (each entry read
	 * with lstat(): its form, device and inode against the trees of the
	 * mark; nothing there only where the folder above it lists without it,
	 * absent()); null where none of them is true.
	 *
	 * @param string     $target The target (absolute path).
	 * @param string     $root   Folder of the store.
	 * @param array|null $old    The tree of the backup, null where none.
	 * @param array|null $new    The tree of the stage, null where none.
	 * @return string|null
	 */
	private static function mark_case( $target, $root, $old, $new ) {
		$calls = self::calls();
		// What is at a path: 'none', the tree it is ('old', 'new'), 'other',
		// or 'unknown' where lstat() says nothing and no absence is proved.
		$what   = static function ( $path ) use ( $calls, $old, $new ) {
			$stat = $calls->lstat( $path );
			if ( ! is_array( $stat ) ) {
				return self::absent( $path ) ? 'none' : 'unknown';
			}
			$type = (int) $stat['mode'] & 0170000;
			$form = 0040000 === $type ? 'folder' : ( 0100000 === $type ? 'file' : '' );
			foreach ( array(
				'old' => $old,
				'new' => $new,
			) as $name => $tree ) {
				if ( null !== $tree && $form === $tree['form'] && (int) $stat['dev'] === $tree['dev'] && (int) $stat['ino'] === $tree['ino'] ) {
					return $name;
				}
			}
			return 'other';
		};
		$at     = $what( $target );
		$backup = null === $old ? null : $what( $root . '/' . $old['path'] );
		$stage  = null === $new ? null : $what( $root . '/' . $new['path'] );
		if ( null !== $old ) {
			if ( 'old' === $at ) {
				return 'vor-den-umbenennungen';
			}
			if ( 'old' === $backup && in_array( $at, array( 'none', 'other' ), true ) ) {
				return 'none' === $at ? 'zwischen-den-umbenennungen' : 'zwischen-den-umbenennungen-ziel-belegt';
			}
			return null !== $new && 'old' === $backup && 'new' === $at && 'none' === $stage ? 'nach-den-umbenennungen' : null;
		}
		if ( null === $new ) {
			return null;
		}
		if ( 'none' === $at && 'new' === $stage ) {
			return 'vor-den-umbenennungen';
		}
		return 'new' === $at && 'none' === $stage ? 'nach-den-umbenennungen' : null;
	}

	/**
	 * The instruction of a mark (WIEDERHERSTELLEN.txt; plan E6, and the rule
	 * of the shell run of a way back by hand that branch 1 laid down): what
	 * the swap moved, with
	 * device, inode and hash of each tree; at its beginning a command that
	 * only reads (ls -di of the target and of each tree named) and, after
	 * it, the cases of what it can show that are surely the state of one
	 * section, each with that section, so that a reader need not know where
	 * the swap stopped (option B, Thomas 16.11.2026: the answer of an
	 * unclear swap names this file, not its commands); where no case is
	 * true (another inode or none where one is named), the lines say to run
	 * nothing, to stop and to take the way back of the run (guide_head());
	 * and for
	 * each point of an abort a
	 * section [point] whose one line "$ …" is the command, in a shell, that
	 * puts the old state back by hand and checks that it is the right folder
	 * (its inode, ls -di): its parts in one line joined with &&, beginning
	 * with a check, so that a part runs only where the ones before it held,
	 * also where a person would type the lines one by one (Codex D1,
	 * finding 6), and OK at its end only where all of it held; a check
	 * after a move can fail after the move, so the file says of a command
	 * only that it contains checks and to stop where it prints no OK
	 * (Codex on 5199de3, finding 1), and to run only the command of the
	 * section the head names (finding 2);
	 * after each command that moves something, the line to clear OPcache or
	 * restart PHP (finding 7). For a plugin active at the beginning: what to
	 * do where it is inactive afterwards, and the sentence of the race (limit
	 * A5).
	 *
	 * @param array $mark A mark as put_mark() stores it.
	 * @return string
	 */
	public static function guide( array $mark ) {
		$root   = rtrim( (string) $mark['store'], '/' );
		$target = (string) $mark['target'];
		$old    = null;
		$new    = null;
		foreach ( $mark['trees'] as $tree ) {
			if ( 'backup' === $tree['role'] ) {
				$old = $tree;
			} elseif ( 'stage' === $tree['role'] ) {
				$new = $tree;
			}
		}
		$q     = static function ( $path ) {
			return "'" . str_replace( "'", "'\\''", (string) $path ) . "'";
		};
		$inode = static function ( $path, $tree ) use ( $q ) {
			return '$ test "$(ls -di ' . $q( $path ) . ' | awk \'{print $1}\')" = "' . (int) $tree['ino'] . '"';
		};
		// The one command line of a section: its parts joined with &&, then OK.
		$chain   = static function ( array $parts ) {
			$out = array();
			foreach ( $parts as $part ) {
				$out[] = substr( $part, 2 );
			}
			$out[] = 'echo OK';
			return '$ ' . implode( ' && ', $out );
		};
		$opcache = __( 'Then clear OPcache of this site, or restart PHP (PHP-FPM or the web server): where PHP does not check its files for changes (opcache.validate_timestamps=0), it can still run the code it read before.', 'alphabridge-mcp' );
		$lines   = array();
		$lines[] = __( 'AlphaBridge MCP: how to put the old state back by hand, without WordPress', 'alphabridge-mcp' );
		$lines[] = '';
		$lines   = array_merge( $lines, self::guide_head( $target, $root, $old, $new, (int) $mark['run_id'], $q ) );
		$lines[] = '';
		/* translators: 1: kind of the unit (plugin, theme …), 2: its name. */
		$lines[] = sprintf( __( 'Unit: %1$s %2$s', 'alphabridge-mcp' ), (string) $mark['unit']['kind'], (string) $mark['unit']['ref'] );
		/* translators: %s: absolute path. */
		$lines[] = sprintf( __( 'Target (the folder of the unit in the site): %s', 'alphabridge-mcp' ), $target );
		foreach ( array( $old, $new ) as $tree ) {
			if ( null === $tree ) {
				continue;
			}
			$lines[] = sprintf(
				'backup' === $tree['role']
					/* translators: 1: absolute path, 2: device, 3: inode, 4: hash of the manifest or "-". */
					? __( 'Backup (the old version): %1$s (device %2$d, inode %3$d, hash %4$s)', 'alphabridge-mcp' )
					/* translators: 1: absolute path, 2: device, 3: inode, 4: hash of the manifest or "-". */
					: __( 'Stage (the new version): %1$s (device %2$d, inode %3$d, hash %4$s)', 'alphabridge-mcp' ),
				$root . '/' . $tree['path'],
				(int) $tree['dev'],
				(int) $tree['ino'],
				null === $tree['hash'] ? '-' : (string) $tree['hash']
			);
		}
		/* translators: 1: run, 2: step, 3: the time it began (UTC). */
		$lines[] = sprintf( __( 'Run %1$d, step %2$d, begun %3$s UTC.', 'alphabridge-mcp' ), (int) $mark['run_id'], (int) $mark['seq'], gmdate( 'Y-m-d H:i:s', (int) $mark['begun'] ) );
		$lines[] = __( 'The hash is the one of the manifest of the unit as AlphaBridge reads it; in a shell the inode tells the right folder from another of the same name (ls -di shows it).', 'alphabridge-mcp' );
		// Only the section the head names (Codex on 5199de3, finding 2), and
		// of its command only what holds for each: a check after a move can
		// fail after the move (finding 1).
		$lines[] = __( 'In a shell, run only the command of the section that the true case above names. The command contains checks; where it does not print OK, stop and ask before anything else is moved.', 'alphabridge-mcp' );
		$lines[] = '';

		$lines[] = '[vor-den-umbenennungen]';
		if ( null === $old && null !== $new ) {
			// A unit the site did not have (Behebung 1, A3): the old state is
			// «the target is missing».
			$lines[] = __( 'The unit was not in the site before; nothing was moved yet. Check that the target is missing and the new version lies in the store:', 'alphabridge-mcp' );
			$lines[] = $chain( array( '$ test ! -e ' . $q( $target ), $inode( $root . '/' . $new['path'], $new ) ) );
		} else {
			$lines[] = __( 'Before the first rename nothing was moved. Check that the target is the old version:', 'alphabridge-mcp' );
			$lines[] = $chain( array( null === $old ? '$ test -e ' . $q( $target ) : $inode( $target, $old ) ) );
		}
		$lines[] = '';

		if ( null !== $old ) {
			$back    = $root . '/' . $old['path'];
			$put     = array( '$ test ! -e ' . $q( $target ), $inode( $back, $old ), '$ mv ' . $q( $back ) . ' ' . $q( $target ), $inode( $target, $old ) );
			$lines[] = '[zwischen-den-umbenennungen]';
			$lines[] = __( 'The target is missing; the old version lies whole in the backup. Put it back and check it:', 'alphabridge-mcp' );
			$lines[] = $chain( $put );
			$lines[] = $opcache;
			$lines[] = '';
			// The same point with another entry at the target (Codex D3,
			// finding 1): the command only for after it is moved away, its
			// check test ! -e first as above.
			$lines[] = '[zwischen-den-umbenennungen-ziel-belegt]';
			$lines[] = __( 'The target is taken by another entry; the old version lies whole in the backup. Only after that entry is moved away, put the old version back and check it:', 'alphabridge-mcp' );
			$lines[] = $chain( $put );
			$lines[] = $opcache;
			$lines[] = '';
			$swap    = $put;
			if ( null !== $new ) {
				$stage = $root . '/' . $new['path'];
				$swap  = array( $inode( $target, $new ), '$ test ! -e ' . $q( $stage ), $inode( $back, $old ), '$ mv ' . $q( $target ) . ' ' . $q( $stage ), '$ mv ' . $q( $back ) . ' ' . $q( $target ), $inode( $target, $old ) );
			}
			$lines[] = '[nach-den-umbenennungen]';
			$lines[] = null !== $new
				? __( 'The new version is at the target, the old one in the backup. Swap back and check it:', 'alphabridge-mcp' )
				: __( 'The target is missing; the old version lies whole in the backup. Put it back and check it:', 'alphabridge-mcp' );
			$lines[] = $chain( $swap );
			$lines[] = $opcache;
			$lines[] = '';
			$lines[] = '[waehrend-des-ruecktauschs]';
			$lines[] = __( 'The swap back stopped: the target holds the new version or is missing. Finish it and check it:', 'alphabridge-mcp' );
			// The backup first, before anything moves (Codex on 3014d8b,
			// finding 2): with another entry at its place this command moved
			// that entry to the target and checked it only then.
			$finish = array( $inode( $back, $old ) );
			if ( null !== $new ) {
				$finish[] = '$ if [ -e ' . $q( $target ) . ' ] && [ "$(ls -di ' . $q( $target ) . ' | awk \'{print $1}\')" = "' . (int) $new['ino'] . '" ]; then test ! -e ' . $q( $root . '/' . $new['path'] ) . ' && mv ' . $q( $target ) . ' ' . $q( $root . '/' . $new['path'] ) . '; fi';
			}
			$finish[] = '$ if [ ! -e ' . $q( $target ) . ' ]; then mv ' . $q( $back ) . ' ' . $q( $target ) . '; fi';
			$finish[] = $inode( $target, $old );
			$lines[]  = $chain( $finish );
			$lines[]  = $opcache;
			$lines[]  = '';
			$lines[]  = '[nach-der-aktivierung]';
			$lines[]  = __( 'After the activation: as after the renames. Swap back and check it:', 'alphabridge-mcp' );
			$lines[]  = $chain( $swap );
			$lines[]  = $opcache;
			$lines[]  = '';
		} elseif ( null !== $new ) {
			// The new unit goes back into its place in the store: the site is
			// then as before, without the unit.
			$stage   = $root . '/' . $new['path'];
			$back    = array( '$ if [ -e ' . $q( $target ) . ' ] && [ "$(ls -di ' . $q( $target ) . ' | awk \'{print $1}\')" = "' . (int) $new['ino'] . '" ]; then test ! -e ' . $q( $stage ) . ' && mv ' . $q( $target ) . ' ' . $q( $stage ) . '; fi', '$ test ! -e ' . $q( $target ), $inode( $stage, $new ) );
			$out     = array( $inode( $target, $new ), '$ test ! -e ' . $q( $stage ), '$ mv ' . $q( $target ) . ' ' . $q( $stage ), '$ test ! -e ' . $q( $target ), $inode( $stage, $new ) );
			$lines[] = '[zwischen-den-umbenennungen]';
			$lines[] = __( 'The unit was not in the site before. Where the new version is at the target, it goes back into the store; check that the target is missing then:', 'alphabridge-mcp' );
			$lines[] = $chain( $back );
			$lines[] = $opcache;
			$lines[] = '';
			$lines[] = '[nach-den-umbenennungen]';
			$lines[] = __( 'The new unit is in the site. Take it out again into its place in the store and check that the target is missing:', 'alphabridge-mcp' );
			$lines[] = $chain( $out );
			$lines[] = $opcache;
			$lines[] = '';
			$lines[] = '[waehrend-des-ruecktauschs]';
			$lines[] = __( 'The way back stopped. Where the new version is still at the target, it goes back into the store; check that the target is missing then:', 'alphabridge-mcp' );
			$lines[] = $chain( $back );
			$lines[] = $opcache;
			$lines[] = '';
			$lines[] = '[nach-der-aktivierung]';
			$lines[] = __( 'After the activation: as after the renames. What the activation routine wrote stays; moving the files back does not take it back.', 'alphabridge-mcp' );
			$lines[] = $chain( $out );
			$lines[] = $opcache;
			$lines[] = '';
		}
		foreach ( (array) $mark['active'] as $file ) {
			/* translators: %s: the main file of a plugin (folder/file.php). */
			$lines[] = sprintf( __( 'The plugin %s was active when the swap began. Where it is inactive afterwards: Plugins → Activate in wp-admin by hand.', 'alphabridge-mcp' ), (string) $file );
			$lines[] = __( 'A request to the page Plugins at the same time can still deactivate the plugin after the swap; the next report shows it then.', 'alphabridge-mcp' );
		}
		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * What the answer of a swap names of the store, given at this one place
	 * (Teil D3b-1, point 4): the folder of the marks, and with the trees of
	 * a mark as put_mark() takes it (absolute paths in the store) its
	 * instruction as guide() writes it. The swap gets no folder of the
	 * store itself (root()): only the budget and the measurement do, each
	 * removing through delete_path() (Z37, StoreRemoverGuardTest).
	 *
	 * @param array $mark A mark as put_mark() takes it, with begun and
	 *                    active as the instruction is to say them; or none.
	 * @return array{marks:string,guide?:string}|WP_Error The folder of the
	 *         marks (absolute) and, for a mark with trees, its instruction;
	 *         the refusal of root() where the store is not decided.
	 */
	public static function named_by_swap( array $mark = array() ) {
		$root = self::root();
		if ( is_wp_error( $root ) ) {
			return $root;
		}
		$named = array( 'marks' => $root . '/' . self::MARKS );
		if ( isset( $mark['trees'] ) ) {
			$trees = array();
			foreach ( $mark['trees'] as $tree ) {
				$tree['path'] = 0 === strpos( $tree['path'], $root . '/' ) ? substr( $tree['path'], strlen( $root ) + 1 ) : $tree['path'];
				$trees[]      = $tree;
			}
			$named['guide'] = self::guide(
				array(
					'store' => $root,
					'trees' => $trees,
				) + $mark
			);
		}
		return $named;
	}

	/**
	 * The head of the instruction of a mark (option B, Thomas 16.11.2026;
	 * Codex on 3014d8b, finding 2), as guide() puts it after the title: a
	 * command that only reads (ls -di of the target and of each tree the
	 * mark names), then the cases of what it can show that are surely the
	 * state of one section, each with that section, as the checks of that
	 * command ask it (with a backup: the old version at the target, nothing
	 * or another entry at the target with the old version in the backup,
	 * and with a stage as well the new version at the target; a new unit:
	 * nothing at the target with the new version in the stage, the new
	 * version at the target), and for every other state the line to run no
	 * command, to stop and to take the way back of the run.
	 *
	 * @param string     $target The target (absolute path).
	 * @param string     $root   Folder of the store, without a slash at its end.
	 * @param array|null $old    The tree of the backup in the mark, null where it has none.
	 * @param array|null $new    The tree of the stage in the mark, null where it has none.
	 * @param int        $run    The run of the mark.
	 * @param callable   $q      Quotes a path for the shell, as guide() does it.
	 * @return string[] Its lines, without line ends.
	 */
	private static function guide_head( $target, $root, $old, $new, $run, callable $q ) {
		$lines = array();
		// First what is there, only reading (option B, Thomas 16.11.2026): a
		// reader need not know where the swap stopped, as after a hard abort;
		// the inodes tell which section fits.
		$places = array( $q( $target ) );
		foreach ( array( $old, $new ) as $tree ) {
			if ( null !== $tree ) {
				$places[] = $q( $root . '/' . $tree['path'] );
			}
		}
		$lines[] = __( 'First see which command fits. The next line only reads: for the target and for each place of the store named below it shows the inode of what is there (the first number of its line), or says that nothing is there:', 'alphabridge-mcp' );
		$lines[] = '$ ls -di ' . implode( ' ', $places );
		// Only a state that is surely the one of a section is sent to it, each
		// case as the checks of that command ask it; anything else is told to
		// run nothing and to take the way back of the run (Codex on 3014d8b,
		// finding 2: «the first section that fits» led a reader with another
		// entry at the place of the backup to a command that moved it).
		$lines[] = __( 'Then take the case below that is true of what it showed, and run the command of the section it names. An entry is the old version where it has the inode named below for the backup, the new version where it has the inode named below for the stage, and another entry where it has neither.', 'alphabridge-mcp' );
		foreach ( self::head_cases( $old, $new ) as $case ) {
			$lines[] = '- ' . $case;
		}
		/* translators: %d: run number. */
		$lines[] = sprintf( __( 'Where none of them is true (another inode, or none, where a case names a version; or an entry where a case says that nothing is there), run no command of this file. Stop, and take the way back of the run as soon as the site answers again: wp_site_revert action=plan with run_id %d; where it refuses it (it says why), put the version of before back in wp-admin by hand.', 'alphabridge-mcp' ), (int) $run );
		return $lines;
	}

	/**
	 * The cases of the head of the instruction of a mark (guide_head()), each
	 * by the section it names: the one wording of where the versions of a
	 * swap are, which the instruction and the open marks as read
	 * (mark_places(), says) both take (Z8b branch 10, P4).
	 *
	 * @param array|null $old The tree of the backup, null where none.
	 * @param array|null $new The tree of the stage, null where none.
	 * @return array<string,string> Section => its case, in the order of the instruction.
	 */
	private static function head_cases( $old, $new ) {
		$cases = array();
		if ( null !== $old ) {
			$cases = array(
				/* translators: %s: the name of a section of this file (not translated). */
				'vor-den-umbenennungen'                  => __( 'The old version is at the target: section [%s]. Its command only checks.', 'alphabridge-mcp' ),
				/* translators: %s: the name of a section of this file (not translated). */
				'zwischen-den-umbenennungen'             => __( 'Nothing is at the target, and the old version is at the place of the backup: section [%s].', 'alphabridge-mcp' ),
				/* translators: %s: the name of a section of this file (not translated). */
				'zwischen-den-umbenennungen-ziel-belegt' => __( 'Another entry is at the target, and the old version is at the place of the backup: section [%s].', 'alphabridge-mcp' ),
			);
			if ( null !== $new ) {
				/* translators: %s: the name of a section of this file (not translated). */
				$cases['nach-den-umbenennungen'] = __( 'The new version is at the target, the old version is at the place of the backup, and nothing is at the place of the stage: section [%s].', 'alphabridge-mcp' );
			}
		} elseif ( null !== $new ) {
			$cases = array(
				/* translators: %s: the name of a section of this file (not translated). */
				'vor-den-umbenennungen'  => __( 'Nothing is at the target, and the new version is at the place of the stage: section [%s]. Its command only checks.', 'alphabridge-mcp' ),
				/* translators: %s: the name of a section of this file (not translated). */
				'nach-den-umbenennungen' => __( 'The new version is at the target, and nothing is at the place of the stage: section [%s].', 'alphabridge-mcp' ),
			);
		}
		foreach ( $cases as $section => $case ) {
			$cases[ $section ] = sprintf( $case, $section );
		}
		return $cases;
	}

	/**
	 * The fields of a mark, checked: every path one of this store or the
	 * site's absolute, each tree a tree of stage or backups, stored relative
	 * to the store. The name of the unit and each main file of active hold
	 * at most the characters (not bytes) a pair holds of a name
	 * (AB_MCP_Sync_Pairs::MAX_REF, the column varchar(191) of utf8mb4;
	 * Behebung 2, B1): a unit of a longer name gets no pair, so no swap and
	 * no mark (AB_MCP_Sync_Pairs::set_unit_base() refuses it with its way).
	 *
	 * @param array  $mark See put_mark().
	 * @param string $root Folder of the store.
	 * @return array|WP_Error
	 */
	private static function mark_fields( array $mark, $root ) {
		$refuse = static function ( $what ) {
			/* translators: %s: what a field of the mark must be, as "op is a word of a-z and _". */
			return new WP_Error( 'ab_mcp_store_mark', sprintf( __( 'The mark is not written: %s. Pass the fields as put_mark() names them.', 'alphabridge-mcp' ), $what ) );
		};
		foreach ( array( 'run_id', 'seq' ) as $key ) {
			if ( ! isset( $mark[ $key ] ) || ! is_int( $mark[ $key ] ) || $mark[ $key ] < 0 ) {
				return $refuse( __( 'run_id and seq are whole numbers of 0 or more', 'alphabridge-mcp' ) );
			}
		}
		if ( ! isset( $mark['op'] ) || ! is_string( $mark['op'] ) || ! preg_match( '/^[a-z_]{1,32}\z/', $mark['op'] ) ) {
			return $refuse( __( 'op is a word of a-z and "_"', 'alphabridge-mcp' ) );
		}
		if ( ! isset( $mark['unit']['kind'], $mark['unit']['ref'] ) || ! is_string( $mark['unit']['kind'] ) || ! preg_match( '/^[a-z_]{1,32}\z/', $mark['unit']['kind'] ) || ! is_string( $mark['unit']['ref'] ) || '' === $mark['unit']['ref'] || mb_strlen( $mark['unit']['ref'], 'UTF-8' ) > AB_MCP_Sync_Pairs::MAX_REF || preg_match( '/[\x00-\x1f]/', $mark['unit']['ref'] ) ) {
			return $refuse( __( 'unit names its kind and its name', 'alphabridge-mcp' ) );
		}
		if ( ! isset( $mark['target'] ) || ! self::absolute( (string) $mark['target'] ) ) {
			return $refuse( __( 'target is the absolute path of the unit', 'alphabridge-mcp' ) );
		}
		if ( ! isset( $mark['trees'] ) || ! is_array( $mark['trees'] ) || array() === $mark['trees'] || count( $mark['trees'] ) > count( self::MARK_ROLES ) ) {
			return $refuse( __( 'trees names one or two trees', 'alphabridge-mcp' ) );
		}
		$trees = array();
		$roles = array();
		foreach ( array_values( $mark['trees'] ) as $tree ) {
			$path = is_array( $tree ) && isset( $tree['path'] ) && is_string( $tree['path'] ) ? $tree['path'] : '';
			$rel  = 0 === strpos( $path, $root . '/' ) ? substr( $path, strlen( $root ) + 1 ) : '';
			if ( ! is_array( $tree ) || ! isset( $tree['role'], $tree['form'], $tree['dev'], $tree['ino'] ) || ! in_array( $tree['role'], self::MARK_ROLES, true ) || isset( $roles[ $tree['role'] ] ) || ! in_array( $tree['form'], array( 'folder', 'file' ), true ) || ! is_int( $tree['dev'] ) || ! is_int( $tree['ino'] ) || null === self::tree_rel( $rel ) || ( isset( $tree['hash'] ) && ! ( is_string( $tree['hash'] ) && preg_match( '/^[0-9a-f]{64}\z/', $tree['hash'] ) ) ) ) {
				return $refuse( __( 'each tree names its role (backup or stage, once each), its form, device and inode, a hash or none, and its place in stage or backups of the store', 'alphabridge-mcp' ) );
			}
			$roles[ $tree['role'] ] = true;
			$trees[]                = array(
				'role' => $tree['role'],
				'path' => $rel,
				'form' => $tree['form'],
				'dev'  => $tree['dev'],
				'ino'  => $tree['ino'],
				'hash' => isset( $tree['hash'] ) ? $tree['hash'] : null,
			);
		}
		$active = isset( $mark['active'] ) ? $mark['active'] : array();
		if ( ! is_array( $active ) ) {
			return $refuse( __( 'active is a list of main files', 'alphabridge-mcp' ) );
		}
		foreach ( $active as $file ) {
			if ( ! is_string( $file ) || '' === $file || mb_strlen( $file, 'UTF-8' ) > AB_MCP_Sync_Pairs::MAX_REF || preg_match( '/[\x00-\x1f]/', $file ) ) {
				return $refuse( __( 'active is a list of main files', 'alphabridge-mcp' ) );
			}
		}
		$note = isset( $mark['note'] ) ? $mark['note'] : '';
		if ( ! is_string( $note ) || strlen( $note ) > 1000 ) {
			return $refuse( __( 'note is a text of 1000 bytes at most', 'alphabridge-mcp' ) );
		}
		return array(
			'run_id' => $mark['run_id'],
			'seq'    => $mark['seq'],
			'op'     => $mark['op'],
			'unit'   => array(
				'kind' => $mark['unit']['kind'],
				'ref'  => $mark['unit']['ref'],
			),
			'target' => (string) $mark['target'],
			'trees'  => $trees,
			'active' => array_values( $active ),
			'note'   => $note,
		);
	}

	/**
	 * The path of a tree relative to the store, checked: stage or backups, a
	 * group of 40 hex, a name of a tree.
	 *
	 * @param string $rel Path relative to the store.
	 * @return string|null
	 */
	private static function tree_rel( $rel ) {
		$parts = explode( '/', (string) $rel );
		if ( 3 !== count( $parts ) || ! in_array( $parts[0], self::TREE_AREAS, true ) || ! preg_match( '/^[0-9a-f]{40}\z/', $parts[1] ) || ! self::is_tree_name( $parts[2] ) ) {
			return null;
		}
		return (string) $rel;
	}

	/**
	 * A mark of a folder of the store, read: the mark (fields checked), null
	 * where its folder holds none (none written yet), false where it cannot
	 * be read or is not a mark of this format (fail closed).
	 *
	 * @param string $root Folder of the store.
	 * @param string $mid  Mark.
	 * @return array|null|false
	 */
	private static function read_mark( $root, $mid ) {
		$calls = self::calls();
		$dir   = $root . '/' . self::MARKS . '/' . $mid;
		$names = $calls->scandir( $dir );
		if ( false === $names ) {
			// No such mark where the folder of the marks lists none of its
			// name; else it cannot be read (fail closed).
			$all = $calls->scandir( $root . '/' . self::MARKS );
			return ( false !== $all && ! in_array( (string) $mid, $all, true ) ) ? null : false;
		}
		if ( ! in_array( self::MARK_FILE, $names, true ) ) {
			return null;
		}
		// The mark in the form of its row of AB_MCP_Store_Inputs::TABLE, as
		// put_mark() writes it (Behebung 4), of this folder, each tree in
		// stage or backups of the store.
		$mark = AB_MCP_Store_Inputs::read( 'mark.json', $calls->read( $dir . '/' . self::MARK_FILE, self::MARK_MAX ) );
		if ( null === $mark || $mid !== $mark['mid'] ) {
			return false;
		}
		foreach ( $mark['trees'] as $tree ) {
			if ( null === self::tree_rel( $tree['path'] ) ) {
				return false;
			}
		}
		return $mark;
	}

	/**
	 * Close a mark that was read (close_mark(), put_back()): its state closed,
	 * the time, written through write_file() and read back; written but not
	 * read back as written, ab_mcp_store_mark_unconfirmed.
	 *
	 * @param string $root Folder of the store.
	 * @param string $mid  Mark.
	 * @param array  $mark The mark as read.
	 * @return true|WP_Error
	 */
	private static function close_mark_in( $root, $mid, array $mark ) {
		if ( 'closed' === $mark['state'] ) {
			return true;
		}
		// The time it closed by the one checked clock (Behebung 5b), the
		// age after which the clean-up removes the mark; where the clock
		// gives no time, 0: the mark is closed and never old (sweep() takes
		// only a time above 0), as keep_until 0 keeps a run's backups.
		require_once __DIR__ . '/sync/class-sync-run.php';
		$now            = AB_MCP_Sync_Run::now();
		$mark['state']  = 'closed';
		$mark['closed'] = null === $now ? 0 : $now;
		$path           = $root . '/' . self::MARKS . '/' . $mid . '/' . self::MARK_FILE;
		$text           = (string) json_encode( $mark, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		$written        = self::write_file( $root, $path, $text );
		if ( true !== $written ) {
			return $written;
		}
		// Written, not read back: a code of its own (Codex D3, finding 2), as
		// the mark may be closed all the same.
		return self::calls()->read( $path, self::MARK_MAX ) === $text ? true : new WP_Error( 'ab_mcp_store_mark_unconfirmed', __( 'The closed mark did not read back as written. Something else may be writing into the protected folder (ab-mcp-store). Once that is over, try again.', 'alphabridge-mcp' ) );
	}

	/* ------------------------------------------------- the writer, the remover */

	/**
	 * A new temp file of the store (Z37): an empty file in tmp/ with the
	 * prefix TMP_PREFIX, made by this request and noted, so that only it, or
	 * the clean-up after TMP_AGE, removes it (delete_path()). Never in a
	 * group or a tree.
	 *
	 * @param string $root Folder of the store (ensure(): its building folder).
	 * @return string|WP_Error The path.
	 */
	public static function temp_file( $root ) {
		$root = rtrim( (string) $root, '/' );
		if ( null === self::way( $root, array( self::TMP ) ) ) {
			return new WP_Error( 'ab_mcp_store_tmp', __( 'The folder tmp of the protected store is missing or is a link, so nothing is written there. What you can do: in the file manager of your hosting, create a folder named tmp in the protected folder, beside its file owner.json, and give it write permission; remove a link of that name first. Then try again.', 'alphabridge-mcp' ) );
		}
		for ( $attempt = 0; $attempt < 3; $attempt++ ) {
			$path = $root . '/' . self::TMP . '/' . self::TMP_PREFIX . bin2hex( AB_MCP_Payload_File::random_bytes( 8 ) );
			if ( self::calls()->create( $path ) ) {
				self::$noted[ $path ] = true;
				return $path;
			}
		}
		return new WP_Error( 'ab_mcp_store_write', __( 'A temp file could not be made in the protected store. What you can do: free some space, for example by deleting files you no longer need, or give the protected folder (ab-mcp-store) write permission. Then try again.', 'alphabridge-mcp' ) );
	}

	/**
	 * A small file of the store read through the seam, by what can be said of
	 * it (Behebung 1, the rule «unreadable is never empty»): 'absent' only
	 * where its folder could be listed and lists it not; 'unreadable' where
	 * it cannot be read, is a link or no plain file, or is larger than $max;
	 * 'ok' with its bytes.
	 *
	 * @param string $root Folder of the store.
	 * @param string $path The file, below $root.
	 * @param int    $max  Bytes at most.
	 * @return array{state:string,bytes:string|null}
	 */
	public static function read_small( $root, $path, $max ) {
		$calls = self::calls();
		$root  = rtrim( (string) $root, '/' );
		$path  = (string) $path;
		if ( 0 !== strpos( $path, $root . '/' ) || preg_match( '#(^|/)\.\.?(/|$)#', $path ) ) {
			return array(
				'state' => 'unreadable',
				'bytes' => null,
			);
		}
		$stat = $calls->lstat( $path );
		if ( false === $stat ) {
			$names = $calls->scandir( dirname( $path ) );
			return array(
				'state' => ( false !== $names && ! in_array( basename( $path ), $names, true ) ) ? 'absent' : 'unreadable',
				'bytes' => null,
			);
		}
		$bytes = $calls->read( $path, (int) $max );
		return false === $bytes || ! is_string( $bytes ) ? array(
			'state' => 'unreadable',
			'bytes' => null,
		) : array(
			'state' => 'ok',
			'bytes' => $bytes,
		);
	}

	/**
	 * Write a file of the store (Z37; every write into the store but the
	 * folders of a tree): the bytes into a temp file of temp_file(), renamed
	 * into place only where stat() reports one device for tmp/ and the folder
	 * of the file (a rename across devices copies and deletes, and the file
	 * would not be whole or absent; one device does not prove that it is
	 * one step, a mount boundary of the same device is a limit,
	 * GRENZEN-CODE.md). Elsewhere nothing is written, and the answer names the
	 * folder. A file of a group or a tree in stage and backups is written once
	 * (never over another), below a tree only while put_tree() copies it. A
	 * write that fails leaves no temp file: delete_path() removes it, as noted
	 * by this request.
	 *
	 * @param string $root  Folder of the store (ensure(): its building folder).
	 * @param string $path  The file, below $root.
	 * @param string $bytes What it holds (unless 'from').
	 * @param array  $how   'from' (copy the bytes of this file) with 'size'
	 *                      (its size, read before); 'mode' (of the file);
	 *                      'exclusive' (never over a file there).
	 * @return true|WP_Error
	 */
	public static function write_file( $root, $path, $bytes, array $how = array() ) {
		$root  = rtrim( (string) $root, '/' );
		$path  = (string) $path;
		$rel   = 0 === strpos( $path, $root . '/' ) ? substr( $path, strlen( $root ) + 1 ) : '';
		$parts = '' === $rel ? array() : explode( '/', $rel );
		if ( array() === $parts || in_array( '', $parts, true ) || in_array( '.', $parts, true ) || in_array( '..', $parts, true ) ) {
			return new WP_Error( 'ab_mcp_store_path', __( 'A file of the protected store is written only below its folder, by a plain path. Pass such a path.', 'alphabridge-mcp' ) );
		}
		$exclusive = ! empty( $how['exclusive'] );
		if ( in_array( $parts[0], self::TREE_AREAS, true ) && count( $parts ) >= 3 && ( ! $exclusive || ( count( $parts ) > 3 && ! isset( self::$building[ $root . '/' . implode( '/', array_slice( $parts, 0, 3 ) ) ] ) ) ) ) {
			return new WP_Error( 'ab_mcp_store_tree', __( 'A tree of the protected store is never changed: a file of a group or a tree in stage and backups is written once, and into a tree only while it is put there. Use put_tree() for a new tree instead.', 'alphabridge-mcp' ) );
		}
		$dir = self::way( $root, array_slice( $parts, 0, -1 ) );
		if ( null === $dir ) {
			return self::unsafe();
		}
		$tmp = self::temp_file( $root );
		if ( is_wp_error( $tmp ) ) {
			return $tmp;
		}
		$calls  = self::calls();
		$failed = new WP_Error( 'ab_mcp_store_write', 'The file could not be written to the protected store. What you can do: free some space, for example by deleting files you no longer need, or give the protected folder (ab-mcp-store) write permission. Then try again.' );
		try {
			if ( isset( $how['from'] ) ) {
				$want    = isset( $how['size'] ) ? (int) $how['size'] : -1;
				$written = $calls->copy_into( (string) $how['from'], $tmp );
			} else {
				$want    = strlen( (string) $bytes );
				$written = $calls->put( $tmp, (string) $bytes );
			}
			if ( false === $written || (int) $written !== $want ) {
				self::delete_path( $root, $tmp );
				return $failed;
			}
			if ( isset( $how['mode'] ) && ! $calls->chmod( $tmp, (int) $how['mode'] ) ) {
				self::delete_path( $root, $tmp );
				return $failed;
			}
			$at   = $calls->stat( $root . '/' . self::TMP );
			$here = $calls->stat( $dir );
			if ( false === $at || false === $here || (int) $at['dev'] !== (int) $here['dev'] ) {
				self::delete_path( $root, $tmp );
				$folder = '' === implode( '/', array_slice( $parts, 0, -1 ) ) ? '.' : implode( '/', array_slice( $parts, 0, -1 ) );
				return new WP_Error(
					'ab_mcp_store_device',
					/* translators: %s: the folder, relative to the folder of the protected store. */
					sprintf( __( 'The folder %s of the protected store lies on another device (file system) than its folder tmp, or the device of one of them could not be read, so the file was not written: a rename between them would copy and delete instead of replacing it in one step. Once the whole folder of the store lies on one file system, try again.', 'alphabridge-mcp' ), $folder ),
					array( 'folder' => $folder )
				);
			}
			if ( $exclusive && false !== $calls->lstat( $path ) ) {
				self::delete_path( $root, $tmp );
				return new WP_Error( 'ab_mcp_store_exists', __( 'There is a file of that name in the protected store already, and it is written once. Use another name for it.', 'alphabridge-mcp' ) );
			}
			if ( ! $calls->rename( $tmp, $path ) ) {
				self::delete_path( $root, $tmp );
				return $failed;
			}
		} catch ( Throwable $e ) {
			self::delete_path( $root, $tmp );
			return $failed;
		}
		unset( self::$noted[ $tmp ] );
		return true;
	}

	/**
	 * The one place that removes anything in the store (Z37): a file, a
	 * folder with what is in it (a tree, the folder of a group, the store
	 * itself), a group with its sidecar ('with'). It reads the marks of the
	 * store first (guard()), and:
	 *
	 * - what an open mark names stays: its trees and what is in them, every
	 *   folder above them, the mark and its instruction; while a mark cannot
	 *   be read nothing in stage, backups and marks goes;
	 * - in tmp/ a file goes only where it is own: this request made and
	 *   noted it, or it lies right in tmp/ with the prefix TMP_PREFIX and is
	 *   older than TMP_AGE; never by its ending ('all_tmp': uninstall());
	 * - outside the folder of the store only what this request made and
	 *   noted goes (the building folder of ensure(), the control file of the
	 *   self-check);
	 * - never through a link: a link is removed itself;
	 * - a folder goes only when all in it went ('last': names in it removed
	 *   only after every other one went; 'empty': only an empty folder).
	 *
	 * @param string $root Folder of the store (ensure(): its building folder;
	 *                     uninstall(): the parent for 'empty').
	 * @param string $path What to remove.
	 * @param array  $how    'with' (a path removed after $path where $path went
	 *                       whole), 'all_tmp', 'last' (names), 'empty'.
	 * @param bool   $unread Set: whether the marks could not all be read
	 *                       (guard()), so nothing in stage, backups and marks
	 *                       went; the reason the caller counts (unswept(),
	 *                       Behebung 5: a second read could say otherwise).
	 * @return bool Whether it is gone (with 'with').
	 */
	public static function delete_path( $root, $path, array $how = array(), &$unread = null ) {
		$unread = false;
		$root = rtrim( (string) $root, '/' );
		$path = rtrim( (string) $path, '/' );
		if ( '' === $root || '' === $path || preg_match( '#(^|/)\.\.?(/|$)#', $path ) || preg_match( '#(^|/)\.\.?(/|$)#', $root ) ) {
			return false;
		}
		$calls = self::calls();
		try {
			$guard = self::guard( $root );
		} catch ( Throwable $e ) {
			$unread = true;
			return false;
		}
		$unread  = $guard['unreadable'];
		$tmp_dir = $root . '/' . self::TMP;
		$under   = static function ( $p, $dir ) {
			return $p === $dir || 0 === strpos( $p, $dir . '/' );
		};
		// The building folders of build_dir() this call may take with what
		// is in them: those whose own age passed TMP_AGE (Z8b branch 4, D4).
		$aged    = array();
		$remove  = static function ( $p, $top ) use ( &$remove, &$aged, $root, $guard, $calls, $tmp_dir, $how, $under ) {
			// What a mark names stays, and every folder above it stays as a
			// folder (its other entries may go): asked before anything is
			// said of the path, so nothing named counts as removed.
			$holds = false;
			foreach ( $guard['named'] as $named ) {
				if ( $under( $p, $named ) ) {
					return false;
				}
				$holds = $holds || $under( $named, $p );
			}
			$stat = $calls->lstat( $p );
			if ( false === $stat ) {
				// Gone only where its folder lists it not; a path that
				// cannot be read is no proof of absence (fail closed).
				$names = $calls->scandir( dirname( $p ) );
				return ! $holds && false !== $names && ! in_array( basename( $p ), $names, true );
			}
			$noted = self::own_temp( $p, $tmp_dir, $aged );
			if ( ! $noted && ! $under( $p, $root ) ) {
				return false;
			}
			if ( ! $noted && empty( $how['all_tmp'] ) && 0 === strpos( $p, $tmp_dir . '/' ) && ! self::temp_gone( $p, $stat, $tmp_dir, $aged ) ) {
				return false;
			}
			if ( 0040000 === ( $stat['mode'] & 0170000 ) ) {
				if ( ! $top || empty( $how['empty'] ) ) {
					$names = $calls->scandir( $p );
					if ( false === $names ) {
						return false;
					}
					$names = array_values( array_diff( $names, array( '.', '..' ) ) );
					$last  = $top && isset( $how['last'] ) ? array_values( array_intersect( $names, (array) $how['last'] ) ) : array();
					$rest  = array_values( array_diff( $names, $last ) );
					// A group's sidecar after its folder, and only where the
					// folder went whole: a group with a tree a mark names
					// keeps its sidecar.
					$sides = array();
					foreach ( $rest as $entry ) {
						if ( '.json' === substr( $entry, -5 ) && in_array( substr( $entry, 0, -5 ), $rest, true ) ) {
							$sides[] = $entry;
						}
					}
					$all  = true;
					$left = array();
					foreach ( array_diff( $rest, $sides ) as $entry ) {
						if ( ! $remove( $p . '/' . $entry, false ) ) {
							$all             = false;
							$left[ $entry ] = true;
						}
					}
					foreach ( $sides as $entry ) {
						$all = ! isset( $left[ substr( $entry, 0, -5 ) ] ) && $remove( $p . '/' . $entry, false ) && $all;
					}
					if ( ! $all ) {
						return false;
					}
					foreach ( $last as $entry ) {
						$all = $remove( $p . '/' . $entry, false ) && $all;
					}
					if ( ! $all ) {
						return false;
					}
				}
				$gone = ! $holds && $calls->rmdir( $p );
			} else {
				$gone = $calls->unlink( $p );
			}
			if ( $gone ) {
				unset( self::$noted[ $p ] );
			}
			return $gone;
		};
		try {
			$gone = $remove( $path, true );
			if ( $gone && isset( $how['with'] ) ) {
				$gone = $remove( rtrim( (string) $how['with'], '/' ), false );
			}
		} catch ( Throwable $e ) {
			return false;
		}
		return $gone;
	}

	/**
	 * What the marks of a folder of the store keep (delete_path()): the trees
	 * each open mark names and the folder of the mark; while a mark (or the
	 * folder of the marks, or the folder of the store) cannot be read, the
	 * areas stage and backups and the marks whole (fail closed).
	 *
	 * @param string $root Folder of the store.
	 * @return array{named:string[],unreadable:bool}
	 */
	private static function guard( $root ) {
		$calls = self::calls();
		$keep  = array( $root . '/stage', $root . '/backups', $root . '/' . self::MARKS );
		$out   = array(
			'named'      => array(),
			'unreadable' => false,
		);
		$top   = $calls->scandir( $root );
		if ( false === $top || ( in_array( self::MARKS, $top, true ) && false === ( $names = $calls->scandir( $root . '/' . self::MARKS ) ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.Found, Squiz.PHP.DisallowMultipleAssignments.FoundInControlStructure
			$out['named']      = $keep;
			$out['unreadable'] = true;
			return $out;
		}
		if ( ! in_array( self::MARKS, $top, true ) ) {
			return $out;
		}
		foreach ( $names as $mid ) {
			if ( ! preg_match( '/^[0-9a-f]{32}\z/', $mid ) ) {
				continue;
			}
			$mark = self::read_mark( $root, $mid );
			if ( false === $mark ) {
				$out['named']      = $keep;
				$out['unreadable'] = true;
				return $out;
			}
			if ( null === $mark || 'closed' === $mark['state'] ) {
				continue;
			}
			$out['named'][] = $root . '/' . self::MARKS . '/' . $mid;
			foreach ( $mark['trees'] as $tree ) {
				$out['named'][] = $root . '/' . $tree['path'];
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------ internals */

	/**
	 * Decide where the store is (proof()), and note it as a new version of
	 * the record (commit()). The rule of a conflict lives here and only here:
	 *
	 * 1. What this request observed (a check that passed or failed, a place
	 *    that cannot be used) is kept over every attempt. Where another
	 *    request changed the record meanwhile, it is read again and this
	 *    request's observations are merged into it (merged()) and stored on
	 *    top: a failure observed here is never lost, also over a success
	 *    stored meanwhile.
	 * 2. A success counts only where its check began after the last failure
	 *    seen at that place ended (usable()); a success that began earlier
	 *    is not stored at all (merged()). A tie counts as not protected.
	 *
	 * @param object|null $fetcher   Fetcher.
	 * @param bool        $force     Self-check now.
	 * @param bool        $may_renew Whether a foreign folder may renew the id.
	 * @return array
	 */
	private static function decide( $fetcher, $force, $may_renew ) {
		// What this request observed, per place: kept over every attempt.
		$own = array();
		for ( $attempt = 0; $attempt < 3; $attempt++ ) {
			$id = self::install_id();
			if ( '' === $id ) {
				return self::verdict( null, 'no_id', array() );
			}
			$paths   = self::candidates( $id );
			$stored  = self::stored();
			$state   = self::state( $stored['rec'], $id );
			$docroot = self::document_root();
			if ( null === $docroot ) {
				return self::without_docroot( $state, $paths, $id );
			}
			// The bound place first, while it can be used: another place
			// would leave its groups where get() and the budgets no longer
			// look. Without a bound place, or where it cannot be used, the
			// order of decision 7.
			$order  = 'uploads' === $state['bound'] ? array( 'uploads', 'outside' ) : array( 'outside', 'uploads' );
			$seen   = self::merged( $state['seen'], $own );
			$chosen = null;
			$found  = array();
			foreach ( $order as $where ) {
				if ( ! isset( $own[ $where ] ) ) {
					// A check forced is made once: after a conflict this
					// request keeps what it observed instead.
					$own[ $where ] = self::observe( $where, $paths, $docroot, $id, $seen[ $where ], $fetcher, $force && 0 === $attempt );
					$seen          = self::merged( $state['seen'], $own );
				}
				if ( 'foreign' === $own[ $where ]['state'] && $may_renew ) {
					break;
				}
				// The folder at this id's place not read: this request decides
				// nothing, neither a new id nor another place. The next one asks anew.
				if ( 'unread' === $own[ $where ]['state'] ) {
					return self::verdict( null, 'none', $found + array( $where => 'unread' ) );
				}
				if ( self::usable( $seen[ $where ], microtime( true ) ) ) {
					$chosen = $where;
					break;
				}
				$found[ $where ] = 'ok' !== $own[ $where ]['state'] ? $own[ $where ]['state'] : ( null !== $seen[ $where ]['fail'] ? $seen[ $where ]['fail']['reason'] : 'served' );
			}
			if ( null === $chosen && isset( $where, $own[ $where ] ) && 'foreign' === $own[ $where ]['state'] && $may_renew ) {
				// A folder of another installation at this id's place: this
				// one is a copy that kept the id. A new id, and again (once).
				self::replace_id( $id );
				self::$id  = null;
				$may_renew = false;
				$own       = array();
				continue;
			}
			$next = array(
				'id'    => $id,
				'rev'   => $state['rev'] + 1,
				'bound' => null === $chosen ? $state['bound'] : $chosen,
				'seen'  => $seen,
			);
			if ( ! self::worth( $state, $next ) || self::commit( $stored['raw'], $state, $next, $paths, $id ) ) {
				if ( null === $chosen ) {
					$fail = $seen['uploads']['fail'];
					return self::verdict( null, 'none', $found, 0, null !== $fail ? $fail['detail'] : array() );
				}
				return self::verdict( $chosen, null, $found, (int) $seen[ $chosen ]['ok']['end'], array(), self::php_of( $chosen, $seen[ $chosen ]['ok'] ) );
			}
			// Another request changed the record since it was read: read it
			// again, merge what this request observed into it, decide again.
		}
		// The conditional attempts are spent. A failure this request saw
		// wins all the same: it is stored without a condition (revoke()), as
		// a revocation may displace every older success. Only a success
		// gives up after conflicts.
		foreach ( $own as $obs ) {
			if ( isset( $obs['fail'] ) ) {
				self::revoke( $id, $paths, $own );
				$fail = self::merged( $state['seen'], $own )['uploads']['fail'];
				return self::verdict( null, 'none', $found, 0, null !== $fail ? $fail['detail'] : array() );
			}
		}
		return self::verdict( null, 'moved', array() );
	}

	/**
	 * Store the failures this request saw without a condition: on the record
	 * read afresh, with its version + 1 and its binding, under the lock of
	 * the place bound (its writers check the record under it). Only for a
	 * request whose conditional attempts are spent (decide()).
	 *
	 * @param string $id    Id.
	 * @param array  $paths candidates().
	 * @param array  $own   What this request observed, per place.
	 * @return bool Whether it was stored.
	 */
	private static function revoke( $id, array $paths, array $own ) {
		$fails = array();
		foreach ( $own as $where => $obs ) {
			if ( isset( $obs['fail'] ) ) {
				$fails[ $where ] = array( 'fail' => $obs['fail'] );
			}
		}
		$write = static function () use ( $id, $fails ) {
			$state = self::state( self::stored()['rec'], $id );
			return self::overwrite(
				array(
					'id'    => $id,
					'rev'   => $state['rev'] + 1,
					'bound' => $state['bound'],
					'seen'  => self::merged( $state['seen'], $fails ),
				)
			);
		};
		$bound = self::state( self::stored()['rec'], $id )['bound'];
		if ( null !== $bound && isset( $paths[ $bound ] ) && self::owns( $paths[ $bound ], $id ) ) {
			$done = self::locked( $paths[ $bound ], $write );
			if ( ! is_wp_error( $done ) ) {
				return $done;
			}
		}
		return $write();
	}

	/**
	 * What is known of each place, with what this request observed merged
	 * in: of each kind the youngest; a success only where its check began
	 * after the last failure seen there ended, so a success that is older
	 * than a failure another request saw is never stored.
	 *
	 * @param array $seen What the record knows, per place.
	 * @param array $own  What this request observed, per place (observe()).
	 * @return array
	 */
	private static function merged( array $seen, array $own ) {
		foreach ( $own as $where => $obs ) {
			$at = $seen[ $where ];
			if ( isset( $obs['fail'] ) && ( null === $at['fail'] || $obs['fail']['end'] > $at['fail']['end'] ) ) {
				$at['fail'] = $obs['fail'];
			}
			if ( isset( $obs['ok'] ) && ( null === $at['fail'] || $obs['ok']['start'] > $at['fail']['end'] ) && ( null === $at['ok'] || $obs['ok']['start'] > $at['ok']['start'] ) ) {
				$at['ok'] = $obs['ok'];
			}
			$seen[ $where ] = $at;
		}
		return $seen;
	}

	/**
	 * Whether a new version is worth storing: another place bound, another
	 * validity of a place, a new check of the uploads, a finding with
	 * another reason; a success or failure beside WordPress only once an
	 * hour or RETRY seconds (it is observed by every request), so a request
	 * that finds all as it was writes nothing.
	 *
	 * @param array $state state().
	 * @param array $next  The new version.
	 * @return bool
	 */
	private static function worth( array $state, array $next ) {
		if ( $state['bound'] !== $next['bound'] || $state['seen']['uploads'] != $next['seen']['uploads'] ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- arrays of scalars, compared by value.
			return true;
		}
		$now = microtime( true );
		$old = $state['seen']['outside'];
		$new = $next['seen']['outside'];
		if ( self::usable( $old, $now ) !== self::usable( $new, $now ) ) {
			return true;
		}
		if ( null !== $new['ok'] && ( null === $old['ok'] || ( $new['ok']['end'] - $old['ok']['end'] ) >= 3600 ) ) {
			return true;
		}
		return null !== $new['fail'] && ( null === $old['fail'] || $new['fail']['reason'] !== $old['fail']['reason'] || ( $new['fail']['end'] - $old['fail']['end'] ) >= self::RETRY );
	}

	/**
	 * A request without the document root uses only what a web request
	 * proved: the bound place with a valid proof (valid()).
	 *
	 * @param array  $state state().
	 * @param array  $paths candidates().
	 * @param string $id    Id.
	 * @return array
	 */
	private static function without_docroot( array $state, array $paths, $id ) {
		$bound = $state['bound'];
		if ( self::valid( $state, microtime( true ) ) && isset( $paths[ $bound ] ) ) {
			$path = $paths[ $bound ];
			if ( self::owns( $path, $id ) && is_writable( $path ) && ( 'outside' === $bound || array() === self::guards_missing( $path ) ) ) {
				return self::verdict( $bound, null, array(), (int) $state['seen'][ $bound ]['ok']['end'], array(), self::php_of( $bound, $state['seen'][ $bound ]['ok'] ) );
			}
		}
		return self::verdict( null, 'no_document_root', array() );
	}

	/**
	 * Store a new version of the record where the stored one is still the
	 * one read (swap()), under the lock of the place bound so far: its
	 * writers check the record under that lock (writing()), so none of them
	 * writes between the change and its end. Without a bound place, or where
	 * its folder cannot be locked (then none of its writers can write), under
	 * the lock of the new place or none.
	 *
	 * @param string|null $raw   The stored value read (null: no row).
	 * @param array       $state state() of it.
	 * @param array       $next  The new version.
	 * @param array       $paths candidates().
	 * @param string      $id    Id.
	 * @return bool Whether it was stored.
	 */
	private static function commit( $raw, array $state, array $next, array $paths, $id ) {
		$swap = static function () use ( $raw, $next ) {
			return self::swap( $raw, $next );
		};
		foreach ( array_unique( array_filter( array( $state['bound'], $next['bound'] ) ) ) as $where ) {
			if ( isset( $paths[ $where ] ) && self::owns( $paths[ $where ], $id ) ) {
				$done = self::locked( $paths[ $where ], $swap );
				if ( ! is_wp_error( $done ) ) {
					return $done;
				}
			}
		}
		return $swap();
	}

	/**
	 * Observe one place: beside WordPress, whether it can be used now; in
	 * the uploads, the folder and then, where the last check is not fresh or
	 * a guard file is missing, a self-check. A success with the time its
	 * check began and ended, a failure with the time it ended, or, in the
	 * uploads within the time of the last check, nothing new.
	 *
	 * @param string      $where   'outside' or 'uploads'.
	 * @param array       $paths   candidates().
	 * @param string      $docroot Resolved document root.
	 * @param string      $id      Id.
	 * @param array       $at      What is known of the place.
	 * @param object|null $fetcher Fetcher.
	 * @param bool        $force   Self-check now.
	 * @return array{state:string,ok?:array,fail?:array}
	 */
	private static function observe( $where, array $paths, $docroot, $id, array $at, $fetcher, $force ) {
		$start = microtime( true );
		if ( 'outside' === $where ) {
			return self::observed( self::outside( $paths['outside'], $docroot, $id ), $start, array() );
		}
		if ( ! isset( $paths['uploads'] ) ) {
			return self::observed( 'no_uploads', $start, array() );
		}
		$path = $paths['uploads'];
		// Which guard files are missing, before ensure() writes them again.
		$missing = ( file_exists( $path ) || is_link( $path ) ) ? self::guards_missing( $path ) : array_keys( self::GUARDS );
		$state   = self::ensure( $path, $id );
		if ( 'ok' !== $state ) {
			return self::observed( $state, $start, array() );
		}
		// The last check, success or failure, decides whether one is due.
		$last = null;
		if ( null !== $at['ok'] || null !== $at['fail'] ) {
			$failed = null !== $at['fail'] && ( null === $at['ok'] || $at['fail']['end'] >= $at['ok']['start'] );
			$last   = array(
				'where'   => 'uploads',
				'checked' => (int) ( $failed ? $at['fail']['end'] : $at['ok']['end'] ),
				'ok'      => ! $failed,
			);
		}
		if ( ! $force && ! self::needs_check( $last, 'uploads', time(), array() === $missing ) ) {
			return array( 'state' => self::usable( $at, microtime( true ) ) ? 'ok' : ( null !== $at['fail'] ? $at['fail']['reason'] : 'served' ) );
		}
		$result = self::self_check( $path, $fetcher );
		return self::observed( $result['ok'] ? 'ok' : (string) $result['reason'], $start, $result['detail'] );
	}

	/**
	 * An observation: a success from $start to now, or a failure ending now.
	 * A foreign folder is no finding of the place (decide() renews the id), nor
	 * is one not read.
	 *
	 * @param string $state  'ok' or the finding.
	 * @param float  $start  When the observation began.
	 * @param array  $detail Statuses or error code of a self-check.
	 * @return array{state:string,ok?:array,fail?:array}
	 */
	private static function observed( $state, $start, array $detail ) {
		$end = microtime( true );
		if ( 'ok' === $state ) {
			return array(
				'state' => 'ok',
				'ok'    => array(
					'start'  => (float) $start,
					'end'    => $end,
					'detail' => $detail,
				),
			);
		}
		if ( in_array( $state, array( 'foreign', 'unread' ), true ) ) {
			return array( 'state' => $state );
		}
		return array(
			'state' => $state,
			'fail'  => array(
				'end'    => $end,
				'reason' => $state,
				'detail' => $detail,
			),
		);
	}

	/**
	 * The place beside WordPress: 'ok', or 'docroot', 'not_writable', 'foreign', 'unread'.
	 *
	 * @param string $path    The folder for this id.
	 * @param string $docroot Resolved document root.
	 * @param string $id      Id.
	 * @return string
	 */
	private static function outside( $path, $docroot, $id ) {
		// Both parents are checked, resolved, before anything is made in them:
		// the folder beside WordPress and ab-mcp-store in it, which may be a
		// link. The folder for the id is made as a plain folder, and one that
		// is a link is not taken (owns()).
		foreach ( array( dirname( dirname( $path ) ), dirname( $path ) ) as $parent ) {
			if ( ! file_exists( $parent ) && ! is_link( $parent ) ) {
				continue;
			}
			if ( false === @realpath( $parent ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				return 'not_writable';
			}
			if ( self::holds( $docroot, $parent ) ) {
				return 'docroot';
			}
		}
		return self::ensure( $path, $id );
	}

	/**
	 * The self-check of a folder in the uploads (decision 7): three test
	 * files in it and a control file beside it, each with a random content,
	 * asked without a login and past every cache; where those prove the
	 * folder, a PHP file in a folder of its own below stage and below
	 * backups as well (E4: what it prints when it runs holds the content
	 * too). The files in the folder are written through write_file(), the
	 * control file beside it, outside the store, through
	 * AB_MCP_Payload_File::write(); all are noted by this request and removed
	 * again through delete_path().
	 *
	 * @param string      $dir     The folder.
	 * @param object|null $fetcher Fetcher.
	 * @return array{ok:bool,reason:string|null,detail:array}
	 */
	private static function self_check( $dir, $fetcher ) {
		$up      = wp_upload_dir( null, false );
		$base    = untrailingslashit( (string) $up['baseurl'] );
		$token   = bin2hex( AB_MCP_Payload_File::random_bytes( 16 ) );
		$name    = 'ab-mcp-probe-' . bin2hex( AB_MCP_Payload_File::random_bytes( 8 ) ) . '.txt';
		$control = dirname( $dir ) . '/' . $name;
		$files   = array();
		foreach ( self::PROBES as $probe ) {
			$file                       = 'ab-probe-' . bin2hex( AB_MCP_Payload_File::random_bytes( 8 ) ) . $probe[1];
			$rel                        = ( '' === $probe[0] ? '' : $probe[0] . '/' ) . $file;
			$files[ $dir . '/' . $rel ] = $base . '/' . basename( $dir ) . '/' . $rel;
		}
		$php = array();
		foreach ( self::PHP_PROBES as $area ) {
			$rel                      = $area . '/ab-probe-' . bin2hex( AB_MCP_Payload_File::random_bytes( 8 ) ) . '/ab-probe-' . bin2hex( AB_MCP_Payload_File::random_bytes( 8 ) ) . '.php';
			$php[ $dir . '/' . $rel ] = $base . '/' . basename( $dir ) . '/' . $rel;
		}
		$unwritable = array(
			'ok'     => false,
			'reason' => 'not_writable',
			'detail' => array(),
		);
		$calls      = self::calls();
		try {
			self::$noted[ $control ] = true;
			if ( ! AB_MCP_Payload_File::write( $control, $token ) ) {
				return $unwritable;
			}
			foreach ( array_keys( $files ) as $file ) {
				self::$noted[ $file ] = true;
				if ( true !== self::write_file( $dir, $file, $token ) ) {
					return $unwritable;
				}
			}
			foreach ( array_keys( $php ) as $file ) {
				self::$noted[ dirname( $file ) ] = true;
				self::$noted[ $file ]            = true;
				if ( ! $calls->mkdir( dirname( $file ), 0700 ) || true !== self::write_file( $dir, $file, "<?php echo 'ab-mcp-' . 'ran-' . '" . $token . "';\n", array( 'exclusive' => true ) ) ) {
					return $unwritable;
				}
			}
			$answer = self::ask( $base . '/' . $name, $fetcher );
			$probes = array();
			if ( ! is_wp_error( $answer ) && 200 === (int) wp_remote_retrieve_response_code( $answer ) ) {
				foreach ( $files as $url ) {
					$probes[] = self::ask( $url, $fetcher );
				}
			}
			$judged = self::judge( $answer, $probes, $token );
			if ( ! $judged['ok'] ) {
				return $judged;
			}
			$answers = array();
			foreach ( $php as $url ) {
				$answers[] = self::ask( $url, $fetcher );
			}
			return self::judge( $answer, $probes, $token, $answers );
		} finally {
			foreach ( array_merge( array( $control ), array_keys( $files ), array_keys( $php ) ) as $file ) {
				self::delete_path( $dir, $file );
			}
			foreach ( array_keys( $php ) as $file ) {
				self::delete_path( $dir, dirname( $file ) );
			}
		}
	}

	/**
	 * One request of the self-check: no cookie, no login, a fresh query and
	 * headers that ask every cache for a fresh answer.
	 *
	 * @param string      $url     Address.
	 * @param object|null $fetcher Fetcher.
	 * @return array|WP_Error
	 */
	private static function ask( $url, $fetcher ) {
		$url  .= '?ab-mcp-nocache=' . bin2hex( AB_MCP_Payload_File::random_bytes( 8 ) );
		$args  = array(
			'timeout'             => self::PROBE_TIMEOUT,
			'redirection'         => 3,
			'limit_response_size' => 65536,
			'headers'             => array(
				'Cache-Control' => 'no-cache, no-store, max-age=0',
				'Pragma'        => 'no-cache',
			),
			'user-agent'          => 'AlphaBridge-MCP/' . ( defined( 'AB_MCP_VERSION' ) ? AB_MCP_VERSION : '' ),
		);
		try {
			return self::calls()->ask( $url, $args, $fetcher );
		} catch ( Throwable $e ) {
			// A request that throws proves nothing (fail closed).
			return new WP_Error( 'ab_mcp_store_probe_failed', __( 'The request of the self-check failed. Call it again.', 'alphabridge-mcp' ) );
		}
	}

	/**
	 * Make the folder for an id with its manifest, guards and areas in one
	 * step, or check the one there: 'ok', 'foreign' (another installation's,
	 * or no manifest), 'unread' (owner_of()) or 'not_writable'. The first making (Z37): a building
	 * folder beside the future folder (the same parent, so one file system
	 * for the last rename), named with TMP_PREFIX; in it first the area tmp/,
	 * then the other areas, the guard files and last the ownership manifest,
	 * each file through write_file() with a temp file of that tmp/; then the
	 * one rename into place. Where that fails, delete_path() removes the
	 * building folder, made and noted by this request.
	 *
	 * @param string $path Folder.
	 * @param string $id   Id.
	 * @return string
	 */
	private static function ensure( $path, $id ) {
		if ( file_exists( $path ) || is_link( $path ) ) {
			$whose = self::owner_of( $path, $id );
			if ( 'own' !== $whose ) {
				return $whose;
			}
			return self::complete( $path ) ? 'ok' : 'not_writable';
		}
		$parent = dirname( $path );
		if ( is_link( $parent ) ? ! is_dir( $parent ) : ( ! is_dir( $parent ) && ! wp_mkdir_p( $parent ) ) ) {
			return 'not_writable';
		}
		$calls = self::calls();
		$tmp   = $parent . '/' . self::TMP_PREFIX . basename( $path ) . '.' . bin2hex( AB_MCP_Payload_File::random_bytes( 6 ) );
		if ( ! $calls->mkdir( $tmp, 0700 ) ) {
			return 'not_writable';
		}
		self::$noted[ $tmp ] = true;
		$owner               = self::identity( $id );
		$owner['created']    = (string) time();
		try {
			// The areas and the guard files first, the manifest last: a
			// building folder left by a request that died is never this
			// installation's.
			$made = self::complete( $tmp ) && true === self::write_file( $tmp, $tmp . '/' . self::OWNER, (string) json_encode( $owner, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
			if ( $made && $calls->rename( $tmp, $path ) ) {
				unset( self::$noted[ $tmp ] );
				return 'ok';
			}
		} catch ( Throwable $e ) {
			// As a rename that fails: the building folder goes.
			unset( $e );
		}
		self::delete_path( $tmp, $tmp, array( 'all_tmp' => true ) );
		// Another request of this installation may have put it there first.
		if ( is_dir( $path ) ) {
			$whose = self::owner_of( $path, $id );
			return 'own' !== $whose ? $whose : ( self::complete( $path ) ? 'ok' : 'not_writable' );
		}
		return 'not_writable';
	}

	/**
	 * Put the areas and the guard files of a folder in place where they are
	 * missing: the area tmp/ first (every file of the store is written
	 * through a temp file of it, write_file()), then the areas of the groups
	 * and the folder of the marks, then the guard files; false when that
	 * fails, a part is a link, or the folder is not writable.
	 *
	 * @param string $dir Folder.
	 * @return bool
	 */
	private static function complete( $dir ) {
		foreach ( array_merge( array( self::TMP ), self::AREAS, array( self::MARKS ) ) as $area ) {
			$sub = $dir . '/' . $area;
			if ( is_link( $sub ) || ( ! is_dir( $sub ) && ! self::calls()->mkdir( $sub, 0700 ) ) ) {
				return false;
			}
		}
		foreach ( self::GUARDS as $name => $content ) {
			$file = $dir . '/' . $name;
			if ( is_link( $file ) || ( ! is_file( $file ) && true !== self::write_file( $dir, $file, $content ) ) ) {
				return false;
			}
		}
		return is_writable( $dir );
	}

	/**
	 * The guard files that are not there.
	 *
	 * @param string $dir Folder.
	 * @return string[]
	 */
	private static function guards_missing( $dir ) {
		$out = array();
		foreach ( array_keys( self::GUARDS ) as $name ) {
			if ( is_link( $dir . '/' . $name ) || ! is_file( $dir . '/' . $name ) ) {
				$out[] = $name;
			}
		}
		return $out;
	}

	/**
	 * The two places for an id.
	 *
	 * @param string $id Id.
	 * @return array{outside:string,uploads?:string}
	 */
	private static function candidates( $id ) {
		$out = array( 'outside' => self::beside( $id ) . '/' . $id );
		$up  = wp_upload_dir( null, false );
		if ( is_array( $up ) && empty( $up['error'] ) && ! empty( $up['basedir'] ) && ! empty( $up['baseurl'] ) ) {
			$out['uploads'] = untrailingslashit( (string) $up['basedir'] ) . '/' . self::uploads_name( $id );
		}
		return $out;
	}

	/**
	 * @param string $id Id.
	 * @return string The name of its folder in the uploads.
	 */
	private static function uploads_name( $id ) {
		return self::UPLOADS_PREFIX . substr( hash( 'sha256', 'ab-mcp-store|' . $id ), 0, 32 );
	}

	/**
	 * The folder beside WordPress that holds the folders of the stores.
	 *
	 * A staging copy this site made of itself (AB_MCP_OWN_COPY) is a folder in
	 * the one of this site, so beside it is the web root. It takes the folder
	 * beside this site: while this site keeps its own store there
	 * (site_keeps()), and for as long as the copy has one there itself, so
	 * that its packages and restore points stay where they are when this
	 * site is uninstalled. A folder of its own that does not read now counts
	 * as there, as everywhere (owner_of()). In every other case, a copy that
	 * was moved among them, it has the place of every site, and nothing is
	 * made above it.
	 *
	 * @param string $id Id ('' for none).
	 * @return string
	 */
	private static function beside( $id ) {
		$site = dirname( untrailingslashit( ABSPATH ) );
		if ( defined( 'AB_MCP_OWN_COPY' ) ) {
			$shared = dirname( $site ) . '/' . self::PARENT;
			if ( ( '' !== $id && @file_exists( $shared . '/' . $id ) && 'foreign' !== self::owner_of( $shared . '/' . $id, $id ) ) || self::site_keeps( $shared, $site ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a folder PHP may not see: none.
				return $shared;
			}
		}
		return $site . '/' . self::PARENT;
	}

	/**
	 * Whether the site whose folder this copy lies in keeps its store in a
	 * folder: one of the folders there has a manifest that names the folder of
	 * that site, and the address of this copy without its last name. Asked
	 * once in a request, of SITES_MAX folders at most.
	 *
	 * @param string $shared The folder that holds the folders of the stores.
	 * @param string $site   The folder of the site.
	 * @return bool
	 */
	private static function site_keeps( $shared, $site ) {
		if ( null === self::$site_keeps ) {
			$calls   = self::calls();
			$abspath = @realpath( $site ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a folder PHP may not see: false.
			$address = self::comparable( 'address', self::identity( '' )['address'] );
			$address = substr( $address, 0, (int) strrpos( $address, '/' ) );
			$names   = false === $abspath || '' === $address ? false : $calls->scandir( $shared );

			self::$site_keeps = false;
			foreach ( array_slice( array_filter( (array) $names, array( __CLASS__, 'valid_id' ) ), 0, self::SITES_MAX ) as $name ) {
				$text  = is_link( $shared . '/' . $name ) ? false : $calls->read( $shared . '/' . $name . '/' . self::OWNER, 4096 );
				$found = is_string( $text ) ? json_decode( $text, true ) : null;
				if ( is_array( $found ) && self::FORMAT === ( $found['format'] ?? null ) && $abspath === ( $found['abspath'] ?? null )
					&& is_string( $found['address'] ?? null ) && $address === self::comparable( 'address', $found['address'] ) ) {
					self::$site_keeps = true;
					break;
				}
			}
		}
		return self::$site_keeps;
	}

	/**
	 * The folders of this installation that are there: by the manifest.
	 *
	 * @param string $id Id ('' for none).
	 * @return string[]
	 */
	private static function own_folders( $id ) {
		if ( '' === $id ) {
			return array();
		}
		$out = array();
		foreach ( self::candidates( $id ) as $path ) {
			if ( self::owns( $path, $id ) ) {
				$out[] = $path;
			}
		}
		return $out;
	}

	/**
	 * The resolved document root of this request, or null where it has none.
	 *
	 * @return string|null
	 */
	private static function document_root() {
		$root = ( isset( $_SERVER['DOCUMENT_ROOT'] ) && is_string( $_SERVER['DOCUMENT_ROOT'] ) ) ? $_SERVER['DOCUMENT_ROOT'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a path, compared by identity only.
		if ( '' === trim( $root ) ) {
			return null;
		}
		$real = @realpath( $root ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		return ( false === $real || ! is_dir( $real ) ) ? null : $real;
	}

	/**
	 * The proof of this request.
	 *
	 * @param string|null $where   Place, or null for none.
	 * @param string|null $reason  'no_id', 'no_document_root' or 'none'.
	 * @param array       $found   Finding per place.
	 * @param int         $checked When the proof in effect was made.
	 * @param array       $detail  Statuses or error code of the self-check.
	 * @return array
	 */
	private static function verdict( $where, $reason, array $found, $checked = 0, array $detail = array(), $php = null ) {
		return array(
			'available' => null !== $where,
			'where'     => $where,
			'checked'   => (int) $checked,
			'reason'    => $reason,
			'findings'  => $found,
			'detail'    => $detail,
			'php'       => $php,
			'message'   => null === $where ? self::message( (string) $reason, $found ) : null,
		);
	}

	/**
	 * What the proof in effect showed of a PHP file below stage and backups
	 * (E4): in the uploads true or false, null where the check that made it
	 * did not ask (a proof of an older version) or beside WordPress.
	 *
	 * @param string     $where Place.
	 * @param array|null $ok    The success of the place (seen).
	 * @return bool|null
	 */
	private static function php_of( $where, $ok ) {
		if ( 'uploads' !== $where || ! is_array( $ok ) || ! isset( $ok['detail']['php'] ) ) {
			return null;
		}
		return true === $ok['detail']['php'];
	}

	/**
	 * Why there is no store, and the way.
	 *
	 * @param string $reason Reason.
	 * @param array  $found  Finding per place.
	 * @return string
	 */
	public static function message( $reason, array $found ) {
		if ( 'no_id' === $reason ) {
			return AB_MCP_Guidance::with_cause( __( 'There is no protected store, so nothing is exported, imported or taken over: the id of this installation (the option ab_mcp_install_id) could not be stored. Once the database of this site accepts changes again, try again.', 'alphabridge-mcp' ), 'options' );
		}
		if ( 'moved' === $reason ) {
			return __( 'There is no protected store in this request, so nothing is exported, imported or taken over: another request moved the store just now. Call it again.', 'alphabridge-mcp' );
		}
		if ( 'no_document_root' === $reason ) {
			return __( 'There is no protected store in this request, so nothing is exported, imported or taken over: the request does not know the document root of the web server, so it cannot check that the folder beside WordPress lies outside the web root, and no proof of a web request of the last 24 hours is there. Call it again over the web, through the MCP endpoint or in wp-admin.', 'alphabridge-mcp' );
		}
		$parts    = array();
		$findings = self::findings();
		$unusable = array(
			'outside' => __( 'Beside WordPress: the folder cannot be used.', 'alphabridge-mcp' ),
			'uploads' => __( 'In the uploads folder: the folder cannot be used.', 'alphabridge-mcp' ),
		);
		foreach ( array( 'outside', 'uploads' ) as $where ) {
			if ( isset( $found[ $where ] ) ) {
				$parts[] = $findings[ $where ][ $found[ $where ] ] ?? $unusable[ $where ];
			}
		}
		/* translators: %s: what was found at each place, one sentence per place. */
		return AB_MCP_Guidance::with_cause( sprintf( __( 'There is no protected store, so nothing is exported, imported or taken over. %s What you can do: in the file manager of your hosting, create a folder named ab-mcp-store next to the folder WordPress is in (not inside it) and give it write permission. If the server has no place that visitors cannot read, block web access to folders whose name begins with ab-mcp-store in the settings of your hosting instead (nginx needs a rule such as location ~ /ab-mcp-store- { deny all; }). Then try again.', 'alphabridge-mcp' ), implode( ' ', $parts ) ), 'store' );
	}

	/**
	 * The record of the proof as it is in the table (never from the option
	 * cache of this request, which another request may have changed since):
	 * its raw value, for the condition of swap(), and the value.
	 *
	 * @return array{raw:string|null,rec:mixed}
	 */
	private static function stored() {
		global $wpdb;
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", self::OPTION_PROOF ) );
		return array(
			'raw' => null === $raw ? null : (string) $raw,
			'rec' => null === $raw ? null : maybe_unserialize( (string) $raw ),
		);
	}

	/**
	 * What a stored record says for an id: its version, the place bound (in
	 * use), and for each place the youngest success (when its check began
	 * and ended) and the youngest failure (when it ended, why). A record of
	 * another id binds and proves nothing, but keeps its version.
	 *
	 * @param mixed  $rec The stored value.
	 * @param string $id  Id.
	 * @return array{rev:int,bound:string|null,seen:array<string,array{ok:array|null,fail:array|null}>}
	 */
	private static function state( $rec, $id ) {
		$out = array(
			'rev'   => ( is_array( $rec ) && isset( $rec['rev'] ) ) ? max( 0, (int) $rec['rev'] ) : 0,
			'bound' => null,
			'seen'  => array(
				'outside' => array(
					'ok'   => null,
					'fail' => null,
				),
				'uploads' => array(
					'ok'   => null,
					'fail' => null,
				),
			),
		);
		if ( ! is_array( $rec ) || ! isset( $rec['id'] ) || '' === (string) $id || $id !== $rec['id'] ) {
			return $out;
		}
		$out['bound'] = ( isset( $rec['bound'] ) && in_array( $rec['bound'], array( 'outside', 'uploads' ), true ) ) ? $rec['bound'] : null;
		foreach ( array_keys( $out['seen'] ) as $where ) {
			$at = ( isset( $rec['seen'][ $where ] ) && is_array( $rec['seen'][ $where ] ) ) ? $rec['seen'][ $where ] : array();
			if ( isset( $at['ok']['start'], $at['ok']['end'] ) ) {
				$out['seen'][ $where ]['ok'] = array(
					'start'  => (float) $at['ok']['start'],
					'end'    => (float) $at['ok']['end'],
					'detail' => isset( $at['ok']['detail'] ) && is_array( $at['ok']['detail'] ) ? $at['ok']['detail'] : array(),
				);
			}
			if ( isset( $at['fail']['end'] ) ) {
				$out['seen'][ $where ]['fail'] = array(
					'end'    => (float) $at['fail']['end'],
					'reason' => isset( $at['fail']['reason'] ) ? (string) $at['fail']['reason'] : 'served',
					'detail' => isset( $at['fail']['detail'] ) && is_array( $at['fail']['detail'] ) ? $at['fail']['detail'] : array(),
				);
			}
		}
		return $out;
	}

	/**
	 * Store a version of the record without a condition: only for a
	 * revocation (revoke()), which may displace every older success.
	 *
	 * @param array $next The version.
	 * @return bool
	 */
	private static function overwrite( array $next ) {
		global $wpdb;
		$value = serialize( $next ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- as update_option() stores an array.
		$done  = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s", $value, self::OPTION_PROOF ) );
		if ( 1 !== $done ) {
			$done = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, %s )", self::OPTION_PROOF, $value, self::no_autoload() ) );
		}
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( self::OPTION_PROOF, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
		return 1 === $done;
	}

	/**
	 * Replace the stored record by a new version, only where it is still the
	 * raw value read (a conditional UPDATE by its bytes; INSERT IGNORE where
	 * there was no row): exactly one row changed, or nothing was written.
	 *
	 * @param string|null $raw  The stored value read (null: no row).
	 * @param array       $next The new version.
	 * @return bool
	 */
	private static function swap( $raw, array $next ) {
		global $wpdb;
		$value = serialize( $next ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- as update_option() stores an array.
		if ( null === $raw ) {
			$done = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, %s )", self::OPTION_PROOF, $value, self::no_autoload() ) );
		} else {
			$done = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND CAST( option_value AS BINARY ) = CAST( %s AS BINARY )", $value, self::OPTION_PROOF, $raw ) );
		}
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( self::OPTION_PROOF, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
		return 1 === $done;
	}

	/**
	 * The entries of an area of this installation whose sidecars are whole,
	 * oldest first. $whole says how the area was read: null where it could
	 * not be listed (no plain folder, or a listing that failed or is not of
	 * the form of its row), false where a sidecar of it cannot be read, true
	 * where it was read whole.
	 *
	 * Under a deadline (R12 of Z8b branch 5) the way, the listing, its form
	 * and each sidecar only while it is not over; once it is, whole is null
	 * and the caller passes the stop on (AB_MCP_Sync_Deadline::stop()). The
	 * sort of what was read is one call (a named limit of the deadline).
	 *
	 * @param string     $root     Folder.
	 * @param string     $id       Id.
	 * @param string     $area     Area.
	 * @param bool|null  $whole    Set: how the area was read.
	 * @param mixed|null $deadline Null, or a deadline of AB_MCP_Sync_Deadline::at().
	 * @return array[]
	 */
	private static function entries( $root, $id, $area, &$whole = null, $deadline = null ) {
		// Read whole: a plain folder, its listing in the form of its row of
		// AB_MCP_Store_Inputs::TABLE, and no sidecar of it that cannot be
		// read; a budget counts only an area read whole (stock(), open();
		// Behebung 4: a listing that failed was an empty one).
		$out   = array();
		$whole = null;
		$dir   = self::way( $root, array( $area ), $deadline );
		$names = null === $dir || true !== AB_MCP_Sync_Deadline::left( $deadline ) ? null : AB_MCP_Store_Inputs::read( 'budget.listing', self::calls()->scandir( $dir ), $deadline );
		if ( null === $names ) {
			return array();
		}
		$whole = true;
		foreach ( $names as $file ) {
			if ( true !== AB_MCP_Sync_Deadline::left( $deadline ) ) {
				$whole = null;
				return array();
			}
			if ( ! preg_match( '/^([0-9a-f]{40})\.json\z/', $file, $m ) ) {
				continue;
			}
			$plain = self::plain( $dir . '/' . $file, 'file', $deadline );
			if ( is_wp_error( $plain ) ) {
				$whole = null;
				return array();
			}
			$state = $plain ? self::sidecar( $dir . '/' . $file, $area, $deadline ) : array( 'unknown', null );
			if ( null !== AB_MCP_Sync_Deadline::stop( $deadline ) ) {
				$whole = null;
				return array();
			}
			if ( 'unknown' === $state[0] ) {
				$whole = false;
			} elseif ( 'own' === $state[0] && self::group_name( $area, $state[1]['gid'], $id ) === $m[1] ) {
				$out[] = $state[1];
			}
		}
		if ( true !== AB_MCP_Sync_Deadline::left( $deadline ) ) {
			$whole = null;
			return array();
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return $a['created'] <=> $b['created'];
			}
		);
		return $out;
	}

	/**
	 * The clean-up of one folder, under its lock (cleanup(), open()). Every
	 * removal goes through delete_path() (Z37): what an open mark names stays.
	 * Groups the retention lets go (kept()), sidecars this store did not write
	 * after a day where the retention lets their group go, the own temp files
	 * of writes that were cut off (tmp/, the prefix, older than TMP_AGE; never
	 * a file by its ending), closed marks a day after they closed. What an
	 * input of the decision does not say stays and counts as unknown: a
	 * sidecar that cannot be read or is no plain file, a group whose inputs
	 * are not known (kept() null), a folder without its sidecar, an area
	 * whose listing failed or that is no plain folder (Behebung 3 of Z8b
	 * branch 3).
	 *
	 * @param string $root Folder.
	 * @param string $id   Id.
	 * @param int    $now  Time.
	 * @return array{removed:int,kept:int,unknown:int}
	 */
	private static function sweep( $root, $id, $now ) {
		// The inputs of the retention decision, each whole or null
		// (RETENTION_INPUTS; Behebung 3 of Z8b branch 3).
		$in      = self::inputs( $now );
		$now     = $in['now'];
		$removed = 0;
		$kept    = 0;
		$unknown = 0;
		$calls   = self::calls();
		foreach ( self::AREAS as $area ) {
			$dir = self::way( $root, array( $area ) );
			if ( null === $dir ) {
				// No plain folder of the area: where something else lies in
				// its place (a link, a file), what it holds is not read and
				// counts as unknown; where nothing lies there, it holds no
				// group (Behebung 3).
				if ( false !== $calls->lstat( $root . '/' . $area ) ) {
					++$unknown;
				}
				continue;
			}
			$names = $calls->scandir( $dir );
			if ( false === $names ) {
				// The listing of the area failed: none of its groups is
				// decided, and the clean-up counts it (Behebung 3).
				++$unknown;
				continue;
			}
			foreach ( $names as $file ) {
				$path = $dir . '/' . $file;
				if ( preg_match( '/^([0-9a-f]{40})\.json\z/', $file, $m ) && self::plain( $path, 'file' ) ) {
					$state = self::sidecar( $path, $area );
					if ( 'unknown' === $state[0] ) {
						// It cannot be read, or is no sidecar of the table:
						// nothing says whose it is or how long it is kept, so
						// its group stays, and the clean-up counts it (A1).
						++$unknown;
						continue;
					}
					$entry = $state[1];
					if ( 'other' === $state[0] || self::group_name( $area, $entry['gid'], $id ) !== $m[1] ) {
						// Read whole and of the format, but another area's or
						// another installation's: after a day, and only where
						// the retention lets its group go, asked with the time
						// the entry names and with each area that is known of
						// it, the one it names and the one it lies in.
						$named = self::kept( array( 'entry' => $entry ) + $in );
						$lies  = self::kept( array( 'entry' => array( 'area' => $area ) + $entry ) + $in );
						if ( null === $named || null === $lies ) {
							++$unknown;
							continue;
						}
						// Its time as lstat() gives it, in the form of its row
						// of AB_MCP_Store_Inputs::TABLE (Behebung 4).
						$at = AB_MCP_Store_Inputs::read( 'file.mtime', AB_MCP_Shape::field( $calls->lstat( $path ), 'mtime' ) );
						if ( false === $named && false === $lies && null !== $now && ( null === $at || ( ( $now - $at ) >= 86400 && self::unswept( $root, $area, $m[1] ) > 0 ) ) ) {
							++$unknown;
						}
						continue;
					}
					$keep = self::kept( array( 'entry' => $entry ) + $in );
					if ( null === $keep ) {
						// An input this group needs is not known: it stays,
						// and the clean-up counts it (Behebung 3).
						++$unknown;
						continue;
					}
					if ( true === $keep ) {
						if ( $entry['run_id'] > 0 && is_int( $in['keep'][ $area ] ) && ( $now - $entry['created'] ) >= $in['keep'][ $area ] ) {
							++$kept;
						}
						continue;
					}
					$left     = self::unswept( $root, $area, $m[1] );
					$removed += -1 === $left ? 1 : 0;
					$unknown += $left > 0 ? 1 : 0;
				} elseif ( preg_match( '/^[0-9a-f]{40}\.json\z/', $file ) ) {
					// The name of a sidecar on what is no plain file (a link,
					// a folder): it is not read, so nothing says whose its
					// group is; the group stays, and the clean-up counts it
					// (Behebung 3).
					++$unknown;
				} elseif ( preg_match( '/^[0-9a-f]{40}\z/', $file ) && ! in_array( $file . '.json', $names, true ) && self::plain( $path, 'dir' ) ) {
					// A folder without its sidecar, absent by the listing of
					// the area: nothing says whose it is or how long its
					// retention keeps it (a backup of a run kept may lie in
					// it), so it stays and the clean-up counts it (Behebung 3:
					// before, it went after a day, past kept()).
					++$unknown;
				}
			}
		}
		// The temp files of writes that were cut off: own ones only, by
		// delete_path()'s rule (tmp/, the prefix, older than TMP_AGE).
		$tmp   = self::way( $root, array( self::TMP ) );
		$temps = null === $tmp ? false : self::calls()->scandir( $tmp );
		foreach ( false === $temps ? array() : $temps as $file ) {
			// Not what this request made and still uses (a building folder of
			// build_dir() while a unit is built in it; Z8b branch 4, D4): its
			// request removes it.
			if ( 0 === strpos( $file, self::TMP_PREFIX ) && ! isset( self::$noted[ $tmp . '/' . $file ] ) ) {
				self::delete_path( $root, $tmp . '/' . $file );
			}
		}
		// Marks closed for a day, and a folder of a mark that holds none (a
		// request that died before it wrote it) after a day; none while the
		// time of the clean-up is not known.
		$marks = null === $now ? null : self::way( $root, array( self::MARKS ) );
		$mids  = null === $marks ? false : self::calls()->scandir( $marks );
		foreach ( false === $mids ? array() : $mids as $mid ) {
			if ( ! preg_match( '/^[0-9a-f]{32}\z/', $mid ) ) {
				continue;
			}
			$mark = self::read_mark( $root, $mid );
			$at   = null === $mark ? AB_MCP_Store_Inputs::read( 'file.mtime', AB_MCP_Shape::field( self::calls()->lstat( $marks . '/' . $mid ), 'mtime' ) ) : null;
			// The time a mark closed only as it holds it, a whole number
			// above 0 (Behebung 2: never made up).
			$old  = is_array( $mark ) ? ( 'closed' === $mark['state'] && $mark['closed'] > 0 && ( $now - $mark['closed'] ) >= self::KEEP['marks'] ) : ( null !== $at && ( $now - $at ) >= self::KEEP['marks'] );
			if ( $old ) {
				self::delete_path( $root, $marks . '/' . $mid );
			}
		}
		return array(
			'removed' => $removed,
			'kept'    => $kept,
			'unknown' => $unknown,
		);
	}

	/**
	 * Remove a group the retention lets go (sweep()), and say how it went:
	 * -1 removed; 1 kept because a mark cannot be read (guard() as
	 * delete_path() read it: nothing in stage, backups and marks goes, the
	 * clean-up counts it as unknown; Behebung 4, B1, and 5, B4); 0 kept
	 * otherwise (an open mark names a tree of it, or
	 * a removal that failed: delete_path() keeps what it cannot remove).
	 *
	 * @param string $root Folder.
	 * @param string $area Area.
	 * @param string $name Name of the group on disk.
	 * @return int
	 */
	private static function unswept( $root, $area, $name ) {
		// The reason of the refusal as delete_path() read it, kept until it
		// is counted (Behebung 5, B4: a second read of the marks could
		// succeed where the first failed).
		if ( self::delete_group( $root, $area, $name, $unread ) ) {
			return -1;
		}
		return in_array( $area, self::TREE_AREAS, true ) && true === $unread ? 1 : 0;
	}

	/**
	 * Whether a temp file is younger than TMP_AGE, or its age is not known:
	 * its time in the form of its row (file.mtime) and the one checked clock
	 * of the plugin, AB_MCP_Sync_Run::now() (period.clock; Behebung 5, B1:
	 * time() was read here directly). Either not known: young, it stays.
	 *
	 * @param int|null $mtime The time of the file, as read.
	 * @return bool
	 */
	private static function young( $mtime ) {
		if ( null === $mtime ) {
			return true;
		}
		require_once __DIR__ . '/sync/class-sync-run.php';
		$now = AB_MCP_Sync_Run::now();
		return null === $now || ( $now - $mtime ) < self::TMP_AGE;
	}

	/**
	 * A folder below a folder of the store, or null where the way there is
	 * not plain: the folder of the store and every step below it a real
	 * folder (lstat(): no link), and the end, resolved, under the folder of
	 * the store by device and inode (holds()). Every read, write and removal
	 * goes through it.
	 *
	 * Under a deadline (R12 of Z8b branch 5) each step only while it is not
	 * over; once it is, null, and the caller passes the stop on
	 * (AB_MCP_Sync_Deadline::stop()).
	 *
	 * @param string     $root     Folder of the store.
	 * @param string[]   $parts    Steps below it.
	 * @param mixed|null $deadline Null, or a deadline of AB_MCP_Sync_Deadline::at().
	 * @return string|null
	 */
	private static function way( $root, array $parts, $deadline = null ) {
		$path = $root;
		if ( true !== AB_MCP_Sync_Deadline::left( $deadline ) ) {
			return null;
		}
		$plain = self::plain( $path, 'dir', $deadline );
		if ( true !== $plain ) {
			return null;
		}
		foreach ( $parts as $part ) {
			$path .= '/' . $part;
			if ( true !== AB_MCP_Sync_Deadline::left( $deadline ) ) {
				return null;
			}
			$plain = self::plain( $path, 'dir', $deadline );
			if ( true !== $plain ) {
				return null;
			}
		}
		return self::holds( $root, $path, $deadline ) ? $path : null;
	}

	/**
	 * Whether a path is a real folder or file (lstat(): a link is neither).
	 * Its lstat() through the helper of the steps (R12b of Z8b branch 5):
	 * under a deadline that is over its stop is the answer (a WP_Error),
	 * never «not plain»; the caller passes it on. Without a deadline (null)
	 * as before.
	 *
	 * @param string     $path     Path.
	 * @param string     $type     'dir' or 'file'.
	 * @param mixed|null $deadline Null, or a deadline of AB_MCP_Sync_Deadline::at().
	 * @return bool|WP_Error
	 */
	private static function plain( $path, $type, $deadline = null ) {
		$stat = @AB_MCP_Sync_Step::lstat( $deadline, $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( is_wp_error( $stat ) ) {
			return $stat;
		}
		if ( false === $stat ) {
			return false;
		}
		return ( 'dir' === $type ? 0040000 : 0100000 ) === ( $stat['mode'] & 0170000 );
	}

	/**
	 * A group of an area with every step of the way to it plain: its sidecar,
	 * its folder and its entry, or the refusal.
	 *
	 * Under a deadline (R12 of Z8b branch 5) each step only while it is not
	 * over, and its stop is the answer, never a link or a group not there.
	 *
	 * @param string     $root     Folder of the store.
	 * @param string     $area     Area.
	 * @param string     $name     Name of the group on disk.
	 * @param string     $gid      Group.
	 * @param mixed|null $deadline Null, or a deadline of AB_MCP_Sync_Deadline::at().
	 * @return array{0:string,1:string,2:array}|WP_Error
	 */
	private static function group( $root, $area, $name, $gid, $deadline = null ) {
		$area_dir = self::way( $root, array( $area ), $deadline );
		if ( null === $area_dir ) {
			return self::stopped_or( $deadline, self::unsafe() );
		}
		$side  = $area_dir . '/' . $name . '.json';
		$entry = null;
		if ( true === AB_MCP_Sync_Deadline::left( $deadline ) ) {
			$plain = self::plain( $side, 'file', $deadline );
			if ( is_wp_error( $plain ) ) {
				return $plain;
			}
			if ( $plain ) {
				$entry = self::read_entry( $side, $area, $deadline );
			}
		}
		if ( null === $entry || $gid !== $entry['gid'] ) {
			return self::stopped_or( $deadline, self::no_group() );
		}
		$dir = self::way( $root, array( $area, $name ), $deadline );
		if ( null === $dir && null !== AB_MCP_Sync_Deadline::stop( $deadline ) ) {
			return AB_MCP_Sync_Deadline::stop( $deadline );
		}
		if ( null === $dir ) {
			// The step after the way through the helper of the steps (R12b, A3).
			$there = @AB_MCP_Sync_Step::lstat( $deadline, $area_dir . '/' . $name ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( is_wp_error( $there ) ) {
				return $there;
			}
			return false !== $there ? self::unsafe() : self::no_group();
		}
		return array( $side, $dir, $entry );
	}

	/**
	 * The raw bytes the files of a group hold: of a gzip file the size its
	 * trailer names (ISIZE: exact below 4 GiB, and a file holds at most
	 * FILE_MAX), of another file its size. Null where they cannot all be
	 * counted: the folder not listed, a size or a trailer not read, each in
	 * the form of its row of AB_MCP_Store_Inputs::TABLE (Behebung 4: a
	 * listing that failed was no file, a size that failed 0).
	 *
	 * @param string $dir Folder of the group.
	 * @return int|null
	 */
	private static function held( $dir ) {
		$calls = self::calls();
		$names = AB_MCP_Store_Inputs::read( 'budget.held_names', $calls->scandir( $dir ) );
		if ( null === $names ) {
			return null;
		}
		$sum = 0;
		foreach ( $names as $file ) {
			$path = $dir . '/' . $file;
			if ( ! self::valid_name( $file ) || ! self::plain( $path, 'file' ) ) {
				continue;
			}
			$size = AB_MCP_Store_Inputs::read( 'budget.file_size', AB_MCP_Shape::field( $calls->lstat( $path ), 'size' ) );
			$raw  = null === $size ? null : self::raw_size( $path, $size );
			if ( null === $raw ) {
				return null;
			}
			$sum += $raw;
		}
		return $sum;
	}

	/**
	 * The raw bytes of one file of a group: of a gzip file the size its
	 * trailer names, of another file its size; null where the file cannot be
	 * opened or its trailer read.
	 *
	 * @param string $path Path.
	 * @param int    $size Its size on disk.
	 * @return int|null
	 */
	private static function raw_size( $path, $size ) {
		$handle = @fopen( $path, 'rb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( false === $handle ) {
			return null;
		}
		$raw = $size;
		if ( $size >= 18 && "\x1f\x8b" === fread( $handle, 2 ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			$tail = 0 === fseek( $handle, -4, SEEK_END ) ? fread( $handle, 4 ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			$isize = is_string( $tail ) && 4 === strlen( $tail ) ? unpack( 'V', $tail ) : false;
			$raw   = AB_MCP_Store_Inputs::read( 'budget.file_size', AB_MCP_Shape::field( $isize, 1 ) );
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return $raw;
	}

	/**
	 * The refusal where the clock of the plugin gives no time.
	 *
	 * @return WP_Error
	 */
	private static function clock_unknown() {
		return new WP_Error( 'ab_mcp_store_clock', __( 'The clock of the plugin gives no time (a whole number of seconds), so no group of the protected store was made. Try again; if it keeps failing, check the code that sets the clock of AB_MCP_Sync_Run.', 'alphabridge-mcp' ) );
	}

	/**
	 * The refusal where the files of a group cannot all be counted.
	 *
	 * @return WP_Error
	 */
	private static function used_unknown() {
		return new WP_Error( 'ab_mcp_store_used_unknown', __( 'The files the group holds in the protected store could not all be counted (its folder could not be listed, or the size of a file in it could not be read), so what it holds is not known and nothing was written. What you can do: in the file manager of your hosting, give the protected folder (ab-mcp-store) and everything in it read and write permission. Then try again.', 'alphabridge-mcp' ) );
	}

	/** @return WP_Error */
	private static function unsafe() {
		return new WP_Error( 'ab_mcp_store_link', 'A folder or file of the protected store is a link, or lies outside the store, so nothing there is read, written or removed. What you can do: in the file manager of your hosting, remove the link from the protected folder (ab-mcp-store). Then try again.' );
	}

	/**
	 * Read a sidecar: the entry of a group, or null (also under a deadline
	 * that is over, sidecar()).
	 *
	 * @param string     $side     File.
	 * @param string     $area     Area it must belong to.
	 * @param mixed|null $deadline Null, or a deadline of AB_MCP_Sync_Deadline::at().
	 * @return array|null
	 */
	private static function read_entry( $side, $area, $deadline = null ) {
		$state = self::sidecar( $side, $area, $deadline );
		return 'own' === $state[0] ? $state[1] : null;
	}

	/**
	 * A sidecar read through the seam, by what can be said of it (Behebung 1
	 * and 2, A1): 'own' (an entry of its area, every field of its row of
	 * SIDECAR there and in its range), 'other' (such an entry, but of another
	 * area of the store, named by itself), or 'unknown' (it cannot be read,
	 * is a link or too large, is no JSON, or a field of its row is missing,
	 * null, of another type or outside its range: whole()). The entry is the
	 * fields of its row as the file holds them: no field is made up, and what
	 * cannot be said keeps its group. Whether an 'own' entry is this
	 * installation's is sweep()'s question (group_name()). A sidecar that is
	 * not there is not read here: sweep() reads only what its area lists.
	 *
	 * Under a deadline (R12 of Z8b branch 5) the file is read, and its JSON
	 * read in its form and checked field by field, only while the deadline
	 * is not over; once it is, the sidecar is 'unknown' and the caller
	 * passes the stop on (AB_MCP_Sync_Deadline::stop()). The file is read
	 * with the same deadline (the composed seam, R12b): where its stop comes
	 * back, 'unknown' at once, before its form is read.
	 *
	 * @param string     $side     File.
	 * @param string     $area     Area it lies in.
	 * @param mixed|null $deadline Null, or a deadline of AB_MCP_Sync_Deadline::at().
	 * @return array{0:string,1:array|null}
	 */
	private static function sidecar( $side, $area, $deadline = null ) {
		$left = AB_MCP_Sync_Deadline::left( $deadline );
		if ( true !== $left ) {
			return array( 'unknown', null );
		}
		$raw = self::calls()->read( $side, 4096, $deadline );
		if ( is_wp_error( $raw ) ) {
			return array( 'unknown', null );
		}
		$e = AB_MCP_Store_Inputs::read( 'sidecar.json', $raw, $deadline );
		if ( null !== AB_MCP_Sync_Deadline::stop( $deadline ) || ! self::whole( $e ) ) {
			return array( 'unknown', null );
		}
		return array( $area === $e['area'] ? 'own' : 'other', array_intersect_key( $e, self::SIDECAR[ $e['area'] ] ) );
	}

	/**
	 * Whether an entry holds the fields of its area's row of SIDECAR, each of
	 * its type and in its range (Behebung 2, A1): false where the area is not
	 * one of the table, or a field is missing, null, of another type or
	 * outside its range.
	 *
	 * @param mixed         $e    Entry.
	 * @param string[]|null $only Only these fields of the row (kept(): what it
	 *                            decides by); null: every field.
	 * @return bool
	 */
	private static function whole( $e, $only = null ) {
		if ( ! is_array( $e ) || ! isset( $e['area'] ) || ! is_string( $e['area'] ) || ! isset( self::SIDECAR[ $e['area'] ] ) ) {
			return false;
		}
		foreach ( self::SIDECAR[ $e['area'] ] as $field => $type ) {
			if ( null !== $only && ! in_array( $field, $only, true ) ) {
				continue;
			}
			if ( ! array_key_exists( $field, $e ) || ! self::in_range( $e[ $field ], $type, $e['area'] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether a value is of a type of SIDECAR and in its range.
	 *
	 * @param mixed  $value Value.
	 * @param string $type  Type.
	 * @param string $area  Area of the row.
	 * @return bool
	 */
	private static function in_range( $value, $type, $area ) {
		if ( 'area' === $type ) {
			return $area === $value;
		}
		// Each type its row of AB_MCP_Store_Inputs::TABLE (Behebung 4); the
		// value as it is, so none is changed on its way into an entry.
		$read = AB_MCP_Store_Inputs::read( 'sidecar.' . $type, $value );
		return null !== $read && $read === $value;
	}

	/**
	 * The refusal of a run the table SIDECAR does not hold for the area of a
	 * group (open(), bind()).
	 *
	 * @return WP_Error
	 */
	private static function bad_run() {
		return new WP_Error( 'ab_mcp_store_run', __( 'The run of a group of the protected store is a whole number: 1 or more for the run it belongs to, or 0 for none, which only groups of out, in and reports may have; a group of backups or stage always belongs to its run. Nothing was written. Pass such a run_id.', 'alphabridge-mcp' ) );
	}

	/**
	 * The binding of a group as a sidecar keeps it: a text, or '' for none.
	 *
	 * @param mixed $binding Value.
	 * @return string
	 */
	private static function binding( $binding ) {
		return is_string( $binding ) ? $binding : '';
	}

	/**
	 * Write a sidecar (write_file(): through a temp file of tmp/ renamed into
	 * place).
	 *
	 * @param string $root  Folder of the store.
	 * @param string $side  File.
	 * @param array  $entry Entry.
	 * @return true|WP_Error
	 */
	private static function write_entry( $root, $side, array $entry ) {
		return self::write_file( $root, $side, (string) json_encode( $entry, JSON_UNESCAPED_SLASHES ) );
	}

	/**
	 * The name of a group on disk: derived from its area, its id and the id
	 * of the installation, so the id of a group names no path.
	 *
	 * @param string $area Area.
	 * @param string $gid  Group.
	 * @param string $id   Installation.
	 * @return string 40 hex.
	 */
	private static function group_name( $area, $gid, $id ) {
		return AB_MCP_Payload_File::name( 'group|' . $area . '|' . $gid, $id, '' );
	}

	/**
	 * @param mixed $area Area.
	 * @return WP_Error|null
	 */
	private static function bad_area( $area ) {
		return in_array( $area, self::AREAS, true ) ? null : new WP_Error( 'ab_mcp_store_area', __( 'The protected store has the areas out, in, reports, base, backups and stage. Use one of them.', 'alphabridge-mcp' ) );
	}

	/**
	 * @param mixed $area Area.
	 * @param mixed $gid  Group.
	 * @param mixed $name File name.
	 * @return WP_Error|null
	 */
	private static function bad_ref( $area, $gid, $name ) {
		$bad = self::bad_area( $area );
		if ( null !== $bad ) {
			return $bad;
		}
		if ( ! is_string( $gid ) || ! preg_match( '/^[0-9a-f]{32}\z/', $gid ) ) {
			return new WP_Error( 'ab_mcp_store_group', 'A group of the protected store is named by the 32 hex characters open() returned. Pass that id.' );
		}
		if ( ! self::valid_name( $name ) ) {
			return new WP_Error( 'ab_mcp_store_name', 'A file of the protected store is named with up to 64 of a-z, 0-9, ".", "_" and "-", starting with a letter or a digit, not ending in .tmp. Use such a name.' );
		}
		return null;
	}

	/**
	 * @param mixed $name File name.
	 * @return bool
	 */
	private static function valid_name( $name ) {
		return is_string( $name ) && preg_match( '/^[a-z0-9][a-z0-9._-]{0,63}\z/', $name ) && false === strpos( $name, '..' ) && '.tmp' !== substr( $name, -4 );
	}

	/**
	 * The refusal of a group that group() does not give (Z8b branch 5, K4d):
	 * one reason for all of it, because the store does not tell them apart
	 * here. The group was never opened here, it was removed, or it is still
	 * there and its sidecar or its folder is missing or does not read. The
	 * text claims none of them and names the way for each. It may pass: a
	 * later call may read the group.
	 *
	 * @return WP_Error
	 */
	private static function no_group() {
		return new WP_Error( 'ab_mcp_store_no_group', __( 'The group could not be read in the protected store, and the store does not tell which of these is why. It is not there: it was never opened here (a group belongs to the area it was opened in), or it was removed. Or it is still there, but its entry (its sidecar) is missing, is no plain file, cannot be read, is not of its form or names another group, or its folder is missing or cannot be reached. Where it is gone, open a new one with open(). Where it should still be there, try again. If it keeps failing, give the protected folder (ab-mcp-store) and everything in it read and write permission in the file manager of your hosting.', 'alphabridge-mcp' ) );
	}

	/**
	 * Plan the daily clean-up where it is not planned. Also for the sealed
	 * password of the copy, which goes with it (AB_MCP_Sync_Pickup::settle_board()).
	 */
	public static function schedule() {
		if ( function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_event' ) && ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 3600, 'daily', self::CRON );
		}
	}

	/* ------------------------------------------------------------- the id */

	/**
	 * @param string $id Id.
	 * @return bool
	 */
	private static function valid_id( $id ) {
		return is_string( $id ) && (bool) preg_match( '/^[0-9a-f]{32}\z/', $id );
	}

	/** @return string A new id. */
	private static function new_id() {
		return bin2hex( AB_MCP_Payload_File::random_bytes( 16 ) );
	}

	/**
	 * The stored id as it is in the table, past every cache; null without a row.
	 *
	 * @return string|null
	 */
	private static function read_id() {
		global $wpdb;
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", self::OPTION_ID ) );
		return null === $value ? null : (string) $value;
	}

	/**
	 * Store an id where there is none: INSERT IGNORE, so of two first
	 * requests the second keeps the first one's.
	 *
	 * @param string $id Id.
	 */
	private static function insert_id( $id ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, %s )", self::OPTION_ID, $id, self::no_autoload() ) );
		self::forget_cached_id();
	}

	/**
	 * Replace an id by a new one, only where the row still holds it (so of two
	 * requests that replace it, one does).
	 *
	 * @param string $old The id found.
	 */
	private static function replace_id( $old ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND CAST( option_value AS BINARY ) = %s", self::new_id(), self::OPTION_ID, $old ) );
		self::forget_cached_id();
	}

	/**
	 * The autoload value of a row that is not loaded with every request:
	 * 'off' since WordPress 6.6, 'no' before.
	 *
	 * @return string
	 */
	private static function no_autoload() {
		return function_exists( 'wp_autoload_values_to_autoload' ) ? 'off' : 'no';
	}

	/**
	 * The option cache of WordPress no longer holds the id.
	 */
	private static function forget_cached_id() {
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( self::OPTION_ID, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
	}
}
