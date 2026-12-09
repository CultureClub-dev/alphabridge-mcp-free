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
 * without the entrance (T8.1-3). The core without them in a run is tested by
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
}
