<?php
/**
 * Role and pair bound to the address (part 1 of «Rolle, Vorschau-Sperre und
 * Verbindungen nach Hoster-Push»): a host pushes the staging copy to the
 * live site, and the database of the copy, with its role and its pair,
 * runs at the address of the live site.
 *
 * What must hold:
 *
 * - R1: after the push of a paired copy the live site does not hold itself
 *   for the copy: unconfirmed, counted as the production site, no pair, not
 *   outside «Staging first», unconfirmed in the site contract, the route
 *   and wp_staging_status with the reason push and the sentence for the
 *   assistant, the key of the copy answers nothing, no way of a pair, and
 *   «Staging» says what happened, above an empty address.
 * - R2: the role is confirmed on the live site as on any unconfirmed site:
 *   by the form (the pair and the key of the copy go, the mark of this
 *   address and the push are kept), by the hub with its pair, «Not
 *   confirmed» saves; DELETE changes nothing, the anchor and a preparation
 *   included; «Make a staging copy» goes the way of an unconfirmed site.
 * - R3: a copy that was never paired reads as unconfirmed there too, with
 *   the sentence without a push; the mark is the same byte for byte after
 *   the addresses were replaced.
 * - R7: only the option home decides, never a filter on home_url(); an
 *   empty home names no site and nothing writes a mark; WP_HOME that names
 *   another site than the stored home is said on «Staging».
 * - G1, G2, G4, G5: a real copy stays a copy (scheme, case, slash, port of
 *   the scheme), a live site with a pair stays one; the report of a copy
 *   writes the mark of the copy; two marks are equal exactly where
 *   same_site() says «the same site»; a record of a build before this
 *   branch (no mark) reads as not confirmed here, without a push.
 *
 * R1 and R3 run without and with the addresses replaced (S by L in every
 * stored value, as a replace that knows serialized values does).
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
use AB_MCP_Staging_Gate as Gate;
use AB_MCP_Sync_Anchor;
use AB_MCP_Sync_Copy;
use AB_MCP_Sync_Key;
use AB_MCP_Tool_Registry;
use AB_MCP_Tools_Staging;
use AbTestExit;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;
use WP_REST_Request;
use WP_REST_Response;

require_once __DIR__ . '/../includes/class-page-cache.php';
require_once __DIR__ . '/../includes/class-preview-protection.php';
require_once __DIR__ . '/../includes/class-staging-gate.php';
require_once __DIR__ . '/../includes/tools/class-tools-staging.php';
require_once __DIR__ . '/sync-run-stubs.php';
require_once __DIR__ . '/sync-stubs.php';

/**
 * In its own processes: the classes of the copy and of the order load only
 * here, and a test may define a constant that stands in for WP_HOME.
 */
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
#[\PHPUnit\Framework\Attributes\PreserveGlobalState( false )]
final class StagingPushTest extends TestCase {

	/** The staging copy and the live site. */
	const S = 'https://staging.example.test';
	const L = 'https://example.test';

	// Sentences 1 and 2 as Thomas accepted them on 20.12.2026; 9 (SATZ_11)
	// since 24.12.2026 with what the person can do; 7 is the assistant's and
	// stays.
	const SATZ_1  = 'Your staging copy was put on this site. Is this your live site? Confirm it below.';
	const SATZ_2  = 'This site has a new address. Is it your live site or a staging copy? Choose below.';
	const SATZ_7  = 'The role and pair stored here were not confirmed at this address, for example because the host pushed the staging site to live. Until the role is confirmed at this address, this site counts as the production site. An administrator can confirm it under AlphaBridge → Staging.';
	const SATZ_11 = 'This site is set up with two different addresses: it uses %1$s, the database has %2$s. If %1$s is right, you need to do nothing. If it is wrong: open the file manager of your hosting. First make a copy of the file wp-config.php. Then open it and put the right address in the line with WP_HOME.';
	const HOST_11 = 'Technical detail: WP_HOME in wp-config.php differs from the Site Address in the database.';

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
		( new ReflectionProperty( AB_MCP_Auth::class, 'current_scope' ) )->setValue( null, 'full' );
		self::at( self::S );
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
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

