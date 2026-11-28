<?php
/**
 * Smoke test of the released 4.10.1 on one WordPress core, in CI and on a Mac.
 *
 *   php tests/smoke-4-10-1/run.php
 *   php tests/smoke-4-10-1/run.php logs <root>   the logs of a run, masked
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
 * The plugin is packaged as a release is: git archive of the tag v4.10.1
 * (export-ignore applies), unpacked into wp-content/plugins of a copy of the
 * core, beside the must-use plugin mu-plugin.php of this folder. WordPress is
 * installed (wp_install()), the plugin activated (activate_plugin()) and the
 * site served by `php -S`. Over HTTP the MCP endpoint of 4.10.1 answers
 * initialize, tools/list and tools/call of wp_site_info with a connection
 * token of the plugin, and the settings page renders to its end for the
 * administrator. Red when one of these fails; when a log holds a fatal
 * error, warning, notice or deprecation that was raised in the folder of the
 * plugin or whose call stack passes through it; when a message raised in the
 * core has no call stack (origin unclear); or when the test harness cannot
 * show that the logs work (control entry, readable logs).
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
const SMOKE_KINDS      = '/^(?:\[[^\]]+\] )?(?:PHP )?(Fatal error|Parse error|Recoverable fatal error|Warning|Notice|Deprecated|Strict Standards):\s+/';

$smoke_failed  = array();
$smoke_secrets = array();
$smoke_server  = null;

/**
 * The text with the token and the cookie values of the run masked.
 *
 * @param string $text Text.
 * @return string
 */
function smoke_mask( $text ) {
	global $smoke_secrets;
	return array() === $smoke_secrets ? (string) $text : str_replace( $smoke_secrets, '***', (string) $text );
}

/**
 * What is masked: the token, each cookie value (as it is, url-encoded both
 * ways) and the long parts of a cookie (its session and its HMAC), longest first.
 *
 * @param array $state The state of a run.
 * @return string[]
 */
function smoke_secrets_of( array $state ) {
	$out = array();
	foreach ( array_merge( array( (string) ( $state['token'] ?? '' ) ), array_map( 'strval', array_values( (array) ( $state['cookies'] ?? array() ) ) ) ) as $value ) {
		if ( strlen( $value ) < 16 ) {
			continue;
		}
		array_push( $out, $value, rawurlencode( $value ), urlencode( $value ) );
		foreach ( explode( '|', $value ) as $part ) {
			if ( strlen( $part ) >= 16 ) {
				$out[] = $part;
			}
		}
	}
	$out = array_values( array_unique( $out ) );
	usort(
		$out,
		static function ( $a, $b ) {
			return strlen( $b ) - strlen( $a );
		}
	);
	return $out;
}

/**
 * Stop the run with a message.
 *
 * @param string $message Why.
 */
function smoke_fail( $message ) {
	fwrite( STDERR, 'smoke: ' . smoke_mask( $message ) . "\n" );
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
	echo ( $ok ? 'ok    ' : 'FAIL  ' ) . smoke_mask( $what ) . "\n";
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
 * Stop the own php -S, if it runs; registered as a shutdown function, so an
 * exit anywhere after its start stops it too.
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
	curl_setopt_array(
		$curl,
		array(
			CURLOPT_CUSTOMREQUEST  => $method,
			CURLOPT_HTTPHEADER     => $headers,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_CONNECTTIMEOUT => 5,
			CURLOPT_TIMEOUT        => 120,
		)
	);
	if ( 'POST' === $method ) {
		curl_setopt( $curl, CURLOPT_POSTFIELDS, $body );
	}
	$text   = curl_exec( $curl );
	$status = (int) curl_getinfo( $curl, CURLINFO_RESPONSE_CODE );
	return array( $status, is_string( $text ) ? $text : '' );
}

/**
 * The lines of a log the harness must read; a missing or unreadable one is
 * an error of the harness.
 *
 * @param string $file Log.
 * @return string[]
 */
function smoke_lines( $file ) {
	$lines = is_file( $file ) && is_readable( $file ) ? file( $file, FILE_IGNORE_NEW_LINES ) : false;
	if ( false === $lines ) {
		smoke_harness( basename( dirname( $file ) ) . '/' . basename( $file ) . ' cannot be read.' );
	}
	return $lines;
}

