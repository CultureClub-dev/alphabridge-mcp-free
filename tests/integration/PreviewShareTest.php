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

	/** The cookies of a person who is signed in on site A; one session, as the nonces of a page hold for its own. */
	private static function session( int $user ): string {
		$end   = time() + HOUR_IN_SECONDS;
		$token = \WP_Session_Tokens::get_instance( $user )->create( $end );
		return AUTH_COOKIE . '=' . rawurlencode( wp_generate_auth_cookie( $user, $end, 'auth', $token ) ) . '; ' . LOGGED_IN_COOKIE . '=' . rawurlencode( wp_generate_auth_cookie( $user, $end, 'logged_in', $token ) );
	}

	/** One request in wp-admin with these cookies: status, text, where it leads, how long it may be kept. */
	private static function admin( string $session, string $url, ?array $fields = null ): array {
		$answer = wp_remote_request(
			$url,
			array(
				'method'      => null === $fields ? 'GET' : 'POST',
				'timeout'     => 30,
				'redirection' => 0,
				'headers'     => array( 'Cookie' => $session ),
				'body'        => $fields,
			)
		);
		self::assertIsArray( $answer );
		return array(
			'status' => (int) wp_remote_retrieve_response_code( $answer ),
			'body'   => (string) wp_remote_retrieve_body( $answer ),
			'to'     => (string) wp_remote_retrieve_header( $answer, 'location' ),
			'keep'   => (string) wp_remote_retrieve_header( $answer, 'cache-control' ),
		);
	}

	/** The card on the page «Staging», read as a browser reads it. */
	private static function card( string $html ): \DOMXPath {
		$doc = new \DOMDocument();
		$doc->loadHTML( $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		$x = new \DOMXPath( $doc );
		self::assertSame( 1, $x->query( '//section[@id="ab-preview"]' )->length );
		return $x;
	}

	/** The person opens the page, clicks a button of the card, and lands on the page again. */
	private static function click( string $session, string $button ): string {
		$staging = AB_MCP_IT_Sites::url( 'a', '/wp-admin/admin.php?page=alphabridge-staging' );
		$x       = self::card( self::admin( $session, $staging )['body'] );
		$form    = $x->query( '//section[@id="ab-preview"]//form[.//button[normalize-space(.)="' . $button . '"]]' );
		self::assertSame( 1, $form->length, $button );
		$fields = array();
		foreach ( $x->query( './/input', $form->item( 0 ) ) as $in ) {
			$fields[ $in->getAttribute( 'name' ) ] = $in->getAttribute( 'value' );
		}
		$sent = self::admin( $session, $form->item( 0 )->getAttribute( 'action' ), $fields );
		self::assertSame( array( 302, $staging . '#ab-preview' ), array( $sent['status'], $sent['to'] ), $button . ': to the card, and nothing of the sharing in the address.' );
		$page = self::admin( $session, $staging );
		self::assertSame( 200, $page['status'] );
		self::assertStringContainsString( 'no-store', $page['keep'], 'No cache on the way keeps the page with the password.' );
		return $page['body'];
	}

	/**
	 * Prüft: the whole way as a person goes it, over the buttons of the page:
	 * make the copy private, share it, send on what «Copy link and password»
	 * copies; the client gets in with exactly that in another browser, and is
	 * out with «Make private again». An account that does not manage the site
	 * never reads the password.
	 * Sonst: the person sends a client something that opens nothing, or cannot
	 * take it back.
	 */
	public function testThePersonSharesTheClientComesInAndThePersonClosesItAgain(): void {
		$person = self::session( self::$user );
		update_option( 'blogname', '<b>Müller & "Söhne"</b>' );
		self::assertSame( array( 200, 200, 200 ), self::sees( '' ), 'Open at first.' );
		self::assertTrue( str_contains( self::click( $person, 'Make this copy private' ), 'Share with a password' ) );
		self::assertSame( array( 401, 401, 401 ), self::sees( '' ) );

		$page = self::click( $person, 'Share with a password' );
		$copy = self::card( $page )->query( '//section[@id="ab-preview"]//button[contains(@class, "ab-copy")]' );
		self::assertSame( 1, $copy->length );
		$lines = explode( "\n", $copy->item( 0 )->getAttribute( 'data-copy' ) );
		self::assertSame( array( 2, AB_MCP_IT_Sites::url( 'a', '/' ) ), array( count( $lines ), $lines[0] ) );
		self::assertTrue( str_starts_with( $lines[1], 'Password: ' ) );
		$password = substr( $lines[1], strlen( 'Password: ' ) );

		$path = (string) wp_parse_url( $lines[0], PHP_URL_PATH );
		self::assertStringContainsString( self::ENTER, self::browse( $path )['body'] );
		$in = self::browse( $path, '', $password );
		self::assertSame( 303, $in['status'] );
		self::assertSame( array( 200, 200, 200 ), self::sees( $in['cookie'] ), 'The client is in.' );

		$editor = wp_insert_user(
			array(
				'user_login' => 'editor' . wp_rand(),
				'user_pass'  => wp_generate_password(),
				'role'       => 'editor',
			)
		);
		self::assertIsInt( $editor );
		$other  = self::session( $editor );
		$theirs = self::admin( $other, AB_MCP_IT_Sites::url( 'a', '/wp-admin/admin.php?page=alphabridge-staging' ) );
		self::assertSame( 403, $theirs['status'] );
		self::assertFalse( str_contains( $theirs['body'], $password ) );
		self::assertFalse( str_contains( self::admin( $other, AB_MCP_IT_Sites::url( 'a', '/wp-admin/index.php' ) )['body'], $password ) );

		$page = self::click( $person, 'Make private again' );
		self::assertFalse( str_contains( $page, $password ) );
		self::assertSame( array( 401, 401, 401 ), self::sees( $in['cookie'] ), 'The client is out, and nobody else came in.' );
		$again = self::browse( $path, '', $password );
		self::assertSame( array( 401, '' ), array( $again['status'], $again['cookie'] ) );
		self::assertStringContainsString( self::ENDED, $again['body'] );
	}
}
