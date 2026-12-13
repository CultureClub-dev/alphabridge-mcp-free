<?php
/**
 * T4-7 (move to Pro, branch 4; ML41 line 1 (b)): the engine loads after the
 * plugins, at every entrance of WordPress, so that a plugin hooked at
 * ab_mcp_sync_writers as its file loads is there in time. The engine
 * (includes/sync/class-sync-engine.php) registers the writers of this plugin
 * and fires ab_mcp_sync_writers as it loads; it loads only inside functions
 * (AB_MCP_Transfer::load(), the tools of staging, the push and the way
 * back, and the report where it asks whether a kind has a writer,
 * AB_MCP_Sync_Single::written(), case 11 of the partial takeover). If this
 * plugin loaded it as its own file loads, the action would
 * fire before the plugins loaded after it, and such a plugin would miss it,
 * depending on the entrance.
 *
 * On site B, with the test plugin fixtures/writers-probe/ active, whose file
 * name sorts after alphabridge-mcp/ (as a plugin that loads after this one):
 * it hooks its callback at ab_mcp_sync_writers as its file loads and notes
 * each moment (see the plugin). Each case takes an entrance for real in a
 * process of its own and reads the notes:
 *
 * - T4-7.1 a request (bin/site-call.php: WordPress loaded as a request to
 *   the home page; plugins_loaded with this plugin's hooks of
 *   alphabridge-mcp.php :166 and :171), then the access in its plan;
 * - T4-7.2 the activation of this plugin (activate_plugin(), its activation
 *   hook of alphabridge-mcp.php :180), in a request in which it was not
 *   active, then the access in its plan;
 * - T4-7.3 a request of WP-Cron (wp-cron.php through bin/entrance-call.php)
 *   that runs the events this plugin hooks (alphabridge-mcp.php :114 and
 *   :176), then the access as an event of its own;
 * - T4-7.4 a request of the REST API (index.php with ?rest_route= through
 *   bin/entrance-call.php; this plugin hooks its routes on init,
 *   alphabridge-mcp.php :189–:194), the access in the callback of a route.
 *
 * What each case holds: the notes show the entrance (the hook that fired); at
 * the end of the loading of the plugins (the end of plugins_loaded; in the
 * activation, activated_plugin) and immediately before the first access to
 * the engine, AB_MCP_Sync_Engine is not loaded and ab_mcp_sync_writers has
 * not fired; after that access the callback has run exactly once, between
 * the two. A child that does not end with status 0 and its result line (a
 * fatal error, an exit, a signal) is a failure with what it left. The notes
 * of each case go to AB_IT_ROOT/log/writers-load-time-<case>.json, beside
 * the logs of the sites, for a look after a run.
 *
 * Red without the commit: a change to alphabridge-mcp.php that calls
 * AB_MCP_Transfer::load() as the file loads makes every case red (belege of
 * branch 4, 4.1a).
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Process;
use AB_MCP_IT_Sites;
use AB_MCP_Protected_Store;
use AB_MCP_Update_Log;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class SyncWritersLoadTimeTest extends TestCase {

	/** The site of the cases. */
	private const SITE = 'b';

	/** The test plugin, a single file. */
	private const PROBE = 'zz-ab-it-writers-probe.php';

	/** The version in its header. */
	private const PROBE_VERSION = '1.0.0';

	protected function setUp(): void {
		AB_MCP_IT_Sites::reset( self::SITE );
		if ( ! copy( __DIR__ . '/fixtures/writers-probe/' . self::PROBE, self::probe_path() ) ) {
			throw new RuntimeException( 'Cannot put the test plugin on site ' . self::SITE . '.' );
		}
		$done = self::plan(
			array(
				array(
					'call'   => 'activate_plugin',
					'args'   => array( self::PROBE ),
					'as'     => 'probe',
					'expect' => 'result',
				),
				array(
					'call' => 'get_option',
					'args' => array( 'active_plugins' ),
					'as'   => 'active',
				),
			),
			'the activation of the test plugin'
		);
		self::assertSame( array( AB_MCP_IT_Sites::PLUGIN, self::PROBE ), $done['active'], 'The test plugin loads after this plugin.' );
	}

	protected function tearDown(): void {
		AB_MCP_IT_Sites::reset( self::SITE );
		if ( is_file( self::probe_path() ) ) {
			unlink( self::probe_path() );
		}
	}

	/**
	 * T4-7.1. Prüft: in a request, a plugin that loads after this one and
	 * hooks ab_mcp_sync_writers as it loads finds the engine not loaded and
	 * the action not fired at the end of plugins_loaded and before the first
	 * access, and its callback runs once at that access.
	 * Sonst: Pro, loaded after Free, would miss the registration of its
	 * writers in a request where the engine loaded early, and its kinds would
	 * be missing from the run of that request.
	 */
	public function testAPluginLoadedAfterThisOneRegistersItsWritersAtTheFirstAccessInARequest(): void {
		$log = self::plan(
			array(
				array(
					'call' => 'AB_IT_Writers_Probe::access',
					'as'   => 'log',
				),
			),
			'T4-7.1 request'
		)['log'];
		$show = self::keep( 'T4-7.1', $log );
		self::assertTrue( self::first( $log, 'loaded' )['free'], 'The test plugin loaded after this plugin. ' . $show );
		$end = self::first( $log, 'plugins_loaded' );
		self::assertSame( array( false, false ), array( $end['cron'], $end['rest'] ), 'A request, neither WP-Cron nor the REST API. ' . $show );
		self::assert_registered_at_the_access( $log, 'plugins_loaded', $show );
	}

	/**
	 * T4-7.2. Prüft: in the request that activates this plugin, the test
	 * plugin, loaded before it, finds the engine not loaded and the action
	 * not fired after the activation and before the first access, and its
	 * callback runs once at that access.
	 * Sonst: activating Free beside an active Pro would register the writers
	 * of Free alone in that request, or fail where its file loads the engine.
	 */
	public function testAPluginRegistersItsWritersAtTheFirstAccessInTheRequestThatActivatesThisOne(): void {
		$off = self::plan(
			array(
				array(
					'call' => 'deactivate_plugins',
					'args' => array( AB_MCP_IT_Sites::PLUGIN ),
				),
				array(
					'call' => 'get_option',
					'args' => array( 'active_plugins' ),
					'as'   => 'active',
				),
			),
			'T4-7.2 deactivation'
		);
		self::assertSame( array( self::PROBE ), array_values( $off['active'] ), 'This plugin is not active before the case.' );
		$done = self::plan(
			array(
				array(
					'call'   => 'activate_plugin',
					'args'   => array( AB_MCP_IT_Sites::PLUGIN ),
					'as'     => 'activation',
					'expect' => 'result',
				),
				array(
					'call' => 'AB_IT_Writers_Probe::access',
					'as'   => 'log',
				),
				array(
					'call' => 'get_option',
					'args' => array( 'active_plugins' ),
					'as'   => 'active',
				),
			),
			'T4-7.2 activation'
		);
		$log  = $done['log'];
		$show = self::keep( 'T4-7.2', $log );
		self::assertNull( $done['activation'], 'activate_plugin() activated this plugin. ' . $show );
		self::assertSame( array( AB_MCP_IT_Sites::PLUGIN, self::PROBE ), $done['active'], $show );
		self::assertFalse( self::first( $log, 'loaded' )['free'], 'This plugin was not loaded when the request began. ' . $show );
		self::assertFalse( self::first( $log, 'plugins_loaded' )['free'], $show );
		$at = array_column( $log, 'at' );
		self::assertLessThan( array_search( 'activated', $at, true ), array_search( 'activate', $at, true ), 'Its activation hook ran, then activated_plugin. ' . $show );
		self::assert_registered_at_the_access( $log, 'activated', $show );
	}

	/**
	 * T4-7.3. Prüft: in a request of WP-Cron that runs the two events this
	 * plugin hooks, the test plugin finds the engine not loaded and the
	 * action not fired at the end of plugins_loaded and before the first
	 * access, an event after those two, and its callback runs once there.
	 * Sonst: a run started by WP-Cron would miss the writers of Pro.
	 */
	public function testAPluginLoadedAfterThisOneRegistersItsWritersAtTheFirstAccessInARequestOfWpCron(): void {
		$events = array( AB_MCP_Update_Log::RESUME, AB_MCP_Protected_Store::CRON );
		$due    = self::plan(
			array(
				// A hold with auto_off of the test plugin (its version, so
				// nothing is released): this plugin keeps RESUME planned in a
				// request of WP-Cron only while such a hold is open.
				array(
					'call'   => 'update_site_option',
					'args'   => array(
						'ab_mcp_pro_update_holds',
						array(
							'plugin:' . self::PROBE => array(
								'version'  => self::PROBE_VERSION,
								'auto_off' => true,
								'time'     => time(),
								'reason'   => 'T4-7.3',
							),
						),
					),
					'as'     => 'hold',
					'expect' => 'result',
				),
				array(
					'call' => 'AB_IT_Writers_Probe::due',
					'args' => array( array_merge( $events, array( 'ab_it_writers_probe_access' ) ) ),
					'as'   => 'due',
				),
			),
			'T4-7.3 events'
		)['due'];
		self::assertSame( array_merge( $events, array( 'ab_it_writers_probe_access' ) ), $due, 'Due: the two events of this plugin, then the access.' );
		$log  = self::entrance( 'cron', array(), 'T4-7.3 WP-Cron' );
		$show = self::keep( 'T4-7.3', $log );
		self::assertTrue( self::first( $log, 'loaded' )['free'], 'The test plugin loaded after this plugin. ' . $show );
		self::assertTrue( self::first( $log, 'plugins_loaded' )['cron'], 'A request of WP-Cron. ' . $show );
		$at     = array_column( $log, 'at' );
		$before = array_search( 'before', $at, true );
		foreach ( $events as $event ) {
			$ran = array_search( 'event ' . $event, $at, true );
			self::assertIsInt( $ran, 'WP-Cron ran the event ' . $event . '. ' . $show );
			self::assertLessThan( $before, $ran, $show );
			self::assertTrue( $log[ $ran ]['cron'], $show );
		}
		self::assert_registered_at_the_access( $log, 'plugins_loaded', $show );
	}

	/**
	 * T4-7.4. Prüft: in a request of the REST API, the test plugin finds the
	 * engine not loaded and the action not fired at the end of
	 * plugins_loaded and before the first access, in the callback of a
	 * route, and its callback runs once there.
	 * Sonst: a run started over the REST API (the MCP endpoint) would miss
	 * the writers of Pro.
	 */
	public function testAPluginLoadedAfterThisOneRegistersItsWritersAtTheFirstAccessInARequestOfTheRestApi(): void {
		$log  = self::entrance( 'rest', array( '/ab-it-probe/v1/access' ), 'T4-7.4 REST API' );
		$show = self::keep( 'T4-7.4', $log );
		self::assertTrue( self::first( $log, 'loaded' )['free'], 'The test plugin loaded after this plugin. ' . $show );
		$init = self::first( $log, 'rest_api_init' );
		self::assertTrue( $init['rest'], 'A request of the REST API. ' . $show );
		self::assertTrue( self::first( $log, 'before' )['rest'], 'The access in the callback of its route. ' . $show );
		self::assert_registered_at_the_access( $log, 'plugins_loaded', $show );
	}

	/**
	 * At the end of the loading (the note $end) and immediately before the
	 * first access: the engine not loaded, the action not fired, the
	 * callback not run; after the access: the callback ran once, between
	 * the two, and the engine is loaded.
	 *
	 * @param array[] $log  The notes of the test plugin.
	 * @param string  $end  The note at the end of the loading of the plugins.
	 * @param string  $show The notes for a message.
	 */
	private static function assert_registered_at_the_access( array $log, string $end, string $show ): void {
		$at     = array_column( $log, 'at' );
		$last   = array_search( $end, $at, true );
		$before = array_search( 'before', $at, true );
		$after  = array_search( 'after', $at, true );
		self::assertIsInt( $last, 'A note at the end of the loading (' . $end . '). ' . $show );
		self::assertIsInt( $before, 'A note before the first access. ' . $show );
		self::assertIsInt( $after, 'A note after the first access. ' . $show );
		self::assertLessThan( $before, $last, $show );
		foreach ( array( $last, $before ) as $i ) {
			self::assertSame(
				array(
					'engine' => false,
					'fired'  => 0,
					'runs'   => 0,
				),
				array(
					'engine' => $log[ $i ]['engine'],
					'fired'  => $log[ $i ]['fired'],
					'runs'   => $log[ $i ]['runs'],
				),
				'At ' . $log[ $i ]['at'] . ': the engine not loaded, ab_mcp_sync_writers not fired, the callback not run. ' . $show
			);
		}
		$callbacks = array_keys( $at, 'callback', true );
		self::assertCount( 1, $callbacks, 'The callback ran once. ' . $show );
		self::assertTrue( $before < $callbacks[0] && $callbacks[0] < $after, 'The callback ran at the first access. ' . $show );
		self::assertSame(
			array(
				'engine' => true,
				'fired'  => 1,
				'runs'   => 1,
			),
			array(
				'engine' => $log[ $after ]['engine'],
				'fired'  => $log[ $after ]['fired'],
				'runs'   => $log[ $after ]['runs'],
			),
			'After the first access. ' . $show
		);
	}

	/**
	 * The notes of a case, kept in the log folder of the sites; the notes
	 * themselves.
	 *
	 * @param string  $case The case (T4-7.1 …).
	 * @param array[] $log  The notes.
	 * @return string The notes for a message.
	 */
	private static function keep( string $case, array $log ): string {
		$json = (string) json_encode( $log, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		file_put_contents( AB_MCP_IT_Sites::state()['root'] . '/log/writers-load-time-' . $case . '.json', $json . "\n" );
		return $case . ': ' . json_encode( $log );
	}

	/**
	 * The first note of a name.
	 *
	 * @param array[] $log  Notes.
	 * @param string  $name Name.
	 * @return array
	 */
	private static function first( array $log, string $name ): array {
		foreach ( $log as $note ) {
			if ( $name === $note['at'] ) {
				return $note;
			}
		}
		self::fail( 'No note ' . $name . ': ' . json_encode( $log ) );
	}

	/**
	 * A plan of AB_MCP_IT_Child on the site, in a process of its own.
	 *
	 * @param array  $calls The calls.
	 * @param string $what  For a message.
	 * @return array The results by name.
	 */
	private static function plan( array $calls, string $what ): array {
		return self::child( AB_MCP_IT_Process::child_command( self::SITE ), (string) json_encode( array( 'calls' => $calls ) ), $what );
	}

	/**
	 * A request through an entrance file (bin/entrance-call.php); the notes
	 * of the test plugin.
	 *
	 * @param string   $entrance cron or rest.
	 * @param string[] $more     Further arguments.
	 * @param string   $what     For a message.
	 * @return array[]
	 */
	private static function entrance( string $entrance, array $more, string $what ): array {
		$report = self::child( array_merge( array( PHP_BINARY, __DIR__ . '/bin/entrance-call.php', AB_MCP_IT_Sites::state_file(), self::SITE, $entrance, 'AB_IT_Writers_Probe::log' ), $more ), '', $what )['report'];
		self::assertIsArray( $report, $what . ': the notes of the test plugin.' );
		return $report;
	}

	/**
	 * Run a child and read its result line; a child that did not end with
	 * status 0 and its result line is a failure with what it left.
	 *
	 * @param string[] $command Command.
	 * @param string   $stdin   Bytes for its stdin.
	 * @param string   $what    For a message.
	 * @return array The results.
	 */
	private static function child( array $command, string $stdin, string $what ): array {
		$run    = AB_MCP_IT_Process::run( $command, $stdin );
		$result = AB_MCP_IT_Process::result( $run );
		$left   = sprintf( "\nexit %s, signal %s, %.1f s\nstdout: %s\nstderr: %s", var_export( $run['exit'], true ), var_export( $run['signal'], true ), $run['seconds'], substr( $run['stdout'], -3000 ), substr( $run['stderr'], -3000 ) );
		self::assertFalse( $run['timed_out'], $what . ': the child was ended at its time limit.' . $left );
		self::assertSame( 0, $run['exit'], $what . ': the child did not end with status 0 (a fatal error, an exit or a signal).' . $left );
		self::assertNotNull( $result, $what . ': the child printed no result line at the end of its shutdown.' . $left );
		return $result['results'];
	}

	/**
	 * The path of the test plugin on the site.
	 *
	 * @return string
	 */
	private static function probe_path(): string {
		return AB_MCP_IT_Sites::docroot( self::SITE ) . '/wp-content/plugins/' . self::PROBE;
	}
}
