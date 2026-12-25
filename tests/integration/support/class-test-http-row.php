<?php
/**
 * A site whose rows home and siteurl say http:// while its requests come
 * over https, for SyncCopyTest. Test code only.
 *
 * WordPress gives home_url() the scheme https for a request over https,
 * whatever the row says (get_home_url(), is_ssl()), and the scheme of the
 * row for every other request (cron, the command line). on() makes this
 * process such a request: its address is the row again, not the WP_HOME of
 * wp-config.php of the integration site, and its scheme is the one given.
 * off() takes it back. For a process of site B the plan calls on() first.
 *
 * As a fetcher (live()) it takes the report of a copy to site A and gives
 * the answer of its route, asked over https in a process of A.
 *
 * @package AlphaBridge_MCP
 */

require_once __DIR__ . '/class-it-process.php';

/**
 * Class AB_MCP_Test_Http_Row
 */
final class AB_MCP_Test_Http_Row {

	/** @var string[] The addresses asked, in order. */
	public $calls = array();

	/** @var string What the rows of the live site say. */
	private $live;

	/** @var array{0:string,1:bool,2:string|null}|null The address the rows say, whether over https, and HTTPS before. */
	private static $on = null;

	/** @param string $live What the rows of the live site say. */
	private function __construct( $live ) {
		$this->live = $live;
	}

	/**
	 * @param string $row   What the rows home and siteurl say.
	 * @param bool   $https Whether the request comes over https.
	 * @return string home_url() of this request.
	 */
	public static function on( $row, $https = true ) {
		self::off();
		self::$on = array( (string) $row, (bool) $https, $_SERVER['HTTPS'] ?? null );
		// After WP_HOME and WP_SITEURL (priority 10), as copy-site.php.
		add_filter( 'option_home', array( __CLASS__, 'row' ), 99 );
		add_filter( 'option_siteurl', array( __CLASS__, 'row' ), 99 );
		add_filter( 'ab_mcp_outbound_addresses', array( __CLASS__, 'addresses' ), 10, 2 );
		$_SERVER['HTTPS'] = $https ? 'on' : 'off';
		return home_url();
	}

	/** The process is a request of the integration site again. */
	public static function off() {
		if ( null === self::$on ) {
			return;
		}
		if ( null === self::$on[2] ) {
			unset( $_SERVER['HTTPS'] );
		} else {
			$_SERVER['HTTPS'] = self::$on[2];
		}
		remove_filter( 'option_home', array( __CLASS__, 'row' ), 99 );
		remove_filter( 'option_siteurl', array( __CLASS__, 'row' ), 99 );
		remove_filter( 'ab_mcp_outbound_addresses', array( __CLASS__, 'addresses' ), 10 );
		self::$on = null;
	}

	/** @return string */
	public static function row() {
		return self::$on[0];
	}

	/**
	 * The host of the site is public; nothing connects to it.
	 *
	 * @param mixed  $addresses The addresses so far.
	 * @param string $host      The host asked for.
	 * @return mixed
	 */
	public static function addresses( $addresses, $host ) {
		return wp_parse_url( self::$on[0], PHP_URL_HOST ) === $host ? array( '93.184.215.14' ) : $addresses;
	}

	/**
	 * The way to site A for AB_MCP_Sync_Copy::claim().
	 *
	 * @param string $live What the rows of site A say.
	 * @return self
	 */
	public static function live( $live ) {
		return new self( (string) $live );
	}

	/**
	 * As AB_MCP_Outbound::get().
	 *
	 * @param string $url  Address.
	 * @param array  $args Request arguments.
	 * @return array
	 */
	public function get( $url, array $args = array() ) {
		$this->calls[] = (string) $url;
		$answer        = AB_MCP_IT_Process::calls(
			'a',
			array(
				'require' => array( __FILE__ ),
				'calls'   => array(
					array(
						'call' => __CLASS__ . '::on',
						'args' => array( $this->live, 0 === strpos( (string) $url, 'https://' ) ),
					),
					array(
						'call' => __CLASS__ . '::answer',
						'args' => array( (string) ( $args['headers'][ AB_MCP_Sync_Copy::HEADER ] ?? '' ) ),
						'as'   => 'answer',
					),
				),
			)
		)['results']['answer'];
		return array(
			'headers'  => array(),
			'body'     => $answer['body'],
			'response' => array(
				'code'    => $answer['status'],
				'message' => '',
			),
		);
	}

	/**
	 * What the route of site A answers to a report.
	 *
	 * @param string $header The header of the report.
	 * @return array{status:int,body:string}
	 */
	public static function answer( $header ) {
		$request = new WP_REST_Request( 'GET', '/' . AB_MCP_REST_NAMESPACE . AB_MCP_Sync_Copy::ROUTE );
		$request->set_header( AB_MCP_Sync_Copy::HEADER, $header );
		$response = rest_do_request( $request );
		return array(
			'status' => $response->get_status(),
			'body'   => (string) wp_json_encode( rest_get_server()->response_to_data( $response, false ) ),
		);
	}
}
