<?php
/**
 * The entrance for the purposes of a package with the protected store
 * (AB_MCP_Sync_Packers, part 8.2a of the move): the cases of
 * tests/SyncPackersTest.php that need a store, which the unit suite has
 * not (its stand-in of the database stores no id). Site A, this process,
 * with its store beside the site; site B signs the manifests
 * (AB_MCP_IT_Sync_Steps). The packer is the spy of tests/CodePackerSpy.php,
 * registered in this process; it notes each call with its arguments.
 *
 * - T8.2-3: the export asks the packer for the lines of a file through
 *   write_code(), and its line is the line of the package in the store; the
 *   import asks it for the index of a package once every chunk is there
 *   (unpacked()) and when the package is read (taken()), and its answers
 *   arrive.
 * - T8.2-9 with N1: an answer of taken() outside the contract is refused at
 *   the one check, and the group of the package with its mark of complete
 *   stays byte for byte; an answer of unpacked() outside it is refused, and
 *   the group goes as a package that does not unpack went before the move.
 * - T8.2-10 (H3): a takeover of code begun with a packer and gone on
 *   without one is refused at that call: nothing fetched, nothing written.
 * - F-1: a file the packer answers true for without its lines ends the
 *   export with the refusal naming lines_of; no group of it stays.
 *
 * Every comparison of the store reads each file by its SHA-256, every
 * comparison of the site each row of each table of site A; a file or a
 * table that cannot be read fails the case, never counts as the same (PB-K2
 * of branch 8). Each case asks its condition first: the class of the
 * entrance loaded, the protected store of site A there.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Sites;
use AB_MCP_IT_Sync_Steps;
use AB_MCP_Protected_Store;
use AB_MCP_Staging;
use AB_MCP_Sync_Anchor;
use AB_MCP_Sync_Export;
use AB_MCP_Sync_Import;
use AB_MCP_Sync_Packers;
use AB_MCP_Sync_Schema;
use AB_MCP_Tools_Staging;
use AlphaBridge\Tests\CodePackerSpy;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use WP_Error;

require_once AB_MCP_DIR . 'includes/sync/class-sync-import.php';
require_once AB_MCP_DIR . 'includes/tools/class-tools-staging.php';
require_once dirname( __DIR__ ) . '/CodePackerSpy.php';

final class SyncPackersStoreTest extends TestCase {

	/** The report the packages of code are for. */
	private const REPORT = 'c0dec0dec0dec0dec0dec0dec0dec0dec0dec0dec0dec0dec0dec0dec0dec0de';

	/** The test plugin of the packages (fixtures/code/katalog.php). */
	private const UNIT = 'ab-it-daten';

	/** @var string|null DOCUMENT_ROOT before the case. */
	private $docroot_before;

	protected function setUp(): void {
		AB_MCP_IT_Sites::reset( 'a' );
		AB_MCP_IT_Sites::reset( 'b' );
		self::wipe();
		$this->docroot_before     = $_SERVER['DOCUMENT_ROOT'] ?? null;
		$_SERVER['DOCUMENT_ROOT'] = AB_MCP_IT_Sites::docroot( 'a' );
		AB_MCP_Protected_Store::forget();
		AB_MCP_Sync_Schema::forget();
		wp_set_current_user( self::admin() );
		if ( class_exists( 'AB_MCP_Sync_Packers' ) ) {
			AB_MCP_Sync_Packers::forget();
		}
		CodePackerSpy::reset();
	}

	protected function tearDown(): void {
		if ( class_exists( 'AB_MCP_Sync_Packers' ) ) {
			AB_MCP_Sync_Packers::forget();
		}
		CodePackerSpy::reset();
		if ( null === $this->docroot_before ) {
			unset( $_SERVER['DOCUMENT_ROOT'] );
		} else {
			$_SERVER['DOCUMENT_ROOT'] = $this->docroot_before;
		}
		AB_MCP_Protected_Store::forget();
		self::connection( '' );
	}

	public static function tearDownAfterClass(): void {
		AB_MCP_IT_Sites::reset( 'a' );
		AB_MCP_IT_Sites::reset( 'b' );
		self::wipe();
		AB_MCP_Protected_Store::forget();
	}

	/* ------------------------------------------------------------ helpers */

	/** The condition of every case, each its own failure: the entrance loaded, the store of site A there. */
	private function condition(): void {
		self::assertTrue( class_exists( 'AB_MCP_Sync_Packers' ), 'The entrance for the purposes of a package (AB_MCP_Sync_Packers) is loaded with the export and the import: the condition of these cases.' );
		self::assertTrue( AB_MCP_Protected_Store::available(), 'Site A has its protected store: the condition of these cases, which read and compare its files.' );
	}

	private static function admin(): int {
		return (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'];
	}

	/** The token of the call in this process, as AB_MCP_Auth sets it for a call over MCP ('' for none: the account). */
	private static function connection( string $token_hash ): void {
		$property = new \ReflectionProperty( \AB_MCP_Auth::class, 'current_token_hash' );
		$property->setValue( null, $token_hash );
	}

	/** The stores of both sites, beside them (AB_IT_ROOT/ab-mcp-store). */
	private static function wipe(): void {
		$root = (string) AB_MCP_IT_Sites::state()['root'];
		self::remove_tree( $root . '/ab-mcp-store', $root );
	}

	private static function remove_tree( string $path, string $root ): void {
		if ( 0 !== strpos( $path, $root . '/' ) ) {
			throw new RuntimeException( 'Will not remove a path that is not in AB_IT_ROOT.' );
		}
		if ( is_link( $path ) || is_file( $path ) ) {
			unlink( $path );
			return;
		}
		if ( ! is_dir( $path ) ) {
			return;
		}
		foreach ( array_diff( (array) scandir( $path ), array( '.', '..' ) ) as $entry ) {
			self::remove_tree( $path . '/' . $entry, $root );
		}
		rmdir( $path );
	}

	/** Steps on site B (bin/sync-site.php). */
	private static function b( array $steps ): array {
		return AB_MCP_IT_Sync_Steps::run( 'b', $steps );
	}

	/** Site A as at the start of a case (setUp()), site B as it is. */
	private static function fresh_a(): void {
		AB_MCP_IT_Sites::reset( 'a' );
		self::wipe();
		AB_MCP_Protected_Store::forget();
		AB_MCP_Sync_Schema::forget();
		wp_set_current_user( self::admin() );
	}

	/** A the staging site of B, in this process (it makes the package). */
	private static function staging(): void {
		\AB_MCP_Settings::set( \AB_MCP_Site_Mode::KEY, \AB_MCP_Site_Mode::FULL );
		$saved = AB_MCP_Staging::save( 'staging', AB_MCP_IT_Sites::url( 'b' ), 'production', self::admin(), 'form' );
		self::assertIsArray( $saved, is_wp_error( $saved ) ? $saved->get_error_message() : '' );
	}

	/**
	 * B the staging site of A, A the production site of B with B's key
	 * confirmed; both with write access on, as the tools that write need it.
	 */
	private static function pair(): void {
		$b = self::b(
			array(
				array( 'op' => 'write_access' ),
				array(
					'op'          => 'staging_save',
					'role'        => 'staging',
					'partner_url' => AB_MCP_IT_Sites::url( 'a' ),
					'source'      => 'form',
				),
				array(
					'op' => 'pairing_code',
					'as' => 'code',
				),
			)
		);
		\AB_MCP_Settings::set( \AB_MCP_Site_Mode::KEY, \AB_MCP_Site_Mode::FULL );
		$saved = AB_MCP_Staging::save( 'production', AB_MCP_IT_Sites::url( 'b' ), 'staging', self::admin(), 'form' );
		self::assertIsArray( $saved, is_wp_error( $saved ) ? $saved->get_error_message() : '' );
		$prepared = AB_MCP_Sync_Anchor::prepare_from_code( $b['code'], self::admin() );
		self::assertIsArray( $prepared, is_wp_error( $prepared ) ? $prepared->get_error_message() : '' );
		self::assertIsArray( AB_MCP_Sync_Anchor::confirm( $prepared['fingerprint'], self::admin() ) );
	}

	/** A package of code of the given chunks (bytes as they are), signed by B for A: report REPORT, the plugin UNIT. */
	private static function signed_code( string $id, array $chunks ): array {
		$list = array();
		foreach ( $chunks as $chunk ) {
			$list[] = array(
				'bytes'  => strlen( $chunk ),
				'sha256' => hash( 'sha256', $chunk ),
			);
		}
		$all = implode( '', $chunks );
		return self::b(
			array(
				array(
					'op'      => 'sign_manifest',
					'as'      => 'signed',
					'package' => array(
						'package_id'  => $id,
						'purpose'     => 'code',
						'report_hash' => self::REPORT,
						'kinds'       => array(
							array(
								'complete' => true,
								'kind'     => 'plugin',
								'subtype'  => self::UNIT,
							),
						),
						'objects'     => count( $chunks ),
						'unpacked'    => strlen( $all ),
						'chunks'      => $list,
						'bytes'       => strlen( $all ),
						'sha256'      => hash( 'sha256', $all ),
					),
				),
			)
		)['signed'];
	}

	/** The first call of the takeover of a package of code on A: the manifest, the purpose, the report (and what $with adds). */
	private static function begin( string $id, array $signed, array $with = array() ) {
		return AB_MCP_Sync_Import::call(
			array(
				'package_id'  => $id,
				'manifest'    => $signed,
				'purpose'     => 'code',
				'report_hash' => self::REPORT,
			) + $with
		);
	}

	/** One chunk of a package, as the staging site would write it. */
	private static function chunk( string $text ): string {
		return (string) gzencode( $text . "\n", 6 );
	}

	/** A package of code of one chunk taken over whole on A over the relay: the answer of its last call. */
	private static function taken_over( string $id ): array {
		$chunk = self::chunk( '{"path":"' . self::UNIT . '.php"}' );
		$begun = self::begin( $id, self::signed_code( $id, array( $chunk ) ) );
		self::assertIsArray( $begun, is_wp_error( $begun ) ? $begun->get_error_message() : '' );
		$state = AB_MCP_Sync_Import::call(
			array(
				'package_id' => $id,
				'chunk'      => 0,
				'data'       => base64_encode( $chunk ),
			)
		);
		self::assertIsArray( $state, is_wp_error( $state ) ? $state->get_error_message() : '' );
		return $state;
	}

	/** The groups of A's area in for a package. */
	private static function groups_of( string $id ): array {
		$groups = AB_MCP_Protected_Store::groups( 'in' );
		self::assertIsArray( $groups, 'The area in of the store of A is read.' );
		return array_values( array_filter( $groups, static fn( $group ) => 'package-' . $id === $group['label'] ) );
	}

	/** The calls of the packer of one operation, each its arguments. */
	private static function asked( string $operation ): array {
		return array_values( array_map( static fn( array $call ): array => $call[1], array_filter( CodePackerSpy::$calls, static fn( array $call ): bool => $operation === $call[0] ) ) );
	}

	/** A fetcher that notes each call and brings nothing. */
	private static function fetcher(): object {
		return new class() {
			/** @var int */
			public $asked = 0;

			public function get( $url, $args ) {
				++$this->asked;
				return new WP_Error( 'http_request_failed', 'Nothing is fetched here.' );
			}
		};
	}

	/**
	 * Every file of the protected store of A by its name under the store, as
	 * its SHA-256: the store byte for byte. A file that cannot be read is a
	 * failure here, never a value that could be the same before and after.
	 */
	private static function store(): array {
		$root = AB_MCP_Protected_Store::root();
		self::assertIsString( $root, 'The protected store of A has its folder.' );
		$out = array();
		foreach ( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root, \FilesystemIterator::SKIP_DOTS ) ) as $file ) {
			if ( ! $file->isFile() ) {
				continue;
			}
			$path = $file->getPathname();
			$hash = is_readable( $path ) ? hash_file( 'sha256', $path ) : false;
			self::assertIsString( $hash, 'A file of the store that cannot be read fails the comparison; it never counts as the same.' );
			$out[ substr( $path, strlen( $root ) + 1 ) ] = $hash;
		}
		ksort( $out );
		self::assertNotEmpty( $out, 'The store of A holds files to compare.' );
		return $out;
	}

	/**
	 * Every row of every table of site A (its prefix), as one SHA-256 a
	 * table: the content of the site. A table that cannot be read is a
	 * failure here, never a value that could be the same before and after.
	 */
	private static function content(): array {
		global $wpdb;
		$tables = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( AB_MCP_IT_Sites::prefix( 'a' ) ) . '%' ) );
		self::assertIsArray( $tables, 'The tables of site A are listed.' );
		self::assertContains( $wpdb->options, $tables, 'The tables of site A are listed.' );
		$out = array();
		foreach ( $tables as $table ) {
			$rows = $wpdb->get_results( "SELECT * FROM `$table`", ARRAY_N ); // phpcs:ignore WordPress.DB
			self::assertIsArray( $rows, 'A table of site A that cannot be read fails the comparison; it never counts as the same.' );
			$lines = array_map( 'serialize', $rows );
			sort( $lines );
			$out[ $table ] = hash( 'sha256', implode( "\n", $lines ) );
		}
		ksort( $out );
		return $out;
	}

	/* --------------------------------------------------------------- cases */

	/**
	 * T8.2-3 (with the store; without it: SyncPackersTest).
	 * Prüft: with the packer of code registered, the export of A asks it for
	 * the lines of the one file asked for, through write_code(), and the
	 * line it put is the line of the chunk of the package in the store of A;
	 * the import of A asks it for the index once every chunk of a package of
	 * code is there (unpacked(), with the group the import holds), and its
	 * answer arrives (the package complete, no object held); reading the
	 * package asks it once (taken(), with the group, the manifest the import
	 * checked and the files of the group with its mark), and its answer
	 * arrives as it is.
	 * Sonst: the export or the import would make or read a package of code
	 * by a class of its own, not by the packer the purpose has, or would
	 * drop or change what the packer answered (V8-2, F8-6, G11 (e)).
	 */
	public function testThePackerOfCodeIsAskedForTheLinesOfAPackageInTheStoreAndForItsIndexAndItsAnswersArrive(): void {
		$this->condition();
		self::assertTrue( AB_MCP_Sync_Packers::register( 'code', CodePackerSpy::class ) );
		// The export: A the staging site of B, with a plugin of two files, one asked for.
		self::staging();
		\AB_MCP_IT_Code::put( 'a', 'plugin', self::UNIT, '1.0.0' );
		try {
			$made = AB_MCP_Tools_Staging::site_export(
				array(
					'purpose'     => 'code',
					'report_hash' => self::REPORT,
					'refs'        => array(
						array(
							'kind'  => 'plugin',
							'ref'   => self::UNIT,
							'paths' => array( self::UNIT . '.php' ),
						),
					),
				)
			);
		} finally {
			\AB_MCP_IT_Code::remove( 'a', 'plugin', self::UNIT );
		}
		self::assertIsArray( $made, is_wp_error( $made ) ? $made->get_error_message() : '' );
		$lines = self::asked( 'lines_of' );
		self::assertCount( 1, $lines, 'The export asked the packer for the lines of the one file (write_code()).' );
		self::assertSame( array( 'plugin', self::UNIT, self::UNIT . '.php' ), array( $lines[0][2], $lines[0][3], $lines[0][4]['path'] ) );
		$manifest = json_decode( $made['manifest']['manifest'], true );
		self::assertCount( 1, $manifest['chunks'] );
		$chunk = AB_MCP_Protected_Store::get( 'out', $made['package_id'], AB_MCP_Sync_Export::chunk_name( 0 ), $manifest['chunks'][0]['sha256'] );
		self::assertIsString( $chunk, 'The chunk of the package is in the store of A.' );
		self::assertSame(
			json_encode(
				array(
					'path' => $lines[0][4]['path'],
					'size' => $lines[0][4]['size'],
				)
			) . "\n",
			gzdecode( $chunk ),
			'The line the packer put is the line of the package in the store.'
		);
		self::assertSame( 1, $made['objects'] );
		// The import: A the production site of B, a package of code B signed, taken over over the relay.
		self::fresh_a();
		self::pair();
		CodePackerSpy::reset();
		$id    = 'c0de0000000000000000000000000003';
		$state = self::taken_over( $id );
		$group = self::groups_of( $id );
		self::assertCount( 1, $group );
		$unpacked = self::asked( 'unpacked' );
		self::assertCount( 1, $unpacked, 'The import asked the packer for the index once every chunk was there (unpacked()).' );
		self::assertSame( $group[0]['gid'], $unpacked[0][0]['gid'], 'With the group the import holds.' );
		self::assertSame( $id, $unpacked[0][0]['manifest']['package_id'] );
		self::assertTrue( $state['complete'], 'Its answer (an empty list) arrives: the package is complete.' );
		self::assertSame( 0, $state['held'], 'No object held, as the packer answered.' );
		$answer                 = static fn( $gid, array $manifest, array $have ): array => array(
			'gid'      => $gid,
			'manifest' => $manifest,
			'files'    => array(
				array(
					'path' => self::UNIT . '.php',
					'from' => 'the spy',
				),
			),
		);
		CodePackerSpy::$answers = array( 'taken' => $answer );
		$taken                  = AB_MCP_Sync_Import::taken( $id, 'code' );
		$asked                  = self::asked( 'taken' );
		self::assertCount( 1, $asked, 'Reading the package asked the packer once (taken()).' );
		self::assertSame( $group[0]['gid'], $asked[0][0], 'With the group the import holds.' );
		self::assertSame( $id, $asked[0][1]['package_id'], 'With the manifest the import checked.' );
		self::assertArrayHasKey( AB_MCP_Sync_Import::COMPLETE, $asked[0][2], 'With the files of the group, its mark among them.' );
		self::assertSame( $answer( $asked[0][0], $asked[0][1], $asked[0][2] ), $taken, 'The answer of the packer arrives as it is.' );
	}

	/**
	 * T8.2-9 (with the store; the one check alone: SyncPackersTest), N1.
	 * Prüft: a package of code taken over whole, its group in the store with
	 * its mark of complete; an answer of taken() outside the contract
	 * (without files, another gid, another manifest, files no list, a key
	 * more, a text, nothing) ends the reading with the code of the one check
	 * (ab_mcp_sync_packer_answer, naming taken), and every file of the store,
	 * the group with its mark among them, stays byte for byte (N1); a
	 * WP_Error of the packer goes on unchanged, an answer within the contract
	 * arrives, and the store is still the same. An answer of unpacked()
	 * outside the contract (a list of something, nothing) is refused with the
	 * code of the one check naming unpacked, a WP_Error of the packer goes on
	 * unchanged; and the package goes as before the move: at 4ee69555
	 * state() of class-sync-import.php :960–:963 removes the group of a
	 * package whose unpacked() refuses (AB_MCP_Protected_Store::remove( 'in',
	 * gid ), then the refusal), and the packer of code then refused a package
	 * that does not unpack (class-sync-code-package.php :249, :267–:268 at
	 * 4ee69555); state() is unchanged since (:972–:975 here). So the same
	 * input, a package whose unpacked() refuses, gives the same removal: the
	 * staged group goes, every other file of the store (the first group with
	 * its mark among them) stays byte for byte as before this takeover
	 * began, and no row of the site changes.
	 * Sonst: a wrong index would be read as the package, or a refusal would
	 * remove a package taken over whole (N1, H2, G11 (b)), or an answer of
	 * unpacked() outside the contract would keep, or remove more than, what
	 * the import removed before the move.
	 */
	public function testAnAnswerOfThePackerOutsideItsContractLeavesTheWholeGroupWithItsMarkOrEndsTheStagedOneAsBefore(): void {
		$this->condition();
		self::assertTrue( AB_MCP_Sync_Packers::register( 'code', CodePackerSpy::class ) );
		self::pair();
		$refusal = new WP_Error( 'spy_refusal', 'The packer refuses.' );
		// taken(): the group whole, with its mark (N1).
		$id    = 'c0de0000000000000000000000000009';
		$state = self::taken_over( $id );
		self::assertTrue( $state['complete'] );
		$group = self::groups_of( $id );
		self::assertCount( 1, $group );
		$files = AB_MCP_Protected_Store::files( 'in', $group[0]['gid'] );
		self::assertIsArray( $files );
		self::assertArrayHasKey( AB_MCP_Sync_Import::COMPLETE, $files, 'Taken over whole, with its mark: the group N1 speaks of.' );
		$before  = self::store();
		$content = self::content();
		$wrong   = array(
			'without files'    => static fn( $gid, $manifest ) => array(
				'gid'      => $gid,
				'manifest' => $manifest,
			),
			'another gid'      => static fn( $gid, $manifest ) => array(
				'gid'      => strrev( $gid ),
				'manifest' => $manifest,
				'files'    => array(),
			),
			'another manifest' => static fn( $gid, $manifest ) => array(
				'gid'      => $gid,
				'manifest' => array(),
				'files'    => array(),
			),
			'files no list'    => static fn( $gid, $manifest ) => array(
				'gid'      => $gid,
				'manifest' => $manifest,
				'files'    => 'all',
			),
			'a key more'       => static fn( $gid, $manifest ) => array(
				'gid'      => $gid,
				'manifest' => $manifest,
				'files'    => array(),
				'more'     => 1,
			),
			'a text'           => 'taken',
			'nothing'          => null,
		);
		foreach ( $wrong as $name => $one ) {
			CodePackerSpy::$answers = array( 'taken' => $one );
			$got                    = AB_MCP_Sync_Import::taken( $id, 'code' );
			self::assertInstanceOf( WP_Error::class, $got, 'Refused at the one check: ' . $name );
			self::assertSame( 'ab_mcp_sync_packer_answer', $got->get_error_code(), $name );
			self::assertStringContainsString( 'taken', $got->get_error_message(), $name );
			self::assertSame( $before, self::store(), 'The group with its mark stays byte for byte (N1): ' . $name );
		}
		CodePackerSpy::$answers = array( 'taken' => $refusal );
		self::assertSame( $refusal, AB_MCP_Sync_Import::taken( $id, 'code' ), 'A WP_Error of the packer goes on unchanged.' );
		CodePackerSpy::$answers = array();
		self::assertIsArray( AB_MCP_Sync_Import::taken( $id, 'code' ), 'Within the contract the index arrives.' );
		self::assertSame( $before, self::store(), 'The group with its mark stays byte for byte (N1).' );
		self::assertSame( $content, self::content(), 'No row of the site changed.' );
		// unpacked(): the staged group goes as before the move, and only it.
		$n = 0;
		foreach ( array(
			'a list of something'     => array( 1 ),
			'nothing'                 => null,
			'a refusal of the packer' => $refusal,
		) as $name => $one ) {
			$pid    = sprintf( 'c0de00000000000000000000000009%02d', ++$n );
			$chunk  = self::chunk( '{"path":"' . self::UNIT . '.php"}' );
			$signed = self::signed_code( $pid, array( $chunk ) );
			$began  = self::store();
			$begun  = self::begin( $pid, $signed );
			self::assertIsArray( $begun, is_wp_error( $begun ) ? $begun->get_error_message() : $name );
			self::assertCount( 1, self::groups_of( $pid ), 'Staged in its group: ' . $name );
			$content                = self::content();
			CodePackerSpy::$answers = array( 'unpacked' => $one );
			$got                    = AB_MCP_Sync_Import::call(
				array(
					'package_id' => $pid,
					'chunk'      => 0,
					'data'       => base64_encode( $chunk ),
				)
			);
			self::assertInstanceOf( WP_Error::class, $got, 'Refused once every chunk is there: ' . $name );
			if ( $refusal === $one ) {
				self::assertSame( $refusal, $got, 'A WP_Error of the packer goes on unchanged.' );
			} else {
				self::assertSame( 'ab_mcp_sync_packer_answer', $got->get_error_code(), $name );
				self::assertStringContainsString( 'unpacked', $got->get_error_message(), $name );
			}
			self::assertSame( array(), self::groups_of( $pid ), 'The staged group is removed, as before the move: ' . $name );
			self::assertSame( $began, self::store(), 'Only the staged group went; every other file of the store, the first group with its mark among them, byte for byte as before this takeover began: ' . $name );
			self::assertSame( $content, self::content(), 'No row of the site changed: ' . $name );
		}
		self::assertSame( $before, self::store(), 'The group of the first package with its mark, byte for byte (N1).' );
	}

	/**
	 * T8.2-10 (H3).
	 * Prüft: a takeover of code begun with a packer (the manifest taken, one
	 * chunk of two handed over) and gone on after the packer is gone
	 * (forget(); then no plugin registers one at the action), without
	 * manifest, with a fetch address of the other chunk or with that chunk,
	 * is refused at that call with the code of no packer: the fetcher is not
	 * asked, every file of the store stays byte for byte (the group with
	 * its one chunk among them), no row of the site changes, and the
	 * package is never read as whole.
	 * Sonst: the import would fetch or keep the rest of a package of code
	 * that no packer can read (H3).
	 */
	public function testATakeoverOfCodeBegunWithAPackerAndGoneOnWithoutOneIsRefusedBeforeAChunkIsFetchedOrWritten(): void {
		$this->condition();
		self::assertTrue( AB_MCP_Sync_Packers::register( 'code', CodePackerSpy::class ) );
		self::pair();
		$id     = 'c0de0000000000000000000000000010';
		$chunks = array( self::chunk( '{"path":"a"}' ), self::chunk( '{"path":"b"}' ) );
		$begun  = self::begin(
			$id,
			self::signed_code( $id, $chunks ),
			array(
				'chunk' => 0,
				'data'  => base64_encode( $chunks[0] ),
			)
		);
		self::assertIsArray( $begun, is_wp_error( $begun ) ? $begun->get_error_message() : '' );
		self::assertSame( array( 1 ), $begun['missing'], 'Begun with the packer: the manifest taken, one chunk of two handed over.' );
		self::assertFalse( $begun['complete'] );
		$before  = self::store();
		$content = self::content();
		AB_MCP_Sync_Packers::forget();
		foreach ( array(
			'a fetch address of the other chunk' => array(
				'fetch' => array(
					array(
						'chunk'     => 1,
						'expires'   => time() + 300,
						'signature' => str_repeat( 'a', 64 ),
					),
				),
			),
			'the other chunk'                    => array(
				'chunk' => 1,
				'data'  => base64_encode( $chunks[1] ),
			),
		) as $way => $go_on ) {
			$fetcher = self::fetcher();
			$got     = AB_MCP_Sync_Import::call( array( 'package_id' => $id ) + $go_on, $fetcher );
			self::assertSame( 0, $fetcher->asked, 'No chunk fetched (H3): ' . $way );
			self::assertSame( $before, self::store(), 'Nothing written: the store byte for byte (H3): ' . $way );
			self::assertInstanceOf( WP_Error::class, $got, 'Refused at this call: ' . $way );
			self::assertSame( 'ab_mcp_sync_packer_none', $got->get_error_code(), $way );
		}
		self::assertSame( $content, self::content(), 'No row of the site changed.' );
		self::assertSame( array(), self::asked( 'unpacked' ), 'The package was never read as whole.' );
	}

	/**
	 * F-1 (Codex round 8.2, HOCH).
	 * Prüft: a unit of two small files, both asked for and both fitting the
	 * package; the packer puts the line of the first file and answers true
	 * for the second without a line of it. The export ends with the refusal
	 * of the one check naming lines_of (ab_mcp_sync_packer_answer), and its
	 * group of the area out is removed: no group stays in that area.
	 * Sonst: the export would sign the package as complete without the
	 * second file, and after the swap that file would be missing on the
	 * production site (B5: loss of data).
	 */
	public function testAFileThePackerPutsNoLineOfEndsTheExportWithTheRefusalOfLinesOfAndNoGroupStays(): void {
		$this->condition();
		self::assertTrue( AB_MCP_Sync_Packers::register( 'code', CodePackerSpy::class ) );
		$asked                  = 0;
		CodePackerSpy::$answers = array(
			'lines_of' => static function ( $unit, $form, $kind, $ref, array $file, callable $put ) use ( &$asked ) {
				++$asked;
				return 1 === $asked ? $put( (string) json_encode( array( 'path' => $file['path'], 'size' => $file['size'] ) ) ) : true;
			},
		);
		self::staging();
		\AB_MCP_IT_Code::put( 'a', 'plugin', self::UNIT, '1.0.0' );
		try {
			$made = AB_MCP_Tools_Staging::site_export(
				array(
					'purpose'     => 'code',
					'report_hash' => self::REPORT,
					'refs'        => array(
						array(
							'kind'  => 'plugin',
							'ref'   => self::UNIT,
							'paths' => array( self::UNIT . '.php', 'data/export.csv' ),
						),
					),
				)
			);
		} finally {
			\AB_MCP_IT_Code::remove( 'a', 'plugin', self::UNIT );
		}
		self::assertSame( 2, $asked, 'The export asked the packer for the lines of both files of the unit.' );
		self::assertInstanceOf(
			WP_Error::class,
			$made,
			is_array( $made ) ? sprintf( 'Package signed without the file: the export signed %s line(s) for the two files it asked the packer for, the second without a line of it.', isset( $made['objects'] ) ? (string) $made['objects'] : '?' ) : ''
		);
		self::assertSame( 'ab_mcp_sync_packer_answer', $made->get_error_code(), $made->get_error_message() );
		self::assertStringContainsString( 'lines_of', $made->get_error_message() );
		self::assertSame( array(), AB_MCP_Protected_Store::groups( 'out' ), 'The group of the package is removed: no group stays in the area out.' );
	}
}
