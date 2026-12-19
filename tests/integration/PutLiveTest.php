<?php
/**
 * «Put this state live» (P) on two WordPress sites: site B is the staging
 * site, site A, this process, the production site with B's key confirmed;
 * a person in wp-admin of A.
 *
 * - R1, the copy wins (P+, Thomas 18.12.2026 16:39:25, «13b»): a row
 *   changed on both sites, a conflict of an active pair with its form,
 *   goes with «Take over all» with the choice of the staging version;
 *   «Take all back» of the chain returns the live version from the backup
 *   of its run; the button of the row takes it over as before. A row of
 *   an unclear pair with a form never goes along, nor counts in m.
 * - R2, one click, rounds (C, A4): «Put this state live» fetches anew and
 *   asks; without «Yes» nothing is written; after «Yes» the steps of the
 *   page take round after round, each over a fresh fetching, until all the
 *   question counted is live: 51 new pages and 21 conflicts in two rounds
 *   or more, a hierarchy of three new pages in three rounds.
 * - R3, the question binds (H2, A3): «Yes» with the print of an older
 *   report or after a run since writes nothing (sentence 18); a page of
 *   set changed on the live site after «Yes» and one without its pair in
 *   set changed there after «Yes» are not replaced, and sentence 21 names
 *   both.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_Put_Live;
use AB_MCP_Sync_Pickup;
use AB_MCP_Sync_Run;
use AB_MCP_Sync_Schema;
use AB_MCP_Transfer;
use AB_MCP_Transfer_All;
use AB_MCP_Transfer_View;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/trait-sync-media-helpers.php';
require_once __DIR__ . '/support/class-sync-pickup-test-fetcher.php';

final class PutLiveTest extends TestCase {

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

	/** The entry of the page $slug in the pieces or the rows on both sites of the entrance. */
	private static function n_of( array $in, string $slug ): int {
		foreach ( array_merge( $in['pieces'], $in['unpaired']['rows'] ?? array() ) as $row ) {
			if ( $slug === ( $row['identity']['post_name'] ?? null ) ) {
				return (int) $row['n'];
			}
		}
		self::fail( 'No row for ' . $slug );
	}

	/** The text of HTML, a space where a tag was. */
	private static function text( string $html ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( str_replace( '<', ' <', $html ) ), ENT_QUOTES, 'UTF-8' ) ) );
	}

	/** The chains of «Take over all» as the option keeps them, past its cache. */
	private static function chains(): array {
		wp_cache_delete( AB_MCP_Transfer_All::OPTION, 'options' );
		return (array) get_option( AB_MCP_Transfer_All::OPTION, array() );
	}

	/** Clicks on a form until $done says the end: the answer of the last click. */
	private static function until( callable $click, string $done ): string {
		for ( $i = 0; $i < 60; $i++ ) {
			$said = $click();
			self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_code() . ': ' . $said->get_error_message() : '' );
			if ( 1 === preg_match( $done, $said ) ) {
				return $said;
			}
		}
		self::fail( 'The chain did not end.' );
	}

	/**
	 * R1 of P (A, «13b»). Prüft, after two fetchings with two pages changed
	 * on both sites (conflicts of active pairs; the one later on staging,
	 * the other later on the live site), an unclear pair with its form and
	 * a new page: the rows of the conflicts carry conflict, the unclear one
	 * not; «Take over all» takes the new page and both conflicts with the
	 * choice of the staging version and the state of their forms, counts
	 * them as both and says so in the block, the unclear pair waits with
	 * its button (single); its chain goes to the end with one run each,
	 * also for the conflict after another run of the chain (whose shown
	 * form binds the run before it); the live site then has the versions
	 * of the copy and the unclear page as it was; «Take all back» of the
	 * chain returns both live versions from the backups and lays the new
	 * page into the trash; after a fetching the button of the row («Take
	 * over the staging version», AB_MCP_Transfer::decide()) takes a
	 * conflict over as before.
	 * Sonst: red at 4ee40c3b, a row changed on both sites never goes with
	 * «Take over all»; with the stored form alone the second conflict of
	 * the chain waits, refused as not shown.
	 */
	public function testTheCopyWinsInTakeOverAllAndTakeAllBackReturnsTheLiveVersion(): void {
		self::pair();
		$live    = array(
			'konflikt' => 'Gleich.',
			'zweiter'  => 'Gleich.',
			'kontakt'  => 'Schreiben Sie uns.',
		);
		$staging = array(
			'konflikt' => 'Gleich.',
			'zweiter'  => 'Gleich.',
			'kontakt'  => 'Rufen Sie uns an.',
		);
		$here    = array();
		$steps   = array();
		foreach ( $live as $name => $content ) {
			$here[ $name ] = wp_insert_post( wp_slash( self::args( 'page', $name, $content ) ), true );
			self::assertIsInt( $here[ $name ] );
			$steps[] = array(
				'op'   => 'insert_post',
				'args' => self::args( 'page', $name, $staging[ $name ] ),
				'as'   => $name,
			);
		}
		$b = self::b( $steps );
		AB_MCP_Transfer::load();
		self::fetch();
		foreach ( array( 'konflikt', 'zweiter' ) as $name ) {
			wp_update_post( wp_slash( array( 'ID' => $here[ $name ], 'post_content' => 'Hier anders: ' . $name . '.' ) ) );
		}
		$later = gmdate( 'Y-m-d H:i:s', time() + HOUR_IN_SECONDS );
		self::b(
			array(
				array( 'op' => 'update_post', 'args' => array( 'ID' => (int) $b['konflikt'], 'post_content' => 'Kopie: konflikt.' ) ),
				array( 'op' => 'update_post', 'args' => array( 'ID' => (int) $b['zweiter'], 'post_content' => 'Kopie: zweiter.' ) ),
				array( 'op' => 'raw_post', 'post' => (int) $b['konflikt'], 'set' => array( 'post_modified_gmt' => $later, 'post_modified' => $later ) ),
				array( 'op' => 'raw_post', 'post' => (int) $b['kontakt'], 'set' => array( 'post_modified_gmt' => $later, 'post_modified' => $later ) ),
				array( 'op' => 'insert_post', 'args' => self::args( 'page', 'neu', 'Neu.' ), 'as' => 'neu' ),
			)
		);
		global $wpdb;
		$wpdb->update( $wpdb->posts, array( 'post_modified_gmt' => $later, 'post_modified' => $later ), array( 'ID' => $here['zweiter'] ) ); // phpcs:ignore WordPress.DB
		clean_post_cache( $here['zweiter'] );
		self::fetch();

		$view = AB_MCP_Transfer::view();
		$in   = $view['entrance'];
		$all  = $in['all'];
		self::assertIsArray( $all, (string) wp_json_encode( $in ) );
		$n    = static fn( string $slug ): int => self::n_of( $in, $slug );
		$rows = array_column( $in['unpaired']['rows'], null, 'n' );
		foreach ( array( 'konflikt', 'zweiter' ) as $name ) {
			self::assertSame( 'form', $rows[ $n( $name ) ]['decide']['way'] ?? null, $name . ': ' . wp_json_encode( $rows[ $n( $name ) ] ) );
			self::assertTrue( $rows[ $n( $name ) ]['decide']['conflict'] ?? null, $name . ': a conflict of an active pair.' );
		}
		self::assertSame( 'form', $rows[ $n( 'kontakt' ) ]['decide']['way'] ?? null, 'kontakt: ' . wp_json_encode( $rows[ $n( 'kontakt' ) ] ) );
		self::assertFalse( $rows[ $n( 'kontakt' ) ]['decide']['conflict'] ?? null, 'kontakt: an unclear pair, a form but no conflict.' );

		$want = array( $n( 'neu' ), $n( 'konflikt' ), $n( 'zweiter' ) );
		sort( $want );
		$goes = array_column( $all['goes'], null, 'n' );
		$got  = array_keys( $goes );
		sort( $got );
		self::assertSame( $want, $got, 'The new page and both conflicts go; the unclear pair does not.' );
		foreach ( array( 'konflikt', 'zweiter' ) as $name ) {
			self::assertSame( 'staging', $goes[ $n( $name ) ]['choice'] ?? null, $name );
			self::assertSame( $rows[ $n( $name ) ]['decide']['form'], $goes[ $n( $name ) ]['state'], $name . ': the state of its form.' );
		}
		self::assertArrayNotHasKey( 'choice', $goes[ $n( 'neu' ) ] );
		self::assertSame( 3, $all['counts']['goes'] );
		self::assertSame( 2, $all['counts']['both'] );
		$buttons = count( array_filter( $in['unpaired']['rows'], static fn( array $row ): bool => 'form' === ( $row['decide']['way'] ?? null ) && empty( $row['decide']['conflict'] ) ) );
		self::assertGreaterThanOrEqual( 1, $buttons );
		self::assertSame( $buttons, $all['waits']['single'], 'The unclear pairs wait with their button.' );
		// Nor do they count in m of «Put this state live» («zählt nicht in M»).
		self::assertSame( 2, AB_MCP_Put_Live::counted( $in )['m'] );
		self::assertSame( array( 'post|' . (int) $b['konflikt'], 'post|' . (int) $b['zweiter'] ), array_values( array_column( $in['unpaired']['put']['set'], 'key' ) ) );
		$text = self::text( AB_MCP_Transfer_View::html( $view ) );
		self::assertStringContainsString( '2 were also changed on the live site: the staging version replaces them there.', $text );
		self::assertStringContainsString( 'Take over all 3', $text );

		$said = self::until( static fn() => AB_MCP_Transfer_All::take( (string) $all['report_id'], (string) $all['print'], true ), '/^Taken over: \d+ of \d+\.$/' );
		self::assertSame( 'Taken over: 3 of 3.', $said, (string) wp_json_encode( self::chains()[0]['goes'] ) );
		$runs = array_values( array_unique( array_filter( array_map( static fn( array $piece ): int => (int) ( $piece['run'] ?? 0 ), self::chains()[0]['goes'] ) ) ) );
		self::assertCount( 3, $runs, 'One run each.' );
		foreach ( $runs as $run ) {
			self::assertSame( 'closed_done', AB_MCP_Sync_Run::get( $run )['state'] );
		}
		self::assertSame( 'Kopie: konflikt.', get_post( $here['konflikt'] )->post_content );
		self::assertSame( 'Kopie: zweiter.', get_post( $here['zweiter'] )->post_content );
		self::assertSame( 'Schreiben Sie uns.', get_post( $here['kontakt'] )->post_content, 'The unclear pair stays as it is.' );
		$neu = get_page_by_path( 'neu', OBJECT, 'page' );
		self::assertInstanceOf( \WP_Post::class, $neu );

		// «Take all back» of the chain: the live versions from the backups.
		$preview = AB_MCP_Transfer::view()['chain']['back']['preview'] ?? null;
		self::assertIsArray( $preview );
		self::assertSame( 3, $preview['whole'], (string) wp_json_encode( $preview ) );
		$back = self::until( static fn() => AB_MCP_Transfer_All::back( (string) $all['print'], (string) $preview['print'], true ), '/^Taken back/' );
		self::assertStringStartsWith( 'Taken back whole: 3 of 3.', $back );
		self::assertSame( 'Hier anders: konflikt.', get_post( $here['konflikt'] )->post_content );
		self::assertSame( 'Hier anders: zweiter.', get_post( $here['zweiter'] )->post_content );
		self::assertSame( 'trash', get_post( $neu->ID )->post_status );

		// The button of the row, as before.
		self::fetch();
		$in  = AB_MCP_Transfer::view()['entrance'];
		$row = array_column( $in['unpaired']['rows'], null, 'n' )[ self::n_of( $in, 'konflikt' ) ];
		self::assertSame( 'form', $row['decide']['way'] ?? null, (string) wp_json_encode( $row ) );
		$run_id = 0;
		$said   = AB_MCP_Transfer::decide( (string) $in['report']['report_id'], (int) $row['n'], 'staging', (string) $row['decide']['form'], true, $run_id );
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_code() . ': ' . $said->get_error_message() : '' );
		self::assertSame( 'closed_done', AB_MCP_Sync_Run::get( $run_id )['state'] );
		self::assertSame( 'Kopie: konflikt.', get_post( $here['konflikt'] )->post_content );
	}

	/* ------------------------------------------- R2, R3: one click, rounds */

	/** The runs of A, closed ones as well. */
	private static function runs(): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM `' . AB_MCP_Sync_Schema::table( 'runs' ) . '`' ); // phpcs:ignore WordPress.DB
	}

	/** The newest click of «Put this state live», past the cache of its option. */
	private static function click_now(): array {
		wp_cache_delete( AB_MCP_Put_Live::OPTION, 'options' );
		$list = (array) get_option( AB_MCP_Put_Live::OPTION, array() );
		return (array) ( $list[0] ?? array() );
	}

	/** A step of the card as its form sends it (the nonce checked), with the fetcher of the integration sites. */
	private static function put( string $do = '', string $print = '' ) {
		return AB_MCP_Put_Live::step( $do, $print, true, new SyncPickupTestFetcher( array(), true ) );
	}

	/** «Put this state live» clicked, then the steps the page sends until the question stands: the click. */
	private static function asked(): array {
		$said = self::put();
		for ( $i = 0; $i < 120 && 'check' === ( self::click_now()['phase'] ?? null ); $i++ ) {
			$said = self::put();
		}
		self::assertSame( 'confirm', self::click_now()['phase'] ?? null, is_wp_error( $said ) ? $said->get_error_code() . ': ' . $said->get_error_message() : (string) $said );
		return self::click_now();
	}

	/** «Yes, put live» with $print, then the steps the page sends until the click ends or stops: every answer. */
	private static function put_live( string $print, ?callable $between = null ): array {
		$said = array( self::put( 'go', $print ) );
		if ( null !== $between ) {
			$between();
		}
		for ( $i = 0; $i < 600; $i++ ) {
			$e = self::click_now();
			if ( 'take' !== ( $e['phase'] ?? null ) || ! empty( $e['stop'] ) ) {
				return $said;
			}
			$said[] = self::put();
		}
		self::fail( 'The click did not end.' );
	}

	/** The card as the page draws the part of «Put this state live», its text. */
	private static function card(): string {
		return self::text( AB_MCP_Transfer_View::put_html( AB_MCP_Transfer::view() ) );
	}

	/**
	 * $both and $only pages the same on both sites at a first fetching, then
	 * $both changed on both (conflicts of active pairs, later on staging)
	 * and $only on staging only, and what $new makes on staging: the ids of
	 * A and of B by name.
	 *
	 * @return array{0:array<string,int>,1:array<string,int>}
	 */
	private static function both_changed( array $both, ?callable $new = null, array $only = array() ): array {
		self::pair();
		$here  = array();
		$steps = array();
		foreach ( array_merge( $both, $only ) as $name ) {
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
			wp_update_post( wp_slash( array( 'ID' => $here[ $name ], 'post_content' => 'Hier anders: ' . $name . '.' ) ) );
		}
		$later = gmdate( 'Y-m-d H:i:s', time() + HOUR_IN_SECONDS );
		$steps = array();
		foreach ( $both as $name ) {
			$steps[] = array( 'op' => 'update_post', 'args' => array( 'ID' => (int) $b[ $name ], 'post_content' => 'Kopie: ' . $name . '.' ) );
			$steps[] = array( 'op' => 'raw_post', 'post' => (int) $b[ $name ], 'set' => array( 'post_modified_gmt' => $later, 'post_modified' => $later ) );
		}
		foreach ( $only as $name ) {
			$steps[] = array( 'op' => 'update_post', 'args' => array( 'ID' => (int) $b[ $name ], 'post_content' => 'Kopie: ' . $name . '.' ) );
		}
		self::b( $steps );
		if ( null !== $new ) {
			$b += (array) $new( $b );
		}
		return array( $here, $b );
	}

	/**
	 * R2 (a) of P (C, A4). Prüft, with 51 new pages and 21 pages changed on
	 * both sites (conflicts of active pairs) on staging: the click fetches
	 * and asks with n 72 and m 21, and without «Yes» no run is made and
	 * nothing is on the live site; after «Yes» the steps of the page take
	 * all 72 live in two rounds or more, each over a report of its own
	 * (the first the one of the question, then fetched anew), the conflicts
	 * with the version of the copy; the last answer is sentence 13 and the
	 * line of the card says «(72 changes)», nothing waits.
	 * Sonst: red at bcf8a95e (no «Put this state live»); with one round 50
	 * and 20 only, the 51st page and the 21st conflict after a click of
	 * their own.
	 */
	public function testOneClickPutsAllLiveInRoundsEachFetchedAnew(): void {
		$both          = array_map( static fn( int $i ): string => sprintf( 'beide%02d', $i ), range( 1, 21 ) );
		list( $here ) = self::both_changed(
			$both,
			static function (): array {
				$steps = array();
				for ( $i = 1; $i <= 51; $i++ ) {
					$steps[] = array( 'op' => 'insert_post', 'args' => self::args( 'page', 'neu' . $i, 'Neu ' . $i . '.' ), 'as' => 'neu' . $i );
				}
				return self::b( $steps );
			}
		);
		$runs  = self::runs();
		$click = self::asked();
		self::assertSame( array( 'n' => 72, 'm' => 21 ), $click['count'] );
		self::assertCount( 21, $click['set'] );
		self::assertSame( $runs, self::runs(), 'Without «Yes» no run.' );
		self::assertNull( get_page_by_path( 'neu1', OBJECT, 'page' ), 'Without «Yes» nothing is on the live site.' );
		self::assertSame( 'Hier anders: beide01.', get_post( $here['beide01'] )->post_content );
		$text = self::card();
		self::assertStringContainsString( 'Put this state live? 72 changes from the copy become visible to your visitors. 21 of them were also changed on the live site: the copy replaces them there.', $text );

		$said  = self::put_live( (string) $click['print'] );
		$click = self::click_now();
		self::assertSame( 'done', $click['phase'], (string) wp_json_encode( array( $click['held'], $click['rounds'] ) ) );
		self::assertEmpty( $click['stop'] );
		self::assertGreaterThanOrEqual( 2, count( $click['rounds'] ) );
		$reports = array_column( $click['rounds'], 'report_id' );
		self::assertSame( $reports, array_values( array_unique( $reports ) ), 'Each round over a report of its own.' );
		self::assertSame( $click['report_id'], $reports[0], 'The first over the report of the question.' );
		for ( $i = 1; $i <= 51; $i++ ) {
			self::assertInstanceOf( \WP_Post::class, get_page_by_path( 'neu' . $i, OBJECT, 'page' ), 'neu' . $i );
		}
		foreach ( $both as $name ) {
			self::assertSame( 'Kopie: ' . $name . '.', get_post( $here[ $name ] )->post_content, $name );
		}
		self::assertSame( 'Live. Your visitors see it now.', end( $said ) );
		$text = self::card();
		self::assertMatchesRegularExpression( '/Put live \d{4}-\d{2}-\d{2} \d{2}:\d{2} \(72 changes\)/', $text );
		self::assertStringNotContainsString( 'did not go live', $text );
	}

	/**
	 * R2 (b) of P (A4). Prüft, with three new pages on staging, parent,
	 * child and grandchild, and nothing else (n 3, m 0): after «Yes» all
	 * three are live under each other in three rounds (the plan holds a
	 * child back while its parent is missing on the live site), the last
	 * answer is sentence 13, and no sentence 17.
	 * Sonst: red at bcf8a95e; with a fixed number of rounds the grandchild
	 * stays.
	 */
	public function testAHierarchyOfThreeGoesLiveInThreeRounds(): void {
		self::pair();
		AB_MCP_Transfer::load();
		self::fetch();
		$b = self::b( array( array( 'op' => 'insert_post', 'args' => self::args( 'page', 'eltern', 'Eltern.' ), 'as' => 'eltern' ) ) );
		$b += self::b( array( array( 'op' => 'insert_post', 'args' => self::args( 'page', 'kind', 'Kind.', array( 'post_parent' => (int) $b['eltern'] ) ), 'as' => 'kind' ) ) );
		self::b( array( array( 'op' => 'insert_post', 'args' => self::args( 'page', 'enkel', 'Enkel.', array( 'post_parent' => (int) $b['kind'] ) ), 'as' => 'enkel' ) ) );
		$click = self::asked();
		self::assertSame( array( 'n' => 3, 'm' => 0 ), $click['count'] );
		$said  = self::put_live( (string) $click['print'] );
		$click = self::click_now();
		self::assertSame( 'done', $click['phase'], (string) wp_json_encode( array( $click['held'], $click['rounds'] ) ) );
		self::assertCount( 3, $click['rounds'] );
		$eltern = get_page_by_path( 'eltern', OBJECT, 'page' );
		$kind   = get_page_by_path( 'eltern/kind', OBJECT, 'page' );
		$enkel  = get_page_by_path( 'eltern/kind/enkel', OBJECT, 'page' );
		self::assertInstanceOf( \WP_Post::class, $eltern );
		self::assertInstanceOf( \WP_Post::class, $kind );
		self::assertInstanceOf( \WP_Post::class, $enkel );
		self::assertSame( array( $eltern->ID, $kind->ID ), array( (int) $kind->post_parent, (int) $enkel->post_parent ) );
		self::assertSame( 'Live. Your visitors see it now.', end( $said ) );
		$text = self::card();
		self::assertStringContainsString( '(3 changes)', $text );
		self::assertStringNotContainsString( 'did not go live', $text );
	}

	/**
	 * R3 of P (H2, A3). Prüft, with 21 conflicts on staging (the 21st waits
	 * for round 2, past CHOSEN) and a page changed only on staging: «Yes»
	 * with the print of the question after another fetching, and after a
	 * run since the question, gives sentence 18 and makes no run; then,
	 * after «Yes», the 21st conflict (in set) and the page changed only on
	 * staging (its pair not in set) are changed on the live site: neither
	 * is replaced, their live versions stay, and the card names both in
	 * sentence 21; the other conflicts went live.
	 * Sonst: red at bcf8a95e; without the fingerprints the copy replaces
	 * what was changed on the live site after the question.
	 */
	public function testTheQuestionBindsWhatChangesOnTheLiveSiteAfterwardsStays(): void {
		$both         = array_map( static fn( int $i ): string => sprintf( 'konflikt%02d', $i ), range( 1, 21 ) );
		list( $here ) = self::both_changed( $both, null, array( 'extra', 'nur-kopie' ) );
		$stale        = 'Nothing was put live: the copy or the live site changed since you checked. Click Put this state live again.';

		// An older report: the question, then another fetching.
		$click = self::asked();
		self::fetch();
		$runs = self::runs();
		self::assertSame( $stale, self::put( 'go', (string) $click['print'] ) );
		self::assertSame( $runs, self::runs(), 'Nothing written with the print of an older report.' );

		// A run since the question.
		$click = self::asked();
		$in    = AB_MCP_Transfer::view()['entrance'];
		$take  = array_column( $in['pieces'], null, 'n' )[ self::n_of( $in, 'extra' ) ];
		self::assertIsString( $take['form'] ?? null, (string) wp_json_encode( $take ) );
		$run_id = 0;
		self::assertIsString( AB_MCP_Transfer::take_over( (string) $in['report']['report_id'], (int) $take['n'], (string) $take['form'], true, $run_id ) );
		self::assertSame( 'closed_done', AB_MCP_Sync_Run::get( $run_id )['state'] );
		$runs = self::runs();
		self::assertSame( $stale, self::put( 'go', (string) $click['print'] ) );
		self::assertSame( $runs, self::runs(), 'Nothing written after a run since the question.' );

		// The 21st conflict waits for round 2: its slug.
		$click = self::asked();
		self::assertSame( 21, $click['count']['m'] );
		$in    = AB_MCP_Transfer::view()['entrance'];
		$later = null;
		foreach ( $in['unpaired']['rows'] as $row ) {
			$name  = (string) ( $row['identity']['post_name'] ?? '' );
			$later = null === $later && ! empty( $row['decide']['later'] ) && in_array( $name, $both, true ) ? $name : $later;
		}
		self::assertIsString( $later, (string) wp_json_encode( $in['unpaired']['rows'] ) );
		$changed = static function () use ( $here, $later ): void {
			foreach ( array( $later, 'nur-kopie' ) as $name ) {
				self::assertNotSame( 'Kopie: ' . $name . '.', get_post( $here[ $name ] )->post_content, $name . ' not yet written.' );
				wp_update_post( wp_slash( array( 'ID' => $here[ $name ], 'post_content' => 'Nach dem Ja: ' . $name . '.' ) ) );
			}
		};
		self::put_live( (string) $click['print'], $changed );
		$click = self::click_now();
		self::assertSame( 'done', $click['phase'], (string) wp_json_encode( array( $click['held'], $click['rounds'] ) ) );
		foreach ( array( $later, 'nur-kopie' ) as $name ) {
			self::assertSame( 'Nach dem Ja: ' . $name . '.', get_post( $here[ $name ] )->post_content, $name . ': its live version stays.' );
		}
		foreach ( array_diff( $both, array( $later ) ) as $name ) {
			self::assertSame( 'Kopie: ' . $name . '.', get_post( $here[ $name ] )->post_content, $name );
		}
		$text = self::card();
		self::assertStringContainsString( 'These were changed on the live site after you confirmed, so the copy did not replace them:', $text );
		self::assertStringContainsString( ucfirst( $later ), $text );
		self::assertStringContainsString( 'Nur-kopie', $text );
		self::assertStringNotContainsString( 'did not go live', $text );
	}
}
