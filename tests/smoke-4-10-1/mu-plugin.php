<?php
/**
 * Must-use plugin of the smoke test site; run.php copies it into
 * wp-content/mu-plugins of the test site, it is no part of any package.
 *
 * - The update checks against wordpress.org are not hooked into admin_init.
 * - ?smoke=ready answers the id of the run from SMOKE_STATE and the PID of
 *   the answering process.
 * - ?smoke=control raises one notice: the last request of a run, which must
 *   write to the debug log.
 * - The admin footer ends with a mark holding SMOKE_RUN_ID.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

foreach ( array( '_maybe_update_core', '_maybe_update_plugins', '_maybe_update_themes' ) as $smoke_hook ) {
	remove_action( 'admin_init', $smoke_hook );
}

$smoke_ask = isset( $_GET['smoke'] ) && is_string( $_GET['smoke'] ) ? $_GET['smoke'] : '';
if ( 'ready' === $smoke_ask ) {
	header( 'Content-Type: application/json' );
	echo json_encode( array( 'id' => (string) ( json_decode( (string) file_get_contents( SMOKE_STATE ), true )['id'] ?? '' ), 'pid' => getmypid() ) );
	exit;
}
if ( 'control' === $smoke_ask ) {
	trigger_error( 'smoke control', E_USER_NOTICE );
	http_response_code( 204 );
	exit;
}

add_action(
	'admin_print_footer_scripts',
	static function () {
		echo "\n<!-- smoke-end-" . SMOKE_RUN_ID . " -->\n";
	},
	PHP_INT_MAX
);
