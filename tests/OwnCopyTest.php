<?php
/**
 * The order of a staging copy this site makes of itself
 * (AB_MCP_Own_Copy): its steps in their order, each piece stored before the
 * next one begins, one request at a time, and nothing written over a row
 * that does not read. The workers are stand-ins that note their calls; the
 * database is one of its own here (OwnCopyDatabase), which knows exactly the
 * statements of the two classes. The same against MariaDB, and where the
 * copy goes: tests/integration/OwnCopyPlaceTest.php.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace {

	if ( ! function_exists( 'get_taxonomies' ) ) {
		/** No taxonomy is registered in the unit tests. */
		function get_taxonomies( $args = array(), $output = 'names', $operator = 'and' ) {
			unset( $args, $output, $operator );
			return array();
		}
	}
}

namespace AlphaBridge\Tests {

	use AB_MCP_Auth;
	use AB_MCP_Own_Copy as Copy;
	use PHPUnit\Framework\Attributes\DataProvider;
	use PHPUnit\Framework\Attributes\TestWith;
	use PHPUnit\Framework\TestCase;
	use ReflectionProperty;
	use RuntimeException;

	require_once __DIR__ . '/sync-run-stubs.php';
	require_once __DIR__ . '/../includes/copy/class-own-copy.php';

	/** The database of the order: one row, one lock, the names of the tables. Any other SQL throws. */
	final class OwnCopyDatabase {
		public $options     = 'wp_options';
		public $posts       = 'wp_posts';
		public $terms       = 'wp_terms';
		public $users       = 'wp_users';
		public $usermeta    = 'wp_usermeta';
		public $prefix      = 'wp_';
		public $base_prefix = 'wp_';
		public $dbname      = 'site';
		/** @var string|null The row of the order, null for none. */
		public $row = null;
		/** @var string Who holds the lock: '' nobody, 'us', 'other'. */
		public $holder = '';
		/** @var bool The server grants no lock. */
		public $no_locks = false;
		/** @var array<string,string> The comments of tables that stand under the prefix of a copy, by their names. */
		public $badges = array();
		/** @var string A part of the statements that fail. */
		public $fails = '';
		/** @var string[] What was written, in order. */
		public $writes = array();
		/** @var callable|null Called after each write that succeeded. */
		public $after = null;
		/** @var string[] The values of the last query. */
		private $last = array();

		public function suppress_errors( $suppress = true ) {
			unset( $suppress );
			return false;
		}

		/** The values apart from the text, as JSON after it. */
		public function prepare( $query, ...$args ) {
			return $query . "\0" . json_encode( $args );
		}

		public function get_var( $sql = null ) {
			if ( null === $sql ) {
				// As wpdb: an empty value is null as well.
				return '' === ( $this->last[0] ?? '' ) ? null : $this->last[0];
			}
			$query = explode( "\0", $sql )[0];
			switch ( $query ) {
				case 'SELECT GET_LOCK(%s, 0)':
					if ( $this->no_locks ) {
						return null;
					}
					if ( '' === $this->holder ) {
						$this->holder = 'us';
					}
					return 'us' === $this->holder ? '1' : '0';
				case 'SELECT IS_USED_LOCK(%s) = CONNECTION_ID()':
					return '' === $this->holder ? null : ( 'us' === $this->holder ? '1' : '0' );
				case 'SELECT RELEASE_LOCK(%s)':
					if ( 'us' === $this->holder ) {
						$this->holder = '';
						return '1';
					}
					return null;
			}
			throw new RuntimeException( 'Unexpected SQL: ' . $query );
		}

		public function get_col( $sql = null ) {
			if ( null !== $sql ) {
				throw new RuntimeException( 'Unexpected SQL: ' . $sql );
			}
			return $this->last;
		}

