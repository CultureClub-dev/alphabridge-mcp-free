<?php
/**
 * wp_site_revert on the production site (Z8, decisions 15, 18, 20 and 23 of
 * the plan of 01.11.2026; branch 8): the way back for what a run wrote,
 * pair by pair, byte for byte conditional.
 *
 * ACTIONS. plan (the confirmation in the same call, decision 15): the run
 * (run_id; without it, the run of this site that is not closed) and the
 * steps to take back (steps: the seqs of its write steps; without them,
 * every step that wrote). Without confirm_token the call answers with the
 * preview and the token; with it, the way back begins: for a run that is
 * open or interrupted, the same run moves to reverting (one atomic change
 * of state on the state read, decision 15) and its steps of the way back
 * are added, both in one transaction of the database, so the run is
 * reverting with all of them or stays as it was (GitHub Codex round 2 of
 * branch 8, P1); for a closed run, a run of the type revert is made, with
 * all its steps or not at all (one run per site, decision 15: another run
 * that is not closed refuses it). The
 * state the token is bound to is the SHA-256 over the run, the steps, the
 * print of the pair of sites and the hashes of the objects as they are
 * now. next runs one step of the way back (one pair, under the lock);
 * status shows the run.
 *
 * AN INTERRUPTED RUN (decision 18, way (b)), the same for both types of a
 * run (interrupted_plan()): where its way back had begun (a run of the type
 * revert, or the way back of the same run, of the type push), exactly that
 * way back is led on: the step the interruption left begun is tried once
 * more where it takes back a plugin, a theme or a file; any other one
 * becomes unclear and stays (nothing of it is put back again, its pair
 * unclear); the steps of the way back still planned go back one by one with
 * next, each on a fresh read (decision A), no step is added; where it had
 * not (a forward run), its way back begins as for an open run.
 *
 * ONE LOCK PER CALL: plan with the token (begin(): the way back begun, led
 * on, or a run of the way back made) and next run under the lock of the
 * write boundary from the first read of the run to the answer
 * (AB_MCP_Sync_Run::under_lock(); another request holding it refuses them as
 * busy, nothing read or changed); the plan is computed again under it and
 * compared with the plan confirmed. status and the preview read without it.
 *
 * WHAT GOES BACK (decision 23): a part only where its hash now is the hash
 * the step read back after its own call changed it (the step's own state);
 * nothing where it is the hash before; otherwise it is left and named with
 * the value it held before (value_before), the pair unclear. An object that
 * deviated within its step (a hook changed a part, a call was refused, a
 * part read back other than written; the decision of 07.11.2026) is left
 * whole, and so is a part the step never read back (an interrupted step).
 * A new object stays as a rest, its pair residual (rule 0), named in the
 * answer, unless its writer takes it out where it is still as its step left
 * it (will «out where unchanged», Z8b limit 15; AB_MCP_Sync_Engine::
 * revert_new()). An object a step remove took out (a font removed on
 * staging, Z8b limit 10) is laid in again by its writer from the backup
 * of that step (will «back in where gone»; AB_MCP_Sync_Engine::
 * revert_out()). The row goes back through wp_update_post() with the
 * backed-up dates and edit_date after the check of the status WordPress
 * would store now; meta raw and conditional; terms through
 * wp_set_object_terms(). The three limits of the way back (concept section
 * 5) are in the preview.
 *
 * THE CODE (Z8b branch 5, part E; plan Z22, Z20b, N12): a step of a run of
 * the code (a plugin or theme swapped) is planned back, shown, led on and
 * run back only through the one entrance of the code (code(): the place
 * the operations of the code in Pro fill, admit()); the core decides
 * nothing of it by itself and never calls it by a name of its class.
 * Without the entrance a run of the code is neither planned back, led on
 * nor run back, and the refusal names the way by hand; nor is a run whose
 * record does not read back, as whether it is one of the code is not
 * known (fail closed). accept (the seqs of
 * swap steps whose plugin the way back activates again, Z25) is read as a
 * list of seqs or refused (way_back(); VB-4 of Z8b branch 6), and goes to
 * the entrance as whether the step is in it; the entrance takes it into
 * the entry of the step of
 * the way back, or refuses it, and the token binds it with every other
 * argument (Z41). A run closed as checked asks the entrance for each step
 * of the code left begun (way (a), AB_MCP_Sync_Run::close_checked()); where
 * the place is empty, an interrupted run of the code and a way back of the
 * code that stands still are closed without it, nothing swapped or put back
 * (AB_MCP_Sync_Run::admin_close(), plan-olw 5.2).
 *
 * Messages are in gettext, in the language of the site as they arise (a
 * refusal, a note of the journal); each names the way. Codes, states,
 * kinds and the other values the tools name stay as they are, and no
 * translated text is compared, hashed or part of a print.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-sync-run.php';
require_once __DIR__ . '/class-sync-engine.php';
require_once __DIR__ . '/class-sync-push.php';
require_once dirname( __DIR__ ) . '/class-protected-store.php';

/**
 * Class AB_MCP_Sync_Revert
 */
final class AB_MCP_Sync_Revert {

	/** The actions. */
	const ACTIONS = array( 'plan', 'next', 'status' );

	/** The will of a new object its writer takes out where it is still as its step left it (new_will(); Z8b limit 15). */
	const OUT = 'out where unchanged';

	/**
	 * The will of a new post or page of a run its writer lays into the
	 * trash of this site where it is still as its step left it and nothing
	 * hangs on it (new_will(), AB_MCP_Sync_Post_Writer::trashes(); T2-P4,
	 * decision 3C, for every run: Thomas' word «a», 15.12.2026).
	 */
	const TRASH = 'trash where unchanged';

	/**
	 * What the way back does with an object a step remove of the run took
	 * out (Z8b limit 10: a font removed on staging, chosen by its number):
	 * its writer lays it in again from the backup of that step where its
	 * place is still empty (AB_MCP_Sync_Engine::revert_out()).
	 */
	const IN = 'back in where gone';

	/**
	 * The one entrance of the way back of the code (Z8b branch 5, part E;
	 * plan Z22, N12): the callable the operations of the code in Pro put
	 * here (admit()); no file of Free fills it. The
	 * core never calls the code by a name of its class; where nothing is
	 * here, a run of the code is neither planned back, led on nor run back
	 * (code()).
	 */
	private static $entrance = null;

	/**
	 * The limits of the way back, named with every preview (concept section
	 * 5), in the language of the site: the person sees the preview
	 * (AB_MCP_Confirm_Token, Codex round 2 of branch 13, B1).
	 *
	 * @return string[]
	 */
	private static function limits() {
		return array(
			__( 'A new object the run made stays as a rest, its pair residual (remove it by hand in wp-admin where it should go), unless the preview names it with will «out where unchanged»: then the way back takes it out where it is still as its step left it, its rows and meta first into the backup of its step, read back, and discards its pair, as before the run; otherwise it stays as a rest and the answer says why.', 'alphabridge-mcp' ),
			__( 'A new post or page the run made goes into the trash of this site where the preview names it with will «trash where unchanged»: where it is still as its step left it and nothing hangs on it that its backup does not hold (comments, menu items that name it, posts under it, the front page or the page of posts), what it holds first into the backup of its step, read back, and its pair is discarded; restore it from the trash in wp-admin where it should stay (WordPress brings it back as a draft). Otherwise, and where this site keeps no trash, it stays as a rest and the answer says why. Only a page that is the home page or the posts page now is no rest: its step stays open; choose another page under Settings → Reading first, then plan the way back again. Nor is something new that is as its step left it but still used here, as by a menu: its step stays open; once nothing here uses it any more, plan the way back again. What this site cannot take out stays as a rest.', 'alphabridge-mcp' ),
			__( 'An object the run took out (a font family or font face removed on staging, chosen by its number) is laid in again only where the preview names it with will «back in where gone»: its writer lays it in from the backup of its step where its place is still empty, and it counts as back where it then reads as before the run; otherwise it stays out, its rows in that backup, and the answer says why.', 'alphabridge-mcp' ),
			__( 'A part changed on this site since the run wrote it is left as it is and named with its value before; its pair is unclear until a person confirms a new alignment (wp_site_pairs).', 'alphabridge-mcp' ),
			__( 'An object that deviated within its step (a hook of this site changed a part, a call was refused, a part read back other than written) is never put back by itself: every part of it is left as it is and named with its value before; check it by hand in wp-admin. The same for a part the step never read back (an interrupted step).', 'alphabridge-mcp' ),
			__( 'A backed-up scheduled post whose date has passed is not put back (WordPress would publish it); it is named as «not put back, check needed»: set its date anew in wp-admin.', 'alphabridge-mcp' ),
		);
	}

	/* ------------------------------------------------ the way back of code */

	/**
	 * Put the entrance of the way back of the code, or take it away (null):
	 * the callable of the operations of the code in Pro, nothing else. Only
	 * a call of a loaded class and a method of it, public and static
	 * (array( class, method ), as code() calls it), takes the place; a
	 * function, a Closure or anything else leaves it empty (Codex round 8.1, 3).
	 *
	 * A step of a way back that leaves what it was to take back names why in
	 * its result, stays: changed, a person changed it on this site since;
	 * unread, it did not read; failed, anything else (it could not be
	 * switched on again, say). «Undo» of «Put this state live» says only
	 * changed as edited on the live site; every other step that did not go
	 * back, also one that names no reason, could not be fully undone
	 * (AB_MCP_Transfer::result_of()). A failed step that a later way back may
	 * try again is marked again in its result as well (takes_back()).
	 *
	 * @param array|null $entrance The entrance.
	 */
	public static function admit( $entrance ) {
		$call           = is_array( $entrance ) && array( 0, 1 ) === array_keys( $entrance ) && is_string( $entrance[0] ) && is_string( $entrance[1] );
		self::$entrance = $call && method_exists( $entrance[0], $entrance[1] ) && is_callable( $entrance ) ? $entrance : null;
	}

	/**
	 * Whether the place of the entrance is taken (admit()), read and nothing
	 * else: the one decision of the close without the entrance asks it first
	 * (AB_MCP_Sync_Run::admin_close()), by the place, never by a code of an
	 * error (ab_mcp_sync_revert_code comes with an entrance loaded too).
	 *
	 * @return bool
	 */
	public static function loaded() {
		return null !== self::$entrance;
	}

	/**
	 * Whether a step is one of the code, and what its entrance answers
	 * (Z22, N12), in one line as item() of the operations of the code decides it:
	 * null where the plan of the run that wrote holds no key code (a run of
	 * the contents: the core goes on as before); the refusal where it holds
	 * one and no entrance is here, nothing planned, written or closed
	 * (closed as checked neither); else the answer of the entrance, for
	 * continue only one with shown and live or a refusal, any other the
	 * refusal as without the entrance (no_code()). The run
	 * that wrote and its record come from the one reader
	 * (AB_MCP_Sync_Run::wrote()), never from what a step names (rest of B4):
	 * a record of the run or of the run that wrote that does not read back,
	 * a plan that is none or a run of the way back that names none is its
	 * refusal (not known, fail closed).
	 *
	 * @param string $at     plan (a write step, for the preview), continue (a step of the way back still open, for the preview of its continuation), revert (the step of the way back runs) or checked (a step left begun of a run closed as checked, way (a)).
	 * @param array  $run    The run.
	 * @param array  $step   The step.
	 * @param bool   $accept plan: the step is in accept (the entrance decides whether it takes it).
	 * @return mixed|null|WP_Error
	 */
	public static function code( $at, array $run, array $step, $accept = false ) {
		$took = AB_MCP_Sync_Run::wrote( $run );
		if ( is_wp_error( $took ) || ! array_key_exists( 'code', $took['record']['plan'] ) ) {
			return is_wp_error( $took ) ? $took : null;
		}
		$id      = $took['run'];
		$forward = $took['record'];
		if ( null === self::$entrance ) {
			return self::no_code( $id, $run );
		}
		$answer = call_user_func( self::$entrance, $at, $run, $step, $forward, $accept );
		// continue: only an answer continuation() reads goes on, shown with
		// live (an array), or a refusal; any other is refused as without the
		// entrance, never an error of PHP (Codex round 8.1, 3; its
		// confirmation, B2).
		$read = is_wp_error( $answer ) || ( is_array( $answer ) && array_key_exists( 'shown', $answer ) && isset( $answer['live'] ) && is_array( $answer['live'] ) );
		return 'continue' !== $at || $read ? $answer : self::no_code( $id, $run );
	}

