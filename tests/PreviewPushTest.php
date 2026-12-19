<?php
/**
 * The preview protection bound to the address (part 2 of «Rolle,
 * Vorschau-Sperre und Verbindungen nach Hoster-Push»): a host pushes the
 * staging copy to the live site, with the protection the copy had on.
 *
 * What must hold:
 *
 * - R4: after the push the live site is never locked: a visitor without the
 *   cookie gets the page, the REST API answers without a 401 and gives its
 *   full index, no X-Robots-Tag, no forced no-cache; the protection reads
 *   as inherited, the notice says so, the suggestion for the role does not
 *   count blog_public. A paired copy that moved to another address (its
 *   pair names the live site) stays locked.
 * - R5: «Switch off» and wp_set_preview_protection act on the inherited
 *   protection (blog_public back only where it is 0 now); switching on sets
 *   a new password that applies here. F2 only on a click: after a push with
 *   the pair as proof, where AlphaBridge set the 0, sentence 10 with two
 *   buttons; «Let search engines index this site again» sets blog_public
 *   back, «Keep search engines away» leaves the 0; either way the notice
 *   goes.
 * - R6: confirming the role writes role and protection in one write; an
 *   inherited protection does not apply after it, one that applied keeps
 *   applying, with the mark of this address.
 * - R7: only the option home decides, never a filter on home_url(); a home
 *   that names no site writes no mark.
 * - G5: a protection of a build before this branch (no mark) keeps a paired
 *   copy locked; an unpaired copy and a live site are open, with the notice.
 * - The simple rule (Steuerung 19.12. 04:0x): where home does not come from
 *   the database (WP_HOME, a filter on pre_option_home, one on option_home
 *   beside _config_wp_home()), a protection switched on applies until
 *   someone switches it off; where the address would read it as inherited,
 *   wp-admin says so with «Switch off». Everything above runs with home from
 *   the database.
 *
 * R4 runs without and with the addresses replaced (S by L in every stored
 * value, as a replace that knows serialized values does).
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Admin;
use AB_MCP_Auth;
use AB_MCP_Preview_Protection;
use AB_MCP_Settings;
use AB_MCP_Staging;
use AB_MCP_Sync_Key;
use AB_MCP_Tools_Staging;
use AbTestExit;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

require_once __DIR__ . '/../includes/class-page-cache.php';
require_once __DIR__ . '/../includes/class-preview-protection.php';
require_once __DIR__ . '/../includes/class-staging-gate.php';
require_once __DIR__ . '/../includes/tools/class-tools-staging.php';
require_once __DIR__ . '/sync-run-stubs.php';
require_once __DIR__ . '/sync-stubs.php';

/**
 * In its own processes: the classes of the copy load only here, and each
 * test has a folder of must-use plugins of its own.
 */
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
#[\PHPUnit\Framework\Attributes\PreserveGlobalState( false )]
final class PreviewPushTest extends TestCase {

	/** The staging copy, the live site, and an address a copy moves to. */
	const S = 'https://staging.example.test';
	const L = 'https://example.test';
	const N = 'https://neu.example.test';

	const SATZ_2     = 'The role stored here is not confirmed for this address. Confirm the role of this site below.';
	const SATZ_3     = 'Off at this address. Visitors see this site.';
	const SATZ_4     = 'A preview protection is stored on this site, but it does not apply at this address. Visitors see this site.';
	const SATZ_4B    = 'Search engines are still discouraged. Switch off to set that back, or switch on to protect this site.';
	const SATZ_4B_WP = 'Search engines are still discouraged. To let them index this site, change Settings → Reading → Search engine visibility in WordPress, or switch on to protect this site.';
	const SATZ_5     = 'Open Preview protection';
	const SATZ_10    = 'Search engines are still kept away from this site, as they were on the staging site.';
	const KNOPF_LET  = 'Let search engines index this site again';
	const KNOPF_KEEP = 'Keep search engines away';
	const SATZ_HELD  = 'The preview protection of your staging copy is active on this site: visitors see a password page.';

	/** What a visitor meets on a site that is open, and on one that is locked (visitor()). */
	const OPEN   = array(
		'page'    => 'pass',
		'rest'    => 'pass',
		'robots'  => false,
		'index'   => 'full',
		'nocache' => false,
	);
	const LOCKED = array(
		'page'    => 'challenge',
		'rest'    => 401,
		'robots'  => true,
		'index'   => 'reduced',
		'nocache' => true,
	);

	protected function setUp(): void {
		require_once __DIR__ . '/../includes/sync/class-sync-order.php';
		require_once __DIR__ . '/../includes/sync/class-sync-copy.php';
		ab_test_reset();
		$GLOBALS['wpdb'] = new \AbTestSyncWpdb();
		ab_test_add_user( 3 );
		$GLOBALS['ab_test_current_user']           = 3;
		$GLOBALS['ab_test_can']                    = static fn(): bool => true;
		$GLOBALS['ab_test_options']['blog_public'] = '1';
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
		$_COOKIE  = array();
		$_SERVER  = array_merge(
			$_SERVER,
			array(
				'REQUEST_URI'    => '/',
				'REQUEST_METHOD' => 'GET',
			)
		);
		( new ReflectionProperty( AB_MCP_Auth::class, 'current_scope' ) )->setValue( null, 'full' );
		// The folder of must-use plugins, one of this process: switching on
		// writes the loader there, and a push takes it along.
		if ( ! \defined( 'WPMU_PLUGIN_DIR' ) ) {
			\define( 'WPMU_PLUGIN_DIR', sys_get_temp_dir() . '/ab-mcp-push-mu-' . getmypid() );
		}
		self::at( self::S );
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
		$_COOKIE  = array();
		foreach ( (array) glob( WPMU_PLUGIN_DIR . '/*' ) as $file ) {
			unlink( $file );
		}
		if ( is_dir( WPMU_PLUGIN_DIR ) ) {
			rmdir( WPMU_PLUGIN_DIR );
		}
	}

