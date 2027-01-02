<?php
/**
 * Which addresses a staging copy this site makes of itself has
 * (AB_MCP_Own_Copy): with names, as /staging/contact/, where the web server
 * hands them to the copy, and else without, as /staging/?page_id=5, which
 * reach it on every server.
 *
 * Every answer of the copy has a header with a short sign of its order
 * (AB_MCP_Own_Copy_Config::SIGN). This site asks, with the key of the guard,
 * first for the start page of the copy and then for an address with a name no
 * page has. Both carry the sign: the server hands such addresses on, and the
 * copy gets its names. The second does not, or this site cannot ask itself at
 * all: the copy stays without names, as its wp-config.php says from the
 * beginning, and this site hands on what it gets of it
 * (AB_MCP_Own_Copy_Forward). So what cannot be found out ends on the way that
 * leads to the right page everywhere.
 *
 * run() has the form of a worker of AB_MCP_Own_Copy, and is asked once the
 * files of the copy are there, before its guard goes. Done, at says
 * addresses: pretty, plain, or same where this site has no names in its own
 * addresses; then there is nothing to ask, and the copy stays without them
 * too. Where the copy has its names already, from a piece that broke off after
 * that, it keeps them. Codes: store, where the row of this site was not
 * written, and those of AB_MCP_Own_Copy_Config::names().
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-own-copy-access.php';
require_once __DIR__ . '/class-own-copy-config.php';
require_once __DIR__ . '/class-own-copy-forward.php';

/**
 * Class AB_MCP_Own_Copy_Addresses
 */
final class AB_MCP_Own_Copy_Addresses {

	/** Seconds this site waits for each of the two answers. */
	const TIMEOUT = 10;

	/**
	 * Find out which ones it gets, and have it have them.
	 *
	 * @param array $order Order.
	 * @return array{done:bool,at:array,code:string}
	 */
	public static function run( array $order ) {
		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			return self::says( AB_MCP_Own_Copy_Forward::on( $order ) ? '' : 'store', 'same' );
		}
		if ( AB_MCP_Own_Copy_Config::has_names( $order ) ) {
			AB_MCP_Own_Copy_Forward::off();
			return self::says( '', 'pretty' );
		}
		// As this site writes its own: with index.php before the name, some servers hand it on and others do not.
		$name = ( AB_MCP_Own_Copy_Access::rewritten() ? '/' : '/index.php/' ) . 'ab-mcp-' . bin2hex( random_bytes( 8 ) ) . '/';
		if ( self::reached( $order, '/' ) && self::reached( $order, $name ) ) {
			$code = AB_MCP_Own_Copy_Config::names( $order );
			if ( '' === $code ) {
				AB_MCP_Own_Copy_Forward::off();
			}
			return self::says( $code, 'pretty' );
		}
		return self::says( AB_MCP_Own_Copy_Forward::on( $order ) ? '' : 'store', 'plain' );
	}

	/**
	 * Whether the web server hands this address to the copy.
	 *
	 * @param array  $order Order.
	 * @param string $path  What stands behind the address of the copy.
	 * @return bool False also where there is no answer.
	 */
	private static function reached( array $order, $path ) {
		return AB_MCP_Own_Copy_Config::sign( $order ) === wp_remote_retrieve_header( self::ask( $order, $path ), AB_MCP_Own_Copy_Config::SIGN );
	}

	/**
	 * What the copy answers this site; no redirect is followed.
	 *
	 * @param array  $order   Order.
	 * @param string $path    What stands behind the address of the copy.
	 * @param int    $timeout Seconds this site waits.
	 * @param bool   $key     Whether it has the key of the guard; else it comes
	 *                        as any visitor.
	 * @return array|WP_Error
	 */
	public static function ask( array $order, $path, $timeout = self::TIMEOUT, $key = true ) {
		$headers = array( 'Cache-Control' => 'no-cache' );
		if ( $key ) {
			$headers[ AB_MCP_Own_Copy_Config::HEADER ] = AB_MCP_Own_Copy_Config::key( $order );
		}
		if ( isset( $_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW'] ) ) {
			$headers['Authorization'] = 'Basic ' . base64_encode( wp_unslash( $_SERVER['PHP_AUTH_USER'] ) . ':' . wp_unslash( $_SERVER['PHP_AUTH_PW'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- passed on to this site itself, as WordPress's own loopback test does.
		}
		return wp_remote_get(
			$order['url'] . $path,
			array(
				'timeout'     => $timeout,
				'redirection' => 0,
				/** This filter is documented in wp-includes/class-wp-http-streams.php */
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ),
				'headers'     => $headers,
				'cookies'     => array(),
			)
		);
	}

	/**
	 * @param string $code Code.
	 * @param string $has  Which addresses it has.
	 * @return array{done:bool,at:array,code:string}
	 */
	private static function says( $code, $has ) {
		return array(
			'done' => '' === $code,
			'at'   => '' === $code ? array( 'addresses' => $has ) : array(),
			'code' => $code,
		);
	}
}
