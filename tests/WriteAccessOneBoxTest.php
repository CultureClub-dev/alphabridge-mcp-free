<?php
/**
 * One box before write access goes on (O1, H1; decisions Thomas 18.12.2026
 * 16:39:25 «einen anstatt zwei» and 18:21:37 «der eine Haken, gemäss
 * Empfehlung A»).
 *
 * What must hold:
 *
 * - R1: one ticked box under notice version 4, with the hash of the wording
 *   this site shows, switches write access on; the record names version 4,
 *   the wording as it was shown and, without a paid licence, the agreement to
 *   the Terms of Use. Without the box, or with a form of version 3, write
 *   access stays off, nothing is written, and the notice says what to do and
 *   where (AlphaBridge → AI Connection).
 * - R2: with a paid licence the box does not carry the sentence about the
 *   Terms of Use; switching on works with that one box, and the record says
 *   the terms were not agreed to (a new version of them must not lock a paid
 *   feature, terms 12.5).
 * - On a staging site the box speaks of this copy, not of this site.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use PHPUnit\Framework\TestCase;
use AbTestExit;
use AB_MCP_Admin;
use AB_MCP_Audit_Log;
use AB_MCP_Site_Mode;
use AB_MCP_Staging;
use AB_MCP_Tool_Registry;
use DOMDocument;
use DOMXPath;
use ReflectionMethod;

final class WriteAccessOneBoxTest extends TestCase {

	/** E1: the box without a paid licence, as Thomas approved it. */
	const BOX_FREE = 'I agree to the Terms of Use (version of 7 October 2026). My AI can change this site at once, at my own risk; not everything can be undone.';

	/** E2: the box with a paid licence, E1 without its first sentence. */
	const BOX_PAID = 'My AI can change this site at once, at my own risk; not everything can be undone.';

	/** E3: the small line under the box. */
	const RIGHTS = 'Your statutory rights and the liability rules of the Terms of Use remain unaffected.';

	/**
	 * E3b: the second small line under the box, the sentence about the backup
	 * of the box of version 3 (decision Thomas 18.12.2026 23:54:07, option A).
	 */
	const BACKUP = 'Keeping a current backup is up to me.';

	/** The hash of the wording of version 3 (two boxes), as forms of that version carry it. */
	const HASH_V3 = '159bf25fdc79e68dcfac40e990dd63441eae65481a8f3a881d46f4e953e60606';

	protected function setUp(): void {
		ab_test_reset();
		ab_test_add_user( 3 );
	}

	protected function tearDown(): void {
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
	}

	private function xpath( string $html ): DOMXPath {
		$doc = new DOMDocument();
		$doc->loadHTML( '<!doctype html><meta charset="utf-8"><body>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		return new DOMXPath( $doc );
	}

	/** @param mixed ...$args */
	private function admin( string $method, ...$args ): string {
		$GLOBALS['ab_test_can'] = static fn( string $cap ): bool => 'manage_options' === $cap;
		$m                      = new ReflectionMethod( AB_MCP_Admin::class, $method );
		ob_start();
		$out    = $m->invoke( new AB_MCP_Admin( new AB_MCP_Tool_Registry() ), ...$args );
		$echoed = (string) ob_get_clean();
		return $echoed . ( is_string( $out ) ? $out : '' );
	}

	/** Post to handle_site_mode() as user 3, an administrator. */
	private function post( array $post ): AbTestExit {
		$GLOBALS['ab_test_current_user'] = 3;
		$GLOBALS['ab_test_can']          = static fn( string $cap ): bool => 'manage_options' === $cap;
		$_POST                           = $post;
		$_REQUEST                        = $post;
		try {
			( new AB_MCP_Admin( new AB_MCP_Tool_Registry() ) )->handle_site_mode();
		} catch ( AbTestExit $exit ) {
			return $exit;
		}
		self::fail( 'handle_site_mode ended without a redirect or a refusal.' );
	}

	private static function notice_of( AbTestExit $exit ): string {
		self::assertSame( 'redirect', $exit->kind, $exit->detail );
		parse_str( (string) parse_url( $exit->detail, PHP_URL_QUERY ), $q );
		return (string) ( $q['ab_notice'] ?? '' );
	}

	/** The text of the notice the page shows for a key. */
	private function notice_text( string $key ): string {
		$_GET = array( 'ab_notice' => $key );
		$text = trim( $this->xpath( $this->admin( 'notice' ) )->query( '//div[contains(@class, "notice")]' )->item( 0 )->textContent ?? '' );
		$_GET = array();
		return $text;
	}

	/** The form of version 4 as this site shows it, the one box ticked. */
	private static function one_box(): array {
		return array(
			'_wpnonce'       => 'nonce-ab_mcp_site_mode',
			'action'         => 'ab_mcp_site_mode',
			'mode'           => 'full',
			'notice_version' => '4',
			'notice_hash'    => AB_MCP_Site_Mode::notice_hash(),
			'confirm_full'   => '1',
		);
	}

	private static function nothing_written(): void {
		self::assertFalse( AB_MCP_Site_Mode::is_full() );
		self::assertNull( AB_MCP_Site_Mode::confirmation() );
		self::assertSame( array(), AB_MCP_Site_Mode::history() );
		self::assertSame( array(), array_values( array_filter( (array) get_option( AB_MCP_Audit_Log::OPTION, array() ), static fn( $e ): bool => 'site_mode' === ( $e['tool'] ?? '' ) ) ) );
	}

	/* ------------------------------------------------------------- R1 */

	public function testTheCardAsksForOneBoxWithTheTermsTheRiskAndTheRights(): void {
		$x    = $this->xpath( $this->admin( 'mode_card_html' ) );
		$form = $x->query( '//form[@id="ab-mode-form"]' )->item( 0 );

		self::assertSame( 1, $x->query( './/input[@type="checkbox"]', $form )->length, 'One box, not two.' );
		self::assertSame( 0, $x->query( './/input[@name="agree_terms"]', $form )->length );
		$box = $x->query( './/input[@name="confirm_full"]', $form )->item( 0 );
		self::assertTrue( $box->hasAttribute( 'required' ) );
		self::assertSame( self::BOX_FREE, trim( $box->parentNode->textContent ) );
		self::assertSame( '4', $x->query( './/input[@name="notice_version"]', $form )->item( 0 )->getAttribute( 'value' ) );
		self::assertStringContainsString( self::RIGHTS, $form->textContent, 'The small line under the box.' );
		self::assertSame( 'https://alphabridge-mcp.com/terms', $x->query( './/a[contains(., "Read the Terms of Use")]', $form )->item( 0 )->getAttribute( 'href' ), 'The link to the terms stays at the box.' );
		self::assertSame( 'Switch on', trim( $x->query( './/button[@type="submit"]', $form )->item( 0 )->textContent ) );
	}

	public function testOneTickedBoxOfVersionFourSwitchesOnAndTheRecordNamesWhatWasShown(): void {
		$exit = $this->post( self::one_box() );

		self::assertSame( 'mode_full', self::notice_of( $exit ) );
		self::assertTrue( AB_MCP_Site_Mode::is_full() );
		$record = AB_MCP_Site_Mode::confirmation();
		self::assertSame( '4', $record['notice_version'] );
		self::assertSame( 'settings_form', $record['source'] );
		self::assertSame( self::BOX_FREE, $record['checkbox_text'], 'The box as it was shown.' );
		self::assertSame( self::RIGHTS . "\n" . self::BACKUP, $record['notice_text'], 'The lines under it as they were shown.' );
		self::assertSame( 'I agree to the Terms of Use (version of 7 October 2026).', $record['terms_text'] );
		self::assertTrue( $record['terms_agreed'] );
		self::assertSame( AB_MCP_Site_Mode::TERMS_VERSION, $record['terms_version'] );
		self::assertSame( AB_MCP_Site_Mode::notice_hash(), $record['notice_hash'] );
	}

	public function testWithoutTheBoxNothingIsWrittenAndTheNoticeSaysWhere(): void {
		$post = self::one_box();
		unset( $post['confirm_full'] );

		self::assertSame( 'mode_unconfirmed', self::notice_of( $this->post( $post ) ) );
		self::nothing_written();
		$text = $this->notice_text( 'mode_unconfirmed' );
		self::assertStringContainsString( 'tick the box', $text );
		self::assertStringContainsString( 'AlphaBridge → AI Connection', $text );
	}

	public function testAFormOfVersionThreeIsRefusedAndTheNoticeSaysToOpenThePageAgain(): void {
		$post                   = self::one_box();
		$post['notice_version'] = '3';
		$post['notice_hash']    = self::HASH_V3;
		$post['agree_terms']    = '1';

		self::assertSame( 'mode_stale', self::notice_of( $this->post( $post ) ) );
		self::nothing_written();
		self::assertStringContainsString( 'Open the page AlphaBridge → AI Connection again', $this->notice_text( 'mode_stale' ) );
	}

	/* ------------------------------------------------------------- R2 */

	public function testWithAPaidLicenceTheBoxCarriesNoTermsAndSwitchesOnWithoutAgreeingToThem(): void {
		add_filter( 'ab_mcp_site_edition', static fn(): string => 'pro' );

		$x   = $this->xpath( $this->admin( 'mode_card_html' ) );
		$box = $x->query( '//form[@id="ab-mode-form"]//input[@name="confirm_full"]' )->item( 0 );
		self::assertSame( self::BOX_PAID, trim( $box->parentNode->textContent ) );
		self::assertSame( 1, $x->query( '//form[@id="ab-mode-form"]//input[@type="checkbox"]' )->length );

		$exit = $this->post( self::one_box() );

		self::assertSame( 'mode_full', self::notice_of( $exit ) );
		$record = AB_MCP_Site_Mode::confirmation();
		self::assertFalse( $record['terms_agreed'], 'The box did not carry the terms.' );
		self::assertSame( '', $record['terms_version'] );
		self::assertSame( '', $record['terms_text'], 'No sentence about the terms was on the screen.' );
		self::assertSame( self::BOX_PAID, $record['checkbox_text'] );
		self::assertSame( 'pro', $record['edition'] );
		self::assertFalse( AB_MCP_Site_Mode::terms_pending() );
	}

	/* ------------------------------------------------- on a staging site */

	public function testOnAStagingSiteTheBoxSpeaksOfThisCopy(): void {
		AB_MCP_Staging::save( AB_MCP_Staging::ROLE_STAGING, '', null, 3, AB_MCP_Staging::SOURCE_FORM );

		self::assertSame( 'I agree to the Terms of Use (version of 7 October 2026). My AI can change this copy at once, at my own risk; not everything can be undone.', AB_MCP_Site_Mode::checkbox_text() );
		self::assertSame( 'mode_full', self::notice_of( $this->post( self::one_box() ) ) );
		self::assertStringContainsString( 'this copy', AB_MCP_Site_Mode::confirmation()['checkbox_text'] );
	}

	/* ------------------------------- E3b: the line about the backup */

	/**
	 * Every place the box stands, in both editions of its wording: E1 without
	 * a paid licence (free, trial), E2 with one (pro, agency).
	 *
	 * @return array<string,array{0:string,1:string,2:bool}>
	 */
	public static function places(): array {
		return array(
			'write access, live site, E1'    => array( 'mode_card_html', 'free', false ),
			'write access, live site, E2'    => array( 'mode_card_html', 'pro', false ),
			'write access, staging copy, E1' => array( 'mode_card_html', 'trial', true ),
			'write access, staging copy, E2' => array( 'mode_card_html', 'agency', true ),
			'Make a staging copy, E1'        => array( 'copy_form_html', 'free', false ),
			'Make a staging copy, E2'        => array( 'copy_form_html', 'pro', false ),
		);
	}

	#[\PHPUnit\Framework\Attributes\DataProvider( 'places' )]
	public function testTheLineAboutTheBackupStandsUnderTheBoxWhereverTheBoxStands( string $method, string $edition, bool $copy ): void {
		add_filter( 'ab_mcp_site_edition', static fn(): string => $edition );
		if ( $copy ) {
			AB_MCP_Staging::save( AB_MCP_Staging::ROLE_STAGING, '', null, 3, AB_MCP_Staging::SOURCE_FORM );
		}
		$x     = $this->xpath( $this->admin( $method ) );
		$lines = iterator_to_array( $x->query( '//form//p[contains(@class, "ab-mode__rights")]' ) );
		$next  = static function ( \DOMNode $node ): ?\DOMNode {
			do {
				$node = $node->nextSibling;
			} while ( null !== $node && XML_ELEMENT_NODE !== $node->nodeType );
			return $node;
		};

		self::assertSame( array( self::RIGHTS, self::BACKUP ), array_map( static fn( \DOMNode $p ): string => trim( $p->textContent ), $lines ), 'E3, then E3b, each a small line of its own.' );
		self::assertSame( $lines[1], $next( $lines[0] ), 'E3b right under E3.' );
		self::assertStringContainsString( 'ab-mode__terms-link', $next( $lines[1] )->getAttribute( 'class' ), 'Then the link to the terms.' );

		// Part of the wording the form carries the hash of, as E3 is.
		$card  = 'mode_card_html' === $method;
		$box   = $card ? AB_MCP_Site_Mode::checkbox_text() : AB_MCP_Site_Mode::copy_checkbox_text();
		$terms = 'free' === $edition || 'trial' === $edition ? 'I agree to the Terms of Use (version of 7 October 2026).' : '';
		$hash  = hash( 'sha256', self::RIGHTS . "\n" . self::BACKUP . "\n" . $box . "\n" . $terms );
		self::assertSame( $hash, $card ? AB_MCP_Site_Mode::notice_hash() : AB_MCP_Site_Mode::copy_notice_hash() );
		self::assertSame( $hash, $x->query( '//form//input[@name="notice_hash"]' )->item( 0 )->getAttribute( 'value' ) );
	}
}
