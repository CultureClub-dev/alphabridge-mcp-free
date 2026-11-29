<?php
/**
 * The swap of a unit of code on the production site (Z8b branch 5; plan E5,
 * E6, E9, 3.1 Z3 to Z16, Z20a, as Variante b keeps them, 15.23): the one
 * mechanics that puts a staged plugin or theme in the place of the one this
 * site runs.
 *
 * WHAT RUNS (active_plugins(), theme(), runs(); plan E8, 3.1 Z24): whether
 * code of a unit runs on this site is read fresh from the rows of the
 * options (active_plugins; stylesheet and template), past every cache and
 * every filter, in the form of their rows of AB_MCP_Store_Inputs::TABLE
 * (site.active_plugins, site.theme). A row that cannot be read, or holds
 * another form, is not known: never «does not run» (a swap of running code
 * takes its release, AB_MCP_Sync_Code_Ops::run()).
 *
 * BEFORE THE FIRST MUTATION (prepare(); plan E5 1 to 5, 3.1 Z3, Z4, Z10 to
 * Z12, Z14; Z24 again under the lock): every check of a swap, in the order
 * of E5, in the one call of the swap and under its lock: the lock for
 * changes of the code (AB_MCP_Change_Lock); the release of its code
 * (AB_MCP_Sync_Code_Ops::released(), the one rule of Z24); the test
 * requests switched on and the time left; OPcache for a
 * PHP file of running code (invalidate()); the test requests before (home
 * page, MCP endpoint, admin-post.php reached); the time kept for the swap
 * (twice the test requests before and a reserve, a margin kept as it was
 * built, 15.23 «zu 5»); then the live unit hashed
 * whole against its base (or, for a unit made new, its place empty), the
 * stage against the signed manifest, the version (never down), AlphaBridge
 * itself (strictly, AB_MCP_Own_Files::own_state()), one device for the
 * stage and the place of the unit, and the row of the lock for changes.
 * prepare() swaps no file and writes over no file of the live unit; it
 * takes the lock, may take a PHP file out of OPcache and sends the test
 * requests. A refusal gives the lock back. What it answers holds within
 * this call and under this lock only; it says nothing of what the site is
 * afterwards.
 *
 * THE SWAP (run(); plan E5 6 to 11 as Variante b keeps them): in the same
 * call, under the same lock, after prepare(): the place of the old version
 * in the backups of the run (plan_of()); whether its code runs, read
 * again right before the first write against what prepare() read
 * (as_prepared(), Z24 after option C: changed or not known, nothing is
 * swapped, accept or not); rename_marked(), the one
 * function that renames in the swap (Z15, Z16): the journal of the step, the
 * mark and its instruction, the note of the replacement
 * (AB_MCP_Update_Log::mark_replaced()) last, each read back, then the
 * target into the backup (the whole old folder) and the stage into the
 * target, each only to a place that is free; OPcache for each PHP file
 * at the target (invalidate(), Z13); and
 * close() (Z20a): the mark closes only on the new version proved at the
 * target and the old one whole in the backup, then the file undo points of
 * the unit go. The files of its pair take their new bases, the step is
 * done. The swap sends no test request after it and swaps nothing back by
 * itself (Variante b): its answer names the way back of the run, the target,
 * the backup and the commands of the way by hand, and, once its end is
 * recorded, what its last check of the unit could not see (G-5-13).
 *
 * THE WAY BACK (back(), restore(); plan Z22, Z20b, N12; part E): reached
 * only through the one entrance AB_MCP_Sync_Code_Ops::back(), which the
 * core asks through its place (AB_MCP_Sync_Revert::code()). It reads the
 * journal of the swap in the form of its row step.swap and moves only on
 * what it proves in its call, under the lock for changes and after the
 * rights of the unit: the target empty or the new version the swap left
 * there, and the old one whole in the backup. The new version goes into a
 * group of its own in the backups of the run of the way back (its place
 * taken before the step begins, so a refusal of the store leaves it
 * planned), the old one to the target, each rename only to a place that is
 * free; the old version at the target already moves nothing. The step
 * is done only where close() with kept proves the old version at the
 * target; the pair of the unit becomes unclear. Anything not proved leaves the unit as it
 * is, and the answer names what failed, target and backup (option B).
 * Only then, and only with accept of the way back, a plugin that ran when
 * the swap began is activated again through AB_MCP_Activation_Guard::
 * plugin() (Z25); without accept it stays inactive, named with the way,
 * and the preview says which (on_again(), Z43). A switch of the theme is
 * not put back (G-5-15); the step names a theme it reads as not running,
 * with the way (part F, section 2). Way (a) (closed_checked()): a person
 * closes a run whose swap step, or a step of its way back, was left begun
 * only where, read under the lock for changes, the target holds the new
 * version and the backup the old one whole, or the target the old one;
 * the mark closes. Else the refusal, before the run writes anything.
 *
 * OPCACHE (invalidate(), Z13): the one wrapper of
 * AB_MCP_Own_Files::invalidate_opcache() in the swap; only invalidated or
 * not_active let it go on, in the form of its row swap.opcache. After the
 * swap and after its way back, for each PHP file that lies at the target
 * then (invalidated(); GRENZEN-CODE.md, G-5-26).
 *
 * THE CALLS TO THE OUTSIDE (plan 8.3, branch 5: rename(), the journal and
 * the mark of the swap, the note of the replacement, OPcache, the test
 * requests before, the file undo points; the rows of the options read; the
 * lock, AlphaBridge's own files and the file system for prepare()) go
 * through AB_MCP_Sync_Code_Swap_Calls, held by the seam of this class; only
 * the tests put another object there. No filter and no option reaches it.
 *
 * Messages are in gettext, in the language of the site; their translations
 * come with text/z8b. Codes stay as the tools name them.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/class-shape.php';
require_once dirname( __DIR__ ) . '/class-store-inputs.php';
require_once dirname( __DIR__ ) . '/class-protected-store.php';
require_once dirname( __DIR__ ) . '/lifecycle/class-change-lock.php';
require_once dirname( __DIR__ ) . '/lifecycle/class-activation-guard.php';
require_once dirname( __DIR__ ) . '/lifecycle/class-own-files.php';
require_once dirname( __DIR__ ) . '/lifecycle/class-php-probe.php';
require_once dirname( __DIR__ ) . '/lifecycle/class-update-guard.php';
require_once __DIR__ . '/class-sync-canon.php';
require_once __DIR__ . '/class-sync-rows.php';
require_once __DIR__ . '/class-sync-env.php';
require_once __DIR__ . '/class-sync-file-manifest.php';
require_once __DIR__ . '/class-sync-pairs.php';
require_once __DIR__ . '/class-sync-code-stage.php';
require_once __DIR__ . '/class-sync-code-ops.php';
require_once __DIR__ . '/class-sync-code-kind.php';
require_once __DIR__ . '/class-sync-run.php';
require_once __DIR__ . '/class-sync-resources.php';
require_once dirname( __DIR__ ) . '/undo/class-undo.php';

/**
 * The calls of the swap to the outside: the real ones.
 */
final class AB_MCP_Sync_Code_Swap_Calls {

	/**
	 * A stored option row as it is now, past every cache and filter.
	 *
	 * @param string $name Option.
	 * @return array|false|null The row (its value as stored); false where there is none; null where it cannot be read.
	 */
	public function option( $name ) {
		return AB_MCP_Sync_Rows::option( (string) $name );
	}

	/**
	 * The lock for changes of the code this site runs (nested where this
	 * request holds it already, as under the lock of a call of the run).
	 *
	 * @return true|WP_Error
	 */
	public function take_lock() {
		return AB_MCP_Change_Lock::take();
	}

	/**
	 * Give the lock for changes back once.
	 *
	 * @return bool Whether it was given back (AB_MCP_Change_Lock::release()).
	 */
	public function release_lock() {
		return AB_MCP_Change_Lock::release();
	}

	/**
	 * Whether the row of the lock for changes is still this request's own, checked
	 * and written anew in an UPDATE, after 0 rows by the row read, right before the
	 * journal of a swap or of its way back begins (AB_MCP_Change_Lock::keep(), Z3).
	 *
	 * @return bool The answer of AB_MCP_Change_Lock::keep(), as it is.
	 */
	public function keep_lock() {
		return AB_MCP_Change_Lock::keep();
	}

