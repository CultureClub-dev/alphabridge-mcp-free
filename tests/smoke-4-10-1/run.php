<?php
/**
 * Minimal smoke test of the released 4.10.1 on one WordPress core, in CI and
 * on a Mac.
 *
 *   php tests/smoke-4-10-1/run.php
 *
 * Reads (environment):
 *   SMOKE_WP_CORE      A WordPress core (CI: the checkout of the pinned commit).
 *   SMOKE_WP_VERSION   The version that core must be (CI: the matrix).
 *   SMOKE_ROOT         A new or empty directory for the site, its logs and state.
 *   SMOKE_DB_HOST      Default 127.0.0.1:3306.
 *   SMOKE_DB_USER      Default root.
 *   SMOKE_DB_PASSWORD  Default empty.
 *   SMOKE_DB_NAME      Default wp72_smoke (created when missing).
 *   SMOKE_DB_PREFIX    Default wp72s_ (its tables are dropped first).
 *   SMOKE_PORT         Default 8797 (http://127.0.0.1:<port>).
 *
 * The plugin is packaged as a release is (git archive of the tag v4.10.1),
 * unpacked into a copy of the core beside the must-use plugin mu-plugin.php,
 * installed (wp_install()), activated (activate_plugin()) and served by
 * `php -S`. Checked: the activation; initialize with serverInfo 4.10.1;
 * tools/list; tools/call wp_site_info with the wordpress_version of the
 * matrix; the settings page with its title and the end mark of its footer.
 * No fatal error means HTTP 200 and valid JSON-RPC. The debug log must be
 * missing or empty before the control request, the last request of the run,
 * and hold bytes after it. It prints statuses, byte counts and fixed
 * sentences only: no log, no body of an answer, no credential.
 *
 * @package AlphaBridge_MCP
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

const SMOKE_TAG        = 'v4.10.1';
const SMOKE_TAG_COMMIT = 'ed880e58f32104f5b4dc54c6e058b40fc99f866b';
const SMOKE_PLUGIN     = 'alphabridge-mcp/alphabridge-mcp.php';
const SMOKE_PROTOCOL   = '2025-06-18';

$smoke_failed = array();
$smoke_server = null;

/**
 * Stop the run with a fixed sentence.
 *
 * @param string $message Why.
 */
function smoke_fail( $message ) {
	fwrite( STDERR, "smoke: $message\n" );
	exit( 1 );
}

/**
 * Stop the run: the test harness itself failed.
 *
 * @param string $message Why.
 */
function smoke_harness( $message ) {
	smoke_fail( 'test harness error: ' . $message );
}

/**
 * Record a check; a failed one makes the run red at its end.
 *
 * @param bool   $ok   Whether it held.
 * @param string $what What was checked.
 */
function smoke_check( $ok, $what ) {
	global $smoke_failed;
	echo ( $ok ? 'ok    ' : 'FAIL  ' ) . $what . "\n";
	if ( ! $ok ) {
		$smoke_failed[] = $what;
	}
}

/**
 * A setting from the environment.
 *
 * @param string $name    Variable.
 * @param string $default Default.
 * @return string
 */
function smoke_env( $name, $default ) {
	$value = getenv( $name );
	return false === $value || '' === $value ? $default : (string) $value;
}

/**
 * Run a command (an array, no shell) and return its exit code; output goes to the log.
 *
 * @param array  $command Command.
 * @param string $log     File for its output.
 * @return int
 */
function smoke_run( array $command, $log ) {
	$proc = proc_open( $command, array( 0 => array( 'file', '/dev/null', 'r' ), 1 => array( 'file', $log, 'a' ), 2 => array( 'file', $log, 'a' ) ), $pipes );
	return is_resource( $proc ) ? proc_close( $proc ) : 1;
}

/**
 * Stop the own php -S, if it runs; a shutdown function from its start on.
 */
function smoke_stop_server() {
	global $smoke_server;
	if ( is_resource( $smoke_server ) ) {
		$pid = proc_get_status( $smoke_server )['pid'];
		proc_terminate( $smoke_server );
		proc_close( $smoke_server );
		$smoke_server = null;
		echo "smoke: php -S (pid $pid) stopped\n";
	}
}

/**
 * One HTTP request to the site.
 *
 * @param string $method  GET or POST.
 * @param string $url     Address.
 * @param array  $headers Header lines.
 * @param string $body    Body of a POST.
 * @return array{0:int,1:string} Status and body.
 */