	/**
	 * The host pushes the copy to the live site: the same options, the
	 * option home and home_url() on L; with $replace, S replaced by L in
	 * every stored value, nested ones and keys included, as written plain,
	 * as an address and JSON-escaped.
	 */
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

	/** The mark of an address, as the order says: sha256 of «ab-mcp-site|» and the form of same_site(). */
	private static function mark( string $address ): string {
		return hash( 'sha256', 'ab-mcp-site|' . preg_replace( '#^https?://#', '', AB_MCP_Staging::normalize_url( $address ) ) );
	}

	/** The record of role and pair as it is in the option. */
	private static function raw(): array {
		$opts = $GLOBALS['ab_test_options'][ AB_MCP_Settings::OPT_OPTIONS ] ?? array();
		return is_array( $opts ) && isset( $opts[ AB_MCP_Staging::KEY ] ) && is_array( $opts[ AB_MCP_Staging::KEY ] ) ? $opts[ AB_MCP_Staging::KEY ] : array();
	}

	/** At S: the report of a copy made it the staging site of L (role and pair from the copy), with its key. */
	private static function copy_at_s(): void {
		$saved = AB_MCP_Staging::locked( static fn() => AB_MCP_Staging::save_locked( 'staging', self::L, 'production', 3, AB_MCP_Staging::SOURCE_COPY ) );
		self::assertIsArray( $saved );
		self::assertIsArray( AB_MCP_Sync_Key::renew() );
		self::assertSame( 'staging', AB_MCP_Staging::role(), 'At S the copy is the staging site.' );
		self::assertNotNull( AB_MCP_Sync_Key::answer(), 'At S its key answers.' );
	}

	/** The tools of the group «Staging», which the way of a pair names. */
	private static function registry(): AB_MCP_Tool_Registry {
		$r = new AB_MCP_Tool_Registry();
		AB_MCP_Tools_Staging::register( $r );
		return $r;
	}

	/** The form «Role of this site» on the page «Staging». */
	private static function card(): string {
		$m = new ReflectionMethod( AB_MCP_Admin::class, 'staging_record_html' );
		return (string) $m->invoke( new AB_MCP_Admin() );
	}

	/** Send the form «Role of this site»; returns where it redirected to. */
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

	/** A request to the route of the staging pair, with a token of user 3 (manage_options, write access on). */
	private static function route( string $method, array $body = array() ) {
		AB_MCP_Settings::set( AB_MCP_Site_Mode::KEY, AB_MCP_Site_Mode::FULL );
		$token                     = AB_MCP_Settings::add_token( 3, 'Hub', 'full', 0 );
		$GLOBALS['ab_test_routes'] = array();
		( new AB_MCP_REST_Controller( new AB_MCP_Tool_Registry() ) )->register_routes();
		$request = new WP_REST_Request();
		$request->set_method( $method );
		$request->set_route( '/alphabridge/v1/staging-pair' );
		$request->set_header( 'Authorization', 'Bearer ' . $token );
		if ( array() !== $body ) {
			$request->set_json_params( $body );
		}
		$GLOBALS['ab_test_current_user'] = 0;
		$response                        = ab_test_rest_dispatch( $request );
		$GLOBALS['ab_test_current_user'] = 3;
		return $response;
	}

	/** The role the site contract reports. */
	private static function contract_role(): string {
		$meta = new ReflectionMethod( AB_MCP_REST_Controller::class, 'site_meta' );
		return $meta->invoke( new AB_MCP_REST_Controller( new AB_MCP_Tool_Registry() ) )['staging_role'];
	}

	/** @return array<string,array{0:bool}> */
	public static function replacing(): array {
		return array(
			'addresses as pushed'   => array( false ),
			'addresses replaced'    => array( true ),
		);
	}

	/* -------------------------------------------------------------- R1 */

