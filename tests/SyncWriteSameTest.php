<?php
/**
 * The comparison of two states (AB_MCP_Sync_Write::same(), T5-3): by the
 * bytes PHP stores each with (serialize(), field()), never by loose
 * equality or by an encoding that can fail. One table of cases: the same
 * values, a number against a string, empty fields, and what else the bytes
 * tell apart (the type of a number, the order of the keys, a string whose
 * other encoding fails).
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Sync_Write;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/sync/class-sync-write.php';

final class SyncWriteSameTest extends TestCase {

	/**
	 * Two states and whether they are the same.
	 *
	 * @return array<string,array{0:mixed,1:mixed,2:bool}>
	 */
	public static function states(): array {
		return array(
			'the same string'                         => array( 'Home', 'Home', true ),
			'the same number'                         => array( 7, 7, true ),
			'the same row'                            => array( array( 'a' => '1', 'b' => array( 2, 3 ) ), array( 'a' => '1', 'b' => array( 2, 3 ) ), true ),
			'an empty string twice'                   => array( '', '', true ),
			'null twice'                              => array( null, null, true ),
			'an empty row twice'                      => array( array(), array(), true ),
			'a number against its string'             => array( 1, '1', false ),
			'a field as number against as string'     => array( array( 'a' => '1' ), array( 'a' => 1 ), false ),
			'a whole number against a float'          => array( 1, 1.0, false ),
			'zero against an empty string'            => array( 0, '', false ),
			'the string zero against zero'            => array( '0', 0, false ),
			'true against one'                        => array( true, 1, false ),
			'an empty string against false'           => array( '', false, false ),
			'an empty string against null'            => array( '', null, false ),
			'null against false'                      => array( null, false, false ),
			'an empty row against null'               => array( array(), null, false ),
			'an empty field against a missing one'    => array( array( 'a' => '' ), array(), false ),
			'an empty field against a null one'       => array( array( 'a' => '' ), array( 'a' => null ), false ),
			'the same fields in another order'        => array( array( 'a' => 1, 'b' => 2 ), array( 'b' => 2, 'a' => 1 ), false ),
			'a space more'                            => array( 'Home', 'Home ', false ),
			'two strings whose JSON fails'            => array( "\xB1", "\xB2", false ),
		);
	}

	/**
	 * Prüft: (T5-3) two states are the same exactly where their bytes are
	 * (serialize() of each), for every case of the table, both ways round.
	 * Sonst: a step would take a changed object for unchanged (a number
	 * written as a string, an emptied field, two strings an encoding fails
	 * on alike) and write over another hand's change, or deviate where
	 * nothing changed.
	 *
	 * @param mixed $a    A state.
	 * @param mixed $b    Another.
	 * @param bool  $same Whether they are the same.
	 */
	#[DataProvider( 'states' )]
	public function testTwoStatesAreTheSameExactlyWhereTheirBytesAre( $a, $b, bool $same ): void {
		self::assertSame( $same, AB_MCP_Sync_Write::same( $a, $b ) );
		self::assertSame( $same, AB_MCP_Sync_Write::same( $b, $a ), 'Both ways round.' );
		self::assertTrue( AB_MCP_Sync_Write::same( $a, $a ), 'A state is the same as itself.' );
	}
}
