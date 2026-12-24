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
 * B-2 (the screen, P1): the same, as a person does it: the page shows the
 * row of the post with its title and status from the package, its form
 * goes to the handler, and the page after it shows «Taken over» with the
 * image in the row.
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
use AB_MCP_Admin;
use AB_MCP_Transfer;
use AB_MCP_Transfer_View;
use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;

require_once __DIR__ . '/support/class-sync-pickup-test-fetcher.php';

/** A writer of terms in the place of the one of Pro (as SyncSinglePieceTestTermWriter): the plan names its steps, it writes nothing. */
final class SyncPickupContentsTestTermWriter {
}

/** A fetcher of A whose first fetch of a chunk does not answer (an expired fetch address); every other call goes on. */
final class SyncPickupContentsExpiredFetcher {

	/** @var int Fetches of a chunk that did not answer. */
	public $failed = 0;

	/** @var SyncPickupTestFetcher */
	public $inner;

	public function __construct() {
		$this->inner = new SyncPickupTestFetcher();
	}

	/** @return array|\WP_Error */
	public function get( $url, array $args = array() ) {
		if ( 0 === $this->failed && false === strpos( (string) $url, 'rest_route=/alphabridge/v1/staging-order&' ) ) {
			++$this->failed;
			return array(
				'response' => array(
					'code'    => 404,
					'message' => '',
				),
				'headers'  => array(),
				'body'     => '{"code":"rest_no_route"}',
				'cookies'  => array(),
			);
		}
		return $this->inner->get( $url, $args );
	}
}

final class SyncPickupContentsTest extends TestCase {
	use SyncMediaHelpers;

	protected function tearDown(): void {
		AB_MCP_Sync_Pickup::$clock = null;
		AB_MCP_Sync_Pickup::cancel();
		parent::tearDown();
	}

