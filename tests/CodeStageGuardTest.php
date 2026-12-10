<?php
/**
 * The guards of Z8b branch 4 over the source by its tokens (plan 3.1, the
 * one place of each promise; Auftrag «Durchsetzungsorte»), as far as they
 * hold for the code of Free since the stage moved to Pro (branch 8 of the
 * move, part 8.3a1, T8.3-1; from_org() and the states of a stage are held in
 * Pro by CodeStageGuardProTest, T8.3-2). Free keeps the downloader of the
 * stage (AB_MCP_Sync_Code_Stage::fetch_zip(), F8-5), the install tools that
 * reach it with a version (D2) and the form of the row of a stage.
 *
 * - Z5: in includes/sync/ only the downloader names downloads.wordpress.org,
 *   there only in ORG_URL; no unzip_file() in the shipped code of Free (no
 *   unpacker for a ZIP of a foreign source on this site); the downloader is
 *   called only by install_version() of the install tools.
 * - Z6: no shipped file of Free but the form of its row knows the format of
 *   a state of a stage.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use PHPUnit\Framework\TestCase;

final class CodeStageGuardTest extends TestCase {

	private const STAGE = 'includes/sync/class-sync-code-stage.php';

	private static function root(): string {
		return dirname( __DIR__ ) . '/';
	}

	/**
	 * Every place a name occurs as code (no comment, no string), with the
	 * function it lies in: [ function, line ].
	 *
	 * @return array<int,array{0:string,1:int,2:string}> function, line, the token before.
	 */
	private static function places( string $file, string $name ): array {
		$tokens   = token_get_all( (string) file_get_contents( self::root() . $file ) );
		$out      = array();
		$function = '';
		$depth    = 0;
		$open     = null;
		$prev     = '';
		foreach ( $tokens as $i => $t ) {
			if ( is_array( $t ) && T_FUNCTION === $t[0] ) {
				for ( $j = $i + 1; isset( $tokens[ $j ] ); $j++ ) {
					if ( is_array( $tokens[ $j ] ) && T_STRING === $tokens[ $j ][0] ) {
						$function = $tokens[ $j ][1];
						$open     = $depth;
						break;
					}
					if ( '(' === $tokens[ $j ] ) {
						break;
					}
				}
			}
			if ( '{' === $t || ( is_array( $t ) && in_array( $t[0], array( T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ), true ) ) ) {
				++$depth;
			} elseif ( '}' === $t ) {
				--$depth;
				if ( null !== $open && $depth === $open ) {
					$function = '';
					$open     = null;
				}
			}
			if ( is_array( $t ) && in_array( $t[0], array( T_STRING, T_CONSTANT_ENCAPSED_STRING ), true ) && ( $name === $t[1] || "'" . $name . "'" === $t[1] ) ) {
				$out[] = array( $function, $t[2], $prev );
			}
			if ( ! is_array( $t ) || ! in_array( $t[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
				$prev = is_array( $t ) ? $t[1] : $t;
			}
		}
		return $out;
	}

	/** @return string[] The shipped PHP files under includes/, relative. */
	private static function shipped(): array {
		$out = array();
		$it  = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( self::root() . 'includes', \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $file ) {
			if ( 'php' === $file->getExtension() ) {
				$out[] = substr( $file->getPathname(), strlen( self::root() ) );
			}
		}
		sort( $out );
		return $out;
	}

	/**
	 * T8.3-1 (BA8 8.3a1 Schritt 3). Prüft: unter includes/sync/ nennt nur die Datei des
	 *         Downloaders downloads.wordpress.org, dort nur in ORG_URL; kein unzip_file()
	 *         im ausgelieferten Code von Free; den Downloader ruft nur install_version()
	 *         der Installationswerkzeuge.
	 * Sonst: Free hätte einen zweiten Weg zu einem Paket von wordpress.org oder einen
	 *        Entpacker für ein fremdes ZIP auf der Live-Site (Z5, plan E3).
	 */
	public function testOnlyTheDownloaderNamesWordpressOrgAndOnlyInstallVersionCallsIt(): void {
		$naming = array();
		foreach ( self::shipped() as $file ) {
			$code = (string) file_get_contents( self::root() . $file );
			if ( 0 === strpos( $file, 'includes/sync/' ) && false !== stripos( $code, 'downloads.wordpress.org' ) ) {
				$naming[] = $file;
			}
		}
		self::assertSame( array( self::STAGE ), $naming, 'In the takeover only the downloader names downloads.wordpress.org.' );
		self::assertSame( array( '' ), array_values( array_unique( array_column( self::places( self::STAGE, 'https://downloads.wordpress.org/' ), 0 ) ) ), 'Its address in ORG_URL only (a constant of the class).' );
		$unzip = array();
		foreach ( self::shipped() as $file ) {
			foreach ( self::places( $file, 'unzip_file' ) as $place ) {
				$unzip[] = $file . ' ' . $place[0];
			}
		}
		self::assertSame( array(), $unzip, 'No unpacker of a ZIP in the shipped code of Free (plan E3: no unpacker for a foreign ZIP on the live site).' );
		$callers = array();
		foreach ( self::shipped() as $file ) {
			foreach ( self::places( $file, 'fetch_zip' ) as $place ) {
				if ( 'function' !== $place[2] ) {
					$callers[] = $file . ' ' . $place[0];
				}
			}
		}
		sort( $callers );
		self::assertSame( array( 'includes/tools/class-tools-install-update.php install_version' ), $callers, 'The downloader is called by install_version() only (D2).' );
	}

	/**
	 * T8.3-1 (BA8 8.3a1 Schritt 3). Prüft: das Format eines Zustands einer Stufe
	 *         (ab-code-stage/1) kennt im ausgelieferten Code von Free nur die Form
	 *         seiner Zeile (includes/class-store-inputs.php).
	 * Sonst: eine Datei von Free schriebe einen Zustand einer Stufe an der Stufe von
	 *        Pro vorbei (Z6).
	 */
	public function testOnlyTheFormOfItsRowKnowsTheFormatOfAStateOfAStage(): void {
		$format = array();
		foreach ( self::shipped() as $file ) {
			if ( false !== strpos( (string) file_get_contents( self::root() . $file ), 'ab-code-stage/1' ) ) {
				$format[] = $file;
			}
		}
		self::assertSame( array( 'includes/class-store-inputs.php' ), $format, 'No file of Free but the form of its row knows the format of a state of a stage.' );
	}
}