	/* ------------------------------------------------------------ helpers */

	/** This site runs at the address: the option home and home_url(). */
	private static function at( string $address ): void {
		$GLOBALS['ab_test_options']['home'] = $address;
		$GLOBALS['ab_test_home']            = $address;
	}

	/**
	 * K1: the option home follows the request (WP_HOME built from the Host
	 * header, or a filter on home, home_from()); the row home stays as
	 * stored (ab_test_home_row, which only the code before the simple rule
	 * read).
	 */
	private static function requested_as( string $home, string $source = 'WP_HOME' ): void {
		self::home_from( $source );
		$GLOBALS['ab_test_home_row']        = $GLOBALS['ab_test_options']['home'];
		$GLOBALS['ab_test_options']['home'] = $home;
		$GLOBALS['ab_test_home']            = $home;
	}

	/** Home does not come from the database: WP_HOME in wp-config.php, a filter on pre_option_home, or one on option_home. */
	private static function home_from( string $source ): void {
		if ( 'WP_HOME' === $source ) {
			if ( ! \defined( 'WP_HOME' ) ) {
				\define( 'WP_HOME', 'https://wp-config.example.test' );
			}
		} elseif ( 'pre_option_home' === $source ) {
			add_filter( 'pre_option_home', static fn() => $GLOBALS['ab_test_home'] );
		} else {
			self::option_home_hooks( true );
		}
	}

	/** The hooks on option_home as WordPress keeps them: _config_wp_home() at 10, with $more a filter of a plugin beside it. */
	private static function option_home_hooks( bool $more ): void {
		$callbacks = array(
			10 => array(
				'_config_wp_home' => array(
					'function'      => '_config_wp_home',
					'accepted_args' => 1,
				),
			),
		);
		add_filter( 'option_home', '_config_wp_home' );
		if ( $more ) {
			$plugin = static fn( $home ) => $home;
			add_filter( 'option_home', $plugin, 20 );
			$callbacks[20] = array(
				'plugin' => array(
					'function'      => $plugin,
					'accepted_args' => 1,
				),
			);
		}
		$GLOBALS['wp_filter']['option_home'] = (object) array( 'callbacks' => $callbacks );
	}

	/** The host pushes the copy to the live site; with $replace, S replaced by L in every stored value. */
	private static function push( bool $replace ): void {
		if ( $replace ) {
			$GLOBALS['ab_test_options'] = self::replaced( $GLOBALS['ab_test_options'] );
		}
		self::at( self::L );
	}

