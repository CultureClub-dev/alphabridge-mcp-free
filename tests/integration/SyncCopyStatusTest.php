<?php
/**
 * The question of the live site whether an AI is connected on its staging
 * copy (V, part 2a; H1 to H3 of the order): A asks B with one more purpose
 * of the orders, status (AB_MCP_Sync_Pickup::ask_status()); B answers with
 * AB_MCP_Auth::connection_state() after the same question back as for a
 * package (AB_MCP_Sync_Order). The order goes to B through the test
 * fetcher of the pickup (B's route in a process of B, which asks A back
 * over HTTP), or through a fetcher of this file that answers as the case
 * says.
 *
 * R2 (H2): with a connection on B, A's finding says connected with the
 * time of the question and the card on A shows the row of the copy green;
 * without one, grey. The connection B has from before its role was
 * confirmed (the one of the setup) does not count (PA1). The body is
 * exactly the four keys, without label, prefix, hash, account or address;
 * on B no package, no mark and no stamp in last_used came of it.
 * R3 (H2, H3): fetching switched off on B: the code no_permit and no state
 * in the body. On B a request with the purpose status without a valid
 * question back is an unknown route, word for word, as is a sheet of
 * status with a cursor, a report or refs. On A: a copy that does not know
 * the purpose (an unknown route, with and without the sheet given) gives
 * the code no_answer; an error of the transport or a redirect
 * no_connection, also with the sheet given; an answer of the right shape
 * whose sheet was never given, no_answer. The sentence of not_taken never
 * comes of it.
 * R4 (H1, H2): a finding of another pair is not shown. While a fetch holds
 * the lock no question goes out and the open order of the fetch stays; the
 * fetch then goes on to its end. While the question runs, no fetch begins.
 * The question when the page opens ($due) asks once per STATUS_DUE, a
 * failed one counted; without $due (Check again) it asks every time.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_Admin;
use AB_MCP_IT_Sites;
use AB_MCP_Sync_Anchor;
use AB_MCP_Sync_Key;
use AB_MCP_Sync_Order;
use AB_MCP_Sync_Pickup;
use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

require_once __DIR__ . '/support/class-sync-pickup-test-fetcher.php';

/**
 * A fetcher of A that answers an order to B as the case says, after it
 * fetched the order sheet from A's own route where $give is set (as a copy
 * that took the order and then answered so).
 */
final class SyncCopyStatusFetcher {

	/** @var int Calls. */
	public $calls = 0;

	/** @var int|null Status of the sheet A gave, null where it was not asked for. */
	public $given = null;

	/** @var array|\WP_Error The answer. */
	private $answer;

	/** @var bool Whether the sheet is fetched first. */
	private $give;

	/**
	 * @param int|\WP_Error $status  Status of the answer, or the error.
	 * @param mixed         $data    Its body, as JSON.
	 * @param bool          $give    Fetch the sheet from A first.
	 * @param array         $headers Headers of the answer.
	 */
	public function __construct( $status, $data = null, bool $give = true, array $headers = array() ) {
		$this->give   = $give;
		$this->answer = is_wp_error( $status ) ? $status : array(
			'response' => array(
				'code'    => (int) $status,
				'message' => '',
			),
			'headers'  => $headers,
			'body'     => (string) wp_json_encode( $data ),
			'cookies'  => array(),
		);
	}

	/** @return array|\WP_Error */
	public function get( $url, array $args = array() ) {
		unset( $args );
		++$this->calls;
		if ( $this->give ) {
			parse_str( (string) parse_url( (string) $url, PHP_URL_QUERY ), $query );
			$this->given = AB_MCP_IT_Sites::request( 'a', 'GET', '/alphabridge/v1/staging-order-of', array( 'order' => (string) $query['order'] ), null, 'none' )['status'];
		}
		return $this->answer;
	}
}

final class SyncCopyStatusTest extends TestCase {
	use SyncMediaHelpers;