	#[DataProvider( 'replacing' )]
	public function testR1ThePushOfAPairedCopyLeavesTheLiveSiteNoCopy( bool $replace ): void {
		self::copy_at_s();
		self::assertNotSame( '', AB_MCP_Staging::paired_way( self::registry() ), 'At S the way of a pair is named.' );
		self::push( $replace );

		self::assertSame( 'unconfirmed', AB_MCP_Staging::role(), 'Live does not hold itself for the copy.' );
		self::assertSame( 'production', AB_MCP_Staging::treated_as() );
		self::assertNull( AB_MCP_Staging::record()['pair'], 'No pair.' );
		self::assertFalse( Gate::site_exempt( Gate::ASK ), '«Staging first» asks.' );
		self::assertFalse( Gate::site_exempt( Gate::REQUIRE ) );
		self::assertSame( 'unconfirmed', self::contract_role() );

		$inherited = array(
			'role'   => 'staging',
			'reason' => 'push',
			'note'   => self::SATZ_7,
		);
		$status    = AB_MCP_Tools_Staging::staging_status( array() );
		self::assertSame( 'unconfirmed', $status['role']['value'] );
		self::assertSame( $inherited, $status['role']['inherited'] ?? null, 'wp_staging_status: the reason push and the sentence for the assistant.' );
		self::assertNull( $status['pair'] );
		$read = AB_MCP_Staging::rest_read( null )->get_data();
		self::assertSame( array( 'unconfirmed', $inherited, null ), array( $read['role']['value'], $read['role']['inherited'] ?? null, $read['pair'] ), 'GET of the route the same.' );

		self::assertNull( AB_MCP_Sync_Key::answer(), 'The key of the copy answers nothing for live.' );
		self::assertSame( '', AB_MCP_Staging::paired_way( self::registry() ), 'No way of a pair.' );
		$card = self::card();
		self::assertStringContainsString( self::SATZ_1, $card );
		self::assertStringNotContainsString( self::SATZ_2, $card );
		self::assertStringContainsString( 'name="partner_url" class="regular-text" value=""', $card, 'The address of the other site is empty.' );
		self::assertStringContainsString( 'value="unconfirmed" checked=\'checked\'>', $card );
	}

	/* -------------------------------------------------------------- R2 */

	public function testR2TheFormConfirmsTheLiveSiteAndTheCopyLeavesNothingBehind(): void {
		self::copy_at_s();
		self::push( false );

		self::assertStringContainsString( 'ab_notice=staging_saved', self::submit( 'production' ) );
		$record = AB_MCP_Staging::record();
		self::assertSame( array( 'production', 'form' ), array( $record['role']['value'], $record['role']['source'] ) );
		self::assertNull( $record['pair'] );
		$raw = self::raw();
		self::assertArrayNotHasKey( 'pair', $raw, 'No pair stored, not even the one of the copy.' );
		self::assertNull( AB_MCP_Sync_Key::current(), 'No key of the copy.' );
		self::assertSame( self::mark( self::L ), $raw['site'] ?? null, 'The mark of this address.' );
		self::assertSame( self::mark( self::L ), $raw['pushed'] ?? null, 'The push is kept.' );
		self::assertArrayNotHasKey( 'inherited', AB_MCP_Staging::summary()['role'] );
		self::assertStringNotContainsString( self::SATZ_1, self::card() );
	}

	public function testR2TheHubConfirmsTheLiveSiteWithItsPair(): void {
		self::copy_at_s();
		self::push( false );
		// Write access switched on here: that of the copy does not apply on
		// the live site (R9 of branch 2).
		AB_MCP_Site_Mode::switch_to_full( 3 );

		$response = self::route(
			'POST',
			array(
				'partner_url'  => self::S,
				'role'         => 'production',
				'partner_role' => 'staging',
				'source'       => 'hub',
			)
		);
		self::assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$record = AB_MCP_Staging::record();
		self::assertSame( array( 'production', 'hub' ), array( $record['role']['value'], $record['role']['source'] ) );
		self::assertSame( array( self::S, 'staging', 'hub' ), array( $record['pair']['partner_url'], $record['pair']['partner_role'], $record['pair']['source'] ) );
		self::assertNull( AB_MCP_Sync_Key::current(), 'No key of the copy.' );
		self::assertSame( self::mark( self::L ), self::raw()['site'] ?? null );
		self::assertSame( self::mark( self::L ), self::raw()['pushed'] ?? null );
	}

