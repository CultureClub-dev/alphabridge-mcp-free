<?php
/**
 * One step of the smoke test of 4.10.1 inside WordPress, in a process of its
 * own (WordPress loads once per process). Called by run.php.
 *
 *   php site.php <root> install    wp_install() of the site in <root>/site
 *   php site.php <root> activate   activate_plugin() of the packaged 4.10.1,
 *                                  then a connection token of the plugin for
 *                                  the administrator and the cookies of a
 *                                  login, written to <root>/state.json
 *
 * <root>/state.json (mode 0600) holds the port, the id of the run, the user
 * id of the administrator, the bearer token and the values of the two login
 * cookies; the password wp_install() gets is stored nowhere. This file prints
 * none of them; run.php masks the token and the cookie values in all it prints.
 *
 * @package AlphaBridge_MCP
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}
if ( 3 !== count( $argv ) || ! in_array( $argv[2], array( 'install', 'activate' ), true ) ) {
	fwrite( STDERR, "Usage: php site.php <root> <install|activate>\n" );
	exit( 2 );
}

$smoke_root  = rtrim( $argv[1], '/' );
$smoke_step  = $argv[2];
$smoke_state = json_decode( (string) file_get_contents( $smoke_root . '/state.json' ), true );
if ( ! is_array( $smoke_state ) ) {
	fwrite( STDERR, "No state in $smoke_root/state.json.\n" );
	exit( 1 );
}

$_SERVER = array_merge(
	$_SERVER,
	array(
		'HTTP_HOST'       => '127.0.0.1:' . $smoke_state['port'],
		'SERVER_NAME'     => '127.0.0.1',
		'SERVER_PORT'     => (string) $smoke_state['port'],
		'REQUEST_URI'     => '/',
		'REQUEST_METHOD'  => 'GET',
		'SERVER_PROTOCOL' => 'HTTP/1.1',
	)
);
if ( 'install' === $smoke_step ) {
	define( 'WP_INSTALLING', true );
}
define( 'WP_USE_THEMES', false );
require $smoke_root . '/site/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';

if ( 'install' === $smoke_step ) {
	// A fresh install only: no table of the prefix may exist before it.
	global $wpdb;
	$smoke_left = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ) );
	if ( '' !== $wpdb->last_error || array() !== $smoke_left ) {
		fwrite( STDERR, 'Tables of the prefix ' . $wpdb->prefix . ' exist before wp_install(): ' . ( '' !== $wpdb->last_error ? $wpdb->last_error : implode( ', ', $smoke_left ) ) . "\n" );
		exit( 1 );
	}
	$smoke_result = wp_install( 'Smoke test of 4.10.1', 'smokeadmin', 'smokeadmin@example.test', false, '', wp_generate_password( 32, false ) );
	if ( empty( $smoke_result['user_id'] ) ) {
		fwrite( STDERR, "wp_install() made no administrator.\n" );
		exit( 1 );
	}
	$smoke_state['user_id'] = (int) $smoke_result['user_id'];
	file_put_contents( $smoke_root . '/state.json', json_encode( $smoke_state, JSON_PRETTY_PRINT ) );
	echo 'site: WordPress ' . get_bloginfo( 'version' ) . ' installed under ' . $GLOBALS['wpdb']->prefix . ', db_version ' . get_option( 'db_version' ) . ', theme ' . get_option( 'stylesheet' ) . "\n";
	exit( 0 );
}

// activate
$smoke_user = (int) $smoke_state['user_id'];
wp_set_current_user( $smoke_user );
$smoke_result = activate_plugin( 'alphabridge-mcp/alphabridge-mcp.php' );
if ( is_wp_error( $smoke_result ) ) {
	fwrite( STDERR, 'The plugin did not activate: ' . $smoke_result->get_error_message() . "\n" );
	exit( 1 );
}
$smoke_dir = realpath( $smoke_root . '/site/wp-content/plugins/alphabridge-mcp' );
if ( ! is_plugin_active( 'alphabridge-mcp/alphabridge-mcp.php' ) || ! defined( 'AB_MCP_VERSION' ) || '4.10.1' !== AB_MCP_VERSION || realpath( AB_MCP_DIR ) !== $smoke_dir ) {
	fwrite( STDERR, 'The site does not run the packaged 4.10.1 from ' . $smoke_dir . ".\n" );
	exit( 1 );
}

// The connection of 4.10.1: a bearer token of its own (AB_MCP_Auth).
$smoke_state['token'] = AB_MCP_Settings::add_token( $smoke_user, 'Smoke test', 'full' );

// A login of the administrator for the settings page, as wp_set_auth_cookie()
// makes it on http: one session, its auth and logged_in cookies.
$smoke_expire  = time() + HOUR_IN_SECONDS;
$smoke_auth    = wp_generate_auth_cookie( $smoke_user, $smoke_expire, 'auth' );
$smoke_session = explode( '|', $smoke_auth )[2] ?? '';
if ( '' === $smoke_session ) {
	fwrite( STDERR, "No session for the login.\n" );
	exit( 1 );
}
$smoke_state['cookies'] = array(
	AUTH_COOKIE      => $smoke_auth,
	LOGGED_IN_COOKIE => wp_generate_auth_cookie( $smoke_user, $smoke_expire, 'logged_in', $smoke_session ),
);
file_put_contents( $smoke_root . '/state.json', json_encode( $smoke_state, JSON_PRETTY_PRINT ) );
echo 'site: AlphaBridge MCP ' . AB_MCP_VERSION . ' active from ' . realpath( AB_MCP_DIR ) . "\n";
exit( 0 );
