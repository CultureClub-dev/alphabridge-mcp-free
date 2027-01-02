<?php
/**
 * What leaves a staging copy this site makes of itself, one by one
 * (AB_MCP_Own_Copy_Quiet): its hooks are run here as they stand in its
 * wp-config.php. With WordPress, mails and a shop behind them, over HTTP:
 * tests/integration/OwnCopyQuietTest.php.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Own_Copy_Quiet as Quiet;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use WP_Error;

require_once __DIR__ . '/sync-run-stubs.php';
require_once __DIR__ . '/../includes/copy/class-own-copy-quiet.php';

final class OwnCopyQuietTest extends TestCase {

	private const ORDER = array( 'url' => 'https://example.com/staging' );

	private const SAYS = 'This is a staging copy. It sends nothing to other services; this works only on the live site.';

	/** @var array The request before the case. */
	private $server = array();

	protected function setUp(): void {
		ab_test_reset();
		$this->server               = $_SERVER;
		$GLOBALS['ab_test_switched'] = array();
	}

	protected function tearDown(): void {
		$_SERVER = $this->server;
		$_GET    = array();
		ab_test_reset();
		$GLOBALS['ab_test_using_themes'] = true;
	}

	/** The function the file puts behind this hook, last of all. */
	private static function hook( string $name ) {
		$was                  = $GLOBALS['wp_filter'] ?? null;
		$GLOBALS['wp_filter'] = array();
		eval( Quiet::text( self::ORDER ) ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- the text under test.
		$all                  = $GLOBALS['wp_filter'];
		$GLOBALS['wp_filter'] = $was;
		self::assertSame( array( PHP_INT_MAX ), array_keys( $all[ $name ] ) );
		self::assertCount( 1, $all[ $name ][ PHP_INT_MAX ] );
		return $all[ $name ][ PHP_INT_MAX ][0]['function'];
	}

	/** What it gives. */
	private static function says( string $hook, ...$args ) {
		return self::hook( $hook )( ...$args );
	}

	#[TestWith( array( 'POST', 'https://example.org/', false ) )]
	#[TestWith( array( 'post', 'https://example.org/', false ) )]
	#[TestWith( array( 'PUT', 'https://example.org/', false ) )]
	#[TestWith( array( 'OPTIONS', 'https://example.org/', false ) )]
	#[TestWith( array( '', 'https://example.org/', false ) )]
	#[TestWith( array( 'GET', 'https://example.org/', true ) )]
	#[TestWith( array( 'get', 'https://example.org/', true ) )]
	#[TestWith( array( 'Head', 'https://example.org/', true ) )]
	#[TestWith( array( null, 'https://example.org/', true ) )]
	#[TestWith( array( 'POST', 'https://example.com/wp-cron.php', true ) )]
	#[TestWith( array( 'POST', 'http://EXAMPLE.com:8080/staging/', true ) )]
	#[TestWith( array( 'POST', 'https://shop.example.com/', false ) )]
	#[TestWith( array( 'POST', 'https://example.com.example.org/', false ) )]
	#[TestWith( array( 'POST', 'https://example.org/?to=example.com', false ) )]
	#[TestWith( array( 'POST', 'http://localhost:9000/', true ) )]
	#[TestWith( array( 'POST', 'http://127.0.0.1/', true ) )]
	#[TestWith( array( 'POST', 'http://[::1]:80/', true ) )]
	#[TestWith( array( 'POST', 'http://192.0.2.1/', false ) )]
	#[TestWith( array( 'POST', 'https://wordpress.org/', true ) )]
	#[TestWith( array( 'POST', 'https://api.wordpress.org/plugins/update-check/1.1/', true ) )]
	#[TestWith( array( 'POST', 'https://notwordpress.org/', false ) )]
	#[TestWith( array( 'POST', 'https://wordpressxorg/', false ) )]
	#[TestWith( array( 'POST', 'https://www.google.com/recaptcha/api/siteverify', true ) )]
	#[TestWith( array( 'POST', 'https://www.google.com/recaptcha', false ) )]
	#[TestWith( array( 'POST', 'https://www.google.com/x/recaptcha/', false ) )]
	#[TestWith( array( 'POST', 'https://www.google.com', false ) )]
	#[TestWith( array( 'POST', 'https://www.recaptcha.net/recaptcha/api/siteverify', true ) )]
	#[TestWith( array( 'POST', 'https://recaptchaenterprise.googleapis.com/v1/projects/x/assessments?key=x', true ) )]
	#[TestWith( array( 'POST', 'https://storage.googleapis.com/', false ) )]
	#[TestWith( array( 'POST', 'https://api.hcaptcha.com/siteverify', true ) )]
	#[TestWith( array( 'POST', 'https://hcaptcha.com/siteverify', true ) )]
	#[TestWith( array( 'POST', 'https://challenges.cloudflare.com/turnstile/v0/siteverify', true ) )]
	#[TestWith( array( 'POST', 'https://api.cloudflare.com/client/v4/', false ) )]
	#[TestWith( array( 'POST', '', false ) )]
	public function testWhichRequestLeavesTheCopy( ?string $method, string $url, bool $goes ): void {
		$said = self::says( 'pre_http_request', false, null === $method ? array() : array( 'method' => $method ), $url );
		if ( $goes ) {
			self::assertFalse( $said );
			return;
		}
		self::assertInstanceOf( WP_Error::class, $said );
		self::assertSame( array( 'http_request_not_executed', self::SAYS ), array( $said->get_error_code(), $said->get_error_message() ) );
	}

	/** Something in the copy answers for the other server already: nothing would leave. */
	public function testAnAnswerThatIsThereStays(): void {
		$there = array( 'response' => array( 'code' => 200 ) );
		self::assertSame( $there, self::says( 'pre_http_request', $there, array( 'method' => 'POST' ), 'https://example.org/' ) );
	}

	/** In the language of the site, whatever signs it has. */
	public function testItSaysSoInTheLanguageOfTheSite(): void {
		$GLOBALS['ab_test_locale']       = 'fr_FR';
		$GLOBALS['ab_test_translations'] = array( self::SAYS => "L'autre \\ texte ?> \$x" );
		self::assertSame( "L'autre \\ texte ?> \$x", self::says( 'pre_http_request', false, array( 'method' => 'POST' ), 'https://example.org/' )->get_error_message() );
		self::assertSame( array( 'fr_FR', null ), $GLOBALS['ab_test_switched'] );
	}

	/** Functions of WordPress, which has none of them yet where the file names them. */
	public function testNoMailNoTaskAndNoWebhook(): void {
		foreach ( array( 'pre_wp_mail' => '__return_true', 'action_scheduler_queue_runner_concurrent_batches' => '__return_zero', 'woocommerce_webhook_should_deliver' => '__return_false' ) as $hook => $with ) {
			self::assertSame( $with, self::hook( $hook ), $hook );
		}
	}

	/** MailPoet asks this beside the kind of the site; its setting can say yes. */
	public function testNoNewsletterThatWaitsIsLetGo(): void {
		self::assertSame( '__return_false', self::hook( 'mailpoet_allow_sending_in_non_production' ) );
	}

	/** Nothing of the store of the pictures is taken away, and nothing there is written over. */
	public function testThePicturesInAStoreStayAsTheyAre(): void {
		self::assertTrue( self::says( 'as3cf_pre_handle_item_remove-provider' ) );
		$said = self::says( 'as3cf_pre_handle_item_upload' );
		self::assertInstanceOf( WP_Error::class, $said );
		self::assertSame( array( 'http_request_not_executed', self::SAYS ), array( $said->get_error_code(), $said->get_error_message() ) );
	}

	public function testOnlyWhatIsPaidByHandIsOffered(): void {
		self::assertSame( array( 'WC_Gateway_BACS', 'WC_Gateway_Cheque', 'WC_Gateway_COD' ), self::says( 'woocommerce_payment_gateways' ) );
	}

	/** The checkout of blocks has a list of its own, which a plugin may have shortened already. */
	#[TestWith( array( array( 'cheque', 'paypal', 'bacs', 'cod', 'express' ), array( 'paypal', 'express' ) ) )]
	#[TestWith( array( array( 'bacs', 'BACS', '7' ), array( 'BACS', '7' ) ) )]
	#[TestWith( array( array(), array() ) )]
	public function testOnlyWhatIsPaidByHandIsInTheCheckoutOfBlocks( array $there, array $goes ): void {
		$list = new class( $there ) {
			public $went = array();
			private $there;
			public function __construct( array $there ) {
				$this->there = array_fill_keys( $there, new \stdClass() );
			}
			public function get_all_registered(): array {
				return $this->there;
			}
			public function unregister( $name ): void {
				$this->went[] = (string) $name;
				unset( $this->there[ $name ] );
			}
		};
		self::says( 'woocommerce_blocks_payment_method_type_registration', $list );
		self::assertSame( $goes, $list->went );
	}

	/** On a page for visitors and where the checkout asks; else the settings are those that are stored. */
	#[TestWith( array( '/staging/?page_id=5', true ) )]
	#[TestWith( array( '/staging/checkout/', true ) )]
	#[TestWith( array( '/staging/?wc-ajax=checkout', true ) )]
	#[TestWith( array( '/staging/wp-json/wc/store/v1/checkout', true ) )]
	#[TestWith( array( '/staging/wp-json/wc%2Fstore/v1/checkout', true ) )]
	#[TestWith( array( '/staging/index.php?rest_route=/wc/store/v1/checkout', true ) )]
	#[TestWith( array( '/staging/index.php?rest_route=wc/store/v1/checkout', true ) )]
	#[TestWith( array( '/staging/index.php?rest_route=/wc/v3/payment_gateways', false ) )]
	#[TestWith( array( '/staging/index.php?rest_route=/alphabridge-mcp/v1/mcp&x=/wc/store/', false ) )]
	#[TestWith( array( '/staging/wp-json/alphabridge-mcp/v1/mcp', false ) )]
	#[TestWith( array( '/staging/wp-json/wc-admin/settings?x=/wp-json/wc/store/', false ) )]
	public function testWhereBankTransferIsAlwaysThere( string $address, bool $there ): void {
		$_SERVER['REQUEST_URI'] = $address;
		parse_str( (string) parse_url( $address, PHP_URL_QUERY ), $_GET );
		$free = array( 'enabled' => 'yes', 'enable_for_methods' => array(), 'enable_for_virtual' => 'yes' );
		$off  = array( 'enabled' => 'no', 'title' => 'By transfer', 'enable_for_methods' => array( 'flat_rate:1' ), 'enable_for_virtual' => 'no' );
		foreach ( array( 'option_woocommerce_bacs_settings' => array( $off, '' ), 'default_option_woocommerce_bacs_settings' => array( null, false, array() ) ) as $hook => $all ) {
			foreach ( $all as $stored ) {
				$GLOBALS['ab_test_using_themes'] = true;
				self::assertEquals( $there ? $free + ( is_array( $stored ) ? $stored : array() ) : $stored, self::says( $hook, $stored ) );
				$GLOBALS['ab_test_using_themes'] = false;
				self::assertSame( $stored, self::says( $hook, $stored ), 'in wp-admin' );
			}
		}
	}
}
