<?php
/**
 * The takeover as a person sees it and acts on it (Z8, decision 35 of the
 * plan of 01.11.2026, branch 12), and what wp_staging_status reports of it
 * (transfer).
 *
 * WHAT IS READ, for the section «Takeover» of the page «Staging» (view())
 * and for wp_staging_status (status()), from the classes the tools use and
 * nothing counted again: the anchor of the key of the staging site, active
 * or prepared, with its fingerprint (AB_MCP_Sync_Anchor); the proof of the
 * protected store with the rule for the host (AB_MCP_Protected_Store::
 * proof(); the page only, as the proof may renew its record); the last
 * report of differences (AB_MCP_Sync_Report::latest()); the runs with their
 * state, their steps and how long their backups are kept
 * (AB_MCP_Sync_Run, AB_MCP_Sync_Schema::backup_rows()); an interrupted run
 * with its journal, its parts with their states and the rest (decision 18);
 * the way back of a closed run pair by pair (AB_MCP_Sync_Revert::
 * plan_for_person()); the pairs of the source of the confirmed key
 * (AB_MCP_Sync_Pairs::page_source()); the moments M1 to M3
 * (AB_MCP_Transfer_Moments).
 *
 * WHAT A PERSON DOES here, each behind its own nonce and manage_options in
 * AB_MCP_Admin, each through the class the tool goes through (no second way
 * of writing), and each that changes a run under the lock of the write
 * boundary (AB_MCP_Sync_Run::under_lock(), inside those classes): abort an
 * open run (AB_MCP_Sync_Engine::abort(); decision 15: a person with
 * manage_options may abort in wp-admin); close an interrupted run as
 * checked (AB_MCP_Sync_Run::close_checked(), way (a) of decision 18); take
 * one pair of a closed run back (AB_MCP_Sync_Revert::begin_for_person(),
 * then action=next as the tool goes on, until the run of the way back is
 * closed); go on with a way back this person began (AB_MCP_Sync_Revert::
 * call(), action=next); discard a pair (AB_MCP_Sync_Pairs_Tool::call(),
 * action=discard). A form carries the state the page showed (the state a
 * token binds for the tool), and nothing is done where it changed since.
 *
 * THE OPEN SWAPS OF PLUGINS AND THEMES (Z8b branch 10): where an add-on
 * fills the entrance (admit()), wp_staging_status names what it reads
 * (code()) and its card on the page names them; where none does, Free reads
 * them itself (swaps(): of the store only AB_MCP_Protected_Store::
 * marks_recorded()) for wp_staging_status and for a block of the page
 * (swaps_shown()), never both; each with where its versions are, in the
 * sentence the head of its instruction gives that case, and the way.
 *
 * wp_staging_status reads only, as before: status() changes nothing, not
 * even the state of a run, which a reading call of a run settles
 * (AB_MCP_Sync_Run::settle()); a step begun whose request ended is named as
 * such, and the next call that changes the run takes it as interrupted.
 *
 * What a person reads on the page, and the way status() gives, is in
 * gettext calls with the text domain alphabridge-mcp and translated in the
 * nine bundled languages (branch 13, text/z8), as are the outcomes of the
 * forms and the refusals of the page's own checks. The refusals of the
 * tools a form goes through (AB_MCP_Sync_Run, AB_MCP_Sync_Engine,
 * AB_MCP_Sync_Revert, AB_MCP_Sync_Pairs_Tool) are translated where they
 * answer a person on this page; the deeper ones stay English for now.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-staging.php';
require_once __DIR__ . '/class-transfer-moments.php';

/**
 * Class AB_MCP_Transfer
 */
final class AB_MCP_Transfer {

	/** The section «Takeover» on the page «Staging». */
	const ANCHOR = 'ab-staging-transfer';

	/** An interrupted run, at the top of the section. */
	const ANCHOR_INTERRUPTED = 'ab-staging-interrupted';

	/** The details of one run, where «Details» in the list of the runs leads. */
	const ANCHOR_RUN = 'ab-staging-run';

	/** The pairs of the source. */
	const ANCHOR_PAIRS = 'ab-staging-pairs';

	/** Runs the list shows, the newest first. */
	const RUNS = 10;

	/**
	 * Runs to act on the list shows above its page at most (pinned());
	 * further ones are counted and named with the way to them (Codex round
	 * 2 of branch 12, B).
	 */
	const PINNED = 20;

	/** Pairs one page of the list shows. */
	const PAIRS = 50;

	/** Pieces one page of the entrance of the person shows (entrance(), as PAIRS). */
	const PIECES = 50;

	/** Write steps of a run with a form of their own to take them back at most. */
	const TAKE_BACK = 50;

	/** Runs the result of the pieces of the entrance reads at most (taken(), 3 (d) of the order of the screen). */
	const RESULT_RUNS = 1000;

	/** Calls of action=next one form of the way back makes at most. */
	const NEXT_CALLS = 20;

	/** The actions of a report that a run writes. */
	const TAKEABLE = array( 'take_over', 'create' );

	/**
	 * The results of an entry of the report that show a change of the copy
	 * (stayed(), Pz of «Pro-Klick»): changed, deleted or new there, also
	 * against a change of this site, different without a pair, and
	 * AlphaBridge itself in another version on each side (own_differs, a
	 * difference found; A after Codex on ce0127a3).
	 */
	const COPY_CHANGED = array( 'changed_on_staging', 'deleted_on_staging', 'conflict', 'deleted_against_changed_live', 'deleted_live_changed_staging', 'only_staging', 'new_both', 'restored_on_staging', 'differs', 'own_differs' );

	/** The results of an entry removed on the copy, unchanged and changed on this site since. */
	const REMOVED = array( 'deleted_on_staging', 'deleted_against_changed_live' );

	/**
	 * The steps of a unit of the code that write on this site, by its op
	 * in plan.code (units(); AB_MCP_Store_Inputs::CODE_STEPS): the swap of
	 * a version, a plugin activated or deactivated, the theme chosen, a
	 * unit removed into the backup of its run. Not the stage: it changes
	 * nothing of the site (AB_MCP_Sync_Code_Stage), so it never counts as
	 * a change that stays after its unit went back.
	 */
	const LIVE_STEPS = array( 'swap', 'activate', 'deactivate', 'theme_choice', 'remove' );

	/** What a thing waits for whose way back is still open: of a new object that nothing here uses it any more, or that its staging copy says that it has it (AB_MCP_Sync_Engine::stays_for()); ended, the next click on «Undo», as the server ended two requests in it (AB_MCP_Sync_Revert::begun_again()). */
	const WAITS = array( 'used', 'copy', 'ended' );

	/**
	 * The rows with the choice of the staging version whose contents come
	 * with fetching (P2a of «Paaren», plan-paaren §6: the first 20).
	 */
	const CHOSEN = 20;

	/**
	 * The prefix of the transient that holds the outcome of a form of the
	 * section for its user, for OUTCOME_TTL seconds, until the page shows it.
	 */
	const OUTCOME = 'ab_mcp_transfer_outcome_';

	/** Seconds the outcome of a form is kept for the page. */
	const OUTCOME_TTL = 300;

	/**
	 * The entrance of the open swaps of code (admit(), Z8b branch 10): a
	 * callable of a loaded class, or null. No file of Free fills it.
	 *
	 * @var array|null
	 */
	private static $entrance = null;

	/**
	 * The classes of the takeover, loaded where they are needed (as the
	 * tools load them).
	 */
	public static function load() {
		require_once __DIR__ . '/sync/class-sync-run.php';
		require_once __DIR__ . '/sync/class-sync-engine.php';
		require_once __DIR__ . '/sync/class-sync-push.php';
		require_once __DIR__ . '/sync/class-sync-revert.php';
		require_once __DIR__ . '/sync/class-sync-report.php';
		require_once __DIR__ . '/sync/class-sync-start.php';
		require_once __DIR__ . '/sync/class-sync-pairs-tool.php';
		require_once __DIR__ . '/sync/class-sync-shown.php';
		require_once __DIR__ . '/class-transfer-all.php';
		require_once __DIR__ . '/class-put-live.php';
	}

	/* ------------------------------------------------- wp_staging_status */

	/**
	 * What wp_staging_status reports of the takeover (transfer): the side
	 * of this site; on the staging site its key; on the production site of
	 * a pair the anchor, whether the tables are there, the run that is not
	 * closed (with its journal, its parts with their states and the rest
	 * where it is interrupted, decision 18) and the way. Reads only.
	 *
	 * @return array
	 */
	public static function status() {
		self::load();
		$role = AB_MCP_Staging::role();
		if ( AB_MCP_Staging::ROLE_STAGING === $role ) {
			$key = AB_MCP_Sync_Key::answer();
			return array(
				'side' => 'staging',
				'key'  => null === $key ? null : array( 'fingerprint' => (string) $key['fingerprint'] ),
				'next' => null === $key
					? __( 'This staging site has no key yet: a person makes it on the page AlphaBridge → Staging of this site and confirms it on the production site; only then does the production site take anything over from here.', 'alphabridge-mcp' )
					: __( 'The production site takes changes over from this site: wp_site_export here makes its packages (purpose=inventory for the report, purpose=objects for a run), and the page AlphaBridge → Staging of the production site shows the report, the runs and the way back.', 'alphabridge-mcp' ),
			);
		}
		$partner = AB_MCP_Staging::ROLE_PRODUCTION === $role ? AB_MCP_Sync_Anchor::partner() : null;
		if ( ! is_string( $partner ) ) {
			$out = array(
				'side' => 'none',
				'run'  => null,
				'next' => __( 'The takeover runs on the confirmed production site paired with a staging site: a person confirms the role and the pair on the page AlphaBridge → Staging of both sites.', 'alphabridge-mcp' ),
			);
			// A run left from before the pair changed stays named, with its
			// way (Codex round 1 of branch 12, B).
			$open = self::open_or_null();
			if ( null !== $open ) {
				$out['run']  = self::run_status( $open );
				$out['next'] = $out['run']['next'] . ' ' . $out['next'];
			}
			return $out;
		}
		$out = array(
			'side'   => 'production',
			'anchor' => self::anchor(),
			'tables' => AB_MCP_Sync_Schema::available(),
			'run'    => null,
			'next'   => '',
		);
		if ( null === $out['anchor']['active'] ) {
			$out['next'] = null === $out['anchor']['prepared']
				? __( 'No key of the staging site is confirmed here: fetch it or enter its pairing code on the page AlphaBridge → Staging, compare the fingerprint with the one the staging site shows, and confirm it there. Until then nothing is taken over.', 'alphabridge-mcp' )
				: __( 'A key of the staging site is prepared but not confirmed: a person compares its fingerprint with the one the staging site shows on its page AlphaBridge → Staging, and confirms it on this site\'s page. Until then nothing is taken over.', 'alphabridge-mcp' );
			// A run needs no key to be read, aborted or closed as checked.
			$open = $out['tables'] ? self::open_or_null() : null;
			if ( null !== $open ) {
				$out['run']  = self::run_status( $open );
				$out['next'] = $out['run']['next'] . ' ' . $out['next'];
			}
			return $out;
		}
		if ( ! $out['tables'] ) {
			$out['next'] = __( 'The tables of the takeover are not there: deactivate and activate AlphaBridge in wp-admin so they are made. This works once the database user of WordPress may create tables.', 'alphabridge-mcp' );
			return $out;
		}
		$open = AB_MCP_Sync_Run::open_run();
		if ( is_wp_error( $open ) ) {
			$out['next'] = $open->get_error_message();
			return $out;
		}
		if ( null === $open ) {
			$out['next'] = AB_MCP_Sync_AI_Run::allowed()
				? __( 'No run is open. The way: the report (wp_site_diff from the packages of the staging site), the approval of the person, the takeover (wp_site_push), its check, and the way back pair by pair (wp_site_revert); the page AlphaBridge → Staging shows the last report and the runs.', 'alphabridge-mcp' )
				/* translators: %s: the address of the page AlphaBridge → Staging. */
				: sprintf( __( 'No run is open. In this edition the person puts the state of the staging site live on the page AlphaBridge → Staging with «Put this state live», which first shows what will go live; «Undo» there takes the last click back. The page: %s', 'alphabridge-mcp' ), AB_MCP_Guidance::settings_url( '', 'staging' ) );
			return $out;
		}
		$out['run']  = self::run_status( $open );
		$out['next'] = $out['run']['next'];
		return $out;
	}

	/**
	 * Put the entrance of the open swaps of code, or take it away (null)
	 * (Z8b branch 10, P1): the callable that reads them and answers in the
	 * form code() takes. As AB_MCP_Sync_Revert::admit(): only a loaded class
	 * and a method of it, public and static, takes the place; anything else
	 * leaves it empty. No file of Free fills it.
	 *
	 * @param array|null $entrance The entrance.
	 */
	public static function admit( $entrance ) {
		$call           = is_array( $entrance ) && array( 0, 1 ) === array_keys( $entrance ) && is_string( $entrance[0] ) && is_string( $entrance[1] );
		self::$entrance = $call && method_exists( $entrance[0], $entrance[1] ) && is_callable( $entrance ) ? $entrance : null;
	}

	/**
	 * What wp_staging_status reports of the takeover, and only it
	 * (AB_MCP_Tools_Staging::staging_status(); the page and its AJAX keep
	 * status()): status() as it is, and where this site is not the staging
	 * site the store as the table records it (store,
	 * AB_MCP_Protected_Store::recorded()) and the open swaps of code (code):
	 * where an entrance is here (admit()), what it reads (code()), else what
	 * Free reads itself (swaps(), Z8b branch 10, P4). Reads only; next stays
	 * as status() gives it.
	 *
	 * @param array $transfer status().
	 * @return array
	 */
	public static function for_tool( array $transfer ) {
		if ( 'staging' === ( $transfer['side'] ?? '' ) ) {
			return $transfer;
		}
		$transfer['store'] = AB_MCP_Protected_Store::recorded();
		$transfer['code']  = null === self::$entrance ? self::swaps() : self::code();
		return $transfer;
	}

	/**
	 * The answer of the entrance where it reads in its form: state read or
	 * no_store, open a list of entries of text, numbers, true or false and
	 * lists of text, unreadable a number; otherwise, and where it throws,
	 * state unknown with the sentence and the way.
	 *
	 * @return array
	 */
	private static function code() {
		try {
			$answer = call_user_func( self::$entrance );
		} catch ( Throwable $e ) {
			$answer = null;
		}
		$plain = static function ( $value ) {
			return is_string( $value ) || is_int( $value ) || is_bool( $value ) || ( is_array( $value ) && array_values( $value ) === $value && count( array_filter( $value, 'is_string' ) ) === count( $value ) );
		};
		$form  = is_array( $answer ) && array( 'state', 'open', 'unreadable' ) === array_keys( $answer )
			&& in_array( $answer['state'], array( 'read', 'no_store' ), true )
			&& is_int( $answer['unreadable'] ) && $answer['unreadable'] >= 0
			&& is_array( $answer['open'] ) && array_values( $answer['open'] ) === $answer['open'];
		foreach ( $form ? $answer['open'] : array() as $entry ) {
			$keys = is_array( $entry ) ? array_keys( $entry ) : array( 0 );
			if ( array() === $entry || count( array_filter( $keys, 'is_string' ) ) !== count( $keys ) || count( array_filter( $entry, $plain ) ) !== count( $entry ) ) {
				$form = false;
				break;
			}
		}
		if ( $form ) {
			return $answer;
		}
		return array(
			'state'   => 'unknown',
			'message' => __( 'The open swaps of code could not be read here. Check them on the page AlphaBridge → Staging of this site, which names each open swap with where its old version is and the way back.', 'alphabridge-mcp' ),
		);
	}

	/**
	 * The open swaps of plugins and themes as Free reads them itself, where
	 * no entrance is here (Z8b branch 10, P4; Thomas' decision 5b: with Pro
	 * switched off or removed after a swap left open): for wp_staging_status
	 * (for_tool()) and the page «Staging» (swaps_shown()). Of the store only
	 * marks_recorded(), which reads only; where the way back goes through
	 * AlphaBridge is read at the same two readers as the entrance reads it, in
	 * the same order (AB_MCP_Sync_Revert::loaded(), then keyed()), so that no
	 * way contradicts next. In the form code() takes from an entrance: state
	 * read with open (an entry per open mark) and unreadable (the number of
	 * marks that do not read, with message where it is not 0); no_store where
	 * no store is recorded; unknown with message where the marks are not read.
	 *
	 * @return array
	 */
	public static function swaps() {
		try {
			self::load();
			require_once __DIR__ . '/class-protected-store.php';
			$read = AB_MCP_Protected_Store::marks_recorded();
			$why  = is_wp_error( $read ) ? $read->get_error_message() : null;
		} catch ( Throwable $e ) {
			$why = __( 'The marks of the protected store could not be read. What you can do: in the file manager of your hosting, give the protected folder (ab-mcp-store) and everything in it read and write permission. Then try again.', 'alphabridge-mcp' );
		}
		if ( null !== $why ) {
			return array(
				'state'   => 'unknown',
				/* translators: %s: why the marks were not read, with its way. */
				'message' => sprintf( __( 'Whether a swap of plugins or themes is open is not known: %s Nothing counts as closed until it is read.', 'alphabridge-mcp' ), $why ),
			);
		}
		if ( true !== $read['recorded'] ) {
			return array(
				'state'      => 'no_store',
				'open'       => array(),
				'unreadable' => 0,
			);
		}
		$loaded = AB_MCP_Sync_Revert::loaded();
		$keyed  = $loaded && self::keyed();
		$out    = array(
			'state'      => 'read',
			'open'       => array(),
			'unreadable' => count( $read['unreadable'] ),
		);
		foreach ( $read['open'] as $mark ) {
			$out['open'][] = self::swap( $mark, $loaded, $keyed );
		}
		if ( $out['unreadable'] > 0 ) {
			/* translators: %d: number of marks. */
			$out['message'] = sprintf( _n( '%d mark of a swap does not read: whether its swap is open is not known. What you can do: in the file manager of your hosting, give the folder marks in the protected folder (ab-mcp-store) and everything in it read and write permission. Then try again.', '%d marks of swaps do not read: whether their swaps are open is not known. What you can do: in the file manager of your hosting, give the folder marks in the protected folder (ab-mcp-store) and everything in it read and write permission. Then try again.', $out['unreadable'], 'alphabridge-mcp' ), $out['unreadable'] );
		}
		return $out;
	}

	/**
	 * An open mark as Free names it (swaps()), in the fields the entrance of
	 * Pro gives them: its unit, run, step, target, beginning, instruction
	 * (left out where it does not read) and section (empty where none is
	 * surely the state); old where the section proves the old version in the
	 * backup, old_planned where it is still at the target (section
	 * vor-den-umbenennungen), neither for a unit made new or where no section
	 * holds; says, the case of the head of its instruction
	 * (AB_MCP_Protected_Store::head_cases()), and the way (swap_way()).
	 *
	 * @param array $mark   An open mark (marks_recorded()).
	 * @param bool  $loaded Whether the entrance of the way back is here.
	 * @param bool  $keyed  Whether a key of the staging site is confirmed.
	 * @return array
	 */
	private static function swap( array $mark, $loaded, $keyed ) {
		$entry = array(
			'kind'    => (string) $mark['unit']['kind'],
			'ref'     => (string) $mark['unit']['ref'],
			'op'      => (string) $mark['op'],
			'run_id'  => (int) $mark['run_id'],
			'seq'     => (int) $mark['seq'],
			'target'  => (string) $mark['target'],
			'begun'   => (int) $mark['begun'],
			'guide'   => (string) $mark['guide'],
			'section' => is_string( $mark['case'] ) ? $mark['case'] : '',
		);
		if ( null === $mark['guide'] ) {
			unset( $entry['guide'] );
		}
		if ( null !== $mark['old'] && '' !== $entry['section'] ) {
			$entry[ 'vor-den-umbenennungen' === $entry['section'] ? 'old_planned' : 'old' ] = (string) $mark['old'];
		}
		$entry['says'] = $mark['says'] ?? __( 'None of the cases its instruction names is true of what is on the disk now: run no command of it. Use the way of this entry instead.', 'alphabridge-mcp' );
		$entry['way']  = self::swap_way( $mark, $loaded, $keyed );
		return $entry;
	}

	/**
	 * The way of an open swap (swap()), in the order of the three cases, so
	 * that it never contradicts next: where its instruction does not read,
	 * the places to check by hand and no command; where the way back of its
	 * run is confirmed and not closed, what the run says (way_back_next()),
	 * never action=plan, which refuses a way back that runs.
	 *
	 * @param array $mark   An open mark (marks_recorded()).
	 * @param bool  $loaded Whether the entrance of the way back is here.
	 * @param bool  $keyed  Whether a key of the staging site is confirmed.
	 * @return string
	 */
	private static function swap_way( array $mark, $loaded, $keyed ) {
		$run   = (int) $mark['run_id'];
		$guide = (string) $mark['guide'];
		if ( null === $mark['guide'] ) {
			/* translators: 1: target (path), 2: place in the protected store (path), 3: run number. */
			return sprintf( __( 'Its instruction (WIEDERHERSTELLEN.txt in the folder marks of the protected store) does not read, so no command of it is named here. Check over SFTP where its versions are before moving anything: its target is %1$s, and the place of its other version in the protected store is %2$s (the backup of the old version, or the stage of a unit made new). The way back of run %3$d through AlphaBridge, where it goes, is the one the page AlphaBridge → Staging names with the run.', 'alphabridge-mcp' ), (string) $mark['target'], (string) ( $mark['old'] ?? $mark['new'] ), $run );
		}
		if ( ! $loaded ) {
			/* translators: 1: the instruction (path), 2: run number. */
			return sprintf( __( 'Put the old state back by hand with its instruction %1$s: its first lines only read and check which of its commands fits, to run in a shell on the server; where none fits, run none and put the version of before back in wp-admin. This installation of AlphaBridge has no way back for code (its entrance is not loaded), so run %2$d is not put back through AlphaBridge.', 'alphabridge-mcp' ), $guide, $run );
		}
		if ( ! $keyed ) {
			/* translators: 1: the instruction (path), 2: run number. */
			return sprintf( __( 'Put the old state back by hand with the instruction %1$s, in a shell on the server; the way back of run %2$d waits until a person confirms the key of the staging site again on the page AlphaBridge → Staging.', 'alphabridge-mcp' ), $guide, $run );
		}
		$next = self::way_back_next( $run );
		if ( null !== $next ) {
			/* translators: 1: run number, 2: what the run says to do (its next), 3: the instruction (path). */
			return sprintf( __( 'The way back of run %1$d is confirmed and not closed, so it goes on as the run says: %2$s Where it cannot go on, put the old state back by hand with the instruction %3$s, in a shell on the server.', 'alphabridge-mcp' ), $run, $next, $guide );
		}
		/* translators: 1: run number, 2: the instruction (path). */
		return sprintf( __( 'Take the way back of run %1$d (wp_site_revert action=plan with run_id %1$d), or put the old state back by hand with the instruction %2$s, in a shell on the server.', 'alphabridge-mcp' ), $run, $guide );
	}

	/**
	 * What the run not closed of this site says to do (next of
	 * run_status()), where it is the way back of a run, confirmed and not
	 * closed (the fix after the Codex round at the end of branch 10): that
	 * run itself in its way back (reverting), or a run of the way back made
	 * for it (type revert, its plan names it under reverts); null otherwise.
	 * Read as status() reads it (open_or_null(), run_status()), never
	 * settled. The swaps of that run name it (Free swap_way(), Pro's
	 * AB_MCP_Pro_Sync_Code_View), as transfer.next does.
	 *
	 * @param int $run_id The run of a swap.
	 * @return string|null
	 */
	public static function way_back_next( $run_id ) {
		$open = self::open_or_null();
		if ( null === $open ) {
			return null;
		}
		$own = (int) $run_id === (int) $open['run_id'] && 'reverting' === $open['state'];
		$for = 'revert' === $open['type'] && (int) $run_id === (int) ( $open['plan']['reverts'][0] ?? 0 );
		return $own || $for ? self::run_status( $open )['next'] : null;
	}

	/**
	 * The open swaps for the page «Staging» (AB_MCP_Transfer_View::
	 * swaps_html(), Z8b branch 10, P4): null where an entrance is here (it
	 * is not called; the card of the add-on names them), where this site is
	 * the confirmed staging site, or where there is nothing to name (read or
	 * no_store with nothing open and no mark that does not read); else
	 * swaps(). Reads only.
	 *
	 * @return array|null
	 */
	public static function swaps_shown() {
		if ( null !== self::$entrance || AB_MCP_Staging::ROLE_STAGING === AB_MCP_Staging::role() ) {
			return null;
		}
		$swaps = self::swaps();
		return 'unknown' !== $swaps['state'] && array() === $swaps['open'] && 0 === $swaps['unreadable'] ? null : $swaps;
	}

	/**
	 * The run of this site that is not closed, or null (also where the
	 * tables cannot be read). Reads only.
	 *
	 * @return array|null
	 */
	private static function open_or_null() {
		if ( ! AB_MCP_Sync_Schema::available() ) {
			return null;
		}
		$open = AB_MCP_Sync_Run::open_run();
		return is_array( $open ) ? $open : null;
	}

	/**
	 * The run that is not closed, as wp_staging_status reports it, without
	 * settling it (status() reads only): where it is interrupted, or a step
	 * of it is begun while the lock of the write boundary is not held (its
	 * request ended; the next call that changes the run takes it as
	 * interrupted), its journal (the steps, each with its parts and their
	 * states), the rest (the steps not run, each with its object) and the
	 * objects left as a rest so far.
	 *
	 * @param array $run The run (AB_MCP_Sync_Run::get()).
	 * @return array
	 */
	public static function run_status( array $run ) {
		$steps = AB_MCP_Sync_Run::steps( (int) $run['run_id'] );
		$steps = is_wp_error( $steps ) ? array() : $steps;
		$begun = null;
		foreach ( $steps as $step ) {
			if ( 'begun' === $step['state'] ) {
				$begun = (int) $step['seq'];
			}
		}
		$out = array(
			'run_id'  => (int) $run['run_id'],
			'type'    => (string) $run['type'],
			'state'   => (string) $run['state'],
			'created' => self::iso( (int) $run['created'] ),
			'calls'   => (int) $run['calls'],
			'counts'  => self::counts( $steps ),
			'next'    => AB_MCP_Sync_Run::way( $run ),
		);
		$interrupted = 'interrupted' === $run['state'];
		if ( ! $interrupted && null !== $begun ) {
			if ( AB_MCP_Sync_Run::lock_fresh() ) {
				$out['running'] = $begun;
			} else {
				// Not settled here (status() writes nothing): named as what it is.
				$out['begun']   = $begun;
				$none           = AB_MCP_Sync_Run::no_way_b( array( 'state' => 'interrupted' ) + $run, $steps );
				$out['next']    = null === $none
					/* translators: 1: step, 2: run number. */
					? sprintf( __( 'Step %1$d of run %2$d was begun by a request that ended before it finished (the lock is no longer held): the next call that reads the run with the lock (wp_site_push action=status) marks it interrupted. Then a person closes it as checked on the page AlphaBridge → Staging, or wp_site_revert action=plan with its run_id leads its way back.', 'alphabridge-mcp' ), $begun, (int) $run['run_id'] )
					/* translators: 1: step, 2: run number. */
					: sprintf( __( 'Step %1$d of run %2$d was begun by a request that ended before it finished (the lock is no longer held): the next call that reads the run with the lock (wp_site_push action=status) marks it interrupted. Then a person closes it as checked on the page AlphaBridge → Staging.', 'alphabridge-mcp' ), $begun, (int) $run['run_id'] ) . ' ' . $none;
				$interrupted    = true;
			}
		}
		if ( $interrupted ) {
			$shown          = AB_MCP_Sync_Run::shown( $run, $steps );
			$out['journal'] = is_wp_error( $shown ) ? array() : $shown['steps'];
			$out['rest']    = self::rest( $run, $steps );
			$out['rests']   = is_wp_error( $shown ) ? array() : $shown['rests'];
			$out['unclear'] = is_wp_error( $shown ) ? array() : $shown['unclear'];
		}
		if ( ! self::keyed() && ! self::goes_alone( $run ) ) {
			// The ways of the tools need the key (Codex round 2 of branch 12,
			// B): only what goes without it.
			$out['next'] = self::way_without_key( $run, $interrupted );
		}
		return $out;
	}

	/**
	 * Whether the tools of the takeover go on here: a confirmed key of the
	 * staging site (AB_MCP_Sync_Proposal::source_id(), which wp_site_push,
	 * wp_site_revert and wp_site_pairs ask first).
	 *
	 * @return bool
	 */
	public static function keyed() {
		return ! is_wp_error( AB_MCP_Sync_Proposal::source_id() );
	}

	/**
	 * Whether a run goes on without a connection: an open way back the person
	 * began on the page, while this confirmed live site has none
	 * (AB_MCP_Sync_Anchor::alone_print()).
	 *
	 * @param array $run The run.
	 * @return bool
	 */
	private static function goes_alone( array $run ) {
		return 'revert' === $run['type'] && 'open' === $run['state'] && AB_MCP_Sync_AI_Run::of_person( $run ) && null !== AB_MCP_Sync_Anchor::alone_print();
	}