	/**
	 * The refusal of a run of the code where the way back has no entrance
	 * of the code (code()): none is loaded, or the one there gave an answer
	 * continuation() cannot read. Where the one decision of the close
	 * without the entrance (AB_MCP_Sync_Run::admin_close()), on the run
	 * asked and its steps as read now, says the run is closed so (z1, z2),
	 * the refusal names «Close as checked» as well; on an error of that
	 * reading, or any other answer, it does not.
	 *
	 * @param int   $id  The run that wrote.
	 * @param array $run The run asked.
	 * @return WP_Error ab_mcp_sync_revert_code.
	 */
	private static function no_code( $id, array $run ) {
		$named = AB_MCP_Protected_Store::named_by_swap();
		/* translators: 1: run number, 2: the folder of the marks of the protected store (absolute path). */
		$text  = sprintf( __( 'Run %1$d is a run of plugins or themes, and this installation of AlphaBridge has no way back for code (its entrance is not loaded), so none of its steps is planned or put back. Put the old version back by hand: in a shell on the server with the lines the answer of its swap named (wp_site_push action=status shows the result of that step), or in wp-admin with the version of before. Where the mark of a swap of it is still open in %2$s, its instruction there says how to put the old version back in a shell on the server.', 'alphabridge-mcp' ), $id, is_wp_error( $named ) ? 'the protected store' : $named['marks'] );
		$steps = AB_MCP_Sync_Run::steps( (int) $run['run_id'] );
		$close = is_array( $steps ) ? AB_MCP_Sync_Run::admin_close( $run, $steps ) : null;
		if ( in_array( $close, array( 'z1', 'z2' ), true ) ) {
			/* translators: %d: run number. */
			$text .= ' ' . sprintf( __( 'A person can close run %d as checked on the page AlphaBridge → Staging («Close as checked»): nothing is swapped or put back; each of its steps stays as it is, except that a step left begun becomes unclear, and its pair with it; the mark of a swap, where it is still open, and its instruction stay, and so do the backups of the run that wrote until the period of that close; then the site takes a new run again.', 'alphabridge-mcp' ), (int) $run['run_id'] );
		}
		return new WP_Error( 'ab_mcp_sync_revert_code', $text );
	}

	/* ------------------------------------------------- the confirmation */

	/**
	 * Whether a call needs the token: a strict false for next and status.
	 *
	 * @param array $a Arguments.
	 * @return bool
	 */
	public static function when( array $a ) {
		return ! ( isset( $a['action'] ) && in_array( $a['action'], array( 'next', 'status' ), true ) );
	}

	/**
	 * @param array $a Arguments.
	 * @return string|WP_Error
	 */
	public static function state( array $a ) {
		$plan = self::plan( $a );
		return is_wp_error( $plan ) ? $plan : $plan['state'];
	}

	/**
	 * @param array $a Arguments.
	 * @return array|WP_Error
	 */
	public static function preview( array $a ) {
		$plan = self::plan( $a );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		return array(
			'run_id'    => (int) $plan['run']['run_id'],
			'run_state' => $plan['run']['state'],
			'same_run'  => $plan['same_run'],
			'steps'     => $plan['shown'],
			'limits'    => self::limits(),
			'effect'    => $plan['same_run']
				? __( 'Leads this run to reverting and takes its own parts back, one pair per call (action=next; pairs of language, font and upload files several in one call where the run of the code here allows it, each a step of its own), under the lock; then it is closed as reverted, or with findings where rests or unclear parts remain.', 'alphabridge-mcp' )
				: __( 'Makes a run of the way back for these pairs of the closed run and takes their parts back, one pair per call (action=next; pairs of language, font and upload files several in one call where the run of the code here allows it, each a step of its own), under the lock; then it is closed as reverted, or with findings where rests or unclear parts remain.', 'alphabridge-mcp' ),
		);
	}

	/* ---------------------------------------------------------- the tool */

	/**
	 * wp_site_revert.
	 *
	 * @param array $a Arguments (without the token).
	 * @return array|WP_Error
	 */
	public static function call( array $a ) {
		$action = isset( $a['action'] ) ? $a['action'] : null;
		if ( 'plan' === $action ) {
			$plan = self::plan( $a );
			return is_wp_error( $plan ) ? $plan : self::confirmed( $a, $plan );
		}
		if ( ! in_array( $action, self::ACTIONS, true ) ) {
			return new WP_Error( 'ab_mcp_sync_revert_action', __( 'wp_site_revert takes action=plan (with run_id and steps; the token in the same call), next or status (with run_id). Pass one of them.', 'alphabridge-mcp' ) );
		}
		$source = AB_MCP_Sync_Proposal::source_id();
		// Without a connection only the person goes on with a way back.
		if ( is_wp_error( $source ) && ( 'next' !== $action || 'person' !== AB_MCP_Staging_Gate::connection()['kind'] || null === AB_MCP_Sync_Anchor::alone_print() ) ) {
			return $source;
		}
		if ( 'status' === $action ) {
			$run = AB_MCP_Sync_Push::own_run( $a );
			if ( is_wp_error( $run ) ) {
				return $run;
			}
			AB_MCP_Sync_Run::touch( (int) $run['run_id'], true );
			$run = AB_MCP_Sync_Run::settle( $run );
			if ( is_wp_error( $run ) ) {
				return $run;
			}
			$shown = AB_MCP_Sync_Run::shown( $run );
			if ( is_wp_error( $shown ) ) {
				return $shown;
			}
			$shown['next'] = AB_MCP_Sync_Run::way( $run );
			return $shown;
		}
		// next changes the run: under the lock of the write boundary for the
		// whole call, the run read and settled under it (the decision of
		// 07.11.2026 evening, Variante A).
		return AB_MCP_Sync_Run::under_lock(
			static function () use ( $a ) {
				$run = AB_MCP_Sync_Push::own_run( $a );
				if ( is_wp_error( $run ) ) {
					return $run;
				}
				AB_MCP_Sync_Run::touch( (int) $run['run_id'], true );
				$run = AB_MCP_Sync_Run::settle( $run );
				if ( is_wp_error( $run ) ) {
					return $run;
				}
				if ( 'interrupted' === $run['state'] ) {
					// Both ways of decision 18, for a run of the way back as well.
					return AB_MCP_Sync_Run::interrupted_refusal( $run );
				}
				if ( ! ( 'reverting' === $run['state'] || ( 'revert' === $run['type'] && 'open' === $run['state'] ) ) ) {
					return new WP_Error(
						'ab_mcp_sync_run_state',
						'revert' === $run['type']
							/* translators: 1: run number, 2: its state, as the tools name it. */
							? sprintf( __( 'The run %1$d is %2$s: no way back is running for it. Ask for its status (wp_site_push action=status); a closed run of the way back is not taken back.', 'alphabridge-mcp' ), (int) $run['run_id'], $run['state'] )
							: self::no_way_running( $run )
					);
				}
				return AB_MCP_Sync_Engine::next( $run, null );
			},
			/* translators: %d: run number. */
			sprintf( __( 'Run %d takes no step of its way back.', 'alphabridge-mcp' ), isset( $a['run_id'] ) && is_numeric( $a['run_id'] ) ? (int) $a['run_id'] : 0 )
		);
	}

	/**
	 * The refusal of action=next for a run of the type push whose way back
	 * is not running: its status, and the way back as it goes for it
	 * (reach(), left_text()), or action=plan where each step goes.
	 *
	 * @param array $run The run.
	 * @return string
	 */
	private static function no_way_running( array $run ) {
		require_once __DIR__ . '/class-sync-ai-run.php';
		if ( ! AB_MCP_Sync_AI_Run::allowed() ) {
			// In Free the person takes the pairs back on the page (N6, N4).
			/* translators: 1: run number, 2: its state, as the tools name it. */
			return sprintf( __( 'The run %1$d is %2$s: no way back is running for it. Ask for its status (wp_site_push action=status).', 'alphabridge-mcp' ), (int) $run['run_id'], $run['state'] ) . ' ' . AB_MCP_Sync_AI_Run::way_of_pairs( $run );
		}
		$left = self::left_text( $run, self::reach( $run ) );
		return null === $left
			/* translators: 1: run number, 2: its state, as the tools name it. */
			? sprintf( __( 'The run %1$d is %2$s: no way back is running for it. Ask for its status (wp_site_push action=status); action=plan with this run_id plans one.', 'alphabridge-mcp' ), (int) $run['run_id'], $run['state'] )
			/* translators: 1: run number, 2: its state, as the tools name it. */
			: sprintf( __( 'The run %1$d is %2$s: no way back is running for it. Ask for its status (wp_site_push action=status).', 'alphabridge-mcp' ), (int) $run['run_id'], $run['state'] ) . ' ' . $left;
	}

	/* -------------------------------------------- a person in wp-admin */

	/**
	 * The way back of a closed run as a person plans it on the page
	 * «Staging» (Z8, decision 35 of the plan, branch 12: «Rückweg je Paar
	 * mit Nonce»): the same plan() as the tool, for a run of the type push
	 * that is closed, whoever made it (a closed run runs no more, and the
	 * way back is a run of its own, made for the person: decision 15). The
	 * run read and settled here, as plan() does for the tool; a run that is
	 * not closed goes back over the connection that made it (wp_site_revert),
	 * or is aborted first. steps as the tool takes it: one seq for one pair;
	 * accept as the tool takes it, passed as given (F5 of «Pro-Klick»: the
	 * Undo of «Put this state live» passes the numbers its entrance names).
	 *
	 * @param array $a run_id; steps and accept (optional).
	 * @return array|WP_Error As plan() returns it.
	 */
	public static function plan_for_person( array $a ) {
		$run_id = isset( $a['run_id'] ) && is_numeric( $a['run_id'] ) ? (int) $a['run_id'] : 0;
		if ( $run_id < 1 ) {
			return new WP_Error( 'ab_mcp_sync_push_run', __( 'Pass run_id, the run whose pairs go back.', 'alphabridge-mcp' ) );
		}
		$run = AB_MCP_Sync_Run::get( $run_id );
		if ( ! is_array( $run ) ) {
			return is_wp_error( $run ) ? $run : AB_MCP_Sync_Run::unknown( $run_id );
		}
		$run = AB_MCP_Sync_Run::settle( $run );
		if ( is_wp_error( $run ) ) {
			return $run;
		}
		if ( 'push' !== $run['type'] || ! in_array( $run['state'], AB_MCP_Sync_Schema::CLOSED, true ) ) {
			/* translators: 1: run number, 2: its state, 3: its type (push or revert), both as the tools name them. */
			return new WP_Error( 'ab_mcp_sync_revert_person', sprintf( __( 'Run %1$d is %2$s (%3$s): on the page AlphaBridge → Staging a person takes back the pairs of a closed run that wrote. An open run is aborted first (or goes back over the connection that made it, wp_site_revert), an interrupted one is closed as checked first, and a run of the way back is not taken back.', 'alphabridge-mcp' ), $run_id, $run['state'], $run['type'] ) );
		}
		$args = array(
			'action' => 'plan',
			'run_id' => $run_id,
		);
		if ( isset( $a['steps'] ) ) {
			$args['steps'] = $a['steps'];
		}
		if ( isset( $a['accept'] ) ) {
			$args['accept'] = $a['accept'];
		}
		return self::plan( $args, $run );
	}

