<?php
/**
 * What somebody does in a staging copy this site makes of itself reaches
 * nobody: no mail, no task that waits, no payment and no call of a webhook
 * leaves it, while a form, an order paid by bank transfer and every page work
 * (AB_MCP_Own_Copy_Quiet). It holds without AlphaBridge in the copy, and
 * nothing of this site is held.
 *
 * On two WordPress over HTTP, with what leaves each of them noted where it
 * leaves (support/own-copy-outside.php). Which request may go, one by one:
 * tests/OwnCopyQuietTest.php.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Sites;
use AB_MCP_Own_Copy_Quiet as Quiet;
use PHPUnit\Framework\TestCase;
use WP_Locale_Switcher;

require_once __DIR__ . '/support/trait-own-copy-stands.php';

final class OwnCopyQuietTest extends TestCase {

	use OwnCopyFolder {
		setUpBeforeClass as private anew;
	}
	use OwnCopyStands;

	private const ITS = 'The copy';

	/** What a request gets that the copy does not send. */
	private const HELD = array( 'http_request_not_executed', 'This is a staging copy. It sends nothing to other services; this works only on the live site.' );

	/** Who buys. */
	private const WHO = array( 'first_name' => 'Ada', 'last_name' => 'Example', 'address_1' => 'Street 1', 'city' => 'Bern', 'state' => 'BE', 'postcode' => '3000', 'country' => 'CH', 'email' => 'ada@example.com', 'phone' => '0310000000' );

	public static function setUpBeforeClass(): void {
		self::anew();
		foreach ( array( 'permalink_structure' => '/%postname%/', 'rewrite_rules' => '' ) as $name => $value ) {
			$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->options, array( 'option_value' => $value ), array( 'option_name' => $name ) );
		}
		wp_cache_flush();
	}

	public static function tearDownAfterClass(): void {
		AB_MCP_IT_Sites::reset( 'a' );
	}

	/* ------------------------------------------------------------ helpers */

	/** Both have the plugin that notes what leaves them; goes into stands() and shop(). */
	private function noted(): callable {
		return function (): void {
			$live         = WP_CONTENT_DIR . '/mu-plugins/it-outside.php';
			$this->undo[] = static function () use ( $live ): void {
				unlink( $live );
				self::sql( "DELETE FROM {$GLOBALS['wpdb']->options} WHERE option_name LIKE 'it\\_sent\\_%'" );
			};
			copy( __DIR__ . '/support/own-copy-outside.php', $live );
			copy( __DIR__ . '/support/own-copy-outside.php', self::folder( '/wp-content/mu-plugins/it-outside.php' ) );
		};
	}

	/** Whatever a shop asks for by itself, nothing that says something left the copy. */
	private static function nothing_left( string $why = '' ): void {
		self::assertSame( array(), array_values( preg_grep( '#^(?:GET|HEAD) |^POST (?:' . preg_quote( self::address(), '#' ) . '/|https?://[a-z.]*\bwordpress\.org/)#', self::left(), PREG_GREP_INVERT ) ), $why );
	}

	private static function row( string $name ): ?string {
		return self::one( "SELECT option_value FROM abs1_options WHERE option_name = '$name'" );
	}

	private static function rest(): string {
		return self::address() . '/staging/wp-json/';
	}

	/** One cup lies in the cart of somebody who is not logged in. What the block of the checkout needs to order. */
	private function buys( array $cup ): array {
		$this->cookies = array();
		$this->goes( '/staging/?wc-ajax=add_to_cart', array( 'method' => 'POST', 'body' => array( 'product_id' => $cup['id'], 'quantity' => 1 ) ) );
		$cart = $this->goes( self::rest() . 'wc/store/v1/cart' );
		self::assertCount( 1, json_decode( $cart['body'], true )['items'] ?? array(), $cart['body'] );
		return array( 'Content-Type' => 'application/json', 'Nonce' => (string) ( $cart['headers']['nonce'] ?? '' ) );
	}

	/** An order at the checkout of blocks. */
	private function orders( array $cup, string $way ): array {
		$headers = $this->buys( $cup );
		$said    = $this->goes( self::rest() . 'wc/store/v1/checkout', array( 'method' => 'POST', 'headers' => $headers, 'body' => (string) wp_json_encode( array( 'payment_method' => $way, 'billing_address' => self::WHO ) ) ) );
		return array( $said['status'], json_decode( $said['body'], true ) );
	}

	/** An order at the other checkout, a page of the copy with its shortcode: what the page says, and what the order gives. */
	private function orders_at( int $page, array $cup, string $way ): array {
		$this->buys( $cup );
		$html = $this->goes( "/staging/?page_id=$page" )['body'];
		self::assertSame( 1, preg_match( '#name="woocommerce-process-checkout-nonce" value="([^"]+)"#', $html, $nonce ), 'the checkout is there' );
		$body = array( 'payment_method' => $way, 'woocommerce-process-checkout-nonce' => $nonce[1], '_wp_http_referer' => '/' );
		foreach ( self::WHO as $name => $value ) {
			$body[ 'billing_' . $name ] = $value;
		}
		$said = $this->goes( '/staging/?wc-ajax=checkout', array( 'method' => 'POST', 'body' => $body ) );
		return array( $html, json_decode( $said['body'], true ) );
	}

	/** A page with the checkout as WooCommerce had it before its blocks. */
	private function page(): int {
		$made = $this->calls( self::rest(), 'wp/v2/pages', array( 'title' => 'Pay here', 'status' => 'publish', 'content' => '<!-- wp:shortcode -->[woocommerce_checkout]<!-- /wp:shortcode -->' ) );
		self::assertSame( 201, $made['status'], $made['body'] );
		return (int) $made['data']['id'];
	}

	/* ------------------------------------------------------- what goes out */

	public function testNoMailLeavesTheCopy(): void {
		$this->stands( 'htaccess', $this->noted() );
		$mail = array( 'ada@example.com', 'Hello', 'A text' );
		self::assertTrue( $this->call( '', 'wp_mail', $mail ) );
		self::assertSame( array( 'mail ada@example.com' ), self::left( self::live_prefix() ) );
		foreach ( array( true, false ) as $with ) {
			$with || self::sql( "UPDATE abs1_options SET option_value = 'a:0:{}' WHERE option_name = 'active_plugins'" );
			self::assertSame( $with, $this->call( '/staging', 'defined', array( 'AB_MCP_VERSION' ) ), 'AlphaBridge runs in the copy' );
			self::assertTrue( $this->call( '/staging', 'wp_mail', $mail ), 'whoever sends it goes on' );
			self::assertSame( array(), self::left() );
		}
	}

	public function testOnlyWhatReadsOrComesBackLeavesTheCopy(): void {
		$this->stands( 'htaccess', $this->noted() );
		$foreign = 'http://example.org/it-outside';
		$own     = self::address() . '/?p=1';
		$stays   = array( 'POST ' . $foreign, 'post ' . $foreign, 'PUT ' . $foreign, 'DELETE ' . $foreign, 'POST http://wordpress.org.example.org/', 'POST http://www.google.com/it-outside' );
		$goes    = array( 'GET ' . $foreign, 'get ' . $foreign, 'HEAD ' . $foreign, 'POST ' . $own, 'POST ' . self::address() . '/staging/', 'POST http://localhost/?p=1', 'POST http://api.wordpress.org/it-updates', 'POST http://www.google.com/recaptcha/api/siteverify', 'POST http://www.recaptcha.net/recaptcha/api/siteverify', 'POST http://recaptchaenterprise.googleapis.com/v1/projects/it/assessments', 'POST http://api.hcaptcha.com/siteverify', 'POST http://hcaptcha.com/siteverify', 'POST http://challenges.cloudflare.com/turnstile/v0/siteverify' );
		$ask     = function ( string $in, string $request ) {
			list( $method, $url ) = explode( ' ', $request );
			return $this->call( $in, 'wp_remote_request', array( $url, array( 'method' => $method, 'redirection' => 0, 'timeout' => 30 ) ) );
		};
		// This site sends whatever it is asked to.
		foreach ( $stays as $request ) {
			self::assertNotSame( self::HELD, $ask( '', $request ), $request );
		}
		self::assertEqualsCanonicalizing( $stays, self::left( self::live_prefix() ) );
		self::assertContains( 'live POST /it-outside', self::ran(), 'it gets there' );
		foreach ( array( true, false ) as $with ) {
			$with || self::sql( "UPDATE abs1_options SET option_value = 'a:0:{}' WHERE option_name = 'active_plugins'" );
			$page = $this->goes( '/staging/' );
			self::assertSame( 200, $page['status'] );
			self::assertDoesNotMatchRegularExpression( '#<b>(?:Warning|Notice|Deprecated|Fatal error)</b>#', $page['body'] );
			self::left();
			self::ran();
			foreach ( $stays as $request ) {
				self::assertSame( self::HELD, $ask( '/staging', $request ), $request );
			}
			self::assertSame( array(), self::left() );
			foreach ( $goes as $request ) {
				self::assertNotSame( self::HELD, $ask( '/staging', $request ), $request );
			}
			self::assertEqualsCanonicalizing( $goes, self::left() );
			$ran = self::ran();
			self::assertSame( array(), preg_grep( '#^live (?!GET|HEAD).* /it-outside#i', $ran ) );
			self::assertContains( 'live GET /it-outside', $ran );
			self::assertContains( 'live POST /turnstile/v0/siteverify', $ran );
		}
	}

	/** Whoever makes the copy may read wp-admin in another language. */
	public function testWhatARequestGetsIsSaidInTheLanguageOfTheSite(): void {
		$this->filter( 'get_available_languages', static fn( array $all ): array => array_merge( $all, array( 'de_DE' ) ) );
		$this->filter( 'locale', static fn(): string => 'de_DE' );
		$this->filter( 'pre_determine_locale', static fn(): string => 'en_US' );
		$own                           = $GLOBALS['wp_locale_switcher'];
		$this->undo[]                  = static function () use ( $own ): void {
			$GLOBALS['wp_locale_switcher'] = $own;
		};
		$GLOBALS['wp_locale_switcher'] = new WP_Locale_Switcher();
		self::assertStringContainsString( "new WP_Error( 'http_request_not_executed', 'Das ist eine Staging-Kopie; sie sendet nichts", Quiet::text( array( 'url' => self::address() . '/staging' ) ) );
		self::assertSame( self::HELD[1], __( self::HELD[1], 'alphabridge-mcp' ), 'the person reads on in English' ); // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- the sentence of this file.
	}

	/* -------------------------------------------------------------- a shop */

	/** Neither the list itself nor the request a page of wp-admin starts for it takes a task; «Run» at a single one still does. */
	public function testATaskThatIsDueWaits(): void {
		$this->shop( 'htaccess', $this->noted() );
		$task = $this->call( '/staging', 'as_enqueue_async_action', array( 'it_due', array( 'waits' ) ) );
		self::assertGreaterThan( 0, $task );
		$ran = static fn(): array => self::took( 'abs1_', 'it_ran_' );
		$this->call( '/staging', 'do_action', array( 'action_scheduler_run_queue', 'WP Cron' ) );
		self::assertSame( array(), $ran() );
		$this->goes( '/staging/wp-admin/index.php' );
		$nonce = $this->call( '/staging', 'wp_create_nonce', array( 'as_async_request_queue_runner' ) );
		self::assertSame( 200, $this->goes( '/staging/wp-admin/admin-ajax.php?action=as_async_request_queue_runner&nonce=' . $nonce )['status'] );
		self::assertSame( array(), $ran() );
		$this->call( '/staging', 'ab_it_run', array( $task ) );
		self::assertSame( array( 'waits' ), $ran() );
	}

	public function testAWayToPayOfAPluginIsNotOfferedAndNeverTaken(): void {
		$cup  = $this->shop( 'htaccess', $this->noted() );
		$page = $this->page();
		self::left();
		foreach ( array( 'it_named', 'it_made' ) as $way ) {
			list( $html, $said ) = $this->orders_at( $page, $cup, $way );
			self::assertStringNotContainsString( $way, $html );
			self::assertStringContainsString( 'payment_method_bacs', $html );
			self::assertSame( 'failure', $said['result'] ?? null, (string) wp_json_encode( $said ) );
			$this->buys( $cup );
			$blocks = $this->goes( '/staging/?page_id=' . self::row( 'woocommerce_checkout_page_id' ) )['body'];
			self::assertStringContainsString( 'paymentMethodSortOrder', rawurldecode( $blocks ) );
			self::assertStringNotContainsString( $way, rawurldecode( $blocks ) );
			list( $status, $said ) = $this->orders( $cup, $way );
			self::assertSame( 400, $status, (string) wp_json_encode( $said ) );
		}
		self::nothing_left();
	}

	/** WooCommerce takes a payment PayPal has authorised when its order is completed. */
	public function testAnAuthorisedPaymentIsNotTaken(): void {
		$this->shop( 'htaccess', $this->noted() );
		$set = array( 'enabled' => 'yes', 'email' => 'shop@example.com', 'testmode' => 'no', 'paymentaction' => 'authorization', 'api_username' => 'it', 'api_password' => 'it', 'api_signature' => 'it' );
		self::sql( $GLOBALS['wpdb']->prepare( "REPLACE INTO abs1_options ( option_name, option_value, autoload ) VALUES ( 'woocommerce_paypal_settings', %s, 'on' )", serialize( $set ) ) );
		$order = $this->calls( self::rest(), 'wc/v3/orders', array( 'status' => 'on-hold', 'payment_method' => 'paypal', 'transaction_id' => 'IT1', 'billing' => self::WHO, 'meta_data' => array( array( 'key' => '_paypal_status', 'value' => 'pending' ) ) ) );
		self::assertSame( 201, $order['status'], $order['body'] );
		self::left();
		$done = $this->calls( self::rest(), 'wc/v3/orders/' . $order['data']['id'], array( 'status' => 'completed' ) );
		self::assertSame( array( 200, 'completed' ), array( $done['status'], $done['data']['status'] ?? null ) );
		self::nothing_left();
	}

	public function testNoWebhookIsCalled(): void {
		$this->shop( 'htaccess', $this->noted() );
		self::left();
		$hook = $this->calls( self::rest(), 'wc/v3/webhooks', array( 'topic' => 'order.created', 'delivery_url' => 'http://example.org/it-outside', 'status' => 'active' ) );
		self::assertSame( 201, $hook['status'], $hook['body'] );
		self::nothing_left( 'as it is switched on' );
		$order = $this->calls( self::rest(), 'wc/v3/orders', array( 'status' => 'processing', 'payment_method' => 'bacs', 'billing' => self::WHO ) );
		self::assertSame( 201, $order['status'], $order['body'] );
		self::assertSame( '0', self::one( "SELECT COUNT(*) FROM abs1_actionscheduler_actions WHERE hook = 'woocommerce_deliver_webhook_async'" ), 'none waits' );
		$this->call( '/staging', 'do_action', array( 'action_scheduler_run_queue', 'WP Cron' ) );
		self::nothing_left( 'as an order comes' );
		self::assertSame( array( 'active', '0' ), array( self::one( 'SELECT status FROM abs1_wc_webhooks' ), self::one( 'SELECT failure_count FROM abs1_wc_webhooks' ) ) );
	}

	/** Also where this site does not offer it, or only for some orders; and what is stored stays, so it is not taken over. */
	public function testAnOrderPaidByBankTransferWorksAtBothCheckouts(): void {
		$cup  = $this->shop( 'htaccess', $this->noted() );
		$page = $this->page();
		$off  = serialize( array( 'enabled' => 'no', 'title' => 'By transfer', 'enable_for_methods' => array( 'it:1' ), 'enable_for_virtual' => 'no' ) );
		self::left();
		foreach ( array( null, $off ) as $stored ) {
			self::sql( "DELETE FROM abs1_options WHERE option_name = 'woocommerce_bacs_settings'" );
			null === $stored || self::sql( $GLOBALS['wpdb']->prepare( "INSERT INTO abs1_options ( option_name, option_value, autoload ) VALUES ( 'woocommerce_bacs_settings', %s, 'on' )", $stored ) );
			list( $html, $said ) = $this->orders_at( $page, $cup, 'bacs' );
			self::assertStringContainsString( null === $stored ? 'Direct bank transfer' : 'By transfer', $html );
			self::assertSame( 'success', $said['result'] ?? null, (string) wp_json_encode( $said ) );
			$thanks = $this->goes( $said['redirect'] );
			self::assertSame( 200, $thanks['status'] );
			self::assertStringContainsString( self::ITS, $thanks['body'] );
			list( $status, $said ) = $this->orders( $cup, 'bacs' );
			self::assertSame( array( 200, 'on-hold' ), array( $status, $said['status'] ?? null ), (string) wp_json_encode( $said ) );
			self::assertSame( $stored, self::row( 'woocommerce_bacs_settings' ) );
			// Where it could be saved or taken over, it is what is stored.
			foreach ( array( '/wp-admin/admin-ajax.php', '/index.php?rest_route=/alphabridge-mcp/v1/mcp', '/wp-json/alphabridge-mcp/v1/mcp', '/wp-json/wc/v3/payment_gateways' ) as $path ) {
				self::assertSame( null === $stored ? false : unserialize( $stored ), $this->call( '/staging', 'get_option', array( 'woocommerce_bacs_settings' ), $path ), $path );
			}
		}
		self::assertSame( '4', self::one( "SELECT COUNT(*) FROM abs1_wc_orders WHERE payment_method = 'bacs'" ) );
		self::nothing_left( 'no mail of an order either' );
	}
}
