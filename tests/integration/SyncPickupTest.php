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
 * T5-6 (ways of failure): for each case and each code its own sentence with
 * its way, nothing taken over, and fetching again goes through after it.
 * At most RATE questions back to B per case (the rate of B is per minute;
 * setUp resets B).
 * F1 of «Pro-Klick» (test (i), N1, E3): the same click fetches the
 * environment of B after its inventory and the report compares it; what a
 * caller names (an object, a unit of code) comes with it, a unit without a
 * packer on B stays out; a copy of an older version gives neither and
 * fetching ends as before.
 * E-5 (part K3 of «Einrichtung»): with write access off on B one click and
 * Continue fetch to the piece on A; the AI connection (make, again, chunk,
 * a chunk of its package), a package whose mark stayed when fetching was
 * switched off, a switch that does not read and switching off give nothing
 * out, with write access off and on.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_Admin;
use AB_MCP_Auth;
use AB_MCP_IT_Sites;
use AB_MCP_Protected_Store;
use AB_MCP_Sync_Anchor;
use AB_MCP_Sync_Key;
use AB_MCP_Sync_Pickup;
use AB_MCP_Sync_Report;
use AB_MCP_Test_Sync_Fetcher;
use AB_MCP_Transfer;
use AB_MCP_Transfer_View;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;

require_once __DIR__ . '/support/class-sync-pickup-test-fetcher.php';

/**
 * A fetcher of A that answers an order as the test says, without B (a code
 * of B, a redirect, an error of the transport).
 */
final class SyncPickupCannedFetcher {

	/** @var int Calls. */
	public $calls = 0;

	/** @var array|\WP_Error The answer. */
	private $answer;

	/**
	 * @param int|\WP_Error $status Status of the answer, or the error.
	 * @param mixed         $data   Its body, as JSON.
	 */
	public function __construct( $status, $data = null ) {
		$this->answer = is_wp_error( $status ) ? $status : array(
			'response' => array(
				'code'    => (int) $status,
				'message' => '',
			),
			'headers'  => array(),
			'body'     => (string) wp_json_encode( $data ),
			'cookies'  => array(),
		);
	}

	/** @return array|\WP_Error */
	public function get( $url, array $args = array() ) {
		unset( $url, $args );
		++$this->calls;
		return $this->answer;
	}
}

/**
 * The fetcher of A for a copy of an older version (F1 of «Pro-Klick»): an
 * order of the environment or of code goes to no process of B; as a copy
 * whose route of the orders knows neither purpose, it takes the order sheet
 * of A (so A marks it given) and answers as WordPress answers a route it
 * does not know. Every other request goes to the fetcher of the pickup.
 */
final class SyncPickupOlderCopyFetcher {

	/** @var array[] Each order answered so: the purpose A had open, the purpose of the sheet A gave. */
	public $faked = array();

	/** @var SyncPickupTestFetcher */
	private $inner;

	public function __construct() {
		$this->inner = new SyncPickupTestFetcher();
	}

	/** @return array|\WP_Error */
	public function get( $url, array $args = array() ) {
		$open    = json_decode( (string) \AB_MCP_Sync_Order::row( AB_MCP_Sync_Pickup::OPTION_ORDER ), true );
		$purpose = is_array( $open ) ? (string) ( $open['purpose'] ?? '' ) : '';
		if ( false === strpos( (string) $url, 'rest_route=/alphabridge/v1/staging-order&' ) || ! in_array( $purpose, array( 'env', 'code' ), true ) ) {
			return $this->inner->get( $url, $args );
		}
		parse_str( (string) parse_url( (string) $url, PHP_URL_QUERY ), $query );
		$request = new \WP_REST_Request( 'GET', '/alphabridge/v1/staging-order-of' );
		$request->set_query_params( array( 'order' => (string) ( $query['order'] ?? '' ) ) );
		$sheet         = AB_MCP_Sync_Pickup::serve( null, null, $request );
		$this->faked[] = array( $purpose, $sheet instanceof \WP_REST_Response ? ( $sheet->get_data()['purpose'] ?? null ) : null );
		return array(
			'response' => array(
				'code'    => 404,
				'message' => '',
			),
			'headers'  => array(),
			'body'     => (string) wp_json_encode(
				array(
					'code'    => 'rest_no_route',
					'message' => 'No route was found matching the URL and request method.',
					'data'    => array( 'status' => 404 ),
				)
			),
			'cookies'  => array(),
		);
	}
}

/**
 * The fetcher of A for the orders of code (R1 of «Ablage»): notes what each
 * names, and answers one as the test says ($instead, by its refs and its
 * place), after it took the order sheet of A as the copy does; null: the
 * order goes to B, with a packer that takes units of one file.
 */
final class SyncPickupCodeFetcher {

	/** @var array[] The refs each order of code named. */
	public $asked = array();

	/** @var SyncPickupTestFetcher */
	private $inner;

	/** @var callable|null */
	private $instead;

	public function __construct( ?callable $instead = null ) {
		$this->inner   = new SyncPickupTestFetcher( array( 'packer' => 'files' ) );
		$this->instead = $instead;
	}

	/** @return array|\WP_Error */
	public function get( $url, array $args = array() ) {
		$open = json_decode( (string) \AB_MCP_Sync_Order::row( AB_MCP_Sync_Pickup::OPTION_ORDER ), true );
		if ( false === strpos( (string) $url, 'rest_route=/alphabridge/v1/staging-order&' ) || 'code' !== ( $open['purpose'] ?? null ) ) {
			return $this->inner->get( $url, $args );
		}
		$this->asked[] = array_column( $open['refs'], 'ref' );
		$answer        = null === $this->instead ? null : ( $this->instead )( end( $this->asked ), count( $this->asked ) );
		if ( null === $answer ) {
			return $this->inner->get( $url, $args );
		}
		parse_str( (string) parse_url( (string) $url, PHP_URL_QUERY ), $query );
		$request = new \WP_REST_Request( 'GET', '/alphabridge/v1/staging-order-of' );
		$request->set_query_params( array( 'order' => (string) ( $query['order'] ?? '' ) ) );
		AB_MCP_Sync_Pickup::serve( null, null, $request );
		return $answer;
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
		$prints  = array( AB_MCP_Sync_Pickup::footprint() );
		while ( is_string( $said ) && 'done' !== ( AB_MCP_Sync_Pickup::state()['stage'] ?? null ) && $clicks < 40 ) {
			$said     = AB_MCP_Sync_Pickup::go_on( $fetcher );
			$prints[] = AB_MCP_Sync_Pickup::footprint();
			++$clicks;
		}
		// Each click moved the print, a part of a package that arrived as well (Behebung S5): the page never counts it as standing still.
		foreach ( array_slice( $prints, 1 ) as $i => $print ) {
			self::assertNotSame( $prints[ $i ], $print, 'Click ' . ( $i + 2 ) . ' moved the print.' );
		}
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_code() . ': ' . $said->get_error_message() . ' ' . wp_json_encode( $fetcher->orders ) : '' );
		self::assertSame( 'done', AB_MCP_Sync_Pickup::state()['stage'] );
		self::assertGreaterThan( 1, $clicks, 'Continue went on with it.' );
		self::assertStringContainsString( 'AlphaBridge → Staging', $said );

		// The order of the inventory: once to B, the secret in the header
		// only; the same click went on with the environment (E3 of
		// «Pro-Klick») and the contents (P3).
		self::assertSame( array( 'inventory', 'env', 'objects', 'media' ), array_map( static fn( array $o ): string => (string) ( $o['data']['purpose'] ?? $o['status'] ), $fetcher->orders ) );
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

	/* ------------------------------------------------------------- E-5 */