	/**
	 * Begin the way back a person confirmed on the page «Staging»: the plan
	 * computed again (plan_for_person()) and compared with the state the
	 * page showed, as a token binds it for the tool; then begin(), the same
	 * as the tool's, under the lock of the write boundary, which computes it
	 * once more under the lock. The run of the way back belongs to the
	 * person (their account, the connection of wp-admin), who goes on with
	 * it as the tool does (call() with action=next).
	 *
	 * @param array  $a         run_id, steps, accept (plan_for_person()).
	 * @param string $state     The state of the plan the person saw.
	 * @param bool   $confirmed True only after the nonce of the form was checked in wp-admin.
	 * @return array|WP_Error As begin() returns it.
	 */
	public static function begin_for_person( array $a, $state, $confirmed ) {
		if ( true !== $confirmed ) {
			return new WP_Error( 'ab_mcp_sync_run_unconfirmed', __( 'A way back begins on the page AlphaBridge → Staging only from its form: pass true only for a request whose nonce was checked there.', 'alphabridge-mcp' ) );
		}
		$plan = self::plan_for_person( $a );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		if ( ! is_string( $state ) || ! hash_equals( (string) $plan['state'], $state ) ) {
			/* translators: %d: run number. */
			return new WP_Error( 'ab_mcp_sync_revert_changed', sprintf( __( 'The way back of run %d does not begin: the run or an object of this site changed since the page was loaded, so what it showed is not the plan as it is now. Nothing was written. Load the page AlphaBridge → Staging again and look at the pair once more.', 'alphabridge-mcp' ), (int) $plan['run']['run_id'] ) );
		}
		$args = array(
			'action' => 'plan',
			'run_id' => (int) $plan['run']['run_id'],
		);
		if ( isset( $a['steps'] ) ) {
			$args['steps'] = $a['steps'];
		}
		if ( isset( $a['accept'] ) ) {
			$args['accept'] = $a['accept'];
		}
		return self::begin( $plan, $args );
	}

	/* ------------------------------------------------------------ plan */

	/**
	 * The plan of the way back, read fresh. Without a connection only for the
	 * person: over the source the run carries, bound to the print of this site
	 * on its own (AB_MCP_Sync_Anchor::alone_print()) in the place of that of
	 * the pair.
	 *
	 * @param array      $a   Arguments.
	 * @param array|null $run The run as read and settled under the lock of
	 *                        the call (begin(): the plan computed again for
	 *                        it); null to read, settle and check the run here.
	 * @return array|WP_Error
	 */
	public static function plan( array $a, $run = null ) {
		if ( ! isset( $a['action'] ) || 'plan' !== $a['action'] ) {
			return new WP_Error( 'ab_mcp_sync_revert_action', __( 'wp_site_revert takes action=plan (with run_id and steps; the token in the same call), next or status (with run_id). Pass one of them.', 'alphabridge-mcp' ) );
		}
		// The tool passes no run, the person on the page passes the run it
		// read (plan_for_person()): only the tool is held in Free (F3).
		$tool   = ! is_array( $run );
		$source = AB_MCP_Sync_Proposal::source_id();
		$alone  = $tool || ! is_wp_error( $source ) ? null : AB_MCP_Sync_Anchor::alone_print( $run );
		$source = null === $alone ? $source : (string) $run['source_id'];
		if ( is_wp_error( $source ) ) {
			return $source;
		}
		$held  = $tool && AB_MCP_Sync_AI_Run::holds();
		$print = $alone ?? AB_MCP_Sync_Anchor::pair_print();
		if ( null === $print ) {
			return new WP_Error(
				'ab_mcp_sync_pairs_no_anchor',
				$held
					? __( 'This site has no confirmed key of a staging site, so no way back is planned. In this edition the person confirms it on the page AlphaBridge → Staging of this site and takes the pairs back there.', 'alphabridge-mcp' )
					: __( 'This site has no confirmed key of a staging site, so no way back is planned. Ask the person to confirm it on the page AlphaBridge → Staging of this site; then call again.', 'alphabridge-mcp' )
			);
		}
		if ( $tool ) {
			if ( isset( $a['run_id'] ) ) {
				$run = AB_MCP_Sync_Push::own_run( $a );
				if ( is_wp_error( $run ) ) {
					return $run;
				}
			} else {
				$run = AB_MCP_Sync_Run::open_run();
				if ( is_wp_error( $run ) ) {
					return $run;
				}
				if ( null === $run ) {
					return new WP_Error( 'ab_mcp_sync_revert_run', __( 'No run is open on this site: pass run_id, the run whose pairs go back (wp_site_push action=status lists the runs).', 'alphabridge-mcp' ) );
				}
				$foreign = AB_MCP_Sync_Run::owner_refusal( $run );
				if ( null !== $foreign ) {
					return $foreign;
				}
			}
			$run = AB_MCP_Sync_Run::settle( $run );
			if ( is_wp_error( $run ) ) {
				return $run;
			}
			if ( isset( $run['running'] ) ) {
				return new WP_Error(
					'ab_mcp_sync_run_busy',
					$held
						/* translators: %d: step. */
						? sprintf( __( 'Step %d of the run is being written right now (its lock is held); wait for its answer. In this edition the person then takes the pairs back on the page AlphaBridge → Staging.', 'alphabridge-mcp' ), (int) $run['running'] )
						/* translators: %d: step. */
						: sprintf( __( 'Step %d of the run is being written right now (its lock is held); wait for its answer, then plan the way back.', 'alphabridge-mcp' ), (int) $run['running'] )
				);
			}
		}
		if ( 'interrupted' === $run['state'] ) {
			// Way (b) of decision 18: one function for every interrupted run.
			return self::interrupted_plan( $run, $a, $print, $source, $tool );
		}
		$z2 = AB_MCP_Sync_Run::z2_way( $run );
		if ( 'revert' === $run['type'] ) {
			return new WP_Error(
				'ab_mcp_sync_revert_type',
				null !== $z2 ? $z2 : (
				in_array( $run['state'], array( 'open', 'reverting' ), true )
					/* translators: 1: run number, 2: its state, as the tools name it. */
					? sprintf( __( 'Run %1$d is a run of the way back itself and is %2$s (wp_site_push action=status lists the runs): go on with action=next.', 'alphabridge-mcp' ), (int) $run['run_id'], $run['state'] )
					/* translators: 1: run number, 2: its state, as the tools name it. */
					: sprintf( __( 'Run %1$d is a run of the way back itself and is %2$s (wp_site_push action=status lists the runs): a run of the way back is not taken back; the way back is planned for a run that wrote.', 'alphabridge-mcp' ), (int) $run['run_id'], $run['state'] ) )
			);
		}
		if ( 'reverting' === $run['state'] ) {
			/* translators: %d: run number. */
			return new WP_Error( 'ab_mcp_sync_revert_running', null !== $z2 ? $z2 : sprintf( __( 'The way back of run %d is running already: use action=next to go on.', 'alphabridge-mcp' ), (int) $run['run_id'] ) );
		}
		return $held ? AB_MCP_Sync_AI_Run::refusal( 'back', $run ) : self::way_back( $run, $a, $print, $source );
	}

	/**
	 * Way (b) of decision 18 for an interrupted run, one function for both
	 * types of a run (the decision of 07.11.2026 evening, Variante A; GitHub
	 * Codex round 6 on free#137, P1: the continuation took runs of the type
	 * revert only; the way back of the same run, of the type push,
	 * interrupted, was planned as a new way back, which found every write
	 * step taken back already by its steps of the way back and refused, and
	 * the run held the site): where its way back had begun
	 * (AB_MCP_Sync_Run::on_way_back()), exactly that way back is led on
	 * (continuation(); steps is not taken, no step is added); where it had
	 * not (an interrupted forward run), its way back begins as for an open
	 * run (way_back()), over the tool in Free not at all (F3 of «KI nur mit
	 * Pro»; the continuation stays, so that a way back that began ends).
	 *
	 * @param array  $run    The interrupted run.
	 * @param array  $a      Arguments.
	 * @param string $print  The print of the pair of sites.
	 * @param string $source Source id.
	 * @param bool   $tool   Whether the tool asks (plan() was passed no run).
	 * @return array|WP_Error As plan() returns it.
	 */
	private static function interrupted_plan( array $run, array $a, $print, $source, $tool ) {
		$steps = AB_MCP_Sync_Run::steps( (int) $run['run_id'] );
		if ( is_wp_error( $steps ) ) {
			return $steps;
		}
		if ( ! AB_MCP_Sync_Run::on_way_back( $run, $steps ) ) {
			return $tool && AB_MCP_Sync_AI_Run::holds() ? AB_MCP_Sync_AI_Run::refusal( 'back', $run ) : self::way_back( $run, $a, $print, $source );
		}
		if ( isset( $a['steps'] ) ) {
			/* translators: %d: run number. */
			return new WP_Error( 'ab_mcp_sync_revert_steps', sprintf( __( 'Run %d is interrupted on its way back: it goes on with the steps of the way back it has, so steps is not taken. Call again without steps.', 'alphabridge-mcp' ), (int) $run['run_id'] ) );
		}
		return self::continuation( $run, $steps, $print, $source );
	}

