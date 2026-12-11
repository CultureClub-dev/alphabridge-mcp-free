<?php
/**
 * accept of the way back read strictly (T6-F1-2, VB-4 of Z8b branch 6;
 * «Ungültiges Listenelement am Rückweg» of the addendum after the Codex
 * round): a list with an element that is no seq ("7x", 7.5, true, 0) is
 * refused before any step is planned (ab_mcp_sync_revert_accept), past the
 * check of the tool, which refuses a scalar before; the entrance of the
 * code never hears of it. A seq as a whole number or its digits releases
 * the step it names, and only that one.
 *
 * The plan of the way back of an open run of the code with one write step,
 * 7, whose entrance would take accept (a step a release can be given for):
 * the entrance of this test notes what it is asked with and ends the plan.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Sync_Revert;
use AB_MCP_Sync_Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;
use WP_Error;

require_once __DIR__ . '/sync-run-stubs.php';
require_once dirname( __DIR__ ) . '/includes/sync/class-sync-revert.php';

/** A $wpdb that answers the steps of run 7 and no run of a way back. */
final class SyncRevertAcceptWpdb {
	public $prefix     = 'wp_';
	public $options    = 'wp_options';
	public $last_error = '';
	/** @var string[] */
	public $queries = array();

	public function prepare( $query, ...$args ) {
		return ( new \AbTestSyncWpdb() )->prepare( $query, ...$args );
	}

	public function get_results( $query, $output = null ) {
		$this->queries[] = (string) $query;
		if ( 1 === preg_match( '/^SELECT \* FROM `[^`]+steps` WHERE run_id = 7 ORDER BY seq ASC$/', (string) $query ) ) {
			return array(
				array(
					'run_id'      => '7',
					'seq'         => '7',
					'pair_id'     => null,
					'op'          => 'write',
					'phase'       => '3',
					'depends'     => null,
					'state'       => 'done',
					'parts'       => null,
					'pair_before' => null,
					'result'      => null,
					'time'        => '1800000000',
				),
			);
		}
		return array();
	}
}

/** The entrance of the way back of this test: notes each call, ends the plan. */
final class SyncRevertAcceptEntrance {

	/** @var array<int,array{0:string,1:int,2:mixed}> What it was asked: where, the step, accept. */
	public static $asked = array();

	public static function back( $at, array $run, array $step, $forward, $accept ) {
		self::$asked[] = array( $at, (int) $step['seq'], $accept );
		return new WP_Error( 'ab_test_entrance_asked', 'The entrance of the test was asked.' );
	}
}

final class SyncRevertAcceptTest extends TestCase {

	/** @var mixed */
	private $db;

	/** @var mixed */
	private $entrance;

	protected function setUp(): void {
		$this->db       = $GLOBALS['wpdb'] ?? null;
		$this->entrance = ( new ReflectionProperty( AB_MCP_Sync_Revert::class, 'entrance' ) )->getValue();
		$GLOBALS['wpdb'] = new SyncRevertAcceptWpdb();
		( new ReflectionProperty( AB_MCP_Sync_Schema::class, 'status' ) )->setValue(
			null,
			array(
				'available' => true,
				'reason'    => null,
			)
		);
		AB_MCP_Sync_Revert::admit( array( SyncRevertAcceptEntrance::class, 'back' ) );
		SyncRevertAcceptEntrance::$asked = array();
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb'] = $this->db;
		( new ReflectionProperty( AB_MCP_Sync_Schema::class, 'status' ) )->setValue( null, null );
		( new ReflectionProperty( AB_MCP_Sync_Revert::class, 'entrance' ) )->setValue( null, $this->entrance );
	}

	/** The plan of the way back of the open run 7 of the code (way_back()) with accept as given; null leaves it out. */
	private static function plan( $accept ) {
		$run = array(
			'run_id' => 7,
			'type'   => 'push',
			'state'  => 'open',
			'plan'   => array( 'code' => array() ),
		);
		$a   = array( 'action' => 'plan' ) + ( null === $accept ? array() : array( 'accept' => $accept ) );
		return ( new ReflectionMethod( AB_MCP_Sync_Revert::class, 'way_back' ) )->invoke( null, $run, $a, 'print', 'source' );
	}

	/** @return array<string,array{0:array}> */
	public static function wrong(): array {
		return array(
			'a typed seq'      => array( array( '7x' ) ),
			'a fraction'       => array( array( 7.5 ) ),
			'true'             => array( array( true ) ),
			'zero'             => array( array( 0 ) ),
			'a negative seq'   => array( array( -7 ) ),
			'a seq and a typo' => array( array( 7, '8x' ) ),
			'digits padded'    => array( array( ' 7' ) ),
			'an object'        => array( array( 'seq' => 7 ) ),
		);
	}

	#[DataProvider( 'wrong' )]
	public function testAListWithAnElementThatIsNoSeqIsRefusedBeforeAnyStepIsPlanned( array $accept ): void {
		$got = self::plan( $accept );
		self::assertInstanceOf( WP_Error::class, $got );
		self::assertSame( 'ab_mcp_sync_revert_accept', $got->get_error_code(), 'Refused as accept that is no list of seqs, not planned with step 7 released: ' . $got->get_error_code() );
		self::assertStringContainsString( 'Use action=status to list the steps', $got->get_error_message() );
		self::assertSame( array(), SyncRevertAcceptEntrance::$asked, 'The entrance is not asked for any step.' );
	}

	public function testOneTextIsRefusedAsWell(): void {
		$got = self::plan( '7' );
		self::assertInstanceOf( WP_Error::class, $got );
		self::assertSame( 'ab_mcp_sync_revert_accept', $got->get_error_code() );
		self::assertSame( array(), SyncRevertAcceptEntrance::$asked );
	}

	/** @return array<string,array{0:array|null,1:bool}> */
	public static function given(): array {
		return array(
			'its seq'           => array( array( 7 ), true ),
			'its seq as digits' => array( array( '7' ), true ),
			'another seq'       => array( array( 8 ), false ),
			'an empty list'     => array( array(), false ),
			'left out'          => array( null, false ),
		);
	}

	#[DataProvider( 'given' )]
	public function testASeqReleasesTheStepItNamesAndNoOther( ?array $accept, bool $released ): void {
		$got = self::plan( $accept );
		self::assertInstanceOf( WP_Error::class, $got );
		self::assertSame( 'ab_test_entrance_asked', $got->get_error_code(), 'The plan reaches the entrance.' );
		self::assertSame( array( array( 'plan', 7, $released ) ), SyncRevertAcceptEntrance::$asked );
	}
}