function smoke_http( $method, $url, array $headers, $body = '' ) {
	$curl = curl_init( $url );
	curl_setopt_array( $curl, array( CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 120 ) );
	if ( 'POST' === $method ) {
		curl_setopt( $curl, CURLOPT_POSTFIELDS, $body );
	}
	$text = curl_exec( $curl );
	return array( (int) curl_getinfo( $curl, CURLINFO_RESPONSE_CODE ), is_string( $text ) ? $text : '' );
}

/**
 * The size of the debug log: 0 when it is missing, -1 when it is no regular file.
 *
 * @param string $file Debug log.
 * @return int
 */
function smoke_log_size( $file ) {
	clearstatcache();
	if ( ! file_exists( $file ) && ! is_link( $file ) ) {
		return 0;
	}
	return is_file( $file ) && ! is_link( $file ) ? (int) filesize( $file ) : -1;
}

// ------------------------------------------------------------ the setting

$repo     = realpath( dirname( __DIR__, 2 ) );
$core     = rtrim( smoke_env( 'SMOKE_WP_CORE', '' ), '/' );
$expected = smoke_env( 'SMOKE_WP_VERSION', '' );
$root     = rtrim( smoke_env( 'SMOKE_ROOT', '' ), '/' );
$port     = (int) smoke_env( 'SMOKE_PORT', '8797' );
$db       = array(
	'host'     => smoke_env( 'SMOKE_DB_HOST', '127.0.0.1:3306' ),
	'user'     => smoke_env( 'SMOKE_DB_USER', 'root' ),
	'password' => (string) getenv( 'SMOKE_DB_PASSWORD' ),
	'name'     => smoke_env( 'SMOKE_DB_NAME', 'wp72_smoke' ),
	'prefix'   => smoke_env( 'SMOKE_DB_PREFIX', 'wp72s_' ),
);
if ( '' === $core || ! is_file( $core . '/wp-includes/version.php' ) ) {
	smoke_fail( 'SMOKE_WP_CORE names no WordPress core.' );
}
if ( '' === $root ) {
	smoke_fail( 'Set SMOKE_ROOT to a new or empty directory.' );
}
if ( ! preg_match( '/^[a-z0-9_]+$/i', $db['name'] ) || ! preg_match( '/^[a-z0-9_]+$/i', $db['prefix'] ) ) {
	smoke_fail( 'SMOKE_DB_NAME and SMOKE_DB_PREFIX may hold letters, digits and _ only.' );
}
$version = preg_match( "/\\\$wp_version = '([^']+)'/", (string) file_get_contents( $core . '/wp-includes/version.php' ), $m ) ? $m[1] : '';
if ( '' === $expected || $expected !== $version ) {
	smoke_fail( "SMOKE_WP_VERSION is '$expected', the core in SMOKE_WP_CORE is '$version'." );
}
if ( is_dir( $root ) && array() !== array_diff( (array) scandir( $root ), array( '.', '..' ) ) ) {
	smoke_fail( "$root is not empty." );
}
if ( ! is_dir( $root ) && ! mkdir( $root, 0700, true ) ) {
	smoke_fail( "Cannot create $root." );
}
$root = realpath( $root );
if ( 0 === strpos( $root . '/', $repo . '/' ) ) {
	smoke_fail( 'SMOKE_ROOT lies inside the working tree.' );
}
echo "smoke: WordPress $version from $core, PHP " . PHP_VERSION . "\n";
foreach ( array( 'log', 'site' ) as $dir ) {
	mkdir( "$root/$dir", 0700 );
}
$log    = "$root/log/steps.log";
$debug  = "$root/log/debug.log";
$site   = "$root/site";
$run_id = bin2hex( random_bytes( 16 ) );

// ------------------------------------------------- the core and the package

$items = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $core, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST );
foreach ( $items as $item ) {
	$rel = substr( (string) $item->getPathname(), strlen( $core ) + 1 );
	if ( '.git' === $rel || 0 === strpos( $rel, '.git/' ) ) {
		continue;
	}
	if ( $item->isDir() ) {
		is_dir( "$site/$rel" ) || mkdir( "$site/$rel", 0755 );
	} elseif ( ! copy( (string) $item->getPathname(), "$site/$rel" ) ) {
		smoke_fail( "Cannot copy $rel of the core." );
	}
}
$mu_file = "$site/wp-content/mu-plugins/smoke-4-10-1.php";
if ( ! is_dir( dirname( $mu_file ) ) && ! mkdir( dirname( $mu_file ), 0755 ) || ! copy( __DIR__ . '/mu-plugin.php', $mu_file ) ) {
	smoke_harness( 'the must-use plugin could not be put into the site.' );
}