	protected function tearDown(): void {
		AB_MCP_Sync_Pickup::$clock = null;
		AB_MCP_Sync_Pickup::cancel();
		delete_option( AB_MCP_Sync_Pickup::OPTION_STATUS );
		parent::tearDown();
	}

	/* ------------------------------------------------------------ helpers */

	/** A connection of B's administrator on B, made after B's role was confirmed (its token is not known to anyone). */
	private static function connection_on_b( int $used_after = 0 ): void {
		$at     = (int) self::b( array( array( 'op' => 'staging_raw', 'as' => 's' ) ) )['s']['role']['at'];
		$tokens = self::tokens_of_b();
		self::assertGreaterThan( 0, $at );
		$tokens[] = array(
			'hash'      => hash( 'sha256', 'abmcp_' . bin2hex( random_bytes( 24 ) ) ),
			'prefix'    => 'abmcp_test00',
			'user_id'   => (int) AB_MCP_IT_Sites::site( 'b' )['admin']['user_id'],
			'label'     => 'Claude on the copy',
			'scope'     => 'full',
			'expires'   => 0,
			'created'   => $at + 1,
			'last_used' => 0 === $used_after ? 0 : $at + $used_after,
			'client_id' => 'claude-test',
		);
		self::b(
			array(
				array(
					'op'    => 'update_option',
					'name'  => 'ab_mcp_tokens',
					'value' => $tokens,
				),
			)
		);
	}

	/** The stored connections of B, past every cache. */
	private static function tokens_of_b(): array {
		$row = AB_MCP_IT_Sites::option_row( 'b', 'ab_mcp_tokens' );
		$out = null === $row ? array() : maybe_unserialize( (string) $row['option_value'] );
		return is_array( $out ) ? $out : array();
	}

	/** The card «Is your AI connected?» of A, as the page draws it. */
	private static function card(): DOMXPath {
		$m = new ReflectionMethod( AB_MCP_Admin::class, 'connected_card_html' );
		$doc = new DOMDocument();
		$doc->loadHTML( '<!doctype html><meta charset="utf-8"><body>' . (string) $m->invoke( new AB_MCP_Admin() ), LIBXML_NOERROR | LIBXML_NOWARNING );
		return new DOMXPath( $doc );
	}

	/** The row of the copy on A: dot, word, small line, its link (href, text). */
	private static function copy_row(): array {
		$x  = self::card();
		$li = $x->query( '//li[contains(@class, "ab-linked__row")]' )->item( 0 );
		$text = static fn( string $q ): string => trim( (string) preg_replace( '/\s+/u', ' ', (string) ( $x->query( $q, $li )->item( 0 )->textContent ?? '' ) ) );
		$a    = $x->query( './/a', $li )->item( 0 );
		return array(
			'name'  => $text( './/*[@class="ab-linked__name"]' ),
			'dot'   => (string) preg_replace( '/^.*ab-linked__dot--(\w+).*$/', '$1', (string) ( $x->query( './/*[contains(@class, "ab-linked__dot")]', $li )->item( 0 )?->getAttribute( 'class' ) ?? '' ) ),
			'word'  => $text( './/*[@class="ab-linked__word"]' ),
			'small' => $text( './/*[@class="ab-linked__small"]' ),
			'href'  => null === $a ? '' : $a->getAttribute( 'href' ),
			'go'    => null === $a ? '' : trim( (string) preg_replace( '/\s+/u', ' ', $a->textContent ) ),
		);
	}

