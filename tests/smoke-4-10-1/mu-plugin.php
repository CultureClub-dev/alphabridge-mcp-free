<?php
/**
 * Must-use plugin of the smoke test site; run.php copies it into
 * wp-content/mu-plugins of the test site, it is no part of any package.
 *
 * - Every PHP message is written to SMOKE_TRACE_LOG (one JSON line each:
 *   type, message, the file and line that raised it, the files of its call
 *   stack) and then handed on to PHP, which logs it as before.
 * - A request with ?smoke_control=<SMOKE_RUN_ID> raises one notice with the
 *   id of the run: the control entry the debug log and SMOKE_TRACE_LOG must
 *   hold before run.php reads them.
 * - The admin footer ends with a mark holding the id of the run, printed
 *   after the footer scripts of the same request.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'SMOKE_TRACE_LOG' ) ) {
	set_error_handler(
		static function ( $errno, $message, $file = '', $line = 0 ) {
			if ( ! ( error_reporting() & $errno ) ) {
				return false;
			}
			$frames = array();
			foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $frame ) {
				if ( isset( $frame['file'] ) && ! in_array( $frame['file'], $frames, true ) ) {
					$frames[] = $frame['file'];
				}
			}
			$record = array(
				'type'    => (int) $errno,
				'message' => (string) $message,
				'file'    => (string) $file,
				'line'    => (int) $line,
				'frames'  => $frames,
			);
			file_put_contents( SMOKE_TRACE_LOG, json_encode( $record, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE ) . "\n", FILE_APPEND | LOCK_EX );
			return false;
		}
	);
}

if ( defined( 'SMOKE_RUN_ID' ) ) {
	if ( isset( $_GET['smoke_control'] ) && is_string( $_GET['smoke_control'] ) && hash_equals( SMOKE_RUN_ID, $_GET['smoke_control'] ) ) {
		add_action(
			'init',
			static function () {
				trigger_error( 'smoke control ' . SMOKE_RUN_ID, E_USER_NOTICE );
				status_header( 204 );
				exit;
			},
			PHP_INT_MAX
		);
	}
	add_action(
		'admin_print_footer_scripts',
		static function () {
			echo "\n<!-- smoke-end-" . SMOKE_RUN_ID . " -->\n";
		},
		PHP_INT_MAX
	);
}
