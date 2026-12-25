<?php
/**
 * The two functions of WordPress' schedule AB_MCP_Protected_Store::schedule()
 * asks, over $ab_test_schedule (hook => recurrence), for a test in its own
 * process: the other tests see a site without them, as before.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

function wp_next_scheduled( $hook ) {
	return isset( $GLOBALS['ab_test_schedule'][ $hook ] ) ? time() + 3600 : false;
}

function wp_schedule_event( $time, $recurrence, $hook ) {
	unset( $time );
	$GLOBALS['ab_test_schedule'][ $hook ] = $recurrence;
	return true;
}
