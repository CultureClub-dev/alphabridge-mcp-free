<?php
/**
 * The run of an AI assistant only with Pro («KI nur mit Pro», part 1, the
 * takeover): in Free the person takes over on the page AlphaBridge →
 * Staging; a connection of an assistant (a token, or the WordPress
 * abilities adapter) begins no run there (AB_MCP_Sync_Push::plan()), and a
 * run it began under Pro takes no step there once the licence ended
 * (AB_MCP_Sync_Push::change()). status and abort stay for every run, as the
 * ways of the person do (the switch of the person, connection person,
 * AB_MCP_Staging_Gate::as_person()): the lock hangs on the connection, never
 * on what is planned.
 *
 * Part 2, the way back: over the tool a connection plans no new way back
 * (AB_MCP_Sync_Revert::plan() with no run passed, before way_back()); the
 * person takes the pairs back on the page («Undo this change»), which
 * passes the run it read. A way back that has begun runs to its end, and
 * «Close as checked» and abort stay (N1): nothing that ends a run is locked.
 *
 * The edition is read fail closed, as AB_MCP_Option_Guard::edition_has()
 * reads it: only the strings 'pro', 'agency' and 'trial' of the filter
 * ab_mcp_site_edition are Pro; anything else is Free.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AB_MCP_Sync_AI_Run: whether a run of an assistant goes here, and the refusal with the way where it does not.
 */
final class AB_MCP_Sync_AI_Run {

	/** The editions in which an assistant runs a takeover itself. */
	const EDITIONS = array( 'pro', 'agency', 'trial' );

	/**
	 * Whether this edition lets an assistant run a takeover: Pro, active
	 * with a licence.
	 *
	 * @return bool
	 */
	public static function allowed() {
		$edition = apply_filters( 'ab_mcp_site_edition', 'free' );
		return is_string( $edition ) && in_array( $edition, self::EDITIONS, true );
	}

	/**
	 * Whether the lock holds this call: a connection other than the person,
	 * in an edition without the run of an assistant.
	 *
	 * @return bool
	 */
	public static function holds() {
		return 'person' !== AB_MCP_Staging_Gate::connection()['kind'] && ! self::allowed();
	}

	/**
	 * The refusal with its way. begin: a new run (the plan), with the way of
	 * a run of this connection that is not closed yet; stands: a step of the
	 * open run $run of type push; back: a new way back of the run $run of
	 * type push whose way back has not begun.
	 *
	 * @param string     $fall begin, stands or back.
	 * @param array|null $run  The run, for stands and back.
	 * @return WP_Error
	 */
	public static function refusal( $fall, $run = null ) {
		// A run stands in the section «Takeover»; «Put this state live» of a new one stands at the top of the page.
		$url = is_array( $run ) ? AB_MCP_Guidance::settings_url( AB_MCP_Transfer::ANCHOR ) : AB_MCP_Guidance::settings_url( '', 'staging' );
		if ( 'back' === $fall && is_array( $run ) ) {
			return self::new_way_back( $run, $url );
		}
		if ( 'stands' === $fall && is_array( $run ) ) {
			$id = (int) $run['run_id'];
			return new WP_Error(
				'ab_mcp_sync_run_edition',
				AB_MCP_Guidance::compose(
					/* translators: %d: run number. */
					sprintf( __( 'Run %d takes no step, and nothing was written: in this edition of AlphaBridge a run of an AI assistant goes on only with AlphaBridge Pro, active with a licence.', 'alphabridge-mcp' ), $id ),
					__( '1. Renew the licence or activate AlphaBridge Pro: then wp_site_push action=next goes on with this run. 2. Or close it with wp_site_push action=abort and this run_id: what its steps wrote stays as written.', 'alphabridge-mcp' ) . ' ' . self::back( $run ),
					$url,
					true,
					__( 'Pass this on to the person you are working for in a friendly way, with the steps and the link. Once the licence is active again, call this tool again with action=next; after action=abort the run is closed, and the person takes its pairs back on the page. Do not look for a way around it.', 'alphabridge-mcp' )
				),
				array( 'run_id' => $id )
			);
		}
		return new WP_Error(
			'ab_mcp_sync_run_edition',
			AB_MCP_Guidance::compose(
				__( 'Nothing was planned: in this edition of AlphaBridge a takeover from the staging site is begun by the person on this site, not over the connection of an AI assistant.', 'alphabridge-mcp' ),
				__( 'On the page AlphaBridge → Staging of this site the person clicks «Put this state live», reads what will go live and confirms with «Yes, put live». With AlphaBridge Pro, active with a licence, the AI assistant carries the takeover out itself.', 'alphabridge-mcp' ) . self::own_open(),
				$url,
				true,
				self::closing()
			)
		);
	}

