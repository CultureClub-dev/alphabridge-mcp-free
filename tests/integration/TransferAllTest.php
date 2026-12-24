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
use AB_MCP_Sync_Inventory;
use AB_MCP_Sync_Pickup;
use AB_MCP_Sync_Push;
use AB_MCP_Sync_Revert;
use AB_MCP_Sync_Run;
use AB_MCP_Sync_Schema;
use AB_MCP_Transfer;
use AB_MCP_Transfer_All;
use AB_MCP_Transfer_View;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/trait-sync-media-helpers.php';
require_once __DIR__ . '/support/class-sync-pickup-test-fetcher.php';

final class TransferAllTest extends TestCase {

	use SyncMediaHelpers {
		tearDown as private media_tear_down;
	}

	protected function tearDown(): void {
		\AB_MCP_Sync_Engine::$clock     = null;
		\AB_MCP_Sync_Resources::$probe  = null;
		AB_MCP_Sync_Pickup::$clock      = null;
		remove_all_filters( 'pre_update_option_' . AB_MCP_Transfer_All::OPTION );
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
	 * AU-2 of «alles übernehmen» with P+ («13b»), on two sites after two
	 * fetchings. Prüft: with two new pages (one of them the parent of a
	 * third, which is locked under it), a page changed only on staging, two
	 * conflicts of active pairs (staging an hour later with only its text
	 * other, and live an hour later) and an unclear pair with staging an
	 * hour later, the entrance gives all: goes exactly the two new pages,
	 * the page changed only on staging and both conflicts (with choice
	 * staging), each with the state of the form of its row and goes_along()
	 * for it; single every row of an unclear pair with its button (kontakt
	 * among them), locked 1, replaces 1, both 2; the page shows the block
	 * above the list with its numbers and «Put all live (5)», whose nonce
	 * binds report and print.
	 * Sonst: at 4ee40c3b the conflicts wait with their button (goes 3); the
	 * unclear pair or the locked page goes, or a row counts nowhere.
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
		$both = array_column( $in['unpaired']['rows'], null, 'n' );
		$rows = array_column( $in['pieces'], null, 'n' ) + $both;
		$want = array( $n( 'geaendert' ), $n( 'neu' ), $n( 'eltern' ), $n( 'konflikt-staging' ), $n( 'konflikt-live' ) );
		sort( $want );
		$goes = array_column( $all['goes'], 'n' );
		self::assertSame( $want, $goes, wp_json_encode( $in['pieces'] ) );
		foreach ( $all['goes'] as $one ) {
			self::assertSame( $rows[ $one['n'] ]['form'] ?? $rows[ $one['n'] ]['decide']['form'], $one['state'] );
			self::assertTrue( AB_MCP_Transfer_All::goes_along( $rows[ $one['n'] ] ) );
			self::assertSame( isset( $both[ $one['n'] ] ) ? 'staging' : null, $one['choice'] ?? null );
		}
		self::assertSame( 'locked', $rows[ $n( 'kind' ) ]['verdict'] );
		foreach ( array( 'konflikt-staging', 'konflikt-live', 'kontakt' ) as $name ) {
			$row = $both[ $n( $name ) ];
			self::assertSame( 'form', $row['decide']['way'] ?? null, $name . ': its own button. ' . wp_json_encode( $row ) );
			self::assertSame( 'kontakt' !== $name, AB_MCP_Transfer_All::goes_along( $row ), $name );
		}
		self::assertSame( array( 'goes' => 5, 'public' => 3, 'replaces' => 1, 'files' => 0, 'sizes' => 0, 'both' => 2 ), $all['counts'] );
		// The objects WordPress installs differ between the sites as well (unclear pairs, each with its button).
		$buttons = count( array_filter( $in['unpaired']['rows'], static fn( array $row ): bool => 'form' === ( $row['decide']['way'] ?? null ) && true !== ( $row['decide']['conflict'] ?? null ) ) );
		self::assertGreaterThanOrEqual( 1, $buttons );
		self::assertSame( array( 'single' => $buttons, 'chosen_later' => 0, 'unpaired_later' => 0, 'later' => 0, 'next' => 0, 'locked' => 1 ), $all['waits'] );
		self::assertSame( AB_MCP_Transfer_All::latest(), $all['run'] );
		$html = AB_MCP_Transfer_View::html( $view );
		self::assertStringContainsString( sprintf( 1 === $buttons ? '%d needs your decision: its row has a button.' : '%d need your decision: their rows have a button.', $buttons ), $html );
		self::assertStringContainsString( '2 of them were also changed on the live site. The versions from the copy replace them there.', $html );
		self::assertStringContainsString( '1 cannot go live yet. Its row says why and what to do.', $html );
		self::assertSame( 1, preg_match( '#<form[^>]*>(?:(?!</form>).)*name="action" value="ab_mcp_transfer_all"(?:(?!</form>).)*</form>#s', $html, $form ) );
		self::assertStringContainsString( 'name="state" value="' . $all['print'] . '"', $form[0] );
		self::assertStringContainsString( 'Put all live (5)', $form[0] );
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
		self::assertStringContainsString( 'Put all live (2)', AB_MCP_Transfer_View::html( $view ) );
	}

	/**
	 * AU-5 of «alles übernehmen». Prüft: with 51 new pages the entrance
	 * gives goes the 50 of the first page and later 1, and the block names
	 * the one past the first 50 with the way and «Put all live (50)»; part
	 * A2b: the chain of its click takes exactly these 50 (50 runs closed
	 * done, «Taken over: 50 of 50.»), and after fetching again the button
	 * names the one: «Put all live (1)».
	 * Sonst: the block without later; the chain takes the 51st as well.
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
		self::assertStringContainsString( '1 more comes after these. Put this state live above looks at it as well.', $html );
		self::assertStringContainsString( 'Put all live (50)', $html );

		$runs = self::runs();
		$said = self::to_the_end( $all );
		self::assertSame( '50 of 50 changes are on the live site.', $said );
		self::assertSame( $runs + 50, self::runs() );
		self::assertStringContainsString( '50 of 50 changes are on the live site.', self::text( AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() ) ) );
		$missing = array_values( array_filter( array_map( static fn( string $name ): string => substr( $name, strlen( 'post:' ) ), $names ), static fn( string $slug ): bool => null === get_page_by_path( $slug, OBJECT, 'page' ) ) );
		self::assertCount( 1, $missing, 'The chain took exactly the 50 of the button.' );
		self::as_person( static fn(): array => self::planned( $names ) );
		$view = AB_MCP_Transfer::view();
		self::assertSame( array( self::n_of( $view['entrance'], $missing[0] ) ), array_column( $view['entrance']['all']['goes'], 'n' ) );
		self::assertStringContainsString( 'Put all live (1)', AB_MCP_Transfer_View::html( $view ) );
	}

	/* ------------------------------------------- part A2b: the chain */

