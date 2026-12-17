<?php
/**
 * Site B as a staging copy at a public https address, for a child process
 * of SyncCopyTest (bin/site-call.php; the 'require' of its plan). Test code
 * only (part K2a of «Einrichtung»).
 *
 * The two integration sites are http on 127.0.0.1, and a copy reports only
 * from an https address that is public (AB_MCP_Sync_Copy::claim(), G2). In
 * this process only: the address of the site is AB_IT_COPY_ADDRESS (the
 * clone replaced the address of A by it in its options, so the row home
 * names it too and own() reads it), and its host resolves to a public
 * address for the check of the plugin (the filter ab_mcp_outbound_addresses
 * of AB_MCP_Outbound::public_addresses()); nothing connects to it. The
 * report goes to site A through AB_MCP_Test_Sync_Fetcher, which asks only
 * the integration sites.
 *
 * @package AlphaBridge_MCP
 */

require_once __DIR__ . '/class-test-sync-fetcher.php';

if ( ! defined( 'AB_IT_COPY_ADDRESS' ) ) {
	define( 'AB_IT_COPY_ADDRESS', 'https://kopie.example' );
}

// After WP_HOME (_config_wp_home(), priority 10).
add_filter( 'option_home', static fn() => AB_IT_COPY_ADDRESS, 99 );
add_filter(
	'ab_mcp_outbound_addresses',
	static fn( $addresses, $host ) => wp_parse_url( AB_IT_COPY_ADDRESS, PHP_URL_HOST ) === $host ? array( '93.184.215.14' ) : $addresses,
	10,
	2
);
