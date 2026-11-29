<?php
/**
 * The lock for changes takes its row in its own commands (part 2a of the
 * lock, AB_MCP_Change_Lock::claim()), against MariaDB on site A:
 *
 * - T1: a request that ends once its row is its own (in the first call of
 *   the cache right after claim() found it again, A1; in forget_active())
 *   gives the row back at its shutdown: the shutdown function is registered
 *   before the row can be this request's (B2), the lock held from there.
 * - T2: an acquisition whose row is taken over anew (another option_id and
 *   value) before it finds its row again takes no lock (way 9).
 * - T3: of two requests on one fresh row only one owns it: one that stands
 *   already, or one another request writes while claim() runs; a foreign
 *   value with the id of a call names its time (A1, held_elsewhere()).
 * - T8a: a value with the id of a call holds one second longer than a
 *   whole time, by core's rule (WP_Upgrader::create_lock()) and by the rule
 *   of claim(); Run and the journal read its seconds.
 * - T24: an acquisition whose row cannot be read takes no lock: the first
 *   reading fails; finding the row again fails; its removal fails too; a
 *   taker replaces the row before the removal. proof() gives nothing.
 * - T25: an acquisition whose write the database refuses takes no lock: the
 *   DELETE of the takeover; the INSERT.
 * - A2: the cache after a refused acquisition, never emptied by the test:
 *   a row left behind is read from the table and taken over by core after
 *   its time; a row another request wrote is read as it stands.
 * - Option 2 (P1 to P6): a refusal for the row of another request leaves
 *   the cache of the option as not known and names the time of the row as
 *   the table has it, whatever the cache held before (the lock read as
 *   missing, or its expired value) and whichever exit of claim() refused;
 *   no time where the row cannot be read then, or is gone.
 * - C2: the cache writes the list of missing options (notoptions) back only
 *   where its entry of the lock changes.
 * - T5 (part 2b-1, keep()): a refresh leaves a row that is not its own as it
 *   stands, its own row written anew with its seconds + 1 (X1); T7 and T8b,
 *   the case of keep(): a refused UPDATE changes nothing, and the cache
 *   follows it; X14: touch() sets its brake at every try.
 * - T6 (part 2b-2, release()): a release leaves a row that is not its own as
 *   it stands and answers after 2.3; T7 and T8b, the case of release() and
 *   X4; T9: a row is its own only by its option_id and its value (owns(),
 *   proof()); T1 case keep (X2). The value compares as bytes (part 2b-1):
 *   its own value with a blank after it is not its own.
 * - T4 (part 2b-3, no code): the nested sequence of a taker through core
 *   (the steps of core's create_lock() one by one, by_name()) leaves at
 *   most one owner: B replaces the row before A deletes, or after A took,
 *   or writes it anew between A's reading and A's DELETE. T26: every write
 *   of the row by its name (2.5) makes it not its own; a step with a wish
 *   is then not written (part 3-2).
 * - E2 (part 1b): the network of bin/network-site.php stands beside site A,
 *   in processes of its own; its subsite runs the plugin of this working
 *   tree, active for the network; dropped, it leaves no table and no folder.
 * - E2 (part 2): called from that subsite, the lock keeps its row in the
 *   options table of the main site, which proof() names, and the subsite
 *   runs again after each call, no switch open (on_main_site()).
 * - Cases 1, 2 and 4a of the repair after a repeated command (part 1,
 *   claim()): the INSERT or the DELETE of the takeover sent twice, as wpdb
 *   sends one again after error 2006, takes the lock on its own row, also
 *   under AB_MCP_Sync_Run::under_lock(); a finding again that cannot ask
 *   (false without an error text) is failed(), never busy, and after 0
 *   rows of its INSERT names no row of this call as staying.
 * - Cases 3, 3t and 4b of the repair (part 2, row() and keep()): the
 *   UPDATE of keep() sent twice keeps the lock fresh on its own row, also
 *   for a holder that only touches; a reading that cannot ask (false
 *   without an error text) is not readable (null), never no row.
 * - Cases 3b, 3c and 3d and the double fault of case 3t (part 3, keep()):
 *   where the answer of its UPDATE and the reading after it are lost, the
 *   next try takes the pair it reads, an earlier value of its own, and
 *   writes the new value under it once more at most, also for a holder that
 *   only touches; 0 rows of that try: the reading decides.
 * - K1b (release() and keep(), B1 A2, A9, A10, P2 A3 = G-5-41): the
 *   outermost release ends the hold before its DELETE, and after a DELETE
 *   not confirmed the row read decides: no hold without a row (R1); no row
 *   of this call without a holder after a refresh not confirmed (R2) or
 *   after a shutdown once a refresh wrote the row (R3); keep() never answers
 *   yes where a release of this request ended its hold during it (R4); a
 *   rest that stays is given back first by the next take() and by the
 *   shutdown, at most two DELETE each (R5). T7, the case of release(),
 *   answers yes now: the second DELETE under the row read deletes it. T1
 *   and T7 with X4 run their cases one by one (data sets).
 * - K1c (A11, A5, A3, A4): a call of this request from a hook during a
 *   release, at its DELETE or at its switch to the main site, settles or
 *   replaces the rest, and the outer release sends no further command and
 *   leaves the rest as that call left it; the error of a command of the lock
 *   is its own, never a text an earlier command left (R5); the last time PHP
 *   holds is named in each form; R1 checks the hold at the DELETE.
 * - After 0 rows keep() takes the row read for its own only under its own
 *   option_id with the new value, never that value under another option_id;
 *   without an own pair a reading that cannot be read is not its own
 *   (owns()); a row whose value reads as false ('' or '0') holds: busy.
 *   T8a names the answer of each rule where the row holds (core's false,
 *   busy of claim()); T9, T4, T26 and T13 of SyncRunTest count the SELECT
 *   with proof() strictly; T26 compares the later second exactly; cases 2,
 *   3, 3t and R4 count the hit of the command sent twice.
 *
 * The lock has no seam: the faults go through the filter query of wpdb at
 * the command named (pre-check V1); a spoilt command is one the database
 * cannot run, so wpdb::query() answers false with last_error set (V2), and
 * AB_MCP_Change_Lock::row() gives null for that false of its reading. A
 * command sent twice runs once in the filter, then as it is; an empty one
 * makes wpdb answer false before flush(), last_error as the command before
 * left it (core 7.1.3, wpdb::query()).
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_Change_Lock;
use AB_MCP_IT_Process;
use AB_MCP_IT_Sites;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;
use WP_Error;

/**
 * Class ChangeLockTest
 */
final class ChangeLockTest extends TestCase {

	/** An id of a call, as stamp() draws one: 18 digits. */
	private const K = '123456789012345678';

	/** The form of a value with the id of a call. */
	private const STAMP = '/^(\d{1,12})\.\d{18}$/D';

	/** The commands of claim(), by their text (the filter query). */
	private const READ   = '/^SELECT option_id, option_value FROM /';
	private const REFIND = '/^SELECT option_id FROM /';
	private const OVER   = '/^DELETE FROM .* AND option_id = /';
	private const INSERT = '/^INSERT IGNORE INTO /';
	private const CLEAN  = '/^DELETE FROM (?!.*option_id)/';

	/** The UPDATE of keep() under its own pair, by its text; that of a step asked for the own row (Run update_step(), T26) matches it too, and none runs under it. */
	private const KEEP = '/^UPDATE .* AND option_id = /';

	/** The DELETE of release() under its own pair, by its text: since claim() compares byte for byte that of the takeover too, and OVER matches both. */
	private const RELEASE = '/^DELETE FROM .* AND CAST\(option_value AS BINARY\)/';

	/** The first DELETE of the lock in take(): that of the takeover in claim(), whatever its WHERE (T4). */
	private const TAKEOVER = '/^DELETE FROM /';

	/** The sentence of take() where the database refused the lock (failed()). */
	private const FAILED = 'Not started: the database refused a read or write of AlphaBridge\'s lock for changes of the code this site runs';

	/** Its addition where the row this call wrote stays. */
	private const LEFT = 'could not be removed either';

	/** The sentence of take() where no row is read again (held_elsewhere(), A15). */
	private const NONE = 'Not started: AlphaBridge\'s lock for changes of the code this site runs could not be taken for this call, and no row of another request holds it now. Nothing of the site was changed; call again in a moment.';

	protected function setUp(): void {
		AB_MCP_IT_Sites::reset( 'a' );
		self::gone();
	}

	protected function tearDown(): void {
		remove_all_filters( 'query' );
		AB_MCP_Change_Lock::release_all();
		self::gone();
		if ( property_exists( AB_MCP_Change_Lock::class, 'rest' ) ) {
			// A rest no command could give back stays in this process: none for the next test (K1b).
			( new ReflectionProperty( AB_MCP_Change_Lock::class, 'rest' ) )->setValue( null, null );
		}
		\AB_MCP_Sync_Schema::forget();
	}

	/** The lock's name for core's functions. */
	private static function lock_name(): string {
		return substr( AB_MCP_Change_Lock::OPTION, 0, -strlen( '.lock' ) );
	}

