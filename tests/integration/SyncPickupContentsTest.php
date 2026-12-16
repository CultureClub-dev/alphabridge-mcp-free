<?php
/**
 * The pickup of the contents (T5, part P3): the same click «Fetch the state
 * from staging» that brings the report brings the contents of the pieces of
 * its first page (AB_MCP_Transfer::piece_refs(): each piece that goes and
 * what goes with it, orders of objects, then of media), so the form of a
 * piece is there without a helper that brings report or packages. The
 * order goes to B through SyncPickupTestFetcher (B's route of the orders in
 * a process of B, which asks A back over HTTP).
 *
 * T5-7 (normal case up to the click): the post with a new image and its
 * category; with a writer of terms (as 1E-R2) the category goes with the
 * post into the package and the plan of its form; without it the click
 * takes post and image over.
 * T5-8 (again, outdated, expired): a second fetch the same day goes; while
 * it runs, the entrance names it, and the packages of the earlier fetch
 * say fetch again; content changed on B since the fetch is found here and
 * says fetch again; a fetch address that does not answer is ordered anew
 * once, in the same click.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_Staging_Gate;
use AB_MCP_Sync_Pickup;
use AB_MCP_Sync_Push;
use AB_MCP_Sync_Run;
use AB_MCP_Sync_Writers;
use AB_MCP_Transfer;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

require_once __DIR__ . '/support/class-sync-pickup-test-fetcher.php';

/** A writer of terms in the place of the one of Pro (as SyncSinglePieceTestTermWriter): the plan names its steps, it writes nothing. */
final class SyncPickupContentsTestTermWriter {
}

final class SyncPickupContentsTest extends TestCase {
	use SyncMediaHelpers;

	protected function tearDown(): void {
		AB_MCP_Sync_Pickup::$clock = null;
		AB_MCP_Sync_Pickup::cancel();
		parent::tearDown();
	}

	/** Continue fetching until the pickup is done: what the page said last. */
	private static function until_done( object $fetcher, $said ) {
		$clicks = 0;
		while ( is_string( $said ) && 'done' !== ( AB_MCP_Sync_Pickup::state()['stage'] ?? null ) && $clicks < 60 ) {
			$said = AB_MCP_Sync_Pickup::go_on( $fetcher );
			++$clicks;
		}
		$orders = $fetcher instanceof SyncPickupTestFetcher ? $fetcher->orders : array();
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_code() . ': ' . $said->get_error_message() . ' ' . wp_json_encode( $orders ) : '' );
		self::assertSame( 'done', AB_MCP_Sync_Pickup::state()['stage'] );
		return $said;
	}

	/** What the entrance of the person reads on the page. */
	private static function entrance(): array {
		$entrance = AB_MCP_Transfer::view()['entrance'] ?? null;
		self::assertIsArray( $entrance, 'The page reads the entrance of the person.' );
		return $entrance;
	}

	/** The piece of the post $slug the entrance names. */
	private static function piece_named( array $entrance, string $slug ): array {
		foreach ( $entrance['pieces'] as $piece ) {
			if ( 'post' === $piece['kind'] && $slug === ( $piece['identity']['post_name'] ?? null ) ) {
				return $piece;
			}
		}
		self::fail( "No piece post:$slug: " . wp_json_encode( $entrance ) );
	}

	/** The purposes B made packages for, in the order of the orders. */
	private static function purposes( SyncPickupTestFetcher $fetcher ): array {
		return array_map( static fn( array $o ): string => (string) ( $o['data']['purpose'] ?? $o['data']['refused'] ?? $o['status'] ), $fetcher->orders );
	}

	/* ------------------------------------------------------------ T5-7 */

	/**
	 * T5-7. Prüft: after the one click and Continue, the piece of the post
	 * with its new image has its form; with a writer of terms the category
	 * goes with it (the package of objects and the plan of the form hold
	 * it); without it the click takes the post and its image over, the run
	 * closed done. Sonst: the page names pieces it cannot take over (no
	 * packages: ab_mcp_sync_push_packages) and 4b is not kept.
	 */
	public function testOneClickBringsTheContentsOfThePiecesAndTheirFormTakesThePostWithItsImageOver(): void {
		self::pair();
		$b = self::herbstfest();
		AB_MCP_Transfer::load();

		// With a writer of terms: the category goes with the post.
		$writers = new ReflectionProperty( AB_MCP_Sync_Writers::class, 'writers' );
		$kept    = $writers->getValue();
		try {
			self::assertTrue( AB_MCP_Sync_Writers::register( 'term', AB_MCP_Sync_Writers::WHOLE, SyncPickupContentsTestTermWriter::class ) );
			$fetcher = new SyncPickupTestFetcher();
			self::until_done( $fetcher, AB_MCP_Sync_Pickup::begin( true, $fetcher ) );
			$entrance = self::entrance();
			self::assertNull( $entrance['packages'], (string) wp_json_encode( $entrance['packages'] ) );
			$piece = self::piece_named( $entrance, 'herbstfest' );
			self::assertContains( array( 'term', (string) $b['term'] ), array_map( static fn( array $w ): array => array( $w['kind'], $w['ref'] ), $piece['with'] ), (string) wp_json_encode( $piece ) );
			self::assertNull( $piece['refused'], (string) wp_json_encode( $piece['refused'] ) );
			self::assertMatchesRegularExpression( '/^[0-9a-f]{64}$/', (string) $piece['form'] );
			self::assertSame( array( 'inventory', 'objects', 'media' ), array_values( array_unique( self::purposes( $fetcher ) ) ), 'Inventory, then the objects, then the media.' );
			$plan  = AB_MCP_Staging_Gate::as_person( static fn() => AB_MCP_Sync_Push::plan_for_person( array( 'report_id' => $entrance['report']['report_id'], 'entry' => $piece['n'] ) ) );
			$steps = array_map( static fn( array $o ): string => $o['kind'] . ' ' . $o['op'] . ' ' . ( $o['staging_ref'] ?? '' ), (array) ( $plan['objects'] ?? array() ) );
			self::assertContains( 'term create ' . $b['term'], $steps, 'The category goes with the post: ' . implode( ', ', $steps ) );
			self::assertContains( 'post create ' . $b['post'], $steps );
			self::assertContains( 'attachment create ' . $b['image'], $steps );
		} finally {
			$writers->setValue( null, $kept );
		}

		// Without it: fetching again, the click takes post and image over.
		$fetcher = new SyncPickupTestFetcher();
		self::until_done( $fetcher, AB_MCP_Sync_Pickup::begin( true, $fetcher ) );
		$entrance = self::entrance();
		$piece    = self::piece_named( $entrance, 'herbstfest' );
		self::assertNull( $piece['refused'], (string) wp_json_encode( $piece['refused'] ) );
		$took = AB_MCP_Transfer::take_over( (string) $entrance['report']['report_id'], (int) $piece['n'], (string) $piece['form'], true );
		self::assertIsString( $took, is_wp_error( $took ) ? $took->get_error_message() : '' );
		self::assertNull( AB_MCP_Sync_Run::open_run(), $took );
		$live = get_page_by_path( 'herbstfest', OBJECT, 'post' );
		self::assertIsObject( $live, $took );
		$image = self::attachment_a( '2026/10/herbst.jpg' );
		self::assertSame( (string) $image, (string) get_post_meta( (int) $live->ID, '_thumbnail_id', true ) );
		self::assertArrayHasKey( '2026/10/herbst.jpg', self::uploads_of( 'a' ) );
		self::assertStringContainsString( 'the piece is on this site', $took );
	}
}
