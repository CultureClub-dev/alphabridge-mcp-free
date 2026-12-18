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
	 * open run $run of type push.
	 *
	 * @param string     $fall begin or stands.
	 * @param array|null $run  The run, for stands.
	 * @return WP_Error
	 */
	public static function refusal( $fall, $run = null ) {
		$url = AB_MCP_Guidance::settings_url( AB_MCP_Transfer::ANCHOR );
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
				__( 'On the page AlphaBridge → Staging the person clicks «Fetch the state from staging», then «Take over» in the row of a change or «Take over all». With AlphaBridge Pro, active with a licence, the AI assistant carries the takeover out itself.', 'alphabridge-mcp' ) . self::own_open(),
				$url,
				true,
				__( 'Pass this on to the person you are working for in a friendly way, with the steps and the link. Do not call this again in this edition; once it is done, check the result with wp_site_diff. Do not look for a way around it.', 'alphabridge-mcp' )
			)
		);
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
			return __( 'After that the person finds it in the list of runs on the page AlphaBridge → Staging, with the way back that goes for its pairs.', 'alphabridge-mcp' );
		}
		if ( 'nothing' === $reach['back'] ) {
			/* translators: %d: run number. */
			return sprintf( __( 'No step of run %d wrote anything to take back so far.', 'alphabridge-mcp' ), (int) $run['run_id'] );
		}
		return __( 'After that the person takes its written pairs back on the page AlphaBridge → Staging, each with «Take this pair back».', 'alphabridge-mcp' );
	}
}