	public function testR2DeleteChangesNothingTheAnchorAndAPreparationIncluded(): void {
		self::copy_at_s();
		// What the database of the copy may carry from the live site it was
		// made from: an anchor, and a preparation of a copy of L.
		update_option( AB_MCP_Sync_Anchor::OPTION, array( 'next' => null, 'active' => array( 'key_id' => str_repeat( 'a', 64 ) ) ) );
		$origin = bin2hex( self::L );
		update_option( AB_MCP_Sync_Copy::OPTION_SECRET, array( 'secret' => str_repeat( 'b', 64 ), 'origin' => $origin, 'user_id' => 3, 'at' => time(), 'until' => time() + 3600 ) );
		update_option( AB_MCP_Sync_Copy::OPTION_MARK, array( 'origin' => $origin, 'until' => time() + 3600 ) );
		self::push( false );
		// Write access switched on here: that of the copy does not apply on
		// the live site (R9 of branch 2).
		AB_MCP_Site_Mode::switch_to_full( 3 );
		$names  = array( AB_MCP_Settings::OPT_OPTIONS, AB_MCP_Sync_Anchor::OPTION, AB_MCP_Sync_Anchor::OPTION_RETIRED, AB_MCP_Sync_Copy::OPTION_SECRET, AB_MCP_Sync_Copy::OPTION_MARK, AB_MCP_Sync_Key::OPTION_SECRET, AB_MCP_Sync_Key::OPTION_SOURCE, AB_MCP_Sync_Key::OPTION_MAC );
		$before = array();
		foreach ( $names as $name ) {
			$before[ $name ] = get_option( $name );
		}
		unset( $before[ AB_MCP_Settings::OPT_OPTIONS ][ AB_MCP_Site_Mode::KEY ] );

		$response = self::route( 'DELETE' );
		self::assertInstanceOf( WP_REST_Response::class, $response );
		self::assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$data = $response->get_data();
		self::assertSame( array( false, false, 'unconfirmed', null ), array( $data['role_changed'], $data['pair_changed'], $data['role']['value'], $data['pair'] ) );
		self::assertSame( 'push', $data['role']['inherited']['reason'] ?? null );
		$after = array();
		foreach ( $names as $name ) {
			$after[ $name ] = get_option( $name );
		}
		unset( $after[ AB_MCP_Settings::OPT_OPTIONS ][ AB_MCP_Site_Mode::KEY ] );
		self::assertSame( $before, $after, 'DELETE changes nothing: record, anchor, preparation and key as they were.' );
	}

	public function testR2MakeAStagingCopyGoesTheWayOfAnUnconfirmedSite(): void {
		self::copy_at_s();
		self::push( false );

		$prepared = AB_MCP_Sync_Copy::prepare( 3 );
		self::assertIsArray( $prepared, $prepared instanceof \WP_Error ? $prepared->get_error_code() : '' );
		self::assertSame( 'production', AB_MCP_Staging::role(), 'Confirmed as the production site on the way.' );
		self::assertSame( self::mark( self::L ), self::raw()['site'] ?? null );
	}

	public function testR2NotConfirmedOverTheInheritedRecordSaves(): void {
		self::copy_at_s();
		self::push( false );

		self::assertStringContainsString( 'ab_notice=staging_saved', self::submit( 'unconfirmed' ) );
		$raw = self::raw();
		self::assertArrayNotHasKey( 'role', $raw, 'No role.' );
		self::assertArrayNotHasKey( 'pair', $raw, 'No pair.' );
		self::assertNull( AB_MCP_Sync_Key::current(), 'No key.' );
		self::assertSame( self::mark( self::L ), $raw['site'] ?? null, 'Saved here.' );
		self::assertSame( 'unconfirmed', AB_MCP_Staging::role() );
		self::assertArrayNotHasKey( 'inherited', AB_MCP_Staging::summary()['role'] );
	}

