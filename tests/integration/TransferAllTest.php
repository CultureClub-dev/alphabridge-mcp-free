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
 * - Part A2a, step 5: what «Take over all» takes and what waits
 *   (AB_MCP_Transfer_All::choose(), the entrance gives it as all) after
 *   real fetchings: only what is new or changed only on staging (AU-2),
 *   a second post with the same new image waits for the next fetching
 *   (M4), the 51st page past the first 50 (AU-5).
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_Protected_Store;
use AB_MCP_Staging_Gate;
use AB_MCP_Sync_Pickup;
use AB_MCP_Sync_Push;
use AB_MCP_Sync_Revert;
use AB_MCP_Sync_Run;
use AB_MCP_Sync_Schema;
use AB_MCP_Transfer;
use AB_MCP_Transfer_All;
use AB_MCP_Transfer_View;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/trait-sync-media-helpers.php';
require_once __DIR__ . '/support/class-sync-pickup-test-fetcher.php';

final class TransferAllTest extends TestCase {

	use SyncMediaHelpers {
		tearDown as private media_tear_down;
	}

	protected function tearDown(): void {
		AB_MCP_Sync_Pickup::$clock = null;
		AB_MCP_Sync_Pickup::cancel();
		\AB_MCP_Test_Seam::restore_all();
		$this->media_tear_down();
	}

