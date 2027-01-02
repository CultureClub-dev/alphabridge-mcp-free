<?php
/**
 * Whether this site can answer three requests at a time, as a staging copy it
 * makes of itself takes them (AB_MCP_Own_Copy_Check, processes): this site asks
 * the copy for a package, and while it waits the copy asks back whether the
 * order is one of this site (AB_MCP_Sync_Order). With fewer processes of PHP
 * the one waits for the other until both give up.
 *
 * The check asks for ROUTE, and the answer to that asks for the front page
 * before it is given (at_once()). It is no route of WordPress: without the word
 * of the check that runs now, which holds once and for TTL seconds, the
 * request is answered as for one WordPress does not know.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AB_MCP_Own_Copy_Asks
 */
final class AB_MCP_Own_Copy_Asks {

	/** What is asked for, below the namespace of this plugin. */
	const ROUTE = '/own-copy-asks';

	/** The transient a word has, by its SHA-256: one of its own for each, as another request takes it away and this one would not know. */
	const WORD = 'ab_mcp_own_copy_word_%s';

	/** Seconds the word holds. */
	const TTL = 60;

	/** Seconds the front page may take, and the answer with it. */
	const FRONT = 10;
	const BOTH  = 14;

	/**
	 * Whether the front page comes while another answer of this site waits for
	 * it, and that answer as well.
	 *
	 * @return bool
	 */
	public static function at_once() {
		$word = bin2hex( random_bytes( 16 ) );
		set_transient( self::name( $word ), 1, self::TTL );
		$said = AB_MCP_Outbound::get(
			home_url( '/index.php?rest_route=/' . AB_MCP_REST_NAMESPACE . self::ROUTE . '&word=' . $word ),
			array(
				'timeout'             => self::BOTH,
				'redirection'         => 0,
				'headers'             => array( 'Cache-Control' => 'no-cache' ),
				'limit_response_size' => 1024,
			)
		);
		delete_transient( self::name( $word ) );
		$data = 200 === (int) wp_remote_retrieve_response_code( $said ) ? json_decode( (string) wp_remote_retrieve_body( $said ), true ) : null;
		return is_array( $data ) && true === ( $data['front'] ?? null );
	}

	/**
	 * @param string $word A word.
	 * @return string The name of its transient.
	 */
	private static function name( $word ) {
		return sprintf( self::WORD, hash( 'sha256', $word ) );
	}

	/**
	 * The answer, on rest_pre_dispatch.
	 *
	 * @param mixed           $result  What another filter chose, or null.
	 * @param WP_REST_Server  $server  Server (unused).
	 * @param WP_REST_Request $request Request.
	 * @return mixed
	 */
	public static function serve( $result, $server, $request ) {
		unset( $server );
		if ( ! empty( $result ) || ! $request instanceof WP_REST_Request || '/' . AB_MCP_REST_NAMESPACE . self::ROUTE !== $request->get_route() || 'GET' !== $request->get_method() ) {
			return $result;
		}
		$word = $request->get_query_params()['word'] ?? null;
		if ( ! is_string( $word ) || false === get_transient( self::name( $word ) ) || ! delete_transient( self::name( $word ) ) ) {
			return $result;
		}
		// As WordPress asks itself (wp-includes/cron.php); at an address nobody asked for yet, as a cache of pages would answer without PHP.
		$said     = wp_remote_get(
			add_query_arg( 'ab_mcp_asks', bin2hex( random_bytes( 8 ) ), home_url( '/' ) ),
			array(
				'timeout'             => self::FRONT,
				'redirection'         => 0,
				/** This filter is documented in wp-includes/class-wp-http-streams.php */
				'sslverify'           => apply_filters( 'https_local_ssl_verify', false ),
				'headers'             => array( 'Cache-Control' => 'no-cache' ),
				'limit_response_size' => 1024,
			)
		);
		$status   = (int) wp_remote_retrieve_response_code( $said );
		$response = new WP_REST_Response( array( 'front' => $status >= 200 && $status < 400 ), 200 );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}
}
