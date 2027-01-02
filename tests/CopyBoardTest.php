<?php
/**
 * The staging copy served from its live site (R1): one more purpose of the
 * orders, copy, for the state of «Show the copy to someone» and for one of
 * two steps, share and private (AB_MCP_Sync_Order, AB_MCP_Copy_Board); and
 * the live site that asks and says what came of it
 * (AB_MCP_Sync_Pickup::ask_board()), and that keeps the password sealed while
 * the copy is shared (R2).
 *
 * Both sites are real here (SyncTrustSites): the order goes to the route of
 * the copy, the question back to the route of the live site. Two WordPress
 * sites over HTTP: tests/integration/SyncCopyBoardTest.php.
 *
 * No assertion hands a password to PHPUnit: a failure would print it.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Admin;
use AB_MCP_Copy_Board as Board;
use AB_MCP_Preview_Protection as Preview;
use AB_MCP_Restore_Points as Points;
use AB_MCP_Settings;
use AB_MCP_Staging;
use AB_MCP_Sync_Anchor;
use AB_MCP_Sync_Key;
use AB_MCP_Sync_Order;
use AB_MCP_Sync_Pickup;
use AbTestExit;
use AbTestJsonExit;
use AbTestRestoreCalls;
use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

require_once __DIR__ . '/../includes/class-page-cache.php';
require_once __DIR__ . '/../includes/class-preview-protection.php';
require_once __DIR__ . '/../includes/class-staging-gate.php';
require_once __DIR__ . '/sync-run-stubs.php';
require_once __DIR__ . '/SyncTrustSites.php';

/**
 * In its own processes: the classes of the order and the pickup load only
 * here, so the other tests see the plugin as before.
 */
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
#[\PHPUnit\Framework\Attributes\PreserveGlobalState( false )]
final class CopyBoardTest extends TestCase {

	use SyncTrustSites;

	const COPY = 'https://staging.example.com';

	/** The public route of the key on the copy, before the time each question carries. */
	const PUBLIC = self::COPY . '/?rest_route=/alphabridge/v1/staging-key&t=';

	/** What it answers while copy_answers() speaks for the copy: the answer of a request; null where nothing comes back. */
	private ?array $public = null;

	/** The sentences of the card on the live site (R2). */
	const TITLE       = 'Show the copy to someone';
	const WHERE       = 'This works on your staging copy. Your live site stays as it is.';
	const PRIVATE     = 'Private: only people who can log in to this copy see it.';
	const NOTHING     = 'That did not work: the copy could not be reached. Nothing was changed. Try again in a minute.';
	const UNCLEAR     = 'The copy did not answer in time. Click «Check again» to see whether it worked.';
	const STEP        = 'The copy needs one more step from you. Open it: the card «Show the copy to someone» there says which one.';
	const ADDRESS     = 'This does not work from the live site: the address of the copy could not be confirmed. Nothing was changed. Open the copy and use the card «Show the copy to someone» there.';
	const STALE       = 'This page was out of date. Nothing was changed. Please try again.';
	const RUNNING     = 'A fetch is running. Check again in a moment.';
	const UPDATE      = 'Update AlphaBridge on the copy, then check its page AlphaBridge → Staging.';
	const SILENT      = 'The copy does not answer right now. Open it to see whether it is still there.';
	const NOT_STAGING = 'That did not work: only a staging copy can be shared or made private. Nothing was changed.';
	const UNSAVED     = 'That did not work: the change could not be saved. Please try again. If it happens again, the database of this site is not accepting changes at the moment; try again later. Technical detail: this is stored in the options table of the database. The database user of WordPress needs the rights INSERT, UPDATE and DELETE on that table.';
	const FAILED      = 'The check could not be saved on this site; the card shows the last result. Check again. If it stays so, the database of this site is not accepting changes at the moment; check again later. Technical detail: this is stored in the options table of the database. The database user of WordPress needs the rights INSERT, UPDATE and DELETE on that table.';
	const CACHE       = 'The copy is private, but its page cache could not be emptied, so visitors may still see old pages of the copy. Open the copy and empty the cache in the settings of its cache plugin.';
	const CARD        = 'https://example.test/wp-admin/admin.php?page=alphabridge-staging#ab-copy-share';

	/** The card «Restore points» on the live site (R3a): where it stands, and its sentences for what a click ran into. */
	const POINTS      = 'https://example.test/wp-admin/admin.php?page=alphabridge-staging#ab-restore-points';
	const BUSY        = 'That did not work: something else is running on this copy right now. Nothing was changed. Wait a minute, then try again.';
	const UNREAD      = 'Something went wrong. Please reload and try again.';
	const LEAD        = 'Go back to a restore point to undo changes made on this copy since then.';
	const LEAD_LIVE   = 'Go back to a restore point to undo changes made on the copy since then.';
	const AT_POINTS   = 'This does not work from the live site: the address of the copy could not be confirmed. Nothing was changed. Open the copy and use the card «Restore points» there.';
	const NO_COPY     = 'That did not work: restore points exist only on a staging copy. Nothing was changed. On your live site, AlphaBridge → Staging shows how to make one.';

	/** The card where the copy is not connected any more (K1): its title, its sentence, and the steps for each word of AB_MCP_Sync_Pickup::LOST. */
	const LOST     = 'Your staging copy is no longer connected';
	const LOST_WHY = 'This happens when the copy was made again, or its role or key was changed. Your live site stays as it is.';
	const RECONNECT = 'Your staging copy is no longer connected. Reconnect it on the page AlphaBridge → Staging.';
	const LOST_WAY = array(
		'key'  => '1. Click «Reconnect». The copy opens. Copy the pairing code there. 2. Paste it here and click «Save and fetch».',
		'role' => '1. Click «Reconnect». The copy opens. Choose «Staging site» there, enter the address shown below and click «Save». 2. Copy the pairing code that appears. 3. Paste it here and click «Save and fetch».',
	);

	/** The keys of the answer of the copy, sorted. */
	const KEYS = array( 'code', 'days', 'did', 'ended', 'on', 'points', 'purpose', 'share_password', 'shared', 'shown', 'step', 'until' );

	protected function setUp(): void {
		// Only in this process: it takes the name wpdb, which other tests give a stand-in of their own.
		require_once __DIR__ . '/support/wpdb-options-fake.php';
		require_once __DIR__ . '/../includes/sync/class-sync-grant.php';
		require_once __DIR__ . '/../includes/sync/class-sync-order.php';
		require_once __DIR__ . '/../includes/sync/class-sync-pickup.php';
		require_once __DIR__ . '/../includes/sync/class-sync-copy.php';
		require_once __DIR__ . '/../includes/class-copy-board.php';
		require_once __DIR__ . '/../includes/class-protected-store.php';
		ab_test_reset();
		$GLOBALS['ab_test_can'] = static fn( string $cap ): bool => 'manage_options' === $cap;
		\define( 'WPMU_PLUGIN_DIR', sys_get_temp_dir() . '/ab-mcp-copy-board-' . getmypid() );
		add_filter( 'ab_mcp_outbound_addresses', static fn() => array( '93.184.216.34' ), 10, 2 );
		$this->paired();
		$this->anchored();
		// Private, as a copy is since F1.
		$this->on( 'staging' );
		// No tables here, and a try to make them just now, so none is made: that the copy makes them is SyncCopyBoardTest.
		update_option( Points::DB_OPTION, 'failed:' . Points::VERSION . ':' . time() );
		self::assertSame( '', Preview::make_private( 3, Preview::SOURCE_FORM )['error'] );
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'], $_SERVER['REQUEST_METHOD'] );
		$_GET = $_POST = $_REQUEST = array();
		foreach ( (array) glob( WPMU_PLUGIN_DIR . '/*' ) as $file ) {
			unlink( $file );
		}
		if ( is_dir( WPMU_PLUGIN_DIR ) ) {
			rmdir( WPMU_PLUGIN_DIR );
		}
	}

	/* ------------------------------------------------------------ helpers */

	/** One step as the sheet names it. */
	private static function step( string $kind, string $shown ): array {
		return array(
			'kind' => $kind,
			'ref'  => $shown,
		);
	}

	/**
	 * An order that reaches the copy, whose live site gives this sheet; what
	 * the copy answers, null for a route it does not know.
	 *
	 * @param array         $refs   The steps on the sheet.
	 * @param array         $over   Fields of the sheet over the right ones.
	 * @param callable|null $during What happens on the copy while it asks back.
	 */
	private function order( array $refs, array $over = array(), ?callable $during = null ): ?WP_REST_Response {
		$this->on( 'live' );
		$key = (string) AB_MCP_Sync_Anchor::active()['key_id'];
		$this->on( 'staging' );
		$order  = bin2hex( random_bytes( 16 ) );
		$secret = bin2hex( random_bytes( 32 ) );
		$sheet  = array_merge(
			array(
				'format'      => AB_MCP_Sync_Order::FORMAT,
				'order'       => $order,
				'purpose'     => 'copy',
				'cursor'      => null,
				'report_hash' => null,
				'refs'        => $refs,
				'live'        => self::address( 'live' ),
				'staging'     => self::address( 'staging' ),
				'key_id'      => $key,
				'expires'     => time() + 120,
				'secret'      => hash( 'sha256', $secret ),
			),
			$over
		);
		$live   = new class( $sheet, $during ) {
			private $sheet;
			private $during;
			public function __construct( array $sheet, ?callable $during ) {
				$this->sheet  = $sheet;
				$this->during = $during;
			}
			public function get( $url, array $args = array() ) {
				unset( $url, $args );
				if ( null !== $this->during ) {
					( $this->during )();
				}
				return array(
					'response' => array( 'code' => 200 ),
					'headers'  => array(),
					'body'     => (string) wp_json_encode( $this->sheet ),
				);
			}
		};
		// Nobody is signed in where the order comes in.
		$GLOBALS['ab_test_current_user'] = 0;
		$answer                          = AB_MCP_Sync_Order::respond( null, self::asked( $order, $secret ), $live );
		self::assertSame( 0, get_current_user_id(), 'Nobody is signed in after it.' );
		$GLOBALS['ab_test_current_user'] = 3;
		return $answer;
	}

	/** The request of an order as it reaches the route of the copy. */
	private static function asked( string $order, string $secret ): WP_REST_Request {
		$request = new WP_REST_Request();
		$request->set_method( 'GET' );
		$request->set_route( '/' . AB_MCP_REST_NAMESPACE . AB_MCP_Sync_Order::ROUTE );
		$request->set_query_params( array( 'order' => $order ) );
		$request->set_header( AB_MCP_Sync_Order::HEADER, $secret );
		return $request;
	}

	/** An answer of the copy, as an assertion may print it: without the password. */
	private static function shown( WP_REST_Response $answer ): array {
		$data = $answer->get_data();
		if ( '' !== ( $data['share_password'] ?? '' ) ) {
			$data['share_password'] = 'a password';
		}
		return array( $answer->get_status(), $data, $answer->get_headers()['Cache-Control'] ?? null );
	}

	/** Does this password open the copy now? */
	private static function opens( $password ): bool {
		$state = Preview::state();
		return is_string( $password ) && $state['shared'] && Preview::verify_password( $password, $state['hash'] );
	}

	/** What a visitor meets on the copy, and what names the last decision there. */
	private static function stands(): array {
		$state = Preview::state();
		return array( $state['on'], $state['shared'], $state['until'], $state['ended'], Preview::fingerprint() );
	}

