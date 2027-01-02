<?php
/**
 * The one place that writes to the tables of a staging copy this site makes
 * of itself (AB_MCP_Own_Copy_Db): nothing else in includes/copy/ does, nor
 * locks a row it reads, and what is not under the prefix of a copy is refused
 * before anything is sent.
 * On a real database: tests/integration/OwnCopyTablesTest.php.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Own_Copy_Db as Db;
use AB_MCP_Own_Copy_Tables as Tables;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

require_once __DIR__ . '/sync-run-stubs.php';
require_once __DIR__ . '/../includes/copy/class-own-copy.php';
require_once __DIR__ . '/../includes/copy/class-own-copy-db.php';

final class OwnCopyTablesTest extends TestCase {

	private const ID = '0123456789abcdef0123456789abcdef';

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
	}

	/**
	 * The statements in the text of a file that write, and the calls that
	 * send one of their own; comments do not count.
	 *
	 * @return string[]
	 */
	private static function writes( string $code ): array {
		$found = array();
		foreach ( token_get_all( $code ) as $token ) {
			if ( ! is_array( $token ) ) {
				continue;
			}
			if ( in_array( $token[0], array( T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE ), true )
				&& 1 === preg_match( '/\b(?:(?:CREATE|DROP|ALTER|TRUNCATE|RENAME|LOCK|OPTIMIZE|REPAIR)\s+TABLES?|(?:CREATE|DROP)\s+(?:VIEW|TRIGGER|DATABASE)|INSERT\s+(?:IGNORE\s+)?INTO|REPLACE\s+INTO|DELETE\s+FROM|UPDATE\s|LOAD\s+DATA|START\s+TRANSACTION|FOR\s+(?:UPDATE|SHARE)|LOCK\s+IN\s+SHARE\s+MODE|(?<!DEALLOCATE )PREPARE\s|EXECUTE\s)/i', $token[1], $is ) ) {
				$found[] = strtoupper( (string) preg_replace( '/\s+/', ' ', trim( $is[0] ) ) );
			}
			if ( T_STRING === $token[0] && 1 === preg_match( '/^(?:mysqli_\w+|dbDelta|insert|update|delete|replace|db_connect|_do_query)\z/i', $token[1] ) ) {
				$found[] = $token[1];
			}
		}
		return $found;
	}

	public function testOnlyOnePlaceWritesToTables(): void {
		$found = array();
		foreach ( (array) glob( __DIR__ . '/../includes/copy/*.php' ) as $file ) {
			$found[ basename( (string) $file ) ] = self::writes( (string) file_get_contents( (string) $file ) );
		}
		$all = array_filter( $found );
		ksort( $all );
		self::assertGreaterThan( 3, count( $found ) );
		self::assertSame( array( 'class-own-copy-db.php', 'class-own-copy.php' ), array_keys( $all ) );
		self::assertSame( array( 'INSERT IGNORE INTO', 'UPDATE', 'DELETE FROM' ), $all['class-own-copy.php'], 'the row of the order, and nothing else' );
		$sent = array_count_values( $all['class-own-copy-db.php'] );
		ksort( $sent );
		self::assertSame( array( 'CREATE TABLE' => 2, 'DROP TABLE' => 1, 'DROP VIEW' => 1, 'EXECUTE' => 1, 'INSERT IGNORE INTO' => 1, 'MYSQLI_OPT_CONNECT_TIMEOUT' => 1, 'PREPARE' => 1, 'REPLACE INTO' => 2, 'mysqli_errno' => 1 ), $sent, 'every statement is sent from one place' );
	}

	#[TestWith( array( 'abs1_', self::ID, 'wp_posts' ) )]
	#[TestWith( array( 'abs1_', self::ID, 'abs10_posts' ) )]
	#[TestWith( array( 'abs1_', self::ID, 'abs1xposts' ) )]
	#[TestWith( array( 'abs1_', self::ID, 'ABS1_posts' ) )]
	#[TestWith( array( 'abs1_', self::ID, 'abs1_ab_mcp_copy' ) )]
	#[TestWith( array( 'abs1_', self::ID, 'abs1_AB_Mcp_Copy' ) )]
	#[TestWith( array( 'abs1_', self::ID, 'abs1_people' ) )]
	#[TestWith( array( 'abs1_', '', 'abs1_posts' ) )]
	#[TestWith( array( 'abs1_', "' OR 1 -- ", 'abs1_posts' ) )]
	#[TestWith( array( 'wp_', self::ID, 'wp_posts' ) )]
	#[TestWith( array( '', self::ID, 'wp_posts' ) )]
	#[TestWith( array( 'abs1', self::ID, 'abs1_posts' ) )]
	#[TestWith( array( 'abs1_', self::ID, 'abs1_posts', 'abs1_' ) )]
	#[TestWith( array( 'abs1_', self::ID, 'abs1_posts', 'ABS1_shop_' ) )]
	#[TestWith( array( 'abs1_', self::ID, 'abs1_posts', 'ab' ) )]
	#[TestWith( array( 'abs1_', self::ID, 'abs1_posts', '' ) )]
	public function testWhatIsNotOfTheCopyIsRefusedBeforeAnythingIsSent( string $prefix, string $id, string $table, string $live = 'wp_' ): void {
		$GLOBALS['wpdb'] = new class( $live ) {
			public $prefix;
			public $base_prefix;
			public $users    = 'Abs1_People';
			public $usermeta = 'wp_usermeta';

			public function __construct( string $live ) {
				$this->prefix      = $live;
				$this->base_prefix = $live;
			}

			public function __call( $name, $args ) {
				throw new RuntimeException( $name );
			}
		};
		$db = new Db( array( 'id' => $id, 'prefix' => $prefix ) );
		self::assertSame( 'outside', $db->create( $table, 'wp_posts' ) );
		self::assertSame( 'outside', $db->drop( $table ) );
		$rows = array( array( '1' ) );
		self::assertSame( 'outside', $db->fill( $table, array( array( 'name' => 'id', 'charset' => '', 'number' => true ) ), $rows ) );
	}

	#[TestWith( array( 'utf8mb4', false, null, 'NULL' ) )]
	#[TestWith( array( 'utf8mb4', false, '', "_utf8mb4 X''" ) )]
	#[TestWith( array( 'utf8mb4', false, "'ü\\\0%", "_utf8mb4 X'27c3bc5c0025'" ) )]
	#[TestWith( array( 'latin1', false, "\xfc", "_latin1 X'fc'" ) )]
	#[TestWith( array( '', false, '12', "X'3132'" ) )]
	#[TestWith( array( 'latin1', true, '18446744073709551615', '18446744073709551615' ) )]
	#[TestWith( array( 'latin1', true, '-0.50', '-0.50' ) )]
	#[TestWith( array( 'latin1', true, "1\n", "_latin1 X'310a'" ) )]
	#[TestWith( array( 'latin1', true, '1 OR 1', "_latin1 X'31204f522031'" ) )]
	#[TestWith( array( 'latin1', true, '', "_latin1 X''" ) )]
	public function testAValueIsANumberOrHex( string $charset, bool $number, ?string $value, string $literal ): void {
		self::assertSame( $literal, Db::literal( array( 'charset' => $charset, 'number' => $number ), $value ) );
	}

	/** On a server that tells upper from lower case, the prefix of this site may stand there in both. In a process of its own, as the tables load classes of the takeover the other tests do without. */
	#[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
	#[\PHPUnit\Framework\Attributes\PreserveGlobalState( false )]
	public function testTwoTablesWithOneNameInTheCopyStopTheOrderBeforeAnyIsMade(): void {
		require_once __DIR__ . '/../includes/copy/class-own-copy-tables.php';
		$GLOBALS['wpdb'] = new class( self::ID ) {
			public $prefix      = 'wp_';
			public $base_prefix = 'wp_';
			public $users       = 'wp_users';
			public $usermeta    = 'wp_usermeta';
			public $last_result = array();
			private $badge;

			public function __construct( string $badge ) {
				$this->badge = $badge;
			}

			public function suppress_errors( $suppress = true ) {
				return false;
			}

			public function prepare( $query, ...$args ) {
				return $query;
			}

			public function get_var( $query = null ) {
				return $this->badge;
			}

			public function query( $query ) {
				if ( 'SELECT id FROM `abs1_ab_mcp_copy` LIMIT 1' === $query ) {
					return 0; // The copy is not going.
				}
				if ( 0 !== strpos( $query, 'SELECT TABLE_' ) ) {
					throw new RuntimeException( $query );
				}
				$this->last_result = array();
				foreach ( array( 'wp_options', 'wp_posts', 'WP_posts', 'wp_Posts' ) as $name ) {
					$this->last_result[] = (object) array( 'name' => $name, 'engine' => 'InnoDB', 'bytes' => '1' );
				}
				return 4;
			}
		};
		self::assertSame(
			array( 'done' => false, 'at' => array( 'taken' => true, 'table' => 'WP_posts' ), 'code' => 'twice' ),
			Tables::run( array( 'id' => self::ID, 'prefix' => 'abs1_', 'at' => array( 'taken' => true ) ), INF )
		);
	}
}