	/**
	 * What a connection of an assistant is told in this edition where this
	 * site has no confirmed key of a staging site: the way of the person,
	 * with the address of the place where the key is confirmed
	 * (AB_MCP_Sync_Proposal::source_id(), AB_MCP_Sync_Push::plan()). The
	 * staging site itself never has such a key: there the way leads to the
	 * live site, without a link, as one of this site would lead wrong.
	 *
	 * @return string
	 */
	public static function no_key() {
		if ( AB_MCP_Staging::ROLE_STAGING === AB_MCP_Staging::role() ) {
			return __( 'This site is the staging site, so nothing goes live from here by itself. On the live site the person opens AlphaBridge → Staging and clicks «Put this state live» there.', 'alphabridge-mcp' );
		}
		require_once __DIR__ . '/class-sync-report.php';
		return AB_MCP_Guidance::compose(
			__( 'This site has no confirmed key of a staging site. The person connects the staging site and confirms its key on the page AlphaBridge → Staging of this site, and then clicks «Put this state live» there.', 'alphabridge-mcp' ),
			'',
			AB_MCP_Guidance::settings_url( AB_MCP_Sync_Report::ANCHOR_TRUST ),
			true,
			''
		);
	}

	/**
	 * The refusal of a new way back (N4): the person takes the pairs back on
	 * the page, an open run aborted first, an interrupted one closed as
	 * checked first; what the page says of the pairs (back()).
	 *
	 * @param array  $run The run, of type push, its way back not begun.
	 * @param string $url The address of the page.
	 * @return WP_Error
	 */
	private static function new_way_back( array $run, $url ) {
		$id = (int) $run['run_id'];
		return new WP_Error(
			'ab_mcp_sync_run_edition',
			AB_MCP_Guidance::compose(
				/* translators: %d: run number. */
				sprintf( __( 'No way back was planned for run %d: in this edition of AlphaBridge a new way back is taken by the person on the page AlphaBridge → Staging, not over the connection of an AI assistant.', 'alphabridge-mcp' ), $id ),
				self::way_of_pairs( $run ) . ' ' . self::pro_back(),
				$url,
				true,
				self::closing()
			),
			array( 'run_id' => $id )
		);
	}

	/**
	 * The way of the person for the pairs of a run of type push whose way
	 * back has not begun, as it goes in its state (N4): an open run aborted
	 * first, an interrupted one closed as checked first, a closed one from
	 * its steps (pairs_back()). For the refusal of a new way back and, in
	 * this edition, for what a text of the tools names as its way back
	 * (AB_MCP_Sync_Run::way(), AB_MCP_Sync_Revert, action=next).
	 *
	 * @param array $run The run.
	 * @return string
	 */
	public static function way_of_pairs( array $run ) {
		if ( 'open' === $run['state'] ) {
			return __( 'First close it with wp_site_push action=abort and this run_id: what its steps wrote stays as written.', 'alphabridge-mcp' ) . ' ' . self::back( $run );
		}
		if ( 'interrupted' === $run['state'] ) {
			return __( 'First the person closes it as checked on the page AlphaBridge → Staging («Close as checked») after reading its journal: nothing is written, and pairs with unclear parts become unclear.', 'alphabridge-mcp' ) . ' ' . self::back( $run );
		}
		return self::pairs_back( $run );
	}

	/**
	 * Whether a stored run was begun by the person on the page (its origin,
	 * judged apart from who may serve it now, which the gate and the account
	 * decide): its connection is that of the person of its account
	 * (AB_MCP_Staging_Gate::as_person(), AB_MCP_Sync_Run::connection()),
	 * whichever administrator it is: a takeover, or a way back the person
	 * began on the page (AB_MCP_Transfer::take_back(), take_run_back()).
	 *
	 * @param array $run The run.
	 * @return bool
	 */
	public static function of_person( array $run ) {
		return in_array( $run['type'] ?? '', array( 'push', 'revert' ), true ) && hash_equals( hash( 'sha256', 'ab-sync-run|person:' . (int) ( $run['user_id'] ?? 0 ) ), (string) ( $run['connection'] ?? '' ) );
	}

	/**
	 * The way of an open run the person began, for every text that names
	 * the way of a run (AB_MCP_Sync_Run::way()): it goes on on the page,
	 * never with action=next of a connection, with the address.
	 *
	 * @param array $run The open run (push, or revert: a way back runs to its end and is not aborted).
	 * @return string
	 */
	public static function person_open( array $run ) {
		if ( 'revert' === $run['type'] ) {
			/* translators: 1: run number, 2: the address of the page AlphaBridge → Staging. */
			return sprintf( __( 'Run %1$d is a way back a person began on the page AlphaBridge → Staging and goes on there, not over the connection of an AI assistant: in its row under “What went live so far” a person goes on with it («Go on»). The page: %2$s', 'alphabridge-mcp' ), (int) $run['run_id'], AB_MCP_Guidance::settings_url( AB_MCP_Transfer::ANCHOR ) );
		}
		/* translators: 1: run number, 2: the address of the page AlphaBridge → Staging. */
		return sprintf( __( 'Run %1$d was begun by a person on the page AlphaBridge → Staging and goes on there, not over the connection of an AI assistant: in its row under “What went live so far” a person goes on with it or aborts it. The page: %2$s', 'alphabridge-mcp' ), (int) $run['run_id'], AB_MCP_Guidance::settings_url( AB_MCP_Transfer::ANCHOR ) );
	}