	/**
	 * The plan of the way back of a run that wrote and whose way back has
	 * not begun: an open or interrupted run (the same run, decision 15), or
	 * a closed one (a run of the type revert is made).
	 *
	 * @param array  $run    The run.
	 * @param array  $a      Arguments.
	 * @param string $print  The print of the pair of sites.
	 * @param string $source Source id.
	 * @return array|WP_Error As plan() returns it.
	 */
	private static function way_back( array $run, array $a, $print, $source ) {
		$same = in_array( $run['state'], array( 'open', 'interrupted' ), true );
		if ( ! $same ) {
			$open = AB_MCP_Sync_Run::open_run();
			if ( is_array( $open ) ) {
				// Settled, so the refusal names the ways that go for it.
				$open = AB_MCP_Sync_Run::settle( $open );
			}
			if ( is_wp_error( $open ) ) {
				return $open;
			}
			if ( null !== $open ) {
				/* translators: 1: run number of the open run, 2: its type (push or revert), 3: its state, as the tools name them, 4: run number of the closed run, 5: a whole sentence or more with the way on. */
				return new WP_Error( 'ab_mcp_sync_run_open', sprintf( __( 'This site has a run that is not closed (run %1$d, %2$s, state %3$s), and at most one run per site is open at a time, so no way back for the closed run %4$d begins. Ask for its status (wp_site_push action=status). %5$s', 'alphabridge-mcp' ), (int) $open['run_id'], $open['type'], $open['state'], (int) $run['run_id'], AB_MCP_Sync_Run::way( $open ) ) );
			}
		}
		$steps = AB_MCP_Sync_Run::steps( (int) $run['run_id'] );
		if ( is_wp_error( $steps ) ) {
			return $steps;
		}
		$wanted = isset( $a['steps'] ) ? $a['steps'] : null;
		if ( null !== $wanted && ( ! is_array( $wanted ) || ! array_is_list( $wanted ) || array() !== array_filter( $wanted, static fn( $s ) => ! is_int( $s ) && ! ( is_string( $s ) && 1 === preg_match( '/^[1-9][0-9]*\z/', $s ) ) ) ) ) {
			return new WP_Error( 'ab_mcp_sync_revert_steps', __( 'steps is a list of the seqs of the write steps of the run to take back; without it, every step that wrote. Use action=status to list them.', 'alphabridge-mcp' ) );
		}
		$wanted = null === $wanted ? null : array_map( 'intval', $wanted );
		// accept (Z25) read as strictly: a list of seqs, each a whole number
		// of 1 or more or its decimal digits, else refused before any step is
		// planned; never cast into a seq it does not name ("7x" or 7.5 as
		// step 7, true as step 1: VB-4 of Z8b branch 6).
		$accept = isset( $a['accept'] ) ? $a['accept'] : array();
		if ( ! is_array( $accept ) || ! array_is_list( $accept ) || array() !== array_filter( $accept, static fn( $s ) => ! ( is_int( $s ) && $s > 0 ) && ! ( is_string( $s ) && 1 === preg_match( '/^[1-9][0-9]*\z/', $s ) ) ) ) {
			return new WP_Error( 'ab_mcp_sync_revert_accept', __( 'accept is a list of the seqs of the swap steps whose plugin the way back activates again, each a whole number of 1 or more; nothing was planned. Use action=status to list the steps, then call again with accept as such a list, or without it.', 'alphabridge-mcp' ) );
		}
		$accept = array_map( 'intval', $accept );
		// A step goes back at most once: every step of the way back that
		// names it counts, whatever its state (but one that put nothing back:
		// takes_back()), in this run (the
		// way back of a run that was not closed, decision 15) and in every run of the type
		// revert made for this run once it was closed (reverts in their plan),
		// each read by the one reader: one that does not read back refuses.
		// A second way back of the same step would undo a later takeover of
		// the same object (GitHub Codex round 1 of branch 8).
		$on       = array();
		$reverted = self::taken_back( $run, $steps, $on );
		if ( is_wp_error( $reverted ) ) {
			return $reverted;
		}
		$items   = array();
		$objects = array();
		$shown   = array();
		$live    = array();
		$left    = array();
		$waits   = true;
		$asked   = false;
		$shown_out = array();
		foreach ( $steps as $step ) {
			if ( 'write' !== $step['op'] ) {
				continue;
			}
			if ( null !== $wanted && ! in_array( (int) $step['seq'], $wanted, true ) ) {
				continue;
			}
			// Its record through the one reader: none that does not read back
			// is planned, with the way of the other steps (a plan takes steps).
			$took = AB_MCP_Sync_Run::wrote( $run, $step, false );
			if ( is_wp_error( $took ) ) {
				/* translators: %d: step number. */
				return 'ab_mcp_sync_revert_unread' === $took->get_error_code() ? new WP_Error( 'ab_mcp_sync_revert_unread', $took->get_error_message() . ' ' . sprintf( __( 'To plan the way back of the other steps that wrote, pass steps without %d.', 'alphabridge-mcp' ), (int) $step['seq'] ) ) : $took;
			}
			$one = self::one( $run, $step, $accept );
			if ( is_wp_error( $one ) ) {
				return $one;
			}
			if ( null === $one ) {
				if ( null !== $wanted ) {
					/* translators: 1: step, 2: its state, as the tools name it. */
					return new WP_Error( 'ab_mcp_sync_revert_steps', sprintf( __( 'Step %1$d is %2$s and wrote nothing: there is nothing to take back for it. Choose a step that wrote (action=status lists them).', 'alphabridge-mcp' ), (int) $step['seq'], $step['state'] ) );
				}
				continue;
			}
			if ( isset( $reverted[ (int) $step['seq'] ] ) ) {
				if ( null !== $wanted ) {
					list( $by_seq, $by_run ) = $reverted[ (int) $step['seq'] ];
					return new WP_Error(
						'ab_mcp_sync_revert_steps',
						$by_run === (int) $run['run_id']
							/* translators: 1: step, 2: the step of this run that took it back. */
							? sprintf( __( 'Step %1$d was taken back already (step %2$d of this run), and a step goes back once. Choose another step, or leave steps out.', 'alphabridge-mcp' ), (int) $step['seq'], $by_seq )
							/* translators: 1: step, 2: the step that took it back, 3: its run (a run of the way back). */
							: sprintf( __( 'Step %1$d was taken back already (step %2$d of run %3$d), and a step goes back once. Choose another step, or leave steps out.', 'alphabridge-mcp' ), (int) $step['seq'], $by_seq, $by_run )
					);
				}
				continue;
			}
			$out   = self::left_out( $run, $step, $one, $wanted, ! $same && ! $asked );
			$asked = $asked || ( null !== $one['object'] && 'create' !== $one['object']['op'] );
			if ( is_wp_error( $out ) ) {
				return $out;
			}
			if ( $out ) {
				$left[]      = array( 'seq' => (int) $step['seq'] ) + $out;
				$waits       = $waits && AB_MCP_Sync_Types::waits( $one['object'] );
				$shown_out[] = self::shown_left_out( $one );
				continue;
			}
			if ( null !== $one['object'] ) {
				$objects[] = $one['object'];
			}
			$items[] = $one['item'] + ( $on[ (int) $step['seq'] ] ?? array() );
			$shown[] = $one['shown'];
			$live    = $one['live'] + $live;
		}
		// The way back goes from the last step to the first (the steps of a
		// run in the order of the plan, a parent first): a term the run moved
		// under another term it moved goes back before it, so no state in
		// between closes a loop of parents (two categories that swapped their
		// places; branch 9, Codex round 1, B4).
		$items = array_reverse( $items );
		$shown = array_merge( array_reverse( $shown ), array_reverse( $shown_out ) );
		$left  = array_reverse( $left );
		if ( array() === $items && array() !== $left ) {
			$says = $waits
				/* translators: 1: run number, 2: the kinds of the steps left out, each with its subtype in brackets where it has one and with the number of its steps, separated by commas (for example: post (popup) 2, term (portfolio_category) 1). */
				? __( 'Run %1$d has written steps to take back, and their plugin is not active on this site (%2$s): no way back is planned, and no step counts as taken back. Activate the plugin, then plan the way back again.', 'alphabridge-mcp' )
				/* translators: 1: run number, 2: the kinds of the steps left out, each with its subtype in brackets where it has one and with the number of its steps, separated by commas (for example: post (wp_block) 2, option (blogdescription) 1). */
				: __( 'Run %1$d has written steps to take back, and this installation of AlphaBridge writes none of their kinds (%2$s): no way back is planned, and no step counts as taken back. Renew the licence or activate AlphaBridge Pro, then plan the way back again.', 'alphabridge-mcp' );
			return new WP_Error( 'ab_mcp_sync_revert_no_writer', sprintf( $says, (int) $run['run_id'], self::kinds_left_out( $left ) ), array( 'left' => $shown ) );
		}
		if ( array() === $items ) {
			/* translators: %d: run number. */
			return new WP_Error( 'ab_mcp_sync_revert_nothing', sprintf( __( 'Run %d has no written step to take back (none wrote, or every one was taken back already). Use wp_site_push action=status to see its steps.', 'alphabridge-mcp' ), (int) $run['run_id'] ) );
		}
		// The room for the steps of the way back in the same run, asked here,
		// before the run changes its state (B5): a run of wp_site_push writes
		// at most AB_MCP_Sync_Push::MAX_OBJECTS objects and a run holds
		// AB_MCP_Sync_Run::MAX_RUN_STEPS, so it always has it (N4); this holds
		// the rule where a run has more steps than that.
		if ( $same && ! AB_MCP_Sync_Run::has_room( count( $steps ), count( $items ) ) ) {
			/* translators: 1: number of steps of the way back, 2: run number, 3: the most steps a run has. */
			return new WP_Error( 'ab_mcp_sync_revert_steps', sprintf( _n( 'The way back of %1$d step would take run %2$d past its %3$d steps, so it does not begin. Pass fewer steps (steps) for this way back and plan the rest once it is closed.', 'The way back of %1$d steps would take run %2$d past its %3$d steps, so it does not begin. Pass fewer steps (steps) for this way back and plan the rest once it is closed.', count( $items ), 'alphabridge-mcp' ), count( $items ), (int) $run['run_id'], AB_MCP_Sync_Run::MAX_RUN_STEPS ) );
		}
		ksort( $live );
		$state = hash(
			'sha256',
			AB_MCP_Sync_Canon::encode(
				array(
					'items'      => $items,
					'live'       => $live,
					// The order in which the parts of each kind go back (C2), by
					// the kinds of the journals (Codex round 2, C4).
					'part_order' => self::part_orders_of( $objects ),
					'print'      => $print,
					'run_id'     => (int) $run['run_id'],
					'state'      => $run['state'],
				)
			)
		);
		return array(
			'run'      => $run,
			'same_run' => $same,
			'items'    => $items,
			'shown'    => $shown,
			'print'    => $print,
			'source'   => $source,
			'state'    => $state,
		) + ( array() === $left ? array() : array( 'left_out' => $left ) );
	}

	/**
	 * The steps of the run that a step of a way back names and that count as
	 * taken back (takes_back()): by the seq of each, that step and its run,
	 * in this run and in every run of the type revert that names it; a
	 * WP_Error where a run or an entry does not read back.
	 *
	 * @param array $run   The run.
	 * @param array $steps Its steps.
	 * @param array $on    By the seq of each step a request ended in on its last way back and that does not count: what its next one goes on with (begun_again(): resumed and, of a new object, kept).
	 * @return array<int,array{0:int,1:int}>|WP_Error
	 */
	private static function taken_back( array $run, array $steps, array &$on = array() ) {
		$reverted = array();
		$on       = array();
		$others   = AB_MCP_Sync_Run::reverts_of( (int) $run['run_id'] );
		if ( is_wp_error( $others ) ) {
			return $others;
		}
		$ways = array( array( $run, $steps ) );
		foreach ( $others as $other ) {
			$ways[] = array( $other, AB_MCP_Sync_Run::steps( (int) $other['run_id'] ) );
			if ( is_wp_error( end( $ways )[1] ) ) {
				return end( $ways )[1];
			}
		}
		foreach ( $ways as list( $way, $way_steps ) ) {
			foreach ( $way_steps as $step ) {
				$takes = self::takes_back( $way, $step );
				if ( ! $takes && ( 'revert' !== $step['op'] || empty( $step['parts']['resumed'] ) ) ) {
					continue;
				}
				$took = AB_MCP_Sync_Run::wrote( $way, $step, false );
				if ( is_wp_error( $took ) ) {
					return $took;
				}
				if ( ! $takes ) {
					$on[ $took['seq'] ] = array_intersect_key( $step['parts'], array_flip( array( 'resumed', 'kept' ) ) );
					continue;
				}
				// The step that took it back, and its run: named in the refusal.
				$reverted[ $took['seq'] ] = array( (int) $step['seq'], (int) $way['run_id'] );
			}
		}
		return $reverted;
	}

	/**
	 * Whether a step of a way back counts as taken back (taken_back(); the
	 * page, AB_MCP_Transfer::way_back_open()): whatever its state, but not
	 * skipped with its result marked unwritten (closed without its writer by
	 * AB_MCP_Sync_Engine::revert_boundary()), not failed with its result
	 * marked again (it laid nothing in and can go again: no writer here lays
	 * it in, or what was kept did not read back; revert_out(), Codex on
	 * F6/F7, 7), not skipped as a person changed its unit (leave_out()) and
	 * not planned in a closed run
	 * (aborted or closed as checked before it began); planned in a run that
	 * is not closed, it holds the step for that run.
	 *
	 * @param array $run  The run of the step.
	 * @param array $step The step.
	 * @return bool
	 */
	public static function takes_back( array $run, array $step ) {
		return 'revert' === $step['op'] && ! ( 'skipped' === $step['state'] && ( is_array( $step['result']['unwritten'] ?? null ) || 'changed' === ( $step['result']['stays'] ?? null ) ) ) && ! ( 'failed' === $step['state'] && true === ( $step['result']['again'] ?? null ) ) && ! ( 'planned' === $step['state'] && in_array( (string) $run['state'], AB_MCP_Sync_Schema::CLOSED, true ) );
	}

	/**
	 * The step begun_again() goes on with, and the object of the step it takes
	 * back: the one step left begun of an open way back, not one of the code.
	 * Reads only.
	 *
	 * @param array   $run   The run of the way back.
	 * @param array[] $steps Its steps.
	 * @return array{0:array,1:array}|null Null for none.
	 */
	public static function left_begun( array $run, array $steps ) {
		$begun = array_values( array_filter( $steps, static fn( array $step ): bool => 'begun' === $step['state'] ) );
		$took  = 1 === count( $begun ) && 'revert' === $begun[0]['op'] && in_array( $run['state'], array( 'reverting', 'interrupted' ), true ) ? AB_MCP_Sync_Run::wrote( $run, $begun[0] ) : null;
		$of    = is_array( $took ) ? (array) ( $took['record']['parts']['object'] ?? array() ) : array();
		return isset( $of['kind'], $of['op'] ) ? array( $begun[0], $of ) : null;
	}

