<?php
/**
 * wp_site_push on the production site (Z8, decisions 15 to 20, 32 and 33 of
 * the plan of 01.11.2026; branch 8): a run that writes objects of a report
 * (wp_site_diff) onto this site, one step per call, with a backup and a
 * journal for each, and the way back (wp_site_revert).
 *
 * ACTIONS. plan (the confirmation in the same call, decision 15): the
 * report (report_id), the entries to write (select, or all for every entry
 * a takeover writes), the choice for each conflict (choices: staging_wins
 * writes the staging version; keep_live and leave_open write nothing), the
 * entries taken over as draft (as_draft, the one confirmed choice of
 * decision 21) and the packages of objects of the staging site for this
 * report (packages, wp_site_export with purpose=objects). Without
 * confirm_token the call answers with the preview and the token; with it,
 * it makes the run and answers with its id. The state the token is bound
 * to is the SHA-256 over the report_hash, the selection, the choices, the
 * print of the pair of sites and the hashes of the objects of this site as
 * they are now: a change of any refuses the token. A confirmed call that
 * meets an open run of the same plan, account and connection gets that
 * run (the replay); any other run that is not closed refuses it with the
 * way. next runs the next step whose dependencies are done; step a named
 * one (refused while a dependency is open); status shows a run with its
 * steps, journal and rests; abort closes an open run (what it wrote stays;
 * the way back is wp_site_revert).
 *
 * WHAT A PLAN HOLDS (this version): entries of the kind post of the types
 * the post engine writes (AB_MCP_Sync_Post_Writer::TYPES: posts and pages,
 * since branch 9b the templates, template parts, global styles,
 * navigations and reusable blocks as well) and of the kind
 * term of its taxonomies (TAXONOMIES of the term writer in Pro; branch 9);
 * every other entry chosen is named as locked with its reason and stage
 * and is no step. The steps: the check
 * before the first write (decision 16; the means of 15.11), one write step
 * per object in the order of the graph of their references (an object
 * created in the same run before the one that refers to it), the caches,
 * the check of the run (decision 33). A report without the environment of
 * the two sites is run all the same: the plan says so («environment not
 * compared»), since no object of the environment is written.
 *
 * OWNERSHIP: next, step, status and abort for the account and connection
 * that made the run only (AB_MCP_Sync_Run::owner_refusal()). An interrupted
 * run (decision 18) takes no next and no step: a person closes it as
 * checked on the page «Staging», or wp_site_revert leads its way back on or
 * begins it.
 *
 * ONE LOCK PER CALL: next, step and abort run under the lock of the write
 * boundary from the first read of the run to the answer
 * (AB_MCP_Sync_Run::under_lock(); another request holding it refuses them as
 * busy, nothing read or changed, not even the count of calls); status and
 * the preview of plan read without it (AB_MCP_Sync_Run::settle() takes it
 * for a moment where a step is begun). plan with the token makes a run and
 * changes none: it is not under the lock, and open_one keeps a second run
 * from being made (decision 15).
 *
 * Messages are in gettext, in the language of the site as they arise (a
 * refusal, a reason an entry is locked); each names the way. Codes, states,
 * kinds and the other values the tools name stay as they are, and so do
 * the hints for the assistant (next, effect) and what the report says (the
 * reasons of its locks); no translated text is compared, hashed or part of
 * a print.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-sync-run.php';
require_once __DIR__ . '/class-sync-engine.php';
require_once __DIR__ . '/class-sync-report.php';
require_once __DIR__ . '/class-sync-resources.php';
require_once __DIR__ . '/class-sync-media.php';
require_once __DIR__ . '/class-sync-field-refs.php';
require_once __DIR__ . '/class-sync-ai-run.php';

/**
 * Class AB_MCP_Sync_Push
 */
final class AB_MCP_Sync_Push {

	/** The actions. */
	const ACTIONS = array( 'plan', 'next', 'step', 'status', 'abort' );

	/** The choices for a conflict. */
	const CHOICES = array( 'staging_wins', 'keep_live', 'leave_open' );

	/**
	 * The base of the staging side of a pair a person confirmed with the
	 * choice of the staging version on the page (P2a of «Paaren»): SHA-256
	 * of «ab-mcp:pair-staging-counts/1», a hash no line has, so the next
	 * report reads the staging side as changed and offers the piece as a
	 * takeover (AB_MCP_Sync_Decision); the base of this site stays its hash.
	 */
	const STAGING_COUNTS = '512d0d80c628bee4f4b3b3e1788a4e2814963ae002c7a0a9822bfb8f5fcd5bb5';

	/**
	 * Objects one plan writes at most: the steps a plan has (AB_MCP_Sync_Run::
	 * MAX_STEPS, the entries a tool call takes) less the frame of the run
	 * (AB_MCP_Sync_Run::FRAME): 1996. The way back of the same run (one step
	 * per written object, decision 15) has its room besides, up to
	 * AB_MCP_Sync_Run::MAX_RUN_STEPS (Codex round 1 of branch 8, B5; round 2,
	 * N4: a plan of up to 1996 objects, as before B5). More objects go in
	 * parts: select with at most this many entries, the run to its close,
	 * then the next entries from the same report.
	 */
	const MAX_OBJECTS = AB_MCP_Sync_Run::MAX_STEPS - AB_MCP_Sync_Run::FRAME;

	/** Steps a preview names at most (all are counted). */
	const NAMED = 200;

	/** Bytes a step books for its journal besides the object. */
	const JOURNAL_BYTES = 65536;

	/** Seconds a run stays open at most without a step (its expires). */
	const EXPIRES = 86400;

	/**
	 * The one entrance of the planning of the code (Z8b branch 5; D5 of the
	 * seam): the name of the class of the plan of the code, which Pro puts
	 * here (admit_code()). The core never calls the plan of the code by
	 * a name of its class; where nothing is here, no run of the code is
	 * planned, bound or shown (code_plan()).
	 *
	 * @var string|null
	 */
	private static $code = null;

	/**
	 * The plan state() bound last, with its arguments: the preview of the
	 * same call shows it, and the confirmed call begins with it (planned()),
	 * so the preview and the token come from one planning (Codex on F5, 5: a
	 * second planning could find other old sizes, retires against stays) and
	 * a confirmation plans once (Prüfstelle 2 at the end of the Free bundle,
	 * 1). Taken once.
	 *
	 * @var array{args:array,plan:array}|null
	 */
	private static $bound = null;

	/* ------------------------------------------------- the confirmation */

	/**
	 * Whether a call needs the token: a strict false for next, step, status
	 * and abort; true for plan and anything else (an unknown action is
	 * refused by state()).
	 *
	 * @param array $a Arguments.
	 * @return bool
	 */
	public static function when( array $a ) {
		return ! ( isset( $a['action'] ) && in_array( $a['action'], array( 'next', 'step', 'status', 'abort' ), true ) );
	}

	/**
	 * The state a token of plan is bound to: the state of the plan, with the
	 * files of this site each object replaces (replaces, which the preview
	 * shows) and the bytes the plan books. Both rest on the version of
	 * AlphaBridge as well (one without the replacer of media files planned
	 * the same objects without them), so the token of a preview that named
	 * no replacement does not confirm a plan that makes one: it is stale,
	 * and a new preview shows the replacement (Z8b branch 9, Codex at the
	 * end of the rebuild).
	 *
	 * @param array $a Arguments.
	 * @return string|WP_Error
	 */
	public static function state( array $a ) {
		$plan        = self::plan( $a );
		self::$bound = is_wp_error( $plan ) ? null : array(
			'args' => $a,
			'plan' => $plan,
		);
		return is_wp_error( $plan ) ? $plan : self::fingerprint( $plan );
	}

	/**
	 * The state of a plan a token is bound to (state()): also what call()
	 * holds the plan it begins against (confirmed()).
	 *
	 * @param array $plan plan().
	 * @return string
	 */
	private static function fingerprint( array $plan ) {
		return hash(
			'sha256',
			AB_MCP_Sync_Canon::encode(
				array(
					'state'    => $plan['state'],
					'replaces' => array_column( $plan['objects'] ?? array(), 'replaces', 'seq' ),
					'bytes'    => (int) ( $plan['bytes'] ?? 0 ),
				) + self::chosen_state( $plan ) + self::retires_state( $plan )
			)
		);
	}

	/**
	 * What the token binds of the old sizes of images the plan moves into
	 * the backup of their steps (retires, Z8b limit 9), by step; none for a
	 * plan without them, whose state stays as it was.
	 *
	 * @param array $plan plan().
	 * @return array
	 */
	private static function retires_state( array $plan ) {
		$retires = array_filter( array_column( $plan['objects'] ?? array(), 'retires', 'seq' ) );
		return array() === $retires ? array() : array( 'retires' => $retires );
	}

	/**
	 * What the token binds of the plugins and themes in conflict a person
	 * chose staging_wins for (Z8b limit 13): each with the hash of its files
	 * here when the plan was made (code_chosen), so that the token of a
	 * preview does not confirm a plan whose files here changed since; none
	 * for any other plan, whose state stays as it was.
	 *
	 * @param array $plan plan().
	 * @return array
	 */
	private static function chosen_state( array $plan ) {
		return empty( $plan['code_chosen'] ) ? array() : array( 'chosen' => $plan['code_chosen'] );
	}

	/**
	 * The preview of plan: the page of the steps steps_from names (shown()),
	 * what is locked, the means; of the plan state() bound for the same
	 * arguments where it is there (the gate asks state() right before),
	 * else of a plan made now.
	 *
	 * @param array $a Arguments.
	 * @return array|WP_Error
	 */
	public static function preview( array $a ) {
		$plan = self::planned( $a );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		self::keep_shown( $a, $plan );
		return self::shown( $plan, $a );
	}

	/**
	 * The plan state() bound for the same arguments in this request, taken
	 * once, else a plan made now: the preview and the confirmed call of the
	 * gate (which asks state() right before either) plan once, so that the
	 * search of the old sizes (AB_MCP_Sync_Media::named_in_rows()) runs once
	 * a request and the run begins with the plan the token was checked
	 * against (Prüfstelle 2 at the end of the Free bundle, 1).
	 *
	 * @param array $a Arguments.
	 * @return array|WP_Error
	 */
	private static function planned( array $a ) {
		$plan        = null !== self::$bound && self::$bound['args'] === $a ? self::$bound['plan'] : self::plan( $a );
		self::$bound = null;
		return $plan;
	}

	/* ---------------------------------------------------------- the tool */

