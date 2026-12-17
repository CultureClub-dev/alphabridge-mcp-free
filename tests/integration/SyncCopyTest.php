<?php
/**
 * The staging copy on the live site (part K1a of «Einrichtung»,
 * AB_MCP_Sync_Copy): the handler «Make a staging copy» and the route
 * alphabridge/v1/staging-copy of A, in this process.
 *
 * T-2 (rule 4 and the binding): over the route, without a preparation; with
 * one field changed each (to, from, source_id, key_id, public_key, tag); the
 * mac of an answer as the mac of a report; the own address as from; a live
 * site whose row home is not the origin though home_url() names it: each
 * word for word as a route WordPress does not know, the options table
 * unchanged. Past its end: the same, and the secret goes (H2). Preparing as
 * a GET, without the right, with a wrong nonce, with a token: no secret; on
 * a confirmed staging site (N2) and with the foreign row home (same_db): no
 * secret, the role as it was. The evidence in the same test: the unchanged
 * report is taken (ok with its mac, the receipt, the secret gone, read past
 * every cache); the same header again gives the same answer byte for byte,
 * another header with the same tag used with the proof. Multisite is not
 * run here (the suite has no network beside A and B).
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_Admin;
use AB_MCP_Auth;
use AB_MCP_IT_Sites;
use AB_MCP_Staging;
use AB_MCP_Sync_Key;
use AB_MCP_Sync_Order;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;

final class SyncCopyTest extends TestCase {

	private const SECRET = 'ab_mcp_sync_copy';

	private const DONE = 'ab_mcp_sync_copy_done';

	protected function setUp(): void {
		AB_MCP_IT_Sites::reset( 'a' );
		wp_set_current_user( (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'] );
	}

	public static function tearDownAfterClass(): void {
		AB_MCP_IT_Sites::reset( 'a' );
	}

	public function testOnlyTheUnchangedReportOfAPreparedCopyIsTakenAndEveryOtherIsAnUnknownRoute(): void {
		$no = self::no_route();

		// Preparing only from the handler, as the person who clicked.
		$nonce = wp_create_nonce( 'ab_mcp_staging_copy' );
		$admin = get_current_user_id();
		$none  = static function ( string $case, array $ended, string $how ): void {
			self::assertSame( $how, $ended[0], $case . ': ' . implode( ':', $ended ) );
			self::assertNull( AB_MCP_Sync_Order::row_read( self::SECRET ), $case . ': no secret.' );
		};
		$editor = wp_insert_user(
			array(
				'user_login' => 'redaktion-k1a',
				'user_pass'  => wp_generate_password(),
				'role'       => 'editor',
			)
		);
		self::assertIsInt( $editor );
		wp_set_current_user( $editor );
		$none( 'without the right', self::clicked( array( '_wpnonce' => wp_create_nonce( 'ab_mcp_staging_copy' ) ) ), 'die' );
		wp_set_current_user( $admin );
		$none( 'as a GET', self::clicked( array( '_wpnonce' => $nonce ), 'GET' ), 'die' );
		$none( 'a wrong nonce', self::clicked( array( '_wpnonce' => wp_create_nonce( 'ab_mcp_staging_anchor' ) ) ), 'die' );
		$token = new ReflectionProperty( AB_MCP_Auth::class, 'current_token_hash' );
		$token->setValue( null, str_repeat( 'd', 64 ) );
		try {
			$none( 'with a token', self::clicked( array( '_wpnonce' => $nonce ) ), 'redirect' );
		} finally {
			$token->setValue( null, '' );
		}
		self::assertIsArray( AB_MCP_Staging::save( 'staging', '', null, $admin, 'form' ) );
		$none( 'a confirmed staging site (N2)', self::clicked( array( '_wpnonce' => $nonce ) ), 'redirect' );
		self::assertSame( 'staging', AB_MCP_Staging::role(), 'N2: the role stays.' );
		self::assertIsArray( AB_MCP_Staging::save( 'unconfirmed', '', null, $admin, 'form' ) );
		self::foreign_home(
			static function () use ( $none, $nonce ): void {
				$none( 'the row home foreign (same_db)', self::clicked( array( '_wpnonce' => $nonce ) ), 'redirect' );
			}
		);

		// Without a preparation.
		self::assertSame( array( 404, $no ), array_slice( self::report( self::claim( random_bytes( 32 ) ) ), 0, 2 ), 'without a preparation' );

		// The click: the role production confirmed, the secret stored.
		self::assertSame( 'redirect', self::clicked( array( '_wpnonce' => $nonce ) )[0] );
		self::assertSame( 'production', AB_MCP_Staging::role() );
		$key = self::key();

		$copy   = self::keypair();
		$cases  = array(
			'to'         => self::claim( $key, $copy, array( 'to' => 'https://andere-site.example' ) ),
			'from'       => self::claim( $key, $copy, array( 'from' => 'https://dritte-site.example' ) ),
			'source_id'  => self::claim( $key, $copy, array( 'source_id' => bin2hex( random_bytes( 16 ) ) ) ),
			'key_id'     => self::claim( $key, $copy, array( 'key_id' => bin2hex( random_bytes( 16 ) ) ) ),
			'public_key' => self::claim( $key, $copy, self::keypair() ),
			'tag'        => self::claim( $key, $copy, array( 'tag' => hash( 'sha256', 'x' ) ) ),
			'own address' => self::claim( $key, array( 'from' => self::live() ) + $copy ),
			'no https'   => self::claim( $key, array( 'from' => 'http://kopie.example' ) + $copy ),
		);
		$valid  = self::claim( $key, $copy );
		$answer = hash_hmac( 'sha256', 'ab-copy/1|answer|ok|' . hash( 'sha256', $valid ), $key );
		$cases['mac of an answer'] = self::claim( $key, $copy, array( 'mac' => $answer ) );
		$before = self::table();
		foreach ( $cases as $case => $header ) {
			self::assertSame( array( 404, $no ), array_slice( self::report( $header ), 0, 2 ), $case );
			self::assertSame( $before, self::table(), $case . ': the options table unchanged.' );
		}
		self::assertSame( array( 404, $no ), array_slice( self::report( $valid, array( 'x' => '1' ) ), 0, 2 ), 'another parameter' );
		self::foreign_home(
			function () use ( $valid, $no ): void {
				$foreign = self::table();
				self::assertSame( array( 404, $no ), array_slice( self::report( $valid ), 0, 2 ), 'the row home is not the origin' );
				self::assertSame( $foreign, self::table(), 'the row home: the options table unchanged.' );
			}
		);

		// The evidence: the unchanged report is taken.
		$ok = self::report( $valid );
		self::assertSame( 200, $ok[0], wp_json_encode( $ok[1] ) );
		self::assertSame( 'ok', $ok[1]['result'] );
		self::assertSame( hash( 'sha256', $valid ), $ok[1]['claim'] );
		self::assertTrue( hash_equals( $answer, (string) $ok[1]['mac'] ), 'The answer is bound to the report.' );
		self::assertNull( AB_MCP_Sync_Order::row_read( self::SECRET ), 'The secret is gone, read past every cache.' );
		self::assertIsString( AB_MCP_Sync_Order::row_read( self::DONE ), 'The receipt stands.' );
		self::assertSame( $ok, self::report( $valid ), 'The same header: the same answer, byte for byte.' );
		$other = self::claim( $key, self::keypair() );
		$used  = self::report( $other );
		self::assertSame( 200, $used[0] );
		self::assertSame( 'used', $used[1]['result'] );
		self::assertSame( hash_hmac( 'sha256', 'ab-copy/1|answer|used|' . self::live(), $key ), $used[1]['mac'] );

		// Past its end: silence, and the secret goes with the first request.
		self::assertSame( 'redirect', self::clicked( array( '_wpnonce' => $nonce ) )[0] );
		self::assertNull( AB_MCP_Sync_Order::row_read( self::DONE ), 'A new preparation: the old receipt is gone.' );
		$key   = self::key();
		$row   = get_option( self::SECRET );
		$row['until'] = time() - 1;
		AB_MCP_Sync_Key::store_secret( self::SECRET, $row );
		self::assertSame( array( 404, $no ), array_slice( self::report( self::claim( $key, self::keypair() ) ), 0, 2 ), 'past its end' );
		self::assertNull( AB_MCP_Sync_Order::row_read( self::SECRET ), 'past its end: the secret is gone.' );
	}

	/* ------------------------------------------------------------ helpers */

	/** The address of A as the report names it. */
	private static function live(): string {
		return AB_MCP_Sync_Key::site_form( AB_MCP_IT_Sites::url( 'a' ) );
	}

	/** The 32 bytes A stored, read past every cache. */
	private static function key(): string {
		$row = maybe_unserialize( (string) AB_MCP_Sync_Order::row_read( self::SECRET ) );
		self::assertIsArray( $row, 'The secret is stored.' );
		return (string) hex2bin( $row['secret'] );
	}

	/** A key of a copy: source_id, key_id, public_key. */
	private static function keypair(): array {
		$public = random_bytes( 32 );
		return array(
			'source_id'  => bin2hex( random_bytes( 16 ) ),
			'key_id'     => AB_MCP_Sync_Key::key_id( $public ),
			'public_key' => AB_MCP_Sync_Key::to_base64( $public ),
		);
	}

	/** The header of a report as a copy writes it; $over changes fields after the mac. */
	private static function claim( string $key, array $fields = array(), array $over = array() ): string {
		$data = array_merge(
			array(
				'format' => 'ab-copy/1',
				'to'     => self::live(),
				'from'   => 'https://kopie.example',
			),
			$fields + self::keypair()
		);
		$data = array(
			'format'     => $data['format'],
			'to'         => $data['to'],
			'from'       => $data['from'],
			'source_id'  => $data['source_id'],
			'key_id'     => $data['key_id'],
			'public_key' => $data['public_key'],
		);
		$data['tag'] = hash_hmac( 'sha256', 'ab-copy/1|tag|' . $data['to'], $key );
		$data['mac'] = hash_hmac( 'sha256', 'ab-copy/1|claim|' . implode( '|', $data ), $key );
		return base64_encode( (string) wp_json_encode( array_merge( $data, $over ), JSON_UNESCAPED_SLASHES ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- the header.
	}

	/** GET the route of A with the header: status, data, body. */
	private static function report( string $header, array $query = array() ): array {
		$request = new \WP_REST_Request( 'GET', '/alphabridge/v1/staging-copy' );
		$request->set_header( 'X-AlphaBridge-Copy', $header );
		$request->set_query_params( $query );
		$response = rest_do_request( $request );
		$data     = rest_get_server()->response_to_data( $response, false );
		return array( $response->get_status(), $data, wp_json_encode( $data ) );
	}

	/** What WordPress answers for a route it does not know, read on A. */
	private static function no_route(): array {
		$response = rest_do_request( new \WP_REST_Request( 'GET', '/alphabridge/v1/staging-nowhere' ) );
		return rest_get_server()->response_to_data( $response, false );
	}

	/** Every row of the options table of A. */
	private static function table(): array {
		global $wpdb;
		return $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} ORDER BY option_name", ARRAY_N ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the test reads the table.
	}

	/** Run with the row home of A foreign while home_url() (WP_HOME) still names A. */
	private static function foreign_home( callable $run ): void {
		global $wpdb;
		$home = (string) $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'home'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->update( $wpdb->options, array( 'option_value' => 'https://fremde-site.example' ), array( 'option_name' => 'home' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		try {
			self::assertSame( self::live(), AB_MCP_Sync_Key::site_form( home_url() ) );
			$run();
		} finally {
			$wpdb->update( $wpdb->options, array( 'option_value' => $home ), array( 'option_name' => 'home' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}

	/** The form sent to its handler: how it ended (die or redirect) and with what. */
	private static function clicked( array $post, string $method = 'POST' ): array {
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
			( new AB_MCP_Admin() )->handle_staging_copy();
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
