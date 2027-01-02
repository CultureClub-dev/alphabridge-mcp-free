<?php
/**
 * The tables of a staging copy this site makes of itself, on a real
 * database: every table of this site has its empty counterpart under the
 * prefix of the copy (AB_MCP_Own_Copy_Tables), and the one place that writes
 * (AB_MCP_Own_Copy_Db) touches nothing but what stands under a prefix this
 * order has taken, while this request holds the lock.
 *
 * Every case compares all the other tables of the database before and after
 * (live() of OwnCopyHelpers).
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_Own_Copy as Copy;
use AB_MCP_Own_Copy_Db as Db;
use AB_MCP_Own_Copy_Tables as Tables;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

require_once __DIR__ . '/support/trait-own-copy-helpers.php';

final class OwnCopyTablesTest extends TestCase {

	use OwnCopyHelpers;

	/** The order of somebody else. */
	private const OTHER = '0123456789abcdef0123456789abcdef';

	/* ------------------------------------------------------------ helpers */

	/** The copy has its tables: the order stands at the next step, for which there is no worker here. */
	private static function made_all(): array {
		self::assertSame( array( 'state' => 'stopped', 'code' => 'no_worker' ), self::go() );
		$order = Copy::state();
		self::assertSame( array( 'rows', array() ), array( $order['step'], $order['at'] ) );
		return $order;
	}

	/** What $run gives under the lock, called with the one place that writes for this order. */
	private static function locked( callable $run ) {
		$said = null;
		$work = static function ( array $order ) use ( $run, &$said ): array {
			$said = $run( new Db( $order ) );
			return array( 'done' => false, 'at' => $order['at'], 'code' => 'enough' );
		};
		self::assertSame( 'enough', Copy::go_on( Copy::state()['id'], array_fill_keys( Copy::STEPS, $work ) )['code'] );
		return $said;
	}

	private static function wait(): string {
		return (string) $GLOBALS['wpdb']->get_var( 'SELECT @@SESSION.lock_wait_timeout' );
	}

	/** The statements that make or remove something, as they are sent. */
	private function listen( array &$sent ): void {
		$this->filter( 'query', static function ( string $sql ) use ( &$sent ): string {
			if ( 1 === preg_match( '/\b(?:CREATE|DROP) TABLE\b/', $sql ) ) {
				$sent[] = $sql;
			}
			return $sql;
		} );
	}

	/* --------------------------------------------------------- the tables */

	public function testEveryTableOfThisSiteHasItsEmptyCounterpartAndLiveStaysAsItIs(): void {
		global $wpdb;
		$this->table( $wpdb->prefix . 'it_plugin', "( id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, name VARCHAR(191) NOT NULL DEFAULT 'a', text LONGTEXT, PRIMARY KEY (id), UNIQUE KEY name (name), KEY part (text(20)) ) ENGINE=MyISAM COMMENT='of a plugin'" );
		self::sql( "INSERT INTO `{$wpdb->prefix}it_plugin` ( text ) VALUES ( 'a row' )" );
		$before = self::live();
		$order  = self::at_tables();
		self::made_all();
		self::assertSame( 'abs1_', $order['prefix'] );
		$own = self::names( $wpdb->prefix );
		self::assertContains( $wpdb->prefix . 'posts', $own );
		$copy = array_map( static fn( string $name ): string => 'abs1_' . substr( $name, strlen( $wpdb->prefix ) ), $own );
		self::assertEqualsCanonicalizing( array_merge( $copy, array( 'abs1_' . Db::BADGE ) ), self::names( 'abs' ) );
		foreach ( $own as $n => $table ) {
			self::assertSame( self::made( $table ), self::made( $copy[ $n ] ) );
			self::assertSame( '0', $wpdb->get_var( "SELECT COUNT(*) FROM `{$copy[$n]}`" ), $table ); // phpcs:ignore WordPress.DB -- a name of the list.
		}
		self::assertSame( $before, self::live() );
	}

	public function testAPrefixSomebodyElseTookIsLeftAndTheNextOneTaken(): void {
		$order = self::at_tables();
		$this->table( 'abs1_' . Db::BADGE, "( id INT NOT NULL PRIMARY KEY ) COMMENT='" . self::OTHER . "'" );
		$before = self::live( 'abs2_' );
		self::assertSame( 'abs2_', self::made_all()['prefix'] );
		self::assertSame( $order['id'], Copy::state()['id'] );
		self::assertSame( $before, self::live( 'abs2_' ) );
		self::assertSame( array( 'abs1_' . Db::BADGE ), self::names( 'abs1_' ) );
		self::assertContains( 'abs2_posts', self::names( 'abs2_' ) );
	}

	#[TestWith( array( 'abs1_orders' ) )]
	#[TestWith( array( 'ABS1_Orders' ) )]
	public function testAPrefixWithATableNobodyTookItForIsLeftToo( string $table ): void {
		self::at_tables();
		$this->table( $table );
		self::assertSame( 'abs2_', self::made_all()['prefix'] );
		self::assertSame( array(), array_diff( self::names( 'abs1_' ), array( $table ) ) );
	}

	public function testWhereNoPrefixIsFreeNothingIsMade(): void {
		self::at_tables();
		$this->table( 'abs1_orders' );
		$this->table( 'aboptions' );
		self::assertSame( 'no_place', self::go()['code'] );
		self::assertSame( array( 'abs1_orders' ), self::names( 'abs' ) );
	}

	public function testAnOrderKnowsThePrefixItTookBeforeThatWasStored(): void {
		self::at_tables();
		$dies = static function ( array $order, float $until ): array {
			Tables::run( $order, $until );
			throw new RuntimeException( 'The request ends here.' );
		};
		self::assertSame( 'error', self::go( $dies )['code'] );
		self::assertSame( array( array(), 'abs1_' ), array( Copy::state()['at'], Copy::state()['prefix'] ) );
		self::assertSame( array( 'abs1_' . Db::BADGE ), self::names( 'abs' ) );
		self::assertSame( 'abs1_', self::made_all()['prefix'] );
		self::assertSame( array(), self::names( 'abs2_' ) );
	}

	public function testAForeignKeyOfThisSiteIsNotOneOfTheCopy(): void {
		global $wpdb;
		$this->table( $wpdb->prefix . 'it_child', "( id INT NOT NULL PRIMARY KEY, post BIGINT UNSIGNED, CONSTRAINT it_child_post FOREIGN KEY (post) REFERENCES `{$wpdb->posts}` (ID) )" );
		self::at_tables();
		self::made_all();
		self::assertSame( array( $wpdb->prefix . 'it_child' ), $wpdb->get_col( 'SELECT TABLE_NAME FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE()' ) );
		$post = wp_insert_post( array( 'post_title' => 'A post', 'post_status' => 'draft' ) );
		self::assertIsInt( $post );
		self::sql( "INSERT INTO abs1_it_child VALUES ( 1, $post )" );
		self::assertNotEmpty( wp_delete_post( $post, true ) );
		self::assertSame( '0', $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE ID = $post" ) ); // phpcs:ignore WordPress.DB -- a number of this case.
	}

	public function testNothingOfAnotherInstallationIsInTheCopy(): void {
		global $wpdb;
		foreach ( array( 'shop_options', 'shop_posts', 'shop_term_taxonomy', 'shop_orders', 'shopping' ) as $name ) {
			$this->table( $wpdb->prefix . $name );
		}
		self::at_tables();
		self::made_all();
		self::assertSame( array( 'abs1_shopping' ), self::names( 'abs1_shop' ) );
	}

	public function testATableOfAnotherKindStopsTheOrderBeforeAnyIsMade(): void {
		global $wpdb;
		self::at_tables();
		$this->table( $wpdb->prefix . 'it_part', '( id INT NOT NULL PRIMARY KEY ) ENGINE=MyISAM' );
		$this->table( $wpdb->prefix . 'it_all', "( id INT NOT NULL PRIMARY KEY ) ENGINE=MERGE UNION=(`{$wpdb->prefix}it_part`) INSERT_METHOD=LAST" );
		self::assertSame( 'engine', self::go()['code'] );
		self::assertSame( $wpdb->prefix . 'it_all', Copy::state()['at']['table'] );
		self::assertSame( array( 'abs1_' . Db::BADGE ), self::names( 'abs' ) );
		self::sql( "DROP TABLE `{$wpdb->prefix}it_all`" );
		self::made_all();
		self::assertContains( 'abs1_it_part', self::names( 'abs' ) );
	}

	public function testTheAccountsHaveTheirUsualNamesInTheCopy(): void {
		global $wpdb;
		$was = array( $wpdb->users, $wpdb->usermeta );
		foreach ( array( 'it_people', 'it_people_meta' ) as $n => $name ) {
			$this->table( $name, "( only_$n INT NOT NULL PRIMARY KEY ) SELECT 1 AS only_$n" );
		}
		self::at_tables();
		$this->undo[] = static function () use ( $wpdb, $was ): void {
			list( $wpdb->users, $wpdb->usermeta ) = $was;
		};
		list( $wpdb->users, $wpdb->usermeta ) = array( 'it_people', 'it_people_meta' );
		$before                               = self::live();
		self::made_all();
		self::assertSame( self::made( 'it_people' ), self::made( 'abs1_users' ), 'not those of the old table beside it' );
		self::assertSame( self::made( 'it_people_meta' ), self::made( 'abs1_usermeta' ) );
		self::assertSame( $before, self::live() );
	}

	public function testATableThatCameInTheMiddleIsInTheCopyToo(): void {
		global $wpdb;
		self::at_tables();
		$pieces = 0;
		$short  = static function ( array $order ) use ( &$pieces ): array {
			$said = Tables::run( $order, 0.0 );
			return 4 === ++$pieces ? array( 'code' => 'enough' ) + $said : $said;
		};
		self::assertSame( 'enough', self::go( $short )['code'] );
		self::assertCount( 4, self::names( 'abs1_' ), 'one table a piece where the time is over' );
		$this->table( $wpdb->prefix . 'a_new_one' );
		self::made_all();
		self::assertContains( 'abs1_a_new_one', self::names( 'abs1_' ) );
		self::assertCount( 1 + count( self::names( $wpdb->prefix ) ), self::names( 'abs1_' ) );
	}

	public function testANameHasRoomForThePrefixOfTheCopy(): void {
		global $wpdb;
		$rest = 64 - strlen( 'abs1_' );
		$fits = $wpdb->prefix . str_repeat( 'ü', $rest );
		$this->table( $fits );
		self::at_tables();
		self::made_all();
		self::assertContains( 'abs1_' . str_repeat( 'ü', $rest ), self::names( 'abs1_' ) );
	}

	public function testANameIsTheSameLetterForLetter(): void {
		global $wpdb;
		$this->table( $wpdb->prefix . "it_50% %s 'of' it" );
		self::at_tables();
		self::made_all();
		self::assertContains( "abs1_it_50% %s 'of' it", self::names( 'abs1_' ) );
		self::assertSame( '', self::locked( static fn( Db $db ): string => $db->drop_all() ) );
		self::assertSame( array(), self::names( 'abs' ) );
	}

	public function testANameThatGetsTooLongStopsTheOrderBeforeAnyIsMade(): void {
		global $wpdb;
		$long = str_pad( $wpdb->prefix, 64, 'x' );
		$this->table( $long );
		self::at_tables();
		self::assertSame( 'name_long', self::go()['code'] );
		self::assertSame( $long, Copy::state()['at']['table'] );
		self::assertSame( array( 'abs1_' . Db::BADGE ), self::names( 'abs' ) );
	}

	public function testADateOfZeroStaysTheDefaultOnAServerThatTakesNone(): void {
		global $wpdb;
		$this->table( $wpdb->prefix . 'it_zero', "( id INT NOT NULL PRIMARY KEY, at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00' )" );
		$mode         = (string) $wpdb->get_var( 'SELECT @@GLOBAL.sql_mode' );
		$this->undo[] = static fn() => self::sql( "SET GLOBAL sql_mode = '$mode'" );
		self::sql( "SET GLOBAL sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE'" );
		$own    = $wpdb;
		$second = self::another();
		$second->set_prefix( $own->prefix );
		$this->undo[] = static function () use ( $own, $second ): void {
			$GLOBALS['wpdb'] = $own;
			$second->close();
		};
		$GLOBALS['wpdb'] = $second;
		self::at_tables();
		self::made_all();
		self::assertStringContainsString( "DEFAULT '0000-00-00 00:00:00'", self::made( 'abs1_it_zero' ) );
		self::assertSame( self::made( $own->posts ), self::made( 'abs1_posts' ) );
	}

	public function testWhereATableDoesNotComeTheOrderSaysWhichAndLiveNeverWaits(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'it_locked';
		$this->table( $table );
		self::at_tables();
		$wait   = self::wait();
		$second = self::another();
		$second->query( "LOCK TABLES `$table` WRITE" ); // phpcs:ignore WordPress.DB -- a name of this case.
		$this->undo[] = static fn() => $second->close();
		$start        = microtime( true );
		self::assertSame( 'create', self::go()['code'] );
		self::assertLessThan( 9, microtime( true ) - $start );
		self::assertSame( array( $table, 1205 ), array( Copy::state()['at']['table'], Copy::state()['at']['error'] ) );
		self::assertSame( $wait, self::wait(), 'the connection waits as long as before' );
		$second->query( 'UNLOCK TABLES' );
		self::made_all();
		self::assertContains( 'abs1_it_locked', self::names( 'abs1_' ) );
	}

	public function testADatabaseThatDoesNotAnswerStopsTheOrder(): void {
		self::at_tables();
		$this->filter( 'query', static fn( string $sql ): string => false !== strpos( $sql, 'information_schema' ) ? 'This is no statement' : $sql );
		self::assertSame( 'unread', self::go()['code'] );
		self::assertSame( array(), self::names( 'abs' ) );
	}

	/* ----------------------------------------------- the one that writes */

	#[TestWith( array( null ) )]
	#[TestWith( array( '' ) )]
	#[TestWith( array( self::OTHER ) )]
	#[TestWith( array( 'x%s' ) )]
	#[TestWith( array( '%sx' ) )]
	public function testWithoutItsBadgeThePrefixIsNobodys( ?string $badge ): void {
		self::at_tables();
		$id = self::made_all()['id'];
		self::sql( 'DROP TABLE abs1_' . Db::BADGE );
		if ( null !== $badge ) {
			self::sql( 'CREATE TABLE abs1_' . Db::BADGE . " ( id INT NOT NULL PRIMARY KEY ) COMMENT='" . sprintf( $badge, $id ) . "'" );
		}
		$before = self::live( 'none' );
		self::assertSame(
			array( 'not_ours', 'not_ours', 'not_ours', false ),
			self::locked( static fn( Db $db ): array => array( $db->create( 'abs1_more', $GLOBALS['wpdb']->posts ), $db->drop( 'abs1_posts' ), $db->drop_all(), $db->owns() ) )
		);
		self::assertSame( $before, self::live( 'none' ) );
	}

	public function testAnOrderWhoseBadgeWentInTheMiddleStops(): void {
		self::at_tables();
		self::assertSame( 'enough', self::go( static fn( array $order ): array => array( 'code' => 'enough' ) + Tables::run( $order, 0.0 ) )['code'] );
		self::sql( 'DROP TABLE abs1_' . Db::BADGE );
		self::assertSame( 'not_ours', self::go()['code'] );
		self::assertSame( array(), self::names( 'abs' ) );
	}

	public function testAllTablesOfTheCopyGoAndTheBadgeLast(): void {
		$before = self::live();
		self::at_tables();
		self::made_all();
		$sent = array();
		$this->listen( $sent );
		self::assertSame( '', self::locked( static fn( Db $db ): string => $db->drop_all() ) );
		self::assertSame( array(), self::names( 'abs' ) );
		self::assertStringContainsString( 'abs1_' . Db::BADGE, (string) end( $sent ) );
		self::assertSame( $before, self::live() );
	}

	public function testWhereAnotherInstallationStandsUnderThePrefixNothingGoes(): void {
		self::at_tables();
		self::made_all();
		foreach ( array( 'options', 'orders', 'posts', 'term_taxonomy' ) as $name ) {
			$this->table( 'abs1_shop_' . $name );
		}
		$before = self::live( 'none' );
		self::assertSame(
			array( 'outside', array( 'table' => 'abs1_shop_options', 'error' => 0 ) ),
			self::locked( static fn( Db $db ): array => array( $db->drop_all(), $db->refused() ) )
		);
		self::assertSame( $before, self::live( 'none' ) );
		self::sql( 'DROP TABLE abs1_shop_term_taxonomy' );
		self::assertSame( '', self::locked( static fn( Db $db ): string => $db->drop_all() ), 'a plugin of this site may have the other two' );
		self::assertSame( array(), self::names( 'abs' ) );
	}

	public function testOneTableOfTheCopyGoesAndNoOther(): void {
		global $wpdb;
		$this->table( $wpdb->prefix . 'it_plugin' );
		$this->table( 'abs10_posts' );
		$this->table( 'abs1xposts' );
		self::at_tables();
		self::made_all();
		$before = self::live( 'abs1_comments' );
		$names  = array( $wpdb->prefix . 'it_plugin', 'abs10_posts', 'abs1xposts', 'ABS1_posts', ' abs1_posts', 'abs1_' . Db::BADGE );
		self::assertSame(
			array_merge( array_fill( 0, count( $names ), 'outside' ), array( '', '' ) ),
			self::locked( static fn( Db $db ): array => array_map( array( $db, 'drop' ), array_merge( $names, array( 'abs1_comments', 'abs1_comments' ) ) ) )
		);
		self::assertSame( $before, self::live( 'abs1_comments' ) );
		self::assertNotContains( 'abs1_comments', self::names( 'abs1_' ) );
	}

	public function testACopyBesideAnotherWhosePrefixLooksAlike(): void {
		$order = self::at_tables();
		self::made_all();
		$this->table( 'abs10_' . Db::BADGE, "( id INT NOT NULL PRIMARY KEY ) COMMENT='" . $order['id'] . "'" );
		$this->table( 'abs10_posts' );
		$before = self::live();
		self::assertSame( '', self::locked( static fn( Db $db ): string => $db->drop_all() ) );
		self::assertSame( $before, self::live() );
		self::assertSame( array( 'abs10_' . Db::BADGE, 'abs10_posts' ), self::names( 'abs' ) );
		self::assertSame( array( false, 'not_ours' ), self::locked( static fn( Db $db ): array => array( $db->owns(), $db->drop_all() ) ) );
		self::assertSame( $before, self::live() );
	}

	public function testWhereATableDoesNotGoTheBadgeStays(): void {
		self::at_tables();
		self::made_all();
		$wait   = self::wait();
		$second = self::another();
		$second->query( 'LOCK TABLES abs1_posts WRITE' );
		$this->undo[] = static fn() => $second->close();
		self::assertSame(
			array( 'drop', array( 'table' => 'abs1_posts', 'error' => 1205 ) ),
			self::locked( static fn( Db $db ): array => array( $db->drop_all(), $db->refused() ) )
		);
		self::assertSame( $wait, self::wait() );
		self::assertContains( 'abs1_' . Db::BADGE, self::names( 'abs1_' ) );
		$second->query( 'UNLOCK TABLES' );
		self::assertSame( '', self::locked( static fn( Db $db ): string => $db->drop_all() ) );
		self::assertSame( array(), self::names( 'abs' ) );
	}

	/** A plugin on the copy makes a table anew while they go. */
	public function testWhereSomethingIsThereAgainTheBadgeStays(): void {
		self::at_tables();
		self::made_all();
		$again = false;
		$this->filter( 'query', static function ( string $sql ) use ( &$again ): string {
			if ( ! $again && false !== strpos( $sql, 'DROP TABLE IF EXISTS `abs1_users`' ) ) {
				$again = true;
				self::sql( 'DROP TABLE IF EXISTS abs1_comments' );
				self::sql( 'CREATE TABLE abs1_comments ( id INT NOT NULL PRIMARY KEY )' );
			}
			return $sql;
		} );
		self::assertSame(
			array( 'drop', array( 'table' => 'abs1_comments', 'error' => 0 ) ),
			self::locked( static fn( Db $db ): array => array( $db->drop_all(), $db->refused() ) )
		);
		self::assertSame( array( 'abs1_' . Db::BADGE, 'abs1_comments' ), self::names( 'abs' ) );
	}

	/** wpdb connects anew by itself and sends the statement again; the lock went with the old connection. */
	#[TestWith( array( '/^SET SESSION/' ) )]
	#[TestWith( array( '/^PREPARE /' ) )]
	#[TestWith( array( '/^(?:EXECUTE|CREATE|DROP) /' ) )]
	public function testAConnectionMadeAnewWritesNothing( string $when ): void {
		self::at_tables();
		$cut = 0;
		$this->filter( 'query', static function ( string $sql ) use ( $when, &$cut ): string {
			if ( $cut > 0 && 1 === preg_match( $when, $sql ) ) {
				--$cut;
				$GLOBALS['wpdb']->close();
				$GLOBALS['wpdb']->db_connect( false );
			}
			return $sql;
		} );
		$cut = 1;
		self::assertSame( 'lost', self::go()['code'] );
		self::assertSame( array( 0, array() ), array( $cut, self::names( 'abs' ) ), 'no badge' );
		self::made_all();
		$before = self::live( 'none' );
		$order  = Copy::state();
		$said   = null;
		$drop   = static function ( array $order ) use ( &$cut, &$said ): array {
			$cut  = 1;
			$said = ( new Db( $order ) )->drop_all();
			return array( 'done' => false, 'at' => array(), 'code' => 'enough' );
		};
		self::assertSame( 'lost', Copy::go_on( $order['id'], array( 'rows' => $drop ) )['code'] );
		self::assertSame( array( 0, 'lost' ), array( $cut, $said ) );
		self::assertSame( $before, self::live( 'none' ) );
	}

	public function testWithoutTheLockNothingIsWritten(): void {
		self::at_tables();
		$order  = self::made_all();
		$before = self::live( 'none' );
		$db     = new Db( $order );
		self::assertSame( array( 'lost', 'lost', 'lost' ), array( $db->create( 'abs1_more', $GLOBALS['wpdb']->posts ), $db->drop( 'abs1_posts' ), $db->drop_all() ) );
		self::assertSame( $before, self::live( 'none' ) );
	}
}
