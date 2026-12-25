<?php
/**
 * The card «Show the copy to someone» on the page «Staging» of a staging
 * copy (AB_MCP_Admin::share_card_html(), handle_preview_protection()).
 *
 * One click shares the copy, one copies its link with the password, one
 * makes it private again. The password stands on this card alone, for
 * those who manage the site; no address, no notice and no log carries it.
 * An old window changes nothing that was decided since. A live site has no
 * card, and none of the forms closes one.
 *
 * No assertion here hands a password to PHPUnit: a failure would print it.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Admin;
use AB_MCP_Preview_Protection as Preview;
use AB_MCP_Settings;
use AB_MCP_Tool_Registry;
use AbTestExit;
use DOMDocument;
use DOMElement;
use DOMXPath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

require_once __DIR__ . '/../includes/class-page-cache.php';
require_once __DIR__ . '/../includes/class-preview-protection.php';
require_once __DIR__ . '/../includes/class-staging-gate.php';
require_once __DIR__ . '/sync-stubs.php';

final class ShareCardTest extends TestCase {

	const K1  = 'Show the copy to someone';
	const K2  = 'Private: only people who can log in to this copy see it.';
	const K4  = 'The link works for 3 days. Then the copy is private again.';
	const K6  = 'Anyone with this link and this password can see the copy.';
	const K10 = 'The old password stops working at once, and the 3 days start again.';
	const K13 = 'Open: everyone who knows the address can see this copy.';
	const K16 = 'Everyone who knows the address then sees the copy, and search engines may list it.';
	const K17 = 'This password can no longer be shown here. For one you can copy, click «New password».';
	const K18 = 'Pro shares without a time limit';
	const CACHE = 'This copy is private, but its page cache could not be emptied, so visitors may still see old pages. Empty the cache in the settings of your cache plugin.';
	const LIVE_HINT = 'Is this your live site, and nobody switched this on?';

	protected function setUp(): void {
		ab_test_reset();
		$GLOBALS['wpdb'] = new \AbTestSyncWpdb();
		ab_test_add_user( 7 );
		$GLOBALS['ab_test_current_user']           = 7;
		$GLOBALS['ab_test_can']                    = static fn( string $cap ): bool => 'manage_options' === $cap;
		$GLOBALS['ab_test_home']                   = 'https://copy.example.test';
		$GLOBALS['ab_test_options']['home']        = 'https://copy.example.test';
		$GLOBALS['ab_test_options']['blog_public'] = '1';
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
		if ( ! \defined( 'WPMU_PLUGIN_DIR' ) ) {
			\define( 'WPMU_PLUGIN_DIR', sys_get_temp_dir() . '/ab-mcp-mu-plugins-' . getmypid() );
		}
		ab_test_staging_copy();
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'], $GLOBALS['ab_test_esc_attr'] );
		if ( class_exists( \AB_MCP_Protected_Store::class, false ) ) {
			\AB_MCP_Protected_Store::forget();
		}
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
		if ( is_dir( WPMU_PLUGIN_DIR ) ) {
			chmod( WPMU_PLUGIN_DIR, 0755 );
			foreach ( (array) glob( WPMU_PLUGIN_DIR . '/*' ) as $file ) {
				unlink( $file );
			}
			rmdir( WPMU_PLUGIN_DIR );
		}
	}

	/* ------------------------------------------------------------ helpers */

	private static function page(): string {
		$level = ob_get_level();
		ob_start();
		try {
			( new AB_MCP_Admin( new AB_MCP_Tool_Registry() ) )->render_staging();
			return (string) ob_get_clean();
		} finally {
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
		}
	}

	private static function xpath( string $html ): DOMXPath {
		$doc = new DOMDocument();
		$doc->loadHTML( '<!doctype html><meta charset="utf-8"><body>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		return new DOMXPath( $doc );
	}

	/** The card on the page, as HTML; '' where there is none. */
	private static function card( ?string $page = null ): string {
		$x    = self::xpath( $page ?? self::page() );
		$card = $x->query( '//section[@id="ab-preview"]' );
		self::assertLessThanOrEqual( 1, $card->length );
		return 0 === $card->length ? '' : (string) $x->document->saveHTML( $card->item( 0 ) );
	}

	/** Text of a piece of HTML with its white space folded; $open leaves out what is folded away. */
	private static function text( string $html, bool $open = false ): string {
		$x = self::xpath( str_replace( '<', ' <', $html ) );
		foreach ( iterator_to_array( $x->query( $open ? '//details/*[not(self::summary)]' : '/none' ) ) as $folded ) {
			$folded->parentNode->removeChild( $folded );
		}
		return trim( (string) preg_replace( '/\s+/u', ' ', $x->document->textContent ) );
	}

	/** The buttons of the card, in their order, «folded» before one that is folded away. */
	private static function buttons( string $card ): array {
		$x   = self::xpath( $card );
		$out = array();
		foreach ( $x->query( '//button' ) as $button ) {
			$out[] = ( $x->query( 'ancestor::details', $button )->length > 0 ? 'folded ' : '' ) . trim( $button->textContent );
		}
		return $out;
	}

	/** The fields the button with this name of the card sends, as the page draws them. */
	private static function form( string $button, ?string $card = null ): array {
		$x    = self::xpath( $card ?? self::card() );
		$form = $x->query( '//form[.//button[normalize-space(.)="' . $button . '"]]' );
		self::assertSame( 1, $form->length, 'One form with the button ' . $button );
		self::assertInstanceOf( DOMElement::class, $form->item( 0 ) );
		self::assertSame( 'post', $form->item( 0 )->getAttribute( 'method' ) );
		self::assertSame( admin_url( 'admin-post.php' ), $form->item( 0 )->getAttribute( 'action' ) );
		$out = array();
		foreach ( $x->query( './/input', $form->item( 0 ) ) as $in ) {
			$out[ $in->getAttribute( 'name' ) ] = $in->getAttribute( 'value' );
		}
		return $out;
	}

	/** Send a form; how it ended. */
	private static function send( array $fields ): AbTestExit {
		$_POST    = $fields;
		$_REQUEST = $fields;
		try {
			( new AB_MCP_Admin() )->handle_preview_protection();
		} catch ( AbTestExit $exit ) {
			return $exit;
		} finally {
			$_POST    = array();
			$_REQUEST = array();
		}
		self::fail( 'The form ended without an answer.' );
	}

	/** Click a button of the card, as the page draws it now; where it leads. */
	private static function click( string $button ): string {
		$exit = self::send( self::form( $button ) );
		self::assertSame( 'redirect', $exit->kind );
		return $exit->detail;
	}

	/** The password as the card shows it, '' for none. Never into an assertion. */
	private static function shown(): string {
		$field = self::xpath( self::card() )->query( '//input[contains(@class, "ab-share__password")]' );
		return 1 === $field->length ? $field->item( 0 )->getAttribute( 'value' ) : '';
	}

	/** Does the password open the copy now? */
	private static function opens( string $password ): bool {
		return Preview::verify_password( $password, Preview::state()['hash'] );
	}

	/** The state a visitor meets. */
	private static function standing(): string {
		$state = Preview::state();
		return ! $state['on'] ? 'open' : ( $state['shared'] ? 'shared' : 'private' );
	}

	/** Bring the copy into a state. */
	private static function set( string $standing ): void {
		if ( 'shared' === $standing ) {
			self::assertSame( '', Preview::share( 7, Preview::SOURCE_FORM )['error'] );
		} elseif ( 'private' === $standing ) {
			self::assertSame( '', Preview::make_private( 7, Preview::SOURCE_FORM )['error'] );
		}
		self::assertSame( $standing, self::standing() );
	}

	private static function days( int $days ): void {
		$GLOBALS['ab_test_filters']['ab_mcp_preview_share_days'] = array();
		add_filter( 'ab_mcp_preview_share_days', static fn(): int => $days );
	}

	/* ---------------------------------------------------- the three states */

	/**
	 * Prüft: private says so and offers the one next click with what it
	 * brings; nothing else competes with it.
	 * Sonst: the person looks for the way to show the copy, or fears that
	 * strangers see it.
	 */
	public function testAPrivateCopySaysSoAndOffersToShare(): void {
		self::set( 'private' );
		$card = self::card();
		$text = self::text( $card, true );
		self::assertStringStartsWith( self::K1 . ' ' . self::K2 . ' Share with a password ' . self::K4, $text );
		self::assertSame( array( 'Share with a password', 'folded Open the copy to everyone' ), self::buttons( $card ) );
		self::assertStringNotContainsString( 'Last shared', $text, 'Never shared.' );
		self::assertStringContainsString( 'Good to know', $text );
		self::assertStringContainsString( self::K16, self::text( $card ) );
	}

	/**
	 * Prüft: the whole way over the buttons: share, link and password to copy
	 * together, private again, with when it was shared last.
	 * Sonst: one of the three clicks does not do what its name says.
	 */
	public function testThreeClicksShareCopyAndMakePrivateAgain(): void {
		self::set( 'private' );
		self::assertStringEndsWith( '/wp-admin/admin.php?page=alphabridge-staging#ab-preview', self::click( 'Share with a password' ) );
		self::assertSame( 'shared', self::standing() );

		$card     = self::card();
		$text     = self::text( $card, true );
		$password = self::shown();
		$until    = wp_date( 'j M, H:i', Preview::state()['until'] );
		self::assertStringStartsWith( self::K1 . ' Shared until ' . $until . ' ' . self::K6 . ' Link Password Copy link and password New password ' . self::K10 . ' Make private again', $text );
		self::assertSame( array( 'Copy link and password', 'New password', 'Make private again', 'folded Open the copy to everyone' ), self::buttons( $card ) );
		self::assertTrue( self::opens( $password ), 'The password on the card is the one that opens the copy.' );
		$x = self::xpath( $card );
		self::assertSame( 'https://copy.example.test/', $x->query( '//input[contains(@class, "ab-share__link")]' )->item( 0 )->getAttribute( 'value' ) );
		self::assertSame( 2, $x->query( '//input[@readonly][contains(@class, "ab-select")]' )->length, 'Both fields can be marked by hand.' );
		self::assertTrue( "https://copy.example.test/\nPassword: " . $password === $x->query( '//button[contains(@class, "ab-copy")]' )->item( 0 )->getAttribute( 'data-copy' ), 'One click copies both.' );
		$left = $x->query( '//button[contains(@class, "ab-copy")]' )->item( 0 )->getAttribute( 'data-left' );
		self::assertMatchesRegularExpression( '/\A[1-9]\d*\z/', $left );
		self::assertEqualsWithDelta( Preview::state()['until'] - time(), (int) $left, 5, 'And knows how many seconds are left, whatever the clock of the computer says.' );

		self::assertStringEndsWith( '/wp-admin/admin.php?page=alphabridge-staging#ab-preview', self::click( 'New password' ) );
		self::assertTrue( self::opens( self::shown() ) );
		self::assertFalse( self::opens( $password ), 'The old one is out at once.' );

		$password = self::shown();
		self::assertStringEndsWith( '/wp-admin/admin.php?page=alphabridge-staging#ab-preview', self::click( 'Make private again' ) );
		self::assertSame( 'private', self::standing(), 'Never open.' );
		self::assertFalse( self::opens( $password ) );
		$card = self::card();
		self::assertFalse( str_contains( $card, $password ) );
		self::assertStringContainsString( ' Last shared until ' . wp_date( 'j M, H:i', Preview::state()['ended'] ) . '. ', self::text( $card, true ) );
		self::assertSame( '0', (string) $GLOBALS['ab_test_options']['blog_public'] );
	}

	/**
	 * Prüft: an open copy says who can see it and offers to close it; opening
	 * one is a click under «Good to know», with what it means before it.
	 * Sonst: the person believes an open copy is private.
	 */
	public function testAnOpenCopySaysSoAndOffersToCloseIt(): void {
		$card = self::card();
		self::assertStringStartsWith( self::K1 . ' ' . self::K13 . ' Make this copy private', self::text( $card, true ) );
		self::assertSame( array( 'Make this copy private' ), self::buttons( $card ) );
		self::click( 'Make this copy private' );
		self::assertSame( 'private', self::standing() );
		self::assertStringNotContainsString( 'ab_notice', self::click( 'Open the copy to everyone' ), 'The card says it.' );
		self::assertSame( 'open', self::standing() );
		self::assertSame( '1', $GLOBALS['ab_test_options']['blog_public'], 'As it was before.' );
		self::assertStringContainsString( self::K13, self::text( self::card() ) );
	}

	/** @return array<string,array{0:int,1:string,2:string,3:string}> */
	public static function editions(): array {
		return array(
			'one day'       => array( 1, 'The link works for 1 day. Then the copy is private again.', 'Shared until ', 'The old password stops working at once, and the 1 day starts again.' ),
			'without an end' => array( 0, 'The link works until you make the copy private again.', 'Shared ', 'The old password stops working at once.' ),
		);
	}

	/**
	 * Prüft: the card says how long the link works in this edition.
	 * Sonst: with Pro the card promises an end that does not come.
	 */
	#[DataProvider( 'editions' )]
	public function testTheCardSaysHowLongTheLinkWorks( int $days, string $before, string $state, string $renew ): void {
		self::days( $days );
		self::set( 'private' );
		self::assertStringContainsString( $before, self::text( self::card(), true ) );
		self::set( 'shared' );
		$text = self::text( self::card(), true );
		self::assertStringStartsWith( self::K1 . ' ' . $state . ( 0 === $days ? self::K6 : wp_date( 'j M, H:i', Preview::state()['until'] ) . ' ' . self::K6 ), $text );
		self::assertStringContainsString( 'New password ' . $renew . ' Make private again', $text );
	}

	/**
	 * Prüft: once the time ran out the card is the private one again.
	 * Sonst: the person sends a link that no longer works.
	 */
	public function testAfterTheEndTheCardIsPrivateAgain(): void {
		self::set( 'shared' );
		$password = self::shown();
		$end      = time() - 60;
		$GLOBALS['ab_test_options'][ AB_MCP_Settings::OPT_OPTIONS ][ Preview::KEY ]['until'] = $end;
		$card = self::card();
		self::assertStringContainsString( self::K2, self::text( $card, true ) );
		self::assertStringContainsString( 'Last shared until ' . wp_date( 'j M, H:i', $end ) . '.', self::text( $card, true ) );
		self::assertFalse( str_contains( $card, $password ) );
	}

	/* ------------------------------------------------------- the password */

	/**
	 * Prüft: the password reaches the card of those who manage the site, and
	 * nothing else: not the page of anyone else, not the address the form
	 * leads to, no notice, no transient, no log, no option.
	 * Sonst: it lies in a browser history, a database or a log for others.
	 */
	public function testThePasswordStandsOnTheCardAlone(): void {
		self::set( 'private' );
		$to       = self::click( 'Share with a password' );
		$password = self::shown();
		self::assertSame( Preview::PASSWORD_LENGTH, strlen( $password ) );
		self::assertFalse( str_contains( rawurldecode( $to ), $password ) );
		$page = self::page();
		self::assertSame( substr_count( $page, $password ), substr_count( self::card( $page ), $password ), 'Nowhere else on the page.' );
		foreach ( array_keys( $GLOBALS ) as $name ) {
			if ( str_starts_with( (string) $name, 'ab_test_' ) && is_array( $GLOBALS[ $name ] ) && 'ab_test_filters' !== $name && 'ab_test_actions' !== $name ) {
				self::assertFalse( str_contains( (string) json_encode( $GLOBALS[ $name ], JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_UNESCAPED_SLASHES ), $password ), $name );
			}
		}

		$GLOBALS['ab_test_can'] = static fn( string $cap ): bool => 'manage_options' !== $cap;
		$m                      = new ReflectionMethod( AB_MCP_Admin::class, 'share_card_html' );
		self::assertFalse( str_contains( (string) $m->invoke( new AB_MCP_Admin() ), $password ), 'Not even where the card were drawn for them.' );
		try {
			self::page();
			self::fail( 'The page opened without the right.' );
		} catch ( AbTestExit $exit ) {
			self::assertSame( array( 'die', 'Insufficient permissions.' ), array( $exit->kind, $exit->detail ) );
		}
	}

	/**
	 * Prüft: where the stored password no longer opens (other salts), the card
	 * says so with the way, keeps the link and offers no copying.
	 * Sonst: the button copies a link without a password.
	 */
	public function testWhereThePasswordCannotBeShownTheCardSaysTheWay(): void {
		self::set( 'shared' );
		$GLOBALS['ab_test_options'][ AB_MCP_Settings::OPT_OPTIONS ][ Preview::KEY ]['share_password'] = 'v1:AAAA';
		$card = self::card();
		self::assertStringContainsString( self::K17, self::text( $card, true ) );
		self::assertSame( array( 'New password', 'Make private again', 'folded Open the copy to everyone' ), self::buttons( $card ) );
		self::assertSame( 1, self::xpath( $card )->query( '//input[contains(@class, "ab-share__link")]' )->length );
		self::click( 'New password' );
		self::assertTrue( self::opens( self::shown() ) );
	}

	/**
	 * Prüft: on a server that cannot seal the password the person still sees
	 * it, once, in the answer of the click and in no address; the card says
	 * the way after.
	 * Sonst: they share a copy whose password nobody ever learns.
	 */
	public function testWithoutSodiumTheAnswerShowsThePasswordOnce(): void {
		$child = 'error_reporting( E_ALL ); require ' . var_export( __DIR__ . '/bootstrap.php', true ) . ';'
			. 'require_once ' . var_export( __DIR__ . '/../includes/class-page-cache.php', true ) . ';'
			. 'require_once ' . var_export( __DIR__ . '/../includes/class-preview-protection.php', true ) . ';'
			. 'require_once ' . var_export( __DIR__ . '/../includes/class-staging-gate.php', true ) . ';'
			. 'define( "WPMU_PLUGIN_DIR", sys_get_temp_dir() . "/ab-mcp-no-sodium-" . getmypid() );'
			. 'ab_test_reset(); ab_test_add_user( 7 ); $GLOBALS["ab_test_current_user"] = 7; $GLOBALS["ab_test_can"] = static fn() => true; ab_test_staging_copy();'
			. '$_POST = $_REQUEST = array( "preview" => "share", "shown" => "", "_wpnonce" => "nonce-ab_mcp_preview_protection" );'
			. '$end = null; try { ( new AB_MCP_Admin() )->handle_preview_protection(); } catch ( AbTestExit $e ) { $end = $e; }'
			. '$got = 1 === preg_match( "~<code>([A-Za-z2-9]{16})</code>~", $end->detail, $m ) ? $m[1] : "";'
			. '$card = ( new ReflectionMethod( "AB_MCP_Admin", "share_card_html" ) )->invoke( new AB_MCP_Admin() );'
			. 'echo json_encode( array( function_exists( "sodium_crypto_secretbox" ), $end->kind, $GLOBALS["ab_test_die_args"]["response"] ?? 0, ( $GLOBALS["ab_test_nocache"] ?? 0 ) > 0, AB_MCP_Preview_Protection::verify_password( $got, AB_MCP_Preview_Protection::state()["hash"] ), str_contains( serialize( $GLOBALS["ab_test_options"] ), $got ), str_contains( $card, $got ), str_contains( $card, "This password can no longer be shown here." ), str_contains( $end->detail, "it is shown only once" ) ) );'
			. 'AB_MCP_Preview_Protection::remove_loader(); @rmdir( WPMU_PLUGIN_DIR );';
		exec( escapeshellarg( PHP_BINARY ) . ' -d disable_functions=sodium_crypto_secretbox -r ' . escapeshellarg( $child ) . ' 2>&1', $out, $status );
		self::assertSame( 0, $status );
		self::assertSame( '[false,"die",200,true,true,false,false,true,true]', implode( "\n", $out ) );
	}

	/**
	 * Prüft: markup and special characters in the name and the address of the
	 * site come out as text, and what is copied is the plain address.
	 * Sonst: a name breaks the card, or runs in the browser of whoever opens
	 * the page.
	 */
	public function testMarkupInTheNameOfTheSiteStaysText(): void {
		$GLOBALS['ab_test_options']['blogname'] = '<script>alert(1)</script> "Müller & Söhne" \'x\'';
		$GLOBALS['ab_test_home']                = 'https://copy.example.test/a"b<i>&c';
		$GLOBALS['ab_test_esc_attr']            = true;
		self::assertSame( '', Preview::share( 7, Preview::SOURCE_FORM )['error'] );
		$html = (string) ( new ReflectionMethod( AB_MCP_Admin::class, 'share_card_html' ) )->invoke( new AB_MCP_Admin() );
		self::assertSame( array( 0, 0 ), array( substr_count( $html, '<script' ), substr_count( $html, '<i>' ) ) );
		$x = self::xpath( $html );
		self::assertSame( $GLOBALS['ab_test_home'] . '/', $x->query( '//input[contains(@class, "ab-share__link")]' )->item( 0 )->getAttribute( 'value' ) );
		self::assertTrue( str_starts_with( $x->query( '//button[contains(@class, "ab-copy")]' )->item( 0 )->getAttribute( 'data-copy' ), $GLOBALS['ab_test_home'] . "/\nPassword: " ) );
	}

	/* ---------------------------------------------------------- the forms */

	/** @return array<string,array{0:string,1:string,2:string}> */
	public static function clicks(): array {
		return array(
			'share'       => array( 'private', 'Share with a password', 'shared' ),
			'a new one'   => array( 'shared', 'New password', 'shared' ),
			'private'     => array( 'shared', 'Make private again', 'private' ),
			'close'       => array( 'open', 'Make this copy private', 'private' ),
			'open'        => array( 'private', 'Open the copy to everyone', 'open' ),
			'open shared' => array( 'shared', 'Open the copy to everyone', 'open' ),
		);
	}

	/**
	 * Prüft: every button acts only with its nonce, with the right and on the
	 * state its page showed.
	 * Sonst: a link in a mail, an account without the right or a window from
	 * yesterday opens the copy or ends a sharing.
	 */
	#[DataProvider( 'clicks' )]
	public function testAButtonNeedsItsNonceTheRightAndThePageAsItWas( string $from, string $button, string $to ): void {
		self::set( $from );
		$form = self::form( $button );
		$had  = $GLOBALS['ab_test_options'];
		self::assertSame( array( 'action', 'preview', 'shown', '_wpnonce' ), array_values( array_intersect( array( 'action', 'preview', 'shown', '_wpnonce' ), array_keys( $form ) ) ) );

		foreach ( array( array( '_wpnonce' => 'nonce-ab_mcp_save' ) + $form, array_diff_key( $form, array( '_wpnonce' => 1 ) ) ) as $unsigned ) {
			self::assertSame( 'die', self::send( $unsigned )->kind, 'Another form\'s nonce, or none.' );
		}
		$GLOBALS['ab_test_can'] = static fn( string $cap ): bool => 'manage_options' !== $cap;
		$exit                   = self::send( $form );
		self::assertSame( array( 'die', 'Insufficient permissions.' ), array( $exit->kind, $exit->detail ) );
		$GLOBALS['ab_test_can'] = static fn( string $cap ): bool => 'manage_options' === $cap;
		foreach ( array( array( 'shown' => 'made up' ) + $form, array_diff_key( $form, array( 'shown' => 1 ) ) ) as $old ) {
			$exit = self::send( $old );
			self::assertSame( 'redirect', $exit->kind );
			self::assertStringContainsString( 'ab_notice=preview_stale', $exit->detail );
		}
		self::assertTrue( $had === $GLOBALS['ab_test_options'], 'Nothing written.' );

		self::assertSame( 'redirect', self::send( $form )->kind );
		self::assertSame( $to, self::standing() );
	}

	/**
	 * Prüft: two windows of the page open at once: what the second one sends
	 * after the first decided changes nothing and says so, whichever button.
	 * Sonst: the password just sent to the client is dead, or the copy open.
	 */
	public function testASecondWindowChangesNothingThatWasDecidedSince(): void {
		self::set( 'private' );
		$second   = self::card();
		self::click( 'Share with a password' );
		$password = self::shown();
		foreach ( array( 'Share with a password', 'Open the copy to everyone' ) as $button ) {
			self::assertStringContainsString( 'ab_notice=preview_stale', self::send( self::form( $button, $second ) )->detail, $button );
			self::assertTrue( self::opens( $password ), $button );
		}
		$_GET['ab_notice'] = 'preview_stale';
		$page              = self::page();
		self::assertTrue( str_contains( $page, 'This page was out of date. Nothing was changed. Please try again.' ) );
		self::assertSame( 0, self::xpath( $page )->query( '//details[contains(@class, "ab-moreset--staging")][@open]' )->length, 'The card stands above «More settings», which stays folded.' );
		$_GET   = array();
		$second = self::card();
		self::click( 'Make private again' );
		foreach ( array( 'New password', 'Make private again', 'Open the copy to everyone' ) as $button ) {
			self::assertStringContainsString( 'ab_notice=preview_stale', self::send( self::form( $button, $second ) )->detail, $button );
			self::assertSame( 'private', self::standing(), $button );
		}
	}

	/**
	 * Prüft: where the change is not stored, the page says so and names what
	 * to do; no password is shown.
	 * Sonst: the person sends a password that opens nothing.
	 */
	public function testAChangeThatWasNotStoredIsSaid(): void {
		self::set( 'private' );
		$form = self::form( 'Share with a password' );
		add_filter( 'pre_update_option_' . AB_MCP_Settings::OPT_OPTIONS, static fn( $value, $old ) => $old, 10, 2 );
		$open = self::form( 'Open the copy to everyone' );
		self::assertStringContainsString( 'ab_notice=preview_kept', self::send( $form )->detail );
		self::assertStringContainsString( 'ab_notice=preview_kept', self::send( $open )->detail );
		$_GET['ab_notice'] = 'preview_kept';
		self::assertStringContainsString( 'That did not work: the change could not be saved. Please try again.', self::page() );
		self::assertSame( 'private', self::standing() );
	}

	/** The page cache of this copy cannot be emptied, or can again. */
	private static function cache( bool $works ): void {
		$GLOBALS['ab_test_filters']['ab_mcp_pro_page_cache_purgers'] = array();
		add_filter(
			'ab_mcp_pro_page_cache_purgers',
			static fn( array $purgers ): array => $purgers + array(
				'a-cache' => static function () use ( $works ): void {
					if ( ! $works ) {
						throw new \RuntimeException( 'The cache does not answer.' );
					}
				},
			)
		);
	}

	/** Open the page an address leads to; how often it says that the cache was not emptied, on the page and on the card. */
	private static function says_the_cache( string $address ): array {
		$_GET = array();
		parse_str( (string) wp_parse_url( $address, PHP_URL_QUERY ), $_GET );
		$page = self::page();
		$_GET = array();
		return array( substr_count( $page, self::CACHE ), substr_count( self::card( $page ), self::CACHE ) );
	}

	/** @return array<string,array{0:string,1:string}> */
	public static function closing(): array {
		return array(
			'after a sharing' => array( 'shared', 'Make private again' ),
			'an open copy'    => array( 'open', 'Make this copy private' ),
		);
	}

	/**
	 * Prüft: a click that makes the copy private while its page cache cannot
	 * be emptied says so on the card, for this click alone: the same address
	 * opened again says nothing, as nobody looks at the cache again by itself.
	 * Sonst: the person believes strangers see nothing any more, or reads that
	 * the cache is full long after she emptied it.
	 */
	#[DataProvider( 'closing' )]
	public function testAClickThatLeavesThePageCacheFullSaysSoOnce( string $from, string $button ): void {
		self::set( $from );
		self::cache( false );
		$to = self::click( $button );
		self::assertSame( 'private', self::standing() );
		self::assertStringEndsWith( '#ab-preview', $to );
		self::assertSame( array( 1, 1 ), self::says_the_cache( $to ), 'On the card, where the click leads.' );
		self::assertSame( array( 0, 0 ), self::says_the_cache( $to ), 'The same page again.' );
	}

	/**
	 * Prüft: the sentence stands only where it is true: not after a click that
	 * emptied the cache, not where the copy is shared or open meanwhile, not
	 * for another person, and not for a click that shares.
	 * Sonst: the card calls a copy private that strangers see.
	 */
	public function testThePageCacheIsNamedOnAPrivateCopyOnly(): void {
		self::set( 'shared' );
		self::cache( true );
		self::assertStringNotContainsString( 'ab_notice', self::click( 'Make private again' ) );
		self::cache( false );
		self::assertStringNotContainsString( 'ab_notice', self::click( 'Share with a password' ), 'A shared copy is open to whom it was sent.' );

		$to = self::click( 'Make private again' );
		ab_test_add_user( 8 );
		$GLOBALS['ab_test_current_user'] = 8;
		self::assertSame( array( 0, 0 ), self::says_the_cache( $to ), 'Another person did not click.' );
		$GLOBALS['ab_test_current_user'] = 7;
		self::set( 'shared' );
		self::assertSame( array( 0, 0 ), self::says_the_cache( $to ), 'Shared meanwhile.' );
		self::set( 'private' );
		self::assertSame( array( 0, 0 ), self::says_the_cache( $to ), 'And over with that page.' );
	}

	/* ------------------------------------------------------ where it stands */

	/** @return array<string,array{0:string}> */
	public static function noCopy(): array {
		return array(
			'nobody confirmed a role' => array( '' ),
			'the live site'           => array( 'production' ),
		);
	}

	/**
	 * Prüft: outside a staging copy there is no card and no button that closes
	 * the site, and a form of a copy sent there closes nothing; the old
	 * section stands only where a protection is on, to switch it off.
	 * Sonst: a click locks the visitors out of a live site.
	 */
	#[DataProvider( 'noCopy' )]
	public function testOnALiveSiteThereIsNoCardAndNoButtonThatClosesIt( string $role ): void {
		self::set( 'shared' );
		$form = self::form( 'New password' );
		$pass = self::shown();
		AB_MCP_Settings::store_staging( '' === $role ? array() : array( 'role' => array( 'value' => $role ) ), false );
		if ( '' === $role ) {
			AB_MCP_Settings::set( AB_MCP_Settings::KEY_STAGING, array() );
		}
		$page = self::page();
		self::assertTrue( '' === self::card( $page ), 'No card.' );
		self::assertFalse( str_contains( $page, $pass ), 'The password only on the card.' );
		$section = self::xpath( $page )->query( '//section[@id="ab-staging-card"]//div[@id="ab-preview"]' );
		self::assertSame( 1, $section->length, 'On here: the section, to switch it off.' );
		self::assertSame( array( 'Switch off' ), array_map( static fn( $b ) => $b->textContent, iterator_to_array( self::xpath( $page )->query( '//div[@id="ab-preview"]//button' ) ) ) );
		self::assertStringContainsString( 'ab_notice=preview_not_staging', self::send( $form )->detail );
		$_GET['ab_notice'] = 'preview_not_staging';
		self::assertStringContainsString( 'That did not work: only a staging copy can be shared or made private. Nothing was changed.', self::page() );
		$_GET = array();

		$off = self::send(
			array(
				'preview' => 'off',
			) + $form
		)->detail;
		self::assertStringContainsString( 'ab_notice=preview_off', $off );
		self::assertSame( 'open', self::standing() );
		$page = self::page();
		self::assertSame( 0, self::xpath( $page )->query( '//*[@id="ab-preview"]' )->length, 'Off: nothing about it on a live site.' );
		self::assertStringNotContainsString( self::K1, self::text( $page ) );
		foreach ( array( 'share', 'private' ) as $choice ) {
			self::assertStringContainsString(
				'ab_notice=preview_not_staging',
				self::send(
					array(
						'preview' => $choice,
						'shown'   => Preview::fingerprint(),
					) + $form
				)->detail
			);
		}
		self::assertSame( 'open', self::standing() );
	}

	/**
	 * Prüft: a private site whose role is no longer staging is said to be
	 * private, not to wait for a password there is none of.
	 * Sonst: the person looks for a password.
	 */
	public function testTheOldSectionSaysPrivateWhereThereIsNoPassword(): void {
		self::set( 'private' );
		AB_MCP_Settings::store_staging( array( 'role' => array( 'value' => 'production' ) ), false );
		$status = self::xpath( self::page() )->query( '//div[@id="ab-preview"]/p[contains(@class, "ab-preview-status")]' );
		self::assertSame( 'Private: visitors cannot see this site', $status->item( 0 )->textContent );
	}

	/**
	 * Prüft: a protection that came along and does not apply here leaves the
	 * copy open: the card and the notice on every screen say that, and the
	 * notice leads to the card.
	 * Sonst: the notice names a section and a button the copy does not have.
	 */
	public function testAProtectionThatCameAlongLeavesACopyOpenAndSaysSo(): void {
		self::set( 'shared' );
		$GLOBALS['ab_test_home']            = 'https://other.example.test';
		$GLOBALS['ab_test_options']['home'] = 'https://other.example.test';
		ab_test_staging_copy();
		self::assertTrue( Preview::state()['inherited'] );
		self::assertStringContainsString( self::K13, self::text( self::card(), true ) );
		ob_start();
		( new AB_MCP_Admin() )->preview_notice();
		$notice = (string) ob_get_clean();
		self::assertSame( self::K13 . ' ' . self::K1, self::text( $notice ) );
		self::assertStringContainsString( 'page=alphabridge-staging#ab-preview"', $notice );
	}

	/**
	 * Prüft: the card stands on the page after «Restore points» and before
	 * the big card about Pro, outside everything that folds.
	 * Sonst: the way to share lies hidden.
	 */
	public function testTheCardStandsOpenOnThePage(): void {
		$x    = self::xpath( self::page() );
		$card = $x->query( '//div[@class="ab-main"]/section[@id="ab-preview"]' );
		self::assertSame( 1, $card->length );
		self::assertSame( 1, $x->query( '//*[@id="ab-preview"]' )->length );
		self::assertSame( 'ab-restore-points', $x->query( 'preceding-sibling::*[1]', $card->item( 0 ) )->item( 0 )->getAttribute( 'id' ) );
		self::assertStringContainsString( 'ab-procard', $x->query( 'following-sibling::*[1]', $card->item( 0 ) )->item( 0 )->getAttribute( 'class' ) );
	}

	/**
	 * Prüft: the small card about Pro stands under the card in the free
	 * edition only.
	 * Sonst: a paying customer is offered what they have.
	 */
	public function testTheSmallCardAboutProStandsInFreeOnly(): void {
		foreach ( array( 'open', 'private', 'shared' ) as $standing ) {
			self::set( $standing );
			self::assertStringContainsString( self::K18 . ' Get Pro', self::text( self::card(), true ), $standing );
		}
		foreach ( array( 'pro', 'agency', 'trial' ) as $edition ) {
			$GLOBALS['ab_test_filters']['ab_mcp_site_edition'] = array();
			add_filter( 'ab_mcp_site_edition', static fn(): string => $edition );
			self::assertStringNotContainsString( 'Pro', self::text( self::card() ), $edition );
		}
	}

	/* -------------------------------------------------- what is not folded */

	/**
	 * Prüft: a loader that could not be written is said openly on the card,
	 * with the file to create.
	 * Sonst: a gap stays unnoticed under a fold.
	 */
	public function testAMissingLoaderIsSaidOpenly(): void {
		self::set( 'private' );
		self::assertStringNotContainsString( 'could not be written', self::card() );
		chmod( WPMU_PLUGIN_DIR, 0755 );
		unlink( Preview::loader_path() );
		$card = self::card();
		self::assertStringContainsString( 'could not be written to ' . Preview::loader_path(), self::text( $card, true ) );
		self::assertSame( Preview::loader_source(), self::xpath( $card )->query( '//textarea' )->item( 0 )->textContent );
	}

	/**
	 * Prüft: the question whether this is the live site stands open where the
	 * two addresses of WordPress name different sites, else under «Good to
	 * know», and not at all on an open copy.
	 * Sonst: a live site that still uses the address of its copy stays closed
	 * and nobody finds the reason.
	 */
	public function testTheQuestionForALiveSiteStandsOpenWhereTheAddressDoesNotFit(): void {
		self::assertStringNotContainsString( self::LIVE_HINT, self::text( self::card() ), 'Open: nothing is closed.' );
		self::set( 'private' );
		self::assertStringNotContainsString( self::LIVE_HINT, self::text( self::card(), true ) );
		self::assertStringContainsString( self::LIVE_HINT, self::text( self::card() ) );
		foreach ( array( 'https://www.copy.example.test' => false, 'https://live.example.test/wp' => true ) as $core => $open ) {
			$GLOBALS['ab_test_options']['siteurl'] = $core;
			$text                                  = self::text( self::card() );
			self::assertSame( $open, str_contains( self::text( self::card(), true ), self::LIVE_HINT ), $core );
			self::assertSame( 1, substr_count( $text, self::LIVE_HINT ), $core . ': once.' );
		}
	}

	/* ---------------------------------------------------- bar and live site */

	/**
	 * Prüft: the bar on top says until when the copy is shared, else that it
	 * is private, and leads to the card; an open copy has no sign.
	 * Sonst: the person works on a copy without knowing who sees it.
	 */
	public function testTheBarOnTopSaysWhoSeesTheCopy(): void {
		$bar = static function (): array {
			$bar = new class() {
				/** @var array[] */
				public array $nodes = array();
				public function add_node( array $node ): void {
					$this->nodes[] = $node;
				}
			};
			Preview::admin_bar( $bar );
			return array_column( $bar->nodes, 'title' );
		};
		self::assertSame( array(), $bar() );
		self::set( 'private' );
		self::assertSame( array( 'Private: visitors cannot see this site' ), $bar() );
		self::set( 'shared' );
		self::assertSame( array( 'Shared until ' . wp_date( 'j M, H:i', Preview::state()['until'] ) ), $bar() );
	}
}
