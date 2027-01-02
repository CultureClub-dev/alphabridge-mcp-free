<?php
/**
 * A staging copy this site makes of itself gets ready by itself, from the box
 * a person ticked to the copy that is connected, private and may be changed
 * (AB_MCP_Own_Copy_Arrive): with two WordPress in one database, the copy in a
 * folder of this site, over HTTP, both under a public https name
 * (support/https-names.php).
 *
 * The order runs in this process, and the WordPress of its copy is mostly
 * links.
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

require_once __DIR__ . '/support/trait-own-copy-stands.php';
require_once AB_MCP_DIR . 'includes/copy/class-own-copy-arrive.php';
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
		$this->has_names( WP_CONTENT_DIR . '/mu-plugins', self::LIVE );
		foreach ( array( 'option_home', 'option_siteurl' ) as $hook ) {
			$this->filter( $hook, static fn(): string => self::LIVE );
		}
		$this->filter( 'ab_mcp_outbound_addresses', static fn(): array => array( '93.184.215.14' ) );
		$here = self::address();
		$goes = static function ( $answer, $args, $url ) use ( $here ) {
			return 0 === strpos( $url, self::LIVE . '/' ) ? wp_remote_request( $here . substr( $url, strlen( self::LIVE ) ), array( 'reject_unsafe_urls' => false ) + $args ) : $answer;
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

	/** A must-use plugin of the WordPress with this folder for it: its name, and that both are on the web. */
	private function has_names( string $dir, string $name ): void {
		$made = ! is_dir( $dir ) && mkdir( $dir, 0755, true );
		file_put_contents( $dir . '/it-names.php', '<?php $ab_it_names = ' . var_export( array( self::LIVE => self::address() ), true ) . '; $ab_it_name = ' . var_export( $name, true ) . '; require ' . var_export( __DIR__ . '/support/https-names.php', true ) . ';' );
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
				$this->has_names( self::folder( '/wp-content/mu-plugins' ), self::LIVE . '/staging' );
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

	/** What of at is new, as somebody had it stored. */
	private static function put_at( callable $with ): void {
		global $wpdb;
		$order       = Copy::state();
		$order['at'] = $with( $order['at'] );
		self::assertSame( 1, $wpdb->update( $wpdb->options, array( 'option_value' => json_encode( $order ) ), array( 'option_name' => Copy::OPTION ) ) );
		wp_cache_flush();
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
		$status = self::ask( '/index.php?rest_route=/alphabridge/v1/staging-copy', self::key() )['status'];
		wp_cache_flush();
		return $status;
	}

	/** What the settings of AlphaBridge in the copy say from now on. */
	private static function set_in_copy( callable $with ): void {
		self::assertSame( 1, $GLOBALS['wpdb']->update( 'abs1_options', array( 'option_value' => serialize( $with( self::row( 'ab_mcp_options', 'abs1_' ) ) ) ), array( 'option_name' => 'ab_mcp_options' ) ) );
	}

	/** The order, with a copy that reported and did all it does by itself. */
	private function reported(): array {
		self::click();
		$this->to( 'report' );
		self::assertSame( 'waits', $this->turn() );
		self::assertSame( 404, $this->knock() );
		return Copy::state();
	}

	/** The secret is no row the tables bring along; the mark and the agreement are. */
	public function testTheSecretGoesToTheCopyByItselfAndOnlyOnce(): void {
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
		self::click();
		$this->to( 'report' );
		$secret = self::row( Sync::OPTION_SECRET )['secret'];
		$broken = 0;
		$breaks = static function ( $sql ) use ( &$broken ) {
			if ( 1 === preg_match( '/^PREPARE .*INSERT IGNORE/s', (string) $sql ) ) {
				++$broken;
				return str_replace( ' VALUES ', ' VALUE IT_FAILS ', (string) $sql );
			}
			return $sql;
		};
		$kept   = count( (array) $EZSQL_ERROR );
		add_filter( 'query', $breaks );
		$code = $this->turn();
		remove_filter( 'query', $breaks );
		self::assertSame( array( 'write', 1, $kept ), array( $code, $broken, count( (array) $EZSQL_ERROR ) ) );
		$text = serialize( array( $EZSQL_ERROR, $wpdb->last_query, $wpdb->last_error, $wpdb->func_call, Copy::state() ) );
		foreach ( array( $secret, bin2hex( $secret ), bin2hex( bin2hex( $secret ) ) ) as $n => $form ) {
			self::assertFalse( false !== stripos( $text, $form ), (string) $n );
		}
		self::assertSame( 'waits', $this->turn() );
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
		self::click();
		$this->to( 'report' );
		self::assertSame( 'waits', $this->turn() );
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
}