		public function query( $sql ) {
			list( $query, $args ) = explode( "\0", $sql . "\0[]", 3 );
			$args                 = json_decode( $args, true );
			$this->last           = array();
			if ( '' !== $this->fails && false !== strpos( $query, $this->fails ) ) {
				return false;
			}
			switch ( $query ) {
				case 'SHOW TABLES':
					$this->last = array( 'wp_options', 'wp_posts', 'wp_terms' );
					return 3;
				case 'SELECT 1 FROM wp_posts WHERE post_name IN ( %s, %s ) LIMIT 1':
				case 'SELECT 1 FROM wp_terms WHERE slug = %s LIMIT 1':
				case 'SELECT id FROM `abs1_ab_mcp_copy` LIMIT 1':
					return 0;
				case 'SELECT TABLE_COMMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s':
					$this->last = isset( $this->badges[ $args[0] ] ) ? array( $this->badges[ $args[0] ] ) : array();
					return count( $this->last );
				case 'SELECT option_value FROM wp_options WHERE option_name = %s':
					$this->last = null === $this->row ? array() : array( $this->row );
					return count( $this->last );
				case 'INSERT IGNORE INTO wp_options ( option_name, option_value, autoload ) SELECT %s, %s, %s FROM DUAL WHERE IS_USED_LOCK( %s ) = CONNECTION_ID()':
					return null === $this->row && 'us' === $this->holder ? $this->write( $args[1] ) : 0;
				case 'UPDATE wp_options SET option_value = %s WHERE option_name = %s AND CAST( option_value AS BINARY ) = CAST( %s AS BINARY ) AND IS_USED_LOCK( %s ) = CONNECTION_ID()':
					return $args[2] === $this->row && 'us' === $this->holder ? $this->write( $args[0] ) : 0;
			}
			throw new RuntimeException( 'Unexpected SQL: ' . $query );
		}

		private function write( string $value ): int {
			$this->row      = $value;
			$this->writes[] = $value;
			if ( null !== $this->after ) {
				( $this->after )();
			}
			return 1;
		}
	}

	/** In its own processes: to go on with an order loads classes of the takeover the other tests do without. */
	#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
	#[\PHPUnit\Framework\Attributes\PreserveGlobalState( false )]
	final class OwnCopyTest extends TestCase {

		private OwnCopyDatabase $db;

		/** @var array<int,array{0:string,1:array}> Each call of a worker: its step and the at it got. */
		private array $calls = array();

		protected function setUp(): void {
			require_once __DIR__ . '/../includes/sync/class-sync-order.php';
			ab_test_reset();
			self::token( '' );
			$GLOBALS['ab_test_can'] = static fn( string $cap ): bool => 'manage_options' === $cap;
			wp_set_current_user( 7 );
			update_option( 'siteurl', 'https://example.test' );
			$this->db        = new OwnCopyDatabase();
			$GLOBALS['wpdb'] = $this->db;
			$this->calls     = array();
		}

		protected function tearDown(): void {
			unset( $GLOBALS['wpdb'] );
			self::token( '' );
		}

		private static function token( string $hash ): void {
			( new ReflectionProperty( AB_MCP_Auth::class, 'current_token_hash' ) )->setValue( null, $hash );
		}

		/** An order that has begun. */
		private function begun(): array {
			self::assertSame( array( 'state' => 'running', 'code' => '' ), Copy::begin() );
			$order = Copy::state();
			self::assertIsArray( $order );
			return $order;
		}

		/** The next request of the same order: nothing of the last one holds the lock. */
		private function go( array $workers, ?int $limit = null ): array {
			return Copy::go_on( Copy::state()['id'], $workers, $limit );
		}

		/** The row with other values, as if it had been stored so. */
		private function put( array $values ): string {
			$this->db->row    = json_encode( array_merge( json_decode( $this->db->row, true ), $values ) );
			$this->db->writes = array();
			return $this->db->row;
		}

		/**
		 * A worker for every step: two pieces each, unless $others names
		 * another for its step. Each notes its call, and that the row holds
		 * what it got.
		 *
		 * @param array<string,callable> $others
		 * @return array<string,callable>
		 */
		private function workers( array $others = array() ): array {
			$workers = array();
			foreach ( Copy::STEPS as $step ) {
				$work             = $others[ $step ] ?? static fn( array $at ): array => array(
					'done' => 1 === ( $at['n'] ?? 0 ),
					'at'   => array( 'n' => ( $at['n'] ?? 0 ) + 1 ),
					'code' => '',
				);
				$workers[ $step ] = function ( array $order, float $until ) use ( $step, $work ): array {
					$this->calls[] = array( $step, $order['at'] );
					self::assertSame( $order, json_decode( $this->db->row, true ), 'the row holds what the piece begins with' );
					return $work( $order['at'], $until );
				};
			}
			return $workers;
		}

