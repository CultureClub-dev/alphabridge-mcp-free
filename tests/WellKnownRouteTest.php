<?php
/**
 * The two REST routes under which a site serves its own two well-known
 * documents a second time (AB_MCP_OAuth::register_routes(),
 * WELL_KNOWN_ROUTES).
 *
 * Some web servers answer everything under /.well-known/ themselves, often
 * with a 404, and WordPress never sees the request. The REST API of such a
 * site is reachable, so a client that knows these addresses finds the
 * documents there. Dispatched through the emulated REST server
 * (ab_test_rest_dispatch()), as WordPress serves a route.
 *
 * What stays as it was is held by WellKnownHttpTest: the answers under
 * /.well-known/ and the address the 401 names, byte for byte.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_OAuth;
use AB_MCP_Settings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WP_REST_Request;
use WP_REST_Response;

final class WellKnownRouteTest extends TestCase {

	private const ROOT = 'https://example.test';
	private const SUB  = 'https://example.test/staging/123';

	protected function setUp(): void {
		ab_test_reset();
	}

	protected function tearDown(): void {
		ab_test_reset();
	}

	/**
	 * @return array<string,array{0:string,1:string}> home, REST base
	 */
	public static function sites(): array {
		return array(
			'root'                        => array( self::ROOT, self::ROOT . '/wp-json/' ),
			'root, plain permalinks'      => array( self::ROOT, self::ROOT . '/?rest_route=/' ),
			'root, another REST prefix'   => array( self::ROOT, self::ROOT . '/api/' ),
			'subfolder'                   => array( self::SUB, self::SUB . '/wp-json/' ),
			'subfolder, plain permalinks' => array( self::SUB, self::SUB . '/?rest_route=/' ),
		);
	}

	private static function get( string $route ): WP_REST_Response {
		$request = new WP_REST_Request();
		$request->set_method( 'GET' );
		$request->set_route( '/alphabridge/v1' . $route );
		return ab_test_rest_dispatch( $request );
	}

	/**
	 * Checks: every site serves under each route, for a GET of anyone,
	 * exactly the document it serves under /.well-known/, not to be stored,
	 * and fetches nothing for it.
	 * Otherwise a client that comes this way would sign in at another site, or
	 * not at all, or read a document a cache kept.
	 */
	#[DataProvider( 'sites' )]
	public function testEverySiteServesItsTwoDocumentsUnderTheRoutes( string $home, string $rest ): void {
		$GLOBALS['ab_test_home_url']  = $home;
		$GLOBALS['ab_test_rest_base'] = $rest;
		$path                         = (string) parse_url( $home, PHP_URL_PATH );

		AB_MCP_OAuth::register_routes();

		self::assertSame( array( 'oauth-authorization-server', 'oauth-protected-resource' ), array_keys( AB_MCP_OAuth::WELL_KNOWN_ROUTES ) );
		foreach ( AB_MCP_OAuth::WELL_KNOWN_ROUTES as $name => $route ) {
			$response  = self::get( $route );
			$wellknown = AB_MCP_OAuth::well_known_answer( $path . '/.well-known/' . $name );
			self::assertSame( 200, $response->get_status(), $route );
			self::assertSame( 'document', $wellknown['kind'] );
			self::assertSame( wp_json_encode( $wellknown['document'] ), wp_json_encode( $response->get_data() ), 'Byte for byte the document of /.well-known/' . $name );
			self::assertSame( array( 'Cache-Control' => 'no-store', 'Pragma' => 'no-cache', 'Allow' => 'GET' ), $response->get_headers(), $route );
		}
		self::assertSame( $home, self::get( '/oauth/authorization-server' )->get_data()['issuer'] );
		self::assertSame( $rest . 'alphabridge/v1/mcp', self::get( '/oauth/protected-resource' )->get_data()['resource'] );
		self::assertSame( array(), $GLOBALS['ab_test_http'], 'Nothing is fetched.' );
	}

	/**
	 * Checks: the two routes only read; they come beside the three there
	 * were, which stay as they are.
	 * Otherwise the update would change how clients register, sign in or hand
	 * a token back.
	 */
	public function testTheThreeOtherRoutesStayAsTheyWere(): void {
		AB_MCP_OAuth::register_routes();
		$routes = array();
		foreach ( $GLOBALS['ab_test_routes'] as $entry ) {
			self::assertSame( 'alphabridge/v1', $entry['namespace'] );
			self::assertSame( '__return_true', $entry['args']['permission_callback'] );
			$routes[ $entry['route'] ] = $entry['args']['methods'];
		}
		self::assertSame(
			array(
				'/oauth/authorization-server' => 'GET',
				'/oauth/protected-resource'   => 'GET',
				'/oauth/register'             => 'POST',
				'/oauth/token'                => 'POST',
				'/oauth/revoke'               => 'POST',
			),
			$routes
		);
	}

	/**
	 * Checks: with sign-in switched off neither route exists.
	 * Otherwise a site whose owner switched it off would still offer it.
	 */
	public function testWithSignInOffTheRoutesAreNotThere(): void {
		AB_MCP_Settings::set( 'oauth_enabled', false );
		AB_MCP_OAuth::register_routes();
		foreach ( AB_MCP_OAuth::WELL_KNOWN_ROUTES as $route ) {
			$response = self::get( $route );
			self::assertSame( 404, $response->get_status(), $route );
			self::assertSame( 'rest_no_route', $response->get_data()['code'] );
		}
	}
}