	/**
	 * The step of an open way back that a request which ended left begun, for the
	 * «Undo» of a person that goes on with it. It begins once more (planned, with
	 * resumed): a part goes back only where it holds what its step wrote, and
	 * one that is back already counts as back, so nothing is written twice; of a
	 * new object that is gone by then see AB_MCP_Sync_Engine::take_out(). Once
	 * more only (ended): ended there again, the step is failed and the way back
	 * goes on with its other steps, so nothing is tried without an end; it is
	 * open for the next click of the person on «Undo» (again, takes_back()),
	 * which goes on with it in the same way (resumed, way_back()) and counts
	 * anew, and until then its result says what it waits for (for:
	 * AB_MCP_Transfer::WAITS). Where it was laying a menu in again that a click
	 * took out (op remove), it is so at once, as its writer lays in only what is
	 * missing (take_in()), so the live site does not stay without its
	 * navigation. Of a step of the code its entrance says whether it begins once
	 * more (code(), continue: it puts the step back to planned, as in a way back
	 * led on over the connection), since its files need their proof; one it
	 * leaves begun stays as it is.
	 *
	 * @param int $run_id The run of the way back.
	 * @return true|WP_Error
	 */
	public static function begun_again( $run_id ) {
		return AB_MCP_Sync_Run::under_lock(
			static function () use ( $run_id ) {
				// Settled first: where no page was asked for since, the run does not say yet that a request ended in it.
				$run   = AB_MCP_Sync_Run::get( (int) $run_id );
				$run   = is_array( $run ) ? AB_MCP_Sync_Run::settle( $run ) : $run;
				$steps = AB_MCP_Sync_Run::steps( (int) $run_id );
				if ( ! is_array( $run ) || ! is_array( $steps ) ) {
					return is_wp_error( $run ) ? $run : ( is_wp_error( $steps ) ? $steps : true );
				}
				$left = self::left_begun( $run, $steps );
				if ( null === $left ) {
					return self::code_again( $run, $steps );
				}
				list( $begun, $of ) = $left;
				if ( 'menu' === $of['kind'] && 'remove' === $of['op'] ) {
					/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site, 3: what went wrong (one or more whole sentences). */
					$said = sprintf( __( 'The way back began to lay the %1$s %2$s in again and did not end as it was before the run: %3$s Check it in wp-admin; what its writer kept of it is in the backup of the step that took it out.', 'alphabridge-mcp' ), 'menu', self::live_ref_of( $of ), __( 'it does not read as it was before the run.', 'alphabridge-mcp' ) );
					$set  = array( 'state' => 'failed', 'result' => array( 'message' => $said, 'again' => true ) );
				} elseif ( empty( $begun['parts']['ended'] ) ) {
					$set = array( 'state' => 'planned', 'parts' => array( 'ended' => true, 'resumed' => true ) + (array) $begun['parts'] );
				} else {
					$set = array( 'state' => 'failed', 'result' => array( 'again' => true, 'for' => 'ended' ) );
				}
				return AB_MCP_Sync_Run::transaction(
					static function () use ( $run, $begun, $set ) {
						$open = AB_MCP_Sync_Run::update_step( (int) $run['run_id'], (int) $begun['seq'], $set, 'begun' );
						return is_wp_error( $open ) || 'interrupted' !== $run['state'] ? $open : AB_MCP_Sync_Run::set_state( (int) $run['run_id'], 'interrupted', 'reverting' );
					}
				);
			},
			/* translators: %d: run number. */
			sprintf( __( 'Run %d takes no step of its way back.', 'alphabridge-mcp' ), (int) $run_id )
		);
	}

	/**
	 * begun_again() for the one step of the code left begun of an open way
	 * back: where its entrance planned it again, the way back goes on with it,
	 * once; ended there again, it is failed and open for the next click, as a
	 * step of any other object. All of it in one transaction, so a request that
	 * ends within it leaves the run as it was for the next click. One that stands
	 * still with no step begun goes on as it is. Under the lock.
	 *
	 * @param array   $run   The run of the way back.
	 * @param array[] $steps Its steps.
	 * @return true|WP_Error
	 */
	private static function code_again( array $run, array $steps ) {
		$begun = array_values( array_filter( $steps, static fn( array $step ): bool => 'begun' === $step['state'] ) );
		if ( 'interrupted' !== $run['state'] || count( $begun ) > 1 || ( array() !== $begun && 'revert' !== $begun[0]['op'] ) ) {
			return true;
		}
		$done = AB_MCP_Sync_Run::transaction(
			static function () use ( $run, $begun ) {
				if ( array() !== $begun ) {
					$code = self::code( 'continue', $run, $begun[0] );
					$now  = is_array( $code ) ? AB_MCP_Sync_Run::step( (int) $run['run_id'], (int) $begun[0]['seq'] ) : $code;
					if ( ! is_array( $now ) || 'planned' !== $now['state'] ) {
						return is_wp_error( $now ) && ! is_wp_error( $code ) ? $now : true;
					}
					$set  = empty( $now['parts']['ended'] ) ? array( 'parts' => array( 'ended' => true ) + (array) $now['parts'] ) : array( 'state' => 'failed', 'result' => array( 'again' => true, 'for' => 'ended' ) );
					$open = AB_MCP_Sync_Run::update_step( (int) $run['run_id'], (int) $now['seq'], $set, 'planned' );
					if ( is_wp_error( $open ) ) {
						return $open;
					}
				}
				return AB_MCP_Sync_Run::set_state( (int) $run['run_id'], 'interrupted', 'reverting' );
			}
		);
		return is_wp_error( $done ) ? $done : true;
	}

	/**
	 * Leave steps out of a way back that is open: each step of it still
	 * planned that takes back one of $forward (what a person changed on this
	 * site since the way back was planned, as the entrance of «Put this state
	 * live» names it) is skipped, nothing put back, with why in its result
	 * (stays: changed), so it does not count as taken back (takes_back()) and
	 * the way back closes with findings. Under the lock of the write boundary,
	 * as next runs a step.
	 *
	 * @param int             $run_id  The run of the way back.
	 * @param array<int,true> $forward By the seq of the write step.
	 * @return true|WP_Error
	 */
	public static function leave_out( $run_id, array $forward ) {
		return AB_MCP_Sync_Run::under_lock(
			static function () use ( $run_id, $forward ) {
				$steps = AB_MCP_Sync_Run::steps( (int) $run_id );
				if ( is_wp_error( $steps ) ) {
					return $steps;
				}
				foreach ( $steps as $step ) {
					if ( 'revert' !== $step['op'] || 'planned' !== $step['state'] || ! isset( $forward[ (int) ( $step['parts']['forward_seq'] ?? 0 ) ] ) ) {
						continue;
					}
					$left   = array(
						'stays' => 'changed',
						'parts' => array(
							array(
								'part'  => 'files',
								'state' => 'left',
							),
						),
					);
					$closed = AB_MCP_Sync_Run::update_step( (int) $run_id, (int) $step['seq'], array( 'state' => 'skipped', 'result' => $left ), 'planned' );
					if ( is_wp_error( $closed ) ) {
						return $closed;
					}
				}
				return true;
			},
			/* translators: %d: run number. */
			sprintf( __( 'Run %d takes no step of its way back.', 'alphabridge-mcp' ), (int) $run_id )
		);
	}

	/**
	 * How far the way back of a run that wrote goes in this installation
	 * now (plan ohne-lizenz-wege, part 8.1a), only read, over the write
	 * steps a plan would take now (written and not taken back, as
	 * way_back() chooses them with taken_back()): kinds, those of them no
	 * writer of this installation writes (AB_MCP_Sync_Engine::unwritten(),
	 * said as kinds_left_out()); code, a run of the code without its
	 * entrance (loaded()); back, all where each of them goes back, some
	 * where some do, none where none does, nothing where none is left;
	 * waits, whether each of those no writer writes waits for its plugin
	 * alone (AB_MCP_Sync_Types::waits()).
	 * Null for a run of the type revert, or where its record or a step
	 * does not read back: the texts keep their words, the plan names why.
	 * The store is not asked (a status writes nothing; R3 round 2): where
	 * the backups are gone, the plan names the hand.
	 *
	 * @param array                 $run   The run.
	 * @param array[]|WP_Error|null $steps Its steps; null to read them.
	 * @return array{kinds:string,code:bool,back:string,waits:bool}|null
	 */
	public static function reach( array $run, $steps = null ) {
		if ( 'revert' === $run['type'] ) {
			return null;
		}
		$steps = null === $steps ? AB_MCP_Sync_Run::steps( (int) $run['run_id'] ) : $steps;
		$took  = is_wp_error( $steps ) ? $steps : AB_MCP_Sync_Run::wrote( $run );
		$taken = is_wp_error( $took ) ? $took : self::taken_back( $run, $steps );
		if ( is_wp_error( $taken ) ) {
			return null;
		}
		$of_code = array_key_exists( 'code', $took['record']['plan'] );
		$left    = array();
		$waits   = true;
		$goes    = 0;
		foreach ( $steps as $step ) {
			if ( 'write' !== $step['op'] || isset( $taken[ (int) $step['seq'] ] ) || in_array( $step['state'], array( 'planned', 'skipped' ), true ) ) {
				continue;
			}
			$journal = is_array( $step['parts'] ) && isset( $step['parts']['object'] ) ? $step['parts'] : null;
			if ( ! $of_code && ( null === $journal || ! is_array( $journal['backup'] ?? null ) || ( 'create' === $journal['object']['op'] && null === $journal['object']['live_ref'] ) ) ) {
				continue;
			}
			$none = $of_code ? null : AB_MCP_Sync_Engine::unwritten( array( 'object' => $journal['object'] ) );
			if ( null === $none ) {
				++$goes;
			} else {
				$left[] = $none;
				$waits  = $waits && AB_MCP_Sync_Types::waits( $journal['object'] );
			}
		}
		$code = $of_code && ! self::loaded();
		$back = 0 === $goes + count( $left ) ? 'nothing' : ( $code || 0 === $goes ? 'none' : ( array() === $left ? 'all' : 'some' ) );
		return array(
			'kinds' => AB_MCP_Sync_Engine::kinds_left_out( $left ),
			'code'  => $code,
			'back'  => $back,
			'waits' => array() !== $left && $waits,
		);
	}

	/**
	 * What a text says of the way back of a run where not every step a
	 * plan would take now goes back (reach() some or none): why, and the
	 * way that goes; null where each goes (all), none is left (nothing) or
	 * nothing is read, so each place keeps its own words. Before that (R3):
	 * a run of the code without the entrance with nothing left, that there
	 * is nothing to take back.
	 * For the tools, or for the page «Staging» (its pairs below). In Free
	 * the tools name the ways of the page, where the person takes the pairs
	 * back («KI nur mit Pro», N6).
	 *
	 * @param array      $run   The run.
	 * @param array|null $reach reach() of it.
	 * @param bool       $page  For the page.
	 * @return string|null
	 */
	public static function left_text( array $run, $reach, $page = false ) {
		$id = (int) $run['run_id'];
		require_once __DIR__ . '/class-sync-ai-run.php';
		$free = ! $page && ! AB_MCP_Sync_AI_Run::allowed();
		$page = $page || $free;
		if ( null !== $reach && $reach['code'] && 'nothing' === $reach['back'] ) {
			/* translators: %d: run number. */
			return sprintf( __( 'No step of run %d swapped a plugin or theme, so it has nothing to take back.', 'alphabridge-mcp' ), $id );
		}
		if ( null === $reach || in_array( $reach['back'], array( 'all', 'nothing' ), true ) ) {
			return null;
		}
		if ( $reach['code'] ) {
			return $page
				/* translators: %d: run number. */
				? sprintf( __( 'This installation of AlphaBridge has no way back for code (its entrance is not loaded), so the pairs of run %d are not taken back here: put the old version back by hand in wp-admin with the version of before.', 'alphabridge-mcp' ), $id )
				/* translators: %d: run number. */
				: sprintf( __( 'This installation of AlphaBridge has no way back for code (its entrance is not loaded), so wp_site_revert takes none of the steps of run %d back: put the old version back by hand in wp-admin with the version of before.', 'alphabridge-mcp' ), $id );
		}
		if ( ! empty( $reach['waits'] ) ) {
			/* translators: 1: run number, 2: the kinds of the steps left out, each with its subtype in brackets where it has one and with the number of its steps, separated by commas (for example: post (popup) 2, term (portfolio_category) 1). */
			return sprintf( __( 'The steps of run %1$d of the kinds %2$s can be taken back once their plugin is active on this site again. Activate the plugin, then take them back.', 'alphabridge-mcp' ), $id, $reach['kinds'] ) . ( 'some' === $reach['back'] ? ' ' . __( 'Its other steps do not need that plugin.', 'alphabridge-mcp' ) : '' );
		}
		if ( 'none' === $reach['back'] ) {
			return $page
				/* translators: 1: run number, 2: the kinds of its steps, each with its subtype in brackets where it has one and with the number of its steps, separated by commas (for example: post (wp_block) 2, option (blogdescription) 1). */
				? sprintf( __( 'This installation of AlphaBridge writes none of the kinds of the pairs of run %1$d (%2$s), so none of them is taken back here. Renew the licence or activate AlphaBridge Pro, then take them back here.', 'alphabridge-mcp' ), $id, $reach['kinds'] )
				/* translators: 1: run number, 2: the kinds of its steps, each with its subtype in brackets where it has one and with the number of its steps, separated by commas (for example: post (wp_block) 2, option (blogdescription) 1). */
				: sprintf( __( 'Run %1$d has written steps to take back, and this installation of AlphaBridge writes none of their kinds (%2$s), so wp_site_revert plans no way back for it. Renew the licence or activate AlphaBridge Pro, then plan the way back.', 'alphabridge-mcp' ), $id, $reach['kinds'] );
		}
		if ( $free ) {
			/* translators: 1: run number, 2: the kinds of the steps left out, each with its subtype in brackets where it has one and with the number of its steps, separated by commas (for example: post (wp_block) 2, option (blogdescription) 1). */
			return sprintf( __( 'On the page AlphaBridge → Staging the person takes back the pairs of run %1$d of the kinds this installation of AlphaBridge writes, each with «Undo this change» in the details of the run; those of the kinds %2$s are left out. Renew the licence or activate AlphaBridge Pro, then take them back there.', 'alphabridge-mcp' ), $id, $reach['kinds'] );
		}
		return $page
			/* translators: 1: run number, 2: the kinds of the steps left out, each with its subtype in brackets where it has one and with the number of its steps, separated by commas (for example: post (wp_block) 2, option (blogdescription) 1). */
			? sprintf( __( 'The pairs of run %1$d of the kinds this installation of AlphaBridge writes can be taken back below; those of the kinds %2$s are left out. Renew the licence or activate AlphaBridge Pro, then take them back here.', 'alphabridge-mcp' ), $id, $reach['kinds'] )
			/* translators: 1: run number, 2: the kinds of the steps left out, each with its subtype in brackets where it has one and with the number of its steps, separated by commas (for example: post (wp_block) 2, option (blogdescription) 1). */
			: sprintf( __( 'wp_site_revert action=plan with run_id %1$d takes back its steps of the kinds this installation of AlphaBridge writes; it leaves out those of the kinds %2$s, and they stay open. Renew the licence or activate AlphaBridge Pro, then plan their way back.', 'alphabridge-mcp' ), $id, $reach['kinds'] );
	}

