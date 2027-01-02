<?php
/**
 * Where the protected store of one WordPress may lie, in a PHP process of its
 * own, for ProtectedStoreTest: its folder is ABSPATH, and a staging copy this
 * site makes of itself is known by a constant (AB_MCP_OWN_COPY).
 *
 * Argument: JSON with abspath, home, own (whether it is such a copy), id, and
 * do: what happens first, each of make (the folder of its store there, with
 * its manifest), uninstall. Prints the place beside WordPress the store
 * would have; warnings go to stderr, where the test expects none.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

$ab_case = json_decode( (string) $argv[1], true );
define( 'ABSPATH', $ab_case['abspath'] . '/' );
define( 'DB_NAME', 'ab_unit' );
if ( $ab_case['own'] ) {
	define( 'AB_MCP_OWN_COPY', str_repeat( 'c', 32 ) );
}
function wp_upload_dir() {
	return array( 'error' => 'none' );
}
require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../sync-stubs.php';
require_once __DIR__ . '/../../includes/class-protected-store.php';
ab_test_reset();
$GLOBALS['ab_test_home'] = $ab_case['home'];
$GLOBALS['wpdb']         = new AbTestSyncWpdb();

$ab_call = static function ( string $name, ...$args ) {
	return ( new ReflectionMethod( AB_MCP_Protected_Store::class, $name ) )->invoke( null, ...$args );
};
foreach ( $ab_case['do'] as $ab_do ) {
	( new ReflectionProperty( AB_MCP_Protected_Store::class, 'id' ) )->setValue( null, $ab_case['id'] );
	if ( 'make' === $ab_do ) {
		$ab_call( 'ensure', $ab_call( 'candidates', $ab_case['id'] )['outside'], $ab_case['id'] );
	} else {
		AB_MCP_Protected_Store::uninstall();
	}
}
echo json_encode( $ab_call( 'candidates', $ab_case['id'] )['outside'] );