		/** The calls of whole steps of two pieces each. */
		private static function two_each( array $steps ): array {
			$calls = array();
			foreach ( $steps as $step ) {
				$calls[] = array( $step, array() );
				$calls[] = array( $step, array( 'n' => 1 ) );
			}
			return $calls;
		}

		public static function steps(): array {
			$cases = array();
			foreach ( array( 'check', 'prepare', 'tables', 'rows', 'config', 'files', 'report', 'state', 'open' ) as $step ) {
				$cases[ $step ] = array( $step );
			}
			return $cases;
		}

		public function testAnOrderRunsThroughItsStepsInTheirOrder(): void {
			$order = $this->begun();
			self::assertMatchesRegularExpression( '/^[0-9a-f]{32}\z/', $order['id'] );
			self::assertSame( array( 7, 86400, 'staging', 'https://example.test/staging', 'abs1_', 'check', array(), 'running', '', 1 ), array( $order['user_id'], $order['until'] - $order['began'], $order['name'], $order['url'], $order['prefix'], $order['step'], $order['at'], $order['state'], $order['code'], $order['rev'] ) );
			self::assertSame( array(), $this->calls, 'begin() runs no step' );

			self::assertSame( array( 'state' => 'done', 'code' => '' ), $this->go( $this->workers() ) );

			self::assertSame( self::two_each( array_keys( self::steps() ) ), $this->calls );
			self::assertSame( array( 'done', 19 ), array( Copy::state()['state'], Copy::state()['rev'] ), 'one save for each piece' );

			$this->calls = array();
			$row         = $this->db->row;
			self::assertSame( array( 'state' => 'done', 'code' => '' ), $this->go( $this->workers() ) );
			self::assertSame( array(), $this->calls );
			self::assertSame( $row, $this->db->row );
		}

		#[DataProvider( 'steps' )]
		public function testAfterAnAbortTheNextRequestGoesOnWhereItStood( string $step ): void {
			$this->begun();
			$left  = null;
			$abort = function ( array $at ) use ( &$left ): array {
				if ( 2 === ( $at['n'] ?? 0 ) ) {
					$left = $this->db->row;
					throw new RuntimeException( 'The third piece ends here.' );
				}
				return array( 'done' => false, 'at' => array( 'n' => ( $at['n'] ?? 0 ) + 1 ), 'code' => '' );
			};
			self::assertSame( array( 'state' => 'stopped', 'code' => 'error' ), $this->go( $this->workers( array( $step => $abort ) ) ) );
			self::assertSame( array( $step, array( 'n' => 2 ) ), array( Copy::state()['step'], Copy::state()['at'] ) );

			// What a request leaves that died in that piece: the row as it was then.
			self::assertIsString( $left );
			$this->db->row = $left;
			$this->calls   = array();
			$end           = static fn( array $at ): array => array( 'done' => true, 'at' => $at, 'code' => '' );
			self::assertSame( array( 'state' => 'done', 'code' => '' ), $this->go( $this->workers( array( $step => $end ) ) ) );
			$later = array_slice( Copy::STEPS, 1 + (int) array_search( $step, Copy::STEPS, true ) );
			self::assertSame( array_merge( array( array( $step, array( 'n' => 2 ) ) ), self::two_each( $later ) ), $this->calls );
		}

		public function testWhatAStepCountedStaysWithTheOrder(): void {
			self::assertSame( array(), $this->begun()['figures'] );
			$counts = static fn( int $n ): callable => static fn( array $at ): array => array( 'done' => isset( $at['half'] ), 'at' => isset( $at['half'] ) ? array( 'bytes' => $n ) : array( 'half' => true ), 'code' => '' );
			$stops  = static fn(): array => array( 'done' => false, 'at' => array( 'files' => 1 ), 'code' => 'enough' );
			$this->go( $this->workers( array( 'check' => $counts( 5 ), 'rows' => $counts( 7 ), 'files' => $stops ) ) );
			$figures = Copy::state()['figures'];
			self::assertSame( array( 'check', 'prepare', 'tables', 'rows', 'config' ), array_keys( $figures ) );
			self::assertSame( array( array( 'bytes' => 5 ), array( 'bytes' => 7 ) ), array( $figures['check'], $figures['rows'] ) );
			$this->go( $this->workers() );
			self::assertSame( array( 'done', $figures['check'] ), array( Copy::state()['state'], Copy::state()['figures']['check'] ) );
		}