	/**
	 * The kind and subtype of a step the plan leaves out, null where it keeps
	 * the step: this installation writes no object of that kind (asked through
	 * AB_MCP_Sync_Engine::unwritten() after one(), only where the step has an
	 * object; a step of a run of the code has none). A step left out is neither
	 * planned nor counted as taken back; named by steps, the whole call is refused.
	 * Before that, only where $ask and for a step of content that made no new
	 * object (its way back reads the backup; a run only of new objects is
	 * never asked): the plan is refused where the backups of the run are no
	 * longer in the protected store (AB_MCP_Sync_Backup::has()), and with the
	 * error of the reader, a sentence before it, where that cannot be read.
	 *
	 * @param array      $run    The run.
	 * @param array      $step   The step.
	 * @param array      $one    What one() gave of it.
	 * @param int[]|null $wanted The steps the call names, null without them.
	 * @param bool       $ask    Whether the store may be asked: a closed run, and no step before this one that is selected, written and not taken back changed an object that was there.
	 * @return array{kind:string,subtype:string}|null|WP_Error
	 */
	private static function left_out( array $run, array $step, array $one, $wanted, $ask ) {
		if ( $ask && null !== $one['object'] && 'create' !== $one['object']['op'] ) {
			$has = AB_MCP_Sync_Backup::has( (int) $run['run_id'] );
			if ( is_wp_error( $has ) ) {
				/* translators: %d: run number. The message of the reader of the protected store follows this sentence. */
				return new WP_Error( $has->get_error_code(), sprintf( __( 'The way back of run %d is not planned, and no step counts as taken back: whether the backups of the run are still in the protected store could not be read, so nothing is said about them here. Plan the way back again once the store can be read (wp_site_revert action=plan).', 'alphabridge-mcp' ), (int) $run['run_id'] ) . ' ' . $has->get_error_message() );
			}
			if ( ! $has ) {
				/* translators: %d: run number. */
				return new WP_Error( 'ab_mcp_sync_revert_backups_gone', sprintf( __( 'The backups of run %d are no longer in the protected store, so no way back is planned, and no step counts as taken back. The backups of the last three completed takeovers are kept without an age, others for the period their close got. Use wp_site_push action=status to see the steps of the run; what should go back is put back by hand in wp-admin.', 'alphabridge-mcp' ), (int) $run['run_id'] ) );
			}
		}
		$none = null === $one['object'] ? null : AB_MCP_Sync_Engine::unwritten( array( 'object' => $one['object'] ) );
		if ( null === $none || null === $wanted ) {
			return $none;
		}
		/* translators: 1: step, 2: its kind and, where it has one, its subtype in brackets, as the tools name them (for example: post (wp_block)). */
		return new WP_Error( 'ab_mcp_sync_revert_steps', sprintf( __( 'Step %1$d is of the kind %2$s, and this installation of AlphaBridge does not write that kind: no way back is planned, and the step does not count as taken back. Renew the licence or activate AlphaBridge Pro, then plan the way back again; or choose other steps, or leave steps out.', 'alphabridge-mcp' ), (int) $step['seq'], $none['kind'] . ( '' === $none['subtype'] ? '' : ' (' . $none['subtype'] . ')' ) ) );
	}

	/**
	 * The kinds of the steps a plan left out, as the tools say them: each
	 * kind once, with its subtype in brackets where it has one and the
	 * number of its steps, in the order of the list and separated by commas
	 * (post (wp_block) 2, option (blogdescription) 1). The engine says them
	 * (AB_MCP_Sync_Engine::kinds_left_out()), as the end of a way back that
	 * left steps out names them too.
	 *
	 * @param array[] $left The steps left out, each with kind and subtype.
	 * @return string
	 */
	private static function kinds_left_out( array $left ) {
		return AB_MCP_Sync_Engine::kinds_left_out( $left );
	}

	/**
	 * What the plan shows of a step it leaves out: the keys of a planned step as one()
	 * gives them, the object as the journal names it (one() reads it through the
	 * writer of its kind, and without one a name is none) and the way back «left out».
	 *
	 * @param array $one What one() gave of the step.
	 * @return array
	 */
	private static function shown_left_out( array $one ) {
		$shown             = $one['shown'];
		$shown['live_ref'] = ! empty( $one['object']['live_ref'] ) ? (string) $one['object']['live_ref'] : null;
		$shown['will']     = 'left out';
		return $shown;
	}

	/**
	 * What the way back plans for one write step of the run (way_back()):
	 * null where the step wrote nothing; for a step of a run of the code
	 * what its entrance answers (code(), plan: the same four, its object
	 * null; whether the step is in accept, the entrance decides); else the
	 * object of its journal, the step as the preview shows it, the hash of
	 * its row now, by its key, for the token, and the entry of its step of
	 * the way back.
	 *
	 * @param array $run    The run.
	 * @param array $step   A write step of it.
	 * @param int[] $accept The seqs in accept, as way_back() read them.
	 * @return array{object:array|null,shown:array,live:array,item:array}|null|WP_Error
	 */
	private static function one( array $run, array $step, array $accept ) {
		$code = self::code( 'plan', $run, $step, in_array( (int) $step['seq'], $accept, true ) );
		if ( null !== $code ) {
			return $code;
		}
		$state   = $step['state'];
		$step    = AB_MCP_Sync_Engine::as_left( $step );
		$journal = is_array( $step['parts'] ) && isset( $step['parts']['object'] ) ? $step['parts'] : null;
		// Only a step with a journal and a backup wrote anything (decision
		// 17: no mutation without a backup); a step that failed before its
		// backup, or made no object, has nothing to take back (B9), nor a step
		// remove that failed (its writer took nothing out; Z8b limit 10).
		$wrote = null !== $journal && ! in_array( $step['state'], array( 'planned', 'skipped' ), true ) && is_array( $journal['backup'] ) && ( 'create' !== $journal['object']['op'] || null !== $journal['object']['live_ref'] ) && ( 'remove' !== $journal['object']['op'] || 'failed' !== $step['state'] );
		if ( ! $wrote ) {
			return null;
		}
		$object  = $journal['object'];
		$live_id = self::live_ref_of( $object );
		$parts   = array();
		foreach ( isset( $journal['parts'] ) && is_array( $journal['parts'] ) ? $journal['parts'] : array() as $part ) {
			$parts[] = array_intersect_key( $part, array_flip( array( 'part', 'state', 'way' ) ) );
		}
		$foreign = false;
		foreach ( isset( $journal['parts'] ) && is_array( $journal['parts'] ) ? $journal['parts'] : array() as $part ) {
			$foreign = $foreign || ( is_array( $part ) && ! empty( $part['foreign'] ) );
		}
		// An object that deviated within its step: nothing of it goes back
		// by itself (the decision of 07.11.2026); the preview says so and
		// claims nothing of what it holds now: the way back names each part
		// unchanged (as the backup) or left (Codex rounds 8, 10, 11).
		$will = self::will_of( $step, $object, $foreign );
		$live = array();
		if ( AB_MCP_Sync_Engine::is_ref( $live_id ) ) {
			$live[ self::live_key( $object, $live_id ) ] = self::row_now( $object, $live_id );
		}
		return array(
			'object' => $object,
			'shown'  => array(
				'seq'      => (int) $step['seq'],
				'state'    => $state,
				'kind'     => $object['kind'],
				'op'       => $object['op'],
				'live_ref' => AB_MCP_Sync_Engine::is_ref( $live_id ) ? (string) $live_id : null,
				'pair_id'  => isset( $object['pair_id'] ) ? $object['pair_id'] : $step['pair_id'],
				'parts'    => $parts,
				'will'     => $will,
			),
			'live'   => $live,
			// out, trash: the step of the way back takes the new object out,
			// or lays it into the trash, only where the preview named it so
			// (AB_MCP_Sync_Engine::revert_new()); the token binds it.
			'item'   => array(
				'forward_run' => (int) $run['run_id'],
				'forward_seq' => (int) $step['seq'],
			) + array_filter( array( 'out' => self::OUT === $will, 'in' => self::IN === $will, 'trash' => self::TRASH === $will ) ),
		);
	}

	/**
	 * What the way back does with the object of a write step (one()): a new
	 * object by new_will(); one a step remove took out back in where gone
	 * where its journal names what its writer kept (done, or not ended) and
	 * its writer lays it in (take_in()), else
	 * it stays as it is (Z8b limit 10); any other object stays where it
	 * deviated within its step, else back (where own, for a step not done).
	 *
	 * @param array $step    The write step.
	 * @param array $object  The object of its journal.
	 * @param bool  $foreign Whether a part of it was changed by another hand within the step.
	 * @return string
	 */
	private static function will_of( array $step, array $object, $foreign ) {
		if ( 'create' === $object['op'] ) {
			return self::new_will( $step, $object );
		}
		if ( 'remove' === $object['op'] ) {
			// Also a step that did not end (unclear, or begun where its request
			// ended) whose journal names what its writer kept before it removed
			// anything (Codex on F6/F7, 6): its way back lays in where gone.
			$writer = AB_MCP_Sync_Engine::writer_of( array( 'object' => $object ) );
			$kept   = isset( $step['parts']['out'] ) && is_array( $step['parts']['out'] ) && array() !== $step['parts']['out'];
			return $kept && in_array( $step['state'], array( 'done', 'unclear', 'begun' ), true ) && AB_MCP_Sync_Engine::seam( $writer, 'take_in' ) ? self::IN : 'stays';
		}
		return ! empty( $object['deviated'] ) || ! array_key_exists( 'deviated', $object ) || $foreign ? 'stays' : ( 'done' === $step['state'] ? 'back' : 'back where own' );
	}