	/* -------------------------------------------------------------- R3 */

	#[DataProvider( 'replacing' )]
	public function testR3ThePushOfACopyThatWasNeverPaired( bool $replace ): void {
		self::assertIsArray( AB_MCP_Staging::save( 'staging', '', null, 3, AB_MCP_Staging::SOURCE_FORM ) );
		$mark = self::raw()['site'] ?? null;
		self::assertSame( self::mark( self::S ), $mark );
		self::push( $replace );

		self::assertSame( 'unconfirmed', AB_MCP_Staging::role() );
		self::assertSame( 'address', AB_MCP_Staging::summary()['role']['inherited']['reason'] ?? null );
		self::assertSame( $mark, self::raw()['site'] ?? null, 'The mark byte for byte as before.' );
		$card = self::card();
		self::assertStringContainsString( self::SATZ_2, $card );
		self::assertStringNotContainsString( self::SATZ_1, $card );
		self::assertNull( AB_MCP_Sync_Key::answer() );
	}

	/* -------------------------------------------------------------- R7 */

	public function testR7AFilterOnHomeUrlDoesNotDecide(): void {
		self::assertIsArray( AB_MCP_Staging::save( 'staging', self::L, null, 3, AB_MCP_Staging::SOURCE_FORM ) );
		// The option home is L, home_url() still gives S (a filter pushed along).
		$GLOBALS['ab_test_options']['home'] = self::L;
		self::assertSame( self::S, home_url() );
		self::assertSame( 'unconfirmed', AB_MCP_Staging::role() );
		self::assertNull( AB_MCP_Staging::record()['pair'] );
		self::assertStringContainsString( self::SATZ_1, self::card() );
	}

	/** @return array<string,array{0:string}> */
	public static function languageAddresses(): array {
		return array(
			'a path per language'   => array( self::S . '/en' ),
			'a domain per language' => array( 'https://staging.example.de' ),
		);
	}

	#[DataProvider( 'languageAddresses' )]
	public function testR7ALanguagePluginLeavesTheCopyACopy( string $home_url ): void {
		self::assertIsArray( AB_MCP_Staging::save( 'staging', self::L, null, 3, AB_MCP_Staging::SOURCE_FORM ) );
		$GLOBALS['ab_test_home'] = $home_url;
		self::assertSame( 'staging', AB_MCP_Staging::role() );
		self::assertSame( self::L, AB_MCP_Staging::record()['pair']['partner_url'] );
		self::assertArrayNotHasKey( 'inherited', AB_MCP_Staging::summary()['role'] );
	}

	/** @return array<string,array{0:mixed}> */
	public static function noHome(): array {
		return array(
			'empty'     => array( '' ),
			'a number'  => array( 5 ),
			'an array'  => array( array( self::S ) ),
			'no scheme' => array( 'staging.example.test' ),
		);
	}

	/** @param mixed $home */
	#[DataProvider( 'noHome' )]
	public function testR7AHomeThatNamesNoSiteWritesNoMarkAndNothingNamesIt( $home ): void {
		self::assertIsArray( AB_MCP_Staging::save( 'staging', self::L, null, 3, AB_MCP_Staging::SOURCE_FORM ) );
		$GLOBALS['ab_test_options']['home'] = $home;
		self::assertSame( 'unconfirmed', AB_MCP_Staging::role(), 'Nothing names this site.' );

		self::assertIsArray( AB_MCP_Staging::save( 'production', '', null, 3, AB_MCP_Staging::SOURCE_FORM ) );
		self::assertArrayNotHasKey( 'site', self::raw(), 'No mark written.' );
		self::assertSame( 'unconfirmed', AB_MCP_Staging::role() );
		self::assertSame( '', AB_MCP_Settings::site_mark( $home ) );
	}

