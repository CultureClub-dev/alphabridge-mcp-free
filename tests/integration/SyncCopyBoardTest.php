<?php
/**
 * The staging copy served from its live site (R1), with two WordPress sites:
 * a person on A shares B, a visitor of B comes in with the password over
 * HTTP and is out again once A made B private (AB_MCP_Sync_Pickup::
 * ask_board(), AB_MCP_Sync_Order, AB_MCP_Copy_Board). The order goes to B
 * through the test fetcher of the pickup: B's route in a process of B,
 * which asks A back over HTTP.
 *
 * And the whole way of the person (R2), over HTTP alone: the page «Staging»
 * of A, its forms, the copied link and password in the browser of a visitor
 * of B, and private again; both sites under a public https name
 * (support/https-names.php), with the fetcher of the shipped code. The same
 * way the person sets a restore point on B and removes it (R3a).
 *
 * No assertion hands a password to PHPUnit: a failure would print it.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_Guidance;
use AB_MCP_IT_Process;
use AB_MCP_IT_Sites;
use AB_MCP_Preview_Protection as Preview;
use AB_MCP_Restore_Points as Points;
use AB_MCP_Settings;
use AB_MCP_Sync_Anchor;
use AB_MCP_Sync_Copy;
use AB_MCP_Sync_Key;
use AB_MCP_Sync_Pickup;
use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/class-sync-pickup-test-fetcher.php';
require_once __DIR__ . '/PutLiveCopyTest.php';

final class SyncCopyBoardTest extends TestCase {
	use SyncMediaHelpers {
		tearDown as private clear;
	}

	/** The public names of the two sites in the case over HTTP. */
	private const NAMES = array(
		'a' => 'https://live.example',
		'b' => 'https://kopie.example',
	);

	protected function tearDown(): void {
		foreach ( array_keys( self::NAMES ) as $site ) {
			if ( is_file( self::names_file( $site ) ) ) {
				unlink( self::names_file( $site ) );
			}
		}
		foreach ( self::folder_files() as $file ) {
			if ( is_file( $file ) || is_link( $file ) ) {
				unlink( $file );
			}
		}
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
		$to = (string) wp_remote_retrieve_header( $answer, 'location' );
		if ( 301 === (int) wp_remote_retrieve_response_code( $answer ) && 0 === strpos( $to, self::NAMES[ $site ] . '/' ) ) {
			// To the address of the feed with permalinks on, as a browser goes on.
			return self::browse( $site, substr( $to, strlen( self::NAMES[ $site ] ) ), $cookie );
		}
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

	/** The click on A and the report of B at $copy, with the rows of the preparation as a clone has them. */
	private static function reported( string $copy ): void {
		global $wpdb;
		self::assertGreaterThan( 0, AB_MCP_Sync_Copy::prepare( self::admin() )['until'] );
		$b = AB_MCP_IT_Sites::prefix( 'b' ) . 'options';
		foreach ( array( AB_MCP_Sync_Copy::OPTION_SECRET, AB_MCP_Sync_Copy::OPTION_MARK ) as $name ) {
			$wpdb->insert( $b, array( 'option_name' => $name, 'option_value' => AB_MCP_IT_Sites::option_row( 'a', $name )['option_value'], 'autoload' => 'off' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		$wpdb->update( $b, array( 'option_value' => $copy ), array( 'option_name' => 'home' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$word = AB_MCP_IT_Process::calls(
			'b',
			array(
				'require' => array( __DIR__ . '/support/copy-site.php' ),
				'calls'   => array(
					array(
						'call' => 'AB_MCP_Test_Sync_Fetcher::for_sites',
						'as'   => 'live',
					),
					array(
						'call' => 'AB_MCP_Sync_Copy::claim',
						'args' => array( '$live' ),
						'as'   => 'word',
					),
				),
			)
		)['results']['word'];
		self::assertSame( 'ok', $word );
	}

	/**
	 * A person prepares a copy on A; B reports itself as that copy and
	 * arrives (AB_MCP_Sync_Copy::claim()). Both need the https address of A
	 * (PutLiveCopyTest::at_https()), and the report a public one of B
	 * (support/copy-site.php); after it both sites name the address they
	 * have here.
	 */
	private static function arrived(): void {
		$copy = 'https://kopie.example';
		( new \ReflectionMethod( PutLiveCopyTest::class, 'at_https' ) )->invoke( null, static fn() => self::reported( $copy ) );
		self::renamed( array( $copy => AB_MCP_IT_Sites::url( 'b' ) ) );
	}

	/** Both sites know these addresses (from => to) by another name from now on. */
	private static function renamed( array $names ): void {
		global $wpdb;
		$here = $names;
		foreach ( $names as $from => $to ) {
			$here[ AB_MCP_Settings::site_mark( $from ) ] = AB_MCP_Settings::site_mark( $to );
		}
		foreach ( array( 'a', 'b' ) as $site ) {
			$table = AB_MCP_IT_Sites::prefix( $site ) . 'options';
			foreach ( $wpdb->get_results( "SELECT option_id, option_value FROM `$table` WHERE option_name = 'home' OR option_name LIKE 'ab\\_mcp%'", ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$new = maybe_serialize( map_deep( maybe_unserialize( $row['option_value'] ), static fn( $value ) => is_string( $value ) ? strtr( $value, $here ) : $value ) );
				$wpdb->update( $table, array( 'option_value' => $new ), array( 'option_id' => $row['option_id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}
		wp_cache_flush();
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
		$holds = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_value LIKE %s", '%' . $wpdb->esc_like( $shared['share_password'] ) . '%' ) );
		self::assertSame( 0, $holds, 'No row of the live site holds it as it is.' );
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

	/** Prüft: a copy that has just arrived made itself private (F3), its live site sees that, and a person there shares it. Sonst: the page of the live site shows an open copy, or the first click there does nothing. */
	public function testACopyThatHasJustArrivedIsPrivateForItsLiveSiteAndSharedFromThere(): void {
		self::arrived();
		self::assertSame( array( 401, 401, 401 ), self::sees( 'b' ), 'It closed itself.' );
		$board = self::step( '', '' )['found']['board'];
		self::assertSame( array( true, false, 0, 0 ), array( $board['on'], $board['shared'], $board['until'], $board['ended'] ), 'Private, never shared.' );

		$shared = self::step( 'share', $board['shown'] );
		self::assertTrue( $shared['found']['board']['shared'] );
		list( $status, $cookie ) = self::browse( 'b', '/', '', $shared['share_password'] );
		self::assertSame( 303, $status );
		self::assertSame( array( 200, 200, 200 ), self::sees( 'b', $cookie ), 'In with the password.' );
		self::assertSame( array( 401, 401, 401 ), self::sees( 'b' ), 'Nobody else.' );
	}

	/** The must-use plugin that gives a site its public name. */
	private static function names_file( string $site ): string {
		return AB_MCP_IT_Sites::docroot( $site ) . '/wp-content/mu-plugins/ab-it-https-names.php';
	}

	/** Both sites have a public https name from now on (support/https-names.php). */
	private static function public_names(): void {
		$here = array();
		foreach ( self::NAMES as $site => $name ) {
			$here[ $name ] = AB_MCP_IT_Sites::url( $site );
		}
		self::renamed( array_flip( $here ) );
		foreach ( self::NAMES as $site => $name ) {
			self::assertTrue( wp_mkdir_p( dirname( self::names_file( $site ) ) ) );
			file_put_contents( self::names_file( $site ), '<?php $ab_it_names = ' . var_export( $here, true ) . '; $ab_it_name = ' . var_export( $name, true ) . '; require ' . var_export( __DIR__ . '/support/https-names.php', true ) . ';' );
		}
	}

	/** One request of the browser of the administrator of A, signed in: status, where it leads, the page. */
	private static function admin_asks( string $path, ?array $form = null ): array {
		static $cookie = null;
		if ( null === $cookie || null === $form ) {
			$until  = time() + HOUR_IN_SECONDS;
			$token  = \WP_Session_Tokens::get_instance( self::admin() )->create( $until );
			$hash   = md5( self::NAMES['a'] );
			$cookie = 'wordpress_sec_' . $hash . '=' . rawurlencode( wp_generate_auth_cookie( self::admin(), $until, 'secure_auth', $token ) ) . '; wordpress_logged_in_' . $hash . '=' . rawurlencode( wp_generate_auth_cookie( self::admin(), $until, 'logged_in', $token ) );
		}
		$answer = wp_remote_request(
			AB_MCP_IT_Sites::url( 'a', $path ),
			array(
				'method'      => null === $form ? 'GET' : 'POST',
				'timeout'     => 60,
				'redirection' => 0,
				'headers'     => array( 'Cookie' => $cookie ),
				'body'        => $form,
			)
		);
		self::assertIsArray( $answer );
		return array( (int) wp_remote_retrieve_response_code( $answer ), (string) wp_remote_retrieve_header( $answer, 'location' ), (string) wp_remote_retrieve_body( $answer ) );
	}

	/** The card on the page «Staging» of A, or in the HTML given: «Show the copy to someone», or the one with this id. */
	private static function live_card( ?string $html = null, string $id = 'ab-copy-share' ): DOMXPath {
		if ( null === $html ) {
			list( $status, , $html ) = self::admin_asks( '/wp-admin/admin.php?page=alphabridge-staging' );
			self::assertSame( 200, $status );
		}
		$page = new DOMDocument();
		$page->loadHTML( '<!doctype html><meta charset="utf-8">' . preg_replace( '/^<!doctype html>/i', '', $html ), LIBXML_NOERROR | LIBXML_NOWARNING );
		$card = ( new DOMXPath( $page ) )->query( '//section[@id="' . $id . '"]' );
		self::assertSame( 1, $card->length );
		$out = new DOMDocument();
		$out->appendChild( $out->importNode( $card->item( 0 ), true ) );
		return new DOMXPath( $out );
	}

	/** What the button with this name of the card sends, for the restore point with this id where one is named. */
	private static function fields( DOMXPath $card, string $button, string $point = '' ): array {
		$form = $card->query( '//form[.//button[normalize-space(.)="' . $button . '"]]' . ( '' === $point ? '' : '[input[@name="point" and @value="' . $point . '"]]' ) );
		self::assertSame( 1, $form->length, $button . ' on: ' . ( str_contains( $card->document->textContent, 'Password' ) ? 'a shared copy' : $card->document->textContent ) );
		self::assertSame( self::NAMES['a'] . '/wp-admin/admin-post.php', $form->item( 0 )->getAttribute( 'action' ) );
		$out = array();
		foreach ( $card->query( './/input', $form->item( 0 ) ) as $in ) {
			$out[ $in->getAttribute( 'name' ) ] = $in->getAttribute( 'value' );
		}
		return $out;
	}

	/** Click a button of the card on A; the card after it. A stays open. */
	private static function click( DOMXPath $card, string $button ): DOMXPath {
		self::sent( self::fields( $card, $button ), '#ab-copy-share' );
		self::assertSame( array( 200, 200, 200 ), self::sees( 'a' ), 'The live site stays open: ' . $button );
		return self::live_card();
	}

	/** Send a form of a card on A; it leads back to the page «Staging», and there to this. */
	private static function sent( array $fields, string $to ): void {
		list( $status, $where ) = self::admin_asks( '/wp-admin/admin-post.php', $fields );
		self::assertSame( array( 302, self::NAMES['a'] . '/wp-admin/admin.php?page=alphabridge-staging' . $to ), array( $status, $where ) );
	}

	/**
	 * Prüft: a person stays on the page «Staging» of A: her browser fetches
	 * the state of B in the background, one click shares B, what the button
	 * copies lets a visitor in on B, one click makes B private, and the
	 * visitor is out; A is open to everyone the whole time.
	 * Sonst: she has to log in to the copy, what she sends opens nothing, or
	 * the visitors of the live site meet a lock.
	 */
	public function testOverTheFormsOfTheLiveSiteTheCopyIsSharedWithAVisitorAndPrivateAgain(): void {
		global $wpdb;
		self::pair();
		self::public_names();
		$card = self::live_card();
		self::assertSame( 1, $card->query( '//section[@data-ab-share-due]' )->length );
		list( $status, , $json ) = self::admin_asks(
			'/wp-admin/admin-post.php',
			self::fields( $card, 'Check again' ) + array(
				'reply' => 'json',
				'due'   => '1',
			)
		);
		$answer = json_decode( $json, true );
		self::assertSame( array( 200, false ), array( $status, $answer['later'] ?? null ) );
		$card = self::click( self::live_card( $answer['html'] ), 'Make this copy private' );
		self::assertSame( array( 401, 401, 401 ), self::sees( 'b' ) );

		$card   = self::click( $card, 'Share with a password' );
		$copied = explode( "\nPassword: ", $card->query( '//button[contains(@class, "ab-copy")]' )->item( 0 )->getAttribute( 'data-copy' ) );
		self::assertSame( array( 2, self::NAMES['b'] . '/' ), array( count( $copied ), $copied[0] ) );
		list( $status, $cookie ) = self::browse( 'b', '/', '', $copied[1] );
		self::assertSame( 303, $status );
		self::assertSame( array( 200, 200, 200 ), self::sees( 'b', $cookie ), 'In with what was copied.' );
		self::assertSame( array( 401, 401, 401 ), self::sees( 'b' ), 'Nobody else.' );
		$holds = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_value LIKE %s", '%' . $wpdb->esc_like( $copied[1] ) . '%' ) );
		self::assertSame( 0, $holds, 'No row of the live site holds the password as it is.' );

		$card = self::click( $card, 'Make private again' );
		self::assertSame( 0, $card->query( '//input[contains(@class, "ab-share__password")]' )->length );
		self::assertSame( array( 401, 401, 401 ), self::sees( 'b', $cookie ), 'The open browser is out.' );
		self::assertTrue( array( 401, '' ) === self::browse( 'b', '/', '', $copied[1] ), 'The password as well.' );
	}

	/** One request of the browser of the administrator of B, who signed in there: status, where it leads, the page. */
	private static function there( string $path, ?array $form = null ): array {
		static $cookies = array();
		if ( null === $form ) {
			$in = wp_remote_post(
				AB_MCP_IT_Sites::url( 'b', '/wp-login.php' ),
				array(
					'timeout'     => 60,
					'redirection' => 0,
					'body'        => array(
						'log' => AB_MCP_IT_Sites::credential( 'b', 'login' ),
						'pwd' => AB_MCP_IT_Sites::credential( 'b', 'password' ),
					),
				)
			);
			self::assertSame( 302, (int) wp_remote_retrieve_response_code( $in ) );
			$cookies = array();
			foreach ( wp_remote_retrieve_cookies( $in ) as $given ) {
				$cookies[] = $given->name . '=' . rawurlencode( $given->value );
			}
		}
		$answer = wp_remote_request(
			AB_MCP_IT_Sites::url( 'b', $path ),
			array(
				'method'      => null === $form ? 'GET' : 'POST',
				'timeout'     => 60,
				'redirection' => 0,
				'headers'     => array( 'Cookie' => implode( '; ', $cookies ) ),
				'body'        => $form,
			)
		);
		self::assertIsArray( $answer );
		return array( (int) wp_remote_retrieve_response_code( $answer ), (string) wp_remote_retrieve_header( $answer, 'location' ), (string) wp_remote_retrieve_body( $answer ) );
	}

	/** The page «Staging» of B after a form of it ended with this notice; null opens it. */
	private static function their_page( ?string $notice = null ): DOMXPath {
		list( $status, , $html ) = self::there( '/wp-admin/admin.php?page=alphabridge-staging' . ( null === $notice ? '' : '&ab_notice=' . $notice ) );
		self::assertSame( 200, $status );
		$page = new DOMDocument();
		$page->loadHTML( '<!doctype html><meta charset="utf-8">' . preg_replace( '/^<!doctype html>/i', '', $html ), LIBXML_NOERROR | LIBXML_NOWARNING );
		return new DOMXPath( $page );
	}

	/** Click a button in this part of the page «Staging» of B, with what the form holds; the page after it. */
	private static function click_there( DOMXPath $page, string $part, string $button ): DOMXPath {
		$form = $page->query( '//*[@id="' . $part . '"]//form[.//button[normalize-space(.)="' . $button . '"]]' );
		self::assertSame( 1, $form->length, $button . ' in ' . $part );
		$sent = array();
		foreach ( $page->query( './/input[not(@type="radio") or @checked] | .//select', $form->item( 0 ) ) as $in ) {
			$set                                = 'select' === $in->nodeName ? $page->query( './/option[@selected]', $in )->item( 0 ) : $in;
			$sent[ $in->getAttribute( 'name' ) ] = null === $set ? '' : $set->getAttribute( 'value' );
		}
		list( $status, $to ) = self::there( '/wp-admin/admin-post.php', $sent );
		self::assertSame( 302, $status );
		self::assertSame( 1, preg_match( '/[?&]ab_notice=([a-z_]+)/', $to, $notice ), $to );
		return self::their_page( $notice[1] );
	}

	/** The pairing code the page «Staging» of B shows to copy, in sight: nothing folded around it. */
	private static function code_there( DOMXPath $page ): string {
		$copy = $page->query( '//*[@id="ab-staging-trust"]//button[@data-copy]' );
		self::assertSame( 1, $copy->length );
		self::assertSame( 0, $page->query( 'ancestor::details[not(@open)]', $copy->item( 0 ) )->length );
		return $copy->item( 0 )->getAttribute( 'data-copy' );
	}

	/** The ids of the restore points on the card of A, or on the one of B, the newest first. */
	private static function points( DOMXPath $card ): array {
		return array_map( static fn( $in ): string => $in->getAttribute( 'value' ), iterator_to_array( $card->query( '//section[@id="ab-restore-points"]//form[contains(@class, "ab-rp__remove")]/input[@name="point"]' ) ) );
	}

	/**
	 * Prüft: a person on A keeps the state of B before the next task of her
	 * AI, on a B whose page nobody has opened: her question sets its first
	 * point; the one she saves stands on B, on its own card and on the one of
	 * A; removed on A, after the question, it is gone on both, and the first
	 * one stays. A gets no restore point and no row about one.
	 * Sonst: she has to log in to the copy for it, or her live site gets a
	 * point of its own.
	 */
	public function testFromTheLiveSiteARestorePointIsSetOnTheCopyAndRemovedAgain(): void {
		self::pair();
		self::public_names();
		$cards = static fn(): array => array( self::live_card( null, 'ab-restore-points' ), self::their_page() );
		$there = static function (): array {
			$row = AB_MCP_IT_Sites::option_row( 'b', Points::OPTION );
			return array_column( maybe_unserialize( $row['option_value'] ?? 'a:0:{}' )['points'] ?? array(), 'origin', 'id' );
		};
		$none  = static fn(): array => array( AB_MCP_IT_Sites::option_row( 'a', Points::OPTION ), AB_MCP_IT_Sites::option_row( 'a', Points::MARK ) );
		$card  = self::live_card( null, 'ab-restore-points' );
		self::assertSame( array(), $there(), 'None yet: the page of B sets one too, so it opens only after the question.' );
		self::sent( self::fields( $card, 'Check again' ), '#ab-restore-points' );
		$first = array_key_first( $there() );
		self::assertSame( array( $first => 'auto' ), $there(), 'The first point came with the question.' );
		list( $card, $copy ) = $cards();
		self::assertSame( array( array( $first ), array( '1' ) ), array( self::points( $card ), self::points( $copy ) ) );

		self::sent( self::fields( $card, 'Save this state' ), '&ab_notice=rp_saved#ab-restore-points' );
		list( $card, $copy ) = $cards();
		$new = (string) array_key_last( $there() );
		self::assertSame( array( $first => 'auto', $new => 'hand' ), $there() );
		self::assertSame( array( array( $new, $first ), array( '2', '1' ) ), array( self::points( $card ), self::points( $copy ) ) );
		self::assertStringContainsString( '2 of 3 used.', $card->document->textContent );
		self::assertSame( array( null, null ), $none() );

		$remove = self::fields( $card, '✕', $new );
		self::sent( $remove, '&ab_rp_remove=' . $new . '#ab-restore-points' );
		self::assertCount( 2, $there(), 'Not without the question.' );
		self::sent( array( 'confirm' => '1' ) + $remove, '&ab_notice=rp_removed#ab-restore-points' );
		list( $card, $copy ) = $cards();
		self::assertSame( array( $first => 'auto' ), $there() );
		self::assertSame( array( array( $first ), array( '1' ) ), array( self::points( $card ), self::points( $copy ) ) );
		self::assertSame( array( null, null ), $none() );
		self::assertSame( array( 200, 200, 200 ), self::sees( 'a' ) );
	}

	/**
	 * Prüft: B updated itself, and nobody has opened its admin since, so the
	 * two tables of its restore points are missing: «Check again» on A shows
	 * its list with the first point. Where only their version is older, the
	 * click that saves a point finds them up to date. Once a version: tables
	 * that go after it are not made with a question.
	 * Sonst: the person reads on A that the database of B lacks something,
	 * and no reload helps; or every question changes the tables of B.
	 */
	public function testACopyThatUpdatedItselfGivesItsRestorePoints(): void {
		global $wpdb;
		self::pair();
		self::public_names();
		$names  = array_map( static fn( string $table ): string => AB_MCP_IT_Sites::prefix( 'b' ) . $table, array_values( Points::TABLES ) );
		$there  = static fn(): array => array_values( array_filter( $names, static fn( string $name ): bool => $name === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) ) ) );
		$drop   = static function () use ( $wpdb, $names ): void {
			foreach ( $names as $name ) {
				$wpdb->query( "DROP TABLE IF EXISTS `$name`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}
		};
		$older  = static fn() => $wpdb->update( AB_MCP_IT_Sites::prefix( 'b' ) . 'options', array( 'option_value' => '0' ), array( 'option_name' => Points::DB_OPTION ) );
		$stored = static fn(): string => (string) ( AB_MCP_IT_Sites::option_row( 'b', Points::DB_OPTION )['option_value'] ?? '' );
		$card   = static fn(): DOMXPath => self::live_card( null, 'ab-restore-points' );
		self::assertSame( $names, $there() );

		$drop();
		self::assertSame( 1, $older() );
		self::sent( self::fields( $card(), 'Check again' ), '#ab-restore-points' );
		$shown = $card();
		self::assertCount( 1, self::points( $shown ), $shown->document->textContent );
		self::assertSame( array( $names, (string) Points::VERSION ), array( $there(), $stored() ) );

		self::assertSame( 1, $older() );
		self::sent( self::fields( $shown, 'Save this state' ), '&ab_notice=rp_saved#ab-restore-points' );
		self::assertCount( 2, self::points( $card() ) );
		self::assertSame( (string) Points::VERSION, $stored() );

		$drop();
		self::sent( self::fields( $card(), 'Check again' ), '#ab-restore-points' );
		self::assertSame( array( array(), array() ), array( $there(), self::points( $card() ) ), 'Once a version.' );
	}

	/** The must-use plugin that says that WordPress lies in the folder wp on B, and that folder, a link to where it lies. */
	private static function folder_files(): array {
		$root = AB_MCP_IT_Sites::docroot( 'b' );
		return array( $root . '/wp-content/mu-plugins/ab-it-folder.php', $root . '/wp' );
	}

	/**
	 * Prüft: the link A makes where WordPress lies in a folder of its own
	 * there leads to the page «Staging» of B, one that took the folder over
	 * and one the copying laid flat, while B is private: a visitor comes to
	 * its login with that page to go on to, whoever is signed in to the page
	 * itself. The entry gives no page of B out, no cache keeps it, and
	 * it changes no row of B; with another word B answers as without it.
	 * Sonst: «Reconnect» leads nowhere on such a site, or the entry is a way
	 * around the lock of the copy.
	 */
	public function testALinkOfALiveSiteWithWordPressInAFolderLeadsToThePageOfItsCopy(): void {
		global $wpdb;
		self::pair();
		self::step( 'private', self::step( '', '' )['found']['board']['shown'] );
		self::public_names();
		$core = static fn( string $url ): string => $url . '/wp';
		add_filter( 'option_siteurl', $core, 100 );
		$link = AB_MCP_Guidance::page_of_other_site( self::NAMES['b'], 'staging', 'ab-preview' );
		remove_filter( 'option_siteurl', $core, 100 );
		self::assertSame( self::NAMES['b'] . '/?ab_mcp_open=staging#ab-preview', $link );
		$asks = static function ( string $path ): array {
			$answer = wp_remote_get(
				AB_MCP_IT_Sites::url( 'b', $path ),
				array(
					'timeout'     => 60,
					'redirection' => 0,
				)
			);
			self::assertIsArray( $answer );
			return array( (int) wp_remote_retrieve_response_code( $answer ), (string) wp_remote_retrieve_header( $answer, 'location' ), (string) wp_remote_retrieve_body( $answer ), (string) wp_remote_retrieve_header( $answer, 'cache-control' ) );
		};
		$rows = static fn(): array => $wpdb->get_results( 'SELECT * FROM `' . AB_MCP_IT_Sites::prefix( 'b' ) . 'options` ORDER BY option_id', ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared
		list( $names, $folder ) = self::folder_files();
		self::assertSame( array( 302, self::NAMES['a'] . '/wp-admin/admin.php?page=alphabridge-connection', '' ), self::admin_asks( '/?ab_mcp_open=connection' ), 'The live site has it too, for the links of its copy.' );
		self::assertSame( array( 200, '' ), array_slice( self::admin_asks( '/copy/?ab_mcp_open=staging' ), 0, 2 ), 'For a copy in a folder that is not there any more it answers as without it.' );

		foreach ( array( '', '/wp' ) as $lies ) {
			if ( '' !== $lies ) {
				file_put_contents( $names, '<?php add_filter( "option_siteurl", static fn( $url ) => $url . "/wp", 100 );' );
				self::assertTrue( symlink( '.', $folder ) );
			}
			$page   = $lies . '/wp-admin/admin.php?page=alphabridge-staging';
			$before = $rows();
			list( $status, $to, $body, $cache ) = $asks( '/?ab_mcp_open=staging' );
			self::assertSame( array( 302, self::NAMES['b'] . $page, '' ), array( $status, $to, $body ), $lies );
			self::assertStringContainsString( 'no-store', $cache );
			self::assertTrue( $before === $rows(), 'No row of B changes.' );
			self::assertSame( array( 401, '' ), array_slice( $asks( '/?ab_mcp_open=plugins' ), 0, 2 ), 'Private, as without it.' );

			list( $status, $to ) = $asks( $page );
			self::assertSame( 302, $status );
			self::assertStringStartsWith( self::NAMES['b'] . $lies . '/wp-login.php?redirect_to=' . rawurlencode( self::NAMES['b'] . $page ), $to );
			list( $status, $to, $body ) = self::there( '/?ab_mcp_open=staging' );
			self::assertSame( array( 302, self::NAMES['b'] . $page, '' ), array( $status, $to, $body ), 'Signed in too.' );
			list( $status, , $html ) = self::there( $page );
			self::assertSame( array( 200, true ), array( $status, str_contains( $html, 'id="ab-preview"' ) ) );
		}
	}

	/**
	 * A code pasted into the card on A that leads back, «Save and fetch»:
	 * what stands on top of the page the person lands on, and that page
	 * loaded anew: whether it is a refusal, its whole text, how often the page
	 * says it, and which card stands right under it, «lost» where that is the
	 * one that leads back.
	 */
	private static function pasted( DOMXPath $card, string $code ): array {
		list( $status, $to ) = self::admin_asks( '/wp-admin/admin-post.php', array( 'pairing_code' => $code ) + self::fields( $card, 'Save and fetch' ) );
		self::assertSame( array( 302, self::NAMES['a'] . '/wp-admin/admin.php?page=alphabridge-staging&ab_notice=copy_code' ), array( $status, $to ) );
		self::assertSame( array( 200, 200, 200 ), self::sees( 'a' ), 'The live site stays open: Save and fetch' );
		$out = array();
		for ( $load = 0; $load < 2; $load++ ) {
			list( $status, , $html ) = self::admin_asks( '/wp-admin/admin.php?page=alphabridge-staging&ab_notice=copy_code' );
			self::assertSame( 200, $status );
			$page = new DOMDocument();
			$page->loadHTML( '<!doctype html><meta charset="utf-8">' . preg_replace( '/^<!doctype html>/i', '', $html ), LIBXML_NOERROR | LIBXML_NOWARNING );
			$tops  = ( new DOMXPath( $page ) )->query( '//div[contains(@class, "ab-main")]/*' );
			$said  = str_contains( $tops->item( 0 )->getAttribute( 'class' ), 'ab-staging-transfer__outcome' );
			$text  = $said ? trim( $tops->item( 0 )->textContent ) : '';
			$under = $tops->item( $said ? 1 : 0 );
			$out[] = array( $said && str_contains( $tops->item( 0 )->getAttribute( 'class' ), 'notice-error' ), $text, $said ? substr_count( $page->textContent, $text ) : 0, $under->hasAttribute( 'data-ab-lost' ) ? 'lost' : $under->getAttribute( 'id' ) );
		}
		return $out;
	}

	/**
	 * «Put this state live» on A while B has another key already: the person
	 * lands on top of the page, the card that leads back stands first there,
	 * and the page says once, in sight, why the click stopped.
	 */
	private static function put_live_stops(): void {
		$page = static function ( string $html ): DOMXPath {
			$doc = new DOMDocument();
			$doc->loadHTML( '<!doctype html><meta charset="utf-8">' . preg_replace( '/^<!doctype html>/i', '', $html ), LIBXML_NOERROR | LIBXML_NOWARNING );
			return new DOMXPath( $doc );
		};
		$x    = $page( self::admin_asks( '/wp-admin/admin.php?page=alphabridge-staging' )[2] );
		$sent = array();
		foreach ( $x->query( '//form[.//button[normalize-space(.)="Put this state live"]]//input' ) as $in ) {
			$sent[ $in->getAttribute( 'name' ) ] = $in->getAttribute( 'value' );
		}
		self::assertSame( 'ab_mcp_put_live', $sent['action'] ?? '' );
		list( $status, $to ) = self::admin_asks( '/wp-admin/admin-post.php', $sent );
		self::assertSame( array( 302, self::NAMES['a'] . '/wp-admin/admin.php?page=alphabridge-staging&ab_notice=put_live' ), array( $status, $to ) );
		$x    = $page( self::admin_asks( '/wp-admin/admin.php?page=alphabridge-staging&ab_notice=put_live' )[2] );
		$tops = $x->query( '//div[contains(@class, "ab-main")]/*' );
		self::assertSame( array( 'ab-copy-share', '1', 'ab-ready-title' ), array( $tops->item( 0 )->getAttribute( 'id' ), $tops->item( 0 )->getAttribute( 'data-ab-lost' ), $tops->item( 1 )->getAttribute( 'id' ) ) );
		$said = 'Your staging copy is no longer connected. Reconnect it on the page AlphaBridge → Staging.';
		// Folded away, the form of the fetching says where that stands, as before.
		$seen = implode( ' ', array_map( static fn( $el ): string => $el->textContent, iterator_to_array( $x->query( '//div[contains(@class, "ab-main")]/*[not(self::details)]' ) ) ) );
		self::assertSame( array( $said, 1 ), array( trim( $tops->item( 1 )->textContent ), substr_count( $seen, $said ) ) );
		self::assertSame( array( 200, 200, 200 ), self::sees( 'a' ), 'The live site stays open: Put this state live' );
	}

	/**
	 * Prüft: the role of B saved again as it is changes nothing. Where B has
	 * no key any more, A says to look on the page of B, which has the button
	 * that makes it on top; then, and after «Renew the key» on B, the card on
	 * A leads back: the code a person carries over connects both again, and A
	 * shares B, whose visitor comes in with the new password; A is open to
	 * everyone the whole time. The answer stands on top of the page, once:
	 * that of a code from before also where the page loads itself anew, with
	 * the card that leads back right under it; that of the right one over the
	 * cards of a copy that is connected. «Put this state live» that stops for
	 * the new key leads to that card too.
	 * Sonst: the person cannot reach the copy from its live site any more,
	 * and makes it anew over the work on it.
	 */
	public function testACodeCarriedOverConnectsTheCopyAgainAndTheLiveSiteSharesIt(): void {
		self::pair();
		self::public_names();
		$lost = static fn( DOMXPath $card ): int => $card->query( '//section[@data-ab-lost]' )->length;
		$card = self::click( self::live_card(), 'Check again' );
		$key  = AB_MCP_IT_Sites::option_row( 'b', AB_MCP_Sync_Key::OPTION_SOURCE );
		self::click_there( self::their_page(), 'ab-staging', 'Save' );
		self::assertTrue( AB_MCP_IT_Sites::option_row( 'b', AB_MCP_Sync_Key::OPTION_SOURCE ) === $key );
		$card = self::click( $card, 'Check again' );
		self::assertSame( 0, $lost( $card ), 'The role saved again as it is.' );
		$card = self::click( $card, 'Make this copy private' );
		$code = null;

		foreach ( array( 'Make the key' => 'Share with a password', 'Renew the key' => 'New password' ) as $made => $shares ) {
			if ( 'Make the key' === $made ) {
				self::b(
					array(
						array(
							'op'   => 'delete_option',
							'name' => AB_MCP_Sync_Key::OPTION_SOURCE,
						),
					)
				);
				$card = self::click( $card, 'Check again' );
				self::assertSame( 0, $lost( $card ) );
				self::assertStringContainsString( 'Update AlphaBridge on the copy, then check its page AlphaBridge → Staging.', $card->document->textContent );
			}
			$page = self::their_page();
			$page = self::click_there( $page, 'Make the key' === $made ? 'ab-staging-place' : 'ab-staging-trust', $made );
			$old  = $code;
			$code = self::code_there( $page );
			if ( null !== $old ) {
				self::put_live_stops();
				$card = self::live_card();
			}
			$card = self::click( $card, 'Check again' );
			self::assertSame( 1, $lost( $card ), $made );
			self::assertSame( self::NAMES['b'] . '/wp-admin/admin.php?page=alphabridge-staging#ab-staging-trust', $card->query( '//a[starts-with(normalize-space(.), "Reconnect")]' )->item( 0 )->getAttribute( 'href' ) );

			if ( null !== $old ) {
				$ends = self::pasted( $card, $old );
				self::assertSame( $ends[0], $ends[1], 'Loaded anew.' );
				list( $error, $said, $times, $under ) = $ends[0];
				self::assertSame( array( true, 1, 'lost' ), array( $error, $times, $under ) );
				self::assertStringStartsWith( 'This site is paired with the staging site ' . self::NAMES['b'] . '. The key of the staging site is not the one this site confirmed: copy the pairing code of the staging site again', $said );
				$card = self::live_card();
			}
			$ends = self::pasted( $card, $code );
			list( $error, $said, $times, $under ) = $ends[0];
			self::assertSame( array( false, 1 ), array( $error, $times ), $made );
			self::assertStringStartsWith( 'This site is paired with the staging site ' . self::NAMES['b'] . '.', $said );
			self::assertNotSame( 'lost', $under, $made );
			self::assertSame( array( false, '', 0, $under ), $ends[1], 'Loaded anew: said once.' );
			$card = self::live_card();
			self::assertSame( 0, $lost( $card ), $made . ': connected again.' );

			$card   = self::click( self::click( $card, 'Check again' ), $shares );
			$copied = explode( "\nPassword: ", $card->query( '//button[contains(@class, "ab-copy")]' )->item( 0 )->getAttribute( 'data-copy' ) );
			self::assertSame( array( 2, self::NAMES['b'] . '/' ), array( count( $copied ), $copied[0] ) );
			list( $status, $cookie ) = self::browse( 'b', '/', '', $copied[1] );
			self::assertSame( 303, $status, $made );
			self::assertSame( array( 200, 200, 200 ), self::sees( 'b', $cookie ), $made . ': in with what was copied.' );
			self::assertSame( array( 401, 401, 401 ), self::sees( 'b' ), 'Nobody else.' );
		}
	}
}
