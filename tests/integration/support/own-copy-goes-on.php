<?php
/**
 * A must-use plugin a case puts into this site (OwnCopyArriveTest), from where
 * it goes into the staging copy with every other file. One request (it_go) has
 * the order of the copy go on, as the page of the plugin will, with the worker
 * of every step. It keeps every query, and says where in what it kept and in
 * what it answers the secret of the preparation or the key of the guard
 * stands, as they are, in base64, in hex and in hex once more; never the two
 * themselves. Every time AlphaBridge has the cache of pages emptied is noted in
 * the folder run beside the site, by who did it. An administrator asks
 * it/v1/own where the protected store lies.
 *
 * @package AlphaBridge_MCP
 */

if ( isset( $_GET['it_go'] ) && ! defined( 'SAVEQUERIES' ) ) {
	define( 'SAVEQUERIES', true );
}

// What is due in this site asks it by itself, and would take the few processes of the server of these cases.
defined( 'DISABLE_WP_CRON' ) || define( 'DISABLE_WP_CRON', true );

/** A cache of pages that both sites share. */
function wp_cache_clear_cache() {
	file_put_contents( dirname( $_SERVER['DOCUMENT_ROOT'] ) . '/run/it-emptied', home_url() . "\n", FILE_APPEND );
}

/** What nobody may read, each in the forms it could stand in. */
function ab_it_secrets() {
	$order = AB_MCP_Own_Copy::state();
	$row   = maybe_unserialize( (string) AB_MCP_Sync_Order::row_read( AB_MCP_Sync_Copy::OPTION_SECRET ) );
	$forms = array();
	foreach ( array( is_array( $order ) ? AB_MCP_Own_Copy_Config::key( $order ) : '', is_array( $row ) ? $row['secret'] : '', is_array( $row ) ? (string) hex2bin( $row['secret'] ) : '' ) as $is ) {
		if ( '' !== $is ) {
			$forms = array_merge( $forms, array( $is, bin2hex( $is ), bin2hex( bin2hex( $is ) ), base64_encode( $is ) ) );
		}
	}
	return $forms;
}

add_action(
	'wp_loaded',
	static function () {
		global $wpdb;
		if ( ! isset( $_GET['it_go'] ) ) {
			return;
		}
		foreach ( array( 'check', 'tables', 'rows', 'config', 'files', 'arrive' ) as $name ) {
			require_once AB_MCP_DIR . "includes/copy/class-own-copy-$name.php";
		}
		wp_set_current_user( (int) $_GET['it_go'] );
		$forms = ab_it_secrets();
		$said  = AB_MCP_Own_Copy::go_on(
			AB_MCP_Own_Copy::state()['id'],
			array(
				'check'   => array( 'AB_MCP_Own_Copy_Check', 'run' ),
				'prepare' => array( 'AB_MCP_Own_Copy_Arrive', 'prepare' ),
				'tables'  => array( 'AB_MCP_Own_Copy_Tables', 'run' ),
				'rows'    => array( 'AB_MCP_Own_Copy_Rows', 'run' ),
				'config'  => array( 'AB_MCP_Own_Copy_Config', 'run' ),
				'files'   => array( 'AB_MCP_Own_Copy_Files', 'run' ),
				'report'  => array( 'AB_MCP_Own_Copy_Arrive', 'report' ),
				'state'   => array( 'AB_MCP_Own_Copy_Arrive', 'state' ),
				'open'    => array( 'AB_MCP_Own_Copy_Arrive', 'open' ),
			),
			1
		);
		$kept  = array(
			'queries' => $wpdb->queries,
			'last'    => array( $wpdb->last_query, $wpdb->last_error, $wpdb->func_call, $wpdb->last_result ),
			'errors'  => $GLOBALS['EZSQL_ERROR'] ?? array(),
			'answer'  => $said,
			'order'   => AB_MCP_Own_Copy::state(),
		);
		$forms = array_unique( array_merge( $forms, ab_it_secrets() ) );
		$said += array(
			'step'    => $kept['order']['step'] ?? '',
			'forms'   => count( $forms ),
			'queries' => count( $kept['queries'] ),
			'seen'    => array(),
		);
		foreach ( $kept as $where => $what ) {
			$text = serialize( $what );
			foreach ( $forms as $n => $form ) {
				if ( false !== stripos( $text, $form ) ) {
					$said['seen'][] = "$where $n";
				}
			}
		}
		header( 'Content-Type: application/json' );
		echo wp_json_encode( $said );
		exit;
	}
);

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'it/v1',
			'/own',
			array(
				'methods'             => 'GET',
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'callback'            => static function () {
					$root = AB_MCP_Protected_Store::root();
					return array(
						'root'    => is_string( $root ) ? $root : $root->get_error_code(),
						'emptied' => AB_MCP_Page_Cache::purge_site(),
					);
				},
			)
		);
	}
);
