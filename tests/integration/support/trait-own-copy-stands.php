<?php
/**
 * What the cases of a staging copy that stands share (OwnCopyFolder): a copy
 * with every row and a WordPress of its own, open to everybody
 * (stands()), and a browser that goes to it (goes()). The class that uses it
 * says what the copy is called (ITS).
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Sites;
use AB_MCP_Own_Copy as Copy;
use AB_MCP_Own_Copy_Addresses as Addresses;
use AB_MCP_Own_Copy_Config as Config;
use AB_MCP_Own_Copy_Forward as Forward;

require_once __DIR__ . '/trait-own-copy-folder.php';
foreach ( array( 'addresses', 'forward', 'inside' ) as $name ) {
	if ( is_file( AB_MCP_DIR . "includes/copy/class-own-copy-$name.php" ) ) {
		require_once AB_MCP_DIR . "includes/copy/class-own-copy-$name.php";
	}
}

trait OwnCopyStands {

	/** @var array<string,string> The cookies of the browser, each as name=value. */
	private $cookies = array();

	/** The sites have this web server until the end of the case. */
	private function web_server( string $is ): void {
		$file = self::ways();
		if ( ! is_file( $file ) ) {
			$this->undo[] = static fn() => array_map( 'unlink', array_filter( array( $file, $file . '.log' ), 'is_file' ) );
		}
		file_put_contents( $file, $is );
	}

	private static function ways(): string {
		return dirname( AB_MCP_IT_Sites::docroot( 'a' ) ) . '/run/server-' . basename( AB_MCP_IT_Sites::docroot( 'a' ) );
	}

	/** What PHP ran for since the last time: who got it, the method and the address. */
	private static function ran(): array {
		$log = self::ways() . '.log';
		$ran = is_file( $log ) ? (array) file( $log, FILE_IGNORE_NEW_LINES ) : array();
		file_put_contents( $log, '' );
		return $ran;
	}

	/** Every request since the last time went to the copy. */
	private static function only_the_copy( string $why = '' ): void {
		$ran = self::ran();
		self::assertNotSame( array(), $ran, $why );
		self::assertSame( array(), preg_grep( '/^copy /', $ran, PREG_GREP_INVERT ), $why );
	}

	/** The folder of the copy has a WordPress, most of it as links to the one of this site. */
	private static function linked(): void {
		foreach ( (array) glob( ABSPATH . '*.php' ) as $file ) {
			if ( 'wp-config.php' !== basename( $file ) ) {
				copy( $file, self::folder( '/' . basename( $file ) ) );
			}
		}
		exec( 'cp -R ' . escapeshellarg( ABSPATH . 'wp-admin' ) . ' ' . escapeshellarg( self::folder( '/wp-admin' ) ), $out, $failed );
		self::assertSame( 0, $failed );
		symlink( ABSPATH . 'wp-includes', self::folder( '/wp-includes' ) );
		mkdir( self::folder( '/wp-content/mu-plugins' ), 0755, true );
		mkdir( self::folder( '/wp-content/plugins' ) );
		symlink( WP_CONTENT_DIR . '/themes', self::folder( '/wp-content/themes' ) );
		foreach ( (array) glob( WP_PLUGIN_DIR . '/*' ) as $plugin ) {
			symlink( $plugin, self::folder( '/wp-content/plugins/' . basename( $plugin ) ) );
		}
	}

	/** A copy with every row and a WordPress of its own stands, open to everybody and with a name of its own. What the worker says of its addresses. */
	private function stands( string $server, ?callable $before = null ): string {
		global $wpdb;
		$this->web_server( $server );
		$live         = WP_CONTENT_DIR . '/mu-plugins';
		$made         = ! is_dir( $live ) && mkdir( $live );
		$this->undo[] = static function () use ( $live, $made ): void {
			unlink( $live . '/it-visits.php' );
			$made && rmdir( $live );
			foreach ( array( 'it_took_', 'it_added_' ) as $name ) {
				self::sql( "DELETE FROM {$GLOBALS['wpdb']->options} WHERE option_name LIKE '$name%'" );
			}
		};
		copy( __DIR__ . '/own-copy-visits.php', $live . '/it-visits.php' );
		if ( class_exists( Forward::class, false ) ) {
			$this->undo[] = static fn() => Forward::off();
		}
		self::at_config_with_rows();
		self::made();
		self::linked();
		copy( __DIR__ . '/own-copy-visits.php', self::folder( '/wp-content/mu-plugins/it-visits.php' ) );
		self::sql( $wpdb->prepare( "UPDATE abs1_options SET option_value = %s WHERE option_name = 'blogname'", self::ITS ) );
		if ( null !== $before ) {
			$before();
		}
		$way = '';
		if ( class_exists( Addresses::class, false ) ) {
			$done = static fn(): array => array( 'done' => true, 'at' => array(), 'code' => '' );
			$said = Copy::go_on( Copy::state()['id'], array( 'files' => $done, 'report' => static function ( array $order ) use ( &$way ): array {
				$said = Addresses::run( $order );
				if ( $said['done'] ) {
					$way = $said['at']['addresses'];
					self::assertSame( '', Config::open( $order ) );
				}
				return $said;
			}, 'state' => $done, 'open' => $done ) );
			self::assertSame( array( 'state' => 'done', 'code' => '' ), $said );
		} else {
			$file = self::folder( '/wp-config.php' );
			file_put_contents( $file, "<?php\n" . explode( Config::READY, (string) file_get_contents( $file ), 2 )[1] );
		}
		self::ran();
		return $way;
	}

	/** One request as a browser makes it, with its cookies, and every redirect it follows: the last answer, its address, and where each redirect led (hops). */
	private function goes( string $address, array $args = array() ): array {
		$hops = array();
		$url  = 0 === strpos( $address, '/' ) ? self::address() . $address : $address;
		for ( $n = 0; $n < 6; $n++ ) {
			$args['headers']['Cookie'] = implode( '; ', $this->cookies );
			$said                      = wp_remote_request( $url, $args + array( 'method' => 'GET', 'redirection' => 0, 'timeout' => 60 ) );
			self::assertIsArray( $said, $url );
			foreach ( (array) ( wp_remote_retrieve_headers( $said )['set-cookie'] ?? array() ) as $cookie ) {
				list( $name, $value )   = explode( '=', explode( ';', $cookie )[0], 2 );
				$this->cookies[ $name ] = "$name=$value";
			}
			$status = (int) wp_remote_retrieve_response_code( $said );
			$to     = (string) wp_remote_retrieve_header( $said, 'location' );
			if ( $status < 300 || $status > 399 || '' === $to ) {
				break;
			}
			$hops[] = $status . ' ' . $to;
			$url    = 0 === strpos( $to, '/' ) ? self::address() . $to : $to;
			if ( 303 === $status || ( $status < 303 && 'POST' === ( $args['method'] ?? '' ) ) ) {
				$args = array_diff_key( array( 'method' => 'GET' ) + $args, array( 'body' => '' ) );
			}
		}
		return array( 'status' => $status, 'body' => (string) wp_remote_retrieve_body( $said ), 'url' => $url, 'hops' => $hops, 'headers' => wp_remote_retrieve_headers( $said )->getAll() );
	}

	/** One request without what follows. */
	private function goes_once( string $path, array $args = array() ): array {
		$said = wp_remote_request( self::address() . $path, $args + array( 'redirection' => 0, 'timeout' => 60 ) );
		self::assertIsArray( $said );
		return array( 'status' => (int) wp_remote_retrieve_response_code( $said ), 'body' => (string) wp_remote_retrieve_body( $said ), 'headers' => wp_remote_retrieve_headers( $said )->getAll() );
	}

	/** What the forms and the addresses of it_add left in the options of this WordPress. */
	private static function took( string $prefix, string $name = 'it_took_' ): array {
		return $GLOBALS['wpdb']->get_col( "SELECT option_value FROM {$prefix}options WHERE option_name LIKE '$name%' ORDER BY option_value" );
	}

	private static function live_prefix(): string {
		return (string) $GLOBALS['wpdb']->prefix;
	}

	/** An administrator is logged in to the copy, or to this site (''). */
	private function logs_in( string $in = '/staging' ): void {
		$this->goes( "$in/wp-login.php" );
		$said = $this->goes( "$in/wp-login.php", array( 'method' => 'POST', 'body' => array( 'log' => AB_MCP_IT_Sites::credential( 'a', 'login' ), 'pwd' => AB_MCP_IT_Sites::credential( 'a', 'password' ), 'testcookie' => '1', 'redirect_to' => self::address() . "$in/wp-admin/" ) ) );
		self::assertSame( 200, $said['status'], substr( $said['body'], 0, 300 ) );
		self::assertStringContainsString( 'id="adminmenu"', $said['body'] );
	}

	/** An administrator switches on a plugin that lies there. */
	private function switches_on( string $plugin, string $in = '/staging' ): void {
		$plugins = $this->goes( "$in/wp-admin/plugins.php" )['body'];
		self::assertSame( 1, preg_match( '#href="(plugins\.php\?action=activate&amp;plugin=' . $plugin . '[^"]+)"#', $plugins, $activate ), $plugin );
		self::assertSame( 200, $this->goes( "$in/wp-admin/" . html_entity_decode( $activate[1] ) )['status'] );
	}

	/** What a function gives in the copy, or in this site (''), where support/own-copy-outside.php runs. */
	private function call( string $in, string $name, array $args = array(), string $path = '/' ) {
		$said = $this->goes( $in . $path, array( 'method' => 'POST', 'body' => array( 'it_call' => $name, 'it_args' => wp_json_encode( $args ) ) ) );
		self::assertSame( 200, $said['status'], $name . ': ' . $said['body'] );
		$all = json_decode( $said['body'], true );
		self::assertSame( JSON_ERROR_NONE, json_last_error(), $said['body'] );
		return $all;
	}

	/** What left the WordPress with this prefix since the last time. */
	private static function left( string $prefix = 'abs1_' ): array {
		$left = self::took( $prefix, 'it_sent_' );
		self::sql( "DELETE FROM {$prefix}options WHERE option_name LIKE 'it\\_sent\\_%'" );
		return $left;
	}

	/** A call of the REST API as the editor of the copy makes it. */
	private function calls( string $root, string $route, array $data ): array {
		$nonce = $this->goes( '/staging/wp-admin/admin-ajax.php?action=rest-nonce' )['body'];
		$said  = $this->goes( $root . $route, array( 'method' => 'POST', 'headers' => array( 'X-WP-Nonce' => $nonce, 'Content-Type' => 'application/json' ), 'body' => (string) wp_json_encode( $data ) ) );
		return array( 'data' => json_decode( $said['body'], true ) ) + $said;
	}

	/** A copy with a shop, where the environment names the folder of WooCommerce (AB_IT_WOOCOMMERCE); an administrator is logged in. The product it sells. */
	private function shop( string $server, ?callable $before = null ): array {
		$shop = (string) getenv( 'AB_IT_WOOCOMMERCE' );
		if ( '' === $shop || ! is_file( $shop . '/woocommerce.php' ) ) {
			self::markTestSkipped( 'No WooCommerce here.' );
		}
		$this->stands( $server, static function () use ( $shop, $before ): void {
			symlink( $shop, self::folder( '/wp-content/plugins/woocommerce' ) );
			null === $before || $before();
		} );
		$this->logs_in();
		$this->switches_on( 'woocommerce' );
		$this->goes( '/staging/wp-admin/admin.php?page=wc-settings' );
		$made = $this->calls( self::address() . '/staging/index.php?rest_route=/', 'wc/v3/products', array( 'name' => 'A cup', 'type' => 'simple', 'regular_price' => '12.00', 'status' => 'publish', 'virtual' => true ) );
		self::assertSame( 201, $made['status'], $made['body'] );
		self::sql( "UPDATE abs1_options SET option_value = 'no' WHERE option_name = 'woocommerce_coming_soon'" );
		return $made['data'];
	}
}