$commit = trim( (string) shell_exec( 'git -C ' . escapeshellarg( $repo ) . ' rev-parse ' . escapeshellarg( SMOKE_TAG . '^{commit}' ) . ' 2>/dev/null' ) );
if ( SMOKE_TAG_COMMIT !== $commit ) {
	smoke_fail( SMOKE_TAG . " is not the commit of 4.10.1 here (found '$commit'); the checkout needs its tags." );
}
$tar = "$root/alphabridge-mcp-4.10.1.tar";
if ( 0 !== smoke_run( array( 'git', '-C', $repo, 'archive', SMOKE_TAG, '--prefix=alphabridge-mcp/', '-o', $tar ), $log ) ) {
	smoke_fail( 'git archive of the tag failed.' );
}
if ( 0 !== smoke_run( array( 'tar', '-xf', $tar, '-C', "$site/wp-content/plugins" ), $log ) ) {
	smoke_fail( 'The package did not unpack.' );
}
$header = (string) file_get_contents( "$site/wp-content/plugins/" . SMOKE_PLUGIN );
smoke_check( 1 === preg_match( '/^ \* Version: +4\.10\.1$/m', $header ), 'the package is 4.10.1 (git archive of ' . SMOKE_TAG . ' = ' . SMOKE_TAG_COMMIT . ', sha256 of the tar ' . hash_file( 'sha256', $tar ) . ')' );

// ------------------------------------------------------- database, config