	/**
	 * The way of the person for the pairs of a run that is closed: its steps
	 * on the page, and what the page says of them (back()). Also for the
	 * answer of an abort in this edition (AB_MCP_Sync_Push::change()), there
	 * for the run that wrote.
	 *
	 * @param array $run The run that wrote.
	 * @return string
	 */
	public static function pairs_back( array $run ) {
		/* translators: %d: run number. */
		return sprintf( __( 'On the page AlphaBridge → Staging the person opens run %d with «Details» under “What went live so far”.', 'alphabridge-mcp' ), (int) $run['run_id'] ) . ' ' . self::back( $run );
	}

	/**
	 * After «Close as checked» of an interrupted run whose way back has not
	 * begun, in this edition (AB_MCP_Sync_Run::no_way_b()): what the page
	 * says of its pairs, and that an assistant plans its way back with Pro.
	 *
	 * @param array $run The interrupted run.
	 * @return string
	 */
	public static function after_close( array $run ) {
		return self::back( $run ) . ' ' . self::pro_back();
	}

	/**
	 * The refusal of «Close as checked» for a run that is not interrupted,
	 * in this edition (AB_MCP_Sync_Run, the reading of the close): the ways
	 * of the person on the page instead of wp_site_revert.
	 *
	 * @param string $state The state of the run, as the tools name it.
	 * @return string
	 */
	public static function not_interrupted( $state ) {
		/* translators: %s: the state of the run, as the tools name it (open, closed_done, …). */
		return sprintf( __( 'Only an interrupted run is closed as checked; this run is %s. On the page AlphaBridge → Staging an open run is aborted in its row under “What went live so far”, and the pairs of a closed run are taken back in its details («Details» in its row).', 'alphabridge-mcp' ), (string) $state );
	}

	/** The sentence that an assistant plans the way back with Pro. */
	private static function pro_back() {
		return __( 'With AlphaBridge Pro, active with a licence, the AI assistant plans the way back itself.', 'alphabridge-mcp' );
	}

	/** The closing sentence of the refusals begin and back: the same call stays refused after the click of the person. */
	private static function closing() {
		return __( 'Pass this on to the person you are working for in a friendly way, with the steps and the link. Do not call this again in this edition; once it is done, read the changed objects to check the result. Do not look for a way around it.', 'alphabridge-mcp' );
	}

	/**
	 * The way of a run of this connection that is not closed (it alone
	 * would answer this plan, the replay of decision 15), with a space
	 * before it; '' where there is none.
	 *
	 * @return string
	 */
	private static function own_open() {
		$open = AB_MCP_Sync_Run::open_run();
		if ( ! is_array( $open ) || null !== AB_MCP_Sync_Run::owner_refusal( $open ) ) {
			return '';
		}
		/* translators: %d: run number. */
		return ' ' . sprintf( __( 'Run %d of this connection is not closed yet: wp_site_push action=status with its run_id shows its way.', 'alphabridge-mcp' ), (int) $open['run_id'] );
	}

	/**
	 * What the person takes back after the abort, as the page «Staging»
	 * says it of the run (AB_MCP_Sync_Revert::left_text() for the page).
	 *
	 * @param array $run The run.
	 * @return string
	 */
	private static function back( array $run ) {
		require_once __DIR__ . '/class-sync-revert.php';
		$reach = AB_MCP_Sync_Revert::reach( $run );
		$left  = AB_MCP_Sync_Revert::left_text( $run, $reach, true );
		if ( null !== $left ) {
			/* translators: %s: what the page says of the way back of the pairs of the run (whole sentences). */
			return sprintf( __( 'After that the page AlphaBridge → Staging says of its pairs: %s', 'alphabridge-mcp' ), $left );
		}
		if ( null === $reach ) {
			return __( 'After that the person finds it under “What went live so far” on the page AlphaBridge → Staging, with the way back that goes for its pairs.', 'alphabridge-mcp' );
		}
		if ( 'nothing' === $reach['back'] ) {
			/* translators: %d: run number. */
			return sprintf( __( 'No step of run %d wrote anything to take back so far.', 'alphabridge-mcp' ), (int) $run['run_id'] );
		}
		return __( 'After that the person takes its written pairs back on the page AlphaBridge → Staging, each with «Undo this change».', 'alphabridge-mcp' );
	}
}