	/** The runs of A, closed ones as well. */
	private static function runs(): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM `' . AB_MCP_Sync_Schema::table( 'runs' ) . '`' ); // phpcs:ignore WordPress.DB
	}

	/** The steps of the runs of A. */
	private static function steps(): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM `' . AB_MCP_Sync_Schema::table( 'steps' ) . '`' ); // phpcs:ignore WordPress.DB
	}

	/** The chains as the option keeps them, past its cache. */
	private static function chains(): array {
		wp_cache_delete( AB_MCP_Transfer_All::OPTION, 'options' );
		return (array) get_option( AB_MCP_Transfer_All::OPTION, array() );
	}

	/** The text of HTML, a space where a tag was. */
	private static function text( string $html ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( str_replace( '<', ' <', $html ) ), ENT_QUOTES, 'UTF-8' ) ) );
	}

	/** What «Take over all» takes on the page of the person now. */
	private static function all_now(): array {
		$all = AB_MCP_Transfer::view()['entrance']['all'] ?? null;
		self::assertIsArray( $all );
		return $all;
	}

	/** One click on the form of the chain with the report and the print of $all, its nonce checked. */
	private static function click( array $all ) {
		return AB_MCP_Transfer_All::take( (string) $all['report_id'], (string) $all['print'], true );
	}

	/** Clicks on the form of $all until its chain ended: the answer of the last click. */
	private static function to_the_end( array $all ) {
		for ( $i = 0; $i < 60; $i++ ) {
			$said = self::click( $all );
			self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_code() . ': ' . $said->get_error_message() : '' );
			if ( 1 === preg_match( '/^\d+ of \d+ changes are on the live site\.$/', $said ) ) {
				return $said;
			}
		}
		self::fail( 'The chain did not end.' );
	}

	/**
	 * The page of the person after two fetchings: $changed the same on both
	 * sites at the first, then changed only on staging; $both changed on
	 * both sites since, later on staging; $new, where given, makes what is
	 * new on staging before the second fetching. The ids of A and of B by
	 * name, and what $new gave.
	 *
	 * @return array{0:array<string,int>,1:array<string,int>,2:mixed}
	 */
	private static function fetched_twice( array $changed, array $both = array(), ?callable $new = null ): array {
		self::pair();
		$here  = array();
		$steps = array();
		foreach ( array_merge( $changed, $both ) as $name ) {
			$here[ $name ] = wp_insert_post( wp_slash( self::args( 'page', $name, 'Gleich.' ) ), true );
			self::assertIsInt( $here[ $name ] );
			$steps[] = array(
				'op'   => 'insert_post',
				'args' => self::args( 'page', $name, 'Gleich.' ),
				'as'   => $name,
			);
		}
		$b = self::b( $steps );
		AB_MCP_Transfer::load();
		self::fetch();
		foreach ( $both as $name ) {
			wp_update_post( wp_slash( array( 'ID' => $here[ $name ], 'post_content' => 'Hier anders.' ) ) );
		}
		$later = gmdate( 'Y-m-d H:i:s', time() + HOUR_IN_SECONDS );
		$steps = array();
		foreach ( array_merge( $changed, $both ) as $name ) {
			$steps[] = array( 'op' => 'update_post', 'args' => array( 'ID' => (int) $b[ $name ], 'post_content' => 'Auf Staging neu: ' . $name . '.' ) );
		}
		foreach ( $both as $name ) {
			$steps[] = array( 'op' => 'raw_post', 'post' => (int) $b[ $name ], 'set' => array( 'post_modified_gmt' => $later, 'post_modified' => $later ) );
		}
		self::b( $steps );
		$made = null === $new ? null : $new();
		self::fetch();
		return array( $here, $b, $made );
	}

	/**
	 * A form sent to the handler of «Take over all» (admin-post.php), or
	 * $handler, as $method: how it ended, die or redirect, with its text or
	 * address.
	 */
	private static function took_all( array $post, string $method = 'POST', string $handler = 'handle_transfer_all' ): array {
		$die      = static fn() => static function ( $message ) {
			throw new \RuntimeException( 'die:' . ( is_wp_error( $message ) ? $message->get_error_message() : (string) $message ) );
		};
		$redirect = static function ( $location ) {
			throw new \RuntimeException( 'redirect:' . (string) $location );
		};
		$before = $_SERVER['REQUEST_METHOD'] ?? null;
		add_filter( 'wp_die_handler', $die );
		add_filter( 'wp_redirect', $redirect );
		$_SERVER['REQUEST_METHOD'] = $method;
		$_POST                     = $post;
		$_REQUEST                  = $post;
		try {
			( new \AB_MCP_Admin() )->$handler();
		} catch ( \RuntimeException $e ) {
			return explode( ':', $e->getMessage(), 2 );
		} finally {
			remove_filter( 'wp_die_handler', $die );
			remove_filter( 'wp_redirect', $redirect );
			$_POST    = array();
			$_REQUEST = array();
			if ( null === $before ) {
				unset( $_SERVER['REQUEST_METHOD'] );
			} else {
				$_SERVER['REQUEST_METHOD'] = $before;
			}
		}
		self::fail( 'The handler ended without dying or a redirect.' );
	}

	/**
	 * A click whose run is begun and whose going on is refused: the right
	 * of the person goes right after the run was written (the filter query
	 * at its INSERT), so that the run stays open. Its refusal.
	 */
	private function refused_after_begin( array $all ): \WP_Error {
		$table = AB_MCP_Sync_Schema::table( 'runs' );
		$deny  = static function ( array $caps ): array {
			$caps['manage_options'] = false;
			return $caps;
		};
		$armed = false;
		$query = function ( $sql ) use ( $table, $deny, &$armed ) {
			if ( ! $armed && false !== stripos( (string) $sql, 'INSERT INTO `' . $table . '`' ) ) {
				$armed             = true;
				$this->caps_filter = $deny;
				add_filter( 'user_has_cap', $deny );
			}
			return $sql;
		};
		add_filter( 'query', $query );
		try {
			$said = self::click( $all );
		} finally {
			remove_filter( 'query', $query );
			remove_filter( 'user_has_cap', $deny );
			$this->caps_filter = null;
		}
		self::assertTrue( $armed );
		self::assertInstanceOf( \WP_Error::class, $said );
		return $said;
	}

	/**
	 * AU-3 of «alles übernehmen» (step 6 with (ii), N3). Prüft, with four
	 * pages changed only on staging and one changed on both sites (a
	 * conflict of an active pair: it goes along with the version of the
	 * copy, P+ «13b»):
	 * (4) without manage_options, as a GET, without, with an old or another
	 * nonce, nothing is written and no chain kept; (5) while the lock of the
	 * chains is held a click gets the sentence (ii), runs, steps and chains
	 * the same; (3) a piece saved on the live site after the page was
	 * loaded: the first click writes nothing and keeps no entry; (6) the
	 * request of the first piece ends after its run closed and before the
	 * step kept the chain: its run stands in the entry (Beh-B B2); (7) the
	 * second piece begun by its own row in another tab between two clicks:
	 * the next click counts the first done, never takes that run over and
	 * ends with the sentence and the way, the run stays open for its row
	 * (B3; the second piece a piece without choice); (1) Take over all
	 * again for the rest, one click a piece to the end: four runs closed
	 * done, each with its backup until its seven days, the page «Taken
	 * over: 2 of 2.», the row changed on both sites taken over with the
	 * version of the copy, its row with its result and without its button;
	 * (2) the same form again after the end writes nothing; (8) behind four newer chains without a run, the
	 * chain of (6) stays when (1) begins, its run in its period, and those
	 * without a run go (Beh-C A4).
	 * Sonst: red at 2bc1ae83 (no chain); a click writes past the nonce, the
	 * lock or a changed page, a piece is taken over twice; at 4785d1e2 the
	 * run of (6) is not in the entry and (7) goes on with the run of the
	 * other tab; at e61fb145 (1) drops the chain of (6) as the sixth; at
	 * 4ee40c3b the row changed on both sites waits with its button.
	 */
	public function testTakeOverAllTakesOnePieceAClickToTheEndAndNothingElse(): void {
		list( $here ) = self::fetched_twice( array( 'eins', 'zwei', 'drei', 'vier' ), array( 'beide' ) );
		$view  = AB_MCP_Transfer::view();
		$all   = $view['entrance']['all'];
		$rows  = array_column( $view['entrance']['unpaired']['rows'], null, 'n' );
		$beide = $rows[ self::n_of( $view['entrance'], 'beide' ) ]['decide'] ?? null;
		self::assertSame( 'form', $beide['way'] ?? null, wp_json_encode( $beide ) );
		self::assertTrue( $beide['conflict'] ?? null, 'beide: a conflict of an active pair.' );
		self::assertCount( 5, $all['goes'] );
		self::assertContains( self::n_of( $view['entrance'], 'beide' ), array_column( $all['goes'], 'n' ), 'The copy wins («13b»).' );
		$nothing = function ( string $case ): void {
			self::assertSame( array(), self::chains(), $case . ': no chain kept.' );
			self::assertSame( 0, self::runs(), $case . ': no run.' );
		};
		$post = array(
			'action'    => 'ab_mcp_transfer_all',
			'report_id' => (string) $all['report_id'],
			'state'     => (string) $all['print'],
			'do'        => 'go',
			'_wpnonce'  => wp_create_nonce( 'ab_mcp_transfer_all_' . $all['report_id'] . '_' . $all['print'] ),
		);

		// (4) No right, a GET, no nonce, the nonce of another print or report.
		$editor = wp_insert_user(
			array(
				'user_login' => 'redaktor-alle',
				'user_pass'  => wp_generate_password(),
				'role'       => 'editor',
			)
		);
		self::assertIsInt( $editor );
		wp_set_current_user( $editor );
		try {
			$took = self::took_all( $post );
		} finally {
			wp_set_current_user( self::admin() );
		}
		self::assertSame( array( 'die', 'Insufficient permissions.' ), $took );
		$nothing( 'no right' );
		$took = self::took_all( $post, 'GET' );
		self::assertSame( 'die', $took[0] );
		self::assertStringContainsString( 'work only from their buttons', $took[1] );
		$nothing( 'GET' );
		$other = array(
			'none'         => array_diff_key( $post, array( '_wpnonce' => true ) ),
			'other print'  => array( '_wpnonce' => wp_create_nonce( 'ab_mcp_transfer_all_' . $all['report_id'] . '_' . str_repeat( 'a', 64 ) ) ) + $post,
			'other report' => array( '_wpnonce' => wp_create_nonce( 'ab_mcp_transfer_all_' . str_repeat( 'a', 32 ) . '_' . $all['print'] ) ) + $post,
		);
		foreach ( $other as $case => $sent ) {
			self::assertSame( 'die', self::took_all( $sent )[0], $case );
			$nothing( $case );
		}
		self::assertSame( 'redirect', self::took_all( array_diff_key( $post, array( 'do' => true ) ) )[0], 'without do=go' );
		$nothing( 'without do=go' );

		// (5) The lock of the chains held.
		$lock = \AB_MCP_Sync_Order::lock( AB_MCP_Transfer_All::LOCK, AB_MCP_Transfer_All::LOCK_TTL );
		self::assertNotNull( $lock );
		try {
			$said = self::click( $all );
		} finally {
			\AB_MCP_Sync_Order::unlock( AB_MCP_Transfer_All::LOCK, $lock );
		}
		self::assertInstanceOf( \WP_Error::class, $said );
		self::assertSame( 'ab_mcp_transfer_all_busy', $said->get_error_code() );
		self::assertSame( 'Nothing was written here: taking over all is already running in another tab, or a request ended early; this frees itself within five minutes. Wait a moment, then load this page again.', $said->get_error_message() );
		self::assertSame( 0, self::steps() );
		$nothing( 'lock' );

		// (3) A piece saved on the live site after the page was loaded.
		wp_update_post( wp_slash( array( 'ID' => $here['vier'], 'post_content' => 'Auf Live gespeichert.' ) ) );
		$said = self::click( $all );
		self::assertInstanceOf( \WP_Error::class, $said );
		self::assertSame( 'ab_mcp_transfer_all_changed', $said->get_error_code() );
		$nothing( 'saved on live' );
		self::assertSame( 'Auf Live gespeichert.', get_post( $here['vier'] )->post_content );

		// (6) The request of the first piece ends after its run closed and
		// before the step kept the chain (Beh-B B2): its run stands in the
		// entry already.
		$all = self::all_now();
		self::assertCount( 4, $all['goes'], wp_json_encode( $all['goes'] ) );
		self::assertNotContains( self::n_of( AB_MCP_Transfer::view()['entrance'], 'vier' ), array_column( $all['goes'], 'n' ) );
		$armed = false;
		$ends  = static function ( $value ) use ( &$armed ) {
			foreach ( (array) $value as $chain ) {
				foreach ( (array) ( $chain['goes'] ?? array() ) as $piece ) {
					$run = (int) ( $piece['run'] ?? 0 ) > 0 ? AB_MCP_Sync_Run::get( (int) $piece['run'] ) : null;
					if ( ! $armed && is_array( $run ) && 'closed_done' === $run['state'] ) {
						$armed = true;
						throw new \RuntimeException( 'The request ended.' );
					}
				}
			}
			return $value;
		};
		add_filter( 'pre_update_option_' . AB_MCP_Transfer_All::OPTION, $ends );
		try {
			self::click( $all );
		} catch ( \RuntimeException $e ) {
			self::assertSame( 'The request ended.', $e->getMessage() );
		} finally {
			remove_filter( 'pre_update_option_' . AB_MCP_Transfer_All::OPTION, $ends );
		}
		self::assertTrue( $armed );
		$first = self::last_run();
		self::assertSame( array( 1, 'closed_done' ), array( self::runs(), $first['state'] ) );
		self::assertSame( (int) $first['run_id'], (int) self::chains()[0]['goes'][0]['run'], '(6) its run stands in the entry: ' . wp_json_encode( self::chains()[0]['goes'][0] ) );

		// (7) Between two clicks the second piece, one without choice, is
		// begun by its own row in another tab (Beh-B B3): the next click
		// counts the first as done, never takes that run over and ends with
		// the sentence and the way; the run stays open for its row.
		$second = array_values( array_filter( array_slice( $all['goes'], 1 ), static fn( array $one ): bool => ! isset( $one['choice'] ) ) )[0];
		$other  = self::as_person( static fn() => AB_MCP_Sync_Push::begin_for_person( array( 'report_id' => (string) $all['report_id'], 'entry' => (int) $second['n'] ), (string) $second['state'], true ) );
		$said  = self::click( $all );
		self::assertInstanceOf( \WP_Error::class, $said, '(7) ' . ( is_string( $said ) ? $said : '' ) );
		self::assertSame( 'Another takeover is still open, so this page was not taken over. Go on with it or abort it in its row or in the list below, then use Put live again.', $said->get_error_message() );
		$chain = self::chains()[0];
		self::assertSame( array( (int) $first['run_id'], 'done', 0, '', $said->get_error_message() ), array( (int) $chain['goes'][0]['run'], $chain['goes'][0]['is'], (int) $chain['goes'][1]['run'], $chain['goes'][1]['is'], $chain['held'] ), '(7) ' . wp_json_encode( $chain['goes'] ) );
		self::assertSame( array( 2, 'open' ), array( self::runs(), AB_MCP_Sync_Run::get( (int) $other['run_id'] )['state'] ), '(7) its run stays open for its row.' );
		self::assertStringContainsString( 'It stopped there: ' . $said->get_error_message(), self::text( AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() ) ) );
		self::assertIsString( AB_MCP_Transfer::go_on( (int) $other['run_id'] ) );
		self::assertSame( 'closed_done', AB_MCP_Sync_Run::get( (int) $other['run_id'] )['state'] );

		// (8) Four newer chains without a run in front of the chain of (6)
		// and (7), whose run is in its period (Beh-C A4).
		$held = self::chains()[0];
		$fill = array();
		for ( $i = 1; $i <= 4; $i++ ) {
			$fill[] = array_replace(
				$held,
				array(
					'print' => hash( 'sha256', 'newer ' . $i ),
					'goes'  => array(
						array(
							'n'    => 1,
							'run'  => 0,
							'is'   => 'waits',
							'code' => 'ab_mcp_sync_push_packages',
							'said' => 'Waits.',
						),
					),
				)
			);
		}
		update_option( AB_MCP_Transfer_All::OPTION, array_merge( $fill, array( $held ) ), false );

		// (1) Take over all again for the rest, one piece a click to the end.
		$all = self::all_now();
		self::assertCount( 2, $all['goes'], wp_json_encode( $all['goes'] ) );
		self::assertSame( '2 of 2 changes are on the live site.', self::to_the_end( $all ) );
		self::assertSame( array( (string) $all['print'], (string) $held['print'] ), array_column( self::chains(), 'print' ), '(8) the chain of (6) stays in its period, those without a run go.' );
		self::assertSame( 4, self::runs() );
		global $wpdb;
		foreach ( array_map( 'intval', (array) $wpdb->get_col( 'SELECT run_id FROM `' . AB_MCP_Sync_Schema::table( 'runs' ) . '`' ) ) as $id ) { // phpcs:ignore WordPress.DB
			$run = AB_MCP_Sync_Run::get( $id );
			self::assertSame( 'closed_done', $run['state'] );
			self::assertSame(
				array(
					'state' => 'until',
					'until' => (int) $run['forward_closed_at'] + 7 * DAY_IN_SECONDS,
				),
				AB_MCP_Transfer::backups( $run, AB_MCP_Sync_Schema::backup_rows() ),
				'Run ' . $id . ' keeps its backup.'
			);
		}
		foreach ( array( 'eins', 'zwei', 'drei', 'beide' ) as $name ) {
			self::assertSame( 'Auf Staging neu: ' . $name . '.', get_post( $here[ $name ] )->post_content, $name );
		}
		$view = AB_MCP_Transfer::view();
		$html = AB_MCP_Transfer_View::html( $view );
		self::assertStringContainsString( '2 of 2 changes are on the live site.', self::text( $html ) );
		$after = array_column( $view['entrance']['unpaired']['rows'], null, 'n' )[ self::n_of( $view['entrance'], 'beide' ) ]['decide'] ?? null;
		// Taken over with the version of the copy: its row shows its result, no button.
		self::assertSame( 'result', $after['way'] ?? null, wp_json_encode( $after ) );
		self::assertStringNotContainsString( 'value="' . $beide['form'] . '"', $html );

		// (2) The same form again.
		$steps = self::steps();
		self::assertSame( '2 of 2 changes are on the live site.', self::click( $all ) );
		self::assertSame( array( 4, $steps ), array( self::runs(), self::steps() ) );
	}

	/**
	 * M1 of «alles übernehmen». Prüft: a piece whose run began and whose
	 * going on was refused (the right of the person gone right after the
	 * run was written): its run stands in the entry, the chain holds with
	 * the refusal as its sentence, the page says «It stopped there:»
	 * with it, and the next click begins no run. Before that (Beh-B B1),
	 * the first piece met the lock of a fetching before its run began: the
	 * chain ended without a run, and with the lock gone the same form
	 * begins anew instead of meeting that ended entry.
	 * Sonst: the run is not in the entry, the chain goes on with the next
	 * piece and the open run of the first stays without a word; at
	 * 4785d1e2 the click after the lock meets the ended entry and begins
	 * nothing («Taken over: 0 of 2.»).
	 */
	public function testARunBegunAndRefusedStandsInTheEntryAndHoldsTheChain(): void {
		self::fetched_twice( array( 'eins', 'zwei' ) );
		$all      = self::all_now();
		$fetching = \AB_MCP_Sync_Order::lock( AB_MCP_Sync_Pickup::OPTION_LOCK, AB_MCP_Sync_Pickup::LOCK_TTL );
		self::assertNotNull( $fetching );
		try {
			$held = self::click( $all );
		} finally {
			\AB_MCP_Sync_Order::unlock( AB_MCP_Sync_Pickup::OPTION_LOCK, $fetching );
		}
		self::assertInstanceOf( \WP_Error::class, $held, is_string( $held ) ? $held : '' );
		self::assertSame( 'ab_mcp_sync_pickup_lock', $held->get_error_code() );
		self::assertSame( array( 0, 1, $held->get_error_message() ), array( self::runs(), count( self::chains() ), self::chains()[0]['held'] ), 'B1: ended without a run.' );
		$said = $this->refused_after_begin( $all );
		self::assertCount( 1, self::chains(), 'B1: begun anew; the ended entry without a run goes (Beh-C A4).' );
		$run   = self::last_run();
		$chain = self::chains()[0];
		self::assertSame( 'open', $run['state'] );
		self::assertSame( array( (int) $run['run_id'], '' ), array( (int) $chain['goes'][0]['run'], $chain['goes'][0]['is'] ) );
		self::assertSame( $said->get_error_message(), $chain['held'] );
		self::assertSame( '', $chain['goes'][1]['is'] );
		$view = AB_MCP_Transfer::view();
		self::assertFalse( $view['chain']['open'] );
		self::assertStringContainsString( 'It stopped there: ' . $said->get_error_message(), self::text( AB_MCP_Transfer_View::html( $view ) ) );
		self::assertSame( '0 of 2 changes are on the live site.', self::click( $all ) );
		self::assertSame( 1, self::runs() );
	}

	/**
	 * B3 of the round on the click in Free. Prüft, with two pages changed
	 * only on staging and a site that keeps no write of the chains, or none
	 * that holds the number of a run: a click on «Take over all» writes
	 * nothing on the live site and answers with the sentence and its way; no
	 * run stays open, a run made is closed before it wrote. Once the site
	 * keeps its options again, its form ends the chain, and a click after a
	 * fetching takes both over.
	 * Sonst: red at 9d023e60, the page is taken over by a run no «Take all
	 * back» knows.
	 */
	public function testARunWhoseNumberIsNotKeptWritesNothing(): void {
		list( $here ) = self::fetched_twice( array( 'eins', 'zwei' ) );
		$all          = self::all_now();
		$before       = array_map( array( self::class, 'as_it_is' ), $here );
		$hook         = 'pre_update_option_' . AB_MCP_Transfer_All::OPTION;
		foreach ( array(
			array( static fn( $value, $old ) => $old, 0 ),
			array( static fn( $value, $old ) => array_sum( array_column( (array) ( $value[0]['goes'] ?? array() ), 'run' ) ) > 0 ? $old : $value, 1 ),
		) as list( $refuse, $made ) ) {
			add_filter( $hook, $refuse, 10, 2 );
			try {
				$said = self::click( $all );
			} finally {
				remove_filter( $hook, $refuse, 10 );
			}
			self::assertInstanceOf( \WP_Error::class, $said, (string) wp_json_encode( $said ) );
			self::assertSame( 'ab_mcp_put_live_unkept', $said->get_error_code() );
			self::assertStringStartsWith( 'That did not work: your live site could not save its progress. Wait a minute, then reload this page.', $said->get_error_message() );
			self::assertSame( $before, array_map( array( self::class, 'as_it_is' ), $here ), 'Nothing written.' );
			self::assertSame( $made, self::runs() );
			self::assertNull( AB_MCP_Sync_Run::open_run() );
		}
		self::assertSame( 'closed_aborted', self::last_run()['state'] );

		// The site keeps its options again: the form of the chain finds the
		// closed run and ends it; after a fetching both go.
		self::assertSame( '0 of 2 changes are on the live site.', self::click( $all ) );
		self::fetch();
		self::assertSame( '2 of 2 changes are on the live site.', self::to_the_end( self::all_now() ) );
		foreach ( array( 'eins', 'zwei' ) as $name ) {
			self::assertSame( 'Auf Staging neu: ' . $name . '.', get_post( $here[ $name ] )->post_content, $name );
		}
	}

	/**
	 * M2 of «alles übernehmen». Prüft: a chain whose last step is 601
	 * seconds old is ended: the page carries no mark and says it rested,
	 * «Take over all» stands there anew for the rest, and the form of the
	 * old chain writes nothing.
	 * Sonst: the old chain goes on by itself or by its form after ten
	 * minutes.
	 */
	public function testAChainTenMinutesWithoutAStepEndsAndItsFormWritesNothing(): void {
		self::fetched_twice( array( 'eins', 'zwei', 'drei' ) );
		$all = self::all_now();
		self::assertIsString( self::click( $all ) );
		$chains                = self::chains();
		$chains[0]['moved']    = time() - 601;
		update_option( AB_MCP_Transfer_All::OPTION, $chains, false );
		$view = AB_MCP_Transfer::view();
		self::assertFalse( $view['chain']['open'] );
		$html = AB_MCP_Transfer_View::html( $view );
		self::assertStringNotContainsString( 'data-ab-auto=', $html );
		self::assertStringContainsString( 'Nothing happened for ten minutes, so it ended there. For the rest, click Put this state live above.', self::text( $html ) );
		self::assertStringContainsString( 'Put all live (2)', $html );
		self::assertNotSame( $all['print'], $view['entrance']['all']['print'] );
		$runs = self::runs();
		self::assertSame( '1 of 3 changes are on the live site.', self::click( $all ) );
		self::assertSame( $runs, self::runs() );
	}

	/**
	 * AU-4 of «alles übernehmen» (N4). Prüft: with three pages changed only
	 * on staging, the last changed on the live site after the first click:
	 * the chain ends «Taken over: 2 of 3.», the one not taken over with its
	 * sentence and way, «Take all back» named; the live site keeps what was
	 * saved there and no run began for it.
	 * Sonst: the chain overwrites the live change, or stops at it without
	 * a word.
	 */
	public function testAPieceChangedOnTheLiveSiteDuringTheChainWaitsWithItsWay(): void {
		list( $here ) = self::fetched_twice( array( 'eins', 'zwei', 'drei' ) );
		$view = AB_MCP_Transfer::view();
		$all  = $view['entrance']['all'];
		self::assertCount( 3, $all['goes'] );
		$last = (int) end( $all['goes'] )['n'];
		$name = '';
		foreach ( array( 'eins', 'zwei', 'drei' ) as $one ) {
			$name = self::n_of( $view['entrance'], $one ) === $last ? $one : $name;
		}
		self::assertIsString( self::click( $all ) );
		wp_update_post( wp_slash( array( 'ID' => $here[ $name ], 'post_content' => 'Live behalten.' ) ) );
		self::to_the_end( $all );
		self::assertSame( 2, self::runs() );
		self::assertSame( 'Live behalten.', get_post( $here[ $name ] )->post_content );
		$waits = array_values( array_filter( self::chains()[0]['goes'], static fn( array $piece ): bool => 'waits' === $piece['is'] ) );
		self::assertSame( array( $last ), array_column( $waits, 'n' ) );
		self::assertNotSame( '', $waits[0]['said'] );
		$text = self::text( AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() ) );
		self::assertStringContainsString( '2 of 3 changes are on the live site.', $text );
		self::assertStringContainsString( '1 did not go live: ' . $waits[0]['said'], $text );
		self::assertStringContainsString( 'What went live stays live. Undo all takes it back.', $text );
	}

	/**
	 * AU-4 of «alles übernehmen» with the setting of M4 (N5 (2)). Prüft:
	 * two new posts with the same new image: the chain takes the first and
	 * the image arrives with its run, «Taken over: 2 of 2.» after one run;
	 * the second post is not on the live site.
	 * Sonst: a second run for the image, or the second post on live.
	 */
	public function testTheImageTheFirstPostBringsArrivesWithItAndTheSecondPostStays(): void {
		self::pair();
		self::paired( self::staged() );
		$image = self::upload_b( 'fest.jpg', 'image/jpeg', self::jpeg( 800, 600, array( 200, 120, 40 ) ), array( 'post_title' => 'Fest' ), 'Ein Fest' );
		foreach ( array( 'erster', 'zweiter' ) as $slug ) {
			self::on_b( self::args( 'post', $slug, '<!-- wp:paragraph --><p>' . $slug . '</p><!-- /wp:paragraph -->', array( 'meta_input' => array( '_thumbnail_id' => $image ) ) ) );
		}
		self::as_person( static fn(): array => self::planned( array( 'post:erster', 'post:zweiter', 'attachment:2026/10/fest.jpg' ) ) );
		$all = self::all_now();
		self::assertCount( 2, $all['goes'] );
		self::assertSame( '2 of 2 changes are on the live site.', self::to_the_end( $all ) );
		self::assertSame( 1, self::runs() );
		self::assertSame( array( 'done', 'arrived' ), array_column( self::chains()[0]['goes'], 'is' ) );
		self::assertNull( get_page_by_path( 'zweiter', OBJECT, 'post' ) );
		self::assertInstanceOf( \WP_Post::class, get_page_by_path( 'erster', OBJECT, 'post' ) );
		self::assertStringContainsString( '2 of 2 changes are on the live site.', self::text( AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() ) ) );
	}

	/** A page of A as it is: its row, the hash of the live object (as the engine reads it) and the snapshot of its pair. */
	private static function as_it_is( int $id ): array {
		$post    = get_post( $id );
		$source  = AB_MCP_Sync_Inventory::source( array( home_url(), (string) \AB_MCP_Sync_Anchor::partner() ), AB_MCP_Sync_Inventory::BUDGET );
		$pair    = \AB_MCP_Sync_Pairs::find_live( (string) \AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $id );
		self::assertIsArray( $pair );
		return array(
			'row'  => array( $post->post_content, $post->post_title, $post->post_status ),
			'live' => \AB_MCP_Sync_Post_Writer::live_hash( $id, $source ),
			'pair' => \AB_MCP_Sync_Pairs::snapshot( (int) $pair['id'] ),
		);
	}

	/** What «Take all back» of the chain takes now, as the page shows it. */
	private static function back_now(): array {
		$back = AB_MCP_Transfer::view()['chain']['back'] ?? null;
		self::assertIsArray( $back['preview'] ?? null, wp_json_encode( $back ) );
		return $back['preview'];
	}

	/** The write steps of a run that are done. */
	private static function written( int $run_id ): int {
		return count( array_filter( AB_MCP_Sync_Run::steps( $run_id ), static fn( array $s ): bool => 'write' === $s['op'] && 'done' === $s['state'] ) );
	}

	/** The counts of a preview of «Take all back». */
	private static function counts( array $preview ): array {
		return array_intersect_key( $preview, array_flip( array( 'whole', 'trash', 'changed', 'rest', 'later', 'gone', 'already', 'unread', 'open' ) ) );
	}

	/**
	 * AU-6 of «alles übernehmen» (step 8, M3, N1, N5, N6). Prüft, with a
	 * chain of five pieces (a new page, a new post with a new image and a
	 * new category, three pages changed only on staging; more than
	 * KEEP_LAST) and a run of the tool on one of those pages between two
	 * pieces of the chain (changed again on staging):
	 * (1) «Take all back» takes each of the four other runs back, one way
	 * back each, the youngest first, one a request; the run of the tool
	 * stays; the page taken back whole is as before the click (its row, the
	 * hash of the live object and the snapshot of its pair); the new page
	 * lies in the trash; the new post changed on the live site since stays
	 * and is said as a page or post, never as an image (Beh-A A3); the new
	 * image stays and is counted as a rest; the page says «Taken back whole:
	 * 2 of 4.» with the rests; the new category: Free leaves it out of the
	 * takeover (case 11), so there is none on the live site to take (N1);
	 * (2) a page changed on the live site after the preview counts as
	 * changed in the next preview, and it stays as it is now (partly);
	 * (3) the form with the print of before that change writes nothing;
	 * (4) a run whose backups are no longer kept is not part of it and
	 * counted as gone; (5) the page the tool wrote since is not part of it
	 * and counted as later: its run is not taken back, it stays with its
	 * pair as the tool left it (Beh-A A2); (6) the new page whose pair was
	 * discarded since goes into the trash in the preview as the way back
	 * lays it there (Beh-A A1); (7) behind a newer chain of the person
	 * without a run, the block of this chain keeps its Take all back (Beh-A
	 * A4); (8) a first run refused before its way back began (the lock of a
	 * fetching) ends the way back of all without one, and the same form
	 * begins it anew in (1) (Beh-B B1); (9) the new image of the new post
	 * written again by a later run counts once as later, though its run
	 * made it and set its parent in two steps (Beh-C M3); (10) not written
	 * again, that image counts once, as a new image that stays, never as
	 * going back whole as well (free#195 P2-2); (11) behind five newer
	 * chains of the person, the page computes what Take all back takes for
	 * the five newest only; this sixth one keeps its form without numbers,
	 * to the same handler with the nonce bound to its print and an empty
	 * print of its way back; its click takes nothing back and keeps no way
	 * back, and then the page shows its numbers and the form with their
	 * print. Each run plans every write step it did (measure (e) old).
	 * Sonst: red at e7d8f8ad (no «Take all back»); with will alone in
	 * back_of() (2) counts whole; with base_live in as_written() (6) counts
	 * the page changed and not in the trash; with the state back alone in
	 * back_said() the run of the new post counts whole beside its rest;
	 * without the comparison of the print the form of (3) writes; at
	 * 9e5bb7eb (5) takes the run of the page back and makes its pair
	 * unclear, (1) says «2 new images stay» and (7) shows no form; at
	 * 4785d1e2 (1) meets the ended way back of (8) and gives its sentence;
	 * at e61fb145 (9) counts the image twice; at 7be08530 (10) counts the
	 * image whole beside its rest and (11) computes all six.
	 */
	public function testTakeAllBackTakesEachRunOfTheChainBackTheYoungestFirst(): void {
		$replaced = array( 'eins', 'zwei', 'drei' );
		list( $here, $b ) = self::fetched_twice(
			$replaced,
			array(),
			static fn(): array => array( 'neu' => self::on_b( self::args( 'page', 'neu', '<!-- wp:paragraph --><p>Neu.</p><!-- /wp:paragraph -->' ) ) ) + self::herbstfest()
		);
		$before = array();
		foreach ( $replaced as $name ) {
			$before[ $name ] = self::as_it_is( $here[ $name ] );
		}
		$view = AB_MCP_Transfer::view();
		$all  = $view['entrance']['all'];
		$ns   = array();
		foreach ( $replaced as $name ) {
			$ns[ self::n_of( $view['entrance'], $name ) ] = $name;
		}

		// The chain to its end; after the first page changed only on staging
		// is done, a run of the tool on that page ($x), changed again on staging.
		$x       = null;
		$foreign = 0;
		$end     = null;
		for ( $i = 0; $i < 60 && null === $end; $i++ ) {
			$said = self::click( $all );
			self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_code() . ': ' . $said->get_error_message() : '' );
			$end = 1 === preg_match( '/^\d+ of \d+ changes are on the live site\.$/', $said ) ? $said : null;
			foreach ( null === $x ? self::chains()[0]['goes'] : array() as $piece ) {
				$x = null === $x && 'done' === $piece['is'] && isset( $ns[ (int) $piece['n'] ] ) ? $ns[ (int) $piece['n'] ] : $x;
			}
			if ( null !== $x && 0 === $foreign ) {
				self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => (int) $b[ $x ], 'post_content' => 'Auf Staging erneut: ' . $x . '.' ) ) ) );
				$foreign = (int) self::begun( self::planned( array( 'post:' . $x ) )['args'] )['run_id'];
				self::assertSame( 'closed_done', self::finish( $foreign )['state'] );
			}
		}
		self::assertSame( '6 of 6 changes are on the live site.', $end );
		$runs = array_values( array_filter( array_map( static fn( array $piece ): int => (int) ( $piece['run'] ?? 0 ), self::chains()[0]['goes'] ) ) );
		self::assertCount( 5, $runs );
		self::assertNotContains( $foreign, $runs );
		self::assertSame( 'Auf Staging erneut: ' . $x . '.', get_post( $here[ $x ] )->post_content );
		list( $z, $y ) = array_values( array_diff( $replaced, array( $x ) ) );
		self::assertFalse( get_term_by( 'name', 'Neuigkeiten', 'category' ), 'N1: Free leaves the new category out.' );
		$youngest = $runs;
		rsort( $youngest );

		// Measure (e) old: the way back of each run plans every write step it did.
		foreach ( $runs as $run ) {
			$plan = AB_MCP_Sync_Revert::plan_for_person( array( 'run_id' => $run ) );
			self::assertIsArray( $plan, is_wp_error( $plan ) ? $plan->get_error_message() : '' );
			self::assertSame( self::written( $run ), count( $plan['items'] ), 'Run ' . $run );
		}

		// The run of the chain on a page, by its name.
		$run_of = static function ( string $name ) use ( $view ): int {
			$goes = self::chains()[0]['goes'];
			return (int) $goes[ array_search( self::n_of( $view['entrance'], $name ), array_column( $goes, 'n' ), true ) ]['run'];
		};
		$xrun = $run_of( $x );
		$back = array_values( array_diff( $youngest, array( $xrun ) ) );

		// (6) The pair of the new page discarded since (wp_site_pairs discard):
		// the way back still lays the page into the trash, so the preview does.
		$neu  = get_page_by_path( 'neu', OBJECT, 'page' );
		$pair = \AB_MCP_Sync_Pairs::find_live( (string) \AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $neu->ID );
		self::assertIsArray( $pair );
		self::assertTrue( \AB_MCP_Sync_Pairs::discard( (int) $pair['id'], \AB_MCP_Sync_Pairs::snapshot_hash( \AB_MCP_Sync_Pairs::snapshot( (int) $pair['id'] ) ) ) );
		self::assertSame( 2, self::back_now()['trash'], '(6) the new page without its pair goes into the trash.' );

		// (4) The backups of the first run no longer kept: not part of it, counted.
		global $wpdb;
		$table = AB_MCP_Sync_Schema::table( 'runs' );
		$first = min( $runs );
		$until = (int) AB_MCP_Sync_Run::get( $first )['keep_until'];
		$wpdb->update( $table, array( 'keep_until' => time() - 60 ), array( 'run_id' => $first ) ); // phpcs:ignore WordPress.DB
		$gone = self::back_now();
		$said = self::text( AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() ) );
		$wpdb->update( $table, array( 'keep_until' => $until ), array( 'run_id' => $first ) ); // phpcs:ignore WordPress.DB
		self::assertSame( array_values( array_diff( $back, array( $first ) ) ), array_column( $gone['runs'], 'run' ), '(4)' );
		self::assertSame( 1, $gone['gone'], '(4)' );
		self::assertStringContainsString( '1 can no longer be undone, because its backup is gone.', $said, '(4)' );

		// (5) The page the tool wrote since: not part of it, its run not either.
		$shown = self::back_now();
		self::assertSame( $back, array_column( $shown['runs'], 'run' ), '(5)' );
		self::assertSame(
			array( 'whole' => 4, 'trash' => 2, 'changed' => 0, 'rest' => 1, 'later' => 1, 'gone' => 0, 'already' => 0, 'unread' => 0, 'open' => 0 ),
			self::counts( $shown ),
			'(5) the page of the tool run counts as later; (10) the new image once, as a rest.'
		);

		// (9) The new image of the new post written again by a later run
		// (Beh-C M3): its steps of creation and of its parent, one object,
		// count once as later. The run that wrote it again is younger than
		// every run of the chain: only such a run is later (later_of(), A
		// after Codex on 107682e2; $foreign ran before the post).
		$image = \AB_MCP_Sync_Pairs::find_live( (string) \AB_MCP_Sync_Anchor::active()['source_id'], 'attachment', (string) self::attachment_a( '2026/10/herbst.jpg' ) );
		self::assertIsArray( $image );
		$pairs = AB_MCP_Sync_Schema::table( 'pairs' );
		$wpdb->update( $pairs, array( 'last_run' => max( $runs ) + 1 ), array( 'id' => (int) $image['id'] ) ); // phpcs:ignore WordPress.DB
		$again = self::back_now();
		$wpdb->update( $pairs, array( 'last_run' => $image['last_run'] ), array( 'id' => (int) $image['id'] ) ); // phpcs:ignore WordPress.DB
		self::assertSame( 2, $again['later'], '(9) ' . wp_json_encode( self::counts( $again ) ) );
		self::assertSame( self::counts( $shown ), self::counts( self::back_now() ), '(9) as before.' );

		// (7) A newer chain of the person without a run in front of this one:
		// the page keeps the form of Take all back of this one.
		$kept  = get_option( AB_MCP_Transfer_All::OPTION );
		$newer = array_replace(
			$kept[0],
			array(
				'print' => hash( 'sha256', 'newer' ),
				'begun' => time(),
				'moved' => time() - AB_MCP_Transfer_All::FRESH,
				'goes'  => array(
					array(
						'n'    => 1,
						'run'  => 0,
						'is'   => 'waits',
						'code' => 'ab_mcp_sync_push_packages',
						'said' => 'Waits.',
					),
				),
			)
		);
		update_option( AB_MCP_Transfer_All::OPTION, array_merge( array( $newer ), $kept ), false );
		$html = AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() );
		update_option( AB_MCP_Transfer_All::OPTION, $kept, false );
		self::assertStringContainsString( '<input type="hidden" name="action" value="ab_mcp_transfer_all_back"><input type="hidden" name="state" value="' . $all['print'] . '"><input type="hidden" name="back" value="' . $shown['print'] . '">', $html, '(7) ' . self::text( $html ) );
		self::assertStringContainsString( 'Put live on ', self::text( $html ), '(7)' );

		// (11) Five newer chains of the person with the runs of this one in
		// front of it: what Take all back takes, for the five newest only.
		$newer = array();
		for ( $k = 5; $k > 0; $k-- ) {
			$newer[] = array_replace( $kept[0], array( 'print' => hash( 'sha256', 'newer ' . $k ) ) );
		}
		update_option( AB_MCP_Transfer_All::OPTION, array_merge( $newer, $kept ), false );
		$six   = AB_MCP_Transfer::view()['chain'];
		$six   = array_merge( array( $six ), $six['older'] );
		$sixth = end( $six );
		$html  = AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() );
		$form  = '<input type="hidden" name="action" value="ab_mcp_transfer_all_back"><input type="hidden" name="state" value="' . $all['print'] . '"><input type="hidden" name="back" value="">';
		$nonce = wp_create_nonce( 'ab_mcp_transfer_all_back_' . $all['print'] . '_' );
		self::assertCount( 6, $six, '(11)' );
		self::assertSame( array( true, true, true, true, true, false ), array_map( static fn( array $one ): bool => is_array( $one['back']['preview'] ), $six ), '(11) the five newest only.' );
		self::assertSame( $all['print'], $sixth['print'], '(11)' );
		self::assertStringContainsString( $form, $html, '(11) its form without numbers: ' . self::text( $html ) );
		self::assertStringContainsString( 'value="' . $nonce . '"', $html, '(11) the nonce bound to its print and an empty print of its way back.' );
		$steps = self::steps();
		$count = self::runs();
		$sent  = self::took_all(
			array(
				'action'   => 'ab_mcp_transfer_all_back',
				'state'    => $all['print'],
				'back'     => '',
				'_wpnonce' => $nonce,
			),
			'POST',
			'handle_transfer_all_back'
		);
		self::assertSame( 'redirect', $sent[0], '(11) the same handler: ' . implode( ':', $sent ) );
		self::assertSame( array( $count, $steps ), array( self::runs(), self::steps() ), '(11) nothing written.' );
		self::assertArrayNotHasKey( 'back', self::chains()[5], '(11) no way back kept.' );
		$html = AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() );
		$six  = AB_MCP_Transfer::view()['chain']['older'];
		update_option( AB_MCP_Transfer_All::OPTION, $kept, false );
		self::assertStringContainsString( 'Nothing was taken back yet: the page now shows what Undo all of that takeover takes. Check it, then click Undo all there.', self::text( $html ), '(11)' );
		self::assertSame( self::counts( $shown ), self::counts( (array) end( $six )['back']['preview'] ), '(11) its numbers after the click.' );
		self::assertStringContainsString( '<input type="hidden" name="state" value="' . $all['print'] . '"><input type="hidden" name="back" value="' . $shown['print'] . '">', $html, '(11) and the form with their print.' );

		// (3) A page and the new post changed on the live site after the
		// preview; the form of before.
		$fest = get_page_by_path( 'herbstfest', OBJECT, 'post' );
		wp_update_post( wp_slash( array( 'ID' => $here[ $y ], 'post_content' => 'Live geändert.' ) ) );
		wp_update_post( wp_slash( array( 'ID' => $fest->ID, 'post_content' => 'Live geändert.' ) ) );
		$steps = self::steps();
		$count = self::runs();
		$old   = AB_MCP_Transfer_All::back( (string) $all['print'], (string) $shown['print'], true );
		self::assertInstanceOf( \WP_Error::class, $old, '(3)' );
		self::assertSame( 'ab_mcp_transfer_all_back_changed', $old->get_error_code() );
		self::assertSame( array( $count, $steps ), array( self::runs(), self::steps() ), '(3) nothing written.' );
		self::assertArrayNotHasKey( 'back', self::chains()[0], '(3) no way back kept.' );

		// (2) The preview now counts both as changed.
		$now = self::back_now();
		self::assertSame(
			array( 'whole' => 2, 'trash' => 1, 'changed' => 2, 'rest' => 1, 'later' => 1, 'gone' => 0, 'already' => 0, 'unread' => 0, 'open' => 0 ),
			self::counts( $now ),
			'(2)'
		);
		$text = self::text( AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() ) );
		self::assertStringContainsString( 'Undo all puts 2 changes back as they were before.', $text );
		self::assertStringContainsString( '2 were changed on the live site since then. What was changed there stays.', $text );
		self::assertStringContainsString( '1 new image stays on the live site. Before you delete it under Media, check whether you still need it.', $text );
		self::assertStringContainsString( '1 went live again later and stays as it is. To undo it, open Details in its later row under “What went live so far”.', $text, '(5)' );

		// (8) The first run meets the lock of a fetching before its way back
		// begins (Beh-B B1): the way back of all ends without one; with the
		// lock gone the same form begins anew in (1).
		$fetching = \AB_MCP_Sync_Order::lock( AB_MCP_Sync_Pickup::OPTION_LOCK, AB_MCP_Sync_Pickup::LOCK_TTL );
		self::assertNotNull( $fetching );
		try {
			$held = AB_MCP_Transfer_All::back( (string) $all['print'], (string) $now['print'], true );
		} finally {
			\AB_MCP_Sync_Order::unlock( AB_MCP_Sync_Pickup::OPTION_LOCK, $fetching );
		}
		self::assertInstanceOf( \WP_Error::class, $held, '(8) ' . ( is_string( $held ) ? $held : '' ) );
		self::assertSame( $held->get_error_message(), self::chains()[0]['back']['held'], '(8)' );
		self::assertSame( array(), array_filter( array_map( static fn( int $run ): array => (array) AB_MCP_Sync_Run::reverts_of( $run ), $youngest ) ), '(8) no way back began.' );

		// (1) One run a request, the youngest first, to the end.
		$x_now   = self::as_it_is( $here[ $x ] );
		$answers = array();
		for ( $i = 0; $i < 4; $i++ ) {
			$said      = AB_MCP_Transfer_All::back( (string) $all['print'], (string) $now['print'], true );
			$answers[] = is_wp_error( $said ) ? $said->get_error_message() : $said;
			self::assertSame( array_slice( $back, 0, $i + 1 ), array_keys( array_filter( array_combine( $youngest, array_map( static fn( int $run ): int => count( (array) AB_MCP_Sync_Run::reverts_of( $run ) ), $youngest ) ) ) ), 'One run a request, the youngest first.' );
		}
		self::assertSame( array( 'Undoing… 1 of 4', 'Undoing… 2 of 4', 'Undoing… 3 of 4', 'Undone completely: 2 of 4.' ), $answers );
		$entry = self::chains()[0]['back'];
		self::assertSame( '', $entry['held'] );
		foreach ( $back as $run ) {
			$ways = (array) AB_MCP_Sync_Run::reverts_of( $run );
			self::assertCount( 1, $ways, 'One way back of run ' . $run );
			self::assertContains( $ways[0]['state'], AB_MCP_Sync_Schema::CLOSED );
		}
		self::assertSame( array(), AB_MCP_Sync_Run::reverts_of( $foreign ), 'The run of the tool stays.' );
		self::assertSame( 'done', AB_MCP_Transfer::result( AB_MCP_Sync_Run::get( $foreign ) + array( 'kept' => true ) )['state'] );
		self::assertSame( $before[ $z ], self::as_it_is( $here[ $z ] ), '(1) back as before the click.' );
		self::assertSame( array( 'Neu' ), wp_list_pluck( get_posts( array( 'post_type' => array( 'post', 'page' ), 'post_status' => 'trash' ) ), 'post_title' ), '(1) and (6)' );
		self::assertSame( 'publish', get_post( $fest->ID )->post_status, '(1) the new post changed since stays.' );
		self::assertSame( 'inherit', get_post( self::attachment_a( '2026/10/herbst.jpg' ) )->post_status, 'The new image stays.' );
		self::assertFalse( get_term_by( 'name', 'Neuigkeiten', 'category' ) );
		$text = self::text( AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() ) );
		self::assertStringContainsString( 'Undone completely: 2 of 4. 1 could only be undone in part: what was changed on the live site since then stays as it is now. 1 new image stays on the live site. Before you delete it under Media, check whether you still need it. 1 new page or post stays on the live site. Before you delete it, check whether you still need it.', $text );
		self::assertStringNotContainsString( 'new images stay', $text, '(1) the new post is no image.' );
		self::assertStringNotContainsString( 'It stopped there', $text );

		// (5): the page of the tool run, its run and its pair as the tool left them.
		$by = array_column( $entry['runs'], 'is', 'run' );
		self::assertArrayNotHasKey( $xrun, $by, '(5)' );
		self::assertSame( array(), AB_MCP_Sync_Run::reverts_of( $xrun ), '(5) its run is not taken back.' );
		self::assertSame( $x_now, self::as_it_is( $here[ $x ] ), '(5) the page, its live hash and its pair stay.' );
		self::assertSame( 'Auf Staging erneut: ' . $x . '.', get_post( $here[ $x ] )->post_content );
		self::assertSame( $foreign, (int) \AB_MCP_Sync_Pairs::find_live( (string) \AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $here[ $x ] )['last_run'], '(5)' );

		// (2): conditional, it stays as it is now, and the chain went on.
		self::assertSame( 'findings', $by[ $run_of( $y ) ], $y );
		self::assertSame( 'partly', AB_MCP_Transfer::result( AB_MCP_Sync_Run::get( $run_of( $y ) ) + array( 'kept' => true ) )['state'], $y );
		self::assertSame( 'Live geändert.', get_post( $here[ $y ] )->post_content, $y );
	}

	/**
	 * «Take all back» of a run whose way back takes more than one request.
	 * Prüft, with a new post and its new image and a request whose time
	 * carries one step (25 seconds each): the way back of all stays open
	 * after a request that got on, with no sentence of a stop; the stand of
	 * its mark holds the time of that request, so it moves and the page goes
	 * on by itself (admin.js ends after five equal stands); at its end the
	 * post lies in the trash, with one way back.
	 * Sonst: red at 4a30f340 with the time of a request (carries_step()): it
	 * says «Take all back stopped» after the first request.
	 */
	public function testTakeAllBackGoesOnWhereARequestEndedBeforeTheWayBackOfARun(): void {
		self::pair();
		self::paired( self::staged() );
		$image = self::upload_b( 'fest.jpg', 'image/jpeg', self::jpeg( 800, 600, array( 200, 120, 40 ) ), array( 'post_title' => 'Fest' ), 'Ein Fest' );
		self::on_b( self::args( 'post', 'erster', '<!-- wp:paragraph --><p>Erster.</p><!-- /wp:paragraph -->', array( 'meta_input' => array( '_thumbnail_id' => $image ) ) ) );
		self::as_person( static fn(): array => self::planned( array( 'post:erster', 'attachment:2026/10/fest.jpg' ) ) );
		$all = self::all_now();
		self::to_the_end( $all );
		self::assertSame( 1, self::runs() );
		$run                        = (int) self::last_run()['run_id'];
		$print                      = (string) self::back_now()['print'];
		$at                         = 1000.0;
		\AB_MCP_Sync_Engine::$clock = static function () use ( &$at ): float {
			return $at;
		};
		$slow = static function ( $sql ) use ( &$at ) {
			$at += str_starts_with( (string) $sql, 'UPDATE `' . AB_MCP_Sync_Schema::table( 'steps' ) . '`' ) && str_contains( (string) $sql, "'done'" ) ? 25 : 0;
			return $sql;
		};
		add_filter( 'query', $slow );
		$stands = array();
		$said   = array();
		try {
			for ( $i = 0; $i < 10; $i++ ) {
				$one    = AB_MCP_Transfer_All::back( (string) $all['print'], $print, true );
				$said[] = is_wp_error( $one ) ? $one->get_error_message() : $one;
				$back   = self::chains()[0]['back'];
				self::assertSame( '', $back['held'], implode( ' | ', $said ) );
				if ( 1 !== preg_match( '/ data-ab-auto="(back[^"]+)"/', AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() ), $stand ) ) {
					break;
				}
				self::assertStringEndsWith( ':0:' . $back['moved'], $stand[1] );
				$stands[] = $stand[1];
			}
		} finally {
			remove_filter( 'query', $slow );
		}
		self::assertGreaterThan( 0, count( $stands ), implode( ' | ', $said ) );
		self::assertSame( array_fill( 0, count( $stands ), 'Undoing… 0 of 1' ), array_slice( $said, 0, -1 ) );
		self::assertCount( 1, (array) AB_MCP_Sync_Run::reverts_of( $run ) );
		self::assertNull( get_page_by_path( 'erster', OBJECT, 'post' ) );
		self::assertStringNotContainsString( 'It stopped there', self::text( AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() ) ) );
	}

	/* ------------------------------- one piece stays, the rest goes on */

	/** The general sentence of a piece that stays behind. */
	private const STAYS = 'This page does not go live with the click, because it contains something a click does not take over. The other changes are not affected. Please add or change this page directly on the live site.';

	/** The row of the page $slug under «Takeover» now, its text with that of its buttons. */
	private static function row_now( string $slug ): string {
		$view = AB_MCP_Transfer::view();
		self::assertSame( 1, preg_match( '/data-entry="' . self::n_of( $view['entrance'], $slug ) . '">(.*?)<\/li>/s', AB_MCP_Transfer_View::html( $view ), $row ) );
		return self::text( $row[1] );
	}

	/**
	 * A fetched report with two new pages on staging, the first of the chain
	 * with a page template the live site does not have (a rule the check
	 * before the first write finds) and $content: the choice and the names,
	 * the locked one first.
	 *
	 * @return array{0:array,1:string,2:string}
	 */
	private static function a_locked_page_first( string $content = 'Neu.' ): array {
		$ids = array();
		foreach ( array( 'neu1', 'neu2' ) as $name ) {
			$ids[ $name ] = self::on_b( self::args( 'page', $name, 'Neu.' ) );
		}
		foreach ( array( array( 'neu1', 'neu2' ), array( 'neu2', 'neu1' ) ) as list( $locked, $plain ) ) {
			self::b(
				array(
					array( 'op' => 'update_post', 'args' => array( 'ID' => $ids[ $locked ], 'post_content' => $content ) ),
					array( 'op' => 'update_meta', 'post' => $ids[ $locked ], 'key' => '_wp_page_template', 'value' => 'eigene' ),
					array( 'op' => 'update_post', 'args' => array( 'ID' => $ids[ $plain ], 'post_content' => 'Neu.' ) ),
					array( 'op' => 'update_meta', 'post' => $ids[ $plain ], 'key' => '_wp_page_template', 'value' => 'default' ),
				)
			);
			self::fetch();
			$all = self::all_now();
			if ( self::n_of( AB_MCP_Transfer::view()['entrance'], $locked ) === (int) $all['goes'][0]['n'] ) {
				return array( $all, $locked, $plain );
			}
		}
		self::fail( 'No order with the locked page first.' );
	}

	/**
	 * «klick-rest-geht-live», Teil 2. Prüft: a page whose template the live
	 * site does not have goes before a plain one: its run closes at the check
	 * before the first write, it waits with the lock as its reason, the plain
	 * one goes live, and what Take all back shows and takes counts the plain
	 * one alone, never the run that wrote nothing.
	 * Sonst: red at c0552d1b, the chain stops at the first page.
	 */
	public function testALockedPieceStaysAndTheRestGoesOn(): void {
		self::pair();
		AB_MCP_Transfer::load();
		list( $all, $locked, $plain ) = self::a_locked_page_first();
		self::assertSame( '1 of 2 changes are on the live site.', self::to_the_end( $all ) );
		$goes = self::chains()[0]['goes'];
		self::assertSame( array( 'waits', 'done' ), array_column( $goes, 'is' ) );
		self::assertSame( 'ab_mcp_sync_locked', $goes[0]['code'] );
		self::assertSame( 2, self::runs() );
		self::assertNull( get_page_by_path( $locked, OBJECT, 'page' ) );
		self::assertInstanceOf( \WP_Post::class, get_page_by_path( $plain, OBJECT, 'page' ) );
		self::assertSame( ucfirst( $locked ) . ' Page · new ' . self::STAYS, self::row_now( $locked ) );
		self::assertStringContainsString( '1 did not go live: ' . self::STAYS, self::text( AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() ) ) );
		$back = self::back_now();
		self::assertSame( array( 'whole' => 1, 'trash' => 1 ), array_filter( self::counts( $back ) ), (string) wp_json_encode( $back ) );
		self::assertIsString( AB_MCP_Transfer_All::back( (string) $all['print'], (string) $back['print'], true ) );
		self::assertNull( get_page_by_path( $plain, OBJECT, 'page' ) );
	}

	/**
	 * «klick-rest-geht-live», sentence 5. Prüft, with a new page and one on
	 * both sites that gets a new address on staging, each address held on the
	 * live site by an image: both stay, the note of the chain and the row of
	 * each say which address is not free and what to do, the new one that it
	 * is not on the live site yet; the message after the button of a row says
	 * the same. After a new address on staging and a fetching it goes, and
	 * neither the note nor the row says that an address free by now is not
	 * (Behebung; where that does not read, the general sentence). And a
	 * page changed on both sites whose author the live site does not have
	 * says the general sentence before any click, and has no button.
	 * Sonst: the row says to fetch again, which brings the same refusal.
	 */
	public function testAPageWhoseAddressIsNotFreeSaysWhichAndWhatToDo(): void {
		$b = self::fetched_twice( array( 'alt' ), array( 'beide' ) )[1];
		foreach ( array( 'belegt', 'besetzt' ) as $slug ) {
			$image = self::upload_a( 'bild-' . $slug . '.jpg', 'image/jpeg', self::jpeg( 60, 40, array( 9, 90, 200 ) ), array( 'post_name' => $slug ) );
		}
		$new = self::on_b( self::args( 'page', 'belegt', 'Neu.' ) );
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => (int) $b['alt'], 'post_name' => 'besetzt' ) ), array( 'op' => 'raw_post', 'post' => (int) $b['beide'], 'set' => array( 'post_author' => 987654 ) ) ) );
		self::fetch();
		self::assertStringEndsWith( ' Page ' . self::STAYS, ' ' . self::row_now( 'beide' ) );
		self::assertSame( 1, self::all_now()['waits']['locked'] );
		self::assertSame( '0 of 2 changes are on the live site.', self::to_the_end( self::all_now() ), (string) wp_json_encode( self::chains()[0]['goes'] ) );
		$way  = ' is not free there, perhaps because an image or something in the trash already has it. Please give it another address on the copy, then click Put this state live again.';
		$says = array(
			'besetzt' => '"Alt" was not changed on the live site. Its address "besetzt"' . $way,
			'belegt'  => '"Belegt" is not on the live site yet. Its address "belegt"' . $way,
		);
		self::assertSame( array( 'Alt Page · changed ' . $says['besetzt'], 'Belegt Page · new ' . $says['belegt'] ), array( self::row_now( 'besetzt' ), self::row_now( 'belegt' ) ) );
		$note = self::text( AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() ) );
		self::assertStringContainsString( '2 did not go live: ', $note );
		self::assertSame( array( 2, 2, 1 ), array( substr_count( $note, $says['besetzt'] ), substr_count( $note, $says['belegt'] ), substr_count( $note, self::STAYS ) ), 'The general one only in the row of the page changed on both.' );

		self::fetch();
		$report = AB_MCP_Transfer::view()['entrance']['report']['report_id'];
		$n      = self::n_of( AB_MCP_Transfer::view()['entrance'], 'belegt' );
		$run_id = 0;
		self::assertIsString( AB_MCP_Transfer::take_over( $report, $n, self::form( $report, $n ), true, $run_id ) );
		$view            = AB_MCP_Transfer::view( array( 'run' => $run_id ) );
		$view['outcome'] = array( 'ok' => true, 'text' => 'Closed.' );
		self::assertSame( 3, substr_count( self::text( AB_MCP_Transfer_View::html( $view ) ), $says['belegt'] ), 'The message, the note of the chain before and the row.' );

		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $new, 'post_name' => 'frei' ) ) ) );
		self::fetch();
		self::assertSame( '1 of 2 changes are on the live site.', self::to_the_end( self::all_now() ) );
		self::assertInstanceOf( \WP_Post::class, get_page_by_path( 'frei', OBJECT, 'page' ) );

		// The address of the other: whether it is free does not read, then it is.
		$page   = static fn(): string => self::text( AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() ) );
		$unread = static fn( $sql ) => false !== strpos( (string) $sql, "post_type IN ( 'page', 'attachment' )" ) ? 'SELECT ab_it_unread' : $sql;
		$quiet  = $GLOBALS['wpdb']->suppress_errors( true );
		add_filter( 'query', $unread );
		$note = $page();
		remove_filter( 'query', $unread );
		$GLOBALS['wpdb']->suppress_errors( $quiet );
		self::assertSame( array( 0, 3 ), array( substr_count( $note, $says['besetzt'] ), substr_count( $note, self::STAYS ) ) );
		self::assertSame( 2, substr_count( $page(), $says['besetzt'] ) );
		wp_delete_attachment( $image, true );
		$note = $page();
		self::assertStringNotContainsString( $says['besetzt'], $note );
		self::assertStringContainsString( '1 did not go live: AlphaBridge has to look at the copy again before this can go live. Click Put this state live above.', $note );
		self::fetch();
		self::assertSame( '1 of 1 changes are on the live site.', self::to_the_end( self::all_now() ) );
		self::assertInstanceOf( \WP_Post::class, get_page_by_path( 'besetzt', OBJECT, 'page' ) );
	}

	/** $do( the number of the run, 0 for none ) once: as the chain keeps the run of its first piece, before that run goes on; where not $begun as it keeps that the piece begins. */
	private static function at_first_run( bool $begun, callable $do ): void {
		$done = false;
		add_filter(
			'pre_update_option_' . AB_MCP_Transfer_All::OPTION,
			static function ( $value ) use ( $begun, $do, &$done ) {
				$run = (int) ( $value[0]['goes'][0]['run'] ?? 0 );
				if ( ! $done && ( $run > 0 || ( ! $begun && ! empty( $value[0]['goes'][0]['begins'] ) ) ) ) {
					$done = true;
					$do( $run );
				}
				return $value;
			}
		);
	}

	/** What is no rule of the piece alone, by cause: whether the run of the first page was made. */
	public static function stops(): array {
		return array(
			'closed by hand'                => array( 'abort', true ),
			'no means in the run'           => array( 'means', true ),
			'no means before the run'       => array( 'means', false ),
			'a package after a finding'     => array( 'package', true ),
			'one of two findings is no lock' => array( 'mixed', true ),
		);
	}

	/**
	 * «klick-rest-geht-live», Teil 2. Prüft, for each cause that is no rule
	 * of the piece alone, with the page of the missing template first: the
	 * chain stops at it as before, and the plain page behind it is not live.
	 * Sonst: the chain goes on past missing means, a package that does not
	 * read once a finding is kept, a run a person closed, or a finding that
	 * could not be read beside a lock.
	 */
	#[DataProvider( 'stops' )]
	public function testWhatIsNoRuleOfThePieceStopsTheChain( string $cause, bool $begun ): void {
		self::pair();
		AB_MCP_Transfer::load();
		$content = 'Neu.';
		if ( in_array( $cause, array( 'mixed', 'package' ), true ) ) {
			$image   = self::upload_b( 'neu.jpg', 'image/jpeg', self::jpeg( 120, 90, array( 200, 90, 9 ) ) );
			$content = self::with_image( $image, 'neu.jpg' );
		}
		list( $all, , $plain ) = self::a_locked_page_first( $content );
		$file                  = self::uploads_root( 'a' ) . '/2026/10/neu.jpg';
		$means                 = array( 'free' => 1 ) + \AB_MCP_Sync_Resources::measure();
		$do                    = static function ( int $run ) use ( $cause, $file, $means ): void {
			if ( 'abort' === $cause ) {
				self::assertNotInstanceOf( \WP_Error::class, AB_MCP_Transfer::abort( $run ) );
			} elseif ( 'means' === $cause ) {
				\AB_MCP_Sync_Resources::$probe = static fn(): array => $means;
			} else {
				wp_mkdir_p( dirname( $file ) );
				file_put_contents( $file, 'Eine andere Datei.' );
				chmod( $file, 'mixed' === $cause ? 0 : 0644 );
			}
		};
		if ( 'package' === $cause ) {
			// One object a call; once the first finding is kept, the package is no more the one of the run.
			$at                         = 1000.0;
			\AB_MCP_Sync_Engine::$clock = static function () use ( &$at ): float {
				$at += 1000;
				return $at;
			};
			$gone = static function ( $sql ) use ( &$gone ) {
				global $wpdb;
				if ( 0 === strpos( (string) $sql, 'UPDATE `' . AB_MCP_Sync_Schema::table( 'steps' ) . '`' ) && false !== strpos( (string) $sql, 'cursor' ) ) {
					remove_filter( 'query', $gone );
					$wpdb->query( 'UPDATE `' . AB_MCP_Sync_Schema::table( 'runs' ) . '` SET report_hash = REPEAT( "0", 64 )' ); // phpcs:ignore WordPress.DB
				}
				return $sql;
			};
			add_filter( 'query', $gone );
		}
		self::at_first_run( $begun, $do );
		$said = array();
		for ( $i = 0; $i < 6; $i++ ) {
			$one    = self::click( $all );
			$said[] = is_wp_error( $one ) ? $one->get_error_code() . ': ' . $one->get_error_message() : $one;
		}
		$chain = self::chains()[0];
		self::assertSame( array( $begun ? 1 : 0, null ), array( self::runs(), get_page_by_path( $plain, OBJECT, 'page' ) ), implode( "\n", $said ) );
		self::assertSame( array( $begun ? 'closed' : '', '' ), array_slice( array_column( $chain['goes'], 'is' ), 0, 2 ), (string) wp_json_encode( $chain ) );
		if ( ! $begun ) {
			self::assertNotSame( '', $chain['held'] );
			return;
		}
		self::assertSame( 'closed_aborted', self::last_run()['state'] );
		if ( in_array( $cause, array( 'mixed', 'package' ), true ) ) {
			$check = array_values( array_filter( AB_MCP_Sync_Run::steps( (int) self::last_run()['run_id'] ), static fn( array $step ): bool => 'check' === $step['op'] ) )[0]['result'];
			self::assertSame( 'mixed' === $cause ? array( null, 'post:page_template' ) : array( 'attachment:replace_file' ), array_map( static fn( array $one ) => $one['lock'] ?? null, $check['findings'] ), (string) wp_json_encode( $check ) );
		}
	}

	/**
	 * «klick-rest-geht-live», Teil 2, c. Prüft, with two pages changed only
	 * on staging: the first does not read on the live site when its takeover
	 * begins, which the plan says as «gone»; the chain stops there.
	 * Sonst: a failed reading counts as a page that is gone, and the chain
	 * goes on.
	 */
	public function testAPageThatDoesNotReadBeforeItsRunStopsTheChain(): void {
		global $wpdb;
		list( $here ) = self::fetched_twice( array( 'eins', 'zwei' ) );
		$all          = self::all_now();
		$first        = self::n_of( AB_MCP_Transfer::view()['entrance'], 'eins' ) === (int) $all['goes'][0]['n'] ? 'eins' : 'zwei';
		$quiet        = $wpdb->suppress_errors( true );
		$armed        = false;
		$hit          = 0;
		$arm          = static function ( $value ) use ( &$armed ) {
			$armed = true;
			return $value;
		};
		$break        = static function ( $sql ) use ( &$armed, &$hit, $here, $first, $wpdb ) {
			$one = $armed && 1 === preg_match( '/^SELECT .* FROM `?' . $wpdb->posts . '`? .*\b' . $here[ $first ] . '\b/s', (string) $sql );
			$hit += $one ? 1 : 0;
			return $one ? 'SELECT ab_it_unread' : $sql;
		};
		add_filter( 'pre_update_option_' . AB_MCP_Transfer_All::OPTION, $arm );
		add_filter( 'query', $break );
		try {
			$said = self::click( $all );
		} finally {
			remove_filter( 'query', $break );
			remove_filter( 'pre_update_option_' . AB_MCP_Transfer_All::OPTION, $arm );
			$wpdb->suppress_errors( $quiet );
			wp_cache_flush();
		}
		self::assertGreaterThan( 0, $hit );
		$chain = self::chains()[0];
		self::assertSame( array( '', '' ), array_column( $chain['goes'], 'is' ), (string) wp_json_encode( array( $said, $chain ) ) );
		self::assertNotSame( '', $chain['held'] );
		self::assertSame( 0, self::runs() );
	}

	/** The block of an image of B in its contents. */
	private static function with_image( int $id, string $file ): string {
		return '<!-- wp:image {"id":' . $id . '} --><figure class="wp-block-image"><img src="' . \AB_MCP_IT_Sites::url( 'b' ) . '/' . self::UPLOADS . '/2026/10/' . $file . '" alt="" class="wp-image-' . $id . '"/></figure><!-- /wp:image -->';
	}

	/**
	 * «klick-rest-geht-live», Teil 4, a. Prüft, with an image on both sites
	 * cropped on staging (a new file name) whose new file the live site holds
	 * as another one: the image stays, and so do the page that names it in
	 * its contents, without a run; the page that has it as its featured image
	 * and the plain one go live. No address of the live site names a file
	 * that is not there. The same where the page is a conflict, which stands
	 * before the image in the report.
	 * Sonst: the page goes live with an empty place for its image.
	 */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testAPageWhoseImageStaysIsNotTakenOver( bool $conflict ): void {
		self::pair();
		$jpeg  = self::jpeg( 400, 300, array( 40, 120, 200 ) );
		$image = self::upload_a( 'fest.jpg', 'image/jpeg', $jpeg, array( 'post_title' => 'Fest' ), 'Ein Fest' );
		$there = self::upload_b( 'fest.jpg', 'image/jpeg', $jpeg, array( 'post_title' => 'Fest' ), 'Ein Fest' );
		$here  = array();
		$steps = array();
		foreach ( array( 'im-text', 'als-titelbild', 'schlicht' ) as $name ) {
			$here[ $name ] = wp_insert_post( wp_slash( self::args( 'page', $name, 'Gleich.' ) ), true );
			$steps[]       = array( 'op' => 'insert_post', 'args' => self::args( 'page', $name, 'Gleich.' ), 'as' => $name );
		}
		$b = self::b( $steps );
		AB_MCP_Transfer::load();
		self::fetch();
		if ( $conflict ) {
			wp_update_post( wp_slash( array( 'ID' => $here['im-text'], 'post_content' => 'Hier anders.' ) ) );
		}
		$before = get_post( $here['im-text'] )->post_content;
		$later  = gmdate( 'Y-m-d H:i:s', time() + HOUR_IN_SECONDS );
		self::b(
			array(
				array( 'op' => 'edit_image', 'post' => $there, 'suffix' => '1700000000', 'image' => array( 'w' => 200, 'h' => 300, 'rgb' => array( 30, 30, 120 ) ) ),
				array( 'op' => 'update_post', 'args' => array( 'ID' => (int) $b['im-text'], 'post_content' => self::with_image( $there, 'fest-e1700000000.jpg' ) ) ),
				array( 'op' => 'raw_post', 'post' => (int) $b['im-text'], 'set' => array( 'post_modified_gmt' => $later, 'post_modified' => $later ) ),
				array( 'op' => 'update_post', 'args' => array( 'ID' => (int) $b['als-titelbild'], 'post_content' => 'Mit Titelbild.' ) ),
				array( 'op' => 'update_meta', 'post' => (int) $b['als-titelbild'], 'key' => '_thumbnail_id', 'value' => (string) $there ),
				array( 'op' => 'update_post', 'args' => array( 'ID' => (int) $b['schlicht'], 'post_content' => 'Schlicht neu.' ) ),
			)
		);
		self::fetch();
		$all = self::all_now();
		self::assertCount( 4, $all['goes'] );
		$other = self::uploads_root( 'a' ) . '/2026/10/fest-e1700000000.jpg';
		file_put_contents( $other, self::jpeg( 90, 90, array( 1, 2, 3 ) ) );
		self::assertSame( '2 of 4 changes are on the live site.', self::to_the_end( $all ), (string) wp_json_encode( self::chains()[0]['goes'] ) );
		$goes = array_column( self::chains()[0]['goes'], null, 'n' );
		$in   = AB_MCP_Transfer::view()['entrance'];
		$page = $goes[ self::n_of( $in, 'im-text' ) ];
		self::assertSame( array( 'waits', 0 ), array( $page['is'], (int) $page['run'] ) );
		self::assertSame( array( $before, 'Mit Titelbild.', 'Schlicht neu.' ), array_map( static fn( int $id ): string => get_post( $id )->post_content, array_values( $here ) ) );
		self::assertSame( 'fest.jpg', basename( (string) get_attached_file( $image ) ) );
		self::assertSame( 3, self::runs() );
		self::assertSame( 'Im-text Page ' . ( $conflict ? '' : '· changed ' ) . self::STAYS, self::row_now( 'im-text' ) );
		self::assertSame( array( $all['waits']['single'], 1 ), array( $in['all']['waits']['single'], $in['all']['waits']['locked'] ), 'Not among those with a button of their own.' );

		// The other file gone: after a fetching the image goes first, then the
		// conflict; the page changed only on staging with the next fetching, as
		// its plan names the image as it was before.
		unlink( $other );
		self::fetch();
		self::assertSame( $conflict ? '2 of 2 changes are on the live site.' : '1 of 2 changes are on the live site.', self::to_the_end( self::all_now() ) );
		if ( ! $conflict ) {
			self::fetch();
			self::assertSame( '1 of 1 changes are on the live site.', self::to_the_end( self::all_now() ) );
		}
		self::assertSame( 'fest-e1700000000.jpg', basename( (string) get_attached_file( $image ) ) );
		self::assertStringContainsString( home_url( '/' . self::UPLOADS . '/2026/10/fest-e1700000000.jpg' ), get_post( $here['im-text'] )->post_content );
	}
}