	/** A sheet of B's route for A's order, as the pickup gives it (SyncOrderTest). */
	private static function sheet( string $purpose = 'status', array $over = array() ): array {
		$secret = bin2hex( random_bytes( 32 ) );
		$order  = bin2hex( random_bytes( 16 ) );
		return array(
			'order'  => $order,
			'secret' => $secret,
			'sheet'  => array_merge(
				array(
					'format'      => 'ab-sync-order/1',
					'order'       => $order,
					'purpose'     => $purpose,
					'cursor'      => null,
					'report_hash' => null,
					'refs'        => array(),
					'live'        => AB_MCP_Sync_Key::site_form( AB_MCP_IT_Sites::url( 'a' ) ),
					'staging'     => AB_MCP_Sync_Key::site_form( AB_MCP_IT_Sites::url( 'b' ) ),
					'key_id'      => (string) AB_MCP_Sync_Anchor::active()['key_id'],
					'expires'     => time() + 120,
					'secret'      => hash( 'sha256', $secret ),
				),
				$over
			),
		);
	}

	/** The step of op order on B: GET with the order and its secret, the sheet as A's answer. */
	private static function step( array $o, string $as, array $over = array() ): array {
		return array_merge(
			array(
				'op'      => 'order',
				'as'      => $as,
				'query'   => array( 'order' => $o['order'] ),
				'headers' => array( 'X-AlphaBridge-Order-Secret' => $o['secret'] ),
				'answer'  => array(
					'status' => 200,
					'body'   => wp_json_encode( $o['sheet'] ),
				),
			),
			$over
		);
	}

	/** What WordPress answers for a route it does not know, read on A. */
	private static function no_route(): array {
		$response = rest_do_request( new \WP_REST_Request( 'GET', '/alphabridge/v1/staging-nowhere' ) );
		return rest_get_server()->response_to_data( $response, false );
	}

	/* -------------------------------------------------------------- R2 */

	public function testWithAConnectionOnTheCopyTheLiveSiteShowsItGreenAsOfItsQuestion(): void {
		self::pair();
		$before_setup = self::tokens_of_b();
		self::assertNotSame( array(), $before_setup, 'B has the connection of the setup.' );

		// The connection of the setup was made before B's role: it does not count (PA1).
		$fetcher = new SyncPickupTestFetcher();
		$asked   = time();
		$found   = AB_MCP_Sync_Pickup::ask_status( $fetcher );
		self::assertIsArray( $found, is_string( $found ) ? $found : wp_json_encode( $found ) );
		self::assertSame( array( '', false, false, 0 ), array( $found['code'], $found['connected'], $found['writes'], $found['last_used'] ), wp_json_encode( $fetcher->orders ) );
		self::assertGreaterThanOrEqual( $asked, $found['at'] );
		self::assertSame( AB_MCP_Sync_Anchor::pair_print(), $found['pair'] );
		self::assertSame( $found, AB_MCP_Sync_Pickup::copy_status(), 'Stored as the finding of this pair.' );
		$row = self::copy_row();
		self::assertSame( array( 'Staging copy', 'off', 'Not connected yet' ), array( $row['name'], $row['dot'], $row['word'] ) );
		self::assertSame( 'Checked ' . wp_date( 'Y-m-d H:i', $found['at'] ), $row['small'] );
		self::assertStringStartsWith( 'Connect on the copy', $row['go'] );
		self::assertSame( AB_MCP_Sync_Key::site_form( AB_MCP_IT_Sites::url( 'b' ) ) . '/wp-admin/admin.php?page=alphabridge-connection#ab-connect', $row['href'] );

		// A connection made on B since: connected, with its last use.
		self::connection_on_b( 30 );
		$tokens_b = self::tokens_of_b();
		$made_b   = self::b( array( array( 'op' => 'order_made', 'as' => 'm' ) ) )['m'];
		$fetcher  = new SyncPickupTestFetcher();
		$found    = AB_MCP_Sync_Pickup::ask_status( $fetcher );
		self::assertIsArray( $found );
		$at_b = (int) self::b( array( array( 'op' => 'staging_raw', 'as' => 's' ) ) )['s']['role']['at'];
		self::assertSame( array( '', true, true, $at_b + 30 ), array( $found['code'], $found['connected'], $found['writes'], $found['last_used'] ), 'B has write access on (pair()).' );

		// The body: exactly the four keys, nothing of the connection itself.
		self::assertCount( 1, $fetcher->orders );
		$got = $fetcher->orders[0];
		self::assertSame( 200, $got['status'] );
		self::assertSame( 'no-store', $got['headers']['Cache-Control'] ?? null );
		self::assertSame(
			array(
				'purpose'   => 'status',
				'connected' => true,
				'writes'    => true,
				'last_used' => $at_b + 30,
			),
			$got['data']
		);
		$body = (string) wp_json_encode( $got['data'] );
		foreach ( array( 'Claude', 'abmcp_', 'claude-test', $tokens_b[ count( $tokens_b ) - 1 ]['hash'], AB_MCP_IT_Sites::url( 'b' ), 'user' ) as $not ) {
			self::assertStringNotContainsString( $not, $body );
		}
		self::assertSame( 0, $got['user'], 'After the route no account is logged in.' );
		// On B: no package, no mark, no stamp.
		self::assertSame( $made_b, self::b( array( array( 'op' => 'order_made', 'as' => 'm' ) ) )['m'], 'No package and no mark on B.' );
		self::assertSame( $tokens_b, self::tokens_of_b(), 'No stamp in last_used on B.' );

		$row = self::copy_row();
		self::assertSame( array( 'ok', 'Connected' ), array( $row['dot'], $row['word'] ) );
		self::assertSame( 'Last used ' . wp_date( 'Y-m-d H:i', $at_b + 30 ) . ' · Checked ' . wp_date( 'Y-m-d H:i', $found['at'] ), $row['small'] );
		self::assertStringStartsWith( 'Open the copy', $row['go'] );
		self::assertSame( AB_MCP_Sync_Key::site_form( AB_MCP_IT_Sites::url( 'b' ) ) . '/wp-admin/admin.php?page=alphabridge-connection#ab-connected', $row['href'] );
		self::assertFalse( get_option( AB_MCP_Sync_Pickup::OPTION ), 'The state of the pickup is not touched.' );
	}