	/** One step per request: the clock jumps past the budget after each. */
	private static function step_by_step(): void {
		$t                         = 0.0;
		AB_MCP_Sync_Pickup::$clock = static function () use ( &$t ) {
			return $t += 30.0;
		};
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

	/** The page «Staging» as the person sees the section «Takeover»: its HTML and its rows by entry. */
	private static function page( array $args = array() ): array {
		$html = AB_MCP_Transfer_View::html( AB_MCP_Transfer::view( $args ) );
		$doc  = new DOMDocument();
		$doc->loadHTML( '<!doctype html><meta charset="utf-8"><body>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		$x    = new DOMXPath( $doc );
		$rows = array();
		foreach ( $x->query( '//*[@data-entry]' ) as $row ) {
			$fields = array();
			foreach ( $x->query( './/form//input', $row ) as $input ) {
				$fields[ $input->getAttribute( 'name' ) ] = $input->getAttribute( 'value' );
			}
			$rows[ (int) $row->getAttribute( 'data-entry' ) ] = array(
				'text' => trim( (string) preg_replace( '/\s+/u', ' ', $row->textContent ) ),
				'form' => $fields,
			);
		}
		return array(
			'text' => trim( (string) preg_replace( '/\s+/u', ' ', $doc->textContent ) ),
			'rows' => $rows,
		);
	}

	/** A form sent to the handler of the piece as admin-post.php does: where it sends the person (its redirect). */
	private static function sent( array $post ): string {
		$redirect = static function ( $location ) {
			throw new RuntimeException( 'redirect:' . (string) $location );
		};
		$before = $_SERVER['REQUEST_METHOD'] ?? null;
		add_filter( 'wp_redirect', $redirect );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = $post;
		$_REQUEST                  = $post;
		try {
			( new AB_MCP_Admin() )->handle_transfer_take();
		} catch ( RuntimeException $e ) {
			self::assertStringStartsWith( 'redirect:', $e->getMessage() );
			return substr( $e->getMessage(), 9 );
		} finally {
			remove_filter( 'wp_redirect', $redirect );
			$_POST    = array();
			$_REQUEST = array();
			if ( null === $before ) {
				unset( $_SERVER['REQUEST_METHOD'] );
			} else {
				$_SERVER['REQUEST_METHOD'] = $before;
			}
		}
		self::fail( 'The handler ended without a redirect.' );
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
			self::assertSame( array( 'inventory', 'env', 'objects', 'media' ), array_values( array_unique( self::purposes( $fetcher ) ) ), 'Inventory, the environment (E3 of «Pro-Klick»), then the objects, then the media.' );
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
		// B-2: the row as the person sees it, its form to the handler, the page after it.
		$before = self::page();
		$row    = $before['rows'][ (int) $piece['n'] ] ?? null;
		self::assertIsArray( $row, 'A row for the post: ' . $before['text'] );
		self::assertStringContainsString( 'Herbstfest', $row['text'], 'Its title from the package.' );
		self::assertStringContainsString( 'Published on staging', $row['text'], 'Its status from the package.' );
		self::assertSame( 'ab_mcp_transfer_take', $row['form']['action'] ?? null, (string) wp_json_encode( $row ) );
		$to = self::sent( $row['form'] );
		self::assertNull( AB_MCP_Sync_Run::open_run(), $to );
		$live = get_page_by_path( 'herbstfest', OBJECT, 'post' );
		self::assertIsObject( $live, $to );
		$image = self::attachment_a( '2026/10/herbst.jpg' );
		self::assertSame( (string) $image, (string) get_post_meta( (int) $live->ID, '_thumbnail_id', true ) );
		self::assertArrayHasKey( '2026/10/herbst.jpg', self::uploads_of( 'a' ) );
		self::assertMatchesRegularExpression( '/[?&]run=(\d+)/', $to );
		preg_match( '/[?&]run=(\d+)/', $to, $run );
		$after = self::page( array( 'run' => (int) $run[1] ) );
		$row   = $after['rows'][ (int) $piece['n'] ]['text'] ?? '';
		self::assertStringContainsString( 'Post Herbstfest taken over.', $after['text'], 'The short message above the list.' );
		self::assertStringContainsString( 'Taken over.', $row, $after['text'] );
		self::assertStringContainsString( 'herbst.jpg', $row, 'The image came along, by name.' );
		self::assertArrayNotHasKey( 'action', $after['rows'][ (int) $piece['n'] ]['form'], 'No second click.' );
		$image = array_values( array_filter( $after['rows'], static fn( array $one ): bool => 0 === strpos( $one['text'], 'Herbst Image' ) ) );
		self::assertCount( 1, $image, $after['text'] );
		self::assertStringContainsString( 'Taken over with Herbstfest.', $image[0]['text'], 'The image that came along says so in its own row.' );
	}

	/* ------------------------------------------------------------ T5-8 */

	/**
	 * T5-8. Prüft: a second fetch the same day goes; while it runs, the
	 * entrance names it with Continue fetching and the packages of the
	 * first fetch say fetch again; the post changed on B before its
	 * contents came is found here (ab_mcp_sync_objects_changed) and the
	 * piece says fetch again; a fetch address that does not answer is
	 * ordered anew once in the same click, and the form is there. Sonst:
	 * after the first fetch the way is closed for a day, or an outdated
	 * piece speaks only in the words of the tools.
	 */
	public function testFetchingAgainGoesAndOutdatedOrChangedContentsSayFetchAgain(): void {
		self::pair();
		$b = self::herbstfest();
		AB_MCP_Transfer::load();
		$fetcher = new SyncPickupTestFetcher();
		self::until_done( $fetcher, AB_MCP_Sync_Pickup::begin( true, $fetcher ) );
		self::assertNotNull( self::piece_named( self::entrance(), 'herbstfest' )['form'] );

		// A second fetch, one step per request, until its report is done.
		self::step_by_step();
		$second = new SyncPickupTestFetcher();
		$said   = AB_MCP_Sync_Pickup::begin( true, $second );
		while ( is_string( $said ) && 'objects' !== AB_MCP_Sync_Pickup::state()['stage'] ) {
			$said = AB_MCP_Sync_Pickup::go_on( $second );
		}
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_message() : '' );
		$entrance = self::entrance();
		self::assertSame( 'objects', $entrance['pickup']['stage'] ?? null, (string) wp_json_encode( $entrance['pickup'] ?? null ) );
		self::assertStringContainsString( 'Use Continue fetching', (string) $entrance['pickup']['way'] );
		self::assertSame( 'other', $entrance['packages']['state'] ?? null, 'The packages of the first fetch are for the report before.' );
		self::assertStringContainsString( 'Fetch the state from staging', (string) $entrance['packages']['way'] );

		// The post changes on B before its contents come: found here.
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $b['post'], 'post_content' => '<!-- wp:paragraph --><p>Das Fest, neu.</p><!-- /wp:paragraph -->' ) ) ) );
		self::until_done( $second, $said );
		$piece = self::piece_named( self::entrance(), 'herbstfest' );
		self::assertNull( $piece['form'] );
		self::assertSame( 'ab_mcp_sync_objects_changed', $piece['refused']['code'] ?? null, (string) wp_json_encode( $piece ) );
		self::assertStringContainsString( 'changed since it was fetched', (string) $piece['refused']['way'] );

		// Fetching again; the first fetch address does not answer: ordered
		// anew once. (B takes six orders a minute: its count starts anew.)
		AB_MCP_Sync_Pickup::$clock = null;
		self::b( array( array( 'op' => 'delete_option', 'name' => \AB_MCP_Sync_Order::OPTION_RATE ) ) );
		$expired                   = new SyncPickupContentsExpiredFetcher();
		self::until_done( $expired, AB_MCP_Sync_Pickup::begin( true, $expired ) );
		self::assertSame( 1, $expired->failed );
		self::assertSame( 'inventory', $expired->inner->orders[0]['data']['purpose'] ?? null );
		self::assertSame( 'inventory', $expired->inner->orders[1]['data']['purpose'] ?? null, 'The package is ordered anew.' );
		$entrance = self::entrance();
		self::assertSame( 'done', $entrance['pickup']['stage'] );
		self::assertNull( $entrance['pickup']['way'], 'Done: no way to name.' );
		$piece = self::piece_named( $entrance, 'herbstfest' );
		self::assertNull( $piece['refused'], (string) wp_json_encode( $piece['refused'] ) );
		self::assertMatchesRegularExpression( '/^[0-9a-f]{64}$/', (string) $piece['form'] );
	}

	/* ------------------------------------------------------- media none */

	/**
	 * Nachtrag T5 (GitHub-Codex 4945711182). Prüft: more attachments than
	 * one order of media names (21), the files of 20 no longer read on B
	 * once their objects are here: the order of which no file comes along
	 * (media_none) is noted with its reason and passed, no click orders it
	 * again, the order after it brings the file that reads, the run closes
	 * done, and its last sentence counts the 20 files that did not come
	 * along with their way. Sonst: every Continue fetching orders the same
	 * attachments again and the later ones never come.
	 */
	public function testAnOrderOfMediaOfWhichNoFileComesAlongIsPassedAndTheLaterMediaCome(): void {
		self::pair();
		$steps = array();
		for ( $i = 1; $i <= 21; $i++ ) {
			$steps[] = array(
				'op'    => 'upload',
				'name'  => sprintf( 'bild-%02d.jpg', $i ),
				'mime'  => 'image/jpeg',
				'bytes' => base64_encode( self::jpeg( 16, 16, array( 10 * $i, 90, 160 ) ) ),
				'args'  => array( 'post_title' => 'Bild ' . $i ),
				'as'    => 'id' . $i,
			);
		}
		$ids = self::b( $steps );
		AB_MCP_Transfer::load();
		self::step_by_step();
		$fetcher = new SyncPickupTestFetcher();
		$said    = AB_MCP_Sync_Pickup::begin( true, $fetcher );
		while ( is_string( $said ) && 'media' !== AB_MCP_Sync_Pickup::state()['stage'] ) {
			$said = AB_MCP_Sync_Pickup::go_on( $fetcher );
		}
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_message() : '' );

		// The files of 20 attachments no longer read on B.
		for ( $i = 1; $i <= 20; $i++ ) {
			$file = self::uploads_root( 'b' ) . sprintf( '/2026/10/bild-%02d.jpg', $i );
			self::assertFileExists( $file );
			unlink( $file );
		}
		$clicks = 0;
		while ( 'done' !== AB_MCP_Sync_Pickup::state()['stage'] && $clicks < 6 ) {
			$said = AB_MCP_Sync_Pickup::go_on( $fetcher );
			++$clicks;
		}
		$purposes = self::purposes( $fetcher );
		$told     = (string) wp_json_encode( $purposes );
		self::assertIsString( $said, ( is_wp_error( $said ) ? $said->get_error_code() : '' ) . ' ' . $told );
		self::assertSame( 'done', AB_MCP_Sync_Pickup::state()['stage'], $told );
		self::assertCount( 1, array_keys( $purposes, 'media_none', true ), 'No click orders the same attachments again: ' . $told );
		$came = array();
		foreach ( $fetcher->orders as $order ) {
			if ( 200 === (int) $order['status'] && 'media' === ( $order['data']['purpose'] ?? null ) ) {
				$came = array_merge( $came, array_map( 'strval', (array) ( $order['data']['media']['packed'] ?? array() ) ) );
			}
		}
		self::assertSame( array( (string) $ids['id21'] ), $came, 'The file that reads comes: ' . $told );
		self::assertStringContainsString( '20 files of the staging site did not come along', $said );
		self::assertStringContainsString( 'Take them over through the AI connection, or fix them on the staging site and use Fetch the state from staging again.', $said );
		$pickup = self::entrance()['pickup'];
		self::assertSame( array( AB_MCP_Sync_Pickup::said( 'media_unread' )->get_error_message() ), $pickup['notes'], 'The reason is noted.' );
		self::assertNull( $pickup['way'], 'Done: no way to name.' );
		$rows = implode( "\n", array_map( static fn( array $row ): string => $row['text'], self::page()['rows'] ) );
		for ( $i = 1; $i <= 21; $i++ ) {
			self::assertSame( $i <= 20, str_contains( $rows, sprintf( 'The file bild-%02d.jpg of this image did not come along', $i ) ), $rows );
		}
	}
}