	/**
	 * The way of a run that is not closed while no key of the staging site
	 * is confirmed: only what needs no key (closing as checked, aborting on
	 * the page «Staging»), and that the rest waits for the key.
	 *
	 * @param array $run         The run.
	 * @param bool  $interrupted Whether it is, or will be taken as, interrupted.
	 * @return string
	 */
	public static function way_without_key( array $run, $interrupted ) {
		$id = (int) $run['run_id'];
		if ( $interrupted ) {
			// Way (b) only where it goes for the run (plan ohne-lizenz-wege,
			// part 8.1a): the key is one condition, a writer or the
			// entrance of the code the other, asked first as for a run
			// interrupted (R3 round 2: also before that is stored).
			$none = AB_MCP_Sync_Run::no_way_b( array( 'state' => 'interrupted' ) + $run );
			/* translators: %d: run number. */
			$what = sprintf( __( 'Run %d is interrupted, and no key of the staging site is confirmed here: a person reads its journal and closes it as checked on the page AlphaBridge → Staging (nothing is written).', 'alphabridge-mcp' ), $id );
			/* translators: %d: run number. */
			return null === $none ? sprintf( __( 'Run %d is interrupted, and no key of the staging site is confirmed here: a person reads its journal and closes it as checked on the page AlphaBridge → Staging (nothing is written). Leading its way back waits until the key is confirmed again there.', 'alphabridge-mcp' ), $id ) : $what . ' ' . $none;
		}
		if ( 'push' === $run['type'] && 'open' === $run['state'] ) {
			/* translators: %d: run number. */
			return sprintf( __( 'Run %d is open, and no key of the staging site is confirmed here, so it takes no step: a person aborts it on the page AlphaBridge → Staging (what its steps wrote stays), or confirms the key again there.', 'alphabridge-mcp' ), $id );
		}
		$z2 = AB_MCP_Sync_Run::z2_way( $run );
		/* translators: %d: run number. */
		return null !== $z2 ? $z2 : sprintf( __( 'The way back of run %d waits: no key of the staging site is confirmed here. It goes on once a person confirms the key again on the page AlphaBridge → Staging.', 'alphabridge-mcp' ), $id );
	}

	/**
	 * The rest of a run: the steps not run (planned), each with its object
	 * where the plan names one (decision 18: the rest named).
	 *
	 * @param array   $run   The run.
	 * @param array[] $steps Its steps.
	 * @return array[]
	 */
	public static function rest( array $run, array $steps ) {
		$objects = array();
		$plan    = is_array( $run['plan'] ?? null ) ? $run['plan'] : array();
		foreach ( isset( $plan['objects'] ) && is_array( $plan['objects'] ) ? $plan['objects'] : array() as $item ) {
			if ( is_array( $item ) && isset( $item['seq'] ) ) {
				$objects[ (int) $item['seq'] ] = $item;
			}
		}
		$out = array();
		foreach ( $steps as $step ) {
			if ( 'planned' !== $step['state'] ) {
				continue;
			}
			$entry = array(
				'seq' => (int) $step['seq'],
				'op'  => (string) $step['op'],
			);
			$item = $objects[ (int) $step['seq'] ] ?? null;
			if ( 'revert' === $step['op'] && is_array( $step['parts'] ) && isset( $step['parts']['forward_seq'] ) ) {
				$entry['takes_back'] = (int) $step['parts']['forward_seq'];
			} elseif ( is_array( $item ) ) {
				$entry['object'] = array(
					'kind'        => (string) ( $item['kind'] ?? '' ),
					'op'          => (string) ( $item['op'] ?? '' ),
					'staging_ref' => isset( $item['staging_ref'] ) ? (string) $item['staging_ref'] : null,
					'live_ref'    => isset( $item['live_ref'] ) ? (string) $item['live_ref'] : null,
				);
			}
			$out[] = $entry;
		}
		return $out;
	}

	/**
	 * The anchor of the key of the staging site: active and prepared, each
	 * with its fingerprint and when.
	 *
	 * @return array{active:array|null,prepared:array|null}
	 */
	public static function anchor() {
		$active   = AB_MCP_Sync_Anchor::active();
		$prepared = AB_MCP_Sync_Anchor::prepared();
		return array(
			'active'   => null === $active ? null : array(
				'fingerprint'  => (string) $active['fingerprint'],
				'confirmed_at' => self::iso( (int) $active['at'] ),
			),
			'prepared' => null === $prepared ? null : array(
				'fingerprint' => (string) $prepared['fingerprint'],
				'via'         => 'route' === $prepared['via'] ? 'fetched' : 'pairing code',
				'prepared_at' => self::iso( (int) $prepared['at'] ),
			),
		);
	}

	/* ------------------------------------------------------- the page */

	/**
	 * What the section «Takeover» shows, read fresh for the page. The run
	 * that is not closed is settled here, as the status of the tool does
	 * (decision 18: the page shows an interrupted run with its journal).
	 * With the confirmed key and the tables, entrance: what the entrance of
	 * the person reads with the switch of the person open (entrance());
	 * with the tables, chain: the chain of «Take over all» the page shows
	 * (AB_MCP_Transfer_All::shown()); alone, the print of this live site
	 * without a connection (AB_MCP_Put_Live::alone()), '' otherwise: with it
	 * the clicks stay for their «Undo».
	 *
	 * @param array $args run (the run whose steps to show), pairs_after (the page of the pairs), pieces_after (the page of the pieces of the entrance).
	 * @return array
	 */
	public static function view( array $args = array() ) {
		self::load();
		$status = self::status();
		$view   = array(
			'side'        => $status['side'],
			'status'      => $status,
			'store'       => 'none' === $status['side'] ? null : self::store( 'staging' === $status['side'] ),
			'report'      => null,
			'runs'        => array(),
			'runs_next'   => null,
			'runs_after'  => 0,
			'pinned'      => array(),
			'pinned_more' => 0,
			'anchored'    => false,
			'alone'       => '',
			'open'        => null,
			'interrupted' => null,
			'run'         => null,
			'pairs'       => null,
			'notice'      => null,
			'notes'       => array(
				'possible' => AB_MCP_Transfer_Moments::possible(),
				'hidden'   => AB_MCP_Transfer_Moments::hidden(),
			),
			'outcome'     => self::take_outcome(),
		);
		// The runs need the tables only, not the key of the staging site: a
		// run, its journal, «Close as checked» and «Abort» stay on the page
		// when the anchor is gone or the pair changed (Codex round 1 of
		// branch 12, B). The report, the pairs and the way back of a pair
		// need the confirmed key; without it the page says so.
		if ( ! AB_MCP_Sync_Schema::available() ) {
			return $view;
		}
		$anchored         = 'production' === $status['side'] && null !== $status['anchor']['active'];
		$view['anchored'] = $anchored;
		$view['alone']    = $anchored ? '' : AB_MCP_Put_Live::alone();
		$due              = array();

		$report = $anchored ? AB_MCP_Sync_Report::latest( (string) AB_MCP_Sync_Anchor::active()['source_id'] ) : null;
		if ( is_array( $report ) ) {
			$view['report'] = self::report_view( $report );
			if ( $view['report']['done'] ) {
				AB_MCP_Transfer_Moments::report_seen( $report['created'] );
				if ( null !== $view['report']['m1'] ) {
					$due[] = 'm1';
				}
			}
		} elseif ( is_wp_error( $report ) ) {
			$view['report'] = array( 'error' => $report->get_error_message() );
		}

		$open = AB_MCP_Sync_Run::open_run();
		if ( is_array( $open ) ) {
			$settled      = AB_MCP_Sync_Run::settle( $open );
			$open         = is_wp_error( $settled ) ? $open : $settled;
			$view['open'] = $open;
			if ( 'interrupted' === $open['state'] ) {
				$view['interrupted'] = self::run_view( $open );
			}
		}
		$after = isset( $args['runs_after'] ) ? max( 0, (int) $args['runs_after'] ) : 0;
		$page  = AB_MCP_Sync_Run::page( $after, self::RUNS );
		if ( is_array( $page ) ) {
			if ( array() !== $page['runs'] ) {
				// A run needs a report: a site with a run has seen one.
				AB_MCP_Transfer_Moments::report_seen( (int) end( $page['runs'] )['created'] );
			}
			$keep = AB_MCP_Sync_Schema::backup_rows();
			$on   = array();
			$past = AB_MCP_Put_Live::passed( $page['runs'] );
			foreach ( $page['runs'] as $run ) {
				$on[ (int) $run['run_id'] ] = true;
				if ( ! isset( $past[ (int) $run['run_id'] ] ) ) {
					$view['runs'][] = self::run_row( $run, $keep );
				}
			}
			$view['runs_next']  = $page['next'];
			$view['runs_after'] = $after;
			$pinned               = self::pinned( $keep, $on );
			$rows                 = self::rows_named( array_merge( $view['runs'], $pinned['runs'] ) );
			$view['runs']         = array_slice( $rows, 0, count( $view['runs'] ) );
			$view['pinned']       = array_slice( $rows, count( $view['runs'] ) );
			$view['pinned_more']  = $pinned['more'];
		}

		$selected = isset( $args['run'] ) ? (int) $args['run'] : 0;
		if ( $selected > 0 ) {
			$run = AB_MCP_Sync_Run::get( $selected );
			if ( is_array( $run ) ) {
				$view['run'] = self::run_view( $run, true ) + array( 'alone' => '' !== $view['alone'] );
				if ( null !== $view['run']['m3'] ) {
					$due[] = 'm3';
				}
			}
		}

		$source = $anchored ? (string) AB_MCP_Sync_Anchor::active()['source_id'] : '';
		// One reading of the page of pairs, and from it the print of each
		// form (AB_MCP_Sync_Shown::shown(); the discard goes through the
		// other side of the helper).
		$after_p = isset( $args['pairs_after'] ) ? max( 0, (int) $args['pairs_after'] ) : 0;
		$shown_p = $anchored ? AB_MCP_Sync_Shown::shown(
			static function () use ( $source, $after_p ) {
				return AB_MCP_Sync_Pairs::page_source_shown( $source, $after_p, self::PAIRS, self::pairs_without() );
			},
			static function ( array $page ) {
				$prints = array();
				foreach ( $page['pairs'] as $pair ) {
					$prints[ (int) $pair['id'] ] = AB_MCP_Sync_Pairs_Tool::state_shown( $pair );
				}
				return $prints;
			}
		) : null;
		$pairs   = is_array( $shown_p ) ? $shown_p['read'] : null;
		if ( is_array( $pairs ) ) {
			$view['pairs'] = array(
				'source' => $source,
				'pairs'  => array(),
				'next'   => $pairs['next'],
				'after'  => isset( $args['pairs_after'] ) ? max( 0, (int) $args['pairs_after'] ) : 0,
			);
			foreach ( $pairs['pairs'] as $pair ) {
				// The form binds the row shown, read once (Codex round 2, A).
				$state                    = $shown_p['print'][ (int) $pair['id'] ];
				$view['pairs']['pairs'][] = array(
					'id'          => (int) $pair['id'],
					'kind'        => (string) $pair['kind'],
					'live_ref'    => (string) $pair['live_ref'],
					'staging_ref' => (string) $pair['staging_ref'],
					'state'       => (string) $pair['state'],
					'last_run'    => null === $pair['last_run'] ? null : (int) $pair['last_run'],
					'discard'     => $state,
				);
			}
		}

		$notice = AB_MCP_Transfer_Moments::notice( $due );
		if ( null !== $notice ) {
			$view['notice'] = array(
				'moment'  => $notice,
				'text'    => 'm1' === $notice ? $view['report']['m1'] : $view['run']['m3'],
				'edition' => AB_MCP_Transfer_Moments::edition( $notice, 'm1' === $notice ? (int) $view['report']['takeable'] : 0 ),
			);
		}
		// The chain of «Take over all» the page shows (A2b): an open one of
		// any person, else the newest of the person; read at its runs. The
		// click of «Put this state live» for the card (P, E).
		$entrance = self::entrance( $source, $args );
		$undoes   = $anchored || '' !== $view['alone'];
		$put      = $undoes ? AB_MCP_Put_Live::shown( $entrance ) : null;
		if ( is_array( $view['interrupted'] ) ) {
			$view['interrupted']['card'] = self::card_leads( $put );
		}
		return $view + array(
			'entrance' => $entrance,
			'chain'    => AB_MCP_Transfer_All::shown(),
			'put'      => $put,
			'uses'     => $undoes ? AB_MCP_Put_Live::uses() : array(),
			'not_back' => $undoes ? AB_MCP_Put_Live::not_back() : array(),
		);
	}

	/**
	 * Whether the card of «Put this state live» gives the person the way past
	 * the run that is interrupted, so that neither the line above the card
	 * (AB_MCP_Transfer_View::interrupted_line()) nor «Takeover»
	 * (interrupted_html()) names a second one: it is a run of her click, and
	 * the card has the button that goes on, or «Undo» where its files are only
	 * half here or where no copy is connected; or the way back of a run of a
	 * click of hers, with which its «Undo» goes on (way). Not so for a run of a
	 * tool or of another person, nor while another person puts live.
	 *
	 * @param array|null $put AB_MCP_Put_Live::shown().
	 * @return bool
	 */
	public static function card_leads( $put ) {
		$click = is_array( $put['click'] ?? null ) ? $put['click'] : array();
		foreach ( array( $click + array( 'mine' => true ), $put['line'] ?? null, $put['back'] ?? null ) as $line ) {
			if ( ! empty( $line['way'] ) && ! empty( $line['mine'] ) && empty( $put['other'] ) ) {
				return ! empty( $line['undo']['can'] ) || ! empty( $line['undo']['open'] );
			}
		}
		if ( '' === (string) ( $click['ends'] ?? '' ) ) {
			return false;
		}
		$undo = ! empty( $click['undo']['can'] );
		if ( '' !== (string) ( $click['alone'] ?? '' ) ) {
			return $undo;
		}
		return is_array( $click['broke'] ?? null ) && empty( $put['other'] ) && ( $undo || empty( $click['broke']['half'] ) );
	}

	/* -------------------------------------------- the entrance of a person */

	/**
	 * What the page shows for the entrance of the person (the partial
	 * takeover, T1 of plan-t1t2.md, P3), read with the switch of the person
	 * open (AB_MCP_Staging_Gate::as_person()), so that it reads the report,
	 * the packages and the run of the person and nothing the tool made with
	 * the same account: report, the report of the person
	 * (AB_MCP_Sync_Report::mine(), checked by find(): its id, when, until
	 * when, whether it is done), else said, the refusal of find() with its
	 * code and words (none, foreign, stale, expired); packages, why the
	 * person has no packages for it (packages_said()), null where they are
	 * there; pieces, a page of its entries a takeover writes as a piece
	 * (pieces()), with next and after; run, the progress of the open run of
	 * one piece of the person (progress()); all, what «Take over all» takes
	 * and what waits (AB_MCP_Transfer_All::choose()). latest() stays the last report
	 * of the page. The words are those of the tools; beside them pickup,
	 * the state of fetching, and way, the way of the person for each case
	 * (AB_MCP_Sync_Pickup::with_ways(), T5). Null without
	 * the confirmed key, or where the switch does not open (no
	 * manage_options, a token). Reads only.
	 *
	 * @param string $source The source of the confirmed key, '' for none.
	 * @param array  $args   pieces_after (the page of the pieces); leaves, for a click of «Put this state live», what it leaves by key (placed()).
	 * @return array|null
	 */
	public static function entrance( $source, array $args = array() ) {
		if ( '' === $source ) {
			return null;
		}
		$read = AB_MCP_Staging_Gate::as_person( static fn() => AB_MCP_Sync_Pickup::with_ways( self::entrance_read( $source, $args ) ) );
		return is_wp_error( $read ) ? null : $read;
	}

	/**
	 * The entrance of the person, the switch open (entrance()).
	 *
	 * @param string $source The source of the confirmed key.
	 * @param array  $args   As entrance().
	 * @return array
	 */
	private static function entrance_read( $source, array $args ) {
		$after = isset( $args['pieces_after'] ) ? max( 0, (int) $args['pieces_after'] ) : 0;
		$out   = array(
			'report'   => null,
			'said'     => null,
			'packages' => null,
			'pieces'   => array(),
			'next'     => null,
			'after'    => $after,
			'run'      => self::progress(),
			'unpaired' => null,
			'all'      => null,
		);
		$mine  = AB_MCP_Sync_Report::mine();
		$found = is_wp_error( $mine ) ? $mine : AB_MCP_Sync_Report::find( $mine, $source );
		if ( is_wp_error( $found ) ) {
			$out['said'] = self::said( $found );
			return $out;
		}
		$out['report'] = array(
			'report_id' => (string) $found['gid'],
			'created'   => (int) $found['head']['created'],
			'expires'   => (int) $found['head']['expires'],
			'done'      => null !== $found['index'],
		);
		if ( null === $found['index'] ) {
			return $out;
		}
		$out['packages'] = self::packages_said( (string) $found['index']['report_hash'] );
		$taken           = self::taken( (string) $found['gid'] );
		$leaves          = is_array( $args['leaves'] ?? null ) ? $args['leaves'] : null;
		$images          = self::images_of( $found, (array) $leaves );
		$leaves          = null === $leaves ? null : $leaves + (array) ( $images['stays'] ?? array() );
		$page            = self::pieces( $found, $after, $taken, $leaves );
		if ( is_wp_error( $page ) ) {
			$out['said'] = self::said( $page );
			return $out;
		}
		$lines           = self::fetched( $found );
		$out['pieces']   = self::titled( $page['pieces'], $lines );
		$out['next']     = $page['next'];
		$out['unpaired'] = null === $images ? null : self::unpaired( $found, $taken, $out['run'], $leaves, (array) $images['stays'] );
		if ( null !== $out['unpaired'] ) {
			$gone = $out['unpaired']['gone'];
			unset( $out['unpaired']['gone'] );
			$out['unpaired']['put'] += $images;
			foreach ( $out['unpaired']['put']['names'] as $key => $one ) {
				// A new page, post, pattern, category or menu item by its name on the copy, where the report has at most its address.
				$name = '0' === $one['live'] && in_array( $one['kind'], array( 'post', 'term', 'menu_item' ), true ) ? self::name_there( $lines, $source, $one['kind'], $one['ref'] ) : '';
				if ( '' !== $name ) {
					$out['unpaired']['put']['names'][ $key ]['name'] = $name;
				}
			}
			if ( AB_MCP_Put_Live::trashes() ) {
				$out['unpaired']['put']['placed'] = AB_MCP_Sync_Out::placed( $gone );
				$out['unpaired']['put']           = self::taken_out( $out['unpaired']['put'], $gone, AB_MCP_Put_Live::writes( $out ), $lines );
			} elseif ( null === AB_MCP_Put_Live::admitted() ) {
				$out['unpaired']['put'] = self::with_pro( $out['unpaired']['put'], $gone, $source );
			}
			$out                     = null === $leaves ? self::left_rows( $out, $taken ) : $out;
		}
		$out           = self::listed( $out );
		$out['pieces'] = self::mutual( $out['pieces'] );
		// What «Take over all» takes and what waits («alles übernehmen»):
		// the same reading for the page and the click.
		$out['all'] = AB_MCP_Transfer_All::choose( $out, AB_MCP_Transfer_All::latest() );
		return $out;
	}

	/**
	 * The name something has on the copy, as far as the person fetched it; a
	 * menu item without a text of its own shows that of its page or category,
	 * also as it is here.
	 *
	 * @param array  $lines  fetched().
	 * @param string $source The source of the confirmed key.
	 * @param string $kind   post, term or menu_item.
	 * @param string $ref    Its number there.
	 * @return string '' where it has none, or it is not in what was fetched.
	 */
	private static function name_there( array $lines, $source, $kind, $ref ) {
		$is   = (array) ( $lines['lines'][ $kind . "\0" . $ref ]['content'] ?? array() );
		$name = trim( AB_MCP_Sync_Post_Writer::bytes( $is['row'][ 'term' === $kind ? 'name' : 'post_title' ] ?? '' ) );
		if ( '' !== $name || 'menu_item' !== $kind ) {
			return $name;
		}
		$meta = array_map( array( 'AB_MCP_Sync_Post_Writer', 'bytes' ), array_column( (array) ( $is['meta'] ?? array() ), 1, 0 ) );
		$of   = array( 'post_type' => 'post', 'taxonomy' => 'term' )[ $meta['_menu_item_type'] ?? '' ] ?? '';
		$to   = (string) ( $meta['_menu_item_object_id'] ?? '' );
		$name = '' === $of ? '' : self::name_there( $lines, $source, $of, $to );
		$pair = '' === $of || '' !== $name ? null : AB_MCP_Sync_Pairs::find_staging( $source, $of, $to );
		$id   = is_array( $pair ) ? (int) $pair['live_ref'] : 0;
		$here = 'term' === $of ? get_term_field( 'name', $id, '', 'raw' ) : ( $id > 0 && current_user_can( 'read_post', $id ) ? get_post_field( 'post_title', $id, 'raw' ) : '' );
		return is_string( $here ) && $id > 0 ? $here : $name;
	}

	/**
	 * What holds back a piece or a row that waits for a decision (held), each
	 * marked listed where the person can take it over in this list itself: a
	 * piece of the report, or a row with its choice. Only there a row may
	 * send her. Each with its name as «Stayed on the copy» has it (named,
	 * named_by()), where it is a change of the copy.
	 *
	 * @param array $out The entrance so far (entrance_read()).
	 * @return array
	 */
	private static function listed( array $out ) {
		$put  = (array) ( $out['unpaired']['put'] ?? array() );
		$has  = (array) ( $put['goal'] ?? array() ) + array_column( (array) ( $put['rows'] ?? array() ), null, 'key' );
		$mark = static fn( array $held ): array => array_map(
			static function ( array $site ) use ( $has, $put ): array {
				$key  = ( $site['kind'] ?? '' ) . '|' . ( $site['id'] ?? '' );
				$site = isset( $has[ $key ] ) ? $site + array( 'listed' => true ) : $site;
				return isset( $put['names'][ $key ] ) ? $site + array( 'named' => $put['names'][ $key ] ) : $site;
			},
			$held
		);
		foreach ( $out['pieces'] as $i => $piece ) {
			$out['pieces'][ $i ]['held'] = $mark( (array) $piece['held'] );
		}
		foreach ( (array) ( $out['unpaired']['rows'] ?? array() ) as $i => $row ) {
			if ( ! empty( $row['decide']['held'] ) ) {
				$out['unpaired']['rows'][ $i ]['decide']['held'] = $mark( (array) $row['decide']['held'] );
			}
		}
		return $out;
	}

	/**
	 * Two new pages that wait for nothing but each other, each with the name
	 * of the other as the list shows it (mutual, name): its title, or that of
	 * its address, for nobody fetched what has no button. Neither can go live
	 * first: one of them says the way, the other sends the person there; a
	 * page that hangs under the other never says it, for its place under a
	 * page is no link to take out. With one of them on another page of the
	 * list none is marked. Reads only.
	 *
	 * @param array[] $pieces The pieces (titled(), listed()).
	 * @return array[]
	 */
	private static function mutual( array $pieces ) {
		$one = array();
		foreach ( $pieces as $i => $piece ) {
			$held = (array) $piece['held'];
			$keys = array_unique( array_map( static fn( array $site ): string => 0 === ( $site['case'] ?? null ) ? ( $site['kind'] ?? '' ) . '|' . ( $site['id'] ?? '' ) : '', $held ) );
			$name = '' !== (string) ( $piece['title'] ?? '' ) ? (string) $piece['title'] : (string) ( $piece['identity']['post_name'] ?? '' );
			if ( 'post' === $piece['kind'] && '' !== $name && 1 === count( $keys ) ) {
				$one[ 'post|' . $piece['ref'] ] = array(
					'i'     => $i,
					'name'  => $name,
					'for'   => reset( $keys ),
					'under' => in_array( 'post_parent', array_column( $held, 'at' ), true ),
				);
			}
		}
		foreach ( $one as $key => $is ) {
			$other = $one[ $is['for'] ] ?? null;
			if ( null !== $other && $key === $other['for'] && $is['i'] !== $other['i'] ) {
				$pieces[ $is['i'] ]['mutual'] = array(
					'name' => $other['name'],
					'way'  => $is['under'] === $other['under'] ? $is['i'] < $other['i'] : ! $is['under'],
				);
			}
		}
		return $pieces;
	}

	/**
	 * The packages of objects the person fetched for the report, read once for
	 * the page (AB_MCP_Sync_Engine::lines()); none where there are none, or
	 * where they do not read. Without the settings of a theme, which have no
	 * title there. Reads only.
	 *
	 * @param array $found AB_MCP_Sync_Report::find(), done.
	 * @return array
	 */
	private static function fetched( array $found ) {
		$hash     = (string) $found['index']['report_hash'];
		$packages = AB_MCP_Sync_Import::own_for( $hash );
		$lines    = is_array( $packages ) && array() !== $packages ? AB_MCP_Sync_Engine::lines(
			array(
				'plan'        => array(
					'packages' => $packages,
					'objects'  => array(),
				),
				'report_hash' => $hash,
			)
		) : array();
		return is_array( $lines ) ? $lines : array();
	}

	/**
	 * The pieces with the title and the status each has on the staging site,
	 * read from what the person fetched for the report (fetched()): title and
	 * status null where its object is not in it; an image offered on its
	 * own without its file loses its form (without_files()). Reads only.
	 *
	 * @param array[] $pieces piece_shown() each.
	 * @param array   $lines  fetched().
	 * @return array[]
	 */
	private static function titled( array $pieces, array $lines ) {
		foreach ( $pieces as $i => $piece ) {
			$row                    = $lines['lines'][ $piece['kind'] . "\0" . $piece['ref'] ]['content']['row'] ?? null;
			$pieces[ $i ]['title']  = is_array( $row ) && isset( $row['post_title'] ) ? AB_MCP_Sync_Post_Writer::bytes( $row['post_title'] ) : null;
			$pieces[ $i ]['status'] = is_array( $row ) && isset( $row['post_status'] ) ? AB_MCP_Sync_Post_Writer::bytes( $row['post_status'] ) : null;
		}
		return array() !== $lines ? self::without_files( $pieces, $lines ) : $pieces;
	}

	/**
	 * An image offered on its own with its form, or with a plan that has
	 * nothing to write (ab_mcp_sync_push_nothing, what the plan says of an
	 * image without its file, and of others), whose file the run would lay
	 * and no package of media of the person carries has no form, refused
	 * with that file by name (Behebung L6): the same check the plan makes
	 * for an image that goes with a piece (AB_MCP_Sync_Attachment_Writer::
	 * media_missing(), asked by AB_MCP_Sync_Push::piece_media()), which
	 * its run would refuse at its check. Reads only.
	 *
	 * @param array[] $pieces piece_shown() each.
	 * @param array   $lines  AB_MCP_Sync_Engine::lines() of the packages of the person.
	 * @return array[]
	 */
	public static function without_files( array $pieces, array $lines ) {
		foreach ( $pieces as $i => $piece ) {
			$line = 'attachment' === $piece['kind'] && ( null !== $piece['form'] || 'ab_mcp_sync_push_nothing' === ( $piece['refused']['code'] ?? null ) ) ? ( $lines['lines'][ "attachment\0" . $piece['ref'] ] ?? null ) : null;
			$path = is_array( $line ) ? AB_MCP_Sync_Attachment_Writer::media_missing( $line, array( 'staging_ref' => (string) $piece['ref'] ), (array) ( $lines['media'] ?? array() ) ) : null;
			if ( null !== $path ) {
				$pieces[ $i ]['form']    = null;
				$pieces[ $i ]['plan']    = null;
				$pieces[ $i ]['refused'] = array(
					'code'  => 'ab_mcp_sync_media_missing',
					'text'  => '',
					'image' => true,
					'file'  => substr( (string) strrchr( '/' . $path, '/' ), 1 ),
				);
			}
		}
		return $pieces;
	}