		/** Whoever removes the copy asks for them, at whatever step it stands. */
		public function testTheKeyAndTheStateBeforeTheCopyStayOverEveryStep(): void {
			$this->begun();
			$first = static fn( array $at ): array => array( 'done' => true, 'at' => array( 'start' => 'the state', 'left' => array( 'x' ), 'n' => 1 ), 'code' => '' );
			$later = static fn( array $at ): array => isset( $at['n'] ) ? array( 'done' => true, 'at' => array(), 'code' => '' ) : array( 'done' => false, 'at' => array( 'n' => 1, 'key_id' => 'the key' ), 'code' => '' );
			$stops = static fn(): array => array( 'done' => false, 'at' => array( 'm' => 2 ), 'code' => 'enough' );
			self::assertSame( 'enough', $this->go( $this->workers( array( 'prepare' => $first, 'tables' => $later, 'config' => $stops ) ) )['code'] );
			$kept = array( 'start' => 'the state', 'key_id' => 'the key' );
			self::assertEquals( array( 'config', array( 'm' => 2 ) + $kept ), array( Copy::state()['step'], Copy::state()['at'] ) );
			self::assertEquals( array( array( 'tables', array( 'start' => 'the state' ) ), array( 'rows', $kept ) ), array( $this->calls[3], $this->calls[5] ) );
			// A worker may say them anew.
			$this->go( $this->workers( array( 'config' => static fn(): array => array( 'done' => false, 'at' => array( 'start' => 'another' ), 'code' => 'enough' ) ) ) );
			self::assertEquals( array( 'start' => 'another' ) + $kept, Copy::state()['at'] );
		}

		public static function halts(): array {
			return array(
				'the code of a worker'      => array( array( 'done' => false, 'at' => array( 'n' => 5 ), 'code' => 'full' ), 'full', array( 'n' => 5 ) ),
				'no worker for the step'    => array( null, 'no_worker', array() ),
				'an answer of another form' => array( array( 'done' => 'yes' ), 'error', array() ),
				'an at JSON cannot hold'   => array( array( 'done' => false, 'at' => array( "\xff" ), 'code' => '' ), 'error', array() ),
			);
		}

		#[DataProvider( 'halts' )]
		public function testAStepThatStopsIsTriedAgain( ?array $said, string $code, array $at ): void {
			$this->begun();
			$workers = $this->workers( array( 'tables' => static fn(): array => (array) $said ) );
			if ( null === $said ) {
				unset( $workers['tables'] );
			}
			self::assertSame( array( 'state' => 'stopped', 'code' => $code ), $this->go( $workers ) );
			self::assertNotContains( 'rows', array_column( $this->calls, 0 ) );
			self::assertSame( array( 'tables', $at, 'stopped', $code ), array( Copy::state()['step'], Copy::state()['at'], Copy::state()['state'], Copy::state()['code'] ) );

			$this->calls = array();
			$end         = static fn( array $at ): array => array( 'done' => true, 'at' => $at, 'code' => '' );
			self::assertSame( array( 'state' => 'done', 'code' => '' ), $this->go( $this->workers( array( 'tables' => $end ) ) ) );
			self::assertSame( array( 'tables', $at ), $this->calls[0] );
		}

		public function testTheWorkerOfTheCheckMayGiveAnotherName(): void {
			$this->begun();
			$other = static fn( array $at ): array => array( 'done' => array() !== $at, 'at' => array( 'n' => 1 ), 'code' => '' ) + ( array() === $at ? array( 'name' => 'staging-7' ) : array() );
			$stop  = static fn(): array => array( 'done' => false, 'at' => array(), 'code' => 'enough' );
			self::assertSame( 'enough', $this->go( $this->workers( array( 'check' => $other, 'prepare' => $stop ) ) )['code'] );
			self::assertSame( array( 'prepare', 'staging-7', 'https://example.test/staging-7' ), array( Copy::state()['step'], Copy::state()['name'], Copy::state()['url'] ) );
		}

		#[TestWith( array( 'check', 'live' ) )]
		#[TestWith( array( 'check', 7 ) )]
		#[TestWith( array( 'prepare', 'staging-7' ) )]
		public function testNoOtherStepGivesANameAndNoneThatIsNone( string $step, $name ): void {
			$this->begun();
			$names = static fn(): array => array( 'done' => true, 'at' => array(), 'code' => '', 'name' => $name );
			self::assertSame( 'error', $this->go( $this->workers( array( $step => $names ) ) )['code'] );
			self::assertSame( array( $step, 'staging' ), array( Copy::state()['step'], Copy::state()['name'] ) );
		}

