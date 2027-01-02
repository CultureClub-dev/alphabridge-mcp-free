<?php
/**
 * The engine of a run (Z8, decisions 15 to 20, 23, 32 and 33 of the plan of
 * 01.11.2026; branch 8): one step per call, in the order of the plan, each
 * step a write boundary of its own.
 *
 * THE STEPS of a run of wp_site_push (decision 16): phase 1, the check of
 * everything before the first write (run_check(): the means, the booking
 * of the store, the lock available, the packages of objects against the
 * report, every target as it is now, the rights, the status WordPress would
 * store, the rule of this version for each object; one deviation closes
 * the run as aborted before anything is written); phase 5, one write step
 * per object in the order of the graph (a step whose dependency is not
 * done is skipped, «waits for»; a step remove takes a font removed on
 * staging out through its writer, boundary_out(), Z8b limit 10); phase 7, the caches (run_post()); phase 8,
 * the check of the run (run_verify(), over calls as the check: the hash of
 * each written pair against its target, a sample of a published object
 * answering 200 with the title of the object, the PHP probe passing whole,
 * the error log without new lines), which closes the run as done or with
 * findings; a qualified close marks forward_closed_at where every write
 * step was written (decision 20).
 *
 * ONE LOCK PER CALL (decision 18; the decision of 07.11.2026 evening,
 * Variante A): next() and abort() run under the lock of the write boundary
 * for the whole call (AB_MCP_Sync_Run::under_lock(); another request holding
 * it: refused as busy, nothing read or written), read the run under it once
 * (fresh(): in the state the caller read it in, settled) and decide only
 * then; whatever the call does to the run on the way (a step, the close of
 * the check, of the run, of the way back) is done under that lock.
 *
 * THE WRITE BOUNDARY (decision 17, run_write()): under the lock of the call,
 * the step begun with the snapshot of its pair; the takeover lock
 * of the objects (AB_MCP_Sync_Guard); the target and the rights checked
 * again; the backup kept and read back (AB_MCP_Sync_Backup); the journal
 * written ahead of every part (the row, each meta key, each taxonomy: its
 * hash before, its target, its backup, its state), then each part written
 * through the kind (AB_MCP_Sync_Post_Writer), read right before the call
 * and read back from the rows under the same lock after it (pre, post):
 * the step owns a part only where its own call changed it (own, own_after
 * the hash read back; write_parts()), never by the state of the part; the
 * object as a whole read back against the target (the mapped staging form
 * with the confirmed choice); then the pair takes its new bases (or is
 * made, for a new object), the step is done, the guard and the lock go.
 *
 * THE ONE BOUNDARY (the decision of 07.11.2026, «A mit altem Wert»;
 * boundary C of GRENZEN-LAUF.md; deviated()): where anything of the object
 * deviates within the step (another hand changed a part: a hook of this
 * site, a writer on a way the lock does not refuse; a call of the step's
 * own was refused or failed; a part reads back other than the call was to
 * write; the object as a whole does not hash to its target), nothing of
 * the object is put back by itself, neither within the boundary nor by the
 * way back: every part that is not as the backup is left as it is, with
 * the value it held before (value_before, from the backup, never a
 * credential), the object carries the mark (object.deviated, with the part
 * and why), the step is unclear and so is the pair; a person checks the
 * object in wp-admin and aligns the pair. The backup stays (decision 20).
 * Before, the step turned within the boundary and put its own parts back,
 * and every round of Codex since round 2 found a new way in which that turn
 * or the way back took a part back that was not provably the step's own.
 *
 * A request that ends in a boundary leaves the step begun:
 * AB_MCP_Sync_Run::settle() makes the run interrupted once the lock is no
 * longer held (decision 18); an interruption is no deviation of the object.
 *
 * THE WAY BACK (decision 23, run_revert()): for one write step of the run
 * (or of a closed run, a run of the type revert), each part of its journal
 * decided right before its turn on the state read then (put_back(), with
 * decide() the one place of the rule): put back where its hash now is
 * own_after, the hash the step read back after its own call changed the
 * part, nothing where it is the hash of the backup, left and named with its
 * value before otherwise (a part of an object that deviated always, a part
 * never read back always: a hash equal to the target proves no ownership);
 * the row first, then the meta, then the terms, and every part read again
 * against the backup after that; a new object stays as a rest, its pair
 * residual (rule 0), unless its writer takes it out where it is still as
 * its step left it and the preview named it (revert_new(), Z8b limit 15);
 * an object a step remove took out is laid in again by its writer where
 * the preview named it (revert_out(), Z8b limit 10);
 * the pair of a restored object
 * goes back to its snapshot. A run of the way back closes as reverted, or
 * with findings where rests or parts left remain.
 *
 * ANSWERS (decision 32): the step with its result and journal as fields; a
 * WP_Error only for the refusal of the whole call.
 *
 * MESSAGES: the refusals, the messages, findings and notes of the journal
 * and the reasons of the way back are in gettext, in the language of the
 * site, translated as they arise and stored so (a diagnosis: nothing
 * compares, hashes, parses or keys on them; the decisions run on states,
 * codes and hashes). Each names the way. The codes, states, kinds, names
 * of parts and parameters stay as the tools name them, and the hints of
 * next, which address the assistant, stay English as the server
 * instructions.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-sync-run.php';
require_once __DIR__ . '/class-sync-backup.php';
require_once __DIR__ . '/class-sync-said.php';
require_once __DIR__ . '/class-sync-guard.php';
require_once __DIR__ . '/class-sync-resources.php';
require_once __DIR__ . '/class-sync-write.php';
require_once __DIR__ . '/class-sync-writers.php';
require_once __DIR__ . '/class-sync-import.php';
require_once __DIR__ . '/class-sync-anchor.php';
require_once __DIR__ . '/class-sync-urls.php';
require_once __DIR__ . '/class-sync-inventory.php';
require_once dirname( __DIR__ ) . '/class-store-budget.php';
require_once dirname( __DIR__ ) . '/lifecycle/class-change-lock.php';

/**
 * Class AB_MCP_Sync_Engine
 */
final class AB_MCP_Sync_Engine {

	/** Seconds one call takes at most where the request has no time limit: the work (AB_MCP_Sync_Resources::WORK_MAX) and the reserve. */
	const BUDGET = AB_MCP_Sync_Resources::WORK_MAX + AB_MCP_Sync_Resources::WORK_RESERVE;

	/** Seconds the check and the verification keep for one more object; with less left, the next call goes on. */
	const RESERVE = AB_MCP_Sync_Resources::WORK_RESERVE;

	/** Seconds before the check after the run asks a page once more that a fault of the server may have kept (asked_again()). */
	const PAUSE = 2;

	/** Seconds a page a visitor asked for may still take once a position of a menu moved (pages_end()). */
	const PAGE_SECONDS = 2;

	/**
	 * The kinds of the units of the code whose steps one call of action=next
	 * runs one after the other (Z8b limit 14, more_files()): the files of the
	 * site. A step of any other unit (a plugin, a theme, a must-use file)
	 * runs alone.
	 */
	const FILE_KINDS = array( 'language', 'font', 'upload' );

	/** Steps of files of the site one call of action=next runs at most (Z8b limit 14). */
	const FILE_STEPS = 50;

	/** Seconds a call keeps beyond AB_MCP_Sync_Resources::MIN_TIME before it begins one more step of a file (Z8b limit 14): for its answer and the writes of WordPress it ends with. */
	const FILE_RESERVE = 10;

	/**
	 * Seconds of work the call running now does at most: WORK_MAX with no
	 * time limit of the request, half the limit otherwise
	 * (AB_MCP_Sync_Resources::time_for_call(), set by next(); GitHub Codex
	 * round 3 on free#137). The check and the verification stop here and go
	 * on in the next call.
	 *
	 * @var int
	 */
	private static $work = AB_MCP_Sync_Resources::WORK_MAX;

	/** Bytes of the error log one verification reads at most, counting the lines it gained since the check (error_log_lines_since()). */
	const LOG_BYTES = 16777216;

	/** Bytes of one read of the error log. */
	const LOG_CHUNK = 65536;

	/** The locks of the check before the first write another run may dissolve (falls_for()): the target is not here yet, or is not published here yet, or another object still has the name. */
	const WAITING = '/(?:_unmapped|:slug_collision|^option:page_unpublished)\z/';

	/** The codes of a finding that say nothing of the object: something did not read in that moment. */
	const UNREAD = '/_unread\z/';

	/** The clock: a callable returning seconds (float), null for microtime(). Set by tests only. */
	public static $clock = null;

	/** A probe of a published object: callable( string $url ): array{status:int|null,body:string}|int|null, null for wp_remote_get(). Set by tests only. */
	public static $probe = null;

	/**
	 * The one entrance of the forward way of the code (Z8b branch 5; D5 of
	 * the seam): the name of the class of the operations of the code, which Pro
	 * puts here (admit_code()); no file of Free fills it.
	 * The core never calls the code by a name of its class; where nothing is
	 * here, a step of a run of the code fails and its check names it
	 * (code_item()).
	 *
	 * @var string|null
	 */
	private static $code = null;

	/**
	 * The write side of each kind a run writes (contract A; branch 9): the
	 * class whose static methods prepare, check, write, read back and put
	 * back one object of the kind, with the same names for every kind
	 * (target_of(), precheck(), current(), journal_parts(), write_row(),
	 * write_part(), restore_part(), …). This plugin registers them at the end
	 * of this file (AB_MCP_Sync_Writers; post by its types since Zweig 7, every
	 * other kind whole); the core asks the
	 * registration (writer(), writer_of(), AB_MCP_Sync_Writers::all()), not
	 * this list. A kind or subtype without a writer there is written by no
	 * step (writer() null: the step fails before anything is written). The
	 * kind term and the kinds of the structure of a site (branch 11) are not
	 * on this list: menu (a menu, its term and its positions), menu_item (the
	 * items of a menu), widget_area (a widget area with its instances),
	 * custom_css (the additional CSS of a stylesheet) and option (a core
	 * option), the last three named by a name, not an id (ref_of(),
	 * live_of()). Another plugin registers a writer for each at the action
	 * ab_mcp_sync_writers, and without one no step writes an object of the
	 * kind. The writers of these kinds are in Pro; this plugin registers
	 * none of them.
	 */
	const WRITERS = array(
		'post'        => 'AB_MCP_Sync_Post_Writer',
		'attachment'  => 'AB_MCP_Sync_Attachment_Writer',
	);

	/**
	 * The write side of a kind, or null where no step writes the kind: the
	 * class registered for the subtype, else for the whole kind
	 * (AB_MCP_Sync_Writers::of(), the seam). The subtype has no default
	 * (the seam, stage 2): every call names it, and a call without it fails
	 * loudly; '' (or null) is a line without a subtype, which answers from
	 * the whole kind (the contract of AB_MCP_Sync_Writers).
	 *
	 * @param string      $kind    Kind of the plan (post, term).
	 * @param string|null $subtype Subtype (a post type, a taxonomy, the name of an option; AB_MCP_Sync_Writers::WHOLE, a key of all(), for the whole kind), '' or null for none.
	 * @return string|null The class name.
	 */
	public static function writer( $kind, $subtype ) {
		return AB_MCP_Sync_Writers::of( $kind, (string) $subtype );
	}

	/**
	 * Whether a writer of this site writes the logo
	 * (AB_MCP_Sync_Option_Schema::LOGO): the one of the options says so with a
	 * rule of its own, as an older AlphaBridge Pro neither makes the row of the
	 * logo nor puts it back.
	 *
	 * @return bool
	 */
	public static function writes_logo() {
		return self::seam( self::writer( 'option', AB_MCP_Sync_Option_Schema::LOGO ), 'logo' );
	}

	/**
	 * The write side of the object of a journal (its kind), the post's for a
	 * journal of branch 8 that names no other, by its subtype (subtype_in()):
	 * the class registered for the subtype, else for the whole kind. Also
	 * for the way back (AB_MCP_Sync_Revert::live_ref_of(), row_now()). An entry
	 * of a type of its own a step laid into the trash comes out of it by its row
	 * alone: where nothing writes its type any more, as its plugin or AlphaBridge
	 * Pro is off, by the writer of pages. A term of a taxonomy whose plugin is off
	 * has none, and waits for it as a changed entry does.
	 *
	 * @param array $journal Journal.
	 * @return string|null The class name.
	 */
	public static function writer_of( array $journal ) {
		$kind   = isset( $journal['object']['kind'] ) ? (string) $journal['object']['kind'] : 'post';
		if ( 'term' === $kind && '' !== self::subtype_in( $journal ) && ! isset( AB_MCP_Sync_Kinds::OWNERSHIP[ 'taxonomy:' . self::subtype_in( $journal ) ] ) && ! taxonomy_exists( self::subtype_in( $journal ) ) ) {
			return null;
		}
		$writer = self::writer( $kind, self::subtype_in( $journal ) );
		return null === $writer && 'post' === $kind && ! empty( $journal['object']['trash'] ) && ! AB_MCP_Sync_Out::site( $kind, self::subtype_in( $journal ) ) ? self::WRITERS['post'] : $writer;
	}

	/**
	 * The object of a journal no writer of this installation writes
	 * (writer_of()): its kind and its subtype (subtype_in()), '' where it
	 * has none; null where a writer writes it. Asked by the plan of the way
	 * back (AB_MCP_Sync_Revert), which leaves such a step out.
	 *
	 * @param array $journal Journal.
	 * @return array{kind:string,subtype:string}|null
	 */
	public static function unwritten( array $journal ) {
		if ( null !== self::writer_of( $journal ) ) {
			return null;
		}
		return array(
			'kind'    => (string) ( $journal['object']['kind'] ?? 'post' ),
			'subtype' => self::subtype_in( $journal ),
		);
	}

	/**
	 * The subtype of the object of a journal as the core reads it (D3 of the
	 * seam, as the writers' subtype_of()): its post type, else its taxonomy,
	 * else its name; '' for none and for one that is no string.
	 *
	 * @param array $journal Journal.
	 * @return string
	 */
	private static function subtype_in( array $journal ) {
		$subtype = $journal['object']['identity']['post_type'] ?? $journal['object']['identity']['taxonomy'] ?? $journal['object']['identity']['name'] ?? '';
		return is_string( $subtype ) ? $subtype : '';
	}

	/**
	 * The object of this site a ref of the plan, of a journal or of a result
	 * names, in the form the write side of its kind takes it (branch 11): an
	 * id as an integer (a post, a term, an attachment, a menu and its items),
	 * as before; a name as the writer reads it where the kind names its
	 * objects so (ref_of(): a widget area, the stylesheet of the additional
	 * CSS, an option), null where the ref names none.
	 *
	 * @param string|null $w   The write side of the kind (writer()).
	 * @param mixed       $raw The ref as stored.
	 * @return int|string|null
	 */
	public static function live_of( $w, $raw ) {
		if ( null !== $w && method_exists( $w, 'ref_of' ) ) {
			return $w::ref_of( $raw );
		}
		return (int) $raw;
	}

	/**
	 * Whether live_of() named an object: an id above 0, or a name.
	 *
	 * @param mixed $live_id live_of().
	 * @return bool
	 */
	public static function is_ref( $live_id ) {
		return is_int( $live_id ) ? $live_id > 0 : ( is_string( $live_id ) && '' !== $live_id );
	}

	/* --------------------------------------------------------------- next */

	/**
	 * Run one step of a run: the next one whose dependencies are done, or a
	 * named one (refused while a dependency is open); after a step of a file
	 * of the site, the next ones of files in the same call (more_files(),
	 * Z8b limit 14), never for a named one. The run has to be
	 * open (or reverting for a step of the way back), settled and the
	 * caller's own. The whole call runs under the lock of the write boundary
	 * (AB_MCP_Sync_Run::under_lock(): another request holding it refuses the
	 * call as busy, nothing read or written), and the run is read under it
	 * (fresh()) before anything is decided.
	 *
	 * @param array    $run   The run as the caller read it (AB_MCP_Sync_Run::get()).
	 * @param int|null $named The seq of the step to run; null for the next.
	 * @return array|WP_Error The answer (answer()).
	 */
	public static function next( array $run, $named = null ) {
		return AB_MCP_Sync_Run::under_lock(
			static function () use ( $run, $named ) {
				$fresh = self::fresh( $run );
				return is_wp_error( $fresh ) ? $fresh : self::step_of_call( $fresh, $named );
			},
			/* translators: %d: run number. */
			sprintf( __( 'Run %d takes no step.', 'alphabridge-mcp' ), (int) $run['run_id'] )
		);
	}

	/**
	 * The run as it is under the lock of the call, the one place that reads
	 * it for the decision (decision 18; the decision of 07.11.2026 evening,
	 * Variante A): in the state the caller read it in, or nothing is written
	 * (a request that read the run before another call closed, aborted,
	 * settled or led it on must not write into it; GitHub Codex rounds 4 and
	 * 6 on free#137), and settled under the lock: a step a request that
	 * ended left begun makes it interrupted here, refused with both ways.
	 * Before, each boundary read the run again (still()), and the check
	 * before the first write, the caches, the check of the run and the close
	 * of the way back did not.
	 *
	 * @param array $run The run as the caller read it.
	 * @return array|WP_Error The run as it is now.
	 */
	private static function fresh( array $run ) {
		$now = AB_MCP_Sync_Run::get( (int) $run['run_id'] );
		if ( ! is_array( $now ) ) {
			return is_wp_error( $now ) ? $now : AB_MCP_Sync_Run::unknown( (int) $run['run_id'] );
		}
		if ( isset( $now['unread'] ) ) {
			// A record of the run that does not read back as it was written
			// (AB_MCP_Sync_Run::records()): nothing is decided on it.
			/* translators: 1: run number, 2: the fields of its record that do not read back, as the tools name them (plan, budget, …), separated by commas. */
			return new WP_Error( 'ab_mcp_sync_run_unread', AB_MCP_Guidance::with_cause( sprintf( __( 'Run %1$d is not changed: its record (%2$s) does not read back as it was written (a marker of its bytes that does not hold), so nothing of the run is decided on it. That record is damaged. Check the objects of the run by hand in wp-admin.', 'alphabridge-mcp' ), (int) $run['run_id'], implode( ', ', $now['unread'] ) ), 'record', AB_MCP_Sync_Schema::table( 'runs' ) ) );
		}
		if ( (string) $now['state'] !== (string) $run['state'] ) {
			/* translators: 1: run number, 2: its state as this call read it, 3: its state now; both as the tools name them (open, interrupted, …). */
			return new WP_Error( 'ab_mcp_sync_run_state', sprintf( __( 'Run %1$d was %2$s when this call read it and is %3$s now (another call moved it in between): nothing was written, its steps stay as they are. Ask for the status of the run (wp_site_push action=status) and go on from there.', 'alphabridge-mcp' ), (int) $run['run_id'], (string) $run['state'], (string) $now['state'] ) );
		}
		$now = AB_MCP_Sync_Run::settle( $now );
		if ( is_wp_error( $now ) ) {
			return $now;
		}
		return 'interrupted' === $now['state'] ? AB_MCP_Sync_Run::interrupted_refusal( $now ) : $now;
	}

	/**
	 * next() under the lock, on the run as fresh() read it.
	 *
	 * @param array    $run   The run, read under the lock.
	 * @param int|null $named The seq of the step to run; null for the next.
	 * @return array|WP_Error The answer (answer()).
	 */
	private static function step_of_call( array $run, $named ) {
		$started = self::now();
		// The time of this request: raised where set_time_limit() takes, the
		// work of the call derived from the limit it has (GitHub Codex round 3
		// on free#137, P2: before, the loops worked 50 s under a limit of 30).
		$time       = AB_MCP_Sync_Resources::time_for_call();
		self::$work = (int) $time['budget'];
		$steps      = AB_MCP_Sync_Run::steps( (int) $run['run_id'] );
		if ( is_wp_error( $steps ) ) {
			return $steps;
		}
		$ctx = self::context( $run );
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}
		$picked = self::pick( $run, $steps, $named );
		if ( is_wp_error( $picked ) ) {
			return $picked;
		}
		if ( null === $picked ) {
			// Nothing left to run: a run of the way back closes here.
			if ( 'reverting' === $run['state'] || 'revert' === $run['type'] ) {
				$closed = self::close_revert( $run );
				if ( is_wp_error( $closed ) ) {
					return $closed;
				}
				return self::answer( $closed, null, $started, self::closed_note( $closed ) );
			}
			return self::answer( $run, null, $started, __( 'No step is left to run: the run is closed, or every remaining step waits on one that was skipped or failed (see the steps in status).', 'alphabridge-mcp' ) );
		}
		// A write step and a step of the way back mutate under the lock, with
		// their backup and journal: a request whose time limit does not carry
		// one (under AB_MCP_Sync_Resources::MIN_TIME, not raised) does not run
		// it, with the way; the step stays planned, nothing is written. The
		// check and the verification read and go on with the smaller work.
		if ( in_array( $picked['op'], array( 'write', 'revert' ), true ) && ! $time['writes'] ) {
			return new WP_Error(
				'ab_mcp_sync_run_time',
				/* translators: 1: step number, 2: the PHP time limit of this request in seconds, 3: the seconds a step that writes needs. */
				sprintf( __( 'Step %1$d is not run: the PHP time limit of this request is %2$d s (set_time_limit() did not raise it), and one step that writes needs up to %3$d s; a step ended by the limit halfway would leave the object in between. Nothing was written; the step stays planned. Raise max_execution_time to at least %3$d s in the settings of your hosting (at Infomaniak under Advanced → PHP | Apache), or let set_time_limit() take, then call again.', 'alphabridge-mcp' ), (int) $picked['seq'], (int) $time['limit'], AB_MCP_Sync_Resources::MIN_TIME ),
				array( 'time' => $time )
			);
		}
		$done = self::run_one( $run, $picked, $ctx, $started );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		$now  = AB_MCP_Sync_Run::get( (int) $run['run_id'] );
		$step = AB_MCP_Sync_Run::step( (int) $run['run_id'], (int) $picked['seq'] );
		$next = (string) $done['next'];
		// Z8b limit 14: after a step of a file that is done, the next steps
		// of files in the same call, never for a step named (action=step).
		if ( null === $named ) {
			list( $now, $step, $next ) = self::more_files( $run, $picked, $ctx, $started, $time, array( $now, $step, $next ) );
		}
		// A run of the way back closes once no step is left.
		if ( is_array( $now ) && ( 'reverting' === $now['state'] || ( 'revert' === $now['type'] && 'open' === $now['state'] ) ) && null === self::pick( $now, AB_MCP_Sync_Run::steps( (int) $run['run_id'] ), null, true ) ) {
			$closed = self::close_revert( $now );
			if ( ! is_wp_error( $closed ) ) {
				$now   = $closed;
				$next .= ' ' . self::closed_note( $closed );
			}
		}
		return self::answer( is_array( $now ) ? $now : $run, is_array( $step ) ? $step : null, $started, $next );
	}

	/**
	 * One step of a call, by its operation (step_of_call(), more_files()).
	 *
	 * @param array $run     The run, read under the lock.
	 * @param array $step    The step to run.
	 * @param array $ctx     context().
	 * @param float $started When the call began.
	 * @return array|WP_Error next.
	 */
	private static function run_one( array $run, array $step, array $ctx, $started ) {
		switch ( $step['op'] ) {
			case 'check':
				return self::run_check( $run, $step, $ctx, $started );
			case 'write':
				return self::run_write( $run, $step, $ctx );
			case 'post':
				return self::run_post( $run, $step, $ctx, $started );
			case 'verify':
				return self::run_verify( $run, $step, $ctx, $started );
			case 'revert':
				return self::run_revert( $run, $step, $ctx );
		}
		/* translators: %d: step number. */
		return new WP_Error( 'ab_mcp_sync_run_invalid', sprintf( __( 'Step %d has an operation this version does not run. Ask for the status of the run (wp_site_push action=status).', 'alphabridge-mcp' ), (int) $step['seq'] ) );
	}

	/**
	 * Z8b limit 14 (the steering 14.12. 07:35, (3)): after a step of a file
	 * of the site that is done (file_step(): the stage or swap of a language,
	 * font or upload file, or its step of the way back, where the entrance
	 * of the code promises it, files_promised()), the call runs the
	 * next step that is ready where it is one of a file too, and so on, each
	 * as a step of its own (run_one(): under the lock of the call, with its
	 * backup, journal and way back; no step bundles them), at most FILE_STEPS
	 * in a call and only while the time of the call carries one more
	 * (carries_more()). Any other step ends the series and runs in the next
	 * call, alone, as does a step after a step that was not done. A further
	 * step that answers an error ends the call with the answer of the steps
	 * done and the sentence of that error.
	 *
	 * @param array $run     The run as the call read it under the lock.
	 * @param array $first   The step the call ran first, as it was picked.
	 * @param array $ctx     context().
	 * @param float $started When the call began.
	 * @param array $time    AB_MCP_Sync_Resources::time_for_call().
	 * @param array $last    The run and the step as read after the first step, and its next.
	 * @return array The same three after the last step the call ran.
	 */
	private static function more_files( array $run, array $first, array $ctx, $started, array $time, array $last ) {
		list( $now, $step, $next ) = $last;
		$ran                       = 1;
		$of                        = $first;
		while ( $ran < self::FILE_STEPS && is_array( $now ) && ! isset( $now['unread'] ) && $now['state'] === $run['state'] && is_array( $step ) && 'done' === $step['state'] && self::carries_more( $time, $started ) && self::file_step( $now, $of ) ) {
			$steps = AB_MCP_Sync_Run::steps( (int) $run['run_id'] );
			$of    = is_array( $steps ) ? self::pick( $now, $steps, null ) : null;
			// The pick and the plan it read took time of their own (Codex on
			// F3): the rest of the call is checked again right before the
			// step begins, a step of the way back as well.
			if ( ! is_array( $of ) || ! self::file_step( $now, $of ) || ! self::carries_more( $time, $started ) ) {
				break;
			}
			$done = self::run_one( $now, $of, $ctx, $started );
			if ( is_wp_error( $done ) ) {
				$next .= ' ' . $done->get_error_message();
				break;
			}
			++$ran;
			$now  = AB_MCP_Sync_Run::get( (int) $run['run_id'] );
			$step = AB_MCP_Sync_Run::step( (int) $run['run_id'], (int) $of['seq'] );
			$next = (string) $done['next'];
		}
		if ( $ran > 1 ) {
			// A step of the way back has no way back of its own (Codex on F3).
			$next = ( 'revert' === $first['op']
				/* translators: %d: the number of steps of the way back the call ran (2 or more). */
				? sprintf( __( 'This call ran %d steps of the way back of files of the site one after the other (language, font and upload files), each a step of its own under the lock with its journal; the step shown is the last of them, and action=status shows each.', 'alphabridge-mcp' ), $ran )
				/* translators: %d: the number of steps the call ran (2 or more). */
				: sprintf( __( 'This call ran %d steps of files of the site one after the other (language, font and upload files), each a step of its own under the lock with its journal and way back; the step shown is the last of them, and action=status shows each.', 'alphabridge-mcp' ), $ran ) ) . ' ' . $next;
		}
		return array( $now, $step, $next );
	}

	/**
	 * Whether a step is one of a file of the site (Z8b limit 14): a step of
	 * the code, forward or of its way back, whose unit is a language, font or
	 * upload file (FILE_KINDS), as item() of the operations of the code names
	 * it, for a step of the way back from the plan of the run that wrote
	 * (AB_MCP_Sync_Run::wrote()). Without the entrance of the code or its
	 * promise (files_promised()), for any other step and where the run, the
	 * step or the unit does not read: false, the step runs alone.
	 *
	 * @param array $run  The run.
	 * @param array $step The step, as picked.
	 * @return bool
	 */
	private static function file_step( array $run, array $step ) {
		if ( ! self::files_promised() || isset( $step['unread'] ) || ! in_array( $step['op'], array( 'write', 'revert' ), true ) ) {
			return false;
		}
		$plan = $run['plan'];
		$seq  = (int) $step['seq'];
		if ( 'revert' === $step['op'] ) {
			$took = AB_MCP_Sync_Run::wrote( $run );
			$plan = is_wp_error( $took ) ? null : $took['record']['plan'];
			$seq  = is_array( $step['parts'] ) ? (int) ( $step['parts']['forward_seq'] ?? 0 ) : 0;
		}
		if ( ! is_array( $plan ) || ! array_key_exists( 'code', $plan ) ) {
			return false;
		}
		$item = call_user_func( array( self::$code, 'item' ), $plan, $seq );
		return is_array( $item ) && isset( $item['unit']['kind'] ) && in_array( $item['unit']['kind'], self::FILE_KINDS, true );
	}

	/**
	 * Whether the entrance of the code promises that its steps of files of
	 * the site may run several in one call where the run of the code here allows it (Z8b limit 14; the Lead at the
	 * end of the Free bundle, after Pro P1): its public static method
	 * files_in_one_call() answers true, as the other seams are asked
	 * (seam()). A version of AlphaBridge Pro before that promise expects
	 * the swap of a unit in a call after its stage (files_ready()); without
	 * it every step of a file runs alone, one a call, as before limit 14.
	 *
	 * @return bool
	 */
	private static function files_promised() {
		return self::seam( self::$code, 'files_in_one_call' ) && true === call_user_func( array( self::$code, 'files_in_one_call' ) );
	}

	/**
	 * Whether the time of the call carries one more step of a file (Z8b
	 * limit 14): the limit of the request, BUDGET where it has none or a
	 * greater one (a call answers within it), minus the time the call used
	 * still holds AB_MCP_Sync_Resources::MIN_TIME, the most one step that
	 * writes needs, and FILE_RESERVE. A limit under that carries none: the
	 * steps go on in the next call, as before one by one.
	 *
	 * @param array $time    AB_MCP_Sync_Resources::time_for_call().
	 * @param float $started When the call began.
	 * @return bool
	 */
	private static function carries_more( array $time, $started ) {
		$limit = (int) $time['limit'] > 0 ? min( (int) $time['limit'], self::BUDGET ) : self::BUDGET;
		return $limit - ( self::now() - $started ) >= AB_MCP_Sync_Resources::MIN_TIME + self::FILE_RESERVE;
	}

	/**
	 * Abort an open run: closed as aborted; what its steps wrote stays (the
	 * way back is wp_site_revert for the run), its booking is given back.
	 * Under the lock of the write boundary for the whole call (decision 18;
	 * GitHub Codex round 4 on free#137, P2: before, the abort took no lock,
	 * and a delayed request could move its planned step to begun and write
	 * into a closed run whose booking was given back): another request
	 * holding it refuses as busy, nothing changed; the run is read and
	 * settled under it, and the close, the booking given back and the
	 * clean-up of the store run under it as well.
	 *
	 * @param array $run Run.
	 * @return array|WP_Error The run as closed.
	 */
	public static function abort( array $run ) {
		if ( 'open' !== $run['state'] ) {
			// The ways that go for it (plan ohne-lizenz-wege, part 8.1a): a
			// way back of the code that stands still without the entrance
			// (z2), or an interrupted run whose way back goes for none of
			// its steps, is closed as checked only.
			$z2   = AB_MCP_Sync_Run::z2_way( $run );
			$none = 'interrupted' === $run['state'] ? AB_MCP_Sync_Run::no_way_b( $run ) : null;
			if ( null !== $z2 || null !== $none ) {
				// The way is the sentence after the state (z2, or the close as checked).
				/* translators: %s: the state of the run, as the tools name it (interrupted, reverting, …). */
				$text = sprintf( __( 'Only an open run is aborted; this run is %s.', 'alphabridge-mcp' ), (string) $run['state'] ) . ' ' . ( null !== $z2 ? $z2 : __( 'One way: a person closes it as checked on the page AlphaBridge → Staging after reading its journal (nothing is written; pairs with unclear parts become unclear).', 'alphabridge-mcp' ) . ' ' . $none );
				return new WP_Error( 'ab_mcp_sync_run_state', $text );
			}
			// In Free an assistant begins no way back («KI nur mit Pro», N6).
			require_once __DIR__ . '/class-sync-ai-run.php';
			return new WP_Error(
				'ab_mcp_sync_run_state',
				AB_MCP_Sync_AI_Run::allowed()
					/* translators: %s: the state of the run, as the tools name it (interrupted, reverting, …). */
					? sprintf( __( 'Only an open run is aborted; this run is %s. An interrupted run is closed as checked by a person on the page AlphaBridge → Staging, or wp_site_revert action=plan with its run_id leads its way back on or begins it; a run on its way back runs to its end with wp_site_revert action=next; a closed run is not aborted.', 'alphabridge-mcp' ), (string) $run['state'] )
					/* translators: %s: the state of the run, as the tools name it (interrupted, reverting, …). */
					: sprintf( __( 'Only an open run is aborted; this run is %s. An interrupted run is closed as checked by a person on the page AlphaBridge → Staging, or wp_site_revert action=plan with its run_id leads its way back on; a run on its way back runs to its end with wp_site_revert action=next; a closed run is not aborted.', 'alphabridge-mcp' ), (string) $run['state'] )
			);
		}
		return AB_MCP_Sync_Run::under_lock(
			static function () use ( $run ) {
				$fresh = AB_MCP_Sync_Run::get( (int) $run['run_id'] );
				if ( ! is_array( $fresh ) ) {
					return is_wp_error( $fresh ) ? $fresh : AB_MCP_Sync_Run::unknown( (int) $run['run_id'] );
				}
				if ( 'open' !== $fresh['state'] ) {
					/* translators: 1: run number, 2: its state now, as the tools name it. */
					return new WP_Error( 'ab_mcp_sync_run_changed', sprintf( __( 'The run %1$d is %2$s now (another call moved it since this one read it as open): nothing was changed. Ask for its status (wp_site_push action=status) and go on from there.', 'alphabridge-mcp' ), (int) $run['run_id'], (string) $fresh['state'] ) );
				}
				// A step begun under the lock of this call is one a request
				// that ended left: the run is interrupted, and is not aborted.
				$fresh = AB_MCP_Sync_Run::settle( $fresh );
				if ( is_wp_error( $fresh ) ) {
					return $fresh;
				}
				if ( 'interrupted' === $fresh['state'] ) {
					return AB_MCP_Sync_Run::interrupted_refusal( $fresh );
				}
				$moved = AB_MCP_Sync_Run::set_state( (int) $run['run_id'], 'open', 'closed_aborted' );
				if ( is_wp_error( $moved ) ) {
					return $moved;
				}
				AB_MCP_Store_Budget::release( (int) $run['run_id'] );
				AB_MCP_Protected_Store::cleanup();
				// A page it laid into the trash is still in the menus of the
				// cached pages until phase 7: here where that did not run.
				$steps = AB_MCP_Sync_Run::steps( (int) $run['run_id'] );
				if ( is_array( $steps ) && array() === array_filter( $steps, static fn( array $one ) => 'post' === $one['op'] && 'done' === $one['state'] ) ) {
					self::files_purged( false, self::trash_in( $steps ) );
				}
				$closed = AB_MCP_Sync_Run::get( (int) $run['run_id'] );
				return is_array( $closed ) ? $closed : $run;
			},
			/* translators: %d: run number. */
			sprintf( __( 'Run %d is not aborted.', 'alphabridge-mcp' ), (int) $run['run_id'] )
		);
	}

	/* ----------------------------------------------------------- context */

	/**
	 * What every step of a run needs: the map of the pairs (staging id =>
	 * live id, by space), the addresses of both sites, the routes of this
	 * site, the source of the canonical form of this site. A way back also
	 * where no copy is stored, read with the address of this site alone
	 * (AB_MCP_Sync_Anchor::addresses()).
	 *
	 * @param array $run Run.
	 * @return array|WP_Error
	 */
	public static function context( array $run ) {
		// The time of the step from the clock of the runs; one that gives no
		// time writes nothing (Behebung 4 of Z8b branch 3, B2/B3).
		$now = AB_MCP_Sync_Run::now();
		if ( null === $now ) {
			return AB_MCP_Sync_Run::clock_unknown();
		}
		$partner = AB_MCP_Sync_Anchor::partner();
		$both    = AB_MCP_Sync_Anchor::addresses();
		if ( is_wp_error( $partner ) && ( is_wp_error( $both ) || 'revert' !== ( $run['type'] ?? '' ) ) ) {
			return $partner;
		}
		$map   = array(
			'post' => array(),
			'term' => array(),
		);
		$after = 0;
		$pages = 0;
		do {
			$page = AB_MCP_Sync_Pairs::page_source( (string) $run['source_id'], $after );
			if ( is_wp_error( $page ) ) {
				return $page;
			}
			foreach ( $page['pairs'] as $pair ) {
				if ( 'active' !== $pair['state'] ) {
					continue;
				}
				foreach ( AB_MCP_Sync_Proposal::SPACES as $space => $kinds ) {
					if ( in_array( $pair['kind'], $kinds, true ) && 1 === preg_match( '/^[1-9][0-9]*\z/', (string) $pair['staging_ref'] ) && 1 === preg_match( '/^[1-9][0-9]*\z/', (string) $pair['live_ref'] ) ) {
						$map[ $space ][ (int) $pair['staging_ref'] ] = (int) $pair['live_ref'];
					}
				}
			}
			$after = $page['next'];
			++$pages;
		} while ( null !== $after && $pages < 1000 );
		return array(
			'map'       => $map,
			'addresses' => is_wp_error( $partner ) ? array() : array( (string) $partner => (string) home_url() ),
			'routes'    => AB_MCP_Sync_Urls::routes(),
			'source'    => AB_MCP_Sync_Inventory::source( $both, AB_MCP_Sync_Inventory::BUDGET ),
			'now'       => $now,
			'users'     => array(),
		);
	}

	/**
	 * The lines of the packages of objects of a run, by kind NUL staging
	 * ref, each checked for its report; and the objects held here. Of the
	 * settings of a theme only those an object of the plan names, where it has
	 * its objects (AB_MCP_Sync_Report::light() says why).
	 *
	 * @param array $run Run.
	 * @return array{lines:array,held:array<string,string>}|WP_Error
	 */
	public static function lines( array $run ) {
		$plan  = is_array( $run['plan'] ) ? $run['plan'] : array();
		$lines = array();
		$held  = array();
		$media = array();
		$named = isset( $plan['objects'] ) ? array_fill_keys( array_map( static fn( array $one ): string => (string) $one['staging_ref'], array_filter( (array) $plan['objects'], static fn( $one ): bool => is_array( $one ) && 'theme_mod' === ( $one['kind'] ?? null ) && isset( $one['staging_ref'] ) ) ), true ) : null;
		$needs = null === $named ? null : static fn( array $line ): ?array => 'theme_mod' !== ( $line['kind'] ?? null ) || ( isset( $line['ref'] ) && isset( $named[ AB_MCP_Sync_Post_Writer::bytes( $line['ref'] ) ] ) ) ? $line : null;
		foreach ( isset( $plan['packages'] ) && is_array( $plan['packages'] ) ? $plan['packages'] : array() as $package_id ) {
			// A package of media (branch 10): its index of files, by the
			// attachment of the staging site and the path; its bytes are read
			// a file at a time as a step lays it.
			if ( 'media' === AB_MCP_Sync_Import::purpose_of( $package_id ) ) {
				$taken = AB_MCP_Sync_Import::taken( $package_id, 'media' );
				if ( is_wp_error( $taken ) ) {
					return $taken;
				}
				if ( ! hash_equals( (string) $run['report_hash'], (string) $taken['manifest']['report_hash'] ) ) {
					/* translators: %s: id of the package of media. */
					return new WP_Error( 'ab_mcp_sync_objects_report', sprintf( __( 'The package of media %s was made for another report than the one of this run, and a package is used for its own report only. Export the media again on the staging site for this report (wp_site_export with purpose=media and its report_hash).', 'alphabridge-mcp' ), $package_id ) );
				}
				foreach ( $taken['files'] as $file ) {
					$media[ $file['ref'] . "\0" . $file['path'] ] = array(
						'package' => (string) $package_id,
						'sha256'  => (string) $file['sha256'],
						'size'    => (int) $file['size'],
					);
				}
				continue;
			}
			$taken = AB_MCP_Sync_Import::taken( $package_id, 'objects', null, $needs );
			if ( is_wp_error( $taken ) ) {
				return $taken;
			}
			if ( ! hash_equals( (string) $run['report_hash'], (string) $taken['manifest']['report_hash'] ) ) {
				/* translators: %s: id of the package of objects. */
				return new WP_Error( 'ab_mcp_sync_objects_report', sprintf( __( 'The package of objects %s was made for another report than the one of this run, and a package is used for its own report only. Export the objects again on the staging site for this report (wp_site_export with purpose=objects and its report_hash).', 'alphabridge-mcp' ), $package_id ) );
			}
			foreach ( $taken['lines'] as $line ) {
				if ( is_array( $line ) && isset( $line['kind'], $line['ref'] ) ) {
					$lines[ (string) $line['kind'] . "\0" . AB_MCP_Sync_Post_Writer::bytes( $line['ref'] ) ] = $line;
				}
			}
			foreach ( $taken['held'] as $one ) {
				if ( is_array( $one ) && isset( $one[0], $one[1], $one[2] ) ) {
					$held[ (string) $one[0] . "\0" . (string) $one[1] ] = (string) $one[2];
				}
			}
		}
		return array(
			'lines' => $lines,
			'held'  => $held,
			'media' => $media,
		);
	}

	/**
	 * The line of an item among the lines of the run, checked: there, not
	 * held, its hash the one the report compared.
	 *
	 * @param array $item  Item of the plan.
	 * @param array $lines lines().
	 * @return array|WP_Error
	 */
	public static function line_of( array $item, array $lines ) {
		$key = (string) $item['kind'] . "\0" . (string) $item['staging_ref'];
		if ( ! isset( $lines['lines'][ $key ] ) ) {
			/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on the staging site. */
			return new WP_Error( 'ab_mcp_sync_objects_missing', sprintf( __( 'The packages of objects of this run hold no %1$s %2$s of the staging site. Export it there (wp_site_export with purpose=objects, the report_hash and this ref), take the package over here (wp_site_import_chunk) and plan again.', 'alphabridge-mcp' ), $item['kind'], $item['staging_ref'] ) );
		}
		$line = $lines['lines'][ $key ];
		$sha  = hash( 'sha256', AB_MCP_Sync_Canon::encode( (string) $item['staging_ref'] ) );
		if ( 'page_builder' === ( $lines['held'][ (string) $item['kind'] . "\0" . $sha ] ?? null ) ) {
			return AB_MCP_Sync_Post_Writer::line_lock( array( 'locks' => array( (array) AB_MCP_Sync_Kinds::lock( 'post', 'builder' ) + array( 'at' => 'builder:elementor' ) ) ) );
		}
		if ( isset( $lines['held'][ (string) $item['kind'] . "\0" . $sha ] ) || ! isset( $line['hash'] ) ) {
			/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on the staging site. */
			return new WP_Error( 'ab_mcp_sync_objects_held', sprintf( __( 'The %1$s %2$s of the staging site is held by the credential check of this site, so it is not written. Take it over by hand in wp-admin, or leave it out of the plan.', 'alphabridge-mcp' ), $item['kind'], $item['staging_ref'] ) );
		}
		if ( ! hash_equals( (string) $item['staging_hash'], (string) $line['hash'] ) ) {
			/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on the staging site. */
			return new WP_Error( 'ab_mcp_sync_objects_changed', sprintf( __( 'The %1$s %2$s in the package of objects is not the one the report compared (its hash differs: it changed on the staging site since). Make a new report (wp_site_diff), export the objects again and plan again.', 'alphabridge-mcp' ), $item['kind'], $item['staging_ref'] ) );
		}
		if ( is_array( $line['form'] ?? null ) ) {
			// A copy of an older version names a form in a block as a plain number, and one of WPForms in a shortcode.
			$line['form'] = AB_MCP_Sync_Refs::with_forms( $line['form'] );
		}
		if ( isset( $line['form']['meta'] ) && is_array( $line['form']['meta'] ) && ( isset( $line['identity']['post_type'] ) || isset( $line['form']['menus'] ) ) ) {
			// A post, an attachment or a menu item: a field only this site leaves
			// out (AB_MCP_Sync_Exclusions::VIEWS) is never written, nor read back.
			$line['form']['meta'] = array_values( array_filter( $line['form']['meta'], static fn( $node ) => ! AB_MCP_Sync_Exclusions::post_meta( is_string( $node[0] ?? null ) ? $node[0] : '' ) ) );
		}
		return $line;
	}

	/* ------------------------------------------------------------- steps */

	/**
	 * The step to run: the named one, or the first planned one whose
	 * dependencies are done; a planned step whose dependency was skipped,
	 * failed, restored or left unclear is skipped («waits for …») on the
	 * way. Null where none is left.
	 *
	 * @param array    $run   Run.
	 * @param array[]  $steps Steps.
	 * @param int|null $named Seq.
	 * @param bool     $peek  Only look, change nothing.
	 * @return array|null|WP_Error
	 */
	private static function pick( array $run, array $steps, $named, $peek = false ) {
		$by = array();
		foreach ( $steps as $step ) {
			$by[ (int) $step['seq'] ] = $step;
		}
		if ( null !== $named ) {
			if ( ! isset( $by[ (int) $named ] ) ) {
				/* translators: %d: step number. */
				return new WP_Error( 'ab_mcp_sync_step_unknown', sprintf( __( 'The run has no step %d. Ask for its status to see its steps.', 'alphabridge-mcp' ), (int) $named ) );
			}
			$step = $by[ (int) $named ];
			if ( 'planned' !== $step['state'] ) {
				/* translators: 1: step number, 2: its state, as the tools name it (done, failed, …). */
				return new WP_Error( 'ab_mcp_sync_step_state', sprintf( __( 'Step %1$d is %2$s and runs no more; a step runs once. Use action=next for the next planned step.', 'alphabridge-mcp' ), (int) $named, $step['state'] ) );
			}
			foreach ( $step['depends'] as $dep ) {
				if ( ! isset( $by[ $dep ] ) || 'done' !== $by[ $dep ]['state'] ) {
					/* translators: 1: step number, 2: the step it waits for, 3: that step's state, as the tools name it (planned, skipped, unknown, …). */
					return new WP_Error( 'ab_mcp_sync_step_waits', sprintf( __( 'Step %1$d waits for step %2$d, which is %3$s: a step runs only once the objects it refers to are written. Use action=next to run the steps in order.', 'alphabridge-mcp' ), (int) $named, (int) $dep, isset( $by[ $dep ] ) ? $by[ $dep ]['state'] : 'unknown' ) );
				}
			}
			$earlier = self::earlier_phase_open( $by, $step );
			if ( null !== $earlier ) {
				/* translators: 1: step number, 2: its phase, 3: a step of an earlier phase, 4: that step's state, as the tools name it (planned, begun). */
				return new WP_Error( 'ab_mcp_sync_step_waits', sprintf( __( 'Step %1$d runs in phase %2$d, after every step of the phases before it (decision 16); step %3$d is %4$s. Use action=next, which runs the steps in order.', 'alphabridge-mcp' ), (int) $named, (int) $step['phase'], (int) $earlier, $by[ $earlier ]['state'] ) );
			}
			return $step;
		}
		// A run on its way back runs its steps of the way back only.
		$reverting = 'reverting' === $run['state'] || 'revert' === $run['type'];
		foreach ( $steps as $step ) {
			if ( 'planned' !== $step['state'] || ( $reverting && 'revert' !== $step['op'] ) || ( ! $reverting && 'revert' === $step['op'] ) ) {
				continue;
			}
			$waits = null;
			$open  = false;
			foreach ( $step['depends'] as $dep ) {
				$state = isset( $by[ $dep ] ) ? $by[ $dep ]['state'] : 'unknown';
				if ( 'done' === $state ) {
					continue;
				}
				if ( in_array( $state, array( 'planned', 'begun' ), true ) ) {
					$open = true;
					continue;
				}
				$waits = $dep;
			}
			if ( null !== $waits ) {
				if ( ! $peek ) {
					$saved = AB_MCP_Sync_Run::update_step(
						(int) $run['run_id'],
						(int) $step['seq'],
						array(
							'state'  => 'skipped',
							/* translators: 1: the step it waits for, 2: that step's state, as the tools name it (skipped, failed, …). */
							'result' => array( 'message' => sprintf( __( 'Skipped: waits for step %1$d, which is %2$s.', 'alphabridge-mcp' ), (int) $waits, $by[ $waits ]['state'] ) ),
						),
						'planned'
					);
					// For the steps after it in this call: what waits for it is skipped as well, and the next phase may
					// begin; not where that was not saved, then the next call goes on from here.
					$by[ (int) $step['seq'] ]['state'] = is_wp_error( $saved ) ? 'planned' : 'skipped';
				}
				continue;
			}
			if ( $open || null !== self::earlier_phase_open( $by, $step ) ) {
				continue;
			}
			return $step;
		}
		return null;
	}

	/**
	 * The phases of a run go in order (decision 16): a step of phase 7
	 * (post-processing) or 8 (the check of the run) runs only once every
	 * step of a lower phase has run, whatever became of it (done, failed,
	 * skipped, unclear); a step of the way back (phase 0) is outside the
	 * order. The seq of a step of a lower phase that is still planned or
	 * begun, or null (B2: a named step could close the run before its
	 * write steps).
	 *
	 * @param array[] $by   Steps by seq.
	 * @param array   $step Step.
	 * @return int|null
	 */
	private static function earlier_phase_open( array $by, array $step ) {
		$phase = (int) $step['phase'];
		if ( $phase < 1 ) {
			return null;
		}
		foreach ( $by as $other ) {
			if ( (int) $other['phase'] > 0 && (int) $other['phase'] < $phase && in_array( $other['state'], array( 'planned', 'begun' ), true ) ) {
				return (int) $other['seq'];
			}
		}
		return null;
	}

	/**
	 * Phase 1: the check of everything before the first write (decision
	 * 16; the means of 15.11; decision 8). What does not go stays with what
	 * hangs on it (falls()), and the rest is checked once more without them,
	 * since an object the run does not make any more is none a reference may
	 * wait for; so on until nothing more stays. Their steps are skipped, each
	 * with its reason, and the run goes on. Where nothing is left, and in the
	 * run of one piece, the run is closed as aborted; nothing is written. Over
	 * several calls where the objects are many (a cursor in the result of the
	 * step, and fell, falls()).
	 *
	 * @param array $run     Run.
	 * @param array $step    Step.
	 * @param array $ctx     context().
	 * @param float $started When the call began.
	 * @return array|WP_Error next.
	 */
	private static function run_check( array $run, array $step, array $ctx, $started ) {
		$plan   = is_array( $run['plan'] ) ? $run['plan'] : array();
		$result = is_array( $step['result'] ) ? $step['result'] : array();
		$items  = isset( $plan['objects'] ) && is_array( $plan['objects'] ) ? $plan['objects'] : array();
		$at     = isset( $result['cursor'] ) ? (int) $result['cursor'] : 0;
		if ( ! isset( $result['checked'] ) ) {
			// The means and the booking (decision 8, 15.11).
			$bytes = isset( $plan['bytes'] ) ? (int) $plan['bytes'] : 0;
			$check = AB_MCP_Sync_Resources::check( $bytes );
			if ( AB_MCP_Sync_Resources::INSUFFICIENT === $check['level'] ) {
				/* translators: %s: the refusal of the means (one or more whole sentences). */
				return self::abort_at( $run, $step, sprintf( __( 'The means of this site do not carry the run to its end. %s', 'alphabridge-mcp' ), AB_MCP_Sync_Resources::refusal( $check )->get_error_message() ), array( 'resources' => $check ) );
			}
			if ( ! AB_MCP_Protected_Store::available() ) {
				return self::abort_at( $run, $step, AB_MCP_Protected_Store::refusal()->get_error_message(), array() );
			}
			$booked = AB_MCP_Store_Budget::book( (int) $run['run_id'], $check['booked'] );
			if ( is_wp_error( $booked ) ) {
				return self::abort_at( $run, $step, $booked->get_error_message(), array() );
			}
			AB_MCP_Sync_Run::set_budget( (int) $run['run_id'], $booked + array( 'resources' => $check['level'] ) );
			// The lock (decision 18) is held: this call runs under it (next()).
			$result['resources'] = $check['level'];
			$result['notes']     = array();
			if ( empty( $plan['environment'] ) ) {
				$result['notes'][] = __( 'The environment of the two sites was not compared in the report (wp_site_diff without environment): the run writes objects only, which this does not hold back.', 'alphabridge-mcp' );
			}
			// The error log marked by its size: the verification counts the
			// lines it gained from there (error_log_lines_since()).
			$mark                      = self::error_log_mark();
			$result['error_log_bytes'] = null === $mark ? null : (int) $mark['bytes'];
			$result['checked']         = 0;
			$result['findings']        = array();
		}
		$lines = self::lines( $run );
		if ( is_wp_error( $lines ) ) {
			return self::abort_at( $run, $step, $lines->get_error_message(), $result );
		}
		$known = $ctx;
		// The findings of the calls before, kept with the cursor (B3), and what stays for them.
		$findings = isset( $result['findings'] ) && is_array( $result['findings'] ) ? $result['findings'] : array();
		$fell     = isset( $result['fell'] ) && is_array( $result['fell'] ) ? $result['fell'] : array();
		$single   = isset( $plan['selection'][ AB_MCP_Sync_Single::MODE ] );
		$steps    = null;
		// Whether a finding refuses an object nobody took out yet.
		$found = static function () use ( &$findings, &$fell ): bool {
			return array() !== array_diff( array_map( 'intval', array_column( $findings, 'seq' ) ), array_keys( $fell ) );
		};
		do {
			$rest  = array_values( array_filter( $items, static fn( array $item ): bool => ! isset( $fell[ (int) $item['seq'] ] ) ) );
			$count = count( $rest );
			$ctx   = self::check_context( $rest, $lines, $known );
			// Once more after the last object without a finding: the request that follows has a call of its own where no time is left.
			for ( $i = $at; $i <= $count; $i++ ) {
				if ( ( $i > $at || ( array() !== $fell && 0 === $i && null !== $steps ) ) && self::now() - $started > self::$work && ( $i < $count || ! $found() ) ) {
					$result['cursor']   = $i;
					$result['findings'] = $findings;
					AB_MCP_Sync_Run::update_step( (int) $run['run_id'], (int) $step['seq'], array( 'result' => $result ), 'planned' );
					AB_MCP_Sync_Run::touch( (int) $run['run_id'] );
					/* translators: 1: objects checked so far, 2: all objects of the check. */
					return array( 'next' => sprintf( _n( 'The check went over %1$d of %2$d object within the budget of this call.', 'The check went over %1$d of %2$d objects within the budget of this call.', $count, 'alphabridge-mcp' ), $i, $count ) . ' Call action=next again to go on with it.' );
				}
				if ( $i === $count ) {
					break;
				}
				$finding = self::check_item( $rest[ $i ], $lines, $ctx );
				if ( null !== $finding ) {
					$findings[] = $finding;
				}
				// Each object once, however often what stays has it checked again.
				$result['checked'] += array() === $fell ? 1 : 0;
			}
			$again = ! $single && $found();
			if ( $again ) {
				$steps = $steps ?? AB_MCP_Sync_Run::steps( (int) $run['run_id'] );
				if ( is_wp_error( $steps ) ) {
					return $steps;
				}
				$fell           = self::falls_for( $items, array_column( $steps, 'depends', 'seq' ), self::wholes( $items, $lines, $known['map'] ), $findings );
				$result['fell'] = $fell;
				$at             = 0;
			}
		} while ( $again && count( $fell ) < count( $items ) );
		$result['findings'] = $findings;
		if ( array() !== $findings && ( $single || count( $fell ) === count( $items ) ) ) {
			// Only here the check went over every object of the plan: a package
			// or means that stop it leave the findings of the calls before,
			// and those say nothing of the rest (AB_MCP_Transfer_Held).
			$result['whole'] = true;
			/* translators: %d: number of deviations found. */
			return self::abort_at( $run, $step, sprintf( _n( 'The check before the first write found %d deviation from the plan; nothing was written and the run is closed. Make a new report (wp_site_diff) and plan again.', 'The check before the first write found %d deviations from the plan; nothing was written and the run is closed. Make a new report (wp_site_diff) and plan again.', count( $findings ), 'alphabridge-mcp' ), count( $findings ) ), $result );
		}
		$stays = '';
		if ( array() !== $fell ) {
			$stays = self::leave( $run, $step, $result, $steps, $count, $items, self::wholes( $items, $lines, $known['map'] ) );
			if ( is_wp_error( $stays ) ) {
				return $stays;
			}
		}
		unset( $result['cursor'] );
		// What a visitor gets before the first write: a 503 the site answered
		// already (a maintenance mode) is not of this run (answer_class()).
		// Asked once for the runs of a chain of the page.
		$known  = class_exists( 'AB_MCP_Transfer_All' ) ? AB_MCP_Transfer_All::visitor( (int) $run['run_id'] ) : array();
		$result = array_merge( $result, array() !== $known ? $known : array( 'visitor_status' => self::probe( home_url( '/' ), 5 )['status'] ) );
		/* translators: %d: number of objects checked. */
		$result['message'] = sprintf( _n( 'Checked %d object: the targets are as planned, the rights and the means suffice, the packages hold what the report compared.', 'Checked %d objects: the targets are as planned, the rights and the means suffice, the packages hold what the report compared.', $count, 'alphabridge-mcp' ), $count );
		AB_MCP_Sync_Run::update_step( (int) $run['run_id'], (int) $step['seq'], array( 'state' => 'done', 'result' => $result ), 'planned' );
		AB_MCP_Sync_Run::touch( (int) $run['run_id'] );
		return array( 'next' => __( 'The check passed.', 'alphabridge-mcp' ) . $stays . ' Call action=next for the first write step; each call writes one object, under the lock, with its backup and journal (steps of language, font and upload files: several in one call where the run of the code here allows it, each a step of its own; the answer shows the last of them, action=status each).' );
	}

	/**
	 * The steps of what the check before the first write lets stay, skipped:
	 * each with the words of its finding, or with the step it waits for. What
	 * stays is kept with the check before that, so a call that ends in between
	 * goes on with the same.
	 *
	 * @param array        $run    Run.
	 * @param array        $step   The step of the check.
	 * @param array        $result Its result, with findings and fell.
	 * @param array[]|null $steps  The steps of the run; null to read them.
	 * @param int          $count  The objects that go.
	 * @param array[]      $items  The objects of the plan.
	 * @param array        $wholes wholes().
	 * @return string|WP_Error What the answer of the check says of them.
	 */
	private static function leave( array $run, array $step, array $result, $steps, $count, array $items, array $wholes ) {
		$run_id = (int) $run['run_id'];
		$steps  = $steps ?? AB_MCP_Sync_Run::steps( $run_id );
		if ( is_wp_error( $steps ) ) {
			return $steps;
		}
		$kept = AB_MCP_Sync_Run::update_step( $run_id, (int) $step['seq'], array( 'result' => array( 'cursor' => (int) $count ) + $result ), 'planned' );
		if ( is_wp_error( $kept ) ) {
			return $kept;
		}
		$own  = array_column( $result['findings'], 'message', 'seq' );
		$said = '';
		foreach ( $steps as $one ) {
			$seq = (int) $one['seq'];
			if ( ! isset( $result['fell'][ $seq ] ) || 'planned' !== $one['state'] ) {
				continue;
			}
			$for = self::cause( $seq, array_map( 'intval', (array) $one['depends'] ), $result['fell'], array_keys( $own ), $items, $wholes );
			/* translators: 1: the step it waits for, 2: that step's state, as the tools name it (skipped, failed, …). */
			$why  = $own[ $seq ] ?? sprintf( __( 'Skipped: waits for step %1$d, which is %2$s.', 'alphabridge-mcp' ), $for, 'skipped' );
			$left = AB_MCP_Sync_Run::update_step( $run_id, $seq, array( 'state' => 'skipped', 'result' => array( 'message' => $why ) ), 'planned' );
			if ( is_wp_error( $left ) ) {
				return $left;
			}
			/* translators: 1: step number, 2: its state, as the tools name it (failed, unclear, …), 3: the message of the step as its journal holds it (one or more whole sentences). */
			$said .= isset( $own[ $seq ] ) ? ' ' . sprintf( __( 'Step %1$d is %2$s. %3$s', 'alphabridge-mcp' ), $seq, 'skipped', $why ) : '';
		}
		return $said;
	}

	/**
	 * The step one that stays waits for: one it hangs on by its dependencies;
	 * else one refused that is whole only together with it; else, of what waits
	 * for its order, the menu or the item that stays; else the first refused.
	 *
	 * @param int                 $seq     The step.
	 * @param int[]               $depends What it hangs on.
	 * @param array<int,string>   $fell    falls_for().
	 * @param int[]               $own     The steps refused.
	 * @param array[]             $items   The objects of the plan.
	 * @param array<int,string[]> $wholes  wholes().
	 * @return int
	 */
	private static function cause( $seq, array $depends, array $fell, array $own, array $items, array $wholes ) {
		$on = array_values( array_intersect( $depends, array_keys( $fell ) ) );
		if ( array() !== $on ) {
			return (int) $on[0];
		}
		foreach ( $own as $one ) {
			if ( array() !== array_intersect( $wholes[ $one ] ?? array(), $wholes[ $seq ] ?? array() ) ) {
				return (int) $one;
			}
		}
		foreach ( 'order' === ( $fell[ $seq ] ?? '' ) ? $items : array() as $item ) {
			if ( in_array( $item['kind'], array( 'menu', 'menu_item' ), true ) && ! in_array( $fell[ (int) $item['seq'] ] ?? 'order', array( 'order' ), true ) ) {
				return (int) $item['seq'];
			}
		}
		return (int) ( $own[0] ?? 0 );
	}

	/**
	 * The steps of a plan that stay where the check before the first write
	 * refused some of them. own: refused itself. with: it hangs on one that
	 * stays, by its dependencies, or it is whole only together with it
	 * (wholes()). order: it could go, but not in this run, which was ordered
	 * with what stays: every menu with its items where one stays, as a menu
	 * gives its place to another one; and what is taken out where something
	 * of a menu stays, as that menu may show it. Another plan puts those in
	 * order without what stays.
	 *
	 * @param array[]             $items   The objects of the plan.
	 * @param array<int,int[]>    $depends The steps each waits for, by seq.
	 * @param array<int,string[]> $wholes  wholes().
	 * @param int[]               $own     The seqs refused.
	 * @return array<int,string> By seq.
	 */
	public static function falls( array $items, array $depends, array $wholes, array $own ) {
		$fell = array_fill_keys( array_map( 'intval', $own ), 'own' );
		$out  = static fn( array $item ): bool => 'remove' === $item['op'];

		$menus = array( 'menu', 'menu_item' );
		do {
			$was  = $fell;
			$firm = array();
			$late = array();
			$menu = false;
			$part = false;
			foreach ( $items as $item ) {
				$how = $fell[ (int) $item['seq'] ] ?? '';
				if ( '' === $how ) {
					continue;
				}
				if ( 'order' === $how ) {
					$late += array_fill_keys( $wholes[ (int) $item['seq'] ] ?? array(), true );
				} else {
					$firm += array_fill_keys( $wholes[ (int) $item['seq'] ] ?? array(), true );
				}
				$menu = $menu || 'menu' === $item['kind'];
				$part = $part || in_array( $item['kind'], $menus, true );
			}
			foreach ( $items as $item ) {
				$seq = (int) $item['seq'];
				$how = $fell[ $seq ] ?? '';
				if ( in_array( $how, array( 'own', 'with' ), true ) ) {
					continue;
				}
				$of   = array_fill_keys( $wholes[ $seq ] ?? array(), true );
				$on   = array_intersect_key( $fell, array_flip( array_map( 'intval', $depends[ $seq ] ?? array() ) ) );
				$held = array() !== array_diff( $on, array( 'order' ) );
				if ( array() !== array_intersect_key( $of, $firm ) || ( $held && 'menu' !== $item['kind'] && ! $out( $item ) ) ) {
					$fell[ $seq ] = 'with';
				} elseif ( '' === $how && ( array() !== $on || array() !== array_intersect_key( $of, $late ) || ( $menu && 'menu' === $item['kind'] ) || ( $part && $out( $item ) && ! in_array( $item['kind'], $menus, true ) ) ) ) {
					$fell[ $seq ] = 'order';
				}
			}
		} while ( $was !== $fell );
		return $fell;
	}

	/**
	 * falls() for the findings of a check, with waits in place of own and with
	 * where nothing holds the step but what another run may bring (WAITING):
	 * a target this site does not have yet, a page that is not published here
	 * yet, or a name that is free once what has it goes; or where something did
	 * not read in that moment (UNREAD). A click asks for those again in its
	 * next round.
	 *
	 * @param array[]             $items    The objects of the plan.
	 * @param array<int,int[]>    $depends  The steps each waits for, by seq.
	 * @param array<int,string[]> $wholes   wholes().
	 * @param array[]             $findings The findings, each with seq, lock and code.
	 * @return array<int,string> By seq.
	 */
	public static function falls_for( array $items, array $depends, array $wholes, array $findings ) {
		$fell = self::falls( $items, $depends, $wholes, array_column( $findings, 'seq' ) );
		$firm = array_filter( $findings, static fn( array $one ): bool => 1 !== preg_match( self::WAITING, (string) ( $one['lock'] ?? '' ) ) && 1 !== preg_match( self::UNREAD, (string) ( $one['code'] ?? '' ) ) );
		if ( count( $firm ) === count( $findings ) ) {
			return $fell;
		}
		$held = array_diff( self::falls( $items, $depends, $wholes, array_column( $firm, 'seq' ) ), array( 'order' ) );
		foreach ( array_diff_key( array_diff( $fell, array( 'order' ) ), $held ) as $seq => $how ) {
			$fell[ $seq ] = 'waits';
		}
		return $fell;
	}

	/**
	 * What each object of a plan is a part of, where only all parts together
	 * give a state the site can have: the three settings of the home page, the
	 * two fields of a header image, a menu with its items, and two widget areas
	 * a widget moved between. A menu counts by its number here, where it has
	 * one: an item taken out has no other. An item without its line, refused
	 * for that, names its menus by its identity in the report
	 * (AB_MCP_Sync_Push::plan()); a widget area without its line does not say
	 * which widgets it has now, so all areas of the plan stay together then.
	 *
	 * @param array[] $items The objects of the plan.
	 * @param array   $lines lines().
	 * @param array   $map   space => id on the copy => id here (context()).
	 * @return array<int,string[]> The names of its wholes, by seq; none for all others.
	 */
	public static function wholes( array $items, array $lines, array $map ) {
		$out  = array();
		$menu = static fn( $id ): string => 'menu:' . ( $map['term'][ (int) $id ] ?? 'new:' . (int) $id );
		$here = static fn( $id ): string => 'menu:' . (int) $id;
		$area = static fn( array $item ): bool => 'widget_area' === $item['kind'];
		$dark = array() !== array_filter( $items, static fn( array $item ): bool => $area( $item ) && ! isset( $lines['lines'][ $item['kind'] . "\0" . (string) $item['staging_ref'] ] ) );
		foreach ( $items as $item ) {
			$ref  = (string) $item['staging_ref'];
			$gone = 'remove' === $item['op'];
			$line = $lines['lines'][ $item['kind'] . "\0" . $ref ] ?? array();
			$of   = array();
			if ( 'option' === $item['kind'] && in_array( $ref, array_merge( array( 'show_on_front' ), array_values( AB_MCP_Sync_Out::PLACES ) ), true ) ) {
				$of = array( 'home' );
			} elseif ( 'theme_mod' === $item['kind'] && 1 === preg_match( '~^(.*)/header_image(?:_data)?\z~s', $ref, $m ) ) {
				$of = array( 'header:' . $m[1] );
			} elseif ( 'menu' === $item['kind'] ) {
				$of = array( $gone ? $here( $item['live_ref'] ) : $menu( $ref ) );
			} elseif ( 'menu_item' === $item['kind'] ) {
				$of = $gone ? array_map( $here, (array) ( $item['identity']['menus'] ?? array() ) ) : array_map( $menu, (array) ( $line['identity']['menus'] ?? $item['identity']['menus'] ?? array() ) );
			} elseif ( $dark && $area( $item ) ) {
				$of = array( 'widgets' );
			} elseif ( $area( $item ) && (int) ( $item['pair_id'] ?? 0 ) > 0 ) {
				$pair = AB_MCP_Sync_Pairs::get( (int) $item['pair_id'] );
				$was  = (array) ( $pair['base_extra']['instances']['staging'] ?? array() );
				$now  = (array) ( $line['instances'] ?? array() );
				$of   = array_map( static fn( $id ): string => 'widget:' . $id, array_merge( array_diff( $was, $now ), array_diff( $now, $was ) ) );
			}
			if ( array() !== $of ) {
				$out[ (int) $item['seq'] ] = array_values( $of );
			}
		}
		return $out;
	}

	/**
	 * context() with what the check before the first write knows of the whole
	 * plan (run_check()).
	 *
	 * @param array[] $items The objects of the plan.
	 * @param array   $lines lines().
	 * @param array   $ctx   context().
	 * @return array
	 */
	private static function check_context( array $items, array $lines, array $ctx ) {
		// The files of the packages of media of the run (branch 10).
		$ctx['media'] = $lines['media'];
		// The objects the run creates: a reference to one of them is pending,
		// not missing (B1); the boundary maps it by the pair its step made.
		$ctx['pending'] = self::pending( $items );
		// The forms of Contact Form 7 among them, by the hash a page names them by.
		$ctx['forms'] = self::pending_forms( $items, $lines );
		// The templates and template parts the run creates, by the names a
		// content or a page names them by (branch 9b): a template part by
		// theme and slug, a template by its slug (page_template).
		$ctx['pending_named'] = self::pending_named( $items, $lines );
		// The objects as the run writes them, for a navigation (where the run
		// leaves a navigation block without a menu of its own; branch 9b).
		$ctx['planned'] = self::planned_by_rule( $items, $lines );
		// The parents the run gives the terms of this site it writes: the
		// check asks a loop of parents of the state the run leaves (branch 9,
		// Codex round 1, B4); the boundary asks the state as it is then.
		$ctx['parents'] = self::planned_parents( $items, $lines, $ctx );
		return $ctx;
	}

	/**
	 * What the check before the first write would find for a plan whose run
	 * does not begin yet: each object checked as run_check() checks it. Reads
	 * only.
	 *
	 * @param array $plan AB_MCP_Sync_Push::plan().
	 * @return array[]|WP_Error The findings; none where all of it goes.
	 */
	public static function would_find( array $plan ) {
		$run   = $plan + array( 'plan' => $plan );
		$lines = self::lines( $run );
		$ctx   = is_wp_error( $lines ) ? $lines : self::context( $run );
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}
		$ctx = self::check_context( $plan['objects'], $lines, $ctx );
		return array_values( array_filter( array_map( static fn( array $item ): ?array => self::check_item( $item, $lines, $ctx ), $plan['objects'] ) ) );
	}

	/**
	 * One item of the plan checked against the site as it is now.
	 *
	 * @param array $item  Item.
	 * @param array $lines lines().
	 * @param array $ctx   context().
	 * @return array|null A finding (seq, object, message), or null.
	 */
	private static function check_item( array $item, array $lines, array $ctx ) {
		$w = self::writer( $item['kind'], $item['subtype'] ?? null );
		if ( null === $w ) {
			/* translators: %s: kind of the object, as the tools name it (post, term, …). */
			return self::finding( $item, sprintf( __( 'No step of this version writes the kind %s.', 'alphabridge-mcp' ), $item['kind'] ) );
		}
		if ( 'remove' === $item['op'] ) {
			return self::check_out( $item, $w, $ctx );
		}
		// A step that gives a page here another address reads nothing of the staging site.
		$line = isset( $item[ AB_MCP_Sync_Post_Writer::ADDRESS ] ) ? array() : self::line_of( $item, $lines );
		if ( is_wp_error( $line ) ) {
			return self::finding( $item, $line->get_error_message(), $line );
		}
		// The parent step of an attachment the run creates (branch 10): the
		// step that creates it checks the attachment, the step of the parent
		// the parent; this one writes once both are done.
		if ( 'attach' === $item['op'] ) {
			return null;
		}
		$live_id = null;
		if ( 'update' === $item['op'] ) {
			$live_id = self::live_of( $w, $item['live_ref'] );
			$hash    = $w::live_hash( $live_id, $ctx['source'] );
			if ( null === $hash || ! hash_equals( (string) $item['live_hash'], $hash ) ) {
				/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site, 3: the reference of the object of the staging site. */
				return self::finding( $item, sprintf( __( 'The %1$s %2$s of this site changed since the plan (or cannot be read whole), so the %1$s %3$s of the staging site is not written over it.', 'alphabridge-mcp' ), $item['kind'], $live_id, $item['staging_ref'] ) );
			}
			$pair = AB_MCP_Sync_Pairs::get( (int) $item['pair_id'] );
			if ( ! is_array( $pair ) || 'active' !== $pair['state'] || ! hash_equals( (string) $item['pair_hash'], AB_MCP_Sync_Pairs::snapshot_hash( AB_MCP_Sync_Pairs::snapshot( (int) $item['pair_id'] ) ) ) ) {
				/* translators: %d: number of the pair. */
				return self::finding( $item, sprintf( __( 'The pair %d changed since the plan.', 'alphabridge-mcp' ), (int) $item['pair_id'] ) );
			}
		} else {
			$pair = AB_MCP_Sync_Pairs::find_staging( (string) $item['source_id'], (string) $item['kind'], (string) $item['staging_ref'] );
			if ( is_array( $pair ) ? ! self::pair_waits( $item, $pair ) : isset( $item['back_pair'] ) ) {
				/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on the staging site, 3: number of the pair. */
				return self::finding( $item, sprintf( __( 'The %1$s %2$s of the staging site has a pair here since the plan (pair %3$d), so it is not created anew.', 'alphabridge-mcp' ), $item['kind'], $item['staging_ref'], (int) ( is_array( $pair ) ? $pair['id'] : $item['back_pair'] ) ) );
			}
		}
		// The targets a step of one piece names by a pair, as the plan bound
		// them (K6; the boundary asks the same).
		$bound = AB_MCP_Sync_Single::unbound( $item, $ctx['map'] );
		if ( null !== $bound ) {
			return self::finding( $item, $bound->get_error_message(), $bound );
		}
		$prepared = $w::target_of( $line, $item, AB_MCP_Sync_Forms::numbered( $line, (string) $item['kind'], $ctx ) );
		if ( is_wp_error( $prepared ) ) {
			return self::finding( $item, $prepared->get_error_message(), $prepared );
		}
		// The page here that gives up the address of this one in the step before it (AB_MCP_Sync_Push::address_first()).
		$prepared += array_intersect_key( $item, array( 'over' => true, 'back' => true ) );
		$ok        = $w::precheck( $prepared, $live_id, (int) $ctx['now'] );
		$ok        = is_wp_error( $ok ) ? $ok : AB_MCP_Sync_Forms::refusal( $line, (string) $item['kind'], $live_id, $ctx );
		$ok        = is_wp_error( $ok ) ? $ok : AB_MCP_Sync_Popups::refusal( $line, (string) $item['kind'], $live_id, $ctx );
		$ok        = is_wp_error( $ok ) ? $ok : AB_MCP_Sync_Languages::refusal( $line, (string) $item['kind'], $live_id );
		if ( is_wp_error( $ok ) ) {
			return self::finding( $item, $ok->get_error_message(), $ok );
		}
		if ( null !== $live_id ) {
			$ok = $w::live_rule( $live_id, $ctx['source'] );
			if ( is_wp_error( $ok ) ) {
				return self::finding( $item, $ok->get_error_message(), $ok );
			}
		}
		return null;
	}

	/**
	 * A step remove checked before the first write (Z8b limit 10, a font
	 * removed on staging, AB_MCP_Sync_Push::font_out()): its writer takes it
	 * out and lays it in again, the object is as the plan read it, its pair
	 * as the plan bound it. It has no staging line.
	 *
	 * @param array  $item Item.
	 * @param string $w    Its writer.
	 * @param array  $ctx  context().
	 * @return array|null A finding, or null.
	 */
	private static function check_out( array $item, $w, array $ctx ) {
		$live_id = self::live_of( $w, $item['live_ref'] );
		if ( ! self::takes_out( $item, $w ) ) {
			return self::finding( $item, self::no_out( $item['kind'], $live_id ) );
		}
		$hash = $w::live_hash( $live_id, $ctx['source'] );
		if ( null === $hash || ! hash_equals( (string) $item['live_hash'], $hash ) ) {
			/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site. */
			return self::finding( $item, sprintf( __( 'The %1$s %2$s of this site changed since the plan (or cannot be read whole), so it is not taken out.', 'alphabridge-mcp' ), $item['kind'], $live_id ) );
		}
		$held = self::with_changed( $item, $ctx['source'] );
		if ( null !== $held ) {
			return self::finding( $item, $held );
		}
		$pair = AB_MCP_Sync_Pairs::get( (int) $item['pair_id'] );
		if ( ! is_array( $pair ) || 'active' !== $pair['state'] || ! hash_equals( (string) $item['pair_hash'], AB_MCP_Sync_Pairs::snapshot_hash( AB_MCP_Sync_Pairs::snapshot( (int) $item['pair_id'] ) ) ) ) {
			/* translators: %d: number of the pair. */
			return self::finding( $item, sprintf( __( 'The pair %d changed since the plan.', 'alphabridge-mcp' ), (int) $item['pair_id'] ) );
		}
		return null;
	}

	/**
	 * Whether this installation takes the object of a step remove out: a post
	 * or a page by the entrance into the trash (AB_MCP_Sync_Out), any other
	 * by its writer, which lays it in again as well, a menu item or a term
	 * only where the entrance takes its kind too.
	 *
	 * @param array  $item Item.
	 * @param string $w    Its writer.
	 * @return bool
	 */
	private static function takes_out( array $item, $w ) {
		if ( AB_MCP_Sync_Out::step( $item ) ) {
			return AB_MCP_Sync_Out::takes( $item['kind'], $item['subtype'] );
		}
		return ( ! AB_MCP_Sync_Out::removes( $item ) || AB_MCP_Sync_Out::takes( $item['kind'], $item['subtype'] ) ) && self::seam( $w, 'take_out' ) && self::seam( $w, 'take_in' );
	}

	/**
	 * Why an object is not taken out: no writer of this installation takes
	 * it out with a backup first and lays it in again (take_out(),
	 * take_in(); AlphaBridge Pro for the fonts).
	 *
	 * @param string     $kind    Kind of the object.
	 * @param int|string $live_id Its reference here.
	 * @return string
	 */
	public static function no_out( $kind, $live_id ) {
		/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site. */
		return sprintf( __( 'No writer of this installation takes the %1$s %2$s out with a backup first and lays it in again on the way back, so it is not taken out. Renew the licence or activate AlphaBridge Pro (or update it), then make a new report (wp_site_diff) and plan again.', 'alphabridge-mcp' ), $kind, $live_id );
	}

	/**
	 * Why a menu does not go with the items the plan bound (with), or null: one of
	 * them, or its pair, is no longer as the plan read it, or holds meta the
	 * comparison does not see (out_refused()).
	 *
	 * @param array $item   The item of the plan; none but a menu has with.
	 * @param array $source AB_MCP_Sync_Inventory::source().
	 * @return string|null
	 */
	private static function with_changed( array $item, array $source ) {
		$w = self::writer( 'menu_item', 'nav_menu_item' );
		foreach ( $item['with'] ?? array() as $one ) {
			$hash = null === $w ? null : $w::live_hash( (int) $one['live'], $source );
			$pair = AB_MCP_Sync_Pairs::snapshot( (int) $one['pair'] );
			if ( null === $hash || ! hash_equals( (string) $one['hash'], $hash ) || ! is_string( $pair ) || ! hash_equals( (string) $one['pair_hash'], AB_MCP_Sync_Pairs::snapshot_hash( $pair ) ) ) {
				/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site. */
				return sprintf( __( 'The %1$s %2$s of this site changed since the plan (or cannot be read whole), so it is not taken out.', 'alphabridge-mcp' ), 'menu_item', $one['live'] );
			}
			$why = self::out_refused( (int) $one['live'], $w, array(), array() );
			if ( null !== $why ) {
				return $why;
			}
		}
		return null;
	}

	/**
	 * The parents a run gives the terms of this site it writes: term here =>
	 * the parent here its target names, by the rule planned_parent() of the
	 * writer of its kind (in Pro; N-c no. 1 of the seam),
	 * for the check before the first write, which asks a loop of parents of
	 * the state the run leaves (branch 9, Codex round 1, B4: two categories
	 * that swap their places were locked against the state here). A term
	 * whose parent the run makes first is left out: it counts as it is here.
	 *
	 * @param array[] $items The objects of the plan.
	 * @param array   $lines lines().
	 * @param array   $ctx   context(), with pending.
	 * @return array<int,int>
	 */
	private static function planned_parents( array $items, array $lines, array $ctx ) {
		$out = array();
		foreach ( $items as $one ) {
			$w = self::writer( isset( $one['kind'] ) ? (string) $one['kind'] : '', $one['subtype'] ?? null );
			if ( ! self::has_rule( $w, 'planned_parent' ) || 'update' !== ( isset( $one['op'] ) ? (string) $one['op'] : '' ) ) {
				continue;
			}
			$parent = $w::planned_parent( $one, self::line_of( $one, $lines ), $ctx );
			if ( null !== $parent ) {
				$out[ (int) $one['live_ref'] ] = $parent;
			}
		}
		return $out;
	}

	/**
	 * Whether the writer of a kind has a rule of the plan (N-c of the seam):
	 * the core asks the rule where its writer has it, else its other branch
	 * holds.
	 *
	 * @param string|null $w    writer().
	 * @param string      $rule Name of the rule (planned_parent).
	 * @return bool
	 */
	private static function has_rule( $w, $rule ) {
		return null !== $w && method_exists( $w, $rule );
	}

	/**
	 * Whether a writer takes part in the seam «take out, lay in» (Z8b
	 * limits 10 and 15) with $method (take_out, take_in): only where it can
	 * be called statically from here, public and static, never a method
	 * that only exists (private, or of an instance: it would pass
	 * method_exists() and break the step, or its way back, after the object
	 * is out; Codex on F6/F7, 8).
	 *
	 * @param string|null $w      writer().
	 * @param string      $method take_out or take_in (or files_in_one_call of the entrance of the code, files_promised()).
	 * @return bool
	 */
	public static function seam( $w, $method ) {
		return null !== $w && is_callable( array( $w, $method ) );
	}

	/**
	 * The objects a run creates, by the space of their ids: a reference to
	 * one of them is pending in the check before the first write, not
	 * missing (B1); the boundary maps it by the pair its step made. Posts in
	 * the space of posts, terms in the space of terms (branch 9: a new post
	 * in a new category, a new term under a new parent).
	 *
	 * @param array[] $items The objects of the plan.
	 * @return array{post:array<int,true>,term:array<int,true>}
	 */
	private static function pending( array $items ) {
		$pending = array(
			'post' => array(),
			'term' => array(),
		);
		foreach ( $items as $one ) {
			if ( ! isset( $one['op'], $one['kind'], $one['staging_ref'] ) || 'create' !== $one['op'] ) {
				continue;
			}
			// The space of its ids, as the pairs have it (AB_MCP_Sync_Proposal::
			// SPACES): a post, an attachment (branch 10) and a menu item in that
			// of posts, a term and a menu in that of terms (branch 11).
			$space = null;
			foreach ( AB_MCP_Sync_Proposal::SPACES as $name => $kinds ) {
				if ( in_array( (string) $one['kind'], $kinds, true ) ) {
					$space = $name;
				}
			}
			if ( null !== $space ) {
				$pending[ $space ][ (int) $one['staging_ref'] ] = true;
			}
		}
		return $pending;
	}

	/**
	 * The forms of AB_MCP_Sync_Forms::TYPES a run creates (AB_MCP_Sync_Forms::judged()).
	 * Only for the check before the first write, as pending(): the boundary
	 * finds them made.
	 *
	 * @param array[] $items The objects of the plan.
	 * @param array   $lines lines().
	 * @return array<int,string> Their numbers on the staging site => their hash, '' for none.
	 */
	private static function pending_forms( array $items, array $lines ) {
		$out = array();
		foreach ( $items as $one ) {
			$line = 'create' === ( $one['op'] ?? null ) && isset( AB_MCP_Sync_Forms::TYPES[ $one['subtype'] ?? '' ] ) ? self::line_of( $one, $lines ) : null;
			if ( is_array( $line ) ) {
				$out[ (int) $one['staging_ref'] ] = AB_MCP_Sync_Forms::hash_of( $line );
			}
		}
		return $out;
	}

	/**
	 * The templates and template parts a run creates, by the names other
	 * objects name them by (branch 9b): the rule order_name() of the writer of
	 * the subtype of each object the run creates (in Pro a template part as
	 * part:theme//slug, a content names it so, core/template-part; a template
	 * as template:slug, a page names it so in _wp_page_template; Zweig 7: the
	 * core names no type), from the identity of its line; a writer without
	 * the rule, or one that gives no name, adds none. Only for the check
	 * before the first write, as pending(): the boundary finds them made.
	 *
	 * @param array[] $items The objects of the plan.
	 * @param array   $lines lines().
	 * @return array<string,true> The names of order_name() => true.
	 */
	private static function pending_named( array $items, array $lines ) {
		$out = array();
		foreach ( $items as $one ) {
			if ( ! isset( $one['op'], $one['kind'], $one['subtype'] ) || 'create' !== $one['op'] || 'post' !== $one['kind'] ) {
				continue;
			}
			$line = self::line_of( $one, $lines );
			if ( is_wp_error( $line ) || ! isset( $line['identity']['post_name'], $line['identity']['theme'] ) || ! is_string( $line['identity']['post_name'] ) || ! is_string( $line['identity']['theme'] ) ) {
				continue;
			}
			$w = self::writer( (string) $one['kind'], (string) $one['subtype'] );
			if ( self::has_rule( $w, 'order_name' ) && is_string( $name = $w::order_name( $line ) ) ) {
				$out[ $name ] = true;
			}
		}
		return $out;
	}

	/**
	 * The objects of the run whose planned version counts for the check of a
	 * navigation, for the check before the first write: the rule planned() of
	 * the first writer of a subtype of the run that has it (in Pro, the writer
	 * of the template types; Zweig 7: the core names no type), with all the
	 * objects of the plan and their lines; none where no writer of the run has
	 * the rule (a navigation then asks nothing of them, as without Pro).
	 *
	 * @param array[] $items The objects of the plan.
	 * @param array   $lines lines().
	 * @return array[]
	 */
	private static function planned_by_rule( array $items, array $lines ) {
		foreach ( $items as $one ) {
			if ( ! isset( $one['kind'], $one['subtype'] ) ) {
				continue;
			}
			$w = self::writer( (string) $one['kind'], (string) $one['subtype'] );
			if ( self::has_rule( $w, 'planned' ) ) {
				return $w::planned( $items, $lines );
			}
		}
		return array();
	}

	/**
	 * Put the entrance of the forward way of the code, or take it away
	 * (null): the class of the operations of the code in Pro, nothing else.
	 * Only a loaded class with every method the readers call (item(),
	 * counts(), run(), finding()), each public and static, takes the place;
	 * anything else leaves it empty (Codex round 8.1, 1).
	 *
	 * @param string|null $code The name of the class.
	 */
	public static function admit_code( $code ) {
		$whole = is_string( $code );
		foreach ( array( 'item', 'counts', 'run', 'finding' ) as $method ) {
			$whole = $whole && method_exists( $code, $method ) && is_callable( array( $code, $method ) );
		}
		self::$code = $whole ? $code : null;
	}

	/**
	 * Whether a step is one of the code, and what the entrance of the
	 * forward way answers for it (D5 of the seam), in one line as
	 * item() of the operations of the code decides it: with the entrance its
	 * answer; without it null where the plan of the run holds no key code
	 * (a run of the contents: the core goes on as before), else the text
	 * the core has for a kind no step writes, as boundary() fails a step
	 * with it: the step fails, nothing is staged or swapped, and the check
	 * of the run names it.
	 *
	 * @param array $plan The plan of the run.
	 * @param int   $seq  The step.
	 * @return array|null|WP_Error|string
	 */
	private static function code_item( array $plan, $seq ) {
		if ( null !== self::$code ) {
			return call_user_func( array( self::$code, 'item' ), $plan, $seq );
		}
		/* translators: %s: kind of the object, as the tools name it (post, term, …). */
		return array_key_exists( 'code', $plan ) ? sprintf( __( 'No step of this version writes the kind %s.', 'alphabridge-mcp' ), 'code' ) : null;
	}

	/**
	 * run_verify(): counts() of the entrance, else each write step (D5 of the seam).
	 * An answer of counts() that is no bool counts no step: it is the text
	 * of a finding of the check (the one the core has without the entrance),
	 * which run_verify() takes into the result in whatever stage it goes on,
	 * never a written step (Codex round 8.1, 1; its confirmation, B1).
	 *
	 * @param array $run The run.
	 * @param array $one A step of it.
	 * @return bool|string Whether the check counts the step, or the text of its finding.
	 */
	private static function code_counts( array $run, array $one ) {
		if ( null !== self::$code ) {
			$counts = call_user_func( array( self::$code, 'counts' ), $run, $one );
			/* translators: %s: kind of the object, as the tools name it (post, term, …). */
			return is_bool( $counts ) ? $counts : sprintf( __( 'No step of this version writes the kind %s.', 'alphabridge-mcp' ), 'code' );
		}
		return 'write' === $one['op'];
	}

	/**
	 * Phase 5: one write boundary (decision 17), under the lock of the call
	 * (next()); the takeover lock of the object given back in every way.
	 *
	 * @param array $run  Run.
	 * @param array $step Step.
	 * @param array $ctx  context().
	 * @return array|WP_Error next.
	 */
	private static function run_write( array $run, array $step, array $ctx ) {
		$plan = is_array( $run['plan'] ) ? $run['plan'] : array();
		// A step of a run of the code (Z8b branch 5): its one entrance (run()
		// of the class in $code, Z24; D5), by the unit the plan names for it;
		// without the entrance it fails, without a unit it refuses (never an object).
		$unit = self::code_item( $plan, $step['seq'] );
		if ( is_string( $unit ) ) {
			return self::fail_step( (int) $run['run_id'], (int) $step['seq'], 'planned', $unit );
		}
		if ( null !== $unit ) {
			return is_wp_error( $unit ) ? $unit : call_user_func( array( self::$code, 'run' ), $run, $step, $unit );
		}
		$item = null;
		foreach ( isset( $plan['objects'] ) && is_array( $plan['objects'] ) ? $plan['objects'] : array() as $one ) {
			if ( (int) $one['seq'] === (int) $step['seq'] ) {
				$item = $one;
			}
		}
		if ( null === $item ) {
			/* translators: %d: step number. */
			return new WP_Error( 'ab_mcp_sync_run_invalid', sprintf( __( 'The plan of the run names no object for step %d. Ask for the status of the run (wp_site_push action=status).', 'alphabridge-mcp' ), (int) $step['seq'] ) );
		}
		try {
			return 'remove' === $item['op'] ? self::boundary_out( $run, $step, $item, $ctx ) : self::boundary( $run, $step, $item, $ctx );
		} finally {
			AB_MCP_Sync_Guard::end( (int) $run['run_id'], (int) $step['seq'] );
		}
	}

	/**
	 * The boundary itself, under the lock of the call, on the run as the
	 * call read it under that lock (fresh()).
	 *
	 * @param array $run  Run.
	 * @param array $step Step.
	 * @param array $item Item of the plan.
	 * @param array $ctx  context().
	 * @return array|WP_Error
	 */
	private static function boundary( array $run, array $step, array $item, array $ctx ) {
		$run_id  = (int) $run['run_id'];
		$seq     = (int) $step['seq'];
		// The parent step of an attachment the run created (branch 10), or the
		// step that sets the positions of its new menu: an update of that
		// object, the one its step made.
		if ( 'attach' === $item['op'] ) {
			$item = self::attach_item( $run, $item );
			if ( is_wp_error( $item ) ) {
				return self::fail_step( $run_id, $seq, 'planned', $item->get_error_message() );
			}
		}
		$w       = self::writer( $item['kind'], $item['subtype'] );
		$live_id = 'update' === $item['op'] ? self::live_of( $w, $item['live_ref'] ) : null;
		$before  = null;
		if ( null === $w ) {
			/* translators: %s: kind of the object, as the tools name it (post, term, …). */
			return self::fail_step( $run_id, $seq, 'planned', sprintf( __( 'No step of this version writes the kind %s.', 'alphabridge-mcp' ), $item['kind'] ) );
		}
		if ( null !== $live_id ) {
			$before = AB_MCP_Sync_Pairs::snapshot( (int) $item['pair_id'] );
			if ( is_wp_error( $before ) ) {
				return self::fail_step( $run_id, $seq, 'planned', $before->get_error_message() );
			}
			if ( ! hash_equals( (string) $item['pair_hash'], AB_MCP_Sync_Pairs::snapshot_hash( $before ) ) ) {
				/* translators: %d: number of the pair. */
				return self::fail_step( $run_id, $seq, 'planned', sprintf( __( 'The pair %d changed since the plan; nothing was written. Make a new report and plan again.', 'alphabridge-mcp' ), (int) $item['pair_id'] ) );
			}
		} elseif ( isset( $item['back_pair'] ) ) {
			// Deleted here and made anew: the pair as it is, for the way back (pair_out()).
			$pair   = AB_MCP_Sync_Pairs::get( (int) $item['back_pair'] );
			$before = is_array( $pair ) && self::pair_waits( $item, $pair ) ? AB_MCP_Sync_Pairs::snapshot( (int) $item['back_pair'] ) : null;
			if ( ! is_string( $before ) ) {
				/* translators: %d: number of the pair. */
				return self::fail_step( $run_id, $seq, 'planned', sprintf( __( 'The pair %d changed since the plan; nothing was written. Make a new report and plan again.', 'alphabridge-mcp' ), (int) $item['back_pair'] ) );
			}
		}
		$journal = array(
			'object' => array(
				'kind'        => $item['kind'],
				'op'          => $item['op'],
				'staging_ref' => (string) $item['staging_ref'],
				'live_ref'    => null === $live_id ? null : (string) $live_id,
				'pair_id'     => $item['pair_id'] ?? $item['back_pair'] ?? null,
				'as_draft'    => ! empty( $item['as_draft'] ),
				'target'      => null,
				// Whether the object deviated within the step (deviated(): the
				// part and why), null where it did not; a journal without the
				// key is of an earlier build (revert_boundary(): fail closed).
				'deviated'    => null,
			) + array_intersect_key( $item, array( 'back' => true ) ),
			'backup' => null,
			'parts'  => array(),
		);
		// (2) The step begun, with the state of its pair before.
		$begun = AB_MCP_Sync_Run::update_step(
			$run_id,
			$seq,
			array(
				'state'       => 'begun',
				'parts'       => $journal,
				'pair_before' => $before,
			),
			'planned'
		);
		if ( is_wp_error( $begun ) ) {
			return $begun;
		}
		AB_MCP_Sync_Run::touch( $run_id );
		// (3) The takeover lock of the object (its kind names what it covers).
		$covers = $w::guard_of( $live_id, (string) $item['subtype'] );
		$guard  = AB_MCP_Sync_Guard::begin( $run_id, $seq, $covers['posts'], $covers['taxonomies'], isset( $covers['options'] ) ? $covers['options'] : array(), $covers['terms'] );
		if ( is_wp_error( $guard ) ) {
			return self::fail_step( $run_id, $seq, 'begun', $guard->get_error_message(), $journal );
		}
		// (4) The target and the rights again, fresh.
		$lines = self::lines( $run );
		if ( is_wp_error( $lines ) ) {
			return self::fail_step( $run_id, $seq, 'begun', $lines->get_error_message(), $journal );
		}
		$address = isset( $item[ AB_MCP_Sync_Post_Writer::ADDRESS ] );
		$line    = $address ? array() : self::line_of( $item, $lines );
		if ( is_wp_error( $line ) ) {
			return self::fail_step( $run_id, $seq, 'begun', $line->get_error_message(), $journal );
		}
		// The files of the packages of media of the run (branch 10).
		$ctx['media'] = $lines['media'];
		// For a navigation, the objects of the run by the state of their steps.
		$ctx['planned'] = self::planned_of( $run, $w, $lines );
		if ( is_wp_error( $ctx['planned'] ) ) {
			return self::fail_step( $run_id, $seq, 'begun', $ctx['planned']->get_error_message(), $journal );
		}
		// The targets a step of one piece names by a pair, read again under
		// the lock (K6, as the check before the first write).
		$bound = AB_MCP_Sync_Single::unbound( $item, $ctx['map'] );
		if ( null !== $bound ) {
			return self::fail_step( $run_id, $seq, 'begun', $bound->get_error_message(), $journal );
		}
		$prepared = $w::target_of( $line, $item, AB_MCP_Sync_Forms::numbered( $line, (string) $item['kind'], $ctx ) );
		if ( is_wp_error( $prepared ) ) {
			return self::fail_step( $run_id, $seq, 'begun', $prepared->get_error_message(), $journal );
		}
		$prepared += array_intersect_key( $item, array( 'back' => true ) );
		$ok        = $w::precheck( $prepared, $live_id, (int) $ctx['now'] );
		$ok        = is_wp_error( $ok ) ? $ok : AB_MCP_Sync_Forms::refusal( $line, (string) $item['kind'], $live_id, $ctx );
		$ok        = is_wp_error( $ok ) ? $ok : AB_MCP_Sync_Popups::refusal( $line, (string) $item['kind'], $live_id, $ctx );
		$ok        = is_wp_error( $ok ) ? $ok : AB_MCP_Sync_Languages::refusal( $line, (string) $item['kind'], $live_id );
		if ( is_wp_error( $ok ) ) {
			// A page that became the home page since the check, whose form this site does not have any more, or that would not have its language here: the click leaves it and goes on (AB_MCP_Transfer_Held::drafts()).
			$why  = (array) $ok->get_error_data();
			$left = 'post:home' === ( $why['lock']['key'] ?? null ) || isset( $why['facts']['form'] ) || isset( $why['facts']['language'] );
			return self::fail_step( $run_id, $seq, 'begun', $ok->get_error_message(), $journal, false, $left ? self::finding( $item + array( 'seq' => $seq ), $ok->get_error_message(), $ok ) : null );
		}
		$current = null === $live_id ? null : $w::current( $live_id );
		if ( is_wp_error( $current ) ) {
			return self::fail_step( $run_id, $seq, 'begun', $current->get_error_message(), $journal );
		}
		if ( null !== $live_id ) {
			if ( null === $current ) {
				/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site. */
				return self::fail_step( $run_id, $seq, 'begun', sprintf( __( 'The %1$s %2$s of this site is no longer there; nothing was written.', 'alphabridge-mcp' ), $item['kind'], $live_id ), $journal );
			}
			// A menu whose position a step of this run moved is compared as it was before that (its rule planned_hash()).
			$hash = isset( $item['places'] ) && self::has_rule( $w, 'planned_hash' ) ? $w::planned_hash( $live_id, $item, $ctx['source'] ) : $w::live_hash( $live_id, $ctx['source'] );
			if ( null === $hash || ! hash_equals( (string) $item['live_hash'], $hash ) ) {
				/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site. */
				return self::fail_step( $run_id, $seq, 'begun', sprintf( __( 'The %1$s %2$s of this site changed since the plan (or cannot be read whole); nothing was written. Make a new report and plan again.', 'alphabridge-mcp' ), $item['kind'], $live_id ), $journal );
			}
			$ok = $w::live_rule( $live_id, $ctx['source'] );
			if ( is_wp_error( $ok ) ) {
				return self::fail_step( $run_id, $seq, 'begun', $ok->get_error_message(), $journal );
			}
		} elseif ( is_array( $pair = AB_MCP_Sync_Pairs::find_staging( (string) $item['source_id'], (string) $item['kind'], (string) $item['staging_ref'] ) ) && ! self::pair_waits( $item, $pair ) ) {
			/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on the staging site. */
			return self::fail_step( $run_id, $seq, 'begun', sprintf( __( 'The %1$s %2$s of the staging site has a pair here since the plan; it is not created anew.', 'alphabridge-mcp' ), $item['kind'], $item['staging_ref'] ), $journal );
		}
		$prepared = method_exists( $w, 'with_text' ) ? $w::with_text( $prepared, $current ) : $prepared;
		if ( is_wp_error( $prepared ) ) {
			// A rule of the page itself, found only here: the click leaves it and goes on (AB_MCP_Transfer_Held::drafts()).
			return self::fail_step( $run_id, $seq, 'begun', $prepared->get_error_message(), $journal, false, self::finding( $item + array( 'seq' => $seq ), $prepared->get_error_message(), $prepared ) );
		}
		$journal['object'] = self::aimed( $journal['object'], $prepared, $current );
		$out               = null !== $live_id && AB_MCP_Sync_Out::TRASHED === ( $item['back'] ?? null );
		if ( $out ) {
			// Out of the trash: its notes there, which are no part of it, for the way back.
			$journal['object']['notes'] = AB_MCP_Sync_Out::notes( $live_id );
			if ( null === $journal['object']['notes'] ) {
				return self::fail_step( $run_id, $seq, 'begun', $w::unread( sprintf( 'The post %d of this site could not be read whole.', (int) $live_id ) )->get_error_message(), $journal );
			}
		}
		// (5) The backup, checked by its hash; without it no mutation. First
		// whether it fits what the run booked beside the backups it holds
		// (AB_MCP_Sync_Backup::fits(); GitHub Codex round 6 on free#137, P2:
		// the plan reserves from the rows of this site, and the writer holds
		// the run to its booking before each backup).
		// A new object leaves a mark; one whose step sets fields of a row other
		// objects share (the positions of a new menu, branch 11) keeps those
		// fields as they are now, for its way back (decision 23: the
		// positions go back, the new object stays).
		$kept = null === $current ? array(
			'absent'   => true,
			'identity' => $prepared['identity'],
		) + ( method_exists( $w, 'shared_state' ) ? array( 'parts' => $w::shared_state() ) : array() ) : $current;
		$fits = AB_MCP_Sync_Backup::fits( $run_id, $kept );
		if ( is_wp_error( $fits ) ) {
			return self::fail_step( $run_id, $seq, 'begun', $fits->get_error_message(), $journal );
		}
		$backup = AB_MCP_Sync_Backup::put( $run_id, sprintf( 'step-%04d', $seq ), $kept );
		if ( is_wp_error( $backup ) ) {
			return self::fail_step( $run_id, $seq, 'begun', $backup->get_error_message(), $journal );
		}
		$journal['backup'] = $backup;
		// (6) The parts, written ahead: the row, each meta key (of the target
		// and of this site), each taxonomy. Each with its hash before (the
		// backup), its target, its state (a description), and the marks of
		// ownership write_parts() sets: pre and post, the hashes read right
		// before and right after a call of the step's own; own, own_after and
		// own_target where that call changed the part (the ownership rule).
		if ( null === $current ) {
			$journal['object']['after'] = self::newest() + array_intersect_key( (array) ( $prepared['args'] ?? array() ), array_flip( array( 'name', 'slug' ) ) );
		}
		$parts = array();
		foreach ( $w::journal_parts( $prepared, $current ) as $one ) {
			$parts[] = array(
				'part'       => (string) $one['part'],
				'way'        => (string) $one['way'],
				'before'     => $one['before'],
				'target'     => (string) $one['target'],
				'state'      => 'planned',
				'after'      => null,
				'pre'        => null,
				'post'       => null,
				'own'        => false,
				'own_after'  => null,
				'own_target' => null,
			);
		}
		$journal['parts'] = $parts;
		$ahead            = AB_MCP_Sync_Run::update_step( $run_id, $seq, array( 'parts' => $journal ), 'begun' );
		if ( is_wp_error( $ahead ) ) {
			// Nothing of the object is written without its journal ahead
			// (decision 17; GitHub Codex round 9 on free#137, P2).
			/* translators: %s: the error of the database (one or more whole sentences). */
			return self::fail_step( $run_id, $seq, 'begun', sprintf( __( 'The journal of the step could not be written ahead of its first part, so nothing of the object was written (%s)', 'alphabridge-mcp' ), $ahead->get_error_message() ) );
		}
		// The files of an attachment, before its row (files_first()).
		$laid    = self::files_first( $run_id, $seq, $journal, $prepared, $lines, $live_id, $item, $w );
		$journal = $laid['journal'];
		if ( isset( $laid['ended'] ) ) {
			return $laid['ended'];
		}
		// The writes, part by part, each read back under the lock.
		$outcome = self::write_parts( $run_id, $seq, $journal, $prepared, $current, $live_id, $w, $ctx['source'], $stops );
		if ( isset( $outcome['refused'] ) ) {
			// Nothing of it is here: the click leaves it and goes on (AB_MCP_Transfer_Held::drafts()).
			return self::fail_step( $run_id, $seq, 'begun', $outcome['message'], $journal, false, self::finding( $item + array( 'seq' => $seq ), $outcome['message'], $outcome['refused'] ) );
		}
		$journal = self::settled( $outcome['journal'] );
		$live_id = $outcome['live_id'];
		if ( $out && null === AB_MCP_Sync_Out::deleted( $live_id ) ) {
			AB_MCP_Sync_Out::brought( $live_id );
		}
		AB_MCP_Change_Lock::touch();
		if ( 'done' !== $outcome['state'] ) {
			// Deviating or failed: the pair of a new object made residual
			// (the object stays), the pair of one here left as it was or
			// made unclear.
			$pair_id = isset( $item['pair_id'] ) ? (int) $item['pair_id'] : null;
			$rest    = null;
			if ( 'create' === $item['op'] && null !== $live_id ) {
				$made = self::pair_for_new( $run, $item, $live_id, $prepared, 'residual' );
				if ( is_array( $made ) ) {
					$pair_id = (int) $made['id'];
				} else {
					// Without its pair no comparison knows the object: an error of the database, a chain stops at it.
					$stops = true;
				}
				$rest = self::rest( $item, $live_id );
			} elseif ( null !== $pair_id && array() !== self::made_in( $w, $journal, $live_id ) ) {
				// A part of the unit the step made and that stays (a widget
				// instance, branch 11; decisions 23 and 28): the whole unit is
				// a rest, its bases of before kept, its mapping of the run in
				// base_extra, so no later run makes the part a second time.
				$kept = self::unit_rest( $pair_id, $prepared );
				$rest = self::rest( $item, $live_id ) + array( 'made' => self::made_in( $w, $journal, $live_id ) );
				if ( is_wp_error( $kept ) ) {
					$outcome['state']    = 'unclear';
					$outcome['message'] .= ' ' . self::unit_rest_failed( $kept );
				}
			} elseif ( null !== $pair_id && 'unclear' === $outcome['state'] ) {
				AB_MCP_Sync_Pairs::set_state( $pair_id, 'unclear', AB_MCP_Sync_Pairs::snapshot_hash( AB_MCP_Sync_Pairs::snapshot( $pair_id ) ) );
			}
			$result = array(
				'message'  => $outcome['message'],
				'live_ref' => null === $live_id ? null : (string) $live_id,
			);
			if ( null !== $rest ) {
				$result['rest'] = $rest;
			}
			if ( null !== $live_id && self::splits( $journal ) ) {
				$result = self::if_live( $result, $live_id, ! $stops );
			}
			$result = self::with_files( $result, $journal, $w );
			$ended  = self::end_step( $run_id, $seq, array( 'state' => $outcome['state'], 'parts' => $journal, 'result' => $result, 'pair_id' => $pair_id ) );
			if ( is_wp_error( $ended ) ) {
				return $ended;
			}
			return array( 'next' => $outcome['message'] . ' ' . __( 'The steps that depend on this object are skipped.', 'alphabridge-mcp' ) . ' The run goes on with the next step (action=next).' );
		}
		// (7) The object as a whole against the target: a deviation like any
		// other (deviated()), the parts left with their values before.
		$hash = $w::live_hash( $live_id, $ctx['source'] );
		if ( null === $hash || ! hash_equals( $prepared['target_hash'], $hash ) ) {
			$outcome = self::deviated( $journal, 0, __( 'Every part read back as written, but the object as a whole does not hash to its target (a filter of this site changed what the rows hold, or the object cannot be read whole).', 'alphabridge-mcp' ), $live_id, $current );
			$journal = $outcome['journal'];
			$pair_id = isset( $item['pair_id'] ) ? (int) $item['pair_id'] : null;
			$rest    = null;
			if ( 'create' === $item['op'] ) {
				$made = self::pair_for_new( $run, $item, $live_id, $prepared, 'residual' );
				if ( is_array( $made ) ) {
					$pair_id = (int) $made['id'];
				}
				$rest = self::rest( $item, $live_id );
			} elseif ( null !== $pair_id && array() !== self::made_in( $w, $journal, $live_id ) ) {
				// A widget instance the step made stays (branch 11): the unit a rest.
				$kept = self::unit_rest( $pair_id, $prepared );
				$rest = self::rest( $item, $live_id ) + array( 'made' => self::made_in( $w, $journal, $live_id ) );
				if ( is_wp_error( $kept ) ) {
					$outcome['message'] .= ' ' . self::unit_rest_failed( $kept );
				}
			} elseif ( null !== $pair_id ) {
				AB_MCP_Sync_Pairs::set_state( $pair_id, 'unclear', AB_MCP_Sync_Pairs::snapshot_hash( AB_MCP_Sync_Pairs::snapshot( $pair_id ) ) );
			}
			$message = $outcome['message'] . ( null === $rest ? '' : ' ' . __( 'The object is new: it stays as a rest.', 'alphabridge-mcp' ) );
			$result  = array(
				'message'  => $message,
				'live_ref' => (string) $live_id,
			);
			if ( null !== $rest ) {
				$result['rest'] = $rest;
			}
			$result = self::splits( $journal ) ? self::if_live( $result, $live_id, false ) : $result;
			$result = self::with_files( $result, $journal, $w );
			$ended  = self::end_step( $run_id, $seq, array( 'state' => 'unclear', 'parts' => $journal, 'result' => $result, 'pair_id' => $pair_id ) );
			return is_wp_error( $ended ) ? $ended : array( 'next' => $message );
		}
		// (8) Done: the pair with its new bases (or made), the step done.
		$pair_id = isset( $item['pair_id'] ) ? (int) $item['pair_id'] : null;
		if ( 'create' === $item['op'] ) {
			$made = self::pair_for_new( $run, $item, $live_id, $prepared, 'active' );
			if ( is_wp_error( $made ) ) {
				$result = array(
					/* translators: %s: the error of the object pairs (one or more whole sentences). */
					'message'  => sprintf( __( 'The object was written as its target, but its pair could not be made. %s', 'alphabridge-mcp' ), $made->get_error_message() ),
					'live_ref' => (string) $live_id,
					'rest'     => self::rest( $item, $live_id ),
				);
				$ended = self::end_step( $run_id, $seq, array( 'state' => 'unclear', 'parts' => $journal, 'result' => $result ) );
				return is_wp_error( $ended ) ? $ended : array( 'next' => $result['message'] );
			}
			$pair_id = (int) $made['id'];
		} else {
			$rebased = $address ? self::ran( $run_id, $pair_id, $before, $hash ) : AB_MCP_Sync_Pairs::rebase(
				$pair_id,
				array(
					'canon'        => AB_MCP_Sync_Canon::VERSION,
					'base_live'    => $hash,
					'base_staging' => (string) $item['staging_hash'],
					'base_origin'  => 'push',
					'override'     => $prepared['as_draft'] ? array( 'post_status' => 'draft' ) : null,
					'last_run'     => $run_id,
				) + self::extra_of( $prepared, $before ),
				AB_MCP_Sync_Pairs::snapshot_hash( $before )
			);
			if ( is_wp_error( $rebased ) ) {
				$result = array(
					/* translators: %s: the error of the object pairs (one or more whole sentences). */
					'message'  => sprintf( __( 'The object was written as its target, but its pair did not take the new bases. %s', 'alphabridge-mcp' ), $rebased->get_error_message() ),
					'live_ref' => (string) $live_id,
				);
				$ended = self::end_step( $run_id, $seq, array( 'state' => 'unclear', 'parts' => $journal, 'result' => $result ) );
				return is_wp_error( $ended ) ? $ended : array( 'next' => $result['message'] );
			}
		}
		$message = $prepared['as_draft']
			/* translators: 1: kind of the object, in the language of the site as the page «Staging» names it (post, term, …), 2: its reference on the staging site, 3: its reference on this site. */
			? sprintf( __( 'The %1$s %2$s of the staging site was written as %1$s %3$s of this site with the status draft (the confirmed choice); read back as its target.', 'alphabridge-mcp' ), AB_MCP_Sync_Said::kind( $item['kind'] ), $item['staging_ref'], $live_id )
			/* translators: 1: kind of the object, in the language of the site as the page «Staging» names it (post, term, …), 2: its reference on the staging site, 3: its reference on this site. */
			: sprintf( __( 'The %1$s %2$s of the staging site was written as %1$s %3$s of this site; read back as its target.', 'alphabridge-mcp' ), AB_MCP_Sync_Said::kind( $item['kind'] ), $item['staging_ref'], $live_id );
		if ( $address ) {
			/* translators: 1: number of the page, 2: its new address (slug). */
			$message = sprintf( __( 'The page %1$d of this site now has the address %2$s and is otherwise as it was, so that the page written after it can have the address this one had.', 'alphabridge-mcp' ), $live_id, $item[ AB_MCP_Sync_Post_Writer::ADDRESS ] );
		} elseif ( ! empty( $prepared['parent_later'] ) ) {
			$message .= ' ' . __( 'It hangs under no post yet: a step of its own sets its parent once the run has written that post.', 'alphabridge-mcp' );
		} elseif ( ! empty( $item['attach'] ) && 'attachment' === $item['kind'] ) {
			$message .= ' ' . __( 'Its parent is set.', 'alphabridge-mcp' );
		}
		$result = array(
			'message'  => $message,
			'live_ref' => (string) $live_id,
			'created'  => 'create' === $item['op'],
			'pair_id'  => $pair_id,
			'status'   => $prepared['status'],
			'title'    => $w::title_of( $prepared ),
		) + self::left_of( $prepared );
		// The old sizes of an attachment into its backup only now, every part
		// written as its target (after_parts(); Z8b limit 9, Codex on F5, 2).
		list( $journal, $result ) = self::after_parts( $run_id, $seq, $journal, $live_id, $w, $result );
		$result                   = self::with_files( $result, $journal, $w );
		$ended = self::end_step( $run_id, $seq, array( 'state' => 'done', 'parts' => $journal, 'result' => $result, 'pair_id' => $pair_id ) );
		if ( 'create' !== $item['op'] ) {
			self::pages_end( $w, self::shared_parts( $journal ) );
		}
		return is_wp_error( $ended ) ? $ended : array( 'next' => $result['message'] . ' Call action=next for the next step.' );
	}

	/**
	 * Whether the pair of an object of the staging site a step makes here is no
	 * hindrance: it is the one its item names (back_pair), as the plan bound it,
	 * and its object here is deleted for good, by its own row (AB_MCP_Sync_Out::
	 * deleted()). The step moves it on to the new one (pair_for_new()).
	 *
	 * @param array $item An item of the plan.
	 * @param array $pair The pair of its object there.
	 * @return bool
	 */
	public static function pair_waits( array $item, array $pair ) {
		$is = (int) ( $item['back_pair'] ?? 0 ) === (int) $pair['id'] ? AB_MCP_Sync_Pairs::snapshot( (int) $pair['id'] ) : null;
		return is_string( $is ) && hash_equals( (string) ( $item['pair_hash'] ?? '' ), AB_MCP_Sync_Pairs::snapshot_hash( $is ) ) && AB_MCP_Sync_Out::DELETED === AB_MCP_Sync_Out::deleted( (int) $pair['live_ref'] );
	}

	/**
	 * Waits until the pages visitors asked for before a step moved a position
	 * of a menu are out (PAGE_SECONDS), forward and on the way back: such a
	 * page read the position before, and shows the menu that stood there only
	 * once it comes to it. What goes next is that menu, or items of it. Not
	 * with a writer without the rule places(), an older AlphaBridge Pro: there
	 * the menu that held the position gives it up first, and none may stand
	 * there until the next step.
	 *
	 * @param string|null $w     The writer of the menus.
	 * @param array[]     $moved The positions the step moved (shared_parts()); none, and it does not wait.
	 */
	private static function pages_end( $w, array $moved ) {
		if ( array() !== $moved && self::has_rule( $w, 'places' ) ) {
			sleep( self::PAGE_SECONDS );
		}
	}

	/**
	 * The boundary of a step remove (Z8b limit 10, Option A: a font family
	 * or font face removed on staging, chosen by its number in select,
	 * AB_MCP_Sync_Push::font_out()), under the lock of the call, on the run
	 * as the call read it: the step begun with the snapshot of its pair; the
	 * takeover lock of the object; the object read and checked against the
	 * hash the plan bound (the one the report compared, unchanged there
	 * since the base of its pair: row 3), kept as it is in the backup of the
	 * step, read back; then its writer takes it out (kept_out(), the
	 * contract of take_out()): its rows and meta into the backup of the step
	 * first, read back, then removed; the object alone (a font family after
	 * the steps of its faces, AB_MCP_Sync_Push::faces_first()).
	 * Done where it is gone and something was kept, the references in the
	 * journal (out) for the way back (revert_out()); failed where its writer
	 * took nothing out (why); unclear where it did not end. Its pair keeps its
	 * bases and takes the number of the run (ran()): the next report finds the object removed on both sides
	 * (row 10). The font file goes with a later run of the code (font_note()).
	 * A post or page in the trash of the staging site goes the same way up to
	 * its backup, asked once more what holds it (AB_MCP_Sync_Out::stays());
	 * then the entrance lays it into the trash of this site (trashed()).
	 * A menu goes with the items the plan bound (with), all in this one step,
	 * each read again under the lock as the menu is (with_changed()). Where a
	 * step of the run gave a position of it to another menu, it is compared as it
	 * was before that (planned_hash() of its writer), and what the way back
	 * brings is the menu as it is right before this step.
	 *
	 * @param array $run  Run.
	 * @param array $step Step.
	 * @param array $item Item of the plan.
	 * @param array $ctx  context().
	 * @return array|WP_Error
	 */
	private static function boundary_out( array $run, array $step, array $item, array $ctx ) {
		$run_id = (int) $run['run_id'];
		$seq    = (int) $step['seq'];
		$w      = self::writer( $item['kind'], $item['subtype'] );
		$trash  = AB_MCP_Sync_Out::step( $item );
		if ( ! self::takes_out( $item, $w ) ) {
			return self::fail_step( $run_id, $seq, 'planned', self::no_out( $item['kind'], $item['live_ref'] ) );
		}
		$live_id = self::live_of( $w, $item['live_ref'] );
		$before  = AB_MCP_Sync_Pairs::snapshot( (int) $item['pair_id'] );
		if ( is_wp_error( $before ) || ! hash_equals( (string) $item['pair_hash'], AB_MCP_Sync_Pairs::snapshot_hash( $before ) ) ) {
			/* translators: %d: number of the pair. */
			return self::fail_step( $run_id, $seq, 'planned', is_wp_error( $before ) ? $before->get_error_message() : sprintf( __( 'The pair %d changed since the plan; nothing was written. Make a new report and plan again.', 'alphabridge-mcp' ), (int) $item['pair_id'] ) );
		}
		$journal = array(
			'object' => array(
				'kind'        => $item['kind'],
				// Into the trash the row stays here: a change of it, which the
				// way back takes back as one (trashed()).
				'op'          => $trash ? 'update' : 'remove',
				'staging_ref' => (string) $item['staging_ref'],
				'live_ref'    => (string) $live_id,
				'pair_id'     => (int) $item['pair_id'],
				'as_draft'    => false,
				'target'      => null,
				// Its subtype for writer_of(): of a post its type, of a term its
				// taxonomy; a menu item has none.
				'identity'    => ( isset( $item['identity'] ) && is_array( $item['identity'] ) ? $item['identity'] : array() ) + ( 'menu_item' === $item['kind'] ? array() : array( in_array( $item['kind'], array( 'term', 'menu' ), true ) ? 'taxonomy' : 'post_type' => (string) $item['subtype'] ) ),
				// The hash it had when the step took it out (the plan bound
				// it): the way back lays it in again as it was.
				'before'      => (string) $item['live_hash'],
				'deviated'    => null,
			) + ( $trash ? array( 'trash' => true, 'sticky' => null, 'laid' => null ) : array() ) + self::with_noted( $item ),
			'backup' => null,
			'parts'  => array(),
		);
		$begun   = AB_MCP_Sync_Run::update_step( $run_id, $seq, array( 'state' => 'begun', 'parts' => $journal, 'pair_before' => $before ), 'planned' );
		if ( is_wp_error( $begun ) ) {
			return $begun;
		}
		AB_MCP_Sync_Run::touch( $run_id );
		$covers  = self::with_covered( $w::guard_of( $live_id, (string) $item['subtype'] ), $journal['object'] );
		$guard   = AB_MCP_Sync_Guard::begin( $run_id, $seq, $covers['posts'], $covers['taxonomies'], isset( $covers['options'] ) ? $covers['options'] : array(), $covers['terms'], false );
		$current = is_wp_error( $guard ) ? $guard : $w::current( $live_id );
		if ( ! is_array( $current ) ) {
			/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site. */
			return self::fail_step( $run_id, $seq, 'begun', is_wp_error( $current ) ? $current->get_error_message() : sprintf( __( 'The %1$s %2$s of this site is no longer there; nothing was written.', 'alphabridge-mcp' ), $item['kind'], $live_id ), $journal );
		}
		$moved = isset( $item['places'] ) && self::has_rule( $w, 'planned_hash' );
		$hash  = $moved ? $w::planned_hash( $live_id, $item, $ctx['source'] ) : $w::live_hash( $live_id, $ctx['source'] );
		if ( null === $hash || ! hash_equals( (string) $item['live_hash'], $hash ) ) {
			/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site. */
			return self::fail_step( $run_id, $seq, 'begun', sprintf( __( 'The %1$s %2$s of this site changed since the plan (or cannot be read whole); nothing was written. Make a new report and plan again.', 'alphabridge-mcp' ), $item['kind'], $live_id ), $journal );
		}
		if ( $moved ) {
			$journal['object']['before'] = (string) $w::live_hash( $live_id, $ctx['source'] );
		}
		// What holds it here asked again: a comment, or a page under it, may have come since the plan.
		$stays = $trash ? AB_MCP_Sync_Out::stays( $live_id, true, (string) ( $item['identity']['theme'] ?? '' ) ) : ( AB_MCP_Sync_Out::removes( $item ) ? AB_MCP_Sync_Out::holds( $item['kind'], $item['subtype'], (int) $live_id, AB_MCP_Sync_Out::with_menu( $journal['object'] ) ) : null );
		$held  = $stays['text'] ?? self::with_changed( $item, $ctx['source'] );
		if ( null !== $held ) {
			return self::fail_step( $run_id, $seq, 'begun', $held, $journal );
		}
		if ( $trash ) {
			$journal['object']['sticky'] = AB_MCP_Sync_Out::sticky( $live_id );
			if ( null === $journal['object']['sticky'] ) {
				return self::fail_step( $run_id, $seq, 'begun', __( 'Whether it is a sticky post of this site (the option sticky_posts) could not be read, so it is not laid into the trash.', 'alphabridge-mcp' ), $journal );
			}
		}
		$fits   = AB_MCP_Sync_Backup::fits( $run_id, $current );
		$backup = is_wp_error( $fits ) ? $fits : AB_MCP_Sync_Backup::put( $run_id, sprintf( 'step-%04d', $seq ), $current );
		if ( is_wp_error( $backup ) ) {
			return self::fail_step( $run_id, $seq, 'begun', $backup->get_error_message(), $journal );
		}
		// The backup in the journal before anything is taken out, as each
		// file its writer keeps (kept_out()): a request that ends after the
		// removal leaves the way back its references (Codex on F6/F7, 6).
		$journal['backup'] = $backup;
		if ( $trash ) {
			return self::trashed( $run_id, $seq, $item, $journal, $current, $before, $w, $ctx['source'] );
		}
		$noted             = AB_MCP_Sync_Run::update_step( $run_id, $seq, array( 'parts' => $journal ), 'begun' );
		if ( is_wp_error( $noted ) ) {
			return self::fail_step( $run_id, $seq, 'begun', $noted->get_error_message(), $journal );
		}
		$out = self::kept_out( $run_id, $seq, $live_id, $w, $journal + array( 'takes' => array_merge( array( (string) $live_id ), array_column( $item['with'] ?? array(), 'live' ) ) ), $current, __( 'Its writer did not end as the step asks: the object is neither gone with what it held kept first, nor left whole.', 'alphabridge-mcp' ), $covers, $journal, 'out' );
		if ( is_string( $out ) ) {
			/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site, 3: why (one or more whole sentences). */
			return self::fail_step( $run_id, $seq, 'begun', sprintf( __( 'Its writer does not take the %1$s %2$s out: %3$s It stays as it is; check it in wp-admin.', 'alphabridge-mcp' ), $item['kind'], $live_id, $out ), $journal );
		}
		$journal['out'] = $out['backup'];
		// The way back of an earlier run asks the pair whether a later one took it out (AB_MCP_Sync_Out::later()).
		$ran = self::ran( $run_id, (int) $item['pair_id'], $before );
		$ran = is_wp_error( $ran ) ? $ran : self::with_ran( $run_id, $journal['object'] );
		if ( is_wp_error( $ran ) ) {
			$out += array( 'unclear' => $ran->get_error_message() );
		}
		$result = array(
			'message'  => isset( $out['unclear'] )
				/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site, 3: what went wrong (one or more whole sentences). */
				? sprintf( __( 'The step began to take the %1$s %2$s out and did not end: %3$s What its writer kept of it first is in the backup of this step (backup), if anything. Check the object in wp-admin.', 'alphabridge-mcp' ), $item['kind'], $live_id, $out['unclear'] )
				/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site. */
				: sprintf( __( 'The %1$s %2$s is taken out of this site: it was as the report compared it, what it held went into the backup of this step (backup) and was read back before it was removed; the way back (wp_site_revert) lays it in again.', 'alphabridge-mcp' ), $item['kind'], $live_id ) . self::font_note( (string) $item['subtype'] ),
			'live_ref' => (string) $live_id,
			'backup'   => $out['backup'],
		);
		$ended          = self::end_step( $run_id, $seq, array( 'state' => isset( $out['unclear'] ) ? 'unclear' : 'done', 'parts' => $journal, 'result' => $result, 'pair_id' => (int) $item['pair_id'] ) );
		return is_wp_error( $ended ) ? $ended : array( 'next' => $result['message'] . ' Call action=next for the next step.' );
	}

	/**
	 * A post or page laid into the trash of this site by the entrance
	 * (boundary_out(), AB_MCP_Sync_Out), its backup checked: the journal of a
	 * change of its row first, the part planned, so that a request that ends
	 * in the call leaves nothing the way back would take for its own; then
	 * the entrance; then the post read back. Its answer does not count.
	 *
	 * Only where the post reads with the status trash is the row the step's
	 * own, and the target of the step is the post as it lies there. Read as it
	 * was, the step failed and its backup is no longer in its journal: it
	 * wrote nothing, so nothing counts it as written or takes it back.
	 * Anything else is unclear, also a post in the trash that does not read
	 * whole there or keeps the time of an earlier stay (dated()). Wherever it
	 * lies in the trash, the pair keeps its bases and takes the number of the
	 * run, by which the way back of an earlier run knows that a later one
	 * changed the object (AB_MCP_Transfer_All::later_of()).
	 *
	 * @param int    $run_id  Run.
	 * @param int    $seq     Step.
	 * @param array  $item    Item of the plan.
	 * @param array  $journal Journal, with the backup.
	 * @param array  $current The post before, as the backup holds it.
	 * @param string $before  The snapshot of its pair.
	 * @param string $w       Its writer.
	 * @param array  $source  AB_MCP_Sync_Inventory::source().
	 * @return array|WP_Error
	 */
	private static function trashed( $run_id, $seq, array $item, array $journal, array $current, $before, $w, array $source ) {
		$live_id          = (int) $item['live_ref'];
		$pair_id          = (int) $item['pair_id'];
		$row              = $w::row_hash( $current['row'] );
		$journal['parts'] = array(
			array(
				'part'       => 'row',
				'way'        => $w::WAY_ROW,
				'before'     => $row,
				'target'     => '',
				'state'      => 'planned',
				'after'      => null,
				'pre'        => $row,
				'post'       => null,
				'own'        => false,
				'own_after'  => null,
				'own_target' => null,
			),
		);
		// By the clock WordPress dates its note of the trash with (AB_MCP_Sync_Out::left()).
		$since                      = time();
		$journal['object']['since'] = $since;
		$ahead                      = AB_MCP_Sync_Run::update_step( $run_id, $seq, array( 'parts' => $journal ), 'begun' );
		if ( is_wp_error( $ahead ) ) {
			/* translators: %s: the error of the database (one or more whole sentences). */
			return self::fail_step( $run_id, $seq, 'begun', sprintf( __( 'The journal of the step could not be written ahead of its first part, so nothing of the object was written (%s)', 'alphabridge-mcp' ), $ahead->get_error_message() ) );
		}
		// Laying it there saves it: no revision of it is deleted by that.
		$w::keeping_revisions( $live_id, static fn() => AB_MCP_Sync_Out::take_out( $live_id ) );
		// Saving it, WordPress stores default for a template the active theme
		// does not have (wp_insert_post()): the one of before again.
		$w::restore_meta( $live_id, '_wp_page_template', $w::meta_values( $current, '_wp_page_template' ), $w::meta_hash( (array) $w::meta_values_now( $live_id, '_wp_page_template' ) ) );
		AB_MCP_Change_Lock::touch();
		$now = $w::current( $live_id );
		if ( $now === $current && AB_MCP_Sync_Out::sticky( $live_id ) === $journal['object']['sticky'] ) {
			$journal['backup'] = null;
			$journal['parts']  = array();
			return self::fail_step( $run_id, $seq, 'begun', __( 'WordPress did not lay it into the trash (another plugin may refuse it), and it is as it was.', 'alphabridge-mcp' ), $journal );
		}
		$state   = 'unclear';
		$message = is_wp_error( $now ) ? $now->get_error_message() : __( 'WordPress did not lay it into the trash as asked, and it no longer reads as it was. Check it in wp-admin.', 'alphabridge-mcp' );
		if ( is_array( $now ) && 'trash' === $now['row']['post_status'] ) {
			$after                       = $w::row_hash( $now['row'] );
			$hash                        = $w::live_hash( $live_id, $source );
			$journal['parts'][0]         = array_merge( $journal['parts'][0], array( 'target' => $after, 'state' => 'read', 'after' => $after, 'post' => $after, 'own' => true, 'own_after' => $after, 'own_target' => $after ) );
			$journal['object']['laid']   = AB_MCP_Sync_Out::laid( $now );
			$journal['object']['target'] = $hash;
			$rebased                     = self::ran( $run_id, $pair_id, $before );
			$dated                       = AB_MCP_Sync_Out::dated( $live_id, $since );
			$state                       = null !== $hash && is_array( $rebased ) && $dated ? 'done' : 'unclear';
			$message                     = ( $dated ? __( 'It is in the trash of this site, not deleted for good.', 'alphabridge-mcp' ) : $message )
				. ( null === $hash ? ' ' . __( 'Every part read back as written, but the object as a whole does not hash to its target (a filter of this site changed what the rows hold, or the object cannot be read whole).', 'alphabridge-mcp' ) : '' )
				. ( is_wp_error( $rebased ) ? ' ' . $rebased->get_error_message() : '' );
		}
		$result = array(
			'message'  => $message,
			'live_ref' => (string) $live_id,
		);
		$ended = self::end_step( $run_id, $seq, array( 'state' => $state, 'parts' => $journal, 'result' => $result, 'pair_id' => $pair_id ) );
		return is_wp_error( $ended ) ? $ended : array( 'next' => $message . ' Call action=next for the next step.' );
	}

	/**
	 * The number of a run that took an object out kept at its pair, which keeps
	 * its bases; or that gave a page here another address: then this site as it
	 * is after it is the base here, so that the next report compares the page as
	 * the one before it did.
	 *
	 * @param int|null $run_id Run; null for none.
	 * @param int    $pair_id Pair.
	 * @param string $before  Its snapshot before the step.
	 * @param string|null $live The new base of this site; null to keep it.
	 * @return array|WP_Error|null The pair as stored; null where it is gone.
	 */
	private static function ran( $run_id, $pair_id, $before, $live = null ) {
		$pair = AB_MCP_Sync_Pairs::get( $pair_id );
		return is_array( $pair ) ? AB_MCP_Sync_Pairs::rebase(
			$pair_id,
			array(
				'canon'        => (string) $pair['canon'],
				'base_live'    => $live ?? (string) $pair['base_live'],
				'base_staging' => (string) $pair['base_staging'],
				'base_origin'  => (string) $pair['base_origin'],
				'last_run'     => null === $run_id ? null : (int) $run_id,
			),
			AB_MCP_Sync_Pairs::snapshot_hash( $before )
		) : $pair;
	}

	/**
	 * The items a menu takes with it, as the journal of its step has them: live,
	 * the number here, pair, hash, as the plan bound it, and was, the last run of
	 * the pair before this one.
	 *
	 * @param array $item The item of the plan.
	 * @return array{with?:array[]} Empty for any other object.
	 */
	private static function with_noted( array $item ) {
		if ( 'menu' !== $item['kind'] ) {
			return array();
		}
		$out = array();
		foreach ( $item['with'] ?? array() as $one ) {
			$pair  = AB_MCP_Sync_Pairs::get( (int) $one['pair'] );
			$out[] = array(
				'live' => (string) $one['live'],
				'pair' => (int) $one['pair'],
				'hash' => (string) $one['hash'],
				'was'  => is_array( $pair ) && null !== $pair['last_run'] ? (int) $pair['last_run'] : null,
			);
		}
		return array( 'with' => $out );
	}

	/**
	 * Whether each item a menu took with it reads again as the plan bound it.
	 *
	 * @param array $object The object of the journal; none but a menu has with.
	 * @param array $source AB_MCP_Sync_Inventory::source().
	 * @return bool
	 */
	private static function with_whole( array $object, array $source ) {
		$w = self::writer( 'menu_item', 'nav_menu_item' );
		foreach ( (array) ( $object['with'] ?? array() ) as $one ) {
			$hash = null === $w ? null : $w::live_hash( (int) $one['live'], $source );
			if ( null === $hash || ! hash_equals( (string) $one['hash'], $hash ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * What the takeover lock of a step covers (guard_of()) with the items a menu
	 * takes out or in with it.
	 *
	 * @param array $covers guard_of() of the object.
	 * @param array $object The object of the journal.
	 * @return array
	 */
	private static function with_covered( array $covers, array $object ) {
		$covers['posts'] += array_fill_keys( array_keys( AB_MCP_Sync_Out::with_menu( $object )['menu_item'] ?? array() ), 'nav_menu_item' );
		return $covers;
	}

	/**
	 * The number of a run that took a menu out kept at the pair of each item that
	 * went with it (ran()), by which the way back of an earlier run knows it
	 * (AB_MCP_Sync_Out::later()); of the way back the number of before again.
	 *
	 * @param int   $run_id The run that took it out.
	 * @param array $object The object of the journal of its step.
	 * @param bool  $back   Whether the way back laid them in again.
	 * @return true|WP_Error
	 */
	private static function with_ran( $run_id, array $object, $back = false ) {
		foreach ( (array) ( $object['with'] ?? array() ) as $one ) {
			$pair = AB_MCP_Sync_Pairs::get( (int) $one['pair'] );
			if ( null === $pair || ( $back && is_array( $pair ) && (int) $pair['last_run'] !== (int) $run_id ) ) {
				continue;
			}
			$print = is_array( $pair ) ? AB_MCP_Sync_Pairs::snapshot( (int) $one['pair'] ) : $pair;
			$ran   = is_string( $print ) ? self::ran( $back ? $one['was'] : $run_id, (int) $one['pair'], $print ) : $print;
			if ( is_wp_error( $ran ) ) {
				return $ran;
			}
		}
		return true;
	}

	/**
	 * The sentence of the answer of a run of the contents that took a font
	 * family or font face out (the steering 14.12. 08:49, 1): its font file
	 * goes with a later run of the code, which a report offers where it
	 * reads the environment and no font face here names the file any more
	 * (the steering 08:49, 2; Codex on F6/F7, 15).
	 *
	 * @param string $subtype The subtype of the object.
	 * @return string
	 */
	private static function font_note( $subtype ) {
		require_once __DIR__ . '/class-sync-decision.php';
		return in_array( $subtype, AB_MCP_Sync_Decision::FONT_POSTS, true ) ? ' ' . __( 'Its font file goes with a later run of the code once no font face on this site names it any more: the next report made with the environment of the staging site (wp_site_diff with environment) then offers it for removal by its number, with no step by hand before.', 'alphabridge-mcp' ) : '';
	}

	/**
	 * The end of a step recorded, from begun: its state, journal, result
	 * and pair in one update. Where it cannot be saved (a database error, a
	 * record past AB_MCP_Sync_Run::MAX_PARTS), nothing more is written by
	 * the step and the call says so instead of reporting an end it did not
	 * record: the step stays begun, and the next call finds the run
	 * interrupted, with its two ways (GitHub Codex round 9 on free#137, P2:
	 * the end of a step was saved without its result being checked).
	 *
	 * @param int   $run_id Run.
	 * @param int   $seq    Step.
	 * @param array $set    state, parts, result, pair_id.
	 * @return true|WP_Error
	 */
	private static function end_step( $run_id, $seq, array $set ) {
		$done = AB_MCP_Sync_Run::update_step( $run_id, $seq, $set, 'begun' );
		if ( true !== $done ) {
			return new WP_Error(
				'ab_mcp_sync_run_journal',
				is_wp_error( $done )
					/* translators: 1: step number, 2: run number, 3: the error of the database (one or more whole sentences). */
					? sprintf( __( 'Step %1$d of run %2$d ran, but its end could not be recorded (%3$s): nothing more was written, and the step stays begun, so the next call finds the run interrupted. Ask for the status of the run (wp_site_push action=status) once the database takes writes again: a person closes it as checked on the page AlphaBridge → Staging, or wp_site_revert action=plan with this run_id goes on from there and leaves every part that is not provably the run\'s own as it is.', 'alphabridge-mcp' ), (int) $seq, (int) $run_id, $done->get_error_message() )
					/* translators: 1: step number, 2: run number. */
					: sprintf( __( 'Step %1$d of run %2$d ran, but its end could not be recorded (the database gave no answer): nothing more was written, and the step stays begun, so the next call finds the run interrupted. Ask for the status of the run (wp_site_push action=status) once the database takes writes again: a person closes it as checked on the page AlphaBridge → Staging, or wp_site_revert action=plan with this run_id goes on from there and leaves every part that is not provably the run\'s own as it is.', 'alphabridge-mcp' ), (int) $seq, (int) $run_id )
			);
		}
		AB_MCP_Sync_Run::touch( $run_id );
		return true;
	}

	/**
	 * The parts of a boundary written one by one, each read back: the row,
	 * the meta keys, the taxonomies. The first deviation ends the step
	 * (deviated(): the one boundary, the decision of 07.11.2026): a call
	 * refused or failed, a part read back other than the call was to write,
	 * a part another hand changed within the step (foreign). Nothing of the
	 * object is put back then; every part not as the backup is left with its
	 * value before, the object is unclear.
	 *
	 * OWNERSHIP is a mark of its own in the journal (own, own_after), never
	 * taken from the state of a part nor from what a call answered (Codex
	 * round 6 of branch 8, after six findings of one class: a state says
	 * what happened to a part, not whose hand wrote what it holds now).
	 * Right before every call of the step's own the part is read afresh
	 * under the lock (pre; for the parts the row call writes besides the
	 * row, with_row(), the state right before the row call), and read back
	 * after the call whatever it answered (post). The call changed the part
	 * where post differs from pre: then, and only then, the part is the
	 * step's own, own_after the hash read back, own_target what the call was
	 * to write. A part the row call changed is the step's own only where
	 * with_row() names that very hash; any other change with the row is
	 * another hand's (a hook of this site reacting to the row): foreign. A
	 * pre other than the backup is a change by another hand before the call:
	 * foreign as well (N1). The way back of a step that ended done puts a
	 * part back by own and own_after alone (decide()).
	 *
	 * The states describe: read (as its target), failed (the call answered
	 * with an error; the note says whether it changed the part), left (the
	 * object deviated and the part is not as the backup), not_reached
	 * (settled()). decide() reads none of them.
	 *
	 * A new post or page, or an entry taken like one
	 * (AB_MCP_Sync_Post_Writer::like_a_page()), whose target is public
	 * (draft_first() of the writer) is made as a draft, under the takeover lock from then on; before its
	 * first field every right is asked at it (precheck()), and right before
	 * its last part publishes it the whole of it is compared with its target
	 * as a draft. So whatever deviates before that leaves a draft no visitor
	 * sees.
	 *
	 * What a plugin of this site writes into a new post or page as its row is
	 * made (between the call and the read right after it, under the lock) is
	 * no other hand's: «Undo» takes the whole post back, so no change of
	 * anyone is lost. A field the staging post does not have stays and
	 * belongs to the target from then on (with_site()); one that reads as its
	 * target already is not written again, where the step may write it; any
	 * other gets the value of the staging post in its turn, like every
	 * field. Whatever a later call changes is another hand's, as ever.
	 *
	 * @param int        $run_id   Run.
	 * @param int        $seq      Step.
	 * @param array      $journal  Journal (parts planned).
	 * @param array      $prepared target_of(); changed: with the fields this site wrote into a new post itself (with_site()).
	 * @param array|null $current  current() before (the backup); null for a new object.
	 * @param int|null   $live_id  Post here, null for a new one.
	 * @param string     $w        The write side of the kind (writer()).
	 * @param array      $source   AB_MCP_Sync_Inventory::source().
	 * @param bool|null  $stops    Set: whether the cause of a deviation lies outside the piece (the database, a read, a right for every piece).
	 * @return array{state:string,message:string,journal:array,live_id:int|null,refused?:WP_Error} refused: nothing of the new object is here, for its language.
	 */
	private static function write_parts( $run_id, $seq, array $journal, array &$prepared, $current, $live_id, $w, array $source, &$stops ) {
		// A checkpoint of the journal; its result is checked at every use:
		// where it cannot be saved, the boundary stops before any further
		// mutation (unsaved(); GitHub Codex round 9 on free#137, P2: before,
		// the result was dropped and the step wrote on with a journal behind
		// it, which a request ending in the next call left stale).
		$save = static function ( array $journal ) use ( $run_id, $seq ) {
			return AB_MCP_Sync_Run::update_step( $run_id, $seq, array( 'parts' => $journal ), 'begun' );
		};
		$backup = is_array( $current ) ? $current : null;
		// The files of the object as the last reading saw them (an attachment:
		// files_state(), saved with the journal since its files were laid;
		// branch 10, Codex round 1, A3): every call of the step's own is
		// compared against them, as the parts are.
		$files_seen = method_exists( $w, 'files_state' ) ? ( isset( $journal['files_seen'] ) && is_array( $journal['files_seen'] ) ? $journal['files_seen'] : $w::files_state( $journal ) ) : null;
		// A new post or page as the draft it is before its last part.
		$draft = self::splits( $journal ) ? $w::draft_of( $prepared ) : null;
		$new   = null === $current && AB_MCP_Sync_Post_Writer::like_a_page( $prepared['type'] ?? '' );
		foreach ( $journal['parts'] as $i => $part ) {
			$name        = (string) $part['part'];
			$target      = (string) $part['target'];
			$through_row = false;
			$error       = null;
			$post_all    = null;
			$pre_call    = null;
			$refused     = false;
			$nested      = array();
			$locked      = true;
			$stops       = false;
			$row         = in_array( $name, array( 'row', AB_MCP_Sync_Post_Writer::ROW_DRAFT ), true );
			if ( $row ) {
				// Every part right before the row call: the row call writes
				// besides the row (with_row()), so every part is read before it
				// and read back after it.
				// What the row call writes besides the row (with_row()) first:
				// it may read through the option API and its filters (the
				// default category of a post without one, get_option()), so it
				// runs before the read right before the call, and no hook runs
				// between that read and the call (Codex round 4 of branch 11,
				// item 4: what a filter there changes reads as another hand's).
				// Of the state of the backup: the row is the first part of the
				// object whose with_row() reads it (a post).
				$named   = $w::with_row( $prepared, $live_id, $backup );
				$pre_all = null === $live_id ? null : $w::current( $live_id );
				if ( is_wp_error( $pre_all ) ) {
					$stops = true;
					return self::unread( $journal, $i, $pre_all, $live_id, $backup );
				}
				foreach ( $journal['parts'] as $k => $other ) {
					$journal['parts'][ $k ] = self::seen_before( $other, $pre_all, $backup, $w );
				}
				// With the state read right before it, for the last read and the
				// comparison of the writer (AB_MCP_Sync_Write; Codex round 3 of
				// branch 11, A6).
				$write = static function () use ( $w, $prepared, $live_id, $pre_all, $draft, &$stops ) {
					return null === $draft ? $w::write_row( $prepared, $live_id, $pre_all ) : AB_MCP_Sync_Rows::heard( static fn() => $w::write_draft( $draft ), $stops );
				};
				$is    = (array) ( $prepared['identity'] ?? array() );
				// A new one in the main language of this site; what has another one all the same is gone again, before the journal has its number.
				$id = null === $live_id ? AB_MCP_Sync_Languages::in_main( (string) $journal['object']['kind'], (string) ( $is['post_type'] ?? $is['taxonomy'] ?? '' ), $write, static fn( $made ): int => (int) self::live_of( $w, $made ) ) : $write();
				if ( null === $live_id && AB_MCP_Sync_Languages::refused( $id ) ) {
					return array(
						'state'   => 'failed',
						'message' => $id->get_error_message(),
						'journal' => $journal,
						'live_id' => null,
						'refused' => $id,
					);
				}
				$nested = self::nested( $journal, $name );
				if ( is_wp_error( $id ) ) {
					$error   = $id;
					$refused = AB_MCP_Sync_Write::refused( $id );
				} else {
					$live_id                       = self::live_of( $w, $id );
					$journal['object']['live_ref'] = (string) $live_id;
					if ( null !== $draft ) {
						// The takeover lock of the step begins anew with the number it has now.
						$covers = $w::guard_of( $live_id, (string) $prepared['type'] );
						$locked = AB_MCP_Sync_Guard::begin( $run_id, $seq, $covers['posts'], $covers['taxonomies'], array(), $covers['terms'] );
					}
				}
				// Read back whatever the call answered: an error after the row
				// was written is a written row all the same. Every other part
				// with it: the step's own where the row call was to write it
				// (with_row()) and it reads so, another hand's otherwise.
				$post_all = null === $live_id ? null : $w::current( $live_id );
				$post_all = is_array( $post_all ) ? $post_all : null;
				// A call the helper of the writer refused (AB_MCP_Sync_Write::
				// refused(): the object changed right before it, a right
				// missing, a last read that failed) wrote nothing: what differs
				// now is another hand's, never the step's own.
				foreach ( $journal['parts'] as $k => $other ) {
					$expected               = $refused ? null : ( $k === $i ? (string) $other['target'] : ( isset( $named[ $other['part'] ] ) ? (string) $named[ $other['part'] ] : null ) );
					$journal['parts'][ $k ] = self::seen_after( $other, $post_all, $expected, ! $refused && $k !== $i, $w, $new ? static fn() => $w::site_field( (string) $other['part'], $live_id, $prepared, $post_all ) : null );
				}
				// The whole state read before and after the row call, not only
				// the parts of the journal (branch 9, Codex round 1, A1: a key
				// equal on both sides is no part, decision 28, and a hook of this
				// site that changed it with the row went unnoticed up to the hash
				// of the whole object; a request ending in between left the row
				// owned for the way back). What changed besides the parts of the
				// journal, other than what the row call was to write
				// (with_row()), is another hand's: the object deviated, before
				// the journal is saved again.
				if ( is_array( $post_all ) && ! $refused ) {
					$site            = array();
					$changed_besides = self::changed_besides( $journal, is_array( $pre_all ) ? $pre_all : null, $post_all, $named, $w, $new, $site );
					if ( null === $changed_besides && array() !== $site ) {
						$with = $w::with_site( $prepared, $site, $live_id, $source );
						if ( is_wp_error( $with ) ) {
							// A lock is of this post alone, an error of a read is not.
							$stops           = $stops || ! self::of_piece( $with, '' );
							$changed_besides = 'meta:' . $site[0];
						} else {
							$prepared          = $with;
							$draft             = null === $draft ? null : $w::draft_of( $prepared );
							$journal['object'] = self::aimed( $journal['object'], $prepared );
						}
					}
					if ( null !== $changed_besides ) {
						if ( isset( $journal['object']['builder'] ) ) {
							// The row is written: as below.
							self::emptied( $w, $live_id, $journal );
						}
						/* translators: %s: name of the part, as the tools name it (meta:…, terms:…). */
						return self::deviated( $journal, $i, sprintf( __( 'The row call changed the part %s besides it, which the step does not write (a hook of this site reacting to the row).', 'alphabridge-mcp' ), $changed_besides ), $live_id, $backup );
					}
				}
			} elseif ( $w::through_row( $prepared, $name ) ) {
				// A core key with an API of its own (_wp_page_template) was
				// written with the row, through page_template (decision 17,
				// B7), and read back with it: no call of its own, so what the
				// row call made of it is judged here, never written over. Its
				// removal goes through the meta API.
				$through_row = true;
			} else {
				// A part with a call of its own: a meta key, the terms of a
				// taxonomy (the kind writes it, write_part(); the rights at the
				// object asked right before the call).
				$pre_all = $w::current( $live_id );
				if ( is_wp_error( $pre_all ) ) {
					$stops = true;
					return self::unread( $journal, $i, $pre_all, $live_id, $backup );
				}
				if ( AB_MCP_Sync_Post_Writer::STATUS === $name ) {
					// The draft as a whole, right before it is published.
					$hash = $w::live_hash( $live_id, $source );
					if ( null === $hash || ! hash_equals( $draft['target_hash'], $hash ) ) {
						$stops = null === $hash;
						return self::deviated( $journal, $i, __( 'Every part read back as written, but the object as a whole does not hash to its target (a filter of this site changed what the rows hold, or the object cannot be read whole).', 'alphabridge-mcp' ), $live_id, $backup );
					}
				}
				$journal['parts'][ $i ] = self::seen_before( $journal['parts'][ $i ], $pre_all, $backup, $w );
				$pre_call               = $pre_all;
				if ( isset( $journal['parts'][ $i ]['site'] ) && hash_equals( $target, (string) $journal['parts'][ $i ]['pre'] ) ) {
					// This site wrote it with the row as its target already: done, no call, not the step's own.
					$journal['parts'][ $i ]['post']  = $journal['parts'][ $i ]['pre'];
					$journal['parts'][ $i ]['after'] = $journal['parts'][ $i ]['pre'];
				}
				$stands = null !== $journal['parts'][ $i ]['post'];
				// Written ahead of the call (decision 18; Codex round 7, F1):
				// a request that ends inside it leaves the part without a read
				// back, never with the read back of the row before. For the
				// display of the state reached only: a part never read back
				// is never put back (decide()).
				$saved = $stands ? true : $save( $journal );
				if ( true !== $saved ) {
					$stops = true;
					return self::unsaved( $journal, $i, $saved, 'before', $live_id, $backup );
				}
				if ( $stands ) {
					$post_all = $pre_all;
				} else {
					$call                   = static fn() => $w::write_part( $live_id, $name, $prepared, is_array( $pre_all ) ? $pre_all : null );
					$done                   = null === $draft ? $call() : AB_MCP_Sync_Rows::heard( $call, $stops );
					$nested                 = self::nested( $journal, $name );
					$error                  = is_wp_error( $done ) ? $done : null;
					$refused                = AB_MCP_Sync_Write::refused( $error );
					$post_all               = $w::current( $live_id );
					$journal['parts'][ $i ] = self::seen_after( $journal['parts'][ $i ], is_array( $post_all ) ? $post_all : null, $refused ? null : $target, false, $w );
				}
			}
			if ( isset( $journal['object']['builder'] ) && null !== $live_id && ! $through_row ) {
				// With each part, not only at the end of the run (run_post()): a
				// step or a run that ends early would leave the old page in them.
				self::emptied( $w, $live_id, $journal );
			}
			if ( array() !== $nested ) {
				// A write to the row the step's own call wrote, by another
				// hand as the call ran (a hook or filter of this site), refused
				// by the takeover lock (AB_MCP_Sync_Guard::only(); Codex round
				// 5 of branch 11, C1): never silent, the object deviates
				// (decision A) and says which row and field, with its way.
				return self::deviated( $journal, $i, self::refusal_why( $journal ), $live_id, $backup, true );
			}
			if ( $refused ) {
				// The writer made no call (Codex round 3 of branch 11, A6, and
				// round 4, item 3): every part that differs from the read before
				// is another hand's; the step deviates, nothing of it goes back
				// by itself (decision A).
				$stops = $stops || ! self::of_piece( $error, $name );
				return self::refused( $journal, $i, $error, $pre_all, $post_all, $live_id, $backup, $w );
			}
			// Whatever this call changed besides its own part (a hook of this
			// site reacting to the call): a part the step wrote before or has
			// still to write, or one the plan does not name at all (a key a hook
			// adds and takes away again), is another hand's: the object
			// deviated, even where it reads as before again later (Codex
			// rounds 13 to 15; the mirror of the way back, put_back()). The row
			// call reads every part with the row already (with_row()).
			if ( ! $row && is_array( $pre_call ) && is_array( $post_all ) ) {
				foreach ( self::names_in( $journal, $pre_call, $post_all ) as $other_name ) {
					if ( $other_name === $name || ! self::changed( $w::part_hash( $pre_call, $other_name ), $w::part_hash( $post_all, $other_name ) ) ) {
						continue;
					}
					foreach ( $journal['parts'] as $k => $other ) {
						if ( (string) $other['part'] === $other_name ) {
							$journal['parts'][ $k ]['foreign'] = true;
							/* translators: %s: name of the part the step wrote, as the tools name it (row, meta:…, terms:…). */
							$journal['parts'][ $k ]['note']    = self::noted( $other, sprintf( __( 'Changed as the step wrote the part %s (a hook of this site reacting to the call): not provably the step\'s own.', 'alphabridge-mcp' ), $name ) );
						}
					}
					/* translators: 1: name of the part the step wrote, 2: name of the part that changed besides; both as the tools name them (row, meta:…, terms:…). */
					return self::deviated( $journal, $i, sprintf( __( 'The call of the part %1$s changed the part %2$s besides it (a hook of this site reacting to the call).', 'alphabridge-mcp' ), $name, $other_name ), $live_id, $backup );
				}
			}
			// The files of the object (an attachment; Codex round 1 of branch
			// 10, A3): a call that changed one of them (a hook of this site,
			// edit_attachment, an optimizer) changed the object besides its
			// parts, as a part changed besides: another hand's, the object
			// deviated, nothing of it goes back by itself (decision A). The
			// reading is saved with the journal, so the way back compares
			// against it even after a request that ended here.
			if ( is_array( $files_seen ) && ! $through_row ) {
				$files_now = $w::files_state( $journal );
				$moved     = self::changed_file( $files_seen, is_array( $files_now ) ? $files_now : array() );
				if ( null !== $moved ) {
					/* translators: 1: name of the part, as the tools name it (row, meta:…), 2: path of the file under the uploads. */
					return self::deviated( $journal, $i, sprintf( __( 'The call of the part %1$s changed the file %2$s of the attachment besides it (a hook of this site reacting to the call).', 'alphabridge-mcp' ), $name, $moved ), $live_id, $backup );
				}
				$files_seen            = $files_now;
				$journal['files_seen'] = $files_now;
			}
			$one     = $journal['parts'][ $i ];
			$post    = $one['post'];
			$changed = self::changed( $one['pre'], $post );
			if ( null !== $error ) {
				// The call answered with an error: a deviation, whether it
				// changed the part before (a key of several rows: removed, the
				// new ones refused) or not.
				$journal['parts'][ $i ]['state'] = 'failed';
				$journal['parts'][ $i ]['note']  = self::noted(
					$one,
					$changed
						/* translators: %s: the error of the call (one or more whole sentences). */
						? sprintf( __( 'The call failed after it changed the part (%s).', 'alphabridge-mcp' ), $error->get_error_message() )
						/* translators: %s: the error of the call (one or more whole sentences). */
						: sprintf( __( 'The call failed and changed nothing of the part (%s).', 'alphabridge-mcp' ), $error->get_error_message() )
				);
				return self::deviated(
					$journal,
					$i,
					$changed
						/* translators: 1: name of the part, as the tools name it (row, meta:…, terms:…), 2: the error of the call (one or more whole sentences). */
						? sprintf( __( 'The call of the part %1$s failed after it changed the part (%2$s).', 'alphabridge-mcp' ), $name, $error->get_error_message() )
						/* translators: 1: name of the part, as the tools name it (row, meta:…, terms:…), 2: the error of the call (one or more whole sentences). */
						: sprintf( __( 'The call of the part %1$s failed (%2$s).', 'alphabridge-mcp' ), $name, $error->get_error_message() ),
					$live_id,
					$backup
				);
			}
			// A part not read back after the call: whether it holds what the
			// call wrote is unknown, a deviation (Codex round 11).
			if ( ! empty( $one['unread'] ) ) {
				$stops                          = true;
				$journal['parts'][ $i ]['note'] = self::noted( $one, __( 'Could not be read back after the call.', 'alphabridge-mcp' ) );
				/* translators: %s: name of the part, as the tools name it (row, meta:…, terms:…). */
				return self::deviated( $journal, $i, sprintf( __( 'The part %s could not be read back after the call.', 'alphabridge-mcp' ), $name ), $live_id, $backup );
			}
			// Another hand changed a part within the step (seen_before(),
			// seen_after(): with the row, or before the step's call): a
			// deviation, whichever part, even where the step then wrote it as
			// its target.
			foreach ( $journal['parts'] as $k => $other ) {
				if ( ! empty( $other['foreign'] ) ) {
					$journal['parts'][ $k ]['note'] = self::noted( $other, __( 'Not provably the step\'s own.', 'alphabridge-mcp' ) );
					$as_target = isset( $other['post'] ) && null !== $other['post'] && hash_equals( (string) $other['target'], (string) $other['post'] );
					if ( 'not_refusable' === $other['way'] ) {
						$why = $as_target
							/* translators: %s: name of the part, as the tools name it (row, meta:…, terms:…). */
							? __( 'Another hand changed the part %s within the step (a hook of this site, or a writer on a way the lock does not refuse), though the part reads as its target now.', 'alphabridge-mcp' )
							/* translators: %s: name of the part, as the tools name it (row, meta:…, terms:…). */
							: __( 'Another hand changed the part %s within the step (a hook of this site, or a writer on a way the lock does not refuse).', 'alphabridge-mcp' );
					} else {
						$why = $as_target
							/* translators: %s: name of the part, as the tools name it (row, meta:…, terms:…). */
							? __( 'Another hand changed the part %s within the step (a hook of this site), though the part reads as its target now.', 'alphabridge-mcp' )
							/* translators: %s: name of the part, as the tools name it (row, meta:…, terms:…). */
							: __( 'Another hand changed the part %s within the step (a hook of this site).', 'alphabridge-mcp' );
					}
					return self::deviated( $journal, $k, sprintf( $why, (string) $other['part'] ), $live_id, $backup );
				}
			}
			if ( null !== $post && hash_equals( $target, $post ) ) {
				$journal['parts'][ $i ]['state'] = 'read';
				if ( ! $through_row && isset( $one['note'] ) && '' !== (string) $one['note'] ) {
					// The row call wrote it (the default category) before the
					// step wrote it as its target: said in the journal.
					$journal['parts'][ $i ]['note'] = self::noted( $one, __( 'Written as its target by the step after that.', 'alphabridge-mcp' ) );
				}
				$saved = $save( $journal );
				if ( true !== $saved ) {
					$stops = true;
					return self::unsaved( $journal, $i, $saved, 'after', $live_id, $backup );
				}
				AB_MCP_Change_Lock::touch();
				if ( $row && null !== $draft ) {
					// The rights of every field at the draft, before the first is written.
					$may = is_wp_error( $locked ) ? $locked : $w::precheck_now( $prepared, $live_id );
					if ( is_wp_error( $may ) ) {
						$stops = ! self::of_piece( $may, '' );
						/* translators: 1: name of the part, as the tools name it (row, meta:…, terms:…), 2: the refusal of the writer (one or more whole sentences). */
						return self::deviated( $journal, $i + 1, sprintf( __( 'The part %1$s was not written (%2$s)', 'alphabridge-mcp' ), (string) $journal['parts'][ $i + 1 ]['part'], $may->get_error_message() ), $live_id, $backup );
					}
				}
				continue;
			}
			if ( empty( $one['own'] ) ) {
				// The call answered well, yet the part holds what it held before
				// the call, other than its target: nothing was written.
				$journal['parts'][ $i ]['state'] = 'failed';
				$journal['parts'][ $i ]['note']  = self::noted( $one, $through_row ? __( 'The core did not write it with the row: it reads as before the row call, other than its target.', 'alphabridge-mcp' ) : __( 'The call changed nothing of it: it reads as before the call, other than its target.', 'alphabridge-mcp' ) );
				/* translators: %s: name of the part, as the tools name it (row, meta:…, terms:…). */
				return self::deviated( $journal, $i, sprintf( __( 'The part %s was not written: it reads as before the call, other than its target.', 'alphabridge-mcp' ), $name ), $live_id, $backup );
			}
			// Written, deviating (decision 17): read back other than the call
			// was to write (a filter of this site changed it as it was written).
			$journal['parts'][ $i ]['note'] = self::noted( $one, __( 'Written, deviating: read back other than its target.', 'alphabridge-mcp' ) );
			/* translators: %s: name of the part, as the tools name it (row, meta:…, terms:…). */
			return self::deviated( $journal, $i, sprintf( __( 'The part %s was written but reads back other than its target (a filter of this site changed it as it was written).', 'alphabridge-mcp' ), $name ), $live_id, $backup );
		}
		return self::outcome( 'done', '', $journal, $live_id );
	}

	/**
	 * The writes the takeover lock refused within the step's own call just
	 * made (AB_MCP_Sync_Guard::refusals()), noted in the journal of the
	 * object (refused_writes, with the part of the call), so that no way of
	 * a deviation loses them: deviated() names them in every answer (Codex
	 * round 6 of branch 11).
	 *
	 * @param array  $journal Journal (changed).
	 * @param string $part    The part of the call.
	 * @return array<int,array{option:string,fields:string[],part:string}>
	 */
	private static function nested( array &$journal, $part ) {
		$nested = AB_MCP_Sync_Guard::refusals();
		foreach ( $nested as $k => $one ) {
			$nested[ $k ]['part'] = (string) $part;
		}
		if ( array() !== $nested ) {
			$journal['object']['refused_writes'] = array_merge( isset( $journal['object']['refused_writes'] ) && is_array( $journal['object']['refused_writes'] ) ? $journal['object']['refused_writes'] : array(), $nested );
		}
		return $nested;
	}

	/**
	 * The refused writes of the journal in words, by what the row of each
	 * holds now: where the part of the call reads as its target, the step
	 * wrote and only another write was refused; where not, the step's own
	 * write did not happen either (a filter of this site changed the step's
	 * own value, so the lock refused it, or changed it after the lock; Codex
	 * round 6 of branch 11), and the answer says so.
	 *
	 * @param array $journal Journal.
	 * @return string
	 */
	private static function refusal_why( array $journal ) {
		$own   = array();
		$other = array();
		foreach ( isset( $journal['object']['refused_writes'] ) && is_array( $journal['object']['refused_writes'] ) ? $journal['object']['refused_writes'] : array() as $one ) {
			$wrote = false;
			foreach ( $journal['parts'] as $part ) {
				if ( isset( $one['part'] ) && (string) $part['part'] === (string) $one['part'] ) {
					$wrote = isset( $part['post'] ) && null !== $part['post'] && hash_equals( (string) $part['target'], (string) $part['post'] );
				}
			}
			if ( $wrote ) {
				$own[] = $one;
			} else {
				$other[] = $one;
			}
		}
		$out = array();
		if ( array() !== $own ) {
			/* translators: %s: the rows of the options with the fields in parentheses, separated by semicolons. */
			$out[] = sprintf( __( 'Another writer tried to change %s as the step\'s own call wrote it (a hook or filter of this site) and was refused, so the row holds what the step wrote and the other change did not happen. Find the plugin or theme that writes it as the row is saved.', 'alphabridge-mcp' ), self::nested_text( $own ) );
		}
		if ( array() !== $other ) {
			/* translators: %s: the rows of the options with the fields in parentheses, separated by semicolons. */
			$out[] = sprintf( __( 'A write to %s was refused by the takeover lock as the step\'s own call ran, and the row does not hold what the step was to write: a filter of this site changed the step\'s own value (pre_update_option of the row), so the lock refused the own write as well, or changed it after the lock. Find the plugin or theme that changes the row as it is saved.', 'alphabridge-mcp' ), self::nested_text( $other ) );
		}
		return implode( ' ', $out );
	}

	/**
	 * The refused writes: each row by its name, its fields in parentheses
	 * (names only, no words, so the sentence around it is whole).
	 *
	 * @param array $nested AB_MCP_Sync_Guard::refusals().
	 * @return string
	 */
	private static function nested_text( array $nested ) {
		$out = array();
		foreach ( $nested as $one ) {
			$out[] = array() === $one['fields'] ? (string) $one['option'] : (string) $one['option'] . ' (' . implode( ', ', $one['fields'] ) . ')';
		}
		return implode( '; ', array_unique( $out ) );
	}

	/**
	 * A call the writer did not make (AB_MCP_Sync_Write::refused(): its last
	 * read, after the rights, differed from the state the engine read right
	 * before the call, CHANGED, Codex round 3 of branch 11, A6; or a right
	 * missing or a last read that failed, Codex round 4, item 3). Nothing
	 * was written; every part that differs between that state and the read
	 * back is another hand's (foreign, never the step's own: a hook of the
	 * rights may change the object and then refuse), and the step deviates
	 * with the first of them named.
	 *
	 * @param array      $journal Journal.
	 * @param int        $i       The part of the call.
	 * @param WP_Error   $error   The refusal of the writer.
	 * @param array|null $pre     The state the engine read right before the call.
	 * @param array|null $post    The state read back.
	 * @param int|null   $live_id The object here.
	 * @param array|null $backup  current() of the backup.
	 * @param string     $w       The write side of the kind.
	 * @return array{state:string,message:string,journal:array,live_id:int|null}
	 */
	private static function refused( array $journal, $i, WP_Error $error, $pre, $post, $live_id, $backup, $w ) {
		$name  = (string) $journal['parts'][ $i ]['part'];
		$first = null;
		if ( is_array( $pre ) && is_array( $post ) ) {
			foreach ( self::names_in( $journal, $pre, $post ) as $other_name ) {
				if ( ! self::changed( $w::part_hash( $pre, $other_name ), $w::part_hash( $post, $other_name ) ) ) {
					continue;
				}
				$first = null === $first ? $other_name : $first;
				foreach ( $journal['parts'] as $k => $other ) {
					if ( (string) $other['part'] === $other_name ) {
						$journal['parts'][ $k ]['foreign'] = true;
						/* translators: %s: name of the part, as the tools name it (row, meta:…, terms:…). */
						$journal['parts'][ $k ]['note']    = self::noted( $other, sprintf( __( 'Changed right before the step\'s call of the part %s, as or after the rights were asked (a hook of this site): not the step\'s own.', 'alphabridge-mcp' ), $name ) );
					}
				}
			}
		}
		$journal['parts'][ $i ]['state'] = 'failed';
		/* translators: %s: the refusal of the writer (one or more whole sentences). */
		$journal['parts'][ $i ]['note']  = self::noted( $journal['parts'][ $i ], sprintf( __( 'Not written (%s)', 'alphabridge-mcp' ), $error->get_error_message() ) );
		if ( AB_MCP_Sync_Write::CHANGED !== $error->get_error_code() ) {
			// A right missing or a last read that failed (Codex round 4 of
			// branch 11, item 3): no call was made either; what a hook of the
			// rights changed before it is named, never the step's own.
			/* translators: 1: name of the part, as the tools name it (row, meta:…, terms:…), 2: the refusal of the writer (one or more whole sentences). */
			$why = sprintf( __( 'The part %1$s was not written (%2$s)', 'alphabridge-mcp' ), $name, $error->get_error_message() );
			if ( null !== $first ) {
				/* translators: %s: name of the part that changed, as the tools name it (row, meta:…, terms:…). */
				$why .= ' ' . sprintf( __( 'The part %s changed right before it (a hook of this site), not by the step.', 'alphabridge-mcp' ), $first );
			}
			return self::deviated( $journal, $i, $why, $live_id, $backup );
		}
		$out = self::deviated(
			$journal,
			$i,
			null === $first
				/* translators: %s: name of the part, as the tools name it (row, meta:…, terms:…). */
				? sprintf( __( 'The part %s was not written: the object changed right before the call, after the last check of the rights (a hook of this site), not by the step.', 'alphabridge-mcp' ), $name )
				/* translators: 1: name of the part of the call, 2: name of the part that changed; both as the tools name them (row, meta:…, terms:…). */
				: sprintf( __( 'The part %1$s was not written: the part %2$s changed right before the call, after the last check of the rights (a hook of this site), not by the step.', 'alphabridge-mcp' ), $name, $first ),
			$live_id,
			$backup
		);
		if ( 'failed' === $out['state'] ) {
			// No part of the step differs from its backup: the step wrote
			// nothing, and what changed is another hand's and stays.
			$out['message'] = null === $first
				/* translators: %s: name of the part, as the tools name it (row, meta:…, terms:…). */
				? sprintf( __( 'Nothing was written: the object changed right before the call of the part %s, after the last check of the rights (a hook of this site), not by the step. That change stays as it is; every part of the step is as before it. Check the object in wp-admin, then make a new report and plan again.', 'alphabridge-mcp' ), $name )
				/* translators: 1: name of the part of the call, 2: name of the part that changed; both as the tools name them (row, meta:…, terms:…). */
				: sprintf( __( 'Nothing was written: the part %2$s changed right before the call of the part %1$s, after the last check of the rights (a hook of this site), not by the step. That change stays as it is; every part of the step is as before it. Check the object in wp-admin, then make a new report and plan again.', 'alphabridge-mcp' ), $name, $first );
		}
		return $out;
	}

	/**
	 * The one answer to a deviation within the boundary (the decision of
	 * 07.11.2026, «A mit altem Wert»; boundary C of GRENZEN-LAUF.md): nothing
	 * of the object is put back by itself, now or by the way back. The
	 * object carries the mark (object.deviated: the part and why), every
	 * part the mark (deviated, which decide() answers with left), and every
	 * part that is not as the backup is left as it is, with the value it
	 * held before (value_before, from the backup: AB_MCP_Sync_Post_Writer::
	 * before_value(), never a credential). A part as the backup keeps its
	 * state (planned, which settled() names not_reached; failed; read where
	 * the target is the backup). The step is unclear where a part is left,
	 * failed where nothing of the object differs from the backup (the row
	 * call refused before it wrote). The caller saves the journal.
	 *
	 * Why one boundary: every round of Codex since round 2 of this branch
	 * found a new way in which the turn within the boundary or the way back
	 * took a part back that was not provably the step's own (which parts a
	 * step wrote, and whose hand wrote what a part holds now, after a hook, a
	 * refusal or a deviating read back). A person with the value before in
	 * the answer decides it; the backup stays (decision 20).
	 *
	 * @param array      $journal Journal.
	 * @param int        $i       The part that deviated.
	 * @param string     $why     Why, as one or more whole sentences in the
	 *                   language of the site (a diagnosis of the journal,
	 *                   compared with nothing).
	 * @param int|null   $live_id Post, null where none was made.
	 * @param array|null $backup  current() of the backup; null for a new object.
	 * @param bool       $refusals_named Whether $why names the writes the
	 *                   takeover lock refused already (refusal_why()); else
	 *                   they are added to it.
	 * @return array outcome().
	 */
	private static function deviated( array $journal, $i, $why, $live_id, $backup, $refusals_named = false ) {
		// Every write the takeover lock refused in the step's own call is
		// named, whatever way the step deviates (Codex round 6 of branch 11).
		if ( ! $refusals_named && ! empty( $journal['object']['refused_writes'] ) ) {
			$why = (string) $why . ' ' . self::refusal_why( $journal );
		}
		$name  = (string) $journal['parts'][ $i ]['part'];
		$w     = self::writer_of( $journal );
		$state = null === $live_id ? null : $w::current( $live_id );
		$state = is_array( $state ) ? $state : null;
		$journal['object']['deviated'] = array(
			'part' => $name,
			'why'  => (string) $why,
		);
		$left = 0;
		foreach ( $journal['parts'] as $k => $part ) {
			$journal['parts'][ $k ]['deviated'] = true;
			$now = null === $state ? null : $w::part_hash( $state, (string) $part['part'] );
			$was = $w::part_hash( is_array( $backup ) ? $backup : null, (string) $part['part'] );
			if ( ( null === $now && null === $was ) || ( null !== $now && null !== $was && hash_equals( $was, $now ) ) ) {
				continue;
			}
			$journal['parts'][ $k ]['state']        = 'left';
			$journal['parts'][ $k ]['value_before'] = $w::before_value( (string) $part['part'], $backup, $state, $live_id );
			$journal['parts'][ $k ]['value_rules']  = $w::VALUE_RULES;
			$journal['parts'][ $k ]['note']         = self::noted( $journal['parts'][ $k ], __( 'Left as it is: the object deviated within the step, so nothing of it is put back by itself; check it by hand, its value before stands in value_before.', 'alphabridge-mcp' ) );
			++$left;
		}
		// The files the step replaced or was replacing (an attachment, Z8b
		// branch 9; replacing or replaced in its journal) count as parts that
		// differ: the step is unclear, never failed, also where no part
		// differs from the backup (only the bytes of a file changed).
		$files = method_exists( $w, 'replaced_note' ) ? $w::replaced_note( $journal ) : null;
		if ( 0 === $left && null === $files ) {
			// Nothing differs from the backup: the step is failed, the object
			// keeps its mark all the same (a part owned before stays never put
			// back, Codex round 9); the preview of a way back says nothing is
			// to do for it (AB_MCP_Sync_Revert::plan()).
			/* translators: %s: why, one or more whole sentences. */
			return self::outcome( 'failed', sprintf( __( 'Nothing was written. %s The object is as before the step.', 'alphabridge-mcp' ), $why ), $journal, $live_id );
		}
		if ( 0 === $left ) {
			/* translators: 1: why, one or more whole sentences, 2: the files the step replaced, with the place of their backup, one or more whole sentences. */
			return self::outcome( 'unclear', sprintf( __( 'The object deviated within the step. %1$s %2$s Nothing of it is put back by itself (the one boundary, GRENZEN-LAUF.md), and the object is unclear. Check it in wp-admin and align the pair (wp_site_pairs).', 'alphabridge-mcp' ), $why, $files ), $journal, $live_id );
		}
		/* translators: 1: why, one or more whole sentences, 2: number of parts left as they are. */
		return self::outcome( 'unclear', sprintf( _n( 'The object deviated within the step. %1$s Nothing of it is put back by itself (the one boundary, GRENZEN-LAUF.md): %2$d part stays as it is (left, with its value before in the journal), and the object is unclear. Check it in wp-admin and align the pair (wp_site_pairs).', 'The object deviated within the step. %1$s Nothing of it is put back by itself (the one boundary, GRENZEN-LAUF.md): %2$d parts stay as they are (left, each with its value before in the journal), and the object is unclear. Check it in wp-admin and align the pair (wp_site_pairs).', $left, 'alphabridge-mcp' ), $why, $left ) . ( null === $files ? '' : ' ' . $files ), $journal, $live_id );
	}

	/**
	 * A part read right before a call of the step's own: pre, the read back
	 * cleared until the call is read back (post null). A pre other than the
	 * backup, where the part does not hold what the step owns, is a change by
	 * another hand before the call: marked foreign with a note, never
	 * ownership (N1). For the parts the row call writes besides the row, pre
	 * is the state right before the row call. The journal is saved right
	 * before the call with post null (write_parts()): a request that ends
	 * inside a call leaves the part so, and the way back never puts a part
	 * back that was not read back (decide()).
	 *
	 * @param array      $part   Part of the journal.
	 * @param array|null $state  current() right before the call; null for no post.
	 * @param array|null $backup current() of the backup; null for a new object.
	 * @param string     $w      The write side of the kind (writer()).
	 * @return array The part.
	 */
	private static function seen_before( array $part, $state, $backup, $w ) {
		$name         = (string) $part['part'];
		$pre          = $w::part_hash( is_array( $state ) ? $state : null, $name );
		$was          = $w::part_hash( $backup, $name );
		$part['pre']  = $pre;
		$part['post'] = null;
		$holds_own    = ! empty( $part['own'] ) && isset( $part['own_after'] ) && null !== $part['own_after'] && null !== $pre && hash_equals( (string) $part['own_after'], $pre );
		$holds_own    = $holds_own || ( isset( $part['site'] ) && null !== $pre && hash_equals( (string) $part['site'], $pre ) );
		if ( null !== $pre && null !== $was && ! hash_equals( $was, $pre ) && ! $holds_own && empty( $part['foreign'] ) ) {
			$part['foreign'] = true;
			$part['note']    = __( 'Changed since the backup of the step by another hand (a hook of this site, or a writer on a way the lock does not refuse) before the step\'s call: not the step\'s own, never put back.', 'alphabridge-mcp' );
		}
		return $part;
	}

	/**
	 * A part read back after a call of the step's own: post, and after (the
	 * last hash read back, a description). The call changed the part where
	 * post differs from pre: then the part is the step's own (own, own_after
	 * the hash read back, own_target what the call was to write). For a part
	 * the row call writes besides the row ($by_row), only where it reads
	 * what with_row() names; a change with the row that reads otherwise is
	 * another hand's (a hook of this site), marked foreign, never ownership.
	 * A field of a new post a plugin of this site wrote with the row ($site)
	 * is neither: site, its hash then (write_parts()).
	 *
	 * @param array       $part     Part of the journal, after seen_before().
	 * @param array|null  $state    current() read back after the call; null where there is no post or it could not be read.
	 * @param string|null $expected What the call was to write for this part: the target for the part's own call, what with_row() names for the row call, null where the row call was not to write it.
	 * @param bool        $by_row   Whether the call was the row call and this part another one.
	 * @param string      $w        The write side of the kind (writer()).
	 * @param callable|null $site   Whether a change with the row that $expected does not name may be one of this site to a new post (site_field()); null where never.
	 * @return array The part.
	 */
	private static function seen_after( array $part, $state, $expected, $by_row, $w, $site = null ) {
		$name = (string) $part['part'];
		if ( ! is_array( $state ) ) {
			// Not read back (the read failed, or the post is gone): never the
			// hash of an empty set, never ownership; the step deviates
			// (write_parts(); Codex round 11).
			$part['post']   = null;
			$part['after']  = null;
			$part['unread'] = true;
			return $part;
		}
		$post          = $w::part_hash( $state, $name );
		$part['post']  = $post;
		$part['after'] = $post;
		if ( ! self::changed( isset( $part['pre'] ) ? $part['pre'] : null, $post ) ) {
			return $part;
		}
		if ( null !== $expected && ( ! $by_row || hash_equals( (string) $expected, (string) $post ) ) ) {
			$part['own']        = true;
			$part['own_after']  = $post;
			$part['own_target'] = (string) $expected;
			if ( $by_row ) {
				$part['state'] = hash_equals( (string) $part['target'], (string) $post ) ? 'read' : 'written';
				$part['note']  = __( 'Written with the row by the core (wp_insert_post()).', 'alphabridge-mcp' );
			}
			return $part;
		}
		if ( $by_row && null === $expected && null !== $site && empty( $part['foreign'] ) && $site() ) {
			$part['site'] = $post;
			return $part;
		}
		if ( $by_row ) {
			$part['foreign'] = true;
			$part['note']    = null !== $expected
				? __( 'Written with the row by the core, but read back other than what the row was to write: not provably the step\'s own, not put back.', 'alphabridge-mcp' )
				: __( 'Changed since the backup of the step by another hand (a hook of this site reacting to the row, or a writer on a way the lock does not refuse), not by the step: not the step\'s own, not put back.', 'alphabridge-mcp' );
		}
		return $part;
	}

	/**
	 * Whether a call changed a part: it reads back (post), and other than
	 * before the call (pre; nothing there, for the row of a new post).
	 *
	 * @param string|null $pre  The hash before the call.
	 * @param string|null $post The hash read back.
	 * @return bool
	 */
	private static function changed( $pre, $post ) {
		return null !== $post && ( null === $pre || ! hash_equals( (string) $pre, (string) $post ) );
	}

	/**
	 * A note that keeps what the journal said of the part before (a change
	 * by another hand, what the row wrote).
	 *
	 * @param array  $part Part.
	 * @param string $text The note to add.
	 * @return string
	 */
	private static function noted( array $part, $text ) {
		$before = isset( $part['note'] ) ? trim( (string) $part['note'] ) : '';
		return '' === $before ? (string) $text : $before . ' ' . (string) $text;
	}

	/**
	 * A checkpoint of the journal that could not be saved (a database error,
	 * a journal past AB_MCP_Sync_Run::MAX_PARTS): the boundary stops before
	 * any further mutation (GitHub Codex round 9 on free#137, P2), and the
	 * step ends as deviated (deviated(), the decision of 07.11.2026): what
	 * the step wrote before stays, left
	 * with its value before, the step unclear; failed where nothing of the
	 * object differs from the backup. The end is saved as any other
	 * (end_step()); where that fails as well, the step stays begun and the
	 * run is interrupted.
	 *
	 * @param array      $journal Journal.
	 * @param int        $i       Part whose call was next (before) or was made (after).
	 * @param mixed      $error   What update_step() answered.
	 * @param string     $when    before or after the call.
	 * @param int|null   $live_id Post.
	 * @param array|null $backup  current() of the backup; null for a new object.
	 * @return array outcome().
	 */
	private static function unsaved( array $journal, $i, $error, $when, $live_id, $backup ) {
		$name   = (string) $journal['parts'][ $i ]['part'];
		$reason = is_wp_error( $error ) ? $error->get_error_message() : __( 'The database gave no answer.', 'alphabridge-mcp' );
		$journal['parts'][ $i ]['note'] = self::noted(
			$journal['parts'][ $i ],
			'before' === $when
				/* translators: %s: the error of the database (one or more whole sentences). */
				? sprintf( __( 'Not written: the journal of the step could not be saved before its call, so the call was not made (%s)', 'alphabridge-mcp' ), $reason )
				/* translators: %s: the error of the database (one or more whole sentences). */
				: sprintf( __( 'The journal of the step could not be saved after its call; the step stopped there (%s)', 'alphabridge-mcp' ), $reason )
		);
		return self::deviated(
			$journal,
			$i,
			'before' === $when
				/* translators: 1: name of the part, as the tools name it (row, meta:…, terms:…), 2: the error of the database (one or more whole sentences). */
				? sprintf( __( 'The journal of the step could not be saved before the call of the part %1$s, so the step wrote nothing more: a request that ended in a later call could not be told from the journal (%2$s)', 'alphabridge-mcp' ), $name, $reason )
				/* translators: 1: name of the part, as the tools name it (row, meta:…, terms:…), 2: the error of the database (one or more whole sentences). */
				: sprintf( __( 'The journal of the step could not be saved after the call of the part %1$s, so the step wrote nothing more: a request that ended in a later call could not be told from the journal (%2$s)', 'alphabridge-mcp' ), $name, $reason ),
			$live_id,
			$backup
		);
	}

	/**
	 * A part that could not be read right before the step's call: nothing is
	 * written for it (fail closed), the part is failed and the step ends as
	 * deviated (the parts written before it stay, left).
	 *
	 * @param array      $journal Journal.
	 * @param int        $i       Part.
	 * @param WP_Error   $error   The read that failed.
	 * @param int|null   $live_id Post.
	 * @param array|null $backup  current() of the backup; null for a new object.
	 * @return array outcome().
	 */
	private static function unread( array $journal, $i, WP_Error $error, $live_id, $backup ) {
		$name                            = (string) $journal['parts'][ $i ]['part'];
		$journal['parts'][ $i ]['state'] = 'failed';
		/* translators: %s: the error of the read (one or more whole sentences). */
		$journal['parts'][ $i ]['note']  = sprintf( __( 'Not written: the part could not be read before the call (%s)', 'alphabridge-mcp' ), $error->get_error_message() );
		/* translators: 1: name of the part, as the tools name it (row, meta:…, terms:…), 2: the error of the read (one or more whole sentences). */
		return self::deviated( $journal, $i, sprintf( __( 'The part %1$s could not be read before its call (%2$s)', 'alphabridge-mcp' ), $name, $error->get_error_message() ), $live_id, $backup );
	}

	/**
	 * Whether a part goes back, from the journal and the state read now; the
	 * one place of the rule (decisions 17, 18 and 23; Codex round 6 of
	 * branch 8; the decision of 07.11.2026), pure: no call of WordPress
	 * besides the translation of the why (a text for the journal, which
	 * decides nothing), nothing of the state of the part. The state alone
	 * decides; the way back of the run asks it, each
	 * part right before its turn, on a hash read then.
	 *
	 * 1. $now null (the part could not be read): left.
	 * 2. $now as the backup: unchanged, nothing to do.
	 * 3. The object deviated within its step (deviated, the mark deviated()
	 *    sets on every part; or the journal is of an earlier build that did
	 *    not record it): left, whatever the part holds. Nothing of such an
	 *    object goes back by itself (boundary C of GRENZEN-LAUF.md).
	 * 4. The step owns the part (own, own_after: its own call changed it and
	 *    read it back): $now as own_after, put back; otherwise the part was
	 *    changed since the step wrote it: left.
	 * 5. The step does not own it (no call of its own changed it; a part never
	 *    read back, which an interrupted step leaves: a hash equal to the
	 *    target proves no ownership; not_reached): left, with why. One that read
	 *    as the backup after the step was changed since, as nothing of the run
	 *    stands in it.
	 *
	 * @param array       $part   Part of the journal (part, own, own_after, deviated, post, foreign, state, note).
	 * @param string|null $now    The hash of the part read now; null where it could not be read.
	 * @param string      $backup The hash of the part in the backup.
	 * @return array{state:string,why:string,hash?:string,stays?:string} state unchanged, put_back (hash: what the part has to hold as it is put back) or left (why; stays: changed where it was changed since the step, unread where it did not read).
	 */
	public static function decide( array $part, $now, $backup ) {
		$name = isset( $part['part'] ) ? (string) $part['part'] : '';
		$own  = ! empty( $part['own'] ) && isset( $part['own_after'] ) && null !== $part['own_after'];
		if ( null === $now ) {
			return array(
				'state' => 'left',
				'why'   => __( 'Could not be read, so whether it changed since the backup is unknown: left as it is.', 'alphabridge-mcp' ),
				'stays' => 'unread',
			);
		}
		if ( hash_equals( (string) $backup, (string) $now ) ) {
			return array(
				'state' => 'unchanged',
				'why'   => $own ? '' : __( 'As before the run.', 'alphabridge-mcp' ),
			);
		}
		if ( ! empty( $part['deviated'] ) ) {
			return array(
				'state' => 'left',
				'why'   => self::deviated_why( $name, $part['deviated'] ),
			);
		}
		if ( $own ) {
			if ( hash_equals( (string) $part['own_after'], (string) $now ) ) {
				return array(
					'state' => 'put_back',
					'why'   => '',
					'hash'  => (string) $part['own_after'],
				);
			}
			return array(
				'state' => 'left',
				/* translators: %s: name of the part, as the tools name it (row, meta:…, terms:…). */
				'why'   => sprintf( __( 'The part %s was changed since the step wrote it, so it is left as it is.', 'alphabridge-mcp' ), $name ),
				'stays' => 'changed',
			);
		}
		$since = isset( $part['post'] ) && hash_equals( (string) $backup, (string) $part['post'] );
		return array(
			'state' => 'left',
			'why'   => self::not_own_why( $part ),
		) + ( $since ? array( 'stays' => 'changed' ) : array() );
	}

	/**
	 * Why nothing of an object that deviated goes back by itself (decide(),
	 * stays_why()), by the mark of its part: earlier_build, foreign_mark,
	 * else the deviation within the step.
	 *
	 * @param string      $name Name of the part, as the tools name it.
	 * @param string|bool $mark The mark deviated.
	 * @return string
	 */
	private static function deviated_why( $name, $mark ) {
		return 'earlier_build' === $mark
			/* translators: %s: name of the part, as the tools name it (row, meta:…, terms:…). */
			? sprintf( __( 'The journal of this step is of an earlier build and does not say whether the object deviated within the step, so nothing of it goes back by itself: the part %s is left as it is; check it by hand, its value before stands beside it (value_before).', 'alphabridge-mcp' ), $name )
			: ( 'foreign_mark' === $mark
				/* translators: %s: name of the part, as the tools name it (row, meta:…, terms:…). */
				? sprintf( __( 'The journal marks a part of this object as changed by another hand within its step, so nothing of it goes back by itself: the part %s is left as it is; check it by hand, its value before stands beside it (value_before).', 'alphabridge-mcp' ), $name )
				/* translators: %s: name of the part, as the tools name it (row, meta:…, terms:…). */
				: sprintf( __( 'The object deviated within its step, so nothing of it goes back by itself: the part %s is left as it is; check it by hand, its value before stands beside it (value_before).', 'alphabridge-mcp' ), $name ) );
	}

	/**
	 * Why the files of an object whose preview says stays do not go back
	 * (files_held(); Codex round over P1 and P2 of branch 9): the object
	 * deviated within its step, or its journal is of an earlier build or
	 * marks a part foreign (revert_boundary() marks every part then); null
	 * where it did not.
	 *
	 * @param array $journal Journal of the step that wrote, its parts marked.
	 * @return string|null
	 */
	private static function stays_why( array $journal ) {
		foreach ( $journal['parts'] as $part ) {
			$mark = empty( $part['deviated'] ) ? ! empty( $journal['object']['deviated'] ) : $part['deviated'];
			if ( false !== $mark ) {
				return self::deviated_why( (string) $part['part'], $mark );
			}
		}
		return null;
	}

	/**
	 * Why a part is not the step's own, for the journal and the answer: a
	 * wording from the marks of the part (its state only names the moment),
	 * whole sentences; the note of the journal follows as written.
	 *
	 * @param array $part Part of the journal.
	 * @return string
	 */
	private static function not_own_why( array $part ) {
		$note  = isset( $part['note'] ) && '' !== (string) $part['note'] ? ' ' . trim( (string) $part['note'] ) : '';
		$state = isset( $part['state'] ) ? (string) $part['state'] : '';
		if ( ! empty( $part['foreign'] ) ) {
			return __( 'Not the step\'s own: changed by another hand, not by the step, so it is left as it is.', 'alphabridge-mcp' ) . $note;
		}
		if ( 'not_reached' === $state ) {
			return __( 'Not the step\'s own: the step ended before it reached this part, so it never wrote it, and it is left as it is.', 'alphabridge-mcp' );
		}
		if ( ! isset( $part['post'] ) || null === $part['post'] ) {
			return __( 'Not the step\'s own: the step never read it back (its request ended in the call), so whether the step wrote what it holds is unknown, and it is left as it is.', 'alphabridge-mcp' );
		}
		return __( 'Not the step\'s own: no call of the step changed it, so what it holds now is another hand\'s, and it is left as it is.', 'alphabridge-mcp' ) . $note;
	}

	/**
	 * The parts of a step put back from its backup on the way back of the
	 * run: the one place of the way back (decisions 17 and 23; GitHub Codex
	 * round 1 of branch 8; Codex round 6 after N1 to N4).
	 *
	 * 1. The row goes back first, then the meta, then the terms:
	 *    wp_update_post() has side effects on the terms of a post (the
	 *    default category of a post without one), which the terms put back
	 *    after it undo where the terms are still the step's own.
	 * 2. Every part is decided right before its turn, on the hash read then
	 *    (decide(): as the backup, unchanged; as own_after, put back; else
	 *    left), never on a hash read before another part went back (N3).
	 * 3. What putting a part back changed besides it, whatever it is (a side
	 *    effect of the core such as the default category the row gives a post
	 *    without one, a hook of this site), stops the way back for the
	 *    object: no further part goes back by itself, each is left unless it
	 *    is as the backup (N3; the decision of 07.11.2026 after Codex round 7,
	 *    F2: before, the default category the row gave back became the step's
	 *    own and took terms back that another hand had changed; Codex rounds
	 *    12 and 16).
	 * 4. Then every part counted as back is read once more against the
	 *    backup: only where every one reads as the backup is the object back;
	 *    a part that does not is unclear, with the reason.
	 * 5. Right before a part goes back, the rights at the object as the
	 *    forward write asks them (AB_MCP_Sync_Post_Writer::restore_right();
	 *    decision 28): edit_post for the row, edit_, add_ or delete_post_meta
	 *    for a key, the rights of the taxonomy and assign_term for the terms.
	 *    A part the account may not write is left with its value before; the
	 *    run goes on (GitHub Codex round 2 of branch 8, P2: before, the way
	 *    back asked the owner of the run only).
	 *
	 * A part left carries the value it held before (value_before, from the
	 * backup; AB_MCP_Sync_Post_Writer::before_value()).
	 *
	 * @param array $journal Journal of the step that wrote.
	 * @param int   $live_id Post.
	 * @param array $backup  The backed-up state (current() before the step).
	 * @return array{all_back:bool,parts:array<int,array{state:string,note?:string,value_before?:string}>} parts: the outcome by the index of the part.
	 */
	/**
	 * The order in which the parts of a kind go back (put_back()): the row,
	 * the meta, the terms; a kind whose parts have other names says its own
	 * (PART_ORDER, branch 11).
	 *
	 * @param string|null $w Writer class.
	 * @return string[] Prefixes of the names of the parts.
	 */
	public static function part_order( $w ) {
		return null !== $w && defined( $w . '::PART_ORDER' ) ? $w::PART_ORDER : array( 'row', 'meta:', 'terms:' );
	}

	/**
	 * The orders of the parts of these kinds, by kind: what the tokens of a
	 * plan and of a way back cover with the rest of the order of a run
	 * (Codex round 1 of branch 11, C2); the order of the writer of the whole
	 * kind, the default one for a kind registered by subtype.
	 *
	 * @param string[] $kinds Kinds.
	 * @return array<string,string[]>
	 */
	public static function part_orders( array $kinds ) {
		$out = array();
		foreach ( array_unique( array_map( 'strval', $kinds ) ) as $kind ) {
			$out[ $kind ] = self::part_order( AB_MCP_Sync_Writers::whole( $kind ) );
		}
		ksort( $out, SORT_STRING );
		return $out;
	}

	/**
	 * A part of no known name gets its outcome as well (put_back()): left,
	 * never put back (every part of the journal has one; GitHub Codex round 8
	 * on free#137, P2: a name read as the marker of its bytes was left out,
	 * and the way back of the step ended on a TypeError).
	 *
	 * @param array $parts The parts of the journal.
	 * @param int[] $order The parts of a known name, in their order.
	 * @return array The outcomes of the others, by their place.
	 */
	private static function unknown_parts( array $parts, array $order ) {
		$out = array();
		foreach ( $parts as $i => $part ) {
			if ( ! in_array( $i, $order, true ) ) {
				$out[ $i ] = array(
					'state' => 'left',
					'note'  => __( 'A part of a name this version does not know: left as it is, check the object by hand.', 'alphabridge-mcp' ),
				);
			}
		}
		return $out;
	}

	/**
	 * The files the step replaced (an attachment, Z8b branch 9; put_back(),
	 * after its checks, before the first part): only the journal of its
	 * files says so (replacing, replaced; never a part, never files_seen).
	 * The group that goes back only together asked whole first
	 * (group_refusal(), as its first member asks it in put_back()), then the
	 * writer (files_back(): the rights of every member of the group, then the
	 * entrance of the replacer). A no holds the object whole: every part left
	 * with the reason (also a part as the backup, which would else say
	 * nothing of it; a pure change of the bytes of a file has no other part),
	 * all_back false, no state of the pair put back. A yes reads the files
	 * anew. Without $way (shared_back()) the writer is never asked.
	 *
	 * @param array       $journal    Journal of the step that wrote.
	 * @param int|string  $live_id    The object.
	 * @param array       $backup     current() of the backup.
	 * @param array|null  $way        run_id, seq, wrote; null for none.
	 * @param string|null $stopped    Why the way back stopped already, null for not.
	 * @param array       $groups     The parts that go back only together (together()).
	 * @param int[]       $order      The parts in their order.
	 * @param array       $out        The outcomes so far.
	 * @param array|null  $seen       current() of the object.
	 * @param array       $group_why  The refusals of the groups, filled here.
	 * @param array|null  $files_seen The files as last read, read anew after a yes.
	 * @return array|null The answer of put_back() where held, null to go on.
	 */
	private static function files_held( array $journal, $live_id, array $backup, $way, $stopped, array $groups, array $order, array $out, $seen, array &$group_why, &$files_seen ) {
		$w = self::writer_of( $journal );
		if ( ! is_array( $way ) || null !== $stopped || ! method_exists( $w, 'files_back' ) || array() === $w::replaced( $journal ) ) {
			return null;
		}
		$parts = $journal['parts'];
		$held  = null;
		foreach ( $groups as $g => $members ) {
			$group_why[ $g ] = self::group_refusal( $parts, $members, $seen, $backup, $live_id, $w, $journal );
			$held            = $held ?? $group_why[ $g ];
		}
		$back = $w::files_back( $journal, $live_id, $backup, $seen, $way, $held ?? self::stays_why( $journal ) );
		if ( true !== $back ) {
			foreach ( $order as $i ) {
				$name      = (string) $parts[ $i ]['part'];
				$out[ $i ] = array(
					'state'        => 'left',
					/* translators: %s: why the way back stopped, one or more whole sentences. */
					'note'         => sprintf( __( 'The way back stopped for this object. %s', 'alphabridge-mcp' ), (string) $back ),
					'value_before' => $w::before_value( $name, $backup, $seen, $live_id ),
					'value_rules'  => $w::VALUE_RULES,
				);
			}
			return array(
				'all_back' => false,
				'parts'    => $out,
			);
		}
		if ( is_array( $files_seen ) ) {
			$files_seen = $w::files_state( $journal );
			$files_seen = is_array( $files_seen ) ? $files_seen : array();
		}
		return null;
	}

	/**
	 * Put the parts of a step back (decision 23): each decided right before
	 * its turn (decide()), the row first (but AB_MCP_Sync_Elementor::in_order()), a halt of the object ($stopped)
	 * leaving every part after it. $way (the one call from revert_boundary();
	 * shared_back() leaves it out, and without it the writer is never asked
	 * files_back()): run_id and seq of the way back, wrote; where the journal
	 * names files the step replaced (Z8b branch 9), the writer's files_back()
	 * decides after the checks of the files and of the group and before the
	 * first part, and a no holds the object whole. stays, where not all went
	 * back: changed only where each part that stays was changed since the
	 * step and before the way back wrote (decide(), or the files or the group
	 * of the object), unread where one did not read, failed for anything else,
	 * also for a part only putting another one back changed (a hook of this
	 * site; GitHub Codex on free#215).
	 *
	 * @param array      $journal Journal of the step that wrote.
	 * @param int|string $live_id The object.
	 * @param array      $backup  current() of the backup.
	 * @param array|null $way     run_id, seq, wrote, resumed (it goes on after a request that ended in it); null for none.
	 * @return array{all_back:bool,parts:array,stays?:string}
	 */
	private static function put_back( array $journal, $live_id, array $backup, $way = null ) {
		$parts = $journal['parts'];
		$w     = self::writer_of( $journal );
		// The row first, then the meta, then the terms; a kind whose parts
		// have other names says their order (PART_ORDER; branch 11).
		$order = array();
		foreach ( self::part_order( $w ) as $prefix ) {
			foreach ( $parts as $i => $part ) {
				if ( is_string( $part['part'] ) && 0 === strpos( $part['part'], $prefix ) ) {
					$order[] = $i;
				}
			}
		}
		$object  = (array) ( $journal['object'] ?? array() );
		$builder = isset( $object['builder'] );
		$out = self::unknown_parts( $parts, $order );
		$w       = self::writer_of( $journal );
		$seen    = $w::current( $live_id );
		$seen    = is_array( $seen ) ? $seen : null;
		$first   = $seen;
		$stopped = null;
		// The files of the object (an attachment; Codex round 1 of branch 10,
		// A3): one changed since the last reading of the step (a hook as it
		// wrote, another hand since) stops the way back for the object before
		// any part goes back; one a put back changes stops it from there.
		$files_seen = null;
		if ( method_exists( $w, 'files_state' ) && isset( $journal['files_seen'] ) && is_array( $journal['files_seen'] ) ) {
			$files_seen = $w::files_state( $journal );
			$files_seen = is_array( $files_seen ) ? $files_seen : array();
			$moved      = self::changed_file( $journal['files_seen'], $files_seen );
			if ( null !== $moved ) {
				/* translators: %s: path of the file under the uploads. */
				$stopped = sprintf( __( 'The file %s of the attachment changed since the step read it last (a hook of this site, or another hand since).', 'alphabridge-mcp' ), $moved );
			}
		}
		// The parts that go back only together, all or none (an attachment:
		// the three keys that name its files; Codex round 2 of branch 10, A4),
		// decided once, as the first of them comes up.
		$groups   = method_exists( $w, 'together' ) ? $w::together() : array();
		$group_of = array();
		foreach ( $groups as $g => $members ) {
			foreach ( $members as $member ) {
				$group_of[ (string) $member ] = $g;
			}
		}
		$group_why = array();
		// Every member of such a group as the step left it, also one the
		// journal does not hold (equal to its target, so no part: as the
		// backup), against the object now (Codex round 3 of branch 10, A4, at
		// the place of decision A): a member that changed since is another
		// hand's change of the object, so nothing of it goes back by itself.
		// Where the way back goes on after a request that ended in it, one
		// that is back already counts as well.
		// Then restore_files() checks the very list the values after the way
		// back name.
		foreach ( $groups as $members ) {
			foreach ( $members as $member ) {
				if ( null !== $stopped ) {
					break 2;
				}
				$left_at = $w::part_hash( $backup, (string) $member );
				foreach ( $parts as $part ) {
					if ( is_string( $part['part'] ) && $part['part'] === (string) $member ) {
						$left_at = isset( $part['post'] ) && null !== $part['post'] ? (string) $part['post'] : $part['before'];
					}
				}
				$now = null === $seen ? null : $w::part_hash( $seen, (string) $member );
				if ( null !== $seen && ! empty( $way['resumed'] ) && $w::part_hash( $backup, (string) $member ) === $now ) {
					continue;
				}
				// Both ways: a key that came, went or changed (changed() sees no
				// key that went).
				if ( ( null === $left_at ) !== ( null === $now ) || ( null !== $now && ! hash_equals( (string) $left_at, (string) $now ) ) ) {
					/* translators: %s: name of the part, as the tools name it (meta:…). */
					$stopped = sprintf( __( 'The part %s, which names files of the attachment, changed since the step left it (another hand changed the object).', 'alphabridge-mcp' ), (string) $member );
				}
			}
		}
		// Stopped before the way back wrote: the object was changed since; not where a file of it does not read.
		$since = null !== $stopped && null !== $seen && ! in_array( 'unreadable', (array) $files_seen, true );
		$why   = array();
		$held  = self::files_held( $journal, $live_id, $backup, $way, $stopped, $groups, $order, $out, $seen, $group_why, $files_seen );
		if ( null !== $held ) {
			return $held;
		}
		// The value of a field of ACF and its reference go back only together
		// as well, asked before the first part goes back; one of the two changed
		// since holds these two, not the object. The rights to them by how the
		// step read the field (AB_MCP_Sync_Acf::back()).
		// So do the parts of a page of Elementor, with its row, in the order in
		// which no visitor sees half of it.
		if ( $builder && null !== $seen ) {
			$order = array_column( AB_MCP_Sync_Elementor::in_order( array_map( static fn( $i ) => array( 'part' => $parts[ $i ]['part'], 'i' => $i ), $order ), $seen['meta'], $backup['meta'] ), 'i' );
		}
		$fields = array_intersect_key( $object, array_flip( array( 'acf', 'acf_was' ) ) );
		$stay   = array();
		foreach ( array_merge( AB_MCP_Sync_Acf::pairs( $object ), $builder ? array( AB_MCP_Sync_Elementor::together() ) : array() ) as $pair ) {
			$g               = count( $groups );
			$groups[ $g ]    = $pair;
			$stay[ $g ]      = 'failed';
			$group_of        = array_fill_keys( $pair, $g ) + $group_of;
			$group_why[ $g ] = self::group_refusal( $parts, $pair, is_array( $seen ) ? $seen + $fields : null, $backup, $live_id, $w, array(), $stay[ $g ] );
		}
		if ( $builder ) {
			// Before the first part as well as after each: a request that ends
			// in a write leaves no cache of the page as it was until then.
			self::emptied( $w, $live_id, $journal );
		}
		foreach ( $order as $i ) {
			$name    = (string) $parts[ $i ]['part'];
			$now     = null === $seen ? null : $w::part_hash( $seen, $name );
			$decided = self::decide( $parts[ $i ], $now, (string) $w::part_hash( $backup, $name ) );
			if ( null !== $stopped ) {
				// Putting a part back changed something besides it (a side
				// effect of the core, a hook of this site): the object deviated
				// on the way back, nothing more of it goes back by itself (Codex
				// round 16); a part decide() leaves on its own names the halt
				// besides its reason, so the answer says what changed the object.
				if ( 'put_back' === $decided['state'] ) {
					$decided = array(
						'state' => 'left',
						/* translators: 1: why the way back stopped, one or more whole sentences, 2: name of the part, as the tools name it (row, meta:…, terms:…). */
						'why'   => sprintf( __( 'The way back stopped for this object. %1$s The part %2$s is left as it is; check it by hand.', 'alphabridge-mcp' ), $stopped, $name ),
						'stays' => $since ? 'changed' : 'failed',
					);
				} elseif ( 'left' === $decided['state'] ) {
					/* translators: %s: why the way back stopped, one or more whole sentences. */
					$decided['why'] = trim( $decided['why'] . ' ' . sprintf( __( 'The way back stopped for this object. %s', 'alphabridge-mcp' ), $stopped ) );
				}
			}
			if ( 'put_back' === $decided['state'] && isset( $group_of[ $name ] ) ) {
				$g = $group_of[ $name ];
				if ( ! array_key_exists( $g, $group_why ) ) {
					$group_why[ $g ] = self::group_refusal( $parts, $groups[ $g ], $seen, $backup, $live_id, $w );
				}
				if ( null !== $group_why[ $g ] ) {
					$decided = array(
						'stays' => $stay[ $g ] ?? 'failed',
						'state' => 'left',
						/* translators: 1: the names of the parts that go back only together, separated by commas, 2: why one of them does not go back, one or more whole sentences, 3: name of this part; names as the tools name them (meta:…). */
						'why'   => sprintf( __( 'Not put back: the parts %1$s go back only together, and one of them does not. %2$s So the part %3$s is left as it is, its value before stands beside it (value_before). Set them by hand in wp-admin.', 'alphabridge-mcp' ), implode( ', ', $groups[ $g ] ), $group_why[ $g ], $name ),
					);
				}
			}
			if ( 'put_back' === $decided['state'] ) {
				// The rights at the object, as the forward write asks them
				// (decision 28; GitHub Codex round 2 of branch 8, P2): the
				// owner of the run may have lost the right to this post, key or
				// taxonomy since the run wrote. Without it the part is left with
				// its value before, fail closed; the run goes on.
				$may = $w::restore_right( $name, $live_id, $backup, is_array( $seen ) ? $seen + $fields : array() );
				if ( true !== $may ) {
					$decided = array(
						'state' => 'left',
						/* translators: 1: what this account may not do, a whole sentence in the language of the site with its capability (This account may not edit the post 5 on this site (edit_post).), 2: name of the part, as the tools name it (row, meta:…, terms:…). */
						'why'   => sprintf( __( 'Not put back: %1$s So the part %2$s is left as it is; its value before stands beside it (value_before). Set it by hand in wp-admin with an account that may.', 'alphabridge-mcp' ), $may, $name ),
					);
				}
			}
			if ( 'put_back' === $decided['state'] && is_array( $files_seen ) ) {
				// The files right before the part goes back (Codex round 2 of
				// branch 10, A3): a file that changed since the last reading
				// (a filter that ran as the way back asked a right or a type, or
				// another hand) stops the way back for the object before any
				// further part goes back (decision A).
				$files_now = $w::files_state( $journal );
				$files_now = is_array( $files_now ) ? $files_now : array();
				$moved     = self::changed_file( $files_seen, $files_now );
				if ( null !== $moved ) {
					/* translators: 1: path of the file under the uploads, 2: name of the part, as the tools name it (meta:…). */
					$stopped = sprintf( __( 'The file %1$s of the attachment changed before the part %2$s went back (a hook of this site as the way back asked a right or a type, or another hand).', 'alphabridge-mcp' ), $moved, $name );
					$decided = array(
						'state' => 'left',
						/* translators: 1: why the way back stopped, one or more whole sentences, 2: name of the part, as the tools name it (row, meta:…, terms:…). */
						'why'   => sprintf( __( 'The way back stopped for this object. %1$s The part %2$s is left as it is; check it by hand.', 'alphabridge-mcp' ), $stopped, $name ),
					);
				}
			}
			if ( 'put_back' !== $decided['state'] ) {
				$one = '' === $decided['why'] ? array( 'state' => $decided['state'] ) : array(
					'state' => $decided['state'],
					'note'  => $decided['why'],
				);
			} else {
				$one = self::restore_part( $parts[ $i ], $live_id, $backup, $decided['hash'], $w );
				if ( $builder ) {
					// As on the way there (write_parts()).
					self::emptied( $w, $live_id, $journal );
				}
				AB_MCP_Change_Lock::touch();
				$again = $w::current( $live_id );
				$again = is_array( $again ) ? $again : null;
				// Whatever putting this part back changed besides it, a part of
				// the plan or not (a side effect of the core such as the default
				// category of a post without one, N3, F2; a hook that sets the
				// tags as the category goes back, Codex round 12; a key a hook
				// adds as the part goes back, Codex round 16), stops the way
				// back for the object: no further part goes back by itself, a
				// part not as the backup is left with its value before. (The
				// mark of another hand on the changed part, Codex round 12,
				// decided nothing the halt does not decide since Codex round 16
				// and is gone; GitHub Codex round 2 of branch 8, CI.)
				if ( null === $stopped && is_array( $seen ) && is_array( $again ) ) {
					foreach ( self::part_names( $seen, $again ) as $other_name ) {
						if ( $other_name !== $name && self::changed( $w::part_hash( $seen, $other_name ), $w::part_hash( $again, $other_name ) ) ) {
							/* translators: 1: name of the part put back, 2: name of the part that changed besides; both as the tools name them (row, meta:…, terms:…). */
							$stopped = sprintf( __( 'Putting the part %1$s back changed the part %2$s besides it (a side effect of the core or a hook of this site).', 'alphabridge-mcp' ), $name, $other_name );
							break;
						}
					}
				}
				if ( is_array( $files_seen ) ) {
					$files_again = $w::files_state( $journal );
					$files_again = is_array( $files_again ) ? $files_again : array();
					$moved       = self::changed_file( $files_seen, $files_again );
					if ( null === $stopped && null !== $moved ) {
						/* translators: 1: name of the part put back, as the tools name it (meta:…), 2: path of the file under the uploads. */
						$stopped = sprintf( __( 'Putting the part %1$s back changed the file %2$s of the attachment (a side effect of the core or a hook of this site).', 'alphabridge-mcp' ), $name, $moved );
					}
					$files_seen = $files_again;
				}
				$seen = $again;
			}
			$g = $group_of[ $name ] ?? null;
			if ( null !== $g && ! isset( $group_why[ $g ] ) && ! in_array( $one['state'], array( 'restored', 'unchanged' ), true ) ) {
				// Asked before, yet one of the group did not go back: the others stay with it.
				/* translators: 1: name of the part, as the tools name it (meta:…), 2: why, one or more whole sentences. */
				$group_why[ $g ] = sprintf( __( 'The part %1$s does not go back. %2$s', 'alphabridge-mcp' ), $name, (string) ( $one['note'] ?? '' ) );
			}
			if ( 'left' === $one['state'] ) {
				$one['value_before'] = $w::before_value( $name, $backup, $seen, $live_id );
				$one['value_rules']  = $w::VALUE_RULES;
				$why[ $i ]           = $decided['stays'] ?? 'failed';
				if ( 'changed' === $why[ $i ] && ! $since && 'changed' !== ( $stay[ $group_of[ $name ] ?? -1 ] ?? '' ) ) {
					// Changed before the way back wrote, or only by it?
					$was       = self::decide( $parts[ $i ], null === $first ? null : $w::part_hash( $first, $name ), (string) $w::part_hash( $backup, $name ) );
					$why[ $i ] = 'changed' === ( $was['stays'] ?? '' ) ? 'changed' : 'failed';
				}
			}
			$out[ $i ] = $one;
		}
		// The check after: every part counted as back reads as the backup now.
		$again    = $w::current( $live_id );
		$all_back = true;
		$stays    = array();
		foreach ( $parts as $i => $part ) {
			$name = is_string( $part['part'] ) ? $part['part'] : '';
			if ( in_array( $out[ $i ]['state'], array( 'restored', 'unchanged' ), true ) ) {
				$now = is_array( $again ) ? $w::part_hash( $again, $name ) : null;
				if ( null === $now || ! hash_equals( (string) $w::part_hash( $backup, $name ), $now ) ) {
					$out[ $i ] = array(
						'state' => 'unclear',
						'note'  => self::unclear_after( $name, null === $now, 'restored' === $out[ $i ]['state'] ),
					);
				}
			}
			if ( ! in_array( $out[ $i ]['state'], array( 'restored', 'unchanged' ), true ) ) {
				$all_back = false;
				$stays[]  = 'left' === $out[ $i ]['state'] ? ( $why[ $i ] ?? 'failed' ) : 'failed';
			}
		}
		// A way back that stopped changed something besides the parts (Codex
		// round 16): the object is not back as a whole, whatever the parts say;
		// nor where a file of it changed after the last part went back.
		if ( null !== $stopped || ( is_array( $files_seen ) && null !== self::changed_file( $files_seen, (array) $w::files_state( $journal ) ) ) ) {
			$all_back = false;
		}
		return array(
			'all_back' => $all_back,
			'parts'    => $out,
			'stays'    => array() === $stays || in_array( 'failed', $stays, true ) ? 'failed' : ( in_array( 'unread', $stays, true ) ? 'unread' : 'changed' ),
		);
	}

	/**
	 * Put one part back from the backup of the step: the row through
	 * wp_update_post(), meta raw, the terms through wp_set_object_terms();
	 * each only where what it holds is the hash decide() named (the kind
	 * reads again as it writes).
	 *
	 * @param array  $part    Part of the journal.
	 * @param int    $live_id Post.
	 * @param array  $backup  The backed-up state (current() before the step).
	 * @param string $hash    The hash the part has to hold as it is put back (decide()).
	 * @param string $w       The write side of the kind (writer()).
	 * @return array{state:string,note?:string}
	 */
	private static function restore_part( array $part, $live_id, array $backup, $hash, $w ) {
		$now = AB_MCP_Sync_Run::now();
		$put = null === $now ? AB_MCP_Sync_Run::clock_unknown() : $w::restore_part( (string) $part['part'], $live_id, $backup, (string) $hash, $now );
		if ( is_wp_error( $put ) ) {
			return array(
				'state' => 'unclear',
				'note'  => $put->get_error_message(),
			);
		}
		return $put;
	}

	/**
	 * The caches of an object after it was written or put back: those the
	 * builder of a page made of it, before or after, whether it still runs or
	 * not, then those of its writer (post_write()), the page cache last.
	 *
	 * @param string     $w       The write side of the kind (writer()).
	 * @param int|string $live_id The object.
	 * @param array      $journal The journal of the step that wrote it (object: builder).
	 * @return string[] What was emptied.
	 */
	private static function emptied( $w, $live_id, array $journal ) {
		$builder = $journal['object']['builder'] ?? '';
		$done    = '' !== $builder && class_exists( 'AB_MCP_Builder_Caches' ) ? AB_MCP_Builder_Caches::clear( (int) $live_id, $builder ) : array();
		return array_values( array_unique( array_merge( $done, (array) $w::post_write( $live_id ) ) ) );
	}

	/**
	 * Phase 7: the caches of what the run wrote (decision 33), in parts
	 * within the work of each call, the cursor kept in the result of the
	 * step (GitHub Codex round 5 on free#137, P2); at its end the page
	 * caches of the whole site once where a step replaced files of the
	 * uploads or laid a page into the trash (files_purged()).
	 *
	 * @param array $run     Run.
	 * @param array $step    Step.
	 * @param array $ctx     context().
	 * @param float $started When the call began.
	 * @return array|WP_Error
	 */
	private static function run_post( array $run, array $step, array $ctx, $started ) {
		unset( $ctx );
		$steps = AB_MCP_Sync_Run::steps( (int) $run['run_id'] );
		if ( is_wp_error( $steps ) ) {
			return $steps;
		}
		// The written objects (written_objects()): emptied by the writer of
		// their journal (C1 of the seam), or skipped and named where it is gone.
		$ids = self::written_objects( $steps );
		// In parts, within the work of the call, the cursor kept in the result
		// of the step (as the check and the verification; GitHub Codex round 5
		// on free#137, P2: before, every object in one call without a budget,
		// and a call that ran out of time left the step planned, the next one
		// beginning at the first object again). Each object is emptied once:
		// the cursor stands at the first object not emptied yet; a request
		// that ends between an emptying and its cursor empties those objects
		// again, which changes nothing (a cache emptied twice is empty).
		$result = is_array( $step['result'] ) && isset( $step['result']['cursor'] ) ? $step['result'] + array( 'skipped' => array() ) : array(
			'cursor'  => 0,
			'objects' => array(),
			'skipped' => array(),
		);
		$with   = count( $ids ) - count( array_filter( array_column( $ids, 3 ) ) );
		$count  = count( $ids );
		for ( $i = (int) $result['cursor']; $i < $count; $i++ ) {
			if ( $i > (int) $result['cursor'] && self::now() - $started > self::$work ) {
				$result['cursor'] = $i;
				AB_MCP_Sync_Run::update_step( (int) $run['run_id'], (int) $step['seq'], array( 'result' => $result ), 'planned' );
				AB_MCP_Sync_Run::touch( (int) $run['run_id'] );
				/* translators: 1: written objects whose caches were emptied so far, 2: the written objects whose writer is active here. */
				return array( 'next' => sprintf( _n( 'The caches of %1$d of %2$d written object were emptied within the work of this call.', 'The caches of %1$d of %2$d written objects were emptied within the work of this call.', $with, 'alphabridge-mcp' ), count( $result['objects'] ), $with ) . ' Call action=next again to go on with them.' );
			}
			list( $kind, $id, $journal ) = $ids[ $i ];
			$w                           = self::writer_of( $journal );
			if ( null === $w ) {
				$result['skipped'][] = $ids[ $i ][3];
				continue;
			}
			$result['objects'][ 'post' === $kind ? (string) $id : $kind . ':' . $id ] = self::emptied( $w, $id, $journal );
		}
		// The taxonomies of the writers registered, a kind whole or by
		// subtype (AB_MCP_Sync_Writers::all(); E4 of the seam).
		$taxonomies = array();
		foreach ( AB_MCP_Sync_Writers::all() as $kind => $classes ) {
			foreach ( array_keys( $classes ) as $subtype ) {
				$w = self::writer( $kind, $subtype );
				if ( defined( $w . '::TAXONOMIES' ) ) {
					$taxonomies = array_merge( $taxonomies, is_callable( array( $w, 'taxonomies' ) ) ? $w::taxonomies() : $w::TAXONOMIES );
				}
			}
		}
		foreach ( array_unique( $taxonomies ) as $taxonomy ) {
			clean_term_cache( array(), $taxonomy, true );
		}
		unset( $result['cursor'] );
		/* translators: %d: number of written objects. */
		$result['message'] = sprintf( _n( 'The caches of %d written object were emptied (post, meta and term caches, the builder caches, the page cache where a caching plugin is known).', 'The caches of %d written objects were emptied (post, meta and term caches, the builder caches, the page cache where a caching plugin is known).', count( $result['objects'] ), 'alphabridge-mcp' ), count( $result['objects'] ) ) . self::skipped_note( count( $result['skipped'] ) );
		$result['message'] .= self::files_purged( self::replaced_in( $steps ), self::trash_in( $steps ) );
		AB_MCP_Sync_Run::update_step( (int) $run['run_id'], (int) $step['seq'], array( 'state' => 'done', 'result' => $result ), 'planned' );
		AB_MCP_Sync_Run::touch( (int) $run['run_id'] );
		return array( 'next' => $result['message'] . ' Call action=next for the check of the run, which closes it.' );
	}

	/**
	 * The written objects of a run for phase 7 (run_post()), in the order of
	 * their steps: each with its kind, its id as its writer takes it (a post
	 * by its id, a term by its id in the space of terms, the key term:<id>;
	 * two id spaces, branch 9), its journal, by whose writer (writer_of(),
	 * with its subtype) its caches are emptied, and, where no writer of this
	 * installation writes it (Zweig 7, Z3: the writer of a kind gone after
	 * the write), what phase 7 names of it instead: its kind and subtype as
	 * the core reads them (unwritten()) and its reference raw, as stored (a
	 * name stays a name); null where a writer writes it.
	 *
	 * @param array[] $steps The steps of the run.
	 * @return array<int,array{0:string,1:int|string|null,2:array,3:array{kind:string,subtype:string,ref:mixed}|null}>
	 */
	private static function written_objects( array $steps ) {
		$out = array();
		foreach ( $steps as $one ) {
			if ( 'write' === $one['op'] && 'done' === $one['state'] && is_array( $one['result'] ) && isset( $one['result']['live_ref'] ) ) {
				$journal = (array) $one['parts'];
				$skipped = self::unwritten( $journal );
				$kind    = isset( $journal['object']['kind'] ) ? (string) $journal['object']['kind'] : 'post';
				$out[]   = array( $kind, self::live_of( self::writer_of( $journal ), $one['result']['live_ref'] ), $journal, null === $skipped ? null : $skipped + array( 'ref' => $one['result']['live_ref'] ) );
			}
		}
		return $out;
	}

	/**
	 * The sentence on the written objects phase 7 skipped, for the message
	 * of its result (run_post(); Zweig 7, V7-4, sentence A), with a space
	 * before it; '' where it skipped none.
	 *
	 * @param int $n The written objects skipped.
	 * @return string
	 */
	private static function skipped_note( $n ) {
		if ( $n < 1 ) {
			return '';
		}
		/* translators: %d: number of written objects phase 7 skipped. */
		return ' ' . sprintf( _n( 'Phase 7 skipped %d written object whose writer is not active on this site; its kind, subtype and reference are in the result. Check that the plugin that writes this kind is active before the next push.', 'Phase 7 skipped %d written objects whose writer is not active on this site; their kind, subtype and reference are in the result. Check that the plugin that writes these kinds is active before the next push.', $n, 'alphabridge-mcp' ), $n );
	}

	/**
	 * Whether a write step of a run replaced files of the uploads, or was
	 * replacing them: the journal of its files says so (the writer's
	 * replaced(), replaced or replacing), whatever the state of the step.
	 *
	 * @param array[] $steps The steps of the run.
	 * @return bool
	 */
	private static function replaced_in( array $steps ) {
		foreach ( $steps as $one ) {
			if ( 'write' !== $one['op'] ) {
				continue;
			}
			$journal = is_array( $one['parts'] ?? null ) ? $one['parts'] : array();
			$w       = self::writer_of( $journal );
			if ( null !== $w && method_exists( $w, 'replaced' ) && array() !== $w::replaced( $journal ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a step of a way back put files of the uploads back, or was
	 * putting one back: the journal of its files, which the replacer keeps
	 * for the step of the way back, names one back or backing (a backing
	 * file can lie as before the run where the journal was not saved after
	 * it).
	 *
	 * @param array[] $steps The steps of the run of the way back.
	 * @return bool
	 */
	private static function back_in( array $steps ) {
		foreach ( $steps as $one ) {
			$files = 'revert' === $one['op'] && isset( $one['parts']['files'] ) && is_array( $one['parts']['files'] ) ? $one['parts']['files'] : array();
			foreach ( $files as $file ) {
				if ( is_array( $file ) && in_array( $file['state'] ?? null, array( 'back', 'backing' ), true ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Whether a step of a run laid a post into the trash of this site, or was
	 * laying one there (trashed(): its journal holds the backup from before
	 * the call on), or brought one out of it (notes), or a step of a way back
	 * took one out again, laid one there again, or laid one the run had made there
	 * (trash).
	 *
	 * @param array[] $steps The steps of the run, or of the run of the way back.
	 * @return bool
	 */
	private static function trash_in( array $steps ) {
		foreach ( $steps as $one ) {
			if ( 'write' === $one['op'] ? ( ! empty( $one['parts']['object']['trash'] ) || isset( $one['parts']['object']['notes'] ) ) && is_array( $one['parts']['backup'] ?? null ) : ! empty( $one['result']['untrashed'] ) || ! empty( $one['result']['trash'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The page caches of the whole site emptied once at the end of phase 7
	 * (run_post()), of a way back (close_revert()) or, for the trash alone, of
	 * a run aborted before phase 7 (abort()), where a step of it
	 * changed files of the uploads (GM-9-1; the steering 13.12. 21:50: once,
	 * not by step): the caches of an attachment (post_write()) reach its own
	 * page only, and every page that shows the file would show it as it
	 * was. So where a page went into the trash or came out of it: the menu
	 * that names it stands on every page. The sentence for the message, with
	 * a space before it; '' where no file changed.
	 *
	 * @param bool $changed Whether a step changed files of the uploads (replaced_in(), back_in()).
	 * @param bool $trash   Whether a step moved a post into the trash or out of it (trash_in()).
	 * @return string
	 */
	private static function files_purged( $changed, $trash ) {
		if ( ( $changed || $trash ) && class_exists( 'AB_MCP_Page_Cache' ) ) {
			AB_MCP_Page_Cache::purge_site();
		}
		return $changed ? ' ' . self::files_note() : '';
	}

	/**
	 * What the answer says where files of the uploads changed (files_purged()).
	 *
	 * @return string
	 */
	private static function files_note() {
		return __( 'Files of the uploads changed in this run: the page caches of the whole site are emptied where a caching plugin is known. Browsers and a CDN show the earlier version of a file until their copy expires: reload the page, and empty the cache of the CDN in its own settings.', 'alphabridge-mcp' );
	}

	/**
	 * Phase 8: the check of the run (decision 33), which closes it, over as
	 * many calls as its budget takes (a cursor and a stage in the result of
	 * the step, as the check before the first write; B4): every written pair
	 * against its target, one object after the other; a sample of a
	 * published object answering 200 with the title of the written object
	 * in its body (an old page from a cache would not); the PHP probe, which
	 * has to pass whole (partial and unreachable are findings); the error
	 * log without new lines. Each call does at least one of these, so the
	 * check always goes on; closed_done only once every part ran and passed,
	 * else closed_findings.
	 *
	 * Each finding has a key of its own (key) and a class, given where it is
	 * found, never read from its sentence: wrong, the live site is not as the
	 * run was to leave it or answers with an error; unchecked, what was
	 * written stands and only this part of the check could not tell. The one
	 * reader of the class is AB_MCP_Transfer_Held::came_to().
	 *
	 * @param array $run     Run.
	 * @param array $step    Step.
	 * @param array $ctx     context().
	 * @param float $started When the call began.
	 * @return array|WP_Error
	 */
	private static function run_verify( array $run, array $step, array $ctx, $started ) {
		$steps = AB_MCP_Sync_Run::steps( (int) $run['run_id'] );
		if ( is_wp_error( $steps ) ) {
			return $steps;
		}
		$result = is_array( $step['result'] ) && isset( $step['result']['stage'] ) ? $step['result'] : array(
			'stage'    => 'hashes',
			'cursor'   => 0,
			'findings' => array(),
			'written'  => 0,
			'writes'   => 0,
			'sample'   => null,
			'probe'    => null,
		);
		$writes = array();
		$last   = array();
		$before = null;
		$went   = null;
		foreach ( $steps as $one ) {
			$before = 'check' === $one['op'] && isset( $one['result']['visitor_status'] ) ? (int) $one['result']['visitor_status'] : $before;
			// What answered before the first swap of code, where the run of the code keeps it.
			$went   = $went ?? ( is_array( $one['result']['went'] ?? null ) ? $one['result']['went'] : null );
			$counts = self::code_counts( $run, $one );
			if ( is_string( $counts ) ) {
				// counts() of the entrance gave no bool: a finding of the
				// check in whatever stage this call goes on, once by step and
				// text over the calls, never a written step (Codex round 8.1,
				// 1; its confirmation, B1).
				$finding = array(
					'seq'     => (int) $one['seq'],
					'key'     => 'code',
					'class'   => 'wrong',
					'message' => $counts,
				);
				$had     = array_filter( $result['findings'], static fn( $f ) => (int) $f['seq'] === $finding['seq'] && $f['message'] === $finding['message'] );
				if ( array() === $had ) {
					$result['findings'][] = $finding;
				}
			} elseif ( $counts ) {
				$writes[] = $one;
				if ( 'done' === $one['state'] && is_array( $one['result'] ) && isset( $one['result']['live_ref'] ) ) {
					// The last step that wrote an object holds its target: the
					// parent step of an attachment writes after the step that
					// made it unattached (branch 10).
					$last[ ( $one['parts']['object']['kind'] ?? 'post' ) . ':' . (string) $one['result']['live_ref'] ] = (int) $one['seq'];
				}
			}
		}
		$worked = false;
		$left   = static function () use ( $started ) {
			return self::$work - ( self::now() - $started );
		};
		$save   = static function ( array $result, $message ) use ( $run, $step ) {
			AB_MCP_Sync_Run::update_step( (int) $run['run_id'], (int) $step['seq'], array( 'result' => $result ), 'planned' );
			AB_MCP_Sync_Run::touch( (int) $run['run_id'] );
			return array( 'next' => $message );
		};
		// The hashes of the written objects, one after the other.
		if ( 'hashes' === $result['stage'] ) {
			$count = count( $writes );
			for ( $i = (int) $result['cursor']; $i < $count; $i++ ) {
				// A step of the code whose unit is not read whole within the
				// rest of this call (not its first work) is read by the next
				// call (null; G3 of GitHub Codex on #155, GRENZEN-CODE.md).
				$one  = $writes[ $i ];
				$seen = $worked && $left() <= 0 ? null : self::written( $run, $one, $last, $ctx, $worked ? $started + self::$work : null );
				if ( null === $seen ) {
					$result['cursor'] = $i;
					/* translators: 1: written objects checked so far, 2: all written objects. */
					return $save( $result, sprintf( _n( 'The check of the run went over %1$d of %2$d written object within the budget of this call.', 'The check of the run went over %1$d of %2$d written objects within the budget of this call.', $count, 'alphabridge-mcp' ), $i, $count ) . ' Call action=next again to go on with it.' );
				}
				$worked = true;
				++$result['writes'];
				$result['written']        += 'done' === $one['state'] ? 1 : 0;
				list( $live_id, $finding ) = $seen;
				if ( null !== $finding ) {
					$result['findings'][] = $finding;
				}
				// The first published object with a page of its own is the
				// sample: a template, a template part, the global styles, a
				// navigation and a reusable block have none (their types are not
				// viewable, is_post_type_viewable(); branch 9b), a term neither.
				if ( null === $result['sample'] && isset( $one['result']['status'] ) && 'publish' === $one['result']['status'] && $live_id > 0 && self::viewable( $one, $live_id ) ) {
					$result['sample'] = array(
						'seq'      => (int) $one['seq'],
						'live_ref' => $live_id,
						'title'    => isset( $one['result']['title'] ) ? (string) $one['result']['title'] : '',
						'status'   => null,
						'asked'    => false,
					);
				}
			}
			$result['cursor'] = $count;
			$result['stage']  = 'sample';
		}
		// The sample: a published object answers 200 and shows its title.
		if ( 'sample' === $result['stage'] ) {
			if ( $worked && $left() <= 0 ) {
				return $save( $result, __( 'The hashes of the written objects were checked within the budget of this call; the sample, the PHP probe and the log follow.', 'alphabridge-mcp' ) . ' Call action=next again.' );
			}
			$worked = true;
			if ( is_array( $result['sample'] ) ) {
				$live_id = (int) $result['sample']['live_ref'];
				$title   = (string) $result['sample']['title'];
				if ( '' === $title ) {
					$row   = AB_MCP_Sync_Rows::post( $live_id );
					$title = is_array( $row ) ? (string) $row['post_title'] : '';
				}
				$kind    = (string) ( $result['sample']['kind'] ?? 'post' );
				$ask     = static function () use ( $live_id, $title, $kind ) {
					$answer = self::probe( get_permalink( $live_id ) );
					return $answer + array( 'finding' => self::sample_finding( $answer['status'], $answer['body'], $title, $kind, $live_id ) );
				};
				$answer  = self::sample_asked( $ask, static fn(): bool => self::answered( $before ) && $left() > self::PAUSE + self::RESERVE );
				$finding                      = $answer['finding'];
				$result['sample']['status']   = $answer['status'];
				$result['sample']['asked']    = true;
				$result['sample']['finding']  = $finding;
				if ( null !== $finding ) {
					$result['findings'][] = array(
						'seq'     => (int) $result['sample']['seq'],
						'key'     => 'sample',
						'class'   => self::answer_class( $answer['status'], $before, true ),
						'message' => $finding,
					) + ( (int) $answer['status'] >= 500 && self::answered( $before ) ? array( 'down' => true ) : array() );
				}
			}
			$result['stage'] = 'probe';
		}
		// The PHP probe of the site: it has to pass whole.
		if ( 'probe' === $result['stage'] ) {
			if ( $worked && $left() <= self::RESERVE ) {
				return $save( $result, __( 'The hashes and the sample were checked within the budget of this call; the PHP probe and the log follow.', 'alphabridge-mcp' ) . ' Call action=next again.' );
			}
			$worked = true;
			$probe  = null;
			if ( class_exists( 'AB_MCP_Php_Probe' ) ) {
				// Past the first fatal error where a page before the dashboard had not run through before the run: it says nothing of the others.
				$until           = microtime( true ) + max( 1.0, (float) $left() );
				$probe           = self::asked_again( AB_MCP_Php_Probe::run( array(), null === $went || array() === array_diff( array( 'home', 'mcp', 'admin_post' ), $went ), array( 'until' => $until ) ), $until );
				$result['probe'] = is_array( $probe ) && isset( $probe['result'] ) ? (string) $probe['result'] : 'unreachable';
			} else {
				$result['probe'] = 'unavailable';
			}
			if ( 'passed' !== $result['probe'] ) {
				$targets              = is_array( $probe ) ? (array) ( $probe['targets'] ?? array() ) : array();
				$result['findings'][] = array(
					'seq'     => 0,
					'key'     => 'probe',
					'class'   => self::probe_class( $result['probe'], $targets, $before ),
					/* translators: %s: the result of the PHP probe, as the tools name it (partial, unreachable, unavailable). */
					'message' => 'fatal' === $result['probe'] ? __( 'The PHP probe of the site found a fatal error after the run.', 'alphabridge-mcp' ) : sprintf( __( 'The PHP probe of the site did not pass whole after the run (%s): open the site and wp-admin in the browser; wp_site_health shows the probe.', 'alphabridge-mcp' ), $result['probe'] ),
				) + ( self::goes_down( $targets, $before, $went ) ? array( 'down' => true ) : array() );
			}
			$result['stage'] = 'log';
		}
		// The error log without new lines since the mark of the check, where
		// readable; then the close. Read from the marked byte on, in chunks,
		// at most LOG_BYTES (GitHub Codex round 4 on free#137, P2: file()
		// loaded the whole log). A log that cannot be told (not marked, read
		// to its cap, rotated) is a finding, never «no new line».
		$mark   = null;
		$marked = false;
		foreach ( $steps as $one ) {
			if ( 'check' !== $one['op'] || ! is_array( $one['result'] ) ) {
				continue;
			}
			if ( array_key_exists( 'error_log_bytes', $one['result'] ) ) {
				$marked = true;
				$mark   = $one['result']['error_log_bytes'];
			} elseif ( array_key_exists( 'error_log_lines', $one['result'] ) ) {
				$marked = 'lines';
			}
		}
		$path  = self::error_log_path();
		$had   = count( $result['findings'] );
		$since = null;
		if ( null !== $path ) {
			if ( 'lines' === $marked || ! $marked || null === $mark ) {
				$result['findings'][] = array(
					'seq'     => 0,
					'key'     => 'log_unmarked',
					'message' => __( 'The error log of the site is readable now but was not marked at the check before the run (a run begun before this build, or the log made since), so new lines since the run began cannot be told: read it by hand (wp_get_error_log).', 'alphabridge-mcp' ),
				);
			} else {
				$since = self::error_log_lines_since( $path, (int) $mark, self::LOG_BYTES, self::log_spans( $steps ) );
				if ( null === $since ) {
					$result['findings'][] = array(
						'seq'     => 0,
						'key'     => 'log_unread',
						'message' => __( 'The error log of the site could not be read after the run, so new lines since the run began cannot be told: read it by hand (wp_get_error_log).', 'alphabridge-mcp' ),
					);
				} elseif ( $since['rotated'] ) {
					$result['findings'][] = array(
						'seq'     => 0,
						'key'     => 'log_rotated',
						/* translators: %d: number of lines in the error log. */
						'message' => sprintf( _n( 'The error log of the site is smaller than at the check before the run (rotated or emptied in between); it holds %d line now, which cannot be told from lines the run added: read it by hand (wp_get_error_log).', 'The error log of the site is smaller than at the check before the run (rotated or emptied in between); it holds %d lines now, which cannot be told from lines the run added: read it by hand (wp_get_error_log).', (int) $since['lines'], 'alphabridge-mcp' ), (int) $since['lines'] ),
					);
				} elseif ( $since['failed'] ) {
					$result['findings'][] = array(
						'seq'     => 0,
						'key'     => 'log_failed',
						/* translators: %d: number of lines counted. */
						'message' => sprintf( _n( 'The error log of the site could not be read to its end after the run (a read failed; %d line counted up to there): read it by hand (wp_get_error_log).', 'The error log of the site could not be read to its end after the run (a read failed; %d lines counted up to there): read it by hand (wp_get_error_log).', (int) $since['lines'], 'alphabridge-mcp' ), (int) $since['lines'] ),
					);
				} elseif ( $since['capped'] ) {
					$result['findings'][] = array(
						'seq'     => 0,
						'key'     => 'log_capped',
						/* translators: 1: the cap in MiB, 2: number of lines counted. */
						'message' => sprintf( _n( 'The error log of the site grew by more than %1$d MiB since the check before the run (%2$d line counted up to there, not to its end): read it by hand (wp_get_error_log).', 'The error log of the site grew by more than %1$d MiB since the check before the run (%2$d lines counted up to there, not to its end): read it by hand (wp_get_error_log).', (int) $since['lines'], 'alphabridge-mcp' ), (int) ( self::LOG_BYTES / 1048576 ), (int) $since['lines'] ),
					);
				} elseif ( $since['lines'] > 0 ) {
					$result['findings'][] = array(
						'seq'     => 0,
						'key'     => 'log_lines',
						/* translators: %d: number of new lines. */
						'message' => sprintf( _n( 'The error log of the site has %d new line since the check before the run (wp_get_error_log shows it).', 'The error log of the site has %d new lines since the check before the run (wp_get_error_log shows them).', (int) $since['lines'], 'alphabridge-mcp' ), (int) $since['lines'] ),
					);
				}
			}
		}
		if ( isset( $result['findings'][ $had ] ) ) {
			// Of all it says of the log only a new line that is a fatal error is wrong (in a rotated one it may be old); nothing of the line is kept.
			$result['findings'][ $had ]['class'] = 'unchecked';
			if ( null !== $since && $since['fatal'] && ! $since['rotated'] ) {
				$result['findings'][ $had ]['key']   = 'log_fatal';
				$result['findings'][ $had ]['class'] = 'wrong';
			}
		}
		unset( $result['cursor'], $result['stage'] );
		$written           = (int) $result['written'];
		$writes_n          = (int) $result['writes'];
		$qualified         = $writes_n > 0 && $written === $writes_n;
		$state             = array() === $result['findings'] ? 'closed_done' : 'closed_findings';
		$result['message'] = self::closing( $run, $result );
		AB_MCP_Sync_Run::update_step( (int) $run['run_id'], (int) $step['seq'], array( 'state' => 'done', 'result' => $result ), 'planned' );
		$moved = AB_MCP_Sync_Run::set_state( (int) $run['run_id'], 'open', $state, $qualified );
		if ( is_wp_error( $moved ) ) {
			return $moved;
		}
		AB_MCP_Store_Budget::release( (int) $run['run_id'] );
		// The retention of the backups (decision 20): the fourth qualified
		// close pushes the first out.
		AB_MCP_Protected_Store::cleanup();
		// The way back as it goes for the run (plan ohne-lizenz-wege, part
		// 8.1a): where not every step it wrote goes back here, why.
		require_once __DIR__ . '/class-sync-revert.php';
		$left = AB_MCP_Sync_Revert::left_text( $run, AB_MCP_Sync_Revert::reach( $run ) );
		return array( 'next' => $result['message'] . ' ' . ( null === $left ? 'The way back for its pairs is wp_site_revert (action=plan with this run_id).' : $left ) );
	}

	/**
	 * The sentence that closes the check of a run (run_verify()): with its
	 * findings counted, or what was checked. A run of the code (Z8b branch
	 * 5, its plan as item() of the operations of the code tells it) has no sample;
	 * each unit it swapped was read whole against the version its swap wrote
	 * (finding() of the operations of the code; G3 of GitHub Codex on #155).
	 *
	 * @param array $run    The run.
	 * @param array $result The result of the check.
	 * @return string
	 */
	private static function closing( array $run, array $result ) {
		$written = (int) $result['written'];
		if ( array() !== $result['findings'] ) {
			/* translators: %d: number of findings. */
			return sprintf( _n( 'Checked with %d finding; the run is closed with findings.', 'Checked with %d findings; the run is closed with findings.', count( $result['findings'] ), 'alphabridge-mcp' ), count( $result['findings'] ) );
		}
		if ( is_array( $run['plan'] ) && array_key_exists( 'code', $run['plan'] ) ) {
			/* translators: %d: number of units swapped. */
			return sprintf( _n( 'Checked: %d unit swapped by this run hashes to the version its swap wrote (read whole now), and the PHP probe passed. The run is closed as done.', 'Checked: %d units swapped by this run hash to the versions their swaps wrote (read whole now), and the PHP probe passed. The run is closed as done.', $written, 'alphabridge-mcp' ), $written );
		}
		/* translators: %d: number of written objects. */
		return sprintf( _n( 'Checked: %d written object hashes to its target; the sample shows its object, the probe passed and the log has no new line. The run is closed as done.', 'Checked: %d written objects hash to their targets; the sample shows its object, the probe passed and the log has no new line. The run is closed as done.', $written, 'alphabridge-mcp' ), $written );
	}

	/**
	 * Whether the object a write step wrote has a page of its own for the
	 * sample (decision 33): a post of a type WordPress makes viewable
	 * (is_post_type_viewable()), read from its row.
	 *
	 * @param array $step    The write step.
	 * @param int   $live_id The object here.
	 * @return bool
	 */
	private static function viewable( array $step, $live_id ) {
		$kind = is_array( $step['parts'] ) && isset( $step['parts']['object']['kind'] ) ? (string) $step['parts']['object']['kind'] : 'post';
		if ( 'post' !== $kind ) {
			return false;
		}
		$type = AB_MCP_Sync_Rows::post_type_of( (int) $live_id );
		return is_string( $type ) && is_post_type_viewable( $type );
	}

	/**
	 * What the sample of a published object found, or null where it passed
	 * (decision 33: HTTP 200 and the expected string, the title of the
	 * written object as the page shows it; an old page a cache serves with
	 * another title does not pass).
	 *
	 * @param int|null $status The status answered; null for no answer.
	 * @param string   $body   The body answered.
	 * @param string   $title  The title of the written object.
	 * @param string   $kind   The kind of the object, as the tools name it.
	 * @param int      $id     The object here.
	 * @return string|null A whole sentence in the language of the site (a
	 *                     diagnosis of the journal, compared with nothing).
	 */
	public static function sample_finding( $status, $body, $title, $kind = 'post', $id = 0 ) {
		if ( null === $status ) {
			/* translators: 1: kind of the object, as the tools name it (post), 2: its id on this site. */
			return sprintf( __( 'The published %1$s %2$d did not answer 200 (no answer).', 'alphabridge-mcp' ), (string) $kind, (int) $id );
		}
		if ( 200 !== (int) $status ) {
			/* translators: 1: kind of the object, as the tools name it (post), 2: its id on this site, 3: the HTTP status it answered. */
			return sprintf( __( 'The published %1$s %2$d did not answer 200 (%3$d).', 'alphabridge-mcp' ), (string) $kind, (int) $id, (int) $status );
		}
		$title = trim( (string) $title );
		if ( '' === $title && '' !== trim( (string) $body ) ) {
			return null; // It has none to look for.
		}
		$needles = array( $title, esc_html( $title ) );
		if ( function_exists( 'wptexturize' ) ) {
			$needles[] = wptexturize( esc_html( $title ) );
		}
		foreach ( array_unique( $needles ) as $needle ) {
			if ( '' !== $needle && false !== strpos( (string) $body, $needle ) ) {
				return null;
			}
		}
		/* translators: 1: kind of the object, as the tools name it (post), 2: its id on this site. */
		return sprintf( __( 'The published %1$s %2$d answered 200 but did not show the title of the written object: a page cache may serve an old version (empty it and open the page), or the theme does not show titles.', 'alphabridge-mcp' ), (string) $kind, (int) $id );
	}

	/**
	 * The class of an answer the check of the run did not expect
	 * (run_verify()): from 500 on it is wrong, a 503 only where the site did
	 * not answer a visitor with one before the run; so is 404 or 410 for the
	 * object just published, and anything that is no status. No answer, a
	 * refusal, a redirect, a page without the title are unchecked.
	 *
	 * @param int|null $status The status answered; null for no answer.
	 * @param int|null $before What a visitor got before the run; null where that is not known.
	 * @param bool     $page   Whether the address is that of the object the run published.
	 * @return string wrong or unchecked.
	 */
	public static function answer_class( $status, $before, $page ) {
		if ( null === $status || ( 503 === (int) $status && 503 === $before ) ) {
			return 'unchecked';
		}
		return (int) $status < 200 || (int) $status >= 500 || ( $page && in_array( (int) $status, array( 404, 410 ), true ) ) ? 'wrong' : 'unchecked';
	}

	/**
	 * The class of a PHP probe that did not pass whole (run_verify()):
	 * unchecked only for a result that says no more than that, and only where
	 * no target of it answered with an error (answer_class()). What a visitor
	 * got before excuses a 503 only where a visitor comes, the front page and
	 * the REST address, never of admin-post.php or the dashboard.
	 *
	 * @param string     $result  The result of the probe.
	 * @param array[]    $targets Its rows (AB_MCP_Php_Probe::run()).
	 * @param int|null   $before  As answer_class().
	 * @return string wrong or unchecked.
	 */
	public static function probe_class( $result, array $targets, $before ) {
		foreach ( $targets as $row ) {
			if ( isset( $row['http_status'] ) && 'wrong' === self::answer_class( $row['http_status'], in_array( $row['target'] ?? null, array( 'home', 'mcp' ), true ) ? $before : null, false ) ) {
				return 'wrong';
			}
		}
		return in_array( $result, array( 'partial', 'unreachable', 'unavailable' ), true ) ? 'unchecked' : 'wrong';
	}

	/**
	 * The answer of the PHP probe after the run, each page that answered with a
	 * status from 500 on and without a sign of WordPress (a proxy, PHP that
	 * starts anew) asked once more after PAUSE, where the time of the call holds
	 * it: what it answers then counts where it says that the page runs
	 * (settles()), else the first. A fatal error WordPress or PHP reports stands
	 * at once.
	 *
	 * @param mixed $probe AB_MCP_Php_Probe::run().
	 * @param float $until When its requests have to be over (microtime()).
	 * @return mixed
	 */
	private static function asked_again( $probe, $until ) {
		$rows  = is_array( $probe ) ? (array) ( $probe['targets'] ?? array() ) : array();
		$short = static fn( $row ): bool => ! empty( $row['no_report'] ) && (int) ( $row['http_status'] ?? 0 ) >= 500;
		$names = array_column( array_filter( $rows, $short ), 'target' );
		if ( array() === $names || $until - microtime( true ) <= self::PAUSE + 1 ) {
			return $probe;
		}
		sleep( self::PAUSE );
		$again = array_column( (array) ( AB_MCP_Php_Probe::run( $names, false, array( 'until' => $until ) )['targets'] ?? array() ), null, 'target' );
		foreach ( $rows as $i => $row ) {
			$rows[ $i ] = $short( $row ) && self::settles( $again[ $row['target'] ] ?? array() ) ? $again[ $row['target'] ] : $row;
		}
		return array(
			'result'  => AB_MCP_Php_Probe::verdict( $rows ),
			'targets' => $rows,
		) + $probe;
	}

	/**
	 * Whether the second answer of a page (asked_again()) takes the place of
	 * its first, an error of the server: where the page runs by it, or
	 * WordPress reports a fatal error. A redirect is one of the page itself,
	 * never of the REST address; a refusal, a page of a firewall or a cache and
	 * no answer say nothing of the page, so the first stands.
	 *
	 * @param array $again Its row at the second request; empty for none.
	 * @return bool
	 */
	public static function settles( array $again ) {
		$is = $again['result'] ?? null;
		return in_array( $is, array( 'ok', 'fatal' ), true ) || ( 'stopped' === $is && 'mcp' !== $again['target'] && (int) $again['http_status'] < 400 );
	}

	/**
	 * The answer of the published object after the run, by the same rule as
	 * asked_again(): asked once more only for a status from 500 on without a
	 * sign of WordPress or PHP, and the second answer counts only where
	 * nothing is found in it.
	 *
	 * @param callable $ask The request: status, body and finding (sample_finding()).
	 * @param callable $may Whether it may be asked again, after the first answer.
	 * @return array What $ask answered.
	 */
	private static function sample_asked( callable $ask, callable $may ) {
		$answer = $ask();
		if ( (int) $answer['status'] < 500 || ! $may() || ! class_exists( 'AB_MCP_Php_Probe' ) || AB_MCP_Php_Probe::names_error( $answer['body'] ) ) {
			return $answer;
		}
		sleep( self::PAUSE );
		$again = $ask();
		return null === $again['finding'] ? $again : $answer;
	}

	/**
	 * Whether a page of the site that answered before the run ends in an error
	 * after it (run_verify(), down of its finding; the click «Put this state
	 * live» stops for it, AB_MCP_Put_Live::judged()): a fatal error, or a
	 * status from 500 on. One that did not answer before, or of which that is
	 * not known, is none: each page by what itself answered to the test requests
	 * before the first swap, where the run of the code kept that; else the front
	 * page and the REST address by what a visitor got before, the others not at
	 * all. A page the site does not reach says nothing.
	 *
	 * @param array[]       $targets The rows of the PHP probe (AB_MCP_Php_Probe::run()).
	 * @param int|null      $before  As answer_class().
	 * @param string[]|null $went    The targets that ran through before the first swap; null where none kept it.
	 * @return bool
	 */
	public static function goes_down( array $targets, $before, $went ) {
		foreach ( $targets as $row ) {
			$name = (string) ( $row['target'] ?? '' );
			$ends = 'fatal' === ( $row['result'] ?? null ) || (int) ( $row['http_status'] ?? 0 ) >= 500;
			$did  = null === $went ? in_array( $name, array( 'home', 'mcp' ), true ) && self::answered( $before ) : in_array( $name, $went, true );
			if ( $ends && $did ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The pages of the site that surely end in an error now, of those that ran
	 * through right before a swap of running code (Pro asks it right after the
	 * swap, before the swap is closed, and puts the old version back for it). In
	 * doubt none, so that a fault of the server never takes a new version away
	 * that runs (breaks()).
	 *
	 * @param string[] $went  The targets of AB_MCP_Php_Probe that ran through right before the swap.
	 * @param float    $until When the requests have to be over (microtime()).
	 * @return array[]|null Their rows (AB_MCP_Php_Probe::run()), none where no page is known to end in one; null where the time did not reach to ask again.
	 */
	public static function broken( array $went, float $until ): ?array {
		if ( array() === $went || ! class_exists( 'AB_MCP_Php_Probe' ) ) {
			return null;
		}
		return self::breaks(
			static fn( bool $stop ): array => array_filter( (array) ( AB_MCP_Php_Probe::run( $went, $stop, array( 'until' => $until ) )['targets'] ?? array() ), 'is_array' ),
			static fn(): bool => $until - microtime( true ) > self::PAUSE + 1
		);
	}

	/**
	 * The rule of broken(): a fatal error whose answer names its file counts at
	 * once. Any other error, a status from 500 on or the error page of WordPress
	 * without a file (a proxy, PHP that starts anew, the database gone for a
	 * moment), counts only where the same page ends in one again after PAUSE; a
	 * file the error log names is no more than that, as the line may be of
	 * another request. No 503, which is the page of an update of WordPress; no
	 * refusal, no page of a firewall or a cache, no answer.
	 *
	 * @param callable $ask Asks the pages: the rows; with true it stops at the first fatal error.
	 * @param callable $may Whether the time reaches to ask again.
	 * @return array[]|null See broken().
	 */
	private static function breaks( callable $ask, callable $may ): ?array {
		$fatal = static fn( array $row ): bool => 'fatal' === ( $row['result'] ?? null );
		$ends  = static fn( array $row ): bool => $fatal( $row ) || ( (int) ( $row['http_status'] ?? 0 ) >= 500 && 503 !== (int) $row['http_status'] );
		$named = static fn( array $row ): bool => $fatal( $row ) && '' !== (string) ( $row['error']['file'] ?? '' ) && empty( $row['logged'] );
		$first = array_filter( $ask( true ), $ends );
		$sure  = array_filter( $first, $named );
		if ( array() === $first || array() !== $sure ) {
			return array_values( $sure );
		}
		if ( ! $may() ) {
			return null;
		}
		sleep( self::PAUSE );
		$twice = array_column( $first, 'target' );
		return array_values( array_filter( $ask( false ), static fn( array $row ): bool => $named( $row ) || ( $ends( $row ) && in_array( $row['target'] ?? null, $twice, true ) ) ) );
	}

	/**
	 * Whether a visitor got a page, as the check before the first write kept it.
	 *
	 * @param int|null $before As answer_class().
	 * @return bool
	 */
	private static function answered( $before ) {
		return null !== $before && (int) $before >= 200 && (int) $before < 500;
	}

	/**
	 * What the check of the run finds of one write step (run_verify()): a
	 * step not done by its state; a step of the contents against its target
	 * (the object hashed now, where no later step of the run wrote it
	 * again); a step of a run of the code (Z8b branch 5) by its own check
	 * (finding() of the operations of the code), told by the plan of the run and
	 * never judged as an object (the pre-check of branch 5, V18).
	 *
	 * @param array      $run   The run.
	 * @param array      $one   The step.
	 * @param array      $last  The step that wrote each object last, by kind:ref.
	 * @param array      $ctx   context().
	 * @param float|null $until The end of the budget of the call; null where the step is the first work of the call.
	 * @return array|null The object here (0 for none), and the finding or null; null where
	 *                    the check of a step of the code did not end within $until.
	 */
	private static function written( array $run, array $one, array $last, array $ctx, $until ) {
		if ( 'done' !== $one['state'] ) {
			return array(
				0,
				array(
					'seq'     => (int) $one['seq'],
					'key'     => 'step',
					'class'   => 'wrong',
					'message' => is_array( $one['result'] ) && isset( $one['result']['message'] )
						/* translators: 1: step number, 2: its state, as the tools name it (failed, unclear, …), 3: the message of the step as its journal holds it (one or more whole sentences). */
						? sprintf( __( 'Step %1$d is %2$s. %3$s', 'alphabridge-mcp' ), (int) $one['seq'], $one['state'], $one['result']['message'] )
						/* translators: 1: step number, 2: its state, as the tools name it (failed, unclear, …). */
						: sprintf( __( 'Step %1$d is %2$s: not written.', 'alphabridge-mcp' ), (int) $one['seq'], $one['state'] ),
				),
			);
		}
		// A plan that does not read back is neither a plan of the code nor
		// one of the contents: the step is judged as neither, never taken
		// over (Z8b branch 5, the decision of the lead of 13.11. on 1a-2).
		if ( ! is_array( $run['plan'] ) ) {
			/* translators: %d: step number. */
			return array( 0, array( 'seq' => $one['seq'], 'key' => 'plan', 'class' => 'wrong', 'message' => sprintf( __( 'The plan of this run does not read back, so step %d is judged neither as a step of the code nor as an object, and nothing of it counts as taken over. Check the site as it is in wp-admin; where the run is still open, abort it (wp_site_push action=abort).', 'alphabridge-mcp' ), $one['seq'] ) ) );
		}
		$unit = self::code_item( $run['plan'], $one['seq'] );
		if ( null !== $unit ) {
			$found = is_wp_error( $unit ) ? $unit->get_error_message() : ( is_string( $unit ) ? $unit : call_user_func( array( self::$code, 'finding' ), $one, $unit, $until ) );
			return false === $found ? null : array( 0, null === $found ? null : array( 'seq' => $one['seq'], 'key' => 'code', 'class' => 'wrong', 'message' => $found ) );
		}
		$target  = isset( $one['parts']['object']['target'] ) ? (string) $one['parts']['object']['target'] : '';
		$w       = self::writer_of( (array) $one['parts'] );
		$live_id = isset( $one['result']['live_ref'] ) ? self::live_of( $w, $one['result']['live_ref'] ) : 0;
		if ( 'remove' === ( $one['parts']['object']['op'] ?? '' ) ) {
			return self::out_seen( $one, $w, $live_id );
		}
		$later   = ( $last[ ( $one['parts']['object']['kind'] ?? 'post' ) . ':' . (string) $live_id ] ?? (int) $one['seq'] ) !== (int) $one['seq'];
		$hash    = self::is_ref( $live_id ) && null !== $w && ! $later ? $w::live_hash( $live_id, $ctx['source'] ) : null;
		if ( $later || ( null !== $hash && hash_equals( $target, $hash ) ) || AB_MCP_Sync_Out::without( (array) $one['parts'], $live_id, (int) ( $run['run_id'] ?? 0 ) ) ) {
			return array( $live_id, null );
		}
		return array(
			$live_id,
			array(
				'seq'     => (int) $one['seq'],
				'key'     => 'hash',
				'class'   => 'wrong',
				/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site, 3: step number. */
				'message' => sprintf( __( 'The %1$s %2$s no longer hashes to the target of step %3$d (changed since it was written, or not readable whole).', 'alphabridge-mcp' ), $one['parts']['object']['kind'] ?? 'post', $live_id, (int) $one['seq'] ),
			),
		);
	}

	/**
	 * The check of the run for a step remove (written(), Z8b limit 10): the
	 * object it took out is still gone; there again, or not readable, it is
	 * a finding.
	 *
	 * @param array           $one     The step.
	 * @param string|null     $w       The writer of its kind.
	 * @param int|string|null $live_id The object here.
	 * @return array{0:int,1:array|null}
	 */
	private static function out_seen( array $one, $w, $live_id ) {
		if ( null !== $w && self::is_ref( $live_id ) && null === $w::current( $live_id ) ) {
			return array( 0, null );
		}
		return array(
			0,
			array(
				'seq'     => (int) $one['seq'],
				'key'     => 'out',
				'class'   => 'wrong',
				/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site, 3: step number. */
				'message' => sprintf( __( 'The %1$s %2$s, which step %3$d took out, is there again or cannot be read. Check it in wp-admin.', 'alphabridge-mcp' ), $one['parts']['object']['kind'] ?? 'post', (string) $live_id, (int) $one['seq'] ),
			),
		);
	}

	/**
	 * A step of the way back (decision 23): one write step of the run (or of
	 * the closed run a run of the type revert names) taken back part by part,
	 * under the lock of the call (next()), on the run as the call read it
	 * under that lock (fresh()).
	 *
	 * @param array $run  Run.
	 * @param array $step Step.
	 * @param array $ctx  context().
	 * @return array|WP_Error
	 */
	private static function run_revert( array $run, array $step, array $ctx ) {
		// A step of the way back of a run of the code (Z22): its one entrance
		// (AB_MCP_Sync_Revert::code()), as a step of the code goes through
		// run_write(); it takes no takeover lock (AB_MCP_Sync_Guard).
		$code = AB_MCP_Sync_Revert::code( 'revert', $run, $step );
		if ( null !== $code ) {
			return $code;
		}
		try {
			return self::revert_boundary( $run, $step, $ctx );
		} finally {
			AB_MCP_Sync_Guard::end( (int) $run['run_id'], (int) $step['seq'] );
		}
	}

	/**
	 * Why a step of the way back is closed as skipped before it begins
	 * (revert_boundary()): no writer of this installation writes its kind
	 * (planned while its writer was there; Z4). Its kind and subtype stand
	 * beside it (unwritten), so it does not count as taken back.
	 *
	 * @param array $journal Journal of the step that wrote.
	 * @return array{message:string,unwritten:array}|null The result of the step, null where it goes back.
	 */
	private static function skipped_of( array $journal ) {
		$none = self::unwritten( $journal );
		if ( null !== $none ) {
			/* translators: %s: kind of the object, as the tools name it (post, term, …). */
			return array( 'message' => sprintf( __( 'No step of this version writes the kind %s; nothing is put back.', 'alphabridge-mcp' ), $none['kind'] ), 'unwritten' => $none );
		}
		return null;
	}

	/**
	 * The step of the way back of a run of the contents (run_revert()). The
	 * step it takes back, and the run that wrote it, come from the one reader
	 * of the way back (AB_MCP_Sync_Run::wrote(); belege/z5r-leser-zettel.md,
	 * S6): what does not read back there ends the step failed with the
	 * sentence of the reader, nothing put back, and the run goes on (the
	 * steering 16.11. 21:43, F2 B); an error of the database is the answer,
	 * the step stays planned.
	 *
	 * @param array $run  Run.
	 * @param array $step Step.
	 * @param array $ctx  context().
	 * @return array|WP_Error
	 */
	private static function revert_boundary( array $run, array $step, array $ctx ) {
		$run_id  = (int) $run['run_id'];
		$seq     = (int) $step['seq'];
		$took    = AB_MCP_Sync_Run::wrote( $run, $step );
		$forward = is_wp_error( $took ) ? $took : $took['record'];
		if ( ! is_array( $forward ) || ! isset( $forward['parts']['object'] ) ) {
			return is_wp_error( $took ) && ! in_array( $took->get_error_code(), array( 'ab_mcp_sync_run_unread', 'ab_mcp_sync_revert_unread' ), true ) ? $took : self::fail_step( $run_id, $seq, 'planned', is_wp_error( $took ) ? $took->get_error_message() : __( 'The step of the way back names no written step with a journal; nothing is put back.', 'alphabridge-mcp' ) );
		}
		$forward        = self::as_left( $forward );
		$took['record'] = $forward;
		$journal        = $forward['parts'];
		$object         = $journal['object'];
		// A step no writer of this installation writes (skipped_of()): closed
		// from planned as skipped, before begun and before the branch create,
		// nothing read or written, its kind and subtype marked in its result,
		// so taken_back() of the way back does not count it and a way back
		// with the writer plans it again (Z4).
		// So is one of a post a later run laid into the trash (AB_MCP_Sync_Out::later()).
		$pair_id = isset( $object['pair_id'] ) ? (int) $object['pair_id'] : ( null !== $forward['pair_id'] ? (int) $forward['pair_id'] : null );
		$skip    = self::skipped_of( $journal ) ?? AB_MCP_Sync_Out::later( $journal, $pair_id, (int) $took['run'] );
		if ( is_wp_error( $skip ) ) {
			return $skip;
		}
		if ( null !== $skip ) {
			$closed = AB_MCP_Sync_Run::update_step( $run_id, $seq, array( 'state' => 'skipped', 'result' => $skip ), 'planned' );
			if ( is_wp_error( $closed ) ) {
				return $closed;
			}
			AB_MCP_Sync_Run::touch( $run_id );
			return array( 'next' => $skip['message'] . ' The run goes on with the next step (action=next).' );
		}
		$live_id = isset( $object['live_ref'] ) ? self::live_of( self::writer_of( $journal ), $object['live_ref'] ) : 0;
		$begun   = AB_MCP_Sync_Run::update_step( $run_id, $seq, array( 'state' => 'begun' ), 'planned' );
		if ( is_wp_error( $begun ) ) {
			return $begun;
		}
		AB_MCP_Sync_Run::touch( $run_id );
		// A step without a backup wrote nothing (it failed before the backup):
		// there is nothing to take back; the plan leaves such a step out (B9).
		if ( ! is_array( $journal['backup'] ) ) {
			/* translators: %d: step number. */
			return self::fail_step( $run_id, $seq, 'begun', sprintf( __( 'Step %d wrote nothing (its journal holds no backup); there is nothing to take back for it.', 'alphabridge-mcp' ), (int) $forward['seq'] ) );
		}
		// A new object (decision 23, finding R5-4: by the operation of the
		// step, never by the shape of its backup): a rest, or taken out where
		// the preview named it (revert_new()); one taken out, laid in (revert_out()).
		if ( in_array( $object['op'], array( 'create', 'remove' ), true ) ) {
			return 'create' === $object['op'] ? self::revert_new( $run_id, $step, $took, $live_id, $pair_id, $ctx ) : self::revert_out( $run_id, $step, $took, $live_id, $ctx );
		}
		if ( ! self::is_ref( $live_id ) ) {
			return self::fail_step( $run_id, $seq, 'begun', __( 'The journal names no object on this site; nothing is put back.', 'alphabridge-mcp' ) );
		}
		$w      = self::writer_of( $journal );
		$covers = $w::guard_of( $live_id, $w::subtype_of( $object ) );
		$guard  = AB_MCP_Sync_Guard::begin( $run_id, $seq, $covers['posts'], $covers['taxonomies'], isset( $covers['options'] ) ? $covers['options'] : array(), $covers['terms'] );
		if ( is_wp_error( $guard ) ) {
			return self::fail_step( $run_id, $seq, 'begun', $guard->get_error_message() );
		}
		$backup = AB_MCP_Sync_Backup::get( $took['run'], $journal['backup'] );
		if ( is_wp_error( $backup ) ) {
			return self::fail_step( $run_id, $seq, 'begun', $backup->get_error_message() );
		}
		// A journal of an earlier build of this branch, without the record
		// whether the object deviated within its step: fail closed, every part
		// of it that is not as the backup is left (decide()).
		if ( ! array_key_exists( 'deviated', $object ) ) {
			foreach ( $journal['parts'] as $k => $part ) {
				$journal['parts'][ $k ]['deviated'] = 'earlier_build';
			}
		} elseif ( empty( $object['deviated'] ) && self::marked_foreign( $journal ) ) {
			// A part the journal marks as changed by another hand within the
			// step, where the step ended before it marked the object (its
			// request ended): the object deviated all the same (Codex round 8).
			foreach ( $journal['parts'] as $k => $part ) {
				$journal['parts'][ $k ]['deviated'] = 'foreign_mark';
			}
		}
		// The parts, each decided right before its turn on the state read then
		// against the backup and what the run owns (put_back(), decide(): the
		// one place of the rule; decision 23), the row first, then every part
		// read again. A part of an object that deviated, and a part never read
		// back (an interrupted step), is left with its value before.
		// A post is asked first whether the page above it lies in the trash
		// and whether it is the front page now, one the step laid there
		// whether it may come out as it was, and the setting of the front
		// page whether its page is published (AB_MCP_Sync_Out::back()), a menu
		// whether the one that gets a position back has its items again
		// (before_place()): where not, it stays whole and its way back stays open.
		$held = AB_MCP_Sync_Out::before_place( $run_id, $took, $live_id, $backup ) ?? AB_MCP_Sync_Out::back( $journal, $live_id, $backup );
		if ( is_string( $held ) ) {
			return self::fail_step( $run_id, $seq, 'begun', $held, null, true );
		}
		$back     = static fn() => self::put_back( $journal, $live_id, $backup, array( 'run_id' => $run_id, 'seq' => $seq, 'wrote' => (int) $took['run'], 'resumed' => ! empty( $step['parts']['resumed'] ) ) );
		$put      = $held ?? ( isset( $object['times'] ) ? $w::address_back( $live_id, $backup, $object['times'], $back ) : $back() );
		$outcomes = array();
		foreach ( $journal['parts'] as $i => $part ) {
			$outcomes[] = array( 'part' => $part['part'] ) + $put['parts'][ $i ];
		}
		$all_back = $put['all_back'];
		$state    = empty( $object['trash'] ) ? null : ( $put['parts'][0]['state'] ?? null );
		$again    = ! empty( $step['parts']['resumed'] );
		$untrash  = 'restored' === $state || ( 'unchanged' === $state && ( $again || ! empty( $object['left'] ) ) ) || ( 'unclear' === $state && 'trash' !== ( AB_MCP_Sync_Rows::post( (int) $live_id )['post_status'] ?? 'trash' ) );
		if ( $untrash ) {
			// Out of the trash by this step, also where its row then reads other
			// than the backup: what belongs to it beside its row.
			$all_back = AB_MCP_Sync_Out::returned( $object, $live_id, $ctx['source'], $backup ) && $all_back;
		}
		$laid = AB_MCP_Sync_Out::TRASHED === ( $object['back'] ?? null ) && in_array( array_column( $outcomes, 'state', 'part' )['row'] ?? null, $again ? array( 'restored', 'unchanged' ) : array( 'restored' ), true );
		if ( $laid ) {
			// Into the trash again, from where the step brought it back.
			$all_back = AB_MCP_Sync_Out::laid_again( $live_id, (array) $object['notes'] ) && $all_back;
		}
		self::emptied( $w, $live_id, $journal );
		// The pair: back to its snapshot where everything went back; unclear otherwise.
		$pair_note = '';
		$said      = null;
		$extra     = array();
		$made      = self::made_in( $w, $journal, $live_id );
		if ( null !== $pair_id && array() !== $made ) {
			// A part of the unit the run made stays (a widget instance; decision
			// 23, finding R7-2): the way back does not put this pair back to its
			// snapshot; the whole unit is a rest, its bases of before and its
			// mapping of the run (base_extra) kept until a confirmed alignment
			// (wp_site_pairs) replaces them.
			$pair = AB_MCP_Sync_Pairs::get( $pair_id );
			$set  = is_array( $pair ) && 'residual' !== $pair['state'] ? AB_MCP_Sync_Pairs::set_state( $pair_id, 'residual', AB_MCP_Sync_Pairs::snapshot_hash( AB_MCP_Sync_Pairs::snapshot( $pair_id ) ) ) : $pair;
			$all_back  = false;
			/* translators: %s: what the run made in the unit, by name, separated by commas (widget instances such as text-3). */
			$pair_note = ' ' . sprintf( __( 'The run made %s in this unit, which the way back does not remove: the unit stays as a rest, its pair residual.', 'alphabridge-mcp' ), implode( ', ', $made ) );
			if ( is_wp_error( $set ) ) {
				// Checked as every save (C1).
				$pair_note .= ' ' . self::unit_rest_failed( $set );
			}
		} elseif ( null !== $pair_id ) {
			list( $all_back, $pair_note, $said, $extra ) = self::pair_back( $pair_id, $forward + array( 'run_id' => (int) $took['run'] ), $all_back, (string) $object['kind'], $live_id );
		}
		$result = array(
			'message'  => ( $said ?? ( $all_back
				/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site. */
				? sprintf( __( 'The %1$s %2$s went back to its state before the run: every part the run wrote was still its own and was put back, and every part reads as the backup after that; the pair has its bases of before.', 'alphabridge-mcp' ), $object['kind'], $live_id )
				/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site. */
				: sprintf( __( 'The %1$s %2$s went back only in part: the object deviated within its step and is left whole, or a part was changed since the run wrote it, was never read back, or needs a check, and is left as it is, or reads other than the backup after the parts went back (see parts; a part left names its value before); the pair is unclear until a person confirms a new alignment (wp_site_pairs).', 'alphabridge-mcp' ), $object['kind'], $live_id ) ) ) . $pair_note,
			'live_ref' => (string) $live_id,
			'parts'    => $outcomes,
		) + $extra + ( $untrash || $laid ? array( 'untrashed' => true ) : array() );
		if ( ! $all_back ) {
			// Why it stays, for the line of the Undo (AB_MCP_Sync_Revert::admit()):
			// put_back() says it; where every part went back, its pair or what
			// the run made in it holds it. Of a part a request that ended
			// left half back nobody says that a person changed it.
			$result['stays'] = array() !== $made || $again ? 'failed' : ( $put['stays'] ?? 'failed' );
		}
		if ( array() !== $made ) {
			$result['rest'] = self::rest( array( 'kind' => $object['kind'], 'staging_ref' => $object['staging_ref'] ), $live_id ) + array( 'made' => $made );
		}
		// The files the run laid stay (decision 26: nothing is deleted, not
		// even a file of its own), named with their paths.
		$result = self::with_files( $result, $journal, $w );
		$ended  = self::end_step( $run_id, $seq, array( 'state' => $all_back ? 'done' : 'unclear', 'result' => $result, 'pair_id' => $pair_id ) );
		$back   = array_column( array_filter( $outcomes, static fn( array $part ): bool => 'restored' === $part['state'] ), 'part' );
		self::pages_end( $w, array_filter( self::shared_parts( $journal ), static fn( array $part ): bool => in_array( $part['part'], $back, true ) ) );
		return is_wp_error( $ended ) ? $ended : array( 'next' => $result['message'] );
	}

	/**
	 * The step of the way back of a step that made a new object
	 * (revert_boundary()). The object stays as a rest, its pair residual
	 * (decision 23), unless the preview named it with will «out where
	 * unchanged» (out in the entry of this step, which the token binds:
	 * AB_MCP_Sync_Revert::one()) and the writer of its kind takes a new
	 * object out (take_out(), the seam of Z8b limit 15): then it is gone,
	 * what it held is in the backup of this step, and its pair is discarded,
	 * as before the run. With will «trash where unchanged» (trash in the
	 * entry; a new post or page, T2-P4) the writer of
	 * posts lays it into the trash of this site on the same way (out_of(),
	 * trash_out()): its row stays there, restorable, and its pair is
	 * discarded as well. A writer without the method leaves the rest as
	 * before (decision 23 for every other kind); an object changed since its
	 * step, or one its writer does not take out, stays with the reason. Only
	 * a page that is the front page or the page of posts now, and held by
	 * nothing else, is no rest: nothing is written, and its way back stays
	 * open (AB_MCP_Sync_Out::stays_home()); so is an object as its step left
	 * it that this site still uses (still_used()), also a page above such a
	 * one, which goes with it; a position of such a menu goes back all the
	 * same (shared_first()). So is a new menu item whose menu does not have
	 * back yet what the run took out of it, and a new menu that keeps its
	 * position for the same reason (AB_MCP_Sync_Out::before_new()). The
	 * files the run laid stay (decision 26), and the fields of a shared row
	 * the step set for the object go back where still its own, either way.
	 *
	 * @param int             $run_id  The run of the way back.
	 * @param array           $step    This step: its entry in parts (forward_run, forward_seq, out).
	 * @param array           $took    AB_MCP_Sync_Run::wrote() of this step.
	 * @param int|string|null $live_id The object here.
	 * @param int|null        $pair_id Its pair.
	 * @param array           $ctx     context().
	 * @return array|WP_Error
	 */
	private static function revert_new( $run_id, array $step, array $took, $live_id, $pair_id, array $ctx ) {
		$seq     = (int) $step['seq'];
		$journal = $took['record']['parts'];
		$object  = $journal['object'];
		if ( ! self::is_ref( $live_id ) ) {
			/* translators: %d: step number. */
			return self::fail_step( $run_id, $seq, 'begun', sprintf( __( 'Step %d made no object (its row was not written); there is nothing to take back for it.', 'alphabridge-mcp' ), (int) $took['record']['seq'] ) );
		}
		$waits = AB_MCP_Sync_Out::before_new( $run_id, $took, $live_id );
		if ( null !== $waits ) {
			// What its menu had before the run is not back: it stays, and its way back open.
			return self::fail_step( $run_id, $seq, 'begun', $waits, null, true );
		}
		$made_by = self::writer_of( $journal );
		$out     = self::out_of( $run_id, $step, $took, $live_id, $made_by, $ctx['source'] );
		if ( AB_MCP_Sync_Out::in_place() === $out ) {
			// Nothing else holds it: its way back stays open until another page has its place.
			return self::fail_step( $run_id, $seq, 'begun', AB_MCP_Sync_Out::stays_home(), null, true );
		}
		if ( is_string( $out ) && self::still_used( $step, $took, $live_id, $made_by, $ctx['source'] ) ) {
			// As its step left it, and only its use here holds it: open until nothing uses it.
			$for = self::stays_for( $step, $object, $live_id, $made_by, $out );
			self::shared_first( $run_id, $seq, $took, $live_id, $made_by, $ctx['source'] );
			return self::fail_step( $run_id, $seq, 'begun', in_array( $for, array( 'copy', 'plugin' ), true ) ? $out : $out . ' ' . AB_MCP_Sync_Out::stays_used(), null, true, null, $for, self::stays_at( $for, $step, $live_id, $made_by, $out ) );
		}
		$unclear = is_array( $out ) && isset( $out['unclear'] );
		$state   = $unclear ? 'unclear' : 'done';
		$failed  = '';
		if ( is_array( $out ) && ! $unclear ) {
			// Out: its pair discarded, as before the run, the discard checked
			// as every save of a pair (C1); the answer says it is discarded
			// only once it is (Codex on F6/F7, 14).
			$gone   = self::pair_out( $pair_id, $took, $live_id );
			$result = array(
				// Of one made in the place of a deleted one its pair is not discarded: it is that of before.
				'message'  => self::new_said( $object, $live_id, $out, ! is_wp_error( $gone ) && ! isset( $object['back'] ) ),
				'live_ref' => (string) $live_id,
				'backup'   => $out['backup'],
				'parts'    => array(),
			) + array_intersect_key( $out, array( 'trash' => true ) );
			if ( isset( $object['builder'] ) && ! empty( $out['trash'] ) ) {
				self::emptied( $made_by, $live_id, $journal );
			}
			if ( is_wp_error( $gone ) ) {
				$state  = 'unclear';
				/* translators: %s: the error of the object pairs (one or more whole sentences). */
				$failed = ' ' . sprintf( __( 'Its pair could not be discarded: discard it by hand (wp_site_pairs action=discard) before another run (%s)', 'alphabridge-mcp' ), $gone->get_error_message() );
			}
		} else {
			$result = array(
				'message'  => self::new_said( $object, $live_id, $out ),
				'live_ref' => (string) $live_id,
				'rest'     => self::rest( array( 'kind' => $object['kind'], 'staging_ref' => $object['staging_ref'] ), $live_id ),
				'parts'    => array(),
			) + ( $unclear && array() !== $out['backup'] ? array( 'backup' => $out['backup'] ) : array() );
			// The pair residual, its save checked as every save (the lead after
			// Codex round 1 of branch 11, as C1): a pair that did not become a
			// rest stays active, and a later run could make the object again.
			$kept = true;
			if ( null !== $pair_id && ( ! isset( $object['back'] ) || self::pair_names( AB_MCP_Sync_Pairs::get( $pair_id ), $live_id ) ) ) {
				$pair = AB_MCP_Sync_Pairs::get( $pair_id );
				$kept = is_array( $pair ) && 'residual' !== $pair['state'] ? AB_MCP_Sync_Pairs::set_state( $pair_id, 'residual', AB_MCP_Sync_Pairs::snapshot_hash( AB_MCP_Sync_Pairs::snapshot( $pair_id ) ) ) : $pair;
			}
			if ( is_wp_error( $kept ) ) {
				$state  = 'unclear';
				$failed = ' ' . self::unit_rest_failed( $kept );
			}
		}
		if ( null !== $made_by ) {
			// The files the run laid stay as well (decision 26), named.
			$result = self::with_files( $result, $journal, $made_by );
			// The fields of a shared row the step set for its new object (a
			// position of a new menu; decision 23, «setzt … die Positionen
			// zurück»): put back where they are still the step's own.
			// Gone, its writer put them back first (take_out()).
			$shared = is_array( $out ) && ! $unclear ? null : self::shared_back( $run_id, $seq, $journal, $live_id, $took['run'] );
			if ( null !== $shared ) {
				$result['parts'] = $shared['parts'];
				if ( ! $shared['all_back'] ) {
					$result['message'] .= ' ' . __( 'A field of a row it shares with other objects (a position of a menu) did not go back whole: see parts.', 'alphabridge-mcp' );
				}
			}
		}
		$result['message'] .= $failed;
		$ended              = self::end_step( $run_id, $seq, array( 'state' => $state, 'result' => $result, 'pair_id' => $pair_id ) );
		return is_wp_error( $ended ) ? $ended : array( 'next' => $result['message'] );
	}

	/**
	 * Whether a new object its writer did not take out (revert_new()) is still
	 * as its step left it, so that only what this site does with it holds it: a
	 * later way back may take it out. Asked of the object and of each part of
	 * the journal, as the hash of the object takes the addresses of the two
	 * sites for one; of a post or page its writer says it
	 * (AB_MCP_Sync_Post_Writer::used()). Never one with meta the comparison
	 * does not see, or with posts beside it (out_refused()).
	 *
	 * @param array      $step    This step: its entry in parts (out or trash).
	 * @param array      $took    AB_MCP_Sync_Run::wrote() of the step that made it.
	 * @param int|string $live_id The object here.
	 * @param string     $w       The writer of its kind.
	 * @param array      $source  AB_MCP_Sync_Inventory::source() (context()).
	 * @return bool
	 */
	private static function still_used( array $step, array $took, $live_id, $w, array $source ) {
		$journal = $took['record']['parts'];
		$object  = $journal['object'];
		$hash    = $w::live_hash( $live_id, AB_MCP_Sync_Acf::source( $source, $object ) );
		$now     = $w::current( $live_id );
		if ( ! is_string( $hash ) || ! is_array( $now ) || ! hash_equals( (string) ( $object['target'] ?? '' ), $hash ) ) {
			return false;
		}
		foreach ( (array) $journal['parts'] as $part ) {
			if ( ! is_string( $part['post'] ?? null ) || ! hash_equals( $part['post'], (string) $w::part_hash( $now, (string) $part['part'] ) ) ) {
				return false;
			}
		}
		return ! empty( $step['parts']['trash'] )
			? AB_MCP_Sync_Post_Writer::used( $live_id )
			: null === self::out_refused( $live_id, $w, $journal, $w::guard_of( $live_id, $w::subtype_of( $object ) ) );
	}

	/**
	 * Why a new object whose way back stays open (still_used()) is still here,
	 * for the person: used, this site uses it; copy, its staging copy did
	 * not say it has it; plugin, another plugin keeps it (the three
	 * AB_MCP_Sync_Attachment_Writer::stays_for()); '' for a reason of its
	 * own, such as a right this account lacks.
	 *
	 * @param array      $step    This step: its entry in parts (out or trash).
	 * @param array      $object  The object of the journal.
	 * @param int|string $live_id The object here.
	 * @param string     $w       The writer of its kind.
	 * @param string     $said    Why it stays, as out_of() answered.
	 * @return string
	 */
	private static function stays_for( array $step, array $object, $live_id, $w, $said ) {
		if ( empty( $step['parts']['trash'] ) && self::seam( $w, 'stays_for' ) ) {
			return $w::stays_for( $said );
		}
		$kind = (string) $object['kind'];
		$sub  = $w::subtype_of( $object );
		$held = AB_MCP_Sync_Out::structure( $kind, $sub ) ? AB_MCP_Sync_Out::holds( $kind, $sub, (int) $live_id ) : null;
		return in_array( $held['key'] ?? '', array( 'unread', 'right', 'default', 'language' ), true ) ? '' : 'used';
	}

	/**
	 * What uses a new object that is still here for that (stays_for()): of a
	 * post or page what hangs on it (AB_MCP_Sync_Post_Writer::used()), of a
	 * file as its writer says it (AB_MCP_Sync_Attachment_Writer::stays_at()),
	 * of any other kind as the sentence of its writer names it
	 * (AB_MCP_Sync_Out::named_in()).
	 *
	 * @param string     $for     What it waits for (stays_for()).
	 * @param array      $step    This step: its entry in parts (out or trash).
	 * @param int|string $live_id The object here.
	 * @param string     $w       The writer of its kind.
	 * @param string     $said    Why it stays, as out_of() answered.
	 * @return array{state:string,places:array[]}|array{} None where nothing names it.
	 */
	private static function stays_at( $for, array $step, $live_id, $w, $said ) {
		if ( 'used' !== $for ) {
			return array();
		}
		if ( empty( $step['parts']['trash'] ) && self::seam( $w, 'stays_at' ) ) {
			return $w::stays_at( $said );
		}
		$on     = empty( $step['parts']['trash'] ) ? null : AB_MCP_Sync_Rows::hanging( (int) $live_id );
		$places = AB_MCP_Sync_Out::named_in( null === $on ? $said : '(' . implode( ', ', preg_filter( '/^/', 'post ', array_merge( $on['items'], $on['navigations'], $on['under'] ) ) ) . ')' );
		return array() === $places ? array() : array(
			'state'  => 'used',
			'places' => $places,
		);
	}

	/**
	 * The fields of a shared row go back at once where the new object they
	 * were set for stays for its use here (revert_new(); the position of a new
	 * menu, shared_back()): visitors see what stood there before. What went
	 * back is no part of the step that made the object any more, and the target
	 * of that step is the object as it is now, else the next way back would
	 * take it for changed since. Where that does not read or is not saved, the
	 * next one leaves the object as a rest.
	 *
	 * @param int        $run_id  The run of the way back.
	 * @param int        $seq     Its step.
	 * @param array      $took    AB_MCP_Sync_Run::wrote() of the step that made it.
	 * @param int|string $live_id The object here.
	 * @param string     $w       The writer of its kind.
	 * @param array      $source  AB_MCP_Sync_Inventory::source() (context()).
	 */
	private static function shared_first( $run_id, $seq, array $took, $live_id, $w, array $source ) {
		$journal = $took['record']['parts'];
		$shared  = self::shared_back( $run_id, $seq, $journal, $live_id, $took['run'] );
		$back    = array_column( array_filter( $shared['parts'] ?? array(), static fn( array $part ): bool => 'restored' === $part['state'] ), 'part' );
		$hash    = array() === $back ? null : $w::live_hash( $live_id, AB_MCP_Sync_Acf::source( $source, $journal['object'] ) );
		if ( is_string( $hash ) ) {
			$journal['object']['target'] = $hash;
			$journal['parts']            = array_values( array_filter( $journal['parts'], static fn( array $part ): bool => ! in_array( $part['part'], $back, true ) ) );
			AB_MCP_Sync_Run::update_step( $took['run'], (int) $took['record']['seq'], array( 'parts' => $journal ), (string) $took['record']['state'] );
		}
	}

	/**
	 * What a step of the way back says of a new object (revert_new()), by
	 * what take_out() answered: taken out (backup); its writer did not end
	 * (backup and unclear, the step unclear); not taken out, with why (a
	 * string); or not to be taken out (null: the sentence of decision 23, as
	 * before Z8b limit 15).
	 *
	 * @param array             $object    The object of the journal.
	 * @param int|string        $live_id   The object here.
	 * @param array|string|null $out       What take_out() answered.
	 * @param bool              $discarded Where it is out: whether its pair is discarded.
	 * @return string
	 */
	private static function new_said( array $object, $live_id, $out, $discarded = true ) {
		if ( is_array( $out ) && isset( $out['unclear'] ) ) {
			/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site, 3: what went wrong (one or more whole sentences). */
			return sprintf( __( 'The way back began to take out the %1$s %2$s, which the run made, and did not end: %3$s What its writer kept of it first is in the backup of this step (backup), if anything; its pair is residual. Check the object in wp-admin.', 'alphabridge-mcp' ), $object['kind'], $live_id, $out['unclear'] );
		}
		if ( is_array( $out ) && ! empty( $out['trash'] ) ) {
			return self::trash_said( $object, $live_id, $discarded );
		}
		if ( is_array( $out ) && $discarded && 'attachment' === $object['kind'] ) {
			// Its files are in no backup (AB_MCP_Sync_Attachment_Writer::take_out()).
			/* translators: %s: id of the attachment on this site. */
			return sprintf( __( 'The attachment %s was made by the run and is taken out by the way back with its files: it was as its step left it, and its pair is discarded, as before the run. The backup of this step (backup) holds its entry, not its files: those are on the staging site, and the next run brings them again.', 'alphabridge-mcp' ), $live_id );
		}
		if ( is_array( $out ) ) {
			return $discarded
				/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site. */
				? sprintf( __( 'The %1$s %2$s was made by the run and is taken out by the way back: it was as its step left it, what it held went into the backup of this step (backup) and read back before it was removed, and its pair is discarded, as before the run.', 'alphabridge-mcp' ), $object['kind'], $live_id )
				/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site. */
				: sprintf( __( 'The %1$s %2$s was made by the run and is taken out by the way back: it was as its step left it, and what it held went into the backup of this step (backup) and read back before it was removed.', 'alphabridge-mcp' ), $object['kind'], $live_id );
		}
		if ( is_string( $out ) ) {
			/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site, 3: why (one or more whole sentences). */
			return sprintf( __( 'The %1$s %2$s was made by the run and is not taken out by the way back: %3$s It stays as a rest, its pair residual. Check it in wp-admin and remove it by hand where it should go.', 'alphabridge-mcp' ), $object['kind'], $live_id, $out );
		}
		/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site. */
		return sprintf( __( 'The %1$s %2$s was made by the run and is not removed by the way back (its preview named it a rest, or no writer here takes it out); it stays as a rest, its pair residual. Remove it by hand in wp-admin where it should go.', 'alphabridge-mcp' ), $object['kind'], $live_id );
	}

	/**
	 * What a step of the way back says of a new post or page its writer laid
	 * into the trash of this site (new_said(); T2-P4): it is there, restorable
	 * (WordPress brings it back as a draft), and its pair is discarded where
	 * it is.
	 *
	 * @param array      $object    The object of the journal.
	 * @param int|string $live_id   The object here.
	 * @param bool       $discarded Whether its pair is discarded.
	 * @return string
	 */
	private static function trash_said( array $object, $live_id, $discarded ) {
		return $discarded
			/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site. */
			? sprintf( __( 'The %1$s %2$s was made by the run and is laid into the trash of this site by the way back: it was as its step left it, what it held went into the backup of this step (backup) and read back first, and its pair is discarded, as before the run. Restore it from the trash in wp-admin where it should stay (WordPress brings it back as a draft).', 'alphabridge-mcp' ), $object['kind'], $live_id )
			/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site. */
			: sprintf( __( 'The %1$s %2$s was made by the run and is laid into the trash of this site by the way back: it was as its step left it, and what it held went into the backup of this step (backup) and read back first. Restore it from the trash in wp-admin where it should stay (WordPress brings it back as a draft).', 'alphabridge-mcp' ), $object['kind'], $live_id );
	}

	/**
	 * How the way back takes a new object out where its preview named it so
	 * (revert_new()): with trash in its entry (will «trash where unchanged»,
	 * a new post or page, T2-P4) by trash_out() of its
	 * writer, into the trash of this site; with out (Z8b limit 15) by
	 * take_out(); both on the one way under the lock of the step
	 * (take_out()). Null where the entry names neither or its writer does
	 * not have the method: a rest (decision 23).
	 *
	 * @param int        $run_id  The run of the way back.
	 * @param array      $step    This step: its entry in parts (forward_run, forward_seq, out or trash).
	 * @param array      $took    AB_MCP_Sync_Run::wrote() of this step.
	 * @param int|string $live_id The object here.
	 * @param string     $w       The writer of its kind.
	 * @param array      $source  AB_MCP_Sync_Inventory::source() (context()).
	 * @return array|string|null As take_out() answers; null for a rest.
	 */
	private static function out_of( $run_id, array $step, array $took, $live_id, $w, array $source ) {
		$how = ! empty( $step['parts']['trash'] ) ? 'trash_out' : ( ! empty( $step['parts']['out'] ) ? 'take_out' : null );
		return null !== $how && self::seam( $w, $how ) ? self::take_out( $run_id, $step, $took, $live_id, $w, $source, $how ) : null;
	}

	/**
	 * The highest numbers of a post and of a term on this site right before a
	 * step makes a new object: after them its own stands (made_of()), and what
	 * it left without one (AB_MCP_Sync_Out::scraps()), which the journal names
	 * beside them for a category, tag or menu (its name and address).
	 *
	 * @return array{posts:int,terms:int}|array Empty where they do not read.
	 */
	private static function newest() {
		global $wpdb;
		$row = $wpdb->get_row( "SELECT ( SELECT MAX(ID) FROM {$wpdb->posts} ) AS posts, ( SELECT MAX(term_id) FROM {$wpdb->terms} ) AS terms", ARRAY_A );
		return is_array( $row ) ? array_map( 'intval', $row ) : array();
	}

	/**
	 * The new object of a step whose request ended before it noted its number:
	 * the one of its type made after the step wrote its journal (newest())
	 * whose first part reads as the step was to write it, whoever it belongs to:
	 * a page keeps the person who wrote it on the copy, and that first part
	 * holds its author. 0 where none was made, or the journal does not say
	 * where to look; -1 where there is one of its type since, but none, or more
	 * than one, reads so: whether it is that of the step is not known. A setting
	 * of the theme has no number but its name, which the step had before it
	 * wrote: it was not here then, so one that reads as the step was to write it
	 * is its own, and of any other that is not known. Reads only.
	 *
	 * @param array $step The step.
	 * @return int|string The number, or the name of a setting of the theme.
	 */
	public static function made_of( array $step ) {
		global $wpdb;
		$journal = is_array( $step['parts'] ?? null ) ? $step['parts'] : array();
		$object  = (array) ( $journal['object'] ?? array() );
		$first   = $journal['parts'][0] ?? null;
		$w       = self::writer_of( $journal );
		if ( null === $w || 'create' !== ( $object['op'] ?? null ) || isset( $object['live_ref'] ) || ! is_array( $journal['backup'] ?? null ) || ! is_string( $first['target'] ?? null ) || ! isset( $object['after']['posts'], $object['after']['terms'] ) ) {
			return 0;
		}
		if ( 'theme_mod' === ( $object['kind'] ?? null ) ) {
			$now = $w::current( (string) $object['staging_ref'] );
			$own = is_array( $now ) && hash_equals( $first['target'], (string) $w::part_hash( $now, (string) $first['part'] ) );
			return $own ? (string) $object['staging_ref'] : ( null === $now ? 0 : -1 );
		}
		$type = (string) $w::subtype_of( $object );
		if ( ! in_array( $object['kind'] ?? null, array( 'term', 'menu' ), true ) ) {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE ID > %d AND post_type = %s AND post_status NOT IN ( 'auto-draft', 'trash' ) ORDER BY ID LIMIT 50", (int) $object['after']['posts'], $type ) );
		} else {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE term_id > %d AND taxonomy = %s ORDER BY term_id LIMIT 50", (int) $object['after']['terms'], $type ) );
		}
		$made = array();
		foreach ( (array) $ids as $id ) {
			$now = $w::current( (int) $id );
			if ( is_array( $now ) && hash_equals( $first['target'], (string) $w::part_hash( $now, (string) $first['part'] ) ) ) {
				$made[] = (int) $id;
			}
		}
		return 1 === count( $made ) ? $made[0] : ( array() === (array) $ids ? 0 : -1 );
	}

	/**
	 * The pair a step made of its new object right before its request ended, so
	 * that its number is not in the step: the one of both numbers, that of the
	 * object here and that on the copy, made by this very run. With it the way
	 * back of the step takes the pair out as well, or the next click would take
	 * the object for one deleted here. Reads only.
	 *
	 * @param int   $run_id The run.
	 * @param array $step   The step, with the number of its object where it is known.
	 * @return int|null|WP_Error Null where there is none.
	 */
	public static function pair_of( $run_id, array $step ) {
		$object = (array) ( $step['parts']['object'] ?? array() );
		if ( 'create' !== ( $object['op'] ?? null ) || ! isset( $object['kind'], $object['live_ref'], $object['staging_ref'] ) ) {
			return null;
		}
		$run  = AB_MCP_Sync_Run::get( (int) $run_id );
		$pair = is_array( $run ) ? AB_MCP_Sync_Pairs::find_live( (string) $run['source_id'], (string) $object['kind'], (string) $object['live_ref'] ) : $run;
		if ( ! is_array( $pair ) ) {
			return $pair;
		}
		return 'push' === $pair['base_origin'] && (int) $pair['last_run'] === (int) $run_id && (string) $pair['staging_ref'] === (string) $object['staging_ref'] ? (int) $pair['id'] : null;
	}

	/**
	 * A write step whose request the server ended, and whose run the click of
	 * a person closed (AB_MCP_Sync_Run::close_checked(), click in its result),
	 * with its journal as that request left it, for its way back: a part it
	 * never read back that reads as its target now is the step's own, for the
	 * click was writing that very value there, and the person wants what stood
	 * there before it. A part that reads otherwise stays as decide() leaves it.
	 * A new object found (its number noted at the close, made_of()) counts as
	 * made where its first part still reads as the step wrote it: every other
	 * part of it as it is now, for nothing of it was there before. Of a step
	 * that was taking an object out of this site AB_MCP_Sync_Out::left() says
	 * what of that it did. Any other step, and one whose object deviated within
	 * it, unchanged. Reads only.
	 *
	 * @param array $step The step.
	 * @return array
	 */
	public static function as_left( array $step ) {
		$journal = $step['parts'] ?? null;
		if ( 'unclear' !== $step['state'] || empty( $step['result']['click'] ) || ! is_array( $journal['object'] ?? null ) || ! isset( $journal['object']['live_ref'] ) || ! array_key_exists( 'deviated', $journal['object'] ) || ! empty( $journal['object']['deviated'] ) || self::marked_foreign( $journal ) ) {
			return $step;
		}
		$w    = self::writer_of( $journal );
		$live = null === $w ? null : self::live_of( $w, $journal['object']['live_ref'] );
		$now  = null === $live ? null : $w::current( $live );
		if ( ! is_array( $now ) ) {
			return $step;
		}
		if ( 'remove' === $journal['object']['op'] || ! empty( $journal['object']['trash'] ) ) {
			$left = AB_MCP_Sync_Out::left( (int) $step['run_id'], $journal, $w, $now );
			return ( null === $left ? array() : array( 'parts' => $left ) ) + $step;
		}
		$new = 'create' === $journal['object']['op'];
		foreach ( $journal['parts'] as $i => $part ) {
			$hash = (string) $w::part_hash( $now, (string) $part['part'] );
			$own  = hash_equals( (string) $part['target'], $hash );
			if ( $new && 0 === $i && ! $own ) {
				return $step;
			}
			if ( ! $new && ( null !== $part['post'] || ! $own ) ) {
				continue;
			}
			$journal['parts'][ $i ] = array(
				'post'       => $hash,
				'after'      => $hash,
				'own'        => $own,
				'own_after'  => $own ? $hash : null,
				'own_target' => $own ? $hash : null,
			) + $part;
		}
		if ( $new ) {
			$journal['object']['left'] = true;
			$step['state']             = 'done';
		}
		$step['parts'] = $journal;
		return $step;
	}

	/**
	 * What a step that was taking an object out of this site left of it as the
	 * server ended its request, for the click of the person that goes on past
	 * it (AB_MCP_Put_Live::aligned()), its run closed: one only half out goes
	 * back whole first, as the way back of that step takes it back
	 * (AB_MCP_Sync_Out::left(), put_back()), and the click takes it out anew.
	 * So does a menu of which anything is left, with its items (menu_whole()).
	 * One that is out keeps the number of the run at its pair, as after a step
	 * that ended (ran()). What does not go back stays as it is, and the next
	 * report names it. Where this request ends as well, the next one does what
	 * is left.
	 *
	 * @param array $run  The run, closed as checked.
	 * @param array $step The step.
	 */
	public static function out_anew( array $run, array $step ) {
		$run_id  = (int) $run['run_id'];
		$journal = self::as_left( $step )['parts'] ?? array();
		$object  = (array) ( $journal['object'] ?? array() );
		$w       = self::writer_of( $journal );
		$live_id = null === $w || ! isset( $object['live_ref'] ) ? null : self::live_of( $w, $object['live_ref'] );
		$now     = null === $live_id ? false : $w::current( $live_id );
		if ( 'menu' === ( $object['kind'] ?? null ) && 'remove' === $object['op'] && ! empty( $journal['out'] ) && ( is_array( $now ) || ( null === $now && array() !== AB_MCP_Sync_Rows::there( 'post', array_column( (array) ( $object['with'] ?? array() ), 'live' ) ) ) ) ) {
			self::menu_whole( $run, $step, $journal, $live_id, $w );
			return;
		}
		if ( null === $now || 'trash' === ( $now['row']['post_status'] ?? '' ) ) {
			$pair = isset( $object['pair_id'] ) ? AB_MCP_Sync_Pairs::snapshot( (int) $object['pair_id'] ) : null;
			if ( is_string( $pair ) ) {
				self::ran( $run_id, (int) $object['pair_id'], $pair );
				self::with_ran( $run_id, $object );
			}
			return;
		}
		if ( ! is_array( $now ) || 'remove' === $object['op'] || ( ! empty( $object['trash'] ) && empty( $object['left'] ) ) ) {
			return;
		}
		AB_MCP_Sync_Run::under_lock(
			static function () use ( $run, $run_id, $step, $journal, $object, $w, $live_id ) {
				$ctx    = self::context( $run );
				$backup = AB_MCP_Sync_Backup::get( $run_id, $journal['backup'] );
				$covers = $w::guard_of( $live_id, $w::subtype_of( $object ) );
				$guard  = is_wp_error( $ctx ) || is_wp_error( $backup ) ? null : AB_MCP_Sync_Guard::begin( $run_id, (int) $step['seq'], $covers['posts'], $covers['taxonomies'], isset( $covers['options'] ) ? $covers['options'] : array(), $covers['terms'] );
				try {
					if ( true === $guard && null === AB_MCP_Sync_Out::back( $journal, $live_id, $backup ) ) {
						$back = static fn() => self::put_back( $journal, $live_id, $backup );
						$put  = isset( $object['times'] ) ? $w::address_back( $live_id, $backup, $object['times'], $back ) : $back();
						if ( ! empty( $object['trash'] ) && $put['all_back'] ) {
							AB_MCP_Sync_Out::returned( $object, $live_id, $ctx['source'], $backup );
						}
						self::emptied( $w, $live_id, $journal );
					}
				} finally {
					AB_MCP_Sync_Guard::end( $run_id, (int) $step['seq'] );
				}
			},
			''
		);
	}

	/**
	 * out_anew() of a menu the ended request took apart: what is missing of it, of
	 * its items and its positions laid in again from what its writer kept first,
	 * as its way back does (take_in()). Where that cannot, nothing is written.
	 *
	 * @param array      $run     The run, closed as checked.
	 * @param array      $step    The step.
	 * @param array      $journal Its journal.
	 * @param int|string $live_id The menu here.
	 * @param string     $w       Its writer.
	 */
	private static function menu_whole( array $run, array $step, array $journal, $live_id, $w ) {
		$kept = self::seam( $w, 'take_in' ) ? array_map( static fn( $ref ) => AB_MCP_Sync_Backup::get( (int) $run['run_id'], $ref ), $journal['out'] ) : array();
		if ( array() === $kept || array() !== array_filter( $kept, 'is_wp_error' ) ) {
			return;
		}
		AB_MCP_Sync_Run::under_lock(
			static function () use ( $run, $step, $journal, $live_id, $w, $kept ) {
				$covers = self::with_covered( $w::guard_of( $live_id, $w::subtype_of( $journal['object'] ) ), $journal['object'] );
				$guard  = AB_MCP_Sync_Guard::begin( (int) $run['run_id'], (int) $step['seq'], $covers['posts'], $covers['taxonomies'], $covers['options'] ?? array(), $covers['terms'], false );
				try {
					if ( true === $guard ) {
						$w::take_in( $live_id, $journal, $kept );
					}
				} finally {
					AB_MCP_Sync_Guard::end( (int) $run['run_id'], (int) $step['seq'] );
				}
			},
			''
		);
	}

	/**
	 * The seam «take a new object out» (Z8b limit 15; the steering 14.12.
	 * 08:36: it lies in this plugin, the writers of Pro plug in their kind;
	 * a new post or page goes into the trash on the same
	 * way, by trash_out() of the writer of posts, T2-P4, never by take_out(),
	 * so no subclass inherits a method that takes out). Under the lock of
	 * the step, as the branch update of revert_boundary() takes it, the
	 * backup of the step that made the object
	 * is read and the object checked against the target of that step
	 * (live_hash(), as run_verify() checks a written object): changed since,
	 * or not readable whole, and it stays. Then the writer of its kind is
	 * asked:
	 *
	 *   $w::take_out( $live_id, $journal, $backup, $keep ): true where the
	 *   object is gone and what it held was kept first; a string, why it
	 *   took nothing out (one or more whole sentences); a WP_Error where it
	 *   did not end (something may be gone; its message goes into the answer).
	 *
	 * The writer takes out only what is still as the step left it, checked
	 * again by itself right before it removes (with its own rows besides,
	 * such as the faces of a font family in Pro), and keeps the rows and the
	 * meta first: $keep( $data ) writes them into the backup of this step of
	 * the way back (AB_MCP_Sync_Backup::put(), read back against its hash;
	 * a file of its own per call), notes its reference in the journal of
	 * the step and answers it, or the WP_Error of the store or the journal
	 * (then the writer removes nothing). A true counts only where something
	 * was kept and the object no longer reads (current() null), a string
	 * only where the object still reads; anything else makes the step
	 * unclear. trash_out() (T2-P4) answers by the same contract; its true
	 * counts only where something was kept and the post reads in the trash
	 * of this site, its string only where the post reads outside it
	 * (out_read()).
	 *
	 * $journal['takes'] names the objects the step may take out (their ids
	 * as strings): the object itself, nothing else; of a menu a step remove takes
	 * out its items too (with of the object). Each object goes in its
	 * own step: the plan puts the step of a font family after the steps of
	 * its faces it takes out (AB_MCP_Sync_Push::faces_first(); Codex at the
	 * end of the Free bundle), so that the lock of the family names none of
	 * them any more. The writer takes nothing out besides it (a face of a
	 * family still there): it answers a string then, nothing taken out, as
	 * where a row it would take out holds meta the comparison does not see
	 * (Codex on F6/F7, 2 and 5). The engine asks it only where the lock of
	 * the object (guard_of()) names no post beside it and the object holds
	 * no such meta (out_refused()).
	 *
	 * A writer that takes out an object with data linked to it that its
	 * backup does not hold (comments on a post, the items of a menu that
	 * name it, made since the run) leaves it as a rest and says why: it
	 * answers a string, nothing taken out, as out_refused() does for a post
	 * beside it (Prüfstelle 2 at the end of the Free bundle, 2). trash_out()
	 * of the writer of posts does so (T2-P4): comments, menu items that name
	 * it, posts under it, the front page or the page of posts hold a post in
	 * place (AB_MCP_Sync_Post_Writer::held()).
	 *
	 * The same writer takes out what a step remove of a run takes out (Z8b
	 * limit 10, a font removed on staging; boundary_out()): $journal is the
	 * journal of that step, $backup what the object held when the step read
	 * it under the lock (as the report compared it), and the writer takes
	 * out only what is still so. Its way back lays it in again
	 * (revert_out()):
	 *
	 *   $w::take_in( $live_id, $journal, $kept ): $kept what $keep kept, in
	 *   its order, read back; the writer lays the object in again under its
	 *   own id (and what it kept besides, such as the faces of a font
	 *   family) where its place is empty: true where it is in, a string why
	 *   it laid nothing, a WP_Error where it did not end. The way back counts
	 *   it in only where the object then hashes as before the run. Of a menu it
	 *   lays in what is missing of it and of its items, also where a request
	 *   ended among them, and nothing where something of it is another by now.
	 *
	 * @param int        $run_id  The run of the way back.
	 * @param array      $step    This step: its entry in parts (forward_run, forward_seq, out).
	 * @param array      $took    AB_MCP_Sync_Run::wrote() of this step.
	 * @param int|string $live_id The object here.
	 * @param string     $w       The writer of its kind.
	 * @param array      $source  AB_MCP_Sync_Inventory::source() (context()).
	 * @param string     $how     The method of the writer: take_out, or trash_out (out_of()).
	 * @return array|string backup (the references of what $keep kept) where it is out, with unclear (what went wrong) where it did not end; why it stays.
	 */
	private static function take_out( $run_id, array $step, array $took, $live_id, $w, array $source, $how = 'take_out' ) {
		$seq     = (int) $step['seq'];
		$journal = $took['record']['parts'];
		$object  = $journal['object'];
		$asks    = 'trash_out' === $how ? __( 'Its writer did not end as the way back asks: the object is neither in the trash with what it held kept first, nor left whole outside it.', 'alphabridge-mcp' ) : __( 'Its writer did not end as the way back asks: the object is neither gone with what it held kept first, nor left whole.', 'alphabridge-mcp' );
		if ( ! empty( $step['parts']['resumed'] ) ) {
			// The request that ended had kept what it held, and it is out already.
			$out = self::out_read( $w, $live_id, true, (array) ( $step['parts']['kept'] ?? array() ), $asks, 'trash_out' === $how );
			if ( ! isset( $out['unclear'] ) ) {
				return $out;
			}
		}
		$covers  = $w::guard_of( $live_id, $w::subtype_of( $object ) );
		$guard   = AB_MCP_Sync_Guard::begin( $run_id, $seq, $covers['posts'], $covers['taxonomies'], isset( $covers['options'] ) ? $covers['options'] : array(), $covers['terms'], false );
		$backup  = is_wp_error( $guard ) ? $guard : AB_MCP_Sync_Backup::get( $took['run'], $journal['backup'] );
		if ( is_wp_error( $backup ) ) {
			return $backup->get_error_message();
		}
		// The request that ended was laying it into the trash: compared, and laid there, by the address WordPress noted.
		$now     = 'trash_out' === $how && ! empty( $step['parts']['resumed'] ) ? $w::current( $live_id ) : null;
		$address = is_array( $now ) ? AB_MCP_Sync_Out::address_noted( $live_id, $now['row'] ) : null;
		if ( is_string( $address ) ) {
			$source['address']  = $address;
			$journal['address'] = $address;
		}
		// One a request that ended left half made (as_left()) is no target: its parts were read just now.
		$hash = empty( $object['left'] ) ? $w::live_hash( $live_id, AB_MCP_Sync_Acf::source( $source, $object ) ) : (string) ( $object['target'] ?? '' );
		$hash = false === $address ? null : $hash;
		if ( null === $hash || ! isset( $object['target'] ) || ! hash_equals( (string) $object['target'], $hash ) ) {
			/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site, 3: step number. */
			return sprintf( __( 'The %1$s %2$s no longer hashes to the target of step %3$d (changed since it was written, or not readable whole).', 'alphabridge-mcp' ), $object['kind'], $live_id, (int) $took['record']['seq'] );
		}
		return self::kept_out( $run_id, $seq, $live_id, $w, $journal + array( 'takes' => array( (string) $live_id ) ), $backup, $asks, $covers, is_array( $step['parts'] ) ? $step['parts'] : array(), 'kept', $how );
	}

	/**
	 * The writer of an object asked to take it out (take_out(), the contract
	 * above), for the way back of a new object (take_out()) and for a step
	 * remove of a run (boundary_out(), Z8b limit 10): $keep writes into the
	 * backup of step $seq of run $run_id (step-NNNN-out-N, read back).
	 *
	 * @param int        $run_id  The run of the step.
	 * @param int        $seq     The step.
	 * @param int|string $live_id The object here.
	 * @param string     $w       The writer of its kind.
	 * @param array      $journal The journal the writer is given.
	 * @param array      $backup  The backup the writer is given.
	 * @param string     $asks    Why it is unclear where the writer did not end without an error.
	 * @param array      $covers  guard_of() of the object.
	 * @param array      $parts   The parts of step $seq as stored, to which $key => the references is added.
	 * @param string     $key     out (the journal of a step remove) or kept (the entry of a step of the way back).
	 * @param string     $how     The method of the writer: take_out, or trash_out (out_of(); T2-P4).
	 * @return array|string backup where it is out (with trash true where it is in the trash), with unclear where it did not end; why it stays.
	 */
	private static function kept_out( $run_id, $seq, $live_id, $w, array $journal, array $backup, $asks, array $covers, array $parts, $key, $how = 'take_out' ) {
		$why = self::out_refused( $live_id, $w, $journal, $covers );
		if ( null !== $why ) {
			return $why;
		}
		$kept = 'kept' === $key ? (array) ( $parts['kept'] ?? array() ) : array();
		$keep = static function ( array $data ) use ( $run_id, $seq, &$kept, $parts, $key ) {
			$ref = AB_MCP_Sync_Backup::put( $run_id, sprintf( 'step-%04d-out-%d', $seq, count( $kept ) + 1 ), $data );
			if ( is_wp_error( $ref ) ) {
				return $ref;
			}
			// In the journal of the step before the writer removes anything
			// (Codex on F6/F7, 6): a request that ends after the removal
			// leaves the references for the way back.
			$noted = AB_MCP_Sync_Run::update_step( $run_id, $seq, array( 'parts' => array( $key => array_merge( $kept, array( $ref ) ) ) + $parts ), 'begun' );
			if ( is_wp_error( $noted ) ) {
				return $noted;
			}
			$kept[] = $ref;
			return $ref;
		};
		$done = 'trash_out' === $how ? $w::trash_out( $live_id, $journal, $backup, $keep ) : $w::take_out( $live_id, $journal, $backup, $keep );
		return self::out_read( $w, $live_id, $done, $kept, $asks, 'trash_out' === $how );
	}

	/**
	 * What kept_out() answers once the writer answered, by what the object
	 * reads now (the contract of take_out()): out where something was kept
	 * and the object no longer reads, or, for trash_out() (T2-P4), reads in
	 * the trash of this site (its row stays there: current() is not null;
	 * the answer of wp_trash_post() does not count, only the status read
	 * back), with trash true; the writer's why only where the object still
	 * reads, for trash_out() outside the trash; else not ended.
	 *
	 * @param string           $w       The writer of its kind.
	 * @param int|string       $live_id The object here.
	 * @param mixed            $done    What the writer answered.
	 * @param string[]         $kept    The references of what $keep kept.
	 * @param string           $asks    Why it is unclear where the writer did not end without an error.
	 * @param bool             $trash   Whether the writer was asked to lay it into the trash (trash_out()).
	 * @return array|string
	 */
	private static function out_read( $w, $live_id, $done, array $kept, $asks, $trash ) {
		$now = $w::current( $live_id );
		$in  = is_array( $now ) && isset( $now['row']['post_status'] ) && 'trash' === $now['row']['post_status'];
		if ( true === $done && array() !== $kept && ( $trash ? $in : null === $now ) ) {
			return array( 'backup' => $kept ) + ( $trash ? array( 'trash' => true ) : array() );
		}
		if ( is_string( $done ) && is_array( $now ) && ! ( $trash && $in ) ) {
			return $done;
		}
		return array(
			'backup'  => $kept,
			'unclear' => is_wp_error( $done ) ? $done->get_error_message() : $asks,
		);
	}

	/**
	 * Why the writer of an object is not asked to take it out (kept_out()),
	 * or null: the lock of the object (guard_of()) names a post beside the
	 * objects the step may take out ($journal['takes']: its writer would
	 * take it with it, a face of a family still there; Codex on F6/F7, 2,
	 * and at the end of the Free bundle), or the object holds meta the
	 * comparison does not see (a
	 * row whose name this site counts as a credential, left out of the
	 * canonical form and of its hash: a change of it since would go
	 * unseen; Codex on F6/F7, 5). The meta WordPress keeps by itself (the
	 * edit lock and the like) is not read by current() and goes with the
	 * object.
	 *
	 * @param int|string $live_id The object here.
	 * @param string     $w       The writer of its kind.
	 * @param array      $journal The journal the writer is given, with takes.
	 * @param array      $covers  guard_of() of the object.
	 * @return string|null
	 */
	private static function out_refused( $live_id, $w, array $journal, array $covers ) {
		$takes  = array_merge( array( (string) $live_id ), array_map( 'strval', isset( $journal['takes'] ) && is_array( $journal['takes'] ) ? $journal['takes'] : array() ) );
		$beside = array_diff( array_map( 'strval', array_keys( isset( $covers['posts'] ) && is_array( $covers['posts'] ) ? $covers['posts'] : array() ) ), $takes );
		if ( array() !== $beside ) {
			/* translators: %s: the ids of the posts, separated by commas. */
			return sprintf( __( 'Taking it out would take the posts %s out with it, which were not chosen one by one for this.', 'alphabridge-mcp' ), implode( ', ', $beside ) );
		}
		require_once __DIR__ . '/class-sync-credentials.php';
		$now = $w::current( $live_id );
		foreach ( is_array( $now ) && isset( $now['meta'] ) && is_array( $now['meta'] ) ? $now['meta'] : array() as $row ) {
			if ( is_array( $row ) && isset( $row['key'] ) && AB_MCP_Sync_Credentials::names_credential( (string) $row['key'], AB_MCP_Redactor::extra_keys() ) ) {
				return __( 'It holds meta the comparison does not see (a name this site counts as a credential), and nothing is taken out that the comparison could not check.', 'alphabridge-mcp' );
			}
		}
		return null;
	}

	/**
	 * Whether a pair names an object of this site: of a deleted one made anew only
	 * once the step moved it on (pair_for_new()). Yes also where it does not read,
	 * so that whoever writes it next says so.
	 *
	 * @param array|WP_Error|null $pair    AB_MCP_Sync_Pairs::get().
	 * @param int|string          $live_id The object.
	 * @return bool
	 */
	private static function pair_names( $pair, $live_id ) {
		return is_array( $pair ) ? (string) $live_id === (string) $pair['live_ref'] : null !== $pair;
	}

	/**
	 * The pair of a new object the way back took out (revert_new()): discarded;
	 * of one the step made in the place of a deleted one, that of before the run
	 * again. Where the step ended before it moved it on, it is still that.
	 *
	 * @param int|null $pair_id The pair.
	 * @param array    $took    AB_MCP_Sync_Run::wrote() of the step that made it.
	 * @param int      $live_id The object the step made.
	 * @return true|WP_Error
	 */
	private static function pair_out( $pair_id, array $took, $live_id ) {
		if ( ! isset( $took['record']['parts']['object']['back'] ) ) {
			return self::pair_discarded( $pair_id );
		}
		$pair = AB_MCP_Sync_Pairs::get( (int) $pair_id );
		$now  = is_array( $pair ) ? AB_MCP_Sync_Pairs::snapshot( (int) $pair_id ) : $pair;
		if ( null === $now || ! self::pair_names( $pair, $live_id ) ) {
			return true;
		}
		$back = is_string( $now ) ? AB_MCP_Sync_Pairs::gone_again( (int) $pair_id, (string) $took['record']['pair_before'], AB_MCP_Sync_Pairs::snapshot_hash( $now ), array( 'run_id' => (int) $took['run'], 'seq' => (int) $took['record']['seq'] ) ) : $now;
		return is_wp_error( $back ) ? $back : true;
	}

	/**
	 * The pair of a new object the way back took out (revert_new()),
	 * discarded: the object has no pair, as before the run. No pair, or one
	 * gone since, is no error.
	 *
	 * @param int|null $pair_id The pair.
	 * @return true|WP_Error
	 */
	private static function pair_discarded( $pair_id ) {
		$pair     = null === $pair_id ? null : AB_MCP_Sync_Pairs::get( $pair_id );
		$snapshot = is_array( $pair ) ? AB_MCP_Sync_Pairs::snapshot( $pair_id ) : $pair;
		if ( null === $snapshot ) {
			return true;
		}
		return is_string( $snapshot ) ? AB_MCP_Sync_Pairs::discard( $pair_id, AB_MCP_Sync_Pairs::snapshot_hash( $snapshot ) ) : $snapshot;
	}

	/**
	 * The step of the way back of a step remove (Z8b limit 10; revert_boundary()):
	 * where the preview named it with will «back in where gone» (in), under
	 * the lock of the object, its place still empty, what its writer kept of
	 * it read back from the backup of that step, then laid in again by its
	 * writer (take_in(), the contract of take_out()); done only where it then
	 * hashes as before the run. Files it names that are not at their place
	 * (missing_files( $live_id, $journal ) of its writer, the paths) go into
	 * the result as files_missing, the answer naming the way back of the run
	 * of the code that took them. Its pair goes back to its snapshot of before
	 * the step (pair_again()); that of a menu item or a term says from then on
	 * that it was brought back (revert), so that no later click takes it out
	 * again. Otherwise nothing
	 * is laid in; a menu a request ended within is completed, with its items,
	 * each of which has to hash as before as well: failed with why where nothing was laid (open for a later way
	 * back where its writer laid nothing, as its place is another's now),
	 * unclear where its writer did not end or the object reads otherwise.
	 *
	 * @param int        $run_id  The run of the way back.
	 * @param array      $step    This step: its entry in parts (forward_run, forward_seq, in).
	 * @param array      $took    AB_MCP_Sync_Run::wrote() of the step remove.
	 * @param int|string $live_id The object here.
	 * @param array      $ctx     context().
	 * @return array|WP_Error
	 */
	private static function revert_out( $run_id, array $step, array $took, $live_id, array $ctx ) {
		$seq     = (int) $step['seq'];
		$journal = $took['record']['parts'];
		$object  = $journal['object'];
		$from    = (int) $took['record']['seq'];
		$w       = self::writer_of( $journal );
		$kept    = isset( $journal['out'] ) && is_array( $journal['out'] ) ? $journal['out'] : array();
		if ( array() === $kept ) {
			/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site, 3: step number. */
			return self::fail_step( $run_id, $seq, 'begun', sprintf( __( 'The %1$s %2$s, which step %3$d was to take out, is not laid in again: the step did not end done, or no writer here lays it in (the preview did not name it «back in where gone»). Check it in wp-admin; what its writer kept of it is in the backup of that step.', 'alphabridge-mcp' ), $object['kind'], $live_id, $from ) );
		}
		// Nothing laid in and nothing read yet where the preview did not name
		// it or no writer here lays it in, nor where what was kept does not
		// read back: the step it takes back stays open for a later way back
		// (again; Codex on F6/F7, 7).
		if ( empty( $step['parts']['in'] ) || ! self::seam( $w, 'take_in' ) ) {
			/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site, 3: step number. */
			return self::fail_step( $run_id, $seq, 'begun', sprintf( __( 'The %1$s %2$s, which step %3$d took out, is not laid in again by this way back: its preview did not name it «back in where gone», or no writer here lays it in (AlphaBridge Pro not active with its licence, or a version that does not lay fonts in). That step stays open: plan the way back again (wp_site_revert action=plan) once a writer here lays it in; what its writer kept of it is in the backup of that step.', 'alphabridge-mcp' ), $object['kind'], $live_id, $from ), null, true );
		}
		$data = array();
		foreach ( $kept as $ref ) {
			$one = AB_MCP_Sync_Backup::get( $took['run'], $ref );
			if ( is_wp_error( $one ) ) {
				/* translators: 1: step number, 2: the error of the protected store (one or more whole sentences). */
				return self::fail_step( $run_id, $seq, 'begun', sprintf( __( 'What step %1$d kept does not read back from the backup, so nothing is laid in (%2$s) Check the protected store on the page AlphaBridge → Staging, then plan the way back again.', 'alphabridge-mcp' ), $from, $one->get_error_message() ), null, true );
			}
			$data[] = $one;
		}
		$menu  = 'menu' === $object['kind'];
		$was   = AB_MCP_Sync_Out::structure( (string) $object['kind'], self::subtype_in( $journal ) ) ? AB_MCP_Sync_Backup::get( $took['run'], $journal['backup'] ) : array();
		if ( $menu && is_array( $was ) ) {
			$was['items'] = array_map( static fn( array $one ): array => array( 'meta' => array_map( static fn( array $row ): array => array( 'key' => $row['meta_key'], 'value' => $row['meta_value'] ), (array) $one['meta'] ) ), (array) ( end( $data )['items'] ?? array() ) );
		}
		$waits = is_wp_error( $was ) ? $was->get_error_message() : AB_MCP_Sync_Out::waits( (string) $object['kind'], $was, null, $object );
		if ( null !== $waits ) {
			return self::fail_step( $run_id, $seq, 'begun', $waits, null, true );
		}
		$covers = self::with_covered( $w::guard_of( $live_id, $w::subtype_of( $object ) ), $object );
		$guard  = AB_MCP_Sync_Guard::begin( $run_id, $seq, $covers['posts'], $covers['taxonomies'], isset( $covers['options'] ) ? $covers['options'] : array(), $covers['terms'], false );
		$now    = is_wp_error( $guard ) ? $guard : $w::current( $live_id );
		// Laid in whole already by the request that ended (resumed): only the pair and the step are left.
		// Not known of a term that was on objects in the trash: its own rows do not say whether it is on them again.
		$alone = array() === (array) ( end( $data )['objects'] ?? array() );
		$reads = is_array( $now ) && ! $menu && $alone && ! empty( $step['parts']['resumed'] ) ? $w::live_hash( $live_id, $ctx['source'] ) : null;
		$laid  = null !== $reads && isset( $object['before'] ) && hash_equals( (string) $object['before'], (string) $reads );
		if ( null !== $now && ! $laid && ( ! $menu || is_wp_error( $now ) ) ) {
			/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site, 3: step number. */
			return self::fail_step( $run_id, $seq, 'begun', is_wp_error( $now ) ? $now->get_error_message() : sprintf( __( 'The %1$s %2$s is there, again since step %3$d took it out, or still where that step did not end: nothing is laid over it. Check it in wp-admin.', 'alphabridge-mcp' ), $object['kind'], $live_id, $from ) );
		}
		$done = $laid ? true : $w::take_in( $live_id, $journal, $data );
		$hash = $w::live_hash( $live_id, $ctx['source'] );
		if ( is_string( $done ) && ( $menu || null === $w::current( $live_id ) ) ) {
			/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site, 3: why (one or more whole sentences). */
			return self::fail_step( $run_id, $seq, 'begun', sprintf( __( 'Its writer does not lay the %1$s %2$s in again: %3$s Check it in wp-admin; what its writer kept of it is in the backup of the step that took it out.', 'alphabridge-mcp' ), $object['kind'], $live_id, $done ), null, true );
		}
		$in = true === $done && null !== $hash && hash_equals( (string) ( $object['before'] ?? '' ), $hash );
		$in = $in && self::with_whole( $object, $ctx['source'] );
		// The files the object names that are not at their place (a font face
		// whose file a run of the code took into its backup after this run;
		// Prüfstelle 2 Pro, 1): named with the way back of that run, as
		// revert_new() names the files of a step (with_files()), never «as it
		// was before the run»; none where its writer does not tell them.
		$missing = $in && self::seam( $w, 'missing_files' ) ? array_values( array_map( 'strval', (array) $w::missing_files( $live_id, $journal ) ) ) : array();
		if ( ! $in ) {
			/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site, 3: what went wrong (one or more whole sentences). */
			$said = sprintf( __( 'The way back began to lay the %1$s %2$s in again and did not end as it was before the run: %3$s Check it in wp-admin; what its writer kept of it is in the backup of the step that took it out.', 'alphabridge-mcp' ), $object['kind'], $live_id, is_wp_error( $done ) ? $done->get_error_message() : __( 'it does not read as it was before the run.', 'alphabridge-mcp' ) );
		} elseif ( array() === $missing ) {
			/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site, 3: step number. */
			$said = sprintf( __( 'The %1$s %2$s, which step %3$d took out, is laid in again from the backup of that step, as it was before the run.', 'alphabridge-mcp' ), $object['kind'], $live_id, $from );
		} else {
			/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site, 3: step number. */
			$said = sprintf( __( 'The %1$s %2$s, which step %3$d took out, is laid in again from the backup of that step, but files it names are not at their place (files_missing). Where a run of the code took them out after this run, they are in the backup of that run, and its way back lays them back: wp_site_revert action=plan with the run_id of that run.', 'alphabridge-mcp' ), $object['kind'], $live_id, $from );
		}
		$result = array(
			'message'  => $said,
			'live_ref' => (string) $live_id,
			'parts'    => array(),
		);
		if ( array() !== $missing ) {
			$result['files_missing'] = $missing;
		}
		$again = $in ? self::pair_again( (int) $object['pair_id'], (string) $took['record']['pair_before'], array() !== $was, array( 'run_id' => (int) $took['run'], 'seq' => $from ) ) : null;
		$again = is_wp_error( $again ) || ! $in ? $again : self::with_ran( (int) $took['run'], $object, true );
		if ( is_wp_error( $again ) ) {
			$in = false;
			/* translators: %s: the error of the object pairs (one or more whole sentences). */
			$result['message'] .= ' ' . sprintf( __( 'The pair did not go back to its state before. %s', 'alphabridge-mcp' ), $again->get_error_message() );
		}
		$ended  = self::end_step( $run_id, $seq, array( 'state' => $in ? 'done' : 'unclear', 'result' => $result ) );
		return is_wp_error( $ended ) ? $ended : array( 'next' => $result['message'] );
	}

	/**
	 * The pair of a step taken back whose unit the run made nothing in
	 * (revert_boundary()): back to its snapshot before the step where every
	 * part went back, unclear otherwise. The pair is read and its snapshot
	 * checked before it is hashed (the pre-check of Z8b branch 5, V12:
	 * before, the answer of snapshot() was hashed as it came; for a pair
	 * discarded since the run that is an error, the hash threw after the
	 * parts had gone back, and the step stayed begun):
	 * - a pair that is no longer there (read, and no row: discarded since,
	 *   wp_site_pairs) is a state, no error: the parts decide the step,
	 *   nothing of a pair is written, and the answer says that no bases went
	 *   back, with the way (pair gone);
	 * - a pair that cannot be read is not known: nothing of it is written,
	 *   and the step is not done, whatever went back (pair unknown).
	 *
	 * @param int             $pair_id  The pair.
	 * @param array           $forward  The step taken back, with its run_id.
	 * @param bool            $all_back Whether every part went back.
	 * @param string          $kind     The kind of the object, as the tools name it.
	 * @param int|string|null $live_id  The object here.
	 * @return array all_back, the note of the pair, the whole message where the
	 *               pair is gone or not known (else null), and what the result
	 *               holds besides (pair: gone or unknown).
	 */
	private static function pair_back( $pair_id, array $forward, $all_back, $kind, $live_id ) {
		$pair = AB_MCP_Sync_Pairs::get( $pair_id );
		if ( null === $pair ) {
			return array(
				$all_back,
				'',
				$all_back
					/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site. */
					? sprintf( __( 'The %1$s %2$s went back to its state before the run: every part the run wrote was still its own and was put back, and every part reads as the backup after that. Its pair was discarded since the run, so no bases were put back: the object has no pair now. Pair it anew before the next takeover of it (wp_site_pairs action=propose, then confirm).', 'alphabridge-mcp' ), $kind, $live_id )
					/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site. */
					: sprintf( __( 'The %1$s %2$s went back only in part: the object deviated within its step and is left whole, or a part was changed since the run wrote it, was never read back, or needs a check, and is left as it is, or reads other than the backup after the parts went back (see parts; a part left names its value before). Its pair was discarded since the run, so no bases were put back and there is no pair to mark unclear: check the object in wp-admin, then pair it anew (wp_site_pairs action=propose, then confirm).', 'alphabridge-mcp' ), $kind, $live_id ),
				array( 'pair' => 'gone' ),
			);
		}
		$snapshot = is_array( $pair ) ? AB_MCP_Sync_Pairs::snapshot( $pair_id ) : $pair;
		if ( ! is_string( $snapshot ) ) {
			return array(
				false,
				'',
				/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site, 3: the error of the object pairs (one or more whole sentences), or nothing. */
				trim( sprintf( __( 'The parts of the %1$s %2$s were put back as far as they say (see parts), but its pair could not be read, so nothing of the pair was written and this step is not done: the pair keeps the bases the run gave it. List the pairs (wp_site_pairs action=list); once the pair reads again, align it anew (wp_site_pairs action=propose, then confirm) before the next takeover of this object. %3$s', 'alphabridge-mcp' ), $kind, $live_id, is_wp_error( $snapshot ) ? $snapshot->get_error_message() : '' ) ),
				array( 'pair' => 'unknown' ),
			);
		}
		$now_hash = AB_MCP_Sync_Pairs::snapshot_hash( $snapshot );
		// A bundle of translations guards each text alone: one this site changed since stays, and the pair goes back all the same.
		if ( null === $forward['pair_before'] || ( ! $all_back && AB_MCP_Sync_Translations::KIND !== $pair['kind'] ) ) {
			AB_MCP_Sync_Pairs::set_state( $pair_id, 'unclear', $now_hash );
			return array( $all_back, '', null, array() );
		}
		$restored = self::pair_again( $pair_id, (string) $forward['pair_before'], 'revert' === $pair['base_origin'], array( 'run_id' => (int) $forward['run_id'], 'seq' => (int) $forward['seq'] ) );
		if ( is_wp_error( $restored ) ) {
			/* translators: %s: the error of the object pairs (one or more whole sentences). */
			return array( false, ' ' . sprintf( __( 'The pair did not go back to its state before. %s', 'alphabridge-mcp' ), $restored->get_error_message() ), null, array() );
		}
		return array( $all_back, '', null, array() );
	}

	/**
	 * A pair back to its snapshot of before a step. One that says its object was
	 * brought back (the origin revert: a menu item or a term, revert_out())
	 * goes on saying so, also through the way back of an earlier run.
	 *
	 * @param int    $pair_id The pair.
	 * @param string $before  The snapshot.
	 * @param bool   $brought Whether its object was brought back.
	 * @param array  $step    The step that wrote: run_id, seq.
	 * @return array|WP_Error|null The pair as stored; null where it is gone.
	 */
	private static function pair_again( $pair_id, $before, $brought, array $step ) {
		$now  = AB_MCP_Sync_Pairs::get( $pair_id );
		$pair = is_array( $now ) ? AB_MCP_Sync_Pairs::restore( $pair_id, $before, AB_MCP_Sync_Pairs::snapshot_hash( AB_MCP_Sync_Pairs::snapshot( $pair_id ) ), $step ) : $now;
		return ! is_array( $pair ) || ! $brought ? $pair : AB_MCP_Sync_Pairs::rebase(
			$pair_id,
			array(
				'canon'        => (string) $pair['canon'],
				'base_live'    => (string) $pair['base_live'],
				'base_staging' => (string) $pair['base_staging'],
				'base_origin'  => 'revert',
			),
			AB_MCP_Sync_Pairs::snapshot_hash( AB_MCP_Sync_Pairs::snapshot( $pair_id ) )
		);
	}

	/**
	 * Close a run of the way back: reverted where every step went back and
	 * nothing is left, else with findings (rests, unclear parts, a step the
	 * way back left out: left_out_of()). Under the
	 * lock of the call (next()), and only once no step of the way back is
	 * planned or begun: the booking given back and the clean-up of the store
	 * never run beside a step that still reads its backup (GitHub Codex
	 * round 6 on free#137, P1: pick() found nothing planned while the last
	 * step was begun in another request, and the run closed beside it
	 * without the lock).
	 *
	 * @param array $run Run.
	 * @return array|WP_Error The run as closed.
	 */
	private static function close_revert( array $run ) {
		$steps = AB_MCP_Sync_Run::steps( (int) $run['run_id'] );
		if ( is_wp_error( $steps ) ) {
			return $steps;
		}
		// A step the way back left out is not taken back, so the run does
		// not close as reverted (T4-9, P1 of the steering).
		$clean = array() === self::left_out_of( $run );
		foreach ( $steps as $step ) {
			if ( 'revert' !== $step['op'] ) {
				continue;
			}
			if ( in_array( $step['state'], array( 'planned', 'begun' ), true ) ) {
				/* translators: 1: run number, 2: step number, 3: its state, as the tools name it (planned, begun). */
				return new WP_Error( 'ab_mcp_sync_run_state', sprintf( __( 'The way back of run %1$d is not closed: its step %2$d is %3$s. Ask for the status of the run (wp_site_push action=status) and go on from there.', 'alphabridge-mcp' ), (int) $run['run_id'], (int) $step['seq'], (string) $step['state'] ) );
			}
			if ( 'done' !== $step['state'] || ( is_array( $step['result'] ) && isset( $step['result']['rest'] ) ) ) {
				$clean = false;
			}
		}
		$moved = AB_MCP_Sync_Run::set_state( (int) $run['run_id'], array( 'open', 'reverting' ), $clean ? 'closed_reverted' : 'closed_findings' );
		if ( is_wp_error( $moved ) ) {
			return $moved;
		}
		AB_MCP_Store_Budget::release( (int) $run['run_id'] );
		AB_MCP_Protected_Store::cleanup();
		// Once at the end of the way back, its sentence in closed_note().
		self::files_purged( self::back_in( $steps ), self::trash_in( $steps ) );
		$closed = AB_MCP_Sync_Run::get( (int) $run['run_id'] );
		return is_array( $closed ) ? $closed : $run;
	}

	/**
	 * The write steps a way back left out (T4-9, P1 of the steering): its
	 * plan took no step for them because this installation writes none of
	 * their kinds (AB_MCP_Sync_Revert::left_out()), so none of them is taken
	 * back. Fixed as the way back began, and read from the plan alone: a
	 * run of its own (type revert) keeps them in its plan as it is made, the
	 * way back of the same run puts them into the plan of the run as it
	 * begins (AB_MCP_Sync_Revert::begin_same_run()). The writers at the end
	 * decide nothing: a writer registered again between the beginning and
	 * the end does not hide a step, and a way back over steps names none it
	 * was not asked for (a call over steps that names a step without a
	 * writer is refused whole; H1 of the Codex round on part 4.1 of branch 4
	 * of the move). None for a run whose plan keeps none (a run of the code,
	 * a way back that left nothing out, a forward run). Each with seq, kind
	 * and subtype, from the last step to the first.
	 *
	 * @param array $run A run of the way back: its own, or the same run.
	 * @return array[]
	 */
	public static function left_out_of( array $run ) {
		$plan = is_array( $run['plan'] ?? null ) ? $run['plan'] : array();
		return isset( $plan['left_out'] ) && is_array( $plan['left_out'] ) ? array_values( $plan['left_out'] ) : array();
	}

	/**
	 * The kinds of the steps a plan left out, as the tools say them: each
	 * kind once, with its subtype in brackets where it has one and the
	 * number of its steps, in the order of the list and separated by commas
	 * (post (wp_block) 2, option (blogdescription) 1). Said by the plan of
	 * the way back (AB_MCP_Sync_Revert) and by its end (left_out_note()).
	 *
	 * @param array[] $left The steps left out, each with kind and subtype.
	 * @return string
	 */
	public static function kinds_left_out( array $left ) {
		$names = array();
		foreach ( $left as $one ) {
			$names[] = $one['kind'] . ( '' === $one['subtype'] ? '' : ' (' . $one['subtype'] . ')' );
		}
		$said = array();
		foreach ( array_count_values( $names ) as $name => $steps ) {
			$said[] = $name . ' ' . $steps;
		}
		return implode( ', ', $said );
	}

	/**
	 * What the end of a way back says of the steps it left out
	 * (left_out_of()): their number, the run that wrote them, their seqs and
	 * kinds, that they stay open, and the way on; '' where it left none out.
	 * The closing answer of the tool (closed_note()) and the page
	 * (AB_MCP_Transfer::go_on()) end with it.
	 *
	 * @param array $run A run of the way back: its own, or the same run.
	 * @return string
	 */
	public static function left_out_note( array $run ) {
		$left = self::left_out_of( $run );
		if ( array() === $left ) {
			return '';
		}
		$wrote = 'revert' === $run['type'] ? (int) ( $run['plan']['reverts'][0] ?? 0 ) : (int) $run['run_id'];
		$seqs  = implode( ', ', array_map( static fn( array $one ): string => (string) (int) $one['seq'], $left ) );
		/* translators: 1: number of steps left out, 2: the run that wrote them, 3: their step numbers, separated by commas, 4: their kinds, each with its subtype in brackets where it has one and with the number of its steps, separated by commas (for example: term (category) 1). */
		return sprintf( _n( 'The way back left %1$d step of run %2$d out (step %3$s: %4$s): this installation of AlphaBridge does not write its kind. It is not taken back and stays open; renew the licence or activate AlphaBridge Pro, then plan its way back again.', 'The way back left %1$d steps of run %2$d out (steps %3$s: %4$s): this installation of AlphaBridge does not write their kinds. They are not taken back and stay open; renew the licence or activate AlphaBridge Pro, then plan their way back again.', count( $left ), 'alphabridge-mcp' ), count( $left ), $wrote, $seqs, self::kinds_left_out( $left ) );
	}

	/**
	 * What the close of a way back says: reverted, or with findings, naming
	 * the steps of the way back that stayed as they are (unclear: the
	 * interruption, a part changed since, an object that deviated; failed;
	 * skipped as a person changed it, AB_MCP_Sync_Revert::leave_out()),
	 * those it closed without the writer of their kind, open (skipped and
	 * marked unwritten by revert_boundary()), the rests and the steps the way
	 * back left out (left_out_note(), with the way on); where it names only
	 * steps that put nothing back (closed without their writer, left out),
	 * without the sentence on the objects to check. It says nothing of their pairs: a step that left its
	 * pair unclear says so in its own answer (pair_back(), restored() of the
	 * swap, the way back led on), and a step that failed leaves its pair as
	 * it was (G2, the steering 16.11. 23:26). Where a step of the way back
	 * put files of the uploads back, it ends with the sentence on the page
	 * caches (back_note()).
	 *
	 * @param array $run       The run as closed.
	 * @param bool  $kept_only Only the sentences of its steps closed without their writer, which stay open (the page, AB_MCP_Transfer::go_on()).
	 * @return string
	 */
	public static function closed_note( array $run, $kept_only = false ) {
		if ( 'closed_reverted' === $run['state'] ) {
			return $kept_only ? '' : __( 'Every step of the way back ran and went back whole; the run is closed as reverted.', 'alphabridge-mcp' ) . self::back_note( $run );
		}
		$stayed = array();
		$kept   = array();
		$rests  = 0;
		$steps  = AB_MCP_Sync_Run::steps( (int) $run['run_id'] );
		foreach ( is_array( $steps ) ? $steps : array() as $step ) {
			if ( 'revert' !== $step['op'] ) {
				continue;
			}
			if ( in_array( $step['state'], array( 'unclear', 'failed' ), true ) || isset( $step['result']['stays'] ) ) {
				/* translators: 1: step number, 2: its state, as the tools name it (unclear, failed). */
				$stayed[] = sprintf( __( 'Step %1$d of the way back stayed as it is (%2$s).', 'alphabridge-mcp' ), (int) $step['seq'], (string) $step['state'] );
			}
			$none = 'skipped' === $step['state'] && is_array( $step['result']['unwritten'] ?? null ) ? $step['result']['unwritten'] + array( 'kind' => '', 'subtype' => '' ) : null;
			if ( null !== $none ) {
				/* translators: 1: step number, 2: the kind of its object, with its subtype in brackets where it has one, as the tools name them (for example: term (category)). */
				$kept[] = sprintf( __( 'Step %1$d of the way back put nothing back: this installation of AlphaBridge does not write its kind (%2$s). The step it was to take back does not count as taken back and stays open; plan the way back again once this installation writes that kind.', 'alphabridge-mcp' ), (int) $step['seq'], $none['kind'] . ( '' === $none['subtype'] ? '' : ' (' . $none['subtype'] . ')' ) );
			}
			if ( is_array( $step['result'] ) && isset( $step['result']['rest'] ) ) {
				++$rests;
			}
		}
		if ( $kept_only ) {
			return implode( ' ', $kept );
		}
		$out = array( __( 'Every step of the way back ran; the run is closed with findings.', 'alphabridge-mcp' ) );
		$out = array_merge( $out, array() === $stayed && array() === $kept ? array( __( 'No step of the way back stayed as it is.', 'alphabridge-mcp' ) ) : array_merge( $stayed, $kept ) );
		if ( $rests > 0 ) {
			/* translators: %d: number of new objects that stay as rests. */
			$out[] = sprintf( _n( '%d new object stays as a rest (named in rests).', '%d new objects stay as rests (named in rests).', $rests, 'alphabridge-mcp' ), $rests );
		}
		$open = self::left_out_note( $run );
		if ( array() !== $stayed || $rests > 0 || ( '' === $open && array() === $kept ) ) {
			$out[] = __( 'Check those objects in wp-admin (each part left names its value before); remove a rest by hand where it should go.', 'alphabridge-mcp' );
		}
		if ( '' !== $open ) {
			$out[] = $open;
		}
		return implode( ' ', $out ) . self::back_note( $run );
	}

	/**
	 * The sentence of closed_note() where a step of the way back put files of
	 * the uploads back (back_in(); close_revert() emptied the page caches),
	 * with a space before it; '' where none did.
	 *
	 * @param array $run The run as closed.
	 * @return string
	 */
	private static function back_note( array $run ) {
		$steps = AB_MCP_Sync_Run::steps( (int) $run['run_id'] );
		return is_array( $steps ) && self::back_in( $steps ) ? ' ' . self::files_note() : '';
	}

	/* ------------------------------------------------------------ helpers */

	/**
	 * The result of an unclear step that made a new post or page (splits()):
	 * as given only where its row reads as published or scheduled. Else
	 * nothing of it is live, so the result names no object here; where it
	 * lies says rest, and draft its number. held: only the piece itself is
	 * the cause, so a chain goes on (AB_MCP_Transfer_Held::of()); never
	 * where the row does not read or is gone.
	 *
	 * @param array $result  The result, with live_ref.
	 * @param int   $live_id The post here.
	 * @param bool  $held    Whether only the piece itself is the cause.
	 * @return array
	 */
	private static function if_live( array $result, $live_id, $held ) {
		$row = AB_MCP_Sync_Rows::post( $live_id );
		if ( is_array( $row ) && in_array( $row['post_status'], array( 'publish', 'future' ), true ) ) {
			return $result;
		}
		$result['live_ref'] = null;
		$result['draft']    = array(
			'live_ref' => (string) $live_id,
			'held'     => $held && is_array( $row ),
		);
		return $result;
	}

	/**
	 * The pair of a new object the run made; an active one with what its
	 * step left out in base_extra (left_of(), T2-P3) and the fields only this
	 * site has there (stays_of()), a residual one (the
	 * step did not end done) without. Written once, in its state: a residual
	 * one never stands as active in between.
	 *
	 * @param array  $run      Run.
	 * @param array  $item     Item.
	 * @param int    $live_id  The post made.
	 * @param array  $prepared target_of().
	 * @param string $state    active or residual.
	 * @return array|WP_Error
	 */
	private static function pair_for_new( array $run, array $item, $live_id, array $prepared, $state ) {
		$w    = self::writer( $item['kind'], $item['subtype'] );
		$hash = null === $w ? null : $w::live_hash( $live_id, self::context( $run )['source'] );
		$list = 'active' === $state ? self::left_of( $prepared ) + self::stays_of( $prepared ) : array();
		// One that was deleted here keeps its pair, which names the new one from now on.
		$make = isset( $item['back_pair'] ) ? static fn( array $pair ) => AB_MCP_Sync_Pairs::made_again( (int) $item['back_pair'], $pair, (string) $item['pair_hash'] ) : array( 'AB_MCP_Sync_Pairs', 'create' );
		return $make(
			array(
				'source_id'    => (string) $run['source_id'],
				'kind'         => (string) $item['kind'],
				'live_ref'     => (string) $live_id,
				'staging_ref'  => (string) $item['staging_ref'],
				'state'        => (string) $state,
				'canon'        => AB_MCP_Sync_Canon::VERSION,
				'base_live'    => null === $hash ? str_repeat( '0', 64 ) : $hash,
				// An attachment made unattached until its parent step (branch 10):
				// the staging base of that state, so a report sees it changed on
				// staging until its parent is set.
				'base_staging' => isset( $prepared['base_staging'] ) && is_string( $prepared['base_staging'] ) ? $prepared['base_staging'] : (string) $item['staging_hash'],
				'base_origin'  => 'push',
				'override'     => ! empty( $prepared['as_draft'] ) ? array( 'post_status' => 'draft' ) : null,
				'last_run'     => (int) $run['run_id'],
			) + ( array() === $list ? array() : array( 'base_extra' => $list ) )
		);
	}

	/**
	 * The parent step of an attachment the run created (branch 10; decision
	 * 16: the weak reference set by a step of its own after its target), as
	 * an update of that attachment: the step that created it is done and
	 * names it and its pair; the pair is active and of this run; the
	 * attachment is to hash to that step's target (the attachment
	 * unattached), as an update compares the target of the plan. The same
	 * holds of the step that sets the positions of a new menu
	 * (AB_MCP_Sync_Push::places_last()), made without them.
	 *
	 * @param array $run  Run.
	 * @param array $item The item of the plan (op attach, attach_of).
	 * @return array|WP_Error The item as an update.
	 */
	private static function attach_item( array $run, array $item ) {
		$made = AB_MCP_Sync_Run::step( (int) $run['run_id'], isset( $item['attach_of'] ) ? (int) $item['attach_of'] : 0 );
		$pair = is_array( $made ) && ! empty( $made['result']['pair_id'] ) ? AB_MCP_Sync_Pairs::get( (int) $made['result']['pair_id'] ) : null;
		$own  = is_array( $pair ) && 'active' === $pair['state'] && (int) $pair['last_run'] === (int) $run['run_id'] && (string) $pair['live_ref'] === (string) ( $made['result']['live_ref'] ?? '' );
		if ( 'attachment' !== $item['kind'] && ( ! $own || 'done' !== $made['state'] || ! isset( $made['parts']['object']['target'] ) ) ) {
			/* translators: 1: number of the pair, 2: entry number of the report. */
			return new WP_Error( 'ab_mcp_sync_run_invalid', sprintf( __( 'The pair %1$d of entry %2$d is no longer there. Make a new report (wp_site_diff) and plan again.', 'alphabridge-mcp' ), (int) ( $made['result']['pair_id'] ?? 0 ), (int) $item['n'] ) );
		}
		if ( ! is_array( $made ) || 'done' !== $made['state'] || ! is_array( $made['result'] ) || empty( $made['result']['live_ref'] ) || empty( $made['result']['pair_id'] ) || ! is_array( $made['parts'] ) || ! isset( $made['parts']['object']['target'] ) ) {
			/* translators: 1: reference of the attachment on the staging site, 2: step number. */
			return new WP_Error( 'ab_mcp_sync_run_invalid', sprintf( __( 'The attachment %1$s of the staging site was not made by step %2$d of this run, so its parent is not set. It stays unattached: a new report (wp_site_diff) shows it changed on staging, and a run from it sets the parent.', 'alphabridge-mcp' ), (string) $item['staging_ref'], isset( $item['attach_of'] ) ? (int) $item['attach_of'] : 0 ) );
		}
		if ( ! $own ) {
			/* translators: 1: reference of the attachment on the staging site, 2: step number. */
			return new WP_Error( 'ab_mcp_sync_run_invalid', sprintf( __( 'The pair of the attachment %1$s changed since step %2$d of this run made it, so its parent is not set. Make a new report (wp_site_diff) and plan again.', 'alphabridge-mcp' ), (string) $item['staging_ref'], (int) $item['attach_of'] ) );
		}
		$item['op']        = 'update';
		$item['attach']    = true;
		$item['live_ref']  = (string) $made['result']['live_ref'];
		$item['pair_id']   = (int) $made['result']['pair_id'];
		$item['live_hash'] = (string) $made['parts']['object']['target'];
		$item['pair_hash'] = AB_MCP_Sync_Pairs::snapshot_hash( AB_MCP_Sync_Pairs::snapshot( (int) $made['result']['pair_id'] ) );
		return $item;
	}

	/**
	 * The end of a step whose files were not laid whole (boundary(), after
	 * lay_files()): failed, or unclear where a file is unclear or was
	 * replaced (Z8b branch 9); an unclear step makes the pair of an object
	 * here unclear as well, as after write_parts() (Codex round over P1 and
	 * P2 of branch 9), a failed one leaves it as it was.
	 *
	 * @param int      $run_id  Run.
	 * @param int      $seq     Step.
	 * @param array    $item    The item of the step (pair_id).
	 * @param array    $laid    The answer of lay_files().
	 * @param int|null $live_id The attachment here, null for a new one.
	 * @param string   $w       The write side of the kind (writer()).
	 * @return array|WP_Error The answer of boundary().
	 */
	private static function files_ended( $run_id, $seq, array $item, array $laid, $live_id, $w ) {
		$result = array(
			'message'  => $laid['message'],
			'live_ref' => null === $live_id ? null : (string) $live_id,
		);
		$set    = array( 'state' => isset( $laid['state'] ) && 'unclear' === $laid['state'] ? 'unclear' : 'failed', 'parts' => self::settled( $laid['journal'] ), 'result' => self::with_files( $result, $laid['journal'], $w ) );
		if ( 'unclear' === $set['state'] && isset( $item['pair_id'] ) ) {
			AB_MCP_Sync_Pairs::set_state( (int) $item['pair_id'], 'unclear', AB_MCP_Sync_Pairs::snapshot_hash( AB_MCP_Sync_Pairs::snapshot( (int) $item['pair_id'] ) ) );
		}
		$ended = self::end_step( $run_id, $seq, $set );
		return is_wp_error( $ended ) ? $ended : array( 'next' => $laid['message'] . ' ' . __( 'The steps that depend on this object are skipped.', 'alphabridge-mcp' ) . ' The run goes on with the next step (action=next).' );
	}

	/**
	 * The files a step laid itself, in its result (decision 26: they stay,
	 * named with their paths), for a kind that lays files.
	 *
	 * @param array  $result  The result of the step.
	 * @param array  $journal Its journal.
	 * @param string $w       The write side of the kind.
	 * @return array
	 */
	private static function with_files( array $result, array $journal, $w ) {
		if ( method_exists( $w, 'own_files' ) ) {
			$files = $w::own_files( $journal );
			if ( array() !== $files ) {
				$result['files'] = $files;
			}
		}
		// The files whose state is unclear (a request that ended as one was
		// made, one not provably at its path): named, never own (Codex round
		// 1 of branch 10, A2).
		if ( method_exists( $w, 'unclear_files' ) ) {
			$unclear = $w::unclear_files( $journal );
			if ( array() !== $unclear ) {
				$result['files_unclear'] = $unclear;
			}
		}
		return $result;
	}

	/**
	 * The files of an attachment, before its row (boundary(); decision 26,
	 * branch 10): each laid exclusively, the journal saved before each;
	 * where one fails, the files laid stay as the run's own, no row is
	 * written and the step ends (ended). Nothing for a kind without files.
	 *
	 * @param int      $run_id   Run.
	 * @param int      $seq      Step.
	 * @param array    $journal  Journal (its parts written ahead).
	 * @param array    $prepared The target.
	 * @param array    $lines    lines() of the run.
	 * @param int|null $live_id  The object here.
	 * @param array    $item     The item of the plan.
	 * @param string   $w        The writer.
	 * @return array{journal:array,ended?:array|WP_Error}
	 */
	private static function files_first( $run_id, $seq, array $journal, array $prepared, array $lines, $live_id, array $item, $w ) {
		if ( ! method_exists( $w, 'lay_files' ) ) {
			return array( 'journal' => $journal );
		}
		$laid = $w::lay_files( $run_id, $seq, $journal, $prepared, $lines, $live_id );
		$out  = array( 'journal' => $laid['journal'] );
		return true === $laid['ok'] ? $out : $out + array( 'ended' => self::files_ended( $run_id, $seq, $item, $laid, $live_id, $w ) );
	}

	/**
	 * For a navigation, the objects of the run by the state of their steps
	 * (boundary(); the rule planned() of the writer of the subtype; Codex
	 * round 2 of branch 9b, 1): a step that ended before this one leaves
	 * this site. Nothing for a writer without the rule.
	 *
	 * @param array  $run   Run.
	 * @param string $w     The writer of the step.
	 * @param array  $lines lines().
	 * @return array|WP_Error
	 */
	private static function planned_of( array $run, $w, array $lines ) {
		if ( ! self::has_rule( $w, 'planned' ) ) {
			return array();
		}
		$steps = AB_MCP_Sync_Run::steps( (int) $run['run_id'] );
		if ( is_wp_error( $steps ) ) {
			return $steps;
		}
		$states = array();
		foreach ( $steps as $one ) {
			$states[ (int) $one['seq'] ] = (string) $one['state'];
		}
		return $w::planned( isset( $run['plan']['objects'] ) && is_array( $run['plan']['objects'] ) ? $run['plan']['objects'] : array(), $lines, $states );
	}

	/**
	 * What the step of a run of one piece left out (T2-P2a; the writer's
	 * target_of(), left_out): each place with its target on the staging
	 * site (space, id, kind where known), its case and what this site keeps
	 * there (kept: the ids of terms or the values of a meta key, or the
	 * default category a new post got with its row), for the result of the
	 * step done. Nothing for a step that left nothing out.
	 *
	 * @param array $prepared target_of().
	 * @return array left_out, or nothing.
	 */
	private static function left_of( array $prepared ) {
		return empty( $prepared['left_out'] ) || ! is_array( $prepared['left_out'] ) ? array() : array( 'left_out' => array_values( $prepared['left_out'] ) );
	}

	/**
	 * The names of the fields only this site has that a step left as they are
	 * (with_site()), for base_extra of the pair: at the next step nothing else
	 * tells them from fields taken away on the staging site
	 * (AB_MCP_Sync_Post_Writer::keeping()). An empty list too: it says that
	 * the step looked, where the pair of an earlier version has none.
	 *
	 * @param array $prepared target_of().
	 * @return array live_only, or nothing for a kind that does not ask (no site).
	 */
	private static function stays_of( array $prepared ) {
		return ! isset( $prepared['site'] ) ? array() : array( 'live_only' => array_values( $prepared['site'] ) );
	}

	/**
	 * The object of the journal of a step with its target (boundary(), once
	 * checked): the hash and identity of the target, and beside them what
	 * the step leaves out (left_of(), T2-P3), only where it leaves something
	 * out. Not the left_out of a plan (left_out_of(): the steps a way back
	 * leaves out). Of a post how its fields of ACF read in the target (acf),
	 * and how those of the post here read before (acf_was), so that «Undo»
	 * reads and puts back alike whatever became of ACF by then; and whether it
	 * is a page of Elementor before or after, or its tree is written though the
	 * page shows its contents (builder, emptied(), put_back()).
	 *
	 * @param array      $object   The object of the journal.
	 * @param array      $prepared target_of().
	 * @param array|null $current  current() before; null for a new object.
	 * @return array
	 */
	private static function aimed( array $object, array $prepared, $current = null ) {
		$object['target']   = $prepared['target_hash'];
		$object['identity'] = $prepared['identity'];
		if ( isset( $prepared['acf'] ) ) {
			$object['acf']     = AB_MCP_Sync_Acf::read( $prepared['target_form'] );
			$object['acf_was'] = is_array( $current ) ? AB_MCP_Sync_Acf::fields( $current['meta'], $prepared['type'] ?? '' ) : array();
			if ( AB_MCP_Sync_Elementor::built( AB_MCP_Sync_Elementor::rows_of( $prepared['meta'] ), $current['meta'] ?? array() ) ) {
				$object['builder'] = 'elementor';
			}
		}
		return $object + self::left_of( $prepared ) + array_intersect_key( $prepared, array_flip( array( AB_MCP_Sync_Post_Writer::ADDRESS, 'times' ) ) );
	}

	/**
	 * base_extra for the pair of an object a step wrote over and read back
	 * as its target (boundary(), rebase() in the way «Done»). A writer that
	 * gives one (none in Free): it, with the list of what the step left out
	 * (left_of(), T2-P3) and of the fields that stay (stays_of()). Else,
	 * where the step has one of these lists: the other keys of the pair as
	 * the step read it ($before) with it; where it has none but the pair
	 * holds one: those keys without it (the object is written whole, the old
	 * list no longer true). Nothing where neither has a list, or where the
	 * base_extra of the pair cannot be read: the pair keeps it byte for byte
	 * (K3).
	 *
	 * @param array       $prepared target_of().
	 * @param string|null $before   The snapshot of the pair before the step.
	 * @return array base_extra for rebase(), or nothing.
	 */
	private static function extra_of( array $prepared, $before ) {
		$list = self::left_of( $prepared ) + self::stays_of( $prepared );
		if ( isset( $prepared['base_extra'] ) && is_array( $prepared['base_extra'] ) ) {
			return array( 'base_extra' => $list + $prepared['base_extra'] );
		}
		$snap = json_decode( (string) $before, true );
		$held = is_string( $snap['columns']['base_extra'] ?? null ) ? json_decode( $snap['columns']['base_extra'], true ) : array();
		if ( ! is_array( $held ) || ( array() === $list && ! array_key_exists( 'left_out', $held ) && ! array_key_exists( 'live_only', $held ) ) ) {
			return array();
		}
		unset( $held['left_out'], $held['live_only'] );
		$extra = $list + $held;
		return array( 'base_extra' => array() === $extra ? null : $extra );
	}

	/**
	 * What the writer of a step does once every part is written as its
	 * target (boundary(), before the step is done): an attachment moves its
	 * old sizes into the backup of the step (retire_after(); Z8b limit 9,
	 * Codex on F5, 2); where one did not go as asked, the answer says why.
	 *
	 * @param int      $run_id  Run.
	 * @param int      $seq     Step.
	 * @param array    $journal Journal.
	 * @param int|null $live_id The object here.
	 * @param string   $w       The writer.
	 * @param array    $result  The result of the step.
	 * @return array{0:array,1:array} The journal, the result.
	 */
	private static function after_parts( $run_id, $seq, array $journal, $live_id, $w, array $result ) {
		if ( ! method_exists( $w, 'retire_after' ) ) {
			return array( $journal, $result );
		}
		$after = $w::retire_after( $run_id, $seq, $journal, $live_id );
		if ( '' !== $after['why'] ) {
			$result['message'] .= ' ' . $after['why'];
		}
		return array( $after['journal'], $result );
	}

	/**
	 * The parts of a journal that are fields of a row its object shares with
	 * others (a position of a menu), by the writer of its kind
	 * (shared_part()): the way back of a new object that stays puts them back
	 * (shared_back()), and nothing else on this site.
	 *
	 * @param array $journal The journal of the step, with its object.
	 * @return array[] None where its writer knows no such field.
	 */
	public static function shared_parts( array $journal ) {
		$w     = self::writer_of( $journal );
		$parts = array();
		foreach ( null !== $w && method_exists( $w, 'shared_part' ) ? (array) ( $journal['parts'] ?? array() ) : array() as $part ) {
			if ( is_array( $part ) && isset( $part['part'] ) && $w::shared_part( (string) $part['part'] ) ) {
				$parts[] = $part;
			}
		}
		return $parts;
	}

	/**
	 * The way back of the fields a step set in rows other objects share for a
	 * new object it made (a position of a new menu; branch 11, decision 23):
	 * the object stays as a rest, these fields go back as any part does
	 * (put_back(): where they are the step's own and read as it left them),
	 * from the fields the backup of the new object holds (shared_state()),
	 * under the takeover lock. Null where the kind has none, or the step set
	 * none.
	 *
	 * @param int        $run_id  Run.
	 * @param int        $seq     Step of the way back.
	 * @param array      $journal Journal of the step that made the object.
	 * @param int|string $live_id The object.
	 * @param int        $wrote   The run that wrote the step (its backup).
	 * @return array{all_back:bool,parts:array}|null
	 */
	private static function shared_back( $run_id, $seq, array $journal, $live_id, $wrote ) {
		$w     = self::writer_of( $journal );
		$parts = self::shared_parts( $journal );
		if ( array() === $parts ) {
			return null;
		}
		$left   = static function ( $note ) use ( $parts ) {
			$out = array();
			foreach ( $parts as $part ) {
				$out[] = array(
					'part'  => (string) $part['part'],
					'state' => 'left',
					'note'  => (string) $note,
				);
			}
			return array(
				'all_back' => false,
				'parts'    => $out,
			);
		};
		$covers = $w::guard_of( $live_id, $w::subtype_of( $journal['object'] ) );
		$guard  = AB_MCP_Sync_Guard::begin( $run_id, $seq, $covers['posts'], $covers['taxonomies'], isset( $covers['options'] ) ? $covers['options'] : array(), $covers['terms'] );
		if ( is_wp_error( $guard ) ) {
			return $left( $guard->get_error_message() );
		}
		$backup = AB_MCP_Sync_Backup::get( (int) $wrote, $journal['backup'] );
		if ( is_wp_error( $backup ) || ! is_array( $backup ) || ! isset( $backup['parts'] ) || ! is_array( $backup['parts'] ) ) {
			return $left( __( 'The backup of the step holds no fields of the shared row, so they are left as they are; set them by hand in wp-admin.', 'alphabridge-mcp' ) );
		}
		if ( ! array_key_exists( 'deviated', $journal['object'] ) ) {
			foreach ( $parts as $k => $part ) {
				$parts[ $k ]['deviated'] = 'earlier_build';
			}
		} elseif ( empty( $journal['object']['deviated'] ) && self::marked_foreign( $journal ) ) {
			foreach ( $parts as $k => $part ) {
				$parts[ $k ]['deviated'] = 'foreign_mark';
			}
		}
		$journal['parts'] = $parts;
		$put              = self::put_back( $journal, $live_id, $backup );
		$w::post_write( $live_id );
		$out = array();
		foreach ( $parts as $i => $part ) {
			$out[] = array( 'part' => $part['part'] ) + $put['parts'][ $i ];
		}
		return array(
			'all_back' => $put['all_back'],
			'parts'    => $out,
		);
	}

	/**
	 * The parts of a unit a step made and that are there now (a widget
	 * instance of a widget area; branch 11), by the write side of the kind
	 * (made()); none for a kind without such parts.
	 *
	 * @param string|null     $w       The write side of the kind (writer()).
	 * @param array           $journal The journal of the step.
	 * @param int|string|null $live_id The object here.
	 * @return string[]
	 */
	private static function made_in( $w, array $journal, $live_id ) {
		if ( null === $w || null === $live_id || ! method_exists( $w, 'made' ) ) {
			return array();
		}
		return $w::made( $journal, $live_id );
	}

	/**
	 * The pair of a unit a step made a part of and left (a widget area with a
	 * new instance whose step did not end done; decisions 23 and 28): its
	 * bases of before kept, the mapping of the run in base_extra (the kept
	 * form of the writer, base_extra_kept), then residual as a whole.
	 *
	 * Every save checked (Codex round 1 of branch 11, C1): a pair that did
	 * not become a rest would let a later run make the part a second time.
	 *
	 * @param int   $pair_id  Pair.
	 * @param array $prepared target_of() of the step.
	 * @return true|WP_Error
	 */
	private static function unit_rest( $pair_id, array $prepared ) {
		$pair = AB_MCP_Sync_Pairs::get( (int) $pair_id );
		if ( is_wp_error( $pair ) ) {
			return $pair;
		}
		if ( ! is_array( $pair ) || 'active' !== $pair['state'] ) {
			return true;
		}
		if ( isset( $prepared['base_extra_kept'] ) && is_array( $prepared['base_extra_kept'] ) ) {
			$rebased = AB_MCP_Sync_Pairs::rebase(
				(int) $pair_id,
				array(
					'canon'        => (string) $pair['canon'],
					'base_live'    => (string) $pair['base_live'],
					'base_staging' => (string) $pair['base_staging'],
					'base_origin'  => (string) $pair['base_origin'],
					'base_extra'   => $prepared['base_extra_kept'],
				),
				AB_MCP_Sync_Pairs::snapshot_hash( AB_MCP_Sync_Pairs::snapshot( (int) $pair_id ) )
			);
			if ( is_wp_error( $rebased ) ) {
				return $rebased;
			}
		}
		$set = AB_MCP_Sync_Pairs::set_state( (int) $pair_id, 'residual', AB_MCP_Sync_Pairs::snapshot_hash( AB_MCP_Sync_Pairs::snapshot( (int) $pair_id ) ) );
		return is_wp_error( $set ) ? $set : true;
	}

	/**
	 * What a step says where the pair of its unit did not become a rest
	 * (unit_rest(), C1).
	 *
	 * @param WP_Error $error The answer of the pairs.
	 * @return string
	 */
	private static function unit_rest_failed( WP_Error $error ) {
		/* translators: %s: the error of the object pairs (one or more whole sentences). */
		return sprintf( __( 'Its pair could not be kept as a rest: a later run could make it again, so align the pair by hand (wp_site_pairs) before another run (%s)', 'alphabridge-mcp' ), $error->get_error_message() );
	}

	/**
	 * A rest the run left: a new object the way back does not remove.
	 *
	 * @param array $item    kind, staging_ref.
	 * @param int   $live_id The object here.
	 * @return array
	 */
	private static function rest( array $item, $live_id ) {
		return array(
			'kind'        => (string) $item['kind'],
			'live_ref'    => (string) $live_id,
			'staging_ref' => (string) $item['staging_ref'],
			'way'         => __( 'Made by the run and not removed by it: remove it by hand in wp-admin where it should go; its pair is residual until wp_site_pairs confirms a new alignment or discards it.', 'alphabridge-mcp' ),
		);
	}

	/**
	 * A finding of the check before the first write, as the journal keeps it:
	 * beside its words the code of the refusal and, only where a rule of the
	 * object itself refused it, the key of that lock with its facts
	 * (AB_MCP_Sync_Post_Writer::locked()), so that what goes by the cause
	 * never reads it from a sentence.
	 *
	 * @param array         $item    Item.
	 * @param string        $message Message.
	 * @param WP_Error|null $refused The refusal, where one gave the message.
	 * @return array
	 */
	private static function finding( array $item, $message, $refused = null ) {
		$data = is_wp_error( $refused ) && 'ab_mcp_sync_locked' === $refused->get_error_code() ? (array) $refused->get_error_data() : array();
		return array(
			'seq'         => (int) $item['seq'],
			'kind'        => (string) $item['kind'],
			'staging_ref' => (string) $item['staging_ref'],
			'live_ref'    => isset( $item['live_ref'] ) ? $item['live_ref'] : null,
			'message'     => AB_MCP_Sync_Post_Writer::stored( $message ),
		) + ( is_wp_error( $refused ) ? array( 'code' => (string) $refused->get_error_code() ) : array() )
			+ ( is_string( $data['lock']['key'] ?? null ) ? array( 'lock' => $data['lock']['key'] ) : array() )
			+ ( is_array( $data['facts'] ?? null ) ? array( 'facts' => array_map( 'strval', $data['facts'] ) ) : array() );
	}

	/**
	 * The check failed: the step failed, the run closed as aborted, the
	 * booking given back; nothing was written.
	 *
	 * @param array  $run     Run.
	 * @param array  $step    Step.
	 * @param string $message Why.
	 * @param array  $result  The result so far.
	 * @return array|WP_Error
	 */
	private static function abort_at( array $run, array $step, $message, array $result ) {
		$result['message'] = AB_MCP_Sync_Post_Writer::stored( $message );
		unset( $result['cursor'] );
		AB_MCP_Sync_Run::update_step( (int) $run['run_id'], (int) $step['seq'], array( 'state' => 'failed', 'result' => $result ), 'planned' );
		$moved = AB_MCP_Sync_Run::set_state( (int) $run['run_id'], 'open', 'closed_aborted' );
		if ( is_wp_error( $moved ) ) {
			return $moved;
		}
		AB_MCP_Store_Budget::release( (int) $run['run_id'] );
		return array( 'next' => $message );
	}

	/**
	 * A step that failed before it wrote anything.
	 *
	 * @param int        $run_id  Run.
	 * @param int        $seq     Step.
	 * @param string     $from    The state read.
	 * @param string     $message Why, one or more whole sentences in the
	 *                            language of the site (a diagnosis of the
	 *                            journal, compared with nothing).
	 * @param array|null $journal Journal, where there is one.
	 * @param bool       $again   A step of a way back that laid nothing in
	 *                            and read nothing it could not read again
	 *                            (revert_out()): marked again, so the step
	 *                            it takes back stays open for a later way
	 *                            back (AB_MCP_Sync_Revert::takes_back()).
	 * @param array|null $left    Where a rule of the object itself refused it
	 *                            and nothing else hangs on it, finding(), so
	 *                            that only its piece stays behind.
	 * @param string     $for     Of one marked again, what it waits for
	 *                            (stays_for()), '' for nothing a person is
	 *                            told by its name.
	 * @param array      $uses    Of one that waits for its uses, what uses it
	 *                            (stays_at()).
	 * @return array|WP_Error
	 */
	private static function fail_step( $run_id, $seq, $from, $message, $journal = null, $again = false, $left = null, $for = '', array $uses = array() ) {
		/* translators: %s: why, one or more whole sentences. */
		$why = sprintf( __( 'Not written: %s', 'alphabridge-mcp' ), $message );
		$set = array(
			'state'  => 'failed',
			'result' => array( 'message' => AB_MCP_Sync_Post_Writer::stored( $why ) ) + ( $again ? array( 'again' => true ) : array() ) + ( '' === $for ? array() : array( 'for' => $for ) ) + ( array() === $uses ? array() : array( 'uses' => $uses ) ) + ( null === $left ? array() : array( 'left' => $left ) ),
		);
		if ( null !== $journal ) {
			$set['parts'] = $journal;
		}
		$done = AB_MCP_Sync_Run::update_step( $run_id, $seq, $set, $from );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		AB_MCP_Sync_Run::touch( $run_id );
		return array( 'next' => $why . ' ' . __( 'The steps that depend on this object are skipped.', 'alphabridge-mcp' ) . ' The run goes on with the next step (action=next).' );
	}

	/**
	 * The names of the parts of one or more states as current() reads them:
	 * the row, meta:<key> for every key, terms:<taxonomy> for every
	 * taxonomy, whether the plan names them or not (Codex round 15).
	 *
	 * @param array ...$states current() of the post.
	 * @return string[]
	 */
	private static function part_names( array ...$states ) {
		$names = array( 'row' => true );
		foreach ( $states as $state ) {
			foreach ( isset( $state['meta'] ) && is_array( $state['meta'] ) ? $state['meta'] : array() as $row ) {
				$names[ 'meta:' . (string) $row['key'] ] = true;
			}
			foreach ( isset( $state['terms'] ) && is_array( $state['terms'] ) ? $state['terms'] : array() as $term ) {
				$names[ 'terms:' . (string) $term['taxonomy'] ] = true;
			}
			// The fields of the rows a kind shares with other objects (branch
			// 11, decision 24: a position of a menu, an instance of a widget,
			// an area of sidebars_widgets, the rest of such a row), each a part
			// of the state by its name: what changed besides is another hand's.
			foreach ( isset( $state['parts'] ) && is_array( $state['parts'] ) ? $state['parts'] : array() as $name => $unused ) {
				$names[ (string) $name ] = true;
			}
		}
		return array_keys( $names );
	}

	/**
	 * Whether the journal holds the row of a new post or page in two parts:
	 * made as a draft, published last (AB_MCP_Sync_Post_Writer::draft_first()).
	 *
	 * @param array $journal Journal.
	 * @return bool
	 */
	private static function splits( array $journal ) {
		return AB_MCP_Sync_Post_Writer::ROW_DRAFT === ( $journal['parts'][0]['part'] ?? null );
	}

	/**
	 * part_names() with the row as the journal names it (splits()).
	 *
	 * @param array $journal   Journal.
	 * @param array ...$states current() of the post.
	 * @return string[]
	 */
	private static function names_in( array $journal, array ...$states ) {
		$names = self::part_names( ...$states );
		return self::splits( $journal ) ? array_merge( array( AB_MCP_Sync_Post_Writer::ROW_DRAFT, AB_MCP_Sync_Post_Writer::STATUS ), array_diff( $names, array( 'row' ) ) ) : $names;
	}

	/**
	 * Whether a refusal within the step concerns its piece alone: a rule of
	 * the piece (AB_MCP_Transfer_Held::LOCKS), a change of it by another hand
	 * right before the call, or a right at one of its fields.
	 *
	 * @param WP_Error $error The refusal.
	 * @param string   $name  The part of the call, '' for none.
	 * @return bool
	 */
	private static function of_piece( WP_Error $error, $name ) {
		require_once dirname( __DIR__ ) . '/class-transfer-held.php';
		$code = $error->get_error_code();
		return AB_MCP_Sync_Write::CHANGED === $code || ( 'ab_mcp_sync_rights' === $code && 0 === strpos( $name, 'meta:' ) ) || AB_MCP_Transfer_Held::refused( $error );
	}

	/**
	 * The first part, outside the parts of the journal, that a call changed
	 * between two reads of the whole state (part_names(): every key and
	 * taxonomy, planned or not), other than what the row call was to write
	 * besides the row ($named, with_row()); null where none. A field a plugin
	 * wrote into a new post with its row ($new, write_parts()) is none, but
	 * the featured image and the template (CORE_META): its key goes into
	 * $site.
	 *
	 * @param array      $journal Journal.
	 * @param array|null $before  current() before the call; null for no object yet.
	 * @param array      $after   current() after the call.
	 * @param array      $named   part => hash the call was to write besides its own part.
	 * @param string     $w       The write side of the kind (writer()).
	 * @param bool       $new     Whether it is a new post or page.
	 * @param string[]   $site    Set: the keys this site wrote into it itself.
	 * @return string|null
	 */
	private static function changed_besides( array $journal, $before, array $after, array $named, $w, $new, array &$site ) {
		$journaled = array();
		foreach ( $journal['parts'] as $part ) {
			$journaled[ (string) $part['part'] ] = true;
		}
		foreach ( self::names_in( $journal, is_array( $before ) ? $before : array(), $after ) as $name ) {
			if ( isset( $journaled[ $name ] ) ) {
				continue;
			}
			$now = $w::part_hash( $after, $name );
			if ( ! self::changed( $w::part_hash( $before, $name ), $now ) ) {
				continue;
			}
			if ( isset( $named[ $name ] ) && null !== $now && hash_equals( (string) $named[ $name ], (string) $now ) ) {
				continue;
			}
			if ( $new && 0 === strpos( $name, 'meta:' ) && ! in_array( substr( $name, 5 ), AB_MCP_Sync_Post_Writer::CORE_META, true ) ) {
				$site[] = substr( $name, 5 );
				continue;
			}
			return $name;
		}
		return null;
	}

	/**
	 * The note of a part that reads other than the backup after the parts
	 * went back (put_back(), the check after), one whole sentence per case.
	 *
	 * @param string $name     The part.
	 * @param bool   $unread   Whether it could not be read.
	 * @param bool   $restored Whether it was put back (else read as the backup).
	 * @return string
	 */
	private static function unclear_after( $name, $unread, $restored ) {
		if ( $unread ) {
			return $restored
				/* translators: %s: name of the part, as the tools name it (row, meta:…, terms:…). */
				? sprintf( __( 'The part %s reads other than the backup after the parts went back (it could not be read): a side effect of the core or a hook of this site changed it after it was put back. Check the object in wp-admin.', 'alphabridge-mcp' ), $name )
				/* translators: %s: name of the part, as the tools name it (row, meta:…, terms:…). */
				: sprintf( __( 'The part %s reads other than the backup after the parts went back (it could not be read): a side effect of the core or a hook of this site changed it after it was read as the backup. Check the object in wp-admin.', 'alphabridge-mcp' ), $name );
		}
		return $restored
			/* translators: %s: name of the part, as the tools name it (row, meta:…, terms:…). */
			? sprintf( __( 'The part %s reads other than the backup after the parts went back: a side effect of the core or a hook of this site changed it after it was put back. Check the object in wp-admin.', 'alphabridge-mcp' ), $name )
			/* translators: %s: name of the part, as the tools name it (row, meta:…, terms:…). */
			: sprintf( __( 'The part %s reads other than the backup after the parts went back: a side effect of the core or a hook of this site changed it after it was read as the backup. Check the object in wp-admin.', 'alphabridge-mcp' ), $name );
	}

	/**
	 * Why a group of parts that go back only together may not (together()):
	 * a member of the journal that the way back leaves by its rule (decide():
	 * not the step's own, changed since, never read back), that this account
	 * may not put back (restore_right()), or a row its writer leaves
	 * (row_held()); null where every member goes back or is as the backup
	 * already.
	 *
	 * @param array      $parts   The parts of the journal.
	 * @param string[]   $members The group.
	 * @param array|null $seen    current() as read now.
	 * @param array      $backup  current() of the backup.
	 * @param int        $live_id The object.
	 * @param string     $w       The write side of the kind.
	 * @param array      $journal The journal of the step, where the files go back after this (files_held(); its rule restore_right() reads the files it moved into the backup).
	 * @param string     $stays   Set where not: decide() (stays).
	 * @return string|null Why not, as one or more whole sentences.
	 */
	private static function group_refusal( array $parts, array $members, $seen, array $backup, $live_id, $w, array $journal = array(), &$stays = 'failed' ) {
		// One the step did not write counts as well: its own state is the one before.
		foreach ( array_diff( $members, array_filter( array_column( $parts, 'part' ), 'is_string' ) ) as $member ) {
			$parts[] = array(
				'part'      => $member,
				'own'       => true,
				'own_after' => $w::part_hash( $backup, $member ),
			);
		}
		foreach ( $parts as $part ) {
			$member = is_string( $part['part'] ) ? $part['part'] : '';
			if ( ! in_array( $member, $members, true ) ) {
				continue;
			}
			$decided = self::decide( $part, null === $seen ? null : $w::part_hash( $seen, $member ), (string) $w::part_hash( $backup, $member ) );
			if ( 'left' === $decided['state'] ) {
				$stays = $decided['stays'] ?? 'failed';
				/* translators: 1: name of the part, as the tools name it (meta:…), 2: why, one or more whole sentences. */
				return sprintf( __( 'The part %1$s does not go back. %2$s', 'alphabridge-mcp' ), $member, (string) $decided['why'] );
			}
			if ( 'put_back' === $decided['state'] ) {
				$may = $w::restore_right( $member, $live_id, $backup, is_array( $seen ) ? $seen : array(), $journal );
				if ( true !== $may ) {
					/* translators: 1: name of the part, as the tools name it (meta:…), 2: what this account may not do, a whole sentence in the language of the site with its capability. */
					return sprintf( __( 'The part %1$s does not go back. %2$s', 'alphabridge-mcp' ), $member, (string) $may );
				}
				$now  = 'row' === $member && is_array( $seen ) ? AB_MCP_Sync_Run::now() : null;
				$held = null === $now ? null : $w::row_held( $live_id, $backup['row'], $seen, $now );
				if ( null !== $held ) {
					/* translators: 1: name of the part, as the tools name it (meta:…), 2: why, one or more whole sentences. */
					return sprintf( __( 'The part %1$s does not go back. %2$s', 'alphabridge-mcp' ), $member, is_wp_error( $held ) ? $held->get_error_message() : $held['note'] );
				}
			}
		}
		return null;
	}

	/**
	 * The first file whose state differs between two readings of the files
	 * of an object (AB_MCP_Sync_Attachment_Writer::files_state(): path =>
	 * absent, SHA-256 and size, or what else lies there); null where none.
	 *
	 * @param array $before A reading.
	 * @param array $after  A later one.
	 * @return string|null The path.
	 */
	private static function changed_file( array $before, array $after ) {
		foreach ( array_unique( array_merge( array_map( 'strval', array_keys( $before ) ), array_map( 'strval', array_keys( $after ) ) ) ) as $path ) {
			if ( ( $before[ $path ] ?? null ) !== ( $after[ $path ] ?? null ) ) {
				return (string) $path;
			}
		}
		return null;
	}

	/**
	 * Whether a part of the journal is marked as changed by another hand
	 * (foreign), the mark that deviates its object (Codex round 8).
	 *
	 * @param array $journal Journal.
	 * @return bool
	 */
	private static function marked_foreign( array $journal ) {
		foreach ( isset( $journal['parts'] ) && is_array( $journal['parts'] ) ? $journal['parts'] : array() as $part ) {
			if ( is_array( $part ) && ! empty( $part['foreign'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The journal of a step whose request ended the step itself (done,
	 * deviated, failed; not interrupted), marked so (settled): a part still
	 * planned was never reached, so the step did not write it; it stands as
	 * not_reached, a description (Codex round 4). Only the journal of a step
	 * whose request ended before (interrupted) lacks the mark and keeps
	 * parts planned: never read back, so never put back (decide()); the
	 * answer names their value before.
	 *
	 * @param array $journal Journal.
	 * @return array
	 */
	private static function settled( array $journal ) {
		$journal['settled'] = true;
		foreach ( $journal['parts'] as $k => $part ) {
			if ( 'planned' === $part['state'] ) {
				$journal['parts'][ $k ]['state'] = 'not_reached';
			}
		}
		return $journal;
	}

	/**
	 * @param string   $state   done, failed, restored, unclear.
	 * @param string   $message Message.
	 * @param array    $journal Journal.
	 * @param int|null $live_id Post.
	 * @return array
	 */
	private static function outcome( $state, $message, array $journal, $live_id ) {
		return array(
			'state'   => $state,
			'message' => $message,
			'journal' => $journal,
			'live_id' => $live_id,
		);
	}

	/**
	 * The answer of a call (decision 32).
	 *
	 * @param array      $run     Run as it is now.
	 * @param array|null $step    The step that ran.
	 * @param float      $started When the call began.
	 * @param string     $next    What to do next.
	 * @return array|WP_Error
	 */
	private static function answer( array $run, $step, $started, $next ) {
		$shown = AB_MCP_Sync_Run::shown( $run );
		if ( is_wp_error( $shown ) ) {
			return $shown;
		}
		$out = array(
			'run_id'    => (int) $run['run_id'],
			'type'      => $run['type'],
			'state'     => $run['state'],
			'step'      => null,
			// Kept in the shape of an answer: a lock another request holds
			// refuses the whole call (ab_mcp_sync_run_busy), so an answer is
			// never busy (the decision of 07.11.2026 evening, Variante A).
			'busy'      => false,
			'remaining' => array(
				'planned' => $shown['counts']['planned'],
				'seconds' => max( 0, (int) ( self::$work + self::RESERVE - ( self::now() - $started ) ) ),
			),
			'counts'    => $shown['counts'],
			'rests'     => $shown['rests'],
			'calls'     => $shown['calls'],
			'duration'  => $shown['duration'],
			'next'      => (string) $next,
		);
		if ( is_array( $step ) ) {
			foreach ( $shown['steps'] as $one ) {
				if ( $one['seq'] === (int) $step['seq'] ) {
					$out['step'] = $one;
				}
			}
		}
		return $out;
	}

	/**
	 * The error log of the site, debug.log of wp-content (where WP_DEBUG_LOG
	 * writes it; a log WP_DEBUG_LOG names elsewhere is not read, GRENZEN-
	 * LAUF.md): its path where it is a readable file, null otherwise.
	 *
	 * @return string|null
	 */
	private static function error_log_path() {
		$log = WP_CONTENT_DIR . '/debug.log';
		return is_file( $log ) && is_readable( $log ) ? $log : null;
	}

	/**
	 * The mark of the error log at the check before the run: its size in
	 * bytes, from which the verification counts the lines it gained
	 * (error_log_lines_since()); 0 where there is no log yet (one made since
	 * is new whole); null where there is one that cannot be measured. Pro takes
	 * it before and after a swap it takes back (log of its step, log_spans()).
	 *
	 * @return array{bytes:int}|null
	 */
	public static function error_log_mark() {
		$path = self::error_log_path();
		if ( null === $path ) {
			return array( 'bytes' => 0 );
		}
		clearstatcache( true, $path );
		$size = @filesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a log that cannot be measured is none.
		return false === $size ? null : array( 'bytes' => (int) $size );
	}

	/**
	 * The spans of the error log that lie within a swap the run took back at
	 * once (log of its step: the size of the log before the swap and after the
	 * last test request): what the new version wrote there is over and says
	 * nothing of the site after the run.
	 *
	 * @param array[] $steps The steps of the run.
	 * @return int[][]
	 */
	private static function log_spans( array $steps ): array {
		$out = array();
		foreach ( $steps as $one ) {
			$span = $one['result']['log'] ?? null;
			if ( 'write' === ( $one['op'] ?? null ) && is_array( $span ) && is_int( $span[0] ?? null ) && is_int( $span[1] ?? null ) && $span[0] < $span[1] ) {
				$out[] = array( $span[0], $span[1] );
			}
		}
		return $out;
	}

	/**
	 * The lines a log gained since a byte mark: read from the mark on in
	 * chunks of LOG_CHUNK bytes, the line ends counted, at most $max bytes in
	 * one call (GitHub Codex round 4 on free#137, P2: file() loaded the whole
	 * log, and a log of 300 MiB ended the run on a fatal error). A log
	 * smaller than the mark was rotated or emptied in between: it is counted
	 * from its start, and said so (rotated), since its lines cannot be told
	 * from lines the run added. Where the span to read passes $max, the
	 * count stops there and says so (capped): never «no new line». A read
	 * that fails before the end (fread() false) is said so as well (failed:
	 * counted up to there, not to the end; Codex round 22 of branch 8:
	 * before, it passed as the end of the file, and «no new line» could
	 * follow a read that failed at once); a file that cannot be opened or
	 * sought gives null. fatal says whether one of these lines is a fatal
	 * error as PHP writes it (its time, then PHP Fatal error: or PHP Parse
	 * error:, at the start of the line); nothing else of a line is kept.
	 * What lies in $skip is passed over: lines of a version a swap put live and
	 * took back at once, whose error is over (log_spans()). Only in a log that
	 * still holds all of it; in one made anew since, every line counts.
	 *
	 * @param string $path The log.
	 * @param int    $from The mark: bytes the log had at the check.
	 * @param int    $max  Bytes to read at most.
	 * @param int[][] $skip Spans passed over: first byte, byte after the last.
	 * @return array{lines:int,fatal:bool,capped:bool,rotated:bool,failed:bool,bytes:int}|null Null where the log cannot be read.
	 */
	public static function error_log_lines_since( $path, $from, $max, array $skip = array() ) {
		$size = is_file( $path ) && is_readable( $path ) ? @filesize( $path ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $size ) {
			return null;
		}
		$from    = max( 0, (int) $from );
		$rotated = false;
		if ( (int) $size < max( array( $from, ...array_column( $skip, 1 ) ) ) ) {
			$rotated = true;
			$from    = 0;
			$skip    = array();
		}
		sort( $skip );
		$handle = @fopen( $path, 'rb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- read in chunks, bounded.
		if ( false === $handle ) {
			return null;
		}
		$lines  = 0;
		$fatal  = false;
		$head   = '';
		$read   = 0;
		$capped = false;
		$failed = false;
		try {
			if ( $from > 0 && 0 !== fseek( $handle, $from ) ) {
				return null;
			}
			$at = $from;
			while ( $read < (int) $max ) {
				$next = array_values( array_filter( $skip, static fn( array $span ): bool => $span[1] > $at ) )[0] ?? null;
				if ( null !== $next && $next[0] <= $at ) {
					$at   = (int) $next[1];
					$head = '';
					if ( 0 !== fseek( $handle, $at ) ) {
						return null;
					}
					continue;
				}
				$chunk = fread( $handle, (int) min( self::LOG_CHUNK, (int) $max - $read, null === $next ? self::LOG_CHUNK : $next[0] - $at ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
				if ( false === $chunk ) {
					// A read that failed is no end of the file: counted up to
					// here only, said so (fail closed).
					$failed = true;
					break;
				}
				if ( '' === $chunk ) {
					break;
				}
				$read  += strlen( $chunk );
				$at    += strlen( $chunk );
				$lines += substr_count( $chunk, "\n" );
				// The whole lines so far; of the last one, which the next chunk ends, its head.
				$text  = $head . $chunk;
				$end   = strrpos( $text, "\n" );
				$fatal = $fatal || ( false !== $end && 1 === preg_match( '/^\[[^\]\n]{1,64}\] PHP (?:Fatal|Parse) error:/m', substr( $text, 0, $end ) ) );
				$head  = substr( $text, false === $end ? 0 : $end + 1, 256 );
			}
			// Read up to the cap with more of the log behind it: not counted to its end.
			$capped = $read >= (int) $max && $at < (int) $size;
		} finally {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
		return array(
			'lines'   => $lines,
			'fatal'   => $fatal,
			'capped'  => $capped,
			'rotated' => $rotated,
			'failed'  => $failed,
			'bytes'   => (int) $size,
		);
	}

	/**
	 * The answer of a published object's address: its status and body.
	 *
	 * @param string $url     Address.
	 * @param int    $timeout Seconds.
	 * @return array{status:int|null,body:string}
	 */
	private static function probe( $url, $timeout = 10 ) {
		if ( null !== self::$probe ) {
			$answer = call_user_func( self::$probe, (string) $url );
			if ( is_array( $answer ) ) {
				return array(
					'status' => isset( $answer['status'] ) && null !== $answer['status'] ? (int) $answer['status'] : null,
					'body'   => isset( $answer['body'] ) ? (string) $answer['body'] : '',
				);
			}
			return array(
				'status' => null === $answer ? null : (int) $answer,
				'body'   => '',
			);
		}
		$answer = wp_remote_get(
			(string) $url,
			array(
				'timeout'     => $timeout,
				'redirection' => 0,
				'sslverify'   => false,
			)
		);
		if ( is_wp_error( $answer ) ) {
			return array(
				'status' => null,
				'body'   => '',
			);
		}
		return array(
			'status' => (int) wp_remote_retrieve_response_code( $answer ),
			'body'   => (string) wp_remote_retrieve_body( $answer ),
		);
	}

	/**
	 * @return float Seconds.
	 */
	public static function now() {
		return null !== self::$clock ? (float) call_user_func( self::$clock ) : microtime( true );
	}

	/**
	 * Registers each kind of WRITERS with its class (AB_MCP_Sync_Writers), as
	 * this file loads: post by the types the class of this plugin writes
	 * (AB_MCP_Sync_Post_Writer::TYPES: post and page; Zweig 7 of the move), so
	 * another plugin registers its types of the kind by subtype; every other
	 * kind whole. A refusal is not answered here: register() notes it for
	 * AB_MCP_Sync_Writers::refused(), and SyncWritersTest holds all.
	 */
	public static function register_writers() {
		foreach ( self::WRITERS as $kind => $writer ) {
			AB_MCP_Sync_Writers::register( $kind, 'post' === $kind ? AB_MCP_Sync_Post_Writer::TYPES : AB_MCP_Sync_Writers::WHOLE, $writer );
		}
	}
}

// What lies in the trash of the staging site (AB_MCP_Sync_Out), before the
// action below, at which another plugin admits its entrance.
require_once __DIR__ . '/class-sync-out.php';

// The write side of this plugin, loaded here with its registration (D5 of
// the seam): the files of the writers, then each kind of WRITERS with its
// class, post by its types, every other kind whole, as the file loads
// (register_writers()). Then the action
// ab_mcp_sync_writers, at which another plugin registers its writers after
// these and reads a refusal from the answer of AB_MCP_Sync_Writers::register()
// or from AB_MCP_Sync_Writers::refused(). The engine loads inside functions
// (AB_MCP_Transfer::load(), the staging tools, AB_MCP_Sync_Push,
// AB_MCP_Sync_Revert and, for the report, AB_MCP_Sync_Single::written()),
// after the plugins, so a callback hooked as a plugin
// loads is there in time (SyncWritersLoadTimeTest, for each entrance). The
// first access to the engine is the deadline for the hook of another plugin:
// a callback hooked later, or after a plugin that asks the engine as it loads
// (AB_MCP_Transfer::status()), misses the action, and its kinds are missing.
require_once __DIR__ . '/class-sync-post-writer.php';
require_once __DIR__ . '/class-sync-attachment-writer.php';
AB_MCP_Sync_Engine::register_writers();
do_action( 'ab_mcp_sync_writers' );
