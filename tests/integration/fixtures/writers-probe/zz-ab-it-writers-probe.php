<?php
/**
 * Plugin Name: AB IT writers probe
 * Description: Test plugin of tests/integration/SyncWritersLoadTimeTest.php (T4-7); never ships.
 * Version: 1.0.0
 *
 * A plugin that registers its writers as another plugin of the takeover
 * does: as its file loads, it hooks a callback at ab_mcp_sync_writers. Its
 * file name sorts after alphabridge-mcp/ in active_plugins (WordPress sorts
 * the list on every activation), so in a request it loads after AlphaBridge
 * MCP; in the request that activates AlphaBridge MCP it loads before it.
 *
 * It notes, in the order they happen: its own loading (with whether
 * AlphaBridge MCP was loaded before it), the hooks of the entrances (the end
 * of plugins_loaded; the activation of AlphaBridge MCP and activated_plugin;
 * the two WP-Cron events of AlphaBridge MCP; rest_api_init), each run of the
 * callback, and the moments immediately before and after the first access
 * to the engine (access(): AB_MCP_Transfer::load()). Each note holds whether
 * the class AB_MCP_Sync_Engine is loaded, how often ab_mcp_sync_writers
 * fired, how often the callback ran, and whether the request is one of
 * WP-Cron or of the REST API. access() runs in a request through the plan
 * of bin/site-call.php, in WP-Cron as the event ab_it_writers_probe_access,
 * in the REST API at the route ab-it-probe/v1/access.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AB_IT_Writers_Probe
 */
final class AB_IT_Writers_Probe {

	/** The WP-Cron event of the access. */
	const ACCESS = 'ab_it_writers_probe_access';

	/** The plugin of the engine. */
	const FREE = 'alphabridge-mcp/alphabridge-mcp.php';

	/** The WP-Cron events AlphaBridge MCP hooks as it loads (AB_MCP_Update_Log::RESUME, AB_MCP_Protected_Store::CRON). */
	const EVENTS = array( 'ab_mcp_pro_resume_auto_updates', 'ab_mcp_store_cleanup' );

	/** @var array[] The notes, in order. */
	public static $log = array();

	/** @var int Runs of the callback at ab_mcp_sync_writers. */
	public static $runs = 0;

	/**
	 * Note a moment.
	 *
	 * @param string $at Its name.
	 */
	public static function note( $at ) {
		self::$log[] = array(
			'at'     => (string) $at,
			'engine' => class_exists( 'AB_MCP_Sync_Engine', false ),
			'fired'  => did_action( 'ab_mcp_sync_writers' ),
			'runs'   => self::$runs,
			'free'   => defined( 'AB_MCP_VERSION' ),
			'cron'   => wp_doing_cron(),
			'rest'   => defined( 'REST_REQUEST' ) && REST_REQUEST,
		);
	}

	/**
	 * The first access to the engine, noted immediately before and after.
	 *
	 * @return array[] The notes.
	 */
	public static function access() {
		self::note( 'before' );
		if ( class_exists( 'AB_MCP_Transfer', false ) ) {
			AB_MCP_Transfer::load();
		}
		self::note( 'after' );
		return self::$log;
	}

	/**
	 * The notes.
	 *
	 * @return array[]
	 */
	public static function log() {
		return self::$log;
	}

	/**
	 * WP-Cron with these events due, in this order, and no other: every
	 * event planned so far moved to a day from now at the earliest, so that
	 * nothing else runs in the request of WP-Cron that follows.
	 *
	 * @param string[] $hooks Hooks of single events without arguments.
	 * @return string[] The hooks due now, in the order WP-Cron runs them.
	 */
	public static function due( array $hooks ) {
		$now   = time();
		$crons = array();
		foreach ( (array) _get_cron_array() as $timestamp => $events ) {
			$at = max( (int) $timestamp, $now + DAY_IN_SECONDS );
			foreach ( (array) $events as $hook => $keyed ) {
				foreach ( (array) $keyed as $key => $event ) {
					$crons[ $at ][ $hook ][ $key ] = $event;
				}
			}
		}
		foreach ( array_values( $hooks ) as $i => $hook ) {
			$crons[ $now - 600 + $i ][ (string) $hook ][ md5( serialize( array() ) ) ] = array(
				'schedule' => false,
				'args'     => array(),
			);
		}
		ksort( $crons );
		_set_cron_array( $crons );
		$due = array();
		foreach ( (array) wp_get_ready_cron_jobs() as $events ) {
			foreach ( array_keys( (array) $events ) as $hook ) {
				$due[] = (string) $hook;
			}
		}
		return $due;
	}
}

AB_IT_Writers_Probe::note( 'loaded' );

add_action(
	'ab_mcp_sync_writers',
	static function () {
		++AB_IT_Writers_Probe::$runs;
		AB_IT_Writers_Probe::note( 'callback' );
	}
);
add_action(
	'plugins_loaded',
	static function () {
		AB_IT_Writers_Probe::note( 'plugins_loaded' );
	},
	PHP_INT_MAX
);
add_action(
	'activate_' . AB_IT_Writers_Probe::FREE,
	static function () {
		AB_IT_Writers_Probe::note( 'activate' );
	},
	PHP_INT_MAX
);
add_action(
	'activated_plugin',
	static function ( $plugin ) {
		if ( AB_IT_Writers_Probe::FREE === $plugin ) {
			AB_IT_Writers_Probe::note( 'activated' );
		}
	},
	PHP_INT_MAX
);
foreach ( AB_IT_Writers_Probe::EVENTS as $ab_it_event ) {
	add_action(
		$ab_it_event,
		static function () use ( $ab_it_event ) {
			AB_IT_Writers_Probe::note( 'event ' . $ab_it_event );
		},
		PHP_INT_MAX
	);
}
add_action( AB_IT_Writers_Probe::ACCESS, array( 'AB_IT_Writers_Probe', 'access' ) );
add_action(
	'rest_api_init',
	static function () {
		AB_IT_Writers_Probe::note( 'rest_api_init' );
		register_rest_route(
			'ab-it-probe/v1',
			'/access',
			array(
				'methods'             => 'GET',
				'callback'            => array( 'AB_IT_Writers_Probe', 'access' ),
				'permission_callback' => '__return_true',
			)
		);
	}
);
