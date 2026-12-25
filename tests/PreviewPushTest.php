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
 * - Thomas 19.12.: the live site is never locked unless the protection was
 *   switched on at exactly this site. Only the option home decides, wherever
 *   it comes from (WP_HOME, a filter): after a push a visitor of the live
 *   site never meets the password page, with or without a pair, with the
 *   row home rewritten, left as it was or set to a technical address, and
 *   with www. The counter case stays a named limit: a WP_HOME of the live
 *   site that names the copy (sentence 11 on «Staging»).
 * - K1, a named limit: where home follows the request and the server takes
 *   foreign host names, a request under another host passes the protection
 *   of a copy; where WP_HOME is set, the section says so and names the
 *   password protection of the host.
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

	// The wording Thomas accepted on 20.12.2026 (saetze-push-neu-2012.md);
	// the names keep the numbers of the list before it: SATZ_3 and SATZ_4
	// are both sentence 3 now (the state line and the notice), SATZ_10 is
	// sentence 4 (the start of 4b too, so it is looked for as its own
	// paragraph), SATZ_4B_WP sentence 5, ZEILE_ON sentence 6, SATZ_11B
	// sentence 7, SATZ_HOST sentence 8. 4b and 11c in the words the steering
	// gave on 20.12.2026 for push-saetze-offen.md, 11c since 24.12.2026 with
	// what the person can do, and the technical line small under it
	// (ZEILE_11C_HOST); the assistant keeps its own words (KI_4).
	const SATZ_2     = 'This site has a new address. Is it your live site or a staging copy? Choose below.';
	const SATZ_3     = 'The password protection of your staging copy is off here. Visitors can see this site.';
	const SATZ_4     = self::SATZ_3;
	const KI_4       = 'A password protection is stored on this site, but it does not apply at this address. Visitors see this site.';
	const SATZ_4B    = 'Search engines are still blocked on this site, as they were on your staging copy. To allow them again, click “Switch off” under Password protection.';
	const SATZ_4B_WP = 'Search engines are blocked on this site. To allow them, open Settings → Reading in WordPress.';
	const SATZ_5     = 'Open Password protection';
	const SATZ_10    = 'Search engines are still blocked on this site, as they were on your staging copy.';
	const KNOPF_LET  = 'Allow search engines';
	const KNOPF_KEEP = 'Keep them blocked';
	const SATZ_HOST  = 'On this server the password may not stop every visitor. To be safe, also use the password protection of your host.';
	const ZEILE_ON   = 'On. Visitors of %s need the password. Search engines are blocked until you switch this off.';
	const ZEILE_PRIV = 'Private: visitors cannot see this site';
	const K2         = 'Private: only people who can log in to this copy see it.';
	const SATZ_11B   = 'Is this your live site, and nobody switched this on? Then it still uses the address of your staging copy. Correct it under Settings → General.';
	const SATZ_11C   = 'Is this your live site, and nobody switched this on? Then it still uses the address of your staging copy. What you can do: open the file manager of your hosting. First make a copy of the file wp-config.php. Then open it and put the address of your live site in the line with WP_HOME.';
	const ZEILE_11C_HOST = 'Technical detail: WP_HOME in wp-config.php still names the staging copy.';

	/** One live site in two spellings of its internationalized name (Weg 2). */
	const IDN_U = 'https://bücher.example.test';
	const IDN_A = 'https://xn--bcher-kva.example.test';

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
		require_once __DIR__ . '/../includes/sync/class-sync-grant.php';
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
	 * stored, and nothing reads it.
	 */
	private static function requested_as( string $home, string $source = 'WP_HOME' ): void {
		self::home_from( $source );
		self::at( $home );
	}

	/** WP_HOME in wp-config.php names the address: WordPress gives it for the option home, whatever the row holds. */
	private static function wp_home_names( string $address ): void {
		\define( 'WP_HOME', $address );
		self::at( $address );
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

	/**
	 * The host pushes the copy to the live site; with $replace, S replaced
	 * in every stored value (the row home with it) by $to, L unless named.
	 */
	private static function push( bool $replace, string $to = self::L ): void {
		if ( $replace ) {
			$GLOBALS['ab_test_options'] = self::replaced( $GLOBALS['ab_test_options'], $to );
		}
		self::at( $replace ? $to : self::L );
	}

	/** @param mixed $value */
	private static function replaced( $value, string $to = self::L ) {
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $key => $item ) {
				$out[ is_string( $key ) ? self::replaced( $key, $to ) : $key ] = self::replaced( $item, $to );
			}
			return $out;
		}
		$host = (string) wp_parse_url( $to, PHP_URL_HOST );
		return is_string( $value )
			? str_replace( array( 'https:\/\/staging.example.test', self::S, 'staging.example.test' ), array( 'https:\/\/' . $host, $to, $host ), $value )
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

	/**
	 * Switch the protection on here, as the page does on a staging copy. Where
	 * no role is confirmed, as a build before 4.23.0 stored it, which switched
	 * it on anywhere: since then only a staging copy is closed (share()).
	 */
	private static function protect(): void {
		if ( 'staging' === AB_MCP_Staging::role() ) {
			self::assertTrue( AB_MCP_Preview_Protection::share( 3, AB_MCP_Preview_Protection::SOURCE_FORM )['changed'] );
			return;
		}
		$mark = AB_MCP_Settings::this_site_mark();
		AB_MCP_Settings::set(
			AB_MCP_Preview_Protection::KEY,
			array(
				'on'          => true,
				'hash'        => AB_MCP_Preview_Protection::hash_password( 'x' ),
				'blog_public' => AB_MCP_Preview_Protection::state()['blog_public'] ?? '1',
				'since'       => time(),
				'user_id'     => 3,
				'user_login'  => 'user3',
				'source'      => 'form',
			) + ( '' !== $mark ? array( 'site' => $mark ) : array() )
		);
		update_option( 'blog_public', 0 );
		AB_MCP_Preview_Protection::write_loader();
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

	/**
	 * A protection that applies here (Weg 1): the card of a staging copy, or
	 * the state line of the section elsewhere, says whether it is private or
	 * shared; sentence 11b (or 11c where WP_HOME is set) stands with it; no
	 * notice on the screens of wp-admin, on none of them.
	 */
	private static function assertSectionSaysItApplies( string $at, string $satz = self::SATZ_11B ): void {
		$section = self::section();
		$shared  = AB_MCP_Preview_Protection::state()['shared'];
		if ( 'staging' === AB_MCP_Staging::role() ) {
			self::assertStringContainsString( $shared ? '<p class="ab-share__state">Shared until ' : '<p class="ab-share__state">' . self::K2, $section, 'The card says it.' );
		} else {
			self::assertStringContainsString( '<p class="ab-direct__status ab-preview-status">' . ( $shared ? sprintf( self::ZEILE_ON, $at ) : self::ZEILE_PRIV ) . '</p>', $section, 'The state line.' );
			self::assertStringContainsString( '<p class="ab-note ab-preview-since">Switched on ', $section, 'Small under it: since when, by whom.' );
		}
		$host = self::SATZ_11C === $satz ? '<br><small class="ab-preview__live-host">' . self::ZEILE_11C_HOST . '</small>' : '';
		self::assertStringContainsString( '<p class="ab-note ab-preview__live">' . $satz . $host . '</p>', $section, 'With it; under 11c, small, the technical line.' );
		self::assertStringNotContainsString( self::SATZ_11B === $satz ? self::SATZ_11C : self::SATZ_11B, $section );
		if ( '' === $host ) {
			self::assertStringNotContainsString( self::ZEILE_11C_HOST, $section, 'Without WP_HOME no technical line.' );
		}
		foreach ( array( null, 'alphabridge-staging', 'alphabridge' ) as $page ) {
			$_GET = null === $page ? array() : array( 'page' => $page );
			self::assertSame( '', self::notice(), 'No notice in wp-admin: ' . ( $page ?? 'Dashboard' ) . '.' );
		}
		$_GET = array();
	}

	/** What the page «Staging» says of the protection: the card of a staging copy or the section elsewhere, without the password. */
	private static function section(): string {
		$html = '';
		foreach ( array( 'share_card_html', 'preview_section_html' ) as $part ) {
			$html .= ( new ReflectionMethod( AB_MCP_Admin::class, $part ) )->invoke( new AB_MCP_Admin() );
		}
		$password = AB_MCP_Preview_Protection::share_password();
		return null === $password ? $html : str_replace( $password, '…', $html );
	}

	/** A click on a button of the form of the preview protection, of a page as it stands now or as $more says; returns where it redirected to. */
	private static function click( string $choice, array $more = array() ): string {
		$_POST    = $more + array(
			'action'   => 'ab_mcp_preview_protection',
			'preview'  => $choice,
			'shown'    => AB_MCP_Preview_Protection::fingerprint(),
			'_wpnonce' => 'nonce-ab_mcp_preview_protection',
		);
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
		self::assertStringContainsString( '<p>' . self::SATZ_10 . '</p>', $html, $where );
		self::assertStringContainsString( 'name="preview" value="off"', $html, $where );
		self::assertStringContainsString( 'name="preview" value="keep"', $html, $where );
		self::assertStringContainsString( self::KNOPF_LET, $html, $where );
		self::assertStringContainsString( self::KNOPF_KEEP, $html, $where );
		self::assertStringContainsString( 'value="ab_mcp_preview_protection"', $html, $where );
		self::assertStringContainsString( 'nonce-ab_mcp_preview_protection', $html, $where );
		self::assertStringNotContainsString( self::SATZ_4B, $html, $where . ': sentence 10 instead of 4b.' );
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
		self::assertContains( self::KI_4, $report['warnings'], 'The assistant keeps its own words.' );
		$notice = self::notice();
		self::assertStringContainsString( self::SATZ_4, $notice, 'The notice says it.' );
		self::assertStringContainsString( self::SATZ_5, $notice );
		self::assertStringContainsString( 'page=alphabridge-staging#ab-preview', $notice, 'Its link opens the section.' );
		self::assertNotContains( 'blog_public', self::suggestion_sources(), 'The suggestion does not count blog_public while an inherited protection is stored.' );
		self::assertNotContains( 'preview_protection', self::suggestion_sources() );
		self::assertStringContainsString( self::SATZ_3, self::section() );
		self::assertStringNotContainsString( self::SATZ_11B, self::section(), 'Inherited: nothing is closed, so no 11b.' );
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
		self::assertSectionSaysItApplies( self::N );
	}

	/* -------------------------------------------------------------- R5 */

	public function testR5SwitchOffOverTheInheritedProtectionSetsBlogPublicBack(): void {
		self::situation( 'b' );
		self::push( false );
		self::assertStringContainsString( self::SATZ_4B, self::section(), 'Without the pair as proof: 4b.' );
		self::assertStringNotContainsString( '<p>' . self::SATZ_10 . '</p>', self::section() );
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

	/** Since 4.23.0 only a staging copy is closed: over an inherited protection, once a person confirmed the role staging here. */
	public function testR5SwitchingOnOverTheInheritedProtectionAppliesOnlyOnceTheSiteIsAStagingCopy(): void {
		self::situation( 'a' );
		self::push( false );
		self::assertSame( 'not_staging', AB_MCP_Preview_Protection::share( 3, AB_MCP_Preview_Protection::SOURCE_FORM )['error'], 'Not on the live site.' );
		self::assertSame( self::OPEN, self::visitor() );

		self::assertStringContainsString( 'ab_notice=staging_saved', self::submit( 'staging' ) );
		self::assertSame( self::OPEN, self::visitor(), 'The role alone closes nothing.' );
		self::protect();
		self::assertSame( self::LOCKED, self::visitor(), 'On at L.' );
		$raw = self::raw( AB_MCP_Preview_Protection::KEY );
		self::assertSame( self::mark( self::L ), $raw['site'] ?? null, 'With the mark of L.' );
		self::assertSame( '1', $raw['blog_public'], 'The 0 was the inherited protection\'s: its remembered value stays.' );
		self::assertSectionSaysItApplies( self::L );
	}

	/**
	 * Prüft: sharing and making private decide on the settings as they are
	 * stored, not as this request read them, and read them again after.
	 * Sonst: a window that has been open for a while overwrites what another
	 * one decided a moment ago.
	 */
	public function testSharingAndMakingPrivateReadPastTheCacheBeforeAndAfterTheyWrite(): void {
		self::copy_at_s();
		foreach ( array( 'share', 'make_private' ) as $way ) {
			$GLOBALS['ab_test_cache_deletes'] = array();
			$before                           = null;
			add_filter(
				'pre_update_option_' . AB_MCP_Settings::OPT_OPTIONS,
				static function ( $value ) use ( &$before ) {
					$before = $before ?? $GLOBALS['ab_test_cache_deletes'];
					return $value;
				}
			);
			self::assertSame( '', AB_MCP_Preview_Protection::$way( 3, AB_MCP_Preview_Protection::SOURCE_FORM )['error'] );
			$both = array( 'options:alloptions', 'options:' . AB_MCP_Settings::OPT_OPTIONS );
			self::assertSame( $both, $before, $way . ': before the write.' );
			self::assertSame( array_merge( $both, $both ), $GLOBALS['ab_test_cache_deletes'], $way . ': and after it.' );
		}
	}

	/* ------------------------------ a new copy begins without the sharing */

	/** Which password and cookie of the copy at S open this site now? */
	private static function opens( string $password, string $hash ): array {
		$state  = AB_MCP_Preview_Protection::state();
		$cookie = AB_MCP_Preview_Protection::cookie_value( $hash, time() + 3600 );
		return array(
			'accept' === AB_MCP_Preview_Protection::frontend_decision( array( 'method' => 'POST', 'password' => $password ), $state, time() )['action'],
			'pass' === AB_MCP_Preview_Protection::frontend_decision( array( 'method' => 'GET', 'cookie' => $cookie ), $state, time() )['action'],
			AB_MCP_Preview_Protection::share_password() === $password,
			$state['ended'] > 0,
		);
	}

	/** Share the copy at S; its password and its hash. */
	private static function shared_at_s(): array {
		self::copy_at_s();
		$password = AB_MCP_Preview_Protection::share( 3, AB_MCP_Preview_Protection::SOURCE_FORM )['password'];
		$hash     = AB_MCP_Preview_Protection::state()['hash'];
		self::assertSame( array( true, true, true, false ), self::opens( $password, $hash ), 'At S it is shared.' );
		return array( $password, $hash );
	}

	/**
	 * Prüft: a copy of the copy at another address, with the same database
	 * and the same salts, is closed and not shared, also once a person
	 * confirms its role there; it can be shared anew.
	 * Sonst: whoever was sent the password of one copy opens the next one.
	 */
	public function testACopyAtAnotherAddressBeginsWithoutTheSharing(): void {
		list( $password, $hash ) = self::shared_at_s();
		self::at( self::N );
		self::assertSame( self::LOCKED, self::visitor() );
		self::assertSame( array( false, false, false, false ), self::opens( $password, $hash ) );
		self::assertStringContainsString( 'ab_notice=staging_saved', self::submit( 'staging' ) );
		self::assertSame( array( false, false, false, false ), self::opens( $password, $hash ), 'The confirmed role does not bring it back.' );
		AB_MCP_Preview_Protection::hook();
		$raw = self::raw( AB_MCP_Preview_Protection::KEY );
		self::assertSame( array( true, '!', false, false, false ), array( $raw['on'], $raw['hash'], isset( $raw['share_password'] ), isset( $raw['share_of'] ), isset( $raw['until'] ) ), 'The first load takes hash and seal of the other copy away.' );
		self::assertSame( self::LOCKED, self::visitor() );

		$new = AB_MCP_Preview_Protection::share( 3, AB_MCP_Preview_Protection::SOURCE_FORM );
		self::assertSame( array( true, true, true, false ), self::opens( $new['password'], AB_MCP_Preview_Protection::state()['hash'] ) );
	}

	/** @return array<string,array{0:string}> What happens first on the copy cloned again. */
	public static function firstOnTheClone(): array {
		return array(
			'a request ends, before any load'      => array( 'end' ),
			'the plugin loads'                     => array( 'load' ),
			'someone shares, in the first request' => array( 'share' ),
		);
	}

	/**
	 * Prüft: the copy goes to the live site while it is shared, and is cloned
	 * again from there to the same address: the new copy is not shared, from
	 * its first request on, and stays so after the clone got its own value.
	 * Sonst: the client of the last round opens the copy of the next one.
	 */
	#[DataProvider( 'firstOnTheClone' )]
	public function testACopyClonedAgainAfterAPushBeginsWithoutTheSharing( string $first ): void {
		list( $password, $hash ) = self::shared_at_s();
		self::push( false );
		self::assertSame( self::OPEN, self::visitor(), 'The live site is not locked.' );
		// A connection made on the live site since the push tells the clone (cloned_after_push()).
		$GLOBALS['ab_test_options'][ AB_MCP_Settings::OPT_TOKENS ] = array( AB_MCP_Settings::marked( array( 'id' => 'made-on-live' ) ) );
		self::at( self::S );
		self::assertTrue( AB_MCP_Settings::cloned_after_push(), 'S again, from the live site.' );

		if ( 'load' === $first ) {
			AB_MCP_Preview_Protection::hook();
		} elseif ( 'share' === $first ) {
			$password = AB_MCP_Preview_Protection::share( 3, AB_MCP_Preview_Protection::SOURCE_FORM )['password'];
			$hash     = AB_MCP_Preview_Protection::state()['hash'];
		}
		$opens = 'share' === $first ? array( true, true, true, false ) : array( false, false, false, false );
		self::assertSame( $opens, self::opens( $password, $hash ) );
		AB_MCP_Staging::at_shutdown();
		self::assertFalse( AB_MCP_Settings::cloned_after_push(), 'The clone has its own value.' );
		self::assertSame( $opens, self::opens( $password, $hash ), 'And nothing changes with it.' );
		AB_MCP_Preview_Protection::hook();
		self::assertSame( $opens, self::opens( $password, $hash ) );
		self::assertSame( self::LOCKED, self::visitor() );
	}

	public function testR5F2WithThePairAsProofSentenceTenWithTwoButtonsAndNothingWritten(): void {
		self::situation( 'a' );
		self::push( false );
		$before = $GLOBALS['ab_test_options'];
		AB_MCP_Preview_Protection::hook();

		self::assertSame( 0, $GLOBALS['ab_test_options']['blog_public'], 'After the next load still 0.' );
		self::assertTwoButtons( self::section(), 'The section «Preview protection»' );
		self::assertTwoButtons( self::notice(), 'The notice' );
		self::assertStringNotContainsString( 'Switch on<', self::section(), 'No button closes a live site.' );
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
		self::assertStringNotContainsString( '<p>' . self::SATZ_10 . '</p>', self::section() );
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
		self::assertStringNotContainsString( '<p>' . self::SATZ_10 . '</p>', self::section() );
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
		self::assertStringNotContainsString( '<p>' . self::SATZ_10 . '</p>', self::section() );
		self::assertStringNotContainsString( '<p>' . self::SATZ_10 . '</p>', self::notice() );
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
		self::assertSectionSaysItApplies( self::S );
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
			self::assertStringNotContainsString( '<p>' . self::SATZ_10 . '</p>', $notice );
		} else {
			self::assertSectionSaysItApplies( $here );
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

	/** @return array<string,array{0:string,1:string,2:array,3:string}> */
	public static function k1(): array {
		$hosts = array(
			'K1: a copy never paired, a foreign host'      => array( 'b', 'https://fremd.example.test', self::OPEN ),
			'K1b: a paired copy, the host of the live site' => array( 'a', self::L, self::OPEN ),
			'a paired copy, a foreign host'                 => array( 'a', 'https://fremd.example.test', self::LOCKED ),
		);
		$out   = array();
		foreach ( self::sources() as $from => $source ) {
			foreach ( $hosts as $label => $case ) {
				$out[ $label . ', home from ' . $from ] = array_merge( $case, $source );
			}
		}
		return $out;
	}

	/**
	 * K1, a named limit (Thomas 19.12.: in doubt the protection is open):
	 * where home follows the request and the server takes foreign host
	 * names, a request under another host passes the protection of a copy;
	 * a paired copy stays locked under any host but that of its live site
	 * (the copy rule). K1c (home not among the options loaded with every
	 * request) is gone with the row: nothing reads it.
	 */
	#[DataProvider( 'k1' )]
	public function testK1NamedLimitAHostHeaderCanPassTheProtectionOfACopy( string $which, string $home, array $sees, string $source ): void {
		self::situation( $which );
		self::requested_as( $home, $source );
		self::assertSame( $sees, self::visitor() );
		self::assertSame( self::LOCKED === $sees, AB_MCP_Preview_Protection::is_on() );
	}

	public function testK1WhereWpHomeIsSetTheSectionNamesThePasswordProtectionOfTheHost(): void {
		self::situation( 'b' );
		self::assertStringNotContainsString( self::SATZ_HOST, self::section(), 'Without WP_HOME no sentence.' );
		self::home_from( 'WP_HOME' );
		$section = self::section();
		self::assertStringContainsString( '<p class="ab-note ab-preview__host">' . self::SATZ_HOST . '</p>', $section, 'On, with WP_HOME: shown.' );
		self::assertStringNotContainsString( self::SATZ_HOST, self::notice(), 'Only in the section.' );
	}

	public function testK1TheSentenceOnTheHostStandsOnlyWhileTheProtectionIsOn(): void {
		self::home_from( 'WP_HOME' );
		self::assertSame( '', self::section(), 'Off, no copy: nothing at all.' );
		self::situation( 'a' );
		self::push( false );
		self::assertSame( self::OPEN, self::visitor() );
		self::assertStringNotContainsString( self::SATZ_HOST, self::section(), 'Inherited: nothing is closed.' );
	}

	public function testA1TheButtonOfSentenceTenSwitchesOffNoProtectionThatAppliesHere(): void {
		self::situation( 'a' );
		self::push( false );
		$notice = self::notice();
		// Switched on here since, in another tab: the notice was not reloaded.
		self::protect();
		self::assertSame( 1, preg_match( '/name="shown" value="([0-9a-f]*)"/', $notice, $m ) );
		self::assertStringContainsString( 'ab_notice=preview_stale', self::click( 'off', array( 'inherited' => '1', 'shown' => $m[1] ) ) );
		self::assertTrue( AB_MCP_Preview_Protection::is_on() );
		$to = self::click( 'off', array( 'inherited' => '1' ) );
		self::assertTrue( AB_MCP_Preview_Protection::is_on(), 'The protection of this address stays, by the second check alone too.' );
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

	/**
	 * Prüft: where the row home does not name the address of this site, so
	 * that the table may be another site's, no button promises to change what
	 * search engines may do: the page names the setting of WordPress, and
	 * switching off takes the protection away and leaves the setting.
	 * Sonst: the button fails and blames the database.
	 */
	public function testA3WhereTheTableMayBeAnotherSitesThePageNamesTheSettingOfWordPress(): void {
		self::situation( 'a' );
		self::push( false );
		$GLOBALS['ab_test_home'] = self::N;
		foreach ( array( self::notice(), self::section() ) as $html ) {
			self::assertStringContainsString( self::SATZ_4B_WP, $html );
			self::assertStringNotContainsString( self::KNOPF_LET, $html );
		}
		$before = $GLOBALS['ab_test_options']['blog_public'];
		self::assertStringContainsString( 'ab_notice=preview_off', self::click( 'off' ) );
		self::assertFalse( AB_MCP_Preview_Protection::state()['inherited'] );
		self::assertSame( $before, $GLOBALS['ab_test_options']['blog_public'] );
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

	/* --------------------------- Thomas 19.12.: after a push Live is never locked */

	/** @return array<string,array{0:string}> */
	public static function livePushes(): array {
		return array(
			'the row home rewritten, home from a filter on option_home' => array( 'rewritten' ),
			'the row home left as it was, WP_HOME names the live site'  => array( 'left' ),
			'the row home on a technical address, WP_HOME and the pair name the public one' => array( 'technical' ),
			'www: the pair names www.example.test, WP_HOME example.test' => array( 'www' ),
			'without a pair, home from a filter on pre_option_home'     => array( 'unpaired' ),
			'with a pair, a build before this branch, WP_HOME names the live site' => array( 'paired' ),
		);
	}

	/**
	 * Thomas 19.12.: «passwortsperre- live soll NIE ungefragt einfach für
	 * besucher gesperrt werden». Wherever home comes from, only the address
	 * decides: the protection came with the push and does not apply here.
	 */
	#[DataProvider( 'livePushes' )]
	public function testThomasAfterAPushTheLiveSiteNeverShowsThePasswordPage( string $case ): void {
		if ( 'rewritten' === $case ) {
			self::situation( 'a' );
			self::push( true );
			self::option_home_hooks( true );
		} elseif ( 'left' === $case ) {
			self::situation( 'a' );
			self::push( false );
			self::wp_home_names( self::L );
		} elseif ( 'technical' === $case ) {
			self::situation( 'a' );
			self::push( true, 'https://live-4711.host.example.test' );
			self::wp_home_names( self::L );
		} elseif ( 'www' === $case ) {
			self::copy_at_s( 'https://www.example.test' );
			self::protect();
			self::push( true );
			self::wp_home_names( self::L );
		} elseif ( 'unpaired' === $case ) {
			self::situation( 'b' );
			self::push( true );
			self::home_from( 'pre_option_home' );
		} else {
			self::situation( 'd' );
			self::push( false );
			self::wp_home_names( self::L );
		}
		self::assertSame( self::OPEN, self::visitor(), 'A visitor of the live site gets the page, never the password page.' );
		self::assertFalse( AB_MCP_Preview_Protection::is_on() );
		self::assertTrue( AB_MCP_Preview_Protection::state()['inherited'] );
		self::assertStringContainsString( self::SATZ_4, self::notice(), 'The notice says the protection does not apply here.' );
	}

	/**
	 * The counter case, a named limit (sentence 11): the wp-config.php of the
	 * live site names the copy, so WordPress gives the address of the copy
	 * for home, and the live site reads as the copy, whose protection
	 * applies. «Staging» says it with sentence 11 (StagingPushTest); the
	 * section «Preview protection» with its state line and sentence 11c
	 * (Weg 1), no notice in wp-admin.
	 */
	public function testThomasCounterCaseWpHomeOfTheLiveSiteNamesTheCopyAndTheProtectionApplies(): void {
		self::situation( 'a' );
		self::push( true );
		self::wp_home_names( self::S );
		self::assertSame( self::LOCKED, self::visitor() );
		self::assertTrue( AB_MCP_Preview_Protection::is_on() );
		self::assertSectionSaysItApplies( self::S, self::SATZ_11C );
	}

	/**
	 * Weg 1, the counter case without WP_HOME, a named limit: the host
	 * pushed the copy and left the row home on the address of the copy, so
	 * the live site reads as the copy, whose protection applies. The section
	 * «Preview protection» says it in its state line, with the address, and
	 * sentence 11b under it says what to do; no notice in wp-admin.
	 */
	public function testWeg1TheRowHomeOfTheLiveSiteStillNamesTheCopyAndTheSectionSaysIt(): void {
		self::situation( 'a' );
		// The push: database and files of S on L, the row home left on S,
		// no WP_HOME and no filter: WordPress gives S for home.
		self::assertSame( self::S, get_option( 'home' ) );
		self::assertFalse( \defined( 'WP_HOME' ) );
		self::assertSame( self::LOCKED, self::visitor(), 'The limit: the live site reads as the copy.' );
		self::assertSectionSaysItApplies( self::S );
	}

	/* ------------------------- Weg 2: the pair and home in two spellings of a name */

	/** @return array<string,array{0:string,1:string}> */
	public static function idnSpellings(): array {
		return array(
			'the pair in Unicode, home as xn--' => array( self::IDN_U, self::IDN_A ),
			'the pair as xn--, home in Unicode' => array( self::IDN_A, self::IDN_U ),
			'the pair in Unicode with www., home as xn--' => array( 'https://www.bücher.example.test', self::IDN_A ),
		);
	}

	/**
	 * Weg 2: the pair and home name the live site, one in Unicode, the other
	 * as its xn-- name. Both go through idn_to_ascii(): the same site, the
	 * push is proved, and a visitor of the live site gets the page.
	 */
	#[DataProvider( 'idnSpellings' )]
	public function testWeg2ThePairAndHomeInTwoSpellingsOfOneNameLeaveTheLiveSiteOpen( string $pair, string $home ): void {
		self::copy_at_s( $pair );
		self::protect();
		self::assertSame( self::LOCKED, self::visitor(), 'At S the copy is locked.' );
		self::push( true, $home );
		self::assertSame( self::OPEN, self::visitor(), 'A visitor of the live site gets the page, never the password page.' );
		self::assertTrue( AB_MCP_Preview_Protection::state()['inherited'] );
		self::assertTrue( AB_MCP_Settings::push_state(), 'The pair proves the push.' );
		self::assertStringContainsString( self::SATZ_4, self::notice() );
	}

	/** Weg 2: a copy paired in Unicode that moves to another address stays locked (the copy rule). */
	public function testWeg2ACopyPairedInUnicodeThatMovesStaysLocked(): void {
		self::copy_at_s( self::IDN_U );
		self::protect();
		self::at( self::N );
		self::assertSame( self::LOCKED, self::visitor() );
	}

	/**
	 * Weg 2: where idn_to_ascii() refuses a name not in ASCII (a label too
	 * long), whether the pair names this site is unclear: in doubt open
	 * (Thomas 19.12.), and no push is proved.
	 */
	public function testWeg2WhereIdnToAsciiRefusesANameTheProtectionIsOpen(): void {
		self::situation( 'a' );
		self::push( true, 'https://' . str_repeat( 'ä', 60 ) . '.example.test' );
		self::assertSame( self::OPEN, self::visitor(), 'Unclear: in doubt open.' );
		self::assertFalse( AB_MCP_Settings::push_state(), 'Unclear proves no push.' );
	}

	/* --------------------------------------- after Codex on the simple rule */

	public function testRuleAProtectionOnHereGoesOffThoughBlogPublicStaysZero(): void {
		self::situation( 'b' );
		add_filter( 'pre_update_option_blog_public', static fn( $value, $old ) => $old, 10, 2 );
		self::assertStringEndsWith( 'page=alphabridge-staging#ab-preview', self::click( 'off' ), 'The card says it.' );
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

	/* ------------------------------------- d) the sign in the admin bar */

	/** The nodes the admin bar gets over the hook of the protection. */
	private static function bar(): array {
		$bar = new class() {
			/** @var array<int,array<string,string>> */
			public array $nodes = array();
			public function add_node( array $node ): void {
				$this->nodes[] = $node;
			}
		};
		do_action_ref_array( 'admin_bar_menu', array( $bar ) );
		return $bar->nodes;
	}

	public function testDTheAdminBarSaysItOnlyWhileTheProtectionAppliesHereAndOnlyToThoseWhoManageTheSite(): void {
		AB_MCP_Preview_Protection::hook();
		self::assertSame( array(), self::bar(), 'Off: no sign.' );

		self::situation( 'b' );
		$nodes = self::bar();
		self::assertCount( 1, $nodes, 'On here: the sign.' );
		self::assertSame( 'Shared until ' . wp_date( 'j M, H:i', AB_MCP_Preview_Protection::state()['until'] ), $nodes[0]['title'] );
		self::assertStringEndsWith( '/wp-admin/admin.php?page=alphabridge-staging#ab-preview', $nodes[0]['href'], 'A link to its place.' );
		self::assertSame( array( 'id', 'title', 'href' ), array_keys( $nodes[0] ), 'Text and link only: nothing loads.' );

		$GLOBALS['ab_test_can'] = static fn( string $cap ): bool => 'manage_options' !== $cap;
		self::assertSame( array(), self::bar(), 'Not for a user who may not manage the site.' );
		$GLOBALS['ab_test_can'] = static fn(): bool => true;

		self::click( 'off' );
		self::assertFalse( AB_MCP_Preview_Protection::is_on() );
		self::assertSame( array(), self::bar(), 'Switched off: gone.' );
	}

	public function testDNoSignForAProtectionThatCameWithTheCopy(): void {
		AB_MCP_Preview_Protection::hook();
		self::situation( 'a' );
		self::assertCount( 1, self::bar(), 'At S, where it applies.' );
		self::push( false );
		self::assertTrue( AB_MCP_Preview_Protection::state()['inherited'] );
		self::assertSame( array(), self::bar(), 'On live after the push it does not apply: no sign.' );
	}
}
