<?php
/**
 * The files of the font library as a kind of their own (Z8b branch 8, P1):
 * the type rule of a font file (AB_MCP_Sync_File_Kind::admit(), branch font;
 * plan E14 «Dateitypen») by its name and by its content, and the seam of the
 * kinds, so that a Pro of branch 7 still registers its engine file.
 *
 * The font files of these tests are made here, a few bytes each with the
 * head of its format (no font of anyone).
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Sync_File_Kind;
use AB_MCP_Sync_Kinds;
use PHPUnit\Framework\TestCase;
use WP_Error;

require_once __DIR__ . '/SyncKindsTest.php';
require_once __DIR__ . '/integration/support/class-test-seam.php';
require_once __DIR__ . '/../includes/sync/class-sync-file-kind.php';
require_once __DIR__ . '/../includes/sync/class-sync-post-writer.php';

/** A writer of a subclass that names the file of a face in its code (Z8b branch 8, P2: the writer of the fonts in Pro). */
final class FontFaceWriterOfTheCase extends \AB_MCP_Sync_Post_Writer {
	const TYPES           = array( 'wp_font_face' );
	const POST_RIGHT_META = array( '_wp_font_face_file' );
}

final class SyncFontKindTest extends TestCase {

	/** @var string The folder of the font files of a test. */
	private string $dir = '';

	protected function setUp(): void {
		AB_MCP_Sync_Kinds::reset();
		$this->dir = (string) realpath( sys_get_temp_dir() ) . '/ab-font-' . bin2hex( random_bytes( 6 ) );
		mkdir( $this->dir, 0700 );
	}

	protected function tearDown(): void {
		\AB_MCP_Test_Seam::restore_all();
		AB_MCP_Sync_Kinds::reset();
		foreach ( (array) glob( $this->dir . '/*' ) as $file ) {
			unlink( (string) $file );
		}
		rmdir( $this->dir );
	}

	/** An sfnt head (12 bytes) with one table record (16 bytes) and its 4 bytes. */
	private static function sfnt( string $version ): string {
		return $version . pack( 'n4', 1, 16, 0, 0 ) . 'head' . pack( 'N3', 0, 28, 4 ) . "\0\0\0\0";
	}

	/** The head of each format, as its specification begins it. */
	private static function heads(): array {
		return array(
			'woff2' => 'wOF2' . pack( 'N2', 0x00010000, 48 ) . str_repeat( "\0", 36 ),
			'woff'  => 'wOFF' . pack( 'N2', 0x00010000, 44 ) . str_repeat( "\0", 32 ),
			'otf'   => self::sfnt( 'OTTO' ),
			'ttf'   => self::sfnt( pack( 'N', 0x00010000 ) ),
		);
	}

	private function file( string $name, string $bytes ): string {
		$path = $this->dir . '/' . $name;
		file_put_contents( $path, $bytes );
		return $path;
	}

	/**
	 * T8-P1-2: a font file only by a name without a path that ends in one of
	 * the four endings the core allows for fonts (otf, ttf, woff, woff2); a
	 * name PHP runs in any part, a file of the server, another ending of the
	 * core (a collection .ttc, an SVG) or a path is locked with its own code.
	 * Sonst: code could come as a «font» into the uploads of the live site.
	 */
	public function testAFontFileIsAdmittedByItsNameOnlyWithOneOfTheFourEndingsAndNoPath(): void {
		foreach ( array( 'x.php', 'x.woff2.php', '.htaccess', 'x.svg', 'x.ttc', 'a/x.woff2', 'a\\x.woff2', 'x.php.woff2', 'web.config', '' ) as $name ) {
			self::assertSame( 'font:file_type', AB_MCP_Sync_File_Kind::admit( 'font', $name ), $name );
		}
		foreach ( array( 'x.otf', 'x.ttf', 'x.woff', 'x.woff2', 'Inter-Variable.WOFF2' ) as $name ) {
			self::assertNull( AB_MCP_Sync_File_Kind::admit( 'font', $name ), $name );
		}
		self::assertFalse( AB_MCP_Sync_File_Kind::runs( 'font', 'x.woff2' ), 'A font never runs: no accept.' );
	}

