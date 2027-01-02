<?php
/**
 * A staging copy this site makes of itself keeps what it packs beside this
 * site, where this site keeps its own and no visitor reaches it
 * (AB_MCP_Protected_Store): on a web server that reads no .htaccess it has no
 * other place. Each of the two sees, counts, clears and uninstalls only its
 * own folder. Where this site keeps nothing there, or the folder is not what
 * it was, the copy has the places every site has, and nothing is made above it.
 * Where the copy goes, its store goes too, by its own manifest and under its
 * own lock, and no other one does.
 *
 * On two WordPress over HTTP, each asked through support/store-probe.php; the
 * server of PHP reads no .htaccess. What one manifest says or does not say:
 * tests/ProtectedStoreTest.php.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Process;
use AB_MCP_IT_Sites;
use AB_MCP_Own_Copy as Copy;
use AB_MCP_Protected_Store;
use AB_MCP_Settings;
use AB_MCP_Site_Mode;
use AB_MCP_Staging;
use AB_MCP_Sync_Anchor;
use AB_MCP_Sync_Manifest;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionMethod;

require_once __DIR__ . '/support/trait-own-copy-stands.php';

final class OwnCopyStoreTest extends TestCase {

	use OwnCopyFolder {
		setUpBeforeClass as private anew;
	}
	use OwnCopyStands;

	private const ITS = 'The copy';

	/** The probe, in this site and in the copy. */
	private const PROBE = '/ab-it-store-probe.php';

	/** What a site finds that lies below the document root of a server that reads no .htaccess. */
	private const NONE = array( false, null, array( 'outside' => 'docroot', 'uploads' => 'served' ) );

	public static function setUpBeforeClass(): void {
		self::anew();
	}

	public static function tearDownAfterClass(): void {
		AB_MCP_IT_Sites::reset( 'a' );
	}

	/* ------------------------------------------------------------ helpers */

	/** The folder beside this site. */
	private static function beside( string $path = '' ): string {
		return dirname( AB_MCP_IT_Sites::docroot( 'a' ) ) . '/ab-mcp-store' . $path;
	}

	/** Both stand, and both can be asked for their store; nothing lies beside this site yet. */
	private function both(): void {
		self::assertFileDoesNotExist( self::beside() );
		$live         = ABSPATH . ltrim( self::PROBE, '/' );
		$uploads      = WP_CONTENT_DIR . '/uploads';
		$there        = is_dir( $uploads );
		$this->undo[] = static function () use ( $live, $uploads, $there ): void {
			is_file( $live ) && unlink( $live );
			foreach ( array_merge( array( self::beside() ), (array) glob( $uploads . '/ab-mcp-store-*' ), $there ? array() : array( $uploads ) ) as $path ) {
				AB_MCP_IT_Process::remove_tree( (string) $path );
			}
			self::sql( "DELETE FROM {$GLOBALS['wpdb']->options} WHERE option_name IN ( 'ab_mcp_install_id', 'ab_mcp_store_proof' )" );
			wp_cache_flush();
		};
		$this->stands( 'nginx', static fn(): bool => copy( __DIR__ . '/support/store-probe.php', self::folder( self::PROBE ) ) );
		copy( __DIR__ . '/support/store-probe.php', $live );
	}

	/** What the store says of the copy, or of this site (''), or of who answers there. */
	private static function asks( string $in, string $action, array $more = array(), ?string $at = null ) {
		$said = wp_remote_post( ( $at ?? self::address() ) . $in . self::PROBE, array( 'timeout' => 60, 'headers' => array( 'Content-Type' => 'application/json' ), 'body' => (string) wp_json_encode( array( 'action' => $action, 'user' => (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'] ) + $more ) ) );
		self::assertIsArray( $said );
		$all = json_decode( (string) wp_remote_retrieve_body( $said ), true );
		self::assertIsArray( $all, (string) wp_remote_retrieve_body( $said ) );
		self::assertArrayHasKey( 'ok', $all, (string) wp_remote_retrieve_body( $said ) );
		return $all['ok'];
	}

	/** Whether there is a store, where, and what was found where there is none. */
	private static function finds( string $in, array $more = array(), ?string $at = null ): array {
		$proof = self::asks( $in, 'proof', array( 'served' => true ) + $more, $at );
		return array( $proof['available'], $proof['where'], $proof['findings'] );
	}

	/** The folder of the store of the copy, or of this site (''). */
	private static function root( string $in ): string {
		$proof = self::asks( $in, 'proof', array( 'served' => true ) );
		self::assertTrue( $proof['available'], $in . ': ' . wp_json_encode( $proof['findings'] ) );
		return $proof['root'];
	}

	/** A package with one file in the store of the copy, or of this site (''). */
	private static function packs( string $in, string $text ): array {
		$gid = self::asks( $in, 'open', array( 'area' => 'out', 'meta' => array( 'declared' => 1000 ) ) );
		return array( 'gid' => $gid, 'sha256' => self::asks( $in, 'put', array( 'area' => 'out', 'gid' => $gid, 'name' => 'chunk-0', 'payload' => base64_encode( $text ) ) )['sha256'] );
	}

	/** What is in the file of a package. */
	private static function reads( string $in, array $package ): string {
		return (string) base64_decode( self::asks( $in, 'get', $package + array( 'area' => 'out', 'name' => 'chunk-0' ) ) );
	}

	/** Every folder and file below a folder, each file by its bytes, its time and its rights. */
	private static function bytes( string $dir ): array {
		clearstatcache();
		$all = array();
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, RecursiveDirectoryIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST ) as $path => $file ) {
			$all[ substr( $path, strlen( $dir ) ) ] = $file->getPerms() . ( $file->isFile() ? ' ' . $file->getMTime() . ' ' . sha1_file( $path ) : '' );
		}
		ksort( $all );
		return $all;
	}

	/** The folders beside this site. */
	private static function lie(): array {
		clearstatcache();
		return is_dir( self::beside() ) ? array_values( array_diff( (array) scandir( self::beside() ), array( '.', '..' ) ) ) : array();
	}

	/* -------------------------------------------------------------- cases */

	public function testTheCopyKeepsWhatItPacksBesideThisSiteWhereNobodyReadsIt(): void {
		$this->both();
		$live = self::root( '' );
		self::assertSame( array( true, 'outside', array() ), self::finds( '/staging' ) );
		$copy = self::root( '/staging' );
		self::assertSame( array( self::beside(), self::beside() ), array( dirname( $live ), dirname( $copy ) ) );
		self::assertNotSame( $live, $copy );
		self::assertSame( array( false, false, array() ), array( file_exists( ABSPATH . 'ab-mcp-store' ), file_exists( self::folder( '/ab-mcp-store' ) ), glob( self::folder( '/wp-content/uploads/ab-mcp-store-*' ) ) ) );

		$package = self::packs( '/staging', 'nobody reads this' );
		self::assertSame( 'nobody reads this', self::reads( '/staging', $package ) );
		$files = array_keys( array_filter( self::bytes( $copy ), static fn( string $is, string $path ): bool => 1 === preg_match( '#^/out/[0-9a-f]+(?:/chunk-0|\.json)\z#', $path ), ARRAY_FILTER_USE_BOTH ) );
		self::assertCount( 2, $files );
		foreach ( $files as $file ) {
			$bytes = (string) file_get_contents( $copy . $file );
			foreach ( array( '', '/staging' ) as $in ) {
				foreach ( array( '/ab-mcp-store/', '/../ab-mcp-store/', '/../../ab-mcp-store/', '/%2e%2e/ab-mcp-store/' ) as $way ) {
					self::assertStringNotContainsString( $bytes, $this->goes( $in . $way . basename( $copy ) . $file )['body'], $in . $way );
				}
			}
		}
	}

	/** The button on this site that fetches what the copy has. */
	public function testThisSiteReadsAPackageOfTheCopyOverTheLine(): void {
		$this->both();
		$call = static fn( string $name, ...$args ) => self::asks( '/staging', 'call', array( 'call' => $name, 'args' => $args ) );
		self::root( '' );
		$admin        = (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'];
		$rows         = AB_MCP_IT_Sites::rows( 'a', 'options' );
		$this->undo[] = static function () use ( $rows ): void {
			global $wpdb;
			$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'ab\\_mcp\\_%'" );
			foreach ( $rows as $row ) {
				0 === strpos( $row['option_name'], 'ab_mcp_' ) && $wpdb->insert( $wpdb->options, array_diff_key( $row, array( 'option_id' => '' ) ) );
			}
			wp_cache_flush();
		};
		$call( 'AB_MCP_Settings::set', AB_MCP_Site_Mode::KEY, AB_MCP_Site_Mode::FULL );
		$call( 'AB_MCP_Staging::save', 'staging', self::address(), 'production', $admin, 'form' );
		$code = $call( 'AB_MCP_Sync_Key::pairing_code' );
		AB_MCP_Settings::set( AB_MCP_Site_Mode::KEY, AB_MCP_Site_Mode::FULL );
		$saved = AB_MCP_Staging::save( 'production', self::address() . '/staging', 'staging', $admin, 'form' );
		self::assertIsArray( $saved, is_wp_error( $saved ) ? $saved->get_error_message() : '' );
		$ready = AB_MCP_Sync_Anchor::prepare_from_code( $code, $admin );
		self::assertIsArray( $ready, is_wp_error( $ready ) ? $ready->get_error_message() : '' );
		self::assertIsArray( AB_MCP_Sync_Anchor::confirm( $ready['fingerprint'], $admin ) );

		$package = $call( 'AB_MCP_Sync_Export::make', 'inventory' );
		require_once AB_MCP_DIR . 'includes/sync/class-sync-manifest.php';
		$read = AB_MCP_Sync_Manifest::verify( $package['manifest'], array( 'purpose' => 'inventory' ) );
		self::assertIsArray( $read, is_wp_error( $read ) ? $read->get_error_message() : '' );
		$text = '';
		foreach ( $package['fetch'] as $grant ) {
			$said = $this->goes_once( '/staging/?' . http_build_query( array( 'rest_route' => '/alphabridge/v1/staging-package', 'package' => $package['package_id'], 'chunk' => $grant['chunk'], 'expires' => $grant['expires'], 'sig' => $grant['signature'] ) ) );
			self::assertSame( array( 200, $read['manifest']['chunks'][ $grant['chunk'] ]['sha256'] ), array( $said['status'], hash( 'sha256', $said['body'] ) ), $said['body'] );
			$text .= gzdecode( $said['body'] );
		}
		self::assertStringContainsString( '"blogname"', $text );
		self::assertCount( 1, (array) glob( self::root( '/staging' ) . '/out/*.json' ) );
		self::assertSame( array(), glob( self::root( '' ) . '/out/*.json' ) );
	}

	public function testEachSeesAndClearsOnlyItsOwnAndTheCopyKeepsItsStoreWhenThisSiteGivesItsUp(): void {
		$this->both();
		$roots = array( '' => self::root( '' ), '/staging' => self::root( '/staging' ) );
		$packs = array( '' => self::packs( '', 'of this site' ), '/staging' => self::packs( '/staging', 'of the copy' ) );
		$late  = array( 'now' => time() + 30 * DAY_IN_SECONDS );
		foreach ( array( '' => '/staging', '/staging' => '' ) as $in => $other ) {
			self::assertSame( array( $packs[ $in ]['gid'] ), array_column( self::asks( $in, 'groups', array( 'area' => 'out' ) ), 'gid' ), $in );
			$before = self::bytes( $roots[ $other ] );
			self::asks( $in, 'cleanup', $late );
			self::assertSame( array(), self::asks( $in, 'groups', array( 'area' => 'out' ) ), $in );
			self::assertSame( $before, self::bytes( $roots[ $other ] ), $in );
			$packs[ $in ] = self::packs( $in, 'again' );
		}

		// Uninstalled on this site: the copy finds its own folder there, and what is in it.
		$before = self::bytes( $roots['/staging'] );
		self::asks( '', 'call', array( 'call' => 'AB_MCP_Protected_Store::uninstall' ) );
		self::assertSame( array( basename( $roots['/staging'] ) ), self::lie() );
		self::assertSame( $before, self::bytes( $roots['/staging'] ) );
		self::assertSame( $roots['/staging'], self::root( '/staging' ) );
		self::assertSame( 'again', self::reads( '/staging', $packs['/staging'] ) );

		// This site has its store again; uninstalled in the copy, it stays.
		$roots['']  = self::root( '' );
		$packs['']  = self::packs( '', 'the third' );
		$before     = self::bytes( $roots[''] );
		self::asks( '/staging', 'call', array( 'call' => 'AB_MCP_Protected_Store::uninstall' ) );
		self::assertSame( array( basename( $roots[''] ) ), self::lie() );
		self::assertSame( $before, self::bytes( $roots[''] ) );
		self::assertSame( 'the third', self::reads( '', $packs[''] ) );
	}

	/** The last one that goes takes the empty folder with it, from wherever it is the last. */
	public function testTheCopyThatGoesLastLeavesNoEmptyFolderBesideThisSite(): void {
		$this->both();
		self::root( '' );
		self::root( '/staging' );
		self::asks( '', 'call', array( 'call' => 'AB_MCP_Protected_Store::uninstall' ) );
		self::assertCount( 1, self::lie() );
		self::asks( '/staging', 'call', array( 'call' => 'AB_MCP_Protected_Store::uninstall' ) );
		self::assertFileDoesNotExist( self::beside() );
	}

	/** Only another site keeps something there, or this one says something else of itself, or it lies below the document root. */
	public function testWhereThisSiteKeepsNothingThereTheCopyHasThePlacesOfEverySite(): void {
		$this->both();
		self::assertSame( self::NONE, self::finds( '/staging' ), 'nothing is there' );
		self::assertSame( array(), self::lie() );

		$live  = self::root( '' );
		$file  = $live . '/owner.json';
		$right = (string) file_get_contents( $file );
		foreach ( array( 'abspath' => '/somewhere/else', 'address' => 'http://example.org', 'format' => 'ab-mcp-store/2' ) as $name => $value ) {
			file_put_contents( $file, json_encode( array( $name => $value ) + json_decode( $right, true ) ) );
			self::assertSame( self::NONE, self::finds( '/staging' ), $name );
		}
		foreach ( array( 'broken' => substr( $right, 0, -9 ), 'too large' => $right . str_repeat( ' ', 4097 ) ) as $name => $text ) {
			file_put_contents( $file, $text );
			self::assertSame( self::NONE, self::finds( '/staging' ), $name );
		}
		file_put_contents( $live . '/other.json', $right );
		unlink( $file );
		symlink( $live . '/other.json', $file );
		self::assertSame( self::NONE, self::finds( '/staging' ), 'a link' );
		unlink( $file );
		file_put_contents( $file, $right );

		// This site lies in a folder of the document root itself.
		self::assertSame( self::NONE, self::finds( '/staging', array( 'docroot' => dirname( self::beside() ) ) ) );
		self::assertSame( array( basename( $live ) ), self::lie(), 'nothing new beside this site' );
		self::assertSame( array( false, false ), array( file_exists( ABSPATH . 'ab-mcp-store' ), file_exists( self::folder( '/ab-mcp-store' ) ) ) );

		// A copy a host made, and every other site in a folder: without the constant.
		$config = self::folder( '/wp-config.php' );
		$text   = (string) file_get_contents( $config );
		$other  = (string) preg_replace( "/^define\( 'AB_MCP_OWN_COPY'.*\n/m", '', $text, -1, $count );
		self::assertSame( 1, $count );
		file_put_contents( $config, $other );
		self::assertSame( self::NONE, self::finds( '/staging' ), 'a copy a host made' );
		file_put_contents( $config, $text );
		self::assertSame( array( true, 'outside', array() ), self::finds( '/staging' ), 'and this site keeps its store there' );
	}

	/* ------------------------------------------------------- the copy goes */

	/** remove() as the page calls it, or in a request whose time is over as it begins; the answer without the table. */
	private static function removes( bool $late = false ): array {
		$id   = Copy::state()['id'];
		$said = $late
			? ( new ReflectionMethod( Copy::class, 'alone' ) )->invoke( null, static fn() => ( new ReflectionMethod( Copy::class, 'takes_away' ) )->invoke( null, $id, 0.0 ) )
			: Copy::remove( $id );
		return array( $said['state'], $said['code'], array_map( 'rawurldecode', $said['left'] ?? array() ) );
	}

	/** The manifest of a store with other values. */
	private static function says( string $root, array $with ): void {
		$file = $root . '/owner.json';
		file_put_contents( $file, json_encode( $with + json_decode( (string) file_get_contents( $file ), true ) ) );
	}

	/** An open mark in the store of the copy, as the swap of a plugin makes it: it names an old version in the backups. What it keeps. */
	private static function mark( string $root ): array {
		$gid = self::asks( '/staging', 'open', array( 'area' => 'backups', 'meta' => array( 'run_id' => 7 ) ) );
		self::assertIsString( $gid );
		$groups = array_values( array_filter( (array) glob( $root . '/backups/*' ), 'is_dir' ) );
		self::assertCount( 1, $groups );
		$tree = $groups[0] . '/it-unit';
		mkdir( $tree );
		file_put_contents( $tree . '/it-unit.php', 'the old version' );
		$stat = stat( $tree );
		$said = self::asks( '/staging', 'call', array( 'call' => 'AB_MCP_Protected_Store::put_mark', 'args' => array( array(
			'run_id' => 7,
			'seq'    => 1,
			'op'     => 'swap',
			'unit'   => array( 'kind' => 'plugin', 'ref' => 'it-unit' ),
			'target' => self::folder( '/wp-content/plugins/it-unit' ),
			'trees'  => array( array( 'role' => 'backup', 'path' => $tree, 'form' => 'folder', 'dev' => $stat['dev'], 'ino' => $stat['ino'], 'hash' => null ) ),
			'active' => array(),
		) ) ) );
		self::assertArrayHasKey( 'mark', $said, (string) wp_json_encode( $said ) );
		return array( $tree . '/it-unit.php', $said['mark'], $said['guide'], $root . '/owner.json', $root . '/store.lock', $root . '/.htaccess' );
	}

	/** Somebody changed the address of the copy; its store is known by the rest. Each request takes one group, and the folder that holds the stores goes only where it is empty. */
	#[TestWith( array( true ) )]
	#[TestWith( array( false ) )]
	public function testTheStoreOfTheCopyGoesWithItPieceByPiece( bool $live_has_one ): void {
		$this->both();
		$live = self::root( '' );
		$copy = self::root( '/staging' );
		self::packs( '', 'of this site' );
		for ( $n = 0; $n < 3; $n++ ) {
			self::packs( '/staging', "of the copy $n" );
		}
		self::says( $copy, array( 'address' => 'https://new.example.org' ) );
		if ( ! $live_has_one ) {
			self::asks( '', 'call', array( 'call' => 'AB_MCP_Protected_Store::uninstall' ) );
			AB_MCP_Protected_Store::forget();
		}
		$is   = $live_has_one ? self::bytes( $live ) : null;
		$said = self::removes( true );
		$seen = array();
		for ( $n = 0; 'gone' !== $said[0]; $n++ ) {
			self::assertLessThan( 8000, $n );
			self::assertSame( array( 'going', '', array() ), $said );
			if ( is_dir( $copy ) ) {
				$groups = count( (array) glob( $copy . '/out/*.json' ) );
				self::assertCount( $groups, array_filter( (array) glob( $copy . '/out/*' ), 'is_dir' ), 'a group goes with what describes it' );
				self::assertFileExists( $copy . '/owner.json', 'until the last it is known' );
				self::assertDirectoryExists( self::folder( '/wp-admin' ) );
				$seen[ $groups ] = true;
			}
			$said = self::removes( is_dir( $copy ) );
		}
		self::assertSame( array( 'gone', '', array() ), $said );
		self::assertSame( array( 3, 2, 1, 0 ), array_keys( $seen ) );
		self::assertSame( $live_has_one ? array( basename( $live ) ) : array(), self::lie() );
		self::assertSame( $live_has_one, is_dir( self::beside() ) );
		self::assertSame( $is, $live_has_one ? self::bytes( $live ) : null );
		self::assertSame( array(), self::names( 'abs' ) );
	}

	/** The one of this site, that of another copy, and one that says another folder, another database or nothing that reads stay as they are. */
	public function testNoOtherStoreGoes(): void {
		$this->both();
		$live = self::root( '' );
		self::packs( '', 'of this site' );
		$copy  = self::root( '/staging' );
		self::packs( '/staging', 'of the copy' );
		$own   = (string) self::one( "SELECT option_value FROM abs1_options WHERE option_name = 'ab_mcp_install_id'" );
		$other = self::beside( '/' . str_repeat( 'a', 32 ) );
		exec( 'cp -Rp ' . escapeshellarg( $copy ) . ' ' . escapeshellarg( $other ), $out, $failed );
		self::assertSame( 0, $failed );
		self::says( $other, array( 'install_id' => str_repeat( 'a', 32 ), 'abspath' => untrailingslashit( (string) realpath( ABSPATH ) ) . '/staging-2', 'database' => hash( 'sha256', DB_NAME . '|abs2_' ) ) );
		$is    = array( self::bytes( $live ), self::bytes( $other ) );
		$right = (string) file_get_contents( $copy . '/owner.json' );
		$asks  = static function ( string $id ): array {
			$said = null;
			( new ReflectionMethod( Copy::class, 'alone' ) )->invoke( null, static function () use ( $id, &$said ): array {
				$said = AB_MCP_Protected_Store::uninstall_copy( 'staging', 'abs1_', $id, self::folder( '/wp-content/uploads' ), INF );
				return array( 'state' => '', 'code' => '' );
			} );
			return $said;
		};
		foreach ( array( $own, basename( $live ), basename( $other ), str_repeat( 'b', 32 ), '../' . basename( $live ), '' ) as $id ) {
			foreach ( array( array( 'abspath' => (string) realpath( ABSPATH ) ), array( 'abspath' => '/somewhere/else/staging' ), array( 'database' => hash( 'sha256', DB_NAME . '|' . self::live_prefix() ) ), array( 'format' => 'ab-mcp-store/2' ), array( 'install_id' => basename( $live ) ) ) as $with ) {
				file_put_contents( $copy . '/owner.json', $right );
				self::says( $copy, $with );
				$its = self::bytes( $copy );
				self::assertSame( array( 'over' => false, 'left' => array() ), $asks( $id ), $id . wp_json_encode( $with ) );
				self::assertSame( array_merge( $is, array( $its ) ), array( self::bytes( $live ), self::bytes( $other ), self::bytes( $copy ) ), $id . wp_json_encode( $with ) );
			}
		}
		// It does not read whole.
		file_put_contents( $copy . '/owner.json', '' );
		$its = self::bytes( $copy );
		self::assertSame( array( 'over' => false, 'left' => array( $copy => 'unknown' ) ), $asks( $own ) );
		self::assertSame( $its, self::bytes( $copy ) );
		// A link to the one of this site has the id of the copy.
		file_put_contents( $copy . '/owner.json', $right );
		rename( $copy, self::beside( '/away' ) );
		symlink( $live, $copy );
		self::assertSame( array( 'over' => false, 'left' => array() ), $asks( $own ) );
		self::assertSame( $is, array( self::bytes( $live ), self::bytes( $other ) ) );
		unlink( $copy );
		rename( self::beside( '/away' ), $copy );
		// One of its folders is a link to that of this site: the link goes, and nothing behind it.
		$kept = self::beside( '/kept' );
		exec( 'cp -Rp ' . escapeshellarg( $copy ) . ' ' . escapeshellarg( $kept ), $out, $failed );
		AB_MCP_IT_Process::remove_tree( $copy . '/out' );
		symlink( $live . '/out', $copy . '/out' );
		self::assertNotSame( array( '.', '..' ), scandir( $live . '/out' ), 'there is something to lose' );
		self::assertSame( array( 'over' => false, 'left' => array() ), $asks( $own ) );
		clearstatcache();
		self::assertFalse( is_dir( $copy ) );
		self::assertSame( $is, array( self::bytes( $live ), self::bytes( $other ) ) );
		rename( $kept, $copy );

		// The whole way: the tables of the copy say the id of this site.
		self::sql( "UPDATE abs1_options SET option_value = '" . basename( $live ) . "' WHERE option_name = 'ab_mcp_install_id'" );
		$its = self::bytes( $copy );
		self::assertSame( array( 'gone', '', array() ), self::removes() );
		self::assertSame( array_merge( $is, array( $its ) ), array( self::bytes( $live ), self::bytes( $other ), self::bytes( $copy ) ) );
	}

	/** What an open mark names stays, and with it what protects the store and says whose it is; everything else of it goes. */
	public function testWhatAnOpenMarkKeepsStaysAndIsNamed(): void {
		$this->both();
		self::root( '' );
		$copy = self::root( '/staging' );
		self::packs( '/staging', 'a package' );
		$kept = self::mark( $copy );
		$is   = array_map( 'sha1_file', $kept );
		self::assertSame( array( 'gone', '', array( 'store:ab-mcp-store/' . basename( $copy ) ) ), self::removes() );
		self::assertSame( $is, array_map( 'sha1_file', $kept ) );
		self::assertSame( array(), glob( $copy . '/out/*' ) );
		self::assertFileDoesNotExist( self::folder() );
	}

	/** The copy keeps it in its uploads: it goes the same way, and never with the folder. */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testAStoreInTheUploadsOfTheCopyGoesByItsOwnWay( bool $marked ): void {
		$this->both();
		self::root( '' );
		$beside = self::root( '/staging' );
		self::packs( '/staging', 'a package' );
		$kept   = $marked ? self::mark( $beside ) : array();
		$own    = basename( $beside );
		$copy   = self::folder( '/wp-content/uploads/ab-mcp-store-' . substr( hash( 'sha256', 'ab-mcp-store|' . $own ), 0, 32 ) );
		is_dir( dirname( $copy ) ) || mkdir( dirname( $copy ), 0755, true );
		rename( $beside, $copy );
		$kept = array_map( static fn( string $path ): string => str_replace( $beside, $copy, $path ), $kept );
		$is   = array_map( 'sha1_file', $kept );
		if ( ! $marked ) {
			// Also where its tables are gone: the store itself says its id.
			self::sql( 'DROP TABLE abs1_options' );
			$held = fopen( $copy . '/store.lock', 'c' );
			flock( $held, LOCK_EX );
			self::assertSame( array( 'going', '', array() ), self::removes( true ) );
			self::assertSame( array( 'going', '', array() ), self::removes( true ) );
			self::assertFileExists( $copy . '/owner.json', 'a request of the copy still works there' );
			fclose( $held );
			self::assertSame( array( 'gone', '', array() ), self::removes() );
			self::assertFileDoesNotExist( self::folder() );
			return;
		}
		$name = 'store:staging/wp-content/uploads/' . basename( $copy );
		self::assertSame( array( 'going', 'stays', array( $name ) ), self::removes() );
		self::assertSame( array( rawurlencode( substr( $name, 6 ) ) ), array_map( static fn( string $one ): string => substr( $one, 6 ), Copy::state()['at']['names'] ) );
		self::assertSame( $is, array_map( 'sha1_file', $kept ) );
		self::assertSame( array(), glob( $copy . '/out/*' ), 'the rest of it went' );
		self::assertSame( array( '.', '..', 'wp-config.php', 'wp-content' ), scandir( self::folder() ) );
		self::assertSame( array(), self::names( 'abs' ) );
	}

	/** The folder of the copy lies somewhere else now, two folders below what this site keeps. */
	public function testACopyThatWasMovedMakesNothingAboveItself(): void {
		$this->both();
		self::root( '' );
		$own    = self::root( '/staging' );
		$before = self::bytes( self::beside() );
		$to     = AB_MCP_IT_Sites::docroot( 'b' ) . '/moved';
		self::assertFileDoesNotExist( $to );
		$this->undo[] = static fn() => AB_MCP_IT_Process::remove_tree( $to );
		rename( self::folder(), $to );
		// Its address still leads to the old folder, so no file of its uploads answers there.
		self::assertSame( array( false, null, array( 'outside' => 'docroot', 'uploads' => 'control' ) ), self::finds( '/moved', array(), AB_MCP_IT_Sites::url( 'b' ) ) );
		self::assertSame( $before, self::bytes( self::beside() ) );
		self::assertDirectoryExists( $own );
		self::assertFileDoesNotExist( AB_MCP_IT_Sites::docroot( 'b' ) . '/ab-mcp-store' );
	}
}
