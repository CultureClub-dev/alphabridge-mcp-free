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
 *   an unclear pair with a form never goes along.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_Sync_Pickup;
use AB_MCP_Sync_Run;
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
}