	/**
	 * The pages, posts and images of the report of the person
	 * (AB_MCP_Sync_Push::own_piece()) that a takeover of one piece does not
	 * take (x and 3 (e) of the order of the screen), their own reading:
	 * same, how many are new on both sites with the same contents (action
	 * pair, proposal equal); rows, at most PIECES of those new on both with
	 * other contents or perhaps the same (pair, differs or uncertain) or
	 * changed on both (choose) or new on both with a proposal not known here
	 * (other; Behebung L8), each with its entry, kind, subtype, identity
	 * (identity_of()), why and sides (B4 of the Behebung at the end of
	 * «Paaren»), and count, all of them; live, how
	 * many are new or changed only on this site (keep); pieces, how many
	 * entries of the whole report a takeover writes as a piece (own,
	 * single.action of TAKEABLE, as pieces() lists them on all its pages;
	 * step 4 of «alles übernehmen», which reads the pieces past the first
	 * page from it). Null where a part
	 * does not read. A piece is changed on both by its own action (single
	 * choose; P2b of «Paaren», E: also one that waits outside for an unclear
	 * pair it refers to), and its row has decide (decision_of()). For «Put
	 * this state live» (P, B) put, read in the same pass over the whole
	 * report: goal, every piece that pieces counts by its key (kind|ref on
	 * staging), with what put_part() gives of it; set, every entry that
	 * is a conflict of an active pair (single.action choose, result
	 * conflict) and that the click can take, with its pair, its key and the
	 * same (put_set()), so that the question names none it leaves; rows,
	 * the pair and key of each row of rows changed on both by its
	 * entry; wait, how many entries of count (all, past the first PIECES as
	 * well) wait for a button of their own, neither a piece nor in set
	 * (sentence 17 of P; B7 after Codex at the end of P); hidden, the keys
	 * of those of goal and set that are not published on the copy (a draft,
	 * pending, private or scheduled) and go live as they are there, unseen by
	 * the visitors (B8 after Codex); stay, how many entries that are no piece
	 * (no page, post or image) the copy changed (stayed()), which the click
	 * of Free leaves as they are on the live site, and how many pages, posts
	 * and images deleted on this site it changed, which stay deleted there
	 * and count in stay alone, not in live; names, what each entry counted in goal,
	 * set, wait and stay is (named_by()), by its key, that of the list of an
	 * entrance (name_key()), for the sentence that names what is still only
	 * on the copy, each with why a click leaves it there (why(), why_stays());
	 * of what was deleted on this site and comes back with the click back (its
	 * entry has it); what a menu holds that stays as a whole counts with that menu alone
	 * (in_menus()); unseen, the keys of those of hidden that the live site
	 * does not show now; trash, with a click that lays pages and posts into
	 * the trash (AB_MCP_Put_Live::trashes()), what it does with each removed on
	 * the copy (taken_out(), of gone), and placed, which of these only their
	 * place holds here (AB_MCP_Sync_Out::placed()); texts, where the copy sends its translations, what
	 * of them stays for another reason than that this site has another one (held, machine, lacks, each true or
	 * false): those each have a name by their language, with how many (n) and the keys of the first; needs and stays, images_of() (entrance_read()). Beside
	 * put widgets, of each area of widgets a takeover takes some out of (gone of
	 * its entry) their ids here, by key; and beside
	 * put gone, the entries a click could take out of this site: each page and
	 * post removed on the copy, and each menu item and term where the entrance
	 * takes these (AB_MCP_Sync_Out::takes()); one without a pair with copy, its
	 * side there in the trash, and trashed, when it was laid there, and hash,
	 * its version here.
	 * Which of goal and set a click brings, and what goes live with them, says
	 * AB_MCP_Put_Live::going(). Reads only.
	 *
	 * @param array      $found AB_MCP_Sync_Report::find(), done.
	 * @param array      $taken The last closed takeover by entry (taken()).
	 * @param array|null $run   The open run of a piece of the person (progress()).
	 * @param array|null $leaves As placed(): a row that takes no place is counted and not listed.
	 * @param array      $bare   stays of images_of(): what no click takes, for an image it names.
	 * @return array|null
	 */
	private static function unpaired( array $found, array $taken = array(), $run = null, $leaves = null, array $bare = array() ) {
		$out    = array(
			'same'   => 0,
			'live'   => 0,
			'count'  => 0,
			'rows'   => array(),
			'pieces' => 0,
			'put'    => array(
				'goal'   => array(),
				'set'    => array(),
				'rows'   => array(),
				'wait'   => 0,
				'hidden' => array(),
				'stay'   => 0,
				'names'  => array(),
				'unseen' => array(),
				'off'    => array(),
				'turned' => array(),
				'on'     => array(),
			),
		);
		$chosen = 0;
		$texts  = array();
		$menus  = array();
		$trash  = array();
		$alone  = array();
		$gone   = (array) ( $found['index']['removed'] ?? array() );
		$locked = (array) ( $found['index']['locked'] ?? array() );
		$began  = (array) ( $found['index']['as_began'] ?? array() );
		foreach ( $found['index']['parts'] as $part ) {
			$list = AB_MCP_Sync_Proposal::read_part( $found['gid'], $part, AB_MCP_Sync_Report::concurrent() );
			if ( is_wp_error( $list ) ) {
				return null;
			}
			foreach ( $list as $entry ) {
				if ( is_array( $entry ) && self::shut( $entry, $locked ) ) {
					continue;
				}
				// Removed on the copy, as the report proves it (AB_MCP_Sync_Start::removed()); before the first fetching
				// no pair says it, so the entry calls it only on this site, or not compared where the inventory of the copy
				// came in several packages. A content it does not prove says nothing.
				if ( AB_MCP_Sync_Translations::KIND === ( $entry['kind'] ?? null ) ) {
					$texts[] = $entry;
				}
				$result  = is_array( $entry ) ? $entry['result'] ?? null : null;
				$removed = in_array( $result, array( 'only_live', 'not_compared', ...self::REMOVED ), true ) && isset( $gone[ (string) $entry['kind'] . '|' . (string) ( $entry['live']['ref'] ?? '' ) ] );
				$silent  = ! $removed && in_array( $result, self::REMOVED, true ) && AB_MCP_Sync_Start::content( (string) $entry['kind'], (string) ( $entry['subtype'] ?? '' ) );
				$entry   = $removed && ! in_array( $result, self::REMOVED, true ) ? array( 'result' => 'deleted_on_staging', 'action' => 'locked' ) + $entry : $entry;
				$own     = is_array( $entry ) && AB_MCP_Sync_Push::own_piece( $entry );
				$action = $own ? (string) ( $entry['action'] ?? '' ) : '';
				$action = $own && 'choose' === ( $entry['single']['action'] ?? null ) ? 'choose' : $action;
				$why    = 'pair' === $action ? (string) ( $entry['proposal'] ?? '' ) : $action;
				// A pair with a proposal not known here counts as well (Behebung L8).
				$why = 'pair' === $action && ! in_array( $why, array( 'equal', 'differs', 'uncertain' ), true ) ? 'other' : $why;
				// What the click of Free leaves of the copy, and what with Pro would go (Pz of «Pro-Klick»);
				// of the pages, posts and images those deleted here, which no click brings back, and those removed there, which none deletes;
				// no setting the copy still has as it began (AB_MCP_Sync_Start::as_began()); with a pair the base of that pair says it, but never of one nobody could set here.
				$same                = is_array( $entry ) ? $began[ self::key_of( $entry ) ] ?? null : null;
				$off                 = is_array( $entry ) ? self::off_there( $entry ) : null;
				$stays               = is_array( $entry ) && ! $silent && ( null === $same || ( 'never' !== $same && ! empty( $entry['pair']['id'] ) ) ) && ( ! $own || $removed || ! empty( $entry['apart'] ) || ( 'deleted_live_changed_staging' === $result && empty( $entry['back'] ) ) ) ? self::stayed( $entry ) : 0;
				$is                  = $stays > 0 ? self::why_stays( $entry, $stays ) : '';
				// Without Pro one the copy turned on goes with Pro; turned on here by hand it is as on the copy all the same.
				$on                  = null === $off && ( 'switch' === $is || ( 'pro' === $is && array( 'activation' ) === array_values( (array) ( $entry['differs'] ?? array() ) ) ) ) ? self::on_there( $entry ) : null;
				if ( array() === $on || ( array() === $off && 'switch' === $is ) ) {
					// Turned here as on the copy since the report, and nothing else of it differs: no change any more.
					$stays = 0;
					$why   = 'equal';
				} elseif ( null !== $on && 'switch' === $is ) {
					$out['put']['on'][ (string) $entry['ref'] ] = $on;
				}
				$out['put']['stay'] += $stays > 0 ? 1 : 0;
				// Every piece of the whole report, as pieces() lists it.
				$key    = $own ? self::key_of( $entry ) : '';
				$hidden = ! in_array( (string) ( $entry['staging']['post_status'] ?? '' ), array( '', 'publish', 'inherit' ), true );
				$piece  = $own && in_array( $entry['single']['action'] ?? null, self::TAKEABLE, true );
				if ( $piece ) {
					++$out['pieces'];
					$out['put']['goal'][ $key ] = self::put_part( $entry );
				}
				$set   = $out['put']['set'];
				$clash = 'choose' === $action && 'conflict' === $result;
				if ( $clash && self::can_go( $entry ) && ! isset( $bare[ $key ] ) ) {
					$out['put']['set'] = self::put_set( $set, $entry, $key );
				}
				$into = count( $out['put']['set'] ) > count( $set );
				if ( $hidden && ( $piece || $into ) ) {
					$out['put']['hidden'][ $key ] = true;
				}
				$wait = ! $piece && ! $into && in_array( $why, array( 'differs', 'uncertain', 'choose', 'other' ), true );
				if ( $wait ) {
					++$out['put']['wait'];
				}
				if ( $hidden && ( $piece || $into ) && 'publish' !== get_post_status( (int) ( $entry['live']['ref'] ?? 0 ) ) ) {
					// One the live site shows and the copy unpublished goes from the visitors: they see that.
					$out['put']['unseen'][ $key ] = true;
				}
				$struck = $entry['struck'] ?? null;
				if ( null !== $off ) {
					$out['put'][ array() === $off ? 'turned' : 'off' ][ (string) $entry['ref'] ] = array() === $off ? AB_MCP_Put_Live_Plugin::files( (string) $entry['ref'], $entry['live']['active'] ) : $off;
				}
				if ( $piece || $into || $wait || $stays > 0 || null !== $struck ) {
					$out['put']['names'][ self::name_key( $entry ) ] = self::named_by( $entry ) + array(
						// Changed on both sites and held for a form: what the person did here stands, and the advice to do it is not said again.
						'why'  => ! empty( $entry['form'] ) && AB_MCP_Sync_Forms::NEXT !== $entry['form'] && 'conflict' === $result ? 'both' : ( $piece || $clash ? 'row' : self::why_stays( $entry, $stays ) ),
						'held' => AB_MCP_Transfer_Held::of_entry( $entry ),
					) + ( empty( $entry['back'] ) ? array() : array( 'back' => true ) ) + ( null === $struck ? array() : array( 'struck' => $struck ) ) + ( empty( $off ) ? array() : array( 'off' => $off ) ) + ( empty( $on ) ? array() : array( 'on' => $on ) ) + ( isset( $entry['texts'] ) ? array( 'n' => (int) $entry['texts']['goes'] ) : array() );
				}
				if ( $stays > 0 && ! empty( $entry['gone'] ) ) {
					$out['put']['widgets'][ self::name_key( $entry ) ] = $entry['gone'];
				}
				if ( $removed || ( is_array( $entry ) && ! $silent && in_array( 'menu:remove_item', array_column( (array) ( $entry['locks'] ?? array() ), 'key' ), true ) ) ) {
					$menus[ self::name_key( $entry ) ] = $entry;
				}
				// A category or tag, and what the site editor keeps, is none of the contents (AB_MCP_Sync_Start::CONTENTS): its pair says it.
				if ( ( $removed || ( in_array( $result, self::REMOVED, true ) && ( 'term' === $entry['kind'] || AB_MCP_Sync_Out::site( $entry['kind'], $entry['subtype'] ?? null ) ) ) ) && self::may_go( $entry ) ) {
					$trash[ self::name_key( $entry ) ] = $entry;
				}
				if ( 'in_trash' === $result && isset( $entry['trashed'] ) ) {
					$alone[ (string) $entry['staging']['ref'] ] = $entry;
				}
				if ( ( 'keep' === $action && 0 === $stays ) || 'equal' === $why ) {
					++$out[ 'keep' === $action ? 'live' : 'same' ];
				} elseif ( in_array( $why, array( 'differs', 'uncertain', 'choose', 'other' ), true ) && ++$out['count'] && count( $out['rows'] ) < self::PIECES && self::placed( $entry, $leaves ) ) {
					$out['rows'][] = array(
						'n'        => (int) $entry['n'],
						'kind'     => (string) $entry['kind'],
						'subtype'  => (string) ( $entry['subtype'] ?? '' ),
						'live'     => (int) ( $entry['live']['ref'] ?? 0 ),
						'ref'      => (string) ( $entry['staging']['ref'] ?? '' ),
						'identity' => self::identity_of( $entry ),
						'why'      => $why,
						'sides'    => is_array( $entry['sides'] ?? null ) ? $entry['sides'] : array(),
						'decide'   => 'choose' === $why ? self::decision_of( $found, $entry, $taken[ (int) $entry['n'] ] ?? null, $run, $chosen ) : null,
					);
					if ( 'choose' === $why ) {
						$out['put']['rows'][ (int) $entry['n'] ] = array(
							'pair' => (int) ( $entry['pair']['id'] ?? 0 ),
							'key'  => $key,
						);
					}
				}
			}
		}
		// What a person changed on the copy and no click may read, as the report works it out: no entry of it says so. In the order it was made.
		$locked = array_filter( $locked );
		uksort( $locked, 'strnatcmp' );
		foreach ( array_diff_key( $locked, $out['put']['goal'] ) as $key => $one ) {
			++$out['put']['stay'];
			$out['put']['names'][ $key ] = self::named_by( $one ) + array( 'why' => $one['why'] );
		}
		if ( isset( $found['index']['translations'] ) ) {
			$out['put'] = self::texts_in( $out['put'], $texts, ! empty( $found['index']['translations']['lacks'] ) );
		}
		$out['put'] = self::in_menus( $out['put'], $menus );
		// The items of a menu removed as a whole count with it alone.
		$out['gone'] = array_intersect_key( $trash, $out['put']['names'] );
		foreach ( $out['gone'] as $key => $entry ) {
			// Removed before the first fetching, it has the same number on both sites.
			$ref = (string) ( $entry['live']['ref'] ?? '' );
			if ( empty( $entry['pair'] ) && 'post' === $entry['kind'] && isset( $alone[ $ref ] ) ) {
				$out['gone'][ $key ] += array(
					'copy'    => array( 'kind' => 'post' ) + $alone[ $ref ]['staging'],
					'trashed' => $alone[ $ref ]['trashed'],
					'hash'    => (string) ( $gone[ 'post|' . $ref ] ?? '' ),
				);
			}
		}
		return $out;
	}

	/**
	 * put of unpaired() with what it says of the translations of the copy: of
	 * each language with a text this site has another one of a name of its own,
	 * one change, and texts.
	 *
	 * @param array   $put   put of unpaired().
	 * @param array[] $all   The entries of the bundles.
	 * @param bool    $lacks Whether the copy has some in a language this site has no bundle of.
	 * @return array
	 */
	private static function texts_in( array $put, array $all, $lacks ) {
		$held = false;
		$made = false;
		foreach ( $all as $entry ) {
			$is       = (array) ( $entry['texts'] ?? array() );
			$held     = $held || ! empty( $is['held'] );
			$made     = $made || ! empty( $entry['staging']['identity']['machine'] );
			$language = (string) ( AB_MCP_Sync_Translations::of( $entry['staging']['ref'] ?? null )['language'] ?? '' );
			if ( '' === $language || empty( $is['stays'] ) ) {
				continue;
			}
			$key                  = AB_MCP_Sync_Translations::KIND . '|' . $language;
			$put['stay']         += isset( $put['names'][ $key ] ) ? 0 : 1;
			$one                  = $put['names'][ $key ] ?? array(
				'kind'    => AB_MCP_Sync_Translations::KIND,
				'subtype' => '',
				'live'    => '0',
				'ref'     => $language,
				'name'    => '',
				'why'     => 'texts',
				'n'       => 0,
				'keys'    => array(),
			);
			$one['n']            += (int) $is['stays'];
			$one['keys']          = array_slice( array_merge( $one['keys'], (array) $is['keys'] ), 0, AB_MCP_Sync_Translations::NAMED );
			$put['names'][ $key ] = $one;
		}
		$put['texts'] = array(
			'held'    => $held,
			'machine' => $made,
			'lacks'   => $lacks,
		);
		return $put;
	}

	/**
	 * Of a plugin that is off on the copy and ran on this site as the report
	 * was made, whatever else of it changed, the main files that run here now:
	 * none where it was turned off here since (AB_MCP_Put_Live_Plugin). Null for
	 * every other entry, and for AlphaBridge itself.
	 *
	 * @param array $entry The entry.
	 * @return string[]|null
	 */
	private static function off_there( array $entry ) {
		$off = 'plugin' === ( $entry['subtype'] ?? null ) && ! in_array( $entry['result'] ?? null, array( 'same_value', 'own_differs' ), true )
			&& AB_MCP_Sync_Pairs::is_off( (array) ( $entry['staging'] ?? array() ), (array) ( $entry['live'] ?? array() ), true );
		return $off ? AB_MCP_Put_Live_Plugin::running( (string) $entry['ref'] ) : null;
	}

	/**
	 * Of a plugin that runs on the copy and was off here as the report was made,
	 * its main files that do not run here yet: none once it was turned on here
	 * since (AB_MCP_Put_Live_Plugin). Null for every other entry, and where one
	 * of them is not installed here.
	 *
	 * @param array $entry The entry.
	 * @return string[]|null
	 */
	private static function on_there( array $entry ) {
		$there = (array) ( $entry['staging']['active'] ?? array() );
		if ( 'plugin' !== ( $entry['subtype'] ?? null ) || array() === $there || array() !== ( $entry['live']['active'] ?? null ) || in_array( $entry['result'] ?? null, array( 'same_value', 'own_differs' ), true ) ) {
			return null;
		}
		$files = AB_MCP_Put_Live_Plugin::files( (string) $entry['ref'], $there );
		return count( $files ) === count( $there ) ? array_values( array_diff( $files, AB_MCP_Put_Live_Plugin::running( (string) $entry['ref'] ) ) ) : null;
	}

	/**
	 * Whether a click could take the object of an entry out of this site: a
	 * page or post, or a menu item, a term or one of the site editor where the
	 * entrance takes its kind.
	 *
	 * @param array $entry The entry.
	 * @return bool
	 */
	private static function may_go( array $entry ) {
		$subtype = $entry['subtype'] ?? null;
		return AB_MCP_Sync_Out::page( $entry['kind'], $subtype ) || ( ( AB_MCP_Sync_Out::structure( $entry['kind'], $subtype ) || AB_MCP_Sync_Out::site( $entry['kind'], $subtype ) ) && AB_MCP_Sync_Out::takes( $entry['kind'], $subtype ) );
	}

	/**
	 * put of unpaired() with trash: of each of gone
	 * whether the click takes it out of this site or why it stays
	 * (AB_MCP_Sync_Out::each()), by key; its name has why out, and in out that
	 * reason (rest, site or other for one that goes: so it stands in the list where a click
	 * tried it and could not). One that is there no more, or in the
	 * trash there since the report, counts and stands nowhere but, of a page or
	 * post, in binned, by its number here: beside the answer of the button that
	 * put it there stands the one that brings it back
	 * (AB_MCP_Transfer_View::named_posts()).
	 *
	 * @param array                         $put     put of unpaired(), its names with why.
	 * @param array<string,array>           $removed The entries of these, by name_key().
	 * @param array[]                       $written What the click writes (AB_MCP_Put_Live::writes()).
	 * @param array                         $lines   fetched().
	 * @return array
	 */
	private static function taken_out( array $put, array $removed, array $written, array $lines ) {
		$put['trash'] = AB_MCP_Sync_Out::each( $removed, AB_MCP_Put_Live::along( $written ), static fn(): array => AB_MCP_Sync_Out::versions( $written, $lines ) );
		$none         = array_intersect_key( array_diff_key( $removed, $put['trash'] ), $put['names'] );
		$put['names'] = array_diff_key( $put['names'], $none );
		$put['stay'] -= count( $none );
		$put['binned'] = array_values( array_map( static fn( array $entry ): int => AB_MCP_Sync_Out::page( $entry['kind'], $entry['subtype'] ?? null ) ? (int) ( $entry['live']['ref'] ?? 0 ) : 0, $none ) );
		// One the copy has no note of keeps the reason it has without a click that takes such things out.
		foreach ( array_diff( array_intersect_key( $put['trash'], $put['names'] ), array( 'removed' ) ) as $key => $why ) {
			$put['names'][ $key ] = array(
				'why' => 'out',
				'out' => '' !== $why ? $why : ( AB_MCP_Sync_Out::site( $put['names'][ $key ]['kind'], $put['names'][ $key ]['subtype'] ) ? AB_MCP_Sync_Out::site_left() : ( 'post' === $put['names'][ $key ]['kind'] ? 'rest' : 'other' ) ),
			) + $put['names'][ $key ];
		}
		return $put;
	}

	/**
	 * put of unpaired() without AlphaBridge Pro, which lays pages and posts into
	 * the trash of this site: each of gone its click would take has why pro, so
	 * the number beside «Get Pro» is that of what the question names then. By
	 * the rules of that click alone: what the report offers it (trashed), or the
	 * next fetching pairs (AB_MCP_Sync_Start::counts_late()), and
	 * AB_MCP_Sync_Out::each() lets go. Menu items, categories and tags keep
	 * the reason they have. Reads only.
	 *
	 * @param array               $put     put of unpaired(), its names with why.
	 * @param array<string,array> $removed gone of unpaired().
	 * @param string              $source  The source of the confirmed key.
	 * @return array
	 */
	private static function with_pro( array $put, array $removed, $source ) {
		$would = array();
		$late  = null;
		foreach ( $removed as $key => $entry ) {
			if ( ! isset( $entry['trashed'] ) || ! AB_MCP_Sync_Out::page( $entry['kind'], $entry['subtype'] ?? null ) ) {
				continue;
			}
			if ( empty( $entry['pair'] ) ) {
				$late = $late ?? AB_MCP_Sync_Start::late( $source, 'post' );
				$was  = $late[ "post\0" . $entry['live']['ref'] ] ?? null;
				$row  = null === $was ? null : AB_MCP_Sync_Rows::post( (int) $entry['live']['ref'] );
				$live = array(
					'kind'     => 'post',
					'hash'     => $entry['hash'],
					'modified' => AB_MCP_Sync_Rows::modified_at( $row['post_modified_gmt'] ?? null ),
				) + $entry['live'];
				if ( ! is_array( $row ) || ! AB_MCP_Sync_Start::counts_late( $was, $entry['copy'], $live ) ) {
					continue;
				}
			}
			$would[ $key ] = array( 'action' => 'remove' ) + $entry;
		}
		foreach ( array() === $would ? array() : array_keys( AB_MCP_Sync_Out::each( $would ), '', true ) as $key ) {
			$put['names'][ $key ]['why'] = 'pro';
		}
		return $put;
	}

	/**
	 * Whether an entry is of nothing but what no click may read on the copy
	 * (AB_MCP_Sync_Start::locked()): then that alone says whether it counts,
	 * and the entry counts nowhere. A piece a takeover writes is none: a page
	 * whose script and address the copy changed is a new one for the report.
	 *
	 * @param array $entry  The entry; where the match found no counterpart, with its candidates.
	 * @param array $locked locked() of the report.
	 * @return bool
	 */
	private static function shut( array $entry, array $locked ) {
		$refs = array_column( isset( $entry['staging']['ref'] ) ? array( $entry['staging'] ) : (array) ( $entry['candidates']['staging'] ?? array() ), 'ref' );
		$open = array_filter( $refs, static fn( $ref ): bool => ! array_key_exists( (string) ( $entry['kind'] ?? '' ) . '|' . AB_MCP_Sync_Post_Writer::bytes( $ref ), $locked ) );
		return array() !== $refs && array() === $open && ! in_array( $entry['single']['action'] ?? null, self::TAKEABLE, true );
	}

	/**
	 * Why a change of the copy stays there when a click goes, by what the
	 * report says of it alone, the first that holds: gone, deleted on this
	 * site since; removed, removed on the copy (contents, a must-use plugin,
	 * which no click takes out, and a plugin or
	 * theme this site keeps; asked only of
	 * what is proven removed; what a click could take out of this site
	 * has out instead, taken_out()); part, something was removed
	 * from it there, so it stays whole (a menu: in_menus()); setting, one each
	 * website has for itself; pro, a takeover
	 * writes it, so it goes with AlphaBridge Pro; unclear, it differs,
	 * nothing says which site changed it, and the person can decide it on the
	 * page (AB_MCP_Sync_Push::decidable()); switch, a plugin of which only
	 * whether it runs differs, and nothing says who changed that; both, a
	 * plugin or theme, or which theme runs, changed on both sites, asked
	 * before pro, which leaves it too; differs, one of these that differs, or
	 * whose files do, and nothing says where it was changed; must_use, a must-use plugin the copy
	 * has, new there or changed, before pro as well: a host or a tool that
	 * copies a site locks or hides the copy with one, or keeps it from sending
	 * mail; theme, a setting of the theme that stays (one that differs and has
	 * no base is unclear, though nobody decides it on the page); language, a file of a translation
	 * the live site keeps its own of; file, a file of the uploads no
	 * takeover writes for its type; protected, a folder of the uploads
	 * whose files stay, as a plugin protects it; struck, an area WordPress took
	 * a widget out of on the copy; ''
	 * for every other. Reads only.
	 *
	 * @param array $entry The entry, no piece the click takes.
	 * @param int   $stays stayed() of it.
	 * @return string
	 */
	public static function why_stays( array $entry, $stays ) {
		$kind   = (string) ( $entry['kind'] ?? '' );
		$result = $entry['result'] ?? null;
		$action = $entry['action'] ?? null;
		if ( 'language' === ( $entry['subtype'] ?? null ) ) {
			return 2 === $stays && 'waits' !== $action && self::pro_takes( $entry ) ? 'pro' : 'language';
		}
		if ( 'plugin_settings' === $kind ) {
			if ( AB_MCP_Sync_Plugin_Settings::stays( $entry['staging']['ref'] ?? '' ) ) {
				return 'plugin_settings';
			}
			if ( 'conflict' === $result ) {
				return 'both';
			}
			// Different on the two sites without a pair: nothing says which of them changed them.
			return ! empty( $entry['locks'] ) || 'pair' !== $action ? ( 2 === $stays && 'waits' !== $action && self::pro_takes( $entry ) ? 'pro' : 'plugin_settings' ) : 'unclear';
		}
		if ( ! empty( $entry['apart'] ) ) {
			return 'differs';
		}
		if ( 'theme_mod' === $kind && 'deleted_live_changed_staging' === $result ) {
			return ''; // A setting has no trash to bring it back from: the person sets it here again.
		}
		if ( 'deleted_live_changed_staging' === $result && ( 'environment' !== $kind || in_array( $entry['subtype'] ?? null, AB_MCP_Sync_Decision::SWAPPED, true ) ) ) {
			return 'gone';
		}
		if ( in_array( $result, self::REMOVED, true ) && ( 'mu_plugin' === ( $entry['subtype'] ?? null ) || AB_MCP_Sync_Start::content( $kind, (string) ( $entry['subtype'] ?? '' ) ) || ( 'keep' === $action && in_array( $entry['subtype'] ?? null, AB_MCP_Sync_Decision::SWAPPED, true ) ) ) ) {
			return 'removed';
		}
		if ( ( 'option' === $kind && in_array( (string) ( $entry['staging']['ref'] ?? '' ), AB_MCP_Sync_Option_Schema::FIELDS, true ) ) || ( 'core' === ( $entry['subtype'] ?? null ) && 'locale' === ( $entry['ref'] ?? null ) ) ) {
			return 'setting';
		}
		if ( ! empty( $entry['struck'] ) ) {
			return 'struck';
		}
		$unit = in_array( $entry['subtype'] ?? null, array_keys( AB_MCP_Sync_Pairs::COPY_PARTS ), true );
		if ( $unit && 'conflict' === $result ) {
			return 'both';
		}
		if ( 'mu_plugin' === ( $entry['subtype'] ?? null ) && 'remove' !== $action ) {
			return 'must_use';
		}
		if ( 'upload_folder' === ( $entry['subtype'] ?? null ) ) {
			return 'protected';
		}
		if ( 'upload' === ( $entry['subtype'] ?? null ) && in_array( 'files:code_in_uploads', array_column( (array) ( $entry['locks'] ?? array() ), 'key' ), true ) ) {
			return 'file';
		}
		if ( 2 === $stays && 'waits' !== $action && self::pro_takes( $entry ) ) {
			return 'pro';
		}
		if ( 'unclear' === $result && AB_MCP_Sync_Push::decidable( $entry ) ) {
			return 'unclear';
		}
		$differs = (array) ( $entry['differs'] ?? array() );
		$files   = $entry['parts']['files'] ?? ( in_array( 'files', $differs, true ) ? 'open' : 'equal' );
		if ( 'plugin' === ( $entry['subtype'] ?? null ) && in_array( 'activation', $differs, true ) && ( 'switch' === $action || 'open' === ( $entry['parts']['activation'] ?? 'open' ) ) && empty( $entry['locks'] ) && ! in_array( $files, array( 'open', 'conflict', 'changed_on_staging' ), true ) ) {
			return 'switch';
		}
		if ( $unit && ( 'differs' === $result || 'open' === $files ) ) {
			return 'differs';
		}
		if ( self::logo_waits( $entry ) && ! wp_is_block_theme() ) {
			return 'theme'; // As a theme without the site editor shows it, in the Customizer.
		}
		if ( 'theme_mod' !== $kind ) {
			return '';
		}
		// Different on the two sites without a pair: nothing says which of them changed it.
		return 'pair' === $action ? 'unclear' : 'theme';
	}