	/** Make the address wp-config.php sets a constant of this test (the seam: WP_HOME cannot be defined here and taken back). */
	private static function wp_home( ?string $value ): void {
		$name = 'AB_TEST_PUSH_WP_HOME';
		if ( null !== $value ) {
			\define( $name, $value );
		}
		( new ReflectionProperty( AB_MCP_Admin::class, 'home_constant' ) )->setValue( null, null === $value ? 'AB_TEST_PUSH_NO_WP_HOME' : $name );
	}

	public function testR7WpHomeThatNamesAnotherSiteIsSaid(): void {
		self::at( self::L );
		self::wp_home( self::S );
		self::assertStringContainsString( sprintf( self::SATZ_11, self::S, self::L ) . '<br><small class="ab-staging-wp-home__host">' . self::HOST_11 . '</small>', self::card() );
	}

	public function testR7WpHomeThatNamesThisSiteIsNotSaid(): void {
		self::at( self::L );
		self::wp_home( 'http://EXAMPLE.test/' );
		self::assertStringNotContainsString( 'WP_HOME', self::card() );
	}

	public function testR7WithoutWpHomeNothingIsSaid(): void {
		self::at( self::L );
		self::wp_home( null );
		self::assertStringNotContainsString( 'WP_HOME', self::card() );
		( new ReflectionProperty( AB_MCP_Admin::class, 'home_constant' ) )->setValue( null, 'WP_HOME' );
		self::assertFalse( \defined( 'WP_HOME' ) );
		self::assertStringNotContainsString( 'WP_HOME', self::card() );
	}

	/* -------------------------------------------------------------- G1 */

	/** @return array<string,array{0:string}> */
	public static function forms(): array {
		return array(
			'http'                 => array( 'http://staging.example.test' ),
			'a host in capitals'   => array( 'https://STAGING.Example.TEST' ),
			'a slash at the end'   => array( 'https://staging.example.test/' ),
			'the port of https'    => array( 'https://staging.example.test:443' ),
			'as stored'            => array( self::S ),
		);
	}

	#[DataProvider( 'forms' )]
	public function testG1ARealCopyStaysACopy( string $home ): void {
		self::copy_at_s();
		self::at( $home );
		self::assertSame( 'staging', AB_MCP_Staging::role() );
		self::assertSame( self::L, AB_MCP_Staging::record()['pair']['partner_url'] );
		self::assertNotNull( AB_MCP_Sync_Key::answer(), 'Its key answers.' );
		self::assertArrayNotHasKey( 'inherited', AB_MCP_Staging::summary()['role'] );
		self::assertFalse( AB_MCP_Settings::push_state() );
		self::assertStringNotContainsString( self::SATZ_2, self::card() );
	}

	#[DataProvider( 'forms' )]
	public function testG1ALiveSiteWithAPairStaysOne( string $home ): void {
		self::at( self::L );
		self::assertIsArray( AB_MCP_Staging::save( 'production', self::S, null, 3, AB_MCP_Staging::SOURCE_FORM ) );
		self::at( str_replace( 'staging.example.test', 'example.test', str_replace( 'STAGING.Example.TEST', 'Example.TEST', $home ) ) );
		self::assertSame( 'production', AB_MCP_Staging::role() );
		self::assertSame( self::S, AB_MCP_Staging::record()['pair']['partner_url'] );
		self::assertFalse( AB_MCP_Settings::push_state() );
	}

	/* -------------------------------------------------------------- G2 */

