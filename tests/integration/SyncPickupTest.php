<?php
/**
 * The pickup on the production site (T5, part P2): A fetches the state of B
 * with one click and «Continue fetching» (AB_MCP_Sync_Pickup). The order
 * goes to B through a test fetcher of this file: it runs the route of the
 * orders of B in a process of B (op order with ask), and B asks A back
 * over HTTP at A's own route of the order sheet; the chunks come from B
 * over HTTP (AB_MCP_Test_Sync_Fetcher). The integration sites are not
 * https, so the fetcher of production refuses them before a request.
 *
 * T5-4 (normal case): one click and Continue until the report of the
 * person is done; the entrance shows it with pieces; the same account over
 * the tool reads nothing of it.
 * T5-5 (A3): without the right, as a GET, with a wrong nonce or a token no
 * order and no request out; the order sheet for an unknown order, asked a
 * second time or after its time: rest_no_route word for word; the right
 * question gives the fixed fields and no content (the evidence that the
 * route is there).
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_Admin;
use AB_MCP_Auth;
use AB_MCP_IT_Sites;
use AB_MCP_IT_Sync_Steps;
use AB_MCP_Sync_Anchor;
use AB_MCP_Sync_Key;
use AB_MCP_Sync_Pickup;
use AB_MCP_Sync_Report;
use AB_MCP_Test_Sync_Fetcher;
use AB_MCP_Transfer;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;

/**
 * The fetcher of A in this test: an order to B runs B's route of the
 * orders in a process of B, which asks A back itself; everything else goes
 * to the integration sites over HTTP.
 */
final class SyncPickupTestFetcher {

	/** @var array[] Every call: url, args. */
	public $calls = array();

	/** @var array[] What B's route answered, per order. */
	public $orders = array();

	/** @var AB_MCP_Test_Sync_Fetcher */
	private $inner;

	/** @var array Fields of B's step of op order over the defaults. */
	private $over;

	/** @param array $over Fields of B's step (headers, answer, …) over the defaults. */
	public function __construct( array $over = array() ) {
		$this->inner = AB_MCP_Test_Sync_Fetcher::for_sites();
		$this->over  = $over;
	}

	/**
	 * GET as AB_MCP_Sync_Fetcher would, for the integration sites.
	 *
	 * @param string $url  Address.
	 * @param array  $args Request arguments.
	 * @return array|\WP_Error
	 */
	public function get( $url, array $args = array() ) {
		$this->calls[] = array(
			'url'  => (string) $url,
			'args' => $args,
		);
		if ( false === strpos( (string) $url, 'rest_route=/alphabridge/v1/staging-order&' ) || AB_MCP_Test_Sync_Fetcher::origin( (string) $url ) !== AB_MCP_Test_Sync_Fetcher::origin( AB_MCP_IT_Sites::url( 'b' ) ) ) {
			return $this->inner->get( $url, $args );
		}
		parse_str( (string) parse_url( (string) $url, PHP_URL_QUERY ), $query );
		unset( $query['rest_route'] );
		$step           = array_merge(
			array(
				'op'      => 'order',
				'as'      => 'r',
				'query'   => $query,
				'headers' => array( 'X-AlphaBridge-Order-Secret' => (string) ( $args['headers']['X-AlphaBridge-Order-Secret'] ?? '' ) ),
				'ask'     => true,
			),
			$this->over
		);
		$got            = AB_MCP_IT_Sync_Steps::run( 'b', array( $step ) )['r'];
		$this->orders[] = $got;
		return array(
			'response' => array(
				'code'    => (int) $got['status'],
				'message' => '',
			),
			'headers'  => (array) $got['headers'],
			'body'     => (string) wp_json_encode( $got['data'] ),
			'cookies'  => array(),
		);
	}
}

final class SyncPickupTest extends TestCase {
	use SyncMediaHelpers;

	protected function tearDown(): void {
		AB_MCP_Sync_Pickup::$clock = null;
		AB_MCP_Sync_Pickup::cancel();
		parent::tearDown();
	}

	/* ------------------------------------------------------------ T5-4 */

