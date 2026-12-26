<?php
/**
 * «Put this state live» on the page «Staging» (P, E, H3, H4): R7.
 *
 * - The card «Your staging copy is ready» has «Put this state live» with
 *   sentence 2 or 3 of the last report; the question with sentences 5 to
 *   7, «Yes, put live» and «Cancel», its nonce bound to its print; while a
 *   click of another person goes on sentence 19 and no button; while the
 *   click of the person goes on sentence 4 or 9 and the mark; then the
 *   line (sentence 10) with sentences 17 and 21 for what waits.
 * - The card never names «Fetch the state from staging», «Put all live»
 *   or «Undo all» as a way: sentence 16 shows a cause only where it
 *   names none of them, else, as the answer of a step, the way to «More
 *   settings» → «Takeover» as a link (H3, P2-B1).
 * - Sentence 20 with «Get Pro» only where Pro is offered.
 * - While the click of the person goes on, its form carries the only mark
 *   of the page: not the chain, not the open run, not the fetching.
 * - The handler and the step write nothing without the nonce, for a token,
 *   on a staging site, without the confirmed key (H4); nor do those of
 *   «Undo».
 * - «Undo» in the line of the click of the person (D): its form with the
 *   nonce bound to the print, the mark while it goes on, its end from the
 *   numbers (sentences 12, 14, 15, 22, 23, 25, 26); a run of the code
 *   counts each unit by its name, over its steps that write on the site.
 *
 * The section «Takeover» with the fetching under «More settings»:
 * StagingPageTest (the page from top to bottom). On two WordPress sites:
 * tests/integration/PutLiveTest.php (R1 to R3).
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Admin;
use AB_MCP_Put_Live;
use AB_MCP_Transfer_All;
use AB_MCP_Transfer_Moments as Moments;
use AB_MCP_Transfer_View;
use AbTestExit;
use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;

require_once __DIR__ . '/../includes/class-page-cache.php';
require_once __DIR__ . '/../includes/class-preview-protection.php';
require_once __DIR__ . '/../includes/tools/class-tools-staging.php';
require_once __DIR__ . '/sync-run-stubs.php';
require_once __DIR__ . '/SyncTrustSites.php';
require_once __DIR__ . '/sync-stubs.php';
require_once __DIR__ . '/../includes/sync/class-sync-pickup.php';
require_once __DIR__ . '/../includes/class-transfer-all.php';
require_once __DIR__ . '/../includes/class-put-live.php';
require_once __DIR__ . '/AnswerWayTest.php';

/**
 * A $wpdb that answers the rows of the runs and of their steps a test
 * holds, as AB_MCP_Sync_Run reads them: one run (get()), the runs of the
 * way back after a run (reverts_of()) and the steps of a run (steps()).
 */
final class PutLivePageRunsWpdb {
	public $prefix     = 'wp_';
	public $options    = 'wp_options';
	public $last_error = '';
	/** @var array<int,array> The rows of the runs by run_id. */
	public $runs = array();
	/** @var array<int,array[]> The rows of the steps by run_id. */
	public $steps = array();

	public function prepare( $query, ...$args ) {
		return ( new \AbTestSyncWpdb() )->prepare( $query, ...$args );
	}

	public function get_row( $query, $output = null ) {
		return 1 === preg_match( '/^SELECT \* FROM `[^`]+runs` WHERE run_id = (\d+)$/', (string) $query, $m ) ? ( $this->runs[ (int) $m[1] ] ?? null ) : null;
	}

	public function get_results( $query, $output = null ) {
		if ( 1 === preg_match( '/^SELECT \* FROM `[^`]+steps` WHERE run_id = (\d+) ORDER BY seq ASC$/', (string) $query, $m ) ) {
			return $this->steps[ (int) $m[1] ] ?? array();
		}
		if ( 1 === preg_match( "/^SELECT \\* FROM `[^`]+runs` WHERE type = 'revert' AND run_id > (\\d+) ORDER BY run_id ASC$/", (string) $query, $m ) ) {
			$after = (int) $m[1];
			return array_values( array_filter( $this->runs, static fn( array $row ): bool => 'revert' === $row['type'] && (int) $row['run_id'] > $after ) );
		}
		return array();
	}
}

final class PutLivePageTest extends TestCase {
	use SyncTrustSites;

	const PRINT = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

	protected function setUp(): void {
		ab_test_reset();
		$GLOBALS['wpdb'] = new \AbTestSyncWpdb();
		ab_test_add_user( 3 );
		$GLOBALS['ab_test_current_user'] = 3;
		$GLOBALS['ab_test_can']          = static fn(): bool => true;
		Moments::$published              = null;
		\AB_MCP_Transfer::load();
		$_GET                            = array();
		$_POST                           = array();
		$_REQUEST                        = array();
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
		Moments::$published = null;
		( new ReflectionProperty( \AB_MCP_Auth::class, 'current_token_hash' ) )->setValue( null, '' );
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
		unset( $_SERVER['REQUEST_METHOD'] );
	}

	/* ------------------------------------------------------------ helpers */