	public function testG2TheReportOfACopyWritesTheMarkOfTheCopy(): void {
		// The live site, confirmed there; its database becomes the copy at S.
		self::at( self::L );
		self::assertIsArray( AB_MCP_Staging::save( 'production', '', null, 3, AB_MCP_Staging::SOURCE_FORM ) );
		self::at( self::S );
		self::assertSame( 'unconfirmed', AB_MCP_Staging::role(), 'At S the role of the live site is not confirmed.' );
		self::assertSame( 'address', AB_MCP_Staging::summary()['role']['inherited']['reason'] ?? null );

		self::assertIsArray( AB_MCP_Staging::locked( static fn() => AB_MCP_Staging::save_locked( 'staging', self::L, 'production', 3, AB_MCP_Staging::SOURCE_COPY ) ) );
		self::assertSame( 'staging', AB_MCP_Staging::role() );
		self::assertSame( self::L, AB_MCP_Staging::record()['pair']['partner_url'] );
		self::assertSame( self::mark( self::S ), self::raw()['site'] ?? null );
		self::assertArrayNotHasKey( 'pushed', self::raw() );
	}

	/* -------------------------------------------------------------- G4 */

	/** @return array<int,array{0:string,1:string}> */
	private static function address_pairs(): array {
		$list  = array(
			'https://example.test',
			'http://example.test',
			'https://Example.TEST/',
			'https://example.test:443',
			'http://example.test:80/',
			'https://example.test:80',
			'http://example.test:443',
			'https://example.test:8443',
			'https://www.example.test',
			'https://example.test/sub',
			'https://example.test/sub/',
			'https://example.test/Sub',
			'https://example.test//',
			' https://example.test ',
			'https://example.test?x=1',
			'https://example.test#top',
			'https://user@example.test',
			'ftp://example.test',
			'example.test',
			'https://',
			'',
			'https://exa mple.test',
			'https://xn--bcher-kva.example',
			'https://[::1]',
		);
		$pairs = array();
		foreach ( $list as $a ) {
			foreach ( $list as $b ) {
				$pairs[] = array( $a, $b );
			}
		}
		return $pairs;
	}

	public function testG4TwoMarksAreEqualExactlyWhereSameSiteSaysTheSameSite(): void {
		foreach ( self::address_pairs() as $pair ) {
			list( $a, $b ) = $pair;
			$mark          = AB_MCP_Settings::site_mark( $a );
			self::assertSame( AB_MCP_Staging::same_site( $a, $b ), '' !== $mark && $mark === AB_MCP_Settings::site_mark( $b ), var_export( $pair, true ) );
			self::assertSame( '' === AB_MCP_Staging::normalize_url( $a ), '' === $mark, 'No form, no mark: ' . var_export( $a, true ) );
		}
		self::assertSame( self::mark( self::L ), AB_MCP_Settings::site_mark( self::L ) );
		self::assertMatchesRegularExpression( '/^[0-9a-f]{64}\z/', AB_MCP_Settings::site_mark( self::L ) );
	}

	/* -------------------------------------------------------------- G5 */

	/** @return array<string,array{0:string,1:string,2:string}> */
	public static function unmarked(): array {
		return array(
			'a live site with a pair'           => array( self::L, 'production', self::S ),
			'a copy with a pair'                => array( self::S, 'staging', self::L ),
			'a staging site that was never paired' => array( self::S, 'staging', '' ),
		);
	}

	#[DataProvider( 'unmarked' )]
	public function testG5ARecordWithoutAMarkReadsAsNotConfirmedHereWithoutAPush( string $here, string $role, string $partner ): void {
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

		self::assertSame( 'unconfirmed', AB_MCP_Staging::role() );
		self::assertNull( AB_MCP_Staging::record()['pair'] );
		self::assertSame( 'address', AB_MCP_Staging::summary()['role']['inherited']['reason'] ?? null );
		self::assertFalse( AB_MCP_Settings::push_state(), 'No push.' );
		self::assertStringContainsString( self::SATZ_2, self::card() );

		// Confirmed anew, the pair is a new one.
		$saved = AB_MCP_Staging::save( $role, $partner, null, 3, AB_MCP_Staging::SOURCE_FORM );
		self::assertIsArray( $saved );
		self::assertSame( array( true, '' !== $partner ), array( $saved['role_changed'], $saved['pair_changed'] ) );
		self::assertSame( $role, AB_MCP_Staging::role() );
		self::assertArrayNotHasKey( 'pushed', self::raw() );
	}
}
