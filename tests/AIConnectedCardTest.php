<?php
/**
 * The card «Is your AI connected?» and the bar that says which site this
 * is (V, part 1; decisions Thomas 18.12.2026 16:05:22, 16:06:35, 16:09:55
 * and 20:55:34 «1a dann zu zwei, mach einfach a»; the wording of the card
 * after the Steuerung, 20:4x).
 *
 * What must hold:
 *
 * - R1 (H1): without a connection the row of this site is grey, says «Not
 *   connected yet» and leads with «connect below» to #ab-connect; with a
 *   valid one it is green, says «Connected» and «Not used yet» or «Last
 *   used …», and «this site». An expired connection, one whose account is
 *   gone and one with an unknown scope make nothing green: for every such
 *   entry the measure judges as verify_token() lets it in. A connection
 *   with scope read never writes; content and full write only with write
 *   access on. The card says nothing of reading and changing. On a copy
 *   only what was made or used there since its role was confirmed counts
 *   (PA1): (a) the connections it carries from its live site do not, (b)
 *   one used on the copy since does. Nothing is stamped or removed.
 * - R5 (H4): the bar says «Live site · your visitors see this site» on a
 *   confirmed production site and «Staging copy · changes here are not
 *   live» on a confirmed staging site, above the heading of both pages and
 *   after the notices; no bar while the role is open, with or without a
 *   hint of a copy (PA3). There the card says «This site» and «Staging: not
 *   set up» with the way to «Staging», never «Live site» or «No staging
 *   copy yet». The button to the other site is a link into a new tab to its
 *   page «AI Connection», with no other parameter. «Make a staging copy» in
 *   the card is a link to «Staging», no form. On a staging site the row of
 *   the live site says sentence 19 without a dot (F1 A).
 * - T6: the card stands once, as the first card, before the switch, with
 *   the id ab-connected; in part 1 it holds no form and no button.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use PHPUnit\Framework\TestCase;
use AB_MCP_Admin;
use AB_MCP_Auth;
use AB_MCP_Settings;
use AB_MCP_Site_Mode;
use AB_MCP_Staging;
use AB_MCP_Tool_Registry;
use DOMDocument;
use DOMElement;
use DOMXPath;

require_once __DIR__ . '/../includes/class-page-cache.php';
require_once __DIR__ . '/../includes/class-preview-protection.php';
require_once __DIR__ . '/../includes/tools/class-tools-staging.php';
require_once __DIR__ . '/sync-run-stubs.php';
// The sentences of fetching (said()): the row of the copy says the one of a
// pair without a confirmed key.
require_once __DIR__ . '/../includes/sync/class-sync-pickup.php';

final class AIConnectedCardTest extends TestCase {

	const LIVE_BAR    = 'Live site · your visitors see this site';
	const STAGING_BAR = 'Staging copy · changes here are not live';

	/** Sentence 19, the row of the live site on a staging site. */
	const SHOWN_THERE = 'Shown on the live site: open it to see whether your AI is connected there.';

	const LIVE    = 'https://www.example.com';
	const STAGING = 'https://staging.example.com';

	protected function setUp(): void {
		ab_test_reset();
		ab_test_add_user( 3 );
		ab_test_add_user( 4 );
		$GLOBALS['ab_test_current_user'] = 3;
		$GLOBALS['ab_test_can']          = static fn( string $cap ): bool => 'manage_options' === $cap;
	}

	protected function tearDown(): void {
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
	}

	/* ------------------------------------------------------------ helpers */

	private static function registry(): AB_MCP_Tool_Registry {
		$r = new AB_MCP_Tool_Registry();
		$r->set_current_group( 'content', 'Posts & Pages' );
		$r->register( 'wp_list_posts', array( 'description' => 'List posts.' ) );
		return $r;
	}

	private static function page(): string {
		ob_start();
		( new AB_MCP_Admin( self::registry() ) )->render();
		return (string) ob_get_clean();
	}

	/** The page «Staging», with the stand-in of the database its section «Takeover» reads where the role is confirmed. */
	private static function staging_page(): string {
		$GLOBALS['wpdb'] = new \AbTestSyncWpdb();
		ob_start();
		try {
			( new AB_MCP_Admin( self::registry() ) )->render_staging();
		} finally {
			$html = (string) ob_get_clean();
			unset( $GLOBALS['wpdb'] );
		}
		return $html;
	}

	private static function xpath( string $html ): DOMXPath {
		$doc = new DOMDocument();
		$doc->loadHTML( '<!doctype html><meta charset="utf-8"><body>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		return new DOMXPath( $doc );
	}

	private static function text( ?\DOMNode $node ): string {
		return null === $node ? '' : trim( (string) preg_replace( '/\s+/u', ' ', $node->textContent ) );
	}

	/** This site as the production site, paired with $partner unless ''. */
	private static function production( string $partner = '' ): void {
		self::assertIsArray( AB_MCP_Staging::save( AB_MCP_Staging::ROLE_PRODUCTION, $partner, null, 3, AB_MCP_Staging::SOURCE_FORM ) );
	}

	/** This site as the staging site, paired with $partner unless ''. */
	private static function staging( string $partner = '' ): void {
		self::assertIsArray( AB_MCP_Staging::save( AB_MCP_Staging::ROLE_STAGING, $partner, null, 3, AB_MCP_Staging::SOURCE_FORM ) );
	}

	/** One stored connection of user 4, changed by $over (a null value removes the field); its token. */
	private static function connection( array $over = array(), string $scope = 'full' ): string {
		$token  = AB_MCP_Settings::add_token( 4, 'Claude', $scope );
		$tokens = AB_MCP_Settings::get_tokens();
		$last   = count( $tokens ) - 1;
		foreach ( $over as $field => $value ) {
			if ( null === $value ) {
				unset( $tokens[ $last ][ $field ] );
			} else {
				$tokens[ $last ][ $field ] = $value;
			}
		}
		update_option( AB_MCP_Settings::OPT_TOKENS, $tokens );
		return $token;
	}

	/** The card on «AI Connection». */
	private static function card( DOMXPath $x ): DOMElement {
		$card = $x->query( '//section[@id="ab-connected"]' );
		self::assertSame( 1, $card->length, 'The card once.' );
		return $card->item( 0 );
	}

	/** The rows of the card, each as name, word, small line, side, whether a dot stands and its tone. */
	private static function rows( DOMXPath $x ): array {
		$out = array();
		foreach ( $x->query( './/li[contains(@class, "ab-linked__row")]', self::card( $x ) ) as $li ) {
			$dot   = $x->query( './/*[contains(@class, "ab-linked__dot")]', $li )->item( 0 );
			$out[] = array(
				'name'  => self::text( $x->query( './/*[@class="ab-linked__name"]', $li )->item( 0 ) ),
				'word'  => self::text( $x->query( './/*[@class="ab-linked__word"]', $li )->item( 0 ) ),
				'small' => self::text( $x->query( './/*[@class="ab-linked__small"]', $li )->item( 0 ) ),
				'side'  => self::text( $x->query( './/*[contains(@class, "ab-linked__side")]', $li )->item( 0 ) ),
				'dot'   => null === $dot ? '' : ( $dot instanceof DOMElement && 'true' === $dot->getAttribute( 'aria-hidden' ) ? (string) preg_replace( '/^.*ab-linked__dot--(\w+).*$/', '$1', $dot->getAttribute( 'class' ) ) : 'not hidden' ),
				'el'    => $li,
			);
		}
		return $out;
	}

	/** The row with this name. */
	private static function own_row( DOMXPath $x, string $name ): array {
		foreach ( self::rows( $x ) as $row ) {
			if ( $name === $row['name'] ) {
				return $row;
			}
		}
		self::fail( 'No row ' . $name . '.' );
	}

	/** The bar of a page: its text, or null where there is none. */
	private static function bar( string $html ): ?string {
		$bar = self::xpath( $html )->query( '//p[contains(concat(" ", normalize-space(@class), " "), " ab-where ")]' );
		self::assertLessThanOrEqual( 1, $bar->length, 'At most one bar.' );
		return 0 === $bar->length ? null : self::text( $bar->item( 0 ) );
	}

	/* ------------------------------------------------------- R1: the row */

	public function testWithoutAConnectionTheRowIsGreyAndLeadsToConnectBelow(): void {
		self::production();
		$row = self::own_row( self::xpath( self::page() ), 'Live site' );

		self::assertSame( 'off', $row['dot'], 'A grey dot, hidden from screen readers.' );
		self::assertSame( 'Not connected yet', $row['word'] );
		self::assertSame( '', $row['small'] );
		$x    = self::xpath( self::page() );
		$link = $x->query( './/a', self::own_row( $x, 'Live site' )['el'] );
		self::assertSame( 1, $link->length );
		self::assertSame( '#ab-connect', $link->item( 0 )->getAttribute( 'href' ) );
		self::assertSame( 'connect below', self::text( $link->item( 0 ) ) );
		self::assertSame( 1, $x->query( '//*[@id="ab-connect"]' )->length, 'The anchor is on the page.' );
	}

	public function testAValidConnectionIsGreenWithItsLastUseAndThisSite(): void {
		self::production();
		self::connection();
		$row = self::own_row( self::xpath( self::page() ), 'Live site' );

		self::assertSame( 'ok', $row['dot'] );
		self::assertSame( 'Connected', $row['word'] );
		self::assertSame( 'Not used yet', $row['small'] );
		self::assertSame( 'this site', $row['side'] );

		$used   = time() - 3600;
		$tokens = AB_MCP_Settings::get_tokens();
		$tokens[0]['last_used'] = $used;
		update_option( AB_MCP_Settings::OPT_TOKENS, $tokens );
		$html = self::page();
		self::assertSame( 'Last used ' . wp_date( 'Y-m-d H:i', $used ), self::own_row( self::xpath( $html ), 'Live site' )['small'] );
		$card = self::text( self::card( self::xpath( $html ) ) );
		foreach ( array( 'can read', 'change', 'Claude' ) as $not ) {
			self::assertStringNotContainsString( $not, $card, 'The card says what is measured, no app and nothing of reading or changing (PB1, F4 A).' );
		}
	}

	public function testExpiredGoneOrUnknownConnectionsMakeNothingGreen(): void {
		self::production();
		foreach ( array(
			'expired'        => array( 'expires' => time() - 10 ),
			'account gone'   => array( 'user_id' => 99 ),
			'unknown scope'  => array( 'scope' => 'everything' ),
			'no account id'  => array( 'user_id' => 0 ),
			'no hash'        => array( 'hash' => '' ),
		) as $case => $over ) {
			update_option( AB_MCP_Settings::OPT_TOKENS, array() );
			self::connection( $over );
			$row = self::own_row( self::xpath( self::page() ), 'Live site' );
			self::assertSame( 'off', $row['dot'], $case );
			self::assertSame( 'Not connected yet', $row['word'], $case );
			self::assertFalse( AB_MCP_Auth::connection_state()['connected'], $case );
		}
	}

	public function testTheMeasureJudgesEveryEntryAsVerifyTokenLetsItIn(): void {
		self::production();
		$cases = array(
			'valid'          => array( array(), true ),
			'no scope field' => array( array( 'scope' => null ), true ),
			'scope read'     => array( array( 'scope' => 'read' ), true ),
			'scope content'  => array( array( 'scope' => 'content' ), true ),
			'ends later'     => array( array( 'expires' => time() + 3600 ), true ),
			'expired'        => array( array( 'expires' => time() - 10 ), false ),
			'unknown scope'  => array( array( 'scope' => 'everything' ), false ),
			'account gone'   => array( array( 'user_id' => 99 ), false ),
			'no account id'  => array( array( 'user_id' => 0 ), false ),
			'no hash'        => array( array( 'hash' => '' ), false ),
		);
		foreach ( $cases as $case => list( $over, $want ) ) {
			update_option( AB_MCP_Settings::OPT_TOKENS, array() );
			$token    = self::connection( $over );
			$measured = AB_MCP_Auth::connection_state()['connected'];
			$before   = AB_MCP_Settings::get_tokens();
			self::assertSame( $want, $measured, $case );
			self::assertSame( false !== AB_MCP_Auth::verify_token( $token ), $measured, $case . ': as verify_token() lets it in.' );
			// The measure itself stamps nothing (verify_token() does).
			update_option( AB_MCP_Settings::OPT_TOKENS, $before );
			AB_MCP_Auth::connection_state();
			self::assertSame( $before, AB_MCP_Settings::get_tokens(), $case . ': the measure writes nothing.' );
		}
	}

	/**
	 * B8 of Codex at the end of V: a stored hash that is no whole SHA-256
	 * (cut, or of its length but not one) authenticates no one, and counts
	 * for nothing.
	 */
	public function testAHashThatIsNoWholeSha256MakesNothingGreen(): void {
		self::production();
		foreach ( array(
			'cut to 63'         => static fn( string $h ): string => substr( $h, 0, 63 ),
			'cut to 32'         => static fn( string $h ): string => substr( $h, 0, 32 ),
			'its length, no hex' => static fn( string $h ): string => str_repeat( 'z', 64 ),
		) as $case => $cut ) {
			update_option( AB_MCP_Settings::OPT_TOKENS, array() );
			$token             = self::connection();
			$tokens            = AB_MCP_Settings::get_tokens();
			$tokens[0]['hash'] = $cut( (string) $tokens[0]['hash'] );
			update_option( AB_MCP_Settings::OPT_TOKENS, $tokens );
			self::assertFalse( AB_MCP_Auth::connection_state()['connected'], $case );
			self::assertSame( 'Not connected yet', self::own_row( self::xpath( self::page() ), 'Live site' )['word'], $case );
			self::assertFalse( AB_MCP_Auth::verify_token( $token ), $case . ': verify_token() lets it not in.' );
		}
		// The counter-check: the whole hash counts.
		update_option( AB_MCP_Settings::OPT_TOKENS, array() );
		self::connection();
		self::assertTrue( AB_MCP_Auth::connection_state()['connected'] );
	}

	public function testReadNeverWritesAndContentOrFullOnlyWithWriteAccessOn(): void {
		self::production();
		self::connection( array(), 'read' );
		self::assertFalse( AB_MCP_Auth::connection_state()['writes'], 'read, write access off' );
		AB_MCP_Settings::set( AB_MCP_Site_Mode::KEY, AB_MCP_Site_Mode::FULL );
		self::assertTrue( AB_MCP_Auth::connection_state()['connected'] );
		self::assertFalse( AB_MCP_Auth::connection_state()['writes'], 'read, write access on' );

		foreach ( array( 'content' => array(), 'full' => array(), 'none' => array( 'scope' => null ) ) as $scope => $over ) {
			update_option( AB_MCP_Settings::OPT_TOKENS, array() );
			AB_MCP_Settings::set( AB_MCP_Site_Mode::KEY, AB_MCP_Site_Mode::READ );
			self::connection( $over, 'none' === $scope ? 'full' : $scope );
			self::assertFalse( AB_MCP_Auth::connection_state()['writes'], $scope . ', write access off' );
			AB_MCP_Settings::set( AB_MCP_Site_Mode::KEY, AB_MCP_Site_Mode::FULL );
			self::assertTrue( AB_MCP_Auth::connection_state()['writes'], $scope . ', write access on' );
		}
		// An expired writing connection beside a valid reading one: no writes.
		update_option( AB_MCP_Settings::OPT_TOKENS, array() );
		self::connection( array(), 'read' );
		self::connection( array( 'expires' => time() - 10 ), 'full' );
		self::assertSame( array( 'connected' => true, 'writes' => false, 'last_used' => 0 ), AB_MCP_Auth::connection_state() );
	}

	public function testLastUsedIsTheLatestOfTheCountedConnections(): void {
		self::production();
		$now = time();
		self::connection( array( 'last_used' => $now - 600 ) );
		self::connection( array( 'last_used' => $now - 60 ) );
		self::connection( array( 'last_used' => $now - 5, 'expires' => $now - 1 ) );
		self::assertSame( $now - 60, AB_MCP_Auth::connection_state()['last_used'], 'The expired one does not count.' );
	}

	/* ------------------------------------------- PA1: what a copy inherited */

	public function testOnACopyTheConnectionsOfTheLiveSiteDoNotCount(): void {
		self::staging( self::LIVE );
		$at = AB_MCP_Staging::record()['role']['at'];
		self::assertGreaterThan( 0, $at );

		// (a) Made and used on the live site before the copy: not connected.
		self::connection( array( 'created' => $at - 86400, 'last_used' => $at - 3600 ) );
		$before = AB_MCP_Settings::get_tokens();
		self::assertSame( array( 'connected' => false, 'writes' => false, 'last_used' => 0 ), AB_MCP_Auth::connection_state() );
		$row = self::own_row( self::xpath( self::page() ), 'Staging copy' );
		self::assertSame( 'off', $row['dot'] );
		self::assertSame( 'Not connected yet', $row['word'] );
		self::assertSame( 'connect below', $row['side'] );
		self::assertSame( $before, AB_MCP_Settings::get_tokens(), 'Nothing removed or stamped.' );

		// (b) Used on the copy since: connected.
		$tokens                 = AB_MCP_Settings::get_tokens();
		$tokens[0]['last_used'] = $at + 60;
		update_option( AB_MCP_Settings::OPT_TOKENS, $tokens );
		self::assertSame( array( 'connected' => true, 'writes' => false, 'last_used' => $at + 60 ), AB_MCP_Auth::connection_state() );
		$row = self::own_row( self::xpath( self::page() ), 'Staging copy' );
		self::assertSame( 'ok', $row['dot'] );
		self::assertSame( 'Connected', $row['word'] );

		// Made on the copy since, not used yet: connected, «Not used yet».
		update_option( AB_MCP_Settings::OPT_TOKENS, array() );
		self::connection( array( 'created' => $at + 30 ) );
		self::assertSame( array( 'connected' => true, 'writes' => false, 'last_used' => 0 ), AB_MCP_Auth::connection_state() );
		self::assertSame( 'Not used yet', self::own_row( self::xpath( self::page() ), 'Staging copy' )['small'] );
	}

	public function testOnACopyWithoutTheTimeOfItsRoleNothingCounts(): void {
		self::staging( self::LIVE );
		$raw                = AB_MCP_Settings::get( AB_MCP_Staging::KEY, array() );
		$raw['role']['at']  = 0;
		AB_MCP_Settings::set( AB_MCP_Staging::KEY, $raw );
		self::assertSame( AB_MCP_Staging::ROLE_STAGING, AB_MCP_Staging::role() );
		self::connection( array( 'created' => time() + 60, 'last_used' => time() + 60 ) );
		self::assertFalse( AB_MCP_Auth::connection_state()['connected'] );
	}

	public function testOnALiveSiteOrWithTheRoleOpenEveryValidConnectionCounts(): void {
		self::connection( array( 'created' => 1000, 'last_used' => 2000 ) );
		self::assertSame( array( 'connected' => true, 'writes' => false, 'last_used' => 2000 ), AB_MCP_Auth::connection_state(), 'Role open.' );
		self::production( self::STAGING );
		self::assertSame( array( 'connected' => true, 'writes' => false, 'last_used' => 2000 ), AB_MCP_Auth::connection_state(), 'Production site.' );
	}

	/**
	 * A2 of Codex at the end of V: a connection made (or renewed) over ajax
	 * on this page brings the row of this site as measured now, which
	 * admin.js puts in the card without a reload (a reload would hide the
	 * secret shown once). The row carries its mark data-ab-own.
	 */
	public function testAConnectionMadeOnThePageBringsTheOwnRowMeasuredAgain(): void {
		foreach ( array( 'production' => 'Live site', 'staging' => 'Staging copy', 'open' => 'This site' ) as $role => $name ) {
			ab_test_reset();
			ab_test_add_user( 3 );
			ab_test_add_user( 4 );
			$GLOBALS['ab_test_current_user'] = 3;
			$GLOBALS['ab_test_can']          = static fn( string $cap ): bool => 'manage_options' === $cap;
			if ( 'production' === $role ) {
				self::production();
			} elseif ( 'staging' === $role ) {
				self::staging( self::LIVE );
				// The role confirmed a minute ago: a connection made now counts there (PA1).
				$raw               = AB_MCP_Settings::get( AB_MCP_Staging::KEY, array() );
				$raw['role']['at'] = time() - 60;
				AB_MCP_Settings::set( AB_MCP_Staging::KEY, $raw );
			}
			$x   = self::xpath( self::page() );
			$own = $x->query( '//section[@id="ab-connected"]//li[@data-ab-own]' );
			self::assertSame( 1, $own->length, $role . ': the row of this site carries the mark, once.' );
			self::assertSame( $name, self::text( $x->query( './/*[@class="ab-linked__name"]', $own->item( 0 ) )->item( 0 ) ), $role );

			$_POST = array(
				'user_id' => '3',
				'scope'   => 'full',
			);
			$made = self::ajax( 'ajax_create_token' );
			$row  = self::own_of( (string) ( $made['own'] ?? '' ) );
			self::assertSame( array( $name, 'ok', 'Connected', 'Not used yet' ), array( $row['name'], $row['dot'], $row['word'], $row['small'] ), $role . ': green at once.' );
			self::assertSame( $row['html'], self::own_of( self::page(), true )['html'], $role . ': the row the page draws now.' );

			$_POST   = array( 'hash' => (string) $made['hash'] );
			$renewed = self::ajax( 'ajax_rotate_token' );
			self::assertSame( 'Connected', self::own_of( (string) ( $renewed['own'] ?? '' ) )['word'], $role . ': and after a renewal.' );
		}
	}

	/** The payload of an ajax handler of the connections. */
	private static function ajax( string $handler ): array {
		try {
			( new AB_MCP_Admin( self::registry() ) )->$handler();
		} catch ( \AbTestJsonExit $exit ) {
			self::assertSame( 200, $exit->status, wp_json_encode( $exit->payload ) );
			return (array) $exit->payload;
		} finally {
			$_POST = array();
		}
		self::fail( 'The handler ended without its JSON.' );
	}

	/** The row with the mark data-ab-own in $html (a row alone, or the page): its words and its markup. */
	private static function own_of( string $html, bool $page = false ): array {
		$x  = self::xpath( $page ? $html : '<ul>' . $html . '</ul>' );
		$li = $x->query( '//li[@data-ab-own]' );
		self::assertSame( 1, $li->length, 'One row of this site: ' . $html );
		$el  = $li->item( 0 );
		$dot = $x->query( './/*[contains(@class, "ab-linked__dot")]', $el )->item( 0 );
		return array(
			'name'  => self::text( $x->query( './/*[@class="ab-linked__name"]', $el )->item( 0 ) ),
			'dot'   => $dot instanceof DOMElement ? (string) preg_replace( '/^.*ab-linked__dot--(\w+).*$/', '$1', $dot->getAttribute( 'class' ) ) : '',
			'word'  => self::text( $x->query( './/*[@class="ab-linked__word"]', $el )->item( 0 ) ),
			'small' => self::text( $x->query( './/*[@class="ab-linked__small"]', $el )->item( 0 ) ),
			'html'  => $el->ownerDocument->saveHTML( $el ),
		);
	}

	/* -------------------------------------------------------- R5: the bar */

	public function testTheBarSaysWhichSiteThisIsAboveTheHeadingOfBothPages(): void {
		AB_MCP_Settings::set( AB_MCP_Settings::KEY_MODE_NOTICE, true );
		foreach ( array(
			self::LIVE_BAR    => static fn() => self::production(),
			self::STAGING_BAR => static fn() => self::staging(),
		) as $want => $confirm ) {
			$confirm();
			foreach ( array( 'AI Connection' => self::page(), 'Staging' => self::staging_page() ) as $name => $html ) {
				self::assertSame( $want, self::bar( $html ), $name );
				$x   = self::xpath( $html );
				$bar = $x->query( '//p[contains(@class, "ab-where")]' )->item( 0 );
				self::assertSame( 'h1', $x->query( './following-sibling::*[1]', $bar )->item( 0 )->nodeName, $name . ': right before the heading.' );
				self::assertSame( $name, self::text( $x->query( '//h1' )->item( 0 ) ) );
				self::assertSame( 'true', $x->query( './/*[contains(@class, "ab-where__dot")]', $bar )->item( 0 )->getAttribute( 'aria-hidden' ), $name . ': the dot is not the only word.' );
			}
			$html = self::page();
			self::assertLessThan( strpos( $html, 'class="ab-where' ), strpos( $html, 'ab-mode-notice' ), 'After the notices on «AI Connection».' );
		}
	}

	public function testWithTheRoleOpenThereIsNoBarWithOrWithoutAHintOfACopy(): void {
		$GLOBALS['ab_test_home'] = self::LIVE;
		self::assertSame( array(), AB_MCP_Staging::suggestion()['hints'], 'No hint.' );
		self::assertNull( self::bar( self::page() ) );
		self::assertNull( self::bar( self::staging_page() ) );

		$GLOBALS['ab_test_home'] = self::STAGING;
		self::assertNotSame( array(), AB_MCP_Staging::suggestion()['hints'], 'A hint of a copy.' );
		self::assertNull( self::bar( self::page() ) );
		self::assertNull( self::bar( self::staging_page() ) );
	}

	/* ------------------------------------------------ R5: the other row */

	public function testWithTheRoleOpenTheCardSaysThisSiteAndStagingNotSetUp(): void {
		foreach ( array( self::LIVE, self::STAGING ) as $home ) {
			$GLOBALS['ab_test_home'] = $home;
			$x    = self::xpath( self::page() );
			$rows = self::rows( $x );
			self::assertSame( array( 'This site', 'Staging: not set up' ), array_column( $rows, 'name' ), $home );
			self::assertSame( 'Not connected yet', $rows[0]['word'] );
			$link = $x->query( './/a', $rows[1]['el'] );
			self::assertSame( 1, $link->length );
			self::assertSame( 'https://example.test/wp-admin/admin.php?page=alphabridge-staging', $link->item( 0 )->getAttribute( 'href' ), 'The way to «Staging».' );
			self::assertSame( 'Set up staging', self::text( $link->item( 0 ) ) );
			$card = self::text( self::card( $x ) );
			self::assertStringNotContainsString( 'Live site', $card, 'Never «Live site» from a guess.' );
			self::assertStringNotContainsString( 'No staging copy yet', $card );
		}
		self::connection();
		$row = self::rows( self::xpath( self::page() ) )[0];
		self::assertSame( array( 'ok', 'Connected', '' ), array( $row['dot'], $row['word'], $row['side'] ), '«This site» says it once.' );
	}

	public function testOnALiveSiteWithoutACopyTheRowLeadsToStagingWithALink(): void {
		self::production();
		$x    = self::xpath( self::page() );
		$rows = self::rows( $x );
		self::assertSame( array( 'Staging copy', 'Live site' ), array_column( $rows, 'name' ) );
		self::assertSame( array( 'off', 'No staging copy yet' ), array( $rows[0]['dot'], $rows[0]['word'] ) );
		$link = $x->query( './/a', $rows[0]['el'] );
		self::assertSame( 1, $link->length );
		self::assertSame( 'Make a staging copy', self::text( $link->item( 0 ) ) );
		self::assertSame( 'https://example.test/wp-admin/admin.php?page=alphabridge-staging', $link->item( 0 )->getAttribute( 'href' ) );
		self::assertSame( 0, $x->query( './/form | .//button', self::card( $x ) )->length, 'A link, never a form: the box before the copy stays on «Staging».' );
	}

	public function testOnALiveSiteWithACopyTheRowIsNotCheckedYet(): void {
		self::production( self::STAGING );
		$x   = self::xpath( self::page() );
		$row = self::rows( $x )[0];
		self::assertSame( array( 'Staging copy', 'off', 'Not checked yet.' ), array( $row['name'], $row['dot'], $row['word'] ) );
		self::assertSame( \AB_MCP_Sync_Pickup::said( 'anchor' )->get_error_message(), $row['small'], 'Its key is not confirmed: the sentence of that case, with its way to «Staging».' );
		self::assertSame( 0, $x->query( './/form | .//button', self::card( $x ) )->length );
	}

	public function testOnAStagingSiteTheLiveRowHasNoDotAndOpensTheLiveSite(): void {
		self::staging( self::LIVE );
		$x    = self::xpath( self::page() );
		$rows = self::rows( $x );
		self::assertSame( array( 'Staging copy', 'Live site' ), array_column( $rows, 'name' ) );
		self::assertSame( '', $rows[1]['dot'], 'No dot: this site does not know (F1 A).' );
		self::assertSame( '', $rows[1]['word'], 'No word of a state.' );
		self::assertSame( self::SHOWN_THERE, $rows[1]['small'] );

		$link = $x->query( './/a', $rows[1]['el'] );
		self::assertSame( 1, $link->length );
		$a = $link->item( 0 );
		self::assertSame( '_blank', $a->getAttribute( 'target' ) );
		self::assertStringContainsString( 'noopener', $a->getAttribute( 'rel' ) );
		self::assertStringStartsWith( 'Open the live site', self::text( $a ) );
		$url = wp_parse_url( $a->getAttribute( 'href' ) );
		self::assertSame( 'https', $url['scheme'] );
		self::assertSame( 'www.example.com', $url['host'] );
		self::assertSame( '/', $url['path'], 'Over the entry of the live site, wherever WordPress lies there.' );
		self::assertSame( 'ab_mcp_open=connection', $url['query'], 'Its page «AI Connection», no other parameter.' );
		self::assertSame( 'ab-connected', $url['fragment'], 'At «Is your AI connected?» there, which sentence 19 points to (Lead after part 1).' );

		// Without a pair: the sentence, no button.
		self::staging();
		$x    = self::xpath( self::page() );
		$rows = self::rows( $x );
		self::assertSame( self::SHOWN_THERE, $rows[1]['small'] );
		self::assertSame( 0, $x->query( './/a', $rows[1]['el'] )->length );
	}

	/* ----------------------------------------------------- T6: the place */

	public function testTheCardIsTheFirstCardOnceBeforeTheSwitchWithoutAForm(): void {
		foreach ( array( 'open' => static fn() => null, 'production' => static fn() => self::production( self::STAGING ), 'staging' => static fn() => self::staging( self::LIVE ) ) as $case => $set ) {
			$set();
			$html  = self::page();
			$x     = self::xpath( $html );
			$card  = self::card( $x );
			$first = $x->query( '//div[contains(@class, "ab-main")]/*[1]' )->item( 0 );
			self::assertSame( 'ab-connected', $first->getAttribute( 'id' ), $case . ': the first card.' );
			self::assertSame( 'section', $card->nodeName );
			self::assertStringContainsString( 'ab-card', $card->getAttribute( 'class' ) );
			self::assertSame( 'Is your AI connected?', self::text( $x->query( './/h2', $card )->item( 0 ) ), $case );
			self::assertLessThan( strpos( $html, 'id="ab-mode"' ), strpos( $html, 'id="ab-connected"' ), $case . ': before the switch.' );
			self::assertSame( 2, count( self::rows( $x ) ), $case . ': two rows.' );
			self::assertSame( 0, $x->query( './/form | .//button | .//input', $card )->length, $case . ': it only shows.' );
			self::assertSame( 0, $x->query( '//p[contains(@class, "ab-where")]//*[@id] | //section[@id="ab-connected"]//*[@id]' )->length, $case . ': no further id.' );
		}
	}
}