	/** A whole fetching of the person with the fetcher of the integration sites. */
	private static function fetch(): void {
		$fetcher = new SyncPickupTestFetcher( array(), true );
		$said    = AB_MCP_Sync_Pickup::begin( true, $fetcher );
		$clicks  = 0;
		while ( is_string( $said ) && 'done' !== ( AB_MCP_Sync_Pickup::state()['stage'] ?? null ) && $clicks < 120 ) {
			$said = AB_MCP_Sync_Pickup::go_on( $fetcher );
			++$clicks;
		}
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_code() . ': ' . $said->get_error_message() : '' );
		self::assertSame( 'done', AB_MCP_Sync_Pickup::state()['stage'] );
	}

	/** The entry of the post $slug in the pieces or the rows on both sites of the entrance. */
	private static function n_of( array $in, string $slug ): int {
		foreach ( array_merge( $in['pieces'], $in['unpaired']['rows'] ?? array() ) as $row ) {
			if ( $slug === ( $row['identity']['post_name'] ?? null ) ) {
				return (int) $row['n'];
			}
		}
		self::fail( 'No row for ' . $slug . ': ' . wp_json_encode( array_map( static fn( array $r ): array => array( $r['n'], $r['identity'] ?? null ), array_merge( $in['pieces'], $in['unpaired']['rows'] ?? array() ) ) ) );
	}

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

	/**
	 * AU-2 of «alles übernehmen», on two sites after two fetchings. Prüft:
	 * with two new pages (one of them the parent of a third, which is
	 * locked under it), a page changed only on staging, two conflicts of
	 * active pairs (staging an hour later with only its text other, and
	 * live an hour later) and an unclear pair with staging an hour later,
	 * the entrance gives all: goes exactly the two new pages and the page
	 * changed only on staging, each with the state of the form of its row
	 * and goes_along() for it; single every row with its button (the
	 * conflicts and the unclear pair among them), locked 1, replaces 1; the page shows the
	 * block above the list with its numbers and «Take over all 3», whose
	 * nonce binds report and print.
	 * Sonst: a conflict whose staging version is clearly newer goes along,
	 * the unclear pair or the locked page goes, or a row counts nowhere.
	 */
	public function testTakeOverAllTakesWhatIsNewOrChangedOnlyOnStagingAndEveryRowChangedOnBothWaits(): void {
		self::pair();
		$here  = array();
		$steps = array();
		foreach ( array( 'geaendert', 'konflikt-staging', 'konflikt-live', 'kontakt' ) as $name ) {
			$here[ $name ] = wp_insert_post( wp_slash( self::args( 'page', $name, 'kontakt' === $name ? 'Schreiben Sie uns.' : 'Gleich.' ) ), true );
			self::assertIsInt( $here[ $name ] );
			$steps[] = array(
				'op'   => 'insert_post',
				'args' => self::args( 'page', $name, 'kontakt' === $name ? 'Rufen Sie uns an.' : 'Gleich.' ),
				'as'   => $name,
			);
		}
		$b = self::b( $steps );
		AB_MCP_Transfer::load();
		self::fetch();
		foreach ( array( 'konflikt-staging', 'konflikt-live' ) as $name ) {
			wp_update_post( wp_slash( array( 'ID' => $here[ $name ], 'post_content' => 'Hier anders.' ) ) );
		}
		$later = gmdate( 'Y-m-d H:i:s', time() + HOUR_IN_SECONDS );
		$made  = self::b(
			array(
				array( 'op' => 'update_post', 'args' => array( 'ID' => (int) $b['geaendert'], 'post_content' => 'Nur dort neu.' ) ),
				array( 'op' => 'update_post', 'args' => array( 'ID' => (int) $b['konflikt-staging'], 'post_content' => 'Dort anders.' ) ),
				array( 'op' => 'update_post', 'args' => array( 'ID' => (int) $b['konflikt-live'], 'post_content' => 'Dort anders.' ) ),
				array( 'op' => 'raw_post', 'post' => (int) $b['konflikt-staging'], 'set' => array( 'post_modified_gmt' => $later, 'post_modified' => $later ) ),
				array( 'op' => 'raw_post', 'post' => (int) $b['kontakt'], 'set' => array( 'post_modified_gmt' => $later, 'post_modified' => $later ) ),
				array( 'op' => 'insert_post', 'args' => self::args( 'page', 'neu', 'Neu.' ), 'as' => 'neu' ),
				array( 'op' => 'insert_post', 'args' => self::args( 'page', 'eltern', 'Eltern.' ), 'as' => 'eltern' ),
			)
		);
		self::b( array( array( 'op' => 'insert_post', 'args' => self::args( 'page', 'kind', 'Kind.', array( 'post_parent' => (int) $made['eltern'] ) ), 'as' => 'kind' ) ) );
		global $wpdb;
		$wpdb->update( $wpdb->posts, array( 'post_modified_gmt' => $later, 'post_modified' => $later ), array( 'ID' => $here['konflikt-live'] ) ); // phpcs:ignore WordPress.DB
		clean_post_cache( $here['konflikt-live'] );
		self::fetch();

		$view = AB_MCP_Transfer::view();
		$in   = $view['entrance'];
		$all  = $in['all'];
		self::assertIsArray( $all, wp_json_encode( $in ) );
		$n    = static fn( string $slug ): int => self::n_of( $in, $slug );
		$rows = array_column( $in['pieces'], null, 'n' );
		$want = array( $n( 'geaendert' ), $n( 'neu' ), $n( 'eltern' ) );
		sort( $want );
		$goes = array_column( $all['goes'], 'n' );
		self::assertSame( $want, $goes, wp_json_encode( $in['pieces'] ) );
		foreach ( $all['goes'] as $one ) {
			self::assertSame( $rows[ $one['n'] ]['form'], $one['state'] );
			self::assertTrue( AB_MCP_Transfer_All::goes_along( $rows[ $one['n'] ] ) );
		}
		self::assertSame( 'locked', $rows[ $n( 'kind' ) ]['verdict'] );
		foreach ( array( 'konflikt-staging', 'konflikt-live', 'kontakt' ) as $name ) {
			$row = array_column( $in['unpaired']['rows'], null, 'n' )[ $n( $name ) ];
			self::assertSame( 'form', $row['decide']['way'] ?? null, $name . ': its own button. ' . wp_json_encode( $row ) );
			self::assertFalse( AB_MCP_Transfer_All::goes_along( $row ), $name );
		}
		self::assertSame( array( 'goes' => 3, 'public' => 3, 'replaces' => 1, 'files' => 0, 'sizes' => 0 ), $all['counts'] );
		// The objects WordPress installs differ between the sites as well (unclear pairs, each with its button).
		$buttons = count( array_filter( $in['unpaired']['rows'], static fn( array $row ): bool => 'form' === ( $row['decide']['way'] ?? null ) ) );
		self::assertGreaterThanOrEqual( 3, $buttons );
		self::assertSame( array( 'single' => $buttons, 'chosen_later' => 0, 'unpaired_later' => 0, 'later' => 0, 'next' => 0, 'locked' => 1 ), $all['waits'] );
		self::assertSame( AB_MCP_Transfer_All::latest(), $all['run'] );
		$html = AB_MCP_Transfer_View::html( $view );
		self::assertStringContainsString( $buttons . ' wait for their own button below: the two sites differ there, and each row shows what taking over changes.', $html );
		self::assertStringContainsString( '1 has no button yet: its row below says why and the way.', $html );
		self::assertSame( 1, preg_match( '#<form[^>]*>(?:(?!</form>).)*name="action" value="ab_mcp_transfer_all"(?:(?!</form>).)*</form>#s', $html, $form ) );
		self::assertStringContainsString( 'name="state" value="' . $all['print'] . '"', $form[0] );
		self::assertStringContainsString( 'Take over all 3', $form[0] );
		self::assertSame( 1, preg_match( '/name="_wpnonce" value="([^"]+)"/', $form[0], $nonce ) );
		self::assertSame( 1, wp_verify_nonce( $nonce[1], 'ab_mcp_transfer_all_' . $all['report_id'] . '_' . $all['print'] ) );
	}

	/**
	 * M4 of the Fable check 1, on two sites (Messung (c)). Prüft: two new
	 * posts with the same new image, the image a piece of its own as well:
	 * goes holds the first post and the image after it, the second post
	 * waits for the next fetching (next 1), and the button says 2.
	 * Sonst: the button says 3, and after the first post the plan of the
	 * second refuses it (ab_mcp_sync_push_pair).
	 */
	public function testTwoNewPostsWithTheSameNewImageTakeTheFirstAndTheSecondWaitsForTheNextFetching(): void {
		self::pair();
		self::paired( self::staged() );
		$image = self::upload_b( 'fest.jpg', 'image/jpeg', self::jpeg( 800, 600, array( 200, 120, 40 ) ), array( 'post_title' => 'Fest' ), 'Ein Fest' );
		foreach ( array( 'erster', 'zweiter' ) as $slug ) {
			self::on_b( self::args( 'post', $slug, '<!-- wp:paragraph --><p>' . $slug . '</p><!-- /wp:paragraph -->', array( 'meta_input' => array( '_thumbnail_id' => $image ) ) ) );
		}
		$made   = self::as_person( static fn(): array => self::planned( array( 'post:erster', 'post:zweiter', 'attachment:2026/10/fest.jpg' ) ) );
		$first  = (int) self::entry( $made['report']['all'], 'post:erster' )['n'];
		$second = (int) self::entry( $made['report']['all'], 'post:zweiter' )['n'];
		$own    = (int) self::entry( $made['report']['all'], 'attachment:2026/10/fest.jpg' )['n'];
		$view   = AB_MCP_Transfer::view();
		$all    = $view['entrance']['all'];
		self::assertSame( array( $first, $own ), array_column( $all['goes'], 'n' ), wp_json_encode( $view['entrance']['pieces'] ) );
		self::assertSame( 1, $all['waits']['next'] );
		self::assertNotContains( $second, array_column( $all['goes'], 'n' ) );
		self::assertStringContainsString( 'Take over all 2', AB_MCP_Transfer_View::html( $view ) );
	}

	/**
	 * AU-5 of «alles übernehmen». Prüft: with 51 new pages the entrance
	 * gives goes the 50 of the first page and later 1, and the block names
	 * the one past the first 50 with the way and «Take over all 50».
	 * Sonst: the block without later.
	 */
	public function testFiftyOneNewPagesGiveFiftyAtTheButtonAndOneLater(): void {
		self::pair();
		self::paired( self::staged() );
		$steps = array();
		$names = array();
		for ( $i = 1; $i <= 51; $i++ ) {
			$steps[] = array( 'op' => 'insert_post', 'args' => self::args( 'page', 'seite' . $i, 'Seite ' . $i ), 'as' => 'seite' . $i );
			$names[] = 'post:seite' . $i;
		}
		self::b( $steps );
		self::as_person( static fn(): array => self::planned( $names ) );
		$view = AB_MCP_Transfer::view();
		$all  = $view['entrance']['all'];
		self::assertCount( 50, $all['goes'] );
		self::assertSame( array_column( $view['entrance']['pieces'], 'n' ), array_column( $all['goes'], 'n' ) );
		self::assertSame( 1, $all['waits']['later'] );
		$html = AB_MCP_Transfer_View::html( $view );
		self::assertStringContainsString( '1 more page, post or image is past the first 50. Once these are taken over, use Fetch the state from staging above again: each fetch brings the next ones. Then use Take over all again.', $html );
		self::assertStringContainsString( 'Take over all 50', $html );
	}
}