	/**
	 * T8-P1-3: with the path of the file (the stage of Pro), a font file only
	 * where the check of the core finds its type by its content and its first
	 * bytes are the signature of its ending: a head of each format passes; PHP
	 * with the name of a font, a WOFF head before PHP named .woff2 and a head
	 * of another format are locked (font:file_type); without the extension
	 * fileinfo the check of the core falls back on the name, so nothing passes
	 * (font:no_fileinfo).
	 * Sonst: a disguised file would come to the live site as a font.
	 */
	public function testAFontFileIsAdmittedByItsContentOnlyWithTheSignatureOfItsEnding(): void {
		foreach ( self::heads() as $ext => $bytes ) {
			self::assertNull( AB_MCP_Sync_File_Kind::admit( 'font', 'ab-it.' . $ext, $this->file( 'ab-it.' . $ext, $bytes ) ), $ext );
		}
		self::assertNull( AB_MCP_Sync_File_Kind::admit( 'font', 'ab-it-true.ttf', $this->file( 'ab-it-true.ttf', self::sfnt( 'true' ) ) ), 'true of Apple' );
		$locked = array(
			'php.woff2'     => "<?php echo 'Inter wOFF'; // font",
			'wofphp.woff2'  => "wOFF<?php echo 1;\n",
			'woff2.woff'    => self::heads()['woff2'],
			'otf.ttf'       => self::heads()['otf'],
			'ttf.otf'       => self::heads()['ttf'],
			'woff.woff2'    => self::heads()['woff'],
		);
		foreach ( $locked as $name => $bytes ) {
			self::assertSame( 'font:file_type', AB_MCP_Sync_File_Kind::admit( 'font', 'ab-it-' . $name, $this->file( 'ab-it-' . $name, $bytes ) ), $name );
		}
		\AB_MCP_Test_Seam::install( AB_MCP_Sync_File_Kind::class, 'naht_sync_file_kind', \AB_MCP_Sync_File_Kind_Calls::class, array( array( 'method' => 'fileinfo', 'kind' => 'return', 'value' => false ) ) );
		self::assertSame( 'font:no_fileinfo', AB_MCP_Sync_File_Kind::admit( 'font', 'ab-it.woff2', $this->file( 'ab-it.woff2', self::heads()['woff2'] ) ) );
		self::assertSame( 'font:file_type', AB_MCP_Sync_File_Kind::admit( 'font', 'x.php' ), 'The name is asked first.' );
	}

	/**
	 * T8-P1-8: over the seam of branch 8 the engine file registers with
	 * exactly its three parts of branch 7, as a Pro of branch 7 claims them,
	 * and the font files are the kind font beside it; a file that claims the
	 * font files as well is refused with its three.
	 * Sonst: whoever updates Free before Pro would lose the takeover of
	 * must-use, language and upload files.
	 */
	public function testTheEngineFileOfBranchSevenStillRegistersAndTheFontFilesAreAKindOfTheirOwn(): void {
		$files = array( 'part:language:files', 'part:mu_plugin:files', 'part:upload:files' );
		self::assertTrue( AB_MCP_Sync_Kinds::register( new FakeSyncKind( 'file', 2, array( 'part:mu_plugin:files', 'part:language:files', 'part:upload:files' ) ) ), 'The file of a Pro of branch 7.' );
		self::assertTrue( AB_MCP_Sync_Kinds::register( new FakeSyncKind( 'font', 2, array( 'part:font:files' ) ) ) );
		$font = AB_MCP_Sync_Kinds::part( 'font:files' );
		self::assertSame( array( 'z8', 'font', 'A20', null ), array( $font['status'], $font['kind'], $font['art'], $font['stage'] ) );
		AB_MCP_Sync_Kinds::reset();
		$answer = AB_MCP_Sync_Kinds::register( new FakeSyncKind( 'file', 2, array_merge( $files, array( 'part:font:files' ) ) ) );
		self::assertInstanceOf( WP_Error::class, $answer );
		self::assertSame( 'ab_mcp_sync_kind_responsibility', $answer->get_error_code() );
		self::assertSame( $files, $answer->get_error_data()['owned'] );
		// The posts of the font library: the kind post, without a stage, so
		// only a writer of their types writes them (none in Free).
		foreach ( array( 'wp_font_family', 'wp_font_face' ) as $type ) {
			$post = AB_MCP_Sync_Kinds::post_type( $type );
			self::assertSame( array( 'z8', 'post', 'A20', null ), array( $post['status'], $post['kind'], $post['art'], $post['stage'] ), $type );
		}
	}

	/**
	 * T8-P2-F1 (Z8b branch 8, P2; Naht der Steuerung 12.12., Option A). Prüft: Free allein
	 * sperrt die Datei eines Face (_wp_font_face_file, geschützt) für ein neues Face weiter
	 * (POST_RIGHT_META leer); nur eine Unterklasse, die den Schlüssel in ihrem Code nennt, gibt
	 * ihm das Recht am Post, und einen anderen geschützten Schlüssel nicht.
	 * Sonst: ein Free ohne Pro schriebe die Datei eines Face, die WordPress beim Löschen des
	 * Face mitlöscht, ohne die Prüfung des Schreibers der Schriften.
	 */
	public function testFreeAloneKeepsTheFileOfAFaceLockedAndOnlyASubclassNamesItsKeyInItsCode(): void {
		self::assertSame( array(), \AB_MCP_Sync_Post_Writer::POST_RIGHT_META );
		self::assertFalse( \AB_MCP_Sync_Post_Writer::new_meta_allowed( '_wp_font_face_file', 'wp_font_face' ), 'Free alone: protected, locked.' );
		self::assertTrue( FontFaceWriterOfTheCase::new_meta_allowed( '_wp_font_face_file', 'wp_font_face' ), 'The key a subclass names in its code.' );
		self::assertFalse( FontFaceWriterOfTheCase::new_meta_allowed( '_wp_font_face_other', 'wp_font_face' ), 'No other protected key.' );
		self::assertTrue( FontFaceWriterOfTheCase::new_meta_allowed( '_thumbnail_id', 'wp_font_face' ), 'The core keys as before.' );
	}
}