	/* -------------------------------------------------------------- R3 */

	public function testFetchingSwitchedOffOnTheCopyGivesItsCodeAndNoState(): void {
		self::pair();
		self::connection_on_b( 30 );
		self::b( array( array( 'op' => 'order_forbid' ) ) );
		$fetcher = new SyncPickupTestFetcher();
		$found   = AB_MCP_Sync_Pickup::ask_status( $fetcher );
		self::assertIsArray( $found );
		self::assertSame( array( 'no_permit', false, false, 0 ), array( $found['code'], $found['connected'], $found['writes'], $found['last_used'] ) );
		self::assertSame( 409, $fetcher->orders[0]['status'] );
		self::assertSame( array( 'refused' => 'no_permit' ), $fetcher->orders[0]['data'], 'No state in the body.' );
	}

	/**
	 * A1 of Codex at the end of V: fetching switched off on the copy while
	 * it reads its connections for the answer: the same last check as
	 * before a package goes out, no state.
	 */
	public function testFetchingSwitchedOffWhileTheCopyReadsItsConnectionsGivesNoPermitAndNoState(): void {
		self::pair();
		self::connection_on_b( 30 );
		$got = self::b(
			array(
				self::step( self::sheet(), 'before' ),
				self::step( self::sheet(), 'during', array( 'off_during' => true ) ),
			)
		);
		self::assertSame( 200, $got['before']['status'], 'The counter-check: without the switch the state. ' . wp_json_encode( $got['before']['data'] ) );
		self::assertNotNull( AB_MCP_IT_Sites::option_row( 'b', AB_MCP_Sync_Order::OPTION_OFF ), 'The switch went off during the second answer.' );
		self::assertSame( 409, $got['during']['status'], wp_json_encode( $got['during']['data'] ) );
		self::assertSame( array( 'refused' => 'no_permit' ), $got['during']['data'], 'No state in the body.' );
		self::assertSame( 'no-store', $got['during']['headers']['Cache-Control'] ?? null );
	}