	public function testWithWriteAccessOffThePairFetchesToThePieceAndNothingElseGoesOut(): void {
		self::pair();
		self::herbstfest();
		// A package of an AI connection, made with write access on by another administrator.
		$ai = self::b(
			array(
				array(
					'op'    => 'add_admin',
					'login' => 'ki-verbindung',
					'as'    => 'ki',
				),
				array(
					'op'   => 'as_user',
					'user' => '$ki',
				),
				array(
					'op'      => 'export',
					'purpose' => 'inventory',
					'as'      => 'package',
				),
				array(
					'op'  => 'write_access',
					'off' => true,
				),
			)
		)['package'];
		$off = 'ab_mcp_sync_order_off';

		// With write access off one click and Continue fetch the inventory, the environment, the contents and the media, to the piece.
		$t                         = 0.0;
		AB_MCP_Sync_Pickup::$clock = static function () use ( &$t ) {
			return $t += 30.0;
		};
		$fetcher = new SyncPickupTestFetcher();
		$said    = AB_MCP_Sync_Pickup::begin( true, $fetcher );
		for ( $clicks = 1; is_string( $said ) && 'done' !== ( AB_MCP_Sync_Pickup::state()['stage'] ?? null ) && $clicks < 40; $clicks++ ) {
			$said = AB_MCP_Sync_Pickup::go_on( $fetcher );
		}
		AB_MCP_Sync_Pickup::$clock = null;
		$why                       = is_wp_error( $said ) ? $said->get_error_code() . ': ' . $said->get_error_message() . ' ' . wp_json_encode( $fetcher->orders ) : '';
		self::assertStringContainsString( 'herbstfest', (string) wp_json_encode( self::entrance()['pieces'] ?? null ), 'The new post of B is a piece on A, with write access off on B. ' . $why );
		self::assertTrue( self::entrance()['report']['done'] ?? false );
		self::assertSame( array( 'inventory', 'env', 'objects', 'media' ), array_map( static fn( array $o ): string => (string) ( $o['data']['purpose'] ?? $o['status'] ), $fetcher->orders ) );

		// Nothing else goes out with write access off: neither the AI
		// connection (make, again, chunk, a chunk of its package) nor a
		// package of the pair where fetching is switched off or its switch
		// does not read.
		$marked = (string) self::b( array( array( 'op' => 'order_made', 'as' => 'm' ) ) )['m'][0]['package'];
		$query  = static fn( string $package, array $grant ): array => array(
			'package' => $package,
			'chunk'   => (string) $grant['chunk'],
			'expires' => (string) $grant['expires'],
			'sig'     => $grant['signature'],
		);
		$grant  = self::b(
			array(
				array(
					'op'         => 'grants',
					'package_id' => $marked,
					'count'      => 1,
					'now'        => time(),
					'as'         => 'g',
				),
			)
		)['g'][0];
		$q      = $query( $marked, $grant );
		$q_ai   = $query( (string) $ai['package_id'], $ai['fetch'][0] );
		$bind   = (string) self::b( array( array( 'op' => 'staging_raw', 'as' => 'raw' ) ) )['raw']['bind'];
		$got    = self::b(
			array(
				array(
					'op'      => 'export',
					'purpose' => 'inventory',
					'expect'  => 'error',
					'as'      => 'make',
				),
				array(
					'op'         => 'export_again',
					'package_id' => $marked,
					'expect'     => 'error',
					'as'         => 'again',
				),
				array(
					'op'         => 'export_chunk',
					'package_id' => $marked,
					'chunk'      => 0,
					'expect'     => 'error',
					'as'         => 'chunk',
				),
				array(
					'op'    => 'serve',
					'as'    => 'ai_off',
					'query' => $q_ai,
				),
				array(
					'op'    => 'serve',
					'as'    => 'pair_off',
					'query' => $q,
				),
				// As forbid() leaves it where the package could not be removed: switched off, its mark stays.
				array(
					'op'    => 'raw_option',
					'name'  => $off,
					'value' => serialize(
						array(
							'bind'    => $bind,
							'at'      => time(),
							'user_id' => 1,
						)
					),
				),
				array(
					'op'    => 'serve',
					'as'    => 'stuck_off',
					'query' => $q,
				),
				array( 'op' => 'write_access' ),
				array(
					'op'    => 'serve',
					'as'    => 'stuck_on',
					'query' => $q,
				),
				array(
					'op'    => 'serve',
					'as'    => 'ai_on',
					'query' => $q_ai,
				),
				array(
					'op'   => 'delete_option',
					'name' => $off,
				),
				array(
					'op'    => 'serve',
					'as'    => 'pair_on',
					'query' => $q,
				),
				array(
					'op'         => 'serve',
					'as'         => 'unread_on',
					'query'      => $q,
					'unreadable' => $off,
				),
				array(
					'op'  => 'write_access',
					'off' => true,
				),
				array(
					'op'    => 'serve',
					'as'    => 'unread_off',
					'query' => $q,
				),
				array(
					'op' => 'order_made',
					'as' => 'made',
				),
			)
		);
		foreach ( array( 'make', 'again', 'chunk' ) as $case ) {
			self::assertSame( 'ab_mcp_sync_export_mode', $got[ $case ]['code'] ?? null, $case . ': the AI connection stays refused. ' . wp_json_encode( $got[ $case ] ) );
		}
		self::assertSame( 200, $got['pair_off'], 'The chunk of the pair goes out with write access off.' );
		self::assertSame( 200, $got['ai_on'], 'The chunk of the AI connection goes out with write access on.' );
		self::assertSame( 200, $got['pair_on'] );
		foreach ( array( 'ai_off', 'stuck_off', 'stuck_on', 'unread_on', 'unread_off' ) as $case ) {
			self::assertNotSame( 200, $got[ $case ], $case . ': no chunk.' );
		}
		self::assertContains( $marked, array_column( $got['made'], 'package' ), 'The marks stay as they were.' );

		// A switch that does not read, or switched off: no order, with write access off and on.
		self::b( array( array( 'op' => 'delete_option', 'name' => \AB_MCP_Sync_Order::OPTION_RATE ) ) );
		self::refused( 'no_permit', new SyncPickupTestFetcher( array( 'unreadable' => $off ) ) );
		self::b( array( array( 'op' => 'write_access' ) ) );
		self::refused( 'no_permit', new SyncPickupTestFetcher( array( 'unreadable' => $off ) ) );
		self::b(
			array(
				array(
					'op'  => 'write_access',
					'off' => true,
				),
				array( 'op' => 'order_forbid' ),
			)
		);
		self::refused( 'no_permit', new SyncPickupTestFetcher() );
	}

	/* ------------------------------------------- F1 of «Pro-Klick» (i) */