	/** The live site fetches from the copy over the wire: its order runs through the route of the copy, whose question back runs through the route of the live site. */
	private function wire(): void {
		$GLOBALS['ab_test_http_answer'] = function ( string $url, array $args ) {
			if ( str_starts_with( $url, self::PUBLIC ) ) {
				return $this->public_route();
			}
			self::assertStringStartsWith( self::COPY . '/?rest_route=/alphabridge/v1/staging-order&order=', $url );
			$this->on( 'staging' );
			$user                            = $GLOBALS['ab_test_current_user'];
			$GLOBALS['ab_test_current_user'] = 0;
			$live                            = new class( fn( string $order ): ?array => $this->given( $order ) ) {
				private $sheet;
				public function __construct( callable $sheet ) {
					$this->sheet = $sheet;
				}
				public function get( $url, array $args = array() ) {
					unset( $args );
					parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $query );
					$sheet = ( $this->sheet )( $query['order'] );
					return self::answer( null === $sheet ? 404 : 200, $sheet );
				}
				public static function answer( int $status, $data ): array {
					return array(
						'response' => array( 'code' => $status ),
						'headers'  => array(),
						'body'     => (string) wp_json_encode( $data ),
					);
				}
			};
			parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $query );
			$answer                          = AB_MCP_Sync_Order::respond( null, self::asked( $query['order'], $args['headers'][ AB_MCP_Sync_Order::HEADER ] ), $live );
			$GLOBALS['ab_test_current_user'] = $user;
			$this->on( 'live' );
			return null === $answer ? $live::answer( 404, self::no_route() ) : $live::answer( $answer->get_status(), $answer->get_data() );
		};
		$this->on( 'live' );
	}

	/** The sheet the live site gives for an order, null for none. */
	private function given( string $order ): ?array {
		$here = $this->here;
		$this->on( 'live' );
		$request = new WP_REST_Request();
		$request->set_method( 'GET' );
		$request->set_route( '/' . AB_MCP_REST_NAMESPACE . AB_MCP_Sync_Pickup::ROUTE );
		$request->set_query_params( array( 'order' => $order ) );
		$response = AB_MCP_Sync_Pickup::serve( null, null, $request );
		$this->on( $here );
		return null === $response ? null : $response->get_data();
	}

	/** What the copy itself answers on the public route of its key, as the live site gets it. */
	private function public_route(): array {
		$here = $this->here;
		$this->on( 'staging' );
		$answer = AB_MCP_Sync_Key::rest_key( new WP_REST_Request() );
		$this->on( $here );
		return $answer instanceof WP_Error
			? self::http( $answer->get_error_data()['status'], array( 'code' => $answer->get_error_code(), 'message' => $answer->get_error_message(), 'data' => $answer->get_error_data() ) )
			: self::http( $answer->get_status(), $answer->get_data() );
	}

	/** An answer over HTTP. */
	private static function http( int $status, $body ): array {
		return array(
			'response' => array( 'code' => $status ),
			'headers'  => array(),
			'body'     => is_string( $body ) ? $body : (string) wp_json_encode( $body ),
		);
	}

	/** How many orders went to the copy; the questions to its public route apart. */
	private static function orders(): int {
		return count( array_filter( $GLOBALS['ab_test_http'], static fn( array $call ): bool => str_contains( $call['url'], '/staging-order&' ) ) );
	}

	/** What WordPress answers for a route it does not know. */
	private static function no_route(): array {
		return array(
			'code'    => 'rest_no_route',
			'message' => 'No route was found matching the URL and request method.',
			'data'    => array( 'status' => 404 ),
		);
	}

	/** The copy answers so, after it fetched the sheet where $give is set; $then runs before the answer goes out. */
	private function copy_answers( $status, $data = null, bool $give = true, ?callable $then = null ): void {
		$GLOBALS['ab_test_http_answer'] = function ( string $url ) use ( $status, $data, $give, $then ) {
			if ( str_starts_with( $url, self::PUBLIC ) ) {
				return $this->public ?? new WP_Error( 'http_request_failed', 'timeout' );
			}
			parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $query );
			if ( $give ) {
				self::assertNotNull( $this->given( $query['order'] ), 'The sheet is given.' );
			}
			if ( null !== $then ) {
				$then();
			}
			return $status instanceof WP_Error ? $status : array(
				'response' => array( 'code' => $status ),
				'headers'  => array(),
				'body'     => is_string( $data ) ? $data : (string) wp_json_encode( $data ),
			);
		};
		$this->on( 'live' );
	}

	/** What the live site makes of it, as an assertion may print it: outcome and code; every row of its table without a password of the copy. */
	private static function ended( $end ): array {
		self::assertIsArray( $end );
		self::assertSame( array( 'outcome', 'code', 'share_password', 'found', 'kept', 'cache_left', 'ask' ), array_keys( $end ) );
		self::assertFalse( '' !== $end['share_password'] && str_contains( serialize( $GLOBALS['ab_test_options'] ), $end['share_password'] ), 'No row of the live site holds the password.' );
		return array( $end['outcome'], $end['code'] );
	}

	/** The state as a copy sends it, over a private one. */
	private static function sent( string $did, array $over = array() ): array {
		return array_merge(
			array(
				'purpose'        => 'copy',
				'did'            => $did,
				'code'           => '',
				'on'             => true,
				'shared'         => false,
				'until'          => 0,
				'ended'          => 0,
				'days'           => 3,
				'shown'          => str_repeat( 'b', 16 ),
				'step'           => false,
				'share_password' => '',
			),
			$over
		);
	}

	/* ------------------------------------ whether it is still a copy (K1) */

	/** What the public route of this site answers anyone: status and code, '' for a key. */
	private static function says(): array {
		$answer = AB_MCP_Sync_Key::rest_key( new WP_REST_Request() );
		return $answer instanceof WP_Error ? array( $answer->get_error_data()['status'], $answer->get_error_code() ) : array( $answer->get_status(), '' );
	}

	/** The copy was made again from the live site without «Make a staging copy»: the rows of the live site at the address of the copy. */
	private function cloned(): void {
		$this->on( 'live' );
		$rows = $GLOBALS['ab_test_options'];
		$this->on( 'staging' );
		$GLOBALS['ab_test_options'] = array( 'home' => self::COPY ) + $rows;
		AB_MCP_Settings::forget_cached();
	}

	/**
	 * Prüft: a site that is for sure no confirmed staging site at its address
	 * says so with a code of its own: a copy made again from the live site,
	 * one at another address, one whose role a person took back, and the live
	 * site itself; it names its address beside it, as beside its key; the
	 * words and the status stay those of every site without a key.
	 * Sonst: the live site cannot tell a copy that was made again from one
	 * that does not answer, or takes its own answer for the one of a copy
	 * that is gone.
	 */
	public function testASiteThatIsNoStagingSiteSaysSoOnItsPublicRoute(): void {
		self::assertSame( array( 200, '' ), self::says() );
		delete_option( AB_MCP_Sync_Key::OPTION_SOURCE );
		self::assertSame( array( 404, 'ab_mcp_staging_key_none' ), self::says(), 'The role stands, its key is missing.' );
		$words = AB_MCP_Sync_Key::rest_key( new WP_REST_Request() )->get_error_message();
		$names = static fn(): array => AB_MCP_Sync_Key::rest_key( new WP_REST_Request() )->get_error_data();
		self::assertSame( array( 'status' => 404 ), $names() );

		$this->cloned();
		self::assertSame( array( 404, AB_MCP_Sync_Key::NOT_STAGING ), self::says() );
		self::assertSame( $words, AB_MCP_Sync_Key::rest_key( new WP_REST_Request() )->get_error_message() );
		self::assertSame( array( 'status' => 404, 'site' => self::COPY ), $names() );
		$this->on( 'live' );
		self::assertSame( array( 404, AB_MCP_Sync_Key::NOT_STAGING ), self::says(), 'The live site: no more than that.' );
		self::assertSame( array( 'status' => 404, 'site' => 'https://www.example.com' ), $names() );

		foreach ( array( 'moved', 'open' ) as $what ) {
			$this->stores['staging'] = array();
			$this->on( 'staging' );
			self::assertIsArray( AB_MCP_Staging::save( 'staging', 'https://www.example.com', null, 3, 'form' ) );
			self::assertSame( array( 200, '' ), self::says() );
			if ( 'moved' === $what ) {
				$GLOBALS['ab_test_home']            = 'https://other.example.com';
				$GLOBALS['ab_test_options']['home'] = 'https://other.example.com';
			} else {
				self::assertIsArray( AB_MCP_Staging::save( AB_MCP_Staging::ROLE_UNCONFIRMED, '', null, 3, 'form' ) );
			}
			self::assertSame( array( 404, AB_MCP_Sync_Key::NOT_STAGING ), self::says(), $what );
			$this->on( 'live' );
		}
	}

	/** What keeps a site without a role from being sure of it: the row, and what it holds (null: it does not read; true: what it held as a copy). */
	public static function notSure(): array {
		return array(
			'its settings do not read'              => array( AB_MCP_Settings::OPT_OPTIONS, null ),
			'their row holds no settings'           => array( AB_MCP_Settings::OPT_OPTIONS, 'a:1:{s:7:"stag' ),
			'their row still names it a copy'       => array( AB_MCP_Settings::OPT_OPTIONS, true ),
			'its table is the one of the live site' => array( 'home', 'https://www.example.com' ),
		);
	}

	/**
	 * Prüft, one case for each: where the settings were not read past every
	 * cache as settings, or its table names another site, the site answers as
	 * before, like one whose key is missing.
	 * Sonst: a database that fails for a moment reads as a copy that is gone,
	 * and the person begins to connect anew.
	 */
	#[DataProvider( 'notSure' )]
	public function testWhatWasNotReadForSureSaysNothingOfTheRole( string $name, $holds ): void {
		$was = (string) maybe_serialize( get_option( AB_MCP_Settings::OPT_OPTIONS ) );
		$this->cloned();
		$GLOBALS['wpdb'] = new \wpdb();
		self::assertSame( array( 404, AB_MCP_Sync_Key::NOT_STAGING ), self::says() );
		if ( null === $holds ) {
			$GLOBALS['wpdb']->unread[] = $name;
		} else {
			$GLOBALS['wpdb']->over[ $name ] = true === $holds ? $was : $holds;
		}
		self::assertSame( array( 404, 'ab_mcp_staging_key_none' ), self::says() );
	}

	/* -------------------------------------------------- the copy: its list */

	/**
	 * Prüft: the live site asks for the state, has the copy shared, gets a new
	 * password, and makes it private; each answer carries the state after it.
	 * Sonst: the person on the live site sees or does something else than on
	 * the copy.
	 */
	public function testTheCopyGivesItsStateAndTakesEachStepOnce(): void {
		$asked = $this->order( array() );
		self::assertNotNull( $asked, 'The copy knows the question.' );
		self::assertSame( array( 200, 'no-store' ), array( $asked->get_status(), $asked->get_headers()['Cache-Control'] ) );
		$data = $asked->get_data();
		$keys = array_keys( $data );
		sort( $keys );
		self::assertSame( self::KEYS, $keys );
		self::assertSame( array( 'copy', '', '', true, false, 0, 0, 3, false, Preview::fingerprint() ), array( $data['purpose'], $data['did'], $data['code'], $data['on'], $data['shared'], $data['until'], $data['ended'], $data['days'], $data['step'], $data['shown'] ) );
		self::assertTrue( '' === $data['share_password'], 'A private copy has no password.' );

		$before = time();
		$shared = $this->order( array( self::step( 'share', $data['shown'] ) ) )->get_data();
		self::assertSame( array( 'share', '', true, true, 0 ), array( $shared['did'], $shared['code'], $shared['on'], $shared['shared'], $shared['ended'] ) );
		self::assertSame( Preview::state()['until'], $shared['until'] );
		self::assertGreaterThanOrEqual( $before + 3 * DAY_IN_SECONDS, $shared['until'] );
		self::assertTrue( self::opens( $shared['share_password'] ), 'The password it gives opens the copy.' );
		self::assertSame( 3, Preview::state()['user_id'], 'As the account of the permission.' );
		self::assertTrue( $shared['share_password'] === $this->order( array() )->get_data()['share_password'], 'The state shows it again while the copy is shared.' );

		$again = $this->order( array( self::step( 'share', $shared['shown'] ) ) )->get_data();
		self::assertSame( array( 'share', '' ), array( $again['did'], $again['code'] ) );
		self::assertTrue( self::opens( $again['share_password'] ) );
		self::assertFalse( self::opens( $shared['share_password'] ), 'A new password ends the one before.' );

		$private = $this->order( array( self::step( 'private', $again['shown'] ) ) )->get_data();
		self::assertSame( array( 'private', '', true, false, 0 ), array( $private['did'], $private['code'], $private['on'], $private['shared'], $private['until'] ) );
		self::assertGreaterThanOrEqual( $before, $private['ended'] );
		self::assertTrue( '' === $private['share_password'] );
		self::assertFalse( Preview::state()['shared'] );
	}

	/** The page cache of the copy cannot be emptied, or can again. */
	private static function cache( bool $works ): void {
		$GLOBALS['ab_test_filters']['ab_mcp_pro_page_cache_purgers'] = array();
		add_filter(
			'ab_mcp_pro_page_cache_purgers',
			static fn( array $purgers ): array => $purgers + array(
				'a-cache' => static function () use ( $works ): void {
					if ( ! $works ) {
						throw new \RuntimeException( 'The cache does not answer.' );
					}
				},
			)
		);
	}

	/**
	 * Prüft: with the step that makes it private, and with no other answer,
	 * the copy says whether its page cache is emptied; not where the step was
	 * not done.
	 * Sonst: the live site cannot tell the person, or tells her of a cache
	 * nobody tried to empty.
	 */
	public function testTheCopySaysWithPrivateAloneWhetherItsPageCacheIsEmptied(): void {
		$cache = function ( string $do, ?string $shown = null ): ?bool {
			$data = $this->order( '' === $do ? array() : array( self::step( $do, $shown ?? Preview::fingerprint() ) ) )->get_data();
			return $data['page_cache'] ?? null;
		};
		self::cache( false );
		self::assertSame( array( null, null, null ), array( $cache( '' ), $cache( 'share' ), $cache( 'private', str_repeat( 'f', 16 ) ) ) );
		self::assertFalse( $cache( 'private' ) );
		self::cache( true );
		self::assertSame( array( null, true ), array( $cache( 'share' ), $cache( 'private' ) ) );
	}

	/* ---------------------------------- the restore points of the copy (R3a) */

	/** The list the copy gives, over one without a point. */
	private static function points_list( array $over = array() ): array {
		return array_merge(
			array(
				'why'          => '',
				'table'        => '',
				'engine'       => '',
				'max'          => 3,
				'offer'        => true,
				'first'        => false,
				'room'         => '',
				'back'         => '',
				'back_time'    => 0,
				'written'      => 0,
				'trash'        => 0,
				'kept'         => 0,
				'expired'      => 0,
				'expired_days' => 0,
				'ended'        => 0,
				'ended_at'     => 0,
				'shown'        => str_repeat( 'c', 16 ),
				'points'       => array(),
			),
			$over
		);
	}

	/** One point as the copy gives it. */
	private static function point( string $digit, array $over = array() ): array {
		return array_merge(
			array(
				'id'         => str_repeat( $digit, 16 ),
				'time'       => 1766000000 + 1000 * (int) hexdec( $digit ),
				'expires'    => 1999999999,
				'origin'     => 'hand',
				'changes'    => 0,
				'incomplete' => 0,
			),
			$over
		);
	}

	/**
	 * Restore points hold on the copy from now on, with these there, the
	 * oldest first; $over: more of what the copy stores about them.
	 */
	private function points_hold( array $points = array(), array $over = array() ): AbTestRestoreCalls {
		$here = $this->here;
		$this->on( 'staging' );
		$db = ab_test_restore_calls();
		update_option( Points::DB_OPTION, (string) Points::VERSION );
		update_option( Points::MARK, '1' );
		foreach ( $points as $i => $point ) {
			$points[ $i ] = array( 'number' => $i + 1, 'user' => 3, 'login' => 'berta', 'max_id' => 0, 'auto_drafts' => array(), 'later' => array() ) + $point;
		}
		$db->row = serialize( $over + array( 'points' => $points, 'next' => count( $points ), 'first' => AB_MCP_Staging::bind() ) );
		$this->on( $here );
		return $db;
	}

	/** Every state of the points: what the database of the copy holds and says, and what its list then says. */
	public static function pointStates(): array {
		$run = array( 'run' => 'r', 'until' => 1999999999, 'point' => 1, 'time' => 1766001000 );
		return array(
			'none'                               => array( array(), array(), array(), array() ),
			'half full, the newest first'        => array( array( self::point( '1', array( 'origin' => 'auto' ) ), self::point( '2' ) ), array(), array( 'changed' => array( 1 => 4 ) ), array( 'points' => array( self::point( '2' ), self::point( '1', array( 'origin' => 'auto', 'changes' => 4 ) ) ) ) ),
			'full'                               => array( array( self::point( '1' ), self::point( '2' ), self::point( '3' ) ), array(), array(), array( 'points' => array( self::point( '3' ), self::point( '2' ), self::point( '1' ) ) ) ),
			'one whose time is over'             => array( array( self::point( '1', array( 'expires' => 1766604800 + 1000 ) ), self::point( '2' ) ), array(), array(), array( 'points' => array( self::point( '2' ) ), 'expired' => 1, 'expired_days' => 7 ) ),
			'one that is incomplete'             => array( array( self::point( '1', array( 'incomplete' => 1766005000 ) ) ), array(), array(), array( 'points' => array( self::point( '1', array( 'incomplete' => 1766005000 ) ) ) ) ),
			'one with an open mark'              => array( array( self::point( '1' ) ), array(), array( 'open' => array( 1 ) ), array( 'points' => array( self::point( '1', array( 'incomplete' => 1766001000 ) ) ) ) ),
			'the changes do not read'            => array( array( self::point( '1' ) ), array(), array( 'uncounted' => true ), array( 'points' => array( self::point( '1', array( 'changes' => null ) ) ) ) ),
			'no room left'                       => array( array( self::point( '1' ) ), array(), array( 'bytes' => 200000000 ), array( 'room' => 'full', 'points' => array( self::point( '1' ) ) ) ),
			'the room cannot be counted'         => array( array( self::point( '1' ) ), array(), array( 'bytes' => null ), array( 'room' => 'unread', 'points' => array( self::point( '1' ) ) ) ),
			'it goes back right now'             => array( array( self::point( '1' ) ), array( 'going' => $run ), array(), array( 'back' => 'going', 'back_time' => 1766001000, 'points' => array( self::point( '1' ) ) ) ),
			'going back did not work'            => array( array( self::point( '1' ) ), array( 'going' => array( 'until' => 1766002000 ) + $run ), array(), array( 'back' => 'failed', 'points' => array( self::point( '1' ) ) ) ),
			'it went back'                       => array( array( self::point( '1' ) ), array( 'result' => array( 'run' => 'r', 'time' => 1766001000, 'written' => 5, 'trash' => 2, 'kept' => 1 ) ), array(), array( 'back' => 'done', 'back_time' => 1766001000, 'written' => 5, 'trash' => 2, 'kept' => 1, 'points' => array( self::point( '1' ) ) ) ),
			'points that ended'                  => array( array(), array( 'ended' => array( 'count' => 2, 'at' => 1766003000 ) ), array(), array( 'ended' => 2, 'ended_at' => 1766003000 ) ),
			'the first one could not be set'     => array( array(), array( 'first' => 'of before' ), array( 'busy' => true ), array( 'first' => true ) ),
			'the tables are not there yet'       => array( array(), array(), array( 'problems' => array( 'table missing' ) ), array( 'why' => 'tables', 'shown' => '' ) ),
			'a table that is not InnoDB'         => array( array(), array(), array( 'engines' => array( 'wp_postmeta' => 'MyISAM' ) ), array( 'why' => 'engine', 'table' => 'wp_postmeta', 'engine' => 'MyISAM', 'shown' => '' ) ),
			'an older database server'           => array( array(), array(), array( 'version' => '5.7.4-log' ), array( 'why' => 'server', 'shown' => '' ) ),
			'its points do not read'             => array( array(), array(), array( 'unreadable' => true ), array( 'why' => 'unread', 'shown' => '' ) ),
		);
	}

	/**
	 * Prüft, one case for each: with its state the copy gives its restore
	 * points, each value of the fixed list and nothing besides: no sentence,
	 * no account; and the live site keeps exactly that.
	 * Sonst: the person sees other points on the live site than on the copy,
	 * or a text of the copy stands on the live site.
	 */
	#[DataProvider( 'pointStates' )]
	public function testTheCopyGivesItsRestorePointsAsAFixedList( array $points, array $stored, array $database, array $list ): void {
		$db = $this->points_hold( $points, $stored );
		foreach ( $database as $field => $value ) {
			$db->$field = $value;
		}
		ini_set( 'error_log', '/dev/null' ); // What the copy notes of a read that fails.
		$this->wire();
		self::assertSame( array( 'done', '' ), self::ended( AB_MCP_Sync_Pickup::ask_board() ) );
		$got = AB_MCP_Sync_Pickup::copy_board()['board']['points'];
		self::assertSame( isset( $list['shown'] ), '' === $got['shown'], 'A print of the list wherever there is one.' );
		self::assertSame( self::points_list( $list ), array_merge( $got, array( 'shown' => $list['shown'] ?? str_repeat( 'c', 16 ) ) ) );
	}

	/**
	 * Prüft: the first question sets the first point of a copy, as its card
	 * does, and later ones none; the live site has none of its own.
	 * Sonst: a copy nobody opens has nothing to go back to, or the question
	 * leaves a trace on the live site.
	 */
	public function testTheFirstQuestionSetsTheFirstPointOnTheCopyAlone(): void {
		$db = $this->points_hold( array(), array( 'first' => '' ) );
		$this->wire();
		foreach ( array( 'the first', 'the second' ) as $question ) {
			$points = AB_MCP_Sync_Pickup::ask_board()['found']['board']['points']['points'];
			self::assertSame( array( 'auto' ), array_column( $points, 'origin' ), $question );
			self::assertSame( array_column( $db->state()['points'], 'id' ), array_column( $points, 'id' ) );
		}
		foreach ( array( Points::OPTION, Points::MARK, Points::DB_OPTION ) as $option ) {
			self::assertArrayNotHasKey( $option, $GLOBALS['ab_test_options'], 'Nothing on the live site.' );
		}
	}

	/**
	 * Prüft: the print names which points stand and until when, not what
	 * counts on with every change on the copy.
	 * Sonst: every change of the AI turns the next click away, or a click
	 * goes through on another list than the one shown.
	 */
	public function testThePrintNamesThePointsNotTheChangesSince(): void {
		$db    = $this->points_hold( array( self::point( '1' ), self::point( '2' ) ) );
		$shown = fn(): string => $this->order( array() )->get_data()['points']['shown'];
		$was   = $shown();
		self::assertMatchesRegularExpression( '/^[0-9a-f]{16}\z/', $was );
		$db->changed = array( 1 => 9 );
		$db->open    = array( 2 );
		self::assertSame( $was, $shown() );
		foreach ( array( array( self::point( '1' ) ), array( self::point( '1' ), self::point( '3' ) ), array( self::point( '1' ), self::point( '2', array( 'expires' => 0 ) ) ) ) as $other ) {
			$this->points_hold( $other );
			self::assertNotSame( $was, $shown() );
		}
	}

	/** What is no list of restore points: none (an older copy), or one value that is none of its kind. */
	public static function noPoints(): array {
		$list = self::points_list( array( 'points' => array( self::point( '1' ) ) ) );
		$with = static fn( array $over ): array => array( array_merge( $list, $over ) );
		return array(
			'an older copy sends none'  => array( null ),
			'a sentence for a word'     => $with( array( 'why' => 'Buy it now' ) ),
			'a sentence for a table'    => $with( array( 'table' => 'Buy it now' ) ),
			'a sentence for an engine'  => $with( array( 'engine' => 'Buy it now' ) ),
			'a room it does not know'   => $with( array( 'room' => 'x' ) ),
			'an end it does not know'   => $with( array( 'back' => 'x' ) ),
			'a number as text'          => $with( array( 'max' => '3' ) ),
			'a negative number'         => $with( array( 'written' => -1 ) ),
			'no print'                  => $with( array( 'shown' => 'x' ) ),
			'points that are no list'   => $with( array( 'points' => array( 'a' => self::point( '1' ) ) ) ),
			'a point without its id'    => $with( array( 'points' => array( self::point( '1', array( 'id' => '1' ) ) ) ) ),
			'an origin it does not know' => $with( array( 'points' => array( self::point( '1', array( 'origin' => 'Buy it now' ) ) ) ) ),
			'changes as text'           => $with( array( 'points' => array( self::point( '1', array( 'changes' => 'many' ) ) ) ) ),
		);
	}

	/**
	 * Prüft, one case for each: what is not exactly the list counts as none;
	 * what a copy sends besides is left out; the sharing stands in both cases.
	 * Sonst: a text of the copy stands on the live site, or an older copy
	 * can no longer be shared from there.
	 */
	#[DataProvider( 'noPoints' )]
	public function testTheLiveSiteKeepsNothingButTheListOfTheRestorePoints( ?array $points ): void {
		$list = self::points_list( array( 'points' => array( self::point( '1' ) ) ) );
		$this->copy_answers( 200, self::sent( '', array( 'points' => array_merge( $list, array( 'note' => 'Buy it now', 'points' => array( self::point( '1' ) + array( 'number' => 7, 'login' => 'berta' ) ) ) ) ) ) );
		self::assertSame( $list, AB_MCP_Sync_Pickup::ask_board()['found']['board']['points'] );
		$this->copy_answers( 200, self::sent( '', null === $points ? array() : array( 'points' => $points ) ) );
		$end = AB_MCP_Sync_Pickup::ask_board();
		self::assertSame( array( 'done', '' ), self::ended( $end ) );
		self::assertTrue( $end['kept'] );
		self::assertNull( $end['found']['board']['points'] );
		self::assertTrue( $end['found']['board']['on'] );
	}

	public static function noList(): array {
		$shown = str_repeat( 'a', 16 );
		return array(
			'opens to everyone'       => array( array( self::step( 'off', $shown ) ) ),
			'a restore point'         => array( array( self::step( 'point_back', $shown ) ) ),
			'no word'                 => array( array( self::step( '', $shown ) ) ),
			'twice'                   => array( array( self::step( 'share', $shown ), self::step( 'share', $shown ) ) ),
			'both steps'              => array( array( self::step( 'share', $shown ), self::step( 'private', $shown ) ) ),
			'without what it showed'  => array( array( array( 'kind' => 'share' ) ) ),
			'null for what it showed' => array( array( array( 'kind' => 'share', 'ref' => null ) ) ),
			'no print of a state'     => array( array( self::step( 'share', 'x' ) ) ),
			'a point without a print' => array( array( self::step( 'point_save', '' ) ) ),
			'a point by its number'   => array( array( self::step( 'point_remove', $shown . ':1' ) ) ),
			'a point without the list' => array( array( self::step( 'point_remove', $shown ) ) ),
			'a field more'            => array( array( self::step( 'share', $shown ) + array( 'days' => 30 ) ) ),
			'no list'                 => array( self::step( 'share', $shown ) ),
			'a cursor'                => array( array(), array( 'cursor' => array( 'package' => 'x' ) ) ),
			'a report'                => array( array(), array( 'report_hash' => str_repeat( 'a', 64 ) ) ),
		);
	}

	/**
	 * Prüft, one case for each: what is not exactly one step of the list is a
	 * route the copy does not know, and nothing changes there.
	 * Sonst: the live site opens the copy to everyone, or does two things
	 * with one click.
	 */
	#[DataProvider( 'noList' )]
	public function testWhatIsNotExactlyOneStepOfTheListIsAnUnknownRoute( array $refs, array $over = array() ): void {
		$stands = self::stands();
		self::assertNull( $this->order( $refs, $over ) );
		self::assertSame( $stands, self::stands() );
	}

	/**
	 * Prüft: a step on a state that is not the one shown any more changes
	 * nothing, and the answer carries the state as it is.
	 * Sonst: a second click ends a password that was just sent to someone.
	 */
	public function testAStepOnAStateThatIsNoLongerTheOneShownChangesNothing(): void {
		$old = Preview::fingerprint();
		self::assertSame( '', $this->order( array( self::step( 'share', $old ) ) )->get_data()['code'] );
		$stands = self::stands();
		foreach ( array( 'share', 'private' ) as $kind ) {
			$data = $this->order( array( self::step( $kind, $old ) ) )->get_data();
			self::assertSame( array( $kind, 'stale', true, Preview::fingerprint() ), array( $data['did'], $data['code'], $data['shared'], $data['shown'] ) );
			self::assertTrue( self::opens( $data['share_password'] ), 'The password in force, not another one.' );
			self::assertSame( $stands, self::stands(), $kind );
		}
	}

	/** What an order for a step about the restore points came to: its code, and the ids and origins the answer lists, the newest first. */
	private function on_points( string $do, string $ref ): array {
		$answer = $this->order( array( self::step( $do, $ref ) ) );
		self::assertNotNull( $answer );
		$data = $answer->get_data();
		self::assertSame( array( 200, $do ), array( $answer->get_status(), $data['did'] ) );
		return array( $data['code'], array_column( $data['points']['points'], 'origin', 'id' ), $data['points']['shown'] );
	}

	/**
	 * Prüft: a point is set on the copy, under the account of the permission,
	 * and one is removed by its id; the answer carries the list after it, and
	 * the sharing stands as it was.
	 * Sonst: the person on the live site keeps no state before the next task
	 * of the AI, or cannot make room for one.
	 */
	public function testTheCopySetsAndRemovesARestorePoint(): void {
		$db     = $this->points_hold( array( self::point( '1', array( 'origin' => 'auto' ) ), self::point( '2' ) ) );
		$stands = self::stands();
		list( $one, $two ) = array( str_repeat( '1', 16 ), str_repeat( '2', 16 ) );
		$list   = $this->order( array() )->get_data()['points']['shown'];

		list( $code, $points, $list ) = $this->on_points( 'point_save', $list );
		$new = (string) array_key_first( $points );
		self::assertSame( array( '', array( $new => 'hand', $two => 'hand', $one => 'auto' ) ), array( $code, $points ) );
		self::assertSame( array( $new, 3 ), array( end( $db->state()['points'] )['id'], end( $db->state()['points'] )['user'] ) );
		self::assertSame( 0, $db->held, 'No lock is left.' );

		list( $code, $points ) = $this->on_points( 'point_remove', $list . ':' . $two );
		self::assertSame( array( '', array( $new => 'hand', $one => 'auto' ) ), array( $code, $points ) );
		self::assertSame( array( $one, $new ), array_column( $db->state()['points'], 'id' ) );
		self::assertSame( $stands, self::stands() );
	}

	/** What no longer fits the page of the live site: the step, whether its print is the one of now, and the point it names. */
	public static function notThisList(): array {
		return array(
			'a point set on another list'        => array( 'point_save', false, '' ),
			'one removed from another list'      => array( 'point_remove', false, '1' ),
			'a point that is none of this copy'  => array( 'point_remove', true, 'f' ),
			'no question over another list'      => array( 'point_ask', false, '1' ),
			'no question about a point it lacks' => array( 'point_ask', true, 'f' ),
			'no going back to a point it lacks'  => array( 'point_back', true, 'f' ),
		);
	}

	/**
	 * Prüft, one case for each: where the page showed another list, or names
	 * a point that is not there, nothing changes, and the answer carries the
	 * list as it is.
	 * Sonst: a page from before takes a point away the person never saw.
	 */
	#[DataProvider( 'notThisList' )]
	public function testAStepOnAnotherListOfPointsChangesNothing( string $do, bool $now, string $digit ): void {
		$db   = $this->points_hold( array( self::point( '1' ), self::point( '2' ) ) );
		$row  = $db->row;
		$list = $this->order( array() )->get_data()['points']['shown'];
		$ref  = ( $now ? $list : str_repeat( 'a', 16 ) ) . ( '' === $digit ? '' : ':' . str_repeat( $digit, 16 ) );
		self::assertSame( array( 'stale', array( str_repeat( '2', 16 ) => 'hand', str_repeat( '1', 16 ) => 'hand' ), $list ), $this->on_points( $do, $ref ) );
		self::assertSame( $row, $db->row );
	}

	/** Why the copy sets or removes no point: the step, what holds it there, its word, and whether its points are as they were. */
	public static function noPointNow(): array {
		$going = array( 'going' => array( 'run' => 'r', 'until' => 1999999999, 'point' => 1, 'time' => 1766001000 ) );
		return array(
			'an AI writes, no point is set'           => array( 'point_save', array(), array( 'busy' => true ), 'busy' ),
			'it goes back, no point is set'           => array( 'point_save', $going, array(), 'busy' ),
			'it goes back, none is removed'           => array( 'point_remove', $going, array(), 'busy' ),
			'all are used'                            => array( 'point_save', array(), array(), 'full', 1 ),
			'nothing can be written, none is set'     => array( 'point_save', array(), array( 'unwritable' => true ), 'unread' ),
			'nothing can be written, none is removed' => array( 'point_remove', array(), array( 'unwritable' => true ), 'unread' ),
			'the tables went, no point is set'        => array( 'point_save', array(), array( 'problems' => array( 'gone' ) ), 'unavailable' ),
			'the tables went, none is removed'        => array( 'point_remove', array(), array( 'problems' => array( 'gone' ) ), 'unavailable' ),
			'it goes back, no question'               => array( 'point_ask', $going, array(), 'busy' ),
			'it goes back, not a second time'         => array( 'point_back', $going, array(), 'busy' ),
			'an AI writes, it does not go back'       => array( 'point_back', array(), array( 'busy' => true ), 'busy' ),
			'the tables went, no question'            => array( 'point_ask', array(), array( 'problems' => array( 'gone' ) ), 'unavailable' ),
			'the tables went, it does not go back'    => array( 'point_back', array(), array( 'problems' => array( 'gone' ) ), 'unavailable' ),
			'its changes do not read, no question'    => array( 'point_ask', array(), array( 'made' => null ), 'unread' ),
			'its changes do not read, not back'       => array( 'point_back', array(), array( 'made' => null ), 'unread' ),
			'a change was not recorded, no question'  => array( 'point_ask', array(), array( 'open' => array( 1 ) ), 'stale' ),
			'a change was not recorded, not back'     => array( 'point_back', array(), array( 'open' => array( 1 ) ), 'stale' ),
		);
	}

	/**
	 * Prüft, one case for each: what holds a step about the points comes back
	 * as one word, never as a sentence, and the points stand as they were.
	 * Sonst: the live site shows a sentence of the copy, or says it worked.
	 */
	#[DataProvider( 'noPointNow' )]
	public function testWhatHoldsAStepAboutThePointsComesBackAsAWord( string $do, array $stored, array $database, string $code, int $max = 3 ): void {
		$db = $this->points_hold( array( self::point( '1' ) ), $stored );
		add_filter( 'ab_mcp_restore_points_max', static fn() => $max );
		$list = $this->order( array() )->get_data()['points']['shown'];
		foreach ( $database as $field => $value ) {
			$db->$field = $value;
		}
		Points::forget();
		( new ReflectionProperty( Points::class, 'naht_restore_points' ) )->setValue( null, $db );
		ini_set( 'error_log', '/dev/null' ); // What the copy notes of it.
		$row = $db->row;
		self::assertSame( $code, $this->on_points( $do, 'point_save' === $do ? $list : $list . ':' . str_repeat( '1', 16 ) )[0] );
		self::assertSame( $row, $db->row );
	}

	/**
	 * Prüft: a person on the live site sets a point on the copy and removes
	 * it, and the live site has no point of its own at any time; what holds
	 * it there comes as its word, only for a step about the points.
	 * Sonst: the click changes the live site, or its page cannot say why
	 * nothing happened.
	 */
	public function testFromTheLiveSiteAPointIsSetAndRemovedOnTheCopyAlone(): void {
		$db = $this->points_hold( array( self::point( '1' ) ) );
		$this->wire();
		$live = static function (): void {
			foreach ( array( Points::OPTION, Points::MARK, Points::DB_OPTION ) as $option ) {
				self::assertArrayNotHasKey( $option, $GLOBALS['ab_test_options'], 'Nothing on the live site.' );
			}
		};
		$list = AB_MCP_Sync_Pickup::ask_board()['found']['board']['points'];
		$end  = AB_MCP_Sync_Pickup::ask_board( 'point_save', $list['shown'] );
		self::assertSame( array( 'done', '', true ), array( ...self::ended( $end ), $end['kept'] ) );
		self::assertSame( $end['found'], AB_MCP_Sync_Pickup::copy_board() );
		$list = $end['found']['board']['points'];
		self::assertCount( 2, $list['points'] );
		self::assertCount( 2, $db->state()['points'] );
		$live();
		$end = AB_MCP_Sync_Pickup::ask_board( 'point_remove', $list['shown'] . ':' . $list['points'][0]['id'] );
		self::assertSame( array( 'done', '' ), self::ended( $end ) );
		self::assertSame( array( str_repeat( '1', 16 ) ), array_column( $db->state()['points'], 'id' ) );
		self::assertSame( array( str_repeat( '1', 16 ) ), array_column( $end['found']['board']['points']['points'], 'id' ) );
		$live();

		$list = self::points_list();
		foreach ( Board::POINT_CODES as $code ) {
			$this->copy_answers( 200, self::sent( 'point_save', array( 'code' => $code, 'points' => $list ) ) );
			$end = AB_MCP_Sync_Pickup::ask_board( 'point_save', $list['shown'] );
			self::assertSame( array( 'code', $code ), self::ended( $end ) );
			self::assertSame( $list, $end['found']['board']['points'], 'With the list as it is.' );
			$this->copy_answers( 200, self::sent( 'share', array( 'code' => $code, 'points' => $list ) ) );
			self::assertSame( 'unclear', self::ended( AB_MCP_Sync_Pickup::ask_board( 'share', '' ) )[0], 'No word of the sharing.' );
		}
	}

	/**
	 * Prüft: where it is not known whether a point was set, that stays until
	 * the copy gives its state, whatever a question in between runs into; the
	 * link and the password of the sharing stand as before, and the page asks
	 * at once. An answer without a list is no end either.
	 * Sonst: the person sets the same point twice, or loses the password she
	 * shares because a point could not be set.
	 */
	public function testAnUnclearEndOfAStepAboutThePointsLeavesTheSharingAsItWas(): void {
		$this->points_hold( array( self::point( '1' ) ) );
		$password = $this->shared();
		$shown    = AB_MCP_Sync_Pickup::copy_board()['board']['points']['shown'];
		$timeout  = new WP_Error( 'http_request_failed', 'timeout' );
		$flags    = static fn(): array => array( AB_MCP_Sync_Pickup::copy_board()['points_unclear'], AB_MCP_Sync_Pickup::copy_board()['unclear'], $password === AB_MCP_Sync_Pickup::share_password() );
		self::assertSame( array( false, false, true ), $flags() );
		foreach ( array( array( $timeout, null ), array( 200, self::sent( 'point_save' ) ) ) as $answer ) {
			$this->copy_answers( ...$answer );
			self::assertSame( 'unclear', self::ended( AB_MCP_Sync_Pickup::ask_board( 'point_save', $shown ) )[0] );
			self::assertSame( array( true, false, true ), $flags() );
			self::assertTrue( AB_MCP_Sync_Pickup::board_due( AB_MCP_Sync_Pickup::copy_board() ) );
			$this->copy_answers( $timeout, null, false );
			AB_MCP_Sync_Pickup::ask_board();
			self::assertSame( array( true, false, true ), $flags(), 'A question that fails says nothing of it.' );
			$this->wire();
			self::assertSame( array( 'done', '' ), self::ended( AB_MCP_Sync_Pickup::ask_board() ) );
			self::assertSame( array( false, false, true ), $flags() );
		}
	}

	/**
	 * Prüft: where the copy cannot store the password to be shown again, the
	 * answer to the step brings it this once; the state then has none.
	 * Sonst: the copy is shared with a password nobody ever sees.
	 */
	public function testAPasswordTheCopyCannotStoreComesWithTheStepOnce(): void {
		// The seal no longer opens, as on a server that cannot make one.
		$seal = static function ( $days ) {
			$GLOBALS['ab_test_salt'] = 'other-salt-';
			return $days;
		};
		add_filter( 'ab_mcp_preview_share_days', $seal );
		$data = $this->order( array( self::step( 'share', Preview::fingerprint() ) ) )->get_data();
		self::assertSame( array( '', true ), array( $data['code'], $data['shared'] ) );
		self::assertTrue( self::opens( $data['share_password'] ) );
		$data = $this->order( array() )->get_data();
		self::assertTrue( $data['shared'] && '' === $data['share_password'] );
	}

	/* --------------------------- the copy: one check before every step */

	/** Each reason a copy takes no step: what is so once its live site gave the sheet, and its code. */
	public static function notNow(): array {
		return array(
			'no staging copy any more'          => array( 'role', 'not_staging' ),
			'its own table names another site'  => array( 'own', 'address' ),
			'its own table does not read'       => array( 'unread', 'address' ),
			'fetching switched off'             => array( 'off', 'no_permit' ),
			'the account is no administrator'   => array( 'account', 'permit_account' ),
			'the account is gone'               => array( 'gone', 'permit_account' ),
			'another key'                       => array( 'key', 'key' ),
			'another live site, the same key'   => array( 'partner', 'no_permit' ),
		);
	}

	/** Bring one of notNow() about, on the copy. */
	private static function bring( string $what ): void {
		switch ( $what ) {
			case 'role':
				// The live site of a pair, with the key it had: only the role speaks against it.
				$raw                         = AB_MCP_Settings::get( AB_MCP_Staging::KEY );
				$raw['role']['value']        = AB_MCP_Staging::ROLE_PRODUCTION;
				$raw['pair']['partner_role'] = AB_MCP_Staging::ROLE_STAGING;
				AB_MCP_Settings::set( AB_MCP_Staging::KEY, $raw );
				self::assertSame( AB_MCP_Staging::ROLE_PRODUCTION, AB_MCP_Staging::role() );
				self::assertNotNull( AB_MCP_Staging::record()['pair'] );
				break;
			case 'own':
				// WP_HOME gives the address of the copy; the row of its table names the live site.
				$GLOBALS['wpdb']               = new \wpdb();
				$GLOBALS['wpdb']->over['home'] = 'https://www.example.com';
				break;
			case 'unread':
				$GLOBALS['wpdb']           = new \wpdb();
				$GLOBALS['wpdb']->unread[] = 'home';
				break;
			case 'off':
				self::assertTrue( AB_MCP_Sync_Order::forbid( 3 ) );
				break;
			case 'account':
				$GLOBALS['ab_test_can'] = static fn(): bool => false;
				break;
			case 'gone':
				$GLOBALS['ab_test_users'] = array();
				break;
			case 'key':
				self::assertIsArray( AB_MCP_Sync_Key::replace() );
				break;
			case 'partner':
				// A person pairs the copy with another live site; its key stays, so only the pair speaks against the order.
				$key = AB_MCP_Sync_Key::current()['key_id'];
				self::assertIsArray( AB_MCP_Staging::save( 'staging', 'https://other.example.com', null, 3, 'form' ) );
				self::assertSame( $key, AB_MCP_Sync_Key::current()['key_id'] );
				break;
		}
	}

	/**
	 * Prüft, one case for each: where one of the five does not hold right
	 * before the step (the role, the own table, the switch, the account, the
	 * key), or where the copy was paired with another live site while it
	 * asked back, nothing changes on the copy, and its code says which; the
	 * question for the state alone gets the code and no state.
	 * Sonst: a site that is no copy of its own is locked or opened, a
	 * switch a person set does not hold, or the live site of a pair that
	 * ended shares the copy of the new one.
	 */
	#[DataProvider( 'notNow' )]
	public function testTheCopyTakesNoStepWhereOneOfTheFiveDoesNotHold( string $what, string $code ): void {
		$db     = $this->points_hold( array( self::point( '1' ) ) );
		$list   = $this->order( array() )->get_data()['points']['shown'];
		$points = $db->row;
		$stands = self::stands();
		$record = AB_MCP_Settings::get( Preview::KEY );
		foreach ( array( array(), array( self::step( 'share', $stands[4] ) ), array( self::step( 'private', $stands[4] ) ), array( self::step( 'point_save', $list ) ), array( self::step( 'point_remove', $list . ':' . str_repeat( '1', 16 ) ) ) ) as $refs ) {
			$options = $GLOBALS['ab_test_options'];
			$users   = $GLOBALS['ab_test_users'];
			$answer  = $this->order( $refs, array(), static fn() => self::bring( $what ) );
			self::assertNotNull( $answer );
			self::assertSame( array( 409, array( 'refused' => $code ), 'no-store' ), self::shown( $answer ) );
			self::assertTrue( AB_MCP_Settings::get( Preview::KEY ) === $record, 'The record of the sharing is as it was.' );
			self::assertSame( $points, $db->row, 'So are the restore points.' );
			unset( $GLOBALS['wpdb'] );
			$GLOBALS['ab_test_options'] = $options;
			$GLOBALS['ab_test_users']   = $users;
			$GLOBALS['ab_test_can']     = static fn( string $cap ): bool => 'manage_options' === $cap;
		}
		self::assertSame( '', $this->order( array( self::step( 'share', $stands[4] ) ) )->get_data()['code'], 'With all five it is shared.' );
	}

	/**
	 * Prüft: a permission that goes while the step is done does not turn the
	 * step that was done into a refusal; the question alone then gets no
	 * state.
	 * Sonst: the live site says nothing happened, and the copy is shared.
	 */
	public function testAPermissionThatGoesDuringTheStepRefusesNothingThatWasDone(): void {
		$off = static function ( $days ) {
			self::assertTrue( AB_MCP_Sync_Order::forbid( 3 ) );
			return $days;
		};
		add_filter( 'ab_mcp_preview_share_days', $off );
		$answer = $this->order( array( self::step( 'share', Preview::fingerprint() ) ) );
		self::assertSame( array( 200, 'share', '', true ), array( $answer->get_status(), $answer->get_data()['did'], $answer->get_data()['code'], $answer->get_data()['shared'] ) );
		self::assertTrue( self::opens( $answer->get_data()['share_password'] ) );

		self::assertTrue( AB_MCP_Sync_Order::allow( 3 ) );
		self::assertSame( array( 409, array( 'refused' => 'no_permit' ), 'no-store' ), self::shown( $this->order( array() ) ) );
	}

	/* ------------------------------------------------------ the live site */

	/**
	 * Prüft: a person on the live site asks for the state, shares the copy,
	 * gets its password and makes it private, one request for each; the
	 * password goes to the caller alone, and the live site itself is never
	 * closed or opened.
	 * Sonst: the person has to log in to the copy, the password lies in a
	 * second database, or visitors of the live site meet a lock.
	 */
	public function testFromTheLiveSiteTheCopyIsSharedAndMadePrivate(): void {
		$this->wire();
		self::assertNull( AB_MCP_Sync_Pickup::copy_board(), 'Not asked yet.' );
		$GLOBALS['ab_test_http'] = array();
		$asked                   = AB_MCP_Sync_Pickup::ask_board();
		self::assertSame( array( 'done', '' ), self::ended( $asked ) );
		self::assertSame( AB_MCP_Sync_Pickup::copy_board(), $asked['found'] );
		self::assertSame( array( true, false ), array( $asked['found']['board']['on'], $asked['found']['board']['shared'] ) );

		$shared = AB_MCP_Sync_Pickup::ask_board( 'share', $asked['found']['board']['shown'] );
		self::assertSame( array( 'done', '', true ), array( ...self::ended( $shared ), $shared['kept'] ) );
		self::assertSame( array( 'pair', 'asked', 'code', 'unclear', 'points_unclear', 'at', 'board', 'share_password' ), array_keys( get_option( AB_MCP_Sync_Pickup::OPTION_BOARD ) ) );
		self::assertSame( array( 'on', 'shared', 'until', 'ended', 'days', 'shown', 'step', 'points' ), array_keys( $shared['found']['board'] ) );
		self::assertTrue( $shared['found']['board']['shared'] );
		self::assertFalse( $GLOBALS['ab_test_autoload'][ AB_MCP_Sync_Pickup::OPTION_BOARD ] );
		self::assertTrue( array( 'done', '' ) === self::ended( AB_MCP_Sync_Pickup::ask_board() ), 'Asked again: the password comes along, and never as it is into the table.' );
		self::assertFalse( Preview::state()['on'], 'The live site is open.' );
		self::assertFalse( array_key_exists( Preview::KEY, get_option( AB_MCP_Settings::OPT_OPTIONS ) ), 'Nothing was ever decided about it here.' );
		$this->on( 'staging' );
		self::assertTrue( self::opens( $shared['share_password'] ), 'The password opens the copy.' );

		$this->on( 'live' );
		$private = AB_MCP_Sync_Pickup::ask_board( 'private', $shared['found']['board']['shown'] );
		self::assertSame( array( 'done', '' ), self::ended( $private ) );
		self::assertTrue( '' === $private['share_password'] );
		self::assertFalse( $private['found']['board']['shared'] );
		self::assertSame( array( 15, 45, 15, 45 ), array_map( static fn( array $call ) => $call['args']['timeout'], $GLOBALS['ab_test_http'] ), 'One request each.' );
		self::assertNull( AB_MCP_Sync_Order::row( AB_MCP_Sync_Pickup::OPTION_ORDER ) );
		self::assertNull( AB_MCP_Sync_Order::row( AB_MCP_Sync_Pickup::OPTION_LOCK ) );
		self::assertFalse( Preview::state()['on'], 'The live site is open.' );
		$this->on( 'staging' );
		self::assertFalse( Preview::state()['shared'] );
	}

	/**
	 * Prüft: «nothing happened» stands only where it is proven: nothing went
	 * out, or the sheet the copy never had is gone by the hand of this site;
	 * an order that comes late finds none, and the copy stays as it was.
	 * Sonst: the person is told nothing happened, and the copy opens a minute
	 * later.
	 */
	public function testNothingHappenedOnlyWhereItIsProven(): void {
		$stands = self::stands();
		$late   = '';
		$secret = '';
		$gone   = function ( string $url, array $args ) use ( &$late, &$secret ) {
			parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $query );
			$late   = $query['order'];
			$secret = $args['headers'][ AB_MCP_Sync_Order::HEADER ];
			return new WP_Error( 'http_request_failed', 'timeout' );
		};
		$this->on( 'live' );
		$GLOBALS['ab_test_http']        = array();
		$GLOBALS['ab_test_http_answer'] = $gone;
		self::assertSame( array( 'nothing', 'no_connection' ), self::ended( AB_MCP_Sync_Pickup::ask_board( 'share', $stands[4] ) ) );
		self::assertCount( 1, $GLOBALS['ab_test_http'], 'No second try.' );
		self::assertNull( $this->given( $late ), 'The order that comes late finds no sheet.' );
		$this->copy_answers( 404, self::no_route(), false );
		self::assertSame( array( 'nothing', 'no_route' ), self::ended( AB_MCP_Sync_Pickup::ask_board( 'share', $stands[4] ) ) );
		$this->copy_answers( 200, self::sent( 'share', array( 'shared' => true ) ), false );
		self::assertSame( array( 'nothing', 'no_answer' ), self::ended( AB_MCP_Sync_Pickup::ask_board( 'share', $stands[4] ) ), 'An answer to a sheet the copy never had.' );

		// Nothing goes out.
		$GLOBALS['ab_test_http'] = array();
		$lock                    = AB_MCP_Sync_Order::lock( AB_MCP_Sync_Pickup::OPTION_LOCK, 60 );
		self::assertSame( array( 'nothing', 'running' ), self::ended( AB_MCP_Sync_Pickup::ask_board( 'share', $stands[4] ) ) );
		AB_MCP_Sync_Order::unlock( AB_MCP_Sync_Pickup::OPTION_LOCK, $lock );
		foreach ( array( array( 'off', $stands[4] ), array( 'share', 'x' ), array( 'point_back', $stands[4] ) ) as list( $do, $shown ) ) {
			self::assertSame( array( 'nothing', 'failed' ), self::ended( AB_MCP_Sync_Pickup::ask_board( $do, $shown ) ), 'No step of the list.' );
		}
		$GLOBALS['wpdb']            = new \wpdb();
		$GLOBALS['wpdb']->refused[] = AB_MCP_Sync_Pickup::OPTION_ORDER;
		self::assertSame( array( 'nothing', 'failed' ), self::ended( AB_MCP_Sync_Pickup::ask_board( 'share', $stands[4] ) ), 'The order is not stored.' );
		unset( $GLOBALS['wpdb'] );
		delete_option( AB_MCP_Sync_Anchor::OPTION );
		self::assertSame( array( 'nothing', 'anchor' ), self::ended( AB_MCP_Sync_Pickup::ask_board( 'share', $stands[4] ) ) );
		self::assertSame( array(), $GLOBALS['ab_test_http'] );
		$this->on( 'staging' );
		self::assertSame( $stands, self::stands() );
	}

	public static function unclear(): array {
		$timeout = new WP_Error( 'http_request_failed', 'timeout' );
		return array(
			'no answer in time'               => array( $timeout, null, 'no_connection' ),
			'sent elsewhere'                  => array( 302, null, 'no_connection' ),
			'the copy broke off'              => array( 500, '<p>There has been a critical error', 'no_answer' ),
			'a cut answer'                    => array( 200, '{"purpose":"copy","did":"share"', 'no_answer' ),
			'the answer to another step'      => array( 200, self::sent( 'private' ), 'no_answer' ),
			'a state that is none'            => array( 200, self::sent( 'share', array( 'until' => 'soon' ) ), 'no_answer' ),
			'a password that is none'         => array( 200, self::sent( 'share', array( 'shared' => true, 'share_password' => "a\nb" ) ), 'no_answer' ),
			'a word it does not know'         => array( 200, self::sent( 'share', array( 'code' => 'other' ) ), 'no_answer' ),
			'a refusal it does not know'      => array( 409, array( 'refused' => 'busy' ), 'no_answer' ),
			'a write that may stand there'    => array( 200, self::sent( 'share', array( 'code' => 'store' ) ), 'no_answer' ),
			'its sheet is missing here'       => array( $timeout, null, 'no_connection', 'missing' ),
			'its sheet does not read here'    => array( $timeout, null, 'no_connection', 'unread' ),
			'its sheet does not go here'      => array( $timeout, null, 'no_connection', 'stuck' ),
			'its sheet is one of another'     => array( $timeout, null, 'no_connection', 'another' ),
		);
	}

	/**
	 * Prüft, one case for each: once the copy may have had the sheet, or
	 * where this site cannot prove that it had not, the outcome is unclear;
	 * the step goes out once and never again by itself; the next opening of
	 * the page asks for the state at once, and nothing else.
	 * Sonst: the person is told nothing happened though the copy is shared,
	 * or a second try ends the password she just sent.
	 */
	#[DataProvider( 'unclear' )]
	public function testWhereItIsNotProvenItIsUnclearAndNothingIsTriedAgain( $status, $data, string $code, string $row = '' ): void {
		$print = Preview::fingerprint();
		$this->wire();
		$before = AB_MCP_Sync_Pickup::ask_board()['found'];
		$this->copy_answers( $status, $data, '' === $row, '' === $row ? null : static fn() => self::spoil( $row ) );
		$GLOBALS['ab_test_http'] = array();
		$end                     = AB_MCP_Sync_Pickup::ask_board( 'share', $print );
		unset( $GLOBALS['wpdb'] );
		self::assertSame( array( 'unclear', $code ), self::ended( $end ) );
		self::assertTrue( '' === $end['share_password'] );
		self::assertSame( 1, self::orders(), 'No second try.' );
		self::assertSame( array( 0, true, $before['at'], $before['board'] ), array( $end['found']['asked'], $end['found']['unclear'], $end['found']['at'], $end['found']['board'] ), 'The last state stays, with the word that it may not be so any more.' );

		delete_option( AB_MCP_Sync_Pickup::OPTION_ORDER );
		$this->wire();
		self::assertSame( array( 'done', '' ), self::ended( AB_MCP_Sync_Pickup::ask_board( '', '', null, true ) ) );
		self::assertSame( 2, self::orders(), 'The next opening asks at once.' );
		$this->on( 'staging' );
		self::assertSame( $print, Preview::fingerprint(), 'For the state alone.' );
	}

	/** Spoil the row of the open sheet while the copy is asked. */
	private static function spoil( string $what ): void {
		$row = AB_MCP_Sync_Pickup::OPTION_ORDER;
		if ( 'missing' === $what ) {
			delete_option( $row );
		} elseif ( 'another' === $what ) {
			update_option( $row, (string) wp_json_encode( array( 'hash' => hash( 'sha256', 'x' ), 'given' => false ) ), false );
		} else {
			$GLOBALS['wpdb']            = new \wpdb();
			$GLOBALS['wpdb']->{$what}[] = $row;
		}
	}

	/**
	 * Prüft: the live site says the code of the copy as it is, where the copy
	 * took no step or the state is another one by now; with stale the state
	 * as it is comes along.
	 * Sonst: the person reads another reason than the one she can act on.
	 */
	public function testTheLiveSiteSaysTheCodeOfTheCopy(): void {
		$this->wire();
		$old    = AB_MCP_Sync_Pickup::ask_board()['found']['board']['shown'];
		$shared = AB_MCP_Sync_Pickup::ask_board( 'share', $old );
		$stale  = AB_MCP_Sync_Pickup::ask_board( 'private', $old );
		self::assertSame( array( 'code', 'stale' ), self::ended( $stale ) );
		self::assertSame( array( '', $shared['found']['board'] ), array( $stale['found']['code'], $stale['found']['board'] ) );
		self::assertTrue( $stale['share_password'] === $shared['share_password'] );

		$this->on( 'staging' );
		self::assertTrue( AB_MCP_Sync_Order::forbid( 3 ) );
		$this->on( 'live' );
		$GLOBALS['ab_test_http'] = array();
		$off                     = AB_MCP_Sync_Pickup::ask_board( 'private', $shared['found']['board']['shown'] );
		self::assertSame( array( 'code', 'no_permit' ), self::ended( $off ) );
		self::assertSame( array( 'no_permit', $shared['found']['board'] ), array( $off['found']['code'], $off['found']['board'] ), 'The last state stays beside it.' );
		self::assertCount( 1, $GLOBALS['ab_test_http'] );
		$this->on( 'staging' );
		self::assertTrue( Preview::state()['shared'], 'Not made private.' );

		foreach ( Board::REFUSED as $code ) {
			$this->copy_answers( 409, array( 'refused' => $code ) );
			self::assertSame( array( 'code', $code ), self::ended( AB_MCP_Sync_Pickup::ask_board( 'share', $old ) ) );
			self::assertSame( $code, AB_MCP_Sync_Pickup::copy_board()['code'] );
		}
	}

	/**
	 * Prüft: only a person signed in on the live site who manages it asks and
	 * has a step taken: a call with a token does not, nor an account without
	 * that right, nor nobody; nothing goes out, nothing is stored.
	 * Sonst: an AI connected to the live site opens the copy, or removes a
	 * restore point there.
	 */
	public function testOnlyAPersonWithoutATokenAsks(): void {
		$shown = Preview::fingerprint();
		$this->wire();
		$GLOBALS['ab_test_http'] = array();
		$token                   = new \ReflectionProperty( \AB_MCP_Auth::class, 'current_token_hash' );
		$cases                   = array(
			'a token'       => static fn() => $token->setValue( null, str_repeat( 'a', 64 ) ),
			'not the right' => static fn() => $GLOBALS['ab_test_can'] = static fn(): bool => false,
			'nobody'        => static fn() => wp_set_current_user( 0 ),
		);
		foreach ( $cases as $case => $as ) {
			$can = $GLOBALS['ab_test_can'];
			$as();
			foreach ( array( '' => $shown, 'share' => $shown, 'private' => $shown, 'point_save' => $shown, 'point_remove' => $shown . ':' . $shown ) as $do => $ref ) {
				self::assertInstanceOf( WP_Error::class, AB_MCP_Sync_Pickup::ask_board( $do, $ref ), $case );
			}
			$token->setValue( null, '' );
			$GLOBALS['ab_test_can'] = $can;
			wp_set_current_user( 3 );
		}
		self::assertSame( array(), $GLOBALS['ab_test_http'] );
		self::assertFalse( get_option( AB_MCP_Sync_Pickup::OPTION_BOARD ) );
		$this->on( 'staging' );
		self::assertSame( $shown, Preview::fingerprint() );
	}

	/** The last question was asked this long ago. */
	private static function asked_ago( int $seconds ): void {
		$row          = get_option( AB_MCP_Sync_Pickup::OPTION_BOARD );
		$row['asked'] = time() - $seconds;
		update_option( AB_MCP_Sync_Pickup::OPTION_BOARD, $row, false );
	}

	/**
	 * Prüft: a copy of an older version answers as for a route it does not
	 * know, to the question and to a step; for an hour the opening of the
	 * page then asks no more, while «Check again» does.
	 * Sonst: every opening counts there as a failed try, and six in a minute
	 * hold back fetching too.
	 */
	public function testAnOlderCopyIsAskedByItselfOnceAnHourOnly(): void {
		$shown = Preview::fingerprint();
		$this->copy_answers( 404, self::no_route() );
		$GLOBALS['ab_test_http'] = array();
		foreach ( array( '', 'share' ) as $do ) {
			$end = AB_MCP_Sync_Pickup::ask_board( $do, $shown );
			self::assertSame( array( 'code', 'no_route' ), self::ended( $end ) );
			self::assertSame( array( 'no_route', null ), array( $end['found']['code'], $end['found']['board'] ) );
		}
		foreach ( array( 0, 301, 3590 ) as $ago ) {
			self::asked_ago( $ago );
			$end = AB_MCP_Sync_Pickup::ask_board( '', '', null, true );
			self::assertSame( array( 'nothing', 'fresh' ), self::ended( $end ), $ago . ' s ago.' );
			self::assertSame( 'no_route', $end['found']['code'] );
		}
		self::assertSame( 2, self::orders() );
		AB_MCP_Sync_Pickup::ask_board();
		self::assertSame( 3, self::orders(), '«Check again» asks.' );
		self::asked_ago( 3601 );
		AB_MCP_Sync_Pickup::ask_board( '', '', null, true );
		self::assertSame( 4, self::orders(), 'After an hour by itself again: the copy may have been updated.' );
	}

	/**
	 * Prüft: the opening of the page asks once in five minutes, also where
	 * the question failed; a step is never held back by it.
	 * Sonst: every opening of the page waits for the copy.
	 */
	public function testTheOpeningOfThePageAsksOnceInFiveMinutes(): void {
		$this->points_hold();
		$this->wire();
		$GLOBALS['ab_test_http'] = array();
		$first                   = AB_MCP_Sync_Pickup::ask_board( '', '', null, true );
		self::assertSame( array( 'done', '' ), self::ended( $first ) );
		$again = AB_MCP_Sync_Pickup::ask_board( '', '', null, true );
		self::assertSame( array( 'nothing', 'fresh', $first['found'] ), array( ...self::ended( $again ), $again['found'] ) );
		self::assertSame( array( 'done', '' ), self::ended( AB_MCP_Sync_Pickup::ask_board( 'share', $first['found']['board']['shown'], null, true ) ) );
		self::assertCount( 2, $GLOBALS['ab_test_http'] );
		self::asked_ago( 301 );
		$this->copy_answers( 500, 'broken' );
		self::assertSame( array( 'unclear', 'no_answer' ), self::ended( AB_MCP_Sync_Pickup::ask_board( '', '', null, true ) ) );
		self::assertSame( array( 'nothing', 'fresh' ), self::ended( AB_MCP_Sync_Pickup::ask_board( '', '', null, true ) ) );
		self::assertSame( 3, self::orders() );
	}

	/* --------------------------- the copy is not connected any more (K1) */

	/** Another key than the one the live site confirmed, as the public route of the copy gives it. */
	private function renewed(): void {
		$this->on( 'staging' );
		self::assertIsArray( AB_MCP_Sync_Key::replace() );
		$this->on( 'live' );
	}

	/** Every answer of the public route beside a silent copy; the code it leads to, '' where that of the order stays. */
	public static function publicAnswers(): array {
		$none = static fn( string $code, array $data = array() ): array => array( 'code' => $code, 'message' => 'x', 'data' => array( 'status' => 404 ) + $data );
		$role = static fn( string $site ): array => $none( 'ab_mcp_staging_key_role', array( 'site' => $site ) );
		return array(
			'another key'                        => array( 'key', 200, 'another' ),
			'no staging site any more'           => array( 'role', 404, $role( self::COPY ) ),
			'no staging site, the live site itself' => array( '', 404, $role( 'https://www.example.com' ) ),
			'no staging site, over http'         => array( '', 404, $role( 'http://staging.example.com' ) ),
			'no staging site, a folder below'    => array( '', 404, $role( self::COPY . '/shop' ) ),
			'no staging site, without its address' => array( '', 404, $none( 'ab_mcp_staging_key_role' ) ),
			'the very same key'                  => array( '', 200, 'same' ),
			'another key for another address'    => array( '', 200, 'elsewhere' ),
			'another key that does not read'     => array( '', 200, 'spoilt' ),
			'a missing key, or an older version' => array( '', 404, $none( 'ab_mcp_staging_key_none' ) ),
			'a route it does not know'           => array( '', 404, self::no_route() ),
			'the word for no staging, in a 200'  => array( '', 200, $role( self::COPY ) ),
			'the word for no staging, in a 503'  => array( '', 503, $role( self::COPY ) ),
			'sent elsewhere'                     => array( '', 302, 'another' ),
			'a sign-in before it'                => array( '', 401, $none( 'rest_forbidden' ) ),
			'maintenance'                        => array( '', 503, '<p>Briefly unavailable for scheduled maintenance.' ),
			'an empty answer'                    => array( '', 200, '' ),
			'a broken answer'                    => array( '', 200, '{"format":"ab-sync-key/1"' ),
			'a page in its place'                => array( '', 404, '<h1>Not Found</h1>' ),
			'no answer'                          => array( '', 0, null ),
		);
	}

	/** Set what the public route answers, from publicAnswers(). */
	private function publicly( int $status, $body ): void {
		$this->on( 'staging' );
		$key = AB_MCP_Sync_Key::answer();
		if ( in_array( $body, array( 'another', 'elsewhere', 'spoilt' ), true ) ) {
			self::assertIsArray( AB_MCP_Sync_Key::replace() );
			$other = AB_MCP_Sync_Key::answer();
			self::assertNotSame( $key['key_id'], $other['key_id'] );
			if ( 'elsewhere' === $body ) {
				$other['site'] = self::COPY . '/shop';
			} elseif ( 'spoilt' === $body ) {
				$other['fingerprint'] = $key['fingerprint'];
			}
			$body = $other;
		}
		$this->public = 0 === $status ? null : self::http( $status, 'same' === $body ? $key : $body );
		$this->on( 'live' );
	}

	/**
	 * Prüft, one case for each: where the copy is silent, the live site asks
	 * its public route once, reading only, without following a redirect, and
	 * says «not connected any more» only for another key and for the word that
	 * it is no staging site, each at exactly its address; every other answer
	 * leaves what the order found. Nothing of the pair is written.
	 * Sonst: a copy that is busy, closed for maintenance or behind a sign-in
	 * reads as gone, and the person begins to connect anew for nothing.
	 */
	#[DataProvider( 'publicAnswers' )]
	public function testOnlyAnotherKeyOrNoStagingSiteSaysTheCopyIsNotConnected( string $code, int $status, $body ): void {
		$silent = array( array( 'nothing', 'no_route', 404, self::no_route(), false ), array( 'nothing', 'no_answer', 503, 'broken', false ), array( 'unclear', 'no_answer', 500, 'broken', true ) );
		$this->publicly( $status, $body );
		foreach ( $silent as list( $outcome, $was, $answer, $data, $give ) ) {
			$this->copy_answers( $answer, $data, $give );
			$pair                    = array( get_option( AB_MCP_Settings::OPT_OPTIONS ), get_option( AB_MCP_Sync_Anchor::OPTION ), get_option( AB_MCP_Sync_Anchor::OPTION_RETIRED, null ) );
			$GLOBALS['ab_test_http'] = array();
			$end                     = AB_MCP_Sync_Pickup::ask_board();
			$found                   = '' === $code ? $was : $code;
			self::assertSame( array( $outcome, $found ), self::ended( $end ) );
			self::assertSame( array( true, $found, $code ), array( $end['kept'], AB_MCP_Sync_Pickup::copy_board()['code'], AB_MCP_Sync_Pickup::lost() ) );
			self::assertSame( $pair, array( get_option( AB_MCP_Settings::OPT_OPTIONS ), get_option( AB_MCP_Sync_Anchor::OPTION ), get_option( AB_MCP_Sync_Anchor::OPTION_RETIRED, null ) ) );
			self::assertSame( 1, self::orders() );
			self::assertCount( 2, $GLOBALS['ab_test_http'], 'One question more, never a second.' );
			$asked = $GLOBALS['ab_test_http'][1];
			self::assertMatchesRegularExpression( '~^' . preg_quote( self::PUBLIC, '~' ) . '\d+\z~', $asked['url'] );
			self::assertSame( 0, $asked['args']['redirection'] );
			self::assertArrayNotHasKey( AB_MCP_Sync_Order::HEADER, (array) ( $asked['args']['headers'] ?? array() ), 'No secret goes to a public route.' );
		}
	}

	/**
	 * Prüft: a copy that gave a word of its own, or that did not answer at
	 * all, is not asked again.
	 * Sonst: each opening of the page asks a slow server twice.
	 */
	public function testOnlyASilentCopyIsAskedOnItsPublicRoute(): void {
		$this->publicly( 200, 'another' );
		$cases = array( array( new WP_Error( 'http_request_failed', 'timeout' ), null ), array( 302, null ), array( 409, array( 'refused' => 'no_permit' ) ), array( 409, array( 'refused' => 'permit_account' ) ), array( 200, self::sent( '' ) ) );
		foreach ( $cases as list( $status, $data ) ) {
			$this->copy_answers( $status, $data );
			$GLOBALS['ab_test_http'] = array();
			AB_MCP_Sync_Pickup::ask_board();
			self::assertCount( 1, $GLOBALS['ab_test_http'] );
			self::assertSame( '', AB_MCP_Sync_Pickup::lost() );
		}
	}

	/**
	 * Prüft, with the routes of both sites: the copy with a renewed key and
	 * the copy made again from the live site are not connected any more;
	 * the one whose key is missing, and the one that is only silent, are.
	 * Sonst: what the copy says and what the live site reads do not fit.
	 */
	public function testTheLiveSiteReadsWhatTheCopyItselfSays(): void {
		$this->wire();
		self::assertSame( array( 'done', '' ), self::ended( AB_MCP_Sync_Pickup::ask_board() ) );
		self::assertSame( '', AB_MCP_Sync_Pickup::lost() );
		$this->on( 'staging' );
		$rows = $GLOBALS['ab_test_options'];
		delete_option( AB_MCP_Sync_Key::OPTION_SOURCE );
		$this->on( 'live' );
		self::assertSame( array( 'nothing', 'no_route' ), self::ended( AB_MCP_Sync_Pickup::ask_board() ), 'The role stands, its key is missing: that is not sure.' );
		self::assertSame( '', AB_MCP_Sync_Pickup::lost() );
		$this->on( 'staging' );
		$GLOBALS['ab_test_options'] = $rows;
		AB_MCP_Settings::forget_cached();
		$this->renewed();
		self::assertSame( array( 'code', 'key' ), self::ended( AB_MCP_Sync_Pickup::ask_board() ) );
		self::assertSame( 'key', AB_MCP_Sync_Pickup::lost() );
		$this->cloned();
		$this->on( 'live' );
		self::assertSame( array( 'nothing', 'role' ), self::ended( AB_MCP_Sync_Pickup::ask_board() ) );
		self::assertSame( 'role', AB_MCP_Sync_Pickup::lost() );
		$this->on( 'staging' );
		$GLOBALS['ab_test_options'] = $rows;
		$this->on( 'live' );
		self::assertSame( array( 'done', '' ), self::ended( AB_MCP_Sync_Pickup::ask_board() ) );
		self::assertSame( '', AB_MCP_Sync_Pickup::lost(), 'The copy of before is back.' );
	}

	/**
	 * Prüft: only over https, at the address stored, whoever asks.
	 * Sonst: someone on the way says that the copy is not connected.
	 */
	public function testThePublicRouteIsAskedOnlyOverHttpsAtTheStoredAddress(): void {
		$fetcher = new class( $this->public_route() ) {
			public $asked = array();
			private $answer;
			public function __construct( array $answer ) {
				$this->answer = $answer;
			}
			public function get( $url, array $args = array() ) {
				unset( $args );
				$this->asked[] = $url;
				return $this->answer;
			}
		};
		$this->on( 'live' );
		self::assertSame( AB_MCP_Sync_Anchor::active()['key_id'], AB_MCP_Sync_Anchor::key_there( $fetcher ) );
		self::assertCount( 1, $fetcher->asked );
		self::assertStringStartsWith( self::PUBLIC, $fetcher->asked[0] );
		self::assertIsArray( AB_MCP_Staging::save( 'production', 'http://staging.example.com', null, 3, 'form' ) );
		self::assertNull( AB_MCP_Sync_Anchor::key_there( $fetcher ) );
		self::assertNotInstanceOf( WP_Error::class, AB_MCP_Staging::remove_pair() );
		self::assertNull( AB_MCP_Sync_Anchor::key_there( $fetcher ) );
		self::assertCount( 1, $fetcher->asked );
	}

	/**
	 * Prüft: where the table of the live site names another site, a copy that
	 * is no staging site any more is only silent, as before.
	 * Sonst: the card sends the person to save a role that changes the one of
	 * her live site.
	 */
	public function testWithASharedTableNoRoleOnTheCopyIsAskedFor(): void {
		$this->publicly( 404, array( 'code' => AB_MCP_Sync_Key::NOT_STAGING, 'data' => array( 'site' => self::COPY ) ) );
		$this->copy_answers( 404, self::no_route(), false );
		$GLOBALS['wpdb']               = new \wpdb();
		$GLOBALS['wpdb']->over['home'] = self::COPY;
		self::assertSame( array( 'nothing', 'no_route' ), self::ended( AB_MCP_Sync_Pickup::ask_board() ) );
		self::assertSame( '', AB_MCP_Sync_Pickup::lost() );
		$GLOBALS['wpdb']->over = array();
		self::assertSame( array( 'nothing', 'role' ), self::ended( AB_MCP_Sync_Pickup::ask_board() ) );
	}

	/**
	 * Prüft: a step whose end is not known stays so beside the word that the
	 * copy is not connected, until the copy gives its state; its password
	 * shows nowhere, and with the very same sharing it is there again.
	 * Sonst: the person is told what became of her click though nobody knows
	 * it, or a password stands on the page for a copy nobody reaches.
	 */
	public function testAnUnclearEndStaysBesideACopyThatIsNotConnected(): void {
		$password = $this->shared();
		$shown    = AB_MCP_Sync_Pickup::copy_board()['board']['shown'];
		$this->publicly( 404, array( 'code' => AB_MCP_Sync_Key::NOT_STAGING, 'data' => array( 'site' => self::COPY ) ) );
		$this->copy_answers( 404, self::no_route(), false );
		AB_MCP_Sync_Pickup::ask_board();
		self::assertTrue( 'role' === AB_MCP_Sync_Pickup::lost() && null === AB_MCP_Sync_Pickup::share_password() && '' !== self::sealed() );
		$this->copy_answers( 500, 'broken' );
		self::assertSame( array( 'unclear', 'role' ), self::ended( AB_MCP_Sync_Pickup::ask_board( 'share', $shown ) ) );
		$board = AB_MCP_Sync_Pickup::copy_board();
		self::assertSame( array( 'role', true, 0 ), array( $board['code'], $board['unclear'], $board['asked'] ) );
		$this->publicly( 200, 'same' );
		$this->copy_answers( 503, 'broken', false );
		AB_MCP_Sync_Pickup::ask_board();
		$board = AB_MCP_Sync_Pickup::copy_board();
		self::assertSame( array( '', 'no_answer', true ), array( AB_MCP_Sync_Pickup::lost(), $board['code'], $board['unclear'] ) );
		$this->copy_answers( 200, self::sent( '', array( 'shared' => true, 'until' => time() + 900, 'shown' => $shown ) ) );
		self::assertSame( array( 'done', '' ), self::ended( AB_MCP_Sync_Pickup::ask_board() ) );
		self::assertTrue( $password === AB_MCP_Sync_Pickup::share_password() );
	}

	/** Every way a copy says nothing: how the order ends, and what its public route answers. */
	public static function saysNothing(): array {
		$timeout = new WP_Error( 'http_request_failed', 'timeout' );
		return array(
			'no answer in time'                   => array( $timeout, null, false, 0, null ),
			'sent elsewhere'                      => array( 302, null, false, 302, 'x' ),
			'maintenance'                         => array( 503, 'x', false, 503, 'x' ),
			'a broken answer after it took the order' => array( 500, 'broken', true, 0, null ),
			'AlphaBridge is off there'            => array( 404, self::no_route(), false, 404, self::no_route() ),
			'another site answers at its address' => array( 404, self::no_route(), false, 404, array( 'code' => AB_MCP_Sync_Key::NOT_STAGING, 'data' => array( 'site' => 'https://www.example.com' ) ) ),
		);
	}

	/**
	 * Prüft, one case for each: once it was sure that the copy is not
	 * connected any more, a copy that says nothing changes nothing of that,
	 * for the page «Staging» and for «AI Connection», also with a step an
	 * open page still sends: the card that leads back stays, and link and
	 * password of the sharing of before stay away.
	 * Sonst: a timeout brings back a password that opens nothing, and takes
	 * the way back to the copy away.
	 */
	#[DataProvider( 'saysNothing' )]
	public function testOnceItWasSureItStaysWhileTheCopySaysNothing( $status, $data, bool $give, int $public, $body ): void {
		$password = $this->shared();
		$shown    = AB_MCP_Sync_Pickup::copy_board()['board']['shown'];
		$this->parted( 'role' );
		self::click( 'Check again' );
		self::assertSame( 'role', AB_MCP_Sync_Pickup::lost() );
		$this->public = 0 === $public ? null : self::http( $public, $body );
		$this->copy_answers( $status, $data, $give );
		$ask = array(
			'the page «Staging»' => static fn() => AB_MCP_Sync_Pickup::ask_board()['code'],
			'«AI Connection»'    => static fn() => AB_MCP_Sync_Pickup::ask_status()['code'],
			'a step'             => static fn() => AB_MCP_Sync_Pickup::ask_board( 'private', $shown )['code'],
		);
		foreach ( $ask as $who => $question ) {
			self::assertSame( 'role', $question(), $who );
			self::assertSame( 'role', AB_MCP_Sync_Pickup::lost(), $who );
			$card = self::card();
			self::assertStringContainsString( self::LOST, self::text( $card ), $who );
			self::assertTrue( null === AB_MCP_Sync_Pickup::share_password() && ! str_contains( $card, $password ) && ! str_contains( $card, 'ab-share__link' ), $who );
		}
	}

	/** Every way the copy of the same pair is heard again: the code beside its last state then, whether the page «Staging» asks at once, and the question with its answer (answers()). */
	public static function heard(): array {
		return array(
			'its state'                       => array( '', false, 'copy', self::sent( '' ) ),
			'a refusal of its own'            => array( 'no_permit', false, 'copy', array( 'refused' => 'no_permit' ), 409 ),
			'the very key, though it is busy' => array( 'no_route', false, 'copy', self::no_route(), 404, 'same' ),
			'its answer to «AI Connection»'   => array( '', true, 'status', array( 'purpose' => 'status', 'connected' => true, 'writes' => false, 'last_used' => 0 ) ),
			'a refusal to the fetching'       => array( '', true, 'inventory', array( 'refused' => 'no_permit' ), 409 ),
			'a package it made'               => array( '', true, 'inventory', array( 'purpose' => 'inventory', 'package_id' => str_repeat( 'a', 32 ), 'manifest' => array(), 'fetch' => array(), 'cursor' => null ) ),
		);
	}

	/** One question of the live site, answered so by the copy. */
	private function answers( string $purpose, array $data, int $status, string $public ): void {
		if ( '' !== $public ) {
			$this->publicly( 200, $public );
		}
		$this->copy_answers( $status, $data, 404 !== $status );
		if ( 'copy' === $purpose ) {
			AB_MCP_Sync_Pickup::ask_board();
		} elseif ( 'status' === $purpose ) {
			self::assertSame( '', AB_MCP_Sync_Pickup::ask_status()['code'] );
		} else {
			self::assertSame( 200 === $status, is_array( ( new ReflectionMethod( AB_MCP_Sync_Pickup::class, 'order' ) )->invoke( null, $purpose, null, new \AB_MCP_Sync_Fetcher() ) ) );
		}
	}

	/**
	 * Prüft, one case for each: with the first word of the copy of the same
	 * pair the finding is gone, whoever asked; where that word brought no
	 * state for the page «Staging», the page asks at once.
	 * Sonst: a copy that is connected reads as gone, or «AI Connection» and
	 * «Staging» say two things of one copy.
	 */
	#[DataProvider( 'heard' )]
	public function testTheFirstWordOfTheCopyEndsIt( string $code, bool $due, string $purpose, array $data, int $status = 200, string $public = '' ): void {
		$this->wire();
		self::click( 'Check again' );
		$this->on( 'staging' );
		$rows = $GLOBALS['ab_test_options'];
		$this->parted( 'role' );
		self::click( 'Check again' );
		self::assertSame( 'role', AB_MCP_Sync_Pickup::lost() );
		$this->on( 'staging' );
		$GLOBALS['ab_test_options'] = $rows;
		$this->on( 'live' );
		$this->answers( $purpose, $data, $status, $public );
		self::assertSame( '', AB_MCP_Sync_Pickup::lost() );
		$row = AB_MCP_Sync_Pickup::copy_board();
		self::assertSame( $code, $row['code'] );
		self::assertNotNull( $row['board'] );
		self::assertSame( $due, self::due() );
		self::assertStringNotContainsString( self::LOST, self::text( self::card() ) );
	}

	/**
	 * Prüft: the question of «AI Connection» and the fetching, where the copy
	 * says that its key is another one, leave that for the page «Staging»
	 * too; while «Save and fetch» tries a new key, what is known of the old
	 * pair stays.
	 * Sonst: the sentence leads to a page that shows nothing of it.
	 */
	public function testWhateverFindsItLeavesItForThePageStaging(): void {
		$this->wire();
		AB_MCP_Sync_Pickup::ask_board();
		$this->renewed();
		self::assertSame( '', AB_MCP_Sync_Pickup::lost() );
		self::assertSame( 'key', AB_MCP_Sync_Pickup::ask_status()['code'] );
		self::assertSame( 'key', AB_MCP_Sync_Pickup::lost() );
		self::assertNotNull( AB_MCP_Sync_Pickup::copy_board()['board'], 'The last state stays beside it.' );

		$row = array_merge( AB_MCP_Sync_Pickup::copy_board(), array( 'code' => '' ) );
		foreach ( array( $row['pair'], str_repeat( 'c', 64 ) ) as $pair ) {
			update_option( AB_MCP_Sync_Pickup::OPTION_BOARD, array( 'pair' => $pair ) + $row, false );
			$order = ( new ReflectionMethod( AB_MCP_Sync_Pickup::class, 'order' ) )->invoke( null, 'inventory', null, new \AB_MCP_Sync_Fetcher() );
			self::assertSame( 'ab_mcp_sync_pickup_key', $order->get_error_code() );
			self::assertSame( self::RECONNECT, $order->get_error_message(), 'It leads to that card.' );
			self::assertSame( $pair === $row['pair'] ? 'key' : '', get_option( AB_MCP_Sync_Pickup::OPTION_BOARD )['code'] );
		}
	}

	/**
	 * Prüft: a pairing code whose key the copy has replaced since does not
	 * replace the pair that stands, and the answer says to copy the code
	 * again; it does not say that the copy is not connected any more, for
	 * the connection that stands is as it was. So does the answer to the very
	 * code this site had confirmed.
	 * Sonst: one answer says that the pair stays and that it is gone, and
	 * nothing of the code.
	 */
	public function testACodeThatIsOutOfDateSaysToCopyItAgain(): void {
		$this->on( 'staging' );
		$confirmed = AB_MCP_Sync_Key::pairing_code();
		self::assertIsArray( AB_MCP_Sync_Key::replace() );
		$old = AB_MCP_Sync_Key::pairing_code();
		self::assertIsArray( AB_MCP_Sync_Key::replace() );
		$this->wire();
		$active = AB_MCP_Sync_Anchor::active();
		$said   = \AB_MCP_Sync_Copy::save_code( $old, 3 );
		self::assertInstanceOf( WP_Error::class, $said );
		self::assertSame( 'ab_mcp_sync_pickup_key', $said->get_error_code() );
		self::assertStringStartsWith( 'Nothing was changed: this site stays paired with ' . self::COPY . '. The key of the staging site is not the one this site confirmed: copy the pairing code of the staging site again from its page AlphaBridge → Staging, paste it here on the page AlphaBridge → Staging and click Save and fetch. So the code of ' . self::COPY . ' did not replace that pair', $said->get_error_message() );
		self::assertStringNotContainsString( self::LOST, $said->get_error_message() );
		self::assertSame( $active, AB_MCP_Sync_Anchor::active() );
		$said = \AB_MCP_Sync_Copy::save_code( $confirmed, 3 );
		self::assertInstanceOf( WP_Error::class, $said );
		self::assertSame( 'This site is paired with the staging site ' . self::COPY . '. The key of the staging site is not the one this site confirmed: copy the pairing code of the staging site again from its page AlphaBridge → Staging, paste it here on the page AlphaBridge → Staging and click Save and fetch.', $said->get_error_message() );
		self::assertSame( $active, AB_MCP_Sync_Anchor::active() );
	}

	/**
	 * Prüft: a pairing code of a copy that has the address of no live site,
	 * so it takes no order: the answer says what is missing there, with the
	 * address of this site to enter, also where this site had no pair; a code
	 * that names the live site has the reason of the fetching as before.
	 * Sonst: the person reads that the copy is busy or out of date, and
	 * pastes the same code again and again.
	 */
	public function testACodeThatNamesNoLiveSiteSaysWhatIsMissingOnTheCopy(): void {
		$this->on( 'staging' );
		self::assertIsArray( AB_MCP_Staging::save( 'staging', '', null, 3, 'form' ) );
		self::assertIsArray( AB_MCP_Sync_Key::replace() );
		$code = AB_MCP_Sync_Key::pairing_code();
		self::assertArrayNotHasKey( 'live', AB_MCP_Sync_Key::read_code( $code ) );
		self::assertIsArray( AB_MCP_Staging::save( 'staging', 'https://www.example.com', null, 3, 'form' ) );
		$named = AB_MCP_Sync_Key::pairing_code();
		self::assertIsArray( AB_MCP_Staging::save( 'staging', '', null, 3, 'form' ) );
		$this->wire();
		$why  = 'The code names no live site. On the staging copy, on its page AlphaBridge → Staging, enter https://www.example.com as the address of the other site and click Save, then copy its new pairing code.';
		$said = \AB_MCP_Sync_Copy::save_code( $code, 3 );
		self::assertInstanceOf( WP_Error::class, $said );
		self::assertSame( 'Nothing was changed: this site stays paired with ' . self::COPY . '. ' . $why . ' So the code of ' . self::COPY . ' did not replace that pair: once that is fixed, paste the code again on the page AlphaBridge → Staging and click Save and fetch; Continue fetching would go on with the old pair.', $said->get_error_message() );
		$other = \AB_MCP_Sync_Copy::save_code( $named, 3 );
		self::assertSame( $said->get_error_code(), $other->get_error_code() );
		self::assertStringContainsString( AB_MCP_Sync_Pickup::said( 'not_confirmed' )->get_error_message(), $other->get_error_message() );
		self::assertStringNotContainsString( 'names no live site', $other->get_error_message() );
		self::assertNotInstanceOf( WP_Error::class, AB_MCP_Staging::remove_pair() );
		$said = \AB_MCP_Sync_Copy::save_code( $code, 3 );
		self::assertInstanceOf( WP_Error::class, $said );
		self::assertSame( 'This site is paired with the staging site ' . self::COPY . '. ' . $why, $said->get_error_message() );
	}

	/**
	 * Prüft: a pairing code that did not replace the pair leaves what is known
	 * of the copy of that pair as it was: the card that leads back stands at
	 * once, with its form for the next code, and asks no more often than
	 * before. A code that replaces the pair takes it away, with the password
	 * of the sharing of before.
	 * Sonst: the card for a copy that is connected stands there again after a
	 * code that failed, until the page asked and loads itself anew.
	 */
	public function testACodeThatFailsLeavesTheCardStanding(): void {
		$password = $this->shared();
		$this->renewed();
		$this->on( 'staging' );
		$old = AB_MCP_Sync_Key::pairing_code();
		self::assertIsArray( AB_MCP_Sync_Key::replace() );
		$new = AB_MCP_Sync_Key::read_code( AB_MCP_Sync_Key::pairing_code() );
		$this->on( 'live' );
		self::click( 'Check again' );
		$row = get_option( AB_MCP_Sync_Pickup::OPTION_BOARD );
		self::assertTrue( 'key' === AB_MCP_Sync_Pickup::lost() && '' !== $row['share_password'] );
		self::assertInstanceOf( WP_Error::class, \AB_MCP_Sync_Copy::save_code( $old, 3 ) );
		self::assertSame( 'key', AB_MCP_Sync_Pickup::lost() );
		self::assertTrue( $row === get_option( AB_MCP_Sync_Pickup::OPTION_BOARD ), 'Nothing of it changed.' );
		$card = self::card();
		self::assertStringContainsString( self::LOST, self::text( $card ) );
		self::assertFalse( str_contains( $card, $password ) || self::due() );
		self::assertSame( \AB_MCP_Sync_Copy::shown(), self::form( 'Save and fetch', $card )['shown'] );

		self::assertSame( array( 'written' => true ), \AB_MCP_Sync_Copy::couple_code( $new, 3 ) );
		self::assertFalse( get_option( AB_MCP_Sync_Pickup::OPTION_BOARD ) );
		self::assertStringContainsString( 'Not checked yet.', self::text( self::card() ) );
	}

	/* ------------------------------------ the password on the live site (R2) */

	/** What the row of the live site holds under share_password; '' for none. Never a password as it is (ended()). */
	private static function sealed(): string {
		return (string) ( get_option( AB_MCP_Sync_Pickup::OPTION_BOARD )['share_password'] ?? '' );
	}

	/** The copy is shared from the live site; the password. Never into an assertion. */
	private function shared(): string {
		$this->wire();
		$end = AB_MCP_Sync_Pickup::ask_board( 'share', AB_MCP_Sync_Pickup::ask_board()['found']['board']['shown'] );
		self::assertSame( array( 'done', '' ), self::ended( $end ) );
		self::assertTrue( '' !== $end['share_password'] );
		return $end['share_password'];
	}

	/** Change the kept state of the sharing. */
	private static function kept( array $board ): void {
		$row          = get_option( AB_MCP_Sync_Pickup::OPTION_BOARD );
		$row['board'] = array_merge( $row['board'], $board );
		update_option( AB_MCP_Sync_Pickup::OPTION_BOARD, $row, false );
	}

	/**
	 * Prüft: the live site keeps the password sealed with its own salts, in a
	 * field the redactor hides, and shows it again to who manages the site.
	 * Sonst: whoever reads the database of the live site opens the copy, or
	 * the person never sees the password again.
	 */
	public function testThePasswordIsKeptSealedOnTheLiveSite(): void {
		$password = $this->shared();
		self::assertStringStartsWith( Preview::SEAL, self::sealed() );
		self::assertFalse( str_contains( serialize( $GLOBALS['ab_test_options'] ), $password ), 'No row holds it as it is.' );
		self::assertTrue( \AB_MCP_Redactor::redacts_key( 'share_password' ) );
		self::assertTrue( $password === AB_MCP_Sync_Pickup::share_password() );

		$can                    = $GLOBALS['ab_test_can'];
		$GLOBALS['ab_test_can'] = static fn(): bool => false;
		self::assertNull( AB_MCP_Sync_Pickup::share_password(), 'Only for who manages the site.' );
		$GLOBALS['ab_test_can']  = $can;
		$GLOBALS['ab_test_salt'] = 'other-salt-';
		self::assertNull( AB_MCP_Sync_Pickup::share_password(), 'With other salts the seal does not open.' );
	}

	/**
	 * Prüft: the sealed password goes once the copy is private, whoever made
	 * it so, and with the end of the sharing, by the clock alone; a question
	 * that fails takes nothing away.
	 * Sonst: the live site keeps or shows a password that opens nothing.
	 */
	public function testTheKeptPasswordGoesWithTheSharing(): void {
		$password = $this->shared();
		$this->copy_answers( 500, 'broken' );
		self::assertSame( array( 'unclear', 'no_answer' ), self::ended( AB_MCP_Sync_Pickup::ask_board() ) );
		self::assertTrue( $password === AB_MCP_Sync_Pickup::share_password(), 'A question that fails says nothing about it.' );

		// Private on the copy itself; the live site learns it with its next question.
		$this->on( 'staging' );
		self::assertSame( '', Preview::make_private( 3, Preview::SOURCE_FORM )['error'] );
		$this->wire();
		self::assertSame( array( 'done', '' ), self::ended( AB_MCP_Sync_Pickup::ask_board() ) );
		self::assertTrue( '' === self::sealed() && null === AB_MCP_Sync_Pickup::share_password() );

		// The end came, and nobody asked since.
		$this->shared();
		$end = time() - 5;
		self::kept( array( 'until' => $end ) );
		self::assertNull( AB_MCP_Sync_Pickup::share_password() );
		$board = AB_MCP_Sync_Pickup::copy_board()['board'];
		self::assertSame( array( true, false, 0, $end ), array( $board['on'], $board['shared'], $board['until'], $board['ended'] ), 'Private, as the copy is.' );
		self::assertTrue( '' !== self::sealed() );
		AB_MCP_Sync_Pickup::settle_board();
		self::assertTrue( '' === self::sealed(), 'Gone from the table too.' );
		self::assertSame( $board, get_option( AB_MCP_Sync_Pickup::OPTION_BOARD )['board'] );

		// A sharing without an end (Pro on the copy) runs on.
		$password = $this->shared();
		self::kept( array( 'until' => 0, 'days' => 0 ) );
		AB_MCP_Sync_Pickup::settle_board();
		self::assertTrue( $password === AB_MCP_Sync_Pickup::share_password() );
	}

	/**
	 * Prüft: with the first password kept, the daily clean-up is planned that
	 * takes it away after the end of its sharing; without one nothing is.
	 * Sonst: on a site that never fetched anything the seal of a sharing that
	 * is over stays in the table until someone opens the page.
	 */
	public function testAKeptPasswordHasItsDailyCleanUp(): void {
		require_once __DIR__ . '/support/schedule-functions.php';
		$GLOBALS['ab_test_schedule'] = array();
		$this->wire();
		AB_MCP_Sync_Pickup::ask_board();
		self::assertSame( array(), $GLOBALS['ab_test_schedule'] );
		$this->shared();
		self::assertSame( array( \AB_MCP_Protected_Store::CRON => 'daily' ), $GLOBALS['ab_test_schedule'] );
	}

	/**
	 * Prüft: where the copy cannot give the password again, the live site goes
	 * on showing the one it has, as long as the copy names the same sharing;
	 * with another one it has none.
	 * Sonst: the password vanishes five minutes after the click, or the page
	 * shows one that no longer opens the copy.
	 */
	public function testTheKeptPasswordStaysWithTheVerySameSharing(): void {
		$password = $this->shared();
		$state    = static fn( string $shown ): array => self::sent( '', array( 'shared' => true, 'until' => time() + 900, 'shown' => $shown ) );
		$this->copy_answers( 200, $state( AB_MCP_Sync_Pickup::copy_board()['board']['shown'] ) );
		self::assertSame( array( 'done', '' ), self::ended( AB_MCP_Sync_Pickup::ask_board() ) );
		self::assertTrue( $password === AB_MCP_Sync_Pickup::share_password() );
		$this->copy_answers( 200, $state( str_repeat( 'c', 16 ) ) );
		self::assertSame( array( 'done', '' ), self::ended( AB_MCP_Sync_Pickup::ask_board() ) );
		self::assertTrue( AB_MCP_Sync_Pickup::copy_board()['board']['shared'] && null === AB_MCP_Sync_Pickup::share_password() && '' === self::sealed() );
	}

	/** Every way a question ends without a state of the copy, and the sentence that says why. */
	public static function noState(): array {
		$timeout = new WP_Error( 'http_request_failed', 'timeout' );
		$ends    = self::endsOfAClick();
		return array(
			'no answer in time'          => array( 'no_connection', self::SILENT, $timeout ),
			'the copy is not reached'    => array( 'no_connection', self::SILENT, $timeout, null, false ),
			'a broken answer'            => array( 'no_answer', self::UPDATE, 500, 'broken' ),
			'fetching switched off'      => array( 'no_permit', ...$ends['fetching switched off there'] ),
			'its account is gone'        => array( 'permit_account', ...$ends['its account is gone'] ),
			'another address'            => array( 'address', ...$ends['its table names another address'] ),
			'an older version'           => array( 'no_route', ...$ends['an older version'] ),
		);
	}

	/**
	 * Prüft, one case for each: after a step whose end is not known the live
	 * site goes on saying so until the copy gives its state, whatever the
	 * next question runs into, or a step the copy did not take; under it the
	 * card says why that brought none.
	 * Sonst: the page says only why the last question failed, and the person
	 * believes nothing happened though the copy is shared.
	 */
	#[DataProvider( 'noState' )]
	public function testAnUnclearEndStaysUnclearUntilTheCopyGivesItsState( string $code, string $why, $status, $data = null, bool $give = true ): void {
		$this->wire();
		self::click( 'Check again' );
		$this->copy_answers( new WP_Error( 'http_request_failed', 'timeout' ) );
		self::assertSame( array( self::UNCLEAR ), self::said( self::click( 'Share with a password' ) ) );
		$board = AB_MCP_Sync_Pickup::copy_board();
		self::assertSame( array( true, '', 0 ), array( $board['unclear'], $board['code'], $board['asked'] ) );
		// Where the copy had the sheet and gave no word, a second step would be unclear itself.
		$steps = ! $give || 409 === $status || 404 === $status ? array( 'Share with a password' ) : array();
		foreach ( array( 'Check again', ...$steps, 'Check again' ) as $button ) {
			$this->copy_answers( $status, $data, $give );
			self::assertSame( array( self::UNCLEAR, $why ), self::said( self::click( $button ) ), $button );
			$board = AB_MCP_Sync_Pickup::copy_board();
			self::assertSame( array( true, $code ), array( $board['unclear'], $board['code'] ) );
			self::assertEqualsWithDelta( time(), $board['asked'], 2, 'And it asks no more often than before.' );
		}
		$this->wire();
		self::assertSame( array(), self::said( self::click( 'Check again' ) ) );
		self::assertSame( array( false, '' ), array( AB_MCP_Sync_Pickup::copy_board()['unclear'], AB_MCP_Sync_Pickup::copy_board()['code'] ) );
	}

	/** Is a password, or a button that copies one, anywhere on this card? */
	private static function offers( string $card, string $password ): bool {
		return str_contains( $card, $password ) || self::xpath( $card )->query( '//input[contains(@class, "ab-share__password")] | //input[contains(@class, "ab-share__link")] | //button[contains(@class, "ab-copy")]' )->length > 0;
	}

	/** The two steps on a shared copy. */
	public static function onShared(): array {
		return array(
			'a new password' => array( 'New password' ),
			'private again'  => array( 'Make private again' ),
		);
	}

	/**
	 * Prüft, one case for each step on a shared copy: where its end is not
	 * known, the card shows neither link nor password and copies nothing,
	 * also after a question that failed; the seal stays, and with the state
	 * of the very same sharing the password is there again.
	 * Sonst: the person sends a password that may open nothing any more, or
	 * loses one that still opens the copy.
	 */
	#[DataProvider( 'onShared' )]
	public function testAPasswordThatMayBeOverIsNeitherShownNorCopied( string $button ): void {
		$password = $this->shared();
		$shown    = AB_MCP_Sync_Pickup::copy_board()['board']['shown'];
		self::assertTrue( self::offers( self::card(), $password ) );

		$this->copy_answers( new WP_Error( 'http_request_failed', 'timeout' ) );
		$card = self::click( $button );
		self::assertSame( array( self::UNCLEAR ), self::said( $card ) );
		self::assertFalse( self::offers( $card, $password ) );
		self::assertNull( AB_MCP_Sync_Pickup::share_password() );
		self::assertSame( array( 'New password', 'Make private again', 'Check again' ), self::buttons( $card ) );
		self::assertStringNotContainsString( 'this password', self::text( $card ) );
		$this->copy_answers( 409, array( 'refused' => 'no_permit' ) );
		self::assertFalse( self::offers( self::click( 'Check again' ), $password ), 'Nor after a question that brought no state.' );
		self::assertStringStartsWith( Preview::SEAL, self::sealed() );

		// The step never came through: the same sharing, by a copy that cannot give its password again.
		$this->copy_answers( 200, self::sent( '', array( 'shared' => true, 'until' => time() + 900, 'shown' => $shown ) ) );
		$card = self::click( 'Check again' );
		self::assertSame( array(), self::said( $card ) );
		self::assertTrue( self::offers( $card, $password ) && $password === AB_MCP_Sync_Pickup::share_password() );
	}

	/** What ends the pair on the live site, each by the hand of a person. */
	public static function ends(): array {
		return array(
			'the pair is removed'    => array( null ),
			'another copy is paired' => array( array( 'production', 'https://other.example.com' ) ),
			'the role is another'    => array( array( 'staging', self::COPY ) ),
			'a copy takes its role'  => array( array( 'staging', 'https://www2.example.com', AB_MCP_Staging::SOURCE_COPY ) ),
		);
	}

	/**
	 * Prüft, one case for each: with the pair goes what this site knew of the
	 * copy; the row of another pair is never read.
	 * Sonst: the page shows the sharing of a copy that is gone.
	 */
	#[DataProvider( 'ends' )]
	public function testWhatIsKnownOfTheCopyGoesWithThePair( ?array $saved ): void {
		$this->shared();
		$row = AB_MCP_Sync_Pickup::copy_board();
		self::assertTrue( $row === get_option( AB_MCP_Sync_Pickup::OPTION_BOARD ) );
		$other = array( 'pair' => str_repeat( 'c', 64 ) ) + $row;
		update_option( AB_MCP_Sync_Pickup::OPTION_BOARD, $other, false );
		self::assertNull( AB_MCP_Sync_Pickup::copy_board(), 'Of another pair.' );
		self::assertNull( AB_MCP_Sync_Pickup::share_password(), 'So is its password.' );
		AB_MCP_Sync_Pickup::settle_board();
		self::assertFalse( get_option( AB_MCP_Sync_Pickup::OPTION_BOARD ), 'And it goes with the next opening of the page.' );
		update_option( AB_MCP_Sync_Pickup::OPTION_BOARD, $row, false );
		self::assertNotInstanceOf( WP_Error::class, null === $saved ? AB_MCP_Staging::remove_pair() : AB_MCP_Staging::save( $saved[0], $saved[1], null, 3, $saved[2] ?? 'form' ) );
		self::assertFalse( get_option( AB_MCP_Sync_Pickup::OPTION_BOARD ) );
	}

	/* ------------------------------- the card on the live site (R2) */

	/** The card on the live site as the page draws it, after a form that came back with this notice; '' for none. */
	private static function card( string $said = '' ): string {
		return (string) ( new ReflectionMethod( AB_MCP_Admin::class, 'copy_share_html' ) )->invoke( new AB_MCP_Admin(), $said );
	}

	private static function xpath( string $html ): DOMXPath {
		$doc = new DOMDocument();
		$doc->loadHTML( '<!doctype html><meta charset="utf-8"><body>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		return new DOMXPath( $doc );
	}

	/** The text of a piece of HTML, its white space folded. */
	private static function text( string $html ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', self::xpath( str_replace( '<', ' <', $html ) )->document->textContent ) );
	}

	/** The buttons of the card, in their order. */
	private static function buttons( string $card ): array {
		return array_map( static fn( $b ): string => trim( $b->textContent ), iterator_to_array( self::xpath( $card )->query( '//button' ) ) );
	}

	/** The fields the button with this name of the card sends. */
	private static function form( string $button, ?string $card = null ): array {
		$x    = self::xpath( $card ?? self::card() );
		$form = $x->query( '//form[.//button[normalize-space(.)="' . $button . '"]]' );
		self::assertSame( 1, $form->length, 'One form with the button ' . $button );
		self::assertSame( array( 'post', admin_url( 'admin-post.php' ) ), array( $form->item( 0 )->getAttribute( 'method' ), $form->item( 0 )->getAttribute( 'action' ) ) );
		$out = array();
		foreach ( $x->query( './/input', $form->item( 0 ) ) as $in ) {
			$out[ $in->getAttribute( 'name' ) ] = $in->getAttribute( 'value' );
		}
		return $out;
	}

	/** Send a form of the card: how it ended, and what came with it. */
	private static function send( array $fields, string $method = 'POST' ): array {
		$_SERVER['REQUEST_METHOD'] = $method;
		$_POST                     = $fields;
		$_REQUEST                  = $fields;
		try {
			( new AB_MCP_Admin() )->handle_copy_board();
		} catch ( AbTestJsonExit $json ) {
			return array( 'json', $json->payload );
		} catch ( AbTestExit $exit ) {
			return array( $exit->kind, $exit->detail );
		} finally {
			$_POST    = array();
			$_REQUEST = array();
		}
		self::fail( 'The form ended without an answer.' );
	}

	/** Click a button of the card as it stands; the card the person then sees. */
	private static function click( string $button ): string {
		list( $kind, $to ) = self::send( self::form( $button ) );
		self::assertSame( 'redirect', $kind );
		return self::after( $to );
	}

	/** The card after this address. */
	private static function after( string $to ): string {
		self::assertSame( self::CARD, (string) preg_replace( '/&ab_notice=share_[a-z_]+/', '', $to ) );
		parse_str( (string) parse_url( $to, PHP_URL_QUERY ), $query );
		return self::card( substr( (string) ( $query['ab_notice'] ?? '' ), strlen( 'share_' ) ) );
	}

	/** What the card says beside the state: its lines in a frame, without the link under one. */
	private static function said( string $card ): array {
		return array_map( static fn( $p ): string => trim( $p->textContent ), iterator_to_array( self::xpath( $card )->query( '//div[contains(@class, "notice")]/p[not(a)]' ) ) );
	}

	/** Where the button under each sentence of the card leads that sends the person to a card of the copy, once for each. */
	private static function ways( string $card ): array {
		$out = array();
		foreach ( self::xpath( $card )->query( '//div[contains(@class, "notice")]/p/a[starts-with(normalize-space(.), "Open the copy")]' ) as $a ) {
			self::assertSame( '_blank', $a->getAttribute( 'target' ) );
			self::assertStringContainsString( 'noopener', $a->getAttribute( 'rel' ) );
			$out[] = $a->getAttribute( 'href' );
		}
		return $out;
	}

	/** The card of the copy with this id, at the address stored for the copy. */
	private static function on_the_copy( string $id ): string {
		return self::COPY . '/wp-admin/admin.php?page=alphabridge-staging#' . $id;
	}

	/** A button of the card does not wait for a lock that is held. */
	private static function impatient(): void {
		( new ReflectionProperty( AB_MCP_Admin::class, 'step_wait' ) )->setValue( null, 0 );
	}

	/**
	 * Prüft: the whole way on the live site: what the copy shows now, share
	 * it, link and password of the COPY to copy together, a new password,
	 * private again; each click goes to the copy, the live site itself is
	 * never shared or closed.
	 * Sonst: the person has to log in to the copy, sends the address of the
	 * live site, or locks its visitors out.
	 */
	public function testOnTheLiveSiteTheCardSharesTheCopyAndMakesItPrivate(): void {
		$this->wire();
		$card = self::card();
		self::assertSame( self::TITLE . ' ' . self::WHERE . ' Not checked yet. Check again More about this on the copy (opens in a new tab)', self::text( $card ) );
		$link = self::xpath( $card )->query( '//a[starts-with(normalize-space(.), "More about this on the copy")]' )->item( 0 );
		self::assertSame( array( self::COPY . '/wp-admin/admin.php?page=alphabridge-staging#ab-preview', '_blank', 'noopener' ), array( $link->getAttribute( 'href' ), $link->getAttribute( 'target' ), $link->getAttribute( 'rel' ) ) );

		$card = self::click( 'Check again' );
		self::assertStringStartsWith( self::TITLE . ' ' . self::WHERE . ' ' . self::PRIVATE . ' Share with a password The link works for 3 days. Then the copy is private again.', self::text( $card ) );
		self::assertSame( array( 'Share with a password', 'Check again' ), self::buttons( $card ) );
		self::assertStringContainsString( 'Checked ' . wp_date( 'Y-m-d H:i', AB_MCP_Sync_Pickup::copy_board()['at'] ), self::text( $card ) );
		self::assertSame( array(), self::said( $card ) );

		$card     = self::click( 'Share with a password' );
		$x        = self::xpath( $card );
		$password = $x->query( '//input[contains(@class, "ab-share__password")]' )->item( 0 )->getAttribute( 'value' );
		$until    = AB_MCP_Sync_Pickup::copy_board()['board']['until'];
		self::assertStringStartsWith( self::TITLE . ' ' . self::WHERE . ' Shared until ' . wp_date( 'j M, H:i', $until ) . ' Anyone with this link and this password can see the copy.', self::text( $card ) );
		self::assertSame( array( 'Copy link and password', 'New password', 'Make private again', 'Check again' ), self::buttons( $card ) );
		self::assertSame( self::COPY . '/', $x->query( '//input[contains(@class, "ab-share__link")]' )->item( 0 )->getAttribute( 'value' ) );
		self::assertTrue( self::COPY . "/\nPassword: " . $password === $x->query( '//button[contains(@class, "ab-copy")]' )->item( 0 )->getAttribute( 'data-copy' ) );
		self::assertEqualsWithDelta( $until - time(), (int) $x->query( '//button[contains(@class, "ab-copy")]' )->item( 0 )->getAttribute( 'data-left' ), 5 );
		self::assertFalse( str_contains( serialize( $GLOBALS['ab_test_options'] ), $password ) );
		self::assertStringNotContainsString( 'Good to know', self::text( $card ) );
		self::assertStringNotContainsString( 'Open the copy to everyone', self::text( $card ) );
		$this->on( 'staging' );
		self::assertTrue( self::opens( $password ), 'The password on the card opens the copy.' );
		$this->on( 'live' );

		$card = self::click( 'New password' );
		$new  = self::xpath( $card )->query( '//input[contains(@class, "ab-share__password")]' )->item( 0 )->getAttribute( 'value' );
		$this->on( 'staging' );
		self::assertTrue( self::opens( $new ) );
		self::assertFalse( self::opens( $password ), 'The one before is out.' );
		$this->on( 'live' );

		$card = self::click( 'Make private again' );
		self::assertStringContainsString( self::PRIVATE, self::text( $card ) );
		self::assertStringContainsString( ' Last shared until ' . wp_date( 'j M, H:i', AB_MCP_Sync_Pickup::copy_board()['board']['ended'] ) . '. ', self::text( $card ) );
		self::assertFalse( str_contains( $card, $new ) );
		self::assertFalse( array_key_exists( Preview::KEY, get_option( AB_MCP_Settings::OPT_OPTIONS ) ), 'Nothing was ever decided about the live site.' );
		$this->on( 'staging' );
		self::assertSame( array( true, false ), array( Preview::state()['on'], Preview::state()['shared'] ) );
	}

	/** Every end of a click, and what the card says then; a code of the copy, or what is so while it is asked. */
	public static function endsOfAClick(): array {
		$timeout = new WP_Error( 'http_request_failed', 'timeout' );
		$staging = self::COPY . '/wp-admin/admin.php?page=alphabridge-staging';
		return array(
			'the copy cannot be reached'       => array( self::NOTHING, $timeout, null, false ),
			'its server breaks before it asks' => array( self::NOTHING, 503, null, false ),
			'no answer after it had the sheet' => array( self::UNCLEAR, $timeout ),
			'a broken answer'                  => array( self::UNCLEAR, 500, 'broken' ),
			'a write that may stand there'     => array( self::UNCLEAR, 200, self::sent( 'share', array( 'code' => 'store' ) ) ),
			'someone decided since'            => array( self::STALE, 200, self::sent( 'share', array( 'code' => 'stale' ) ) ),
			'fetching switched off there'      => array( 'Fetching is switched off on the staging site: switch it on again on its page AlphaBridge → Staging (' . $staging . '), then try again.', 409, array( 'refused' => 'no_permit' ) ),
			'its account is gone'              => array( 'The administrator that fetching works with on the staging site is gone there or no administrator any more: on the staging site under AlphaBridge → Staging (' . $staging . '), switch fetching off and on again, then try again.', 409, array( 'refused' => 'permit_account' ) ),
			'its table names another address'  => array( self::ADDRESS, 409, array( 'refused' => 'address' ) ),
			'no staging copy any more'         => array( self::NOT_STAGING, 409, array( 'refused' => 'not_staging' ) ),
			'an older version'                 => array( self::UPDATE, 404, self::no_route() ),
			'one that never asked back'        => array( self::UPDATE, 404, self::no_route(), false ),
			'a fetch holds the lock'           => array( self::RUNNING, 'lock' ),
			'this site cannot store the order' => array( self::UNSAVED, 'order' ),
		);
	}

	/**
	 * Prüft, one case for each: every end of a click has its one sentence on
	 * the card, beside the last state; «Nothing was changed» stands only
	 * where that is proven.
	 * Sonst: the person clicks and sees nothing happen, or believes a copy
	 * that is shared is private.
	 */
	#[DataProvider( 'endsOfAClick' )]
	public function testEveryEndOfAClickHasItsSentence( string $sentence, $status, $data = null, bool $give = true ): void {
		self::impatient();
		$this->wire();
		self::click( 'Check again' );
		$form = self::form( 'Share with a password' );
		$lock = null;
		if ( 'lock' === $status ) {
			$lock = AB_MCP_Sync_Order::lock( AB_MCP_Sync_Pickup::OPTION_LOCK, 60 );
		} elseif ( 'order' === $status ) {
			$GLOBALS['wpdb']            = new \wpdb();
			$GLOBALS['wpdb']->refused[] = AB_MCP_Sync_Pickup::OPTION_ORDER;
		} else {
			$this->copy_answers( $status, $data, $give );
		}
		list( $kind, $to ) = self::send( $form );
		unset( $GLOBALS['wpdb'] );
		if ( null !== $lock ) {
			AB_MCP_Sync_Order::unlock( AB_MCP_Sync_Pickup::OPTION_LOCK, $lock );
		}
		self::assertSame( 'redirect', $kind );
		$card = self::after( $to );
		self::assertSame( array( $sentence ), self::said( $card ) );
		self::assertSame( self::ADDRESS === $sentence ? array( self::on_the_copy( 'ab-preview' ) ) : array(), self::ways( $card ), 'The way to the card it names.' );
		self::assertStringContainsString( self::PRIVATE, self::text( $card ), 'The state the copy gave last, with its time.' );
		self::assertStringContainsString( ' Checked ', self::text( $card ) );
	}

	/** What the copy says of its page cache with «Make private again»: not emptied, emptied, nothing (null); and whether the card names it. */
	public static function caches(): array {
		return array(
			'it cannot be emptied'       => array( false, true ),
			'it is emptied'              => array( true, false ),
			'an older copy says nothing' => array( null, false ),
		);
	}

	/**
	 * Prüft: where the copy is private and its page cache was not emptied, the
	 * card says so, once, as the answer to this very click: the browser does
	 * not take it away with a question of its own, the page loaded again says
	 * nothing, nor does it where the copy is shared again meanwhile; nothing of
	 * it is kept with the state.
	 * Sonst: the person believes strangers see nothing any more, or reads that
	 * the cache is full long after she emptied it.
	 */
	#[DataProvider( 'caches' )]
	public function testThatThePageCacheOfThePrivateCopyIsNotEmptiedIsSaidOnce( ?bool $works, bool $said ): void {
		$this->shared();
		$form = self::form( 'Make private again' );
		if ( null === $works ) {
			$this->copy_answers( 200, self::sent( 'private' ) );
		} else {
			self::cache( $works );
		}
		list( $kind, $to ) = self::send( $form );
		self::assertSame( 'redirect', $kind );
		self::assertFalse( self::due(), 'The answer to the click stays on the page.' );
		$card = self::after( $to );
		self::assertSame( $said ? array( self::CACHE ) : array(), self::said( $card ) );
		self::assertStringContainsString( self::PRIVATE, self::text( $card ) );
		self::assertSame( array(), self::said( self::after( $to ) ), 'The same address again.' );
		self::assertStringNotContainsString( 'cache', serialize( get_option( AB_MCP_Sync_Pickup::OPTION_BOARD ) ) );
		if ( $said ) {
			self::click( 'Share with a password' );
			self::send( self::form( 'Make private again' ) );
			self::assertStringContainsString( ' Shared until ', self::text( self::click( 'Share with a password' ) ) );
			self::assertSame( array(), self::said( self::card( 'cache' ) ), 'Shared: the copy is not private.' );
		}
	}

	/**
	 * Prüft: a click waits while the lock is held for a moment, as by the
	 * question the page asks in the background, and then goes through.
	 * Sonst: the first click after opening the page fails.
	 */
	public function testAClickWaitsForALockThatIsHeldForAMoment(): void {
		$this->wire();
		self::click( 'Check again' );
		$form = self::form( 'Share with a password' );
		self::assertIsString( AB_MCP_Sync_Order::lock( AB_MCP_Sync_Pickup::OPTION_LOCK, 1 ) );
		self::assertStringContainsString( ' Shared until ', self::text( self::after( self::send( $form )[1] ) ) );
	}

	/**
	 * Prüft: «Check again» that fails says why, never that nothing was
	 * changed, and leaves the last state with its time; a copy of an older
	 * version nobody could ask yet has a card with the way and no button that
	 * shares.
	 * Sonst: the person reads of a change nobody asked for, or clicks a
	 * button that cannot work.
	 */
	public function testAQuestionThatFailsSaysWhy(): void {
		$this->copy_answers( 404, self::no_route() );
		$card = self::click( 'Check again' );
		self::assertSame( array( self::UPDATE ), self::said( $card ) );
		self::assertSame( array( 'Check again' ), self::buttons( $card ) );
		self::assertSame( 0, self::xpath( $card )->query( '//div[contains(@class, "notice")]//a' )->length );
		self::assertStringNotContainsString( 'Checked', self::text( $card ) );

		$this->wire();
		self::click( 'Check again' );
		$this->copy_answers( new WP_Error( 'http_request_failed', 'timeout' ), null, false );
		$card = self::click( 'Check again' );
		self::assertSame( array( self::SILENT ), self::said( $card ) );
		$open = self::xpath( $card )->query( '//div[contains(@class, "notice")]//a' );
		self::assertSame( 1, $open->length, 'With the link to it.' );
		self::assertStringStartsWith( 'Open the copy', trim( $open->item( 0 )->textContent ) );
		self::assertSame( array( self::COPY . '/', '_blank', 'noopener noreferrer' ), array( $open->item( 0 )->getAttribute( 'href' ), $open->item( 0 )->getAttribute( 'target' ), $open->item( 0 )->getAttribute( 'rel' ) ) );
		self::assertStringContainsString( self::PRIVATE, self::text( $card ) );

		// This site cannot store what the copy said.
		$this->wire();
		add_filter( 'pre_update_option_' . AB_MCP_Sync_Pickup::OPTION_BOARD, static fn( $value, $old ) => $old, 10, 2 );
		self::assertSame( array( self::FAILED ), self::said( self::click( 'Check again' ) ) );
	}

	/** The question of the browser over the form «Check again»; what it answers. */
	private static function background( bool $due = true ): array {
		list( $kind, $answer ) = self::send( self::form( 'Check again' ) + array( 'reply' => 'json' ) + ( $due ? array( 'due' => '1' ) : array() ) );
		self::assertSame( 'json', $kind );
		self::assertSame( array( 'html', 'points', 'later', 'gone' ), array_keys( $answer ) );
		return $answer;
	}

	/** Is the card marked for the browser to ask? */
	private static function due(): bool {
		return self::xpath( self::card() )->query( '//section[@data-ab-share-due]' )->length > 0;
	}

	/**
	 * Prüft: drawing the card asks nothing; without a state, with one older
	 * than five minutes and after an unclear click it is marked, and the
	 * browser asks once and gets the card as it stands then; an older copy is
	 * asked by itself once an hour only.
	 * Sonst: the page waits for the copy, or shows an old state for good.
	 */
	public function testTheBrowserAsksWhereTheStateIsOldAndGetsTheCard(): void {
		$this->points_hold();
		$this->wire();
		$GLOBALS['ab_test_http'] = array();
		self::assertTrue( self::due(), 'No state yet.' );
		self::assertSame( array(), $GLOBALS['ab_test_http'], 'The page asks nothing.' );
		$answer = self::background();
		self::assertSame( array( false, false ), array( $answer['later'], $answer['gone'] ) );
		self::assertSame( self::card(), $answer['html'] );
		self::assertStringContainsString( self::PRIVATE, self::text( $answer['html'] ) );
		self::assertCount( 1, $GLOBALS['ab_test_http'] );
		self::assertFalse( self::due() );
		self::assertSame( self::card(), self::background()['html'], 'Another window asked already: the same card.' );
		self::assertCount( 1, $GLOBALS['ab_test_http'], 'Not asked again.' );

		// Someone shares it on the copy itself.
		$this->on( 'staging' );
		$password = Preview::share( 3, Preview::SOURCE_FORM )['password'];
		$this->on( 'live' );
		self::asked_ago( 299 );
		self::assertFalse( self::due() );
		self::asked_ago( 301 );
		self::assertTrue( self::due() );
		$html = self::background()['html'];
		self::assertStringContainsString( ' Shared until ', self::text( $html ) );
		self::assertTrue( str_contains( $html, $password ) );

		$this->copy_answers( new WP_Error( 'http_request_failed', 'timeout' ) );
		self::assertSame( array( self::UNCLEAR ), self::said( self::click( 'New password' ) ) );
		self::assertTrue( self::due(), 'After an unclear click at once.' );
		$this->wire();
		self::assertSame( array(), self::said( self::background()['html'] ) );

		$this->copy_answers( 404, self::no_route() );
		self::click( 'Check again' );
		self::asked_ago( 3500 );
		self::assertFalse( self::due() );
		self::asked_ago( 3601 );
		self::assertTrue( self::due() );
	}

	/**
	 * Prüft: while the lock is held the question in the background is only
	 * put off, with no word about it; «Check again» says that a fetch runs.
	 * Where the pair is gone meanwhile, or its key is no longer confirmed,
	 * both say that.
	 * Sonst: the page reports a fault that is none, or goes on showing the
	 * password of a copy this site has no more.
	 */
	public function testALockThatIsHeldPutsTheQuestionOff(): void {
		$this->wire();
		$lock = AB_MCP_Sync_Order::lock( AB_MCP_Sync_Pickup::OPTION_LOCK, 60 );
		self::assertSame( array( 'html' => '', 'points' => '', 'later' => true, 'gone' => false ), self::background() );
		$answer = self::background( false );
		self::assertFalse( $answer['later'] );
		self::assertSame( array( self::RUNNING ), self::said( $answer['html'] ) );
		AB_MCP_Sync_Order::unlock( AB_MCP_Sync_Pickup::OPTION_LOCK, $lock );

		$form = self::form( 'Check again' ) + array( 'reply' => 'json' );
		$gone = array( 'json', array( 'html' => '', 'points' => '', 'later' => false, 'gone' => true ) );
		$key  = get_option( AB_MCP_Sync_Anchor::OPTION );
		delete_option( AB_MCP_Sync_Anchor::OPTION );
		self::assertSame( $gone, self::send( $form + array( 'due' => '1' ) ), 'The key is not confirmed any more.' );
		update_option( AB_MCP_Sync_Anchor::OPTION, $key, false );
		self::assertNotInstanceOf( WP_Error::class, AB_MCP_Staging::remove_pair() );
		self::assertSame( $gone, self::send( $form + array( 'due' => '1' ) ), 'The pair is gone.' );
		self::assertSame( $gone, self::send( $form ) );
	}

	/**
	 * Prüft: where a step is missing on the copy itself, the card says so
	 * and leads there.
	 * Sonst: the person shares a copy whose lock has a gap she cannot see.
	 */
	public function testAStepThatIsMissingOnTheCopyIsSaid(): void {
		$this->copy_answers( 200, self::sent( '', array( 'step' => true ) ) );
		$card = self::click( 'Check again' );
		self::assertSame( array( self::STEP ), self::said( $card ) );
		self::assertSame( array( self::on_the_copy( 'ab-preview' ) ), self::ways( $card ) );
		$this->copy_answers( 409, array( 'refused' => 'address' ) );
		$card = self::click( 'Check again' );
		self::assertSame( array( self::ADDRESS, self::STEP ), self::said( $card ), 'Why there is no newer state, beside the last one.' );
		self::assertSame( array_fill( 0, 2, self::on_the_copy( 'ab-preview' ) ), self::ways( $card ), 'Each sentence its own.' );
	}

	/** Why a copy whose role stands does not confirm its address to its live site (notNow()). */
	public static function notItsAddress(): array {
		return array(
			'its own table names another site' => array( 'own' ),
			'its own table does not read'      => array( 'unread' ),
		);
	}

	/**
	 * Prüft, one case for each: where the live site is refused as the copy
	 * cannot confirm its address, the way the cards on the live site name
	 * holds: the card on the copy itself shares it and makes it private, and
	 * the one of its restore points sets and removes one.
	 * Sonst: the person is sent to a card that does not work either.
	 */
	#[DataProvider( 'notItsAddress' )]
	public function testWhereItsAddressIsNotConfirmedTheCopyIsSharedOnItsOwnCard( string $what ): void {
		$db = $this->points_hold( array( self::point( '1' ) ) );
		$this->on( 'staging' );
		self::bring( $what );
		self::assertSame( array( '', AB_MCP_Staging::ROLE_STAGING ), array( \AB_MCP_Sync_Copy::own(), AB_MCP_Staging::role() ) );
		$card  = static fn(): string => (string) ( new ReflectionMethod( AB_MCP_Admin::class, 'share_card_html' ) )->invoke( new AB_MCP_Admin() );
		$press = static function ( string $button ) use ( $card ): string {
			$_POST    = self::form( $button, $card() );
			$_REQUEST = $_POST;
			try {
				( new AB_MCP_Admin() )->handle_preview_protection();
			} catch ( AbTestExit $exit ) {
				self::assertSame( array( 'redirect', 'https://example.test/wp-admin/admin.php?page=alphabridge-staging#ab-preview' ), array( $exit->kind, $exit->detail ), $button );
			}
			return $card();
		};
		self::assertStringContainsString( self::PRIVATE, self::text( $card() ) );
		$html     = $press( 'Share with a password' );
		$password = self::xpath( $html )->query( '//input[contains(@class, "ab-share__password")]' )->item( 0 )->getAttribute( 'value' );
		self::assertTrue( self::opens( $password ) );
		self::assertStringContainsString( self::PRIVATE, self::text( $press( 'Make private again' ) ) );
		self::assertSame( array( true, false ), array( Preview::state()['on'], Preview::state()['shared'] ) );
		self::assertFalse( self::opens( $password ) );

		foreach ( array( 'save' => array( array(), 2 ), 'remove' => array( array( 'point' => '1', 'confirm' => '1' ), 1 ) ) as $do => list( $sent, $stand ) ) {
			$_SERVER['REQUEST_METHOD'] = 'POST';
			$_POST                     = array( '_wpnonce' => 'nonce-ab_mcp_restore_point_' . $do . ( 'remove' === $do ? '_1' : '' ) ) + $sent;
			$_REQUEST                  = $_POST;
			try {
				( new AB_MCP_Admin() )->{ 'handle_restore_point_' . $do }();
				self::fail( 'The form ended without an answer.' );
			} catch ( AbTestExit $exit ) {
				self::assertStringContainsString( 'ab_notice=rp_' . $do, $exit->detail );
			}
			self::assertCount( $stand, $db->state()['points'] );
		}
	}

	/**
	 * Prüft: where the live site cannot keep the password, the person gets it
	 * in the answer of the click, once, with the link of the copy.
	 * Sonst: the copy is shared with a password nobody ever sees.
	 */
	public function testAPasswordTheLiveSiteCannotKeepIsShownOnce(): void {
		$this->wire();
		self::click( 'Check again' );
		add_filter( 'pre_update_option_' . AB_MCP_Sync_Pickup::OPTION_BOARD, static fn( $value, $old ) => $old, 10, 2 );
		list( $kind, $page ) = self::send( self::form( 'Share with a password' ) );
		self::assertSame( 'die', $kind );
		self::assertGreaterThan( 0, $GLOBALS['ab_test_nocache'] ?? 0, 'No cache keeps it.' );
		$codes = self::xpath( $page )->query( '//code' );
		self::assertSame( self::COPY . '/', $codes->item( 0 )->textContent );
		$text = self::text( $page );
		self::assertTrue( str_contains( $text, 'Note this password down now — it is shown only once.' ) && str_contains( $text, 'Shared until ' ) );
		self::assertSame( self::CARD, self::xpath( $page )->query( '//a' )->item( 0 )->getAttribute( 'href' ) );
		$password = $codes->item( 1 )->textContent;
		$this->on( 'staging' );
		self::assertTrue( self::opens( $password ) );
	}

	/** The table of the live site refuses to write what it knows of the copy, or what $but lets through; the filter, to take it away again. */
	private static function refuses( ?callable $but = null ): callable {
		$filter = static fn( $value, $old ) => null !== $but && $but( $value ) ? $value : $old;
		add_filter( 'pre_update_option_' . AB_MCP_Sync_Pickup::OPTION_BOARD, $filter, 10, 2 );
		return $filter;
	}

	/**
	 * Prüft: a new password the live site cannot keep comes with the answer
	 * of the click, once, also where the one before is still kept there; the
	 * card shows that one no more, from the moment the step goes out.
	 * Sonst: the person copies the password of before, which opens nothing,
	 * and never sees the new one.
	 */
	public function testOfANewPasswordTheLiveSiteCannotKeepTheOldOneIsNeverShown(): void {
		$old    = $this->shared();
		$filter = self::refuses( static fn( $value ): bool => $value['unclear'] );
		$wire   = $GLOBALS['ab_test_http_answer'];
		$during = null;
		$GLOBALS['ab_test_http_answer'] = static function ( ...$call ) use ( $wire, $old, &$during ) {
			$during = self::offers( self::card(), $old );
			return $wire( ...$call );
		};
		list( $kind, $page ) = self::send( self::form( 'New password' ) );
		self::assertSame( 'die', $kind );
		$new = self::xpath( $page )->query( '//code' )->item( 1 )->textContent;
		self::assertTrue( $new !== $old );
		self::assertFalse( $during, 'Not while the copy is asked: this request may never come back.' );
		self::assertFalse( self::offers( self::card(), $old ) );
		$this->on( 'staging' );
		self::assertTrue( self::opens( $new ) && ! self::opens( $old ) );

		// The next question finds the state; the live site can keep it again.
		$this->on( 'live' );
		remove_filter( 'pre_update_option_' . AB_MCP_Sync_Pickup::OPTION_BOARD, $filter );
		self::assertTrue( self::offers( self::click( 'Check again' ), $new ) );
	}

	/**
	 * Prüft: where the live site cannot even note that a step goes out, a
	 * step that may end the password it shows does not go out, and the card
	 * says so; a state it cannot keep takes the password of before with it.
	 * Sonst: the card goes on showing a password that opens nothing.
	 */
	public function testAPasswordThatIsShownIsNeverChangedUnnoted(): void {
		$old = $this->shared();
		$this->on( 'staging' );
		$stands = self::stands();
		$this->on( 'live' );
		$filter                  = self::refuses();
		$GLOBALS['ab_test_http'] = array();
		foreach ( array( 'New password', 'Make private again' ) as $button ) {
			$card = self::click( $button );
			self::assertSame( array( self::UNSAVED ), self::said( $card ) );
			self::assertTrue( self::offers( $card, $old ), 'It still opens the copy.' );
		}
		self::assertSame( array(), $GLOBALS['ab_test_http'], 'Nothing went to the copy.' );
		$this->on( 'staging' );
		self::assertSame( $stands, self::stands() );

		// A new password by the hand of someone on the copy itself.
		self::assertSame( '', Preview::share( 3, Preview::SOURCE_FORM )['error'] );
		$this->on( 'live' );
		$card = self::click( 'Check again' );
		self::assertSame( array( self::FAILED ), self::said( $card ) );
		self::assertFalse( self::offers( $card, $old ) );

		// The sheet of the step could not be stored: the password stands as before.
		remove_filter( 'pre_update_option_' . AB_MCP_Sync_Pickup::OPTION_BOARD, $filter );
		$now  = $this->shared();
		$form = self::form( 'New password' );
		$GLOBALS['wpdb']            = new \wpdb();
		$GLOBALS['wpdb']->refused[] = AB_MCP_Sync_Pickup::OPTION_ORDER;
		$to                         = self::send( $form )[1];
		unset( $GLOBALS['wpdb'] );
		$card = self::after( $to );
		self::assertSame( array( self::UNSAVED ), self::said( $card ) );
		self::assertTrue( self::offers( $card, $now ) );
	}

	/**
	 * Prüft: where the copy says that the very same sharing goes on, and only
	 * the live site cannot store that it asked, the password kept stays, also
	 * of a copy that cannot give it again; with another sharing it goes, as
	 * with none.
	 * Sonst: the one place that still knows a password that opens the copy
	 * loses it.
	 */
	public function testAKeptPasswordStaysWhereOnlyTheTimeOfTheQuestionCannotBeStored(): void {
		foreach ( array( array( 'shown' => str_repeat( 'c', 16 ), 'shared' => true, 'until' => time() + 900 ), array( 'shared' => false ) ) as $other ) {
			$password = $this->shared();
			$same     = array( 'shown' => AB_MCP_Sync_Pickup::copy_board()['board']['shown'], 'shared' => true, 'until' => time() + 900 );
			$row      = get_option( AB_MCP_Sync_Pickup::OPTION_BOARD );
			$filter   = self::refuses();
			$this->copy_answers( 200, self::sent( '', $same ) );
			$card = self::click( 'Check again' );
			self::assertSame( array( self::FAILED ), self::said( $card ) );
			self::assertTrue( $row === get_option( AB_MCP_Sync_Pickup::OPTION_BOARD ) );
			self::assertTrue( self::offers( $card, $password ) );
			$this->copy_answers( 200, self::sent( '', $other + $same ) );
			self::assertFalse( self::offers( self::click( 'Check again' ), $password ) );
			self::assertFalse( get_option( AB_MCP_Sync_Pickup::OPTION_BOARD ) );
			remove_filter( 'pre_update_option_' . AB_MCP_Sync_Pickup::OPTION_BOARD, $filter );
		}
	}

	/**
	 * Prüft: a form of the card acts only with its nonce, with the right, by a
	 * POST, for a step of the list, and on a live site with its copy; the
	 * form of the card on a copy does nothing here.
	 * Sonst: a link in a mail shares the copy.
	 */
	public function testAFormOfTheCardNeedsItsNonceTheRightAndAPost(): void {
		$this->wire();
		self::click( 'Check again' );
		$form                    = self::form( 'Share with a password' );
		$GLOBALS['ab_test_http'] = array();
		$row                     = get_option( AB_MCP_Sync_Pickup::OPTION_BOARD );
		foreach ( array( array( '_wpnonce' => 'nonce-ab_mcp_preview_protection' ) + $form, array_diff_key( $form, array( '_wpnonce' => 1 ) ) ) as $unsigned ) {
			self::assertSame( 'die', self::send( $unsigned )[0], 'Another nonce, or none.' );
		}
		$can                    = $GLOBALS['ab_test_can'];
		$GLOBALS['ab_test_can'] = static fn(): bool => false;
		self::assertSame( array( 'die', 'Insufficient permissions.' ), self::send( $form ) );
		$GLOBALS['ab_test_can'] = $can;
		self::assertSame( array( 'redirect', self::CARD ), self::send( $form, 'GET' ) );
		foreach ( array( array( 'preview' => 'off' ), array( 'preview' => 'keep' ), array( 'shown' => 'made up' ) ) as $over ) {
			list( , $to ) = self::send( $over + $form );
			self::assertSame( array( self::STALE ), self::said( self::after( $to ) ) );
		}
		$on_copy = array( '_wpnonce' => 'nonce-ab_mcp_preview_protection' ) + $form;
		foreach ( array( 'share', 'private' ) as $choice ) {
			$_POST = $_REQUEST = array( 'preview' => $choice, 'shown' => '' ) + $on_copy;
			try {
				( new AB_MCP_Admin() )->handle_preview_protection();
			} catch ( AbTestExit $exit ) {
				self::assertStringContainsString( 'ab_notice=preview_not_staging', $exit->detail );
			}
		}
		self::assertFalse( Preview::state()['on'], 'The live site stays open.' );
		self::assertSame( array(), $GLOBALS['ab_test_http'], 'Nothing went to the copy.' );
		self::assertSame( $row, get_option( AB_MCP_Sync_Pickup::OPTION_BOARD ) );

		// The pair went meanwhile, in another window.
		self::assertNotInstanceOf( WP_Error::class, AB_MCP_Staging::remove_pair() );
		self::assertStringContainsString( 'ab_notice=preview_stale', self::send( $form )[1] );
		self::assertSame( array(), $GLOBALS['ab_test_http'] );
	}

	/**
	 * Prüft: the copy itself says what its live site does here, beside the
	 * one switch that holds all of it (the fetching, the steps).
	 * Sonst: the person on the copy does not know who shared it, nor how to
	 * stop it.
	 */
	public function testTheCopySaysWhatItsLiveSiteDoesHere(): void {
		$this->on( 'staging' );
		$text = static fn(): string => self::text( (string) ( new ReflectionMethod( AB_MCP_Admin::class, 'staging_pickup_html' ) )->invoke( new AB_MCP_Admin() ) );
		self::assertSame( 'The live site https://www.example.com fetches changes from here, shares this copy and uses its restore points. Switch fetching off if it should not. Switch fetching off', $text() );
		self::assertTrue( AB_MCP_Sync_Order::forbid( 3 ) );
		self::assertStringStartsWith( 'Fetching is switched off: the live site https://www.example.com fetches nothing from here.', $text() );
	}

	/* --------------------- the card «Restore points» on the live site (R3a) */

	/** The card on the live site as the page draws it, after a form that came back with this notice; '' for none. */
	private static function points_card( string $said = '' ): string {
		return (string) ( new ReflectionMethod( AB_MCP_Admin::class, 'copy_points_html' ) )->invoke( new AB_MCP_Admin(), $said );
	}

	/** Where a form of that card leads: the notice it comes back with, '' for none. */
	private static function lands( array $fields ): string {
		list( $kind, $to ) = self::send( $fields );
		self::assertSame( 'redirect', $kind );
		self::assertSame( self::POINTS, (string) preg_replace( '/&ab_notice=[a-z_]+/', '', $to ) );
		parse_str( (string) parse_url( $to, PHP_URL_QUERY ), $query );
		return (string) ( $query['ab_notice'] ?? '' );
	}

	/** Click a button of that card as it stands; the card the person then sees. */
	private static function press( string $button ): string {
		$notice = self::lands( self::form( $button, self::points_card() ) );
		return self::points_card( str_starts_with( $notice, 'points_' ) ? substr( $notice, strlen( 'points_' ) ) : '' );
	}

	/** What the form of ✕ of a point sends; with its «Yes» where $yes is set. */
	private static function cross( string $digit, bool $yes = true ): array {
		$x   = self::xpath( self::points_card() );
		$out = array();
		foreach ( $x->query( '//form[@id="ab-rp-remove-' . str_repeat( $digit, 16 ) . '"]//input' ) as $in ) {
			$out[ $in->getAttribute( 'name' ) ] = $in->getAttribute( 'value' );
		}
		self::assertNotSame( array(), $out );
		$sure = $x->query( '//button[@form="ab-rp-remove-' . str_repeat( $digit, 16 ) . '"]' );
		self::assertSame( array( 1, 'Yes, remove' ), array( $sure->length, trim( $sure->item( 0 )->textContent ) ) );
		return $yes ? $out + array( $sure->item( 0 )->getAttribute( 'name' ) => $sure->item( 0 )->getAttribute( 'value' ) ) : $out;
	}

	/** The text of the card without what stands only on the live site, or, on the copy, without «Back to» and its question. */
	private static function common( string $card ): string {
		$x = self::xpath( str_replace( '<', ' <', $card ) );
		foreach ( iterator_to_array( $x->query( '//*[contains(@class, "ab-share__where") or contains(@class, "ab-share__foot") or contains(@class, "ab-rp__back") or starts-with(@id, "ab-rp-ask-back-")]' ) ) as $el ) {
			$el->parentNode->removeChild( $el );
		}
		return trim( (string) preg_replace( '/\s+/u', ' ', $x->document->textContent ) );
	}

	/**
	 * Prüft: the whole way on the live site: which points the copy has, set
	 * one, remove one after the question, each on the copy; the answer of each
	 * click is the one of the card on the copy.
	 * Sonst: the person has to log in to the copy to keep a state, or a click
	 * removes a point without asking.
	 */
	public function testOnTheLiveSiteTheCardSetsAndRemovesRestorePointsOfTheCopy(): void {
		$db = $this->points_hold( array( self::point( '1', array( 'origin' => 'auto' ) ), self::point( '2' ) ) );
		$db->changed = array( 1 => 5 );
		$this->wire();
		$card = self::points_card();
		self::assertSame( 'Restore points ' . self::WHERE . ' Not checked yet. Check again More about this on the copy (opens in a new tab)', self::text( $card ) );
		$link = self::xpath( $card )->query( '//a' )->item( 0 );
		self::assertSame( array( self::COPY . '/wp-admin/admin.php?page=alphabridge-staging#ab-restore-points', '_blank', 'noopener' ), array( $link->getAttribute( 'href' ), $link->getAttribute( 'target' ), $link->getAttribute( 'rel' ) ) );

		$card = self::press( 'Check again' );
		$text = self::text( $card );
		self::assertStringStartsWith( 'Restore points ' . self::WHERE . ' 2 of 3 used. ' . self::LEAD_LIVE . ' ' . wp_date( 'j M Y, H:i', 1766002000 ), $text );
		self::assertStringContainsString( ' when the copy was made · 5 changes since then ', $text );
		$back = static fn( string $digit ): string => 'Back to ' . wp_date( 'j M Y, H:i', self::point( $digit )['time'] );
		self::assertSame( array( $back( '2' ), '✕', 'Yes, remove', $back( '1' ), '✕', 'Yes, remove', 'Save this state', 'Check again' ), self::buttons( $card ) );
		self::assertStringContainsString( ' Checked ' . wp_date( 'Y-m-d H:i', AB_MCP_Sync_Pickup::copy_board()['at'] ) . ' ', $text );
		self::assertSame( array(), self::said( $card ) );

		self::assertSame( 'rp_saved', self::lands( self::form( 'Save this state', self::points_card() ) ) );
		self::assertCount( 3, $db->state()['points'] );
		$card = self::points_card();
		self::assertStringContainsString( ' 3 of 3 used. ', self::text( $card ) );
		self::assertStringContainsString( ' All 3 restore points are used. Remove one with ✕ to save a new one. ', self::text( $card ) );
		self::assertTrue( self::xpath( $card )->query( '//button[normalize-space(.)="Save this state"]' )->item( 0 )->hasAttribute( 'disabled' ) );

		// ✕ alone, without JavaScript: the page asks, and nothing goes to the copy.
		$orders            = self::orders();
		list( $kind, $to ) = self::send( self::cross( '1', false ) );
		self::assertSame( array( 'redirect', str_replace( '#', '&ab_rp_remove=' . str_repeat( '1', 16 ) . '#', self::POINTS ) ), array( $kind, $to ) );
		self::assertSame( $orders, self::orders() );
		$asks = static fn(): array => array_map( static fn( $el ): string => $el->getAttribute( 'id' ), iterator_to_array( self::xpath( self::points_card() )->query( '//div[contains(@class, "ab-rp__ask")][not(@hidden)]' ) ) );
		self::assertSame( array(), $asks() );
		$_GET['ab_rp_remove'] = str_repeat( '1', 16 );
		self::assertSame( array( 'ab-rp-ask-remove-' . str_repeat( '1', 16 ) ), $asks() );
		$_GET = array();

		self::assertSame( 'rp_removed', self::lands( self::cross( '1' ) ) );
		self::assertSame( array( 'hand', 'hand' ), array_column( $db->state()['points'], 'origin' ), 'Only the first one is gone.' );
		self::assertStringContainsString( ' 2 of 3 used. ', self::text( self::points_card() ) );
		foreach ( array( Points::OPTION, Points::MARK, Points::DB_OPTION ) as $option ) {
			self::assertArrayNotHasKey( $option, $GLOBALS['ab_test_options'], 'Nothing on the live site.' );
		}
	}

	/**
	 * Prüft, one case for each state of the points: the card on the live site
	 * says in the same words what the card on the copy says, the question of
	 * «Back to» aside, which it asks the copy for, and with its own line about
	 * going back, as this site is not the copy.
	 * Sonst: the two pages say different things of the same points, or the
	 * person believes her live site goes back.
	 */
	#[DataProvider( 'pointStates' )]
	public function testTheCardOnTheLiveSiteSaysWhatTheOneOnTheCopySays( array $points, array $stored, array $database ): void {
		$db = $this->points_hold( $points, $stored );
		foreach ( $database as $field => $value ) {
			$db->$field = $value;
		}
		ini_set( 'error_log', '/dev/null' );
		$this->wire();
		$live = self::press( 'Check again' );
		$this->on( 'staging' );
		$copy = (string) ( new ReflectionMethod( AB_MCP_Admin::class, 'restore_points_card_html' ) )->invoke( new AB_MCP_Admin() );
		self::assertSame( array( 0, substr_count( $copy, self::LEAD ) ), array( substr_count( $live, self::LEAD ), substr_count( $live, self::LEAD_LIVE ) ) );
		self::assertSame( str_replace( self::LEAD, self::LEAD_LIVE, self::common( $copy ) ), self::common( $live ) );
		self::assertStringNotContainsString( 'ab_mcp_restore_point_', $live, 'No form of the card on the copy.' );
		$closed = static fn( string $card ): array => array_map( static fn( $b ): bool => $b->hasAttribute( 'disabled' ), iterator_to_array( self::xpath( $card )->query( '//form[not(contains(@class, "ab-share__again"))]//button' ) ) );
		self::assertSame( $closed( $copy ), $closed( $live ), 'The same buttons, and the same ones closed.' );
	}

	/** Every end of a click on the card, and its one sentence: null where the list or the card in its place says it. */
	public static function endsOfAPoint(): array {
		$ends = self::endsOfAClick();
		$sent = static fn( string $code ): array => array( 200, self::sent( 'point_save', array( 'code' => $code, 'points' => self::points_list( array( 'points' => array( self::point( '1' ) ) ) ) ) ) );
		$out  = array(
			'someone set or removed one since' => array( self::STALE, ...$sent( 'stale' ) ),
			'an AI writes there'               => array( self::BUSY, ...$sent( 'busy' ) ),
			'they do not read or write there'  => array( self::UNREAD, ...$sent( 'unread' ) ),
			'all are used'                     => array( null, ...$sent( 'full' ) ),
			'they do not hold there any more'  => array( null, ...$sent( 'unavailable' ) ),
			'a word it does not know'          => array( self::UNCLEAR, ...$sent( 'store' ) ),
			'no staging copy any more'         => array( self::NO_COPY, 409, array( 'refused' => 'not_staging' ) ),
			'its table names another address'  => array( self::AT_POINTS, 409, array( 'refused' => 'address' ) ),
		);
		foreach ( array( 'the copy cannot be reached', 'its server breaks before it asks', 'no answer after it had the sheet', 'a broken answer', 'fetching switched off there', 'its account is gone', 'an older version', 'one that never asked back', 'a fetch holds the lock', 'this site cannot store the order' ) as $case ) {
			$out[ $case ] = $ends[ $case ];
		}
		return $out;
	}

	/**
	 * Prüft, one case for each: every end of a click on the card has its one
	 * sentence there, beside the last list; «Nothing was changed» stands only
	 * where that is proven.
	 * Sonst: the person believes the state is kept, and lets the AI go on.
	 */
	#[DataProvider( 'endsOfAPoint' )]
	public function testEveryEndOfAClickOnThePointsHasItsSentence( ?string $sentence, $status, $data = null, bool $give = true ): void {
		self::impatient();
		$this->points_hold( array( self::point( '1' ) ) );
		$this->wire();
		self::press( 'Check again' );
		$lock = null;
		if ( 'lock' === $status ) {
			$lock = AB_MCP_Sync_Order::lock( AB_MCP_Sync_Pickup::OPTION_LOCK, 60 );
		} elseif ( 'order' === $status ) {
			$GLOBALS['wpdb']            = new \wpdb();
			$GLOBALS['wpdb']->refused[] = AB_MCP_Sync_Pickup::OPTION_ORDER;
		} else {
			$this->copy_answers( $status, $data, $give );
		}
		$notice = self::lands( self::form( 'Save this state', self::points_card() ) );
		unset( $GLOBALS['wpdb'] );
		if ( null !== $lock ) {
			AB_MCP_Sync_Order::unlock( AB_MCP_Sync_Pickup::OPTION_LOCK, $lock );
		}
		self::assertStringStartsNotWith( 'rp_', $notice, 'Not as done.' );
		$card = self::points_card( str_starts_with( $notice, 'points_' ) ? substr( $notice, strlen( 'points_' ) ) : '' );
		self::assertSame( null === $sentence ? array() : array( $sentence ), self::said( $card ) );
		self::assertSame( self::AT_POINTS === $sentence ? array( self::on_the_copy( 'ab-restore-points' ) ) : array(), self::ways( $card ), 'The way to the card it names.' );
		self::assertStringContainsString( ' 1 of 3 used. ', self::text( $card ) );
		self::assertStringContainsString( ' Checked ', self::text( $card ) );
	}

	/**
	 * Prüft: where a point was set and this site could not store the answer,
	 * the card says that it shows the last list, not that nothing happened;
	 * where the end is not known, that stays through questions that fail, and
	 * the other card goes on with its link and password.
	 * Sonst: the person sets the point again, or thinks her sharing is over.
	 */
	public function testAPointThatWasSetButNotSeenHereIsNeverDenied(): void {
		$db       = $this->points_hold( array( self::point( '1' ) ) );
		$password = $this->shared();
		$form     = self::form( 'Save this state', self::points_card() );
		add_filter( 'pre_update_option_' . AB_MCP_Sync_Pickup::OPTION_BOARD, static fn( $value, $old ) => $old, 10, 2 );
		self::assertSame( 'points_failed', self::lands( $form ) );
		self::assertSame( array( self::FAILED ), self::said( self::points_card( 'failed' ) ) );
		self::assertCount( 2, $db->state()['points'] );
		unset( $GLOBALS['ab_test_filters'][ 'pre_update_option_' . AB_MCP_Sync_Pickup::OPTION_BOARD ] );

		$timeout = new WP_Error( 'http_request_failed', 'timeout' );
		$this->copy_answers( $timeout );
		self::assertSame( array( self::UNCLEAR ), self::said( self::press( 'Save this state' ) ) );
		self::assertSame( array(), self::said( self::card() ), 'The other card says nothing of it.' );
		self::assertTrue( self::offers( self::card(), $password ) );
		$this->copy_answers( $timeout, null, false );
		self::assertSame( array( self::UNCLEAR, self::SILENT ), self::said( self::press( 'Check again' ) ) );
		$this->wire();
		$card = self::press( 'Check again' );
		self::assertSame( array(), self::said( $card ) );
		self::assertStringContainsString( ' 2 of 3 used. ', self::text( $card ) );
	}

	/**
	 * Prüft: a copy of an older version sends no points: the card says to
	 * update it and has no button for them, also where it knows no question
	 * at all; its sharing works from here as before. A copy that has none, as
	 * a network has no card either, gets none here.
	 * Sonst: the person clicks a button that cannot work, or can no longer
	 * share the copy.
	 */
	public function testAnOlderCopyIsToBeUpdatedForItsPoints(): void {
		$this->copy_answers( 404, self::no_route() );
		$card = self::press( 'Check again' );
		self::assertSame( array( self::UPDATE ), self::said( $card ) );
		self::assertSame( array( 'Check again' ), self::buttons( $card ) );
		$this->copy_answers( 200, self::sent( '' ) );
		$card = self::press( 'Check again' );
		self::assertSame( array( self::UPDATE ), self::said( $card ) );
		self::assertSame( array( 'Check again' ), self::buttons( $card ) );
		self::assertStringNotContainsString( 'Not checked yet', self::text( $card ) );
		self::assertSame( array(), self::said( self::card() ) );
		self::assertSame( array( 'Share with a password', 'Check again' ), self::buttons( self::card() ) );
		$this->copy_answers( 200, self::sent( '', array( 'points' => self::points_list( array( 'why' => 'network', 'shown' => '' ) ) ) ) );
		AB_MCP_Sync_Pickup::ask_board();
		self::assertSame( '', self::points_card() );
	}

	/**
	 * Prüft: a point whose time is over is not on the card, whenever the list
	 * was asked for; where a sentence of the card says to reload the page, the
	 * page loaded again asks the copy at once, else once in five minutes; the
	 * page a click leads to asks nothing.
	 * Sonst: the card offers a point that is long gone, reloading shows the
	 * same sentence over and over, or the answer to a click is gone before it
	 * is read.
	 */
	public function testTheListOnTheLiveSiteKeepsToTheClock(): void {
		$db = $this->points_hold( array( self::point( '1' ), self::point( '2' ) ) );
		$this->wire();
		AB_MCP_Sync_Pickup::ask_board();
		$row = get_option( AB_MCP_Sync_Pickup::OPTION_BOARD );
		$row['board']['points']['points'][1]['expires'] = time() - 1;
		update_option( AB_MCP_Sync_Pickup::OPTION_BOARD, $row, false );
		self::assertStringContainsString( ' 1 of 3 used. ', self::text( self::points_card() ) );
		self::assertStringNotContainsString( str_repeat( '1', 16 ), self::points_card() );
		self::assertFalse( self::due() );

		ini_set( 'error_log', '/dev/null' );
		foreach ( array( 'busy' => true, 'bytes' => null, 'problems' => array( 'missing' ), 'engines' => array( 'wp_posts' => 'MyISAM' ), 'version' => '5.0', 'unreadable' => true ) as $field => $value ) {
			$db          = $this->points_hold( array( self::point( '1' ) ), 'busy' === $field ? array( 'first' => 'of before' ) : array() );
			$db->$field = $value;
			AB_MCP_Sync_Pickup::ask_board();
			self::assertStringContainsStringIgnoringCase( 'reload', self::text( self::points_card() ), $field );
			self::assertFalse( self::due(), $field );
			self::asked_ago( 11 );
			self::assertTrue( self::due(), $field );
		}
	}

	/**
	 * Prüft: one question of the browser brings both cards; «Check again» of
	 * the card «Restore points» says there what it ran into, and the other
	 * card what holds for both; without a copy both go.
	 * Sonst: one card shows the state of before, or the person clicks and
	 * sees nothing.
	 */
	public function testOneQuestionBringsBothCards(): void {
		$this->points_hold( array( self::point( '1' ) ) );
		$this->wire();
		$GLOBALS['ab_test_http'] = array();
		$answer                  = self::background();
		self::assertCount( 1, $GLOBALS['ab_test_http'] );
		self::assertSame( array( self::card(), self::points_card() ), array( $answer['html'], $answer['points'] ) );
		self::assertStringContainsString( ' 1 of 3 used. ', self::text( $answer['points'] ) );

		$form   = self::form( 'Check again', self::points_card() ) + array( 'reply' => 'json' );
		$lock   = AB_MCP_Sync_Order::lock( AB_MCP_Sync_Pickup::OPTION_LOCK, 60 );
		$answer = self::send( $form )[1];
		self::assertSame( array( array(), array( self::RUNNING ) ), array( self::said( $answer['html'] ), self::said( $answer['points'] ) ) );
		AB_MCP_Sync_Order::unlock( AB_MCP_Sync_Pickup::OPTION_LOCK, $lock );
		$this->copy_answers( 409, array( 'refused' => 'no_permit' ) );
		$answer = self::send( $form )[1];
		self::assertSame( self::said( $answer['html'] ), self::said( $answer['points'] ) );
		self::assertCount( 1, self::said( $answer['points'] ) );
		self::assertSame( array(), self::said( self::points_card() ), 'Opened anew the other card says it for both.' );

		// It had the sheet and was silent then: of a question that is no more than any other fault.
		$this->copy_answers( new WP_Error( 'http_request_failed', 'timeout' ) );
		$answer = self::send( $form )[1];
		self::assertSame( array( array( self::SILENT ), array( self::SILENT ) ), array( self::said( $answer['html'] ), self::said( $answer['points'] ) ) );
		self::assertSame( array( self::SILENT ), self::said( self::press( 'Check again' ) ), 'Without JavaScript as well.' );
		self::assertSame( array( self::UNCLEAR ), self::said( self::press( 'Save this state' ) ), 'A step says that its end is not known.' );
	}

	/**
	 * Prüft: a form of the card acts only with its nonce, the right and a
	 * POST, and only as a step of the list; what is made up says that the
	 * page was out of date, and nothing goes to the copy.
	 * Sonst: a link in a mail removes a restore point.
	 */
	public function testAFormOfThePointsNeedsItsNonceTheRightAndAPost(): void {
		$db = $this->points_hold( array( self::point( '1' ) ) );
		$this->wire();
		self::press( 'Check again' );
		$form = self::cross( '1' );
		$row  = $db->row;
		$GLOBALS['ab_test_http'] = array();
		self::assertSame( 'die', self::send( array( '_wpnonce' => 'nonce-ab_mcp_restore_point_remove_1' ) + $form )[0] );
		$can                    = $GLOBALS['ab_test_can'];
		$GLOBALS['ab_test_can'] = static fn(): bool => false;
		self::assertSame( array( 'die', 'Insufficient permissions.' ), self::send( $form ) );
		$GLOBALS['ab_test_can'] = $can;
		self::assertSame( 'redirect', self::send( $form, 'GET' )[0] );
		foreach ( array( array( 'preview' => 'point_go' ), array( 'point' => '1' ), array( 'shown' => '' ), array( 'preview' => 'point_back', 'point' => '1' ) ) as $over ) {
			self::assertSame( 'points_stale', self::lands( $over + $form ) );
		}
		self::assertSame( array( array(), $row ), array( $GLOBALS['ab_test_http'], $db->row ) );
	}

	/* ------------------- «Back to» a restore point from the live site (R3b) */

	const RUN       = '“Put this state live” is still open on this site. Finish or cancel it first, then try again. Nothing was changed on the copy.';
	const UNSAID    = 'Your staging copy has not confirmed your last step on its restore points yet. Nothing was changed on your live site. Wait a minute, then click “Put this state live” again.';
	const GOES_BACK = 'Your staging copy is going back to a restore point right now. Nothing was changed on your live site. Wait a minute, then click “Put this state live” again.';

	/** Two points on the copy; since the first one two pages changed, one was made, and one changed past WordPress. */
	private function points_changed( array $over = array() ): AbTestRestoreCalls {
		$db        = $this->points_hold( array( self::point( '1' ), self::point( '2' ) ), $over );
		$db->marks = array( 1 => array( array( 'kind' => 'post', 'object_id' => '5', 'sha' => 'a' ), array( 'kind' => 'post', 'object_id' => '6', 'sha' => 'b' ) ) );
		$db->made  = array( self::made( 9 ) );
		$db->since = array( array( 'ID' => 12 ) );
		return $db;
	}

	/** A page made on the copy after the point. */
	private static function made( int $id ): array {
		return array(
			'ID'          => $id,
			'post_type'   => 'page',
			'post_status' => 'publish',
		);
	}

	/** What the copy answers to one step of «Back to» the first point: its code, and the question it gives, null for none. */
	private function on_back( string $do, string $shown ): array {
		$answer = $this->order( array( self::step( $do, $shown . ':' . str_repeat( '1', 16 ) ) ) );
		self::assertNotNull( $answer );
		$data = $answer->get_data();
		self::assertSame( array( 200, $do ), array( $answer->get_status(), $data['did'] ) );
		return array( $data['code'], $data['ask'] ?? null );
	}

	/**
	 * Prüft: the question before «Back to» has the numbers and the trash of
	 * this very moment, and nothing changes on the copy for it, nor is a call
	 * of the AI held up; the same state gives the same question.
	 * Sonst: the person confirms numbers from the last time she looked.
	 */
	public function testTheCopyGivesTheQuestionBeforeGoingBackAsItIsNow(): void {
		$db   = $this->points_changed();
		$list = $this->order( array() )->get_data()['points']['shown'];
		$row  = $db->row;
		$db->locks = array();
		list( $code, $ask ) = $this->on_back( 'point_ask', $list );
		$shown = $ask['shown'];
		unset( $ask['shown'] );
		self::assertSame( array( '', array( 'id' => str_repeat( '1', 16 ), 'written' => 2, 'trash' => 1, 'kept' => 1, 'bin' => true ) ), array( $code, $ask ) );
		self::assertMatchesRegularExpression( '/^[0-9a-f]{16}\z/', $shown );
		self::assertSame( $shown, $this->on_back( 'point_ask', $list )[1]['shown'] );
		$db->trash = false;
		$ask       = $this->on_back( 'point_ask', $list )[1];
		self::assertSame( array( 2, 0, 2, false ), array( $ask['written'], $ask['trash'], $ask['kept'], $ask['bin'] ), 'Without a trash what was made since stays.' );
		self::assertSame( array( $row, 0, array() ), array( $db->row, $db->began, $db->locks ) );
	}

	/** What happens on the copy between the question and its «Yes». */
	public static function since(): array {
		return array(
			'one more page was made'            => array( 'made' ),
			'one more page was changed'         => array( 'changed' ),
			'one more stays'                    => array( 'stays' ),
			'its trash was turned off'          => array( 'trash' ),
			'a point was set'                   => array( 'point' ),
			'it went back, and the work is new' => array( 'back' ),
			'a point was set and removed'       => array( 'gone' ),
		);
	}

	/** One case of since() on the copy. */
	private static function happens( string $what, AbTestRestoreCalls $db ): void {
		$state = $db->state();
		switch ( $what ) {
			case 'made':
				$db->made[] = self::made( 10 );
				break;
			case 'changed':
				$db->marks[1][] = array( 'kind' => 'post', 'object_id' => '7', 'sha' => 'c' );
				break;
			case 'stays':
				$db->since[] = array( 'ID' => 13 );
				break;
			case 'trash':
				$db->trash = false;
				break;
			case 'point':
				$state['points'][] = array( 'number' => 3, 'id' => str_repeat( '3', 16 ) ) + end( $state['points'] );
				$state['next']     = 3;
				break;
			case 'gone':
				$state['next'] = 3;
				break;
			case 'back':
				$state['result'] = array( 'run' => 'r2', 'point' => 1, 'time' => 1766001000, 'user' => 3, 'at' => 1766003000, 'written' => 2, 'trash' => 1, 'kept' => 1 );
				break;
		}
		$db->row = serialize( $state );
	}

	/**
	 * Prüft, one case for each: «Yes, go back» holds only for the very
	 * question it answers: where one thing it said is another by now, or the
	 * copy went back in the meantime, nothing changes on the copy, and the
	 * answer carries the question as it is now.
	 * Sonst: a second window takes work back the person never saw.
	 */
	#[DataProvider( 'since' )]
	public function testAYesForAnotherQuestionTakesNothingBack( string $what ): void {
		$db   = $this->points_changed();
		$list = $this->order( array() )->get_data()['points']['shown'];
		$ask  = $this->on_back( 'point_ask', $list )[1];
		self::happens( $what, $db );
		$row  = $db->row;
		list( $code, $now ) = $this->on_back( 'point_back', $ask['shown'] );
		self::assertSame( array( 'stale', 0, $row, 0 ), array( $code, $db->began, $db->row, $db->held ) );
		self::assertNotSame( $ask['shown'], $now['shown'] );
		self::assertSame( $now, $this->on_back( 'point_ask', $this->order( array() )->get_data()['points']['shown'] )[1], 'The question as it is now.' );
		self::assertSame( 'not_finished', $this->on_back( 'point_back', $now['shown'] )[0] );
		self::assertSame( array( 1, 0 ), array( $db->began, $db->held ), 'With that one it begins.' );
	}

	/**
	 * Prüft: each word restore points have for why going back changed nothing
	 * comes to the live site as a word of its list; the one that it is not
	 * known does not, so the live site says that.
	 * Sonst: the person reads «Nothing was changed» though the copy went back.
	 */
	public function testEveryReasonNotToGoBackHasItsWord(): void {
		$word = static function ( string $why ): string {
			$said = ( new ReflectionMethod( Points::class, 'refusal' ) )->invoke( null, array( 'why' => $why, 'table' => 't', 'engine' => 'e', 'at' => 1766001000, 'count' => 3 ) );
			return Board::BACK_SAID[ $said->get_error_code() ] ?? 'store';
		};
		$words = array( 'role' => 'role', 'stale' => 'stale', 'unread' => 'unread', 'busy' => 'busy', 'engine' => 'unavailable', 'incomplete' => 'stale', 'image' => 'image', 'time' => 'too_big', 'database' => 'not_finished', 'unclear' => 'store' );
		self::assertSame( $words, array_combine( array_keys( $words ), array_map( $word, array_keys( $words ) ) ) );
		self::assertSame( array(), array_diff( $words, Board::POINT_CODES, array( 'role', 'stale', 'store' ) ) );
	}

	/** The question of a copy that answers over copy_answers(). */
	private static function question( array $over = array() ): array {
		return $over + array( 'id' => str_repeat( '1', 16 ), 'written' => 2, 'trash' => 1, 'kept' => 0, 'bin' => true, 'shown' => str_repeat( 'd', 16 ) );
	}

	/** An answer of the copy to a step of «Back to», with this code, question and list. */
	private static function went( string $do, string $code, ?array $ask, array $list = array() ): array {
		return self::sent( $do, array( 'code' => $code, 'points' => self::points_list( $list + array( 'points' => array( self::point( '1' ) ) ) ) ) + ( null === $ask ? array() : array( 'ask' => $ask ) ) );
	}

	/**
	 * Prüft: before «Back to» goes out, the live site has noted that its end
	 * is not known, also for a request that never comes back; where it cannot
	 * note that, nothing goes out. An answer that does not come leaves it so,
	 * the page asks at once, and then says what the copy came to. The question
	 * before it changes nothing, so its end is never unknown.
	 * Sonst: a request that broke off leaves no trace: the person clicks
	 * again, or puts live what goes back at that moment.
	 */
	public function testThatTheEndOfGoingBackIsNotKnownIsNotedBeforeItGoesOut(): void {
		$this->points_hold( array( self::point( '1' ) ) );
		$this->wire();
		$found = AB_MCP_Sync_Pickup::ask_board()['found'];
		$ref   = str_repeat( 'd', 16 ) . ':' . str_repeat( '1', 16 );
		$flags = static fn(): array => array( AB_MCP_Sync_Pickup::copy_board()['points_unclear'], AB_MCP_Sync_Pickup::board_due( AB_MCP_Sync_Pickup::copy_board() ) );
		$out   = null;
		$notes = static function () use ( &$out, $flags ): void {
			$out = $flags();
		};
		$timeout = new WP_Error( 'http_request_failed', 'timeout' );

		$this->copy_answers( $timeout, null, true, $notes );
		self::assertSame( 'unclear', self::ended( AB_MCP_Sync_Pickup::ask_board( 'point_ask', $ref ) )[0] );
		self::assertSame( array( array( false, false ), array( false, false ) ), array( $out, $flags() ), 'The question alone.' );

		$this->copy_answers( $timeout, null, true, $notes );
		self::assertSame( 'unclear', self::ended( AB_MCP_Sync_Pickup::ask_board( 'point_back', $ref ) )[0] );
		self::assertSame( array( array( true, true ), array( true, true ) ), array( $out, $flags() ) );

		$this->copy_answers( 200, self::went( '', '', null, array( 'back' => 'going', 'back_time' => 1766001000 ) ) );
		self::assertSame( 'done', self::ended( AB_MCP_Sync_Pickup::ask_board( '', '', null, true ) )[0] );
		self::assertSame( array( false, false ), $flags(), 'It said so just now.' );
		self::asked_ago( AB_MCP_Sync_Pickup::BOARD_READ + 1 );
		self::assertSame( array( false, true ), $flags(), 'While the copy goes back, the page asks for the end of it.' );
		$mark = 'data-ab-rp-going="' . self::UNCLEAR . '"';
		self::assertSame( array( 1, array() ), array( substr_count( self::points_card(), $mark ), self::said( self::points_card() ) ) );
		// The copy is not heard again: no going back takes longer than this.
		$this->copy_answers( $timeout, null, false );
		AB_MCP_Sync_Pickup::ask_board();
		update_option( AB_MCP_Sync_Pickup::OPTION_BOARD, array_merge( get_option( AB_MCP_Sync_Pickup::OPTION_BOARD ), array( 'at' => time() - Points::BACK_SECONDS ) ), false );
		self::assertTrue( $flags()[0] );
		$card = self::points_card();
		self::assertSame( array( 0, array( self::UNCLEAR ) ), array( substr_count( $card, $mark ), self::said( $card ) ), 'The card does not say for ever that the copy goes back.' );
		// What came of the one before stands not beside it.
		$this->copy_answers( 200, self::went( '', '', null, array( 'back' => 'done', 'back_time' => 1766001000 ) ) );
		AB_MCP_Sync_Pickup::ask_board();
		self::assertStringContainsString( ' Done: the copy is back at ', self::text( self::points_card() ) );
		$this->copy_answers( $timeout, null, true );
		AB_MCP_Sync_Pickup::ask_board( 'point_back', $ref );
		$card = self::points_card();
		self::assertSame( array( array( self::UNCLEAR ), false, 1 ), array( self::said( $card ), str_contains( self::text( $card ), 'Done: ' ), substr_count( $card, ' data-ab-rp-going=""' ) ) );
		// It is asked for also after a question without an answer, but never at once.
		$this->copy_answers( $timeout, null, false );
		AB_MCP_Sync_Pickup::ask_board();
		self::assertSame( array( true, false ), $flags() );
		self::asked_ago( AB_MCP_Sync_Pickup::BOARD_READ + 1 );
		self::assertSame( array( true, true ), $flags() );
		self::assertStringNotContainsString( 'Going back to ', self::text( $card ) );
		$this->copy_answers( 200, self::went( '', '', null, array( 'back' => 'done', 'back_time' => 1766001000, 'written' => 2 ) ) );
		AB_MCP_Sync_Pickup::ask_board();
		self::asked_ago( AB_MCP_Sync_Pickup::BOARD_READ + 1 );
		self::assertSame( array( array( false, false ), 'done' ), array( $flags(), AB_MCP_Sync_Pickup::copy_board()['board']['points']['back'] ) );

		$this->copy_answers( $timeout, null, false );
		self::assertSame( 'nothing', self::ended( AB_MCP_Sync_Pickup::ask_board( 'point_back', $ref ) )[0] );
		self::assertFalse( $flags()[0], 'It never went out.' );

		$GLOBALS['ab_test_http'] = array();
		add_filter( 'pre_update_option_' . AB_MCP_Sync_Pickup::OPTION_BOARD, static fn( $value, $old ) => $old, 10, 2 );
		self::assertSame( array( 'nothing', 'failed' ), self::ended( AB_MCP_Sync_Pickup::ask_board( 'point_back', $ref ) ) );
		unset( $GLOBALS['ab_test_filters'][ 'pre_update_option_' . AB_MCP_Sync_Pickup::OPTION_BOARD ] );
		delete_option( AB_MCP_Sync_Pickup::OPTION_BOARD );
		self::assertSame( array( 'nothing', 'stale' ), self::ended( AB_MCP_Sync_Pickup::ask_board( 'point_back', $ref ) ), 'No page here showed its question.' );
		self::assertSame( array(), $GLOBALS['ab_test_http'] );
		self::assertNotNull( $found );
	}

	/** A click of «Put this state live» as it stands on the live site (moved: seconds from the moment the case begins), and whether it holds «Back to» up. */
	public static function clicksHere(): array {
		$click = static fn( array $over ): array => $over + array( 'id' => 'c0ffee00c0ffee03', 'user' => 3, 'phase' => 'take', 'moved' => 0, 'count' => array( 'n' => 3, 'm' => 0 ), 'rounds' => array() );
		return array(
			'it fetches for its question' => array( $click( array( 'phase' => 'check' ) ), true ),
			'its question waits'          => array( $click( array( 'phase' => 'confirm' ) ), true ),
			'it takes over'               => array( $click( array() ), true ),
			'one of another person'       => array( $click( array( 'user' => 8 ) ), true ),
			'it stopped'                  => array( $click( array( 'stop' => true ) ), false ),
			'it rests'                    => array( $click( array( 'moved' => -2 * DAY_IN_SECONDS ) ), false ),
			'it is done'                  => array( $click( array( 'phase' => 'done' ) ), false ),
			'its Undo goes on'            => array( $click( array( 'phase' => 'undone' ) ), false ),
		);
	}

	/**
	 * Prüft, one case for each: while a click goes on here or waits for its
	 * answer, neither the question of «Back to» nor itself goes to the copy,
	 * and the card says what to finish first; a click that is over holds
	 * nothing up, and none holds a new point up.
	 * Sonst: the copy changes under the takeover; or a click of last week
	 * closes the way back for ever.
	 */
	#[DataProvider( 'clicksHere' )]
	public function testWhileAClickGoesOnTheCopyDoesNotGoBack( array $click, bool $holds ): void {
		$click['moved'] += time();
		self::impatient();
		$db = $this->points_changed();
		$this->wire();
		$card  = self::press( 'Check again' );
		$asks  = self::form( 'Back to ' . wp_date( 'j M Y, H:i', self::point( '1' )['time'] ), $card );
		update_option( 'ab_mcp_put_live', array( $click ), false );
		$orders = self::orders();
		$to     = self::send( $asks )[1];
		self::assertSame( $holds ? str_replace( '#', '&ab_notice=points_run#', self::POINTS ) : str_replace( '#', '&ab_rp_back=' . str_repeat( '1', 16 ) . '#', self::POINTS ), $to );
		$end = AB_MCP_Sync_Pickup::ask_board( 'point_back', str_repeat( 'd', 16 ) . ':' . str_repeat( '1', 16 ) );
		self::assertSame( $holds ? array( 'nothing', 'run' ) : array( 'code', 'stale' ), self::ended( $end ) );
		self::assertSame( array( $holds ? 0 : 2, 0 ), array( self::orders() - $orders, $db->began ) );
		self::assertSame( array( self::RUN ), self::said( self::points_card( 'run' ) ) );
		self::assertSame( 'rp_saved', self::lands( self::form( 'Save this state', self::points_card() ) ) );
	}

	/**
	 * Prüft: «Put this state live» does not begin, and one that stopped does
	 * not go on, while the copy goes back, or while it is not known whether
	 * it does and the copy gives no word; it asks the copy each time, never
	 * what was kept. Once the copy says that it is over, the click goes on. A
	 * click that goes on asks nothing.
	 * Sonst: the click takes over a copy that changes under it; or a word
	 * from an hour ago keeps it closed.
	 */
	public function testWhileTheCopyGoesBackNoClickBegins(): void {
		$stopped = array( 'id' => 'c0ffee00c0ffee04', 'user' => 3, 'phase' => 'take', 'stop' => true, 'held' => 'x', 'moved' => time() - 60, 'count' => array( 'n' => 3, 'm' => 0 ), 'rounds' => array() );
		$going   = self::went( '', '', null, array( 'back' => 'going', 'back_time' => 1766001000 ) );
		$over    = self::went( '', '', null, array( 'back' => 'done', 'back_time' => 1766001000 ) );
		$ref     = str_repeat( 'd', 16 ) . ':' . str_repeat( '1', 16 );
		$timeout = new WP_Error( 'http_request_failed', 'timeout' );
		$this->points_hold( array( self::point( '1' ) ) );
		$this->wire();
		foreach ( array( array(), array( $stopped ) ) as $clicks ) {
			$this->copy_answers( 200, $over );
			AB_MCP_Sync_Pickup::ask_board();
			$this->copy_answers( $timeout );
			AB_MCP_Sync_Pickup::ask_board( 'point_back', $ref );
			update_option( 'ab_mcp_put_live', $clicks, false );
			foreach ( array( array( array( $timeout ), self::UNSAID ), array( array( 200, $going ), self::GOES_BACK ), array( array( 200, $going ), self::GOES_BACK ) ) as list( $answer, $sentence ) ) {
				$this->copy_answers( ...$answer );
				$orders = self::orders();
				self::put_live();
				self::assertSame( $sentence, \AB_MCP_Transfer::take_outcome()['text'] );
				self::assertSame( array( 1, $clicks ), array( self::orders() - $orders, get_option( 'ab_mcp_put_live' ) ), 'The copy was asked once, and the click stands as before.' );
			}
			$this->copy_answers( 200, $over );
			$orders = self::orders();
			self::put_live();
			self::assertSame( 2, self::orders() - $orders, 'After its word the fetching begins.' );
			\AB_MCP_Transfer::take_outcome();
		}
		$this->copy_answers( 200, $going );
		AB_MCP_Sync_Pickup::ask_board();
		update_option( 'ab_mcp_put_live', array( array( 'id' => 'c0ffee00c0ffee05', 'phase' => 'confirm', 'stop' => false, 'moved' => time() ) + $stopped ), false );
		$orders = self::orders();
		self::put_live();
		self::assertSame( 0, self::orders() - $orders );
	}

	/** The card after «Back to» the first point, which asks about it now. */
	private static function asks( string $said = '' ): string {
		$_GET['ab_rp_back'] = str_repeat( '1', 16 );
		$card               = self::points_card( $said );
		$_GET               = array();
		return $card;
	}

	/** What «Yes, go back» of the question sends, the field of the question with it. */
	private static function yes( string $card ): array {
		$x   = self::xpath( $card );
		$yes = $x->query( '//button[normalize-space(.)="Yes, go back"]' );
		self::assertSame( 1, $yes->length );
		$out = array( $yes->item( 0 )->getAttribute( 'name' ) => $yes->item( 0 )->getAttribute( 'value' ) );
		foreach ( $x->query( '//form[@id="' . $yes->item( 0 )->getAttribute( 'form' ) . '"]//input' ) as $in ) {
			$out[ $in->getAttribute( 'name' ) ] = $in->getAttribute( 'value' );
		}
		return $out;
	}

	/**
	 * Prüft: «Back to» on the live site asks the copy, and the page shows the
	 * very question of the card on the copy, but for «the copy» in place of
	 * «this copy»; only its «Yes» goes back. Where the copy changed since, the
	 * page says so and asks again with the new numbers. The question stands
	 * for this person, this point and this copy alone.
	 * Sonst: the copy goes back without a question, or with other numbers
	 * than the ones she read.
	 */
	public function testOnTheLiveSiteTheCardAsksAndTheCopyGoesBack(): void {
		$db        = $this->points_changed();
		$db->trash = false;
		$this->wire();
		$card = self::press( 'Check again' );
		$back = self::form( 'Back to ' . wp_date( 'j M Y, H:i', self::point( '1' )['time'] ), $card );
		$url  = str_replace( '#', '&ab_rp_back=' . str_repeat( '1', 16 ) . '#', self::POINTS );
		self::assertSame( array( 'redirect', $url ), self::send( $back ) );

		$ask  = static fn( string $html ): string => trim( (string) preg_replace( '/\s+/u', ' ', self::xpath( str_replace( '<', ' <', $html ) )->query( '//div[starts-with(@id, "ab-rp-ask-back-")][not(@hidden)]' )->item( 0 )?->textContent ?? '' ) );
		$live = $ask( self::asks() );
		$this->on( 'staging' );
		$_GET['ab_rp_back'] = '1';
		$copy               = $ask( (string) ( new ReflectionMethod( AB_MCP_Admin::class, 'restore_points_card_html' ) )->invoke( new AB_MCP_Admin() ) );
		$_GET               = array();
		$this->on( 'live' );
		self::assertStringContainsString( ' 2 changes made on the copy after ', $copy );
		self::assertSame( 2, substr_count( $copy, ' turned off on this copy' ) );
		self::assertSame( str_replace( ' turned off on this copy', ' turned off on the copy', $copy ), $live );
		self::assertSame( '', $ask( self::points_card() ), 'Only where the page asks.' );

		$yes    = self::yes( self::asks() );
		$orders = self::orders();
		self::assertSame( array( 'redirect', $url ), self::send( array_diff_key( $yes, array( 'confirm' => 1 ) ) ) );
		self::assertSame( array( 0, 0 ), array( self::orders() - $orders, $db->began ), 'Nothing without the field of the question.' );

		$db->made[] = self::made( 10 );
		$db->trash  = true;
		self::assertSame( array( 'redirect', str_replace( '&ab_rp_back', '&ab_notice=points_stale&ab_rp_back', $url ) ), self::send( $yes ) );
		$card = self::asks( 'stale' );
		self::assertSame( array( self::STALE ), self::said( $card ) );
		self::assertStringContainsString( ' 4 changes made on the copy after ', $ask( $card ) );
		self::assertSame( 0, $db->began );

		self::assertSame( 'points_not_finished', self::lands( self::yes( $card ) ) );
		self::assertSame( 1, $db->began, 'With «Yes» it begins.' );
		self::assertSame( array( 'Going back did not work. Nothing was changed. Try again under AlphaBridge → Staging.' ), self::said( self::points_card( 'not_finished' ) ) );

		self::send( $back );
		self::assertNotSame( '', $ask( self::asks() ) );
		$GLOBALS['ab_test_current_user'] = 4;
		self::assertSame( '', $ask( self::asks() ), 'Another person has no question.' );
		$GLOBALS['ab_test_current_user'] = 3;
		$this->copy_answers( 200, self::went( 'point_back', '', null, array( 'back' => 'done', 'back_time' => 1766001000, 'written' => 2, 'trash' => 2 ) ) );
		self::assertSame( '', self::lands( self::yes( self::asks() ) ) );
		$card = self::asks();
		self::assertSame( array( '', array() ), array( $ask( $card ), self::said( $card ) ) );
		self::assertStringContainsString( ' Done: the copy is back at ' . wp_date( 'j M Y, H:i', 1766001000 ) . '. Put back: 2. Moved to the trash: 2. ', self::text( $card ) );
	}

	/** Every end of «Yes, go back», and its one sentence: null where the list says it. */
	public static function endsOfBack(): array {
		$ends = self::endsOfAPoint();
		$sent = static fn( string $code ): array => array( 200, self::went( 'point_back', $code, 'busy' === $code ? null : self::question() ) );
		$out  = array(
			'an AI writes there'           => array( self::BUSY, ...$sent( 'busy' ) ),
			'they do not read there'       => array( self::UNREAD, ...$sent( 'unread' ) ),
			'a part cannot be put back'    => array( 'Going back did not work: part of this restore point cannot be put back. Nothing was changed. Remove the point with ✕ under AlphaBridge → Staging.', ...$sent( 'image' ) ),
			'it is too much for one go'    => array( 'Going back did not work: it covers 3 changes, more than this server can manage in one go. Nothing was changed. Use your host\'s staging function to make a new staging copy of your live site, and work on that one.', ...$sent( 'too_big' ) ),
			'it did not get to its end'    => array( 'Going back did not work. Nothing was changed. Try again under AlphaBridge → Staging.', ...$sent( 'not_finished' ) ),
			'it is not known there either' => array( self::UNCLEAR, ...$sent( 'store' ) ),
			'it asks for another step'     => array( self::UNCLEAR, 200, self::went( 'point_ask', '', self::question() ) ),
		);
		foreach ( array( 'the copy cannot be reached', 'its server breaks before it asks', 'no answer after it had the sheet', 'a broken answer', 'fetching switched off there', 'its account is gone', 'no staging copy any more', 'a fetch holds the lock', 'this site cannot store the order' ) as $case ) {
			$out[ $case ] = $ends[ $case ];
		}
		return $out;
	}

	/**
	 * Prüft, one case for each: every end of «Yes, go back» has its one
	 * sentence on the card of the live site, and is never said to be done.
	 * Sonst: the person works on in a copy she takes for the one of before.
	 */
	#[DataProvider( 'endsOfBack' )]
	public function testEveryEndOfGoingBackHasItsSentence( string $sentence, $status, $data = null, bool $give = true ): void {
		self::impatient();
		$this->points_changed();
		$this->wire();
		self::send( self::form( 'Back to ' . wp_date( 'j M Y, H:i', self::point( '1' )['time'] ), self::press( 'Check again' ) ) );
		$yes  = self::yes( self::asks() );
		$lock = null;
		if ( 'lock' === $status ) {
			$lock = AB_MCP_Sync_Order::lock( AB_MCP_Sync_Pickup::OPTION_LOCK, 60 );
		} elseif ( 'order' === $status ) {
			$GLOBALS['wpdb']            = new \wpdb();
			$GLOBALS['wpdb']->refused[] = AB_MCP_Sync_Pickup::OPTION_ORDER;
		} else {
			$this->copy_answers( $status, $data, $give );
		}
		$notice = self::lands( $yes );
		unset( $GLOBALS['wpdb'] );
		if ( null !== $lock ) {
			AB_MCP_Sync_Order::unlock( AB_MCP_Sync_Pickup::OPTION_LOCK, $lock );
		}
		$card = self::points_card( str_starts_with( $notice, 'points_' ) ? substr( $notice, strlen( 'points_' ) ) : '' );
		self::assertSame( array( $sentence ), self::said( $card ) );
		self::assertStringNotContainsString( 'Done: ', self::text( $card ) );
	}

	/* ------------------- the card where the copy is not connected (K1) */

	/** A copy that is not connected any more, by the hand of a person there: with a new key, or made again from the live site. */
	private function parted( string $how ): void {
		if ( 'key' === $how ) {
			$this->renewed();
		} else {
			$this->cloned();
			$this->on( 'live' );
		}
	}

	public static function parts(): array {
		return array(
			'its key was renewed'                 => array( 'key', 'ab-staging-trust' ),
			'it was made again from the live site' => array( 'role', 'ab-staging' ),
		);
	}

	/**
	 * Prüft, one case for each: the card says that the copy is not connected
	 * any more, leads with one link to the very place on the copy, and has the
	 * field for its code; where the role is missing there, the address of the
	 * live site to copy. Nothing of the sharing of before is left, no link and
	 * no password, also with a step whose end is not known; the link changes
	 * nothing.
	 * Sonst: the person reads how to update a copy that is up to date, or
	 * sends a password for a copy nobody can reach from here.
	 */
	#[DataProvider( 'parts' )]
	public function testWhereTheCopyIsNotConnectedTheCardLeadsBack( string $how, string $anchor ): void {
		$password = $this->shared();
		self::assertTrue( self::offers( self::card(), $password ) );
		$this->parted( $how );
		$stands = $GLOBALS['ab_test_options'][ AB_MCP_Settings::OPT_OPTIONS ];
		$cards  = array(
			'asked'   => self::click( 'Check again' ),
			'clicked' => self::after( self::send( array( 'preview' => 'private', 'shown' => str_repeat( 'b', 16 ), '_wpnonce' => 'nonce-ab_mcp_copy_board' ) )[1] ),
		);
		self::assertSame( $how, AB_MCP_Sync_Pickup::lost() );
		self::assertSame( '', self::points_card(), 'No restore points of a copy nobody can reach.' );
		$at_points = array( 'preview' => 'point_save', 'shown' => str_repeat( 'b', 16 ), '_wpnonce' => 'nonce-ab_mcp_copy_board' );
		self::assertSame( self::CARD, self::send( $at_points )[1], 'A click on them from before lands at the card that leads back.' );
		foreach ( $cards as $when => $card ) {
			$x = self::xpath( $card );
			self::assertSame( array(), self::said( $card ), $when . ': the card says it itself.' );
			self::assertSame( self::LOST, trim( $x->query( '//section[@id="ab-copy-share"][@data-ab-lost]//h2' )->item( 0 )->textContent ) );
			self::assertStringContainsString( self::LOST_WHY . ' Reconnect', self::text( $card ) );
			self::assertStringContainsString( self::LOST_WAY[ $how ], self::text( $card ) );
			$links = $x->query( '//a' );
			self::assertSame( 1, $links->length );
			self::assertStringStartsWith( 'Reconnect', trim( $links->item( 0 )->textContent ) );
			self::assertSame( array( self::COPY . '/wp-admin/admin.php?page=alphabridge-staging#' . $anchor, '_blank', 'noopener' ), array( $links->item( 0 )->getAttribute( 'href' ), $links->item( 0 )->getAttribute( 'target' ), $links->item( 0 )->getAttribute( 'rel' ) ) );
			self::assertSame( 'role' === $how ? array( 'https://www.example.com' ) : array(), array_map( static fn( $b ): string => $b->getAttribute( 'data-copy' ), iterator_to_array( $x->query( '//button[contains(@class, "ab-copy")]' ) ) ), 'The address of the live site alone.' );
			self::assertSame( array( ...( 'role' === $how ? array( 'Copy' ) : array() ), 'Save and fetch', 'Check again' ), self::buttons( $card ) );
			self::assertSame( array( 'ab_mcp_staging_code', \AB_MCP_Sync_Copy::shown() ), array_values( array_intersect_key( self::form( 'Save and fetch', $card ), array( 'action' => 1, 'shown' => 1 ) ) ), 'The very form of «More settings».' );
			self::assertSame( 1, $x->query( '//form//textarea[@name="pairing_code"][not(@readonly)]' )->length );
			self::assertFalse( str_contains( $card, $password ) || str_contains( $card, 'ab-share__link' ) || str_contains( $card, 'ab-share__password' ) );
			self::assertStringNotContainsString( self::TITLE, self::text( $card ) );
		}
		self::assertSame( $stands, $GLOBALS['ab_test_options'][ AB_MCP_Settings::OPT_OPTIONS ], 'Role and pair stay as they are.' );

		// On the copy that very place has what the steps name.
		$this->on( 'staging' );
		$there = static fn( string $method ): DOMXPath => self::xpath( (string) ( new ReflectionMethod( AB_MCP_Admin::class, $method ) )->invoke( new AB_MCP_Admin() ) );
		if ( 'role' === $how ) {
			self::assertSame( 1, $there( 'staging_record_html' )->query( '//*[@id="ab-staging"]//label[normalize-space(.)="Staging site"]/input[@name="staging_role"]' )->length );
		} else {
			self::assertTrue( $there( 'staging_trust_html' )->query( '//*[@id="ab-staging-trust"]//button[@data-copy]' )->item( 0 )->getAttribute( 'data-copy' ) === AB_MCP_Sync_Key::pairing_code() );
			delete_option( AB_MCP_Sync_Key::OPTION_SOURCE );
			self::assertSame( 1, $there( 'staging_trust_html' )->query( '//*[@id="ab-staging-trust"]//button[normalize-space(.)="Make the key"]' )->length, 'A key that is missing is made there.' );
		}
	}

	/** Every case in which it is not sure that the copy is gone: its own word, silence, no answer. */
	public static function notParted(): array {
		$timeout = new WP_Error( 'http_request_failed', 'timeout' );
		$none    = array( 'code' => 'ab_mcp_staging_key_none' );
		return array(
			'AlphaBridge is off there'                => array( 404, self::no_route(), false, 404, self::no_route() ),
			'an older version, or its key is missing' => array( 404, self::no_route(), false, 404, $none ),
			'it is gone, or moved'                    => array( $timeout, null, false, 0, null ),
			'it sends elsewhere'                      => array( 302, null, false, 302, 'another' ),
			'it is closed for maintenance'            => array( 503, 'x', false, 503, 'x' ),
			'it is only busy'                         => array( 404, self::no_route(), false, 200, 'same' ),
			'it does not reach this site'             => array( 404, self::no_route(), true, 200, 'same' ),
			'fetching is switched off there'          => array( 409, array( 'refused' => 'no_permit' ), true, 200, 'same' ),
			'its account is gone'                     => array( 409, array( 'refused' => 'permit_account' ), true, 200, 'same' ),
		);
	}

	/**
	 * Prüft, one case for each: the card of the sharing stays, with why the
	 * question brought nothing, and has no way to connect anew.
	 * Sonst: the person carries a code over though that helps nothing.
	 */
	#[DataProvider( 'notParted' )]
	public function testWhereThatIsNotSureTheCardStays( $status, $data, bool $give, int $public, $body ): void {
		$this->wire();
		self::click( 'Check again' );
		$this->publicly( $public, $body );
		$this->copy_answers( $status, $data, $give );
		$card = self::click( 'Check again' );
		self::assertCount( 1, self::said( $card ) );
		self::assertStringContainsString( self::TITLE, self::text( $card ) );
		self::assertStringContainsString( self::PRIVATE, self::text( $card ), 'The last state stays.' );
		self::assertStringNotContainsString( 'Reconnect', $card );
		self::assertStringNotContainsString( 'data-ab-lost', $card );
		self::assertStringNotContainsString( 'pairing_code', $card );
	}

	/**
	 * Prüft: the card that leads back asks again like the other one, in the
	 * background and on a click; what this site itself ran into it says; and
	 * where the copy answers again with its state, the card of the sharing is
	 * back.
	 * Sonst: a copy that is back stays «not connected» for good.
	 */
	public function testTheCardThatLeadsBackGoesWhereTheCopyAnswersAgain(): void {
		$this->wire();
		self::click( 'Check again' );
		$this->on( 'staging' );
		$rows = $GLOBALS['ab_test_options'];
		$this->parted( 'role' );
		self::assertStringContainsString( self::LOST, self::background( false )['html'] );
		self::assertFalse( self::due() );
		self::asked_ago( 301 );
		self::assertTrue( self::due() );
		$lock = AB_MCP_Sync_Order::lock( AB_MCP_Sync_Pickup::OPTION_LOCK, 60 );
		$card = self::click( 'Check again' );
		self::assertSame( array( self::RUNNING ), self::said( $card ) );
		self::assertStringContainsString( self::LOST, self::text( $card ) );
		AB_MCP_Sync_Order::unlock( AB_MCP_Sync_Pickup::OPTION_LOCK, $lock );
		$this->on( 'staging' );
		$GLOBALS['ab_test_options'] = $rows;
		$this->on( 'live' );
		$html = self::background()['html'];
		self::assertStringContainsString( self::PRIVATE, self::text( $html ) );
		self::assertStringNotContainsString( self::LOST, self::text( $html ) );
	}

	/** Paste a code into a form of the page and click «Save and fetch»: where the person lands. */
	private static function paste( string $code, array $form ): string {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array( 'pairing_code' => $code ) + $form;
		$_REQUEST                  = $_POST;
		try {
			( new AB_MCP_Admin() )->handle_staging_code();
		} catch ( AbTestExit $exit ) {
			self::assertSame( 'redirect', $exit->kind );
			return $exit->detail;
		} finally {
			$_POST    = array();
			$_REQUEST = array();
		}
		self::fail( 'The form ended without an answer.' );
	}

	/** The page «Staging» at this address. */
	private static function page( string $url ): string {
		parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $_GET );
		$GLOBALS['wpdb'] = new \AbTestSyncWpdb();
		ob_start();
		try {
			( new AB_MCP_Admin( new \AB_MCP_Tool_Registry() ) )->render_staging();
		} finally {
			$html = (string) ob_get_clean();
			$_GET = array();
			unset( $GLOBALS['wpdb'] );
		}
		return $html;
	}

	/** What stands first on the page under its heading: whether it is a refusal, and its whole text; and how often the page says that text. */
	private static function on_top( string $html, string $said ): array {
		$first = self::xpath( $html )->query( '//div[contains(@class, "ab-main")]/*' )->item( 0 );
		return array( str_contains( $first->getAttribute( 'class' ), 'notice-error' ), trim( $first->textContent ), substr_count( self::text( $html ), $said ) );
	}

	const STAGING = 'https://example.test/wp-admin/admin.php?page=alphabridge-staging';

	/**
	 * Prüft: a code pasted on the card that leads back, which did not replace
	 * the pair: the person lands on top of the page, its whole answer stands
	 * there once, and right under it the card with its form; so it is when
	 * the page loads itself anew, and the card the browser gets in the
	 * background carries nothing of it, as the answer stands outside. The page
	 * opened anew says nothing of it, and the form of «More settings» ends
	 * where it did.
	 * Sonst: the answer stands folded away under «More settings», or goes
	 * before the person has read it.
	 */
	public function testARefusedCodeOfTheCardSaysSoOnTopOfThePageAndStays(): void {
		$this->wire();
		self::click( 'Check again' );
		$this->renewed();
		$this->on( 'staging' );
		$old = AB_MCP_Sync_Key::pairing_code();
		self::assertIsArray( AB_MCP_Sync_Key::replace() );
		$this->on( 'live' );
		$form = self::form( 'Save and fetch', self::click( 'Check again' ) );
		$ends = array(
			'no code'           => array( 'x', AB_MCP_Sync_Key::read_code( 'x' )->get_error_message() ),
			'one of before'     => array( $old, 'Nothing was changed: this site stays paired with ' . self::COPY . '. The key of the staging site is not the one this site confirmed:' ),
		);
		foreach ( $ends as $which => list( $code, $begins ) ) {
			$to = self::paste( $code, $form );
			self::assertSame( self::STAGING . '&ab_notice=copy_code', $to, $which );
			foreach ( array( 'the page', 'loaded anew' ) as $when ) {
				$html                     = self::page( $to );
				list( $error, $said, $n ) = self::on_top( $html, $begins );
				self::assertSame( array( true, true, 1 ), array( $error, str_starts_with( $said, $begins ), $n ), $which . ', ' . $when );
				$second = self::xpath( $html )->query( '//div[contains(@class, "ab-main")]/*' )->item( 1 );
				self::assertSame( array( 'ab-copy-share', '1' ), array( $second->getAttribute( 'id' ), $second->getAttribute( 'data-ab-lost' ) ), $which . ', ' . $when );
			}
			$card = self::background( false )['html'];
			self::assertStringContainsString( self::LOST, self::text( $card ) );
			self::assertStringNotContainsString( $begins, self::text( $card ) );
			self::assertStringNotContainsString( $begins, self::text( self::page( self::STAGING ) ), 'Opened anew.' );
		}
		unset( $form['card'] );
		self::assertSame( self::STAGING . '&ab_notice=transfer#ab-staging-transfer', self::paste( 'x', $form ) );
		self::assertNotSame( $ends['no code'][1], self::on_top( self::page( self::STAGING . '&ab_notice=transfer' ), $ends['no code'][1] )[1] );
	}

	/**
	 * Prüft: the answer of a code that connected the copy again stands on top
	 * of the page once, over the cards of a copy that is connected.
	 * Sonst: the person sees neither that it worked nor what comes next.
	 */
	public function testACodeOfTheCardThatConnectsTheCopySaysSoOnTopOnce(): void {
		$this->on( 'live' );
		\AB_MCP_Transfer::keep_outcome( 'This site is paired with the staging site.', true );
		$html = self::page( self::STAGING . '&ab_notice=copy_code' );
		self::assertSame( array( false, 'This site is paired with the staging site.', 1 ), self::on_top( $html, 'This site is paired with the staging site.' ) );
		self::assertStringContainsString( self::TITLE, self::text( $html ) );
		self::assertStringNotContainsString( 'This site is paired', self::text( self::page( self::STAGING . '&ab_notice=copy_code' ) ) );
	}

	/** Click a button of the card «Put this state live» ($do go: «Yes, put live»), or its «Undo»: where the person lands. */
	private static function put_live( string $action = 'put_live', string $state = '', string $do = '' ): string {
		require_once __DIR__ . '/../includes/class-put-live.php';
		$schema = new \ReflectionProperty( \AB_MCP_Sync_Schema::class, 'status' );
		$schema->setValue( null, array( 'available' => true ) );
		$GLOBALS['wpdb']           = new \AbTestSyncWpdb();
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array( 'do' => $do, 'state' => $state, '_wpnonce' => 'nonce-ab_mcp_' . $action . ( '' === $state ? '' : '_' . $state ) );
		$_REQUEST                  = $_POST;
		try {
			( new AB_MCP_Admin() )->{'handle_' . $action}();
		} catch ( AbTestExit $exit ) {
			self::assertSame( 'redirect', $exit->kind );
			return $exit->detail;
		} finally {
			$_POST    = array();
			$_REQUEST = array();
			$schema->setValue( null, null );
			unset( $GLOBALS['wpdb'] );
		}
		self::fail( 'The form ended without an answer.' );
	}

	/** Where the click of the person stands before: none yet, or half way. */
	public static function clicks(): array {
		return array(
			'a new click'  => array( array() ),
			'one half way' => array( array( 'id' => 'c0ffee00c0ffee00', 'user' => 3, 'phase' => 'take', 'stop' => true, 'held' => 'x', 'moved' => time() - 60, 'count' => array( 'n' => 3, 'm' => 0 ), 'rounds' => array() ) ),
		);
	}

	/**
	 * Prüft: «Put this state live» that stops, a new click or one half way,
	 * where the copy is not connected any more: the person lands on top of the
	 * page, where the card that leads back stands. One that stops for another
	 * reason lands at its own card, as before, and so do a step that stops
	 * nothing and an «Undo», which needs no copy.
	 * Sonst: the person sees the sentence and, right under it, the button that
	 * replaces the copy; the way back stands above, out of sight.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'clicks' )]
	public function testAClickThatStopsLandsOnTheCardThatLeadsBackOnlyWhereTheCopyIsNotConnected( array $click ): void {
		$stands = static function () use ( $click ): void {
			update_option( 'ab_mcp_put_live', array() === $click ? array() : array( $click ), false );
		};
		$held   = static function () use ( $click ): string {
			$kept = \AB_MCP_Transfer::take_outcome();
			return array() === $click ? $kept['text'] : \AB_MCP_Put_Live::shown()['click']['held'];
		};
		$card   = self::STAGING . '&ab_notice=put_live#ab-ready-title';
		$this->wire();
		self::click( 'Check again' );
		$this->on( 'staging' );
		self::assertNotInstanceOf( WP_Error::class, AB_MCP_Sync_Order::forbid( 3 ) );
		$this->on( 'live' );
		$stands();
		self::assertSame( $card, self::put_live() );
		self::assertSame( array( '', AB_MCP_Sync_Pickup::said( 'no_permit' )->get_error_message() ), array( AB_MCP_Sync_Pickup::lost(), $held() ) );

		$this->on( 'staging' );
		self::assertNotInstanceOf( WP_Error::class, AB_MCP_Sync_Order::allow( 3 ) );
		$this->renewed();
		foreach ( array( 'found now', 'known before' ) as $when ) {
			$stands();
			self::assertSame( self::STAGING . '&ab_notice=put_live', self::put_live(), $when );
			self::assertSame( array( 'key', self::RECONNECT ), array( AB_MCP_Sync_Pickup::lost(), $held() ), $when );
		}
		self::assertSame( $card, self::put_live( 'put_live_undo', str_repeat( 'a', 64 ) ) );
		// A step that stops nothing: the question of the click stands.
		update_option( 'ab_mcp_put_live', array( array( 'id' => 'c0ffee00c0ffee01', 'user' => 3, 'phase' => 'confirm', 'moved' => time(), 'count' => array( 'n' => 3, 'm' => 0 ), 'rounds' => array() ) ), false );
		self::assertSame( array( $card, 'key' ), array( self::put_live(), AB_MCP_Sync_Pickup::lost() ) );
	}

	/** A click of the person whose «Yes» comes: its question stands, it rests, or it was taken back already. */
	public static function questions(): array {
		return array(
			'its question stands'    => array( array( 'phase' => 'confirm', 'moved' => time() ), true ),
			'its question rests'     => array( array( 'phase' => 'confirm', 'moved' => time() - 2 * DAY_IN_SECONDS ), true ),
			'it is taken back'       => array( array( 'phase' => 'undone', 'moved' => time() - 60 ), false ),
		);
	}

	/**
	 * Prüft, one case for each: «Yes, put live» on a page from before, where
	 * this site knows by now that the copy is not connected any more, begins
	 * nothing and asks the copy nothing: the click ends, and the person lands
	 * at the card that leads back, with the sentence that says so. A click
	 * that is over stays as it is.
	 * Sonst: she reads that something changed and is to click again, which
	 * goes nowhere either.
	 */
	#[DataProvider( 'questions' )]
	public function testAYesForACopyThatIsNotConnectedLandsOnTheCardThatLeadsBack( array $click, bool $ends ): void {
		$this->wire();
		self::click( 'Check again' );
		$this->renewed();
		self::click( 'Check again' );
		self::assertSame( 'key', AB_MCP_Sync_Pickup::lost() );
		$print = str_repeat( 'd', 64 );
		update_option( 'ab_mcp_put_live', array( $click + array( 'id' => 'c0ffee00c0ffee02', 'user' => 3, 'print' => $print, 'count' => array( 'n' => 3, 'm' => 0 ), 'rounds' => array() ) ), false );
		$asked = self::orders();
		$to    = self::put_live( 'put_live', $print, 'go' );
		self::assertSame( $asked, self::orders() );
		self::assertCount( $ends ? 0 : 1, get_option( 'ab_mcp_put_live' ) );
		self::assertSame( $ends, self::RECONNECT === \AB_MCP_Transfer::take_outcome()['text'] );
		self::assertSame( self::STAGING . '&ab_notice=put_live' . ( $ends ? '' : '#ab-ready-title' ), $to );
	}

	/**
	 * Prüft: where WordPress lies in a folder of its own on the live site,
	 * every link of it into the admin of the copy, and the address its
	 * sentences name, goes over the entry of the copy, at the same place.
	 * Sonst: one of them still leads nowhere.
	 */
	public function testWhereWordPressLiesInAFolderEveryLinkToTheCopyGoesOverItsEntry(): void {
		$entry = self::COPY . '/?ab_mcp_open=';
		$links = static function ( string $html ): array {
			$out = array();
			foreach ( self::xpath( $html )->query( '//a[starts-with(@href, "' . self::COPY . '")]' ) as $a ) {
				$out[] = $a->getAttribute( 'href' );
			}
			return $out;
		};
		$this->points_hold( array( self::point( '1' ) ) );
		$this->wire();
		update_option( 'home', 'https://www.example.com' );
		update_option( 'siteurl', 'https://www.example.com/wp' );
		self::click( 'Check again' );
		self::assertSame( array( $entry . 'staging#ab-preview' ), $links( self::card() ) );
		self::assertSame( array( $entry . 'staging#ab-restore-points' ), $links( self::points_card() ) );
		foreach ( array( 'no_permit', 'permit_account' ) as $code ) {
			self::assertStringContainsString( ' (' . $entry . 'staging)', AB_MCP_Sync_Pickup::said( $code )->get_error_message() );
		}
		$view = ( new ReflectionMethod( AB_MCP_Admin::class, 'copy_view' ) )->invoke( new AB_MCP_Admin(), AB_MCP_Staging::record()['pair'] )['go'];
		self::assertSame( array( $entry . 'connection#ab-connected', $entry . 'connection#ab-connect', $entry . 'connection#ab-connected' ), $links( $view['ok'] . $view['off'] . $view['bad'] ) );
		$this->parted( 'key' );
		self::assertSame( array( $entry . 'staging#ab-staging-trust' ), $links( self::click( 'Check again' ) ) );
	}

	/**
	 * Prüft: the card stands only on a live site with its copy and the key of
	 * it confirmed here.
	 * Sonst: buttons stand on a site that has no copy to share.
	 */
	public function testTheCardStandsOnlyOnALiveSiteWithItsCopy(): void {
		$this->on( 'live' );
		$cards = static fn(): array => array( '' !== self::card(), '' !== self::points_card() );
		self::assertSame( array( true, true ), $cards() );
		$options = $GLOBALS['ab_test_options'];
		delete_option( AB_MCP_Sync_Anchor::OPTION );
		self::assertSame( array( false, false ), $cards(), 'The key is not confirmed.' );
		$GLOBALS['ab_test_options'] = $options;
		self::assertNotInstanceOf( WP_Error::class, AB_MCP_Staging::remove_pair() );
		self::assertSame( array( false, false ), $cards(), 'No copy.' );
		$this->on( 'staging' );
		self::assertSame( array( false, false ), $cards(), 'On the copy its own cards stand.' );
	}
}