		public function testTheWorkerOfTheTablesMayGiveAnotherPrefixUntilOneIsTaken(): void {
			$this->begun();
			$this->db->badges = array( 'abs1_ab_mcp_copy' => 'of somebody else' );
			$next             = static fn( array $at ): array => array( 'done' => false, 'at' => array( 'n' => 1 ), 'code' => array() === $at ? '' : 'enough' ) + ( array() === $at ? array( 'prefix' => 'abs12_' ) : array() );
			self::assertSame( 'enough', $this->go( $this->workers( array( 'tables' => $next ) ) )['code'] );
			self::assertSame( array( 'tables', 'abs12_', array( 'n' => 1 ) ), array( Copy::state()['step'], Copy::state()['prefix'], Copy::state()['at'] ) );
		}

		#[TestWith( array( 'tables', 'wp_' ) )]
		#[TestWith( array( 'tables', 2 ) )]
		#[TestWith( array( 'check', 'abs2_' ) )]
		#[TestWith( array( 'rows', 'abs2_' ) )]
		#[TestWith( array( 'tables', 'abs2_', true ) )]
		#[TestWith( array( 'tables', 'abs2_', false, 'TABLE_COMMENT' ) )]
		public function testNoOtherPrefixIsTakenForOne( string $step, $prefix, bool $taken = false, string $fails = '' ): void {
			$id               = $this->begun()['id'];
			$this->db->badges = $taken ? array( 'abs1_ab_mcp_copy' => $id ) : array();
			$this->db->fails  = $fails;
			$gives            = static fn(): array => array( 'done' => true, 'at' => array(), 'code' => '', 'prefix' => $prefix );
			self::assertSame( 'error', $this->go( $this->workers( array( $step => $gives ) ) )['code'] );
			self::assertSame( array( $step, 'abs1_' ), array( Copy::state()['step'], Copy::state()['prefix'] ) );
		}

		public function testARequestEndsAfterThePieceThatUsesItsTimeUp(): void {
			$this->begun();
			$slow = static function ( array $at, float $until ): array {
				unset( $at );
				usleep( (int) max( 0, 1000000 * ( $until - microtime( true ) ) ) + 1000 );
				return array( 'done' => false, 'at' => array( 'n' => 1 ), 'code' => '' );
			};
			self::assertSame( array( 'state' => 'running', 'code' => '' ), $this->go( $this->workers( array( 'check' => $slow ) ), 1 ) );
			self::assertSame( array( array( 'check', array() ) ), $this->calls );
			self::assertSame( array( 'n' => 1 ), Copy::state()['at'] );
		}

		#[TestWith( array( 'running', 'running' ) )]
		#[TestWith( array( 'stopped', 'stopped' ) )]
		#[TestWith( array( 'done', 'there' ) )]
		public function testAnOrderThatStandsIsNotBegunAnew( string $state, string $code ): void {
			$this->begun();
			$row = $this->put( array( 'state' => $state ) );
			self::assertSame( array( 'state' => $state, 'code' => $code ), Copy::begin() );
			self::assertSame( $row, $this->db->row );
			self::assertSame( array(), $this->db->writes );
		}

		#[TestWith( array( 'other', false, 'busy' ) )]
		#[TestWith( array( '', true, 'lock' ) )]
		public function testWithoutTheLockNothingRuns( string $holder, bool $no_locks, string $code ): void {
			$id                 = $this->begun()['id'];
			$row                = $this->db->row;
			$this->db->holder   = $holder;
			$this->db->no_locks = $no_locks;
			self::assertSame( $code, Copy::go_on( $id, $this->workers() )['code'] );
			self::assertSame( $code, Copy::begin()['code'] );
			self::assertSame( array(), $this->calls );
			self::assertSame( $row, $this->db->row );
			self::assertSame( $holder, $this->db->holder, 'the lock of another request stays' );
		}

