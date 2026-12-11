<?php
/**
 * The choice of the uninstall routine of a plugin removed (T6-F1-3, Z8b
 * branch 6, L3): uninstall is a field of the selection of its own, a list
 * of entry numbers of the report, each of them in accept as well; any other
 * value, and a number that is not in accept, refuse the selection
 * (ab_mcp_sync_push_selection), so no routine deletes data without the
 * release of the removal and its own choice. Where it names an entry it is
 * part of the selection in its one spelling (the key of the replay and the
 * token bind it), sorted; where it names none the selection is spelt as
 * before.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Sync_Push;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use WP_Error;

require_once dirname( __DIR__ ) . '/includes/sync/class-sync-push.php';
require_once __DIR__ . '/sync-run-stubs.php';

final class SyncUninstallChoiceTest extends TestCase {

	/** What the private selection_of() of AB_MCP_Sync_Push gives for $a. */
	private static function selection( array $a ) {
		return ( new ReflectionMethod( AB_MCP_Sync_Push::class, 'selection_of' ) )->invoke( null, $a );
	}

	/**
	 * uninstall as passed, and what the refusal says.
	 *
	 * @return array<string,array{0:array,1:string}>
	 */
	public static function refused(): array {
		$not_in_accept = 'Entry 7 is in uninstall but not in accept';
		$no_list       = 'uninstall is a list of entry numbers of the report';
		return array(
			'without accept'               => array( array( 'select' => array( 7 ), 'uninstall' => array( 7 ) ), $not_in_accept ),
			'another entry in accept'      => array( array( 'select' => array( 7, 9 ), 'accept' => array( 9 ), 'uninstall' => array( 9, 7 ) ), $not_in_accept ),
			'a typed number'               => array( array( 'select' => array( 7 ), 'accept' => array( 7 ), 'uninstall' => array( '7x' ) ), $no_list ),
			'a fraction'                   => array( array( 'select' => array( 7 ), 'accept' => array( 7 ), 'uninstall' => array( 7.0 ) ), $no_list ),
			'true'                         => array( array( 'select' => array( 1 ), 'accept' => array( 1 ), 'uninstall' => array( true ) ), $no_list ),
			'zero'                         => array( array( 'select' => array( 7 ), 'accept' => array( 7 ), 'uninstall' => array( 0 ) ), $no_list ),
			'one number, not a list'       => array( array( 'select' => array( 7 ), 'accept' => array( 7 ), 'uninstall' => 7 ), $no_list ),
			'an object of numbers'         => array( array( 'select' => array( 7 ), 'accept' => array( 7 ), 'uninstall' => array( 'a' => 7 ) ), $no_list ),
		);
	}

	#[DataProvider( 'refused' )]
	public function testAnUninstallRoutineIsChosenOnlyByItsOwnFieldWithItsNumberInAccept( array $a, string $says ): void {
		$got = self::selection( $a );
		self::assertInstanceOf( WP_Error::class, $got, 'The selection is refused.' );
		self::assertSame( 'ab_mcp_sync_push_selection', $got->get_error_code() );
		self::assertStringContainsString( $says, $got->get_error_message() );
	}

	public function testAChosenRoutineIsPartOfTheSelectionAndNoChoiceLeavesItAsBefore(): void {
		$chosen = self::selection(
			array(
				'select'    => array( 9, 7 ),
				'accept'    => array( '9', 7 ),
				'uninstall' => array( '9', 7, 9 ),
			)
		);
		self::assertIsArray( $chosen );
		self::assertSame( array( 7, 9 ), $chosen['uninstall'], 'Each number once, sorted, as accept.' );
		self::assertSame( array( 7, 9 ), $chosen['accept'] );

		$before = self::selection(
			array(
				'select' => array( 7 ),
				'accept' => array( 7 ),
			)
		);
		self::assertIsArray( $before );
		self::assertArrayNotHasKey( 'uninstall', $before, 'Without a choice the selection is spelt as before.' );
		self::assertSame( $before, self::selection( array( 'select' => array( 7 ), 'accept' => array( 7 ), 'uninstall' => array() ) ), 'An empty choice is no choice.' );
		self::assertSame( array( 'all', 'as_draft', 'choices', 'packages', 'select', 'accept' ), array_keys( $before ) );
	}
}