	public function testOneClickAndContinueFetchTheInventoryAndReckonTheReportOfThePerson(): void {
		self::pair();
		self::herbstfest();
		self::assertSame( 'ab_mcp_sync_report_unknown', self::entrance()['said']['code'] ?? null, 'Before: no report of the person.' );

		// One step per request: the clock jumps past the budget after each.
		$t                         = 0.0;
		AB_MCP_Sync_Pickup::$clock = static function () use ( &$t ) {
			return $t += 30.0;
		};
		$fetcher = new SyncPickupTestFetcher();
		$said    = AB_MCP_Sync_Pickup::begin( true, $fetcher );
		$clicks  = 1;
		while ( is_string( $said ) && 'done' !== ( AB_MCP_Sync_Pickup::state()['stage'] ?? null ) && $clicks < 40 ) {
			$said = AB_MCP_Sync_Pickup::go_on( $fetcher );
			++$clicks;
		}
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_code() . ': ' . $said->get_error_message() . ' ' . wp_json_encode( $fetcher->orders ) : '' );
		self::assertSame( 'done', AB_MCP_Sync_Pickup::state()['stage'] );
		self::assertGreaterThan( 1, $clicks, 'Continue went on with it.' );
		self::assertStringContainsString( 'AlphaBridge → Staging', $said );

		// The order: once to B, the secret in the header only.
		self::assertCount( 1, $fetcher->orders );
		self::assertSame( 200, $fetcher->orders[0]['status'], wp_json_encode( $fetcher->orders[0]['data'] ) );
		self::assertSame( 0, $fetcher->orders[0]['user'] );
		self::assertCount( 1, $fetcher->orders[0]['calls'], 'B asked A back once.' );
		$order = $fetcher->calls[0];
		self::assertMatchesRegularExpression( '~^' . preg_quote( AB_MCP_Sync_Key::site_form( AB_MCP_IT_Sites::url( 'b' ) ), '~' ) . '/\?rest_route=/alphabridge/v1/staging-order&order=[0-9a-f]{32}$~', $order['url'] );
		self::assertMatchesRegularExpression( '/^[0-9a-f]{64}$/', $order['args']['headers']['X-AlphaBridge-Order-Secret'] );
		self::assertSame( 0, $order['args']['redirection'] );
		self::assertNull( \AB_MCP_Sync_Order::row( AB_MCP_Sync_Pickup::OPTION_ORDER ), 'The order is closed.' );

		// The entrance of the person shows the report with its pieces.
		$entrance = self::entrance();
		self::assertNull( $entrance['said'], wp_json_encode( $entrance['said'] ) );
		self::assertTrue( $entrance['report']['done'] );
		self::assertNotSame( array(), $entrance['pieces'], 'The pieces of the report.' );
		self::assertStringContainsString( 'herbstfest', (string) wp_json_encode( $entrance['pieces'] ), 'The new post of B is a piece.' );

