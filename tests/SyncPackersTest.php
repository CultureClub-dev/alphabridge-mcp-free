<?php
/**
 * The entrance for the purposes of a package (AB_MCP_Sync_Packers, part 8.2a
 * of the move, V8-2 with plan revision 102): the export and the import ask
 * the packer registered for a purpose (code) and make or take no package of
 * that purpose without one (Z3 of the move); register() checks the
 * contract once, of() answers only what register() took and fires the
 * action ab_mcp_sync_packers once before its first answer (H1); every
 * answer of the packer goes through one check before the export or the
 * import uses it (H2); a takeover begun with a packer goes on only with one
 * (H3). The packers of these tests: tests/CodePackerSpy.php.
 *
 * Each test asks first whether the class of the entrance is loaded, so that
 * without it the test fails on that condition, never with an error of PHP
 * (K-a of the first check of the order of branch 8).
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Sync_Export;
use AB_MCP_Sync_File_Manifest;
use AB_MCP_Sync_Import;
use AB_MCP_Test_Seam;
use PHPUnit\Framework\TestCase;
use WP_Error;

require_once __DIR__ . '/site-info-stubs.php';
require_once __DIR__ . '/sync-stubs.php';
require_once __DIR__ . '/../includes/class-staging-gate.php';
require_once __DIR__ . '/../includes/sync/class-sync-import.php';
require_once __DIR__ . '/../includes/tools/class-tools-staging.php';
require_once __DIR__ . '/SyncTrustSites.php';
require_once __DIR__ . '/CodePackerSpy.php';
require_once __DIR__ . '/integration/support/class-test-seam.php';

final class SyncPackersTest extends TestCase {

	use SyncTrustSites;

	/** The package of SyncTrustSites::package() and the report it is for. */
	private const ID = 'abababababababababababababababab';

	private const REPORT = 'cccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccc';

	/** The class of the entrance. */
	private const ENTRANCE = 'AB_MCP_Sync_Packers';

	/** @var string */
	private $dir = '';

	/** @var object|null The seam of the manifest of files (shop()). */
	private $files = null;

	protected function setUp(): void {
		ab_test_reset();
		$GLOBALS['ab_test_actions']     = array();
		$GLOBALS['wpdb']                = new \AbTestSyncWpdb();
		$GLOBALS['ab_test_can']         = static fn(): bool => true;
		$GLOBALS['ab_test_http']        = array();
		$GLOBALS['ab_test_http_answer'] = null;
		add_filter( 'ab_mcp_outbound_addresses', static fn( $found, string $host ) => array( '93.184.216.34' ), 10, 2 );
		CodePackerSpy::reset();
		if ( class_exists( self::ENTRANCE ) ) {
			\AB_MCP_Sync_Packers::forget();
		}
		$this->dir = sys_get_temp_dir() . '/ab-packers-' . bin2hex( random_bytes( 6 ) );
		mkdir( $this->dir . '/themes/shop', 0777, true );
		$this->dir = (string) realpath( $this->dir );
	}

	protected function tearDown(): void {
		unset( $GLOBALS['ab_test_home'], $GLOBALS['wpdb'] );
		AB_MCP_Test_Seam::restore_all();
		\AB_MCP_Protected_Store::forget();
		if ( class_exists( self::ENTRANCE ) ) {
			\AB_MCP_Sync_Packers::forget();
		}
		$it = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $this->dir, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $it as $file ) {
			( $file->isDir() && ! $file->isLink() ) ? rmdir( $file->getPathname() ) : unlink( $file->getPathname() );
		}
		rmdir( $this->dir );
	}

	/** The condition of each test: the entrance is loaded with the export and the import (K-a). */
	private function entrance(): void {
		self::assertTrue( class_exists( self::ENTRANCE ), 'The entrance for the purposes of a package (AB_MCP_Sync_Packers) is loaded with the export and the import.' );
	}

	/**
	 * The theme shop of the staging site, read through the seam of the
	 * manifest of files: style.css (8 bytes), big.php (11 bytes).
	 *
	 * @return array The arguments of a package of code for it (for).
	 */
	private function shop( array $paths = array() ): array {
		file_put_contents( $this->dir . '/themes/shop/style.css', '/* s */ ' );
		file_put_contents( $this->dir . '/themes/shop/big.php', '<?php // 11' );
		$this->files = AB_MCP_Test_Seam::install(
			AB_MCP_Sync_File_Manifest::class,
			'naht_sync_file_manifest',
			\AB_MCP_Sync_File_Manifest_Calls::class,
			array(
				array(
					'method' => 'theme_root',
					'kind'   => 'return',
					'value'  => $this->dir . '/themes',
				),
			)
		);
		$one = array(
			'kind' => 'theme',
			'ref'  => 'shop',
		);
		return array(
			'report_hash' => self::REPORT,
			'refs'        => array( array() === $paths ? $one : $one + array( 'paths' => $paths ) ),
		);
	}

	/** A package of code of the theme shop on the staging site. */
	private static function make( array $for ) {
		return AB_MCP_Sync_Export::make( 'code', null, null, $for );
	}

	/** The calls of the packer of one operation, each its arguments. */
	private static function asked( string $operation ): array {
		return array_values( array_map( static fn( array $call ): array => $call[1], array_filter( CodePackerSpy::$calls, static fn( array $call ): bool => $operation === $call[0] ) ) );
	}

	/** A fetch address of a chunk as wp_site_export gives it. */
	private static function grant( int $chunk ): array {
		return array(
			'chunk'     => $chunk,
			'expires'   => time() + 300,
			'signature' => str_repeat( 'a', 64 ),
		);
	}

	/** A fetcher that notes each call and brings nothing. */
	private static function fetcher(): object {
		return new class() {
			/** @var int */
			public $asked = 0;

			public function get( $url, $args ) {
				++$this->asked;
				return new WP_Error( 'http_request_failed', 'Nothing here.' );
			}
		};
	}

	/**
	 * T8.2-1.
	 * Prüft: without a packer for code, wp_site_export with purpose=code
	 * refuses at its first call with the code of no packer, whose text names
	 * the packer missing for packages of code; nothing is in the store, the
	 * unit is not read. The refusal of no packer comes before any argument
	 * is read: a call that names no report and no unit gets it as well.
	 * Sonst: Free alone would make a package of code it cannot make, or end
	 * with an error of PHP, or refuse with a sentence of another frame (Z3,
	 * G11 (f)).
	 */
	public function testWithoutAPackerAPackageOfCodeIsRefusedAtItsFirstCallAndNothingIsStored(): void {
		$this->entrance();
		$this->paired();
		$this->on( 'staging' );
		$for     = $this->shop();
		$queries = count( $GLOBALS['wpdb']->queries );
		$got     = self::make( $for );
		self::assertInstanceOf( WP_Error::class, $got );
		self::assertSame( 'ab_mcp_sync_packer_none', $got->get_error_code() );
		self::assertStringContainsString( 'packages of code', $got->get_error_message(), 'The refusal names the packer missing for the purpose.' );
		self::assertSame( $queries, count( $GLOBALS['wpdb']->queries ), 'Nothing stored: the store is not asked.' );
		self::assertSame( array(), $this->files->calls, 'The unit is not read.' );
		$bare = self::make( array() );
		self::assertSame( 'ab_mcp_sync_packer_none', $bare instanceof WP_Error ? $bare->get_error_code() : $bare, 'The refusal of no packer comes before the arguments are read (a call without report_hash and refs).' );
	}

	/**
	 * T8.2-2.
	 * Prüft: without a packer for code, the first call of a takeover with
	 * purpose=code refuses with the code of no packer, with a chunk handed
	 * over as with fetch addresses: no group begun, no chunk fetched.
	 * Sonst: the production site would begin a group of a package it cannot
	 * read, or fetch chunks for it (Z3).
	 */
	public function testWithoutAPackerTheFirstCallOfATakeoverOfCodeIsRefusedAndNothingIsBegunOrFetched(): void {
		$this->entrance();
		$this->paired();
		$this->anchored();
		$signed = $this->signed( array( 'purpose' => 'code' ) );
		foreach ( array( array(), array( 'fetch' => array( self::grant( 0 ) ) ) ) as $way ) {
			$this->on( 'live' );
			$fetcher = self::fetcher();
			$queries = count( $GLOBALS['wpdb']->queries );
			$got     = AB_MCP_Sync_Import::call(
				array(
					'package_id'  => self::ID,
					'manifest'    => $signed,
					'purpose'     => 'code',
					'report_hash' => self::REPORT,
				) + ( array() === $way ? array(
					'chunk' => 0,
					'data'  => base64_encode( 'chunk' ),
				) : $way ),
				$fetcher
			);
			self::assertInstanceOf( WP_Error::class, $got );
			self::assertSame( 'ab_mcp_sync_packer_none', $got->get_error_code() );
			self::assertSame( 0, $fetcher->asked, 'No chunk fetched.' );
			self::assertSame( $queries, count( $GLOBALS['wpdb']->queries ), 'No group begun: the store is not asked.' );
		}
	}

	/**
	 * T8.2-3 (without the store: the unit suite has none; the lines, the
	 * check and the index of a package: SyncPackersStoreTest).
	 * Prüft: with a packer of code registered, the export asks it whether the
	 * unit and the paths are names it takes, each with its arguments, before
	 * anything is read or stored, and fits the files by its MAX_BYTES (a file
	 * larger than it is too large, one that does not fit beside the others
	 * is left).
	 * Sonst: the export would still go by a class of its own, not by the
	 * packer the purpose has (V8-2, F8-6).
	 */
	public function testThePackerOfCodeIsAskedForTheUnitThePathsAndTheBytes(): void {
		$this->entrance();
		self::assertTrue( \AB_MCP_Sync_Packers::register( 'code', CodePackerSmall::class ) );
		$this->paired();
		$this->on( 'staging' );
		self::make( $this->shop( array( 'style.css', 'big.php' ) ) );
		self::assertSame( array( array( 'theme', 'shop' ) ), self::asked( 'unit_ok' ) );
		self::assertSame( array( array( 'style.css' ), array( 'big.php' ) ), self::asked( 'path_ok' ) );
		$fit  = new \ReflectionMethod( AB_MCP_Sync_Export::class, 'code_fit' );
		$file = static fn( string $path, int $size ): array => array(
			'path'   => $path,
			'size'   => $size,
			'sha256' => str_repeat( 'a', 64 ),
		);
		$got  = $fit->invoke( null, CodePackerSmall::class, array( $file( 'style.css', 8 ), $file( 'big.php', 11 ), $file( 'c.php', 3 ) ), 0, 0 );
		self::assertSame( array( 'style.css' ), array_column( $got['files'], 'path' ) );
		self::assertSame( array( array( 'big.php', 11 ) ), $got['too_large'], 'Larger than MAX_BYTES of the packer (10).' );
		self::assertSame( array( 'c.php' ), $got['left'], 'It does not fit beside style.css within 10 bytes.' );
	}

	/**
	 * T8.2-4.
	 * Prüft: a registration with a class that lacks a term of the contract
	 * (taken(), unpacked() of the class, path_ok() public, MAX_BYTES a whole
	 * number of at least 1), with no loaded class or for a purpose this
	 * version does not know is refused with a text that names what is
	 * missing, and nothing is registered; a second registration of the same
	 * purpose is refused, and the first stays.
	 * Sonst: a packer would be registered that the export or the import
	 * cannot call, or a second one would take the place of the first (G11
	 * (a), (f)).
	 */
	public function testARegistrationWithoutATermOfTheContractOrASecondOneOfThePurposeIsRefusedAndTheFirstStays(): void {
		$this->entrance();
		$cases = array(
			CodePackerWithoutTaken::class       => 'taken()',
			CodePackerUnpackedOfAnObject::class => 'unpacked()',
			CodePackerPrivatePath::class        => 'path_ok()',
			CodePackerWithoutBytes::class       => 'MAX_BYTES',
			CodePackerNoBytes::class            => 'MAX_BYTES',
			CodePackerTextBytes::class          => 'MAX_BYTES',
		);
		foreach ( $cases as $class => $term ) {
			$got = \AB_MCP_Sync_Packers::register( 'code', $class );
			self::assertInstanceOf( WP_Error::class, $got, $class );
			self::assertSame( 'ab_mcp_sync_packer_contract', $got->get_error_code(), $class );
			self::assertStringContainsString( $term, $got->get_error_message(), $class );
			self::assertNull( \AB_MCP_Sync_Packers::of( 'code' ), $class );
		}
		self::assertSame( 'ab_mcp_sync_packer_class', \AB_MCP_Sync_Packers::register( 'code', __NAMESPACE__ . '\NoSuchPacker' )->get_error_code() );
		self::assertSame( 'ab_mcp_sync_packer_purpose', \AB_MCP_Sync_Packers::register( 'media', CodePackerSpy::class )->get_error_code() );
		self::assertNull( \AB_MCP_Sync_Packers::of( 'media' ) );
		self::assertTrue( \AB_MCP_Sync_Packers::register( 'code', CodePackerSpy::class ) );
		$second = \AB_MCP_Sync_Packers::register( 'code', CodePackerSmall::class );
		self::assertInstanceOf( WP_Error::class, $second );
		self::assertSame( 'ab_mcp_sync_packer_duplicate', $second->get_error_code() );
		self::assertStringContainsString( 'registered already', $second->get_error_message() );
		self::assertSame( CodePackerSpy::class, \AB_MCP_Sync_Packers::of( 'code' ), 'The first stays.' );
	}

	/**
	 * T8.2-8.
	 * Prüft: in a process without the engine (the action of the writers never
	 * fires there), a callback at the action ab_mcp_sync_packers registers a
	 * packer, and wp_site_export and wp_site_import_chunk with purpose=code
	 * ask it, without the refusal of no packer; the action fires once in the
	 * process. Without the callback both refuse with no packer at their first
	 * call. In one request of() fires the action once, before its first
	 * answer; forget() (a test) lets the next of() fire it again.
	 * Sonst: a packer registered at the action of the writers would never be
	 * asked by the tools, which load the export and the import directly
	 * (H1).
	 */
	public function testAPackerRegisteredAtTheActionOfTheEntranceIsAskedByTheToolsWithoutTheEngine(): void {
		$this->entrance();
		$runs = array();
		foreach ( array( 'with', 'without' ) as $arg ) {
			$output = array();
			$status = 0;
			exec( escapeshellarg( PHP_BINARY ) . ' -d memory_limit=-1 ' . escapeshellarg( __DIR__ . '/fixtures/packers-without-engine.php' ) . ' ' . $arg . ' 2>&1', $output, $status );
			self::assertSame( 0, $status, 'The process ends without an error of PHP: ' . implode( "\n", array_slice( $output, -5 ) ) );
			$runs[ $arg ] = json_decode( (string) end( $output ), true );
			self::assertIsArray( $runs[ $arg ] );
			self::assertFalse( $runs[ $arg ]['engine_before'], 'Without the engine.' );
			self::assertFalse( $runs[ $arg ]['engine_after'], 'Without the engine.' );
			self::assertSame( 1, $runs[ $arg ]['fired'], 'The action fired once in the process.' );
		}
		self::assertNotSame( 'ab_mcp_sync_packer_none', $runs['with']['export'] );
		self::assertNotSame( 'ab_mcp_sync_packer_none', $runs['with']['import'], 'The import goes past the packer it was given (the unit suite has no store to go on with).' );
		self::assertSame( array( 'unit_ok' ), $runs['with']['asked'], 'The export asked the packer.' );
		self::assertSame( 'ab_mcp_sync_packer_none', $runs['without']['export'] );
		self::assertSame( 'ab_mcp_sync_packer_none', $runs['without']['import'] );
		self::assertSame( array(), $runs['without']['asked'] );
		// In this process: once a request, before the first answer.
		$fired = static fn(): int => count( array_filter( $GLOBALS['ab_test_actions'], static fn( array $one ): bool => 'ab_mcp_sync_packers' === $one[0] ) );
		add_action( 'ab_mcp_sync_packers', static fn() => \AB_MCP_Sync_Packers::register( 'code', CodePackerSpy::class ) );
		self::assertSame( 0, $fired() );
		self::assertSame( CodePackerSpy::class, \AB_MCP_Sync_Packers::of( 'code' ) );
		self::assertSame( CodePackerSpy::class, \AB_MCP_Sync_Packers::of( 'code' ) );
		self::assertSame( 1, $fired(), 'Two answers, one action.' );
		\AB_MCP_Sync_Packers::forget();
		self::assertSame( CodePackerSpy::class, \AB_MCP_Sync_Packers::of( 'code' ) );
		self::assertSame( 2, $fired(), 'After forget() the action fires again.' );
	}

	/**
	 * T8.2-9 (without the store; lines_of(), unpacked() and taken() through
	 * the export and the import with a group in the store:
	 * SyncPackersStoreTest).
	 * Prüft: an answer of unit_ok() or path_ok() that is no bool (a text, a
	 * number, null, a WP_Error) ends the call of the export with the code of
	 * the one check (ab_mcp_sync_packer_answer, naming the operation), never
	 * with an error of PHP, and nothing is stored (the store is not asked);
	 * MAX_BYTES 0 is refused at the registration. The one check, asked
	 * directly: lines_of() neither true nor a WP_Error, unpacked() no empty
	 * list, taken() without files, with a key more, with another gid or
	 * another manifest than the one checked, or no array is refused; a
	 * WP_Error of the packer goes on unchanged where the contract has one;
	 * an answer within the contract arrives; a class that is not the
	 * registered packer is not asked.
	 * Sonst: an answer outside the contract would reach the export or the
	 * import (an error of PHP, or false given on as the answer of the tool),
	 * or a wrong index would be read as the package (H2, G11 (b)).
	 */
	public function testEachAnswerOfThePackerOutsideItsContractIsRefusedAtTheOneCheck(): void {
		$this->entrance();
		$refusal = new WP_Error( 'spy_refusal', 'The packer refuses.' );
		$no      = \AB_MCP_Sync_Packers::register( 'code', CodePackerNoBytes::class );
		self::assertSame( 'ab_mcp_sync_packer_contract', $no->get_error_code(), 'MAX_BYTES 0: refused by the contract, not by an answer.' );
		self::assertTrue( \AB_MCP_Sync_Packers::register( 'code', CodePackerSpy::class ) );
		$this->paired();
		$this->on( 'staging' );
		$for = $this->shop( array( 'style.css' ) );
		foreach ( array( 'unit_ok', 'path_ok' ) as $operation ) {
			foreach ( array( 'yes', 1, null, $refusal ) as $one ) {
				CodePackerSpy::$answers = array( $operation => $one );
				$queries                = count( $GLOBALS['wpdb']->queries );
				$got                    = self::make( $for );
				self::assertInstanceOf( WP_Error::class, $got, $operation );
				self::assertSame( 'ab_mcp_sync_packer_answer', $got->get_error_code(), $operation . ' ' . var_export( $one, true ) );
				self::assertStringContainsString( $operation, $got->get_error_message() );
				self::assertSame( $queries, count( $GLOBALS['wpdb']->queries ), 'Nothing stored: ' . $operation );
				self::assertSame( array(), $this->files->calls, 'The unit is not read: ' . $operation );
			}
		}
		$answer = static fn( string $operation, array $args ) => \AB_MCP_Sync_Packers::answer( 'code', CodePackerSpy::class, $operation, $args );
		$code   = static fn( $got ): string => is_wp_error( $got ) ? $got->get_error_code() : 'none';
		$put    = static fn( string $line ) => true;
		$lines  = array( '/u', 'folder', 'theme', 'shop', array( 'path' => 'a.php', 'size' => 1 ), $put );
		$gid    = str_repeat( 'e', 32 );
		$taken  = array( $gid, array( 'package_id' => self::ID ), array() );
		$wrong  = array(
			'lines_of false'          => array( 'lines_of', false, $lines ),
			'lines_of 1'              => array( 'lines_of', 1, $lines ),
			'lines_of null'           => array( 'lines_of', null, $lines ),
			'unpacked a line'         => array( 'unpacked', array( 1 ), array( array() ) ),
			'unpacked true'           => array( 'unpacked', true, array( array() ) ),
			'taken without files'     => array( 'taken', static fn( $g, $m ) => array( 'gid' => $g, 'manifest' => $m ), $taken ),
			'taken a key more'        => array( 'taken', static fn( $g, $m ) => array( 'gid' => $g, 'manifest' => $m, 'files' => array(), 'more' => 1 ), $taken ),
			'taken another gid'       => array( 'taken', static fn( $g, $m ) => array( 'gid' => strrev( 'x' . $g ), 'manifest' => $m, 'files' => array() ), $taken ),
			'taken another manifest'  => array( 'taken', static fn( $g, $m ) => array( 'gid' => $g, 'manifest' => array(), 'files' => array() ), $taken ),
			'taken files no list'     => array( 'taken', static fn( $g, $m ) => array( 'gid' => $g, 'manifest' => $m, 'files' => 'all' ), $taken ),
			'taken a text'            => array( 'taken', 'taken', $taken ),
		);
		foreach ( $wrong as $name => list( $operation, $one, $args ) ) {
			CodePackerSpy::$answers = array( $operation => $one );
			$got                    = $answer( $operation, $args );
			self::assertSame( 'ab_mcp_sync_packer_answer', $code( $got ), $name );
			self::assertStringContainsString( $operation, $got->get_error_message(), $name );
		}
		foreach ( array( 'lines_of' => $lines, 'unpacked' => array( array() ), 'taken' => $taken ) as $operation => $args ) {
			CodePackerSpy::$answers = array( $operation => $refusal );
			self::assertSame( $refusal, $answer( $operation, $args ), 'A WP_Error of the packer goes on unchanged: ' . $operation );
		}
		CodePackerSpy::$answers = array();
		self::assertTrue( $answer( 'lines_of', $lines ) );
		self::assertSame( array(), $answer( 'unpacked', array( array() ) ) );
		self::assertSame( array( 'gid' => $gid, 'manifest' => $taken[1], 'files' => array() ), $answer( 'taken', $taken ) );
		self::assertSame( CodePackerSpy::MAX_BYTES, $answer( 'MAX_BYTES', array() ) );
		self::assertSame( 'ab_mcp_sync_packer_answer', $code( $answer( 'pieces', array() ) ), 'No operation outside the contract.' );
		CodePackerSpy::reset();
		self::assertSame( 'ab_mcp_sync_packer_none', $code( \AB_MCP_Sync_Packers::answer( 'code', CodePackerSmall::class, 'unit_ok', array( 'theme', 'shop' ) ) ), 'Not the registered packer.' );
		self::assertSame( array(), CodePackerSpy::$calls, 'It is not asked.' );
	}
}
