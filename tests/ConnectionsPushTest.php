<?php
/**
 * Connections and write access after a host pushed the staging copy to the
 * live site (part 3 of «Rolle, Vorschau-Sperre und Verbindungen nach
 * Hoster-Push», branch 2). Thomas 19.12.2026: «Nach einem erkannten Push
 * gelten diese mitgewanderten Verbindungen auf Live nicht.» A push counts as
 * recognised only with the pair as proof (S2, AB_MCP_Settings::push_state()).
 * What must hold:
 * - R8 (a): after the push a connection of the copy (with the mark of the
 *   copy, or none, a build before this branch) gets the 401 with its way;
 *   the card «Is your AI connected?» counts none; «Your connections» does
 *   not list it and says why in sentence 8; ab_mcp_tokens stays byte for
 *   byte. A connection made on the live site applies. After the role is
 *   confirmed there, the old one stays refused (pushed).
 * - R8 (b): a connection made on the live site, cloned with the copy and
 *   rotated there, does not apply on the live site after the push; nor
 *   does one cloned and not rotated (decision of the lead after Codex A).
 * - Codex A, decision of the lead 19.12.: after the push nothing applies
 *   that stood in the database when the push came, made on the live site
 *   before the clone included: (a) a connection revoked on the live site
 *   after the clone, (b) one rotated there (its old secret), (c) write
 *   access switched off there. (d) What is made, rotated or switched on
 *   on the live site after the push applies, after the role is confirmed
 *   there too, until the next push of a copy cloned again. (e) The copy
 *   itself: its own connections and write access apply.
 * - Codex A, second round (decision A of the steering 19.12.): a copy
 *   cloned again from the live site before the role is confirmed there
 *   gives its record a new value at its first request, so its push is a
 *   new push: a connection, an OAuth token and write access made on the
 *   live site after the first push and revoked or switched off there do
 *   not apply after the second. The named limit: a clone that runs no
 *   request keeps the old push. A request under a foreign host changes
 *   nothing on the live site nor on the clone, but its own field.
 * - R9: write access of the copy reads off after the push, with sentence 9;
 *   the box on the live site switches it on with the mark of the live site;
 *   until then the confirmation of the copy stays stored as it was.
 * - Point 5 of 19.12.: confirming the role takes back «no more» only of the
 *   connections that apply; one that came along keeps its entry.
 * - G6: without the push state connections and write access are as before.
 * - Sentences 18 and 19 (the named limits (1) and (2) of branch 2, the
 *   steering 19.12.): 18 at the question of the role on the live site and
 *   in «Your connections» while the push state holds; 19 in «Your
 *   connections» where WP_HOME is set, until the role is confirmed there;
 *   neither outside the push state. Each names its way.
 * - K2, a named limit (the steering 19.12.): under the host of the copy a
 *   request to the live site lets a connection and write access of the
 *   copy in, before and after the role is confirmed there.
 * - «Remove them» (the steering 19.12., decision A): beside sentence 8 on
 *   every site after a push, a person's click removes the connections that
 *   do not apply here at that moment, never one that applies, nothing
 *   without the click; after it the token of the copy gets the 401 under
 *   the host of the copy too, and sentence 8, the button and the part K2 of
 *   sentence 19 go. A GET, a wrong nonce and a missing right are refused
 *   with their way.
 * R8 (a) and R9 run without and with the addresses replaced (S by L in
 * every stored value, as a replace that knows serialized values does).
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Admin;
use AB_MCP_Auth;
use AB_MCP_REST_Controller;
use AB_MCP_Settings;
use AB_MCP_Site_Mode;
use AB_MCP_Staging;
use AB_MCP_Staging_Gate;
use AB_MCP_Sync_Key;
use AB_MCP_Tool_Registry;
use AB_MCP_Tools_System;
use AbTestExit;
use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;
use WP_Error;
use WP_REST_Request;

require_once __DIR__ . '/../includes/class-page-cache.php';
require_once __DIR__ . '/../includes/class-preview-protection.php';
require_once __DIR__ . '/../includes/class-staging-gate.php';
require_once __DIR__ . '/../includes/tools/class-tools-staging.php';
require_once __DIR__ . '/../includes/tools/class-tools-system.php';
require_once __DIR__ . '/sync-run-stubs.php';
require_once __DIR__ . '/sync-stubs.php';

final class ConnectionsPushTest extends TestCase {

	const S = 'https://staging.example.test';
	const L = 'https://example.test';

	// The wording Thomas accepted on 20.12.2026 (saetze-push-neu-2012.md);
	// the names keep the numbers of the list before it: SATZ_8 is sentence
	// 10, SATZ_9 sentence 11, SATZ_12 sentence 12 (in «Your connections»),
	// SATZ_19_K2 sentence 14, REMOVED sentence 13, STALE and UNSAVED the
	// patterns 16 (with its way, on the error page of WordPress) and 15.
	// SATZ_18 at the question of the role, SATZ_19_K1, REMOVE_CAP and
	// REMOVE_WAY in the words the steering gave on 20.12.2026 for
	// push-saetze-offen.md; SATZ_8_REST, the second sentence of sentence 10
	// alone, beside a connection that applies here.
	const SATZ_8  = 'Your AI is not connected to this site yet. The connections of your staging copy do not work here.';
	const SATZ_8_REST = 'The connections of your staging copy do not work here.';
	const SATZ_9  = 'Off. Your AI can read this site, but not change it. Switch on to allow changes here.';
	const SATZ_12 = 'After a push, check here which AIs are connected. An older copy can bring back connections you had removed.';
	const SATZ_18 = 'After a push, check under AlphaBridge → AI Connection which AIs are connected. An older copy can bring back connections you had removed.';
	const SATZ_19_K1 = 'On this server, connections you make here may stop working until you confirm whether this is your live site. Confirm it under AlphaBridge → Staging. If a connection stopped working, connect your AI again.';
	const SATZ_19_K2 = 'On this server the old connections may still work. Click “Remove old connections” to be safe.';
	const REMOVE     = 'Remove old connections';
	const REMOVE_CAP = 'Nothing was removed. Only an administrator can remove old connections. Ask an administrator to do it.';
	const REMOVE_WAY = 'Nothing was removed. Open AlphaBridge → AI Connection and click “Remove old connections” there.';
	const REMOVED    = 'Old connections removed. The connections you made on this site are still there.';
	const STALE      = 'This page was out of date. Nothing was changed. Open AlphaBridge → AI Connection again and try again.';
	const UNSAVED    = 'That did not work: the change could not be saved. Please try again. If it happens again, the database of this site is not accepting changes at the moment; try again later.';
	const OFF     = 'Off. Your AI assistant can read, but not change anything.';
	const ON_LIVE = 'On. Your AI assistant can read and change this live site.';
	const WAY_401 = 'Invalid or missing bearer token. Send the connection\'s token as "Authorization: Bearer …" or connect again; an administrator manages connections under AlphaBridge → AI Connection.';

	protected function setUp(): void {
		ab_test_reset();
		$GLOBALS['wpdb'] = new \AbTestSyncWpdb();
		ab_test_add_user( 3 );
		$GLOBALS['ab_test_current_user'] = 3;
		$GLOBALS['ab_test_can']          = static fn(): bool => true;
		$GLOBALS['ab_test_options']['blog_public'] = '1';
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
		( new ReflectionProperty( AB_MCP_Auth::class, 'current_scope' ) )->setValue( null, 'full' );
		self::at( self::S );
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
		( new ReflectionProperty( AB_MCP_Admin::class, 'home_constant' ) )->setValue( null, 'WP_HOME' );
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
	}

	/* ------------------------------------------------------------ helpers */

	/** This site runs at the address: the option home and home_url(). */
	private static function at( string $address ): void {
		$GLOBALS['ab_test_options']['home'] = $address;
		$GLOBALS['ab_test_home']            = $address;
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

	/** At S: the report of a copy made it the staging site of L, with its key. */
	private static function copy_at_s(): void {
		$saved = AB_MCP_Staging::locked( static fn() => AB_MCP_Staging::save_locked( 'staging', self::L, 'production', 3, AB_MCP_Staging::SOURCE_COPY ) );
		self::assertIsArray( $saved );
		self::assertIsArray( AB_MCP_Sync_Key::renew() );
		self::assertSame( 'staging', AB_MCP_Staging::role() );
	}

	/** A connection made here; with $unmarked, as a build before this branch stored it (no mark). */
	private static function connect( string $label, bool $unmarked = false ): string {
		$plain = AB_MCP_Settings::add_token( 3, $label, 'full', 0 );
		if ( $unmarked ) {
			$tokens = $GLOBALS['ab_test_options'][ AB_MCP_Settings::OPT_TOKENS ];
			foreach ( $tokens as $i => $entry ) {
				if ( $label === $entry['label'] ) {
					unset( $tokens[ $i ][ AB_MCP_Settings::MARK ] );
				}
			}
			$GLOBALS['ab_test_options'][ AB_MCP_Settings::OPT_TOKENS ] = $tokens;
		}
		return $plain;
	}

	/** The stored entry of a connection, by its label. */
	private static function entry( string $label ): array {
		foreach ( $GLOBALS['ab_test_options'][ AB_MCP_Settings::OPT_TOKENS ] as $entry ) {
			if ( $label === $entry['label'] ) {
				return $entry;
			}
		}
		self::fail( 'No connection ' . $label . '.' );
	}

	/** The stored option ab_mcp_tokens, byte for byte. */
	private static function tokens_row(): string {
		return serialize( $GLOBALS['ab_test_options'][ AB_MCP_Settings::OPT_TOKENS ] ?? null );
	}

	/** What the MCP route answers a request with the token. */
	private static function permission( string $plain ) {
		$request = new WP_REST_Request();
		$request->set_header( 'Authorization', 'Bearer ' . $plain );
		return ( new AB_MCP_REST_Controller( new AB_MCP_Tool_Registry() ) )->check_permission( $request );
	}

	/** The route refuses the token with the 401 and its way. */
	private static function assertRefused( string $plain, string $which ): void {
		self::assertFalse( AB_MCP_Auth::verify_token( $plain ), $which . ': verify_token() lets it in.' );
		$answer = self::permission( $plain );
		self::assertInstanceOf( WP_Error::class, $answer, $which . ': the route lets it in.' );
		self::assertSame( 'ab_mcp_unauthorized', $answer->get_error_code(), $which );
		self::assertSame( 401, $answer->get_error_data()['status'], $which );
		self::assertSame( self::WAY_401, $answer->get_error_message(), $which . ': the 401 names its way.' );
	}

	/** The page «AI Connection». */
	private static function page(): string {
		$r = new AB_MCP_Tool_Registry();
		$r->set_current_group( 'content', 'Posts & Pages' );
		$r->register( 'wp_list_posts', array( 'description' => 'List posts.' ) );
		$r->register( 'wp_update_post', array( 'description' => 'Update a post.' ) );
		ob_start();
		( new AB_MCP_Admin( $r ) )->render();
		return (string) ob_get_clean();
	}

	private static function xpath( string $html ): DOMXPath {
		$doc = new DOMDocument();
		$doc->loadHTML( '<!doctype html><meta charset="utf-8"><body>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		return new DOMXPath( $doc );
	}

	private static function text( ?\DOMNode $node ): string {
		return null === $node ? '' : trim( (string) preg_replace( '/\s+/', ' ', $node->textContent ) );
	}

	/** The hashes «Your connections» lists, in order. */
	private static function listed( string $html ): array {
		$out = array();
		foreach ( self::xpath( $html )->query( '//div[@id="ab-connections"]//tbody[@class="ab-conn-rows"]/tr[@data-hash]' ) as $row ) {
			$out[] = $row->getAttribute( 'data-hash' );
		}
		return $out;
	}

	/** The card «Your connections», as text. */
	private static function connections_card( string $html ): string {
		return self::text( self::xpath( $html )->query( '//div[@id="ab-connections"]' )->item( 0 ) );
	}

	/** The line of the switch of write access, as text. */
	private static function mode_status( string $html ): string {
		return self::text( self::xpath( $html )->query( '//*[@id="ab-mode-status"]' )->item( 0 ) );
	}

	/** The section «Staging first» on the page «Staging», as HTML. */
	private static function staging_first(): string {
		return (string) ( new ReflectionMethod( AB_MCP_Admin::class, 'staging_first_html' ) )->invoke( new AB_MCP_Admin() );
	}

	/** The form «Role of this site» on the page «Staging», as HTML. */
	private static function role_section(): string {
		return (string) ( new ReflectionMethod( AB_MCP_Admin::class, 'staging_record_html' ) )->invoke( new AB_MCP_Admin() );
	}

	/** WP_HOME set in wp-config.php or not, through the seam of sentence 16 (it cannot be defined here and taken back). */
	private static function wp_home( bool $set ): void {
		if ( ! \defined( 'AB_TEST_CONNECTIONS_WP_HOME' ) ) {
			\define( 'AB_TEST_CONNECTIONS_WP_HOME', self::L );
		}
		( new ReflectionProperty( AB_MCP_Admin::class, 'home_constant' ) )->setValue( null, $set ? 'AB_TEST_CONNECTIONS_WP_HOME' : 'AB_TEST_CONNECTIONS_NO_WP_HOME' );
	}

	/** connections_used of wp_site_info. */
	private static function connections_used(): int {
		return (int) ( new ReflectionMethod( AB_MCP_Tools_System::class, 'alphabridge_block' ) )->invoke( null )['connections_used'];
	}

	/** The notice a redirect names. */
	private static function notice_of( string $url ): string {
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		return (string) ( $query['ab_notice'] ?? $url );
	}

	/** Send the form «Role of this site»; returns the notice it redirected to. */
	private static function submit( string $role ): string {
		$_POST    = array(
			'staging_role' => $role,
			'partner_url'  => '',
			'host'         => '',
			'_wpnonce'     => 'nonce-ab_mcp_staging',
		);
		$_REQUEST = $_POST;
		try {
			( new AB_MCP_Admin() )->handle_staging_record();
		} catch ( AbTestExit $exit ) {
			self::assertSame( 'redirect', $exit->kind, $exit->detail );
			return self::notice_of( $exit->detail );
		} finally {
			$_POST    = array();
			$_REQUEST = array();
		}
		self::fail( 'The form ended without a redirect.' );
	}

	/** Tick the box and switch write access on, as the page «AI Connection» does. */
	private static function switch_on(): string {
		$_POST    = array(
			'mode'           => AB_MCP_Site_Mode::FULL,
			'notice_version' => AB_MCP_Site_Mode::NOTICE_VERSION,
			'notice_hash'    => AB_MCP_Site_Mode::notice_hash(),
			'confirm_full'   => '1',
			'_wpnonce'       => 'nonce-ab_mcp_site_mode',
		);
		$_REQUEST = $_POST;
		try {
			( new AB_MCP_Admin() )->handle_site_mode();
		} catch ( AbTestExit $exit ) {
			self::assertSame( 'redirect', $exit->kind, $exit->detail );
			return self::notice_of( $exit->detail );
		} finally {
			$_POST    = array();
			$_REQUEST = array();
		}
		self::fail( 'The switch ended without a redirect.' );
	}

	/** The record of the confirmation of write access as stored. */
	private static function confirmation_row(): string {
		$opts = $GLOBALS['ab_test_options'][ AB_MCP_Settings::OPT_OPTIONS ] ?? array();
		return serialize( $opts[ AB_MCP_Site_Mode::KEY_CONFIRMATION ] ?? null );
	}

	/** @return array<string,array{0:bool}> */
	public static function replacing(): array {
		return array(
			'addresses as pushed' => array( false ),
			'addresses replaced'  => array( true ),
		);
	}

	/* ------------------------------------------------------------- R8 (a) */

	#[DataProvider( 'replacing' )]
	public function testR8AAfterThePushTheConnectionsOfTheCopyDoNotApply( bool $replace ): void {
		self::copy_at_s();
		$marked   = self::connect( 'Made on the copy' );
		$unmarked = self::connect( 'From a build before', true );
		AB_MCP_Staging_Gate::set_setting( AB_MCP_Staging_Gate::ASK );
		self::assertSame( 3, AB_MCP_Auth::verify_token( $marked ), 'At S the connection of the copy applies.' );
		self::assertSame( 3, AB_MCP_Auth::verify_token( $unmarked ), 'At S a connection without a mark applies.' );

		self::push( $replace );
		$row = self::tokens_row();

		self::assertRefused( $marked, 'with the mark of the copy' );
		self::assertRefused( $unmarked, 'without a mark' );
		self::assertFalse( AB_MCP_Auth::connection_state()['connected'], '«Is your AI connected?» counts a connection of the copy.' );
		self::assertSame( 0, self::connections_used(), 'wp_site_info counts a connection of the copy.' );
		$page = self::page();
		self::assertSame( array(), self::listed( $page ), '«Your connections» lists a connection of the copy.' );
		self::assertStringContainsString( self::SATZ_8, self::connections_card( $page ), '«Your connections» does not say why the list is empty.' );
		self::assertStringNotContainsString( 'Made on the copy', self::staging_first(), '«Staging first» lists a connection of the copy.' );
		self::assertSame( $row, self::tokens_row(), 'ab_mcp_tokens changed.' );

		// A connection made on the live site applies, beside the old ones.
		$live = self::connect( 'Made on live' );
		self::assertSame( 3, AB_MCP_Auth::verify_token( $live ), 'A connection made on the live site is refused.' );
		self::assertTrue( self::permission( $live ), 'The route refuses a connection made on the live site.' );
		self::assertTrue( AB_MCP_Auth::connection_state()['connected'] );
		self::assertSame( 1, self::connections_used() );
		$page = self::page();
		self::assertSame( array( hash( 'sha256', $live ) ), self::listed( $page ) );
		self::assertStringNotContainsString( self::SATZ_8, self::connections_card( $page ), 'Beside a connection that applies here, not sentence 10 whole.' );
		self::assertStringContainsString( self::SATZ_8_REST, self::connections_card( $page ), 'Its second sentence goes while a connection of the copy is stored.' );
		self::assertStringContainsString( 'Made on live', self::staging_first() );
		self::assertStringNotContainsString( 'Made on the copy', self::staging_first() );

		// The role confirmed on the live site: the old ones stay refused.
		self::assertSame( 'staging_saved', self::submit( 'production' ) );
		self::assertSame( 'production', AB_MCP_Staging::role() );
		self::assertRefused( $marked, 'after the role was confirmed, with the mark of the copy' );
		self::assertRefused( $unmarked, 'after the role was confirmed, without a mark' );
		self::assertSame( 3, AB_MCP_Auth::verify_token( $live ) );
		self::assertSame( array( hash( 'sha256', $live ) ), self::listed( self::page() ) );
	}

	/* ------------------------------------------------------------- R8 (b) */

	public function testR8BAConnectionRotatedOnTheCopyDoesNotApplyOnTheLiveSite(): void {
		// At L: two connections made on the live site.
		self::at( self::L );
		$rotated = self::connect( 'Rotated on the copy' );
		$kept    = self::connect( 'Kept as made on live' );
		// The host clones L to S; at S the first one is rotated, then the
		// copy reports to its live site.
		self::at( self::S );
		$rotated = AB_MCP_Settings::rotate_token( hash( 'sha256', $rotated ) );
		self::assertNotSame( '', $rotated );
		self::copy_at_s();
		self::assertSame( 3, AB_MCP_Auth::verify_token( $rotated ), 'At S the rotated connection applies.' );

		self::push( false );

		self::assertRefused( $rotated, 'rotated on the copy' );
		// It stood in the database when the push came (Codex A).
		self::assertRefused( $kept, 'made on the live site before the clone' );
		self::assertSame( array(), self::listed( self::page() ) );
	}

	/* ------------------------------------- Codex A: what stood in the database */

	/**
	 * The host cloned L to S: from here on the test stands at S, on a copy of
	 * the database of L, and the copy reports to its live site. Returns the
	 * database of L as it stands at the clone.
	 */
	private static function clone_to_s(): array {
		$live = $GLOBALS['ab_test_options'];
		self::at( self::S );
		self::copy_at_s();
		return $live;
	}

	/**
	 * On the live site between the clone and the push: the test stands at L,
	 * on its own database, and runs $change there; then back at S, on the
	 * database of the copy, which the push gives to L.
	 */
	private static function on_live( array $live, callable $change ): void {
		$copy                       = $GLOBALS['ab_test_options'];
		$GLOBALS['ab_test_options'] = $live;
		self::at( self::L );
		$change();
		$GLOBALS['ab_test_options'] = $copy;
		self::at( self::S );
	}

	#[DataProvider( 'replacing' )]
	public function testAAConnectionRevokedOnTheLiveSiteAfterTheCloneStaysRevokedAfterThePush( bool $replace ): void {
		self::at( self::L );
		$hand  = self::connect( 'Revoked on live' );
		// As the OAuth flow issues an access token (AB_MCP_OAuth).
		$oauth = AB_MCP_Settings::add_token( 3, 'Claude', 'full', 0, 'client-1' );
		$live  = self::clone_to_s();
		self::assertSame( 3, AB_MCP_Auth::verify_token( $hand ), 'At S a connection cloned from L applies.' );
		self::on_live(
			$live,
			static function () use ( $hand, $oauth ): void {
				AB_MCP_Settings::delete_token( hash( 'sha256', $hand ) );
				AB_MCP_Settings::delete_token( hash( 'sha256', $oauth ) );
				self::assertFalse( AB_MCP_Auth::verify_token( $hand ), 'At L the revoked connection applies.' );
			}
		);

		self::push( $replace );
		self::assertTrue( AB_MCP_Settings::push_state(), 'The pair proves the push.' );
		$row = self::tokens_row();

		self::assertRefused( $hand, 'revoked on the live site, back with the push' );
		self::assertRefused( $oauth, 'issued by OAuth on the live site, revoked there, back with the push' );
		self::assertFalse( AB_MCP_Auth::connection_state()['connected'], '«Is your AI connected?» counts a revoked connection.' );
		self::assertSame( 0, self::connections_used(), 'wp_site_info counts a revoked connection.' );
		$page = self::page();
		self::assertSame( array(), self::listed( $page ), '«Your connections» lists a revoked connection.' );
		self::assertStringContainsString( self::SATZ_8, self::connections_card( $page ) );
		self::assertSame( $row, self::tokens_row(), 'ab_mcp_tokens changed.' );
	}

	public function testBTheOldSecretOfAConnectionRotatedOnTheLiveSiteAfterTheCloneDoesNotApplyAfterThePush(): void {
		self::at( self::L );
		$old  = self::connect( 'Rotated on live' );
		$live = self::clone_to_s();
		self::on_live(
			$live,
			static function () use ( $old ): void {
				$new = AB_MCP_Settings::rotate_token( hash( 'sha256', $old ) );
				self::assertNotSame( '', $new );
				self::assertFalse( AB_MCP_Auth::verify_token( $old ), 'At L the old secret applies after the rotation.' );
				self::assertSame( 3, AB_MCP_Auth::verify_token( $new ) );
			}
		);

		self::push( false );

		self::assertRefused( $old, 'the old secret of a connection rotated on the live site, back with the push' );
		$page = self::page();
		self::assertSame( array(), self::listed( $page ) );
		self::assertStringContainsString( self::SATZ_8, self::connections_card( $page ) );
	}

	public function testCWriteAccessSwitchedOffOnTheLiveSiteAfterTheCloneReadsOffAfterThePush(): void {
		self::at( self::L );
		self::assertSame( 'mode_full', self::switch_on() );
		$live = self::clone_to_s();
		self::assertTrue( AB_MCP_Site_Mode::is_full(), 'At S write access cloned from L is on.' );
		self::on_live(
			$live,
			static function (): void {
				AB_MCP_Site_Mode::switch_to_read( 3, AB_MCP_Site_Mode::SOURCE_FORM );
				self::assertFalse( AB_MCP_Site_Mode::is_full() );
			}
		);

		self::push( false );
		$row = self::confirmation_row();

		self::assertSame( AB_MCP_Site_Mode::READ, AB_MCP_Site_Mode::get(), 'Write access switched off on the live site applies again after the push.' );
		$status = self::mode_status( self::page() );
		self::assertStringStartsWith( self::SATZ_9, $status, 'Sentence 11 in place of the line of the switch.' );
		self::assertSame( $row, self::confirmation_row(), 'The confirmation changed before the box was ticked.' );
	}

	public function testDWhatIsMadeOnTheLiveSiteAfterThePushAppliesUntilTheNextPush(): void {
		self::at( self::L );
		self::connect( 'Made on live before' );
		self::clone_to_s();
		self::push( false );

		// After the push, on the live site: connected and switched on anew.
		$after = self::connect( 'Made on live after the push' );
		self::assertSame( 'mode_full', self::switch_on() );
		self::assertSame( 3, AB_MCP_Auth::verify_token( $after ), 'A connection made on the live site after the push is refused.' );
		self::assertTrue( self::permission( $after ) );
		self::assertSame( AB_MCP_Site_Mode::FULL, AB_MCP_Site_Mode::get(), 'Write access switched on after the push reads off.' );
		$rotated = AB_MCP_Settings::rotate_token( hash( 'sha256', $after ) );
		self::assertSame( 3, AB_MCP_Auth::verify_token( $rotated ), 'A connection rotated on the live site after the push is refused.' );
		self::assertSame( array( hash( 'sha256', $rotated ) ), self::listed( self::page() ) );

		// The role confirmed on the live site: they still apply.
		self::assertSame( 'staging_saved', self::submit( 'production' ) );
		self::assertTrue( AB_MCP_Settings::push_state() );
		self::assertSame( 3, AB_MCP_Auth::verify_token( $rotated ), 'After the role was confirmed the connection made after the push is refused.' );
		self::assertSame( AB_MCP_Site_Mode::FULL, AB_MCP_Site_Mode::get(), 'After the role was confirmed write access switched on after the push reads off.' );

		// The host clones L to S again; on the live site the connection is
		// revoked and write access switched off; the copy is pushed again.
		$live = self::clone_to_s();
		self::assertSame( 3, AB_MCP_Auth::verify_token( $rotated ), 'At S a connection cloned from L is refused.' );
		self::assertTrue( AB_MCP_Site_Mode::is_full(), 'At S write access cloned from L is off.' );
		self::on_live(
			$live,
			static function () use ( $rotated ): void {
				AB_MCP_Settings::delete_token( hash( 'sha256', $rotated ) );
				AB_MCP_Site_Mode::switch_to_read( 3, AB_MCP_Site_Mode::SOURCE_FORM );
			}
		);
		self::push( false );

		self::assertTrue( AB_MCP_Settings::push_state() );
		self::assertRefused( $rotated, 'made after the first push, revoked on the live site, back with the second push' );
		self::assertSame( AB_MCP_Site_Mode::READ, AB_MCP_Site_Mode::get(), 'Write access switched off on the live site applies again after the second push.' );
	}

	public function testEOnTheCopyItsOwnConnectionsAndWriteAccessApply(): void {
		self::at( self::L );
		$cloned = self::connect( 'Made on live, cloned' );
		self::clone_to_s();
		$own = self::connect( 'Made on the copy' );
		self::assertSame( 'mode_full', self::switch_on() );
		$copy = $GLOBALS['ab_test_options'];

		$check = static function () use ( $cloned, $own ): void {
			self::assertFalse( AB_MCP_Settings::push_state(), 'The copy is in the push state.' );
			self::assertSame( 3, AB_MCP_Auth::verify_token( $own ), 'On the copy its own connection is refused.' );
			self::assertSame( 3, AB_MCP_Auth::verify_token( $cloned ), 'On the copy a connection cloned with it is refused.' );
			self::assertSame( AB_MCP_Site_Mode::FULL, AB_MCP_Site_Mode::get(), 'On the copy its own write access reads off.' );
			self::assertSame( 2, self::connections_used() );
			$page = self::page();
			self::assertStringNotContainsString( self::SATZ_8, $page );
			self::assertStringNotContainsString( self::SATZ_9, $page );
		};
		$check();

		// The host pushes the copy to the live site; the copy runs on.
		self::push( false );
		self::assertRefused( $own, 'on the live site, made on the copy' );
		$GLOBALS['ab_test_options'] = $copy;
		self::at( self::S );
		$check();
	}

	/* ------------- Codex A, second round: a copy cloned again before the role is confirmed */

	const F = 'https://fremd.example.test';

	/** The site runs a request; at its end a clone gives its record a new value (AB_MCP_Staging::at_shutdown()). */
	private static function loaded(): void {
		AB_MCP_Staging::at_shutdown();
	}

	/** The stored settings, byte for byte. */
	private static function options_row(): string {
		return serialize( $GLOBALS['ab_test_options'][ AB_MCP_Settings::OPT_OPTIONS ] ?? null );
	}

	/** The stored record of role and pair. */
	private static function staging_record(): array {
		return $GLOBALS['ab_test_options'][ AB_MCP_Settings::OPT_OPTIONS ][ AB_MCP_Settings::KEY_STAGING ];
	}

	/** Does the stored preview protection lock this address? */
	private static function locks(): bool {
		$preview = $GLOBALS['ab_test_options'][ AB_MCP_Settings::OPT_OPTIONS ][ AB_MCP_Settings::KEY_PREVIEW ] ?? null;
		return AB_MCP_Settings::preview_stored_on( $preview ) && AB_MCP_Settings::preview_applies( $preview );
	}

	/**
	 * Steps 1 and 2: the copy at S (a request there writes nothing) is pushed
	 * to L; on L, before its role is confirmed, the AI is connected by hand
	 * and by OAuth and write access is switched on. With $protected the copy
	 * switched its preview protection on. Returns the two tokens.
	 */
	private static function pushed_and_connected_on_live( bool $replace, bool $protected = false ): array {
		self::copy_at_s();
		if ( $protected ) {
			$GLOBALS['ab_test_options'][ AB_MCP_Settings::OPT_OPTIONS ][ AB_MCP_Settings::KEY_PREVIEW ] = array(
				'on'                  => true,
				'hash'                => 'hash-of-the-copy',
				AB_MCP_Settings::MARK => self::mark( self::S ),
			);
		}
		$row = self::options_row();
		self::loaded();
		self::assertSame( $row, self::options_row(), 'The copy wrote at a request without a clone.' );
		self::push( $replace );
		self::assertTrue( AB_MCP_Settings::push_state(), 'The pair proves the push.' );
		$hand  = self::connect( 'Made on live after the push' );
		$oauth = AB_MCP_Settings::add_token( 3, 'Claude', 'full', 0, 'client-1' );
		self::assertSame( 'mode_full', self::switch_on() );
		self::assertSame( 3, AB_MCP_Auth::verify_token( $hand ) );
		self::assertSame( 3, AB_MCP_Auth::verify_token( $oauth ) );
		self::assertSame( AB_MCP_Site_Mode::FULL, AB_MCP_Site_Mode::get() );
		return array( $hand, $oauth );
	}

	/** Step 3: the host clones L to S again; the copy reads the record as its own and does not report. Returns the database of L. */
	private static function cloned_again(): array {
		$live = $GLOBALS['ab_test_options'];
		self::at( self::S );
		self::assertSame( 'staging', AB_MCP_Staging::role() );
		return $live;
	}

	/** Step 4: on L the role is confirmed, then the connections are revoked and write access is switched off. */
	private static function confirmed_and_revoked_on_live( array $live, array $tokens ): void {
		self::on_live(
			$live,
			static function () use ( $tokens ): void {
				self::assertSame( 'staging_saved', self::submit( 'production' ) );
				foreach ( $tokens as $plain ) {
					AB_MCP_Settings::delete_token( hash( 'sha256', $plain ) );
					self::assertFalse( AB_MCP_Auth::verify_token( $plain ), 'At L a revoked connection applies.' );
				}
				AB_MCP_Site_Mode::switch_to_read( 3, AB_MCP_Site_Mode::SOURCE_FORM );
			}
		);
	}

	#[DataProvider( 'replacing' )]
	public function testFourStepsACopyClonedAgainAndLoadedBringsNothingRevokedOnLiveBack( bool $replace ): void {
		list( $hand, $oauth ) = self::pushed_and_connected_on_live( $replace );
		$live   = self::cloned_again();
		$before = self::staging_record();
		$tokens = self::tokens_row();

		// The clone runs its first request: a new value in its own field, nothing else.
		self::loaded();
		$after = self::staging_record();
		self::assertArrayHasKey( AB_MCP_Settings::COPY, $after, 'The clone gave its record no new value.' );
		self::assertMatchesRegularExpression( '/^[0-9a-f]{32}\z/', $after[ AB_MCP_Settings::COPY ]['id'] );
		self::assertSame( self::mark( self::S ), $after[ AB_MCP_Settings::COPY ][ AB_MCP_Settings::MARK ], 'The address it was set for.' );
		unset( $after[ AB_MCP_Settings::COPY ] );
		self::assertSame( $before, $after, 'The clone changed role, pair, mark or bind.' );
		self::assertSame( $tokens, self::tokens_row(), 'The clone changed the connections.' );
		$row = self::options_row();
		self::loaded();
		self::assertSame( $row, self::options_row(), 'The clone writes a new value at every request.' );

		self::confirmed_and_revoked_on_live( $live, array( $hand, $oauth ) );
		self::push( $replace );

		self::assertTrue( AB_MCP_Settings::push_state(), 'The pair proves the second push.' );
		$row = self::tokens_row();
		self::assertRefused( $hand, 'made on live after the first push, revoked there, back with the second push' );
		self::assertRefused( $oauth, 'issued by OAuth on live after the first push, revoked there, back with the second push' );
		self::assertSame( AB_MCP_Site_Mode::READ, AB_MCP_Site_Mode::get(), 'Write access switched off on live applies again after the second push.' );
		$page = self::page();
		self::assertSame( array(), self::listed( $page ) );
		self::assertStringContainsString( self::SATZ_8, self::connections_card( $page ) );
		self::assertStringContainsString( self::SATZ_9, self::mode_status( $page ) );
		self::assertSame( $row, self::tokens_row(), 'ab_mcp_tokens changed.' );
	}

	/**
	 * The named limit: a clone that runs no request before the host pushes it
	 * back keeps the record of the first push byte for byte, so its push is
	 * the same push, and what live revoked or switched off since applies
	 * again.
	 */
	public function testTheLimitACloneNeverLoadedBringsBackWhatLiveRevokedSince(): void {
		list( $hand, $oauth ) = self::pushed_and_connected_on_live( false );
		$live = self::cloned_again();
		self::confirmed_and_revoked_on_live( $live, array( $hand, $oauth ) );
		self::push( false );

		self::assertTrue( AB_MCP_Settings::push_state() );
		self::assertArrayNotHasKey( AB_MCP_Settings::COPY, self::staging_record() );
		self::assertSame( 3, AB_MCP_Auth::verify_token( $hand ), 'The limit: a revoked connection applies again.' );
		self::assertSame( 3, AB_MCP_Auth::verify_token( $oauth ), 'The limit: a revoked OAuth token applies again.' );
		self::assertSame( AB_MCP_Site_Mode::FULL, AB_MCP_Site_Mode::get(), 'The limit: write access switched off applies again.' );
		self::assertStringContainsString( self::SATZ_12, self::connections_card( self::page() ), 'Where the limit hits, sentence 12 says it.' );
	}

	public function testARequestUnderAForeignHostChangesNothingOnLiveNorOnTheClone(): void {
		list( $hand ) = self::pushed_and_connected_on_live( false, true );
		self::assertFalse( self::locks(), 'The protection of the copy locks the live site.' );
		$options = self::options_row();
		$tokens  = self::tokens_row();

		// Live, under its own address and under a foreign host.
		self::loaded();
		self::at( self::F );
		self::loaded();
		self::at( self::L );
		self::assertSame( $options, self::options_row(), 'A request changed the settings of live.' );
		self::assertSame( $tokens, self::tokens_row(), 'A request changed the connections of live.' );
		self::assertSame( 3, AB_MCP_Auth::verify_token( $hand ), 'A request under a foreign host undid a connection of live.' );
		self::assertSame( AB_MCP_Site_Mode::FULL, AB_MCP_Site_Mode::get(), 'A request under a foreign host switched write access of live off.' );
		self::assertFalse( self::locks(), 'A request under a foreign host locked live.' );

		// The clone, under a foreign host: nothing; at its own address only its own field.
		self::cloned_again();
		self::assertTrue( self::locks(), 'At S the protection of the copy does not lock.' );
		self::at( self::F );
		self::loaded();
		self::at( self::S );
		self::assertSame( $options, self::options_row(), 'A request under a foreign host changed the settings of the clone.' );
		self::loaded();
		$opts = $GLOBALS['ab_test_options'][ AB_MCP_Settings::OPT_OPTIONS ];
		self::assertArrayHasKey( AB_MCP_Settings::COPY, $opts[ AB_MCP_Settings::KEY_STAGING ] );
		unset( $opts[ AB_MCP_Settings::KEY_STAGING ][ AB_MCP_Settings::COPY ] );
		self::assertSame( $options, serialize( $opts ), 'The clone changed more than its own field.' );
		self::assertSame( $tokens, self::tokens_row() );
		self::assertTrue( self::locks(), 'The clone changed its lock.' );
		self::assertSame( 3, AB_MCP_Auth::verify_token( $hand ), 'At S a connection cloned from L is refused.' );
	}

	/**
	 * The named limit K2 (the steering 19.12., the second direction of K1):
	 * where the option home follows the request (WP_HOME from the Host
	 * header) and the server takes the host of the copy, a request to the
	 * live site under that host reads the record that came along as
	 * confirmed at this address: no push state in that request, so a
	 * connection and write access of the copy apply there; under the
	 * address of the live site they stay refused. Also after the role is
	 * confirmed on the live site. The test says the limit; no mechanics.
	 */
	public function testTheLimitK2UnderTheHostOfTheCopyTheConnectionsOfTheCopyApplyOnLive(): void {
		self::copy_at_s();
		$copy = self::connect( 'Made on the copy' );
		self::assertSame( 'mode_full', self::switch_on() );
		self::push( false );
		self::assertTrue( AB_MCP_Settings::push_state(), 'The pair proves the push.' );
		self::assertRefused( $copy, 'under the address of the live site' );
		self::assertSame( AB_MCP_Site_Mode::READ, AB_MCP_Site_Mode::get() );
		$options = self::options_row();

		// The live site, a request under the host of the copy.
		self::at( self::S );
		self::assertFalse( AB_MCP_Settings::push_state(), 'Under the host of the copy the push state holds.' );
		self::assertSame( '', AB_MCP_Settings::push_id() );
		self::assertSame( 3, AB_MCP_Auth::verify_token( $copy ), 'The limit: the connection of the copy applies.' );
		self::assertTrue( self::permission( $copy ), 'The limit: the route lets the connection of the copy in (200).' );
		self::assertSame( AB_MCP_Site_Mode::FULL, AB_MCP_Site_Mode::get(), 'The limit: write access of the copy applies.' );
		$tokens = self::tokens_row();
		self::loaded();
		self::assertSame( $options, self::options_row(), 'The request changed the settings of live.' );
		self::assertSame( $tokens, self::tokens_row(), 'The request changed the connections of live.' );

		// Back under the address of the live site: refused; the role confirmed there.
		self::at( self::L );
		self::assertRefused( $copy, 'again under the address of the live site' );
		self::assertSame( 'staging_saved', self::submit( 'production' ) );
		self::assertRefused( $copy, 'after the role was confirmed' );
		self::at( self::S );
		self::assertSame( 3, AB_MCP_Auth::verify_token( $copy ), 'The limit after the confirmation: the connection of the copy applies.' );
		self::assertTrue( self::permission( $copy ) );
		self::assertSame( AB_MCP_Site_Mode::FULL, AB_MCP_Site_Mode::get(), 'The limit after the confirmation: write access of the copy applies.' );
	}

	/* ------------------------------------------------------- «Remove them» */

	/** The fields of the form «Remove them» in «Your connections», as the browser sends them; none where there is no such form. */
	private static function left_out_form( string $html ): array {
		$xpath = self::xpath( $html );
		$form  = $xpath->query( '//div[@id="ab-connections"]//form[.//button[normalize-space()="' . self::REMOVE . '"]]' )->item( 0 );
		if ( ! $form instanceof \DOMElement ) {
			return array();
		}
		self::assertSame( 'post', $form->getAttribute( 'method' ) );
		self::assertStringContainsString( self::SATZ_8_REST, self::text( $xpath->query( './/button/..', $form )->item( 0 ) ), 'The button stands beside sentence 10, whole or its second sentence.' );
		$post = array();
		foreach ( $xpath->query( './/input[@type="hidden"]', $form ) as $input ) {
			$post[ $input->getAttribute( 'name' ) ] = $input->getAttribute( 'value' );
		}
		return $post;
	}

	/** Send «Remove them» with these fields; returns how the request ended. */
	private static function click( array $fields, string $method = 'POST' ): AbTestExit {
		$was                       = $_SERVER['REQUEST_METHOD'] ?? null;
		$_SERVER['REQUEST_METHOD'] = $method;
		if ( 'POST' === $method ) {
			$_POST = $fields;
		} else {
			$_GET = $fields;
		}
		$_REQUEST = $fields;
		try {
			( new AB_MCP_Admin() )->handle_tokens_left_out();
		} catch ( AbTestExit $exit ) {
			return $exit;
		} finally {
			if ( null === $was ) {
				unset( $_SERVER['REQUEST_METHOD'] );
			} else {
				$_SERVER['REQUEST_METHOD'] = $was;
			}
			$_GET     = array();
			$_POST    = array();
			$_REQUEST = array();
		}
		self::fail( '«Remove them» ended without a redirect or wp_die().' );
	}

	/** Click «Remove them» with these fields; returns the notice it went back to «Your connections» with. */
	private static function removed( array $fields ): string {
		self::assertNotSame( array(), $fields, 'No «Remove them» on the page.' );
		$exit = self::click( $fields );
		self::assertSame( 'redirect', $exit->kind, $exit->detail );
		self::assertStringEndsWith( '#ab-connections', $exit->detail );
		return self::notice_of( $exit->detail );
	}

	/** The text of the notice of the page «AI Connection» for a key. */
	private static function notice_text( string $key ): string {
		$_GET['ab_notice'] = $key;
		ob_start();
		try {
			( new ReflectionMethod( AB_MCP_Admin::class, 'notice' ) )->invoke( new AB_MCP_Admin() );
		} finally {
			$_GET = array();
		}
		return html_entity_decode( trim( strip_tags( (string) ob_get_clean() ) ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * At S a copy with a connection by hand, an OAuth token, one without a
	 * mark (a build before) and write access, pushed to L. Returns the three
	 * tokens.
	 */
	private static function pushed_with_connections_of_the_copy( bool $replace ): array {
		self::copy_at_s();
		$hand     = self::connect( 'Made on the copy' );
		$oauth    = AB_MCP_Settings::add_token( 3, 'Claude', 'full', 0, 'client-1' );
		$unmarked = self::connect( 'From a build before', true );
		self::assertSame( 'mode_full', self::switch_on() );
		self::push( $replace );
		self::assertTrue( AB_MCP_Settings::push_state(), 'The pair proves the push.' );
		self::assertRefused( $hand, 'by hand, before the click' );
		self::assertRefused( $oauth, 'by OAuth, before the click' );
		self::assertRefused( $unmarked, 'without a mark, before the click' );
		return array( $hand, $oauth, $unmarked );
	}

	/**
	 * Sentence 10 (the steering 20.12.2026, Codex A of push-saetze-2012):
	 * whole only while no connection that applies here is listed; beside
	 * one, only its second sentence, with the button. Sentence 12 stands
	 * beside it as before.
	 */
	public function testSentence10WholeOnlyWhileNoConnectionThatAppliesHereIsListed(): void {
		self::copy_at_s();
		self::connect( 'Made on the copy' );
		self::push( false );
		self::assertTrue( AB_MCP_Settings::push_state(), 'The pair proves the push.' );

		// Nothing listed: sentence 10 whole, with the button.
		$page = self::page();
		$card = self::connections_card( $page );
		self::assertSame( array(), self::listed( $page ) );
		self::assertStringContainsString( self::SATZ_8, $card, 'Nothing listed: sentence 10 whole.' );
		self::assertSame( 'ab_mcp_tokens_left_out', self::left_out_form( $page )['action'] ?? null, 'With its button.' );
		self::assertStringContainsString( self::SATZ_12, $card );

		// A connection made here is listed: its second sentence alone.
		$live = self::connect( 'Made on live' );
		$page = self::page();
		$card = self::connections_card( $page );
		self::assertSame( array( hash( 'sha256', $live ) ), self::listed( $page ) );
		self::assertStringNotContainsString( 'Your AI is not connected to this site yet.', $card, 'A connection that applies here is listed: not sentence 10 whole.' );
		self::assertStringContainsString( self::SATZ_8_REST, $card, 'Its second sentence stays.' );
		self::assertSame( 'ab_mcp_tokens_left_out', self::left_out_form( $page )['action'] ?? null, 'With its button, beside the second sentence.' );
		self::assertStringContainsString( self::SATZ_12, $card, 'Sentence 12 beside it as before.' );
	}

	/**
	 * (a) The button removes the connections that do not apply here and
	 * nothing else: a connection made on the live site stays byte for byte,
	 * the settings and the confirmation of write access too. On every site
	 * after a push, WP_HOME or not. The confirmation of the role removes
	 * nothing.
	 */
	#[DataProvider( 'replacing' )]
	public function testRemoveThemARemovesOnlyTheConnectionsThatDoNotApply( bool $replace ): void {
		self::wp_home( false );
		list( $hand, $oauth, $unmarked ) = self::pushed_with_connections_of_the_copy( $replace );
		$live = self::connect( 'Made on live' );
		$page = self::page();
		$form = self::left_out_form( $page );
		self::assertSame( 'ab_mcp_tokens_left_out', $form['action'] ?? null, 'Without WP_HOME too, «Remove them» beside sentence 8.' );
		self::assertSame( array( hash( 'sha256', $live ) ), self::listed( $page ) );

		// Nothing goes without the click, the confirmation of the role neither.
		$row = self::tokens_row();
		self::assertSame( 'staging_saved', self::submit( 'production' ) );
		self::assertSame( $row, self::tokens_row(), 'The confirmation of the role removed or changed a connection.' );
		self::assertCount( 4, $GLOBALS['ab_test_options'][ AB_MCP_Settings::OPT_TOKENS ] );

		// A field of «Staging first» on the connection made here stays as it is.
		AB_MCP_Settings::update_token_fields(
			hash( 'sha256', $live ),
			array(
				AB_MCP_Staging_Gate::FIELD_NEVER => array(
					'at'      => 1700000000,
					'setting' => AB_MCP_Staging_Gate::ASK,
					'role'    => 'production',
				),
			)
		);
		$kept    = self::entry( 'Made on live' );
		$options = self::options_row();
		self::assertSame( 'left_out_removed', self::removed( $form ) );

		self::assertSame( array( $kept ), $GLOBALS['ab_test_options'][ AB_MCP_Settings::OPT_TOKENS ], 'Only the connection made here stays, byte for byte.' );
		self::assertSame( $options, self::options_row(), 'The settings changed (role, pair, write access).' );
		self::assertSame( 3, AB_MCP_Auth::verify_token( $live ), 'The connection made here applies.' );
		self::assertTrue( self::permission( $live ) );
		self::assertRefused( $hand, 'by hand, after the click' );
		self::assertRefused( $oauth, 'by OAuth, after the click' );
		self::assertRefused( $unmarked, 'without a mark, after the click' );
		$page = self::page();
		self::assertStringNotContainsString( self::SATZ_8, $page, 'Sentence 8 stays after the click.' );
		self::assertSame( array(), self::left_out_form( $page ), '«Remove them» stays after the click.' );
		self::assertSame( array( hash( 'sha256', $live ) ), self::listed( $page ) );
		self::assertSame( self::REMOVED, self::notice_text( 'left_out_removed' ) );
	}

	/**
	 * (b) A click from a page loaded before the AI was connected again on
	 * the live site removes what does not apply at the click, not the new
	 * connection; the same old page clicked once more removes nothing.
	 */
	public function testRemoveThemBAnOldPageRemovesNoConnectionMadeSince(): void {
		list( $hand ) = self::pushed_with_connections_of_the_copy( false );
		$old = self::left_out_form( self::page() );
		$new = self::connect( 'Connected again after the page was loaded' );
		self::assertSame( 3, AB_MCP_Auth::verify_token( $new ) );

		self::assertSame( 'left_out_removed', self::removed( $old ) );
		self::assertSame( array( self::entry( 'Connected again after the page was loaded' ) ), $GLOBALS['ab_test_options'][ AB_MCP_Settings::OPT_TOKENS ] );
		self::assertSame( 3, AB_MCP_Auth::verify_token( $new ), 'The click from the old page removed the new connection.' );
		self::assertRefused( $hand, 'the connection of the copy' );

		// The old page once more, after another connection: nothing goes.
		$newer = self::connect( 'Connected after the click' );
		$row   = self::tokens_row();
		self::assertSame( 'left_out_none', self::removed( $old ) );
		self::assertSame( $row, self::tokens_row() );
		self::assertSame( 3, AB_MCP_Auth::verify_token( $new ) );
		self::assertSame( 3, AB_MCP_Auth::verify_token( $newer ) );
		self::assertSame( self::REMOVED, self::notice_text( 'left_out_none' ), 'Removed already, from another page: sentence 13 says how it stands.' );
	}

	/**
	 * (c) After the click the token of the copy gets the 401 with its way
	 * under the host of the copy too (K2 closed): before and after the role
	 * is confirmed on the live site.
	 */
	public function testRemoveThemCAfterwardsTheTokenOfTheCopyGetsThe401UnderTheHostOfTheCopy(): void {
		list( $hand, $oauth ) = self::pushed_with_connections_of_the_copy( false );
		self::at( self::S );
		self::assertSame( 3, AB_MCP_Auth::verify_token( $hand ), 'Before the click K2 holds.' );
		self::at( self::L );

		self::assertSame( 'left_out_removed', self::removed( self::left_out_form( self::page() ) ) );

		self::at( self::S );
		self::assertRefused( $hand, 'by hand, under the host of the copy' );
		self::assertRefused( $oauth, 'by OAuth, under the host of the copy' );
		self::at( self::L );
		self::assertRefused( $hand, 'under the address of the live site' );
		self::assertSame( 'staging_saved', self::submit( 'production' ) );
		self::at( self::S );
		self::assertRefused( $hand, 'under the host of the copy, after the confirmation' );
		self::assertRefused( $oauth, 'by OAuth, under the host of the copy, after the confirmation' );
	}

	/**
	 * (d) A GET, a wrong or missing nonce and a missing right are refused
	 * with their way and remove nothing; so is a write the database does
	 * not keep. Each refusal meets the rule of AnswerWayTest.
	 */
	public function testRemoveThemDRefusalsNameTheirWayAndRemoveNothing(): void {
		self::pushed_with_connections_of_the_copy( false );
		$form = self::left_out_form( self::page() );
		$row  = self::tokens_row();
		$way  = self::way();

		$refused = static function ( string $which, array $fields, string $method, string $text, int $status ) use ( $row, $way ): void {
			$exit = self::click( $fields, $method );
			self::assertSame( 'die', $exit->kind, $which . ': ' . $exit->detail );
			self::assertSame( $text, $exit->detail, $which );
			self::assertSame( $status, $GLOBALS['ab_test_die_args']['response'] ?? null, $which );
			self::assertMatchesRegularExpression( $way, $exit->detail, $which );
			self::assertSame( $row, self::tokens_row(), $which . ' removed something.' );
		};
		$refused( 'a GET', $form, 'GET', self::REMOVE_WAY, 405 );
		$refused( 'a wrong nonce', array( '_wpnonce' => 'nonce-ab_mcp_token' ) + $form, 'POST', self::STALE, 403 );
		$refused( 'without nonce', array( 'action' => 'ab_mcp_tokens_left_out' ), 'POST', self::STALE, 403 );
		$GLOBALS['ab_test_can'] = static fn( string $cap ): bool => 'manage_options' !== $cap;
		$refused( 'without manage_options', $form, 'POST', self::REMOVE_CAP, 403 );
		$GLOBALS['ab_test_can'] = static fn(): bool => true;

		// The database keeps the old list: the notice says so, with its way.
		add_filter( 'pre_update_option_' . AB_MCP_Settings::OPT_TOKENS, static fn( $value, $old ) => $old, 10, 2 );
		self::assertSame( 'left_out_kept', self::removed( $form ) );
		self::assertSame( $row, self::tokens_row() );
		self::assertStringContainsString( self::SATZ_8, self::connections_card( self::page() ) );
		$kept = self::notice_text( 'left_out_kept' );
		self::assertSame( self::UNSAVED, $kept );
		self::assertMatchesRegularExpression( $way, $kept );
		self::assertMatchesRegularExpression( $way, self::notice_text( 'left_out_busy' ) );
	}

	/* ------------------------------------------------------------------ R9 */

	/** @return array<string,array{0:bool,1:bool}> */
	public static function writeAccess(): array {
		return array(
			'switched on at the copy, addresses as pushed' => array( false, false ),
			'switched on at the copy, addresses replaced'  => array( true, false ),
			'from a build before, without a mark'          => array( false, true ),
		);
	}

	#[DataProvider( 'writeAccess' )]
	public function testR9WriteAccessOfTheCopyReadsOffAfterThePushUntilSwitchedOnHere( bool $replace, bool $unmarked ): void {
		self::copy_at_s();
		self::assertSame( 'mode_full', self::switch_on() );
		if ( $unmarked ) {
			unset( $GLOBALS['ab_test_options'][ AB_MCP_Settings::OPT_OPTIONS ][ AB_MCP_Site_Mode::KEY_CONFIRMATION ][ AB_MCP_Settings::MARK ] );
		}
		self::assertTrue( AB_MCP_Site_Mode::is_full(), 'At S write access is on.' );

		self::push( $replace );
		$row = self::confirmation_row();

		self::assertSame( AB_MCP_Site_Mode::READ, AB_MCP_Site_Mode::get(), 'Write access of the copy applies on the live site.' );
		self::assertFalse( AB_MCP_Site_Mode::is_full() );
		$page   = self::page();
		$status = self::mode_status( $page );
		self::assertStringStartsWith( self::SATZ_9, $status, 'The card «AI Connection» does not say why write access is off.' );
		self::assertStringNotContainsString( self::OFF, $status, 'Sentence 11 in place of the line of the switch.' );
		self::assertSame( 'false', self::xpath( $page )->query( '//button[contains(@class,"ab-power")]' )->item( 0 )->getAttribute( 'aria-checked' ) );
		self::assertSame( $row, self::confirmation_row(), 'The confirmation of the copy changed before the box was ticked.' );
		self::assertSame( AB_MCP_Site_Mode::FULL, $GLOBALS['ab_test_options'][ AB_MCP_Settings::OPT_OPTIONS ][ AB_MCP_Site_Mode::KEY ], 'The stored state of the copy changed.' );

		// The box on the live site switches it on, with the mark of L.
		self::assertSame( 'mode_full', self::switch_on() );
		self::assertSame( AB_MCP_Site_Mode::FULL, AB_MCP_Site_Mode::get() );
		self::assertSame( self::mark( self::L ), AB_MCP_Site_Mode::confirmation()[ AB_MCP_Settings::MARK ] ?? null );
		$status = self::mode_status( self::page() );
		self::assertStringStartsWith( self::ON_LIVE, $status );
		self::assertStringNotContainsString( self::SATZ_9, $status );
	}

	/* ------------------------------------------------------------- point 5 */

	public function testPoint5ConfirmingTheRoleTakesBackNoMoreOnlyOfTheConnectionsThatApply(): void {
		self::copy_at_s();
		$never = array(
			AB_MCP_Staging_Gate::FIELD_NEVER => array(
				'at'      => 1700000000,
				'setting' => AB_MCP_Staging_Gate::ASK,
				'role'    => 'staging',
			),
		);
		$copy = self::connect( 'Made on the copy' );
		AB_MCP_Settings::update_token_fields( hash( 'sha256', $copy ), $never );
		self::push( false );
		$live = self::connect( 'Made on live' );
		AB_MCP_Settings::update_token_fields( hash( 'sha256', $live ), $never );
		$carried = self::entry( 'Made on the copy' );

		self::assertSame( 'staging_saved', self::submit( 'production' ) );

		self::assertArrayNotHasKey( AB_MCP_Staging_Gate::FIELD_NEVER, self::entry( 'Made on live' ), '«No more» of a connection made here stays.' );
		self::assertSame( $carried, self::entry( 'Made on the copy' ), 'The entry of a connection that came along changed.' );
	}

	/* ------------------------------------------------ sentences 18 and 19 */

	#[DataProvider( 'replacing' )]
	public function testSentences18And19SayTheLimitsOnlyInThePushState( bool $replace ): void {
		self::wp_home( true );
		self::copy_at_s();
		self::connect( 'Made on the copy' );
		self::assertFalse( AB_MCP_Settings::push_state() );
		$page = self::page();
		self::assertStringNotContainsString( self::SATZ_18, $page, 'On the copy: no sentence 18.' );
		self::assertStringNotContainsString( self::SATZ_12, $page, 'On the copy: no sentence 12.' );
		self::assertStringNotContainsString( self::SATZ_19_K1, $page, 'On the copy: no sentence 19 (K1).' );
		self::assertStringNotContainsString( self::SATZ_19_K2, $page, 'On the copy: no sentence 19 (K2).' );
		self::assertStringNotContainsString( self::SATZ_18, self::role_section(), 'On the copy: no sentence 18 at the role.' );

		self::push( $replace );
		self::assertTrue( AB_MCP_Settings::push_state() );
		$role = self::role_section();
		self::assertStringContainsString( 'Your staging copy was put on this site.', $role, 'The question of the role (sentence 1).' );
		self::assertSame( self::SATZ_18, self::text( self::xpath( $role )->query( '//p[@class="ab-note ab-staging-older"]' )->item( 0 ) ), 'At the question of the role, sentence 18.' );
		$card = self::connections_card( self::page() );
		self::assertStringContainsString( self::SATZ_12, $card, 'In «Your connections», sentence 12.' );
		self::assertStringNotContainsString( self::SATZ_18, $card );
		self::assertStringContainsString( self::SATZ_19_K2, $card, 'Where WP_HOME is set and a connection of the copy lies, sentence 19 (K2).' );
		self::assertStringContainsString( self::SATZ_19_K1, $card, 'Where WP_HOME is set, before the confirmation, sentence 19 (K1).' );
		self::wp_home( false );
		$card = self::connections_card( self::page() );
		self::assertStringContainsString( self::SATZ_12, $card );
		self::assertStringNotContainsString( self::SATZ_19_K1, $card, 'Without WP_HOME no sentence 19 (K1).' );
		self::assertStringNotContainsString( self::SATZ_19_K2, $card, 'Without WP_HOME no sentence 19 (K2).' );

		// The role confirmed on the live site: no question, and a request
		// under the address of the copy writes no new value any more, so no
		// part K1 of sentence 19; sentence 18 while the push state holds;
		// the part K2 while a connection of the copy lies (K2 holds after
		// the confirmation too).
		self::wp_home( true );
		self::assertSame( 'staging_saved', self::submit( 'production' ) );
		self::assertTrue( AB_MCP_Settings::push_state() );
		self::assertStringNotContainsString( self::SATZ_18, self::role_section(), 'No question of the role, no sentence 18 there.' );
		$page = self::page();
		$card = self::connections_card( $page );
		self::assertStringContainsString( self::SATZ_12, $card, 'Sentence 12 stays while the push state holds.' );
		self::assertStringNotContainsString( self::SATZ_19_K1, $card, 'Sentence 19 (K1) goes with the confirmation.' );
		self::assertStringContainsString( self::SATZ_19_K2, $card, 'Sentence 19 (K2) stays while a connection of the copy lies.' );

		// «Remove them»: the part K2 goes with the connections of the copy.
		self::assertSame( 'left_out_removed', self::removed( self::left_out_form( $page ) ) );
		$card = self::connections_card( self::page() );
		self::assertStringContainsString( self::SATZ_12, $card );
		self::assertStringNotContainsString( self::SATZ_19_K2, $card, 'Sentence 19 (K2) stays after the connections of the copy were removed.' );
	}

	public function testSentences18And19NameTheirWay(): void {
		$way = self::way();
		self::assertMatchesRegularExpression( $way, self::SATZ_18 );
		self::assertMatchesRegularExpression( $way, self::SATZ_19_K1 );
		self::assertMatchesRegularExpression( $way, self::SATZ_12 );
		// Sentence 14 names its way by the button.
		self::assertStringContainsString( 'Click “' . self::REMOVE . '”', self::SATZ_19_K2 );
	}

	/** The rule of AnswerWayTest: a refusal names its way. */
	private static function way(): string {
		return ( new \ReflectionClassConstant( AnswerWayTest::class, 'WAY' ) )->getValue();
	}

	/* ------------------------------------------------------------------ G6 */

	/** @return array<string,array{0:string}> */
	public static function noPushState(): array {
		return array(
			'a site of 4.10.1, nothing marked' => array( '4.10.1' ),
			'a real copy at S'                 => array( 'copy' ),
			'a live site with a pair'          => array( 'live' ),
			'a clone of L at S'                => array( 'clone' ),
		);
	}

	#[DataProvider( 'noPushState' )]
	public function testG6WithoutThePushStateConnectionsAndWriteAccessAreAsBefore( string $case ): void {
		self::wp_home( true );
		// Connections and write access made on the live site.
		self::at( self::L );
		$one = self::connect( 'One' );
		$two = self::connect( 'Two, without a mark', true );
		self::assertSame( 'mode_full', self::switch_on() );
		if ( '4.10.1' === $case ) {
			unset( $GLOBALS['ab_test_options'][ AB_MCP_Settings::OPT_OPTIONS ][ AB_MCP_Site_Mode::KEY_CONFIRMATION ][ AB_MCP_Settings::MARK ] );
		} elseif ( 'copy' === $case ) {
			// The host copied L to S; the copy reports and is the staging site.
			self::at( self::S );
			self::copy_at_s();
		} elseif ( 'live' === $case ) {
			self::assertIsArray( AB_MCP_Staging::save( 'production', self::S, 'staging', 3, AB_MCP_Staging::SOURCE_FORM ) );
		} else {
			self::assertIsArray( AB_MCP_Staging::save( 'production', self::S, 'staging', 3, AB_MCP_Staging::SOURCE_FORM ) );
			self::at( self::S );
		}
		self::assertFalse( AB_MCP_Settings::push_state(), 'No push state.' );

		self::assertSame( 3, AB_MCP_Auth::verify_token( $one ) );
		self::assertSame( 3, AB_MCP_Auth::verify_token( $two ) );
		self::assertTrue( self::permission( $one ) );
		self::assertSame( 2, self::connections_used() );
		self::assertSame( AB_MCP_Site_Mode::FULL, AB_MCP_Site_Mode::get() );
		$page = self::page();
		self::assertSame( array( hash( 'sha256', $one ), hash( 'sha256', $two ) ), self::listed( $page ) );
		self::assertStringNotContainsString( self::SATZ_8, $page );
		self::assertStringNotContainsString( self::SATZ_9, $page );
		self::assertStringNotContainsString( self::SATZ_18, $page );
		self::assertStringNotContainsString( self::SATZ_12, $page );
		self::assertStringNotContainsString( self::SATZ_19_K1, $page );
		self::assertStringNotContainsString( self::SATZ_19_K2, $page );
		self::assertSame( array(), self::left_out_form( $page ), 'No «Remove them» without the push state.' );
		self::assertStringNotContainsString( self::SATZ_18, self::role_section() );
	}
}