/**
 * The entries of a log: a line that starts with [time] or with a PHP message
 * opens one, the lines after it (a stack trace) belong to it.
 *
 * @param string[] $lines Lines.
 * @return string[]
 */
function smoke_entries( array $lines ) {
	$entries = array();
	foreach ( $lines as $line ) {
		if ( array() === $entries || preg_match( '/^\[[^\]]+\] /', $line ) || preg_match( SMOKE_KINDS, $line ) ) {
			$entries[] = $line;
		} else {
			$entries[ count( $entries ) - 1 ] .= "\n" . $line;
		}
	}
	return $entries;
}

/**
 * The kind of a message as PHP names it in a log.
 *
 * @param int $type E_* constant.
 * @return string
 */
function smoke_kind_of( $type ) {
	switch ( $type ) {
		case E_WARNING:
		case E_USER_WARNING:
		case E_CORE_WARNING:
		case E_COMPILE_WARNING:
			return 'Warning';
		case E_NOTICE:
		case E_USER_NOTICE:
			return 'Notice';
		case E_DEPRECATED:
		case E_USER_DEPRECATED:
			return 'Deprecated';
		case E_RECOVERABLE_ERROR:
			return 'Recoverable fatal error';
		case 2048:
			return 'Strict Standards';
		default:
			return 'Fatal error';
	}
}

/**
 * Whether a path lies in a folder.
 *
 * @param string $path   Path.
 * @param string $folder Folder.
 * @return bool
 */
function smoke_in( $path, $folder ) {
	return 0 === strpos( (string) $path, $folder . '/' );
}

// ---------------------------------------------------------- logs of a run

