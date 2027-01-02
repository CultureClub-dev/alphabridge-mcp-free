<?php
/**
 * A staging copy this site makes of itself gets ready by itself, from the box
 * a person ticked to the copy that is connected, private and may be changed
 * (AB_MCP_Own_Copy_Arrive): with two WordPress in one database, the copy in a
 * folder of this site, over HTTP, both under a public https name
 * (support/https-names.php).
 *
 * In the first case the order runs on a web server with two processes, with
 * every file of this site. In the others it runs in this process, and the
 * WordPress of its copy is mostly links.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Process;
use AB_MCP_IT_Sites;
use AB_MCP_Own_Copy as Copy;
use AB_MCP_Own_Copy_Arrive as Arrive;
use AB_MCP_Own_Copy_Config as Config;
use AB_MCP_Own_Copy_Db as Db;
use AB_MCP_Own_Copy_Files as Files;
use AB_MCP_Own_Copy_Rows as Rows;
use AB_MCP_Own_Copy_Tables as Tables;
use AB_MCP_Preview_Protection as Preview;
use AB_MCP_Protected_Store as Store;
use AB_MCP_Settings;
use AB_MCP_Site_Mode as Mode;
use AB_MCP_Staging;
use AB_MCP_Sync_Anchor as Anchor;
use AB_MCP_Sync_Copy as Sync;
use AB_MCP_Sync_Start as Start;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use WP_Application_Passwords;
use WP_Error;

require_once __DIR__ . '/support/trait-own-copy-stands.php';
require_once AB_MCP_DIR . 'includes/copy/class-own-copy-arrive.php';
require_once AB_MCP_DIR . 'includes/copy/class-own-copy-files.php';
require_once AB_MCP_DIR . 'includes/sync/class-sync-start.php';

final class OwnCopyArriveTest extends TestCase {

	use OwnCopyFolder {
		setUp as private begins_here;
		tearDown as private ends_here;
	}
	use OwnCopyStands;

	private const ITS = 'The copy';

	/** The public name of this site. */
	private const LIVE = 'https://live.example.com';

	private const CONSENT = 'ab_mcp_copy_consent';

	/** Where the copy reports at the end of the request. */
	private const KNOCK = '/index.php?rest_route=/alphabridge/v1/staging-copy';

	/** What a visitor may ask for, and where WordPress loads no plugin. */
	private const PAGES = array( '/index.php', '/index.php?rest_route=/wp/v2/posts', '/wp-activate.php?rest_route=/wp/v2/posts' );

	/** Where a person who is not logged in is led to the login. */
	private const ADMIN = array( '/wp-admin/', '/wp-admin/index.php' );

	/** @var callable|null What answers in the place of the copy, by address and arguments; null from it: the copy. */
	private $says = null;

	protected function setUp(): void {
		global $wpdb;
		$this->begins_here();
		self::assertFileDoesNotExist( self::beside() );
		$uploads      = WP_CONTENT_DIR . '/uploads';
		$there        = is_dir( $uploads );
		$server       = $_SERVER;
		$this->undo[] = static function () use ( $uploads, $there, $server ): void {
			$_SERVER = $server;
			foreach ( array_merge( array( self::beside() ), (array) glob( $uploads . '/ab-mcp-store-*' ), $there ? array() : array( $uploads ) ) as $path ) {
				AB_MCP_IT_Process::remove_tree( (string) $path );
			}
			AB_MCP_IT_Sites::reset( 'a' );
			Store::forget();
			Start::$clock = null;
		};
		$_SERVER = array( 'DOCUMENT_ROOT' => AB_MCP_IT_Sites::docroot( 'a' ), 'HTTPS' => 'on', 'HTTP_HOST' => 'live.example.com' ) + $_SERVER;
		Store::forget();
		// Under its name this site is another host than the one of both here, which every case may ask anyway.
		defined( 'WP_ACCESSIBLE_HOSTS' ) || define( 'WP_ACCESSIBLE_HOSTS', '127.0.0.1' );
		$this->has_names( WP_CONTENT_DIR . '/mu-plugins' );
		foreach ( array( 'option_home', 'option_siteurl' ) as $hook ) {
			$this->filter( $hook, static fn(): string => self::LIVE );
		}
		$this->filter( 'ab_mcp_outbound_addresses', static fn(): array => array( '93.184.215.14' ) );
		$here = self::address();
		$goes = function ( $answer, $args, $url ) use ( $here ) {
			if ( 0 !== strpos( $url, self::LIVE . '/' ) ) {
				return $answer;
			}
			$said = null === $this->says ? null : ( $this->says )( $url, $args );
			return $said ?? wp_remote_request( $here . substr( $url, strlen( self::LIVE ) ), array( 'reject_unsafe_urls' => false ) + $args );
		};
		add_filter( 'pre_http_request', $goes, 10, 3 );
		$this->undo[] = static fn() => remove_filter( 'pre_http_request', $goes, 10 );
		self::sql( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name IN ( 'home', 'siteurl' )", self::LIVE ) );
		wp_cache_flush();
		$this->web_server( 'nginx' );
	}

	protected function tearDown(): void {
		$this->ends_here();
	}

	/* ------------------------------------------------------------ helpers */

	/** The folder beside this site. */
	private static function beside(): string {
		return dirname( AB_MCP_IT_Sites::docroot( 'a' ) ) . '/ab-mcp-store';
	}

	/** A must-use plugin of the WordPress with this folder for it, this site or its copy: its name, and that both are on the web, at this address here. */
	private function has_names( string $dir, ?string $here = null ): void {
		$made = ! is_dir( $dir ) && mkdir( $dir, 0755, true );
		file_put_contents( $dir . '/it-names.php', '<?php $ab_it_names = ' . var_export( array( self::LIVE => $here ?? self::address() ), true ) . '; $ab_it_name = ' . var_export( self::LIVE, true ) . " . ( 'staging' === basename( ABSPATH ) ? '/staging' : '' ); require " . var_export( __DIR__ . '/support/https-names.php', true ) . ';' );
		if ( 0 !== strpos( $dir, self::folder( '/' ) ) ) {
			$this->undo[] = static function () use ( $dir, $made ): void {
				array_map( 'unlink', (array) glob( $dir . '/*.php' ) );
				$made && rmdir( $dir );
			};
		}
	}

	private static function admin(): int {
		return (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'];
	}

	/** The box and the click. */
	private static function click(): array {
		self::assertSame( array( 'state' => 'running', 'code' => '' ), Copy::begin() );
		self::assertIsArray( Mode::record_copy_consent( self::admin() ) );
		return Copy::state();
	}

	/** A worker for every step; the check is done, and the files are mostly links. */
	private function workers( array $with = array() ): array {
		return $with + array(
			'check'   => static fn(): array => array( 'done' => true, 'at' => array(), 'code' => '' ),
			'prepare' => array( Arrive::class, 'prepare' ),
			'tables'  => array( Tables::class, 'run' ),
			'rows'    => array( Rows::class, 'run' ),
			'config'  => array( Config::class, 'run' ),
			'files'   => function (): array {
				self::linked();
				$this->has_names( self::folder( '/wp-content/mu-plugins' ) );
				return array( 'done' => true, 'at' => array(), 'code' => '' );
			},
			'report'  => array( Arrive::class, 'report' ),
			'open'    => array( Arrive::class, 'open' ),
		);
	}

	/** One request: the order goes on. Its code, or its state where it has none. */
	private function turn( array $with = array() ): string {
		wp_cache_flush();
		$said = Copy::go_on( Copy::state()['id'], $this->workers( $with ) );
		wp_cache_flush();
		return '' === $said['code'] ? $said['state'] : $said['code'];
	}

	/** Requests until the order stands at the beginning of this step; where they wait, the next one goes on. */
	private function to( string $step, array $with = array() ): array {
		$later = array_fill_keys( array_slice( Copy::STEPS, (int) array_search( $step, Copy::STEPS, true ) ), null );
		for ( $n = 0; $n < 30; $n++ ) {
			$code = $this->turn( $later + $with );
			if ( 'no_worker' === $code ) {
				self::assertSame( $step, Copy::state()['step'] );
				return Copy::state();
			}
			self::assertSame( 'waits', $code, (string) wp_json_encode( array_diff_key( Copy::state(), array( 'figures' => '' ) ) ) );
		}
		self::fail( "The order does not get to $step." );
	}

	/** What of the order is new, as somebody had it stored. */
	private static function put( callable $with ): void {
		global $wpdb;
		self::assertSame( 1, $wpdb->update( $wpdb->options, array( 'option_value' => json_encode( $with( Copy::state() ) ) ), array( 'option_name' => Copy::OPTION ) ) );
		wp_cache_flush();
	}

	/** What of at is new. */
	private static function put_at( callable $with ): void {
		self::put( static fn( array $order ): array => array( 'at' => $with( $order['at'] ) ) + $order );
	}

	/** Every time the order and the copy have noted lies this much further back. */
	private static function later( int $seconds = 100 ): void {
		self::put_at( static function ( array $at ) use ( $seconds ): array {
			foreach ( array( 'since', 'called' ) as $name ) {
				if ( isset( $at[ $name ] ) ) {
					$at[ $name ] -= $seconds;
				}
			}
			return $at;
		} );
		if ( array() !== self::names( 'abs1_options' ) ) {
			self::sql( "UPDATE abs1_options SET option_value = option_value - $seconds WHERE option_name = 'ab_mcp_sync_copy_try'" );
			self::sql( "UPDATE abs1_options SET option_value = '1:dead' WHERE option_name = 'ab_mcp_sync_copy_lock'" );
		}
	}

	/** A row of the options of this site, or of the copy, as it is stored. */
	private static function row( string $name, string $prefix = '' ) {
		$table = '' === $prefix ? $GLOBALS['wpdb']->options : $prefix . 'options';
		$value = self::one( $GLOBALS['wpdb']->prepare( "SELECT option_value FROM $table WHERE option_name = %s", $name ) );
		return null === $value ? null : maybe_unserialize( $value );
	}

	/** What tells one preparation from another; never the secret, which a failure would print. */
	private static function preparation( string $prefix = '' ): ?string {
		$row = self::row( Sync::OPTION_SECRET, $prefix );
		return null === $row ? null : hash( 'sha256', (string) wp_json_encode( $row ) );
	}

	/** Another request holds this lock of this site, or, with less than 0, held it. */
	private static function held( string $name, int $seconds ): void {
		global $wpdb;
		$wpdb->replace( $wpdb->options, array( 'option_name' => $name, 'option_value' => ( time() + $seconds ) . ':dead', 'autoload' => 'no' ) );
		wp_cache_flush();
	}

	/** The noting of the state reads one part a request. */
	private static function slow_noting(): void {
		$at           = 0;
		Start::$clock = static function () use ( &$at ): float {
			$at += 7;
			return (float) $at;
		};
	}

	/** Nothing is prepared on this site, and no table of a copy stands. */
	private static function assertNothingPrepared(): void {
		self::assertSame( array( null, null, null ), array( self::preparation(), self::row( Sync::OPTION_MARK ), self::row( Start::OPTION_TAKING ) ) );
		self::assertSame( array(), self::names( 'abs' ) );
	}

	/* -------------------------------------------------- the preparation */

	public function testThePreparationOfTheClickIsBoundToItsAgreementAndNamesItsState(): void {
		self::click();
		$order = $this->to( 'tables' );
		$prep  = self::row( Sync::OPTION_SECRET );
		$is    = self::preparation();
		$given = self::row( self::CONSENT );
		self::assertSame( array( self::admin(), bin2hex( self::LIVE ) ), array( $prep['user_id'], $prep['origin'] ) );
		self::assertSame( array( $prep['until'], true ), array( $given['until'], null !== Mode::copy_consent( $prep['until'], $prep['secret'] ) ) );
		self::assertNotSame( '', $prep['start'] );
		self::assertSame( array( array( 'start' => $prep['start'] ), $prep['start'] ), array( $order['at'], $order['figures']['prepare']['start'] ) );
		self::assertSame( $prep['start'], Sync::waiting_start() );
		self::assertNull( self::row( Start::OPTION_TAKING ) );

		// The name of the state stays over every step after it.
		self::assertSame( array( 'start' => $prep['start'] ), $this->to( 'config' )['at'] );
		self::assertSame( array( 'start' => $prep['start'] ), $this->to( 'report' )['at'] );
		self::assertSame( $is, self::preparation(), 'prepared once' );
	}

	public function testAnotherAdministratorMayGoOnWithIt(): void {
		self::click();
		self::slow_noting();
		self::assertSame( array( 'waits', 'waits' ), array( $this->turn(), $this->turn() ) );
		$other = wp_insert_user( array( 'user_login' => 'grace', 'user_pass' => wp_generate_password(), 'user_email' => 'grace@example.com', 'role' => 'administrator' ) );
		self::assertIsInt( $other );
		wp_set_current_user( $other );
		$this->to( 'tables' );
		self::assertSame( array( self::admin(), self::admin() ), array( self::row( Sync::OPTION_SECRET )['user_id'], self::row( self::CONSENT )['user_id'] ) );
		self::assertSame( self::row( Sync::OPTION_SECRET )['until'], self::row( self::CONSENT )['until'] );
	}

	public static function agreements(): array {
		return array(
			'none'                     => array( null ),
			'of another person'        => array( static fn( array $is, array $order ): array => array( 'user_id' => $is['user_id'] + 1 ) + $is ),
			'from before the click'    => array( static fn( array $is, array $order ): array => array( 'time' => $order['began'] - 1 ) + $is ),
			'for another preparation'  => array( static fn( array $is, array $order ): array => array( 'until' => $order['until'], 'preparation' => str_repeat( 'a', 64 ) ) + $is ),
		);
	}

	#[DataProvider( 'agreements' )]
	public function testOnlyTheAgreementOfThisClickCounts( ?callable $with ): void {
		$order = self::click();
		if ( null === $with ) {
			delete_option( self::CONSENT );
		} else {
			update_option( self::CONSENT, $with( self::row( self::CONSENT ), $order ), false );
		}
		self::assertSame( array( 'no_consent', 'no_consent' ), array( $this->turn(), $this->turn() ) );
		self::assertNothingPrepared();
		// Given now, it counts.
		Mode::record_copy_consent( self::admin() );
		$this->to( 'tables' );
	}

	public function testAnAgreementThatChangesOnTheWayEndsThePreparation(): void {
		self::click();
		self::slow_noting();
		self::assertSame( array( 'waits', 'waits' ), array( $this->turn(), $this->turn() ) );
		update_option( self::CONSENT, array( 'user_id' => self::admin() + 1 ) + self::row( self::CONSENT ), false );
		self::assertSame( 'no_consent', $this->turn() );
		self::assertNull( self::preparation() );
	}

	/** The request that reads the state of this site first dies before it noted anything: its lock stays. */
	public function testAFirstPreparationThatDiedIsWaitedForAndBegunAgain(): void {
		self::click();
		self::assertSame( 'waits', $this->turn() );
		self::held( Start::OPTION_LOCK, 90 );
		for ( $n = 0; $n < 7; $n++ ) {
			self::assertSame( 'waits', $this->turn(), (string) $n );
			self::assertArrayNotHasKey( 'ran', Copy::state()['at'] );
		}
		self::held( Start::OPTION_LOCK, -1 );
		$this->to( 'tables' );
		self::assertNotSame( '', self::row( Sync::OPTION_SECRET )['start'] );
	}

	public function testAPreparationThatDiedOnItsWayGoesOnWhereItStood(): void {
		self::click();
		self::slow_noting();
		self::assertSame( array( 'waits', 'waits' ), array( $this->turn(), $this->turn() ) );
		$row = self::row( Start::OPTION_TAKING );
		self::assertIsArray( $row );
		self::assertTrue( Copy::state()['at']['ran'] );
		// The piece that had it read was not stored, and its lock stands.
		self::put_at( static fn( array $at ): array => array( 'begun' => $at['begun'] ) );
		self::held( Start::OPTION_LOCK, 90 );
		self::assertSame( array( 'waits', 'waits' ), array( $this->turn(), $this->turn() ) );
		self::assertSame( $row, self::row( Start::OPTION_TAKING ) );
		self::held( Start::OPTION_LOCK, -1 );
		self::assertSame( 'waits', $this->turn() );
		self::assertSame( array( $row['gid'], $row['at'] ), array( self::row( Start::OPTION_TAKING )['gid'] ?? $row['gid'], self::row( Start::OPTION_TAKING )['at'] ?? $row['at'] ), 'no new one' );
		Start::$clock = null;
		$this->to( 'tables' );
	}

	/** The process ends right after the secret was stored, or right after the agreement was bound. */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testAPreparationThatEndedBeforeThatWasStoredIsNotMadeTwice( bool $bound ): void {
		self::click();
		self::assertSame( 'waits', $this->turn() );
		$until = Sync::prepare( self::admin(), true )['until'];
		self::assertGreaterThan( 0, $until );
		$is = self::preparation();
		if ( $bound ) {
			self::assertTrue( Mode::bind_copy_consent( Mode::copy_consent(), $until ) );
		}
		$this->to( 'tables' );
		self::assertSame( array( $is, $until ), array( self::preparation(), self::row( self::CONSENT )['until'] ) );
	}

	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testAPreparationAPersonTookBackIsNotMadeAgain( bool $whole ): void {
		self::click();
		self::slow_noting();
		self::assertSame( array( 'waits', 'waits' ), array( $this->turn(), $this->turn() ) );
		if ( $whole ) {
			Start::$clock = null;
			self::assertGreaterThan( 0, Sync::prepare( self::admin(), false )['until'] );
		}
		self::assertTrue( Sync::withdraw() );
		self::assertSame( array( 'withdrawn', 'withdrawn' ), array( $this->turn(), $this->turn() ) );
		self::assertNothingPrepared();
	}

	public function testWhereTheAgreementIsNotBoundTheOrderHoldsAndTheNextRequestBindsIt(): void {
		self::click();
		self::assertSame( 'waits', $this->turn() );
		self::assertGreaterThan( 0, Sync::prepare( self::admin(), true )['until'] );
		self::held( Sync::OPTION_LOCK, 90 );
		self::assertSame( 'unbound', $this->turn() );
		self::assertSame( 0, self::row( self::CONSENT )['until'] );
		self::held( Sync::OPTION_LOCK, -1 );
		$this->to( 'tables' );
		self::assertSame( self::row( Sync::OPTION_SECRET )['until'], self::row( self::CONSENT )['until'] );
	}

	public function testWhereThePreparationDoesNotReadTheOrderWaits(): void {
		self::click();
		self::assertSame( 'waits', $this->turn() );
		self::assertGreaterThan( 0, Sync::prepare( self::admin(), true )['until'] );
		$fails = static fn( $sql ) => 1 === preg_match( "/^SELECT .*'ab_mcp_sync_copy'/s", (string) $sql ) ? 'SELECT it_fails' : $sql;
		add_filter( 'query', $fails );
		$quiet = $GLOBALS['wpdb']->suppress_errors( true );
		try {
			self::assertSame( 'waits', $this->turn() );
		} finally {
			$GLOBALS['wpdb']->suppress_errors( $quiet );
			remove_filter( 'query', $fails );
		}
		$this->to( 'tables' );
	}

	/** Somebody else's lock was waited for, longer and more often than a preparation that stands still may; then one begins that takes several requests. */
	public function testAPreparationThatBeginsAfterALongWaitGoesOn(): void {
		self::click();
		self::assertSame( 'waits', $this->turn() );
		self::held( Start::OPTION_LOCK, 90 );
		for ( $n = 0; $n < 7; $n++ ) {
			self::assertSame( 'waits', $this->turn(), (string) $n );
		}
		self::later();
		self::held( Start::OPTION_LOCK, -1 );
		self::slow_noting();
		self::assertSame( array( 'waits', 'waits' ), array( $this->turn(), $this->turn() ) );
		self::assertIsArray( self::row( Start::OPTION_TAKING ), 'it is on its way' );
		Start::$clock = null;
		$this->to( 'tables' );
	}

	/** The reading of the state gets no further, whatever asks for it. */
	public function testAPreparationThatNeverGetsFurtherComesToAnEnd(): void {
		self::click();
		self::slow_noting();
		self::assertSame( array( 'waits', 'waits' ), array( $this->turn(), $this->turn() ) );
		for ( $n = 1; $n <= 5; $n++ ) {
			self::held( Start::OPTION_LOCK, 90 );
			self::assertSame( 'waits', $this->turn(), (string) $n );
		}
		self::later();
		self::held( Start::OPTION_LOCK, 90 );
		self::assertSame( 'no_start', $this->turn() );
		self::assertNull( self::preparation() );
		// Once more, it begins anew.
		self::held( Start::OPTION_LOCK, -1 );
		Start::$clock = null;
		$this->to( 'tables' );
	}

	public function testWithoutAProtectedStoreNothingOfACopyBegins(): void {
		$_SERVER['DOCUMENT_ROOT'] = dirname( AB_MCP_IT_Sites::docroot( 'a' ) );
		Store::forget();
		self::assertFalse( Store::proof()['available'] );
		self::click();
		self::assertSame( array( 'waits', 'no_start' ), array( $this->turn(), $this->turn() ) );
		self::assertNothingPrepared();
		self::assertSame( 0, self::row( self::CONSENT )['until'], 'the agreement is still free' );
	}

	/* ------------------------------------------------------- the report */

	/** What the copy does at the end of one request: its answer came, and its report with it. */
	private function knock(): int {
		$status = self::ask( self::KNOCK, self::key() )['status'];
		wp_cache_flush();
		return $status;
	}

	/** What the settings of AlphaBridge in the copy say from now on. */
	private static function set_in_copy( callable $with ): void {
		self::assertSame( 1, $GLOBALS['wpdb']->update( 'abs1_options', array( 'option_value' => serialize( $with( self::row( 'ab_mcp_options', 'abs1_' ) ) ) ), array( 'option_name' => 'ab_mcp_options' ) ) );
	}

	/** The request that has the copy report does not reach it. */
	private function stays_silent(): void {
		$this->says = static fn( string $url ) => false === strpos( $url, self::KNOCK ) ? null : new WP_Error( 'http_request_failed', 'No answer.' );
	}

	/** Until it is so, as the copy does its part in a request of its own. */
	private static function until( callable $is, string $what ): void {
		for ( $n = 0; $n < 300; $n++ ) {
			if ( $is() ) {
				wp_cache_flush();
				return;
			}
			usleep( 100000 );
		}
		self::fail( "Never: $what." );
	}

	/** The copy has done all it does by itself. */
	private static function until_it_arrived(): void {
		self::until( static fn(): bool => null === self::row( Sync::OPTION_MARK, 'abs1_' ), 'the copy arrived' );
	}

	/** The order, with a copy that reported and did all it does by itself. */
	private function reported(): array {
		self::click();
		$this->to( 'report' );
		self::assertSame( 'waits', $this->turn() );
		self::until_it_arrived();
		return Copy::state();
	}

	/** What a visitor gets of these pages of the copy. */
	private static function visits(): array {
		return array_map( static fn( string $page ): int => self::ask( $page )['status'], self::PAGES );
	}

	/** It answers the first request later than this site waits for it, and its server notices that: it does its part all the same, and nobody has to ask again. */
	public function testACopyThatAnswersLateReportsWithTheFirstRequest(): void {
		self::click();
		$this->to( 'report' );
		self::in_copy( 'add_action( "rest_api_init", static fn() => usleep( 1800000 ) ); add_action( "shutdown", static function () { foreach ( array( 1, 2, 3 ) as $n ) { echo " "; while ( ob_get_level() ) { ob_end_flush(); } flush(); usleep( 100000 ); } }, 0 );' );
		self::assertSame( 'waits', $this->turn() );
		self::until_it_arrived();
		self::assertSame( 1, Copy::state()['at']['calls'] );
	}

	/** The secret is no row the tables bring along; the mark and the agreement are. */
	public function testTheSecretGoesToTheCopyByItselfAndOnlyOnce(): void {
		$this->stays_silent();
		self::click();
		$this->to( 'report' );
		self::assertNull( self::preparation( 'abs1_' ) );
		self::assertSame( array( self::row( Sync::OPTION_MARK ), self::row( self::CONSENT ) ), array( self::row( Sync::OPTION_MARK, 'abs1_' ), self::row( self::CONSENT, 'abs1_' ) ) );
		self::assertSame( 'waits', $this->turn() );
		self::assertSame( self::preparation(), self::preparation( 'abs1_' ) );
		self::assertSame( 'off', self::one( "SELECT autoload FROM abs1_options WHERE option_name = 'ab_mcp_sync_copy'" ) );

		// One that is there stays.
		self::sql( "UPDATE abs1_options SET option_value = 'another' WHERE option_name = 'ab_mcp_sync_copy'" );
		self::assertSame( 'waits', $this->turn() );
		self::assertTrue( 'another' === self::row( Sync::OPTION_SECRET, 'abs1_' ), 'a failure prints no secret' );
	}

	public static function copies_that_get_none(): array {
		return array(
			'without its mark'          => array( static fn() => self::sql( "DELETE FROM abs1_options WHERE option_name = 'ab_mcp_sync_copy_mark'" ), 'waits' ),
			'whose mark says its end'   => array( static fn() => self::sql( $GLOBALS['wpdb']->prepare( "UPDATE abs1_options SET option_value = %s WHERE option_name = 'ab_mcp_sync_copy_mark'", serialize( array( 'origin' => bin2hex( self::LIVE ), 'until' => time() + 9, 'word' => 'used' ) ) ) ), 'used' ),
			'that is a staging site'    => array( static fn() => self::set_in_copy( static fn( array $set ): array => array( AB_MCP_Staging::KEY => array( 'role' => array( 'value' => 'staging' ) ) ) + $set ), 'withdrawn' ),
			'of a preparation withdrawn' => array( static fn() => self::assertTrue( Sync::withdraw() ), 'withdrawn' ),
			'of another preparation'    => array( static fn() => self::assertGreaterThan( 0, Sync::prepare( self::admin(), true )['until'] ), 'withdrawn' ),
		);
	}

	#[DataProvider( 'copies_that_get_none' )]
	public function testOnlyACopyThatCanStillReportGetsTheSecret( callable $with, string $code ): void {
		$this->stays_silent();
		self::click();
		$this->to( 'report' );
		if ( 'withdrawn' === $code ) {
			Mode::record_copy_consent( self::admin() );
		}
		$with();
		self::assertSame( array( $code, $code ), array( $this->turn(), $this->turn() ) );
		self::assertNull( self::preparation( 'abs1_' ) );
	}

	/** Where the database refuses the row, its text stands in what wpdb would keep. */
	public function testARowTheDatabaseRefusesLeavesNothingOfTheSecret(): void {
		global $wpdb, $EZSQL_ERROR;
		$this->stays_silent();
		self::click();
		$this->to( 'report' );
		$secret = self::row( Sync::OPTION_SECRET )['secret'];
		$forms  = array( $secret, bin2hex( $secret ), bin2hex( bin2hex( $secret ) ), base64_encode( $secret ) );
		$broken = 0;
		$seen   = false;
		$fails  = true;
		$breaks = static function ( $sql ) use ( &$broken, &$seen, &$fails, $forms ) {
			foreach ( $forms as $form ) {
				$seen = $seen || false !== stripos( (string) $sql, $form );
			}
			if ( 1 === preg_match( '/^PREPARE .*INSERT IGNORE/s', (string) $sql ) ) {
				++$broken;
				return $fails ? str_replace( 'INSERT IGNORE INTO', 'INSERT IGNORE INTO IT_FAILS', (string) $sql ) : $sql;
			}
			return $sql;
		};
		$kept   = count( (array) $EZSQL_ERROR );
		add_filter( 'query', $breaks );
		$code = $this->turn();
		self::assertSame( array( 'write', 1 ), array( $code, $broken ) );
		$text = serialize( array( array_slice( (array) $EZSQL_ERROR, $kept ), $wpdb->last_query, $wpdb->last_error, $wpdb->func_call, Copy::state() ) );
		foreach ( $forms as $n => $form ) {
			self::assertFalse( false !== stripos( $text, $form ), (string) $n );
		}
		$fails = false;
		$code  = $this->turn();
		remove_filter( 'query', $breaks );
		self::assertSame( array( 'waits', 2, false ), array( $code, $broken, $seen ), 'whoever sees every statement sees no secret' );
		self::assertSame( self::preparation(), self::preparation( 'abs1_' ) );
	}

	public function testACopyThatHasEverythingEndsTheReportAndIsThePartnerOfThisSite(): void {
		$order = $this->reported();
		self::assertFalse( Arrive::is_partner( $order ), 'before this site looked' );
		$order = $this->to( 'open' );
		$key   = Anchor::active( Anchor::stand() )['key_id'];
		self::assertSame( array( 'url' => self::LIVE . '/staging', 'key_id' => $key ), array_intersect_key( $order['figures']['report'], array( 'url' => '', 'key_id' => '' ) ) );
		self::assertSame( array( 'key_id', 'start' ), self::sorted( array_keys( $order['at'] ) ) );
		self::assertSame( array( $key, $order['figures']['prepare']['start'] ), array( $order['at']['key_id'], $order['at']['start'] ) );
		self::assertTrue( Arrive::is_partner( $order ) );
		self::assertTrue( Arrive::is_partner( array( 'figures' => array() ) + $order ), 'by the key at keeps' );
		self::assertFalse( Arrive::is_partner( array( 'url' => self::LIVE . '/staging-2' ) + $order ) );
		self::assertFalse( Arrive::is_partner( array( 'figures' => array( 'report' => array( 'key_id' => str_repeat( 'a', strlen( $key ) ) ) ) ) + $order ) );
		self::assertSame( array( null, null ), array( self::preparation(), self::preparation( 'abs1_' ) ) );
		// This site stays as it is.
		self::assertSame( array( false, '1' ), array( Preview::is_on(), self::row( 'blog_public' ) ) );
		self::assertIsArray( AB_MCP_Staging::save( 'production', 'https://other.example.org', 'staging', self::admin(), 'form' ) );
		wp_cache_flush();
		self::assertFalse( Arrive::is_partner( $order ) );
	}

	private static function sorted( array $names ): array {
		sort( $names );
		return $names;
	}

	/** What a copy can lack, by the name this site gives it, and how it comes to that. */
	private static function lacks(): array {
		$set = static fn( string $key, callable $with ): callable => static fn() => self::set_in_copy( static fn( array $all ): array => array( $key => $with( $all[ $key ] ?? null ) ) + $all );
		$row = static fn( string $name, string $value ): callable => static fn() => self::sql( $GLOBALS['wpdb']->prepare( 'UPDATE abs1_options SET option_value = %s WHERE option_name = %s', $value, $name ) );
		return array(
			'open to visitors'          => array( 'private', $set( Preview::KEY, static fn( array $is ): array => array( 'on' => false ) + $is ) ),
			'shared'                    => array( 'private', $set( Preview::KEY, static fn( array $is ): array => array( 'hash' => 'of a password' ) + $is ) ),
			'no file in the mu-plugins' => array( 'loader', static fn() => unlink( self::loader() ) ),
			'another file there'        => array( 'loader', static fn() => file_put_contents( self::loader(), str_replace( 'ab-mcp-preview-loader 3', 'ab-mcp-preview-loader 2', (string) file_get_contents( self::loader() ) ) ) ),
			'search engines may come'   => array( 'search', $row( 'blog_public', '1' ) ),
			'search engines, no answer' => array( 'search', $row( 'blog_public', '' ) ),
			'no write access'           => array( 'write', $set( Mode::KEY, static fn(): string => 'read' ) ),
			'its pair leads elsewhere'  => array( 'role', $set( AB_MCP_Staging::KEY, static fn( array $is ): array => array( 'pair' => array( 'partner_url' => 'https://other.example.org' ) + $is['pair'] ) + $is ) ),
			'its pair is made by hand'  => array( 'role', $set( AB_MCP_Staging::KEY, static fn( array $is ): array => array( 'pair' => array( 'source' => 'form' ) + $is['pair'] ) + $is ) ),
		);
	}

	private static function loader(): string {
		return self::folder( '/wp-content/mu-plugins/' . Preview::LOADER_FILE );
	}

	/** The copy has its role and does nothing more: this site looks itself, and never takes its word. */
	public function testACopyThatLacksSomethingIsNeverReady(): void {
		$this->reported();
		$set    = self::row( 'ab_mcp_options', 'abs1_' );
		$loader = (string) file_get_contents( self::loader() );
		$key    = Anchor::active( Anchor::stand() )['key_id'];
		foreach ( self::lacks() as $what => list( $missing, $with ) ) {
			$with();
			self::assertSame( array( 'half', 'half' ), array( $this->turn(), $this->turn() ), $what );
			$order = Copy::state();
			self::assertSame( array( 'report', array( $missing ), $key ), array( $order['step'], $order['at']['missing'], $order['at']['key_id'] ), $what );
			self::assertSame( 503, self::ask( '/index.php' )['status'], $what );
			self::set_in_copy( static fn(): array => array( 'again' => $what ) + $set );
			file_put_contents( self::loader(), $loader );
			self::sql( "UPDATE abs1_options SET option_value = '0' WHERE option_name = 'blog_public'" );
		}
		self::assertArrayNotHasKey( 'missing', $this->to( 'open' )['at'] );
	}

	/** This site takes the report right while it looks: its secret goes as the key comes. */
	public function testAReportThatComesWhileThisSiteLooksIsNoPreparationTakenBack(): void {
		$this->stays_silent();
		self::click();
		$this->to( 'report' );
		self::assertSame( 'waits', $this->turn() );
		$this->says = null;
		$came = 0;
		$look = function ( $sql ) use ( &$came ) {
			// Asked once state() has said that this site waits.
			if ( 0 === $came && false !== strpos( (string) $sql, "'ab_mcp_sync_anchor'" ) ) {
				$came = $this->knock();
			}
			return $sql;
		};
		add_filter( 'query', $look );
		try {
			$code = $this->turn();
		} finally {
			remove_filter( 'query', $look );
		}
		self::assertSame( array( 404, 'waits' ), array( $came, $code ) );
		$this->to( 'open' );
	}

	/** The pair of this site is another one by now. */
	public function testACopyWhosePairWasChangedHereIsNotReadyEither(): void {
		$this->reported();
		self::assertIsArray( AB_MCP_Staging::save( 'production', 'https://other.example.org', 'staging', self::admin(), 'form' ) );
		self::assertSame( array( 'withdrawn', 'report' ), array( $this->turn(), Copy::state()['step'] ) );
	}

	public function testWhereTheDatabaseDoesNotAnswerTheOrderWaitsAndGoesOn(): void {
		$this->reported();
		foreach ( array( "FROM `abs1_options` WHERE option_name = 'ab_mcp_options'", "'ab_mcp_sync_anchor'", "'ab_mcp_sync_copy_done'" ) as $part ) {
			$fails = static fn( $sql ) => 0 === strpos( (string) $sql, 'SELECT' ) && false !== strpos( (string) $sql, $part ) ? 'SELECT it_fails' : $sql;
			add_filter( 'query', $fails );
			$quiet = $GLOBALS['wpdb']->suppress_errors( true );
			try {
				self::assertSame( 'waits', $this->turn(), $part );
			} finally {
				$GLOBALS['wpdb']->suppress_errors( $quiet );
				remove_filter( 'query', $fails );
			}
		}
		$this->to( 'open' );
	}

	/* --------------------------------------------------- the whole way */

	/** A web server of this site with two processes, as few as one that can ask itself has: its address. */
	private function two_processes(): string {
		$free = stream_socket_server( 'tcp://127.0.0.1:0' );
		$here = (string) stream_socket_get_name( $free, false );
		fclose( $free );
		$root   = AB_MCP_IT_Sites::docroot( 'a' );
		$log    = dirname( $root ) . '/run/it-two.log';
		$server = proc_open( array( PHP_BINARY, '-d', 'opcache.enable=0', '-d', 'opcache.enable_cli=0', '-S', $here, '-t', $root, __DIR__ . '/bin/router.php' ), array( array( 'file', '/dev/null', 'r' ), array( 'file', $log, 'a' ), array( 'file', $log, 'a' ) ), $pipes, null, array( 'PHP_CLI_SERVER_WORKERS' => '2' ) + getenv() );
		self::assertIsResource( $server );
		$pid          = (int) proc_get_status( $server )['pid'];
		$this->undo[] = static function () use ( $server, $pid, $log ): void {
			exec( "pgrep -P $pid", $workers );
			foreach ( array_merge( array( $pid ), array_map( 'intval', $workers ) ) as $one ) {
				posix_kill( $one, SIGTERM );
			}
			proc_close( $server );
			is_file( $log ) && unlink( $log );
		};
		self::until( static fn(): bool => ! is_wp_error( wp_remote_get( "http://$here/wp-includes/css/buttons.css" ) ), 'the server answers' );
		return "http://$here";
	}

	/**
	 * From the box to the copy that is connected, private and may be changed,
	 * with one request after the other and nothing else; meanwhile visitors
	 * come, and no secret stands where somebody could read it.
	 */
	public function testFromTheClickToTheCopyThatIsReadyNothingElseIsNeeded(): void {
		global $wpdb;
		$here    = $this->two_processes();
		$goes_on = WP_CONTENT_DIR . '/mu-plugins/it-goes-on.php';
		$emptied = dirname( AB_MCP_IT_Sites::docroot( 'a' ) ) . '/run/it-emptied';
		$logs    = array( AB_MCP_IT_Sites::site( 'a' )['debug_log'], dirname( $emptied ) . '/it-two.log' );
		$log     = array_map( static fn( string $file ): int => (int) @filesize( $file ), $logs );
		copy( __DIR__ . '/support/own-copy-goes-on.php', $goes_on );
		$this->has_names( WP_CONTENT_DIR . '/mu-plugins', $here );
		$this->undo[] = static function () use ( $emptied ): void {
			is_file( $emptied ) && unlink( $emptied );
		};
		// This site has names in its addresses, as most have: nobody answers to one that is free.
		self::sql( "UPDATE {$wpdb->options} SET option_value = '/%postname%/' WHERE option_name = 'permalink_structure'" );
		self::sql( "DELETE FROM {$wpdb->options} WHERE option_name = 'rewrite_rules'" );
		wp_cache_flush();
		$was    = array( self::row( 'blog_public' ), sha1_file( ABSPATH . 'wp-config.php' ) );
		$order  = self::click();
		$secret = array( Config::key( $order ) );
		$steps  = array();
		$doors  = array();
		for ( $n = 0; $n < 300; $n++ ) {
			$said = wp_remote_get( $here . '/?it_go=' . self::admin(), array( 'timeout' => 60 ) );
			$text = is_wp_error( $said ) ? $said->get_error_message() : (string) wp_remote_retrieve_body( $said );
			$is   = json_decode( $text, true );
			self::assertIsArray( $is, $text );
			self::assertSame( array( array(), true ), array( $is['seen'], $is['queries'] > 0 && $is['forms'] >= 4 ), 'where a secret stands' );
			self::assertContains( $is['code'], array( '', 'waits' ), $text );
			$steps[ $is['step'] ][] = $is['code'];
			$row                    = self::row( Sync::OPTION_SECRET );
			if ( null !== $row ) {
				$secret[] = $row['secret'];
			}
			clearstatcache();
			foreach ( self::PAGES as $page ) {
				// Until the file is there, this is an address of this site.
				if ( is_file( self::folder( explode( '?', $page )[0] ) ) ) {
					$doors[ (int) wp_remote_retrieve_response_code( wp_remote_get( $here . '/staging' . $page, array( 'timeout' => 60 ) ) ) ][] = $is['step'] . ' ' . $page;
				}
			}
			if ( 'done' === $is['state'] ) {
				break;
			}
			'waits' === $is['code'] && usleep( 300000 );
		}
		wp_cache_flush();
		$order = Copy::state();
		self::assertSame( 'done', $order['state'], (string) wp_json_encode( array( $steps, $order['at'] ) ) );
		self::assertSame( array(), array_diff( array_keys( $doors ), array( 503, 401 ) ), (string) wp_json_encode( array_diff_key( $doors, array( 503 => 0, 401 => 0 ) ) ) );
		self::assertGreaterThan( 4000, $order['figures']['files']['files'], 'every file of this site' );

		// Connected, private, and to be changed.
		$key = Anchor::active( Anchor::stand() )['key_id'];
		self::assertSame( array( self::LIVE . '/staging', $key, 'plain' ), array( $order['figures']['report']['url'], $order['figures']['report']['key_id'], $order['figures']['report']['addresses'] ) );
		self::assertSame( array( 'connected', true ), array( Sync::state()['state'], Arrive::is_partner( $order ) ) );
		$set = self::row( 'ab_mcp_options', 'abs1_' );
		self::assertSame( array( 'staging', self::LIVE, true, Preview::LOCKED, 'full', '0' ), array( $set[ AB_MCP_Staging::KEY ]['role']['value'], $set[ AB_MCP_Staging::KEY ]['pair']['partner_url'], $set[ Preview::KEY ]['on'], $set[ Preview::KEY ]['hash'], $set[ Mode::KEY ], self::row( 'blog_public', 'abs1_' ) ) );
		self::assertFileExists( self::loader() );
		self::assertSame( array( null, null, null ), array( self::preparation(), self::preparation( 'abs1_' ), self::row( Sync::OPTION_MARK, 'abs1_' ) ) );
		self::assertSame( array( 401, 401, 401 ), self::visits() );

		// This site is as it was, and no cache was emptied.
		self::assertSame( $was, array( self::row( 'blog_public' ), sha1_file( ABSPATH . 'wp-config.php' ) ) );
		self::assertSame( array( false, false ), array( Preview::is_on(), is_file( $emptied ) ) );

		// No log of the server has one of the two either.
		foreach ( $logs as $n => $file ) {
			$text = (string) @file_get_contents( $file, false, null, $log[ $n ] );
			foreach ( array_unique( $secret ) as $one ) {
				foreach ( array( $one, bin2hex( $one ), bin2hex( bin2hex( $one ) ) ) as $form ) {
					self::assertFalse( false !== stripos( $text, $form ), basename( $file ) );
				}
			}
		}

		// An AI that is connected there writes there, and only there.
		self::sql( "REPLACE INTO abs1_options ( option_name, option_value, autoload ) SELECT option_name, option_value, autoload FROM {$wpdb->options} WHERE option_name = 'ab_mcp_tokens'" );
		$ai   = array( 'Authorization' => 'Bearer ' . AB_MCP_IT_Sites::credential( 'a', 'mcp_token' ), 'Content-Type' => 'application/json' );
		$call = wp_remote_post( self::address() . '/staging/index.php?rest_route=/alphabridge/v1/mcp', array( 'timeout' => 60, 'headers' => $ai, 'body' => (string) wp_json_encode( array( 'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => array( 'name' => 'wp_create_post', 'arguments' => array( 'title' => 'Written by the AI' ) ) ) ) ) );
		self::assertSame( 200, (int) wp_remote_retrieve_response_code( $call ), substr( (string) wp_remote_retrieve_body( $call ), 0, 400 ) );
		self::assertSame( array( '1', '0' ), array( self::one( "SELECT COUNT(*) FROM abs1_posts WHERE post_title = 'Written by the AI'" ), self::one( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_title = 'Written by the AI'" ) ), substr( (string) wp_remote_retrieve_body( $call ), 0, 400 ) );

		// It keeps its own folder beside the one of this site.
		list( $password ) = WP_Application_Passwords::create_new_application_password( self::admin(), array( 'name' => 'A person' ) );
		self::sql( "INSERT INTO abs1_usermeta ( user_id, meta_key, meta_value ) SELECT user_id, meta_key, meta_value FROM {$wpdb->usermeta} WHERE meta_key = '_application_passwords'" );
		$own = json_decode( self::ask( '/index.php?rest_route=/it/v1/own', array( 'Authorization' => 'Basic ' . base64_encode( AB_MCP_IT_Sites::credential( 'a', 'login' ) . ':' . $password ) ) )['body'], true );
		self::assertIsArray( $own );
		self::assertSame( array( self::beside(), true ), array( dirname( $own['root'] ), is_dir( $own['root'] ) ), $own['root'] );
		self::assertCount( 2, (array) glob( self::beside() . '/*', GLOB_ONLYDIR ) );
		self::assertSame( self::LIVE . "/staging\n", file_get_contents( $emptied ), 'an emptied cache would have been noted' );
	}

	/** Visitors come after every piece of the copy, with the files of this site, and each by itself until all of wp-admin that a visitor can ask for is there; it runs in this process, so none is missed. */
	public function testWhoeverComesMeanwhileNeverComesIn(): void {
		self::click();
		$doors = array();
		$with  = array();
		foreach ( array( 'files' => array( Files::class, 'run' ) ) + $this->workers() as $step => $worker ) {
			$with[ $step ] = static function ( array $order, float $until ) use ( $step, $worker, &$doors ): array {
				$one  = 'rows' === $step || ( 'files' === $step && ! is_dir( self::folder( '/wp-admin/css' ) ) );
				$said = $worker( $order, $one ? 0.0 : $until );
				clearstatcache();
				foreach ( array_merge( array( '/wp-config.php' ), self::PAGES, self::ADMIN ) as $page ) {
					$file = explode( '?', $page )[0];
					// Until its file is there, this is an address of this site. The file with the guard is a page only as long as that stands.
					if ( ! is_file( self::folder( '/' === substr( $file, -1 ) ? $file . 'index.php' : $file ) ) || ( '/wp-config.php' === $page && 'open' === $step ) ) {
						continue;
					}
					$is     = self::ask( $page );
					$status = in_array( $page, self::ADMIN, true ) && 302 === $is['status'] && 0 === strpos( $is['headers']['location'] ?? '', self::LIVE . '/staging/wp-login.php' ) ? 'login' : $is['status'];
					$doors[ $status ][ $step ][ $page ] = true;
				}
				return $said;
			};
		}
		for ( $n = 0; $n < 100 && 'done' !== $this->turn( $with ); $n++ ) {
			self::assertSame( 'waits', Copy::state()['code'] );
			usleep( 100000 );
		}
		self::assertSame( 'done', Copy::state()['state'] );
		self::assertSame( array(), array_diff_key( $doors, array( 401 => 0, 503 => 0, 'login' => 0 ) ), (string) wp_json_encode( $doors ) );
		self::assertSame( array( 'config', 'files', 'report' ), self::sorted( array_keys( $doors[503] ) ) );
		self::assertSame( array_merge( array( '/wp-config.php' ), self::PAGES, self::ADMIN ), array_keys( $doors[503]['report'] ) );
		self::assertSame( array( 'open' => array_fill_keys( self::PAGES, true ) ), $doors[401] );
		self::assertSame( array( 'open' => array_fill_keys( self::ADMIN, true ) ), $doors['login'] );
	}

	/* ------------------------------------------- the request to the copy */

	/** A must-use plugin of the copy, before every other one. */
	private static function in_copy( string $code ): string {
		$file = self::folder( '/wp-content/mu-plugins/000-it.php' );
		file_put_contents( $file, '<?php ' . $code );
		return $file;
	}

	/** Until the order says something else than waits; time goes by between two requests. What it says then. */
	private function goes_by(): string {
		for ( $n = 0; $n < 12; $n++ ) {
			$code = $this->turn();
			if ( 'waits' !== $code ) {
				return $code;
			}
			self::later();
		}
		self::fail( 'The order waits for ever.' );
	}

	/** An answer that did not come from the copy. */
	private static function an_answer( int $status, array $headers = array(), string $body = '' ): array {
		return array( 'headers' => $headers, 'body' => $body, 'response' => array( 'code' => $status, 'message' => '' ), 'cookies' => array(), 'filename' => null );
	}

	/** An answer of the server alone says nothing of the key, and the next request goes as if nothing had been. */
	public function testWhatTheServerAnswersByItselfIsNotYetAndTheOrderGoesOn(): void {
		self::click();
		$this->to( 'report' );
		$calls      = array();
		$this->says = static function ( string $url, array $args ) use ( &$calls ): ?array {
			if ( false === strpos( $url, self::KNOCK ) ) {
				return null;
			}
			$calls[] = (int) $args['timeout'];
			return count( $calls ) < 3 ? self::an_answer( 503 ) : null;
		};
		self::assertSame( array( 'waits', 'waits' ), array( $this->turn(), $this->turn() ) );
		self::assertSame( array( 1 ), $calls, 'one request, and then none for a while' );
		self::later();
		self::assertSame( 'waits', $this->turn() );
		self::later();
		self::assertSame( 'waits', $this->turn() );
		self::assertSame( array( array( 1, 8, 8 ), 0 ), array( $calls, Copy::state()['at']['shut'] ) );
		self::until_it_arrived();
		$this->to( 'open' );
	}

	/** The guard says itself that it took no key; whatever else comes, the copy did not report. Then it begins anew. */
	#[TestWith( array( 'no_knock' ) )]
	#[TestWith( array( 'no_answer' ) )]
	public function testACopyThatNeverReportsStaysShutAndCanBeTriedOnceMore( string $code ): void {
		self::click();
		$this->to( 'report' );
		$calls      = 0;
		$this->says = static function ( string $url, array $args ) use ( $code, &$calls ) {
			if ( false === strpos( $url, self::KNOCK ) ) {
				return null;
			}
			++$calls;
			unset( $args['headers'][ Config::HEADER ] );
			return 'no_knock' === $code ? wp_remote_request( self::address() . substr( $url, strlen( self::LIVE ) ), array( 'reject_unsafe_urls' => false ) + $args ) : new WP_Error( 'http_request_failed', 'No answer.' );
		};
		self::assertSame( array( $code, 5 ), array( $this->goes_by(), $calls ) );
		self::assertSame( array( 'connected' !== Sync::state()['state'], array( 503, 503, 503 ) ), array( true, self::visits() ) );
		$this->says = null;
		self::assertSame( 'waits', $this->turn() );
		self::until_it_arrived();
		$this->to( 'open' );
	}

	/** Where the request of the copy ends, by what it was about to write. */
	public static function ends_of_the_copy(): array {
		return array(
			'before its role'                    => array( '"role".*"ab_mcp_options"', 'used' ),
			'after its role, before private'     => array( 's:6:"source";s:4:"copy";s:4:"turn".*"ab_mcp_options"', 'open' ),
			'after private, before write access' => array( 's:12:"staging_copy".*"ab_mcp_options"', 'open' ),
			'after write access, before the end' => array( 'INSERT.*"ab_mcp_mode_history"', 'open' ),
		);
	}

	/** This site took a key from the copy, whatever became of the copy: the order holds which one, and is not ready. */
	#[DataProvider( 'ends_of_the_copy' )]
	public function testACopyWhoseRequestEndsOnItsWayIsNotReadyAndGoesOnWhereItCan( string $about, string $then ): void {
		self::click();
		$this->to( 'report' );
		$flag = self::folder( '/it-ends' );
		touch( $flag );
		self::in_copy( 'add_filter( "query", static function ( $sql ) { if ( is_file( ' . var_export( $flag, true ) . ' ) && preg_match( ' . var_export( '/' . $about . '/s', true ) . ', str_replace( "\'", "\"", stripslashes( $sql ) ) ) ) { unlink( ' . var_export( $flag, true ) . ' ); exit; } return $sql; } );' );
		self::assertSame( 'waits', $this->turn() );
		self::until( static fn(): bool => ! file_exists( $flag ), 'the request of the copy ended' );
		clearstatcache();
		self::assertSame( 'connected', Sync::state()['state'], 'this site has its key' );
		self::assertSame( 'waits', $this->turn() );
		$key = Anchor::active( Anchor::stand() )['key_id'];
		self::assertSame( array( $key, 'report', array( 503, 503, 503 ) ), array( Copy::state()['at']['key_id'], Copy::state()['step'], self::visits() ) );

		self::later();
		self::assertSame( 'waits', $this->turn() );
		if ( 'used' === $then ) {
			self::until( static fn(): bool => isset( self::row( Sync::OPTION_MARK, 'abs1_' )['word'] ), 'the copy knows that its report came' );
			self::assertSame( array( 'used', 'used' ), array( $this->turn(), $this->turn() ) );
			self::assertSame( array( $key, 'report', array( 503, 503, 503 ) ), array( Copy::state()['at']['key_id'], Copy::state()['step'], self::visits() ) );
			return;
		}
		self::until_it_arrived();
		self::assertSame( $key, $this->to( $then )['figures']['report']['key_id'] );
	}

	/** What keeps visitors out where WordPress loads no plugin cannot be written there, or search engines may come: the copy has its role and stays shut. */
	#[TestWith( array( 'loader' ) )]
	#[TestWith( array( 'search' ) )]
	public function testACopyThatCannotGetWhatItNeedsStaysShut( string $missing ): void {
		if ( 'loader' === $missing && 0 === posix_geteuid() ) {
			self::markTestSkipped( 'This account may write everywhere.' );
		}
		self::click();
		$this->to( 'report' );
		$dir = self::folder( '/wp-content/mu-plugins' );
		if ( 'loader' === $missing ) {
			chmod( $dir, 0555 );
			$this->undo[] = static fn() => chmod( $dir, 0755 );
		} else {
			self::in_copy( 'add_filter( "pre_update_option_blog_public", static fn() => "1" );' );
		}
		self::assertSame( 'waits', $this->turn() );
		self::until( static fn(): bool => 'staging' === ( self::row( 'ab_mcp_options', 'abs1_' )[ AB_MCP_Staging::KEY ]['role']['value'] ?? '' ), 'the copy has its role' );
		sleep( 1 );
		self::assertSame( 'half', $this->goes_by() );
		$order = Copy::state();
		self::assertContains( $missing, $order['at']['missing'] );
		self::assertSame( array( 'report', Anchor::active( Anchor::stand() )['key_id'], array( 503, 503, 503 ) ), array( $order['step'], $order['at']['key_id'], self::visits() ) );
	}

	/* ------------------------------------------------------- the opening */

	/** The order at the step open. */
	private function at_open(): array {
		$this->reported();
		return $this->to( 'open' );
	}

	public static function open_doors(): array {
		return array(
			'the page is there for everybody' => array( 'if ( ! isset( $_GET["rest_route"] ) ) { exit( "Hello" ); }' ),
			'an error of the server'          => array( 'http_response_code( 500 ); exit;' ),
			'the door of somebody else'       => array( 'http_response_code( 401 ); exit;' ),
			'only the REST API is open, where the plugins load' => array( 'if ( "/wp/v2/posts" === ( $_GET["rest_route"] ?? "" ) && false === strpos( $_SERVER["SCRIPT_NAME"], "wp-activate" ) ) { header( "Content-Type: application/json" ); exit( "[]" ); }' ),
			'only the REST API is open, where no plugin loads' => array( 'if ( false !== strpos( $_SERVER["SCRIPT_NAME"], "wp-activate" ) ) { header( "Content-Type: application/json" ); exit( "[]" ); }' ),
			'the REST API gives an error'     => array( 'if ( false !== strpos( $_SERVER["SCRIPT_NAME"], "wp-activate" ) ) { http_response_code( 401 ); header( "Content-Type: application/json" ); exit( "{\"code\":\"rest_forbidden\"}" ); }' ),
		);
	}

	/** With the key of this site the copy does not answer as it must answer a visitor. */
	#[DataProvider( 'open_doors' )]
	public function testTheGuardStaysUntilTheCopyHasShownThatItKeepsVisitorsOut( string $answers ): void {
		$this->at_open();
		$file  = self::in_copy( $answers );
		$bytes = file_get_contents( self::folder( '/wp-config.php' ) );
		self::assertSame( array( 'waits', 'waits', 'waits', 'waits', 'guard' ), array( $this->turn(), $this->turn(), $this->turn(), $this->turn(), $this->turn() ) );
		self::assertTrue( $bytes === file_get_contents( self::folder( '/wp-config.php' ) ), 'byte for byte' );
		self::assertSame( array( 'open', array( 503, 503, 503 ) ), array( Copy::state()['step'], self::visits() ) );
		unlink( $file );
		self::assertSame( array( 'done', array( 401, 401, 401 ) ), array( $this->turn(), self::visits() ) );
	}

	/** A right answer that is not one of this copy proves nothing: one this site kept of an earlier copy at the same address. */
	public function testAnAnswerOfAnotherCopyOpensNothingAndEndsNothing(): void {
		$this->at_open();
		$bytes      = file_get_contents( self::folder( '/wp-config.php' ) );
		$kept       = self::an_answer( 401, array( Preview::MARK_HEADER => Preview::MARK ), '{"code":"ab_mcp_preview_protected"}' );
		$this->says = static fn(): array => $kept;
		self::assertSame( array( 'waits', 'waits', 'waits', 'waits', 'guard' ), array( $this->turn(), $this->turn(), $this->turn(), $this->turn(), $this->turn() ) );
		self::assertTrue( $bytes === file_get_contents( self::folder( '/wp-config.php' ) ), 'byte for byte' );
		self::assertSame( array( 503, 503, 503 ), self::visits() );
		// The copy has shown it; what a visitor gets is one of the earlier copy still.
		$this->says = static fn( string $url, array $args ): ?array => isset( $args['headers'][ Config::HEADER ] ) ? null : $kept;
		self::assertSame( array( 'waits', array( 401, 401, 401 ) ), array( $this->turn(), self::visits() ) );
		$this->says = null;
		self::assertSame( 'done', $this->turn() );
	}

	/** The pair was ended on this site meanwhile: no copy of somebody else gets open. */
	public function testTheGuardStaysWhereTheCopyIsNotThePartnerOfThisSiteAnyMore(): void {
		$this->at_open();
		self::assertIsArray( AB_MCP_Staging::save( 'production', 'https://other.example.org', 'staging', self::admin(), 'form' ) );
		self::assertSame( array( 'withdrawn', array( 503, 503, 503 ) ), array( $this->turn(), self::visits() ) );
	}

	/** The request ends right after the guard went. */
	public function testARequestThatEndsAfterTheGuardWentLeavesAPrivateCopy(): void {
		$order = $this->at_open();
		$went  = null;
		$this->turn( array( 'open' => static function ( array $order ) use ( &$went ): array {
			$went = Config::open( $order );
			throw new RuntimeException( 'The request ends.' );
		} ) );
		self::assertSame( array( '', array( 401, 401, 401 ) ), array( $went, self::visits() ) );
		self::put( static fn( array $is ): array => array( 'until' => time() - 1 ) + $is );
		self::assertSame( array( 'expired', array( 401, 401, 401 ) ), array( $this->turn(), self::visits() ) );
		self::put( static fn( array $is ): array => array( 'until' => $order['until'] ) + $is );
		self::assertSame( 'done', $this->turn() );
	}

	/** After that the pair of this site does not read for a moment, and then is another one. */
	public function testACopyThatIsOpenAndNotThePartnerOfThisSiteAnyMoreIsNeverDone(): void {
		$order = $this->at_open();
		$this->turn( array( 'open' => static function ( array $order ): array {
			self::assertSame( '', Config::open( $order ) );
			throw new RuntimeException( 'The request ends.' );
		} ) );
		self::assertSame( array( 'error', array( 401, 401, 401 ) ), array( Copy::state()['code'], self::visits() ) );
		$fails = static fn( $sql ) => 0 === strpos( (string) $sql, 'SELECT' ) && false !== strpos( (string) $sql, "'ab_mcp_sync_anchor'" ) ? 'SELECT it_fails' : $sql;
		add_filter( 'query', $fails );
		$quiet = $GLOBALS['wpdb']->suppress_errors( true );
		try {
			self::assertSame( 'waits', $this->turn() );
		} finally {
			$GLOBALS['wpdb']->suppress_errors( $quiet );
			remove_filter( 'query', $fails );
		}
		self::assertIsArray( AB_MCP_Staging::save( 'production', 'https://other.example.org', 'staging', self::admin(), 'form' ) );
		self::assertSame( array( 'withdrawn', 'withdrawn', 'open' ), array( $this->turn(), $this->turn(), Copy::state()['step'] ) );
		self::assertSame( $order['id'], Copy::state()['id'] );
	}

	/** A server that keeps the file with the guard for a while still shuts a visitor out. */
	public function testWhereAVisitorStillGetsTheOldAnswerTheOrderIsNotDone(): void {
		$this->at_open();
		$old        = 2;
		$this->says = static function ( string $url, array $args ) use ( &$old ): ?array {
			return isset( $args['headers'][ Config::HEADER ] ) || --$old < 0 ? null : self::an_answer( 503, array( 'x-ab-mcp-copy' => 'closed' ) );
		};
		self::assertSame( array( 'waits', 'waits', 'done' ), array( $this->turn(), $this->turn(), $this->turn() ) );
		self::assertSame( array( 401, 401, 401 ), self::visits() );
	}

	/* ------------------------------------------------------ the switches */

	/** What somebody switched off here is off there and everything else on; what was off by the rule of an old version was nobody's decision. */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testWhatIsSwitchedOffHereIsOffInTheCopy( bool $legacy ): void {
		$tools     = array( 'wp_delete_post' => false, 'wp_list_users' => false );
		$abilities = array( 'example/order-pizza' );
		update_option( 'ab_mcp_tool_state', $tools );
		update_option( 'ab_mcp_pro_abilities_off', $abilities );
		AB_MCP_Settings::set( AB_MCP_Settings::KEY_LEGACY_SWITCHES, $legacy );
		self::click();
		$this->to( 'report' );
		// What AlphaBridge MCP Pro does where write access goes on.
		self::in_copy( 'add_action( "ab_mcp_reset_switches", static fn() => update_option( "ab_mcp_pro_abilities_off", array() ) );' );
		self::assertSame( 'waits', $this->turn() );
		self::until_it_arrived();
		$this->to( 'open' );
		self::assertSame( array( $legacy ? null : $tools, $abilities ), array( self::row( 'ab_mcp_tool_state', 'abs1_' ), self::row( 'ab_mcp_pro_abilities_off', 'abs1_' ) ) );
		$set = self::row( 'ab_mcp_options', 'abs1_' );
		self::assertSame( array( 'full', false ), array( $set[ Mode::KEY ], $set[ AB_MCP_Settings::KEY_LEGACY_SWITCHES ] ?? false ) );
		$log = serialize( self::row( 'ab_mcp_audit', 'abs1_' ) );
		self::assertSame( array( true, false ), array( false !== strpos( $log, 'switches as on the live site' ), false !== strpos( $log, 'every switch on' ) ), $log );
		self::assertSame( array( $tools, $abilities, $legacy ), array( get_option( 'ab_mcp_tool_state' ), get_option( 'ab_mcp_pro_abilities_off' ), (bool) AB_MCP_Settings::get( AB_MCP_Settings::KEY_LEGACY_SWITCHES ) ), 'here nothing changed' );
	}
}