	public function testOnTheCopyAStatusWithoutAValidQuestionBackIsAnUnknownRoute(): void {
		self::pair();
		$ok     = self::sheet();
		$never  = self::sheet();
		$cursor = self::sheet( 'status', array( 'cursor' => array( 'package' => 'x' ) ) );
		$report = self::sheet( 'status', array( 'report_hash' => str_repeat( 'a', 64 ) ) );
		$refs   = self::sheet( 'status', array( 'refs' => array( array( 'kind' => 'post', 'ref' => '1' ) ) ) );
		$got    = self::b(
			array(
				self::step( $never, 'never', array( 'answer' => array( 'status' => 404, 'body' => '{"code":"rest_no_route"}' ) ) ),
				self::step( $cursor, 'cursor' ),
				self::step( $report, 'report' ),
				self::step( $refs, 'refs' ),
				self::step( $ok, 'ok' ),
				array(
					'op' => 'order_made',
					'as' => 'made',
				),
			)
		);
		self::assertSame( 200, $got['ok']['status'], 'The valid one: the route is there. ' . wp_json_encode( $got['ok']['data'] ) );
		self::assertSame( array( 'purpose', 'connected', 'writes', 'last_used' ), array_keys( $got['ok']['data'] ) );
		$no = self::no_route();
		foreach ( array( 'never', 'cursor', 'report', 'refs' ) as $case ) {
			self::assertSame( 404, $got[ $case ]['status'], $case );
			self::assertSame( $no, $got[ $case ]['data'], $case . ': word for word as a route WordPress does not know.' );
		}
		self::assertSame( array(), $got['made'], 'No package.' );
	}

	public function testEachOtherAnswerHasItsCodeAndNeverTheSentenceOfNotTaken(): void {
		self::pair();
		$no    = self::no_route();
		$shape = array(
			'purpose'   => 'status',
			'connected' => true,
			'writes'    => false,
			'last_used' => 5,
		);
		foreach ( array(
			'older copy, sheet given'     => array( new SyncCopyStatusFetcher( 404, $no ), 'no_answer', 200 ),
			'older copy, sheet not given' => array( new SyncCopyStatusFetcher( 404, $no, false ), 'no_answer', null ),
			'transport, sheet given'      => array( new SyncCopyStatusFetcher( new \WP_Error( 'http_request_failed', 'timeout' ) ), 'no_connection', 200 ),
			'transport, sheet not given'  => array( new SyncCopyStatusFetcher( new \WP_Error( 'http_request_failed', 'timeout' ), null, false ), 'no_connection', null ),
			'redirect'                    => array( new SyncCopyStatusFetcher( 302, $shape, true, array( 'location' => 'https://elsewhere.example/' ) ), 'no_connection', 200 ),
			'right shape, never given'    => array( new SyncCopyStatusFetcher( 200, $shape, false ), 'no_answer', null ),
			'a code, never given'         => array( new SyncCopyStatusFetcher( 409, array( 'refused' => 'key' ), false ), 'no_answer', null ),
			'a code, given'               => array( new SyncCopyStatusFetcher( 409, array( 'refused' => 'key' ) ), 'key', 200 ),
			'another code, given'         => array( new SyncCopyStatusFetcher( 409, array( 'refused' => 'busy' ) ), 'no_answer', 200 ),
			'a fifth key'                 => array( new SyncCopyStatusFetcher( 200, $shape + array( 'label' => 'Claude' ) ), 'no_answer', 200 ),
			'last_used a string'          => array( new SyncCopyStatusFetcher( 200, array( 'last_used' => '5' ) + $shape ), 'no_answer', 200 ),
			'last_used below 0'           => array( new SyncCopyStatusFetcher( 200, array( 'last_used' => -1 ) + $shape ), 'no_answer', 200 ),
			'connected not a bool'        => array( new SyncCopyStatusFetcher( 200, array( 'connected' => 1 ) + $shape ), 'no_answer', 200 ),
			'another purpose'             => array( new SyncCopyStatusFetcher( 200, array( 'purpose' => 'inventory' ) + $shape ), 'no_answer', 200 ),
		) as $case => list( $fetcher, $code, $given ) ) {
			// Each case on its own: that the copy is not connected any more (key) would stay for the silent answers after it (K1).
			delete_option( AB_MCP_Sync_Pickup::OPTION_BOARD );
			$found = AB_MCP_Sync_Pickup::ask_status( $fetcher );
			self::assertIsArray( $found, $case );
			self::assertSame( 1, $fetcher->calls, $case );
			self::assertSame( $given, $fetcher->given, $case . ': the sheet.' );
			self::assertSame( array( $code, false, false, 0 ), array( $found['code'], $found['connected'], $found['writes'], $found['last_used'] ), $case );
			self::assertNull( AB_MCP_Sync_Order::row( AB_MCP_Sync_Pickup::OPTION_ORDER ), $case . ': the order is closed.' );
		}
		$fetcher = new SyncCopyStatusFetcher( 200, $shape );
		self::assertSame( array( '', true, false, 5 ), array_values( array_intersect_key( AB_MCP_Sync_Pickup::ask_status( $fetcher ), array_flip( array( 'code', 'connected', 'writes', 'last_used' ) ) ) ), 'The counter-check: the right shape with its sheet given.' );
	}