	/**
	 * The row of the lock for changes as it is now, on the main site of a
	 * network where the lock lies (AB_MCP_Change_Lock), past every cache.
	 *
	 * @return array|false|null The row, its option_id and value as AB_MCP_Change_Lock::row() reads them; false where there is none; null where it cannot be read.
	 */
	public function lock_row() {
		$switch = function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'is_main_site' ) && ! is_main_site();
		if ( $switch ) {
			switch_to_blog( get_main_site_id() );
		}
		try {
			return AB_MCP_Change_Lock::row();
		} finally {
			if ( $switch ) {
				restore_current_blog();
			}
		}
	}

	/**
	 * Whether the test requests may run on this site.
	 *
	 * @return mixed
	 */
	public function probe_enabled() {
		return AB_MCP_Php_Probe::enabled();
	}

	/**
	 * The test requests to every target, each to its end (no stop at a
	 * fatal error: prepare() asks each target it needs).
	 *
	 * @param array $opts Options of AB_MCP_Php_Probe::run() (until).
	 * @return mixed
	 */
	public function probe( array $opts ) {
		return AB_MCP_Php_Probe::run( array(), false, $opts );
	}

	/**
	 * A file taken out of OPcache (the one call of the swap to it).
	 *
	 * @param string $path File.
	 * @return mixed invalidated, not_active or not_possible.
	 */
	public function opcache( $path ) {
		return AB_MCP_Own_Files::invalidate_opcache( $path );
	}

	/**
	 * Whether a path is AlphaBridge itself, strictly (own, not own, unknown).
	 *
	 * @param string $path Path.
	 * @return bool|null
	 */
	public function own( $path ) {
		return AB_MCP_Own_Files::own_state( $path );
	}

	/**
	 * A path as it is now, past a link.
	 *
	 * @param string $path Path.
	 * @return array|false
	 */
	public function stat( $path ) {
		clearstatcache( true, $path );
		return @stat( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a path not there is answered.
	}

	/**
	 * A path as it is now, a link as a link.
	 *
	 * @param string $path Path.
	 * @return array|false
	 */
	public function lstat( $path ) {
		clearstatcache( true, $path );
		return @lstat( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a path not there is answered.
	}

	/**
	 * The names in a folder.
	 *
	 * @param string $dir Folder.
	 * @return string[]|false
	 */
	public function scandir( $dir ) {
		return @scandir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a folder not read is answered.
	}

	/**
	 * Rename a folder or file (the one call of the swap to rename(), only
	 * through rename_marked()).
	 *
	 * @param string $from The path now.
	 * @param string $to   The path after.
	 * @return bool
	 */
	public function rename( $from, $to ) {
		return @rename( $from, $to ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename -- a rename that fails is answered; a swap renames only on one device.
	}

	/**
	 * Set the rights of a folder or file (only through given_rights()).
	 *
	 * @param string $path Path.
	 * @param int    $mode The rights.
	 * @return bool
	 */
	public function chmod( $path, $mode ) {
		return @chmod( $path, $mode ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- rights not set are answered.
	}

	/**
	 * The note of the replacement of the files of a folder (E5 6): a file
	 * undo point recorded before $since holds a file of the previous version.
	 *
	 * @param string $type  plugin or theme.
	 * @param string $slug  The folder.
	 * @param int    $since When the swap began.
	 */
	public function replaced( $type, $slug, $since ) {
		AB_MCP_Update_Log::mark_replaced( $type, $slug, $since );
	}

	/**
	 * Write a step of the run (its state from the state read, its journal,
	 * its result, its pair).
	 *
	 * @param int    $run_id  Run.
	 * @param int    $seq     Step.
	 * @param array  $set     state, parts, result, pair_id.
	 * @param string $from    The state read.
	 * @param bool   $own_row Write only on this request's own row of the lock
	 *                        for changes, in the same command (Z5; update_step()).
	 * @return true|WP_Error
	 */
	public function journal( $run_id, $seq, array $set, $from, $own_row = false ) {
		return AB_MCP_Sync_Run::update_step( $run_id, $seq, $set, $from, $own_row );
	}

	/**
	 * A step of the run as it is stored now.
	 *
	 * @param int $run_id Run.
	 * @param int $seq    Step.
	 * @return array|null|WP_Error
	 */
	public function step( $run_id, $seq ) {
		return AB_MCP_Sync_Run::step( $run_id, $seq );
	}

	/**
	 * Write the mark of the swap and its instruction, each read back.
	 *
	 * @param array $mark See AB_MCP_Protected_Store::put_mark().
	 * @return array|WP_Error
	 */
	public function put_mark( array $mark ) {
		return AB_MCP_Protected_Store::put_mark( $mark );
	}

	/**
	 * Close the mark of the swap.
	 *
	 * @param string $mid Mark.
	 * @return true|WP_Error
	 */
	public function close_mark( $mid ) {
		return AB_MCP_Protected_Store::close_mark( $mid );
	}

	/**
	 * Discard the file undo points of a unit on this site.
	 *
	 * @param string $jail plugin or theme.
	 * @param string $slug The folder.
	 * @return string[] The points discarded.
	 */
	public function discard_files( $jail, $slug ) {
		return AB_MCP_Undo::discard_files_of( $jail, $slug );
	}
}

/**
 * Class AB_MCP_Sync_Code_Swap
 */
final class AB_MCP_Sync_Code_Swap {

	/**
	 * Seconds a swap keeps beyond twice its test requests before (E5 2): the
	 * place of the backup, the journal, the mark and the note, the two
	 * renames, OPcache of each PHP file there and the readings of close(). A
	 * named start value without a measurement; the measurement of branch 5
	 * (part G of the rest) names the real durations.
	 */
	const RESERVE = 10;

	/** The targets the test requests before a swap reach, or it does not run (Z14, E5 4). */
	const NEEDED = array( 'home', 'mcp', 'admin_post' );

	/** The results of a target that count as reached: WordPress ran there (AB_MCP_Php_Probe::judge()). */
	const REACHED = array( 'ok', 'stopped', 'fatal' );

	/** The clock of the budget of a swap; a callable returning seconds, null for microtime(). Set by tests only. */
	public static $clock = null;

	/** The calls to the outside (the seam); only the tests put another object here. */
	private static $naht_sync_code_swap = null;

	/**
	 * The lock prepare() took in this request and holds until release(): the
	 * lock for changes. A lock release() could not give back stays here (A7).
	 */
	private static $held = array(
		'change' => false,
	);

	/**
	 * The calls object: the stand-in of a test, else the real calls.
	 *
	 * @return AB_MCP_Sync_Code_Swap_Calls
	 */
	private static function calls() {
		return self::$naht_sync_code_swap ?? new AB_MCP_Sync_Code_Swap_Calls();
	}

	/**
	 * Back to the real calls.
	 */
	public static function forget() {
		self::$naht_sync_code_swap = null;
	}

	/* ------------------------------------------------------- what runs */

	/**
	 * The main files of the plugins that run on this site now, as the row of
	 * active_plugins holds them (unpacked without classes, in the form of
	 * its row site.active_plugins); none where the site has no such row (no
	 * plugin was ever activated); null where the row cannot be read or is
	 * not of its form (unknown).
	 *
	 * @return string[]|null
	 */
	public static function active_plugins() {
		$row = self::calls()->option( 'active_plugins' );
		if ( false === $row ) {
			return array();
		}
		if ( ! is_array( $row ) || ! array_key_exists( 'value', $row ) || ! is_string( $row['value'] ) ) {
			return null;
		}
		$read = AB_MCP_Sync_Canon::unserialized( $row['value'] );
		$list = true === $read['ok'] ? AB_MCP_Store_Inputs::read( 'site.active_plugins', $read['value'] ) : null;
		return null === $list ? null : array_values( $list );
	}

	/**
	 * The theme that runs on this site now: the rows of stylesheet and
	 * template, each in the form of its row site.theme; the stylesheet is
	 * read again after the template, and a stylesheet that changed in
	 * between (a switch of the theme while it is read) is not known. Null
	 * where a row is missing, cannot be read or is not of its form.
	 *
	 * @return array{stylesheet:string,template:string}|null
	 */
	public static function theme() {
		$read = array();
		foreach ( array( 'stylesheet', 'template', 'again' ) as $option ) {
			$row             = self::calls()->option( 'again' === $option ? 'stylesheet' : $option );
			$read[ $option ] = is_array( $row ) && array_key_exists( 'value', $row ) ? AB_MCP_Store_Inputs::read( 'site.theme', $row['value'] ) : null;
		}
		if ( null === $read['stylesheet'] || null === $read['template'] || $read['again'] !== $read['stylesheet'] ) {
			return null;
		}
		return array(
			'stylesheet' => $read['stylesheet'],
			'template'   => $read['template'],
		);
	}

	/**
	 * The main files of a plugin (its folder, or its one file) that run on
	 * this site now; null where that is not known (active_plugins()).
	 *
	 * @param string $ref The plugin: the name of its folder or of its file.
	 * @return string[]|null
	 */
	public static function active_mains( $ref ) {
		$active = self::active_plugins();
		if ( null === $active || ! is_string( $ref ) || '' === $ref ) {
			return null;
		}
		$mains = array();
		foreach ( $active as $main ) {
			if ( $main === $ref || 0 === strpos( $main, $ref . '/' ) ) {
				$mains[] = $main;
			}
		}
		sort( $mains, SORT_STRING );
		return $mains;
	}

	/**
	 * Whether code of a unit runs on this site now (E5 2, E8): a plugin one
	 * of whose main files is active; a theme that is the stylesheet that runs
	 * or its template (the parent of the theme that runs). Null where that is
	 * not known: a row not read, or a kind that is neither.
	 *
	 * @param string $kind plugin or theme.
	 * @param string $ref  The unit.
	 * @return bool|null
	 */
	public static function runs( $kind, $ref ) {
		if ( 'plugin' === $kind ) {
			$mains = self::active_mains( $ref );
			return null === $mains ? null : array() !== $mains;
		}
		if ( 'theme' !== $kind || ! is_string( $ref ) || '' === $ref ) {
			return null;
		}
		$theme = self::theme();
		return null === $theme ? null : ( $ref === $theme['stylesheet'] || $ref === $theme['template'] );
	}

	/* --------------------------------------------------------- OPcache */

	/**
	 * Take a file out of OPcache (Z13: the one wrapper of
	 * AB_MCP_Own_Files::invalidate_opcache() in the swap). Its answer in the
	 * form of its row swap.opcache: invalidated and not_active let the swap
	 * go on; not_possible refuses with the way (code:opcache); an answer not
	 * of that form is not known and refuses (code:opcache_unknown).
	 *
	 * @param string $path The file.
	 * @return true|WP_Error
	 */
	public static function invalidate( $path ) {
		$answer = AB_MCP_Store_Inputs::read( 'swap.opcache', self::calls()->opcache( $path ) );
		if ( 'invalidated' === $answer || 'not_active' === $answer ) {
			return true;
		}
		if ( 'not_possible' === $answer ) {
			return self::refusal( 'code:opcache', __( 'OPcache runs on this site, and this request may not take a PHP file out of it (opcache.restrict_api, or the filter wp_opcache_invalidate_file), so running code is not swapped: the site could go on running the old code. Ask the host to let WordPress clear OPcache (opcache.restrict_api), or update the unit by hand in wp-admin.', 'alphabridge-mcp' ) );
		}
		return self::refusal( 'code:opcache_unknown', __( 'Whether this request can take a PHP file out of OPcache could not be read (its answer is none of invalidated, not_active and not_possible), so running code is not swapped. Call action=next again; where it keeps failing, update the unit by hand in wp-admin.', 'alphabridge-mcp' ) );
	}

	/* ------------------------------------------------ the test requests */

	/**
	 * The targets the test requests reached, from their answer in the form
	 * of its row swap.probe: target => whether every row of it was reached
	 * (ok, stopped or fatal: WordPress ran there); null where the answer is
	 * not of that form (unknown: never reached).
	 *
	 * @param mixed $answer The answer of AB_MCP_Php_Probe::run().
	 * @return array<string,bool>|null
	 */
	public static function reached( $answer ) {
		$read = AB_MCP_Store_Inputs::read( 'swap.probe', $answer );
		if ( null === $read ) {
			return null;
		}
		$out = array();
		foreach ( $read['targets'] as $row ) {
			$out[ $row['target'] ] = in_array( $row['result'], self::REACHED, true ) && ( ! array_key_exists( $row['target'], $out ) || $out[ $row['target'] ] );
		}
		return $out;
	}

	/* -------------------------------------------------------- the lock */

	/**
	 * Whether the row of the lock for changes is this request's own now
	 * (AB_MCP_Change_Lock::owns(), its option_id and value; Z1, decision
	 * V7; part 4-1 of the lock): AB_MCP_Change_Lock::take()
	 * counts the lock as taken where WordPress's upgrader is missing and
	 * writes no row then, so prepare() asks the row itself.
	 *
	 * @param array|false|null $row Set to the row read (lock_row()), so that checked() chooses its refusal from the same reading.
	 * @return bool
	 */
	public static function lock_held( &$row = null ) {
		$row = self::calls()->lock_row();
		return AB_MCP_Change_Lock::owns( $row );
	}

	/**
	 * Give back the lock prepare() took: the lock for changes. It goes out
	 * of $held only where its release answered true. The return value lists
	 * the lock whose release was not confirmed.
	 *
	 * @return string[] The lock that stays: change, or none.
	 */
	public static function release() {
		$kept = array();
		if ( self::$held['change'] ) {
			self::$held['change'] = true !== self::calls()->release_lock();
		}
		if ( self::$held['change'] ) {
			$kept[] = 'change';
		}
		return $kept;
	}

	/**
	 * A refusal of prepare() or of a swap with the lock it could not give
	 * back named: its code as it was and, where they are an array, its
	 * data, kept set beside them (an end not recorded keeps the error of
	 * the database); the current `kept` value takes precedence over an
	 * existing key of that name. Data that are no array it does not keep.
	 *
	 * @param WP_Error $refusal The refusal.
	 * @param string[] $kept    release().
	 * @return WP_Error
	 */
	private static function with_kept( WP_Error $refusal, array $kept ) {
		$data = $refusal->get_error_data();
		return new WP_Error( $refusal->get_error_code(), $refusal->get_error_message() . self::kept_note( $kept ), array( 'kept' => $kept ) + ( is_array( $data ) ? $data : array() ) );
	}

	/**
	 * The sentence on the lock release() could not give back, with a blank
	 * before it; none where it was given back.
	 *
	 * @param string[] $kept release().
	 * @return string
	 */
	private static function kept_note( array $kept ) {
		if ( ! in_array( 'change', $kept, true ) ) {
			return '';
		}
		/* translators: %d: minutes */
		return ' ' . sprintf( __( 'Release of the lock for code changes taken by this call could not be confirmed, and that row, if still present, can block other AlphaBridge changes until it becomes eligible for takeover after %d minutes.', 'alphabridge-mcp' ), intdiv( AB_MCP_Change_Lock::TIMEOUT, 60 ) );
	}

	/**
	 * The lock of a swap (E5 1, Z10): the lock for changes of the code
	 * (AB_MCP_Change_Lock).
	 *
	 * @return true|WP_Error
	 */
	private static function take() {
		$change = self::calls()->take_lock();
		if ( true !== $change ) {
			return is_wp_error( $change ) ? $change : self::lock_unknown();
		}
		self::$held['change'] = true;
		return true;
	}

	/**
	 * @return WP_Error The lock of the swap not read as held by this request.
	 */
	private static function lock_unknown() {
		return self::refusal( 'code:lock', __( 'The lock for changes of the code is not read as held by this request (its answer, or its row in the database, is not of its form), so nothing is swapped. Call action=next again; where it keeps failing, check that the database of this site accepts writes.', 'alphabridge-mcp' ) );
	}

	/**
	 * @return WP_Error The lock lost (Z1): the row of the lock read at the entrance does not carry this call's own pair, or the refresh right before the journal begins (keep_lock()) is not confirmed; this call began no journal and renamed nothing.
	 */
	private static function lock_not_own() {
		return self::refusal( 'code:lock', __( 'AlphaBridge\'s lock for changes of the code is not confirmed as this call\'s own any more: another call may have taken it over. This call did not start the step journal or rename the plugin or theme at the target. Check the current step with action=status. If the step is still planned, you can retry it using the instruction \'Call action=next again.\'', 'alphabridge-mcp' ) );
	}

	/* ------------------------------------------- before the first mutation */

	/**
	 * Every check of a swap before its first mutation, under its lock, in
	 * the order of E5 (Z3, Z4, Z10 to Z12, Z14; Z13 through invalidate();
	 * Z24 again through AB_MCP_Sync_Code_Ops::released()). Where it answers,
	 * the lock stays held until release(); the answer holds within this
	 * call and under this lock only. A refusal gives the lock back and
	 * names the way; so does a Throwable on the way.
	 *
	 * @param mixed $swap What the swap is asked with, in the form of its row
	 *                    swap.prepare: the run, the unit of the swap step,
	 *                    the packages of the environment of the report, the
	 *                    stage the journal of its stage step names, and when
	 *                    the swap has to be over (on the clock of clock(),
	 *                    given by the caller).
	 * @return array|WP_Error target, runs, probe, took, live, tree, signed, version.
	 */
	public static function prepare( $swap ) {
		$in = AB_MCP_Store_Inputs::read( 'swap.prepare', $swap );
		if ( null === $in || 'swap' !== $in['unit']['op'] || ( 'create' === $in['unit']['unit_op'] ) !== ( null === $in['unit']['pair_id'] ) || ( null === $in['unit']['pair_id'] ) !== ( null === $in['unit']['pair_hash'] ) ) {
			return self::args_refusal();
		}
		$target = AB_MCP_Sync_Code_Stage::target( $in['unit']['kind'], $in['unit']['ref'] );
		if ( null === $target ) {
			return self::refusal( 'code:unit', __( 'This site has no folder for plugins or themes WordPress names, so nothing is swapped. Check the constants WP_PLUGIN_DIR and the theme folder in wp-config.php.', 'alphabridge-mcp' ) );
		}
		$prepared = null;
		try {
			$taken    = self::take();
			$prepared = true === $taken ? self::under_lock( $in, $target ) : $taken;
		} finally {
			if ( ! is_array( $prepared ) ) {
				$kept = self::release();
				if ( array() !== $kept && is_wp_error( $prepared ) ) {
					$prepared = self::with_kept( $prepared, $kept );
				}
			}
		}
		return $prepared;
	}

	/**
	 * @return WP_Error The swap asked with values not of the form of swap.prepare.
	 */
	private static function args_refusal() {
		return self::refusal( 'code:swap_args', __( 'The swap was asked with values not of its form (the run, the unit of its step, the packages of the environment, the stage and the time of the call), so nothing is taken and nothing is swapped. Abort the run (wp_site_push action=abort), make a new report (wp_site_diff) and plan again.', 'alphabridge-mcp' ) );
	}

	/**
	 * E5 2 to 4 under the lock: the release of the code read again (Z24),
	 * the test requests switched on (for every swap) and the time left,
	 * OPcache for running code, the test requests before, the time for the
	 * rest of the swap; then the checks of E5 5 and before the mutation.
	 *
	 * @param array  $in     The arguments, read in the form of the row swap.prepare.
	 * @param string $target The folder or file of the unit in the site.
	 * @return array|WP_Error
	 */
	private static function under_lock( array $in, $target ) {
		$kind = $in['unit']['kind'];
		$ref  = $in['unit']['ref'];
		$runs = AB_MCP_Sync_Code_Ops::released( $in['unit'] );
		if ( is_wp_error( $runs ) ) {
			return $runs;
		}
		// The test requests before every swap, of running code or not (Z14,
		// E5 4; A2 of the Codex round on 4881c0d): switched off, or not known
		// as switched on, nothing is swapped. A unit made new has no running
		// code here (released() refuses one WordPress names as running): E5 3
		// (OPcache) is for running code only.
		if ( true !== self::calls()->probe_enabled() ) {
			/* translators: 1: kind of the unit, as the tools name it (plugin, theme), 2: its name. */
			return self::refusal( 'code:probe_off', sprintf( __( 'The test requests of AlphaBridge are switched off on this site (the filter ab_mcp_php_probe_enabled), or not read as switched on, so the %1$s %2$s is not swapped: nothing would show that the site works before the swap. Switch the test requests on again, or update the unit by hand in wp-admin.', 'alphabridge-mcp' ), $kind, $ref ) );
		}
		$left = self::time_left( $kind, $ref, $in['until'], self::RESERVE + 1, 0.0 );
		if ( is_wp_error( $left ) ) {
			return $left;
		}
		if ( $runs ) {
			$file = self::php_file( $target, $in['until'] );
			if ( null === $file ) {
				/* translators: 1: kind of the unit, as the tools name it (plugin, theme), 2: its name. */
				return self::refusal( 'code:opcache_file', sprintf( __( 'No PHP file of the %1$s %2$s could be found and read on this site now (it has none, a folder of it could not be read, or the time of the call ran out), so whether OPcache lets its running code go is not known and it is not swapped. Call action=next again; where it keeps failing, update the unit by hand in wp-admin.', 'alphabridge-mcp' ), $kind, $ref ) );
			}
			$opcache = self::invalidate( $file );
			if ( true !== $opcache ) {
				return $opcache;
			}
		}
		$probe = self::probe_before( $kind, $ref, $in['until'] );
		if ( is_wp_error( $probe ) ) {
			return $probe;
		}
		$now = self::time_left( $kind, $ref, $in['until'], 2 * $probe['took'] + self::RESERVE, $probe['took'] );
		if ( is_wp_error( $now ) ) {
			return $now;
		}
		// The readings after the test requests keep the time the rest of the
		// swap needs (A1): what stays of the call less twice the test
		// requests and the reserve.
		$in['keep'] = 2 * $probe['took'] + self::RESERVE;
		return self::checked( $in, $target, $now, $runs, $probe );
	}

	/**
	 * E5 5 and what holds right before the first mutation: the live unit
	 * against its base (Z3, after the test requests), the stage against the
	 * signed manifest (Z4), the version (Z12), AlphaBridge itself (Z11), one
	 * device (Z10), the row of the lock for changes (V7).
	 *
	 * @param array  $in     The arguments.
	 * @param string $target The folder or file of the unit.
	 * @param float  $now    The time now (clock()).
	 * @param bool   $runs   Whether its code runs (released()).
	 * @param array  $probe  answer, took.
	 * @return array|WP_Error
	 */
	private static function checked( array $in, $target, $now, $runs, array $probe ) {
		$kind     = $in['unit']['kind'];
		$ref      = $in['unit']['ref'];
		$deadline = self::read_deadline( $in );
		if ( is_wp_error( $deadline ) ) {
			return $deadline;
		}
		$live = self::unchanged( $in, $target, $now );
		if ( is_wp_error( $live ) ) {
			return $live;
		}
		$stage = self::signed_stage( $in, $deadline );
		if ( is_wp_error( $stage ) ) {
			return $stage;
		}
		$version = null === $live ? null : self::not_down( $kind, $ref, $target, $live, $stage['signed']['version'], $deadline );
		if ( is_wp_error( $version ) ) {
			return $version;
		}
		$own = self::calls()->own( $target );
		if ( true === $own ) {
			return self::refusal( 'code:own', __( 'This is AlphaBridge itself, which is never swapped. Bring both sites to the same version of it by hand.', 'alphabridge-mcp' ) );
		}
		if ( false !== $own ) {
			/* translators: 1: kind of the unit, as the tools name it (plugin, theme), 2: its name. */
			return self::refusal( 'code:own_unknown', sprintf( __( 'Whether the %1$s %2$s is AlphaBridge itself could not be read now (a folder of it or of AlphaBridge, or a plugin folder, could not be read), so it is not swapped. Call action=next again; where it keeps failing, ask the host why the plugin folders cannot be read, or update the unit by hand in wp-admin.', 'alphabridge-mcp' ), $kind, $ref ) );
		}
		$devices = array( self::device( 'stat', $stage['tree']['path'] ), self::device( 'stat', dirname( $target ) ) );
		if ( null !== $live ) {
			$devices[] = self::device( 'lstat', $target );
		}
		if ( in_array( null, $devices, true ) || 1 !== count( array_unique( $devices ) ) ) {
			/* translators: 1: kind of the unit, as the tools name it (plugin, theme), 2: its name. */
			return self::refusal( 'code:store_device', sprintf( __( 'The protected store and the folder of the %1$s %2$s are not read as lying on one device of this server now, so it is not swapped: a unit is swapped only by renaming, which works on one device only. Ask the host to put the protected store on the device of wp-content, or update the unit by hand in wp-admin.', 'alphabridge-mcp' ), $kind, $ref ) );
		}
		if ( ! self::lock_held( $row ) ) {
			return is_array( $row ) ? self::lock_not_own() : self::lock_unknown();
		}
		// After every check before the mutation (A1 of the Codex round on
		// 4881c0d): the time kept for the swap (twice the test requests before
		// it and the reserve, the margin as it was built), asked again.
		$end = self::time_left( $kind, $ref, $in['until'], 2 * $probe['took'] + self::RESERVE, $probe['took'] );
		if ( is_wp_error( $end ) ) {
			return $end;
		}
		return array(
			'target'  => $target,
			'runs'    => $runs,
			'probe'   => $probe['answer'],
			'took'    => $probe['took'],
			'live'    => null === $live ? null : array(
				'hash' => $live['hash'],
				'form' => $live['form'],
			),
			'tree'    => $stage['tree'],
			'signed'  => $stage['signed']['hash'],
			'version' => array(
				'staging' => $stage['signed']['version'],
				'live'    => $version,
			),
		);
	}

	/**
	 * The deadline of the readings after the test requests (R12; A1 of the
	 * Codex round on 4881c0d..947fa6d): first the place of the protected
	 * store is decided as this request decides it (AB_MCP_Protected_Store::
	 * proof(), with its self-check where one is due), which no deadline
	 * interrupts and whose time the readings then lack (until stays); then
	 * until − keep on the clock of the budget (AB_MCP_Sync_Deadline::at()),
	 * checked before the next step. The readers under it never decide the
	 * store themselves. The last check of the time left before the mutation
	 * (checked()) stays.
	 *
	 * @param array $in The arguments, with keep (under_lock()).
	 * @return AB_MCP_Sync_Deadline|WP_Error
	 */
	private static function read_deadline( array $in ) {
		AB_MCP_Protected_Store::proof();
		$deadline = AB_MCP_Sync_Deadline::at( $in['until'] - $in['keep'] );
		$left     = is_wp_error( $deadline ) ? $deadline : AB_MCP_Sync_Deadline::left( $deadline );
		if ( true !== $left ) {
			/* translators: 1: why the stage or the signed manifest was not read (one or more whole sentences), 2: kind of the unit, as the tools name it (plugin, theme), 3: its name. */
			return self::refusal( $left->get_error_code(), sprintf( __( '%1$s So the %2$s %3$s is not swapped. Call action=next again; where it keeps failing, abort the run (wp_site_push action=abort) and plan again.', 'alphabridge-mcp' ), $left->get_error_message(), $in['unit']['kind'], $in['unit']['ref'] ) );
		}
		return $deadline;
	}

	/**
	 * A PHP file of the unit there now, for the check of OPcache before a
	 * swap of running code (E5 3): the unit itself where it is one PHP
	 * file, else the first PHP file of its folder by name, folder by folder
	 * from the top, links not followed. Null where it has none, a folder of
	 * it is not read, or the time of the call is over: a unit without a PHP
	 * file is not swapped (the decision of the lead on question 8; a theme
	 * of blocks has its PHP files in patterns/, as Twenty Twenty-Three).
	 *
	 * @param string $target The folder or file of the unit.
	 * @param float  $until  When the swap has to be over.
	 * @return string|null
	 */
	private static function php_file( $target, $until ) {
		if ( self::is_mode( self::calls()->lstat( $target ), 0100000 ) ) {
			return '.php' === strtolower( substr( $target, -4 ) ) ? $target : null;
		}
		$dirs = array( $target );
		while ( array() !== $dirs ) {
			$dir   = array_shift( $dirs );
			$now   = self::clock();
			$names = self::calls()->scandir( $dir );
			if ( null === $now || $now > $until || ! is_array( $names ) ) {
				return null;
			}
			sort( $names, SORT_STRING );
			foreach ( $names as $name ) {
				if ( ! is_string( $name ) || '.' === $name || '..' === $name ) {
					continue;
				}
				$stat = self::calls()->lstat( $dir . '/' . $name );
				if ( '.php' === strtolower( substr( $name, -4 ) ) && self::is_mode( $stat, 0100000 ) ) {
					return $dir . '/' . $name;
				}
				if ( self::is_mode( $stat, 0040000 ) ) {
					$dirs[] = $dir . '/' . $name;
				}
			}
		}
		return null;
	}

	/**
	 * Whether an answer of stat() is of a type (a regular file 0100000, a
	 * folder 0040000).
	 *
	 * @param mixed $stat The answer.
	 * @param int   $type The type.
	 * @return bool
	 */
	private static function is_mode( $stat, $type ) {
		return is_array( $stat ) && isset( $stat['mode'] ) && is_int( $stat['mode'] ) && $type === ( $stat['mode'] & 0170000 );
	}

	/**
	 * The test requests before a swap (Z14, E5 4): every target to its end,
	 * within the time of the call less the reserve; the home page, this MCP
	 * endpoint and admin-post.php reached, or the refusal.
	 *
	 * @param string $kind  plugin or theme.
	 * @param string $ref   The unit.
	 * @param float  $until When the swap has to be over.
	 * @return array|WP_Error answer, took (seconds).
	 */
	private static function probe_before( $kind, $ref, $until ) {
		$start = self::time_left( $kind, $ref, $until, self::RESERVE + 1, 0.0 );
		if ( is_wp_error( $start ) ) {
			return $start;
		}
		$answer = self::calls()->probe( array( 'until' => microtime( true ) + ( $until - self::RESERVE - $start ) ) );
		$end    = self::clock();
		if ( null === $end ) {
			return self::clock_refusal();
		}
		$reached = self::reached( $answer );
		if ( null === $reached ) {
			/* translators: 1: kind of the unit, as the tools name it (plugin, theme), 2: its name. */
			return self::refusal( 'code:probe_unknown', sprintf( __( 'The answer of the test requests before the swap of the %1$s %2$s does not read in the form AlphaBridge writes it, so it counts as not passed and the unit is not swapped. Call action=next again; where it keeps failing, update the unit by hand in wp-admin.', 'alphabridge-mcp' ), $kind, $ref ) );
		}
		$missing = array();
		foreach ( self::NEEDED as $name ) {
			if ( ! array_key_exists( $name, $reached ) || true !== $reached[ $name ] ) {
				$missing[] = $name;
			}
		}
		if ( array() !== $missing ) {
			/* translators: 1: kind of the unit, as the tools name it (plugin, theme), 2: its name, 3: the targets not reached, as the probe names them (home, mcp, admin_post). */
			return self::refusal( 'code:probe_before', sprintf( __( 'The test requests before the swap of the %1$s %2$s did not reach every target this site has to answer before a swap (not reached: %3$s; home is the home page, mcp this MCP endpoint, admin_post wp-admin/admin-post.php), so the unit is not swapped. Let the site reach itself (wp_site_health shows the test requests), then call action=next again; or update the unit by hand in wp-admin.', 'alphabridge-mcp' ), $kind, $ref, implode( ', ', $missing ) ) );
		}
		return array(
			'answer' => $answer,
			'took'   => $end - $start,
		);
	}

	/**
	 * Z3: the live unit is its base, read now and whole (after the test
	 * requests, the last comparison before the first mutation); a unit made
	 * new has an empty place (its absence by lstat()). The pair is the one
	 * the plan was made with (its snapshot), active, of this unit, with a
	 * base of its files.
	 *
	 * @param array  $in     The arguments.
	 * @param string $target The folder or file of the unit.
	 * @param float  $now    The time now (clock()).
	 * @return array|null|WP_Error The unit read (hash, form, entries); null for a unit made new.
	 */
	private static function unchanged( array $in, $target, $now ) {
		$unit = $in['unit'];
		if ( 'create' === $unit['unit_op'] ) {
			$empty = self::place_empty( $target );
			if ( false === $empty ) {
				/* translators: 1: kind of the unit, as the tools name it (plugin, theme), 2: its name. */
				return self::refusal( 'code:live_changed', sprintf( __( 'Something lies in the place of the %1$s %2$s on this site now, which the plan makes new here (code:live_changed), so it is not swapped. Make a new report (wp_site_diff) and plan again.', 'alphabridge-mcp' ), $unit['kind'], $unit['ref'] ) );
			}
			if ( true !== $empty ) {
				/* translators: 1: kind of the unit, as the tools name it (plugin, theme), 2: its name. */
				return self::refusal( 'code:place_unknown', sprintf( __( 'Whether the place of the %1$s %2$s on this site, which the plan makes new here, is empty could not be read now (its folder was not listed, or the place not read), so it is not swapped. Call action=next again; where it keeps failing, ask the host why the folder of the plugins or themes cannot be read.', 'alphabridge-mcp' ), $unit['kind'], $unit['ref'] ) );
			}
			return null;
		}
		$snapshot = AB_MCP_Sync_Pairs::snapshot( $unit['pair_id'] );
		$pair     = AB_MCP_Sync_Pairs::get( $unit['pair_id'] );
		$base     = is_array( $pair ) ? AB_MCP_Sync_Pairs::part_bases( $pair, 'files' ) : null;
		if ( ! is_string( $snapshot ) || ! hash_equals( $unit['pair_hash'], AB_MCP_Sync_Pairs::snapshot_hash( $snapshot ) ) || null === $base || 'active' !== $pair['state'] || $unit['kind'] !== $pair['kind'] || $unit['ref'] !== $pair['live_ref'] ) {
			/* translators: 1: kind of the unit, as the tools name it (plugin, theme), 2: its name. */
			return self::refusal( 'code:pair', sprintf( __( 'The pair of the %1$s %2$s could not be read now, or is no longer the active pair the plan was made with, so the base of its files is not known and it is not swapped. Abort the run (wp_site_push action=abort), make a new report (wp_site_diff) and plan again.', 'alphabridge-mcp' ), $unit['kind'], $unit['ref'] ) );
		}
		$read = AB_MCP_Sync_File_Manifest::unit( dirname( $target ), $unit['ref'], 'live', min( $in['until'] - $in['keep'], $now + AB_MCP_Sync_Env::UNIT_BUDGET ), true, $unit['kind'] );
		if ( ! is_array( $read ) || true !== $read['complete'] || ! is_string( $read['hash'] ) ) {
			/* translators: 1: kind of the unit, as the tools name it (plugin, theme), 2: its name. */
			return self::refusal( 'code:live_unknown', sprintf( __( 'The %1$s %2$s on this site could not be read whole now (a file or folder not read, or the time of the call ran out), so whether it is still the version its pair is based on is not known and it is not swapped. Call action=next again; where it keeps failing, update it by hand in wp-admin.', 'alphabridge-mcp' ), $unit['kind'], $unit['ref'] ) );
		}
		if ( ! hash_equals( $base['live'], $read['hash'] ) ) {
			/* translators: 1: kind of the unit, as the tools name it (plugin, theme), 2: its name. */
			return self::refusal( 'code:live_changed', sprintf( __( 'The files of the %1$s %2$s on this site are no longer the ones its pair is based on (code:live_changed), so it is not swapped, and the version of the staging site does not win over them. Where the plugin writes into its own folder while it runs, update it by hand in wp-admin; else make a new report (wp_site_diff) and plan again.', 'alphabridge-mcp' ), $unit['kind'], $unit['ref'] ) );
		}
		return $read;
	}

	/**
	 * Whether the place of a unit made new is empty (Z3, A3 of the Codex
	 * round on 4881c0d): true only where the folder above lists without its
	 * name and lstat() finds nothing; false where something is there (lstat()
	 * reads it, or the folder lists its name); null where that is not known
	 * (the folder not listed, nothing read of the place).
	 *
	 * @param string $target The folder or file of the unit.
	 * @return bool|null
	 */
	private static function place_empty( $target ) {
		$stat  = self::calls()->lstat( $target );
		$names = self::calls()->scandir( dirname( $target ) );
		if ( is_array( $stat ) || ( is_array( $names ) && in_array( basename( $target ), $names, true ) ) ) {
			return false;
		}
		if ( false !== $stat || ! is_array( $names ) ) {
			return null;
		}
		return true;
	}

	/**
	 * Z4: the stage the journal names, ready for this step (ready(), the one
	 * reader of the state ready, bound to this run, this unit and the hash
	 * of the plan), its tree read whole, and two hashes the same: of the tree
	 * and of the signed manifest read now (signed()), which is the hash of
	 * the plan. The hashes its state names are those already: ready() gives
	 * the state only with the hash of its tree as the stage names it and,
	 * through foreign(), with the hash of the plan as signed; tree() the tree
	 * only with that hash (the list of the review, 4 and 5). ready(), tree() and
	 * signed() read under the deadline of the swap (R12), whose stop is the
	 * refusal with its own code; tree() also within its own budget
	 * (TREE_BUDGET), until the earlier of the two.
	 *
	 * @param array                $in       The arguments.
	 * @param AB_MCP_Sync_Deadline $deadline The deadline of the readings (read_deadline()).
	 * @return array|WP_Error tree, signed.
	 */
	private static function signed_stage( array $in, AB_MCP_Sync_Deadline $deadline ) {
		$unit  = $in['unit'];
		$stage = $in['stage'];
		$state = AB_MCP_Sync_Code_Stage::ready(
			$stage['gid'],
			$stage['name'],
			$stage['hash'],
			array(
				'run_id' => $in['run_id'],
				'kind'   => $unit['kind'],
				'ref'    => $unit['ref'],
				'signed' => $unit['staging_hash'],
			),
			$deadline
		);
		if ( null === $state ) {
			/* translators: 1: kind of the unit, as the tools name it (plugin, theme), 2: its name. */
			return self::refusal( 'code:stage_not_ready', sprintf( __( 'The stage of the %1$s %2$s is not read as ready for this step (its state, its tree and hash, or its binding to this run, this unit and the version of the staging site), so it is not swapped. Call action=next again; where it keeps failing, abort the run (wp_site_push action=abort) and plan again.', 'alphabridge-mcp' ), $unit['kind'], $unit['ref'] ) );
		}
		$tree   = is_wp_error( $state ) ? $state : AB_MCP_Protected_Store::tree( 'stage', $stage['gid'], $stage['name'], $stage['hash'], $deadline );
		$signed = is_wp_error( $tree ) ? $tree : AB_MCP_Sync_Code_Stage::signed( $in['env'], $unit['kind'], $unit['ref'], $deadline );
		if ( is_wp_error( $signed ) ) {
			/* translators: 1: why the stage or the signed manifest was not read (one or more whole sentences), 2: kind of the unit, as the tools name it (plugin, theme), 3: its name. */
			return self::refusal( $signed->get_error_code(), sprintf( __( '%1$s So the %2$s %3$s is not swapped. Call action=next again; where it keeps failing, abort the run (wp_site_push action=abort) and plan again.', 'alphabridge-mcp' ), $signed->get_error_message(), $unit['kind'], $unit['ref'] ) );
		}
		if ( ! hash_equals( $signed['hash'], $tree['hash'] ) || ! hash_equals( $unit['staging_hash'], $signed['hash'] ) ) {
			/* translators: 1: kind of the unit, as the tools name it (plugin, theme), 2: its name. */
			return self::refusal( 'code:stage_mismatch', sprintf( __( 'The stage of the %1$s %2$s is not the unit the staging site signed: the hash of its tree, the hashes its state names and the hash of the signed manifest, read now, are not all the same, so it is not swapped. Abort the run (wp_site_push action=abort), make a new report (wp_site_diff) and plan again.', 'alphabridge-mcp' ), $unit['kind'], $unit['ref'] ) );
		}
		return array(
			'tree'   => $tree,
			'signed' => $signed,
		);
	}

	/**
	 * Z12: never down a version forward. The version of the live unit from
	 * a head read whole now (AB_MCP_Sync_Env::head_read()): of a theme its
	 * style.css; of a plugin of one file that file; of a plugin in a folder
	 * its first main file by name, as the report takes it (a PHP file in the
	 * folder itself, not hidden, whose head names a Plugin Name), from the
	 * files of the reading of Z3. A head not read whole on the way, or none
	 * named, is not known and refuses, as a staging version that is none.
	 * Under the deadline of the readings of the swap (R12): the files of the
	 * heads (heads()) and each head (AB_MCP_Sync_Env::head_read()) only while
	 * it is not over, and once more before the versions are compared; its
	 * stop is the refusal with its own code, never a version not known.
	 *
	 * @param string               $kind     plugin or theme.
	 * @param string               $ref      The unit.
	 * @param string               $target   The folder or file of the unit.
	 * @param array                $live     The unit read (unchanged()).
	 * @param mixed                $staging  The version of the staging site (signed()).
	 * @param AB_MCP_Sync_Deadline $deadline The deadline of the readings (read_deadline()).
	 * @return string|WP_Error The live version.
	 */
	private static function not_down( $kind, $ref, $target, array $live, $staging, AB_MCP_Sync_Deadline $deadline ) {
		$version = null;
		foreach ( self::heads( $kind, $target, $live, $deadline ) as $file ) {
			$head = AB_MCP_Sync_Env::head_read( $file, array( 'Plugin Name', 'Version' ), $deadline );
			if ( null === $head ) {
				break;
			}
			if ( 'theme' === $kind || '' !== $head['Plugin Name'] ) {
				$version = $head['Version'];
				break;
			}
		}
		// A head or the files of the heads not read for the deadline: its
		// stop, without the clock asked again; else the deadline once more.
		$stop = AB_MCP_Sync_Deadline::stop( $deadline );
		$left = null === $stop ? AB_MCP_Sync_Deadline::left( $deadline ) : $stop;
		if ( true !== $left ) {
			/* translators: 1: why the stage or the signed manifest was not read (one or more whole sentences), 2: kind of the unit, as the tools name it (plugin, theme), 3: its name. */
			return self::refusal( $left->get_error_code(), sprintf( __( '%1$s So the %2$s %3$s is not swapped. Call action=next again; where it keeps failing, abort the run (wp_site_push action=abort) and plan again.', 'alphabridge-mcp' ), $left->get_error_message(), $kind, $ref ) );
		}
		$order = AB_MCP_Sync_Code_Ops::order( $staging, $version );
		if ( null === $order ) {
			/* translators: 1: kind of the unit, as the tools name it (plugin, theme), 2: its name. */
			return self::refusal( 'code:version_unknown', sprintf( __( 'The version of the %1$s %2$s could not be read from its head read whole on this site now, or the one of the staging site is no version, so whether the swap goes down a version is not known and it is not swapped. Make a new report (wp_site_diff) and plan again, or update it by hand in wp-admin.', 'alphabridge-mcp' ), $kind, $ref ) );
		}
		if ( 'older' === $order ) {
			/* translators: 1: kind of the unit, as the tools name it (plugin, theme), 2: its name, 3: the version on the staging site, 4: the version on this site. */
			return self::refusal( 'code:downgrade', sprintf( __( 'The staging site has an older version of the %1$s %2$s (%3$s) than this site (%4$s), and a swap never goes down a version. Update it on the staging site, take its environment over anew, make a new report (wp_site_diff) and plan again.', 'alphabridge-mcp' ), $kind, $ref, $staging, $version ) );
		}
		return $version;
	}

	/**
	 * The files whose head names the version of a live unit, in order
	 * (not_down()). Under the deadline of the readings (R12) each entry of
	 * the unit read and each name only while it is not over; once it is,
	 * none, and not_down() passes the stop on (AB_MCP_Sync_Deadline::stop()).
	 * The sort of the names is one call (a named limit of the deadline).
	 *
	 * @param string               $kind     plugin or theme.
	 * @param string               $target   The folder or file of the unit.
	 * @param array                $live     The unit read: form, entries.
	 * @param AB_MCP_Sync_Deadline $deadline The deadline of the readings.
	 * @return string[]
	 */
	private static function heads( $kind, $target, array $live, AB_MCP_Sync_Deadline $deadline ) {
		if ( 'theme' === $kind ) {
			return array( $target . '/style.css' );
		}
		if ( 'file' === $live['form'] ) {
			return array( $target );
		}
		$names = array();
		foreach ( $live['entries'] as $entry ) {
			if ( true !== AB_MCP_Sync_Deadline::left( $deadline ) ) {
				return array();
			}
			if ( false === strpos( $entry[0], '/' ) && '.' !== substr( $entry[0], 0, 1 ) && '.php' === substr( $entry[0], -4 ) ) {
				$names[] = $entry[0];
			}
		}
		sort( $names, SORT_STRING );
		$files = array();
		foreach ( $names as $name ) {
			if ( true !== AB_MCP_Sync_Deadline::left( $deadline ) ) {
				return array();
			}
			$files[] = $target . '/' . $name;
		}
		return $files;
	}

	/* ------------------------------------------------------------ the swap */

	/**
	 * When a swap asked now has to be over, on the clock of the swap (the
	 * until of swap.prepare its caller gives, AB_MCP_Sync_Code_Ops): now and
	 * the work of one call (AB_MCP_Sync_Resources::time_for_call(): half the
	 * time limit of the request, at most WORK_MAX, as for every loop of a
	 * call of the run); 0 where the clock gives no time, which prepare()
	 * refuses (code:clock).
	 *
	 * @return float
	 */
	public static function until() {
		$now = self::clock();
		if ( null === $now ) {
			return 0.0;
		}
		$time = AB_MCP_Sync_Resources::time_for_call();
		return $now + (float) $time['budget'];
	}

	/**
	 * The swap of a unit in one call (plan E5 6 to 11 as Variante b keeps
	 * them, 15.23): prepare() under the lock for changes; then the place of
	 * the old version in a group of the backups of its own (plan_of()), the time once
	 * more, rename_marked(), OPcache for each PHP file at the target, close() and
	 * the new bases of the files of its pair; the step ends with its journal
	 * and result. The lock prepare() took is given back in every way. A unit
	 * made new is not swapped. Before prepare() the rights of E10 for the
	 * operation of the unit (AB_MCP_Sync_Code_Kind::rights(); F4, part D3a).
	 *
	 * @param mixed $swap What the swap is asked with, in the form of its row swap.prepare.
	 * @return array|WP_Error next, the answer of the step as it ended (done; failed where
	 *                        nothing was moved; unclear with the way back of the run and the
	 *                        instruction of its mark where one was given, unclear()); a refusal
	 *                        where nothing of the site changed and the step stays planned.
	 */
	public static function run( $swap ) {
		$in = AB_MCP_Store_Inputs::read( 'swap.prepare', $swap );
		if ( null !== $in && 'create' === $in['unit']['unit_op'] ) {
			/* translators: 1: kind of the unit, as the tools name it (plugin, theme), 2: its name. */
			return self::refusal( 'code:create_not_built', sprintf( __( 'The plan makes the %1$s %2$s new on this site, and the swap of a unit made new is not part of this version, so nothing is swapped and nothing of this site changed. Abort the run (wp_site_push action=abort) and install the unit by hand in wp-admin.', 'alphabridge-mcp' ), $in['unit']['kind'], $in['unit']['ref'] ) );
		}
		// The rights of E10 (Z26; F4), right before the step writes: those of
		// the account for the operation (an edit, the same version with other
		// files, takes edit_plugins or edit_themes besides, which
		// DISALLOW_FILE_EDIT takes from everyone) and of the site
		// (DISALLOW_FILE_MODS, the direct file system method); a refusal
		// changes nothing and the step stays planned. Where another engine
		// holds the name code, engine() gives a WP_Error, an object too: it
		// is the answer, as a refusal of the rights (Codex D6, finding 1).
		$engine = null === $in ? true : AB_MCP_Sync_Code_Kind::engine();
		$rights = $engine instanceof AB_MCP_Sync_Code_Kind ? $engine->rights( $in['unit']['unit_op'], $in['unit']['kind'] . ':' . $in['unit']['ref'] ) : $engine;
		if ( true !== $rights ) {
			return $rights;
		}
		$prepared = self::prepare( $swap );
		if ( ! is_array( $prepared ) ) {
			return $prepared;
		}
		try {
			$answer = self::swapped( $in, $prepared );
		} finally {
			$kept = self::release();
		}
		if ( array() === $kept ) {
			return $answer;
		}
		return is_wp_error( $answer ) ? self::with_kept( $answer, $kept ) : array( 'next' => $answer['next'] . self::kept_note( $kept ) );
	}

	/**
	 * The swap after prepare() answered, under its lock. What is asked
	 * without writing comes before the writes that prepare the swap in the
	 * protected store, the group of the backups (plan_of()) and the rights
	 * of the stage (given_rights()) (Codex D4, finding 4): the clock of the
	 * run, here; the time kept for the swap and the unit read whole within
	 * one call, last in prepare(). Then what it moves, read from the target
	 * (plan_of()); the new version given the rights of the site; the time
	 * kept for the swap asked once more right before the first write (the
	 * place of the backup read the target whole, the rights took their
	 * time); whether its code runs, read again against what prepare() read
	 * (as_prepared(), Z24 after option C); rename_marked(), which reads the
	 * clock of the run again for the time the swap begins; and its end.
	 *
	 * @param array $in       The arguments, read in the form of the row swap.prepare.
	 * @param array $prepared prepare().
	 * @return array|WP_Error
	 */
	private static function swapped( array $in, array $prepared ) {
		if ( null === AB_MCP_Sync_Run::now() ) {
			return AB_MCP_Sync_Run::clock_unknown();
		}
		$plan = self::plan_of( $in, $prepared );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		$rights = self::given_rights( $in, $plan );
		if ( is_wp_error( $rights ) ) {
			return $rights;
		}
		$left = self::time_left( $in['unit']['kind'], $in['unit']['ref'], $in['until'], 2 * $prepared['took'] + self::RESERVE, $prepared['took'] );
		if ( is_wp_error( $left ) ) {
			return $left;
		}
		$runs = self::as_prepared( $in, $prepared );
		if ( is_wp_error( $runs ) ) {
			return $runs;
		}
		$moved = self::rename_marked( $in, $plan );
		if ( 'done' !== $moved['at'] ) {
			return self::not_swapped( $in, $plan, $moved );
		}
		return self::after_renames( $in, $prepared, $plan, $moved );
	}

	/**
	 * Z24 after option C (plan 15.23, F57): whether code of the unit runs,
	 * read again right before the first write of the step (runs(), past
	 * every cache) and held against what prepare() read for this swap. Where
	 * it changed or is not known, nothing is swapped and the step stays
	 * planned; the next call prepares the swap anew. accept does not let it
	 * pass: it released the code prepare() read, which the swap was prepared
	 * for. What this site records only after this reading (the row, also of
	 * an activation begun before it) the swap does not see
	 * (GRENZEN-CODE.md, G-5-13).
	 *
	 * @param array $in       The arguments.
	 * @param array $prepared prepare().
	 * @return true|WP_Error
	 */
	private static function as_prepared( array $in, array $prepared ) {
		if ( $prepared['runs'] === self::runs( $in['unit']['kind'], $in['unit']['ref'] ) ) {
			return true;
		}
		/* translators: 1: kind of the unit, as the tools name it (plugin, theme), 2: its name. */
		return self::refusal( 'code:runs_changed', sprintf( __( 'Whether the %1$s %2$s is active on this site (for a theme: the theme of this site or its parent) was read again right before its swap began, and it is no longer what this call prepared the swap for (it was activated or deactivated, or the theme was switched, since then), or it could not be read, so it is not swapped and nothing of this site changed; accept does not replace preparing it anew. Call action=next again: it prepares the swap anew with what is active now.', 'alphabridge-mcp' ), $in['unit']['kind'], $in['unit']['ref'] ) );
	}

	/**
	 * What the swap moves, read before anything is written: the place of the
	 * old version in a group of the backups of its own, bound to the run and
	 * opened for this swap (as restored() for the way back; G2 of GitHub
	 * Codex on #155: in the one group of the run a plugin and a theme of one
	 * name met at one place), AB_MCP_Protected_Store::put_tree() without a
	 * source: the rules of a tree, read from the target, whose hash is the
	 * one prepare() read;
	 * the identity of the target and of the stage (form, device, inode);
	 * and the main files of a plugin active now, for its mark.
	 *
	 * @param array $in       The arguments.
	 * @param array $prepared prepare().
	 * @return array|WP_Error target, old and new (path, gid, name, hash, form, dev, ino), active.
	 */
	private static function plan_of( array $in, array $prepared ) {
		$kind   = $in['unit']['kind'];
		$ref    = $in['unit']['ref'];
		$target = $prepared['target'];
		$name   = basename( $target );
		$gid    = AB_MCP_Protected_Store::open( 'backups', array( 'run_id' => $in['run_id'], 'label' => 'swap-' . $in['run_id'] . '-' . $in['unit']['seq'] ) );
		$place  = is_wp_error( $gid ) ? $gid : AB_MCP_Protected_Store::put_tree( 'backups', $gid, $name, $target );
		if ( is_wp_error( $place ) ) {
			$cause = $place->get_error_data();
			if ( 'ab_mcp_store_tree_unread' === $place->get_error_code() && is_array( $cause ) && 'too_large' === ( $cause['cause'] ?? null ) ) {
				// F38: a target too large to be read whole within one call stays
				// so in the next call and the next run (Codex D4, finding 6), as
				// in prepare() (unchanged()).
				/* translators: 1: why the target was not read whole (one or more whole sentences), 2: kind of the unit, as the tools name it (plugin, theme), 3: its name. */
				return self::refusal( $place->get_error_code(), sprintf( __( '%1$s So the %2$s %3$s is not swapped. Call action=next again; where it keeps failing, update it by hand in wp-admin.', 'alphabridge-mcp' ), $place->get_error_message(), $kind, $ref ) );
			}
			/* translators: 1: why the stage or the signed manifest was not read (one or more whole sentences), 2: kind of the unit, as the tools name it (plugin, theme), 3: its name. */
			return self::refusal( $place->get_error_code(), sprintf( __( '%1$s So the %2$s %3$s is not swapped. Call action=next again; where it keeps failing, abort the run (wp_site_push action=abort) and plan again.', 'alphabridge-mcp' ), $place->get_error_message(), $kind, $ref ) );
		}
		if ( ! hash_equals( $prepared['live']['hash'], $place['hash'] ) ) {
			/* translators: 1: kind of the unit, as the tools name it (plugin, theme), 2: its name. */
			return self::refusal( 'code:live_changed', sprintf( __( 'The files of the %1$s %2$s on this site are no longer the ones its pair is based on (code:live_changed), so it is not swapped, and the version of the staging site does not win over them. Where the plugin writes into its own folder while it runs, update it by hand in wp-admin; else make a new report (wp_site_diff) and plan again.', 'alphabridge-mcp' ), $kind, $ref ) );
		}
		$old    = self::identity( $target );
		$new    = self::identity( $prepared['tree']['path'] );
		$active = 'plugin' === $kind ? self::active_mains( $ref ) : array();
		if ( null === $old || null === $new || null === $active ) {
			/* translators: 1: kind of the unit, as the tools name it (plugin, theme), 2: its name. */
			return self::refusal( 'code:identity', sprintf( __( 'The folder of the %1$s %2$s on this site, its stage in the protected store, or which of its main files run, could not be read now (device and inode of a folder, or the option active_plugins), so it is not swapped and nothing of it was moved. Call action=next again; where it keeps failing, update the unit by hand in wp-admin.', 'alphabridge-mcp' ), $kind, $ref ) );
		}
		return array(
			'target' => $target,
			'old'    => array(
				'path' => $place['path'],
				'gid'  => $gid,
				'name' => $name,
				'hash' => $place['hash'],
			) + $old,
			'new'    => array(
				'path' => $prepared['tree']['path'],
				'gid'  => $in['stage']['gid'],
				'name' => $in['stage']['name'],
				'hash' => $prepared['tree']['hash'],
			) + $new,
			'active' => $active,
		);
	}

	/**
	 * A folder or file as it is now, a link as a link: its form, device and
	 * inode (the identity a mark and the journal name); null where it is not
	 * read so, or is neither a folder nor a plain file.
	 *
	 * @param string $path The path.
	 * @return array{form:string,dev:int,ino:int}|null
	 */
	private static function identity( $path ) {
		$stat = self::calls()->lstat( $path );
		$form = self::is_mode( $stat, 0040000 ) ? 'folder' : ( self::is_mode( $stat, 0100000 ) ? 'file' : null );
		if ( null === $form || ! isset( $stat['dev'], $stat['ino'] ) || ! is_int( $stat['dev'] ) || ! is_int( $stat['ino'] ) ) {
			return null;
		}
		return array(
			'form' => $form,
			'dev'  => $stat['dev'],
			'ino'  => $stat['ino'],
		);
	}

	/**
	 * The rights of the new version as WordPress gives them to the files of
	 * a plugin or theme it installs or updates (Codex D1, finding 2): each
	 * folder FS_CHMOD_DIR, each file FS_CHMOD_FILE; where they are not
	 * defined, WordPress's own reckoning (WP_Filesystem(),
	 * wp-admin/includes/file.php: fileperms( ABSPATH ) & 0777 | 0755 and
	 * fileperms( ABSPATH . 'index.php' ) & 0777 | 0644). Else the stage would
	 * take the rights of its building folder (0700, AB_MCP_Sync_Code_Stage)
	 * into the site. Each entry set and read back, folder by folder from the
	 * top, links not followed, within the time of the call; before the first
	 * write of the swap, so that a refusal leaves the site as it was and the
	 * step planned. The stage stays below the folders of the store (0700).
	 * The rights are no part of its hash: the manifest reads the type of an
	 * entry only.
	 *
	 * @param array $in   The arguments.
	 * @param array $plan plan_of().
	 * @return true|WP_Error
	 */
	private static function given_rights( array $in, array $plan ) {
		$mode = static function ( $path ) {
			$stat = self::calls()->stat( $path );
			return is_array( $stat ) && isset( $stat['mode'] ) && is_int( $stat['mode'] ) ? $stat['mode'] : 0;
		};
		$want = array(
			'folder' => defined( 'FS_CHMOD_DIR' ) ? FS_CHMOD_DIR : ( $mode( ABSPATH ) & 0777 | 0755 ),
			'file'   => defined( 'FS_CHMOD_FILE' ) ? FS_CHMOD_FILE : ( $mode( ABSPATH . 'index.php' ) & 0777 | 0644 ),
		);
		$ok   = is_int( $want['folder'] ) && is_int( $want['file'] ) && min( $want ) >= 0 && max( $want ) <= 07777;
		$todo = $ok ? array( $plan['new']['path'] ) : array();
		while ( $ok && array() !== $todo ) {
			$path  = array_shift( $todo );
			$stat  = self::calls()->lstat( $path );
			$form  = self::is_mode( $stat, 0040000 ) ? 'folder' : ( self::is_mode( $stat, 0100000 ) ? 'file' : null );
			$now   = self::clock();
			$ok    = null !== $form && null !== $now && $now <= $in['until'] && true === self::calls()->chmod( $path, $want[ $form ] );
			$back  = $ok ? self::calls()->lstat( $path ) : null;
			$ok    = $ok && is_array( $back ) && isset( $back['mode'] ) && is_int( $back['mode'] ) && ( $back['mode'] & 07777 ) === $want[ $form ];
			$names = $ok && 'folder' === $form ? self::calls()->scandir( $path ) : array();
			$ok    = $ok && is_array( $names );
			foreach ( $ok ? $names : array() as $name ) {
				$ok = $ok && is_string( $name );
				if ( $ok && '.' !== $name && '..' !== $name ) {
					$todo[] = $path . '/' . $name;
				}
			}
		}
		if ( $ok ) {
			return true;
		}
		$octal = static function ( $rights ) {
			return is_int( $rights ) ? sprintf( '%04o', $rights ) : '-';
		};
		/* translators: 1: kind of the unit, as the tools name it (plugin, theme), 2: its name, 3: the rights of a folder (octal, as 0755), 4: the rights of a file (octal, as 0644). */
		return self::refusal( 'code:rights', sprintf( __( 'The new version of the %1$s %2$s could not be given the rights WordPress gives the files of a plugin or theme it installs (folders %3$s, files %4$s: FS_CHMOD_DIR and FS_CHMOD_FILE, or as WordPress reckons them from the folder of the site), each set and read back within the time of this call, so it is not swapped and nothing of this site changed. Call action=next again; where it keeps failing, check that PHP may change the rights of the files it owns in the protected store and that FS_CHMOD_DIR and FS_CHMOD_FILE are whole numbers of rights, or update the unit by hand in wp-admin.', 'alphabridge-mcp' ), $in['unit']['kind'], $in['unit']['ref'], $octal( $want['folder'] ), $octal( $want['file'] ) ) );
	}

	/**
	 * The one function that renames in the swap (Z15, Z16; E5 6 and 7). First
	 * the journal of the step (begun), the mark of the swap with its
	 * instruction and the note of the replacement with the time the swap
	 * begins (AB_MCP_Update_Log::mark_replaced(), for the file undo points of
	 * before it), in this order and each read back: the note last, so that
	 * a journal or mark that fails leaves no note of a swap that did not
	 * begin (the lead on D2a, 16.11. 03:57; Z15 and F56 ask only that all
	 * three stand before the first rename); then the target into the backup
	 * (the whole old folder, never beside the target) and the stage into the
	 * target, each only to a place that is free (move()). Where the second
	 * rename fails, the old version goes back to the target, again only
	 * where the target is free (F35).
	 *
	 * @param array $in   The arguments.
	 * @param array $plan plan_of().
	 * @return array{at:string,mid:string|null,guide:string|null,why:WP_Error|null,journal:array|null,back:bool|null}
	 *         at: journal (the step not begun, nothing moved), mark (the step begun, no
	 *         mark), note (the mark open, the note not read back, nothing moved), first
	 *         (the mark open and the note written, nothing moved), second (the second
	 *         rename failed; back: whether the old version went back to the target), done.
	 *         mid and guide: the mark and the file of its instruction (absolute path), as
	 *         put_mark() gave them.
	 */
	private static function rename_marked( array $in, array $plan ) {
		$out   = array(
			'at'      => 'journal',
			'mid'     => null,
			'guide'   => null,
			'why'     => null,
			'journal' => null,
			'back'    => null,
		);
		$unit  = $in['unit'];
		$since = AB_MCP_Sync_Run::now();
		if ( null === $since ) {
			return array( 'why' => AB_MCP_Sync_Run::clock_unknown() ) + $out;
		}
		$journal = array(
			'unit'  => array(
				'kind' => $unit['kind'],
				'ref'  => $unit['ref'],
				'op'   => 'swap',
			),
			'since' => $since,
		) + $plan;
		// The lock checked and kept fresh in an UPDATE, after 0 rows by the row read,
		// right before the journal begins (Z3; part 4-2 of the lock): where keep_lock()
		// refuses that refresh, this call begins no journal and renames nothing. That
		// holds for the refresh only: begun() writes the journal without asking for the
		// own row, so a takeover after a confirmed refresh is not seen here.
		if ( true !== self::calls()->keep_lock() ) {
			return array( 'why' => self::lock_not_own() ) + $out;
		}
		$begun   = self::begun( $in, $journal );
		if ( true !== $begun ) {
			return array(
				'at'  => 'journal',
				'why' => $begun,
			) + $out;
		}
		$out['journal'] = $journal;
		$mark           = self::calls()->put_mark( self::mark_of( $in, $plan ) );
		if ( ! is_array( $mark ) || ! isset( $mark['mid'], $mark['guide'] ) || ! is_string( $mark['mid'] ) || ! is_string( $mark['guide'] ) ) {
			return array(
				'at'  => 'mark',
				'why' => is_wp_error( $mark ) ? $mark : self::refusal( 'code:mark', __( 'The mark of the swap gave no answer of its form.', 'alphabridge-mcp' ) ),
			) + $out;
		}
		$out['mid']   = $mark['mid'];
		$out['guide'] = $mark['guide'];
		// The note last (the lead on D2a, 16.11. 03:57): where the journal
		// or the mark fails, it is not written, so it never names a swap that
		// did not begin; since stays the time in the journal.
		$noted = self::noted( $unit['kind'], $unit['ref'], $since );
		if ( true !== $noted ) {
			return array(
				'at'  => 'note',
				'why' => $noted,
			) + $out;
		}
		if ( ! self::move( $plan['target'], $plan['old']['path'] ) ) {
			return array( 'at' => 'first' ) + $out;
		}
		if ( ! self::move( $plan['new']['path'], $plan['target'] ) ) {
			return array(
				'at'   => 'second',
				'back' => self::move( $plan['old']['path'], $plan['target'] ),
			) + $out;
		}
		return array( 'at' => 'done' ) + $out;
	}

	/**
	 * A rename only to a place that is free (Z16: exclusive): nothing is
	 * there now (lstat()), then rename(); nothing is reserved, unlinked or
	 * deleted (the lead after Codex D1, round 2: no reservation of the
	 * place, which journal, instruction and way by hand do not know).
	 * What another process puts at the place between lstat() and rename()
	 * (GRENZEN-CODE.md, G-5-10; rename(2), POSIX.1):
	 * - a folder (the unit is a folder): rename() never replaces a folder
	 *   with content (ENOTEMPTY or EEXIST) and never a file with a folder
	 *   (ENOTDIR), so the rename fails, or it replaces at most an empty
	 *   folder, which carries no data. That is the exclusivity of Z16 for a
	 *   folder. Under Windows a rename onto a folder that is there fails
	 *   altogether.
	 * - a single file (F6): rename() replaces a file that is there. A file
	 *   that comes to the place just between lstat() and rename() is
	 *   replaced; in practice an update of the same unit at the same time
	 *   (G-5-9). A named limit, as in WordPress (move_dir(), and copy() of
	 *   WP_Filesystem_Direct, check first and write then).
	 *
	 * @param string $from The path now.
	 * @param string $to   The path after.
	 * @return bool Whether it moved.
	 */
	private static function move( $from, $to ) {
		return false === self::calls()->lstat( $to ) && true === self::calls()->rename( $from, $to );
	}

	/**
	 * The note of the replacement (E5 6), written and read back: the row of
	 * AB_MCP_Update_Log::REPLACED as it is stored now, past every cache,
	 * unpacked without classes, holds the folder of the unit with this very
	 * time.
	 *
	 * @param string $kind  plugin or theme.
	 * @param string $ref   The unit.
	 * @param int    $since When the swap began (AB_MCP_Sync_Run::now()).
	 * @return true|WP_Error
	 */
	private static function noted( $kind, $ref, $since ) {
		self::calls()->replaced( $kind, $ref, $since );
		$row  = self::calls()->option( AB_MCP_Update_Log::REPLACED );
		$read = is_array( $row ) && array_key_exists( 'value', $row ) && is_string( $row['value'] ) ? AB_MCP_Sync_Canon::unserialized( $row['value'] ) : null;
		$key  = $kind . ':' . $ref;
		if ( is_array( $read ) && true === $read['ok'] && is_array( $read['value'] ) && array_key_exists( $key, $read['value'] ) && $since === $read['value'][ $key ] ) {
			return true;
		}
		/* translators: 1: kind of the unit, as the tools name it (plugin, theme), 2: its name. */
		return self::refusal( 'code:note', sprintf( __( 'The note that the files of the %1$s %2$s are replaced (it tells a file undo point of before the swap from one of after it) did not read back as written, so nothing of it was moved; where the note is written all the same, the file undo points of these files from before this call are refused, as after a swap. Where it keeps failing, check that the database of this site accepts writes.', 'alphabridge-mcp' ), $kind, $ref ) );
	}

	/**
	 * The journal of the step written with the state begun, from planned,
	 * and read back (E5 7): the step as stored now is begun and holds this
	 * very journal (its canonical form, AB_MCP_Sync_Canon::encode()).
	 *
	 * @param array $in      The arguments.
	 * @param array $journal The journal.
	 * @return true|WP_Error
	 */
	private static function begun( array $in, array $journal ) {
		$saved = self::calls()->journal( $in['run_id'], $in['unit']['seq'], array( 'state' => 'begun', 'parts' => $journal ), 'planned' );
		$step  = true === $saved ? self::calls()->step( $in['run_id'], $in['unit']['seq'] ) : null;
		if ( is_array( $step ) && 'begun' === $step['state'] && ( ! isset( $step['unread'] ) || array() === $step['unread'] ) && AB_MCP_Sync_Canon::encode( $journal ) === AB_MCP_Sync_Canon::encode( $step['parts'] ) ) {
			return true;
		}
		/* translators: 1: kind of the unit, as the tools name it (plugin, theme), 2: its name, 3: the error of the database, or nothing. */
		return self::refusal( 'code:journal', sprintf( __( 'The journal of the swap of the %1$s %2$s could not be written and read back before its first rename (%3$s), so nothing of it was moved. Ask for the status of the run (wp_site_push action=status) and go on from there; where it keeps failing, check that the database of this site accepts writes.', 'alphabridge-mcp' ), $in['unit']['kind'], $in['unit']['ref'], is_wp_error( $saved ) ? $saved->get_error_message() : '-' ) );
	}

	/**
	 * The mark of the swap as put_mark() takes it: the run and the step, the
	 * unit, the target, the backup (the old version) and the stage (the new
	 * one) with their identity and hash, the main files active now.
	 *
	 * @param array $in   The arguments.
	 * @param array $plan plan_of().
	 * @return array
	 */
	private static function mark_of( array $in, array $plan ) {
		$trees = array();
		foreach ( array( 'backup' => $plan['old'], 'stage' => $plan['new'] ) as $role => $tree ) {
			$trees[] = array(
				'role' => $role,
				'path' => $tree['path'],
				'form' => $tree['form'],
				'dev'  => $tree['dev'],
				'ino'  => $tree['ino'],
				'hash' => $tree['hash'],
			);
		}
		return array(
			'run_id' => $in['run_id'],
			'seq'    => $in['unit']['seq'],
			'op'     => 'swap',
			'unit'   => array(
				'kind' => $in['unit']['kind'],
				'ref'  => $in['unit']['ref'],
			),
			'target' => $plan['target'],
			'trees'  => $trees,
			'active' => $plan['active'],
		);
	}

	/**
	 * After the two renames: OPcache for each PHP file at the target, close(),
	 * the new bases of the files of the pair (E5 11), the step done. A
	 * failure on the way ends the step unclear (15.23 «zu 2»: the way back
	 * of the run puts the old version back; the way by hand is the
	 * instruction of the mark). What its answer says of the disk follows
	 * what close() proved in this call (unclear()).
	 *
	 * @param array $in       The arguments.
	 * @param array $prepared prepare().
	 * @param array $plan     plan_of().
	 * @param array $moved    rename_marked().
	 * @return array|WP_Error
	 */
	private static function after_renames( array $in, array $prepared, array $plan, array $moved ) {
		$unit    = $in['unit'];
		$opcache = self::invalidated( $plan['target'], $in['until'] );
		if ( is_wp_error( $opcache ) ) {
			// Whatever is put back or left, OPcache is to be cleared at the
			// host (the lead on D2a 4). close() was not reached, so nothing
			// is proved in this call.
			return self::unclear( $in, $plan, $moved, $opcache->get_error_message() . ' ' . __( 'Have OPcache of this site cleared at the host, or PHP restarted (PHP-FPM or the web server), so that PHP runs the files that are at the target now.', 'alphabridge-mcp' ) );
		}
		// Whether both versions are proved in this call, close() says at its
		// one place; what fails after that still has them proved.
		$whole  = false;
		$closed = self::close( 'swap', $in, $plan, $moved['mid'], $whole );
		if ( is_wp_error( $closed ) ) {
			return self::unclear( $in, $plan, $moved, $closed->get_error_message(), $whole );
		}
		// The proof read again after close_mark() and discard_files(), before
		// the end that names the new version at the target; what follows it
		// reads the target no more (the window G-5-24 names; A1).
		$again = self::proved_now( $in, $plan, 'new' );
		if ( is_wp_error( $again ) ) {
			return self::unclear( $in, $plan, $moved, $again->get_error_message(), $whole, false, 1 );
		}
		$rebased = self::rebased( $in, $plan );
		if ( is_wp_error( $rebased ) ) {
			/* translators: %s: the error of the object pairs (one or more whole sentences). */
			return self::unclear( $in, $plan, $moved, sprintf( __( 'The new version is at the target and the mark of the swap is closed, but the files of its pair did not take their new bases (%s).', 'alphabridge-mcp' ), $rebased->get_error_message() ), $whole, true );
		}
		$by_hand = self::by_hand( $in, $plan );
		/* translators: 1: kind of the unit, as the tools name it (plugin, theme), 2: its name, 3: its version here before, 4: its version now, 5: the folder or file of the unit (absolute path), 6: the backup of the old version (absolute path), 7: run number. */
		$message = sprintf( __( 'The %1$s %2$s of the staging site is swapped in (version %3$s here before, %4$s now): its new version lies at %5$s, the old one whole in the backup %6$s. Look at the site now (the home page and wp-admin): where something fails, the way back of this run puts the old version back (wp_site_revert action=plan with run_id %7$d). Where this site answers no request any more (the new version ends fatal on every call, so neither MCP nor wp-admin is reached), or where that way back is refused on this site (wp_site_revert says why), put the old version back by hand in a shell on the server, as the lines below say:', 'alphabridge-mcp' ), $unit['kind'], $unit['ref'], (string) $prepared['version']['live'], (string) $prepared['version']['staging'], $plan['target'], $plan['old']['path'], $in['run_id'] );
		$message .= "\n" . implode( "\n", $by_hand );
		// Z24 after option C (15.23, F57): what the last check of the unit
		// could not see, said once and only in the answer of a swap done,
		// after its end is recorded: not in the result of the step, and not
		// in the refusal of an end not recorded (ended(); the answers after
		// a failure say only what this call proved, option B).
		/* translators: 1: kind of the unit, as the tools name it (plugin, theme), 2: its name. */
		$unseen   = sprintf( __( 'Whether the %1$s %2$s is active (for a theme: the theme of this site or its parent), this answer knows as its last check read it right before the swap began: an activation of it (for a theme: a switch of the theme) that this site records only after that check, or one switched on and off again before it, it does not see.', 'alphabridge-mcp' ), $unit['kind'], $unit['ref'] );
		$ended    = self::ended(
			$in,
			'done',
			$moved['journal'],
			array(
				'message'   => $message,
				'swapped'   => array(
					'kind' => $unit['kind'],
					'ref'  => $unit['ref'],
				),
				'version'   => $prepared['version'],
				'target'    => $plan['target'],
				'backup'    => $plan['old']['path'],
				'mark'      => $moved['mid'],
				'opcache'   => count( $opcache ),
				'discarded' => $closed['discarded'],
				'by_hand'   => $by_hand,
			),
			false,
			0,
			$moved['guide']
		);
		// The sentence of Z24 and the call to go on only once the end is
		// recorded (Codex D3, finding 3), as the engine adds it.
		return is_wp_error( $ended ) ? $ended : array( 'next' => $ended['next'] . "\n" . $unseen . "\n" . __( 'Call action=next for the next step.', 'alphabridge-mcp' ) );
	}

	/**
	 * OPcache for each PHP file at the target (E5 8, Z13): every PHP file
	 * that lies below the target now, through invalidate(): after the swap
	 * the new version, after its way back the old one. A PHP file only the
	 * version moved away has gets no call (its path at the target is gone;
	 * its entry stays until OPcache is reset, GRENZEN-CODE.md, G-5-26). The
	 * paths, sorted; the error where one is not invalidated or not_active,
	 * or the files below the target could not all be listed (php_paths()).
	 *
	 * @param string $target The folder or file of the unit.
	 * @param float  $until  When the call has to be over.
	 * @return string[]|WP_Error
	 */
	private static function invalidated( $target, $until ) {
		$found = self::php_paths( $target, $until );
		if ( null === $found ) {
			/* translators: %s: a folder (absolute path). */
			return new WP_Error( 'code:opcache_files', sprintf( __( 'The PHP files in %s could not all be listed (a folder or an entry not read, an entry neither a folder nor a file, or the time of this call over), so OPcache was not cleared for each file replaced, and this site may still run the code it had before.', 'alphabridge-mcp' ), $target ) );
		}
		$paths = array();
		foreach ( $found as $rel ) {
			$paths[] = '' === $rel ? $target : $target . '/' . $rel;
		}
		sort( $paths, SORT_STRING );
		foreach ( $paths as $path ) {
			$done = self::invalidate( $path );
			if ( true !== $done ) {
				/* translators: 1: a PHP file (absolute path), 2: the code of the answer (code:opcache, code:opcache_unknown). */
				return new WP_Error( $done->get_error_code(), sprintf( __( 'OPcache could not be cleared for %1$s (%2$s), so this site may still run the code it had before.', 'alphabridge-mcp' ), $path, $done->get_error_code() ) );
			}
		}
		return $paths;
	}

	/**
	 * The files PHP runs below a folder (or the file itself), relative to it
	 * ('', the file itself), by the list of the stage
	 * (AB_MCP_Sync_Code_Stage::is_php(): .php, .inc, .phtml …; Codex D1,
	 * finding 1), folder by folder, links not followed; null where the
	 * listing is not whole (finding 4): a folder not listed, an entry not
	 * read (lstat() fails) or neither a folder nor a plain file, or the time
	 * of the call is over.
	 *
	 * @param string $root  A folder or file.
	 * @param float  $until When the swap has to be over.
	 * @return string[]|null
	 */
	private static function php_paths( $root, $until ) {
		$top = self::calls()->lstat( $root );
		if ( self::is_mode( $top, 0100000 ) ) {
			return AB_MCP_Sync_Code_Stage::is_php( $root ) ? array( '' ) : array();
		}
		if ( ! self::is_mode( $top, 0040000 ) ) {
			return null;
		}
		$out  = array();
		$dirs = array( '' );
		while ( array() !== $dirs ) {
			$rel   = array_shift( $dirs );
			$now   = self::clock();
			$names = self::calls()->scandir( '' === $rel ? $root : $root . '/' . $rel );
			if ( null === $now || $now > $until || ! is_array( $names ) ) {
				return null;
			}
			foreach ( $names as $name ) {
				if ( '.' === $name || '..' === $name ) {
					continue;
				}
				$path = is_string( $name ) ? ( '' === $rel ? $name : $rel . '/' . $name ) : null;
				$stat = null === $path ? false : self::calls()->lstat( $root . '/' . $path );
				if ( self::is_mode( $stat, 0040000 ) ) {
					$dirs[] = $path;
				} elseif ( ! self::is_mode( $stat, 0100000 ) ) {
					return null; // Not read, or neither a folder nor a plain file: the listing is not whole.
				} elseif ( AB_MCP_Sync_Code_Stage::is_php( $name ) ) {
					$out[] = $path;
				}
			}
		}
		return $out;
	}

	/**
	 * The end of the mark of a swap (Z20a), one condition for each way it
	 * ends: swap, the new version at the target with its identity proved
	 * (form, device and inode of the stage, the hash of the unit read whole
	 * there now that of the stage) and the old one whole in the backup
	 * (form, device and inode of the old folder, its tree read back by the
	 * store against its hash), then the file undo points of the unit go
	 * (AB_MCP_Undo::discard_files_of(), as settle() of the Update Guard);
	 * kept, nothing moved for good: the old version at the target with its
	 * identity proved. No comparison of what is active (15.23). Anything
	 * else closes no mark.
	 *
	 * Here is also the one place that says whether the proofs of this call
	 * are whole (option B, Thomas 16.11.2026): only for a swap whose new
	 * version at the target and whose old one in the backup were both
	 * proved just now. Only then an answer after a failure names what lies
	 * where and gives the commands of the way by hand (unclear()).
	 *
	 * And the one place that takes an error of the store into the answer
	 * of the swap: what close_mark() said goes on as it is, but for a mark
	 * that could not be read (ab_mcp_store_mark_read). Of that the swap
	 * says only that it could not be read, in its own words, and nothing
	 * on whether the mark is open or what it names stays (Codex on
	 * 3014d8b, finding 1).
	 *
	 * @param string $op    swap or kept.
	 * @param array  $in    The arguments.
	 * @param array  $plan  plan_of().
	 * @param string $mid   The mark.
	 * @param bool   $whole Set where the version at the target (and, for a
	 *                      swap, the old one in the backup) was proved: true
	 *                      for a swap, whatever comes after, false for kept;
	 *                      left as it is where a proof failed.
	 * @return array{discarded:int}|WP_Error
	 */
	private static function close( $op, array $in, array $plan, $mid, &$whole = false ) {
		$swap   = 'swap' === $op;
		$proved = self::at_target( $in, $plan, $swap ? 'new' : 'old' );
		if ( true === $proved && $swap ) {
			$proved = self::in_backup( $plan['old'], $in['until'] );
		}
		if ( true !== $proved ) {
			return $proved;
		}
		$whole  = $swap;
		$closed = self::calls()->close_mark( $mid );
		if ( true !== $closed ) {
			if ( is_wp_error( $closed ) && 'ab_mcp_store_mark_read' === $closed->get_error_code() ) {
				// A mark that could not be read: the answer says that and no
				// more (option B). The sentence of the store for this case
				// names a state of the mark that nothing read in this call
				// (it may be closed by now), so it is not passed on.
				return self::refusal( 'code:mark_read', __( 'The mark of the swap could not be read.', 'alphabridge-mcp' ) );
			}
			return is_wp_error( $closed ) ? $closed : self::refusal( 'code:mark', __( 'The mark of the swap gave no answer of its form.', 'alphabridge-mcp' ) );
		}
		$gone = $swap ? self::calls()->discard_files( 'theme' === $in['unit']['kind'] ? 'theme' : 'plugin', $in['unit']['ref'] ) : array();
		return array( 'discarded' => is_array( $gone ) ? count( $gone ) : 0 );
	}

	/**
	 * Whether the version of the swap that is to be at the target is there
	 * with its identity proved: its form, device and inode, and the hash of
	 * the unit read whole there now (AB_MCP_Sync_File_Manifest::unit(),
	 * within the time of the call). The refusal names that version (the new
	 * one after the swap, the old one where it is to be back; skeptic E1,
	 * B2), each in a whole sentence of its own (skeptic E1b, C4).
	 *
	 * @param array  $in    The arguments.
	 * @param array  $plan  plan_of().
	 * @param string $which old or new: the version of plan_of() that is to be there.
	 * @return true|WP_Error
	 */
	private static function at_target( array $in, array $plan, $which ) {
		$want = $plan[ $which ];
		$at   = self::identity( $plan['target'] );
		$now = self::clock();
		if ( null !== $at && null !== $now && array( $want['form'], $want['dev'], $want['ino'] ) === array( $at['form'], $at['dev'], $at['ino'] ) ) {
			$read = AB_MCP_Sync_File_Manifest::unit( dirname( $plan['target'] ), $in['unit']['ref'], 'live', min( $in['until'], $now + AB_MCP_Sync_Env::UNIT_BUDGET ), true, $in['unit']['kind'] );
			if ( is_array( $read ) && true === $read['complete'] && is_string( $read['hash'] ) && hash_equals( $want['hash'], $read['hash'] ) ) {
				return true;
			}
		}
		$says = array(
			/* translators: %s: the folder or file of the unit (absolute path). */
			'old' => __( 'The version at %s could not be proved as the old version of the swap (its device, inode or hash differ, or it could not be read whole within the time of this call).', 'alphabridge-mcp' ),
			/* translators: %s: the folder or file of the unit (absolute path). */
			'new' => __( 'The version at %s could not be proved as the new version of the swap (its device, inode or hash differ, or it could not be read whole within the time of this call).', 'alphabridge-mcp' ),
		);
		return new WP_Error( 'code:close_target', sprintf( $says[ $which ], $plan['target'] ) );
	}

	/**
	 * Whether the old version lies whole in the backup: its form, device and
	 * inode, and its tree read back by the store against its hash
	 * (AB_MCP_Protected_Store::tree()), only reading, and only while the time
	 * of the call is not over (its deadline, R12). The one proof of the
	 * backup: close() asks it here.
	 *
	 * @param array $old   The old version (plan_of()).
	 * @param float $until The end of the time of the call.
	 * @return true|WP_Error
	 */
	private static function in_backup( array $old, $until ) {
		$at   = self::identity( $old['path'] );
		$tree = null !== $at && array( $old['form'], $old['dev'], $old['ino'] ) === array( $at['form'], $at['dev'], $at['ino'] ) ? AB_MCP_Protected_Store::tree( 'backups', $old['gid'], $old['name'], $old['hash'], AB_MCP_Sync_Deadline::at( $until ) ) : null;
		if ( is_array( $tree ) ) {
			return true;
		}
		/* translators: %s: the backup of the old version (absolute path). */
		return new WP_Error( 'code:close_backup', sprintf( __( 'The old version could not be proved whole in the backup %s (its device or inode differ, its tree did not read back as its hash, or the time of this call ran out before it was read).', 'alphabridge-mcp' ), $old['path'] ) );
	}

	/**
	 * The proof of close() read again, right before a state whose result
	 * says which version lies at the target (A1 of the Codex round on
	 * G-5-24, GRENZEN-CODE.md): after close() came calls on the files
	 * (close_mark(), discard_files(), on the way back the activation of a
	 * plugin), and a change that took the lock over in between may have put
	 * another version there. The same proof as close(): the version at the
	 * target (at_target()), for the new one the old one whole in the backup
	 * as well (in_backup()), within the time of the call; where that time
	 * is over, it is not proved. Its refusal carries the sentence of that
	 * proof under a code of its own, never code:close_target, on which way
	 * (a) turns to kept (closed_checked()).
	 *
	 * @param array  $in    The arguments.
	 * @param array  $plan  plan_of(), or the journal of the swap.
	 * @param string $which old or new: the version close() proved.
	 * @return true|WP_Error
	 */
	private static function proved_now( array $in, array $plan, $which ) {
		$proved = self::at_target( $in, $plan, $which );
		if ( true === $proved && 'new' === $which ) {
			$proved = self::in_backup( $plan['old'], $in['until'] );
		}
		return true === $proved ? true : self::refusal( 'code:proof_again', $proved->get_error_message() );
	}

	/**
	 * The files of the pair of the unit take their new bases (E5 11, Z38):
	 * live and staging the hash of the new version, from the kind code,
	 * which writes and checks the part files; on the condition that the
	 * pair is still the one the plan was made with.
	 *
	 * @param array $in   The arguments.
	 * @param array $plan plan_of().
	 * @return array|WP_Error
	 */
	private static function rebased( array $in, array $plan ) {
		$engine = AB_MCP_Sync_Code_Kind::engine();
		if ( is_wp_error( $engine ) ) {
			return $engine;
		}
		return AB_MCP_Sync_Pairs::rebase(
			$in['unit']['pair_id'],
			array(
				'canon'        => AB_MCP_Sync_Canon::VERSION,
				'base_live'    => $plan['new']['hash'],
				'base_staging' => $in['unit']['staging_hash'],
				'base_origin'  => 'push',
				'last_run'     => $in['run_id'],
			),
			$in['unit']['pair_hash'],
			'files',
			$engine
		);
	}

	/**
	 * A swap that moved nothing for good (rename_marked() stopped before both
	 * renames held). Before the journal: its refusal, the step stays
	 * planned. After it: the mark, where one was written, closed on the old
	 * version proved at the target (close(), kept), and the step failed,
	 * also where the note of the replacement did not read back; where a
	 * rename failed after the note, the answer says that it stays without
	 * a replacement. Where the old version did not go back, is not proved
	 * at the target, or its mark did not close, the step is unclear: the
	 * answer says what this call did and names the way back of the run and
	 * the instruction of a mark given, nothing of what lies where (unclear()).
	 *
	 * @param array $in    The arguments.
	 * @param array $plan  plan_of().
	 * @param array $moved rename_marked().
	 * @return array|WP_Error
	 */
	private static function not_swapped( array $in, array $plan, array $moved ) {
		if ( null === $moved['journal'] ) {
			return $moved['why'];
		}
		if ( 'second' === $moved['at'] && true !== $moved['back'] ) {
			// Only what this call did: what is at the target now is not read
			// for the answer (option B); who puts back reads it.
			/* translators: 1: kind of the unit, as the tools name it (plugin, theme), 2: its name. */
			return self::unclear( $in, $plan, $moved, sprintf( __( 'The swap of the %1$s %2$s did not finish: its old version was moved into the backup, the new one could not be put at the target, and the old one could not be put back.', 'alphabridge-mcp' ), $in['unit']['kind'], $in['unit']['ref'] ) );
		}
		$whole  = false;
		$closed = null === $moved['mid'] ? true : self::close( 'kept', $in, $plan, $moved['mid'], $whole );
		if ( is_wp_error( $closed ) ) {
			return self::unclear( $in, $plan, $moved, $closed->get_error_message(), $whole );
		}
		// After the note, a rename that failed leaves it without a
		// replacement; it is not taken back (the lead on D2a, 16.11. 03:57).
		$void = __( 'The note that its files are replaced stays written all the same (it is not taken back): the file undo points of these files from before this call are refused, as after a swap.', 'alphabridge-mcp' );
		$why  = array(
			// A mark not given may still be written in part (mark.json before
			// its instruction; D2a 3, the Festlegung of this part): named, as
			// the swap knows no id of it.
			'mark'   => ( null === $moved['why'] ? '' : $moved['why']->get_error_message() . ' ' ) . self::part_mark_note( $in ),
			'note'   => null === $moved['why'] ? '' : $moved['why']->get_error_message(),
			'first'  => __( 'The old version could not be moved into the backup of the run (rename() failed, or the place was not free).', 'alphabridge-mcp' ) . ' ' . $void,
			'second' => __( 'The new version could not be put at the target (rename() failed, or the place was not free), so the old one went back to its place.', 'alphabridge-mcp' ) . ' ' . $void,
		);
		/* translators: 1: kind of the unit, as the tools name it (plugin, theme), 2: its name, 3: why (one or more whole sentences). */
		$message = sprintf( __( 'The %1$s %2$s is not swapped, and the old version is at its place: %3$s Its stage stays in the protected store. The run goes on with the next step (action=next); to swap the unit, make a new report (wp_site_diff) and plan again.', 'alphabridge-mcp' ), $in['unit']['kind'], $in['unit']['ref'], $why[ $moved['at'] ] );
		// The old version proved at the target after the last call on the
		// files (close_mark()), before the end that says it is at its place
		// (A1, G-5-24).
		$again = self::proved_now( $in, $plan, 'old' );
		if ( is_wp_error( $again ) ) {
			return self::unclear( $in, $plan, $moved, $again->get_error_message() );
		}
		return self::ended( $in, 'failed', $moved['journal'], array( 'message' => $message ) );
	}

	/**
	 * Where the mark of a swap was not given: that a part of it may be left
	 * in the folder of the marks of the store, open (its mark.json without
	 * its instruction), and what that means.
	 *
	 * @param array $in The arguments.
	 * @return string A sentence.
	 */
	private static function part_mark_note( array $in ) {
		$named = AB_MCP_Protected_Store::named_by_swap();
		/* translators: 1: the folder of the marks of the protected store (absolute path), 2: run number, 3: step number. */
		return sprintf( __( 'A mark of this swap may be left in part in %1$s (run %2$d, step %3$d, open): it moved nothing, and while it is open the protected store keeps the stage of this unit; it needs nothing else.', 'alphabridge-mcp' ), is_wp_error( $named ) ? 'the protected store' : $named['marks'], $in['run_id'], $in['unit']['seq'] );
	}

	/**
	 * The end of a swap that is not proved (15.23 «zu 2»): the step unclear.
	 * The one place that builds this answer (option B, Thomas 16.11.2026):
	 * of the disk it says only what close() proved in this call.
	 * - The proofs whole (a swap, both versions proved just now, then
	 *   something failed: the mark, the pair): as the answer of a swap
	 *   done, with the way back of the run and the commands of the way by
	 *   hand in the answer, as the mark may be closed and its folder go a
	 *   day later.
	 * - Else the short answer: what happened in this call ($why), the way
	 *   back of the run with its call, the instruction of the mark on the
	 *   server for where the site answers no more (its first lines tell
	 *   which of its commands fits, or that none does and what to do
	 *   then), and the paths of the target, the backup and that instruction;
	 *   where no mark gave one (put_mark() failed), its line is left out. No
	 *   sentence on what lies at the target or in the backup or on the state
	 *   of the mark, no command, and nothing is read for the answer: who puts
	 *   back reads it, the way back of the run and the commands of the
	 *   instruction, each before it moves anything.
	 *
	 * @param array  $in    The arguments.
	 * @param array  $plan  plan_of().
	 * @param array  $moved rename_marked(): the journal of the step, the mark and the file of its instruction.
	 * @param string $why   What happened in this call (one or more whole sentences).
	 * @param bool   $whole Whether both versions were proved in this call, as close() said it; false where it was not reached. Where true, the end is written only on the own row of the lock, as one that names a version (ended(); P2 A1), also where by_hand() gives no lines.
	 * @param bool   $named Whether $why names the new version at the target (the sentence of rebased(); Z5, ended()); the end is then written only on the own row as well.
	 * @param int    $cut   The lines of by_hand() left out at its head: 1 where the proof read again failed (after_renames()), as that first line names the new version at the target and the old one in the backup; ended() is told so.
	 * @return array|WP_Error
	 */
	private static function unclear( array $in, array $plan, array $moved, $why, $whole = false, $named = false, $cut = 0 ) {
		if ( true !== $whole ) {
			$by_hand = array();
			$lines   = array(
				/* translators: %s: what happened (one or more whole sentences). */
				sprintf( __( '%s The step is unclear.', 'alphabridge-mcp' ), $why ),
				/* translators: %d: run number. */
				sprintf( __( '1. To go back, call wp_site_revert action=plan with run_id %d.', 'alphabridge-mcp' ), $in['run_id'] ),
			);
			if ( '' !== (string) $moved['guide'] ) {
				/* translators: %s: the instruction of the swap on the server (absolute path of a file). */
				$lines[] = sprintf( __( '2. Where this site answers no request any more, or where 1. is refused on this site (wp_site_revert says why): in a shell on the server, open the file %s and run the command its first lines point to. The command contains checks; where it does not print OK, stop.', 'alphabridge-mcp' ), $moved['guide'] );
			}
			/* translators: %s: the folder or file of the unit (absolute path). */
			$lines[] = sprintf( __( 'Target: %s', 'alphabridge-mcp' ), $plan['target'] );
			/* translators: %s: the place of the backup of the old version (absolute path). */
			$lines[] = sprintf( __( 'Backup: %s', 'alphabridge-mcp' ), $plan['old']['path'] );
			$message = implode( "\n", $lines );
		} else {
			$by_hand = array_slice( self::by_hand( $in, $plan ), $cut );
			/* translators: 1: what happened (one or more whole sentences), 2: run number. */
			$message = sprintf( __( '%1$s The step is unclear. The way back of this run puts the old version back (wp_site_revert action=plan with run_id %2$d). Where this site answers no request any more, or where that way back is refused on this site (wp_site_revert says why), put it back by hand in a shell on the server, as the lines below say:', 'alphabridge-mcp' ), $why, $in['run_id'] ) . "\n" . implode( "\n", $by_hand );
		}
		return self::ended(
			$in,
			'unclear',
			$moved['journal'],
			array(
				'message' => $message,
				'target'  => $plan['target'],
				'backup'  => $plan['old']['path'],
				'mark'    => $moved['mid'],
				'guide'   => $moved['guide'],
				'by_hand' => $by_hand,
			),
			$named || true === $whole,
			$cut
		);
	}

	/**
	 * The step of the swap ended, from begun: its state, journal and result
	 * in one write (the journal through the seam). Where that write fails,
	 * the refusal says that the end could not be recorded and names the
	 * status of the run and the ways on from there; ended() does not read
	 * the step itself again, but the error of the run it passes on can name
	 * the state the run read there. An end
	 * that names a version at the target (done, failed, unclear where
	 * $named) is written only on this request's own row of the lock for
	 * changes (Z5), so is an unclear end after both proofs (unclear(), P2
	 * A1). With that wish the refusal never holds the message of the step,
	 * which names a version (B1 A4, A5): where the run answers with the code
	 * ab_mcp_sync_run_lock_lost (Falle 1), its code and sentence; any other
	 * end not recorded (also a step moved on under a row not its own) the
	 * refusal of the journal with the sentence and data of its error; then,
	 * as far as the result has them, the target, the backup and the
	 * commands by hand without their first line, which names the versions,
	 * or else the instruction of the mark (of the result, or else $guide).
	 *
	 * @param array  $in      The arguments.
	 * @param string $state   done, failed or unclear.
	 * @param array  $journal The journal.
	 * @param array  $result  The result, with its message.
	 * @param bool   $named   For unclear: whether it is written only on the own row (its message names the new version at the target, or both proofs were whole; unclear()).
	 * @param int    $cut     The lines unclear() left out at the head of by_hand already: 1 or 0.
	 * @param string $guide   For done: the file of the instruction of the mark (rename_marked()), read only for the refusal of an end not recorded with the wish whose result has no guide; the step does not take it.
	 * @return array|WP_Error next.
	 */
	private static function ended( array $in, $state, array $journal, array $result, $named = false, $cut = 0, $guide = '' ) {
		$own   = 'unclear' !== $state || $named;
		$saved = self::calls()->journal(
			$in['run_id'],
			$in['unit']['seq'],
			array(
				'state'  => $state,
				'parts'  => $journal,
				'result' => $result,
			),
			'begun',
			$own
		);
		if ( true !== $saved ) {
			if ( ! $own ) {
				/* translators: 1: what the step did (one or more whole sentences), 2: step number, 3: the error of the database, or nothing. */
				return self::refusal( 'ab_mcp_sync_run_journal', sprintf( __( '%1$s The end of step %2$d could not be recorded (%3$s). Ask for the status of the run (wp_site_push action=status): where it shows the run interrupted, wp_site_revert action=plan with this run_id goes on from there, or a person closes it as checked on the page AlphaBridge → Staging.', 'alphabridge-mcp' ), $result['message'], $in['unit']['seq'], is_wp_error( $saved ) ? $saved->get_error_message() : '-' ) );
			}
			// With the wish (B1 A4, A5): never the message of the step.
			$error = is_wp_error( $saved ) ? $saved : new WP_Error( 'ab_mcp_sync_run_journal', '-' );
			/* translators: 1: what the step did (one or more whole sentences), 2: step number, 3: the error of the database, or nothing. */
			$said    = 'ab_mcp_sync_run_lock_lost' === $error->get_error_code() ? $error : new WP_Error( 'ab_mcp_sync_run_journal', ltrim( sprintf( __( '%1$s The end of step %2$d could not be recorded (%3$s). Ask for the status of the run (wp_site_push action=status): where it shows the run interrupted, wp_site_revert action=plan with this run_id goes on from there, or a person closes it as checked on the page AlphaBridge → Staging.', 'alphabridge-mcp' ), '', $in['unit']['seq'], $error->get_error_message() ) ), $error->get_error_data() );
			$result += array(
				'by_hand' => array(),
				'guide'   => $guide,
			);
			$lines   = array( $said->get_error_message() );
			$places  = array(
				/* translators: %s: the folder or file of the unit (absolute path). */
				'target' => __( 'Target: %s', 'alphabridge-mcp' ),
				/* translators: %s: the place of the backup of the old version (absolute path). */
				'backup' => __( 'Backup: %s', 'alphabridge-mcp' ),
			);
			foreach ( array_intersect_key( $places, $result ) as $key => $line ) {
				$lines[] = sprintf( $line, $result[ $key ] );
			}
			$by_hand = array_slice( $result['by_hand'], 1 - $cut );
			if ( array() !== $by_hand ) {
				/* translators: %d: run number. */
				$lines[] = sprintf( __( 'To go back, call wp_site_revert action=plan with run_id %d. Where this site answers no request any more, run the commands below in a shell on the server. They check inodes and free paths, not what the files hold: before the first move, confirm that the target and the backup hold what you expect; where a check does not print OK, or what they hold is unclear, stop.', 'alphabridge-mcp' ), $in['run_id'] );
				$lines   = array_merge( $lines, $by_hand );
			} elseif ( '' !== (string) $result['guide'] ) {
				/* translators: %s: the instruction of the swap on the server (absolute path of a file). */
				$lines[] = sprintf( __( 'Where this site answers no request any more: open the file %s where it can be reached, begin with its check that only reads, and take the section that clearly fits. Its commands check inodes and free paths, not what the files hold: confirm what the target and the backup hold apart before anything is moved; where that is unclear, no section fits, or a check does not print OK, stop.', 'alphabridge-mcp' ), $result['guide'] );
			}
			return new WP_Error( $said->get_error_code(), implode( "\n", $lines ), $said->get_error_data() );
		}
		AB_MCP_Sync_Run::touch( $in['run_id'] );
		return array( 'next' => $result['message'] );
	}

	/**
	 * The commands of the way by hand after both renames (the new version
	 * at the target, the old one in the backup): the section
	 * [nach-den-umbenennungen] of the instruction of the mark
	 * (AB_MCP_Protected_Store::guide(), the one place that writes them),
	 * made from the same trees by the store (named_by_swap(): the swap gets
	 * no folder of the store itself), so that the answer carries them after the
	 * mark is closed and its folder gone (a day later,
	 * AB_MCP_Protected_Store::cleanup()). Only for an answer whose proofs
	 * are whole (close()): the swap done, or unclear after both proofs.
	 *
	 * @param array $in   The arguments.
	 * @param array $plan plan_of().
	 * @return string[] Its lines (what to check, then the command); none where the store is not decided.
	 */
	private static function by_hand( array $in, array $plan ) {
		$named = AB_MCP_Protected_Store::named_by_swap(
			array(
				'begun'  => 0,
				'active' => array(),
			) + self::mark_of( $in, $plan )
		);
		if ( is_wp_error( $named ) ) {
			return array();
		}
		$lines = explode( "\n", $named['guide'] );
		$at    = array_search( '[nach-den-umbenennungen]', $lines, true );
		$end   = count( $lines );
		$out   = array();
		for ( $i = false === $at ? $end : $at + 1; $i < $end && '' !== $lines[ $i ]; $i++ ) {
			$out[] = $lines[ $i ];
		}
		return $out;
	}

	/* -------------------------------------------------------- the way back */

	/**
	 * The journal of a swap step (row step.swap), the one reading of it: for
	 * its way back (back()) and for the check of its run
	 * (AB_MCP_Sync_Code_Ops::finding(); G3 of GitHub Codex on #155). Null
	 * where it does not read in its form, or names another unit or target.
	 *
	 * @param array|null $unit The unit of the swap step (AB_MCP_Sync_Code_Ops::item()); null where it does not read so.
	 * @param mixed      $swap The swap step as read now.
	 * @return array|null
	 */
	public static function journal_of( $unit, $swap ) {
		$journal = is_array( $unit ) && is_array( $swap ) && ( ! isset( $swap['unread'] ) || array() === $swap['unread'] ) ? AB_MCP_Store_Inputs::read( 'step.swap', $swap['parts'] ) : null;
		if ( null === $journal || $unit['kind'] !== $journal['unit']['kind'] || $unit['ref'] !== $journal['unit']['ref'] || AB_MCP_Sync_Code_Stage::target( $unit['kind'], $unit['ref'] ) !== $journal['target'] ) {
			return null;
		}
		return $journal;
	}

	/**
	 * The way back of a swap (plan Z22, Z20b; N12), reached only through the
	 * one entrance AB_MCP_Sync_Code_Ops::back(). plan and continue: the step
	 * as the preview shows it, with each plugin it activates again or leaves
	 * inactive (on_again(), Z43), and the entry of the way back, which takes
	 * accept only for a plugin that ran when the swap began; revert:
	 * restore(); checked: closed_checked(). A swap whose journal is not of
	 * the form of its row step.swap, or names another unit or target, is
	 * not known: no way back is planned on it, it is not closed as checked,
	 * and a step of the way back on it fails with nothing moved.
	 *
	 * @param string     $at     plan, continue, revert or checked.
	 * @param array      $run    The run (for continue and revert: of the way back).
	 * @param array      $step   A write step of the run (plan, checked), else a step of the way back.
	 * @param array|null $unit   The unit of the swap step (AB_MCP_Sync_Code_Ops::item()); null where it does not read so.
	 * @param mixed      $swap   The swap step as read now.
	 * @param bool       $accept plan: the step is in accept of wp_site_revert.
	 * @return array|true|WP_Error
	 */
	public static function back( $at, array $run, array $step, $unit, $swap, $accept = false ) {
		$journal = self::journal_of( $unit, $swap );
		if ( null === $journal ) {
			// A step of the way back whose entry does not read back names
			// none: the sentence names that step itself (rest of B4).
			$what = 'plan' === $at ? array( 'forward_seq' => $step['seq'] ) : (array) $step['parts'];
			/* translators: 1: step number, 2: run number. */
			$no = sprintf( __( 'Step %1$d of run %2$d does not read as a swap of code wrote it (its unit in the plan of the run, or its journal), so no way back is planned or run on it and nothing of it is put back. Check the unit by hand in wp-admin, or with the lines the answer of its swap named (wp_site_push action=status) or, where its mark is still open, its instruction.', 'alphabridge-mcp' ), (int) ( $what['forward_seq'] ?? $step['seq'] ), (int) ( $what['forward_run'] ?? $run['run_id'] ) );
			// The way of the other steps only where it is open: a plan takes
			// steps; the continuation, the step of the way back and way (a)
			// take the same refusal again (skeptic E1, B3).
			if ( 'plan' === $at ) {
				/* translators: %d: step number. */
				$no .= ' ' . sprintf( __( 'To plan the way back of the other steps that wrote, pass steps without %d.', 'alphabridge-mcp' ), (int) $step['seq'] );
			}
			if ( 'revert' !== $at ) {
				return self::refusal( 'code:journal_unknown', $no );
			}
			$failed = self::calls()->journal( (int) $run['run_id'], (int) $step['seq'], array( 'state' => 'failed', 'result' => array( 'message' => $no ) ), 'planned' );
			return true === $failed ? array( 'next' => $no ) : $failed;
		}
		if ( 'revert' === $at ) {
			return self::restore( $run, $step, $unit, $journal, $swap );
		}
		if ( 'checked' === $at ) {
			return self::closed_checked( $unit, $journal, $swap, (int) $run['run_id'] );
		}
		$took = ( $accept || ! empty( $step['parts']['accept'] ) ) && array() !== $journal['active'];
		return array(
			'object' => null,
			'shown'  => array(
				'seq'      => (int) $step['seq'],
				'state'    => $step['state'],
				'kind'     => $unit['kind'],
				'live_ref' => $unit['ref'],
				'will'     => 'begun' === $step['state'] && 'continue' === $at ? 'stays' : ( 'done' === $step['state'] ? 'back' : 'back where own' ),
				'target'   => $journal['target'],
				'backup'   => $journal['old']['path'],
				'activate' => self::on_again( $journal, $unit['ref'], $took, (int) $swap['seq'], false ),
			) + ( 'plan' === $at ? array( 'op' => 'swap', 'pair_id' => $unit['pair_id'], 'parts' => array() ) : array( 'forward_seq' => (int) $swap['seq'] ) ),
			'live'   => array(),
			'item'   => array(
				'forward_run' => (int) $swap['run_id'],
				'forward_seq' => (int) $swap['seq'],
			) + ( $took ? array( 'accept' => true ) : array() ),
		);
	}

	/**
	 * The step of the way back of a swap (Z22): the rights of E10 for the
	 * operation of the unit (question 5 of part E; the refusal of rights()
	 * names a takeover and its abort, so the way back says its own), then
	 * the lock for changes as run() takes it; a refusal changes nothing and
	 * the step stays planned. Where another engine holds the name code,
	 * engine() gives a WP_Error: it is the answer as it is, as in run()
	 * (skeptic E1, C2), never a refusal of the rights.
	 *
	 * @param array $run     The run of the way back.
	 * @param array $step    Its step.
	 * @param array $unit    The unit of the swap step (item()).
	 * @param array $journal The journal of the swap (row step.swap).
	 * @param array $swap    The swap step.
	 * @return array|WP_Error
	 */
	private static function restore( array $run, array $step, array $unit, array $journal, array $swap ) {
		$engine = AB_MCP_Sync_Code_Kind::engine();
		if ( ! $engine instanceof AB_MCP_Sync_Code_Kind ) {
			return $engine;
		}
		$rights = $engine->rights( $unit['unit_op'], $unit['kind'] . ':' . $unit['ref'] );
		if ( true !== $rights ) {
			$data = is_wp_error( $rights ) ? $rights->get_error_data() : null;
			/* translators: 1: kind of the unit, as the tools name it (plugin, theme), 2: its name, 3: the capability of WordPress or the code of the refusal, as the code names it (update_plugins, code:file_mods, …). */
			return self::refusal( is_wp_error( $rights ) ? $rights->get_error_code() : 'code:rights_unknown', sprintf( __( 'The %1$s %2$s is not put back: this account or this site may not change its files (%3$s), and the step of the way back stays planned. Give that right and call wp_site_revert action=next again, or put the old version back by hand with the lines the answer of its swap named (wp_site_push action=status) or, where its mark is still open, its instruction.', 'alphabridge-mcp' ), $unit['kind'], $unit['ref'], is_array( $data ) && isset( $data['capability'] ) ? (string) $data['capability'] : ( is_wp_error( $rights ) ? $rights->get_error_code() : '-' ) ) );
		}
		$taken = self::take();
		if ( true !== $taken ) {
			return $taken;
		}
		try {
			$answer = self::restored( $run, $step, $unit, $journal, $swap );
		} finally {
			$kept = self::release();
		}
		if ( array() === $kept ) {
			return $answer;
		}
		return is_wp_error( $answer ) ? self::with_kept( $answer, $kept ) : array( 'next' => $answer['next'] . self::kept_note( $kept ) );
	}

	/**
	 * The step of the way back under the lock (Z22, Z20b, Z13). Done only
	 * where close() with kept proved the old version at the target; a mark
	 * that is gone (its folder a day after it closed) or not found leaves
	 * that proof alone (GRENZEN-CODE.md, G-5-14). Anything else ends the step
	 * unclear with what this call did (option B). Either way the pair of
	 * the unit becomes unclear (question 3 A of part E).
	 *
	 * @param array $run     The run of the way back.
	 * @param array $step    Its step.
	 * @param array $unit    The unit of the swap step.
	 * @param array $journal The journal of the swap.
	 * @param array $swap    The swap step.
	 * @return array|WP_Error
	 */
	private static function restored( array $run, array $step, array $unit, array $journal, array $swap ) {
		$in    = array(
			'run_id' => (int) $run['run_id'],
			'unit'   => array(
				'kind' => $unit['kind'],
				'ref'  => $unit['ref'],
				'seq'  => (int) $step['seq'],
			),
			'until'  => self::until(),
		);
		if ( 0.0 === $in['until'] ) {
			return self::clock_refusal();
		}
		// The store decided before the journal begun, as read_deadline() decides
		// it before its deadline (R12), also where the target is empty:
		// moved_back() reads the backup under the deadline of this call
		// (in_backup()), and such a reader never decides it. Where there is
		// none, its refusal as it is: nothing is written or moved, and the step
		// stays planned (finding 4636576533).
		if ( ! AB_MCP_Protected_Store::available() ) {
			return AB_MCP_Protected_Store::refusal();
		}
		// The place of the new version before the journal begun, as the swap
		// takes the place of its backup (skeptic E1, B1): where the store
		// refuses it, nothing is written and the step stays planned, so the
		// next call tries again. Only where the target is not empty; the store
		// is decided above in either case.
		$slot  = true === self::place_empty( $journal['target'] ) ? null : AB_MCP_Protected_Store::open( 'backups', array( 'run_id' => $in['run_id'], 'label' => 'back-' . $in['run_id'] . '-' . $in['unit']['seq'] ) );
		$slot  = is_string( $slot ) ? AB_MCP_Protected_Store::put_tree( 'backups', $slot, basename( $journal['target'] ), $journal['target'] ) : $slot;
		if ( is_wp_error( $slot ) ) {
			return $slot;
		}
		// The lock checked and kept fresh in an UPDATE, after 0 rows by the row
		// read, right before the journal begins, after the place (Z3; part 4-2 of the
		// lock): where keep_lock() refuses that refresh, the place stays as after a
		// journal refused, and this call moves nothing and leaves the step as it is.
		// That holds for the refresh only: the journal is written without asking for
		// the own row, so a takeover after a confirmed refresh is not seen here.
		if ( true !== self::calls()->keep_lock() ) {
			return self::lock_not_own();
		}
		$begun = self::calls()->journal( $in['run_id'], $in['unit']['seq'], array( 'state' => 'begun' ), 'planned' );
		if ( true !== $begun ) {
			return $begun;
		}
		$moved   = self::moved_back( $in, $journal, $slot );
		$opcache = isset( $moved['fault'] ) || ! $moved['moved'] ? array() : self::invalidated( $journal['target'], $in['until'] );
		if ( is_wp_error( $opcache ) ) {
			$moved['fault'] = $opcache->get_error_message() . ' ' . __( 'Have OPcache of this site cleared at the host, or PHP restarted (PHP-FPM or the web server), so that PHP runs the files that are at the target now.', 'alphabridge-mcp' );
		}
		$closed = isset( $moved['fault'] ) ? true : self::close( 'kept', $in, $journal, self::mark_id( $swap ) );
		if ( is_wp_error( $closed ) && 'ab_mcp_store_no_mark' !== $closed->get_error_code() ) {
			$moved['fault'] = $closed->get_error_message();
		}
		$pair = null === $unit['pair_id'] ? null : AB_MCP_Sync_Pairs::get( $unit['pair_id'] );
		if ( is_array( $pair ) && 'active' === $pair['state'] ) {
			AB_MCP_Sync_Pairs::set_state( $unit['pair_id'], 'unclear', AB_MCP_Sync_Pairs::snapshot_hash( AB_MCP_Sync_Pairs::snapshot( $unit['pair_id'] ) ) );
		}
		if ( ! isset( $moved['fault'] ) ) {
			/* translators: 1: kind of the unit, as the tools name it (plugin, theme), 2: its name, 3: the folder or file of the unit (absolute path). */
			$message = sprintf( __( 'The %1$s %2$s is in its old version at %3$s, proved there (device, inode and hash). What the new version wrote into the database while it ran stays as it is; confirm the pair of the unit anew (wp_site_pairs) before its next takeover.', 'alphabridge-mcp' ), $unit['kind'], $unit['ref'], $journal['target'] );
			// Only now, on the old version proved at the target (Z25).
			$message = implode( ' ', array_merge( array( $message ), self::on_again( $journal, $unit['ref'], ! empty( $step['parts']['accept'] ), (int) $swap['seq'], true ) ) );
			// A theme read in this call as not active (WordPress switches
			// away from a theme whose folder it misses), with the way; no
			// switch claimed, and nothing where it is not read (option B;
			// part F, question 2 A; the word active as V4, skeptic F2+G, C2).
			if ( 'theme' === $unit['kind'] && false === self::runs( 'theme', $unit['ref'] ) ) {
				/* translators: %s: the name of the theme (its folder). */
				$message .= ' ' . sprintf( __( 'The theme %s is not active on this site now (neither the theme of this site nor its parent); where it, or a child theme of it, was active before the swap, switch back to that theme in wp-admin (Appearance → Themes).', 'alphabridge-mcp' ), $unit['ref'] );
			}
			// The proof of close() read again after the last calls on the
			// files (close_mark(), the activation of a plugin, which runs its
			// code), before the end that names the old version at the target;
			// where it fails, the step is unclear as after any fault (A1,
			// G-5-24).
			$again = self::proved_now( $in, $journal, 'old' );
			if ( is_wp_error( $again ) ) {
				$moved['fault'] = $again->get_error_message();
			}
		}
		if ( isset( $moved['fault'] ) ) {
			$named   = AB_MCP_Protected_Store::named_by_swap();
			$message = implode(
				"\n",
				array(
					/* translators: 1: what happened (one or more whole sentences), 2: run number, 3: step number, 4: the folder of the marks of the protected store (absolute path). */
					sprintf( __( '%1$s The step of the way back is unclear: nothing more of the unit is moved by itself; check it by hand, then confirm its pair anew (wp_site_pairs). Where the mark of its swap (run %2$d, step %3$d) is still open in %4$s, its instruction there says how to put the old version back in a shell on the server.', 'alphabridge-mcp' ), $moved['fault'], (int) $swap['run_id'], (int) $swap['seq'], is_wp_error( $named ) ? 'the protected store' : $named['marks'] ),
					/* translators: %s: the folder or file of the unit (absolute path). */
					sprintf( __( 'Target: %s', 'alphabridge-mcp' ), $journal['target'] ),
					/* translators: %s: the place of the backup of the old version (absolute path). */
					sprintf( __( 'Backup: %s', 'alphabridge-mcp' ), $journal['old']['path'] ),
				)
			);
		}
		return self::ended(
			$in,
			isset( $moved['fault'] ) ? 'unclear' : 'done',
			$step['parts'],
			array(
				'message' => $message,
				'target'  => $journal['target'],
				'backup'  => $journal['old']['path'],
				'place'   => $moved['place'] ?? null,
				'opcache' => is_array( $opcache ) ? count( $opcache ) : 0,
			)
		);
	}

	/**
	 * What the way back of a swap moves, on what is read now (Z22;
	 * questions 1 B and 4 of part E). The target missing, or holding the new
	 * version the swap left there, and the old one whole in the backup: the
	 * old version back to the target, the new one first into a group of its
	 * own in the backups of this run, which lives as long as they do. The
	 * old version at the target already: nothing moves. Where the second
	 * rename fails, the new one goes back, as in rename_marked() (F35); the
	 * answer names only that a rename failed (option B), and the result of
	 * the step the place where the new version stays when it could not go
	 * back (skeptic E1, B5).
	 *
	 * @param array      $in   The step of the way back: run_id, unit (kind, ref, seq), until.
	 * @param array      $plan The journal of the swap.
	 * @param array|null $slot The place of the new version (put_tree(), taken before the step began); null where the target was empty.
	 * @return array moved (whether the old version was put back now: then OPcache for the target) and place (of the new version), or fault (what happened in this call).
	 */
	private static function moved_back( array $in, array $plan, $slot ) {
		$new = null === $slot ? true : self::at_target( $in, $plan, 'new' );
		if ( true !== $new ) {
			return true === self::at_target( $in, $plan, 'old' ) ? array( 'moved' => false ) : array( 'fault' => $new->get_error_message() );
		}
		$intact = self::in_backup( $plan['old'], $in['until'] );
		if ( true !== $intact ) {
			return array( 'fault' => $intact->get_error_message() );
		}
		$failed = array( 'fault' => __( 'A rename of the way back failed (rename() failed, or the place was not free).', 'alphabridge-mcp' ) );
		if ( null === $slot ) {
			return self::move( $plan['old']['path'], $plan['target'] ) ? array( 'moved' => true ) : $failed;
		}
		if ( ! self::move( $plan['target'], $slot['path'] ) ) {
			return $failed;
		}
		if ( ! self::move( $plan['old']['path'], $plan['target'] ) ) {
			return self::move( $slot['path'], $plan['target'] ) ? $failed : $failed + array( 'place' => $slot['path'] );
		}
		return array(
			'moved' => true,
			'place' => $slot['path'],
		);
	}

	/**
	 * The plugins a way back activates again (Z25, Z43): each main file that
	 * ran when the swap began (its journal, as its mark names them). With
	 * accept of the way back, by a step whose old version is proved at the
	 * target ($switch), through AB_MCP_Activation_Guard::plugin() alone,
	 * which reads whether it is active and activates it with its activation
	 * routine and its test requests; its refusal or warning as it is, one
	 * it finds active unsaid. Else (the preview, or without accept) each one
	 * not read as active now is named: with accept as one the way back
	 * activates, without it as staying inactive, with the way. A theme names
	 * none: a switch of the theme is not put back (G-5-15).
	 *
	 * @param array  $journal The journal of the swap.
	 * @param string $ref     The plugin.
	 * @param bool   $accept  Its step takes accept.
	 * @param int    $seq     The swap step.
	 * @param bool   $switch  Activate (the step of the way back), else only say what it will do (the preview).
	 * @return string[] What happens to each main file, by its name.
	 */
	private static function on_again( array $journal, $ref, $accept, $seq, $switch ) {
		$said = array();
		$now  = (array) self::active_mains( $ref );
		foreach ( $journal['active'] as $main ) {
			$on = $accept && $switch ? AB_MCP_Activation_Guard::plugin( $main ) : array( 'already_active' => in_array( $main, $now, true ) );
			if ( is_wp_error( $on ) ) {
				/* translators: 1: why the activation was refused or taken back (one or more whole sentences), 2: the main file of a plugin (akismet/akismet.php). */
				$said[ $main ] = sprintf( __( '%1$s So the way back leaves the plugin %2$s inactive: activate it in wp-admin (Plugins → Activate) or with wp_activate_plugin.', 'alphabridge-mcp' ), $on->get_error_message(), $main );
			} elseif ( ! empty( $on['already_active'] ) ) {
				continue;
			} elseif ( ! $accept ) {
				/* translators: 1: the main file of a plugin (akismet/akismet.php), 2: the number of the swap step. */
				$said[ $main ] = sprintf( __( 'The plugin %1$s ran when its swap began and is not read as active now, and step %2$d is not in accept of its way back (wp_site_revert action=plan), so the way back leaves it inactive. Activate it in wp-admin (Plugins → Activate) or with wp_activate_plugin; either runs its activation routine.', 'alphabridge-mcp' ), $main, $seq );
			} else {
				$said[ $main ] = $switch
					/* translators: %s: the main file of a plugin (akismet/akismet.php). */
					? sprintf( __( 'The plugin %s is active again, with its activation routine, checked like an update (wp_activate_plugin).', 'alphabridge-mcp' ), $main ) . ( isset( $on['warning'] ) ? ' ' . $on['warning'] : '' )
					/* translators: %s: the main file of a plugin (akismet/akismet.php). */
					: sprintf( __( 'The plugin %s ran when its swap began and is not read as active now: once its old version is proved at the target, the way back activates it again with its activation routine, checked like an update (wp_activate_plugin).', 'alphabridge-mcp' ), $main );
			}
		}
		return $said;
	}

	/**
	 * Way (a) for a swap step left begun, or a step of its way back (plan
	 * Z20a, Z20b; question 2 of part E): a person closes its run as checked
	 * only where, read now and under the lock for changes, the target holds
	 * the new version and the backup the old one whole (close() with swap),
	 * or the target the old version (close() with kept); the mark closes.
	 * Else the refusal with the way back and the way by hand, before
	 * AB_MCP_Sync_Run::close_checked() writes anything; the run stays
	 * interrupted. A mark that is gone leaves the proof alone (G-5-14). The
	 * refusal names the run that is closed, for a run of the way back of
	 * its own that run, not the one that wrote (skeptic E1b, B2).
	 *
	 * @param array $unit    The unit of the swap step.
	 * @param array $journal The journal of the swap.
	 * @param array $swap    The swap step.
	 * @param int   $run_id  The run closed as checked.
	 * @return true|WP_Error
	 */
	private static function closed_checked( array $unit, array $journal, array $swap, $run_id ) {
		$in    = array(
			'run_id' => (int) $swap['run_id'],
			'unit'   => array(
				'kind' => $unit['kind'],
				'ref'  => $unit['ref'],
				'seq'  => (int) $swap['seq'],
			),
			'until'  => self::until(),
		);
		$locked = self::take();
		if ( true !== $locked ) {
			return $locked;
		}
		try {
			$mid    = self::mark_id( $swap );
			$which  = 'new';
			$closed = self::close( 'swap', $in, $journal, $mid );
			if ( is_wp_error( $closed ) && 'code:close_target' === $closed->get_error_code() ) {
				$which  = 'old';
				$closed = self::close( 'kept', $in, $journal, $mid );
			}
		} finally {
			$kept = self::release();
		}
		if ( ! is_wp_error( $closed ) || 'ab_mcp_store_no_mark' === $closed->get_error_code() ) {
			// The version close() proved, read again after close_mark() and
			// discard_files(), before the run is closed as checked on it; a
			// mark that is gone left that proof standing (A1, G-5-24).
			$closed = self::proved_now( $in, $journal, $which );
		}
		if ( true === $closed ) {
			return true;
		}
		$store = AB_MCP_Protected_Store::named_by_swap();
		/* translators: 1: what failed (one or more whole sentences), 2: run number, 3: kind of the unit, as the tools name it (plugin, theme), 4: its name, 5: the folder of the marks of the protected store (absolute path), 6: the run of the swap, 7: its step. */
		return self::refusal( 'code:checked', sprintf( __( '%1$s So run %2$d is not closed as checked: that takes the old version of the %3$s %4$s proved at its target, or the new one there and the old one whole in the backup. Nothing was written, and the run stays interrupted. Take its way back (wp_site_revert action=plan with run_id %2$d). Where the mark of its swap (run %6$d, step %7$d) is still open in %5$s, its instruction there says how to put the old version back in a shell on the server; then close it as checked again.', 'alphabridge-mcp' ), $closed->get_error_message(), $run_id, $unit['kind'], $unit['ref'], is_wp_error( $store ) ? 'the protected store' : $store['marks'], (int) $swap['run_id'], (int) $swap['seq'] ) . self::kept_note( $kept ) );
	}

	/**
	 * The mark of a swap step, as the store lists it by run and step (a
	 * swap interrupted before its result names none); null where none is
	 * found or the marks are not listed (G-5-14).
	 *
	 * @param array $swap The swap step.
	 * @return string|null
	 */
	private static function mark_id( array $swap ) {
		$marks = AB_MCP_Protected_Store::marks();
		foreach ( is_array( $marks ) ? $marks['marks'] : array() as $mark ) {
			if ( (int) $mark['run_id'] === (int) $swap['run_id'] && (int) $mark['seq'] === (int) $swap['seq'] ) {
				return (string) $mark['mid'];
			}
		}
		return null;
	}

	/**
	 * The device of a path now, a whole number; null where it is not read.
	 *
	 * @param string $how  stat or lstat.
	 * @param string $path The path.
	 * @return int|null
	 */
	private static function device( $how, $path ) {
		$stat = 'lstat' === $how ? self::calls()->lstat( $path ) : self::calls()->stat( $path );
		return is_array( $stat ) && isset( $stat['dev'] ) && is_int( $stat['dev'] ) ? $stat['dev'] : null;
	}

	/**
	 * The time now where the call has the time it needs; else the refusal
	 * (code:means), or code:clock where the time is not measured.
	 *
	 * @param string $kind  plugin or theme.
	 * @param string $ref   The unit.
	 * @param float  $until When the swap has to be over.
	 * @param float  $need  Seconds needed from now.
	 * @param float  $took  Seconds the test requests before took (0 before them).
	 * @return float|WP_Error
	 */
	private static function time_left( $kind, $ref, $until, $need, $took ) {
		$now = self::clock();
		if ( null === $now ) {
			return self::clock_refusal();
		}
		if ( $until - $now < $need ) {
			/* translators: 1: kind of the unit, as the tools name it (plugin, theme), 2: its name, 3: seconds left, 4: seconds needed, 5: seconds the test requests before took. */
			return self::refusal( 'code:means', sprintf( __( 'This call has %3$s seconds left, and the swap of the %1$s %2$s needs %4$s from here (a margin of twice the test requests before it, which took %5$s seconds, and a reserve, kept for the swap), so it is not swapped in this call. Call action=next again; where it keeps failing, ask the host for a longer time limit of PHP (max_execution_time), or update the unit by hand in wp-admin.', 'alphabridge-mcp' ), $kind, $ref, number_format( max( 0, $until - $now ), 1, '.', '' ), number_format( $need, 1, '.', '' ), number_format( $took, 1, '.', '' ) ) );
		}
		return $now;
	}

	/**
	 * The time within one call, for the budget of a swap only: microtime(
	 * true ), or the clock of a test. A value that is no finite number is
	 * unknown (null): the swap does not go on (a named exception of the
	 * time() guard: budgets within a request; times across requests only
	 * through AB_MCP_Sync_Run::now()).
	 *
	 * @return float|null Seconds.
	 */
	private static function clock() {
		$now = null !== self::$clock ? call_user_func( self::$clock ) : microtime( true );
		return is_float( $now ) && is_finite( $now ) ? $now : null;
	}

	/**
	 * @return WP_Error The time of the call could not be measured.
	 */
	private static function clock_refusal() {
		return self::refusal( 'code:clock', __( 'The time of this call could not be measured, so the unit is not swapped. Call action=next again.', 'alphabridge-mcp' ) );
	}

	/**
	 * @param string $code    Code.
	 * @param string $message Why, with the way.
	 * @return WP_Error
	 */
	private static function refusal( $code, $message ) {
		return new WP_Error( $code, $message );
	}
}
