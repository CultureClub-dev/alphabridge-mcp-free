<?php
/**
 * The guard of the files of an attachment (Z8b branch 9, Z33; T9-U1-3, from
 * the first case of Pro's SyncMediaGuardProTest, T9-P4-2, moved with the
 * replacer in U1), read from the sources with the tokenizer:
 *
 * - the writer of the attachments (class-sync-attachment-writer.php) calls
 *   no rename() and opens a file only with the modes xb (make it, never over
 *   another) and rb (read it);
 * - the replacer of media files (class-sync-media-replace.php) has exactly
 *   one rename(), in AB_MCP_Sync_Media_Replace_Calls::rename(): a file of an
 *   attachment is written over there alone, behind its backup.
 *
 * Each rule is also run over a copy of its source changed in memory, which
 * it has to refuse (the red proof in a copy).
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use PHPUnit\Framework\TestCase;

final class SyncMediaGuardTest extends TestCase {

	/** The modes the writer may open a file with. */
	private const MODES = array( "'xb'", "'rb'" );

	/** A file of includes/sync/ of this stand. */
	private static function sync( string $name ): string {
		$path = dirname( __DIR__ ) . '/includes/sync/' . $name;
		self::assertFileIsReadable( $path );
		return (string) file_get_contents( $path );
	}

	/** The tokens of a source without whitespace and comments. */
	private static function tokens( string $source ): array {
		return array_values( array_filter( token_get_all( $source ), static fn( $t ) => ! is_array( $t ) || ! in_array( $t[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) );
	}

	/** The text of a token. */
	private static function text( $token ): string {
		return is_array( $token ) ? $token[1] : $token;
	}

	/**
	 * Each call of a function of PHP by its name (not a method, not a
	 * declaration): its index in tokens() and its line.
	 *
	 * @return array<int,array{0:int,1:int}> [ index, line ] per call.
	 */
	private static function calls_of( array $t, string $name ): array {
		$out = array();
		foreach ( $t as $i => $token ) {
			if ( ! is_array( $token ) || T_STRING !== $token[0] || '(' !== ( $t[ $i + 1 ] ?? null ) || strtolower( $token[1] ) !== $name ) {
				continue;
			}
			if ( in_array( self::text( $t[ $i - 1 ] ?? '' ), array( '->', '::', 'function', '?->' ), true ) ) {
				continue;
			}
			$out[] = array( $i, (int) $token[2] );
		}
		return $out;
	}

	/**
	 * What the writer does to a file that only the replacer may do: each
	 * call of rename(), each fopen() with a mode other than a literal xb or
	 * rb; and how often it opens with xb.
	 *
	 * @return array{0:string[],1:int}
	 */
	private static function writer_findings( string $source ): array {
		$t     = self::tokens( $source );
		$found = array();
		$made  = 0;
		foreach ( self::calls_of( $t, 'rename' ) as $call ) {
			$found[] = 'rename() at line ' . $call[1];
		}
		foreach ( self::calls_of( $t, 'fopen' ) as $call ) {
			// The second argument at the depth of the call.
			$depth = 0;
			$arg   = array();
			$n     = 0;
			for ( $j = $call[0] + 1; $j < count( $t ); $j++ ) {
				$x = self::text( $t[ $j ] );
				if ( in_array( $x, array( '(', '[', '{' ), true ) ) {
					++$depth;
					if ( 1 === $depth ) {
						continue;
					}
				}
				if ( in_array( $x, array( ')', ']', '}' ), true ) ) {
					--$depth;
					if ( 0 === $depth ) {
						break;
					}
				}
				if ( 1 === $depth && ',' === $x ) {
					++$n;
					continue;
				}
				if ( 1 === $n ) {
					$arg[] = $x;
				}
			}
			$mode = implode( ' ', $arg );
			if ( ! in_array( $mode, self::MODES, true ) ) {
				$found[] = 'fopen() with the mode ' . $mode . ' at line ' . $call[1];
			}
			$made += "'xb'" === $mode ? 1 : 0;
		}
		return array( $found, $made );
	}

	/**
	 * Where the replacer renames other than once, in Calls::rename(): each
	 * rename() outside that method, and that method without its one.
	 *
	 * @return string[]
	 */
	private static function replacer_findings( string $source ): array {
		$t      = self::tokens( $source );
		$found  = array();
		$inside = 0;
		// The tokens of rename() of the class of the calls, from its name to
		// the brace that closes it.
		$from = null;
		$to   = null;
		$in   = false;
		foreach ( $t as $i => $token ) {
			if ( is_array( $token ) && T_CLASS === $token[0] ) {
				$in = 'AB_MCP_Sync_Media_Replace_Calls' === self::text( $t[ $i + 1 ] ?? '' );
			}
			if ( $in && null === $from && is_array( $token ) && T_FUNCTION === $token[0] && 'rename' === self::text( $t[ $i + 1 ] ?? '' ) ) {
				$depth = 0;
				for ( $j = $i; $j < count( $t ); $j++ ) {
					$x = self::text( $t[ $j ] );
					if ( '{' === $x ) {
						++$depth;
					} elseif ( '}' === $x && 0 === --$depth ) {
						break;
					}
				}
				list( $from, $to ) = array( $i, $j );
			}
		}
		foreach ( self::calls_of( $t, 'rename' ) as $call ) {
			if ( null !== $from && $call[0] > $from && $call[0] < $to ) {
				++$inside;
				continue;
			}
			$found[] = 'rename() at line ' . $call[1] . ', outside Calls::rename()';
		}
		if ( 1 !== $inside ) {
			$found[] = 'Calls::rename() with ' . $inside . ' calls of rename(), not one';
		}
		return $found;
	}

	/**
	 * T9-U1-3 (Wächter, Z33). Prüft: der Schreiber ruft kein rename() und öffnet
	 *         nur mit xb und rb (mindestens einmal xb); eine Kopie mit rename()
	 *         und eine mit dem Modus wb fallen durch.
	 * Sonst: ein Umbau schriebe an Z33 vorbei eine Datei eines Anhangs über.
	 */
	public function testTheWriterRenamesNoFileAndOpensOneOnlyToMakeOrToRead(): void {
		$source             = self::sync( 'class-sync-attachment-writer.php' );
		list( $found, $xb ) = self::writer_findings( $source );
		self::assertSame( array(), $found );
		self::assertGreaterThan( 0, $xb, 'The rule holds over the fopen() that lays the files.' );
		$wb = preg_replace( "/(fopen\\( [^;]*?)'xb'/", "\\1'wb'", $source, 1 );
		self::assertNotSame( $source, $wb );
		self::assertNotSame( array(), self::writer_findings( (string) $wb )[0], 'A copy that opens with wb fails.' );
		$renames = str_replace( 'public static function own_files( array $journal ) {', "public static function own_files( array \$journal ) {\n\t\trename( 'a', 'b' );", $source );
		self::assertNotSame( $source, $renames );
		self::assertNotSame( array(), self::writer_findings( $renames )[0], 'A copy that renames fails.' );
	}

	/**
	 * T9-U1-3 (Wächter, Z33). Prüft: der Ersetzer hat genau ein rename(), in
	 *         AB_MCP_Sync_Media_Replace_Calls::rename(); eine Kopie mit einem
	 *         zweiten rename() und eine ohne das in Calls::rename() fallen durch.
	 * Sonst: eine zweite Stelle überschriebe eine Datei ohne Sicherung.
	 */
	public function testTheReplacerRenamesOnlyInItsOneCall(): void {
		$source = self::sync( 'class-sync-media-replace.php' );
		self::assertSame( array(), self::replacer_findings( $source ) );
		$second = str_replace( "\tpublic static function forget() {\n", "\tpublic static function forget() {\n\t\trename( 'a', 'b' );\n", $source );
		self::assertNotSame( $source, $second );
		$found = self::replacer_findings( $second );
		self::assertCount( 1, $found, 'A copy with a second rename() fails.' );
		self::assertStringEndsWith( ', outside Calls::rename()', $found[0] );
		$none = str_replace( 'return @rename( $from, $to );', 'return @copy( $from, $to );', $source );
		self::assertNotSame( $source, $none );
		self::assertSame( array( 'Calls::rename() with 0 calls of rename(), not one' ), self::replacer_findings( $none ), 'A copy whose call does not rename fails.' );
	}
}
