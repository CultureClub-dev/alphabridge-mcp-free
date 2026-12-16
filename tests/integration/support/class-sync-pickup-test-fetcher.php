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

	/** @var AB_MCP_Test_Sync_Fetcher */
	private $inner;

	/** @var array Fields of B's step of op order over the defaults. */
	private $over;

	/** @param array $over Fields of B's step (headers, answer, …) over the defaults. */
	public function __construct( array $over = array() ) {
		$this->inner = AB_MCP_Test_Sync_Fetcher::for_sites();
		$this->over  = $over;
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
			return $this->inner->get( $url, $args );
		}
		parse_str( (string) parse_url( (string) $url, PHP_URL_QUERY ), $query );
		unset( $query['rest_route'] );
		$step           = array_merge(
			array(
				'op'      => 'order',
				'as'      => 'r',
				'query'   => $query,
				'headers' => array( 'X-AlphaBridge-Order-Secret' => (string) ( $args['headers']['X-AlphaBridge-Order-Secret'] ?? '' ) ),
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
