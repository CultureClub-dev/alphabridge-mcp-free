<?php
/**
 * The row of the staging copy in «Is your AI connected?» on the live site,
 * its handler and the red row (V, part 2b; A1, PA2 and PB1 to PB3 of the
 * order of V, F3 A of the Steuerung: the page never waits).
 *
 * What must hold:
 *
 * - The page build never asks the copy: with a pair, its key confirmed here
 *   and no finding (or one older than five minutes) the row only carries
 *   the mark for the question the browser asks in the background, no
 *   request goes out, nothing is stored, no lock or order is taken, and
 *   «Checking…» is no word of the server (a red case where it asks).
 * - T6: the form «Check again» stands once, with its handler and nonce,
 *   only on a live site with a pair and a confirmed key.
 * - The one handler (A1): a POST with manage_options and the nonce
 *   ab_mcp_copy_status; the form goes back to the card with its notice,
 *   the background question gets exactly the state, the time of the
 *   question, the code and, where it worked, the four values of the copy;
 *   nothing else, never a text. A GET goes back to the card and asks
 *   nothing (PB2 e). Without the right or the nonce it ends as every form;
 *   where this is no confirmed live site with a pair or the key is not
 *   confirmed, nothing is asked. Check again asks every time; the question
 *   on opening once per five minutes (PA2).
 * - While a fetch holds the lock nothing is asked, the row keeps its
 *   finding and the form says «A fetch is running. Check again in a
 *   moment.», never «Checked.» (PB2 c).
 * - A question that failed is red: «Not reachable» and ONE short line with
 *   its way, the sentence of its case (said()) or, for an answer that is
 *   no answer, «Update AlphaBridge on the copy, …» (PB1, PB3); with «Open
 *   the copy» and «Check again».
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Admin;
use AB_MCP_Sync_Anchor;
use AB_MCP_Sync_Order;
use AB_MCP_Sync_Pickup;
use AB_MCP_Tool_Registry;
use AbTestExit;
use AbTestJsonExit;
use DOMDocument;
use DOMElement;
use DOMXPath;
use PHPUnit\Framework\TestCase;
use WP_Error;

require_once __DIR__ . '/../includes/class-page-cache.php';
require_once __DIR__ . '/../includes/class-preview-protection.php';
require_once __DIR__ . '/../includes/class-staging-gate.php';
require_once __DIR__ . '/../includes/tools/class-tools-staging.php';
require_once __DIR__ . '/sync-run-stubs.php';
require_once __DIR__ . '/SyncTrustSites.php';

/**
 * In its own processes: the classes of the order and the pickup load only
 * here, so the other tests of the page see the plugin as before.
 */
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
#[\PHPUnit\Framework\Attributes\PreserveGlobalState( false )]
final class AICopyStatusTest extends TestCase {

	use SyncTrustSites;

	/** The staging copy (SyncTrustSites). */
	const COPY = 'https://staging.example.com';

	const RUNNING = 'A fetch is running. Check again in a moment.';

	const CHECKED = 'Checked. The result is shown in the card “Is your AI connected?”.';

	/** A fault of this site: the question or its finding could not be stored (B7 of Codex at the end of V). */
	const FAILED = 'The check could not be saved on this site; the card shows the last result. Check again. If it stays so, the database of this site is not accepting changes at the moment; check again later.';

	/** The short line of an answer that is no answer (no_answer), sentence 18 after PB1. */
	const UPDATE = 'Update AlphaBridge on the copy, then check its page AlphaBridge → Staging.';

	/** The copy does not answer now (k6), and it is not connected any more (k7). */
	const SILENT = 'The copy does not answer right now. Open it to see whether it is still there.';
	const LOST   = 'Your staging copy is no longer connected. Reconnect it on the page AlphaBridge → Staging.';

	protected function setUp(): void {
		require_once __DIR__ . '/../includes/sync/class-sync-order.php';
		require_once __DIR__ . '/../includes/sync/class-sync-pickup.php';
		ab_test_reset();
		$GLOBALS['ab_test_can'] = static fn( string $cap ): bool => 'manage_options' === $cap;
		$_GET                   = array();
		$_POST                  = array();
		$_REQUEST               = array();
		// The staging site resolves to a public address (no lookup in the tests).
		add_filter( 'ab_mcp_outbound_addresses', static fn() => array( '93.184.216.34' ), 10, 2 );
	}

