<?php
/**
 * «alles übernehmen», part A1, on two WordPress sites: site B is the staging
 * site, site A, this process, the production site with B's key confirmed; a
 * person in wp-admin of A takes over one piece at a time, as the button of
 * each row does (AB_MCP_Transfer::take_over()).
 *
 * - Step 2 (W-R (b), Thomas 17.12.2026): Free keeps the backups of every
 *   close for AB_MCP_Sync_Schema::kept_days(), a qualified close as well,
 *   so a chain of takeovers of one piece each keeps the backup of its first
 *   piece for seven days, not only while it is among the last three (AU-1).
 * - Step 4: the row data of the entrance count the pieces of the whole
 *   report (unpaired()['pieces']), on every page of the entrance.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_Protected_Store;
use AB_MCP_Staging_Gate;
use AB_MCP_Sync_Push;
use AB_MCP_Sync_Revert;
use AB_MCP_Sync_Run;
use AB_MCP_Sync_Schema;
use AB_MCP_Transfer;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/trait-sync-media-helpers.php';

final class TransferAllTest extends TestCase {

	use SyncMediaHelpers;

	/** What $run gives as the person in wp-admin of A, never a refusal. */
	private static function as_person( callable $run ) {
		$made = AB_MCP_Staging_Gate::as_person( $run );
		self::assertNotInstanceOf( \WP_Error::class, $made, is_wp_error( $made ) ? $made->get_error_message() : '' );
		return $made;
	}

	/** The state of the form of entry $n of the report, as the row of the entrance gives it. */
	private static function form( string $report_id, int $n ): string {
		$plan = self::as_person( static fn() => AB_MCP_Sync_Push::plan_for_person( array( 'report_id' => $report_id, 'entry' => $n ) ) );
		self::assertMatchesRegularExpression( '/^[0-9a-f]{64}$/', (string) $plan['form'] );
		return (string) $plan['form'];
	}

	/** The run made last on A. */
	private static function last_run(): array {
		global $wpdb;
		$run = AB_MCP_Sync_Run::get( (int) $wpdb->get_var( 'SELECT MAX(run_id) FROM `' . AB_MCP_Sync_Schema::table( 'runs' ) . '`' ) ); // phpcs:ignore WordPress.DB
		self::assertIsArray( $run );
		return $run;
	}

	/** The takeover of entry $n by its row: the run, closed as done. */
	private static function take( string $report_id, int $n ): array {
		$said = AB_MCP_Transfer::take_over( $report_id, $n, self::form( $report_id, $n ), true );
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_message() : '' );
		$run = self::last_run();
		self::assertSame( 'closed_done', $run['state'], $said );
		return $run;
	}

	/**
	 * The report of the person after four new pages on B (seite1 to seite4)
	 * besides the objects the same on both sites: its id, the entries of the
	 * four pages and the number of all its entries.
	 *
	 * @return array{0:string,1:int[],2:int}
	 */
	private static function four_pages(): array {
		self::pair();
		self::paired( self::staged() );
		$names = array();
		for ( $i = 1; $i <= 4; $i++ ) {
			self::on_b( self::args( 'page', 'seite' . $i, '<!-- wp:paragraph --><p>Seite ' . $i . '</p><!-- /wp:paragraph -->' ) );
			$names[] = 'post:seite' . $i;
		}
		$made = self::as_person( static fn(): array => self::planned( $names ) );
		$ns   = array_map( static fn( string $name ): int => (int) self::entry( $made['report']['all'], $name )['n'], $names );
		return array( (string) $made['report']['report_id'], $ns, count( $made['report']['all'] ) );
	}

	/**
	 * AU-1 of «alles übernehmen». Prüft, in Free (no filter of the days):
	 * (1) after the fourth takeover of one piece (and the clean-up after its
	 * close) the backups of the first are kept (AB_MCP_Transfer::backups()
	 * until its period) and its way back is planned; (2) every such takeover
	 * closes qualified and stores keep_until = its close + 7 days, the days
	 * AB_MCP_Sync_Schema::kept_days() gives; (3) past the seven days of the
	 * last close the last three stay (last_three) and the first goes.
	 * Sonst: red at 2a2b886a: the backups of the first are gone after the
	 * fourth takeover (its keep_until is the close itself), so «Take all
	 * back» of a chain could return three pieces at most.
	 */
	public function testAChainOfFourTakeoversKeepsTheBackupsOfTheFirstForSevenDays(): void {
		list( $report_id, $ns ) = self::four_pages();
		$ids = array();
		foreach ( $ns as $n ) {
			$ids[] = (int) self::take( $report_id, $n )['run_id'];
		}
		self::assertCount( 4, array_unique( $ids ) );
		$runs  = array_map( static fn( int $id ): array => AB_MCP_Sync_Run::get( $id ), $ids );
		$first = $runs[0];
		self::assertSame(
			array(
				'state' => 'until',
				'until' => (int) $first['keep_until'],
			),
			AB_MCP_Transfer::backups( $first, AB_MCP_Sync_Schema::backup_rows() ),
			'After the fourth takeover the backups of the first are kept.'
		);
		$back = AB_MCP_Staging_Gate::as_person( static fn() => AB_MCP_Sync_Revert::plan_for_person( array( 'run_id' => (int) $first['run_id'] ) ) );
		self::assertIsArray( $back, is_wp_error( $back ) ? $back->get_error_code() . ': ' . $back->get_error_message() : '' );
		foreach ( $runs as $run ) {
			$said = 'Run ' . $run['run_id'];
			self::assertGreaterThan( 0, (int) $run['forward_closed_at'], $said . ' closed qualified.' );
			self::assertSame( (int) $run['forward_closed_at'] + 7 * DAY_IN_SECONDS, (int) $run['keep_until'], $said . ': seven days after the close.' );
			self::assertSame( (int) $run['forward_closed_at'] + AB_MCP_Sync_Schema::kept_days( AB_MCP_Protected_Store::backup_days() ) * DAY_IN_SECONDS, (int) $run['keep_until'], $said . ': the one source.' );
		}
		// Past the seven days of the last close: the last three stay without an age.
		$then = max( array_map( static fn( array $run ): int => (int) $run['keep_until'], $runs ) ) + 1;
		$keep = AB_MCP_Sync_Schema::backup_rows( $then );
		self::assertSame( 'gone', AB_MCP_Transfer::backups( $first, $keep, $then )['state'], 'The first, past its seven days and not among the last three.' );
		foreach ( array_slice( $runs, 1 ) as $run ) {
			self::assertSame( 'last_three', AB_MCP_Transfer::backups( $run, $keep, $then )['state'], 'Run ' . $run['run_id'] . ' among the last three.' );
		}
	}

	/**
	 * Step 4 of «alles übernehmen». Prüft: the row data of the entrance give
	 * pieces, how many entries of the whole report a takeover writes as a
	 * piece (the four new pages), not the objects the same on both sites;
	 * on the second page of the entrance (pieces_after the first piece) the
	 * same four, while that page lists three.
	 * Sonst: the pieces of the page shown counted (red: 3 on the second
	 * page) or every entry of the report (red: more than 4).
	 */
	public function testTheRowDataCountThePiecesOfTheWholeReport(): void {
		list( $report_id, $ns, $all ) = self::four_pages();
		self::assertGreaterThan( 4, $all, 'The report has entries besides the pieces.' );
		$view = AB_MCP_Transfer::view();
		self::assertSame( $report_id, (string) $view['entrance']['report']['report_id'] );
		self::assertSame( 4, $view['entrance']['unpaired']['pieces'] );
		self::assertCount( 4, $view['entrance']['pieces'] );
		$next = AB_MCP_Transfer::view( array( 'pieces_after' => min( $ns ) ) );
		self::assertCount( 3, $next['entrance']['pieces'], 'The second page lists the pieces after the first.' );
		self::assertSame( 4, $next['entrance']['unpaired']['pieces'], 'The whole report, on every page.' );
	}
}