	/* -------------------------------------------------------------- R4 */

	public function testAFindingOfAnotherPairIsNotShown(): void {
		self::pair();
		update_option(
			AB_MCP_Sync_Pickup::OPTION_STATUS,
			array(
				'pair'      => str_repeat( 'b', 64 ),
				'at'        => time(),
				'code'      => '',
				'connected' => true,
				'writes'    => true,
				'last_used' => time(),
			),
			false
		);
		self::assertNull( AB_MCP_Sync_Pickup::copy_status() );
		$row = self::copy_row();
		self::assertSame( array( 'off', 'Not checked yet.', '' ), array( $row['dot'], $row['word'], $row['small'] ) );
	}

	public function testWhileAFetchHoldsTheLockNoQuestionGoesOutAndTheFetchGoesOn(): void {
		self::pair();
		// A fetch runs: its lock and its open order, as order() keeps them during its request.
		$lock = AB_MCP_Sync_Order::lock( AB_MCP_Sync_Pickup::OPTION_LOCK, AB_MCP_Sync_Pickup::LOCK_TTL );
		self::assertIsString( $lock );
		$open = (string) wp_json_encode( array( 'hash' => hash( 'sha256', 'x' ), 'given' => false ) );
		self::assertTrue( AB_MCP_Sync_Order::put_row( AB_MCP_Sync_Pickup::OPTION_ORDER, $open ) );
		$fetcher = new SyncCopyStatusFetcher( 200, array() );
		self::assertSame( 'running', AB_MCP_Sync_Pickup::ask_status( $fetcher ) );
		self::assertSame( 0, $fetcher->calls, 'No question went out.' );
		self::assertSame( $open, AB_MCP_Sync_Order::row( AB_MCP_Sync_Pickup::OPTION_ORDER ), 'The open order of the fetch stays.' );
		self::assertNull( AB_MCP_Sync_Pickup::copy_status(), 'No finding.' );
		AB_MCP_Sync_Order::unlock( AB_MCP_Sync_Pickup::OPTION_LOCK, $lock );

		// The fetch goes on to its end.
		$t                         = 0.0;
		AB_MCP_Sync_Pickup::$clock = static function () use ( &$t ) {
			return $t += 30.0;
		};
		$pickup = new SyncPickupTestFetcher();
		$said   = AB_MCP_Sync_Pickup::begin( true, $pickup );
		for ( $i = 0; is_string( $said ) && 'done' !== ( AB_MCP_Sync_Pickup::state()['stage'] ?? null ) && $i < 40; $i++ ) {
			$said = AB_MCP_Sync_Pickup::go_on( $pickup );
		}
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_message() : '' );
		self::assertSame( 'done', AB_MCP_Sync_Pickup::state()['stage'] ?? null );
	}

	public function testWhileTheQuestionRunsNoFetchBegins(): void {
		self::pair();
		$inner   = new SyncPickupTestFetcher();
		$begun   = null;
		$fetcher = new class( $inner, $begun ) {
			public $begun;
			private $inner;
			public function __construct( $inner, &$begun ) {
				$this->inner = $inner;
			}
			public function get( $url, array $args = array() ) {
				$this->begun = AB_MCP_Sync_Pickup::begin( true, $this->inner );
				return $this->inner->get( $url, $args );
			}
		};
		$found = AB_MCP_Sync_Pickup::ask_status( $fetcher );
		self::assertIsArray( $found );
		self::assertSame( '', $found['code'] );
		self::assertInstanceOf( \WP_Error::class, $fetcher->begun );
		self::assertSame( 'ab_mcp_sync_pickup_running', $fetcher->begun->get_error_code() );
		self::assertFalse( get_option( AB_MCP_Sync_Pickup::OPTION ), 'No fetch began.' );
	}

	public function testOnOpeningThePageItAsksOncePerFiveMinutesCheckAgainEveryTime(): void {
		self::pair();
		$failed = new SyncCopyStatusFetcher( 404, self::no_route() );
		self::assertSame( 'no_answer', AB_MCP_Sync_Pickup::ask_status( $failed, true )['code'] );
		$again = new SyncCopyStatusFetcher( 404, self::no_route() );
		$kept  = AB_MCP_Sync_Pickup::ask_status( $again, true );
		self::assertSame( 0, $again->calls, 'A failed question counts: not asked again on opening.' );
		self::assertSame( 'no_answer', $kept['code'] );

		$check = new SyncPickupTestFetcher();
		self::assertSame( '', AB_MCP_Sync_Pickup::ask_status( $check )['code'], 'Check again asks at once.' );
		self::assertCount( 1, $check->calls );
		$check2 = new SyncPickupTestFetcher();
		AB_MCP_Sync_Pickup::ask_status( $check2 );
		self::assertCount( 1, $check2->calls, 'And again.' );

		// Older than five minutes: opening the page asks.
		$old       = get_option( AB_MCP_Sync_Pickup::OPTION_STATUS );
		$old['at'] = time() - AB_MCP_Sync_Pickup::STATUS_DUE - 1;
		update_option( AB_MCP_Sync_Pickup::OPTION_STATUS, $old, false );
		$due = new SyncPickupTestFetcher();
		self::assertGreaterThan( $old['at'], AB_MCP_Sync_Pickup::ask_status( $due, true )['at'] );
		self::assertCount( 1, $due->calls );
	}

	/**
	 * B7 of Codex at the end of V: where this site cannot store the order
	 * (a fault of its own database), nothing goes out, the last finding
	 * stays and the row says nothing of the copy (no no_answer, whose way
	 * is to update the copy).
	 */
	public function testAnOrderThisSiteCannotStoreLeavesTheLastFinding(): void {
		self::pair();
		$shape = array(
			'purpose'   => 'status',
			'connected' => true,
			'writes'    => false,
			'last_used' => 5,
		);
		$found = AB_MCP_Sync_Pickup::ask_status( new SyncCopyStatusFetcher( 200, $shape ) );
		self::assertIsArray( $found );
		self::assertSame( '', $found['code'] );
		$broken = static function ( $query ) {
			return 0 === strpos( ltrim( (string) $query ), 'INSERT INTO' ) && false !== strpos( (string) $query, "'" . AB_MCP_Sync_Pickup::OPTION_ORDER . "'" ) ? 'SELECT * FROM ab_it_no_such_table' : $query;
		};
		add_filter( 'query', $broken );
		try {
			$fetcher = new SyncCopyStatusFetcher( 200, $shape );
			$said    = AB_MCP_Sync_Pickup::ask_status( $fetcher );
		} finally {
			remove_filter( 'query', $broken );
		}
		self::assertSame( 'failed', $said, is_array( $said ) ? wp_json_encode( $said ) : '' );
		self::assertSame( 0, $fetcher->calls, 'Nothing went out.' );
		self::assertSame( $found, AB_MCP_Sync_Pickup::copy_status(), 'The last finding stays.' );
		$row = self::copy_row();
		self::assertSame( array( 'ok', 'Connected' ), array( $row['dot'], $row['word'] ) );
		self::assertStringStartsWith( 'Open the copy', $row['go'] );
		self::assertNull( AB_MCP_Sync_Order::row( AB_MCP_Sync_Pickup::OPTION_LOCK ), 'The lock is given back.' );
	}

	/**
	 * C2 of Codex at the end of V: the handler, run in a process of its own
	 * of the live site as admin-post.php runs it, asks with the fetcher of
	 * the shipped code; the suite's fetcher is not there. The copy of this
	 * suite answers over http, which that fetcher refuses before a request
	 * (only https): the code no_connection, the finding stored.
	 */
	public function testTheHandlerAsksWithTheShippedFetcherInAFreshRequest(): void {
		self::pair();
		$out = \AB_MCP_IT_Process::calls(
			'a',
			array(
				'require' => array( __DIR__ . '/support/copy-status-call.php' ),
				'calls'   => array(
					array(
						'call' => 'class_exists',
						'args' => array( 'AB_MCP_Test_Sync_Fetcher', false ),
						'as'   => 'suite',
					),
					array(
						'call'   => 'ab_it_copy_status_call',
						'as'     => 'handler',
						'expect' => 'result',
					),
				),
			)
		)['results'];
		self::assertFalse( $out['suite'], 'The fetcher of the suite is not in that process.' );
		self::assertTrue( $out['handler']['fetcher'], 'The fetcher of the shipped code is loaded with the plugin.' );
		self::assertSame( 'json', $out['handler']['end'], wp_json_encode( $out['handler'] ) );
		$answer = $out['handler']['answer'];
		self::assertSame( array( 'state', 'at', 'code' ), array_keys( (array) $answer ), wp_json_encode( $answer ) );
		self::assertSame( array( 'bad', 'no_connection' ), array( $answer['state'], $answer['code'] ) );
		wp_cache_delete( AB_MCP_Sync_Pickup::OPTION_STATUS, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		self::assertSame( $answer['at'], AB_MCP_Sync_Pickup::copy_status()['at'] ?? null, 'Stored as the finding of this pair.' );
	}

	public function testOnlyAPersonAsksAndOnlyWithAConfirmedKey(): void {
		// Paired, the key of B not confirmed here.
		self::assertIsArray( \AB_MCP_Staging::save( 'production', AB_MCP_IT_Sites::url( 'b' ), 'staging', self::admin(), 'form' ) );
		self::assertNull( AB_MCP_Sync_Anchor::pair_print() );
		$fetcher = new SyncCopyStatusFetcher( 200, array() );
		self::assertSame( 'anchor', AB_MCP_Sync_Pickup::ask_status( $fetcher ) );
		self::assertSame( 0, $fetcher->calls, 'Without a confirmed key nothing is asked.' );

		self::pair();
		wp_set_current_user( 0 );
		$refused = AB_MCP_Sync_Pickup::ask_status( $fetcher );
		wp_set_current_user( self::admin() );
		self::assertInstanceOf( \WP_Error::class, $refused, 'Not without a person.' );
		self::assertSame( 0, $fetcher->calls );
		self::assertNull( AB_MCP_Sync_Pickup::copy_status() );
	}
}
