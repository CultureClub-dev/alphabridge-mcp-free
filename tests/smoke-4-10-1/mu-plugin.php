<?php
/**
 * Must-use plugin of the smoke test site; run.php copies it into
 * wp-content/mu-plugins of the test site, it is no part of any package.
 *
 * - Every PHP message is written to SMOKE_TRACE_LOG (one JSON line: type,
 *   message, file, line, the files of its call stack), then handed on to PHP.
 * - The update checks against wordpress.org are not hooked into admin_init.
 * - ?smoke=ready answers the id of the run from SMOKE_STATE and the PID of
 *   the answering process; ?smoke=control raises the control notice of the
 *   run (E_USER_NOTICE, raised in this file, with that id).
 * - The admin footer ends with a mark holding SMOKE_RUN_ID.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

set_error_handler(
	static function ( $errno, $message, $file = '', $line = 0 ) {
		if ( error_reporting() & $errno ) {
			$frames = array_values( array_unique( array_filter( array_column( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ), 'file' ) ) ) );
			file_put_contents( SMOKE_TRACE_LOG, json_encode( array( 'type' => (int) $errno, 'message' => (string) $message, 'file' => (string) $file, 'line' => (int) $line, 'frames' => $frames ), JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE ) . "\n", FILE_APPEND | LOCK_EX );
		}
		return false;
	}
);

foreach ( array( '_maybe_update_core', '_maybe_update_plugins', '_maybe_update_themes' ) as $smoke_hook ) {
	remove_action( 'admin_init', $smoke_hook );
}

$smoke_ask = isset( $_GET['smoke'] ) && is_string( $_GET['smoke'] ) ? $_GET['smoke'] : '';
if ( 'ready' === $smoke_ask || 'control' === $smoke_ask ) {
	$smoke_id = (string) ( json_decode( (string) file_get_contents( SMOKE_STATE ), true )['id'] ?? '' );
	if ( 'ready' === $smoke_ask ) {
		header( 'Content-Type: application/json' );
		echo json_encode( array( 'id' => $smoke_id, 'pid' => getmypid() ) );
	} else {
		trigger_error( 'smoke control ' . $smoke_id, E_USER_NOTICE );
		http_response_code( 204 );
	}
	exit;
}

add_action(
	'admin_print_footer_scripts',
	static function () {
		echo "\n<!-- smoke-end-" . SMOKE_RUN_ID . " -->\n";
	},
	PHP_INT_MAX
);
