<?php
/**
 * The list of the pieces on the page «Staging» (Bildschirm, branch A, part
 * P1): after «Fetch the state from staging» each changed page, post and
 * image stands in a row with «Take over» or with its reason and the way,
 * and after the click the row says what arrived on the live site and what
 * stays.
 *
 * - B-1: a row that goes carries the form of the handler of the piece
 *   (ab_mcp_transfer_take with report_id, entry, state and the nonce bound
 *   to report and entry), a locked one its reason and the way, no form.
 * - B-8: a featured image whose file did not come along is not «with» the
 *   piece (the plan writes it not): the row names it as not come along.
 *
 * On two WordPress sites with the click: tests/integration/SyncPickupContentsTest.php (B-2).
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Transfer;
use AB_MCP_Transfer_Moments as Moments;
use AB_MCP_Transfer_View;
use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/class-page-cache.php';
require_once __DIR__ . '/../includes/class-preview-protection.php';
require_once __DIR__ . '/../includes/tools/class-tools-staging.php';
require_once __DIR__ . '/sync-run-stubs.php';
require_once __DIR__ . '/SyncTrustSites.php';
require_once __DIR__ . '/sync-stubs.php';

final class StagingPieceRowsTest extends TestCase {

	/** What a sentence for a person never holds: a tool, a case, an entry or run number. */
	const NOT_FOR_A_PERSON = '/\bwp_[a-z_]+|\bcase\b|\bentry \d|\brun \d|\bab_mcp_/i';

	/** AnswerWayTest::WAY, the part a sentence of the page uses. */
	const WAY = '/\b(AlphaBridge →|[Uu]se |[Aa]sk |[Cc]heck |[Cc]hoose )/';

	protected function setUp(): void {
		ab_test_reset();
		$GLOBALS['wpdb'] = new \AbTestSyncWpdb();
		ab_test_add_user( 3 );
		$GLOBALS['ab_test_current_user'] = 3;
		$GLOBALS['ab_test_can']          = static fn(): bool => true;
		Moments::$published              = null;
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
		Moments::$published = null;
	}

	/* ------------------------------------------------------------ helpers */

	private static function xpath( string $html ): DOMXPath {
		$doc = new DOMDocument();
		$doc->loadHTML( '<!doctype html><meta charset="utf-8"><body>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		return new DOMXPath( $doc );
	}

	private static function text( string $html ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', self::xpath( $html )->query( '//body' )->item( 0 )->textContent ) );
	}

	/** The text of the row of entry $n. */
	private static function row( string $html, int $n ): string {
		$row = self::xpath( $html )->query( '//*[@data-entry="' . $n . '"]' )->item( 0 );
		self::assertNotNull( $row, "A row for entry $n: " . self::text( $html ) );
		return trim( (string) preg_replace( '/\s+/u', ' ', $row->textContent ) );
	}

	/** The page as AB_MCP_Transfer::view() gives it on the production site, with the entrance of the person. */
	private static function view( array $entrance, array $over = array() ): array {
		return array_replace(
			array(
				'side'        => 'production',
				'status'      => array(
					'side'   => 'production',
					'next'   => 'The way on.',
					'anchor' => array(
						'active'   => array(
							'fingerprint'  => 'ABCD EFGH IJKL MNOP QRST UVWX YZ23 4567',
							'confirmed_at' => '2026-11-09T10:00:00Z',
						),
						'prepared' => null,
					),
					'tables' => true,
					'run'    => null,
				),
				'store'       => null,
				'report'      => null,
				'runs'        => array(),
				'open'        => null,
				'interrupted' => null,
				'run'         => null,
				'pairs'       => null,
				'notice'      => null,
				'notes'       => array(
					'possible' => false,
					'hidden'   => false,
				),
				'outcome'     => null,
				'entrance'    => $entrance,
			),
			$over
		);
	}

	/** The entrance of the person (AB_MCP_Transfer::entrance()) with a done report and its pieces. */
	private static function entrance( array $pieces, array $over = array() ): array {
		return array_replace(
			array(
				'report'   => array(
					'report_id' => 'r1',
					'created'   => 1762680000,
					'expires'   => 1762766400,
					'done'      => true,
				),
				'said'     => null,
				'packages' => null,
				'pieces'   => $pieces,
				'next'     => null,
				'after'    => 0,
				'run'      => null,
				'pickup'   => array(
					'stage'    => 'done',
					'packages' => 3,
					'code'     => '',
					'way'      => null,
					'notes'    => array(),
				),
				'unpaired' => null,
			),
			$over
		);
	}

	/** A piece as piece_shown() gives it, with $over. */
	private static function piece( int $n, array $over = array() ): array {
		return array_replace(
			array(
				'n'        => $n,
				'kind'     => 'post',
				'subtype'  => 'page',
				'ref'      => (string) ( 100 + $n ),
				'identity' => array( 'post_name' => 'about' ),
				'action'   => 'take_over',
				'verdict'  => 'goes',
				'with'     => array(),
				'out'      => array(),
				'held'     => array(),
				'form'     => null,
				'refused'  => null,
				'plan'     => null,
				'title'    => null,
				'status'   => null,
				'result'   => null,
			),
			$over
		);
	}

	/** The forms of the HTML: their fields, without the referer. */
	private static function forms( string $html ): array {
		$x   = self::xpath( $html );
		$out = array();
		foreach ( $x->query( '//form' ) as $form ) {
			$fields = array();
			foreach ( $x->query( './/input', $form ) as $input ) {
				$fields[ $input->getAttribute( 'name' ) ] = $input->getAttribute( 'value' );
			}
			unset( $fields['_wp_http_referer'] );
			$fields['#button'] = trim( (string) $x->query( './/button', $form )->item( 0 )?->textContent );
			$out[]             = $fields;
		}
		return $out;
	}

	/* ---------------------------------------------------------------- B-1 */

	/**
	 * B-1. Prüft: a piece that goes has the one form of the page: it posts
	 * ab_mcp_transfer_take with report_id, entry and the state its plan
	 * gave, with the nonce bound to report and entry, behind «Take over»;
	 * the row names it by its title, its kind in words, changed, and what
	 * the click does (published, with its image). A locked piece has no
	 * form, but its reason and the way in a sentence for a person.
	 * Sonst: the click stays out of reach (no form on the page), or a row
	 * offers a button its handler refuses.
	 */
	public function testAPieceThatGoesHasTheFormOfItsHandlerAndALockedOneItsReasonAndTheWay(): void {
		$form  = str_repeat( 'f', 64 );
		$goes  = self::piece(
			4,
			array(
				'form'   => $form,
				'title'  => 'About us',
				'status' => 'publish',
				'with'   => array( array( 'kind' => 'attachment', 'ref' => '7', 'subtype' => 'image/jpeg', 'name' => 'attachment 2026/10/team.jpg' ) ),
				'plan'   => array(
					'with'     => array( array( 'kind' => 'attachment', 'subtype' => 'image/jpeg', 'op' => 'create' ) ),
					'out'      => array(),
					'replaces' => false,
					'retires'  => false,
				),
			)
		);
		$held  = self::piece(
			9,
			array(
				'identity' => array( 'post_name' => 'events' ),
				'verdict'  => 'waits',
				'held'     => array( array( 'at' => 'post_parent', 'space' => 'post', 'id' => 30, 'kind' => 'post', 'subtype' => 'page', 'name' => 'page parent-page', 'case' => 5, 'verdict' => 'waits', 'why' => 'The parent page waits (case 5).' ) ),
			)
		);
		$html  = AB_MCP_Transfer_View::html( self::view( self::entrance( array( $goes, $held ) ) ) );
		$forms = self::forms( $html );
		self::assertSame(
			array(
				array(
					'_wpnonce'  => 'nonce-ab_mcp_transfer_take_r1_4',
					'action'    => 'ab_mcp_transfer_take',
					'report_id' => 'r1',
					'entry'     => '4',
					'state'     => $form,
					'#button'   => 'Take over',
				),
			),
			$forms,
			'One form, the one of the piece that goes: ' . self::text( $html )
		);
		$row = self::row( $html, 4 );
		self::assertStringContainsString( 'About us', $row );
		self::assertStringContainsString( 'Page', $row );
		self::assertStringContainsString( 'changed', $row );
		self::assertStringContainsString( 'will be public', $row, 'What the click does stands before the click.' );
		self::assertStringContainsString( '1 image', $row );
		$row = self::row( $html, 9 );
		self::assertStringContainsString( 'page parent-page', $row, 'The reason by name.' );
		self::assertMatchesRegularExpression( self::WAY, $row, 'And the way.' );
		self::assertDoesNotMatchRegularExpression( self::NOT_FOR_A_PERSON, $row );
		self::assertStringContainsString( 'State of the staging site from', self::text( $html ) );
	}

	/* ---------------------------------------------------------------- B-8 */

	/**
	 * B-8. Prüft: the plan of a page whose featured image came without its
	 * file writes the page without the image and leaves the place out (case
	 * file): the row of the page is there with its form, the image is not
	 * «with» it although the report names it so, and the row says it did
	 * not come along and stays as it is on the live site.
	 * Sonst: the row promises an image the click does not bring.
	 */
	public function testAFeaturedImageWithoutItsFileIsNotWithThePieceButDidNotComeAlong(): void {
		$plan  = array(
			'objects'  => array(
				array(
					'seq'         => 1,
					'n'           => 4,
					'kind'        => 'post',
					'subtype'     => 'post',
					'staging_ref' => '12',
					'op'          => 'create',
					'single'      => array(
						'out' => array( array( 'at' => 'meta:_thumbnail_id', 'space' => 'post', 'id' => 7, 'kind' => 'attachment', 'case' => 'file', 'name' => 'attachment 2026/10/lost.jpg', 'why' => 'The packages of media hold no file.' ) ),
					),
				),
			),
			'form'     => str_repeat( 'f', 64 ),
		);
		$piece = self::piece(
			4,
			array(
				'subtype' => 'post',
				'action'  => 'create',
				'form'    => $plan['form'],
				'with'    => array( array( 'kind' => 'attachment', 'ref' => '7', 'subtype' => 'image/jpeg', 'name' => 'attachment 2026/10/lost.jpg' ) ),
				'plan'    => AB_MCP_Transfer::plan_shown( $plan, 4 ),
			)
		);
		$html  = AB_MCP_Transfer_View::html( self::view( self::entrance( array( $piece ) ) ) );
		$row   = self::row( $html, 4 );
		self::assertCount( 1, self::forms( $html ), 'The page goes without the image.' );
		self::assertDoesNotMatchRegularExpression( '/\bWith\b/', $row, 'Not with it: ' . $row );
		self::assertStringContainsString( 'lost.jpg', $row );
		self::assertMatchesRegularExpression( '/image file .*lost\.jpg.* did not come along/', $row );
		self::assertStringContainsString( 'stays as it is on the live site', $row );
	}
}
