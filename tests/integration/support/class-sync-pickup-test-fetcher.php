<?php
/**
 * The fetcher of A in the tests of the pickup (SyncPickupTest,
 * SyncPickupContentsTest).
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Sites;
use AB_MCP_IT_Sync_Steps;
use AB_MCP_Test_Sync_Fetcher;

/**
 * The fetcher of A in this test: an order to B runs B's route of the
 * orders in a process of B, which asks A back itself; everything else goes
 * to the integration sites over HTTP.
 */
final class SyncPickupTestFetcher {

	/** @var array[] Every call: url, args. */
	public $calls = array();

	/** @var array[] What B's route answered, per order. */
	public $orders = array();

	/** @var int The order whose package loses its next part once, counted from 1; 0 for none. */
	public $lose = 0;

	/** @var AB_MCP_Test_Sync_Fetcher */
	private $inner;

	/** @var array Fields of B's step of op order over the defaults. */
	private $over;

	/** @var bool Whether B's step gets the announcement of A's order (AB_MCP_Sync_Order::ACCEPTS) as A sent it; without, as an order of an older live site. */
	private $accepts;

	/**
	 * @param array $over    Fields of B's step (headers, answer, …) over the defaults.
	 * @param bool  $accepts False: B's step without the announcement («Datum», PA-9 (c2)).
	 */
	public function __construct( array $over = array(), bool $accepts = true ) {
		$this->inner   = AB_MCP_Test_Sync_Fetcher::for_sites();
		$this->over    = $over;
		$this->accepts = $accepts;
	}

	/**
	 * GET as AB_MCP_Sync_Fetcher would, for the integration sites.
	 *
	 * @param string $url  Address.
	 * @param array  $args Request arguments.
	 * @return array|\WP_Error
	 */
	public function get( $url, array $args = array() ) {
		$this->calls[] = array(
			'url'  => (string) $url,
			'args' => $args,
		);
		if ( false === strpos( (string) $url, 'rest_route=/alphabridge/v1/staging-order&' ) || AB_MCP_Test_Sync_Fetcher::origin( (string) $url ) !== AB_MCP_Test_Sync_Fetcher::origin( AB_MCP_IT_Sites::url( 'b' ) ) ) {
			if ( $this->lose > 0 && count( $this->orders ) === $this->lose ) {
				$this->lose = 0;
				return new \WP_Error( 'http_request_failed', 'The part did not arrive (test).' );
			}
			return $this->inner->get( $url, $args );
		}
		parse_str( (string) parse_url( (string) $url, PHP_URL_QUERY ), $query );
		unset( $query['rest_route'] );
		$step           = array_merge(
			array(
				'op'      => 'order',
				'as'      => 'r',
				'query'   => $query,
				'headers' => array( 'X-AlphaBridge-Order-Secret' => (string) ( $args['headers']['X-AlphaBridge-Order-Secret'] ?? '' ) )
					+ ( $this->accepts ? array_intersect_key( $args['headers'] ?? array(), array( 'X-AlphaBridge-Order-Accepts' => 1, 'X-AlphaBridge-Order-Widgets' => 1, 'X-AlphaBridge-Order-Header-Rows' => 1, 'X-AlphaBridge-Order-Forms' => 1, 'X-AlphaBridge-Order-Reads' => 1, 'X-AlphaBridge-Order-Translations' => 1 ) ) : array() ),
				'ask'     => true,
			),
			$this->over
		);
		$got            = AB_MCP_IT_Sync_Steps::run( 'b', array( $step ) )['r'];
		$this->orders[] = $got;
		return array(
			'response' => array(
				'code'    => (int) $got['status'],
				'message' => '',
			),
			'headers'  => (array) $got['headers'],
			'body'     => (string) wp_json_encode( $got['data'] ),
			'cookies'  => array(),
		);
	}
}
