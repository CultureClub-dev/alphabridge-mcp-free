<?php
/**
 * What this site does with a request that is for the staging copy it made of
 * itself, address by address (AB_MCP_Own_Copy_Forward), and which rest of an
 * address the copy takes (AB_MCP_Own_Copy_Inside). answer() ends the request,
 * so it runs in a process of its own, with a database that knows one order.
 * With two WordPress behind a web server:
 * tests/integration/OwnCopyAddressesTest.php.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Own_Copy_Forward as Forward;
use AB_MCP_Own_Copy_Inside as Inside;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

require_once __DIR__ . '/../includes/copy/class-own-copy-forward.php';
require_once __DIR__ . '/../includes/copy/class-own-copy-inside.php';

final class OwnCopyForwardTest extends TestCase {

	private const ID = '0123456789abcdef0123456789abcdef';

	/** @var string The folder of WordPress of the case. */
	private $root = '';

	protected function setUp(): void {
		$this->root = sys_get_temp_dir() . '/ab-own-forward-' . bin2hex( random_bytes( 6 ) );
		mkdir( $this->root . '/staging', 0755, true );
	}

	protected function tearDown(): void {
		foreach ( array( '/staging/wp-config.php', '/request.php' ) as $file ) {
			if ( is_file( $this->root . $file ) ) {
				unlink( $this->root . $file );
			}
		}
		rmdir( $this->root . '/staging' );
		rmdir( $this->root );
	}

	/** What a request gets of this site: the code of its answer, false for none yet, and whether WordPress goes on with it. */
	private function request( string $method, string $uri, string $badge = self::ID, string $url = 'https://example.com/staging' ): array {
		file_put_contents( $this->root . '/staging/wp-config.php', "<?php\ndefine( 'AB_MCP_OWN_COPY', '$badge' );\n" );
		$order = array( 'id' => self::ID, 'user_id' => 1, 'of' => '', 'began' => 1, 'until' => 2, 'name' => 'staging', 'url' => $url, 'prefix' => 'abs1_', 'step' => 'report', 'at' => array(), 'figures' => array(), 'state' => 'done', 'code' => '', 'rev' => 9 );
		file_put_contents(
			$this->root . '/request.php',
			'<?php define( "ABSPATH", __DIR__ . "/" ); $_SERVER["REQUEST_METHOD"] = ' . var_export( $method, true ) . '; $_SERVER["REQUEST_URI"] = ' . var_export( $uri, true ) . ';
			function get_option( $name ) { return "ab_mcp_own_copy_path" === $name ? "/staging" : ""; }
			function wp_parse_url( $url, $part ) { return parse_url( $url, $part ); }
			function wp_normalize_path( $path ) { return $path; }
			function untrailingslashit( $path ) { return rtrim( $path, "/" ); }
			$wpdb = new class() { public $options = "wp_options"; public function suppress_errors( $is ) { return $is; } public function prepare( $sql ) { return $sql; } public function query( $sql ) { return 1; } public function get_var( $sql ) { return ' . var_export( json_encode( $order ), true ) . '; } };
			$went_on = false;
			register_shutdown_function( static function () use ( &$went_on ) { echo json_encode( array( http_response_code(), $went_on ) ); } );
			require ' . var_export( dirname( __DIR__ ) . '/includes/copy/class-own-copy-forward.php', true ) . ';
			AB_MCP_Own_Copy_Forward::answer();
			$went_on = true;'
		);
		exec( escapeshellarg( PHP_BINARY ) . ' -d display_errors=1 ' . escapeshellarg( $this->root . '/request.php' ), $out, $status );
		self::assertSame( 0, $status );
		return (array) json_decode( implode( "\n", $out ), true );
	}

	/** Nothing of this site goes on with a request that is for the copy, whatever its method. */
	public function testARequestForTheCopyEndsHere(): void {
		foreach ( array( 'GET' => 302, 'HEAD' => 302, 'POST' => 307, 'PUT' => 307, 'PATCH' => 307, 'DELETE' => 307, 'OPTIONS' => 307, 'post' => 307 ) as $method => $code ) {
			self::assertSame( array( $code, false ), $this->request( $method, '/staging/contact/?a=1' ), $method );
		}
		self::assertSame( array( 404, false ), $this->request( 'POST', '/staging/' ) );
	}

	/** What is none of the copy, or has no copy any more, is for this site. */
	public function testEveryOtherRequestIsForThisSite(): void {
		$on = array( false, true );
		self::assertSame( $on, $this->request( 'GET', '/staging/' ), 'its folder, which a web server gives by itself' );
		self::assertSame( $on, $this->request( 'POST', '/contact/' ) );
		self::assertSame( $on, $this->request( 'POST', '/staging-tipps/' ) );
		self::assertSame( $on, $this->request( 'POST', '/staging/contact/', str_repeat( 'f', 32 ) ), 'the folder is the one of another order' );
		self::assertSame( $on, $this->request( 'POST', '/staging/contact/', self::ID, 'https://example.com/staging-2' ), 'the order has another copy' );
	}

	#[TestWith( array( '/staging', '/staging/contact/', '/staging/?ab_mcp_at=contact%2F' ) )]
	#[TestWith( array( '/staging', '/staging/a/b?x=1&y[]=2', '/staging/?ab_mcp_at=a%2Fb&x=1&y[]=2' ) )]
	#[TestWith( array( '/staging', '/staging/%C3%BCber-uns/', '/staging/?ab_mcp_at=%C3%BCber-uns%2F' ) )]
	#[TestWith( array( '/staging', '/staging//foreign.example/', '/staging/?ab_mcp_at=foreign.example%2F' ) )]
	#[TestWith( array( '/staging', '//staging/contact/', '/staging/?ab_mcp_at=contact%2F' ) )]
	#[TestWith( array( '/staging', '/%73taging/contact/', '/staging/?ab_mcp_at=contact%2F' ) )]
	#[TestWith( array( '/staging', '/staging/a%0D%0AX-It:1', '/staging/?ab_mcp_at=a%0D%0AX-It%3A1' ) )]
	#[TestWith( array( '/staging', '/staging', '' ) )]
	#[TestWith( array( '/staging', '/staging/?a=1', '' ) )]
	#[TestWith( array( '/staging', '/staging?ab_mcp_at=contact', '' ) )]
	#[TestWith( array( '/blog/staging', '/blog/staging/contact/', '/blog/staging/?ab_mcp_at=contact%2F' ) )]
	#[TestWith( array( '/blog/staging', '/staging/contact/', null ) )]
	#[TestWith( array( '/mein%20bl%C3%B6g/staging', '/mein%20bl%c3%b6g/staging/contact/', '/mein%20bl%C3%B6g/staging/?ab_mcp_at=contact%2F' ) )]
	#[TestWith( array( '/staging', '/staging-tipps/', null ) )]
	#[TestWith( array( '/staging', '/staging.html', null ) )]
	#[TestWith( array( '/staging', '/a/staging/contact/', null ) )]
	#[TestWith( array( '/staging', '/?p=/staging/contact/', null ) )]
	#[TestWith( array( '/staging', '', null ) )]
	#[TestWith( array( '', '/contact/', null ) )]
	public function testWhereAnAddressOfThisSiteLeadsInTheCopy( string $its, string $uri, ?string $to ): void {
		self::assertSame( $to, Forward::to( $its, $uri ) );
	}

	public function testTheCopyTakesOnlyTheRestOfAnAddressOfItsOwn(): void {
		$takes = static fn( string $rest ): bool => ( new ReflectionMethod( Inside::class, 'leads_inside' ) )->invoke( null, $rest );
		foreach ( array( 'contact/', 'a/b/c', 'über-uns/', 'a b', 'wp-json/wp/v2/pages/1', 'a.html', '2027/01/02/a:b/' ) as $rest ) {
			self::assertTrue( $takes( $rest ), $rest );
		}
		foreach ( array( '', '/', '//foreign.example', '/contact/', '\\foreign.example', '/\\foreign.example', 'https://foreign.example', 'HTTPS:foreign.example', 'javascript:alert(1)', '..', '../a', 'a/../b', "a\nb", "a\rb", "\n//foreign.example", "a\0", "a\x7f" ) as $rest ) {
			self::assertFalse( $takes( $rest ), rawurlencode( $rest ) );
		}
	}
}
