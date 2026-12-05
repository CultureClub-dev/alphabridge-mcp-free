<?php
/**
 * One request of an integration site through an entrance file of its
 * WordPress, in a process of its own (SyncWritersLoadTimeTest, T4-7): the
 * file runs as the web server runs it (bin/router.php), so WordPress loads
 * as it does for that entrance.
 *
 *   php entrance-call.php <state.json> <a|b> cron <report>
 *       wp-cron.php: the events due run (DOING_CRON).
 *   php entrance-call.php <state.json> <a|b> rest <report> <route>
 *       index.php with ?rest_route=<route>: a GET of the REST API, without
 *       credentials.
 *
 * <report> is a function or Class::method of the site's code. Its return
 * value goes out as the result line of AB_MCP_IT_Child (results.report),
 * from a shutdown function registered at the end of the queue after every
 * other (as AB_MCP_IT_Child::run(), Codex round 1, A2), and is read by
 * AB_MCP_IT_Process::result(). A shutdown function runs after a fatal error
 * too: the parent counts a run only with status 0.
 *
 * @package AlphaBridge_MCP
 */

if ( 'cli' !== PHP_SAPI || ! in_array( count( $argv ), array( 5, 6 ), true ) ) {
	exit( 2 );
}

require dirname( __DIR__ ) . '/support/class-it-sites.php';
require dirname( __DIR__ ) . '/support/class-it-child.php';

putenv( 'AB_IT_STATE=' . $argv[1] );
$ab_it_key    = $argv[2];
$ab_it_report = $argv[4];
$ab_it_root   = AB_MCP_IT_Sites::docroot( $ab_it_key );
if ( 'cron' === $argv[3] && 5 === count( $argv ) ) {
	$ab_it_file = 'wp-cron.php';
	$ab_it_get  = array();
} elseif ( 'rest' === $argv[3] && 6 === count( $argv ) ) {
	$ab_it_file = 'index.php';
	$ab_it_get  = array( 'rest_route' => $argv[5] );
} else {
	fwrite( STDERR, "Usage: php entrance-call.php <state.json> <a|b> cron <report> | rest <report> <route>\n" );
	exit( 2 );
}

register_shutdown_function(
	static function () use ( $ab_it_report ) {
		register_shutdown_function(
			static function () use ( $ab_it_report ) {
				register_shutdown_function(
					static function () use ( $ab_it_report ) {
						$callable = false !== strpos( $ab_it_report, '::' ) ? explode( '::', $ab_it_report, 2 ) : $ab_it_report;
						$json     = json_encode(
							array(
								'completed' => true,
								'results'   => array( 'report' => is_callable( $callable ) ? call_user_func( $callable ) : null ),
								'seams'     => array(),
							),
							JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION
						);
						echo "\n" . AB_MCP_IT_Child::RESULT_LINE . "\n" . $json . "\n";
					}
				);
			}
		);
	}
);

$ab_it_query = http_build_query( $ab_it_get );
$_GET        = $ab_it_get;
$_REQUEST    = $ab_it_get;
$_SERVER     = array_merge(
	$_SERVER,
	AB_MCP_IT_Sites::server_vars( $ab_it_key ),
	array(
		'REQUEST_URI'     => '/' . ( 'index.php' === $ab_it_file ? '' : $ab_it_file ) . ( '' === $ab_it_query ? '' : '?' . $ab_it_query ),
		'QUERY_STRING'    => $ab_it_query,
		'SCRIPT_NAME'     => '/' . $ab_it_file,
		'PHP_SELF'        => '/' . $ab_it_file,
		'SCRIPT_FILENAME' => $ab_it_root . '/' . $ab_it_file,
		'DOCUMENT_ROOT'   => $ab_it_root,
	)
);
unset( $ab_it_query );
chdir( $ab_it_root );
require $ab_it_root . '/' . $ab_it_file;
