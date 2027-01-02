<?php
/**
 * A staging copy this site made of itself goes again (AB_MCP_Own_Copy::remove()),
 * on a real database: its order goes on to the end whatever request dies, its
 * tables go only with the badge of this order, and the order goes last. What
 * belongs to somebody else stays: another site in the same database that
 * holds the same order, tables without the badge, another WordPress.
 *
 * After every case all the other tables of the database are as they were
 * before it (live() of OwnCopyHelpers), those of both sites.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Sites;
use AB_MCP_Own_Copy as Copy;
use AB_MCP_Own_Copy_Db as Db;
use AB_MCP_Own_Copy_Forward as Forward;
use AB_MCP_Put_Live;
use AB_MCP_Staging;
use AB_MCP_Sync_Copy;
use AB_MCP_Sync_Order;
use AB_MCP_Sync_Pickup;
use AB_MCP_Transfer_All;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use RuntimeException;

require_once __DIR__ . '/support/trait-own-copy-helpers.php';
require_once AB_MCP_DIR . 'includes/class-transfer-all.php';
require_once AB_MCP_DIR . 'includes/class-put-live.php';
require_once AB_MCP_DIR . 'includes/copy/class-own-copy-forward.php';
require_once AB_MCP_DIR . 'includes/copy/class-own-copy-remove.php';

final class OwnCopyRemoveTest extends TestCase {

	use OwnCopyHelpers {
		setUp as private begins;
		tearDown as private ends;
	}

	/** @var array All tables but those of a copy, before the case. */
	private $site = array();

	/** The order of somebody else. */
	private const OTHER = '0123456789abcdef0123456789abcdef';

	private const GONE = array( 'state' => 'gone', 'code' => '', 'left' => array(), 'table' => '' );

	protected function setUp(): void {
		$this->begins();
		$this->site = self::live( 'abs' );
	}

	protected function tearDown(): void {
		$this->ends();
		self::assertSame( $this->site, self::live( 'abs' ), 'this site is as it was' );
	}

	public static function tearDownAfterClass(): void {
		AB_MCP_IT_Sites::reset( 'b' );
	}

	/* ------------------------------------------------------------ helpers */

	/** The copy is there with all its tables, and its order is done. */
	private static function there(): array {
		self::at_rows();
		$done = static fn(): array => array( 'done' => true, 'at' => array(), 'code' => '' );
		self::assertSame( 'done', Copy::go_on( Copy::state()['id'], array_fill_keys( Copy::STEPS, $done ) )['state'] );
		return Copy::state();
	}

	private static function remove( ?string $id = null ): array {
		return Copy::remove( $id ?? Copy::state()['id'] );
	}

	/** remove() in a request whose time is over as it begins. */
	private static function remove_late(): array {
		$id = Copy::state()['id'];
		return array_merge( self::GONE, ( new ReflectionMethod( Copy::class, 'alone' ) )->invoke( null, static fn() => ( new ReflectionMethod( Copy::class, 'takes_away' ) )->invoke( null, $id, 0.0 ) ) );
	}

	/** The row of the order, past the classes under test. */
	private static function row(): ?string {
		return AB_MCP_IT_Sites::option_row( 'a', Copy::OPTION )['option_value'] ?? null;
	}

	/** The row with other values, as if it had been stored so. */
	private static function put( array $values ): string {
		$row = (string) json_encode( array_merge( json_decode( (string) self::row(), true ), $values ) );
		self::assertSame( 1, $GLOBALS['wpdb']->update( $GLOBALS['wpdb']->options, array( 'option_value' => $row ), array( 'option_name' => Copy::OPTION ) ) );
		return $row;
	}

	/** An option of this site for the time of the case. */
	private function option( string $name, $value ): void {
		$was          = get_option( $name, null );
		$this->undo[] = static function () use ( $name, $was ): void {
			null === $was ? delete_option( $name ) : update_option( $name, $was );
		};
		update_option( $name, $value, false );
	}

	/** This request is one of site B, which holds this row as its order. */
	private static function on_b( string $row, callable $run ) {
		global $wpdb;
		$own = $wpdb->prefix;
		try {
			$wpdb->set_prefix( AB_MCP_IT_Sites::prefix( 'b' ) );
			wp_cache_flush();
			$wpdb->delete( $wpdb->options, array( 'option_name' => Copy::OPTION ) );
			self::assertSame( 1, $wpdb->insert( $wpdb->options, array( 'option_name' => Copy::OPTION, 'option_value' => $row, 'autoload' => 'off' ) ) );
			return $run();
		} finally {
			$wpdb->set_prefix( $own );
			wp_cache_flush();
		}
	}

	/** A request that dies as it stores the order, the piece before that done. */
	private function dies( callable $when ): void {
		$this->filter( 'query', static function ( string $sql ) use ( $when ): string {
			if ( 1 === preg_match( '/^(?:UPDATE|DELETE FROM) .*' . Copy::OPTION . '\b/s', $sql ) && $when() ) {
				throw new RuntimeException( 'The request ends here.' );
			}
			return $sql;
		} );
	}

	/* ----------------------------------------------------- the copy goes */

	public function testTheWholeCopyGoesAndLiveStaysAsItIs(): void {
		$before = self::live();
		$order  = self::there();
		self::assertSame( hash( 'sha256', $GLOBALS['wpdb']->prefix ), $order['of'] );
		self::assertGreaterThan( 12, count( self::names( 'abs1_' ) ) );
		self::assertSame( self::GONE, self::remove() );
		self::assertSame( array(), self::names( 'abs' ) );
		self::assertNull( self::row() );
		self::assertSame( $before, self::live() );
		self::assertSame( array( 'state' => 'running', 'code' => '' ), Copy::begin() );
		self::assertSame( 'abs1_', Copy::state()['prefix'] );
		self::assertNotSame( $order['id'], Copy::state()['id'] );
	}

	/** Every second request dies after its piece and before that is stored. */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testEachRequestTakesATableAndOneThatDiesLosesNothing( bool $dies ): void {
		$before = self::live();
		self::there();
		$dead = false;
		if ( $dies ) {
			$this->dies( static function () use ( &$dead ): bool {
				$dead = ! $dead;
				return $dead;
			} );
		}
		$said  = array( 'state' => 'going' );
		$all   = count( self::names( 'abs1_' ) );
		$calls = 0;
		while ( 'gone' !== $said['state'] ) {
			$had = count( self::names( 'abs1_' ) );
			try {
				$said = self::remove_late();
				self::assertSame( '', $said['code'] );
			} catch ( RuntimeException $e ) {
				self::assertSame( 'The request ends here.', $e->getMessage() );
			}
			self::assertLessThanOrEqual( 1, $had - count( self::names( 'abs1_' ) ), 'one table a request where its time is over' );
			self::assertFalse( Copy::holds() );
			self::assertLessThan( 200, ++$calls );
		}
		self::assertSame( self::GONE, $said );
		if ( ! $dies ) {
			self::assertSame( $all + count( Copy::GOES ) - 1, $calls, 'one table a request, and one request for each other step' );
		}
		self::assertSame( array( array(), null ), array( self::names( 'abs' ), self::row() ) );
		self::assertSame( $before, self::live() );
	}

	public function testARequestThatDiesBeforeTheOrderIsGoingChangesNothing(): void {
		$order = self::there();
		$all   = self::live( 'none' );
		$dead  = true;
		$this->dies( static function () use ( &$dead ): bool {
			return $dead;
		} );
		try {
			self::remove();
			self::fail( 'It did not die.' );
		} catch ( RuntimeException $e ) {
			self::assertSame( $order, Copy::state() );
		}
		self::assertSame( $all, self::live( 'none' ) );
		$dead = false;
		self::assertSame( self::GONE, self::remove() );
	}

	public function testACopyThatGoesIsNotBuiltOnAndADayIsNoLimitForIt(): void {
		self::there();
		self::put( array( 'step' => 'report', 'at' => array( 'key_id' => 'a key', 'start' => 'a start', 'n' => 3 ), 'state' => 'stopped', 'code' => 'half' ) );
		self::assertSame( array( 'going', '' ), array( self::remove_late()['state'], self::remove_late()['code'] ) );
		$order = Copy::state();
		self::assertSame( array( 'report', array( 'key_id' => 'a key', 'start' => 'a start' ) ), array( $order['from'], $order['at'] ), 'what is asked for later stays with it' );
		self::assertArrayHasKey( 'rows', $order['figures'] );
		$row = self::put( array( 'began' => 1, 'until' => 2 ) );
		self::assertSame( array( 'state' => 'going', 'code' => 'going' ), Copy::go_on( $order['id'], array_fill_keys( Copy::STEPS, static fn() => self::fail( 'Nothing is built.' ) ) ) );
		self::assertSame( array( 'state' => 'going', 'code' => 'going' ), Copy::begin() );
		self::assertSame( $row, self::row() );
		self::assertSame( self::GONE, self::remove() );
		self::assertSame( array(), self::names( 'abs' ) );
	}

	/** An order that got no further than this goes too. */
	#[TestWith( array( 'check' ) )]
	#[TestWith( array( 'tables' ) )]
	#[TestWith( array( 'rows' ) )]
	public function testAnUnfinishedCopyGoes( string $step ): void {
		$before = self::live();
		'check' === $step ? Copy::begin() : ( 'tables' === $step ? self::at_tables() : self::at_rows() );
		self::assertSame( $step, Copy::state()['step'] );
		self::put( array( 'began' => 1, 'until' => 2 ) );
		self::assertSame( self::GONE, self::remove() );
		self::assertSame( array( array(), null ), array( self::names( 'abs' ), self::row() ) );
		self::assertSame( $before, self::live() );
	}

	/* ------------------------------------------------- another one's copy */

	/** A plugin made another site of this one in the same database: it has the same order, maybe with its own address. */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testASiteThatHoldsTheOrderOfAnotherOneLeavesItsCopyAlone( bool $address ): void {
		$order = self::there();
		$row   = (string) self::row();
		if ( $address ) {
			$row = (string) json_encode( array( 'url' => AB_MCP_IT_Sites::url( 'b' ) . '/staging' ) + json_decode( $row, true ) );
		}
		foreach ( array( array(), array( 'state' => 'running', 'step' => 'rows' ), array( 'state' => 'going', 'step' => 'tables', 'from' => 'report' ) ) as $as ) {
			$row    = (string) json_encode( array_merge( json_decode( $row, true ), $as ) );
			$before = self::live( 'none' );
			$said   = self::on_b( $row, static function () use ( $order, $row ): array {
				$asked = array(
					Copy::remove( $order['id'] )['code'],
					Copy::go_on( $order['id'], array_fill_keys( Copy::STEPS, static fn() => self::fail( 'Nothing is built.' ) ) )['code'],
				);
				self::assertSame( $row, AB_MCP_IT_Sites::option_row( 'b', Copy::OPTION )['option_value'] );
				$GLOBALS['wpdb']->delete( $GLOBALS['wpdb']->options, array( 'option_name' => Copy::OPTION ) );
				return $asked;
			} );
			self::assertSame( array( 'other_site', 'other_site' ), $said );
			$after = self::live( 'none' );
			unset( $before[ AB_MCP_IT_Sites::table( 'b', 'options' ) ], $after[ AB_MCP_IT_Sites::table( 'b', 'options' ) ] );
			self::assertSame( $before, $after );
		}
		self::assertSame( $order, Copy::state() );
	}

	public function testASiteThatHoldsTheOrderOfAnotherOneMakesACopyOfItsOwn(): void {
		$order  = self::there();
		$before = self::live( 'none' );
		$new    = self::on_b( (string) self::row(), static function (): array {
			self::assertSame( array( 'state' => 'running', 'code' => '' ), Copy::begin() );
			$new = Copy::state();
			$GLOBALS['wpdb']->delete( $GLOBALS['wpdb']->options, array( 'option_name' => Copy::OPTION ) );
			return $new;
		} );
		self::assertSame( array( 'abs2_', 'check', hash( 'sha256', AB_MCP_IT_Sites::prefix( 'b' ) ) ), array( $new['prefix'], $new['step'], $new['of'] ) );
		self::assertNotSame( $order['id'], $new['id'] );
		self::assertSame( $order, Copy::state() );
		$after = self::live( 'none' );
		unset( $before[ AB_MCP_IT_Sites::table( 'b', 'options' ) ], $after[ AB_MCP_IT_Sites::table( 'b', 'options' ) ] );
		self::assertSame( $before, $after );
	}

	#[TestWith( array( true ) )]
	#[TestWith( array( false ) )]
	public function testASiteThatIsAStagingCopyItselfTouchesNone( bool $by_role ): void {
		$order = self::there();
		$this->option( 'ab_mcp_options', get_option( 'ab_mcp_options' ) );
		if ( $by_role ) {
			// The role brings a key with it.
			$this->undo[] = static fn() => array_map( 'delete_option', array( 'ab_mcp_sync_secret', 'ab_mcp_sync_mac', 'ab_mcp_sync_source' ) );
			self::assertIsArray( AB_MCP_Staging::save( 'staging', '', null, get_current_user_id(), AB_MCP_Staging::SOURCE_FORM ) );
		} else {
			$this->option( AB_MCP_Sync_Copy::OPTION_MARK, array( 'origin' => bin2hex( 'https://live.example.org' ), 'until' => time() + 100 ) );
		}
		$before = self::live( 'none' );
		self::assertSame( array( 'state' => '', 'code' => 'other_site', 'left' => array(), 'table' => '' ), self::remove() );
		self::assertSame( 'other_site', Copy::go_on( $order['id'], array_fill_keys( Copy::STEPS, static fn() => self::fail( 'Nothing is built.' ) ) )['code'] );
		self::assertSame( array( 'state' => 'done', 'code' => 'there' ), Copy::begin(), 'its order is not replaced' );
		self::assertSame( $order, Copy::state() );
		self::assertSame( $before, self::live( 'none' ) );
	}

	/** It would be an order nobody can go on with: a site that is a staging copy itself does nothing with one. */
	public function testASiteThatIsAStagingCopyItselfBeginsNone(): void {
		self::assertNull( self::row() );
		$this->option( AB_MCP_Sync_Copy::OPTION_MARK, array( 'origin' => bin2hex( 'https://live.example.org' ), 'until' => time() + 100 ) );
		self::assertSame( array( 'state' => '', 'code' => 'is_copy' ), Copy::begin() );
		self::assertNull( self::row() );
	}

	/** Nothing without the badge of this order goes; the order does. */
	#[TestWith( array( null ) )]
	#[TestWith( array( self::OTHER ) )]
	public function testTablesWithoutTheBadgeOfTheOrderStay( ?string $badge ): void {
		self::there();
		self::sql( 'DROP TABLE abs1_' . Db::BADGE );
		if ( null !== $badge ) {
			self::sql( 'CREATE TABLE abs1_' . Db::BADGE . " ( id INT NOT NULL PRIMARY KEY ) COMMENT='$badge'" );
		}
		$before = self::live( 'none' );
		self::assertSame( array_merge( self::GONE, array( 'left' => array( 'tables' ) ) ), self::remove() );
		self::assertSame( $before, self::live( 'none' ) );
		self::assertNull( self::row() );
		self::assertSame( 'running', Copy::begin()['state'] );
		self::assertSame( 'abs2_', Copy::state()['prefix'] );
	}

	/** The name of a table in capitals is none of the copy's: it stays, and the answer says so. */
	public function testWhatStandsUnderThePrefixAtTheEndIsSaid(): void {
		self::there();
		$this->undo[] = static fn() => self::sql( 'DROP TABLE IF EXISTS ABS1_Plugin' );
		self::sql( 'CREATE TABLE ABS1_Plugin ( id INT NOT NULL PRIMARY KEY )' );
		if ( array( 'ABS1_Plugin' ) !== self::names( 'ABS1_' ) ) {
			self::markTestSkipped( 'This server keeps the names of tables in small letters.' );
		}
		self::assertSame( array_merge( self::GONE, array( 'left' => array( 'tables' ) ) ), self::remove() );
		self::assertSame( array( 'ABS1_Plugin' ), self::names( 'ABS1_' ) );
		self::assertSame( array(), self::names( 'abs' ) );
	}

	/** Somebody puts a table there while they go: this request takes none it did not see at its beginning. */
	public function testATableThatComesWhileTheyGoIsLeftAlone(): void {
		self::there();
		self::sql( 'CREATE TABLE abs1_a_parent ( id INT NOT NULL PRIMARY KEY ) ENGINE=InnoDB' );
		self::sql( 'CREATE TABLE abs1_b_child ( id INT NOT NULL PRIMARY KEY, parent_id INT, CONSTRAINT it_of FOREIGN KEY (parent_id) REFERENCES abs1_a_parent (id) ) ENGINE=InnoDB' );
		$this->undo[] = static fn() => self::sql( 'DROP TABLE IF EXISTS abs1_shop_orders, abs1_b_child, abs1_a_parent' );
		$came         = false;
		$this->filter( 'query', static function ( string $sql ) use ( &$came ): string {
			if ( ! $came && false !== strpos( $sql, 'DROP TABLE IF EXISTS `abs1_users`' ) ) {
				$came = true;
				self::sql( 'CREATE TABLE abs1_shop_orders ( id INT NOT NULL PRIMARY KEY )' );
			}
			return $sql;
		} );
		self::assertSame( array( 'state' => 'going', 'code' => 'drop', 'left' => array(), 'table' => 'abs1_shop_orders' ), self::remove() );
		self::assertContains( 'abs1_shop_orders', self::names( 'abs' ) );
		self::assertContains( 'abs1_' . Db::BADGE, self::names( 'abs' ) );
	}

	public function testTablesSomebodyRemovedByHandAreNoReasonToStop(): void {
		$before = self::live();
		self::there();
		foreach ( self::names( 'abs1_' ) as $table ) {
			self::sql( "DROP TABLE `$table`" );
		}
		$this->table( 'abs10_posts' );
		$this->table( 'abs10_' . Db::BADGE, "( id INT NOT NULL PRIMARY KEY ) COMMENT='" . Copy::state()['id'] . "'" );
		self::assertSame( self::GONE, self::remove() );
		self::assertSame( array( 'abs10_' . Db::BADGE, 'abs10_posts' ), self::names( 'abs' ) );
		self::assertSame( $before, self::live( 'abs10_' ) );
	}

	/* --------------------------------------------- the question before it */

	public function testAnotherWordPressUnderThePrefixStopsItBeforeAnythingIsStored(): void {
		self::there();
		foreach ( array( 'options', 'posts', 'term_taxonomy' ) as $name ) {
			$this->table( 'abs1_shop_' . $name );
		}
		$row    = self::row();
		$before = self::live( 'none' );
		self::assertSame( array( 'state' => 'done', 'code' => 'outside', 'left' => array(), 'table' => 'abs1_shop_options' ), self::remove() );
		self::assertSame( array( $row, $before ), array( self::row(), self::live( 'none' ) ) );
	}

	public function testADatabaseThatDoesNotAnswerStopsItBeforeAnythingIsStored(): void {
		self::there();
		$row = self::row();
		$this->filter( 'query', static fn( string $sql ): string => false !== strpos( $sql, 'information_schema' ) ? 'This is no statement' : $sql );
		self::assertSame( array( 'done', 'unread' ), array( self::remove()['state'], self::remove()['code'] ) );
		self::assertSame( $row, self::row() );
	}

	public static function work(): array {
		$click = static fn( array $as ): array => array( array( 'id' => str_repeat( 'f', 16 ), 'user' => 987654, 'phase' => 'take', 'moved' => time(), 'count' => array(), 'rounds' => array() ) );
		$with  = static fn( array $as ): callable => static fn(): array => array( AB_MCP_Put_Live::OPTION, array( $as + $click( array() )[0] ) );
		$lock  = static fn( string $name ): callable => static fn(): array => array( $name, ( time() + 60 ) . ' it' );
		return array(
			'a click of «Put this state live»'        => array( $with( array() ), true ),
			'its question'                            => array( $with( array( 'phase' => 'confirm' ) ), true ),
			'a fetching'                              => array( $lock( AB_MCP_Sync_Pickup::OPTION_LOCK ), true ),
			'a step of a takeover'                    => array( $lock( AB_MCP_Transfer_All::LOCK ), true ),
			'a click that rests'                      => array( $with( array( 'moved' => 1 ) ), false ),
			'a click that stopped'                    => array( $with( array( 'stop' => 'why' ) ), false ),
			'a click taken back'                      => array( $with( array( 'phase' => 'undone' ) ), false ),
		);
	}

	#[DataProvider( 'work' )]
	public function testItWaitsWhileATakeoverIsAtWork( callable $option, bool $waits ): void {
		self::there();
		$this->option( ...$option() );
		$row    = self::row();
		$before = self::live( 'none' );
		if ( ! $waits ) {
			self::assertSame( self::GONE, self::remove() );
			return;
		}
		self::assertSame( array( 'state' => 'done', 'code' => 'at_work', 'left' => array(), 'table' => '' ), self::remove() );
		self::assertSame( array( $row, $before ), array( self::row(), self::live( 'none' ) ) );
	}

	public function testNobodyButAnAdministratorRemovesIt(): void {
		$order = self::there();
		wp_set_current_user( 0 );
		self::assertSame( array( 'state' => '', 'code' => 'person', 'left' => array(), 'table' => '' ), self::remove( $order['id'] ) );
		self::assertSame( $order, Copy::state() );
		wp_set_current_user( (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'] );
		self::assertSame( 'other', self::remove( self::OTHER )['code'] );
		self::assertSame( $order, Copy::state() );
	}

	/* ----------------------------------------------------- what it meets */

	public function testThisSiteHandsNothingOnBeforeTheFirstTableGoes(): void {
		$order = self::there();
		self::assertTrue( Forward::on( $order ) );
		$this->undo[] = static fn() => Forward::off();
		$stood        = null;
		$this->filter( 'query', static function ( string $sql ) use ( &$stood ): string {
			if ( null === $stood && false !== strpos( $sql, 'DROP TABLE' ) ) {
				$second = self::another();
				$stood  = $second->get_var( "SELECT COUNT(*) FROM `{$GLOBALS['wpdb']->options}` WHERE option_name = '" . Forward::OPTION . "'" ); // phpcs:ignore WordPress.DB -- names of this site.
				$second->close();
			}
			return $sql;
		} );
		self::assertSame( self::GONE, self::remove() );
		self::assertSame( '0', $stood );
	}

	public function testWhereThisSiteStillHandsOnNothingGoes(): void {
		$order = self::there();
		self::assertTrue( Forward::on( $order ) );
		$this->undo[] = static fn() => Forward::off();
		$tables       = self::names( 'abs' );
		$fails        = true;
		$this->filter( 'query', static function ( string $sql ) use ( &$fails ): string {
			return $fails && 1 === preg_match( '/^DELETE .*' . Forward::OPTION . '/s', $sql ) ? 'This is no statement' : $sql;
		} );
		self::assertSame( array( 'state' => 'going', 'code' => 'store', 'left' => array(), 'table' => '' ), self::remove() );
		self::assertSame( array( $tables, 'close' ), array( self::names( 'abs' ), Copy::state()['step'] ) );
		$fails = false;
		self::assertSame( self::GONE, self::remove() );
	}

	/** A plugin on the copy tied two of its tables together; the one that is needed comes first. */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testTablesOfTheCopyTiedTogetherGo( bool $late ): void {
		$before = self::live();
		self::there();
		$this->undo[] = static fn() => self::sql( 'DROP TABLE IF EXISTS abs1_c_child, abs1_b_child, abs1_a_parent' );
		self::sql( 'CREATE TABLE abs1_a_parent ( id INT NOT NULL PRIMARY KEY ) ENGINE=InnoDB' );
		self::sql( 'CREATE TABLE abs1_b_child ( id INT NOT NULL PRIMARY KEY, parent_id INT, CONSTRAINT it_of FOREIGN KEY (parent_id) REFERENCES abs1_a_parent (id) ) ENGINE=InnoDB' );
		self::sql( 'CREATE TABLE abs1_c_child ( id INT NOT NULL PRIMARY KEY, parent_id INT, CONSTRAINT it_of_too FOREIGN KEY (parent_id) REFERENCES abs1_b_child (id) ) ENGINE=InnoDB' );
		$calls = 0;
		do {
			$said = $late ? self::remove_late() : self::remove();
			self::assertSame( '', $said['code'], $said['table'] );
			self::assertLessThan( 100, ++$calls );
		} while ( 'gone' !== $said['state'] );
		self::assertSame( array(), self::names( 'abs' ) );
		self::assertSame( $before, self::live() );
	}

	public function testATableOfThisSiteTiedToOneOfTheCopyIsNotHurt(): void {
		global $wpdb;
		self::there();
		self::sql( 'CREATE TABLE abs1_a_parent ( id INT NOT NULL PRIMARY KEY ) ENGINE=InnoDB' );
		$table = $this->own( 'it_child', '( id INT NOT NULL PRIMARY KEY, parent_id INT, CONSTRAINT it_of FOREIGN KEY (parent_id) REFERENCES abs1_a_parent (id) ) ENGINE=InnoDB' );
		$made  = self::made( $table );
		self::assertSame( array( 'state' => 'going', 'code' => 'drop', 'left' => array(), 'table' => 'abs1_a_parent' ), self::remove() );
		self::assertSame( array( 'abs1_a_parent', 'abs1_' . Db::BADGE ), self::names( 'abs' ), 'all the others went' );
		self::assertSame( array( 'going', 'drop', 'tables', 'abs1_a_parent' ), array( Copy::state()['state'], Copy::state()['code'], Copy::state()['step'], Copy::state()['at']['table'] ) );
		self::assertSame( $made, self::made( $table ) );
		self::assertSame( '1', $wpdb->get_var( 'SELECT @@SESSION.foreign_key_checks' ) );
		self::sql( "DROP TABLE `$table`" );
		self::assertSame( self::GONE, self::remove() );
	}

	/** One view before the table it reads and one after it, and one that reads this site. */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testViewsOfTheCopyGo( bool $late ): void {
		$before = self::live();
		self::there();
		$this->undo[] = static fn() => self::sql( 'DROP VIEW IF EXISTS abs1_a_view, abs1_z_view, abs1_z_live' );
		self::sql( 'CREATE VIEW abs1_a_view AS SELECT ID FROM abs1_posts' );
		self::sql( 'CREATE VIEW abs1_z_view AS SELECT ID FROM abs1_posts' );
		self::sql( "CREATE VIEW abs1_z_live AS SELECT ID FROM `{$GLOBALS['wpdb']->posts}`" );
		$calls = 0;
		do {
			$said = $late ? self::remove_late() : self::remove();
			self::assertSame( '', $said['code'], $said['table'] );
			self::assertLessThan( 100, ++$calls );
		} while ( 'gone' !== $said['state'] );
		self::assertSame( array(), self::names( 'abs' ) );
		self::assertSame( $before, self::live() );
	}

	public function testALockedTableStopsItAndTheNextRequestTriesAgain(): void {
		$before = self::live();
		self::there();
		$second       = self::another();
		$this->undo[] = static fn() => $second->close();
		$second->query( 'LOCK TABLES abs1_posts WRITE' );
		self::assertSame( array( 'state' => 'going', 'code' => 'drop', 'left' => array(), 'table' => 'abs1_posts' ), self::remove() );
		self::assertSame( array( 'table' => 'abs1_posts', 'error' => 1205 ), Copy::state()['at'] );
		$second->query( 'UNLOCK TABLES' );
		self::assertSame( self::GONE, self::remove() );
		self::assertSame( array(), self::names( 'abs' ) );
		self::assertSame( $before, self::live() );
	}

	/** wpdb connects anew by itself and sends the statement again; the lock went with the old connection. */
	#[TestWith( array( '/^EXECUTE /', 'tables' ) )]
	#[TestWith( array( '/^DELETE FROM .*ab_mcp_own_copy\b/s', 'end' ) )]
	public function testAConnectionMadeAnewRemovesNothing( string $when, string $step ): void {
		self::there();
		$cut = 1;
		$had = null;
		$this->filter( 'query', static function ( string $sql ) use ( $when, &$cut, &$had ): string {
			if ( $cut > 0 && 1 === preg_match( $when, $sql ) ) {
				--$cut;
				$had = self::another();
				$had = (int) $had->get_var( "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE 'abs1\\_%'" );
				$GLOBALS['wpdb']->close();
				$GLOBALS['wpdb']->db_connect( false );
			}
			return $sql;
		} );
		self::assertSame( array( 'going', 'lost' ), array_values( array_slice( self::remove(), 0, 2 ) ) );
		self::assertSame( array( 0, $had, $step ), array( $cut, count( self::names( 'abs1_' ) ), Copy::state()['step'] ) );
		self::assertSame( self::GONE, self::remove() );
	}

	public function testARowOfOtherBytesStays(): void {
		self::there();
		$other = null;
		$this->filter( 'query', static function ( string $sql ) use ( &$other ): string {
			if ( null === $other && 1 === preg_match( '/^DELETE FROM .*' . Copy::OPTION . '\b/s', $sql ) ) {
				$other  = str_replace( '"staging"', '"STAGING"', (string) self::row() );
				$second = self::another();
				$second->update( $GLOBALS['wpdb']->options, array( 'option_value' => $other ), array( 'option_name' => Copy::OPTION ) );
				$second->close();
			}
			return $sql;
		} );
		self::assertSame( array( 'going', 'store' ), array_values( array_slice( self::remove(), 0, 2 ) ) );
		self::assertNotNull( $other );
		self::assertSame( $other, self::row() );
	}

	/* ------------------------------------------------- what comes with it */

	/** What makes a folder go comes later: where one stands, nothing goes until then. */
	public function testWhereItHasAFolderNothingGoesYet(): void {
		self::there();
		self::assertTrue( mkdir( ABSPATH . 'staging' ) );
		$this->undo[] = static fn() => is_dir( ABSPATH . 'staging' ) && rmdir( ABSPATH . 'staging' );
		$tables       = self::names( 'abs' );
		self::assertSame( array( 'state' => 'going', 'code' => 'no_worker', 'left' => array(), 'table' => '' ), self::remove() );
		self::assertSame( $tables, self::names( 'abs' ) );
		rmdir( ABSPATH . 'staging' );
		self::assertSame( self::GONE, self::remove() );
	}

	/** Files PHP cannot remove are all that is left: they are no reason against a new copy. */
	public function testARestThatStaysIsNoReasonAgainstANewCopy(): void {
		Copy::begin();
		$id = Copy::state()['id'];
		self::put( array( 'state' => 'going', 'step' => 'end', 'from' => 'report', 'code' => 'drop' ) );
		self::assertSame( array( 'state' => 'going', 'code' => 'going' ), Copy::begin() );
		self::put( array( 'code' => 'stays' ) );
		self::assertSame( array( 'state' => 'running', 'code' => '' ), Copy::begin() );
		self::assertNotSame( $id, Copy::state()['id'] );
		self::assertArrayNotHasKey( 'from', Copy::state() );
	}

	public function testAnOptionOfTheCopyIsReadOnlyWithItsBadge(): void {
		$order = self::there();
		$db    = new Db( $order );
		self::sql( "REPLACE INTO abs1_options ( option_name, option_value, autoload ) VALUES ( 'it_word', 'of the copy', 'no' ), ( 'it_empty', '', 'no' )" );
		self::assertSame( array( 'of the copy', '', null ), array( $db->option( 'it_word' ), $db->option( 'it_empty' ), $db->option( 'it_other' ) ) );
		self::assertSame( array( null, null ), array( ( new Db( array( 'id' => self::OTHER ) + $order ) )->option( 'it_word' ), ( new Db( array( 'prefix' => $GLOBALS['wpdb']->prefix ) + $order ) )->option( 'siteurl' ) ) );
		self::sql( 'INSERT INTO abs1_' . Db::BADGE . ' VALUES ( 1 )' );
		self::assertSame( 'of the copy', $db->option( 'it_word' ), 'also of a copy that goes' );
		$fails = true;
		$this->filter( 'query', static function ( string $sql ) use ( &$fails ): string {
			return $fails && false !== strpos( $sql, 'abs1_options' ) ? 'This is no statement' : $sql;
		} );
		self::assertFalse( $db->option( 'it_word' ) );
		$fails = false;
		self::sql( 'DROP TABLE abs1_options' );
		self::assertNull( $db->option( 'it_word' ), 'no table, no row' );
	}
}
