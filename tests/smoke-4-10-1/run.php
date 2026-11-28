<?php
/**
 * Smoke test of the released 4.10.1 on one WordPress core, in CI and on a Mac.
 *
 *   php tests/smoke-4-10-1/run.php
 *
 * Reads (environment):
 *   SMOKE_WP_CORE      A WordPress core (CI: the checkout of the pinned commit).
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
 * core. WordPress is installed (wp_install()), the plugin activated
 * (activate_plugin()) and the site served by `php -S`. Over HTTP the MCP
 * endpoint of 4.10.1 answers initialize, tools/list and tools/call of
 * wp_site_info with a connection token of the plugin, and the settings page
 * renders for the administrator. Red when one of these fails, or when the
 * debug log holds a fatal error, warning, notice or deprecation from the
 * folder of the plugin or naming it; those of the core are listed apart and
 * not counted.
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

/**
 * Stop the run with a message.
 *
 * @param string $message Why.
 */
function smoke_fail( $message ) {
	fwrite( STDERR, "smoke: $message\n" );
	exit( 1 );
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
 * The entries of a PHP log: a line that starts with [time] opens one, the
 * lines after it (a stack trace) belong to it.
 *
 * @param string $file Log.
 * @return string[]
 */
function smoke_entries( $file ) {
	$entries = array();
	foreach ( is_file( $file ) ? (array) file( $file, FILE_IGNORE_NEW_LINES ) : array() as $line ) {
		if ( preg_match( '/^\[[^\]]+\] /', $line ) || array() === $entries ) {
			$entries[] = $line;
		} else {
			$entries[ count( $entries ) - 1 ] .= "\n" . $line;
		}
	}
	return $entries;
}

// ------------------------------------------------------------ the setting

$repo  = realpath( dirname( __DIR__, 2 ) );
$core  = rtrim( smoke_env( 'SMOKE_WP_CORE', '' ), '/' );
$root  = rtrim( smoke_env( 'SMOKE_ROOT', '' ), '/' );
$port  = (int) smoke_env( 'SMOKE_PORT', '8797' );
$db    = array(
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
$version = preg_match( "/\\\$wp_version = '([^']+)'/", (string) file_get_contents( $core . '/wp-includes/version.php' ), $m ) ? $m[1] : '';
echo "smoke: WordPress $version from $core, PHP " . PHP_VERSION . "\n";
foreach ( array( 'log', 'site' ) as $dir ) {
	mkdir( "$root/$dir", 0700 );
}
$log  = "$root/log/steps.log";
$site = "$root/site";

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

$host       = $db['host'];
$db_port    = 0;
$socket     = null;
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
$like = str_replace( '_', '\\_', $db['prefix'] ) . '%';
foreach ( (array) mysqli_fetch_all( mysqli_query( $link, "SHOW TABLES LIKE '" . mysqli_real_escape_string( $link, $like ) . "'" ) ) as $row ) {
	mysqli_query( $link, 'DROP TABLE `' . $row[0] . '`' );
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
foreach ( array( 'WP_HOME' => $url, 'WP_SITEURL' => $url, 'WP_DEBUG' => true, 'WP_DEBUG_LOG' => "$root/log/debug.log", 'WP_DEBUG_DISPLAY' => false, 'DISABLE_WP_CRON' => true, 'AUTOMATIC_UPDATER_DISABLED' => true, 'WP_HTTP_BLOCK_EXTERNAL' => true ) as $name => $value ) {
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
	smoke_check( 0 === $code, "$step (php site.php, exit $code)" );
	if ( 0 !== $code ) {
		echo (string) file_get_contents( $log );
		smoke_fail( "$step failed." );
	}
}
echo (string) file_get_contents( $log );
$state = json_decode( (string) file_get_contents( "$root/state.json" ), true );

// ------------------------------------------------------------ served

$server = proc_open(
	array( PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $site ),
	array( 0 => array( 'file', '/dev/null', 'r' ), 1 => array( 'file', "$root/log/server.log", 'a' ), 2 => array( 'file', "$root/log/server.log", 'a' ) ),
	$pipes
);
if ( ! is_resource( $server ) ) {
	smoke_fail( 'php -S did not start.' );
}
$ready = false;
for ( $i = 0; $i < 60 && ! $ready; $i++ ) {
	$ready = 200 === smoke_http( 'GET', "$url/readme.html", array() )[0];
	$ready || usleep( 250000 );
}

try {
	smoke_check( $ready, "php -S serves the site at $url (pid " . proc_get_status( $server )['pid'] . ')' );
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

	list( $status ) = $rpc( $json, 1, 'initialize', array( 'protocolVersion' => SMOKE_PROTOCOL, 'capabilities' => new stdClass(), 'clientInfo' => array( 'name' => 'smoke-4-10-1', 'version' => '1' ) ) );
	smoke_check( 401 === $status, "without the token the endpoint refuses (HTTP $status)" );

	list( $status, $init, $raw ) = $rpc( $bearer, 1, 'initialize', array( 'protocolVersion' => SMOKE_PROTOCOL, 'capabilities' => new stdClass(), 'clientInfo' => array( 'name' => 'smoke-4-10-1', 'version' => '1' ) ) );
	$server_info = $init['result']['serverInfo'] ?? array();
	smoke_check( 200 === $status && SMOKE_PROTOCOL === ( $init['result']['protocolVersion'] ?? '' ) && is_array( $server_info ), 'initialize (HTTP ' . $status . ', protocol ' . ( $init['result']['protocolVersion'] ?? '-' ) . ', server ' . ( $server_info['name'] ?? '-' ) . ' ' . ( $server_info['version'] ?? '-' ) . ')' . ( 200 === $status ? '' : ': ' . substr( $raw, 0, 300 ) ) );

	$after = array_merge( $bearer, array( 'MCP-Protocol-Version: ' . SMOKE_PROTOCOL ) );
	list( $status ) = $rpc( $after, null, 'notifications/initialized' );
	smoke_check( 202 === $status, "notifications/initialized (HTTP $status)" );

	list( $status, $list, $raw ) = $rpc( $after, 2, 'tools/list' );
	$names = array_column( (array) ( $list['result']['tools'] ?? array() ), 'name' );
	smoke_check( 200 === $status && in_array( 'wp_site_info', $names, true ), 'tools/list (HTTP ' . $status . ', ' . count( $names ) . ' tools, wp_site_info among them)' . ( 200 === $status ? '' : ': ' . substr( $raw, 0, 300 ) ) );

	list( $status, $call, $raw ) = $rpc( $after, 3, 'tools/call', array( 'name' => 'wp_site_info', 'arguments' => new stdClass() ) );
	$text = implode( "\n", array_column( (array) ( $call['result']['content'] ?? array() ), 'text' ) );
	smoke_check( 200 === $status && false === ( $call['result']['isError'] ?? true ) && false !== strpos( $text, '"wordpress_version"' ) && false !== strpos( $text, json_encode( $version ) ), "tools/call wp_site_info (HTTP $status, isError " . var_export( $call['result']['isError'] ?? null, true ) . ", names WordPress $version)" . ( 200 === $status ? '' : ': ' . substr( $raw, 0, 300 ) ) );

	$cookies = array();
	foreach ( (array) $state['cookies'] as $name => $value ) {
		$cookies[] = $name . '=' . rawurlencode( (string) $value );
	}
	list( $status, $page ) = smoke_http( 'GET', "$url/wp-admin/options-general.php?page=alphabridge-mcp", array( 'Cookie: ' . implode( '; ', $cookies ) ) );
	smoke_check( 200 === $status && false !== strpos( $page, 'id="ab-mode-title"' ) && false === stripos( $page, 'critical error' ), "the settings page renders for the administrator (HTTP $status, " . strlen( $page ) . ' bytes)' );
} finally {
	$pid = proc_get_status( $server )['pid'];
	proc_terminate( $server );
	proc_close( $server );
	echo "smoke: php -S (pid $pid) stopped\n";
}

// ---------------------------------------------------------- the logs

$plugin_dir = realpath( "$site/wp-content/plugins/alphabridge-mcp" );
$kinds      = '/PHP (Fatal error|Parse error|Recoverable fatal error|Warning|Notice|Deprecated|Strict Standards)/';
$found      = array( 'plugin' => array(), 'core' => array(), 'other' => array() );
$messages   = 0;
foreach ( array( "$root/log/debug.log", "$root/log/server.log" ) as $file ) {
	foreach ( smoke_entries( $file ) as $entry ) {
		if ( ! preg_match( $kinds, $entry ) ) {
			++$messages;
			continue;
		}
		// The folder of the plugin, or a message of the core that names the
		// plugin (_doing_it_wrong() and the like), once the paths of this
		// run are out of the text.
		$named = str_replace( array( $repo, $root, $site, $core ), '', $entry );
		if ( false !== strpos( $entry, $plugin_dir . '/' ) || preg_match( '/alphabridge|ab_mcp/i', $named ) ) {
			$found['plugin'][] = basename( $file ) . ': ' . $entry;
		} elseif ( false !== strpos( $entry, $site . '/' ) ) {
			$found['core'][] = basename( $file ) . ': ' . $entry;
		} else {
			$found['other'][] = basename( $file ) . ': ' . $entry;
		}
	}
}
foreach ( $found as $from => $entries ) {
	echo "smoke: log entries from the $from: " . count( $entries ) . "\n";
	foreach ( $entries as $entry ) {
		echo '  ' . str_replace( "\n", "\n    ", substr( $entry, 0, 2000 ) ) . "\n";
	}
}
echo "smoke: other lines of the logs (no PHP error): $messages\n";
smoke_check( array() === $found['plugin'], 'no fatal error, warning, notice or deprecation from the plugin in the logs' );

if ( array() !== $smoke_failed ) {
	echo 'smoke: RED, ' . count( $smoke_failed ) . " checks failed\n";
	exit( 1 );
}
echo "smoke: green on WordPress $version\n";
exit( 0 );