		// The same account over the tool reads nothing of it.
		$report_id = (string) $entrance['report']['report_id'];
		$token     = new ReflectionProperty( AB_MCP_Auth::class, 'current_token_hash' );
		$token->setValue( null, str_repeat( 'c', 64 ) );
		try {
			$read = AB_MCP_Sync_Report::call( array( 'report_id' => $report_id ) );
		} finally {
			$token->setValue( null, '' );
		}
		self::assertInstanceOf( \WP_Error::class, $read, 'The tool does not read the report of the person.' );
		self::assertSame( 'nothing', substr( (string) AB_MCP_Sync_Pickup::go_on( $fetcher )->get_error_code(), strlen( 'ab_mcp_sync_pickup_' ) ), 'Done: nothing to continue.' );
	}

	/* ------------------------------------------------------------ T5-5 */

	public function testOnlyAClickOfAPersonOrdersAndTheSheetGoesOutOnceBeforeItsTime(): void {
		self::pair();
		$out = 0;
		$count = static function ( $pre ) use ( &$out ) {
			++$out;
			return $pre;
		};
		add_filter( 'pre_http_request', $count, 1 );
		$nonce   = wp_create_nonce( 'ab_mcp_transfer_pickup' );
		$nothing = static function ( string $case, array $ended, string $how ) use ( &$out ): void {
			self::assertSame( $how, $ended[0], $case . ': ' . implode( ':', $ended ) );
			self::assertNull( AB_MCP_Sync_Pickup::state(), $case . ': no pickup.' );
			self::assertNull( \AB_MCP_Sync_Order::row( AB_MCP_Sync_Pickup::OPTION_ORDER ), $case . ': no order.' );
			self::assertSame( 0, $out, $case . ': no request out.' );
		};
		try {
			$admin  = get_current_user_id();
			$editor = wp_insert_user(
				array(
					'user_login' => 'redaktion-t5',
					'user_pass'  => wp_generate_password(),
					'role'       => 'editor',
				)
			);
			self::assertIsInt( $editor );
			wp_set_current_user( $editor );
			$nothing( 'without the right', self::clicked( array( '_wpnonce' => wp_create_nonce( 'ab_mcp_transfer_pickup' ) ) ), 'die' );
			wp_set_current_user( $admin );
			$nothing( 'as a GET', self::clicked( array( '_wpnonce' => $nonce ), 'GET' ), 'die' );
			$nothing( 'a wrong nonce', self::clicked( array( '_wpnonce' => wp_create_nonce( 'ab_mcp_transfer_take_x_1' ) ) ), 'die' );
			$token = new ReflectionProperty( AB_MCP_Auth::class, 'current_token_hash' );
			$token->setValue( null, str_repeat( 'd', 64 ) );
			try {
				$nothing( 'with a token', self::clicked( array( '_wpnonce' => $nonce ) ), 'redirect' );
				self::assertInstanceOf( \WP_Error::class, AB_MCP_Sync_Pickup::begin( true, new SyncPickupTestFetcher() ) );
				self::assertSame( 0, $out, 'with a token: begin() orders nothing either.' );
			} finally {
				$token->setValue( null, '' );
			}
			self::assertInstanceOf( \WP_Error::class, AB_MCP_Sync_Pickup::begin( false, new SyncPickupTestFetcher() ) );
			self::assertNull( AB_MCP_Sync_Pickup::state(), 'Not confirmed: no pickup.' );

			// The evidence: the same click with the right and the nonce
			// begins; the fetcher of production refuses the http address
			// of B before a request.
			self::assertSame( 'redirect', self::clicked( array( '_wpnonce' => $nonce ) )[0] );
			self::assertSame( 'ab_mcp_sync_not_https', AB_MCP_Sync_Pickup::state()['code'] ?? null );
			self::assertSame( 0, $out );
		} finally {
			remove_filter( 'pre_http_request', $count, 1 );
		}

		// The order sheet, asked over HTTP at A while the order is open.
		$fetcher = new class() {
			/** @var array What the route of A answered. */
			public $seen = array();
			public function get( $url, array $args = array() ) {
				parse_str( (string) parse_url( (string) $url, PHP_URL_QUERY ), $query );
				$ask  = static function ( string $order ): array {
					$got = AB_MCP_Test_Sync_Fetcher::for_sites()->get( AB_MCP_IT_Sites::url( 'a' ) . '/?rest_route=/alphabridge/v1/staging-order-of&order=' . $order, array( 'redirection' => 0 ) );
					return array(
						'status'  => (int) wp_remote_retrieve_response_code( $got ),
						'cache'   => (string) wp_remote_retrieve_header( $got, 'cache-control' ),
						'data'    => json_decode( (string) wp_remote_retrieve_body( $got ), true ),
					);
				};
				$this->seen['unknown'] = $ask( bin2hex( random_bytes( 16 ) ) );
				// After its time.
				$row     = (string) \AB_MCP_Sync_Order::row( AB_MCP_Sync_Pickup::OPTION_ORDER );
				$open    = json_decode( $row, true );
				$expired = array( 'expires' => time() - 1 ) + $open;
				\AB_MCP_Sync_Order::put_row( AB_MCP_Sync_Pickup::OPTION_ORDER, (string) wp_json_encode( $expired ) );
				$this->seen['expired'] = $ask( (string) $query['order'] );
				\AB_MCP_Sync_Order::put_row( AB_MCP_Sync_Pickup::OPTION_ORDER, $row );
				$this->seen['right']  = $ask( (string) $query['order'] );
				$this->seen['second'] = $ask( (string) $query['order'] );
				$this->seen['secret'] = (string) $args['headers']['X-AlphaBridge-Order-Secret'];
				$this->seen['order']  = (string) $query['order'];
				return new \WP_Error( 'ab_it_pickup_gone', 'No answer (test).' );
			}
		};
		$said = AB_MCP_Sync_Pickup::begin( true, $fetcher );
		$seen = $fetcher->seen;
		self::assertInstanceOf( \WP_Error::class, $said );
		self::assertSame( 'ab_mcp_sync_pickup_not_taken', $said->get_error_code(), 'The sheet went out, and no package came: not taken.' );
		$no_route = self::no_route();
		foreach ( array( 'unknown', 'expired', 'second' ) as $case ) {
			self::assertSame( 404, $seen[ $case ]['status'], $case );
			self::assertSame( $no_route, $seen[ $case ]['data'], $case . ': word for word as a route WordPress does not know.' );
		}
		$right = $seen['right'];
		self::assertSame( 200, $right['status'], 'The evidence: the route is there. ' . wp_json_encode( $right['data'] ) );
		self::assertSame( 'no-store', $right['cache'] );
		$keys = array_keys( $right['data'] );
		sort( $keys );
		self::assertSame( \AB_MCP_Sync_Order::FIELDS, $keys, 'The fixed fields and nothing else: no content.' );
		self::assertSame(
			array(
				'format'      => 'ab-sync-order/1',
				'order'       => $seen['order'],
				'purpose'     => 'inventory',
				'cursor'      => null,
				'report_hash' => null,
				'refs'        => array(),
				'live'        => AB_MCP_Sync_Key::site_form( AB_MCP_IT_Sites::url( 'a' ) ),
				'staging'     => AB_MCP_Sync_Key::site_form( AB_MCP_IT_Sites::url( 'b' ) ),
				'key_id'      => (string) AB_MCP_Sync_Anchor::active()['key_id'],
				'secret'      => hash( 'sha256', $seen['secret'] ),
			),
			array_diff_key( $right['data'], array( 'expires' => 0 ) )
		);
		self::assertGreaterThan( time(), $right['data']['expires'] );
		self::assertLessThanOrEqual( time() + 120, $right['data']['expires'] );
		self::assertNull( \AB_MCP_Sync_Order::row( AB_MCP_Sync_Pickup::OPTION_ORDER ), 'The order is closed.' );
	}

	/* ------------------------------------------------------------ helpers */

	/** The entrance of the person, as the page reads it. */
	private static function entrance(): array {
		$entrance = AB_MCP_Transfer::view()['entrance'] ?? null;
		self::assertIsArray( $entrance, 'The page reads the entrance of the person.' );
		return $entrance;
	}

	/** What WordPress answers for a route it does not know, read on A. */
	private static function no_route(): array {
		$response = rest_do_request( new \WP_REST_Request( 'GET', '/alphabridge/v1/staging-nowhere' ) );
		return rest_get_server()->response_to_data( $response, false );
	}

	/**
	 * The form of the pickup sent to its handler as $method: how it ended,
	 * die or redirect, with its text or address.
	 */
	private static function clicked( array $post, string $method = 'POST' ): array {
		$die      = static fn() => static function ( $message ) {
			throw new RuntimeException( 'die:' . ( is_wp_error( $message ) ? $message->get_error_message() : (string) $message ) );
		};
		$redirect = static function ( $location ) {
			throw new RuntimeException( 'redirect:' . (string) $location );
		};
		$before = $_SERVER['REQUEST_METHOD'] ?? null;
		add_filter( 'wp_die_handler', $die );
		add_filter( 'wp_redirect', $redirect );
		$_SERVER['REQUEST_METHOD'] = $method;
		$_POST                     = $post;
		$_REQUEST                  = $post;
		try {
			( new AB_MCP_Admin() )->handle_transfer_pickup();
		} catch ( RuntimeException $e ) {
			return explode( ':', $e->getMessage(), 2 );
		} finally {
			remove_filter( 'wp_die_handler', $die );
			remove_filter( 'wp_redirect', $redirect );
			$_POST    = array();
			$_REQUEST = array();
			if ( null === $before ) {
				unset( $_SERVER['REQUEST_METHOD'] );
			} else {
				$_SERVER['REQUEST_METHOD'] = $before;
			}
		}
		self::fail( 'The handler ended without dying or a redirect.' );
	}
}
