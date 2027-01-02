<?php
/**
 * The check before a staging copy this site makes of itself
 * (AB_MCP_Own_Copy_Check) on a real site: an ordinary one gets its figures,
 * every reason against a copy has its code, the count of the files goes on
 * where a request ended, and nothing is left behind.
 *
 * Site A has a public https name here, LIVE, in this process only (setUp()),
 * as the sites have no TLS and no name; a request to it goes to site A as it
 * is served. It has permalinks with names, so an address nobody has is a 404.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Sites;
use AB_MCP_Own_Copy as Copy;
use AB_MCP_Own_Copy_Check as Check;
use AB_MCP_Own_Copy_Disk as Disk;
use AB_MCP_Own_Copy_Place as Place;
use AB_MCP_Staging;
use AB_MCP_Sync_Copy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

require_once AB_MCP_DIR . 'includes/copy/class-own-copy.php';
require_once AB_MCP_DIR . 'includes/copy/class-own-copy-check.php';
require_once __DIR__ . '/OwnCopyPlaceTest.php';

/** A disk of a case: what $tree holds (folder => names => bytes, null for a folder that does not read), and the free bytes it says. */
final class OwnCopyCheckDisk extends Disk {

	/** @var array<string,array<string,int|string>|null>|null Null: the real one. */
	public $tree = null;

	/** @var int|null|false False: the real answer. */
	public $free = false;

	private static function below( string $path ): string {
		return trim( substr( $path, strlen( (string) realpath( ABSPATH ) ) ), '/' );
	}

	public function names( $dir ) {
		if ( null === $this->tree ) {
			return parent::names( $dir );
		}
		$names = $this->tree[ self::below( $dir ) ];
		return null === $names ? null : array_map( 'strval', array_keys( $names ) );
	}

	public function stat( $path ) {
		if ( null === $this->tree ) {
			return parent::stat( $path );
		}
		$path = self::below( $path );
		$cut  = strrpos( '/' . $path, '/' );
		$is   = $this->tree[ rtrim( substr( $path, 0, $cut ), '/' ) ][ substr( $path, $cut ) ] ?? null;
		if ( null === $is ) {
			return null;
		}
		return 'folder' === $is ? array( 'mode' => 0040755, 'size' => 96 ) : ( 'link' === $is ? array( 'mode' => 0120755, 'size' => 7 ) : array( 'mode' => 0100644, 'size' => $is ) );
	}

	public function readable( $path ) {
		return null === $this->tree ? parent::readable( $path ) : 'closed' !== self::below( $path );
	}

	public function free( $dir ) {
		return false === $this->free ? parent::free( $dir ) : $this->free;
	}
}

final class OwnCopyCheckTest extends TestCase {

	private const LIVE = 'https://ab-it-live.example';

	/** @var callable[] What takes away again what the case made, the last first. */
	private $undo = array();

	/** @var string The address of site A in this process. */
	private static $address = self::LIVE;

	/** @var OwnCopyCheckDisk */
	private $disk;

	public static function setUpBeforeClass(): void {
		AB_MCP_IT_Sites::reset( 'a' );
		update_option( 'permalink_structure', '/%postname%/' );
		// The site writes its rules, and what its theme keeps, with the first addresses it is asked for.
		foreach ( array( '/nothing-here/' => 404, '/' => 200 ) as $path => $status ) {
			self::assertSame( $status, wp_remote_retrieve_response_code( wp_remote_get( AB_MCP_IT_Sites::url( 'a', $path ), array( 'timeout' => 60 ) ) ) );
		}
		self::measured();
	}