	private static function xpath( string $html ): DOMXPath {
		$doc = new DOMDocument();
		$doc->loadHTML( '<!doctype html><meta charset="utf-8"><body>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		return new DOMXPath( $doc );
	}

	private static function text( string $html ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( str_replace( '<', ' <', $html ) ), ENT_QUOTES, 'UTF-8' ) ) );
	}

	/** The forms of the HTML with the mark: the action and the stand of each. */
	private static function marks( string $html ): array {
		$x   = self::xpath( $html );
		$out = array();
		foreach ( $x->query( '//form[@data-ab-auto]' ) as $form ) {
			$out[] = array( (string) $x->query( './/input[@name="action"]', $form )->item( 0 )?->getAttribute( 'value' ), $form->getAttribute( 'data-ab-auto' ) );
		}
		return $out;
	}

	/** A click as AB_MCP_Put_Live::shown() gives it, with $over. */
	private static function click( array $over = array() ): array {
		return array_replace(
			array(
				'id'     => 'c0ffee00c0ffee00',
				'phase'  => 'take',
				'rests'  => false,
				'stop'   => false,
				'held'   => '',
				'print'  => self::PRINT,
				'n'      => 12,
				'm'      => 2,
				'taken'  => 3,
				'done'   => 3,
				'named'  => array(),
				'ended'  => 0,
				'moved'  => time() - 5,
				'rounds' => 1,
				'stand'  => 'putc0ffee00:take:1:3:3:' . ( time() - 5 ),
			),
			$over
		);
	}

	/** The view with put as AB_MCP_Put_Live::shown() gives it, with $over. */
	private static function view( array $put = array(), array $over = array() ): array {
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
				'report'      => array( 'done' => true ),
				'anchored'    => true,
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
				'entrance'    => null,
				'put'         => array_replace(
					array(
						'n'     => 12,
						'other' => false,
						'marks' => false,
						'click' => null,
						'line'  => null,
					),
					$put
				),
			),
			$over
		);
	}

	/** The card of the live site as copy_ready_html() draws it for $transfer. */
	private static function card( array $transfer ): string {
		$m = new ReflectionMethod( AB_MCP_Admin::class, 'copy_ready_html' );
		return (string) $m->invoke( new AB_MCP_Admin(), $transfer, array( 'partner_url' => 'https://staging.example.com' ) );
	}

	/* ------------------------------------------------------- R7: the card */

	/**
	 * Prüft, a copy without a new page, post or image on which other things
	 * are changed: the card names what stays there, at most five by kind and
	 * name and the rest by its number, with the way as a link; never «No new
	 * pages, posts or media …» beside it. After a click that went live it
	 * does not say that nothing changed for the visitors. The card holds one
	 * number for it: that of the answer of the step, else the one under the
	 * button; the line of the click has none. The question says the number it
	 * was given (AB_MCP_Put_Live::remains()).
	 * Sonst: red at dcfc8c83, «No new pages, posts or media on the copy yet.»;
	 * red at a30e2c72, «2 changes …» in the answer and «1 change on the copy,
	 * not live yet.» under the button.
	 */
	public function testTheCardSaysWhatStaysOnTheCopy(): void {
		$one   = static fn( string $kind, string $ref, string $subtype = '', string $name = '' ): array => array( 'kind' => $kind, 'subtype' => $subtype, 'live' => '0', 'ref' => $ref, 'name' => $name );
		$names = array( $one( 'menu', '3', 'nav_menu', 'haupt' ), $one( 'table', 'shop' ), $one( 'option', 'blogdescription' ), $one( 'custom_css', 'astra' ), $one( 'term', '4', 'category', 'a<b>c' ), $one( 'menu_item', '5' ), $one( 'menu_item', '6' ), $one( 'post', '7', 'wp_block', 'gruss' ) );
		$rest  = static fn( int $n, array $names ): array => array( 'n' => 0, 'rest' => array( 'n' => $n, 'names' => $names ) );
		$card  = static fn( array $put, string $said = '' ): string => self::text( AB_MCP_Transfer_View::put_html( self::view( $put ), $said ) );
		$way   = 'Why, and what to do, is under More settings → Takeover.';
		$six   = '8 changes are still only on the copy: menu “haupt”, tagline, additional CSS, category “ac”, menu item and 3 more. ' . $way;

		$html = AB_MCP_Transfer_View::put_html( self::view( $rest( 8, $names ) ) );
		self::assertStringContainsString( 'Nothing changed for your visitors. ' . $six, self::text( $html ) );
		self::assertStringNotContainsString( 'No new pages', $html );
		self::assertSame( '#ab-staging-transfer', self::xpath( $html )->query( '//a[contains(., "Why, and what to do")]' )->item( 0 )->getAttribute( 'href' ) );
		self::assertStringContainsString( '1 change is still only on the copy: tagline. ' . $way, $card( $rest( 1, array( $names[2] ) ) ) );
		self::assertStringContainsString( 'Nothing changed for your visitors. 1 change did not go live. ' . $way, $card( $rest( 1, array( $names[1] ) ) ), 'One without a word is counted.' );

		$done = self::click( array( 'phase' => 'done', 'done' => 3, 'ended' => 1766150000 ) );
		$text = $card( array( 'click' => $done, 'line' => $done + array( 'mine' => true ) ) + $rest( 8, $names ) );
		self::assertStringContainsString( $six, $text );
		self::assertStringNotContainsString( 'Nothing changed', $text );
		$line = array( 'click' => $done, 'line' => $done + array( 'mine' => true ) );
		self::assertSame( array( 1, 0 ), array( substr_count( $text, $way ), substr_count( $text, 'No new pages' ) ) );
		$text = $card( $line + $rest( 8, $names ), AB_MCP_Transfer_View::nothing_text( 8, $names ) );
		self::assertStringStartsWith( 'Nothing changed for your visitors. ' . $six, $text );
		self::assertSame( 1, substr_count( $text, $way ) );
		$text = $card( $line + array( 'n' => 1 ), AB_MCP_Transfer_View::nothing_text( 2, $names ) );
		self::assertStringContainsString( '2 changes are still only on the copy', $text );
		self::assertStringNotContainsString( 'not live yet', $text, 'One number, that of the answer.' );
		self::assertStringContainsString( '1 change on the copy, not live yet.', $card( $line + array( 'n' => 1 ), 'Live. Your visitors see it now.' ) );
		self::assertStringNotContainsString( 'on the copy', $card( $line + array( 'n' => null ) ), 'No number where the report holds no more.' );

		$asks = self::click( array( 'phase' => 'confirm', 'stay' => 6 ) );
		self::assertStringContainsString( '6 changes will not go live.', $card( array( 'click' => $asks ) ) );
	}

	/**
	 * Prüft, what is still only on the copy, its number and its names, out of
	 * the newest report of the person: what a click could bring, what waits
	 * and what stays. The click that read that report takes from it what it
	 * wrote since, and adds what it counted, did not bring and the report does
	 * not name; a piece it could not bring that waits as an unclear pair now
	 * counts once. A click over an older report changes nothing. After «Undo»
	 * there is no number until the next fetching. With an entrance its list
	 * counts; what it leaves out on purpose (quiet) is in no number and no
	 * name, also not in the number of the question; one without quiet says
	 * itself how many stay. What a click leaves there (stay, stays) is the
	 * same without what a click can bring, with what the click tried and left.
	 * Sonst: red at a30e2c72, the click kept a number of its own; red at
	 * 4084c871, the question added its number itself, and nothing said which.
	 */
	public function testWhatIsStillOnlyOnTheCopyComesFromTheNewestReport(): void {
		$remains = new ReflectionMethod( \AB_MCP_Put_Live::class, 'remains' );
		$name    = static fn( string $key ): array => array( 'ref' => $key );
		$in      = array(
			'report'   => array( 'done' => true, 'report_id' => 'r2', 'created' => 1000 ),
			'unpaired' => array(
				'put' => array(
					'goal'  => array( 'post|1' => array( 'goes' => true ), 'post|2' => array( 'goes' => true ) ),
					'set'   => array( 7 => array( 'key' => 'post|3', 'goes' => true ) ),
					'wait'  => 1,
					'stay'  => 1,
					'names' => array_map( $name, array( 'post|1' => '1', 'post|2' => '2', 'post|3' => '3', 'post|4' => '4', 'option|blogname' => 'blogname' ) ),
				),
			),
		);
		$click = static fn( array $over = array() ): array => $over + array( 'phase' => 'done', 'stop' => false, 'moved' => 900, 'read' => array( 'r2', 1, 0 ), 'took' => array( 'post|9' => true ), 'open' => array(), 'pro' => null );
		$is    = static function ( array $entries, ?array $over = null ) use ( $remains, $in ): ?array {
			$out = $remains->invoke( null, null === $over ? $in : array_replace_recursive( $in, $over ), $entries );
			return null === $out ? null : array( $out['n'], $out['goes'], implode( ' ', array_column( $out['names'], 'ref' ) ) );
		};
		$stays = static function ( array $entries, array $over = array() ) use ( $remains, $in ): array {
			$out = $remains->invoke( null, array_replace_recursive( $in, $over ), $entries );
			return array( $out['stay'], implode( ' ', array_column( $out['stays'], 'ref' ) ) );
		};
		self::assertSame( array( 2, '4 blogname' ), $stays( array() ), 'What waits and what stays; nothing a click can bring.' );
		self::assertSame( array( 2, '4 blogname' ), $stays( array( $click( array( 'took' => array( 'post|9' => true, 'post|1' => true ) ) ) ) ) );
		self::assertSame( array( 4, '2 4 blogname' ), $stays( array( $click( array( 'open' => array( 'post|2' => true, 'plugin|a' => true ) ) ) ) ), 'With what the click tried and left.' );
		self::assertSame( array( 5, 3, '1 2 3 4 blogname' ), $is( array() ) );
		self::assertNull( $is( array(), array( 'report' => array( 'done' => false ) ) ) );
		self::assertSame( array( 5, 3, '1 2 3 4 blogname' ), $is( array( $click( array( 'took' => array( 'post|1' => true ) ) ) ) ), 'Written before this report and there again: changed on the copy since.' );
		self::assertSame( array( 4, 2, '2 3 4 blogname' ), $is( array( $click( array( 'took' => array( 'post|9' => true, 'post|1' => true ) ) ) ) ), 'Written since this report.' );
		self::assertSame( array( 6, 2, '1 2 3 4 blogname' ), $is( array( $click( array( 'open' => array( 'post|2' => true, 'post|4' => true, 'plugin|a' => true ) ) ) ) ), 'Only what the report does not name comes on top.' );
		self::assertSame( array( 5, 3, '1 2 3 4 blogname' ), $is( array( $click( array( 'read' => array( 'r1', 0, 0 ), 'took' => array( 'post|1' => true ), 'open' => array( 'plugin|a' => true ) ) ) ) ), 'A click over an older report.' );
		self::assertNull( $is( array( $click( array( 'phase' => 'undone', 'moved' => 1001 ) ) ) ) );
		self::assertNull( $is( array( $click( array( 'phase' => 'undone', 'moved' => 1000 ) ) ) ) );
		self::assertSame( array( 5, 3, '1 2 3 4 blogname' ), $is( array( $click( array( 'phase' => 'undone', 'read' => array( 'r1', 0, 0 ) ) ) ) ), 'Fetched after the Undo.' );

		// With an entrance: the empty global styles post|5 are in the report.
		$more   = array( 'unpaired' => array( 'put' => array( 'stay' => 2, 'names' => array( 'post|5' => array( 'ref' => '5' ) ) ) ) );
		$listed = new ReflectionMethod( \AB_MCP_Put_Live::class, 'listed' );
		self::assertSame( array( 6, 3, '1 2 3 4 blogname 5' ), $is( array(), $more ) );
		self::assertTrue( AB_MCP_Put_Live::admit( PutLivePageTestEntrance::class ) );
		try {
			foreach ( array(
				array( array( 'option|blogname' => array() ), 5, 4, 0 ),
				array( array(), 5, 3, 1 ),
			) as $one ) {
				PutLivePageTestEntrance::$listed = array( 'list' => $one[0], 'quiet' => array( 'post|5' ), 'stay' => 9 );
				$out                             = $is( array(), $more );
				self::assertSame( array( $one[1], $one[2], $one[1] ), array( $out[0], $out[1], count( explode( ' ', $out[2] ) ) ), 'As many names as the number says.' );
				self::assertStringNotContainsString( '5', $out[2] );
				self::assertSame( $one[3], $listed->invoke( null, array_replace_recursive( $in, $more ) )['stay'], 'As the question says it.' );
				self::assertSame( 1 + $one[3], $stays( array(), $more )[0] );
			}
			self::assertFalse( $remains->invoke( null, $in, array() )['listed'], 'An empty list.' );
			PutLivePageTestEntrance::$listed = array( 'list' => array( 'option|blogname' => array() ), 'quiet' => array(), 'stay' => 0 );
			self::assertTrue( $remains->invoke( null, $in, array() )['listed'] );
			PutLivePageTestEntrance::$listed = array( 'list' => array(), 'quiet' => array( 'post|5' ), 'stay' => 9 );
			$with = array( 'unpaired' => array( 'put' => array( 'names' => array( 'post|4' => array( 'why' => 'pro' ), 'option|blogname' => array( 'why' => 'setting' ) ) ) ) );
			self::assertSame( array( '', 'setting' ), array_column( $remains->invoke( null, array_replace_recursive( $in, $with ), array() )['stays'], 'why' ), 'What Pro leaves there does not go with Pro.' );
			PutLivePageTestEntrance::$listed = array( 'list' => array(), 'stay' => 9 );
			self::assertSame( 13, $is( array(), $more )[0] );
		} finally {
			AB_MCP_Put_Live::admit( null );
			PutLivePageTestEntrance::$listed = null;
		}
	}

	/**
	 * R7 (E, H3). Prüft the part of the card: the button with sentence 2
	 * (one and many) or 3; the question with sentences 5 to 7, sentence 7
	 * only with m > 0, its two buttons in one form whose nonce is bound to
	 * the print; sentence 19 and no button while another person's click
	 * goes on; sentence 4 and 9 with the mark while the person's click goes
	 * on; the line with sentence 10, sentence 21 with the titles; sentence 16 with a cause
	 * only where it names none of the four buttons (F7), its own no such
	 * name, also where one of them begins like it in the language of the
	 * site, and the advice to click
	 * «Undo» only where that of the click is offered; nowhere the name of one of
	 * them.
	 * Sonst: red at bcf8a95e (no «Put this state live»).
	 */
	public function testTheCardPutsThisStateLiveAndNamesNoButtonOfMoreSettings(): void {
		$names = array( 'Fetch the state from staging', 'Put all live', 'Undo all', 'Put live' );
		self::assertSame( $names, AB_MCP_Put_Live::NAMES );
		$seen  = array();
		$html  = AB_MCP_Transfer_View::put_html( self::view() );
		$x     = self::xpath( $html );
		self::assertSame( 1, $x->query( '//form[.//input[@name="action"][@value="ab_mcp_put_live"]]//button[normalize-space(.)="Put this state live"]' )->length, $html );
		self::assertSame( 'nonce-ab_mcp_put_live', $x->query( '//input[@name="_wpnonce"]' )->item( 0 )->getAttribute( 'value' ) );
		self::assertStringContainsString( '12 changes on the copy, not live yet.', self::text( $html ) );
		self::assertSame( array(), self::marks( $html ), 'No click goes on: no mark.' );
		self::assertStringContainsString( '1 change on the copy, not live yet.', self::text( AB_MCP_Transfer_View::put_html( self::view( array( 'n' => 1 ) ) ) ) );
		self::assertStringContainsString( 'No new pages, posts or media on the copy yet.', self::text( AB_MCP_Transfer_View::put_html( self::view( array( 'n' => 0 ) ) ) ) );
		self::assertStringNotContainsString( 'No new pages', AB_MCP_Transfer_View::put_html( self::view( array( 'n' => 0, 'listed' => true ) ) ), 'Not where Pro lists something else that changed.' );
		$seen[] = $html;

		// The question.
		$html = AB_MCP_Transfer_View::put_html( self::view( array( 'click' => self::click( array( 'phase' => 'confirm' ) ) ) ) );
		$text = self::text( $html );
		self::assertStringContainsString( 'Put this state live? 12 changes from the copy become visible to your visitors. 2 of them were also changed on the live site. The versions from the copy replace them there.', $text );
		$x    = self::xpath( $html );
		$form = $x->query( '//form[.//input[@name="action"][@value="ab_mcp_put_live"]]' );
		self::assertSame( 1, $form->length );
		self::assertSame( 'nonce-ab_mcp_put_live_' . self::PRINT, $x->query( './/input[@name="_wpnonce"]', $form->item( 0 ) )->item( 0 )->getAttribute( 'value' ) );
		self::assertSame( self::PRINT, $x->query( './/input[@name="state"]', $form->item( 0 ) )->item( 0 )->getAttribute( 'value' ) );
		self::assertSame( array( 'go' => 'Yes, put live', 'cancel' => 'Cancel' ), array_combine( array_map( static fn( $b ) => $b->getAttribute( 'value' ), iterator_to_array( $x->query( './/button', $form->item( 0 ) ) ) ), array_map( static fn( $b ) => trim( $b->textContent ), iterator_to_array( $x->query( './/button', $form->item( 0 ) ) ) ) ) );
		self::assertStringNotContainsString( 'also changed on the live site', self::text( AB_MCP_Transfer_View::put_html( self::view( array( 'click' => self::click( array( 'phase' => 'confirm', 'n' => 1, 'm' => 0 ) ) ) ) ) ) );
		self::assertStringContainsString( '1 change from the copy becomes visible to your visitors.', self::text( AB_MCP_Transfer_View::put_html( self::view( array( 'click' => self::click( array( 'phase' => 'confirm', 'n' => 1, 'm' => 0 ) ) ) ) ) ) );
		$seen[] = $html;

		// Another person.
		$html = AB_MCP_Transfer_View::put_html( self::view( array( 'other' => true ) ) );
		self::assertStringContainsString( 'Another person is putting this state live on this site. Wait until it is done, then reload this page.', self::text( $html ) );
		self::assertSame( 0, self::xpath( $html )->query( '//form' )->length, 'No button.' );
		$seen[] = $html;

		// The click of the person goes on.
		$html = AB_MCP_Transfer_View::put_html( self::view( array( 'marks' => true, 'click' => self::click( array( 'phase' => 'check', 'stand' => 'putc0ffee00:check' ) ) ) ) );
		self::assertStringContainsString( 'Checking the copy…', self::text( $html ) );
		self::assertSame( array( array( 'ab_mcp_put_live', 'putc0ffee00:check' ) ), self::marks( $html ) );
		self::assertSame( 'Paused. To go on, click Put this state live.', trim( self::xpath( $html )->query( '//form[@data-ab-auto]//*[@data-ab-auto-say="rest"]' )->item( 0 )->textContent ), '«Pause here» while the copy is checked says so, with the way on.' );
		self::assertSame( 'Checking the copy…', trim( self::xpath( $html )->query( '//form[@data-ab-auto]/../*[@data-ab-auto-far]' )->item( 0 )->textContent ), 'The script hides it while the click rests.' );
		$html = AB_MCP_Transfer_View::put_html( self::view( array( 'marks' => true, 'click' => self::click() ) ) );
		self::assertStringContainsString( 'Putting live… 3 of 12', self::text( $html ) );
		self::assertSame( 'ab_mcp_put_live', self::marks( $html )[0][0] ?? null );
		self::assertSame( 'go_on', self::xpath( $html )->query( '//form[@data-ab-auto]' )->item( 0 )->getAttribute( 'data-ab-auto-press' ) );
		self::assertSame( array(), self::marks( AB_MCP_Transfer_View::put_html( self::view( array( 'marks' => true, 'click' => self::click() ) ), 'Refused.', false ) ), 'Not after a step that was refused.' );
		$seen[] = $html;

		// Sentence 16: the cause only where it names none of the buttons, else the way to it (P2-B1).
		foreach ( $names as $name ) {
			$held = 'Run 17 is still open: use ' . $name . ' again.';
			$text = self::text( AB_MCP_Transfer_View::put_html( self::view( array( 'click' => self::click( array( 'stop' => true, 'held' => $held, 'undo' => self::undo() ) ) ) ) ) );
			self::assertStringContainsString( 'Stopped after 3 of 12 changes. Why, and what to do, is under More settings → Takeover. To go on, click Put this state live. To take back what went live, click Undo.', $text, $name );
			self::assertStringNotContainsString( $held, $text, $name );
		}
		$GLOBALS['ab_test_translations'] = array(
			'Put live'            => 'Publicar',
			'Put this state live' => 'Publicar este estado',
		);
		self::assertSame( 'Haz clic de nuevo en Publicar este estado.', AB_MCP_Put_Live::plain( 'Haz clic de nuevo en Publicar este estado.' ) );
		self::assertSame( AB_MCP_Put_Live::elsewhere(), AB_MCP_Put_Live::plain( 'Luego usa «Publicar» de nuevo.' ) );
		$GLOBALS['ab_test_translations'] = array();
		$plain = 'The staging site did not answer in time.';
		$html  = AB_MCP_Transfer_View::put_html( self::view( array( 'click' => self::click( array( 'stop' => true, 'held' => $plain, 'undo' => self::undo() ) ) ) ) );
		self::assertStringContainsString( 'Stopped after 3 of 12 changes. ' . $plain . ' To go on, click Put this state live. To take back what went live, click Undo.', self::text( $html ) );
		$seen[] = $html;
		// The «Undo» of the click is not offered: no advice to it, also not while it goes on, nor for another person.
		$html = AB_MCP_Transfer_View::put_html( self::view( array( 'click' => self::click( array( 'stop' => true, 'held' => $plain, 'taken' => 0 ) ) ) ) );
		self::assertStringContainsString( 'Stopped after 0 of 12 changes. ' . $plain . ' To go on, click Put this state live.', self::text( $html ) );
		self::assertStringNotContainsString( 'click Undo', self::text( $html ) );
		self::assertStringNotContainsString( 'click Undo', self::text( AB_MCP_Transfer_View::put_html( self::view( array( 'marks' => true, 'click' => self::click( array( 'undo' => self::undo( array( 'can' => false ) ) ) ) ) ) ) ) );
		$ended = self::click( array( 'phase' => 'done', 'stop' => true, 'held' => $plain, 'ended' => 1766150000, 'undo' => self::undo() ) );
		foreach ( array( true, false ) as $mine ) {
			$text = self::text( AB_MCP_Transfer_View::put_html( self::view( array( 'click' => $mine ? $ended : null, 'line' => $ended + array( 'mine' => $mine ) ) ) ) );
			self::assertStringContainsString( 'Stopped after 3 of 12 changes.', $text );
			self::assertSame( array( $mine, $mine ), array( str_contains( $text, 'click Undo' ), str_contains( $text, '· Undo' ) ) );
		}
		$seen[] = $html;
		// The answer of a step that names one: not in the card.
		self::assertStringNotContainsString( 'use Undo all', self::text( AB_MCP_Transfer_View::put_html( self::view(), 'Nothing was written: use Undo all.', false ) ) );

		// The line, what waits.
		$line = self::click(
			array(
				'phase' => 'done',
				'done'  => 12,
				'ended' => 1766150000,
				'named' => array( 'About us', 'Contact' ),
				'behind' => array( array( 'widget_area', 'Footer <1>' ), array( 'widget_area', 'Blog' ), array( 'menu', 'Main' ) ),
			)
		);
		$html = AB_MCP_Transfer_View::put_html( self::view( array( 'click' => $line, 'line' => $line + array( 'mine' => true ) ) ) );
		$text = self::text( $html );
		self::assertStringContainsString( 'Put live ' . wp_date( 'Y-m-d H:i', 1766150000 ) . ' (12 changes)', $text );
		self::assertStringContainsString( 'Not replaced: About us and Contact. They were changed on the live site after you confirmed. To replace them too, click Put this state live again.', $text );
		// Each widget area and menu that stayed at a theme switch by itself.
		$stays = array_map( static fn( $p ): string => (string) $p->textContent, iterator_to_array( self::xpath( $html )->query( '//p[contains(., "did not go live with the click")]' ) ) );
		self::assertSame(
			array(
				'The widgets in “Footer <1>” did not go live with the click, because it was not clear which widgets belong there. The other changes are not affected. Please set up this widget area directly on the live site, under Appearance → Widgets.',
				'The widgets in “Blog” did not go live with the click, because it was not clear which widgets belong there. The other changes are not affected. Please set up this widget area directly on the live site, under Appearance → Widgets.',
				'The menu “Main” did not go live with the click, because it or its position was changed on the live site in the meantime. Please set up this menu directly on the live site, under Appearance → Menus.',
			),
			$stays
		);
		$seen[] = $html;

		foreach ( $seen as $html ) {
			// «Put live» begins the line of its own click («Put live 2025-…»), no button.
			foreach ( array_diff( $names, array( 'Put live' ) ) as $name ) {
				self::assertStringNotContainsString( $name, self::text( $html ), 'The card names no button of «More settings» (H3).' );
			}
		}
	}

	/**
	 * R7 (E), decision B. Prüft the sentence under the button everywhere and
	 * under it the small card about Pro with «Get Pro» where Pro is offered,
	 * and not on a site with Pro. Where the click brings what Pro lists, the
	 * sentence says that instead. With each the sentence on what stays as it
	 * is on the live site, users, comments and the settings of plugins.
	 * Sonst: red at bcf8a95e; red at 18d7cadd, with Pro it leaves out half of
	 * what the button does.
	 */
	public function testSentenceTwentyWithGetProOnlyWhereProIsOffered(): void {
		$transfer = self::view( array( 'click' => self::click( array( 'phase' => 'check' ) ) ) );
		$html     = self::card( $transfer );
		self::assertStringContainsString( 'This button puts pages, posts and media live.', self::text( $html ) );
		self::assertMatchesRegularExpression( '#<p class="ab-ready__small">This button puts pages, posts and media live\.</p><div class="ab-prohint"><p class="ab-prohint__line"><strong>With Pro, menus, design, plugins and settings go live too\.</strong></p><a class="ab-prohint__cta" href="[^"]+" target="_blank" rel="noopener">Get Pro#', $html, 'The small card about Pro right under the sentence.' );
		self::assertStringContainsString( 'Put this state live', self::text( $html ), 'The card stands while the click fetches.' );
		self::assertStringContainsString( AB_MCP_Transfer_View::own_text(), self::text( $html ), 'What no click takes, also where nothing else stays.' );
		$GLOBALS['ab_test_filters'] = array();
		add_filter( 'ab_mcp_site_edition', static fn(): string => 'pro' );
		$text = self::text( self::card( $transfer ) );
		self::assertStringContainsString( 'This button puts pages, posts and media live.', $text, 'The sentence stays where Pro runs and brings nothing of its own.' );
		self::assertStringNotContainsString( 'With Pro', $text );
		self::assertTrue( AB_MCP_Put_Live::admit( PutLivePageTestEntrance::class ) );
		try {
			$text = self::text( self::card( $transfer ) );
		} finally {
			AB_MCP_Put_Live::admit( null );
		}
		self::assertStringContainsString( 'This button puts pages, posts, media, design, plugins and settings live. You see what goes live before you confirm.', $text );
		self::assertStringNotContainsString( 'pages, posts and media live', $text );
		self::assertStringNotContainsString( 'With Pro', $text );
	}

	/**
	 * F2 of «Pro-Klick» (Pz, the sentences of the question). Prüft: with an
	 * entrance the question names the groups that go live as well, the new
	 * versions and what is removed by name (escaped), how many changes stay
	 * as they are with the way to «More settings» → «Takeover», and what
	 * Undo puts back, without Pz; one of each in the singular. Without an
	 * entrance, where Pro is offered, Pz as the small card about Pro (its
	 * bold line and «Get Pro»; Thomas 19.12. 23:42:49) and the same
	 * sentence of what stays; where Pro runs no Pz; with nothing that stays
	 * or would go neither sentence. While the click goes on, sentence 9
	 * counts what the entrance listed beside the pieces (p).
	 * Sentence 4 in its wording of 20.12. («… will not go live», Thomas
	 * 13:34:08), its link to «More settings» → «Takeover» kept.
	 * Sonst: red at d5c0219a, the question says nothing beside the pieces;
	 * red at 107682e2, Pz a line of small print with a link; red at
	 * 5c9d8bc8, sentence 4 in its old wording.
	 */
	public function testTheQuestionSaysWhatElseGoesLiveAndWhatStays(): void {
		$asks = static fn( array $over ): string => AB_MCP_Transfer_View::put_html( self::view( array( 'click' => self::click( array_replace( array( 'phase' => 'confirm', 'n' => 2, 'm' => 0 ), $over ) ) ) ) );
		$pro  = array(
			'groups' => array(
				'design'   => 3,
				'plugins'  => 2,
				'settings' => 4,
			),
			'new'    => array( 'Akismet', 'Astra <b>' ),
			'gone'   => array( 'Hello Dolly' ),
		);
		$html = $asks(
			array(
				'stay' => 5,
				'more' => 9,
				'pro'  => $pro,
			)
		);
		self::assertStringContainsString( 'Put this state live? 2 changes from the copy become visible to your visitors. Also going live: 3 design changes, 2 plugins, 4 settings. New versions go live for: Akismet, Astra <b>. Removed from the live site (kept in a backup): Hello Dolly. 5 changes will not go live. See why under More settings → Takeover. Undo puts files, plugins and the theme back. Some new things can stay, such as a new menu link or settings a plugin made when it was turned on. Yes, put live', self::text( $html ) );
		self::assertStringNotContainsString( 'Astra <b>', $html, 'Names escaped.' );
		self::assertStringNotContainsString( 'With Pro', self::text( $html ), 'No Pz with an entrance.' );
		self::assertMatchesRegularExpression( '#<p class="ab-note"><a href="\#[a-z-]+">5 changes will not go live\. See why under More settings → Takeover\.</a></p>#', $html );
		$one = array(
			'groups' => array(
				'design'   => 1,
				'plugins'  => 1,
				'settings' => 0,
			),
			'new'    => array(),
			'gone'   => array(),
		);
		self::assertStringContainsString(
			'visitors. Also going live: 1 design change, 1 plugin. 1 change will not go live. See why under More settings → Takeover. Undo puts',
			self::text(
				$asks(
					array(
						'stay' => 1,
						'pro'  => $one,
					)
				)
			)
		);

		// What both sites changed, of all that goes live: after the groups of the entrance, else as before.
		$both = '1 of them was also changed on the live site. The version from the copy replaces it there.';
		self::assertStringContainsString( 'visible to your visitors. Also going live: 1 design change, 1 plugin. ' . $both . ' Undo puts', self::text( $asks( array( 'm' => 1, 'pro' => $one ) ) ) );
		self::assertStringContainsString( '2 changes from the copy become visible to your visitors. ' . $both . ' Yes, put live', self::text( $asks( array( 'm' => 1 ) ) ) );

		// Without an entrance: Pz with «Get Pro» where Pro is offered.
		$html = $asks(
			array(
				'stay' => 3,
				'more' => 2,
			)
		);
		self::assertMatchesRegularExpression( '#<div class="ab-prohint"><p class="ab-prohint__line"><strong>With Pro, 2 of them go live with this button\.</strong></p><a class="ab-prohint__cta" href="https://checkout\.freemius\.com/[^"]+" target="_blank" rel="noopener">Get Pro#', $html, 'Pz as the small card about Pro: the bold line and «Get Pro».' );
		self::assertStringContainsString( '3 changes will not go live. See why under More settings → Takeover. With Pro, 2 of them go live with this button. Get Pro (opens in a new tab) Yes, put live', self::text( $html ), 'Right after the number «of them» points to.' );
		self::assertStringNotContainsString( 'Undo puts files', self::text( $html ) );
		self::assertStringContainsString( '1 change will not go live. See why under More settings → Takeover. With Pro, 1 of them goes live with this button.', self::text( $asks( array( 'stay' => 1, 'more' => 1 ) ) ) );
		self::assertStringNotContainsString( 'With Pro', self::text( $asks( array( 'more' => 1 ) ) ), 'Nothing before it that «of them» could mean.' );
		self::assertStringNotContainsString( 'With Pro', self::text( $asks( array( 'stay' => 3 ) ) ), 'Nothing would go with Pro: no Pz.' );
		$GLOBALS['ab_test_filters'] = array();
		add_filter( 'ab_mcp_site_edition', static fn(): string => 'pro' );
		$text = self::text(
			$asks(
				array(
					'stay' => 3,
					'more' => 2,
				)
			)
		);
		self::assertStringNotContainsString( 'With Pro', $text, 'Where Pro runs, no Pz.' );
		self::assertStringContainsString( '3 changes will not go live.', $text );
		$text = self::text( $asks( array() ) );
		self::assertStringNotContainsString( 'will not go live', $text );
		self::assertStringNotContainsString( 'Also going live', $text );

		// While the click goes on, sentence 9 counts p beside n.
		self::assertStringContainsString( 'Putting live… 3 of 14', self::text( AB_MCP_Transfer_View::put_html( self::view( array( 'click' => self::click( array( 'p' => 2 ) ) ) ) ) ) );
	}

	/**
	 * Punkt 2 of «bau-undo-ende» (Thomas 20.12.2026 16:06:35 «sätze ok»):
	 * three lists of listed() beside new and gone, on, off and theme. Prüft:
	 * the question says «Turned on: %s.», «Turned off: %s.» and «New theme:
	 * %s.» after new and gone, the names escaped; none of them where a list
	 * is empty or missing (a click kept before them); listed() of the
	 * entrance gives the three as it gives new and gone (texts; an empty
	 * one and what is no text left out); shown() passes them to the card.
	 * Sonst: red at 025f84e3, the three lists are dropped and no sentence
	 * names them.
	 */
	public function testTheQuestionSaysWhatIsTurnedOnOrOffAndTheNewTheme(): void {
		$asks = static fn( array $pro ): string => AB_MCP_Transfer_View::put_html( self::view( array( 'click' => self::click( array( 'phase' => 'confirm', 'n' => 2, 'm' => 0, 'pro' => $pro ) ) ) ) );
		$pro  = array(
			'groups' => array(
				'design'   => 0,
				'plugins'  => 3,
				'settings' => 0,
			),
			'new'    => array( 'Akismet' ),
			'gone'   => array( 'Hello Dolly' ),
			'on'     => array( 'Akismet', 'Jetpack <i>' ),
			'off'    => array( 'Classic Editor' ),
			'theme'  => array( 'Astra' ),
		);
		$html = $asks( $pro );
		self::assertStringContainsString( 'Also going live: 3 plugins. New versions go live for: Akismet. Removed from the live site (kept in a backup): Hello Dolly. Turned on: Akismet, Jetpack <i>. Turned off: Classic Editor. New theme: Astra. Undo puts', self::text( $html ) );
		self::assertStringNotContainsString( 'Jetpack <i>', $html, 'Names escaped.' );
		$text = self::text( $asks( array_replace( $pro, array( 'on' => array(), 'theme' => array() ) ) ) );
		self::assertStringContainsString( 'Hello Dolly. Turned off: Classic Editor. Undo puts', $text, 'An empty list says nothing.' );
		$text = self::text( $asks( array_diff_key( $pro, array_flip( array( 'on', 'off', 'theme' ) ) ) ) );
		self::assertStringContainsString( 'Hello Dolly. Undo puts', $text, 'A click kept before the three lists.' );
		foreach ( array( 'Turned on', 'Turned off', 'New theme' ) as $sentence ) {
			self::assertStringNotContainsString( $sentence, $text );
		}

		// listed() of the entrance gives them as new and gone.
		PutLivePageTestEntrance::$listed = array(
			'list'  => array( 'plugin|akismet' => array( 'kind' => 'environment' ) ),
			'new'   => array( 'Akismet' ),
			'on'    => array( 'Akismet', '', array( 'Jetpack' ), 7 ),
			'off'   => 'Classic Editor',
			'theme' => array( 'Astra' ),
		);
		self::assertTrue( AB_MCP_Put_Live::admit( PutLivePageTestEntrance::class ) );
		try {
			$listed = ( new ReflectionMethod( AB_MCP_Put_Live::class, 'listed' ) )->invoke( null, null );
		} finally {
			AB_MCP_Put_Live::admit( null );
		}
		self::assertSame( array( array( 'Akismet' ), array( 'Akismet', '7' ), array(), array( 'Astra' ) ), array( $listed['new'], $listed['on'] ?? null, $listed['off'] ?? null, $listed['theme'] ?? null ) );

		// shown() passes them to the card.
		$entry = array(
			'id'     => 'c0ffee00c0ffee00',
			'user'   => 3,
			'begun'  => time() - 10,
			'moved'  => time() - 5,
			'phase'  => 'confirm',
			'count'  => array(
				'n' => 2,
				'm' => 0,
			),
			'rounds' => array(),
			'print'  => self::PRINT,
			'pro'    => array_replace( $listed, array( 'list' => array() ) ) + ( new ReflectionMethod( AB_MCP_Put_Live::class, 'pro_blank' ) )->invoke( null ),
		);
		update_option( AB_MCP_Put_Live::OPTION, array( $entry ), false );
		$click = AB_MCP_Put_Live::shown()['click'];
		self::assertSame( array( 'Akismet', '7' ), $click['pro']['on'] ?? null );
		self::assertSame( array(), $click['pro']['off'] ?? null );
		self::assertSame( array( 'Astra' ), $click['pro']['theme'] ?? null );
	}

	/**
	 * A after Codex on 107682e2 (Pz and the sentence of what stays). Prüft:
	 * an entry that is no piece counts as a change of the copy only where
	 * its result shows one: a locked unit with nothing changed (counted)
	 * counts nothing, nor one read on one side only or only on the live
	 * site, nor an unclear pair; locked and differing, or only on the copy,
	 * it stays (1), as does what one site deleted and the other changed (the
	 * live site keeps its own); what a takeover writes would go with Pro (2). What
	 * changes without a person never counts (the steering, 23.12.2026): a
	 * table, a value of the server, the other files of the uploads (a page
	 * builder writes its styles there anew), an option of a plugin or one of
	 * WordPress without a field on its settings screens.
	 * Sonst: red at 107682e2, the unchanged table counts as a change that
	 * stays; red at dcfc8c83, a shop's own tables count on every copy.
	 */
	public function testOnlyAChangeTheCopyShowsCountsAsStaying(): void {
		$stayed = new ReflectionMethod( \AB_MCP_Transfer::class, 'stayed' );
		$entry  = static fn( string $action, ?string $result ): array => array(
			'kind'    => 'environment',
			'subtype' => 'mu_plugin',
			'ref'     => 'ab-it.php',
			'action'  => $action,
			'result'  => $result,
		);
		foreach ( array(
			array( 'locked', 'counted', 0 ),
			array( 'locked', 'not_compared', 0 ),
			array( 'locked', 'only_live', 0 ),
			array( 'locked', null, 0 ),
			array( 'choose', 'unclear', 0 ),
			array( 'locked', 'differs', 1 ),
			array( 'locked', 'only_staging', 1 ),
			array( 'locked', 'changed_on_staging', 1 ),
			array( 'none', 'equal', 0 ),
			array( 'keep', 'only_live', 0 ),
			array( 'keep', 'changed_live', 0 ),
			array( 'keep', 'deleted_on_staging', 0 ),
			array( 'keep', 'deleted_against_changed_live', 1 ),
			array( 'keep', 'deleted_live_changed_staging', 1 ),
			array( 'create', 'only_staging', 2 ),
			array( 'choose', 'conflict', 2 ),
		) as $one ) {
			self::assertSame( $one[2], $stayed->invoke( null, $entry( $one[0], $one[1] ) ), $one[0] . ' ' . (string) $one[1] );
		}
		$option = static fn( string $name ): array => array(
			'kind'    => 'option',
			'subtype' => '',
			'staging' => array( 'ref' => $name ),
			'action'  => 'take_over',
			'result'  => 'changed_on_staging',
		);
		self::assertSame(
			array( 0, 0, 0, 0, 0, 0, 2, 2 ),
			array_map(
				static fn( array $one ): int => $stayed->invoke( null, $one ),
				array(
					array( 'subtype' => 'table' ) + $entry( 'locked', 'differs' ),
					array( 'subtype' => 'files' ) + $entry( 'locked', 'differs' ),
					array( 'subtype' => 'host' ) + $entry( 'locked', 'differs' ),
					$option( 'woocommerce_version' ),
					$option( 'auto_update_core_major' ),
					$option( 'default_link_category' ),
					$option( 'permalink_structure' ),
					$option( 'blogdescription' ),
				)
			)
		);
	}

	/**
	 * Prüft, the two lines of the question by name: new, each piece that
	 * goes and is not on the live site, and what is new and goes with one,
	 * once, pages first; both, each conflict; of an entrance what says its
	 * line, by the name it gives. What only the copy changed, what cannot go
	 * and what gives no line is not in them. The card says them from the
	 * question it keeps, five names and the rest counted, escaped; a line
	 * without a name says nothing, and what both sites changed is counted
	 * then as before. What goes with a piece is no change that stays.
	 * Sonst: red at 4084c871, a person says «Yes» without knowing which page
	 * comes up on the live site and which one is replaced there.
	 */
	public function testTheQuestionNamesWhatIsNewAndWhatIsReplaced(): void {
		$named = static fn( string $kind, string $subtype, string $ref, string $live, string $name ): array => array( 'kind' => $kind, 'subtype' => $subtype, 'live' => $live, 'ref' => $ref, 'name' => $name, 'why' => 'row' );
		$part  = static fn( int $live, bool $goes = true, array $with = array() ): array => array( 'live' => $live, 'goes' => $goes, 'with' => $with );
		$put   = array(
			'goal'    => array( 'attachment|4' => $part( 0 ), 'post|1' => $part( 0, true, array( 'attachment|4', 'term|5', 'term|8' ) ), 'post|2' => $part( 2 ), 'post|3' => $part( 0, false ), 'post|6' => $part( 0 ) ),
			'set'     => array( 7 => array( 'key' => 'post|7' ) + $part( 7 ) ),
			'stays'   => array( 'post|6' => true ),
			'stay'    => 2,
			'names'   => array(
				'attachment|4' => $named( 'attachment', 'image/jpeg', '4', '0', '2026/10/team.jpg' ),
				'post|1'       => $named( 'post', 'page', '1', '0', 'Preise' ),
				'post|2'       => $named( 'post', 'page', '2', '2', 'nur-kopie' ),
				'post|3'       => $named( 'post', 'page', '3', '0', 'geht-nicht' ),
				'post|6'       => $named( 'post', 'page', '6', '0', 'bild-bleibt' ),
				'post|7'       => $named( 'post', 'page', '7', '0', 'team' ),
				'term|5'       => array( 'why' => 'pro' ) + $named( 'term', 'category', '5', '0', 'aktuell' ),
				'term|8'       => array( 'why' => 'pro' ) + $named( 'term', 'category', '8', '8', 'da' ),
			),
		);
		$list  = array(
			'plugin|akismet' => array( 'kind' => 'environment', 'subtype' => 'plugin', 'ref' => 'akismet', 'name' => 'Akismet', 'line' => 'new' ),
			'menu|3'         => array( 'kind' => 'menu', 'staging' => array( 'ref' => '3' ), 'name' => 'Haupt', 'line' => 'both' ),
			'menu|9'         => array( 'kind' => 'menu', 'name' => 'Ohne Zeile' ),
		);
		$in    = array( 'report' => array( 'done' => true, 'report_id' => 'r2', 'created' => 1000 ), 'unpaired' => array( 'put' => $put ) );
		$going = ( new ReflectionMethod( AB_MCP_Put_Live::class, 'going' ) )->invoke( null, $in, $list );
		$lines = ( new ReflectionMethod( AB_MCP_Put_Live::class, 'lines' ) )->invoke( null, $put, $going, $list );
		self::assertSame( array( 'post|1', 'attachment|4', 'term|5', 'plugin|akismet' ), array_keys( $lines['new'] ) );
		self::assertSame( array( 'post|7', 'menu|3' ), array_keys( $lines['both'] ) );
		self::assertSame( array( 'page “team”', 'menu “Haupt”' ), AB_MCP_Transfer_View::first_words( $lines['both'] ) );
		$is = ( new ReflectionMethod( AB_MCP_Put_Live::class, 'remains' ) )->invoke( null, $in, array() );
		self::assertSame( array( 2, array( 'post|3', 'post|6' ) ), array( $is['stay'], array_keys( $is['stays'] ) ), 'The two that do not go.' );

		$asks = static fn( array $over ): string => AB_MCP_Transfer_View::put_html( self::view( array( 'click' => self::click( array_replace( array( 'phase' => 'confirm', 'n' => 9 ), $over ) ) ) ) );
		$html = $asks( array( 'm' => 1, 'lines' => array( 'new' => array( 'n' => 8, 'words' => array( 'page “a<b>c”', 'image “d”' ) ), 'both' => array( 'n' => 1, 'words' => array( 'page “team”' ) ) ) ) );
		self::assertStringContainsString( '<p>New on your live site: page “a&lt;b&gt;c”, image “d” and 6 more.</p><p>Also changed on the live site: page “team”. The version from the copy replaces them there.</p>', $html );
		self::assertStringNotContainsString( 'of them', $html );
		self::assertStringContainsString( 'page “team” and 2 more. The version', $asks( array( 'm' => 3, 'lines' => array( 'both' => array( 'n' => 1, 'words' => array( 'page “team”' ) ) ) ) ), 'Those an entrance only counts.' );
		$text = self::text( $asks( array( 'm' => 1, 'lines' => array( 'new' => array( 'n' => 0, 'words' => array() ), 'both' => array( 'n' => 0, 'words' => array() ) ) ) ) );
		self::assertStringContainsString( '1 of them was also changed on the live site.', $text );
		self::assertStringNotContainsString( 'New on your live site', $text );
	}

	/**
	 * The lines of the question. Prüft: under «new» each new piece that goes,
	 * and a page under a new page that goes, and one under that; not one that
	 * waits for anything else, nor one an image holds up, nor what hangs
	 * under those. A new menu item an entrance names keeps this name, as the
	 * live site has none for it. A piece the question did not count among
	 * what goes does not go with the click; a click of a version before kept
	 * none.
	 * Sonst: red at e4ee57be, a page goes live with a later round and nobody
	 * named it, and the question says only «menu item».
	 */
	public function testTheQuestionNamesEveryNewThingThatGoes(): void {
		$goal  = static fn( bool $goes, array $after = array(), int $live = 0 ): array => array( 'live' => $live, 'goes' => $goes, 'after' => $after );
		$put   = array(
			'goal'  => array(
				'post|3' => $goal( false, array( 'post|2' ) ),
				'post|2' => $goal( false, array( 'post|1' ) ),
				'post|1' => $goal( true ),
				'post|4' => $goal( false ),
				'post|5' => $goal( false, array( 'post|4' ) ),
				'post|6' => $goal( true ),
				'post|7' => $goal( true, array(), 70 ),
			),
			'set'   => array(),
			'stays' => array( 'post|6' => true ),
			'names' => array(),
		);
		foreach ( array_keys( $put['goal'] ) as $key ) {
			$put['names'][ $key ] = array( 'kind' => 'post', 'subtype' => 'page', 'live' => '0', 'ref' => '', 'name' => 'x' );
		}
		$list  = array( 'menu_item|9' => array( 'kind' => 'menu_item', 'name' => 'Preise', \AB_MCP_Put_Live::LINE => 'new' ) );
		$going = ( new ReflectionMethod( \AB_MCP_Put_Live::class, 'going' ) )->invoke( null, array( 'unpaired' => array( 'put' => $put ) ), $list );
		$lines = ( new ReflectionMethod( \AB_MCP_Put_Live::class, 'lines' ) )->invoke( null, $put, $going, $list );
		self::assertEqualsCanonicalizing( array( 'post|1', 'post|2', 'post|3', 'menu_item|9' ), array_keys( $lines['new'] ) );
		self::assertSame( 'menu item “Preise”', AB_MCP_Transfer_View::change_word( $lines['new']['menu_item|9'] ) );

		$unnamed = static fn( ?array $goes ): bool => ( new ReflectionMethod( \AB_MCP_Put_Live::class, 'unnamed' ) )->invoke( null, array( 'goes' => $goes ), 'post|4' );
		self::assertSame( array( true, false, false ), array( $unnamed( array( 'post|1' => true ) ), $unnamed( array( 'post|4' => true ) ), $unnamed( null ) ) );
	}

	/**
	 * The one number of what a click brings. Prüft: a page under a new page
	 * brings its new pattern along as well; a page that is held, one an image
	 * holds up, one whose own file or whose image did not come along, and a
	 * conflict whose plan refuses it, for a rule of its own or for a file that
	 * did not come along, stay, with what would go with them; one
	 * another piece may set free goes; a page that waits for what an entrance
	 * lists goes. What goes with drafts alone is not seen, what a public page
	 * brings too is. The numbers add up to all there is.
	 * Sonst: the question promises what the click does not do, or a pattern
	 * goes live and nobody named it.
	 */
	public function testOneNumberSaysWhatAClickBrings(): void {
		$part  = static fn( string $kind, bool $goes, array $more = array() ): array => array( 'why' => 'row' === $kind ? 'row' : $kind, 'goes' => $goes ) + $more + array( 'live' => 0, 'with' => array(), 'after' => array() );
		$goal  = array(
			'post|1'       => $part( 'row', true ),
			'post|2'       => $part( 'row', false, array( 'after' => array( 'post|1' ), 'with' => array( 'post|20' ) ) ),
			'post|3'       => $part( 'row', false, array( 'with' => array( 'term|30' ) ) ),
			'post|4'       => $part( 'row', true, array( 'with' => array( 'term|30' ) ) ),
			'post|5'       => $part( 'row', true ),
			'attachment|6' => $part( 'row', true ),
			'post|7'       => $part( 'row', true ),
			'post|8'       => $part( 'row', true, array( 'with' => array( 'term|31', 'term|32' ) ) ),
			'post|9'       => $part( 'row', true, array( 'with' => array( 'term|32' ) ) ),
			'post|10'      => $part( 'row', false, array( 'after' => array( 'post|90' ), 'live' => 10 ) ),
		);
		$set   = array( 1 => array( 'key' => 'post|11' ) + $part( 'row', true ), 2 => array( 'key' => 'post|12' ) + $part( 'row', true ), 3 => array( 'key' => 'attachment|13' ) + $part( 'row', true ) );
		$names = array();
		foreach ( array( 'post|20' => 'pro', 'term|30' => 'pro', 'term|31' => 'pro', 'term|32' => 'pro', 'option|blogname' => 'pro' ) + array_fill_keys( array_merge( array_keys( $goal ), array( 'post|11', 'post|12', 'attachment|13' ) ), 'row' ) as $key => $why ) {
			$names[ $key ] = array( 'kind' => explode( '|', $key )[0], 'subtype' => '', 'live' => '0', 'ref' => explode( '|', $key )[1], 'name' => $key, 'why' => $why );
		}
		$refused = static fn( string $lock ): array => array( 'way' => 'refused', 'refused' => array( 'code' => 'ab_mcp_sync_locked', 'why' => array( 'lock' => $lock ) ) );
		$in      = array(
			'pieces'   => array( array( 'kind' => 'post', 'ref' => '5', 'refused' => array( 'code' => 'ab_mcp_sync_push_piece' ) ), array( 'kind' => 'attachment', 'ref' => '6', 'refused' => array( 'code' => 'ab_mcp_sync_media_missing' ) ), array( 'kind' => 'post', 'ref' => '1', 'refused' => null ) ),
			'unpaired' => array(
				'rows' => array( array( 'n' => 1, 'decide' => $refused( 'post:slug_collision' ) ), array( 'n' => 2, 'decide' => $refused( 'post:meta_refused' ) ), array( 'n' => 3, 'decide' => array( 'way' => 'refused', 'refused' => array( 'code' => 'ab_mcp_sync_push_nothing', 'why' => null ) ) ) ),
				'put'  => array(
					'goal'   => $goal,
					'set'    => $set,
					'rows'   => array( 1 => array( 'key' => 'post|11' ), 2 => array( 'key' => 'post|12' ), 3 => array( 'key' => 'attachment|13' ) ),
					'stays'  => array( 'post|4' => true ),
					'needs'  => array( 'post|7' => array( 'attachment|6' => 1 ), 'post|1' => array( 'attachment|60' => 2 ) ),
					'hidden' => array( 'post|8' => true, 'post|3' => true ),
					'unseen' => array( 'post|8' => true ),
					'stay'   => 5,
					'names'  => $names,
				),
			),
		);
		$going = ( new ReflectionMethod( \AB_MCP_Put_Live::class, 'going' ) )->invoke( null, $in, array( 'post|90' => array() ) );
		$goes  = array( 'post|1', 'post|2', 'post|8', 'post|9', 'post|10', 'post|11' );
		self::assertEqualsCanonicalizing( $goes, array_keys( $going['goes'] ) );
		self::assertEqualsCanonicalizing( array( 'post|20', 'term|31', 'term|32' ), array_keys( $going['brought'] ) );
		self::assertSame( array( 7, 9, 2, array( 'post|8', 'term|31' ), 2 ), array( $going['held'], $going['stay'], $going['hidden'], array_keys( $going['unseen'] ), $going['more'] ) );
		self::assertSame( count( $names ), count( $going['goes'] ) + count( $going['brought'] ) + $going['stay'] );
		$listed = ( new ReflectionMethod( \AB_MCP_Put_Live::class, 'going' ) )->invoke( null, $in, array( 'post|90' => array(), 'term|31' => array() ) );
		self::assertEqualsCanonicalizing( array( 'post|20', 'term|32' ), array_keys( $listed['brought'] ), 'What an entrance lists itself counts once.' );
	}

	/**
	 * What a late «Yes» is held against (binds()). Prüft: the number of the
	 * report alone changes nothing; each other thing the question gives does,
	 * also one added later, and each of what only its print holds (the things
	 * of its lines, what stays with its reason, the newest run, the source of
	 * the copy).
	 * Sonst: a «Yes» puts live what its question did not say.
	 */
	public function testAQuestionIsAnotherOneWhateverItSaysOtherwise(): void {
		$binds = static fn( array $question, array $more ): string => ( new ReflectionMethod( \AB_MCP_Put_Live::class, 'binds' ) )->invoke( null, $question, $more );
		$asked = array(
			'report_id' => 'a',
			'read'      => array( 'a', 0, 0 ),
			'count'     => array( 'n' => 2, 'm' => 1 ),
			'set'       => array( 'p5' => array( 'pair' => 5, 'hash' => 'h' ) ),
			'goal'      => array( 'post|7' => array( 'staging' => 's', 'with' => array( 'term|3' => 't' ), 'ref' => 7, 'live' => "\xff" ) ),
			'asks'      => 2,
			'goes'      => array( 'post|7' => true ),
			'hidden'    => 0,
			'unseen'    => array(),
			'stay'      => 3,
			'more'      => 1,
			'lines'     => array( 'new' => array( 'n' => 0, 'words' => array() ), 'both' => array( 'n' => 1, 'words' => array( 'page “Beide”' ) ) ),
			'pro'       => null,
		);
		$more  = array( array( array( 'post|7', 'post', 'both' ) ), array( 'option|blogname' => 'pro' ), 4, 'source' );
		$is    = $binds( $asked, $more );
		self::assertSame( $is, $binds( array_replace( $asked, array( 'report_id' => 'b', 'read' => array( 'b', 0, 0 ) ) ), $more ) );
		foreach ( array_diff( array_keys( $asked ), array( 'report_id', 'read' ) ) as $key ) {
			self::assertNotSame( $is, $binds( array_replace( $asked, array( $key => 'other' ) ), $more ), $key );
		}
		foreach ( array_keys( $more ) as $at ) {
			self::assertNotSame( $is, $binds( $asked, array_replace( $more, array( $at => 'other' ) ) ), (string) $at );
		}
		self::assertNotSame( $is, $binds( $asked + array( 'later' => 1 ), $more ) );
		// Another version whose bytes are no text either.
		self::assertNotSame( $is, $binds( array_replace_recursive( $asked, array( 'goal' => array( 'post|7' => array( 'live' => "\xfe" ) ) ) ), $more ) );
	}

	/**
	 * Prüft: the click takes a conflict that waits for the choice alone, not
	 * one with a lock of its own (an image a file of which is missing on the
	 * live site), though nothing else holds it.
	 * Sonst: red at fd6891ff, the question says that the version of the copy
	 * replaces it, and its plan refuses it.
	 */
	public function testAConflictWithALockOfItsOwnIsNoneTheClickTakes(): void {
		$goes = static fn( string $verdict ): bool => ( new ReflectionMethod( \AB_MCP_Transfer::class, 'can_go' ) )->invoke(
			null,
			array(
				'kind'    => 'attachment',
				'result'  => 'conflict',
				'single'  => array( 'action' => 'choose', 'verdict' => $verdict ),
				'sides'   => array( 'staging' => 'changed', 'live' => 'changed' ),
				'staging' => array( 'ref' => '7' ),
				'live'    => array( 'ref' => '7' ),
				'pair'    => array( 'id' => 5 ),
			)
		);
		self::assertSame( array( true, false ), array( $goes( 'waits' ), $goes( 'locked' ) ) );
	}

	/**
	 * Prüft: every setting a click can take live has a word on the card.
	 * Sonst: it says «setting “sticky_posts”».
	 */
	public function testEverySettingAClickTakesHasAWord(): void {
		foreach ( \AB_MCP_Sync_Option_Schema::EVERYDAY as $name ) {
			$word = AB_MCP_Transfer_View::change_word( array( 'kind' => 'option', 'subtype' => '', 'live' => '0', 'ref' => $name, 'name' => '' ) );
			self::assertTrue( '' !== $word && false === strpos( $word, $name ), $name . ': ' . $word );
		}
	}

	/**
	 * Why a change stays on the copy, one word for each reason, the first
	 * that holds. Prüft, each case the report can give: deleted on the live
	 * site; removed on the copy, only contents, never a widget area; a setting
	 * each website has for itself, also what a
	 * takeover could write, and the language of the site; what goes with Pro,
	 * not what waits for something else, nor what Pro leaves too (an older
	 * version of a plugin, one without a version, a language file changed on both sites, an area of
	 * widgets the live site does not have); different without a common state only
	 * where the person can decide it on the page; a setting of the theme;
	 * a plugin of which only the switch differs, never where its files stay; a
	 * plugin or theme, or which theme runs, changed on both sites, or different
	 * and nothing says where; a must-use plugin that is new or differs; a file
	 * of a translation the live site keeps its own of; anything else.
	 * Sonst: a person is told to do what does not help, or to remove on the
	 * live site what was never removed.
	 */
	public function testEachReasonAChangeStaysOnTheCopy(): void {
		$entry    = static fn( string $kind, string $action, ?string $result, array $more = array() ): array => $more + array( 'kind' => $kind, 'subtype' => '', 'action' => $action, 'result' => $result );
		$unit     = static fn( string $subtype, string $action, string $result, string $ref = 'x' ): array => array( 'kind' => 'environment', 'subtype' => $subtype, 'ref' => $ref, 'action' => $action, 'result' => $result );
		$page     = array( 'subtype' => 'page' );
		$set      = static fn( string $name ): array => array( 'staging' => array( 'ref' => $name ) );
		$versions = static fn( ?string $there, ?string $here, string $action, string $result ): array => $unit( 'plugin', $action, $result ) + array( 'staging' => array( 'version' => $there ), 'live' => array( 'version' => $here ) );
		$both     = array( 'single' => array( 'action' => 'choose' ), 'sides' => array( 'staging' => 'changed', 'live' => 'changed' ), 'staging' => array( 'ref' => '7' ), 'live' => array( 'ref' => '7' ), 'pair' => array( 'id' => 5 ) );
		foreach ( array(
			'a page deleted there'          => array( 'gone', $entry( 'post', 'keep', 'deleted_live_changed_staging', $page ), 1 ),
			'a plugin deleted there'        => array( 'gone', $unit( 'plugin', 'keep', 'deleted_live_changed_staging' ), 1 ),
			'a language file deleted there' => array( 'language', $unit( 'language', 'keep', 'deleted_live_changed_staging' ), 1 ),
			'a page removed'                => array( 'removed', $entry( 'post', 'locked', 'deleted_on_staging', $page ), 1 ),
			'an image removed, changed there' => array( 'removed', $entry( 'attachment', 'keep', 'deleted_against_changed_live' ), 1 ),
			'a menu removed'                => array( 'removed', $entry( 'menu', 'locked', 'deleted_on_staging' ), 1 ),
			'an area another theme took away' => array( '', $entry( 'widget_area', 'locked', 'deleted_on_staging' ), 1 ),
			'a category removed'            => array( '', $entry( 'term', 'locked', 'deleted_on_staging', array( 'subtype' => 'category' ) ), 1 ),
			'a plugin removed'              => array( 'pro', $unit( 'plugin', 'remove', 'deleted_on_staging' ), 2 ),
			'an area with a widget replaced' => array( '', $entry( 'widget_area', 'locked', 'changed_on_staging', array( 'pair' => array( 'id' => 5 ), 'staging' => array( 'ref' => 'sidebar-1', 'instances' => array( 'block-3' ) ) ) ), 1 ),
			'the permalinks'                => array( 'setting', $entry( 'option', 'pair', 'new_both', $set( 'permalink_structure' ) + array( 'proposal' => 'differs' ) ), 1 ),
			'the permalinks with a pair'    => array( 'setting', $entry( 'option', 'take_over', 'changed_on_staging', $set( 'permalink_structure' ) ), 2 ),
			'the language of the site'      => array( 'setting', $unit( 'core', 'none', 'differs', 'locale' ), 1 ),
			'the version of WordPress'      => array( '', $unit( 'core', 'none', 'differs', 'wordpress' ), 0 ),
			'the tagline'                   => array( 'pro', $entry( 'option', 'take_over', 'changed_on_staging', $set( 'blogdescription' ) ), 2 ),
			'a plugin older there'          => array( '', $versions( '1.2', '1.10', 'take_over', 'changed_on_staging' ), 2 ),
			'a plugin older there, both'    => array( 'both', $versions( '1.2', '1.10', 'choose', 'conflict' ), 2 ),
			'a plugin newer there'          => array( 'pro', $versions( '1.10', '1.2', 'take_over', 'changed_on_staging' ), 2 ),
			'a plugin changed on both'      => array( 'both', $versions( '1.2', '1.2', 'choose', 'conflict' ), 2 ),
			'a plugin without a version'    => array( '', $versions( null, null, 'take_over', 'changed_on_staging' ), 2 ),
			'one whose version is no number' => array( 'both', $versions( 'dev', 'dev', 'choose', 'conflict' ), 2 ),
			'a new plugin'                  => array( 'pro', $versions( '1.2', null, 'create', 'only_staging' ), 2 ),
			'a new one without a version'   => array( '', $versions( '', null, 'create', 'only_staging' ), 2 ),
			'an older plugin switched on'   => array( 'pro', $versions( '1.2', '1.10', 'switch', 'changed_on_staging' ), 2 ),
			'a language file of both'       => array( 'language', $unit( 'language', 'choose', 'conflict' ), 2 ),
			'a language file'               => array( 'pro', $unit( 'language', 'take_over', 'changed_on_staging' ), 2 ),
			'an area the live site lacks'   => array( '', $entry( 'widget_area', 'create', 'only_staging' ), 2 ),
			'a tagline the live site lacks' => array( '', $entry( 'option', 'create', 'only_staging', $set( 'blogdescription' ) ), 2 ),
			'the first additional CSS'      => array( '', $entry( 'custom_css', 'create', 'only_staging' ), 2 ),
			'a new category'                => array( 'pro', $entry( 'term', 'create', 'only_staging', array( 'subtype' => 'category' ) ), 2 ),
			'a menu item that waits'        => array( '', $entry( 'menu_item', 'waits', 'changed_on_staging' ), 2 ),
			'an unclear menu'               => array( '', $entry( 'menu', 'choose', 'unclear', $both ), 1 ),
			'an unclear page'               => array( 'unclear', $entry( 'post', 'choose', 'unclear', $page + $both ), 0 ),
			'one without a button'          => array( '', $entry( 'post', 'choose', 'unclear', $page + array( 'single' => array( 'action' => 'choose', 'held' => array( array( 'case' => 4 ) ) ) ) + $both ), 0 ),
			'a page new on both'            => array( '', $entry( 'post', 'pair', 'new_both', $page + array( 'proposal' => 'differs' ) ), 0 ),
			'a plugin that runs on one site' => array( 'switch', $unit( 'plugin', 'none', 'open' ) + array( 'differs' => array( 'activation' ), 'parts' => array( 'files' => 'equal', 'activation' => 'open' ) ), 1 ),
			'one the live site updated'     => array( 'switch', $unit( 'plugin', 'none', 'open' ) + array( 'differs' => array( 'files', 'activation' ), 'parts' => array( 'files' => 'changed_live', 'activation' => 'open' ) ), 1 ),
			'one whose files stay as well'  => array( 'differs', $unit( 'plugin', 'none', 'differs' ) + array( 'differs' => array( 'files', 'activation' ) ), 1 ),
			'one whose files have no base'  => array( 'differs', $unit( 'theme', 'none', 'open' ) + array( 'differs' => array( 'files' ), 'parts' => array( 'files' => 'open' ) ), 1 ),
			'one turned on here as well'    => array( 'differs', $unit( 'plugin', 'none', 'changed_live' ) + array( 'differs' => array( 'files', 'activation' ), 'parts' => array( 'files' => 'open', 'activation' => 'changed_live' ) ), 1 ),
			'another theme that runs'       => array( 'differs', $unit( 'theme_choice', 'none', 'differs' ) + array( 'differs' => array( 'activation' ) ), 1 ),
			'another one chosen on both'    => array( 'both', $unit( 'theme_choice', 'locked', 'conflict' ), 1 ),
			'a language file that differs'  => array( 'language', $unit( 'language', 'none', 'differs' ) + array( 'differs' => array( 'files' ) ), 1 ),
			'a file no takeover writes'     => array( 'file', $unit( 'upload', 'locked', 'only_staging' ) + array( 'locks' => array( array( 'key' => 'files:code_in_uploads' ) ) ), 1 ),
			'a file of the media library'   => array( '', $unit( 'upload', 'locked', 'only_staging' ) + array( 'locks' => array( array( 'key' => 'files:media_file' ) ) ), 1 ),
			'a must-use plugin'             => array( 'must_use', $unit( 'mu_plugin', 'none', 'differs' ) + array( 'differs' => array( 'files' ) ), 1 ),
			'a must-use plugin of both'     => array( 'must_use', $unit( 'mu_plugin', 'choose', 'conflict' ), 2 ),
			'a new must-use plugin'         => array( 'must_use', $unit( 'mu_plugin', 'create', 'only_staging' ), 2 ),
			'one locked for its files'      => array( 'both', $unit( 'plugin', 'locked', 'conflict' ) + array( 'differs' => array( 'files', 'activation' ), 'parts' => array( 'files' => 'conflict', 'activation' => 'open' ), 'locks' => array( array( 'key' => 'code:live_changed' ) ) ), 1 ),
			'a setting of the theme'        => array( 'theme', $entry( 'theme_mod', 'locked', 'changed_on_staging' ), 1 ),
			'a locked template'             => array( '', $entry( 'post', 'locked', 'changed_on_staging', array( 'subtype' => 'wp_template' ) ), 1 ),
		) as $case => $one ) {
			self::assertSame( $one[0], \AB_MCP_Transfer::why_stays( $one[1], $one[2] ), $case );
		}
		// WordPress updates itself on the live site: no change of the copy. A copy newer than the live site gives no report at all.
		self::assertSame( array( 0, 1 ), array( \AB_MCP_Transfer::stayed( $unit( 'core', 'none', 'differs', 'wordpress' ) ), \AB_MCP_Transfer::stayed( $unit( 'core', 'none', 'differs', 'locale' ) ) ) );
	}

	/**
	 * Prüft: whatever the report says of a plugin, a theme or the theme that
	 * runs, with AlphaBridge Pro or without, the list never tells the person
	 * to make the change of the copy on the live site without «If».
	 * Sonst: she brings there what a tool that copies a site did to the copy.
	 */
	public function testOfAPluginOrThemeTheListNeverSaysToMakeTheChangeAnyway(): void {
		$texts = array();
		$said  = new \ReflectionMethod( \AB_MCP_Transfer_View::class, 'stays_text' );
		foreach ( array_keys( \AB_MCP_Sync_Pairs::COPY_PARTS ) as $kind ) {
			foreach ( array_keys( \AB_MCP_Sync_Decision::UNIT_WORDS ) as $result ) {
				foreach ( array( 'none', 'keep', 'locked', 'choose', 'take_over', 'create', 'remove', 'switch', 'switch_theme' ) as $action ) {
					foreach ( array( array(), array( 'files' => 'open' ), array( 'files' => 'conflict' ), array( 'files' => 'changed_on_staging', 'activation' => 'open' ), array( 'files' => 'equal', 'activation' => 'open' ) ) as $parts ) {
						foreach ( array( array( '1.2', '1.10' ), array( '1.10', '1.2' ), array( null, null ) ) as list( $there, $here ) ) {
							$entry = array( 'kind' => 'environment', 'subtype' => $kind, 'ref' => 'x', 'result' => $result, 'action' => $action, 'parts' => $parts, 'differs' => array_keys( $parts ), 'staging' => array( 'version' => $there ), 'live' => array( 'version' => $here ) );
							$why   = \AB_MCP_Transfer::why_stays( $entry, \AB_MCP_Transfer::stayed( $entry ) );
							foreach ( array( $why, 'pro' === $why ? '' : $why ) as $one ) {
								$texts[ $one ][ $kind ] = $said->invoke( null, "$kind|x", array( 'kind' => $kind, 'subtype' => $kind, 'live' => 'x', 'ref' => 'x', 'name' => 'x', 'why' => $one ), array() );
							}
						}
					}
				}
			}
		}
		self::assertEqualsCanonicalizing( array( 'gone', 'removed', 'switch', 'both', 'differs', 'pro', 'language', '' ), array_keys( $texts ) );
		foreach ( $texts as $why => $of ) {
			self::assertStringNotContainsString( 'Please make this change directly on the live site.', implode( "\n", $of ), $why );
		}
		self::assertStringContainsString( 'The click does not take this along, so the live site stays as it is. If you changed it on the copy, do the same on the live site.', $texts['']['plugin'] );
	}

	/**
	 * Prüft: the files of the translations that stay are one line with their
	 * number under their sentence, on the card one of the changes as well.
	 * Sonst: the list names hundreds of files no person knows.
	 */
	public function testTheTranslationsThatStayAreOneLineWithTheirNumber(): void {
		$file   = static fn( string $ref, string $why ): array => array( 'kind' => 'language', 'subtype' => '', 'live' => '0', 'ref' => $ref, 'name' => '', 'why' => $why );
		$folded = new \ReflectionMethod( \AB_MCP_Put_Live::class, 'folded' );
		$lines  = $folded->invoke( null, array( 'language|a.mo' => $file( 'a.mo', 'language' ), 'plugin|x' => array( 'kind' => 'plugin', 'ref' => 'x', 'why' => 'both' ), 'language|b.mo' => $file( 'b.mo', 'language' ), 'language|c.mo' => $file( 'c.mo', 'pro' ), 'language|d.mo' => $file( 'd.mo', 'pro' ) ), array( 'language|d.mo' => true ) );
		self::assertSame( array( 2, null, 1, null ), array_map( static fn( array $one ): ?int => $one['files'] ?? null, array_values( $lines ) ), 'One the click takes stands for itself.' );
		$html = \AB_MCP_Transfer_View::stays_html( array( 'x' => reset( $lines ) ), array(), true );
		self::assertStringContainsString( 'These translations are not the same on both sites, and the click keeps those of the live site. WordPress updates translations by itself. If you translated something yourself on the copy, do the same on the live site.', $html );
		self::assertStringContainsString( '<li>2 translation files</li>', $html );
		self::assertStringNotContainsString( 'a.mo', $html );
	}

	/**
	 * Prüft: the files one round of a click brings stay under the limits of
	 * the run that writes them (two steps each) and of the fetching that
	 * brings them (the smallest order), with room beside them for the plugins,
	 * themes and contents of that round.
	 */
	public function testTheFilesOfOneRoundLeaveRoomInTheRunAndInItsFetching(): void {
		$files = \AB_MCP_Put_Live::$round_files;
		self::assertSame( \AB_MCP_Put_Live::ROUND_FILES, $files );
		self::assertGreaterThanOrEqual( 500, \AB_MCP_Sync_Run::MAX_STEPS - \AB_MCP_Sync_Run::FRAME - 2 * $files );
		self::assertGreaterThanOrEqual( 50, \AB_MCP_Sync_Proposal::MAX_PACKAGES - (int) ceil( $files / min( \AB_MCP_Sync_Pickup::FILE_UNITS ) ) );
	}

	/**
	 * Prüft: a file of the uploads of a type no takeover writes stands in the
	 * list by its name, under the sentence that asks for nothing where the
	 * person changed nothing: a theme writes such files by itself.
	 * Sonst: she is told to bring over by hand what the live site makes anew.
	 */
	public function testAFileNoTakeoverWritesStandsInTheListWithoutAnOrderToThePerson(): void {
		$one  = array( 'kind' => 'upload', 'subtype' => 'upload', 'live' => '', 'ref' => 'styles/post-7.css', 'name' => 'styles/post-7.css', 'why' => 'file' );
		$html = \AB_MCP_Transfer_View::stays_html( array( 'upload|styles/post-7.css' => $one ), array(), true );
		self::assertStringContainsString( 'The click does not take this along, so the live site stays as it is. If you changed it on the copy, do the same on the live site.', $html );
		self::assertStringContainsString( 'post-7.css', $html );
		self::assertStringNotContainsString( 'Please make this change directly', $html );
	}

	/**
	 * Prüft, an area of widgets counts as a change of the copy only where a
	 * visitor could see one: not the widgets in no area, nor an area empty on
	 * both sites, or empty on one and not there on the other. Where a side
	 * was not read (no list of its widgets), it counts as before.
	 * Sonst: the card names a change nobody finds, or keeps silent about one
	 * it could not read.
	 */
	public function testAnAreaOfWidgetsNobodySeesIsNoChange(): void {
		$side = static fn( ?array $ids, string $ref = 'footer-1' ): array => array( 'ref' => $ref, 'identity' => array( 'area' => $ref ), 'status' => 'z8' ) + ( null === $ids ? array() : array( 'instances' => $ids ) );
		$gone = array( 'ref' => 'footer-1' );
		foreach ( array(
			'the widgets in none'             => array( 0, 'take_over', 'changed_on_staging', $side( array( 'block-2' ), 'wp_inactive_widgets' ), $side( array( 'block-3' ), 'wp_inactive_widgets' ) ),
			'one of them removed'             => array( 0, 'locked', 'changed_on_staging', $side( array(), 'wp_inactive_widgets' ), $side( array( 'block-3' ), 'wp_inactive_widgets' ) ),
			'those of a theme that is gone'   => array( 0, 'create', 'only_staging', $side( array( 'block-2' ), 'orphaned_widgets_1' ), null ),
			'gone on the copy'                => array( 0, 'locked', 'deleted_on_staging', array( 'ref' => 'orphaned_widgets_1' ), $side( array( 'block-2' ), 'orphaned_widgets_1' ) ),
			'empty, not on the live site'     => array( 0, 'create', 'only_staging', $side( array() ), null ),
			'empty, gone from the live site'  => array( 0, 'keep', 'deleted_live_changed_staging', $side( array() ), $gone ),
			'empty there, gone from the copy' => array( 0, 'locked', 'deleted_on_staging', $gone, $side( array() ) ),
			'empty on both'                   => array( 0, 'pair', 'new_both', $side( array() ), $side( array() ) ),
			'filled on the copy'              => array( 2, 'take_over', 'changed_on_staging', $side( array( 'block-2' ) ), $side( array() ) ),
			'emptied on the copy'             => array( 1, 'locked', 'changed_on_staging', $side( array() ), $side( array( 'block-2' ) ) ),
			'new with a widget'               => array( 2, 'create', 'only_staging', $side( array( 'block-2' ) ), null ),
			'gone with its widget'            => array( 1, 'locked', 'deleted_on_staging', $gone, $side( array( 'block-2' ) ) ),
			'not read on the copy'            => array( 1, 'locked', 'conflict', $side( null ), $side( array() ) ),
			'not read on the live site'       => array( 1, 'locked', 'conflict', $side( array() ), $side( null ) ),
			'held on the live site'           => array( 1, 'locked', 'conflict', $side( array() ), array( 'held' => 'credential_name', 'ref_sha256' => str_repeat( 'a', 64 ) ) ),
		) as $case => $one ) {
			self::assertSame( $one[0], \AB_MCP_Transfer::stayed( array( 'kind' => 'widget_area', 'subtype' => '', 'action' => $one[1], 'result' => $one[2], 'proposal' => 'differs', 'staging' => $one[3], 'live' => $one[4] ) ), $case );
		}
	}

	/**
	 * Prüft, a menu something was removed from on the copy: it is one change
	 * with the names of what was removed, however many of its items changed
	 * there as well; a menu removed whole is one too. Where nothing proves
	 * that anything of it was removed, nothing says so. An item deleted on the
	 * live site keeps its own line, as one whose menu the report does not
	 * have, and what is no menu.
	 * Sonst: the items count beside their menu, and the person is told to
	 * remove each on its own.
	 */
	public function testAMenuCountsOnceWithWhatWasRemovedFromIt(): void {
		$named = static fn( string $kind, string $ref, string $why ): array => array( 'kind' => $kind, 'subtype' => '', 'live' => $ref, 'ref' => $ref, 'name' => '', 'why' => $why );
		$entry = static fn( string $kind, string $ref, string $result, array $live = array(), array $staging = array() ): array => array( 'kind' => $kind, 'subtype' => '', 'result' => $result, 'live' => array( 'ref' => $ref ) + $live, 'staging' => array( 'ref' => $ref ) + $staging );
		$of    = static fn( int $menu ): array => array( 'identity' => array( 'menus' => array( $menu ) ) );
		$locks = array(
			'menu_item|11' => $entry( 'menu_item', '11', 'deleted_on_staging', $of( 3 ) ),
			'menu_item|12' => $entry( 'menu_item', '12', 'changed_on_staging', $of( 3 ), $of( 3 ) ),
			'menu_item|13' => $entry( 'menu_item', '13', 'only_staging', array(), $of( 3 ) ),
			'menu_item|14' => $entry( 'menu_item', '14', 'deleted_live_changed_staging', array(), $of( 3 ) ),
			'menu|3'       => $entry( 'menu', '3', 'equal' ),
			'menu_item|21' => $entry( 'menu_item', '21', 'deleted_on_staging', $of( 4 ) ),
			'menu|4'       => $entry( 'menu', '4', 'deleted_on_staging' ),
			'menu_item|31' => $entry( 'menu_item', '31', 'deleted_on_staging', $of( 5 ) ),
			'menu|6'       => $entry( 'menu', '6', 'equal' ),
			'menu_item|61' => $entry( 'menu_item', '61', 'changed_on_staging', $of( 6 ), $of( 6 ) ),
		);
		$put = ( new ReflectionMethod( \AB_MCP_Transfer::class, 'in_menus' ) )->invoke(
			null,
			array(
				'stay'  => 9,
				'names' => array(
					'menu_item|11'    => $named( 'menu_item', '11', 'removed' ),
					'option|blogname' => $named( 'option', 'blogname', 'pro' ),
					'menu_item|12'    => $named( 'menu_item', '12', '' ),
					'menu_item|13'    => $named( 'menu_item', '13', '' ),
					'menu_item|14'    => $named( 'menu_item', '14', 'gone' ),
					'menu|4'          => $named( 'menu', '4', 'removed' ),
					'menu_item|21'    => $named( 'menu_item', '21', 'removed' ),
					'menu_item|31'    => $named( 'menu_item', '31', 'removed' ),
					'menu_item|61'    => $named( 'menu_item', '61', '' ),
				),
			),
			$locks
		);
		self::assertSame(
			array( 'menu|3' => 'part', 'option|blogname' => 'pro', 'menu_item|14' => 'gone', 'menu|4' => 'removed', 'menu_item|31' => 'removed', 'menu|6' => '' ),
			array_map( static fn( array $one ): string => $one['why'], $put['names'] )
		);
		self::assertSame( array( 'menu_item|11' ), array_map( static fn( array $one ): string => $one['kind'] . '|' . $one['ref'], $put['names']['menu|3']['parts'] ) );
		self::assertSame( array( 6, '3' ), array( $put['stay'], $put['names']['menu|3']['live'] ) );
	}

	/**
	 * A after Codex on ce0127a3 (sentence 4). Prüft: AlphaBridge itself in
	 * another version on the copy (the report: locked, own_differs) is a
	 * difference found and counts in sentence 4 (1); in the same version on
	 * both sites (same_value) it counts nothing.
	 * Sonst: red at ce0127a3, own_differs counts 0 and sentence 4 leaves it out.
	 */
	public function testAnotherVersionOfAlphaBridgeItselfCountsAsStaying(): void {
		$stayed = new ReflectionMethod( \AB_MCP_Transfer::class, 'stayed' );
		$entry  = static fn( string $action, string $result ): array => array(
			'kind'    => 'environment',
			'subtype' => 'plugin',
			'ref'     => 'alphabridge-mcp',
			'action'  => $action,
			'result'  => $result,
		);
		self::assertSame( 1, $stayed->invoke( null, $entry( 'locked', 'own_differs' ) ) );
		self::assertSame( 0, $stayed->invoke( null, $entry( 'none', 'same_value' ) ) );
	}

	/**
	 * Codex B at the end of P (20.12.). Prüft that the sentence on what the
	 * button puts live and the small card about Pro stand only with the
	 * button «Put this state live»: while another person puts live, and
	 * while the question stands, neither shows; with the button both do
	 * (put_button() the one test of put_html() and the card).
	 * Sonst: «This button puts …» under «Open the copy» and the wait, with
	 * no button.
	 */
	public function testWithoutTheButtonNeitherTheSentenceNorTheCardAboutPro(): void {
		foreach ( array(
			'another person' => self::view( array( 'other' => true ) ),
			'the question'   => self::view( array( 'click' => self::click( array( 'phase' => 'confirm' ) ) ) ),
		) as $case => $transfer ) {
			$html = self::card( $transfer );
			$text = self::text( $html );
			self::assertStringContainsString( 'Open the copy', $text, $case . ': the card stands.' );
			self::assertSame( 0, self::xpath( $html )->query( '//button[normalize-space(.)="Put this state live"]' )->length, $case . ': no button.' );
			self::assertFalse( AB_MCP_Transfer_View::put_button( $transfer ), $case );
			self::assertStringNotContainsString( 'This button puts pages, posts and media live.', $text, $case . ': no sentence.' );
			self::assertStringNotContainsString( AB_MCP_Transfer_View::own_text(), $text, $case );
			self::assertStringNotContainsString( 'With Pro', $text, $case . ': no card about Pro.' );
			self::assertStringNotContainsString( 'ab-prohint', $html, $case );
		}
		self::assertStringContainsString( 'Another person is putting this state live on this site. Wait until it is done, then reload this page.', self::text( self::card( self::view( array( 'other' => true ) ) ) ) );
		self::assertTrue( AB_MCP_Transfer_View::put_button( self::view() ), 'No click: the button.' );
		foreach ( array(
			'its click goes on'                => self::view( array( 'click' => self::click() ) ),
			'its click goes on beside another' => self::view( array( 'other' => true, 'click' => self::click( array( 'phase' => 'check' ) ) ) ),
		) as $case => $transfer ) {
			$html = self::card( $transfer );
			self::assertTrue( AB_MCP_Transfer_View::put_button( $transfer ), $case );
			self::assertSame( 1, self::xpath( $html )->query( '//button[normalize-space(.)="Put this state live"]' )->length, $case . ': the button.' );
			self::assertMatchesRegularExpression( '#<p class="ab-ready__small">This button puts pages, posts and media live\.</p><div class="ab-prohint">#', $html, $case . ': the sentence and the card about Pro under it.' );
		}
		self::assertFalse( AB_MCP_Transfer_View::put_button( array( 'put' => null ) ), 'Without put: no button.' );
	}

	/**
	 * R7 (E). Prüft, on a page where the chain of a round is open, the run
	 * of its piece is open and the fetching goes on: while the click of the
	 * person goes on, the form of «Put this state live» carries the only
	 * mark; without it the chain carries it as before.
	 * Sonst: two forms press themselves on one page.
	 */
	public function testWhileTheClickGoesOnOnlyItsFormCarriesTheMark(): void {
		$piece = array(
			'n'        => 1,
			'kind'     => 'post',
			'subtype'  => 'page',
			'ref'      => '101',
			'identity' => array( 'post_name' => 'seite-1' ),
			'action'   => 'create',
			'verdict'  => 'goes',
			'with'     => array(),
			'out'      => array(),
			'held'     => array(),
			'form'     => hash( 'sha256', 'form 1' ),
			'refused'  => null,
			'plan'     => array(
				'with'     => array(),
				'out'      => array(),
				'replaces' => false,
				'sizes'    => false,
				'retires'  => false,
			),
			'title'    => 'Seite 1',
			'status'   => 'draft',
			'result'   => null,
		);
		$in        = array(
			'report'   => array(
				'report_id' => 'r1',
				'created'   => 1762680000,
				'expires'   => 1762766400,
				'done'      => true,
			),
			'said'     => null,
			'packages' => null,
			'pieces'   => array( $piece, array_replace( $piece, array( 'n' => 2, 'ref' => '102' ) ) ),
			'next'     => null,
			'after'    => 0,
			'run'      => array(
				'run_id'    => 17,
				'state'     => 'open',
				'entry'     => 2,
				'report_id' => 'r1',
				'done'      => 2,
				'steps'     => 5,
				'halt'      => false,
				'error'     => null,
				'moved'     => time() - 30,
			),
			'pickup'   => array(
				'stage'    => 'done',
				'packages' => 3,
				'code'     => '',
				'way'      => null,
				'notes'    => array(),
			),
			'unpaired' => array(
				'same'   => 0,
				'live'   => 0,
				'count'  => 0,
				'rows'   => array(),
				'pieces' => 2,
			),
		);
		$in['all'] = AB_MCP_Transfer_All::choose( $in, 9 );
		$goes      = array();
		foreach ( $in['all']['goes'] as $k => $one ) {
			$goes[] = $one + array(
				'run'  => 0 === $k ? 0 : 17,
				'is'   => 0 === $k ? 'done' : '',
				'code' => '',
				'said' => '',
			);
		}
		update_option( AB_MCP_Transfer_All::OPTION, array( array_replace( $in['all'], array( 'goes' => $goes, 'user' => 3, 'begun' => time() - 90, 'moved' => time() - 60, 'held' => '', 'put' => 'c0ffee00c0ffee00' ) ) ), false );
		$chain = AB_MCP_Transfer_All::shown();
		self::assertTrue( $chain['open'] );
		$going = array(
			'stage'    => 'objects',
			'packages' => 2,
			'code'     => '',
			'notes'    => array(),
			'same'     => 0,
			'open'     => 0,
		);
		$page  = static function ( array $view ) use ( $going ): string {
			$html = AB_MCP_Transfer_View::put_html( $view );
			return $html . AB_MCP_Transfer_View::pickup_html( $going, $view, 'f1', 'k1' ) . AB_MCP_Transfer_View::html( $view );
		};
		$html  = $page( self::view( array( 'marks' => true, 'click' => self::click() ), array( 'entrance' => $in, 'chain' => $chain ) ) );
		self::assertSame( array( array( 'ab_mcp_put_live', self::click()['stand'] ) ), self::marks( $html ), self::text( $html ) );
		$html = $page( self::view( array(), array( 'entrance' => $in, 'chain' => $chain ) ) );
		self::assertSame( array( 'ab_mcp_transfer_all' ), array_column( self::marks( $html ), 0 ), 'Without a click that goes on, the chain carries it as before.' );
	}

	/** The undo of a click as AB_MCP_Put_Live::shown() gives it, with $over. */
	private static function undo( array $over = array() ): array {
		return array_replace(
			array(
				'can'      => true,
				'undone'   => 0,
				'open'     => false,
				'of'       => 0,
				'done'     => 0,
				'pending'  => 0,
				'held'     => false,
				'code'     => '',
				'changed'  => 0,
				'later'    => 0,
				'gone'     => 0,
				'rest'     => 0,
				'unread'   => 0,
				'findings' => 0,
				'moved'    => 0,
			),
			$over
		);
	}

	/** The card with the line of the click of the person, done (or $phase), with $undo. */
	private static function undo_card( array $undo, string $phase = 'done', bool $mine = true ): string {
		$line = self::click(
			array(
				'phase' => $phase,
				'done'  => 12,
				'ended' => 1766150000,
				'named' => array( 'About us' ),
				'undo'  => self::undo( $undo ),
			)
		);
		return AB_MCP_Transfer_View::put_html( self::view( array( 'click' => $line, 'marks' => ! empty( $undo['open'] ), 'line' => $line + array( 'mine' => $mine ) ) ) );
	}

	/**
	 * R7 (D, H3). Prüft «Undo» in the line of the click: the button for the
	 * person whose newest click it is, in one form whose nonce is bound to
	 * the print of the click, without a question; none for another person;
	 * with the only mark of the page while the Undo goes on; beside sentence
	 * 16 of a click that stopped, which no longer stands once its Undo is at
	 * its end, as it names «Undo»; after its end sentence 12 with the time and
	 * the line of the end from the numbers: sentence 14 only where all are
	 * 0, else for each number its sentence (15 for changed and later, 23,
	 * 25, 26 for unread, findings and what a held Undo did not take back),
	 * sentence 22 where another run held it, or that something else is being
	 * changed right now, then without 26 for what is left; sentences 17 and
	 * 21 no more.
	 * Sonst: red at f2095abd (no Undo in the line); at a9a1817a the line of a
	 * click that stopped still says «To take back what went live, click Undo.»
	 * under «undone at …».
	 */
	public function testTheLineOffersUndoAndSaysItsEndFromTheNumbers(): void {
		$html = self::undo_card( array() );
		$x    = self::xpath( $html );
		$form = $x->query( '//form[.//input[@name="action"][@value="ab_mcp_put_live_undo"]]' );
		self::assertSame( 1, $form->length, $html );
		self::assertSame( 'nonce-ab_mcp_put_live_undo_' . self::PRINT, $x->query( './/input[@name="_wpnonce"]', $form->item( 0 ) )->item( 0 )->getAttribute( 'value' ) );
		self::assertSame( self::PRINT, $x->query( './/input[@name="state"]', $form->item( 0 ) )->item( 0 )->getAttribute( 'value' ) );
		self::assertSame( array( 'Undo' ), array_map( static fn( $b ) => trim( $b->textContent ), iterator_to_array( $x->query( './/button', $form->item( 0 ) ) ) ) );
		self::assertStringContainsString( 'Put live ' . wp_date( 'Y-m-d H:i', 1766150000 ) . ' (12 changes) · Undo', self::text( $html ) );
		self::assertSame( array(), self::marks( $html ), 'No Undo goes on: no mark.' );
		self::assertSame( 0, self::xpath( self::undo_card( array(), 'done', false ) )->query( '//form[.//input[@value="ab_mcp_put_live_undo"]]' )->length, 'Another person sees the line without the button.' );
		self::assertSame( 0, self::xpath( self::undo_card( array( 'can' => false ) ) )->query( '//form[.//input[@value="ab_mcp_put_live_undo"]]' )->length, 'No run kept: no button.' );

		// While it goes on: its form carries the only mark.
		$html = self::undo_card( array( 'open' => true, 'can' => false, 'of' => 3, 'done' => 1, 'pending' => 2, 'moved' => time() - 5 ), 'undone' );
		$marks = self::marks( $html );
		self::assertCount( 1, $marks, $html );
		self::assertSame( 'ab_mcp_put_live_undo', $marks[0][0] );
		self::assertSame( 'go_on', self::xpath( $html )->query( '//form[@data-ab-auto]' )->item( 0 )->getAttribute( 'data-ab-auto-press' ) );
		self::assertStringNotContainsString( 'Undone', self::text( $html ) );

		// Beside sentence 16.
		$html = AB_MCP_Transfer_View::put_html( self::view( array( 'click' => self::click( array( 'stop' => true, 'undo' => self::undo() ) ) ) ) );
		self::assertStringContainsString( 'Stopped after 3 of 12 changes. To go on, click Put this state live. To take back what went live, click Undo. Undo', self::text( $html ) );
		self::assertSame( 1, self::xpath( $html )->query( '//form[.//input[@value="ab_mcp_put_live_undo"]]' )->length );
		foreach ( array( 'at its end' => 1766153600, 'stopped before it' => 0 ) as $case => $undone ) {
			$line = self::click( array( 'phase' => 'undone', 'stop' => true, 'done' => 3, 'ended' => 1766150000, 'undo' => self::undo( array( 'can' => 0 === $undone, 'undone' => $undone, 'findings' => 0 === $undone ? 1 : 0 ) ) ) );
			$text = self::text( AB_MCP_Transfer_View::put_html( self::view( array( 'click' => $line, 'line' => $line + array( 'mine' => true ) ) ) ) );
			self::assertSame( 0 === $undone, str_contains( $text, 'Stopped after 3 of 12 changes.' ), $case . ': ' . $text );
			self::assertSame( 0 === $undone, str_contains( $text, 'click Undo' ), $case . ': ' . $text );
			self::assertSame( 0 !== $undone, str_contains( $text, 'Undone. Your live site is as it was before.' ), $case . ': ' . $text );
		}

		// Its end from the numbers.
		$s14 = 'Undone. Your live site is as it was before.';
		// Its first request ended before it kept anything (every number 0, no end): nothing is said, the button goes on.
		$html = self::undo_card( AB_MCP_Transfer_All::undo_said( null ), 'undone' );
		self::assertStringNotContainsString( 'Undone', self::text( $html ) );
		self::assertSame( 1, self::xpath( $html )->query( '//form[.//input[@value="ab_mcp_put_live_undo"]]' )->length );
		$end = static fn( array $undo ): string => self::text( self::undo_card( $undo + array( 'can' => false, 'undone' => 1766153600, 'of' => 3, 'done' => 3 ), 'undone' ) );
		$text = $end( array() );
		self::assertStringContainsString( 'Put live ' . wp_date( 'Y-m-d H:i', 1766150000 ) . ' (12 changes) · undone at ' . wp_date( 'Y-m-d H:i', 1766153600 ) . ' ' . $s14, $text );
		self::assertStringNotContainsString( 'did not go live', $text, 'After the Undo no sentence 17.' );
		self::assertStringNotContainsString( 'About us', $text, 'After the Undo no sentence 21.' );
		self::assertSame( 0, self::xpath( self::undo_card( array( 'can' => false, 'undone' => 1766153600 ), 'undone' ) )->query( '//form[.//input[@value="ab_mcp_put_live_undo"]]' )->length );
		foreach ( array(
			'changed'  => array( array( 'changed' => 1 ), 'Undone, except for 1 change: it was edited on the live site since then and stays as it is.' ),
			'later'    => array( array( 'changed' => 1, 'later' => 1 ), 'Undone, except for 2 changes: they were edited on the live site since then and stay as they are.' ),
			'gone'     => array( array( 'gone' => 1 ), '1 change can no longer be undone, because its backup is gone. More settings → Takeover shows which one. Change it back by hand if needed.' ),
			'rest'     => array( array( 'rest' => 2 ), '2 new images stay on the live site. Before you delete them under Media, check whether you still need them.' ),
			'a file'   => array( array( 'rest' => 1, 'files' => 1 ), '1 new file stays on the live site. Before you delete it under Media, check whether you still need it.' ),
			'files'    => array( array( 'rest' => 3, 'files' => 1 ), '3 new files stay on the live site. Before you delete them under Media, check whether you still need them.' ),
			'one rest' => array( array( 'rest' => 1 ), '1 new image stays on the live site. Before you delete it under Media, check whether you still need it.' ),
			'unread'   => array( array( 'unread' => 1 ), '1 change could not be fully undone. More settings → Takeover shows which one and what to do.' ),
			'findings' => array( array( 'findings' => 2 ), '2 changes could not be fully undone. More settings → Takeover shows which ones and what to do.' ),
			'held'     => array( array( 'undone' => 0, 'held' => true, 'code' => 'ab_mcp_sync_revert_changed', 'pending' => 1, 'done' => 2 ), '1 change could not be fully undone. More settings → Takeover shows which one and what to do.' ),
			'open run' => array( array( 'undone' => 0, 'held' => true, 'code' => 'ab_mcp_sync_run_open', 'pending' => 1, 'done' => 2 ), 'Undo is on hold: another takeover is still open on this site. Go on with it or abort it under More settings → Takeover. Then click Undo again.' ),
		) as $case => $one ) {
			$text = $end( $one[0] );
			self::assertStringContainsString( $one[1], $text, $case );
			self::assertStringNotContainsString( $s14, $text, $case . ': sentence 14 only where every number is 0.' );
		}
		self::assertStringNotContainsString( 'could not be undone', $end( array( 'undone' => 0, 'held' => true, 'code' => 'ab_mcp_sync_run_open', 'pending' => 1, 'done' => 2 ) ), 'Sentence 22, not 26, where another run holds it.' );
		self::assertStringContainsString( '· Undo', $end( array( 'undone' => 0, 'held' => true, 'code' => 'ab_mcp_sync_run_open', 'pending' => 1, 'done' => 2, 'can' => true ) ), 'A held Undo keeps its button.' );
		$busy = $end( array( 'undone' => 0, 'held' => true, 'code' => 'ab_mcp_sync_run_busy', 'pending' => 2, 'done' => 1, 'can' => true ) );
		self::assertStringContainsString( '· Undo Undo is on hold: AlphaBridge is still busy with something else on this site. Click Undo again in a moment.', $busy );
		self::assertStringNotContainsString( 'could not be fully undone', $busy, 'Nothing failed.' );
		// Held before it read its runs (a run of the click that abort() did not close): every run is left (sentence 26).
		$held = AB_MCP_Transfer_All::undo_said( array( 'held' => 'held', 'code' => 'ab_mcp_sync_run_state', 'runs' => array(), 'left' => 3, 'moved' => time() ) );
		self::assertSame( array( false, true, 3 ), array( $held['open'], $held['held'], $held['pending'] ) );
		self::assertStringContainsString( '3 changes could not be fully undone.', $end( array_intersect_key( $held, array_flip( array( 'held', 'code', 'pending' ) ) ) + array( 'undone' => 0, 'done' => 0, 'of' => 0 ) ) );
		foreach ( array( 'Fetch the state from staging', 'Put all live', 'Undo all' ) as $name ) {
			self::assertStringNotContainsString( $name, $end( array( 'changed' => 1, 'gone' => 1, 'rest' => 1, 'unread' => 1 ) ), 'H3' );
		}
	}

	/**
	 * What undo_said() counts for the Undo of a click with one run of the
	 * code, run 7, as Pro keeps it (its units under code.units, no
	 * objects): the plugins alpha and beta, each staged (2, 4) and swapped
	 * (3, 5); its way back, run 8, took back the steps $back, each done.
	 * A stage changes nothing of the site (AB_MCP_Sync_Code_Stage); here
	 * the way back has no step for it, as for a step without a way back of
	 * its own.
	 *
	 * @param int[]         $back  The seqs of run 7 its way back took back.
	 * @param string[]|null $later What the plan of the Undo left out of run 7, by key; null for an Undo an older version kept, which does not say.
	 * @return array{0:array,1:array} undo_said() and the result of run 7.
	 */
	private static function undo_of_code( array $back, ?array $later = array() ): array {
		$unit  = static fn( int $seq, string $op, string $ref, int $n ): array => array(
			'seq'          => $seq,
			'op'           => $op,
			'stage_seq'    => 'swap' === $op ? $seq - 1 : null,
			'n'            => $n,
			'kind'         => 'plugin',
			'ref'          => $ref,
			'unit_op'      => 'update',
			'pair_id'      => null,
			'pair_hash'    => null,
			'staging_hash' => str_repeat( 'b', 64 ),
			'version'      => array(
				'staging' => '2.0.0',
				'live'    => '1.0.0',
			),
			'runs'         => true,
			'accept'       => false,
		);
		$step  = static fn( int $run, int $seq, string $op, array $parts = array() ): array => array(
			'run_id'      => (string) $run,
			'seq'         => (string) $seq,
			'pair_id'     => null,
			'op'          => $op,
			'phase'       => '3',
			'depends'     => null,
			'state'       => 'done',
			'parts'       => array() === $parts ? null : \AB_MCP_Sync_Canon::encode( $parts ),
			'pair_before' => null,
			'result'      => null,
			'time'        => '1766150000',
		);
		$db    = new PutLivePageRunsWpdb();
		$db->runs[7]  = array(
			'run_id'     => '7',
			'type'       => 'push',
			'state'      => 'closed_done',
			'keep_until' => '0',
			'plan'       => \AB_MCP_Sync_Canon::encode(
				array(
					'report_id' => 'r1',
					'objects'   => array(),
					'code'      => array(
						'env'      => array(),
						'packages' => array(),
						'units'    => array( $unit( 2, 'stage', 'alpha', 1 ), $unit( 3, 'swap', 'alpha', 1 ), $unit( 4, 'stage', 'beta', 2 ), $unit( 5, 'swap', 'beta', 2 ) ),
					),
				)
			),
		);
		$db->steps[7] = array( $step( 7, 1, 'check' ), $step( 7, 2, 'write' ), $step( 7, 3, 'write' ), $step( 7, 4, 'write' ), $step( 7, 5, 'write' ) );
		$db->runs[8]  = array(
			'run_id'     => '8',
			'type'       => 'revert',
			'state'      => 'closed_reverted',
			'keep_until' => '0',
			'plan'       => \AB_MCP_Sync_Canon::encode( array( 'reverts' => array( 7 ) ) ),
		);
		$db->steps[8] = array();
		foreach ( array_values( $back ) as $i => $seq ) {
			$db->steps[8][] = $step(
				8,
				$i + 1,
				'revert',
				array(
					'forward_run' => 7,
					'forward_seq' => $seq,
				)
			);
		}
		$status          = new ReflectionProperty( \AB_MCP_Sync_Schema::class, 'status' );
		$GLOBALS['wpdb'] = $db;
		$status->setValue(
			null,
			array(
				'available' => true,
				'reason'    => null,
			)
		);
		try {
			$said = AB_MCP_Transfer_All::undo_said(
				array(
					'runs'   => array(
						array(
							'run' => 7,
							'way' => 8,
							'is'  => 'back',
						) + ( null === $later ? array() : array( 'later' => $later ) ),
					),
					'held'   => '',
					'code'   => '',
					'gone'   => 0,
					'unread' => 0,
					'later'  => 0,
					'moved'  => 1766153600,
				)
			);
			$result = \AB_MCP_Transfer::result( \AB_MCP_Sync_Run::get( 7 ) + array( 'kept' => true ) );
		} finally {
			$status->setValue( null, null );
			$GLOBALS['wpdb'] = new \AbTestSyncWpdb();
		}
		return array( $said, $result );
	}

	/** The end of the Undo of a click in its line, from what undo_said() counted. */
	private static function undo_end_of( array $said ): string {
		return self::text( self::undo_card( array_intersect_key( $said, self::undo() ) + array( 'can' => false, 'undone' => 1766153600 ), 'undone' ) );
	}

	/**
	 * (a) of «bau-undo-code», the case of the named limit (c) at free#208
	 * (Pro K4/K4b, accept_back()). Prüft the Undo of a click whose
	 * run of the code wrote the plugins alpha and beta, while a later run
	 * wrote alpha again: the way back takes back only beta and leaves alpha
	 * out. undo_said() counts alpha as a change (changed 1, by the name of
	 * its unit), as the plan of the Undo left it out, and the line says
	 * sentence 15, not 14. An Undo an older version kept does not say what
	 * its plan left out: alpha could not be fully undone (sentence 26).
	 * Sonst: red at 025f84e3, a run of the code has no objects, so its
	 * result names nothing; the line says «Your live site is as it was
	 * before», though alpha stays as the later run wrote it.
	 */
	public function testAPluginALaterRunWroteAgainIsNotSaidAsUndone(): void {
		list( $said, $result ) = self::undo_of_code( array( 5 ), array( 'unit:plugin alpha' ) );
		$text                  = self::undo_end_of( $said );
		self::assertStringContainsString( 'Undone, except for 1 change: it was edited on the live site since then and stays as it is.', $text );
		self::assertStringNotContainsString( 'Undone. Your live site is as it was before.', $text );
		self::assertSame( array( 1, 0, 0, 0 ), array( $said['changed'], $said['rest'], $said['findings'], $said['pending'] ) );
		self::assertSame( array( 'plugin alpha' ), array_values( array_unique( $result['written'] ) ), 'Alpha by the name of its unit, beta taken back.' );
		self::assertSame( array( 'plugin beta' ), array_values( array_unique( $result['back'] ) ) );
		self::assertSame( array( 'partly', null, array(), null, '', 0 ), array( $result['state'], $result['link'], $result['with'], $result['along'], $result['own_rest'], $result['images'] ), 'No live link, nothing made with it, no image.' );
		$said = self::undo_of_code( array( 5 ), null )[0];
		self::assertSame( array( 0, 1 ), array( $said['changed'], $said['findings'] ), 'Not known why it stays.' );
		self::assertStringContainsString( '1 change could not be fully undone.', self::undo_end_of( $said ) );
	}

	/**
	 * (b) of «bau-undo-code». Prüft the Undo of the same run of the code
	 * whose way back took back both plugins: their swaps, not their stages,
	 * which change nothing of the site and here have no step of the way
	 * back of their own.
	 * undo_said() counts no change, and the line says sentence 14.
	 * Sonst: a stage, done and never taken back, would stay «written» after
	 * the whole Undo, and the line would say sentence 15 for two plugins
	 * that are as they were before.
	 */
	public function testPluginsTakenBackWholeAreSaidAsUndone(): void {
		list( $said, $result ) = self::undo_of_code( array( 5, 3 ) );
		$text                  = self::undo_end_of( $said );
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', $text );
		self::assertStringNotContainsString( 'Undone, except for', $text );
		self::assertSame( array( 0, 0, 0, 0 ), array( $said['changed'], $said['rest'], $said['findings'], $said['pending'] ) );
		self::assertSame( array(), $result['written'] );
	}

	/**
	 * B1 and B6 after Codex at the end of P. Prüft the card while no report
	 * is done and the fetch of the pair is not (the fetching for the next
	 * round rests unfinished): an Undo of the person that goes on keeps its
	 * form with the mark, one that stopped keeps its button; and the answer
	 * of a step that failed (the first fetching of a click) stands in the
	 * card, which without it is not there.
	 * Sonst: red at b20d9d40, the card is gone in each case.
	 */
	public function testTheCardStaysForAnUndoAndForTheAnswerOfAStep(): void {
		$none = array( 'report' => array( 'done' => false ) );
		$line = self::click(
			array(
				'phase' => 'undone',
				'done'  => 2,
				'ended' => 1766150000,
				'undo'  => self::undo( array( 'open' => true, 'can' => false, 'of' => 2, 'done' => 1, 'pending' => 1, 'moved' => time() - 5 ) ),
			)
		);
		$html = self::card( self::view( array( 'click' => $line, 'marks' => true, 'line' => $line + array( 'mine' => true ) ), $none ) );
		self::assertSame( array( 'ab_mcp_put_live_undo' ), array_column( self::marks( $html ), 0 ), $html );
		$line['undo'] = self::undo( array( 'held' => true, 'pending' => 1, 'of' => 2, 'done' => 1 ) );
		$html         = self::card( self::view( array( 'click' => $line, 'line' => $line + array( 'mine' => true ) ), $none ) );
		self::assertSame( 1, self::xpath( $html )->query( '//form[.//input[@value="ab_mcp_put_live_undo"]]' )->length, $html );

		self::assertSame( '', self::card( self::view( array(), $none ) ), 'No answer, no done report: no card.' );
		$said = 'The staging site did not answer in time, or it sent this site elsewhere: check its address and https on the page AlphaBridge → Staging, then try again.';
		$m    = new ReflectionMethod( AB_MCP_Admin::class, 'copy_ready_html' );
		$html = (string) $m->invoke( new AB_MCP_Admin(), self::view( array(), $none ), array( 'partner_url' => 'https://staging.example.com' ), $said, false );
		self::assertStringContainsString( $said, self::text( $html ) );
	}

	/**
	 * The card without a done report, where only «Undo» is left. Prüft: the
	 * line of the newest click, or of the one before it whose «Undo» holds,
	 * alone: neither the sentence of its stop nor what waits, which name the
	 * button for a new click; nothing for another person; the end of an «Undo»
	 * only on the page its last step opens.
	 * Sonst: red at e7588c64, no card.
	 */
	public function testWithoutADoneReportTheCardHoldsOnlyUndo(): void {
		$card = static function ( array $put, bool $stepped = false ): string {
			$m = new ReflectionMethod( AB_MCP_Admin::class, 'copy_ready_html' );
			return (string) $m->invoke( new AB_MCP_Admin(), self::view( $put, array( 'report' => null ) ), array( 'partner_url' => 'https://staging.example.com' ), '', true, $stepped );
		};
		$line = self::click(
			array(
				'phase' => 'done',
				'stop'  => true,
				'named' => array( 'About' ),
				'ended' => 1766150000,
				'undo'  => self::undo(),
			)
		);
		$html = $card( array( 'click' => $line, 'line' => $line + array( 'mine' => true ) ) );
		self::assertMatchesRegularExpression( '/^Put live \S+ \S+ \(3 changes\) · Undo$/', self::text( $html ) );
		self::assertSame( 1, self::xpath( $html )->query( '//form' )->length, $html );
		self::assertSame( '', $card( array( 'click' => null, 'line' => $line + array( 'mine' => false ) ) ), 'Of another person.' );

		$none = self::click( array( 'id' => 'beef', 'phase' => 'done', 'done' => 0, 'ended' => 1766160000, 'undo' => self::undo( array( 'can' => false ) ) ) );
		$back = array( 'mine' => true, 'back' => true ) + $line;
		$html = $card( array( 'click' => $none, 'line' => $none + array( 'mine' => true ), 'back' => $back ) );
		self::assertMatchesRegularExpression( '/^Put live \S+ \S+ \(3 changes\) · Undo$/', self::text( $html ), 'The click before one that wrote nothing.' );

		$asks = self::click( array( 'id' => 'beef', 'phase' => 'confirm', 'rests' => true ) );
		self::assertSame( $html, $card( array( 'click' => $asks, 'line' => $back ) ), 'Beside a question that rests as well: no button for a new click.' );
		self::assertSame( '', $card( array( 'click' => $asks ) ) );

		$line = array( 'phase' => 'undone', 'undo' => self::undo( array( 'can' => false, 'undone' => 1766153600, 'of' => 2, 'done' => 2 ) ) ) + $line;
		$put  = array( 'click' => $line, 'line' => $line + array( 'mine' => true ) );
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', self::text( $card( $put, true ) ) );
		self::assertSame( '', $card( $put ) );
	}

	/**
	 * Prüft, on the live site whose copy is not connected any more (K1): no
	 * button «Put this state live» and no question of one, nothing that says
	 * the copy is ready; the answer of the last step stays, and «Undo» of an
	 * earlier click; a click that is putting live right now, or stopped half
	 * way, keeps its card to its end.
	 * Sonst: the person starts what cannot work, loses her way back, or a
	 * takeover stands still half way.
	 */
	public function testWhileTheCopyIsNotConnectedNothingNewGoesLive(): void {
		$this->paired();
		$this->anchored();
		$this->on( 'live' );
		$print = \AB_MCP_Sync_Anchor::pair_print();
		update_option( \AB_MCP_Sync_Pickup::OPTION, array( 'user' => 3, 'pair' => $print, 'stage' => 'done', 'packages' => array(), 'code' => '', 'at' => time() ), false );
		$lost = static fn( string $code ) => update_option( \AB_MCP_Sync_Pickup::OPTION_BOARD, array( 'pair' => $print, 'asked' => time(), 'code' => $code, 'unclear' => false, 'points_unclear' => false, 'at' => 0, 'board' => null, 'share_password' => '' ), false );
		$card = static function ( array $put, string $said = '' ): string {
			$m = new ReflectionMethod( AB_MCP_Admin::class, 'copy_ready_html' );
			return (string) $m->invoke( new AB_MCP_Admin(), self::view( $put ), array( 'partner_url' => 'https://staging.example.com' ), $said, false );
		};
		$done = self::click( array( 'phase' => 'done', 'ended' => 1766150000, 'undo' => self::undo() ) );
		$done = array( 'click' => $done, 'line' => $done + array( 'mine' => true ) );
		$asks = array( 'click' => self::click( array( 'phase' => 'confirm' ) ) );
		$more = static fn(): string => AB_MCP_Transfer_View::html( self::view( array(), array( 'entrance' => array( 'report' => array( 'done' => true, 'created' => 1766150000, 'report_id' => 'r1' ), 'pieces' => array(), 'next' => null ) ) ) );
		$lost( 'no_answer' );
		self::assertStringContainsString( 'use Put this state live above', $more() );
		foreach ( array( $card( array() ), $card( $done ) ) as $html ) {
			self::assertStringContainsString( 'Put this state live', $html );
		}
		foreach ( array( 'key', 'role' ) as $code ) {
			$lost( $code );
			self::assertSame( array( '', '' ), array( $card( array() ), $card( $asks ) ), $code );
			self::assertMatchesRegularExpression( '/^Put live \S+ \S+ \(3 changes\) · Undo$/', self::text( $card( $done ) ), $code );
			$html = $card( $done, 'The answer of the step.' );
			self::assertMatchesRegularExpression( '/^The answer of the step. Put live \S+ \S+ \(3 changes\) · Undo$/', self::text( $html ), $code );
			foreach ( array( array(), array( 'stop' => true, 'held' => 'x', 'undo' => self::undo() ) ) as $over ) {
				self::assertStringContainsString( 'ab-ready__put', $card( array( 'click' => self::click( $over ) ) ), $code . ': half way.' );
			}
			self::assertStringNotContainsString( 'use Put this state live above', $more() );
		}
	}

	/**
	 * Prüft (K1): a click that stopped half way because the copy was not
	 * connected any more says so while that holds; once the copy is connected
	 * again, only how far it went and how to go on. Every other cause stays
	 * as it was kept.
	 * Sonst: beside a copy that is connected the card asks to connect it.
	 */
	public function testAStoppedClickNamesTheLostConnectionOnlyWhileItHolds(): void {
		$this->paired();
		$this->anchored();
		$this->on( 'live' );
		$board = array( 'pair' => \AB_MCP_Sync_Anchor::pair_print(), 'asked' => time(), 'code' => 'key', 'unclear' => false, 'points_unclear' => false, 'at' => 0, 'board' => null, 'share_password' => '' );
		$gone  = \AB_MCP_Sync_Pickup::said( 'key' )->get_error_message();
		$card  = static function ( string $held ): string {
			$click = array( 'id' => 'c0ffee00c0ffee00', 'user' => 3, 'phase' => 'take', 'stop' => true, 'held' => $held, 'moved' => time() - 60, 'count' => array( 'n' => 3, 'm' => 0 ), 'rounds' => array() );
			update_option( AB_MCP_Put_Live::OPTION, array( $click ), false );
			$put = AB_MCP_Put_Live::shown();
			self::assertSame( 'take', $put['click']['phase'] );
			return self::text( AB_MCP_Transfer_View::put_html( self::view( $put ) ) );
		};
		update_option( \AB_MCP_Sync_Pickup::OPTION_BOARD, $board, false );
		self::assertStringContainsString( 'Stopped after 0 of 3 changes. ' . $gone . ' To go on, click Put this state live.', $card( $gone ) );
		delete_option( \AB_MCP_Sync_Pickup::OPTION_BOARD );
		self::assertStringContainsString( 'Stopped after 0 of 3 changes. To go on, click Put this state live.', $card( $gone ) );
		$other = \AB_MCP_Sync_Pickup::said( 'no_permit' )->get_error_message();
		self::assertStringContainsString( 'Stopped after 0 of 3 changes. ' . $other . ' To go on, click Put this state live.', $card( $other ) );
	}

	/**
	 * P2-B1 of Prüfstelle 2 of P. Prüft a fetching of the click that fails
	 * with a sentence naming «Fetch the state from staging» (the staging
	 * site no longer knows the fetch), while no report is done: the card
	 * stays and says, as a link, that why and what to do are under «More
	 * settings» → «Takeover», without the name of the button; sentence 16
	 * with such a cause says the same, as a link, in place of the cause.
	 * Sonst: red at 5d8e8b71, the card is gone and sentence 16 has no way
	 * to the cause.
	 */
	public function testAFetchingThatNamesTheFetchButtonKeepsTheCardAndPointsToTakeover(): void {
		$none  = array( 'report' => array( 'done' => false ) );
		$said  = \AB_MCP_Sync_Pickup::said( 'unknown' )->get_error_message();
		$where = 'Why, and what to do, is under More settings → Takeover.';
		self::assertStringContainsString( 'Fetch the state from staging', $said );
		$m    = new ReflectionMethod( AB_MCP_Admin::class, 'copy_ready_html' );
		$html = (string) $m->invoke( new AB_MCP_Admin(), self::view( array(), $none ), array( 'partner_url' => 'https://staging.example.com' ), $said, false );
		self::assertStringContainsString( $where, self::text( $html ), 'The card stays for the answer.' );
		self::assertSame( '#ab-staging-transfer', self::xpath( $html )->query( '//a[contains(., "Why, and what to do")]' )->item( 0 )?->getAttribute( 'href' ), $html );
		self::assertStringNotContainsString( 'Fetch the state from staging', self::text( $html ), 'H3' );

		$html = AB_MCP_Transfer_View::put_html( self::view( array( 'click' => self::click( array( 'stop' => true, 'held' => $said, 'undo' => self::undo() ) ) ) ) );
		self::assertStringContainsString( 'Stopped after 3 of 12 changes. ' . $where . ' To go on, click Put this state live. To take back what went live, click Undo.', self::text( $html ) );
		self::assertSame( '#ab-staging-transfer', self::xpath( $html )->query( '//a[contains(., "Why, and what to do")]' )->item( 0 )?->getAttribute( 'href' ), $html );
		self::assertStringNotContainsString( 'Fetch the state from staging', self::text( $html ), 'H3' );
	}

	/**
	 * (2) of the closed confirmation after Codex at the end of P. Prüft,
	 * with the newest click of the person undone in full: while a new
	 * fetching of several steps goes on (its report not done, or the fetch
	 * of the pair not done) the card does not say «Your staging copy is
	 * ready»; once that fetching is done it does, with the line of the
	 * Undo.
	 * Sonst: red at 3a0cbe96, phase undone keeps the card while the new
	 * fetching goes on.
	 */
	public function testAFetchingAfterAnUndoInFullShowsTheCardOnlyOnceItIsDone(): void {
		$this->paired();
		$this->anchored();
		$this->on( 'live' );
		$print = \AB_MCP_Sync_Anchor::pair_print();
		self::assertIsString( $print );
		$line = self::click(
			array(
				'phase' => 'undone',
				'done'  => 2,
				'ended' => 1766150000,
				'undo'  => self::undo( array( 'can' => false, 'undone' => 1766153600, 'of' => 2, 'done' => 2 ) ),
			)
		);
		$put     = array( 'click' => $line, 'line' => $line + array( 'mine' => true ) );
		$fetched = static fn( array $over ) => update_option( \AB_MCP_Sync_Pickup::OPTION, array_replace( array( 'user' => 3, 'pair' => $print, 'stage' => 'done', 'packages' => array(), 'code' => '', 'at' => time() ), $over ), false );

		$fetched( array( 'stage' => 'objects' ) );
		self::assertSame( '', self::card( self::view( $put, array( 'report' => array( 'done' => false ) ) ) ), 'The report of the new fetching is not done.' );
		self::assertSame( '', self::card( self::view( $put ) ), 'The new fetching has steps left.' );
		$fetched( array() );
		$text = self::text( self::card( self::view( $put ) ) );
		self::assertStringContainsString( 'Your staging copy is ready', $text );
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', $text );
	}

	/* ------------------------------------------------- R7: the gates (H4) */

	/**
	 * R7 (H4). Prüft: the handler without the nonce of its form, and with
	 * the nonce of another print, dies and keeps nothing; the step without
	 * the checked nonce, on a staging site, on the live site without the
	 * confirmed key, and for a token, writes nothing and answers with the
	 * way; every refusal of the step is a WP_Error.
	 * Sonst: red at bcf8a95e (no handler).
	 */
	public function testTheHandlerAndTheStepWriteNothingOutsideThePersonOnTheLiveSite(): void {
		$admin = new AB_MCP_Admin();
		foreach ( array(
			'no nonce'          => array( 'action' => 'ab_mcp_put_live' ),
			'another nonce'     => array( 'action' => 'ab_mcp_put_live', '_wpnonce' => 'nonce-ab_mcp_transfer_pickup' ),
			'the nonce of «Yes» without its print' => array( 'action' => 'ab_mcp_put_live', 'do' => 'go', 'state' => self::PRINT, '_wpnonce' => 'nonce-ab_mcp_put_live' ),
		) as $case => $post ) {
			$_SERVER['REQUEST_METHOD'] = 'POST';
			$_POST                     = $post;
			$_REQUEST                  = $post;
			try {
				$admin->handle_put_live();
				self::fail( $case . ': the handler went on.' );
			} catch ( AbTestExit $exit ) {
				self::assertSame( 'die', $exit->kind, $case );
			}
			self::assertFalse( get_option( AB_MCP_Put_Live::OPTION, false ), $case );
		}

		// «Undo»: its handler without its nonce, and with the nonce of «Put this state live».
		foreach ( array(
			'undo, no nonce'         => array( 'action' => 'ab_mcp_put_live_undo', 'state' => self::PRINT ),
			'undo, another nonce'    => array( 'action' => 'ab_mcp_put_live_undo', 'state' => self::PRINT, '_wpnonce' => 'nonce-ab_mcp_put_live' ),
			'undo, another print'    => array( 'action' => 'ab_mcp_put_live_undo', 'state' => str_repeat( 'c', 64 ), '_wpnonce' => 'nonce-ab_mcp_put_live_undo_' . self::PRINT ),
		) as $case => $post ) {
			$_SERVER['REQUEST_METHOD'] = 'POST';
			$_POST                     = $post;
			$_REQUEST                  = $post;
			try {
				$admin->handle_put_live_undo();
				self::fail( $case . ': the handler went on.' );
			} catch ( AbTestExit $exit ) {
				self::assertSame( 'die', $exit->kind, $case );
			}
			self::assertFalse( get_option( AB_MCP_Put_Live::OPTION, false ), $case );
		}

		$steps = array(
			'step' => static fn( bool $confirmed ) => AB_MCP_Put_Live::step( '', '', $confirmed ),
			'undo' => static fn( bool $confirmed ) => AB_MCP_Put_Live::undo( self::PRINT, $confirmed ),
		);
		foreach ( $steps as $which => $step ) {
			$said = $step( false );
			self::assertInstanceOf( \WP_Error::class, $said, $which );
			self::assertSame( 'ab_mcp_put_live_unconfirmed', $said->get_error_code(), $which );
		}

		$this->paired();
		$this->on( 'staging' );
		foreach ( $steps as $which => $step ) {
			$said = $step( true );
			self::assertInstanceOf( \WP_Error::class, $said, $which . ': on the staging site.' );
			self::assertStringContainsString( 'AlphaBridge → Staging', $said->get_error_message() );
		}
		$this->on( 'live' );
		foreach ( $steps as $which => $step ) {
			self::assertInstanceOf( \WP_Error::class, $step( true ), $which . ': without the confirmed key.' );
		}
		$this->anchored();
		( new ReflectionProperty( \AB_MCP_Auth::class, 'current_token_hash' ) )->setValue( null, str_repeat( 'b', 64 ) );
		foreach ( $steps as $which => $step ) {
			self::assertInstanceOf( \WP_Error::class, $step( true ), $which . ': for a token.' );
		}
		self::assertFalse( get_option( AB_MCP_Put_Live::OPTION, false ), 'Nothing kept.' );
		self::assertNull( \AB_MCP_Sync_Pickup::state(), 'No fetching begun.' );
	}

	/**
	 * L1-2, rule 2. Prüft: the click lays pages and posts into the trash of
	 * the live site only where both entrances are there, that of the click and
	 * that of the trash, and the latter takes both types.
	 * Sonst: beside an older Pro, whose click takes nothing out, the card
	 * names pages it does not take.
	 */
	public function testTheTrashNeedsTheEntranceOfTheClickAndThatOfTheTrashForBothTypes(): void {
		self::assertSame( 'trash', AB_MCP_Put_Live::TRASH );
		$says = static function ( bool $click, ?array $types ): bool {
			PutLivePageTestTrash::$types = (array) $types;
			try {
				self::assertTrue( AB_MCP_Put_Live::admit( $click ? PutLivePageTestEntrance::class : null ) );
				self::assertTrue( \AB_MCP_Sync_Out::admit( null === $types ? null : PutLivePageTestTrash::class ) );
				return AB_MCP_Put_Live::trashes();
			} finally {
				AB_MCP_Put_Live::admit( null );
				\AB_MCP_Sync_Out::admit( null );
			}
		};
		self::assertTrue( $says( true, array( 'post', 'page' ) ) );
		self::assertFalse( $says( false, null ), 'No Pro, or its licence ended.' );
		self::assertFalse( $says( true, null ), 'An older Pro: the click, not the trash.' );
		self::assertFalse( $says( false, array( 'post', 'page' ) ), 'The trash alone, over the tools.' );
		self::assertFalse( $says( true, array( 'post' ) ) );
		self::assertFalse( $says( true, array( 'page' ) ) );
	}

	/**
	 * R7 (H3). Prüft that every refusal of «Put this state live» worded as
	 * a WP_Error is one AnswerWayTest reads (so it names its way there).
	 */
	public function testEveryRefusalOfTheClickIsReadForItsWay(): void {
		$mine = array_filter( AnswerWayTest::ownMessages(), static fn( string $where ): bool => str_starts_with( $where, 'class-put-live.php:' ), ARRAY_FILTER_USE_KEY );
		$codes = array_values( array_column( $mine, 0 ) );
		sort( $codes );
		self::assertSame( array( 'ab_mcp_put_live_busy', 'ab_mcp_put_live_other', 'ab_mcp_put_live_stale', 'ab_mcp_put_live_unconfirmed', 'ab_mcp_put_live_unkept' ), $codes, (string) wp_json_encode( $mine ) );
	}
}

/**
 * An entrance of «Put this state live» (AB_MCP_Put_Live::SEAM) that lists
 * what a case sets; every other method answers nothing.
 */
final class PutLivePageTestEntrance {

	/** @var array|null What listed() answers. */
	public static $listed = null;

	public static function names( $report_id ) {
		return null;
	}

	public static function listed( $in ) {
		return self::$listed;
	}

	public static function step( $part, array $click, callable $keep ) {
		return 'skip';
	}

	public static function runs( array $ids ): array {
		return array();
	}

	public static function accept_back( $run_id ) {
		return array();
	}
}

/** The entrance into the trash of the live site (AB_MCP_Sync_Out::admit()) for the types a case sets; it takes nothing out. */
final class PutLivePageTestTrash {

	/** @var string[] The types it takes. */
	public static $types = array();

	public static function takes( $kind, $subtype ) {
		return 'post' === $kind && in_array( $subtype, self::$types, true );
	}

	public static function take_out( $live_id ) {
		return false;
	}
}
