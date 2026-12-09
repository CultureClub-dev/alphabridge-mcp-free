<?php
/**
 * The two cases of CodeStageTest that hold Free alone (F8-8): the install
 * tools take an exact version of wordpress.org through the downloader of
 * Free (AB_MCP_Sync_Code_Stage::fetch_zip() and its seam; T8.5-1), and a
 * building folder of the store goes only by its age or by its own request
 * (T8.5-2). The other cases of CodeStageTest stage, check and read packages
 * of code and went with the classes of the code. Two WordPress sites as
 * there: B the staging site of A.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Code;
use AB_MCP_IT_Sites;
use AB_MCP_IT_Sync_Steps;
use AB_MCP_IT_Process;
use AB_MCP_Protected_Store;
use AB_MCP_Protected_Store_Calls;
use AB_MCP_Staging;
use AB_MCP_Sync_Anchor;
use AB_MCP_Sync_Code_Stage;
use AB_MCP_Sync_Code_Stage_Calls;
use AB_MCP_Sync_Import;
use AB_MCP_Sync_Schema;
use AB_MCP_Test_Seam;
use AB_MCP_Test_Wporg;
use PHPUnit\Framework\TestCase;
use RuntimeException;

require_once AB_MCP_DIR . 'includes/sync/class-sync-import.php';
require_once AB_MCP_DIR . 'includes/sync/class-sync-code-stage.php';
require_once __DIR__ . '/support/class-test-wporg.php';
require_once __DIR__ . '/support/class-it-store-calls.php';

final class CodeStageFreeTest extends TestCase {

	private const SEAM = 'naht_sync_code_stage';

	/** @var string|null */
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
		self::assertIsArray( AB_MCP_Sync_Schema::install() );
		AB_MCP_IT_Code::start();
		self::pair();
	}

	protected function tearDown(): void {
		AB_MCP_Test_Seam::restore_all();
		if ( null === $this->docroot_before ) {
			unset( $_SERVER['DOCUMENT_ROOT'] );
		} else {
			$_SERVER['DOCUMENT_ROOT'] = $this->docroot_before;
		}
		AB_MCP_IT_Code::clear();
		AB_MCP_Protected_Store::forget();
	}

	public static function tearDownAfterClass(): void {
		AB_MCP_IT_Code::clear();
		AB_MCP_IT_Sites::reset( 'a' );
		AB_MCP_IT_Sites::reset( 'b' );
		self::wipe();
		AB_MCP_Protected_Store::forget();
		AB_MCP_Sync_Schema::forget();
	}

	/* ---------------------------------------------------------- helpers */

	private static function admin(): int {
		return (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'];
	}

	private static function root(): string {
		return (string) AB_MCP_IT_Sites::state()['root'];
	}

	private static function wipe(): void {
		$store = self::root() . '/ab-mcp-store';
		if ( is_dir( $store ) ) {
			self::remove_tree( $store );
		}
	}

	private static function remove_tree( string $path ): void {
		if ( 0 !== strpos( $path, self::root() . '/' ) ) {
			throw new RuntimeException( "Will not remove $path: it is not in AB_IT_ROOT." );
		}
		if ( is_link( $path ) || ! is_dir( $path ) ) {
			if ( file_exists( $path ) || is_link( $path ) ) {
				unlink( $path );
			}
			return;
		}
		chmod( $path, 0700 );
		foreach ( array_diff( (array) scandir( $path ), array( '.', '..' ) ) as $entry ) {
			self::remove_tree( $path . '/' . $entry );
		}
		rmdir( $path );
	}

	private static function b( array $steps ): array {
		return AB_MCP_IT_Sync_Steps::run( 'b', $steps );
	}

	/** B the staging site of A, A the production site of B with B's key confirmed. */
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

	/** The seam of the stage with the stand-in of wordpress.org. */
	private static function wporg( ?array $offer = null ): CodeStageFreeWporgCalls {
		$calls = new CodeStageFreeWporgCalls( new AB_MCP_Test_Wporg( $offer ) );
		AB_MCP_Test_Seam::install( AB_MCP_Sync_Code_Stage::class, self::SEAM, $calls );
		return $calls;
	}

	/**
	 * Prüft: T8.5-1. wp_install_plugin and wp_install_theme with a version
	 * install exactly that version through the downloader of Free, in Free
	 * alone, as before the move.
	 * Sonst: the install of an exact version breaks in Free alone.
	 */
	public function testTheInstallToolsTakeAnExactVersionOfWordpressOrgThroughTheDownloader(): void {
		// Point 6 and D2: version of wp_install_plugin and wp_install_theme, the
		// exact address through the shared downloader (https, no redirect,
		// ORG_MAX), for a unit not installed yet; a version wordpress.org does
		// not keep installs nothing; a folder there is refused by the upgrader.
		require_once AB_MCP_DIR . 'includes/tools/class-tools-install-update.php';
		AB_MCP_IT_Code::remove( 'a', 'plugin', 'ab-it-inaktiv' );
		$calls = self::wporg();
		// The update checks WordPress makes after an install, answered by the
		// stand-in too (no network in the tests).
		$hooked = ( new AB_MCP_Test_Wporg() )->hook();
		$level  = ob_get_level();
		$got   = \AB_MCP_Tools_Install_Update::install_plugin( array( 'slug' => 'ab-it-inaktiv', 'version' => '1.0.0' ) );
		self::assertIsArray( $got, is_wp_error( $got ) ? $got->get_error_code() . ': ' . $got->get_error_message() : '' );
		self::assertSame( '1.0.0', $got['version'] );
		self::assertSame( '1.0.0', AB_MCP_IT_Code::fassung( 'a', 'plugin', 'ab-it-inaktiv' ), 'Exactly that version, not the newest.' );
		self::assertSame( array( 'https://downloads.wordpress.org/plugin/ab-it-inaktiv.1.0.0.zip' ), array_column( $calls->wporg->calls, 'url' ) );
		self::assertSame( 0, $calls->wporg->calls[0]['args']['redirection'] );
		self::assertSame( AB_MCP_Sync_Code_Stage::ORG_MAX + 1, $calls->wporg->calls[0]['args']['limit_response_size'] );
		$there = \AB_MCP_Tools_Install_Update::install_plugin( array( 'slug' => 'ab-it-inaktiv', 'version' => '1.1.0' ) );
		self::assertInstanceOf( \WP_Error::class, $there, 'A plugin installed is not replaced.' );
		self::assertSame( '1.0.0', AB_MCP_IT_Code::fassung( 'a', 'plugin', 'ab-it-inaktiv' ) );
		AB_MCP_IT_Code::remove( 'a', 'plugin', 'ab-it-inaktiv' );
		self::assertSame( 'ab_mcp_version_unavailable', \AB_MCP_Tools_Install_Update::install_plugin( array( 'slug' => 'ab-it-inaktiv', 'version' => '9.9.9' ) )->get_error_code() );
		self::assertSame( '', AB_MCP_IT_Code::fassung( 'a', 'plugin', 'ab-it-inaktiv' ), 'Nothing installed.' );
		self::assertSame( 'ab_mcp_bad_version', \AB_MCP_Tools_Install_Update::install_plugin( array( 'slug' => 'ab-it-inaktiv', 'version' => '../1' ) )->get_error_code() );
		self::assertSame( 'ab_mcp_bad_version', \AB_MCP_Tools_Install_Update::install_plugin( array( 'slug' => 'ab-it-inaktiv', 'version' => array( '1.0.0' ) ) )->get_error_code(), 'A version that is no text is refused, never the newest installed.' );
		self::assertSame( '', AB_MCP_IT_Code::fassung( 'a', 'plugin', 'ab-it-inaktiv' ), 'Nothing installed.' );
		AB_MCP_IT_Code::remove( 'a', 'theme', 'ab-it-eltern' );
		$theme = \AB_MCP_Tools_Install_Update::install_theme( array( 'slug' => 'ab-it-eltern', 'version' => '1.1.0' ) );
		self::assertIsArray( $theme, is_wp_error( $theme ) ? $theme->get_error_message() : '' );
		self::assertSame( '1.1.0', AB_MCP_IT_Code::fassung( 'a', 'theme', 'ab-it-eltern' ) );
		$hooked->unhook();
		// The skin of the upgrader leaves its output buffer open.
		while ( ob_get_level() > $level ) {
			ob_end_clean();
		}
	}

	/**
	 * Prüft: T8.5-2. A building folder of the store goes only by its age or
	 * by its own request, in Free alone, as before the move.
	 * Sonst: a building folder goes without its age or its request.
	 */
	public function testABuildingFolderGoesOnlyByItsAgeOrByItsOwnRequest(): void {
		// D4: build_dir() the one way a building folder is made; it goes by
		// delete_path() only, with what is in it: by its request, or past
		// TMP_AGE by the clean-up; a young one of another request stays whole,
		// and nothing deep in it goes on its own.
		$own = AB_MCP_Protected_Store::build_dir();
		self::assertIsString( $own );
		self::assertSame( 0, strpos( basename( $own ), AB_MCP_Protected_Store::TMP_PREFIX ) );
		mkdir( $own . '/einheit/inc', 0700, true );
		file_put_contents( $own . '/einheit/inc/a.php', '<?php' );
		// A group opened while the building runs (its clean-up, sweep()) takes
		// nothing of the building folder this request still uses.
		self::assertIsString(
			AB_MCP_Protected_Store::open(
				'in',
				array(
					'declared' => 1024,
					'label'    => 'report',
				)
			)
		);
		self::assertFileExists( $own . '/einheit/inc/a.php', 'The building folder of this request stays while it builds.' );
		self::assertTrue( AB_MCP_Protected_Store::drop_build( $own ), 'Its own request takes it with what is in it.' );
		self::assertDirectoryDoesNotExist( $own );
		$store = dirname( dirname( $own ) );
		$other = $store . '/tmp/' . AB_MCP_Protected_Store::TMP_PREFIX . 'anderer';
		mkdir( $other . '/einheit/inc', 0700, true );
		file_put_contents( $other . '/einheit/inc/a.php', '<?php' );
		self::assertFalse( AB_MCP_Protected_Store::drop_build( $other ), 'Another request\'s young folder stays.' );
		self::assertFalse( AB_MCP_Protected_Store::delete_path( $store, $other . '/einheit/inc/a.php' ), 'Nothing deep in it goes on its own.' );
		AB_MCP_Protected_Store::cleanup( time() );
		self::assertFileExists( $other . '/einheit/inc/a.php', 'The clean-up leaves a young one whole.' );
		$foreign = $store . '/tmp/fremd';
		mkdir( $foreign, 0700 );
		touch( $foreign, time() - 2 * AB_MCP_Protected_Store::TMP_AGE );
		touch( $other, time() - AB_MCP_Protected_Store::TMP_AGE - 10 );
		AB_MCP_Protected_Store::cleanup( time() );
		self::assertDirectoryDoesNotExist( $other, 'Past TMP_AGE it goes with what is in it.' );
		self::assertDirectoryExists( $foreign, 'A folder without the prefix stays.' );
		rmdir( $foreign );
		self::assertFalse( AB_MCP_Protected_Store::drop_build( $store . '/stage' ), 'Only a building folder.' );
	}
}

/**
 * The calls of the downloader (its seam) with the stand-in of wordpress.org.
 */
final class CodeStageFreeWporgCalls {

	/** @var AB_MCP_Test_Wporg */
	public $wporg;

	public function __construct( ?AB_MCP_Test_Wporg $wporg = null ) {
		$this->wporg = $wporg ?? new AB_MCP_Test_Wporg();
	}

	/** @var string|null A ZIP of its own the stand-in answers with (200), or null. */
	public $zip = null;

	public function get( $url, array $args ) {
		if ( null !== $this->zip ) {
			file_put_contents( $args['filename'], $this->zip );
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => '',
			);
		}
		return $this->wporg->get( $url, $args );
	}
}