	/**
	 * Test (i) of «Pro-Klick», F1 (E3): one click and Continue fetch the
	 * environment of B after its inventory, as a series of the route of the
	 * orders, and the report of the person compares it: a plugin that B
	 * has in another version is an entry of the environment (no longer
	 * «not compared»); the pieces stay as they were, and without a caller
	 * that names no package of code comes.
	 */
	public function testOneClickFetchesTheEnvironmentOfTheCopyAndTheReportComparesItsUnits(): void {
		self::pair();
		self::herbstfest();
		self::unit_apart();
		try {
			$fetcher = new SyncPickupTestFetcher();
			$said    = self::fetched( $fetcher );
			self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_code() . ': ' . $said->get_error_message() . ' ' . wp_json_encode( $fetcher->orders ) : '' );
			$purposes = self::purposes( $fetcher );
			self::assertSame( array( 'inventory', 'env' ), array_slice( $purposes, 0, 2 ), 'The environment right after the inventory. ' . wp_json_encode( $purposes ) );
			self::assertNotContains( 'code', $purposes, 'Nobody named units of code: no order of code.' );
			foreach ( $fetcher->orders as $order ) {
				self::assertSame( 200, $order['status'], 'Every order answered with a package. ' . wp_json_encode( $order['data'] ) );
			}
			$entries = self::report_entries();
			$unit    = self::env_entry( $entries, 'plugin', 'ab-it-inaktiv' );
			self::assertNotNull( $unit, 'The report compares the plugin of B. ' . wp_json_encode( array_values( array_filter( $entries, static fn( array $e ): bool => 'environment' === $e['kind'] ) ) ) );
			self::assertSame( 'differs', $unit['result'] ?? null, wp_json_encode( $unit ) );
			self::assertNotSame( 'not_compared', self::env_entry( $entries, 'environment', 'environment' )['result'] ?? null, 'No entry says the environment is not compared.' );
			self::assertStringContainsString( 'herbstfest', (string) wp_json_encode( self::entrance()['pieces'] ), 'The piece as before.' );
			self::assertSame( array(), AB_MCP_Sync_Pickup::code_of()['packages'] ?? null, 'No package of code.' );
		} finally {
			\AB_MCP_IT_Code::clear();
		}
	}

	/**
	 * F1 of «Pro-Klick» (N1): a caller that names objects and units of code
	 * gets them with the same click, for the report it is called with once:
	 * an object that is no piece (a pattern) in the packages of objects, the
	 * plugin in a package of code after the contents, which code_of() names.
	 * Where B makes no package of code (no packer there, as without Pro) the
	 * order answers code_none: the unit stays out, fetching ends done all the
	 * same and code_of() names no package.
	 */
	public function testWhatACallerNamesComesWithTheSameClickAndUnitsWithoutAPackerStayOut(): void {
		self::pair();
		self::herbstfest();
		self::unit_apart();
		$pattern = self::on_b( self::args( 'wp_block', 'muster-f1', '<!-- wp:paragraph --><p>Muster.</p><!-- /wp:paragraph -->' ) );
		\AB_MCP_Sync_Packers::register( 'code', \AlphaBridge\Tests\CodePackerSpy::class );
		try {
			$asked   = array();
			$names   = static function ( string $report_id ) use ( &$asked, $pattern ): array {
				$asked[] = $report_id;
				return array(
					'objects' => array(
						array(
							'kind' => 'post',
							'ref'  => (string) $pattern,
						),
					),
					'code'    => array(
						array(
							'kind' => 'plugin',
							'ref'  => 'ab-it-inaktiv',
						),
						array( 'kind' => 'plugin' ),
					),
				);
			};
			$fetcher = new SyncPickupTestFetcher( array( 'packer' => true ) );
			$said    = self::fetched( $fetcher, $names );
			self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_code() . ': ' . $said->get_error_message() . ' ' . wp_json_encode( $fetcher->orders ) : '' );
			$report_id = (string) ( self::entrance()['report']['report_id'] ?? '' );
			self::assertSame( array( $report_id ), $asked, 'Asked once, with the report of the person when it was done.' );
			$purposes = self::purposes( $fetcher );
			self::assertSame( 'code', end( $purposes ), 'The units of code last. ' . wp_json_encode( $purposes ) );
			self::assertSame( 1, count( array_keys( $purposes, 'code', true ) ), 'One order of code for the one unit; the entry without a ref is left out.' );
			$code = AB_MCP_Sync_Pickup::code_of();
			self::assertSame( $report_id, $code['report_id'] ?? null );
			self::assertCount( 1, $code['packages'] ?? array(), wp_json_encode( $code ) );
			$taken = \AB_MCP_Staging_Gate::as_person( static fn() => \AB_MCP_Sync_Import::taken( $code['packages'][0], 'code' ) );
			self::assertIsArray( $taken, is_wp_error( $taken ) ? $taken->get_error_message() : '' );
			self::assertSame( array( 'plugin:ab-it-inaktiv' ), array_map( static fn( array $k ): string => $k['kind'] . ':' . $k['subtype'], (array) $taken['manifest']['kinds'] ), 'The package holds the files of the plugin named.' );
			$lines = \AB_MCP_Staging_Gate::as_person(
				static function () use ( $report_id ) {
					$hash = (string) AB_MCP_Sync_Report::find( $report_id, (string) AB_MCP_Sync_Anchor::active()['source_id'] )['index']['report_hash'];
					return \AB_MCP_Sync_Engine::lines(
						array(
							'plan'        => array( 'packages' => \AB_MCP_Sync_Import::own_for( $hash ) ),
							'report_hash' => $hash,
						)
					);
				}
			);
			self::assertIsArray( $lines['lines'][ "post\0" . $pattern ]['content']['row'] ?? null, 'The pattern named is in the packages of objects for the report.' );

			// Without a packer on B: code_none, the unit stays out, done all the same.
			$plain = new SyncPickupTestFetcher();
			$said  = self::fetched( $plain, $names );
			self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_code() . ': ' . $said->get_error_message() . ' ' . wp_json_encode( $plain->orders ) : '' );
			$last = end( $plain->orders );
			self::assertSame( array( 409, 'code_none' ), array( $last['status'], $last['data']['refused'] ?? null ), wp_json_encode( $last ) );
			self::assertSame( array(), AB_MCP_Sync_Pickup::code_of()['packages'] ?? null, 'No package of code came.' );
			self::assertSame( '', AB_MCP_Sync_Pickup::state()['code'] ?? null, 'No refusal stands.' );
		} finally {
			\AB_MCP_Sync_Packers::forget();
			\AlphaBridge\Tests\CodePackerSpy::reset();
			\AB_MCP_IT_Code::clear();
		}
	}

	/**
	 * Fehlerweg of F1 of «Pro-Klick»: a copy of an older version takes the
	 * order sheet of an order of the environment or of code and answers it
	 * as a route it does not know. Fetching goes on without it, as before
	 * the environment was fetched: the report is done and says that the
	 * environment is not compared, the units named stay out, no refusal.
	 */
	public function testACopyOfAnOlderVersionGivesNoEnvironmentAndNoCodeAndFetchingEndsAsBefore(): void {
		self::pair();
		self::herbstfest();
		$fetcher = new SyncPickupOlderCopyFetcher();
		$said    = self::fetched(
			$fetcher,
			static fn(): array => array(
				'code' => array(
					array(
						'kind' => 'plugin',
						'ref'  => 'hello-dolly',
					),
				),
			)
		);
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_code() . ': ' . $said->get_error_message() : '' );
		self::assertSame( array( 'env', 'code' ), array_column( $fetcher->faked, 0 ), 'The copy took the sheet of both orders. ' . wp_json_encode( $fetcher->faked ) );
		self::assertSame( array( 'env', 'code' ), array_column( $fetcher->faked, 1 ), 'Each sheet named its purpose.' );
		self::assertSame( 'done', AB_MCP_Sync_Pickup::state()['stage'] ?? null );
		self::assertSame( '', AB_MCP_Sync_Pickup::state()['code'] ?? null, 'No refusal stands.' );
		self::assertSame( 'not_compared', self::env_entry( self::report_entries(), 'environment', 'environment' )['result'] ?? null, 'The report says the environment is not compared.' );
		self::assertStringContainsString( 'herbstfest', (string) wp_json_encode( self::entrance()['pieces'] ), 'The piece as before.' );
		self::assertSame( array(), AB_MCP_Sync_Pickup::code_of()['packages'] ?? null );
	}

	/* ------------------------------------------------------------ T5-5 */

	/** Files of B named as units of one file, by kind; what one fetching of them asked for and took over: orders (how many units each named) and units. */
	private static function files_fetched( array $units, ?callable $instead = null ): array {
		self::pair();
		self::herbstfest();
		$dirs  = array(
			'language' => AB_MCP_IT_Sites::docroot( 'b' ) . '/wp-content/languages',
			'upload'   => AB_MCP_IT_Sites::docroot( 'b' ) . '/wp-content/uploads-medien',
		);
		$named = array();
		$made  = array();
		foreach ( $units as $kind => $refs ) {
			wp_mkdir_p( $dirs[ $kind ] );
			foreach ( $refs as $ref ) {
				$made[]  = $dirs[ $kind ] . '/' . $ref;
				$named[] = array(
					'kind' => $kind,
					'ref'  => $ref,
				);
				file_put_contents( end( $made ), "The file $ref of the copy." );
			}
		}
		AB_MCP_Sync_Pickup::$pause = 0;
		\AlphaBridge\Tests\CodePackerSpy::reset(); // Its file holds the packer of this case as well.
		self::assertTrue( \AB_MCP_Sync_Packers::register( 'code', \AlphaBridge\Tests\CodePackerFiles::class ) );
		try {
			$fetcher = new SyncPickupCodeFetcher( $instead );
			$said    = self::fetched( $fetcher, static fn(): array => array( 'code' => $named ) );
			self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_code() . ': ' . $said->get_error_message() . ' ' . wp_json_encode( $fetcher->asked ) : '' );
			self::assertSame( 'done', AB_MCP_Sync_Pickup::state()['stage'] ?? null );
			$came = array();
			foreach ( AB_MCP_Sync_Pickup::code_of()['packages'] ?? array() as $id ) {
				$taken = \AB_MCP_Staging_Gate::as_person( static fn() => \AB_MCP_Sync_Import::taken( $id, 'code' ) );
				self::assertIsArray( $taken, is_wp_error( $taken ) ? $taken->get_error_message() : '' );
				$came[] = array_column( (array) $taken['manifest']['kinds'], 'subtype' );
			}
			return array(
				'orders' => array_map( 'count', $fetcher->asked ),
				'came'   => $came,
			);
		} finally {
			AB_MCP_Sync_Pickup::$pause = 2;
			\AB_MCP_Sync_Packers::forget();
			\AlphaBridge\Tests\CodePackerSpy::reset();
			foreach ( $made as $file ) {
				unlink( $file );
			}
		}
	}

	/** $n names of files of a kind, sorted. */
	private static function files( int $n, string $end ): array {
		return array_map( static fn( int $i ): string => sprintf( 'ab-it-ablage-%02d.%s', $i, $end ), range( 1, $n ) );
	}

	/**
	 * Prüft: files of one kind come together in one package, however many
	 * there are, each kind in one of its own.
	 */
	public function testUnitsOfOneFileComeTogetherInOnePackageAKind(): void {
		$json = self::files( 12, 'json' );
		$pdf  = self::files( 3, 'pdf' );
		self::assertSame(
			array(
				'orders' => array( 12, 3 ),
				'came'   => array( $json, $pdf ),
			),
			self::files_fetched( array( 'language' => $json, 'upload' => $pdf ) )
		);
	}

	/**
	 * Prüft: a file the copy cannot pack stays out alone; every other one of
	 * its order comes.
	 */
	public function testAFileThatCannotBePackedStaysOutAlone(): void {
		$json = self::files( 12, 'json' );
		$some = self::files_fetched( array( 'language' => array_merge( array_slice( $json, 0, 7 ), array( 'ab-it-ablage-unpacked.json' ), array_slice( $json, 7 ) ) ) );
		$came = array_merge( ...$some['came'] );
		sort( $came );
		self::assertSame( $json, $came, 'Every other file came. ' . wp_json_encode( $some ) );
		self::assertLessThan( 12, count( $some['orders'] ), 'Not one order a file. ' . wp_json_encode( $some ) );
	}

	/**
	 * Prüft: a copy that knows no order of several units gives them one by
	 * one, as before; the live site asks for several once only.
	 */
	public function testACopyThatKnowsNoOrderOfSeveralUnitsIsAskedOneByOne(): void {
		$json = self::files( 4, 'json' );
		$none = array(
			'response' => array(
				'code'    => 404,
				'message' => '',
			),
			'headers'  => array(),
			'body'     => '{"code":"rest_no_route"}',
			'cookies'  => array(),
		);
		self::assertSame(
			array(
				'orders' => array( 4, 1, 1, 1, 1 ),
				'came'   => array_map( static fn( string $ref ): array => array( $ref ), $json ),
			),
			self::files_fetched( array( 'language' => $json ), static fn( array $refs ): ?array => 1 < count( $refs ) ? $none : null )
		);
	}

	/**
	 * Prüft: an order of several units the copy does not answer in time comes
	 * in halves, and while the copy still works on it the live site waits.
	 */
	public function testAnOrderOfSeveralUnitsNotAnsweredInTimeComesInHalves(): void {
		$json = self::files( 8, 'json' );
		$busy = array(
			'response' => array(
				'code'    => 409,
				'message' => '',
			),
			'headers'  => array(),
			'body'     => '{"refused":"busy"}',
			'cookies'  => array(),
		);
		self::assertSame(
			array(
				'orders' => array( 8, 4, 4, 4 ),
				'came'   => array( array_slice( $json, 0, 4 ), array_slice( $json, 4 ) ),
			),
			self::files_fetched( array( 'language' => $json ), static fn( array $refs, int $n ) => 1 === $n ? new \WP_Error( 'http_request_failed', 'cURL error 28 (test).' ) : ( 2 === $n ? $busy : null ) )
		);
	}

	/** The packages of the area in, by gid: their entries, the oldest first. */
	private static function packages(): array {
		$stock = AB_MCP_Protected_Store::stock( 'in' );
		self::assertIsArray( $stock, is_wp_error( $stock ) ? $stock->get_error_code() . ': ' . $stock->get_error_message() : '' );
		return array_column( $stock, null, 'gid' );
	}

	/** Fetch as a person with $room bytes beside what the packages of the area in hold now and the fixed part a package declares. */
	private static function fetched_with_room( int $room ) {
		$bytes = array_sum( array_column( self::packages(), 'used' ) ) + \AB_MCP_Sync_Import::RECORD_MAX + \AB_MCP_Sync_Import::HELD_MAX + $room;
		$limit = static fn() => $bytes;
		self::b( array( array( 'op' => 'delete_option', 'name' => \AB_MCP_Sync_Order::OPTION_RATE ) ) );
		add_filter( \AB_MCP_Store_Budget::FILTER_BYTES, $limit );
		try {
			return self::fetched( new SyncPickupTestFetcher() );
		} finally {
			remove_filter( \AB_MCP_Store_Budget::FILTER_BYTES, $limit );
		}
	}

	/**
	 * Prüft: where the store has no room, a fetching takes that of this
	 * person's earlier packages, and a backup stays; its own packages stay
	 * also where that is not enough.
	 */
	public function testAFetchingTakesTheRoomOfTheEarlierPackagesOfThePerson(): void {
		self::pair();
		self::herbstfest();
		self::assertIsString( self::fetched( new SyncPickupTestFetcher() ) );
		$first  = self::packages();
		$backup = AB_MCP_Protected_Store::open( 'backups', array( 'run_id' => 3 ) );
		self::assertIsString( $backup );
		self::assertNotSame( array(), $first );

		$said = self::fetched_with_room( 0 );
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_code() . ': ' . $said->get_error_message() : '' );
		self::assertSame( 'done', AB_MCP_Sync_Pickup::state()['stage'] ?? null );
		$second = array_diff_key( self::packages(), $first );
		self::assertCount( AB_MCP_Sync_Pickup::state()['packages'], $second, 'Every package of the second fetching is here.' );
		self::assertNotSame( array(), array_diff_key( $first, self::packages() ), 'Packages of the first one went.' );
		self::assertSame( array( $backup ), array_column( AB_MCP_Protected_Store::groups( 'backups' ), 'gid' ), 'The backup stays.' );

		// Room for the first package alone: it stays, though the fetching ends.
		$most = max( array_column( self::packages(), 'used' ) );
		$said = self::fetched_with_room( $most - array_sum( array_column( self::packages(), 'used' ) ) );
		self::assertSame( 'ab_mcp_sync_pickup_too_much', is_wp_error( $said ) ? $said->get_error_code() : wp_json_encode( $said ) );
		$state = get_option( AB_MCP_Sync_Pickup::OPTION );
		self::assertNotSame( array(), $state['packages'], 'It took one over.' );
		foreach ( array_merge( $state['packages'], $state['env'] ) as $id ) {
			self::assertContains( \AB_MCP_Sync_Import::LABEL . $id, array_column( self::packages(), 'label' ), 'A package the fetching names stays.' );
		}
	}

	/** Prüft: the packages of another person stay, also where a fetching ends for want of room. */
	public function testTheEarlierPackagesOfAnotherPersonStayWhereTheRoomIsMissing(): void {
		self::pair();
		self::herbstfest();
		self::assertIsString( self::fetched( new SyncPickupTestFetcher() ) );
		$first = self::packages();
		$admin = get_current_user_id();
		$other = username_exists( 'zweite-r3' ) ? (int) username_exists( 'zweite-r3' ) : wp_insert_user(
			array(
				'user_login' => 'zweite-r3',
				'user_pass'  => wp_generate_password(),
				'role'       => 'administrator',
			)
		);
		self::assertIsInt( $other );
		wp_set_current_user( $other );
		try {
			$said = self::fetched_with_room( 0 );
		} finally {
			wp_set_current_user( $admin );
		}
		self::assertSame( 'ab_mcp_sync_pickup_too_much', is_wp_error( $said ) ? $said->get_error_code() : wp_json_encode( $said ) );
		self::assertSame( $first, self::packages(), 'Nothing of the first person went.' );
	}

	/**
	 * What a person reads where a fetching cannot take everything (rule R6 of
	 * «Ablage»). Prüft: at the most packages one report takes, with a file
	 * still to come, the sentence says that the copy has more files than fit
	 * and what she can do, and the page begins anew instead of trying again by
	 * itself; the same where the budget of the store is used up; a store that
	 * cannot be written keeps its own sentence.
	 * Sonst: she frees space on a disk that has enough, or tries again forever.
	 */
	public function testAFetchingThatCannotTakeEverythingSaysWhatThePersonCanDo(): void {
		self::pair();
		self::herbstfest();
		$file = AB_MCP_IT_Sites::docroot( 'b' ) . '/wp-content/languages/ab-it-ablage-01.json';
		wp_mkdir_p( dirname( $file ) );
		file_put_contents( $file, 'The file of the copy.' );
		\AlphaBridge\Tests\CodePackerSpy::reset();
		self::assertTrue( \AB_MCP_Sync_Packers::register( 'code', \AlphaBridge\Tests\CodePackerFiles::class ) );
		$t                         = 0.0;
		AB_MCP_Sync_Pickup::$clock = static function () use ( &$t ) {
			return $t += 30.0;
		};
		try {
			$fetcher = new SyncPickupCodeFetcher();
			$units   = array(
				array(
					'kind' => 'language',
					'ref'  => basename( $file ),
				),
				array(
					'kind' => 'plugin',
					'ref'  => 'ab-it-aktiv',
				),
			);
			$names   = static fn(): array => array( 'code' => $units );
			$said    = AB_MCP_Sync_Pickup::begin( true, $fetcher, $names );
			for ( $i = 0; $i < 60 && is_string( $said ) && 'units' !== AB_MCP_Sync_Pickup::state()['stage']; $i++ ) {
				$said = AB_MCP_Sync_Pickup::go_on( $fetcher, $names );
			}
			self::assertSame( 'units', AB_MCP_Sync_Pickup::state()['stage'] );
			$state             = get_option( AB_MCP_Sync_Pickup::OPTION );
			$state['code_ids'] = array_map( static fn( int $n ): string => str_pad( dechex( $n ), 32, '0', STR_PAD_LEFT ), range( 1, \AB_MCP_Sync_Proposal::MAX_PACKAGES - count( $state['contents'] ) - 1 ) );
			update_option( AB_MCP_Sync_Pickup::OPTION, $state, false );
			for ( $i = 0; $i < 10 && is_string( $said ) && 'done' !== AB_MCP_Sync_Pickup::state()['stage']; $i++ ) {
				$said = AB_MCP_Sync_Pickup::go_on( $fetcher, $names );
			}
		} finally {
			AB_MCP_Sync_Pickup::$clock = null;
			\AB_MCP_Sync_Packers::forget();
			\AlphaBridge\Tests\CodePackerSpy::reset();
			unlink( $file );
		}
		$words = 'The copy has more changed files than this site can fetch at once. Nothing more was put live. Install or update the largest plugins and themes on the live site yourself, or upload the largest files there, then click Put this state live again.';
		self::assertSame( array( 'ab_mcp_sync_pickup_too_much', $words ), is_wp_error( $said ) ? array( $said->get_error_code(), $said->get_error_message() ) : $said );
		self::assertSame( array( 'person', 0, 0 ), AB_MCP_Transfer_View::PICKUP_CARE['too_much'] ?? null );
		self::assertContains( 'ab_mcp_sync_pickup_too_much', AB_MCP_Transfer_View::PICKUP_ANEW );

		$plain = new \ReflectionMethod( AB_MCP_Sync_Pickup::class, 'plain' );
		$of    = static fn( string $code ): string => $plain->invoke( null, new \WP_Error( $code, 'x' ), 'units' )->get_error_code();
		self::assertSame( array( 'ab_mcp_sync_pickup_too_much', 'ab_mcp_sync_pickup_store_here' ), array( $of( 'ab_mcp_store_quota' ), $of( 'ab_mcp_store_write' ) ) );
	}

	/** Prüft: five packages a person began and did not take over whole hold no place of her next fetching. */
	public function testTheOpenPackagesOfFetchingsLeftOffMakeRoomForTheNext(): void {
		self::pair();
		self::herbstfest();
		self::assertIsString( self::fetched( new SyncPickupTestFetcher() ) );
		$left = array_keys( self::packages() );
		while ( count( $left ) < \AB_MCP_Store_Budget::MAX_PACKAGES ) {
			AB_MCP_Sync_Pickup::cancel();
			self::b( array( array( 'op' => 'delete_option', 'name' => \AB_MCP_Sync_Order::OPTION_RATE ) ) );
			self::assertIsString( self::fetched( new SyncPickupTestFetcher() ) );
			$left = array_keys( self::packages() );
		}
		// Left off before they were whole: open, as a request that ended between two parts leaves them.
		$root = AB_MCP_Protected_Store::root();
		foreach ( glob( $root . '/in/*.json' ) as $side ) {
			$entry           = json_decode( (string) file_get_contents( $side ), true );
			$entry['closed'] = false;
			file_put_contents( $side, json_encode( $entry, JSON_UNESCAPED_SLASHES ) );
		}
		$open = array_filter( self::packages(), static fn( array $one ): bool => ! $one['closed'] );
		self::assertGreaterThanOrEqual( \AB_MCP_Store_Budget::MAX_PACKAGES, count( $open ) );
		self::b( array( array( 'op' => 'delete_option', 'name' => \AB_MCP_Sync_Order::OPTION_RATE ) ) );
		$said = self::fetched( new SyncPickupTestFetcher() );
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_code() . ': ' . $said->get_error_message() : '' );
		self::assertSame( 'done', AB_MCP_Sync_Pickup::state()['stage'] ?? null );
		self::assertLessThan( \AB_MCP_Store_Budget::MAX_PACKAGES, count( array_filter( self::packages(), static fn( array $one ): bool => ! $one['closed'] ) ) );
	}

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
				$this->seen['url']    = (string) $url;
				$this->seen['args']   = $args;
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

		// PA-9 (c1) of «Datum»: the order of this version keeps the frozen
		// conditions of the reader of 14580918 (an older staging site): the
		// sheet has exactly its eleven keys (a literal), the request is a GET
		// without a body with the one parameter order, the announcement only
		// in its header. Sonst: the announcement as a key of the sheet, which
		// an older staging site refuses as an unknown route.
		self::assertSame( array( 'cursor', 'expires', 'format', 'key_id', 'live', 'order', 'purpose', 'refs', 'report_hash', 'secret', 'staging' ), $keys, 'The eleven keys of the sheet at 14580918.' );
		parse_str( (string) parse_url( $seen['url'], PHP_URL_QUERY ), $asked );
		self::assertSame( array( 'rest_route', 'order' ), array_keys( $asked ) );
		self::assertSame( '/alphabridge/v1/staging-order', $asked['rest_route'] );
		self::assertArrayNotHasKey( 'body', $seen['args'], 'A GET without a body.' );
		self::assertArrayNotHasKey( 'method', $seen['args'] );
		self::assertSame(
			array(
				'Accept'                      => 'application/json',
				'X-AlphaBridge-Order-Secret'  => $seen['secret'],
				'X-AlphaBridge-Order-Accepts' => 'modified',
				'X-AlphaBridge-Order-Widgets' => '1',
			),
			$seen['args']['headers'],
			'The announcement in its header beside the secret, nowhere else.'
		);
	}

	/* ------------------------------------------------------------ T5-6 */

	public function testWithoutAConnectionOrAConfirmationEachCaseSaysItsWayAndFetchingAgainGoesThrough(): void {
		self::pair();
		self::herbstfest();
		$said = array();
		$said['no_connection'] = self::refused( 'no_connection', new SyncPickupCannedFetcher( new \WP_Error( 'http_request_failed', 'cURL error 28 (test)' ) ) );
		$said['redirect']      = self::refused( 'no_connection', new SyncPickupCannedFetcher( 302 ) );
		// B refuses before its question back (no secret arrived): not confirmed.
		$said['not_confirmed'] = self::refused( 'not_confirmed', new SyncPickupTestFetcher( array( 'headers' => array() ) ) );
		// B asked back and got the sheet, but the secret is another: not taken.
		$said['not_taken'] = self::refused( 'not_taken', new SyncPickupTestFetcher( array( 'headers' => array( 'X-AlphaBridge-Order-Secret' => str_repeat( 'a', 64 ) ) ) ) );
		self::assertSame( $said['no_connection'], $said['redirect'], 'A redirect is no connection.' );
		self::assertCount( 3, array_unique( $said ), 'Each case its own sentence.' );
		self::fetches_again();
	}

	public function testEachCodeOfTheStagingSiteAfterItsQuestionBackSaysItsWayAndFetchingAgainGoesThrough(): void {
		self::pair();
		self::herbstfest();
		$confirmer = (int) self::b( array( array( 'op' => 'order_permit', 'as' => 'p' ) ) )['p']['user_id'];
		$said      = array();
		self::b( array( array( 'op' => 'order_forbid' ) ) );
		$said['no_permit'] = self::refused( 'no_permit', new SyncPickupTestFetcher() );
		self::assertStringContainsString( AB_MCP_Sync_Key::site_form( AB_MCP_IT_Sites::url( 'b' ) ) . '/wp-admin/admin.php?page=', $said['no_permit'], 'The page AlphaBridge → Staging of B, from its stored address.' );
		self::b( array( array( 'op' => 'order_allow' ) ) );
		// A staging site of an older version refuses with write access off.
		$said['mode'] = self::refused( 'mode', new SyncPickupCannedFetcher( 409, array( 'refused' => 'mode' ) ) );
		self::b(
			array(
				array(
					'op'    => 'raw_option',
					'name'  => 'ab_mcp_sync_order_making',
					'value' => ( time() + 120 ) . ':' . str_repeat( 'c', 32 ),
				),
			)
		);
		$said['busy'] = self::refused( 'busy', new SyncPickupTestFetcher() );
		self::b(
			array(
				array(
					'op'   => 'delete_option',
					'name' => 'ab_mcp_sync_order_making',
				),
				array(
					'op'   => 'user_role',
					'user' => $confirmer,
					'role' => 'editor',
				),
			)
		);
		$said['permit_account'] = self::refused( 'permit_account', new SyncPickupTestFetcher() );
		self::assertStringContainsString( AB_MCP_Sync_Key::site_form( AB_MCP_IT_Sites::url( 'b' ) ) . '/wp-admin/admin.php?page=', $said['permit_account'] );
		self::b(
			array(
				array(
					'op'   => 'user_role',
					'user' => $confirmer,
					'role' => 'administrator',
				),
			)
		);
		// A process of its own: the account read its role at the start.
		self::b(
			array(
				array(
					'op'      => 'export',
					'purpose' => 'inventory',
				),
				array(
					'op'      => 'export',
					'purpose' => 'inventory',
				),
				array(
					'op'      => 'export',
					'purpose' => 'inventory',
				),
			)
		);
		$said['quota'] = self::refused( 'quota', new SyncPickupTestFetcher() );
		self::assertCount( 5, array_unique( $said ), 'Each code its own sentence.' );
		self::clear_b();
		self::fetches_again();
	}

	public function testTheCodesNoQuestionBackCanShowEachSayTheirOwnWay(): void {
		self::pair();
		$said = array();
		foreach ( array( 'key', 'store_none', 'store_full', 'unknown', 'failed' ) as $code ) {
			$said[ $code ] = self::refused( $code, new SyncPickupCannedFetcher( 409, array( 'refused' => $code ) ) );
		}
		$said['media_too_large'] = self::refused(
			'media_too_large',
			new SyncPickupCannedFetcher(
				409,
				array(
					'refused'   => 'media_none',
					'too_large' => array( 'attachment:2026/10/gross.jpg' ),
					'unread'    => array(),
					'withheld'  => 0,
				)
			)
		);
		$said['media_unread'] = self::refused(
			'media_unread',
			new SyncPickupCannedFetcher(
				409,
				array(
					'refused'   => 'media_none',
					'too_large' => array(),
					'unread'    => array( 'attachment:2026/10/kaputt.jpg' ),
					'withheld'  => 0,
				)
			)
		);
		// All files withheld: their reason with its way, not the store of B (Codex F6, F7).
		$said['media_withheld'] = self::refused(
			'media_withheld',
			new SyncPickupCannedFetcher(
				409,
				array(
					'refused'   => 'media_none',
					'too_large' => array(),
					'unread'    => array(),
					'withheld'  => 2,
				)
			)
		);
		// The limit of the site (packages, bytes) is not the one of the account.
		$said['quota_site'] = self::refused(
			'quota_site',
			new SyncPickupCannedFetcher(
				409,
				array(
					'refused' => 'quota',
					'limit'   => 'site',
				)
			)
		);
		// A code this version does not know, or a 200 without a package: not confirmed.
		self::refused( 'not_confirmed', new SyncPickupCannedFetcher( 409, array( 'refused' => 'refs' ) ) );
		self::refused( 'not_confirmed', new SyncPickupCannedFetcher( 200, array( 'package_id' => 'x' ) ) );
		self::assertCount( 9, array_unique( $said ), 'Each code its own sentence.' );
	}

	/* --------------------------------------------- H1 of «Holen» (R4) */

	/**
	 * H-6, R4 (1) and (2). Prüft: where the runs cannot be read the fetching
	 * counts a run as open and orders nothing (fails closed); while the
	 * fetching holds its lock no run begins, with a sentence and its way,
	 * and nothing is written; once the lock is free the refusal is gone.
	 * Sonst: a fetching replaces the report an open run reads.
	 */
	public function testTheFetchingAndARunNeverOverlapNotWhereTheRunsCannotBeRead(): void {
		self::pair();
		$fetcher = new SyncPickupCannedFetcher( 409, array( 'refused' => 'busy' ) );
		$broken  = static fn( $query ) => false !== strpos( (string) $query, 'WHERE open_one = 1' ) ? 'SELECT * FROM `ab_mcp_no_such_table_h6`' : $query;
		add_filter( 'query', $broken );
		try {
			$said = AB_MCP_Sync_Pickup::begin( true, $fetcher );
		} finally {
			remove_filter( 'query', $broken );
		}
		self::assertSame( 'ab_mcp_sync_pickup_run', is_wp_error( $said ) ? $said->get_error_code() : wp_json_encode( $said ), 'Fails closed.' );
		self::assertSame( 0, $fetcher->calls, 'No order to the staging site.' );
		self::assertNull( AB_MCP_Sync_Pickup::state(), 'No fetching begun.' );

		$lock = \AB_MCP_Sync_Order::lock( AB_MCP_Sync_Pickup::OPTION_LOCK, AB_MCP_Sync_Pickup::LOCK_TTL );
		self::assertIsString( $lock );
		$run = array(
			'type'        => 'push',
			'source_id'   => 'h6',
			'key_id'      => 'h6',
			'pair_print'  => 'h6',
			'report_hash' => str_repeat( 'a', 64 ),
			'plan_hash'   => str_repeat( 'b', 64 ),
			'user_id'     => 1,
			'connection'  => 'h6',
		);
		$step = array(
			'op'      => 'write',
			'phase'   => 'pages',
			'depends' => array(),
			'pair_id' => null,
			'parts'   => null,
			'result'  => null,
		);
		try {
			$made = \AB_MCP_Sync_Run::create( $run, array( $step ) );
		} finally {
			\AB_MCP_Sync_Order::unlock( AB_MCP_Sync_Pickup::OPTION_LOCK, $lock );
		}
		self::assertSame( 'ab_mcp_sync_pickup_lock', is_wp_error( $made ) ? $made->get_error_code() : wp_json_encode( $made ) );
		self::assertMatchesRegularExpression( '/\bWait .*try again/', $made->get_error_message(), 'A sentence with its way.' );
		self::assertNull( \AB_MCP_Sync_Run::open_run(), 'No run was made.' );
		self::assertSame( $made->get_error_message(), \AB_MCP_Transfer::refusal_for_person( $made )->get_error_message(), 'The person reads the same sentence: no tool, no number.' );
		self::assertFalse( \AB_MCP_Sync_Order::held( AB_MCP_Sync_Pickup::OPTION_LOCK ), 'The lock is free again.' );
	}

	/**
	 * H-5 (H2 of «Holen»), the normal case. Prüft: opening the page without
	 * a report and without a click before, the form of the fetching carries
	 * the mark on «Fetch the state from staging»; pressed, the page goes on
	 * over «Continue fetching» until the fetching is done, each step over
	 * the button its mark names; then the list of the pieces shows without
	 * a click, the form gives the time of the report to the other tabs, and
	 * opening the page again fetches nothing. While the fetching goes on
	 * the page of another administrator begins none over it (its sentence
	 * with a way instead).
	 * Sonst: the person clicks before she sees what changed, or each opening
	 * of the page packs the whole inventory of the staging site again.
	 */
	public function testOpeningThePageFetchesByItselfOnceAndShowsTheListWithoutAClick(): void {
		self::pair();
		self::herbstfest();
		self::b( array( array( 'op' => 'delete_option', 'name' => \AB_MCP_Sync_Order::OPTION_RATE ) ) );
		$t                         = 0.0;
		AB_MCP_Sync_Pickup::$clock = static function () use ( &$t ) {
			return $t += 30.0;
		};
		$fetcher      = new SyncPickupTestFetcher();
		list( $html ) = self::page();
		self::assertSame( 'begin', self::press( $html ), 'Opening the page: the mark on «Fetch the state from staging». ' . wp_strip_all_tags( $html ) );
		$said  = AB_MCP_Sync_Pickup::begin( true, $fetcher );
		$admin = get_current_user_id();
		$other = username_exists( 'zweite-h5' ) ? (int) username_exists( 'zweite-h5' ) : wp_insert_user(
			array(
				'user_login' => 'zweite-h5',
				'user_pass'  => wp_generate_password(),
				'role'       => 'administrator',
			)
		);
		self::assertIsInt( $other );
		wp_set_current_user( $other );
		try {
			list( $html ) = self::page();
		} finally {
			wp_set_current_user( $admin );
		}
		self::assertNull( self::press( $html ), 'Another administrator: no begin over the fetching that goes on.' );
		self::assertStringContainsString( 'Someone else is fetching the state of the staging site right now: wait here, this page reloads by itself when it is done.', $html );
		for ( $steps = 1; is_string( $said ) && $steps < 40; $steps++ ) {
			list( $html ) = self::page();
			$press        = self::press( $html );
			if ( null === $press ) {
				break;
			}
			self::assertSame( 'go_on', $press, 'Step ' . $steps . ': over «Continue fetching».' );
			$said = AB_MCP_Sync_Pickup::go_on( $fetcher );
		}
		AB_MCP_Sync_Pickup::$clock = null;
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_code() . ' ' . wp_json_encode( $fetcher->orders ) : '' );
		self::assertSame( 'done', AB_MCP_Sync_Pickup::state()['stage'] ?? null );
		self::assertGreaterThan( 2, $steps, 'At least one «Continue fetching» after the begin.' );
		list( $html, $view ) = self::page();
		self::assertNull( self::press( $html ), 'Opening the page again fetches nothing.' );
		self::assertMatchesRegularExpression( '/data-ab-auto-report="' . (int) $view['entrance']['report']['created'] . '"/', $html, 'The time of the report for the other tabs.' );
		$list = AB_MCP_Transfer_View::html( $view );
		self::assertMatchesRegularExpression( '/data-entry="\d+"/', $list, 'The list of the pieces, without a click.' );
		self::assertStringNotContainsString( 'No current state of the staging site', $list );
	}

	/**
	 * B1 of the Behebung of «Holen». Prüft: the first person kept a
	 * fetching that is not done; the begin of a second person refuses with
	 * its own code and the sentence of the page (no order to the staging
	 * site), and the state of the first stays as it was, also where it
	 * cannot be read; her page looks again with the seconds until it counts
	 * as left off. Kept more than ten minutes ago: the begin of the second
	 * person goes through and the fetching is hers.
	 * Sonst: a tab opened earlier replaces the fetching of another person,
	 * or one left off holds the page forever.
	 */
	public function testTheBeginOfASecondPersonLeavesAFetchingThatGoesOnAndReplacesOneLeftOff(): void {
		self::pair();
		$said = AB_MCP_Sync_Pickup::begin( true, new SyncPickupCannedFetcher( 409, array( 'refused' => 'busy' ) ) );
		self::assertSame( 'ab_mcp_sync_pickup_busy', is_wp_error( $said ) ? $said->get_error_code() : wp_json_encode( $said ) );
		$kept = get_option( AB_MCP_Sync_Pickup::OPTION );
		self::assertIsArray( $kept, 'The first person kept a fetching that is not done.' );
		self::assertNotSame( 'done', $kept['stage'] );
		$admin = get_current_user_id();
		$other = username_exists( 'zweite-b1' ) ? (int) username_exists( 'zweite-b1' ) : wp_insert_user(
			array(
				'user_login' => 'zweite-b1',
				'user_pass'  => wp_generate_password(),
				'role'       => 'administrator',
			)
		);
		self::assertIsInt( $other );
		wp_set_current_user( $other );
		try {
			$second = new SyncPickupCannedFetcher( 409, array( 'refused' => 'busy' ) );
			$said   = AB_MCP_Sync_Pickup::begin( true, $second );
			self::assertSame( 'ab_mcp_sync_pickup_another', is_wp_error( $said ) ? $said->get_error_code() : wp_json_encode( $said ) );
			self::assertSame( AB_MCP_Sync_Pickup::said( 'another' )->get_error_message(), $said->get_error_message() );
			self::assertSame( 0, $second->calls, 'No order to the staging site.' );
			self::assertSame( $kept, get_option( AB_MCP_Sync_Pickup::OPTION ), 'The state of the first person stays as it was.' );
			list( $html ) = self::page();
			self::assertNull( self::press( $html ), 'No begin by itself.' );
			self::assertMatchesRegularExpression( '/data-ab-auto-look="(5[6-9]\d|600)"/', $html, 'The page looks again, at the latest when it counts as left off.' );
			// The state cannot be read: it stays as it is (fails closed).
			$broken    = static fn( $query ) => false !== strpos( (string) $query, "option_name = '" . AB_MCP_Sync_Pickup::OPTION . "'" ) ? 'SELECT * FROM `ab_mcp_no_such_table_b1`' : $query;
			$old       = $kept;
			$old['at'] = time() - 601;
			update_option( AB_MCP_Sync_Pickup::OPTION, $old, false );
			add_filter( 'query', $broken );
			try {
				$said = AB_MCP_Sync_Pickup::begin( true, $second );
			} finally {
				remove_filter( 'query', $broken );
			}
			self::assertSame( 'ab_mcp_sync_pickup_another', is_wp_error( $said ) ? $said->get_error_code() : wp_json_encode( $said ), 'Fails closed.' );
			self::assertSame( 0, $second->calls );
			self::assertSame( $old, get_option( AB_MCP_Sync_Pickup::OPTION ) );
			// Kept more than ten minutes ago: left off, the begin goes through.
			$said = AB_MCP_Sync_Pickup::begin( true, $second );
			self::assertSame( 'ab_mcp_sync_pickup_busy', is_wp_error( $said ) ? $said->get_error_code() : wp_json_encode( $said ), 'The begin went through to the staging site.' );
			self::assertSame( 1, $second->calls );
			self::assertSame( $other, (int) ( get_option( AB_MCP_Sync_Pickup::OPTION )['user'] ?? 0 ), 'The fetching is the second person\'s.' );
		} finally {
			wp_set_current_user( $admin );
		}
	}

	/* ------------------------------------------------------------ helpers */

	/** The page as it opens: the form of the fetching as the admin draws it (transfer_pickup_html()), and the view after it. */
	private static function page(): array {
		$view = AB_MCP_Transfer::view();
		$html = AB_MCP_Transfer_View::pickup_html( $view['entrance']['pickup'] ?? AB_MCP_Sync_Pickup::state(), $view, AB_MCP_Sync_Pickup::footprint(), AB_MCP_Transfer_View::auto_key( 'pickup|' . (string) AB_MCP_Sync_Anchor::pair_print() ) );
		return array( $html, $view );
	}

	/** The button the mark of the form of the fetching presses; null without a mark. */
	private static function press( string $html ): ?string {
		return preg_match( '/data-ab-auto-press="([a-z_]+)"/', $html, $m ) ? $m[1] : null;
	}

	/**
	 * A click whose order the fetcher refuses: the sentence of $code, and
	 * nothing taken over (no package, no report of the person, the order
	 * closed). Its text.
	 */
	private static function refused( string $code, object $fetcher ): string {
		$said = AB_MCP_Sync_Pickup::begin( true, $fetcher );
		self::assertInstanceOf( \WP_Error::class, $said, $code );
		self::assertSame( 'ab_mcp_sync_pickup_' . $code, $said->get_error_code(), $code . ': ' . $said->get_error_message() . ( $fetcher instanceof SyncPickupTestFetcher ? ' ' . wp_json_encode( $fetcher->orders ) : '' ) );
		self::assertSame( AB_MCP_Sync_Pickup::said( $code )->get_error_message(), $said->get_error_message(), $code );
		self::assertSame( 0, AB_MCP_Sync_Pickup::state()['packages'] ?? null, $code . ': nothing taken over.' );
		self::assertSame( 'ab_mcp_sync_pickup_' . $code, AB_MCP_Sync_Pickup::state()['code'] ?? null, $code . ': the page knows the case.' );
		self::assertNull( \AB_MCP_Sync_Order::row( AB_MCP_Sync_Pickup::OPTION_ORDER ), $code . ': the order is closed.' );
		if ( $fetcher instanceof SyncPickupTestFetcher ) {
			self::assertNotSame( 200, $fetcher->orders[0]['status'] ?? null, $code . ': B made no package.' );
		}
		return $said->get_error_message();
	}

	/** Fetching again goes through to the report of the person, one step per click. */
	private static function fetches_again(): void {
		self::assertSame( 'ab_mcp_sync_report_unknown', self::entrance()['said']['code'] ?? null, 'Nothing was taken over before.' );
		// One click orders inventory, objects and media (P3); B takes six
		// orders a minute, and the cases before used them: its count starts anew.
		self::b( array( array( 'op' => 'delete_option', 'name' => \AB_MCP_Sync_Order::OPTION_RATE ) ) );
		$t                         = 0.0;
		AB_MCP_Sync_Pickup::$clock = static function () use ( &$t ) {
			return $t += 30.0;
		};
		$fetcher = new SyncPickupTestFetcher();
		$said    = AB_MCP_Sync_Pickup::begin( true, $fetcher );
		for ( $clicks = 1; is_string( $said ) && 'done' !== ( AB_MCP_Sync_Pickup::state()['stage'] ?? null ) && $clicks < 40; $clicks++ ) {
			$said = AB_MCP_Sync_Pickup::go_on( $fetcher );
		}
		AB_MCP_Sync_Pickup::$clock = null;
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_code() . ' ' . wp_json_encode( $fetcher->orders ) : '' );
		self::assertTrue( self::entrance()['report']['done'] ?? false, 'Fetching again: the report of the person is done.' );
	}

	/** A plugin of the test units in another version on B than on A (inactive on both, F1 of «Pro-Klick»). */
	private static function unit_apart(): void {
		\AB_MCP_IT_Code::clear();
		\AB_MCP_IT_Code::put( 'a', 'plugin', 'ab-it-inaktiv', '1.0.0' );
		\AB_MCP_IT_Code::put( 'b', 'plugin', 'ab-it-inaktiv', '1.1.0' );
	}

	/** One click and Continue, one step per request, until the pickup is done or refused: what the last said. */
	private static function fetched( object $fetcher, ?callable $names = null ) {
		$t                         = 0.0;
		AB_MCP_Sync_Pickup::$clock = static function () use ( &$t ) {
			return $t += 30.0;
		};
		try {
			$said = AB_MCP_Sync_Pickup::begin( true, $fetcher, $names );
			for ( $clicks = 1; is_string( $said ) && 'done' !== ( AB_MCP_Sync_Pickup::state()['stage'] ?? null ) && $clicks < 60; $clicks++ ) {
				$said = AB_MCP_Sync_Pickup::go_on( $fetcher, $names );
			}
		} finally {
			AB_MCP_Sync_Pickup::$clock = null;
		}
		return $said;
	}

	/** The purposes of the orders B answered, in their order. */
	private static function purposes( SyncPickupTestFetcher $fetcher ): array {
		return array_map( static fn( array $o ): string => (string) ( $o['data']['purpose'] ?? $o['data']['refused'] ?? $o['status'] ), $fetcher->orders );
	}

	/** Every entry of the report of the person, as the page reads it. */
	private static function report_entries(): array {
		$report = self::entrance()['report'] ?? null;
		self::assertIsArray( $report );
		$all    = array();
		$cursor = null;
		do {
			$args = array( 'report_id' => (string) $report['report_id'] ) + ( null === $cursor ? array() : array( 'cursor' => $cursor ) );
			$page = \AB_MCP_Staging_Gate::as_person( static fn() => AB_MCP_Sync_Report::call( $args ) );
			self::assertIsArray( $page, is_wp_error( $page ) ? $page->get_error_message() : '' );
			$all    = array_merge( $all, $page['entries'] );
			$cursor = $page['cursor'];
		} while ( null !== $cursor );
		return $all;
	}

	/** The entry of the environment of $subtype with the ref $ref, or null. */
	private static function env_entry( array $entries, string $subtype, string $ref ): ?array {
		foreach ( $entries as $entry ) {
			if ( 'environment' === ( $entry['kind'] ?? null ) && $subtype === ( $entry['subtype'] ?? null ) && $ref === (string) ( $entry['ref'] ?? '' ) ) {
				return $entry;
			}
		}
		return null;
	}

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
