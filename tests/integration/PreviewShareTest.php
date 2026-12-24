<?php
/**
 * Showing a staging copy to someone, over real HTTP: a client's browser at
 * site A, whose own server runs WordPress with the plugin.
 *
 * No assertion hands a password to PHPUnit: a failure would print it.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Sites;
use AB_MCP_Preview_Protection as Preview;
use AB_MCP_Settings;
use AB_MCP_Staging;
use PHPUnit\Framework\TestCase;

final class PreviewShareTest extends TestCase {

	const ENTER   = 'Enter the password you were sent to see this preview.';
	const ENDED   = 'This preview has ended';
	const PRIVATE = 'This site is private';

	private static int $user = 0;

	protected function setUp(): void {
		AB_MCP_IT_Sites::reset( 'a' );
		self::$user = (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'];
		wp_set_current_user( self::$user );
		self::assertIsArray( AB_MCP_Staging::save( 'staging', '', null, self::$user, AB_MCP_Staging::SOURCE_FORM ) );
	}

	protected function tearDown(): void {
		// The loader is a file of the site, which reset() leaves.
		Preview::disable( self::$user, Preview::SOURCE_FORM );
		self::assertTrue( Preview::remove_loader() );
		wp_set_current_user( 0 );
		AB_MCP_IT_Sites::reset( 'a' );
	}

	/** Share site A; the password. */
	private static function share(): string {
		$shared = Preview::share( self::$user, Preview::SOURCE_FORM );
		self::assertSame( array( true, '' ), array( $shared['changed'], $shared['error'] ) );
		return $shared['password'];
	}

	/** One request of a browser without an account: status, text, the preview cookie it was given, the mark. */
	private static function browse( string $path, string $cookie = '', ?string $password = null ): array {
		$answer = wp_remote_request(
			AB_MCP_IT_Sites::url( 'a', $path ),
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
		return array(
			'status'  => (int) wp_remote_retrieve_response_code( $answer ),
			'body'    => (string) wp_remote_retrieve_body( $answer ),
			'cookie'  => is_object( $given ) ? Preview::COOKIE . '=' . rawurlencode( $given->value ) : '',
			'expires' => is_object( $given ) ? (int) $given->expires : 0,
			'mark'    => (string) wp_remote_retrieve_header( $answer, 'x-ab-mcp' ),
		);
	}

	/** What page, feed and REST API answer this browser. */
	private static function sees( string $cookie ): array {
		return array( self::browse( '/', $cookie )['status'], self::browse( '/?feed=rss2', $cookie )['status'], self::browse( '/?rest_route=/wp/v2/posts', $cookie )['status'] );
	}

	/** Site A stays open for those who are always let in: the login page, and the AI and the hub with the token. */
	private static function assertTheWaysInStayOpen( string $when ): void {
		self::assertSame( 200, self::browse( '/wp-login.php' )['status'], $when . ': the login.' );
		self::assertSame( 200, AB_MCP_IT_Sites::mcp( 'a', 'tools/list' )['status'], $when . ': the endpoint of the AI.' );
		self::assertSame( 200, AB_MCP_IT_Sites::request( 'a', 'GET', '/wp/v2/users/me' )['status'], $when . ': an account over REST.' );
	}

	/**
	 * Prüft: a client gets in with the password, and with the end of the
	 * sharing the open browser is out on every way, the page says that the
	 * preview has ended, and password and seal are gone from the database;
	 * login, AI and accounts go on all the time.
	 * Sonst: the copy stays readable after the time the person was told, or
	 * locks its owner out.
	 */
	public function testTheSharingEndsForAnOpenBrowserAndTheOwnerStaysIn(): void {
		self::assertSame( '', Preview::make_private( self::$user, Preview::SOURCE_FORM )['error'] );
		$page = self::browse( '/' );
		self::assertSame( array( 401, 'preview-protection' ), array( $page['status'], $page['mark'] ) );
		self::assertStringContainsString( self::PRIVATE, $page['body'] );
		self::assertTheWaysInStayOpen( 'Private' );

		$password = self::share();
		$until    = Preview::state()['until'];
		$page     = self::browse( '/' );
		self::assertSame( array( 401, 'preview-protection' ), array( $page['status'], $page['mark'] ) );
		self::assertStringContainsString( self::ENTER, $page['body'] );
		$in = self::browse( '/', '', $password );
		self::assertSame( 303, $in['status'] );
		self::assertSame( $until, $in['expires'], 'The cookie ends with the sharing.' );
		self::assertSame( array( 200, 200, 200 ), self::sees( $in['cookie'] ) );
		self::assertSame( array( 401, 401, 401 ), self::sees( '' ), 'Nobody else.' );
		self::assertTheWaysInStayOpen( 'Shared' );

		// The clock reaches the end: the record names this very second.
		$record          = AB_MCP_Settings::get( Preview::KEY );
		$record['until'] = time();
		AB_MCP_Settings::set( Preview::KEY, $record );
		self::assertSame( array( 401, 401, 401 ), self::sees( $in['cookie'] ), 'The open browser is out.' );
		$page = self::browse( '/', '', $password );
		self::assertSame( array( 401, '', 'preview-protection' ), array( $page['status'], $page['cookie'], $page['mark'] ), 'The password as well.' );
		self::assertStringContainsString( self::ENDED, $page['body'] );
		self::assertStringNotContainsString( Preview::FIELD, $page['body'], 'No field no password opens.' );
		$row = (string) AB_MCP_IT_Sites::option_row( 'a', AB_MCP_Settings::OPT_OPTIONS )['option_value'];
		self::assertFalse( str_contains( $row, 'share_password' ) || str_contains( $row, $record['hash'] ), 'The first request after the end took hash and seal away.' );
		self::assertTheWaysInStayOpen( 'Ended' );
	}

	/**
	 * Prüft: a new password puts the browser out that came in with the old
	 * one, and the old password with it; the new one opens the copy.
	 * Sonst: someone who should no longer see the copy still reads it.
	 */
	public function testANewPasswordPutsTheOldBrowserOut(): void {
		$old = self::share();
		$in  = self::browse( '/', '', $old );
		self::assertSame( array( 200, 200, 200 ), self::sees( $in['cookie'] ) );

		$new = self::share();
		self::assertSame( array( 401, 401, 401 ), self::sees( $in['cookie'] ) );
		$again = self::browse( '/', '', $old );
		self::assertSame( array( 401, '' ), array( $again['status'], $again['cookie'] ) );
		self::assertStringContainsString( 'This password does not work.', $again['body'] );
		self::assertSame( array( 200, 200, 200 ), self::sees( self::browse( '/', '', $new )['cookie'] ) );
	}
}