	/** @param mixed $value */
	private static function replaced( $value ) {
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $key => $item ) {
				$out[ is_string( $key ) ? self::replaced( $key ) : $key ] = self::replaced( $item );
			}
			return $out;
		}
		return is_string( $value )
			? str_replace( array( 'https:\/\/staging.example.test', self::S, 'staging.example.test' ), array( 'https:\/\/example.test', self::L, 'example.test' ), $value )
			: $value;
	}

	/** The mark of an address, as the order says. */
	private static function mark( string $address ): string {
		return hash( 'sha256', 'ab-mcp-site|' . preg_replace( '#^https?://#', '', AB_MCP_Staging::normalize_url( $address ) ) );
	}

	/** A record in the option ab_mcp_options as it is stored. */
	private static function raw( string $key ): array {
		$opts = $GLOBALS['ab_test_options'][ AB_MCP_Settings::OPT_OPTIONS ] ?? array();
		return is_array( $opts ) && isset( $opts[ $key ] ) && is_array( $opts[ $key ] ) ? $opts[ $key ] : array();
	}

	/** Change a stored record of ab_mcp_options by hand. */
	private static function change( string $key, callable $change ): void {
		$GLOBALS['ab_test_options'][ AB_MCP_Settings::OPT_OPTIONS ][ $key ] = $change( self::raw( $key ) );
	}

	/** At S: the report of a copy made it the staging site of L, with its key. */
	private static function copy_at_s( string $live = self::L ): void {
		$saved = AB_MCP_Staging::locked( static fn() => AB_MCP_Staging::save_locked( 'staging', $live, 'production', 3, AB_MCP_Staging::SOURCE_COPY ) );
		self::assertIsArray( $saved );
		self::assertIsArray( AB_MCP_Sync_Key::renew() );
		self::assertSame( 'staging', AB_MCP_Staging::role() );
	}

	/** Switch the protection on here, as the page does. */
	private static function protect(): string {
		$on = AB_MCP_Preview_Protection::enable( 3, AB_MCP_Preview_Protection::SOURCE_FORM );
		self::assertTrue( $on['changed'] );
		return $on['password'];
	}

	/** The four situations of R4 at S, each with the protection on: a, b, c and d. */
	private static function situation( string $which ): void {
		if ( 'a' === $which || 'd' === $which ) {
			self::copy_at_s();
		} elseif ( 'b' === $which ) {
			self::assertIsArray( AB_MCP_Staging::save( 'staging', '', null, 3, AB_MCP_Staging::SOURCE_FORM ) );
		}
		self::protect();
		self::assertSame( self::LOCKED, self::visitor(), 'At S the copy is locked.' );
		if ( 'd' === $which ) {
			// A build before this branch: neither record carries a mark.
			foreach ( array( AB_MCP_Staging::KEY, AB_MCP_Preview_Protection::KEY ) as $key ) {
				self::change(
					$key,
					static function ( array $raw ): array {
						unset( $raw['site'], $raw['pushed'] );
						return $raw;
					}
				);
			}
			self::assertSame( self::LOCKED, self::visitor(), 'At S the paired copy of an earlier build stays locked.' );
		}
	}

	/** What a visitor without login and cookie meets: the page, the REST API, the headers, the index, the cache. */
	private static function visitor(): array {
		$ctx                    = array(
			'path'            => '/',
			'request_uri'     => '/',
			'method'          => 'GET',
			'well_known'      => false,
			'oauth_authorize' => false,
			'password'        => null,
			'cookie'          => '',
			'logged_in'       => false,
			'admin'           => false,
			'cron'            => false,
			'xmlrpc'          => false,
			'rest_route'      => false,
			'cli'             => false,
			'robots'          => false,
		);
		$_SERVER['REQUEST_URI'] = '/wp-json/wp/v2/posts';
		$rest                   = AB_MCP_Preview_Protection::gate_rest( null );
		$_SERVER['REQUEST_URI'] = '/';
		$full                   = new WP_REST_Response(
			array(
				'name'       => 'A site',
				'namespaces' => array( 'wp/v2', 'alphabridge/v1' ),
				'routes'     => array( '/' => array() ),
			),
			200
		);
		return array(
			'page'    => AB_MCP_Preview_Protection::frontend_decision( $ctx, AB_MCP_Preview_Protection::state(), time() )['action'],
			'rest'    => $rest instanceof WP_Error ? $rest->get_error_data()['status'] : 'pass',
			'robots'  => array_key_exists( 'X-Robots-Tag', AB_MCP_Preview_Protection::headers( array() ) ),
			'index'   => AB_MCP_Preview_Protection::index( $full, new WP_REST_Request( 'GET', '/' ) ) === $full ? 'full' : 'reduced',
			'nocache' => AB_MCP_Preview_Protection::nocache( false ),
		);
	}

	/** The notice on the screens of wp-admin. */
	private static function notice(): string {
		ob_start();
		try {
			( new AB_MCP_Admin() )->preview_notice();
		} finally {
			$out = (string) ob_get_clean();
		}
		return $out;
	}

	/** The section «Preview protection» of the page «Staging». */
	private static function section(): string {
		$m = new ReflectionMethod( AB_MCP_Admin::class, 'preview_section_html' );
		return (string) $m->invoke( new AB_MCP_Admin() );
	}

	/** A click on a button of the form of the preview protection; returns where it redirected to. */
	private static function click( string $choice, array $more = array() ): string {
		$_POST    = array(
			'action'   => 'ab_mcp_preview_protection',
			'preview'  => $choice,
			'_wpnonce' => 'nonce-ab_mcp_preview_protection',
		) + $more;
		$_REQUEST = $_POST;
		try {
			( new AB_MCP_Admin() )->handle_preview_protection();
		} catch ( AbTestExit $exit ) {
			self::assertSame( 'redirect', $exit->kind, $exit->detail );
			return $exit->detail;
		} finally {
			$_POST    = array();
			$_REQUEST = array();
		}
		self::fail( 'The form ended without a redirect.' );
	}

	/** Send the form «Role of this site». */
	private static function submit( string $role, string $partner = '' ): string {
		$_POST    = array(
			'staging_role' => $role,
			'partner_url'  => $partner,
			'host'         => '',
			'_wpnonce'     => 'nonce-ab_mcp_staging',
		);
		$_REQUEST = $_POST;
		try {
			( new AB_MCP_Admin() )->handle_staging_record();
		} catch ( AbTestExit $exit ) {
			self::assertSame( 'redirect', $exit->kind, $exit->detail );
			return $exit->detail;
		} finally {
			$_POST    = array();
			$_REQUEST = array();
		}
		self::fail( 'The form ended without a redirect.' );
	}

	/** Does a suggestion of the role count blog_public or the protection? */
	private static function suggestion_sources(): array {
		return array_values( array_unique( array_column( AB_MCP_Staging::suggestion()['hints'], 'source' ) ) );
	}

	/** The buttons of sentence 10: the existing form, its nonce, off and keep. */
	private static function assertTwoButtons( string $html, string $where ): void {
		self::assertStringContainsString( self::SATZ_10, $html, $where );
		self::assertStringContainsString( 'name="preview" value="off"', $html, $where );
		self::assertStringContainsString( 'name="preview" value="keep"', $html, $where );
		self::assertStringContainsString( self::KNOPF_LET, $html, $where );
		self::assertStringContainsString( self::KNOPF_KEEP, $html, $where );
		self::assertStringContainsString( 'value="ab_mcp_preview_protection"', $html, $where );
		self::assertStringContainsString( 'nonce-ab_mcp_preview_protection', $html, $where );
		self::assertStringNotContainsString( self::SATZ_4B, $html, $where . ': sentence 10 instead of 4b.' );
	}

	/** The notice of a protection the simple rule holds: its sentence and «Switch off», a plain form of the protection. */
	private static function assertHeld( string $html ): void {
		self::assertStringContainsString( self::SATZ_HELD, $html );
		self::assertStringContainsString( 'name="preview" value="off"', $html );
		self::assertStringContainsString( '>Switch off</button>', $html );
		self::assertStringContainsString( 'nonce-ab_mcp_preview_protection', $html );
		self::assertStringNotContainsString( 'name="inherited"', $html, 'It applies: the form switches it off as the section does.' );
		self::assertStringNotContainsString( self::SATZ_4, $html );
	}

	/** @return array<string,array{0:string,1:bool}> */
	public static function pushes(): array {
		$out = array();
		foreach ( array( 'a' => 'a paired copy', 'b' => 'a copy never paired', 'c' => 'no role', 'd' => 'a paired copy of an earlier build' ) as $which => $label ) {
			$out[ $label . ', addresses as pushed' ] = array( $which, false );
			$out[ $label . ', addresses replaced' ]  = array( $which, true );
		}
		return $out;
	}

	/* -------------------------------------------------------------- R4 */

	#[DataProvider( 'pushes' )]
	public function testR4AfterThePushTheLiveSiteIsNeverLocked( string $which, bool $replace ): void {
		self::situation( $which );
		self::assertTrue( is_file( AB_MCP_Preview_Protection::loader_path() ), 'The loader is there, and the push takes it along.' );
		self::push( $replace );

		self::assertFalse( AB_MCP_Preview_Protection::is_on() );
		self::assertSame( self::OPEN, self::visitor(), 'A visitor gets the page, the REST API and its full index, no X-Robots-Tag, no no-cache.' );
		$state = AB_MCP_Preview_Protection::state();
		self::assertTrue( $state['inherited'] ?? null );
		$summary = AB_MCP_Preview_Protection::summary();
		self::assertFalse( $summary['enabled'] );
		self::assertTrue( $summary['inherited'] ?? null, 'summary(): inherited.' );
		$report = AB_MCP_Tools_Staging::staging_status( array() );
		self::assertTrue( $report['preview_protection']['inherited'] ?? null, 'wp_staging_status: inherited.' );
		self::assertContains( self::SATZ_4, $report['warnings'] );
		$notice = self::notice();
		self::assertStringContainsString( self::SATZ_4, $notice, 'The notice says it.' );
		self::assertStringContainsString( self::SATZ_5, $notice );
		self::assertStringContainsString( 'page=alphabridge-staging#ab-preview', $notice, 'Its link opens the section.' );
		self::assertNotContains( 'blog_public', self::suggestion_sources(), 'The suggestion does not count blog_public while an inherited protection is stored.' );
		self::assertNotContains( 'preview_protection', self::suggestion_sources() );
		self::assertStringContainsString( self::SATZ_3, self::section() );
		self::assertSame( 0, $GLOBALS['ab_test_options']['blog_public'], 'blog_public stays as it came: nothing writes it without a click.' );
	}

	public function testR4AnInheritedProtectionIsNotPersistedByTheNextLoad(): void {
		self::situation( 'a' );
		self::push( false );
		$before = $GLOBALS['ab_test_options'];
		AB_MCP_Preview_Protection::hook();
		self::assertSame( self::OPEN, self::visitor() );
		self::notice();
		self::section();
		self::assertSame( $before, $GLOBALS['ab_test_options'], 'Reading writes nothing.' );
	}

	public function testR4APairedCopyThatMovesStaysLocked(): void {
		self::situation( 'a' );
		self::at( self::N );

		self::assertSame( self::LOCKED, self::visitor(), 'Its pair names another site: the copy rule keeps it locked.' );
		self::assertTrue( AB_MCP_Preview_Protection::is_on() );
		self::assertNotTrue( AB_MCP_Preview_Protection::state()['inherited'] ?? false );
		self::assertSame( 'unconfirmed', AB_MCP_Staging::role() );
		self::assertSame( 'address', AB_MCP_Staging::inherited()['reason'] ?? null );
		self::assertSame( '', self::notice(), 'No notice: the protection applies.' );
	}

	/* -------------------------------------------------------------- R5 */

	public function testR5SwitchOffOverTheInheritedProtectionSetsBlogPublicBack(): void {
		self::situation( 'b' );
		self::push( false );
		self::assertStringContainsString( self::SATZ_4B, self::section(), 'Without the pair as proof: 4b.' );
		self::assertStringNotContainsString( self::SATZ_10, self::section() );
		self::assertStringContainsString( self::SATZ_4B, self::notice() );

		self::assertStringContainsString( 'ab_notice=preview_off', self::click( 'off' ) );
		self::assertSame( '1', $GLOBALS['ab_test_options']['blog_public'], 'Back to the remembered value, where 0 stood.' );
		$state = AB_MCP_Preview_Protection::state();
		self::assertSame( array( false, false, '' ), array( $state['on'], $state['inherited'] ?? null, $state['hash'] ), 'No hash.' );
		self::assertFileDoesNotExist( AB_MCP_Preview_Protection::loader_path(), 'No loader.' );
		self::assertSame( '', self::notice(), 'The notice goes.' );
	}

	public function testR5TheToolSwitchesTheInheritedProtectionOffAndKeepsAValueSetSince(): void {
		self::situation( 'c' );
		// The copy was discouraged before the protection: 0 is remembered.
		self::change(
			AB_MCP_Preview_Protection::KEY,
			static function ( array $raw ): array {
				$raw['blog_public'] = '0';
				return $raw;
			}
		);
		self::push( true );
		// Since then someone let search engines in again.
		$GLOBALS['ab_test_options']['blog_public'] = '1';

		$out = AB_MCP_Tools_Staging::set_preview_protection( array( 'enabled' => false ) );
		self::assertTrue( $out['changed'], 'changed true.' );
		self::assertSame( '1', $GLOBALS['ab_test_options']['blog_public'], 'A setting made since stays.' );
		self::assertSame( '', AB_MCP_Preview_Protection::state()['hash'] );
		self::assertFileDoesNotExist( AB_MCP_Preview_Protection::loader_path() );
		self::assertArrayNotHasKey( 'inherited', AB_MCP_Preview_Protection::summary() );
	}

	public function testR5SwitchingOnOverTheInheritedProtectionAppliesHere(): void {
		self::situation( 'a' );
		self::push( false );
		self::assertNull( AB_MCP_Preview_Protection::renew_password( 3, AB_MCP_Preview_Protection::SOURCE_FORM ), 'A new password stays off.' );

		$password = self::protect();
		self::assertSame( self::LOCKED, self::visitor(), 'On at L.' );
		$raw = self::raw( AB_MCP_Preview_Protection::KEY );
		self::assertSame( self::mark( self::L ), $raw['site'] ?? null, 'With the mark of L.' );
		self::assertTrue( AB_MCP_Preview_Protection::verify_password( $password, $raw['hash'] ), 'A new password.' );
		self::assertSame( '1', $raw['blog_public'], 'The 0 was the inherited protection\'s: its remembered value stays.' );
		self::assertSame( '', self::notice() );
	}

	public function testR5F2WithThePairAsProofSentenceTenWithTwoButtonsAndNothingWritten(): void {
		self::situation( 'a' );
		self::push( false );
		$before = $GLOBALS['ab_test_options'];
		AB_MCP_Preview_Protection::hook();

		self::assertSame( 0, $GLOBALS['ab_test_options']['blog_public'], 'After the next load still 0.' );
		self::assertTwoButtons( self::section(), 'The section «Preview protection»' );
		self::assertTwoButtons( self::notice(), 'The notice' );
		self::assertStringContainsString( 'Switch on', self::section() );
		self::assertStringContainsString( 'Switch off', self::section(), '«Switch off» stays beside them.' );
		self::assertSame( $before, $GLOBALS['ab_test_options'], 'Nothing written.' );
	}

	public function testR5F2LetSearchEnginesIndexThisSiteAgain(): void {
		self::situation( 'a' );
		self::push( true );

		self::assertStringContainsString( 'ab_notice=preview_off', self::click( 'off' ) );
		self::assertSame( '1', $GLOBALS['ab_test_options']['blog_public'] );
		self::assertFalse( AB_MCP_Preview_Protection::is_on() );
		self::assertSame( '', self::notice(), 'The notice goes.' );
		self::assertStringNotContainsString( self::SATZ_10, self::section() );
	}

	public function testR5F2KeepSearchEnginesAway(): void {
		self::situation( 'a' );
		self::push( false );

		self::assertStringContainsString( 'ab_notice=saved', self::click( 'keep' ) );
		self::assertSame( 0, $GLOBALS['ab_test_options']['blog_public'], 'The 0 stays.' );
		$state = AB_MCP_Preview_Protection::state();
		self::assertSame( array( false, false, '' ), array( $state['on'], $state['inherited'] ?? null, $state['hash'] ), 'Off, no hash.' );
		self::assertFileDoesNotExist( AB_MCP_Preview_Protection::loader_path(), 'No loader.' );
		self::assertSame( '', self::notice(), 'The notice goes.' );
		self::assertStringNotContainsString( self::SATZ_10, self::section() );
		self::assertSame( self::OPEN, self::visitor() );
	}

	public function testR5KeepChangesNothingWhereTheProtectionApplies(): void {
		self::protect();
		self::assertStringContainsString( 'ab_notice=saved', self::click( 'keep' ) );
		self::assertTrue( AB_MCP_Preview_Protection::is_on(), 'keep is for an inherited protection alone.' );
	}

	/** @return array<string,array{0:string}> */
	public static function noSentenceTen(): array {
		return array(
			'no pair'             => array( 'b' ),
			'0 remembered'        => array( 'zero' ),
			'blog_public 1 now'   => array( 'one' ),
		);
	}

	#[DataProvider( 'noSentenceTen' )]
	public function testR5F2NoSentenceTenWithoutTheProofOrWithoutAZeroOfItsOwn( string $case ): void {
		self::situation( 'b' === $case ? 'b' : 'a' );
		if ( 'zero' === $case ) {
			self::change(
				AB_MCP_Preview_Protection::KEY,
				static function ( array $raw ): array {
					$raw['blog_public'] = '0';
					return $raw;
				}
			);
		}
		self::push( false );
		if ( 'one' === $case ) {
			$GLOBALS['ab_test_options']['blog_public'] = '1';
		}
		self::assertStringNotContainsString( self::SATZ_10, self::section() );
		self::assertStringNotContainsString( self::SATZ_10, self::notice() );
		self::assertStringContainsString( self::SATZ_4, self::notice(), 'The notice stays with sentence 4.' );
		self::assertSame( 'one' !== $case && 'zero' !== $case, str_contains( self::notice(), self::SATZ_4B ), '4b while blog_public is 0 and switching off sets it back.' );
		self::assertSame( 'zero' === $case, str_contains( self::notice(), self::SATZ_4B_WP ), 'With a 0 remembered, the way of WordPress (B1).' );
	}

	/* -------------------------------------------------------------- R6 */

	/** @return array<string,array{0:string}> */
	public static function confirmed(): array {
		return array(
			'a copy never paired'               => array( 'b' ),
			'a paired copy of an earlier build' => array( 'd' ),
		);
	}

	#[DataProvider( 'confirmed' )]
	public function testR6ConfirmingTheRoleWritesRoleAndProtectionInOneWrite( string $which ): void {
		self::situation( $which );
		self::push( false );

		$writes = ab_test_writes( AB_MCP_Settings::OPT_OPTIONS );
		self::assertStringContainsString( 'ab_notice=staging_saved', self::submit( 'production' ) );
		self::assertSame( 1, ab_test_writes( AB_MCP_Settings::OPT_OPTIONS ) - $writes, 'One update_option of ab_mcp_options.' );
		self::assertSame( 'production', AB_MCP_Staging::role() );
		self::assertSame( str_repeat( '0', 64 ), self::raw( AB_MCP_Preview_Protection::KEY )['site'] ?? null, 'Held as it held: the mark of another address.' );
		self::assertSame( self::OPEN, self::visitor() );
		AB_MCP_Preview_Protection::hook();
		self::assertSame( self::OPEN, self::visitor(), 'Also after the next load.' );
		self::assertStringContainsString( self::SATZ_4, self::notice(), 'The notice stays until someone switches.' );
	}

	public function testR6APushedPairConfirmedOnLiveDoesNotLockIt(): void {
		self::situation( 'a' );
		self::push( false );
		self::assertStringContainsString( 'ab_notice=staging_saved', self::submit( 'production', self::S ) );
		self::assertSame( self::OPEN, self::visitor(), 'A role confirmed here never switches a protection on.' );
	}

	public function testR6AMovedCopyConfirmedAsStagingKeepsItsProtectionWithTheNewMark(): void {
		self::situation( 'a' );
		self::at( self::N );

		self::assertStringContainsString( 'ab_notice=staging_saved', self::submit( 'staging' ) );
		self::assertSame( self::mark( self::N ), self::raw( AB_MCP_Preview_Protection::KEY )['site'] ?? null, 'The mark of N.' );
		self::assertSame( self::LOCKED, self::visitor(), 'It applies.' );
	}

	public function testR6AProtectionOfThisSiteIsWrittenAsItIs(): void {
		self::copy_at_s();
		self::protect();
		$protection = self::raw( AB_MCP_Preview_Protection::KEY );
		self::assertStringContainsString( 'ab_notice=staging_saved', self::submit( 'staging' ) );
		self::assertSame( $protection, self::raw( AB_MCP_Preview_Protection::KEY ) );
		self::assertSame( self::LOCKED, self::visitor() );
	}

	/* -------------------------------------------------------------- R7 */

	public function testR7AFilterOnHomeUrlDoesNotDecideTheProtection(): void {
		self::assertIsArray( AB_MCP_Staging::save( 'staging', self::L, null, 3, AB_MCP_Staging::SOURCE_FORM ) );
		self::protect();
		// The option home is L, home_url() still gives S (a filter pushed along).
		$GLOBALS['ab_test_options']['home'] = self::L;
		self::assertSame( self::S, home_url() );
		self::assertSame( self::OPEN, self::visitor() );
		self::assertStringContainsString( self::SATZ_4, self::notice() );
	}

	/** @return array<string,array{0:string}> */
	public static function languageAddresses(): array {
		return array(
			'a path per language'   => array( self::S . '/en' ),
			'a domain per language' => array( 'https://staging.example.de' ),
		);
	}

	#[DataProvider( 'languageAddresses' )]
	public function testR7ALanguagePluginLeavesTheCopyLocked( string $home_url ): void {
		self::assertIsArray( AB_MCP_Staging::save( 'staging', self::L, null, 3, AB_MCP_Staging::SOURCE_FORM ) );
		$GLOBALS['ab_test_home'] = $home_url;
		self::protect();
		self::assertSame( self::LOCKED, self::visitor() );
		self::assertSame( '', self::notice() );
	}

	/** @return array<string,array{0:mixed}> */
	public static function noHome(): array {
		return array(
			'empty'     => array( '' ),
			'a number'  => array( 5 ),
			'no scheme' => array( 'staging.example.test' ),
		);
	}

	/** @param mixed $home */
	#[DataProvider( 'noHome' )]
	public function testR7AHomeThatNamesNoSiteWritesNoMarkOnTheProtection( $home ): void {
		$GLOBALS['ab_test_options']['home'] = $home;
		self::protect();
		self::assertArrayNotHasKey( 'site', self::raw( AB_MCP_Preview_Protection::KEY ), 'No mark written.' );
		self::assertSame( '', AB_MCP_Settings::this_site_mark(), 'Nothing names this site.' );
	}

	/* -------------------------------------------------------------- G5 */

	/** @return array<string,array{0:string,1:string,2:string,3:array}> */
	public static function unmarked(): array {
		return array(
			'a copy with a pair'         => array( self::S, 'staging', self::L, self::LOCKED ),
			'a copy never paired'        => array( self::S, 'staging', '', self::OPEN ),
			'a live site with a pair'    => array( self::L, 'production', self::S, self::OPEN ),
		);
	}

	#[DataProvider( 'unmarked' )]
	public function testG5AProtectionWithoutAMarkKeepsAPairedCopyLockedAlone( string $here, string $role, string $partner, array $sees ): void {
		self::at( $here );
		$who    = array(
			'user_id'    => 3,
			'user_login' => 'user3',
			'source'     => 'form',
			'at'         => 100,
		);
		$record = array( 'role' => array( 'value' => $role ) + $who );
		if ( '' !== $partner ) {
			$record['pair'] = array(
				'partner_url'  => $partner,
				'partner_role' => AB_MCP_Staging::other_role( $role ),
			) + $who;
		}
		AB_MCP_Settings::set( AB_MCP_Staging::KEY, $record );
		AB_MCP_Settings::set(
			AB_MCP_Preview_Protection::KEY,
			array(
				'on'          => true,
				'hash'        => AB_MCP_Preview_Protection::hash_password( 'x' ),
				'blog_public' => '1',
			)
		);
		$GLOBALS['ab_test_options']['blog_public'] = 0;

		self::assertSame( $sees, self::visitor() );
		self::assertFalse( AB_MCP_Settings::push_state(), 'No push.' );
		$notice = self::notice();
		if ( self::OPEN === $sees ) {
			self::assertStringContainsString( self::SATZ_4, $notice );
			self::assertStringContainsString( self::SATZ_4B, $notice, 'Without a push no sentence 10.' );
			self::assertStringNotContainsString( self::SATZ_10, $notice );
		} else {
			self::assertSame( '', $notice );
		}
	}

	/* ------------------------------------------- after Codex at the end of 1 */

	/** @return array<string,array{0:string}> */
	public static function sources(): array {
		return array(
			'WP_HOME'                     => array( 'WP_HOME' ),
			'a filter on pre_option_home' => array( 'pre_option_home' ),
			'a filter on option_home'     => array( 'option_home' ),
		);
	}

	/** @return array<string,array{0:string,1:string,2:string}> */
	public static function hosts(): array {
		$hosts = array(
			'a copy never paired, a foreign host'                    => array( 'b', 'https://fremd.example.test' ),
			'a copy never paired, a host that names no site'         => array( 'b', 'https://x@fremd.example.test' ),
			'a paired copy, the host of the live site'               => array( 'a', self::L ),
			'a paired copy, www and the host of the live site'       => array( 'a', 'https://www.example.test' ),
			'a paired copy of an earlier build, the host of the live site' => array( 'd', self::L ),
			'a paired copy, a host that names no site'               => array( 'a', 'https://x@fremd.example.test' ),
		);
		$out   = array();
		foreach ( self::sources() as $from => $source ) {
			foreach ( $hosts as $label => $case ) {
				$out[ $label . ', home from ' . $from ] = array_merge( $case, $source );
			}
		}
		return $out;
	}

	#[DataProvider( 'hosts' )]
	public function testK1AHostHeaderNeverOpensTheCopy( string $which, string $home, string $source ): void {
		self::situation( $which );
		self::requested_as( $home, $source );
		self::assertSame( self::LOCKED, self::visitor(), 'Home follows the request: the protection holds, whatever the request names.' );
		self::assertTrue( AB_MCP_Preview_Protection::is_on() );
	}

	public function testA1TheButtonOfSentenceTenSwitchesOffNoProtectionThatAppliesHere(): void {
		self::situation( 'a' );
		self::push( false );
		$notice = self::notice();
		// Switched on here since, in another tab: the notice was not reloaded.
		self::protect();
		$to = self::click( 'off', array( 'inherited' => '1' ) );
		self::assertTrue( AB_MCP_Preview_Protection::is_on(), 'The protection of this address stays.' );
		self::assertSame( self::LOCKED, self::visitor() );
		self::assertStringContainsString( 'ab_notice=preview_stale', $to );
		self::assertStringContainsString( 'name="inherited" value="1"', $notice, 'The buttons of sentence 10 say what the page showed.' );
	}

	public function testA1TheButtonOfSentenceTenActsWhileTheProtectionIsInherited(): void {
		self::situation( 'a' );
		self::push( false );
		self::assertStringContainsString( 'ab_notice=preview_off', self::click( 'off', array( 'inherited' => '1' ) ) );
		self::assertSame( '1', $GLOBALS['ab_test_options']['blog_public'] );
		self::assertSame( '', self::notice() );
	}

	public function testA2ConfirmingTheRoleReadsThePreviewProtectionPastTheCache(): void {
		self::situation( 'b' );
		self::push( false );
		$GLOBALS['ab_test_cache_deletes'] = array();
		self::assertStringContainsString( 'ab_notice=staging_saved', self::submit( 'production' ) );
		self::assertContains( 'options:alloptions', $GLOBALS['ab_test_cache_deletes'] );
		self::assertContains( 'options:' . AB_MCP_Settings::OPT_OPTIONS, $GLOBALS['ab_test_cache_deletes'] );
	}

	public function testA3ARefusedWriteOfBlogPublicKeepsTheRememberedValueAndBothButtons(): void {
		self::situation( 'a' );
		self::push( false );
		add_filter( 'pre_update_option_blog_public', static fn( $value, $old ) => $old, 10, 2 );
		$to    = self::click( 'off', array( 'inherited' => '1' ) );
		$state = AB_MCP_Preview_Protection::state();
		self::assertTrue( $state['inherited'], 'Still stored, still inherited.' );
		self::assertSame( '1', $state['blog_public'], 'The remembered value stays.' );
		self::assertTwoButtons( self::notice(), 'The notice' );
		self::assertStringContainsString( 'ab_notice=preview_kept', $to );
	}

	public function testA4AWwwSpellingOfThePairNamesTheLiveSite(): void {
		self::copy_at_s( 'https://www.example.test' );
		self::protect();
		self::assertSame( self::LOCKED, self::visitor() );
		self::push( false );
		self::assertSame( self::OPEN, self::visitor(), 'www.example.test and example.test are the same site.' );
		self::assertTrue( AB_MCP_Settings::push_state(), 'The pair proves the push.' );
		self::assertStringContainsString( self::SATZ_4, self::notice() );
	}

	public function testB1WithAZeroRememberedTheSentenceNamesTheWayOfWordPress(): void {
		self::situation( 'b' );
		self::change(
			AB_MCP_Preview_Protection::KEY,
			static function ( array $raw ): array {
				$raw['blog_public'] = '0';
				return $raw;
			}
		);
		self::push( false );
		self::assertStringContainsString( self::SATZ_4B_WP, self::notice() );
		self::assertStringNotContainsString( self::SATZ_4B, self::notice() );
		self::assertStringContainsString( self::SATZ_4B_WP, self::section() );
	}

	public function testB2ARefusedWriteOfTheRoleSavesNothingAndCleansNothing(): void {
		self::situation( 'a' );
		self::push( false );
		self::assertNotNull( AB_MCP_Sync_Key::current() );
		add_filter( 'pre_update_option_' . AB_MCP_Settings::OPT_OPTIONS, static fn( $value, $old ) => $old, 10, 2 );
		$to = self::submit( 'production' );
		self::assertSame( 'unconfirmed', AB_MCP_Staging::role(), 'Still inherited.' );
		self::assertNotNull( AB_MCP_Sync_Key::current(), 'Nothing cleaned up: the key stays.' );
		self::assertStringContainsString( 'ab_notice=staging_trust_staging_store', $to );
	}

	public function testB4AHomeThatNamesNoSiteIsNoProofOfAnotherSite(): void {
		self::situation( 'a' );
		self::push( true );
		$GLOBALS['ab_test_options']['home'] = 'example.test';
		self::assertSame( self::OPEN, self::visitor(), 'Without a form of its own address no «another site».' );
	}

	/* ---------------------------------- the simple rule (Steuerung 19.12. 04:0x) */

	/** @return array<string,array{0:string,1:string}> */
	public static function held(): array {
		$cases = array(
			'k1-alias' => 'K1: switched on under another host, a visitor at the address of the row',
			'k1b'      => 'K1b: the row names the live site, the mark the copy, a request with the host of the live site',
			'k1c'      => 'K1c: home not among the options loaded with every request, a foreign host',
			'fixed'    => 'home fixed and equal to the row: the copy pushed to the live site',
		);
		$out   = array();
		foreach ( self::sources() as $from => $source ) {
			foreach ( $cases as $case => $label ) {
				$out[ $label . ', home from ' . $from ] = array( $case, $source[0] );
			}
		}
		return $out;
	}

	#[DataProvider( 'held' )]
	public function testRuleWhereHomeDoesNotComeFromTheDatabaseTheProtectionHoldsWithTheNotice( string $case, string $source ): void {
		if ( 'k1-alias' === $case ) {
			self::assertIsArray( AB_MCP_Staging::save( 'staging', '', null, 3, AB_MCP_Staging::SOURCE_FORM ) );
			self::requested_as( 'https://alias.example.test', $source );
			self::protect();
			self::at( self::S );
		} elseif ( 'k1b' === $case ) {
			self::copy_at_s();
			self::protect();
			self::home_from( $source );
			$GLOBALS['ab_test_home_row'] = self::L;
			self::at( self::L );
		} elseif ( 'k1c' === $case ) {
			self::situation( 'b' );
			self::requested_as( 'https://fremd.example.test', $source );
			$GLOBALS['ab_test_home_row'] = null;
		} else {
			self::situation( 'a' );
			self::push( true );
			self::home_from( $source );
		}
		self::assertSame( self::LOCKED, self::visitor(), 'Home does not come from the database: the protection holds until someone switches it off.' );
		self::assertTrue( AB_MCP_Preview_Protection::is_on() );
		self::assertHeld( self::notice() );
	}

	public function testRuleSwitchOffInTheNoticeOpensTheLiveSite(): void {
		self::situation( 'a' );
		self::push( true );
		self::home_from( 'WP_HOME' );
		self::assertSame( self::LOCKED, self::visitor() );
		self::assertStringContainsString( 'ab_notice=preview_off', self::click( 'off' ) );
		self::assertSame( self::OPEN, self::visitor() );
		self::assertSame( '1', $GLOBALS['ab_test_options']['blog_public'], 'The remembered value goes back.' );
		self::assertSame( '', self::notice(), 'The notice goes.' );
	}

	public function testRuleNamedLimitATechnicalAddressInTheRowKeepsTheLiveSiteLockedWithTheNotice(): void {
		self::situation( 'a' );
		// WP_HOME and the pair name the public address of the live site, the
		// row a technical one the host wrote with the push.
		self::push( true );
		self::home_from( 'WP_HOME' );
		$GLOBALS['ab_test_home_row'] = 'https://live-4711.host.example.test';
		self::assertTrue( AB_MCP_Settings::push_state(), 'The pair proves the push.' );
		self::assertSame( self::LOCKED, self::visitor(), 'The live site stays locked until someone switches off.' );
		self::assertHeld( self::notice() );
	}

	public function testRuleTheFilterOfWordPressAloneLeavesItToTheAddress(): void {
		self::situation( 'a' );
		self::push( true );
		self::option_home_hooks( false );
		self::assertSame( self::OPEN, self::visitor(), '_config_wp_home() alone: home comes from the database, the address decides.' );
		$notice = self::notice();
		self::assertStringContainsString( self::SATZ_4, $notice );
		self::assertStringNotContainsString( self::SATZ_HELD, $notice );
	}

	public function testRuleAProtectionOnHereGoesOffThoughBlogPublicStaysZero(): void {
		self::situation( 'b' );
		add_filter( 'pre_update_option_blog_public', static fn( $value, $old ) => $old, 10, 2 );
		self::assertStringContainsString( 'ab_notice=preview_off', self::click( 'off' ) );
		self::assertFalse( AB_MCP_Preview_Protection::state()['on'] );
		self::assertSame( self::OPEN, self::visitor(), 'A blog_public WordPress holds at 0 never keeps the visitors out.' );
	}

	public function testRuleTheToolSaysWhyNothingWasSwitchedOff(): void {
		self::situation( 'a' );
		self::push( false );
		add_filter( 'pre_update_option_blog_public', static fn( $value, $old ) => $old, 10, 2 );
		$out = AB_MCP_Tools_Staging::set_preview_protection( array( 'enabled' => false ) );
		self::assertFalse( $out['changed'] );
		self::assertTrue( $out['kept'] ?? null, 'kept, as the form says preview_kept.' );
		self::assertStringContainsString( 'did not read back', $out['kept_note'] ?? '' );
		self::assertTrue( AB_MCP_Preview_Protection::state()['inherited'], 'Still stored, still inherited.' );
	}
}
