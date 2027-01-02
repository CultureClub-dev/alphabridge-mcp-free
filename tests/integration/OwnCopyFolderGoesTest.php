<?php
/**
 * The folder of a staging copy this site made of itself goes with it
 * (AB_MCP_Own_Copy::remove(), AB_MCP_Own_Copy_Remove, AB_MCP_Own_Copy_Dir), on
 * real folders, a real database and over HTTP: first nobody comes into the
 * copy any more, then its files go, then its tables, and its wp-config.php with
 * the folder last, whatever request ends where. Nothing goes that is not
 * proved to be of this copy, and nothing outside its folder, whatever links
 * lie in it.
 *
 * After every case each file of this site is as it was (OwnCopyFolder), and so
 * is each table that is none of a copy.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Process;
use AB_MCP_IT_Sites;
use AB_MCP_Own_Copy as Copy;
use AB_MCP_Own_Copy_Config as Config;
use AB_MCP_Own_Copy_Db as Db;
use AB_MCP_Own_Copy_Dir as Dir;
use AB_MCP_Own_Copy_Files as Files;
use AB_MCP_Own_Copy_Remove as Remove;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use RuntimeException;

require_once __DIR__ . '/support/trait-own-copy-folder.php';
require_once AB_MCP_DIR . 'includes/copy/class-own-copy-files.php';
require_once AB_MCP_DIR . 'includes/copy/class-own-copy-remove.php';

final class OwnCopyFolderGoesTest extends TestCase {

	use OwnCopyFolder {
		setUp as private stands;
		tearDown as private falls;
	}

	/** The id of somebody else's order. */
	private const OTHER = '0123456789abcdef0123456789abcdef';

	private const GONE = array( 'state' => 'gone', 'code' => '', 'left' => array(), 'table' => '' );

	/** What lies in a small copy. */
	private const SOME = array(
		'index.php'                               => '<?php echo "a page of the copy";',
		'wp-load.php'                             => '<?php require __DIR__ . "/wp-config.php";',
		'wp-settings.php'                         => '<?php echo "WordPress loads";',
		'.htaccess'                               => '# the rules',
		'wp-admin/install.php'                    => '<?php require dirname( __DIR__ ) . "/wp-load.php"; echo "Welcome to the famous setup";',
		'wp-admin/includes/file.php'              => '<?php',
		'wp-includes/version.php'                 => '<?php',
		'wp-content/uploads/private/.htaccess'    => 'Require all denied',
		'wp-content/uploads/private/bill.txt'     => 'for nobody',
		'wp-content/uploads/private/a/bill-2.txt' => 'for nobody',
		'wp-content/plugins/it/it.php'            => '<?php',
		'wp-content/plugins/it/wp-config.php'     => '<?php // a file of a plugin',
		'landing/index.php'                       => '<?php require "../wp-blog-header.php";',
	);

	/** @var array All tables but those of a copy, before the case. */
	private $site = array();

	protected function setUp(): void {
		// Where files go for good, it is the folder made for these cases.
		self::assertSame( realpath( AB_MCP_IT_Sites::docroot( 'a' ) ), realpath( ABSPATH ) );
		self::assertFileExists( ABSPATH . 'wp-load.php' );
		self::assertStringStartsWith( realpath( (string) getenv( 'AB_IT_ROOT' ) ) . '/', realpath( ABSPATH ) );
		$this->stands();
		$this->site = self::tables();
	}

	protected function tearDown(): void {
		$this->falls();
		self::assertSame( $this->site, self::tables(), 'the tables of this site are as they were' );
	}

	/* ------------------------------------------------------------ helpers */

	/** The copy is done and open to everybody, with these files in its folder. */
	private static function there( array $files = self::SOME, bool $rows = false ): array {
		$rows ? self::at_config_with_rows() : self::at_config();
		self::made();
		self::opens();
		self::lies( 'staging', $files );
		return Copy::state();
	}

	/** The order goes on to its end, and its copy is open to everybody. */
	private static function opens( ?callable $files = null ): void {
		$done = static fn(): array => array( 'done' => true, 'at' => array(), 'code' => '' );
		$open = static fn( array $order ): array => array( 'done' => true, 'at' => array(), 'code' => Config::open( $order ) );
		for ( $n = 0, $said = array( 'state' => 'running' ); 'running' === $said['state'] && $n < 20; $n++ ) {
			$said = Copy::go_on( Copy::state()['id'], array( 'files' => $files ?? $done, 'report' => $done, 'state' => $done, 'open' => $open ), 0 );
		}
		self::assertSame( array( 'state' => 'done', 'code' => '' ), $said );
	}

	/** Files below the folder of WordPress, each in the folders it needs. */
	private static function lies( string $in, array $files ): void {
		foreach ( $files as $path => $text ) {
			$at = ABSPATH . $in . '/' . $path;
			is_dir( dirname( $at ) ) || mkdir( dirname( $at ), 0755, true );
			self::assertNotFalse( file_put_contents( $at, $text ) );
		}
	}

	/** A folder or file beside the copy that goes with the case. */
	private function beside( string $name ): string {
		self::assertFalse( file_exists( ABSPATH . $name ) || is_link( ABSPATH . $name ), $name );
		$this->undo[] = static fn() => AB_MCP_IT_Process::remove_tree( ABSPATH . $name );
		return ABSPATH . $name;
	}

	/** Files of this site for the case; what they are like, as is(). */
	private function live_files( string $name, array $files ): array {
		$this->beside( $name );
		self::lies( $name, $files );
		foreach ( array_keys( $files ) as $n => $path ) {
			touch( ABSPATH . "$name/$path", 1700000000 + $n );
			chmod( ABSPATH . "$name/$path", 0640 );
		}
		return self::is( ABSPATH . $name );
	}

	/** Every folder, link and file below a place, each by its rights, a file by its bytes and its time too. */
	private static function is( string $dir ): array {
		clearstatcache();
		$all = array( '' => is_link( $dir ) ? readlink( $dir ) : decoct( (int) @fileperms( $dir ) ) . ( is_file( $dir ) ? ' ' . filemtime( $dir ) . ' ' . sha1_file( $dir ) : '' ) );
		foreach ( is_dir( $dir ) && ! is_link( $dir ) ? array_diff( (array) scandir( $dir ), array( '.', '..' ) ) : array() as $name ) {
			foreach ( self::is( "$dir/$name" ) as $path => $is ) {
				$all[ "/$name$path" ] = $is;
			}
		}
		return $all;
	}

	/** Every table of the database that is none of a copy: how it is made and its checksum; the options of site A without the row of the order. */
	private static function tables(): array {
		global $wpdb;
		$all = array();
		foreach ( self::names( '' ) as $table ) {
			if ( 0 !== strpos( $table, 'abs' ) ) {
				$all[ $table ] = array( preg_replace( '/ AUTO_INCREMENT=\d+/', '', (string) $wpdb->get_row( "SHOW CREATE TABLE `$table`", ARRAY_N )[1] ), $wpdb->options === $table ? '' : $wpdb->get_row( "CHECKSUM TABLE `$table`", ARRAY_N )[1] ); // phpcs:ignore WordPress.DB -- a name of the list.
			}
		}
		$all[ $wpdb->options ][1] = sha1( serialize( array_values( array_filter( AB_MCP_IT_Sites::rows( 'a', 'options' ), static fn( array $row ): bool => Copy::OPTION !== $row['option_name'] ) ) ) );
		return $all;
	}

	private static function remove(): array {
		return Copy::remove( Copy::state()['id'] );
	}

	/** remove() in a request that has so many seconds left. */
	private static function remove_in( float $seconds = 0.0 ): array {
		$id = Copy::state()['id'];
		return array_merge( self::GONE, ( new ReflectionMethod( Copy::class, 'alone' ) )->invoke( null, static fn() => ( new ReflectionMethod( Copy::class, 'takes_away' ) )->invoke( null, $id, microtime( true ) + $seconds ) ) );
	}

	/** The order as if it had been stored so. */
	private static function put( array $values ): void {
		$row = (string) json_encode( array_merge( Copy::state(), $values ) );
		self::assertSame( 1, $GLOBALS['wpdb']->update( $GLOBALS['wpdb']->options, array( 'option_value' => $row ), array( 'option_name' => Copy::OPTION ) ) );
	}

	/** Its copy goes, and the order stands at this step. */
	private static function at_step( string $step ): void {
		self::put( array( 'state' => 'going', 'from' => 'open', 'step' => $step, 'at' => array() ) );
	}

	/** The answer of remove(): state, code and what is left alone, readable. */
	private static function says( array $said ): array {
		return array( $said['state'], $said['code'], array_map( 'rawurldecode', $said['left'] ) );
	}

	/** The wp-config.php of the copy with something else in it. */
	private static function edited( array $with, string $in = 'staging' ): void {
		$file = ABSPATH . $in . '/wp-config.php';
		$text = (string) file_get_contents( $file );
		self::assertNotSame( $text, strtr( $text, $with ) );
		file_put_contents( $file, strtr( $text, $with ) );
	}

	/** What takes the badge out of a wp-config.php. */
	private static function no_badge( array $order ): array {
		return array( "define( '" . Dir::MARK . "', '{$order['id']}' );\n" => '' );
	}

	/** No trace of the copy. */
	private static function assertGone(): void {
		clearstatcache();
		self::assertFalse( file_exists( self::folder() ) || is_link( self::folder() ) );
		self::assertSame( array( array(), null ), array( self::names( 'abs' ), Copy::state() ) );
	}

	/** Whether everything is as before anything of the copy went. */
	private static function all_of_it(): array {
		return array( self::is( self::folder() ), self::names( 'abs' ), array_diff_key( (array) Copy::state(), array( 'rev' => 0 ) ) );
	}

	/** The statements that remove a table see this first. */
	private function before_a_table_goes( callable $look ): void {
		$this->filter( 'query', static function ( string $sql ) use ( $look ): string {
			if ( 1 === preg_match( '/^(?:PREPARE .*)?DROP (?:TABLE|VIEW)/', $sql ) || false !== strpos( $sql, 'DROP TABLE IF EXISTS `abs' ) ) {
				$look( $sql );
			}
			return $sql;
		} );
	}

	/* ------------------------------------------- nobody comes in, it goes */

	/** All files of this site are in the copy, and a visitor comes between any two pieces. */
	public function testAWholeCopyGoesAndNobodySeesAPageOfItMeanwhile(): void {
		self::at_config_with_rows();
		self::made();
		self::opens( array( Files::class, 'run' ) );
		self::assertGreaterThan( 4000, Copy::state()['figures']['files']['files'] );
		self::lies( 'staging', array( 'it-note.txt' => 'a note', 'wp-content/mu-plugins/it-probe.php' => (string) file_get_contents( __DIR__ . '/support/own-copy-probe.php' ) ) );
		self::assertStringContainsString( '</html>', self::ask( '/index.php' )['body'], 'the copy is open' );
		self::assertSame( 'a note', self::ask( '/it-note.txt' )['body'] );
		$live = static fn(): array => array_map( static fn( string $path ): array => array( wp_remote_retrieve_response_code( $said = wp_remote_get( self::address() . $path, array( 'timeout' => 60, 'redirection' => 0 ) ) ), strlen( (string) wp_remote_retrieve_body( $said ) ) ), array( '/', '/wp-login.php' ) );
		$was  = $live();
		self::assertSame( array( 200, 200 ), array_column( $was, 0 ) );
		// What this site stores of itself as it is first asked is no change of the copy that goes.
		wp_remote_get( self::address() . '/it-none/index.php', array( 'timeout' => 60 ) );
		wp_cache_flush();
		$this->site = self::tables();
		$said  = self::remove_in();
		$steps = array();
		for ( $n = 0; 'gone' !== $said['state']; $n++ ) {
			self::assertSame( array( 'going', '' ), array_slice( self::says( $said ), 0, 2 ) );
			self::assertLessThan( 300, $n );
			$steps[ Copy::state()['step'] ] = true;
			foreach ( array( '/index.php', '/wp-login.php', '/wp-admin/install.php' ) as $path ) {
				$its = self::ask( $path );
				clearstatcache();
				if ( is_file( self::folder( $path ) ) ) {
					self::assertSame( array( 503, '', 'closed' ), array( $its['status'], $its['body'], $its['headers'][ strtolower( Config::HEADER ) ] ?? '' ), "$n $path" );
					continue;
				}
				// It is gone, so this site answers for that address.
				self::assertContains( $its['status'], array( 301, 302, 404 ), "$n $path" );
				self::assertArrayNotHasKey( strtolower( Config::SIGN ), $its['headers'] );
				self::assertDoesNotMatchRegularExpression( '#/wp-admin/install\.php\z#', (string) ( $its['headers']['location'] ?? '' ), "$n $path" );
				self::assertStringNotContainsString( 'Fatal error', $its['body'], "$n $path" );
			}
			self::assertContains( self::ask( '/it-note.txt' )['status'], array( 200, 301, 404 ) );
			0 === $n % 10 && self::assertSame( $was, $live(), 'this site answers as before' );
			$said = self::remove_in( 0.2 );
		}
		// How many pieces it takes is the speed of the server; a visitor came while the folder was going.
		self::assertTrue( isset( $steps['folder'] ) );
		self::assertGone();
		self::assertSame( $was, $live() );
	}

	/** One thing a request, as its time is over when it begins; every second one dies before it stores what it did. */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testEachRequestTakesOneThingAndOneThatDiesLosesNothing( bool $dies ): void {
		self::there();
		$dead = false;
		$this->filter( 'query', static function ( string $sql ) use ( &$dead, $dies ): string {
			if ( $dies && 1 === preg_match( '/^(?:UPDATE|DELETE FROM) .*' . Copy::OPTION . '\b/s', $sql ) ) {
				$dead = ! $dead;
				if ( $dead ) {
					throw new RuntimeException( 'The request ends here.' );
				}
			}
			return $sql;
		} );
		$all    = self::is( self::folder() );
		$closed = null;
		$order  = array();
		for ( $n = 0, $said = array( 'state' => '' ); 'gone' !== $said['state']; $n++ ) {
			self::assertLessThan( 200, $n );
			$had = is_dir( self::folder() ) ? self::is( self::folder() ) : array();
			$own = self::names( 'abs' );
			try {
				$said = self::remove_in();
				self::assertSame( array( '', array() ), array( $said['code'], $said['left'] ) );
			} catch ( RuntimeException $e ) {
				self::assertSame( 'The request ends here.', $e->getMessage() );
			}
			clearstatcache();
			$has    = is_dir( self::folder() ) ? self::is( self::folder() ) : array();
			$went   = array_keys( array_diff_key( $had, $has ) );
			$tables = count( $own ) - count( self::names( 'abs' ) );
			if ( array( '', '/wp-config.php' ) === $went || array( '/wp-config.php', '' ) === $went ) {
				$went = array( 'the last two' );
			}
			self::assertLessThanOrEqual( 1, count( $went ) + $tables, implode( ', ', $went ) );
			$order = array_merge( $order, $went );
			if ( $had !== $has && array() === $went ) {
				// The one change that removes nothing is the first: it is shut.
				self::assertNull( $closed );
				$closed = (string) file_get_contents( self::folder( '/wp-config.php' ) );
			}
			self::assertTrue( array() === $order || null !== $closed, 'nothing goes before it is shut' );
			if ( array() !== $has && null !== $closed ) {
				self::assertSame( $closed, file_get_contents( self::folder( '/wp-config.php' ) ) );
			}
			if ( $tables > 0 ) {
				self::assertSame( array( '', '/wp-config.php' ), array_keys( $has ), 'no table goes before the files' );
			}
			if ( isset( $has['/wp-content/uploads/private/bill.txt'] ) || isset( $has['/wp-content/uploads/private/a/bill-2.txt'] ) ) {
				self::assertArrayHasKey( '/wp-content/uploads/private/.htaccess', $has, 'what protects a folder stays the longest in it' );
			}
		}
		self::assertSame( count( $all ) - 1, count( $order ), 'each thing once' );
		self::assertSame( array( '/index.php', '/wp-settings.php', '/wp-admin/install.php', '/wp-admin/includes/file.php', '/wp-admin/includes', '/wp-admin' ), array_slice( $order, 0, 6 ) );
		self::assertSame( array( '/wp-load.php', '/.htaccess', 'the last two' ), array_slice( $order, -3 ) );
		self::assertGone();
	}

	public function testTheClosedCopyAnswersAsTheGuardAndNamesNoPassword(): void {
		self::at_config();
		self::made();
		$guard = self::ask( '/wp-config.php' );
		self::assertSame( array( 503, '' ), array( $guard['status'], $guard['body'] ) );
		$order = Copy::state();
		self::opens();
		chmod( self::folder( '/wp-config.php' ), 0440 );
		self::assertSame( 'going', self::remove_in()['state'] );
		$text = (string) file_get_contents( self::folder( '/wp-config.php' ) );
		foreach ( array( 'DB_PASSWORD', 'DB_USER', 'DB_NAME', 'table_prefix', 'wp-settings' ) as $word ) {
			self::assertStringNotContainsString( $word, $text );
		}
		self::assertSame( 0440, fileperms( self::folder( '/wp-config.php' ) ) & 0777 );
		self::assertStringContainsString( "\n// prefix: abs1_\n// of: {$order['of']}\n", $text );
		self::assertTrue( Dir::marked( self::folder() ), 'it is still known as a copy' );
		self::assertTrue( ( new Dir( $order ) )->owns() );
		$same = static fn( array $said ): array => array_diff_key( $said['headers'], array( 'date' => 0 ) );
		foreach ( array( array(), array( Config::HEADER => Config::key( $order ) ) ) as $headers ) {
			$said = self::ask( '/wp-config.php', $headers );
			self::assertSame( array( 503, '', $same( $guard ) ), array( $said['status'], $said['body'], $same( $said ) ) );
		}
	}

	/** A copy that was never finished is shut already; its file stays as it is until it goes. */
	public function testWhereTheGuardStillStandsNothingIsWritten(): void {
		self::at_config();
		self::made();
		self::lies( 'staging', array( 'index.php' => 'x', 'a/b.txt' => 'y' ) );
		$is = self::is( self::folder( '/wp-config.php' ) );
		for ( $n = 0, $said = array( 'state' => '' ); 'gone' !== $said['state']; $n++ ) {
			self::assertLessThan( 50, $n );
			$said = self::remove_in();
			clearstatcache();
			'gone' === $said['state'] || self::assertSame( $is, self::is( self::folder( '/wp-config.php' ) ) );
		}
		self::assertSame( self::GONE, $said );
		self::assertGone();
	}

	/** An order that stopped as it made the folder, before the wp-config.php. */
	public function testAFolderThatWasOnlyBegunGoes(): void {
		$order = self::at_config();
		mkdir( self::folder() );
		touch( self::folder( '/.ab-mcp-' . $order['id'] . '-' . str_repeat( 'a', 32 ) . '.php' ) );
		self::assertSame( self::GONE, self::remove() );
		self::assertGone();
	}

	/** The password in the wp-config.php of the copy is not that of the database any more, so it does not connect. */
	public function testACopyThatDoesNotConnectAnyMoreGoes(): void {
		self::there();
		file_put_contents( self::folder( '/wp-config.php' ), preg_replace( "/define\\( 'DB_PASSWORD', .*/", "define( 'DB_PASSWORD', 'of before' );", (string) file_get_contents( self::folder( '/wp-config.php' ) ) ) );
		self::assertSame( self::GONE, self::remove() );
		self::assertGone();
	}

	/** A request of the copy that began before it was shut writes a file and makes a table once all others are gone. */
	#[TestWith( array( 'tables' ) )]
	#[TestWith( array( 'end' ) )]
	public function testWhatARequestThatBeganBeforeLeavesGoesToo( string $step ): void {
		self::there();
		for ( $n = 0; $step !== Copy::state()['step']; $n++ ) {
			self::assertLessThan( 50, $n );
			self::assertSame( 'going', self::remove_in()['state'] );
		}
		self::lies( 'staging', array( 'wp-content/uploads/2026/late.txt' => 'late' ) );
		'tables' === $step && self::sql( 'CREATE TABLE abs1_late ( id INT NOT NULL PRIMARY KEY )' );
		$this->before_a_table_goes( static fn() => self::assertSame( array( '', '/wp-config.php' ), array_keys( self::is( self::folder() ) ) ) );
		self::assertSame( self::GONE, self::remove() );
		self::assertGone();
	}

	/** The folder was away as its turn came, and is there again, open, before a table went. */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testAFolderThatComesBackIsShutAndGoesBeforeTheTables( bool $whole ): void {
		self::there( self::SOME, true );
		$away = $this->beside( 'it-away' );
		rename( self::folder(), $away );
		// Another name for it, and it would be shut there.
		rename( $away . '/wp-config.php', $away . '/it-config.txt' );
		for ( $n = 0; 'tables' !== Copy::state()['step']; $n++ ) {
			self::assertLessThan( 50, $n );
			self::assertSame( array( 'going', '', array() ), self::says( self::remove_in() ) );
		}
		$all = self::names( 'abs' );
		rename( $away . '/it-config.txt', $away . '/wp-config.php' );
		rename( $away, self::folder() );
		if ( ! $whole ) {
			AB_MCP_IT_Process::remove_tree( self::folder( '/wp-admin' ) );
		}
		$seen = 0;
		$this->before_a_table_goes( static function () use ( &$seen ): void {
			++$seen;
			self::assertSame( array( '', '/wp-config.php' ), array_keys( self::is( self::folder() ) ) );
			self::assertStringStartsWith( Remove::GONE, (string) file_get_contents( self::folder( '/wp-config.php' ) ) );
		} );
		self::assertSame( array( 'going', '', array() ), self::says( self::remove_in() ) );
		self::assertSame( $all, self::names( 'abs' ), 'a file goes first' );
		self::assertSame( self::GONE, self::remove() );
		self::assertGreaterThanOrEqual( count( $all ), $seen );
		self::assertGone();
	}

	/** A request ended between the wp-config.php and the folder. */
	public function testAnEmptyFolderAtTheEndGoesAndOneWithSomethingInItStays(): void {
		self::there( array() );
		self::at_step( 'end' );
		unlink( self::folder( '/wp-config.php' ) );
		file_put_contents( self::folder( '/somebody.txt' ), 'else' );
		self::assertSame( array( 'gone', '', array( 'foreign:staging' ) ), self::says( self::remove() ) );
		self::assertSame( 'else', file_get_contents( self::folder( '/somebody.txt' ) ) );
		unlink( self::folder( '/somebody.txt' ) );
		rmdir( self::folder() );
		foreach ( self::names( 'abs' ) as $table ) {
			self::sql( "DROP TABLE `$table`" );
		}
		self::there( array() );
		self::at_step( 'end' );
		unlink( self::folder( '/wp-config.php' ) );
		self::assertSame( self::GONE, self::remove() );
		self::assertFileDoesNotExist( self::folder() );
	}

	/** PHP may not remove the folder itself: then its wp-config.php stays too, shut, and it is known the next time. */
	public function testWhereTheFolderItselfCannotGoItStaysShut(): void {
		if ( 0 === posix_geteuid() ) {
			self::markTestSkipped( 'Root may everything.' );
		}
		self::there();
		$rights       = fileperms( ABSPATH ) & 0777;
		$this->undo[] = static fn() => chmod( ABSPATH, $rights );
		chmod( ABSPATH, 0555 );
		self::assertSame( array( 'going', 'stays', array( 'stuck:staging' ) ), self::says( self::remove() ) );
		self::assertSame( array( '', '/wp-config.php' ), array_keys( self::is( self::folder() ) ) );
		self::assertSame( 503, self::ask( '/wp-config.php' )['status'] );
		unlink( self::folder( '/wp-config.php' ) );
		chmod( ABSPATH, $rights );
		self::assertSame( self::GONE, self::remove() );
		self::assertGone();
	}

	/* ------------------------------------------------------------ links */

	/** A link goes itself. What it leads to, on this site or outside, stays in bytes, time and rights, and so does a file that has a second name in the copy. */
	public function testALinkGoesAndWhatItLeadsToStays(): void {
		$live    = $this->live_files( 'it-uploads', array( '2026/a.jpg' => 'a picture', 'b.txt' => 'b', '.htaccess' => '# rules' ) );
		$outside = dirname( ABSPATH ) . '/it-outside';
		self::assertFileDoesNotExist( $outside );
		mkdir( $outside );
		$this->undo[] = static fn() => AB_MCP_IT_Process::remove_tree( $outside );
		file_put_contents( $outside . '/c.txt', 'c' );
		$its = self::is( $outside );
		self::there();
		symlink( ABSPATH . 'it-uploads', self::folder( '/wp-content/uploads/live' ) );
		symlink( '../../../it-uploads/2026', self::folder( '/wp-content/uploads/a-year' ) );
		symlink( ABSPATH . 'it-uploads/b.txt', self::folder( '/b.txt' ) );
		symlink( ABSPATH . 'it-uploads', self::folder( '/it-uploads' ) );
		symlink( $outside, self::folder( '/wp-content/outside' ) );
		symlink( '..', self::folder( '/up' ) );
		symlink( ABSPATH . 'it-none', self::folder( '/wp-content/nowhere' ) );
		symlink( ABSPATH . 'it-uploads/.htaccess', self::folder( '/wp-includes/.htaccess' ) );
		link( ABSPATH . 'it-uploads/2026/a.jpg', self::folder( '/wp-content/uploads/a.jpg' ) );
		self::assertSame( self::GONE, self::remove() );
		self::assertGone();
		self::assertSame( array( $live, $its ), array( self::is( ABSPATH . 'it-uploads' ), self::is( $outside ) ) );
	}

	/** Between two pieces a folder becomes a link to this site, one on the way to what is there. */
	public function testAFolderThatBecomesALinkBetweenTwoPiecesIsNotFollowed(): void {
		$live = $this->live_files( 'it-uploads', array( 'private/bill.txt' => 'of this site', 'private/a/bill-2.txt' => 'of this site', 'b.txt' => 'b' ) );
		self::there();
		for ( $n = 0; is_file( self::folder( '/wp-content/uploads/private/a/bill-2.txt' ) ) && is_file( self::folder( '/wp-content/uploads/private/bill.txt' ) ); $n++ ) {
			self::assertLessThan( 50, $n );
			self::assertSame( 'going', self::remove_in()['state'] );
			clearstatcache();
		}
		$away = $this->beside( 'it-away' );
		rename( self::folder( '/wp-content/uploads' ), $away );
		symlink( ABSPATH . 'it-uploads', self::folder( '/wp-content/uploads' ) );
		self::assertSame( self::GONE, self::remove() );
		self::assertGone();
		self::assertSame( $live, self::is( ABSPATH . 'it-uploads' ) );
	}

	/** The same in the middle of a piece: it ends there, and the next one takes the link. */
	public function testAFolderThatBecomesALinkInAPieceStopsIt(): void {
		$live = $this->live_files( 'it-uploads', array( 'a.txt' => 'of this site', 'z.txt' => 'of this site' ) );
		self::there( array( 'in/a.txt' => 'a', 'in/z.txt' => 'z' ) );
		$away = $this->beside( 'it-away' );
		self::at_step( 'folder' );
		$dir  = new Dir( Copy::state() );
		$said = ( new ReflectionMethod( Copy::class, 'alone' ) )->invoke( null, static function () use ( $dir, $away ): array {
			$said = array( 'code' => '', 'gone' => 0, 'over' => false, 'left' => array_fill_keys( Dir::KINDS, array() ), 'until' => INF );
			$goes = new ReflectionMethod( Dir::class, 'goes' );
			$a    = $goes->invokeArgs( $dir, array( 'in/a.txt', &$said ) );
			rename( self::folder( '/in' ), $away );
			symlink( ABSPATH . 'it-uploads', self::folder( '/in' ) );
			$z = $goes->invokeArgs( $dir, array( 'in/z.txt', &$said ) );
			return array( 'state' => '', 'code' => '', 'seen' => array( $a, $z, $said['code'], $said['gone'] ) );
		} );
		self::assertSame( array( true, false, 'outside', 1 ), $said['seen'] );
		self::assertSame( self::GONE, self::remove() );
		self::assertSame( $live, self::is( ABSPATH . 'it-uploads' ) );
	}

	/* ------------------------------------------- what is of somebody else */

	/** What has the name of the copy and is none of it: made so, and what is left of the answer. */
	public static function others(): array {
		$folder = static function ( array $files ): callable {
			return static function () use ( $files ): void {
				AB_MCP_IT_Process::remove_tree( self::folder() );
				self::lies( 'staging', $files );
			};
		};
		$config = static fn( string $id, string $prefix, string $name = DB_NAME ): string => "<?php\ndefine( 'DB_NAME', '$name' );\ndefine( '" . Dir::MARK . "', '$id' );\n\n\$table_prefix = '$prefix';\n";
		return array(
			'a folder without a wp-config.php'          => array( $folder( array( 'index.html' => 'mine', 'a/b.txt' => 'mine' ) ) ),
			'another site'                              => array( $folder( array( 'index.php' => 'mine', 'wp-config.php' => "<?php\ndefine('DB_NAME', 'mine');\n\$table_prefix = 'wp_';\n" ) ) ),
			'another site with the same prefix'         => array( $folder( array( 'index.php' => 'mine', 'wp-config.php' => "<?php\ndefine('DB_NAME', 'mine');\n\$table_prefix = 'abs1_';\n" ) ) ),
			'the copy of another order'                 => array( $folder( array( 'index.php' => 'x', 'wp-config.php' => $config( self::OTHER, 'abs2_' ) ) ) ),
			'the closed copy of another order'          => array( $folder( array( 'index.php' => 'x', 'wp-config.php' => Remove::GONE . "exit;\n\ndefine( '" . Dir::MARK . "', '" . self::OTHER . "' );\n// prefix: abs1_\n" ) ) ),
			'a site somebody made of the copy in place' => array( static fn() => self::edited( array( "'abs1_'" => "'mine_'" ) ) ),
			'one in place, with a database of its own'  => array( static fn() => self::edited( array( "'DB_NAME', '" . DB_NAME . "'" => "'DB_NAME', 'mine'" ) ) ),
			'one in place, with a server of its own'    => array( static fn() => self::edited( array( "'DB_HOST', '" . DB_HOST . "'" => "'DB_HOST', 'db.example.org'" ) ) ),
			'one in place, its prefix in capitals'      => array( static fn() => self::edited( array( "'abs1_'" => "'ABS1_'" ) ) ),
			'one in place, its database in capitals'    => array( static fn() => self::edited( array( "'DB_NAME', '" . DB_NAME . "'" => "'DB_NAME', '" . strtoupper( DB_NAME ) . "'" ) ) ),
			'a file'                                    => array( static function (): void {
				AB_MCP_IT_Process::remove_tree( self::folder() );
				file_put_contents( self::folder(), 'mine' );
			} ),
			'a link to a folder'                        => array( static function (): void {
				AB_MCP_IT_Process::remove_tree( self::folder() );
				symlink( ABSPATH . 'wp-includes', self::folder() );
			} ),
			'a link that leads nowhere'                 => array( static function (): void {
				AB_MCP_IT_Process::remove_tree( self::folder() );
				symlink( ABSPATH . 'it-none', self::folder() );
			} ),
		);
	}

	#[DataProvider( 'others' )]
	public function testWhatIsOfSomebodyElseIsNotTouched( callable $made ): void {
		self::there( array( 'index.php' => 'x' ), true );
		$made();
		$is = self::is( self::folder() );
		self::assertSame( array( 'gone', '', array( 'foreign:staging' ) ), self::says( self::remove() ) );
		self::assertSame( $is, self::is( self::folder() ) );
		self::assertSame( array( array(), null ), array( self::names( 'abs' ), Copy::state() ) );
	}

	/** The server of this site has no letters here, so its line is asked by itself. */
	public function testAServerInOtherLettersIsAnotherServer(): void {
		$says = static fn( string $has ): ?bool => ( new \ReflectionMethod( Remove::class, 'says' ) )->invoke( null, "<?php\ndefine( 'DB_HOST', '$has' );\n", Remove::SERVER, 'localhost:/run/A.sock', 'DB_HOST' );
		self::assertSame( array( true, false, false ), array_map( $says, array( 'localhost:/run/A.sock', 'localhost:/run/a.sock', 'LOCALHOST:/run/A.sock' ) ) );
	}

	/** What a plugin or a person writes beside it says nothing of its database: it stays a copy, and goes. */
	public function testACopyWithOtherLinesOfAPluginGoes(): void {
		self::there( self::SOME, true );
		self::edited( array( '$table_prefix' => "define( 'WP_CACHE', true ); // Added by a cache\ndefine( 'WP_DEBUG', true );\n\$table_prefix" ) );
		self::assertSame( self::GONE, self::remove() );
		self::assertGone();
	}

	/** Our own line is proof whatever signs the value has, and none where another line stands beside it. */
	#[TestWith( array( 'DATABASE', 'DB_NAME' ) )]
	#[TestWith( array( 'SERVER', 'DB_HOST' ) )]
	public function testTheLineOfTheCopyItselfIsProofWithAnySigns( string $line, string $name ): void {
		$says = static fn( string $text, string $is ): ?bool => ( new \ReflectionMethod( Remove::class, 'says' ) )->invoke( null, $text, constant( Remove::class . '::' . $line ), $is, $name );
		foreach ( array( 'plain', 'db_name', 'db_host', $name, "o'hara", 'a\\b', 'a$b', 'a"b', 'db:/run/$1\\x.sock' ) as $is ) {
			$text = "<?php\ndefine( '$name', " . var_export( $is, true ) . " );\n";
			self::assertTrue( $says( $text, $is ), $is );
			self::assertFalse( $says( "<?php\ndefine( '$name', 'mine' );\n", $is ), $is );
			self::assertNull( $says( "<?php\ndefine( '$name', 'mine' );" . substr( $text, 5 ), $is ), $is );
		}
	}

	public function testWhereItWasRemovedByHandTheRestGoes(): void {
		self::there( self::SOME, true );
		AB_MCP_IT_Process::remove_tree( self::folder() );
		self::assertSame( self::GONE, self::remove() );
		self::assertGone();
	}

	/** Somebody gave it another name, or made a second one of it: that one is shut, stays, and is named. One with a prefix of its own goes on. */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testAnotherFolderOfTheSameCopyIsShutAndStays( bool $both ): void {
		self::there( array( 'index.php' => '<?php require __DIR__ . "/wp-load.php";' ) + self::SOME, true );
		$old = $this->beside( 'it old staging' );
		$own = $this->beside( 'it-own-site' );
		foreach ( array( $old, $own ) as $to ) {
			exec( 'cp -Rp ' . escapeshellarg( self::folder() ) . ' ' . escapeshellarg( $to ), $out, $failed );
			self::assertSame( 0, $failed );
		}
		self::edited( array( "'abs1_'" => "'mine_'" ), 'it-own-site' );
		$both || AB_MCP_IT_Process::remove_tree( self::folder() );
		symlink( $own, $this->beside( 'it-link' ) );
		$was  = array( self::is( $old ), self::is( $own ) );
		$this->before_a_table_goes( static fn() => self::assertStringStartsWith( Remove::GONE, (string) file_get_contents( $old . '/wp-config.php' ) ) );
		$said = self::remove();
		self::assertSame( array( 'twin:it%20old%20staging' ), $said['left'] );
		self::assertSame( array( 'gone', '' ), array( $said['state'], $said['code'] ) );
		self::assertGone();
		self::assertSame( $was[1], self::is( $own ) );
		self::assertSame( array( '/wp-config.php' ), array_keys( array_diff_assoc( self::is( $old ), $was[0] ) ) );
		self::assertSame( array_keys( $was[0] ), array_keys( self::is( $old ) ) );
		$said = wp_remote_get( self::address() . '/it%20old%20staging/index.php', array( 'timeout' => 60 ) );
		self::assertSame( array( 503, '' ), array( wp_remote_retrieve_response_code( $said ), wp_remote_retrieve_body( $said ) ) );
	}

	/* ------------------------------------- another WordPress in the folder */

	/** Where another WordPress can lie in the folder of the copy. */
	public static function sites(): array {
		$core = array( 'wp-load.php' => 'core', 'wp-includes/version.php' => 'core', 'wp-settings.php' => 'core' );
		$in   = static fn( string $folder, array $files ): array => array_combine( array_map( static fn( string $path ): string => "$folder/$path", array_keys( $files ) ), $files );
		return array(
			'a whole one'                                => array( 'shop', $core + array( 'wp-config.php' => 'its own', 'index.php' => 'x' ) ),
			'one without its wp-config.php'              => array( 'shop', $core ),
			'its core in a folder, its settings above'   => array( 'shop', array( 'wp-config.php' => 'its own', 'index.php' => 'x', 'style.css' => 'x' ) + $in( 'wp', $core ) ),
			'its core and its settings in a folder'      => array( 'shop', array( 'index.php' => "<?php require __DIR__ . '/wp/wp-blog-header.php';", 'a.txt' => 'x' ) + $in( 'wp', $core + array( 'wp-config.php' => 'its own' ) ) ),
			'deep in the uploads'                        => array( 'wp-content/uploads/old/shop', $core + array( 'wp-config.php' => 'its own' ) ),
		);
	}

	/** It stays whole, with the folders above it, and the rest goes. Also where the tables have no badge any more. */
	#[DataProvider( 'sites' )]
	public function testAnotherWordPressInTheFolderStays( string $at, array $files ): void {
		self::there( self::SOME, true );
		self::lies( "staging/$at", $files );
		chmod( self::folder( "/$at" ), 0555 );
		$this->undo[] = static fn() => is_dir( self::folder( "/$at" ) ) && chmod( self::folder( "/$at" ), 0755 );
		$is           = self::is( self::folder( "/$at" ) );
		foreach ( array( false, true ) as $again ) {
			self::assertSame( array( 'going', 'stays', array( "site:staging/$at" ) ), self::says( self::remove() ) );
			$order = Copy::state();
			self::assertSame( array( 'end', array( 'site:' . rawurlencode( "staging/$at" ) ) ), array( $order['step'], $order['at']['names'] ) );
			self::assertSame( $is, self::is( self::folder( "/$at" ) ) );
			self::assertSame( array(), self::names( 'abs' ) );
			$rest = array_filter( array_keys( self::is( self::folder() ) ), static fn( string $path ): bool => 0 !== strpos( "$path/", "/$at/" ) && 0 !== strpos( "/$at/", "$path/" ) );
			self::assertSame( array( '/.htaccess', '/wp-config.php' ), array_values( $rest ), 'all else is gone but what protects it' );
			self::assertSame( 503, self::ask( '/wp-config.php' )['status'] );
		}
		// The person takes it away: then the rest goes, and nothing names it any more.
		chmod( self::folder( "/$at" ), 0755 );
		AB_MCP_IT_Process::remove_tree( self::folder( '/' . explode( '/', $at )[0] ) );
		self::assertSame( self::GONE, self::remove() );
		self::assertGone();
	}

	/** Without the badge the tables stay, whoever they are; the other WordPress in the folder does too. */
	public function testAnotherWordPressStaysAlsoWhereTheTablesHaveNoBadge(): void {
		self::there( self::SOME, true );
		self::lies( 'staging/shop', array( 'wp-load.php' => 'core', 'wp-includes/version.php' => 'core', 'wp-config.php' => 'its own' ) );
		self::sql( 'DROP TABLE abs1_' . Db::BADGE );
		self::sql( 'CREATE TABLE abs1_shop_options LIKE abs1_options' );
		$tables = self::names( 'abs' );
		$is     = self::is( self::folder( '/shop' ) );
		self::assertSame( array( 'going', 'stays', array( 'tables', 'site:staging/shop' ) ), self::says( self::remove() ) );
		self::assertSame( array( $tables, $is ), array( self::names( 'abs' ), self::is( self::folder( '/shop' ) ) ) );
	}

	/** The protected store of another WordPress in the folder lies beside that one, so in the folder too: it stays with it. */
	public function testTheStoreOfAnotherWordPressInTheFolderStays(): void {
		self::there( self::SOME, true );
		$store = 'ab-mcp-store/' . str_repeat( 'c', 32 );
		self::lies( 'staging/shop', array( 'wp-load.php' => 'core', 'wp-includes/version.php' => 'core', 'wp-config.php' => 'its own' ) );
		self::lies( "staging/$store", array( 'owner.json' => '{}', 'backups/one/a.php' => 'an older version' ) );
		$is = array( self::is( self::folder( '/shop' ) ), self::is( self::folder( '/ab-mcp-store' ) ) );
		self::assertSame( array( 'going', 'stays', array( 'site:staging/ab-mcp-store', 'site:staging/shop' ) ), self::says( self::remove() ) );
		self::assertSame( $is, array( self::is( self::folder( '/shop' ) ), self::is( self::folder( '/ab-mcp-store' ) ) ) );
	}

	/* ------------------------------------------ what stops it, and its names */

	/** Somebody edited its wp-config.php: without the badge it still runs on the tables of the copy, so nothing may go. */
	#[TestWith( array( 'without the badge' ) )]
	#[TestWith( array( 'with the badge of another order' ) )]
	#[TestWith( array( 'without the badge, and with a prefix that is made' ) )]
	#[TestWith( array( 'behind a link' ) )]
	public function testACopyThatIsNotKnownAnyMoreAndStillRunsOnItsTablesStopsIt( string $how ): void {
		$order = self::there( self::SOME, true );
		if ( 'behind a link' === $how ) {
			rename( self::folder(), $this->beside( 'it-away' ) );
			symlink( ABSPATH . 'it-away', self::folder() );
			// It has its own badge, and would be shut as another folder of the copy.
			self::edited( self::no_badge( $order ), 'it-away' );
		} else {
			self::edited( 'with the badge of another order' === $how ? array( "'" . $order['id'] . "'" => "'" . self::OTHER . "'" ) : self::no_badge( $order ) );
			if ( 'without the badge, and with a prefix that is made' === $how ) {
				self::edited( array( "= 'abs1_'" => "= 'abs' . '1_'" ) );
			}
		}
		$all = self::all_of_it();
		self::assertSame( array( 'done', 'not_ours', array( 'unknown:staging' ) ), self::says( self::remove() ) );
		self::assertSame( $all, self::all_of_it() );
		// And where it is found only as the tables are about to go.
		foreach ( array( 'close', 'folder', 'tables' ) as $step ) {
			self::at_step( $step );
			self::assertSame( array( 'going', 'not_ours', array( 'unknown:staging' ) ), self::says( self::remove() ) );
			self::assertSame( array( $step, array( 'unknown:staging' ) ), array( Copy::state()['step'], Copy::state()['at']['names'] ) );
			self::assertSame( array_slice( $all, 0, 2 ), array_slice( self::all_of_it(), 0, 2 ) );
		}
	}

	/** It has its badge, but its text does not say for sure which database it runs on: nothing may go. */
	#[TestWith( array( "define( 'DB_HOST', ", "define( 'DB_HOST', getenv( 'IT_NONE' ) ?: " ) )]
	#[TestWith( array( "define( 'DB_NAME', ", "define( 'DB_NAME', 'mine' );\ndefine( 'DB_NAME', " ) )]
	#[TestWith( array( "define( 'DB_HOST', ", "// define( 'DB_HOST', " ) )]
	#[TestWith( array( "\$table_prefix", "// DB_HOST is another one.\n\$table_prefix" ) )]
	#[TestWith( array( "\$table_prefix", "defined( 'DB_HOST' ) || define( 'DB_HOST', 'db.example.org' );\n\$table_prefix" ) )]
	#[TestWith( array( "\$table_prefix = 'abs1_';", "\$table_prefix = 'abs1_';\nif ( true ) { \$table_prefix = 'mine_'; }" ) )]
	public function testACopyThatDoesNotSayItsDatabaseForSureStopsIt( string $was, string $is ): void {
		self::there( self::SOME, true );
		self::edited( array( $was => $is ) );
		$all = self::all_of_it();
		self::assertSame( array( 'done', 'not_ours', array( 'unknown:staging' ) ), self::says( self::remove() ) );
		self::assertSame( $all, self::all_of_it() );
	}

	/** Somebody puts back its open wp-config.php, without the badge, in the very piece that would take the tables. */
	public function testACopyThatRunsAgainInThePieceOfTheTablesKeepsThem(): void {
		$order = self::there( self::SOME, true );
		$open  = strtr( (string) file_get_contents( self::folder( '/wp-config.php' ) ), self::no_badge( $order ) );
		self::at_step( 'tables' );
		$tables = self::names( 'abs' );
		$this->filter( 'query', static function ( string $sql ) use ( $open ): string {
			if ( false !== strpos( $sql, 'ab_mcp_install_id' ) && false !== strpos( $sql, 'abs1_' ) ) {
				file_put_contents( self::folder( '/wp-config.php' ), $open );
			}
			return $sql;
		} );
		self::assertSame( array( 'going', 'not_ours', array( 'unknown:staging' ) ), self::says( self::remove() ) );
		self::assertSame( array( $open, $tables ), array( file_get_contents( self::folder( '/wp-config.php' ) ), self::names( 'abs' ) ) );
	}

	/** Before anything is stored: it may not write there, or not look into it. */
	#[TestWith( array( 0555 ) )]
	#[TestWith( array( 0333 ) )]
	#[TestWith( array( 0000 ) )]
	public function testAFolderPhpMayNotWriteToIsSaidBeforeAnythingHappens( int $rights ): void {
		if ( 0 === posix_geteuid() ) {
			self::markTestSkipped( 'Root may everything.' );
		}
		self::there( self::SOME, true );
		self::lies( 'staging/shop', array( 'wp-load.php' => 'core', 'wp-includes/version.php' => 'core', 'wp-config.php' => 'its own' ) );
		$all = self::all_of_it();
		chmod( self::folder(), $rights );
		$this->undo[] = static fn() => is_dir( self::folder() ) && chmod( self::folder(), 0755 );
		self::assertSame( array( 'done', 'not_writable', array( 'unknown:staging' ) ), self::says( self::remove() ) );
		chmod( self::folder(), 0755 );
		self::assertSame( $all, self::all_of_it() );
		$shop = self::is( self::folder( '/shop' ) );
		self::assertSame( array( 'going', 'stays', array( 'site:staging/shop' ) ), self::says( self::remove() ) );
		self::assertSame( $shop, self::is( self::folder( '/shop' ) ) );
	}

	/** It cannot be shut: nothing of it goes, and the next call tries again. */
	#[TestWith( array( 'staging' ) )]
	#[TestWith( array( 'it-old' ) )]
	public function testWhereItCannotBeShutNothingGoes( string $which ): void {
		if ( 0 === posix_geteuid() ) {
			self::markTestSkipped( 'Root may everything.' );
		}
		self::there( self::SOME, true );
		exec( 'cp -Rp ' . escapeshellarg( self::folder() ) . ' ' . escapeshellarg( $this->beside( 'it-old' ) ), $out, $failed );
		self::assertSame( 0, $failed );
		self::at_step( 'close' );
		$tables = self::names( 'abs' );
		$is     = array_keys( self::is( self::folder() ) );
		chmod( ABSPATH . $which, 0555 );
		$this->undo[] = static fn() => is_dir( ABSPATH . $which ) && chmod( ABSPATH . $which, 0755 );
		self::assertSame( array( 'going', 'file', array( "unknown:$which" ) ), self::says( self::remove() ) );
		self::assertSame( array( 'close', $tables, $is ), array( Copy::state()['step'], self::names( 'abs' ), array_keys( self::is( self::folder() ) ) ) );
		chmod( ABSPATH . $which, 0755 );
		self::assertSame( array( 'gone', '', array( 'twin:it-old' ) ), self::says( self::remove() ) );
		self::assertGone();
	}

	/** Folders that lack a right of their owner. */
	public function testAFolderWithoutTheRightsForItGoes(): void {
		self::there();
		chmod( self::folder( '/wp-content/uploads/private/a' ), 0000 );
		chmod( self::folder( '/wp-content/uploads/private' ), 0555 );
		chmod( self::folder( '/wp-admin' ), 0311 );
		chmod( self::folder( '/wp-admin/install.php' ), 0000 );
		self::assertSame( self::GONE, self::remove() );
		self::assertGone();
	}

	/** Something that does not go: its whole path is longer than the system takes, so PHP does not reach it. All else goes, and a new copy has its place. */
	public function testWhatDoesNotGoIsNamedAndHoldsUpNothingElse(): void {
		self::there( self::SOME, true );
		$at    = getcwd();
		$name  = str_repeat( 'long', 50 );
		$deep  = 0;
		mkdir( self::folder( '/wp-content/uploads/private/b' ) );
		chdir( self::folder( '/wp-content/uploads/private/b' ) );
		$this->undo[] = static function () use ( $at, &$deep ): void {
			// From the inside out, as no whole path reaches it.
			for ( ; $deep > 0; $deep-- ) {
				foreach ( array_diff( (array) scandir( '.' ), array( '.', '..' ) ) as $in ) {
					is_dir( $in ) ? rmdir( $in ) : unlink( $in );
				}
				chdir( '..' );
			}
			chdir( $at );
		};
		while ( strlen( self::folder( '/wp-content/uploads/private/b' ) ) + 201 * $deep < ( 'Darwin' === PHP_OS_FAMILY ? 1024 : 4096 ) + 201 ) {
			self::assertTrue( mkdir( $name ) && chdir( $name ) );
			++$deep;
		}
		file_put_contents( 'x.txt', 'x' );
		$said = self::remove();
		self::assertSame( array( 'going', 'stays' ), array( $said['state'], $said['code'] ) );
		self::assertCount( 1, $said['left'] );
		self::assertStringStartsWith( 'stuck:staging%2Fwp-content%2Fuploads%2Fprivate%2Fb%2Flong', $said['left'][0] );
		self::assertSame( $said['left'], Copy::state()['at']['names'] );
		self::assertSame( array(), self::names( 'abs' ) );
		$left = array_values( array_filter( array_keys( self::is( self::folder() ) ), static fn( string $path ): bool => false === strpos( $path, 'long' ) ) );
		self::assertSame( array( '', '/.htaccess', '/wp-config.php', '/wp-content', '/wp-content/uploads', '/wp-content/uploads/private', '/wp-content/uploads/private/.htaccess', '/wp-content/uploads/private/b' ), $left, 'what protects it stays with it' );
		self::assertSame( array( 'state' => 'running', 'code' => '' ), Copy::begin() );
		self::assertSame( array( 'staging-2', 'abs1_' ), array( Copy::state()['name'], Copy::state()['prefix'] ) );
	}

	/** Without the lock nothing is touched any more. */
	public function testWhereTheLockGoesNothingMoreGoes(): void {
		$order = self::there();
		self::at_step( 'folder' );
		$asked = 0;
		$this->filter( 'query', static function ( string $sql ) use ( &$asked ): string {
			// The second question of the piece is that of the folder, as it begins to go.
			if ( 0 === strpos( $sql, 'SELECT IS_USED_LOCK' ) && 2 === ++$asked ) {
				$lock = ( new ReflectionMethod( Copy::class, 'lock_name' ) )->invoke( null );
				$GLOBALS['wpdb']->dbh->query( "DO RELEASE_LOCK( '" . $GLOBALS['wpdb']->dbh->real_escape_string( $lock ) . "' )" );
			}
			return $sql;
		} );
		$open = self::is( self::folder() );
		// It is shut by then.
		self::assertSame( '', ( new ReflectionMethod( Copy::class, 'alone' ) )->invoke( null, static fn(): array => array( 'state' => '', 'code' => ( new Dir( $order ) )->shut( 'staging', ( new ReflectionMethod( Remove::class, 'closed' ) )->invoke( null, $order ) ) ) )['code'] );
		$asked = 0;
		self::assertSame( array( 'going', 'lost', array() ), self::says( self::remove() ) );
		self::assertSame( array_diff_key( $open, array( '/wp-config.php' => 0 ) ), array_diff_key( self::is( self::folder() ), array( '/wp-config.php' => 0 ) ) );
		self::assertSame( self::GONE, self::remove() );
	}

	/** The folder of WordPress and what is above it are no place for a copy, whoever asks. */
	#[TestWith( array( '' ) )]
	#[TestWith( array( '.' ) )]
	#[TestWith( array( '..' ) )]
	#[TestWith( array( '../a' ) )]
	#[TestWith( array( 'wp-content' ) )]
	#[TestWith( array( 'staging/..' ) )]
	public function testNoOtherNameIsOneOfACopy( string $name ): void {
		$order = array( 'name' => $name, 'state' => 'going' ) + self::there();
		$is    = self::is( self::folder() );
		self::assertSame( 'outside', Remove::may( $order )['code'] );
		( new ReflectionMethod( Copy::class, 'alone' ) )->invoke( null, static function () use ( $order ): array {
			foreach ( Copy::GOES as $step ) {
				self::assertSame( 'outside', Remove::piece( array( 'step' => $step ) + $order, INF )['code'] );
			}
			$dir = new Dir( $order );
			self::assertSame( array( 'outside', 0 ), array( $dir->clear( INF )['code'], $dir->clear( INF )['gone'] ) );
			self::assertSame( 'outside', $dir->finish() );
			self::assertSame( 'not_ours', $dir->shut( $order['name'], 'x' ) );
			return array( 'state' => '', 'code' => '' );
		} );
		self::assertSame( $is, self::is( self::folder() ) );
	}
}
