<?php
/**
 * The guard of B1 A1 (K1a): every call of
 * random_int() in AB_MCP_Change_Lock has decimal bounds that 32-bit PHP holds
 * (at most 2147483647), so that the first acquisition never ends with a
 * TypeError in stamp() before its INSERT. Read from the tokens of the file
 * (token_get_all()), no database needed.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use PHPUnit\Framework\TestCase;

final class ChangeLockStampTest extends TestCase {

	/** The largest int of 32-bit PHP. */
	private const MAX32 = '2147483647';

	/** Tokens that are no code. */
	private const SKIP = array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT );

	public function testEveryCallOfRandomIntHasBoundsThat32BitPhpHolds(): void {
		$tokens = token_get_all( (string) file_get_contents( dirname( __DIR__ ) . '/includes/lifecycle/class-change-lock.php' ) );
		$calls  = 0;
		$over   = array();
		foreach ( $tokens as $i => $token ) {
			if ( ! is_array( $token ) || 'random_int' !== ltrim( strtolower( $token[1] ), '\\' ) || '(' !== self::near( $tokens, $i, 1 ) || in_array( self::near( $tokens, $i, -1 ), array( 'function', '->', '?->', '::' ), true ) ) {
				continue;
			}
			++$calls;
			$bounds = self::arguments( $tokens, $i );
			self::assertCount( 2, $bounds, "random_int() at line {$token[2]}: two bounds." );
			foreach ( $bounds as $bound ) {
				$digits = str_replace( '_', '', $bound );
				self::assertMatchesRegularExpression( '/^(0|[1-9]\d*)$/D', $digits, "random_int() at line {$token[2]}: a decimal bound, not $bound." );
				if ( strlen( $digits ) > strlen( self::MAX32 ) || ( strlen( $digits ) === strlen( self::MAX32 ) && strcmp( $digits, self::MAX32 ) > 0 ) ) {
					$over[] = "random_int() at line {$token[2]}: the bound $bound exceeds " . self::MAX32 . '.';
				}
			}
		}
		self::assertGreaterThanOrEqual( 1, $calls, 'At least one call of random_int() in the lock.' );
		self::assertSame( array(), $over, implode( "\n", $over ) );
	}

	/** The text of the nearest token of code after $at ($step 1) or before it ($step -1), in lower case; '' at either end. */
	private static function near( array $tokens, int $at, int $step ): string {
		for ( $i = $at + $step; isset( $tokens[ $i ] ); $i += $step ) {
			if ( ! is_array( $tokens[ $i ] ) || ! in_array( $tokens[ $i ][0], self::SKIP, true ) ) {
				return strtolower( is_array( $tokens[ $i ] ) ? $tokens[ $i ][1] : $tokens[ $i ] );
			}
		}
		return '';
	}

	/**
	 * The arguments of the call whose name is token $at, each as the text of
	 * its tokens of code.
	 *
	 * @return list<string>
	 */
	private static function arguments( array $tokens, int $at ): array {
		$args  = array();
		$depth = 0;
		for ( $i = $at + 1; isset( $tokens[ $i ] ); $i++ ) {
			$text = is_array( $tokens[ $i ] ) ? $tokens[ $i ][1] : $tokens[ $i ];
			if ( is_array( $tokens[ $i ] ) && in_array( $tokens[ $i ][0], self::SKIP, true ) ) {
				continue;
			}
			$opens = in_array( $text, array( '(', '[', '{' ), true );
			if ( ! $opens && in_array( $text, array( ')', ']', '}' ), true ) && 0 === --$depth ) {
				return $args;
			}
			if ( $opens && 0 === $depth++ || 1 === $depth && ',' === $text ) {
				$args[] = '';
			} else {
				$args[ count( $args ) - 1 ] .= $text;
			}
		}
		return $args;
	}
}
