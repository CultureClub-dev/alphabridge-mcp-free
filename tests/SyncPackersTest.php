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

	/** The groups of an area of the protected store. */
	private static function stored( string $area ): array {
		$groups = \AB_MCP_Protected_Store::groups( $area );
		self::assertIsArray( $groups );
		return $groups;
	}

	/** Every file of the protected store by its path, as its SHA-256: the store byte for byte. */
	private static function store(): array {
		$root = \AB_MCP_Protected_Store::root();
		self::assertIsString( $root );
		$out = array();
		$it  = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root, \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $file ) {
			if ( $file->isFile() ) {
				$out[ substr( $file->getPathname(), strlen( $root ) ) ] = hash_file( 'sha256', $file->getPathname() );
			}
		}
		ksort( $out );
		return $out;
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

	/** The first call of the takeover of a package of code of one chunk (chunk), on the production site. */
	private function first( array $signed, array $way = array() ) {
		$this->on( 'live' );
		return AB_MCP_Sync_Import::call(
			array(
				'package_id'  => self::ID,
				'manifest'    => $signed,
				'purpose'     => 'code',
				'report_hash' => self::REPORT,
			) + ( array() === $way ? array(
				'chunk' => 0,
				'data'  => base64_encode( 'chunk' ),
			) : $way ),
			self::fetcher()
		);
	}

	/** The package of code of one chunk taken over whole with the spy, its group in the store; the arguments of unpacked(). */
	private function taken_over(): array {
		$this->paired();
		$this->anchored();
		$state = $this->first( $this->signed( array( 'purpose' => 'code' ) ) );
		self::assertIsArray( $state, is_wp_error( $state ) ? $state->get_error_message() : '' );
		self::assertTrue( $state['complete'] );
		self::assertCount( 1, self::asked( 'unpacked' ) );
		return self::asked( 'unpacked' )[0][0];
	}

	/**
	 * T8.2-1.
	 * Prüft: without a packer for code, wp_site_export with purpose=code
	 * refuses at its first call with the code of no packer, whose text names
	 * the packer missing for packages of code; nothing is in the store, the
	 * unit is not read.
	 * Sonst: Free alone would make a package of code it cannot make, or end
	 * with an error of PHP, or refuse with a sentence of another frame (Z3,
	 * G11 (f)).
	 */
	public function testWithoutAPackerAPackageOfCodeIsRefusedAtItsFirstCallAndNothingIsStored(): void {
		$this->entrance();
		$this->paired();
		$this->on( 'staging' );
		$got = self::make( $this->shop() );
		self::assertInstanceOf( WP_Error::class, $got );
		self::assertSame( 'ab_mcp_sync_packer_none', $got->get_error_code() );
		self::assertStringContainsString( 'packages of code', $got->get_error_message(), 'The refusal names the packer missing for the purpose.' );
		self::assertSame( array(), self::stored( 'out' ), 'Nothing in the store.' );
		self::assertSame( array(), $this->files->calls, 'The unit is not read.' );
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
			self::assertSame( array(), self::stored( 'in' ), 'No group begun.' );
		}
	}

	/**
	 * T8.2-3.
	 * Prüft: with a packer of code registered, the export asks it whether the
	 * unit and the paths are names it takes, for the bytes of a package (a
	 * file larger than its MAX_BYTES is too large) and for the lines of each
	 * file, each with its arguments, and its line is in the package; the
	 * import asks it for the check of the package (unpacked()) and for its
	 * index (taken()), and its answers arrive.
	 * Sonst: the export or the import would still go by a class of their
	 * own, not by the packer the purpose has (V8-2, F8-6).
	 */
	public function testThePackerOfCodeIsAskedForTheUnitThePathsTheBytesAndTheLinesAndItsAnswersArrive(): void {
		$this->entrance();
		self::assertTrue( \AB_MCP_Sync_Packers::register( 'code', CodePackerSmall::class ) );
		$this->paired();
		$this->anchored();
		$this->on( 'staging' );
		$made = self::make( $this->shop( array( 'style.css', 'big.php' ) ) );
		self::assertIsArray( $made, is_wp_error( $made ) ? $made->get_error_message() : '' );
		self::assertSame( array( array( 'theme', 'shop' ) ), self::asked( 'unit_ok' ) );
		self::assertSame( array( array( 'style.css' ), array( 'big.php' ) ), self::asked( 'path_ok' ) );
		$lines = self::asked( 'lines_of' );
		self::assertCount( 1, $lines, 'Only the file within the bytes of the packer.' );
		self::assertSame( array( 'theme', 'shop' ), array( $lines[0][2], $lines[0][3] ) );
		self::assertSame( 'style.css', $lines[0][4]['path'] );
		self::assertSame( 1, $made['objects'], 'The line of the packer is in the package.' );
		self::assertSame(
			array(
				array(
					'kind'  => 'theme',
					'ref'   => 'shop',
					'path'  => 'big.php',
					'bytes' => 11,
				),
			),
			$made['code']['too_large'],
			'Larger than MAX_BYTES of the packer (10).'
		);
		// The import.
		CodePackerSpy::reset();
		$held  = $this->taken_over();
		$taken = AB_MCP_Sync_Import::taken( self::ID, 'code' );
		self::assertIsArray( $taken, is_wp_error( $taken ) ? $taken->get_error_message() : '' );
		$asked = self::asked( 'taken' );
		self::assertCount( 1, $asked );
		self::assertSame( $held['gid'], $asked[0][0] );
		self::assertSame( self::ID, $asked[0][1]['package_id'] );
		self::assertSame( array( 'gid', 'manifest', 'files' ), array_keys( $taken ) );
		self::assertSame( $asked[0][1], $taken['manifest'], 'The answer of the packer arrives.' );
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
		self::assertSame( 'ok', $runs['with']['import'] );
		self::assertSame( array( 'unit_ok', 'unpacked' ), $runs['with']['asked'], 'The tools asked the packer.' );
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
	 * T8.2-9.
	 * Prüft: each answer of the packer outside its contract ends the call of
	 * the export or the import with the code of the one check
	 * (ab_mcp_sync_packer_answer, naming the operation), never with an error
	 * of PHP, and nothing is in the store: unit_ok() and path_ok() no bool,
	 * lines_of() neither true nor a WP_Error, unpacked() no empty list,
	 * taken() without files, with another gid, with another manifest than the
	 * one checked (the group taken over whole with its mark stays byte for
	 * byte); MAX_BYTES 0 is refused at the registration. A WP_Error of the
	 * packer goes on unchanged; an answer within the contract arrives.
	 * Sonst: an answer outside the contract would reach the export or the
	 * import (an error of PHP, or false given on as the answer of the tool),
	 * or a wrong index would be read as the package (H2, N1, G11 (b)).
	 */
	public function testEachAnswerOfThePackerOutsideItsContractIsRefusedAtTheOneCheckAndNothingIsStored(): void {
		$this->entrance();
		$refusal = new WP_Error( 'spy_refusal', 'The packer refuses.' );
		$no      = \AB_MCP_Sync_Packers::register( 'code', CodePackerNoBytes::class );
		self::assertSame( 'ab_mcp_sync_packer_contract', $no->get_error_code(), 'MAX_BYTES 0: refused by the contract, not by an answer.' );
		self::assertTrue( \AB_MCP_Sync_Packers::register( 'code', CodePackerSpy::class ) );
		$this->paired();
		$this->anchored();
		$this->on( 'staging' );
		$for = $this->shop( array( 'style.css' ) );
		foreach ( array(
			'unit_ok'  => 'yes',
			'path_ok'  => 1,
			'lines_of' => false,
		) as $operation => $answer ) {
			foreach ( array( $answer, null, $refusal ) as $one ) {
				if ( 'lines_of' === $operation && $one === $refusal ) {
					continue;
				}
				CodePackerSpy::$answers = array( $operation => $one );
				$got                    = self::make( $for );
				self::assertInstanceOf( WP_Error::class, $got, $operation );
				self::assertSame( 'ab_mcp_sync_packer_answer', $got->get_error_code(), $operation . ' ' . var_export( $one, true ) );
				self::assertStringContainsString( $operation, $got->get_error_message() );
				self::assertSame( array(), self::stored( 'out' ), 'Nothing in the store: ' . $operation );
			}
		}
		CodePackerSpy::$answers = array( 'lines_of' => $refusal );
		self::assertSame( $refusal, self::make( $for ), 'A WP_Error of the packer goes on unchanged.' );
		self::assertSame( array(), self::stored( 'out' ) );
		CodePackerSpy::$answers = array();
		self::assertIsArray( self::make( $for ), 'Within the contract the package is made.' );
		// The import: unpacked().
		foreach ( array( array( 1 ), true, $refusal ) as $one ) {
			CodePackerSpy::reset();
			CodePackerSpy::$answers = array( 'unpacked' => $one );
			$this->on( 'staging' );
			$got = $this->first( $this->signed( array( 'purpose' => 'code' ) ) );
			if ( $one === $refusal ) {
				self::assertSame( $refusal, $got, 'A WP_Error of the packer goes on unchanged.' );
			} else {
				self::assertInstanceOf( WP_Error::class, $got );
				self::assertSame( 'ab_mcp_sync_packer_answer', $got->get_error_code() );
				self::assertStringContainsString( 'unpacked', $got->get_error_message() );
			}
			self::assertSame( array(), self::stored( 'in' ), 'What arrived of it is removed.' );
		}
		// The import: taken(), the group whole with its mark in the store (N1).
		CodePackerSpy::reset();
		$held  = $this->taken_over();
		$files = \AB_MCP_Protected_Store::files( 'in', $held['gid'] );
		self::assertIsArray( $files );
		self::assertArrayHasKey( AB_MCP_Sync_Import::COMPLETE, $files, 'Taken over whole, with its mark.' );
		$before = self::store();
		$wrong  = array(
			'without files'        => static fn( $gid, $manifest ) => array(
				'gid'      => $gid,
				'manifest' => $manifest,
			),
			'another gid'          => static fn( $gid, $manifest ) => array(
				'gid'      => strrev( $gid ),
				'manifest' => $manifest,
				'files'    => array(),
			),
			'another manifest'     => static fn( $gid, $manifest ) => array(
				'gid'      => $gid,
				'manifest' => array(),
				'files'    => array(),
			),
			'files no list'        => static fn( $gid, $manifest ) => array(
				'gid'      => $gid,
				'manifest' => $manifest,
				'files'    => 'all',
			),
			'a key more'           => static fn( $gid, $manifest ) => array(
				'gid'      => $gid,
				'manifest' => $manifest,
				'files'    => array(),
				'more'     => 1,
			),
			'a text'               => 'taken',
			'nothing'              => null,
		);
		foreach ( $wrong as $name => $one ) {
			CodePackerSpy::$answers = array( 'taken' => $one );
			$got                    = AB_MCP_Sync_Import::taken( self::ID, 'code' );
			self::assertInstanceOf( WP_Error::class, $got, $name );
			self::assertSame( 'ab_mcp_sync_packer_answer', $got->get_error_code(), $name );
			self::assertStringContainsString( 'taken', $got->get_error_message(), $name );
			self::assertSame( $before, self::store(), 'The group stays byte for byte: ' . $name );
		}
		CodePackerSpy::$answers = array( 'taken' => $refusal );
		self::assertSame( $refusal, AB_MCP_Sync_Import::taken( self::ID, 'code' ), 'A WP_Error of the packer goes on unchanged.' );
		CodePackerSpy::$answers = array();
		self::assertIsArray( AB_MCP_Sync_Import::taken( self::ID, 'code' ), 'Within the contract the index arrives.' );
		self::assertSame( $before, self::store() );
	}

	/**
	 * T8.2-10.
	 * Prüft: a takeover with purpose=code begun with a packer (the manifest
	 * taken, one chunk of two handed over) and gone on after the packer is
	 * gone, without manifest, with the next chunk or a fetch address, is
	 * refused at that call with the code of no packer: no chunk fetched,
	 * nothing written, the store byte for byte as before.
	 * Sonst: the import would hand over or fetch the rest of a package of
	 * code no packer can read (H3).
	 */
	public function testATakeoverOfCodeBegunWithAPackerAndGoneOnWithoutOneIsRefusedBeforeAChunkIsFetchedOrWritten(): void {
		$this->entrance();
		self::assertTrue( \AB_MCP_Sync_Packers::register( 'code', CodePackerSpy::class ) );
		$this->paired();
		$this->anchored();
		$signed = $this->signed(
			array(
				'purpose' => 'code',
				'chunks'  => array(
					array(
						'bytes'  => 1,
						'sha256' => hash( 'sha256', 'a' ),
					),
					array(
						'bytes'  => 1,
						'sha256' => hash( 'sha256', 'b' ),
					),
				),
				'bytes'   => 2,
				'sha256'  => hash( 'sha256', 'ab' ),
			)
		);
		$begun = $this->first(
			$signed,
			array(
				'chunk' => 0,
				'data'  => base64_encode( 'a' ),
			)
		);
		self::assertIsArray( $begun, is_wp_error( $begun ) ? $begun->get_error_message() : '' );
		self::assertFalse( $begun['complete'] );
		$before = self::store();
		\AB_MCP_Sync_Packers::forget();
		foreach ( array(
			array(
				'chunk' => 1,
				'data'  => base64_encode( 'b' ),
			),
			array( 'fetch' => array( self::grant( 1 ) ) ),
		) as $way ) {
			$fetcher = self::fetcher();
			$got     = AB_MCP_Sync_Import::call( array( 'package_id' => self::ID ) + $way, $fetcher );
			self::assertInstanceOf( WP_Error::class, $got );
			self::assertSame( 'ab_mcp_sync_packer_none', $got->get_error_code() );
			self::assertSame( 0, $fetcher->asked, 'No chunk fetched.' );
			self::assertSame( $before, self::store(), 'Nothing written: the store byte for byte.' );
		}
		self::assertSame( array(), self::asked( 'unpacked' ) );
	}
}