	/**
	 * What the way back does with a new object a step made (one()): out
	 * where unchanged where the step is done (it did not deviate) and the
	 * writer of its kind takes a new object out (take_out(), the seam of Z8b
	 * limit 15; AB_MCP_Sync_Engine::revert_new() checks under the lock that
	 * it is still as the step left it); else trash where unchanged where the
	 * step is done, its writer lays it into the trash (trash_out()) and the
	 * rule of the writer of posts says so (AB_MCP_Sync_Post_Writer::trashes():
	 * a post or a page on a site that keeps a trash; T2-P4, for every run:
	 * Thomas' word «a», 15.12.2026); a rest otherwise (decision 23).
	 *
	 * @param array $step   The write step.
	 * @param array $object The object of its journal.
	 * @return string
	 */
	private static function new_will( array $step, array $object ) {
		$writer = AB_MCP_Sync_Engine::writer_of( array( 'object' => $object ) );
		if ( 'done' === $step['state'] && ! AB_MCP_Sync_Engine::seam( $writer, 'take_out' ) && AB_MCP_Sync_Engine::seam( $writer, 'trash_out' ) && AB_MCP_Sync_Post_Writer::trashes( $object ) ) {
			return self::TRASH;
		}
		return 'done' === $step['state'] && AB_MCP_Sync_Engine::seam( $writer, 'take_out' ) ? self::OUT : 'rest';
	}

	/**
	 * Whether the way back of a write step changes nothing on this site: a
	 * new object that stays (new_will(): rest) and set no field other
	 * objects share (AB_MCP_Sync_Engine::shared_parts()); it would only end
	 * its pair. The page offers no way back for it (AB_MCP_Transfer). Not
	 * one no writer here writes (AB_MCP_Sync_Engine::unwritten()): the plan
	 * leaves it out, and with its writer it may go back.
	 *
	 * @param array $step The write step.
	 * @return bool
	 */
	public static function only_rest( array $step ) {
		$journal = is_array( $step['parts'] ) ? $step['parts'] : array();
		$object  = is_array( $journal['object'] ?? null ) ? $journal['object'] : array();
		return 'create' === ( $object['op'] ?? null )
			&& null === AB_MCP_Sync_Engine::unwritten( array( 'object' => $object ) )
			&& 'rest' === self::new_will( $step, $object )
			&& array() === AB_MCP_Sync_Engine::shared_parts( $journal );
	}

	/**
	 * What a step of the way back still planned does with its object, as its
	 * entry names it (continuation()): back in where gone (in), out where
	 * unchanged (out), into the trash where unchanged (trash; T2-P4); else
	 * a new object stays a rest and one a step remove
	 * took out stays out, as revert_new() and revert_out() do without the
	 * flag (Codex on F6/F7, 11); any other goes back where its own.
	 *
	 * @param mixed $entry  The parts of the step of the way back.
	 * @param array $object The object of the journal of the step it takes back.
	 * @return string
	 */
	private static function will_on( $entry, array $object ) {
		if ( ! empty( $entry['in'] ) ) {
			return self::IN;
		}
		if ( ! empty( $entry['out'] ) ) {
			return self::OUT;
		}
		if ( ! empty( $entry['trash'] ) ) {
			return self::TRASH;
		}
		$op = (string) ( $object['op'] ?? '' );
		return 'create' === $op ? 'rest' : ( 'remove' === $op ? 'stays' : 'back where own' );
	}

	/**
	 * The key of an object of a step among the objects the token binds: a
	 * post by its id, as before branch 9; a term by term:<id> (two id spaces);
	 * an object a kind names by a name (branch 11) by kind:<name>.
	 *
	 * @param array      $object  The object of the journal.
	 * @param int|string $live_id Its ref here (live_ref_of()).
	 * @return string|int
	 */
	private static function live_key( array $object, $live_id ) {
		$kind = isset( $object['kind'] ) ? (string) $object['kind'] : 'post';
		return 'post' === $kind ? (int) $live_id : $kind . ':' . $live_id;
	}

	/**
	 * The object of this site a journal names, in the form the write side of
	 * its kind takes it (AB_MCP_Sync_Engine::live_of(): an id, or a name for
	 * the kinds of branch 11); 0 where it names none.
	 *
	 * @param array $object The object of the journal.
	 * @return int|string
	 */
	private static function live_ref_of( array $object ) {
		if ( ! isset( $object['live_ref'] ) ) {
			return 0;
		}
		$ref = AB_MCP_Sync_Engine::live_of( AB_MCP_Sync_Engine::writer_of( array( 'object' => $object ) ), $object['live_ref'] );
		return null === $ref ? 0 : $ref;
	}

	/**
	 * The hash of the row of an object as it is now, by the write side of its
	 * kind and subtype (writer_of(), as live_ref_of()): gone, unread, or the
	 * hash.
	 *
	 * @param array $object  The object of the journal.
	 * @param int   $live_id Its id here.
	 * @return string
	 */
	private static function row_now( array $object, $live_id ) {
		$w = AB_MCP_Sync_Engine::writer_of( array( 'object' => $object ) );
		if ( null === $w ) {
			return 'unread';
		}
		$current = $w::current( $live_id );
		return is_array( $current ) ? $w::row_hash( $current['row'] ) : ( null === $current ? 'gone' : 'unread' );
	}

	/**
	 * The orders of the parts of the kinds of these objects of journals, by
	 * kind (AB_MCP_Sync_Engine::part_orders()), for the token of a way back
	 * and of its continuation (Codex round 2 of branch 11, C4): a journal
	 * of branch 8 without a kind is of a post (as writer_of() reads it).
	 *
	 * @param array[] $objects The objects of the journals of the steps.
	 * @return array<string,string[]>
	 */
	public static function part_orders_of( array $objects ) {
		$kinds = array();
		foreach ( $objects as $object ) {
			$kinds[] = is_array( $object ) && isset( $object['kind'] ) && is_string( $object['kind'] ) && '' !== $object['kind'] ? $object['kind'] : 'post';
		}
		return AB_MCP_Sync_Engine::part_orders( $kinds );
	}

	/**
	 * The plan that leads the interrupted way back of a run on (way (b) of
	 * decision 18, interrupted_plan()), a run of the type revert or the way
	 * back of the same run alike: no step is added; the step the
	 * interruption left begun stays as it is (unclear, its parts as they
	 * are: no put back is repeated, nothing of it goes back by itself), the
	 * steps still planned go back one by one afterwards, each deciding on a
	 * fresh read (decision A). The state the token binds: the run, its
	 * state, the steps by their state, and the objects of the steps still to
	 * go as they are.
	 *
	 * A step of the way back of the code shows and binds what its entrance
	 * gives (code(), continue); without the entrance nothing is led on. Each
	 * other step still to go is read through the one reader of the way back
	 * (AB_MCP_Sync_Run::wrote()): what does not read back is refused, and
	 * nothing is written (belege/z5r-leser-zettel.md, S5).
	 *
	 * @param array   $run    The interrupted run on its way back.
	 * @param array[] $steps  Its steps.
	 * @param string  $print  The print of the pair of sites.
	 * @param string  $source Source id.
	 * @return array|WP_Error As plan() returns it, with same_run true and no items.
	 */
	private static function continuation( array $run, array $steps, $print, $source ) {
		// Without the entrance the plan of the run that wrote and the place
		// are asked once before the steps: a way back of the code stays
		// interrupted, also where no step of it is left planned or begun
		// (Codex round 8.1, 4; BA8 8.1a, error way (5)).
		$way = null === self::$entrance ? self::code( 'continue', $run, array() ) : null;
		if ( is_wp_error( $way ) ) {
			return $way;
		}
		$shown   = array();
		$live    = array();
		$state   = array();
		$objects = array();
		foreach ( $steps as $step ) {
			if ( 'revert' !== $step['op'] || ! in_array( $step['state'], array( 'planned', 'begun' ), true ) ) {
				continue;
			}
			// What the step does with its object is bound as it is shown (in, out;
			// Codex on F6/F7, 11).
			$state[] = array( (int) $step['seq'], (string) $step['state'] ) + array_filter(
				array(
					'in'    => ! empty( $step['parts']['in'] ),
					'out'   => ! empty( $step['parts']['out'] ),
					'trash' => ! empty( $step['parts']['trash'] ),
				)
			);
			// A step of the way back of the code: as its entrance shows it.
			$code = self::code( 'continue', $run, $step );
			if ( null !== $code ) {
				if ( is_wp_error( $code ) ) {
					return $code;
				}
				$shown[] = $code['shown'];
				$live    = $code['live'] + $live;
				continue;
			}
			$took = AB_MCP_Sync_Run::wrote( $run, $step );
			if ( is_wp_error( $took ) ) {
				return $took;
			}
			$forward = $took['record'];
			$object  = is_array( $forward ) && is_array( $forward['parts'] ) && isset( $forward['parts']['object'] ) ? $forward['parts']['object'] : array();
			$live_id   = self::live_ref_of( $object );
			$objects[] = $object;
			$shown[]   = array(
				'seq'         => (int) $step['seq'],
				'state'       => $step['state'],
				'forward_seq' => $took['seq'],
				'kind'        => isset( $object['kind'] ) ? $object['kind'] : null,
				'live_ref'    => AB_MCP_Sync_Engine::is_ref( $live_id ) ? (string) $live_id : null,
				'will'        => 'begun' === $step['state'] ? 'stays' : self::will_on( $step['parts'], $object ),
			);
			if ( 'planned' === $step['state'] && AB_MCP_Sync_Engine::is_ref( $live_id ) ) {
				$live[ self::live_key( $object, $live_id ) ] = self::row_now( $object, $live_id );
			}
		}
		ksort( $live );
		return array(
			'run'      => $run,
			'same_run' => true,
			'items'    => array(),
			'shown'    => $shown,
			'print'    => $print,
			'source'   => $source,
			'state'    => hash(
				'sha256',
				AB_MCP_Sync_Canon::encode(
					array(
						'continue'   => $state,
						'live'       => $live,
						// The order of the parts of each kind still to go (C4).
						'part_order' => self::part_orders_of( $objects ),
						'print'      => $print,
						'run_id'   => (int) $run['run_id'],
						'state'    => $run['state'],
					)
				)
			),
		);
	}

	/**
	 * begin() for the plan of this call of the tool. call() plans anew after
	 * the gate checked the token; a plan that takes a new object out (an
	 * entry with out or trash, AB_MCP_Sync_Engine::revert_new()) begins only where
	 * the token passed its check in this request for this very plan: a
	 * step a concurrent next ended in between (another create) would else
	 * be taken out without a preview the person saw, so it is refused as a
	 * token that does not match, with its way (Codex on F6/F7, 4; as
	 * AB_MCP_Sync_Push::confirmed() after Codex on F2). begin_locked()
	 * compares the plan it begins with this one. Any other plan begins as
	 * before.
	 *
	 * @param array $a    Arguments (without the token).
	 * @param array $plan plan().
	 * @return array|WP_Error
	 */
	private static function confirmed( array $a, array $plan ) {
		require_once dirname( __DIR__ ) . '/class-confirm-token.php';
		if ( array() !== array_filter( $plan['items'], static fn( $item ) => ! empty( $item['out'] ) || ! empty( $item['trash'] ) ) && ! AB_MCP_Confirm_Token::passed( 'wp_site_revert', $a, (string) $plan['state'] ) ) {
			return AB_MCP_Confirm_Token::mismatch();
		}
		return self::begin( $plan, $a );
	}

	/**
	 * Begin the way back of a confirmed plan, under the lock of the write
	 * boundary for the whole call (AB_MCP_Sync_Run::under_lock(), the same
	 * every step takes; GitHub Codex round 3 on free#137, P1: between the
	 * plan and the transaction a concurrent next could begin a write step):
	 * another request holding it refuses as busy, nothing changed.
	 *
	 * @param array $plan plan(), as confirmed.
	 * @param array $a    The arguments the plan was made from (without the token).
	 * @return array|WP_Error
	 */
	private static function begin( array $plan, array $a ) {
		return AB_MCP_Sync_Run::under_lock(
			static function () use ( $plan, $a ) {
				return self::begin_locked( $plan, $a );
			},
			/* translators: %d: run number. */
			sprintf( __( 'The way back of run %d does not begin.', 'alphabridge-mcp' ), (int) $plan['run']['run_id'] )
		);
	}

