<?php
/**
 * Showing a staging copy to someone, for a few days
 * (AB_MCP_Preview_Protection::share(), make_private(), share_password(),
 * state(), summary() and the three pages for a visitor).
 *
 * The copy is private. Sharing gives a password that opens it until its
 * end, 3 days later in the free edition; then the copy is private again by
 * itself, to the second and without a scheduled event. In doubt between
 * closed and open the copy is closed, and no live site is ever locked by
 * itself.
 *
 * No assertion here hands a password to PHPUnit: a failure would print it.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Preview_Protection as Preview;
use AB_MCP_Redactor;
use AB_MCP_Settings;
use AbTestExit;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use WP_Error;
use WP_REST_Response;

require_once __DIR__ . '/../includes/class-page-cache.php';
require_once __DIR__ . '/../includes/class-preview-protection.php';

final class PreviewShareTest extends TestCase {

	protected function setUp(): void {
		ab_test_reset();
		ab_test_add_user( 7 );
		$GLOBALS['ab_test_current_user']           = 7;
		$GLOBALS['ab_test_can']                    = static fn( string $cap ): bool => 'manage_options' === $cap;
		$GLOBALS['ab_test_options']['blog_public'] = '1';
		$GLOBALS['ab_test_actions']                = array();
		$_SERVER = array_merge( $_SERVER, array( 'REQUEST_URI' => '/', 'REQUEST_METHOD' => 'GET' ) );
		$_GET    = array();
		$_POST   = array();
		$_COOKIE = array();
		unset( $GLOBALS['wp'] );
		if ( ! \defined( 'WPMU_PLUGIN_DIR' ) ) {
			\define( 'WPMU_PLUGIN_DIR', sys_get_temp_dir() . '/ab-mcp-mu-plugins-' . getmypid() );
		}
		ab_test_staging_copy();
	}

	protected function tearDown(): void {
		$_POST   = array();
		$_COOKIE = array();
		unset( $_SERVER['REQUEST_URI'], $_SERVER['REQUEST_METHOD'], $_SERVER['PHP_AUTH_USER'], $GLOBALS['pagenow'], $GLOBALS['wp'] );
		Preview::replaces_login( false ); // As in a request where WP Staging gets no answer of ours.
		$GLOBALS['ab_test_logged_in'] = false;
		foreach ( (array) glob( WPMU_PLUGIN_DIR . '/*' ) as $file ) {
			unlink( $file );
		}
		if ( is_dir( WPMU_PLUGIN_DIR ) ) {
			rmdir( WPMU_PLUGIN_DIR );
		}
	}

	/* ------------------------------------------------------------ helpers */

	/** Share the copy; the password. */
	private static function share(): string {
		$shared = Preview::share( 7, Preview::SOURCE_FORM );
		self::assertSame( array( true, '' ), array( $shared['changed'], $shared['error'] ) );
		return $shared['password'];
	}

	/** The record of the protection as stored. */
	private static function raw(): array {
		$opts = $GLOBALS['ab_test_options'][ AB_MCP_Settings::OPT_OPTIONS ] ?? array();
		return is_array( $opts[ Preview::KEY ] ?? null ) ? $opts[ Preview::KEY ] : array();
	}

	/** Change fields of the stored record by hand; null takes one out. */
	private static function change( array $fields ): void {
		$raw = array_filter( array_merge( self::raw(), $fields ), static fn( $value ): bool => null !== $value );
		$GLOBALS['ab_test_options'][ AB_MCP_Settings::OPT_OPTIONS ][ Preview::KEY ] = $raw;
	}

	/** The edition that sets no end: what Pro answers to the filter; -1 takes it away again. */
	private static function edition( int $days ): void {
		$GLOBALS['ab_test_filters']['ab_mcp_preview_share_days'] = array();
		if ( $days >= 0 ) {
			add_filter( 'ab_mcp_preview_share_days', static fn(): int => $days );
		}
	}

	/** The next request: the plugin loads (init). */
	private static function load(): void {
		foreach ( array( 'parse_request', 'template_redirect', 'wp', 'wp_loaded', 'admin_init', 'rest_authentication_errors', 'rest_index', 'rest_send_nocache_headers', 'wp_headers', 'admin_bar_menu' ) as $hook ) {
			unset( $GLOBALS['ab_test_filters'][ $hook ] );
		}
		Preview::hook();
	}

	/** A cookie as a browser that entered the password holds it, for 14 days whatever ended since. */
	private static function cookie( string $hash ): string {
		return Preview::cookie_value( $hash, time() + 14 * DAY_IN_SECONDS );
	}

	/** Which of page, admin-ajax.php, REST API and index let a visitor with this cookie and this password in, at a time. */
	private static function lets_in( string $cookie, string $password, ?int $now = null ): array {
		$now   = $now ?? time();
		$state = Preview::state( $now );
		$ctx   = array( 'method' => 'GET', 'cookie' => $cookie );
		$in    = array();
		if ( 'pass' === Preview::frontend_decision( $ctx, $state, $now )['action'] ) {
			$in[] = 'page';
		}
		if ( 'pass' === Preview::admin_decision( array( 'ajax' => true, 'cookie' => $cookie ), $state, $now )['action'] ) {
			$in[] = 'ajax';
		}
		if ( 'accept' === Preview::frontend_decision( array( 'method' => 'POST', 'cookie' => '', 'password' => $password ), $state, $now )['action'] ) {
			$in[] = 'password';
		}
		return $in;
	}

	/** Do the REST API and its full index answer a visitor with this cookie now? */
	private static function rest( string $cookie ): array {
		$_COOKIE[ Preview::COOKIE ] = $cookie;
		$_SERVER['REQUEST_URI']     = '/wp-json/wp/v2/posts';
		$full                       = new WP_REST_Response( array( 'name' => 'A site', 'namespaces' => array( 'wp/v2' ) ), 200 );
		$out                        = array( ! ( Preview::gate_rest( null ) instanceof WP_Error ), Preview::index( $full ) === $full );
		$_COOKIE                    = array();
		$_SERVER['REQUEST_URI']     = '/';
		return $out;
	}

	/** The page a visitor without a cookie gets, as text with its links; $post a password they enter. */
	private static function page( ?string $post = null ): string {
		$_SERVER['REQUEST_METHOD'] = null === $post ? 'GET' : 'POST';
		$_POST                     = null === $post ? array() : array( Preview::FIELD => $post );
		$GLOBALS['ab_test_actions'] = array();
		try {
			Preview::gate_frontend();
		} catch ( AbTestExit $exit ) {
			self::assertSame( 'die', $exit->kind );
			self::assertSame( 401, $GLOBALS['ab_test_die_args']['response'], 'Every page for a visitor is a 401: no cache keeps it.' );
			return $exit->detail;
		} finally {
			$_SERVER['REQUEST_METHOD'] = 'GET';
			$_POST                     = array();
		}
		self::fail( 'The gate let a visitor in.' );
	}

	/** Is a password anywhere in the options? */
	private static function stored( string $password ): bool {
		return str_contains( (string) json_encode( $GLOBALS['ab_test_options'], JSON_UNESCAPED_SLASHES ), $password )
			|| str_contains( serialize( $GLOBALS['ab_test_options'] ), base64_encode( $password ) );
	}

	/* ------------------------------------------------------------- sharing */

	/**
	 * Prüft: every sharing has a password of its own that works for 3 days,
	 * and ends the one before with every browser it opened.
	 * Sonst: a client who should no longer see the copy still gets in.
	 */
	public function testEverySharingHasANewPasswordAndEndsTheOneBefore(): void {
		$before = time();
		$first  = self::share();
		$state  = Preview::state();
		self::assertSame( array( true, true, 0 ), array( $state['on'], $state['shared'], $state['ended'] ) );
		self::assertGreaterThanOrEqual( $before + 3 * DAY_IN_SECONDS, $state['until'] );
		self::assertLessThanOrEqual( time() + 3 * DAY_IN_SECONDS, $state['until'] );
		self::assertSame( 0, $GLOBALS['ab_test_options']['blog_public'], 'Search engines stay away.' );
		$cookie = self::cookie( $state['hash'] );
		self::assertSame( array( 'page', 'ajax', 'password' ), self::lets_in( $cookie, $first ) );

		$second = self::share();
		self::assertFalse( $first === $second, 'A new password.' );
		self::assertSame( array(), self::lets_in( $cookie, $first ), 'The password before and its browsers are out at once.' );
		self::assertSame( array( false, false ), self::rest( $cookie ) );
		self::assertSame( array( 'page', 'ajax', 'password' ), self::lets_in( self::cookie( Preview::state()['hash'] ), $second ) );
	}

	/**
	 * Prüft: the sharing ends at the second it names, everywhere at once, also
	 * for a client whose browser is open and whose cookie would last longer.
	 * Sonst: the copy stays open after the time the person was told.
	 */
	public function testTheSharingEndsAtItsSecondAlsoForAnOpenBrowser(): void {
		$password = self::share();
		$cookie   = self::cookie( Preview::state()['hash'] );
		$end      = Preview::state()['until'];
		self::assertSame( array( 'page', 'ajax', 'password' ), self::lets_in( $cookie, $password, $end - 1 ), 'One second before.' );
		self::assertSame( array( true, true ), self::rest( $cookie ) );
		self::assertSame( array(), self::lets_in( $cookie, $password, $end ), 'At the second it names.' );

		$over  = Preview::state( $end );
		self::assertSame( array( true, false, 0, $end ), array( $over['on'], $over['shared'], $over['until'], $over['ended'] ), 'Closed, not open.' );
		self::change( array( 'until' => time() ) );
		self::assertSame( array( false, false ), self::rest( $cookie ), 'The REST API and its index as well.' );
	}

	/** @return array<string,array{0:int,1:int}> Days of the edition, days the cookie lasts at most. */
	public static function cookieDays(): array {
		return array(
			'3 days: the end of the sharing' => array( 3, 3 ),
			'30 days: 14, as always'         => array( 30, 14 ),
			'no end: 14, as always'          => array( 0, 14 ),
		);
	}

	/**
	 * Prüft: the cookie a visitor gets ends with the sharing at the latest.
	 * Sonst: a browser holds a key that outlives what the person agreed to.
	 */
	#[DataProvider( 'cookieDays' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function testTheCookieLastsNoLongerThanTheSharing( int $edition, int $days ): void {
		self::edition( $edition );
		$_POST = array( Preview::FIELD => self::share() );
		$_SERVER['REQUEST_METHOD']  = 'POST';
		$GLOBALS['ab_test_actions'] = array();
		try {
			Preview::gate_frontend();
			self::fail( 'No reload after the right password.' );
		} catch ( AbTestExit $exit ) {
			self::assertSame( 'redirect', $exit->kind );
		}
		$sent = array_column( array_filter( $GLOBALS['ab_test_actions'], static fn( array $a ): bool => 'ab_mcp_preview_cookie_sent' === $a[0] ), 1 );
		self::assertCount( 1, $sent );
		$expires = $sent[0][2]['expires'];
		self::assertEqualsWithDelta( time() + $days * DAY_IN_SECONDS, $expires, 5 );
		self::assertSame( (string) $expires, strtok( $sent[0][1], '|' ), 'The value names the same end.' );
	}

	/* ------------------------------------------------------------- private */

	/**
	 * Prüft: «Make private again» lets no password and no cookie in, not even
	 * one signed for what stands in place of the hash, and opens nothing.
	 * Sonst: the client still sees the copy, or everyone does.
	 */
	public function testAPrivateCopyLetsNoPasswordAndNoCookieIn(): void {
		$password = self::share();
		$cookie   = self::cookie( Preview::state()['hash'] );
		$private  = Preview::make_private( 7, Preview::SOURCE_FORM );
		self::assertSame( array( true, '' ), array( $private['changed'], $private['error'] ) );

		$state = Preview::state();
		self::assertSame( array( true, false, 0 ), array( $state['on'], $state['shared'], $state['until'] ) );
		self::assertEqualsWithDelta( time(), $state['ended'], 5, 'It ended now, not at the end it was given.' );
		self::assertSame( Preview::LOCKED, self::raw()['hash'], 'Closed, and still counted as on by the loader and uninstall.php.' );
		foreach ( array( $cookie, self::cookie( Preview::LOCKED ), self::cookie( '' ) ) as $held ) {
			self::assertSame( array(), self::lets_in( $held, $password ) );
			self::assertSame( array( false, false ), self::rest( $held ) );
		}
		self::assertFalse( Preview::cookie_valid( self::cookie( Preview::LOCKED ), Preview::LOCKED, time() ) );
		self::assertFalse( Preview::verify_password( Preview::LOCKED, Preview::LOCKED ) );
		self::assertSame( 0, $GLOBALS['ab_test_options']['blog_public'] );

		$again = Preview::make_private( 7, Preview::SOURCE_FORM );
		self::assertSame( array( false, '' ), array( $again['changed'], $again['error'] ), 'Private already: nothing to do, no error.' );
		self::assertSame( $state['ended'], Preview::state()['ended'] );
	}

	/**
	 * Prüft: a copy that is open to everyone becomes private with one call,
	 * with everything the protection brings, and gives it back when opened.
	 * Sonst: search engines list a private copy, or never the open one.
	 */
	public function testAnOpenCopyBecomesPrivateWithEverythingTheProtectionBrings(): void {
		$private = Preview::make_private( 7, Preview::SOURCE_TOOL );
		self::assertSame( array( true, '' ), array( $private['changed'], $private['error'] ) );
		$state = Preview::state();
		self::assertSame( array( true, false, 0, '1', 7, 'tool' ), array( $state['on'], $state['shared'], $state['ended'], $state['blog_public'], $state['user_id'], $state['source'] ) );
		self::assertSame( 0, $GLOBALS['ab_test_options']['blog_public'] );
		self::assertTrue( Preview::loader_current(), 'The loader for the requests without plugins.' );
		self::assertSame( array(), self::lets_in( '', 'anything' ) );

		self::assertTrue( Preview::disable( 7, Preview::SOURCE_FORM )['changed'] );
		self::assertFalse( Preview::is_on() );
		self::assertSame( '1', $GLOBALS['ab_test_options']['blog_public'] );
	}

	/* --------------------------------------------------- pages for a visitor */

	/**
	 * Prüft: a visitor reads one calm page for each of the three situations,
	 * always with the way in for people with an account and with the mark the
	 * check after a change of the address looks for.
	 * Sonst: a client whose time is over meets a password field no password
	 * opens, or the owner finds no way to the login.
	 */
	public function testAVisitorReadsAPageForEachOfTheThreeSituations(): void {
		$GLOBALS['ab_test_options']['blogname'] = 'Bakery Example';
		$enter   = 'Enter the password you were sent to see this preview.';
		$wrong   = 'This password does not work. If you were sent a newer one, use that one.';
		$ended   = 'This preview has ended';
		$again   = 'To see it again, ask the person who sent you the link to share it once more. You will get a new password for it.';
		$private = 'This site is private';
		$account = 'If you have an account here, log in to see it.';
		$field   = 'name="' . Preview::FIELD . '"';
		$says    = static function ( string $page, array $shown, array $not ): void {
			foreach ( $shown as $text ) {
				self::assertStringContainsString( $text, $page );
			}
			foreach ( array_merge( $not, array( 'Bakery Example', 'rror' ) ) as $text ) {
				self::assertStringNotContainsString( $text, $page );
			}
			self::assertMatchesRegularExpression( '#<a href="https://example\.test/wp-login\.php\?redirect_to=[^"]*">Log in</a>#', $page );
		};

		Preview::make_private( 7, Preview::SOURCE_FORM );
		$says( self::page(), array( $private, $account ), array( $field, $enter, $ended ) );

		$password = self::share();
		$says( self::page(), array( $enter, $field ), array( $wrong, $ended, $private ) );
		$says( self::page( 'nope' ), array( $enter, $wrong, $field ), array( $ended, $private ) );

		self::change( array( 'until' => time() ) );
		$says( self::page(), array( $ended, $again ), array( $field, $enter, $private ) );
		$says( self::page( $password ), array( $ended, $again ), array( $field, $wrong ) );

		self::share();
		Preview::make_private( 7, Preview::SOURCE_FORM );
		$says( self::page(), array( $ended, $again ), array( $field, $private ) );

		$GLOBALS['pagenow'] = 'admin-post.php';
		try {
			Preview::gate_admin();
			self::fail( 'admin-post.php let a visitor in.' );
		} catch ( AbTestExit $exit ) {
			$says( $exit->detail, array( $ended, $again ), array( $field, $private ) );
		}
	}

	/**
	 * Prüft: the REST API says to a visitor what helps: while the copy is
	 * shared the way with the password, otherwise that the site is private
	 * and that an account opens it.
	 * Sonst: a visitor of a private copy looks for a password there is none of.
	 */
	public function testTheRestApiNamesThePasswordOnlyWhileThereIsOne(): void {
		$_SERVER['REQUEST_URI'] = '/wp-json/wp/v2/posts';
		$says                   = static function (): string {
			$error = Preview::gate_rest( null );
			self::assertInstanceOf( WP_Error::class, $error );
			self::assertSame( array( 'ab_mcp_preview_protected', array( 'status' => 401 ) ), array( $error->get_error_code(), $error->get_error_data() ) );
			return $error->get_error_message();
		};
		$private = 'This site is private. If you have an account here, log in to see it.';
		Preview::make_private( 7, Preview::SOURCE_FORM );
		self::assertSame( $private, $says() );
		self::share();
		self::assertStringContainsString( 'visitors who entered the preview password in their browser', $says() );
		self::change( array( 'until' => time() ) );
		self::assertSame( $private, $says(), 'After the end.' );
	}

	/* ---------------------------------------------------------- WP Staging */

	/** A page of the site is asked for: what WP Staging is told when it asks whether its login stays away, whatever others answered before. */
	private static function login_of_wp_staging_goes(): bool {
		$answers = array_map( array( Preview::class, 'replaces_login' ), array( false, true, null, '0' ) );
		self::assertContains( $answers, array( array( true, true, true, true ), array( false, true, null, '0' ) ), 'True, or the answer so far, untouched.' );
		return true === $answers[0];
	}

	/** What a visitor gets over the hooks of this request, as WordPress runs them: the page, or '' where they are let in; and the REST API: whether it is closed. */
	private static function visitor_over_the_hooks(): array {
		$page = '';
		try {
			do_action_ref_array( 'parse_request', array( (object) array( 'query_vars' => array() ) ) );
		} catch ( AbTestExit $exit ) {
			$page = $exit->detail;
		}
		$_SERVER['REQUEST_URI'] = '/wp-json/wp/v2/posts';
		$closed                 = apply_filters( 'rest_authentication_errors', null ) instanceof WP_Error;
		$_SERVER['REQUEST_URI'] = '/';
		return array( $page, $closed );
	}

	/**
	 * Prüft: the login of WP Staging gives way on a copy that is shared or
	 * once was, and there our own page and the closed REST API stand in the
	 * same request; a copy that was never shared, one that is open, and a
	 * copy of the copy keep it.
	 * Sonst: the client stands before a login for administrators, or a copy
	 * WP Staging kept closed is open to everyone.
	 */
	public function testTheLoginOfWpStagingGivesWayOnlyOnceTheCopyWasShared(): void {
		$GLOBALS['pagenow'] = 'index.php';
		self::load();
		self::assertFalse( self::login_of_wp_staging_goes(), 'Open here: its login stays.' );
		Preview::make_private( 7, Preview::SOURCE_FORM );
		self::assertFalse( self::login_of_wp_staging_goes(), 'Private, never shared.' );

		self::share();
		self::assertTrue( self::login_of_wp_staging_goes(), 'Shared.' );
		list( $page, $closed ) = self::visitor_over_the_hooks();
		self::assertStringContainsString( 'name="' . Preview::FIELD . '"', $page );
		self::assertTrue( $closed );

		self::change( array( 'until' => time() ) );
		foreach ( array( 'over', 'over, and the plugin loaded again', 'made private again' ) as $when ) {
			self::assertTrue( self::login_of_wp_staging_goes(), $when );
			list( $page, $closed ) = self::visitor_over_the_hooks();
			self::assertStringContainsString( 'This preview has ended', $page, $when );
			self::assertTrue( $closed, $when );
			if ( 'over' !== $when ) {
				self::share();
				Preview::make_private( 7, Preview::SOURCE_FORM );
			}
			self::load();
		}

		self::change( array( 'share_of' => 'another copy' ) );
		self::assertFalse( self::login_of_wp_staging_goes(), 'A copy of the copy was never shared.' );
		self::share();
		Preview::disable( 7, Preview::SOURCE_FORM );
		self::assertFalse( self::login_of_wp_staging_goes(), 'Opened here: what WP Staging does is its own.' );
	}

	/** @return array<string,array{0:string}> */
	public static function lockNotThere(): array {
		return array(
			'asked before the plugin booted'       => array( 'not booted' ),
			'no first line on the pages'           => array( 'parse_request' ),
			'no second line on the pages'          => array( 'template_redirect' ),
			'no gate on the REST API'              => array( 'rest_authentication_errors' ),
			'no gate on the index of the REST API' => array( 'rest_index' ),
			'WordPress is installing'              => array( 'installing' ),
			'xmlrpc.php, which no gate of ours decides' => array( 'xmlrpc.php' ),
			'wp-comments-post.php, without the cookie of a client' => array( 'wp-comments-post.php' ),
			'no script named'                      => array( '' ),
		);
	}

	/**
	 * Prüft: where our own lock does not hold in this very request, the login
	 * of WP Staging stays, also on a copy that is shared.
	 * Sonst: neither lock stands, and everyone reads the copy.
	 */
	#[DataProvider( 'lockNotThere' )]
	public function testTheLoginOfWpStagingStaysWhereOurLockDoesNotHold( string $case ): void {
		$GLOBALS['pagenow'] = 'index.php';
		self::share();
		self::load();
		self::assertTrue( self::login_of_wp_staging_goes(), 'With everything in place it goes.' );
		if ( 'installing' === $case ) {
			$GLOBALS['ab_test_installing'] = true;
		} elseif ( 'not booted' === $case ) {
			foreach ( array( 'parse_request', 'template_redirect', 'rest_authentication_errors', 'rest_index' ) as $hook ) {
				unset( $GLOBALS['ab_test_filters'][ $hook ] );
			}
		} elseif ( '' === $case ) {
			unset( $GLOBALS['pagenow'] );
		} elseif ( str_ends_with( $case, '.php' ) ) {
			$GLOBALS['pagenow'] = $case;
		} else {
			unset( $GLOBALS['ab_test_filters'][ $case ] );
		}
		self::assertFalse( self::login_of_wp_staging_goes() );
		$GLOBALS['ab_test_installing'] = false;
	}

	/** Does the login of WP Staging go on this script for a browser with this cookie, signed in or not? */
	private static function goes_for( string $script, string $cookie, bool $signed_in = false ): bool {
		$GLOBALS['pagenow']           = $script;
		$GLOBALS['ab_test_logged_in'] = $signed_in;
		$_COOKIE                      = '' === $cookie ? array() : array( Preview::COOKIE => $cookie );
		try {
			return self::login_of_wp_staging_goes();
		} finally {
			$GLOBALS['ab_test_logged_in'] = false;
			$_COOKIE                      = array();
			$GLOBALS['pagenow']           = 'index.php';
		}
	}

	/**
	 * Prüft: a client who came in with the password can send a comment; no
	 * one else gets past the login of WP Staging there: not without a cookie,
	 * not with the one of an earlier password, not after the end, not where a
	 * gate of ours does not hang.
	 * Sonst: the comment of the client is lost, or strangers write on a copy
	 * WP Staging kept closed.
	 */
	public function testAClientMayCommentOnACopyOfWpStagingAndNobodyElse(): void {
		$comment = 'wp-comments-post.php';
		self::share();
		$old = self::cookie( Preview::state()['hash'] );
		self::load();
		self::share();
		$valid = self::cookie( Preview::state()['hash'] );
		self::assertFalse( self::goes_for( $comment, '' ), 'No cookie.' );
		self::assertFalse( self::goes_for( $comment, $old ), 'The cookie of the password before.' );
		self::assertTrue( self::goes_for( $comment, $valid ), 'A client who came in.' );
		self::assertFalse( self::goes_for( 'xmlrpc.php', $valid ), 'That script alone.' );

		$gate = $GLOBALS['ab_test_filters']['parse_request'];
		unset( $GLOBALS['ab_test_filters']['parse_request'] );
		self::assertFalse( self::goes_for( $comment, $valid ), 'Never where our lock does not hang.' );
		$GLOBALS['ab_test_filters']['parse_request'] = $gate;

		self::change( array( 'until' => time() ) );
		self::assertFalse( self::goes_for( $comment, $valid ), 'Over.' );
		self::share();
		$valid = self::cookie( Preview::state()['hash'] );
		Preview::make_private( 7, Preview::SOURCE_FORM );
		self::assertFalse( self::goes_for( $comment, $valid ), 'Made private again.' );
		self::assertFalse( self::goes_for( $comment, self::cookie( Preview::LOCKED ) ), 'Nor with one signed for what stands in place of the hash.' );
		Preview::disable( 7, Preview::SOURCE_FORM );
		self::assertFalse( self::goes_for( $comment, $valid ), 'Open here: what WP Staging does is its own.' );
	}

	/**
	 * Prüft: whoever is signed in without the cookie of a client keeps the
	 * login of WP Staging on pages, which lets administrators in by itself. A
	 * client with the cookie comes in, signed in or not; a visitor gets our
	 * page, over REST too, whatever else the request carries.
	 * Sonst: a copy has every account of the live site, in a shop every
	 * customer: all of them would read it from the first sharing on, also
	 * after «Make private again».
	 */
	public function testAnAccountKeepsTheLoginOfWpStagingWithoutTheCookieOfAClient(): void {
		self::share();
		self::load();
		$cookie = self::cookie( Preview::state()['hash'] );
		$ask    = static function ( string $when, bool $client ) use ( $cookie ): void {
			self::assertFalse( self::goes_for( 'index.php', '', true ), $when . ': an account, whatever it may do; WP Staging lets an administrator in.' );
			self::assertSame( $client, self::goes_for( 'index.php', $cookie, true ), $when . ': an account with the cookie.' );
			self::assertTrue( self::goes_for( 'index.php', '' ), $when . ': a visitor gets our page.' );
			$_SERVER['PHP_AUTH_USER'] = 'someone';
			self::assertTrue( self::goes_for( 'index.php', '' ), $when . ': on a page that is the password of the host.' );
			$GLOBALS['wp'] = (object) array( 'query_vars' => array( 'rest_route' => '/wp/v2/pages' ) );
			self::assertTrue( self::goes_for( 'index.php', '' ), $when . ': over REST WP Staging lets every account in by itself, with our answer or without.' );
			unset( $_SERVER['PHP_AUTH_USER'], $GLOBALS['wp'] );
		};
		$ask( 'Shared', true );
		self::change( array( 'until' => time() ) );
		$ask( 'Over', false );
		self::share();
		$cookie_after = self::cookie( Preview::state()['hash'] );
		Preview::make_private( 7, Preview::SOURCE_FORM );
		self::assertFalse( self::goes_for( 'index.php', $cookie_after, true ), 'Made private again: the cookie of the last client opens nothing.' );
		$ask( 'Made private again', false );
	}

	/**
	 * Prüft: where our page stands in place of the login of WP Staging in
	 * this very request, the password page offers no login, for that leads an
	 * account back to the login of WP Staging, which takes no password of
	 * ours; on every other copy it does, and so do the pages without a
	 * password field, everywhere.
	 * Sonst: a client with an account on the copy never reaches the password
	 * field again.
	 */
	public function testThePasswordPageOffersNoLoginWhereItStandsInPlaceOfTheOneOfWpStaging(): void {
		$GLOBALS['pagenow'] = 'index.php';
		$members            = 'Members of this site log in as usual instead.';
		self::share();
		self::load();
		foreach ( array( null, 'a wrong one' ) as $entered ) {
			$page = self::page( $entered );
			self::assertTrue( str_contains( $page, $members ) && str_contains( $page, 'Log in</a>' ), 'Another copy.' );
			self::assertTrue( apply_filters( 'wpstg.frontend.showLoginForm', self::login_of_wp_staging_goes() ) );
			$page = self::page( $entered );
			self::assertStringContainsString( 'name="' . Preview::FIELD . '"', $page );
			self::assertFalse( str_contains( $page, $members ) || str_contains( $page, 'Log in</a>' ), 'A copy of WP Staging.' );
			Preview::hook();
			$GLOBALS['pagenow'] = 'xmlrpc.php';
			self::assertFalse( self::login_of_wp_staging_goes(), 'Asked, and not answered by us.' );
			self::assertTrue( str_contains( self::page( $entered ), $members ) );
			$GLOBALS['pagenow'] = 'index.php';
		}
		Preview::make_private( 7, Preview::SOURCE_FORM );
		self::assertTrue( self::login_of_wp_staging_goes() );
		self::assertStringContainsString( 'Log in</a>', self::page(), 'The preview has ended: whoever has an account may log in.' );
	}

	/**
	 * Prüft: the filter stands as the plugin's file loads, before the plugin
	 * boots on init, where WP Staging asks for the first time.
	 * Sonst: WP Staging asks before there is an answer, and shows its login.
	 */
	public function testTheFilterOfWpStagingStandsAsThePluginLoads(): void {
		$main   = (string) file_get_contents( dirname( __DIR__ ) . '/alphabridge-mcp.php' );
		$filter = strpos( $main, "\nadd_filter( 'wpstg.frontend.showLoginForm', array( 'AB_MCP_Preview_Protection', 'replaces_login' ) );\n" );
		$boot   = strpos( $main, "\nadd_action(\n\t'init',\n\tstatic function () {\n\t\tAB_MCP_Plugin::instance();" );
		self::assertIsInt( $filter, 'At the top level of the file.' );
		self::assertIsInt( $boot, 'And the plugin boots on init at 10, added as the file loads too.' );
		self::assertLessThan( $boot, $filter );
	}

	/* ---------------------------------------------------------------- seal */

	/**
	 * Prüft: the password can be shown again to whoever manages the site while
	 * it is shared, and nowhere is it stored as it is; under other salts, from
	 * a damaged seal and for anyone else there is none.
	 * Sonst: the person has to make a new password to look at the old one, or
	 * whoever reads the database reads the password.
	 */
	public function testThePasswordIsStoredSealedAndShownOnlyWhileItIsShared(): void {
		self::assertNull( Preview::share_password(), 'Never shared.' );
		$password = self::share();
		self::assertFalse( self::stored( $password ), 'Not in the options, neither plain nor merely encoded.' );
		self::assertTrue( Preview::share_password() === $password );
		$seal = self::raw()['share_password'];
		self::assertStringStartsWith( 'v1:', $seal );
		self::assertTrue( AB_MCP_Redactor::redacts_key( 'share_password' ), 'The redactor hides the seal by its name.' );

		$GLOBALS['ab_test_can'] = static fn(): bool => false;
		self::assertNull( Preview::share_password(), 'Not for someone who does not manage the site.' );
		$GLOBALS['ab_test_can'] = static fn(): bool => true;

		$GLOBALS['ab_test_salt'] = 'other-salt-';
		self::assertNull( Preview::share_password(), 'Other salts.' );
		self::assertTrue( Preview::state()['shared'], 'The sharing itself goes on; only the password cannot be shown.' );
		unset( $GLOBALS['ab_test_salt'] );

		$box = (string) base64_decode( substr( $seal, 3 ), true );
		foreach ( array( null, '', 7, $password, 'v2:' . substr( $seal, 3 ), 'v1:', 'v1:no base64!', 'v1:' . base64_encode( 'short' ), 'v1:' . base64_encode( substr( $box, 0, -1 ) . ( "\0" === substr( $box, -1 ) ? "\1" : "\0" ) ) ) as $broken ) {
			self::change( array( 'share_password' => $broken ) );
			self::assertNull( Preview::share_password(), 'A seal that is none.' );
		}
		self::change( array( 'share_password' => $seal, 'until' => time() ) );
		self::assertNull( Preview::share_password(), 'After the end.' );
	}

	/**
	 * Prüft: two sharings have two seals even for one password, and a seal is
	 * gone once it is replaced, taken back, or read after its end.
	 * Sonst: a password that opens nothing any more lies around in the database.
	 */
	public function testTheSealGoesWithTheSharing(): void {
		self::share();
		$first = self::raw()['share_password'];
		self::share();
		self::assertNotSame( $first, self::raw()['share_password'] );
		self::assertStringNotContainsString( $first, serialize( $GLOBALS['ab_test_options'] ) );

		Preview::make_private( 7, Preview::SOURCE_FORM );
		self::assertArrayNotHasKey( 'share_password', self::raw() );

		self::share();
		$hash = self::raw()['hash'];
		$end  = time() - 5;
		self::change( array( 'until' => $end ) );
		self::load();
		self::assertArrayNotHasKey( 'share_password', self::raw(), 'The first load after the end takes it away.' );
		self::assertStringNotContainsString( $hash, serialize( $GLOBALS['ab_test_options'] ), 'And the hash of the password.' );
		self::assertSame( array( true, false, $end ), array( Preview::state()['on'], Preview::state()['shared'], Preview::state()['ended'] ), 'Closed, with the end it had.' );
		$writes = ab_test_writes( AB_MCP_Settings::OPT_OPTIONS );
		self::load();
		self::assertSame( $writes, ab_test_writes( AB_MCP_Settings::OPT_OPTIONS ), 'Once.' );
	}

	/**
	 * Prüft: on a server without sodium the copy is shared all the same, the
	 * password is given once and never stored as it is.
	 * Sonst: sharing breaks there, or the password lies open in the database.
	 */
	public function testWithoutSodiumThePasswordIsNotStoredAtAll(): void {
		$child = 'error_reporting( E_ALL ); require ' . var_export( __DIR__ . '/bootstrap.php', true ) . ';'
			. 'require_once ' . var_export( __DIR__ . '/../includes/class-page-cache.php', true ) . ';'
			. 'define( "WPMU_PLUGIN_DIR", sys_get_temp_dir() . "/ab-mcp-no-sodium-" . getmypid() );'
			. 'ab_test_reset(); ab_test_add_user( 7 ); $GLOBALS["ab_test_can"] = static fn() => true; ab_test_staging_copy();'
			. '$s = AB_MCP_Preview_Protection::share( 7, "form" ); $all = serialize( $GLOBALS["ab_test_options"] );'
			. 'echo json_encode( array( function_exists( "sodium_crypto_secretbox" ), $s["error"], 16 === strlen( $s["password"] ), AB_MCP_Preview_Protection::state()["shared"], str_contains( $all, $s["password"] ), str_contains( $all, base64_encode( $s["password"] ) ), AB_MCP_Preview_Protection::share_password() ) );'
			. 'AB_MCP_Preview_Protection::remove_loader(); @rmdir( WPMU_PLUGIN_DIR );';
		exec( escapeshellarg( PHP_BINARY ) . ' -d disable_functions=sodium_crypto_secretbox -r ' . escapeshellarg( $child ) . ' 2>&1', $out, $status );
		self::assertSame( 0, $status );
		self::assertSame( '[false,"",true,true,false,false,null]', implode( "\n", $out ) );
	}

	/* ------------------------------------------------------------- edition */

	/**
	 * Prüft: a sharing that runs follows the edition: with Pro its end falls,
	 * without Pro it gets 3 days from then; one that is over stays over.
	 * Sonst: a client who paid for no limit is locked out after 3 days, or an
	 * old password opens the copy again the day Pro comes.
	 */
	public function testASharingThatRunsFollowsTheEditionAndOneThatEndedStaysEnded(): void {
		$password = self::share();
		$cookie   = self::cookie( Preview::state()['hash'] );
		self::edition( 0 );
		self::load();
		self::assertSame( array( true, 0 ), array( Preview::state()['shared'], Preview::state()['until'] ), 'Pro: no end.' );
		self::assertSame( array( 'page', 'ajax', 'password' ), self::lets_in( $cookie, $password ), 'The same password, the same browsers.' );
		self::assertSame( array( 'password' ), self::lets_in( $cookie, $password, time() + 400 * DAY_IN_SECONDS ), 'The password a year on; the cookie has its 14 days.' );

		self::edition( -1 );
		self::load();
		self::assertTrue( Preview::state()['shared'] );
		self::assertEqualsWithDelta( time() + 3 * DAY_IN_SECONDS, Preview::state()['until'], 5, 'Pro ended: 3 days from now.' );

		self::change( array( 'until' => time() - 60 ) );
		self::edition( 0 );
		self::assertFalse( Preview::state()['shared'], 'Over before Pro came.' );
		self::load();
		self::assertSame( array( true, false ), array( Preview::state()['on'], Preview::state()['shared'] ) );
		self::assertSame( array(), self::lets_in( $cookie, $password ) );
		self::assertSame( Preview::LOCKED, self::raw()['hash'] );
	}

	/** @return array<string,array{0:mixed,1:int}> */
	public static function unreadableEnds(): array {
		$out = array();
		foreach ( array( 'none' => null, 'text' => '1999999999', 'negative' => -1, 'a list' => array( 1999999999 ), 'true' => true ) as $name => $end ) {
			$out[ $name . ', free edition' ] = array( $end, -1 );
			$out[ $name . ', no limit' ]     = array( $end, 0 );
		}
		return $out;
	}

	/**
	 * Prüft: a sharing whose end does not read is over, in every edition.
	 * Sonst: a damaged record leaves the copy open for good.
	 *
	 * @param mixed $end
	 */
	#[DataProvider( 'unreadableEnds' )]
	public function testASharingWithoutAReadableEndIsOver( $end, int $edition ): void {
		$password = self::share();
		$cookie   = self::cookie( Preview::state()['hash'] );
		self::change( array( 'until' => $end ) );
		self::edition( $edition );
		self::assertSame( array(), self::lets_in( $cookie, $password ) );
		self::load();
		self::assertSame( array( true, false, Preview::LOCKED ), array( Preview::state()['on'], Preview::state()['shared'], self::raw()['hash'] ) );
		self::assertSame( array(), self::lets_in( $cookie, $password ) );
	}

	/**
	 * Prüft: where a sharing without an end meets the free edition and its
	 * end cannot be stored, the copy is closed until it can.
	 * Sonst: the 3 days begin anew with every page, without end.
	 */
	public function testWithoutAStoredEndTheFreeEditionLetsNobodyIn(): void {
		self::edition( 0 );
		$password = self::share();
		$cookie   = self::cookie( Preview::state()['hash'] );
		self::edition( -1 );
		add_filter( 'pre_update_option_' . AB_MCP_Settings::OPT_OPTIONS, static fn( $value, $old ) => $old, 10, 2 );
		self::load();
		self::assertSame( array(), self::lets_in( $cookie, $password ) );
		$GLOBALS['ab_test_filters'][ 'pre_update_option_' . AB_MCP_Settings::OPT_OPTIONS ] = array();
		self::load();
		self::assertSame( array( 'page', 'ajax', 'password' ), self::lets_in( $cookie, $password ), 'Stored: 3 days from now.' );
	}

	/* ------------------------------------------------- writing and two windows */

	/** @return array<string,array{0:string}> */
	public static function badWrites(): array {
		return array(
			'the database refuses the write'         => array( 'refused' ),
			'another window wrote in the same moment' => array( 'other' ),
		);
	}

	/**
	 * Prüft: a sharing or a taking back that does not read back as stored is
	 * an error, never a password or a «done».
	 * Sonst: the person sends a password that opens nothing, or believes the
	 * copy closed while the client still reads it.
	 */
	#[DataProvider( 'badWrites' )]
	public function testWhatDoesNotReadBackIsAnErrorNotAPassword( string $case ): void {
		$password = self::share();
		$cookie   = self::cookie( Preview::state()['hash'] );
		$before   = self::raw();
		add_filter(
			'pre_update_option_' . AB_MCP_Settings::OPT_OPTIONS,
			static function ( $value, $old ) use ( $case ) {
				if ( 'other' === $case ) {
					$old[ Preview::KEY ]['since'] = 1;
				}
				return $old;
			},
			10,
			2
		);
		$shared = Preview::share( 7, Preview::SOURCE_FORM );
		self::assertSame( array( false, 'store', 0 ), array( $shared['changed'], $shared['error'], $shared['until'] ) );
		self::assertSame( 0, strlen( $shared['password'] ), 'No password.' );
		$private = Preview::make_private( 7, Preview::SOURCE_FORM );
		self::assertSame( array( false, 'store' ), array( $private['changed'], $private['error'] ) );
		self::assertSame( $before['hash'], self::raw()['hash'] );
		self::assertSame( array( 'page', 'ajax', 'password' ), self::lets_in( $cookie, $password ), 'What stood before still stands.' );
	}

	/**
	 * Prüft: a page loaded before someone else decided changes nothing; one
	 * whose sharing merely ran out in the meantime still works.
	 * Sonst: the second window ends a sharing its reader never saw, and the
	 * password just sent to the client is dead.
	 */
	public function testAPageFromBeforeADecisionChangesNothing(): void {
		$open  = Preview::fingerprint();
		$first = Preview::share( 7, Preview::SOURCE_FORM, $open );
		self::assertSame( '', $first['error'], 'Nothing decided since the page was loaded.' );
		$shown = Preview::fingerprint();

		// The second window, loaded with the same sharing, sets a new password.
		$second = Preview::share( 7, Preview::SOURCE_FORM, $shown );
		self::assertSame( '', $second['error'] );
		$stands = $GLOBALS['ab_test_options'];
		foreach ( array( $shown, $open, '', 'made up' ) as $old ) {
			$again = Preview::share( 7, Preview::SOURCE_FORM, $old );
			self::assertSame( array( false, 'stale', 0 ), array( $again['changed'], $again['error'], strlen( $again['password'] ) ) );
			$private = Preview::make_private( 7, Preview::SOURCE_FORM, $old );
			self::assertSame( array( false, 'stale' ), array( $private['changed'], $private['error'] ) );
		}
		self::assertTrue( $stands === $GLOBALS['ab_test_options'], 'Nothing written.' );

		// The time runs out while the page is open: no decision, so «New password» works.
		$shown = Preview::fingerprint();
		self::change( array( 'until' => time() ) );
		self::load();
		self::assertSame( '', Preview::share( 7, Preview::SOURCE_FORM, $shown )['error'] );
	}

	/** Another request holds the lock of the staging copy from now on; null gives it back. */
	private static function lock( ?string $value ): void {
		if ( null === $value ) {
			delete_option( \AB_MCP_Sync_Copy::OPTION_LOCK );
		} else {
			$GLOBALS['ab_test_options'][ \AB_MCP_Sync_Copy::OPTION_LOCK ] = $value;
		}
	}

	/**
	 * Prüft: while another request decides about this copy (it holds the
	 * lock), nothing is shared, made private or opened, and the person hears
	 * that it was not saved; a sharing that ran out is closed all the same
	 * and stored as private by the next load that finds the lock free.
	 * Sonst: of two decisions at once the older one stands, and a password
	 * just sent is dead, or a copy just closed is open.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function testWhileAnotherRequestDecidesNothingIsWritten(): void {
		self::with_the_takeover();
		$password = self::share();
		$cookie   = self::cookie( Preview::state()['hash'] );
		self::assertArrayNotHasKey( \AB_MCP_Sync_Copy::OPTION_LOCK, $GLOBALS['ab_test_options'], 'Given back after the decision.' );
		self::lock( ( time() + 30 ) . ':another' );
		$before = $GLOBALS['ab_test_options'];
		$shared = Preview::share( 7, Preview::SOURCE_FORM );
		self::assertSame( array( false, 'store', 0 ), array( $shared['changed'], $shared['error'], strlen( $shared['password'] ) ) );
		$private = Preview::make_private( 7, Preview::SOURCE_FORM );
		self::assertSame( array( false, 'store' ), array( $private['changed'], $private['error'] ) );
		foreach ( array( Preview::disable( 7, Preview::SOURCE_FORM ), Preview::keep( 7, Preview::SOURCE_FORM ) ) as $off ) {
			self::assertSame( array( false, true ), array( $off['changed'], $off['kept'] ?? false ) );
		}
		self::assertTrue( $before === $GLOBALS['ab_test_options'], 'Nothing written.' );
		self::assertSame( array( 'page', 'ajax', 'password' ), self::lets_in( $cookie, $password ) );

		self::change( array( 'until' => time() ) );
		$before = $GLOBALS['ab_test_options'];
		self::load();
		self::assertTrue( $before === $GLOBALS['ab_test_options'], 'Not written while the lock is held.' );
		self::assertSame( array(), self::lets_in( $cookie, $password ), 'Closed all the same.' );
		self::lock( null );
		self::load();
		self::assertSame( Preview::LOCKED, self::raw()['hash'] );
	}

	/** @return array<string,array{0:string}> */
	public static function decisions(): array {
		return array(
			'share'        => array( 'share' ),
			'make private' => array( 'make_private' ),
			'open'         => array( 'disable' ),
			'keep'         => array( 'keep' ),
		);
	}

	/**
	 * Prüft: what another window decided right before this one got the lock
	 * counts: the page of this one is out of date, and nothing is written
	 * over the decision of the other.
	 * Sonst: two clicks at once pass the same look, and the later write wins.
	 */
	#[DataProvider( 'decisions' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function testADecisionIsLookedAtUnderTheLock( string $what ): void {
		self::with_the_takeover();
		self::share();
		$shown = Preview::fingerprint();
		add_filter(
			'pre_update_option_' . \AB_MCP_Sync_Copy::OPTION_LOCK,
			static function ( $value ) {
				self::change( array( 'turn' => 'the other window' ) );
				return $value;
			}
		);
		$done = Preview::$what( 7, Preview::SOURCE_FORM, $shown );
		self::assertFalse( $done['changed'] );
		self::assertTrue( 'stale' === ( $done['error'] ?? '' ) || ! empty( $done['stale'] ) );
		self::assertSame( 'the other window', Preview::fingerprint() );
		self::assertTrue( Preview::state()['shared'] );
	}

	/**
	 * Prüft: opening a copy that the database does not store is no success:
	 * the copy stays closed, search engines stay away, and the caller hears it.
	 * Sonst: the page says open, and the client still stands before a password.
	 */
	public function testOpeningThatIsNotStoredIsNoSuccess(): void {
		self::share();
		add_filter( 'pre_update_option_' . AB_MCP_Settings::OPT_OPTIONS, static fn( $value, $old ) => $old, 10, 2 );
		$off = Preview::disable( 7, Preview::SOURCE_FORM );
		self::assertSame( array( false, true ), array( $off['changed'], $off['kept'] ?? false ) );
		self::assertTrue( Preview::state()['shared'] );
		self::assertSame( '0', (string) $GLOBALS['ab_test_options']['blog_public'] );
	}

	/* --------------------------------------------------- only on a staging copy */

	/** @return array<string,array{0:string}> */
	public static function otherSites(): array {
		return array(
			'nobody confirmed a role'      => array( '' ),
			'the live site'                => array( 'production' ),
			'a copy pushed to its live site' => array( 'pushed' ),
		);
	}

	/**
	 * Prüft: outside a confirmed staging copy nothing is shared and nothing
	 * made private, whoever asks; what is on there can only go off.
	 * Sonst: a click or an assistant locks the visitors out of a live site.
	 */
	#[DataProvider( 'otherSites' )]
	public function testOutsideAStagingCopyNothingIsLocked( string $case ): void {
		if ( 'pushed' === $case ) {
			self::share();
			$GLOBALS['ab_test_options']['home'] = 'https://live.example.test';
			$GLOBALS['ab_test_home']            = 'https://live.example.test';
		} elseif ( '' === $case ) {
			AB_MCP_Settings::set( AB_MCP_Settings::KEY_STAGING, array() );
		} else {
			AB_MCP_Settings::store_staging( array( 'role' => array( 'value' => $case ) ), false );
		}
		$GLOBALS['ab_test_options']['blog_public'] = '1';
		$before = $GLOBALS['ab_test_options'];
		$loader = Preview::loader_current();
		foreach ( array( Preview::SOURCE_FORM, Preview::SOURCE_TOOL ) as $source ) {
			$shared = Preview::share( 7, $source );
			self::assertSame( array( false, 'not_staging', 0 ), array( $shared['changed'], $shared['error'], strlen( $shared['password'] ) ) );
			$private = Preview::make_private( 7, $source );
			self::assertSame( array( false, 'not_staging' ), array( $private['changed'], $private['error'] ) );
		}
		self::load();
		self::assertTrue( $before === $GLOBALS['ab_test_options'], 'Nothing written, search engines included.' );
		self::assertSame( $loader, Preview::loader_current() );
		self::assertFalse( Preview::is_on(), 'Visitors see the site.' );
	}

	/**
	 * Prüft: a protection that is on where the role is no longer staging can
	 * be switched off.
	 * Sonst: the person cannot open their own site again.
	 */
	public function testAProtectionOnElsewhereCanBeSwitchedOff(): void {
		self::share();
		AB_MCP_Settings::store_staging( array( 'role' => array( 'value' => 'production' ) ), false );
		self::assertTrue( Preview::is_on() );
		self::assertSame( 'not_staging', Preview::share( 7, Preview::SOURCE_FORM )['error'] );
		self::assertTrue( Preview::disable( 7, Preview::SOURCE_FORM )['changed'] );
		self::assertFalse( Preview::is_on() );
		self::assertSame( '1', $GLOBALS['ab_test_options']['blog_public'] );
	}

	/* ------------------------------------------- the table of the live site */

	/** The classes of the takeover, with the lock and own(); in a process of its own, as the page of the other tests runs without them. */
	private static function with_the_takeover(): void {
		foreach ( array( 'key', 'order', 'copy' ) as $class ) {
			require_once __DIR__ . '/../includes/sync/class-sync-' . $class . '.php';
		}
	}

	/** This copy runs on the very options table of its live site: the row home names the live site, WP_HOME this copy. */
	private static function on_the_table_of_the_live_site( string $public ): void {
		self::with_the_takeover();
		$GLOBALS['ab_test_options']['home']        = 'https://live.example.test';
		$GLOBALS['ab_test_home']                   = 'https://copy.example.test';
		$GLOBALS['ab_test_options']['blog_public'] = $public;
		ab_test_staging_copy();
		self::assertSame( '', \AB_MCP_Sync_Copy::own() );
	}

	/**
	 * Prüft: a copy that may stand on the options table of its live site is
	 * shared, private and open as any other, closed for visitors and not to
	 * be listed, and never writes the search engine visibility: not on
	 * sharing, making private, opening or keeping, nor when the plugin goes
	 * off and on; and the record holds no value that uninstall.php or the
	 * live site would write back.
	 * Sonst: showing the copy to a client takes the live site out of the
	 * search engines, or puts it back in against the choice of its owner.
	 */
	#[DataProvider( 'visibilities' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function testACopyOnTheTableOfItsLiveSiteLeavesTheSearchEnginesOfTheLiveSiteAlone( string $public ): void {
		self::on_the_table_of_the_live_site( $public );
		$closed = static function ( string $step ) use ( $public ): void {
			self::assertSame( $public, $GLOBALS['ab_test_options']['blog_public'], $step . ': the live site stays as it was for search engines.' );
			self::assertSame( array(), self::lets_in( '', '' ), $step );
			self::assertSame( Preview::ROBOTS, Preview::headers( array() )['X-Robots-Tag'] ?? '', $step );
			self::assertFalse( isset( self::raw()['blog_public'] ), $step . ': nothing to write back.' );
		};
		self::share();
		$closed( 'shared' );
		self::assertTrue( Preview::make_private( 7, Preview::SOURCE_FORM )['changed'] );
		$closed( 'private' );
		self::assertTrue( Preview::disable( 7, Preview::SOURCE_FORM )['changed'] );
		self::assertFalse( Preview::is_on() );
		self::assertTrue( Preview::make_private( 7, Preview::SOURCE_FORM )['changed'] );
		$closed( 'private again' );
		Preview::on_deactivate();
		Preview::on_activate();
		$closed( 'the plugin off and on' );
		self::change( array( AB_MCP_Settings::MARK => AB_MCP_Settings::MARK_ELSEWHERE ) );
		self::assertTrue( Preview::keep( 7, Preview::SOURCE_FORM )['changed'] );
		self::assertSame( array( $public, 0 ), array( $GLOBALS['ab_test_options']['blog_public'], ab_test_writes( 'blog_public' ) ) );
	}

	/** @return array<string,array{0:string}> */
	public static function visibilities(): array {
		return array(
			'the live site may be listed'   => array( '1' ),
			'its owner keeps it out'        => array( '0' ),
		);
	}

	/* ------------------------------------------------------------- summary */

	/**
	 * Prüft: the report names whether the copy is shared, until when, and when
	 * it last was, and never the password or its seal.
	 * Sonst: the assistant tells the person a wrong end, or repeats the password.
	 */
	public function testTheReportNamesTheSharingWithoutThePassword(): void {
		$iso = '/\A\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ\z/';
		$off = Preview::summary();
		self::assertSame( array( false, '', '' ), array( $off['shared'], $off['shared_until'], $off['last_shared_until'] ) );

		$password = self::share();
		$on       = Preview::summary();
		self::assertSame( array( true, gmdate( 'Y-m-d\TH:i:s\Z', Preview::state()['until'] ), '' ), array( $on['shared'], $on['shared_until'], $on['last_shared_until'] ) );
		self::assertMatchesRegularExpression( $iso, $on['shared_until'] );
		$all = (string) json_encode( $on );
		self::assertFalse( str_contains( $all, $password ) || str_contains( $all, self::raw()['share_password'] ) || str_contains( $all, self::raw()['hash'] ) );

		Preview::make_private( 7, Preview::SOURCE_FORM );
		$private = Preview::summary();
		self::assertSame( array( true, false, '' ), array( $private['enabled'], $private['shared'], $private['shared_until'] ) );
		self::assertMatchesRegularExpression( $iso, $private['last_shared_until'] );
	}
}
