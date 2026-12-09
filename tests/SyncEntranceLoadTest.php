<?php
/**
 * The places of the entrance of the code in Free alone (part 8.1 of the
 * move to Pro): the engine, Push and the way back keep their three
 * entrances (AB_MCP_Sync_Engine::admit_code(), AB_MCP_Sync_Push::admit_code()
 * and AB_MCP_Sync_Revert::admit()), but no file of Free fills them any
 * more: the kind of the code, its operations, its plan and its swap are in
 * Pro, which fills the places with its licence. Each entrance loaded first
 * in a fresh process after the bootstrap of the unit tests leaves the three
 * places empty and loads none of the four files (T8.1-2); each entrance
 * takes only what it can call, so a name of a class that is not loaded or a
 * value that is no callable leaves its place empty, and the core answers as
 * without the entrance (T8.1-3). Each entrance takes only its whole contract
 * (T8.1-5): the engine and Push a loaded class with every method their
 * readers call, public and static; the way back a call of a class and a
 * method, never a function or a Closure. Without the entrance a way back of
 * the code stays interrupted, also where its last step is done (T8.1-6),
 * and an answer of the entrance of the way back that continuation() cannot
 * read is refused, never an error of PHP (T8.1-13).
 * The core without them in a run is tested by
 * tests/integration/SyncCodeWithoutEntranceTest.php.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SyncEntranceLoadTest extends TestCase {

	/** The four files of the code that left Free for Pro (part 8.1 of the move). */
	private const FOUR = array( 'includes/sync/class-sync-code-kind.php', 'includes/sync/class-sync-code-ops.php', 'includes/sync/class-sync-code-plan.php', 'includes/sync/class-sync-code-swap.php' );

	/** The files of the three entrances, in the order the places are read. */
	private const ENTRANCES = array( 'includes/sync/class-sync-engine.php', 'includes/sync/class-sync-push.php', 'includes/sync/class-sync-revert.php' );

	/** A class no file defines: its name is no entrance. */
	private const NOT_LOADED = 'AB_MCP_Sync_Code_Not_Loaded';

	/** The files of the entrances, each loaded first in a process of its own. */
	public static function firsts(): array {
		return array(
			'the engine'   => array( 'includes/sync/class-sync-engine.php' ),
			'push'         => array( 'includes/sync/class-sync-push.php' ),
			'the way back' => array( 'includes/sync/class-sync-revert.php' ),
		);
	}

	/**
	 * T8.1-2.
	 * Prüft: a file of an entrance loaded first, after the bootstrap and
	 * before any of the three classes of the entrances, then the two other
	 * files of the entrances, leave the place of the engine, the place of
	 * the planning in Push and the place of the way back empty, and none of
	 * the four files of the code is loaded.
	 * Sonst: a rest in Free would fill a place, and Free alone would run,
	 * plan or take back a run of the code (Z2 of the move), or a file of
	 * Free would still load one of the four files, which are no longer
	 * there: an error of PHP as the file loads.
	 */
	#[DataProvider( 'firsts' )]
	public function testEachEntranceLoadedFirstLeavesTheThreePlacesEmptyAndLoadsNoneOfTheFourFilesOfTheCode( string $file ): void {
		$root  = dirname( __DIR__ );
		$code  = 'require ' . var_export( $root . '/tests/bootstrap.php', true ) . ';'
			. ' $before = array_values( array_filter( array( "AB_MCP_Sync_Engine", "AB_MCP_Sync_Push", "AB_MCP_Sync_Revert" ), static fn( $c ) => class_exists( $c, false ) ) );'
			. ' require ' . var_export( $root . '/' . $file, true ) . ';'
			. ' foreach ( ' . var_export( self::ENTRANCES, true ) . ' as $f ) { require_once ' . var_export( $root . '/', true ) . ' . $f; }'
			. ' $loaded = array_filter( ' . var_export( self::FOUR, true ) . ', static fn( $f ) => array() !== array_filter( get_included_files(), static fn( $g ) => str_ends_with( $g, "/" . $f ) ) );'
			. ' echo json_encode( array( $before, array( ( new ReflectionProperty( "AB_MCP_Sync_Engine", "code" ) )->getValue(), ( new ReflectionProperty( "AB_MCP_Sync_Push", "code" ) )->getValue(), ( new ReflectionProperty( "AB_MCP_Sync_Revert", "entrance" ) )->getValue() ), count( $loaded ) ) );';
		$lines = array();
		exec( escapeshellarg( PHP_BINARY ) . ' -r ' . escapeshellarg( $code ) . ' 2>&1', $lines, $status );
		self::assertSame( 0, $status, 'The process that loads the entrances ended with an error of PHP: ' . str_replace( $root, '', implode( "\n", $lines ) ) );
		$read = json_decode( implode( "\n", $lines ), true );
		self::assertIsArray( $read, 'The process that loads the entrances gave no answer.' );
		self::assertSame( array(), $read[0], "$file loaded first: none of the three classes before it." );
		self::assertSame( array( null, null, null ), $read[1], "$file loaded first, then the other two: the place of the engine, the one of the planning in Push and the one of the way back stay empty." );
		self::assertTrue( 0 === $read[2], "$file loaded first, then the other two: none of the four files of the code is loaded." );
	}

	/**
	 * T8.1-3.
	 * Prüft: admit_code() of the engine and of Push with the name of a class
	 * that is not loaded, and admit() of the way back with a value that is
	 * no callable, leave each place empty; then code_item() of the engine
	 * gives for a plan with the key code the text of a kind no step writes,
	 * and code_plan() of Push gives what the core holds without the
	 * entrance (the value, or what its Closure makes).
	 * Sonst: a place would hold a name or a value that cannot be called, and
	 * a later step of a run of the code would call a class that is not there
	 * (an error of PHP) instead of failing with the text of the core.
	 */
	public function testAnEntranceThatIsNotLoadedOrNoCallableLeavesItsPlaceEmptyAndTheCoreAnswersAsWithoutIt(): void {
		$root = dirname( __DIR__ );
		require_once $root . '/includes/sync/class-sync-engine.php';
		require_once $root . '/includes/sync/class-sync-push.php';
		require_once $root . '/includes/sync/class-sync-revert.php';
		$engine = new \ReflectionProperty( 'AB_MCP_Sync_Engine', 'code' );
		$push   = new \ReflectionProperty( 'AB_MCP_Sync_Push', 'code' );
		$back   = new \ReflectionProperty( 'AB_MCP_Sync_Revert', 'entrance' );
		$was    = array( $engine->getValue(), $push->getValue(), $back->getValue() );
		$item   = new \ReflectionMethod( 'AB_MCP_Sync_Engine', 'code_item' );
		$plan   = new \ReflectionMethod( 'AB_MCP_Sync_Push', 'code_plan' );
		try {
			$engine->setValue( null, null );
			$push->setValue( null, null );
			$back->setValue( null, null );

			\AB_MCP_Sync_Engine::admit_code( self::NOT_LOADED );
			self::assertNull( $engine->getValue(), 'The place of the engine takes no name of a class that is not loaded.' );
			self::assertSame( sprintf( __( 'No step of this version writes the kind %s.', 'alphabridge-mcp' ), 'code' ), $item->invoke( null, array( 'code' => array() ), 1 ), 'Without the entrance a step of a plan of the code gets the text of a kind no step writes.' );

			\AB_MCP_Sync_Push::admit_code( self::NOT_LOADED );
			self::assertNull( $push->getValue(), 'The place of the planning in Push takes no name of a class that is not loaded.' );
			self::assertSame( 'held', $plan->invoke( null, 'plan', array(), 'held' ), 'Without the entrance the planning gives what the core holds.' );
			self::assertSame( 'made', $plan->invoke( null, 'plan', array(), static fn() => 'made' ), 'Without the entrance the planning gives what the Closure of the core makes.' );

			\AB_MCP_Sync_Revert::admit( array( self::NOT_LOADED, 'back' ) );
			self::assertNull( $back->getValue(), 'The place of the way back takes no value that is no callable.' );
		} finally {
			$engine->setValue( null, $was[0] );
			$push->setValue( null, $was[1] );
			$back->setValue( null, $was[2] );
		}
	}

	/** The name of the class each case of T8.1-5 defines in its process. */
	private const TRIAL = 'AB_MCP_Sync_Code_Trial';

	/**
	 * Each entrance with a value outside its contract (the place stays
	 * empty) and with one inside it (the place takes it): the class of the
	 * entrance, its place, the methods of the class the case defines, the
	 * value given (PHP), what the place holds then.
	 */
	public static function contracts(): array {
		$whole = array(
			'AB_MCP_Sync_Engine' => array( 'item', 'counts', 'run', 'finding' ),
			'AB_MCP_Sync_Push'   => array( 'of', 'step', 'shown', 'bind' ),
		);
		$out   = array();
		foreach ( $whole as $class => $methods ) {
			$name = 'AB_MCP_Sync_Engine' === $class ? 'the engine' : 'push';
			foreach ( $methods as $gone ) {
				$out[ "$name, a class without $gone" ] = array( $class, 'code', array_values( array_diff( $methods, array( $gone ) ) ), "admit_code( '" . self::TRIAL . "' )", null );
			}
			$out[ "$name, a class with the four" ] = array( $class, 'code', $methods, "admit_code( '" . self::TRIAL . "' )", self::TRIAL );
		}
		$out['the way back, a function'] = array( 'AB_MCP_Sync_Revert', 'entrance', array( 'back' ), "admit( 'strlen' )", null );
		$out['the way back, a Closure']  = array( 'AB_MCP_Sync_Revert', 'entrance', array( 'back' ), 'admit( static fn() => null )', null );
		$out['the way back, a method']   = array( 'AB_MCP_Sync_Revert', 'entrance', array( 'back' ), "admit( array( '" . self::TRIAL . "', 'back' ) )", array( self::TRIAL, 'back' ) );
		return $out;
	}

	/**
	 * T8.1-5.
	 * Prüft: in a process of its own, after the files of the three
	 * entrances, admit_code() of the engine takes a loaded class only with
	 * item(), counts(), run() and finding(), admit_code() of Push only with
	 * of(), step(), shown() and bind(), each public and static (the methods
	 * their readers call), and admit() of the way back takes a call of a
	 * class and a static method, never a function such as strlen or a
	 * Closure; outside the contract the place stays empty, inside it the
	 * place holds what was given.
	 * Sonst: a place would hold a class without a method its reader calls
	 * or a call with another signature, and a step of a run of the code
	 * would end with an error of PHP, or a check without the steps the
	 * class does not count would close as done (Codex round 8.1, 1 to 3).
	 */
	#[DataProvider( 'contracts' )]
	public function testAnEntranceOutsideItsContractLeavesItsPlaceEmpty( string $class, string $field, array $methods, string $given, $held ): void {
		$root  = dirname( __DIR__ );
		$code  = 'require ' . var_export( $root . '/tests/bootstrap.php', true ) . ';'
			. ' foreach ( ' . var_export( self::ENTRANCES, true ) . ' as $f ) { require_once ' . var_export( $root . '/', true ) . ' . $f; }'
			. ' final class ' . self::TRIAL . ' {' . implode( '', array_map( static fn( $m ) => " public static function $m() {}", $methods ) ) . ' }'
			. " $class::$given;"
			. ' $place = ( new ReflectionProperty( ' . var_export( $class, true ) . ', ' . var_export( $field, true ) . ' ) )->getValue();'
			. ' echo json_encode( $place instanceof Closure ? "a Closure" : $place );';
		$lines = array();
		exec( escapeshellarg( PHP_BINARY ) . ' -r ' . escapeshellarg( $code ) . ' 2>&1', $lines, $status );
		self::assertSame( 0, $status, 'The process that gives the entrance its value ended with an error of PHP: ' . str_replace( $root, '', implode( "\n", $lines ) ) );
		self::assertSame( $held, json_decode( implode( "\n", $lines ), true ), "$class::$given: the place holds what its contract takes, else nothing." );
	}

	/**
	 * T8.1-6.
	 * Prüft: without the entrance of the way back, continuation() of an
	 * interrupted way back of a run of the code whose last step of the way
	 * back is done already (no step planned or begun is left) refuses with
	 * ab_mcp_sync_revert_code, so the run is not led on and stays
	 * interrupted; the same state of a run of the contents goes on as before.
	 * Sonst: the plan of the continuation skips the done step before it asks
	 * the entrance, and its confirmation moves a run of the code on to
	 * reverting and closed_reverted in Free alone (Codex round 8.1, 4; BA8
	 * 8.1a, error way (5)).
	 */
	public function testAWayBackOfTheCodeWhoseLastStepIsDoneStaysInterruptedWithoutTheEntrance(): void {
		$root = dirname( __DIR__ );
		foreach ( self::ENTRANCES as $file ) {
			require_once $root . '/' . $file;
		}
		// The refusal names the folder of the marks of the protected store,
		// read through $wpdb: the one of the unit tests of the takeover.
		require_once __DIR__ . '/sync-stubs.php';
		$db    = $GLOBALS['wpdb'] ?? null;
		$back  = new \ReflectionProperty( 'AB_MCP_Sync_Revert', 'entrance' );
		$was   = $back->getValue();
		$on    = new \ReflectionMethod( 'AB_MCP_Sync_Revert', 'continuation' );
		$run   = array(
			'run_id' => 7,
			'type'   => 'push',
			'state'  => 'interrupted',
			'plan'   => array( 'code' => array() ),
		);
		$steps = array(
			array(
				'seq'    => 4,
				'op'     => 'revert',
				'state'  => 'done',
				'parts'  => array(
					'forward_seq' => 3,
					'forward_run' => 7,
				),
				'result' => null,
			),
		);
		try {
			$GLOBALS['wpdb'] = new \AbTestSyncWpdb();
			$back->setValue( null, null );
			$code     = $on->invoke( null, $run, $steps, 'print', 'source' );
			$contents = $on->invoke( null, array( 'plan' => array( 'objects' => array() ) ) + $run, $steps, 'print', 'source' );
		} finally {
			$back->setValue( null, $was );
			$GLOBALS['wpdb'] = $db;
		}
		self::assertInstanceOf( \WP_Error::class, $code, 'Without the entrance the way back of the code is not led on, also where its last step is done.' );
		self::assertSame( 'ab_mcp_sync_revert_code', $code->get_error_code() );
		self::assertIsArray( $contents, 'The way back of a run of the contents goes on as before.' );
		self::assertTrue( $contents['same_run'] );
	}

	/**
	 * T8.1-13.
	 * Prüft: continuation() of an interrupted way back of a run of the code
	 * with a step of the way back still planned, the place of the way back
	 * holding a call of a class and a static method (as admit() takes it)
	 * whose answer for continue is a string: the refusal
	 * ab_mcp_sync_revert_code, no TypeError, and no query that writes; the
	 * same call with an answer with shown and live leads the step on.
	 * Sonst: code() passes any answer of the entrance on, continuation()
	 * reads ['shown'] of a string, and the plan of the way back ends with an
	 * error of PHP instead of a refusal (confirmation of Codex round 8.1, B2;
	 * Befund 3).
	 */
	public function testAnAnswerOfTheEntranceOfTheWayBackThatContinuationCannotReadIsRefused(): void {
		$root = dirname( __DIR__ );
		foreach ( self::ENTRANCES as $file ) {
			require_once $root . '/' . $file;
		}
		require_once __DIR__ . '/sync-stubs.php';
		$db    = $GLOBALS['wpdb'] ?? null;
		$back  = new \ReflectionProperty( 'AB_MCP_Sync_Revert', 'entrance' );
		$was   = $back->getValue();
		$on    = new \ReflectionMethod( 'AB_MCP_Sync_Revert', 'continuation' );
		$run   = array(
			'run_id' => 7,
			'type'   => 'push',
			'state'  => 'interrupted',
			'plan'   => array( 'code' => array() ),
		);
		$steps = array(
			array(
				'seq'    => 4,
				'op'     => 'revert',
				'state'  => 'planned',
				'parts'  => array(
					'forward_seq' => 3,
					'forward_run' => 7,
				),
				'result' => null,
			),
		);
		try {
			$GLOBALS['wpdb'] = new \AbTestSyncWpdb();
			\AB_MCP_Sync_Revert::admit( array( SyncEntranceTrialWayBack::class, 'back' ) );
			self::assertSame( array( SyncEntranceTrialWayBack::class, 'back' ), $back->getValue(), 'The place takes the call.' );
			SyncEntranceTrialWayBack::$answer = 'a string';
			try {
				$string = $on->invoke( null, $run, $steps, 'print', 'source' );
			} catch ( \TypeError $e ) {
				$string = $e;
			}
			$writes                           = preg_grep( '/^\s*(UPDATE|INSERT|DELETE|REPLACE)\b/i', $GLOBALS['wpdb']->queries );
			SyncEntranceTrialWayBack::$answer = array(
				'shown' => array( 'seq' => 4 ),
				'live'  => array(),
			);
			$read = $on->invoke( null, $run, $steps, 'print', 'source' );
		} finally {
			$back->setValue( null, $was );
			$GLOBALS['wpdb'] = $db;
		}
		self::assertInstanceOf( \WP_Error::class, $string, 'An answer for continue that is a string is refused, no error of PHP: ' . ( $string instanceof \Throwable ? get_class( $string ) . ': ' . $string->getMessage() : gettype( $string ) ) );
		self::assertSame( 'ab_mcp_sync_revert_code', $string->get_error_code() );
		self::assertSame( array(), $writes, 'Nothing is written: the run stays as it is.' );
		self::assertIsArray( $read, 'An answer with shown and live leads the step on.' );
		self::assertSame( array( array( 'seq' => 4 ) ), $read['shown'] );
	}
}

/** T8.1-13: the entrance of the way back, a static method of a class whose answer the case sets. */
final class SyncEntranceTrialWayBack {

	/** @var mixed What back() answers. */
	public static $answer = null;

	public static function back( $at, array $run, array $step, $forward, $accept ) {
		return self::$answer;
	}
}
