<?php
/**
 * The card «Connect your AI»: one part per app (Claude, ChatGPT, Cursor).
 *
 * Claude starts in its connector directory: the entry «AlphaBridge MCP for
 * WordPress» connects through the hub of AlphaBridge MCP, and the hub signs in
 * with this site's own login and consent — the OAuth flow. ChatGPT connects
 * with the same flow, straight to this site. With OAuth switched off neither
 * can work, so neither way is offered then.
 *
 * Only Cursor and other clients need a token; the token form belongs to them,
 * under «More settings» → «Address with token» (since O1; until then in the
 * card, shown for Cursor and «Other»). The one-time reveal of a new token
 * sits there too, outside the card: rotating a connection further down
 * reveals a token too, whichever app is picked.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use PHPUnit\Framework\TestCase;
use AB_MCP_Admin;
use AB_MCP_Settings;
use DOMDocument;
use DOMElement;
use DOMXPath;
use ReflectionMethod;

final class ConnectorDirectoryTest extends TestCase {

	private const DIRECTORY = 'https://claude.ai/directory/alphabridge';

	protected function setUp(): void {
		ab_test_reset();
	}

	/** The card as the site renders it; $oauth null leaves the setting unstored. */
	private function card( ?bool $oauth = null ): DOMXPath {
		if ( null !== $oauth ) {
			AB_MCP_Settings::set( 'oauth_enabled', $oauth );
		}
		$method = new ReflectionMethod( AB_MCP_Admin::class, 'connect_card_html' );
		$html   = (string) $method->invoke( new AB_MCP_Admin() );

		$doc = new DOMDocument();
		$doc->loadHTML( '<!doctype html><meta charset="utf-8"><body>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		return new DOMXPath( $doc );
	}

	/** The page «AI Connection» as an administrator sees it. */
	private function page( ?bool $oauth = null ): DOMXPath {
		if ( null !== $oauth ) {
			AB_MCP_Settings::set( 'oauth_enabled', $oauth );
		}
		ab_test_add_user( 3 );
		$GLOBALS['ab_test_current_user'] = 3;
		$GLOBALS['ab_test_can']          = static fn( string $cap ): bool => 'manage_options' === $cap;
		$registry                        = new \AB_MCP_Tool_Registry();
		$registry->set_current_group( 'content', 'Posts & Pages' );
		$registry->register( 'wp_list_posts', array( 'description' => 'List posts.' ) );
		ob_start();
		( new AB_MCP_Admin( $registry ) )->render();
		$html = (string) ob_get_clean();

		$doc = new DOMDocument();
		$doc->loadHTML( '<!doctype html><meta charset="utf-8"><body>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		return new DOMXPath( $doc );
	}

	/** A private method of the admin that draws a part, as HTML. */
	private function part( string $method ): string {
		return (string) ( new ReflectionMethod( AB_MCP_Admin::class, $method ) )->invoke( new AB_MCP_Admin() );
	}

	private function panel( DOMXPath $x, string $client ): DOMElement {
		$node = $x->query( '//div[@id="ab-panel-' . $client . '"]' )->item( 0 );
		self::assertInstanceOf( DOMElement::class, $node, 'Panel ' . $client );
		return $node;
	}

	private function html( DOMElement $el ): string {
		return (string) $el->ownerDocument->saveHTML( $el );
	}

	public function testWithOAuthClaudeStartsInTheDirectoryWithThisSitesAddress(): void {
		$x      = $this->card( true );
		$claude = $this->html( $this->panel( $x, 'claude' ) );

		self::assertStringContainsString( 'href="' . self::DIRECTORY . '"', $claude, 'A direct link into Claude’s directory.' );
		self::assertStringContainsString( 'value="' . home_url() . '"', $claude, 'The site’s address, ready to copy.' );
		// The way through the hub, in the three steps of the picture (since O1).
		self::assertStringContainsString( 'Copy this address', $claude, 'The way through the hub, step 1.' );
		self::assertStringContainsString( 'Open Claude', $claude, 'Step 2.' );
		self::assertStringContainsString( 'Say yes here', $claude, 'Step 3.' );
		self::assertStringContainsString( 'https://www.alphabridge-mcp.com/connector.html', $this->part( 'help_card_html' ), 'The step-by-step guide, in the card «Help» (since O1).' );
		self::assertStringContainsString( 'Directly', $claude, 'The direct way, in the open.' );
		self::assertStringContainsString( 'Add custom connector', $claude );
		self::assertStringNotContainsString( '<details', $claude, 'Nothing folded away.' );
		self::assertLessThan(
			strpos( $claude, 'Directly' ),
			strpos( $claude, self::DIRECTORY ),
			'The hub comes before the direct way.'
		);
	}

	public function testWithoutOAuthNeitherClaudeNorChatGPTIsOfferedAWayThatCannotWork(): void {
		$x = $this->card( false );

		foreach ( array( 'claude', 'chatgpt' ) as $client ) {
			$panel = $this->html( $this->panel( $x, $client ) );
			self::assertStringNotContainsString( self::DIRECTORY, $panel, $client );
			self::assertStringNotContainsString( 'chatgpt.com/plugins', $panel, $client );
			self::assertStringNotContainsString( 'hub', $panel, $client );
			// Since O1: sentence 17 and the button that switches the sign-in
			// on, its form right there (it lands on this part again).
			self::assertStringContainsString( 'Apps cannot sign in to this site right now.', $panel, $client . ': the way to the setting.' );
			self::assertStringContainsString( 'id="ab-oauth-' . $client . '"', $panel, $client . ': the setting, right there.' );
			self::assertStringContainsString( 'Let apps sign in', $panel, $client );
		}
		// Claude still has the way from before OAuth: a token in its connector
		// URL, under «More settings» → «Address with token» (since O1 a link).
		self::assertStringContainsString( 'href="#ab-url-auth"', $this->html( $this->panel( $x, 'claude' ) ) );
		self::assertStringNotContainsString( 'href="#ab-url-auth"', $this->html( $this->panel( $x, 'chatgpt' ) ) );
		self::assertSame( 1, $this->page( false )->query( '//details[contains(@class,"ab-moreset__row")]//section[@id="ab-url-auth"]' )->length, 'The connector address with token, under «More settings».' );
	}

	public function testOAuthIsOnUnlessTheSiteSwitchedItOff(): void {
		// A new site has no stored value: OAuth is on by default, so the entry shows.
		$claude = $this->html( $this->panel( $this->card(), 'claude' ) );

		self::assertStringContainsString( self::DIRECTORY, $claude );
	}

	public function testChatGPTGetsItsPluginsPageAndThisSitesEndpoint(): void {
		$chatgpt = $this->html( $this->panel( $this->card( true ), 'chatgpt' ) );

		self::assertStringContainsString( 'href="https://chatgpt.com/plugins"', $chatgpt );
		self::assertStringContainsString( 'value="' . rest_url( AB_MCP_REST_NAMESPACE . AB_MCP_REST_ROUTE ) . '"', $chatgpt );
	}

	public function testCursorGetsTheHubWithOneClickAndTheTokenWayBesideIt(): void {
		$cursor = $this->html( $this->panel( $this->card( true ), 'cursor' ) );

		// The install link the website's «Add to Cursor» gives: the hub's
		// endpoint as the server entry, no token in it.
		self::assertMatchesRegularExpression( '#href="cursor://anysphere\.cursor-deeplink/mcp/install\?name=alphabridge&amp;config=([A-Za-z0-9+/=]+)"#', $cursor );
		preg_match( '#config=([A-Za-z0-9+/=]+)#', AB_MCP_Admin::CURSOR_INSTALL, $m );
		self::assertSame( array( 'url' => AB_MCP_Admin::HUB_ADDRESS ), json_decode( (string) base64_decode( $m[1], true ), true ) );
		self::assertStringContainsString( 'Add to Cursor', $cursor );
		self::assertStringContainsString( 'value="' . home_url() . '"', $cursor, 'The hub asks for this address.' );
		self::assertStringContainsString( 'Customize → MCPs', $cursor );
		// The token way stays, under «More settings» → «Address with token»
		// (since O1; until then beside the hub in the card).
		self::assertStringNotContainsString( 'Cursor connects with a token. Create one below.', $cursor );
		$token_way = $this->part( 'token_way_html' );
		self::assertStringContainsString( 'Connect Cursor', $token_way );
		self::assertStringContainsString( 'Cursor connects with a token. Create one below.', $token_way );

		// The hub signs in through this site's OAuth: switched off, only the token way.
		$off = $this->html( $this->panel( $this->card( false ), 'cursor' ) );
		self::assertStringNotContainsString( 'cursor://', $off );
		self::assertStringNotContainsString( 'Add to Cursor', $off );
		self::assertStringContainsString( 'Cursor connects with a token. Create one below.', $off );
		self::assertStringContainsString( 'href="#ab-token"', $off, 'The link to the token form.' );
	}

	public function testOnlyCursorAndOtherClientsGetTheTokenForm(): void {
		$x = $this->page( true );

		$create = $x->query( '//button[contains(concat(" ", normalize-space(@class), " "), " ab-create ")]' );
		self::assertSame( 1, $create->length, 'One create button.' );
		$token = $x->query( '//div[contains(concat(" ", normalize-space(@class), " "), " ab-token ")]' )->item( 0 );
		self::assertInstanceOf( DOMElement::class, $token );
		// Since O1 the token form stands under «More settings» → «Address
		// with token», folded, and not in the card where Claude is picked.
		self::assertSame( 'ab-token', $token->getAttribute( 'id' ) );
		self::assertSame( 1, $x->query( '//details[contains(@class,"ab-moreset__row") and not(@open)]//div[@id="ab-token"]' )->length, 'Folded under «Address with token».' );
		self::assertSame( 0, $x->query( '//div[@id="ab-connect"]//div[contains(@class, "ab-token")]' )->length, 'Not in the card «Connect your AI».' );
		self::assertSame( 0, $x->query( '//div[contains(@class, "ab-panel")]//button[contains(@class, "ab-create")]' )->length, 'No panel carries a create button of its own.' );
	}

	public function testTheRevealSitsOutsideEveryPanel(): void {
		$x = $this->page( true );

		$reveal = $x->query( '//div[contains(concat(" ", normalize-space(@class), " "), " ab-reveal ")]' );
		self::assertSame( 1, $reveal->length );
		self::assertTrue( $reveal->item( 0 )->hasAttribute( 'hidden' ) );
		self::assertSame( 0, $x->query( '//div[contains(@class, "ab-panel")]//div[contains(concat(" ", normalize-space(@class), " "), " ab-reveal ")]' )->length );
		self::assertSame( 0, $x->query( '//div[@id="ab-connect"]//div[contains(concat(" ", normalize-space(@class), " "), " ab-reveal ")]' )->length, 'Outside the card «Connect your AI» (since O1).' );
	}

	public function testClaudeShowsFirstTheOthersWaitHidden(): void {
		$x = $this->card( true );

		self::assertFalse( $this->panel( $x, 'claude' )->hasAttribute( 'hidden' ) );
		// Since O1 the card offers Claude, ChatGPT and Cursor; every other
		// client connects under «More settings» → «Address with token».
		foreach ( array( 'chatgpt', 'cursor' ) as $client ) {
			self::assertTrue( $this->panel( $x, $client )->hasAttribute( 'hidden' ), $client );
		}
		self::assertSame( 0, $x->query( '//div[@id="ab-panel-other"]' )->length );
	}

	public function testTheVideoMatchesTheAdminsLanguage(): void {
		// The video stands in the card «Help» (since O1; until then in Claude's panel).
		$en = $this->part( 'help_card_html' );
		self::assertStringContainsString( 'youtube.com/watch?v=DlMJ9tfrqJg', $en );

		$GLOBALS['ab_test_locale'] = 'de_CH';
		$de = $this->part( 'help_card_html' );
		self::assertStringContainsString( 'youtube.com/watch?v=M262gCOc7gM', $de );
		self::assertStringNotContainsString( 'DlMJ9tfrqJg', $de );
	}
}