	/**
	 * begin() under the lock: the run read and settled under it (a step a
	 * request that ended left begun makes it interrupted here, and the plan
	 * confirmed for the open run is no longer the run's), the plan computed
	 * again for it and checked against the plan confirmed (a step written,
	 * an object changed, the state moved in between: refused, plan again;
	 * GitHub Codex round 3 on free#137, P1), then the way back of the same
	 * run begun or led on (begin_same_run()), or a run of the way back made
	 * for a closed run.
	 *
	 * @param array $plan plan(), as confirmed.
	 * @param array $a    Its arguments.
	 * @return array|WP_Error
	 */
	private static function begin_locked( array $plan, array $a ) {
		$run    = $plan['run'];
		$run_id = (int) $run['run_id'];
		$fresh  = AB_MCP_Sync_Run::get( $run_id );
		if ( ! is_array( $fresh ) ) {
			return is_wp_error( $fresh ) ? $fresh : AB_MCP_Sync_Run::unknown( $run_id );
		}
		$fresh = AB_MCP_Sync_Run::settle( $fresh );
		if ( is_wp_error( $fresh ) ) {
			return $fresh;
		}
		if ( (string) $fresh['state'] !== (string) $run['state'] ) {
			/* translators: 1: run number, 2: its state when the way back was planned, 3: its state now, as the tools name them. */
			return new WP_Error( 'ab_mcp_sync_revert_changed', sprintf( __( 'The way back of run %1$d does not begin: the run was %2$s when the way back was planned and is %3$s now. Plan the way back again (wp_site_revert action=plan).', 'alphabridge-mcp' ), $run_id, (string) $run['state'], (string) $fresh['state'] ) );
		}
		$again = self::plan( $a, $fresh );
		if ( is_wp_error( $again ) ) {
			return $again;
		}
		if ( ! hash_equals( (string) $plan['state'], (string) $again['state'] ) ) {
			/* translators: %d: run number. */
			return new WP_Error( 'ab_mcp_sync_revert_changed', sprintf( __( 'The way back of run %d does not begin: the run changed while it was planned (a step was written, an object of this site changed, or the run changed its state), so the plan confirmed is not the run as it is. Plan the way back again (wp_site_revert action=plan); the new plan takes every step that wrote back.', 'alphabridge-mcp' ), $run_id ) );
		}
		$plan  = $again;
		$steps = array();
		foreach ( $plan['items'] as $item ) {
			$steps[] = array(
				'op'      => 'revert',
				'phase'   => 0,
				'depends' => array(),
				'parts'   => $item,
			);
		}
		if ( $plan['same_run'] ) {
			$began = self::begin_same_run( $plan, $steps );
			if ( is_wp_error( $began ) ) {
				return $began;
			}
			$now = AB_MCP_Sync_Run::get( $run_id );
		} else {
			// Made under the lock of the protected store (A6): a clean-up
			// that reads the runs whose backups it keeps and removes groups
			// does so under the same lock, so it either sees this run (which
			// names the run it takes back in reverts) or ran to its end
			// before; the backups a way back needs are never removed beside
			// its making (decision 20, rule 4). All its steps, or none
			// (AB_MCP_Sync_Run::create(), GitHub Codex round 2, P1).
			$anchor = AB_MCP_Sync_Anchor::active();
			$now    = AB_MCP_Protected_Store::under_lock(
				static function () use ( $run, $plan, $anchor, $steps ) {
					return AB_MCP_Sync_Run::create(
						array(
							'type'        => 'revert',
							'source_id'   => (string) $run['source_id'],
							'key_id'      => null === $anchor ? (string) $run['key_id'] : (string) $anchor['key_id'],
							'pair_print'  => (string) $plan['print'],
							'report_hash' => (string) $run['report_hash'],
							'plan_hash'   => $plan['state'],
							'user_id'     => get_current_user_id(),
							'connection'  => AB_MCP_Sync_Run::connection(),
							'expires'     => AB_MCP_Sync_Run::now() + AB_MCP_Sync_Push::EXPIRES,
							'budget'      => array( 'bytes' => 0 ),
							'plan'        => array(
								'reverts' => array( (int) $run['run_id'] ),
								'items'   => $plan['items'],
							) + array_intersect_key( $plan, array( 'left_out' => true ) ),
						),
						$steps
					);
				}
			);
			if ( is_wp_error( $now ) ) {
				return $now;
			}
		}
		if ( ! is_array( $now ) ) {
			return AB_MCP_Sync_Run::unknown( $run_id );
		}
		$shown = AB_MCP_Sync_Run::shown( $now );
		if ( is_wp_error( $shown ) ) {
			return $shown;
		}
		$shown['same_run'] = $plan['same_run'];
		$shown['limits']   = self::limits();
		$shown['next']     = array() === $steps && $plan['same_run']
			/* translators: 1: run number, 2: steps of the way back still to go. */
			? sprintf( _n( 'The way back of run %1$d goes on: the step the interruption left begun is tried once more where it takes back a plugin, a theme or a file; any other one stays as it is (unclear, its pair unclear; nothing of it is put back again), and %2$d step of the way back is still to go, none added.', 'The way back of run %1$d goes on: the step the interruption left begun is tried once more where it takes back a plugin, a theme or a file; any other one stays as it is (unclear, its pair unclear; nothing of it is put back again), and %2$d steps of the way back are still to go, none added.', (int) $shown['counts']['planned'], 'alphabridge-mcp' ), (int) $now['run_id'], (int) $shown['counts']['planned'] )
				. sprintf( ' Call wp_site_revert action=next with run_id %d: each call takes one pair back under the lock (pairs of language, font and upload files several in one call where the run of the code here allows it, each a step of its own; the answer shows the last of them), byte for byte where the part is still what the run wrote; the call that finds none left closes the run with the findings.', (int) $now['run_id'] )
			/* translators: %d: steps of the way back. */
			: sprintf( _n( 'The way back has %d step and nothing is written yet.', 'The way back has %d steps and nothing is written yet.', count( $steps ), 'alphabridge-mcp' ), count( $steps ) )
				. sprintf( ' Call wp_site_revert action=next with run_id %d: each call takes one pair back under the lock (pairs of language, font and upload files several in one call where the run of the code here allows it, each a step of its own; the answer shows the last of them), byte for byte where the part is still what the run wrote; the last one closes the run.', (int) $now['run_id'] );
		if ( ! empty( $plan['left_out'] ) ) {
			/* translators: 1: number of steps left out, 2: their kinds, each with its subtype in brackets where it has one and with the number of its steps, separated by commas (for example: post (wp_block) 2, option (blogdescription) 1). */
			$shown['next'] .= ' ' . sprintf( _n( 'The plan left %1$d step out: this installation of AlphaBridge does not write its kind (%2$s). It is not taken back and does not count as taken back; renew the licence or activate AlphaBridge Pro, and once this run is closed, plan the way back again.', 'The plan left %1$d steps out: this installation of AlphaBridge does not write their kinds (%2$s). They are not taken back and do not count as taken back; renew the licence or activate AlphaBridge Pro, and once this run is closed, plan the way back again.', count( $plan['left_out'] ), 'alphabridge-mcp' ), count( $plan['left_out'] ), self::kinds_left_out( $plan['left_out'] ) );
		}
		return $shown;
	}

	/**
	 * The way back of the same run, under the lock of the call, on the plan
	 * computed again under it (begin_locked()): the run from open or
	 * interrupted to reverting, its forward steps settled and every step of
	 * the way back stored, in one transaction (AB_MCP_Sync_Run::
	 * transaction()): the run is reverting with the whole plan of its way
	 * back, or stays as it was (GitHub Codex round 2 of branch 8, P1:
	 * before, the state changed first and the steps were inserted one by
	 * one). An interrupted way back led on adds no step. The steps the plan
	 * leaves out (left_out) go into the plan of the run in the same
	 * transaction, as a run of the way back keeps them in its own plan: its
	 * end reads them there alone (AB_MCP_Sync_Engine::left_out_of()), so a
	 * writer registered again before the end does not hide one, and a way
	 * back over steps names none it was not asked for (H1 of the Codex
	 * round on part 4.1 of branch 4 of the move). The plan of the run reads
	 * back here: AB_MCP_Sync_Run::wrote() refused the way back otherwise.
	 *
	 * @param array $plan  plan(), as computed again under the lock.
	 * @param array $steps The steps of the way back, as create() takes them.
	 * @return int|true|WP_Error The seq of the first step of the way back; true where none is added.
	 */
	private static function begin_same_run( array $plan, array $steps ) {
		$run    = $plan['run'];
		$run_id = (int) $run['run_id'];
		$left   = isset( $plan['left_out'] ) ? $plan['left_out'] : array();
		$began  = AB_MCP_Sync_Run::transaction(
			static function () use ( $run, $run_id, $steps, $left ) {
				$moved = AB_MCP_Sync_Run::set_state( $run_id, array( 'open', 'interrupted' ), 'reverting' );
				if ( is_wp_error( $moved ) ) {
					return $moved;
				}
				if ( array() !== $left ) {
					$kept = AB_MCP_Sync_Run::set_plan( $run_id, array( 'left_out' => $left ) + ( is_array( $run['plan'] ) ? $run['plan'] : array() ) );
					if ( is_wp_error( $kept ) ) {
						return $kept;
					}
				}
				// The step the interruption left begun is unclear from now
				// on: its journal says which parts were reached; the way back
				// reads it. The forward steps still planned are skipped: the
				// run goes back.
				$steps_now = AB_MCP_Sync_Run::steps( $run_id );
				if ( is_wp_error( $steps_now ) ) {
					return $steps_now;
				}
				foreach ( $steps_now as $step ) {
					$settled = true;
					if ( 'begun' === $step['state'] ) {
						$settled = AB_MCP_Sync_Run::update_step(
							$run_id,
							(int) $step['seq'],
							array(
								'state'  => 'unclear',
								'result' => array(
									'message' => 'revert' === $step['op']
										? __( 'Interrupted: the request that put this step back ended before it finished; whatever it reached stays as it is, nothing of it is put back again (no put back is repeated). Check the object in wp-admin; the backup of the step that wrote holds its state before the run, while the backups of the run are kept.', 'alphabridge-mcp' )
										: __( 'Interrupted: the request that wrote this step ended before it finished; the way back reads its journal.', 'alphabridge-mcp' ),
								),
							),
							'begun'
						);
						// The pair of a step of the way back left begun: unclear, as
						// a close as checked makes it (its object may be back in part).
						$pair_id = 'revert' === $step['op'] && ! is_wp_error( $settled ) ? AB_MCP_Sync_Run::pair_of_revert_step( $run, $step ) : null;
						if ( is_wp_error( $pair_id ) ) {
							return $pair_id;
						}
						if ( null !== $pair_id ) {
							$pair = AB_MCP_Sync_Pairs::get( $pair_id );
							if ( is_array( $pair ) && 'active' === $pair['state'] ) {
								AB_MCP_Sync_Pairs::set_state( $pair_id, 'unclear', AB_MCP_Sync_Pairs::snapshot_hash( AB_MCP_Sync_Pairs::snapshot( $pair_id ) ) );
							}
						}
					} elseif ( 'planned' === $step['state'] && 'revert' !== $step['op'] ) {
						// A forward step still planned is skipped: the run goes
						// back. A step of the way back still planned stays: it goes
						// back in its turn (an interrupted run of the way back led on).
						$settled = AB_MCP_Sync_Run::update_step( $run_id, (int) $step['seq'], array( 'state' => 'skipped', 'result' => array( 'message' => __( 'Skipped: the run went to its way back before this step ran.', 'alphabridge-mcp' ) ) ), 'planned' );
					}
					if ( is_wp_error( $settled ) ) {
						return $settled;
					}
				}
				return array() === $steps ? true : AB_MCP_Sync_Run::append_steps( $run_id, $steps );
			}
		);
		if ( is_wp_error( $began ) ) {
			if ( 'ab_mcp_sync_run_changed' === $began->get_error_code() ) {
				return $began;
			}
			return new WP_Error(
				$began->get_error_code(),
				/* translators: 1: the message of the error (a whole sentence or more), 2: run number, 3: its state, as the tools name it. */
				sprintf( __( '%1$s The run %2$d stays %3$s and nothing of its way back began: its steps are stored all at once or not at all. Plan the way back again (wp_site_revert action=plan with run_id %2$d); if it keeps failing, the database error log names the cause.', 'alphabridge-mcp' ), $began->get_error_message(), $run_id, $run['state'] ),
				$began->get_error_data()
			);
		}
		return $began;
	}
}
