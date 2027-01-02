<?php
/**
 * What uninstall.php removes.
 *
 * The list in uninstall.php is kept by hand, and it drifted once: the apps that
 * register for OAuth are stored under ab_mcp_oauth_clients since 4.3.0, and that
 * row stayed in the database after an uninstall until 4.3.5. So the first test
 * does not repeat the list. It asks the plugin's own classes which option names
 * they declare and checks that uninstall.php deletes every one of them — a new
 * option that is not added to the list fails here the day it is introduced.
 * The scan sees class constants whose value is an ab_mcp_ name; an option
 * name written inline or built at runtime is not seen, so option names live
 * in constants.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use AB_MCP_Audit_Log;
use AB_MCP_Connect_Notice;
use AB_MCP_OAuth;
use AB_MCP_Own_Copy;
use AB_MCP_Review_Notice;
use AB_MCP_Settings;

require_once __DIR__ . '/uninstall-stubs.php';
// uninstall.php drops the tables of the takeover through $wpdb (Z8).
require_once __DIR__ . '/sync-stubs.php';

final class UninstallTest extends TestCase {

	private const PRO_FILE = '/alphabridge-mcp-pro/alphabridge-mcp-pro.php';

	/** The head of the main file of Pro, as far as uninstall.php asks it. */
	private const PRO_HEAD = "<?php\n/**\n * Plugin Name:       AlphaBridge MCP Pro\n * Version:           4.22.0\n * Text Domain:       alphabridge-mcp-pro\n */\n";

	/**
	 * Constants with an ab_mcp_ name that is no option: the WP-Cron event of
	 * the update tools (AB_MCP_Update_Log::RESUME, free since 4.11.0), which
	 * the uninstall clears with wp_clear_scheduled_hook(), and the cookie and
	 * form field of the preview protection.
	 */
	private const NOT_OPTIONS = array(
		'ab_mcp_pro_resume_auto_updates',
		// The code of the public route of the key on a site that is no staging site (AB_MCP_Sync_Key::NOT_STAGING).
		'ab_mcp_staging_key_role',
		// The cookie and the form field of the preview protection
		// (AB_MCP_Preview_Protection::COOKIE and FIELD, free since 4.15.0);
		// its state lives inside ab_mcp_options.
		'ab_mcp_preview',
		'ab_mcp_preview_password',
		// The filter over the tools «Staging first» never holds (AB_MCP_Staging_Gate::FILTER, free since 4.15.0).
		'ab_mcp_staging_gate_exempt',
		// The user meta of a folded card «Staging» (AB_MCP_Admin::STAGING_CARD_FOLDED,
		// free since 4.15.0), removed from every user (testTheFoldOfTheStagingCardGoesFromEveryUser).
		'ab_mcp_staging_card_folded',
		// The protected store of the takeover (Z8): the WP-Cron event of its
		// clean-up (AB_MCP_Protected_Store::CRON), cleared on uninstall
		// (testTheStateOfTheUpdateToolsGoesOnEverySiteAndTheNetwork), and the
		// filters of its retention and budgets (BACKUP_DAYS_FILTER,
		// AB_MCP_Store_Budget::FILTER_*).
		'ab_mcp_store_cleanup',
		'ab_mcp_staging_backup_days',
		'ab_mcp_store_max_packages',
		'ab_mcp_store_max_bytes',
		'ab_mcp_store_max_exports',
		// The name of the first table of a staging copy after its prefix
		// (AB_MCP_Own_Copy_Db::BADGE); the copy stays where this plugin goes.
		'ab_mcp_copy',
		// The parameter with an address of a staging copy this site hands on (AB_MCP_Own_Copy_Forward::AT).
		'ab_mcp_at',
		// The code of the error of a write the takeover refused because its
		// object changed right before the call (AB_MCP_Sync_Write::CHANGED,
		// Z8 branch 11): no option.
		'ab_mcp_sync_changed_before_write',
		// The prefix of the transient that holds the outcome of a form of the
		// section «Takeover» for its user for five minutes, until the page
		// shows it (AB_MCP_Transfer::OUTCOME, Z8 branch 12), and of the one
		// that holds what «Back to» refused, for ten (AB_MCP_Admin::RP_SAID,
		// S1-2), and of the one that says, once and for five minutes at most,
		// that a click left the page cache of the copy full
		// (AB_MCP_Admin::CACHE_LEFT): no options by these names; their rows go
		// by the prefix (testTheMarksOfEveryUserGoWithTheirEnds).
		'ab_mcp_transfer_outcome_',
		'ab_mcp_rp_said_',
		'ab_mcp_rp_ask_',
		'ab_mcp_cache_left_',
		// The action at which another plugin registers its packer for the purposes of a package
		// (AB_MCP_Sync_Packers::ACTION, part 8.2a of the move); nothing stored.
		'ab_mcp_sync_packers',
	);

	public static function setUpBeforeClass(): void {
		if ( ! \defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			\define( 'WP_UNINSTALL_PLUGIN', 'alphabridge-mcp/alphabridge-mcp.php' );
		}
		if ( ! \defined( 'WP_PLUGIN_DIR' ) ) {
			\define( 'WP_PLUGIN_DIR', sys_get_temp_dir() . '/ab-mcp-uninstall-test-' . getmypid() );
		}
		if ( ! \defined( 'WPMU_PLUGIN_DIR' ) ) {
			\define( 'WPMU_PLUGIN_DIR', sys_get_temp_dir() . '/ab-mcp-mu-plugins-' . getmypid() );
		}
		// Every class the plugin ships, not only the ones the bootstrap needs:
		// an option declared in a class no other test loads must count too.
		$root = dirname( __DIR__ );
		foreach ( array_merge( glob( $root . '/includes/*.php' ), glob( $root . '/includes/tools/*.php' ), glob( $root . '/includes/undo/*.php' ), glob( $root . '/includes/lifecycle/*.php' ), glob( $root . '/includes/sync/*.php' ), glob( $root . '/includes/copy/*.php' ) ) as $file ) {
			// The upgraders extend WordPress's, loaded only with them, and so
			// does the reader of HTML of the takeover (WP_HTML_Tag_Processor);
			// they declare no option.
			if ( in_array( basename( $file ), array( 'class-update-upgraders.php', 'class-sync-html.php' ), true ) ) {
				continue;
			}
			require_once $file;
		}
	}

	protected function setUp(): void {
		ab_test_reset();
		self::layPlugins();
		// Since Z8 uninstall.php drops tables, through $wpdb (recorded here).
		$GLOBALS['wpdb'] = new \AbTestSyncWpdb();
	}

	protected function tearDown(): void {
		self::removeTree( WP_PLUGIN_DIR );
		self::removeTree( WPMU_PLUGIN_DIR );
		unset( $GLOBALS['wpdb'] );
	}

	/**
	 * Option names the plugin's classes declare: every class constant whose
	 * value is an ab_mcp_ name.
	 *
	 * @return string[]
	 */
	private static function declaredOptions(): array {
		$names = array();
		foreach ( get_declared_classes() as $class ) {
			if ( 0 !== strpos( $class, 'AB_MCP_' ) ) {
				continue;
			}
			foreach ( ( new ReflectionClass( $class ) )->getConstants() as $value ) {
				if ( is_string( $value ) && preg_match( '/^ab_mcp_[a-z_]+\z/', $value ) && ! in_array( $value, self::NOT_OPTIONS, true ) ) {
					$names[] = $value;
				}
			}
		}
		sort( $names );
		return array_values( array_unique( $names ) );
	}

	/** Whether the row exists at all — get_option() would also say false for a row set to false. */
	private static function stored( string $name ): bool {
		return array_key_exists( $name, $GLOBALS['ab_test_options'] );
	}

	private function runUninstall(): void {
		include dirname( __DIR__ ) . '/uninstall.php';
	}

	/**
	 * The plugins as every case finds them, without Pro: this plugin itself
	 * (its real files) with the loader of its password protection, a plugin
	 * that only sounds like Pro, one without a folder, the empty index.php,
	 * and the head of Pro where WordPress looks for no plugin (a folder with
	 * a leading dot, a folder deeper, a file that is no .php). None of them is
	 * Pro: every case that expects the data gone holds that, on a network too.
	 */
	private static function layPlugins(): void {
		$root = dirname( __DIR__ );
		self::removeTree( WP_PLUGIN_DIR );
		self::removeTree( WPMU_PLUGIN_DIR );
		self::lay(
			WP_PLUGIN_DIR,
			array(
				'alphabridge-mcp/alphabridge-mcp.php'   => (string) file_get_contents( $root . '/alphabridge-mcp.php' ),
				'alphabridge-mcp/uninstall.php'         => (string) file_get_contents( $root . '/uninstall.php' ),
				'helper/helper.php'                     => "<?php\n/*\nPlugin Name: AlphaBridge MCP Pro Helper\nDescription: Beside AlphaBridge MCP Pro.\nText Domain: alphabridge-mcp-pro-helper\n*/\n",
				'helper/vendor/alphabridge-mcp-pro.php' => self::PRO_HEAD,
				'helper/notes.txt'                      => self::PRO_HEAD,
				'helper/parts.php/readme.txt'           => 'A folder with the name of a file.',
				'.old/alphabridge-mcp-pro.php'          => self::PRO_HEAD,
				'hello.php'                             => "<?php\n/*\nPlugin Name: Hello Dolly\n*/\n",
				'index.php'                             => '',
				'readme.txt'                            => self::PRO_HEAD,
			)
		);
		self::lay( WPMU_PLUGIN_DIR, array( 'alphabridge-preview-protection.php' => \AB_MCP_Preview_Protection::loader_source() ) );
	}

	/** The files $files (by path below $dir) laid in $dir. */
	private static function lay( string $dir, array $files ): void {
		foreach ( $files as $rel => $bytes ) {
			if ( ! is_dir( dirname( $dir . '/' . $rel ) ) ) {
				mkdir( dirname( $dir . '/' . $rel ), 0777, true );
			}
			file_put_contents( $dir . '/' . $rel, $bytes );
		}
	}

	/** $path removed with all below it; a link itself, not where it leads. */
	private static function removeTree( string $path ): void {
		self::assertStringStartsWith( sys_get_temp_dir() . '/ab-mcp-', $path );
		if ( is_link( $path ) || is_file( $path ) ) {
			unlink( $path );
		} elseif ( is_dir( $path ) ) {
			chmod( $path, 0755 );
			foreach ( array_diff( (array) scandir( $path ), array( '.', '..' ) ) as $name ) {
				self::removeTree( $path . '/' . $name );
			}
			rmdir( $path );
		}
	}

	public function testTheScanSeesTheOptionsThePluginIsKnownToKeep(): void {
		// Without this the next test would pass on an empty scan.
		$declared = self::declaredOptions();
		foreach ( array(
			AB_MCP_Settings::OPT_OPTIONS,
			AB_MCP_Settings::OPT_TOKENS,
			AB_MCP_Settings::OPT_TOOLSTATE,
			AB_MCP_Audit_Log::OPTION,
			AB_MCP_OAuth::OPT_CLIENTS,
			AB_MCP_Review_Notice::OPTION,
			AB_MCP_Review_Notice::OPTION_DISMISSED,
			AB_MCP_Own_Copy::OPTION,
		) as $known ) {
			self::assertContains( $known, $declared );
		}
	}

	public function testUninstallDeletesEveryOptionThePluginDeclares(): void {
		$declared = self::declaredOptions();
		foreach ( $declared as $name ) {
			update_option( $name, array( 'from' => 'this test' ) );
		}
		update_option( 'blogname', 'Not ours' );

		$this->runUninstall();

		foreach ( $declared as $name ) {
			self::assertFalse( self::stored( $name ), $name . ' is still in the database after uninstall' );
		}
		self::assertSame( 'Not ours', get_option( 'blogname' ), 'only the plugin\'s own rows go' );
	}

	public function testTheUndoSnapshotsGoWithTheRest(): void {
		// Free since 4.9.0: copies of posts and settings, in the uploads.
		$base = sys_get_temp_dir() . '/ab-mcp-uninstall-uploads-' . getmypid();
		$dir  = $base . '/ab-mcp-undo';
		$GLOBALS['ab_test_upload_basedir'] = $base;
		try {
			foreach ( array( false, true ) as $pro ) {
				if ( ! is_dir( $dir ) ) {
					mkdir( $dir, 0777, true );
				}
				file_put_contents( $dir . '/index.php', '<?php' );
				file_put_contents( $dir . '/.htaccess', 'Require all denied' );
				file_put_contents( $dir . '/' . str_repeat( 'a', 40 ) . '.bin', 'snapshot' );
				file_put_contents( $base . '/photo.jpg', 'not ours' );
				if ( $pro ) {
					mkdir( dirname( WP_PLUGIN_DIR . self::PRO_FILE ), 0777, true );
					file_put_contents( WP_PLUGIN_DIR . self::PRO_FILE, '<?php' );
				}

				$this->runUninstall();

				if ( $pro ) {
					self::assertFileExists( $dir . '/' . str_repeat( 'a', 40 ) . '.bin', 'Pro shares the store and keeps it.' );
				} else {
					self::assertDirectoryDoesNotExist( $dir, 'The folder goes with its snapshots, index.php and .htaccess.' );
				}
				self::assertFileExists( $base . '/photo.jpg', 'Only the undo folder goes.' );
				self::removeTree( dirname( WP_PLUGIN_DIR . self::PRO_FILE ) );
			}
		} finally {
			unset( $GLOBALS['ab_test_upload_basedir'] );
			foreach ( (array) glob( $dir . '/{,.}*', GLOB_BRACE ) as $f ) {
				if ( is_file( $f ) ) {
					unlink( $f );
				}
			}
			if ( is_dir( $dir ) ) {
				rmdir( $dir );
			}
			if ( is_file( $base . '/photo.jpg' ) ) {
				unlink( $base . '/photo.jpg' );
			}
			if ( is_dir( $base ) ) {
				rmdir( $base );
			}
		}
	}

	public function testTheRegisteredAppsGoWithTheRest(): void {
		// The row that stayed behind until 4.3.5: names, return addresses and
		// times of the apps that registered for OAuth.
		update_option(
			AB_MCP_OAuth::OPT_CLIENTS,
			array(
				'abmcp_client_1' => array(
					'name'          => 'ChatGPT',
					'redirect_uris' => array( 'https://chatgpt.com/connector/oauth/callback' ),
					'created'       => 1790000000,
					'used'          => 1790000100,
				),
			)
		);

		$this->runUninstall();

		self::assertFalse( self::stored( AB_MCP_OAuth::OPT_CLIENTS ) );
	}

	public function testTheFoldOfTheStagingCardGoesFromEveryUser(): void {
		update_user_meta( 7, \AB_MCP_Admin::STAGING_CARD_FOLDED, '1' );
		update_user_meta( 9, \AB_MCP_Admin::STAGING_CARD_FOLDED, '1' );
		update_user_meta( 9, 'nickname', 'Not ours' );

		$this->runUninstall();

		self::assertSame( '', get_user_meta( 7, \AB_MCP_Admin::STAGING_CARD_FOLDED, true ) );
		self::assertSame( '', get_user_meta( 9, \AB_MCP_Admin::STAGING_CARD_FOLDED, true ) );
		self::assertSame( 'Not ours', get_user_meta( 9, 'nickname', true ), 'only the plugin\'s own key goes' );
	}

	/** The marks a person has waiting for her next page, by the prefix of their transients. */
	public static function marks(): array {
		require_once dirname( __DIR__ ) . '/includes/copy/class-own-copy-asks.php';
		return array(
			'the outcome of a form'            => array( \AB_MCP_Transfer::OUTCOME . '7' ),
			'the outcome on top of the page'   => array( \AB_MCP_Transfer::OUTCOME . 'top_7' ),
			'what «Back to» refused'           => array( \AB_MCP_Admin::RP_SAID . '7' ),
			'that a page cache is full'        => array( \AB_MCP_Admin::CACHE_LEFT . '7' ),
			'the word of a check'              => array( sprintf( \AB_MCP_Own_Copy_Asks::WORD, hash( 'sha256', 'the word' ) ) ),
		);
	}

	/**
	 * Prüft, one case for each: the mark of a user goes with the row of its
	 * end, on every site of a network, and no row that only looks like it;
	 * none while Pro is there. What MariaDB makes of the statement:
	 * tests/integration/SyncSchemaTest.php.
	 * Sonst: rows of the plugin stay in the table once it is deleted.
	 */
	#[DataProvider( 'marks' )]
	public function testTheMarksOfEveryUserGoWithTheirEnds( string $mark ): void {
		$goes = static function ( string $name ): int {
			$hits = 0;
			foreach ( $GLOBALS['wpdb']->queries as $query ) {
				if ( 1 === preg_match( "/^DELETE FROM wp_options WHERE option_name LIKE '(.*)'\z/", $query, $m ) ) {
					$like  = preg_split( '/(\\\\.|[%_])/', stripslashes( $m[1] ), -1, PREG_SPLIT_DELIM_CAPTURE );
					$form  = implode( '', array_map( static fn( string $part ): string => array( '%' => '.*', '_' => '.' )[ $part ] ?? preg_quote( 2 === strlen( $part ) && '\\' === $part[0] ? $part[1] : $part, '/' ), $like ) );
					$hits += preg_match( '/^' . $form . '\z/', $name );
				}
			}
			return $hits;
		};
		$this->runUninstall();
		self::assertSame( array( 1, 1 ), array( $goes( '_transient_' . $mark ), $goes( '_transient_timeout_' . $mark ) ) );
		foreach ( array( $mark, '_transient_' . strtr( $mark, '_', '-' ), '_transient_other_' . $mark, '_site_transient_' . $mark ) as $other ) {
			self::assertSame( 0, $goes( $other ), $other );
		}

		$GLOBALS['wpdb']              = new \AbTestSyncWpdb();
		$GLOBALS['ab_test_multisite'] = true;
		$GLOBALS['ab_test_sites']     = array( 1, 2 );
		$this->runUninstall();
		self::assertSame( 3, $goes( '_transient_' . $mark ), 'The current site, then each site of the network.' );

		$GLOBALS['wpdb'] = new \AbTestSyncWpdb();
		mkdir( dirname( WP_PLUGIN_DIR . self::PRO_FILE ), 0777, true );
		file_put_contents( WP_PLUGIN_DIR . self::PRO_FILE, '<?php' );
		$this->runUninstall();
		self::assertSame( 0, $goes( '_transient_' . $mark ), 'Pro shares the core.' );
	}

	public function testEverySiteOfANetworkIsCleanedNotOnlyTheFirstHundred(): void {
		// get_sites() answers 100 sites unless told otherwise; the loop in
		// uninstall.php stopped there and left tokens and app lists on the rest.
		$GLOBALS['ab_test_multisite'] = true;
		$GLOBALS['ab_test_sites']     = range( 1, 101 );
		$declared                     = self::declaredOptions();
		foreach ( $GLOBALS['ab_test_sites'] as $site ) {
			switch_to_blog( $site );
			foreach ( $declared as $name ) {
				update_option( $name, 'site ' . $site );
			}
			update_option( 'blogname', 'Site ' . $site );
			restore_current_blog();
		}

		$this->runUninstall();

		self::assertSame( 1, $GLOBALS['ab_test_blog'], 'uninstall ends on the site it started on' );
		foreach ( $GLOBALS['ab_test_sites'] as $site ) {
			switch_to_blog( $site );
			foreach ( $declared as $name ) {
				self::assertFalse( self::stored( $name ), $name . ' is still stored on site ' . $site );
			}
			self::assertSame( 'Site ' . $site, get_option( 'blogname' ), 'only the plugin\'s own rows go, on site ' . $site );
			restore_current_blog();
		}
	}

	public function testTheStateOfTheUpdateToolsGoesOnEverySiteAndTheNetwork(): void {
		// Free since 4.11.0: the update log, the holds, the note on the
		// update lock and the replaced folders are network options on a
		// network, the lock of code changes an option of the main site, and
		// the WP-Cron event that switches automatic updates on again is
		// planned per site. The names are Pro's, as both share them.
		$GLOBALS['ab_test_multisite']    = true;
		$GLOBALS['ab_test_sites']        = array( 1, 2 );
		$GLOBALS['ab_test_cleared_hooks'] = array();
		$network = array( \AB_MCP_Update_Log::OPTION, \AB_MCP_Update_Log::HOLDS, \AB_MCP_Update_Log::RUNNING, \AB_MCP_Update_Log::REPLACED );
		foreach ( $network as $name ) {
			$GLOBALS['ab_test_site_options'][ $name ] = array( 'from' => 'this test' );
		}
		$GLOBALS['ab_test_site_options']['auto_update_plugins'] = array( 'akismet/akismet.php' );
		update_option( \AB_MCP_Change_Lock::OPTION, 1790000000 );

		$this->runUninstall();

		foreach ( $network as $name ) {
			self::assertArrayNotHasKey( $name, $GLOBALS['ab_test_site_options'], $name );
		}
		self::assertSame( array( 'akismet/akismet.php' ), $GLOBALS['ab_test_site_options']['auto_update_plugins'], 'WordPress\'s own list stays.' );
		self::assertFalse( self::stored( \AB_MCP_Change_Lock::OPTION ) );
		// With the daily clean-up of the protected store (Z8), which goes
		// before the options of each site.
		$store = \AB_MCP_Protected_Store::CRON;
		self::assertSame( array( array( $store, 1 ), array( \AB_MCP_Update_Log::RESUME, 1 ), array( $store, 1 ), array( \AB_MCP_Update_Log::RESUME, 1 ), array( $store, 2 ), array( \AB_MCP_Update_Log::RESUME, 2 ) ), $GLOBALS['ab_test_cleared_hooks'], 'The events go on every site.' );
	}

	public function testAutomaticUpdatesAlphaBridgeSwitchedOffGoBackOnBeforeTheHoldsGo(): void {
		// A failed update on a network where AlphaBridge does not run on the
		// main site takes the package off WordPress's list (auto_off); the
		// hold and the event RESUME would switch it on again. Uninstalled,
		// both are gone, so the uninstall switches it on (Codex, 30.10.2026).
		// A package someone had switched off (no auto_off) stays off.
		$GLOBALS['ab_test_site_options'][ \AB_MCP_Update_Log::HOLDS ] = array(
			'plugin:bad/bad.php'      => array( 'version' => '2.0', 'auto_off' => true ),
			'plugin:manual/manual.php' => array( 'version' => '3.0', 'auto_off' => false ),
			'theme:shaky'             => array( 'version' => '1.1', 'auto_off' => true ),
			'theme:listed'            => array( 'version' => '1.0', 'auto_off' => true ),
			'nonsense'                => array( 'auto_off' => true ),
		);
		$GLOBALS['ab_test_site_options']['auto_update_plugins'] = array( 'akismet/akismet.php' );
		$GLOBALS['ab_test_site_options']['auto_update_themes']  = array( 'listed' );

		$this->runUninstall();

		self::assertSame( array( 'akismet/akismet.php', 'bad/bad.php' ), $GLOBALS['ab_test_site_options']['auto_update_plugins'] );
		self::assertSame( array( 'listed', 'shaky' ), $GLOBALS['ab_test_site_options']['auto_update_themes'], 'Once on the list, not twice.' );
		self::assertArrayNotHasKey( \AB_MCP_Update_Log::HOLDS, $GLOBALS['ab_test_site_options'] );
	}

	public function testTheTablesOfTheTakeoverGoOnEverySiteAndNotWhileProIsInstalled(): void {
		// Z8: the object pairs, runs and steps are tables of their own
		// (AB_MCP_Sync_Schema::TABLES), dropped with the version option.
		// On a network there are none, but a site that was a single site
		// before may have them, so every site is asked. That the statement
		// drops the tables of MariaDB is tests/integration/SyncSchemaTest.php.
		$drops = static function (): array {
			return array_values( array_filter( $GLOBALS['wpdb']->queries, static fn( $q ) => 0 === strpos( $q, 'DROP TABLE' ) ) );
		};
		require_once dirname( __DIR__ ) . '/includes/class-restore-points.php';
		$expected = array();
		// S1: the marks and images of the restore points go with them.
		foreach ( array_merge( array_values( \AB_MCP_Sync_Schema::TABLES ), array_values( \AB_MCP_Restore_Points::TABLES ) ) as $table ) {
			$expected[] = 'DROP TABLE IF EXISTS `wp_' . $table . '`';
		}
		update_option( \AB_MCP_Sync_Schema::OPTION, '1' );

		$this->runUninstall();

		self::assertSame( $expected, $drops() );
		self::assertFalse( self::stored( \AB_MCP_Sync_Schema::OPTION ) );

		$GLOBALS['wpdb']              = new \AbTestSyncWpdb();
		$GLOBALS['ab_test_multisite'] = true;
		$GLOBALS['ab_test_sites']     = array( 1, 2 );
		$this->runUninstall();
		self::assertSame( array_merge( $expected, $expected, $expected ), $drops(), 'The current site, then each site of the network.' );

		$GLOBALS['wpdb']              = new \AbTestSyncWpdb();
		$GLOBALS['ab_test_multisite'] = false;
		mkdir( dirname( WP_PLUGIN_DIR . self::PRO_FILE ), 0777, true );
		file_put_contents( WP_PLUGIN_DIR . self::PRO_FILE, '<?php' );
		update_option( \AB_MCP_Sync_Schema::OPTION, '1' );
		$this->runUninstall();
		self::assertSame( array(), $drops(), 'Pro shares the core and keeps the tables.' );
		self::assertSame( '1', get_option( \AB_MCP_Sync_Schema::OPTION ) );
	}

	public function testWhatAnAccountPutAwayGoesOnEverySiteOfANetwork(): void {
		$GLOBALS['ab_test_multisite'] = true;
		$GLOBALS['ab_test_sites']     = array( 1, 2 );
		foreach ( $GLOBALS['ab_test_sites'] as $site ) {
			switch_to_blog( $site );
			foreach ( array( 3, 7 ) as $user ) {
				update_user_option( $user, \AB_MCP_Connect_Notice::USER_OFF, array( 'connect' => true ) );
				update_user_option( $user, 'metaboxhidden_dashboard', array( 'not ours' ) );
			}
			restore_current_blog();
		}

		$this->runUninstall();

		foreach ( $GLOBALS['ab_test_sites'] as $site ) {
			switch_to_blog( $site );
			foreach ( array( 3, 7 ) as $user ) {
				self::assertFalse( get_user_option( \AB_MCP_Connect_Notice::USER_OFF, $user ), 'site ' . $site . ', account ' . $user );
				self::assertSame( array( 'not ours' ), get_user_option( 'metaboxhidden_dashboard', $user ) );
			}
			restore_current_blog();
		}
	}

	public function testNothingIsDeletedWhileProIsStillInstalled(): void {
		// Pro bundles this core and shares its data; its own uninstall removes
		// the shared rows when it goes last.
		mkdir( dirname( WP_PLUGIN_DIR . self::PRO_FILE ), 0777, true );
		file_put_contents( WP_PLUGIN_DIR . self::PRO_FILE, '<?php' );
		$declared = self::declaredOptions();
		foreach ( $declared as $name ) {
			update_option( $name, 'kept' );
		}
		update_user_option( 3, AB_MCP_Connect_Notice::USER_OFF, array( 'connect' => true ) );

		$this->runUninstall();

		self::assertSame( array( 'connect' => true ), get_user_option( AB_MCP_Connect_Notice::USER_OFF, 3 ) );

		foreach ( $declared as $name ) {
			self::assertSame( 'kept', get_option( $name ), $name . ' was deleted although Pro is installed' );
		}
	}

	/**
	 * Everything uninstall.php would remove laid on the site, uninstall.php
	 * run, and all of it still there: options, tables, the snapshots of Undo,
	 * the events, the user meta and the must-use loader.
	 */
	private function assertNothingGoes( bool $loader = true ): void {
		$uploads = sys_get_temp_dir() . '/ab-mcp-uninstall-uploads-' . getmypid();
		$GLOBALS['ab_test_upload_basedir'] = $uploads;
		$snapshot = 'ab-mcp-undo/' . str_repeat( 'a', 40 ) . '.bin';
		self::lay( $uploads, array( $snapshot => 'snapshot' ) );
		$declared = self::declaredOptions();
		foreach ( $declared as $name ) {
			update_option( $name, 'kept' );
		}
		update_user_meta( 7, \AB_MCP_Admin::STAGING_CARD_FOLDED, '1' );
		$GLOBALS['ab_test_cleared_hooks'] = array();
		try {
			$this->runUninstall();

			foreach ( $declared as $name ) {
				self::assertSame( 'kept', get_option( $name ), $name . ' was deleted although Pro is, or may be, there' );
			}
			self::assertSame( array(), array_values( preg_grep( '/^DROP TABLE/', $GLOBALS['wpdb']->queries ) ) );
			self::assertFileExists( $uploads . '/' . $snapshot );
			self::assertSame( '1', get_user_meta( 7, \AB_MCP_Admin::STAGING_CARD_FOLDED, true ) );
			self::assertSame( array(), $GLOBALS['ab_test_cleared_hooks'] );
			if ( $loader ) {
				self::assertFileExists( WPMU_PLUGIN_DIR . '/alphabridge-preview-protection.php' );
			}
		} finally {
			unset( $GLOBALS['ab_test_upload_basedir'] );
			self::removeTree( $uploads );
		}
	}

	/** What the main file of a Pro that runs has set: one of the two is enough. */
	public static function proRunning(): array {
		return array(
			'its file'    => array( "define( 'AB_MCP_PRO_FILE', __FILE__ );" ),
			'its version' => array( "define( 'AB_MCP_PRO_VERSION', '4.22.0' );" ),
		);
	}

	/**
	 * Pro runs in the request that deletes this plugin, wherever it lies:
	 * here behind a must-use loader, deeper than any main file is looked for.
	 */
	#[DataProvider( 'proRunning' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function testNothingIsDeletedWhileProRuns( string $sets ): void {
		self::lay(
			WPMU_PLUGIN_DIR,
			array(
				'loader.php'                             => "<?php\n/*\nPlugin Name: Site loader\n*/\nrequire_once __DIR__ . '/packages/vendor/pro/alphabridge-mcp-pro.php';\n",
				'packages/vendor/pro/alphabridge-mcp-pro.php' => self::PRO_HEAD . $sets . "\n",
			)
		);
		require WPMU_PLUGIN_DIR . '/loader.php';

		$this->assertNothingGoes();
	}

	/**
	 * A request that deletes Pro and then this plugin: WordPress loads the main
	 * file of Pro to uninstall it, so the constants are set, and its file is
	 * gone. Pro is not there any more, so nothing stays behind.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function testEverythingGoesWhereTheSameRequestDeletedProBefore(): void {
		self::lay( WP_PLUGIN_DIR, array( 'alphabridge-mcp-pro-1/alphabridge-mcp-pro.php' => self::PRO_HEAD . "define( 'AB_MCP_PRO_FILE', __FILE__ );\ndefine( 'AB_MCP_PRO_VERSION', '4.22.0' );\n" ) );
		require WP_PLUGIN_DIR . '/alphabridge-mcp-pro-1/alphabridge-mcp-pro.php';
		self::removeTree( WP_PLUGIN_DIR . '/alphabridge-mcp-pro-1' );
		update_option( AB_MCP_Settings::OPT_TOKENS, array( 'from' => 'this test' ) );

		$this->runUninstall();

		self::assertFalse( self::stored( AB_MCP_Settings::OPT_TOKENS ) );
	}

	/**
	 * A Pro that does not run, or something that does not read and so may be
	 * Pro: what lies in the folder of the plugins, what in that of the
	 * must-use plugins, and what of it does not read (its path; its mode, or
	 * null for a link to nowhere in its place).
	 */
	public static function proInstalled(): array {
		$pro    = self::PRO_HEAD;
		$bridge = array( 'bridge/bridge.php' => "<?php\n// Not Pro, as far as it reads.\n" );
		return array(
			'in another folder'                         => array( array( 'alphabridge-mcp-pro-1/alphabridge-mcp-pro.php' => $pro ), array() ),
			'by its name alone'                         => array( array( 'bridge/bridge.php' => "<?php\n/*\nPlugin Name: AlphaBridge MCP Pro\n*/\n" ), array() ),
			'by its text domain alone'                  => array( array( 'bridge/bridge.php' => "<?php\n/*\nPlugin Name: Our bridge\nText Domain: alphabridge-mcp-pro\n*/\n" ), array() ),
			'a header with the line ends of an old Mac' => array( array( 'bridge/bridge.php' => "<?php\r/*\rPlugin Name: AlphaBridge MCP Pro\r*/\r" ), array() ),
			'a header in the line of the opening tag'   => array( array( 'bridge/bridge.php' => "<?php /* Plugin Name: AlphaBridge MCP Pro */\n" ), array() ),
			'without a folder'                          => array( array( 'alphabridge-mcp-pro.php' => $pro ), array() ),
			'must-use, in a folder'                     => array( array(), array( 'alphabridge-mcp-pro/alphabridge-mcp-pro.php' => $pro ) ),
			'must-use, without a folder'                => array( array(), array( 'alphabridge-mcp-pro.php' => $pro ) ),
			'a main file not readable'                  => array( $bridge, array(), array( 'bridge/bridge.php', 0000 ) ),
			'the folder of a plugin not readable'       => array( $bridge, array(), array( 'bridge', 0300 ) ),
			'the folder of a plugin not to be entered'  => array( $bridge, array(), array( 'bridge', 0400 ) ),
			'the folder of the plugins not readable'    => array( $bridge, array(), array( '', 0300 ) ),
			'a main file a link to nowhere'             => array( $bridge, array(), array( 'bridge/bridge.php', null ) ),
			'the folder of a plugin a link to nowhere'  => array( $bridge, array(), array( 'bridge', null ) ),
		);
	}

	/**
	 * Pro is known by the header of its main file, whatever its folder is
	 * called, and what does not read may be Pro: then nothing goes.
	 */
	#[DataProvider( 'proInstalled' )]
	public function testNothingIsDeletedWhereProIsOrMayBeInstalled( array $plugins, array $mu, ?array $broken = null ): void {
		if ( isset( $broken[1] ) && ( ! function_exists( 'posix_geteuid' ) || 0 === posix_geteuid() ) ) {
			self::markTestSkipped( 'Root reads every file.' );
		}
		self::lay( WP_PLUGIN_DIR, $plugins );
		self::lay( WPMU_PLUGIN_DIR, $mu );
		$path = rtrim( WP_PLUGIN_DIR . '/' . ( $broken[0] ?? '' ), '/' );
		if ( isset( $broken[1] ) ) {
			chmod( $path, $broken[1] );
		} elseif ( null !== $broken ) {
			self::removeTree( $path );
			symlink( WP_PLUGIN_DIR . '-nowhere', $path );
		}
		try {
			$this->assertNothingGoes();
		} finally {
			if ( isset( $broken[1] ) ) {
				chmod( $path, 0755 );
			}
		}
	}

	/** The folder of the must-use plugins a link to nowhere: Pro may lie where it led. */
	public function testNothingIsDeletedWhereTheFolderOfMustUsePluginsLeadsNowhere(): void {
		self::removeTree( WPMU_PLUGIN_DIR );
		symlink( WP_PLUGIN_DIR . '-nowhere', WPMU_PLUGIN_DIR );

		$this->assertNothingGoes( false );
	}

	/** Most sites have no folder of must-use plugins: no doubt, everything goes. */
	public function testWithoutAFolderOfMustUsePluginsEverythingGoes(): void {
		self::removeTree( WPMU_PLUGIN_DIR );
		update_option( AB_MCP_Settings::OPT_TOKENS, array( 'from' => 'this test' ) );

		$this->runUninstall();

		self::assertFalse( self::stored( AB_MCP_Settings::OPT_TOKENS ) );
	}
}
