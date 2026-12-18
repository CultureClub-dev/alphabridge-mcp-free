<?php
/**
 * The key of a staging source and the anchor of a production site (Z8,
 * decision 4 of the plan of 01.11.2026; AB_MCP_Sync_Key,
 * AB_MCP_Sync_Anchor, AB_MCP_Sync_Fetcher, the route
 * alphabridge/v1/staging-key and the part «Key» of the card «Staging»).
 *
 * What must hold:
 *
 * - A person who confirms the role staging site gives the site a new
 *   source id and Ed25519 key in two options of their own without
 *   autoload; every new confirmation a new one; a site with any other role
 *   keeps none; a save that keeps the role keeps the key; a staging site
 *   without a key gets one only from a person (make()), which never
 *   replaces one. A key counts only where both options agree.
 * - The route gives the public part to anyone (no-store) and 404 on a site
 *   without a key; the pairing code is the same public part, read back only
 *   in its one spelling.
 * - The production site prepares the key from the route of the stored
 *   staging address, over https only, through AB_MCP_Outbound::get(),
 *   following no redirect, or from a pairing code; the key must name the
 *   stored address exactly. A prepared key is not active; only a person's
 *   confirmation in wp-admin with the fingerprint shown makes it active,
 *   also for a replacement. Another pair or role takes the anchor away;
 *   a connection over the route does neither (3a): an anchored pair, its
 *   key and the role of a staging site stay, also where the pair does not
 *   read past the cache.
 * - The pair print changes with a new confirmation of the role, another
 *   pair and a new anchor.
 * - The private key is never in an answer, a code, the page, another
 *   option or the log, and the option tools cannot reach it.
 * - The forms of the key and the anchor work behind their nonce and
 *   manage_options and land on «Staging» at the part «Key».
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Admin;
use AB_MCP_Option_Guard;
use AB_MCP_REST_Controller;
use AB_MCP_Staging;
use AB_MCP_Sync_Anchor;
use AB_MCP_Sync_Fetcher;
use AB_MCP_Sync_Key;
use AB_MCP_Sync_Manifest;
use AB_MCP_Tool_Registry;
use AbTestExit;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use WP_REST_Request;

require_once __DIR__ . '/../includes/sync/class-sync-manifest.php';
require_once __DIR__ . '/SyncTrustSites.php';

final class SyncTrustTest extends TestCase {

	use SyncTrustSites;

	/** A public address of the staging site's host (ab_mcp_outbound_addresses). */
	private const IP = '93.184.216.34';

	protected function setUp(): void {
		ab_test_reset();
		$GLOBALS['ab_test_can']         = static fn(): bool => true;
		$GLOBALS['ab_test_http']        = array();
		$GLOBALS['ab_test_http_answer'] = null;
		add_filter( 'ab_mcp_outbound_addresses', static fn( $found, string $host ) => array( 'staging.example.com' => array( self::IP ), 'other.example.com' => array( self::IP ) )[ $host ] ?? array(), 10, 2 );
	}

	protected function tearDown(): void {
		$_POST    = array();
		$_REQUEST = array();
		unset( $GLOBALS['ab_test_home'], $_SERVER['REQUEST_METHOD'] );
	}

	/** The stored public part of the key of the site running now. */
	private static function source(): ?array {
		$raw = get_option( AB_MCP_Sync_Key::OPTION_SOURCE, null );
		return is_array( $raw ) ? $raw : null;
	}

	/** The key options of the staging site copied into the site running now, past save(). */
	private function leftover_key(): void {
		$here = $this->here;
		$this->on( 'staging' );
		$source = get_option( AB_MCP_Sync_Key::OPTION_SOURCE );
		$secret = get_option( AB_MCP_Sync_Key::OPTION_SECRET );
		$this->on( $here );
		update_option( AB_MCP_Sync_Key::OPTION_SOURCE, $source );
		update_option( AB_MCP_Sync_Key::OPTION_SECRET, $secret );
		self::assertNotNull( AB_MCP_Sync_Key::current(), 'The key is there.' );
	}

	/** Answer the next GETs with this (url => response). */
	private static function answers( array $answers ): void {
		$GLOBALS['ab_test_http_answer'] = static fn( string $url ) => $answers[ $url ] ?? ab_test_http_response( 404, 'no such address' );
	}

	/** The answer of the staging site's route, as JSON. */
	private function route_body(): string {
		$this->on( 'staging' );
		return (string) wp_json_encode( AB_MCP_Sync_Key::answer() );
	}

	/** The address the production site fetches the key from. */
	private static function key_url( string $partner = 'https://staging.example.com' ): string {
		return $partner . '/?rest_route=/alphabridge/v1/staging-key';
	}

	/* ------------------------------------------------- the key of staging */

	public function testConfirmingTheRoleStagingMakesASourceIdAndAKeyInOptionsOfTheirOwn(): void {
		$this->paired();
		$this->on( 'staging' );
		$key = AB_MCP_Sync_Key::current();
		self::assertIsArray( $key );
		self::assertMatchesRegularExpression( '/^[0-9a-f]{32}$/', $key['source_id'] );
		$public = sodium_base642bin( $key['public_key'], SODIUM_BASE64_VARIANT_ORIGINAL );
		self::assertSame( 32, strlen( $public ) );
		self::assertSame( substr( hash( 'sha256', $public ), 0, 32 ), $key['key_id'], 'The key id names the key.' );
		self::assertMatchesRegularExpression( '/^([0-9A-F]{4} ){7}[0-9A-F]{4}$/', $key['fingerprint'] );

		$secret = get_option( AB_MCP_Sync_Key::OPTION_SECRET );
		self::assertSame( $key['key_id'], $secret['key_id'] );
		self::assertSame( $public, sodium_crypto_sign_publickey_from_secretkey( sodium_base642bin( $secret['secret_key'], SODIUM_BASE64_VARIANT_ORIGINAL ) ), 'The private key of that very public key.' );
		self::assertFalse( $GLOBALS['ab_test_autoload'][ AB_MCP_Sync_Key::OPTION_SECRET ], 'The private key is not loaded on every request.' );
		self::assertFalse( $GLOBALS['ab_test_autoload'][ AB_MCP_Sync_Key::OPTION_SOURCE ] );
		self::assertStringNotContainsString( $key['public_key'], serialize( get_option( 'ab_mcp_options' ) ), 'Nothing of the key in the record of the site.' );

		$this->on( 'live' );
		self::assertNull( AB_MCP_Sync_Key::current(), 'The production site has none.' );
		self::assertFalse( get_option( AB_MCP_Sync_Key::OPTION_SECRET ) );
	}

	public function testEachConfirmationOfTheRoleStagingMakesANewKeyAndAnyOtherRoleNone(): void {
		ab_test_add_user( 3 );
		$this->on( 'staging' );
		AB_MCP_Staging::save( 'staging', 'https://www.example.com', 'production', 3, 'hub' );
		$first = AB_MCP_Sync_Key::current();
		self::assertIsArray( $first, 'The hub confirms the role for a person too.' );

		AB_MCP_Staging::save( 'staging', 'https://www.example.com', 'production', 3, 'hub' );
		self::assertSame( $first, AB_MCP_Sync_Key::current(), 'The hub writing what is there confirms nothing new.' );

		AB_MCP_Staging::save( 'staging', 'https://www.example.com', null, 3, 'form' );
		$second = AB_MCP_Sync_Key::current();
		self::assertNotSame( $first['source_id'], $second['source_id'], 'The form confirms the role the hub wrote: a new confirmation, a new source.' );
		self::assertNotSame( $first['key_id'], $second['key_id'] );

		AB_MCP_Staging::save( 'staging', 'https://other.example.com', null, 3, 'form' );
		self::assertSame( $second, AB_MCP_Sync_Key::current(), 'Another pair keeps the role and the key.' );

		AB_MCP_Staging::save( 'production', 'https://other.example.com', null, 3, 'form' );
		self::assertNull( AB_MCP_Sync_Key::current(), 'A production site keeps no key.' );
		self::assertFalse( get_option( AB_MCP_Sync_Key::OPTION_SECRET ), 'Not even the private key.' );
		self::assertFalse( get_option( AB_MCP_Sync_Key::OPTION_SOURCE ) );

		AB_MCP_Staging::save( 'staging', '', null, 3, 'form' );
		$third = AB_MCP_Sync_Key::current();
		self::assertIsArray( $third, 'Confirmed as staging site again: a new key, also without a pair.' );
		self::assertNotSame( $second['source_id'], $third['source_id'] );

		AB_MCP_Staging::save( 'unconfirmed', '', null, 3, 'form' );
		self::assertNull( AB_MCP_Sync_Key::current(), 'The role taken back: no key.' );
		self::assertFalse( get_option( AB_MCP_Sync_Key::OPTION_SECRET ) );
	}

	public function testAStagingSiteWithoutAKeyGetsOneOnlyFromAPersonAndNeverASecond(): void {
		$this->paired();
		$this->on( 'staging' );
		delete_option( AB_MCP_Sync_Key::OPTION_SECRET );
		delete_option( AB_MCP_Sync_Key::OPTION_SOURCE );
		AB_MCP_Staging::save( 'staging', 'https://www.example.com', null, 3, 'form' );
		self::assertNull( AB_MCP_Sync_Key::current(), 'A save that keeps the role makes no key.' );

		$made = AB_MCP_Sync_Key::make();
		self::assertTrue( $made['made'] );
		self::assertSame( $made['key'], AB_MCP_Sync_Key::current() );
		$again = AB_MCP_Sync_Key::make();
		self::assertFalse( $again['made'] );
		self::assertSame( $made['key'], $again['key'], 'A key that is there stays.' );

		$this->on( 'live' );
		self::assertSame( 'ab_mcp_sync_key_role', AB_MCP_Sync_Key::make()->get_error_code() );
		self::assertFalse( get_option( AB_MCP_Sync_Key::OPTION_SOURCE ), 'The production site made none.' );
		// A key left on a production site (written past save(), as a copy
		// of the database could bring it) makes it no staging site.
		$this->leftover_key();
		self::assertSame( 'ab_mcp_sync_key_role', AB_MCP_Sync_Key::make()->get_error_code() );
	}

	/** @return array<string,array{0:callable}> */
	public static function brokenKeys(): array {
		return array(
			'the private key of another key id' => array(
				static function () {
					$s           = get_option( AB_MCP_Sync_Key::OPTION_SECRET );
					$s['key_id'] = str_repeat( '0', 32 );
					update_option( AB_MCP_Sync_Key::OPTION_SECRET, $s );
				},
			),
			'the private key of another key'    => array(
				static function () {
					$s               = get_option( AB_MCP_Sync_Key::OPTION_SECRET );
					$s['secret_key'] = sodium_bin2base64( sodium_crypto_sign_secretkey( sodium_crypto_sign_keypair() ), SODIUM_BASE64_VARIANT_ORIGINAL );
					update_option( AB_MCP_Sync_Key::OPTION_SECRET, $s );
				},
			),
			'a private key without its key'     => array(
				static function () {
					$s = get_option( AB_MCP_Sync_Key::OPTION_SECRET );
					unset( $s['secret_key'] );
					update_option( AB_MCP_Sync_Key::OPTION_SECRET, $s );
				},
			),
			'a private key with a key id as a list' => array(
				static function () {
					$s           = get_option( AB_MCP_Sync_Key::OPTION_SECRET );
					$s['key_id'] = array( $s['key_id'] );
					update_option( AB_MCP_Sync_Key::OPTION_SECRET, $s );
				},
			),
			'a source id as a list'             => array(
				static function () {
					$p              = get_option( AB_MCP_Sync_Key::OPTION_SOURCE );
					$p['source_id'] = array( $p['source_id'] );
					update_option( AB_MCP_Sync_Key::OPTION_SOURCE, $p );
				},
			),
			'a key id as a list'                => array(
				static function () {
					$p           = get_option( AB_MCP_Sync_Key::OPTION_SOURCE );
					$p['key_id'] = array( $p['key_id'] );
					update_option( AB_MCP_Sync_Key::OPTION_SOURCE, $p );
				},
			),
			'a private key whose second half is not its public key' => array(
				static function () {
					$s               = get_option( AB_MCP_Sync_Key::OPTION_SECRET );
					$s['secret_key'] = base64_encode( substr( base64_decode( $s['secret_key'] ), 0, 32 ) . str_repeat( "\x01", 32 ) );
					update_option( AB_MCP_Sync_Key::OPTION_SECRET, $s );
				},
			),
			'a public key as a list'            => array(
				static function () {
					$p               = get_option( AB_MCP_Sync_Key::OPTION_SOURCE );
					$p['public_key'] = array( $p['public_key'] );
					update_option( AB_MCP_Sync_Key::OPTION_SOURCE, $p );
				},
			),
			'no public key'                     => array(
				static function () {
					$p = get_option( AB_MCP_Sync_Key::OPTION_SOURCE );
					unset( $p['public_key'] );
					update_option( AB_MCP_Sync_Key::OPTION_SOURCE, $p );
				},
			),
			'no private key'                    => array(
				static function () {
					delete_option( AB_MCP_Sync_Key::OPTION_SECRET );
				},
			),
			'a key id that is not the key\'s'   => array(
				static function () {
					$p           = get_option( AB_MCP_Sync_Key::OPTION_SOURCE );
					$p['key_id'] = str_repeat( 'f', 32 );
					update_option( AB_MCP_Sync_Key::OPTION_SOURCE, $p );
				},
			),
			'a public key in another spelling'  => array(
				static function () {
					$p               = get_option( AB_MCP_Sync_Key::OPTION_SOURCE );
					$p['public_key'] = rtrim( $p['public_key'], '=' );
					update_option( AB_MCP_Sync_Key::OPTION_SOURCE, $p );
				},
			),
			'a public key with bits for nothing' => array(
				static function () {
					$p               = get_option( AB_MCP_Sync_Key::OPTION_SOURCE );
					$p['public_key'] = self::loose( $p['public_key'] );
					update_option( AB_MCP_Sync_Key::OPTION_SOURCE, $p );
				},
			),
			'a source id in capitals'           => array(
				static function () {
					$p              = get_option( AB_MCP_Sync_Key::OPTION_SOURCE );
					$p['source_id'] = strtoupper( $p['source_id'] );
					update_option( AB_MCP_Sync_Key::OPTION_SOURCE, $p );
				},
			),
			'another format'                    => array(
				static function () {
					$p           = get_option( AB_MCP_Sync_Key::OPTION_SOURCE );
					$p['format'] = 'ab-sync-key/2';
					update_option( AB_MCP_Sync_Key::OPTION_SOURCE, $p );
				},
			),
		);
	}

	#[DataProvider( 'brokenKeys' )]
	public function testAKeyCountsOnlyWhereBothOptionsAgree( callable $break ): void {
		$this->paired();
		$this->on( 'staging' );
		$key = AB_MCP_Sync_Key::current();
		self::assertIsString( AB_MCP_Sync_Key::sign( 'x', $key['key_id'] ), 'Signs before.' );
		$break();
		self::assertNull( AB_MCP_Sync_Key::current() );
		self::assertNull( AB_MCP_Sync_Key::answer(), 'Shown to nobody.' );
		self::assertNull( AB_MCP_Sync_Key::pairing_code() );
		self::assertInstanceOf( \WP_Error::class, AB_MCP_Sync_Key::sign( 'x', $key['key_id'] ), 'Signs nothing.' );
	}

	public function testSigningNamesTheKeyItSignsWith(): void {
		$this->paired();
		$this->on( 'staging' );
		$key       = AB_MCP_Sync_Key::current();
		$signature = AB_MCP_Sync_Key::sign( 'bytes', $key['key_id'] );
		self::assertTrue( sodium_crypto_sign_verify_detached( $signature, 'bytes', sodium_base642bin( $key['public_key'], SODIUM_BASE64_VARIANT_ORIGINAL ) ) );
		self::assertSame( 'ab_mcp_sync_key_changed', AB_MCP_Sync_Key::sign( 'bytes', str_repeat( 'a', 32 ) )->get_error_code(), 'Bytes that name another key are not signed.' );
		$this->on( 'live' );
		self::assertSame( 'ab_mcp_sync_key_role', AB_MCP_Sync_Key::sign( 'bytes', $key['key_id'] )->get_error_code() );
	}

	/* --------------------------------------------------------- the route */

	private function route_request(): \WP_REST_Response {
		$GLOBALS['ab_test_routes'] = array();
		( new AB_MCP_REST_Controller( new AB_MCP_Tool_Registry() ) )->register_routes();
		$request = new WP_REST_Request();
		$request->set_method( 'GET' );
		$request->set_route( '/alphabridge/v1/staging-key' );
		$GLOBALS['ab_test_current_user'] = 0;
		return ab_test_rest_dispatch( $request );
	}

	public function testTheRouteGivesThePublicPartToAnyoneAndNothingElse(): void {
		$GLOBALS['ab_test_routes'] = array();
		( new AB_MCP_REST_Controller( new AB_MCP_Tool_Registry() ) )->register_routes();
		$routes = array_values( array_filter( $GLOBALS['ab_test_routes'], static fn( array $r ): bool => '/staging-key' === $r['route'] ) );
		self::assertCount( 1, $routes );
		self::assertSame( 'alphabridge/v1', $routes[0]['namespace'] );
		self::assertSame( array( 'GET' ), array_column( $routes[0]['args'], 'methods' ), 'Read only.' );
		self::assertSame( '__return_true', $routes[0]['args'][0]['permission_callback'], 'No token: the production site has none for the staging site.' );

		$this->paired();
		$this->on( 'staging' );
		$key      = AB_MCP_Sync_Key::current();
		$response = $this->route_request();
		self::assertSame( 200, $response->get_status() );
		self::assertSame( 'no-store', $response->get_headers()['Cache-Control'] ?? null );
		self::assertSame(
			array(
				'format'      => 'ab-sync-key/1',
				'site'        => 'https://staging.example.com',
				'source_id'   => $key['source_id'],
				'key_id'      => $key['key_id'],
				'public_key'  => $key['public_key'],
				'fingerprint' => $key['fingerprint'],
			),
			$response->get_data()
		);

		delete_option( AB_MCP_Sync_Key::OPTION_SECRET );
		$response = $this->route_request();
		self::assertSame( 404, $response->get_status(), 'A staging site without a usable key gives none.' );
		self::assertSame( 'ab_mcp_staging_key_none', $response->get_data()['code'] );
		AB_MCP_Sync_Key::make();

		$this->on( 'live' );
		$response = $this->route_request();
		self::assertSame( 404, $response->get_status(), 'A production site gives none.' );
		self::assertSame( 'ab_mcp_staging_key_none', $response->get_data()['code'] );
		$this->leftover_key();
		self::assertNull( AB_MCP_Sync_Key::answer(), 'Not even with a key left over: only a confirmed staging site gives it.' );
		self::assertSame( 404, $this->route_request()->get_status() );

		$this->on( 'staging' );
		AB_MCP_Sync_Key::make();
		self::assertNotNull( AB_MCP_Sync_Key::answer() );
		$GLOBALS['ab_test_home'] = 'not an address';
		self::assertNull( AB_MCP_Sync_Key::answer(), 'Without an own address the key names no site.' );
		self::assertNull( AB_MCP_Sync_Key::pairing_code() );
	}

	/* -------------------------------------------------- the pairing code */

	public function testThePairingCodeReadsBackAsTheKeyOfTheStagingSite(): void {
		$this->paired();
		$this->on( 'staging' );
		$key  = AB_MCP_Sync_Key::current();
		$code = AB_MCP_Sync_Key::pairing_code();
		self::assertMatchesRegularExpression( '/^[A-Za-z0-9+\/]+=*$/', $code, 'One word to copy, in base64.' );
		self::assertSame(
			array(
				'site'        => 'https://staging.example.com',
				'source_id'   => $key['source_id'],
				'key_id'      => $key['key_id'],
				'public_key'  => $key['public_key'],
				'fingerprint' => $key['fingerprint'],
				'live'        => 'https://www.example.com',
			),
			AB_MCP_Sync_Key::read_code( "\n " . $code . " \n" ),
			'White space around it, as a copy brings it, is left out; the address of the live site the staging site stored comes with it (K5).'
		);
	}

	/** @return array<string,array{0:callable}> */
	public static function badCodes(): array {
		$json = static fn( array $d ): string => base64_encode( (string) json_encode( $d, JSON_UNESCAPED_SLASHES ) );
		$data = static fn( string $code ): array => json_decode( base64_decode( $code ), true );
		return array(
			'empty'                        => array( static fn( string $c ): string => '' ),
			'no JSON inside'               => array( static fn( string $c ): string => base64_encode( 'not json' ) ),
			'too long, valid but for that' => array( static fn( string $c ): string => $json( array_merge( $data( $c ), array( 'site' => 'https://staging.example.com/' . str_repeat( 'a', 1600 ) ) ) ) ),
			'without its padding'          => array( static fn( string $c ): string => rtrim( self::padded( $data( $c ) ), '=' ) ),
			'bits that encode nothing'     => array( static fn( string $c ): string => self::loose( self::padded( $data( $c ) ) ) ),
			'a character out of base64'    => array( static fn( string $c ): string => substr( $c, 0, 10 ) . '-' . substr( $c, 11 ) ),
			'a space inside'               => array( static fn( string $c ): string => substr( $c, 0, 10 ) . ' ' . substr( $c, 10 ) ),
			'a line break inside'          => array( static fn( string $c ): string => substr( $c, 0, 10 ) . "\n" . substr( $c, 10 ) ),
			'one character changed'        => array( static fn( string $c ): string => substr( $c, 0, 40 ) . ( 'A' === $c[40] ? 'B' : 'A' ) . substr( $c, 41 ) ),
			'other order of the fields'    => array( static fn( string $c ): string => $json( array_reverse( $data( $c ), true ) ) ),
			'a field more'                 => array( static fn( string $c ): string => $json( $data( $c ) + array( 'note' => 'x' ) ) ),
			'a field less'                 => array(
				static function ( string $c ) use ( $data, $json ): string {
					$d = $data( $c );
					unset( $d['source_id'] );
					return $json( $d );
				},
			),
			'escaped slashes'              => array( static fn( string $c ): string => base64_encode( (string) json_encode( $data( $c ) ) ) ),
			'another format'               => array( static fn( string $c ): string => $json( array_merge( $data( $c ), array( 'format' => 'ab-sync-key/2' ) ) ) ),
			'an address not as stored'     => array( static fn( string $c ): string => $json( array_merge( $data( $c ), array( 'site' => 'https://staging.example.com/' ) ) ) ),
			'no address'                   => array( static fn( string $c ): string => $json( array_merge( $data( $c ), array( 'site' => '' ) ) ) ),
			'a key id not of the key'      => array( static fn( string $c ): string => $json( array_merge( $data( $c ), array( 'key_id' => str_repeat( 'e', 32 ) ) ) ) ),
			'a live address not as stored' => array( static fn( string $c ): string => $json( array_merge( $data( $c ), array( 'live' => 'https://www.example.com/' ) ) ) ),
		);
	}

	/**
	 * The code of these fields with an address of a length that makes its
	 * base64 end in padding: one spelling that has bits encoding nothing.
	 */
	private static function padded( array $d ): string {
		$d['site'] = 'https://staging.example.com';
		for ( $path = ''; 0 === strlen( (string) json_encode( $d, JSON_UNESCAPED_SLASHES ) ) % 3; $path .= 'a' ) {
			$d['site'] = 'https://staging.example.com/' . $path . 'a';
		}
		$code = base64_encode( (string) json_encode( $d, JSON_UNESCAPED_SLASHES ) );
		self::assertStringEndsWith( '=', $code );
		self::assertIsArray( AB_MCP_Sync_Key::read_code( $code ), 'The padded code itself reads.' );
		return $code;
	}

	/** The same bytes with the last bit before the padding set, which base64_decode() drops. */
	private static function loose( string $code ): string {
		$alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/';
		$last     = strlen( rtrim( $code, '=' ) ) - 1;
		$loose    = substr( $code, 0, $last ) . $alphabet[ strpos( $alphabet, $code[ $last ] ) + 1 ] . substr( $code, $last + 1 );
		self::assertSame( base64_decode( $code ), base64_decode( $loose, true ), 'Another spelling of the same bytes.' );
		return $loose;
	}

	public function testAPairingCodeIsText(): void {
		self::assertSame( 'ab_mcp_sync_key_code', AB_MCP_Sync_Key::read_code( array( 'code' ) )->get_error_code() );
		self::assertSame( 'ab_mcp_sync_key_code', AB_MCP_Sync_Key::read_code( null )->get_error_code() );
	}

	#[DataProvider( 'badCodes' )]
	public function testAPairingCodeReadsOnlyInItsOneSpelling( callable $change ): void {
		$this->paired();
		$code = $change( $this->code() );
		$read = AB_MCP_Sync_Key::read_code( $code );
		self::assertInstanceOf( \WP_Error::class, $read );
		self::assertSame( 'ab_mcp_sync_key_code', $read->get_error_code() );
	}

	/* ------------------------------------- the code in one step (K5, E-9) */

	/** The code of these fields, as pairing_code() writes it. */
	private static function code_of( array $fields ): string {
		return base64_encode( (string) wp_json_encode( $fields, JSON_UNESCAPED_SLASHES ) );
	}

	/** The fields of a code. */
	private static function fields_of( string $code ): array {
		return (array) json_decode( (string) base64_decode( $code ), true );
	}

	public function testThePairingCodeNamesTheLiveSiteWhereTheStagingSiteHasAPairAndAnOldCodeStillReads(): void {
		$this->paired();
		$code = $this->code();
		self::assertSame( array( 'format', 'site', 'source_id', 'key_id', 'public_key', 'live' ), array_keys( self::fields_of( $code ) ), 'live at the end.' );
		self::assertSame( 'https://www.example.com', self::fields_of( $code )['live'] );
		self::assertSame( array( 'format', 'site', 'source_id', 'key_id', 'public_key', 'fingerprint' ), array_keys( (array) AB_MCP_Sync_Key::answer() ), 'The route answers as before, without live.' );

		$old = self::fields_of( $code );
		unset( $old['live'] );
		$read = AB_MCP_Sync_Key::read_code( self::code_of( $old ) );
		self::assertIsArray( $read, 'A code without live, as before K5, still reads.' );
		self::assertArrayNotHasKey( 'live', $read );
		self::assertSame( 'https://staging.example.com', $read['site'] );

		self::assertIsArray( AB_MCP_Staging::save( 'staging', '', null, 3, 'form' ) );
		self::assertNotNull( AB_MCP_Sync_Key::current(), 'The key stays with the role.' );
		self::assertArrayNotHasKey( 'live', self::fields_of( (string) AB_MCP_Sync_Key::pairing_code() ), 'Without a pair the code names no live site.' );
	}

	public function testACodeIsCheckedBeforeAnythingIsWrittenAndEveryRefusalNamesItsWay(): void {
		$way = ( new \ReflectionClassConstant( AnswerWayTest::class, 'WAY' ) )->getValue();
		$this->paired();
		$code    = $this->code();
		$fields  = self::fields_of( $code );
		$refused = function ( string $entered, string $error, array $named = array() ) use ( $way ): void {
			$before = $GLOBALS['ab_test_options'];
			$result = AB_MCP_Sync_Anchor::check_code( $entered );
			self::assertInstanceOf( \WP_Error::class, $result, $error );
			self::assertSame( $error, $result->get_error_code() );
			self::assertMatchesRegularExpression( $way, $result->get_error_message(), $error . ': a sentence with its way.' );
			foreach ( $named as $text ) {
				self::assertStringContainsString( $text, $result->get_error_message(), $error );
			}
			self::assertSame( $before, $GLOBALS['ab_test_options'], $error . ': nothing written.' );
		};

		$this->on( 'live' );
		$before = $GLOBALS['ab_test_options'];
		$key    = AB_MCP_Sync_Anchor::check_code( "\n" . $code . ' ' );
		self::assertIsArray( $key, 'The code of the staging site, on the live site it names: its key.' );
		self::assertSame( 'https://staging.example.com', $key['site'] );
		self::assertSame( $before, $GLOBALS['ab_test_options'], 'Checking writes nothing.' );

		$refused( substr( $code, 0, 40 ), 'ab_mcp_sync_key_code' );
		$refused( self::code_of( array_merge( $fields, array( 'live' => 'https://shop.example.org' ) ) ), 'ab_mcp_sync_anchor_code_live', array( 'https://shop.example.org', 'https://www.example.com' ) );
		$refused( self::code_of( array_merge( $fields, array( 'site' => 'https://[2001:db8::1]' ) ) ), 'ab_mcp_staging_invalid' );
		self::assertTrue( AB_MCP_Sync_Anchor::retire( $key['key_id'] ) );
		$refused( $code, 'ab_mcp_sync_anchor_retired' );

		$this->on( 'staging' );
		$refused( $code, 'ab_mcp_sync_anchor_code_own' );
		$other = self::code_of( array_merge( $fields, array( 'site' => 'https://other.example.com' ) ) );
		$refused( $other, 'ab_mcp_sync_anchor_code_staging', array( 'https://www.example.com' ) );
		self::assertIsArray( AB_MCP_Staging::save( 'staging', '', null, 3, 'form' ) );
		$refused( $other, 'ab_mcp_sync_anchor_code_staging' );
		self::assertSame( 'staging', AB_MCP_Staging::role(), 'The role of a staging site is never changed.' );

		$this->stores['fresh'] = array();
		$this->on( 'fresh' );
		$before = $GLOBALS['ab_test_options'];
		self::assertSame( $key['key_id'], AB_MCP_Sync_Anchor::check_code( $code )['key_id'] ?? null, 'A live site without role and pair takes it.' );
		self::assertSame( $before, $GLOBALS['ab_test_options'] );
	}

	/** @return array<string,array{0:callable}> */
	public static function badAnswers(): array {
		return array(
			'no JSON'                => array( static fn( array $a ): string => 'not json' ),
			'a field less'           => array(
				static function ( array $a ): string {
					unset( $a['fingerprint'] );
					return (string) json_encode( $a );
				},
			),
			'a field more'           => array( static fn( array $a ): string => (string) json_encode( $a + array( 'note' => 'x' ) ) ),
			'another fingerprint'    => array( static fn( array $a ): string => (string) json_encode( array_merge( $a, array( 'fingerprint' => 'AAAA AAAA AAAA AAAA AAAA AAAA AAAA AAAA' ) ) ) ),
			'a fingerprint not text' => array( static fn( array $a ): string => (string) json_encode( array_merge( $a, array( 'fingerprint' => 1 ) ) ) ),
			'another key id'         => array( static fn( array $a ): string => (string) json_encode( array_merge( $a, array( 'key_id' => str_repeat( 'e', 32 ) ) ) ) ),
			'a key that is no base64, with the key id of nothing' => array(
				static function ( array $a ): string {
					$a['public_key']  = 'not base64';
					$a['key_id']      = substr( hash( 'sha256', '' ), 0, 32 );
					$a['fingerprint'] = AB_MCP_Sync_Key::fingerprint( $a['source_id'], $a['key_id'], $a['public_key'] );
					return (string) json_encode( $a );
				},
			),
			'a key of 31 bytes'      => array(
				static function ( array $a ): string {
					$public          = str_repeat( "\x07", 31 );
					$a['public_key'] = base64_encode( $public );
					$a['key_id']     = substr( hash( 'sha256', $public ), 0, 32 );
					$a['fingerprint'] = AB_MCP_Sync_Key::fingerprint( $a['source_id'], $a['key_id'], $a['public_key'] );
					return (string) json_encode( $a );
				},
			),
		);
	}

	#[DataProvider( 'badAnswers' )]
	public function testTheAnswerOfTheRouteReadsOnlyAsTheRouteWritesIt( callable $change ): void {
		$this->paired();
		$this->on( 'staging' );
		$answer = AB_MCP_Sync_Key::answer();
		self::assertSame( 'https://staging.example.com', AB_MCP_Sync_Key::read_answer( (string) json_encode( $answer ) )['site'], 'As written, it reads; key order does not matter.' );
		self::assertIsArray( AB_MCP_Sync_Key::read_answer( (string) json_encode( array_reverse( $answer, true ) ) ) );
		$read = AB_MCP_Sync_Key::read_answer( $change( $answer ) );
		self::assertInstanceOf( \WP_Error::class, $read );
		self::assertSame( 'ab_mcp_sync_key_answer', $read->get_error_code() );
	}

	/* ------------------------------------------------- prepare the anchor */

	public function testTheProductionSiteFetchesTheKeyOverTheBoundFetcherAndFollowsNoRedirect(): void {
		$this->paired();
		self::answers( array( self::key_url() => ab_test_http_response( 200, $this->route_body() ) ) );
		$this->on( 'live' );
		$prepared = AB_MCP_Sync_Anchor::prepare_from_partner( 3 );
		self::assertIsArray( $prepared, is_object( $prepared ) ? $prepared->get_error_message() : '' );
		self::assertSame( 'route', $prepared['via'] );
		self::assertSame( 'https://staging.example.com', $prepared['partner_url'] );
		self::assertCount( 1, $GLOBALS['ab_test_http'] );
		$call = $GLOBALS['ab_test_http'][0];
		self::assertSame( self::key_url(), $call['url'], 'The address from the stored address of the staging site and the route, nothing else.' );
		self::assertSame( 0, $call['args']['redirection'] );
		self::assertSame( 10, $call['args']['timeout'] );
		self::assertSame( 8192, $call['args']['limit_response_size'] );

		// A redirect is the answer, not followed: the key is not prepared.
		$GLOBALS['ab_test_http'] = array();
		self::answers( array( self::key_url() => ab_test_http_response( 302, '', array( 'Location' => 'https://other.example.com/?rest_route=/alphabridge/v1/staging-key' ) ) ) );
		$refused = AB_MCP_Sync_Anchor::prepare_from_partner( 3 );
		self::assertSame( 'ab_mcp_sync_anchor_no_key', $refused->get_error_code() );
		self::assertCount( 1, $GLOBALS['ab_test_http'], 'One request: the target of the redirect is not asked.' );
	}

	public function testTheFetcherFollowsNoRedirectWhateverTheCallerAsksFor(): void {
		$this->paired();
		$this->on( 'live' );
		self::answers(
			array(
				'https://staging.example.com/a' => ab_test_http_response( 302, '', array( 'Location' => 'https://staging.example.com/b' ) ),
				'https://staging.example.com/b' => ab_test_http_response( 200, 'b' ),
			)
		);
		$response = ( new AB_MCP_Sync_Fetcher() )->get( 'https://staging.example.com/a', array( 'redirection' => 3 ) );
		self::assertSame( 302, wp_remote_retrieve_response_code( $response ) );
		self::assertSame( array( 'https://staging.example.com/a' ), array_column( $GLOBALS['ab_test_http'], 'url' ) );
	}

	public function testAnHttpAddressIsNeverAsked(): void {
		ab_test_add_user( 3 );
		$this->on( 'live' );
		AB_MCP_Staging::save( 'production', 'http://staging.example.com', null, 3, 'form' );
		self::answers( array( 'http://staging.example.com/?rest_route=/alphabridge/v1/staging-key' => ab_test_http_response( 200, '{}' ) ) );
		self::assertSame( 'ab_mcp_sync_anchor_not_https', AB_MCP_Sync_Anchor::prepare_from_partner( 3 )->get_error_code() );
		self::assertSame( 'ab_mcp_sync_not_https', ( new AB_MCP_Sync_Fetcher() )->get( 'http://staging.example.com/', array() )->get_error_code() );
		self::assertSame( 'ab_mcp_sync_not_https', ( new AB_MCP_Sync_Fetcher() )->get( 'HTTPS://staging.example.com/', array() )->get_error_code(), 'As normalize_url() stores it, in lower case.' );
		self::assertSame( array(), $GLOBALS['ab_test_http'], 'Nothing was asked.' );
		self::assertNull( AB_MCP_Sync_Anchor::prepared() );
	}

	public function testAnUnreachedOrWrongAnswerPreparesNothing(): void {
		$this->paired();
		$this->on( 'live' );
		self::answers( array() );
		self::assertSame( 'ab_mcp_sync_anchor_no_key', AB_MCP_Sync_Anchor::prepare_from_partner( 3 )->get_error_code(), '404: no key there.' );
		$GLOBALS['ab_test_http_answer'] = null;
		$unreached                      = AB_MCP_Sync_Anchor::prepare_from_partner( 3 );
		self::assertSame( 'ab_mcp_sync_anchor_unreached', $unreached->get_error_code() );
		self::assertSame( 'http_request_failed', $unreached->get_error_data()['cause'] );
		self::answers( array( self::key_url() => ab_test_http_response( 200, 'not json' ) ) );
		self::assertSame( 'ab_mcp_sync_key_answer', AB_MCP_Sync_Anchor::prepare_from_partner( 3 )->get_error_code() );
		self::assertNull( AB_MCP_Sync_Anchor::prepared() );
	}

	public function testOnlyTheConfirmedProductionSitePairedWithAStagingSitePrepares(): void {
		ab_test_add_user( 3 );
		$this->on( 'live' );
		self::assertSame( 'ab_mcp_sync_anchor_role', AB_MCP_Sync_Anchor::prepare_from_partner( 3 )->get_error_code(), 'No role.' );
		self::assertSame( 'ab_mcp_sync_anchor_role', AB_MCP_Sync_Anchor::prepare_from_code( 'x', 3 )->get_error_code() );
		AB_MCP_Staging::save( 'production', '', null, 3, 'form' );
		self::assertSame( 'ab_mcp_sync_anchor_pair', AB_MCP_Sync_Anchor::prepare_from_partner( 3 )->get_error_code(), 'No pair.' );
		AB_MCP_Staging::save( 'staging', 'https://www.example.org', null, 3, 'form' );
		self::assertSame( 'ab_mcp_sync_anchor_role', AB_MCP_Sync_Anchor::prepare_from_partner( 3 )->get_error_code(), 'A staging site anchors nothing.' );
		self::assertSame( array(), $GLOBALS['ab_test_http'] );
	}

	public function testAKeyForAnotherAddressThanTheStoredOneIsNotPrepared(): void {
		$this->paired();
		$this->on( 'staging' );
		$GLOBALS['ab_test_home'] = 'https://staging.example.com/sub';
		$code                    = AB_MCP_Sync_Key::pairing_code();
		$body                    = (string) wp_json_encode( AB_MCP_Sync_Key::answer() );
		$this->on( 'live' );
		$refused = AB_MCP_Sync_Anchor::prepare_from_code( $code, 3 );
		self::assertSame( 'ab_mcp_sync_anchor_site', $refused->get_error_code(), 'The path differs.' );
		self::answers( array( self::key_url() => ab_test_http_response( 200, $body ) ) );
		self::assertSame( 'ab_mcp_sync_anchor_site', AB_MCP_Sync_Anchor::prepare_from_partner( 3 )->get_error_code(), 'Also fetched.' );
		self::assertNull( AB_MCP_Sync_Anchor::prepared() );
	}

	/* ------------------------------------------------- confirm the anchor */

	public function testAPreparedKeyIsNotActiveUntilAPersonConfirmsTheFingerprintShown(): void {
		$this->paired();
		$code = $this->code();
		$this->on( 'live' );
		$prepared = AB_MCP_Sync_Anchor::prepare_from_code( $code, 3 );
		self::assertSame( 'code', $prepared['via'] );
		self::assertSame( $prepared, AB_MCP_Sync_Anchor::prepared() );
		self::assertNull( AB_MCP_Sync_Anchor::active(), 'Prepared is not active.' );
		self::assertNull( AB_MCP_Sync_Anchor::pair_print() );
		self::assertFalse( $GLOBALS['ab_test_autoload'][ AB_MCP_Sync_Anchor::OPTION ] );

		$wrong = AB_MCP_Sync_Anchor::confirm( 'AAAA AAAA AAAA AAAA AAAA AAAA AAAA AAAA', 4 );
		self::assertSame( 'ab_mcp_sync_anchor_fingerprint', $wrong->get_error_code() );
		self::assertSame( 'ab_mcp_sync_anchor_fingerprint', AB_MCP_Sync_Anchor::confirm( null, 4 )->get_error_code() );
		self::assertNull( AB_MCP_Sync_Anchor::active() );

		$active = AB_MCP_Sync_Anchor::confirm( $prepared['fingerprint'], 4, 1700000000 );
		self::assertSame( $active, AB_MCP_Sync_Anchor::active() );
		self::assertSame( 4, $active['user_id'], 'Who confirmed.' );
		self::assertSame( 1700000000, $active['at'] );
		self::assertSame( 3, $active['prepared_by'] );
		self::assertSame( $prepared['key_id'], $active['key_id'] );
		self::assertNull( AB_MCP_Sync_Anchor::prepared(), 'Nothing is left prepared.' );
		self::assertSame( 'ab_mcp_sync_anchor_nothing', AB_MCP_Sync_Anchor::confirm( 'AAAA AAAA AAAA AAAA AAAA AAAA AAAA AAAA', 4 )->get_error_code(), 'Nothing prepared, and not the active key.' );
	}

	public function testConfirmingTheActiveKeyOnceMoreChangesNothing(): void {
		$this->paired();
		$active = $this->anchored();
		$print  = AB_MCP_Sync_Anchor::pair_print();
		$writes = ab_test_writes( AB_MCP_Sync_Anchor::OPTION );
		self::assertSame( $active, AB_MCP_Sync_Anchor::confirm( $active['fingerprint'], 4, 1800000000 ), 'A second click.' );
		self::assertSame( $writes, ab_test_writes( AB_MCP_Sync_Anchor::OPTION ), 'Nothing written.' );
		self::assertSame( $print, AB_MCP_Sync_Anchor::pair_print(), 'No new print.' );
		// The same key prepared again (fetched once more) and confirmed: the
		// active one stays as it was, nothing is left prepared.
		$code = $this->code();
		$this->on( 'live' );
		self::assertIsArray( AB_MCP_Sync_Anchor::prepare_from_code( $code, 4 ) );
		self::assertSame( $active, AB_MCP_Sync_Anchor::confirm( $active['fingerprint'], 4, 1800000000 ) );
		self::assertSame( $print, AB_MCP_Sync_Anchor::pair_print() );
		self::assertNull( AB_MCP_Sync_Anchor::prepared() );
		self::assertFalse( AB_MCP_Sync_Anchor::retired( $active['key_id'] ), 'No re-confirmation, nothing retired.' );
		// A new key prepared: the fingerprint of the active one (a page from
		// before) confirms nothing and leaves the new key prepared.
		$this->on( 'staging' );
		self::assertIsArray( AB_MCP_Sync_Key::renew() );
		$code = $this->code();
		$this->on( 'live' );
		$new = AB_MCP_Sync_Anchor::prepare_from_code( $code, 4 );
		self::assertSame( 'ab_mcp_sync_anchor_fingerprint', AB_MCP_Sync_Anchor::confirm( $active['fingerprint'], 4 )->get_error_code() );
		self::assertSame( $new, AB_MCP_Sync_Anchor::prepared() );
		self::assertSame( $active, AB_MCP_Sync_Anchor::active() );
	}

	public function testAKeyReplacedOrRevokedHereIsNeverConfirmedAgain(): void {
		$this->paired();
		$old  = $this->anchored();
		$code = $this->code();
		// The staging site renews its key; the production site confirms the new one.
		self::assertIsArray( AB_MCP_Sync_Key::renew() );
		$new = $this->anchored();
		$this->on( 'live' );
		self::assertNotSame( $old['key_id'], $new['key_id'] );
		self::assertTrue( AB_MCP_Sync_Anchor::retired( $old['key_id'] ), 'The replaced key.' );
		self::assertFalse( AB_MCP_Sync_Anchor::retired( $new['key_id'] ) );
		self::assertFalse( $GLOBALS['ab_test_autoload'][ AB_MCP_Sync_Anchor::OPTION_RETIRED ] );
		self::assertSame( array( hash( 'sha256', $old['key_id'] ) ), get_option( AB_MCP_Sync_Anchor::OPTION_RETIRED ), 'As its SHA-256 only.' );
		$refused = AB_MCP_Sync_Anchor::prepare_from_code( $code, 3 );
		self::assertSame( 'ab_mcp_sync_anchor_retired', $refused->get_error_code(), 'The old code is not prepared again.' );
		self::assertSame( $new, AB_MCP_Sync_Anchor::active() );

		// Revoked with the pair: also never again, until the staging site renews it.
		AB_MCP_Staging::remove_pair();
		self::assertTrue( AB_MCP_Sync_Anchor::retired( $new['key_id'] ) );
		AB_MCP_Staging::save( 'production', self::address( 'staging' ), null, 3, 'form' );
		$again = $this->code();
		$this->on( 'live' );
		self::assertSame( 'ab_mcp_sync_anchor_retired', AB_MCP_Sync_Anchor::prepare_from_code( $again, 3 )->get_error_code() );
		self::assertNull( AB_MCP_Sync_Anchor::active() );
		$this->on( 'staging' );
		self::assertIsArray( AB_MCP_Sync_Key::renew() );
		$renewed = $this->anchored();
		self::assertNotSame( $new['key_id'], $renewed['key_id'], 'After the renewal it works.' );

		// A key prepared before it was retired is not confirmed either.
		$this->on( 'staging' );
		$stale = AB_MCP_Sync_Key::pairing_code();
		self::assertIsArray( AB_MCP_Sync_Key::renew() );
		self::assertNotSame( $renewed['key_id'], $this->anchored()['key_id'] );
		$this->on( 'live' );
		self::assertSame( 'ab_mcp_sync_anchor_retired', AB_MCP_Sync_Anchor::prepare_from_code( $stale, 3 )->get_error_code(), 'The code of the key before.' );
	}

	public function testAManifestOfTheKeyBeforeIsRefusedAfterTheRenewal(): void {
		$this->paired();
		$this->anchored();
		$old    = $this->signed( array( 'purpose' => 'objects' ) );
		$expect = array( 'purpose' => 'objects', 'report_hash' => str_repeat( 'c', 64 ) );
		$this->on( 'live' );
		self::assertIsArray( AB_MCP_Sync_Manifest::verify( $old, $expect ), 'Read while its key is the anchor.' );
		$this->on( 'staging' );
		self::assertIsArray( AB_MCP_Sync_Key::renew() );
		$this->anchored();
		$new = $this->signed( array( 'purpose' => 'objects' ) );
		$this->on( 'live' );
		self::assertSame( 'ab_mcp_sync_manifest_key', AB_MCP_Sync_Manifest::verify( $old, $expect )->get_error_code(), 'The key before.' );
		self::assertIsArray( AB_MCP_Sync_Manifest::verify( $new, $expect ) );
	}

	public function testAPreparedKeyRetiredSinceIsNotConfirmed(): void {
		$this->paired();
		$first = $this->anchored();
		$this->on( 'staging' );
		self::assertIsArray( AB_MCP_Sync_Key::renew() );
		$second = $this->anchored();
		$this->on( 'live' );
		// The first key prepared past hold() (as before it was retired).
		$raw             = get_option( AB_MCP_Sync_Anchor::OPTION );
		$raw['prepared'] = array_diff_key( $raw['active'], array( 'prepared_by' => true, 'prepared_at' => true ) );
		foreach ( array( 'source_id', 'key_id', 'public_key', 'fingerprint' ) as $field ) {
			$raw['prepared'][ $field ] = $first[ $field ];
		}
		update_option( AB_MCP_Sync_Anchor::OPTION, $raw, false );
		self::assertSame( $first['key_id'], AB_MCP_Sync_Anchor::prepared()['key_id'] );
		self::assertSame( 'ab_mcp_sync_anchor_retired', AB_MCP_Sync_Anchor::confirm( $first['fingerprint'], 3 )->get_error_code() );
		self::assertSame( $second['key_id'], AB_MCP_Sync_Anchor::active()['key_id'] );
	}

	public function testTheRetiredKeyIdsAreTheLastFiftyAndOnlyAsWritten(): void {
		$this->paired();
		$this->on( 'live' );
		$ids = array();
		for ( $i = 0; $i < 51; $i++ ) {
			$ids[] = hash( 'sha256', 'key' . $i );
		}
		update_option( AB_MCP_Sync_Anchor::OPTION_RETIRED, array_merge( $ids, array( 'nonsense', 7 ) ), false );
		self::assertTrue( AB_MCP_Sync_Anchor::retired( 'key50' ) );
		self::assertTrue( AB_MCP_Sync_Anchor::retired( 'key1' ) );
		self::assertFalse( AB_MCP_Sync_Anchor::retired( 'key0' ), 'Only the last fifty.' );
		self::assertSame( 50, AB_MCP_Sync_Anchor::MAX_RETIRED );
		$active = $this->anchored();
		$this->on( 'live' );
		AB_MCP_Sync_Anchor::forget();
		$stored = get_option( AB_MCP_Sync_Anchor::OPTION_RETIRED );
		self::assertCount( 50, $stored, 'Bounded.' );
		self::assertSame( hash( 'sha256', $active['key_id'] ), end( $stored ), 'The newest last.' );
		self::assertFalse( AB_MCP_Sync_Anchor::retired( 'key1' ), 'The oldest went.' );
	}

	public function testANewKeyIsNotConfirmedWhereTheOldOneCannotBeKeptAsReplaced(): void {
		$this->paired();
		$old = $this->anchored();
		$this->on( 'staging' );
		self::assertIsArray( AB_MCP_Sync_Key::renew() );
		$code = $this->code();
		$this->on( 'live' );
		$prepared = AB_MCP_Sync_Anchor::prepare_from_code( $code, 3 );
		add_filter( 'pre_update_option_' . AB_MCP_Sync_Anchor::OPTION_RETIRED, static fn( $value, $old_value ) => $old_value, 10, 2 );
		$refused = AB_MCP_Sync_Anchor::confirm( $prepared['fingerprint'], 3 );
		self::assertSame( 'ab_mcp_sync_anchor_retire_failed', $refused->get_error_code() );
		self::assertSame( $old['key_id'], AB_MCP_Sync_Anchor::active()['key_id'], 'The old one stays active.' );
	}

	public function testANewKeyStaysPreparedBesideTheActiveOneUntilConfirmed(): void {
		$this->paired();
		$old = $this->anchored();
		$this->on( 'staging' );
		AB_MCP_Staging::save( 'production', 'https://www.example.com', null, 3, 'form' );
		AB_MCP_Staging::save( 'staging', 'https://www.example.com', null, 3, 'form' );
		$code = $this->code();
		$this->on( 'live' );
		$new = AB_MCP_Sync_Anchor::prepare_from_code( $code, 3 );
		self::assertNotSame( $old['key_id'], $new['key_id'] );
		self::assertSame( $old, AB_MCP_Sync_Anchor::active(), 'The active one stays until the new one is confirmed.' );
		AB_MCP_Sync_Anchor::confirm( $new['fingerprint'], 3 );
		self::assertSame( $new['key_id'], AB_MCP_Sync_Anchor::active()['key_id'] );
	}

	/**
	 * K-1 of Beh-3: a next part a copy reported, left waiting (an abort
	 * after (a)), is judged on the pair as stand() reads it, so confirming
	 * or holding makes it the active part.
	 *
	 * @return array{0:array,1:array} The active part before, the next part.
	 */
	private function waiting_next(): array {
		$this->paired();
		$old = $this->anchored();
		$this->on( 'staging' );
		self::assertIsArray( AB_MCP_Sync_Key::renew() );
		$code = $this->code();
		$this->on( 'live' );
		$next            = AB_MCP_Sync_Anchor::prepare_from_code( $code, 3 );
		$raw             = get_option( AB_MCP_Sync_Anchor::OPTION );
		$raw['next']     = $raw['prepared'] + array(
			'prepared_by' => 3,
			'prepared_at' => $raw['prepared']['at'],
		);
		$raw['prepared'] = null;
		update_option( AB_MCP_Sync_Anchor::OPTION, $raw, false );
		return array( $old, $next );
	}

	public function testConfirmingMakesAWaitingNextPartThatHoldsTheActiveOne(): void {
		list( $old, $next ) = $this->waiting_next();
		$active             = AB_MCP_Sync_Anchor::confirm( $next['fingerprint'], 3 );
		self::assertSame( $next['key_id'], is_array( $active ) ? $active['key_id'] : '', 'K-1: next became the active part (red before: it went).' );
		self::assertSame( array( $next['key_id'], null ), array( get_option( AB_MCP_Sync_Anchor::OPTION )['active']['key_id'], get_option( AB_MCP_Sync_Anchor::OPTION )['next'] ?? null ) );
		self::assertTrue( AB_MCP_Sync_Anchor::retired( $old['key_id'] ) );
	}

	public function testHoldingANewKeyMakesAWaitingNextPartThatHoldsTheActiveOne(): void {
		list( $old, $next ) = $this->waiting_next();
		$this->on( 'staging' );
		self::assertIsArray( AB_MCP_Sync_Key::renew() );
		$code = $this->code();
		$this->on( 'live' );
		$prepared = AB_MCP_Sync_Anchor::prepare_from_code( $code, 3 );
		self::assertIsArray( $prepared );
		self::assertSame( $next['key_id'], AB_MCP_Sync_Anchor::active()['key_id'], 'K-1: next became the active part (red before: it went).' );
		self::assertSame( array( $next['key_id'], $prepared['key_id'] ), array( get_option( AB_MCP_Sync_Anchor::OPTION )['active']['key_id'], AB_MCP_Sync_Anchor::prepared()['key_id'] ) );
		self::assertTrue( AB_MCP_Sync_Anchor::retired( $old['key_id'] ) );
	}

	public function testConfirmingNeedsAPreparedKeyOfTheStoredStagingSite(): void {
		$this->paired();
		$code = $this->code();
		$this->on( 'live' );
		self::assertSame( 'ab_mcp_sync_anchor_nothing', AB_MCP_Sync_Anchor::confirm( 'x', 3 )->get_error_code() );
		$prepared = AB_MCP_Sync_Anchor::prepare_from_code( $code, 3 );
		// The pair changed past save(), which would have taken the anchor away.
		$raw                            = get_option( 'ab_mcp_options' );
		$raw['staging']['pair']['partner_url'] = 'https://other.example.com';
		update_option( 'ab_mcp_options', $raw );
		self::assertSame( 'ab_mcp_sync_anchor_stale', AB_MCP_Sync_Anchor::confirm( $prepared['fingerprint'], 3 )->get_error_code() );
		self::assertNull( AB_MCP_Sync_Anchor::prepared(), 'Not for this staging site.' );
		self::assertNull( AB_MCP_Sync_Anchor::active() );
	}

	public function testOnlyTheConfirmedProductionSiteConfirms(): void {
		$this->paired();
		$code = $this->code();
		$this->on( 'live' );
		$prepared = AB_MCP_Sync_Anchor::prepare_from_code( $code, 3 );
		$stored   = get_option( 'ab_mcp_options' );
		$raw      = $stored;
		unset( $raw['staging']['role'] );
		update_option( 'ab_mcp_options', $raw );
		self::assertSame( 'ab_mcp_sync_anchor_role', AB_MCP_Sync_Anchor::confirm( $prepared['fingerprint'], 3 )->get_error_code(), 'The role taken back past save().' );
		update_option( 'ab_mcp_options', $stored );
		self::assertNull( AB_MCP_Sync_Anchor::active() );
		self::assertIsArray( AB_MCP_Sync_Anchor::confirm( $prepared['fingerprint'], 3 ) );
	}

	public function testAnotherPairOrRoleTakesTheAnchorAway(): void {
		$this->paired();
		$this->anchored();
		$this->on( 'live' );
		AB_MCP_Staging::save( 'production', 'https://staging.example.com', null, 3, 'form' );
		self::assertNotNull( AB_MCP_Sync_Anchor::active(), 'A save that keeps role and pair keeps the anchor.' );

		AB_MCP_Staging::save( 'production', 'https://other.example.com', null, 3, 'form' );
		self::assertFalse( get_option( AB_MCP_Sync_Anchor::OPTION ), 'Another pair: the anchor is gone.' );
		AB_MCP_Staging::save( 'production', 'https://staging.example.com', null, 3, 'form' );
		self::assertNull( AB_MCP_Sync_Anchor::active(), 'Back to the old pair: confirmed anew, not revived.' );

		// Anchored anew with a new key (the old one was revoked here).
		$this->on( 'staging' );
		self::assertIsArray( AB_MCP_Sync_Key::renew() );
		$this->anchored();
		$this->on( 'live' );
		AB_MCP_Staging::remove_pair();
		self::assertFalse( get_option( AB_MCP_Sync_Anchor::OPTION ), 'The hub takes the pair back: the anchor too.' );

		$this->paired();
		$this->on( 'staging' );
		self::assertIsArray( AB_MCP_Sync_Key::renew() );
		$this->anchored();
		$this->on( 'live' );
		AB_MCP_Staging::save( 'unconfirmed', '', null, 3, 'form' );
		self::assertFalse( get_option( AB_MCP_Sync_Anchor::OPTION ), 'The role taken back.' );
	}

	public function testAnAnchorHoldsOnlyForTheStoredStagingSiteOfAProductionSite(): void {
		$this->paired();
		$this->anchored();
		$this->on( 'live' );
		$stored = get_option( 'ab_mcp_options' );
		$raw    = $stored;
		$raw['staging']['pair']['partner_url'] = 'https://other.example.com';
		update_option( 'ab_mcp_options', $raw );
		self::assertNull( AB_MCP_Sync_Anchor::active(), 'Another pair past save(): not this anchor.' );
		$raw = $stored;
		$raw['staging']['role']['value']        = 'staging';
		$raw['staging']['pair']['partner_role'] = 'production';
		update_option( 'ab_mcp_options', $raw );
		self::assertNull( AB_MCP_Sync_Anchor::active(), 'Not on a staging site.' );
		update_option( 'ab_mcp_options', $stored );
		self::assertNotNull( AB_MCP_Sync_Anchor::active() );
	}

	/** @return array<string,array{0:string,1:mixed}> */
	public static function brokenAnchors(): array {
		return array(
			'another format'             => array( 'format', 'ab-sync-anchor/2' ),
			'an address not as stored'   => array( 'active.partner_url', 'https://staging.example.com/' ),
			'another fingerprint'        => array( 'active.fingerprint', 'AAAA AAAA AAAA AAAA AAAA AAAA AAAA AAAA' ),
			'a key id not of the key'    => array( 'active.key_id', str_repeat( 'e', 32 ) ),
			'an unknown way'             => array( 'active.via', 'hub' ),
			'who as text'                => array( 'active.user_id', '3' ),
			'no time'                    => array( 'active.at', 0 ),
			'who prepared it, missing'   => array( 'active.prepared_by', null ),
			'when it was prepared, text' => array( 'active.prepared_at', '1' ),
			'no address'                 => array( 'active.partner_url', null ),
			'no way'                     => array( 'active.via', null ),
			'who below zero'             => array( 'active.user_id', -1 ),
			'who prepared, below zero'   => array( 'active.prepared_by', -1 ),
			'prepared at 0'              => array( 'active.prepared_at', 0 ),
			'when as text'               => array( 'active.at', '1700000000' ),
			'who prepared it as text'    => array( 'active.prepared_by', '3' ),
		);
	}

	#[DataProvider( 'brokenAnchors' )]
	public function testTheAnchorReadsOnlyWhatItWrites( string $path, $value ): void {
		$this->paired();
		$this->anchored();
		$this->on( 'live' );
		self::assertNotNull( AB_MCP_Sync_Anchor::active() );
		$raw   = get_option( AB_MCP_Sync_Anchor::OPTION );
		$parts = explode( '.', $path );
		if ( 1 === count( $parts ) ) {
			$raw[ $parts[0] ] = $value;
		} elseif ( null === $value ) {
			unset( $raw[ $parts[0] ][ $parts[1] ] );
		} else {
			$raw[ $parts[0] ][ $parts[1] ] = $value;
		}
		update_option( AB_MCP_Sync_Anchor::OPTION, $raw );
		self::assertNull( AB_MCP_Sync_Anchor::active() );
	}

	/* ----------------------------------------------------------- the print */

	public function testThePairPrintChangesWithTheRoleThePairAndTheAnchor(): void {
		ab_test_add_user( 3 );
		$this->on( 'staging' );
		AB_MCP_Staging::save( 'staging', 'https://www.example.com', null, 3, 'form' );
		$this->on( 'live' );
		AB_MCP_Staging::save( 'production', 'https://staging.example.com', 'staging', 3, 'hub' );
		self::assertNull( AB_MCP_Sync_Anchor::pair_print(), 'No print without an active anchor.' );
		$this->anchored();
		$this->on( 'live' );
		$first = AB_MCP_Sync_Anchor::pair_print();
		self::assertMatchesRegularExpression( '/^[0-9a-f]{64}$/', $first );
		self::assertSame( $first, AB_MCP_Sync_Anchor::pair_print(), 'The same state, the same print.' );

		// The person confirms on the form what the hub wrote: role and pair
		// confirmed anew, the anchor stays (the pair is the same).
		AB_MCP_Staging::save( 'production', 'https://staging.example.com', null, 3, 'form' );
		self::assertNotNull( AB_MCP_Sync_Anchor::active() );
		$second = AB_MCP_Sync_Anchor::pair_print();
		self::assertNotSame( $first, $second, 'A new confirmation: a new print.' );

		// Each part on its own: the role, the pair, the anchor, the address.
		$stored = get_option( 'ab_mcp_options' );
		$prints = array( $second );
		foreach ( array( array( 'role', 'at' ), array( 'role', 'user_id' ), array( 'role', 'source' ), array( 'pair', 'at' ), array( 'pair', 'user_id' ), array( 'pair', 'source' ) ) as $field ) {
			$raw = $stored;
			$raw['staging'][ $field[0] ][ $field[1] ] = 'source' === $field[1] ? 'hub' : $raw['staging'][ $field[0] ][ $field[1] ] + 1;
			update_option( 'ab_mcp_options', $raw );
			self::assertNotNull( AB_MCP_Sync_Anchor::active() );
			$print = AB_MCP_Sync_Anchor::pair_print();
			self::assertNotContains( $print, $prints, implode( '.', $field ) . ' is in the print.' );
			$prints[] = $print;
		}
		update_option( 'ab_mcp_options', $stored );
		self::assertSame( $second, AB_MCP_Sync_Anchor::pair_print() );
		$GLOBALS['ab_test_home'] = 'https://www.example.com/shop';
		self::assertNotContains( AB_MCP_Sync_Anchor::pair_print(), $prints, 'The address of this site is in the print.' );
		$GLOBALS['ab_test_home'] = 'https://www.example.com';

		// A new anchor of the same staging site.
		$this->on( 'staging' );
		AB_MCP_Staging::save( 'production', 'https://www.example.com', null, 3, 'form' );
		AB_MCP_Staging::save( 'staging', 'https://www.example.com', null, 3, 'form' );
		$this->anchored();
		$this->on( 'live' );
		self::assertNotContains( AB_MCP_Sync_Anchor::pair_print(), $prints, 'A new anchor: a new print.' );
		$anchor = get_option( AB_MCP_Sync_Anchor::OPTION );
		$before = AB_MCP_Sync_Anchor::pair_print();
		foreach ( array( 'at', 'user_id' ) as $field ) {
			$raw = $anchor;
			++$raw['active'][ $field ];
			update_option( AB_MCP_Sync_Anchor::OPTION, $raw );
			self::assertNotNull( AB_MCP_Sync_Anchor::active() );
			self::assertNotSame( $before, AB_MCP_Sync_Anchor::pair_print(), 'anchor.' . $field . ' is in the print: who confirmed the anchor, and when.' );
		}
		update_option( AB_MCP_Sync_Anchor::OPTION, $anchor );
		self::assertSame( $before, AB_MCP_Sync_Anchor::pair_print() );

		// Another pair: no anchor, no print.
		AB_MCP_Staging::save( 'production', 'https://other.example.com', null, 3, 'form' );
		self::assertNull( AB_MCP_Sync_Anchor::pair_print() );
	}

	/* ---------------------------------------------- the private key stays */

	public function testThePrivateKeyIsNeverShownAndTheOptionToolsCannotReachIt(): void {
		$this->paired();
		$this->anchored();
		$this->on( 'staging' );
		$raw    = get_option( AB_MCP_Sync_Key::OPTION_SECRET );
		$secret = (string) $raw['secret_key'];
		$bin    = sodium_base642bin( $secret, SODIUM_BASE64_VARIANT_ORIGINAL );
		$seed   = substr( $bin, 0, 32 );
		$signed = AB_MCP_Sync_Manifest::sign( self::package() );

		$seen = array(
			'route'        => (string) wp_json_encode( $this->route_request()->get_data() ),
			'answer'       => (string) wp_json_encode( AB_MCP_Sync_Key::answer() ),
			'code'         => (string) base64_decode( (string) AB_MCP_Sync_Key::pairing_code() ),
			'manifest'     => (string) wp_json_encode( $signed ),
			'page'         => $this->card(),
			'other option' => serialize( array_diff_key( $GLOBALS['ab_test_options'], array( AB_MCP_Sync_Key::OPTION_SECRET => true ) ) ),
		);
		foreach ( $seen as $where => $text ) {
			self::assertStringNotContainsString( $secret, $text, $where );
			self::assertStringNotContainsString( bin2hex( $seed ), bin2hex( $text ), $where . ': not even the seed as bytes.' );
			self::assertStringNotContainsString( base64_encode( $seed ), $text, $where );
		}
		foreach ( array( AB_MCP_Sync_Key::OPTION_SECRET, AB_MCP_Sync_Key::OPTION_SOURCE, AB_MCP_Sync_Anchor::OPTION ) as $option ) {
			self::assertTrue( AB_MCP_Option_Guard::option_is_blocked( $option ), $option . ' is the plugin\'s own: no option tool reads or writes it.' );
		}
	}

	/* ------------------------------------------------- the page and forms */

	/** The card «Staging» as the page draws it. */
	private function card(): string {
		$m = new ReflectionMethod( AB_MCP_Admin::class, 'staging_card_html' );
		return (string) $m->invoke( new AB_MCP_Admin() );
	}

	/** Send a form of the part «Key» (a POST, as the page sends it). */
	private function submit( string $handler, array $post, string $method = 'POST' ): AbTestExit {
		$_POST                     = 'POST' === $method ? $post : array();
		$_REQUEST                  = $post;
		$_SERVER['REQUEST_METHOD'] = $method;
		try {
			( new AB_MCP_Admin() )->$handler();
		} catch ( AbTestExit $exit ) {
			return $exit;
		}
		self::fail( $handler . ' ended without a redirect.' );
	}

	private static function landed( AbTestExit $exit, string $notice ): void {
		self::assertSame( 'redirect', $exit->kind, $exit->detail );
		self::assertSame( 'https://example.test/wp-admin/admin.php?page=alphabridge-staging&ab_notice=' . $notice . '#ab-staging-trust', $exit->detail );
	}

	public function testTheFormsAreHookedForAdminPost(): void {
		$admin = new AB_MCP_Admin();
		self::assertSame( 10, has_action( 'admin_post_ab_mcp_staging_key', array( $admin, 'handle_staging_key' ) ) );
		self::assertSame( 10, has_action( 'admin_post_ab_mcp_staging_anchor', array( $admin, 'handle_staging_anchor' ) ) );
		self::assertSame( 10, has_action( 'admin_post_ab_mcp_staging_key_renew', array( $admin, 'handle_staging_key_renew' ) ) );
	}

	/** The notice the page shows for a code, as HTML. */
	private static function shown( string $notice ): string {
		$_GET = array( 'ab_notice' => $notice );
		ob_start();
		( new ReflectionMethod( AB_MCP_Admin::class, 'notice' ) )->invoke( new AB_MCP_Admin() );
		$_GET = array();
		return (string) ob_get_clean();
	}

	public function testAPairEnteredAgainShowsAndOpensTheWayToANewKey(): void {
		$this->paired();
		$old  = $this->anchored();
		$code = $this->code();
		$this->on( 'live' );
		// The pair removed and the same staging site entered again.
		self::assertIsArray( AB_MCP_Staging::save( 'production', '', null, 3, 'form' ) );
		self::assertIsArray( AB_MCP_Staging::save( 'production', self::address( 'staging' ), null, 3, 'form' ) );
		// The code of before: refused, and the page says why and the way.
		self::landed( $this->submit( 'handle_staging_anchor', array( '_wpnonce' => 'nonce-ab_mcp_staging_anchor', 'do' => 'code', 'pairing_code' => $code ) ), 'staging_trust_sync_anchor_retired' );
		$shown = self::shown( 'staging_trust_sync_anchor_retired' );
		self::assertStringContainsString( 'notice-error', $shown );
		self::assertStringContainsString( esc_html( '«Renew the key»' ), $shown );
		self::assertStringContainsString( '«Renew the key»', AB_MCP_Sync_Anchor::prepare_from_code( $code, 3 )->get_error_message(), 'The refusal names the same way.' );

		// On the staging site: «Renew the key», behind its nonce and manage_options.
		$this->on( 'staging' );
		$role = AB_MCP_Staging::record()['role'];
		self::assertStringContainsString( 'value="ab_mcp_staging_key_renew"', $this->card() );
		self::assertStringContainsString( 'Renew the key where the production site no longer accepts this one', $this->card() );
		self::assertSame( 'die', $this->submit( 'handle_staging_key_renew', array( '_wpnonce' => 'nonce-ab_mcp_staging_key' ) )->kind, 'Another form\'s nonce.' );
		$GLOBALS['ab_test_can'] = static fn(): bool => false;
		self::assertSame( 'die', $this->submit( 'handle_staging_key_renew', array( '_wpnonce' => 'nonce-ab_mcp_staging_key_renew' ) )->kind );
		self::assertSame( $old['key_id'], AB_MCP_Sync_Key::current()['key_id'] );
		$GLOBALS['ab_test_can'] = static fn( string $cap ): bool => 'manage_options' === $cap;
		// Its nonce in the address of a GET: nothing happens.
		foreach ( array( 'GET', 'HEAD', 'PUT', 'P!OST', 'post', ' POST' ) as $method ) {
			$refused = $this->submit( 'handle_staging_key_renew', array( '_wpnonce' => 'nonce-ab_mcp_staging_key_renew' ), $method );
			self::assertSame( 'die', $refused->kind, $method );
			self::assertSame( 405, $GLOBALS['ab_test_die_args']['response'] );
			self::assertStringContainsString( 'Nothing was changed', $refused->detail );
		}
		self::assertSame( $old['key_id'], AB_MCP_Sync_Key::current()['key_id'], 'Not renewed.' );
		self::landed( $this->submit( 'handle_staging_key_renew', array( '_wpnonce' => 'nonce-ab_mcp_staging_key_renew' ) ), 'staging_key_renewed' );
		self::assertNotSame( $old['key_id'], AB_MCP_Sync_Key::current()['key_id'] );
		self::assertSame( $role, AB_MCP_Staging::record()['role'], 'The role stays as it was.' );
		$renewed = self::shown( 'staging_key_renewed' );
		self::assertStringContainsString( 'notice-success', $renewed );
		// Both texts say what ends at once and what only the production site ends.
		foreach ( array( $renewed, $this->card() ) as $text ) {
			self::assertStringContainsString( 'given out no more', $text );
			self::assertStringContainsString( 'stay readable there for up to 24 hours', $text );
			self::assertStringContainsString( 'confirming the new key, or removing the pair there, ends that', $text );
			self::assertStringNotContainsString( 'reads no package of this site', $text );
		}
		$new = $this->code();

		// The production site: the new code, compared and confirmed.
		$this->on( 'live' );
		self::landed( $this->submit( 'handle_staging_anchor', array( '_wpnonce' => 'nonce-ab_mcp_staging_anchor', 'do' => 'code', 'pairing_code' => $new ) ), 'staging_anchor_prepared' );
		$prepared = AB_MCP_Sync_Anchor::prepared();
		self::landed( $this->submit( 'handle_staging_anchor', array( '_wpnonce' => 'nonce-ab_mcp_staging_anchor', 'do' => 'confirm', 'fingerprint' => $prepared['fingerprint'] ) ), 'staging_anchor_confirmed' );
		self::assertNotSame( $old['key_id'], AB_MCP_Sync_Anchor::active()['key_id'] );
		// Only a confirmed staging site renews its key.
		self::landed( $this->submit( 'handle_staging_key_renew', array( '_wpnonce' => 'nonce-ab_mcp_staging_key_renew' ) ), 'staging_trust_sync_key_role' );
		self::assertSame( 'ab_mcp_sync_key_role', AB_MCP_Sync_Key::replace()->get_error_code() );
	}

	public function testARevocationThatCannotBeKeptLeavesThePairAndTheAnchor(): void {
		$this->paired();
		$active = $this->anchored();
		$this->on( 'live' );
		$record = AB_MCP_Staging::record();
		$print  = AB_MCP_Sync_Anchor::pair_print();
		$block  = static fn( $value, $old ) => $old;
		add_filter( 'pre_update_option_' . AB_MCP_Sync_Anchor::OPTION_RETIRED, $block, 10, 2 );
		$refused = AB_MCP_Sync_Anchor::forget();
		self::assertSame( 'ab_mcp_sync_anchor_revoke_failed', $refused->get_error_code() );
		self::assertStringContainsString( AB_MCP_Sync_Anchor::OPTION_RETIRED, $refused->get_error_message() );
		self::assertSame( $active, AB_MCP_Sync_Anchor::active(), 'The anchor stays.' );
		// The pair removed on the page: nothing is saved, and the page says so.
		self::landed( $this->submit( 'handle_staging_record', array( '_wpnonce' => 'nonce-ab_mcp_staging', 'staging_role' => 'production', 'partner_url' => '', 'host' => '' ) ), 'staging_trust_sync_anchor_revoke_failed' );
		self::assertStringContainsString( 'notice-error', self::shown( 'staging_trust_sync_anchor_revoke_failed' ) );
		self::assertSame( $record, AB_MCP_Staging::record(), 'Nothing removed half.' );
		// Another pair, another role, the hub: the same.
		self::assertSame( 'ab_mcp_sync_anchor_revoke_failed', AB_MCP_Staging::save( 'production', 'https://other.example.com', null, 3, 'form' )->get_error_code() );
		self::assertSame( 'ab_mcp_sync_anchor_revoke_failed', AB_MCP_Staging::save( 'unconfirmed', '', null, 3, 'form' )->get_error_code() );
		self::assertSame( 'ab_mcp_sync_anchor_revoke_failed', AB_MCP_Staging::remove_pair()->get_error_code() );
		// A connection removes no pair in force (3a), so it never gets as far as the revocation.
		self::assertSame( 'ab_mcp_staging_pair_stays', AB_MCP_Staging::rest_delete( null )->get_error_code() );
		self::assertSame( $record, AB_MCP_Staging::record() );
		self::assertSame( $active, AB_MCP_Sync_Anchor::active() );
		self::assertSame( $print, AB_MCP_Sync_Anchor::pair_print() );
		self::assertFalse( AB_MCP_Sync_Anchor::retired( $active['key_id'] ) );
		// The database writes again: removed, the key revoked.
		remove_filter( 'pre_update_option_' . AB_MCP_Sync_Anchor::OPTION_RETIRED, $block, 10 );
		self::assertIsArray( AB_MCP_Staging::save( 'production', '', null, 3, 'form' ) );
		self::assertNull( AB_MCP_Staging::record()['pair'] );
		self::assertTrue( AB_MCP_Sync_Anchor::retired( $active['key_id'] ) );
		self::assertFalse( get_option( AB_MCP_Sync_Anchor::OPTION ) );
		self::assertTrue( AB_MCP_Sync_Anchor::forget(), 'Without an anchor there is nothing to keep.' );
	}

	/* ------------------------------------ a connection leaves the pair (3a) */

	/**
	 * A POST of the hub to the route of the site running now, past its gate
	 * (the tests of the route hold the gate): the body as the hub sends it,
	 * with what $over changes.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	private function write( array $over = array() ) {
		$live    = 'live' === $this->here;
		$request = new WP_REST_Request();
		$request->set_method( 'POST' );
		$request->set_json_params(
			array_merge(
				array(
					'partner_url'  => self::address( $live ? 'staging' : 'live' ),
					'role'         => $live ? 'production' : 'staging',
					'partner_role' => $live ? 'staging' : 'production',
					'source'       => 'hub',
				),
				$over
			)
		);
		return AB_MCP_Staging::rest_write( $request );
	}

	public function testAConnectionLeavesAnAnchoredPairAndTheKeyOfItsStagingSiteAsTheyAre(): void {
		// Without this test: the confirmed key would be revoked for good; the
		// person would have to click «Renew the key» on the staging site and
		// confirm it anew on the production site.
		$this->paired();
		$active = $this->anchored();
		$this->on( 'live' );
		$record  = AB_MCP_Staging::record();
		$raw     = get_option( 'ab_mcp_options' )['staging'];
		$print   = AB_MCP_Sync_Anchor::pair_print();
		$retired = get_option( AB_MCP_Sync_Anchor::OPTION_RETIRED );
		$stays   = function ( string $what ) use ( $active, $record, $raw, $print, $retired ): void {
			self::assertSame( $active, AB_MCP_Sync_Anchor::active(), $what . ': the anchor holds.' );
			self::assertSame( $print, AB_MCP_Sync_Anchor::pair_print(), $what );
			self::assertSame( $record, AB_MCP_Staging::record(), $what );
			self::assertSame( $raw, get_option( 'ab_mcp_options' )['staging'], $what . ': the record as stored, with the value a package binds to.' );
			self::assertFalse( AB_MCP_Sync_Anchor::retired( $active['key_id'] ), $what . ': the key is not revoked.' );
			self::assertSame( $retired, get_option( AB_MCP_Sync_Anchor::OPTION_RETIRED ), $what );
		};

		$refused = $this->write( array( 'partner_url' => 'https://other.example.com' ) );
		self::assertInstanceOf( \WP_Error::class, $refused, 'Another address: refused.' );
		self::assertSame( 'ab_mcp_staging_pair_stays', $refused->get_error_code() );
		self::assertSame( 403, $refused->get_error_data()['status'] );
		$stays( 'Another address' );
		self::assertSame( 'ab_mcp_staging_pair_stays', AB_MCP_Staging::rest_delete( null )->get_error_code() );
		$stays( 'Removed' );
		$same = $this->write();
		self::assertInstanceOf( \WP_REST_Response::class, $same, 'The stored values again: no refusal.' );
		self::assertSame( array( false, false ), array( $same->get_data()['role_changed'], $same->get_data()['pair_changed'] ) );
		$stays( 'The same values' );

		// The staging site of the pair: its role stays, and its key with it.
		$this->on( 'staging' );
		$key = AB_MCP_Sync_Key::current();
		self::assertIsArray( $key );
		$refused = $this->write( array( 'role' => 'production', 'partner_role' => 'staging', 'partner_url' => self::address( 'live' ) ) );
		self::assertInstanceOf( \WP_Error::class, $refused, 'The roles swapped: refused.' );
		self::assertSame( 'ab_mcp_staging_pair_stays', $refused->get_error_code() );
		self::assertSame( $key, AB_MCP_Sync_Key::current(), 'The key of the staging site reads as before.' );
		self::assertSame( 'staging', AB_MCP_Staging::role() );
	}

	public function testAConnectionDoesNotTakeTheRoleFromAStagingSiteWithoutAPair(): void {
		// Without this test: a connection could declare a confirmed staging
		// site without a stored pair the production site; its key would go,
		// and the takeover on the production site would fail until the person
		// paired anew and confirmed a new key.
		ab_test_add_user( 3 );
		$GLOBALS['ab_test_current_user'] = 3;
		$this->on( 'staging' );
		self::assertIsArray( AB_MCP_Staging::save( 'staging', '', null, 3, 'form' ) );
		$key = AB_MCP_Sync_Key::current();
		self::assertIsArray( $key );
		$raw = get_option( 'ab_mcp_options' )['staging'];

		$refused = $this->write( array( 'role' => 'production', 'partner_role' => 'staging', 'partner_url' => 'https://other.example.com' ) );
		self::assertInstanceOf( \WP_Error::class, $refused, 'Another role: refused.' );
		self::assertSame( 'ab_mcp_staging_pair_stays', $refused->get_error_code() );
		self::assertSame( 403, $refused->get_error_data()['status'] );
		self::assertStringContainsString( 'AlphaBridge → Staging', $refused->get_error_message() );
		self::assertSame( $key, AB_MCP_Sync_Key::current(), 'The key stays.' );
		self::assertSame( $raw, get_option( 'ab_mcp_options' )['staging'], 'The role stays as it was.' );

		// The first pair of the staging site it is goes on, with its key.
		$first = $this->write();
		self::assertInstanceOf( \WP_REST_Response::class, $first );
		self::assertSame( array( false, true ), array( $first->get_data()['role_changed'], $first->get_data()['pair_changed'] ) );
		self::assertSame( $key, AB_MCP_Sync_Key::current() );
		// The person on the page: as before.
		self::assertIsArray( AB_MCP_Staging::save( 'production', '', null, 3, 'form' ) );
		self::assertSame( 'production', AB_MCP_Staging::role() );
		self::assertNull( AB_MCP_Sync_Key::current(), 'A production site keeps no key.' );
	}

	/**
	 * In a process of its own: the read past the cache fails only with the
	 * class of the rows loaded and a wpdb, which would change what the other
	 * tests of this process read.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function testWhereThePairDoesNotReadAConnectionChangesNothingAndSaysSo(): void {
		// Without this test: where the database does not answer the read of
		// the pair, the decision would fall back to what the request holds;
		// held from before a copy coupled, that is «no pair», and the write
		// would revoke the key the person had just confirmed.
		$this->paired();
		$active = $this->anchored();
		$this->on( 'live' );
		$raw   = get_option( 'ab_mcp_options' )['staging'];
		$print = AB_MCP_Sync_Anchor::pair_print();
		require_once __DIR__ . '/../includes/sync/class-sync-order.php';
		require_once __DIR__ . '/support/wpdb-lock-fake.php';
		$before          = $GLOBALS['wpdb'] ?? null;
		$GLOBALS['wpdb'] = new class() extends \wpdb {
			/** @var string */
			public $last_error = '';

			/** Every read past the cache fails, as with a lost connection. */
			public function get_var( $query ) {
				$this->queries[]  = $query;
				$this->last_error = 'Lost connection to server during query';
				return null;
			}

			/** The lock of the staging copy is taken and given back. */
			public function query( $sql ) {
				$this->queries[] = $sql;
				return 1;
			}
		};
		try {
			foreach ( array( 'POST' => fn() => $this->write( array( 'partner_url' => 'https://other.example.com' ) ), 'DELETE' => fn() => AB_MCP_Staging::rest_delete( null ) ) as $method => $call ) {
				$refused = $call();
				self::assertInstanceOf( \WP_Error::class, $refused, $method );
				self::assertSame( 'ab_mcp_staging_unread', $refused->get_error_code(), $method );
				self::assertStringContainsString( 'AlphaBridge → Staging', $refused->get_error_message(), $method );
				self::assertStringContainsString( 'admin.php?page=alphabridge-staging#ab-staging', $refused->get_error_message(), $method );
			}
		} finally {
			$GLOBALS['wpdb'] = $before;
		}
		self::assertSame( $raw, get_option( 'ab_mcp_options' )['staging'], 'Nothing written.' );
		self::assertSame( $active, AB_MCP_Sync_Anchor::active() );
		self::assertSame( $print, AB_MCP_Sync_Anchor::pair_print() );
		self::assertFalse( AB_MCP_Sync_Anchor::retired( $active['key_id'] ) );
	}

	/**
	 * Reads past the cache through a wpdb of the test, with the class of
	 * the rows loaded (for a test in a process of its own): the row of an
	 * option as $row gives it for its name, a string or null for none,
	 * false for a read that fails as with a lost connection, true for the
	 * row as the store of the test holds it. The lock of the staging copy
	 * is taken and given back.
	 *
	 * @return mixed The wpdb it replaced.
	 */
	private static function past_cache( callable $row ) {
		require_once __DIR__ . '/../includes/sync/class-sync-order.php';
		require_once __DIR__ . '/support/wpdb-lock-fake.php';
		$before          = $GLOBALS['wpdb'] ?? null;
		$GLOBALS['wpdb'] = new class( $row ) extends \wpdb {
			/** @var string */
			public $last_error = '';
			/** @var callable */
			private $row;

			public function __construct( callable $row ) {
				$this->row = $row;
			}

			public function get_var( $query ) {
				$this->queries[]  = $query;
				$this->last_error = '';
				if ( 1 !== preg_match( "/WHERE option_name = '([^']*)'/", (string) $query, $m ) ) {
					return null;
				}
				$value = ( $this->row )( $m[1] );
				if ( true === $value ) {
					$stored = get_option( $m[1], null );
					return null === $stored ? null : (string) maybe_serialize( $stored );
				}
				if ( false === $value ) {
					$this->last_error = 'Lost connection to server during query';
					return null;
				}
				return $value;
			}

			public function query( $sql ) {
				$this->queries[] = $sql;
				return 1;
			}
		};
		return $before;
	}

	/**
	 * In a process of its own (past_cache()).
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function testTheFirstPairOfAConnectionTakesTheRoleAsStoredNotAsTheRequestHoldsIt(): void {
		// Without this test: where the request held the settings from before
		// a person confirmed the role staging site, the first pair of the hub
		// would take that role for a new one and make the site a new key; the
		// production site, which confirmed the old key, would refuse the
		// takeover until the person paired anew and confirmed the new key.
		ab_test_add_user( 3 );
		$GLOBALS['ab_test_current_user'] = 3;
		$this->on( 'staging' );
		self::assertIsArray( AB_MCP_Staging::save( 'staging', '', null, 3, 'form' ) );
		$key = AB_MCP_Sync_Key::current();
		self::assertIsArray( $key );
		$stored = get_option( 'ab_mcp_options' );
		$role   = $stored['staging']['role'];
		$held   = $stored;
		unset( $held['staging']['role'] );
		update_option( 'ab_mcp_options', $held );
		$before = self::past_cache( static fn( string $name ) => 'ab_mcp_options' === $name ? serialize( $stored ) : true );
		try {
			$first = $this->write();
		} finally {
			$GLOBALS['wpdb'] = $before;
		}
		self::assertInstanceOf( \WP_REST_Response::class, $first );
		self::assertSame( array( false, true ), array( $first->get_data()['role_changed'], $first->get_data()['pair_changed'] ), 'The role as stored is the one the hub names: not changed.' );
		self::assertSame( $key, AB_MCP_Sync_Key::current(), 'The key the production site confirmed stays.' );
		self::assertSame( $role, get_option( 'ab_mcp_options' )['staging']['role'], 'The role as the person confirmed it.' );
		self::assertSame( self::address( 'live' ), get_option( 'ab_mcp_options' )['staging']['pair']['partner_url'], 'The first pair is stored.' );
	}

	/**
	 * In a process of its own (past_cache()).
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function testRemovingOverAConnectionWritesBackNoRecordTheRequestHeldFromBefore(): void {
		// Without this test: where the request held the record from before a
		// person made the site a staging site (the role production site with
		// a pair), DELETE over a connection would write that record back
		// without its pair, and the site would be a production site again.
		ab_test_add_user( 3 );
		$GLOBALS['ab_test_current_user'] = 3;
		$this->on( 'staging' );
		self::assertIsArray( AB_MCP_Staging::save( 'staging', '', null, 3, 'form' ) );
		$stored                  = get_option( 'ab_mcp_options' );
		$held                    = $stored;
		$held['staging']['role'] = array_merge( $stored['staging']['role'], array( 'value' => 'production' ) );
		$held['staging']['pair'] = array(
			'partner_url'  => 'https://other.example.com',
			'partner_role' => 'staging',
			'user_id'      => 3,
			'user_login'   => '',
			'source'       => 'form',
			'at'           => time(),
		);
		update_option( 'ab_mcp_options', $held );
		$writes = ab_test_writes( 'ab_mcp_options' );
		$before = self::past_cache( static fn( string $name ) => 'ab_mcp_options' === $name ? serialize( $stored ) : true );
		try {
			$removed = AB_MCP_Staging::rest_delete( null );
		} finally {
			$GLOBALS['wpdb'] = $before;
		}
		self::assertInstanceOf( \WP_REST_Response::class, $removed );
		self::assertFalse( $removed->get_data()['pair_changed'], 'As stored, there is no pair to remove.' );
		self::assertSame( $writes, ab_test_writes( 'ab_mcp_options' ), 'Nothing written, least of all the record the request held, with its old role.' );
	}

	/**
	 * In a process of its own (past_cache()).
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function testWhereTheSettingsAreThereButDoNotReadAConnectionChangesNothing(): void {
		// Without this test: where the row of the settings is there but does
		// not read as settings, the route would take the site for one without
		// a pair; another address or a DELETE over a connection would revoke
		// the key the person had confirmed.
		$this->paired();
		$active = $this->anchored();
		$this->on( 'live' );
		$raw    = get_option( 'ab_mcp_options' )['staging'];
		$print  = AB_MCP_Sync_Anchor::pair_print();
		$broken = substr( serialize( get_option( 'ab_mcp_options' ) ), 0, 40 );
		$before = self::past_cache( static fn( string $name ) => 'ab_mcp_options' === $name ? $broken : true );
		try {
			foreach ( array( 'POST' => fn() => $this->write( array( 'partner_url' => 'https://other.example.com' ) ), 'DELETE' => fn() => AB_MCP_Staging::rest_delete( null ) ) as $method => $call ) {
				$refused = $call();
				self::assertInstanceOf( \WP_Error::class, $refused, $method );
				self::assertSame( 'ab_mcp_staging_unread', $refused->get_error_code(), $method );
				self::assertStringContainsString( 'AlphaBridge → Staging', $refused->get_error_message(), $method );
			}
		} finally {
			$GLOBALS['wpdb'] = $before;
		}
		self::assertSame( $raw, get_option( 'ab_mcp_options' )['staging'], 'Nothing written.' );
		self::assertSame( $active, AB_MCP_Sync_Anchor::active() );
		self::assertSame( $print, AB_MCP_Sync_Anchor::pair_print() );
		self::assertFalse( AB_MCP_Sync_Anchor::retired( $active['key_id'] ), 'The key is not revoked.' );
	}

	/**
	 * In a process of its own (past_cache(), and the class of the staging
	 * copy loaded).
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function testTheFirstPairOfAConnectionReadsWhatItNeedsBeforeItWithdrawsAPreparedCopy(): void {
		// Without this test: where the database stopped answering after the
		// first read, the first pair of the hub would withdraw the staging
		// copy prepared here and then stop; the pair would not be stored, and
		// the person would have to prepare the copy anew.
		require_once __DIR__ . '/../includes/sync/class-sync-copy.php';
		ab_test_add_user( 3 );
		$GLOBALS['ab_test_current_user'] = 3;
		$this->on( 'live' );
		$origin = bin2hex( self::address( 'live' ) );
		update_option(
			\AB_MCP_Sync_Copy::OPTION_SECRET,
			array(
				'secret'  => str_repeat( 'a', 64 ),
				'origin'  => $origin,
				'user_id' => 3,
				'at'      => time(),
				'until'   => time() + 3600,
			),
			false
		);
		update_option(
			\AB_MCP_Sync_Copy::OPTION_MARK,
			array(
				'origin' => $origin,
				'until'  => time() + 3600,
			),
			false
		);
		$reads  = 0;
		$before = self::past_cache(
			static function ( string $name ) use ( &$reads ) {
				// The settings read once past the cache; every read of them after it fails.
				return 'ab_mcp_options' !== $name || 1 === ++$reads;
			}
		);
		try {
			$first = $this->write();
		} finally {
			$GLOBALS['wpdb'] = $before;
		}
		self::assertInstanceOf( \WP_REST_Response::class, $first, 'What the write needs is read before the copy is withdrawn: no read after it to fail. ' . ( $first instanceof \WP_Error ? $first->get_error_code() . ', the preparation ' . ( false === get_option( \AB_MCP_Sync_Copy::OPTION_SECRET ) ? 'gone' : 'there' ) : '' ) );
		self::assertSame( array( true, true ), array( $first->get_data()['role_changed'], $first->get_data()['pair_changed'] ) );
		self::assertSame( self::address( 'staging' ), AB_MCP_Staging::record()['pair']['partner_url'], 'The pair is stored.' );
		self::assertFalse( get_option( \AB_MCP_Sync_Copy::OPTION_SECRET ), 'The preparation went with a pair that is stored, as with every first pair of the hub.' );
	}

	public function testAConfirmationThatDoesNotReadBackIsNone(): void {
		$this->paired();
		$old = $this->anchored();
		$this->on( 'staging' );
		self::assertIsArray( AB_MCP_Sync_Key::replace() );
		$code = $this->code();
		$this->on( 'live' );
		$prepared = AB_MCP_Sync_Anchor::prepare_from_code( $code, 3 );
		$block    = static fn( $value, $previous ) => $previous;
		add_filter( 'pre_update_option_' . AB_MCP_Sync_Anchor::OPTION, $block, 10, 2 );
		$refused = AB_MCP_Sync_Anchor::confirm( $prepared['fingerprint'], 3 );
		self::assertSame( 'ab_mcp_sync_anchor_write_failed', $refused->get_error_code() );
		self::assertStringContainsString( AB_MCP_Sync_Anchor::OPTION, $refused->get_error_message() );
		self::assertTrue( AB_MCP_Sync_Anchor::retired( $old['key_id'] ), 'The old key was kept as replaced first.' );
		self::assertSame( $old['key_id'], get_option( AB_MCP_Sync_Anchor::OPTION )['active']['key_id'], 'The anchor as stored is the old one.' );
		self::assertNull( AB_MCP_Sync_Anchor::active(), 'Which counts no more: the key is to be confirmed, not the old one active.' );
		self::assertNull( AB_MCP_Sync_Anchor::pair_print() );
		self::assertSame( $prepared, AB_MCP_Sync_Anchor::prepared() );
		self::landed( $this->submit( 'handle_staging_anchor', array( '_wpnonce' => 'nonce-ab_mcp_staging_anchor', 'do' => 'confirm', 'fingerprint' => $prepared['fingerprint'] ) ), 'staging_trust_sync_anchor_write_failed' );
		self::assertSame( 'ab_mcp_sync_anchor_fingerprint', AB_MCP_Sync_Anchor::confirm( $old['fingerprint'], 3 )->get_error_code(), 'The old key, from a page before, is not confirmed as if it were active.' );
		self::assertStringContainsString( 'No key of the staging site https://staging.example.com is confirmed here yet', $this->card() );
		// The database writes again: confirmed anew.
		remove_filter( 'pre_update_option_' . AB_MCP_Sync_Anchor::OPTION, $block, 10 );
		$active = AB_MCP_Sync_Anchor::confirm( $prepared['fingerprint'], 3 );
		self::assertIsArray( $active );
		self::assertSame( $prepared['key_id'], $active['key_id'] );
		self::assertSame( $active, AB_MCP_Sync_Anchor::active() );

		// A revocation whose anchor did not go (the key retired, the option
		// left): a second click on «Confirm» confirms nothing.
		update_option( AB_MCP_Sync_Anchor::OPTION_RETIRED, array_merge( get_option( AB_MCP_Sync_Anchor::OPTION_RETIRED ), array( hash( 'sha256', $active['key_id'] ) ) ), false );
		self::assertNull( AB_MCP_Sync_Anchor::active() );
		self::assertNull( AB_MCP_Sync_Anchor::prepared() );
		self::assertSame( 'ab_mcp_sync_anchor_nothing', AB_MCP_Sync_Anchor::confirm( $active['fingerprint'], 3 )->get_error_code() );
	}

	public function testTheKeyIsMadeBehindTheNonceAndTheCapability(): void {
		$this->paired();
		$this->on( 'staging' );
		delete_option( AB_MCP_Sync_Key::OPTION_SECRET );
		self::assertSame( 'die', $this->submit( 'handle_staging_key', array( '_wpnonce' => 'nonce-ab_mcp_staging_anchor' ) )->kind, 'Another form\'s nonce.' );
		$GLOBALS['ab_test_can'] = static fn(): bool => false;
		self::assertSame( 'die', $this->submit( 'handle_staging_key', array( '_wpnonce' => 'nonce-ab_mcp_staging_key' ) )->kind );
		self::assertNull( AB_MCP_Sync_Key::current() );
		$GLOBALS['ab_test_can'] = static fn( string $cap ): bool => 'manage_options' === $cap;
		self::landed( $this->submit( 'handle_staging_key', array( '_wpnonce' => 'nonce-ab_mcp_staging_key' ) ), 'staging_key_made' );
		$key = AB_MCP_Sync_Key::current();
		self::assertIsArray( $key );
		self::landed( $this->submit( 'handle_staging_key', array( '_wpnonce' => 'nonce-ab_mcp_staging_key' ) ), 'staging_key_kept' );
		self::assertSame( $key, AB_MCP_Sync_Key::current() );
		$this->on( 'live' );
		self::landed( $this->submit( 'handle_staging_key', array( '_wpnonce' => 'nonce-ab_mcp_staging_key' ) ), 'staging_trust_sync_key_role' );
	}

	public function testTheKeyIsConfirmedOnlyBehindTheNonceTheCapabilityAndTheFingerprint(): void {
		$this->paired();
		$code = $this->code();
		$this->on( 'live' );
		self::landed( $this->submit( 'handle_staging_anchor', array( '_wpnonce' => 'nonce-ab_mcp_staging_anchor', 'do' => 'code', 'pairing_code' => 'nonsense' ) ), 'staging_trust_sync_key_code' );
		self::landed( $this->submit( 'handle_staging_anchor', array( '_wpnonce' => 'nonce-ab_mcp_staging_anchor', 'do' => 'code', 'pairing_code' => $code ) ), 'staging_anchor_prepared' );
		$prepared = AB_MCP_Sync_Anchor::prepared();
		self::assertNotNull( $prepared );

		$confirm = array(
			'_wpnonce'    => 'nonce-ab_mcp_staging_anchor',
			'do'          => 'confirm',
			'fingerprint' => $prepared['fingerprint'],
		);
		self::assertSame( 'die', $this->submit( 'handle_staging_anchor', array_merge( $confirm, array( '_wpnonce' => 'nonce-ab_mcp_staging_key' ) ) )->kind );
		$GLOBALS['ab_test_can'] = static fn(): bool => false;
		self::assertSame( 'die', $this->submit( 'handle_staging_anchor', $confirm )->kind );
		self::assertNull( AB_MCP_Sync_Anchor::active() );
		$GLOBALS['ab_test_can'] = static fn( string $cap ): bool => 'manage_options' === $cap;
		self::landed( $this->submit( 'handle_staging_anchor', array_merge( $confirm, array( 'fingerprint' => 'AAAA AAAA AAAA AAAA AAAA AAAA AAAA AAAA' ) ) ), 'staging_trust_sync_anchor_fingerprint' );
		self::assertNull( AB_MCP_Sync_Anchor::active() );
		self::landed( $this->submit( 'handle_staging_anchor', $confirm ), 'staging_anchor_confirmed' );
		self::assertSame( $prepared['key_id'], AB_MCP_Sync_Anchor::active()['key_id'] );
		self::assertSame( 3, AB_MCP_Sync_Anchor::active()['user_id'] );

		self::landed( $this->submit( 'handle_staging_anchor', array( '_wpnonce' => 'nonce-ab_mcp_staging_anchor', 'do' => 'other' ) ), 'staging_anchor_unknown' );
		self::answers( array( self::key_url() => ab_test_http_response( 200, $this->route_body() ) ) );
		$this->on( 'live' );
		self::landed( $this->submit( 'handle_staging_anchor', array( '_wpnonce' => 'nonce-ab_mcp_staging_anchor', 'do' => 'fetch' ) ), 'staging_anchor_prepared' );
		self::assertSame( 'route', AB_MCP_Sync_Anchor::prepared()['via'] );
	}

	public function testEveryNoticeOfTheFormsIsOneThePageShows(): void {
		foreach ( AB_MCP_Admin::trust_notices() as $notice => $entry ) {
			$_GET = array( 'ab_notice' => $notice );
			ob_start();
			( new ReflectionMethod( AB_MCP_Admin::class, 'notice' ) )->invoke( new AB_MCP_Admin() );
			$html = (string) ob_get_clean();
			self::assertStringContainsString( 'notice-' . $entry[0], $html, $notice );
			self::assertStringContainsString( esc_html( $entry[1] ), $html, $notice );
		}
		$_GET = array();
		// Every refusal the forms can meet has its notice.
		foreach ( array( 'sync_key_role', 'sync_key_failed', 'sync_anchor_role', 'sync_anchor_pair', 'sync_anchor_not_https', 'sync_anchor_unreached', 'sync_anchor_no_key', 'sync_key_answer', 'sync_key_code', 'sync_anchor_site', 'sync_anchor_nothing', 'sync_anchor_stale', 'sync_anchor_fingerprint', 'sync_anchor_retired', 'sync_anchor_retire_failed', 'sync_anchor_revoke_failed', 'sync_anchor_write_failed', 'sync_mac_failed' ) as $code ) {
			self::assertArrayHasKey( 'staging_trust_' . $code, AB_MCP_Admin::trust_notices(), $code );
		}
	}

	public function testTheStagingSiteShowsItsFingerprintAndCode(): void {
		$this->paired();
		$this->on( 'staging' );
		$key  = AB_MCP_Sync_Key::current();
		$html = $this->card();
		self::assertStringContainsString( 'id="ab-staging-trust"', $html );
		self::assertStringContainsString( '<code class="ab-staging-trust__fingerprint">' . $key['fingerprint'] . '</code>', $html );
		self::assertStringContainsString( '>' . AB_MCP_Sync_Key::pairing_code() . '</textarea>', $html );
		self::assertStringNotContainsString( 'value="ab_mcp_staging_key"', $html, 'No button to make a second key.' );

		delete_option( AB_MCP_Sync_Key::OPTION_SECRET );
		$html = $this->card();
		self::assertStringContainsString( 'value="ab_mcp_staging_key"', $html, 'Without a key: the button that makes it.' );
		self::assertStringNotContainsString( 'ab-staging-trust__fingerprint', $html );
	}

	public function testTheProductionSiteShowsTheAnchorAndConfirmsOnlyThePreparedFingerprint(): void {
		$this->paired();
		$code = $this->code();
		$this->on( 'live' );
		$html = $this->card();
		self::assertStringContainsString( 'No key of the staging site https://staging.example.com is confirmed here yet', $html );
		self::assertStringContainsString( 'name="do" value="fetch"', $html );
		self::assertStringContainsString( 'name="pairing_code"', $html );
		self::assertStringNotContainsString( 'value="confirm"', $html, 'Nothing to confirm before a key is prepared.' );

		$prepared = AB_MCP_Sync_Anchor::prepare_from_code( $code, 3 );
		$html     = $this->card();
		self::assertStringContainsString( '<input type="hidden" name="do" value="confirm"><input type="hidden" name="fingerprint" value="' . $prepared['fingerprint'] . '">', $html, 'The button confirms the fingerprint the page shows.' );
		AB_MCP_Sync_Anchor::confirm( $prepared['fingerprint'], 3 );
		$html = $this->card();
		self::assertStringContainsString( 'Confirmed by user3 on', $html );
		self::assertStringContainsString( $prepared['fingerprint'], $html );
		self::assertStringNotContainsString( 'value="confirm"', $html );

		AB_MCP_Staging::save( 'production', 'http://staging.example.com', null, 3, 'form' );
		$html = $this->card();
		self::assertStringNotContainsString( 'name="do" value="fetch"', $html, 'An http:// staging site is not fetched from.' );
		self::assertStringContainsString( 'is not an https:// address', $html );
	}
}
