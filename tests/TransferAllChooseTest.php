<?php
/**
 * «Take over all» on the page «Staging» («alles übernehmen», part A2a):
 * what the one button takes and what waits (AB_MCP_Transfer_All::choose(),
 * goes_along()), and the block above the list that says each number with
 * its way (AB_MCP_Transfer_View, all_html()).
 *
 * - AU-2: pieces new on staging or changed only there go, and with the
 *   choice of the staging version every row that is a conflict of an
 *   active pair with its form, whatever its dates (P+, «13b»); a row of an
 *   unclear pair waits for its own button (single); a row without a
 *   button counts as locked; the print changes with every number; the
 *   block names each number and the button.
 * - N5 of the order: 21 conflicts give 20 that go and chosen_later 1; a
 *   report with unclear pairs only has the sentence and no button, never
 *   «both dates»; replaces counts the pieces that replace a version, files
 *   and sizes the images.
 * - M4: a piece that brings something new a piece before it brings as well
 *   waits for the next fetching (Messung (c): its plan refuses it after the
 *   first); one brought along by another goes after it.
 * - AU-5: past the first 50 the block names the rest and the way the page
 *   has, and on a page where nothing goes it promises no next ones.
 *
 * On two WordPress sites: tests/integration/TransferAllTest.php.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Transfer_All;
use AB_MCP_Transfer_Moments as Moments;
use AB_MCP_Transfer_View;
use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/class-page-cache.php';
require_once __DIR__ . '/../includes/class-preview-protection.php';
require_once __DIR__ . '/../includes/tools/class-tools-staging.php';
require_once __DIR__ . '/sync-run-stubs.php';
require_once __DIR__ . '/SyncTrustSites.php';
require_once __DIR__ . '/sync-stubs.php';
require_once __DIR__ . '/../includes/sync/class-sync-pickup.php';
require_once __DIR__ . '/../includes/class-transfer-all.php';

final class TransferAllChooseTest extends TestCase {
	use SyncTrustSites;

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

	private static function text( string $html ): string {
		$doc = new DOMDocument();
		$doc->loadHTML( '<!doctype html><meta charset="utf-8"><body>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		return trim( (string) preg_replace( '/\s+/u', ' ', ( new DOMXPath( $doc ) )->query( '//body' )->item( 0 )->textContent ) );
	}

	/** The block «Take over all» of the page, '' where there is none. */
	private static function block( string $html ): string {
		$doc = new DOMDocument();
		$doc->loadHTML( '<!doctype html><meta charset="utf-8"><body>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		$div = ( new DOMXPath( $doc ) )->query( '//div[@class="ab-staging-transfer__all"]' )->item( 0 );
		return null === $div ? '' : (string) $doc->saveHTML( $div );
	}

	/** The fields of every form of the HTML, without the referer, with the text of its button. */
	private static function forms( string $html ): array {
		$doc = new DOMDocument();
		$doc->loadHTML( '<!doctype html><meta charset="utf-8"><body>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		$x   = new DOMXPath( $doc );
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

	/** The entrance of the person with a done report, its pieces and the rows on both sites; all as choose() gives it. */
	private static function entrance( array $pieces, array $rows = array(), array $over = array(), int $latest = 9 ): array {
		$in        = array_replace(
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
				'unpaired' => array(
					'same'   => 0,
					'live'   => 0,
					'count'  => count( $rows ),
					'rows'   => $rows,
					'pieces' => count( $pieces ),
				),
			),
			$over
		);
		$in['all'] = AB_MCP_Transfer_All::choose( $in, $latest );
		return $in;
	}

	/** A piece as piece_shown() gives it (with title and status), that goes with its form, with $over. */
	private static function piece( int $n, array $over = array() ): array {
		return array_replace(
			array(
				'n'        => $n,
				'kind'     => 'post',
				'subtype'  => 'page',
				'ref'      => (string) ( 100 + $n ),
				'identity' => array( 'post_name' => 'seite-' . $n ),
				'action'   => 'create',
				'verdict'  => 'goes',
				'with'     => array(),
				'out'      => array(),
				'held'     => array(),
				'form'     => hash( 'sha256', 'form ' . $n ),
				'refused'  => null,
				'plan'     => array(
					'with'     => array(),
					'out'      => array(),
					'replaces' => false,
					'sizes'    => false,
					'retires'  => false,
				),
				'title'    => 'Seite ' . $n,
				'status'   => 'draft',
				'result'   => null,
			),
			$over
		);
	}

	/** A row of the block on both sites, changed on both, with $decide (decision_of()); null for a row without one ($why). */
	private static function row( int $n, ?array $decide, string $why = 'choose' ): array {
		return array(
			'n'        => $n,
			'kind'     => 'post',
			'subtype'  => 'page',
			'identity' => array( 'post_name' => 'beide-' . $n ),
			'why'      => $why,
			'sides'    => array(
				'staging' => 'changed',
				'live'    => 'changed',
			),
			'decide'   => $decide,
		);
	}

	/** decide of a row with its button: its form, no effect, the dates of both sites; a conflict of an active pair where $conflict, else an unclear pair. */
	private static function button( int $live, int $staging, bool $conflict = false ): array {
		return array(
			'way'      => 'form',
			'form'     => str_repeat( 'c', 64 ),
			'effect'   => array(
				'objects' => array(),
				'images'  => array(),
				'out'     => array(),
			),
			'live'     => $live,
			'staging'  => $staging,
			'conflict' => $conflict,
			'with'     => array(),
		);
	}

	/** The result of a takeover of a row as result() gives it. */
	private static function taken( string $state = 'done' ): array {
		return array(
			'state'    => $state,
			'run_id'   => 7,
			'link'     => null,
			'with'     => array(),
			'written'  => array( 'About us' ),
			'stays'    => array(),
			'back'     => array(),
			'rest'     => array(),
			'way_back' => false,
			'along'    => null,
		);
	}

	/** An image (with of a piece) on staging. */
	private static function image( string $ref ): array {
		return array(
			'kind'    => 'attachment',
			'ref'     => $ref,
			'subtype' => 'attachment',
			'name'    => 'bild-' . $ref . '.jpg',
		);
	}

	/* ---------------------------------------------------------------- AU-2 */

	/**
	 * AU-2 of «alles übernehmen» with P+ («13b»). Prüft: of two new pieces
	 * (one published on staging), one changed only on staging, a locked
	 * one, one taken over earlier, two conflicts of active pairs (staging an
	 * hour later with only its text other, and live an hour later), an
	 * unclear pair with its form and staging an hour later, a row new on
	 * both with other contents and one changed since fetching, goes holds
	 * exactly the three new or changed only on staging and both conflicts
	 * in the order of the report, each with the state of its form, the
	 * conflicts with choice staging and the print of their effect, and
	 * goes_along() says yes for each of them and for no other row; single
	 * counts the unclear pair with its button, locked the three rows
	 * without a button, the piece with its result and a row in a run count
	 * nowhere; public 1, replaces 1, both 2.
	 * Sonst: at 4ee40c3b the conflicts wait (single 3, goes 3); a conflict
	 * goes only by its dates (a second place that decides by the date), the
	 * unclear pair goes, the locked piece goes, or a row counts twice or
	 * not at all.
	 */
	public function testOnlyWhatIsNewOrChangedOnlyOnStagingGoesAndEveryOtherRowWaitsUnderOneReason(): void {
		$at     = 1800000000;
		$pieces = array(
			self::piece( 1, array( 'status' => 'publish' ) ),
			self::piece( 2 ),
			self::piece( 3, array( 'action' => 'take_over' ) ),
			self::piece(
				4,
				array(
					'verdict' => 'locked',
					'form'    => null,
					'plan'    => null,
					'held'    => array( array( 'at' => 'post_parent', 'name' => 'page eltern' ) ),
				)
			),
			self::piece( 5, array( 'form' => null, 'plan' => null, 'result' => self::taken() ) ),
		);
		$rows   = array(
			self::row( 11, self::button( $at, $at + 3600, true ) ),
			self::row( 12, self::button( $at + 3600, $at, true ) ),
			self::row( 13, self::button( $at, $at + 3600 ) ),
			self::row( 14, null, 'differs' ),
			self::row( 15, array( 'way' => 'again' ) ),
			self::row( 16, array( 'way' => 'run' ) ),
			self::row( 17, array( 'way' => 'result', 'result' => self::taken() ) ),
		);
		$rows[2]['sides'] = array(
			'staging' => 'changed',
			'live'    => 'new',
		);
		$all              = self::entrance( $pieces, $rows )['all'];
		$effect           = hash( 'sha256', (string) wp_json_encode( $rows[0]['decide']['effect'] ) );
		self::assertSame(
			array(
				array( 'n' => 1, 'state' => $pieces[0]['form'] ),
				array( 'n' => 2, 'state' => $pieces[1]['form'] ),
				array( 'n' => 3, 'state' => $pieces[2]['form'] ),
				array( 'n' => 11, 'state' => str_repeat( 'c', 64 ), 'choice' => 'staging', 'effect' => $effect ),
				array( 'n' => 12, 'state' => str_repeat( 'c', 64 ), 'choice' => 'staging', 'effect' => $effect ),
			),
			$all['goes']
		);
		self::assertSame( array( 'goes' => 5, 'public' => 1, 'replaces' => 1, 'files' => 0, 'sizes' => 0, 'both' => 2 ), $all['counts'] );
		self::assertSame(
			array(
				'single'         => 1,
				'chosen_later'   => 0,
				'unpaired_later' => 0,
				'later'          => 0,
				'next'           => 0,
				'locked'         => 3,
			),
			$all['waits']
		);
		// One place decides: every piece in goes, and no other row.
		$goes = array_column( $all['goes'], 'n' );
		foreach ( $pieces as $piece ) {
			self::assertSame( in_array( $piece['n'], $goes, true ), AB_MCP_Transfer_All::goes_along( $piece ), 'Piece ' . $piece['n'] );
		}
		foreach ( $rows as $row ) {
			self::assertSame( in_array( $row['n'], $goes, true ), AB_MCP_Transfer_All::goes_along( $row + array( 'form' => str_repeat( 'c', 64 ), 'verdict' => 'goes' ) ), 'Row ' . $row['n'] . ': only a conflict of an active pair goes.' );
		}
		self::assertSame( 'r1', $all['report_id'] );
		self::assertSame( 9, $all['run'] );
		self::assertSame( AB_MCP_Transfer_All::print_of( $all ), $all['print'] );
	}

	/**
	 * AU-2. Prüft: the print changes with every number of the choice (each
	 * count, both among them, and each reason a row waits), with the order
	 * of goes, the state of one form, the choice of a row and the newest
	 * run of the site; the block names each
	 * number in its sentence, sentence R of the backup with the days of the
	 * one source and Take all back, and carries the one form of the person:
	 * ab_mcp_transfer_all with report_id, state = print, do go and the
	 * nonce bound to report and print, behind «Take over all 3», the main
	 * button.
	 * Sonst: a print without waits (a click on a page that showed other
	 * waiting rows would go), the block without the sentence of single, or
	 * a form the handler cannot bind.
	 */
	public function testTheBlockNamesEveryNumberAndThePrintChangesWithEachOfThem(): void {
		$chosen = array(
			'report_id' => 'r1',
			'goes'      => array(
				array( 'n' => 1, 'state' => str_repeat( 'a', 64 ) ),
				array( 'n' => 2, 'state' => str_repeat( 'b', 64 ) ),
			),
			'counts'    => array_fill_keys( array( 'goes', 'public', 'replaces', 'files', 'sizes', 'both' ), 1 ),
			'waits'     => array_fill_keys( AB_MCP_Transfer_All::WAITS, 1 ),
			'run'       => 9,
		);
		$print  = AB_MCP_Transfer_All::print_of( $chosen );
		$prints = array( $print => 'as chosen' );
		foreach ( array( 'counts', 'waits' ) as $group ) {
			foreach ( array_keys( $chosen[ $group ] ) as $key ) {
				$other                   = $chosen;
				$other[ $group ][ $key ] = 2;
				$prints[ AB_MCP_Transfer_All::print_of( $other ) ] = $group . '.' . $key;
			}
		}
		$other                        = $chosen;
		$other['goes']                = array_reverse( $chosen['goes'] );
		$prints[ AB_MCP_Transfer_All::print_of( $other ) ] = 'order';
		$other                        = $chosen;
		$other['goes'][1]['state']    = str_repeat( 'd', 64 );
		$prints[ AB_MCP_Transfer_All::print_of( $other ) ] = 'state';
		$other                        = $chosen;
		$other['goes'][1]['choice']   = 'staging';
		$prints[ AB_MCP_Transfer_All::print_of( $other ) ] = 'choice';
		$other                        = $chosen;
		$other['run']                 = 10;
		$prints[ AB_MCP_Transfer_All::print_of( $other ) ] = 'run';
		self::assertCount( 1 + 6 + 6 + 4, $prints, 'Each change its own print: ' . implode( ', ', $prints ) );
		self::assertMatchesRegularExpression( '/^[0-9a-f]{64}$/', $print );

		$at     = 1800000000;
		$pieces = array(
			self::piece( 1, array( 'status' => 'publish' ) ),
			self::piece( 2 ),
			self::piece( 3, array( 'action' => 'take_over' ) ),
			self::piece( 4, array( 'verdict' => 'locked', 'form' => null, 'plan' => null ) ),
		);
		$rows   = array(
			self::row( 11, self::button( $at, $at + 3600 ) ),
			self::row( 12, self::button( $at + 3600, $at ) ),
			self::row( 13, self::button( $at, $at + 3600 ) ),
		);
		$in     = self::entrance( $pieces, $rows );
		$html   = AB_MCP_Transfer_View::html( self::view( $in ) );
		$block  = self::text( self::block( $html ) );
		foreach ( array(
			'3 changes from the copy can go live.',
			'Your visitors see 1 of them at once.',
			'1 of them replaces the version on the live site.',
			'The old versions are kept for at least 7 days. Until then Undo all brings them back.',
			'3 need your decision: their rows have a button.',
			'1 cannot go live yet. Its row says why and what to do.',
		) as $said ) {
			self::assertStringContainsString( $said, $block );
		}
		// What was deleted here comes back only by name, above this button as well.
		$back = '1 thing that was deleted on the live site comes back, because you changed it on the copy: page “preise”.';
		self::assertStringNotContainsString( 'comes back', $block );
		$in['unpaired']['put']['names']['post|34'] = array( 'kind' => 'post', 'subtype' => 'page', 'live' => '0', 'ref' => '34', 'name' => 'preise', 'back' => true );
		self::assertStringContainsString( $back, self::text( self::block( AB_MCP_Transfer_View::html( self::view( $in ) ) ) ) );
		self::assertStringNotContainsString( 'both dates', $block );
		// Those changed on both sites are not in that number: with them it can be more.
		$in['all']['counts']['both'] = 1;
		$block                       = self::text( self::block( AB_MCP_Transfer_View::html( self::view( $in ) ) ) );
		self::assertStringContainsString( 'Your visitors see at least 1 of them at once.', $block );
		$in['all']['counts']['both'] = 0;
		$forms = array_values( array_filter( self::forms( $html ), static fn( array $f ): bool => 'ab_mcp_transfer_all' === ( $f['action'] ?? null ) ) );
		self::assertSame(
			array(
				array(
					'_wpnonce'  => 'nonce-ab_mcp_transfer_all_r1_' . $in['all']['print'],
					'action'    => 'ab_mcp_transfer_all',
					'report_id' => 'r1',
					'state'     => $in['all']['print'],
					'do'        => 'go',
					'#button'   => 'Put all live (3)',
				),
			),
			$forms
		);
		self::assertStringContainsString( '<button class="ab-btn">Put all live (3)</button>', $html, 'The main button.' );
		self::assertLessThan( strpos( $html, 'data-entry="1"' ), strpos( $html, 'ab-staging-transfer__all' ), 'The block stands above the list.' );
	}

	/**
	 * N5 (4) and (5). Prüft: a report with rows of unclear pairs only (and
	 * one row without a button) has the block with its sentences and no button,
	 * and no sentence says «both dates».
	 * Sonst: without goes the block is gone, and the person does not learn
	 * why nothing goes at once.
	 */
	public function testWithoutAPieceThatGoesTheSentencesStandWithoutAButton(): void {
		$at   = 1800000000;
		$in   = self::entrance( array(), array( self::row( 11, self::button( $at, $at + 3600 ) ), self::row( 12, self::button( 0, 0 ) ), self::row( 13, null, 'uncertain' ) ) );
		$html = AB_MCP_Transfer_View::html( self::view( $in ) );
		$text = self::text( self::block( $html ) );
		self::assertStringContainsString( '2 need your decision: their rows have a button.', $text );
		self::assertStringContainsString( '1 cannot go live yet. Its row says why and what to do.', $text );
		self::assertStringNotContainsString( 'Put all live', $html );
		self::assertStringNotContainsString( 'both dates', $html );
		self::assertSame( array(), array_filter( self::forms( $html ), static fn( array $f ): bool => 'ab_mcp_transfer_all' === ( $f['action'] ?? null ) ) );
	}

	/**
	 * N5 (3) with P+ («13b»). Prüft: 21 conflicts of active pairs, the
	 * first 20 with their form and the 21st past CHOSEN (refused with
	 * later), give 20 that go (both 20, «Put all live (20)») and
	 * chosen_later 1, each with its sentence and way; none waits single.
	 * Sonst: at 4ee40c3b single 20 and no button; single counted from why
	 * choose gives 21 and promises a button the 21st row does not have.
	 */
	public function testTwentyOneDecisionsGiveTwentyWithTheirButtonAndOneLater(): void {
		$rows = array();
		for ( $n = 1; $n <= 20; $n++ ) {
			$rows[] = self::row( 10 + $n, self::button( 0, 0, true ) );
		}
		$rows[] = self::row(
			31,
			array(
				'way'     => 'refused',
				'refused' => array( 'code' => 'ab_mcp_sync_push_packages', 'text' => '', 'way' => true ),
				'later'   => true,
			)
		);
		$in     = self::entrance( array(), $rows );
		self::assertCount( 20, $in['all']['goes'] );
		self::assertSame( 20, $in['all']['counts']['both'] );
		self::assertSame( 0, $in['all']['waits']['single'] );
		self::assertSame( 1, $in['all']['waits']['chosen_later'] );
		self::assertSame( 0, $in['all']['waits']['locked'] );
		$text = self::text( self::block( AB_MCP_Transfer_View::html( self::view( $in ) ) ) );
		self::assertStringContainsString( '20 changes from the copy can go live. 20 of them were also changed on the live site. The versions from the copy replace them there. The old versions are kept for at least 7 days. Until then Undo all brings them back.', $text, 'Those changed on both sites count among what goes.' );
		self::assertStringNotContainsString( 'your decision', $text );
		self::assertStringContainsString( 'Put all live (20)', $text );
		self::assertStringContainsString( '1 more comes after these. Put this state live above looks at it as well.', $text );
	}

	/**
	 * N5 (1). Prüft: replaces counts the pieces that replace a version on
	 * the live site (action take_over), a changed page without an image
	 * as well; files the images whose image file there is replaced; sizes
	 * those where only sizes of it are replaced or old sizes go.
	 * Sonst: replaces read from plan.replaces (the image file of the plan)
	 * gives 0 for the page, and the block says nothing of its backup.
	 */
	public function testReplacesCountsTheVersionsAndFilesAndSizesTheImages(): void {
		$plan   = static fn( array $over ): array => array_replace(
			array(
				'with'     => array(),
				'out'      => array(),
				'replaces' => false,
				'sizes'    => false,
				'retires'  => false,
			),
			$over
		);
		$in     = self::entrance(
			array(
				self::piece( 1, array( 'action' => 'take_over' ) ),
				self::piece( 2, array( 'action' => 'take_over', 'kind' => 'attachment', 'subtype' => 'attachment', 'plan' => $plan( array( 'sizes' => true ) ) ) ),
				self::piece( 3, array( 'action' => 'take_over', 'kind' => 'attachment', 'subtype' => 'attachment', 'plan' => $plan( array( 'retires' => true ) ) ) ),
				self::piece( 4, array( 'action' => 'take_over', 'kind' => 'attachment', 'subtype' => 'attachment', 'plan' => $plan( array( 'replaces' => true, 'retires' => true ) ) ) ),
			)
		);
		self::assertSame( array( 'goes' => 4, 'public' => 0, 'replaces' => 4, 'files' => 1, 'sizes' => 2, 'both' => 0 ), $in['all']['counts'] );
		$page = self::entrance( array( self::piece( 1, array( 'action' => 'take_over' ) ) ) );
		self::assertSame( array( 'goes' => 1, 'public' => 0, 'replaces' => 1, 'files' => 0, 'sizes' => 0, 'both' => 0 ), $page['all']['counts'] );
		$text = self::text( self::block( AB_MCP_Transfer_View::html( self::view( $in ) ) ) );
		self::assertStringContainsString( '4 of them replace the version on the live site. The old versions are kept for at least 7 days. Until then Undo all brings them back.', $text );
		self::assertDoesNotMatchRegularExpression( '/image file|sizes/', $text, 'What is replaced and where the old is, is said once for all.' );
	}

	/* ---------------------------------------------------------------- M4 */

	/**
	 * M4 of the Fable check 1. Prüft: two new posts with the same new image
	 * (also a piece of its own) give goes the first post and the image
	 * after it (it arrives with the first), and the second post waits for
	 * the next fetching (next 1) with its sentence and way; where the image
	 * stands before the post in the report, the post goes first and the
	 * image after it, and nothing waits.
	 * Sonst: the second post counts in the button and its plan refuses it
	 * after the first (ab_mcp_sync_push_pair, Messung (c)), so the number
	 * at the button is not true; or the image goes first and its post is
	 * refused.
	 */
	public function testAPieceThatBringsWhatOneBeforeItBringsWaitsForTheNextFetching(): void {
		$x   = self::image( '500' );
		$own = array( 'kind' => 'attachment', 'subtype' => 'attachment', 'ref' => '500' );
		$in  = self::entrance(
			array(
				self::piece( 1, array( 'kind' => 'post', 'subtype' => 'post', 'with' => array( $x ) ) ),
				self::piece( 2, array( 'kind' => 'post', 'subtype' => 'post', 'with' => array( $x ) ) ),
				self::piece( 3, $own ),
			)
		);
		self::assertSame( array( 1, 3 ), array_column( $in['all']['goes'], 'n' ) );
		self::assertSame( 1, $in['all']['waits']['next'] );
		$text = self::text( self::block( AB_MCP_Transfer_View::html( self::view( $in ) ) ) );
		self::assertStringContainsString( '1 more comes after these. Put this state live above looks at it as well.', $text );
		self::assertStringContainsString( 'Put all live (2)', $text );

		$first = self::entrance(
			array(
				self::piece( 1, $own ),
				self::piece( 2, array( 'kind' => 'post', 'subtype' => 'post', 'with' => array( $x ) ) ),
			)
		);
		self::assertSame( array( 2, 1 ), array_column( $first['all']['goes'], 'n' ), 'The post brings the image along.' );
		self::assertSame( 0, $first['all']['waits']['next'] );
	}

	/* ---------------------------------------------------------------- AU-5 */

	/**
	 * AU-5 and N5 (3). Prüft: 50 pieces on the first page of 51 give goes
	 * 50 and later 1, the block names 50 at the button and says once how
	 * many come after these, with the one way that looks at them as well,
	 * whatever became of the first 50; rows on both sites past the
	 * first 50 count as unpaired_later and are no such later ones; a later page has no choice and no
	 * block; a piece that brings a new image past the first 50 along counts
	 * it at the button and in the block (51), not among the later ones
	 * (Beh-B B4), nor after the chain, once that piece has its result
	 * (Beh-C B4).
	 * Sonst: the block without later (the person thinks all goes), or a
	 * way from page to page; at
	 * 4785d1e2 the image taken over with the chain counts as later and the
	 * button says 50; at e61fb145 after the chain later says 2.
	 */
	public function testPastTheFirstFiftyTheBlockNamesTheRestWithTheWayOfThePage(): void {
		$fifty = array();
		for ( $n = 1; $n <= 50; $n++ ) {
			$fifty[] = self::piece( $n );
		}
		$both = static fn( array $rows = array(), int $count = 0 ): array => array(
			'same'   => 0,
			'live'   => 0,
			'count'  => $count,
			'rows'   => $rows,
			'pieces' => 51,
		);
		$after = '1 more comes after these. Put this state live above looks at it as well.';
		$in   = self::entrance( $fifty, array(), array( 'unpaired' => $both(), 'next' => 50 ) );
		self::assertSame( 50, $in['all']['counts']['goes'] );
		self::assertSame( 1, $in['all']['waits']['later'] );
		$text = self::text( self::block( AB_MCP_Transfer_View::html( self::view( $in ) ) ) );
		self::assertStringContainsString( $after, $text );
		self::assertStringContainsString( 'Put all live (50)', $text );

		// Beh-B B4: the first piece brings a new image past the first 50 along.
		$along    = $fifty;
		$along[0] = self::piece( 1, array( 'kind' => 'post', 'subtype' => 'post', 'with' => array( self::image( '900' ) ) ) );
		$in       = self::entrance( $along, array(), array( 'unpaired' => array_replace( $both(), array( 'pieces' => 52 ) ), 'next' => 50 ) );
		self::assertSame( array( 51, 1 ), array( $in['all']['counts']['goes'], $in['all']['waits']['later'] ), 'B4' );
		$text = self::text( self::block( AB_MCP_Transfer_View::html( self::view( $in ) ) ) );
		self::assertStringContainsString( '51 changes from the copy can go live.', $text );
		self::assertStringContainsString( $after, $text );
		self::assertStringContainsString( 'Put all live (51)', $text );
		// Beh-C B4: after the chain each piece has its result; the image the
		// first brought along arrived with it and is no later one either.
		$done = array_map( static fn( array $p ): array => array_replace( $p, array( 'form' => null, 'plan' => null, 'result' => self::taken() ) ), $along );
		$in   = self::entrance( $done, array(), array( 'unpaired' => array_replace( $both(), array( 'pieces' => 52 ) ), 'next' => 50 ) );
		self::assertSame( array( 0, 1 ), array( $in['all']['counts']['goes'], $in['all']['waits']['later'] ), 'B4 after the chain' );
		self::assertStringContainsString( $after, self::text( self::block( AB_MCP_Transfer_View::html( self::view( $in ) ) ) ) );

		$locked = array_map( static fn( array $p ): array => array_replace( $p, array( 'verdict' => 'locked', 'form' => null, 'plan' => null ) ), $fifty );
		// 55 rows on both sites, the first 50 shown (each with its result: they count nowhere).
		$shown  = array_map( static fn( int $n ): array => self::row( 100 + $n, array( 'way' => 'result', 'result' => self::taken() ) ), range( 1, 50 ) );
		$in     = self::entrance( $locked, array(), array( 'unpaired' => $both( $shown, 55 ), 'next' => 50 ) );
		self::assertSame( array( 0, 50, 1, 5 ), array( $in['all']['counts']['goes'], $in['all']['waits']['locked'], $in['all']['waits']['later'], $in['all']['waits']['unpaired_later'] ) );
		$text = self::text( self::block( AB_MCP_Transfer_View::html( self::view( $in ) ) ) );
		self::assertStringContainsString( $after, $text );
		self::assertStringContainsString( '50 cannot go live yet. Their rows say why and what to do.', $text );
		self::assertStringNotContainsString( 'Fetch the state from staging', $text );
		self::assertStringNotContainsString( 'Put all live', $text );
		self::assertStringContainsString( 'The first 50 are shown; your AI assistant can name the others.', self::text( AB_MCP_Transfer_View::html( self::view( $in ) ) ), 'The 5 past them: under the rows that need a decision.' );

		$locked[0] = array_replace( $locked[0], array( 'result' => self::taken() ) );
		$in        = self::entrance( $locked, array(), array( 'unpaired' => $both(), 'next' => 50 ) );
		self::assertStringContainsString( $after, self::text( self::block( AB_MCP_Transfer_View::html( self::view( $in ) ) ) ) );

		$later = self::entrance( array( self::piece( 51 ) ), array(), array( 'after' => 50 ) );
		self::assertNull( $later['all'] );
		self::assertSame( '', self::block( AB_MCP_Transfer_View::html( self::view( $later ) ) ) );
	}

	/**
	 * Step 5 of the order. Prüft: while a run of the site or of a piece of
	 * the person is open, the block has its sentences and no button, but
	 * the line that it waits for that takeover.
	 * Sonst: a button whose click the open run refuses.
	 */
	public function testWhileARunIsOpenTheBlockHasNoButton(): void {
		$in = self::entrance( array( self::piece( 1 ), self::piece( 2 ) ) );
		foreach ( array( 'site' => array( 'open' => array( 'run_id' => 4, 'state' => 'open' ) ) ) as $what => $over ) {
			$block = self::block( AB_MCP_Transfer_View::html( self::view( $in, $over ) ) );
			self::assertStringContainsString( '2 changes from the copy can go live.', $block, $what );
			self::assertStringContainsString( 'This waits until what was started before is finished.', $block, $what );
			self::assertStringNotContainsString( '<form', $block, $what );
		}
		$html = AB_MCP_Transfer_View::html( self::view( $in ) );
		self::assertStringContainsString( 'Put all live (2)', $html, 'Without a run the button.' );
	}

	/** The forms of the HTML with the mark: the action and the stand of each. */
	private static function marks( string $html ): array {
		$doc = new DOMDocument();
		$doc->loadHTML( '<!doctype html><meta charset="utf-8"><body>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		$x   = new DOMXPath( $doc );
		$out = array();
		foreach ( $x->query( '//form[@data-ab-auto]' ) as $form ) {
			$out[] = array( (string) $x->query( './/input[@name="action"]', $form )->item( 0 )?->getAttribute( 'value' ), $form->getAttribute( 'data-ab-auto' ) );
		}
		return $out;
	}

	/** The form of $action in the HTML, null where there is none. */
	private static function form_of( string $html, string $action ): ?\DOMElement {
		$doc = new DOMDocument();
		$doc->loadHTML( '<!doctype html><meta charset="utf-8"><body>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		return ( new DOMXPath( $doc ) )->query( '//form[.//input[@name="action" and @value="' . $action . '"]]' )->item( 0 );
	}

	/**
	 * The chain of the person for the choice of $in, kept as take() keeps
	 * it with its last step $ago seconds ago and the pieces as $is says,
	 * read back as the page reads it (AB_MCP_Transfer_All::shown()).
	 */
	private static function chain( array $in, int $ago, array $is = array(), array $over = array() ): ?array {
		$goes = array();
		foreach ( $in['all']['goes'] as $k => $one ) {
			$goes[] = array_replace(
				$one + array(
					'run'  => 0,
					'is'   => '',
					'code' => '',
					'said' => '',
				),
				$is[ $k ] ?? array()
			);
		}
		$kept = array_replace(
			$in['all'],
			array(
				'goes'  => $goes,
				'user'  => 3,
				'begun' => time() - $ago - 30,
				'moved' => time() - $ago,
				'held'  => '',
			),
			$over
		);
		update_option( AB_MCP_Transfer_All::OPTION, array( $kept ), false );
		return AB_MCP_Transfer_All::shown();
	}

	/**
	 * AU-7 of «alles übernehmen» (step 7, N6). Prüft, on the page of the
	 * person with her chain of «Put all live» as the view gives it
	 * (AB_MCP_Transfer_All::shown()): (1) while it is open, one form with
	 * the mark on the page, that of the chain («Go on»,
	 * its stand all + print : done : settled : run : done : steps),
	 * the block only the chain; (2) the open run of its piece without the
	 * mark, which it carries without the chain; (3) the form of the fetching
	 * without data-ab-auto-open while the chain is open, with it without;
	 * (4) a held chain: no mark on the page, the sentence with its way;
	 * (5) 601 seconds after its last step: no mark on the page, the chain
	 * rested, «Put all live» without the mark; (6) that ended chain with a
	 * way back to take (Beh-A A4): without a current state and while the
	 * fetching goes on, its block and the form «Undo all» stand above
	 * the sentence that the list waits, without the mark.
	 * Sonst: two forms press themselves on one page, the fetching opens
	 * over an open chain, or a held or rested chain goes on by itself; at
	 * 9e5bb7eb (6) has no form until a state is fetched again.
	 */
	public function testAnOpenChainOfThePersonCarriesTheOnlyMarkOfThePage(): void {
		$in    = self::entrance( array( self::piece( 1 ), self::piece( 2 ), self::piece( 3 ) ) );
		$print = (string) $in['all']['print'];
		$run   = array(
			'run_id'    => 17,
			'state'     => 'open',
			'entry'     => 2,
			'report_id' => 'r1',
			'done'      => 2,
			'steps'     => 5,
			'halt'      => false,
			'error'     => null,
			'moved'     => time() - 30,
		);
		$on    = array_replace( $in, array( 'run' => $run ) );
		$chain = self::chain( $in, 60, array( array( 'is' => 'done' ), array( 'run' => 17 ) ) );
		self::assertTrue( $chain['open'] && $chain['mine'] );
		$html = AB_MCP_Transfer_View::html( self::view( $on, array( 'chain' => $chain ) ) );
		// (1)
		self::assertSame( array( array( 'ab_mcp_transfer_all', 'all' . substr( $print, 0, 16 ) . ':1:1:17:2:5' ) ), self::marks( $html ), self::text( $html ) );
		$block = self::text( self::block( $html ) );
		self::assertStringContainsString( 'Putting live… 1 of 3', $block );
		self::assertStringContainsString( 'Stopped at 1 of 3. Click Go on to continue.', $block );
		self::assertStringNotContainsString( 'Put all live (3)', $block );
		// (2)
		$go_on = self::form_of( $html, 'ab_mcp_transfer_go_on' );
		self::assertNotNull( $go_on, self::text( $html ) );
		self::assertFalse( $go_on->hasAttribute( 'data-ab-auto' ), 'The run of the chain without the mark.' );
		self::assertTrue( self::form_of( AB_MCP_Transfer_View::html( self::view( $on ) ), 'ab_mcp_transfer_go_on' )->hasAttribute( 'data-ab-auto' ), 'Without the chain the run carries it.' );
		// (3)
		$none = self::entrance(
			array(),
			array(),
			array(
				'report' => null,
				'said'   => array(
					'code' => 'ab_mcp_sync_report_expired',
					'text' => 'No report.',
					'way'  => 'No current state of the staging site is on this site: use Fetch the state from staging on the page AlphaBridge → Staging.',
				),
				'pickup' => null,
			)
		);
		$fetch = static function ( array $view ): \DOMElement {
			$form = self::form_of( AB_MCP_Transfer_View::pickup_html( null, $view, '', 'k1' ), 'ab_mcp_transfer_pickup' );
			self::assertNotNull( $form );
			return $form;
		};
		self::assertFalse( $fetch( self::view( $none, array( 'chain' => $chain ) ) )->hasAttribute( 'data-ab-auto-open' ), 'The fetching does not open over an open chain.' );
		self::assertTrue( $fetch( self::view( $none ) )->hasAttribute( 'data-ab-auto-open' ), 'Without the chain it opens.' );
		// (4)
		$held  = 'Run 17 of another takeover is still open on this site: wait until it is done, then use Put all live again.';
		$chain = self::chain( $in, 60, array( array( 'is' => 'done' ) ), array( 'held' => $held ) );
		$html  = AB_MCP_Transfer_View::html( self::view( $in, array( 'chain' => $chain ) ) );
		self::assertFalse( $chain['open'] );
		self::assertSame( array(), self::marks( $html ), 'A held chain carries no mark.' );
		$block = self::text( self::block( $html ) );
		self::assertStringContainsString( '1 of 3 changes went live.', $block );
		self::assertStringContainsString( 'It stopped there: ' . $held, $block );
		// (5)
		$chain = self::chain( $in, 601, array( array( 'is' => 'done' ) ) );
		$html  = AB_MCP_Transfer_View::html( self::view( $in, array( 'chain' => $chain ) ) );
		self::assertFalse( $chain['open'] );
		self::assertSame( array(), self::marks( $html ), 'Past ten minutes no mark.' );
		self::assertStringNotContainsString( 'data-ab-auto=', $html );
		$block = self::text( self::block( $html ) );
		self::assertStringContainsString( '1 of 3 changes went live.', $block );
		self::assertStringContainsString( 'Nothing happened for ten minutes, so it ended there. For the rest, click Put this state live.', $block );
		// Without a current state the card has no such button; the form of the fetching has its own, but not surely while it goes on.
		$old  = array( 'report' => null, 'all' => null, 'pieces' => array() ) + $in;
		$text = static fn( array $in ): string => self::text( AB_MCP_Transfer_View::html( self::view( $in, array( 'chain' => $chain ) ) ) );
		self::assertStringContainsString( 'so it ended there. For the rest, click Fetch the state from staging.', $text( $old ) );
		self::assertMatchesRegularExpression( '/so it ended there\.(?! For the rest)/', $text( array( 'pickup' => array( 'stage' => 'objects', 'notes' => array() ) ) + $old ) );
		// The button each of these names stands under it; once where the next sentence right below names it too.
		$at   = array( 'buttons' => array( 'put' => '<i>P</i>', 'anew' => '<i>N</i>', 'fetch' => '<i>F</i>', 'reload' => '<i>R</i>' ) );
		$list = static fn( array $in, array $chain ): string => AB_MCP_Transfer_View::html( $at + self::view( $in, array( 'chain' => $chain ) ) );
		self::assertStringContainsString( 'click Put this state live.</p><i>N</i><p', $list( $in, $chain ) );
		$html = $list( $old, array( 'done' => 0, 'back' => null ) + $chain );
		self::assertStringContainsString( 'click Fetch the state from staging.</p><i>F</i></div><p', $html );
		self::assertSame( 1, substr_count( $html, '<i>F</i>' ) );
		self::assertStringContainsString( 'Click Fetch the state from staging.</p><i>F</i>', $list( $old, array( 'left' => 0 ) + $chain ) );
		// What stopped it is the room of the protected folder: with that the click goes on.
		self::assertStringContainsString( 'try again.</p><i>P</i>', $list( $in, array( 'held' => 'Give the protected folder (ab-mcp-store) write permission. Then try again.' ) + $chain ) );
		self::assertStringContainsString( 'Put all live (3)', $block );
		self::assertStringContainsString( 'What went live stays live.', $block );
		self::assertStringNotContainsString( 'Undo all', $block, 'No button «Undo all» below, so no word of it (F1).' );
		// (6)
		$chain['back'] = array(
			'open'    => false,
			'print'   => '',
			'moved'   => 0,
			'held'    => '',
			'said'    => null,
			'preview' => array(
				'runs'    => array(
					array(
						'run'   => 17,
						'state' => str_repeat( 's', 64 ),
					),
				),
				'whole'   => 1,
				'trash'   => 0,
				'changed' => 0,
				'rest'    => 0,
				'later'   => 0,
				'gone'    => 0,
				'already' => 0,
				'unread'  => 0,
				'open'    => 0,
				'until'   => 0,
				'print'   => str_repeat( 'b', 64 ),
			),
		);
		$fetching = array_replace(
			$in,
			array(
				'pickup' => array(
					'stage'    => 'objects',
					'packages' => 7,
					'code'     => '',
					'way'      => \AB_MCP_Sync_Pickup::goes_on( 7 ),
					'notes'    => array(),
				),
			)
		);
		foreach ( array(
			'no state' => $none,
			'fetching' => $fetching,
		) as $case => $entrance ) {
			$html = AB_MCP_Transfer_View::html( self::view( $entrance, array( 'chain' => $chain ) ) );
			$back = self::form_of( $html, 'ab_mcp_transfer_all_back' );
			self::assertNotNull( $back, $case . ': ' . self::text( $html ) );
			self::assertFalse( $back->hasAttribute( 'data-ab-auto' ), $case );
			$text = self::text( self::block( $html ) );
			self::assertStringContainsString( '1 of 3 changes went live.', $text, $case );
			self::assertStringContainsString( 'What went live stays live. Undo all takes it back.', $text, $case );
			self::assertStringContainsString( 'Undo all puts 1 change back as it was before.', $text, $case );
			// Once something of it went back, not that it stays live; with nothing left to take back, no word of «Undo all».
			$went                      = $chain;
			$went['back']['said']      = array( 'whole' => 0, 'part' => 0, 'rest' => 1, 'not' => 1, 'done' => 2, 'of' => 2, 'stays' => 0 );
			$said                      = self::text( self::block( AB_MCP_Transfer_View::html( self::view( $entrance, array( 'chain' => $went ) ) ) ) );
			self::assertStringNotContainsString( 'stays live', $said, $case );
			self::assertStringContainsString( 'Undo all takes it back.', $said, $case );
			$went['back']['preview']['runs']  = array();
			$went['back']['preview']['whole'] = 0;
			$said                             = self::text( self::block( AB_MCP_Transfer_View::html( self::view( $entrance, array( 'chain' => $went ) ) ) ) );
			self::assertStringContainsString( '1 of 3 changes went live.', $said, $case );
			self::assertStringNotContainsString( 'Undo all', $said, $case );
			self::assertStringNotContainsString( 'Put all live (3)', $text, $case );
			// Without a current state the card has no button «Put this state live»: nothing sends her to it first.
			$put   = array(
				'click' => null,
				'other' => false,
			);
			$whole = self::text( AB_MCP_Transfer_View::html( self::view( $entrance, array( 'put' => $put ) ) ) );
			self::assertStringNotContainsString( 'To put changes live, use Put this state live above.', $whole, $case );
			self::assertStringContainsString( 'no state' === $case ? 'AlphaBridge has to look at the copy again to see what changed there. Click Fetch the state from staging.' : 'The list appears here once AlphaBridge has looked at the whole copy. That goes on above.', $whole, $case );
			$here = 'Here you see what stayed on the copy and why, and what already went live.';
			self::assertStringContainsString( 'To put changes live, use Put this state live above. ' . $here, self::text( AB_MCP_Transfer_View::html( self::view( $in, array( 'put' => $put ) ) ) ), 'With one it does.' );
			// Nor while another person puts live: the card has no button then (put_button(), F8).
			$whole = self::text( AB_MCP_Transfer_View::html( self::view( $in, array( 'put' => array( 'other' => true ) + $put ) ) ) );
			self::assertStringNotContainsString( 'To put changes live, use Put this state live above.', $whole );
			self::assertStringContainsString( $here, $whole );
		}
	}

	/* ------------------------------------ an image its contents name (needs) */

	/**
	 * «klick-rest-geht-live», Teil 4, a. Prüft, with an image changed on
	 * staging, a conflict before it and two pages that name it (needs): the
	 * image goes first, each of them holds its entry; where the image has no
	 * button, none of them goes, and they wait under single; where it was
	 * taken over for this report already, they go without needs.
	 * Sonst: the conflict goes before its image, or a page without it.
	 */
	public function testWhatNamesAnImageGoesAfterItOrNotAtAll(): void {
		$image = self::piece( 5, array( 'kind' => 'attachment', 'subtype' => '', 'ref' => '55', 'action' => 'take_over' ) );
		$needs = array(
			'pieces'   => 2,
			'same'     => 0,
			'live'     => 0,
			'count'    => 1,
			'rows'     => array( self::row( 1, self::button( 0, 0, true ) ) ),
			'put'      => array(
				'rows'  => array( 1 => array( 'pair' => 9, 'key' => 'post|201' ) ),
				'needs' => array( 'post|201' => array( 5 ), 'post|107' => array( 5 ) ),
			),
		);
		$goes  = static fn( array $first ): array => array_map( static fn( array $one ): array => array( $one['n'], $one['needs'] ?? array() ), self::entrance( array( $first, self::piece( 6 ), self::piece( 7 ) ), array(), array( 'unpaired' => $needs ) )['all']['goes'] );
		self::assertSame( array( array( 5, array() ), array( 1, array( 5 ) ), array( 6, array() ), array( 7, array( 5 ) ) ), $goes( $image ) );
		$held = array( 'verdict' => 'locked', 'form' => null ) + $image;
		self::assertSame( array( array( 6, array() ) ), $goes( $held ) );
		self::assertSame( array( 'single' => 2, 'locked' => 1 ), array_filter( self::entrance( array( $held, self::piece( 6 ), self::piece( 7 ) ), array(), array( 'unpaired' => $needs ) )['all']['waits'] ) );
		self::assertSame( array( array( 1, array() ), array( 6, array() ), array( 7, array() ) ), $goes( array( 'form' => null, 'result' => self::taken() ) + $image ) );
	}

	/**
	 * The same, from the report. Prüft AB_MCP_Transfer::images_named(),
	 * image_differs() and needs(): an image in the contents counts, also one
	 * a pattern that comes along names; the featured image, the parent of an
	 * image and what an image names do not; an image counts while staging
	 * changed it or it was not read there, not where it is the same or
	 * changed alike.
	 * Sonst: a page stands on the live site with an empty place for an image.
	 */
	public function testAPieceNeedsTheImagesOfItsContentsThatDiffer(): void {
		$call  = static fn( string $name, ...$args ) => ( new \ReflectionMethod( \AB_MCP_Transfer::class, $name ) )->invoke( null, ...$args );
		$site  = static fn( string $at, int $id, string $kind = 'attachment' ): array => array( 'at' => $at, 'space' => 'post', 'id' => $id, 'kind' => $kind, 'pair' => 1 );
		$entry = static fn( string $kind, array ...$bound ): array => array( 'kind' => $kind, 'single' => array( 'bound' => $bound ) );
		$named = $call( 'images_named', $entry( 'post', $site( 'post_content', 5 ), $site( 'meta:_thumbnail_id', 6 ), $site( 'post_content', 7, 'post' ), $site( 'post_parent', 8 ) ) );
		self::assertSame( array( 'attachment|5' ), $named );
		self::assertSame( array(), $call( 'images_named', $entry( 'attachment', $site( 'post_content', 5 ) ) ) );
		$image = static fn( string $staging, string $result = 'x' ): array => array( 'kind' => 'attachment', 'result' => $result, 'sides' => array( 'staging' => $staging ), 'pair' => array( 'id' => 1 ) );
		self::assertSame( array( true, true, false, false, false ), array_map( static fn( array $one ): bool => $call( 'image_differs', $one ), array( $image( 'changed' ), $image( 'not_compared' ), $image( 'unchanged' ), $image( 'changed', 'changed_alike' ), array( 'pair' => null ) + $image( 'changed' ) ) ) );
		self::assertSame(
			array( 'post|1' => array( 'attachment|5' => 40 ), 'post|2' => array( 'attachment|6' => 41 ) ),
			$call( 'needs', array( 'post|1' => array( 'with' => array() ), 'post|2' => array( 'with' => array( 'post|9' ) ), 'post|3' => array( 'with' => array() ) ), array( 'attachment|5' => 40, 'attachment|6' => 41 ), array( 'post|1' => array( 'attachment|5' ), 'post|9' => array( 'attachment|6' ), 'post|3' => array( 'attachment|7' ) ) )
		);
	}

	/* ------------------------ only a rule of the piece leaves it behind */

	/** A run the check before the first write closed over its one object, with its steps. */
	private static function checked( array $over = array(), array $check = array(), string $write = 'planned' ): array {
		return array(
			array_replace( array( 'run_id' => 3, 'state' => 'closed_aborted', 'plan' => array( 'objects' => array( array( 'seq' => 2, 'n' => 4 ) ) ) ), $over ),
			array(
				array( 'seq' => 1, 'op' => 'check', 'state' => 'failed', 'result' => array_replace( array( 'whole' => true, 'findings' => array( array( 'seq' => 2, 'lock' => 'post:page_template' ) ) ), $check ) ),
				array( 'seq' => 2, 'op' => 'write', 'state' => $write, 'result' => null ),
				array( 'seq' => 3, 'op' => 'verify', 'state' => 'planned', 'result' => null ),
			),
		);
	}

	/**
	 * «klick-rest-geht-live», Teil 2. Prüft AB_MCP_Transfer_Held::findings():
	 * the findings where the check went over all, each is a lock of the list
	 * and no write step began; else null: a check not whole, no finding, one
	 * without a lock, with a lock not of the list, a write step begun, done
	 * or skipped, a step that does not read, steps other than those of the
	 * plan. And that before a run only what concerns the piece counts.
	 * Sonst: the chain goes on past what is no rule of the piece alone.
	 */
	public function testOnlyARuleOfThePieceLeavesItBehind(): void {
		$rule = array( 'seq' => 2, 'lock' => 'post:page_template' );
		$of   = static fn( array $of ) => \AB_MCP_Transfer_Held::findings( ...$of );
		self::assertSame( array( $rule ), $of( self::checked() ) );
		$unread              = self::checked();
		$unread[1][2]        += array( 'unread' => array( 'result' ) );
		$none                = self::checked();
		$none[1]             = array( $none[1][0] );
		foreach ( array(
			'not whole'       => self::checked( array(), array( 'whole' => null ) ),
			'no finding'      => self::checked( array(), array( 'findings' => array() ) ),
			'no lock'         => self::checked( array(), array( 'findings' => array( $rule, array( 'seq' => 2, 'code' => 'ab_mcp_sync_rows_unread' ) ) ) ),
			'another lock'    => self::checked( array(), array( 'findings' => array( array( 'seq' => 2, 'lock' => '*:unreadable_value' ) ) ) ),
			'begun'           => self::checked( array(), array(), 'begun' ),
			'done'            => self::checked( array(), array(), 'done' ),
			'skipped'         => self::checked( array(), array(), 'skipped' ),
			'unread'          => $unread,
			'no write step'   => $none,
			'another plan'    => self::checked( array( 'plan' => array( 'objects' => array( array( 'seq' => 2 ), array( 'seq' => 3 ) ) ) ) ),
			'a plan unread'   => self::checked( array( 'plan' => null ) ),
		) as $case => $one ) {
			self::assertNull( $of( $one ), $case );
		}
		$lock = static fn( string $key ): \WP_Error => new \WP_Error( 'ab_mcp_sync_locked', '', array( 'lock' => array( 'key' => $key ) ) );
		self::assertTrue( \AB_MCP_Transfer_Held::refused( new \WP_Error( 'ab_mcp_sync_push_changed', '' ) ) );
		self::assertTrue( \AB_MCP_Transfer_Held::refused( $lock( 'post:slug_collision' ) ) );
		foreach ( array( $lock( 'post:lock_unread' ), new \WP_Error( 'ab_mcp_sync_locked', '' ), new \WP_Error( 'ab_mcp_sync_report_expired', '' ), new \WP_Error( 'ab_mcp_sync_push_packages', '' ), new \WP_Error( 'ab_mcp_sync_decide_idle', '' ), new \WP_Error( 'ab_mcp_sync_run_resources', '' ), new \WP_Error( 'ab_mcp_sync_rows_unread', '' ) ) as $refused ) {
			self::assertFalse( \AB_MCP_Transfer_Held::refused( $refused ), $refused->get_error_code() );
		}
	}

	/** A run of one object closed with findings, with its steps: the result of its check of the run and the states of its steps replaced. */
	private static function verified( array $check = array(), array $states = array(), string $state = 'closed_findings' ): array {
		$steps = array(
			array( 'seq' => 1, 'op' => 'check', 'state' => 'done', 'result' => null ),
			array( 'seq' => 2, 'op' => 'write', 'state' => 'done', 'result' => array( 'live_ref' => '40' ) ),
			array( 'seq' => 3, 'op' => 'post', 'state' => 'done', 'result' => null ),
			array( 'seq' => 4, 'op' => 'verify', 'state' => 'done', 'result' => array_replace( array( 'writes' => 1, 'written' => 1, 'findings' => array( self::found( 'sample' ) ) ), $check ) ),
		);
		foreach ( $states as $i => $one ) {
			$steps[ $i ]['state'] = $one;
		}
		return array( array( 'run_id' => 3, 'state' => $state, 'plan' => array( 'objects' => array( array( 'seq' => 2, 'n' => 4 ) ) ) ), $steps );
	}

	/** A finding of the check of a run. */
	private static function found( string $key, ?string $class = 'unchecked' ): array {
		return array( 'seq' => 0, 'key' => $key ) + ( null === $class ? array() : array( 'class' => $class ) ) + array( 'message' => 'The class is not read from this: wrong, unchecked.' );
	}

	/**
	 * «klick-pruefung-unklar», 1. Prüft AB_MCP_Transfer_Held::came_to(): a
	 * run whose check came to its end, with each step done and every finding
	 * unchecked, took its piece over; with the fatal error in the log beside
	 * them it is that alone; with anything else, without a class, not to its
	 * end, not written whole or taken back it stopped. It is unsure only
	 * where a part of the check did not run: new lines alone are read.
	 * Sonst: a damage counts as taken over and the click goes on over it.
	 */
	public function testOnlyWhatCouldNotBeCheckedCountsAsTakenOver(): void {
		$is     = static fn( array $of ): array => array_values( \AB_MCP_Transfer_Held::came_to( ...$of ) );
		$lines  = self::found( 'log_lines' );
		$fatal  = self::found( 'log_fatal', 'wrong' );
		$with   = static fn( array ...$found ): array => self::verified( array( 'findings' => $found ) );
		$unread = self::verified();
		$unread[1][1] += array( 'unread' => array( 'result' ) );
		$back          = self::verified();
		$back[1][]     = array( 'seq' => 5, 'op' => 'revert', 'state' => 'done', 'result' => null );
		self::assertSame( array( 'done', false, false ), $is( self::verified( array( 'findings' => array() ), array(), 'closed_done' ) ) );
		self::assertSame( array( 'unchecked', false, true ), $is( self::verified() ) );
		self::assertSame( array( 'unchecked', false, false ), $is( $with( $lines ) ), 'Its check did run.' );
		self::assertSame( array( 'unchecked', false, true ), $is( $with( self::found( 'probe' ), $lines ) ) );
		self::assertSame( array( 'fatal', true, false ), $is( $with( $fatal ) ) );
		self::assertSame( array( 'fatal', true, true ), $is( $with( self::found( 'probe' ), $fatal ) ) );
		self::assertSame( array( 'closed', true, false ), $is( $with( self::found( 'sample', 'wrong' ), $fatal ) ), 'The crash is said also beside another cause.' );
		foreach ( array(
			'wrong'            => $with( self::found( 'hash', 'wrong' ) ),
			'wrong beside'     => $with( self::found( 'sample' ), self::found( 'hash', 'wrong' ) ),
			'no class'         => $with( self::found( 'sample', null ) ),
			'another class'    => $with( self::found( 'sample', 'odd' ) ),
			'no finding'       => $with(),
			'none that reads'  => self::verified( array( 'findings' => array( 'text' ) ) ),
			'not to its end'   => self::verified( array( 'stage' => 'log' ) ),
			'nothing written'  => self::verified( array( 'writes' => 0, 'written' => 0 ) ),
			'one not written'  => self::verified( array( 'writes' => 2 ) ),
			'a step failed'    => self::verified( array(), array( 1 => 'failed' ) ),
			'caches skipped'   => self::verified( array(), array( 2 => 'skipped' ) ),
			'check not done'   => self::verified( array(), array( 3 => 'planned' ) ),
			'a step unread'    => $unread,
			'on its way back'  => $back,
			'aborted'          => self::verified( array(), array(), 'closed_aborted' ),
			'closed as checked' => self::verified( array(), array(), 'closed_checked' ),
			'no steps'         => array( self::verified()[0], array() ),
		) as $case => $one ) {
			self::assertSame( array( 'closed', false, false ), $is( $one ), $case );
			self::assertFalse( \AB_MCP_Transfer_Held::done( ...$one ), $case );
		}
		self::assertTrue( \AB_MCP_Transfer_Held::done( ...self::verified() ) );
		// A swap that broke a page and was taken back, after which the page still ended in an error: down, whatever the check found at the end.
		$broke = self::verified( array(), array( 1 => 'failed' ) );
		self::assertArrayNotHasKey( 'down', \AB_MCP_Transfer_Held::came_to( ...$broke ) );
		$broke[1][1]['result'] = array( 'down' => true ) + (array) ( $broke[1][1]['result'] ?? array() );
		self::assertTrue( \AB_MCP_Transfer_Held::came_to( ...$broke )['down'] );
	}

	/**
	 * «klick-neu-erst-fertig». Prüft AB_MCP_Transfer_Held::drafts() and
	 * draft(): a run that left its new post as a draft for a cause of the
	 * piece only leaves it behind, also with a step skipped as it waits for
	 * it and with a finding that could not be checked; it never counts as
	 * taken over, and came_to() says all the same that its check did not run
	 * whole. Null, and so the chain stops: a cause outside the piece
	 * (held false), a step unclear without a draft, a damage or a fatal
	 * error beside it, a check not to its end, a step that does not read, a
	 * way back, no draft.
	 * Sonst: the click goes on over an error of the database or a damage, or
	 * without a word over a check that never ran.
	 */
	public function testOnlyADraftLeftForACauseOfThePieceLeavesItBehind(): void {
		$step = self::found( 'step', 'wrong' );
		$run  = static function ( array $result = array(), array $check = array(), array $more = array() ) use ( $step ): array {
			$run                 = self::verified( $check + array( 'written' => 0, 'findings' => array( $step ) ), array( 1 => 'unclear' ) );
			$run[1][1]['result'] = array_replace( array( 'live_ref' => null, 'draft' => array( 'live_ref' => '40', 'held' => true ) ), $result );
			return array( $run[0], array_merge( $run[1], $more ) );
		};
		$left = array( array( 'seq' => 2, 'lock' => 'post:draft', 'facts' => array( 'live_ref' => 40 ) ) );
		$skip = array( 'seq' => 5, 'op' => 'write', 'state' => 'skipped', 'result' => null );
		self::assertSame( 40, \AB_MCP_Transfer_Held::draft( $run()[1][1] ) );
		self::assertSame( 0, \AB_MCP_Transfer_Held::draft( self::verified()[1][1] ) );
		foreach ( array( $run(), $run( array(), array( 'findings' => array( $step, $step, self::found( 'probe' ) ) ), array( $skip ) ) ) as $one ) {
			self::assertSame( $left, \AB_MCP_Transfer_Held::drafts( $one[1] ) );
			self::assertFalse( \AB_MCP_Transfer_Held::done( ...$one ) );
		}
		$unsure = static fn( string $key, array $result = array() ): array => \AB_MCP_Transfer_Held::came_to( ...$run( $result, array( 'findings' => array( $step, self::found( $key ) ) ) ) );
		self::assertSame( array( 'is' => 'closed', 'fatal' => false, 'unsure' => true ), $unsure( 'probe' ) );
		self::assertFalse( $unsure( 'log_lines' )['unsure'], 'New lines alone are read.' );
		// So where the run went on without what its check before the first write refused.
		$went = $run( array( 'live_ref' => '40', 'draft' => null ), array( 'findings' => array( $step, self::found( 'probe' ) ) ), array( $skip, array( 'seq' => 1, 'op' => 'check', 'state' => 'done', 'result' => array( 'fell' => array( 5 => 'own' ) ) ) ) );
		self::assertTrue( \AB_MCP_Transfer_Held::came_to( ...$went )['unsure'] );
		self::assertFalse( $unsure( 'probe', array( 'live_ref' => '40', 'draft' => null ) )['unsure'], 'No draft: the click stops at it.' );
		foreach ( array(
			'not held'         => $run( array( 'draft' => array( 'live_ref' => '40', 'held' => false ) ) ),
			'no draft'         => $run( array( 'live_ref' => '40', 'draft' => null ) ),
			'a damage'         => $run( array(), array( 'findings' => array( $step, self::found( 'hash', 'wrong' ) ) ) ),
			'a fatal error'    => $run( array(), array( 'findings' => array( $step, self::found( 'log_fatal', 'wrong' ) ) ) ),
			'not to its end'   => $run( array(), array( 'stage' => 'log' ) ),
			'a step failed'    => $run( array(), array(), array( array( 'state' => 'failed' ) + $skip ) ),
			'a step unread'    => $run( array(), array(), array( $skip + array( 'unread' => array( 'result' ) ) ) ),
			'on its way back'  => $run( array(), array(), array( array( 'op' => 'revert' ) + $skip ) ),
			'all of it is done' => self::verified(),
		) as $case => $one ) {
			self::assertNull( \AB_MCP_Transfer_Held::drafts( $one[1] ), $case );
		}
	}

	/** The findings of a check, each its key ('' for one that is no lock) and the state of the write step; whether the piece alone stays. */
	public static function findings_of_a_check(): array {
		$out = array();
		foreach ( array( '*:meta_without_rule', '*:meta_refused', '*:possible_reference', '*:credential_field', '*:unread_credential', '*:script', '*:html_outside_kses', '*:php_object', '*:reference_spelling', '*:unread_reference', '*:language', '*:language_apart', 'post:create_with_object_meta', 'post:reference_unmapped', 'post:field_unmapped', 'post:taxonomy_rule', 'post:sanitizer', 'post:slug_collision', 'post:password_protected', 'post:page_template', 'post:builder', 'post:builder_unknown', 'post:builder_right', 'post:builder_inactive', 'post:builder_site', 'post:builder_missing', 'post:builder_off', 'post:builder_design', 'post:builder_text', 'post:status_rule', 'post:status_date', 'post:menu_automatic', 'post:home', 'post:author_unknown', 'post:thumbnail', 'post:meta_rule', 'post:meta_spelling', 'post:term_order', 'attachment:replace_file', 'attachment:shared_path', 'attachment:file_type', 'attachment:file_too_large', 'attachment:unsafe_path', 'attachment:uploads_by_code' ) as $key ) {
			$out[ $key ] = array( array( $key ), 'planned', true );
		}
		foreach ( array( '*:unreadable_value', 'post:content_missing', 'attachment:missing_file' ) as $key ) {
			$out[ $key ] = array( array( $key ), 'planned', false );
		}
		return $out + array(
			'a code without a key'   => array( array( '' ), 'planned', false ),
			'a key beside such one'  => array( array( 'post:page_template', '' ), 'planned', false ),
			'a write step was begun' => array( array( 'post:page_template' ), 'begun', false ),
		);
	}

	/**
	 * «klick-rest-geht-live», the fixed list. Prüft: each key of the list
	 * alone leaves its piece behind, and the chain goes on; a key that is not
	 * of it, a finding without a key, also beside one of the list, or a write
	 * step begun stops the chain.
	 * Sonst: a key falls off the list unseen and stops the click, or one that
	 * is no rule of the piece alone comes onto it.
	 */
	#[DataProvider( 'findings_of_a_check' )]
	public function testEachKeyOfTheListLeavesItsPieceAndNothingElseDoes( array $keys, string $write, bool $stays ): void {
		$found = array_map( static fn( string $key ): array => array( 'seq' => 2 ) + ( '' === $key ? array( 'code' => 'ab_mcp_sync_rows_unread' ) : array( 'code' => 'ab_mcp_sync_locked', 'lock' => $key ) ), $keys );
		self::assertSame( $stays ? $found : null, \AB_MCP_Transfer_Held::findings( ...self::checked( array(), array( 'findings' => $found ), $write ) ) );
	}

	/**
	 * «klick-rest-geht-live», the reason of a row. Prüft
	 * AB_MCP_Transfer_Held::reason(): the lock of the piece with its facts
	 * only where that is the one finding; with another beside it, or found on
	 * what goes with it alone, without facts; what only went with it gets
	 * none, but its own finding where it has one. The same where the plan
	 * refuses it before a run (why_refused()), only for a lock of the list.
	 * Sonst: a page is said to have an address that is not free where the
	 * image it brings is what holds it.
	 */
	public function testTheReasonNamesWhatThePieceItselfWasRefusedFor(): void {
		$run  = array( 'plan' => array( 'selection' => array( 'single_item' => 4 ), 'objects' => array( array( 'seq' => 2, 'n' => 9 ), array( 'seq' => 3, 'n' => 4 ) ) ) );
		$slug = array( 'seq' => 3, 'lock' => 'post:slug_collision', 'facts' => array( 'slug' => 'team' ) );
		$file = array( 'seq' => 2, 'lock' => 'attachment:file_type' );
		$of   = static fn( array $found, int $n = 0 ) => ( new \ReflectionMethod( \AB_MCP_Transfer_Held::class, 'reason' ) )->invoke( null, $run, $found, $n );
		self::assertSame( array( 'lock' => 'post:slug_collision', 'facts' => array( 'slug' => 'team' ) ), $of( array( $slug ) ) );
		self::assertSame( $of( array( $slug ) ), $of( array( $slug ), 4 ) );
		self::assertSame( array( 'lock' => 'post:slug_collision', 'facts' => array() ), $of( array( $file, $slug ) ) );
		self::assertSame( array( 'lock' => 'attachment:file_type', 'facts' => array() ), $of( array( $file ) ) );
		self::assertSame( array( 'lock' => 'attachment:file_type', 'facts' => array() ), $of( array( $file ), 9 ) );
		self::assertNull( $of( array( $slug ), 9 ) );
		$lock = static fn( string $key ): \WP_Error => new \WP_Error( 'ab_mcp_sync_locked', '', array( 'n' => 4, 'lock' => array( 'key' => $key ), 'facts' => array( 'slug' => 'team' ) ) );
		self::assertSame( $of( array( $slug ) ), \AB_MCP_Transfer_Held::why_refused( $lock( 'post:slug_collision' ), 4 ) );
		self::assertSame( array( 'lock' => 'post:slug_collision', 'facts' => array() ), \AB_MCP_Transfer_Held::why_refused( $lock( 'post:slug_collision' ), 9 ) );
		self::assertNull( \AB_MCP_Transfer_Held::why_refused( $lock( 'post:content_missing' ), 4 ) );
		self::assertNull( \AB_MCP_Transfer_Held::why_refused( new \WP_Error( 'ab_mcp_sync_push_changed', '' ), 4 ) );
	}

	/**
	 * «klick-rest-geht-live», the page whose image stays. Prüft
	 * AB_MCP_Transfer::left_rows() with what choose() counts: a page and a
	 * conflict that name an image the report holds back have no button, say
	 * why and count among those without one, never as waiting for their own
	 * button; one whose image goes or is here keeps its button; one whose
	 * image came without its file says that; one the report holds back
	 * itself keeps its own reason. One whose row stands on another page has
	 * the same reason for the list «Stayed on the copy» (left of put).
	 * Sonst: «waits for its own button below» over a button that takes the
	 * page without its image.
	 */
	public function testAPageWhoseImageStaysHasNoButtonAndSaysWhy(): void {
		$image = self::piece( 5, array( 'kind' => 'attachment', 'subtype' => '', 'ref' => '55', 'action' => 'take_over' ) );
		$of    = static function ( array $image, array $stays, array $page = array(), array $taken = array() ): array {
			$put = array(
				'rows'  => array( 1 => array( 'pair' => 9, 'key' => 'post|201' ) ),
				'needs' => array_fill_keys( array( 'post|201', 'post|107', 'post|301', 'post|302' ), array( 'attachment|55' => 5 ) ),
				'stays' => array_fill_keys( $stays, true ),
				'goal'  => array( 'post|107' => array( 'goes' => true ), 'post|301' => array( 'goes' => true ), 'post|302' => array( 'goes' => false ), 'post|303' => array( 'goes' => true ) ),
				'set'   => array(),
			);
			$in  = self::entrance( array( $image, self::piece( 6 ), self::piece( 7, $page ) ), array(), array( 'unpaired' => array( 'pieces' => 3, 'same' => 0, 'live' => 0, 'count' => 1, 'rows' => array( self::row( 1, self::button( 0, 0, true ) ) ), 'put' => $put ) ) );
			$out = ( new \ReflectionMethod( \AB_MCP_Transfer::class, 'left_rows' ) )->invoke( null, $in, $taken );
			return array( $out['unpaired']['rows'][0]['decide'], $out['pieces'][2], $out['pieces'][1], array_filter( AB_MCP_Transfer_All::choose( $out )['waits'] ), array_map( static fn( array $one ): ?array => $one['why'] ?? null, $out['unpaired']['put']['left'] ?? array() ) );
		};
		$held  = array( 'verdict' => 'locked', 'form' => null ) + $image;
		list( $row, $page, $plain, $waits, $left ) = $of( $held, array( 'post|201', 'post|107', 'post|301', 'post|302' ) );
		self::assertSame( array( 'refused', array(), null, array() ), array( $row['way'], $row['refused']['why'], $page['form'], $page['refused']['why'] ) );
		self::assertSame( self::piece( 6 ), $plain );
		self::assertSame( array( 'locked' => 3 ), $waits );
		self::assertSame( array( 'post|301' => array() ), $left, 'The one whose row stands on another page.' );

		list( $row, $page, , $waits ) = $of( $image, array() );
		self::assertSame( array( self::button( 0, 0, true ), self::piece( 7 ), array() ), array( $row, $page, $waits ) );
		list( $row, $page ) = $of( array( 'form' => null, 'refused' => array( 'code' => 'ab_mcp_sync_media_missing', 'file' => 'bild.jpg', 'image' => true ) ) + $image, array() );
		self::assertSame( array( true, null, true, null ), array( $row['refused']['image'], $row['refused']['why'] ?? null, $page['refused']['image'], $page['refused']['why'] ?? null ) );
		$own = array( 'form' => null, 'verdict' => 'waits', 'held' => array( array( 'kind' => 'post', 'case' => 5 ) ) );
		self::assertSame( self::piece( 7, $own ), $of( $held, array( 'post|107' ), $own )[1] );
		self::assertSame( self::piece( 7 ), $of( $held, array( 'post|107' ), array(), array( 5 => array( 'state' => 'closed_done' ) ) )[1], 'Its image was taken over for this report.' );

		// The same where only its check could not tell («klick-pruefung-unklar»); not where it stopped.
		require_once __DIR__ . '/PutLivePageTest.php';
		$db     = new PutLivePageRunsWpdb();
		$status = new \ReflectionProperty( \AB_MCP_Sync_Schema::class, 'status' );
		foreach ( array( 'unchecked', 'wrong' ) as $class ) {
			$db->steps[3] = array_map( static fn( array $step ): array => array_replace( $step, array( 'run_id' => '3', 'pair_id' => null, 'phase' => '3', 'depends' => null, 'parts' => null, 'time' => '0', 'result' => \AB_MCP_Sync_Canon::encode( (array) $step['result'] ) ) ), self::verified( array( 'findings' => array( self::found( 'sample', $class ) ) ) )[1] );
			$GLOBALS['wpdb'] = $db;
			$status->setValue( null, array( 'available' => true, 'reason' => null ) );
			try {
				$page = $of( $held, array( 'post|107' ), array(), array( 5 => array( 'run_id' => 3, 'state' => 'closed_findings' ) ) )[1];
			} finally {
				$status->setValue( null, null );
				$GLOBALS['wpdb'] = new \AbTestSyncWpdb();
			}
			self::assertSame( 'unchecked' === $class, self::piece( 7 ) === $page, $class );
		}
	}
}
