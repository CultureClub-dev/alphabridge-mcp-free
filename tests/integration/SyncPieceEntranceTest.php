<?php
/**
 * The entrance of the person for one piece (the partial takeover, T1 of
 * plan-t1t2.md) on two WordPress sites, as SyncSinglePieceTest (B the
 * staging site, A this process, SyncMediaHelpers). What the entrance in
 * wp-admin makes carries the connection person, with the switch of
 * AB_MCP_Staging_Gate::as_person() open; the helpers here make the report,
 * the packages and the run of the person with that switch open, as the
 * fetching of T5 will.
 *
 * - T1-2 (e) (P1a, E3): the same account without a token over the tool, as
 *   the WordPress adapter calls it, neither runs nor reads what the person
 *   made: next, step, status and abort of the run of the person,
 *   wp_site_diff with the person's report and with the person's packages
 *   are refused, and nothing is written; with the switch open the run takes
 *   its step. The switch opens only without a token and with
 *   manage_options, and it is closed after it, also where its function
 *   throws, and as it was after one opened inside it.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_Auth;
use AB_MCP_Protected_Store;
use AB_MCP_Staging_Gate;
use AB_MCP_Sync_Push;
use AB_MCP_Sync_Run;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;

final class SyncPieceEntranceTest extends TestCase {

	use SyncMediaHelpers;

	/** A function with the switch of the person open: what it returns, asserted as made. */
	private static function as_person( callable $run ) {
		$made = AB_MCP_Staging_Gate::as_person( $run );
		self::assertNotInstanceOf( \WP_Error::class, $made, is_wp_error( $made ) ? $made->get_error_message() : '' );
		return $made;
	}

	/** The states of the steps of a run, by seq. */
	private static function step_states( int $run_id ): array {
		$steps = AB_MCP_Sync_Run::steps( $run_id );
		self::assertIsArray( $steps );
		return array_column( $steps, 'state', 'seq' );
	}

	/* -------------------------------------------------------- T1-2 (e) */

	/**
	 * T1-2 (e). Prüft: the run of a piece, its report and its packages made
	 * by a person through the entrance (the switch open) are foreign to the
	 * same account without a token over the tool, as the WordPress adapter
	 * calls it: wp_site_push next, step, status and abort of the run, and
	 * wp_site_diff with its report and with its packages, are each refused
	 * with the way; the run, its steps, the reports and this site stay as
	 * they were; with the switch open the run takes its step. The switch
	 * opens only without a token and with manage_options, and is closed
	 * after it, also where its function throws, and as it was after one
	 * opened inside it.
	 * Sonst: an AI with the account of the person runs the takeover of the
	 * person on to this site, or reads what the page showed the person.
	 */
	public function testTheSameAccountOverTheToolNeitherRunsNorReadsWhatThePersonMade(): void {
		self::pair();
		self::paired( self::staged() );
		self::herbstfest();
		$made   = self::as_person(
			static function (): array {
				return array(
					'inventory' => self::staged(),
					'run'       => self::piece( 'herbstfest', array( 'attachment:2026/10/herbst.jpg' ) ),
				);
			}
		);
		$run_id = (int) $made['run']['run_id'];
		$run    = AB_MCP_Sync_Run::get( $run_id );
		self::assertIsArray( $run );
		$steps   = self::step_states( $run_id );
		$reports = AB_MCP_Protected_Store::groups( 'reports' );
		self::assertIsArray( $reports );
		$files = self::uploads_of( 'a' );

		foreach ( array( 'next', 'step', 'status', 'abort' ) as $action ) {
			$answer = self::gated( 'wp_site_push', array( 'action' => $action, 'run_id' => $run_id ) + ( 'step' === $action ? array( 'seq' => 1 ) : array() ) );
			self::assertInstanceOf( \WP_Error::class, $answer, $action . ': ' . json_encode( $answer ) );
			self::assertSame( 'ab_mcp_sync_run_foreign', $answer->get_error_code(), $action . ': ' . $answer->get_error_message() );
		}
		$read = self::gated( 'wp_site_diff', array( 'report_id' => (string) $run['plan']['report_id'] ) );
		self::assertInstanceOf( \WP_Error::class, $read, (string) json_encode( $read ) );
		self::assertSame( 'ab_mcp_sync_report_foreign', $read->get_error_code(), $read->get_error_message() );
		$read = self::gated( 'wp_site_diff', array( 'packages' => $made['inventory'] ) );
		self::assertInstanceOf( \WP_Error::class, $read, (string) json_encode( $read ) );
		self::assertSame( 'ab_mcp_sync_import_unknown', $read->get_error_code(), $read->get_error_message() );

		self::assertSame( 'open', AB_MCP_Sync_Run::get( $run_id )['state'], 'The run as it was.' );
		self::assertSame( $steps, self::step_states( $run_id ), 'No step taken.' );
		self::assertSame( $reports, AB_MCP_Protected_Store::groups( 'reports' ), 'No report made.' );
		self::assertNull( get_page_by_path( 'herbstfest', OBJECT, 'post' ), 'Nothing of the piece on this site.' );
		self::assertSame( $files, self::uploads_of( 'a' ) );

		$step = self::as_person( static fn() => AB_MCP_Sync_Push::call( array( 'action' => 'next', 'run_id' => $run_id ) ) );
		self::assertIsArray( $step );
		self::assertNotSame( $steps, self::step_states( $run_id ), 'With the switch open the run of the person takes its step.' );

		// The switch: open only for its function, as it was after one inside it.
		self::assertSame( 'user', AB_MCP_Staging_Gate::connection()['kind'] );
		$kinds = self::as_person(
			static function (): array {
				$inner = self::as_person( static fn() => AB_MCP_Staging_Gate::connection() );
				return array( $inner, AB_MCP_Staging_Gate::connection() );
			}
		);
		$person = array(
			'kind' => 'person',
			'id'   => (string) get_current_user_id(),
		);
		self::assertSame( array( $person, $person ), $kinds );
		try {
			AB_MCP_Staging_Gate::as_person(
				static function () {
					throw new RuntimeException( 'within' );
				}
			);
			self::fail( 'The exception goes through.' );
		} catch ( RuntimeException $e ) {
			self::assertSame( 'within', $e->getMessage() );
		}
		self::assertSame( 'user', AB_MCP_Staging_Gate::connection()['kind'], 'Closed after its function threw.' );

		// It opens only without a token and with manage_options.
		$ran    = false;
		$mark   = static function () use ( &$ran ) {
			$ran = true;
		};
		$admin  = get_current_user_id();
		$editor = wp_insert_user(
			array(
				'user_login' => 'redaktor-eingang',
				'user_pass'  => wp_generate_password(),
				'role'       => 'editor',
			)
		);
		self::assertIsInt( $editor );
		wp_set_current_user( $editor );
		try {
			$refused = AB_MCP_Staging_Gate::as_person( $mark );
		} finally {
			wp_set_current_user( $admin );
		}
		self::assertSame( 'ab_mcp_staging_person', is_wp_error( $refused ) ? $refused->get_error_code() : null );
		$token = new ReflectionProperty( AB_MCP_Auth::class, 'current_token_hash' );
		$token->setValue( null, str_repeat( 'a', 64 ) );
		try {
			$refused = AB_MCP_Staging_Gate::as_person( $mark );
		} finally {
			$token->setValue( null, '' );
		}
		self::assertSame( 'ab_mcp_staging_person', is_wp_error( $refused ) ? $refused->get_error_code() : null );
		self::assertFalse( $ran, 'Its function does not run.' );
	}
}
