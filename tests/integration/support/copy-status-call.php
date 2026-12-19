<?php
/**
 * The handler of «Check again» in the row of the staging copy
 * (AB_MCP_Admin::handle_copy_status()), run in a process of its own of
 * the live site as admin-post.php runs it, with the question in the
 * background (reply=json): C2 of Codex at the end of V, whether the
 * fetcher of the shipped code (AB_MCP_Sync_Fetcher) is there on a fresh
 * request. The bootstrap of the integration suite and its fetcher are not
 * loaded in that process (bin/site-call.php). Loaded through the plan's
 * require; called as ab_it_copy_status_call.
 *
 * @package AlphaBridge_MCP
 */

/**
 * Send the question of the browser to the handler: whether the class of
 * the fetcher was loaded before, how the handler ended, and its JSON.
 *
 * @return array{fetcher:bool,end:string,answer:mixed}
 */
function ab_it_copy_status_call() {
	$fetcher                   = class_exists( 'AB_MCP_Sync_Fetcher', false );
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_POST                     = array(
		'action'   => 'ab_mcp_copy_status',
		'_wpnonce' => wp_create_nonce( 'ab_mcp_copy_status' ),
		'reply'    => 'json',
	);
	$_REQUEST                  = $_POST;
	// wp_send_json() ends in wp_die() as in an ajax request; here it ends
	// the handler alone, so the plan runs on to its result line.
	add_filter( 'wp_doing_ajax', '__return_true' );
	add_filter(
		'wp_die_ajax_handler',
		static function () {
			return static function () {
				throw new RuntimeException( 'json' );
			};
		}
	);
	ob_start();
	$end = 'no end';
	try {
		( new AB_MCP_Admin() )->handle_copy_status();
	} catch ( RuntimeException $e ) {
		$end = $e->getMessage();
	}
	$out = (string) ob_get_clean();
	return array(
		'fetcher' => $fetcher,
		'end'     => $end,
		'answer'  => json_decode( $out, true ),
	);
}