	/** The caches of the option emptied, so that the next read comes from the table. */
	private static function forget(): void {
		wp_cache_delete( AB_MCP_Change_Lock::OPTION, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}

	/** No row of the lock. */
	private static function gone(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM `{$wpdb->options}` WHERE option_name = %s", AB_MCP_Change_Lock::OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		self::forget();
	}

	/**
	 * A row of the lock written straight into the table, as another request
	 * leaves it.
	 *
	 * @return array{option_id:string,value:string}
	 */
	private static function put( string $value ): array {
		global $wpdb;
		self::gone();
		$wpdb->query( $wpdb->prepare( "INSERT INTO `{$wpdb->options}` ( option_name, option_value, autoload ) VALUES ( %s, %s, 'off' )", AB_MCP_Change_Lock::OPTION, $value ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		self::forget();
		return self::row();
	}

	/**
	 * Another request takes the row over as a real takeover does: deleted and
	 * written anew with a fresh time, so another option_id and value.
	 *
	 * @return array{option_id:string,value:string}
	 */
	private static function taken_over_anew(): array {
		return self::put( (string) time() );
	}

	/**
	 * The row of the lock as the table has it, past every cache.
	 *
	 * @return array{option_id:string,value:string}|null
	 */
	private static function row(): ?array {
		$row = AB_MCP_IT_Sites::option_row( 'a', AB_MCP_Change_Lock::OPTION );
		return null === $row ? null : array(
			'option_id' => (string) $row['option_id'],
			'value'     => (string) $row['option_value'],
		);
	}

	/**
	 * The option of the lock as the cache alone has it, the table not read:
	 * its value under its key (false without one), whether alloptions names
	 * it, whether notoptions does.
	 *
	 * @return array{0:mixed,1:bool,2:bool}
	 */
	private static function cache(): array {
		$all = wp_cache_get( 'alloptions', 'options' );
		$not = wp_cache_get( 'notoptions', 'options' );
		return array( wp_cache_get( AB_MCP_Change_Lock::OPTION, 'options' ), isset( $all[ AB_MCP_Change_Lock::OPTION ] ), isset( $not[ AB_MCP_Change_Lock::OPTION ] ) );
	}

	/**
	 * What another request does to the row of the lock, in the table only,
	 * so that no cache of this one hears of it: the row that stands goes,
	 * and $value is written anew (another option_id); null: no row.
	 */
	private static function elsewhere( ?string $value ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM `{$wpdb->options}` WHERE option_name = %s", AB_MCP_Change_Lock::OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( null !== $value ) {
			$wpdb->query( $wpdb->prepare( "INSERT INTO `{$wpdb->options}` ( option_name, option_value, autoload ) VALUES ( %s, %s, 'off' )", AB_MCP_Change_Lock::OPTION, $value ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}

	/** The row this request holds as its own (own()). */
	private static function own(): ?array {
		return ( new ReflectionMethod( AB_MCP_Change_Lock::class, 'own' ) )->invoke( null );
	}

	/**
	 * At the first command of the lock (claim(), keep()) whose text matches
	 * $form, once: $fn runs before it and gives the command that runs
	 * (nothing: as it is). The UPDATE of a step asked for the own row names
	 * the lock and matches KEEP too: no step is asked while one is armed.
	 *
	 * @param callable $fn function( string $sql ): ?string.
	 */
	private static function at( string $form, callable $fn ): void {
		$done = false;
		add_filter(
			'query',
			static function ( $sql ) use ( $form, $fn, &$done ) {
				if ( $done || false === strpos( (string) $sql, AB_MCP_Change_Lock::OPTION ) || 1 !== preg_match( $form, (string) $sql ) ) {
					return $sql;
				}
				$done = true;
				return $fn( (string) $sql ) ?? $sql;
			}
		);
	}

	/** The command at $form spoilt: the database cannot run it. */
	private static function spoil( string $form ): void {
		self::at(
			$form,
			static function ( string $sql ): string {
				return 'SPOILT ' . $sql;
			}
		);
	}

	/**
	 * take() with the faults armed, which are taken away after it.
	 *
	 * @return true|WP_Error
	 */
	private static function take(): mixed {
		return self::armed( 'take' );
	}

	/**
	 * A call of the lock (take(), keep(), release(), and row() by reflection)
	 * with the faults armed, which are taken away after it, the errors of the
	 * database not printed: the helper for disturbed calls.
	 */
	private static function armed( string $call ): mixed {
		global $wpdb;
		$quiet = $wpdb->suppress_errors( true );
		try {
			return ( new ReflectionMethod( AB_MCP_Change_Lock::class, $call ) )->invoke( null );
		} finally {
			$wpdb->suppress_errors( $quiet );
			remove_all_filters( 'query' );
		}
	}

	/**
	 * $fn watched: what it gives, the commands it sends that name the lock
	 * (the filter query), the hooks of an option that run. The UPDATE of a
	 * step asked for the own row names the lock too: T26 asks it outside.
	 *
	 * @return array{0:mixed,1:list<string>,2:list<string>}
	 */
	private static function watched( callable $fn ): array {
		$sent  = array();
		$hooks = array();
		$query = static function ( $sql ) use ( &$sent ) {
			if ( str_contains( (string) $sql, AB_MCP_Change_Lock::OPTION ) ) {
				$sent[] = (string) $sql;
			}
			return $sql;
		};
		$all   = static function ( $tag ) use ( &$hooks ) {
			if ( str_contains( (string) $tag, 'option' ) ) {
				$hooks[] = (string) $tag;
			}
		};
		add_filter( 'query', $query );
		add_action( 'all', $all );
		try {
			return array( $fn(), $sent, $hooks );
		} finally {
			remove_filter( 'query', $query );
			remove_action( 'all', $all );
		}
	}

	/** The last try of touch() set $ago seconds back (no waiting). */
	private static function touched( int $ago ): void {
		( new ReflectionProperty( AB_MCP_Change_Lock::class, 'touched' ) )->setValue( null, time() - $ago );
	}

	/** The value of the row written in place by its name, as another writer does: its option_id stays; the caches emptied. */
	private static function in_place( string $value ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "UPDATE `{$wpdb->options}` SET option_value = %s WHERE option_name = %s", $value, AB_MCP_Change_Lock::OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		self::forget();
	}

	/** A blank after the value of the row, written in place by its name: its option_id and every cache as they are (claim() byte for byte). */
	private static function blank_after(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "UPDATE `{$wpdb->options}` SET option_value = CONCAT( option_value, ' ' ) WHERE option_name = %s", AB_MCP_Change_Lock::OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * The own row of this request and its own state at $seconds, the id of
	 * its value kept: the row written in place (no waiting).
	 *
	 * @return string The own value.
	 */
	private static function own_at( int $seconds ): string {
		$own          = self::own();
		$own['value'] = $seconds . strstr( $own['value'], '.' );
		self::in_place( $own['value'] );
		( new ReflectionProperty( AB_MCP_Change_Lock::class, 'own' ) )->setValue( null, $own );
		return $own['value'];
	}

	/**
	 * The rows of T5 (T6 and T9 use them): the table "not own" and its
	 * counter-row own (X1).
	 */
	public static function rows(): array {
		$cases = array( 'gone', 'blank', 'blank after', 'new option_id', 'other value', 'whole second', 'not held', 'own' );
		return array_combine( $cases, array_map( static fn( string $c ): array => array( $c ), $cases ) );
	}

	/** The rows of T9: those of rows(), one that cannot be read, and an id other in its last digit only (X12). */
	public static function proofs(): array {
		return self::rows() + array( 'not readable' => array( 'not readable' ), 'last digit' => array( 'last digit' ) );
	}

	/** The rows of T5: those of rows(), and an id other in its last digit only under its own option_id (A8; as_row() sets it, as for T9). */
	public static function refreshes(): array {
		return self::rows() + array( 'last digit' => array( 'last digit' ) );
	}

	/**
	 * The lock taken, its own state aged by HEARTBEAT (own: 5 seconds ahead
	 * of time(), X1), and its row then set straight in the table as $case
	 * of rows() or proofs() names it.
	 *
	 * @return array{0:string,1:?array} The own value before the row was set; the row as set.
	 */
	private static function as_row( string $case ): array {
		self::assertTrue( AB_MCP_Change_Lock::take() );
		$mine    = self::own_at( 'own' === $case ? time() + 5 : time() - AB_MCP_Change_Lock::HEARTBEAT );
		$seconds = (string) AB_MCP_Change_Lock::seconds( $mine );
		self::touched( AB_MCP_Change_Lock::HEARTBEAT );
		match ( $case ) {
			'gone'          => self::gone(),
			// " 123": the own value with a blank before it, the same option_id; equal only as a number.
			'blank'         => self::in_place( ' ' . $mine ),
			// "123 ": the own value with a blank after it, the same option_id; equal under the collation of MariaDB, not as bytes.
			'blank after'   => self::in_place( $mine . ' ' ),
			'new option_id' => self::put( $mine ),
			'other value'   => self::in_place( $seconds . '.' . self::K ),
			// The same second without an id, the same option_id.
			'whole second'  => self::in_place( $seconds ),
			// No own state: given back, the row written again as it stood.
			'not held'      => array( AB_MCP_Change_Lock::release(), self::put( $mine ) ),
			// X12: the id other in its last digit only, the same seconds and option_id.
			'last digit'    => self::in_place( substr( $mine, 0, -1 ) . ( 9 - (int) substr( $mine, -1 ) ) ),
			'own', 'not readable' => null,
		};
		return array( $mine, self::row() );
	}

	/** The answer of take() for a database that refused the lock; its message. */
	private static function failed( mixed $taken, string $message = '' ): string {
		self::assertInstanceOf( WP_Error::class, $taken, $message );
		self::assertSame( 'ab_mcp_change_failed', $taken->get_error_code(), $taken->get_error_message() );
		self::assertStringStartsWith( self::FAILED, $taken->get_error_message() );
		self::assertNotSame( '', (string) ( $taken->get_error_data()['db_error'] ?? '' ), 'The error of the database in its data.' );
		self::assertFalse( AB_MCP_Change_Lock::held() );
		self::assertNull( self::own(), 'No row of its own.' );
		return $taken->get_error_message();
	}

	/** The answer of take() where another request holds the lock; its message. */
	private static function busy( mixed $taken ): string {
		self::assertInstanceOf( WP_Error::class, $taken );
		self::assertSame( 'ab_mcp_change_busy', $taken->get_error_code(), $taken->get_error_message() );
		self::assertFalse( AB_MCP_Change_Lock::held() );
		self::assertNull( self::own(), 'No row of its own.' );
		return $taken->get_error_message();
	}

	/** The answer of take() where no row is read again (A15): not started, never busy, no row, nothing of the lock in the cache; its message. */
	private static function unconfirmed( mixed $taken ): string {
		self::assertInstanceOf( WP_Error::class, $taken );
		self::assertSame( 'ab_mcp_change_failed', $taken->get_error_code(), 'A15: no row read again, not started, never busy.' );
		self::assertSame( self::NONE, $taken->get_error_message() );
		self::assertSame( array( 'db_error' => '' ), $taken->get_error_data() );
		self::assertFalse( AB_MCP_Change_Lock::held() );
		self::assertNull( self::own(), 'No row of its own.' );
		self::assertNull( self::row(), 'No row.' );
		self::assertSame( array( false, false, false ), self::cache(), 'Nothing of the lock in the cache.' );
		return $taken->get_error_message();
	}

	/** take() without a fault takes the lock, its row of the form <S>.<K>; given back. */
	private static function takes(): void {
		self::assertTrue( AB_MCP_Change_Lock::take() );
		self::assertMatchesRegularExpression( self::STAMP, (string) self::row()['value'] );
		self::assertTrue( AB_MCP_Change_Lock::release() );
		self::assertNull( self::row() );
	}

	/**
	 * A write of the row by its name as Pro's lock gives it to core (2.5), no
	 * class of Pro needed: $way create_lock (WP_Upgrader::create_lock()),
	 * release_lock (WP_Upgrader::release_lock()), update_option
	 * (update_option( OPTION, time() )) or delete ($wpdb->delete() by the
	 * name, no hook); or one of the three steps of core's create_lock() alone
	 * (class-wp-upgrader.php of WordPress 7.1.3): 1081 (release_lock()), 1065
	 * (its INSERT IGNORE word for word), 1087 (its late update_option()).
	 * $seconds stands for time() where given: the same second (X11, T4).
	 *
	 * @return mixed What core gives.
	 */
	private static function by_name( string $way, ?int $seconds = null ): mixed {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		$now = $seconds ?? time();
		return match ( $way ) {
			'create_lock'          => \WP_Upgrader::create_lock( self::lock_name(), AB_MCP_Change_Lock::TIMEOUT ),
			'release_lock', '1081' => \WP_Upgrader::release_lock( self::lock_name() ),
			'update_option'        => update_option( AB_MCP_Change_Lock::OPTION, $now ),
			'delete'               => $wpdb->delete( $wpdb->options, array( 'option_name' => AB_MCP_Change_Lock::OPTION ) ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'1065'                 => $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO `$wpdb->options` ( `option_name`, `option_value`, `autoload` ) VALUES (%s, %s, 'off') /* LOCK */", AB_MCP_Change_Lock::OPTION, $now ) ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'1087'                 => update_option( AB_MCP_Change_Lock::OPTION, $now, false ),
		};
	}

	/**
	 * $fn run as a second Free request on this site (a second Free state):
	 * the state of the lock as a fresh request has it (its rest too, where
	 * the lock has one, K1b), that of this request put back after it.
	 */
	private static function second( callable $fn ): mixed {
		$first = array();
		foreach ( array( 'depth' => 0, 'touched' => 0, 'own' => null, 'id' => null ) + ( property_exists( AB_MCP_Change_Lock::class, 'rest' ) ? array( 'rest' => null ) : array() ) as $name => $fresh ) {
			$property       = new ReflectionProperty( AB_MCP_Change_Lock::class, $name );
			$first[ $name ] = $property->getValue();
			$property->setValue( null, $fresh );
		}
		try {
			return $fn();
		} finally {
			foreach ( $first as $name => $value ) {
				( new ReflectionProperty( AB_MCP_Change_Lock::class, $name ) )->setValue( null, $value );
			}
		}
	}

	/**
	 * At $at no call of Free meets its pair at the row as it stands: owns() no.
	 * Without an own pair ($paired, as the test set it up) proof() gives
	 * nothing; with one its condition holds in a SELECT at no row: 0 rows, the
	 * SELECT run (X5).
	 */
	private static function owns_nothing( string $at, bool $paired ): void {
		self::assertFalse( AB_MCP_Change_Lock::owns( ( new ReflectionMethod( AB_MCP_Change_Lock::class, 'row' ) )->invoke( null ) ), "$at: owns() says no." );
		$proof = AB_MCP_Change_Lock::proof();
		if ( ! $paired ) {
			self::assertNull( $proof, "$at: without an own pair proof() gives nothing." );
			return;
		}
		self::assertIsString( $proof, "$at: proof() gives its condition while its own pair stands." );
		self::assertNotSame( '', $proof, "$at: proof() never gives ''." );
		self::assertSame( 0, self::holds_at( $proof, $at ), "$at: proof() holds at no row." );
	}

	/** The rows a SELECT with the condition of proof() finds, strictly as query() counts them; the SELECT run without an error. */
	private static function holds_at( string $proof, string $at ): mixed {
		global $wpdb;
		$wpdb->last_error = '';
		$rows             = $wpdb->query( "SELECT 1 FROM DUAL WHERE $proof" ); // phpcs:ignore WordPress.DB
		self::assertSame( '', $wpdb->last_error, "$at: the SELECT with the condition of proof() ran." );
		return $rows;
	}

	/** The cases of T4: when B, core's create_lock() step by step, writes the row. */
	public static function takers(): array {
		$cases = array( 'before the DELETE', 'after the take', 'refreshed between' );
		return array_combine( $cases, array_map( static fn( string $c ): array => array( $c ), $cases ) );
	}

	/**
	 * T26: the tables of the runs made and a run of one step, begun without
	 * the lock (this class knows no run otherwise).
	 *
	 * @return int The run.
	 */
	private static function step_begun(): int {
		require_once AB_MCP_DIR . 'includes/sync/class-sync-run.php';
		\AB_MCP_Sync_Schema::forget();
		self::assertIsArray( \AB_MCP_Sync_Schema::install() );
		$made = \AB_MCP_Sync_Run::create(
			array(
				'type'        => 'push',
				'source_id'   => 't26',
				'key_id'      => 't26',
				'pair_print'  => str_repeat( 'a', 64 ),
				'report_hash' => str_repeat( 'a', 64 ),
				'plan_hash'   => str_repeat( 'a', 64 ),
				'user_id'     => (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'],
				'connection'  => \AB_MCP_Sync_Run::connection(),
				'expires'     => time() + 3600,
			),
			array( array( 'op' => 'check', 'phase' => 0, 'depends' => array() ) )
		);
		self::assertIsArray( $made, $made instanceof WP_Error ? $made->get_error_message() : '' );
		self::assertTrue( \AB_MCP_Sync_Run::update_step( (int) $made['run_id'], 1, array( 'state' => 'begun' ), 'planned' ) );
		return (int) $made['run_id'];
	}

	/** The rows of T26: each way of 2.5 that writes the row by its name. */
	public static function writes(): array {
		$cases = array( 'takeover', 'later', 'same second', 'release_lock', 'delete', 'release and take' );
		return array_combine( $cases, array_map( static fn( string $c ): array => array( $c ), $cases ) );
	}

	/** The scenarios of T1, one by one: where the child ends. */
	public static function ends_at(): array {
		$cases = array( 'found again', 'forget_active', 'keep', 'case 3' );
		return array_combine( $cases, array_map( static fn( string $c ): array => array( $c ), $cases ) );
	}

	#[DataProvider( 'ends_at' )]
	public function testARequestThatEndsOnceItsRowIsItsOwnGivesItBackAtShutdown( string $case ): void {
		// T1 (B2, A1): a request of its own whose object cache ends it (exit)
		// with its row taken (held, its value of the form <S>.<K>): 1. in the
		// first call of the cache right after claim() found its row again; 2.
		// in the first wp_cache_delete() of forget_active(). After the child
		// the row is gone, given back by the shutdown function release_all().
		// T1 case keep (X2): the child calls keep() too and ends in the first
		// call of the cache after its UPDATE; its own value stood before it.
		$when = array(
			'found again'   => '! empty( $GLOBALS["ab_t1_found"] )',
			'forget_active' => '"delete" === $how && "alloptions" === $key && "options" === $group',
			'keep'          => '! empty( $GLOBALS["ab_t1_kept"] )',
		);
		if ( 'case 3' !== $case ) {
			self::ends( $when[ $case ], true, ...( 'keep' === $case ? array( 'keep' ) : array() ) );
			return;
		}
		// T1 case 3 (B1): the child ends in the hook query as claim() is to
		// find its row again (REFIND), after its own INSERT. The limit (G1):
		// a request that ends between its own INSERT and $depth = 1 in
		// claim() gives nothing back at its shutdown (release_all() finds no
		// depth), and its row <S>.<K> holds the lock until it is taken over
		// at S + TIMEOUT + 1.
		$left = self::ends( '"query" === $how && 1 === preg_match( "/^SELECT option_id FROM /", $key )', false );
		self::assertSame( $left, self::row()['value'] ?? null, '3: its row <S>.<K> stays after its shutdown.' );
		self::busy( self::take() );
		self::in_place( ( (int) AB_MCP_Change_Lock::seconds( $left ) - AB_MCP_Change_Lock::TIMEOUT - 1 ) . strstr( $left, '.' ) );
		self::assertTrue( AB_MCP_Change_Lock::take(), '3: taken over once aged by TIMEOUT + 1.' );
		self::assertMatchesRegularExpression( self::STAMP, self::own()['value'] );
		self::assertNotSame( $left, self::own()['value'] );
		self::assertTrue( AB_MCP_Change_Lock::release() );
	}

	public function testARequestThatEndsAfterItsRefreshWroteGivesItsRowBackAtShutdown(): void {
		// R3 (B1 A10, K1b): the child calls keep(), and in the hook query its
		// UPDATE runs once there (one row: the new value <S'>.<K>) before the
		// child ends, its own state still the pair before it. Held: the
		// shutdown function deletes under that pair (0 rows), reads its own
		// row under its option_id and deletes it under the pair read: gone.
		self::ends( '"query" === $how && 1 === preg_match( "/^UPDATE .* AND option_id = /", $key ) && empty( $GLOBALS["ab_a10"] ) && ( $GLOBALS["ab_a10"] = true ) && 1 === $GLOBALS["wpdb"]->query( $key )', true, 'keep' );
	}

	/**
	 * A child that takes the lock (and calls $calls of it), ended by its
	 * object cache at the first call where $when holds, or in the hook query
	 * ($how "query", $key the command) (T1). Held then ($held): given back
	 * at its shutdown. Its value as it stood.
	 */
	private static function ends( string $when, bool $held, string ...$calls ): string {
		$dir  = AB_MCP_IT_Process::temp_dir();
		$file = $dir . '/ends-once-its-row-is-its-own.php';
		try {
			file_put_contents(
				$file,
				'<?php' . "\n" .
				'add_filter( "query", static function ( $sql ) {' . "\n" .
				'	$GLOBALS["wp_object_cache"]->ends( "query", (string) $sql, "query" );' . "\n" .
				'	$GLOBALS["ab_t1_found"] = ! empty( $GLOBALS["ab_t1_found"] ) || ( 1 === preg_match( "/^SELECT option_id FROM .* AND CAST\(option_value AS BINARY\) = /", (string) $sql ) && false !== strpos( (string) $sql, AB_MCP_Change_Lock::OPTION ) );' . "\n" .
				'	$GLOBALS["ab_t1_kept"] = ! empty( $GLOBALS["ab_t1_kept"] ) || ( 1 === preg_match( "/^UPDATE .* AND option_id = /", (string) $sql ) && false !== strpos( (string) $sql, AB_MCP_Change_Lock::OPTION ) );' . "\n" .
				'	return $sql;' . "\n" .
				'} );' . "\n" .
				'$GLOBALS["wp_object_cache"] = new class() extends WP_Object_Cache {' . "\n" .
				'	private $ended = false;' . "\n" .
				'	public function get( $key, $group = "default", $force = false, &$found = null ) {' . "\n" .
				'		$this->ends( "get", $key, $group );' . "\n" .
				'		return parent::get( $key, $group, $force, $found );' . "\n" .
				'	}' . "\n" .
				'	public function delete( $key, $group = "default", $deprecated = false ) {' . "\n" .
				'		$this->ends( "delete", $key, $group );' . "\n" .
				'		return parent::delete( $key, $group, $deprecated );' . "\n" .
				'	}' . "\n" .
				'	public function ends( $how, $key, $group ) {' . "\n" .
				'		if ( $this->ended || ! ( ' . $when . ' ) ) {' . "\n" .
				'			return;' . "\n" .
				'		}' . "\n" .
				'		$this->ended = true;' . "\n" .
				'		global $wpdb;' . "\n" .
				'		$row = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM `{$wpdb->options}` WHERE option_name = %s", AB_MCP_Change_Lock::OPTION ) );' . "\n" .
				'		echo "\n@@t1@@" . json_encode( array( "held" => AB_MCP_Change_Lock::held(), "row" => $row ) ) . "\n";' . "\n" .
				'		exit( 0 );' . "\n" .
				'	}' . "\n" .
				'};' . "\n"
			);
			$run = AB_MCP_IT_Process::run(
				AB_MCP_IT_Process::child_command( 'a' ),
				(string) json_encode(
					array(
						'require' => array( $file ),
						'calls'   => array_map( static fn( string $c ): array => array( 'call' => "AB_MCP_Change_Lock::$c" ), array( 'take', ...$calls ) ),
					)
				),
				120
			);
		} finally {
			AB_MCP_IT_Process::remove_tree( $dir );
		}
		self::assertSame( 0, $run['exit'], $run['stderr'] );
		self::assertSame( 1, preg_match( '/^@@t1@@(.*)$/m', $run['stdout'], $m ), $run['stdout'] . $run['stderr'] );
		$seen = json_decode( $m[1], true );
		self::assertSame( $held, $seen['held'], "Ended with the lock held or not, at $when." );
		self::assertMatchesRegularExpression( self::STAMP, (string) $seen['row'], "Its row stood then, at $when." );
		self::forget();
		if ( $held ) {
			self::assertNull( self::row(), "Given back at its shutdown, ended at $when." );
			self::takes();
		}
		return (string) $seen['row'];
	}

	public function testAnAcquisitionThatPausedLongerThanTheTimeoutTakesNoLock(): void {
		// T2 (way 9): before claim() finds its row again under its name and
		// its value, another request takes it over anew.
		$other = null;
		self::at(
			self::REFIND,
			static function ( string $sql ) use ( &$other ): string {
				self::assertMatchesRegularExpression( self::STAMP, (string) self::row()['value'], 'Its own INSERT stood.' );
				$other = self::taken_over_anew();
				return $sql;
			}
		);
		$taken = self::take();
		self::assertNotNull( $other, 'Taken over before it found its row again.' );
		self::busy( $taken );
		self::assertSame( $other, self::row(), 'The row keeps the option_id and the value of the other.' );
		self::gone();
		self::takes();
	}

	public function testOfTwoRequestsOnOneFreshRowOnlyOneOwnsIt(): void {
		// T3 (way 10). 1. A fresh row of another request stands already, a
		// value with the id of a call: busy, the row as it was; its time is
		// its seconds (A1, held_elsewhere()).
		$s     = time() - 10;
		$stood = self::put( $s . '.' . self::K );
		$text  = self::busy( self::take() );
		self::assertSame( $stood, self::row(), 'The row stays as it was written, no DELETE hit it.' );
		self::assertStringContainsString( sprintf( 'Its time was written at %s UTC.', gmdate( 'H:i', $s ) ), $text );

		// 2. Another request writes it while claim() runs, before its INSERT.
		self::gone();
		$other = null;
		self::at(
			self::INSERT,
			static function ( string $sql ) use ( &$other ): string {
				$other = self::put( (string) time() );
				return $sql;
			}
		);
		self::busy( self::take() );
		self::assertNotNull( $other );
		self::assertSame( $other, self::row(), 'The row stays as the other wrote it, no DELETE hit it.' );
		self::gone();
		self::takes();
	}

	/** The rows of a value that reads as false in PHP: '' and '0'. */
	public static function false_values(): array {
		return array(
			'empty' => array( '' ),
			'zero'  => array( '0' ),
		);
	}

	#[DataProvider( 'false_values' )]
	public function testARowWhoseValueReadsAsFalseHoldsAndStays( string $value ): void {
		// claim() takes core's rule (create_lock()): a row that stands with a
		// value that reads as false bails and is not taken over: busy, the row
		// stays with its option_id and value.
		$case  = '' === $value ? 'empty' : 'zero';
		$stood = self::put( $value );
		self::assertSame( $value, $stood['value'], "$case: the row stands with its value." );
		$taken = self::take();
		self::assertNotTrue( $taken, "$case: take() does not take it over." );
		self::busy( $taken );
		self::assertSame( $stood, self::row(), "$case: the row stays with its option_id and value." );
	}

	#[DataProvider( 'takers' )]
	public function testTheNestedSequenceOfATakerThroughCoreLeavesAtMostOneOwner( string $case ): void {
		// T4 (ways 10, 11): an expired row that A (Free, claim()) and B (core's
		// create_lock()) both read; B is core's three steps alone (by_name():
		// 1081, 1065, 1087) in one second, nested through the filter query at
		// the DELETE of A's takeover; core's late write 1087 comes last, then a
		// keep() of A and a take() from a second Free state. before the DELETE:
		// B replaces the row before A deletes; after the take: B replaces it
		// after A took, in the second of A's value; refreshed between: B, whose
		// row aged while it paused, writes it anew between A's reading and A's
		// DELETE. After no step does a call of Free meet its pair at a row B
		// wrote.
		$s      = time();
		$paired = false;
		$b      = static function ( string ...$steps ) use ( $case, &$s, &$paired ): void {
			foreach ( $steps as $step ) {
				self::by_name( $step, $s );
				self::owns_nothing( "$case, B $step", $paired );
			}
		};
		self::put( (string) ( $s - AB_MCP_Change_Lock::TIMEOUT - 1 ) );
		if ( 'refreshed between' === $case ) {
			// B took the expired row and paused past TIMEOUT before its late write: its row aged in place (no waiting).
			$b( '1081', '1065' );
			self::in_place( (string) ( $s - AB_MCP_Change_Lock::TIMEOUT - 1 ) );
		}
		$theirs = null;
		if ( 'after the take' !== $case ) {
			self::at(
				self::TAKEOVER,
				static function ( string $sql ) use ( $case, $b, &$theirs ): string {
					$b( ...( 'before the DELETE' === $case ? array( '1081', '1065' ) : array( '1087' ) ) );
					$theirs = self::row();
					return $sql;
				}
			);
		}
		$taken = self::take();
		if ( 'after the take' === $case ) {
			self::assertTrue( $taken, "$case: A takes the expired row over." );
			$paired = true;
			$mine   = self::own();
			$s      = (int) AB_MCP_Change_Lock::seconds( $mine['value'] );
			$b( '1081', '1065', '1087' );
			$theirs = self::row();
			self::assertFalse( self::armed( 'keep' ), "$case: keep() of A answers no." );
			self::assertSame( $mine, self::own(), "$case: after the no of keep() its own state stands (way 8)." );
			self::assertIsString( AB_MCP_Change_Lock::proof(), "$case: proof() gives its condition while its own state stands (X5)." );
		} else {
			self::assertNotNull( $theirs, "$case: B wrote at the DELETE of the takeover." );
			self::busy( $taken );
			if ( 'before the DELETE' === $case ) {
				$b( '1087' );
			}
			self::assertFalse( self::armed( 'keep' ), "$case: keep() of A answers no." );
		}
		self::owns_nothing( "$case, keep()", $paired );
		self::assertSame( (string) $s, $theirs['value'], "$case: B's row carries its second." );
		self::assertSame( $theirs, self::row(), "$case: the row is B's, its option_id and value, also after the late write." );
		self::second( static fn(): string => self::busy( AB_MCP_Change_Lock::take() ) );
		self::owns_nothing( "$case, the second take()", $paired );
		self::assertSame( $theirs, self::row(), "$case: the row stays B's." );
	}

	public function testAValueWithTheIdOfTheCallHoldsOneSecondLongerThanAWholeTime(): void {
		// T8a (V3): each line against core's create_lock(), then against
		// claim(); a line whose second turned while it ran runs again. Where
		// it holds, core answers false and claim() busy, each by itself.
		$lines = array(
			'a whole time at TIMEOUT - 1' => array( AB_MCP_Change_Lock::TIMEOUT - 1, '', true ),
			'a whole time at TIMEOUT'     => array( AB_MCP_Change_Lock::TIMEOUT, '', false ),
			'<S>.<K> at TIMEOUT'          => array( AB_MCP_Change_Lock::TIMEOUT, '.' . self::K, true ),
			'<S>.<K> at TIMEOUT + 1'      => array( AB_MCP_Change_Lock::TIMEOUT + 1, '.' . self::K, false ),
		);
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		foreach ( $lines as $line => list( $age, $id, $holds ) ) {
			foreach ( array( 'core', 'claim' ) as $rule ) {
				for ( $try = 1; $try <= 3; $try++ ) {
					$now   = time();
					$stood = self::put( ( $now - $age ) . $id );
					$taken = 'core' === $rule ? \WP_Upgrader::create_lock( self::lock_name(), AB_MCP_Change_Lock::TIMEOUT ) : AB_MCP_Change_Lock::take();
					$same  = time() === $now;
					$after = self::row();
					if ( true === $taken && 'claim' === $rule ) {
						self::assertTrue( AB_MCP_Change_Lock::release() );
					}
					self::gone();
					if ( $same ) {
						break;
					}
				}
				self::assertTrue( $same, "$line, $rule: within one second." );
				if ( $holds ) {
					if ( 'core' === $rule ) {
						self::assertFalse( $taken, "$line, $rule: it holds." );
					} else {
						self::assertInstanceOf( WP_Error::class, $taken, "$line, $rule: it holds." );
						self::assertSame( 'ab_mcp_change_busy', $taken->get_error_code(), "$line, $rule: it holds, busy." );
					}
					self::assertSame( $stood, $after, "$line, $rule: the row stays." );
				} else {
					self::assertTrue( $taken, "$line, $rule: taken over." );
					self::assertNotSame( $stood, $after, "$line, $rule: the row is new." );
				}
			}
		}

		// Run (lock_since(), lock_fresh()) and the journal (change_running())
		// read the seconds of a fresh value with the id of a call.
		$s = time() - 10;
		self::put( $s . '.' . self::K );
		self::assertSame( $s, ( new ReflectionMethod( \AB_MCP_Sync_Run::class, 'lock_since' ) )->invoke( null ) );
		self::assertTrue( \AB_MCP_Sync_Run::lock_fresh() );
		self::assertTrue( ( new ReflectionMethod( \AB_MCP_Site_Address_Journal::class, 'change_running' ) )->invoke( null ) );
	}

	public function testTheTimeOfATakeoverIsReadFromTheValueOfItsRow(): void {
		// C1 (N4 with X7): AB_MCP_Change_Lock::taken_over_at(), the one rule
		// of the time a row is taken over at, rounded up to the full minute:
		// S + TIMEOUT + 1 for <S>.<K>, S + TIMEOUT for a whole number S, each
		// a second before, at and after a full minute M. Null for any other
		// value. No waiting.
		$m = 1700000400;
		foreach ( array( -1 => $m, 0 => $m, 1 => $m + 60 ) as $d => $at ) {
			self::assertSame( $at, AB_MCP_Change_Lock::taken_over_at( ( $m + $d - AB_MCP_Change_Lock::TIMEOUT - 1 ) . '.' . self::K ), "<S>.<K> taken over at M $d." );
			self::assertSame( $at, AB_MCP_Change_Lock::taken_over_at( (string) ( $m + $d - AB_MCP_Change_Lock::TIMEOUT ) ), "A whole number taken over at M $d." );
		}
		foreach ( array( false, '', '0', ' 123', 'text' ) as $value ) {
			self::assertNull( AB_MCP_Change_Lock::taken_over_at( $value ), var_export( $value, true ) );
		}
		// X7: under_lock() of Run under a fresh row of another request,
		// <S>.<K> with S on a full minute, names S + 660.
		$s = intdiv( time(), 60 ) * 60;
		self::put( $s . '.' . self::K );
		$busy = \AB_MCP_Sync_Run::under_lock( static fn() => self::fail( 'Run under a lock another request holds.' ), 'Run 7 takes no step.' );
		self::assertInstanceOf( WP_Error::class, $busy );
		self::assertSame( 'ab_mcp_sync_run_busy', $busy->get_error_code() );
		self::assertStringContainsString( sprintf( 'is taken over from %s UTC.', gmdate( 'H:i', $s + 660 ) ), $busy->get_error_message() );
	}

	public function testAWholeNumberGivenAsAnIntIsTakenOverAtItsOwnTime(): void {
		// A7 (a): an int S as a persistent object cache gives back core's
		// add_option( ..., time() ), with S + TIMEOUT on a full minute, so that
		// a second too many would name 60 s more. Null where it names no time.
		$s = 1700000400 - AB_MCP_Change_Lock::TIMEOUT;
		self::assertSame( 1700000400, AB_MCP_Change_Lock::taken_over_at( $s ) );
		foreach ( array( 0, -1, 1000000000000 ) as $value ) {
			self::assertNull( AB_MCP_Change_Lock::taken_over_at( $value ), (string) $value );
		}
	}

	/** The forms of the seconds at the last time PHP holds (K1c, A3): an int, its digits, a value with the id of a call. */
	public static function last_times(): array {
		$forms = array( 'int', 'digits', 'with id' );
		return array_combine( $forms, array_map( static fn( string $f ): array => array( $f ), $forms ) );
	}

	#[DataProvider( 'last_times' )]
	public function testTheLastTimePhpHoldsIsNamedAndTheNextSecondsNameNone( string $form ): void {
		// K1c (A3): the last seconds whose time, rounded up to the full minute, PHP holds, and the seconds after them, which name
		// none; both set here by hand, not by the rule of the class. 32-bit PHP: the last full minute below PHP_INT_MAX is
		// 2147483640, so 2147483040 (an int or its digits) and 2147483039 with the id of a call, taken over a second later.
		// 64-bit PHP: the seconds end at 12 digits, and 999999999999 names 1000000000620 in each form.
		list( $last, $at ) = 4 === PHP_INT_SIZE ? array( 'with id' === $form ? 2147483039 : 2147483040, 2147483640 ) : array( 999999999999, 1000000000620 );
		$as                = static fn( int $s ): mixed => match ( $form ) {
			'int'     => $s,
			'digits'  => (string) $s,
			'with id' => $s . '.' . self::K,
		};
		self::assertSame( $at, AB_MCP_Change_Lock::taken_over_at( $as( $last ) ), "$form: the last seconds name their time." );
		self::assertNull( AB_MCP_Change_Lock::taken_over_at( $as( $last + 1 ) ), "$form: the seconds after them name no time." );
	}

	public function testARunNamesTheTimeOfAnIntTheCacheGivesForTheRowOfAnotherRequest(): void {
		// A7 (b): a fresh row of another request, (string) S with S on a full
		// minute; at the second reading (held_elsewhere(), after cached( false ))
		// the cache gets S as an int, as a persistent object cache gives back
		// core's add_option( ..., time() ). under_lock() names S + TIMEOUT.
		$s = intdiv( time(), 60 ) * 60 - 180;
		self::put( (string) $s );
		$hit   = false;
		$types = array();
		self::at_second(
			self::READ,
			static function () use ( $s, &$hit ): ?string {
				$hit = true;
				wp_cache_set( AB_MCP_Change_Lock::OPTION, $s, 'options' );
				return null;
			}
		);
		$seen = static function ( $value ) use ( &$types ) {
			$types[] = get_debug_type( $value );
			return $value;
		};
		add_filter( 'option_' . AB_MCP_Change_Lock::OPTION, $seen );
		$busy = \AB_MCP_Sync_Run::under_lock( static fn() => self::fail( 'Run under a lock another request holds.' ), 'Run 7 takes no step.' );
		remove_filter( 'option_' . AB_MCP_Change_Lock::OPTION, $seen );
		self::assertTrue( $hit, 'A7: the second reading of the row met.' );
		self::assertSame( array( 'int' ), array_values( array_unique( $types ) ), 'A7: the option read later as an int.' );
		self::assertInstanceOf( WP_Error::class, $busy );
		self::assertSame( 'ab_mcp_sync_run_busy', $busy->get_error_code() );
		self::assertStringContainsString( sprintf( 'is taken over from %s UTC.', gmdate( 'H:i', $s + AB_MCP_Change_Lock::TIMEOUT ) ), $busy->get_error_message(), 'A7: the time of the int the cache gives, not that of the clock.' );
	}

	public function testTheValueOfARowItTakesHasAnIdOf18DigitsTheFirstNot0(): void {
		// A1: the id drawn as two numbers that 32-bit PHP holds keeps the form of stamp().
		self::assertTrue( AB_MCP_Change_Lock::take() );
		self::assertMatchesRegularExpression( '/^\d{1,12}\.[1-9]\d{17}\z/', (string) self::row()['value'] );
		self::assertTrue( AB_MCP_Change_Lock::release() );
	}

	public function testAnAcquisitionWhoseRowCannotBeReadTakesNoLock(): void {
		// T24. 1. The first reading fails: no row written, one that stands
		// (here expired) untouched.
		foreach ( array( 'no row' => null, 'an expired row' => (string) ( time() - AB_MCP_Change_Lock::TIMEOUT - 100 ) ) as $case => $value ) {
			$stood = null === $value ? null : self::put( $value );
			self::spoil( self::READ );
			self::assertStringNotContainsString( self::LEFT, self::failed( self::take(), "$case: create() passes on the error of the first lock read." ), $case );
			self::assertNull( AB_MCP_Change_Lock::proof(), "1, $case: proof() gives nothing." );
			self::assertSame( $stood, self::row(), "1, $case: nothing written." );
			AB_MCP_Change_Lock::release_all();
			self::assertSame( $stood, self::row(), "1, $case: the shutdown deletes nothing." );
			self::forget();
			self::takes();
		}

		// 2. Finding the row again after its own INSERT fails: the row just
		// written is gone again.
		$written = null;
		self::at(
			self::REFIND,
			static function ( string $sql ) use ( &$written ): string {
				$written = self::row();
				return 'SPOILT ' . $sql;
			}
		);
		self::assertStringNotContainsString( self::LEFT, self::failed( self::take() ) );
		self::assertNull( AB_MCP_Change_Lock::proof(), '2: proof() gives nothing.' );
		self::assertMatchesRegularExpression( self::STAMP, (string) $written['value'], '2: its INSERT stood.' );
		self::assertNull( self::row(), '2: the row just written is gone again.' );
		AB_MCP_Change_Lock::release_all();
		self::assertNull( self::row() );
		self::takes();

		// 3. Its removal fails too: the row stays, and the sentence names the
		// time it is taken over at, S + TIMEOUT + 1 (T8a) rounded up to the
		// full minute (C1).
		self::assertFalse( get_option( AB_MCP_Change_Lock::OPTION ), '3: read before, as missing.' );
		self::spoil( self::REFIND );
		self::spoil( self::CLEAN );
		$text = self::failed( self::take() );
		self::assertNull( AB_MCP_Change_Lock::proof(), '3: proof() gives nothing.' );
		$left = self::row();
		self::assertNotNull( $left, '3: its row stays.' );
		self::assertSame( 1, preg_match( self::STAMP, $left['value'], $m ) );
		self::assertStringContainsString( sprintf( 'The row this call wrote for the lock could not be removed either; it holds the lock until it is taken over at %s UTC.', gmdate( 'H:i', intdiv( (int) $m[1] + AB_MCP_Change_Lock::TIMEOUT + 1 + 59, 60 ) * 60 ) ), $text );
		AB_MCP_Change_Lock::release_all();
		self::assertSame( $left, self::row(), '3: the shutdown deletes nothing.' );
		self::assertSame( $left['value'], get_option( AB_MCP_Change_Lock::OPTION ), '3: read from the table, the cache not emptied (A2).' );
		self::busy( AB_MCP_Change_Lock::take() );
		self::assertSame( $left, self::row() );
		self::gone();

		// 4. Finding it again fails, and a taker replaces the row before the
		// removal: the taker's row stands.
		$other = null;
		self::spoil( self::REFIND );
		self::at(
			self::CLEAN,
			static function ( string $sql ) use ( &$other ): string {
				$other = self::taken_over_anew();
				return $sql;
			}
		);
		self::assertStringNotContainsString( self::LEFT, self::failed( self::take() ), '4: no own row is said to hold the lock.' );
		self::assertNull( AB_MCP_Change_Lock::proof(), '4: proof() gives nothing.' );
		self::assertNotNull( $other );
		self::assertSame( $other, self::row(), "4: the taker's row stands with its option_id and value." );
		AB_MCP_Change_Lock::release_all();
		self::assertSame( $other, self::row(), '4: the shutdown deletes nothing.' );
		self::forget();
		self::busy( AB_MCP_Change_Lock::take() );
		self::assertSame( $other, self::row() );
	}

	public function testItsRowIsFoundAgainAndClearedByItsBytesOnly(): void {
		// claim() byte for byte (:358, :361): before its row is found again,
		// its value gets a blank after it in place (its option_id and the
		// caches as they are), equal under the collation of MariaDB, not as
		// bytes. i. Found again undisturbed: not its own, busy. ii. The
		// finding spoilt: its clearing under its own value leaves the row.
		foreach ( array( 'found', 'cleared' ) as $case ) {
			$changed = null;
			self::at(
				self::REFIND,
				static function ( string $sql ) use ( &$changed ): ?string {
					self::blank_after();
					$changed = self::row();
					return null;
				}
			);
			if ( 'cleared' === $case ) {
				self::spoil( self::REFIND );
				self::assertStringNotContainsString( self::LEFT, self::failed( self::take() ) );
			} else {
				self::busy( self::take() );
			}
			self::assertMatchesRegularExpression( '/^\d{1,12}\.\d{18} $/D', (string) $changed['value'], "$case: its own value with a blank after it." );
			self::assertSame( $changed, self::row(), "$case: the changed row stays." );
			self::gone();
		}
	}

	public function testAnAcquisitionWhoseWriteTheDatabaseRefusesTakesNoLock(): void {
		// T25. 1. The DELETE of the takeover of an expired row: the row stays
		// with its option_id and value.
		$expired = (string) ( time() - AB_MCP_Change_Lock::TIMEOUT - 100 );
		$stood   = self::put( $expired );
		self::spoil( self::OVER );
		self::failed( self::take() );
		self::assertSame( $stood, self::row(), '1: the expired row stands as it was.' );
		self::forget();
		self::takes();

		// 2. The INSERT: no row (the expired one is cleared).
		self::put( $expired );
		self::spoil( self::INSERT );
		self::failed( self::take() );
		self::assertNull( self::row(), '2: no row.' );
		self::forget();
		self::takes();
	}

	public function testTheCacheOfARefusedAcquisitionReadsTheRowAsItStands(): void {
		// A2, the cache never emptied by the test. 1. An expired row stands,
		// read before (so in the cache); finding the row again and its removal
		// are refused, its row stays. Once its time passed (its seconds set
		// back in the table only), it is read from the table and core takes
		// it over.
		global $wpdb;
		$expired = (string) ( time() - AB_MCP_Change_Lock::TIMEOUT - 100 );
		self::put( $expired );
		self::assertSame( $expired, get_option( AB_MCP_Change_Lock::OPTION ), '1: read before.' );
		self::spoil( self::REFIND );
		self::spoil( self::CLEAN );
		self::assertStringContainsString( self::LEFT, self::failed( self::take() ) );
		self::assertSame( 1, preg_match( self::STAMP, (string) self::row()['value'], $m ), '1: its row stays.' );
		$aged = ( (int) $m[1] - AB_MCP_Change_Lock::TIMEOUT - 2 ) . substr( $m[0], strlen( $m[1] ) );
		$wpdb->query( $wpdb->prepare( "UPDATE `{$wpdb->options}` SET option_value = %s WHERE option_name = %s", $aged, AB_MCP_Change_Lock::OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		self::assertSame( $aged, get_option( AB_MCP_Change_Lock::OPTION ), '1: read from the table.' );
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		self::assertTrue( \WP_Upgrader::create_lock( self::lock_name(), AB_MCP_Change_Lock::TIMEOUT ), '1: core takes it over after its time.' );
		self::assertMatchesRegularExpression( '/^\d+$/D', (string) self::row()['value'], '1: the row of core.' );

		// 2. An expired row, read before; before its row is found again,
		// another request writes its time by name (as core does), in the table
		// only: busy, and read as the other wrote it.
		self::put( $expired );
		self::assertSame( $expired, get_option( AB_MCP_Change_Lock::OPTION ), '2: read before.' );
		$other = (string) time();
		self::at(
			self::REFIND,
			static function ( string $sql ) use ( $other ): string {
				global $wpdb;
				$wpdb->query( $wpdb->prepare( "UPDATE `{$wpdb->options}` SET option_value = %s WHERE option_name = %s", $other, AB_MCP_Change_Lock::OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				return $sql;
			}
		);
		self::busy( self::take() );
		self::assertSame( $other, get_option( AB_MCP_Change_Lock::OPTION ), '2: read as the other wrote it.' );
	}

	/**
	 * The refusals of Option 2 (P1 to P6), each a test of its own.
	 *
	 * @return array<string,array{0:string}>
	 */
	public static function refusals(): array {
		return array( 'P1' => array( 'P1' ), 'P2' => array( 'P2' ), 'P3' => array( 'P3' ), 'P4' => array( 'P4' ), 'P5' => array( 'P5' ), 'P6a' => array( 'P6a' ), 'P6b' => array( 'P6b' ), 'P4b' => array( 'P4b' ) );
	}

	#[DataProvider( 'refusals' )]
	public function testARefusalLeavesTheCacheOfTheLockNotKnownAndNamesTheTimeOfItsRow( string $case ): void {
		// Option 2 with F9 (the second finding of the class "cache of the
		// option in claim()"). Before take() the cache holds a wrong state,
		// made by get_option() and shown by the cache alone: the lock in
		// notoptions, or its expired value under its key. Another request
		// then writes the row, in the table only, before the command of
		// claim() named. The test never empties the cache.
		$old   = (string) ( time() - AB_MCP_Change_Lock::TIMEOUT - 100 );
		$late  = (string) ( time() - AB_MCP_Change_Lock::TIMEOUT - 50 );
		$new   = (string) ( time() - 5 );
		$write = static fn( ?string $value ): callable => static fn() => self::elsewhere( $value );
		// Per case: whether an expired row stands before; what happens before
		// which command; the value that stands after; whether its time is named.
		list( $expired, $meanwhile, $stands, $named ) = array(
			// E8: its own INSERT stood; the row is written anew, with a time that expired already, before it is found again.
			'P1'  => array( false, array( array( self::REFIND, $write( $late ) ) ), $late, true ),
			// E8 after a takeover: a reader enters the lock as missing between the DELETE and the INSERT; then as P1.
			'P2'  => array( true, array( array( self::INSERT, static fn() => self::assertFalse( get_option( AB_MCP_Change_Lock::OPTION ) ) ), array( self::REFIND, $write( $late ) ) ), $late, true ),
			// E6: a fresh row is written before the INSERT.
			'P3'  => array( false, array( array( self::INSERT, $write( $new ) ) ), $new, true ),
			// E4: the expired row is replaced by a fresh one before the DELETE of the takeover.
			'P4'  => array( true, array( array( self::OVER, $write( $new ) ) ), $new, true ),
			// claim() byte for byte (:347): the expired row gets a blank after its value in place before the DELETE of the takeover, its option_id and the caches as they are; equal under the collation of MariaDB, not as bytes. Its value names no time.
			'P4b' => array( true, array( array( self::OVER, static fn() => self::blank_after() ) ), $old . ' ', false ),
			// E2: a fresh row stands at the first reading.
			'P5'  => array( false, array( array( self::READ, $write( $new ) ) ), $new, true ),
			// F9, after a first reading that went well, as P3: the reading of the time fails (a); the row is gone before it (b); neither is busy (A15).
			'P6a' => array( false, array( array( self::INSERT, $write( $new ) ), array( self::INSERT, static fn() => self::spoil( self::READ ) ) ), $new, false ),
			'P6b' => array( false, array( array( self::INSERT, $write( $new ) ), array( self::INSERT, static fn() => self::at( self::READ, $write( null ) ) ) ), null, false ),
		)[ $case ];
		if ( $expired ) {
			self::elsewhere( $old );
		}
		self::assertSame( $expired ? $old : false, get_option( AB_MCP_Change_Lock::OPTION ), "$case: read before." );
		self::assertSame( array( $expired ? $old : false, false, ! $expired ), self::cache(), "$case: the cache holds what was read, the expired value under its key or the lock in notoptions." );
		foreach ( $meanwhile as list( $form, $fn ) ) {
			self::at( $form, $fn );
		}
		$taken = self::take();
		// A15: the reading of the time fails, the error of the database (P6a); the row is gone, no row holds it (P6b).
		$text = 'P6a' === $case ? self::failed( $taken ) : ( 'P6b' === $case ? self::unconfirmed( $taken ) : self::busy( $taken ) );
		self::assertSame( array( false, false, false ), self::cache(), "$case: the refusal leaves no entry of the lock in the cache (its key, alloptions, notoptions), read from the cache alone." );
		self::assertSame( $stands, self::row()['value'] ?? null, "$case: the row as the other request left it." );
		self::assertSame( $named, str_contains( $text, 'Its time was written at' ), "$case: a time only where the row was read." );
		if ( ! $named ) {
			return;
		}
		self::assertStringContainsString( sprintf( 'Its time was written at %s UTC.', gmdate( 'H:i', (int) $stands ) ), $text, "$case: the time of the row as the table has it." );
		self::assertSame( $stands, get_option( AB_MCP_Change_Lock::OPTION ), "$case: read from the table, the cache not emptied." );
		if ( $late === $stands ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
			self::assertTrue( \WP_Upgrader::create_lock( self::lock_name(), AB_MCP_Change_Lock::TIMEOUT ), "$case: core takes the expired row over." );
		}
	}

	public function testARowGoneBeforeItIsFoundAgainIsNoRefusalAsBusy(): void {
		// A15, way :409: after the INSERT IGNORE of the acquisition its own row
		// goes before it is found again (once, at REFIND, by its value); the
		// SELECT runs as it is and finds none.
		self::at(
			self::REFIND,
			static function ( string $sql ): ?string {
				global $wpdb;
				self::assertSame( 1, preg_match( "/CAST\\('([^']+)' AS BINARY\\)/", $sql, $m ) );
				self::assertSame( 1, $wpdb->query( $wpdb->prepare( "DELETE FROM `{$wpdb->options}` WHERE option_name = %s AND CAST(option_value AS BINARY) = CAST(%s AS BINARY)", AB_MCP_Change_Lock::OPTION, $m[1] ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				return null;
			}
		);
		self::unconfirmed( self::take() );
	}

	public function testAFreshRowGoneBeforeItsTimeIsReadIsNoRefusalAsBusy(): void {
		// A15, way :384: a fresh row of another request, read first, is gone
		// before the reading of held_elsewhere() (the second READ); the SELECT
		// runs as it is and finds none.
		self::put( (string) time() );
		self::at_second(
			self::READ,
			static function (): ?string {
				self::elsewhere( null );
				return null;
			}
		);
		self::unconfirmed( self::take() );
	}

	public function testTheCacheWritesTheListOfMissingOptionsOnlyWhereItsEntryOfTheLockChanges(): void {
		// C2: cached() writes notoptions back only where its entry of the lock
		// changes, so that it cannot overwrite what another request entered
		// there meanwhile for another option. Called by itself, as take()
		// reads the note of an update (get_site_option()), which enters the
		// list on its own. Seen at the writing: a list that is not in the
		// cache stays out of it.
		$cached = new ReflectionMethod( AB_MCP_Change_Lock::class, 'cached' );
		foreach ( array( 'not known' => false, 'a value' => '1.' . self::K ) as $what => $value ) {
			wp_cache_delete( 'notoptions', 'options' );
			$cached->invoke( null, $value );
			self::assertFalse( wp_cache_get( 'notoptions', 'options' ), "$what, no entry before and none after: not written." );
		}
		$cached->invoke( null, null );
		self::assertSame( array( AB_MCP_Change_Lock::OPTION => true ), wp_cache_get( 'notoptions', 'options' ), 'Deleted, no entry before: entered, so written.' );
		wp_cache_set( 'notoptions', array( AB_MCP_Change_Lock::OPTION => true, 'another' => true ), 'options' );
		$cached->invoke( null, false );
		self::assertSame( array( 'another' => true ), wp_cache_get( 'notoptions', 'options' ), 'Not known, an entry before: taken out, so written.' );
	}

	#[DataProvider( 'refreshes' )]
	public function testARefreshLeavesARowThatIsNotOwn( string $case ): void {
		// T5 (Z3, Z1): keep() writes anew only the row that is this request's
		// own by its name, option_id and value, the value as text. Before it
		// the cache holds the own value (X3); the test never empties it.
		list( $mine, $set ) = self::as_row( $case );
		$before             = self::own();
		wp_cache_set( AB_MCP_Change_Lock::OPTION, $mine, 'options' );
		list( $kept, $sent, $hooks ) = self::watched( array( AB_MCP_Change_Lock::class, 'keep' ) );
		self::assertSame( array(), $hooks, "$case: no hook of the option runs." );
		if ( 'own' === $case ) {
			// X1: the seconds + 1 exactly, the same id and option_id; own() follows; again + 2.
			$next = static fn( int $n ): string => ( (int) AB_MCP_Change_Lock::seconds( $mine ) + $n ) . strstr( $mine, '.' );
			self::assertTrue( $kept, 'own: keep() answers yes.' );
			self::assertSame( array( 'option_id' => $set['option_id'], 'value' => $next( 1 ) ), self::row(), 'own: the seconds + 1, the same id, the same option_id.' );
			self::assertSame( array( 'option_id' => (int) $set['option_id'], 'value' => $next( 1 ) ), self::own(), 'own: own() follows.' );
			self::assertSame( $next( 1 ), get_option( AB_MCP_Change_Lock::OPTION ), 'own: the cache follows.' );
			self::assertTrue( AB_MCP_Change_Lock::keep(), 'own: a second keep() answers yes.' );
			self::assertSame( $next( 2 ), self::row()['value'], 'own: + 2.' );
			return;
		}
		self::assertFalse( $kept, "$case: keep() answers no." );
		self::assertSame( $set, self::row(), "$case: the row stays as it was set." );
		self::assertSame( $before, self::own(), "$case: its own state stays." );
		if ( 'not held' === $case ) {
			self::assertSame( array(), $sent, 'not held: no command.' );
			self::assertSame( array( $mine, false, false ), self::cache(), 'not held: the cache as the test set it (X3), read from the cache alone.' );
			return;
		}
		self::assertCount( 2, $sent, "$case: its UPDATE and, after 0 rows, the reading of the row." );
		self::assertSame( array( 1, 1 ), array( preg_match( self::KEEP, $sent[0] ?? '' ), preg_match( self::READ, $sent[1] ?? '' ) ), "$case: first its UPDATE, then the reading." );
		self::assertSame( array( false, false, false ), self::cache(), "$case: the cache of the option not known (X3), read from the cache alone." );
		self::assertSame( $set['value'] ?? false, get_option( AB_MCP_Change_Lock::OPTION ), "$case: get_option() gives the table." );
	}

	public function testARowOfItsNewValueUnderAnotherOptionIdIsNoRefresh(): void {
		// keep() after 0 rows (Z3): the row read is its row written anew only
		// under its own option_id with the new value. Its UPDATE ran in the
		// filter, then the row is written anew under another option_id with
		// exactly the value that UPDATE wrote, so that the UPDATE wpdb sends
		// after it meets 0 rows under the old pair: no, the row of the other
		// stays as it was set, its own state as before.
		self::assertTrue( AB_MCP_Change_Lock::take() );
		$before = self::own();
		$ran    = null;
		$wrote  = null;
		$other  = null;
		self::at(
			self::KEEP,
			static function ( string $sql ) use ( &$ran, &$wrote, &$other ): ?string {
				global $wpdb;
				$ran   = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB
				$wrote = self::row();
				$other = self::put( (string) ( $wrote['value'] ?? '' ) );
				return null;
			}
		);
		self::assertFalse( self::armed( 'keep' ), 'new value, another option_id: keep() answers no.' );
		self::assertSame( 1, $ran, 'Its UPDATE ran in the filter and wrote its row (1).' );
		self::assertSame( (string) $before['option_id'], $wrote['option_id'] ?? null, 'That UPDATE wrote under its own option_id ...' );
		self::assertNotSame( $before['value'], $wrote['value'], '... a new value.' );
		self::assertNotSame( $wrote['option_id'], $other['option_id'] ?? null, 'The row written anew under another option_id ...' );
		self::assertSame( $wrote['value'], $other['value'] ?? null, '... with exactly the value that UPDATE wrote.' );
		self::assertSame( $other, self::row(), 'The row of the other stays as it was set.' );
		self::assertSame( $before, self::own(), 'Its own state as before.' );
	}

	#[DataProvider( 'rows' )]
	public function testAReleaseLeavesARowThatIsNotOwn( string $case ): void {
		// T6 (Z4, Z1): release() deletes only the row that is this request's
		// own by its name, option_id and value, the value as bytes, and
		// answers after 2.3: yes where no row of this call stays. Before it
		// the cache holds the own value (X3); the test never empties it.
		list( $mine, $set ) = self::as_row( $case );
		wp_cache_set( AB_MCP_Change_Lock::OPTION, $mine, 'options' );
		list( $released, $sent, $hooks ) = self::watched( array( AB_MCP_Change_Lock::class, 'release' ) );
		self::assertSame( array(), $hooks, "$case: no hook of the option runs." );
		self::assertFalse( AB_MCP_Change_Lock::held(), "$case: not held after it." );
		self::assertNull( self::own(), "$case: no own state after it." );
		if ( 'own' === $case ) {
			self::assertTrue( $released, 'own: release() answers yes.' );
			self::assertNull( self::row(), 'own: its row deleted.' );
			self::assertSame( array( false, false, true ), self::cache(), 'own: the cache has it as deleted.' );
			return;
		}
		self::assertSame( in_array( $case, array( 'gone', 'new option_id' ), true ), $released, "$case: release() answers after 2.3." );
		self::assertSame( $set, self::row(), "$case: the row stays as it was set." );
		if ( 'not held' === $case ) {
			// X17: no own state: no, as before, and no command.
			self::assertSame( array(), $sent, 'not held: no command.' );
			self::assertSame( array( $mine, false, false ), self::cache(), 'not held: the cache as the test set it (X3), read from the cache alone.' );
			return;
		}
		self::assertCount( 2, $sent, "$case: its DELETE and the reading of the row." );
		self::assertSame( array( false, false, false ), self::cache(), "$case: the cache of the option not known (X3), read from the cache alone." );
		self::assertSame( $set['value'] ?? false, get_option( AB_MCP_Change_Lock::OPTION ), "$case: get_option() gives the table." );
	}

	/** The cases of T7 and X4, one by one, each from a take() of its own. */
	public static function refused_writes(): array {
		$cases = array( 'keep', 'release', 'X4' );
		return array_combine( $cases, array_map( static fn( string $c ): array => array( $c ), $cases ) );
	}

	#[DataProvider( 'refused_writes' )]
	public function testAWriteTheDatabaseRefusesIsNeitherARefreshNorARelease( string $case ): void {
		self::assertTrue( AB_MCP_Change_Lock::take() );
		$row = self::row();
		$own = self::own();
		if ( 'keep' === $case ) {
			// T7, the case of keep(): the database refuses its UPDATE. No; the row
			// and its own state as they were, the cache not known (X3); a later
			// keep() goes through.
			wp_cache_set( AB_MCP_Change_Lock::OPTION, $own['value'], 'options' );
			self::spoil( self::KEEP );
			self::assertFalse( self::armed( 'keep' ), 'keep() answers no.' );
			self::assertSame( $row, self::row(), 'The row as it was.' );
			self::assertSame( $own, self::own(), 'Its own state as it was.' );
			self::assertSame( array( false, false, false ), self::cache(), 'The cache of the option not known (X3), read from the cache alone.' );
			self::assertSame( $row['value'], get_option( AB_MCP_Change_Lock::OPTION ), 'get_option() gives the table.' );
			self::assertTrue( AB_MCP_Change_Lock::keep(), 'A later keep() goes through.' );
			self::assertSame( self::own()['value'], self::row()['value'], 'Its row written anew.' );
			return;
		}
		if ( 'release' === $case ) {
			// T7, the case of release() (K1b): the database refuses its first DELETE.
			// Yes: the row read is its own, and the second DELETE under it
			// deletes it; not held, no own state, the cache has it as deleted;
			// a later keep() answers no (no own pair).
			wp_cache_set( AB_MCP_Change_Lock::OPTION, $own['value'], 'options' );
			self::spoil( self::RELEASE );
			self::assertTrue( self::armed( 'release' ), 'release() answers yes: the second DELETE under the row read deletes it.' );
			self::assertNull( self::row(), 'release(): the row deleted.' );
			self::assertNull( self::own(), 'release(): no own state.' );
			self::assertFalse( AB_MCP_Change_Lock::held(), 'release(): not held.' );
			self::assertSame( array( false, false, true ), self::cache(), 'release(): the cache has it as deleted, read from the cache alone.' );
			self::assertFalse( get_option( AB_MCP_Change_Lock::OPTION ), 'release(): get_option() gives false.' );
			self::assertFalse( AB_MCP_Change_Lock::keep(), 'release(): a later keep() answers no (no own pair).' );
			return;
		}
		// X4: the row replaced by hand, the DELETE hits 0 rows and their
		// reading is spoilt: no, the cache not known, its own state falls; a
		// second release() without a fault answers no (X17), take() is busy.
		$other = self::taken_over_anew();
		wp_cache_set( AB_MCP_Change_Lock::OPTION, self::own()['value'], 'options' );
		self::spoil( self::READ );
		self::assertFalse( self::armed( 'release' ), 'X4: release() answers no.' );
		self::assertFalse( AB_MCP_Change_Lock::held(), 'X4: not held.' );
		self::assertNull( self::own(), 'X4: its own state falls.' );
		self::assertSame( array( false, false, false ), self::cache(), 'X4: the cache of the option not known.' );
		self::assertSame( $other['value'], get_option( AB_MCP_Change_Lock::OPTION ), 'X4: get_option() gives the table.' );
		self::assertFalse( AB_MCP_Change_Lock::release(), 'X4: a second release() answers no (X17).' );
		self::busy( AB_MCP_Change_Lock::take() );
		self::assertSame( $other, self::row(), 'X4: the replaced row stays.' );
	}

	public function testTheCacheOfTheOptionFollowsEveryConditionalWrite(): void {
		// T8b, the case of keep(): an expired value in the cache before it;
		// get_option() gives the new value, and core's create_lock() beside
		// it does not take the fresh row with its id.
		self::assertTrue( AB_MCP_Change_Lock::take() );
		wp_cache_set( AB_MCP_Change_Lock::OPTION, (string) ( time() - AB_MCP_Change_Lock::TIMEOUT - 100 ), 'options' );
		self::assertTrue( AB_MCP_Change_Lock::keep() );
		$row = self::row();
		self::assertSame( self::own()['value'], $row['value'], 'Its row written anew.' );
		self::assertSame( $row['value'], get_option( AB_MCP_Change_Lock::OPTION ), 'get_option() gives the new value.' );
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		self::assertFalse( \WP_Upgrader::create_lock( self::lock_name(), AB_MCP_Change_Lock::TIMEOUT ), 'Core beside it does not take the fresh row with its id.' );
		self::assertSame( $row, self::row(), 'The row stays its own.' );
		// The case of release(): the expired value in the cache before it.
		wp_cache_set( AB_MCP_Change_Lock::OPTION, (string) ( time() - AB_MCP_Change_Lock::TIMEOUT - 100 ), 'options' );
		self::assertTrue( AB_MCP_Change_Lock::release() );
		self::assertNull( self::row(), 'Its row deleted.' );
		self::assertFalse( get_option( AB_MCP_Change_Lock::OPTION ), 'After the release: false.' );
	}

	public function testATouchAfterARefusedRefreshWaitsForTheNextHeartbeat(): void {
		// X14: touch() sets
		// its brake at every try, after a no of keep() too; a direct keep()
		// is not braked.
		self::assertTrue( AB_MCP_Change_Lock::take() );
		self::touched( AB_MCP_Change_Lock::HEARTBEAT );
		$other = self::taken_over_anew();
		$touch = array( AB_MCP_Change_Lock::class, 'touch' );
		list( , $sent ) = self::watched( $touch );
		self::assertCount( 2, $sent, 'A heartbeat after the last try: one try, its UPDATE and the reading after 0 rows.' );
		self::assertSame( array( 1, 1 ), array( preg_match( self::KEEP, $sent[0] ?? '' ), preg_match( self::READ, $sent[1] ?? '' ) ), 'A heartbeat after the last try: first its UPDATE, then the reading.' );
		self::assertMatchesRegularExpression( self::KEEP, $sent[0], 'The UPDATE of keep().' );
		self::assertSame( $other, self::row(), 'It changes no row: keep() says no.' );
		list( , $sent ) = self::watched( $touch );
		self::assertSame( array(), $sent, 'At once after the no: no command.' );
		self::touched( AB_MCP_Change_Lock::HEARTBEAT );
		list( , $sent ) = self::watched( $touch );
		self::assertCount( 2, $sent, 'Its last try aged by a heartbeat: one try again, its UPDATE and the reading.' );
		self::assertSame( array( 1, 1 ), array( preg_match( self::KEEP, $sent[0] ?? '' ), preg_match( self::READ, $sent[1] ?? '' ) ), 'Its last try aged by a heartbeat: first its UPDATE, then the reading.' );
		list( $kept, $sent ) = self::watched( array( AB_MCP_Change_Lock::class, 'keep' ) );
		self::assertFalse( $kept, 'keep() answers no.' );
		self::assertCount( 2, $sent, 'A direct keep() is not braked: its UPDATE and the reading.' );
		self::assertSame( array( 1, 1 ), array( preg_match( self::KEEP, $sent[0] ?? '' ), preg_match( self::READ, $sent[1] ?? '' ) ), 'A direct keep(): first its UPDATE, then the reading.' );
		self::assertSame( $other, self::row(), 'The row of the other request stays.' );
	}

	#[DataProvider( 'proofs' )]
	public function testARowIsOwnOnlyByItsIdAndItsValue( string $case ): void {
		// T9 (Z1, X12, X5): owns() at the row as Lock row() reads it (its
		// option_id an int), proof() in a SELECT: yes only at its own row.
		// not readable: its reading spoilt, so owns() says no, while the row
		// in the table is its own. Without its own state proof() gives nothing.
		self::as_row( $case );
		if ( 'not readable' === $case ) {
			self::spoil( self::READ );
		}
		self::assertSame( 'own' === $case, AB_MCP_Change_Lock::owns( self::armed( 'row' ) ), "$case: owns() says yes only at its own row." );
		$proof = AB_MCP_Change_Lock::proof();
		if ( 'not held' === $case ) {
			self::assertNull( $proof, 'not held: proof() gives nothing (X5).' );
			return;
		}
		self::assertIsString( $proof, "$case: proof() gives its condition while its own pair stands." );
		self::assertNotSame( '', $proof, "$case: proof() never gives ''." );
		self::assertSame( in_array( $case, array( 'own', 'not readable' ), true ) ? 1 : 0, self::holds_at( $proof, $case ), "$case: proof() holds in a SELECT only at its own row." );
	}

	public function testWithoutAnOwnPairARowThatCannotBeReadIsNotOwn(): void {
		// owns() without an own pair (not held), at a reading that cannot be
		// read (Lock row() null) while a row of another request stands: no,
		// never null taken for the own pair.
		$stood = self::taken_over_anew();
		self::assertNull( self::own(), 'No own pair.' );
		self::spoil( self::READ );
		$read = self::armed( 'row' );
		self::assertNull( $read, 'The reading cannot be read (null).' );
		self::assertFalse( AB_MCP_Change_Lock::owns( $read ), 'No own pair, not readable: owns() says no.' );
		self::assertSame( $stood, self::row(), 'The row of the other stays.' );
	}

	#[DataProvider( 'writes' )]
	public function testEveryWriteOfTheRowByItsNameMakesItNotOwn( string $case ): void {
		// T26 (2.5, A2): Free holds; by_name() writes the row by its name as
		// Pro's lock gives it to core: a takeover through core at the aged own
		// row; update_option() with a later time; with the same second (X11:
		// the seconds of the own row); release_lock(); $wpdb->delete() by the
		// name; a release and a new acquisition through core. In every row
		// owns() says no, keep() no, proof() holds in a SELECT at no row, and
		// release() leaves a row that stands with its option_id and value and
		// answers after 2.3. A step begun before, then asked for the own row
		// (Run update_step() with $own_row, as T10 of SyncRunTest) outside
		// watched(), is not written: the lost lock, the step stays begun.
		$run = self::step_begun();
		self::assertTrue( AB_MCP_Change_Lock::take() );
		$mine = self::own_at( time() - ( 'takeover' === $case ? AB_MCP_Change_Lock::TIMEOUT + 1 : AB_MCP_Change_Lock::HEARTBEAT ) );
		$s    = (int) AB_MCP_Change_Lock::seconds( $mine );
		$id   = (string) self::own()['option_id'];
		$ways = match ( $case ) {
			'takeover'             => array( 'create_lock' ),
			'later', 'same second' => array( 'update_option' ),
			'release and take'     => array( 'release_lock', 'create_lock' ),
			default                => array( $case ),
		};
		// later: the later second fixed before the call, given to by_name() and compared exactly.
		$later                  = 'later' === $case ? time() : null;
		list( $answers, $sent ) = self::watched( static fn(): array => array_map( static fn( string $way ): mixed => self::by_name( $way, 'same second' === $case ? $s : $later ), $ways ) );
		$row                    = self::row();
		match ( $case ) {
			'release_lock', 'delete'       => self::assertNull( $row, "$case: no row stands." ),
			'takeover', 'release and take' => self::assertNotSame( $id, $row['option_id'], "$case: core's row, another option_id." ),
			default                        => self::assertSame( array( $id, (string) ( 'later' === $case ? $later : $s ) ), array( $row['option_id'], $row['value'] ), "$case: the same option_id, a whole time written by the name." ),
		};
		self::owns_nothing( $case, true );
		self::assertIsString( AB_MCP_Change_Lock::proof(), "$case: its own state stands." );
		$step = \AB_MCP_Sync_Run::update_step( $run, 1, array( 'state' => 'done' ), 'begun', true );
		self::assertSame( array( 'ab_mcp_sync_run_lock_lost', 'begun' ), array( $step instanceof WP_Error ? $step->get_error_code() : $step, \AB_MCP_Sync_Run::step( $run, 1 )['state'] ), "$case: a step with a wish is not written." );
		self::assertFalse( self::armed( 'keep' ), "$case: keep() answers no." );
		self::owns_nothing( "$case, keep()", true );
		self::assertSame( $row, self::row(), "$case: keep() leaves the row." );
		self::assertSame( ! in_array( $case, array( 'later', 'same second' ), true ), AB_MCP_Change_Lock::release(), "$case: release() answers after 2.3." );
		self::assertSame( $row, self::row(), "$case: release() leaves the row with its option_id and value." );
		self::assertSame( 'delete' === $case ? array( 1 ) : array_fill( 0, count( $ways ), true ), $answers, "$case: what core gave." );
		if ( 'later' === $case ) {
			self::assertGreaterThan( $s, (int) $row['value'], "$case: a later whole time." );
		}
		if ( 'same second' === $case ) {
			// The case that occurs (core 7.1.3, option.php): the value with the id differs from the whole
			// second (:923 does not stop it), so update_option() sends its UPDATE by the name (:963), one row.
			self::assertCount( 1, preg_grep( '/^UPDATE /', $sent ), "$case: core sends its UPDATE by the name." );
		}
	}

	public function testALockTakenOverAtTheBeatOfAnUpdateGetsOneRefreshAndTheBeatGoesOn(): void {
		// T23 at the update guard (part 4-4, 4c-G, place 5): beat() keeps the
		// lock of an update fresh through touch() (class-update-guard.php
		// :1099); before it lies only the check of $live, no command and no
		// hook. So the case takes the lock as update() does (take_for_update():
		// a row of its own in the table, core's upgrader there), takes the row
		// over itself and sets the last try of touch() back by HEARTBEAT in the
		// same move, sets $live with an old beat by reflection (as update()
		// sets it after take_for_update()) and calls beat(). The control run
		// ('own', not taken over): its own row is written anew. 'taken over':
		// the row of the other request stays as it was written, and so does
		// its own state. In both: one UPDATE of keep(), from touch() in beat()
		// (its caller on the stack), and beat() goes on after touch() (its beat
		// is now). Observed before the cleanup, asserted after it; the row of
		// the lock is then as before the case.
		$live = new ReflectionProperty( \AB_MCP_Update_Guard::class, 'live' );
		$seen = array();
		foreach ( array( 'own', 'taken over' ) as $case ) {
			$from  = array();
			$watch = static function ( $sql ) use ( &$from ) {
				if ( str_contains( (string) $sql, AB_MCP_Change_Lock::OPTION ) && 1 === preg_match( self::KEEP, (string) $sql ) ) {
					$frames = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS );
					$touch  = array_search( 'touch', array_column( $frames, 'function' ), true );
					$from[] = false === $touch ? 'not from touch()' : ( $frames[ $touch + 1 ]['class'] ?? '' ) . '::' . $frames[ $touch + 1 ]['function'];
				}
				return $sql;
			};
			$taken = AB_MCP_Change_Lock::take_for_update();
			try {
				$own   = self::own();
				$mine  = self::row();
				$other = 'own' === $case ? $mine : self::taken_over_anew();
				self::touched( AB_MCP_Change_Lock::HEARTBEAT );
				$live->setValue( null, array( 'nonce' => self::K, 'beat' => time() - AB_MCP_Change_Lock::HEARTBEAT ) );
				$at = time();
				add_filter( 'query', $watch );
				\AB_MCP_Update_Guard::beat();
				$seen[ $case ] = array( $taken, $own, $mine, $other, self::row(), self::own(), $from, $live->getValue()['beat'] - $at );
			} finally {
				remove_filter( 'query', $watch );
				$live->setValue( null, null );
				AB_MCP_Change_Lock::release();
				self::gone();
			}
			$seen[ $case ][] = array( self::row(), AB_MCP_Change_Lock::held() );
		}
		foreach ( $seen as $case => list( $taken, $own, $mine, , , , $from, $beat, $after ) ) {
			self::assertTrue( $taken, "$case: take_for_update() takes the lock." );
			self::assertSame( array( 'option_id' => (int) $mine['option_id'], 'value' => $mine['value'] ), $own, "$case: a row of its own in the table, under its own pair." );
			self::assertSame( array( 'AB_MCP_Update_Guard::beat' ), $from, "$case: one UPDATE of keep(), from touch() in beat()." );
			self::assertGreaterThanOrEqual( 0, $beat, "$case: beat() goes on after touch(): its beat is now." );
			self::assertSame( array( null, false ), $after, "$case: after the cleanup no row of the lock, as before the case, and none held." );
		}
		list( , , $mine, , $row, $own_after ) = $seen['own'];
		self::assertSame( array( $mine['option_id'], strstr( $mine['value'], '.' ) ), array( $row['option_id'], strstr( $row['value'], '.' ) ), 'own: its row written anew in place: the same option_id, the same id of the call.' );
		self::assertGreaterThan( (int) AB_MCP_Change_Lock::seconds( $mine['value'] ), (int) AB_MCP_Change_Lock::seconds( $row['value'] ), 'own: a later time.' );
		self::assertSame( array( 'option_id' => (int) $row['option_id'], 'value' => $row['value'] ), $own_after, 'own: own() follows its row.' );
		list( , $own, $mine, $other, $row, $own_after ) = $seen['taken over'];
		self::assertNotSame( $mine['option_id'], $other['option_id'], 'taken over: the other request wrote a row of its own.' );
		self::assertSame( $other, $row, 'taken over: the row of the other request stays as it was written.' );
		self::assertSame( $own, $own_after, 'taken over: its own state stays.' );
	}

	public function testANetworkStandsWithASubsiteThatRunsThePluginOfThisWorkingTree(): void {
		// E2 (part 1b): install and activate end with status 0 and the last
		// line of their last step (that of install is subsite; wp_die() ends
		// with status 0 too); probe, loaded as the subsite /sub/, sees a
		// network, not its main site, and the plugin of this working tree
		// active for the network (as install-site.php :93). drop runs in
		// finally; then no table of itnet_ and no e2-netz stay.
		$net = static fn( string $step ): array => AB_MCP_IT_Process::run( array( PHP_BINARY, __DIR__ . '/bin/network-site.php', AB_MCP_IT_Sites::state_file(), $step ) );
		try {
			foreach ( array( 'install' => 'subsite', 'activate' => 'activate' ) as $step => $last ) {
				$run = $net( $step );
				self::assertSame( 0, $run['exit'], "$step: " . $run['stdout'] . $run['stderr'] );
				self::assertSame( 1, preg_match( "/^network: $last done\\b[^\\n]*\\n\\z/m", $run['stdout'] ), "$step: " . $run['stdout'] );
			}
			$run = $net( 'probe' );
			self::assertSame( 0, $run['exit'], 'probe: ' . $run['stdout'] . $run['stderr'] );
			self::assertSame( 1, preg_match( '/^network: probe done (\{[^\n]*\})\n\z/m', $run['stdout'], $m ), 'probe: ' . $run['stdout'] );
			$seen = json_decode( $m[1], true );
			self::assertTrue( $seen['multisite'], 'probe: WordPress loaded a site of a network.' );
			self::assertFalse( $seen['main_site'], 'probe: the subsite, not the main site.' );
			self::assertTrue( $seen['network'], 'probe: the plugin is active for the network.' );
			self::assertSame( realpath( dirname( __DIR__, 2 ) ), $seen['dir'], 'probe: AB_MCP_DIR is the plugin of this working tree.' );
		} finally {
			self::network_dropped( $net( 'drop' ) );
		}
	}

	public function testFromASubsiteTheLockKeepsItsRowOnTheMainSiteAndSwitchesBack(): void {
		// E2 (part 2), on the network of the case above: probe, loaded as the
		// subsite, calls take(), proof(), keep() and release() and notes after
		// each the site that runs and whether a switch is open, and the row
		// of the lock in the options tables of the main site and the subsite.
		// (1) take() takes the lock, its row stands in the table of the main
		// site only; (2) proof() names that table and holds; (3) after every
		// call the subsite runs again, no switch open (on_main_site():
		// switch_to_blog() and restore_current_blog()); keep() writes the row
		// anew; (4) release() gives it back, the row of the main site is gone.
		$net = static fn( string $step ): array => AB_MCP_IT_Process::run( array( PHP_BINARY, __DIR__ . '/bin/network-site.php', AB_MCP_IT_Sites::state_file(), $step ) );
		try {
			foreach ( array( 'install' => 'subsite', 'activate' => 'activate', 'probe' => 'probe' ) as $step => $last ) {
				$run = $net( $step );
				self::assertSame( 0, $run['exit'], "$step: " . $run['stdout'] . $run['stderr'] );
				self::assertSame( 1, preg_match( "/^network: $last done\\b([^\\n]*)\\n\\z/m", $run['stdout'], $m ), "$step: " . $run['stdout'] );
			}
			$seen = json_decode( trim( $m[1] ), true );
			self::assertSame( array( true, false ), array( $seen['multisite'], $seen['main_site'] ), 'probe: loaded as the subsite of a network.' );
			self::assertNotSame( $seen['main'], $seen['sub'], 'probe: the subsite has an options table of its own.' );
			foreach ( array( 'take', 'proof', 'keep', 'release' ) as $call ) {
				self::assertSame( array( $seen['site'], false ), array( $seen[ $call ]['blog'], $seen[ $call ]['switched'] ), "(3) $call: the subsite runs again, no switch open." );
				self::assertNull( $seen[ $call ]['sub'], "(1) $call: no row of the lock in the options table of the subsite." );
			}
			self::assertTrue( $seen['take']['result'], '(1) take: the lock is taken.' );
			self::assertNotNull( $seen['take']['main'], '(1) take: its row stands in the options table of the main site.' );
			self::assertStringContainsString( 'FROM `' . $seen['main'] . '`', (string) $seen['proof']['result'], '(2) proof: it names the options table of the main site.' );
			self::assertSame( '1', $seen['proof']['holds'], '(2) proof: it holds.' );
			self::assertTrue( $seen['keep']['result'], 'keep: the row is written anew.' );
			self::assertNotNull( $seen['keep']['main'], 'keep: the row of the main site stays.' );
			self::assertNotNull( $seen['proof']['main'], 'keep: right before it the row of the main site stands.' );
			self::assertNotSame( $seen['proof']['main'], $seen['keep']['main'], 'keep: the row of the main site has another value than right before keep().' );
			self::assertTrue( $seen['release']['result'], '(4) release: the lock is given back.' );
			self::assertNull( $seen['release']['main'], '(4) release: the row of the main site is gone.' );
		} finally {
			self::network_dropped( $net( 'drop' ) );
		}
	}

	public function testACallOfThisRequestAtTheSwitchToTheMainSiteLeavesTheRestAsItLeftIt(): void {
		// K1c (A11), on the network of E2: hook, loaded as the subsite, takes the lock and calls release(); at its switch to the
		// main site a hook calls the lock again, once, as calls_within() names it. 'release_all' and 'take': the rest is given back
		// before the outer release sends anything, so it sends no command, reads no pair that is gone (no warning of PHP) and
		// answers yes; after 'take' P2 is the own pair of that holder at depth 1. 'take and release': a row P2 that still stands
		// is the rest. Each time release_all() leaves no row and no rest.
		$net = static fn( string $step ): array => AB_MCP_IT_Process::run( array( PHP_BINARY, __DIR__ . '/bin/network-site.php', AB_MCP_IT_Sites::state_file(), $step ) );
		try {
			foreach ( array( 'install' => 'subsite', 'activate' => 'activate', 'hook' => 'hook' ) as $step => $last ) {
				$run = $net( $step );
				self::assertSame( 0, $run['exit'], "$step: " . $run['stdout'] . $run['stderr'] );
				self::assertSame( 1, preg_match( "/^network: $last done\\b([^\\n]*)\\n\\z/m", $run['stdout'], $m ), "$step: " . $run['stdout'] );
			}
			$seen = (array) json_decode( trim( $m[1] ), true );
			self::assertSame( array_keys( self::calls_within() ), array_keys( $seen ), 'hook: its cases: ' . $run['stdout'] );
			foreach ( $seen as $case => $c ) {
				self::assertIsArray( $c['sent'], "$case: the hook ran at the switch to the main site." );
				if ( 'take and release' === $case ) {
					self::assertTrue( null === $c['row'] || array( $c['p2'], $c['p2']['value'] ?? null ) === array( $c['rest'], $c['row'] ), "$case: a row P2 that still stands is the rest: " . $run['stdout'] );
				} else {
					self::assertSame( array(), $c['sent'], "$case: no command of the outer release follows the hook." );
					self::assertSame( array( array(), true, null ), array( $c['warnings'], $c['result'], $c['rest'] ), "$case: no warning of PHP, yes, no rest." );
					self::assertSame( 'take' === $case ? array( 1, $c['p2'], $c['p2']['value'] ?? null ) : array( 0, null, null ), array( $c['depth'], $c['own'], $c['row'] ), "$case: the hold and the row of the call within, and no other." );
				}
				self::assertSame( array( null, null ), $c['after'], "$case: release_all() leaves no row and no rest." );
			}
		} finally {
			self::network_dropped( $net( 'drop' ) );
		}
	}

	/**
	 * E2 (part 3): what drop leaves, checked in finally, also after a failed
	 * assertion of the case: status 0, no table of itnet_ (0 rows; an error
	 * is false), no e2-netz and no link of it.
	 *
	 * @param array $drop The run of drop (AB_MCP_IT_Process::run()).
	 */
	private static function network_dropped( array $drop ): void {
		global $wpdb;
		self::assertSame( 0, $drop['exit'], 'drop: ' . $drop['stdout'] . $drop['stderr'] );
		self::assertSame( 0, $wpdb->query( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( 'itnet_' ) . '%' ) ), 'drop: no table of itnet_ stays.' ); // phpcs:ignore WordPress.DB
		$dir = realpath( AB_MCP_IT_Sites::state()['root'] ) . '/e2-netz';
		self::assertFalse( file_exists( $dir ) || is_link( $dir ) || is_link( $dir . '/wp/wp-content/plugins/alphabridge-mcp' ), 'drop: no e2-netz and no link of it stays.' );
	}

	/**
	 * At the command named, once, as wpdb sends one again after error 2006: it
	 * runs here, then as it is. $ran holds what each run here answered, one
	 * entry per hit of the filter, so that the call after it checks both (A5).
	 *
	 * @param array|null $ran Set to array() here, then filled by the filter.
	 */
	private static function twice( ?array &$ran = null ): callable {
		$ran = array();
		return static function ( string $sql ) use ( &$ran ): ?string {
			global $wpdb;
			$ran[] = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB
			return null;
		};
	}

	/** At the command named, once: it cannot ask, without an error text (empty), after a command that ran without one. */
	private static function unasked( string $form ): void {
		self::at(
			$form,
			static function (): string {
				global $wpdb;
				self::assertSame( '', (string) $wpdb->last_error, 'The command before ran without an error.' );
				return '';
			}
		);
	}

	/** The answer of take() where finding its row again cannot ask: failed(), never busy, nothing held; its message. */
	private static function unasked_answer( mixed $taken ): string {
		self::assertInstanceOf( WP_Error::class, $taken );
		self::assertSame( 'ab_mcp_change_failed', $taken->get_error_code(), $taken->get_error_message() );
		self::assertStringStartsWith( self::FAILED, $taken->get_error_message() );
		self::assertFalse( AB_MCP_Change_Lock::held() );
		self::assertNull( self::own(), 'No row of its own.' );
		self::assertNull( AB_MCP_Change_Lock::proof(), 'proof() gives nothing.' );
		return $taken->get_error_message();
	}

	/** The lock held on the row of the table: its own pair, depth 1, proof() holds there; given back, the row gone. */
	private static function held_on_its_row( string $at ): void {
		global $wpdb;
		$row = self::row();
		self::assertMatchesRegularExpression( self::STAMP, (string) $row['value'], "$at: its own value." );
		self::assertSame( array( 'option_id' => (int) $row['option_id'], 'value' => $row['value'] ), self::own(), "$at: its own pair is the row of the table." );
		self::assertSame( 1, ( new ReflectionProperty( AB_MCP_Change_Lock::class, 'depth' ) )->getValue(), "$at: depth 1." );
		self::assertSame( '1', $wpdb->get_var( 'SELECT 1 FROM DUAL WHERE ' . AB_MCP_Change_Lock::proof() ), "$at: proof() holds." ); // phpcs:ignore WordPress.DB
		self::assertTrue( AB_MCP_Change_Lock::release() );
		self::assertNull( self::row(), "$at: release() deletes its row." );
	}

	public function testAnInsertSentTwiceTakesTheLockOnItsOwnRow(): void {
		// Case 1 of the repair (binding 2): the INSERT IGNORE ran, and wpdb
		// sends it again, so it answers 0 rows. Finding the row again under
		// its name and its own value decides: the lock on its own row.
		self::at( self::INSERT, self::twice( $runs ) );
		self::assertTrue( self::take() );
		self::assertCount( 1, $runs, '1: the filter met its INSERT, once.' );
		self::assertSame( 1, $runs[0] ?? null, '1: that INSERT ran there first and wrote its row (1).' );
		self::held_on_its_row( '1' );
		// The same under AB_MCP_Sync_Run::under_lock() (Run :921): the answer
		// of its function, not ab_mcp_sync_run_busy.
		require_once AB_MCP_DIR . 'includes/sync/class-sync-run.php';
		// A list of its own: $runs holds the hit of the acquisition before, so without this filter no hit is counted here.
		$under_runs = array();
		self::at( self::INSERT, self::twice( $under_runs ) );
		$ran = \AB_MCP_Sync_Run::under_lock( static fn(): array => array( AB_MCP_Change_Lock::held(), self::own(), self::row() ), 'Run 7 takes no step.' );
		remove_all_filters( 'query' );
		self::assertCount( 1, $under_runs, 'under_lock(): the filter met its INSERT, once.' );
		self::assertSame( 1, $under_runs[0] ?? null, 'under_lock(): that INSERT ran there first and wrote its row (1).' );
		self::assertIsArray( $ran, is_wp_error( $ran ) ? $ran->get_error_code() : '' );
		self::assertTrue( $ran[0], 'under_lock(): held while its function runs.' );
		self::assertSame( array( 'option_id' => (int) $ran[2]['option_id'], 'value' => $ran[2]['value'] ), $ran[1], 'under_lock(): on its own row.' );
		self::assertNull( self::row(), 'under_lock(): given back after it.' );
		self::takes();
	}

	public function testADeleteOfTheTakeoverSentTwiceTakesTheLock(): void {
		// Case 2 of the repair (binding 1): the DELETE of an expired row ran,
		// and wpdb sends it again, so it answers 0 rows. Only false ends the
		// try; the INSERT IGNORE follows. 1. The lock on a new row of its own.
		$expired = self::put( (string) ( time() - AB_MCP_Change_Lock::TIMEOUT - 100 ) );
		self::at( self::OVER, self::twice( $runs ) );
		self::assertTrue( self::take() );
		self::assertSame( array( 1 ), $runs, '1: the filter met the DELETE of the takeover, once; it ran there first and removed the expired row (1).' );
		self::assertNotSame( $expired['option_id'], self::row()['option_id'], '1: a new row.' );
		self::held_on_its_row( '1' );
		// 2. Another request writes its row after the first DELETE, within the
		// command (as elsewhere()): busy, its row stands with its option_id and value.
		self::put( (string) ( time() - AB_MCP_Change_Lock::TIMEOUT - 100 ) );
		$other = null;
		$first = null;
		self::at(
			self::OVER,
			static function ( string $sql ) use ( &$other, &$first ): ?string {
				global $wpdb;
				$first = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB
				self::elsewhere( (string) time() );
				$other = self::row();
				return null;
			}
		);
		self::busy( self::take() );
		// A5: its first DELETE took the expired row away, so elsewhere() had no row of the lock left to remove.
		self::assertSame( 1, $first, '2: its first DELETE removed the expired row.' );
		self::assertNotNull( $other );
		self::assertSame( $other, self::row(), "2: the other request's row stands." );
		self::gone();
		self::takes();
	}

	public function testAFindingAgainThatCannotAskTakesNoLockAndIsNoRefusalAsBusy(): void {
		// Case 4a of the repair (binding 3, N1): finding its row again cannot
		// ask, without an error text. 1. Its row just written goes again.
		self::unasked( self::REFIND );
		self::assertStringNotContainsString( self::LEFT, self::unasked_answer( self::take() ), '1: no row named as staying.' );
		self::assertNull( self::row(), '1: the row just written is gone again.' );
		// 2. Its removal cannot ask either: its row stays, named as staying.
		self::unasked( self::REFIND );
		self::unasked( self::CLEAN );
		self::assertStringContainsString( self::LEFT, self::unasked_answer( self::take() ), '2: its row named as staying.' );
		self::assertMatchesRegularExpression( self::STAMP, (string) self::row()['value'], '2: its row stays.' );
		self::gone();
		// 3. After 0 rows of its INSERT (sent twice, as case 1) it is not known
		// whether this call wrote the row: no row named as staying, though it stands.
		self::at( self::INSERT, self::twice() );
		self::unasked( self::REFIND );
		self::unasked( self::CLEAN );
		self::assertStringNotContainsString( self::LEFT, self::unasked_answer( self::take() ), '3: no row named as staying.' );
		self::assertMatchesRegularExpression( self::STAMP, (string) self::row()['value'], '3: the row of its first INSERT stands.' );
		self::gone();
		self::takes();
	}

	public function testAReadingThatCannotAskIsNotReadableAndNeverNoRow(): void {
		// Case 4b of the repair (binding 4, N1): reading the row cannot ask,
		// without an error text. 1. row() answers null, never false, though
		// no row stands.
		self::unasked( self::READ );
		self::assertNull( self::armed( 'row' ), '1: row() answers not readable.' );
		// 2. claim() at its first reading: failed(), nothing written.
		self::unasked( self::READ );
		self::assertStringNotContainsString( self::LEFT, self::unasked_answer( self::take() ), '2: no row named as staying.' );
		self::assertNull( self::row(), '2: nothing written.' );
		// 3. release() after 0 rows, the row then not readable: no.
		self::assertTrue( AB_MCP_Change_Lock::take() );
		$other = self::taken_over_anew();
		self::unasked( self::READ );
		self::assertFalse( self::armed( 'release' ), '3: release() answers no.' );
		self::assertFalse( AB_MCP_Change_Lock::held(), '3: not held.' );
		self::assertNull( self::own(), '3: its own state falls.' );
		self::assertSame( $other, self::row(), '3: the row of the other request stays.' );
		self::gone();
		self::takes();
	}

	public function testAnUpdateSentTwiceKeepsTheLockFreshOnItsOwnRow(): void {
		// Case 3 of the repair (binding 5): the UPDATE of keep() ran, and wpdb
		// sends it again, so it answers 0 rows. The row as it stands decides:
		// its new value under its own option_id is its row written anew.
		self::assertTrue( AB_MCP_Change_Lock::take() );
		$was = self::row()['value'];
		self::at( self::KEEP, self::twice( $runs ) );
		self::assertTrue( self::armed( 'keep' ), '3: keep() answers yes.' );
		self::assertSame( array( 1 ), $runs, '3: the filter met its UPDATE, once; it ran there first and wrote its row (1).' );
		$row = self::row();
		self::assertNotSame( $was, $row['value'], '3: its row carries a new value.' );
		self::assertSame( array( 'option_id' => (int) $row['option_id'], 'value' => $row['value'] ), self::own(), '3: own() carries the value of the row.' );
		self::assertSame( array( $row['value'], false, false ), self::cache(), '3: the cache follows, read from the cache alone.' );
		$before = self::row();
		self::assertTrue( AB_MCP_Change_Lock::keep(), '3: a second keep() answers yes.' );
		self::assertSame( self::own()['value'], self::row()['value'], '3: its row written anew again.' );
		$row = self::row();
		self::assertSame( $before['option_id'], $row['option_id'], '3: written anew again under the same option_id.' );
		self::assertGreaterThan( (int) AB_MCP_Change_Lock::seconds( $before['value'] ), (int) AB_MCP_Change_Lock::seconds( $row['value'] ), '3: written anew again, the seconds of the table rise.' );
		self::assertSame( array( 'option_id' => (int) $row['option_id'], 'value' => $row['value'] ), self::own(), '3: written anew again, own() is the row.' );
		$was = self::row()['value'];
		self::touched( AB_MCP_Change_Lock::HEARTBEAT );
		AB_MCP_Change_Lock::touch();
		self::assertNotSame( $was, self::row()['value'], '3: touch() after a heartbeat writes the row anew.' );
		// A refused UPDATE is no 0 rows: no, no reading, its own state as it was.
		$own = self::own();
		self::spoil( self::KEEP );
		list( $kept, $sent ) = self::watched( static fn(): mixed => self::armed( 'keep' ) );
		self::assertFalse( $kept, '3: a refused UPDATE: keep() answers no.' );
		self::assertCount( 1, $sent, '3: a refused UPDATE: no reading of the row.' );
		self::assertSame( $own, self::own(), '3: a refused UPDATE: its own state as it was.' );
		self::held_on_its_row( '3' );
		self::takes();
	}

	public function testAHolderThatOnlyTouchesGoesOnRefreshingAfterAnUpdateSentTwice(): void {
		// Case 3t of the repair (binding 5; core promise 1, case S3 of check
		// 5): the holder never calls keep() itself and reads no answer; the
		// UPDATE of its first touch() after a heartbeat is sent twice. Then
		// own() carries the value of the row, and every further touch() after
		// a heartbeat writes the row anew.
		global $wpdb;
		self::assertTrue( AB_MCP_Change_Lock::take() );
		self::touched( AB_MCP_Change_Lock::HEARTBEAT );
		$before = self::row();
		self::at( self::KEEP, self::twice( $runs ) );
		AB_MCP_Change_Lock::touch();
		remove_all_filters( 'query' );
		self::assertSame( array( 1 ), $runs, '3t: the filter met the UPDATE of its first touch(), once; it ran there first and wrote its row (1).' );
		$row = self::row();
		self::assertSame( array( 'option_id' => (int) $row['option_id'], 'value' => $row['value'] ), self::own(), '3t: own() carries the value of the row.' );
		self::assertSame( array( $row['value'], false, false ), self::cache(), '3t: the cache follows, read from the cache alone.' );
		self::assertSame( $before['option_id'], $row['option_id'], '3t: its first touch() writes its row anew under the same option_id.' );
		self::assertGreaterThan( (int) AB_MCP_Change_Lock::seconds( $before['value'] ), (int) AB_MCP_Change_Lock::seconds( $row['value'] ), '3t: its first touch(): the seconds of the table rise.' );
		foreach ( array( 1, 2 ) as $n ) {
			$was = (int) AB_MCP_Change_Lock::seconds( $row['value'] );
			self::touched( AB_MCP_Change_Lock::HEARTBEAT );
			AB_MCP_Change_Lock::touch();
			$row = self::row();
			self::assertGreaterThan( $was, (int) AB_MCP_Change_Lock::seconds( $row['value'] ), "3t, touch $n: the seconds rise." );
			self::assertSame( array( 'option_id' => (int) $row['option_id'], 'value' => $row['value'] ), self::own(), "3t, touch $n: own() follows." );
			self::assertSame( '1', $wpdb->get_var( 'SELECT 1 FROM DUAL WHERE ' . AB_MCP_Change_Lock::proof() ), "3t, touch $n: proof() holds." ); // phpcs:ignore WordPress.DB
		}
		self::held_on_its_row( '3t' );
		self::takes();
	}

	/**
	 * As at(), at the second command of the lock whose text matches $form:
	 * the try once more of keep().
	 *
	 * @param callable $fn function( string $sql ): ?string.
	 */
	private static function at_second( string $form, callable $fn ): void {
		$seen = 0;
		add_filter(
			'query',
			static function ( $sql ) use ( $form, $fn, &$seen ) {
				if ( false === strpos( (string) $sql, AB_MCP_Change_Lock::OPTION ) || 1 !== preg_match( $form, (string) $sql ) || 2 !== ++$seen ) {
					return $sql;
				}
				return $fn( (string) $sql ) ?? $sql;
			}
		);
	}

	/** The answer of the next UPDATE of keep() lost (sent twice), and the reading after it cannot ask (cases 3b to 3d, 3t). */
	private static function lost(): void {
		self::at( self::KEEP, self::twice() );
		self::unasked( self::READ );
	}

	/**
	 * After a lost answer: its own state as it was ($was), the row with its
	 * option_id and the value of the UPDATE lost, an earlier value of its own;
	 * waited for until that value lies in the past (at most a second), so
	 * that the new value of the next try differs from it.
	 *
	 * @param array $was Its own pair before the lost answer.
	 * @return array{option_id:int,value:string} The pair the row carries.
	 */
	private static function earlier( array $was ): array {
		$row  = self::row();
		$pair = array( 'option_id' => (int) $row['option_id'], 'value' => $row['value'] );
		self::assertSame( $was, self::own(), 'Its own state as it was.' );
		self::assertSame( array( $was['option_id'], strstr( $was['value'], '.' ) ), array( $pair['option_id'], strstr( $pair['value'], '.' ) ), 'The row: its option_id, a value with its id.' );
		self::assertNotSame( $was['value'], $pair['value'], 'The row: the value of the UPDATE lost.' );
		while ( time() <= (int) AB_MCP_Change_Lock::seconds( $pair['value'] ) ) {
			usleep( 50000 );
		}
		return $pair;
	}

	public function testARefreshWhoseAnswerAndReadingWereLostIsWrittenAtTheNextTry(): void {
		// Case 3b of the repair (binding 5): the
		// answer of the UPDATE of keep() is lost and the reading after it
		// cannot ask: no. The next keep() finds an earlier value of its own
		// under its option_id, takes that pair over and writes the new value
		// under it once more: yes, its seconds above that value. 'refused':
		// the database refuses that try once more: no, own() keeps the pair.
		self::assertTrue( AB_MCP_Change_Lock::take() );
		foreach ( array( 'written', 'refused' ) as $case ) {
			self::own_at( time() - AB_MCP_Change_Lock::HEARTBEAT );
			$was = self::own();
			self::lost();
			self::assertFalse( self::armed( 'keep' ), "$case: keep() answers no where its answer and the reading are lost." );
			$earlier = self::earlier( $was );
			if ( 'refused' === $case ) {
				self::at_second( self::KEEP, static fn( string $sql ): string => 'SPOILT ' . $sql );
			}
			list( $kept, $sent ) = self::watched( static fn(): mixed => self::armed( 'keep' ) );
			$under               = "AND option_id = {$earlier['option_id']} AND CAST(option_value AS BINARY) = CAST('{$earlier['value']}' AS BINARY)";
			self::assertCount( 1, array_filter( $sent, static fn( string $sql ): bool => str_contains( $sql, $under ) ), "$case: once more, under the pair read." );
			if ( 'refused' === $case ) {
				self::assertFalse( $kept, 'refused: keep() answers no.' );
				self::assertSame( $earlier, self::own(), 'refused: own() keeps the pair read.' );
				continue;
			}
			$row = self::row();
			self::assertTrue( $kept, 'written: keep() answers yes.' );
			self::assertGreaterThan( (int) AB_MCP_Change_Lock::seconds( $earlier['value'] ), (int) AB_MCP_Change_Lock::seconds( $row['value'] ), 'written: its seconds above the value read.' );
			self::assertSame( array( 'option_id' => (int) $row['option_id'], 'value' => $row['value'] ), self::own(), 'written: own() carries the value of the row.' );
			self::assertSame( array( $row['value'], false, false ), self::cache(), 'written: the cache follows, read from the cache alone.' );
		}
		self::assertTrue( AB_MCP_Change_Lock::release() );
		self::assertNull( self::row(), 'release() deletes its row.' );
		self::takes();
	}

	public function testARefreshTriesOnceMoreAtMost(): void {
		// Case 3c of the repair (binding 5, «once more at most»): as case 3b
		// up to the try once more under the pair read; before that UPDATE
		// another earlier value of its own is written under the same
		// option_id, so it meets 0 rows and the reading finds an earlier value
		// again: no third UPDATE among the commands of this call, no, own()
		// keeps the pair read first. The next keep() writes the row anew.
		self::assertTrue( AB_MCP_Change_Lock::take() );
		self::own_at( time() - AB_MCP_Change_Lock::HEARTBEAT );
		$was = self::own();
		self::lost();
		self::assertFalse( self::armed( 'keep' ), 'keep() answers no where its answer and the reading are lost.' );
		$earlier = self::earlier( $was );
		$other   = ( (int) AB_MCP_Change_Lock::seconds( $earlier['value'] ) - 1 ) . strstr( $earlier['value'], '.' );
		self::at_second(
			self::KEEP,
			static function () use ( $other ): ?string {
				self::in_place( $other );
				return null;
			}
		);
		list( $kept, $sent ) = self::watched( static fn(): mixed => self::armed( 'keep' ) );
		self::assertFalse( $kept, 'keep() answers no.' );
		self::assertCount( 2, preg_grep( self::KEEP, $sent ), 'Its UPDATE and one more, no third.' );
		self::assertSame( $earlier, self::own(), 'own() keeps the pair read first.' );
		self::assertSame( $other, self::row()['value'], 'The row carries the other earlier value.' );
		$before = self::row();
		self::assertTrue( AB_MCP_Change_Lock::keep(), 'The next keep() writes the row anew.' );
		self::assertSame( self::own()['value'], self::row()['value'], 'Its row written anew.' );
		$row = self::row();
		self::assertSame( $before['option_id'], $row['option_id'], 'The next keep(): under the same option_id.' );
		self::assertGreaterThan( (int) AB_MCP_Change_Lock::seconds( $before['value'] ), (int) AB_MCP_Change_Lock::seconds( $row['value'] ), 'The next keep(): the seconds of the table rise.' );
		self::assertSame( array( 'option_id' => (int) $row['option_id'], 'value' => $row['value'] ), self::own(), 'The next keep(): own() is the row.' );
		self::assertTrue( AB_MCP_Change_Lock::release() );
		self::assertNull( self::row(), 'release() deletes its row.' );
		self::takes();
	}

	public function testATryOnceMoreSentTwiceIsDecidedByTheReading(): void {
		// Case 3d of the repair (binding 5, «0 rows of the try once more: the
		// reading decides»): as case 3b up to the try once more; that UPDATE
		// is sent twice, so it answers 0 rows. The reading finds the new value
		// under its option_id: yes, own() and the cache follow.
		self::assertTrue( AB_MCP_Change_Lock::take() );
		self::own_at( time() - AB_MCP_Change_Lock::HEARTBEAT );
		$was = self::own();
		self::lost();
		self::assertFalse( self::armed( 'keep' ), 'keep() answers no where its answer and the reading are lost.' );
		$earlier = self::earlier( $was );
		self::at_second( self::KEEP, self::twice( $runs ) );
		self::assertTrue( self::armed( 'keep' ), 'keep() answers yes.' );
		self::assertCount( 1, $runs, 'The filter met its try once more, once.' );
		self::assertSame( 1, $runs[0] ?? null, 'That try ran there first and wrote its row (1).' );
		$row = self::row();
		self::assertGreaterThan( (int) AB_MCP_Change_Lock::seconds( $earlier['value'] ), (int) AB_MCP_Change_Lock::seconds( $row['value'] ), 'Its row carries the new value.' );
		self::assertSame( array( 'option_id' => (int) $row['option_id'], 'value' => $row['value'] ), self::own(), 'own() carries the value of the row.' );
		self::assertSame( array( $row['value'], false, false ), self::cache(), 'The cache follows, read from the cache alone.' );
		self::assertTrue( AB_MCP_Change_Lock::release() );
		self::assertNull( self::row(), 'release() deletes its row.' );
		self::takes();
	}

	public function testAHolderThatOnlyTouchesGoesOnRefreshingAfterTheAnswerAndTheReadingWereLost(): void {
		// Case 3t of the repair with the double fault (binding 5; core promise
		// 1, case S3 of check 5): the holder never calls keep() itself; the
		// answer of the UPDATE of a touch() after a heartbeat is lost, and the
		// reading after it cannot ask. The next touch() after a heartbeat
		// writes the row anew, and so does every further one.
		global $wpdb;
		self::assertTrue( AB_MCP_Change_Lock::take() );
		self::own_at( time() - AB_MCP_Change_Lock::HEARTBEAT );
		$was = self::own();
		self::touched( AB_MCP_Change_Lock::HEARTBEAT );
		self::lost();
		AB_MCP_Change_Lock::touch();
		remove_all_filters( 'query' );
		$row = self::earlier( $was );
		foreach ( array( 1, 2 ) as $n ) {
			$before = (int) AB_MCP_Change_Lock::seconds( $row['value'] );
			self::touched( AB_MCP_Change_Lock::HEARTBEAT );
			list( , $sent ) = self::watched( array( AB_MCP_Change_Lock::class, 'touch' ) );
			if ( 1 === $n ) {
				// A6: the first touch() after it sends its UPDATE and one more, under the pair read (its option_id, the value as bytes).
				// Every UPDATE it sends that names the lock counts, by the beginning of the command: one by the name alone would be a third.
				$keeps = array_values( preg_grep( '/^\s*UPDATE\s/i', $sent ) );
				self::assertCount( 2, $keeps, '3t, touch 1: its UPDATE and one more.' );
				self::assertMatchesRegularExpression( self::KEEP, $keeps[0] ?? '', '3t, touch 1: the first in the form of keep().' );
				self::assertStringContainsString( "AND option_id = {$row['option_id']} AND CAST(option_value AS BINARY) = CAST('{$row['value']}' AS BINARY)", $keeps[1] ?? '', '3t, touch 1: the second under the pair read.' );
			}
			$row = self::row();
			self::assertGreaterThan( $before, (int) AB_MCP_Change_Lock::seconds( $row['value'] ), "3t, touch $n: the seconds rise." );
			self::assertSame( array( 'option_id' => (int) $row['option_id'], 'value' => $row['value'] ), self::own(), "3t, touch $n: own() follows." );
			self::assertSame( '1', $wpdb->get_var( 'SELECT 1 FROM DUAL WHERE ' . AB_MCP_Change_Lock::proof() ), "3t, touch $n: proof() holds." ); // phpcs:ignore WordPress.DB
		}
		self::held_on_its_row( '3t' );
		self::takes();
	}

	/**
	 * The first two DELETE of the lock under a pair (RELEASE) refused
	 * (spoilt), every one after them as it is; after the watcher of
	 * watched() (priority 11), which sees them unchanged (K1b, R5).
	 */
	private static function refused_twice(): void {
		$seen = 0;
		add_filter(
			'query',
			static function ( $sql ) use ( &$seen ) {
				if ( false === strpos( (string) $sql, AB_MCP_Change_Lock::OPTION ) || 1 !== preg_match( self::RELEASE, (string) $sql ) || ++$seen > 2 ) {
					return $sql;
				}
				return 'SPOILT ' . $sql;
			},
			11
		);
	}

	public function testAReleaseWhoseDeleteRanButWasNotConfirmedHoldsNoMore(): void {
		// R1 (B1 A2, K1b): the DELETE of the outermost release() runs, and its
		// answer comes as false (run in the filter, then empty). Yes: the row
		// read is gone; not held, no own state, and the next take() of this
		// request takes the lock anew on a row of its own, never depth 2
		// without a row. At that DELETE its hold has ended already (K1c, A4).
		self::assertTrue( AB_MCP_Change_Lock::take() );
		self::at(
			self::RELEASE,
			static function ( string $sql ): string {
				global $wpdb;
				self::assertFalse( AB_MCP_Change_Lock::held(), 'A4: not held before its DELETE runs.' );
				self::assertNull( AB_MCP_Change_Lock::proof(), 'A4: no own pair before its DELETE runs.' );
				self::assertSame( 1, $wpdb->query( $sql ), 'A2: the DELETE ran (one row).' ); // phpcs:ignore WordPress.DB
				return '';
			}
		);
		self::assertTrue( self::armed( 'release' ), 'A2: release() answers yes, no row of this call stays.' );
		self::assertNull( self::row(), 'A2: no row.' );
		self::assertFalse( AB_MCP_Change_Lock::held(), 'A2: not held.' );
		self::assertNull( self::own(), 'A2: no own state.' );
		self::assertTrue( AB_MCP_Change_Lock::take(), 'A2: the next take() takes the lock anew.' );
		self::held_on_its_row( 'A2' );
		self::takes();
	}

	/** The faults of R2: the answer of the UPDATE of keep() lost and the reading after it too, or the answer alone. */
	public static function refreshes_lost(): array {
		$cases = array( 'double fault', 'one fault' );
		return array_combine( $cases, array_map( static fn( string $c ): array => array( $c ), $cases ) );
	}

	#[DataProvider( 'refreshes_lost' )]
	public function testARowOfARefreshNotConfirmedIsGivenBackByTheRelease( string $case ): void {
		// R2 (P2 A3 = G-5-41, K1b): the UPDATE of keep() writes the row, and it
		// cannot confirm it: 'double fault', its answer lost and the reading
		// after it cannot ask; 'one fault', it runs in the filter and its
		// answer comes as false. No, its own state as it was. Then release():
		// its DELETE under that pair meets 0 rows, the row read is its own
		// under its option_id, and the second DELETE under it deletes it: yes,
		// no row, not held.
		self::assertTrue( AB_MCP_Change_Lock::take() );
		self::own_at( time() - AB_MCP_Change_Lock::HEARTBEAT );
		$was = self::own();
		if ( 'double fault' === $case ) {
			self::lost();
		} else {
			self::at(
				self::KEEP,
				static function ( string $sql ): string {
					global $wpdb;
					self::assertSame( 1, $wpdb->query( $sql ), 'one fault: the UPDATE ran (one row).' ); // phpcs:ignore WordPress.DB
					return '';
				}
			);
		}
		self::assertFalse( self::armed( 'keep' ), "$case: keep() answers no." );
		self::earlier( $was );
		self::assertTrue( AB_MCP_Change_Lock::release(), "$case: release() answers yes, the row of its refresh deleted under the pair read." );
		self::assertNull( self::row(), "$case: no row." );
		self::assertFalse( AB_MCP_Change_Lock::held(), "$case: not held." );
		self::assertNull( self::own(), "$case: no own state." );
		self::takes();
	}

	/** The ways of R4: the reading after 0 rows of keep() gives the lock back from a filter (G-5-36). */
	public static function releases_within(): array {
		$cases = array( 'closes', 'rest', 'sibling way' );
		return array_combine( $cases, array_map( static fn( string $c ): array => array( $c ), $cases ) );
	}

	#[DataProvider( 'releases_within' )]
	public function testAKeepDuringWhichAReleaseOfThisRequestEndsItsHoldAnswersNo( string $case ): void {
		// R4 (B1 A9, K1b): keep() meets 0 rows, and as it reads the row a
		// filter calls release() (re-entry, G-5-36). 'closes': its UPDATE sent
		// twice, the release deletes the row. 'rest': the same, the second
		// DELETE of that release spoilt, so the row stands with the new value
		// as the rest. 'sibling way': as case 3b up to earlier(), the
		// row an earlier value of its own, then the release of 'rest'. Each
		// time: no, no own state, proof() nothing, not held; a row that stands
		// is the rest, and the next take() gives it back first and takes.
		self::assertTrue( AB_MCP_Change_Lock::take() );
		self::own_at( time() - AB_MCP_Change_Lock::HEARTBEAT );
		if ( 'sibling way' === $case ) {
			$was = self::own();
			self::lost();
			self::assertFalse( self::armed( 'keep' ), 'sibling way: keep() answers no where its answer and the reading are lost.' );
			self::earlier( $was );
		} else {
			self::at( self::KEEP, self::twice( $runs ) );
		}
		self::at(
			self::READ,
			static function () use ( $case ): ?string {
				if ( 'closes' !== $case ) {
					self::at_second( self::RELEASE, static fn( string $sql ): string => 'SPOILT ' . $sql );
				}
				AB_MCP_Change_Lock::release();
				return null;
			}
		);
		self::assertFalse( self::armed( 'keep' ), "$case: keep() answers no." );
		if ( 'sibling way' !== $case ) {
			self::assertSame( array( 1 ), $runs, "$case: the filter met its UPDATE, once; it ran there first and wrote its row (1)." );
		}
		self::assertNull( self::own(), "$case: no own state." );
		self::assertNull( AB_MCP_Change_Lock::proof(), "$case: proof() gives nothing." );
		self::assertFalse( AB_MCP_Change_Lock::held(), "$case: not held." );
		if ( 'closes' === $case ) {
			self::assertNull( self::row(), 'closes: the release deleted the row.' );
		} else {
			self::assertMatchesRegularExpression( self::STAMP, (string) ( self::row()['value'] ?? '' ), "$case: the row stands, the rest." );
		}
		self::assertTrue( AB_MCP_Change_Lock::take(), "$case: take() gives a rest back first and takes." );
		self::held_on_its_row( $case );
		self::takes();
	}

	/** The error of the database for $sql, asked on its own (quiet): the text failed() carries for a command it refused. */
	private static function refusal( string $sql ): string {
		global $wpdb;
		$quiet = $wpdb->suppress_errors( true );
		$wpdb->query( $sql ); // phpcs:ignore WordPress.DB
		$wpdb->suppress_errors( $quiet );
		return (string) $wpdb->last_error;
	}

	/** The cases of R5: a rest that stays after release(), and who gives it back. */
	public static function rests(): array {
		$cases = array( 'two refused', 'not readable', 'take refused', 'shutdown', 'error text', 'reading empty', 'error before' );
		return array_combine( $cases, array_map( static fn( string $c ): array => array( $c ), $cases ) );
	}

	#[DataProvider( 'rests' )]
	public function testARestOfAReleaseNotConfirmedIsGivenBackFirst( string $case ): void {
		// R5 (K1b): release() whose DELETE is not confirmed and whose row
		// stays as the rest. 'two refused', 'shutdown' and 'error text': the
		// first two DELETE refused, the row read its own each time; 'not
		// readable' and 'take refused': the DELETE and the reading after it
		// spoilt. No, never held, at most two DELETE. Then: the next take()
		// gives the rest back and takes; 'take refused': that take() meets the
		// same faults and takes nothing (failed()), the row stands, never
		// depth 2; 'shutdown': release_all() gives the row back; 'error text':
		// the take() after it meets two refused DELETE again, and failed() names
		// the error of that DELETE as the database gives it when asked on its
		// own, not the empty one of the reading after it. K1c (A5), both begun as
		// 'error text': 'reading empty', the same where the reading after the first refused DELETE cannot ask (empty) and has no
		// text; 'error before', a text an earlier command left stands right before take_for_update(), which reaches the DELETE of
		// the rest with no command between, that DELETE and the reading after it cannot ask (empty): the error is '', not that text.
		global $wpdb;
		self::assertTrue( AB_MCP_Change_Lock::take() );
		$mine = self::own()['value'];
		if ( in_array( $case, array( 'not readable', 'take refused' ), true ) ) {
			self::spoil( self::RELEASE );
			self::spoil( self::READ );
		} else {
			self::refused_twice();
		}
		list( $released, $sent ) = self::watched( static fn(): mixed => self::armed( 'release' ) );
		$deletes                 = count( preg_grep( '/DELETE FROM .* AND CAST\(option_value AS BINARY\)/', $sent ) );
		if ( 'take refused' === $case ) {
			self::assertFalse( $released, 'take refused: release() answers no.' );
			self::spoil( self::RELEASE );
			self::spoil( self::READ );
			self::failed( self::take() );
			self::assertSame( $mine, self::row()['value'] ?? null, 'take refused: the row stands.' );
			self::assertSame( 0, ( new ReflectionProperty( AB_MCP_Change_Lock::class, 'depth' ) )->getValue(), 'take refused: depth 0, never 2.' );
			self::assertTrue( AB_MCP_Change_Lock::take(), 'take refused: the take() after it gives the rest back and takes.' );
			self::held_on_its_row( $case );
			return;
		}
		if ( 'shutdown' === $case ) {
			self::assertFalse( $released, 'shutdown: release() answers no.' );
			AB_MCP_Change_Lock::release_all();
			self::assertNull( self::row(), 'shutdown: release_all() gives the row back.' );
			self::assertFalse( AB_MCP_Change_Lock::held(), 'shutdown: not held.' );
			self::takes();
			return;
		}
		if ( 'error before' === $case ) {
			self::assertFalse( $released, 'error before: release() answers no.' );
			self::at( self::RELEASE, static fn(): string => '' );
			self::at( self::READ, static fn(): string => '' );
			$wpdb->last_error = 'The text of an earlier command.';
			$taken            = self::armed( 'take_for_update' );
			self::assertInstanceOf( WP_Error::class, $taken );
			self::assertSame( array( 'ab_mcp_change_failed', array( 'db_error' => '' ) ), array( $taken->get_error_code(), $taken->get_error_data() ), 'error before: the error of the commands of this call, not the text an earlier one left.' );
			self::assertSame( $mine, self::row()['value'] ?? null, 'error before: the row stands.' );
			return;
		}
		if ( in_array( $case, array( 'error text', 'reading empty' ), true ) ) {
			self::assertFalse( $released, "$case: release() answers no." );
			self::refused_twice();
			if ( 'reading empty' === $case ) {
				self::at( self::READ, static fn(): string => '' );
			}
			list( $taken, $sent ) = self::watched( static fn(): mixed => self::take() );
			self::failed( $taken );
			if ( 'error text' === $case ) {
				self::assertSame( '', (string) $wpdb->last_error, 'error text: the reading after the DELETE emptied the error.' );
			}
			self::assertSame( self::refusal( 'SPOILT ' . current( preg_grep( self::RELEASE, $sent ) ) ), $taken->get_error_data()['db_error'], "$case: failed() names the error of the DELETE the database refused." );
			self::assertSame( $mine, self::row()['value'] ?? null, "$case: the row stands." );
			self::assertTrue( AB_MCP_Change_Lock::take(), "$case: the take() after it gives the rest back and takes." );
			self::held_on_its_row( $case );
			return;
		}
		self::assertFalse( AB_MCP_Change_Lock::held(), "$case: not held." );
		self::assertNull( self::own(), "$case: no own state." );
		self::assertSame( 'two refused' === $case ? 2 : 1, $deletes, 'two refused' === $case ? 'two refused: exactly two DELETE, never a third.' : 'not readable: one DELETE.' );
		self::assertFalse( $released, "$case: release() answers no, the rest stays." );
		self::assertSame( $mine, self::row()['value'] ?? null, "$case: the row stands." );
		$taken = AB_MCP_Change_Lock::take();
		self::assertTrue( $taken, "$case: take() gives the rest back and takes: " . ( $taken instanceof WP_Error ? $taken->get_error_code() : '' ) );
		self::held_on_its_row( $case );
		self::takes();
	}

	/** The calls of this request within a release (K1c, A11): what the hook calls. */
	public static function calls_within(): array {
		$cases = array( 'release_all', 'take', 'take and release' );
		return array_combine( $cases, array_map( static fn( string $c ): array => array( $c ), $cases ) );
	}

	#[DataProvider( 'calls_within' )]
	public function testACallOfThisRequestAtTheDeleteOfAReleaseLeavesTheRestAsItLeftIt( string $case ): void {
		// K1c (A11), at the filter query of the DELETE of the outermost release(), before it is sent. 'release_all': the hook
		// gives the rest back: yes, no row. 'take': it takes the lock, which gives the rest back first, on a row P2: yes for the
		// outer release, P2 the own pair of that holder at depth 1, no rest. 'take and release': then its release() is not
		// confirmed (its DELETE and the reading after it spoilt), P2 is the rest: the outer release leaves it and answers no, and
		// no command of it follows the DELETE that had begun. Then release_all() leaves no row.
		self::assertTrue( AB_MCP_Change_Lock::take() );
		$p2 = null;
		self::at(
			self::RELEASE,
			static function () use ( $case, &$p2 ): ?string {
				if ( 'release_all' === $case ) {
					AB_MCP_Change_Lock::release_all();
					return null;
				}
				self::assertTrue( AB_MCP_Change_Lock::take(), "$case: the call within takes the lock." );
				$p2 = self::own();
				if ( 'take and release' === $case ) {
					self::spoil( self::RELEASE );
					self::spoil( self::READ );
					self::assertFalse( AB_MCP_Change_Lock::release(), 'take and release: the release within is not confirmed.' );
				}
				return null;
			}
		);
		list( $released, $sent ) = self::watched( static fn(): mixed => self::armed( 'release' ) );
		$rest                    = 'take and release' === $case ? $p2 : null;
		self::assertSame( $rest, ( new ReflectionProperty( AB_MCP_Change_Lock::class, 'rest' ) )->getValue(), "$case: the rest as the call within left it." );
		self::assertSame( null === $rest, $released, "$case: yes, and no where a rest stays." );
		self::assertSame( 'take' === $case ? array( 1, $p2 ) : array( 0, null ), array( ( new ReflectionProperty( AB_MCP_Change_Lock::class, 'depth' ) )->getValue(), self::own() ), "$case: the hold of the call within, and no other." );
		self::assertSame( $p2['value'] ?? null, self::row()['value'] ?? null, "$case: the row of the call within, or none." );
		if ( null !== $rest ) {
			self::assertSame( array(), array_slice( $sent, max( array_keys( $sent, $sent[0], true ) ) + 1 ), 'take and release: no command of the outer release follows the DELETE that had begun.' );
		}
		AB_MCP_Change_Lock::release_all();
		self::assertNull( self::row(), "$case: release_all() leaves no row." );
	}
}
