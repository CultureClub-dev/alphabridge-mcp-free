<?php
/**
 * The page «AI Connection» after O1, part 2 (decisions Thomas 18.12.2026
 * 16:39:25, 16:56:06, 17:17:10 «simulatio 4 ist gut», 18:23:02 «gemäss A»).
 *
 * What must hold:
 *
 * - T5: top to bottom the two notices of write access and of the Terms of
 *   Use, the heading «AI Connection», the card «Is your AI connected?»
 *   (since V; AIConnectedCardTest), the switch, the card «AlphaBridge Pro»
 *   (free edition only), «Connect your AI» with the choice of the app in it,
 *   the review request, «Your connections», the boxes of add-ons, «Recent
 *   tool calls», «Help» and «More settings» (open) with the connection
 *   check, the single tools and the address with token, each folded. Every
 *   form stands once, signed for its handler; the anchors the answers of
 *   the tools and the handlers link to are on the page.
 * - R3: the switch of the sign-in for apps (oauth_enabled) stands once,
 *   folded, under «More settings», never in the card, and switches off
 *   there. Switched off, the value stays off when the page is drawn and when
 *   write access is switched on; the card then says so for Claude and for
 *   ChatGPT with a button that switches it on and lands on the app again.
 * - T7: the card «AlphaBridge Pro» stands once on a free site: four lines,
 *   «Get Pro» into the yearly checkout, the two prices as links into the
 *   checkout of their interval, no trial; nothing of it, and not the line of
 *   the switch about Pro, where an add-on reports pro, agency or trial.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use PHPUnit\Framework\TestCase;
use AbTestExit;
use AB_MCP_Admin;
use AB_MCP_Settings;
use AB_MCP_Site_Mode;
use AB_MCP_Tool_Registry;
use DOMDocument;
use DOMElement;
use DOMXPath;
use ReflectionMethod;

final class AIConnectionPageTest extends TestCase {

	/** Sentence 6, the line of the switch about Pro. */
	private const PRO_LINE = 'Pages, posts, images, menus, SEO and more. Files, code and database come with Pro.';

	/** Sentence 17, where the sign-in for apps is off. */
	private const SIGNIN_OFF = 'Apps cannot sign in to this site right now.';

	private const CHECKOUT = 'https://checkout.freemius.com/plugin/35076/plan/57642/';

	protected function setUp(): void {
		ab_test_reset();
		ab_test_add_user( 3 );
		$GLOBALS['ab_test_current_user'] = 3;
		$GLOBALS['ab_test_can']          = static fn( string $cap ): bool => 'manage_options' === $cap;
	}

	protected function tearDown(): void {
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
	}

	private static function registry(): AB_MCP_Tool_Registry {
		$r = new AB_MCP_Tool_Registry();
		$r->set_current_group( 'content', 'Posts & Pages' );
		$r->register( 'wp_list_posts', array( 'description' => 'List posts.' ) );
		$r->register( 'wp_update_post', array( 'description' => 'Update a post.' ) );
		return $r;
	}

	private static function page(): string {
		ob_start();
		( new AB_MCP_Admin( self::registry() ) )->render();
		return (string) ob_get_clean();
	}

	private static function xpath( string $html ): DOMXPath {
		$doc = new DOMDocument();
		$doc->loadHTML( '<!doctype html><meta charset="utf-8"><body>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		return new DOMXPath( $doc );
	}

	private static function text( ?\DOMNode $node ): string {
		return null === $node ? '' : trim( (string) preg_replace( '/\s+/', ' ', $node->textContent ) );
	}

	/** Post to a handler as user 3, an administrator; how it ended. */
	private static function post( string $handler, array $post ): AbTestExit {
		$_POST    = $post;
		$_REQUEST = $post;
		try {
			( new AB_MCP_Admin( self::registry() ) )->$handler();
		} catch ( AbTestExit $exit ) {
			return $exit;
		} finally {
			$_POST    = array();
			$_REQUEST = array();
		}
		self::fail( $handler . ' ended without a redirect or a refusal.' );
	}

	/** The fields a form sends, as the browser would (an unticked box is not sent). */
	private static function fields( DOMXPath $x, DOMElement $form ): array {
		$out = array();
		foreach ( $x->query( './/input[@name]', $form ) as $in ) {
			if ( 'checkbox' === $in->getAttribute( 'type' ) && ! $in->hasAttribute( 'checked' ) ) {
				continue;
			}
			$out[ $in->getAttribute( 'name' ) ] = $in->getAttribute( 'value' );
		}
		return $out;
	}

	/** Every element with this id, and that there is exactly one. */
	private static function one( DOMXPath $x, string $id ): DOMElement {
		$found = $x->query( '//*[@id="' . $id . '"]' );
		self::assertSame( 1, $found->length, '#' . $id . ' once on the page.' );
		return $found->item( 0 );
	}

	/** Is the element inside a details element that is folded? */
	private static function folded( DOMElement $el ): bool {
		for ( $n = $el->parentNode; $n instanceof DOMElement; $n = $n->parentNode ) {
			if ( 'details' === $n->nodeName && ! $n->hasAttribute( 'open' ) ) {
				return true;
			}
		}
		return false;
	}

	/* ------------------------------------------------------------------ T5 */

	public function testTheCardsStandInTheOrderOfThePicture(): void {
		update_option( 'ab_mcp_review', array( 'first_call' => time() - 20 * DAY_IN_SECONDS, 'calls' => 100 ) );
		AB_MCP_Settings::set( AB_MCP_Settings::KEY_MODE_NOTICE, true );
		foreach ( array( 'ab_mcp_admin_boxes_connection' => 'connection', 'ab_mcp_admin_main_boxes' => 'old-main', 'ab_mcp_admin_side_boxes' => 'side' ) as $hook => $id ) {
			add_action(
				$hook,
				static function () use ( $id ) {
					echo '<div id="addon-' . $id . '"></div>'; // phpcs:ignore
				}
			);
		}
		$html = self::page();
		$x    = self::xpath( $html );

		$at = array();
		foreach ( array(
			'class="notice notice-warning ab-mode-notice"',
			'<h1',
			'class="wp-header-end"',
			'id="ab-connected"',
			'id="ab-mode"',
			'class="ab-card ab-procard"',
			'id="ab-connect"',
			'class="ab-review"',
			'id="ab-connections"',
			'id="addon-connection"',
			'id="addon-old-main"',
			'id="ab-log"',
			'class="ab-card ab-help"',
			'id="ab-more-settings"',
			'id="ab-doctor"',
			'id="ab-signin"',
			'id="ab-fine"',
			'id="ab-url-auth"',
		) as $marker ) {
			$pos = strpos( $html, $marker );
			self::assertIsInt( $pos, $marker );
			$at[ $marker ] = $pos;
		}
		$sorted = $at;
		asort( $sorted );
		self::assertSame( array_keys( $at ), array_keys( $sorted ), 'Notices, heading, «Is your AI connected?» (since V), switch, Pro, connect, review, connections, add-ons, log, help, more settings.' );

		self::assertSame( 'AI Connection', self::text( $x->query( '//h1' )->item( 0 ) ) );
		self::assertSame( 1, $x->query( '//h1' )->length );
		self::assertSame( 0, $x->query( '//*[contains(@class, "ab-hero")] | //*[contains(@class, "ab-side")] | //*[contains(@class, "ab-cols")] | //img[contains(@class, "ab-logo")]' )->length, 'No band, no side column.' );
		self::assertStringNotContainsString( 'AlphaBridge MCP</h1>', $html );
		self::assertSame( 1, $x->query( '//div[contains(concat(" ", normalize-space(@class), " "), " ab-help ")]//*[@id="addon-side"]' )->length, 'The side boxes of add-ons hang in «Help».' );
		self::assertSame( 1, $x->query( '//div[contains(concat(" ", normalize-space(@class), " "), " ab-help ")]//a[contains(@href, "alphabridge-mcp.com/docs")]' )->length, '«All tools».' );
		self::assertSame( 1, $x->query( '//div[contains(concat(" ", normalize-space(@class), " "), " ab-help ")]//a[contains(@href, "youtube.com")]' )->length, 'The video.' );
		self::assertSame( 1, $x->query( '//div[contains(concat(" ", normalize-space(@class), " "), " ab-help ")]//*[@class="ab-invite"]' )->length, 'The line about the affiliate programme.' );
	}

	public function testMoreSettingsIsOpenAndEachOfItsThreeRowsFoldsItsPart(): void {
		$x    = self::xpath( self::page() );
		$more = self::one( $x, 'ab-more-settings' );

		self::assertSame( 'details', $more->nodeName );
		self::assertTrue( $more->hasAttribute( 'open' ), 'Open from the start (Thomas 15:25:57).' );
		self::assertSame( 'More settings', self::text( $x->query( './summary', $more )->item( 0 ) ) );
		$rows = $x->query( './/details[contains(@class, "ab-moreset__row")]', $more );
		self::assertSame( 3, $rows->length );
		$want = array(
			array( 'Connection check', 'Tests whether apps can reach this site.', 'Run', array( 'ab-doctor', 'ab-signin' ) ),
			array( 'Single tools', 'Switch off what your AI should never do.', 'Open', array( 'ab-fine', 'ab-tool-wp_list_posts', 'ab-tool-wp_update_post' ) ),
			array( 'Address with token', 'For scripts and other clients.', 'Show', array( 'ab-url-auth' ) ),
		);
		foreach ( $want as $i => list( $title, $small, $button, $ids ) ) {
			$row = $rows->item( $i );
			self::assertFalse( $row->hasAttribute( 'open' ), $title . ': folded.' );
			$summary = $x->query( './summary', $row )->item( 0 );
			self::assertSame( $title, self::text( $x->query( './/*[contains(@class, "ab-moreset__title")]', $summary )->item( 0 ) ) );
			self::assertSame( $small, self::text( $x->query( './/*[contains(@class, "ab-moreset__small")]', $summary )->item( 0 ) ) );
			self::assertSame( $button, self::text( $x->query( './/*[contains(@class, "ab-moreset__button")]', $summary )->item( 0 ) ) );
			foreach ( $ids as $id ) {
				self::assertSame( 1, $x->query( './/*[@id="' . $id . '"]', $row )->length, $title . ' holds #' . $id );
			}
		}
		// «Address with token»: the endpoint for other clients, the token form,
		// the one-time reveal and the way of Cursor with a token.
		$token = $rows->item( 2 );
		self::assertSame( 1, $x->query( './/button[contains(@class, "ab-create")]', $token )->length );
		self::assertSame( 1, $x->query( './/div[contains(concat(" ", normalize-space(@class), " "), " ab-reveal ")]', $token )->length );
		self::assertStringContainsString( 'Claude Code, scripts and other clients', $token->textContent );
		self::assertStringContainsString( 'Cursor connects with a token. Create one below.', $token->textContent );
		self::assertSame( 0, $x->query( '//*[@id="ab-connect"]//button[contains(@class, "ab-create")] | //*[@id="ab-connect"]//*[@data-panel="other"]' )->length, 'No token form and no field «Other» in the card.' );
	}

	public function testEveryFormStandsOnceAndIsSignedForItsHandler(): void {
		$x     = self::xpath( self::page() );
		$admin = new AB_MCP_Admin( self::registry() );
		$seen  = array();
		foreach ( $x->query( '//form' ) as $form ) {
			$f      = self::fields( $x, $form );
			$action = $f['action'] ?? '';
			self::assertNotSame( '', $action, 'Every form names its handler.' );
			self::assertSame( 'nonce-' . $action, $f['_wpnonce'] ?? null, $action . ' is signed for its handler.' );
			self::assertNotFalse( has_action( 'admin_post_' . $action ), $action . ' has a handler.' );
			$key          = $action . ( isset( $f['setting'] ) ? '/' . $f['setting'] : '' );
			$seen[ $key ] = ( $seen[ $key ] ?? 0 ) + 1;
		}
		unset( $admin );
		ksort( $seen );
		self::assertSame(
			array(
				'ab_mcp_audit_clear'                                    => 1,
				'ab_mcp_connection_check'                               => 1,
				'ab_mcp_connection_settings/connector_url_auth_enabled' => 1,
				'ab_mcp_connection_settings/oauth_enabled'              => 1,
				'ab_mcp_direct_signin'                                  => 1,
				'ab_mcp_firewall_check'                                 => 1,
				'ab_mcp_save'                                           => 1,
				'ab_mcp_site_mode'                                      => 1,
			),
			$seen
		);
		foreach ( array( 'ab-mode', 'ab-fine', 'ab-tool-wp_list_posts', 'ab-tool-wp_update_post', 'ab-connections', 'ab-oauth-claude', 'ab-oauth-chatgpt', 'ab-url-auth', 'ab-doctor', 'ab-connect', 'ab-log' ) as $id ) {
			self::one( $x, $id );
		}
	}

	public function testTheCardOffersThreeAppsAndThreeStepsForClaude(): void {
		$x       = self::xpath( self::page() );
		$connect = self::one( $x, 'ab-connect' );

		self::assertSame( 'Connect your AI', self::text( $x->query( './/h2', $connect )->item( 0 ) ) );
		self::assertStringContainsString( 'Choose your app, then three short steps.', $connect->textContent );
		$apps = array();
		foreach ( $x->query( './/button[contains(@class, "ab-client")]', $connect ) as $b ) {
			$apps[ $b->getAttribute( 'data-client' ) ] = $b->getAttribute( 'aria-pressed' );
		}
		self::assertSame( array( 'claude' => 'true', 'chatgpt' => 'false', 'cursor' => 'false' ), $apps, 'Claude chosen, then ChatGPT and Cursor.' );

		$claude = self::one( $x, 'ab-panel-claude' );
		$steps  = $x->query( './/div[contains(@class, "ab-step")]/h3', $claude );
		self::assertSame( array( '1Copy this address', '2Open Claude', '3Say yes here' ), array( self::text( $steps->item( 0 ) ), self::text( $steps->item( 1 ) ), self::text( $steps->item( 2 ) ) ) );
		self::assertStringContainsString( 'Claude will ask for it.', $claude->textContent );
		self::assertStringContainsString( 'Click Connect there and paste the address.', $claude->textContent );
		self::assertStringContainsString( 'Claude brings you back to this page. One click and it is connected.', $claude->textContent );
		self::assertSame( 1, $x->query( './/input[@value="https://example.test"]', $claude )->length, 'The address of the site, to copy.' );
		self::assertSame( 1, $x->query( './/a[@href="https://claude.ai/directory/alphabridge"]', $claude )->length, '«Open Claude» leads into the directory, as before.' );
		// «Directly» second, in Claude's part, with the sign-in on.
		$text = $claude->textContent;
		self::assertIsInt( strpos( $text, 'Directly' ) );
		self::assertLessThan( strpos( $text, 'Directly' ), strpos( $text, 'Say yes here' ), 'The hub first, then directly.' );
		self::assertStringContainsString( 'Add custom connector', $text );
	}

	/* ------------------------------------------------------------------ R3 */

	public function testWithTheSignInOnTheSwitchStandsFoldedUnderMoreSettingsAndSwitchesOff(): void {
		$x      = self::xpath( self::page() );
		$switch = self::one( $x, 'ab-signin' );

		self::assertSame( 1, $x->query( '//input[@type="checkbox"][@name="oauth_enabled"]' )->length, 'One switch on the page.' );
		self::assertSame( 1, $x->query( './/input[@type="checkbox"][@name="oauth_enabled"][@checked]', $switch )->length, 'Ticked: the sign-in is on.' );
		self::assertSame( 1, $x->query( '//details[@id="ab-more-settings"]//*[@id="ab-signin"]' )->length, 'Under «More settings».' );
		self::assertTrue( self::folded( $switch ), 'Folded.' );
		self::assertSame( 0, $x->query( '//*[@id="ab-connect"]//input[@name="oauth_enabled"]' )->length, 'Not in the card.' );
		self::assertStringNotContainsString( self::SIGNIN_OFF, self::text( self::one( $x, 'ab-connect' ) ), 'The card shows the steps.' );
		self::assertSame( 1, $x->query( '//*[@id="ab-panel-chatgpt"]//a[@href="https://chatgpt.com/plugins"]' )->length );

		$form = $x->query( './/form', $switch )->item( 0 );
		$box  = self::fields( $x, $form );
		unset( $box['oauth_enabled'] );
		$exit = self::post( 'handle_connection_settings', $box );
		self::assertSame( 'redirect', $exit->kind );
		self::assertFalse( AB_MCP_Settings::get( 'oauth_enabled', true ), 'Unticked and saved: off.' );
	}

	public function testWithTheSignInOffItStaysOffAndTheCardOffersToSwitchItOn(): void {
		AB_MCP_Settings::set( 'oauth_enabled', false );

		$html = self::page();
		self::assertFalse( AB_MCP_Settings::get( 'oauth_enabled', true ), 'Drawing the page writes nothing.' );
		$x = self::xpath( $html );
		self::assertSame( 0, $x->query( '//*[@id="ab-signin"]//input[@name="oauth_enabled"][@checked]' )->length, 'The switch shows off.' );

		// Switching on write access does not touch it.
		$mode = self::fields( $x, self::one( $x, 'ab-mode-form' ) );
		self::assertSame( 'redirect', self::post( 'handle_site_mode', $mode + array( 'confirm_full' => '1' ) )->kind );
		self::assertTrue( AB_MCP_Site_Mode::is_full(), 'Write access went on.' );
		self::assertFalse( AB_MCP_Settings::get( 'oauth_enabled', true ), 'The sign-in stays off.' );

		foreach ( array( 'claude', 'chatgpt' ) as $app ) {
			AB_MCP_Settings::set( 'oauth_enabled', false );
			$x     = self::xpath( self::page() );
			$panel = self::one( $x, 'ab-panel-' . $app );
			self::assertStringContainsString( self::SIGNIN_OFF, self::text( $panel ), $app );
			self::assertSame( 0, $x->query( './/div[contains(@class, "ab-step")]', $panel )->length, $app . ': no steps that cannot work.' );
			self::assertSame( 1, $x->query( './/*[@id="ab-oauth-' . $app . '"]', $panel )->length, $app . ': the anchor in the part of the app.' );
			$forms = $x->query( './/form', $panel );
			self::assertSame( 1, $forms->length, $app );
			self::assertSame( 'Let apps sign in', self::text( $x->query( './/button', $forms->item( 0 ) )->item( 0 ) ) );
			$f = self::fields( $x, $forms->item( 0 ) );
			self::assertSame( array( 'ab_mcp_connection_settings', 'oauth_enabled', $app, '1' ), array( $f['action'], $f['setting'], $f['panel'], $f['oauth_enabled'] ), $app );

			$exit = self::post( 'handle_connection_settings', $f );
			self::assertSame( 'redirect', $exit->kind );
			self::assertStringEndsWith( '#ab-oauth-' . $app, $exit->detail, $app . ': back to the app.' );
			self::assertTrue( AB_MCP_Settings::get( 'oauth_enabled', false ), $app . ': on.' );
		}
	}

	public function testTheSwitchUnderMoreSettingsSwitchesOnToo(): void {
		AB_MCP_Settings::set( 'oauth_enabled', false );
		$x    = self::xpath( self::page() );
		$form = $x->query( '//*[@id="ab-signin"]//form' )->item( 0 );
		self::assertNotNull( $form );

		self::assertSame( 'redirect', self::post( 'handle_connection_settings', self::fields( $x, $form ) + array( 'oauth_enabled' => '1' ) )->kind );
		self::assertTrue( AB_MCP_Settings::get( 'oauth_enabled', false ) );
	}

	/* ------------------------------------------------------------------ T7 */

	/** @return array<int,array{tag:string,text:string,query:array<string,string>,url:array<string,mixed>}> */
	private static function links( string $html ): array {
		preg_match_all( '/(<a\s[^>]*>)(.*?)<\/a>/s', $html, $found, PREG_SET_ORDER );
		$out = array();
		foreach ( $found as $m ) {
			preg_match( '/href="([^"]*)"/', $m[1], $href );
			$url   = (array) parse_url( html_entity_decode( $href[1] ?? '', ENT_QUOTES ) );
			$query = array();
			parse_str( (string) ( $url['query'] ?? '' ), $query );
			$out[] = array(
				'tag'   => $m[1],
				'text'  => trim( (string) preg_replace( '/<span class="screen-reader-text">.*?<\/span>/s', '', $m[2] ) ),
				'url'   => $url,
				'query' => $query,
			);
		}
		return $out;
	}

	public function testAFreeSiteSeesTheCardProOnceWithItsPricesAndNoTrial(): void {
		$x     = self::xpath( self::page() );
		$cards = $x->query( '//section[contains(concat(" ", normalize-space(@class), " "), " ab-procard ")]' );
		self::assertSame( 1, $cards->length, 'Once on «AI Connection».' );
		$card = $cards->item( 0 );
		$html = (string) $card->ownerDocument->saveHTML( $card );
		$text = self::text( $card );

		self::assertSame( 'AlphaBridge Pro', self::text( $x->query( './/p', $card )->item( 0 ) ) );
		self::assertSame( 'Let your AI run the whole site', self::text( $x->query( './/h2', $card )->item( 0 ) ) );
		self::assertSame( 'With Pro you get more for your site and for your copy:', self::text( $x->query( './/p', $card )->item( 1 ) ) );
		$columns = array();
		foreach ( $x->query( './/*[contains(concat(" ", normalize-space(@class), " "), " ab-procard__col ")]', $card ) as $col ) {
			$lines = array();
			foreach ( $x->query( './/li', $col ) as $li ) {
				$lines[] = self::text( $li );
			}
			$columns[ self::text( $x->query( './/h3', $col )->item( 0 ) ) ] = $lines;
		}
		self::assertSame(
			array(
				'Your AI works on'  => array( 'Theme files and design', 'PHP code and snippets, undone at once if the check finds a critical error', 'Plugin files and plugin settings', 'Database' ),
				'Your staging copy' => array( 'Design, plugins and settings go live too', 'Share without time limit', 'Up to 10 restore points, kept until you remove them', 'Your AI can put the copy live for you' ),
			),
			$columns,
			'Two columns, each with its head and four lines.'
		);
		self::assertSame( 1, $x->query( './/h2', $card )->length, 'One h2, the title; the heads of the columns are h3.' );
		self::assertStringContainsString( '$99/year or $19/month', (string) preg_replace( '/ \(opens in a new tab\)/', '', $text ) );
		self::assertStringContainsString( 'A separate plugin. Everything in this free plugin is complete on its own and stays fully functional without it.', $text );
		foreach ( array( '7 days', 'trial', 'Try', 'card needed', '$9/', '$49/' ) as $gone ) {
			self::assertStringNotContainsStringIgnoringCase( $gone, $html, $gone );
		}
		self::assertSame( 0, $x->query( './/*[@id]', $card )->length + ( $card->hasAttribute( 'id' ) ? 1 : 0 ), 'No id: the same card stands on both pages.' );
		self::assertSame( 0, $x->query( './/button | .//form | .//img | .//script | .//iframe | .//*[@disabled]', $card )->length, 'Links only, nothing loaded, nothing locked.' );

		$links = self::links( $html );
		self::assertSame( array( 'Get Pro', '$99/year', '$19/month' ), array_column( $links, 'text' ) );
		$want = array(
			'Get Pro'   => array( 'billing_cycle' => 'annual' ),
			'$99/year'  => array( 'billing_cycle' => 'annual' ),
			'$19/month' => array( 'billing_cycle' => 'monthly' ),
		);
		foreach ( $links as $link ) {
			self::assertSame( 'https', $link['url']['scheme'] ?? null, $link['text'] );
			self::assertSame( 'checkout.freemius.com', $link['url']['host'] ?? null, $link['text'] );
			self::assertSame( '/plugin/35076/plan/57642/', $link['url']['path'] ?? null, $link['text'] );
			self::assertSame( $want[ $link['text'] ], $link['query'], $link['text'] . ': only the billing cycle, no count, no referral.' );
			self::assertStringContainsString( 'target="_blank"', $link['tag'] );
			self::assertStringContainsString( 'rel="noopener"', $link['tag'] );
		}
		self::assertStringContainsString( 'ab-procard__cta', $links[0]['tag'], '«Get Pro» is the big button.' );
		self::assertStringContainsString( self::PRO_LINE, self::text( self::one( $x, 'ab-mode' ) ), 'Sentence 6 on a free site.' );
	}

	public function testAPaidLicenceOrATrialSeesNeitherTheCardNorTheLineAboutPro(): void {
		foreach ( array( 'pro', 'agency', 'trial' ) as $edition ) {
			ab_test_reset();
			ab_test_add_user( 3 );
			$GLOBALS['ab_test_current_user'] = 3;
			$GLOBALS['ab_test_can']          = static fn( string $cap ): bool => 'manage_options' === $cap;
			add_filter( 'ab_mcp_site_edition', static fn() => $edition );
			$html = self::page();

			self::assertStringNotContainsString( 'ab-procard', $html, $edition );
			self::assertStringNotContainsString( self::PRO_LINE, $html, $edition );
			self::assertStringNotContainsString( 'checkout.freemius.com', $html, $edition );
		}
	}

	public function testNothingOfThePluginIsShownLocked(): void {
		$html = self::page();
		foreach ( array( 'ab-lock', '🔒', 'Upgrade to', 'Unlock', 'Pro only' ) as $locked ) {
			self::assertStringNotContainsStringIgnoringCase( $locked, $html, $locked );
		}
		self::assertSame( 0, self::xpath( $html )->query( '//*[@id="ab-mode"]//*[@disabled]' )->length, 'The switch is never greyed out.' );
	}
}