	/** The size the database gives of the tables reset() made anew is that of now, not one it still works out. */
	private static function measured(): void {
		global $wpdb;
		foreach ( $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ) ) as $table ) {
			$wpdb->query( "ANALYZE TABLE `$table`" ); // phpcs:ignore WordPress.DB -- a name of the list.
		}
	}

	public static function tearDownAfterClass(): void {
		AB_MCP_IT_Sites::reset( 'a' );
	}

	protected function setUp(): void {
		wp_set_current_user( (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'] );
		$this->disk  = new OwnCopyCheckDisk();
		Check::$disk = $this->disk;
		self::$address = self::LIVE;
		self::home_row( self::LIVE );
		$this->filter( 'option_siteurl', static fn(): string => self::$address );
		$this->filter( 'option_home', static fn(): string => self::$address );
		$this->filter( 'ab_mcp_outbound_addresses', static fn( $found, $host ) => 'ab-it-live.example' === $host ? array( '93.184.215.14' ) : $found );
		$this->filter( 'pre_http_request', static function ( $answer, $args, $url ) {
			if ( 0 !== strpos( $url, self::LIVE . '/' ) ) {
				return $answer;
			}
			// WordPress asks no host but its own here (WP_HTTP_BLOCK_EXTERNAL).
			self::$address              = AB_MCP_IT_Sites::url( 'a' );
			$args['reject_unsafe_urls'] = false;
			try {
				return wp_remote_request( self::$address . substr( $url, strlen( self::LIVE ) ), $args );
			} finally {
				self::$address = self::LIVE;
			}
		} );
	}

	protected function tearDown(): void {
		foreach ( array_reverse( $this->undo ) as $undo ) {
			$undo();
		}
		$this->undo  = array();
		Check::$disk = null;
		wp_set_current_user( 0 );
	}

	/* ------------------------------------------------------------ helpers */

	/** The address in the rows home and siteurl, or another one in the second; the served site has its own from its wp-config.php. */
	private static function home_row( string $address, ?string $wordpress = null ): void {
		foreach ( array( 'home' => $address, 'siteurl' => $wordpress ?? $address ) as $name => $value ) {
			$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->options, array( 'option_value' => $value ), array( 'option_name' => $name ) );
		}
		wp_cache_flush();
	}

	private function filter( string $hook, callable $with ): void {
		add_filter( $hook, $with, 99, 3 );
		$this->undo[] = static function () use ( $hook, $with ): void {
			remove_filter( $hook, $with, 99 );
		};
	}

	private function sql( string $make, string $remove ): void {
		global $wpdb;
		self::assertNotFalse( $wpdb->query( $make ), $wpdb->last_error ); // phpcs:ignore WordPress.DB -- a statement of this file.
		$this->undo[] = static function () use ( $remove ): void {
			$GLOBALS['wpdb']->query( $remove ); // phpcs:ignore WordPress.DB -- a statement of this file.
		};
	}

	/** A file of this many bytes below the folder of WordPress; it goes with the case, and each folder made for it. */
	private function file( string $path, int $bytes, ?string $text = null ): void {
		$folder = ABSPATH;
		foreach ( explode( '/', dirname( $path ) ) as $name ) {
			$folder .= '.' === $name ? '' : $name . '/';
			if ( ! is_dir( $folder ) ) {
				self::assertTrue( mkdir( $folder ) );
				$this->undo[] = static fn() => rmdir( $folder );
			}
		}
		self::assertNotFalse( file_put_contents( ABSPATH . $path, $text ?? str_repeat( 'x', $bytes ) ) );
		$this->undo[] = static fn() => unlink( ABSPATH . $path );
	}

	private function link( string $to, string $path ): void {
		self::assertTrue( symlink( $to, ABSPATH . $path ) );
		$this->undo[] = static fn() => unlink( ABSPATH . $path );
	}

	/** The worker until it is done or stops, each call with what the one before gave; $calls counts them. */
	private static function check( float $until = INF, int &$calls = 0, string $name = 'staging' ): array {
		$order = array( 'name' => $name, 'at' => array() );
		do {
			$said = Check::run( $order, $until );
			++$calls;
			self::assertMatchesRegularExpression( '/^[\x20-\x7e]+\z/', (string) json_encode( $said['at'], JSON_UNESCAPED_UNICODE ), 'JSON holds it, whatever a file is called' );
			self::assertLessThan( 5000, $calls );
			$order['at']   = $said['at'];
			$order['name'] = $said['name'] ?? $order['name'];
		} while ( ! $said['done'] && '' === $said['code'] );
		return $said;
	}

	/** The code the check stops with, and what it says with it. */
	private static function stop(): array {
		$said = self::check();
		self::assertFalse( $said['done'] );
		return array( $said['code'], $said['at'] );
	}

	/** The files below the folder of WordPress, and those of this plugin, which is a link there; no other link followed: how many, and their bytes. Without those no copy has, and those named. */
	private static function files( array $but = array() ): array {
		$but = array_merge( $but, array( '.htaccess', 'wp-config.php', 'wp-admin/setup-config.php' ) );
		$sum = array( 0, 0 );
		self::assertTrue( is_link( WP_PLUGIN_DIR . '/alphabridge-mcp' ) );
		foreach ( array( ABSPATH, realpath( WP_PLUGIN_DIR . '/alphabridge-mcp' ) ) as $root ) {
			$all = new \RecursiveIteratorIterator( new \RecursiveCallbackFilterIterator( new \RecursiveDirectoryIterator( $root, \FilesystemIterator::SKIP_DOTS ), static fn( $file ): bool => ! $file->isLink() && ! in_array( substr( $file->getPathname(), strlen( ABSPATH ) ), ABSPATH === $root ? $but : array(), true ) ) );
			foreach ( $all as $file ) {
				++$sum[0];
				$sum[1] += $file->getSize();
			}
		}
		return $sum;
	}

	/* ------------------------------------------------------- the figures */

	public function testAnOrdinarySiteMayHaveACopy(): void {
		global $wpdb;
		$this->file( 'ab-it-known/one.txt', 1000 );
		$this->file( 'ab-it-known/below/two.txt', 2000 );
		$this->link( ABSPATH . 'ab-it-known/one.txt', 'ab-it-known/link.txt' );
		$this->link( ABSPATH . 'wp-includes', 'ab-it-known/folder' );
		$left = array( 'wp-content/cache', 'wp-content/upgrade', 'wp-content/Backups-of-may', 'wp-content/uploads/ab-mcp-undo', 'wp-content/uploads/wc-logs', 'wp-content/uploads/elementor/css', 'wp-content/uploads/forminator', 'wp-content/uploads/ab-mcp-store-0' );
		foreach ( $left as $folder ) {
			if ( ! is_dir( ABSPATH . $folder ) ) {
				$this->file( $folder . '/left-out.txt', 5000 );
			}
		}
		$this->file( 'wp-content/uploads/elementor/kept.txt', 300 );
		list( $files, $bytes ) = self::files( array_merge( $left, array_map( static fn( $dir ) => substr( $dir, strlen( ABSPATH ) ), (array) glob( ABSPATH . 'wp-content/uploads/ab-mcp-store-*' ) ) ) );
		$tables                = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM( DATA_LENGTH + INDEX_LENGTH ) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ) );
		$said                  = self::check();
		self::assertSame( array( true, '' ), array( $said['done'], $said['code'] ) );
		self::assertGreaterThan( 1000, $files );
		self::assertGreaterThan( 0, $tables );
		self::assertIsInt( $said['at']['free'] );
		unset( $said['at']['free'] );
		self::assertSame(
			array(
				'name'   => 'staging',
				'url'    => self::LIVE . '/staging',
				'bytes'  => $bytes,
				'files'  => $files,
				'closed' => 0,
				'guarded' => 0,
				'installations' => 0,
				'tables' => $tables,
			),
			$said['at']
		);
	}

	public function testAnotherWordPressBelowThisOneIsLeftOut(): void {
		$before = self::check()['at'];
		$this->file( 'ab-it-shop/wp-load.php', 10 );
		$this->file( 'ab-it-shop/wp-config.php', 20 );
		$this->file( 'ab-it-shop/wp-includes/version.php', 30 );
		$this->file( 'ab-it-shop/wp-content/uploads/photo.jpg', 5000 );
		$this->file( 'ab-it-next/wp-load.php', 400 );
		$this->file( 'ab-it-next/below/file.txt', 7 );
		$after = self::check()['at'];
		self::assertSame( array( 2, 407, 1, 0 ), array( $after['files'] - $before['files'], $after['bytes'] - $before['bytes'], $after['installations'], $after['closed'] ) );
		self::assertSame( array( true, false, false ), array( Check::other_installation( ABSPATH . 'ab-it-shop' ), Check::other_installation( ABSPATH . 'ab-it-next' ), Check::other_installation( ABSPATH ) ) );
	}

	public function testTheCountGoesOnWhereARequestEnded(): void {
		$tree = array( '' => array( 'a' => 'folder', 'b.php' => 7, "k\xff" => 'folder', 'link' => 'link', 'closed' => 'folder' ), 'a' => array(), "k\xff" => array( "\xfe.jpg" => 11, 'deep' => 'folder' ), "k\xff/deep" => array(), 'closed' => null );
		for ( $n = 0; $n < 150; $n++ ) {
			$tree['a'][ "f$n" ]           = 1;
			$tree["k\xff/deep"][ "g$n" ] = 1000;
		}
		$this->disk->tree = $tree;
		$this->disk->free = null;
		$once             = 0;
		$often            = 0;
		$whole            = self::check( INF, $once );
		$pieces           = self::check( 0.0, $often );
		self::assertSame( array( 302, 7 + 11 + 150 + 150000, 1, null ), array( $whole['at']['files'], $whole['at']['bytes'], $whole['at']['closed'], $whole['at']['free'] ) );
		self::assertSame( $whole, $pieces );
		self::assertGreaterThan( $once + 2, $often );
	}

	/* ----------------------------------------------------- the reasons */

	#[TestWith( array( true ) )]
	#[TestWith( array( false ) )]
	public function testACopyGetsNoCopy( bool $by_role ): void {
		$before       = get_option( 'ab_mcp_options' );
		$this->undo[] = static function () use ( $before ): void {
			delete_option( AB_MCP_Sync_Copy::OPTION_MARK );
			false === $before ? delete_option( 'ab_mcp_options' ) : update_option( 'ab_mcp_options', $before );
		};
		if ( $by_role ) {
			self::assertIsArray( AB_MCP_Staging::save( 'staging', '', null, get_current_user_id(), AB_MCP_Staging::SOURCE_FORM ) );
		} else {
			update_option( AB_MCP_Sync_Copy::OPTION_MARK, array( 'origin' => bin2hex( 'https://live.example' ), 'until' => time() + 100 ) );
		}
		self::assertSame( array( 'is_copy', array() ), self::stop() );
	}

	public function testASiteWithTwoAddressesGetsNoCopy(): void {
		$live = self::LIVE;
		foreach ( array( "$live/wp", 'https://www.ab-it-live.example', "$live:8443", "$live.au", '' ) as $wordpress ) {
			self::home_row( $live, $wordpress );
			self::assertSame( array( 'two_addresses', array() ), self::stop(), $wordpress );
		}
		foreach ( array( "$live/", 'http://ab-it-live.example', 'https://AB-IT-live.example' ) as $wordpress ) {
			self::home_row( $live, $wordpress );
			self::assertTrue( self::check()['done'], $wordpress );
		}
		self::home_row( $live );
		// As WP_SITEURL in wp-config.php.
		$this->filter( 'option_siteurl', static fn(): string => "$live/wp" );
		self::assertSame( array( 'two_addresses', array() ), self::stop() );
	}

	public function testWithoutHttpsThereIsNoCopyEvenOnALocalSite(): void {
		$http = AB_MCP_IT_Sites::url( 'a' );
		$own  = str_replace( 'https:', 'http:', self::LIVE );
		$this->filter( 'option_siteurl', static function () use ( &$own ): string {
			return $own;
		} );
		self::assertSame( array( 'no_https', array() ), self::stop() );
		$own           = $http;
		self::$address = $http;
		self::home_row( $http );
		self::assertSame( array( 'no_https', array() ), self::stop() );
	}

	public function testAnAddressTheDatabaseDoesNotHaveGetsNoCopy(): void {
		self::home_row( 'https://another.example' );
		self::assertSame( array( 'same_db', array() ), self::stop() );
	}

	public function testContentOutsideTheFolderOfWordPressIsNotCopied(): void {
		$outside = (string) realpath( sys_get_temp_dir() );
		$this->link( $outside, 'ab-it-linked' );
		foreach ( array( $outside, $outside . '/not/there/yet', ABSPATH . 'ab-it-linked', ABSPATH . 'ab-it-linked/uploads' ) as $folder ) {
			$with = static fn( array $uploads ): array => array( 'basedir' => $folder ) + $uploads;
			add_filter( 'upload_dir', $with );
			$said = self::stop();
			remove_filter( 'upload_dir', $with );
			self::assertSame( array( 'content_outside', array() ), $said, $folder );
		}
	}

	public function testThemesOutsideTheFolderOfWordPressAreNotCopied(): void {
		$themes       = WP_CONTENT_DIR . '/themes';
		$outside      = dirname( ABSPATH ) . '/it-themes';
		$this->undo[] = static function () use ( $themes, $outside ): void {
			if ( is_link( $themes ) ) {
				unlink( $themes );
			}
			if ( is_dir( $outside ) ) {
				rename( $outside, $themes );
			}
		};
		self::assertTrue( rename( $themes, $outside ) && symlink( $outside, $themes ) );
		clearstatcache( true );
		self::assertSame( array( 'content_outside', array() ), self::stop() );
	}

	/** The copy would look for its files where only the link was. */
	public function testAMainFolderAtAnotherPlaceOfWordPressGetsNoCopy(): void {
		$themes       = WP_CONTENT_DIR . '/themes';
		$place        = ABSPATH . 'it-themes';
		$this->undo[] = static function () use ( $themes, $place ): void {
			if ( is_link( $themes ) ) {
				unlink( $themes );
			}
			if ( is_dir( $place ) ) {
				rename( $place, $themes );
			}
		};
		self::assertTrue( rename( $themes, $place ) && symlink( $place, $themes ) );
		clearstatcache( true );
		self::assertSame( array( 'content_outside', array() ), self::stop() );
	}

	/** Some hosts keep the files of WordPress in one place for all their sites; one that leads nowhere ends it. */
	public function testAFileThatLoadsWordPressIsNeverMissing(): void {
		$file         = ABSPATH . 'wp-blog-header.php';
		$kept         = (string) realpath( sys_get_temp_dir() ) . '/it-blog-header-' . getmypid() . '.php';
		$this->undo[] = $back = static function () use ( $file, $kept ): void {
			if ( is_link( $file ) ) {
				unlink( $file );
			}
			if ( is_file( $kept ) ) {
				copy( $kept, $file );
				unlink( $kept );
			}
		};
		self::assertTrue( copy( $file, $kept ) && unlink( $file ) && symlink( $kept, $file ) );
		clearstatcache( true );
		$shared = \AB_MCP_Own_Copy_Check::entry( 'wp-blog-header.php', \AB_MCP_Own_Copy_Check::places() );
		unlink( $file );
		symlink( ABSPATH . 'nowhere.php', $file );
		clearstatcache( true );
		$gone = self::stop();
		$back();
		clearstatcache( true );
		self::assertSame( array( 'file', filesize( $file ), $kept ), $shared );
		self::assertSame( array( 'unread', array( 'folder' => 'wp-blog-header.php' ) ), $gone );
	}

	public function testAFolderThatTakesNoFolderGetsNoCopy(): void {
		if ( function_exists( 'posix_geteuid' ) && 0 === posix_geteuid() ) {
			self::markTestSkipped( 'The administrator of the system may write everywhere.' );
		}
		$mode = fileperms( ABSPATH ) & 0777;
		self::assertTrue( chmod( ABSPATH, 0555 ) );
		$this->undo[] = static fn() => chmod( ABSPATH, $mode );
		clearstatcache();
		self::assertSame( array( 'not_writable', array() ), self::stop() );
	}

	/** A copy without one of them would not run. */
	#[TestWith( array( 'wp-content', 0 ) )]
	#[TestWith( array( 'wp-content', 0444 ) )]
	#[TestWith( array( 'wp-content/themes', 0 ) )]
	#[TestWith( array( 'wp-content/uploads', 0 ) )]
	#[TestWith( array( 'wp-includes', 0300 ) )]
	public function testAMainFolderThatDoesNotReadGetsNoCopy( string $folder, int $mode ): void {
		if ( function_exists( 'posix_geteuid' ) && 0 === posix_geteuid() ) {
			self::markTestSkipped( 'The administrator of the system may read everywhere.' );
		}
		if ( ! is_dir( ABSPATH . $folder ) ) {
			$this->file( $folder . '/it-file.txt', 1 );
		}
		$was          = fileperms( ABSPATH . $folder ) & 0777;
		$this->undo[] = $open = static fn() => chmod( ABSPATH . $folder, $was );
		self::assertTrue( chmod( ABSPATH . $folder, $mode ) );
		clearstatcache();
		$said = self::stop();
		$open();
		clearstatcache();
		self::assertSame( array( 'unread', array( 'folder' => rawurlencode( $folder ) ) ), $said );
	}

	/** One that leads nowhere, and one to a place no copy takes. */
	public function testWithoutWhatWordPressIsMadeOfThereIsNoCopy(): void {
		$this->undo[] = $back = static function (): void {
			if ( is_link( ABSPATH . 'wp-admin' ) ) {
				unlink( ABSPATH . 'wp-admin' );
			}
			if ( is_dir( ABSPATH . 'it-admin' ) ) {
				rename( ABSPATH . 'it-admin', ABSPATH . 'wp-admin' );
			}
		};
		self::assertTrue( rename( ABSPATH . 'wp-admin', ABSPATH . 'it-admin' ) );
		foreach ( array( ABSPATH . 'nowhere', ABSPATH . 'it-admin' ) as $to ) {
			self::assertTrue( symlink( $to, ABSPATH . 'wp-admin' ) );
			clearstatcache( true );
			self::assertSame( array( 'unread', array( 'folder' => 'wp-admin' ) ), self::stop(), $to );
			unlink( ABSPATH . 'wp-admin' );
		}
		$back();
		clearstatcache( true );
		self::assertTrue( self::check()['done'] );
	}

	public function testATableOfAnotherKindGetsNoCopy(): void {
		$table = AB_MCP_IT_Sites::table( 'a', 'ab_it_memory' );
		$this->sql( "CREATE TABLE `$table` ( id INT ) ENGINE=MEMORY", "DROP TABLE `$table`" );
		self::assertSame( array( 'engine', array( 'table' => $table ) ), self::stop() );
	}

	#[TestWith( array( 'users' ) )]
	#[TestWith( array( 'usermeta' ) )]
	#[TestWith( array( 'users', 'another_db.wp_users' ) )]
	#[TestWith( array( 'usermeta', 'another_db.wp_usermeta' ) )]
	public function testTheUsersOfAnotherSiteAreNotCopied( string $table, string $is = '' ): void {
		global $wpdb;
		$own          = $wpdb->$table;
		$this->undo[] = static function () use ( $table, $own ): void {
			$GLOBALS['wpdb']->$table = $own;
		};
		$wpdb->$table = '' === $is ? AB_MCP_IT_Sites::table( 'b', $table ) : $is;
		self::assertSame( array( 'shared_users', array() ), self::stop() );
	}

	/** Without transactions no pair of both sites is ever made. */
	public function testWhereThePairsKeepNoTransactionsThereIsNoCopy(): void {
		$table = \AB_MCP_Sync_Schema::table( 'pairs' );
		$this->sql( "ALTER TABLE `$table` ENGINE=MyISAM", "ALTER TABLE `$table` ENGINE=InnoDB" );
		self::assertSame( array( 'engine', array( 'table' => $table ) ), self::stop() );
	}

	public function testTablesThatDoNotReadGetNoCopy(): void {
		$this->filter( 'query', static fn( string $sql ): string => false !== strpos( $sql, 'information_schema' ) ? 'This is no statement' : $sql );
		self::assertSame( array( 'unread', array() ), self::stop() );
	}

	public function testTheTablesOfAnotherInstallationAreNotCounted(): void {
		$before = self::check()['at']['tables'];
		self::assertGreaterThan( 0, $before );
		foreach ( array( 'options', 'posts', 'term_taxonomy', 'orders' ) as $table ) {
			$table = AB_MCP_IT_Sites::table( 'a', 'shop_' . $table );
			$this->sql( "CREATE TABLE `$table` ( id INT PRIMARY KEY ) ENGINE=MEMORY", "DROP TABLE `$table`" );
		}
		self::assertSame( $before, self::check()['at']['tables'] );
	}

	public function testTheFreeSpaceHoldsTheCopyAndAReserve(): void {
		$at    = self::check()['at'];
		$need  = $at['bytes'] + $at['tables'];
		$this->disk->tree = array( '' => array( 'big' => 10 * 1024 ** 3 ) );
		$large            = 10 * 1024 ** 3 + $at['tables'];
		$cases            = array(
			array( null, $need + 500 * 1024 ** 2 ),
			array( $this->disk->tree, $large + (int) ceil( $large * 0.2 ) ),
		);
		foreach ( $cases as list( $tree, $needed ) ) {
			$this->disk->tree = $tree;
			$this->disk->free = $needed;
			self::assertSame( array( '', $needed ), array( self::check()['code'], self::check()['at']['free'] ) );
			$this->disk->free = $needed - 1;
			self::assertSame( array( 'disk', array( 'need' => $needed, 'free' => $needed - 1 ) ), self::stop() );
		}
		$this->disk->free = null;
		self::assertSame( array( true, null ), array( self::check()['done'], self::check()['at']['free'] ) );
	}

	public function testASiteThatDoesNotReachItselfGetsNoCopy(): void {
		$this->file( '.maintenance', 0, '<?php $upgrading = ' . time() . ';' );
		self::assertSame( array( 'self', array() ), self::stop() );
		$this->filter( 'pre_http_request', static fn() => new \WP_Error( 'http_request_failed', 'Nothing answers.' ) );
		self::assertSame( array( 'self', array() ), self::stop() );
	}

	/** What the check asks of this site beside its front page, as it asks for it: once, and for the word of the check that runs. */
	public function testWhatAsksForTheFrontPageAnswersOnlyTheCheckThatRunsAndOnlyOnce(): void {
		$asks = static function ( string $word ): array {
			$said = wp_remote_get( self::LIVE . '/index.php?rest_route=/alphabridge/v1/own-copy-asks' . $word, array( 'timeout' => 60 ) );
			return array( wp_remote_retrieve_response_code( $said ), json_decode( (string) wp_remote_retrieve_body( $said ), true )['code'] ?? 'front' );
		};
		$name         = sprintf( \AB_MCP_Own_Copy_Asks::WORD, hash( 'sha256', 'the word' ) );
		$this->undo[] = static fn() => delete_transient( $name );
		$none         = array( 404, 'rest_no_route' );
		self::assertSame( array( $none, $none ), array( $asks( '' ), $asks( '&word=' . str_repeat( 'a', 32 ) ) ) );
		set_transient( $name, 1, 60 );
		self::assertSame( array( $none, $none, array( 200, 'front' ), $none ), array( $asks( '' ), $asks( '&word=another' ), $asks( '&word=the%20word' ), $asks( '&word=the%20word' ) ) );
	}

	/** One try that fails is none yet. */
	public function testWhereThisSiteDoesNotAnswerItselfWhileItAnswersThereIsNoCopy(): void {
		$fails = 1;
		$this->filter( 'pre_http_request', static function ( $answer, $args, $url ) use ( &$fails ) {
			return 0 === strpos( $url, self::LIVE . '/' ) && false !== strpos( $url, '/own-copy-asks' ) && $fails-- > 0 ? new \WP_Error( 'http_request_failed', 'Nothing answers.' ) : $answer;
		} );
		self::assertTrue( self::check()['done'] );
		$fails = 2;
		self::assertSame( array( 'processes', array() ), self::stop() );
		self::assertSame( '0', $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM {$GLOBALS['wpdb']->options} WHERE option_name LIKE '%own\\_copy\\_word%'" ) ); // phpcs:ignore WordPress.DB -- a statement of this file.
	}

	public function testASiteWhoseNameLeadsToALocalAddressGetsNoCopyAsNoneCouldReport(): void {
		$this->filter( 'ab_mcp_outbound_addresses', static fn(): array => array( '127.0.0.1' ) );
		self::assertSame( array( 'self', array() ), self::stop() );
	}

	/* -------------------------------------------------------- the name */

	/** A plugin of site A that answers every address this pattern fits, as a page no post stands for. */
	private function serves( string $pattern ): void {
		$this->file( 'wp-content/mu-plugins/ab-it-serves.php', 0, "<?php\nif ( 1 === preg_match( '$pattern', (string) ( \$_SERVER['REQUEST_URI'] ?? '' ) ) ) {\n\techo 'A page of a plugin.';\n\texit;\n}\n" );
	}

	public function testANameAPluginAnswersToIsNotTakenAndTheOrderGoesOnWithTheNext(): void {
		$this->serves( '#^/staging(-2)?/#' );
		$this->undo[] = static function (): void {
			$GLOBALS['wpdb']->delete( $GLOBALS['wpdb']->options, array( 'option_name' => Copy::OPTION ) );
			wp_cache_flush();
		};
		self::assertSame( 'running', Copy::begin()['state'] );
		self::assertSame( 'staging', Copy::state()['name'] );
		self::assertSame( array( 'state' => 'stopped', 'code' => 'no_worker' ), Copy::go_on( Copy::state()['id'], array( 'check' => array( Check::class, 'run' ) ) ) );
		$order = Copy::state();
		self::assertSame( array( 'prepare', 'staging-3', self::LIVE . '/staging-3' ), array( $order['step'], $order['name'], $order['url'] ) );
	}

	public function testAfterFiveNamesItStops(): void {
		$this->serves( '#^/staging#' );
		$asked = array();
		$this->filter( 'http_request_args', static function ( $args, $url ) use ( &$asked ) {
			$asked[ substr( $url, strlen( self::LIVE ) ) ] = true;
			return $args;
		} );
		self::assertSame( array( 'name_taken', array() ), self::stop() );
		self::assertSame( array( '/staging/', '/staging-2/', '/staging-3/', '/staging-4/', '/staging-5/' ), array_values( array_filter( array_keys( $asked ), static fn( $path ) => 0 === strpos( $path, '/staging' ) && false === strpos( $path, '//' ) ) ) );
	}

	public function testANameThatWasTakenSinceIsNotKept(): void {
		$this->file( 'staging/file.txt', 1 );
		self::assertSame( 'staging-2', self::check()['at']['name'] );
	}

	/* ------------------------------------------------------- nothing left */

	public function testNothingIsLeftBehind(): void {
		$site  = new \ReflectionMethod( OwnCopyPlaceTest::class, 'site' );
		$names = static fn(): array => array_map( static fn( $file ): array => array( $file->getPathname(), $file->getMTime() ), iterator_to_array( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( ABSPATH, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::SELF_FIRST ), false ) );
		$before = array( $site->invoke( null ), $names(), glob( dirname( ABSPATH ) . '/*' ) );
		self::assertTrue( self::check()['done'] );
		self::assertSame( $before, array( $site->invoke( null ), $names(), glob( dirname( ABSPATH ) . '/*' ) ) );
	}
}