		public function testTheLockIsFreeAfterAWorkerThrew(): void {
			$this->begun();
			$throw = static function (): array {
				throw new RuntimeException( 'This piece ends here.' );
			};
			self::assertSame( 'error', $this->go( $this->workers( array( 'check' => $throw ) ) )['code'] );
			self::assertSame( '', $this->db->holder );
			self::assertFalse( Copy::holds() );
		}

		public function testALockThatIsGoneDuringAPieceEndsTheRequest(): void {
			$this->begun();
			$row  = $this->db->row;
			$lost = function (): array {
				self::assertTrue( Copy::holds() );
				$this->db->holder = 'other';
				return array( 'done' => false, 'at' => array( 'n' => 1 ), 'code' => '' );
			};
			self::assertSame( 'lost', $this->go( $this->workers( array( 'check' => $lost ) ) )['code'] );
			self::assertCount( 1, $this->calls );
			self::assertSame( $row, $this->db->row );
		}

		public function testNoPieceBeginsOnceTheLockIsGone(): void {
			$this->begun();
			$this->db->after = function (): void {
				$this->db->holder = 'other';
			};
			self::assertSame( 'lost', $this->go( $this->workers() )['code'] );
			self::assertCount( 1, $this->calls );
			self::assertSame( array( 'n' => 1 ), Copy::state()['at'] );
		}

		public function testARowThatDoesNotReadIsNeverWrittenOver(): void {
			$id               = $this->begun()['id'];
			$row              = $this->db->row;
			$this->db->writes = array();
			$this->db->fails  = 'SELECT option_value';
			self::assertFalse( Copy::state() );
			self::assertSame( 'unread', Copy::begin()['code'] );
			self::assertSame( 'unread', Copy::go_on( $id, $this->workers() )['code'] );
			self::assertSame( array(), $this->calls );
			self::assertSame( array(), $this->db->writes );
			self::assertSame( $row, $this->db->row );
		}

		#[TestWith( array( '' ) )]
		#[TestWith( array( 'no JSON' ) )]
		#[TestWith( array( '{"id":"0123456789abcdef0123456789abcdef"}' ) )]
		public function testADamagedRowIsNeverWrittenOver( string $row ): void {
			$this->db->row = $row;
			self::assertSame( 'broken', Copy::state() );
			self::assertSame( 'broken', Copy::begin()['code'] );
			self::assertSame( 'broken', Copy::go_on( '0123456789abcdef0123456789abcdef', $this->workers() )['code'] );
			self::assertSame( array(), $this->calls );
			self::assertSame( $row, $this->db->row );
		}

		#[TestWith( array( 'INSERT', 'store' ) )]
		#[TestWith( array( 'SHOW TABLES', 'unread' ) )]
		#[TestWith( array( 'FROM wp_posts', 'unread' ) )]
		#[TestWith( array( 'FROM wp_terms', 'unread' ) )]
		public function testNothingBeginsWhereTheDatabaseFails( string $fails, string $code ): void {
			$this->db->fails = $fails;
			self::assertSame( array( 'state' => '', 'code' => $code ), Copy::begin() );
			self::assertNull( Copy::state() );
			self::assertSame( 'other', Copy::go_on( str_repeat( 'a', 32 ), $this->workers() )['code'] );
			self::assertSame( array(), $this->calls );
		}

		public function testAPieceWhoseStateWasNotStoredIsRepeated(): void {
			$this->begun();
			$row             = $this->db->row;
			$this->db->fails = 'UPDATE';
			self::assertSame( 'store', $this->go( $this->workers() )['code'] );
			self::assertSame( array( array( 'check', array() ) ), $this->calls );
			self::assertSame( $row, $this->db->row );

			$this->db->fails = '';
			$this->calls     = array();
			self::assertSame( 'done', $this->go( $this->workers() )['state'] );
			self::assertSame( self::two_each( Copy::STEPS ), $this->calls );
		}

		public function testAfterADayAnUnfinishedOrderRunsNoMore(): void {
			$this->begun();
			$row = $this->put( array( 'began' => time() - Copy::TTL - 1, 'until' => time() - 1 ) );
			self::assertSame( array( 'state' => 'running', 'code' => 'expired' ), $this->go( $this->workers() ) );
			self::assertSame( array( 'state' => 'running', 'code' => 'expired' ), Copy::begin() );
			self::assertSame( array(), $this->calls );
			self::assertSame( $row, $this->db->row );
		}

