<?php
/**
 * Both integration sites under a public https name each, as a live site and
 * its copy have on the web, for a case that goes the whole way over HTTP
 * (SyncCopyBoardTest): a must-use plugin of the site requires this file with
 * $ab_it_names (name => the address here) and $ab_it_name (its own). The
 * site takes itself for its name, the names resolve to a public address for
 * the check of the plugin (the filter ab_mcp_outbound_addresses), and a
 * request to one of them goes to the address here. The fetcher of the
 * shipped code runs as it is; only DNS and TLS are missing.
 *
 * @package AlphaBridge_MCP
 */

$_SERVER['HTTPS']     = 'on';
$_SERVER['HTTP_HOST'] = (string) parse_url( $ab_it_name, PHP_URL_HOST );

// The sites block every other host (WP_HTTP_BLOCK_EXTERNAL); under its name a site is another host than 127.0.0.1.
define( 'WP_ACCESSIBLE_HOSTS', '127.0.0.1' );

// After WP_HOME and WP_SITEURL (priority 10).
add_filter( 'option_home', static fn() => $ab_it_name, 99 );
add_filter( 'option_siteurl', static fn() => $ab_it_name, 99 );
add_filter( 'ab_mcp_outbound_addresses', static fn( $found, $host ) => isset( $ab_it_names[ 'https://' . $host ] ) ? array( '93.184.215.14' ) : $found, 10, 2 );
add_filter(
	'pre_http_request',
	static function ( $answer, $args, $url ) use ( $ab_it_names ) {
		foreach ( $ab_it_names as $name => $here ) {
			if ( 0 === strpos( $url, $name . '/' ) ) {
				$args['reject_unsafe_urls'] = false;
				return wp_remote_request( $here . substr( $url, strlen( $name ) ), $args );
			}
		}
		return $answer;
	},
	10,
	3
);
