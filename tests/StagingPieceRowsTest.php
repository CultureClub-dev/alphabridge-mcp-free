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
 * - B-3: the result read from the run and its steps names what came along
 *   and what stays, by name; closed otherwise, what stays written and the
 *   way.
 * - B-5 (P2): the mark that lets the page go on by itself (data-ab-auto,
 *   assets/admin.js) stands only on the form of a fetching that goes on
 *   without an error and on «Go on» of the open run of this person; an
 *   error gives its sentence and the button of its way, done nothing.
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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/class-page-cache.php';
require_once __DIR__ . '/../includes/class-preview-protection.php';
require_once __DIR__ . '/../includes/tools/class-tools-staging.php';
require_once __DIR__ . '/sync-run-stubs.php';
require_once __DIR__ . '/SyncTrustSites.php';
require_once __DIR__ . '/sync-stubs.php';
require_once __DIR__ . '/../includes/sync/class-sync-pickup.php';

final class StagingPieceRowsTest extends TestCase {
	use SyncTrustSites;

	/** What a sentence for a person never holds: a tool, a case, an entry or run number. */
	const NOT_FOR_A_PERSON = '/\bwp_[a-z_]+|\bcase\b|\bentry \d|\brun \d|\bab_mcp_/i';

	/** AnswerWayTest::WAY, the part a sentence of the page uses. */
	const WAY = '/\b(AlphaBridge →|[Uu]se |[Aa]sk |[Cc]heck |[Cc]hoose |[Cc]lick(?:ed)? Put this state live )/';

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
				'held'     => array( array( 'at' => 'post_parent', 'space' => 'post', 'id' => 30, 'kind' => 'post', 'subtype' => 'page', 'name' => 'page parent-page', 'case' => 0, 'verdict' => 'locked', 'why' => 'The parent page is new (case 0).', 'listed' => true ) ),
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
					'#button'   => 'Put live',
				),
			),
			$forms,
			'One form, the one of the piece that goes: ' . self::text( $html )
		);
		$row = self::row( $html, 4 );
		self::assertStringContainsString( 'About us', $row );
		self::assertStringContainsString( 'Page', $row );
		self::assertStringContainsString( 'changed', $row );
		self::assertStringContainsString( 'Your visitors see it at once.', $row, 'What the click does stands before the click.' );
		self::assertStringContainsString( '1 image', $row );
		$row = self::row( $html, 9 );
		self::assertStringContainsString( 'This waits for page “parent-page”, which has to go live first.', $row, 'The reason by name.' );
		self::assertMatchesRegularExpression( self::WAY, $row, 'And the way.' );
		self::assertDoesNotMatchRegularExpression( self::NOT_FOR_A_PERSON, $row );
		self::assertStringContainsString( 'State of the copy on ', self::text( $html ) );

		// After the clone (x): what changed only on the live site as a number, one it cannot tell apart in a block of its own with the way, no form.
		$both = array(
			'same'  => 312,
			'live'  => 2,
			'count' => 1,
			'rows'  => array( array( 'n' => 11, 'kind' => 'post', 'subtype' => 'page', 'identity' => array( 'post_name' => 'contact' ), 'why' => 'choose' ) ),
		);
		$html = AB_MCP_Transfer_View::html( self::view( self::entrance( array( $goes, $held ), array( 'unpaired' => $both ) ) ) );
		self::assertStringContainsString( '2 changes made only on the live site stay as they are.', self::text( $html ) );
		self::assertStringNotContainsString( '312', self::text( $html ), 'Nothing to do with what is the same.' );
		self::assertCount( 1, self::forms( $html ), 'No form in the block.' );
		$row = self::row( $html, 11 );
		self::assertStringContainsString( 'This is on the copy and on the live site, and AlphaBridge cannot tell whether the two belong together. So the live site stays as it is. Make your change directly there, or let your AI assistant link the two and then click Put this state live again.', $row );
		self::assertMatchesRegularExpression( self::WAY, $row, 'And the way.' );
		self::assertDoesNotMatchRegularExpression( self::NOT_FOR_A_PERSON, $row );
	}

	/**
	 * «Stayed on the copy», first, right before «Different on the copy and on the live site» and the list. Prüft: each reason
	 * has its sentence once and under it what it holds for by the words of
	 * the card, ten at most and the rest counted; a menu something was
	 * removed from says first which one, with three names at most; a setting
	 * its place in wp-admin; what the click tried says what its row above
	 * says; one without a word is counted; the settings of a theme have the
	 * one sentence; at the end the one note about plugins. Names escaped, no
	 * button. Nothing stayed: no heading and no note.
	 * Sonst: red at 4084c871, the card sends the person here to read why, and
	 * nothing here says it.
	 */
	public function testWhatStayedOnTheCopyIsListedByItsReason(): void {
		$one   = static fn( string $why, string $kind, string $ref, string $subtype = '', string $name = '' ): array => array( 'kind' => $kind, 'subtype' => $subtype, 'live' => '0', 'ref' => $ref, 'name' => $name, 'why' => $why );
		$held  = self::piece( 9, array( 'verdict' => 'waits', 'held' => array( array( 'at' => 'post_parent', 'kind' => 'post', 'subtype' => 'page', 'name' => 'page parent-page', 'case' => 0, 'listed' => true ) ) ) );
		$stays = array(
			'post|109'                   => $one( 'row', 'post', '109', 'page', 'about' ),
			'theme_mod|astra/a'          => $one( 'theme', 'theme_mod', 'astra/a' ),
			'font|x'                => $one( '', 'font', 'x' ),
			'option|blogdescription'     => $one( 'pro', 'option', 'blogdescription' ),
			'font|y'                => $one( 'pro', 'font', 'y' ),
			'option|permalink_structure' => $one( 'setting', 'option', 'permalink_structure' ),
			'option|tag_base'            => $one( 'setting', 'option', 'tag_base' ),
			'core|locale'                => $one( 'setting', 'core', 'locale' ),
			'menu|3'                     => $one( 'part', 'menu', '3', 'nav_menu', 'haupt' ) + array( 'parts' => array( $one( '', 'post', '1', 'page', 'a<b>c' ), $one( '', 'post', '2', 'page', 'b' ), $one( '', 'post', '3', 'page', 'c' ), $one( '', 'post', '4', 'page', 'd' ), $one( '', 'post', '5', 'page', 'e' ) ) ),
			'#7'                         => $one( 'removed', 'post', '', 'page', 'weg' ),
			'post|8'                     => $one( 'gone', 'post', '8', 'page', 'dort-weg' ),
		);
		for ( $i = 1; $i < 13; $i++ ) {
			$stays[ 'post|3' . $i ] = $one( 'unclear', 'post', '3' . $i, 'page', 'seite-' . $i );
		}
		$both = array( 'same' => 0, 'live' => 0, 'count' => 1, 'rows' => array( array( 'n' => 11, 'kind' => 'post', 'subtype' => 'page', 'identity' => array( 'post_name' => 'contact' ), 'why' => 'choose' ) ) );
		$page = static fn( array $stays, bool $other = false ): string => AB_MCP_Transfer_View::html( self::view( self::entrance( array( $held ), array( 'unpaired' => $both ) ), array( 'put' => array( 'click' => null, 'other' => $other, 'stays' => $stays, 'marks' => false ) ) ) );
		$html = $page( $stays );
		$x    = self::xpath( $html );
		$list = $x->query( '//h3[.="Stayed on the copy"]/following-sibling::ul[1]' )->item( 0 );
		self::assertNotNull( $list, self::text( $html ) );
		$said = array();
		foreach ( $x->query( './li', $list ) as $li ) {
			$said[] = trim( (string) preg_replace( '/\s+/u', ' ', implode( ' | ', array_map( static fn( $node ): string => $node->textContent, iterator_to_array( $x->query( './p | ./ul/li[not(details)] | .//summary | .//details/ul/li', $li ) ) ) ) ) );
		}
		self::assertSame(
			array(
				'This was deleted on the live site, so the click does not bring it back. If you want it there again, restore it from the trash on the live site or create it there anew. | page “dort-weg”',
				'This was removed on the copy. The click leaves it on the live site. If you no longer need it, remove it there yourself. | page “weg”',
				'menu “haupt” | Removed from it on the copy: page “ac”, page “b”, page “c” and 2 more. The click does not remove this on the live site, so all of it stays there as it is. Please make your changes to it directly on the live site. | and 2 more | page “d” | page “e”',
				'This setting is made for each website separately, so it never goes live by itself. If you want it on the live site too, set it there under Settings → Permalinks. | setting “Permalink structure” | setting “Tag base”',
				'This setting is made for each website separately, so it never goes live by itself. If you want it on the live site too, set it there under Settings → General. | setting “Site Language”',
				'AlphaBridge Pro takes these live with the same click. Without Pro, make these changes directly on the live site. | tagline | and 1 more',
				'This is different on the copy and on the live site, and nothing shows where it was changed. If the version on the copy is the right one, make the change directly on the live site. | ' . implode( ' | ', array_map( static fn( int $i ): string => 'page “seite-' . $i . '”', range( 1, 10 ) ) ) . ' | and 2 more | page “seite-11” | page “seite-12”',
				'This waits for page “parent-page”, which has to go live first. Once that is done, click Put this state live again. | page “about”',
				'Please make this change directly on the live site. | 1 other item',
				'The click does not take over the settings of your theme. If you changed one on the copy, set it on the live site yourself, under Appearance → Customize.',
			),
			$said
		);
		self::assertStringNotContainsString( '<b>', $html );
		self::assertCount( 0, $x->query( './/button', $list ) );
		self::assertNull( $x->query( './following-sibling::*[1]', $list )->item( 0 ), 'The card with its button says it (own_text()).' );
		$alone = self::xpath( $page( $stays, true ) );
		$note  = $alone->query( '//h3[.="Stayed on the copy"]/following-sibling::ul[1]/following-sibling::*[1]' )->item( 0 );
		self::assertStringStartsWith( 'The click does not take over settings of plugins', (string) $note?->textContent, 'Without the button the list does.' );
		self::assertSame( array( 'Stayed on the copy', 'Different on the copy and on the live site (1)', 'Changed on the copy', 'What went live so far' ), array_map( static fn( $node ): string => $node->textContent, iterator_to_array( $x->query( '//h3' ) ) ), 'The answer first, then what waits for the person, then the list; each a heading of the section.' );

		// With Pro the next click brings the rest of the menu, so its way is another one.
		self::assertTrue( \AB_MCP_Put_Live::admit( StagingPieceRowsTestEntrance::class ) );
		try {
			$text = self::text( $page( $stays ) );
		} finally {
			\AB_MCP_Put_Live::admit( null );
		}
		self::assertStringContainsString( 'The click does not remove this on the live site, so all of it stays there as it is. Remove the same on the live site, then click Put this state live again.', $text );
		self::assertStringNotContainsString( 'Please make your changes to it directly', $text );

		// One with its row right below, under «Different on the copy and on the live site»: not here as well.
		$put                       = static fn( $decide ): array => array( 'rows' => array( array( 'decide' => $decide ) + $both['rows'][0] ), 'put' => array( 'rows' => array( 11 => array( 'key' => 'post|311' ) ) ) ) + $both;
		$form                      = array( 'way' => 'form', 'form' => 'f', 'effect' => array(), 'live' => 0 );
		$list                      = static fn( array $both ): string => AB_MCP_Transfer_View::stays_html( array( 'post|311' => $stays['post|311'] ), self::entrance( array(), array( 'unpaired' => $both ) ) );
		self::assertSame( '', $list( $put( $form ) ), 'One page, one reason, one place.' );
		self::assertStringContainsString( 'page “seite-11”', $list( $put( null ) ), 'Without a decision of its own it stays here.' );

		$html = $page( array() );
		self::assertStringNotContainsString( 'Stayed on the copy', $html );
		self::assertStringNotContainsString( 'settings of plugins', $html );
	}

	/**
	 * What the click tried and left, in the list «Stayed on the copy». Prüft:
	 * a piece that has its button above, a conflict that has its own, and one
	 * past the first page the next click takes stand in no line of it, and
	 * where nothing else stayed there is no list.
	 * Sonst: red at e4ee57be, the person is told to make by hand what the
	 * button above takes over.
	 */
	public function testWhatTheNextClickTakesIsNotListedAsStayed(): void {
		$one = static fn( string $ref ): array => array( 'kind' => 'post', 'subtype' => 'page', 'live' => '0', 'ref' => $ref, 'name' => 'seite-' . $ref, 'why' => 'row' );
		$row = static fn( int $n, array $decide ): array => array( 'n' => $n, 'kind' => 'post', 'subtype' => 'page', 'identity' => array(), 'why' => 'choose', 'decide' => $decide );
		$in  = array(
			'pieces'   => array( self::piece( 4, array( 'form' => str_repeat( 'f', 64 ) ) ) ),
			'unpaired' => array(
				'rows' => array( $row( 5, array( 'way' => 'form' ) ) ),
				'put'  => array(
					'goal'  => array( 'post|104' => array( 'goes' => true ), 'post|300' => array( 'goes' => true ), 'post|301' => array( 'goes' => true ) ),
					'rows'  => array( 5 => array( 'key' => 'post|105' ) ),
					'stays' => array( 'post|301' => true ),
				),
			),
		);
		$taken = array( 'post|104' => $one( '104' ), 'post|105' => $one( '105' ), 'post|300' => array( 'next' => true ) + $one( '300' ) );
		self::assertSame( '', AB_MCP_Transfer_View::stays_html( $taken, $in ) );
		$text = self::text( AB_MCP_Transfer_View::stays_html( $taken + array( 'post|301' => $one( '301' ) ), $in ) );
		self::assertStringContainsString( 'page “seite-301”', $text );
		foreach ( array( '104', '105', '300' ) as $ref ) {
			self::assertStringNotContainsString( 'seite-' . $ref, $text );
		}
	}

	/**
	 * One page, one reason, one place. Prüft, on the whole page: a page changed
	 * on both sites whose row under «On both sites» says why the click leaves
	 * it, by a rule of its own, by an image deleted here or as it changed
	 * since, is not in «Stayed on the copy» as well. There stand one whose
	 * row says no reason, one past the rows shown, and a page whose image did
	 * not come along; the list and those rows together are as many as the
	 * card counts.
	 * Sonst: red at a4e5de4d, the same sentence for the same page twice.
	 */
	public function testAPageWhoseRowSaysWhyIsNotInTheListAsWell(): void {
		$one  = static fn( string $ref, string $name ): array => array( 'kind' => 'post', 'subtype' => 'page', 'live' => '7', 'ref' => $ref, 'name' => $name, 'why' => 'row' );
		$row  = static fn( int $n, string $name, ?array $decide ): array => array( 'n' => $n, 'kind' => 'post', 'subtype' => 'page', 'identity' => array( 'post_name' => $name ), 'why' => 'choose', 'decide' => $decide );
		$no   = static fn( array $over ): array => $over + array( 'way' => 'refused', 'gone' => false, 'refused' => null, 'held' => array(), 'effect' => array() );
		$lock = array( 'code' => 'ab_mcp_sync_locked', 'text' => '', 'why' => array( 'lock' => '*:meta_without_rule', 'facts' => array() ) );
		$gone = array( array( 'kind' => 'attachment', 'id' => 7, 'case' => 4, 'name' => 'attachment 2026/12/haus.jpg' ) );
		$both = array(
			'same'  => 0,
			'live'  => 0,
			'count' => 23,
			'rows'  => array( $row( 11, 'regel', $no( array( 'refused' => $lock ) ) ), $row( 12, 'bild-weg', $no( array( 'held' => $gone ) ) ), $row( 13, 'anders', $no( array( 'way' => 'again' ) ) ), $row( 14, 'ohne-grund', null ) ),
			'put'   => array(
				'rows' => array( 11 => array( 'key' => 'post|11' ), 12 => array( 'key' => 'post|12' ), 13 => array( 'key' => 'post|13' ), 14 => array( 'key' => 'post|14' ) ),
				'left' => array( 'post|40' => $lock ),
			),
		);
		$stays = array( 'post|11' => $one( '11', 'regel' ), 'post|12' => $one( '12', 'bild-weg' ), 'post|13' => $one( '13', 'anders' ), 'post|14' => $one( '14', 'ohne-grund' ), 'post|40' => $one( '40', 'ohne-zeile' ), 'post|109' => $one( '109', 'mit-bild' ) );
		$piece = self::piece( 9, array( 'refused' => array( 'code' => 'ab_mcp_sync_media_missing', 'text' => '', 'image' => true ) ) );
		$html  = AB_MCP_Transfer_View::html( self::view( self::entrance( array( $piece ), array( 'unpaired' => $both ) ), array( 'put' => array( 'click' => null, 'other' => false, 'stays' => $stays, 'marks' => false ) ) ) );
		$x     = self::xpath( $html );
		$text  = static fn( string $path ): array => array_map( static fn( $node ): string => trim( $node->textContent ), iterator_to_array( $x->query( $path ) ) );
		$list  = $text( '//ul[contains(@class, "list-of-stays")]//li[not(.//li)]' );
		self::assertEqualsCanonicalizing( array( 'page “ohne-grund”', 'page “ohne-zeile”', 'page “mit-bild”' ), $list );
		$rows = array_filter( $text( '//ul[contains(@class, "list-of-pairs")]/li/p[@class="ab-direct__status"]' ), static fn( string $said ): bool => ! str_contains( $said, 'your AI assistant link the two' ) );
		self::assertSame( array( self::STAYS, 'Deleted on the live site but still used on the copy: image “haus.jpg”. On the copy, replace it or take it out, then click Put this state live again.', 'AlphaBridge has to look at the copy again before this can go live. Click Put this state live above.' ), $rows );
		self::assertCount( count( $stays ), array_merge( $list, $rows ), 'The number of the card.' );
		self::assertSame( 2, substr_count( self::text( $html ), self::STAYS ), 'Of the page with a row, and of the one without.' );
	}

	/**
	 * What the click left, past the rows the page shows (it shows 50). Prüft:
	 * each stands with what the click found of it, by its name; one whose
	 * reason is not known with the general sentence; one that held for a
	 * reason that is none any more, and one the next click takes, in no line.
	 * Sonst: red at 0e913910, the card counts it, and nothing names it.
	 */
	public function testWhatTheClickLeftPastTheRowsOfThePageStandsWithItsReason(): void {
		$one = static fn( string $ref, array $over = array() ): array => $over + array( 'kind' => 'post', 'subtype' => 'page', 'live' => '0', 'ref' => $ref, 'name' => 'seite-' . $ref, 'why' => 'row' );
		$why = static fn( array $why ): array => array( 'code' => 'ab_mcp_sync_locked', 'text' => '', 'why' => $why );
		$put = array(
			'goal' => array_fill_keys( array( 'post|301', 'post|302', 'post|303', 'post|304' ), array( 'goes' => true ) ),
			'set'  => array( 9 => array( 'key' => 'post|305', 'goes' => true ) ),
			'left' => array(
				'post|301' => $why( array( 'lock' => 'post:slug_collision', 'facts' => array( 'slug' => 'team' ) ) ),
				'post|303' => null,
				'post|305' => $why( array( 'lock' => '*:meta_without_rule', 'facts' => array( 'field' => 'hero', 'space' => '', 'apart' => '1' ) ) ),
			),
		);
		$x   = self::xpath( AB_MCP_Transfer_View::stays_html( array( 'post|301' => $one( '301' ), 'post|302' => $one( '302' ), 'post|303' => $one( '303' ), 'post|304' => $one( '304', array( 'next' => true ) ), 'post|305' => $one( '305' ) ), array( 'pieces' => array( self::piece( 4 ) ), 'unpaired' => array( 'rows' => array(), 'put' => $put ) ) ) );
		self::assertSame(
			array(
				array( '"seite-301" is not on the live site yet.' . self::ADDRESS, 'page “seite-301”' ),
				array( 'Please make this change directly on the live site.', 'page “seite-302”' ),
				array( self::APART, 'page “seite-305”' ),
			),
			array_map( static fn( $li ): array => array_map( static fn( $node ): string => $node->textContent, iterator_to_array( $x->query( './p | ./ul/li', $li ) ) ), iterator_to_array( $x->query( '//li[p]' ) ) )
		);
	}

	/**
	 * Prüft, two pages the click left as the two sites read a field of ACF
	 * apart: the list says how to have it alike once, and both under it.
	 * Sonst: the same way stands there once for each page of the website.
	 */
	public function testPagesWithTheSameFieldReadApartStandUnderOneSentence(): void {
		$held = array( 'why' => array( 'lock' => '*:meta_without_rule', 'facts' => array( 'field' => 'hero', 'space' => '', 'apart' => '1' ) ) );
		$one  = static fn( string $ref ): array => array( 'kind' => 'post', 'subtype' => 'page', 'live' => '0', 'ref' => $ref, 'name' => 'seite-' . $ref, 'why' => 'row' );
		$in   = array( 'pieces' => array( self::piece( 4, array( 'refused' => $held ) ), self::piece( 5, array( 'refused' => $held ) ) ), 'unpaired' => array( 'put' => array(), 'rows' => array() ) );
		$x    = self::xpath( AB_MCP_Transfer_View::stays_html( array( 'post|104' => $one( '104' ), 'post|105' => $one( '105' ) ), $in ) );
		self::assertSame( array( self::APART ), array_map( static fn( $p ): string => $p->textContent, iterator_to_array( $x->query( '//li/p' ) ) ) );
		self::assertSame( array( 'page “seite-104”', 'page “seite-105”' ), array_map( static fn( $li ): string => $li->textContent, iterator_to_array( $x->query( '//li/ul/li' ) ) ) );
	}

	/**
	 * More than ten under one reason («every one of them can be reached»).
	 * Prüft: the first ten stand open, the others behind the line that counts
	 * them, closed; behind it 500 at most, then how many more there are, those
	 * without a name among them. Of a reason whose sentence names its page,
	 * so that each has one of its own, the same holds for the sentences.
	 * Sonst: red at 2ac7612f, the eleventh is only a number, and no button
	 * leads to it.
	 */
	public function testPastTheTenthTheListOpensAndNamesTheOthers(): void {
		$one   = static fn( int $i, string $why, string $kind = 'post' ): array => array( 'kind' => $kind, 'subtype' => 'page', 'live' => '0', 'ref' => (string) $i, 'name' => 'seite-' . $i, 'why' => $why );
		$list  = static function ( array $stays, array $in = array() ): array {
			$x    = self::xpath( AB_MCP_Transfer_View::stays_html( $stays, $in ) );
			$text = static fn( string $path ): array => array_map( static fn( $node ): string => trim( $node->textContent ), iterator_to_array( $x->query( $path ) ) );
			self::assertCount( 0, $x->query( '//details[@open]' ) );
			return array( $text( '//li[not(ancestor::details) and not(.//li)]' ), $text( '//summary' ), $text( '//details//li[not(.//li)]' ) );
		};
		$names = static fn( int $from, int $to ): array => array_map( static fn( int $i ): string => 'page “seite-' . $i . '”', range( $from, $to ) );
		$of    = static function ( int $n, string $why ) use ( $one ): array {
			$out = array();
			foreach ( range( 1, $n ) as $i ) {
				$out[ 'post|' . $i ] = $one( $i, $why );
			}
			return $out;
		};
		foreach ( array( 'password', 'unclear' ) as $why ) {
			self::assertSame( array( $names( 1, 10 ), array(), array() ), $list( $of( 10, $why ) ), $why );
			self::assertSame( array( $names( 1, 10 ), array( 'and 2 more' ), array( ...$names( 11, 11 ), 'and 1 more' ) ), $list( $of( 11, $why ) + array( 'font|x' => $one( 12, $why, 'font' ) ) ), $why );
			self::assertSame( array( $names( 1, 10 ), array( 'and 503 more' ), array( ...$names( 11, 510 ), 'and 3 more' ) ), $list( $of( 513, $why ) ), $why );
		}

		$left = array();
		foreach ( range( 1, 513 ) as $i ) {
			$left[ 'post|' . $i ] = array( 'why' => array( 'lock' => 'post:slug_collision', 'facts' => array( 'slug' => 'team' ) ) );
		}
		list( $open, $lines, $more ) = $list( $of( 513, 'row' ), array( 'unpaired' => array( 'put' => array( 'left' => $left ) ) ) );
		self::assertSame( array( $names( 1, 10 ), array( 'and 503 more' ), 501, 'page “seite-11”', 'and 3 more' ), array( $open, $lines, count( $more ), $more[0], end( $more ) ) );
	}

	/**
	 * What was removed on the copy the person removes on the live site
	 * herself. Prüft: two images of the same name are two lines, each with the
	 * way to its own; a page she may not edit stands without one; a menu item
	 * is named with its menu; past ten each has its way as well. Eleven menus
	 * something was removed from: each by itself.
	 * Sonst: red at e4ee57be, they remove the wrong one of two images, for
	 * good, or the link of the other menu, and never learn of the eleventh.
	 */
	public function testWhatWasRemovedLeadsToThisVeryOne(): void {
		$one  = static fn( string $kind, string $live, array $more = array() ): array => $more + array( 'kind' => $kind, 'subtype' => 'post' === $kind ? 'page' : '', 'live' => $live, 'ref' => '', 'name' => '', 'why' => 'removed' );
		$list = static function ( array $stays ): array {
			$x = self::xpath( AB_MCP_Transfer_View::stays_html( $stays, array() ) );
			return array_map( static fn( $li ): string => $li->textContent . rtrim( ' ' . (string) $x->query( './a/@href', $li )->item( 0 )?->textContent ), iterator_to_array( $x->query( '//li/ul/li[not(details)] | //details/ul/li' ) ) );
		};
		foreach ( array( 71, 72, 73 ) as $id ) {
			ab_test_add_post( $id );
		}
		$GLOBALS['ab_test_can'] = static fn( string $cap, array $args ): bool => 'edit_post' === $cap && 73 !== ( $args[0] ?? 0 );
		$way = static fn( int $id ): string => ' https://example.test/wp-admin/post.php?post=' . $id . '&action=edit';
		self::assertSame(
			array( 'image “logo”' . $way( 71 ), 'image “logo”' . $way( 72 ), 'page “Team”', 'menu “#3”, menu item' ),
			$list( array( 'a' => $one( 'attachment', '71', array( 'name' => 'logo' ) ), 'b' => $one( 'attachment', '72', array( 'name' => 'logo' ) ), 'c' => $one( 'post', '73', array( 'name' => 'Team' ) ), 'd' => $one( 'menu_item', '9', array( 'menus' => array( 3 ) ) ) ) )
		);
		$many = $list( array_fill( 0, 12, $one( 'attachment', '71', array( 'name' => 'logo' ) ) ) );
		self::assertSame( array_fill( 0, 12, 'image “logo”' . $way( 71 ) ), $many );
		$menus = array();
		for ( $i = 1; $i < 12; $i++ ) {
			$menus[ 'menu|' . $i ] = array( 'why' => 'part', 'name' => 'm' . $i, 'parts' => array( $one( 'post', '73', array( 'name' => 'Team' ) ) ) ) + $one( 'menu', '0' );
		}
		$x = self::xpath( AB_MCP_Transfer_View::stays_html( $menus, array() ) );
		self::assertSame( array_map( static fn( int $i ): string => 'menu “m' . $i . '”', range( 1, 11 ) ), array_map( static fn( $node ): string => $node->textContent, iterator_to_array( $x->query( '//strong' ) ) ) );
	}

	/**
	 * Prüft: of two menus the same first three items were removed, and one
	 * more of each: each menu stands by itself with what was removed from it.
	 * Sonst: red at e003a91a, both stand under one sentence, and behind it only
	 * what was removed from the first: the person removes the wrong item of the
	 * second on the live site.
	 */
	public function testEachMenuStandsWithWhatWasRemovedFromIt(): void {
		$one  = static fn( string $kind, string $name, array $more = array() ): array => $more + array( 'kind' => $kind, 'subtype' => 'post' === $kind ? 'page' : '', 'live' => '0', 'ref' => '', 'name' => $name, 'why' => 'part' );
		$menu = static fn( string $name, string $last ): array => $one( 'menu', $name, array( 'parts' => array_map( static fn( string $part ): array => $one( 'post', $part ), array( 'a', 'b', 'c', $last ) ) ) );
		$x    = self::xpath( AB_MCP_Transfer_View::stays_html( array( 'menu|1' => $menu( 'oben', 'x' ), 'menu|2' => $menu( 'unten', 'y' ) ), array() ) );
		self::assertSame(
			array( array( 'menu “oben”', 'page “x”' ), array( 'menu “unten”', 'page “y”' ) ),
			array_map( static fn( $li ): array => array_map( static fn( $node ): string => $node->textContent, iterator_to_array( $x->query( './p/strong | .//details/ul/li', $li ) ) ), iterator_to_array( $x->query( '//li[p]' ) ) )
		);
	}

	/**
	 * What no click may read (AB_MCP_Sync_Start::locked()). Prüft: one
	 * sentence for a script and one for a password, each over what it holds
	 * for by kind and name, never alone; a page both sites have is the way to
	 * it here, a new one has none.
	 * Sonst: the person reads that something stays, and not what.
	 */
	public function testWhatNoClickMayReadIsNamedUnderItsSentence(): void {
		$one = static fn( string $why, string $live, string $name, string $type = 'page' ): array => array( 'kind' => 'post', 'subtype' => $type, 'live' => $live, 'ref' => $live, 'name' => $name, 'why' => $why );
		ab_test_add_post( 71 );
		$GLOBALS['ab_test_can'] = static fn(): bool => true;
		$x = self::xpath( AB_MCP_Transfer_View::stays_html( array( 'a' => $one( 'password', '71', 'intern' ), 'b' => $one( 'locked', '71', 'leistungen' ), 'c' => $one( 'locked', '0', 'neu', 'post' ) ), array() ) );
		$out = array();
		foreach ( $x->query( '//ul[@class]/li' ) as $li ) {
			$out[ (string) $x->query( './p', $li )->item( 0 )?->textContent ] = array_map( static fn( $item ): array => array( $item->textContent, $x->query( './a', $item )->length ), iterator_to_array( $x->query( './ul/li', $li ) ) );
		}
		self::assertSame(
			array(
				'This contains something the click cannot check, a script for example, so it stays on the copy. Please make this change directly on the live site.' => array( array( 'page “leistungen”', 1 ), array( 'post “neu”', 0 ) ),
				'This is protected by a password. The click never takes passwords along, so it stays on the copy. Please make this change directly on the live site.' => array( array( 'page “intern”', 1 ) ),
			),
			$out
		);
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
		self::assertStringContainsString( 'The image file lost.jpg did not come along;', $row, 'Its name alone, neither its kind nor its folder.' );
		self::assertStringContainsString( 'stays as it is on the live site', $row );

		// Its image file here written over says so; only a size of it says nothing (its old sizes are in the backup).
		$GLOBALS['ab_test_meta'][30]['_wp_attached_file'] = array( '2026/10/Logo.jpg' );
		$image = array( 'seq' => 2, 'n' => 5, 'kind' => 'attachment', 'subtype' => 'image/jpeg', 'staging_ref' => '7', 'live_ref' => '30', 'op' => 'update' );
		foreach ( array( 'a size' => array( '2026/10/logo-300x225.jpg' ), 'the file' => array( '2026/10/logo.jpg', '2026/10/logo-300x225.jpg' ) ) as $case => $replaces ) {
			$plan['objects'][1] = $image + array( 'replaces' => $replaces );
			$shown              = AB_MCP_Transfer::plan_shown( $plan, 4 );
			$row                = self::row( AB_MCP_Transfer_View::html( self::view( self::entrance( array( self::piece( 4, array( 'form' => $plan['form'], 'plan' => $shown ) ) ) ) ) ), 4 );
			self::assertSame( 'the file' === $case, $shown['replaces'], $case );
			self::assertSame( 'a size' === $case, $shown['sizes'], $case );
			self::assertSame( 'the file' === $case, str_contains( $row, 'The image file on the live site is replaced. The old one is kept in the backup.' ), $case . ': ' . $row );
			self::assertStringNotContainsStringIgnoringCase( 'sizes', $row, $case );
		}
	}

	/* ---------------------------------------------------------------- B-3 */

	/** A closed takeover of the page 12 of the staging site (entry 4) with its image made new and its category left out, as the journal keeps it. */
	private static function taken( string $state ): array {
		$run   = array(
			'run_id'  => 7,
			'type'    => 'push',
			'state'   => $state,
			'created' => 1762680000,
			'closed'  => 1762681380,
			'plan'    => array(
				'report_id' => 'r1',
				'selection' => array( 'single_item' => 4 ),
				'objects'   => array(
					array( 'seq' => 2, 'n' => 5, 'kind' => 'attachment', 'subtype' => 'image/jpeg', 'staging_ref' => '7', 'op' => 'create' ),
					array(
						'seq'         => 3,
						'n'           => 4,
						'kind'        => 'post',
						'subtype'     => 'page',
						'staging_ref' => '12',
						'op'          => 'update',
						'single'      => array( 'out' => array( array( 'at' => 'term:category', 'space' => 'term', 'id' => 21, 'kind' => 'term', 'subtype' => 'category', 'case' => 11 ) ) ),
					),
				),
			),
		);
		$steps = array(
			array( 'seq' => 1, 'op' => 'check', 'state' => 'done', 'parts' => null, 'result' => null ),
			array(
				'seq'    => 2,
				'op'     => 'write',
				'state'  => 'done',
				'parts'  => array( 'object' => array( 'kind' => 'attachment', 'identity' => array( 'file' => '2026/10/team.jpg' ) ) ),
				'result' => array( 'created' => true, 'live_ref' => 55 ),
			),
			array(
				'seq'    => 3,
				'op'     => 'write',
				'state'  => 'closed_done' === $state ? 'done' : 'failed',
				'parts'  => array( 'object' => array( 'kind' => 'post', 'live_ref' => '40', 'identity' => array( 'post_name' => 'about' ) ) ),
				'result' => 'closed_done' === $state ? array(
					'created'  => false,
					'live_ref' => 40,
					'left_out' => array( array( 'kind' => 'term', 'space' => 'term', 'id' => 21, 'at' => 'term:category', 'case' => 11, 'kept' => array( 3 ) ) ),
				) : null,
			),
		);
		return array( $run, $steps );
	}

	/**
	 * B-3. Prüft: the result read from the run and its steps as the journal
	 * keeps them says «Put live» with the way to the page on the live
	 * site, what came along (the image, by its name) and what stays as it is
	 * on the live site (the category), with no case, entry or run number and
	 * no tool name; closed otherwise, what stays written (the image) and the
	 * way on.
	 * Sonst: the row speaks in the words of the tools (case 11, run 7), or a
	 * takeover that stopped looks as if nothing was written.
	 */
	public function testTheResultNamesWhatCameAlongAndWhatStaysAndOtherwiseWhatIsWrittenAndTheWay(): void {
		ab_test_add_post( 40, array( 'post_type' => 'page' ) );
		list( $run, $steps ) = self::taken( 'closed_done' );
		$piece               = self::piece( 4, array( 'title' => 'About us', 'result' => AB_MCP_Transfer::result_of( $run, $steps, array(), true ) ) );
		$html                = AB_MCP_Transfer_View::html( self::view( self::entrance( array( $piece ) ) ) );
		$row                 = self::row( $html, 4 );
		self::assertStringContainsString( 'Put live.', $row );
		self::assertStringContainsString( 'team.jpg', $row, 'What came along, by name.' );
		self::assertStringContainsString( 'Stays as it is on the live site: category', $row, 'What stays, by name.' );
		self::assertDoesNotMatchRegularExpression( self::NOT_FOR_A_PERSON, $row );
		$x = self::xpath( $html );
		self::assertSame( 0, $x->query( '//*[@data-entry="4"]//form' )->length, 'No second click on what is taken over.' );
		$links = array();
		foreach ( $x->query( '//*[@data-entry="4"]//a' ) as $a ) {
			$links[ trim( $a->textContent ) ] = $a->getAttribute( 'href' );
		}
		self::assertArrayHasKey( 'See it on the live site', $links, implode( ', ', array_keys( $links ) ) );
		self::assertStringEndsWith( 'run=7#' . AB_MCP_Transfer::ANCHOR_RUN, $links['Undo'] ?? '', 'The way back of its run, where its buttons stand, while its backups are kept.' );
		self::assertStringContainsString( 'With Undo you take back each of these on its own: ', $row, 'What its button takes back (Behebung K4).' );
		self::assertStringContainsString( 'New images stay on the live site.', $row, 'And what stays.' );

		list( $run, $steps ) = self::taken( 'closed_findings' );
		$piece               = self::piece( 4, array( 'title' => 'About us', 'result' => AB_MCP_Transfer::result_of( $run, $steps, array(), true ) ) );
		$row                 = self::row( AB_MCP_Transfer_View::html( self::view( self::entrance( array( $piece ) ) ) ), 4 );
		self::assertStringNotContainsString( 'Put live.', $row );
		self::assertStringContainsString( 'This stopped before the end. What is already on the live site stays there: ', $row );
		self::assertStringContainsString( 'team.jpg', $row, 'What stays written, by name.' );
		self::assertMatchesRegularExpression( self::WAY, $row, 'And the way.' );
		self::assertDoesNotMatchRegularExpression( self::NOT_FOR_A_PERSON, $row );

		// What only could not be checked is taken over, as the click counts it («klick-pruefung-unklar», 5).
		$steps   = self::taken( 'closed_done' )[1];
		$steps[] = array( 'seq' => 4, 'op' => 'verify', 'state' => 'done', 'parts' => null, 'result' => array( 'writes' => 2, 'written' => 2, 'findings' => array( array( 'seq' => 0, 'key' => 'probe', 'class' => 'unchecked', 'message' => 'x' ) ) ) );
		$piece   = self::piece( 4, array( 'title' => 'About us', 'result' => AB_MCP_Transfer::result_of( $run, $steps, array(), true ) ) );
		$row     = self::row( AB_MCP_Transfer_View::html( self::view( self::entrance( array( $piece ) ) ) ), 4 );
		self::assertStringContainsString( 'Put live.', $row );
		self::assertStringNotContainsString( 'stopped before the end', $row );
	}

	/* ---------------------------------------------------------------- B-5 */

	/** The forms of the HTML that carry the mark: their stand, button and attributes. */
	private static function marked_forms( string $html ): array {
		$out = array();
		foreach ( self::xpath( $html )->query( '//form[@data-ab-auto]' ) as $form ) {
			$out[] = array(
				'stand'  => $form->getAttribute( 'data-ab-auto' ),
				'press'  => $form->getAttribute( 'data-ab-auto-press' ),
				'fresh'  => $form->getAttribute( 'data-ab-auto-fresh' ),
				'limit'  => $form->getAttribute( 'data-ab-auto-limit' ),
				'key'    => $form->getAttribute( 'data-ab-auto-key' ),
				'action' => self::xpath( $form->ownerDocument->saveHTML( $form ) )->query( '//input[@name="action"]' )->item( 0 )?->getAttribute( 'value' ),
			);
		}
		return $out;
	}

	/** The form of the fetching for $pickup on $view, and the view after it. */
	private static function pickup( ?array $pickup, array $view = array() ): array {
		$view = self::view( array(), $view );
		$html = AB_MCP_Transfer_View::pickup_html( $pickup, $view, 'f00d', 'k1' );
		return array( $html, $view );
	}

	/** The progress of the open run of a piece (AB_MCP_Transfer::progress()), with $over. */
	private static function progress( array $over = array() ): array {
		return array_replace(
			array(
				'run_id'    => 17,
				'state'     => 'open',
				'entry'     => 4,
				'report_id' => 'r1',
				'done'      => 2,
				'steps'     => 5,
				'halt'      => false,
				'error'     => null,
				'moved'     => time() - 30,
			),
			$over
		);
	}

	/**
	 * B-5. Prüft: the mark stands on the form of the fetching while it goes
	 * on without a code, on the button «Continue fetching», with the stand
	 * of the whole state, a sentence of the packages so far, «This page goes
	 * on by itself» and «Pause here» for the script; in the stage of the
	 * report only the time counts. Not with a code (its sentence and the
	 * button of its way: go on, or from the start for an unknown fetch), not
	 * after a refusal of the last click (a lock, an open run), not while a
	 * run is open, not when done. On the open run of this person on «Go on»
	 * only, fresh while it moved in the last ten minutes; not after a step
	 * that failed (its finding and «Stopped at step 3 of 5»), not
	 * interrupted, not on a way back, never on «Abort» or «Take over».
	 * Sonst: the page sends a click into an error, a lock or a run of
	 * another person, or it stands still where it says it goes on.
	 */
	public function testTheMarkStandsOnlyWhileFetchingOrTheOpenRunOfThisPersonGoesOnWithoutAnError(): void {
		$goes = array(
			'stage'    => 'objects',
			'packages' => 7,
			'code'     => '',
			'way'      => \AB_MCP_Sync_Pickup::goes_on( 7 ),
			'notes'    => array(),
		);
		// Fetching goes on: the mark, after the answer of the last click.
		list( $html, $view ) = self::pickup( $goes, array( 'outcome' => array( 'ok' => true, 'text' => \AB_MCP_Sync_Pickup::goes_on( 7 ) ) ) );
		$marked              = self::marked_forms( $html );
		self::assertCount( 1, $marked, self::text( $html ) );
		self::assertSame( 'go_on', $marked[0]['press'] );
		self::assertSame( 'ab_mcp_transfer_pickup', $marked[0]['action'] );
		self::assertSame( 'k1', $marked[0]['key'] );
		self::assertSame( 'objects:7:0:f00d', $marked[0]['stand'], 'The stand: stage, packages, notes and the print of the whole state.' );
		self::assertSame( '0', $marked[0]['fresh'], 'The fetching moved, as the server knows it, never: only a click in this browser counts.' );
		self::assertStringNotContainsString( 'data-ab-auto-answer', $html, 'Whether a stand was sent the script knows by its tab, not by an answer on the page (S2).' );
		self::assertSame( '', (string) $marked[0]['limit'] );
		self::assertNotNull( self::xpath( $html )->query( '//button[@name="pickup"][@value="go_on"]' )->item( 0 ), 'The button the script presses.' );
		self::assertStringContainsString( 'Fetching the state of the staging site: 7 packages are here so far.', self::text( $html ) );
		self::assertStringContainsString( 'This page goes on by itself.', self::text( $html ) );
		self::assertStringContainsString( 'Pause here', self::text( $html ) );
		self::assertStringNotContainsString( 'Use Continue fetching', self::text( $html ), 'Where the page goes on by itself it does not ask for the click.' );
		self::assertNull( $view['outcome'], 'The answer «Use Continue fetching» is said by the form in its own words.' );
		// In the stage of the report the state stands still: only the time counts.
		list( $html ) = self::pickup( array( 'stage' => 'report' ) + $goes );
		self::assertSame( 'time', self::marked_forms( $html )[0]['limit'] ?? null );
		// With a code only the person can solve: no mark, its sentence and the button of its way (a code the page tries again: H-1).
		list( $html ) = self::pickup( array( 'code' => 'ab_mcp_sync_pickup_key', 'way' => \AB_MCP_Sync_Pickup::said( 'key' )->get_error_message() ) + $goes );
		self::assertSame( array(), self::marked_forms( $html ) );
		self::assertStringContainsString( 'Reconnect it on the page AlphaBridge → Staging', self::text( $html ) );
		self::assertSame( array( 'Continue fetching' ), array_map( static fn( $b ) => trim( $b->textContent ), iterator_to_array( self::xpath( $html )->query( '//button[@name="pickup"]' ) ) ), 'With a code one button, the one of its way (Behebung L12).' );
		list( $html ) = self::pickup( array( 'code' => 'ab_mcp_sync_pickup_unknown', 'way' => 'The staging site no longer knows this fetch: begin again with Fetch the state from staging on the page AlphaBridge → Staging.' ) + $goes );
		self::assertSame( array(), self::marked_forms( $html ) );
		self::assertSame( array( 'begin' ), array_map( static fn( $b ) => $b->getAttribute( 'value' ), iterator_to_array( self::xpath( $html )->query( '//button[@name="pickup"]' ) ) ), 'An unknown fetch begins anew: no «Continue fetching».' );
		self::assertStringNotContainsString( 'Try again', $html );
		// A refusal of the last click without a stored code (a lock, an open run): no mark.
		list( $html ) = self::pickup( $goes, array( 'outcome' => array( 'ok' => false, 'text' => 'A fetch is already running on this site: wait a minute, then use Continue fetching.' ) ) );
		self::assertSame( array(), self::marked_forms( $html ) );
		list( $html ) = self::pickup( $goes, array( 'open' => array( 'run_id' => 9, 'state' => 'open' ) ) );
		self::assertSame( array(), self::marked_forms( $html ), 'While a run is open the fetching does not go on by itself.' );
		// Done, or none: only «Fetch the state from staging», no mark.
		foreach ( array( array( 'stage' => 'done' ) + $goes, null ) as $pickup ) {
			list( $html ) = self::pickup( $pickup );
			self::assertSame( array(), self::marked_forms( $html ) );
			self::assertSame( array( 'begin' ), array_map( static fn( $b ) => $b->getAttribute( 'value' ), iterator_to_array( self::xpath( $html )->query( '//button[@name="pickup"]' ) ) ) );
			self::assertSame( 'k1', self::xpath( $html )->query( '//form' )->item( 0 )->getAttribute( 'data-ab-auto-key' ), 'The click on it is remembered for the time of ten minutes.' );
		}

		// The open run of this person, in its row: the mark on «Go on» only.
		$take   = self::piece( 5, array( 'form' => 'p5', 'title' => 'Contact' ) );
		$on     = static fn( array $run, array $over = array() ): string => AB_MCP_Transfer_View::html( self::view( self::entrance( array( self::piece( 4, array( 'title' => 'About us' ) ), $take ), array( 'run' => $run ) ), $over ) );
		$html   = $on( self::progress() );
		$marked = self::marked_forms( $html );
		self::assertCount( 1, $marked, self::text( $html ) );
		self::assertSame( 'ab_mcp_transfer_go_on', $marked[0]['action'] );
		self::assertSame( 'run17:2:5:open', $marked[0]['stand'] );
		self::assertGreaterThanOrEqual( 565, (int) $marked[0]['fresh'], 'It moved 30 seconds ago: the seconds of the ten minutes left, which the script checks again before it sends.' );
		self::assertLessThanOrEqual( 570, (int) $marked[0]['fresh'] );
		self::assertStringStartsWith( 'run', $marked[0]['key'] );
		self::assertStringContainsString( 'Putting live… 2 of 5', self::row( $html, 4 ) );
		self::assertStringContainsString( 'This page goes on by itself.', self::row( $html, 4 ) );
		self::assertSame( '0', self::marked_forms( $on( self::progress( array( 'moved' => time() - 1200 ) ) ) )[0]['fresh'] ?? null, 'From the day before only after a click in this browser.' );
		// A step failed: its finding, «Stopped at 2 of 5», no mark.
		$html = $on( self::progress( array( 'halt' => true, 'error' => 'The post changed on this site since the plan.' ) ) );
		self::assertSame( array(), self::marked_forms( $html ) );
		self::assertStringContainsString( 'Stopped at 2 of 5. Click Go on to continue.', self::row( $html, 4 ) );
		self::assertStringContainsString( 'The post changed on this site since the plan.', self::row( $html, 4 ) );
		self::assertMatchesRegularExpression( '/Click Go on to continue\..*Go on.*Abort/', self::row( $html, 4 ) );
		$html = $on( self::progress( array( 'halt' => true ) ) );
		self::assertSame( array(), self::marked_forms( $html ), 'A step begun or unclear: no mark.' );
		self::assertStringContainsString( 'Stopped at 2 of 5. Click Go on to continue.', self::row( $html, 4 ) );
		self::assertSame( array(), self::marked_forms( $on( self::progress( array( 'state' => 'interrupted' ) ) ) ), 'Interrupted: no mark.' );
		self::assertSame( array(), self::marked_forms( $on( self::progress(), array( 'outcome' => array( 'ok' => false, 'text' => 'The change lock is taken.' ) ) ) ), 'After a refusal of the last click: no mark.' );
		// A way back in the list of the runs: no mark.
		$back = array(
			'run_id'  => 18,
			'type'    => 'revert',
			'state'   => 'reverting',
			'created' => 1762680000,
			'counts'  => array( 'done' => 1 ),
			'steps'   => 3,
			'm2'      => null,
			'backups' => array( 'state' => 'open' ),
			'abort'   => true,
			'go_on'   => true,
		);
		self::assertSame( array(), self::marked_forms( AB_MCP_Transfer_View::html( self::view( self::entrance( array( $take ) ), array( 'runs' => array( $back ) ) ) ) ) );
		// S4: «Go on with the takeover» in the list of the runs carries the key of the one in its row: its click starts pause and counter anew.
		$list = AB_MCP_Transfer_View::html( self::view( self::entrance( array( $take ) ), array( 'runs' => array( array( 'run_id' => 17, 'type' => 'push', 'state' => 'open' ) + $back ) ) ) );
		$keys = array_map( static fn( $f ) => $f->getAttribute( 'data-ab-auto-key' ), iterator_to_array( self::xpath( $list )->query( '//form[.//input[@name="action"][@value="ab_mcp_transfer_go_on"]]' ) ) );
		self::assertSame( array( 'run' . AB_MCP_Transfer_View::auto_key( 'run|17' ) ), $keys, self::text( $list ) );
	}

	/**
	 * H-1 (H1 of «Holen»). Prüft: a refusal the page can solve itself (busy,
	 * the lock of the fetching as the answer of the last click) carries the
	 * mark with the tries of its code and its pause, the line that the page
	 * tries again by itself, and its sentence with «Continue fetching» for
	 * the script to hide while it waits; the limits once after 15 minutes;
	 * a refusal only the person solves (fetching switched off) its sentence
	 * and exactly one button, no mark; an open takeover of the person that
	 * goes on by itself: fetching waits for it without a button, the row of
	 * the run stays visible under the form (Laufzeile zuerst); one that
	 * stopped: the sentence names its row, one button; another tab finished
	 * the fetching: no refusal. Every case of said() is in the table.
	 * Sonst: the self-run stops at every refusal and asks the person.
	 */
	public function testARefusalThePageSolvesItselfTriesAgainAndOnlyThePersonsCaseAsksWithOneButton(): void {
		$goes = array(
			'stage'    => 'objects',
			'packages' => 7,
			'code'     => 'ab_mcp_sync_pickup_busy',
			'way'      => \AB_MCP_Sync_Pickup::said( 'busy' )->get_error_message(),
			'notes'    => array(),
		);
		$attr = static fn( string $html, string $name ): ?string => self::xpath( $html )->query( '//form[@data-ab-auto]' )->item( 0 )?->getAttribute( $name );
		list( $html, $view ) = self::pickup( $goes, array( 'outcome' => array( 'ok' => false, 'text' => $goes['way'], 'code' => 'ab_mcp_sync_pickup_busy' ) ) );
		self::assertSame( 'busy|objects:7:0:f00d', self::marked_forms( $html )[0]['stand'] ?? null, self::text( $html ) );
		self::assertSame( array( '5', '1', 'busy' ), array( $attr( $html, 'data-ab-auto-retry' ), $attr( $html, 'data-ab-auto-wait' ), $attr( $html, 'data-ab-auto-code' ) ) );
		self::assertNotNull( $attr( $html, 'data-ab-auto-free' ), 'The fetching writes no content: the ten minutes do not hold it.' );
		self::assertStringContainsString( 'this page tries again by itself', self::text( $html ) );
		self::assertSame( 2, self::xpath( $html )->query( '//*[@data-ab-auto-hide]' )->length, 'Its sentence and its button, hidden by the script while it waits.' );
		self::assertSame( array( 'go_on' ), array_map( static fn( $b ) => $b->getAttribute( 'value' ), iterator_to_array( self::xpath( $html )->query( '//button[@name="pickup"]' ) ) ) );
		self::assertNull( $view['outcome'], 'The answer stands in the form.' );
		list( $html ) = self::pickup( array( 'code' => 'ab_mcp_sync_pickup_quota', 'way' => \AB_MCP_Sync_Pickup::said( 'quota' )->get_error_message() ) + $goes );
		self::assertSame( array( '1', '15' ), array( $attr( $html, 'data-ab-auto-retry' ), $attr( $html, 'data-ab-auto-wait' ) ), 'The limits: once after a long pause.' );
		// The lock of the fetching, refused before a step was kept (the code of the answer, R4 (3)).
		$running = \AB_MCP_Sync_Pickup::said( 'running' );
		list( $html, $view ) = self::pickup( array( 'code' => '' ) + $goes, array( 'outcome' => array( 'ok' => false, 'text' => $running->get_error_message(), 'code' => $running->get_error_code() ) ) );
		self::assertSame( 'running|objects:7:0:f00d', self::marked_forms( $html )[0]['stand'] ?? null );
		self::assertStringContainsString( 'A fetch is already running', self::text( $html ) );
		self::assertNull( $view['outcome'] );
		// Only the person: its sentence, exactly one button, no mark.
		$off = \AB_MCP_Sync_Pickup::said( 'no_permit' )->get_error_message();
		list( $html ) = self::pickup( array( 'code' => 'ab_mcp_sync_pickup_no_permit', 'way' => $off ) + $goes, array( 'outcome' => array( 'ok' => false, 'text' => $off, 'code' => 'ab_mcp_sync_pickup_no_permit' ) ) );
		self::assertSame( array(), self::marked_forms( $html ) );
		self::assertStringContainsString( 'Fetching is switched off on the staging site', self::text( $html ) );
		self::assertSame( 1, self::xpath( $html )->query( '//form//button' )->length, 'Exactly one button.' );
		self::assertStringNotContainsString( 'tries again by itself', self::text( $html ) );
		// An open takeover of the person that goes on by itself: fetching waits for it, no button; its row under the form.
		$run      = self::progress();
		$open     = array( 'run_id' => 17, 'state' => 'open' );
		$refused  = \AB_MCP_Sync_Pickup::said( 'run' );
		$entrance = self::entrance( array(), array( 'run' => $run, 'pickup' => array( 'code' => '' ) + $goes ) );
		$view     = self::view( $entrance, array( 'open' => $open, 'outcome' => array( 'ok' => false, 'text' => $refused->get_error_message(), 'code' => $refused->get_error_code() ) ) );
		$html     = AB_MCP_Transfer_View::pickup_html( array( 'code' => '' ) + $goes, $view, 'f00d', 'k1' );
		self::assertStringContainsString( 'fetching goes on by itself once it is done', self::text( $html ) );
		self::assertSame( 0, self::xpath( $html )->query( '//button' )->length );
		$list = AB_MCP_Transfer_View::html( $view );
		self::assertStringContainsString( 'Putting live… 2 of 5', self::text( $list ), 'The row of the open run stays while fetching goes on (Laufzeile zuerst).' );
		self::assertSame( 'run17:2:5:open', self::marked_forms( $list )[0]['stand'] ?? null, 'Without the refusal the run goes on by itself.' );
		// One that stopped: the sentence names its row, one button.
		$view = self::view( self::entrance( array(), array( 'run' => self::progress( array( 'halt' => true ) ) ) ), array( 'open' => $open, 'outcome' => array( 'ok' => false, 'text' => $refused->get_error_message(), 'code' => $refused->get_error_code() ) ) );
		$html = AB_MCP_Transfer_View::pickup_html( array( 'code' => '' ) + $goes, $view, 'f00d', 'k1' );
		self::assertStringContainsString( 'in its row or in the list below, then use Continue fetching', self::text( $html ) );
		self::assertSame( 1, self::xpath( $html )->query( '//button' )->length );
		// Another tab finished the fetching: the state, no refusal.
		$nothing = \AB_MCP_Sync_Pickup::said( 'nothing' );
		list( , $view ) = self::pickup( array( 'stage' => 'done', 'code' => '' ) + $goes, array( 'outcome' => array( 'ok' => false, 'text' => $nothing->get_error_message(), 'code' => $nothing->get_error_code() ) ) );
		self::assertNull( $view['outcome'] );
		// Every case of said() is in the table, and each sentence of the person names a way.
		preg_match_all( "/case '([a-z_]+)':/", (string) file_get_contents( __DIR__ . '/../includes/sync/class-sync-pickup.php' ), $m );
		foreach ( array_merge( $m[1], array( 'failed', 'not_https', 'not_partner', 'dot_segment' ) ) as $case ) {
			self::assertArrayHasKey( $case, AB_MCP_Transfer_View::PICKUP_CARE, $case );
		}
		self::assertNull( AB_MCP_Transfer_View::pickup_care( 'ab_mcp_sync_pickup_lock' ), 'The lock of another form is no case of the fetching.' );
	}

	/**
	 * R4 (3). Prüft: the answer of the last click keeps the code of its
	 * refusal, once. Sonst: the page cannot tell a lock from a refusal.
	 */
	public function testTheAnswerOfTheLastClickKeepsTheCodeOfItsRefusal(): void {
		AB_MCP_Transfer::keep_outcome( \AB_MCP_Sync_Pickup::said( 'running' ) );
		$take = new \ReflectionMethod( AB_MCP_Transfer::class, 'take_outcome' );
		$kept = $take->invoke( null );
		self::assertSame( array( false, 'ab_mcp_sync_pickup_running' ), array( $kept['ok'] ?? null, $kept['code'] ?? null ) );
		self::assertNull( $take->invoke( null ), 'Once.' );
		AB_MCP_Transfer::keep_outcome( 'Done.' );
		self::assertSame( '', $take->invoke( null )['code'] ?? null, 'No refusal, no code.' );
	}

	/* ---------------------------------------------------------------- H-3 */

	/** The form of the fetching of the entrance $in on the page with $over, and the page after it. */
	private static function opened( array $in, array $over = array() ): array {
		$view = self::view( $in, $over );
		$html = AB_MCP_Transfer_View::pickup_html( $view['entrance']['pickup'] ?? null, $view, '', 'k1' );
		return array( $html, $view );
	}

	/** The entrance of a person without a valid report: the code find() gave, no fetching of hers. */
	private static function no_report( string $code, array $over = array() ): array {
		return self::entrance(
			array(),
			array_replace(
				array(
					'report' => null,
					'said'   => array(
						'code' => 'ab_mcp_sync_report_' . $code,
						'text' => 'No report.',
						'way'  => 'No current state of the staging site is on this site: use Fetch the state from staging on the page AlphaBridge → Staging.',
					),
					'pickup' => null,
				),
				$over
			)
		);
	}

	/**
	 * Prüft (K1): where a pairing code was refused, which the page says on
	 * top, opening the page fetches nothing by itself; its button stands.
	 * Sonst: a moment later the answer of a fetching of the old pair takes
	 * the place of that refusal.
	 */
	public function testWhileARefusedCodeStandsOpeningThePageFetchesNothing(): void {
		list( $html ) = self::opened( self::no_report( 'unknown' ) );
		self::assertStringContainsString( 'data-ab-auto-open', $html );
		list( $html ) = self::opened( self::no_report( 'unknown' ), array( 'coded' => true ) );
		self::assertStringNotContainsString( 'data-ab-auto', str_replace( 'data-ab-auto-key', '', $html ) );
		self::assertSame( 1, self::xpath( $html )->query( '//button[@value="begin"]' )->length );
	}

	/**
	 * H-3 (H2 of «Holen»). Prüft: opening the page, the form of the fetching
	 * carries the mark that presses «Fetch the state from staging» (begin)
	 * only where the person has no valid report (none, expired, stale, of
	 * another connection), also after a fetching done before; not with a
	 * report younger than a day (the form gives its time to the other tabs),
	 * not for packages that are missing, not while a takeover is open on the
	 * site, not while the fetching of another person goes on (its sentence
	 * with a way, the button hidden while the script looks again), not
	 * without the confirmed key, not where the reports cannot be read, not
	 * after a refusal of the last click only the person solves or one of
	 * another form; after one the page solves itself the mark, its sentence
	 * and button hidden while it waits.
	 * Sonst: the person clicks to fetch each time she opens the page, or the
	 * page begins a fetching over an open takeover, over the fetching of
	 * another person or a report that holds, and the staging site packs its
	 * whole inventory again.
	 */
	public function testOpeningThePageFetchesByItselfOnlyWhereThePersonHasNoValidReport(): void {
		$form    = static fn( string $html ): ?\DOMElement => self::xpath( $html )->query( '//form' )->item( 0 );
		$buttons = static fn( string $html ): array => array_map( static fn( $b ) => $b->getAttribute( 'value' ), iterator_to_array( self::xpath( $html )->query( '//button[@name="pickup"]' ) ) );
		foreach ( array( 'unknown', 'expired', 'stale', 'foreign' ) as $code ) {
			list( $html ) = self::opened( self::no_report( $code ) );
			$marked       = self::marked_forms( $html );
			self::assertCount( 1, $marked, $code . ': ' . self::text( $html ) );
			self::assertSame( array( 'begin', 'ab_mcp_transfer_pickup', 'k1', 'time', 'open:' . $code . ':' ), array( $marked[0]['press'], $marked[0]['action'], $marked[0]['key'], $marked[0]['limit'], $marked[0]['stand'] ), $code );
			self::assertTrue( $form( $html )->hasAttribute( 'data-ab-auto-open' ) && $form( $html )->hasAttribute( 'data-ab-auto-free' ), $code . ': the fetching writes no content, the ten minutes do not hold it.' );
			self::assertSame( array( 'begin' ), $buttons( $html ), $code . ': the button it presses, the same as before.' );
		}
		// A fetching done before, its report expired since: the mark.
		list( $html ) = self::opened( self::no_report( 'expired', array( 'pickup' => array( 'stage' => 'done', 'packages' => 3, 'code' => '', 'way' => null, 'notes' => array() ) ) ) );
		self::assertCount( 1, self::marked_forms( $html ), self::text( $html ) );
		// A report younger than a day: no mark; the form gives its time to the other tabs.
		list( $html ) = self::opened( self::entrance( array() ) );
		self::assertSame( array(), self::marked_forms( $html ) );
		self::assertSame( '1762680000', $form( $html )->getAttribute( 'data-ab-auto-report' ) );
		self::assertSame( array( 'begin' ), $buttons( $html ) );
		// Packages missing for a report that holds: no mark (fetching again would pack it all for nothing).
		list( $html ) = self::opened( self::entrance( array(), array( 'packages' => self::NO_PACKAGES ) ) );
		self::assertSame( array(), self::marked_forms( $html ) );
		// A takeover open on the site, of whichever person: no mark.
		list( $html ) = self::opened( self::no_report( 'unknown' ), array( 'open' => array( 'run_id' => 17, 'state' => 'open' ) ) );
		self::assertSame( array(), self::marked_forms( $html ) );
		self::assertFalse( $form( $html )->hasAttribute( 'data-ab-auto-look' ) );
		// The fetching of another person goes on: no begin; its sentence with a way, the button hidden while the script looks again.
		list( $html ) = self::opened( self::no_report( 'unknown', array( 'another' => true ) ) );
		self::assertSame( array(), self::marked_forms( $html ) );
		self::assertTrue( $form( $html )->hasAttribute( 'data-ab-auto-look' ) );
		self::assertStringContainsString( 'Someone else is fetching the state of the staging site right now', self::text( $html ) );
		self::assertMatchesRegularExpression( '/\b[Ww]ait /', self::text( $html ), 'A sentence with its way (AnswerWayTest::WAY).' );
		self::assertSame( 1, self::xpath( $html )->query( '//*[@data-ab-auto-hide]//button[@value="begin"]' )->length, 'Its button only once the script looked again five times.' );
		self::assertSame( 0, self::xpath( $html )->query( '//p[contains(@class,"ab-direct__status")][@data-ab-auto-hide]' )->length, 'The sentence stands.' );
		// The key not confirmed: no entrance, no mark, no sentence.
		$status       = array_replace( self::view( array() )['status'], array( 'anchor' => array( 'active' => null, 'prepared' => null ) ) );
		list( $html ) = self::opened( array(), array( 'entrance' => null, 'status' => $status ) );
		self::assertSame( array(), self::marked_forms( $html ) );
		self::assertFalse( $form( $html )->hasAttribute( 'data-ab-auto-look' ) );
		list( $html ) = self::opened( self::no_report( 'unknown' ), array( 'status' => $status ) );
		self::assertSame( array(), self::marked_forms( $html ), 'Without the confirmed key nothing, whatever the entrance says.' );
		// The reports cannot be read: no mark.
		list( $html ) = self::opened( self::entrance( array(), array( 'report' => null, 'said' => array( 'code' => 'ab_mcp_store_read', 'text' => 'The store cannot be read.', 'way' => null ), 'pickup' => null ) ) );
		self::assertSame( array(), self::marked_forms( $html ) );
		// After a refusal of the last click the page solves itself: the mark, its sentence and button hidden while it waits.
		$busy                = \AB_MCP_Sync_Pickup::said( 'busy' );
		list( $html, $view ) = self::opened( self::no_report( 'unknown' ), array( 'outcome' => array( 'ok' => false, 'text' => $busy->get_error_message(), 'code' => $busy->get_error_code() ) ) );
		self::assertCount( 1, self::marked_forms( $html ), self::text( $html ) );
		self::assertSame( 2, self::xpath( $html )->query( '//*[@data-ab-auto-hide]' )->length, 'Its sentence and its button.' );
		self::assertStringContainsString( 'The staging site is already making a package', self::text( $html ) );
		self::assertStringContainsString( 'this page tries again by itself', self::text( $html ) );
		self::assertNull( $view['outcome'], 'The answer stands in the form.' );
		// After one only the person solves: no mark, the refusal stays for the page.
		$key                 = \AB_MCP_Sync_Pickup::said( 'key' );
		list( $html, $view ) = self::opened( self::no_report( 'unknown' ), array( 'outcome' => array( 'ok' => false, 'text' => $key->get_error_message(), 'code' => $key->get_error_code() ) ) );
		self::assertSame( array(), self::marked_forms( $html ) );
		self::assertSame( $key->get_error_message(), $view['outcome']['text'] ?? null );
		// The refusal of another form: no mark.
		list( $html ) = self::opened( self::no_report( 'unknown' ), array( 'outcome' => array( 'ok' => false, 'text' => 'The takeover was refused.', 'code' => 'ab_mcp_sync_push_changed' ) ) );
		self::assertSame( array(), self::marked_forms( $html ) );
	}

	/**
	 * B1 of the Behebung of «Holen». Prüft: the pickup of another person
	 * counts as going on only while its state was kept less than ten
	 * minutes ago (not one kept before the time was kept, not the own one,
	 * not one done); where it cannot be read it counts as going on (fails
	 * closed). The page then gives the seconds until it counts as left off,
	 * so the script looks again right then; one left off: the button and
	 * the mark of opening the page at once. A begin of the last click it
	 * refused shows the look and its sentence (the page reloads by itself),
	 * also where the person has a report; once it is left off, no look.
	 * Sonst: a tab opened earlier replaces the fetching of another person,
	 * or a fetching left off holds the page forever.
	 */
	public function testThePickupOfAnotherPersonHoldsOnlyWhileItMovedAndFailsClosed(): void {
		$this->paired();
		$this->anchored();
		$this->on( 'live' );
		$print = \AB_MCP_Sync_Anchor::pair_print();
		self::assertIsString( $print );
		$state = static fn( array $over ): array => array_replace(
			array(
				'user'     => 4,
				'pair'     => $print,
				'stage'    => 'objects',
				'packages' => array(),
				'code'     => '',
				'at'       => time() - 30,
			),
			$over
		);
		$set   = static function ( $value ): void {
			$GLOBALS['ab_test_options'][ \AB_MCP_Sync_Pickup::OPTION ] = $value;
		};
		$set( $state( array( 'at' => time() - 601 ) ) );
		self::assertFalse( \AB_MCP_Sync_Pickup::another(), 'Kept more than ten minutes ago: left off.' );
		$set( $state( array() ) );
		self::assertTrue( \AB_MCP_Sync_Pickup::another(), 'Kept half a minute ago: it goes on.' );
		$in = \AB_MCP_Sync_Pickup::with_ways( array( 'said' => null, 'packages' => null, 'pieces' => array() ) );
		self::assertTrue( $in['another'] );
		self::assertGreaterThan( 560, $in['another_left'], 'The seconds until it counts as left off.' );
		self::assertLessThanOrEqual( 570, $in['another_left'] );
		$set( array_diff_key( $state( array() ), array( 'at' => true ) ) );
		self::assertFalse( \AB_MCP_Sync_Pickup::another(), 'Kept before the time was kept: left off.' );
		$set( $state( array( 'user' => 3 ) ) );
		self::assertFalse( \AB_MCP_Sync_Pickup::another(), 'The own one.' );
		$set( $state( array( 'stage' => 'done' ) ) );
		self::assertFalse( \AB_MCP_Sync_Pickup::another(), 'Done.' );
		$set( 'a:3:{s:4:"user";i:4' );
		self::assertTrue( \AB_MCP_Sync_Pickup::another(), 'A state that cannot be read: it goes on (fails closed).' );
		$in = \AB_MCP_Sync_Pickup::with_ways( array( 'said' => null, 'packages' => null, 'pieces' => array() ) );
		self::assertSame( array( true, 0 ), array( $in['another'], $in['another_left'] ), 'No seconds: the page looks again five times at most.' );
		unset( $GLOBALS['ab_test_options'][ \AB_MCP_Sync_Pickup::OPTION ] );
		self::assertFalse( \AB_MCP_Sync_Pickup::another(), 'None.' );

		// The page: the seconds on the look; left off, the mark of opening the page at once.
		$form         = static fn( string $html ) => self::xpath( $html )->query( '//form' )->item( 0 );
		list( $html ) = self::opened( self::no_report( 'unknown', array( 'another' => true, 'another_left' => 90 ) ) );
		self::assertSame( '90', $form( $html )->getAttribute( 'data-ab-auto-look' ) );
		self::assertStringContainsString( 'this page reloads by itself when it is done', self::text( $html ) );
		list( $html ) = self::opened( self::no_report( 'unknown', array( 'another' => false, 'another_left' => null ) ) );
		self::assertFalse( $form( $html )->hasAttribute( 'data-ab-auto-look' ) );
		self::assertSame( 'begin', self::marked_forms( $html )[0]['press'] ?? null, 'Left off: the button, pressed by itself.' );
		// The begin of the last click refused for it: the look and its sentence, the answer stands in the form, also with a report.
		$another             = \AB_MCP_Sync_Pickup::said( 'another' );
		$refused             = array( 'outcome' => array( 'ok' => false, 'text' => $another->get_error_message(), 'code' => $another->get_error_code() ) );
		list( $html, $view ) = self::opened( self::entrance( array(), array( 'another' => true, 'another_left' => 300 ) ), $refused );
		self::assertSame( '300', $form( $html )->getAttribute( 'data-ab-auto-look' ), self::text( $html ) );
		self::assertSame( array(), self::marked_forms( $html ), 'No begin.' );
		self::assertStringContainsString( $another->get_error_message(), self::text( $html ) );
		self::assertMatchesRegularExpression( '/\b[Ww]ait /', $another->get_error_message(), 'A sentence with its way (AnswerWayTest::WAY).' );
		self::assertNull( $view['outcome'] );
		// Left off since: no look, the refusal does not stand.
		list( $html, $view ) = self::opened( self::no_report( 'unknown', array( 'another' => false, 'another_left' => null ) ), $refused );
		self::assertFalse( $form( $html )->hasAttribute( 'data-ab-auto-look' ) );
		self::assertSame( 'begin', self::marked_forms( $html )[0]['press'] ?? null );
		self::assertNull( $view['outcome'] );
	}

	/**
	 * B2 of the Behebung of «Holen». Prüft: an open takeover the page does
	 * not see (closed since, or the runs cannot be read) that refused the
	 * last click is tried again as a step the page solves itself: the mark
	 * with five tries, the first pause of a minute and its code, its
	 * sentence standing while the page waits, «Continue fetching» hidden
	 * meanwhile; never the mark that goes on after a second.
	 * Sonst: where the runs cannot be read the page sends «Continue
	 * fetching» each second without end, and the person never reads why.
	 */
	public function testAnOpenTakeoverThePageDoesNotSeeIsTriedAgainWithItsPausesAndItsSentence(): void {
		$goes    = array(
			'stage'    => 'report',
			'packages' => 3,
			'code'     => '',
			'way'      => null,
			'notes'    => array(),
		);
		$refused = \AB_MCP_Sync_Pickup::said( 'run' );
		$attr    = static fn( string $html, string $name ): ?string => self::xpath( $html )->query( '//form[@data-ab-auto]' )->item( 0 )?->getAttribute( $name );
		list( $html, $view ) = self::pickup( $goes, array( 'outcome' => array( 'ok' => false, 'text' => $refused->get_error_message(), 'code' => $refused->get_error_code() ) ) );
		self::assertSame( array( '5', '1', 'run' ), array( $attr( $html, 'data-ab-auto-retry' ), $attr( $html, 'data-ab-auto-wait' ), $attr( $html, 'data-ab-auto-code' ) ), self::text( $html ) );
		self::assertFalse( self::xpath( $html )->query( '//form[@data-ab-auto]' )->item( 0 )->hasAttribute( 'data-ab-auto-limit' ), 'Not the mark that goes on after a second.' );
		self::assertSame( 1, self::xpath( $html )->query( '//p[contains(@class,"ab-direct__status")][not(@data-ab-auto-hide)]' )->length, 'Its sentence stands while the page waits.' );
		self::assertStringContainsString( $refused->get_error_message(), self::text( $html ) );
		self::assertSame( 1, self::xpath( $html )->query( '//*[@data-ab-auto-hide]//button[@value="go_on"]' )->length, '«Continue fetching» hidden while it waits.' );
		self::assertNull( $view['outcome'] );
	}

	/**
	 * B-5 (Behebung S3). Prüft: where the journal of the open run cannot be
	 * read, where it stands is not known: no mark, the row says so in a
	 * sentence with «Go on with the takeover», and «Abort» stays.
	 * Sonst: the page goes on by itself over a step that failed or is
	 * unclear, because an empty list of steps looks like a run without an
	 * error.
	 */
	public function testAJournalThatCannotBeReadGivesNoMarkButItsSentenceAndTheButton(): void {
		$open = array(
			'run_id'    => 17,
			'state'     => 'open',
			'plan'      => array(
				'selection' => array( 'single_item' => 4 ),
				'report_id' => 'r1',
			),
			'heartbeat' => time() - 30,
		);
		$of   = new \ReflectionMethod( AB_MCP_Transfer::class, 'progress_of' );
		$run  = $of->invoke( null, $open, new \WP_Error( 'ab_mcp_sync_run_db', 'The database refused a read or write of the runs of the takeover.' ) );
		$html = AB_MCP_Transfer_View::html( self::view( self::entrance( array( self::piece( 4, array( 'title' => 'About us' ) ) ), array( 'run' => $run ) ) ) );
		self::assertSame( array(), self::marked_forms( $html ), 'Not known where it stands: no mark.' );
		self::assertStringContainsString( 'How far this is cannot be read at the moment. Reload this page in a minute, or click Go on.', self::row( $html, 4 ) );
		self::assertMatchesRegularExpression( '/or click Go on\.\s*Go on.*Abort/', self::row( $html, 4 ) );
		self::assertStringNotContainsString( '0 of 0', self::row( $html, 4 ) );
		self::assertDoesNotMatchRegularExpression( self::NOT_FOR_A_PERSON, self::row( $html, 4 ) );
		// The same run with its journal read goes on by itself.
		self::assertCount( 1, self::marked_forms( AB_MCP_Transfer_View::html( self::view( self::entrance( array( self::piece( 4, array( 'title' => 'About us' ) ) ), array( 'run' => $of->invoke( null, $open, array() ) ) ) ) ) ) );
	}

	/**
	 * B-5 (Behebung S5). Prüft: the print of the fetching moves with each
	 * part of a package that arrives, though its stored state stays the same
	 * until the package is complete; the same state and the same files give
	 * the same print. Sonst: five parts that arrive look like a fetching that
	 * stands still («This takes longer than usual»).
	 */
	public function testThePrintOfTheFetchingMovesWithEachPartOfAPackageThatArrives(): void {
		$print = new \ReflectionMethod( \AB_MCP_Sync_Pickup::class, 'print_of' );
		$state = array(
			'stage'    => 'objects',
			'packages' => array( str_repeat( 'a', 32 ) ),
			'current'  => array( 'package_id' => str_repeat( 'b', 32 ) ),
			'code'     => '',
		);
		self::assertSame( $print->invoke( null, $state, 3 ), $print->invoke( null, $state, 3 ), 'The same state and files: the same print.' );
		self::assertNotSame( $print->invoke( null, $state, 3 ), $print->invoke( null, $state, 4 ), 'One more part arrived: another print.' );
		self::assertMatchesRegularExpression( '/^[0-9a-f]{16}$/', $print->invoke( null, $state, 0 ) );
		$arrived = new \ReflectionMethod( \AB_MCP_Sync_Pickup::class, 'arrived' );
		self::assertSame( 0, $arrived->invoke( null, array( 'current' => null ) + $state ), 'No package goes on: nothing is read.' );
		self::assertSame( -1, $arrived->invoke( null, $state ), 'The store cannot be read here: not known, not 0.' );
	}

	/* ------------------------------------------------ Behebung L1 to L7 */

	/** A result as result_of() gives it, with $over. */
	private static function shown_result( string $state, array $over = array() ): array {
		return array_replace(
			array(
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
			),
			$over
		);
	}

	/** A piece refused for want of its contents, with the way of the fetching (AB_MCP_Sync_Pickup::with_ways()). */
	private static function waits( int $n ): array {
		return self::piece( $n, array( 'refused' => array( 'code' => 'ab_mcp_sync_push_packages', 'text' => 'The packages …', 'way' => 'The contents of the pieces are not on this site yet: use Fetch the state from staging on the page AlphaBridge → Staging.' ) ) );
	}

	/** The packages of the person missing (AB_MCP_Transfer::packages_said()). */
	const NO_PACKAGES = array(
		'state'      => 'none',
		'package_id' => null,
		'code'       => 'ab_mcp_sync_push_packages',
		'text'       => 'The packages …',
		'way'        => 'The contents of the pieces are not on this site yet: use Fetch the state from staging on the page AlphaBridge → Staging.',
	);

	/**
	 * Behebung L1 (B-1). Prüft: that AlphaBridge has to look at the copy
	 * again stands only in a row that waits for its
	 * contents; not where nothing goes, all is taken over or all is locked,
	 * although no package of objects is there for the report then.
	 * Sonst: the sentence sends the person to fetch again in a circle.
	 */
	public function testTheSentenceOfTheContentsStandsOnlyWhereARowWaitsForThem(): void {
		$said  = 'AlphaBridge has to look at the copy again before this can go live. Click Put this state live above.';
		$cases = array(
			'nothing goes' => array(),
			'all taken'    => array( self::piece( 4, array( 'result' => self::shown_result( 'done' ) ) ) ),
			'all locked'   => array( self::piece( 9, array( 'verdict' => 'locked' ) ) ),
		);
		foreach ( $cases as $case => $pieces ) {
			$html = AB_MCP_Transfer_View::html( self::view( self::entrance( $pieces, array( 'packages' => self::NO_PACKAGES ) ) ) );
			self::assertStringNotContainsString( $said, self::text( $html ), $case );
		}
		$html = AB_MCP_Transfer_View::html( self::view( self::entrance( array( self::waits( 4 ) ), array( 'packages' => self::NO_PACKAGES ) ) ) );
		self::assertSame( 1, substr_count( self::text( $html ), $said ), 'A row waits for its contents: the sentence stands, in the row alone.' );
	}

	/**
	 * Behebung L2. Prüft: a list of more than 50 says on each of its pages
	 * that it shows 50 at a time and that «Put this state live» looks at the
	 * whole list, with the link to the next page and, after the first, to
	 * the first; no page sends the person from page to page or to fetch.
	 * Sonst: a way over every page, although the click takes the whole state.
	 */
	public function testAfterTheFirstFiftyFetchingBringsTheNextAndThePageAfterPointsToTheFirst(): void {
		$html = AB_MCP_Transfer_View::html( self::view( self::entrance( array( self::piece( 4, array( 'result' => self::shown_result( 'done' ) ) ) ), array( 'next' => 4 ) ) ) );
		$text = self::text( $html );
		$fifty = 'The list shows 50 at a time. Put this state live above looks at the whole list, not only at this page.';
		self::assertStringContainsString( $fifty . ' Next 50', $text );
		self::assertStringNotContainsString( 'Fetch the state from staging', $text );

		$html = AB_MCP_Transfer_View::html( self::view( self::entrance( array( self::waits( 60 ) ), array( 'after' => 50, 'packages' => self::NO_PACKAGES ) ) ) );
		$row  = self::row( $html, 60 );
		self::assertStringContainsString( 'AlphaBridge has to look at the copy again before this can go live. Click Put this state live above.', $row, 'The same way as on the first page.' );
		self::assertStringNotContainsString( 'Fetch the state from staging', self::text( $html ) );
		self::assertStringContainsString( $fifty . ' First page', self::text( $html ) );
		$links = array();
		foreach ( self::xpath( $html )->query( '//a' ) as $a ) {
			$links[ trim( $a->textContent ) ] = $a->getAttribute( 'href' );
		}
		self::assertArrayHasKey( 'First page', $links, implode( ', ', array_keys( $links ) ) );
		self::assertStringNotContainsString( 'pieces_after', $links['First page'] );
	}

	/**
	 * Behebung L3. Prüft: a step unclear after the object was written (its
	 * pair could not be made) counts: the row names the piece on the live
	 * site with the way, as a rest where its step says so; never «wrote
	 * nothing», never «Taken back».
	 * Sonst: «it wrote nothing on the live site» while the page stands there.
	 */
	public function testAStepUnclearAfterWritingCountsInTheResult(): void {
		ab_test_add_post( 40, array( 'post_type' => 'page' ) );
		list( $run, $steps ) = self::taken( 'closed_findings' );
		$steps[1]['state']   = 'failed';
		$steps[1]['result']  = null;
		foreach ( array( 'pair not noted' => array(), 'a rest' => array( 'rest' => array( 'kind' => 'post', 'live_ref' => '40' ) ), 'a filter' => array() ) as $case => $more ) {
			$steps[2]['state']  = 'unclear';
			$steps[2]['parts']  = 'a filter' === $case ? array( 'object' => array( 'deviated' => array( 'part' => 'row', 'why' => 'A filter of this site changed it.' ) ) ) : null;
			$steps[2]['result'] = array(
				'message'  => 'The object was written as its target, but its pair could not be made.',
				'live_ref' => '40',
			) + $more;
			$row = self::row( AB_MCP_Transfer_View::html( self::view( self::entrance( array( self::piece( 4, array( 'result' => AB_MCP_Transfer::result_of( $run, $steps, array(), true ) ) ) ) ) ) ), 4 );
			// Behebung K4: over a pair a deviation differs from the plan; the pair is not what failed.
			self::assertSame( 'a filter' === $case, str_contains( $row, 'is on the live site, but not exactly as on the copy. Open it there and check it.' ), $case . ': ' . $row );
			self::assertSame( 'pair not noted' === $case, str_contains( $row, 'AlphaBridge could not link it to the copy' ), $case . ': ' . $row );
			self::assertStringNotContainsString( 'Nothing changed on the live site', $row, $case );
			self::assertStringNotContainsString( 'Undone', $row, $case );
			self::assertStringContainsString( 'about', $row, $case . ': the piece by name.' );
			self::assertMatchesRegularExpression( self::WAY, $row, $case . ': and the way.' );
			self::assertDoesNotMatchRegularExpression( self::NOT_FOR_A_PERSON, $row, $case );
		}
	}

	/**
	 * F4, F3. Prüft: where a step began to write and nobody knows whether it
	 * did (closed as checked: unclear, no object of this site in its
	 * result), the row says that it stopped, not that nothing changed; a run
	 * whose steps wrote nothing says so. The way back in the row stands only
	 * where more than a new object that stays is there to take back.
	 * Sonst: «Nothing changed on the live site» beside a page half written,
	 * or an «Undo» that leads to no button.
	 */
	public function testAnUnclearStepIsNotSaidAsNothingChangedAndOnlyWhatGoesBackHasTheWayBack(): void {
		ab_test_add_post( 40, array( 'post_type' => 'page' ) );
		$row                 = static fn( array $run, array $steps ): string => self::row( AB_MCP_Transfer_View::html( self::view( self::entrance( array( self::piece( 4, array( 'result' => AB_MCP_Transfer::result_of( $run, $steps, array(), true ) ) ) ) ) ) ), 4 );
		list( $run, $steps ) = self::taken( 'closed_checked' );
		$steps[1]['state']   = 'failed';
		$steps[1]['result']  = null;
		$steps[2]['state']   = 'unclear';
		$steps[2]['result']  = array( 'closed_checked_by' => 3 );
		self::assertStringContainsString( 'This stopped before the end.', $row( $run, $steps ) );
		self::assertStringNotContainsString( 'Nothing changed on the live site', $row( $run, $steps ) );
		$steps[2]['state'] = 'skipped';
		self::assertStringContainsString( 'This stopped before the end. Nothing changed on the live site.', $row( $run, $steps ) );

		// The new image alone is there: it stays either way.
		list( $run, $steps ) = self::taken( 'closed_findings' );
		$new                 = array( 'object' => array( 'kind' => 'attachment', 'op' => 'create', 'identity' => array( 'file' => '2026/10/team.jpg' ) ) );
		self::assertSame( 'done', $steps[1]['state'] );
		self::assertTrue( AB_MCP_Transfer::result_of( $run, $steps, array(), true )['way_back'] );
		$steps[1]['parts'] = $new;
		$steps[2]['state'] = 'skipped';
		self::assertFalse( AB_MCP_Transfer::result_of( $run, $steps, array(), true )['way_back'] );
		self::assertStringContainsString( 'team.jpg', $row( $run, $steps ) );
		self::assertStringNotContainsString( 'With Undo you take back', $row( $run, $steps ) );

		// Beside it the page whose step ended halfway: its backup is there, so the way to it stays, without a list that names the image alone.
		$steps[2]['state']           = 'unclear';
		$steps[2]['result']          = array( 'closed_checked_by' => 3 );
		$steps[2]['parts']['backup'] = array( 'ref' => 'x' );
		self::assertTrue( AB_MCP_Transfer::result_of( $run, $steps, array(), true )['way_back'] );
		self::assertStringContainsString( 'Undo', $row( $run, $steps ) );
		self::assertStringNotContainsString( 'With Undo you take back', $row( $run, $steps ) );
		$reverts = array( array( 'seq' => 2, 'op' => 'revert', 'state' => 'done', 'parts' => array( 'forward_run' => 7, 'forward_seq' => 3 ), 'result' => null ) );
		self::assertFalse( AB_MCP_Transfer::result_of( $run, $steps, $reverts, true )['way_back'], 'Taken back once: nothing is left to take back.' );
		unset( $steps[2]['parts']['backup'] );
		self::assertFalse( AB_MCP_Transfer::result_of( $run, $steps, array(), true )['way_back'], 'Without a backup it wrote nothing.' );
	}

	/**
	 * Behebung L4. Prüft: a way back whose step is unclear (the object went
	 * back only in part) goes into the result: the row says so with the
	 * way, never «Taken over.»; it is left (for the Undo of a click), by its
	 * pair, the one key it has in every run that wrote it, until it is taken
	 * back whole.
	 * Sonst: the row says the piece is taken over whole while a part of it
	 * went back.
	 */
	public function testAWayBackUnclearInPartGoesIntoTheResult(): void {
		ab_test_add_post( 40, array( 'post_type' => 'page' ) );
		list( $run, $steps ) = self::taken( 'closed_done' );
		$reverts             = array(
			array( 'seq' => 1, 'op' => 'check', 'state' => 'done', 'parts' => null, 'result' => null ),
			array( 'seq' => 2, 'op' => 'revert', 'state' => 'unclear', 'parts' => array( 'forward_run' => 7, 'forward_seq' => 3 ), 'result' => array( 'live_ref' => '40', 'message' => 'The post 40 went back only in part.' ) ),
		);
		$steps  = array_map( static fn( array $step ): array => array( 'pair_id' => 10 + $step['seq'] ) + $step, $steps );
		$left   = static fn( array $run, array $reverts ): array => array_keys( AB_MCP_Transfer::result_of( $run, $steps, $reverts, true )['left'] );
		self::assertSame( array( 12, 13 ), $left( $run, $reverts ), 'The image and the page, whose way back is unclear.' );
		self::assertSame( array( 12, 13 ), $left( array( 'run_id' => 9 ) + $run, array() ), 'The same in another run.' );
		self::assertSame( array( 12 ), $left( $run, array( $reverts[0], array( 'state' => 'done' ) + $reverts[1] ) ), 'The page taken back whole.' );
		$result = AB_MCP_Transfer::result_of( $run, $steps, $reverts, true );
		$row    = self::row( AB_MCP_Transfer_View::html( self::view( self::entrance( array( self::piece( 4, array( 'result' => $result ) ) ) ) ) ), 4 );
		self::assertStringNotContainsString( 'Put live.', $row );
		self::assertStringContainsString( 'Post 40 could only be undone in part: what was changed on the live site since then stays. Look at it there.', $row );
		self::assertMatchesRegularExpression( self::WAY, $row, 'And the way.' );
		self::assertDoesNotMatchRegularExpression( self::NOT_FOR_A_PERSON, $row );
	}

	/**
	 * Behebung L5 and L7. Prüft: with a refusal (ok false) the message above
	 * the list is the refusal with its reason, never «goes on» or a
	 * success; after a whole way back it says taken back, not «stopped
	 * before its end»; a refusal before the run begins speaks to a person,
	 * no tool, no entry number, with the way, its code kept.
	 * Sonst: «the takeover goes on» after «another takeover runs», and
	 * wp_site_diff on the page.
	 */
	public function testARefusalShowsItsReasonAndTheSummaryFollowsTheResult(): void {
		$said = new \ReflectionMethod( AB_MCP_Transfer_View::class, 'said_html' );
		$run  = array(
			'run_id' => 7,
			'state'  => 'open',
			'plan'   => array( 'report_id' => 'r1', 'selection' => array( 'single_item' => 4 ) ),
		);
		$in   = self::entrance( array( self::piece( 4, array( 'title' => 'About us', 'form' => str_repeat( 'f', 64 ) ) ) ) );
		$text = self::text( $said->invoke( null, self::view( $in, array( 'run' => array( 'run' => $run ), 'outcome' => array( 'ok' => false, 'text' => 'Another takeover runs right now. Wait until it is done.' ) ) ), $in ) );
		self::assertStringContainsString( 'Another takeover runs right now', $text );
		self::assertStringNotContainsString( 'is going live', $text );

		ab_test_add_post( 40, array( 'post_type' => 'page' ) );
		list( $closed, $steps ) = self::taken( 'closed_done' );
		$reverts                = array();
		foreach ( array( 2, 3 ) as $seq ) {
			$reverts[] = array( 'seq' => $seq, 'op' => 'revert', 'state' => 'done', 'parts' => array( 'forward_run' => 7, 'forward_seq' => $seq ), 'result' => array( 'live_ref' => '40' ) );
		}
		$in   = self::entrance( array( self::piece( 4, array( 'title' => 'About us', 'result' => AB_MCP_Transfer::result_of( $closed, $steps, $reverts, true ) ) ) ) );
		$text = self::text( $said->invoke( null, self::view( $in, array( 'run' => array( 'run' => $run ), 'outcome' => array( 'ok' => true, 'text' => 'Taken back.' ) ) ), $in ) );
		self::assertStringNotContainsString( 'could not be put live completely', $text );
		self::assertStringContainsString( 'Page About us: its row below says what was undone and what stayed.', $text );
		// Its result cannot be read: neither that it stopped nor that its row says what to do.
		$in   = self::entrance( array( self::piece( 4, array( 'title' => 'About <i>us</i>', 'result' => array( 'state' => 'unread' ) ) ) ) );
		$html = (string) $said->invoke( null, self::view( $in, array( 'run' => array( 'run' => $run ), 'outcome' => array( 'ok' => true, 'text' => 'Done.' ) ) ), $in );
		self::assertSame( 'About <i>us</i> This was put live before, but the details cannot be read at the moment. Look at it on the live site.', self::text( $html ) );
		self::assertStringNotContainsString( '<i>', $html, 'A title of the other site is text.' );

		$cases = array(
			'ab_mcp_sync_push_shown' => 'The takeover of entry 4 does not begin: the report changed. Nothing was written. Load the page AlphaBridge → Staging again.',
			'ab_mcp_sync_run_busy'   => 'Run 3 is busy (wp_site_push).',
			'ab_mcp_sync_run_db'     => 'The table wp_site_runs did not answer (entry 4).',
		);
		foreach ( $cases as $code => $words ) {
			$person = AB_MCP_Transfer::refusal_for_person( new \WP_Error( $code, $words ) );
			self::assertSame( $code, $person->get_error_code() );
			self::assertDoesNotMatchRegularExpression( self::NOT_FOR_A_PERSON, $person->get_error_message(), $code );
			self::assertMatchesRegularExpression( self::WAY, $person->get_error_message(), $code );
		}
	}

	/**
	 * Behebung L6. Prüft: an image offered on its own whose file is not in
	 * the packages of media (the check the plan makes for an image that
	 * goes with a piece, AB_MCP_Sync_Attachment_Writer::media_missing()) has
	 * no «Take over»; its row says the file is missing, by name, and the way,
	 * also where its plan has nothing to write for want of that file, and only
	 * then. Sonst: a button whose run stops at its check, or a row that sends
	 * the person to fetch again without a word of the file.
	 */
	public function testAnImageWithoutItsFileHasNoButtonButItsReasonAndTheWay(): void {
		$image = self::piece( 6, array( 'kind' => 'attachment', 'subtype' => 'image/jpeg', 'identity' => array( 'file' => '2026/10/team.jpg' ), 'ref' => '7', 'form' => str_repeat( 'f', 64 ) ) );
		$lines = array(
			'lines' => array( "attachment\0" . '7' => array( 'form' => array( 'files' => array( array( 'path' => '2026/10/team.jpg', 'sha256' => str_repeat( 'a', 64 ), 'size' => 10 ) ) ) ) ),
			'media' => array(),
		);
		$shown = AB_MCP_Transfer::without_files( array( $image ), $lines );
		self::assertNull( $shown[0]['form'] );
		$html = AB_MCP_Transfer_View::html( self::view( self::entrance( $shown ) ) );
		self::assertSame( array(), self::forms( $html ), 'No «Take over».' );
		$row = self::row( $html, 6 );
		self::assertStringContainsString( 'team.jpg', $row );
		self::assertMatchesRegularExpression( self::WAY, $row, 'And the way.' );
		self::assertDoesNotMatchRegularExpression( self::NOT_FOR_A_PERSON, $row );
		$lines['media'] = array( "7\0" . '2026/10/team.jpg' => array( 'sha256' => str_repeat( 'a', 64 ), 'size' => 10 ) );
		self::assertSame( str_repeat( 'f', 64 ), AB_MCP_Transfer::without_files( array( $image ), $lines )[0]['form'], 'Its file in the packages: the button stays.' );

		// Its plan has nothing to write without the file: the row names the file. The same refusal for any other reason, or another refusal, stays as it is.
		$nothing = static fn( string $code ): array => array( 'form' => null, 'refused' => array( 'code' => $code, 'text' => '', 'image' => false ) ) + $image;
		$said    = static fn( array $piece, array $lines ): array => array( AB_MCP_Transfer::without_files( array( $piece ), $lines )[0], self::row( AB_MCP_Transfer_View::html( self::view( self::entrance( AB_MCP_Transfer::without_files( array( $piece ), $lines ) ) ) ), 6 ) );
		$missing = array( 'media' => array() ) + $lines;
		list( $piece, $row ) = $said( $nothing( 'ab_mcp_sync_push_nothing' ), $missing );
		self::assertSame( array( 'ab_mcp_sync_media_missing', 'team.jpg' ), array( $piece['refused']['code'], $piece['refused']['file'] ?? null ) );
		self::assertStringContainsString( 'The file team.jpg of this image did not come along', $row );
		foreach ( array( 'its file came along' => array( 'ab_mcp_sync_push_nothing', $lines ), 'its contents are not here' => array( 'ab_mcp_sync_push_nothing', array( 'lines' => array( 'x' => array() ) ) + $missing ), 'another refusal' => array( 'ab_mcp_sync_push_kept', $missing ) ) as $case => list( $code, $with ) ) {
			list( $piece, $row ) = $said( $nothing( $code ), $with );
			self::assertSame( $nothing( $code ), $piece, $case );
			self::assertStringNotContainsString( 'did not come along', $row, $case );
		}
	}

	/* ------------------------------------------------ Behebung K1 to K4 */

	/** The values of the buttons of the fetching in $html. */
	private static function pickup_buttons( string $html ): array {
		return array_map( static fn( $b ) => $b->getAttribute( 'value' ), iterator_to_array( self::xpath( $html )->query( '//button[@name="pickup"]' ) ) );
	}

	/**
	 * Behebung K1. Prüft: a refusal of the fetching whose code asks for a
	 * new beginning (a package of the inventory expired or removed, the
	 * report expired or unknown) stands with exactly «Fetch the state from
	 * staging», its sentence for a person with the way; a refusal that may
	 * pass on a second try keeps exactly «Continue fetching».
	 * Sonst: «Continue fetching» asks the report again with the same
	 * packages that are gone, a loop without a way.
	 */
	public function testARefusalThatAsksForANewBeginningHasOnlyTheButtonToBeginAnew(): void {
		$plain = new \ReflectionMethod( \AB_MCP_Sync_Pickup::class, 'plain' );
		$goes  = array(
			'stage'    => 'report',
			'packages' => 3,
			'notes'    => array(),
		);
		foreach ( array( 'ab_mcp_sync_import_unknown', 'ab_mcp_sync_manifest_expired', 'ab_mcp_sync_report_expired', 'ab_mcp_sync_report_unknown' ) as $code ) {
			$said         = $plain->invoke( null, new \WP_Error( $code, 'Call wp_site_export on the staging site (entry 4).' ), 'report' );
			list( $html ) = self::pickup( array( 'code' => $said->get_error_code(), 'way' => $said->get_error_message() ) + $goes );
			self::assertSame( array( 'begin' ), self::pickup_buttons( $html ), $code . ': only the new beginning.' );
			self::assertMatchesRegularExpression( self::WAY, self::text( $html ), $code );
			self::assertDoesNotMatchRegularExpression( self::NOT_FOR_A_PERSON, self::text( $html ), $code );
		}
		$said         = $plain->invoke( null, new \WP_Error( 'ab_mcp_sync_report_parts', 'A part of the report did not read.' ), 'report' );
		list( $html ) = self::pickup( array( 'code' => $said->get_error_code(), 'way' => $said->get_error_message() ) + $goes );
		self::assertSame( array( 'go_on' ), self::pickup_buttons( $html ), 'One more try may pass: only «Continue fetching».' );
		// B3 of the Behebung of «Holen»: WordPress on the staging site newer than here keeps its own sentence with its way, the person's, no mark.
		$said = $plain->invoke( null, new \WP_Error( 'ab_mcp_sync_report_wordpress', 'WordPress on the staging site (6.9) is newer than on this site (6.8). 1. Update WordPress on this site first: wp_update_core.' ), 'report' );
		self::assertSame( 'ab_mcp_sync_pickup_wordpress', $said->get_error_code() );
		self::assertSame( 'person', AB_MCP_Transfer_View::pickup_care( $said->get_error_code() )['who'] ?? null );
		list( $html, $view ) = self::pickup( array( 'code' => $said->get_error_code(), 'way' => $said->get_error_message() ) + $goes, array( 'outcome' => array( 'ok' => false, 'text' => $said->get_error_message(), 'code' => $said->get_error_code() ) ) );
		self::assertSame( array( 'begin' ), self::pickup_buttons( $html ), 'Only «Fetch the state from staging».' );
		self::assertSame( array(), self::marked_forms( $html ), 'No mark: the page does not try again by itself.' );
		self::assertStringNotContainsString( 'tries again by itself', self::text( $html ) );
		self::assertStringContainsString( 'update WordPress on this site', self::text( $html ) );
		self::assertMatchesRegularExpression( self::WAY, self::text( $html ) );
		self::assertDoesNotMatchRegularExpression( self::NOT_FOR_A_PERSON, self::text( $html ) );
		self::assertNull( $view['outcome'] );
	}

	/**
	 * Behebung K2. Prüft: a way back refused before it begins because
	 * another run is open speaks to a person with the way to the row of the
	 * open run, no tool and no run number, its code kept; a report that only
	 * expired says so and does not say it changed.
	 * Sonst: «run 3, push, state open … wp_site_push action=status» on the
	 * page, and «changed since» for a state that only aged.
	 */
	public function testARefusalOfTheWayBackAndAnExpiredReportSpeakToAPerson(): void {
		$open   = new \WP_Error( 'ab_mcp_sync_run_open', 'This site has a run that is not closed (run 3, push, state open), and at most one run per site is open at a time, so no way back for the closed run 7 begins. Ask for its status (wp_site_push action=status).', array( 'run_id' => 3 ) );
		$person = AB_MCP_Transfer::refusal_of_back( $open );
		self::assertSame( array( 'ab_mcp_sync_run_open', array( 'run_id' => 3 ) ), array( $person->get_error_code(), $person->get_error_data() ) );
		self::assertDoesNotMatchRegularExpression( self::NOT_FOR_A_PERSON, $person->get_error_message() );
		self::assertMatchesRegularExpression( self::WAY, $person->get_error_message() );
		self::assertStringContainsString( 'not taken back', $person->get_error_message() );
		self::assertStringContainsString( 'in its row', $person->get_error_message() );
		$other = new \WP_Error( 'ab_mcp_sync_revert_changed', 'The plan changed.' );
		self::assertSame( $other, AB_MCP_Transfer::refusal_of_back( $other ), 'Any other refusal as it is.' );

		$aged = AB_MCP_Transfer::refusal_for_person( new \WP_Error( 'ab_mcp_sync_report_expired', 'This report expired (wp_site_diff).' ) );
		self::assertStringContainsString( 'older than a day', $aged->get_error_message() );
		self::assertStringNotContainsString( 'changed since', $aged->get_error_message() );
		self::assertMatchesRegularExpression( self::WAY, $aged->get_error_message() );
	}

	/**
	 * Prüft: a page that still uses an image deleted on the live site says
	 * so with the name of the image and what to do on the copy, one or more
	 * of them, also beside something else it waits for; «… has to go live
	 * first» stands only for what this list has (listed), else the way on the
	 * live site.
	 * Sonst: red at 85019040, the row sends the person to take over an image
	 * no row has.
	 */
	public function testAPageThatUsesAnImageDeletedOnTheLiveSiteSaysWhatToDo(): void {
		$image = static fn( int $id, string $file, int $case = 4 ): array => array( 'at' => 'post_content:html:wp-image', 'space' => 'post', 'id' => $id, 'kind' => 'attachment', 'subtype' => 'attachment', 'class' => 'I', 'name' => 'attachment 2026/12/' . $file, 'case' => $case, 'verdict' => 'locked', 'why' => 'x' );
		$page  = static fn( int $id, int $case, array $more = array() ): array => array( 'at' => 'post_parent', 'space' => 'post', 'id' => $id, 'kind' => 'post', 'subtype' => 'page', 'name' => 'page eltern', 'case' => $case ) + $more;
		$row   = static fn( array ...$held ): string => self::row( AB_MCP_Transfer_View::html( self::view( self::entrance( array( self::piece( 4, array( 'verdict' => 'locked', 'held' => $held ) ) ) ) ) ), 4 );
		$one   = 'Deleted on the live site but still used on the copy: image “haus.jpg”. On the copy, replace it or take it out, then click Put this state live again.';
		self::assertStringContainsString( $one, $row( $image( 7, 'haus.jpg' ), $image( 7, 'haus.jpg' ) ) );
		self::assertStringContainsString( $one, $row( $page( 30, 0, array( 'listed' => true ) ), $image( 7, 'haus.jpg' ), $image( 8, 'neu.jpg', 7 ) ) );
		self::assertStringContainsString( 'Deleted on the live site but still used on the copy: image “haus.jpg”, image “der see.jpg”. On the copy, replace them or take them out, then click Put this state live again.', $row( $image( 7, 'haus.jpg' ), $image( 9, 'der see.jpg' ) ) );
		self::assertStringContainsString( 'This waits for page “eltern”, which has to go live first. Once that is done, click Put this state live again.', $row( $page( 30, 0, array( 'listed' => true ) ) ) );
		$gone = $row( $page( 30, 4 ) );
		self::assertStringNotContainsString( 'has to go live first', $gone );
		self::assertStringContainsString( 'Please add or change this page directly on the live site.', $gone );
	}

	/**
	 * Prüft: two new pages that wait for nothing but each other say the way
	 * out at one of them, by the name of the other (its title, or that of its
	 * address), and at the other where it stands; of a page and the one it
	 * hangs under, never at the one below. Where one of them waits for
	 * something else as well, has no name, or is no new page, «… has to go
	 * live first» stays.
	 * Sonst: red at 4e92adb4, each sends the person to the other one.
	 */
	public function testTwoNewPagesThatNameEachOtherSayTheWayOut(): void {
		$held  = static fn( int $id, string $at = 'post_content:html:a', int $case = 0 ): array => array( 'at' => $at, 'space' => 'post', 'id' => $id, 'kind' => 'post', 'subtype' => 'page', 'name' => 'page seite-' . $id, 'case' => $case, 'listed' => true );
		$piece = static fn( int $n, ?string $title, array ...$held ): array => self::piece( $n, array( 'action' => 'create', 'verdict' => 'locked', 'title' => '' === $title ? null : $title, 'identity' => '' === $title ? array() : array( 'post_name' => 'adresse-' . $n ), 'held' => $held ) );
		$rows  = static function ( array ...$pieces ): array {
			$html = AB_MCP_Transfer_View::html( self::view( self::entrance( ( new \ReflectionMethod( AB_MCP_Transfer::class, 'mutual' ) )->invoke( null, $pieces ) ) ) );
			return array_map(
				static function ( array $piece ) use ( $html ): string {
					preg_match( '/This page and .*|This page waits .*|This waits for page .*/', self::row( $html, $piece['n'] ), $said );
					return trim( (string) ( $said[0] ?? '' ) );
				},
				$pieces
			);
		};
		$way   = static fn( string $name ): string => 'This page and “' . $name . '” are both new and point to each other, so neither can go live first. On the copy, take every link to “' . $name . '” out of this page, then click Put this state live. After that, put the links back in and click once more.';
		$waits = static fn( string $name ): string => 'This page waits for “' . $name . '”. What to do is written there.';
		$first = static fn( int ...$ids ): string => 'This waits for ' . implode( ', ', array_map( static fn( int $id ): string => 'page “seite-' . $id . '”', $ids ) ) . ( 1 === count( $ids ) ? ', which has to go live first.' : ', which have to go live first.' ) . ' Once that is done, click Put this state live again.';

		self::assertSame( array( $way( 'Zwei' ), $waits( 'Eins' ) ), $rows( $piece( 4, 'Eins', $held( 109 ), $held( 109, 'meta:verwandt' ) ), $piece( 9, 'Zwei', $held( 104 ) ) ) );
		self::assertSame( array( $waits( 'Eltern' ), $way( 'Kind' ) ), $rows( $piece( 4, 'Kind', $held( 109, 'post_parent' ) ), $piece( 9, 'Eltern', $held( 104 ) ) ) );
		self::assertSame( array( $way( 'adresse-9' ), $waits( 'Eins' ) ), $rows( $piece( 4, 'Eins', $held( 109 ) ), $piece( 9, null, $held( 104 ) ) ), 'Its title was not fetched.' );
		self::assertSame( array( $first( 109 ), $first( 104 ) ), $rows( $piece( 4, 'Eins', $held( 109 ) ), $piece( 9, '', $held( 104 ) ) ), 'One without a name.' );
		self::assertSame( array( $first( 109, 107 ), $first( 104 ) ), $rows( $piece( 4, 'Eins', $held( 109 ), $held( 107 ) ), $piece( 9, 'Zwei', $held( 104 ) ) ), 'One waits for a third.' );
		self::assertSame( array( $first( 109 ), $first( 104 ) ), $rows( $piece( 4, 'Eins', $held( 109, 'post_content:html:a', 9 ) ), $piece( 9, 'Zwei', $held( 104 ) ) ), 'No new page of its own.' );
		self::assertSame( array( $first( 109 ), $first( 104 ) ), $rows( $piece( 4, 'Eins', $held( 109 ) ), $piece( 7, 'Zwei', $held( 104 ) ) ), 'One way only.' );
	}

	/**
	 * Behebung K3. Prüft: a piece that hangs on an entry new on both sites
	 * without a pair whose proposal is equal (counted as the same, not
	 * listed under «Different on the copy and on the live site») names that entry itself in its row,
	 * with the way, and points to no list that does not show it.
	 * Sonst: the row sends the person to a list without the entry.
	 */
	public function testAPieceThatHangsOnAnEqualEntryNamesItInItsRow(): void {
		$held = self::piece(
			4,
			array(
				'title'   => 'About us',
				'verdict' => 'waits',
				'held'    => array( array( 'at' => 'meta:_thumbnail_id', 'space' => 'post', 'id' => 7, 'kind' => 'attachment', 'subtype' => 'image/jpeg', 'class' => 'E', 'name' => 'image/jpeg team-photo', 'case' => 7, 'verdict' => 'waits', 'why' => 'New on both sites without a pair (case 7).' ) ),
			)
		);
		$both = array(
			'same'  => 1,
			'live'  => 0,
			'count' => 0,
			'rows'  => array(),
		);
		$html = AB_MCP_Transfer_View::html( self::view( self::entrance( array( $held ), array( 'unpaired' => $both ) ) ) );
		$row  = self::row( $html, 4 );
		self::assertStringContainsString( 'team-photo', $row, 'The entry by name.' );
		self::assertStringContainsString( 'This needs image “team-photo”, which is on the copy and on the live site, and AlphaBridge cannot tell whether the two belong together. Make your change directly on the live site, or let your AI assistant link the two and then click Put this state live again.', $row );
		self::assertStringNotContainsString( 'below', $row, 'No list that does not show it: ' . $row );
		self::assertMatchesRegularExpression( self::WAY, $row );
		self::assertDoesNotMatchRegularExpression( self::NOT_FOR_A_PERSON, $row );
	}

	/**
	 * B4 of the Behebung at the end of «Paaren». Prüft: a page changed only
	 * on staging gets its pair unclear at the first fetching (its sides then
	 * unchanged, or changed on staging only); its row says that it differs
	 * between the two sites and does not say which version is newer; only a
	 * row whose two sides are both changed says «Changed on both sites».
	 * That «Put this state live» takes it says the row of a conflict alone,
	 * and only the others say that they need their button, also one whose
	 * pair is unclear though both sides changed (A8).
	 * Each row with the button says sentence R before it («Paaren 2»), with
	 * the period the clean-up gives every close since «alles übernehmen»
	 * (Thomas 17.12.2026, W-R (b)): at least 7 days without the filter, 30
	 * with ab_mcp_staging_backup_days 30, from the one source
	 * AB_MCP_Sync_Schema::kept_days() that keep_until() stores; the button
	 * is never the main button (ab-btn ab-btn--ghost).
	 * Sonst: the row claims a change on the live site that nobody made, a
	 * period that the clean-up does not give (red at e98b0721: «until 3
	 * more takeovers» alone, while Free keeps the backup of a takeover that
	 * does not finish 7 days), or no sentence and a bare ab-btn.
	 */
	public function testOnlyARowChangedOnBothSitesSaysSo(): void {
		$decide = array(
			'way'    => 'form',
			'form'   => str_repeat( 'a', 64 ),
			'effect' => array(
				'objects' => array( array( 'n' => 11, 'name' => 'Contact', 'fields' => array( 'gone' => 1 ) ) ),
				'images'  => array(),
				'out'     => array(),
			),
			'live'   => 0,
		);
		foreach ( array( array( 'changed', 'unchanged' ), array( 'unchanged', 'unchanged' ), array( 'unchanged', 'changed' ), array( 'changed', 'changed' ) ) as $sides ) {
			$both = array(
				'same'  => 0,
				'live'  => 0,
				'count' => 1,
				'rows'  => array(
					array(
						'n'        => 11,
						'kind'     => 'post',
						'subtype'  => 'page',
						'identity' => array( 'post_name' => 'contact' ),
						'why'      => 'choose',
						'sides'    => array(
							'staging' => $sides[0],
							'live'    => $sides[1],
						),
						'decide'   => $decide,
					),
				),
			);
			$html = AB_MCP_Transfer_View::html( self::view( self::entrance( array(), array( 'unpaired' => $both ) ) ) );
			$row  = self::row( $html, 11 );
			$said = implode( '/', $sides ) . ': ' . $row;
			self::assertStringContainsString( 'Put the version from the copy live', $row, $said );
			$r = 'The click replaces the version on the live site. The old version is kept for at least 7 days. Until then you can bring it back with Undo.';
			self::assertStringContainsString( $r, $row, $said );
			self::assertLessThan( strpos( $row, 'Put the version from the copy live' ), strpos( $row, $r ), 'Sentence R before the button: ' . $said );
			$buttons = self::xpath( $html )->query( '//*[@data-entry="11"]//button' );
			self::assertSame( 1, $buttons->length, $said );
			self::assertSame( 'ab-btn ab-btn--ghost', $buttons->item( 0 )->getAttribute( 'class' ), 'Never the main button: ' . $said );
			add_filter( \AB_MCP_Protected_Store::BACKUP_DAYS_FILTER, static fn(): int => 30 );
			$days = self::row( AB_MCP_Transfer_View::html( self::view( self::entrance( array(), array( 'unpaired' => $both ) ) ) ), 11 );
			unset( $GLOBALS['ab_test_filters'][ \AB_MCP_Protected_Store::BACKUP_DAYS_FILTER ] );
			self::assertStringContainsString( 'The click replaces the version on the live site. The old version is kept for at least 30 days. Until then you can bring it back with Undo.', $days, $said );
			self::assertStringNotContainsString( 'more takeovers', $days, $said );
			// The two sites hold the same by now: no colon without a list.
			$none = $both;
			$none['rows'][0]['decide']['effect']['objects'] = array();
			$bare = static fn( array $both ): string => self::row( AB_MCP_Transfer_View::html( self::view( self::entrance( array(), array( 'unpaired' => $both ) ) ) ), 11 );
			if ( array( 'changed', 'changed' ) === $sides ) {
				self::assertStringContainsString( 'This was changed on the copy and on the live site. It goes live only with the button here. This changes on the live site:1 detail is removed.' . $r, $row, $said );
				self::assertStringNotContainsString( 'Put this state live takes', $row, $said );
				self::assertStringContainsString( 'This was changed on the copy and on the live site. It goes live only with the button here.' . $r, $bare( $none ), $said );
				foreach ( array( &$both, &$none ) as &$one ) {
					$one['rows'][0]['decide']['conflict'] = true;
				}
				unset( $one );
				self::assertStringContainsString( 'This was changed on the copy and on the live site. Put this state live takes the version from the copy. This changes on the live site:1 detail is removed.' . $r, $bare( $both ), $said );
				self::assertStringContainsString( 'This was changed on the copy and on the live site. Put this state live takes the version from the copy.' . $r, $bare( $none ), $said );
				self::assertStringNotContainsString( 'only with the button', $bare( $both ), $said );
				continue;
			}
			self::assertStringNotContainsString( 'was changed on the copy and', $row, $said );
			self::assertStringNotContainsString( 'Put this state live takes', $row, $said );
			self::assertStringContainsString( 'This is different on the copy and on the live site, and AlphaBridge cannot tell where it was changed. It goes live only with the button here. This changes on the live site:1 detail is removed.' . $r, $row, $said );
			self::assertDoesNotMatchRegularExpression( '/\b(newer|older)\b/i', $row, $said );
			self::assertStringContainsString( 'AlphaBridge cannot tell for sure whether this is the same on the copy and on the live site. If the copy has the right version, put it live.' . $r, $bare( $none ), $said );
			self::assertStringNotContainsString( 'This is different', $bare( $none ), $said );
		}
	}

	/**
	 * Sentence R since «alles übernehmen» (Thomas 17.12.2026, W-R (b)): the
	 * days the row says are the days the close stores, from the one source.
	 * Prüft, for ab_mcp_staging_backup_days 0, 3, 12 and 30: the number in
	 * sentence R is ( keep_until() − the close ) / 86400 of a close made
	 * now, qualified or not, and never «more takeovers».
	 * Sonst: the period changed, the sentence not (red with a fixed 7 or
	 * UNQUALIFIED_DAYS in replaces_html(): 12 and 30 say 7; red at 2a2b886a:
	 * 0 and 3 say «until 3 more takeovers», 3 says 3 days for a period of 7).
	 */
	public function testSentenceRNamesTheDaysTheCloseStores(): void {
		$now = 1800000000;
		foreach ( array( 0, 3, 12, 30 ) as $filter ) {
			add_filter( \AB_MCP_Protected_Store::BACKUP_DAYS_FILTER, static fn(): int => $filter );
			$row  = self::row( self::conflict_html( array() ), 11 );
			$days = \AB_MCP_Protected_Store::backup_days();
			unset( $GLOBALS['ab_test_filters'][ \AB_MCP_Protected_Store::BACKUP_DAYS_FILTER ] );
			self::assertSame( $filter, $days );
			self::assertSame( 1, preg_match( '/The old version is kept for at least (\d+) days?\. Until then/', $row, $said ), $filter . ': ' . $row );
			foreach ( array( true, false ) as $qualified ) {
				self::assertSame( intdiv( \AB_MCP_Sync_Schema::keep_until( $now, $qualified, $days ) - $now, 86400 ), (int) $said[1], 'Filter ' . $filter . ( $qualified ? ', qualified' : ', unqualified' ) );
			}
			self::assertStringNotContainsString( 'more takeover', $row, 'Filter ' . $filter );
		}
	}

	/** The HTML of the page with one conflict (entry 11) whose decide is $decide over a form with no effect. */
	private static function conflict_html( array $decide ): string {
		$decide += array(
			'way'    => 'form',
			'form'   => str_repeat( 'a', 64 ),
			'effect' => array(
				'objects' => array(),
				'images'  => array(),
				'out'     => array(),
			),
		);
		$both    = array(
			'same'  => 0,
			'live'  => 0,
			'count' => 1,
			'rows'  => array(
				array(
					'n'        => 11,
					'kind'     => 'post',
					'subtype'  => 'page',
					'identity' => array( 'post_name' => 'contact' ),
					'why'      => 'choose',
					'sides'    => array(
						'staging' => 'changed',
						'live'    => 'changed',
					),
					'decide'   => $decide,
				),
			),
		);
		return AB_MCP_Transfer_View::html( self::view( self::entrance( array(), array( 'unpaired' => $both ) ) ) );
	}

	/**
	 * PA-10 of «Datum». Prüft, on the row of a conflict with its button:
	 * (a) with a date of both sites, the date of the live site as before
	 * and below it «Last changed on the staging site: %s.», never the word
	 * newer or older; (b) without a date of staging (0, or none in the
	 * decide), the date of the live site only and no sentence of staging,
	 * not one with an empty date; (c) the title of the page with markup,
	 * on staging and the live title in sentence R, stays text. The button
	 * stays ab-btn ab-btn--ghost after sentence R in each.
	 * Sonst: (a) the row without the sentence of staging; (b) a sentence of
	 * staging with an empty date; (c) the markup as HTML (red without
	 * esc_html in replaces_html()).
	 */
	public function testAConflictRowGivesTheDateOfStagingBelowThatOfLiveAndNeverWhichIsNewer(): void {
		$live    = 1765000000;
		$staging = 1765090000;
		$says    = static function ( int $at, string $site ): string {
			return 'Last changed on the ' . $site . ': ' . wp_date( 'Y-m-d H:i', $at ) . '.';
		};
		$ghost   = static function ( string $html, string $said ): string {
			$buttons = self::xpath( $html )->query( '//*[@data-entry="11"]//button' );
			self::assertSame( 1, $buttons->length, $said );
			self::assertSame( 'ab-btn ab-btn--ghost', $buttons->item( 0 )->getAttribute( 'class' ), 'Never the main button: ' . $said );
			$row = self::row( $html, 11 );
			self::assertMatchesRegularExpression( '#The click replaces the version on the live site.*Put the version from the copy live$#', $row, 'Sentence R before the button: ' . $said );
			return $row;
		};

		// (a) Both dates: live as before, staging below it, no judgement.
		$html = self::conflict_html(
			array(
				'live'    => $live,
				'staging' => $staging,
			)
		);
		$row  = $ghost( $html, '(a)' );
		self::assertStringContainsString( $says( $live, 'live site' ), $row, '(a) ' . $row );
		self::assertStringContainsString( $says( $staging, 'copy' ), $row, '(a) ' . $row );
		self::assertLessThan( strpos( $row, $says( $staging, 'copy' ) ), strpos( $row, $says( $live, 'live site' ) ), '(a) Staging below live: ' . $row );
		self::assertLessThan( strpos( $row, 'The click replaces' ), strpos( $row, $says( $staging, 'copy' ) ), '(a) Both before sentence R: ' . $row );
		self::assertDoesNotMatchRegularExpression( '/\b(newer|older)\b/i', $row, '(a) ' . $row );

		// (b) No date of staging: only that of live, no empty sentence.
		foreach ( array( '0' => array( 'staging' => 0 ), 'none' => array() ) as $case => $without ) {
			$row = $ghost( self::conflict_html( array( 'live' => $live ) + $without ), '(b) ' . $case );
			self::assertStringContainsString( $says( $live, 'live site' ), $row, '(b) ' . $case . ': ' . $row );
			self::assertStringNotContainsString( 'Last changed on the staging site', $row, '(b) ' . $case . ': ' . $row );
			self::assertDoesNotMatchRegularExpression( '/site:\s*\./', $row, '(b) ' . $case . ': ' . $row );
			self::assertDoesNotMatchRegularExpression( '/\b(newer|older)\b/i', $row, '(b) ' . $case . ': ' . $row );
		}

		// (c) A title with markup stays text, next to both dates.
		$html = self::conflict_html(
			array(
				'live'    => $live,
				'staging' => $staging,
				'effect'  => array(
					'objects' => array(
						array(
							'n'          => 11,
							'name'       => 'Kontakt <b>neu</b>',
							'live_title' => '<img src=x onerror=alert(1)>Impressum',
						),
					),
					'images'  => array(),
					'out'     => array(),
				),
			)
		);
		$row  = $ghost( $html, '(c)' );
		self::assertStringContainsString( 'Kontakt <b>neu</b>', $row, '(c) The name as text: ' . $row );
		self::assertStringContainsString( 'the page “<img src=x onerror=alert(1)>Impressum”', $row, '(c) ' . $row );
		self::assertStringContainsString( $says( $staging, 'copy' ), $row, '(c) ' . $row );
		self::assertSame( 0, self::xpath( $html )->query( '//*[@data-entry="11"]//img | //*[@data-entry="11"]//b' )->length, '(c) No markup of the titles as HTML.' );
		self::assertStringContainsString( '&lt;img src=x onerror=alert(1)&gt;Impressum', $html );
		self::assertStringContainsString( 'Kontakt &lt;b&gt;neu&lt;/b&gt;', $html );
	}

	/**
	 * B2 of the Behebung at the end of «Paaren 2». Prüft: with 21 pages
	 * changed on both sites, the row after the first 20 (its decide refused,
	 * later) says that it gets its button once a page above is decided,
	 * taken over or its pair discarded, and fetching again (T1); it never asks to
	 * take the pages above over first, which would write over their live
	 * versions. A piece of the list without a conflict keeps its sentence
	 * (testAfterTheFirstFiftyFetchingBringsTheNextAndThePageAfterPointsToTheFirst).
	 * Sonst (red at e98b0721): «Take over the pages on the first page first»
	 * on the 21st conflict.
	 */
	public function testTheRowAfterTheFirstTwentyConflictsWaitsForTheDecisionsAbove(): void {
		$rows = array();
		for ( $n = 1; $n <= 21; $n++ ) {
			$rows[] = array(
				'n'        => $n,
				'kind'     => 'post',
				'subtype'  => 'page',
				'identity' => array( 'post_name' => 'seite-' . $n ),
				'why'      => 'choose',
				'sides'    => array(
					'staging' => 'changed',
					'live'    => 'changed',
				),
				'decide'   => $n <= 20
					? array(
						'way'    => 'form',
						'form'   => str_repeat( 'a', 64 ),
						'effect' => array(
							'objects' => array(),
							'images'  => array(),
							'out'     => array(),
						),
						'live'   => 0,
					)
					: array(
						'way'     => 'refused',
						'refused' => array(
							'code' => 'ab_mcp_sync_push_packages',
							'text' => '',
							'way'  => true,
						),
						'later'   => true,
					),
			);
		}
		$both = array(
			'same'  => 0,
			'live'  => 0,
			'count' => 21,
			'rows'  => $rows,
		);
		$html = AB_MCP_Transfer_View::html( self::view( self::entrance( array(), array( 'unpaired' => $both ) ) ) );
		$row  = self::row( $html, 21 );
		self::assertStringNotContainsString( 'Put the version from the copy live', $row, 'No button: ' . $row );
		self::assertStringContainsString( 'This gets its button once you have decided the ones above and clicked Put this state live again.', $row );
		self::assertMatchesRegularExpression( self::WAY, $row );
		self::assertStringContainsString( 'Put the version from the copy live', self::row( $html, 20 ), 'The 20th has its button.' );
	}

	/** The general sentence of a piece that stays behind (7), and the ways of the two with a reason of their own. */
	private const STAYS = 'This page does not go live with the click, because it contains something a click does not take over. The other changes are not affected. Please add or change this page directly on the live site.';
	private const ADDRESS = ' Its address "team" is not free there, perhaps because an image or something in the trash already has it. Please give it another address on the copy, then click Put this state live again.';

	private const APART = 'The copy and the live site read the field “hero” of Advanced Custom Fields differently, so this stays on the copy. Bring AlphaBridge to the same version on both sites. If it is the same already: Advanced Custom Fields must be active on both sites, with the same field group: export it under ACF → Tools on the site where it is up to date (usually the copy) and import it on the other one. The import replaces the group there, so if it has changes of its own, export it first. Then click Put this state live again.';

	private const ELSEWHERE = 'This file does not go live with the click, because a plugin on one of the two sites decides where uploads are kept. Upload it on the live site yourself, the same way as on the copy, and change the page it belongs to there as well.';

	/** Why a piece stays (its lock and the facts of it), whether it is new, and the sentence of its row. */
	public static function reasons(): array {
		$field = static fn( string $space ): array => array( 'lock' => 'post:field_unmapped', 'facts' => array( 'field' => 'hero', 'space' => $space ) );
		$slug  = array( 'lock' => 'post:slug_collision', 'facts' => array( 'slug' => 'team' ) );
		return array(
			'the address, on the live site'      => array( $slug, false, '"About us" was not changed on the live site.' . self::ADDRESS ),
			'the address, new'                   => array( $slug, true, '"About us" is not on the live site yet.' . self::ADDRESS ),
			'no address at all'                  => array( array( 'facts' => array() ) + $slug, false, self::STAYS ),
			'a field that names a page or image' => array( $field( 'post' ), false, '"About us" was not changed on the live site. Its field "hero" could point to the wrong image or page there, so everything stayed as it is. Please make this change directly on the live site.' ),
			'the field of a new page'            => array( $field( 'post' ), true, self::STAYS ),
			'a field that names a category'      => array( $field( 'term' ), false, self::STAYS ),
			'a field that names nothing'         => array( $field( '' ), false, self::STAYS ),
			'a field a rule protects'            => array( array( 'lock' => '*:meta_refused', 'facts' => array( 'field' => 'hero', 'space' => '' ) ), false, '"About us" was not changed on the live site. A plugin there protects the field "hero", so everything stayed as it is. Please make this change directly on the live site.' ),
			'such a field of a new page'         => array( array( 'lock' => '*:meta_refused', 'facts' => array( 'field' => 'hero', 'space' => '' ) ), true, self::STAYS ),
			'a rule, and no field to name'       => array( array( 'lock' => '*:meta_refused', 'facts' => array() ), false, self::STAYS ),
			'a field of ACF by its label'        => array( array( 'lock' => '*:meta_refused', 'facts' => array( 'field' => 'hero', 'space' => '', 'label' => 'Main <image>' ) ), false, '"About us" was not changed on the live site. A plugin there protects the field "Main <image>", so everything stayed as it is. Please make this change directly on the live site.' ),
			'a field of ACF read apart'          => array( array( 'lock' => '*:possible_reference', 'facts' => array( 'field' => 'hero', 'space' => 'post', 'apart' => '1' ) ), false, self::APART ),
			'a field read apart, a new page'     => array( array( 'lock' => '*:meta_without_rule', 'facts' => array( 'field' => 'hero', 'space' => '', 'apart' => '1' ) ), true, self::APART ),
			'any other lock'                     => array( array( 'lock' => '*:meta_without_rule', 'facts' => array() ), false, self::STAYS ),
			'an image of it stays'               => array( array(), false, self::STAYS ),
			'an image kept in another place'     => array( array( 'lock' => 'attachment:uploads_by_code', 'facts' => array( 'cause' => 'filter:upload_dir' ) ), true, self::ELSEWHERE ),
			'a page that shows such an image'    => array( array( 'lock' => 'attachment:uploads_by_code', 'facts' => array() ), true, self::STAYS ),
		);
	}

	/**
	 * «klick-rest-geht-live», the sentences 3b, 5 and 7. Prüft, for each
	 * reason a piece stays behind: its row says that sentence and nothing
	 * else, without a button, after its run as after a new fetching, and so
	 * does the row of a page changed on both sites; the message after the
	 * button of the row says it too, with the name where the sentence has
	 * none. Never that the takeover stopped before its end, nor to fetch again.
	 * Sonst: a page is told to be fetched again, which brings the same
	 * refusal, or it reads a reason that is not its own.
	 */
	#[DataProvider( 'reasons' )]
	public function testAPieceThatStaysSaysWhyAndNothingElse( array $why, bool $new, string $says ): void {
		$held = array( 'code' => 'ab_mcp_sync_locked', 'text' => '', 'why' => $why, 'way' => null );
		$over = array( 'title' => 'About us', 'action' => $new ? 'create' : 'take_over', 'refused' => $held );
		foreach ( array( null, self::shown_result( 'closed', array( 'written' => array() ) ) ) as $result ) {
			$in   = self::entrance( array( self::piece( 4, $over + array( 'result' => $result ) ) ) );
			$html = AB_MCP_Transfer_View::html( self::view( $in ) );
			self::assertSame( 'About us Page · ' . ( $new ? 'new' : 'changed' ) . $says, self::row( $html, 4 ) );
			self::assertSame( array(), self::forms( $html ) );
		}
		$run  = array( 'run_id' => 7, 'state' => 'closed_aborted', 'plan' => array( 'report_id' => 'r1', 'selection' => array( 'single_item' => 4 ) ) );
		$said = new \ReflectionMethod( AB_MCP_Transfer_View::class, 'said_html' );
		$text = self::text( $said->invoke( null, self::view( $in, array( 'run' => array( 'run' => $run ), 'outcome' => array( 'ok' => true, 'text' => 'Closed.' ) ) ), $in ) );
		self::assertSame( ( in_array( $says, array( self::STAYS, self::APART, self::ELSEWHERE ), true ) ? 'About us ' : '' ) . $says, $text );
		if ( ! $new ) {
			$row = self::conflict_html( array( 'way' => 'refused', 'form' => null, 'refused' => $held, 'effect' => array( 'objects' => array( array( 'n' => 11, 'name' => 'About us' ) ) ) ) );
			self::assertSame( 'About us Page' . $says, self::row( $row, 11 ) );
		}
	}
}

/** An entrance of «Put this state live» (AB_MCP_Put_Live::admit()) that lists nothing: what the page says where one is there. */
final class StagingPieceRowsTestEntrance {
	public static function names( $report_id ) {
		return null;
	}

	public static function listed( $in ) {
		return null;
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
