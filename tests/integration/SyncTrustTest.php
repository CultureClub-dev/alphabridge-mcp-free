<?php
/**
 * The trust between a staging site and its production site on two
 * WordPress sites (Z8, decisions 4 and 5 of the plan): site B is the
 * staging site, in processes of its own (AB_MCP_IT_Sync_Steps) and over
 * HTTP; site A, this process, is the production site.
 *
 * - B, confirmed as staging site by a person, has a source id and a key in
 *   two rows of its own without autoload; the private key is in no other
 *   row. Its route alphabridge/v1/staging-key answers the public part over
 *   HTTP without a login; A without the role answers 404.
 * - A reads what B's route answers (WordPress writes it with escaped
 *   slashes) and B's pairing code; the direct way asks only over https, so
 *   the integration sites (http) are never asked by it.
 * - A key A prepared reads no manifest until a person confirms it; then a
 *   manifest B signed is read, for A's own address exactly (another path,
 *   port or scheme is refused), and the key of an older confirmation is
 *   refused once B confirmed its role again.
 * - The print of the pair follows A's record and anchor.
 * - A write of the private key that MariaDB refuses leaves it in no report
 *   of wpdb (the PHP error log, the page, $EZSQL_ERROR, last_query,
 *   last_error, func_call); a renewal whose writes are refused confirms no
 *   role and leaves no key (Codex round 1, A-1 and A-2).
 * - WordPress 7.1.3's own check of an address (wp_http_validate_url())
 *   asks the port of the stored staging site only for that request
 *   (Codex round 1, B-2).
 * - The list of retired keys is read past every cache and filter: one
 *   that does not read (a failed read, an empty value, no list) is unclear,
 *   never empty, and changes nothing; a filter that leaves a retired key
 *   out frees it not, and a new revocation keeps the ones before.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Sites;
use AB_MCP_Outbound;
use AB_MCP_IT_Sync_Steps;
use AB_MCP_Staging;
use AB_MCP_Staging_Gate;
use AB_MCP_Sync_Anchor;
use AB_MCP_Sync_Key;
use AB_MCP_Sync_Manifest;
use AB_MCP_Test_Sync_Fetcher;
use AB_MCP_Admin;
use AB_MCP_Auth;
use AB_MCP_Settings;
use AB_MCP_Site_Mode;
use AB_MCP_Sync_Copy;
use AB_MCP_Sync_Order;
use AB_MCP_Sync_Pickup;
use AB_MCP_Transfer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;
use WP_Error;

require_once AB_MCP_DIR . 'includes/sync/class-sync-manifest.php';
require_once __DIR__ . '/support/class-sync-pickup-test-fetcher.php';

final class SyncTrustTest extends TestCase {

	private const REPORT = 'cccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccc';

	/** @var string|null|false DOCUMENT_ROOT before a case that fetches set it; false where none did. */
	private $docroot = false;

	protected function setUp(): void {
		AB_MCP_IT_Sites::reset( 'a' );
		AB_MCP_IT_Sites::reset( 'b' );
		wp_set_current_user( self::admin() );
	}

	protected function tearDown(): void {
		if ( false !== $this->docroot ) {
			if ( null === $this->docroot ) {
				unset( $_SERVER['DOCUMENT_ROOT'] );
			} else {
				$_SERVER['DOCUMENT_ROOT'] = $this->docroot;
			}
			\AB_MCP_Protected_Store::forget();
			AB_MCP_Sync_Pickup::cancel();
		}
		parent::tearDown();
	}

	public static function tearDownAfterClass(): void {
		AB_MCP_IT_Sites::reset( 'a' );
		AB_MCP_IT_Sites::reset( 'b' );
	}

	private static function admin(): int {
		return (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'];
	}

	/** Steps on site B (bin/sync-site.php). */
	private static function b( array $steps ): array {
		return AB_MCP_IT_Sync_Steps::run( 'b', $steps );
	}

	/** B confirmed as the staging site of A by a person, with its key and pairing code. */
	private static function staging_b( string $partner = '' ): array {
		return self::b(
			array(
				array(
					'op'          => 'staging_save',
					'role'        => 'staging',
					'partner_url' => '' !== $partner ? $partner : AB_MCP_IT_Sites::url( 'a' ),
					'source'      => 'form',
				),
				array(
					'op' => 'sync_key',
					'as' => 'key',
				),
				array(
					'op' => 'pairing_code',
					'as' => 'code',
				),
			)
		);
	}

	/** A confirmed as the production site paired with B. */
	private static function production_a( string $source = 'form' ): void {
		$saved = AB_MCP_Staging::save( 'production', AB_MCP_IT_Sites::url( 'b' ), 'staging', self::admin(), $source );
		self::assertIsArray( $saved, is_wp_error( $saved ) ? $saved->get_error_message() : '' );
	}

	/** A package as its maker names it. */
	private static function package( array $over = array() ): array {
		return array_merge(
			array(
				'package_id'  => str_repeat( 'ab', 16 ),
				'purpose'     => 'objects',
				'report_hash' => self::REPORT,
				'kinds'       => array(
					array(
						'complete' => true,
						'kind'     => 'post',
						'subtype'  => 'page',
					),
				),
				'objects'     => 1,
				'unpacked'    => 5,
				'chunks'      => array(
					array(
						'bytes'  => 5,
						'sha256' => hash( 'sha256', 'chunk' ),
					),
				),
				'bytes'       => 5,
				'sha256'      => hash( 'sha256', 'chunk' ),
			),
			$over
		);
	}

	/** B signs a package. */
	private static function signed_by_b(): array {
		return self::b(
			array(
				array(
					'op'      => 'sign_manifest',
					'package' => self::package(),
					'as'      => 'signed',
				),
			)
		)['signed'];
	}

	private static function verify_on_a( array $signed ) {
		return AB_MCP_Sync_Manifest::verify(
			$signed,
			array(
				'purpose'     => 'objects',
				'report_hash' => self::REPORT,
			)
		);
	}

	/** A anchors B's key from its code, and the person confirms it. */
	private static function anchor( string $code ): array {
		$prepared = AB_MCP_Sync_Anchor::prepare_from_code( $code, self::admin() );
		self::assertIsArray( $prepared, is_wp_error( $prepared ) ? $prepared->get_error_message() : '' );
		$active = AB_MCP_Sync_Anchor::confirm( $prepared['fingerprint'], self::admin() );
		self::assertIsArray( $active );
		return $active;
	}

	private static function refused( $result, string $code ): void {
		self::assertInstanceOf( WP_Error::class, $result );
		self::assertSame( $code, $result->get_error_code(), $result->get_error_message() );
	}

	/** Whether a row stays out of autoload, by the values WordPress writes for it. */
	private static function assertNotAutoloaded( ?array $row, string $name ): void {
		self::assertNotNull( $row, $name . ' is stored.' );
		self::assertContains( $row['autoload'], array( 'off', 'no' ), $name . ' is not loaded on every request.' );
	}

	public function testTheStagingSiteGivesItsPublicKeyOverHttpAndKeepsThePrivateOne(): void {
		$b      = self::staging_b();
		$key    = $b['key'];
		$secret = AB_MCP_IT_Sites::option_row( 'b', AB_MCP_Sync_Key::OPTION_SECRET );
		self::assertNotAutoloaded( $secret, 'The private key' );
		self::assertNotAutoloaded( AB_MCP_IT_Sites::option_row( 'b', AB_MCP_Sync_Key::OPTION_SOURCE ), 'The public part' );
		$stored = unserialize( (string) $secret['option_value'] );
		$value  = (string) $stored['secret_key'];
		self::assertSame( 88, strlen( $value ), 'The private key, base64.' );
		foreach ( AB_MCP_IT_Sites::rows( 'b', 'options' ) as $row ) {
			if ( AB_MCP_Sync_Key::OPTION_SECRET !== $row['option_name'] ) {
				self::assertStringNotContainsString( $value, (string) $row['option_value'], $row['option_name'] . ' holds the private key.' );
			}
		}

		$answer = AB_MCP_IT_Sites::request( 'b', 'GET', '/alphabridge/v1/staging-key', array(), null, 'none' );
		self::assertSame( 200, $answer['status'], $answer['raw'] );
		self::assertSame(
			array(
				'format'      => 'ab-sync-key/1',
				'site'        => AB_MCP_Staging::normalize_url( AB_MCP_IT_Sites::url( 'b' ) ),
				'source_id'   => $key['source_id'],
				'key_id'      => $key['key_id'],
				'public_key'  => $key['public_key'],
				'fingerprint' => $key['fingerprint'],
			),
			$answer['body']
		);
		self::assertStringContainsString( 'no-store', implode( ' ', (array) ( $answer['headers']['cache-control'] ?? array() ) ) );
		self::assertStringNotContainsString( $value, $answer['raw'] );

		$none = AB_MCP_IT_Sites::request( 'a', 'GET', '/alphabridge/v1/staging-key', array(), null, 'none' );
		self::assertSame( 404, $none['status'], 'A site that is no staging site gives no key.' );
		self::assertSame( 'ab_mcp_staging_key_none', $none['body']['code'] );
	}

	public function testTheProductionSiteReadsTheRouteAndTheCodeButAsksOnlyOverHttps(): void {
		$b = self::staging_b();
		self::production_a();
		$fetcher = AB_MCP_Test_Sync_Fetcher::for_sites();
		self::refused( AB_MCP_Sync_Anchor::prepare_from_partner( self::admin(), $fetcher ), 'ab_mcp_sync_anchor_not_https' );
		self::assertSame( array(), $fetcher->calls, 'The http:// site B was not asked.' );

		// What B's route answers, as WordPress writes it, reads as B's key.
		$response = $fetcher->get( AB_MCP_Sync_Anchor::key_url( AB_MCP_Staging::normalize_url( AB_MCP_IT_Sites::url( 'b' ) ) ) );
		self::assertSame( 200, wp_remote_retrieve_response_code( $response ) );
		$read = AB_MCP_Sync_Key::read_answer( wp_remote_retrieve_body( $response ) );
		self::assertIsArray( $read, is_wp_error( $read ) ? $read->get_error_message() : '' );
		self::assertSame( $b['key']['key_id'], $read['key_id'] );
		$code = AB_MCP_Sync_Key::read_code( $b['code'] );
		self::assertSame( AB_MCP_Staging::normalize_url( AB_MCP_IT_Sites::url( 'a' ) ), $code['live'] ?? null, 'The code names the live site B stored (K5).' );
		unset( $code['live'] );
		self::assertSame( $read, $code, 'The code says the same.' );
	}

	public function testAManifestOfTheStagingSiteIsReadOnlyWithTheKeyAPersonConfirmed(): void {
		$b = self::staging_b();
		self::production_a();
		$prepared = AB_MCP_Sync_Anchor::prepare_from_code( $b['code'], self::admin() );
		self::assertSame( 'code', $prepared['via'] );
		$signed = self::signed_by_b();
		self::refused( self::verify_on_a( $signed ), 'ab_mcp_sync_manifest_unconfirmed' );
		self::assertNull( AB_MCP_Sync_Anchor::pair_print() );

		AB_MCP_Sync_Anchor::confirm( $prepared['fingerprint'], self::admin() );
		self::assertNotAutoloaded( AB_MCP_IT_Sites::option_row( 'a', AB_MCP_Sync_Anchor::OPTION ), 'The anchor' );
		$read = self::verify_on_a( $signed );
		self::assertIsArray( $read, is_wp_error( $read ) ? $read->get_error_message() : '' );
		self::assertSame( AB_MCP_Staging::normalize_url( AB_MCP_IT_Sites::url( 'a' ) ), $read['manifest']['target'] );
		self::assertSame( AB_MCP_Staging::normalize_url( AB_MCP_IT_Sites::url( 'b' ) ), $read['manifest']['source'] );
		self::assertSame( $b['key']['key_id'], $read['manifest']['key_id'] );
		self::assertMatchesRegularExpression( '/^[0-9a-f]{64}$/', (string) AB_MCP_Sync_Anchor::pair_print() );
	}

	public function testAManifestForAnotherAddressOfTheProductionSiteIsRefused(): void {
		$b = self::staging_b();
		self::production_a();
		self::anchor( $b['code'] );
		$a     = AB_MCP_Staging::normalize_url( AB_MCP_IT_Sites::url( 'a' ) );
		$parts = wp_parse_url( $a );
		$other = array(
			'path'   => $a . '/sub',
			'port'   => $parts['scheme'] . '://' . $parts['host'] . ':' . ( (int) $parts['port'] + 100 ),
			'scheme' => 'https://' . $parts['host'] . ':' . $parts['port'],
		);
		$steps = array();
		foreach ( $other as $name => $target ) {
			$steps[] = array(
				'op'          => 'staging_save',
				'role'        => 'staging',
				'partner_url' => $target,
				'source'      => 'form',
			);
			$steps[] = array(
				'op'      => 'sign_manifest',
				'package' => self::package(),
				'as'      => $name,
			);
		}
		$signed = self::b( $steps );
		foreach ( $other as $name => $target ) {
			$refused = self::verify_on_a( $signed[ $name ] );
			self::refused( $refused, 'ab_mcp_sync_manifest_target' );
			self::assertSame( $target, $refused->get_error_data()['target'], $name );
		}
	}

	public function testAnotherConfirmationOfTheStagingRoleNeedsTheNewKeyConfirmed(): void {
		$b = self::staging_b();
		self::production_a();
		self::anchor( $b['code'] );
		$old = self::signed_by_b();
		self::assertIsArray( self::verify_on_a( $old ) );
		$first = AB_MCP_Sync_Anchor::pair_print();

		$again = self::b(
			array(
				array(
					'op'          => 'staging_save',
					'role'        => 'production',
					'partner_url' => AB_MCP_IT_Sites::url( 'a' ),
					'source'      => 'form',
				),
				array(
					'op'          => 'staging_save',
					'role'        => 'staging',
					'partner_url' => AB_MCP_IT_Sites::url( 'a' ),
					'source'      => 'form',
				),
				array(
					'op' => 'sync_key',
					'as' => 'key',
				),
				array(
					'op' => 'pairing_code',
					'as' => 'code',
				),
				array(
					'op'      => 'sign_manifest',
					'package' => self::package(),
					'as'      => 'signed',
				),
			)
		);
		self::assertNotSame( $b['key']['source_id'], $again['key']['source_id'], 'A new source.' );
		self::refused( self::verify_on_a( $again['signed'] ), 'ab_mcp_sync_manifest_key' );

		self::anchor( $again['code'] );
		self::assertNotSame( $first, AB_MCP_Sync_Anchor::pair_print(), 'A new anchor, a new print.' );
		self::assertIsArray( self::verify_on_a( $again['signed'] ) );
		self::refused( self::verify_on_a( $old ), 'ab_mcp_sync_manifest_key' );
	}

	public function testThePrintOfThePairFollowsTheRecordOfTheProductionSite(): void {
		$b = self::staging_b();
		self::production_a( 'hub' );
		self::anchor( $b['code'] );
		$first = AB_MCP_Sync_Anchor::pair_print();
		self::production_a( 'form' );
		self::assertNotNull( AB_MCP_Sync_Anchor::active(), 'The same pair keeps the anchor.' );
		self::assertNotSame( $first, AB_MCP_Sync_Anchor::pair_print(), 'A person confirmed role and pair anew.' );

		AB_MCP_Staging::save( 'production', 'https://staging.example.org', null, self::admin(), 'form' );
		self::assertNull( AB_MCP_IT_Sites::option_row( 'a', AB_MCP_Sync_Anchor::OPTION ), 'Another pair: the anchor row is gone.' );
		self::assertNull( AB_MCP_Sync_Anchor::pair_print() );
	}

	public function testAWriteOfThePrivateKeyMariaDBRefusesLeavesItInNoReport(): void {
		global $wpdb;
		$secret  = '';
		$capture = static function ( $value ) use ( &$secret ) {
			$secret = (string) $value['secret_key'];
			return $value;
		};
		// A query MariaDB refuses with a syntax error, right after the name
		// of the option, so that its error quotes the rest of the query.
		$break = static function ( $query ) {
			return preg_match( '/^\s*(INSERT|UPDATE)\b/i', (string) $query ) && false !== strpos( (string) $query, "'ab_mcp_sync_secret'" ) ? str_replace( "'ab_mcp_sync_secret'", "'ab_mcp_sync_secret' x", (string) $query ) : $query;
		};
		add_filter( 'pre_update_option_' . AB_MCP_Sync_Key::OPTION_SECRET, $capture );
		add_filter( 'query', $break );
		$log                    = (string) tempnam( sys_get_temp_dir(), 'ab-it-trust-log-' );
		$ini                    = ini_set( 'error_log', $log );
		$shown                  = $wpdb->show_errors( true );
		$GLOBALS['EZSQL_ERROR'] = array();
		ob_start();
		try {
			$saved = AB_MCP_Staging::save( 'staging', AB_MCP_IT_Sites::url( 'b' ), null, self::admin(), 'form' );
		} finally {
			$out = (string) ob_get_clean();
			ini_set( 'error_log', (string) $ini );
			$wpdb->show_errors( $shown );
			remove_filter( 'query', $break );
			remove_filter( 'pre_update_option_' . AB_MCP_Sync_Key::OPTION_SECRET, $capture );
		}
		$logged = (string) file_get_contents( $log );
		unlink( $log );
		self::assertSame( 88, strlen( $secret ), 'The private key was written.' );
		self::refused( $saved, 'ab_mcp_sync_key_failed' );
		foreach ( array(
			'the PHP error log' => $logged,
			'the page'          => $out,
			'$EZSQL_ERROR'      => serialize( $GLOBALS['EZSQL_ERROR'] ),
			'last_query'        => (string) $wpdb->last_query,
			'last_error'        => (string) $wpdb->last_error,
			'func_call'         => (string) $wpdb->func_call,
			'the refusal'       => $saved->get_error_message(),
		) as $where => $text ) {
			self::assertStringNotContainsString( $secret, $text, $where . ' shows the private key.' );
		}
		self::assertNull( AB_MCP_IT_Sites::option_row( 'a', AB_MCP_Sync_Key::OPTION_SECRET ), 'Nothing of it stored.' );
		self::assertNull( AB_MCP_IT_Sites::option_row( 'a', AB_MCP_Sync_Key::OPTION_SOURCE ) );
		self::assertSame( AB_MCP_Staging::ROLE_UNCONFIRMED, AB_MCP_Staging::role(), 'The role was not confirmed.' );
	}

	public function testARenewalWhoseWritesAreRefusedConfirmsNothingAndLeavesNoKey(): void {
		self::assertIsArray( AB_MCP_Staging::save( 'staging', AB_MCP_IT_Sites::url( 'b' ), 'production', self::admin(), 'hub' ) );
		$old = AB_MCP_Sync_Key::current();
		self::assertIsArray( $old );
		self::assertNotNull( AB_MCP_IT_Sites::option_row( 'a', AB_MCP_Sync_Key::OPTION_SECRET ) );
		$keep = static fn( $value, $stored ) => $stored;
		add_filter( 'pre_update_option_' . AB_MCP_Sync_Key::OPTION_SECRET, $keep, 10, 2 );
		add_filter( 'pre_update_option_' . AB_MCP_Sync_Key::OPTION_SOURCE, $keep, 10, 2 );
		try {
			$saved = AB_MCP_Staging::save( 'staging', AB_MCP_IT_Sites::url( 'b' ), null, self::admin(), 'form' );
		} finally {
			remove_filter( 'pre_update_option_' . AB_MCP_Sync_Key::OPTION_SECRET, $keep, 10 );
			remove_filter( 'pre_update_option_' . AB_MCP_Sync_Key::OPTION_SOURCE, $keep, 10 );
		}
		self::refused( $saved, 'ab_mcp_sync_key_failed' );
		self::assertSame( 'hub', AB_MCP_Staging::record()['role']['source'], 'The form confirmed nothing.' );
		self::assertNull( AB_MCP_IT_Sites::option_row( 'a', AB_MCP_Sync_Key::OPTION_SECRET ), 'The old key is gone, by its row.' );
		self::assertNull( AB_MCP_IT_Sites::option_row( 'a', AB_MCP_Sync_Key::OPTION_SOURCE ) );
		self::assertInstanceOf( WP_Error::class, AB_MCP_Sync_Key::sign( 'x', $old['key_id'] ), 'Nothing signs.' );
	}

	public function testWordPressAsksThePortOfTheStoredStagingSiteForThatRequestOnly(): void {
		// An address as host: nothing is looked up, and the test sites send
		// nothing outside (WP_HTTP_BLOCK_EXTERNAL), which WordPress checks
		// after the address (WP_Http::request()).
		$url   = 'https://93.184.216.34:8443/blog/?rest_route=/alphabridge/v1/staging-key';
		$plain = AB_MCP_Outbound::get( $url, array( 'timeout' => 2 ) );
		self::refused( $plain, 'http_request_failed' );
		self::assertSame( 'A valid URL was not provided.', $plain->get_error_message(), 'WordPress asks no port 8443 by itself.' );
		self::refused( AB_MCP_Outbound::get_partner( $url, array( 'timeout' => 2 ) ), 'http_request_not_executed' );
		self::assertFalse( has_filter( 'http_allowed_safe_ports' ), 'Past the check of the address for this request, and no further.' );
		self::refused( AB_MCP_Outbound::get( $url, array( 'timeout' => 2 ) ), 'http_request_failed' );
	}

	/**
	 * E-8 (K5 part 2): «Save and fetch» on the live site, through its
	 * handler with its nonce where the integration sites allow it (the
	 * fetching of the handler goes over https only, so here it answers
	 * not_https), and through AB_MCP_Sync_Copy::save_code() with the
	 * fetcher of the tests where the fetching has to reach B.
	 */
	public function testSaveAndFetchPairsByTheCodeAndReplacesAPairOnlyOnceFetchingWorks(): void {
		$admin         = self::admin();
		$this->docroot = $_SERVER['DOCUMENT_ROOT'] ?? null;
		$b     = self::b(
			array(
				array( 'op' => 'write_access' ),
				array(
					'op'          => 'staging_save',
					'role'        => 'staging',
					'partner_url' => AB_MCP_IT_Sites::url( 'a' ),
					'source'      => 'form',
				),
				array(
					'op' => 'sync_key',
					'as' => 'key',
				),
				array(
					'op' => 'pairing_code',
					'as' => 'code',
				),
			)
		);
		self::live_a();
		$options = get_option( AB_MCP_Settings::OPT_OPTIONS );
		unset( $options[ AB_MCP_Staging::KEY ] );
		update_option( AB_MCP_Settings::OPT_OPTIONS, $options );
		$nothing = static function ( string $case, array $ended, string $how ): void {
			self::assertSame( $how, $ended[0], $case . ': ' . implode( ':', $ended ) );
			self::assertArrayNotHasKey( AB_MCP_Staging::KEY, (array) get_option( AB_MCP_Settings::OPT_OPTIONS ), $case . ': no role, no pair.' );
			self::assertNull( AB_MCP_IT_Sites::option_row( 'a', AB_MCP_Sync_Anchor::OPTION ), $case . ': no anchor.' );
		};
		$nonce = wp_create_nonce( 'ab_mcp_staging_code' );
		$post  = array(
			'_wpnonce'     => $nonce,
			'pairing_code' => $b['code'],
		);

		// (iv) Only a person with manage_options, as a POST with the nonce of the form, never a token.
		$editor = wp_insert_user(
			array(
				'user_login' => 'redaktion-k5',
				'user_pass'  => wp_generate_password(),
				'role'       => 'editor',
			)
		);
		self::assertIsInt( $editor );
		wp_set_current_user( $editor );
		$nothing( 'without the right', self::saved_by_code( array( '_wpnonce' => wp_create_nonce( 'ab_mcp_staging_code' ) ) + $post ), 'die' );
		wp_set_current_user( $admin );
		$nothing( 'as a GET', self::saved_by_code( $post, 'GET' ), 'die' );
		$nothing( 'a wrong nonce', self::saved_by_code( array( '_wpnonce' => wp_create_nonce( 'ab_mcp_staging_anchor' ) ) + $post ), 'die' );
		$token = new ReflectionProperty( AB_MCP_Auth::class, 'current_token_hash' );
		$token->setValue( null, str_repeat( 'd', 64 ) );
		try {
			$nothing( 'with a token', self::saved_by_code( $post ), 'redirect' );
		} finally {
			$token->setValue( null, '' );
		}
		self::assertSame( 'ab_mcp_sync_copy_person', self::outcome()['code'] );
		// (iv) A code for another live site: nothing written, both addresses and the way on the page.
		$fields         = json_decode( (string) base64_decode( $b['code'] ), true );
		$fields['live'] = 'https://other-live.example.org';
		$nothing( 'a code for another live site', self::saved_by_code( array( 'pairing_code' => self::code_of( $fields ) ) + $post ), 'redirect' );
		$said = self::outcome();
		self::assertSame( 'ab_mcp_sync_anchor_code_live', $said['code'] );
		self::assertStringContainsString( 'https://other-live.example.org', $said['text'] );
		self::assertStringContainsString( AB_MCP_Sync_Key::site_form( home_url() ), $said['text'] );
		self::assertStringNotContainsString( 'Save and fetch replaces', self::trust_html(), 'Without a pair nothing is replaced.' );
		self::assertStringContainsString( 'name="action" value="ab_mcp_staging_code"', self::trust_html(), 'The field also on a site without a role.' );
		self::assertStringContainsString( 'Save and fetch pairs this site with the staging site the code names', self::trust_html(), 'H3: said before the click.' );

		// The click on A without any record (P1-H1): production, the pair by code, its key active, fetching begun.
		self::assertSame( 'redirect', self::saved_by_code( $post )[0] );
		self::assertSame( 'production', AB_MCP_Staging::role() );
		self::assertSame( array( AB_MCP_IT_Sites::url( 'b' ), 'code' ), self::pair_of_a() );
		$active = AB_MCP_Sync_Anchor::active();
		self::assertSame( array( $b['key']['key_id'], 'code' ), array( $active['key_id'] ?? null, $active['via'] ?? null ) );
		$print = AB_MCP_Sync_Anchor::pair_print();
		self::assertNotNull( $print );
		$said = self::outcome();
		self::assertSame( 'ab_mcp_sync_not_https', $said['code'], 'Fetching began, with the fetcher of the plugin (https only).' );
		self::assertStringStartsWith( 'This site is paired with the staging site ' . AB_MCP_IT_Sites::url( 'b' ) . '. ', $said['text'], 'H3: the result names the staging site of the code.' );
		self::assertStringNotContainsString( 'pairing code instead', $said['text'], 'MITTEL 2: over http no way back to the code.' );
		self::assertTrue( AB_MCP_Staging_Gate::site_exempt( AB_MCP_Staging_Gate::REQUIRE ), 'H3: a code that named this live site counts with require.' );

		// H4: a form shown before the pair stood saves nothing; the page says (a) and the way to open it again.
		self::assertSame( 'redirect', self::saved_by_code( $post )[0] );
		$said = self::outcome();
		self::assertSame( 'ab_mcp_sync_copy_shown', $said['code'] );
		self::assertStringContainsString( 'Save and fetch replaces the pair with the staging site ' . AB_MCP_IT_Sites::url( 'b' ), $said['text'] );
		self::assertStringContainsString( 'Open the page AlphaBridge → Staging again', $said['text'] );
		self::assertSame( $print, AB_MCP_Sync_Anchor::pair_print() );

		// (iii) and (v): a copy prepared here is withdrawn; the same code again writes nothing.
		self::assertIsArray( AB_MCP_Sync_Copy::prepare( $admin ) );
		self::assertNotNull( AB_MCP_Sync_Order::row_read( AB_MCP_Sync_Copy::OPTION_SECRET ) );
		self::assertSame( 'redirect', self::saved_by_code( array( 'shown' => self::shown_of( self::trust_html() ) ) + $post )[0] );
		self::assertNull( AB_MCP_Sync_Order::row_read( AB_MCP_Sync_Copy::OPTION_SECRET ), 'The preparation is withdrawn: no report couples later.' );
		self::assertSame( $active, AB_MCP_Sync_Anchor::active() );
		self::assertSame( $print, AB_MCP_Sync_Anchor::pair_print(), 'The same code: the print stays.' );

		// (ii) An old code (B renewed its key), A without a pair: saved, and fetching says key with its way (M6).
		$renewed = self::b(
			array(
				array( 'op' => 'key_replace' ),
				array(
					'op' => 'sync_key',
					'as' => 'key',
				),
				array(
					'op' => 'pairing_code',
					'as' => 'code',
				),
			)
		);
		self::live_a();
		$said = AB_MCP_Sync_Copy::save_code( $b['code'], $admin, self::fetcher() );
		self::refused( $said, 'ab_mcp_sync_pickup_key' );
		self::assertStringContainsString( 'Save and fetch', $said->get_error_message() );
		self::assertSame( array( AB_MCP_IT_Sites::url( 'b' ), 'code' ), self::pair_of_a(), 'M6: the saving stays.' );
		self::assertSame( $b['key']['key_id'], AB_MCP_Sync_Anchor::active()['key_id'] ?? null );

		// H3: a code that names no live site pairs as well, but its pair does not count with require.
		self::live_a();
		$fields = json_decode( (string) base64_decode( $b['code'] ), true );
		unset( $fields['live'] );
		$said = AB_MCP_Sync_Copy::save_code( self::code_of( $fields ), $admin, self::fetcher() );
		self::assertSame( array( AB_MCP_IT_Sites::url( 'b' ), 'code_unbound' ), self::pair_of_a() );
		self::assertFalse( AB_MCP_Staging_Gate::site_exempt( AB_MCP_Staging_Gate::REQUIRE ), 'Nothing bound the code to this site.' );
		self::assertTrue( AB_MCP_Staging_Gate::site_exempt( AB_MCP_Staging_Gate::ASK ) );
		self::assertStringStartsWith( 'This site is paired with the staging site ' . AB_MCP_IT_Sites::url( 'b' ) . '. ', is_wp_error( $said ) ? $said->get_error_message() : (string) $said );

		// (i) A paired with C, its key active: a failed write of the anchor leaves C as it was.
		self::live_a();
		$c = self::paired_with_c( 'https://c-staging.example.org' );
		self::assertStringContainsString( 'Save and fetch replaces the pair with the staging site https://c-staging.example.org', self::trust_html(), '(a) said before the click.' );
		$keep = static fn( $value, $old ) => $old;
		add_filter( 'pre_update_option_' . AB_MCP_Sync_Anchor::OPTION, $keep, 10, 2 );
		try {
			self::refused( AB_MCP_Sync_Copy::save_code( $renewed['code'], $admin, self::fetcher() ), 'ab_mcp_sync_anchor_write_failed' );
		} finally {
			remove_filter( 'pre_update_option_' . AB_MCP_Sync_Anchor::OPTION, $keep, 10 );
		}
		self::assertSame( array( 'https://c-staging.example.org', 'form' ), self::pair_of_a() );
		self::assertSame( $c, AB_MCP_Sync_Anchor::active()['key_id'] ?? null );
		self::assertFalse( AB_MCP_Sync_Anchor::retired( $c ) );
		// H1: fetching whose time runs out before a package of B is here is no receipt: undo(), C stays.
		$cut = new class( self::fetcher() ) {
			private $inner;
			private $cut = false;
			public function __construct( $inner ) {
				$this->inner = $inner;
			}
			public function get( $url, array $args = array() ) {
				if ( ! $this->cut && false !== strpos( (string) $url, '&chunk=' ) ) {
					$this->cut = true;
					return new WP_Error( 'http_request_failed', 'The part did not arrive.' );
				}
				return $this->inner->get( $url, $args );
			}
		};
		$t                         = 0.0;
		AB_MCP_Sync_Pickup::$clock = static function () use ( &$t ) {
			return $t += 30.0;
		};
		try {
			$said = AB_MCP_Sync_Copy::save_code( $renewed['code'], $admin, $cut );
		} finally {
			AB_MCP_Sync_Pickup::$clock = null;
		}
		self::refused( $said, 'ab_mcp_sync_copy_not_fetched' );
		self::assertStringStartsWith( 'Nothing was changed: this site stays paired with https://c-staging.example.org. ', $said->get_error_message() );
		self::assertStringContainsString( 'So the code of ' . AB_MCP_IT_Sites::url( 'b' ) . ' did not replace that pair', $said->get_error_message() );
		self::assertSame( array( 'https://c-staging.example.org', 'form' ), self::pair_of_a() );
		self::assertSame( $c, AB_MCP_Sync_Anchor::active()['key_id'] ?? null );
		self::assertFalse( AB_MCP_Sync_Anchor::retired( $c ) );
		self::b(
			array(
				array(
					'op'   => 'delete_option',
					'name' => AB_MCP_Sync_Order::OPTION_RATE,
				),
			)
		);
		// (i) Without a fault C is retired only once fetching with the new key went through.
		$watch = new class( self::fetcher(), $c ) {
			/** @var bool|null Whether C was retired at the first order. */
			public $retired = null;
			private $inner;
			private $key;
			public function __construct( $inner, string $key ) {
				$this->inner = $inner;
				$this->key   = $key;
			}
			public function get( $url, array $args = array() ) {
				if ( null === $this->retired ) {
					$this->retired = AB_MCP_Sync_Anchor::retired( $this->key );
				}
				return $this->inner->get( $url, $args );
			}
		};
		$said = AB_MCP_Sync_Copy::save_code( $renewed['code'], $admin, $watch );
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_code() . ': ' . $said->get_error_message() : '' );
		self::assertFalse( $watch->retired, 'C was not retired while fetching ran.' );
		self::assertTrue( AB_MCP_Sync_Anchor::retired( $c ), 'After fetching went through, C is retired.' );
		self::assertSame( array( AB_MCP_IT_Sites::url( 'b' ), 'code' ), self::pair_of_a() );
		self::assertSame( $renewed['key']['key_id'], AB_MCP_Sync_Anchor::active()['key_id'] ?? null );

		// (ii) An old code where A is paired with C: fetching says key, undo(), C stays, the page says so.
		self::b( array( array( 'op' => 'key_replace' ) ) );
		self::live_a();
		$c    = self::paired_with_c( 'https://c-staging.example.org' );
		$said = AB_MCP_Sync_Copy::save_code( $renewed['code'], $admin, self::fetcher() );
		self::refused( $said, 'ab_mcp_sync_pickup_key' );
		self::assertStringStartsWith( 'Nothing was changed: this site stays paired with https://c-staging.example.org. ', $said->get_error_message() );
		self::assertStringContainsString( 'Save and fetch', $said->get_error_message(), 'With the way of the fetching.' );
		self::assertStringContainsString( 'paste the code again on the page AlphaBridge → Staging and click Save and fetch', $said->get_error_message(), 'MITTEL 1: after undo() the way is the code again.' );
		self::assertSame( array( 'https://c-staging.example.org', 'form' ), self::pair_of_a() );
		self::assertSame( $c, AB_MCP_Sync_Anchor::active()['key_id'] ?? null );
		self::assertFalse( AB_MCP_Sync_Anchor::retired( $c ) );

		// MITTEL 2: through the handler (the fetcher of the plugin asks over https only) a pair is not replaced by an http:// staging site.
		delete_option( AB_MCP_Sync_Pickup::OPTION );
		self::assertSame( 'redirect', self::saved_by_code( array( 'shown' => self::shown_of( self::trust_html() ) ) + array( 'pairing_code' => $renewed['code'] ) + $post )[0] );
		$said = self::outcome();
		self::assertSame( 'ab_mcp_sync_not_https', $said['code'] );
		self::assertStringStartsWith( 'Nothing was changed: this site stays paired with https://c-staging.example.org. ', $said['text'] );
		self::assertStringNotContainsString( 'pairing code instead', $said['text'] );
		self::assertNull( AB_MCP_IT_Sites::option_row( 'a', AB_MCP_Sync_Pickup::OPTION ), 'Fetching did not begin.' );
		self::assertSame( array( 'https://c-staging.example.org', 'form' ), self::pair_of_a() );

		// H2 and Weg A: where undo() cannot take next away (the anchor refuses writes once fetching began), the page
		// says the state is unclear, with the way: nothing is retired or withdrawn, and an anchor that holds stays.
		self::live_a();
		$first = self::b(
			array(
				array(
					'op' => 'pairing_code',
					'as' => 'code',
				),
			)
		);
		AB_MCP_Sync_Copy::save_code( $first['code'], $admin, self::fetcher() );
		self::assertSame( array( AB_MCP_IT_Sites::url( 'b' ), 'code' ), self::pair_of_a() );
		$old  = AB_MCP_Sync_Anchor::active()['key_id'] ?? null;
		$next = self::b(
			array(
				array( 'op' => 'key_replace' ),
				array(
					'op' => 'sync_key',
					'as' => 'key',
				),
				array(
					'op' => 'pairing_code',
					'as' => 'code',
				),
			)
		);
		$breaks = new class() {
			public function get( $url, array $args = array() ) {
				add_filter( 'pre_update_option_' . AB_MCP_Sync_Anchor::OPTION, array( $this, 'keep' ), 10, 2 );
				return new WP_Error( 'http_request_failed', 'B did not answer.' );
			}
			public function keep( $value, $old ) {
				return $old;
			}
		};
		try {
			$said = AB_MCP_Sync_Copy::save_code( $next['code'], $admin, $breaks );
		} finally {
			remove_filter( 'pre_update_option_' . AB_MCP_Sync_Anchor::OPTION, array( $breaks, 'keep' ), 10 );
		}
		self::unclear( $said, array( (string) $old, $next['key']['key_id'] ) );
	}

	/**
	 * E-8 (Weg A of the fix of K5): where the change of a pair by a code did
	 * not go through and its undo is not read back in full, nothing is
	 * retired: (a) undo() cannot put back the pair with C (the write of the
	 * settings refused once fetching began), (b) the stand before the change
	 * does not read once. The page says the state is unclear, with the way.
	 *
	 * @param string $case a or b.
	 */
	#[DataProvider( 'not_back' )]
	public function testAChangeNotTakenBackForSureRetiresNoKey( string $case ): void {
		$b             = self::staging_b();
		$this->docroot = $_SERVER['DOCUMENT_ROOT'] ?? null;
		self::live_a();
		$c      = self::paired_with_c( 'https://c-staging.example.org' );
		$breaks = new class( 'a' === $case ) {
			private $keep;
			public function __construct( bool $keep ) {
				$this->keep = $keep;
			}
			public function get( $url, array $args = array() ) {
				if ( $this->keep ) {
					add_filter( 'pre_update_option_' . AB_MCP_Settings::OPT_OPTIONS, array( $this, 'keep' ), 10, 2 );
				}
				return new WP_Error( 'http_request_failed', 'B did not answer.' );
			}
			public function keep( $value, $old ) {
				return $old;
			}
		};
		// (b): the second read of the anchor past every cache in save_code() is the stand before the change.
		$reads = 0;
		$once  = static function ( $query ) use ( &$reads, $case ) {
			$read = 0 === stripos( ltrim( (string) $query ), 'SELECT' ) && false !== strpos( (string) $query, "option_name = '" . AB_MCP_Sync_Anchor::OPTION . "'" ) && false === stripos( (string) $query, 'LIMIT' );
			return 'b' === $case && $read && $reads < 2 && 2 === ++$reads ? 'SELECT option_value FROM ab_mcp_no_table' : $query;
		};
		add_filter( 'query', $once );
		try {
			$said = AB_MCP_Sync_Copy::save_code( $b['code'], self::admin(), $breaks );
		} finally {
			remove_filter( 'query', $once );
			remove_filter( 'pre_update_option_' . AB_MCP_Settings::OPT_OPTIONS, array( $breaks, 'keep' ), 10 );
		}
		self::assertSame( 'b' === $case ? 2 : 0, $reads, 'The read that fails is the stand before the change.' );
		self::unclear( $said, array( $c, $b['key']['key_id'] ) );
		$held = AB_MCP_Sync_Anchor::active( AB_MCP_Sync_Anchor::stand() );
		self::assertSame( 'a' === $case ? $b['key']['key_id'] : $c, $held['key_id'] ?? null, 'An anchor holds for the pair stored (red before: none or the key of the code retired).' );
	}

	/** @return array<string,array{0:string}> */
	public static function not_back(): array {
		return array(
			'(a) the pair with C not put back' => array( 'a' ),
			'(b) the stand before does not read' => array( 'b' ),
		);
	}

	/** The page says the state is unclear, with the way; none of the keys is retired, and an anchor holds. */
	private static function unclear( $said, array $keys ): void {
		self::refused( $said, 'ab_mcp_sync_copy_undo' );
		foreach ( $keys as $key ) {
			self::assertFalse( AB_MCP_Sync_Anchor::retired( $key ), 'Weg A: nothing is retired on a stand not read back for sure.' );
		}
		self::assertNotNull( AB_MCP_Sync_Anchor::active( AB_MCP_Sync_Anchor::stand() ), 'Weg A: an anchor that holds stays.' );
		self::assertStringNotContainsString( 'Nothing was changed', $said->get_error_message() );
		self::assertStringContainsString( 'unclear', $said->get_error_message() );
		self::assertStringContainsString( 'on the staging site ' . AB_MCP_IT_Sites::url( 'b' ) . ', click «Renew the key»', $said->get_error_message() );
	}

	/**
	 * Rotfall 1 of «the list of retired keys reads safely»: a list that does
	 * not read is unclear, never empty, whether the database fails on the
	 * read, the row holds an empty value or a value that is no list. A key
	 * retired here is not accepted then, with the sentence and its way;
	 * retire() writes nothing and says false; the anchor stays as it is, a
	 * waiting next part with it (A1 of Prüfstelle 1). Once the list reads
	 * again, no revocation is lost. Without this a replaced key could bring
	 * packages in again after a fault of the database.
	 */
	public function testAListOfRetiredKeysThatDoesNotReadIsUnclearAndChangesNothing(): void {
		global $wpdb;
		$url = 'https://c-staging.example.org';
		$one = self::made_key( $url );
		$two = self::made_key( $url );
		self::assertIsArray( AB_MCP_Staging::save( 'production', $url, 'staging', self::admin(), 'form' ) );
		self::anchor( self::code_of( $one ) );
		self::anchor( self::code_of( $two ) );
		self::assertTrue( AB_MCP_Sync_Anchor::retired( $one['key_id'] ), 'The second key replaced the first.' );
		// A next part waiting beside the active second key, as the report of a copy leaves it after (a).
		$three = self::made_key( $url );
		self::assertSame( $two['key_id'], AB_MCP_Sync_Anchor::confirm_from_copy( $three, $url, self::admin() ) );
		$list   = AB_MCP_IT_Sites::option_row( 'a', AB_MCP_Sync_Anchor::OPTION_RETIRED )['option_value'];
		$anchor = AB_MCP_IT_Sites::option_row( 'a', AB_MCP_Sync_Anchor::OPTION )['option_value'];
		$break  = static fn( $query ) => 0 === stripos( ltrim( (string) $query ), 'SELECT' ) && false !== strpos( (string) $query, "'" . AB_MCP_Sync_Anchor::OPTION_RETIRED . "'" ) ? 'SELECT option_value FROM ab_mcp_no_table' : $query;
		$faults = array(
			'the database fails on the read' => null,
			'the row holds an empty value'   => '',
			'the row holds no list'          => serialize( 'no list' ),
		);
		foreach ( $faults as $fault => $value ) {
			if ( null === $value ) {
				add_filter( 'query', $break );
			} else {
				$wpdb->update( $wpdb->options, array( 'option_value' => $value ), array( 'option_name' => AB_MCP_Sync_Anchor::OPTION_RETIRED ) );
			}
			wp_cache_delete( AB_MCP_Sync_Anchor::OPTION_RETIRED, 'options' );
			try {
				$refused = AB_MCP_Sync_Anchor::prepare_from_code( self::code_of( $one ), self::admin() );
				self::refused( $refused, 'ab_mcp_sync_anchor_retired_unclear' );
				self::refused( AB_MCP_Sync_Anchor::check_code( self::code_of( $one ) ), 'ab_mcp_sync_anchor_retired_unclear' );
				self::assertFalse( AB_MCP_Sync_Anchor::retire( 'another key' ), $fault . ': retire() says it.' );
				self::assertFalse( AB_MCP_Sync_Anchor::settle(), $fault . ': next is not brought to its end on an unclear list (A1).' );
				self::assertNull( AB_MCP_Sync_Anchor::active( AB_MCP_Sync_Anchor::stand() ), $fault . ': no part holds while it is unclear.' );
			} finally {
				remove_filter( 'query', $break );
			}
			self::assertStringContainsString( 'the option ' . AB_MCP_Sync_Anchor::OPTION_RETIRED, $refused->get_error_message(), $fault );
			self::assertStringContainsString( 'Try again later on the page AlphaBridge → Staging; if it stays so, ask the host', $refused->get_error_message(), $fault . ': B2, the way.' );
			self::assertSame( array( 'error', $refused->get_error_message() ), AB_MCP_Admin::trust_notices()['staging_trust_sync_anchor_retired_unclear'] ?? null, 'The page shows it.' );
			self::assertSame( $value ?? $list, AB_MCP_IT_Sites::option_row( 'a', AB_MCP_Sync_Anchor::OPTION_RETIRED )['option_value'], $fault . ': the list is not written.' );
			self::assertSame( $anchor, AB_MCP_IT_Sites::option_row( 'a', AB_MCP_Sync_Anchor::OPTION )['option_value'], $fault . ': the anchor stays, next with it.' );
			$wpdb->update( $wpdb->options, array( 'option_value' => $list ), array( 'option_name' => AB_MCP_Sync_Anchor::OPTION_RETIRED ) );
			wp_cache_delete( AB_MCP_Sync_Anchor::OPTION_RETIRED, 'options' );
		}
		// The list reads again: next comes to its end, and no revocation was lost.
		self::assertSame( $three['key_id'], AB_MCP_Sync_Anchor::settle()['active']['key_id'] ?? null );
		self::assertTrue( AB_MCP_Sync_Anchor::retired( $one['key_id'] ) );
		self::assertTrue( AB_MCP_Sync_Anchor::retired( $two['key_id'] ) );
	}

	/**
	 * Rotfall 2: a filter on the option of the retired keys (a plugin) that
	 * leaves a retired key out of the list frees it not, and a new
	 * revocation keeps the ones before: the list is read past every cache
	 * and filter. Without this a plugin could switch a replaced key on again.
	 */
	public function testAFilterThatLeavesARetiredKeyOutFreesItNot(): void {
		$url = 'https://c-staging.example.org';
		$one = self::made_key( $url );
		$two = self::made_key( $url );
		self::assertIsArray( AB_MCP_Staging::save( 'production', $url, 'staging', self::admin(), 'form' ) );
		self::anchor( self::code_of( $one ) );
		self::anchor( self::code_of( $two ) );
		$hash = hash( 'sha256', $one['key_id'] );
		$hide = static fn( $list ) => array_values( array_diff( is_array( $list ) ? $list : array(), array( $hash ) ) );
		add_filter( 'option_' . AB_MCP_Sync_Anchor::OPTION_RETIRED, $hide );
		try {
			self::assertSame( array(), get_option( AB_MCP_Sync_Anchor::OPTION_RETIRED ), 'The filter leaves the first key out.' );
			self::assertTrue( AB_MCP_Sync_Anchor::retired( $one['key_id'] ) );
			self::refused( AB_MCP_Sync_Anchor::prepare_from_code( self::code_of( $one ), self::admin() ), 'ab_mcp_sync_anchor_retired' );
			self::refused( AB_MCP_Sync_Anchor::check_code( self::code_of( $one ) ), 'ab_mcp_sync_anchor_retired' );
			self::assertTrue( AB_MCP_Sync_Anchor::retire( 'a third key' ) );
		} finally {
			remove_filter( 'option_' . AB_MCP_Sync_Anchor::OPTION_RETIRED, $hide );
		}
		self::assertSame( array( $hash, hash( 'sha256', 'a third key' ) ), maybe_unserialize( AB_MCP_IT_Sites::option_row( 'a', AB_MCP_Sync_Anchor::OPTION_RETIRED )['option_value'] ), 'The new revocation keeps the one before.' );
		self::assertSame( $two['key_id'], AB_MCP_Sync_Anchor::active()['key_id'] ?? null );
	}

	/**
	 * A3 of Codex at the end of the branch: a second writer changes the row
	 * of the retired keys between the read and the write of retire() (a
	 * lock that ran out). retire() writes only where the row is still the
	 * one it read: it says false, and the revocation of the other writer
	 * stays; a new call keeps both. Without this a revocation could be
	 * lost, and its key confirmed again.
	 */
	public function testARevocationWrittenBetweenTheReadAndTheWriteStays(): void {
		global $wpdb;
		$url = 'https://c-staging.example.org';
		$one = self::made_key( $url );
		$two = self::made_key( $url );
		self::assertIsArray( AB_MCP_Staging::save( 'production', $url, 'staging', self::admin(), 'form' ) );
		self::anchor( self::code_of( $one ) );
		self::anchor( self::code_of( $two ) );
		$first  = hash( 'sha256', $one['key_id'] );
		$other  = hash( 'sha256', 'the key the other writer retired' );
		self::assertNotAutoloaded( AB_MCP_IT_Sites::option_row( 'a', AB_MCP_Sync_Anchor::OPTION_RETIRED ), 'The list of retired keys' );
		self::assertSame( array( $first ), get_option( AB_MCP_Sync_Anchor::OPTION_RETIRED ), 'Read once through the cache of the option.' );
		$writes = 0;
		$second = static function ( $query ) use ( &$second, &$writes, $wpdb, $first, $other ) {
			if ( 1 === preg_match( '/\A\s*(UPDATE|INSERT)\b/i', (string) $query ) && false !== strpos( (string) $query, "'" . AB_MCP_Sync_Anchor::OPTION_RETIRED . "'" ) ) {
				++$writes;
				remove_filter( 'query', $second );
				$wpdb->update( $wpdb->options, array( 'option_value' => serialize( array( $first, $other ) ) ), array( 'option_name' => AB_MCP_Sync_Anchor::OPTION_RETIRED ) );
			}
			return $query;
		};
		add_filter( 'query', $second );
		try {
			$retired = AB_MCP_Sync_Anchor::retire( 'a third key' );
		} finally {
			remove_filter( 'query', $second );
		}
		self::assertSame( 1, $writes, 'The other writer came in between.' );
		self::assertSame( array( $first, $other ), maybe_unserialize( AB_MCP_IT_Sites::option_row( 'a', AB_MCP_Sync_Anchor::OPTION_RETIRED )['option_value'] ), 'The revocation of the other writer stays.' );
		self::assertFalse( $retired, 'retire() says it did not keep the key.' );
		self::assertTrue( AB_MCP_Sync_Anchor::retired( 'the key the other writer retired' ) );
		self::assertTrue( AB_MCP_Sync_Anchor::retire( 'a third key' ), 'Again: on the row as it is now.' );
		self::assertSame( array( $first, $other, hash( 'sha256', 'a third key' ) ), get_option( AB_MCP_Sync_Anchor::OPTION_RETIRED ), 'All three, and the cache of the option forgotten.' );
	}

	/**
	 * A4 of Codex at the end of the branch: while a next part waits beside
	 * the active one at the same address, only the read of the list for
	 * next fails. active() reads no part then (the old one is not read in
	 * its place), and the manifest check refuses with its way; once the
	 * list reads again, next holds. Without this a package signed with the
	 * key next replaces could be read in a moment the database stumbles.
	 */
	public function testWhereOnlyTheReadForTheNextPartFailsNoPartHolds(): void {
		$b = self::staging_b();
		self::production_a();
		self::anchor( $b['code'] );
		$old     = self::signed_by_b();
		$new     = self::b(
			array(
				array( 'op' => 'key_replace' ),
				array(
					'op' => 'sync_key',
					'as' => 'key',
				),
			)
		)['key'];
		$partner = AB_MCP_Staging::record()['pair']['partner_url'];
		self::assertSame( $b['key']['key_id'], AB_MCP_Sync_Anchor::confirm_from_copy( $new, $partner, self::admin() ), 'next beside the active key, at the same address.' );
		self::assertSame( $new['key_id'], AB_MCP_Sync_Anchor::active()['key_id'] ?? null, 'next holds first.' );
		$reads = 0;
		$first = static function ( $query ) use ( &$reads ) {
			return 0 === stripos( ltrim( (string) $query ), 'SELECT' ) && false !== strpos( (string) $query, "'" . AB_MCP_Sync_Anchor::OPTION_RETIRED . "'" ) && 1 === ++$reads ? 'SELECT option_value FROM ab_mcp_no_table' : $query;
		};
		add_filter( 'query', $first );
		try {
			$active = AB_MCP_Sync_Anchor::active();
		} finally {
			remove_filter( 'query', $first );
		}
		self::assertNull( $active, 'Unclear for next: no part, least of all the old one.' );
		self::assertSame( 1, $reads, 'Only the read for next, which failed: the old part is not read in its place.' );
		$reads = 0;
		add_filter( 'query', $first );
		try {
			$refused = self::verify_on_a( $old );
		} finally {
			remove_filter( 'query', $first );
		}
		self::refused( $refused, 'ab_mcp_sync_manifest_no_anchor' );
		self::assertStringContainsString( 'AlphaBridge → Staging', $refused->get_error_message() );
		self::assertSame( $new['key_id'], AB_MCP_Sync_Anchor::active()['key_id'] ?? null, 'The list reads again: next holds.' );
		self::refused( self::verify_on_a( $old ), 'ab_mcp_sync_manifest_key' );
	}

	/** A key of a staging site at an address, as its pairing code names it (no live site). */
	private static function made_key( string $url ): array {
		$public = random_bytes( 32 );
		return array(
			'format'     => AB_MCP_Sync_Key::FORMAT,
			'site'       => $url,
			'source_id'  => bin2hex( random_bytes( 16 ) ),
			'key_id'     => AB_MCP_Sync_Key::key_id( $public ),
			'public_key' => AB_MCP_Sync_Key::to_base64( $public ),
		);
	}

	/** The pair and the key the form «Save and fetch» carries (H4). */
	private static function shown_of( string $html ): string {
		self::assertSame( 1, preg_match( '/<input type="hidden" name="shown" value="([a-z0-9]*)">/', $html, $m ), 'The form carries what it shows.' );
		return $m[1];
	}

	/** A reset, with write access on (the pickup fetches only so on a live site). */
	private static function live_a(): void {
		AB_MCP_IT_Sites::reset( 'a' );
		wp_set_current_user( self::admin() );
		AB_MCP_Settings::set( AB_MCP_Site_Mode::KEY, AB_MCP_Site_Mode::FULL );
		// The store of A, where the pickup keeps what it fetched (as the
		// tests of the pickup set it).
		$_SERVER['DOCUMENT_ROOT'] = AB_MCP_IT_Sites::docroot( 'a' );
		\AB_MCP_Protected_Store::forget();
		\AB_MCP_Sync_Schema::forget();
		self::assertIsArray( \AB_MCP_Sync_Schema::install() );
		// B counts six orders a minute; each case orders anew.
		self::b(
			array(
				array(
					'op'   => 'delete_option',
					'name' => AB_MCP_Sync_Order::OPTION_RATE,
				),
			)
		);
	}

	/** The fetcher of the tests, as the pickup takes it. */
	private static function fetcher(): SyncPickupTestFetcher {
		return new SyncPickupTestFetcher();
	}

	/** A pairing code in the one spelling pairing_code() writes. */
	private static function code_of( array $fields ): string {
		return base64_encode( (string) wp_json_encode( $fields, JSON_UNESCAPED_SLASHES ) );
	}

	/** A paired with a staging site C, its key confirmed by a person: the key id. */
	private static function paired_with_c( string $url ): string {
		$key   = self::made_key( $url );
		$saved = AB_MCP_Staging::save( 'production', $url, 'staging', self::admin(), 'form' );
		self::assertIsArray( $saved, is_wp_error( $saved ) ? $saved->get_error_message() : '' );
		self::anchor( self::code_of( $key ) );
		return $key['key_id'];
	}

	/** The pair of A as stored: address and source; empty without one. */
	private static function pair_of_a(): array {
		$pair = AB_MCP_Staging::record()['pair'];
		return null === $pair ? array() : array( $pair['partner_url'], $pair['source'] );
	}

	/** The key section of the page on A. */
	private static function trust_html(): string {
		$method = new ReflectionMethod( AB_MCP_Admin::class, 'staging_trust_html' );
		return (string) $method->invoke( new AB_MCP_Admin() );
	}

	/** What the page keeps for the person, once. */
	private static function outcome(): array {
		$key  = AB_MCP_Transfer::OUTCOME . get_current_user_id();
		$kept = get_transient( $key );
		delete_transient( $key );
		self::assertIsArray( $kept, 'The page keeps an outcome.' );
		return $kept;
	}

	/** The form «Save and fetch» sent to its handler: how it ended (die or redirect) and with what. */
	private static function saved_by_code( array $post, string $method = 'POST' ): array {
		$die      = static fn() => static function ( $message ) {
			throw new RuntimeException( 'die:' . ( is_wp_error( $message ) ? $message->get_error_message() : (string) $message ) );
		};
		$redirect = static function ( $location ) {
			throw new RuntimeException( 'redirect:' . (string) $location );
		};
		$before = $_SERVER['REQUEST_METHOD'] ?? null;
		add_filter( 'wp_die_handler', $die );
		add_filter( 'wp_redirect', $redirect );
		$_SERVER['REQUEST_METHOD'] = $method;
		$_POST                     = $post;
		$_REQUEST                  = $post;
		try {
			( new AB_MCP_Admin() )->handle_staging_code();
		} catch ( RuntimeException $e ) {
			return explode( ':', $e->getMessage(), 2 );
		} finally {
			remove_filter( 'wp_die_handler', $die );
			remove_filter( 'wp_redirect', $redirect );
			$_POST    = array();
			$_REQUEST = array();
			if ( null === $before ) {
				unset( $_SERVER['REQUEST_METHOD'] );
			} else {
				$_SERVER['REQUEST_METHOD'] = $before;
			}
		}
		self::fail( 'The handler ended without dying or a redirect.' );
	}
}