	/**
	 * wp_site_push.
	 *
	 * @param array $a Arguments (without the token).
	 * @return array|WP_Error
	 */
	public static function call( array $a ) {
		$action = isset( $a['action'] ) ? $a['action'] : null;
		if ( 'plan' === $action ) {
			$plan = self::planned( $a );
			return is_wp_error( $plan ) ? $plan : self::confirmed( $a, $plan );
		}
		if ( ! in_array( $action, self::ACTIONS, true ) ) {
			return new WP_Error( 'ab_mcp_sync_push_action', __( 'wp_site_push takes action=plan (with report_id and the selection; the token in the same call), next, step (with run_id and seq), status or abort (with run_id). Pass one of them.', 'alphabridge-mcp' ) );
		}
		$source = AB_MCP_Sync_Proposal::source_id();
		if ( is_wp_error( $source ) ) {
			return $source;
		}
		if ( 'status' === $action ) {
			if ( ! isset( $a['run_id'] ) ) {
				return self::overview();
			}
			$run = self::own_run( $a );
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
		// next, step and abort change the run: under the lock of the write
		// boundary for the whole call, the run read under it (the decision of
		// 07.11.2026 evening, Variante A).
		$id = isset( $a['run_id'] ) && is_numeric( $a['run_id'] ) ? (int) $a['run_id'] : 0;
		return AB_MCP_Sync_Run::under_lock(
			static function () use ( $a, $action ) {
				return self::change( $a, $action );
			},
			/* translators: %d: run number. */
			'abort' === $action ? sprintf( __( 'Run %d is not aborted.', 'alphabridge-mcp' ), $id ) : sprintf( __( 'Run %d takes no step.', 'alphabridge-mcp' ), $id )
		);
	}

	/**
	 * next, step and abort under the lock of the call: the run read and
	 * settled under it (a step a request that ended left begun makes it
	 * interrupted here), then decided.
	 *
	 * @param array  $a      Arguments.
	 * @param string $action next, step or abort.
	 * @return array|WP_Error
	 */
	private static function change( array $a, $action ) {
		$run = self::own_run( $a );
		if ( is_wp_error( $run ) ) {
			return $run;
		}
		AB_MCP_Sync_Run::touch( (int) $run['run_id'], true );
		$run = AB_MCP_Sync_Run::settle( $run );
		if ( is_wp_error( $run ) ) {
			return $run;
		}
		if ( 'abort' === $action ) {
			$closed = AB_MCP_Sync_Engine::abort( $run );
			if ( is_wp_error( $closed ) ) {
				return $closed;
			}
			$shown = AB_MCP_Sync_Run::shown( $closed );
			if ( is_wp_error( $shown ) ) {
				return $shown;
			}
			// The way back as it goes for the run (plan ohne-lizenz-wege,
			// part 8.1a).
			require_once __DIR__ . '/class-sync-revert.php';
			// A way back of its own is not planned again; the run that
			// wrote is, as far as it goes (R3, MITTEL).
			$wrote         = 'revert' === $closed['type'] ? AB_MCP_Sync_Run::get( (int) ( $closed['plan']['reverts'][0] ?? 0 ) ) : $closed;
			$left          = is_array( $wrote ) ? AB_MCP_Sync_Revert::left_text( $wrote, AB_MCP_Sync_Revert::reach( $wrote ) ) : null;
			/* translators: %d: number of the run that wrote. */
			$plan          = 'revert' === $closed['type'] ? sprintf( __( 'wp_site_revert action=plan with run_id %d, the run that wrote, plans the way back of its steps not yet taken back.', 'alphabridge-mcp' ), (int) ( $closed['plan']['reverts'][0] ?? 0 ) ) : 'wp_site_revert with this run_id takes it back pair by pair.';
			// In Free the person takes the pairs back on the page (F3, N4).
			$way           = AB_MCP_Sync_AI_Run::allowed() ? ( null === $left ? $plan : $left ) : AB_MCP_Sync_AI_Run::pairs_back( is_array( $wrote ) ? $wrote : $closed );
			$shown['next'] = __( 'The run is closed as aborted. What its steps wrote stays as written (their pairs have the new bases).', 'alphabridge-mcp' ) . ' ' . $way;
			return $shown;
		}
		if ( 'interrupted' === $run['state'] ) {
			return AB_MCP_Sync_Run::interrupted_refusal( $run );
		}
		if ( 'open' !== $run['state'] || 'push' !== $run['type'] ) {
			/* translators: 1: run number, 2: its state, as the tools name it (open, closed, …), 3: its type, as the tools name it (push, revert). */
			return new WP_Error( 'ab_mcp_sync_run_state', sprintf( __( 'The run %1$d is %2$s (%3$s) and takes no step here: a run of the way back goes on with wp_site_revert, a closed run no more. Ask for its status.', 'alphabridge-mcp' ), (int) $run['run_id'], $run['state'], $run['type'] ) );
		}
		// In Free a run of an assistant takes no step (part 1 of «KI nur mit
		// Pro», F2); abort is answered above, and the steps of the person
		// (connection person) go on.
		if ( AB_MCP_Sync_AI_Run::holds() ) {
			return AB_MCP_Sync_AI_Run::refusal( 'stands', $run );
		}
		$seq = null;
		if ( 'step' === $action ) {
			if ( ! isset( $a['seq'] ) || ! is_numeric( $a['seq'] ) || (int) $a['seq'] < 1 ) {
				return new WP_Error( 'ab_mcp_sync_push_seq', __( 'action=step takes seq, the number of the step to run (status lists them). Pass it, or use action=next.', 'alphabridge-mcp' ) );
			}
			$seq = (int) $a['seq'];
		}
		return AB_MCP_Sync_Engine::next( $run, $seq );
	}

	/* ------------------------------------------------------------ plan */

	/**
	 * Why plan() makes no plan now, asked before the report: the tables of
	 * the takeover are not there; or in Free a connection of an assistant
	 * asks (part 1 of «KI nur mit Pro», F1), so that neither a preview nor a
	 * token nor the replay of an open run comes of it, while the person plans
	 * with the connection person (person_plan()). Null where it plans.
	 *
	 * @return WP_Error|null
	 */
	private static function not_now() {
		$status = AB_MCP_Sync_Schema::status();
		if ( ! $status['available'] ) {
			/* translators: %s: why the tables are not there, as the schema names it (multisite, missing, …). */
			return new WP_Error( 'ab_mcp_staging_unavailable', sprintf( __( 'The tables of the takeover are not available on this site (%s): no run begins. Deactivate and activate AlphaBridge in wp-admin so the tables are made, then call again. This works once the database user of WordPress may create tables.', 'alphabridge-mcp' ), (string) $status['reason'] ) );
		}
		return AB_MCP_Sync_AI_Run::holds() ? AB_MCP_Sync_AI_Run::refusal( 'begin' ) : null;
	}

	/**
	 * The refusal of plan() where this site has no confirmed key of a staging
	 * site; in Free a connection of an assistant is given the way of the
	 * person on the page AlphaBridge → Staging («KI nur mit Pro»).
	 *
	 * @return WP_Error
	 */
	private static function no_anchor() {
		return new WP_Error(
			'ab_mcp_sync_pairs_no_anchor',
			AB_MCP_Sync_AI_Run::holds()
				? AB_MCP_Sync_AI_Run::no_key()
				: __( 'This site has no confirmed key of a staging site, so no run is planned. Ask the person to confirm it on the page AlphaBridge → Staging of this site; then call again.', 'alphabridge-mcp' )
		);
	}

	/**
	 * The plan, read fresh: the report, the entries chosen, the objects of
	 * the staging site, the targets as they are now, the graph, the means,
	 * the state the token is bound to. The mode of one piece (the partial
	 * takeover, AB_MCP_Sync_Single) comes as $single alone, never in the
	 * arguments of the tool (selection_of() refuses it there); it is part of
	 * the selection, so plan_hash and the state bind it.
	 *
	 * @param array    $a      Arguments.
	 * @param int|null $single The entry of the piece in the mode of one piece, or null.
	 * @param array|null $address With $single: entry, that of the page of this site that gives up its address for the piece, and slug, the one it gets (address_item()); as $single never from the tool.
	 * @return array|WP_Error
	 */
	public static function plan( array $a, $single = null, $address = null ) {
		$action = isset( $a['action'] ) ? $a['action'] : null;
		if ( 'plan' !== $action ) {
			return new WP_Error( 'ab_mcp_sync_push_action', __( 'wp_site_push takes action=plan (with report_id and the selection; the token in the same call), next, step (with run_id and seq), status or abort (with run_id). Pass one of them.', 'alphabridge-mcp' ) );
		}
		$source = AB_MCP_Sync_Proposal::source_id();
		if ( is_wp_error( $source ) ) {
			return $source;
		}
		$anchor = AB_MCP_Sync_Anchor::active();
		$print  = AB_MCP_Sync_Anchor::pair_print();
		if ( null === $anchor || null === $print ) {
			return self::no_anchor();
		}
		$not_now = self::not_now();
		if ( null !== $not_now ) {
			return $not_now;
		}
		$found = AB_MCP_Sync_Report::find( isset( $a['report_id'] ) ? $a['report_id'] : null, $source );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		if ( null === $found['index'] ) {
			return new WP_Error( 'ab_mcp_sync_report_not_done', __( 'This report is not worked out yet: the inventory of this site is still being read. Call wp_site_diff with this report_id until it answers done true, then plan.', 'alphabridge-mcp' ) );
		}
		$report_hash = (string) $found['index']['report_hash'];
		// The selection in its one spelling (selection_of()), and the
		// plan_hash it gives with the report (the key of the replay of
		// decision 15).
		$selection = self::selection_of( $a );
		if ( is_wp_error( $selection ) ) {
			return $selection;
		}
		$selection += null === $single ? array() : array( AB_MCP_Sync_Single::MODE => (int) $single );
		$selection += null === $single || null === $address ? array() : array( AB_MCP_Sync_Post_Writer::ADDRESS => array( 'entry' => (int) $address['entry'], 'slug' => (string) $address['slug'] ) );
		list( $select, $drafts, $choices, $all ) = array( $selection['select'], $selection['as_draft'], $selection['choices'], $selection['all'] );
		$plan_hash = hash( 'sha256', AB_MCP_Sync_Canon::encode( array( 'report_hash' => $report_hash ) + $selection ) );
		// A run that is not closed, asked before the objects are read: the
		// same plan of this account and connection is given back (the replay
		// of decision 15: a repeated confirmed call after the first steps wrote
		// meets a changed state, gets a new preview, and its confirmation meets
		// the open run), so a plan whose run exists is not held against the
		// report below; any other run that is not closed refuses with the way.
		$existing = null;
		$open     = AB_MCP_Sync_Run::open_run();
		if ( is_array( $open ) ) {
			// Settled, so the refusal names the ways that go for it.
			$open = AB_MCP_Sync_Run::settle( $open );
		}
		if ( is_wp_error( $open ) ) {
			return $open;
		}
		if ( null !== $open ) {
			if ( 'open' === $open['state'] && hash_equals( (string) $open['plan_hash'], $plan_hash ) && null === AB_MCP_Sync_Run::owner_refusal( $open ) ) {
				$existing = (int) $open['run_id'];
			} else {
				return self::another_open( $open );
			}
		}
		// The entries.
		$numbers = array_values( array_unique( array_merge( $select, array_keys( $choices ), $drafts, array_column( array_intersect_key( $selection, array( AB_MCP_Sync_Post_Writer::ADDRESS => true ) ), 'entry' ) ) ) );
		if ( $all ) {
			$entries = self::all_entries( $found );
			if ( is_wp_error( $entries ) ) {
				return $entries;
			}
			foreach ( $numbers as $n ) {
				if ( ! isset( $entries[ $n ] ) ) {
					/* translators: 1: the entry number asked for, 2: the number of entries of the report. */
					return self::selection( sprintf( __( 'The report has no entry %1$d (it has %2$d).', 'alphabridge-mcp' ), $n, (int) $found['index']['total'] ) );
				}
			}
		} else {
			$entries = AB_MCP_Sync_Proposal::entries( $found, $numbers );
			if ( is_wp_error( $entries ) ) {
				return $entries;
			}
			foreach ( $numbers as $n ) {
				if ( ! isset( $entries[ $n ] ) ) {
					/* translators: 1: the entry number asked for, 2: the number of entries of the report. */
					return self::selection( sprintf( __( 'The report has no entry %1$d (it has %2$d).', 'alphabridge-mcp' ), $n, (int) $found['index']['total'] ) );
				}
			}
		}
		foreach ( $drafts as $n ) {
			if ( ! in_array( $n, $select, true ) && ! isset( $choices[ $n ] ) && ! $all ) {
				/* translators: %d: entry number of the report. */
				return self::selection( sprintf( __( 'Entry %d is in as_draft but not chosen: name it in select as well.', 'alphabridge-mcp' ), $n ) );
			}
		}
		$one = null === $single ? null : AB_MCP_Sync_Single::context( (int) $single, $entries, $selection );
		if ( is_wp_error( $one ) ) {
			return $one;
		}
		// A run of the code (Z8b branch 5; E19, Z30): where the selection
		// names a plugin or a theme, the plan is the one of the code and holds
		// no step of the contents (of() of the entrance in code_of(); D5).
		$code = self::code_of( $found, $entries, $selection, compact( 'source', 'anchor', 'print', 'report_hash', 'plan_hash', 'existing' ) );
		if ( null !== $code ) {
			return $code;
		}
		// accept with no plan of the code (its place empty): refused, with
		// its reason (accept_refused(); Codex round 8.1, 5; its confirmation, B3).
		if ( isset( $selection['accept'] ) ) {
			return self::accept_refused( $select, $entries );
		}
		// The staging lines of the report (their hashes bind the packages of
		// objects to what the report compared): of a setting of a theme no more
		// than that hash.
		$staging = AB_MCP_Sync_Report::packages( $found['head']['packages'], array( 'AB_MCP_Sync_Report', 'light' ) );
		if ( is_wp_error( $staging ) ) {
			return $staging;
		}
		$hashes = array();
		foreach ( $staging['lines'] as $line ) {
			if ( is_array( $line ) && isset( $line['kind'], $line['ref'], $line['hash'] ) ) {
				$hashes[ (string) $line['kind'] . "\0" . AB_MCP_Sync_Post_Writer::bytes( $line['ref'] ) ] = (string) $line['hash'];
			}
		}
		// All of them by their numbers, for the numbers in the fields nobody
		// knows (item_of()).
		$numbered = AB_MCP_Sync_Field_Refs::objects( $staging['lines'], $staging['entire'] );
		// The objects of the staging site.
		$lines = self::lines_of( $selection, $report_hash, $entries );
		if ( is_wp_error( $lines ) ) {
			return $lines;
		}
		// Each entry: a step, or locked.
		$items  = array();
		$locked = array();
		$skip   = array();
		$no     = array();
		ksort( $entries );
		foreach ( $entries as $n => $entry ) {
			$n = (int) $n;
			if ( ! $all && ! in_array( $n, $select, true ) && ! isset( $choices[ $n ] ) ) {
				continue;
			}
			$verdict = self::verdict( $entry, isset( $choices[ $n ] ) ? $choices[ $n ] : null, in_array( $n, $drafts, true ), $all, in_array( $n, $select, true ), $one );
			if ( null === $verdict ) {
				continue;
			}
			if ( isset( $verdict['locked'] ) ) {
				if ( $all && ! in_array( $n, $select, true ) && ! isset( $choices[ $n ] ) ) {
					// all takes what a takeover writes; what it cannot is named, not refused.
					$skip[] = $verdict['locked'];
				} else {
					$locked[] = $verdict['locked'];
				}
				continue;
			}
			$item = self::item_of( $verdict['item'] + array( 'source_id' => $source ), $n, $hashes, $lines, $numbered );
			if ( is_wp_error( $item ) && ( null !== $single || 'ab_mcp_sync_push_report' === $item->get_error_code() ) ) {
				return $item;
			}
			if ( is_wp_error( $item ) ) {
				// It alone stays, with its reason; the plan goes on with the others.
				$no[ $n ] = array( $item, $verdict['item'] + array( 'identity' => (array) ( $entry['staging']['identity'] ?? array() ) ) );
				$stays    = self::refused_entry( $entry, $item );
				if ( $all && ! in_array( $n, $select, true ) && ! isset( $choices[ $n ] ) ) {
					$skip[] = $stays;
				} else {
					$locked[] = $stays;
				}
				continue;
			}
			$items[ $n ] = $item;
		}
		if ( array() !== $no && array() !== $items ) {
			$map = AB_MCP_Sync_Engine::context( array( 'source_id' => $source ) );
			if ( is_wp_error( $map ) ) {
				return $map;
			}
			list( $items, $more ) = self::stays_with( $items, array_map( static fn( array $one ): array => $one[1], $no ), $lines, $map['map'] );
			$locked               = array_merge( $locked, $more );
		}
		// The menus of the run a menu comes after (branch 11, B2), by the rule
		// after_holders() of the writers of the plan (D4 of the seam); a writer
		// with the rule places() orders them itself (places_last()).
		foreach ( self::moves_places( $items ) ? array() : self::writers_rule( $items, 'after_holders', array( $items ) ) as $n => $after ) {
			$items[ $n ]['menu_after'] = $after;
		}
		// The locks of the media (media_locks()): a path two attachments of
		// the run name, a file laid or written over in a guarded folder.
		list( $items, $locked, $one ) = self::media_locks( $items, $locked, $lines, $found['index']['guarded'] ?? null, $one );
		// The objects of the space of posts the run creates, a parent an
		// attachment may hang under: a post, and an attachment as well (the
		// poster image of a new video hangs under the video, which names it
		// as its _thumbnail_id: the strong reference orders the image first,
		// the weak one makes no cycle; GitHub Codex on free#140, P2).
		$made_posts = array();
		foreach ( $items as $n => $item ) {
			if ( self::made_in_posts( $item ) && 'create' === $item['op'] ) {
				$made_posts[ (string) $item['staging_ref'] ] = $n;
			}
		}
		$parents = array();
		foreach ( $items as $n => $item ) {
			list( $items[ $n ], $later ) = self::writer_rule( $item, 'weak_parent', array( $item, $n, $made_posts ), array( $item, array() ) );
			$parents                    += $later;
		}
		$refused = self::too_many( count( $items ) + count( $parents ) );
		if ( null !== $refused ) {
			return $refused;
		}
		if ( array() === $items && array() !== $no ) {
			// Nothing else goes: the first refusal in its own words, with all that stays.
			$first = reset( $no )[0];
			return new WP_Error( $first->get_error_code(), $first->get_error_message(), array( 'locked' => array_merge( $locked, $skip ) ) + (array) $first->get_error_data() );
		}
		if ( array() === $items ) {
			return new WP_Error(
				'ab_mcp_sync_push_nothing',
				array() === $locked
					? __( 'Nothing of the selection is written in this version: no entry a takeover writes was chosen. Choose entries the report marks take_over or create of a kind this site writes; the preview names every other entry as locked, with its reason.', 'alphabridge-mcp' )
					/* translators: %s: the first locked entries, each with its number, kind, subtype and why it is locked. */
					: sprintf( __( 'Nothing of the selection is written in this version: %s Choose entries the report marks take_over or create of a kind this site writes; the preview names every other entry as locked, with its reason.', 'alphabridge-mcp' ), self::locked_list( $locked ) ),
				array( 'locked' => $locked )
			);
		}
		if ( isset( $selection[ AB_MCP_Sync_Post_Writer::ADDRESS ] ) ) {
			$first = self::address_item( $entries, $selection[ AB_MCP_Sync_Post_Writer::ADDRESS ], $source );
			if ( is_wp_error( $first ) ) {
				return $first;
			}
			$items[ $first['n'] ] = $first;
		}
		// The objects of this site as they are now, and the pairs.
		$asked = array();
		foreach ( $items as $item ) {
			if ( in_array( $item['op'], array( 'update', 'remove' ), true ) ) {
				$asked[] = array(
					'kind' => $item['kind'],
					'ref'  => $item['live_ref'],
				);
			}
			foreach ( $item['with'] ?? array() as $hung ) {
				$asked[] = array(
					'kind' => 'menu_item',
					'ref'  => $hung['live'],
				);
			}
		}
		$live = array() === $asked ? array() : AB_MCP_Sync_Proposal::live_now( $asked );
		if ( is_wp_error( $live ) ) {
			return $live;
		}
		// The objects of this site as the report compared them (the lines of
		// this site's inventory the report holds): what the report says of an
		// entry (take_over, or the choice of a conflict) holds for that state
		// only. A target that changed since the report is not written over: a
		// change of this site since the report would be lost without a choice
		// (GitHub Codex round 1 of branch 8). So the hash the plan binds is
		// the one the report compared; the check before the first write and
		// the boundary read it again (decisions 15 and 16). A plan whose run
		// is open already (the replay, above) is not held against the report:
		// its run wrote by the hashes the report compared, and is given back.
		$compared = array() !== $asked && null === $existing ? self::compared( $found, $one, $items, $staging['lines'] ) : array();
		if ( is_wp_error( $compared ) ) {
			return $compared;
		}
		$pairs = self::pairs_of( $items, $live, $compared, $existing );
		if ( is_wp_error( $pairs ) ) {
			return $pairs;
		}
		$first = array_filter( $items, static fn( array $item ): bool => isset( $item[ AB_MCP_Sync_Post_Writer::ADDRESS ] ) );
		$items = array_diff_key( $items, $first );
		// The depth of each term in the tree the run leaves, for the order.
		$depths = self::term_depths(
			$items,
			static function ( $staging_id ) use ( $source ) {
				$pair = AB_MCP_Sync_Pairs::find_staging( (string) $source, 'term', (string) $staging_id );
				return is_array( $pair ) && isset( $pair['live_ref'] ) ? (int) $pair['live_ref'] : null;
			}
		);
		foreach ( $depths as $n => $depth ) {
			$items[ $n ]['depth'] = $depth;
		}
		// The order: an object created in the run before the one that refers
		// to it (decision 16); a cycle is locked (mutual references).
		$ordered = self::order( $items, $source, $lines );
		if ( is_wp_error( $ordered ) ) {
			return $ordered;
		}
		$items = self::places_last( self::faces_first( $ordered['items'] ), $source );
		foreach ( $ordered['locked'] as $l ) {
			$locked[] = $l;
		}
		if ( array() === $items ) {
			// Each lock of the order with its reason (mutual references, an
			// exchange of positions of menus: Codex round 1 of branch 11, B2).
			/* translators: %s: the first locked entries, each with its number, kind, subtype and why it is locked. */
			return new WP_Error( 'ab_mcp_sync_push_nothing', sprintf( __( 'Nothing of the selection is written: the order of the run locks every object chosen. %s Choose objects that do not refer to each other, or follow the way each lock names.', 'alphabridge-mcp' ), self::locked_list( $ordered['locked'] ) ), array( 'locked' => $locked ) );
		}
		// The steps that set a position of a new menu count as well (places_last()).
		$refused = self::too_many( count( $items ) + count( $parents ) );
		if ( null !== $refused ) {
			return $refused;
		}
		$bound = null === $one ? array() : AB_MCP_Sync_Single::whole( $items, $one, $locked );
		if ( is_wp_error( $bound ) ) {
			return $bound;
		}
		$items = array() === $first ? $items : self::address_first( $items, $first, (int) $single );
		// The steps.
		$bytes = 0;
		$steps = array( array( 'op' => 'check', 'phase' => 1, 'depends' => array() ) );
		$seq   = 1;
		$by_n  = array();
		foreach ( $items as $n => $item ) {
			++$seq;
			$items[ $n ]['seq'] = $seq;
			$by_n[ $n ]         = $seq;
			if ( isset( $item['attach_of'] ) ) {
				// The step that sets the position of a new menu, after the one that makes it.
				$items[ $n ]['attach_of'] = $by_n[ $item['attach_of'] ];
			}
			$bytes             += 2 * (int) $item['size'] + self::JOURNAL_BYTES;
			// The backup of an object of this site holds its rows as they are,
			// not the staging side: reserved from them, uncompressed, as the
			// store counts them (AB_MCP_Sync_Backup::size_of(); GitHub Codex
			// round 6 on free#137, P2). A new object leaves a small mark.
			$w       = AB_MCP_Sync_Engine::writer( $item['kind'], $item['subtype'] );
			$live_id = in_array( $item['op'], array( 'update', 'remove' ), true ) && isset( $item['live_ref'] ) ? AB_MCP_Sync_Engine::live_of( $w, $item['live_ref'] ) : 0;
			$current = AB_MCP_Sync_Engine::is_ref( $live_id ) && null !== $w ? $w::current( $live_id ) : null;
			if ( is_wp_error( $current ) ) {
				return $current;
			}
			$absent = self::absent_identity( $item );
			$bytes += AB_MCP_Sync_Backup::size_of( is_array( $current ) ? $current : array( 'absent' => true, 'identity' => $absent ) );
			foreach ( $item['with'] ?? array() as $hung ) {
				$rows   = AB_MCP_Sync_Post_Writer::current( (int) $hung['live'] );
				$bytes += is_array( $rows ) ? AB_MCP_Sync_Backup::size_of( $rows ) : 0;
			}
		}
		$depends_of = array();
		foreach ( $items as $n => $item ) {
			$depends = array( 1 );
			foreach ( $item['depends_on'] as $m ) {
				$depends[] = $by_n[ $m ];
			}
			$depends_of[ $n ] = array_values( array_unique( $depends ) );
			$steps[] = array(
				'op'      => 'write',
				// Into the trash only once everything the run writes is written.
				'phase'   => AB_MCP_Sync_Out::step( $item ) || AB_MCP_Sync_Out::removes( $item ) ? 6 : 5,
				'depends' => array_values( array_unique( $depends ) ),
				'pair_id' => isset( $item['pair_id'] ) ? $item['pair_id'] : null,
			);
			unset( $items[ $n ]['depends_on'], $items[ $n ]['after'], $items[ $n ]['refs'], $items[ $n ]['order_refs'], $items[ $n ]['order_name'], $items[ $n ]['parent_ref'], $items[ $n ]['depth'], $items[ $n ]['files'], $items[ $n ]['weak_parent'], $items[ $n ]['takes'], $items[ $n ]['menu_after'] );
		}
		// The parent steps (branch 10): each after the attachment and its
		// post, both of the run; the attachment hangs under no post until then.
		foreach ( $parents as $n => $m ) {
			if ( ! isset( $items[ $n ], $items[ $m ], $by_n[ $n ], $by_n[ $m ] ) ) {
				// The post or the attachment was locked in the order: the
				// attachment is no longer made unattached, its check locks it.
				if ( isset( $items[ $n ] ) ) {
					unset( $items[ $n ]['parent_later'] );
				}
				continue;
			}
			++$seq;
			$depends                = array( 1, $by_n[ $n ], $by_n[ $m ] );
			$items[ 'p' . $n ]      = self::attach_step( $items[ $n ], $by_n[ $n ], $seq, $source );
			$depends_of[ 'p' . $n ] = $depends;
			$bytes                += self::JOURNAL_BYTES;
			$steps[]               = array(
				'op'      => 'write',
				'phase'   => 5,
				'depends' => $depends,
				'pair_id' => null,
			);
		}
		$writes  = range( 2, $seq );
		$steps[] = array( 'op' => 'post', 'phase' => 7, 'depends' => array( 1 ) );
		$steps[] = array( 'op' => 'verify', 'phase' => 8, 'depends' => array( 1, $seq + 1 ) );
		unset( $writes );
		// The means (15.11): insufficient refuses the plan with the two ways.
		$resources = AB_MCP_Sync_Resources::check( $bytes );
		if ( AB_MCP_Sync_Resources::INSUFFICIENT === $resources['level'] ) {
			return AB_MCP_Sync_Resources::refusal( $resources );
		}
		ksort( $live );
		ksort( $pairs );
		// The order of the steps the token confirms, object by object: it
		// rests on more than the objects chosen (the depth of a term reads
		// the parents of its ancestors here, term_depths()), so a token whose
		// order no longer holds is stale like any other change of the state
		// (branch 9, Codex round 3, B).
		// The dependencies of each step with it: whether an edge is one rests
		// on this site as well (a part it has as a file or a row; Codex round 2
		// of branch 9b, 2), and a dependency decides which step is skipped.
		$order = array();
		foreach ( $items as $n => $item ) {
			$order[] = array( (int) $item['seq'], (string) $item['kind'], (string) $item['staging_ref'], $depends_of[ $n ] );
		}
		$binds = array(
			'live'        => $live,
			'order'       => $order,
			// The order of the parts of each kind on the way back (C2).
			'part_order'  => AB_MCP_Sync_Engine::part_orders( array_column( $items, 'kind' ) ),
			'pairs'       => $pairs,
			'print'       => $print,
			'report_hash' => $report_hash,
			'selection'   => $selection,
		) + ( array() === $bound ? array() : array( 'bound' => $bound ) );
		$state = hash( 'sha256', AB_MCP_Sync_Canon::encode( $binds ) );
		$plan = array(
			'report_id'   => $found['gid'],
			'report_hash' => $report_hash,
			'source_id'   => $source,
			'key_id'      => (string) $anchor['key_id'],
			'pair_print'  => $print,
			'selection'   => $selection,
			'packages'    => $selection['packages'],
			'objects'     => array_values( $items ),
			'steps'       => $steps,
			'locked'      => $locked,
			'skipped'     => $skip,
			'resources'   => $resources,
			'environment' => isset( $found['index']['environment']['packages'] ) && (int) $found['index']['environment']['packages'] > 0,
			'bytes'       => $bytes,
			'plan_hash'   => $plan_hash,
			'state'       => $state,
		);
		// The choice of the person (P2a of «Paaren»): the state without the
		// pair of the piece, which the click confirms (begin_for_person()).
		$plan += self::open_of( $binds, $one, $items, $staging['lines'] );
		if ( null !== $existing ) {
			$plan['existing_run'] = $existing;
		}
		return $plan;
	}

	/**
	 * The hashes of the objects of this site as the report compared them, by
	 * kind NUL ref (plan()); with the choice of the person for the piece
	 * (P2a of «Paaren», H4 and H8) the piece checked against both lines of
	 * the report and read fresh here first (not_as_compared()).
	 *
	 * @param array       $found   AB_MCP_Sync_Report::find().
	 * @param array|null  $one     AB_MCP_Sync_Single::context(), or null.
	 * @param array[]     $items   The items of the plan by entry.
	 * @param array       $staging The staging lines of the report.
	 * @return array|WP_Error
	 */
	private static function compared( array $found, $one, array $items, array $staging ) {
		$read = AB_MCP_Sync_Proposal::live( $found, AB_MCP_Sync_Report::concurrent() );
		if ( is_wp_error( $read ) ) {
			return $read;
		}
		$refused = isset( $one['choice'], $items[ $one['n'] ] ) ? self::not_as_compared( $items[ $one['n'] ], (int) $one['n'], $staging, $read['lines'] ) : null;
		if ( null !== $refused ) {
			return $refused;
		}
		$compared = array();
		foreach ( $read['lines'] as $line ) {
			if ( is_array( $line ) && isset( $line['kind'], $line['ref'], $line['hash'] ) && is_string( $line['hash'] ) ) {
				$compared[ (string) $line['kind'] . "\0" . AB_MCP_Sync_Post_Writer::bytes( $line['ref'] ) ] = $line['hash'];
			}
		}
		return $compared;
	}

	/**
	 * What a plan of the choice adds (P2a of «Paaren»): its state without
	 * the pair of its piece (state_open, open_state()) and when the piece
	 * last changed on staging (staging_at, «Datum»), for the row of the page
	 * only, never in the state, fingerprint() or chosen_form(); nothing
	 * without the choice.
	 *
	 * @param array      $binds   What the state binds (plan()).
	 * @param array|null $one     AB_MCP_Sync_Single::context(), or null.
	 * @param array[]    $items   The items of the plan by entry.
	 * @param array      $staging The staging lines of the report.
	 * @return array
	 */
	private static function open_of( array $binds, $one, array $items, array $staging ) {
		$state = self::open_state( $binds, $one, $items );
		return null === $state ? array() : array(
			'state_open' => $state,
			'staging_at' => self::staging_at( $items[ $one['n'] ], $staging ),
		);
	}

	/**
	 * When the piece last changed on the staging site («Datum»): the field
	 * modified of its line in the report, which staging gives only where the
	 * order announced it (AB_MCP_Sync_Order::ACCEPTS) and its row holds a
	 * time (AB_MCP_Sync_Rows::modified_at()), checked here the same way, as
	 * that time written in UTC. Anything else, a line without it included
	 * (an order not announced, an older staging site), is no date: 0.
	 *
	 * @param array $item    The item of the piece.
	 * @param array $staging The staging lines of the report.
	 * @return int The time, or 0.
	 */
	private static function staging_at( array $item, array $staging ) {
		foreach ( $staging as $line ) {
			if ( is_array( $line ) && isset( $line['kind'], $line['ref'] ) && (string) $item['kind'] === (string) $line['kind'] && AB_MCP_Sync_Post_Writer::bytes( $line['ref'] ) === (string) $item['staging_ref'] ) {
				$at = $line['modified'] ?? null;
				return is_int( $at ) && $at > 0 && AB_MCP_Sync_Rows::modified_at( gmdate( 'Y-m-d H:i:s', $at ) ) === $at ? $at : 0;
			}
		}
		return 0;
	}

	/**
	 * The state of a plan of the choice without the pair of its piece
	 * (state_open, P2a of «Paaren»); null without the choice.
	 *
	 * @param array      $binds What the state binds (plan()).
	 * @param array|null $one   AB_MCP_Sync_Single::context(), or null.
	 * @param array[]    $items The items of the plan by entry.
	 * @return string|null
	 */
	private static function open_state( array $binds, $one, array $items ) {
		if ( ! isset( $one['choice'], $items[ $one['n'] ]['pair_id'] ) ) {
			return null;
		}
		unset( $binds['pairs'][ (int) $items[ $one['n'] ]['pair_id'] ] );
		return hash( 'sha256', AB_MCP_Sync_Canon::encode( $binds ) );
	}

	/**
	 * The pairs of the objects a plan writes over or takes out (the loop of
	 * plan(), moved out as it was): each item update or remove bound to the
	 * object of this site as it is now and to its pair (bound()).
	 *
	 * @param array[]  $items    The items of the plan (changed in place).
	 * @param array    $live     kind NUL ref => the hash now, or gone (live_now()).
	 * @param array    $compared kind NUL ref => the hash the report compared.
	 * @param int|null $existing The run of the same plan that is open, or null.
	 * @return array|WP_Error pair id => the hash of its snapshot.
	 */
	private static function pairs_of( array &$items, array $live, array $compared, $existing ) {
		$pairs = array();
		foreach ( $items as $n => $item ) {
			if ( isset( $item['back_pair'] ) ) {
				$print = AB_MCP_Sync_Pairs::snapshot( $item['back_pair'] );
				if ( is_wp_error( $print ) ) {
					return $print;
				}
				$items[ $n ]['pair_hash']    = AB_MCP_Sync_Pairs::snapshot_hash( $print );
				$pairs[ $item['back_pair'] ] = $items[ $n ]['pair_hash'];
			}
			if ( ! in_array( $item['op'], array( 'update', 'remove' ), true ) ) {
				continue;
			}
			$key   = $item['kind'] . "\0" . $item['live_ref'];
			$bound = self::bound( $item, $n, $live[ $key ], null === $existing ? (string) ( $compared[ $key ] ?? '' ) : null );
			if ( is_wp_error( $bound ) ) {
				return $bound;
			}
			$items[ $n ]                     = $bound;
			$pairs[ (int) $item['pair_id'] ] = $bound['pair_hash'];
			// The items a menu takes with it, each bound as one that goes by itself.
			foreach ( $item['with'] ?? array() as $i => $one ) {
				$key   = "menu_item\0" . $one['live'];
				$bound = self::bound(
					array(
						'kind'     => 'menu_item',
						'subtype'  => 'nav_menu_item',
						'op'       => 'remove',
						'live_ref' => $one['live'],
						'pair_id'  => $one['pair'],
					),
					$n,
					$live[ $key ],
					null === $existing ? (string) ( $compared[ $key ] ?? '' ) : null
				);
				if ( is_wp_error( $bound ) ) {
					return $bound;
				}
				$items[ $n ]['with'][ $i ] = $one + array(
					'hash'      => $bound['live_hash'],
					'pair_hash' => $bound['pair_hash'],
				);
				$pairs[ (int) $one['pair'] ] = $bound['pair_hash'];
			}
		}
		return $pairs;
	}

	/**
	 * The selection of a plan in its one spelling (plan(); the key of the
	 * replay of decision 15 is made of it): the entries chosen (select), the
	 * choices for conflicts, the entries taken over as draft, all, and the
	 * packages passed (objects and media for a run of the contents, code for
	 * a run of the code, where they may be none: lines_of() asks for those of
	 * the contents). accept, the entries of units of code whose code runs
	 * here that the person releases (Z8b branch 5; E8, Z24), is part of it
	 * where it names an entry, so that a plan without it is spelt as before;
	 * so is uninstall, the entries of plugins removed whose uninstall
	 * routine the person chooses (Z8b branch 6, L3): a field of its own,
	 * each of its numbers in accept as well, else the selection is refused.
	 * The mode of one piece is no argument of the tool: refused here, so the
	 * preview, the state of the token and the call refuse it alike.
	 *
	 * @param array $a Arguments.
	 * @return array|WP_Error all, as_draft, choices, packages, select; accept and uninstall where they name an entry.
	 */
	private static function selection_of( array $a ) {
		if ( array_key_exists( AB_MCP_Sync_Single::MODE, $a ) ) {
			return self::selection( __( 'wp_site_push takes no single_item: the run of one piece is not begun through the tool. Leave it out and choose the entries in select.', 'alphabridge-mcp' ) );
		}
		$select = self::numbers( isset( $a['select'] ) ? $a['select'] : array() );
		$drafts = self::numbers( isset( $a['as_draft'] ) ? $a['as_draft'] : array() );
		$accept = self::numbers( isset( $a['accept'] ) ? $a['accept'] : array() );
		$remove = self::numbers( isset( $a['uninstall'] ) ? $a['uninstall'] : array() );
		$all    = isset( $a['all'] ) && ( true === $a['all'] || 'true' === $a['all'] || 1 === $a['all'] );
		if ( null === $select || null === $drafts ) {
			return self::selection( __( 'select and as_draft are lists of entry numbers of the report.', 'alphabridge-mcp' ) );
		}
		if ( null === $accept ) {
			return self::selection( __( 'accept is a list of entry numbers of the report: the plugins and themes chosen in select whose code runs on this site and whose swap the person releases.', 'alphabridge-mcp' ) );
		}
		if ( null === $remove ) {
			return self::selection( __( 'uninstall is a list of entry numbers of the report: of those in accept, the plugins removed from this site whose uninstall routine the person chooses to run.', 'alphabridge-mcp' ) );
		}
		// The uninstall routine of a plugin runs only where its removal is
		// released as well: a number in uninstall alone releases nothing.
		foreach ( $remove as $n ) {
			if ( ! in_array( $n, $accept, true ) ) {
				/* translators: %d: entry number of the report. */
				return self::selection( sprintf( __( 'Entry %d is in uninstall but not in accept: the uninstall routine of a plugin runs only where its removal is released as well, by its number in accept.', 'alphabridge-mcp' ), $n ) );
			}
		}
		$choices = array();
		foreach ( isset( $a['choices'] ) && is_array( $a['choices'] ) ? $a['choices'] : array() as $choice ) {
			if ( ! is_array( $choice ) || ! isset( $choice['entry'], $choice['choice'] ) || null === self::numbers( array( $choice['entry'] ) ) || ! in_array( $choice['choice'], self::CHOICES, true ) ) {
				return self::selection( __( 'A choice is an object of entry (its number) and choice (staging_wins, keep_live or leave_open).', 'alphabridge-mcp' ) );
			}
			$choices[ (int) $choice['entry'] ] = (string) $choice['choice'];
		}
		if ( array() === $select && array() === $choices && ! $all ) {
			return self::selection( __( 'Nothing is chosen: pass select (entry numbers), choices (for conflicts) or all=true.', 'alphabridge-mcp' ) );
		}
		$packages = isset( $a['packages'] ) ? $a['packages'] : array();
		if ( ! is_array( $packages ) || ! array_is_list( $packages ) || count( $packages ) > AB_MCP_Sync_Proposal::MAX_PACKAGES || array() !== array_filter( $packages, static fn( $id ) => ! is_string( $id ) || 1 !== preg_match( AB_MCP_Sync_Key::ID, $id ) ) ) {
			return self::packages_refusal();
		}
		sort( $select );
		sort( $drafts );
		sort( $accept );
		sort( $remove );
		ksort( $choices );
		$selection = array(
			'all'      => $all,
			'as_draft' => $drafts,
			'choices'  => $choices,
			'packages' => array_values( array_unique( $packages ) ),
			'select'   => $select,
		);
		sort( $selection['packages'] );
		$selection += array() === $accept ? array() : array( 'accept' => $accept );
		return array() === $remove ? $selection : $selection + array( 'uninstall' => $remove );
	}

	/**
	 * The objects of the staging site a run of the contents writes from, by
	 * the packages passed: a run of the contents has at least one, unless
	 * select names only fonts removed on staging (Z8b limit 10, font_out()),
	 * posts in the trash there (trash_out()) and menu items and terms deleted
	 * there (structure_out()), whose steps write nothing
	 * of the staging site.
	 *
	 * @param array  $selection   The selection (selection_of()).
	 * @param string $report_hash The report.
	 * @param array  $entries     The entries of the plan by number.
	 * @return array|WP_Error AB_MCP_Sync_Engine::lines().
	 */
	private static function lines_of( array $selection, $report_hash, array $entries ) {
		if ( array() === $selection['packages'] ) {
			$out = ! $selection['all'] && array() === $selection['choices'] && array() !== $selection['select'];
			foreach ( $selection['select'] as $n ) {
				$out = $out && isset( $entries[ $n ] ) && 'remove' === $entries[ $n ]['action'] && ( AB_MCP_Sync_Out::structure( $entries[ $n ]['kind'], $entries[ $n ]['subtype'] ) || ( 'post' === $entries[ $n ]['kind'] && ( in_array( (string) $entries[ $n ]['subtype'], AB_MCP_Sync_Decision::FONT_POSTS, true ) || AB_MCP_Sync_Out::covers( 'post', $entries[ $n ]['subtype'] ) ) ) );
			}
			return $out ? array( 'lines' => array(), 'held' => array(), 'media' => array() ) : self::packages_refusal();
		}
		return AB_MCP_Sync_Engine::lines(
			array(
				'plan'        => array(
					'packages' => $selection['packages'],
					'objects'  => array_map(
						static fn( array $entry ): array => array(
							'kind'        => $entry['kind'],
							'staging_ref' => AB_MCP_Sync_Post_Writer::bytes( $entry['staging']['ref'] ?? '' ),
						),
						$entries
					),
				),
				'report_hash' => $report_hash,
			)
		);
	}

	/**
	 * The refusal of packages that are no list of ids of packages, or none
	 * where a run of the contents is planned; the page of the person names
	 * it where the person has no packages for the report (AB_MCP_Transfer).
	 *
	 * @return WP_Error
	 */
	public static function packages_refusal() {
		return new WP_Error( 'ab_mcp_sync_push_packages', __( 'A run writes from packages of objects of the staging site: pass packages, the package_ids (32 hex each) this site took over with wp_site_import_chunk (purpose=objects, with this report_hash), made on the staging site with wp_site_export (purpose=objects, report_hash and the refs of the entries).', 'alphabridge-mcp' ) );
	}

	/**
	 * The plan of the code the entrance makes of the selection (of(), D5),
	 * or null where it makes none. A plugin or theme in conflict chosen with
	 * staging_wins goes into it with the hash of its files here as they are
	 * now (Z8b limit 13, chosen_code()): given to of() as chosen, held by
	 * the plan (code_chosen), bound by the token (chosen_state()).
	 *
	 * @param array $found     The report (AB_MCP_Sync_Report::find()).
	 * @param array $entries   The entries of the plan by number.
	 * @param array $selection The selection in its one spelling (selection_of()).
	 * @param array $with      source, anchor, print, report_hash, plan_hash, existing.
	 * @return array|null|WP_Error
	 */
	private static function code_of( array $found, array $entries, array $selection, array $with ) {
		$with['chosen'] = null === self::$code ? array() : self::chosen_code( $entries, $selection['choices'] );
		$unread         = self::chosen_unread( $with['chosen'] );
		if ( null !== $unread ) {
			return $unread;
		}
		$code = self::code_plan( 'of', array( $found, $entries, $selection + array( 'accept' => array() ), $with ) );
		return is_array( $code ) && array() !== $with['chosen'] ? $code + array( 'code_chosen' => $with['chosen'] ) : $code;
	}

	/**
	 * The plugins and themes in conflict a person chose staging_wins for
	 * (Z8b limit 13), each with the hash of its files on this site read now
	 * (AB_MCP_Sync_Env::unit_hash_now()): the plan of the code holds them
	 * (code_chosen) and the token binds them (chosen_state()). Its swap takes
	 * the version of the staging site only while the files here still have
	 * that hash, else the step is locked: plan and choose again (Pro). A
	 * hash not read whole is null: the plan is refused (chosen_unread()).
	 *
	 * @param array $entries The entries of the plan by number.
	 * @param array $choices Entry number => choice.
	 * @return array<int,array{kind:string,ref:string,hash:string|null}>
	 */
	private static function chosen_code( array $entries, array $choices ) {
		$out = array();
		foreach ( $choices as $n => $choice ) {
			$entry = $entries[ $n ] ?? null;
			if ( 'staging_wins' !== $choice || ! is_array( $entry ) || 'environment' !== ( $entry['kind'] ?? null ) || 'choose' !== ( $entry['action'] ?? null ) || ! in_array( $entry['subtype'] ?? null, AB_MCP_Sync_Decision::SWAPPED, true ) ) {
				continue;
			}
			$out[ (int) $n ] = array(
				'kind' => (string) $entry['subtype'],
				'ref'  => (string) $entry['ref'],
				'hash' => AB_MCP_Sync_Env::unit_hash_now( (string) $entry['subtype'], (string) $entry['ref'] ),
			);
		}
		ksort( $out );
		return $out;
	}

	/**
	 * The refusal of a plan that chose staging_wins for a plugin or theme
	 * whose files here could not be read whole just now (chosen_code(): hash
	 * null): the plan locks it before of(), so no token confirms a choice for
	 * files no one saw whole (after Codex on F2); none where each was read.
	 *
	 * @param array $chosen chosen_code().
	 * @return WP_Error|null
	 */
	private static function chosen_unread( array $chosen ) {
		$unread = array_keys( array_filter( $chosen, static fn( $unit ) => null === $unit['hash'] ) );
		if ( array() === $unread ) {
			return null;
		}
		/* translators: %s: the numbers of the entries of the report, separated by commas. */
		return new WP_Error( 'ab_mcp_sync_push_unread', sprintf( __( 'Nothing is planned: the files on this site of a plugin or theme chosen with staging_wins (entry %s) could not be read whole just now, so the choice would stand for files no preview showed. Try again; where it stays so, make a new report (wp_site_diff) and plan again, or choose keep_live or leave_open for it.', 'alphabridge-mcp' ), implode( ', ', $unread ) ) );
	}

	/**
	 * Keep for ten minutes, the life of a token, the hashes of the files here
	 * of the plugins and themes a preview showed chosen with staging_wins
	 * (code_chosen), for this user and these arguments: what mismatched()
	 * compares at the confirmation; nothing for any other plan.
	 *
	 * @param array $a    Arguments (without the token).
	 * @param array $plan plan().
	 */
	private static function keep_shown( array $a, array $plan ) {
		if ( ! empty( $plan['code_chosen'] ) ) {
			set_transient( self::shown_key( $a ), $plan['code_chosen'], 600 );
		}
	}

	/**
	 * The key of keep_shown(): user and arguments, without the token and the
	 * page of the preview (one plan, every page releases it).
	 *
	 * @param array $a Arguments.
	 * @return string
	 */
	private static function shown_key( array $a ) {
		unset( $a['confirm_token'], $a['steps_from'], $a['steps_plan'] );
		return 'ab_mcp_push_chosen_' . hash( 'sha256', get_current_user_id() . "\n" . AB_MCP_Sync_Canon::encode( $a ) );
	}

	/**
	 * The refusal of a confirm_token that does not match (the gate, the tool's
	 * own mismatch; confirmed()) where the files here of a plugin or theme
	 * chosen with staging_wins changed since the preview (Z8b limit 13, the
	 * Free part of Behebung P5, 7): it names the unit and the way by hand,
	 * for a plugin that writes into its own folder meets a fresh preview the
	 * same. Null where none of them changed, or no preview was kept: the
	 * refusal of a token that does not match stands.
	 *
	 * @param array $a Arguments (without the token).
	 * @return WP_Error|null
	 */
	public static function mismatched( array $a ) {
		$plan        = null !== self::$bound && self::$bound['args'] === $a ? self::$bound['plan'] : null;
		self::$bound = null;
		return is_array( $plan ) ? self::chosen_changed( $a, $plan ) : null;
	}

	/**
	 * mismatched() for a plan: the units of code_chosen whose hash differs
	 * from the one the preview showed (keep_shown()).
	 *
	 * @param array $a    Arguments (without the token).
	 * @param array $plan plan().
	 * @return WP_Error|null
	 */
	private static function chosen_changed( array $a, array $plan ) {
		$shown = empty( $plan['code_chosen'] ) ? null : get_transient( self::shown_key( $a ) );
		if ( ! is_array( $shown ) ) {
			return null;
		}
		$units   = array();
		$entries = array();
		foreach ( $plan['code_chosen'] as $n => $unit ) {
			$was = $shown[ $n ] ?? null;
			if ( is_array( $was ) && ( $was['kind'] ?? null ) === $unit['kind'] && ( $was['ref'] ?? null ) === $unit['ref'] && ( $was['hash'] ?? null ) !== $unit['hash'] ) {
				$units[]   = $unit['kind'] . ' ' . $unit['ref'];
				$entries[] = (int) $n;
			}
		}
		if ( array() === $units ) {
			return null;
		}
		/* translators: 1: the plugins and themes, each as its kind and name (plugin akismet), separated by commas, 2: the numbers of their entries of the report, separated by commas. */
		return new WP_Error( 'ab_mcp_sync_push_chosen_changed', sprintf( __( 'Nothing was changed: the files on this site of the %1$s (entry %2$s), chosen with staging_wins, changed between the preview and this confirmation, so the confirm_token does not cover them. A plugin or theme that writes into its own folder (a log, a cache) changes them again before every confirmation, and a fresh preview meets the same. Update it in wp-admin by hand (Plugins, or Appearance → Themes) to its version on the staging site, or plan without it: choose keep_live or leave_open for its entry, then a fresh preview.', 'alphabridge-mcp' ), implode( ', ', $units ), implode( ', ', $entries ) ) );
	}

	/**
	 * Why an entry of the environment is no step of the contents (verdict()):
	 * a unit of code goes in a run of the code of its own. A font file
	 * removed on staging that all=true leaves out is named in not_written
	 * with FONT_GONE, its family and faces first (Codex at the end of the
	 * Free bundle); a font file chosen where no plan of the code takes one
	 * names AlphaBridge Pro.
	 *
	 * @param array  $entry  Entry of the environment.
	 * @param string $action Its action.
	 * @param bool   $all    Whether it comes with all.
	 * @return string
	 */
	private static function code_said( array $entry, $action, $all ) {
		if ( 'font' === $entry['subtype'] && 'remove' === $action && $all ) {
			return AB_MCP_Sync_Said::text( AB_MCP_Sync_Decision::FONT_GONE );
		}
		return __( 'A plugin, a theme, a file of the site (must-use, language, uploads) or a font file is taken over by a run of the code of its own, which holds no step of the contents: plan it without the entries of the contents, by its number in select (and in accept where its code runs on this site); the family and faces of a font follow in a run of the contents after a new report. all=true leaves it out.', 'alphabridge-mcp' ) . ( 'font' === $entry['subtype'] && ! $all ? ' ' . __( 'No plan of the code on this site takes a font file: AlphaBridge Pro is not active with its licence here, or its version takes no font files over yet. Update AlphaBridge Pro (or activate it with its licence), then plan the font file again.', 'alphabridge-mcp' ) : '' );
	}

	/**
	 * The item of an entry for the plan, from what verdict() gave: bound to
	 * the staging line the report compared (its hash), with its size, its
	 * strong references and what its writer adds by the rule plan_item(); or
	 * the refusal of its line or of its writer (the rule plan_check()).
	 * A step remove (a font removed on staging, font_out()) writes nothing
	 * of the staging site and has no staging line.
	 *
	 * @param array $item   The item of verdict(), with source_id.
	 * @param int   $n      Its entry number.
	 * @param array $hashes The hashes of the staging lines of the report, by kind and ref.
	 * @param array $lines  The objects of the staging site (lines_of()).
	 * @param array $numbered All objects of the staging site by their numbers (AB_MCP_Sync_Field_Refs::objects()).
	 * @return array|WP_Error
	 */
	private static function item_of( array $item, $n, array $hashes, array $lines, array $numbered ) {
		if ( 'remove' === $item['op'] ) {
			return $item + array(
				'staging_hash' => '',
				'size'         => 0,
				'refs'         => array(),
			);
		}
		$key = $item['kind'] . "\0" . $item['staging_ref'];
		if ( ! isset( $hashes[ $key ] ) ) {
			/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on the staging site, 3: entry number of the report. */
			return new WP_Error( 'ab_mcp_sync_push_report', sprintf( __( 'The report holds no staging line for the %1$s %2$s of entry %3$d (its packages of the inventory are gone or changed). Make a new report (wp_site_diff) and plan again.', 'alphabridge-mcp' ), $item['kind'], $item['staging_ref'], $n ) );
		}
		$item['staging_hash'] = $hashes[ $key ];
		$line                 = AB_MCP_Sync_Engine::line_of( $item, $lines );
		if ( is_wp_error( $line ) ) {
			return $line;
		}
		$item['size'] = isset( $line['size'] ) ? (int) $line['size'] : 0;
		$item['refs'] = array();
		// What the numbers in its fields name on the staging site: the step
		// asks this site for them (AB_MCP_Sync_Post_Writer::number_of()).
		if ( in_array( $item['kind'], AB_MCP_Sync_Field_Refs::KINDS['post'], true ) && isset( $line['content']['meta'] ) && is_array( $line['content']['meta'] ) ) {
			$item['numbers'] = AB_MCP_Sync_Field_Refs::hits( $line['content']['meta'], $numbered );
		} elseif ( 'theme_mod' === $item['kind'] && isset( $line['content']['row']['value'], $line['identity']['name'] ) ) {
			// A setting of a theme is one field, its value packed as it travels.
			// Its texts that are content ask for the numbers in them as well (AB_MCP_Sync_Refs::rewrite_theme()).
			$field           = (string) ( $line['identity']['theme_mod'] ?? $line['identity']['name'] );
			$texts           = implode( ',', AB_MCP_Sync_Refs::theme_numbers( AB_MCP_Sync_Post_Writer::bytes( $line['content']['row']['value'] ) ) );
			$item['numbers'] = AB_MCP_Sync_Field_Refs::hits( array( array( $field, $line['content']['row']['value'] ), array( $field, $texts ) ), $numbered );
		}
		// What its writer adds to the item of its kind by the rule
		// plan_item() (D4 of the seam): an attachment its files, their
		// bytes and its weak parent (branch 10), a menu the positions it
		// takes (branch 11), a post the references and the name of its
		// order (branch 9b).
		$item = self::writer_rule( $item, 'plan_item', array( $item, $line ), $item );
		foreach ( isset( $line['refs'] ) && is_array( $line['refs'] ) ? $line['refs'] : array() as $ref ) {
			if ( is_array( $ref ) && isset( $ref['space'], $ref['id'] ) && in_array( $ref['space'], array( 'post', 'term' ), true ) && 'strong' === ( $ref['strength'] ?? null ) ) {
				$item['refs'][] = array( (string) $ref['space'], (string) (int) $ref['id'] );
				$item           = self::writer_rule( $item, 'strong_parent', array( $item, $ref ), $item );
			}
		}
		// What its writer already knows would not go, it says here: such an entry stays, before a run is made for the others.
		$no = self::writer_rule( $item, 'plan_check', array( $item, $line ), null );
		return is_wp_error( $no ) ? $no : $item;
	}

	/**
	 * An entry its line or its writer refused (item_of()), as the plan names
	 * what is locked: with the key of the lock and its facts, where a rule of
	 * the object itself refused it.
	 *
	 * @param array    $entry The entry of the report.
	 * @param WP_Error $why   The refusal.
	 * @return array
	 */
	private static function refused_entry( array $entry, WP_Error $why ) {
		$data = (array) $why->get_error_data();
		return array(
			'n'       => (int) $entry['n'],
			'kind'    => (string) $entry['kind'],
			'subtype' => (string) ( $entry['subtype'] ?? '' ),
			'action'  => (string) $entry['action'],
			'result'  => (string) $entry['result'],
			'reason'  => (string) $why->get_error_message(),
			'stage'   => $data['lock']['stage'] ?? null,
		) + ( is_string( $data['lock']['key'] ?? null ) ? array( 'key' => $data['lock']['key'] ) : array() )
			+ ( is_array( $data['facts'] ?? null ) ? array( 'facts' => array_map( 'strval', $data['facts'] ) ) : array() );
	}

	/**
	 * The items of a plan without those that are whole only together with an
	 * entry refused before the run (AB_MCP_Sync_Engine::falls()), as the check
	 * before the first write leaves them: no run writes half of it. What refers
	 * to a refused entry is found by that check. Nothing waits for its order
	 * here (order): the plan orders what goes on after this.
	 *
	 * @param array[] $items   Items by entry number.
	 * @param array[] $refused The items refused, by entry number, each with the identity of its entry.
	 * @param array   $lines   The objects of the staging site (lines_of()).
	 * @param array   $map     space => id on the copy => id here.
	 * @return array{0:array[],1:array[]} The items that go on, and the entries locked.
	 */
	private static function stays_with( array $items, array $refused, array $lines, array $map ) {
		$all = array();
		foreach ( $items + $refused as $n => $item ) {
			$all[] = array( 'seq' => (int) $n ) + $item;
		}
		$wholes = AB_MCP_Sync_Engine::wholes( $all, $lines, $map );
		$fell   = array_diff_key( array_diff( AB_MCP_Sync_Engine::falls( $all, array(), $wholes, array_keys( $refused ) ), array( 'order' ) ), $refused );
		$locked = array();
		foreach ( array_intersect_key( $items, $fell ) as $n => $item ) {
			$for      = array_filter( array_keys( $refused ), static fn( $one ): bool => array() !== array_intersect( $wholes[ (int) $one ] ?? array(), $wholes[ (int) $n ] ?? array() ) );
			$locked[] = array(
				'n'       => (int) $n,
				'kind'    => (string) $item['kind'],
				'subtype' => (string) $item['subtype'],
				'action'  => (string) $item['action'],
				'result'  => '',
				/* translators: %d: entry number of the report. */
				'reason'  => sprintf( __( 'It refers to entry %d, which is locked.', 'alphabridge-mcp' ), (int) ( reset( $for ) ?: array_key_first( $refused ) ) ),
				'stage'   => null,
			);
		}
		return array( array_diff_key( $items, $fell ), $locked );
	}

	/**
	 * The parent step of an attachment the run creates (branch 10; plan()):
	 * an update of the attachment its step made, after it and its post. In
	 * a run of one piece it carries the lists of the step of its attachment
	 * (T2-P2b): it writes the attachment again, and a reference left out
	 * there asks no number here either, a bound target is read again. So is
	 * the step that sets the positions of a new menu (places_last()).
	 *
	 * @param array  $item   The item of the attachment, or of the menu.
	 * @param int    $of     The step that creates it.
	 * @param int    $seq    The number of this step.
	 * @param string $source The source of the run.
	 * @return array
	 */
	private static function attach_step( array $item, $of, $seq, $source ) {
		return array(
			'n'            => (int) $item['n'],
			'kind'         => (string) $item['kind'],
			'subtype'      => (string) $item['subtype'],
			'op'           => 'attach',
			'staging_ref'  => (string) $item['staging_ref'],
			'live_ref'     => null,
			'pair_id'      => null,
			'pair_hash'    => null,
			'live_hash'    => null,
			'as_draft'     => false,
			'choice'       => null,
			'action'       => (string) $item['action'],
			'source_id'    => $source,
			'staging_hash' => (string) $item['staging_hash'],
			'size'         => 0,
			'attach_of'    => $of,
			'seq'          => $seq,
		) + array_intersect_key( $item, array_flip( array( 'single', 'numbers' ) ) );
	}

	/**
	 * The step that gives a page of this site another address, so that the
	 * piece of the run can have the one it has (plan(), with $address): of its
	 * row the slug alone, nothing of the staging site
	 * (AB_MCP_Sync_Post_Writer::target_of()). Its pair is bound as that of any
	 * step that writes over a page; only its base of this site moves on with
	 * the step, so what the copy changed of the page still waits after it.
	 *
	 * @param array[] $entries The entries read.
	 * @param array   $address entry, slug.
	 * @param string  $source  The source of the run.
	 * @return array|WP_Error
	 */
	private static function address_item( array $entries, array $address, $source ) {
		$entry = (array) ( $entries[ $address['entry'] ] ?? array() );
		if ( 'post' !== ( $entry['kind'] ?? null ) || ! isset( $entry['pair']['id'], $entry['live']['ref'], $entry['staging']['ref'] ) || '' === $address['slug'] ) {
			return new WP_Error( 'ab_mcp_sync_push_pair', __( 'The entry names no pair or no object of this site to take out. Make a new report (wp_site_diff) and plan again.', 'alphabridge-mcp' ) );
		}
		return array(
			'n'            => (int) $entry['n'],
			'kind'         => 'post',
			'subtype'      => (string) $entry['subtype'],
			'op'           => 'update',
			'staging_ref'  => (string) $entry['staging']['ref'],
			'live_ref'     => (string) $entry['live']['ref'],
			'pair_id'      => (int) $entry['pair']['id'],
			'pair_hash'    => null,
			'live_hash'    => null,
			'as_draft'     => false,
			'choice'       => null,
			'action'       => 'take_over',
			'source_id'    => $source,
			'staging_hash' => '',
			'size'         => 0,
			AB_MCP_Sync_Post_Writer::ADDRESS => $address['slug'],
		);
	}

	/**
	 * The items of a plan with that step right before its piece, after
	 * whatever the piece comes after: between the two its address answers with
	 * nothing. The piece depends on it, and its check asks the uniqueness of
	 * its address without the page that gives it up (over).
	 *
	 * @param array[] $items The items, ordered.
	 * @param array   $first The step (address_item()), by its entry.
	 * @param int     $piece The entry of the piece.
	 * @return array[]
	 */
	private static function address_first( array $items, array $first, $piece ) {
		$n   = (int) key( $first );
		$out = array();
		foreach ( $items as $m => $item ) {
			if ( (int) $m === (int) $piece ) {
				$out[ $n ]            = $first[ $n ] + array( 'depends_on' => $item['depends_on'] );
				$item['depends_on'][] = $n;
				$item['over']         = (int) $first[ $n ]['live_ref'];
			}
			$out[ $m ] = $item;
		}
		return $out;
	}

	/**
	 * What an entry of the report is for the plan: an item (create, update,
	 * or remove for a font removed on staging, font_out(), and for a post or
	 * page in the trash there, trash_out()), locked (with reason and stage),
	 * or nothing (a choice that writes nothing).
	 *
	 * @param array       $entry    Entry.
	 * @param string|null $choice   The choice for a conflict.
	 * @param bool        $as_draft Whether it is taken over as draft.
	 * @param bool        $all      Whether the entry comes with all.
	 * @param bool        $named    Whether select names its number.
	 * @param array|null  $single   The run of one piece (AB_MCP_Sync_Single::context()), or null.
	 * @return array|null item (in the mode with the lists of its step), or locked.
	 */
	private static function verdict( array $entry, $choice, $as_draft, $all, $named = false, $single = null ) {
		$n      = (int) $entry['n'];
		$action = (string) $entry['action'];
		$lock   = static function ( $reason, $stage = null ) use ( $entry, $n ) {
			return array(
				'locked' => array(
					'n'       => $n,
					'kind'    => (string) $entry['kind'],
					'subtype' => (string) ( $entry['subtype'] ?? '' ),
					'action'  => (string) $entry['action'],
					'result'  => (string) $entry['result'],
					'reason'  => (string) $reason,
					'stage'   => $stage,
				),
			);
		};
		// A unit of code the swap takes over or makes (Z8b branch 5), or a
		// plugin switched, the theme that runs or a unit removed (Z8b branch
		// 6), is never a step of the contents: it has a run of its own (E19,
		// Z30; the plan of the code in Pro), and all=true leaves it out; a
		// font file as well, before its family and faces (Z8b branch 8). A
		// font file chosen comes here only where no plan of the code takes it
		// (AlphaBridge Pro without the fonts, or not active with its licence):
		// its way names Pro, not select again (the round after branch 8). A
		// plugin or theme in conflict chosen with staging_wins as well (Z8b
		// limit 13): never a step of the contents.
		if ( 'environment' === $entry['kind'] && ( in_array( $action, array_merge( array( 'take_over', 'create' ), AB_MCP_Sync_Decision::UNIT_STEPS ), true ) || ( 'choose' === $action && 'staging_wins' === $choice ) ) ) {
			return $lock( self::code_said( $entry, $action, $all ) );
		}
		// The run of one piece: the verdict of the piece in the report, the
		// action before the waiting and the lists of its step (T2, K1 and K5).
		$one = null === $single ? null : AB_MCP_Sync_Single::verdict( $entry, $single, $lock );
		if ( isset( $one['locked'] ) ) {
			return $one;
		}
		$action = isset( $one['action'] ) ? $one['action'] : $action;
		if ( 'choose' === $action ) {
			if ( null === $choice ) {
				if ( $all ) {
					return null;
				}
				return $lock( __( 'A conflict (or an unclear pair): name the choice in choices (staging_wins, keep_live or leave_open).', 'alphabridge-mcp' ) );
			}
			if ( 'staging_wins' !== $choice ) {
				return null;
			}
			// The choice of the person for the piece itself in its run (P2a of
			// «Paaren»): the click confirms the pair before the run begins
			// (begin_for_person()); for every other call the lock stays.
			$chosen = self::chosen_piece( $n, $single, $one );
			if ( 'unclear' === $entry['result'] && ! $chosen ) {
				return $lock( __( 'An unclear pair is written over only after a person confirms its bases (wp_site_pairs action=propose, then confirm).', 'alphabridge-mcp' ) );
			}
		} elseif ( null !== $choice ) {
			/* translators: %d: entry number of the report. */
			return $lock( sprintf( __( 'Entry %d is no conflict; a choice applies to conflicts only.', 'alphabridge-mcp' ), $n ) );
		}
		// The kind as the registration of the writers has it (D4 of the seam):
		// an entry of a kind no writer here writes keeps that lock and its
		// stage where it waits as well (resolving the wait would not make it
		// written); with a writer, the lock its rule plan_lock() gives.
		$w = AB_MCP_Sync_Engine::writer( (string) $entry['kind'], (string) ( $entry['subtype'] ?? '' ) );
		if ( 'locked' === $action || ( 'waits' === $action && null !== $w ) ) {
			$locks = isset( $entry['locks'] ) && is_array( $entry['locks'] ) ? $entry['locks'] : array();
			$first = array() !== $locks ? $locks[0] : null;
			return $lock(
				'locked' === $action
					? ( null === $first ? __( 'Locked in the report.', 'alphabridge-mcp' ) : AB_MCP_Sync_Said::text( (string) $first['reason'] ) )
					/* translators: %s: what the entry waits for, whole sentences in the language of the site. */
					: sprintf( __( 'Waits in the report: %s', 'alphabridge-mcp' ), implode( ' ', array_map( static fn( $w ) => AB_MCP_Sync_Said::text( (string) ( $w['why'] ?? '' ) ), isset( $entry['waits_for'] ) && is_array( $entry['waits_for'] ) ? array_slice( $entry['waits_for'], 0, 3 ) : array() ) ) ),
				null === $first ? null : (string) $first['stage']
			);
		}
		if ( 'remove' === $action && 'post' === $entry['kind'] && in_array( (string) $entry['subtype'], AB_MCP_Sync_Decision::FONT_POSTS, true ) ) {
			// Chosen by its number in a call without all=true only (Codex on
			// F6/F7, 1): beside all=true its number is no choice of its own.
			return self::font_out( $entry, $named && ! $all, $lock );
		}
		if ( 'remove' === $action && AB_MCP_Sync_Out::covers( $entry['kind'], $entry['subtype'] ) ) {
			return self::trash_out( $entry, $named && ! $all, $lock );
		}
		if ( 'remove' === $action && AB_MCP_Sync_Out::structure( $entry['kind'], $entry['subtype'] ) ) {
			return self::structure_out( $entry, $named && ! $all, $lock );
		}
		// An area a widget goes out of (gone, AB_MCP_Sync_Decision::operation_locks()), as whatever is taken out here.
		if ( ! empty( $entry['gone'] ) && ( ! $named || $all ) ) {
			return $lock( __( 'A widget removed from it on staging would be taken out of it on this site as well, so it goes only where select names its entry by its number, never with all=true.', 'alphabridge-mcp' ) );
		}
		if ( ! in_array( $action, array( 'take_over', 'create', 'choose', 'waits' ), true ) ) {
			if ( $all ) {
				return null;
			}
			/* translators: %s: the action of the entry, as the report names it (keep, …). */
			return $lock( sprintf( __( 'The report says %s for this entry: a takeover writes nothing for it.', 'alphabridge-mcp' ), $action ) );
		}
		// What was deleted on this site comes back only where a person chose it: its number, as whatever is taken out here.
		$back = $entry['back'] ?? null;
		if ( null !== $back && ( ! $named || $all || ! isset( $entry['pair']['id'], $entry['live']['ref'] ) ) ) {
			return $lock( AB_MCP_Sync_Said::text( AB_MCP_Sync_Kinds::LOCKS['*:restore_deleted']['reason'] ), AB_MCP_Sync_Kinds::LOCKS['*:restore_deleted']['stage'] );
		}
		// The logo only where the writer of the options says that it writes it.
		if ( null === $w || ( 'option' === $entry['kind'] && AB_MCP_Sync_Option_Schema::LOGO === ( $entry['staging']['ref'] ?? null ) && ! AB_MCP_Sync_Engine::writes_logo() ) ) {
			/* translators: %s: kind of the object, as the tools name it. */
			return $lock( sprintf( __( 'The kind %s is not written by a run of this version.', 'alphabridge-mcp' ), (string) $entry['kind'] ), 'Z8d' );
		}
		$held = self::has_rule( $w, 'plan_lock' ) ? $w::plan_lock( $entry, $as_draft, $lock ) : null;
		if ( null !== $held ) {
			return $held;
		}
		$staging = isset( $entry['staging']['ref'] ) ? (string) $entry['staging']['ref'] : '';
		if ( '' === $staging ) {
			return $lock( __( 'The staging side of this entry has no ref (held by a credential): nothing is written for it.', 'alphabridge-mcp' ) );
		}
		$op = 'create' === $action ? 'create' : 'update';
		if ( 'update' === $op && ( ! isset( $entry['pair']['id'] ) || ! isset( $entry['live']['ref'] ) ) ) {
			return $lock( __( 'The entry names no pair or no object of this site to write over.', 'alphabridge-mcp' ) );
		}
		return array(
			'item' => array(
				'n'           => $n,
				'kind'        => (string) $entry['kind'],
				'subtype'     => (string) $entry['subtype'],
				'op'          => $op,
				'staging_ref' => $staging,
				'live_ref'    => 'update' === $op ? (string) $entry['live']['ref'] : null,
				'pair_id'     => 'update' === $op ? (int) $entry['pair']['id'] : null,
				'pair_hash'   => null,
				'live_hash'   => null,
				'as_draft'    => (bool) $as_draft,
				'choice'      => $choice,
				'action'      => $action,
			) + ( isset( $one['lists'] ) ? array( 'single' => $one['lists'] ) : array() ) + ( empty( $entry['gone'] ) ? array() : array( 'gone' => $entry['gone'] ) )
				// Made anew, it keeps its pair, which the step binds (AB_MCP_Sync_Engine::pair_waits()).
				+ ( null === $back ? array() : array( 'back' => $back ) + ( 'create' === $op ? array( 'back_pair' => (int) $entry['pair']['id'] ) : array() ) ),
		);
	}

	/**
	 * Whether an entry is the piece of the choice of the person in its run
	 * (P2a of «Paaren»): the context of the run names staging_wins, the entry
	 * is its piece, and AB_MCP_Sync_Single::verdict() let it go.
	 *
	 * @param int        $n      The entry.
	 * @param array|null $single AB_MCP_Sync_Single::context(), or null.
	 * @param array|null $one    AB_MCP_Sync_Single::verdict(), or null.
	 * @return bool
	 */
	private static function chosen_piece( $n, $single, $one ) {
		return null !== $single && 'staging_wins' === ( $single['choice'] ?? null ) && (int) $n === (int) $single['n'] && isset( $one['lists'] );
	}

	/**
	 * An item of the plan that writes over or takes out an object of this
	 * site (update, remove; plan()), bound to the object as it is now and to
	 * its pair: the object still there and, where the plan is not given
	 * back, as the report compared it; its pair there and active. A step
	 * remove besides only where the object is as the base of its pair here
	 * (base_live): a report older than the last alignment of the pair could
	 * have compared it in a state the pair no longer holds as its base, and
	 * taking it out would lose that difference (Codex on F6/F7, 3); of a menu
	 * but for the positions the menus have still that the report names (given).
	 * A post or
	 * page for the trash besides only where that base is still one a run or
	 * the copy set (AB_MCP_Sync_Out::ORIGINS), never one a person confirmed.
	 *
	 * @param array       $item     The item.
	 * @param int         $n        Its entry number.
	 * @param string      $hash     The hash of the object now (AB_MCP_Sync_Proposal::live_now()), or gone.
	 * @param string|null $compared The hash the report compared ('' where it holds none); null for a plan given back.
	 * @return array|WP_Error The item with live_hash and pair_hash.
	 */
	private static function bound( array $item, $n, $hash, $compared ) {
		if ( 'gone' === $hash ) {
			/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site, 3: entry number of the report. */
			return new WP_Error( 'ab_mcp_sync_push_gone', sprintf( __( 'The %1$s %2$s of this site (entry %3$d) is gone since the report. Make a new report (wp_site_diff) and plan again.', 'alphabridge-mcp' ), $item['kind'], $item['live_ref'], $n ) );
		}
		if ( null !== $compared && ! hash_equals( $compared, $hash ) ) {
			/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site, 3: entry number of the report. */
			return new WP_Error( 'ab_mcp_sync_push_changed', sprintf( __( 'The %1$s %2$s of this site (entry %3$d) changed since the report (or the report did not read it whole), so what the report says of it no longer holds and it is not written over. Make a new report (wp_site_diff), which compares it as it is now, and plan again.', 'alphabridge-mcp' ), $item['kind'], $item['live_ref'], $n ) );
		}
		$pair = AB_MCP_Sync_Pairs::get( (int) $item['pair_id'] );
		if ( is_wp_error( $pair ) ) {
			// Not read: never said as a pair that is gone.
			return $pair;
		}
		if ( null === $pair ) {
			/* translators: 1: pair number, 2: entry number of the report. */
			return new WP_Error( 'ab_mcp_sync_push_pair', sprintf( __( 'The pair %1$d of entry %2$d is no longer there. Make a new report (wp_site_diff) and plan again.', 'alphabridge-mcp' ), (int) $item['pair_id'], $n ) );
		}
		// The preview of the choice of the person (P2a of «Paaren»): the piece
		// itself, unclear until the click confirms it (begin_for_person()).
		$chosen = 'unclear' === $pair['state'] && 'choose' === ( $item['action'] ?? null ) && isset( $item['single'] );
		if ( 'active' !== $pair['state'] && ! $chosen ) {
			/* translators: 1: pair number, 2: entry number of the report, 3: the state of the pair, as the tools name it (unclear, residual, …). */
			return new WP_Error( 'ab_mcp_sync_push_pair', sprintf( __( 'The pair %1$d of entry %2$d is %3$s since the report, and only an active pair is written over. Make a new report (wp_site_diff) and plan again.', 'alphabridge-mcp' ), (int) $item['pair_id'], $n, $pair['state'] ) );
		}
		$based = ! ( AB_MCP_Sync_Out::step( $item ) || AB_MCP_Sync_Out::removes( $item ) ) || in_array( $pair['base_origin'] ?? null, AB_MCP_Sync_Out::ORIGINS, true );
		if ( 'remove' === $item['op'] && ! hash_equals( (string) $pair['base_live'], (string) $hash ) && ! AB_MCP_Sync_Proposal::was_at( $pair['base_live'], $item['kind'], $item['live_ref'] ) ) {
			$based = $based && isset( $item['given'] ) && null !== AB_MCP_Sync_Proposal::given( $item['live_ref'], $hash, $pair['base_live'], (array) $item['given'] );
		}
		if ( ! $based ) {
			/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site, 3: entry number of the report, 4: pair number. */
			return new WP_Error( 'ab_mcp_sync_push_changed', sprintf( __( 'The %1$s %2$s of this site (entry %3$d) is not as the base of its pair %4$d, so it is not taken out: the report compared it before the pair took its present base. Make a new report (wp_site_diff), which compares it with that base, and plan again.', 'alphabridge-mcp' ), $item['kind'], $item['live_ref'], $n, (int) $item['pair_id'] ) );
		}
		$item['live_hash'] = $hash;
		$item['pair_hash'] = AB_MCP_Sync_Pairs::snapshot_hash( AB_MCP_Sync_Pairs::snapshot( (int) $item['pair_id'] ) );
		return $item;
	}

	/**
	 * A font family or font face removed on staging and unchanged here
	 * (Z8b limit 10, Option A; the report says remove, FONT_GONE): a step
	 * remove only where select names its number in a call without all=true
	 * (with all=true it is named in not_written, or refused where select
	 * names it beside all=true), and only where the writer of its subtype
	 * takes it out with a backup first and lays it in again on the way back
	 * (take_out() and take_in(), AlphaBridge Pro). The run of the contents
	 * takes it out under the lock where it is still as the report compared
	 * it (AB_MCP_Sync_Engine::boundary_out()); it needs no staging line.
	 *
	 * @param array    $entry Entry.
	 * @param bool     $named Whether select names its number, without all=true.
	 * @param callable $lock  The lock of verdict().
	 * @return array item, or locked.
	 */
	private static function font_out( array $entry, $named, callable $lock ) {
		if ( ! $named ) {
			return $lock( __( 'A font removed on staging is taken out of this site only where select names its entry by its number in a call without all=true: choose it by its number (its family and its faces) without all=true. Its font file goes with a later run of the code once no font face here names it, where the report reads the environment of the staging site (wp_site_diff with environment).', 'alphabridge-mcp' ) );
		}
		$w = AB_MCP_Sync_Engine::writer( 'post', (string) $entry['subtype'] );
		if ( ! AB_MCP_Sync_Engine::seam( $w, 'take_out' ) || ! AB_MCP_Sync_Engine::seam( $w, 'take_in' ) ) {
			return $lock( __( 'No writer on this site takes a font family or font face out with a backup first and lays it in again on the way back: AlphaBridge Pro is not active with its licence here, or its version does not take fonts out yet. Renew the licence or activate AlphaBridge Pro (or update it), then plan the entry again.', 'alphabridge-mcp' ) );
		}
		if ( ! isset( $entry['pair']['id'], $entry['live']['ref'] ) ) {
			return $lock( __( 'The entry names no pair or no object of this site to take out. Make a new report (wp_site_diff) and plan again.', 'alphabridge-mcp' ) );
		}
		return array(
			'item' => array(
				'n'           => (int) $entry['n'],
				'kind'        => 'post',
				'subtype'     => (string) $entry['subtype'],
				'op'          => 'remove',
				'staging_ref' => '',
				'live_ref'    => (string) $entry['live']['ref'],
				'pair_id'     => (int) $entry['pair']['id'],
				'pair_hash'   => null,
				'live_hash'   => null,
				'as_draft'    => false,
				'choice'      => null,
				'action'      => 'remove',
				'identity'    => isset( $entry['live']['identity'] ) && is_array( $entry['live']['identity'] ) ? $entry['live']['identity'] : array(),
			),
		);
	}

	/**
	 * A post or page in the trash of the staging site and unchanged here (the
	 * report says remove, AB_MCP_Sync_Decision::TO_TRASH): a step only where
	 * select names its number in a call without all=true, and only where the
	 * entrance takes its type (AB_MCP_Sync_Out) and nothing holds it here
	 * (stays(), with its key). The pages under it are asked in the order of
	 * the plan (children_first()). The step needs no staging line.
	 *
	 * @param array    $entry Entry.
	 * @param bool     $named Whether select names its number, without all=true.
	 * @param callable $lock  The lock of verdict().
	 * @return array item, or locked.
	 */
	private static function trash_out( array $entry, $named, callable $lock ) {
		if ( true !== $named ) {
			return $lock( AB_MCP_Sync_Said::text( AB_MCP_Sync_Decision::TO_TRASH ) );
		}
		$live = (string) ( $entry['live']['ref'] ?? '' );
		if ( ! AB_MCP_Sync_Out::takes( 'post', $entry['subtype'] ) ) {
			return $lock( AB_MCP_Sync_Engine::no_out( 'post', $live ) );
		}
		if ( '' === $live || ! isset( $entry['pair']['id'] ) ) {
			return $lock( __( 'The entry names no pair or no object of this site to take out. Make a new report (wp_site_diff) and plan again.', 'alphabridge-mcp' ) );
		}
		$stays = AB_MCP_Sync_Out::stays( (int) $live, false );
		if ( null !== $stays ) {
			$locked                  = $lock( $stays['text'] );
			$locked['locked']['key'] = $stays['key'];
			return $locked;
		}
		return array(
			'item' => array(
				'n'           => (int) $entry['n'],
				'kind'        => 'post',
				'subtype'     => (string) $entry['subtype'],
				'op'          => 'remove',
				'staging_ref' => (string) ( $entry['staging']['ref'] ?? '' ),
				'live_ref'    => $live,
				'pair_id'     => (int) $entry['pair']['id'],
				'pair_hash'   => null,
				'live_hash'   => null,
				'as_draft'    => false,
				'choice'      => null,
				'action'      => 'remove',
				'identity'    => is_array( $entry['live']['identity'] ?? null ) ? $entry['live']['identity'] : array(),
			),
		);
	}

	/**
	 * A menu, menu item, category or tag deleted on the staging site and unchanged
	 * here (the report says remove, AB_MCP_Sync_Decision::TO_OUT): a step only
	 * where select names its number in a call without all=true, and only where
	 * the entrance takes its kind and its writer takes it out and lays it in
	 * again. What holds it here is asked once the whole plan is known
	 * (structure_first()). The step needs no staging line. That of a menu names
	 * the items it takes with it (with of the entry).
	 *
	 * @param array    $entry Entry.
	 * @param bool     $named Whether select names its number, without all=true.
	 * @param callable $lock  The lock of verdict().
	 * @return array item, or locked.
	 */
	private static function structure_out( array $entry, $named, callable $lock ) {
		if ( true !== $named ) {
			return $lock( AB_MCP_Sync_Said::text( AB_MCP_Sync_Decision::TO_OUT ) );
		}
		$live = (string) ( $entry['live']['ref'] ?? '' );
		$w    = AB_MCP_Sync_Engine::writer( (string) $entry['kind'], (string) $entry['subtype'] );
		if ( ! AB_MCP_Sync_Out::takes( $entry['kind'], $entry['subtype'] ) || ! AB_MCP_Sync_Engine::seam( $w, 'take_out' ) || ! AB_MCP_Sync_Engine::seam( $w, 'take_in' ) ) {
			return $lock( AB_MCP_Sync_Engine::no_out( (string) $entry['kind'], $live ) );
		}
		if ( '' === $live || ! isset( $entry['pair']['id'] ) ) {
			return $lock( __( 'The entry names no pair or no object of this site to take out. Make a new report (wp_site_diff) and plan again.', 'alphabridge-mcp' ) );
		}
		return array(
			'item' => array(
				'n'           => (int) $entry['n'],
				'kind'        => (string) $entry['kind'],
				'subtype'     => (string) $entry['subtype'],
				'op'          => 'remove',
				'staging_ref' => (string) ( $entry['staging']['ref'] ?? '' ),
				'live_ref'    => $live,
				'pair_id'     => (int) $entry['pair']['id'],
				'pair_hash'   => null,
				'live_hash'   => null,
				'as_draft'    => false,
				'choice'      => null,
				'action'      => 'remove',
				'identity'    => is_array( $entry['live']['identity'] ?? null ) ? $entry['live']['identity'] : array(),
			) + ( 'menu' === $entry['kind'] ? array( 'with' => array_values( (array) ( $entry['with'] ?? array() ) ) ) + array_intersect_key( $entry, array( 'given' => true ) ) : array() ),
		);
	}

	/**
	 * Whether the writer of a kind has the rule $rule for the plan (D4 of
	 * the seam), as AB_MCP_Sync_Engine::has_rule() for the engine.
	 *
	 * @param string $w    The writer (AB_MCP_Sync_Engine::writer()).
	 * @param string $rule The name of the rule.
	 * @return bool
	 */
	private static function has_rule( $w, $rule ) {
		return method_exists( $w, $rule );
	}

	/**
	 * What the rule $rule of the writer of an object gives for the plan (D4
	 * and N-c of the seam): its answer to $args where the writer of the kind
	 * and subtype of $of has the rule, else $none, what the core holds for a
	 * kind without it. plan() asks the rules of the writers through it, each
	 * in the place of the line that decided by the kind before.
	 *
	 * @param array  $of   An item of the plan, or a kind and a subtype.
	 * @param string $rule The name of the rule.
	 * @param array  $args The arguments of the rule.
	 * @param mixed  $none What holds where the writer has no such rule.
	 * @return mixed
	 */
	private static function writer_rule( array $of, $rule, array $args, $none = null ) {
		$w = AB_MCP_Sync_Engine::writer( (string) $of['kind'], (string) $of['subtype'] );
		return null !== $w && self::has_rule( $w, $rule ) ? $w::$rule( ...$args ) : $none;
	}

	/**
	 * The locks of the media in a plan, by the rules of the writers of the
	 * kind (D4 of the seam), each entry with its path: a path two
	 * attachments of the run name (shared_paths(), both locked), and a file
	 * an attachment would lay or write over in a folder of the uploads that
	 * a file of the server guards on the staging site and not here
	 * (guarded_write(), by the folders of the report,
	 * AB_MCP_Sync_Media::guarded_of(), null for a report without them): its
	 * file, its sizes and its backups wherever they lie; a change of its
	 * rows only, every file there already, never (Z8b, the media path after
	 * limit 12, Steuerung 14.12. 11:15 (a) and (c1)). In the run of one
	 * piece, then the files of the images that go with it (piece_media()).
	 *
	 * @param array[]       $items   The items of the plan by entry number.
	 * @param array[]       $locked  The entries locked so far.
	 * @param array         $lines   The objects of the staging site (lines_of()).
	 * @param string[]|null $guarded The folders of the report.
	 * @param array|null    $one     AB_MCP_Sync_Single::context(), or null without the mode.
	 * @return array{0:array[],1:array[],2:array|null} The items, the entries locked, $one.
	 */
	private static function media_locks( array $items, array $locked, array $lines, $guarded, $one = null ) {
		foreach ( self::shared_paths( $items ) as $path => $ns ) {
			$held = AB_MCP_Sync_Kinds::lock( 'attachment', 'shared_path' );
			foreach ( $ns as $n ) {
				if ( isset( $items[ $n ] ) ) {
					$locked[] = array(
						'n'       => (int) $n,
						'kind'    => 'attachment',
						'subtype' => (string) $items[ $n ]['subtype'],
						'action'  => (string) $items[ $n ]['action'],
						'result'  => '',
						/* translators: 1: the reason of the lock, a whole sentence in the language of the site, 2: the path of the file under the uploads. */
						'reason'  => sprintf( __( '%1$s (attachment:shared_path) The file %2$s is named by another attachment of this plan as well.', 'alphabridge-mcp' ), AB_MCP_Sync_Said::text( (string) $held['reason'] ), (string) $path ),
						'stage'   => (string) $held['stage'],
					);
					unset( $items[ $n ] );
				}
			}
		}
		$held = AB_MCP_Sync_Kinds::lock( 'attachment', 'guarded_folder' );
		foreach ( $items as $n => $item ) {
			$line = AB_MCP_Sync_Engine::line_of( $item, $lines );
			$path = is_wp_error( $line ) ? null : self::writer_rule( $item, 'guarded_write', array( $line, $guarded ), null );
			if ( null !== $path ) {
				$locked[] = array(
					'n'       => (int) $n,
					'kind'    => (string) $item['kind'],
					'subtype' => (string) $item['subtype'],
					'action'  => (string) $item['action'],
					'result'  => '',
					'reason'  => sprintf( '%1$s (attachment:guarded_folder: %2$s)', AB_MCP_Sync_Said::text( (string) $held['reason'] ), (string) $path ),
					'stage'   => (string) $held['stage'],
				);
				unset( $items[ $n ] );
			}
		}
		// The old sizes of the images (Z8b limit 9): one search over the rows
		// of this site and the lines the plan writes for the whole plan, by
		// the rule retires_checked().
		foreach ( array_keys( AB_MCP_Sync_Writers::all()['attachment'] ?? array() ) as $subtype ) {
			$items = self::writer_rule( array( 'kind' => 'attachment', 'subtype' => $subtype ), 'retires_checked', array( $items, $lines ), $items );
		}
		return null === $one ? array( $items, $locked, null ) : self::piece_media( $items, $locked, $one, $lines );
	}

	/**
	 * The files of the images that go with a piece (T2-P2c; plan() in the
	 * mode of one piece, at the end of media_locks()): an image a file of which the
	 * run would lay and no package of media of the run carries (the rule
	 * media_missing() of its writer, what the check would refuse) is locked
	 * with that reason and the way. Where the piece names it only as its
	 * featured image, it falls out of the run, and the piece leaves that
	 * place out (single.out, case file, with the image by its file and why):
	 * its writer keeps what this site has there (AB_MCP_Sync_Post_Writer::
	 * left_out()). Anywhere else (its contents, also where it is its
	 * featured image as well: the place follows the contents) it stays with
	 * the piece, and whole() refuses the plan, naming it.
	 *
	 * @param array[] $items  The items of the plan by entry number.
	 * @param array[] $locked The entries locked so far.
	 * @param array   $one    AB_MCP_Sync_Single::context().
	 * @param array   $lines  The objects of the staging site (lines_of()).
	 * @return array{0:array[],1:array[],2:array} The items, the entries locked, $one.
	 */
	private static function piece_media( array $items, array $locked, array $one, array $lines ) {
		$line = isset( $items[ $one['n'] ] ) ? AB_MCP_Sync_Engine::line_of( $items[ $one['n'] ], $lines ) : null;
		$refs = is_array( $line ) && isset( $line['refs'] ) && is_array( $line['refs'] ) ? $line['refs'] : array();
		// The image that is the piece itself (P2a of «Paaren», H7): without
		// its file it has no step, and whole() refuses the plan before any
		// pair of it is confirmed.
		$self = is_array( $line ) && 'attachment' === $items[ $one['n'] ]['kind'] ? self::writer_rule( $items[ $one['n'] ], 'media_missing', array( $line, $items[ $one['n'] ], $lines['media'] ?? array() ), null ) : null;
		if ( null !== $self ) {
			$locked[] = self::no_file( $items[ $one['n'] ], (int) $one['n'], (string) $self );
			unset( $items[ $one['n'] ] );
			return array( $items, $locked, $one );
		}
		foreach ( array_intersect_key( $one['chosen'], $one['with'] ) as $key => $n ) {
			$image = isset( $items[ $n ] ) ? AB_MCP_Sync_Engine::line_of( $items[ $n ], $lines ) : null;
			$path  = is_array( $image ) ? self::writer_rule( $items[ $n ], 'media_missing', array( $image, $items[ $n ], $lines['media'] ?? array() ), null ) : null;
			if ( null === $path ) {
				continue;
			}
			$id       = (string) $items[ $n ]['staging_ref'];
			$locked[] = self::no_file( $items[ $n ], (int) $n, (string) $path );
			$why      = $locked[ count( $locked ) - 1 ]['reason'];
			$at = array();
			foreach ( $refs as $ref ) {
				if ( is_array( $ref ) && 'post' === ( $ref['space'] ?? null ) && $id === (string) (int) ( $ref['id'] ?? 0 ) ) {
					$at[] = AB_MCP_Sync_Single::class_of( $ref['at'] ?? '', $ref['strength'] ?? 'strong' );
				}
			}
			if ( array( 'B' ) === array_values( array_unique( $at ) ) && ! AB_MCP_Sync_Types::goes( $items[ $one['n'] ]['subtype'] ?? '' ) ) {
				unset( $one['with'][ $key ] );
				$items[ $one['n'] ]['single']['out'][] = array(
					'at'    => 'meta:_thumbnail_id',
					'space' => 'post',
					'id'    => (int) $id,
					'kind'  => (string) $items[ $n ]['kind'],
					'case'  => 'file',
					'name'  => $items[ $n ]['kind'] . ' ' . (string) ( $image['identity']['file'] ?? $id ),
					'why'   => $why,
				);
			}
			unset( $items[ $n ] );
		}
		return array( $items, $locked, $one );
	}

	/**
	 * The lock of an image of a run of one piece whose file no package of
	 * media of the run carries and this site does not have (piece_media()).
	 *
	 * @param array  $item The item of the image.
	 * @param int    $n    Its entry.
	 * @param string $path The path of the file under the uploads.
	 * @return array The lock, with the reason and the way.
	 */
	private static function no_file( array $item, $n, $path ) {
		return array(
			'n'       => (int) $n,
			'kind'    => (string) $item['kind'],
			'subtype' => (string) $item['subtype'],
			'action'  => (string) $item['action'],
			'result'  => '',
			/* translators: 1: the path of a file under the uploads, 2: attachment id on the staging site. */
			'reason'  => sprintf( __( 'The packages of media of this run hold no file %1$s of the attachment %2$s of the staging site as the report compared it, and this site does not have it. Export the files there (wp_site_export with purpose=media, the report_hash and this attachment), take the package over here (wp_site_import_chunk with purpose=media) and plan again with it in packages.', 'alphabridge-mcp' ), $path, (string) $item['staging_ref'] ),
			'stage'   => null,
		);
	}

	/**
	 * Put the entrance of the planning of the code, or take it away (null):
	 * the class of the plan of the code in Pro, nothing else. Only a loaded
	 * class with every method code_plan() calls (of(), step(), shown(),
	 * bind()), each public and static, takes the place; anything else leaves
	 * it empty (Codex round 8.1, 2).
	 *
	 * @param string|null $code The name of the class.
	 */
	public static function admit_code( $code ) {
		$whole = is_string( $code );
		foreach ( array( 'of', 'step', 'shown', 'bind' ) as $method ) {
			$whole = $whole && method_exists( $code, $method ) && is_callable( array( $code, $method ) );
		}
		self::$code = $whole ? $code : null;
	}

	/**
	 * Whether a choice of staging_wins for a plugin or theme in conflict has
	 * its way on this installation (Z8b limit 13): only where the entrance of
	 * the planning of the code is here (admit_code()), whose run takes the
	 * choice bound to the hash of its files here (chosen_code()). Without it
	 * verdict() locks such a choice with code_said(), whose way leads into
	 * the same lock again, so the report offers no choice and locks the unit
	 * as before, with its way by hand (AB_MCP_Sync_Decision::unit_way()).
	 *
	 * @return bool
	 */
	public static function chooses_code() {
		return null !== self::$code;
	}

	/**
	 * What the method $method of the entrance of the planning of the code
	 * gives (D5 of the seam): its answer to $args where the entrance is here,
	 * else $none, what the core holds without it; a Closure there is called
	 * only then, so what it makes (a refusal) is made only without the
	 * entrance. plan(), begin() and shown() ask the plan of the code through
	 * it, each in the place of the line that called the plan of the code by
	 * its name before.
	 *
	 * @param string $method The name of the method.
	 * @param array  $args   Its arguments.
	 * @param mixed  $none   What holds where the entrance is not here, or a Closure that gives it.
	 * @return mixed
	 */
	private static function code_plan( $method, array $args, $none = null ) {
		if ( null === self::$code ) {
			return $none instanceof Closure ? $none() : $none;
		}
		return call_user_func_array( array( self::$code, $method ), $args );
	}

	/**
	 * What the rule $rule of the writers of the plan gives, a rule over all
	 * its items (D4 of the seam): each writer of a kind and subtype of the
	 * plan is asked once, through writer_rule(), where it has the rule; the
	 * answers merged by their keys in the order of the plan (the first answer
	 * for a key holds). None where no writer has the rule.
	 *
	 * @param array  $items The items of the plan by entry number.
	 * @param string $rule  The name of the rule.
	 * @param array  $args  The arguments of the rule.
	 * @return array
	 */
	private static function writers_rule( array $items, $rule, array $args ) {
		$out   = array();
		$asked = array();
		foreach ( $items as $item ) {
			$w = AB_MCP_Sync_Engine::writer( (string) $item['kind'], (string) $item['subtype'] );
			if ( null === $w || isset( $asked[ $w ] ) ) {
				continue;
			}
			$asked[ $w ] = true;
			$out        += self::writer_rule( $item, $rule, $args, array() );
		}
		return $out;
	}

	/**
	 * The paths two attachments of the plan name (attachment:shared_path):
	 * the answers of the rule shared_paths() of each writer registered for
	 * the kind attachment, whole or by subtype (AB_MCP_Sync_Writers::all()),
	 * merged by path (the first answer for a path holds); none where no
	 * writer of the kind has the rule.
	 *
	 * @param array $items The items of the plan by entry number.
	 * @return array<string,int[]> The entry numbers by path.
	 */
	private static function shared_paths( array $items ) {
		$out = array();
		foreach ( array_keys( AB_MCP_Sync_Writers::all()['attachment'] ?? array() ) as $subtype ) {
			$out += self::writer_rule( array( 'kind' => 'attachment', 'subtype' => $subtype ), 'shared_paths', array( $items ), array() );
		}
		return $out;
	}

	/**
	 * Whether an item is an object of the space of posts, a parent an
	 * attachment may hang under (N-c no. 2 of the seam): a post, a kind of
	 * this plugin, or an object whose writer says so by its rule
	 * made_in_posts() (an attachment).
	 *
	 * @param array $item The item of the plan.
	 * @return bool
	 */
	private static function made_in_posts( array $item ) {
		return 'post' === $item['kind'] || self::writer_rule( $item, 'made_in_posts', array( $item ), false );
	}

	/**
	 * The identity of an object of the plan that is not here, for the
	 * reserve of its backup (N-c no. 4 of the seam): what the rule
	 * absent_identity() of its writer gives (a term: its taxonomy and slug),
	 * else the form of a post, which the core holds for every kind without
	 * the rule.
	 *
	 * @param array $item The item of the plan (kind, subtype, staging_ref).
	 * @return array
	 */
	private static function absent_identity( array $item ) {
		return self::writer_rule( $item, 'absent_identity', array( $item ), array( 'post_type' => (string) ( $item['subtype'] ?? '' ), 'post_name' => (string) $item['staging_ref'], 'theme' => '' ) );
	}

	/**
	 * The items of a plan in their order (order()), where a font family the
	 * run takes out comes after each of its font faces the run takes out as
	 * well (Z8b limit 10, font_out()): the step of the family depends on
	 * theirs and comes last, so that each object goes in its own step and
	 * the step of the family takes no face with it
	 * (AB_MCP_Sync_Engine::boundary_out(); Codex at the end of the Free
	 * bundle); a face whose step does not end done leaves its family
	 * waiting. Nothing of a run waits for an object it takes out. The family
	 * of a face is its parent on this site.
	 *
	 * @param array $items Items by entry number, ordered.
	 * @return array
	 */
	private static function faces_first( array $items ) {
		$families = array();
		foreach ( $items as $n => $item ) {
			if ( 'remove' === $item['op'] && 'wp_font_family' === $item['subtype'] ) {
				$families[ (int) $item['live_ref'] ] = $n;
			}
		}
		$after = array();
		foreach ( array() === $families ? array() : $items as $n => $item ) {
			$family = 'remove' === $item['op'] && 'wp_font_face' === $item['subtype'] ? (int) wp_get_post_parent_id( (int) $item['live_ref'] ) : 0;
			if ( isset( $families[ $family ] ) ) {
				$items[ $families[ $family ] ]['depends_on'][] = $n;
				$after[ $families[ $family ] ]                 = true;
			}
		}
		foreach ( array_keys( $after ) as $n ) {
			$family = $items[ $n ];
			unset( $items[ $n ] );
			$items[ $n ] = $family;
		}
		return $items;
	}

	/**
	 * Whether a writer of the plan orders the steps that move a position
	 * itself, by its rule places() (places_last()); else its rule
	 * after_holders() does, as before.
	 *
	 * @param array $items Items by entry number.
	 * @return bool
	 */
	private static function moves_places( array $items ) {
		foreach ( $items as $item ) {
			if ( null !== self::writer_rule( $item, 'places', array( array() ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The items of a plan in their order (order()), where the steps that move
	 * a position of a menu come after everything else the run writes and
	 * before anything it takes out, so that a visitor sees at each position
	 * the menu of before with its items, then the new one with its items. By
	 * the rule places() of the writer of the menus:
	 *
	 * last: the menus whose step moves a position, by entry number in the
	 * order of their steps, each with the entries it waits for (after) and
	 * what its writer has to know of the positions the run moves (moves). A
	 * menu the run makes is made without its positions; a step of its own
	 * sets them (attach_step()), and what waits for the menu here waits for
	 * that step.
	 * out: the entries that take something out of a menu that gives its
	 * position up, each with the menus whose step it waits for: where that one
	 * does not end done, the menu of before stays with its items.
	 * gone: the menus that go out as a whole and give a position up, each with
	 * what its writer has to know of it (moves): its step compares the menu as it
	 * was before that.
	 *
	 * @param array  $items  Items by entry number, ordered.
	 * @param string $source The source of the run.
	 * @return array Items, the step of a new menu under p<entry number>.
	 */
	private static function places_last( array $items, $source ) {
		$places = self::writers_rule( $items, 'places', array( $items ) );
		$last   = $places['last'] ?? array();
		$step   = static fn( $n ) => isset( $last[ $n ] ) && 'create' === $items[ $n ]['op'] ? 'p' . $n : $n;
		$steps  = array();
		foreach ( $last as $n => $one ) {
			$item = $items[ $n ];
			if ( 'create' === $item['op'] ) {
				$items[ $n ]['places_later'] = true;
				$item                        = self::attach_step( $item, $n, 0, $source ) + array( 'depends_on' => array( $n ) );
			} else {
				$item['places'] = $one['moves'];
				unset( $items[ $n ] );
			}
			$item['depends_on']  = array_values( array_unique( array_merge( $item['depends_on'], array_map( $step, $one['after'] ) ) ) );
			$steps[ $step( $n ) ] = $item;
		}
		foreach ( $places['gone'] ?? array() as $n => $moves ) {
			$items[ $n ]['places'] = $moves;
		}
		foreach ( $places['out'] ?? array() as $n => $after ) {
			$items[ $n ]['depends_on'] = array_values( array_unique( array_merge( $items[ $n ]['depends_on'], array_map( $step, $after ) ) ) );
		}
		$out = array_filter( $items, static fn( array $item ): bool => AB_MCP_Sync_Out::step( $item ) || AB_MCP_Sync_Out::removes( $item ) );
		return array_diff_key( $items, $out ) + $steps + $out;
	}

	/**
	 * The items in the order of their references: a target created in the
	 * same run comes first (depends_on); a cycle is locked. The rank where
	 * nothing else orders: what the rule first_by_depth() of the writer of
	 * an item gives (a term, by its depth; N-c no. 5 of the seam), else the
	 * rank of the core.
	 *
	 * @param array  $items  Items by entry number.
	 * @param string $source The source of the run.
	 * @param array  $lines  The objects of the staging site (lines_of()), for what the new versions show.
	 * @return array{items:array,locked:array}|WP_Error
	 */
	private static function order( array $items, $source, array $lines = array() ) {
		// The objects the run creates, by the space of their ids: a post in
		// the space of posts, a term in the space of terms (a new post in a
		// new category, a new term under a new parent: branch 9).
		$at = array();
		foreach ( $items as $n => $item ) {
			if ( 'create' === $item['op'] ) {
				// A menu in the space of terms, a menu item in that of posts
				// (branch 11; the spaces of the pairs).
				$at[ ( in_array( $item['kind'], AB_MCP_Sync_Proposal::SPACES['term'], true ) ? 'term' : 'post' ) . "\0" . $item['staging_ref'] ] = $n;
			}
		}
		// The objects of the kind post the run writes, created or changed, by
		// their staging id and by the name another object names them by
		// (branch 9b, Codex round 1, B).
		$posts = array();
		$named = array();
		foreach ( $items as $n => $item ) {
			if ( 'post' !== $item['kind'] || 'remove' === $item['op'] ) {
				continue;
			}
			$posts[ (int) $item['staging_ref'] ] = $n;
			if ( isset( $item['order_name'] ) && null !== $item['order_name'] ) {
				$named[ (string) $item['order_name'] ] = $n;
			}
		}
		$edges    = array();
		$exchange = array();
		foreach ( $items as $n => $item ) {
			$items[ $n ]['depends_on'] = array();
			$items[ $n ]['after']      = array();
			foreach ( $item['refs'] as list( $space, $id ) ) {
				$key = $space . "\0" . $id;
				if ( isset( $at[ $key ] ) && $at[ $key ] !== $n ) {
					$items[ $n ]['depends_on'][] = $at[ $key ];
					$edges[ $n ][ $at[ $key ] ] = true;
				} elseif ( isset( $at[ $key ] ) ) {
					$edges[ $n ][ $n ] = true;
				}
			}
			// Each reference the boundary asks (a reusable block or a
			// navigation by its ref, a template part by theme and slug, the
			// template of a page) is an edge where its target is written in
			// the same run. It is a dependency only where this site could not
			// resolve the target without its step (a target the run creates
			// and that has no row and no file of the active theme here:
			// without it the boundary refuses the object; a cycle is locked);
			// else it is an order, the target first, the object written all
			// the same where the target fails (a target the run changes, or a
			// new row of a part the theme has as a file; Codex rounds 1 and 2).
			$targets = array();
			foreach ( isset( $item['order_refs']['posts'] ) ? $item['order_refs']['posts'] : array() as $id ) {
				if ( isset( $posts[ (int) $id ] ) ) {
					$targets[] = array( $posts[ (int) $id ], false );
				}
			}
			foreach ( array( 'parts', 'templates' ) as $list ) {
				foreach ( isset( $item['order_refs'][ $list ] ) ? $item['order_refs'][ $list ] : array() as $name ) {
					if ( isset( $named[ (string) $name ] ) ) {
						$targets[] = array( $named[ (string) $name ], isset( $item['order_refs']['here'][ (string) $name ] ) );
					}
				}
			}
			foreach ( $targets as list( $m, $here ) ) {
				if ( $m === $n ) {
					continue;
				}
				if ( 'create' === $items[ $m ]['op'] && ! $here ) {
					$items[ $n ]['depends_on'][] = $m;
					$edges[ $n ][ $m ]           = true;
				} else {
					$items[ $n ]['after'][] = $m;
				}
			}
			// A menu after the menus of the run whose positions it takes (B2).
			foreach ( isset( $item['menu_after'] ) ? $item['menu_after'] : array() as $m ) {
				if ( $m !== $n && isset( $items[ $m ] ) ) {
					$items[ $n ]['after'][] = $m;
					$exchange[ $n ][ $m ]   = true;
				}
			}
			$items[ $n ]['after'] = array_values( array_unique( $items[ $n ]['after'] ) );
			$items[ $n ]['depends_on'] = array_values( array_unique( $items[ $n ]['depends_on'] ) );
		}
		list( $items, $locked ) = self::children_first( $items );
		list( $items, $more )   = self::shown_first( $items, $lines );
		$locked                 = array_merge( $locked, $more );
		$new                    = self::items_made( $items, $source );
		if ( is_wp_error( $new ) ) {
			return $new;
		}
		list( $items, $more )   = self::structure_first( $items, $new, $lines );
		$locked                 = array_merge( $locked, $more );
		// Menus that take each other's position (an exchange: a loop of these
		// orders) are locked, each of them: no order lets every step find the
		// others as planned (B2, menu:position_exchange), and none of them is
		// written halfway.
		foreach ( AB_MCP_Sync_Decision::cycles( $exchange ) as $members ) {
			$lock = self::writer_rule( $items[ reset( $members ) ], 'exchange_lock', array(), AB_MCP_Sync_Kinds::lock( 'menu', 'position_exchange' ) );
			foreach ( $members as $n ) {
				if ( isset( $items[ $n ] ) ) {
					$locked[] = array(
						'n'       => (int) $n,
						'kind'    => $items[ $n ]['kind'],
						'subtype' => $items[ $n ]['subtype'],
						'action'  => $items[ $n ]['action'],
						'result'  => '',
						'reason'  => sprintf( '%1$s (%2$s)', AB_MCP_Sync_Said::text( (string) $lock['reason'] ), (string) $lock['key'] ),
						'stage'   => $lock['stage'],
					);
					unset( $items[ $n ] );
				}
			}
		}
		foreach ( AB_MCP_Sync_Decision::cycles( $edges ) as $members ) {
			$lock = AB_MCP_Sync_Kinds::lock( 'post', 'mutual_references' );
			foreach ( $members as $n ) {
				if ( isset( $items[ $n ] ) ) {
					$locked[] = array(
						'n'       => (int) $n,
						'kind'    => $items[ $n ]['kind'],
						'subtype' => $items[ $n ]['subtype'],
						'action'  => $items[ $n ]['action'],
						'result'  => '',
						'reason'  => AB_MCP_Sync_Said::text( (string) $lock['reason'] ),
						'stage'   => $lock['stage'],
					);
					unset( $items[ $n ] );
				}
			}
		}
		// Whatever depends on a locked member is locked as well.
		$changed = true;
		$rounds  = 0;
		while ( $changed && $rounds < 2000 ) {
			$changed = false;
			++$rounds;
			foreach ( $items as $n => $item ) {
				foreach ( $item['depends_on'] as $m ) {
					if ( ! isset( $items[ $m ] ) ) {
						$locked[] = array(
							'n'       => (int) $n,
							'kind'    => $item['kind'],
							'subtype' => $item['subtype'],
							'action'  => $item['action'],
							'result'  => '',
							/* translators: %d: entry number of the report. */
							'reason'  => sprintf( __( 'It refers to entry %d, which is locked.', 'alphabridge-mcp' ), (int) $m ),
							'stage'   => null,
						);
						unset( $items[ $n ] );
						$changed = true;
						break;
					}
				}
			}
		}
		// Topological order: each time the first entry whose targets are
		// placed, the terms first by their depth in the tree the run leaves
		// (term_depths(): written from the root of that tree down, all the
		// ancestors of a term stand where the run puts them when it is
		// written, and as that tree has no loop, its new parent is never one
		// of its descendants; branch 9, Codex rounds 1 and 2, B4), then by the
		// rank the writer of each object gives (plan_rank(), branch 9b), then
		// the other objects; within the same depth by the entry of the report
		// (stable, whatever order the entries came in). The order is no
		// dependency: a step whose term deviates leaves the others to run,
		// and each step asks its own loop of parents as it writes
		// (term:parent, fail closed).
		$ordered = array();
		$placed  = array();
		$left    = $items;
		uksort(
			$left,
			static function ( $a, $b ) use ( $items ) {
				$rank = static function ( $n ) use ( $items ) {
					if ( AB_MCP_Sync_Out::step( $items[ $n ] ) || AB_MCP_Sync_Out::removes( $items[ $n ] ) ) {
						// Out after everything the run writes (phase 6): the menus and menu items, the posts into
						// the trash, then the terms. The way back brings the terms first.
						return array( 2, array( 'menu' => 0, 'menu_item' => 0, 'term' => 2 )[ $items[ $n ]['kind'] ] ?? 1, (int) $n );
					}
					if ( null !== ( $first = self::writer_rule( $items[ $n ], 'first_by_depth', array( $items[ $n ], $n ) ) ) ) {
						return $first;
					}
					// The rank the writer of the object gives, lower first (its rule
					// plan_rank(); branch 9b, Zweig 7: in Pro the template parts, then
					// the templates first, a navigation last), 0 without one or a number.
					$rank = self::writer_rule( $items[ $n ], 'plan_rank', array( $items[ $n ] ), 0 );
					return array( 1, is_int( $rank ) ? $rank : 0, (int) $n );
				};
				return $rank( $a ) <=> $rank( $b );
			}
		);
		$rounds = 0;
		while ( array() !== $left && $rounds < self::MAX_OBJECTS + 1 ) {
			++$rounds;
			$progress = false;
			// The first entry whose dependencies and changed targets are
			// placed (a changed target no longer in the plan counts as placed);
			// where the changed targets close a loop of their own, the first
			// whose dependencies are placed (they are an order, no dependency).
			foreach ( array( true, false ) as $with_after ) {
				foreach ( $left as $n => $item ) {
					$ready = true;
					foreach ( $item['depends_on'] as $m ) {
						if ( ! isset( $placed[ $m ] ) ) {
							$ready = false;
						}
					}
					foreach ( $with_after ? $item['after'] : array() as $m ) {
						if ( isset( $left[ $m ] ) ) {
							$ready = false;
						}
					}
					if ( $ready ) {
						$ordered[ $n ] = $item;
						$placed[ $n ]  = true;
						unset( $left[ $n ] );
						$progress = true;
						break 2;
					}
				}
			}
			if ( ! $progress ) {
				return new WP_Error( 'ab_mcp_sync_push_order', __( 'The objects chosen cannot be ordered by their references (a cycle the lock did not catch). Choose fewer objects.', 'alphabridge-mcp' ) );
			}
		}
		return array(
			'items'  => $ordered,
			'locked' => $locked,
		);
	}

	/**
	 * The posts for the trash (trash_out()) in the order of what lies under
	 * them (order()): a page above waits for the step of each page under it
	 * that goes as well (depends_on), so that one that stays after all leaves
	 * it where it is. One under it that does not go locks the page above, for
	 * its address would change; whatever waits for that one is locked by
	 * order(). Every post under them is asked, in one query; where that does
	 * not read, none of them goes.
	 *
	 * @param array $items Items by entry number, each with depends_on.
	 * @return array{0:array,1:array} The items that go on, and the entries locked, each with its key (AB_MCP_Sync_Out::stays()).
	 */
	private static function children_first( array $items ) {
		$locked = array();
		$at     = array();
		foreach ( $items as $n => $item ) {
			if ( AB_MCP_Sync_Out::step( $item ) ) {
				$at[ (int) $item['live_ref'] ] = $n;
			}
		}
		$under = AB_MCP_Sync_Rows::children( array_keys( $at ) );
		foreach ( $at as $id => $n ) {
			$stay = array();
			foreach ( $under[ $id ] ?? array() as $child ) {
				if ( isset( $at[ $child ] ) ) {
					$items[ $n ]['depends_on'][] = $at[ $child ];
				} else {
					$stay[] = $child;
				}
			}
			$why = null === $under ? AB_MCP_Sync_Out::unread() : ( array() === $stay ? null : AB_MCP_Sync_Out::under( $stay ) );
			if ( null !== $why ) {
				$locked[] = array(
					'n'       => (int) $n,
					'kind'    => $items[ $n ]['kind'],
					'subtype' => $items[ $n ]['subtype'],
					'action'  => $items[ $n ]['action'],
					'result'  => '',
					'reason'  => $why['text'],
					'stage'   => null,
					'key'     => $why['key'],
				);
				unset( $items[ $n ] );
			}
		}
		return array( $items, $locked );
	}

	/**
	 * What the site editor keeps and the run lays into the trash, where nothing of
	 * the theme takes its place, in the order of what shows it (order()), as
	 * children_first(): it waits for the step of everything that names it and goes
	 * too (depends_on). Where something of this site shows it once the run is
	 * through, it is locked (AB_MCP_Sync_Out::once_gone(), which the question asks
	 * as well).
	 *
	 * @param array $items Items by entry number, each with depends_on.
	 * @param array $lines The objects of the staging site.
	 * @return array{0:array,1:array} The items that go on, and the entries locked, each with its key (AB_MCP_Sync_Out::used()).
	 */
	private static function shown_first( array $items, array $lines ) {
		$locked = array();
		$of     = array();
		$at     = array();
		foreach ( $items as $n => $item ) {
			if ( ! AB_MCP_Sync_Out::step( $item ) ) {
				continue;
			}
			$id        = (int) $item['live_ref'];
			$at[ $id ] = $n;
			if ( AB_MCP_Sync_Out::site( $item['kind'], $item['subtype'] ) && ! AB_MCP_Sync_Out::reset( $id ) ) {
				$of[ $n ] = array( 'live' => $id, 'there' => (string) $item['staging_ref'] );
			}
		}
		if ( array() === $of ) {
			return array( $items, $locked );
		}
		$said = AB_MCP_Sync_Out::once_gone( $of, array_fill_keys( array_keys( array_diff( $at, array_keys( $of ) ) ), true ), self::versions_of( $items, $lines ) );
		foreach ( $said['goes'] as $n => $first ) {
			$items[ $n ]['depends_on'] = array_values( array_unique( array_merge( $items[ $n ]['depends_on'], array_values( array_intersect_key( $at, array_flip( $first ) ) ) ) ) );
		}
		foreach ( $said['stays'] as $n => $why ) {
			$locked[] = array(
				'n'       => (int) $n,
				'kind'    => $items[ $n ]['kind'],
				'subtype' => $items[ $n ]['subtype'],
				'action'  => $items[ $n ]['action'],
				'result'  => '',
				'reason'  => $why['text'],
				'stage'   => null,
				'key'     => $why['key'],
			);
			unset( $items[ $n ] );
		}
		return array( $items, $locked );
	}

	/**
	 * What the run writes by its new versions (AB_MCP_Sync_Out::versions()), for
	 * what still shows a thing it takes out.
	 *
	 * @param array $items Items by entry number.
	 * @param array $lines The objects of the staging site.
	 * @return array[]
	 */
	private static function versions_of( array $items, array $lines ) {
		$written = array();
		foreach ( $items as $item ) {
			if ( 'remove' !== $item['op'] ) {
				$written[] = array(
					'kind'    => (string) $item['kind'],
					'subtype' => (string) $item['subtype'],
					'ref'     => (string) $item['staging_ref'],
					'live'    => 'create' === $item['op'] ? 0 : (int) ( $item['live_ref'] ?? 0 ),
				);
			}
		}
		return AB_MCP_Sync_Out::versions( $written, $lines );
	}

	/**
	 * The menus, menu items and terms the run takes out (structure_out()) in the order
	 * of what is under them (order()), as children_first(): one above waits for
	 * the step of each under it. One that something needs which neither goes
	 * nor is written by the run is locked (AB_MCP_Sync_Out::holds()), and
	 * with it whatever only went because it went. An item that goes out of a
	 * menu waits for the step of each one the run makes in that menu: where one
	 * is not written, the menu keeps the items it has. The items a menu takes
	 * with it hold nothing they name.
	 *
	 * @param array              $items Items by entry number, each with depends_on.
	 * @param array<string,int[]> $new   items_made().
	 * @param array              $lines The objects of the staging site.
	 * @return array{0:array,1:array} The items that go on, and the entries locked, each with its key.
	 */
	private static function structure_first( array $items, array $new, array $lines ) {
		$locked = array();
		$goes   = array();
		foreach ( $items as $n => $item ) {
			if ( isset( $item['live_ref'] ) ) {
				$goes[ $item['kind'] ][ (int) $item['live_ref'] ] = $n;
			}
			foreach ( $item['with'] ?? array() as $one ) {
				$goes['menu_item'][ (int) $one['live'] ] = $n;
			}
		}
		$out   = array_filter( $items, array( 'AB_MCP_Sync_Out', 'removes' ) );
		$after = in_array( 'menu', array_column( $out, 'kind' ), true ) ? array(
			'writes' => self::versions_of( $items, $lines ),
			'goes'   => array_fill_keys( array_map( 'intval', array_column( array_filter( $items, array( 'AB_MCP_Sync_Out', 'step' ) ), 'live_ref' ) ), true ),
		) : array();
		do {
			$was = count( $out );
			foreach ( $out as $n => $item ) {
				$own = AB_MCP_Sync_Out::with_menu( $item );
				$why = AB_MCP_Sync_Out::holds( $item['kind'], $item['subtype'], (int) $item['live_ref'], array() === $own ? $goes : $own, (string) $item['staging_ref'], $after );
				if ( null !== $why ) {
					$locked[] = array(
						'n'       => (int) $n,
						'kind'    => $item['kind'],
						'subtype' => $item['subtype'],
						'action'  => $item['action'],
						'result'  => '',
						'reason'  => $why['text'],
						'stage'   => null,
						'key'     => $why['key'],
					);
					unset( $out[ $n ], $items[ $n ], $goes[ $item['kind'] ][ (int) $item['live_ref'] ] );
					$goes['menu_item'] = array_diff_key( $goes['menu_item'] ?? array(), $own['menu_item'] ?? array() );
				}
			}
		} while ( count( $out ) < $was );
		foreach ( $out as $n => $item ) {
			foreach ( (array) AB_MCP_Sync_Out::hanging( $item['kind'], (int) $item['live_ref'], $item['subtype'] ) as list( $of, $ids ) ) {
				foreach ( $of === $item['kind'] ? array_intersect_key( $goes[ $of ], array_flip( $ids ) ) : array() as $m ) {
					if ( isset( $out[ $m ] ) ) {
						$items[ $n ]['depends_on'][] = $m;
					}
				}
			}
			foreach ( 'menu_item' === $item['kind'] ? (array) ( $item['identity']['menus'] ?? array() ) : array() as $menu ) {
				$items[ $n ]['depends_on'] = array_values( array_unique( array_merge( $items[ $n ]['depends_on'], $new[ (string) $menu ] ?? array() ) ) );
			}
		}
		return array( $items, $locked );
	}

	/**
	 * The menu items the run makes, by the menu of this site they come into:
	 * the counterpart of the one they hang in on the staging site. Those of a
	 * menu the run makes itself are none of them: nothing goes out of it.
	 *
	 * @param array  $items  Items by entry number.
	 * @param string $source The source of the run.
	 * @return array<string,int[]>|WP_Error By the number of the menu here, the entry numbers.
	 */
	private static function items_made( array $items, $source ) {
		$out  = array();
		$here = array();
		foreach ( $items as $n => $item ) {
			foreach ( 'menu_item' === $item['kind'] && 'create' === $item['op'] ? $item['refs'] : array() as list( $space, $ref ) ) {
				if ( 'term' !== $space ) {
					continue;
				}
				if ( ! array_key_exists( (string) $ref, $here ) ) {
					$pair = AB_MCP_Sync_Pairs::find_staging( (string) $source, 'menu', (string) $ref );
					if ( is_wp_error( $pair ) ) {
						return $pair;
					}
					$here[ (string) $ref ] = $pair['live_ref'] ?? null;
				}
				if ( null !== $here[ (string) $ref ] ) {
					$out[ (string) $here[ (string) $ref ] ][] = (int) $n;
				}
			}
		}
		return $out;
	}

	/**
	 * What the rule depths() of the writers of the plan gives, for the order
	 * (N-c no. 6 to 8 of the seam): the depth of each term the run writes in
	 * the tree it leaves; none where no writer of the plan has the rule.
	 *
	 * @param array    $items  The items of the plan (kind, op, staging_ref, live_ref, subtype, parent_ref).
	 * @param callable $mapped Staging id of a term => its id here, or null.
	 * @return array<int,int> n => depth, for the terms.
	 */
	private static function term_depths( array $items, callable $mapped ) {
		return self::writers_rule( $items, 'depths', array( $items, $mapped ) );
	}

	/**
	 * Every entry of a report that is done.
	 *
	 * @param array $found AB_MCP_Sync_Report::find().
	 * @return array<int,array>|WP_Error
	 */
	private static function all_entries( array $found ) {
		$out = array();
		foreach ( $found['index']['parts'] as $part ) {
			$list = AB_MCP_Sync_Proposal::read_part( $found['gid'], $part, AB_MCP_Sync_Report::concurrent() );
			if ( is_wp_error( $list ) ) {
				return $list;
			}
			foreach ( $list as $entry ) {
				if ( is_array( $entry ) && isset( $entry['n'] ) ) {
					$out[ (int) $entry['n'] ] = $entry;
				}
			}
		}
		return $out;
	}

	/* ----------------------------------------------------------- begin */

	/**
	 * begin() for the plan of this call. call() takes the plan state() of
	 * the gate bound in this request (planned()), else it plans anew; a
	 * plan that chose staging_wins for a plugin or theme
	 * in conflict (code_chosen, Z8b limit 13) begins only where the token
	 * passed its check in this request for this very plan, the hash of its
	 * files here as the preview showed it: where the plugin wrote into its
	 * folder in between, its swap would replace files no person saw, so it
	 * is refused, the unit named with the way by hand (chosen_changed()),
	 * else as a token that does not match, with its way (after Codex
	 * on F2). So does a plan that moves old sizes into the backup (retires,
	 * Z8b limit 9): only those the confirmed preview named go, a size no row
	 * names only since then stays (the token does not match). Any other
	 * plan begins as before.
	 *
	 * @param array $a    Arguments (without the token).
	 * @param array $plan plan().
	 * @return array|WP_Error
	 */
	private static function confirmed( array $a, array $plan ) {
		require_once dirname( __DIR__ ) . '/class-confirm-token.php';
		if ( ( ! empty( $plan['code_chosen'] ) || array() !== self::retires_state( $plan ) ) && ! AB_MCP_Confirm_Token::passed( 'wp_site_push', $a, self::fingerprint( $plan ) ) ) {
			$changed = self::chosen_changed( $a, $plan );
			if ( null !== $changed ) {
				return $changed;
			}
			return AB_MCP_Confirm_Token::mismatch();
		}
		return self::begin( $plan );
	}

	/**
	 * Make the run of a confirmed plan, or give the run of the same plan
	 * back (the replay).
	 *
	 * @param array $plan plan().
	 * @return array|WP_Error
	 */
	private static function begin( array $plan ) {
		if ( isset( $plan['existing_run'] ) ) {
			$run = AB_MCP_Sync_Run::get( (int) $plan['existing_run'] );
			if ( is_array( $run ) ) {
				return self::replay( $run );
			}
		}
		$stored = $plan;
		unset( $stored['steps'], $stored['state'], $stored['existing_run'], $stored['resources'], $stored['locked'], $stored['skipped'], $stored['code_shown'] );
		$run = AB_MCP_Sync_Run::create(
			array(
				'type'        => 'push',
				'source_id'   => $plan['source_id'],
				'key_id'      => $plan['key_id'],
				'pair_print'  => $plan['pair_print'],
				'report_hash' => $plan['report_hash'],
				'plan_hash'   => $plan['plan_hash'],
				'user_id'     => get_current_user_id(),
				'connection'  => AB_MCP_Sync_Run::connection(),
				'expires'     => AB_MCP_Sync_Run::now() + self::EXPIRES,
				'budget'      => array( 'bytes' => (int) $plan['bytes'] ),
				'plan'        => $stored,
			),
			$plan['steps']
		);
		if ( is_wp_error( $run ) ) {
			return $run;
		}
		if ( isset( $plan['code'] ) ) {
			// A run of the code keeps what it reads until its swaps (the
			// packages of the environment of its report, its packages of code;
			// Z8b branch 5, V20 of its pre-check): each binding checked, and a
			// run that cannot keep them is not left open; without the entrance
			// it is refused as plan() refuses it then (D5).
			$bound = self::code_plan( 'bind', array( $plan, (int) $run['run_id'] ), static function () { return self::packages_refusal(); } );
			if ( is_wp_error( $bound ) ) {
				$closed = AB_MCP_Sync_Engine::abort( $run );
				/* translators: 1: why (one or more whole sentences), 2: run number. */
				return is_wp_error( $closed ) ? $closed : new WP_Error( $bound->get_error_code(), sprintf( __( '%1$s Run %2$d was made for this plan and closed again as aborted at once: nothing was staged or written. Call wp_site_push action=plan again once the packages are there.', 'alphabridge-mcp' ), $bound->get_error_message(), (int) $run['run_id'] ) );
			}
		}
		// The packages of objects are bound to the run: kept while it is not closed.
		foreach ( $plan['packages'] as $package_id ) {
			self::bind_package( $package_id, (int) $run['run_id'] );
		}
		$shown = AB_MCP_Sync_Run::shown( $run );
		if ( is_wp_error( $shown ) ) {
			return $shown;
		}
		$shown['created_now'] = true;
		$shown['locked']      = $plan['locked'];
		$shown['resources']   = $plan['resources']['level'];
		/* translators: %d: number of steps of the run. */
		$shown['next']        = sprintf( _n( 'The run is made with %d step and nothing is written yet.', 'The run is made with %d steps and nothing is written yet.', count( $plan['steps'] ), 'alphabridge-mcp' ), count( $plan['steps'] ) ) . ( isset( $plan['code'] )
			? ' Call action=next with this run_id: the first step checks the means; then each unit is staged in the protected store (over as many calls as the check of its PHP files takes, nothing of this site changes) and swapped (one call under the lock, with the probe of the site before and after; where the home page, wp-admin or the REST API answered before and ends in an error now, the old version goes back at once and the step ends failed); then the caches, then the check of the run closes it. Steps of language, font and upload files go several in one call where the run of the code here allows it, each a step of its own; a call answers with the result of the last step it ran, and status shows each step and the whole run. A run of the code holds no step of the contents: make a new report (wp_site_diff) after it.'
			: ' Call action=next with this run_id: the first step checks everything before the first write, each next one writes one object under the lock with its backup and journal, then the caches, then the check of the run closes it. Each step answers with its result; status shows the whole run.' );
		return $shown;
	}

	/**
	 * The run of the same plan given back (the replay of decision 15): a
	 * call counted on it, created_now false.
	 *
	 * @param array $run The run, as AB_MCP_Sync_Run::get() read it.
	 * @return array|WP_Error
	 */
	private static function replay( array $run ) {
		AB_MCP_Sync_Run::touch( (int) $run['run_id'], true );
		$shown = AB_MCP_Sync_Run::shown( $run );
		if ( is_wp_error( $shown ) ) {
			return $shown;
		}
		$shown['created_now'] = false;
		$shown['next']        = __( 'This plan has its run already (the same report, selection, account and connection).', 'alphabridge-mcp' ) . ' Go on with it: action=next with this run_id.';
		return $shown;
	}

	/**
	 * Bind the group of a package of objects to the run.
	 *
	 * @param string $package_id Package.
	 * @param int    $run_id     Run.
	 */
	private static function bind_package( $package_id, $run_id ) {
		$groups = AB_MCP_Protected_Store::groups( 'in' );
		if ( is_wp_error( $groups ) ) {
			return;
		}
		foreach ( $groups as $group ) {
			if ( AB_MCP_Sync_Import::LABEL . $package_id === (string) $group['label'] ) {
				AB_MCP_Protected_Store::bind( 'in', (string) $group['gid'], $run_id );
			}
		}
	}

	/* -------------------------------------------- a person in wp-admin */

	/**
	 * The plan of one piece as a person takes it over on the page «Staging»
	 * (the partial takeover, T1 of plan-t1t2.md): the report of the person
	 * (find(), their own), the entry of the piece with the entries the
	 * report names as going with it (single.with), the packages of objects
	 * and media of the person for that report (AB_MCP_Sync_Import::
	 * own_for()), planned in the mode of one piece; with the state of the
	 * form the page shows (form_state(), in form). Only with the switch of
	 * the person open (AB_MCP_Staging_Gate::as_person()): the same account
	 * without it, over the tool or the WordPress adapter, plans nothing
	 * here. A plan whose run is open already (plan(), existing_run) has no
	 * form: the page names that run and the way on (has_its_run()).
	 *
	 * With choice staging (P2a of «Paaren»): the plan of a piece whose pair
	 * is unclear, with the choice of the staging version for the piece
	 * itself (decidable()), what a takeover writes on this site (effect())
	 * and the state of its form with it (chosen_form()).
	 *
	 * @param array $a report_id; entry, the number of the piece; choice (staging), where chosen.
	 * @return array|WP_Error As plan() returns it, with form (and effect).
	 */
	public static function plan_for_person( array $a ) {
		$plan = self::person_plan( $a );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		if ( isset( $plan['existing_run'] ) ) {
			return self::has_its_run( (int) $plan['existing_run'] );
		}
		$form = self::form_of( $plan, isset( $a['entry'] ) && is_numeric( $a['entry'] ) ? (int) $a['entry'] : 0 );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		return $form[1] + array( 'form' => $form[0] );
	}

	/**
	 * The state of the form of a plan of the person (form_state()); with the
	 * choice (state_open, P2a of «Paaren») the effect as well and the state
	 * that binds it (chosen_form()).
	 *
	 * @param array $plan person_plan().
	 * @param int   $n    The entry of the piece.
	 * @return array|WP_Error The state, the plan (with effect where chosen).
	 */
	private static function form_of( array $plan, $n ) {
		$form = self::form_state( $plan, $n );
		if ( is_wp_error( $form ) || ! isset( $plan['state_open'] ) ) {
			return is_wp_error( $form ) ? $form : array( $form, $plan );
		}
		$effect = self::effect( $plan );
		if ( is_wp_error( $effect ) ) {
			return $effect;
		}
		$plan['effect'] = $effect;
		$form           = self::chosen_form( $form, $effect );
		return is_wp_error( $form ) ? $form : array( $form, $plan );
	}

	/**
	 * The state of the form of the choice (P2a of «Paaren», D): SHA-256 over
	 * the state of the plan (fingerprint()), the choice, the effect as the
	 * page shows it and the newest run of the site, so a form is stale after
	 * every run (a Take back puts back the very state an old form knows).
	 *
	 * @param string $print  form_state().
	 * @param array  $effect effect().
	 * @return string|WP_Error
	 */
	private static function chosen_form( $print, array $effect ) {
		$runs = AB_MCP_Sync_Run::page( 0, 1 );
		if ( is_wp_error( $runs ) ) {
			return $runs;
		}
		return hash(
			'sha256',
			AB_MCP_Sync_Canon::encode(
				array(
					'print'  => (string) $print,
					'choice' => 'staging_wins',
					'effect' => $effect,
					'run'    => isset( $runs['runs'][0]['run_id'] ) ? (int) $runs['runs'][0]['run_id'] : 0,
				)
			)
		);
	}

	/**
	 * What a takeover of the plan of the choice writes on this site (P2a of
	 * «Paaren», D and H6), read through the public rules of the writers only
	 * and without writing: for the piece and each object that goes with it
	 * and writes over one here, its line (AB_MCP_Sync_Engine::line_of()), its
	 * target (target_of(), with the context of a run: the pairs, the files of
	 * the packages of media, and as pending each object the plan creates, as
	 * the run sets them), the object here (current()) and the parts of its
	 * step (journal_parts()). Per object: the columns that change, status,
	 * author, date and parent with both values; the featured image set,
	 * replaced, removed or new (one the run creates); the terms added and
	 * removed by name; the number of further fields that change and that
	 * fall away here. Then the images whose sizes the run replaces or moves
	 * into the backup, and what does not come along, with its reason (the
	 * locks of the plan, single.out). Then each object the run creates here,
	 * by name (adds; B1 of the Behebung at the end of «Paaren»), so the form
	 * binds it (chosen_form()). Names are text of the sites, escaped where
	 * shown.
	 *
	 * @param array $plan person_plan().
	 * @return array|WP_Error objects, images, out, adds.
	 */
	public static function effect( array $plan ) {
		$lines = AB_MCP_Sync_Engine::lines(
			array(
				'plan'        => array( 'packages' => $plan['packages'] ),
				'report_hash' => $plan['report_hash'],
			)
		);
		if ( is_wp_error( $lines ) ) {
			return $lines;
		}
		$ctx = AB_MCP_Sync_Engine::context( array( 'source_id' => $plan['source_id'] ) );
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}
		// As the run sets them (AB_MCP_Sync_Engine::next(), pending()): the
		// engine stays as it is, the rule is repeated here.
		$ctx['media']         = $lines['media'];
		$ctx['pending']       = array(
			'post' => array(),
			'term' => array(),
		);
		$ctx['pending_named'] = array();
		$ctx['planned']       = array();
		$made                 = array();
		foreach ( $plan['objects'] as $item ) {
			if ( 'create' !== ( $item['op'] ?? null ) || ! isset( $item['kind'], $item['staging_ref'] ) ) {
				continue;
			}
			foreach ( AB_MCP_Sync_Proposal::SPACES as $space => $kinds ) {
				if ( in_array( (string) $item['kind'], $kinds, true ) ) {
					$ctx['pending'][ $space ][ (int) $item['staging_ref'] ] = true;
					$made[ $space ][ (int) $item['staging_ref'] ]           = $item;
				}
			}
		}
		$out = array(
			'objects' => array(),
			'images'  => array(),
			'out'     => array(),
			'adds'    => array(),
		);
		foreach ( $plan['objects'] as $item ) {
			if ( 'create' === ( $item['op'] ?? null ) && isset( $item['kind'], $item['staging_ref'] ) ) {
				// Each object the run creates here, by name (B1 of the Behebung at the end of «Paaren»).
				$out['adds'][] = array(
					'n'       => (int) ( $item['n'] ?? 0 ),
					'kind'    => (string) $item['kind'],
					'subtype' => (string) ( $item['subtype'] ?? '' ),
					'name'    => self::made_name( $lines['lines'][ (string) $item['kind'] . "\0" . (string) $item['staging_ref'] ] ?? array(), (string) $item['staging_ref'] ),
				);
			}
			foreach ( (array) ( $item['single']['out'] ?? array() ) as $site ) {
				$out['out'][] = array(
					'name' => (string) ( $site['name'] ?? ( ( $site['kind'] ?? '' ) . ' ' . ( $site['id'] ?? '' ) ) ),
					'at'   => (string) ( $site['at'] ?? '' ),
					'why'  => AB_MCP_Sync_Said::text( (string) ( $site['why'] ?? '' ) ),
				);
			}
			foreach ( array( 'replaces', 'retires' ) as $key ) {
				if ( ! empty( $item[ $key ] ) ) {
					$out['images'][] = array(
						'n'   => (int) ( $item['n'] ?? 0 ),
						'way' => $key,
						'of'  => $item[ $key ],
					);
				}
			}
			if ( 'update' !== ( $item['op'] ?? null ) ) {
				continue;
			}
			$w = AB_MCP_Sync_Engine::writer( (string) $item['kind'], (string) $item['subtype'] );
			if ( null === $w || ! self::has_rule( $w, 'target_of' ) || ! self::has_rule( $w, 'current' ) || ! self::has_rule( $w, 'journal_parts' ) ) {
				continue;
			}
			$line = AB_MCP_Sync_Engine::line_of( $item, $lines );
			if ( is_wp_error( $line ) ) {
				return $line;
			}
			$prepared = $w::target_of( $line, $item, AB_MCP_Sync_Forms::numbered( $line, (string) $item['kind'], $ctx ) );
			if ( is_wp_error( $prepared ) ) {
				// With the entry it refuses, so that its reason is said of no other.
				return new WP_Error( $prepared->get_error_code(), $prepared->get_error_message(), array( 'n' => (int) ( $item['n'] ?? 0 ) ) + (array) $prepared->get_error_data() );
			}
			$current = $w::current( AB_MCP_Sync_Engine::live_of( $w, $item['live_ref'] ) );
			if ( is_wp_error( $current ) ) {
				return $current;
			}
			$out['objects'][] = self::effect_of( $item, $line, $prepared, is_array( $current ) ? $current : null, $w::journal_parts( $prepared, $current ), $made, $lines );
		}
		foreach ( $plan['locked'] as $locked ) {
			$out['out'][] = array(
				'name' => trim( (string) $locked['kind'] . ' ' . (string) $locked['subtype'] ),
				'at'   => 'entry:' . (int) $locked['n'],
				'why'  => (string) $locked['reason'],
			);
		}
		return $out;
	}

	/**
	 * The name of an object the run creates here (effect(), adds): its title
	 * or name on the staging site, else its file, its slug or its reference.
	 *
	 * @param array  $line The line of its package.
	 * @param string $ref  Its reference on the staging site.
	 * @return string
	 */
	private static function made_name( array $line, $ref ) {
		$row      = is_array( $line['form']['row'] ?? null ) ? $line['form']['row'] : array();
		$identity = is_array( $line['identity'] ?? null ) ? $line['identity'] : array();
		foreach ( array( $row['post_title'] ?? null, $row['name'] ?? null, isset( $identity['file'] ) && is_string( $identity['file'] ) ? wp_basename( $identity['file'] ) : null, $identity['post_name'] ?? null, $identity['slug'] ?? null ) as $name ) {
			if ( is_string( $name ) && '' !== trim( $name ) ) {
				return $name;
			}
		}
		return (string) $ref;
	}

	/**
	 * What the step of one object writes over (effect()).
	 *
	 * @param array      $item     The item.
	 * @param array      $line     Its line.
	 * @param array      $prepared target_of().
	 * @param array|null $current  current().
	 * @param array[]    $parts    journal_parts().
	 * @param array      $made     space => staging id => the item that creates it.
	 * @param array      $lines    AB_MCP_Sync_Engine::lines().
	 * @return array n, kind, name, live_title, columns, featured, terms, fields.
	 */
	private static function effect_of( array $item, array $line, array $prepared, $current, array $parts, array $made, array $lines ) {
		$row     = is_array( $current['row'] ?? null ) ? $current['row'] : array();
		$columns = array();
		// The text beside a tree of Elementor is made here from it, empty until then: no change of its own, where this site shows a tree too.
		$text = isset( $prepared['columns']['post_content'], $current['meta'] ) && null !== AB_MCP_Sync_Elementor::shown( $current['meta'] ) && null !== AB_MCP_Sync_Elementor::shown( AB_MCP_Sync_Elementor::rows_of( (array) ( $prepared['meta'] ?? array() ) ) ) ? 'post_content' : null;
		foreach ( is_array( $prepared['columns'] ?? null ) ? $prepared['columns'] : array() as $column => $value ) {
			if ( 'post_date_gmt' === $column || $text === $column || ! array_key_exists( $column, $row ) || (string) $row[ $column ] === (string) $value ) {
				continue;
			}
			$columns[ $column ] = in_array( $column, array( 'post_status', 'post_author', 'post_date', 'post_parent' ), true )
				? array(
					'live'    => (string) $row[ $column ],
					'staging' => (string) $value,
				)
				: true;
		}
		$staging_of = array();
		foreach ( is_array( $line['refs'] ?? null ) ? $line['refs'] : array() as $ref ) {
			if ( is_array( $ref ) && isset( $ref['at'], $ref['space'], $ref['id'] ) ) {
				$staging_of[ (string) $ref['at'] ][] = array( (string) $ref['space'], (int) $ref['id'] );
			}
		}
		$featured = null;
		$terms    = array(
			'added'   => array(),
			'removed' => array(),
		);
		$fields   = array(
			'change' => 0,
			'gone'   => 0,
		);
		foreach ( $parts as $part ) {
			$name    = (string) $part['part'];
			$differs = (string) $part['before'] !== (string) $part['target'];
			if ( 'meta:_thumbnail_id' === $name ) {
				$featured = self::featured( $prepared, $current, $staging_of['meta:_thumbnail_id'][0] ?? null, $made, $lines, $differs );
			} elseif ( 0 === strpos( $name, 'terms:' ) ) {
				$terms = self::terms_moved( substr( $name, 6 ), $prepared, $current, $line, $made, $lines, $terms, $differs );
			} elseif ( 0 === strpos( $name, 'meta:' ) && $differs ) {
				$key = substr( $name, 5 );
				++$fields[ array() === AB_MCP_Sync_Post_Writer::targets( $prepared, $key ) ? 'gone' : 'change' ];
			}
		}
		return array(
			'n'          => (int) $item['n'],
			'kind'       => (string) $item['kind'],
			'name'       => (string) ( $prepared['postarr']['post_title'] ?? ( $line['identity']['file'] ?? $item['staging_ref'] ) ),
			// The title the object has here now, which the step writes over (B1 of the Behebung at the end of «Paaren 2»): null where the step writes no title or this site has none.
			'live_title' => isset( $prepared['postarr']['post_title'], $row['post_title'] ) ? (string) $row['post_title'] : null,
			'columns'    => $columns,
			'featured'   => $featured,
			'terms'      => $terms,
			'fields'     => $fields,
		);
	}

	/**
	 * The featured image a step sets, replaces, removes, or brings new (an
	 * image the run creates: its staging number pending, its target 0 until
	 * then, so never «removed»); null where it stays.
	 *
	 * @param array      $prepared target_of().
	 * @param array|null $current  current().
	 * @param array|null $staging  space and id of the featured image on staging, from the line.
	 * @param array      $made     space => staging id => the item that creates it.
	 * @param array      $lines    AB_MCP_Sync_Engine::lines().
	 * @param bool       $differs  Whether the part differs.
	 * @return array|null change, live, target, file.
	 */
	private static function featured( array $prepared, $current, $staging, array $made, array $lines, $differs ) {
		$new = null !== $staging && 'post' === $staging[0] && isset( $made['post'][ $staging[1] ] ) ? $made['post'][ $staging[1] ] : null;
		if ( ! $differs && null === $new ) {
			return null;
		}
		$live   = is_array( $current ) ? AB_MCP_Sync_Post_Writer::meta_values( $current, '_thumbnail_id' ) : array();
		$target = AB_MCP_Sync_Post_Writer::targets( $prepared, '_thumbnail_id' );
		$live   = (int) ( $live[0] ?? 0 );
		$target = (int) ( $target[0] ?? 0 );
		if ( null !== $new ) {
			$image = $lines['lines'][ 'attachment' . "\0" . (string) $new['staging_ref'] ] ?? array();
			return array(
				'change' => 'new',
				'live'   => $live,
				'target' => 0,
				'file'   => (string) ( $image['identity']['file'] ?? '' ),
			);
		}
		return array(
			'change' => 0 === $live ? 'set' : ( 0 === $target ? 'removed' : 'replaced' ),
			'live'   => $live,
			'target' => $target,
			'file'   => 0 === $target ? '' : (string) get_post_meta( $target, '_wp_attached_file', true ),
		);
	}

	/**
	 * The terms of one taxonomy a step adds and removes, by name (a term of
	 * the staging line the run creates is added, by its name there).
	 *
	 * @param string     $taxonomy The taxonomy.
	 * @param array      $prepared target_of().
	 * @param array|null $current  current().
	 * @param array      $line     The line.
	 * @param array      $made     space => staging id => the item that creates it.
	 * @param array      $lines    AB_MCP_Sync_Engine::lines().
	 * @param array      $terms    added, removed so far.
	 * @param bool       $differs  Whether the part differs.
	 * @return array added, removed.
	 */
	private static function terms_moved( $taxonomy, array $prepared, $current, array $line, array $made, array $lines, array $terms, $differs ) {
		$name = static function ( $id ) use ( $taxonomy ) {
			$term = get_term( (int) $id, $taxonomy );
			return $term instanceof WP_Term ? (string) $term->name : (string) $id;
		};
		foreach ( is_array( $line['refs'] ?? null ) ? $line['refs'] : array() as $ref ) {
			if ( is_array( $ref ) && 'term' === ( $ref['space'] ?? null ) && isset( $made['term'][ (int) ( $ref['id'] ?? 0 ) ] ) ) {
				$made_line = $lines['lines'][ 'term' . "\0" . (string) (int) $ref['id'] ] ?? array();
				if ( $taxonomy === (string) ( $made_line['identity']['taxonomy'] ?? '' ) ) {
					$said               = $made_line['form']['row']['name'] ?? ( $made_line['form']['name'] ?? ( $made_line['identity']['slug'] ?? $ref['id'] ) );
					$terms['added'][] = is_string( $said ) ? $said : (string) $ref['id'];
				}
			}
		}
		if ( ! $differs ) {
			return $terms;
		}
		$here = array();
		foreach ( is_array( $current['terms'] ?? null ) ? $current['terms'] : array() as $term ) {
			if ( $taxonomy === (string) $term['taxonomy'] ) {
				$here[] = (int) $term['term_id'];
			}
		}
		$target = array_map( 'intval', AB_MCP_Sync_Post_Writer::target_term_keys( $taxonomy, (array) ( $prepared['terms'][ $taxonomy ] ?? array() ) ) );
		foreach ( array_diff( $target, $here, array( 0 ) ) as $id ) {
			$terms['added'][] = $name( $id );
		}
		foreach ( array_diff( $here, $target ) as $id ) {
			$terms['removed'][] = $name( $id );
		}
		return $terms;
	}

	/**
	 * The print of a plan of the choice without the pair of its piece
	 * (state_open): what the plan after the confirmation of that pair must
	 * still be (begin_for_person()).
	 *
	 * @param array $plan plan() with state_open.
	 * @return string
	 */
	private static function open_print( array $plan ) {
		return self::fingerprint( array( 'state' => (string) ( $plan['state_open'] ?? '' ) ) + $plan );
	}

	/**
	 * The plan of one piece of the person, without the state of its form
	 * (plan_for_person(), begin_for_person()).
	 *
	 * @param array $a report_id; entry, the number of the piece; address (plan()), where a page here gives up its own for it.
	 * @return array|WP_Error As plan() returns it.
	 */
	private static function person_plan( array $a ) {
		if ( 'person' !== AB_MCP_Staging_Gate::connection()['kind'] ) {
			return self::person_only();
		}
		$n      = isset( $a['entry'] ) && is_numeric( $a['entry'] ) ? (int) $a['entry'] : 0;
		$source = AB_MCP_Sync_Proposal::source_id();
		if ( is_wp_error( $source ) ) {
			return $source;
		}
		$found = AB_MCP_Sync_Report::find( isset( $a['report_id'] ) ? $a['report_id'] : null, $source );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$select = self::with_of( $found, $n );
		if ( is_wp_error( $select ) ) {
			return $select;
		}
		$refused = self::not_for_person( $found, $select, $n );
		if ( null !== $refused ) {
			return $refused;
		}
		$result = null;
		$choice = self::choice_of( $a, $found, $n, $result );
		if ( is_wp_error( $choice ) ) {
			return $choice;
		}
		$packages = null === $found['index'] ? array() : AB_MCP_Sync_Import::own_for( (string) $found['index']['report_hash'] );
		if ( is_wp_error( $packages ) ) {
			return $packages;
		}
		$plan = self::plan(
			array(
				'action'    => 'plan',
				'report_id' => $found['gid'],
				'select'    => $select,
				'packages'  => $packages,
			) + ( null === $choice ? array() : array(
				'choices' => array(
					array(
						'entry'  => $n,
						'choice' => $choice,
					),
				),
			) ),
			$n,
			$a[ AB_MCP_Sync_Post_Writer::ADDRESS ] ?? null
		);
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		if ( isset( $plan['code'] ) ) {
			// A piece of the contents only (limit e of plan-t1t2.md): the
			// entrance of the person begins no run of the code (Pro's plan of
			// a plugin or theme as the piece).
			return new WP_Error( 'ab_mcp_sync_push_nothing', __( 'Nothing of the selection is written in this version: no entry a takeover writes was chosen. Choose entries the report marks take_over or create of a kind this site writes; the preview names every other entry as locked, with its reason.', 'alphabridge-mcp' ) );
		}
		// The conflict of an active pair still holds (N3 of «Paaren 2»), one
		// place for the row and the click; a run of its own that is open goes
		// on as it began (goes_on_with()).
		$holds = 'conflict' === $result && ! isset( $plan['existing_run'] ) ? self::conflict_holds( $plan, $n ) : null;
		return null === $holds ? $plan : $holds;
	}

	/**
	 * What the check before the first write finds for the plan of a piece
	 * (person_plan()), before a run of it begins (AB_MCP_Sync_Engine::
	 * would_find()). Reads only.
	 *
	 * @param array $a As person_plan().
	 * @return array[]|WP_Error
	 */
	public static function would_find( array $a ) {
		$plan = self::person_plan( $a );
		return is_wp_error( $plan ) ? $plan : AB_MCP_Sync_Engine::would_find( $plan );
	}

	/**
	 * Whether the conflict of the piece of the choice still holds (N3 of
	 * «Paaren 2»): its pair, read fresh, is active (bound() lets an unclear
	 * pair of a piece with choose through, and chosen_pair() would align
	 * it), its base here is not the hash of this site now, and its base of
	 * staging is not the hash of the staging line the plan writes, so the
	 * report would still say changed on both sites (as
	 * AB_MCP_Sync_Decision::side_state() compares them). A pair aligned anew
	 * since the report (the AI assistant kept the live version, say) is not
	 * written over: the refusal of a plan not shown, nothing written. A
	 * pair that cannot be read refuses with its error; no item of the piece
	 * or an empty hash never counts as different.
	 *
	 * @param array $plan The plan of the choice (plan(), no run of its own open).
	 * @param int   $n    The entry of the piece.
	 * @return WP_Error|null Null where it holds.
	 */
	private static function conflict_holds( array $plan, $n ) {
		$item = null;
		foreach ( $plan['objects'] as $one ) {
			if ( (int) ( $one['n'] ?? 0 ) === (int) $n && isset( $one['pair_id'] ) ) {
				$item = $one;
			}
		}
		if ( null === $item || '' === (string) ( $item['live_hash'] ?? '' ) || '' === (string) ( $item['staging_hash'] ?? '' ) ) {
			return self::not_shown( $n );
		}
		$pair = AB_MCP_Sync_Pairs::get( (int) $item['pair_id'] );
		if ( is_wp_error( $pair ) ) {
			return $pair;
		}
		$live    = is_array( $pair ) ? (string) $pair['base_live'] : '';
		$staging = is_array( $pair ) ? (string) $pair['base_staging'] : '';
		if ( ! is_array( $pair ) || 'active' !== $pair['state'] || '' === $live || '' === $staging || hash_equals( $live, (string) $item['live_hash'] ) || hash_equals( $staging, (string) $item['staging_hash'] ) ) {
			return self::not_shown( $n );
		}
		return null;
	}

	/**
	 * Why the page shows no form for a piece whose plan has its run open
	 * already (the run of the person, plan(): the same report, selection,
	 * account and connection): that run, its steps done, and the way on
	 * («Go on» in the list of what went live), in the words the
	 * tool and the page give for it.
	 *
	 * @param int $run_id The run of the plan.
	 * @return WP_Error
	 */
	private static function has_its_run( $run_id ) {
		$steps = AB_MCP_Sync_Run::steps( (int) $run_id );
		$steps = is_array( $steps ) ? $steps : array();
		$done  = count( array_filter( $steps, static fn( $step ) => 'done' === $step['state'] ) );
		$said  = __( 'This plan has its run already (the same report, selection, account and connection).', 'alphabridge-mcp' ) . ' '
			/* translators: 1: run number, 2: steps done, 3: steps of the run. */
			. sprintf( __( 'The takeover (run %1$d) goes on: %2$d of %3$d steps are done. Go on with it in the list below («Go on»).', 'alphabridge-mcp' ), (int) $run_id, $done, count( $steps ) );
		return new WP_Error(
			'ab_mcp_sync_run_open',
			$said,
			array(
				'run_id' => (int) $run_id,
				'state'  => 'open',
			)
		);
	}

	/**
	 * Begin the run of one piece a person confirmed on the page «Staging»:
	 * only for a request whose nonce was checked there (true, nothing else)
	 * and with the switch of the person open; the plan computed again
	 * (person_plan()) and compared with the state of the form the page
	 * showed (form_state()), else nothing begins; then begin(), the same as
	 * the tool's. A plan whose run is open already (the same form clicked
	 * again, also after the run wrote) goes on with that run only for the
	 * state of the form that began it (goes_on_with()), and never begins
	 * another. The run
	 * belongs to the person (their account, the connection person), and at
	 * most one run is open on the site (plan(), another_open()).
	 *
	 * With choice staging (P2a of «Paaren», E): the plan of the preview
	 * computed again and its form compared first, so nothing is written for
	 * a form that is not the plan now; then an unclear pair of the piece is
	 * confirmed with the staging version counting (chosen_pair()), and the
	 * run begins only where the plan after it is the one shown but for that
	 * pair. A pair active since an earlier click (an abort, a Take back) is
	 * not aligned twice.
	 *
	 * @param array  $a         report_id, entry; choice (staging), where chosen; chain, the print of the chain of «Take over all» that begins it.
	 * @param string $state     The state of the form the page showed.
	 * @param bool   $confirmed True only after the nonce of the form was checked in wp-admin.
	 * @return array|WP_Error As begin() returns it.
	 */
	public static function begin_for_person( array $a, $state, $confirmed ) {
		if ( true !== $confirmed ) {
			return self::person_only();
		}
		// The page showed the plan of the piece alone: that one is compared.
		$whole = $a;
		unset( $a[ AB_MCP_Sync_Post_Writer::ADDRESS ] );
		$plan = self::person_plan( $a );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		$n = isset( $a['entry'] ) && is_numeric( $a['entry'] ) ? (int) $a['entry'] : 0;
		if ( isset( $plan['existing_run'] ) ) {
			return self::goes_on_with( (int) $plan['existing_run'], $n, $state );
		}
		$form = self::form_of( $plan, $n );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		if ( ! is_string( $state ) || ! hash_equals( $form[0], $state ) ) {
			return self::not_shown( $n );
		}
		if ( isset( $plan['state_open'] ) ) {
			$plan = self::chosen_pair( $plan, $a, $n );
			if ( is_wp_error( $plan ) ) {
				return $plan;
			}
		}
		$plan = $whole === $a ? $plan : self::person_plan( $whole );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		// The run keeps the state of the form that began it (goes_on_with()),
		// and the chain, so that a request that ended finds its own run, never
		// one of a row (AB_MCP_Transfer_All::ours()).
		$chain = (string) ( $a['chain'] ?? '' );
		return self::begin( array( 'person_form' => $state ) + ( '' === $chain ? array() : array( 'chain' => $chain ) ) + $plan );
	}

	/**
	 * The pair of the piece of the choice confirmed (P2a of «Paaren», E and
	 * H4): an unclear pair takes the hash of this site now as its base here
	 * and STAGING_COUNTS as the base of staging, with the canon of now, from
	 * the snapshot the plan showed (realign(): the person confirmed it with
	 * the click); then the plan again, which must be the one shown but for
	 * that pair (open_print()), else nothing begins and the choice stays.
	 * A pair that is active already is not aligned again.
	 *
	 * @param array $plan The plan shown (person_plan(), with state_open).
	 * @param array $a    The arguments of the click.
	 * @param int   $n    The entry of the piece.
	 * @return array|WP_Error The plan to begin.
	 */
	private static function chosen_pair( array $plan, array $a, $n ) {
		$item = null;
		foreach ( $plan['objects'] as $one ) {
			if ( (int) ( $one['n'] ?? 0 ) === (int) $n && isset( $one['pair_id'] ) ) {
				$item = $one;
			}
		}
		$pair = null === $item ? null : AB_MCP_Sync_Pairs::get( (int) $item['pair_id'] );
		if ( is_wp_error( $pair ) ) {
			return $pair;
		}
		if ( ! is_array( $pair ) ) {
			return self::not_shown( $n );
		}
		if ( 'unclear' !== $pair['state'] ) {
			return $plan;
		}
		$set = AB_MCP_Sync_Pairs::realign(
			(int) $item['pair_id'],
			array(
				'canon'        => AB_MCP_Sync_Canon::VERSION,
				'base_live'    => (string) $item['live_hash'],
				'base_staging' => self::STAGING_COUNTS,
			),
			(string) $item['pair_hash'],
			true
		);
		if ( is_wp_error( $set ) ) {
			return $set;
		}
		$again = self::person_plan( $a );
		if ( is_wp_error( $again ) ) {
			/* translators: %s: why the takeover does not begin, whole sentences. */
			return new WP_Error( 'ab_mcp_sync_push_kept', sprintf( __( 'Your choice is kept: the staging version counts. Nothing was written: %s Load the page AlphaBridge → Staging again.', 'alphabridge-mcp' ), $again->get_error_message() ) );
		}
		if ( isset( $again['existing_run'] ) || ! isset( $again['state_open'] ) || ! hash_equals( self::open_print( $plan ), self::open_print( $again ) ) ) {
			return new WP_Error( 'ab_mcp_sync_push_kept', __( 'Your choice is kept: the staging version counts. Nothing was written. Load the page AlphaBridge → Staging again.', 'alphabridge-mcp' ) );
		}
		return $again;
	}

	/**
	 * The click on a form whose plan has its run already (plan(),
	 * existing_run): that run, read here once and given back as begin()
	 * gives it (replay()). A run that cannot be read refuses with the error
	 * of the read; one that is gone or closed since the plan read it
	 * refuses as a plan that changed since the page was loaded (not_shown());
	 * no run begins (begin() would make one without the comparison with the
	 * form: F4 a of the review at the end of T1). Only for the state of the
	 * form that began the run (a second tab with it goes on); any other
	 * state is refused with that run and the way on (has_its_run()), and
	 * nothing is written (B2 of the Behebung at the end of «Paaren»).
	 *
	 * @param int    $run_id The run of the plan.
	 * @param int    $n      The entry of the piece.
	 * @param string $state  The state of the form of the click.
	 * @return array|WP_Error
	 */
	private static function goes_on_with( $run_id, $n, $state ) {
		$run = AB_MCP_Sync_Run::get( (int) $run_id );
		if ( is_wp_error( $run ) ) {
			return $run;
		}
		if ( ! is_array( $run ) || in_array( (string) $run['state'], AB_MCP_Sync_Schema::CLOSED, true ) ) {
			return self::not_shown( $n );
		}
		$began = $run['plan']['person_form'] ?? null;
		if ( ! is_string( $began ) || '' === $began || ! is_string( $state ) || ! hash_equals( $began, $state ) ) {
			return self::has_its_run( (int) $run_id );
		}
		return self::replay( $run );
	}

	/**
	 * The refusal of a click whose plan is not the one the page showed.
	 *
	 * @param int $n The entry of the piece.
	 * @return WP_Error
	 */
	private static function not_shown( $n ) {
		/* translators: %d: entry number of the report. */
		return new WP_Error( 'ab_mcp_sync_push_shown', sprintf( __( 'The takeover of entry %d does not begin: the report, the entry or an object of this site changed since the page was loaded, so what it showed is not the plan as it is now. Nothing was written. Load the page AlphaBridge → Staging again and look at the entry once more.', 'alphabridge-mcp' ), (int) $n ) );
	}

	/**
	 * The state of the form of one piece the page shows: what the token of
	 * the tool binds of the plan (fingerprint(): the report, the selection
	 * with the entry, the print of the pair of sites, the bound targets,
	 * replaces, retires). Only where no step that creates an object has a
	 * pair here for its object of the staging site: plan() asks no pair for
	 * create, the check before the first write does (AB_MCP_Sync_Engine),
	 * so such a run would begin only to fail there; the page shows the
	 * refusal instead, and the click computes it again (begin_for_person()).
	 * A pair that cannot be read is no «none» either.
	 *
	 * @param array $plan plan().
	 * @param int   $n    The entry of the piece.
	 * @return string|WP_Error
	 */
	private static function form_state( array $plan, $n ) {
		foreach ( $plan['objects'] as $item ) {
			if ( 'create' !== ( $item['op'] ?? null ) ) {
				continue;
			}
			$pair = AB_MCP_Sync_Pairs::find_staging( (string) $plan['source_id'], (string) $item['kind'], (string) $item['staging_ref'] );
			if ( is_wp_error( $pair ) ) {
				return $pair;
			}
			if ( null !== $pair && ! AB_MCP_Sync_Engine::pair_waits( $item, $pair ) ) {
				/* translators: 1: entry number of the report, 2: kind of the object, as the tools name it (post, term, …), 3: its reference on the staging site, 4: number of the pair. */
				return new WP_Error( 'ab_mcp_sync_push_pair', sprintf( __( 'The takeover of entry %1$d does not begin: the %2$s %3$s of the staging site, which it creates here, has a pair here since the report (pair %4$d), so it is not created anew. Nothing was written. Make a new report (wp_site_diff), which compares it with its pair, and look at the entry once more.', 'alphabridge-mcp' ), (int) $n, $item['kind'], $item['staging_ref'], (int) ( $pair['id'] ?? 0 ) ) );
			}
		}
		return self::fingerprint( $plan );
	}

	/**
	 * The selection of one piece: its entry and the entries of the report
	 * that go with it (single.with, by kind and reference on the staging
	 * site), sorted; the entry alone where the report is not done, has no
	 * such entry or names nothing going with it (plan() then refuses or
	 * locks it with the reason).
	 *
	 * @param array $found AB_MCP_Sync_Report::find().
	 * @param int   $n     The entry of the piece.
	 * @return int[]|WP_Error
	 */
	private static function with_of( array $found, $n ) {
		if ( null === $found['index'] || $n < 1 ) {
			return array( max( 1, $n ) );
		}
		$entry = AB_MCP_Sync_Proposal::entries( $found, array( $n ) );
		if ( is_wp_error( $entry ) ) {
			return $entry;
		}
		$want = array();
		foreach ( $entry[ $n ]['single']['with'] ?? array() as $w ) {
			$want[ $w['kind'] . "\0" . $w['ref'] ] = true;
		}
		$select = array( $n );
		foreach ( array() === $want ? array() : $found['index']['parts'] as $part ) {
			$list = AB_MCP_Sync_Proposal::read_part( $found['gid'], $part, AB_MCP_Sync_Report::concurrent() );
			if ( is_wp_error( $list ) ) {
				return $list;
			}
			foreach ( $list as $one ) {
				$key = is_array( $one ) && isset( $one['n'], $one['kind'], $one['staging']['ref'] ) ? $one['kind'] . "\0" . $one['staging']['ref'] : null;
				if ( null !== $key && isset( $want[ $key ] ) ) {
					$select[] = (int) $one['n'];
					unset( $want[ $key ] );
				}
			}
			if ( array() === $want ) {
				break;
			}
		}
		sort( $select );
		return array_values( array_unique( $select ) );
	}

	/**
	 * Whether an entry is a piece of its own for one click of the person:
	 * an image, a post or page, or an entry of a type that goes like one
	 * (AB_MCP_Sync_Post_Writer::like_a_page()), unless it stays for its type.
	 *
	 * @param array $entry An entry of the report.
	 * @return bool
	 */
	public static function own_piece( array $entry ) {
		$kind = (string) ( $entry['kind'] ?? '' );
		return 'attachment' === $kind || ( 'post' === $kind && AB_MCP_Sync_Post_Writer::like_a_page( (string) ( $entry['subtype'] ?? '' ) ) && ! in_array( 'post_type:*', array_column( (array) ( $entry['locks'] ?? array() ), 'key' ), true ) );
	}

	/**
	 * Whether an entry is offered with the choice of the staging version
	 * (P2a of «Paaren», H5 and H9; the row, piece_refs() and the plan): a
	 * piece of its own (own_piece()) whose pair is unclear, or a conflict of
	 * its active pair (W2 of «Paaren 2»), that waits for that choice alone
	 * (single.action choose, nothing in single.held), on both sites, read
	 * whole on both (sides unchanged or changed), with its ref on both and
	 * its pair.
	 *
	 * @param array $entry An entry of the report.
	 * @return bool
	 */
	public static function decidable( array $entry ) {
		$single = is_array( $entry['single'] ?? null ) ? $entry['single'] : array();
		$sides  = is_array( $entry['sides'] ?? null ) ? $entry['sides'] : array();
		$read   = array( 'unchanged', 'changed' );
		return self::own_piece( $entry )
			&& 'choose' === ( $single['action'] ?? null )
			&& in_array( $entry['result'] ?? null, array( 'unclear', 'conflict' ), true )
			&& array() === ( $single['held'] ?? array() )
			&& in_array( $sides['staging'] ?? null, $read, true )
			&& in_array( $sides['live'] ?? null, $read, true )
			&& isset( $entry['staging']['ref'], $entry['live']['ref'], $entry['pair']['id'] );
	}

	/**
	 * The choice of a request of the person (P2a of «Paaren»): none where it
	 * names none; staging_wins for choice staging on an entry decidable()
	 * says yes to, with its result (unclear or conflict); else the refusal.
	 *
	 * @param array       $a      The arguments.
	 * @param array       $found  AB_MCP_Sync_Report::find().
	 * @param int         $n      The entry of the piece.
	 * @param string|null $result Set to the result of the entry where it was read.
	 * @return string|null|WP_Error
	 */
	private static function choice_of( array $a, array $found, $n, &$result = null ) {
		if ( ! array_key_exists( 'choice', $a ) ) {
			return null;
		}
		if ( 'staging' !== $a['choice'] ) {
			/* translators: %d: entry number of the report. */
			return new WP_Error( 'ab_mcp_sync_push_choice', sprintf( __( 'The takeover of entry %d knows one choice only, the staging version. Nothing was written. Load the page AlphaBridge → Staging again and use the button of the entry.', 'alphabridge-mcp' ), (int) $n ) );
		}
		if ( null === $found['index'] ) {
			return 'staging_wins';
		}
		$entries = AB_MCP_Sync_Proposal::entries( $found, array( (int) $n ) );
		if ( is_wp_error( $entries ) ) {
			return $entries;
		}
		if ( ! isset( $entries[ $n ] ) || ! is_array( $entries[ $n ] ) || ! self::decidable( $entries[ $n ] ) ) {
			/* translators: %d: entry number of the report. */
			return new WP_Error( 'ab_mcp_sync_push_undecidable', sprintf( __( 'The takeover of entry %d with the staging version does not begin: it is offered only for a page, post or image that is on both sites, differs, was read whole on both and has nothing that holds it back. Nothing was written. Load the page AlphaBridge → Staging again: the row of the entry names what holds it back and the way.', 'alphabridge-mcp' ), (int) $n ) );
		}
		$result = (string) $entries[ $n ]['result'];
		return 'staging_wins';
	}

	/**
	 * Why the piece of the choice is not planned as the report compared it
	 * (P2a of «Paaren», H4 and H8): a line of either site of another canon
	 * than now (the pair would read not_compared after the confirmation), a
	 * site that names more than one language for it, or this site now: gone,
	 * in the trash, or with another identity (its language with it) than the
	 * line the report compared. Null where none.
	 *
	 * @param array $item    The item of the piece.
	 * @param int   $n       Its entry.
	 * @param array $staging The staging lines of the report.
	 * @param array $live    The lines of this site the report compared.
	 * @return WP_Error|null
	 */
	private static function not_as_compared( array $item, $n, array $staging, array $live ) {
		$find = static function ( array $lines, $ref ) use ( $item ) {
			foreach ( $lines as $line ) {
				if ( is_array( $line ) && isset( $line['kind'], $line['ref'] ) && (string) $item['kind'] === (string) $line['kind'] && AB_MCP_Sync_Post_Writer::bytes( $line['ref'] ) === (string) $ref ) {
					return $line;
				}
			}
			return null;
		};
		$s   = $find( $staging, $item['staging_ref'] );
		$l   = $find( $live, $item['live_ref'] );
		$now = AB_MCP_Sync_Proposal::live_lines_now(
			array(
				array(
					'kind' => (string) $item['kind'],
					'ref'  => (string) $item['live_ref'],
				),
			)
		);
		if ( is_wp_error( $now ) ) {
			return $now;
		}
		$now = $now[ $item['kind'] . "\0" . $item['live_ref'] ] ?? null;
		$ok  = is_array( $s ) && is_array( $l ) && is_array( $now )
			&& AB_MCP_Sync_Canon::VERSION === ( $s['canon'] ?? null ) && AB_MCP_Sync_Canon::VERSION === ( $l['canon'] ?? null )
			&& 'trash' !== $now['status']
			&& ! in_array( '?', array( $s['identity']['language'] ?? '', $l['identity']['language'] ?? '', $now['identity']['language'] ?? '' ), true )
			&& AB_MCP_Sync_Canon::encode( is_array( $l['identity'] ?? null ) ? $l['identity'] : array() ) === AB_MCP_Sync_Canon::encode( $now['identity'] );
		if ( $ok ) {
			return null;
		}
		/* translators: %d: entry number of the report. */
		return new WP_Error( 'ab_mcp_sync_push_compared', sprintf( __( 'The takeover of entry %d with the staging version does not begin: this page, post or image is no longer as the report compared it on both sites (its name, language or status changed since, a site names more than one language for it, or a site read it with another version of AlphaBridge). Nothing was written. Choose «Fetch the state from staging» on the page AlphaBridge → Staging, then look at the entry once more.', 'alphabridge-mcp' ), (int) $n ) );
	}

	/**
	 * Why the entrance of the person does not take a piece over, by the
	 * report alone (the page and the click, person_plan()): its entry is no
	 * piece of its own (own_piece()), or an object the report keeps apart
	 * from it for want of a writer (case 11, a place that would go with the
	 * piece where written, AB_MCP_Sync_Single::goes_once_written(); a weak
	 * parent does not) is written by this site since the report and would
	 * now go with it. Null where neither, or where the report names no such
	 * entry.
	 *
	 * @param array $found  AB_MCP_Sync_Report::find().
	 * @param int[] $select with_of().
	 * @param int   $n      The entry of the piece.
	 * @return WP_Error|null
	 */
	private static function not_for_person( array $found, array $select, $n ) {
		if ( null === $found['index'] ) {
			return null;
		}
		$entries = AB_MCP_Sync_Proposal::entries( $found, $select );
		if ( is_wp_error( $entries ) ) {
			return $entries;
		}
		if ( ! isset( $entries[ $n ] ) || ! is_array( $entries[ $n ] ) ) {
			return null;
		}
		if ( ! self::own_piece( $entries[ $n ] ) ) {
			$kind = trim( (string) ( $entries[ $n ]['kind'] ?? '' ) . ' ' . (string) ( $entries[ $n ]['subtype'] ?? '' ) );
			/* translators: 1: entry number of the report, 2: kind and subtype of the entry, as the tools name them (term category, post wp_block, …). */
			return new WP_Error( 'ab_mcp_sync_push_kind', sprintf( __( 'The takeover of entry %1$d does not begin: one click takes over a post, a page or an image as a piece of its own, and this entry is of the kind %2$s. Nothing was written. Take it over with the post or page it goes with, or in a run of the AI (wp_site_push).', 'alphabridge-mcp' ), (int) $n, $kind ) );
		}
		foreach ( $entries as $entry ) {
			$single = is_array( $entry ) && is_array( $entry['single'] ?? null ) ? $entry['single'] : array();
			foreach ( array_merge( $single['out'] ?? array(), $single['held'] ?? array() ) as $site ) {
				if ( ! is_array( $site ) || ! AB_MCP_Sync_Single::goes_once_written( $site ) || ! AB_MCP_Sync_Single::written( $site['kind'], $site['subtype'] ?? null ) ) {
					continue;
				}
				/* translators: 1: entry number of the report, 2: kind of the object, as the tools name it (term, post, …), 3: its number on the staging site, 4: its subtype (category, post_tag, wp_block, …). */
				return new WP_Error( 'ab_mcp_sync_push_writer', sprintf( __( 'The takeover of entry %1$d does not begin: the %2$s %3$d of the staging site (%4$s), which the report keeps apart from the piece, is written by this site since the report and would now go with it. Nothing was written. Make a new report (wp_site_diff), which names what goes with the piece now, and look at the entry once more.', 'alphabridge-mcp' ), (int) $n, (string) $site['kind'], (int) ( $site['id'] ?? 0 ), (string) ( $site['subtype'] ?? '' ) ) );
			}
		}
		return null;
	}

	/**
	 * Why the page offers no form for a piece the report holds back, where
	 * that is so by the report alone (not_for_person()): the refusal, or
	 * null.
	 *
	 * @param array $found AB_MCP_Sync_Report::find().
	 * @param int   $n     The entry of the piece.
	 * @return WP_Error|null
	 */
	public static function since_report( array $found, $n ) {
		$select = self::with_of( $found, (int) $n );
		if ( is_wp_error( $select ) ) {
			return $select;
		}
		return self::not_for_person( $found, $select, (int) $n );
	}

	/**
	 * The refusal of the entrance of the person where the request is not
	 * one of its forms (the nonce not checked) or the switch of the person
	 * is not open.
	 *
	 * @return WP_Error
	 */
	private static function person_only() {
		return new WP_Error( 'ab_mcp_sync_push_person', __( 'Nothing was changed: the forms of the takeover work only from their buttons on the page AlphaBridge → Staging. Open that page and click it there.', 'alphabridge-mcp' ) );
	}

	/* ------------------------------------------------------------ shown */

	/**
	 * The preview of a plan: the page of its steps the arguments name
	 * (steps_from, Z8b limit 8), with the number of the steps and of the
	 * replaced files of this site it does not show and the call of the next
	 * page. The token is the same for every page: state() does not read
	 * steps_from, so the token of any page releases the whole plan.
	 *
	 * @param array $plan plan().
	 * @param array $a    Arguments (steps_from).
	 * @return array
	 */
	public static function shown( array $plan, array $a = array() ) {
		$page = self::page( $plan, $a );
		$out  = array(
			'report_id'          => $plan['report_id'],
			'report_hash'        => $plan['report_hash'],
			'objects'            => count( $plan['objects'] ),
			'steps'              => $page['steps'],
			'steps_total'        => count( $plan['steps'] ),
			'steps_from'         => $page['from'],
			'steps_not_shown'    => count( $plan['steps'] ) - count( $page['steps'] ),
			'replaces_not_shown' => $page['replaces_not_shown'],
			'locked'             => $plan['locked'],
			'not_written'        => $plan['skipped'],
			'resources'          => $plan['resources'],
			// The person sees the preview (AB_MCP_Confirm_Token): its words in
			// the language of the site (Codex round 2 of branch 13, B1).
			'environment'        => $plan['environment'] ? _x( 'compared', 'the environment of the report, in the preview of a takeover', 'alphabridge-mcp' ) : __( 'not compared: the report was made without the packages of the environment; the run writes objects only, which this does not hold back', 'alphabridge-mcp' ),
			'effect'             => __( 'Makes a run that writes these objects of the staging site onto this site, one per call (action=next; steps of language, font and upload files several in one call where the run of the code here allows it), each under the lock of AlphaBridge with a backup and a journal, read back against its target; a new object stays on the way back as a rest, unless the writer of its kind takes it out where it is still as its step left it, with a backup first (the preview of the way back names it); the pairs take new bases. Nothing is deleted, except that an old size of an image the staging site no longer has and nothing on this site names goes into the backup of its step (retires; one still named stays, stays), and the way back puts it back; and a font family or font face removed on staging and chosen by its number in select (never with all=true) is taken out with its rows and meta in the backup of its step (takes_out), and the way back lays it in again. The way back is wp_site_revert, pair by pair, byte for byte conditional. A change of another user or process on a way the lock does not refuse (wp_publish_post() by the cron, terms on the classic way, SQL) between the check and the write can be lost without the read back seeing it.', 'alphabridge-mcp' ),
		);
		if ( array() !== array_filter( $plan['objects'], array( 'AB_MCP_Sync_Out', 'step' ) ) ) {
			$out['effect'] .= ' ' . AB_MCP_Sync_Said::text( AB_MCP_Sync_Decision::TO_TRASH );
		}
		if ( array() !== array_filter( $plan['objects'], array( 'AB_MCP_Sync_Out', 'removes' ) ) ) {
			$out['effect'] .= ' ' . AB_MCP_Sync_Said::text( AB_MCP_Sync_Decision::TO_OUT );
		}
		if ( array() !== array_column( $plan['objects'], 'gone' ) ) {
			$out['effect'] .= ' ' . AB_MCP_Sync_Said::text( AB_MCP_Sync_Decision::WIDGET_OUT );
		}
		if ( isset( $plan['code'] ) ) {
			// A run of the code (Z8b branch 5, Z42): per unit the operation,
			// the versions, the sentence on its routines and the paths that
			// lie in the backup afterwards.
			$out['units']  = self::code_plan( 'shown', array( $plan ), array() );
			$out['effect'] = __( 'Makes a run of the code: each plugin or theme named is staged in the protected store first (nothing of this site changes), then swapped in one call under the lock of AlphaBridge, with a probe of the site before and the old version kept whole in the backup. A plugin or theme new on this site is refused at its swap in this version (code:create_not_built). The run holds no step of the contents: make a new report (wp_site_diff) after it. Nothing is written by this call; the confirmed call makes the run.', 'alphabridge-mcp' );
		}
		if ( isset( $plan['existing_run'] ) ) {
			$out['existing_run'] = (int) $plan['existing_run'];
		}
		return $out + $page['next'];
	}

	/**
	 * The page of the steps of a plan a preview names (Z8b limit 8): at most
	 * NAMED steps after steps_from (0 where it is no count of steps), the
	 * files of this site that the steps outside the page replace (counted,
	 * so a person sees how many the token releases unseen), and the call of
	 * the next page where steps follow it, with steps_plan, the state of the
	 * plan of the first page (fingerprint()). A later page whose plan has
	 * another state (an old size of an image that stayed there and retires
	 * now, a step more or less) begins anew at the first page, and says so
	 * (Codex at the end of the Free bundle): its token never releases what
	 * the first page showed otherwise.
	 *
	 * @param array $plan plan().
	 * @param array $a    Arguments (steps_from, steps_plan).
	 * @return array steps, from, replaces_not_shown, next (next_page or none, steps_anew where it began anew).
	 */
	private static function page( array $plan, array $a ) {
		$from  = isset( $a['steps_from'] ) && is_numeric( $a['steps_from'] ) ? max( 0, (int) $a['steps_from'] ) : 0;
		$state = self::fingerprint( $plan );
		$anew  = $from > 0 && ! hash_equals( $state, isset( $a['steps_plan'] ) && is_string( $a['steps_plan'] ) ? $a['steps_plan'] : '' );
		$from  = $anew ? 0 : $from;
		$until = $from + self::NAMED;
		$total = count( $plan['steps'] );
		$page  = array(
			'steps'              => array(),
			'from'               => $from,
			'replaces_not_shown' => 0,
			'next'               => $anew ? array( 'steps_anew' => __( 'The plan is no longer the one whose first page was shown (an old size of an image, a file or a step of it changed since), so this is its first page anew: read the pages again from here; the token of a page before releases nothing.', 'alphabridge-mcp' ) ) : array(),
		);
		foreach ( array_slice( $plan['steps'], $from, self::NAMED ) as $at => $step ) {
			$page['steps'][] = self::step_shown( $plan, $from + $at + 1, $step );
		}
		foreach ( $plan['objects'] as $item ) {
			if ( (int) $item['seq'] <= $from || (int) $item['seq'] > $until ) {
				$page['replaces_not_shown'] += count( (array) ( $item['replaces'] ?? array() ) );
			}
		}
		if ( $until < $total ) {
			/* translators: 1: the first step shown, 2: the last step shown, 3: the steps of the plan, 4: steps_from of the next page, 5: steps_plan, the state of the plan of the first page. */
			$page['next']['next_page'] = sprintf( __( 'This page shows steps %1$d to %2$d of %3$d. For the next page, make the same call with steps_from=%4$d and steps_plan=%5$s and without confirm_token; the token of every page releases the same whole plan, and a plan changed since begins anew at its first page.', 'alphabridge-mcp' ), $from + 1, $until, $total, $until, $state );
		}
		return $page;
	}

	/**
	 * One step of a plan as the preview names it: its operation, the unit
	 * of a run of the code, the object it writes with the files of this
	 * site it replaces.
	 *
	 * @param array $plan plan().
	 * @param int   $seq  The number of the step.
	 * @param array $step The step.
	 * @return array
	 */
	private static function step_shown( array $plan, $seq, array $step ) {
		$shown = array(
			'seq'     => $seq,
			'op'      => $step['op'],
			'phase'   => $step['phase'],
			'depends' => $step['depends'],
		);
		$unit = self::code_plan( 'step', array( $plan, $seq ) );
		if ( null !== $unit ) {
			$shown['unit'] = $unit;
		}
		foreach ( $plan['objects'] as $item ) {
			if ( (int) $item['seq'] === $seq ) {
				$shown['object'] = array(
					'entry'       => (int) $item['n'],
					'kind'        => $item['kind'],
					'subtype'     => $item['subtype'],
					'op'          => $item['op'],
					'staging_ref' => $item['staging_ref'],
					'live_ref'    => $item['live_ref'],
					'pair_id'     => $item['pair_id'],
					'as_draft'    => (bool) $item['as_draft'],
					'choice'      => $item['choice'],
				);
				// The files of this site the replacer of media files replaces, their old
				// versions backed up first (Z8b branch 9); the old sizes it moves into
				// the backup and those that stay, named (Z8b limit 9).
				foreach ( array( 'replaces', 'retires', 'stays' ) as $key ) {
					if ( ! empty( $item[ $key ] ) ) {
						$shown['object'][ $key ] = $item[ $key ];
					}
				}
				// A font removed on staging, chosen by its number (Z8b limit 10).
				if ( AB_MCP_Sync_Out::step( $item ) ) {
					$shown['object']['takes_out'] = AB_MCP_Sync_Said::text( AB_MCP_Sync_Decision::TO_TRASH );
				} elseif ( AB_MCP_Sync_Out::removes( $item ) ) {
					$shown['object']['takes_out'] = AB_MCP_Sync_Said::text( AB_MCP_Sync_Decision::TO_OUT );
				} elseif ( 'remove' === $item['op'] ) {
					$shown['object']['takes_out'] = __( 'Takes this object out of this site where it is still as the report compared it and as the base of its pair, and holds no meta the comparison does not see: its writer keeps its rows and meta in the backup of the step first, read back, and takes nothing out besides that this plan does not take out by its number (a face of a family); the way back lays it in again. Its font file goes with a later run of the code once no font face here names it, where the report reads the environment of the staging site.', 'alphabridge-mcp' );
				}
			}
		}
		return $shown;
	}

	/**
	 * The overview without a run_id: the run that is not closed, and the
	 * last runs.
	 *
	 * @return array|WP_Error
	 */
	private static function overview() {
		$open = AB_MCP_Sync_Run::open_run();
		if ( is_wp_error( $open ) ) {
			return $open;
		}
		$page = AB_MCP_Sync_Run::page( 0, 10 );
		if ( is_wp_error( $page ) ) {
			return $page;
		}
		$runs = array();
		foreach ( $page['runs'] as $run ) {
			$runs[] = array(
				'run_id'            => (int) $run['run_id'],
				'type'              => $run['type'],
				'state'             => $run['state'],
				'created'           => (int) $run['created'],
				'closed'            => (int) $run['closed'],
				'forward_closed_at' => (int) $run['forward_closed_at'],
				'keep_until'        => (int) $run['keep_until'],
				'own'               => null === AB_MCP_Sync_Run::owner_refusal( $run ),
			);
		}
		if ( null !== $open ) {
			$settled = AB_MCP_Sync_Run::settle( $open );
			$open    = is_wp_error( $settled ) ? $open : $settled;
		}
		$out = array(
			'open' => null,
			'runs' => $runs,
			'next' => null === $open
				? __( 'No run is open on this site.', 'alphabridge-mcp' ) . ' ' . ( AB_MCP_Sync_AI_Run::allowed() ? 'Plan one with action=plan (report_id, select or all, packages).'
					/* translators: %s: the address of the page AlphaBridge → Staging. */
					: sprintf( __( 'In this edition a takeover begins with the person on the page AlphaBridge → Staging: %s', 'alphabridge-mcp' ), AB_MCP_Guidance::settings_url( '', 'staging' ) ) )
				/* translators: 1: run number, 2: its state, as the tools name it (planned, running, …). */
				: sprintf( __( 'Run %1$d is %2$s.', 'alphabridge-mcp' ), (int) $open['run_id'], $open['state'] ) . ' ' . AB_MCP_Sync_Run::way( $open ),
		);
		if ( null !== $open ) {
			$out['open'] = array(
				'run_id' => (int) $open['run_id'],
				'type'   => $open['type'],
				'state'  => $open['state'],
				'own'    => null === AB_MCP_Sync_Run::owner_refusal( $open ),
			);
		}
		return $out;
	}

	/**
	 * The run a call names, checked for its owner.
	 *
	 * @param array $a Arguments.
	 * @return array|WP_Error
	 */
	public static function own_run( array $a ) {
		if ( ! isset( $a['run_id'] ) || ! is_numeric( $a['run_id'] ) || (int) $a['run_id'] < 1 ) {
			return new WP_Error( 'ab_mcp_sync_push_run', __( 'Pass run_id, the number the answer of action=plan gave (action=status without run_id lists the runs).', 'alphabridge-mcp' ) );
		}
		$run = AB_MCP_Sync_Run::get( (int) $a['run_id'] );
		if ( is_wp_error( $run ) ) {
			return $run;
		}
		if ( null === $run ) {
			return AB_MCP_Sync_Run::unknown( (int) $a['run_id'] );
		}
		$foreign = AB_MCP_Sync_Run::owner_refusal( $run );
		return null === $foreign ? $run : $foreign;
	}

	/**
	 * @param array $open The run that is not closed.
	 * @return WP_Error
	 */
	private static function another_open( array $open ) {
		return new WP_Error(
			'ab_mcp_sync_run_open',
			/* translators: 1: run number, 2: its type, as the tools name it (push, revert), 3: its state, as the tools name it, 4: the way it goes on, as AB_MCP_Sync_Run::way() names it (whole sentences). */
			sprintf( __( 'This site has a run that is not closed (run %1$d, %2$s, state %3$s), and at most one run per site is open at a time, so no new plan begins. Ask for its status (wp_site_push action=status). %4$s', 'alphabridge-mcp' ), (int) $open['run_id'], $open['type'], $open['state'], AB_MCP_Sync_Run::way( $open ) ),
			array(
				'run_id' => (int) $open['run_id'],
				'state'  => $open['state'],
			)
		);
	}

	/**
	 * @param mixed $list A list of entry numbers.
	 * @return int[]|null Null where it is none.
	 */
	private static function numbers( $list ) {
		if ( ! is_array( $list ) || ! array_is_list( $list ) ) {
			return null;
		}
		$out = array();
		foreach ( $list as $n ) {
			if ( ! is_int( $n ) && ! ( is_string( $n ) && 1 === preg_match( '/^[1-9][0-9]*\z/', $n ) ) ) {
				return null;
			}
			if ( (int) $n < 1 ) {
				return null;
			}
			$out[] = (int) $n;
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * The first five locked entries, each with its number, kind, subtype
	 * and why it is locked (a whole sentence, or a reason of the report).
	 *
	 * @param array[] $locked The locked entries of the plan.
	 * @return string
	 */
	private static function locked_list( array $locked ) {
		return implode(
			' ',
			array_map(
				/* translators: 1: entry number of the report, 2: kind of the object, as the tools name it, 3: its subtype (post type, taxonomy, …), 4: why the entry is locked, a whole sentence. */
				static fn( $l ) => sprintf( __( 'Entry %1$d (%2$s %3$s): %4$s', 'alphabridge-mcp' ), $l['n'], $l['kind'], $l['subtype'], $l['reason'] ),
				array_slice( $locked, 0, 5 )
			)
		);
	}

	/**
	 * @param string $what What is wrong with the selection, a whole sentence.
	 * @return WP_Error
	 */
	private static function selection( $what ) {
		/* translators: %s: what is wrong with the selection, a whole sentence. */
		return new WP_Error( 'ab_mcp_sync_push_selection', sprintf( __( 'The selection is not one a run takes: %s Pass select (entry numbers of the report of kind post or term with action take_over or create), choices (entry and choice for a conflict), as_draft (entry numbers taken over with the status draft) or all=true, and packages (the package_ids of the objects).', 'alphabridge-mcp' ), $what ) );
	}

	/**
	 * The refusal of accept where no plan of the code is made (plan(), the
	 * place of the planning of the code empty): where select names a plugin
	 * or a theme, or the theme that runs with its step (Z8b branch 6), the
	 * planning of the code that is not here is its reason (BA8 G11 (f);
	 * confirmation of Codex round 8.1, B3); else, as before the move, that
	 * the selection names none (Codex round 8.1, 5).
	 *
	 * @param int[] $select  The entry numbers in select.
	 * @param array $entries The entries chosen, by their number.
	 * @return WP_Error ab_mcp_sync_push_selection.
	 */
	private static function accept_refused( array $select, array $entries ) {
		foreach ( $select as $n ) {
			if ( isset( $entries[ $n ] ) && 'environment' === $entries[ $n ]['kind'] && ( in_array( $entries[ $n ]['subtype'], AB_MCP_Sync_Decision::SWAPPED, true ) || in_array( $entries[ $n ]['subtype'], AB_MCP_Sync_Decision::FILES, true ) || in_array( $entries[ $n ]['action'] ?? null, AB_MCP_Sync_Decision::UNIT_STEPS, true ) ) ) {
				return new WP_Error( 'ab_mcp_sync_push_selection', __( 'accept names entries and select names a plugin, a theme or a file of the site, but this installation of AlphaBridge plans no run of the code (its planning of the code is not loaded, or it plans no files of the site), so nothing is released. Renew the licence or activate AlphaBridge Pro, then plan again.', 'alphabridge-mcp' ) );
			}
		}
		return self::selection( __( 'accept names entries, but the selection names no plugin and no theme: accept releases the swap of a unit of code whose code runs on this site, by the number of its entry in select. Leave accept out, or select the unit.', 'alphabridge-mcp' ) );
	}

	/**
	 * The refusal of a selection with more objects than one plan writes
	 * (MAX_OBJECTS), with the way in parts (N4); null where it fits.
	 *
	 * @param int $count Objects the selection has.
	 * @return WP_Error|null
	 */
	public static function too_many( $count ) {
		if ( (int) $count <= self::MAX_OBJECTS ) {
			return null;
		}
		/* translators: 1: the most objects one run writes, 2: the objects of this selection. */
		return self::selection( sprintf( __( 'One run writes at most %1$d objects; this selection has %2$d. Plan in parts: pass select with at most %1$d entry numbers of this report (instead of all=true), run that plan to its close (action=next until it is closed), then plan the next entries from the same report_id with the same packages; the entries a run wrote read equal in the next report.', 'alphabridge-mcp' ), self::MAX_OBJECTS, (int) $count ) );
	}
}
