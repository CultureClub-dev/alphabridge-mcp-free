<?php
/**
 * Z8b branch 4, the part of the stage of code that stays in this plugin
 * when the rest of it moves to AlphaBridge MCP Pro (part 8.2 of the move,
 * F8-5, F8-8): the shared downloader fetch_zip() (D2, V2) through the seam of
 * the stage, the host of a unit from the heads of its main files
 * (AB_MCP_Sync_Env), and how the export fits the files of a unit into a
 * package of code by the bytes of the packer of code (code_fit(), F43). Moved
 * from tests/SyncCodeStageTest.php, whose other cases move with the rest of
 * the stage.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Sync_Code_Stage;
use AB_MCP_Test_Seam;
use PHPUnit\Framework\TestCase;
use WP_Error;

require_once __DIR__ . '/sync-stubs.php';
require_once __DIR__ . '/sync-canon-stubs.php';
require_once __DIR__ . '/../includes/sync/class-sync-code-stage.php';
require_once __DIR__ . '/../includes/sync/class-sync-env.php';
require_once __DIR__ . '/../includes/sync/class-sync-export.php';
require_once __DIR__ . '/integration/support/class-test-seam.php';
require_once __DIR__ . '/CodePackerSpy.php';

final class SyncCodeStageFreeTest extends TestCase {

	/** @var string */
	private $dir = '';

	protected function setUp(): void {
		$this->dir = sys_get_temp_dir() . '/ab-code-' . bin2hex( random_bytes( 6 ) );
		mkdir( $this->dir . '/unit/inc', 0777, true );
		$this->dir = (string) realpath( $this->dir );
	}

	protected function tearDown(): void {
		AB_MCP_Test_Seam::restore_all();
		if ( class_exists( 'AB_MCP_Sync_Packers' ) ) {
			\AB_MCP_Sync_Packers::forget();
		}
		$it = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $this->dir, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $it as $file ) {
			( $file->isDir() && ! $file->isLink() ) ? rmdir( $file->getPathname() ) : unlink( $file->getPathname() );
		}
		rmdir( $this->dir );
	}

	private static function seam( object $calls ): object {
		return AB_MCP_Test_Seam::install( AB_MCP_Sync_Code_Stage::class, 'naht_sync_code_stage', $calls );
	}

	/* ------------------------------------------------- the downloader (D2) */

	public function testTheDownloaderRefusesWhatIsNotAWholeZipOfItsLimit(): void {
		$calls = new SyncCodeStageFreeCalls();
		self::seam( $calls );
		$to = $this->dir . '/package.zip';
		// Only https.
		self::assertSame( 'code:org_address', AB_MCP_Sync_Code_Stage::fetch_zip( 'http://downloads.wordpress.org/plugin/a.1.zip', $to, 100 )->get_error_code() );
		self::assertSame( array(), $calls->asked );
		// A ZIP within its limit; asked without redirect, the limit read plus one byte (V2).
		$calls->body = "PK\x03\x04" . str_repeat( 'z', 96 );
		self::assertTrue( AB_MCP_Sync_Code_Stage::fetch_zip( 'https://downloads.wordpress.org/plugin/a.1.zip', $to, 100 ) );
		self::assertSame( 0, $calls->asked[0][1]['redirection'] );
		self::assertSame( 101, $calls->asked[0][1]['limit_response_size'] );
		self::assertTrue( $calls->asked[0][1]['stream'] );
		self::assertSame( $to, $calls->asked[0][1]['filename'] );
		// One byte past the limit: refused, never used cut (V2: a body cut at the limit is no package).
		unlink( $to );
		$calls->body = "PK\x03\x04" . str_repeat( 'z', 97 );
		self::assertSame( 'code:org_too_large', AB_MCP_Sync_Code_Stage::fetch_zip( 'https://downloads.wordpress.org/plugin/a.1.zip', $to, 100 )->get_error_code() );
		// Empty, no ZIP, another status, an error of the transport (false, a timeout, a Throwable of Requests).
		foreach ( array( array( 200, '' ), array( 200, 'not a zip' ), array( 404, "PK\x03\x04" ), array( 301, "PK\x03\x04" ) ) as $case ) {
			@unlink( $to );
			$calls->status = $case[0];
			$calls->body   = $case[1];
			self::assertInstanceOf( WP_Error::class, AB_MCP_Sync_Code_Stage::fetch_zip( 'https://downloads.wordpress.org/plugin/a.1.zip', $to, 100 ), var_export( $case, true ) );
		}
		@unlink( $to );
		$calls->error = new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' );
		$got          = AB_MCP_Sync_Code_Stage::fetch_zip( 'https://downloads.wordpress.org/plugin/a.1.zip', $to, 100 );
		self::assertSame( 'code:org_fetch', $got->get_error_code() );
		self::assertStringContainsString( 'timed out', $got->get_error_message() );
		// T9.5-1 (BA9 9.5a): each of the three reasons the install tool passes on names a next step in Free, no package of code.
		self::assertSame( 'The package could not be fetched from wordpress.org (cURL error 28: Operation timed out). Try again later. If the connection is the reason, it works once this server reaches downloads.wordpress.org over https.', $got->get_error_message() );
		$calls->error = null;
		foreach ( array( 404 => array( "PK\x03\x04", 'wordpress.org answered 404 for the package in this version (it does not keep it, or it redirects). Use a version that wordpress.org keeps for this plugin or theme.' ), 200 => array( 'not a zip', 'The answer is no ZIP archive, so it is not used. Try again later; if it happens again, install or update the plugin or theme by hand in wp-admin.' ) ) as $status => list( $body, $said ) ) {
			@unlink( $to );
			$calls->status = $status;
			$calls->body   = $body;
			self::assertSame( $said, AB_MCP_Sync_Code_Stage::fetch_zip( 'https://downloads.wordpress.org/plugin/a.1.zip', $to, 100 )->get_error_message() );
		}
	}


	/* ------------------------------------------- the host of a unit (Z5, D1) */

	public function testTheHostOfAUnitIsAnotherOneWhereAnyMainFileNamesOne(): void {
		$dir = $this->dir . '/unit';
		file_put_contents( $dir . '/a.php', "<?php\n/**\n * Plugin Name: A\n * Update URI: https://wordpress.org/plugins/a/\n */\n" );
		file_put_contents( $dir . '/b.php', "<?php\n/**\n * Plugin Name: B\n * Update URI: https://Updates.Example.com/b?key=geheim\n */\n" );
		file_put_contents( $dir . '/c.php', "<?php\n/**\n * Plugin Name: C\n */\n" );
		file_put_contents( $dir . '/d.php', "<?php\n/**\n * Plugin Name: D\n * Update URI: w.org/plugin/d\n */\n" );
		file_put_contents( $dir . '/e.php', "<?php\n/**\n * Plugin Name: E\n * Update URI: ///\n */\n" );
		$hosts = \AB_MCP_Sync_Env::update_hosts( $dir, array( 'a.php', 'b.php', 'c.php', 'd.php', 'e.php' ) );
		self::assertSame( '', $hosts['c.php'] );
		self::assertSame( 'w.org', $hosts['d.php'], 'No host read: what stands before the first "/".' );
		self::assertSame( '///', $hosts['e.php'], 'An address of signs only names no host of wordpress.org, never none.' );
		self::assertStringNotContainsString( 'geheim', implode( ' ', $hosts ), 'No more than the host goes into a line (a key of a licence stays out).' );
		$of = new \ReflectionMethod( \AB_MCP_Sync_Env::class, 'update_host_of' );
		self::assertSame( '', $of->invoke( null, array( '', '' ) ) );
		self::assertSame( 'wordpress.org', $of->invoke( null, array( 'wordpress.org', '' ) ) );
		self::assertSame( 'updates.example.com', $of->invoke( null, array( 'wordpress.org', 'updates.example.com' ) ), 'Another host of any main file is the host of the unit.' );
		self::assertSame( 'updates.example.com', $of->invoke( null, array( 'updates.example.com', 'w.org' ) ) );
		// The host of a unit only from the heads of all its main files: one
		// not read is unknown (null: from_org() refuses), never none.
		$unit = new \ReflectionMethod( \AB_MCP_Sync_Env::class, 'unit_host' );
		self::assertNull( $unit->invoke( null, array(), array( 'a.php' ) ) );
		self::assertNull( $unit->invoke( null, array( 'uris' => array( 'a.php' => 'wordpress.org' ) ), array( 'a.php', 'c.php' ) ) );
		self::assertSame( 'wordpress.org', $unit->invoke( null, array( 'uris' => $hosts ), array( 'a.php', 'c.php' ) ) );
		self::assertSame( 'updates.example.com', $unit->invoke( null, array( 'uris' => $hosts ), array( 'a.php', 'b.php' ) ) );
	}


	/* ------------------------------------------ the lines of a package (F43) */

	public function testTheFilesOfAUnitFitAPackageByBytesAndByLinesAndTheRestIsLeft(): void {
		// F43, the decision of make_code(): a file goes into the package where
		// it fits beside what is there, by bytes and by lines; one larger than
		// a whole package is too large; the rest is left for the next package,
		// and the unit is complete in this one only without either; the bytes
		// of a package are MAX_BYTES of the packer of code the export is
		// given (part 8.2a of the move).
		self::assertTrue( class_exists( 'AB_MCP_Sync_Packers' ), 'The entrance for the purposes of a package is loaded with the export.' );
		self::assertTrue( \AB_MCP_Sync_Packers::register( 'code', CodePackerSpy::class ) );
		$fit  = new \ReflectionMethod( \AB_MCP_Sync_Export::class, 'code_fit' );
		$max  = CodePackerSpy::MAX_BYTES;
		$file = static fn( string $path, int $size ): array => array(
			'path'   => $path,
			'size'   => $size,
			'sha256' => str_repeat( 'a', 64 ),
		);
		$got  = $fit->invoke( null, CodePackerSpy::class, array( $file( 'a.php', 10 ), $file( 'gross.bin', $max + 1 ), $file( 'b.bin', $max - 5 ), $file( 'c.php', 5 ) ), 0, 0 );
		self::assertSame( array( 'a.php', 'c.php' ), array_column( $got['files'], 'path' ) );
		self::assertSame( array( 'b.bin' ), $got['left'], 'It does not fit beside a.php: the next package.' );
		self::assertSame( array( array( 'gross.bin', $max + 1 ) ), $got['too_large'] );
		self::assertFalse( $got['complete'] );
		self::assertSame( 15, $got['total'] );
		self::assertSame( 2, $got['lines'] );
		// By lines: one line short of a whole package, a file of two pieces is left.
		$two = $fit->invoke( null, CodePackerSpy::class, array( $file( 'd.bin', \AB_MCP_Sync_Media_Package::PIECE + 1 ) ), 0, \AB_MCP_Sync_Manifest::MAX_OBJECTS - 1 );
		self::assertSame( array( 'd.bin' ), $two['left'] );
		self::assertFalse( $two['complete'] );
		$all = $fit->invoke( null, CodePackerSpy::class, array( $file( 'a.php', 10 ), $file( 'c.php', 5 ) ), 0, 0 );
		self::assertSame( array(), $all['left'] );
		self::assertTrue( $all['complete'], 'Everything fits: complete.' );
	}
}

/**
 * The one call of the stage the downloader makes, for these tests: the
 * answer of wordpress.org they set (status, body or an error of the
 * transport), each call noted.
 */
final class SyncCodeStageFreeCalls {

	/** @var array[] Each call of get(): address and arguments. */
	public $asked = array();

	/** @var string */
	public $body = '';

	/** @var int */
	public $status = 200;

	/** @var WP_Error|null */
	public $error = null;

	/** As WordPress does with stream and limit_response_size: the body cut at the limit, into the file. */
	public function get( $url, array $args ) {
		$this->asked[] = array( $url, $args );
		if ( null !== $this->error ) {
			return $this->error;
		}
		file_put_contents( $args['filename'], substr( $this->body, 0, $args['limit_response_size'] ) );
		return array(
			'response' => array( 'code' => $this->status ),
			'body'     => '',
		);
	}
}
