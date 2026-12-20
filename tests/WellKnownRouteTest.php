<?php
/**
 * The two REST routes under which a site in a subfolder of its host serves
 * its own well-known documents (AB_MCP_OAuth::register_routes(),
 * WELL_KNOWN_ROUTES): the site at the root fetches them there to relay them,
 * so the subfolder needs no /.well-known/ of its own. A site at the root
 * gets no new route. Dispatched through the emulated REST server
 * (ab_test_rest_dispatch()), as WordPress serves a route. The 401 of a site
 * in a subfolder with pretty permalinks names the route of its resource
 * metadata (AB_MCP_OAuth::resource_metadata_url()).
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_OAuth;
use AB_MCP_Preview_Protection;
use AB_MCP_Settings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WP_REST_Request;

require_once __DIR__ . '/../includes/class-page-cache.php';
require_once __DIR__ . '/../includes/class-preview-protection.php';
require_once __DIR__ . '/support/well-known-challenge.php';

final class WellKnownRouteTest extends TestCase {

	private const SUB = 'https://example.test/staging/123';

	protected function setUp(): void {
		ab_test_reset();
	}

	protected function tearDown(): void {
		ab_test_reset();
	}

	/**
	 * Sites at the root of their host.
	 *
	 * @return array<string,array{0:string,1:?string,2:string}> home, site_url (null: the home), REST base
	 */
	public static function roots(): array {
		return array(
			'root'                   => array( 'https://example.test', null, 'https://example.test/wp-json/' ),
			'root, plain permalinks' => array( 'https://example.test', null, 'https://example.test/?rest_route=/' ),
			'root, core in /wp'      => array( 'https://example.test', 'https://example.test/wp', 'https://example.test/wp-json/' ),
			'root, home with a /'    => array( 'https://example.test/', null, 'https://example.test/wp-json/' ),
		);
	}

	/**
	 * Prüft: a site at the root (pretty or plain permalinks, its core in /wp,
	 * a home with a slash at the end) registers the three OAuth routes it
	 * had, and no route of the well-known documents. Sonst: a site at the
	 * root, the common case, would after the update offer two new public
	 * routes and could sign clients in differently than before.
	 */
	#[DataProvider( 'roots' )]
	public function testASiteAtTheRootGetsNoNewRoute( string $home, ?string $site, string $rest ): void {
		$GLOBALS['ab_test_home']      = $home;
		$GLOBALS['ab_test_rest_base'] = $rest;
		if ( null !== $site ) {
			$GLOBALS['ab_test_site_url'] = $site;
		}

		AB_MCP_OAuth::register_routes();

		self::assertSame( array( '/oauth/register', '/oauth/token', '/oauth/revoke' ), array_column( $GLOBALS['ab_test_routes'], 'route' ) );
	}

	/**
	 * A site in a subfolder.
	 *
	 * @return array<string,array{0:string,1:string}> REST base, its MCP resource
	 */
	public static function subfolders(): array {
		return array(
			'pretty permalinks' => array( self::SUB . '/wp-json/', self::SUB . '/wp-json/alphabridge/v1/mcp' ),
			'plain permalinks'  => array( self::SUB . '/?rest_route=/', self::SUB . '/?rest_route=/alphabridge/v1/mcp' ),
		);
	}

	/**
	 * Prüft: a site in a subfolder serves under each of the two routes, for a
	 * GET of anyone, exactly its own document (its issuer, its resource),
	 * from the document function itself, without fetching anything, and the
	 * preview protection lets both routes through. Sonst: the site at the
	 * root would relay another site's sign-in, or none, and a client would
	 * sign in at the wrong site or not at all.
	 */
	#[DataProvider( 'subfolders' )]
	public function testASiteInASubfolderServesItsOwnDocumentsUnderTheTwoRoutes( string $rest, string $resource ): void {
		$GLOBALS['ab_test_home']      = self::SUB;
		$GLOBALS['ab_test_rest_base'] = $rest;

		AB_MCP_OAuth::register_routes();

		$routes = array(
			'/oauth/authorization-server' => array( AB_MCP_OAuth::class, 'metadata' ),
			'/oauth/protected-resource'   => array( AB_MCP_OAuth::class, 'resource_metadata' ),
		);
		foreach ( $routes as $route => $callable ) {
			$entry = array_values( array_filter( $GLOBALS['ab_test_routes'], static fn( array $r ): bool => $route === $r['route'] ) );
			self::assertCount( 1, $entry, $route );
			self::assertSame( 'alphabridge/v1', $entry[0]['namespace'] );
			self::assertSame( 'GET', $entry[0]['args']['methods'] );
			self::assertSame( '__return_true', $entry[0]['args']['permission_callback'] );
			self::assertSame( $callable, $entry[0]['args']['callback'], 'The document function itself, nothing around it.' );

			$request = new WP_REST_Request();
			$request->set_method( 'GET' );
			$request->set_route( '/alphabridge/v1' . $route );
			$response = ab_test_rest_dispatch( $request );

			self::assertSame( 200, $response->get_status(), $route );
			self::assertSame( $callable(), $response->get_data(), $route );
			AB_MCP_Settings::set( AB_MCP_Preview_Protection::KEY, array( 'on' => true, 'hash' => 'test', 'site' => AB_MCP_Settings::this_site_mark() ) );
			$had_wp = array_key_exists( 'wp', $GLOBALS );
			$saved_wp = $GLOBALS['wp'] ?? null;
			try {
				$GLOBALS['wp'] = (object) array( 'query_vars' => array( 'rest_route' => '/wp/v2/posts' ) );
				self::assertInstanceOf( \WP_Error::class, AB_MCP_Preview_Protection::gate_rest( null ) );
				$GLOBALS['wp']->query_vars['rest_route'] = $request->get_route();
				self::assertNull( AB_MCP_Preview_Protection::gate_rest( null ), $route );
			} finally {
				if ( ! $had_wp ) {
					unset( $GLOBALS['wp'] );
				} else {
					$GLOBALS['wp'] = $saved_wp;
				}
			}
		}
		self::assertSame( self::SUB, AB_MCP_OAuth::metadata()['issuer'] );
		self::assertSame( $resource, AB_MCP_OAuth::resource_metadata()['resource'] );
		self::assertSame( array(), $GLOBALS['ab_test_http'], 'Nothing fetched.' );
	}

	/**
	 * Prüft: with OAuth sign-in switched off, a site in a subfolder registers
	 * no route at all, neither the two of its documents nor the others.
	 * Sonst: a site whose owner switched sign-in off would still offer it.
	 */
	public function testWithSignInOffASiteInASubfolderGetsNoRoute(): void {
		$GLOBALS['ab_test_home']      = self::SUB;
		$GLOBALS['ab_test_rest_base'] = self::SUB . '/wp-json/';
		AB_MCP_Settings::set( 'oauth_enabled', false );

		AB_MCP_OAuth::register_routes();

		self::assertSame( array(), $GLOBALS['ab_test_routes'] );
	}

	/**
	 * @return array<string,array{0:string,1:?string,2:string,3:string}> home, site_url (null: the home), REST base, address in the 401
	 */
	public static function challenges(): array {
		return array(
			'root'                        => array( 'https://example.test', null, 'https://example.test/wp-json/', 'https://example.test/.well-known/oauth-protected-resource/wp-json/alphabridge/v1/mcp' ),
			'root, plain permalinks'      => array( 'https://example.test', null, 'https://example.test/?rest_route=/', 'https://example.test/.well-known/oauth-protected-resource/' ),
			'root, core in /wp'           => array( 'https://example.test', 'https://example.test/wp', 'https://example.test/wp-json/', 'https://example.test/.well-known/oauth-protected-resource/wp-json/alphabridge/v1/mcp' ),
			'root, home with a /'         => array( 'https://example.test/', null, 'https://example.test/wp-json/', 'https://example.test/.well-known/oauth-protected-resource/wp-json/alphabridge/v1/mcp' ),
			'subfolder'                   => array( self::SUB, null, self::SUB . '/wp-json/', 'https://example.test/staging/123/wp-json/alphabridge/v1/oauth/protected-resource' ),
			'subfolder, plain permalinks' => array( self::SUB, null, self::SUB . '/?rest_route=/', 'https://example.test/staging/123/.well-known/oauth-protected-resource/staging/123/' ),
			'subfolder on a port'         => array( 'http://example.test:8461/staging/123', null, 'http://example.test:8461/staging/123/wp-json/', 'http://example.test:8461/staging/123/wp-json/alphabridge/v1/oauth/protected-resource' ),
			'subfolder, core in /wp'      => array( self::SUB, self::SUB . '/wp', self::SUB . '/wp-json/', 'https://example.test/staging/123/wp-json/alphabridge/v1/oauth/protected-resource' ),
		);
	}

	/**
	 * Prüft: the 401 of the MCP endpoint names the route of the resource
	 * metadata for a site in a subfolder with pretty permalinks (also on a
	 * port, also with its core in a folder below its home), and for a site
	 * at the root (also with its core in /wp or a home with a slash at the
	 * end) and a site with plain permalinks the address under /.well-known/
	 * it named before. Sonst: a client of a site in a subfolder whose web
	 * server keeps /.well-known/ to itself would find no sign-in, or a site
	 * at the root would send its clients to another address than before.
	 */
	#[DataProvider( 'challenges' )]
	public function testThe401NamesTheAddressOfItsSite( string $home, ?string $site, string $rest, string $address ): void {
		$challenge = ab_test_wk_challenge( $home, $rest, $site );

		self::assertSame( 401, $challenge['status'] );
		self::assertSame( 'Bearer resource_metadata="' . $address . '"', $challenge['headers']['www-authenticate'] ?? null );
		self::assertSame( 'no-store', $challenge['headers']['cache-control'] ?? null );
		self::assertSame( 'no-referrer', $challenge['headers']['referrer-policy'] ?? null );
	}
}