		public static function goes(): array {
			return array_map( static fn( string $step ): array => array( $step ), array_combine( Copy::GOES, Copy::GOES ) );
		}

		/** Whatever its age, a copy that goes is not built on, and there is no other one beside it. */
		#[DataProvider( 'goes' )]
		public function testACopyThatGoesIsNotBuiltOn( string $step ): void {
			$this->begun();
			foreach ( array( time() + 100, 1 ) as $until ) {
				$row = $this->put( array( 'state' => 'going', 'step' => $step, 'from' => 'rows', 'until' => $until ) );
				self::assertSame( array( 'state' => 'going', 'code' => 'going' ), $this->go( $this->workers() ) );
				self::assertSame( array( 'state' => 'going', 'code' => 'going' ), Copy::begin() );
				self::assertSame( array( array(), array(), $row ), array( $this->calls, $this->db->writes, $this->db->row ) );
			}
		}

		#[TestWith( array( array( 'state' => 'going', 'step' => 'rows', 'from' => 'rows' ) ) )]
		#[TestWith( array( array( 'state' => 'going', 'step' => 'tables' ) ) )]
		#[TestWith( array( array( 'state' => 'going', 'step' => 'tables', 'from' => 'close' ) ) )]
		#[TestWith( array( array( 'state' => 'stopped', 'step' => 'close', 'from' => 'rows' ) ) )]
		#[TestWith( array( array( 'of' => null ) ) )]
		public function testAStepIsOneOfTheWayTheOrderGoes( array $as ): void {
			$this->begun();
			$this->put( $as );
			self::assertSame( 'broken', Copy::state() );
		}

		/** Another site in the same database has the same row. */
		#[TestWith( array( 'running' ) )]
		#[TestWith( array( 'done' ) )]
		public function testAnOrderOfAnotherSiteIsNotGoneOnWithAndIsReplaced( string $state ): void {
			$id               = $this->begun()['id'];
			$row              = $this->put( array( 'state' => $state ) );
			$this->db->prefix = 'wp2_';
			self::assertSame( array( 'state' => '', 'code' => 'other_site' ), $this->go( $this->workers() ) );
			self::assertSame( array( array(), $row ), array( $this->calls, $this->db->row ) );
			self::assertSame( array( 'state' => 'running', 'code' => '' ), Copy::begin() );
			self::assertNotSame( $id, Copy::state()['id'] );
			self::assertSame( hash( 'sha256', 'wp2_' ), Copy::state()['of'] );
		}

		public static function strangers(): array {
			return array(
				'a connection token' => array( 'token', 'person' ),
				'without the right'  => array( 'right', 'person' ),
				'not logged in'      => array( 'login', 'person' ),
				'a network'          => array( 'network', 'multisite' ),
			);
		}

		#[DataProvider( 'strangers' )]
		public function testOnlyAnAdministratorOfASingleSite( string $as, string $code ): void {
			$id  = $this->begun()['id'];
			$row = $this->db->row;
			array(
				'token'   => static fn() => self::token( str_repeat( 'a', 64 ) ),
				'right'   => static fn() => $GLOBALS['ab_test_can'] = static fn(): bool => false,
				'login'   => static fn() => wp_set_current_user( 0 ),
				'network' => static fn() => $GLOBALS['ab_test_multisite'] = true,
			)[ $as ]();
			self::assertSame( $code, Copy::go_on( $id, $this->workers() )['code'] );
			self::assertSame( array( 'state' => '', 'code' => $code, 'left' => array(), 'table' => '' ), Copy::remove( $id ) );
			self::assertSame( $row, $this->db->row );
			$this->db->row = null;
			self::assertSame( $code, Copy::begin()['code'] );
			self::assertNull( $this->db->row );
			self::assertSame( array(), $this->calls );
		}

		public function testAnotherAdministratorGoesOnWithTheOrderOfThePersonWhoBegan(): void {
			$id  = $this->begun()['id'];
			$row = $this->db->row;
			wp_set_current_user( 8 );
			self::assertSame( 'other', Copy::go_on( str_repeat( '0', 32 ), $this->workers() )['code'] );
			self::assertSame( $row, $this->db->row );
			self::assertSame( array(), $this->calls );

			self::assertSame( 'done', Copy::go_on( $id, $this->workers() )['state'] );
			self::assertSame( 7, Copy::state()['user_id'] );
		}
	}
}