if ( isset( $argv[1] ) && 'logs' === $argv[1] ) {
	$root  = rtrim( (string) ( $argv[2] ?? '' ), '/' );
	$state = is_file( "$root/state.json" ) ? json_decode( (string) file_get_contents( "$root/state.json" ), true ) : array();
	$smoke_secrets = smoke_secrets_of( is_array( $state ) ? $state : array() );
	foreach ( (array) glob( "$root/log/*" ) as $file ) {
		$lines = (array) file( (string) $file, FILE_IGNORE_NEW_LINES );
		echo '==> ' . basename( (string) $file ) . ' (last 200 of ' . count( $lines ) . " lines) <==\n";
		foreach ( array_slice( $lines, -200 ) as $line ) {
			echo smoke_mask( (string) $line ) . "\n";
		}
	}
	exit( 0 );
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
if ( smoke_in( $root, $repo ) ) {
	smoke_fail( 'SMOKE_ROOT lies inside the working tree.' );
}
echo "smoke: WordPress $version from $core, PHP " . PHP_VERSION . "\n";
foreach ( array( 'log', 'site' ) as $dir ) {
	mkdir( "$root/$dir", 0700 );
}
$log    = "$root/log/steps.log";
$trace  = "$root/log/trace.jsonl";
$site   = "$root/site";
$run_id = bin2hex( random_bytes( 16 ) );
touch( $log );
touch( $trace );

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
$mu_dir = "$site/wp-content/mu-plugins";
if ( ! is_dir( $mu_dir ) && ! mkdir( $mu_dir, 0755 ) || ! copy( __DIR__ . '/mu-plugin.php', "$mu_dir/smoke-4-10-1.php" ) ) {
	smoke_harness( 'the must-use plugin could not be put into the site.' );
}

$commit = trim( (string) shell_exec( 'git -C ' . escapeshellarg( $repo ) . ' rev-parse ' . escapeshellarg( SMOKE_TAG . '^{commit}' ) . ' 2>/dev/null' ) );
if ( SMOKE_TAG_COMMIT !== $commit ) {
	smoke_fail( SMOKE_TAG . " is not the commit of 4.10.1 here (found '$commit'); the checkout needs its tags." );
}
$tar = "$root/alphabridge-mcp-4.10.1.tar";
if ( 0 !== smoke_run( array( 'git', '-C', $repo, 'archive', SMOKE_TAG, '--prefix=alphabridge-mcp/', '-o', $tar ), $log ) ) {
	smoke_fail( "git archive of the tag failed ($log)." );
}
if ( 0 !== smoke_run( array( 'tar', '-xf', $tar, '-C', "$site/wp-content/plugins" ), $log ) ) {
	smoke_fail( "The package did not unpack ($log)." );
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
foreach ( array( 'WP_HOME' => $url, 'WP_SITEURL' => $url, 'WP_DEBUG' => true, 'WP_DEBUG_LOG' => "$root/log/debug.log", 'WP_DEBUG_DISPLAY' => false, 'DISABLE_WP_CRON' => true, 'AUTOMATIC_UPDATER_DISABLED' => true, 'WP_HTTP_BLOCK_EXTERNAL' => true, 'SMOKE_RUN_ID' => $run_id, 'SMOKE_TRACE_LOG' => $trace ) as $name => $value ) {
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
file_put_contents( "$root/state.json", json_encode( array( 'port' => $port ) ) );

// ------------------------------------------------- install and activate

foreach ( array( 'install', 'activate' ) as $step ) {
	$code = smoke_run( array( PHP_BINARY, __DIR__ . '/site.php', $root, $step ), $log );
	if ( 'activate' === $step ) {
		$state         = json_decode( (string) file_get_contents( "$root/state.json" ), true );
		$smoke_secrets = smoke_secrets_of( is_array( $state ) ? $state : array() );
	}
	smoke_check( 0 === $code, "$step (php site.php, exit $code)" );
	if ( 0 !== $code ) {
		echo smoke_mask( (string) file_get_contents( $log ) );
		smoke_fail( "$step failed." );
	}
}
echo smoke_mask( (string) file_get_contents( $log ) );

// ------------------------------------------------------------ served

// A file only this run puts into this document root: the server that
// answers with it serves this site, not one that held the port before.
$ready = "smoke-ready-$run_id.txt";
file_put_contents( "$site/$ready", $run_id );
$smoke_server = proc_open(
	array( PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $site ),
	array( 0 => array( 'file', '/dev/null', 'r' ), 1 => array( 'file', "$root/log/server.log", 'a' ), 2 => array( 'file', "$root/log/server.log", 'a' ) ),
	$pipes
);
if ( ! is_resource( $smoke_server ) ) {
	smoke_harness( 'php -S did not start.' );
}
register_shutdown_function( 'smoke_stop_server' );
$pid    = proc_get_status( $smoke_server )['pid'];
$served = false;
for ( $i = 0; $i < 60 && ! $served && proc_get_status( $smoke_server )['running']; $i++ ) {
	list( $status, $body ) = smoke_http( 'GET', "$url/$ready", array() );
	$served                = 200 === $status && $run_id === $body;
	$served || usleep( 250000 );
}
if ( ! $served || ! proc_get_status( $smoke_server )['running'] ) {
	smoke_harness( "the own php -S (pid $pid) does not serve $site at $url (running: " . var_export( proc_get_status( $smoke_server )['running'], true ) . ', the file of this run served: ' . var_export( $served, true ) . ').' );
}
unlink( "$site/$ready" );
smoke_check( true, "php -S (pid $pid) serves this run's document root at $url" );

$endpoint = "$url/?rest_route=/alphabridge/v1/mcp";
$json     = array( 'Content-Type: application/json', 'Accept: application/json, text/event-stream' );
$bearer   = array_merge( $json, array( 'Authorization: Bearer ' . $state['token'] ) );
$rpc      = static function ( array $headers, $id, $method, ?array $params = null ) use ( $endpoint ) {
	$message = array( 'jsonrpc' => '2.0', 'method' => $method );
	if ( null !== $id ) {
		$message['id'] = $id;
	}
	if ( null !== $params ) {
		$message['params'] = $params;
	}
	list( $status, $body ) = smoke_http( 'POST', $endpoint, $headers, (string) json_encode( $message ) );
	return array( $status, json_decode( $body, true ), $body );
};
$hello = array( 'protocolVersion' => SMOKE_PROTOCOL, 'capabilities' => new stdClass(), 'clientInfo' => array( 'name' => 'smoke-4-10-1', 'version' => '1' ) );

list( $status ) = $rpc( $json, 1, 'initialize', $hello );
smoke_check( 401 === $status, "without the token the endpoint refuses (HTTP $status)" );

list( $status, $init, $raw ) = $rpc( $bearer, 1, 'initialize', $hello );
$info = $init['result']['serverInfo'] ?? null;
$info = is_array( $info ) && ! array_is_list( $info ) && is_string( $info['name'] ?? null ) && '' !== $info['name'] && is_string( $info['version'] ?? null ) ? $info : null;
smoke_check( 200 === $status && SMOKE_PROTOCOL === ( $init['result']['protocolVersion'] ?? '' ) && null !== $info && '4.10.1' === $info['version'], 'initialize (HTTP ' . $status . ', protocol ' . ( $init['result']['protocolVersion'] ?? '-' ) . ', serverInfo ' . ( null === $info ? 'missing or without name and version' : $info['name'] . ' ' . $info['version'] ) . ', 4.10.1 expected)' . ( 200 === $status ? '' : ': ' . substr( $raw, 0, 300 ) ) );

$after = array_merge( $bearer, array( 'MCP-Protocol-Version: ' . SMOKE_PROTOCOL ) );
list( $status ) = $rpc( $after, null, 'notifications/initialized' );
smoke_check( 202 === $status, "notifications/initialized (HTTP $status)" );

list( $status, $list, $raw ) = $rpc( $after, 2, 'tools/list' );
$names = array_column( (array) ( $list['result']['tools'] ?? array() ), 'name' );
smoke_check( 200 === $status && in_array( 'wp_site_info', $names, true ), 'tools/list (HTTP ' . $status . ', ' . count( $names ) . ' tools, wp_site_info among them)' . ( 200 === $status ? '' : ': ' . substr( $raw, 0, 300 ) ) );

list( $status, $call, $raw ) = $rpc( $after, 3, 'tools/call', array( 'name' => 'wp_site_info', 'arguments' => new stdClass() ) );
$texts    = array_values( array_filter( (array) ( $call['result']['content'] ?? array() ), static fn( $part ) => is_array( $part ) && 'text' === ( $part['type'] ?? '' ) ) );
$site_inf = 1 === count( $texts ) ? json_decode( (string) ( $texts[0]['text'] ?? '' ), true ) : null;
$reported = is_array( $site_inf ) && array_key_exists( 'wordpress_version', $site_inf ) ? $site_inf['wordpress_version'] : null;
smoke_check( 200 === $status && false === ( $call['result']['isError'] ?? true ) && $expected === $reported, "tools/call wp_site_info (HTTP $status, isError " . var_export( $call['result']['isError'] ?? null, true ) . ', wordpress_version ' . var_export( $reported, true ) . ", expected '$expected')" . ( 200 === $status ? '' : ': ' . substr( $raw, 0, 300 ) ) );

$cookies = array();
foreach ( (array) $state['cookies'] as $name => $value ) {
	$cookies[] = $name . '=' . rawurlencode( (string) $value );
}
list( $status, $page ) = smoke_http( 'GET', "$url/wp-admin/options-general.php?page=alphabridge-mcp", array( 'Cookie: ' . implode( '; ', $cookies ) ) );
$title = strpos( $page, 'id="ab-mode-title"' );
$end   = strpos( $page, "<!-- smoke-end-$run_id -->" );
smoke_check( 200 === $status && false !== $title && false !== $end && $end > $title && false === stripos( $page, 'critical error' ), "the settings page renders to its end for the administrator (HTTP $status, " . strlen( $page ) . ' bytes, title ' . ( false === $title ? 'missing' : 'found' ) . ', end mark of the admin footer ' . ( false === $end ? 'missing' : 'found' ) . ')' );

// The control entry: one notice of this run, raised in the site, that the
// debug log and the trace file must hold.
list( $status ) = smoke_http( 'GET', "$url/?smoke_control=$run_id", array() );
if ( 204 !== $status ) {
	smoke_harness( "the request for the control entry answered HTTP $status, not 204." );
}
smoke_stop_server();

// ---------------------------------------------------------- the logs

$plugin_dir = realpath( "$site/wp-content/plugins/alphabridge-mcp" );
$mu_file    = realpath( "$mu_dir/smoke-4-10-1.php" );
$control    = "smoke control $run_id";
$records    = array();
foreach ( smoke_lines( $trace ) as $line ) {
	$record = json_decode( $line, true );
	if ( ! is_array( $record ) || ! isset( $record['type'], $record['message'], $record['file'], $record['line'], $record['frames'] ) ) {
		smoke_harness( 'log/trace.jsonl holds a line that is no record: ' . substr( $line, 0, 200 ) );
	}
	$record['kind'] = smoke_kind_of( (int) $record['type'] );
	$records[]      = $record;
}
$entries = array();
foreach ( array( 'debug.log', 'server.log', 'steps.log' ) as $name ) {
	foreach ( smoke_entries( smoke_lines( "$root/log/$name" ) ) as $entry ) {
		$entries[] = array( $name, $entry );
	}
}
if ( 0 === count( array_filter( $entries, static fn( $e ) => 'debug.log' === $e[0] && false !== strpos( $e[1], $control ) ) ) ) {
	smoke_harness( "the control entry «{$control}» is missing from log/debug.log, so the debug log is not shown to work." );
}
if ( 0 === count( array_filter( $records, static fn( $r ) => $control === $r['message'] ) ) ) {
	smoke_harness( "the control entry «{$control}» is missing from log/trace.jsonl, so the call stacks are not shown to be recorded." );
}

$found    = array( 'plugin' => array(), 'unclear' => array(), 'core' => array(), 'other' => array() );
$messages = 0;
$matched  = array();
$classify = static function ( $file, array $frames, $where, $text ) use ( $plugin_dir, $mu_file, $site, &$found ) {
	if ( null === $file ) {
		$found['unclear'][] = "$where: (no place it was raised) $text";
	} elseif ( smoke_in( $file, $plugin_dir ) || array() !== array_filter( $frames, static fn( $f ) => smoke_in( $f, $plugin_dir ) ) ) {
		$found['plugin'][] = "$where: $text";
	} elseif ( $file === $mu_file || ! smoke_in( $file, $site ) ) {
		$found['other'][] = "$where: $text";
	} elseif ( array() === $frames ) {
		$found['unclear'][] = "$where: (raised in the core, no call stack) $text";
	} else {
		$found['core'][] = "$where: $text";
	}
};
foreach ( $entries as list( $name, $entry ) ) {
	if ( ! preg_match( SMOKE_KINDS, $entry, $k ) ) {
		++$messages;
		continue;
	}
	if ( false !== strpos( $entry, $control ) ) {
		continue;
	}
	$first = strtok( $entry, "\n" );
	$file  = null;
	$line  = 0;
	if ( preg_match_all( '#\sin (/\S+?\.php)(?: on line |:)(\d+)#', (string) $first, $all, PREG_SET_ORDER ) ) {
		$file = end( $all )[1];
		$line = (int) end( $all )[2];
	}
	// The call stack: the frames PHP printed (an uncaught error) and those
	// the must-use plugin recorded for the same message.
	$frames = preg_match_all( '#^\#\d+ (/\S+?\.php)\(\d+\)#m', $entry, $stack ) ? $stack[1] : array();
	foreach ( $records as $i => $record ) {
		if ( $record['kind'] === $k[1] && $record['file'] === $file && $record['line'] === $line && false !== strpos( $entry, $record['message'] ) ) {
			$frames      = array_merge( $frames, array( $record['file'] ), $record['frames'] );
			$matched[ $i ] = true;
		}
	}
	$classify( $file, array_values( array_unique( $frames ) ), $name, $entry );
}
// A message the must-use plugin saw that no log holds counts by its own stack.
foreach ( $records as $i => $record ) {
	if ( ! isset( $matched[ $i ] ) && $control !== $record['message'] ) {
		$classify( $record['file'], array_merge( array( $record['file'] ), $record['frames'] ), 'trace.jsonl', 'PHP ' . $record['kind'] . ': ' . $record['message'] . ' in ' . $record['file'] . ' on line ' . $record['line'] );
	}
}
foreach ( array( 'plugin' => 'the plugin', 'unclear' => 'an unclear origin', 'core' => 'the core', 'other' => 'elsewhere' ) as $from => $label ) {
	echo "smoke: PHP messages from $label: " . count( $found[ $from ] ) . "\n";
	foreach ( $found[ $from ] as $entry ) {
		echo '  ' . str_replace( "\n", "\n    ", smoke_mask( substr( $entry, 0, 2000 ) ) ) . "\n";
	}
}
echo "smoke: other lines of the logs (no PHP message): $messages; control entry of the run found in debug.log and trace.jsonl\n";
smoke_check( array() === $found['plugin'], 'no fatal error, warning, notice or deprecation raised in the plugin or with it on the call stack' );
smoke_check( array() === $found['unclear'], 'no PHP message of unclear origin (raised in the core without a call stack)' );

if ( array() !== $smoke_failed ) {
	echo 'smoke: RED, ' . count( $smoke_failed ) . " checks failed\n";
	exit( 1 );
}
echo "smoke: green on WordPress $version\n";
exit( 0 );
