<?php
/**
 * The staging copy served from its live site (R1), with two WordPress sites:
 * a person on A shares B, a visitor of B comes in with the password over
 * HTTP and is out again once A made B private (AB_MCP_Sync_Pickup::
 * ask_board(), AB_MCP_Sync_Order, AB_MCP_Copy_Board). The order goes to B
 * through the test fetcher of the pickup: B's route in a process of B,
 * which asks A back over HTTP.
 *
 * No assertion hands a password to PHPUnit: a failure would print it.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Process;
use AB_MCP_IT_Sites;
use AB_MCP_Preview_Protection as Preview;
use AB_MCP_Settings;
use AB_MCP_Sync_Anchor;
use AB_MCP_Sync_Key;
use AB_MCP_Sync_Pickup;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/class-sync-pickup-test-fetcher.php';

final class SyncCopyBoardTest extends TestCase {
	use SyncMediaHelpers {
		tearDown as private clear;
	}

	protected function tearDown(): void {
		$this->clear();
		// The loader is a file of B, which reset() leaves.
		AB_MCP_IT_Sites::reset( 'b' );
		$gone = AB_MCP_IT_Process::calls(
			'b',
			array(
				'calls' => array(
					array(
						'call' => 'AB_MCP_Preview_Protection::remove_loader',
						'as'   => 'gone',
					),
				),
			)
		)['results']['gone'];
		self::assertTrue( $gone );
	}

	/** One request of a browser without an account: status, and the preview cookie it was given. */
	private static function browse( string $site, string $path, string $cookie = '', ?string $password = null ): array {
		$answer = wp_remote_request(
			AB_MCP_IT_Sites::url( $site, $path ),
			array(
				'method'      => null === $password ? 'GET' : 'POST',
				'timeout'     => 30,
				'redirection' => 0,
				'headers'     => '' === $cookie ? array() : array( 'Cookie' => $cookie ),
				'body'        => null === $password ? null : array( Preview::FIELD => $password ),
			)
		);
		self::assertIsArray( $answer );
		$given = wp_remote_retrieve_cookie( $answer, Preview::COOKIE );
		return array( (int) wp_remote_retrieve_response_code( $answer ), is_object( $given ) ? Preview::COOKIE . '=' . rawurlencode( $given->value ) : '' );
	}

	/** What page, feed and REST API of a site answer this browser. */
	private static function sees( string $site, string $cookie = '' ): array {
		return array_map( static fn( string $path ): int => self::browse( $site, $path, $cookie )[0], array( '/', '/?feed=rss2', '/?rest_route=/wp/v2/posts' ) );
	}

	/** A does one step on B; what came of it. */
	private static function step( string $do, string $shown ): array {
		$end = AB_MCP_Sync_Pickup::ask_board( $do, $shown, new SyncPickupTestFetcher() );
		self::assertIsArray( $end );
		self::assertSame( array( 'done', '', true ), array( $end['outcome'], $end['code'], $end['kept'] ) );
		self::assertSame( $end['found'], AB_MCP_Sync_Pickup::copy_board() );
		self::assertFalse( $end['found']['board']['step'] );
		self::assertSame( array( 200, 200, 200 ), self::sees( 'a' ), 'The live site stays open: ' . $do );
		return $end;
	}

	/** Prüft: see the header. Sonst: the person has to log in to the copy, or a click there reaches the visitors of the live site. */
	public function testFromTheLiveSiteAVisitorOfTheCopyIsLetInAndOutAndTheLiveSiteStaysOpen(): void {
		global $wpdb;
		self::pair();
		self::assertSame( array( 200, 200, 200 ), self::sees( 'b' ), 'A copy nobody closed yet.' );
		$closed = self::step( 'private', self::step( '', '' )['found']['board']['shown'] );
		self::assertSame( array( 401, 401, 401 ), self::sees( 'b' ) );

		$shared = self::step( 'share', $closed['found']['board']['shown'] );
		self::assertTrue( $shared['found']['board']['shared'] );
		list( $status, $cookie ) = self::browse( 'b', '/', '', $shared['share_password'] );
		self::assertSame( 303, $status );
		self::assertSame( array( 200, 200, 200 ), self::sees( 'b', $cookie ), 'In with the password.' );
		self::assertSame( array( 401, 401, 401 ), self::sees( 'b' ), 'Nobody else.' );
		self::assertTrue( self::step( '', '' )['share_password'] === $shared['share_password'], 'The state brings it again.' );
		$holds = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_value LIKE %s OR option_value LIKE %s", '%' . $wpdb->esc_like( $shared['share_password'] ) . '%', '%share\\_password%' ) );
		self::assertSame( 0, $holds, 'No row of the live site holds it.' );
		self::assertSame( 'no', str_replace( array( 'off', 'auto-off' ), 'no', (string) AB_MCP_IT_Sites::option_row( 'a', AB_MCP_Sync_Pickup::OPTION_BOARD )['autoload'] ) );

		self::step( 'private', $shared['found']['board']['shown'] );
		self::assertSame( array( 401, 401, 401 ), self::sees( 'b', $cookie ), 'The open browser is out.' );
		self::assertTrue( array( 401, '' ) === self::browse( 'b', '/', '', $shared['share_password'] ), 'The password as well.' );
		self::assertArrayNotHasKey( Preview::KEY, get_option( AB_MCP_Settings::OPT_OPTIONS ), 'Nothing was ever decided about the live site.' );
	}

	/** Prüft: the very sheet that shared the copy, sent again, is a route B does not know, and the sharing goes on. Sonst: whoever repeats a request ends the password that was just sent. */
	public function testTheSameSheetASecondTimeDoesNothing(): void {
		self::pair();
		$order  = bin2hex( random_bytes( 16 ) );
		$secret = bin2hex( random_bytes( 32 ) );
		$sheet  = array(
			'format'      => 'ab-sync-order/1',
			'order'       => $order,
			'purpose'     => 'copy',
			'cursor'      => null,
			'report_hash' => null,
			'refs'        => array(
				array(
					'kind' => 'share',
					'ref'  => '',
				),
			),
			'live'        => AB_MCP_Sync_Key::site_form( AB_MCP_IT_Sites::url( 'a' ) ),
			'staging'     => AB_MCP_Sync_Key::site_form( AB_MCP_IT_Sites::url( 'b' ) ),
			'key_id'      => (string) AB_MCP_Sync_Anchor::active()['key_id'],
			'expires'     => time() + 120,
			'secret'      => hash( 'sha256', $secret ),
		);
		$send   = static fn(): array => self::b(
			array(
				array(
					'op'      => 'order',
					'as'      => 'r',
					'query'   => array( 'order' => $order ),
					'headers' => array( 'X-AlphaBridge-Order-Secret' => $secret ),
					'answer'  => array(
						'status' => 200,
						'body'   => wp_json_encode( $sheet ),
					),
				),
			)
		)['r'];
		$first  = $send();
		self::assertSame( array( 200, 'share', '', true, 0 ), array( $first['status'], $first['data']['did'], $first['data']['code'], $first['data']['shared'], $first['user'] ) );
		list( , $cookie ) = self::browse( 'b', '/', '', $first['data']['share_password'] );
		self::assertSame( array( 200, 200, 200 ), self::sees( 'b', $cookie ) );
		$row   = AB_MCP_IT_Sites::option_row( 'b', AB_MCP_Settings::OPT_OPTIONS );
		$again = $send();
		self::assertSame( array( 404, 'rest_no_route' ), array( $again['status'], $again['data']['code'] ) );
		self::assertTrue( AB_MCP_IT_Sites::option_row( 'b', AB_MCP_Settings::OPT_OPTIONS ) === $row );
		self::assertSame( array( 200, 200, 200 ), self::sees( 'b', $cookie ), 'The visitor stays in.' );
	}
}
