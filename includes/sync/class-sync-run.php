<?php
/**
 * The runs of the takeover and their steps (Z8, decisions 3, 15, 16, 18
 * and 20 of the plan of 01.11.2026; branch 8): the rows of the tables runs
 * and steps of AB_MCP_Sync_Schema, read and written here and nowhere else.
 *
 * A RUN (runs): type push (wp_site_push) or revert (wp_site_revert for the
 * pairs of a closed run); the source, the key and the print of the pair it
 * was made under; the report_hash of the report and the plan_hash of the
 * confirmed plan (the replay of decision 15: a confirmed call that meets an
 * open run of the same plan, account and connection gets that run); who
 * owns it (user_id and connection: next, step, status and abort are for
 * the same account over the same connection only); its state; created,
 * updated, closed, heartbeat (written with each step), expires; budget
 * (what it booked); open_one, 1 while the run is not closed and NULL once
 * it is, under the unique key of the table, so that at most one run per
 * site is not closed (decision 15; create() refuses with the open run);
 * forward_closed_at, set only by a forward takeover that wrote every
 * planned write step (decision 20: a qualified close); keep_until, the
 * time the backups of a closed run are kept until by the retention
 * contract as it held when the run closed (decision 20, rules 3, 5 and 6;
 * AB_MCP_Sync_Schema::keep_until()); calls, the calls
 * since the run was made (status asked, steps, repeats; the record of M2 and
 * M8); plan, what the run writes (AB_MCP_Sync_Push::plan()).
 *
 * STATES: open; interrupted (a step begun by a request that ended before
 * it ended the step, settle(); decision 18: no next, no step, no new run on
 * the site; only a person closing it as checked, close_checked(), or
 * wp_site_revert, which leads the same run to reverting: its way back
 * begins, or goes on where it had begun); reverting (the way back of this
 * run runs, decision 15); closed_done, closed_findings, closed_aborted,
 * closed_checked, closed_reverted. Every change of state is a conditional
 * UPDATE on the state the caller read (set_state()), so two requests cannot
 * both move it.
 *
 * ONE LOCK PER CALL (decision 18; the decision of 07.11.2026 evening,
 * Variante A): every call that can change a run (next and step, abort, the
 * begin and the continuation of a way back, closing as checked, and what
 * closes a run on the way) runs under the lock of the write boundary
 * (AB_MCP_Change_Lock) from its first read of the run to its answer
 * (under_lock()), reads the run and its steps under it and decides only
 * then. No two such calls run at the same time, and no step is begun or
 * ended outside one. Another request holding the lock refuses the call as
 * busy before it reads or writes anything of the run. Before, each change
 * took the lock for itself (a write step, a step of the way back, the
 * abort, the begin of the way back), and GitHub Codex found a change of a
 * run outside it in three rounds (3, 4 and 6 on free#137).
 *
 * A STEP (steps): seq from 1; pair_id (null for a step that makes a new
 * object until it did); op (check, write, post, verify, revert); phase
 * (1, 5, 7, 8 of decision 16; 0 for a step of the way back); depends (the
 * seqs it needs done first); state planned, begun, done, skipped, failed,
 * restored, unclear; parts, the journal of the write boundary (decision 17:
 * what the step writes, each partial mutation with its hash before, its
 * target hash, the reference of its backup, its state and its hash read
 * back; written ahead of each mutation); pair_before, the snapshot of the
 * pair before the step (AB_MCP_Sync_Pairs::snapshot(); decision 10); result;
 * time.
 *
 * Messages are in gettext, in the language of the site as they arise (a
 * refusal, a note of the journal); each names the way. Codes, states,
 * kinds and the other values the tools name stay as they are, and no
 * translated text is compared, hashed or part of a print.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-sync-schema.php';
require_once __DIR__ . '/class-sync-pairs.php';
require_once __DIR__ . '/class-sync-canon.php';
require_once dirname( __DIR__ ) . '/class-staging-gate.php';
require_once dirname( __DIR__ ) . '/class-protected-store.php';
require_once dirname( __DIR__ ) . '/lifecycle/class-change-lock.php';
require_once __DIR__ . '/class-sync-guard.php';

/**
 * Class AB_MCP_Sync_Run
 */
final class AB_MCP_Sync_Run {

	/** The types of a run. */
	const TYPES = array( 'push', 'revert' );

	/** The states of a run that is not closed. */
	const OPEN_STATES = array( 'open', 'interrupted', 'reverting' );

	/** The states of a step. */
	const STEP_STATES = array( 'planned', 'begun', 'done', 'skipped', 'failed', 'unclear' );

	/**
	 * Bytes of values before (value_before of the parts left; the decision of
	 * 07.11.2026) one answer carries at most, the newest steps first; past
	 * it, a value is replaced by value_cut() (cap_values()).
	 */
	const ANSWER_VALUE_BYTES = 16384;

	/**
	 * What stands for a value before the answer has no room for, in the
	 * language of the site (a mark of the answer, never compared).
	 *
	 * @return string
	 */
	public static function value_cut() {
		return __( '(cut: an answer carries at most 16384 bytes of values before)', 'alphabridge-mcp' );
	}

	/** The operations of a step. */
	const OPS = array( 'check', 'write', 'post', 'verify', 'revert' );

	/** Bytes of the plan of a run at most, as stored. */
	const MAX_PLAN = 8388608;

	/** Bytes of the journal of a step at most, as stored. */
	const MAX_PARTS = 8388608;

	/**
	 * Steps a plan has at most, forward or a way back of its own (the
	 * entries a tool call takes, AB_MCP_Security): what create() takes.
	 */
	const MAX_STEPS = 2000;

	/**
	 * The frame of a forward run besides its objects: the check before the
	 * first write, the caches, the check of the run, and one spare
	 * (AB_MCP_Sync_Push::MAX_OBJECTS = MAX_STEPS - FRAME objects).
	 */
	const FRAME = 4;

	/**
	 * Steps a run holds at most once the way back of the same run is added
	 * (decision 15: one step per written object): the forward plan and as
	 * many steps again as it has objects, FRAME + 2 × (MAX_STEPS - FRAME),
	 * so that the way back of a full run always has room (Codex round 1 of
	 * branch 8, B5; round 2, N4: the forward plan keeps its MAX_STEPS). The
	 * steps of the way back are small (the step they take back, the outcome
	 * per part); the journals of the written steps weigh as before.
	 */
	const MAX_RUN_STEPS = 2 * self::MAX_STEPS - self::FRAME;

	/** The columns of runs that hold numbers. */
	const INT_COLUMNS = array( 'run_id', 'user_id', 'created', 'updated', 'closed', 'heartbeat', 'expires', 'open_one', 'forward_closed_at', 'keep_until', 'calls' );

	/** The clock: a callable returning seconds, null for time(). Set by tests only. */
	public static $clock = null;

	/**
	 * The steps this request began under the lock of its call (update_step()
	 * to begun while AB_MCP_Change_Lock is held): run id => seq => true. Its
	 * own call, which settle() never takes as interrupted; forgotten when the
	 * call gives the lock back (under_lock()).
	 *
	 * @var array<int,array<int,true>>
	 */
	private static $own = array();

	/**
	 * Whether a transaction of transaction() is open: from its START
	 * TRANSACTION until its COMMIT or ROLLBACK was sent (roll_back_left()).
	 *
	 * @var bool
	 */
	private static $open = false;

	/** @var string|null The token of a close as checked while it runs (closing(), bound()), null outside. */
	private static $token = null;

	/* -------------------------------------------------------------- read */

