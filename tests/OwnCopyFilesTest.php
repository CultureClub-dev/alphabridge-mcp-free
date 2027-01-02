<?php
/**
 * The order in which the files of a staging copy this site makes of itself
 * come (AB_MCP_Own_Copy_Files), name by name: what protects a folder first,
 * and after a name the same ones every time, whatever they are called. On
 * real folders and a real database: tests/integration/OwnCopyFilesTest.php.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Own_Copy_Files as Files;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/** In its own processes: the check loads classes of the takeover the other tests do without. */
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
#[\PHPUnit\Framework\Attributes\PreserveGlobalState( false )]
final class OwnCopyFilesTest extends TestCase {

	/** In the order they come. */
	private const NAMES = array( '.HTACCESS', '.htaccess', 'web.config', 'wp-load.php', 'admin.php', 'wp-blog-header.php', 'INDEX.php', 'index.html', 'index.php', ' ', '.a', '.htaccess.txt', '0', '00', '10', '2', '9', 'A', 'B', 'a', 'a b', 'a.php', 'index', 'my.htaccess', "o\xcc\x88", "z\n", "\x80", "\xc3\xb6", "\xff", "\xff\xfe.jpg" );

	protected function setUp(): void {
		require_once __DIR__ . '/../includes/copy/class-own-copy-files.php';
		ab_test_reset();
	}

	/** The names that come after one, the first first. */
	private static function after( string $name, array $names ): array {
		return array_reverse( ( new ReflectionMethod( Files::class, 'order' ) )->invoke( null, $names, $name ) );
	}

	public function testWhatProtectsAFolderComesFirstAndTheRestByItsBytes(): void {
		$names = self::NAMES;
		mt_srand( 5 );
		for ( $n = 0; $n < 20; $n++ ) {
			shuffle( $names );
			self::assertSame( self::NAMES, self::after( '', $names ) );
		}
	}

	public function testAfterANameTheNextOneComesAlsoWhereItIsGone(): void {
		foreach ( self::NAMES as $n => $name ) {
			$rest = array_slice( self::NAMES, $n + 1 );
			self::assertSame( $rest, self::after( $name, self::NAMES ), rawurlencode( $name ) );
			self::assertSame( $rest, self::after( $name, array_diff( self::NAMES, array( $name ) ) ), rawurlencode( $name ) );
		}
		self::assertSame( array(), self::after( '', array() ) );
	}
}
