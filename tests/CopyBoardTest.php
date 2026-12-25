<?php
/**
 * The staging copy served from its live site (R1): one more purpose of the
 * orders, copy, for the state of «Show the copy to someone» and for one of
 * two steps, share and private (AB_MCP_Sync_Order, AB_MCP_Copy_Board); and
 * the live site that asks and says what came of it
 * (AB_MCP_Sync_Pickup::ask_board()).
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

use AB_MCP_Copy_Board as Board;
use AB_MCP_Preview_Protection as Preview;
use AB_MCP_Settings;
use AB_MCP_Staging;
use AB_MCP_Sync_Anchor;
use AB_MCP_Sync_Key;
use AB_MCP_Sync_Order;
use AB_MCP_Sync_Pickup;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

require_once __DIR__ . '/../includes/class-page-cache.php';
require_once __DIR__ . '/../includes/class-preview-protection.php';
require_once __DIR__ . '/../includes/class-staging-gate.php';
require_once __DIR__ . '/sync-run-stubs.php';
require_once __DIR__ . '/SyncTrustSites.php';
require_once __DIR__ . '/support/wpdb-options-fake.php';

/**
 * In its own processes: the classes of the order and the pickup load only
 * here, so the other tests see the plugin as before.
 */
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
#[\PHPUnit\Framework\Attributes\PreserveGlobalState( false )]
final class CopyBoardTest extends TestCase {

	use SyncTrustSites;

	const COPY = 'https://staging.example.com';

	/** The keys of the answer of the copy, sorted. */
	const KEYS = array( 'code', 'days', 'did', 'ended', 'on', 'purpose', 'share_password', 'shared', 'shown', 'step', 'until' );

	protected function setUp(): void {
		require_once __DIR__ . '/../includes/sync/class-sync-order.php';
		require_once __DIR__ . '/../includes/sync/class-sync-pickup.php';
		require_once __DIR__ . '/../includes/sync/class-sync-copy.php';
		require_once __DIR__ . '/../includes/class-copy-board.php';
		ab_test_reset();
		$GLOBALS['ab_test_can'] = static fn( string $cap ): bool => 'manage_options' === $cap;
		\define( 'WPMU_PLUGIN_DIR', sys_get_temp_dir() . '/ab-mcp-copy-board-' . getmypid() );
		add_filter( 'ab_mcp_outbound_addresses', static fn() => array( '93.184.216.34' ), 10, 2 );
		$this->paired();
		$this->anchored();
		// Private, as a copy is since F1.
		$this->on( 'staging' );
		self::assertSame( '', Preview::make_private( 3, Preview::SOURCE_FORM )['error'] );
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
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
		foreach ( Board::STEPS as $kind ) {
			$data = $this->order( array( self::step( $kind, $old ) ) )->get_data();
			self::assertSame( array( $kind, 'stale', true, Preview::fingerprint() ), array( $data['did'], $data['code'], $data['shared'], $data['shown'] ) );
			self::assertTrue( self::opens( $data['share_password'] ), 'The password in force, not another one.' );
			self::assertSame( $stands, self::stands(), $kind );
		}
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
		}
	}

	/**
	 * Prüft, one case for each: where one of the five does not hold right
	 * before the step (the role, the own table, the switch, the account, the
	 * key), nothing changes on the copy, and its code says which; the
	 * question for the state alone gets the code and no state.
	 * Sonst: a site that is no copy of its own is locked or opened, or a
	 * switch a person set does not hold.
	 */
	#[DataProvider( 'notNow' )]
	public function testTheCopyTakesNoStepWhereOneOfTheFiveDoesNotHold( string $what, string $code ): void {
		$stands = self::stands();
		$record = AB_MCP_Settings::get( Preview::KEY );
		foreach ( array( array(), array( self::step( 'share', $stands[4] ) ), array( self::step( 'private', $stands[4] ) ) ) as $refs ) {
			$options = $GLOBALS['ab_test_options'];
			$users   = $GLOBALS['ab_test_users'];
			$answer  = $this->order( $refs, array(), static fn() => self::bring( $what ) );
			self::assertNotNull( $answer );
			self::assertSame( array( 409, array( 'refused' => $code ), 'no-store' ), self::shown( $answer ) );
			self::assertTrue( AB_MCP_Settings::get( Preview::KEY ) === $record, 'The record of the sharing is as it was.' );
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
}