	/**
	 * One run by its id.
	 *
	 * @param int $run_id Run.
	 * @return array|null|WP_Error
	 */
	public static function get( $run_id ) {
		$ready = self::ready();
		if ( true !== $ready ) {
			return $ready;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name is ours.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM `' . AB_MCP_Sync_Schema::table( 'runs' ) . '` WHERE run_id = %d', (int) $run_id ), ARRAY_A );
		if ( '' !== (string) $wpdb->last_error ) {
			return self::db_error();
		}
		return is_array( $row ) ? self::decode( $row ) : null;
	}

	/**
	 * The run of this site that is not closed, or null.
	 *
	 * @return array|null|WP_Error
	 */
	public static function open_run() {
		$ready = self::ready();
		if ( true !== $ready ) {
			return $ready;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name is ours.
		$row = $wpdb->get_row( 'SELECT * FROM `' . AB_MCP_Sync_Schema::table( 'runs' ) . '` WHERE open_one = 1 LIMIT 1', ARRAY_A );
		if ( '' !== (string) $wpdb->last_error ) {
			return self::db_error();
		}
		return is_array( $row ) ? self::decode( $row ) : null;
	}

	/**
	 * The runs of this site, newest first, a page at a time.
	 *
	 * @param int $after The run_id the page before ended with (0: from the newest).
	 * @param int $limit At most.
	 * @return array{runs:array[],next:int|null}|WP_Error
	 */
	public static function page( $after = 0, $limit = 50 ) {
		$ready = self::ready();
		if ( true !== $ready ) {
			return $ready;
		}
		global $wpdb;
		$limit = max( 1, min( 200, (int) $limit ) );
		$where = $after > 0 ? $wpdb->prepare( ' WHERE run_id < %d', (int) $after ) : '';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name is ours; the values are prepared.
		$rows = $wpdb->get_results( 'SELECT * FROM `' . AB_MCP_Sync_Schema::table( 'runs' ) . '`' . $where . $wpdb->prepare( ' ORDER BY run_id DESC LIMIT %d', $limit + 1 ), ARRAY_A );
		if ( '' !== (string) $wpdb->last_error || ! is_array( $rows ) ) {
			return self::db_error();
		}
		$next = null;
		if ( count( $rows ) > $limit ) {
			$rows = array_slice( $rows, 0, $limit );
			$next = (int) $rows[ $limit - 1 ]['run_id'];
		}
		return array(
			'runs' => array_map( array( __CLASS__, 'decode' ), $rows ),
			'next' => $next,
		);
	}

	/**
	 * The runs of the way back that name a run (reverts in their plan): every
	 * run of the type revert made for the steps of that run once it was
	 * closed (decision 15), whatever its state. The plan of a further way
	 * back asks them, so that a step of the run goes back at most once
	 * (GitHub Codex round 1 of branch 8). Each is read through the one reader
	 * (wrote()): one whose plan does not read back is refused, never left
	 * out (skeptic E1b, B1). Only the runs made after it are asked: a run of
	 * the way back is made for a run that is closed, so its number is the
	 * greater, and one of an older run that does not read back stops no way
	 * back of this one (the steering 16.11. 21:43, F4 B).
	 *
	 * @param int $run_id The run that wrote.
	 * @return array[]|WP_Error
	 */
	public static function reverts_of( $run_id ) {
		$ready = self::ready();
		if ( true !== $ready ) {
			return $ready;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name is ours.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM `' . AB_MCP_Sync_Schema::table( 'runs' ) . "` WHERE type = 'revert' AND run_id > %d ORDER BY run_id ASC", (int) $run_id ), ARRAY_A );
		if ( '' !== (string) $wpdb->last_error || ! is_array( $rows ) ) {
			return self::db_error();
		}
		$out = array();
		foreach ( $rows as $row ) {
			$run  = self::decode( $row );
			$took = self::wrote( $run, null, false );
			if ( is_wp_error( $took ) ) {
				return $took;
			}
			if ( (int) $run_id === $took['run'] ) {
				$out[] = $run;
			}
		}
		return $out;
	}

	/**
	 * The steps of a run, by seq.
	 *
	 * @param int $run_id Run.
	 * @return array[]|WP_Error
	 */
	public static function steps( $run_id ) {
		$ready = self::ready();
		if ( true !== $ready ) {
			return $ready;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name is ours.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM `' . AB_MCP_Sync_Schema::table( 'steps' ) . '` WHERE run_id = %d ORDER BY seq ASC', (int) $run_id ), ARRAY_A );
		if ( '' !== (string) $wpdb->last_error || ! is_array( $rows ) ) {
			return self::db_error();
		}
		return array_map( array( __CLASS__, 'decode_step' ), $rows );
	}

	/**
	 * Some steps of several runs, in one reading (the list of the runs on the
	 * page «Staging»).
	 *
	 * @param array<int,int[]> $of The seqs of each run, by its id; none empty.
	 * @return array[]|WP_Error
	 */
	public static function steps_of( array $of ) {
		$ready = self::ready();
		if ( true !== $ready || array() === $of ) {
			return true === $ready ? array() : $ready;
		}
		$where = array();
		$ids   = array();
		foreach ( $of as $run_id => $seqs ) {
			$where[] = '( run_id = %d AND seq IN ( ' . implode( ', ', array_fill( 0, count( $seqs ), '%d' ) ) . ' ) )';
			$ids     = array_merge( $ids, array( (int) $run_id ), array_map( 'intval', array_values( $seqs ) ) );
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the table name is ours, the conditions hold placeholders only.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM `' . AB_MCP_Sync_Schema::table( 'steps' ) . '` WHERE ' . implode( ' OR ', $where ), $ids ), ARRAY_A );
		if ( '' !== (string) $wpdb->last_error || ! is_array( $rows ) ) {
			return self::db_error();
		}
		return array_map( array( __CLASS__, 'decode_step' ), $rows );
	}

	/**
	 * One step of a run.
	 *
	 * @param int $run_id Run.
	 * @param int $seq    Step.
	 * @return array|null|WP_Error
	 */
	public static function step( $run_id, $seq ) {
		$ready = self::ready();
		if ( true !== $ready ) {
			return $ready;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name is ours.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM `' . AB_MCP_Sync_Schema::table( 'steps' ) . '` WHERE run_id = %d AND seq = %d', (int) $run_id, (int) $seq ), ARRAY_A );
		if ( '' !== (string) $wpdb->last_error ) {
			return self::db_error();
		}
		return is_array( $row ) ? self::decode_step( $row ) : null;
	}

	/**
	 * The one reader of the records a way back rests on (the reader of the
	 * way back, belege/z5r-leser-zettel.md; skeptic E1b, B1): the run that
	 * wrote (for a run of the way back of its own, type revert, the one its
	 * plan names in reverts; else the run itself) and, for a step, the step
	 * it takes back (a step of the way back: the forward_seq its entry names,
	 * its forward_run that run or none; another step: its own). With $whole
	 * also the record: without a step that of the run that wrote (read where
	 * it is another run), with a step of the way back the step it names
	 * (null where there is none: missing is not unread, the caller decides);
	 * without $whole nothing is read from the database. What does not read
	 * back (records()), a plan that is none, a run of the way back that names
	 * no run (reverts[0] no whole number of 1 or more, as the clean-up reads
	 * its plan; or, read as the run that wrote, is one of the way back itself),
	 * an entry that names no step or another run: refused, never read as
	 * empty, as not taken back or as a run of the contents (fail closed, as
	 * AB_MCP_Sync_Engine::fresh()), a run with ab_mcp_sync_run_unread, a step
	 * with ab_mcp_sync_revert_unread. An error of the database, tables that
	 * are missing and a run that wrote that is gone are passed on.
	 *
	 * @param array      $run   The run, as read.
	 * @param array|null $step  A step of it, as read; null for the run alone.
	 * @param bool       $whole Whether the record is read too.
	 * @return array{run:int,seq:int|null,record:array|null}|WP_Error
	 */
	public static function wrote( array $run, $step = null, $whole = true ) {
		$back = 'revert' === $run['type'] ? ( $run['plan']['reverts'][0] ?? null ) : null;
		$id   = is_int( $back ) && $back > 0 ? $back : (int) $run['run_id'];
		$runs = array( $run );
		if ( $whole && null === $step && $id !== (int) $run['run_id'] ) {
			$runs[] = self::get( $id );
			if ( ! is_array( $runs[1] ) ) {
				return is_wp_error( $runs[1] ) ? $runs[1] : self::unknown( $id );
			}
		}
		foreach ( $runs as $i => $of ) {
			if ( isset( $of['unread'] ) || ! is_array( $of['plan'] ) || ( 'revert' === $of['type'] && ( $i > 0 || $id === (int) $of['run_id'] ) ) ) {
				/* translators: 1: run number, 2: the fields of its record that do not read back, as the tools name them (plan, budget, …), separated by commas. */
				return new WP_Error( 'ab_mcp_sync_run_unread', sprintf( __( 'The record of run %1$d (%2$s) does not read back as it was written, so nothing is decided on it: no way back that rests on it is planned, put back or closed as checked. That record is damaged. Check the objects of the run by hand in wp-admin; where it swapped a plugin or theme, put the old version back there with the version of before.', 'alphabridge-mcp' ), (int) $of['run_id'], implode( ', ', $of['unread'] ?? array( 'plan' ) ) ) );
			}
		}
		if ( null === $step ) {
			return array(
				'run'    => $id,
				'seq'    => null,
				'record' => $whole ? end( $runs ) : null,
			);
		}
		$what = 'revert' === $step['op'] && is_array( $step['parts'] ) ? $step['parts'] : array();
		$seq  = 'revert' === $step['op'] ? (int) ( $what['forward_seq'] ?? 0 ) : (int) $step['seq'];
		if ( isset( $step['unread'] ) || $seq < 1 || (int) ( $what['forward_run'] ?? $id ) !== $id ) {
			return self::step_unread( (int) $step['seq'], (int) $run['run_id'], $step['unread'] ?? array( 'parts' ) );
		}
		$read = $whole && 'revert' === $step['op'] ? self::step( $id, $seq ) : null;
		if ( is_wp_error( $read ) || isset( $read['unread'] ) ) {
			return is_wp_error( $read ) ? $read : self::step_unread( $seq, $id, $read['unread'] );
		}
		return array(
			'run'    => $id,
			'seq'    => $seq,
			'record' => $read,
		);
	}

	/**
	 * The refusal of the reader (wrote()) for a step whose record does not
	 * read back.
	 *
	 * @param int      $seq    Step.
	 * @param int      $run_id Its run.
	 * @param string[] $fields The fields that do not read back.
	 * @return WP_Error
	 */
	private static function step_unread( $seq, $run_id, array $fields ) {
		/* translators: 1: step number, 2: run number, 3: the fields of its record that do not read back, as the tools name them (parts, result, …), separated by commas. */
		return new WP_Error( 'ab_mcp_sync_revert_unread', sprintf( __( 'The record of step %1$d of run %2$d (%3$s) does not read back as it was written, so nothing is decided on it: no way back that rests on it is planned or put back. That record is damaged. Check its object by hand in wp-admin.', 'alphabridge-mcp' ), $seq, $run_id, implode( ', ', $fields ) ) );
	}

	/* ------------------------------------------------------------- write */

	/**
	 * Make a run with its steps, open. Refused while another run of this
	 * site is not closed (the unique key of open_one holds it also against
	 * a request in between): the answer names that run and the way; and
	 * while a fetching of the state of the staging site holds its lock.
	 *
	 * @param array   $run   type, source_id, key_id, pair_print, report_hash,
	 *                       plan_hash, user_id, connection, expires, budget
	 *                       (array), plan (array).
	 * @param array[] $steps Each: op, phase, depends (int[]), pair_id
	 *                       (int|null), parts (array|null), result (array|null).
	 * @return array|WP_Error The run as stored, with its steps.
	 */
	public static function create( array $run, array $steps ) {
		$ready = self::ready();
		if ( true !== $ready ) {
			return $ready;
		}
		foreach ( array( 'type', 'source_id', 'key_id', 'pair_print', 'report_hash', 'plan_hash', 'user_id', 'connection' ) as $field ) {
			if ( ! array_key_exists( $field, $run ) ) {
				/* translators: %s: the name of a field of the run, as the code names it (type, source_id, …). */
				return new WP_Error( 'ab_mcp_sync_run_invalid', sprintf( __( 'A run needs %s. Pass it.', 'alphabridge-mcp' ), $field ) );
			}
		}
		if ( ! in_array( $run['type'], self::TYPES, true ) ) {
			return new WP_Error( 'ab_mcp_sync_run_invalid', __( 'A run is of the type push or revert. Pass one of them.', 'alphabridge-mcp' ) );
		}
		if ( array() === $steps || count( $steps ) > self::MAX_STEPS ) {
			/* translators: %d: the most steps a run has. */
			return new WP_Error( 'ab_mcp_sync_run_invalid', sprintf( __( 'A run has 1 to %d steps. Choose fewer objects for one run.', 'alphabridge-mcp' ), self::MAX_STEPS ) );
		}
		$plan = self::encode_json( isset( $run['plan'] ) ? $run['plan'] : null, self::MAX_PLAN );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		$budget = self::encode_json( isset( $run['budget'] ) ? $run['budget'] : null, self::MAX_PLAN );
		if ( is_wp_error( $budget ) ) {
			return $budget;
		}
		$open = self::open_run();
		if ( is_wp_error( $open ) ) {
			return $open;
		}
		if ( null !== $open ) {
			return self::another_open( $open );
		}
		// A fetching that holds its lock replaces the report of its person at
		// its end: no run begins beside it (H1, the order after R4 (2)). Only
		// a refusal; it frees nothing. The decision of a person holds that lock
		// itself and begins its run under it (AB_MCP_Sync_Pickup::idle_for()).
		if ( class_exists( 'AB_MCP_Sync_Order' ) && class_exists( 'AB_MCP_Sync_Pickup' ) && AB_MCP_Sync_Pickup::fetching() ) {
			return new WP_Error( 'ab_mcp_sync_pickup_lock', __( 'The state of the staging site is being fetched on this site right now, so nothing was begun and nothing was written. Wait until the fetching is done, then try again.', 'alphabridge-mcp' ) );
		}
		// This site has a run from here on: the filters of the takeover lock
		// are hooked on its requests, before the first boundary can begin
		// (AB_MCP_Sync_Guard::arm(); N3).
		AB_MCP_Sync_Guard::mark();
		global $wpdb;
		$now = self::now();
		if ( null === $now ) {
			return self::clock_unknown();
		}
		$row = array(
			'type'              => (string) $run['type'],
			'source_id'         => (string) $run['source_id'],
			'key_id'            => (string) $run['key_id'],
			'pair_print'        => (string) $run['pair_print'],
			'report_hash'       => (string) $run['report_hash'],
			'plan_hash'         => (string) $run['plan_hash'],
			'user_id'           => (int) $run['user_id'],
			'connection'        => (string) $run['connection'],
			'state'             => 'open',
			'created'           => $now,
			'updated'           => $now,
			'closed'            => 0,
			'heartbeat'         => $now,
			'expires'           => isset( $run['expires'] ) ? (int) $run['expires'] : 0,
			'budget'            => $budget,
			'open_one'          => 1,
			'forward_closed_at' => 0,
			'keep_until'        => 0,
			'calls'             => 1,
			'plan'              => $plan,
		);
		$formats = array();
		foreach ( array_keys( $row ) as $column ) {
			$formats[] = in_array( $column, self::INT_COLUMNS, true ) ? '%d' : '%s';
		}
		// The run and every one of its steps in one transaction: a run is
		// there with all its steps or not at all (a step that cannot be
		// stored, a request that ends between two inserts; GitHub Codex round
		// 2 of branch 8, P1: a run of the way back with a part of its steps
		// would close as reverted).
		$run_id = self::transaction(
			static function () use ( $row, $formats, $steps ) {
				global $wpdb;
				$suppress = $wpdb->suppress_errors( true );
				$inserted = $wpdb->insert( AB_MCP_Sync_Schema::table( 'runs' ), $row, $formats );
				$wpdb->suppress_errors( $suppress );
				if ( false === $inserted ) {
					// A run another request made in between: the unique key refused it.
					$open = self::open_run();
					if ( is_array( $open ) ) {
						return self::another_open( $open );
					}
					return self::db_error();
				}
				$run_id = (int) $wpdb->insert_id;
				$seq    = 0;
				foreach ( $steps as $step ) {
					++$seq;
					$made = self::insert_step( $run_id, $seq, $step );
					if ( is_wp_error( $made ) ) {
						return $made;
					}
				}
				return $run_id;
			}
		);
		if ( is_wp_error( $run_id ) ) {
			return $run_id;
		}
		$made = self::get( $run_id );
		if ( is_array( $made ) ) {
			$made['steps'] = self::steps( $run_id );
		}
		return $made;
	}

	/**
	 * Add steps to a run that is not closed (the way back of the same run,
	 * decision 15), after its last step.
	 *
	 * @param int     $run_id Run.
	 * @param array[] $steps  As create() takes them.
	 * @return int|WP_Error The seq of the first step added.
	 */
	public static function append_steps( $run_id, array $steps ) {
		$have = self::steps( $run_id );
		if ( is_wp_error( $have ) ) {
			return $have;
		}
		if ( ! self::has_room( count( $have ), count( $steps ) ) ) {
			/* translators: %d: the most steps a run has with its way back. */
			return new WP_Error( 'ab_mcp_sync_run_invalid', sprintf( __( 'A run has at most %d steps with its way back. Choose fewer pairs for one way back.', 'alphabridge-mcp' ), self::MAX_RUN_STEPS ) );
		}
		$seq   = array() === $have ? 0 : (int) end( $have )['seq'];
		$first = $seq + 1;
		foreach ( $steps as $step ) {
			++$seq;
			$made = self::insert_step( (int) $run_id, $seq, $step );
			if ( is_wp_error( $made ) ) {
				return $made;
			}
		}
		return $first;
	}

	/**
	 * Writes of a run and its steps in one transaction of the database:
	 * committed when $fn returns anything but a WP_Error, rolled back
	 * otherwise, on an exception and, by the database itself, when the
	 * request ends before the commit. A run is made with all its steps or
	 * not at all (create()), and the way back of a run that is not closed
	 * moves the run to reverting, settles its forward steps and stores every
	 * step of the way back, or changes nothing (AB_MCP_Sync_Revert::begin();
	 * GitHub Codex round 2 of branch 8, P1: before, an insert that failed or
	 * a request that ended between the inserts left the run reverting with a
	 * part of its plan of the way back, and close_revert() reported it
	 * reverted). Only on tables whose engine keeps transactions (InnoDB);
	 * another one refuses with the way before anything is written, as
	 * AB_MCP_Sync_Pairs::transaction() does for the pairs. Open from its
	 * START TRANSACTION until its COMMIT or ROLLBACK was sent ($open), so that
	 * a request that ends within it has it rolled back before the lock is
	 * given back at its shutdown (roll_back_left()).
	 *
	 * @param callable $fn function(): mixed|WP_Error.
	 * @return mixed|WP_Error What $fn returned.
	 */
	public static function transaction( callable $fn ) {
		$ready = self::ready();
		if ( true !== $ready ) {
			return $ready;
		}
		global $wpdb;
		$tables  = array( AB_MCP_Sync_Schema::table( 'runs' ), AB_MCP_Sync_Schema::table( 'steps' ) );
		$engines = $wpdb->get_results( $wpdb->prepare( 'SELECT TABLE_NAME AS name, ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ( %s, %s )', $tables[0], $tables[1] ), ARRAY_A );
		if ( '' !== (string) $wpdb->last_error ) {
			return self::db_error();
		}
		$by = array();
		foreach ( is_array( $engines ) ? $engines : array() as $one ) {
			$by[ (string) $one['name'] ] = (string) $one['engine'];
		}
		foreach ( $tables as $table ) {
			if ( ! isset( $by[ $table ] ) || 0 !== strcasecmp( $by[ $table ], 'InnoDB' ) ) {
				return new WP_Error(
					'ab_mcp_sync_run_engine',
					/* translators: 1: name of a database table, 2: its storage engine (MyISAM, …, or unknown). */
					sprintf( __( 'The table %1$s of the runs of the takeover is stored with the engine %2$s, which keeps no transactions, so nothing of the run is changed: a run is made with all its steps or not at all, and a way back begins with all of its steps or not at all. First make a backup of the database. Once the table is stored with InnoDB (ALTER TABLE %1$s ENGINE=InnoDB), call again.', 'alphabridge-mcp' ), $table, isset( $by[ $table ] ) ? $by[ $table ] : 'unknown' ),
					array( 'engine' => isset( $by[ $table ] ) ? $by[ $table ] : null )
				);
			}
		}
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return self::db_error();
		}
		self::$open = true;
		try {
			$result = call_user_func( $fn );
		} catch ( Throwable $e ) {
			$wpdb->query( 'ROLLBACK' );
			self::$open = false;
			throw $e;
		}
		if ( is_wp_error( $result ) ) {
			$wpdb->query( 'ROLLBACK' );
			self::$open = false;
			return $result;
		}
		if ( false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' );
			self::$open = false;
			return self::db_error();
		}
		self::$open = false;
		return $result;
	}

	/**
	 * Roll back a transaction of transaction() that the request leaves open:
	 * it ended within it (an exit or a fatal error of PHP skips its end).
	 * Called by AB_MCP_Change_Lock::release_all() before it gives the lock
	 * back at the shutdown: the end of the connection would take the
	 * transaction back too, but only after that release, and the DELETE of
	 * the lock's row sent within the transaction with it, so the row would
	 * hold every change until it is taken over after TIMEOUT (f of weg5: an
	 * abort within the close as checked). Sends nothing where none is open.
	 *
	 * @return void
	 */
	public static function roll_back_left() {
		if ( ! self::$open ) {
			return;
		}
		self::$open = false;
		global $wpdb;
		$wpdb->query( 'ROLLBACK' );
	}

	/**
	 * Whether a run with $have steps takes $add more within MAX_RUN_STEPS
	 * (the way back of the same run). Asked before the way back changes the
	 * state of the run (AB_MCP_Sync_Revert::plan()), so that it never fails
	 * at this limit once the run is reverting (Codex round 1 of branch 8,
	 * B5); a run of wp_site_push always has the room (N4).
	 *
	 * @param int $have Steps the run has.
	 * @param int $add  Steps to add.
	 * @return bool
	 */
	public static function has_room( $have, $add ) {
		return (int) $have + (int) $add <= self::MAX_RUN_STEPS;
	}

	/**
	 * Move a run from one state to another, only while it is in the state
	 * the caller read (or one of them). A closed state frees open_one and
	 * sets closed; a qualified close sets forward_closed_at (decision 20)
	 * and every close stores keep_until, the time its backups are kept
	 * until by the retention contract as it holds now (rules 3, 5 and 6:
	 * the period a close gets stays with it when the edition changes).
	 *
	 * @param int             $run_id    Run.
	 * @param string|string[] $from      The state read.
	 * @param string          $to        The new state.
	 * @param bool            $qualified Whether the close is a qualified one (forward, every write step written).
	 * @param bool            $own_row   Write only where the row of the lock is this request's own in the same
	 *                                   command (Z6, own_clause()).
	 * @return true|WP_Error ab_mcp_sync_run_changed where another request moved it first; with $own_row,
	 *                       lock_lost() where the row was not the own, the error of the reading of the run
	 *                       after 0 rows.
	 */
	public static function set_state( $run_id, $from, $to, $qualified = false, $own_row = false ) {
		$ready = self::ready();
		if ( true !== $ready ) {
			return $ready;
		}
		if ( ! in_array( $to, array_merge( self::OPEN_STATES, AB_MCP_Sync_Schema::CLOSED ), true ) ) {
			/* translators: %s: a state, as the code names it. */
			return new WP_Error( 'ab_mcp_sync_run_invalid', sprintf( __( 'A run has no state %s. Use one of the states of AB_MCP_Sync_Run.', 'alphabridge-mcp' ), (string) $to ) );
		}
		global $wpdb;
		// A clock that gives no time (now() null, a seam of the tests) writes
		// no time: a close stores keep_until 0, the mark that keeps its
		// backups, and no qualified close (Behebung 4, B2/B3).
		$now = self::now();
		$set = array( 'state' => $to );
		if ( null !== $now ) {
			$set['updated'] = $now;
		}
		if ( in_array( $to, AB_MCP_Sync_Schema::CLOSED, true ) ) {
			if ( null !== $now ) {
				$set['closed'] = $now;
			}
			// The qualification in the form of its row (period.qualified;
			// Behebung 5, B3): one not known stores no period (0) and no
			// qualified close.
			$qualified         = AB_MCP_Store_Inputs::read( 'period.qualified', $qualified );
			$set['open_one']   = null;
			$set['keep_until'] = AB_MCP_Sync_Schema::keep_until( $now, $qualified, AB_MCP_Protected_Store::backup_days() );
			if ( true === $qualified && null !== $now ) {
				$set['forward_closed_at'] = $now;
			}
		}
		$states = (array) $from;
		$where  = implode( ', ', array_fill( 0, count( $states ), '%s' ) );
		$sets   = array();
		foreach ( $set as $column => $value ) {
			$sets[] = null === $value ? "`$column` = NULL" : ( is_int( $value ) ? $wpdb->prepare( "`$column` = %d", $value ) : $wpdb->prepare( "`$column` = %s", $value ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the column names are ours.
		}
		// Asked for the own row (Z6): the condition of the lock in the WHERE
		// of the same command, after the prepared part; without a row of its
		// own nothing is written.
		$clause = $own_row ? self::own_clause() : '';
		if ( null === $clause ) {
			return self::lock_lost( $run_id );
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table and columns are ours; the values are prepared.
		$done = $wpdb->query( $wpdb->prepare( 'UPDATE `' . AB_MCP_Sync_Schema::table( 'runs' ) . '` SET ' . implode( ', ', $sets ) . " WHERE run_id = %d AND state IN ( $where )", array_merge( array( (int) $run_id ), $states ) ) . $clause . self::bound() );
		if ( false === $done || '' !== (string) $wpdb->last_error ) {
			$refused = self::db_error();
			// Asked for the own row: where the row of the lock is not this
			// call's own now, that is the answer (e1 of weg5). MariaDB from
			// 11.6.2 on (innodb_snapshot_isolation) refuses the command whose
			// condition reads, under its lock, a row of the lock that another
			// request replaced since this call's transaction first read
			// (ER_CHECKREAD), and takes the transaction back; MySQL reads the
			// row as it is and writes nothing (0 rows, below).
			return $own_row && self::not_own() ? self::lock_lost( $run_id ) : $refused;
		}
		if ( 1 !== (int) $done ) {
			$now_run = self::get( (int) $run_id );
			// Asked for the own row: a reading the database refuses says its
			// error (B3), and a run still in a state read that was to move was
			// not written because the row was not the own (Falle 1).
			if ( $own_row && is_wp_error( $now_run ) ) {
				return $now_run;
			}
			if ( $own_row && is_array( $now_run ) && in_array( (string) $now_run['state'], $states, true ) && (string) $to !== (string) $now_run['state'] ) {
				return self::lock_lost( $run_id );
			}
			/* translators: 1: run number, 2: the states this call read it in, as the tools name them, separated by commas, 3: its state now (or gone). */
			return new WP_Error( 'ab_mcp_sync_run_changed', sprintf( __( 'The run %1$d is no longer in the state this call read it in (%2$s; it is %3$s now): another call moved it in between. Ask for its status (wp_site_push action=status) and go on from there.', 'alphabridge-mcp' ), (int) $run_id, implode( ', ', $states ), is_array( $now_run ) ? $now_run['state'] : 'gone' ) );
		}
		return true;
	}

	/**
	 * Note a sign of life of the run (its heartbeat), and count a call where
	 * asked (the record of M2 and M8: calls since the run was made).
	 *
	 * @param int  $run_id Run.
	 * @param bool $call   Whether to count a call.
	 * @return void
	 */
	public static function touch( $run_id, $call = false ) {
		if ( true !== self::ready() ) {
			return;
		}
		global $wpdb;
		$now = self::now();
		if ( null === $now ) {
			return;
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name is ours.
		$wpdb->query( $wpdb->prepare( 'UPDATE `' . AB_MCP_Sync_Schema::table( 'runs' ) . '` SET heartbeat = %d, updated = %d' . ( $call ? ', calls = calls + 1' : '' ) . ' WHERE run_id = %d', $now, $now, (int) $run_id ) );
	}

	/**
	 * Write the budget of a run (what it booked).
	 *
	 * @param int   $run_id Run.
	 * @param array $budget Budget.
	 * @return true|WP_Error
	 */
	public static function set_budget( $run_id, array $budget ) {
		$ready = self::ready();
		if ( true !== $ready ) {
			return $ready;
		}
		$json = self::encode_json( $budget, self::MAX_PLAN );
		if ( is_wp_error( $json ) ) {
			return $json;
		}
		global $wpdb;
		$now = self::now();
		if ( null === $now ) {
			return self::clock_unknown();
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name is ours.
		$done = $wpdb->query( $wpdb->prepare( 'UPDATE `' . AB_MCP_Sync_Schema::table( 'runs' ) . '` SET budget = %s, updated = %d WHERE run_id = %d', $json, $now, (int) $run_id ) );
		return false === $done || '' !== (string) $wpdb->last_error ? self::db_error() : true;
	}

	/**
	 * Write the plan of a run. Only the way back of the same run does, as it
	 * begins (AB_MCP_Sync_Revert::begin_same_run(), in the transaction that
	 * moves the run to reverting): the plan of the run as read under the
	 * lock, with the steps the way back leaves out (left_out), as a run of
	 * the way back keeps them in its own plan (T4-9; H1 of the Codex round
	 * on part 4.1 of branch 4 of the move). The time of the change is the
	 * one set_state() wrote in the same transaction.
	 *
	 * @param int   $run_id Run.
	 * @param array $plan   The whole plan.
	 * @return true|WP_Error
	 */
	public static function set_plan( $run_id, array $plan ) {
		$ready = self::ready();
		if ( true !== $ready ) {
			return $ready;
		}
		$json = self::encode_json( $plan, self::MAX_PLAN );
		if ( is_wp_error( $json ) ) {
			return $json;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name is ours.
		$done = $wpdb->query( $wpdb->prepare( 'UPDATE `' . AB_MCP_Sync_Schema::table( 'runs' ) . '` SET plan = %s WHERE run_id = %d', $json, (int) $run_id ) );
		return false === $done || '' !== (string) $wpdb->last_error ? self::db_error() : true;
	}

	/**
	 * Write a step: its state (only from the state the caller read, where
	 * one is given), its journal, its pair, its result, its time; where the
	 * caller asks for it ($own_row), only where the row of the lock is this
	 * request's own in the same command (Z5, own_clause()).
	 *
	 * @param int         $run_id  Run.
	 * @param int         $seq     Step.
	 * @param array       $set     state, parts (array), pair_id, pair_before (string), result (array).
	 * @param string|null $from    The state read; null for any.
	 * @param bool        $own_row Write only on this request's own row of the lock. With `$own_row`,
	 *                             the caller must supply `$from` and a valid `$set['state']` different
	 *                             from `$from`. Without that state change, the call is refused before
	 *                             any UPDATE of the step is sent (ab_mcp_sync_run_no_state_change).
	 * @return true|WP_Error ab_mcp_sync_run_changed where the step is no longer in $from;
	 *                       with $own_row, ab_mcp_sync_run_no_state without $from and
	 *                       ab_mcp_sync_run_no_state_change without a change of the state
	 *                       (no step UPDATE sent), lock_lost() where the row was not the own,
	 *                       the error of the reading of the step after 0 rows.
	 */
	public static function update_step( $run_id, $seq, array $set, $from = null, $own_row = false ) {
		$ready = self::ready();
		if ( true !== $ready ) {
			return $ready;
		}
		global $wpdb;
		$now = self::now();
		if ( null === $now ) {
			return self::clock_unknown();
		}
		$sets = array( $wpdb->prepare( 'time = %d', $now ) );
		foreach ( $set as $column => $value ) {
			switch ( $column ) {
				case 'state':
					if ( ! in_array( $value, self::STEP_STATES, true ) ) {
						/* translators: %s: a state, as the code names it. */
						return new WP_Error( 'ab_mcp_sync_run_invalid', sprintf( __( 'A step has no state %s. Use one of the states of AB_MCP_Sync_Run.', 'alphabridge-mcp' ), (string) $value ) );
					}
					$sets[] = $wpdb->prepare( 'state = %s', (string) $value );
					break;
				case 'pair_id':
					$sets[] = null === $value ? 'pair_id = NULL' : $wpdb->prepare( 'pair_id = %d', (int) $value );
					break;
				case 'pair_before':
					$sets[] = null === $value ? 'pair_before = NULL' : $wpdb->prepare( 'pair_before = %s', (string) $value );
					break;
				case 'parts':
				case 'result':
					$json = self::encode_json( $value, self::MAX_PARTS );
					if ( is_wp_error( $json ) ) {
						return $json;
					}
					$sets[] = null === $json ? "$column = NULL" : $wpdb->prepare( "$column = %s", $json ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the column name is ours.
					break;
				default:
					/* translators: %s: the name of a field, as the code names it. */
					return new WP_Error( 'ab_mcp_sync_run_invalid', sprintf( __( '%s is not a field a step takes here. Pass state, parts, pair_id, pair_before or result.', 'alphabridge-mcp' ), (string) $column ) );
			}
		}
		$where = $wpdb->prepare( ' WHERE run_id = %d AND seq = %d', (int) $run_id, (int) $seq );
		if ( null !== $from ) {
			$where .= $wpdb->prepare( ' AND state = %s', (string) $from );
		}
		if ( $own_row ) {
			// Without the state read, 0 rows could not be told apart (B2).
			if ( null === $from ) {
				/* translators: 1: step, 2: run number. */
				return new WP_Error( 'ab_mcp_sync_run_no_state', sprintf( __( 'Step %1$d of run %2$d is not written: the call asked to write it only on its own row of AlphaBridge\'s lock for changes, but named no state it read the step in, and such a write is not made. No UPDATE of the step was sent to the database. Ask for the status of the run (wp_site_push action=status) and go on from there.', 'alphabridge-mcp' ), (int) $seq, (int) $run_id ) );
			}
			// Without a change from the state read, 0 rows would answer true
			// without proving the write: refused before any UPDATE.
			if ( ! isset( $set['state'] ) || (string) $set['state'] === (string) $from ) {
				/* translators: 1: step, 2: run number. */
				return new WP_Error( 'ab_mcp_sync_run_no_state_change', sprintf( __( 'Step %1$d of run %2$d is not written: the call asked to write it only on its own row of AlphaBridge\'s lock for changes, but requested no change from the state it read. No UPDATE of the step was sent to the database. Ask for the status of the run (wp_site_push action=status) and go on from there.', 'alphabridge-mcp' ), (int) $seq, (int) $run_id ) );
			}
			$clause = self::own_clause();
			if ( null === $clause ) {
				return self::lock_lost( $run_id, $seq );
			}
			$where .= $clause;
		}
		$where .= self::bound();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table and columns are ours; the values are prepared.
		$done = $wpdb->query( 'UPDATE `' . AB_MCP_Sync_Schema::table( 'steps' ) . '` SET ' . implode( ', ', $sets ) . $where );
		if ( false === $done || '' !== (string) $wpdb->last_error ) {
			return self::db_error();
		}
		if ( null !== $from && 1 !== (int) $done ) {
			$now_step = self::step( (int) $run_id, (int) $seq );
			// Asked for the own row: a reading the database refuses says its
			// error (B3), and a step still in the state read that was to move
			// was not written because the row was not the own (Falle 1).
			if ( $own_row && is_wp_error( $now_step ) ) {
				return $now_step;
			}
			if ( $own_row && is_array( $now_step ) && (string) $from === (string) $now_step['state'] && isset( $set['state'] ) && (string) $set['state'] !== (string) $from ) {
				return self::lock_lost( $run_id, $seq );
			}
			// No row changed although the step is in the state read: the
			// values written were the ones stored (the database counts a row
			// whose values stay the same as not affected; a checkpoint of the
			// journal saved twice within one second), not a move by another
			// call (GitHub Codex round 9 on free#137: now that every
			// checkpoint is checked, this must not stop a step).
			if ( 0 === (int) $done && is_array( $now_step ) && (string) $from === (string) $now_step['state'] && ( ! isset( $set['state'] ) || (string) $set['state'] === (string) $from ) ) {
				return true;
			}
			/* translators: 1: step, 2: run number, 3: the state this call read it in, 4: its state now (or gone); states as the tools name them. */
			return new WP_Error( 'ab_mcp_sync_run_changed', sprintf( __( 'Step %1$d of run %2$d is no longer in the state this call read it in (%3$s; it is %4$s now): another call moved it in between. Ask for the status of the run (wp_site_push action=status) and go on from there.', 'alphabridge-mcp' ), (int) $seq, (int) $run_id, (string) $from, is_array( $now_step ) ? $now_step['state'] : 'gone' ) );
		}
		// A step begun under the lock of this request's call is its own
		// (settle()), until the call gives the lock back (under_lock()).
		if ( isset( $set['state'] ) && 'begun' === $set['state'] && AB_MCP_Change_Lock::held() ) {
			self::$own[ (int) $run_id ][ (int) $seq ] = true;
		}
		return true;
	}

	/* ------------------------------------------------- the lock of a call */

	/**
	 * The condition a write asked for the own row carries in its WHERE (Z5):
	 * AND the EXISTS of AB_MCP_Change_Lock::proof(), so that the command
	 * writes only while the row of the lock is this request's own.
	 *
	 * @return string|null Null without a row of its own: nothing is written, lock_lost().
	 */
	private static function own_clause() {
		$proof = AB_MCP_Change_Lock::proof();
		return null === $proof ? null : ' AND ' . $proof;
	}

	/**
	 * Whether the row of the lock is not this request's own now, asked by
	 * the condition of own_clause() alone (set_state() after the database
	 * refused a write asked for the own row). Without a row of its own: true.
	 * A reading the database refuses, or one without an answer, tells
	 * nothing: false, and the refusal stays the answer.
	 *
	 * @return bool
	 */
	private static function not_own() {
		global $wpdb;
		$proof = AB_MCP_Change_Lock::proof();
		if ( null === $proof ) {
			return true;
		}
		$wpdb->last_error = '';
		$held             = $wpdb->get_var( 'SELECT ' . $proof ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- proof() is prepared.
		return '' === (string) $wpdb->last_error && '0' === (string) $held;
	}

	/**
	 * A write asked for the own row that was not made because the row of the
	 * lock was not this request's own when it was to be written (Falle 1):
	 * one code; the sentence names the step and its run (1), or the run of
	 * set_state() (2), not who holds the lock
	 * (AB_MCP_Change_Lock::held_elsewhere()) and no version at a target, and
	 * leads to the status, the way back or the close as checked.
	 *
	 * @param int      $run_id Run.
	 * @param int|null $seq    Step; null for the state of the run.
	 * @return WP_Error
	 */
	private static function lock_lost( $run_id, $seq = null ) {
		if ( null === $seq ) {
			/* translators: %d: run number. */
			return new WP_Error( 'ab_mcp_sync_run_lock_lost', sprintf( __( 'The run %d is not moved to its new state: when it was to be written, the row of AlphaBridge\'s lock for changes was not this call\'s own, and who holds the lock cannot be told here. Ask for the status of the run (wp_site_push action=status): where it shows the run interrupted, wp_site_revert action=plan with this run_id goes on from there, or a person closes it as checked on the page AlphaBridge → Staging.', 'alphabridge-mcp' ), (int) $run_id ) );
		}
		/* translators: 1: step, 2: run number. */
		return new WP_Error( 'ab_mcp_sync_run_lock_lost', sprintf( __( 'Step %1$d of run %2$d is not written: when it was to be written, the row of AlphaBridge\'s lock for changes was not this call\'s own, and who holds the lock cannot be told here. Ask for the status of the run (wp_site_push action=status): where it shows the run interrupted, wp_site_revert action=plan with this run_id goes on from there, or a person closes it as checked on the page AlphaBridge → Staging.', 'alphabridge-mcp' ), (int) $seq, (int) $run_id ) );
	}

	/**
	 * Run a call that can change a run under the lock of the write boundary
	 * (AB_MCP_Change_Lock, decision 18), held from its first read of the run
	 * to its answer and given back in every way (finally): next and step,
	 * abort, the begin and the continuation of a way back, closing as checked
	 * (ONE LOCK PER CALL above). Another request holding the lock (a step of
	 * a run being written, or an activation, a deploy, an update of the code
	 * of this site through AlphaBridge): refused as busy, before anything of
	 * the run is read or written. Taken again within the same request, it
	 * nests (AB_MCP_Change_Lock::take()); the outermost call that gives it
	 * back forgets the steps this request began (own).
	 *
	 * @param callable $fn   function(): mixed, run under the lock.
	 * @param string   $what What does not happen while another holds the lock, a whole sentence in the language of the site («Run 7 takes no step.»).
	 * @return mixed|WP_Error What $fn returned, the refusal as busy, or ab_mcp_change_failed: the database refused the lock, or no row holds it and this call's try was not confirmed (not started).
	 */
	public static function under_lock( callable $fn, $what ) {
		$outer = ! AB_MCP_Change_Lock::held();
		$lock  = AB_MCP_Change_Lock::take();
		if ( is_wp_error( $lock ) ) {
			// The database refused the lock: what does not happen, then the
			// sentence of take(), which names no holder. The same code where no row holds the lock and this call's try was not confirmed (not started).
			if ( 'ab_mcp_change_failed' === $lock->get_error_code() ) {
				return new WP_Error( 'ab_mcp_change_failed', (string) $what . ' ' . $lock->get_error_message(), $lock->get_error_data() );
			}
			return new WP_Error(
				'ab_mcp_sync_run_busy',
				sprintf(
					/* translators: 1: a whole sentence saying what does not happen (Run 7 takes no step.), 2: a time of day (UTC). */
					__( '%1$s The lock of the write boundary is held by another request right now (a step of a run being written, or an activation, a deploy or an update of the code of this site through AlphaBridge), and a call that changes a run runs only while no other one does. Nothing was read or changed. Call again when that request has answered; a lock left behind by a request that ended early is taken over from %2$s UTC.', 'alphabridge-mcp' ),
					(string) $what,
					self::time_of_day( self::now() )
				)
			);
		}
		try {
			return call_user_func( $fn );
		} finally {
			AB_MCP_Change_Lock::release();
			if ( $outer ) {
				self::$own = array();
			}
		}
	}

	/* -------------------------------------------------- the interruption */

	/**
	 * Whether a run with a step begun is interrupted (decision 18), and the
	 * run moved to interrupted where it is, conditionally on its state.
	 * Decided under the lock of the write boundary only: every step is begun
	 * and ended within one call under it (under_lock()), so there a step
	 * begun that this request did not begin belongs to a request that ended
	 * before it ended the step (its lock given back at its shutdown, or left
	 * behind and taken over after TIMEOUT; GRENZEN-LAUF.md), and a step this
	 * request began (own) is its own call, running, never interrupted.
	 * Called under the lock (a call that changes a run), it decides there.
	 * Called without (status, a preview), it changes nothing where no step is begun; where one
	 * is, a fresh row of the lock means another request holds it (the step may be running: the
	 * run stays as it is, with 'running'), else it takes the lock for the decision only and
	 * gives it back at once, and another request taking it first means the same; the database
	 * refusing the lock, or a try not confirmed while no row holds it (ab_mcp_change_failed),
	 * gives that error back; only ab_mcp_change_busy means another request took it first.
	 * Before, settle() decided by the age of the row beside the lock, and
	 * under its own lock it took every begun step as running, also one a
	 * request that ended had left (the decision of 07.11.2026 evening,
	 * Variante A).
	 *
	 * @param array $run A run (get()).
	 * @return array|WP_Error The run as it is now, with 'running' where a step is begun and may be running.
	 */
	public static function settle( array $run ) {
		if ( AB_MCP_Change_Lock::held() ) {
			return self::interrupt( $run );
		}
		if ( ! in_array( $run['state'], array( 'open', 'reverting' ), true ) ) {
			return $run;
		}
		$begun = self::begun( (int) $run['run_id'] );
		if ( is_wp_error( $begun ) || null === $begun ) {
			return is_wp_error( $begun ) ? $begun : $run;
		}
		// A reading call: a fresh row of the lock, or another request taking it first, means the
		// step may be running; nothing changes. The database refusing the lock, or a try not
		// confirmed while no row holds it (ab_mcp_change_failed), is no sign of a step: its error.
		$taken = self::lock_fresh() ? false : AB_MCP_Change_Lock::take();
		if ( is_wp_error( $taken ) && 'ab_mcp_change_failed' === $taken->get_error_code() ) {
			return $taken;
		}
		if ( true !== $taken ) {
			$run['running'] = (int) $begun['seq'];
			return $run;
		}
		try {
			$now = self::get( (int) $run['run_id'] );
			return is_array( $now ) ? self::interrupt( $now ) : ( is_wp_error( $now ) ? $now : $run );
		} finally {
			AB_MCP_Change_Lock::release();
		}
	}

	/**
	 * settle() under the lock: the run interrupted where a step of it is
	 * begun that this request did not begin.
	 *
	 * @param array $run A run, read under the lock.
	 * @return array|WP_Error The run as it is now.
	 */
	private static function interrupt( array $run ) {
		if ( ! in_array( $run['state'], array( 'open', 'reverting' ), true ) ) {
			return $run;
		}
		$begun = self::begun( (int) $run['run_id'] );
		if ( is_wp_error( $begun ) || null === $begun ) {
			return is_wp_error( $begun ) ? $begun : $run;
		}
		$moved = self::set_state( (int) $run['run_id'], $run['state'], 'interrupted' );
		if ( is_wp_error( $moved ) && 'ab_mcp_sync_run_changed' !== $moved->get_error_code() ) {
			return $moved;
		}
		$now = self::get( (int) $run['run_id'] );
		return is_array( $now ) ? $now : $run;
	}

	/**
	 * A step of a run begun by another request than this one, or null: a
	 * step this request began under the lock of its call (own) is its own.
	 *
	 * @param int $run_id Run.
	 * @return array|null|WP_Error
	 */
	private static function begun( $run_id ) {
		$steps = self::steps( (int) $run_id );
		if ( is_wp_error( $steps ) ) {
			return $steps;
		}
		foreach ( $steps as $step ) {
			if ( 'begun' === $step['state'] && ! isset( self::$own[ (int) $run_id ][ (int) $step['seq'] ] ) ) {
				return $step;
			}
		}
		return null;
	}

	/**
	 * Whether the lock of AB_MCP_Change_Lock is held fresh right now: its row
	 * is there and younger than TIMEOUT (decision 18: a lock left behind
	 * proves no end of the request, so a fresh one counts as held). The look
	 * of a reading call before it takes the lock for settle(); the decision
	 * is take() itself.
	 *
	 * @return bool
	 */
	public static function lock_fresh() {
		if ( AB_MCP_Change_Lock::held() ) {
			return true;
		}
		$since = self::lock_since();
		// A clock that gives no time counts the lock as held: never taken
		// over by a time not known.
		$now = self::now();
		return $since > 0 && ( null === $now || ( $now - $since ) < AB_MCP_Change_Lock::TIMEOUT );
	}

	/**
	 * The time the lock of AB_MCP_Change_Lock was taken or last touched, 0
	 * without a row.
	 *
	 * @param mixed $value Set to the value of its row as read (0 without one).
	 * @return int
	 */
	private static function lock_since( &$value = null ) {
		$value = get_option( AB_MCP_Change_Lock::OPTION, 0 );
		return (int) $value;
	}

	/**
	 * Whether the way back of a run has begun: a run of the type revert, or
	 * a run with a step of the way back (the way back of the same run,
	 * decision 15). Interrupted, such a run is led on by way (b) of decision
	 * 18, of either type; one that is not begins its way back
	 * (AB_MCP_Sync_Revert::interrupted_plan()).
	 *
	 * @param array   $run   Run.
	 * @param array[] $steps Its steps (steps()).
	 * @return bool
	 */
	public static function on_way_back( array $run, array $steps ) {
		if ( 'revert' === $run['type'] ) {
			return true;
		}
		foreach ( $steps as $step ) {
			if ( 'revert' === $step['op'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The one decision of the close without the entrance of the code (plan
	 * Z8b ohne-lizenz-wege, part 5.2; Thomas «1a», question 1 B): whether a
	 * person closes this run as checked administratively, nothing swapped or
	 * put back and every step as it is. In this order: the place of the
	 * entrance taken (AB_MCP_Sync_Revert::loaded()): null, nothing read; z1,
	 * the run interrupted with a step left open (begun, or asked again as in
	 * close_checked_on()) of the operation write or revert; z2, a way back
	 * that stands still (a run of the type revert open, or a run reverting)
	 * with no step begun and a step of the way back still planned; else
	 * null; then the run that wrote through the one reader (wrote()): its
	 * refusal is the answer, a plan without the key code null (a run of the
	 * contents). Only this function decides it: the reading of the close
	 * (interruption_read()), the list of the page (AB_MCP_Transfer::
	 * run_row()), its abort (AB_MCP_Transfer::abort()) and the refusal of
	 * the way back (AB_MCP_Sync_Revert::no_code()).
	 *
	 * @param array   $run   The run, as read.
	 * @param array[] $steps Its steps, as read.
	 * @return string|null|WP_Error z1, z2 or null.
	 */
	public static function admin_close( array $run, array $steps ) {
		require_once __DIR__ . '/class-sync-revert.php';
		if ( AB_MCP_Sync_Revert::loaded() ) {
			return null;
		}
		$open  = false;
		$back  = false;
		$begun = false;
		foreach ( $steps as $step ) {
			// Open as close_checked_on() asks it (B1 A3: also unclear with the
			// mark of a former close, or with its result not read back).
			$left  = 'begun' === $step['state'] || ( 'unclear' === $step['state'] && ( isset( $step['result']['closed_checked_by'] ) || in_array( 'result', $step['unread'] ?? array(), true ) ) );
			$begun = $begun || 'begun' === $step['state'];
			$open  = $open || ( $left && in_array( $step['op'], array( 'write', 'revert' ), true ) );
			$back  = $back || ( 'revert' === $step['op'] && 'planned' === $step['state'] );
		}
		if ( 'interrupted' === $run['state'] && $open ) {
			$form = 'z1';
		} elseif ( ( 'reverting' === $run['state'] || ( 'revert' === $run['type'] && 'open' === $run['state'] ) ) && ! $begun && $back ) {
			$form = 'z2';
		} else {
			return null;
		}
		$took = self::wrote( $run );
		if ( is_wp_error( $took ) ) {
			return $took;
		}
		return array_key_exists( 'code', $took['record']['plan'] ) ? $form : null;
	}

	/**
	 * z3 (M4 of the end of «KI nur mit Pro»): a way back of content that stands still
	 * (reverting, or a run of the way back open, no step begun, a step of
	 * it planned) which the account of the page goes on with neither as
	 * itself nor as the person, as when the connection that began it is gone
	 * after the licence ended: the person closes it as checked on the page,
	 * administratively as z2 (close_admin(): nothing is put back, no step
	 * and no pair is written), so that open_one is free again. Only after
	 * admin_close() found none.
	 *
	 * @param array   $run   The run, as read.
	 * @param array[] $steps Its steps, as read.
	 * @return bool
	 */
	public static function stands_still( array $run, array $steps ) {
		if ( ! ( 'reverting' === $run['state'] || ( 'revert' === $run['type'] && 'open' === $run['state'] ) ) ) {
			return false;
		}
		$back = false;
		foreach ( $steps as $step ) {
			if ( 'begun' === $step['state'] ) {
				return false;
			}
			$back = $back || ( 'revert' === $step['op'] && 'planned' === $step['state'] );
		}
		if ( ! $back || null === self::owner_refusal( $run ) || null === AB_MCP_Staging_Gate::as_person( static fn() => self::owner_refusal( $run ) ) ) {
			return false;
		}
		// Content only: a way back of the code goes with its entrance (z1, z2).
		$took = self::wrote( $run );
		return ! is_wp_error( $took ) && ! array_key_exists( 'code', (array) $took['record']['plan'] );
	}

	/**
	 * What to do with a run in its state, with the ways that go there. In
	 * the language of the site: the page «Staging» shows it as well
	 * (AB_MCP_Transfer::run_status()). A run the person began goes on on
	 * the page, never with action=next (AB_MCP_Sync_AI_Run::of_person()),
	 * and its pairs go back there; in Free a run of an assistant takes no
	 * step, and the person takes the pairs of a closed run back on the page
	 * («KI nur mit Pro», N6).
	 *
	 * @param array $run Run.
	 * @return string
	 */
	public static function way( array $run ) {
		$z2 = self::z2_way( $run );
		if ( null !== $z2 ) {
			return $z2;
		}
		require_once __DIR__ . '/class-sync-ai-run.php';
		$person = AB_MCP_Sync_AI_Run::of_person( $run );
		$page   = $person || ! AB_MCP_Sync_AI_Run::allowed();
		switch ( $run['state'] ) {
			case 'open':
				// A takeover or a way back the person began: on the page (H1).
				if ( $person ) {
					return AB_MCP_Sync_AI_Run::person_open( $run );
				}
				if ( 'push' !== $run['type'] ) {
					return __( 'Go on with wp_site_revert action=next.', 'alphabridge-mcp' );
				}
				return $page
					? __( 'This run takes no step in this edition: with AlphaBridge Pro, active with a licence, action=next goes on; or action=abort closes it, as «Abort» in its row on the page AlphaBridge → Staging does.', 'alphabridge-mcp' )
					: __( 'Go on with action=next (one step per call, or several steps of language, font and upload files where the run of the code here allows it), or action=abort.', 'alphabridge-mcp' );
			case 'interrupted':
				return self::interrupted_ways( $run, true );
			case 'reverting':
				return __( 'The way back of this run is running: go on with wp_site_revert action=next.', 'alphabridge-mcp' );
			default:
				if ( 'revert' === $run['type'] ) {
					return __( 'The run of the way back is closed; it is not taken back itself. wp_site_push action=status lists the runs.', 'alphabridge-mcp' );
				}
				if ( $page ) {
					return __( 'The run is closed.', 'alphabridge-mcp' ) . ' ' . AB_MCP_Sync_AI_Run::pairs_back( $run );
				}
				require_once __DIR__ . '/class-sync-revert.php';
				$left = AB_MCP_Sync_Revert::left_text( $run, AB_MCP_Sync_Revert::reach( $run ) );
				return null === $left ? __( 'The run is closed. wp_site_revert action=plan with this run_id plans the way back for its pairs.', 'alphabridge-mcp' ) : __( 'The run is closed.', 'alphabridge-mcp' ) . ' ' . $left;
		}
	}

	/**
	 * The way of a way back of the code that stands still without the
	 * entrance (z2 of admin_close()): «Close as checked», never action=next
	 * or action=plan, which refuse it (plan ohne-lizenz-wege, part 8.1a);
	 * null for any other run, its steps not read where its state is no
	 * way back.
	 *
	 * @param array        $run   The run.
	 * @param array[]|null $steps Its steps; null to read them.
	 * @return string|null
	 */
	public static function z2_way( array $run, $steps = null ) {
		if ( ! ( 'reverting' === $run['state'] || ( 'revert' === $run['type'] && 'open' === $run['state'] ) ) ) {
			return null;
		}
		$steps = null === $steps ? self::steps( (int) $run['run_id'] ) : $steps;
		if ( is_wp_error( $steps ) || 'z2' !== self::admin_close( $run, $steps ) ) {
			return null;
		}
		/* translators: %d: run number. */
		return sprintf( __( 'Run %d is a way back of plugins or themes that stands still, and this installation of AlphaBridge has no way back for code (its entrance is not loaded), so it takes no step and wp_site_revert refuses it. A person closes it as checked on the page AlphaBridge → Staging («Close as checked»): nothing is swapped or put back, and each of its steps stays as it is.', 'alphabridge-mcp' ), (int) $run['run_id'] );
	}

	/**
	 * Whether the way back of an interrupted run that had not begun it
	 * goes for none of its steps (AB_MCP_Sync_Revert::reach() none: no
	 * writer of their kinds, or a run of the code without the entrance),
	 * and then why, for the texts that name only the close as checked
	 * (plan ohne-lizenz-wege, part 8.1a); where its way back had begun,
	 * only for the code without the entrance (z1 of admin_close(), R3);
	 * null where it goes. In Free an assistant begins no way back (F3 of
	 * «KI nur mit Pro»): there, where it had not begun, the close, then the
	 * page (AB_MCP_Sync_AI_Run::after_close()).
	 *
	 * @param array                 $run   The run.
	 * @param array[]|WP_Error|null $steps Its steps; null to read them.
	 * @return string|null
	 */
	public static function no_way_b( array $run, $steps = null ) {
		$steps = null === $steps ? self::steps( (int) $run['run_id'] ) : $steps;
		if ( is_wp_error( $steps ) ) {
			return null;
		}
		require_once __DIR__ . '/class-sync-revert.php';
		if ( self::on_way_back( $run, $steps ) ) {
			// A begun way back of the code without the entrance (z1): the
			// plan refuses to lead it on (R3, HOCH), so only the close.
			return 'z1' === self::admin_close( $run, $steps ) ? AB_MCP_Sync_Revert::left_text( $run, array( 'kinds' => '', 'code' => true, 'back' => 'none' ) ) : null;
		}
		$reach = AB_MCP_Sync_Revert::reach( $run, $steps );
		if ( null !== $reach && 'none' === $reach['back'] ) {
			return AB_MCP_Sync_Revert::left_text( $run, $reach );
		}
		require_once __DIR__ . '/class-sync-ai-run.php';
		return AB_MCP_Sync_AI_Run::allowed() ? null : AB_MCP_Sync_AI_Run::after_close( $run );
	}

	/**
	 * The refusal of a step or an abort of an interrupted run (decision 18),
	 * with its two ways as they go for this run.
	 *
	 * @param array $run Run.
	 * @return WP_Error
	 */
	public static function interrupted_refusal( array $run ) {
		return new WP_Error( 'ab_mcp_sync_run_interrupted', self::interrupted_ways( $run, false ), array( 'run_id' => (int) $run['run_id'] ) );
	}

	/**
	 * The two ways of an interrupted run (decision 18), as they go for it:
	 * (a) a person closes it as checked; (b) wp_site_revert action=plan with
	 * the token, which leads the way back on where it had begun (a step of
	 * the way back or a run of the type revert; the interrupted step stays,
	 * no step is added), and begins it otherwise (GitHub Codex rounds 4 and
	 * 6 on free#137, P1: the hints named a way that refused).
	 *
	 * @param array $run    Run.
	 * @param bool  $status For status (the run described) or for a refusal.
	 * @return string
	 */
	private static function interrupted_ways( array $run, $status ) {
		$steps = self::steps( (int) $run['run_id'] );
		$back  = 'revert' === $run['type'] || ( is_array( $steps ) && self::on_way_back( $run, $steps ) );
		if ( ! $back ) {
			/* translators: %d: run number. */
			$what = sprintf( __( 'Run %d is interrupted: a step began and the request that wrote it ended before it finished (its lock is no longer held).', 'alphabridge-mcp' ), (int) $run['run_id'] );
		} elseif ( 'revert' === $run['type'] ) {
			/* translators: %d: run number. */
			$what = sprintf( __( 'Run %d (a run of the way back) is interrupted: a step of its way back began and the request that put it back ended before it finished (its lock is no longer held).', 'alphabridge-mcp' ), (int) $run['run_id'] );
		} else {
			/* translators: %d: run number. */
			$what = sprintf( __( 'Run %d (on its way back) is interrupted: a step of its way back began and the request that put it back ended before it finished (its lock is no longer held).', 'alphabridge-mcp' ), (int) $run['run_id'] );
		}
		$none = self::no_way_b( $run, $steps );
		$ways = $back && null === $none
			? __( 'Two ways: a person closes it as checked on the page AlphaBridge → Staging after reading its journal (nothing is written; the pairs of the steps left begun become unclear), or wp_site_revert action=plan with this run_id leads it on (confirmed with its token): the interrupted step stays as it is (unclear, nothing of it is put back again), the steps of the way back still planned go back one by one (action=next), and no step is added.', 'alphabridge-mcp' )
			: ( null === $none
				? __( 'Two ways: a person closes it as checked on the page AlphaBridge → Staging after reading its journal (nothing is written; pairs with unclear parts become unclear), or wp_site_revert action=plan with this run_id begins its way back (confirmed with its token), which takes its own parts back (a part the interrupted step never read back stays as it is).', 'alphabridge-mcp' )
				: __( 'One way: a person closes it as checked on the page AlphaBridge → Staging after reading its journal (nothing is written; pairs with unclear parts become unclear).', 'alphabridge-mcp' ) . ' ' . $none );
		return implode(
			' ',
			array(
				$what,
				$status ? __( 'No step runs and no new run begins until one of them is taken.', 'alphabridge-mcp' ) : __( 'It takes no step and is not aborted.', 'alphabridge-mcp' ),
				$ways,
				__( 'action=status shows the journal, each part with its state.', 'alphabridge-mcp' ),
			)
		);
	}

	/**
	 * Close an interrupted run as checked (decision 18, way a): a person
	 * looked at the journal and closes it; nothing is written to the site,
	 * and every pair with a part left unclear becomes unclear. For the
	 * page «Staging» of branch 12 (the nonce is checked there; this method
	 * takes the result of that check); no tool calls it.
	 *
	 * The page passes the print of the interruption it showed
	 * (interruption_print()): the run is closed only where, read under the
	 * lock, it is still that interruption (Codex round 1 of branch 12, A:
	 * a form shown for an interruption of the forward run must not close
	 * the way back of the same run, begun and interrupted since).
	 *
	 * Without the entrance of the code (admin_close(), on the same reading)
	 * an interrupted run of the code (z1) and a way back of the code that
	 * stands still (z2) are closed so as well, administratively: nothing is
	 * swapped or put back, the entrance is never asked, every step stays as
	 * it is but one left begun (unclear), and for a run of the type revert
	 * the backups of the runs it takes back are kept at least until the
	 * period of this close (close_admin()).
	 *
	 * @param int         $run_id    Run.
	 * @param int         $user_id   The person.
	 * @param bool        $confirmed True only after a nonce of a person in wp-admin was checked.
	 * @param string|null $expected  The print of the interruption the person read; null for none.
	 * @return array|WP_Error The run as stored.
	 */
	public static function close_checked( $run_id, $user_id, $confirmed, $expected = null ) {
		if ( true !== $confirmed ) {
			return new WP_Error( 'ab_mcp_sync_run_unconfirmed', __( 'Closing an interrupted run as checked takes a person in wp-admin (page AlphaBridge → Staging): pass true only for a request whose nonce was checked there.', 'alphabridge-mcp' ) );
		}
		// One reading under the lock of the call (ONE LOCK PER CALL), the
		// print compared with it and the close made on it
		// (AB_MCP_Sync_Shown::done(); Codex rounds 1 and 2 of branch 12, A):
		// the run and its steps read once, settled from that reading (a step
		// a request that ended left begun makes it interrupted here), and
		// nothing of them read again before the close.
		require_once __DIR__ . '/class-sync-shown.php';
		// The one entrance of the way back of the code, asked for a step of the
		// code left begun (close_checked_on()).
		require_once __DIR__ . '/class-sync-revert.php';
		return AB_MCP_Sync_Shown::done(
			static function () use ( $run_id ) {
				return self::interruption_read( (int) $run_id );
			},
			static function ( array $read ) {
				return self::interruption_print( $read['run'], $read['steps'] );
			},
			null === $expected ? null : (string) $expected,
			static function ( array $read ) use ( $user_id ) {
				return self::close_checked_on( $read['run'], $read['steps'], (int) $user_id, $read['admin'] );
			},
			static function ( array $read ) {
				/* translators: %d: run number. */
				return new WP_Error( 'ab_mcp_sync_run_changed', sprintf( __( 'Run %d is not closed as checked: it is not the interruption the page showed any more (its way back began, or it went on and was interrupted again, since the page was loaded). Nothing was written. Load the page AlphaBridge → Staging again, read the journal as it is now, and close it then.', 'alphabridge-mcp' ), (int) $read['run']['run_id'] ) );
			},
			/* translators: %d: run number. */
			sprintf( __( 'Run %d is not closed as checked.', 'alphabridge-mcp' ), (int) $run_id )
		);
	}

	/**
	 * The one reading of an interrupted run under the lock of the call
	 * (close_checked()): the run and its steps, read once; a run open or on
	 * its way back with a step begun that this request did not begin is
	 * moved to interrupted on the state read (as settle() under the lock),
	 * from this reading. Then the one decision of the close without the
	 * entrance on it (admin_close(), carried as admin): its refusal is the
	 * answer. Refused unless the run is interrupted, or a way back of the
	 * code that stands still (z2), or a way back nobody here goes on with
	 * (z3, stands_still()).
	 *
	 * @param int $run_id Run.
	 * @return array{run:array,steps:array[],admin:string|null}|WP_Error
	 */
	private static function interruption_read( $run_id ) {
		$run = self::get( $run_id );
		if ( is_wp_error( $run ) || null === $run ) {
			return is_wp_error( $run ) ? $run : self::unknown( $run_id );
		}
		$steps = self::steps( $run_id );
		if ( is_wp_error( $steps ) ) {
			return $steps;
		}
		if ( in_array( $run['state'], array( 'open', 'reverting' ), true ) ) {
			foreach ( $steps as $step ) {
				if ( 'begun' === $step['state'] && ! isset( self::$own[ (int) $run_id ][ (int) $step['seq'] ] ) ) {
					$moved = self::set_state( $run_id, $run['state'], 'interrupted' );
					if ( is_wp_error( $moved ) ) {
						return $moved;
					}
					$run['state'] = 'interrupted';
					break;
				}
			}
		}
		$admin = self::admin_close( $run, $steps );
		if ( is_wp_error( $admin ) ) {
			return $admin;
		}
		$admin = null === $admin && self::stands_still( $run, $steps ) ? 'z3' : $admin;
		if ( 'interrupted' !== $run['state'] && ! in_array( $admin, array( 'z2', 'z3' ), true ) ) {
			require_once __DIR__ . '/class-sync-ai-run.php';
			/* translators: %s: the state of the run, as the tools name it (open, closed_done, …). */
			return new WP_Error( 'ab_mcp_sync_run_not_interrupted', AB_MCP_Sync_AI_Run::allowed() ? sprintf( __( 'Only an interrupted run is closed as checked; this run is %s. Use wp_site_revert for the way back of a run that is open or closed.', 'alphabridge-mcp' ), $run['state'] ) : AB_MCP_Sync_AI_Run::not_interrupted( $run['state'] ) );
		}
		return array(
			'run'   => $run,
			'steps' => $steps,
			'admin' => $admin,
		);
	}

	/**
	 * close_checked() on the one reading: each step left begun unclear (on
	 * its state read, begun), the pair of each unclear, the run closed as
	 * checked (on its state read, interrupted). A step of the code left
	 * begun is asked first, before anything is written, through the one
	 * entrance of the way back of the code (AB_MCP_Sync_Revert::code(),
	 * checked; way (a), part E): its refusal, or none there, leaves the run
	 * interrupted; so does the refusal of the one reader for the pair of a
	 * step of the way back left begun (pair_of_revert_step()). A close tried
	 * again asks again (B1 A3): a step of the code that a former close of
	 * the run wrote unclear without closing the run (closed_checked_by in
	 * its result), or one unclear whose result does not read back (where
	 * that mark does not show), is asked as one left begun, with the same
	 * refusal. The steps, their pairs and the close are written in one
	 * transaction (unclear_begun(); Codex on 5.2, MITTEL): a write that
	 * fails is the answer, nothing of them stays, and the run stays
	 * interrupted.
	 *
	 * Administratively ($admin z1 or z2, the one decision of the reading,
	 * admin_close()): the entrance is not asked. z1 makes each step left
	 * begun unclear and its pair unclear as above; z2 writes no step and no
	 * pair; the run goes from the state read to closed_checked, not
	 * qualified, on its own row, in one transaction with those writes
	 * (close_admin()).
	 *
	 * @param array       $run     The run as read.
	 * @param array[]     $steps   Its steps as read.
	 * @param int         $user_id The person.
	 * @param string|null $admin   z1, z2, z3 or null (admin_close(), stands_still() on the reading).
	 * @return array|WP_Error The run as stored; administratively with admin (z1, z2).
	 */
	private static function close_checked_on( array $run, array $steps, $user_id, $admin = null ) {
		$run_id = (int) $run['run_id'];
		$pairs  = array();
		if ( 'z2' === $admin || 'z3' === $admin ) {
			// A way back that stands still: no step and no pair is written.
			$steps = array();
		}
		foreach ( $steps as $step ) {
			// Asked again where a former close wrote the step unclear and did
			// not close the run (B1 A3): its mark, or its result not read back.
			$open = 'begun' === $step['state'] || ( 'unclear' === $step['state'] && ( isset( $step['result']['closed_checked_by'] ) || in_array( 'result', $step['unread'] ?? array(), true ) ) );
			$code = $open && null === $admin && in_array( $step['op'], array( 'write', 'revert' ), true ) ? AB_MCP_Sync_Revert::code( 'checked', $run, $step ) : null;
			// The pair: the step's own, or, for a step of the way back (which
			// gets its pair_id only as it ends), the pair of the step it was
			// taking back (a run of the way back closed as checked, GitHub Codex
			// round 4 on free#137), read before anything is written.
			$pair = 'begun' !== $step['state'] || null !== $step['pair_id'] ? $step['pair_id'] : self::pair_of_revert_step( $run, $step );
			if ( is_wp_error( $code ) || is_wp_error( $pair ) ) {
				return is_wp_error( $code ) ? $code : $pair;
			}
			$pairs[ (int) $step['seq'] ] = $pair;
		}
		if ( null === $admin ) {
			// The steps and pairs are written without the own row (way 2); the
			// close asks for it (Z6): written only while the row of the lock is
			// this call's own in the same command, and only after every write
			// before it went through; all of it in one transaction.
			$moved = self::closing(
				$run_id,
				$steps,
				static function () use ( $run_id, $steps, $pairs, $user_id ) {
					$moved = self::unclear_begun( $run_id, $steps, $pairs, (int) $user_id );
					return true === $moved ? self::set_state( $run_id, 'interrupted', 'closed_checked', false, true ) : $moved;
				}
			);
		} else {
			$moved = self::close_admin( $run, $steps, $pairs, (int) $user_id );
		}
		if ( is_wp_error( $moved ) ) {
			return $moved;
		}
		$closed = self::get( $run_id );
		return is_array( $closed ) ? $closed + ( null === $admin ? array() : array( 'admin' => $admin ) ) : self::unknown( $run_id );
	}

	/**
	 * Each step left begun unclear, by the person (on its state read,
	 * begun), its parts as the journal has them (a part written but not
	 * read back is unclear), and the pair of each, where it is active,
	 * unclear (close_checked_on()). The first write that fails, or a pair
	 * that does not read, is the answer, and nothing after it is written:
	 * a run is never closed as checked after a write of its close failed
	 * (Codex on 5.2, MITTEL).
	 *
	 * @param int     $run_id  Run.
	 * @param array[] $steps   Its steps as read.
	 * @param array   $pairs   The pair of each step by its number (null for none), read before.
	 * @param int     $user_id The person.
	 * @return true|WP_Error
	 */
	private static function unclear_begun( $run_id, array $steps, array $pairs, $user_id ) {
		foreach ( $steps as $step ) {
			if ( 'begun' !== $step['state'] ) {
				continue;
			}
			$done = self::update_step( $run_id, (int) $step['seq'], array( 'state' => 'unclear', 'result' => array( 'closed_checked_by' => (int) $user_id ) ), 'begun' );
			if ( is_wp_error( $done ) ) {
				return $done;
			}
			$pair = null === $pairs[ (int) $step['seq'] ] ? null : AB_MCP_Sync_Pairs::get( $pairs[ (int) $step['seq'] ] );
			if ( is_array( $pair ) && 'active' === $pair['state'] ) {
				$snapshot = AB_MCP_Sync_Pairs::snapshot( (int) $pair['id'] );
				$pair     = is_wp_error( $snapshot ) ? $snapshot : AB_MCP_Sync_Pairs::set_state( (int) $pair['id'], 'unclear', AB_MCP_Sync_Pairs::snapshot_hash( $snapshot ), self::$token );
			}
			if ( is_wp_error( $pair ) ) {
				return $pair;
			}
		}
		return true;
	}

	/**
	 * The administrative close (close_checked_on() with z1 or z2), in this
	 * order, so that every outcome in part leaves backups kept longer, never
	 * shorter (Codex on 5.2, HOCH: a connection lost after START
	 * TRANSACTION, and WordPress sends the close alone again on a new one,
	 * where the clean-up sees it at once). For a run of the type revert
	 * first, before anything else is written and on their own (committed),
	 * the runs of its plan's reverts kept until the keep_until this close
	 * stores (keep_reverts(); harmless alone: while the way back is not
	 * closed, rule 4 of the retention keeps their backups anyway). Then in
	 * one transaction (way back without the entrance, EST :381 (2)): each
	 * step left begun unclear and its pair (z1, unclear_begun()), the run
	 * from the state read to closed_checked, not qualified, on its own row
	 * (Z6), and for the type revert those runs kept again until the
	 * keep_until the closed row got, read back (where the clock went on in
	 * between). From this close on their own keep_until keeps their backups,
	 * at least as long as the period of this close. Where anything in the
	 * transaction fails, nothing of it is written, and its error is the
	 * answer; the raise before it stays.
	 *
	 * @param array   $run     The run as read.
	 * @param array[] $steps   Its steps as read (none for z2).
	 * @param array   $pairs   The pair of each step by its number, read before.
	 * @param int     $user_id The person.
	 * @return true|WP_Error
	 */
	private static function close_admin( array $run, array $steps, array $pairs, $user_id ) {
		$run_id = (int) $run['run_id'];
		$revert = 'revert' === $run['type'];
		if ( $revert ) {
			// The period set_state() stores for this close, as it stores it.
			$raised = self::keep_reverts( $run, AB_MCP_Sync_Schema::keep_until( self::now(), false, AB_MCP_Protected_Store::backup_days() ) );
			if ( is_wp_error( $raised ) ) {
				return $raised;
			}
		}
		return self::closing(
			$run_id,
			$steps,
			static function () use ( $run, $run_id, $steps, $pairs, $user_id, $revert ) {
				$moved = self::unclear_begun( $run_id, $steps, $pairs, $user_id );
				$moved = true === $moved ? self::set_state( $run_id, $run['state'], 'closed_checked', false, true ) : $moved;
				if ( is_wp_error( $moved ) || ! $revert ) {
					return $moved;
				}
				$closed = self::get( $run_id );
				if ( ! is_array( $closed ) ) {
					return is_wp_error( $closed ) ? $closed : self::unknown( $run_id );
				}
				return self::keep_reverts( $run, (int) $closed['keep_until'] );
			}
		);
	}

	/**
	 * The transaction of a close as checked, bound to its connection (Codex r3
	 * on 5.2c, HOCH: WordPress sends a command again on a new connection,
	 * where it commits alone). The token set before START TRANSACTION is
	 * asked in each write of the close (bound()) and in the reading after it:
	 * only closed_checked with each step read begun unclear is the close, a
	 * refusal the answer only where the token is still there; else not_sure().
	 *
	 * @param int      $run_id Run.
	 * @param array[]  $steps  Its steps as read; each begun is unclear after the close.
	 * @param callable $fn     The writes of the close.
	 * @return mixed|WP_Error What $fn returned, or not_sure().
	 */
	private static function closing( $run_id, array $steps, callable $fn ) {
		global $wpdb;
		$token = (string) random_int( 1, PHP_INT_MAX );
		if ( false === $wpdb->query( $wpdb->prepare( 'SET @ab_close = %s', $token ) ) ) {
			return self::db_error();
		}
		$seqs = array( 0 );
		foreach ( $steps as $step ) {
			if ( 'begun' === $step['state'] ) {
				$seqs[] = (int) $step['seq'];
			}
		}
		self::$token = $token;
		try {
			$moved = self::transaction( $fn );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the tables are ours, the numbers integers; the values are prepared.
			$read = $wpdb->get_row( $wpdb->prepare( 'SELECT state, ( SELECT COUNT(*) FROM `' . AB_MCP_Sync_Schema::table( 'steps' ) . '` WHERE run_id = %d AND state <> %s AND seq IN ( ' . implode( ', ', $seqs ) . ' ) ) AS left_begun FROM `' . AB_MCP_Sync_Schema::table( 'runs' ) . '` WHERE run_id = %d', (int) $run_id, 'unclear', (int) $run_id ) . self::bound(), ARRAY_A );
		} finally {
			self::$token = null;
		}
		if ( is_array( $read ) && ( is_wp_error( $moved ) || ( 'closed_checked' === $read['state'] && 0 === (int) $read['left_begun'] ) ) ) {
			return $moved;
		}
		return self::not_sure( $run_id );
	}

	/**
	 * @return string The condition of the token of the close as checked that runs (closing()), '' outside one.
	 */
	private static function bound() {
		global $wpdb;
		return null === self::$token ? '' : $wpdb->prepare( ' AND @ab_close = %s', self::$token );
	}

	/**
	 * @param int $run_id Run.
	 * @return WP_Error A close as checked not known to be written (closing()).
	 */
	private static function not_sure( $run_id ) {
		/* translators: %d: run number. */
		return new WP_Error( 'ab_mcp_sync_run_close_unsure', sprintf( __( 'The close as checked of run %d is not surely written: the connection to the database changed within it, or the run and its steps do not read back as closed. Ask for the status of the run (wp_site_push action=status) and, where it is not closed, close it as checked again.', 'alphabridge-mcp' ), (int) $run_id ) );
	}

	/**
	 * Each run of the plan's reverts of a way back kept at least until
	 * $until (close_admin()): its keep_until raised to $until only where its
	 * own is smaller and not 0 (a new 0 makes it 0, kept as long as its row
	 * is there); never lowered. The first write the database refuses is the
	 * answer.
	 *
	 * @param array $run   The way back as read.
	 * @param int   $until The keep_until of its close.
	 * @return true|WP_Error
	 */
	private static function keep_reverts( array $run, $until ) {
		global $wpdb;
		foreach ( (array) $run['plan']['reverts'] as $back ) {
			if ( ! is_int( $back ) || $back < 1 ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name is ours.
			$done = $wpdb->query( $wpdb->prepare( 'UPDATE `' . AB_MCP_Sync_Schema::table( 'runs' ) . '` SET keep_until = %d WHERE run_id = %d AND keep_until <> 0 AND ( %d = 0 OR keep_until < %d )', $until, $back, $until, $until ) . self::bound() );
			if ( false === $done || '' !== (string) $wpdb->last_error ) {
				return self::db_error();
			}
		}
		return true;
	}

	/**
	 * The print of an interruption as a person reads it on the page
	 * «Staging»: the run, its type, whether its way back had begun
	 * (on_way_back()), its last step, and each step left begun with the time
	 * it was begun (the time of the interruption), and each step of the way
	 * back with its state (a way back of the code that stands still, z2 of
	 * admin_close(): a step of it done since the page was loaded gives
	 * another print). A way back begun since, a step run or interrupted
	 * since, gives another print; a status asked in between (touch()) does
	 * not.
	 *
	 * @param array   $run   Run.
	 * @param array[] $steps Its steps (steps()).
	 * @return string SHA-256.
	 */
	public static function interruption_print( array $run, array $steps ) {
		$begun   = array();
		$reverts = array();
		$last    = 0;
		foreach ( $steps as $step ) {
			$last = max( $last, (int) $step['seq'] );
			if ( 'begun' === $step['state'] ) {
				$begun[] = array( (int) $step['seq'], (string) $step['op'], (int) $step['time'] );
			}
			if ( 'revert' === $step['op'] ) {
				$reverts[] = array( (int) $step['seq'], (string) $step['state'] );
			}
		}
		return hash(
			'sha256',
			AB_MCP_Sync_Canon::encode(
				array(
					'back'    => self::on_way_back( $run, $steps ),
					'begun'   => $begun,
					'last'    => $last,
					'reverts' => $reverts,
					'run'     => (int) $run['run_id'],
					'type'    => (string) $run['type'],
				)
			)
		);
	}

	/**
	 * The pair of a step of the way back: the pair of the step it takes back
	 * (its own pair_id is set only as it ends), read through the one reader
	 * of the way back (wrote()): what does not read back is its refusal,
	 * never no pair (belege/z5r-leser-zettel.md, S7). Null for another step,
	 * or where the step taken back is gone or names none.
	 *
	 * @param array $run  Run.
	 * @param array $step Step (op revert; parts: forward_run, forward_seq).
	 * @return int|null|WP_Error
	 */
	public static function pair_of_revert_step( array $run, array $step ) {
		$took    = 'revert' === $step['op'] ? self::wrote( $run, $step ) : null;
		$forward = is_array( $took ) ? $took['record'] : null;
		if ( ! is_array( $forward ) ) {
			return is_wp_error( $took ) ? $took : null;
		}
		if ( null !== $forward['pair_id'] ) {
			return (int) $forward['pair_id'];
		}
		return is_array( $forward['parts'] ) && isset( $forward['parts']['object']['pair_id'] ) && null !== $forward['parts']['object']['pair_id'] ? (int) $forward['parts']['object']['pair_id'] : null;
	}

	/* --------------------------------------------------------- ownership */

	/**
	 * Why the current account over this connection does not own a run, or
	 * null where it does (decision 15: next, step, status and abort are for
	 * the same account over the same connection). A run the person began is
	 * refused with its way on the page (AB_MCP_Sync_AI_Run::person_open()).
	 *
	 * @param array $run Run.
	 * @return WP_Error|null
	 */
	public static function owner_refusal( array $run ) {
		if ( (int) $run['user_id'] !== (int) get_current_user_id() || ! hash_equals( (string) $run['connection'], self::connection() ) ) {
			require_once __DIR__ . '/class-sync-ai-run.php';
			if ( AB_MCP_Sync_AI_Run::of_person( $run ) ) {
				// A run the person began goes on on the page only (H1).
				return new WP_Error( 'ab_mcp_sync_run_foreign', AB_MCP_Sync_AI_Run::person_open( $run ), array( 'run_id' => (int) $run['run_id'] ) );
			}
			/* translators: %d: run number. */
			return new WP_Error( 'ab_mcp_sync_run_foreign', sprintf( __( 'The run %d belongs to another account or connection, and only the one that made it goes on with it, asks its status or aborts it. Use that connection, or wait until the run is closed; a person with manage_options sees it on the page AlphaBridge → Staging.', 'alphabridge-mcp' ), (int) $run['run_id'] ), array( 'run_id' => (int) $run['run_id'] ) );
		}
		return null;
	}

	/**
	 * The connection of the call, as a run is bound to it (decision 15): a
	 * hash of AB_MCP_Staging_Gate::connection().
	 *
	 * @return string
	 */
	public static function connection() {
		$conn = AB_MCP_Staging_Gate::connection();
		return hash( 'sha256', 'ab-sync-run|' . $conn['kind'] . ':' . $conn['id'] );
	}

	/* ----------------------------------------------------------- shapes */

	/**
	 * A row of runs as the callers read it: numbers as ints, budget and
	 * plan decoded (records()).
	 *
	 * @param array $raw Row.
	 * @return array
	 */
	public static function decode( array $raw ) {
		foreach ( self::INT_COLUMNS as $column ) {
			if ( array_key_exists( $column, $raw ) ) {
				$raw[ $column ] = null === $raw[ $column ] ? null : (int) $raw[ $column ];
			}
		}
		return self::records( $raw, array( 'budget', 'plan' ) );
	}

	/**
	 * A row of steps as the callers read it: depends, the journal (parts)
	 * and the result decoded (records()).
	 *
	 * @param array $raw Row.
	 * @return array
	 */
	public static function decode_step( array $raw ) {
		foreach ( array( 'run_id', 'seq', 'phase', 'time' ) as $column ) {
			$raw[ $column ] = (int) $raw[ $column ];
		}
		$raw['pair_id'] = null === $raw['pair_id'] ? null : (int) $raw['pair_id'];
		$raw            = self::records( $raw, array( 'depends', 'parts', 'result' ) );
		$raw['depends'] = is_array( $raw['depends'] ) ? array_map( 'intval', $raw['depends'] ) : array();
		return $raw;
	}

	/**
	 * The records of a row as encode_json() wrote them, read back through
	 * AB_MCP_Sync_Canon::decode(), its inverse: bytes that are no UTF-8,
	 * which AB_MCP_Sync_Canon::encode() writes as {"~b":"<base64>"} (a meta
	 * key such as note\xE9 in the name of a part, meta:note\xE9, a value of
	 * the identity of an object), come back as their bytes (GitHub Codex
	 * round 8 on free#137, P2: json_decode() alone left the marker, an array,
	 * as the name of the part; put_back() left the part out and
	 * revert_boundary() ended on a TypeError, the way back interrupted). A
	 * record whose markers do not read back (no writer of this version
	 * writes one: a float, a set or a key that is no UTF-8 is in no record
	 * of a run) is read as absent (null) and named in unread, fail closed:
	 * nothing is decided on it (AB_MCP_Sync_Engine::fresh(), the plan of the
	 * way back).
	 *
	 * @param array    $raw     Row.
	 * @param string[] $columns The columns of records.
	 * @return array The row, with unread where a record did not read back.
	 */
	private static function records( array $raw, array $columns ) {
		foreach ( $columns as $column ) {
			$text           = isset( $raw[ $column ] ) && is_string( $raw[ $column ] ) ? $raw[ $column ] : null;
			$raw[ $column ] = null === $text ? null : AB_MCP_Sync_Canon::decode( $text, 64 );
			if ( null !== $text && null === $raw[ $column ] && 'null' !== trim( $text ) ) {
				$raw['unread'][] = $column;
			}
		}
		return $raw;
	}

	/**
	 * What a run shows of itself (status): the run without its plan, with
	 * its steps, each with its journal, and the rests it left.
	 *
	 * A caller that derives more from the same steps (the page «Staging»:
	 * the journal and the print of the interruption of its form) passes the
	 * steps it read, so that both come from one reading (Codex round 2 of
	 * branch 12, A).
	 *
	 * @param array        $run   Run.
	 * @param array[]|null $steps Its steps as read (steps()); null to read them here.
	 * @return array|WP_Error
	 */
	public static function shown( array $run, $steps = null ) {
		$steps = is_array( $steps ) ? $steps : self::steps( (int) $run['run_id'] );
		if ( is_wp_error( $steps ) ) {
			return $steps;
		}
		$out   = array(
			'run_id'            => (int) $run['run_id'],
			'type'              => $run['type'],
			'state'             => $run['state'],
			'report_hash'       => $run['report_hash'],
			'created'           => (int) $run['created'],
			'updated'           => (int) $run['updated'],
			'closed'            => (int) $run['closed'],
			'heartbeat'         => (int) $run['heartbeat'],
			'calls'             => (int) $run['calls'],
			'duration'          => self::duration( $run ),
			'forward_closed_at' => (int) $run['forward_closed_at'],
			'keep_until'        => (int) $run['keep_until'],
			'steps'             => array(),
			'counts'            => array_fill_keys( self::STEP_STATES, 0 ),
			'rests'             => array(),
			'unclear'           => array(),
		);
		if ( in_array( $run['state'], AB_MCP_Sync_Schema::CLOSED, true ) && 0 === (int) $run['keep_until'] ) {
			// No period stored at the close (the days of the filter or the
			// time of the close were not known, AB_MCP_Sync_Schema::
			// keep_until(); or a row of before the periods): the clean-up
			// keeps its backups as long as the run is there (Behebung 3).
			$out['retention'] = __( 'This run has no stored period for its backups: the days of the filter ab_mcp_staging_backup_days (a whole number from 0 to 3650) or the time of its close could not be read when it closed, or it closed before such periods were stored. So the clean-up keeps its backups as long as the run is there. Check that the code that hooks ab_mcp_staging_backup_days returns a whole number of days from 0 to 3650.', 'alphabridge-mcp' );
		}
		foreach ( $steps as $step ) {
			// A state of an earlier build (restored) counts under its own name.
			if ( ! isset( $out['counts'][ $step['state'] ] ) ) {
				$out['counts'][ $step['state'] ] = 0;
			}
			++$out['counts'][ $step['state'] ];
			$shown = array(
				'seq'     => (int) $step['seq'],
				'op'      => $step['op'],
				'phase'   => (int) $step['phase'],
				'state'   => $step['state'],
				'depends' => $step['depends'],
				'pair_id' => $step['pair_id'],
				'parts'   => is_array( $step['parts'] ) ? self::parts_shown( $step['parts'] ) : null,
				'result'  => $step['result'],
				'time'    => (int) $step['time'],
			);
			if ( isset( $step['unread'] ) ) {
				// A record that did not read back as it was written (records()).
				$shown['unread'] = $step['unread'];
			}
			$out['steps'][] = $shown;
			if ( is_array( $step['result'] ) && isset( $step['result']['rest'] ) ) {
				$out['rests'][] = $step['result']['rest'];
			}
			if ( 'unclear' === $step['state'] ) {
				$out['unclear'][] = (int) $step['seq'];
			}
		}
		$out['steps'] = self::cap_values( $out['steps'] );
		return $out;
	}

	/**
	 * The journal of a step as shown: each part with its name and states,
	 * hashes and the name of its backup; of values only value_before, the
	 * value a part left held before the step (from the backup, short, never
	 * a credential: AB_MCP_Sync_Post_Writer::before_value()).
	 *
	 * @param array $parts Journal.
	 * @return array
	 */
	private static function parts_shown( array $parts ) {
		$out = array();
		foreach ( isset( $parts['parts'] ) && is_array( $parts['parts'] ) ? $parts['parts'] : array() as $part ) {
			$out[] = array_intersect_key( (array) $part, array_flip( array( 'part', 'state', 'before', 'target', 'after', 'own', 'own_after', 'deviated', 'value_before', 'value_rules', 'backup', 'way', 'note' ) ) );
		}
		$shown = array(
			'object' => isset( $parts['object'] ) ? $parts['object'] : null,
			'backup' => isset( $parts['backup'] ) && is_array( $parts['backup'] ) ? array_intersect_key( $parts['backup'], array_flip( array( 'name', 'sha256', 'bytes', 'absent' ) ) ) : null,
			'parts'  => $out,
		);
		// The files of an attachment (branch 10): each with its path, hash,
		// size, state and whether the run laid it (own).
		if ( isset( $parts['files'] ) && is_array( $parts['files'] ) ) {
			$shown['files'] = array();
			foreach ( $parts['files'] as $file ) {
				$shown['files'][] = array_intersect_key( (array) $file, array_flip( array( 'path', 'sha256', 'size', 'state', 'own', 'note' ) ) );
			}
		}
		return $shown;
	}

	/**
	 * The values before one answer carries, capped at ANSWER_VALUE_BYTES in
	 * all: the newest steps keep theirs first (the step that just ran is
	 * the last one), the older ones say so (value_cut()) once the budget is
	 * spent. Read in the parts of the journal (parts.parts) and in the
	 * outcome of a step of the way back (result.parts).
	 *
	 * @param array $steps The steps as shown().
	 * @return array
	 */
	public static function cap_values( array $steps ) {
		$budget = self::ANSWER_VALUE_BYTES;
		for ( $s = count( $steps ) - 1; $s >= 0; $s-- ) {
			foreach ( array( 'parts', 'result' ) as $where ) {
				if ( ! isset( $steps[ $s ][ $where ]['parts'] ) || ! is_array( $steps[ $s ][ $where ]['parts'] ) ) {
					continue;
				}
				foreach ( $steps[ $s ][ $where ]['parts'] as $p => $part ) {
					if ( ! is_array( $part ) || ! isset( $part['value_before'] ) || ! is_string( $part['value_before'] ) ) {
						continue;
					}
					// Checked once more as it leaves, in the journal and in the
					// outcome of a step of the way back (Codex round 9).
					$part['value_before']                                 = AB_MCP_Sync_Post_Writer::checked_before( $part['value_before'], isset( $part['value_rules'] ) ? (int) $part['value_rules'] : null );
					$steps[ $s ][ $where ]['parts'][ $p ]['value_before'] = $part['value_before'];
					$bytes = strlen( $part['value_before'] );
					if ( $bytes <= $budget ) {
						$budget -= $bytes;
						continue;
					}
					// The mark counts as well; past the budget even for it, the
					// value is left out of the answer (Codex round 8).
					$cut = self::value_cut();
					if ( strlen( $cut ) <= $budget ) {
						$steps[ $s ][ $where ]['parts'][ $p ]['value_before'] = $cut;
						$budget -= strlen( $cut );
					} else {
						unset( $steps[ $s ][ $where ]['parts'][ $p ]['value_before'] );
					}
				}
			}
		}
		return $steps;
	}

	/* ------------------------------------------------------------ private */

	/**
	 * @param int   $run_id Run.
	 * @param int   $seq    Step.
	 * @param array $step   Step as create() takes it.
	 * @return true|WP_Error
	 */
	private static function insert_step( $run_id, $seq, array $step ) {
		if ( ! isset( $step['op'] ) || ! in_array( $step['op'], self::OPS, true ) ) {
			/* translators: %d: step. */
			return new WP_Error( 'ab_mcp_sync_run_invalid', sprintf( __( 'Step %d has no operation of check, write, post, verify or revert. Pass one of them.', 'alphabridge-mcp' ), (int) $seq ) );
		}
		$depends = isset( $step['depends'] ) && is_array( $step['depends'] ) ? array_values( array_map( 'intval', $step['depends'] ) ) : array();
		$parts   = self::encode_json( isset( $step['parts'] ) ? $step['parts'] : null, self::MAX_PARTS );
		if ( is_wp_error( $parts ) ) {
			return $parts;
		}
		$result = self::encode_json( isset( $step['result'] ) ? $step['result'] : null, self::MAX_PARTS );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		global $wpdb;
		$row     = array(
			'run_id'      => (int) $run_id,
			'seq'         => (int) $seq,
			'pair_id'     => isset( $step['pair_id'] ) && null !== $step['pair_id'] ? (int) $step['pair_id'] : null,
			'op'          => (string) $step['op'],
			'phase'       => isset( $step['phase'] ) ? (int) $step['phase'] : 0,
			'depends'     => (string) wp_json_encode( $depends ),
			'state'       => 'planned',
			'parts'       => $parts,
			'pair_before' => null,
			'result'      => $result,
			'time'        => self::now(),
		);
		if ( null === $row['time'] ) {
			return self::clock_unknown();
		}
		$formats = array( '%d', '%d', null === $row['pair_id'] ? null : '%d', '%s', '%d', '%s', '%s', null === $parts ? null : '%s', null, null === $result ? null : '%s', '%d' );
		$done    = $wpdb->insert( AB_MCP_Sync_Schema::table( 'steps' ), $row, $formats );
		return false === $done ? self::db_error() : true;
	}

	/**
	 * @param mixed $value Value.
	 * @param int   $max   Bytes at most.
	 * @return string|null|WP_Error JSON in the one spelling of the canon; null for null.
	 */
	private static function encode_json( $value, $max ) {
		if ( null === $value ) {
			return null;
		}
		$json = AB_MCP_Sync_Canon::encode( $value );
		if ( '' === $json ) {
			return new WP_Error( 'ab_mcp_sync_run_invalid', __( 'A value of the run cannot be written as JSON. Pass values JSON can hold.', 'alphabridge-mcp' ) );
		}
		if ( strlen( $json ) > $max ) {
			/* translators: 1: the most bytes a record holds, 2: the bytes this one would hold. */
			return new WP_Error( 'ab_mcp_sync_run_too_large', sprintf( __( 'A record of the run holds at most %1$d bytes as stored, and this one would hold %2$d. Choose fewer objects for one run.', 'alphabridge-mcp' ), $max, strlen( $json ) ) );
		}
		return $json;
	}

	/**
	 * @param array $open The run that is not closed.
	 * @return WP_Error
	 */
	private static function another_open( array $open ) {
		$none = 'interrupted' === $open['state'] ? self::no_way_b( $open ) : null;
		$way  = 'interrupted' === $open['state']
			? ( null === $none ? __( 'It was interrupted (a step began and its request ended): a person closes it as checked on the page AlphaBridge → Staging after reading its journal, or wp_site_revert with its run_id takes its own parts back; then a new run can begin.', 'alphabridge-mcp' ) : __( 'It was interrupted (a step began and its request ended): a person closes it as checked on the page AlphaBridge → Staging after reading its journal; then a new run can begin.', 'alphabridge-mcp' ) . ' ' . $none )
			: __( 'Go on with it (wp_site_push action=next or action=status with its run_id), abort it (action=abort), or wait until it is closed; then a new run can begin.', 'alphabridge-mcp' );
		return new WP_Error(
			'ab_mcp_sync_run_open',
			/* translators: 1: run number, 2: its type (push or revert), 3: its state, as the tools name them, 4: a whole sentence with the way on. */
			sprintf( __( 'This site has a run that is not closed (run %1$d, %2$s, state %3$s), and at most one run per site is open at a time. Ask for its status (wp_site_push action=status). %4$s', 'alphabridge-mcp' ), (int) $open['run_id'], $open['type'], $open['state'], $way ),
			array(
				'run_id' => (int) $open['run_id'],
				'state'  => $open['state'],
				'type'   => $open['type'],
			)
		);
	}

	/**
	 * @param int $run_id Run.
	 * @return WP_Error
	 */
	public static function unknown( $run_id ) {
		require_once __DIR__ . '/class-sync-ai-run.php';
		return new WP_Error(
			'ab_mcp_sync_run_unknown',
			AB_MCP_Sync_AI_Run::allowed()
				/* translators: %d: run number. */
				? sprintf( __( 'This site has no run %d. Ask for the runs with wp_site_push action=status without a run_id (the open run), or plan one (action=plan).', 'alphabridge-mcp' ), (int) $run_id )
				/* translators: %d: run number. */
				: sprintf( __( 'This site has no run %d. Ask for the runs with wp_site_push action=status without a run_id (the open run); in this edition a takeover begins with the person on the page AlphaBridge → Staging.', 'alphabridge-mcp' ), (int) $run_id )
		);
	}

	/**
	 * @return true|WP_Error Whether the tables can be used.
	 */
	private static function ready() {
		$status = AB_MCP_Sync_Schema::status();
		if ( $status['available'] ) {
			return true;
		}
		/* translators: %s: why the tables are not available, as the code names it (missing, multisite, …). */
		return new WP_Error( 'ab_mcp_staging_unavailable', sprintf( __( 'The tables of the takeover are not available on this site (%s): no run begins. Deactivate and activate AlphaBridge in wp-admin so the tables are made, then call again. This works once the database user of WordPress may create tables.', 'alphabridge-mcp' ), (string) $status['reason'] ), array( 'reason' => $status['reason'] ) );
	}

	/**
	 * @return WP_Error The database refused a read or write.
	 */
	private static function db_error() {
		global $wpdb;
		return new WP_Error( 'ab_mcp_sync_run_db', __( 'The database refused a read or write of the runs of the takeover; nothing more was changed. Try again; if it keeps failing, the database error log names the cause.', 'alphabridge-mcp' ), array( 'db_error' => is_object( $wpdb ) && isset( $wpdb->last_error ) ? (string) $wpdb->last_error : '' ) );
	}

	/**
	 * The time of the runs, in the form of its row of AB_MCP_Store_Inputs::
	 * TABLE (period.clock): what the clock of the tests gives, time()
	 * otherwise; null where the clock gives no whole number of 1 or more
	 * (Behebung 4, B2/B3: no cast, so no period is made of a time that is
	 * not known).
	 *
	 * @return int|null Seconds.
	 */
	public static function now() {
		return AB_MCP_Store_Inputs::read( 'period.clock', null !== self::$clock ? call_user_func( self::$clock ) : time() );
	}

	/**
	 * The refusal where the clock gives no time: nothing is written.
	 *
	 * @return WP_Error
	 */
	public static function clock_unknown() {
		return new WP_Error( 'ab_mcp_sync_run_clock', __( 'The clock of the takeover gives no time (a whole number of seconds), so nothing of the run was written. Try again; if it keeps failing, check the code that sets the clock of AB_MCP_Sync_Run.', 'alphabridge-mcp' ) );
	}

	/**
	 * Seconds a run took or takes so far, null where the clock gives no time.
	 *
	 * @param array $run Run.
	 * @return int|null
	 */
	private static function duration( array $run ) {
		$end = (int) $run['closed'] > 0 ? (int) $run['closed'] : self::now();
		return null === $end ? null : $end - (int) $run['created'];
	}

	/**
	 * The time of day (UTC) the lock of AB_MCP_Change_Lock is taken over at,
	 * as a message shows it: from the value of its row as the current site
	 * reads it (lock_since(), get_option()), by the one rule of the lock
	 * (AB_MCP_Change_Lock::taken_over_at(), C1); for a value that names no
	 * time, as a lock taken at $now; "--:--" where the clock gives no time
	 * either. The lock lies on the main site of a network, so another site
	 * of it can read another time here than that of the lock.
	 *
	 * @param int|null $now The clock (self::now() of the caller).
	 * @return string
	 */
	private static function time_of_day( $now ) {
		self::lock_since( $value );
		$at = AB_MCP_Change_Lock::taken_over_at( $value ) ?? AB_MCP_Change_Lock::taken_over_at( (string) $now );
		return null === $at ? '--:--' : gmdate( 'H:i', $at );
	}
}