	/**
	 * Whether AlphaBridge Pro takes a change of the copy with the same click,
	 * as far as its entry says so: not a plugin or theme in an older version
	 * than the one here, or without a version that reads as one, nor one of which
	 * the copy only turned something off, not another unit of the code both sites changed, and
	 * nothing new of a kind no run makes (AB_MCP_Sync_Kinds::lock(): an area
	 * of widgets, a setting or the additional CSS this site does not have), and
	 * no setting of a theme, no logo and no form where the entrance is here without a writer of them.
	 * Pro asks more, and with it its own list counts, not this. So the number
	 * beside «Get Pro» can still be too high in three rare cases: widgets added
	 * or removed on this site, a new menu item this site may have already, and
	 * an account that may not change files.
	 *
	 * @param array $entry An entry stayed() gives 2 for, none that waits.
	 * @return bool
	 */
	private static function pro_takes( array $entry ) {
		$kind   = (string) ( $entry['kind'] ?? '' );
		$action = $entry['action'] ?? null;
		if ( 'plugin_settings' === $kind ) {
			return 'take_over' === $action && empty( $entry['locks'] );
		}
		if ( 'theme_mod' === $kind && null !== AB_MCP_Put_Live::admitted() && null === AB_MCP_Sync_Engine::writer( $kind, '' ) ) {
			return false; // The entrance is there, of a version that writes no setting of a theme: none goes with it.
		}
		if ( isset( AB_MCP_Sync_Forms::TYPES[ $entry['subtype'] ?? '' ] ) && null !== AB_MCP_Put_Live::admitted() && null === AB_MCP_Sync_Engine::writer( $kind, $entry['subtype'] ) ) {
			return false;
		}
		if ( self::logo_waits( $entry ) ) {
			return false;
		}
		if ( 'environment' !== $kind ) {
			return 'create' !== $action || null === AB_MCP_Sync_Kinds::lock( $kind, 'create' );
		}
		if ( ! in_array( $entry['subtype'] ?? null, AB_MCP_Sync_Decision::SWAPPED, true ) ) {
			return 'choose' !== $action;
		}
		$there = AB_MCP_Store_Inputs::read( 'unit.version', $entry['staging']['version'] ?? null );
		$here  = AB_MCP_Store_Inputs::read( 'unit.version', $entry['live']['version'] ?? null );
		if ( 'switch' === $action && AB_MCP_Sync_Pairs::is_off( (array) ( $entry['staging'] ?? array() ), (array) ( $entry['live'] ?? array() ) ) ) {
			return false;
		}
		if ( in_array( $action, array( 'take_over', 'choose' ), true ) ) {
			return null !== $there && null !== $here && version_compare( $there, $here, '>=' );
		}
		return 'create' !== $action || null !== $there;
	}

	/**
	 * Whether an entry is the logo and the entrance here is of a version that
	 * does not write it (AB_MCP_Sync_Engine::writes_logo()).
	 *
	 * @param array $entry The entry.
	 * @return bool
	 */
	private static function logo_waits( array $entry ) {
		return 'option' === ( $entry['kind'] ?? null ) && AB_MCP_Sync_Option_Schema::LOGO === ( $entry['staging']['ref'] ?? null ) && null !== AB_MCP_Put_Live::admitted() && ! AB_MCP_Sync_Engine::writes_logo();
	}

	/**
	 * put of unpaired() with each menu something was removed from on the copy
	 * as one change: nothing of it goes, so what it holds counts with it
	 * alone, and parts names what was removed; where none of it is proven
	 * removed, nothing is said of it. An item deleted on this site keeps its
	 * own line (it has another way), as one whose menu the report does not
	 * have.
	 *
	 * @param array   $put   put of unpaired(), its names with why.
	 * @param array[] $locks The entries with the lock menu:remove_item by name_key(): the menus and what they hold; with them what was removed before the first fetching.
	 * @return array
	 */
	private static function in_menus( array $put, array $locks ) {
		$menus = array();
		foreach ( $locks as $key => $entry ) {
			foreach ( 'menu' === $entry['kind'] ? array( 'live', 'staging' ) : array() as $side ) {
				$menus[ $side . '|' . (string) ( $entry[ $side ]['ref'] ?? '' ) ] = $key;
			}
		}
		$names = array();
		foreach ( $put['names'] as $key => $one ) {
			$entry = 'gone' === $one['why'] ? null : ( $locks[ $key ] ?? null );
			$home  = 'menu' === ( $entry['kind'] ?? null ) ? $key : null;
			foreach ( array( 'live', 'staging' ) as $side ) {
				foreach ( (array) ( $entry[ $side ]['identity']['menus'] ?? array() ) as $menu ) {
					$home = $home ?? $menus[ $side . '|' . $menu ] ?? null;
				}
			}
			if ( null === $home ) {
				$names[ $key ] = $one;
				continue;
			}
			$whole          = in_array( $locks[ $home ]['result'], self::REMOVED, true );
			$put['stay']   -= isset( $names[ $home ] ) ? 1 : 0;
			$names[ $home ] = $names[ $home ] ?? self::named_by( $locks[ $home ] ) + array(
				'why'   => $whole ? 'removed' : '',
				'parts' => array(),
			);
			if ( $key !== $home && 'removed' === $one['why'] ) {
				$names[ $home ]['why']     = $whole ? 'removed' : 'part';
				$names[ $home ]['parts'][] = $one;
			}
		}
		$put['names'] = $names;
		return $put;
	}

	/**
	 * The images the pieces of a report name, in a reading of its own before
	 * they are listed: needs (needs()), and stays, the pieces a click cannot
	 * take as one of those images does not go: it cannot (can_go()), or the
	 * click left it. Null where a part does not read. Reads only.
	 *
	 * @param array $found  AB_MCP_Sync_Report::find(), done.
	 * @param array $leaves What the click leaves, by key (AB_MCP_Put_Live::leaves()).
	 * @return array{needs:array<string,array<string,int>>,stays:array<string,true>}|null
	 */
	private static function images_of( array $found, array $leaves = array() ) {
		$parts  = array();
		$images = array();
		$names  = array();
		foreach ( null === $found['index'] ? array() : $found['index']['parts'] as $part ) {
			$list = AB_MCP_Sync_Proposal::read_part( $found['gid'], $part, AB_MCP_Sync_Report::concurrent() );
			if ( is_wp_error( $list ) ) {
				return null;
			}
			foreach ( array_filter( $list, 'is_array' ) as $entry ) {
				$key           = self::key_of( $entry );
				$names[ $key ] = self::images_named( $entry );
				if ( self::image_differs( $entry ) ) {
					$images[ $key ] = (int) $entry['n'];
					$leaves        += self::can_go( $entry ) ? array() : array( $key => true );
				}
				if ( AB_MCP_Sync_Push::own_piece( $entry ) && isset( $entry['single'] ) ) {
					$parts[ $key ] = self::put_part( $entry );
				}
			}
		}
		$needs = self::needs( $parts, $images, $names );
		return array(
			'needs' => $needs,
			'stays' => array_map( '__return_true', array_filter( $needs, static fn( array $of ): bool => array() !== array_intersect_key( $of, $leaves ) ) ),
		);
	}

	/**
	 * The rows of the page a click leaves behind, each with its reason in
	 * place of its button (refused.why, for AB_MCP_Transfer_Held::text()):
	 * what its last takeover for this report found (taken()), else what the
	 * newest click of the person found, while the copy holds what that click
	 * bound (AB_MCP_Put_Live::left()), or that it is the home page here
	 * (homes()), or that this one keeps its address (waits()); and a page that
	 * names an image that stays, for one of these or as the report holds it
	 * back (stays): its button would take it without the image. Where the file of that image
	 * did not come along, the sentence for that (image). A row the report
	 * holds back itself keeps its own; an address free by now is no reason
	 * (AB_MCP_Transfer_Held::now()). Only for the page: a click tries each
	 * again. The same of what has its row on another page of the list, by key
	 * (left of put). Reads only.
	 *
	 * @param array   $out   The entrance, with its rows and put.
	 * @param array[] $taken The last closed takeover by entry (taken()).
	 * @return array
	 */
	private static function left_rows( array $out, array $taken ) {
		$put  = (array) $out['unpaired']['put'];
		$left = AB_MCP_Put_Live::left( $out ) + AB_MCP_Put_Live::homes( $out ) + AB_MCP_Put_Live::waits( $out );
		$bare = AB_MCP_Put_Live::bare( $out );
		$own  = static fn( $key, $n ) => AB_MCP_Transfer_Held::now( isset( $taken[ $n ] ) ? AB_MCP_Transfer_Held::why( $taken[ $n ], $n ) : ( $left[ $key ] ?? null ) );
		$said = static function ( $key, $n, $offered ) use ( $put, $taken, $own, $bare ) {
			$why   = $own( $key, $n );
			$needs = array_filter( $offered && null === $why ? (array) ( $put['needs'][ $key ] ?? array() ) : array(), static fn( $i ): bool => ! isset( $taken[ $i ] ) || ! AB_MCP_Transfer_Held::done( $taken[ $i ] ) );
			foreach ( $needs as $image => $i ) {
				$why = isset( $put['stays'][ $key ] ) || null !== $own( $image, $i ) ? array() : $why;
			}
			if ( null === $why && array() === array_intersect_key( $needs, $bare ) ) {
				return null;
			}
			return array(
				'code' => null === $why ? 'ab_mcp_sync_media_missing' : 'ab_mcp_sync_locked',
				'text' => '',
			) + ( null === $why ? array( 'image' => true ) : array( 'why' => $why ) );
		};
		foreach ( $out['pieces'] as $i => $piece ) {
			$refused = 'goes' === $piece['verdict'] ? $said( $piece['kind'] . '|' . $piece['ref'], (int) $piece['n'], null !== $piece['form'] ) : null;
			if ( null !== $refused ) {
				$out['pieces'][ $i ] = array_replace(
					$piece,
					array(
						'form'    => null,
						'plan'    => null,
						'refused' => $refused,
					)
				);
			}
		}
		$shown = array();
		foreach ( $out['pieces'] as $piece ) {
			$shown[ $piece['kind'] . '|' . $piece['ref'] ] = true;
		}
		foreach ( array_diff_key( (array) ( $put['goal'] ?? array() ) + array_column( (array) ( $put['set'] ?? array() ), null, 'key' ), $shown + array_column( (array) ( $put['rows'] ?? array() ), null, 'key' ) ) as $key => $one ) {
			// Its row stands on another page: what the list «Stayed on the copy» says of it; null where the reason is none any more.
			$refused = empty( $one['goes'] ) && empty( $one['after'] ) ? null : $said( $key, 0, true );
			if ( null !== $refused || isset( $left[ $key ] ) ) {
				$out['unpaired']['put']['left'][ $key ] = $refused;
			}
		}
		foreach ( $out['unpaired']['rows'] as $i => $row ) {
			$decide  = (array) $row['decide'];
			$way     = empty( $decide['gone'] ) && ( 'form' === ( $decide['way'] ?? null ) || is_array( $decide['refused'] ?? null ) ) ? $decide['way'] : '';
			$refused = '' === $way ? null : $said( (string) ( $put['rows'][ (int) $row['n'] ]['key'] ?? '' ), (int) $row['n'], 'form' === $way );
			if ( null !== $refused ) {
				$out['unpaired']['rows'][ $i ]['decide'] = array(
					'way'     => 'refused',
					'refused' => $refused,
					'effect'  => $decide['effect'] ?? array(),
				);
			}
		}
		return $out;
	}

	/**
	 * The key of an entry: its kind and its ref on staging, as goal of
	 * unpaired() has them.
	 *
	 * @param array $entry The entry.
	 * @return string
	 */
	private static function key_of( array $entry ) {
		return (string) ( $entry['kind'] ?? '' ) . '|' . (string) ( $entry['staging']['ref'] ?? '' );
	}

	/**
	 * The pairs the fetching made for AlphaBridge Pro, which the list of the
	 * page leaves out where no writer of theirs is here: by kind the subtypes
	 * it keeps, none for a kind left out whole. A category and a tag stay, as
	 * the sentence of the pairs counts them (AB_MCP_Sync_Pickup::PAIRS_TERMS).
	 *
	 * @return array<string,string[]>
	 */
	private static function pairs_without() {
		$writers = AB_MCP_Sync_Writers::all();
		$out     = array_fill_keys( array( 'menu', 'menu_item', 'widget_area', 'custom_css', 'option', 'theme_mod', 'plugin_settings' ), array() );
		$out    += array(
			'post' => array_keys( $writers['post'] ?? array() ),
			'term' => array_merge( AB_MCP_Sync_Pickup::PAIRS_TERMS, array_keys( $writers['term'] ?? array() ) ),
		);
		foreach ( $out as $kind => $keeps ) {
			if ( isset( $writers[ $kind ] ) && ( array() === $keeps || isset( $writers[ $kind ][ AB_MCP_Sync_Writers::WHOLE ] ) ) ) {
				unset( $out[ $kind ] );
			}
		}
		return $out + ( AB_MCP_Sync_Push::chooses_code() ? array() : array_fill_keys( array_keys( AB_MCP_Sync_Pairs::COPY_PARTS ), array() ) );
	}

	/**
	 * The key of an entry among the names of unpaired(): key_of(), a unit of
	 * the code subtype|ref, as the list of an entrance keys it
	 * (AB_MCP_Put_Live::SEAM); its number where the copy gives it no ref.
	 *
	 * @param array $entry The entry.
	 * @return string
	 */
	private static function name_key( array $entry ) {
		if ( 'environment' === ( $entry['kind'] ?? null ) ) {
			return (string) ( $entry['subtype'] ?? '' ) . '|' . (string) ( $entry['ref'] ?? '' );
		}
		return isset( $entry['staging']['ref'] ) ? self::key_of( $entry ) : '#' . (int) ( $entry['n'] ?? 0 );
	}

	/**
	 * What AB_MCP_Transfer_View::change_word() names an entry by: its kind
	 * (a unit of the code its subtype), its subtype, its ref on this site ('0'
	 * for none), on the copy, and what the report calls it (slug, file, the
	 * theme that runs there); of a menu item its menus on this site as well, of
	 * a plugin the plugins its version on the copy needs (needs).
	 *
	 * @param array $entry The entry.
	 * @return array
	 */
	private static function named_by( array $entry ) {
		$unit     = 'environment' === ( $entry['kind'] ?? null );
		$identity = $unit ? array( 'slug' => $entry['staging']['stylesheet'] ?? '' ) : self::identity_of( $entry );
		$name     = '';
		foreach ( array( 'post_name', 'slug', 'file' ) as $field ) {
			$name = '' === $name && is_string( $identity[ $field ] ?? null ) ? $identity[ $field ] : $name;
		}
		return array(
			'kind'    => (string) ( $unit ? $entry['subtype'] ?? '' : $entry['kind'] ?? '' ),
			'subtype' => $unit ? '' : (string) ( $entry['subtype'] ?? '' ),
			'live'    => (string) ( $entry['live']['ref'] ?? '0' ),
			'ref'     => (string) ( $unit ? $entry['ref'] ?? '' : $entry['staging']['ref'] ?? '' ),
			'name'    => $name,
		) + ( 'menu_item' === ( $entry['kind'] ?? null ) ? array( 'menus' => (array) ( $entry['live']['identity']['menus'] ?? array() ) ) : array() )
			+ ( $unit && 'plugin' === ( $entry['subtype'] ?? null ) && ! empty( $entry['staging']['requires'] ) ? array( 'needs' => array_filter( (array) $entry['staging']['requires'], 'is_string' ) ) : array() );
	}

	/**
	 * Whether the click of «Put this state live» can take a piece over from
	 * this report: the report lets it go, or it is a conflict of its pair that
	 * waits for the choice alone (AB_MCP_Sync_Push::decidable(); no lock of its
	 * own, as an image a file of which is missing), which the click makes.
	 *
	 * @param array $entry The entry.
	 * @return bool
	 */
	private static function can_go( array $entry ) {
		$verdict = $entry['single']['verdict'] ?? null;
		return 'goes' === $verdict || ( 'conflict' === ( $entry['result'] ?? null ) && 'locked' !== $verdict && AB_MCP_Sync_Push::decidable( $entry ) );
	}

	/**
	 * Whether an entry takes one of the places of the first page (PIECES) and
	 * of the choices (CHOSEN): on the page each does, as it is listed there;
	 * for a click ($leaves, what it leaves by key) only what can go, so that
	 * what stays never hides what goes. The one rule for the pieces, the rows
	 * on both sites and the contents a fetching brings.
	 *
	 * @param array      $entry  The entry.
	 * @param array|null $leaves AB_MCP_Put_Live::leaves() with stays of images_of(); null for the page.
	 * @return bool
	 */
	private static function placed( array $entry, $leaves ) {
		return null === $leaves || ( self::can_go( $entry ) && ! isset( $leaves[ self::key_of( $entry ) ] ) );
	}

	/**
	 * The images each piece must not go before (needs of unpaired()): those
	 * of $images it names in what it holds, or that what it brings along
	 * names (a pattern).
	 *
	 * @param array[]             $parts  put_part() by key.
	 * @param array<string,int>   $images The entry of each image that differs (image_differs()), by key.
	 * @param array<string,array> $names  images_named() by key.
	 * @return array<string,array<string,int>> By the key of the piece the entries by the key of the image; none for one that names none.
	 */
	private static function needs( array $parts, array $images, array $names ) {
		$out = array();
		foreach ( $parts as $key => $one ) {
			$named = array();
			foreach ( array_merge( array( (string) $key ), $one['with'] ) as $part ) {
				$named += array_flip( $names[ $part ] ?? array() );
			}
			$out[ $key ] = array_intersect_key( $images, $named );
		}
		return array_filter( $out );
	}

	/**
	 * Whether an entry is an image on both sites whose version on staging is
	 * not the one here, or may not be: changed there, or not read. While it
	 * is, an address in the contents of a page can name a file that is not
	 * here (needs of unpaired()).
	 *
	 * @param array $entry The entry.
	 * @return bool
	 */
	private static function image_differs( array $entry ) {
		return 'attachment' === ( $entry['kind'] ?? null )
			&& isset( $entry['pair']['id'] )
			&& 'changed_alike' !== ( $entry['result'] ?? null )
			&& in_array( $entry['sides']['staging'] ?? null, array( 'changed', 'not_compared' ), true );
	}

	/**
	 * The images on both sites an entry names in what it holds, by key: not
	 * its featured image, which WordPress shows by its number as it is here,
	 * and not the parent of an image; none for an image itself.
	 *
	 * @param array $entry The entry.
	 * @return string[]
	 */
	private static function images_named( array $entry ) {
		$out = array();
		foreach ( 'attachment' === ( $entry['kind'] ?? null ) ? array() : (array) ( $entry['single']['bound'] ?? array() ) as $site ) {
			if ( 'attachment' === ( $site['kind'] ?? null ) && ! in_array( $site['at'] ?? '', array( 'meta:_thumbnail_id', 'post_parent' ), true ) ) {
				$out[] = 'attachment|' . (string) $site['id'];
			}
		}
		return $out;
	}

	/**
	 * How an entry that is no piece counts for the question of «Put this
	 * state live» (unpaired(), Pz of «Pro-Klick»): 0 where the copy did not
	 * change it (changed on this site only, the same, only on this site, nothing to do); 2 where
	 * a takeover writes it (new or changed on the copy, a plugin or theme
	 * switched or removed there, a conflict of a pair, waiting for an object
	 * of the same takeover); 1 for every other change of the copy (locked, a
	 * menu item, a term or one of the site editor removed there, of which AB_MCP_Sync_Out::each() says
	 * whether it goes,
	 * an unclear pair, new on both sites, a unit that differs without a
	 * pair, one deleted on one site and changed on the other, of which the
	 * live site keeps its own; a plugin or theme removed there that is kept
	 * here; not a file of the uploads a plugin took away; a plugin or theme
	 * whose files are settled, but not which main files of it run).
	 * Locked and an unclear pair count only where their result shows a change
	 * of the copy (COPY_CHANGED): a table of a plugin with the same
	 * rows and schema on both sites (counted) is locked and no change (A
	 * after Codex on 107682e2). 0 as well for what changes without a person
	 * (the first lines below; the steering, 23.12.2026), for widgets no
	 * visitor sees (unseen_area()), and for an area where all that differs is
	 * a widget WordPress took out of it on the copy (struck of the entry), which
	 * the list still names (unpaired()). Public: Pro asks
	 * this same rule instead of a copy of its own. Reads only.
	 *
	 * @param array $entry An entry of the report, no piece, or one deleted on one of the sites.
	 * @return int
	 */
	public static function stayed( array $entry ) {
		// What changes without a person is no change of the copy: a value of its
		// server, the version of WordPress (it updates itself on this site; a
		// newer one on the copy gives no report), a table (a plugin writes its own as it runs), the other files
		// of the uploads (a page builder writes its styles there anew), a term
		// Polylang keeps a language or a translation in, an option
		// that is no setting of WordPress with a field of its own.
		$unit = (string) ( $entry['subtype'] ?? '' );
		if ( in_array( $unit, array( 'host', 'table', 'files' ), true )
			|| ( 'term' === ( $entry['kind'] ?? null ) && in_array( $unit, AB_MCP_Sync_Languages::TAXONOMIES, true ) )
			|| ( 'core' === $unit && 'wordpress' === ( $entry['ref'] ?? null ) )
			|| ( 'option' === ( $entry['kind'] ?? null ) && ! AB_MCP_Sync_Option_Schema::everyday( $entry['staging']['ref'] ?? '' ) && ! in_array( (string) ( $entry['staging']['ref'] ?? '' ), AB_MCP_Sync_Option_Schema::FIELDS, true ) ) ) {
			return 0;
		}
		if ( ! empty( $entry['apart'] ) ) {
			return self::was_draft( $entry ) ? 1 : 0;
		}
		$action = (string) ( $entry['action'] ?? '' );
		$result = $entry['result'] ?? null;
		// A setting of a theme or the settings of a plugin the copy has no more: that they are missing never says that a person removed them.
		if ( in_array( $entry['kind'] ?? null, array( 'theme_mod', 'plugin_settings' ), true ) && in_array( $result, self::REMOVED, true ) ) {
			return 0;
		}
		// The entrance is here, of a version that writes no settings of a plugin: it says nothing of them, as before.
		if ( 'plugin_settings' === ( $entry['kind'] ?? null ) && null !== AB_MCP_Put_Live::admitted() && null === AB_MCP_Sync_Engine::writer( 'plugin_settings', '' ) ) {
			return 0;
		}
		// An area the copy has no more is no change of a person only where another theme runs there.
		if ( 'widget_area' === ( $entry['kind'] ?? null ) && ( ! empty( $entry['other_theme'] ) || ! empty( $entry['struck']['alone'] ) || self::unseen_area( $entry ) ) ) {
			return 0;
		}
		if ( 'remove' === $action && ( AB_MCP_Sync_Out::structure( $entry['kind'] ?? null, $unit ) || AB_MCP_Sync_Out::site( $entry['kind'] ?? null, $unit ) ) ) {
			return 1;
		}
		if ( in_array( $action, array( 'take_over', 'create', 'switch', 'switch_theme', 'remove', 'waits' ), true ) || ( 'choose' === $action && 'conflict' === $result ) ) {
			return 2;
		}
		$shown = in_array( $result, self::COPY_CHANGED, true );
		$kept  = 'keep' === $action && ( in_array( $result, array( 'deleted_against_changed_live', 'deleted_live_changed_staging' ), true ) || ( 'deleted_on_staging' === $result && in_array( $unit, AB_MCP_Sync_Decision::SWAPPED, true ) ) );
		// A part of a unit that differs and has no base yet, whatever the other part says.
		$open  = array() !== array_intersect( (array) ( $entry['differs'] ?? array() ), array_keys( (array) ( $entry['parts'] ?? array() ), 'open', true ) );
		return $kept || $open || ( in_array( $action, array( 'locked', 'choose' ), true ) && $shown ) || 'differs' === $result || ( 'pair' === $action && 'equal' !== ( $entry['proposal'] ?? null ) ) ? 1 : 0;
	}