	protected function tearDown(): void {
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
		unset( $_SERVER['REQUEST_METHOD'] );
	}

	/* ------------------------------------------------------------ helpers */

	private static function registry(): AB_MCP_Tool_Registry {
		$r = new AB_MCP_Tool_Registry();
		$r->set_current_group( 'content', 'Posts & Pages' );
		$r->register( 'wp_list_posts', array( 'description' => 'List posts.' ) );
		return $r;
	}

	/** Both sites paired, the key of the copy confirmed here, on the live site: the print of the pair. */
	private function fetchable(): string {
		$this->paired();
		$this->anchored();
		$this->on( 'live' );
		$print = AB_MCP_Sync_Anchor::pair_print();
		self::assertIsString( $print );
		return $print;
	}

	/** «AI Connection» as the page draws it. */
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
		return null === $node ? '' : trim( (string) preg_replace( '/\s+/u', ' ', $node->textContent ) );
	}

	/** The row of the copy: the element, its tone, word, small line, its link (text, href) and forms. */
	private static function copy_row( string $html ): array {
		$x  = self::xpath( $html );
		$li = $x->query( '//section[@id="ab-connected"]//li[contains(@class, "ab-linked__row")]' )->item( 0 );
		self::assertInstanceOf( DOMElement::class, $li );
		self::assertSame( 'Staging copy', self::text( $x->query( './/*[@class="ab-linked__name"]', $li )->item( 0 ) ) );
		$dot = $x->query( './/*[contains(@class, "ab-linked__dot")]', $li )->item( 0 );
		$a   = $x->query( './/a', $li )->item( 0 );
		return array(
			'el'    => $li,
			'x'     => $x,
			'tone'  => $dot instanceof DOMElement ? (string) preg_replace( '/^.*ab-linked__dot--(\w+).*$/', '$1', $dot->getAttribute( 'class' ) ) : '',
			'word'  => self::text( $x->query( './/*[@class="ab-linked__word"]', $li )->item( 0 ) ),
			'small' => self::text( $x->query( './/*[@class="ab-linked__small"]', $li )->item( 0 ) ),
			'go'    => $a instanceof DOMElement ? self::text( $a ) : '',
			'href'  => $a instanceof DOMElement ? $a->getAttribute( 'href' ) : '',
			'forms' => $x->query( './/form', $li ),
			'due'   => $li->hasAttribute( 'data-ab-copy-due' ),
		);
	}

	/** The texts of the notices of a page. */
	private static function notices( string $html ): array {
		$out = array();
		foreach ( self::xpath( $html )->query( '//div[contains(concat(" ", normalize-space(@class), " "), " notice ")]/p' ) as $p ) {
			$out[] = self::text( $p );
		}
		return $out;
	}

	/** A finding of this pair, as ask_status() writes it. */
	private static function found( string $print, array $over = array() ): array {
		$found = array_replace(
			array(
				'pair'      => $print,
				'at'        => time() - 60,
				'code'      => '',
				'connected' => true,
				'writes'    => false,
				'last_used' => time() - 3600,
			),
			$over
		);
		update_option( AB_MCP_Sync_Pickup::OPTION_STATUS, $found, false );
		return $found;
	}

	/**
	 * The copy answers each order with $status and $data, after it fetched
	 * the sheet of the order from this site where $give is set (the route of
	 * the sheet, as the copy's question back reaches it). Its public route
	 * gives $public with the status 404, nothing where that is null.
	 */
	private static function copy_answers( $status, $data = null, bool $give = true, ?array $public = null ): void {
		$GLOBALS['ab_test_http_answer'] = static function ( string $url ) use ( $status, $data, $give, $public ) {
			$route = 0 === strpos( $url, self::COPY . '/?rest_route=/alphabridge/v1/staging-key&' );
			if ( 0 !== strpos( $url, self::COPY . '/' ) || ( $route && null === $public ) ) {
				// Not the copy (the self-test of the firewall on «AI Connection»), or its public route in silence.
				return new WP_Error( 'http_request_failed', 'No network in the tests.' );
			}
			if ( $route ) {
				$status = 404;
				$data   = $public;
				$give   = false;
			}
			if ( $give ) {
				parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $query );
				$request = new \WP_REST_Request();
				$request->set_method( 'GET' );
				$request->set_route( '/' . AB_MCP_REST_NAMESPACE . AB_MCP_Sync_Pickup::ROUTE );
				$request->set_query_params( array( 'order' => (string) ( $query['order'] ?? '' ) ) );
				self::assertInstanceOf( \WP_REST_Response::class, AB_MCP_Sync_Pickup::serve( null, null, $request ), 'The sheet is given.' );
			}
			if ( $status instanceof WP_Error ) {
				return $status;
			}
			return array(
				'response' => array(
					'code'    => (int) $status,
					'message' => '',
				),
				'headers'  => array(),
				'body'     => (string) wp_json_encode( $data ),
				'cookies'  => array(),
			);
		};
	}

	/** The body of a copy with a connection used at $used. */
	private static function body( bool $connected = true, int $used = 1766000000 ): array {
		return array(
			'purpose'   => 'status',
			'connected' => $connected,
			'writes'    => false,
			'last_used' => $connected ? $used : 0,
		);
	}

	/**
	 * Send the form «Check again» (or the question of the browser, with
	 * reply=json) to its handler: how it ended, as kind and what came with
	 * it (the address of a redirect, the text of a die, the JSON).
	 */
	private static function send( array $post, string $method = 'POST' ): array {
		$_SERVER['REQUEST_METHOD'] = $method;
		$_POST                     = $post;
		$_REQUEST                  = $post;
		try {
			( new AB_MCP_Admin( self::registry() ) )->handle_copy_status();
			self::fail( 'The handler ended without an answer.' );
		} catch ( AbTestJsonExit $json ) {
			return array( 'json', $json->payload, $json->status );
		} catch ( AbTestExit $exit ) {
			return array( $exit->kind, $exit->detail, $exit->status );
		} finally {
			$_POST    = array();
			$_REQUEST = array();
		}
	}

	private static function nonce(): string {
		return 'nonce-ab_mcp_copy_status';
	}

	/** The requests that went to the copy so far. */
	private static function to_copy(): array {
		return array_values(
			array_filter(
				$GLOBALS['ab_test_http'],
				static fn( array $call ): bool => 0 === strpos( $call['url'], self::COPY . '/' )
			)
		);
	}

	/** Nothing went out and nothing was taken: no request to the copy, no finding written, no lock, no order. */
	private static function asked_nothing( string $case, $finding = false ): void {
		self::assertSame( array(), self::to_copy(), $case . ': no request to the copy.' );
		self::assertSame( $finding, get_option( AB_MCP_Sync_Pickup::OPTION_STATUS ), $case . ': the finding as it was.' );
		self::assertNull( AB_MCP_Sync_Order::row( AB_MCP_Sync_Pickup::OPTION_LOCK ), $case . ': no lock.' );
		self::assertNull( AB_MCP_Sync_Order::row( AB_MCP_Sync_Pickup::OPTION_ORDER ), $case . ': no order.' );
	}

	/* ----------------------------------------- the page never asks (F3 A) */

	public function testThePageBuildNeverAsksItMarksTheRowForTheBrowser(): void {
		$print = $this->fetchable();
		$GLOBALS['ab_test_http'] = array();
		self::copy_answers( 200, self::body() );

		// No finding: due, and still nothing asked.
		$row = self::copy_row( self::page() );
		self::asked_nothing( 'no finding' );
		self::assertTrue( $row['due'], 'The browser asks when the page opens.' );
		self::assertSame( array( 'off', 'Not checked yet.' ), array( $row['tone'], $row['word'] ) );
		self::assertStringNotContainsString( 'Checking', self::text( $row['el'] ), '«Checking…» is written by the script alone.' );

		// A finding older than five minutes: due.
		$old = self::found( $print, array( 'at' => time() - AB_MCP_Sync_Pickup::STATUS_DUE - 1 ) );
		$row = self::copy_row( self::page() );
		self::asked_nothing( 'an old finding', $old );
		self::assertTrue( $row['due'] );
		self::assertSame( array( 'ok', 'Connected' ), array( $row['tone'], $row['word'] ), 'The last finding stands with its time meanwhile.' );
		self::assertStringContainsString( 'Checked ' . wp_date( 'Y-m-d H:i', $old['at'] ), $row['small'] );

		// A fresh one: not due.
		$fresh = self::found( $print, array( 'at' => time() - 10 ) );
		$row   = self::copy_row( self::page() );
		self::asked_nothing( 'a fresh finding', $fresh );
		self::assertFalse( $row['due'] );
	}

	/* ------------------------------------------------- T6: the form, once */

	public function testCheckAgainStandsOnceWithItsHandlerAndNonceOnlyWithAPairAndItsKey(): void {
		$print = $this->fetchable();
		foreach ( array(
			'no finding' => null,
			'connected'  => array(),
			'not yet'    => array( 'connected' => false, 'last_used' => 0 ),
			'red'        => array( 'code' => 'no_connection', 'connected' => false, 'last_used' => 0 ),
		) as $case => $over ) {
			null === $over ? delete_option( AB_MCP_Sync_Pickup::OPTION_STATUS ) : self::found( $print, $over );
			$html = self::page();
			$row  = self::copy_row( $html );
			self::assertSame( 1, $row['forms']->length, $case . ': one form in the row.' );
			$form = $row['forms']->item( 0 );
			self::assertSame( 'post', strtolower( $form->getAttribute( 'method' ) ), $case );
			self::assertSame( 'https://example.test/wp-admin/admin-post.php', $form->getAttribute( 'action' ), $case );
			$fields = array();
			foreach ( $row['x']->query( './/input', $form ) as $in ) {
				$fields[ $in->getAttribute( 'name' ) ] = $in->getAttribute( 'value' );
			}
			self::assertSame( 'ab_mcp_copy_status', $fields['action'] ?? null, $case );
			self::assertSame( self::nonce(), $fields['_wpnonce'] ?? null, $case );
			self::assertArrayNotHasKey( 'due', $fields, $case . ': the form never asks as the opening does.' );
			self::assertSame( 'Check again', self::text( $row['x']->query( './/button', $form )->item( 0 ) ), $case );
			self::assertSame( 1, substr_count( $html, 'value="ab_mcp_copy_status"' ), $case . ': once on the page.' );
		}

		// Paired, the key not confirmed: no form (AIConnectedCardTest has the row).
		delete_option( AB_MCP_Sync_Anchor::OPTION );
		self::assertNull( AB_MCP_Sync_Anchor::pair_print() );
		self::assertStringNotContainsString( 'ab_mcp_copy_status', self::page() );
		// On the copy: no form.
		$this->on( 'staging' );
		self::assertStringNotContainsString( 'ab_mcp_copy_status', self::page() );
	}

	/* ------------------------------------------------- the one handler (A1) */

	public function testTheBackgroundQuestionGetsTheFindingAndNothingElse(): void {
		$this->fetchable();
		self::copy_answers( 200, self::body( true, 1766000000 ) );
		$asked = time();
		list( $kind, $json, $status ) = self::send(
			array(
				'_wpnonce' => self::nonce(),
				'reply'    => 'json',
				'due'      => '1',
			)
		);
		self::assertSame( array( 'json', 200 ), array( $kind, $status ) );
		self::assertCount( 1, self::to_copy(), 'One question to the copy.' );
		self::assertSame( array( 'state', 'at', 'code', 'purpose', 'connected', 'writes', 'last_used' ), array_keys( $json ) );
		self::assertGreaterThanOrEqual( $asked, $json['at'] );
		self::assertSame(
			array(
				'state'     => 'ok',
				'at'        => $json['at'],
				'code'      => '',
				'purpose'   => 'status',
				'connected' => true,
				'writes'    => false,
				'last_used' => 1766000000,
			),
			$json
		);
		self::assertSame( '', AB_MCP_Sync_Pickup::copy_status()['code'], 'Stored as the finding of this pair.' );

		// The opening again within five minutes: the same finding, not asked again.
		list( , $again ) = self::send(
			array(
				'_wpnonce' => self::nonce(),
				'reply'    => 'json',
				'due'      => '1',
			)
		);
		self::assertCount( 1, self::to_copy(), 'Once per five minutes on opening.' );
		self::assertSame( $json, $again );

		// Check again (no due) asks every time, also from the script.
		self::copy_answers( 200, self::body( false ) );
		list( , $check ) = self::send(
			array(
				'_wpnonce' => self::nonce(),
				'reply'    => 'json',
			)
		);
		self::assertCount( 2, self::to_copy(), 'Check again asks at once.' );
		self::assertSame( array( 'off', '', false, 0 ), array( $check['state'], $check['code'], $check['connected'], $check['last_used'] ) );
	}

	public function testTheFormGoesBackToTheCardWithItsNotice(): void {
		$this->fetchable();
		self::copy_answers( 200, self::body() );
		list( $kind, $to ) = self::send( array( '_wpnonce' => self::nonce() ) );
		self::assertSame( 'redirect', $kind );
		self::assertSame( 'https://example.test/wp-admin/admin.php?page=alphabridge-connection&ab_notice=copy_checked#ab-connected', $to );
		self::assertCount( 1, self::to_copy() );

		$_GET = array( 'ab_notice' => 'copy_checked' );
		self::assertContains( self::CHECKED, self::notices( self::page() ) );
		self::assertSame( 'Connected', self::copy_row( self::page() )['word'] );
	}

	public function testOnlyAPostWithTheRightAndTheNonceAsks(): void {
		$this->fetchable();
		self::copy_answers( 200, self::body() );

		list( $kind, $to ) = self::send( array( '_wpnonce' => self::nonce() ), 'GET' );
		self::assertSame( array( 'redirect', 'https://example.test/wp-admin/admin.php?page=alphabridge-connection#ab-connected' ), array( $kind, $to ), 'A GET goes back to the card without a sentence.' );
		self::asked_nothing( 'a GET' );

		self::assertSame( 'die', self::send( array( '_wpnonce' => 'nonce-ab_mcp_firewall_check' ) )[0], 'Another nonce.' );
		self::assertSame( 'die', self::send( array( 'reply' => 'json' ) )[0], 'No nonce.' );
		self::asked_nothing( 'without the nonce' );

		$GLOBALS['ab_test_can'] = static fn(): bool => false;
		self::assertSame( 'die', self::send( array( '_wpnonce' => self::nonce() ) )[0], 'Without manage_options.' );
		$GLOBALS['ab_test_can'] = static fn( string $cap ): bool => 'manage_options' === $cap;
		self::asked_nothing( 'without the right' );

		// The key not confirmed here: nothing asked, back to the card, whose row says the way.
		delete_option( AB_MCP_Sync_Anchor::OPTION );
		self::assertSame( array( 'redirect', 'https://example.test/wp-admin/admin.php?page=alphabridge-connection#ab-connected' ), array_slice( self::send( array( '_wpnonce' => self::nonce() ) ), 0, 2 ) );
		list( , $json ) = self::send(
			array(
				'_wpnonce' => self::nonce(),
				'reply'    => 'json',
			)
		);
		self::assertSame(
			array(
				'state' => 'off',
				'at'    => 0,
				'code'  => 'anchor',
			),
			$json
		);
		self::asked_nothing( 'without a confirmed key' );

		// On the copy, and on a site whose role is open: no question.
		foreach ( array( 'the copy' => 'staging', 'role open' => '' ) as $case => $site ) {
			if ( '' === $site ) {
				$this->on( 'live' );
				\AB_MCP_Settings::set( \AB_MCP_Staging::KEY, array() );
			} else {
				$this->on( $site );
			}
			$GLOBALS['ab_test_http'] = array();
			list( , $json ) = self::send(
				array(
					'_wpnonce' => self::nonce(),
					'reply'    => 'json',
				)
			);
			self::assertSame(
				array(
					'state' => 'off',
					'at'    => 0,
					'code'  => 'role',
				),
				$json,
				$case
			);
			self::assertSame( array(), self::to_copy(), $case . ': no request.' );
		}
	}

	/* --------------------------------------------- the lock held (PB2 c) */

	public function testWhileAFetchHoldsTheLockTheRowKeepsItsFindingAndSaysAFetchIsRunning(): void {
		$print = $this->fetchable();
		$found = self::found( $print, array( 'at' => time() - 120 ) );
		self::copy_answers( 200, self::body( false ) );
		$lock = AB_MCP_Sync_Order::lock( AB_MCP_Sync_Pickup::OPTION_LOCK, AB_MCP_Sync_Pickup::LOCK_TTL );
		self::assertIsString( $lock );

		list( $kind, $to ) = self::send( array( '_wpnonce' => self::nonce() ) );
		self::assertSame( array( 'redirect', 'https://example.test/wp-admin/admin.php?page=alphabridge-connection&ab_notice=copy_running#ab-connected' ), array( $kind, $to ) );
		list( , $json ) = self::send(
			array(
				'_wpnonce' => self::nonce(),
				'reply'    => 'json',
			)
		);
		self::assertSame(
			array(
				'state' => 'ok',
				'at'    => $found['at'],
				'code'  => 'running',
			),
			$json,
			'The finding the row keeps, and why nothing was asked.'
		);
		self::assertSame( array(), self::to_copy(), 'No question while the lock is held.' );
		self::assertSame( $found, get_option( AB_MCP_Sync_Pickup::OPTION_STATUS ) );

		$_GET = array( 'ab_notice' => 'copy_running' );
		$html = self::page();
		$notices = self::notices( $html );
		self::assertContains( self::RUNNING, $notices );
		self::assertSame( array(), preg_grep( '/^Checked/', $notices ), 'Never «Checked.».' );
		$row = self::copy_row( $html );
		self::assertSame( array( 'ok', 'Connected' ), array( $row['tone'], $row['word'] ) );
		self::assertStringContainsString( 'Checked ' . wp_date( 'Y-m-d H:i', $found['at'] ), $row['small'], 'The last finding with its time.' );
		AB_MCP_Sync_Order::unlock( AB_MCP_Sync_Pickup::OPTION_LOCK, $lock );
	}

	/* ------------------------------------------------- the red row (PB1) */

	public function testAFailedQuestionIsRedWithOneShortLineToItsWay(): void {
		$print = $this->fetchable();
		$copy  = 'https://staging.example.com/wp-admin/admin.php?page=alphabridge-connection#ab-connected';

		// Through the handler: the copy does not answer in time.
		self::copy_answers( new WP_Error( 'http_request_failed', 'timeout' ), null, false );
		list( , $json ) = self::send(
			array(
				'_wpnonce' => self::nonce(),
				'reply'    => 'json',
			)
		);
		self::assertSame( array( 'state', 'at', 'code' ), array_keys( $json ), 'A code, no values.' );
		self::assertSame( array( 'bad', 'no_connection' ), array( $json['state'], $json['code'] ) );

		// A copy that does not know the question (an older version).
		self::copy_answers( 404, array( 'code' => 'rest_no_route' ) );
		list( , $json ) = self::send(
			array(
				'_wpnonce' => self::nonce(),
				'reply'    => 'json',
			)
		);
		self::assertSame( array( 'bad', 'no_answer' ), array( $json['state'], $json['code'] ) );

		// A copy made again from the live site: silent, and its public route says that it is no staging site.
		require_once __DIR__ . '/../includes/sync/class-sync-copy.php';
		self::copy_answers( 404, array( 'code' => 'rest_no_route' ), false, array( 'code' => 'ab_mcp_staging_key_role', 'data' => array( 'site' => self::COPY ) ) );
		list( , $json ) = self::send(
			array(
				'_wpnonce' => self::nonce(),
				'reply'    => 'json',
			)
		);
		self::assertSame( array( 'state', 'at', 'code' ), array_keys( $json ), 'A code, no values.' );
		self::assertSame( array( 'bad', 'role' ), array( $json['state'], $json['code'] ) );
		self::assertSame( 'role', AB_MCP_Sync_Pickup::lost(), 'The page «Staging» knows it too.' );

		foreach ( AB_MCP_Sync_Pickup::STATUS_CODES as $code ) {
			self::found(
				$print,
				array(
					'code'      => $code,
					'connected' => false,
					'last_used' => 0,
				)
			);
			$row = self::copy_row( self::page() );
			self::assertSame( array( 'bad', 'Not reachable' ), array( $row['tone'], $row['word'] ), $code );
			$lost = in_array( $code, AB_MCP_Sync_Pickup::LOST, true );
			$ways = array( 'no_answer' => self::UPDATE, 'no_connection' => self::SILENT, 'key' => self::LOST, 'role' => self::LOST );
			self::assertSame( $ways[ $code ] ?? AB_MCP_Sync_Pickup::said( $code )->get_error_message(), $row['small'], $code . ': one line, its way.' );
			// Not connected any more: to the card on this site that leads back; else to the copy.
			self::assertStringStartsWith( $lost ? 'Reconnect' : 'Open the copy', $row['go'], $code );
			self::assertSame( $lost ? 'https://example.test/wp-admin/admin.php?page=alphabridge-staging#ab-copy-share' : $copy, $row['href'], $code );
			// The script sets the row in the same words and with the same button.
			$view = ( new \ReflectionMethod( AB_MCP_Admin::class, 'copy_view' ) )->invoke( new AB_MCP_Admin( self::registry() ), \AB_MCP_Staging::record()['pair'] );
			self::assertSame( $row['small'], $view['ways'][ $code ], $code );
			self::assertStringContainsString( '>' . ( $lost ? 'Reconnect' : 'Open the copy' ), $view['go'][ $code ] ?? $view['go']['bad'], $code );
			self::assertSame( 1, $row['forms']->length, $code . ': and Check again.' );
			self::assertStringNotContainsString( 'not take the confirmed order', self::text( $row['el'] ), $code . ': never the sentence of not_taken.' );
		}
	}

	/* ------------------------------------- after Codex at the end of V */

	/**
	 * B2: a red finding shows the time of its question beside the word
	 * («Not reachable · Checked …»); the small line stays the one line of
	 * its way. A green or grey one keeps the time in its small line.
	 */
	public function testARedFindingShowsItsTimeBesideTheWordAndKeepsItsOneWay(): void {
		$print = $this->fetchable();
		$found = self::found(
			$print,
			array(
				'at'        => time() - 86400,
				'code'      => 'no_connection',
				'connected' => false,
				'last_used' => 0,
			)
		);
		$row  = self::copy_row( self::page() );
		$when = $row['x']->query( './/*[@class="ab-linked__when"]', $row['el'] );
		self::assertSame( 1, $when->length, 'Beside the word.' );
		self::assertSame( 'Not reachable', $row['word'] );
		self::assertSame( '· Checked ' . wp_date( 'Y-m-d H:i', $found['at'] ), self::text( $when->item( 0 ) ) );
		self::assertSame( self::SILENT, $row['small'], 'The one line of its way.' );

		self::found( $print, array( 'at' => time() - 60 ) );
		$row = self::copy_row( self::page() );
		self::assertSame( '', self::text( $row['x']->query( './/*[@class="ab-linked__when"]', $row['el'] )->item( 0 ) ), 'Green: the time stays in the small line.' );
		self::assertStringContainsString( 'Checked ', $row['small'] );
	}

	/**
	 * B7: where the finding of a question cannot be saved here, the form
	 * never says «Checked.», the script keeps the row, and the last finding
	 * stands; the notice says it was this site, with the way.
	 */
	public function testAFindingThisSiteCannotSaveNeverSaysChecked(): void {
		$print = $this->fetchable();
		$found = self::found( $print, array( 'at' => time() - 120 ) );
		self::copy_answers( 200, self::body( false ) );
		// The database refuses the write of the finding: the old value stays.
		add_filter( 'pre_update_option_' . AB_MCP_Sync_Pickup::OPTION_STATUS, static fn( $value, $old ) => $old, 10, 2 );

		list( $kind, $to ) = self::send( array( '_wpnonce' => self::nonce() ) );
		self::assertSame( array( 'redirect', 'https://example.test/wp-admin/admin.php?page=alphabridge-connection&ab_notice=copy_failed#ab-connected' ), array( $kind, $to ) );
		self::assertCount( 1, self::to_copy(), 'The copy was asked.' );
		self::assertSame( $found, get_option( AB_MCP_Sync_Pickup::OPTION_STATUS ), 'The last finding stands.' );

		list( , $json ) = self::send(
			array(
				'_wpnonce' => self::nonce(),
				'reply'    => 'json',
			)
		);
		self::assertSame(
			array(
				'state' => 'ok',
				'at'    => $found['at'],
				'code'  => 'failed',
			),
			$json,
			'The finding the row keeps, and that this site failed.'
		);

		$_GET    = array( 'ab_notice' => 'copy_failed' );
		$html    = self::page();
		$notices = self::notices( $html );
		self::assertContains( self::FAILED, $notices );
		self::assertSame( array(), preg_grep( '/^Checked/', $notices ), 'Never «Checked.».' );
		$row = self::copy_row( $html );
		self::assertSame( array( 'ok', 'Connected' ), array( $row['tone'], $row['word'] ) );
		self::assertStringContainsString( 'Checked ' . wp_date( 'Y-m-d H:i', $found['at'] ), $row['small'] );
		// The words of the script (data-ab-copy; the stand-in of esc_attr() leaves the quotes of the JSON as they are).
		self::assertStringContainsString( '"failed":"' . self::FAILED . '"', $html, 'The script says the same.' );
	}
}