$host    = $db['host'];
$db_port = 0;
$socket  = null;
if ( preg_match( '#^([^:]*):(/.+)$#', $host, $m ) ) {
	$host   = '' === $m[1] ? 'localhost' : $m[1];
	$socket = $m[2];
} elseif ( preg_match( '#^([^:]+):(\d+)$#', $host, $m ) ) {
	$host    = $m[1];
	$db_port = (int) $m[2];
}
mysqli_report( MYSQLI_REPORT_OFF );
$link = @mysqli_connect( $host, $db['user'], $db['password'], '', $db_port, $socket );
if ( ! $link ) {
	smoke_fail( 'No connection to MariaDB at ' . $db['host'] . ': ' . mysqli_connect_error() );
}
if ( ! mysqli_query( $link, 'CREATE DATABASE IF NOT EXISTS `' . $db['name'] . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci' ) || ! mysqli_select_db( $link, $db['name'] ) ) {
	smoke_fail( 'Cannot create the database: ' . mysqli_error( $link ) );
}
$tables_of_prefix = static function () use ( $link, $db ) {
	$found = mysqli_query( $link, "SHOW TABLES LIKE '" . mysqli_real_escape_string( $link, str_replace( '_', '\\_', $db['prefix'] ) . '%' ) . "'" );
	if ( false === $found ) {
		smoke_fail( 'SHOW TABLES failed: ' . mysqli_error( $link ) );
	}
	return array_column( mysqli_fetch_all( $found ), 0 );
};
// A fresh install: every table of the prefix goes, and none may be left.
foreach ( $tables_of_prefix() as $table ) {
	if ( ! mysqli_query( $link, 'DROP TABLE `' . $table . '`' ) ) {
		smoke_fail( "DROP TABLE `$table` failed: " . mysqli_error( $link ) );
	}
}
if ( array() !== $tables_of_prefix() ) {
	smoke_fail( 'Tables of the prefix ' . $db['prefix'] . ' are left after the reset: ' . implode( ', ', $tables_of_prefix() ) );
}
echo 'smoke: MariaDB ' . mysqli_get_server_info( $link ) . ', database ' . $db['name'] . ', prefix ' . $db['prefix'] . "\n";
mysqli_close( $link );

$url    = 'http://127.0.0.1:' . $port;
$define = static function ( $name, $value ) {
	return 'define( ' . var_export( $name, true ) . ', ' . var_export( $value, true ) . " );\n";
};
$config = "<?php\n// Written by tests/smoke-4-10-1/run.php for this run.\n";
foreach ( array( 'DB_NAME' => $db['name'], 'DB_USER' => $db['user'], 'DB_PASSWORD' => $db['password'], 'DB_HOST' => $db['host'], 'DB_CHARSET' => 'utf8mb4', 'DB_COLLATE' => '' ) as $name => $value ) {
	$config .= $define( $name, $value );
}
foreach ( array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT' ) as $salt ) {
	$config .= $define( $salt, bin2hex( random_bytes( 32 ) ) );
}
$config .= '$table_prefix = ' . var_export( $db['prefix'], true ) . ";\n";
foreach ( array( 'WP_HOME' => $url, 'WP_SITEURL' => $url, 'WP_DEBUG' => true, 'WP_DEBUG_LOG' => $debug, 'WP_DEBUG_DISPLAY' => false, 'DISABLE_WP_CRON' => true, 'AUTOMATIC_UPDATER_DISABLED' => true, 'WP_HTTP_BLOCK_EXTERNAL' => true, 'SMOKE_RUN_ID' => $run_id, 'SMOKE_STATE' => "$root/state.json" ) as $name => $value ) {
	$config .= $define( $name, $value );
}
$config .= "error_reporting( E_ALL );\n";
$config .= "// No mail leaves the test site.\n";
$config .= "\$GLOBALS['wp_filter']['pre_wp_mail'][10]['smoke_no_mail'] = array( 'function' => static function () { return true; }, 'accepted_args' => 1 );\n";
$config .= "if ( ! defined( 'ABSPATH' ) ) {\n\tdefine( 'ABSPATH', __DIR__ . '/' );\n}\n";
$config .= "require_once ABSPATH . 'wp-settings.php';\n";
file_put_contents( "$site/wp-config.php", $config );
chmod( "$site/wp-config.php", 0600 );
touch( "$root/state.json" );
chmod( "$root/state.json", 0600 );
file_put_contents( "$root/state.json", json_encode( array( 'port' => $port, 'id' => $run_id ) ) );

// ------------------------------------------------- install and activate

foreach ( array( 'install', 'activate' ) as $step ) {
	$code = smoke_run( array( PHP_BINARY, __DIR__ . '/site.php', $root, $step ), $log );
	smoke_check( 0 === $code, "$step (php site.php, exit $code)" );
	if ( 0 !== $code ) {
		smoke_fail( "$step failed; its log is not shown." );
	}
}
$state = json_decode( (string) file_get_contents( "$root/state.json" ), true );

// ------------------------------------------------------------ served

$smoke_server = proc_open(
	array( PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $site ),
	array( 0 => array( 'file', '/dev/null', 'r' ), 1 => array( 'file', "$root/log/server.log", 'a' ), 2 => array( 'file', "$root/log/server.log", 'a' ) ),
	$pipes
);
if ( ! is_resource( $smoke_server ) ) {
	smoke_harness( 'php -S did not start.' );
}
register_shutdown_function( 'smoke_stop_server' );
// The site answers with the id of the run from state.json, which no URL
// holds, and the PID of the PHP process that answers.
$pid    = proc_get_status( $smoke_server )['pid'];
$answer = null;
for ( $i = 0; $i < 60 && proc_get_status( $smoke_server )['running']; $i++ ) {
	$answer = json_decode( smoke_http( 'GET', "$url/?smoke=ready", array() )[1], true );
	if ( $run_id === ( $answer['id'] ?? null ) ) {
		break;
	}
	usleep( 250000 );
}
$from  = (int) ( $answer['pid'] ?? 0 );
$own   = $from === $pid || ( $from > 0 && (int) trim( (string) shell_exec( 'ps -o ppid= -p ' . $from ) ) === $pid );
$id_ok = $run_id === ( $answer['id'] ?? null );
$runs  = proc_get_status( $smoke_server )['running'];
if ( ! $id_ok || ! $own || ! $runs ) {
	smoke_harness( "the answer to the readiness request is not from this run's php -S (id of the run: " . ( $id_ok ? 'yes' : 'no' ) . ", PID $from of the own php -S $pid or its child: " . ( $own ? 'yes' : 'no' ) . ', own php -S runs: ' . ( $runs ? 'yes' : 'no' ) . ').' );
}
smoke_check( true, "php -S (pid $pid) serves this run's site at $url" );

// JSON-RPC over HTTP; valid means HTTP 200, version 2.0, the same id and a result.
$endpoint = "$url/?rest_route=/alphabridge/v1/mcp";
$headers  = array( 'Content-Type: application/json', 'Accept: application/json, text/event-stream', 'Authorization: Bearer ' . $state['token'] );
$rpc      = static function ( $id, $method, array $params ) use ( $endpoint, &$headers ) {
	list( $status, $body ) = smoke_http( 'POST', $endpoint, $headers, (string) json_encode( array( 'jsonrpc' => '2.0', 'id' => $id, 'method' => $method, 'params' => $params ) ) );
	$answer                = json_decode( $body, true );
	$valid                 = 200 === $status && is_array( $answer ) && '2.0' === ( $answer['jsonrpc'] ?? null ) && $id === ( $answer['id'] ?? null ) && is_array( $answer['result'] ?? null );
	return array( $valid, $valid ? $answer['result'] : array(), "HTTP $status, " . strlen( $body ) . ' bytes' );
};

list( $valid, $init, $said ) = $rpc( 1, 'initialize', array( 'protocolVersion' => SMOKE_PROTOCOL, 'capabilities' => new stdClass(), 'clientInfo' => array( 'name' => 'smoke-4-10-1', 'version' => '1' ) ) );
$info = $init['serverInfo'] ?? null;
smoke_check( $valid && is_array( $info ) && ! array_is_list( $info ) && is_string( $info['name'] ?? null ) && '' !== $info['name'] && '4.10.1' === ( $info['version'] ?? null ), "initialize: valid JSON-RPC with serverInfo name and version 4.10.1 ($said)" );

$headers[] = 'MCP-Protocol-Version: ' . SMOKE_PROTOCOL;
list( $valid, $list, $said ) = $rpc( 2, 'tools/list', array() );
smoke_check( $valid && in_array( 'wp_site_info', array_column( (array) ( $list['tools'] ?? array() ), 'name' ), true ), "tools/list: valid JSON-RPC naming wp_site_info ($said)" );

list( $valid, $call, $said ) = $rpc( 3, 'tools/call', array( 'name' => 'wp_site_info', 'arguments' => new stdClass() ) );
$texts    = array_values( array_filter( (array) ( $call['content'] ?? array() ), static fn( $part ) => is_array( $part ) && 'text' === ( $part['type'] ?? '' ) ) );
$site_inf = 1 === count( $texts ) ? json_decode( (string) ( $texts[0]['text'] ?? '' ), true ) : null;
smoke_check( $valid && false === ( $call['isError'] ?? true ) && is_array( $site_inf ) && $expected === ( $site_inf['wordpress_version'] ?? null ), "tools/call wp_site_info: valid JSON-RPC, no isError, wordpress_version equal to '$expected' ($said)" );

$cookies = array();
foreach ( (array) $state['cookies'] as $name => $value ) {
	$cookies[] = $name . '=' . rawurlencode( (string) $value );
}
list( $status, $page ) = smoke_http( 'GET', "$url/wp-admin/options-general.php?page=alphabridge-mcp", array( 'Cookie: ' . implode( '; ', $cookies ) ) );
$title = strpos( $page, 'id="ab-mode-title"' );
$end   = strpos( $page, "<!-- smoke-end-$run_id -->" );
smoke_check( 200 === $status && false !== $title && false !== $end && $end > $title, "the settings page renders its title and then the end mark of the admin footer (HTTP $status, " . strlen( $page ) . ' bytes)' );

// The debug log: missing or empty up to here; the control request, the last
// request of the run, must write to it.
$before = smoke_log_size( $debug );
smoke_check( 0 === $before, 'the debug log is missing or empty before the control request (' . ( -1 === $before ? 'no regular file' : "$before bytes" ) . ')' );
list( $status ) = smoke_http( 'GET', "$url/?smoke=control", array() );
smoke_stop_server();
$after = smoke_log_size( $debug );
if ( 204 !== $status || $after <= 0 ) {
	smoke_harness( "the control request (HTTP $status) wrote nothing to the debug log (" . ( -1 === $after ? 'no regular file' : "$after bytes" ) . '), so the log is not shown to work.' );
}

if ( array() !== $smoke_failed ) {
	echo 'smoke: RED, ' . count( $smoke_failed ) . " checks failed\n";
	exit( 1 );
}
echo "smoke: green on WordPress $version\n";
exit( 0 );