	/**
	 * Whether a rest is a draft a click left here that a person published
	 * since (AB_MCP_Transfer_Held::draft_public()), by the run that made it.
	 * Any other rest says nothing here. Reads only.
	 *
	 * @param array $entry An entry of a rest.
	 * @return bool
	 */
	private static function was_draft( array $entry ) {
		$run   = (int) ( $entry['pair']['last_run'] ?? 0 );
		$steps = $run > 0 ? AB_MCP_Sync_Run::steps( $run ) : null;
		foreach ( is_array( $steps ) ? (array) AB_MCP_Transfer_Held::drafts( $steps ) : array() as $one ) {
			if ( AB_MCP_Transfer_Held::draft_public( $one ) === (int) ( $entry['live']['ref'] ?? -1 ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether no visitor sees an area of widgets of the report on either site:
	 * it is none of a theme (AB_MCP_Sync_Widget_Times::area()), or it holds no
	 * widget on one site and none on the other, or is not there: WordPress
	 * writes the empty ones by itself as it saves a widget. A side whose
	 * widgets were not read says nothing.
	 *
	 * @param array $entry The entry of a widget area.
	 * @return bool
	 */
	private static function unseen_area( array $entry ) {
		$lists = array();
		foreach ( array( 'staging', 'live' ) as $side ) {
			$one = $entry[ $side ] ?? null;
			if ( isset( $one['ref'] ) && ! AB_MCP_Sync_Widget_Times::area( $one['ref'] ) ) {
				return true;
			}
			if ( null !== $one && array( 'ref' ) !== array_keys( $one ) ) {
				// It is there; without a line its pair gives the ref alone.
				$lists[] = $one['instances'] ?? null;
			}
		}
		return array() !== $lists && array() === array_filter( $lists, static fn( $ids ): bool => array() !== $ids );
	}

	/**
	 * What «Put this state live» binds of a piece or a conflict of the
	 * report (unpaired(), the seam for Pz): kind, subtype, its ref on this
	 * site (live, 0 for none, also of one deleted here for good), the key (kind|ref on staging) of each
	 * object that goes with it (with: single.with), whether the click can
	 * take it (goes: can_go()), and where it cannot yet, the keys of the new
	 * objects it waits for alone (after: case 0 of AB_MCP_Sync_Single, the
	 * new parent of a new page; and case 9 for a new form that waits itself,
	 * for the page it leads to) and the plugins that run here only with this
	 * click (plugins of the entry), none where anything else holds it;
	 * AB_MCP_Put_Live adds the versions (AB_MCP_Put_Live::parts()).
	 *
	 * @param array $entry The entry.
	 * @return array
	 */
	private static function put_part( array $entry ) {
		$with = array();
		foreach ( (array) ( $entry['single']['with'] ?? array() ) as $one ) {
			$with[] = (string) ( $one['kind'] ?? '' ) . '|' . (string) ( $one['ref'] ?? '' );
		}
		sort( $with );
		$held = (array) ( $entry['single']['held'] ?? array() );
		$new  = array_filter( $held, static fn( array $site ): bool => 0 === ( $site['case'] ?? null ) || ( 9 === ( $site['case'] ?? null ) && isset( $site['id'] ) && isset( AB_MCP_Sync_Forms::TYPES[ $site['subtype'] ?? '' ] ) ) );
		return array(
			'n'       => (int) $entry['n'],
			'kind'    => (string) $entry['kind'],
			'subtype' => (string) ( $entry['subtype'] ?? '' ),
			'live'    => AB_MCP_Sync_Out::DELETED === ( $entry['back'] ?? null ) ? 0 : (int) ( $entry['live']['ref'] ?? 0 ),
			'slug'    => (string) ( $entry['staging']['identity']['post_name'] ?? '' ),
			'with'    => $with,
			'goes'    => self::can_go( $entry ) && empty( $entry['plugins'] ),
			'after'   => count( $new ) === count( $held ) && empty( $entry['locks'] ) ? array_merge( array_values( array_map( static fn( array $site ): string => (string) ( $site['kind'] ?? '' ) . '|' . (string) $site['id'], $new ) ), (array) ( $entry['plugins'] ?? array() ) ) : array(),
		);
	}

	/**
	 * The set of «Put this state live» (unpaired()) with an entry that is a
	 * conflict: its pair and key and what put_part() binds of it, where its
	 * pair is active (as decision_of() asks it); else as it was.
	 *
	 * @param array[] $set   The set so far, by pair.
	 * @param array   $entry The entry.
	 * @param string  $key   Its key on staging.
	 * @return array[]
	 */
	private static function put_set( array $set, array $entry, $key ) {
		$id   = (int) ( $entry['pair']['id'] ?? 0 );
		$pair = $id > 0 ? AB_MCP_Sync_Pairs::get( $id ) : null;
		if ( ! is_array( $pair ) || 'active' !== $pair['state'] ) {
			return $set;
		}
		$set[ $id ] = array(
			'pair' => $id,
			'key'  => (string) $key,
		) + self::put_part( $entry );
		return $set;
	}

	/**
	 * What the row of a piece changed on both sites offers (P2b of «Paaren»,
	 * E, H3; a conflict of an active pair as well, W2 of «Paaren 2»): the
	 * way, in this order: run, the run of this piece is open; result, its
	 * last takeover for this report wrote and is not wholly taken back (the
	 * rows of the screen); refused, the piece is not offered with the choice
	 * (decidable()): what holds it back (held), a site where it is deleted
	 * or in the trash (gone), else nothing; again, its pair, read fresh, is
	 * neither unclear nor active with STAGING_COUNTS (gone, residual, other
	 * bases since), for a conflict not active; form, the plan of the choice
	 * (AB_MCP_Sync_Push::plan_for_person() with choice staging) with the
	 * state of its form, its effect, when the object here last changed
	 * (live) and when on staging (staging, the plan's staging_at, 0 without
	 * a checked date; «Datum»), conflict, true only for a conflict of an
	 * active pair (the copy wins with «Take over all», «13b»; an unclear
	 * pair keeps its own button), and with, what the report names as going
	 * with it (single.with), only for the first CHOSEN such rows, whose contents fetching
	 * brings (later for the others); refused, the refusal of that plan, with
	 * image where an image did not come along, way where the contents
	 * are not here and why where a rule of the piece itself holds it
	 * (AB_MCP_Transfer_Held::why_refused()).
	 *
	 * @param array      $found  AB_MCP_Sync_Report::find(), done.
	 * @param array      $entry  The entry.
	 * @param array|null $taken  Its last closed takeover (taken()).
	 * @param array|null $run    The open run of a piece of the person.
	 * @param int        $chosen The rows with a plan so far (changed in place).
	 * @return array
	 */
	private static function decision_of( array $found, array $entry, $taken, $run, &$chosen ) {
		$n = (int) $entry['n'];
		if ( is_array( $run ) && (int) $run['entry'] === $n && (string) $run['report_id'] === (string) $found['gid'] ) {
			return array( 'way' => 'run' );
		}
		$result = is_array( $taken ) ? self::result( $taken ) : null;
		if ( is_array( $result ) && ( 'unread' === $result['state'] || array() !== $result['written'] || array() !== $result['part'] ) ) {
			return array(
				'way'    => 'result',
				'result' => $result,
			);
		}
		$locked = self::locked_row( $entry );
		if ( null !== $locked ) {
			// No choice lifts it.
			return array(
				'way'     => 'refused',
				'refused' => $locked,
			);
		}
		if ( ! AB_MCP_Sync_Push::decidable( $entry ) ) {
			$sides = (array) ( $entry['sides'] ?? array() );
			return array(
				'way'     => 'refused',
				'refused' => null,
				'held'    => self::marked( (array) ( $entry['single']['held'] ?? array() ) ),
				'gone'    => in_array( 'deleted', array( $sides['staging'] ?? null, $sides['live'] ?? null ), true ),
			);
		}
		// A conflict of an active pair (W2 of «Paaren 2») needs that pair
		// active; whether its conflict still holds, the plan says (N3).
		$pair     = AB_MCP_Sync_Pairs::get( (int) $entry['pair']['id'] );
		$conflict = 'conflict' === $entry['result'];
		if ( ! is_array( $pair ) || ! ( $conflict ? 'active' === $pair['state'] : ( 'unclear' === $pair['state'] || ( 'active' === $pair['state'] && hash_equals( AB_MCP_Sync_Push::STAGING_COUNTS, (string) $pair['base_staging'] ) ) ) ) ) {
			return array( 'way' => 'again' );
		}
		if ( ++$chosen > self::CHOSEN ) {
			return array(
				'way'     => 'refused',
				'refused' => array(
					'code' => 'ab_mcp_sync_push_packages',
					'text' => '',
					'way'  => true,
				),
				'later'   => true,
			);
		}
		$plan = AB_MCP_Sync_Push::plan_for_person(
			array(
				'report_id' => (string) $found['gid'],
				'entry'     => $n,
				'choice'    => 'staging',
			)
		);
		if ( is_wp_error( $plan ) ) {
			$code   = (string) $plan->get_error_code();
			$locked = (array) ( ( (array) $plan->get_error_data() )['locked'] ?? array() );
			return array(
				'way'     => 'refused',
				'refused' => self::said( $plan ) + array(
					'image' => 'ab_mcp_sync_push_piece' === $code && in_array( 'attachment', array_column( $locked, 'kind' ), true ),
					'way'   => in_array( $code, array_merge( AB_MCP_Sync_Pickup::NO_CONTENTS, array( 'ab_mcp_sync_objects_changed' ) ), true ) ? true : null,
					'why'   => AB_MCP_Transfer_Held::why_refused( $plan, $n ),
				),
				'gone'    => 'ab_mcp_sync_push_compared' === $code,
			);
		}
		$live = get_post( (int) $entry['live']['ref'] );
		return array(
			'way'      => 'form',
			'form'     => (string) $plan['form'],
			'effect'   => $plan['effect'],
			'forms'    => self::forms_of( $plan ),
			'live'     => $live instanceof WP_Post ? AB_MCP_Sync_Rows::modified_at( $live->post_modified_gmt ) : 0,
			'staging'  => (int) ( $plan['staging_at'] ?? 0 ),
			// A conflict of an active pair, checked above: the copy wins
			// with «Take over all» («13b»); an unclear pair keeps its button.
			'conflict' => $conflict,
			'with'     => array_values( (array) ( $entry['single']['with'] ?? array() ) ),
		);
	}

	/**
	 * The identity of an entry on the staging site (unpaired()): its own,
	 * else that of the first of its candidates there with one, else on the
	 * live site (an entry uncertain names them so; Behebung L8).
	 *
	 * @param array $entry The entry.
	 * @return array
	 */
	private static function identity_of( array $entry ) {
		if ( is_array( $entry['staging']['identity'] ?? null ) ) {
			return $entry['staging']['identity'];
		}
		foreach ( array( 'staging', 'live' ) as $side ) {
			foreach ( (array) ( $entry['candidates'][ $side ] ?? array() ) as $one ) {
				if ( is_array( $one['identity'] ?? null ) ) {
					return $one['identity'];
				}
			}
		}
		return array();
	}

	/**
	 * What the plan of a piece writes, as its row names it before the click
	 * (the plan the click checks, not the report): with, each other object
	 * it writes once (kind, subtype, op; an image whose file did not come
	 * along is not among them); out, the places of the piece it leaves out
	 * (an image without its file as case file, by name); replaces, whether
	 * the image file of an attachment of this site is written over, sizes,
	 * whether only other files of it are (its sizes; Behebung K4); retires,
	 * whether old sizes of an image go into the backup. Reads only.
	 *
	 * @param array $plan AB_MCP_Sync_Push::plan_for_person().
	 * @param int   $n    The entry of the piece.
	 * @return array{with:array[],out:array[],replaces:bool,sizes:bool,retires:bool}
	 */
	public static function plan_shown( array $plan, $n ) {
		$out = array(
			'with'     => array(),
			'out'      => array(),
			'replaces' => false,
			'sizes'    => false,
			'retires'  => false,
		);
		foreach ( (array) ( $plan['objects'] ?? array() ) as $object ) {
			if ( ! is_array( $object ) ) {
				continue;
			}
			$paths = array_map( 'strval', array_filter( (array) ( $object['replaces'] ?? array() ) ) );
			if ( array() !== $paths ) {
				// Its image file (as WordPress names it here), or only its
				// sizes; where its name does not read, the image file.
				$main            = (int) ( $object['live_ref'] ?? 0 ) > 0 ? (string) get_post_meta( (int) $object['live_ref'], '_wp_attached_file', true ) : '';
				$own             = '' === $main || in_array( AB_MCP_Sync_Media::fold( $main ), array_map( array( 'AB_MCP_Sync_Media', 'fold' ), $paths ), true );
				$out['replaces'] = $out['replaces'] || $own;
				$out['sizes']    = $out['sizes'] || ! $own;
			}
			$out['retires'] = $out['retires'] || array() !== array_filter( (array) ( $object['retires'] ?? array() ) );
			$m              = (int) ( $object['n'] ?? 0 );
			if ( (int) $n === $m ) {
				$out['out'] = array_values( (array) ( $object['single']['out'] ?? $out['out'] ) );
				continue;
			}
			$out['with'][ $m ] = $out['with'][ $m ] ?? array(
				'kind'    => (string) ( $object['kind'] ?? '' ),
				'subtype' => (string) ( $object['subtype'] ?? '' ),
				'op'      => (string) ( $object['op'] ?? '' ),
			);
		}
		$out['with']  = array_values( $out['with'] );
		$out['forms'] = self::forms_of( $plan );
		return $out;
	}

	/**
	 * Where the messages of each form a plan writes go
	 * (AB_MCP_Sync_Forms::mails()): that of the piece itself, or one that goes
	 * with it.
	 *
	 * @param array $plan AB_MCP_Sync_Push::plan_for_person().
	 * @return array[]
	 */
	private static function forms_of( array $plan ) {
		$forms = array_filter( (array) ( $plan['objects'] ?? array() ), static fn( $one ): bool => is_array( $one ) && isset( AB_MCP_Sync_Forms::TYPES[ $one['subtype'] ?? '' ], $one['staging_ref'] ) );
		return AB_MCP_Sync_Forms::mails( (string) ( $plan['report_hash'] ?? '' ), array_map( 'intval', array_column( $forms, 'live_ref', 'staging_ref' ) + array_fill_keys( array_column( $forms, 'staging_ref' ), 0 ) ) );
	}

	/**
	 * A refusal as the page names it: its code and its words.
	 *
	 * @param WP_Error $error The refusal.
	 * @return array{code:string,text:string}
	 */
	private static function said( WP_Error $error ) {
		return array(
			'code' => (string) $error->get_error_code(),
			'text' => $error->get_error_message(),
		);
	}

	/**
	 * Why the person has no packages for the report (AB_MCP_Sync_Import::
	 * own_unready()), with the refusal the plan of a piece gives for it, in
	 * its words: incomplete (AB_MCP_Sync_Import::taken() of that package),
	 * for another report (AB_MCP_Sync_Engine::lines() with that package),
	 * none (the packages of another account or connection the same as no
	 * package: AB_MCP_Sync_Push::packages_refusal()). Null where they are
	 * there.
	 *
	 * @param string $report_hash The report.
	 * @return array|null state, package_id, code, text.
	 */
	private static function packages_said( $report_hash ) {
		$unready = AB_MCP_Sync_Import::own_unready( $report_hash );
		if ( null === $unready ) {
			return null;
		}
		if ( is_wp_error( $unready ) ) {
			return array( 'state' => 'unread', 'package_id' => null ) + self::said( $unready );
		}
		if ( 'incomplete' === $unready['state'] ) {
			$said = AB_MCP_Sync_Import::taken( $unready['package_id'], $unready['purpose'] );
		} elseif ( 'other' === $unready['state'] ) {
			$said = AB_MCP_Sync_Engine::lines(
				array(
					'plan'        => array( 'packages' => array( $unready['package_id'] ) ),
					'report_hash' => $report_hash,
				)
			);
		} else {
			$said = AB_MCP_Sync_Push::packages_refusal();
		}
		$out = array(
			'state'      => $unready['state'],
			'package_id' => $unready['package_id'],
			'code'       => '',
			'text'       => '',
		);
		return is_wp_error( $said ) ? array_merge( $out, self::said( $said ) ) : $out;
	}

	/**
	 * A page of the entries of the report of the person a takeover writes
	 * as a piece (single.action take_over or create, TAKEABLE), after the
	 * entry $after, at most PIECES, each as piece_shown() gives it; next,
	 * the last entry of the page where more follow.
	 *
	 * @param array   $found AB_MCP_Sync_Report::find(), done.
	 * @param int     $after The last entry of the page before.
	 * @param array[] $taken The last closed takeover of each piece (taken()).
	 * @param array|null $leaves As placed(): a piece that takes no place is not listed.
	 * @return array{pieces:array[],next:int|null}|WP_Error
	 */
	private static function pieces( array $found, $after, array $taken = array(), $leaves = null ) {
		$out = array(
			'pieces' => array(),
			'next'   => null,
		);
		foreach ( $found['index']['parts'] as $part ) {
			if ( (int) $part['first'] + (int) $part['count'] - 1 <= $after ) {
				continue;
			}
			$list = AB_MCP_Sync_Proposal::read_part( $found['gid'], $part, AB_MCP_Sync_Report::concurrent() );
			if ( is_wp_error( $list ) ) {
				return $list;
			}
			foreach ( $list as $entry ) {
				if ( ! is_array( $entry ) || (int) ( $entry['n'] ?? 0 ) <= $after || ! in_array( $entry['single']['action'] ?? null, self::TAKEABLE, true ) || ! AB_MCP_Sync_Push::own_piece( $entry ) || ! self::placed( $entry, $leaves ) ) {
					continue;
				}
				if ( count( $out['pieces'] ) >= self::PIECES ) {
					$out['next'] = (int) end( $out['pieces'] )['n'];
					return $out;
				}
				$out['pieces'][] = self::piece_shown( $found, $entry, $taken[ (int) $entry['n'] ] ?? null );
			}
		}
		return $out;
	}

	/**
	 * The refs the contents of the first page of pieces need (T5, the
	 * pickup): kind and staging ref of each piece of that page (as pieces()
	 * lists them) that goes, and of everything that goes with it
	 * (single.with: images, terms, patterns); the attachments among them
	 * once more for the media; while a click of «Put this state live» goes
	 * on, those of the first page of what it can take as well
	 * (AB_MCP_Put_Live::leaves()). Reads only; with the switch of the person
	 * open, as the entrance.
	 *
	 * @param string $report_id The report of the person, done.
	 * @return array{objects:array[],media:array[]}|WP_Error
	 */
	public static function piece_refs( $report_id ) {
		self::load();
		$anchor = AB_MCP_Sync_Anchor::active();
		$found  = AB_MCP_Sync_Report::find( $report_id, null === $anchor ? '' : (string) $anchor['source_id'] );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		// What the page lists; while a click of the person goes on, what that
		// click takes as well (placed()), so that neither lacks its contents.
		$leaves = AB_MCP_Put_Live::leaves();
		$ways   = array( null );
		if ( null !== $leaves ) {
			$ways[] = $leaves + (array) ( self::images_of( $found, $leaves )['stays'] ?? array() );
		}
		$refs   = array();
		$listed = array( 0, 0 );
		$chosen = array( 0, 0 );
		foreach ( null === $found['index'] ? array() : $found['index']['parts'] as $part ) {
			$list = AB_MCP_Sync_Proposal::read_part( $found['gid'], $part, AB_MCP_Sync_Report::concurrent() );
			if ( is_wp_error( $list ) ) {
				return $list;
			}
			foreach ( $list as $entry ) {
				foreach ( is_array( $entry ) ? $ways : array() as $w => $way ) {
					if ( ! self::placed( $entry, $way ) ) {
						continue;
					}
					// The first rows with the choice of the staging version (P2a of
					// «Paaren», H5): their contents come with fetching as well.
					if ( $chosen[ $w ] < self::CHOSEN && AB_MCP_Sync_Push::decidable( $entry ) ) {
						++$chosen[ $w ];
						$refs = self::refs_with( $refs, $entry );
						continue;
					}
					if ( ! in_array( $entry['single']['action'] ?? null, self::TAKEABLE, true ) || ! AB_MCP_Sync_Push::own_piece( $entry ) ) {
						continue;
					}
					if ( ++$listed[ $w ] > self::PIECES || 'goes' !== ( $entry['single']['verdict'] ?? null ) || ! isset( $entry['staging']['ref'] ) ) {
						continue;
					}
					$refs = self::refs_with( $refs, $entry );
				}
			}
			$last = count( $ways ) - 1;
			if ( min( $listed[0], $listed[ $last ] ) > self::PIECES && min( $chosen[0], $chosen[ $last ] ) >= self::CHOSEN ) {
				break;
			}
		}
		$refs = array_values( $refs );
		return array(
			'objects' => $refs,
			'media'   => array_values( array_filter( $refs, static fn( array $one ): bool => 'attachment' === $one['kind'] ) ),
		);
	}

	/**
	 * The refs with those of one piece: its own and what goes with it
	 * (single.with), by kind and staging ref (piece_refs()).
	 *
	 * @param array $refs  kind NUL ref => kind, ref.
	 * @param array $entry The entry of the piece.
	 * @return array
	 */
	private static function refs_with( array $refs, array $entry ) {
		foreach ( array_merge( array( array( 'kind' => $entry['kind'], 'ref' => $entry['staging']['ref'] ) ), $entry['single']['with'] ?? array() ) as $one ) {
			$refs[ $one['kind'] . "\0" . $one['ref'] ] = array(
				'kind' => (string) $one['kind'],
				'ref'  => (string) $one['ref'],
			);
		}
		return $refs;
	}

	/**
	 * One piece as the page names it before the click: its entry, kind and
	 * identity on the staging site, its verdict as the report gives it
	 * (single: goes, locked, waits), what goes with it (with), what it
	 * leaves out (out), what holds it back with the way (held); for one
	 * that goes, the state of the form the click is compared with
	 * (AB_MCP_Sync_Push::plan_for_person(): what begin_for_person() checks),
	 * or, where that plan refuses it (an image of its contents without its
	 * file, a pair since the report), that refusal and no form. A piece
	 * held back in the report is held back in the plan as well, so no plan
	 * is made for it here; where the report alone refuses it now (an object
	 * it keeps apart is written by this site since the report,
	 * AB_MCP_Sync_Push::since_report()), that refusal. A place left out or
	 * holding it back for want of a writer (case 11) whose object would go
	 * with the piece where written is marked goes_with_writer. A piece with
	 * a closed takeover for this report has its result (result()) and no
	 * plan: the result goes before a new plan (3 (c) of the order of the
	 * screen).
	 *
	 * @param array      $found AB_MCP_Sync_Report::find(), done.
	 * @param array      $entry Its entry.
	 * @param array|null $taken Its last closed takeover (taken()), or null.
	 * @return array
	 */
	private static function piece_shown( array $found, array $entry, $taken = null ) {
		$report_id = (string) $found['gid'];
		$single    = $entry['single'];
		$row    = array(
			'n'        => (int) $entry['n'],
			'kind'     => (string) $entry['kind'],
			'subtype'  => (string) ( $entry['subtype'] ?? '' ),
			'ref'      => (string) ( $entry['staging']['ref'] ?? '' ),
			'live'     => (int) ( $entry['live']['ref'] ?? 0 ),
			'identity' => $entry['staging']['identity'] ?? array(),
			'action'   => (string) $single['action'],
			'verdict'  => (string) $single['verdict'],
			'with'     => $single['with'] ?? array(),
			'out'      => self::marked( $single['out'] ?? array() ),
			'held'     => self::marked( $single['held'] ?? array() ),
			'form'     => null,
			'refused'  => null,
			'plan'     => null,
			'result'   => is_array( $taken ) ? self::result( $taken ) : null,
		) + ( empty( $entry['back'] ) ? array() : array( 'back' => self::named_by( $entry ) ) );
		if ( null !== $row['result'] ) {
			return $row;
		}
		if ( 'goes' !== $row['verdict'] ) {
			$refused = AB_MCP_Sync_Push::since_report( $found, $row['n'] );
			$row['refused'] = is_wp_error( $refused ) ? self::said( $refused ) : self::locked_row( $entry );
			return $row;
		}
		$plan = AB_MCP_Sync_Push::plan_for_person(
			array(
				'report_id' => $report_id,
				'entry'     => $row['n'],
			)
		);
		if ( is_wp_error( $plan ) ) {
			// An image of its contents without its file locks the piece whole
			// (AB_MCP_Sync_Single::whole()): image says so, for its row.
			$locked         = (array) ( ( (array) $plan->get_error_data() )['locked'] ?? array() );
			$row['refused'] = self::said( $plan ) + array( 'image' => 'ab_mcp_sync_push_piece' === $plan->get_error_code() && in_array( 'attachment', array_column( $locked, 'kind' ), true ) );
		} else {
			$row['form'] = (string) $plan['form'];
			$row['plan'] = self::plan_shown( $plan, $row['n'] );
		}
		return $row;
	}

	/**
	 * The refusal of a piece the report locks for its page builder, with its
	 * reason (AB_MCP_Transfer_Held::of_entry()); null for any other.
	 *
	 * @param array $entry The entry.
	 * @return array|null
	 */
	private static function locked_row( array $entry ) {
		$why = AB_MCP_Transfer_Held::of_entry( $entry );
		return null === $why ? null : array(
			'code' => 'ab_mcp_sync_locked',
			'text' => '',
			'why'  => $why,
			'live' => (int) ( $entry['live']['ref'] ?? 0 ),
		);
	}

	/**
	 * The places of a piece as the report lists them (out, held), each that
	 * waits for a writer (case 11) and would go with the piece where written
	 * (AB_MCP_Sync_Single::goes_once_written(); a weak parent does not)
	 * marked goes_with_writer.
	 *
	 * @param array[] $sites The places.
	 * @return array[]
	 */
	private static function marked( array $sites ) {
		foreach ( $sites as $i => $site ) {
			if ( is_array( $site ) && AB_MCP_Sync_Single::goes_once_written( $site ) ) {
				$sites[ $i ] += array( 'goes_with_writer' => true );
			}
		}
		return $sites;
	}

	/**
	 * The progress of the open run of one piece of the person (its owner
	 * checked with the switch open): run, entry, report, steps done and all
	 * of them; halt where a step failed, is unclear or is begun (settle()
	 * says running only for a begun step), with the finding of the step that
	 * failed where its journal holds one; moved, its last sign of life (the
	 * heartbeat each step writes); unknown (with halt) where the journal
	 * could not be read, so where it stands is not known (Behebung S3).
	 * Null where none is open. Reads only.
	 *
	 * @return array|null
	 */
	private static function progress() {
		$open = AB_MCP_Sync_Run::open_run();
		if ( ! is_array( $open ) || ! self::piece( $open ) || null !== AB_MCP_Sync_Run::owner_refusal( $open ) ) {
			return null;
		}
		return self::progress_of( $open, AB_MCP_Sync_Run::steps( (int) $open['run_id'] ) );
	}

	/**
	 * The progress of the open run $open from its steps as the journal gave
	 * them (progress()).
	 *
	 * @param array          $open  The open run.
	 * @param array|WP_Error $steps AB_MCP_Sync_Run::steps().
	 * @return array
	 */
	private static function progress_of( array $open, $steps ) {
		$unknown = is_wp_error( $steps );
		$steps   = $unknown ? array() : $steps;
		$counts  = self::counts( $steps );
		$error   = null;
		foreach ( $steps as $step ) {
			$found = 'failed' === $step['state'] && is_array( $step['result'] ?? null ) && is_string( $step['result']['message'] ?? null ) ? $step['result']['message'] : '';
			$error = null === $error && '' !== $found ? $found : $error;
		}
		return array(
			'run_id'    => (int) $open['run_id'],
			'state'     => (string) $open['state'],
			'entry'     => (int) $open['plan']['selection']['single_item'],
			'report_id' => (string) ( $open['plan']['report_id'] ?? '' ),
			'done'      => $counts['done'] ?? 0,
			'steps'     => count( $steps ),
			'halt'      => $unknown || ( $counts['failed'] ?? 0 ) + ( $counts['unclear'] ?? 0 ) + ( $counts['begun'] ?? 0 ) > 0,
			'unknown'   => $unknown,
			'error'     => $error,
			'moved'     => (int) ( $open['heartbeat'] ?? 0 ),
		);
	}

	/**
	 * The last closed takeover of each piece of the person for a report (3
	 * (b) to (d) of the order of the screen): the runs of this site, newest
	 * first, a page at a time (AB_MCP_Sync_Run::page()), at most
	 * RESULT_RUNS; of them each takeover of one piece (piece()) of this
	 * report that is closed and of this person (its owner checked with the
	 * switch of the person open, as progress()), the newest for its piece
	 * and for each entry its plan wrote with it (entry), with kept, whether
	 * its backups are there (backups()). Reads only.
	 *
	 * @param string $report_id The report of the person.
	 * @return array<int,array> The run by entry.
	 */
	private static function taken( $report_id ) {
		$out   = array();
		$after = 0;
		$keep  = false;
		for ( $read = 0; $read < self::RESULT_RUNS; $read += 200 ) {
			$page = AB_MCP_Sync_Run::page( $after, 200 );
			foreach ( is_array( $page ) ? $page['runs'] : array() as $run ) {
				if ( ! self::piece( $run ) || (string) $report_id !== (string) ( $run['plan']['report_id'] ?? '' ) || ! in_array( (string) $run['state'], AB_MCP_Sync_Schema::CLOSED, true ) || null !== AB_MCP_Sync_Run::owner_refusal( $run ) ) {
					continue;
				}
				$keep = false === $keep ? AB_MCP_Sync_Schema::backup_rows() : $keep;
				$run += array( 'kept' => 'gone' !== self::backups( $run, $keep )['state'] );
				foreach ( array_merge( array( $run['plan']['selection']['single_item'] ), array_column( array_filter( (array) ( $run['plan']['objects'] ?? array() ), 'is_array' ), 'n' ) ) as $n ) {
					$out[ (int) $n ] = $out[ (int) $n ] ?? $run + array( 'entry' => (int) $n );
				}
			}
			if ( ! is_array( $page ) || null === $page['next'] ) {
				break;
			}
			$after = (int) $page['next'];
		}
		return $out;
	}

	/**
	 * The result of a closed takeover of one piece as its row says it
	 * (result_of()), read from its steps and the steps of its ways back
	 * (AB_MCP_Sync_Run::reverts_of()); state unread where they do not read.
	 *
	 * @param array $run The run (taken()), with kept.
	 * @return array
	 */
	public static function result( array $run ) {
		$steps  = AB_MCP_Sync_Run::steps( (int) $run['run_id'] );
		$others = AB_MCP_Sync_Run::reverts_of( (int) $run['run_id'] );
		$back   = array();
		foreach ( is_array( $others ) ? $others : array() as $other ) {
			$more = AB_MCP_Sync_Run::steps( (int) $other['run_id'] );
			$back = is_array( $more ) ? array_merge( $back, $more ) : null;
			if ( null === $back ) {
				break;
			}
		}
		if ( ! is_array( $steps ) || ! is_array( $others ) || null === $back ) {
			return array(
				'state'  => 'unread',
				'run_id' => (int) $run['run_id'],
			);
		}
		return self::result_of( $run, $steps, $back, ! empty( $run['kept'] ), (int) ( $run['entry'] ?? 0 ) );
	}

	/**
	 * What a closed takeover of one piece left on this site, in the words of
	 * its row: state done (closed done), closed (closed otherwise), back
	 * (each object it wrote is taken back) or partly (some); link, the piece
	 * on this site where it was written and is there; with, what it made new
	 * besides the piece, by name; written, each object written and not taken
	 * back, by name, also one whose step is unclear after it was written,
	 * and unclear those (their pair not noted; Behebung L3), differs those
	 * that deviated from their target over their pair (K4), or a rest where
	 * that step names one; stays, the places the steps of the object of the
	 * row left out (result left_out); back, the objects taken back, part,
	 * those that went back only in part (the step of their way back
	 * unclear, L4), and rest, those its way back left as a rest (its result
	 * names one), by name; way_back, whether the way back of its run goes
	 * (its backups kept, an object not taken back that is more than a new
	 * one that stays, AB_MCP_Sync_Revert::only_rest()); unsure, whether a
	 * step began to write and nobody knows whether it did (closed as
	 * checked); along, for the row of
	 * an entry that went with the piece ($n), the piece by name, else null;
	 * own_rest, the kind of the object of the row where it itself stays as
	 * a rest of its way back (N5), else ''; images, the rests that are
	 * images, so that a page or post that stays is never said as a new
	 * image (Beh-A A3); files, those of them that are no image (a PDF); used,
	 * those of them a draft the run left needs, so that the Undo never says
	 * that nothing uses them; left, what of written and part is still there, each
	 * by its one key over every run (one_key()), its name in this run where
	 * it has none, and why: changed only where every step of it that stays
	 * says so, its way back that a person changed it (stays()) or, where that
	 * had no step for it, later of $run (the keys the way back was planned
	 * without: AB_MCP_Transfer_All::undo_plan()); one of WAITS where its way
	 * back is still open for that alone; failed for anything else; alone, the
	 * new images left whose staging copy did not say it has them, by their
	 * number here, and beside, whether another new image stays for another
	 * reason, so that what is said of the one is never said of both.
	 * A step of the way back counts once it is done or unclear.
	 * A run of the code (objects empty, its units under plan.code) reads
	 * each unit as an object, by its steps that write on this site
	 * (units()), every step by the name of its unit (plugin hello-dolly):
	 * in written, back, part, rest, unclear and differs, so in state and
	 * way_back; never a link, with, along, own_rest, stays or image. A run
	 * without plan.code has no unit.
	 *
	 * @param array   $run     The run as closed.
	 * @param array[] $steps   Its steps.
	 * @param array[] $reverts The steps of its ways back.
	 * @param bool    $kept    Whether its backups are there.
	 * @param int     $n       The entry of the row; 0 for the piece.
	 * @return array
	 */
	public static function result_of( array $run, array $steps, array $reverts, $kept, $n = 0 ) {
		$objects = array();
		foreach ( (array) ( $run['plan']['objects'] ?? array() ) as $object ) {
			if ( is_array( $object ) && isset( $object['seq'] ) ) {
				$objects[ (int) $object['seq'] ] = $object;
			}
		}
		$units = self::units( $run );
		$back  = self::backs( $run, $reverts );
		$stays = self::stays( $run, $reverts );
		$later = array_fill_keys( (array) ( $run['later'] ?? array() ), true );
		$piece = (int) ( $run['plan']['selection']['single_item'] ?? 0 );
		$out   = array(
			'state'    => AB_MCP_Transfer_Held::done( $run, $steps ) ? 'done' : 'closed',
			'run_id'   => (int) $run['run_id'],
			'link'     => null,
			'with'     => array(),
			'written'  => array(),
			'stays'    => array(),
			'back'     => array(),
			'part'     => array(),
			'rest'     => array(),
			'unclear'  => array(),
			'differs'  => array(),
			'way_back' => false,
			'unsure'   => false,
			'along'    => null,
			'own_rest' => '',
			'images'   => 0,
			'files'    => 0,
			'left'     => array(),
			'uses'     => array(),
			'alone'    => array(),
			'beside'   => false,
		);
		$new  = array();
		$used = self::uses( $run, $reverts );
		$mine = $n > 0 ? (int) $n : $piece;
		$went = false;
		$undo = false;
		$keep = static function ( $key, $seq ) use ( &$out, $stays, $later ): void {
			$why                 = isset( $later[ $key ] ) && in_array( $stays[ $seq ] ?? '', self::WAITS, true ) ? 'changed' : ( $stays[ $seq ] ?? ( isset( $later[ $key ] ) ? 'changed' : 'failed' ) );
			$out['left'][ $key ] = self::weightier( $out['left'][ $key ] ?? 'changed', $why );
		};
		foreach ( $steps as $step ) {
			$object = $objects[ (int) ( $step['seq'] ?? 0 ) ] ?? null;
			$unit   = null === $object ? ( $units[ (int) ( $step['seq'] ?? 0 ) ] ?? null ) : null;
			$as     = null === $object && null === $unit ? null : self::written_as( $step, $back );
			if ( null === $as ) {
				$half          = 'write' === ( $step['op'] ?? null ) && in_array( $step['state'] ?? null, array( 'begun', 'unclear' ), true );
				$out['unsure'] = $out['unsure'] || $half;
				// What it wrote before it ended goes back from its backup, as way_back_open() counts it.
				$undo = $undo || ( $half && is_array( $step['parts']['backup'] ?? null ) && ! isset( $back[ (int) $step['seq'] ] ) && ! AB_MCP_Sync_Revert::only_rest( $step ) );
				continue;
			}
			$undo = $undo || ( in_array( $as, array( 'written', 'unclear', 'differs' ), true ) && ! AB_MCP_Sync_Revert::only_rest( $step ) );
			if ( null !== $unit ) {
				// A unit of the code counts by its name alone: no live link, nothing made with it, no place left out, no image.
				$went           = $went || isset( $back[ (int) $step['seq'] ] );
				$out[ $as ][]   = $unit;
				$out['written'] = in_array( $as, array( 'unclear', 'differs' ), true ) ? array_merge( $out['written'], array( $unit ) ) : $out['written'];
				if ( ! in_array( $as, array( 'back', 'rest' ), true ) ) {
					$keep( self::one_key( $unit, 0, '' ), (int) $step['seq'] );
				}
				continue;
			}
			$live = (int) ( $step['result']['live_ref'] ?? AB_MCP_Transfer_Held::draft( $step ) );
			$name = self::named( $object, $step, $live );
			if ( isset( $used[ (int) $step['seq'] ] ) ) {
				$out['uses'][ $object['kind'] . ':' . $live ] = $used[ (int) $step['seq'] ] + array(
					'kind' => (string) $object['kind'],
					'live' => $live,
				);
			}
			if ( ! in_array( $as, array( 'back', 'rest' ), true ) ) {
				$key = self::one_key( null, (int) ( $step['pair_id'] ?? 0 ), 'run:' . (int) $run['run_id'] . ':' . $name );
				$keep( $key, (int) $step['seq'] );
				$new += 'attachment' === (string) $object['kind'] && true === ( $step['result']['created'] ?? null ) ? array( $key => $live ) : array();
			}
			foreach ( $mine === (int) ( $object['n'] ?? 0 ) ? (array) ( $step['result']['left_out'] ?? array() ) : array() as $site ) {
				$out['stays'][] = (array) $site;
			}
			$went            = $went || isset( $back[ (int) $step['seq'] ] );
			$out[ $as ][]    = $name;
			$out['own_rest'] = '' === $out['own_rest'] && 'rest' === $as && isset( $back[ (int) $step['seq'] ] ) && $mine === (int) ( $object['n'] ?? 0 ) ? (string) $object['kind'] : $out['own_rest'];
			$file            = 'rest' === $as && 'attachment' === (string) $object['kind'];
			$out['images']  += $file ? 1 : 0;
			$out['files']   += $file && 0 !== strpos( (string) get_post_mime_type( $live ), 'image/' ) ? 1 : 0;
			$out['written'] = in_array( $as, array( 'unclear', 'differs' ), true ) ? array_merge( $out['written'], array( $name ) ) : $out['written'];
			if ( ! in_array( $as, array( 'written', 'unclear', 'differs' ), true ) ) {
				continue;
			}
			$out['along']     = $piece === (int) ( $object['n'] ?? 0 ) && $mine !== $piece ? $name : $out['along'];
			if ( $mine === (int) ( $object['n'] ?? 0 ) ) {
				$out['link'] = $out['link'] ?? self::live_link( (string) $object['kind'], $live );
			} elseif ( $mine === $piece && true === ( $step['result']['created'] ?? null ) ) {
				$out['with'][] = $name;
			}
		}
		if ( $went ) {
			$out['state'] = array() === $out['written'] && array() === $out['part'] ? 'back' : 'partly';
		}
		$out['way_back'] = $kept && $undo;
		$out['alone']    = array_values( array_intersect_key( $new, array_filter( $out['left'], static fn( $why ): bool => 'copy' === $why ) ) );
		$out['beside']   = count( $new ) > count( $out['alone'] ) || $out['images'] > 0;
		return $out;
	}

	/**
	 * The one key of what a step wrote, the same in every run that wrote it,
	 * so that the Undo of a click counts it once over its runs
	 * (AB_MCP_Transfer_All::undo_said()): a unit of the code by its name
	 * (units()), an object by its pair, else $else.
	 *
	 * @param string|null $unit The name of the unit, null for an object.
	 * @param int         $pair The pair of the object, 0 for none.
	 * @param string      $else The key of an object without a pair.
	 * @return string|int
	 */
	public static function one_key( $unit, $pair, $else ) {
		return null !== $unit ? 'unit:' . $unit : ( $pair > 0 ? (int) $pair : (string) $else );
	}

	/**
	 * Of two reasons why one thing stays, over its steps and runs, the one that
	 * counts: changed only where every one says so, and one of WAITS only where
	 * none is of another kind.
	 *
	 * @param string $was A reason (left of result_of()).
	 * @param string $why Another.
	 * @return string
	 */
	public static function weightier( $was, $why ) {
		$rank = array_flip( array_merge( array( 'changed' ), self::WAITS, array( 'failed' ) ) );
		return ( $rank[ $why ] ?? count( $rank ) ) > ( $rank[ $was ] ?? count( $rank ) ) ? $why : $was;
	}

	/**
	 * The units of a run of the code by the seq of their steps that write
	 * on this site (plan.code units, LIVE_STEPS; result_of()): each by its
	 * kind and ref (plugin hello-dolly), the same name for every step of
	 * one unit, so that it counts once (undo_said()). None for a run
	 * without plan.code.
	 *
	 * @param array $run The run.
	 * @return array<int,string>
	 */
	private static function units( array $run ) {
		$out = array();
		foreach ( (array) ( $run['plan']['code']['units'] ?? array() ) as $unit ) {
			if ( is_array( $unit ) && isset( $unit['seq'] ) && in_array( $unit['op'] ?? null, self::LIVE_STEPS, true ) && is_string( $unit['kind'] ?? null ) && is_string( $unit['ref'] ?? null ) ) {
				$out[ (int) $unit['seq'] ] = $unit['kind'] . ' ' . $unit['ref'];
			}
		}
		return $out;
	}

	/**
	 * The steps of the ways back of a run (result_of()), each done or
	 * unclear: by the step it took back, back, rest where its result names
	 * one, part where it is unclear (it went back only in part; Behebung L4).
	 *
	 * @param array   $run     The run.
	 * @param array[] $reverts The steps of its ways back.
	 * @return array<int,string>
	 */
	private static function backs( array $run, array $reverts ) {
		$back = array();
		foreach ( $reverts as $step ) {
			if ( 'revert' === ( $step['op'] ?? null ) && in_array( $step['state'] ?? null, array( 'done', 'unclear' ), true ) && isset( $step['parts']['forward_seq'] ) && (int) ( $step['parts']['forward_run'] ?? $run['run_id'] ) === (int) $run['run_id'] ) {
				$back[ (int) $step['parts']['forward_seq'] ] = 'unclear' === $step['state'] ? 'part' : ( isset( $step['result']['rest'] ) ? 'rest' : 'back' );
			}
		}
		return $back;
	}

	/**
	 * Why a step of a run was not taken back (result_of()), by its seq, as
	 * the last step of its ways back for it says: changed, a person changed
	 * it since (stays of its result: AB_MCP_Sync_Revert::admit()); failed for
	 * anything else. Nothing for a step no way back had one for, nor for one
	 * a later way back may still take back (planned in one closed as checked,
	 * or marked again): what the next plan says of it counts (later); but
	 * where such a step names what it waits for (WAITS), that, for as long as
	 * no plan says otherwise.
	 *
	 * @param array   $run     The run.
	 * @param array[] $reverts The steps of its ways back, the oldest first.
	 * @return array<int,string>
	 */
	private static function stays( array $run, array $reverts ) {
		$why = array();
		foreach ( $reverts as $step ) {
			if ( 'revert' !== ( $step['op'] ?? null ) || ! isset( $step['parts']['forward_seq'] ) || (int) ( $step['parts']['forward_run'] ?? $run['run_id'] ) !== (int) $run['run_id'] ) {
				continue;
			}
			$seq = (int) $step['parts']['forward_seq'];
			if ( 'changed' === ( $step['result']['stays'] ?? null ) ) {
				$why[ $seq ] = 'changed';
			} elseif ( 'planned' === ( $step['state'] ?? null ) || true === ( $step['result']['again'] ?? null ) ) {
				unset( $why[ $seq ] );
				if ( in_array( $step['result']['for'] ?? null, self::WAITS, true ) ) {
					$why[ $seq ] = $step['result']['for'];
				}
			} else {
				$why[ $seq ] = 'failed';
			}
		}
		return $why;
	}

	/**
	 * What uses the new objects of a run its way back left for that, by the
	 * seq of their steps (result_of()), as the last way back that met each
	 * noted it (AB_MCP_Sync_Engine::stays_at()).
	 *
	 * @param array   $run     The run.
	 * @param array[] $reverts The steps of its ways back, the oldest first.
	 * @return array<int,array{state:string,places:array[]}>
	 */
	private static function uses( array $run, array $reverts ) {
		$out = array();
		foreach ( $reverts as $step ) {
			if ( 'revert' === ( $step['op'] ?? null ) && isset( $step['parts']['forward_seq'] ) && 'planned' !== ( $step['state'] ?? null ) && (int) ( $step['parts']['forward_run'] ?? $run['run_id'] ) === (int) $run['run_id'] ) {
				$out[ (int) $step['parts']['forward_seq'] ] = is_array( $step['result']['uses'] ?? null ) ? $step['result']['uses'] : null;
			}
		}
		return array_filter( $out );
	}

	/**
	 * Where a step of a run counts in its result (result_of()): null for
	 * none (no write, or not written); as its way back took it (backs());
	 * written once done; unclear after it was written (its pair not made,
	 * it is on this site; Behebung L3), as a rest where its result names
	 * one (also a draft it left, AB_MCP_Transfer_Held::draft()), differs
	 * where it deviated from its target over its pair (a
	 * filter; its journal marks it deviated; Behebung K4).
	 *
	 * @param array             $step The step.
	 * @param array<int,string> $back backs().
	 * @return string|null back, part, rest, written, unclear, differs.
	 */
	private static function written_as( array $step, array $back ) {
		$state = $step['state'] ?? null;
		if ( 'write' !== ( $step['op'] ?? null ) || ! ( 'done' === $state || ( 'unclear' === $state && (int) ( $step['result']['live_ref'] ?? AB_MCP_Transfer_Held::draft( $step ) ) > 0 ) ) ) {
			return null;
		}
		if ( isset( $back[ (int) ( $step['seq'] ?? 0 ) ] ) ) {
			return $back[ (int) $step['seq'] ];
		}
		if ( 'done' === $state ) {
			return 'written';
		}
		return isset( $step['result']['rest'] ) ? 'rest' : ( isset( $step['parts']['object']['deviated'] ) ? 'differs' : 'unclear' );
	}

	/**
	 * An object a step wrote by the name a person knows: the title of a
	 * post here, the file of an image, else the name the report gives it
	 * (slug, post name), as its journal keeps it or as it is here.
	 *
	 * @param array $object Its object in the plan.
	 * @param array $step   The step.
	 * @param int   $live   Its number here.
	 * @return string
	 */
	private static function named( array $object, array $step, $live ) {
		$kind     = (string) ( $object['kind'] ?? '' );
		$post     = 'post' === $kind && $live > 0 ? get_post( $live ) : null;
		$identity = is_array( $step['parts']['object']['identity'] ?? null ) ? $step['parts']['object']['identity'] : self::identity_here( $kind, $live );
		if ( is_object( $post ) && '' !== (string) $post->post_title ) {
			return (string) $post->post_title;
		}
		foreach ( array( 'file', 'post_name', 'slug' ) as $key ) {
			if ( isset( $identity[ $key ] ) && is_string( $identity[ $key ] ) && '' !== $identity[ $key ] ) {
				return 'file' === $key ? substr( (string) strrchr( '/' . $identity[ $key ], '/' ), 1 ) : $identity[ $key ];
			}
		}
		return (string) ( $object['staging_ref'] ?? '' );
	}

	/**
	 * The address of a piece on this site where it is there and not in the
	 * trash: the file of an image, the permalink of a post; null otherwise.
	 *
	 * @param string $kind Its kind.
	 * @param int    $id   Its number here.
	 * @return string|null
	 */
	private static function live_link( $kind, $id ) {
		$post = $id > 0 ? get_post( $id ) : null;
		if ( ! is_object( $post ) || 'trash' === (string) $post->post_status ) {
			return null;
		}
		return 'attachment' === $kind ? (string) wp_get_attachment_url( $id ) : (string) get_permalink( $post );
	}

	/**
	 * The runs the page shows whatever page of the list it is on (Codex
	 * round 1 of branch 12, B: ten newer runs of the way back pushed the run
	 * that wrote off the list): every run that is not closed (open,
	 * interrupted, going back), and every closed run of the type push whose
	 * backups the retention contract keeps and which still has a write step
	 * no way back named, other than a new object that stays (way_back_open()).
	 * Not the ones on the page already ($on). The newest
	 * first; at most PINNED of them, and how many runs whose backups are
	 * kept were not read beyond (more), each once.
	 *
	 * @param array|null      $keep AB_MCP_Sync_Schema::backup_rows().
	 * @param array<int,true> $on   The runs on the page.
	 * @return array{runs:array[],more:int} runs as run_row() each.
	 */
	public static function pinned( $keep, array $on ) {
		$out = array(
			'runs' => array(),
			'more' => 0,
		);
		$ids = is_array( $keep ) ? array_keys( array_filter( $keep ) ) : array();
		rsort( $ids );
		$ids = array_values( array_filter( $ids, static fn( $id ) => ! isset( $on[ (int) $id ] ) ) );
		foreach ( $ids as $i => $id ) {
			if ( count( $out['runs'] ) >= self::PINNED ) {
				// Not read: kept runs not on the page that may need acting on.
				$out['more'] = count( $ids ) - $i;
				break;
			}
			$run = AB_MCP_Sync_Run::get( (int) $id );
			if ( ! is_array( $run ) ) {
				continue;
			}
			$closed = in_array( (string) $run['state'], AB_MCP_Sync_Schema::CLOSED, true );
			if ( ! $closed || ( 'push' === $run['type'] && self::way_back_open( $run ) ) ) {
				$out['runs'][] = self::run_row( $run, $keep );
			}
		}
		return $out;
	}

	/**
	 * Whether a run that wrote has a write step no way back named yet: one
	 * with a journal and a backup (it wrote), whose seq no step of the way
	 * back takes back, in the run itself or in a run of the type revert made
	 * for it, where it counts as taken back (a step goes back once; the rule
	 * of AB_MCP_Sync_Revert::takes_back()). Not a step whose way back would
	 * leave its new object as it is (only_rest() there): nothing to do for
	 * the person, the details have no button for it either.
	 *
	 * @param array $run The run.
	 * @return bool
	 */
	public static function way_back_open( array $run ) {
		$steps = AB_MCP_Sync_Run::steps( (int) $run['run_id'] );
		if ( is_wp_error( $steps ) ) {
			return false;
		}
		$ways   = array( array_filter( $steps, static fn( array $s ): bool => AB_MCP_Sync_Revert::takes_back( $run, $s ) ) );
		$others = AB_MCP_Sync_Run::reverts_of( (int) $run['run_id'] );
		foreach ( is_wp_error( $others ) ? array() : $others as $other ) {
			$other_steps = AB_MCP_Sync_Run::steps( (int) $other['run_id'] );
			$ways[]      = is_wp_error( $other_steps ) ? array() : array_filter( $other_steps, static fn( array $s ): bool => AB_MCP_Sync_Revert::takes_back( $other, $s ) );
		}
		$named = array();
		foreach ( $ways as $way ) {
			foreach ( $way as $step ) {
				if ( is_array( $step['parts'] ) && isset( $step['parts']['forward_seq'] ) && ( ! isset( $step['parts']['forward_run'] ) || (int) $step['parts']['forward_run'] === (int) $run['run_id'] ) ) {
					$named[ (int) $step['parts']['forward_seq'] ] = true;
				}
			}
		}
		foreach ( $steps as $step ) {
			$journal = is_array( $step['parts'] ) && isset( $step['parts']['object'] ) ? $step['parts'] : null;
			if ( 'write' === $step['op'] && null !== $journal && ! in_array( $step['state'], array( 'planned', 'skipped' ), true ) && is_array( $journal['backup'] ?? null ) && ! isset( $named[ (int) $step['seq'] ] ) && ! AB_MCP_Sync_Revert::only_rest( $step ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The last report as the page shows it: when, until when, its counts,
	 * how many object pairs a run can take over, and M1.
	 *
	 * @param array $report AB_MCP_Sync_Report::latest().
	 * @return array
	 */
	public static function report_view( array $report ) {
		$index   = is_array( $report['index'] ) ? $report['index'] : null;
		$actions = null !== $index && isset( $index['counts']['actions'] ) && is_array( $index['counts']['actions'] ) ? $index['counts']['actions'] : array();
		// Only what a step here writes can be taken over (takes of the index; a report made before it has none).
		$actions = array_merge( $actions, null !== $index && is_array( $index['takes'] ?? null ) ? $index['takes'] : array() );
		$take    = 0;
		foreach ( self::TAKEABLE as $action ) {
			$take += (int) ( $actions[ $action ] ?? 0 );
		}
		return array(
			'report_id' => (string) $report['report_id'],
			'created'   => (int) $report['created'],
			'expires'   => (int) $report['expires'],
			'done'      => null !== $index,
			'total'     => null !== $index ? (int) ( $index['total'] ?? 0 ) : 0,
			'actions'   => array_map( 'intval', $actions ),
			'takeable'  => $take,
			'blocked'   => null !== $index && isset( $index['blocked'] ) && is_array( $index['blocked'] ) ? count( $index['blocked'] ) : 0,
			'm1'        => null !== $index ? AB_MCP_Transfer_Moments::m1( $take ) : null,
		);
	}

	/**
	 * A run in the list: its state, its steps by state, how long its backups
	 * are kept, whether a person may abort it here or go on with it, and
	 * the print of «Close as checked» for a way back of the code that stands
	 * still (checked, else null; such a way back is not gone on with here,
	 * it has no entrance to go on with, Codex on 5.2); went, what went live
	 * in it, by step (went()), and took, the steps a way back took back
	 * (took()), whose objects rows_named() puts in its went.
	 *
	 * @param array           $run  The run.
	 * @param array|null      $keep AB_MCP_Sync_Schema::backup_rows().
	 * @param int|null        $now  Time; now when null.
	 * @return array
	 */
	public static function run_row( array $run, $keep, $now = null ) {
		$steps = AB_MCP_Sync_Run::steps( (int) $run['run_id'] );
		$steps = is_wp_error( $steps ) ? array() : $steps;
		// «Close as checked» for a way back of the code that stands still
		// without the entrance (z2 of AB_MCP_Sync_Run::admin_close(), for
		// whoever began it): the print of the form, from the same reading;
		// an interrupted run has its form above the list.
		// Also a way back nobody here goes on with (z3, M4: its connection is
		// gone after the licence ended), closed the same way.
		$admin   = AB_MCP_Sync_Run::admin_close( $run, $steps );
		$checked = 'z2' === $admin || ( null === $admin && AB_MCP_Sync_Run::stands_still( $run, $steps ) ) ? AB_MCP_Sync_Run::interruption_print( $run, $steps ) : null;
		return array(
			'run_id'  => (int) $run['run_id'],
			'type'    => (string) $run['type'],
			'state'   => (string) $run['state'],
			'created' => (int) $run['created'],
			'closed'  => (int) $run['closed'],
			'counts'  => self::counts( $steps ),
			'steps'   => count( $steps ),
			'backups' => self::backups( $run, $keep, $now ),
			'abort'   => 'push' === $run['type'] && 'open' === $run['state'],
			// A way back of this person, or the takeover of one piece of this
			// person (goes_on()).
			'go_on'   => self::goes_on( $run, $checked ),
			'checked' => $checked,
			// Before «Abort» or «Close as checked»: the period that close
			// stores (plan ohne-lizenz-wege, part 8.1b).
			'period'  => ( 'push' === $run['type'] && 'open' === $run['state'] ) || null !== $checked ? self::ahead( $run ) : null,
			'went'    => self::went( $run, $steps ),
			'took'    => self::took( $run, $steps ),
		);
	}

	/**
	 * What a run wrote on this site, for its row in the list, by the seq of
	 * its step (written_as()): the object as its journal has it, of a run of
	 * the code its unit (units()). Also what was taken back since: its row
	 * says so in its state. Nothing for a way back (took()).
	 *
	 * @param array   $run   The run.
	 * @param array[] $steps Its steps.
	 * @return array<int,array{kind:string,live_ref:string,staging_ref:string,identity:array|null}>
	 */
	private static function went( array $run, array $steps ) {
		$units = self::units( $run );
		$out   = array();
		foreach ( 'push' === $run['type'] ? $steps : array() as $step ) {
			$one = null === self::written_as( $step, array() ) ? null : self::went_as( $step, $units );
			if ( null !== $one ) {
				$out[ (int) $step['seq'] ] = $one;
			}
		}
		return $out;
	}

	/**
	 * What a step wrote, by kind and refs and its name in the journal
	 * (AB_MCP_Transfer_View::object_word() says it); null where neither the
	 * journal nor $units has it.
	 *
	 * @param array             $step  The step.
	 * @param array<int,string> $units units() of its run.
	 * @return array|null
	 */
	private static function went_as( array $step, array $units ) {
		$object = is_array( $step['parts'] ?? null ) && is_array( $step['parts']['object'] ?? null ) ? $step['parts']['object'] : null;
		if ( null === $object && isset( $units[ (int) $step['seq'] ] ) ) {
			list( $kind, $ref ) = explode( ' ', $units[ (int) $step['seq'] ], 2 );
			$object             = array(
				'kind'        => $kind,
				'staging_ref' => $ref,
			);
		}
		return null === $object ? null : array(
			'kind'        => (string) ( $object['kind'] ?? '' ),
			'live_ref'    => (string) ( $object['live_ref'] ?? $step['result']['live_ref'] ?? '' ),
			'staging_ref' => (string) ( $object['staging_ref'] ?? '' ),
			'identity'    => is_array( $object['identity'] ?? null ) ? $object['identity'] : null,
		);
	}

	/**
	 * The steps a run of the way back took back, done or in part (unclear);
	 * not one whose object stays here as a rest: that did not go back.
	 *
	 * @param array   $run   The run.
	 * @param array[] $steps Its steps.
	 * @return array[] run and seq of each.
	 */
	private static function took( array $run, array $steps ) {
		$out = array();
		foreach ( 'revert' === $run['type'] ? $steps : array() as $step ) {
			if ( 'revert' === $step['op'] && in_array( $step['state'], array( 'done', 'unclear' ), true ) && ! isset( $step['result']['rest'] ) && isset( $step['parts']['forward_run'], $step['parts']['forward_seq'] ) ) {
				$out[] = array(
					'run' => (int) $step['parts']['forward_run'],
					'seq' => (int) $step['parts']['forward_seq'],
				);
			}
		}
		return $out;
	}

	/**
	 * The rows of the list (run_row()), each way back with what it took back
	 * as its went: from the row of the run that wrote it where the list has
	 * it, the rest in one reading for all rows together
	 * (AB_MCP_Sync_Run::steps_of()). What does not read stays unnamed.
	 *
	 * @param array[] $rows run_row() each.
	 * @return array[]
	 */
	private static function rows_named( array $rows ) {
		$known = array_column( $rows, 'went', 'run_id' );
		$ask   = array();
		foreach ( array_merge( array(), ...array_column( $rows, 'took' ) ) as $one ) {
			if ( ! isset( $known[ $one['run'] ][ $one['seq'] ] ) ) {
				$ask[ $one['run'] ][ $one['seq'] ] = $one['seq'];
			}
		}
		$read = AB_MCP_Sync_Run::steps_of( $ask );
		foreach ( is_wp_error( $read ) ? array() : $read as $step ) {
			$known[ (int) $step['run_id'] ][ (int) $step['seq'] ] = self::went_as( $step, array() );
		}
		foreach ( $rows as $i => $row ) {
			foreach ( $row['took'] as $one ) {
				if ( isset( $known[ $one['run'] ][ $one['seq'] ] ) ) {
					$rows[ $i ]['went'][] = $known[ $one['run'] ][ $one['seq'] ];
				}
			}
		}
		return $rows;
	}

	/**
	 * Whether the list offers «Go on» for a run that is open: a way back of
	 * this person (its owner as wp_site_revert checks it, as_owner()), or
	 * the takeover of one piece of this person (its owner
	 * checked with the switch of the person open, as go_on() runs it). Going
	 * on needs the key (Codex round 2 of branch 12, B); where «Close as
	 * checked» is offered for a way back, it is the one way (Codex on 5.2).
	 *
	 * @param array       $run     The run.
	 * @param string|null $checked The print of «Close as checked», or null.
	 * @return bool
	 */
	private static function goes_on( array $run, $checked ) {
		if ( null !== $checked || 'open' !== $run['state'] || ( ! self::keyed() && ! self::goes_alone( $run ) ) ) {
			return false;
		}
		if ( self::piece( $run ) ) {
			return null === AB_MCP_Staging_Gate::as_person( static fn() => AB_MCP_Sync_Run::owner_refusal( $run ) );
		}
		return 'revert' === $run['type'] && null === self::as_owner( $run, static fn() => AB_MCP_Sync_Run::owner_refusal( $run ) );
	}

	/**
	 * Run a function as the owner of a way back on the page: with the switch
	 * of the person open where the person began it (AB_MCP_Sync_AI_Run::
	 * of_person(), H1), else as the account of wp-admin (a way back begun
	 * on the page before the person had its own).
	 *
	 * @param mixed    $run The run; anything else is none of the person.
	 * @param callable $fn  The function.
	 * @return mixed|WP_Error What it returns; WP_Error where the switch does not open.
	 */
	private static function as_owner( $run, callable $fn ) {
		return is_array( $run ) && AB_MCP_Sync_AI_Run::of_person( $run ) ? AB_MCP_Staging_Gate::as_person( $fn ) : $fn();
	}

	/**
	 * Whether a run is the takeover of one piece (its plan in the mode of
	 * one piece, AB_MCP_Sync_Push::plan() with single_item).
	 *
	 * @param array $run The run.
	 * @return bool
	 */
	private static function piece( array $run ) {
		return 'push' === $run['type'] && isset( $run['plan']['selection']['single_item'] );
	}

	/**
	 * How long the backups of a run are kept, by the retention contract
	 * (decision 20; AB_MCP_Sync_Schema::backup_rows()): open (kept while the
	 * run is not closed), last_three (the period its close got is reached,
	 * and it is one of the last three qualified closes, kept without an age;
	 * since «alles übernehmen» a qualified close in Free first has its own
	 * period of AB_MCP_Sync_Schema::kept_days() and says until), until (the
	 * period its close got), kept (a
	 * close without a stored period, kept as long as it is there), way_back
	 * (a way back that is not closed needs them), gone (the clean-up removes
	 * them), unknown (the table could not be read: everything is kept).
	 *
	 * @param array      $run  The run.
	 * @param array|null $keep AB_MCP_Sync_Schema::backup_rows().
	 * @param int|null   $now  Time; now when null.
	 * @return array{state:string,until:int}
	 */
	public static function backups( array $run, $keep, $now = null ) {
		$now = null === $now ? time() : (int) $now;
		$id  = (int) $run['run_id'];
		if ( ! in_array( (string) $run['state'], AB_MCP_Sync_Schema::CLOSED, true ) ) {
			return array( 'state' => 'open', 'until' => 0 );
		}
		if ( ! is_array( $keep ) ) {
			return array( 'state' => 'unknown', 'until' => 0 );
		}
		if ( empty( $keep[ $id ] ) ) {
			return array( 'state' => 'gone', 'until' => 0 );
		}
		$until = (int) $run['keep_until'];
		if ( 0 === $until ) {
			return array( 'state' => 'kept', 'until' => 0 );
		}
		if ( $until > $now ) {
			return array( 'state' => 'until', 'until' => $until );
		}
		return (int) $run['forward_closed_at'] > 0
			? array( 'state' => 'last_three', 'until' => 0 )
			: array( 'state' => 'way_back', 'until' => 0 );
	}

	/**
	 * One run with its steps (the journal, AB_MCP_Sync_Run::shown()), its
	 * rest, M3, and, with $forms, the way back of each pair a person
	 * can take here (a closed run of the type push), each with the state of
	 * its plan for the form; none for a new object that stays (rest) where
	 * nothing else goes back with it: that way back would change nothing on
	 * this site, only end its pair, so that no later change comes to it. One
	 * nothing here writes only because its plugin is off says so (waits).
	 *
	 * @param array $run   The run.
	 * @param bool  $forms Whether to plan the way back of its pairs.
	 * @return array
	 */
	public static function run_view( array $run, $forms = false ) {
		// One reading of the steps for the journal, the print of the form,
		// the rest and the pairs taken back (Codex round 2 of branch 12, A:
		// two readings let the form carry the print of a later interruption
		// beside the journal of an earlier one).
		// The print through AB_MCP_Sync_Shown::shown(), the side of the page
		// of the helper the close goes through as well.
		$read  = AB_MCP_Sync_Shown::shown(
			static function () use ( $run ) {
				return AB_MCP_Sync_Run::steps( (int) $run['run_id'] );
			},
			static function ( array $steps ) use ( $run ) {
				return 'interrupted' === $run['state'] ? AB_MCP_Sync_Run::interruption_print( $run, $steps ) : null;
			}
		);
		$shown = is_wp_error( $read ) ? $read : AB_MCP_Sync_Run::shown( $run, $read['read'] );
		$steps = is_wp_error( $read ) ? array() : $read['read'];
		$back  = self::pairs_back( $run, $steps );
		$out   = array(
			'run'     => $run,
			'shown'   => is_wp_error( $shown ) ? null : $shown,
			'error'   => is_wp_error( $shown ) ? $shown->get_error_message() : null,
			'rest'    => self::rest( $run, $steps ),
			'back'    => $back,
			'm3'      => 'push' === $run['type'] ? AB_MCP_Transfer_Moments::m3( (int) $run['run_id'], $back ) : null,
			'pairs'   => array(),
			'no_back' => null,
			// The interruption as the page shows it, for the form «Close as
			// checked» (AB_MCP_Sync_Run::interruption_print()).
			'print'   => is_wp_error( $read ) ? null : $read['print'],
			// The object each step of the way back takes back, from the step
			// that wrote it (the journal of a step of the way back names only
			// that step; its outcome stands in its result).
			'back_of' => self::back_of( $run, $steps ),
		);
		if ( ! $forms || 'push' !== $run['type'] || ! in_array( (string) $run['state'], AB_MCP_Sync_Schema::CLOSED, true ) ) {
			return $out;
		}
		$plan = AB_MCP_Sync_Revert::plan_for_person( array( 'run_id' => (int) $run['run_id'] ) );
		// Each step, for the name of its object in its row, whether it only stays, and whether it waits for its plugin alone.
		$known = array_column( $steps, null, 'seq' );
		$waits = static fn( array $entry ): bool => 'left out' === $entry['will'] && AB_MCP_Sync_Types::waits( (array) ( $known[ (int) $entry['seq'] ]['parts']['object'] ?? array() ) );
		$shown = ! is_wp_error( $plan ) ? $plan['shown'] : ( 'ab_mcp_sync_revert_no_writer' === $plan->get_error_code() ? $plan->get_error_data()['left'] : array() );
		// Where nothing here can be taken back now, the rows say why as soon as one of them waits for its plugin.
		if ( is_wp_error( $plan ) && array() === array_filter( $shown, $waits ) ) {
			// Another run open: a sentence for a person, not the words of the tool with its number (H1).
			$out['no_back'] = 'ab_mcp_sync_run_open' === $plan->get_error_code()
				? __( 'Another takeover or way back is still open, so the pairs of this run cannot be taken back now. Go on with it or abort it in its row or in the list below; then its pairs show here.', 'alphabridge-mcp' )
				: $plan->get_error_message();
			return $out;
		}
		foreach ( array_slice( $shown, 0, self::TAKE_BACK ) as $entry ) {
			$step = $known[ (int) $entry['seq'] ] ?? null;
			$one  = null !== $step && AB_MCP_Sync_Revert::only_rest( $step ) ? null : AB_MCP_Sync_Revert::plan_for_person(
				array(
					'run_id' => (int) $run['run_id'],
					'steps'  => array( (int) $entry['seq'] ),
				)
			);
			$out['pairs'][] = $entry + array(
				'identity'   => $step['parts']['object']['identity'] ?? null,
				'plan_state' => null === $one || is_wp_error( $one ) ? null : (string) $one['state'],
			) + ( $waits( $entry ) ? array( 'waits' => true ) : array() );
		}
		return $out;
	}

	/**
	 * For each step of the way back of a run: the step it takes back and that
	 * step's object (kind, ref here, its name in the journal), by seq.
	 *
	 * @param array   $run   The run.
	 * @param array[] $steps Its steps.
	 * @return array<int,array{run:int,seq:int,kind:string,live_ref:string,identity:array|null}>
	 */
	public static function back_of( array $run, array $steps ) {
		$out = array();
		foreach ( $steps as $step ) {
			if ( 'revert' !== $step['op'] || ! is_array( $step['parts'] ) || ! isset( $step['parts']['forward_seq'] ) ) {
				continue;
			}
			$forward_run = isset( $step['parts']['forward_run'] ) ? (int) $step['parts']['forward_run'] : (int) $run['run_id'];
			$forward     = AB_MCP_Sync_Run::step( $forward_run, (int) $step['parts']['forward_seq'] );
			$object      = is_array( $forward ) && is_array( $forward['parts'] ) && is_array( $forward['parts']['object'] ?? null ) ? $forward['parts']['object'] : array();
			$out[ (int) $step['seq'] ] = array(
				'run'      => $forward_run,
				'seq'      => (int) $step['parts']['forward_seq'],
				'kind'     => (string) ( $object['kind'] ?? '' ),
				'live_ref' => isset( $object['live_ref'] ) && null !== $object['live_ref'] ? (string) $object['live_ref'] : '',
				'identity' => is_array( $object['identity'] ?? null ) ? $object['identity'] : null,
			);
		}
		return $out;
	}

	/**
	 * The pairs of a run taken back: the steps of the way back that took a
	 * step of it back and are done, in the run itself and in every run of
	 * the type revert made for it (M3).
	 *
	 * @param array   $run   The run.
	 * @param array[] $steps Its steps.
	 * @return int
	 */
	public static function pairs_back( array $run, array $steps ) {
		$back = 0;
		$ways = array( $steps );
		$runs = AB_MCP_Sync_Run::reverts_of( (int) $run['run_id'] );
		foreach ( is_wp_error( $runs ) ? array() : $runs as $other ) {
			$other_steps = AB_MCP_Sync_Run::steps( (int) $other['run_id'] );
			$ways[]      = is_wp_error( $other_steps ) ? array() : $other_steps;
		}
		foreach ( $ways as $way ) {
			foreach ( $way as $step ) {
				if ( 'revert' !== $step['op'] || 'done' !== $step['state'] || ! is_array( $step['parts'] ) ) {
					continue;
				}
				if ( isset( $step['parts']['forward_run'] ) && (int) $step['parts']['forward_run'] !== (int) $run['run_id'] ) {
					continue;
				}
				++$back;
			}
		}
		return $back;
	}

	/**
	 * The proof of the protected store, as the page shows it (decision 7):
	 * where it is and since when, or why there is none and the way; for the
	 * folder in the uploads (rule) what a move to nginx asks for: its guard
	 * files do nothing there, and the self-check chooses the folder only where
	 * the server refuses it (AB_MCP_Protected_Store::judge()). Where it has none
	 * for a reason the person can remove, message says how (store_way()), on
	 * either site; on a staging copy missing says that this is so.
	 *
	 * @param bool $copy Whether this site is the staging copy.
	 * @return array{available:bool,where:string|null,checked:int,rule:string|null,message:string|null,missing:bool}
	 */
	public static function store( $copy = false ) {
		$proof = AB_MCP_Protected_Store::proof();
		$way   = self::store_way( $proof, (bool) $copy );
		$rule  = null;
		if ( 'uploads' === $proof['where'] ) {
			$rule = __( 'The folder lies in your uploads folder. If you move this site to a server with nginx, its settings must block web access to folders whose name begins with ab-mcp-store.', 'alphabridge-mcp' );
		}
		return array(
			'available' => (bool) $proof['available'],
			'where'     => $proof['where'],
			'checked'   => (int) $proof['checked'],
			'rule'      => $rule,
			'message'   => $way ?? $proof['message'],
			'missing'   => $copy && null !== $way,
		);
	}

	/**
	 * What the person does on a site without a protected store: a folder
	 * beside WordPress, where one there would lie outside the web; where it
	 * would lie in the web too, the rule of the hosting for it, but where the
	 * folder in the uploads takes no file, room or its rights
	 * (AB_MCP_Protected_Store::unwritable()). Then the way on: the button of
	 * the live site, or from a staging copy back to there.
	 *
	 * @param array $proof AB_MCP_Protected_Store::proof().
	 * @param bool  $copy  Whether this site is the staging copy.
	 * @return string|null Plain text; null with a store, and for every other reason.
	 */
	public static function store_way( array $proof, $copy ) {
		require_once __DIR__ . '/class-protected-store.php';
		if ( AB_MCP_Protected_Store::unwritable( $proof ) ) {
			return $copy
				? __( 'Nothing can be taken over from this site yet: its storage is full or cannot be written. What you can do: free some space, for example by deleting files you no longer need, or give its protected folder (ab-mcp-store) write permission. Then try again on the live site.', 'alphabridge-mcp' )
				: __( 'This site cannot take anything over from a copy yet: its storage is full or cannot be written. What you can do: free some space, for example by deleting files you no longer need, or give its protected folder (ab-mcp-store) write permission. Then click Make a staging copy again.', 'alphabridge-mcp' );
		}
		$beside = 'none' === ( $proof['reason'] ?? null ) ? (string) ( $proof['findings']['outside'] ?? '' ) : '';
		if ( in_array( $beside, array( 'not_writable', 'foreign' ), true ) ) {
			return $copy
				? __( 'This site has no protected folder yet, so nothing can be taken over from it. What you can do: in the file manager of your hosting, create a folder named ab-mcp-store next to the folder WordPress is in (not inside it) and give it write permission. Then try again on the live site.', 'alphabridge-mcp' )
				: __( 'This site has no protected folder yet, so nothing can be taken over from a copy. What you can do: in the file manager of your hosting, create a folder named ab-mcp-store next to the folder WordPress is in (not inside it) and give it write permission. Then click Make a staging copy again.', 'alphabridge-mcp' );
		}
		if ( 'docroot' === $beside ) {
			return $copy
				? __( 'Nothing can be taken over from this site yet: the server has no place here that visitors cannot read. What you can do: in the settings of your hosting, block web access to folders whose name begins with ab-mcp-store. Then try again on the live site.', 'alphabridge-mcp' )
				: __( 'Nothing can be taken over from a copy on this site yet: the server has no place here that visitors cannot read. What you can do: in the settings of your hosting, block web access to folders whose name begins with ab-mcp-store. Then click Make a staging copy again.', 'alphabridge-mcp' );
		}
		return null;
	}

	/* ---------------------------------------------- what a person does */

	/**
	 * Abort an open run of the type push (decision 15: a person with
	 * manage_options in wp-admin), through the abort of the tool, under the
	 * lock of the write boundary (AB_MCP_Sync_Engine::abort()). A way back of
	 * the code that stands still without the entrance (z2 of
	 * AB_MCP_Sync_Run::admin_close()) is refused with «Close as checked».
	 *
	 * @param int $run_id Run.
	 * @return string|WP_Error The outcome in words.
	 */
	public static function abort( $run_id ) {
		self::load();
		$run = AB_MCP_Sync_Run::get( (int) $run_id );
		if ( ! is_array( $run ) ) {
			return is_wp_error( $run ) ? $run : AB_MCP_Sync_Run::unknown( (int) $run_id );
		}
		// A way back of the code that stands still without the entrance (z2
		// of AB_MCP_Sync_Run::admin_close()), of either type: closed as
		// checked, never aborted (Engine::abort() names action=next only).
		$steps = AB_MCP_Sync_Run::steps( (int) $run_id );
		$admin = is_wp_error( $steps ) ? $steps : AB_MCP_Sync_Run::admin_close( $run, $steps );
		if ( is_wp_error( $admin ) ) {
			return $admin;
		}
		if ( 'z2' === $admin ) {
			// The period the close will store (plan ohne-lizenz-wege, part 8.1b).
			/* translators: %d: run number. */
			return new WP_Error( 'ab_mcp_sync_run_state', sprintf( __( 'Run %d is a way back of plugins or themes, and this installation of AlphaBridge has no way back for code (its entrance is not loaded): it is not aborted. Close it as checked on the page AlphaBridge → Staging («Close as checked»): nothing is swapped or put back, each of its steps stays as it is, and the site takes a new run again. The steps the way back has not run can be taken back once the way back for code is here again, and only while the backups of the run that wrote are still in the protected store.', 'alphabridge-mcp' ), (int) $run_id ) . ' ' . self::ahead( $run ) );
		}
		if ( 'push' !== $run['type'] ) {
			/* translators: %d: run number. */
			return new WP_Error( 'ab_mcp_sync_run_state', sprintf( __( 'Run %d is a run of the way back: it is not aborted, it runs to its end. Go on with it with wp_site_revert action=next over the connection that began it, or with «Go on» on the page AlphaBridge → Staging where it was begun there.', 'alphabridge-mcp' ), (int) $run_id ) );
		}
		$closed = AB_MCP_Sync_Engine::abort( $run );
		if ( is_wp_error( $closed ) ) {
			return $closed;
		}
		// The way back as it goes for the run (plan ohne-lizenz-wege, part 8.1a).
		$left = AB_MCP_Sync_Revert::left_text( $closed, AB_MCP_Sync_Revert::reach( $closed ), true );
		return ( null === $left
			/* translators: %d: run number. */
			? sprintf( __( 'Run %d is closed as aborted. What its steps wrote stays as written; its pairs can be taken back one by one below.', 'alphabridge-mcp' ), (int) $run_id )
			/* translators: %d: run number. */
			: sprintf( __( 'Run %d is closed as aborted. What its steps wrote stays as written.', 'alphabridge-mcp' ), (int) $run_id ) . ' ' . $left ) . ' ' . self::after( $closed );
	}

	/**
	 * Close an interrupted run as checked (decision 18, way a), through
	 * AB_MCP_Sync_Run::close_checked(), under the lock of the write boundary,
	 * only where it is still the interruption the page showed (its print,
	 * checked under the lock); also a way back of the code that stands still
	 * without the entrance. The sentence says what the close left: closed
	 * without the entrance (admin), nothing swapped or put back.
	 *
	 * @param int    $run_id    Run.
	 * @param string $print     The print of the interruption the page showed.
	 * @param bool   $confirmed True only after the nonce of the form was checked.
	 * @param string $click     As AB_MCP_Sync_Run::close_checked() ('' for the form of the run).
	 * @return string|WP_Error
	 */
	public static function close_checked( $run_id, $print, $confirmed, $click = '' ) {
		self::load();
		$closed = AB_MCP_Sync_Run::close_checked( (int) $run_id, get_current_user_id(), $confirmed, (string) $print, (string) $click );
		if ( is_wp_error( $closed ) ) {
			return $closed;
		}
		// Closed without the entrance of the code (AB_MCP_Sync_Run::
		// admin_close()): what stays, and the way to the old version.
		if ( 'z1' === ( $closed['admin'] ?? null ) ) {
			/* translators: %d: run number. */
			return sprintf( __( 'Run %d is closed as checked without the way back for code (its entrance is not loaded): nothing was swapped or put back. The mark of its swap, where it is still open, and its instruction stay in the protected store; put the old version back by hand where it should go. The pairs of its steps left begun are unclear until a person aligns them (wp_site_pairs), and the site takes a new run again.', 'alphabridge-mcp' ), (int) $run_id ) . ' ' . self::after( $closed );
		}
		if ( 'z2' === ( $closed['admin'] ?? null ) ) {
			/* translators: %d: run number. */
			return sprintf( __( 'Run %d is closed as checked without the way back for code (its entrance is not loaded): nothing was swapped or put back, each of its steps stays as it is, and the site takes a new run again. The steps of the way back it had not run can be taken back once the way back for code is here again and the key of the staging site is confirmed (wp_site_revert action=plan for the run that wrote), and only while the backups of the run that wrote are still in the protected store.', 'alphabridge-mcp' ), (int) $run_id ) . ' ' . self::after( $closed );
		}
		if ( 'z3' === ( $closed['admin'] ?? null ) ) {
			/* translators: %d: run number. */
			return sprintf( __( 'Run %d is closed as checked: nothing was put back, and the site takes a new run again. What its way back had not taken back yet stays as written; take it back with the steps of the run that wrote on this page while its backups are kept.', 'alphabridge-mcp' ), (int) $run_id ) . ' ' . self::after( $closed );
		}
		/* translators: %d: run number. */
		return sprintf( __( 'Run %d is closed as checked. Nothing was written; the pairs of its steps left begun are unclear until a person aligns them (wp_site_pairs), and the site takes a new run again.', 'alphabridge-mcp' ), (int) $run_id ) . ' ' . self::after( $closed );
	}

	/**
	 * The runs whose backups the way back of $run needs (plan ohne-lizenz-
	 * wege, part 8.1b): a takeover its own, a way back those of its plan's
	 * reverts (the runs that wrote), as read; one that does not read is
	 * left out.
	 *
	 * @param array $run The run.
	 * @return array[]
	 */
	private static function origins( array $run ) {
		if ( 'revert' !== $run['type'] ) {
			return array( $run );
		}
		$out = array();
		foreach ( (array) ( $run['plan']['reverts'] ?? array() ) as $back ) {
			$row = is_int( $back ) && $back > 0 ? AB_MCP_Sync_Run::get( $back ) : null;
			if ( is_array( $row ) ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	/**
	 * The earlier of two keep_until; 0 (kept as long as the run is there)
	 * ends later than any time.
	 *
	 * @param int|null $a A keep_until, or null for none yet.
	 * @param int      $b A keep_until.
	 * @return int
	 */
	private static function earlier( $a, $b ) {
		return null === $a || 0 === $a ? $b : ( 0 === $b ? $a : min( $a, $b ) );
	}

	/**
	 * Before the click (an abort, a close as checked; plan ohne-lizenz-wege,
	 * part 8.1b): how long the backups for the way back of $run are kept
	 * after a close made now, as the close stores it. Its own period for a
	 * takeover (AB_MCP_Sync_Run::set_state(), a close that does not
	 * qualify: AB_MCP_Sync_Schema::keep_until(), 0 where the days of the
	 * filter or the time are not known); for a way back closed plainly no
	 * period, its backups are those of the run that wrote (R3 round 2); for
	 * a way back closed without the entrance of the code
	 * those of the runs that wrote, as that close raises them
	 * (AB_MCP_Sync_Run::keep_reverts(): to its own, a 0 to 0, never lower).
	 * A run with steps of kinds this
	 * installation does not write says that the period ends their way back
	 * as well, whatever licence comes.
	 *
	 * @param array $run The run, as read.
	 * @return string
	 */
	public static function ahead( array $run ) {
		$steps = AB_MCP_Sync_Run::steps( (int) $run['run_id'] );
		$steps = is_wp_error( $steps ) ? array() : $steps;
		$admin = AB_MCP_Sync_Run::admin_close( $run, $steps );
		if ( 'revert' === $run['type'] && ! is_string( $admin ) ) {
			// A plain close of a way back: its backups are those of the run that wrote (R3 round 2).
			return __( 'The backups for its way back belong to the run that wrote: this close sets no period for them.', 'alphabridge-mcp' );
		}
		$days  = AB_MCP_Protected_Store::backup_days();
		$close = AB_MCP_Sync_Schema::keep_until( AB_MCP_Sync_Run::now(), false, $days );
		$until = null;
		foreach ( 'revert' === $run['type'] && is_string( $admin ) ? self::origins( $run ) : array() as $back ) {
			$own   = (int) $back['keep_until'];
			$until = self::earlier( $until, is_string( $admin ) ? ( 0 === $own || 0 === $close ? 0 : max( $own, $close ) ) : $own );
		}
		$until = null === $until ? $close : $until;
		if ( empty( $until ) ) {
			return __( 'Closed now, no period is stored for the backups for its way back: the clean-up keeps them as long as the run that wrote is there. Where the filter ab_mcp_staging_backup_days gives no whole number of days from 0 to 3650, check the code that hooks it.', 'alphabridge-mcp' );
		}
		$kept = max( AB_MCP_Sync_Schema::UNQUALIFIED_DAYS, (int) $days );
		$text = $until === $close
			/* translators: %d: days the backups are kept after the close. */
			? sprintf( _n( 'Closed now, the backups for its way back are kept %d day after the close.', 'Closed now, the backups for its way back are kept %d days after the close.', $kept, 'alphabridge-mcp' ), $kept )
			/* translators: %s: date and time. */
			: sprintf( __( 'Closed now, the backups for its way back are kept until %s.', 'alphabridge-mcp' ), wp_date( 'Y-m-d H:i', $until ) );
		$reach = 'revert' === $run['type'] ? null : AB_MCP_Sync_Revert::reach( $run, $steps );
		return null === $reach || '' === $reach['kinds'] ? $text : $text . ' '
			/* translators: %s: the kinds and their steps. */
			. sprintf( __( 'After that the clean-up may remove them, and its steps of kinds this installation of AlphaBridge does not write (%s) can no longer be taken back, not even once the licence is renewed or AlphaBridge Pro is activated.', 'alphabridge-mcp' ), $reach['kinds'] );
	}

	/**
	 * After the close (plan ohne-lizenz-wege, part 8.1b): the keep_until the
	 * close stored for the backups for the way back of $run, read from the
	 * rows: of a takeover its own; of a way back closed plainly none, its
	 * backups are those of the run that wrote (R3 round 2);
	 * of a way back closed without the entrance of the code (admin) the
	 * earliest of the runs that wrote (origins()); 0 as
	 * AB_MCP_Sync_Run::shown() says it.
	 *
	 * @param array $run The closed run, as read after the close.
	 * @return string
	 */
	private static function after( array $run ) {
		$until = null;
		$own   = ! isset( $run['admin'] );
		if ( $own && 'revert' === $run['type'] ) {
			return __( 'The backups for its way back belong to the run that wrote: this close sets no period for them.', 'alphabridge-mcp' );
		}
		foreach ( $own ? array( $run ) : self::origins( $run ) as $back ) {
			$until = self::earlier( $until, (int) $back['keep_until'] );
		}
		if ( ! empty( $until ) ) {
			/* translators: %s: date and time. */
			return sprintf( __( 'The backups for its way back are kept until %s.', 'alphabridge-mcp' ), wp_date( 'Y-m-d H:i', $until ) );
		}
		return ! $own && 'revert' === $run['type']
			? __( 'No period is stored for the backups for its way back: the clean-up keeps them as long as the run that wrote is there.', 'alphabridge-mcp' )
			: __( 'This run has no stored period for its backups: the days of the filter ab_mcp_staging_backup_days (a whole number from 0 to 3650) or the time of its close could not be read when it closed, or it closed before such periods were stored. So the clean-up keeps its backups as long as the run is there. Check that the code that hooks ab_mcp_staging_backup_days returns a whole number of days from 0 to 3650.', 'alphabridge-mcp' );
	}

	/**
	 * Take one pair of a closed run back (decision 35, «Rückweg je Paar mit
	 * Nonce»): the way back the person saw begun (AB_MCP_Sync_Revert::
	 * begin_for_person()), then gone on with as the tool goes on, one step
	 * per call of action=next, until the run of the way back is closed.
	 *
	 * @param int    $run_id    The run that wrote.
	 * @param int    $seq       Its write step.
	 * @param string $state     The state of the plan the page showed.
	 * @param bool   $confirmed True only after the nonce of the form was checked.
	 * @return string|WP_Error
	 */
	public static function take_back( $run_id, $seq, $state, $confirmed ) {
		self::load();
		// Begun with the switch of the person open, as a takeover is: the way
		// back belongs to the person, and no AI with the same account goes on
		// with it (H1).
		$begun = AB_MCP_Staging_Gate::as_person(
			static fn() => AB_MCP_Sync_Revert::begin_for_person(
				array(
					'run_id' => (int) $run_id,
					'steps'  => array( (int) $seq ),
				),
				$state,
				$confirmed
			)
		);
		if ( is_wp_error( $begun ) ) {
			return self::refusal_of_back( $begun );
		}
		return self::go_on( (int) $begun['run_id'] );
	}

	/**
	 * Take a whole closed run back («Take all back» of «alles übernehmen»,
	 * M3): take_back() without steps, so its plan names every write step
	 * that wrote and was not taken back yet, on the state the page showed;
	 * then gone on with as go_on() does. Where another run of this site is
	 * open, the sentence of N6 with its number, never «this pair».
	 *
	 * With steps, only those write steps (their objects a later run did not
	 * write since; AB_MCP_Transfer_All, Beh-A A2), with the state of their plan.
	 *
	 * @param int        $run_id    The run that wrote.
	 * @param string     $state     The state of its plan as the page showed it.
	 * @param bool       $confirmed True only after the nonce of the form was checked.
	 * @param int        $way       Set to the run of the way back once it began; 0 where none.
	 * @param int[]|null $steps     The seqs of the write steps to take back; null for every one.
	 * @return string|WP_Error
	 */
	public static function take_run_back( $run_id, $state, $confirmed, &$way = 0, $steps = null ) {
		$begun = self::begin_run_back( $run_id, $state, $confirmed, $steps );
		if ( is_wp_error( $begun ) ) {
			return $begun;
		}
		$way = (int) $begun;
		return self::go_on( $way );
	}

	/**
	 * The first half of take_run_back(), as begin_piece() is of take_over():
	 * the way back of the run begun for the person (AB_MCP_Sync_Revert::
	 * begin_for_person()), nothing gone on with yet, so that «Take all
	 * back» and the Undo of «Put this state live» keep its run before its
	 * steps write (P, A2). The refusal as take_run_back() gives it.
	 *
	 * @param int        $run_id    The run that wrote.
	 * @param string     $state     The state of its plan as the page showed it.
	 * @param bool       $confirmed True only after the nonce of the form was checked.
	 * @param int[]|null $steps     The seqs of the write steps to take back; null for every one.
	 * @param array|null $accept    accept as the plan of $state took it, passed as given (F5 of «Pro-Klick»); null for none.
	 * @return int|WP_Error The run of the way back.
	 */
	public static function begin_run_back( $run_id, $state, $confirmed, $steps = null, $accept = null ) {
		self::load();
		$a     = array( 'run_id' => (int) $run_id ) + ( null === $steps ? array() : array( 'steps' => array_map( 'intval', (array) $steps ) ) ) + ( null === $accept ? array() : array( 'accept' => $accept ) );
		$begun = AB_MCP_Staging_Gate::as_person( static fn() => AB_MCP_Sync_Revert::begin_for_person( $a, $state, $confirmed ) );
		if ( is_wp_error( $begun ) ) {
			$open = 'ab_mcp_sync_run_open' === $begun->get_error_code() ? AB_MCP_Sync_Run::open_run() : null;
			/* translators: %d: run number. */
			return is_array( $open ) ? new WP_Error( 'ab_mcp_sync_run_open', sprintf( __( 'No. %d is not finished yet. Click Go on or Abort in its row below, then click Undo all again.', 'alphabridge-mcp' ), (int) $open['run_id'] ) ) : $begun;
		}
		return (int) $begun['run_id'];
	}

	/**
	 * A way back refused before it begins because another run is open, in
	 * a sentence for a person (Behebung K2): no tool, no run number, the way
	 * to the row of the open run. Its code and its data stay; any other
	 * refusal as it is.
	 *
	 * @param WP_Error $refused The refusal of begin_for_person().
	 * @return WP_Error
	 */
	public static function refusal_of_back( WP_Error $refused ) {
		if ( 'ab_mcp_sync_run_open' !== $refused->get_error_code() ) {
			return $refused;
		}
		return new WP_Error( 'ab_mcp_sync_run_open', __( 'Another takeover or way back is still open, so this pair was not taken back and nothing was written. Go on with it or abort it in its row or in the list below, then use Undo this change again.', 'alphabridge-mcp' ), $refused->get_error_data() );
	}

	/**
	 * Whether a step of a way back laid a new post or page into the trash
	 * of this site (its result with trash; AB_MCP_Sync_Engine::revert_new(),
	 * T2-P4), for the sentence of go_on(). A run that does not read is none.
	 *
	 * @param int $run_id The run of the way back.
	 * @return bool
	 */
	private static function trashed( $run_id ) {
		$steps = AB_MCP_Sync_Run::steps( (int) $run_id );
		foreach ( is_array( $steps ) ? $steps : array() as $step ) {
			if ( 'revert' === $step['op'] && 'done' === $step['state'] && is_array( $step['result'] ) && ! empty( $step['result']['trash'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Take one piece over as the page showed it (the partial takeover, T1 of
	 * plan-t1t2.md): its run begun with the switch of the person open
	 * (AB_MCP_Staging_Gate::as_person()), so that it belongs to the person
	 * and no AI with the same account runs it, on the plan computed again
	 * and compared with the state of the form (AB_MCP_Sync_Push::
	 * begin_for_person()), then gone on with as go_on() does, also where the
	 * plan has its run already (the same form clicked again, also after its
	 * steps wrote: begin_for_person() gives that run back without the
	 * comparison): another request on it answers busy.
	 *
	 * @param string $report_id The report the page showed.
	 * @param int    $entry     The entry of the piece.
	 * @param string $state     The state of the form the page showed.
	 * @param bool   $confirmed True only after the nonce of the form was checked.
	 * @param int    $run_id    Set to the run begun or given back (the page shows its steps); 0 where none.
	 * @return string|WP_Error
	 */
	public static function take_over( $report_id, $entry, $state, $confirmed, &$run_id = 0 ) {
		$begun = self::begin_piece( $report_id, $entry, $state, $confirmed );
		if ( is_wp_error( $begun ) ) {
			return $begun;
		}
		$run_id = (int) $begun['run_id'];
		return self::go_on( $run_id );
	}

	/**
	 * The first half of take_over(): the run of one piece begun, or the run
	 * its plan has already given back (created_now false), nothing gone on
	 * with yet, so that «Take over all» keeps the run in its chain before
	 * its steps write (Beh-B B2) and never goes on with a run it did not
	 * begin (B3).
	 *
	 * @param string $report_id The report the page showed.
	 * @param int    $entry     The entry of the piece.
	 * @param string $state     The state of the form the page showed.
	 * @param bool   $confirmed True only after the nonce of the form was checked.
	 * @param string $chain     The print of the chain of «Take over all» that begins it, kept in the plan of the run; '' for the button of its row.
	 * @param array  $more      address, where a page here gives up its own for the piece (AB_MCP_Sync_Push::plan()).
	 * @return array|WP_Error As AB_MCP_Sync_Push::begin_for_person() gives it (run_id, created_now); its refusal for a person.
	 */
	public static function begin_piece( $report_id, $entry, $state, $confirmed, $chain = '', array $more = array() ) {
		self::load();
		$begun = AB_MCP_Staging_Gate::as_person(
			static function () use ( $report_id, $entry, $state, $confirmed, $chain, $more ) {
				return AB_MCP_Sync_Push::begin_for_person(
					array(
						'report_id' => (string) $report_id,
						'entry'     => (int) $entry,
						'chain'     => (string) $chain,
					) + $more,
					$state,
					$confirmed
				);
			}
		);
		return is_wp_error( $begun ) ? self::refusal_for_person( $begun ) : $begun;
	}

	/**
	 * Decide a page, post or image on both sites for the staging version and
	 * take it over in one click (P2b of «Paaren», E): begin_decided(), then
	 * on with the run as take_over() goes on.
	 *
	 * @param string $report_id The report the page showed.
	 * @param int    $entry     The entry of the piece.
	 * @param string $choice    The choice: staging.
	 * @param string $state     The state of the form the page showed.
	 * @param bool   $confirmed True only after the nonce of the form was checked.
	 * @param int    $run_id    Set to the run begun or given back; 0 where none.
	 * @return string|WP_Error
	 */
	public static function decide( $report_id, $entry, $choice, $state, $confirmed, &$run_id = 0 ) {
		$begun = self::begin_decided( $report_id, $entry, $choice, $state, $confirmed );
		if ( is_wp_error( $begun ) ) {
			return $begun;
		}
		$run_id = (int) $begun['run_id'];
		return self::go_on( $run_id );
	}

	/**
	 * The first half of decide(), as begin_piece() is of take_over(): while
	 * the pickup stands still with the report the page showed
	 * (AB_MCP_Sync_Pickup::idle_for()), with the switch of the person open
	 * and under the lock of the write boundary (AB_MCP_Sync_Run::
	 * under_lock()), the plan of the choice is computed again and compared
	 * with the state of the form, its pair confirmed and its run begun
	 * (AB_MCP_Sync_Push::begin_for_person() with choice), nothing gone on
	 * with yet, so that «Take over all» keeps the run of a row changed on
	 * both sites in its chain before its steps write («13b»). The choice is
	 * staging only; the plan refuses any other.
	 *
	 * @param string $report_id The report the page showed.
	 * @param int    $entry     The entry of the piece.
	 * @param string $choice    The choice: staging.
	 * @param string $state     The state of the form the page showed.
	 * @param bool   $confirmed True only after the nonce of the form was checked.
	 * @param string $chain     As begin_piece().
	 * @param array  $more      As begin_piece().
	 * @return array|WP_Error As AB_MCP_Sync_Push::begin_for_person() gives it (run_id, created_now); its refusal for a person.
	 */
	public static function begin_decided( $report_id, $entry, $choice, $state, $confirmed, $chain = '', array $more = array() ) {
		self::load();
		$begun = AB_MCP_Sync_Pickup::idle_for(
			(string) $report_id,
			static function () use ( $report_id, $entry, $choice, $state, $confirmed, $chain, $more ) {
				return AB_MCP_Staging_Gate::as_person(
					static function () use ( $report_id, $entry, $choice, $state, $confirmed, $chain, $more ) {
						return AB_MCP_Sync_Run::under_lock(
							static function () use ( $report_id, $entry, $choice, $state, $confirmed, $chain, $more ) {
								return AB_MCP_Sync_Push::begin_for_person(
									array(
										'report_id' => (string) $report_id,
										'entry'     => (int) $entry,
										'choice'    => (string) $choice,
										'chain'     => (string) $chain,
									) + $more,
									$state,
									$confirmed
								);
							},
							// Never shown as it is: refusal_for_person() says busy and a failed lock in its own words.
							self::fetch_again_texts()['else']
						);
					}
				);
			}
		);
		if ( is_wp_error( $begun ) ) {
			// The refusals of the choice and of the confirmed pair say it
			// themselves, with nothing written and the way (P2a); the rest as
			// for Take over.
			$own = array( 'ab_mcp_sync_push_choice', 'ab_mcp_sync_push_undecidable', 'ab_mcp_sync_push_compared', 'ab_mcp_sync_decide_idle', 'ab_mcp_staging_person' );
			if ( 'ab_mcp_sync_push_kept' === $begun->get_error_code() ) {
				return new WP_Error( 'ab_mcp_sync_push_kept', __( 'Your choice is kept: the staging version counts. Nothing was written. Load the page AlphaBridge → Staging again.', 'alphabridge-mcp' ) );
			}
			return in_array( $begun->get_error_code(), $own, true ) ? $begun : self::refusal_for_person( $begun );
		}
		return $begun;
	}

	/**
	 * The sentences that send a person to fetch the state again before a page
	 * goes live, by why it did not (refusal_for_person()). The button they name
	 * stands under them (AB_MCP_Transfer_View::named_button()).
	 *
	 * @return array<string,string>
	 */
	public static function fetch_again_texts() {
		return array(
			'old'     => __( 'This page was not taken over and nothing was written: the fetched state is older than a day. Use Fetch the state from staging, then take it over.', 'alphabridge-mcp' ),
			'changed' => __( 'This page was not taken over and nothing was written: it or its contents changed since the state was fetched. Use Fetch the state from staging, then take it over.', 'alphabridge-mcp' ),
			'else'    => __( 'This page was not taken over. Use Fetch the state from staging, then take it over; if it is refused again, ask your AI assistant why.', 'alphabridge-mcp' ),
		);
	}

	/**
	 * A refusal before the run of a piece begins, in a sentence for a person
	 * (Behebung L5): no tool, no entry or run number; another open: go on
	 * with it or abort it; busy: wait; the fetching holds its lock: its own
	 * sentence (H1); the state only older than a day: fetch again (Behebung
	 * K2); the state or the contents changed since or not here: fetch
	 * again; any other: the way and the AI assistant to ask why. Its code
	 * and its data stay.
	 *
	 * @param WP_Error $refused The refusal of begin_for_person().
	 * @return WP_Error
	 */
	public static function refusal_for_person( WP_Error $refused ) {
		$code = (string) $refused->get_error_code();
		if ( 'ab_mcp_sync_run_open' === $code ) {
			$text = __( 'Another takeover is still open, so this page was not taken over. Go on with it or abort it in its row or in the list below, then use Put live again.', 'alphabridge-mcp' );
		} elseif ( 'ab_mcp_sync_pickup_lock' === $code ) {
			// Its own sentence holds no tool and no number (AB_MCP_Sync_Run::create(), H1).
			return $refused;
		} elseif ( in_array( $code, array( 'ab_mcp_sync_run_busy', 'ab_mcp_sync_order_lock' ), true ) ) {
			$text = __( 'Another takeover runs right now, so this page was not taken over. Wait until it is done, then use Put live again.', 'alphabridge-mcp' );
		} elseif ( 'ab_mcp_sync_report_expired' === $code ) {
			$text = self::fetch_again_texts()['old'];
		} elseif ( in_array( $code, array_merge( AB_MCP_Sync_Pickup::NO_REPORT, AB_MCP_Sync_Pickup::NO_CONTENTS, array( 'ab_mcp_sync_objects_changed', 'ab_mcp_sync_push_changed', 'ab_mcp_sync_push_gone', 'ab_mcp_sync_push_pair', 'ab_mcp_sync_push_shown' ) ), true ) ) {
			$text = self::fetch_again_texts()['changed'];
		} else {
			$text = self::fetch_again_texts()['else'];
		}
		return new WP_Error( $code, $text, $refused->get_error_data() );
	}

	/**
	 * Go on with a run this person began here: the takeover of one piece
	 * (go_on_piece()), or a way back (its run belongs to the person, as_owner()):
	 * action=next of the tool until it is closed, at most
	 * NEXT_CALLS calls, a further one only while the time of this request
	 * carries a step (carries_step()). A way back that left steps out closes with
	 * findings, and the sentence ends with the steps it left out and the
	 * way on (AB_MCP_Sync_Engine::left_out_note(); T4-9, P1 of the steering),
	 * after those it closed without their writer, open (closed_note()); then
	 * why new images stay, where that is for all of them that their staging
	 * copy did not say it has them.
	 *
	 * @param int $run_id The run.
	 * @return string|WP_Error
	 */
	public static function go_on( $run_id ) {
		self::load();
		$run = AB_MCP_Sync_Run::get( (int) $run_id );
		if ( is_array( $run ) && self::piece( $run ) ) {
			return self::go_on_piece( (int) $run_id );
		}
		$time    = AB_MCP_Sync_Resources::time_for_call();
		$started = AB_MCP_Sync_Engine::now();
		$next    = static fn() => AB_MCP_Sync_Revert::call(
			array(
				'action' => 'next',
				'run_id' => (int) $run_id,
			)
		);
		$steps   = static function () use ( $run, $next, $time, $started ) {
			for ( $i = 0; $i < self::NEXT_CALLS && ( 0 === $i || self::carries_step( $time, $started ) ); $i++ ) {
				$answer = self::as_owner( $run, $next );
				if ( is_wp_error( $answer ) || in_array( (string) $answer['state'], AB_MCP_Sync_Schema::CLOSED, true ) ) {
					break;
				}
			}
			return $answer;
		};
		$answer  = AB_MCP_Sync_Attachment_Writer::asked_once( null, is_array( $run ) ? (array) ( $run['plan']['reverts'] ?? array() ) : array(), $steps )[0];
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		if ( ! is_array( $answer ) || ! in_array( (string) $answer['state'], AB_MCP_Sync_Schema::CLOSED, true ) ) {
			/* translators: %d: run number. */
			return sprintf( __( 'The way back (run %d) goes on: it is not closed yet. Go on with it in the list below.', 'alphabridge-mcp' ), (int) $run_id );
		}
		$rests = isset( $answer['rests'] ) && is_array( $answer['rests'] ) ? count( $answer['rests'] ) : 0;
		if ( 'closed_reverted' === $answer['state'] ) {
			return self::trashed( (int) $run_id )
				/* translators: %d: run number of the way back. */
				? sprintf( __( 'Taken back (run %d of the way back): the pair is as it was before the run, and the post or page the run made is in the trash of this site. Restore it from there in wp-admin where it should stay (WordPress brings it back as a draft).', 'alphabridge-mcp' ), (int) $run_id )
				/* translators: %d: run number of the way back. */
				: sprintf( __( 'Taken back (run %d of the way back): the pair is as it was before the run.', 'alphabridge-mcp' ), (int) $run_id );
		}
		$closed = AB_MCP_Sync_Run::get( (int) $run_id );
		$steps  = AB_MCP_Sync_Run::steps( (int) $run_id );
		$copy   = is_array( $steps ) && in_array( 'copy', array_column( array_column( $steps, 'result' ), 'for' ), true );
		foreach ( $copy ? array_map( 'intval', (array) ( $run['plan']['reverts'] ?? array() ) ) : array() as $id ) {
			// Where another new image stays for another reason, the step of each says it.
			$made = AB_MCP_Sync_Run::get( $id );
			$copy = $copy && is_array( $made ) && empty( self::result( $made )['beside'] );
		}
		$open   = is_array( $closed ) ? trim( AB_MCP_Sync_Engine::closed_note( $closed, true ) . ' ' . AB_MCP_Sync_Engine::left_out_note( $closed ) . ( $copy ? ' ' . AB_MCP_Sync_Out::stays_copy() : '' ) ) : '';
		if ( $rests > 0 ) {
			/* translators: 1: run number of the way back, 2: objects left as a rest. */
			return sprintf( _n( 'The way back (run %1$d) is closed with findings: %2$d object the run made stays as a rest; remove it by hand in wp-admin where it should go. Its steps below say what was left and why.', 'The way back (run %1$d) is closed with findings: %2$d objects the run made stay as a rest; remove them by hand in wp-admin where they should go. Its steps below say what was left and why.', $rests, 'alphabridge-mcp' ), (int) $run_id, $rests ) . ( '' === $open ? '' : ' ' . $open );
		}
		if ( '' !== $open ) {
			/* translators: %d: run number of the way back. The sentence on the steps it left out follows. */
			return sprintf( __( 'The way back (run %d) is closed with findings. Its steps below say what was left and why.', 'alphabridge-mcp' ), (int) $run_id ) . ' ' . $open;
		}
		/* translators: %d: run number of the way back. */
		return sprintf( __( 'The way back (run %d) is closed with findings: a part changed here since the run wrote it, or did not read back, was left with its value before. Its steps below say what was left and why.', 'alphabridge-mcp' ), (int) $run_id );
	}

	/**
	 * Go on with the takeover of one piece of this person: action=next of
	 * wp_site_push with the switch of the person open (the run, its report
	 * and packages belong to the connection person), at most NEXT_CALLS
	 * calls, a further one only while the time of this request carries a
	 * step (carries_step()). Not closed: it goes on, with the way. Closed:
	 * what it did (piece_said()).
	 *
	 * @param int $run_id The run.
	 * @return string|WP_Error
	 */
	private static function go_on_piece( $run_id ) {
		$time    = AB_MCP_Sync_Resources::time_for_call();
		$started = AB_MCP_Sync_Engine::now();
		$answer  = null;
		for ( $i = 0; $i < self::NEXT_CALLS && ( 0 === $i || self::carries_step( $time, $started ) ); $i++ ) {
			$answer = AB_MCP_Staging_Gate::as_person(
				static function () use ( $run_id ) {
					return AB_MCP_Sync_Push::call(
						array(
							'action' => 'next',
							'run_id' => (int) $run_id,
						)
					);
				}
			);
			if ( is_wp_error( $answer ) ) {
				return $answer;
			}
			if ( in_array( (string) $answer['state'], AB_MCP_Sync_Schema::CLOSED, true ) ) {
				break;
			}
		}
		$run = AB_MCP_Sync_Run::get( (int) $run_id );
		if ( ! is_array( $run ) ) {
			return is_wp_error( $run ) ? $run : AB_MCP_Sync_Run::unknown( (int) $run_id );
		}
		if ( ! in_array( (string) $run['state'], AB_MCP_Sync_Schema::CLOSED, true ) ) {
			$steps  = AB_MCP_Sync_Run::steps( (int) $run_id );
			$steps  = is_array( $steps ) ? $steps : array();
			/* translators: 1: run number, 2: steps done, 3: steps of the run. */
			return sprintf( __( 'The takeover (run %1$d) goes on: %2$d of %3$d steps are done. Go on with it in the list below («Go on»).', 'alphabridge-mcp' ), (int) $run_id, self::counts( $steps )['done'], count( $steps ) );
		}
		return self::piece_said( $run );
	}

	/**
	 * Whether the time of this request carries one more call of a step: the
	 * measure of AB_MCP_Sync_Engine (its limit, BUDGET where it has none or
	 * a greater one, less the time used, still holds MIN_TIME, the most one
	 * step that writes needs, and FILE_RESERVE).
	 *
	 * @param array $time    AB_MCP_Sync_Resources::time_for_call().
	 * @param float $started When the request began to go on.
	 * @return bool
	 */
	private static function carries_step( array $time, $started ) {
		$limit = (int) $time['limit'] > 0 ? min( (int) $time['limit'], AB_MCP_Sync_Engine::BUDGET ) : AB_MCP_Sync_Engine::BUDGET;
		return $limit - ( AB_MCP_Sync_Engine::now() - $started ) >= AB_MCP_Sync_Resources::MIN_TIME + AB_MCP_Sync_Engine::FILE_RESERVE;
	}

	/**
	 * What a closed takeover of one piece did: done (the piece on this
	 * site), or closed otherwise with what its steps wrote staying; then
	 * what its steps left out (result left_out of each write step: the
	 * target of the staging site, its place, its case) and what this site
	 * keeps at that place.
	 *
	 * @param array $run The run as closed.
	 * @return string
	 */
	private static function piece_said( array $run ) {
		$id    = (int) $run['run_id'];
		$steps = AB_MCP_Sync_Run::steps( $id );
		$steps = is_array( $steps ) ? $steps : array();
		$said  = AB_MCP_Transfer_Held::done( $run, $steps )
			/* translators: %d: run number. */
			? sprintf( __( 'The takeover (run %d) is done: the piece is on this site.', 'alphabridge-mcp' ), $id )
			/* translators: 1: run number, 2: its state, as the tools name it (closed_aborted, closed_findings). */
			: sprintf( __( 'The takeover (run %1$d) is closed (%2$s): what its steps wrote stays as written. Its steps below say what was done and why.', 'alphabridge-mcp' ), $id, (string) $run['state'] );
		$left  = array();
		$said .= self::went_with( $run, $steps );
		foreach ( $steps as $step ) {
			$outs = 'write' === $step['op'] && is_array( $step['result'] ) && is_array( $step['result']['left_out'] ?? null ) ? $step['result']['left_out'] : array();
			foreach ( $outs as $out ) {
				$kept   = array_map( 'intval', (array) ( $out['kept'] ?? array() ) );
				$left[] = sprintf(
					/* translators: 1: the kind of the target left out (term, attachment, page), 2: its id on the staging site, 3: the place (term:category, meta:_thumbnail_id), 4: its case of the table, 5: what this site keeps there (kind and ids), or «nothing». */
					__( '%1$s %2$d of the staging site at %3$s (case %4$s), this site keeps %5$s there', 'alphabridge-mcp' ),
					(string) ( $out['kind'] ?? $out['space'] ),
					(int) $out['id'],
					(string) $out['at'],
					(string) $out['case'],
					array() === $kept ? __( 'nothing', 'alphabridge-mcp' ) : $out['space'] . ' ' . implode( ', ', $kept )
				);
			}
		}
		if ( array() === $left ) {
			return $said;
		}
		/* translators: %s: what the steps left out, separated by semicolons. */
		return $said . ' ' . sprintf( __( 'Left out, as the page showed: %s. It stays out until a piece of its own takes it over; its pair and the next report name it.', 'alphabridge-mcp' ), implode( '; ', $left ) );
	}

	/**
	 * What a closed takeover of one piece made new on this site besides the
	 * piece (what went with it: each step write done that created its
	 * object, of another entry than the piece), by name, in the order of the
	 * steps; '' where none.
	 *
	 * @param array   $run   The run as closed.
	 * @param array[] $steps Its steps (AB_MCP_Sync_Run::steps()).
	 * @return string
	 */
	private static function went_with( array $run, array $steps ) {
		$objects = array();
		foreach ( (array) ( $run['plan']['objects'] ?? array() ) as $object ) {
			if ( is_array( $object ) && isset( $object['seq'] ) ) {
				$objects[ (int) $object['seq'] ] = $object;
			}
		}
		$piece = (int) ( $run['plan']['selection']['single_item'] ?? 0 );
		$names = array();
		foreach ( $steps as $step ) {
			$object = $objects[ (int) ( $step['seq'] ?? 0 ) ] ?? null;
			if ( null === $object || 'write' !== ( $step['op'] ?? null ) || 'done' !== ( $step['state'] ?? null ) || true !== ( is_array( $step['result'] ?? null ) ? ( $step['result']['created'] ?? null ) : null ) || $piece === (int) ( $object['n'] ?? 0 ) ) {
				continue;
			}
			$type     = '' !== (string) ( $object['subtype'] ?? '' ) ? (string) $object['subtype'] : (string) $object['kind'];
			$identity = is_array( $step['parts'] ?? null ) && is_array( $step['parts']['object']['identity'] ?? null ) ? $step['parts']['object']['identity'] : array();
			$identity = array() !== $identity ? $identity : self::identity_here( (string) $object['kind'], (int) ( $step['result']['live_ref'] ?? 0 ) );
			$name     = AB_MCP_Sync_Single::label( $type, $identity );
			$names[]  = null !== $name ? $name : (string) $object['kind'] . ' ' . (string) $object['staging_ref'];
		}
		if ( array() === $names ) {
			return '';
		}
		return ' ' . ( AB_MCP_Transfer_Held::done( $run, $steps )
			/* translators: %s: the objects made new on this site with the piece, by name (attachment 2026/10/bild.jpg, category news), separated by commas. */
			? sprintf( __( 'Taken over with it, new on this site: %s.', 'alphabridge-mcp' ), implode( ', ', $names ) )
			/* translators: %s: the objects made on this site with the piece, by name (attachment 2026/10/bild.jpg, category news), separated by commas. */
			: sprintf( __( 'Made on this site with the piece before the run closed: %s; they stay there with their pairs. Make a new report (wp_site_diff) and take the piece over again.', 'alphabridge-mcp' ), implode( ', ', $names ) ) );
	}

	/**
	 * The name of an object a step created here, as the report names its
	 * object (the file of an image, the slug of a term, the name of a post),
	 * read from this site: the journal of a step create keeps no identity.
	 *
	 * @param string $kind Its kind.
	 * @param int    $id   Its number here.
	 * @return array
	 */
	private static function identity_here( $kind, $id ) {
		if ( $id < 1 ) {
			return array();
		}
		if ( 'attachment' === $kind ) {
			return array( 'file' => (string) get_post_meta( $id, '_wp_attached_file', true ) );
		}
		if ( 'post' === $kind ) {
			$post = get_post( $id );
			return $post instanceof WP_Post ? array( 'post_name' => (string) $post->post_name ) : array();
		}
		if ( 'term' === $kind ) {
			$term = get_term( $id );
			return $term instanceof WP_Term ? array( 'slug' => (string) $term->slug ) : array();
		}
		return array();
	}

	/**
	 * Discard a pair of the source of the confirmed key, through the tool's
	 * discard (AB_MCP_Sync_Pairs_Tool::discard_as_shown()): one plan on the
	 * state the page showed (the snapshot of the pair, as a token binds it),
	 * deleted conditionally under the lock of the write boundary.
	 *
	 * @param int    $pair_id Pair.
	 * @param string $state   The state the page showed.
	 * @return string|WP_Error
	 */
	public static function discard( $pair_id, $state ) {
		self::load();
		// Kept apart from now on (W3 of «Paaren»): the fetching gives these
		// two objects no pair again; taken out again where the discard fails.
		$pair = AB_MCP_Sync_Pairs::get( (int) $pair_id );
		$key  = is_array( $pair ) ? AB_MCP_Sync_Pickup::apart_key( $pair['source_id'], $pair['kind'], $pair['staging_ref'], $pair['live_ref'] ) : null;
		$kept = array_values( array_map( 'strval', (array) get_option( AB_MCP_Sync_Pickup::OPTION_APART, array() ) ) );
		if ( null !== $key && ! in_array( $key, $kept, true ) ) {
			update_option( AB_MCP_Sync_Pickup::OPTION_APART, array_slice( array_merge( $kept, array( $key ) ), -AB_MCP_Sync_Pickup::APART_MAX ), false );
		}
		$done = AB_MCP_Sync_Pairs_Tool::discard_as_shown(
			array(
				'action'   => 'discard',
				'pair_ids' => array( (int) $pair_id ),
			),
			$state
		);
		if ( is_wp_error( $done ) ) {
			if ( null !== $key && ! in_array( $key, $kept, true ) ) {
				update_option( AB_MCP_Sync_Pickup::OPTION_APART, array_values( array_diff( array_map( 'strval', (array) get_option( AB_MCP_Sync_Pickup::OPTION_APART, array() ) ), array( $key ) ) ), false );
			}
			return $done;
		}
		/* translators: %d: pair. */
		return sprintf( __( 'Pair %d is discarded: its objects stay as they are on both sites, each without a pair from now on.', 'alphabridge-mcp' ), (int) $pair_id );
	}

	/* ---------------------------------------------------------- outcome */

	/**
	 * Keep the outcome of a form for the page of this user.
	 *
	 * @param string|WP_Error $outcome Outcome.
	 * @param bool            $top     Whether it stands on top of the page (AB_MCP_Admin::handle_staging_code()), in a row of its own.
	 * @param int             $restore A post it says is in the trash now, whose button to bring it back stands beside it; 0 for none.
	 * @return void
	 */
	public static function keep_outcome( $outcome, $top = false, $restore = 0 ) {
		// What stands behind «Technical details» (AB_MCP_Put_Live_Plugin).
		$cause = is_wp_error( $outcome ) ? (string) ( ( (array) $outcome->get_error_data() )['cause'] ?? '' ) : '';
		set_transient(
			self::OUTCOME . ( $top ? 'top_' : '' ) . (int) get_current_user_id(),
			array(
				'ok'   => ! is_wp_error( $outcome ),
				'text' => is_wp_error( $outcome ) ? $outcome->get_error_message() : (string) $outcome,
				// The code of a refusal, so the form of the fetching knows its case (H1, the order after R4 (3)).
				'code' => is_wp_error( $outcome ) ? (string) $outcome->get_error_code() : '',
			) + ( '' === $cause ? array() : array( 'cause' => $cause ) ) + ( (int) $restore > 0 ? array( 'restore' => (int) $restore ) : array() ),
			self::OUTCOME_TTL
		);
	}

	/**
	 * The outcome kept for this user, once, with the code of a refusal ('' for
	 * none); a refusal on top of the page stays for the page that loads
	 * itself anew, until its row ends.
	 *
	 * @param bool $top See keep_outcome().
	 * @return array{ok:bool,text:string,code:string,cause?:string,restore?:int}|null
	 */
	public static function take_outcome( $top = false ) {
		$key  = self::OUTCOME . ( $top ? 'top_' : '' ) . (int) get_current_user_id();
		$kept = get_transient( $key );
		if ( ! is_array( $kept ) || ! isset( $kept['text'] ) ) {
			return null;
		}
		if ( ! $top || ! empty( $kept['ok'] ) ) {
			delete_transient( $key );
		}
		return array(
			'ok'   => ! empty( $kept['ok'] ),
			'text' => (string) $kept['text'],
			'code' => (string) ( $kept['code'] ?? '' ),
		) + ( isset( $kept['cause'] ) ? array( 'cause' => (string) $kept['cause'] ) : array() ) + ( isset( $kept['restore'] ) ? array( 'restore' => (int) $kept['restore'] ) : array() );
	}

	/* ---------------------------------------------------------- helpers */

	/**
	 * Steps by state.
	 *
	 * @param array[] $steps Steps.
	 * @return array<string,int>
	 */
	private static function counts( array $steps ) {
		$counts = array_fill_keys( AB_MCP_Sync_Run::STEP_STATES, 0 );
		foreach ( $steps as $step ) {
			$counts[ $step['state'] ] = ( $counts[ $step['state'] ] ?? 0 ) + 1;
		}
		return $counts;
	}

	/**
	 * @param int $at Seconds.
	 * @return string UTC, or '' for none.
	 */
	private static function iso( $at ) {
		return $at > 0 ? gmdate( 'Y-m-d\TH:i:s\Z', (int) $at ) : '';
	}
}
