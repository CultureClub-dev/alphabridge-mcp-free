<?php
/**
 * How a web server hands on an address below a folder that has a WordPress of
 * its own, for the cases of a staging copy (OwnCopyAddressesTest). The router
 * of the sites (bin/router.php) asks here while the file $ways names exists;
 * that file says which server this is:
 *
 *  - nginx: no .htaccess is read. A file is served, a folder gives its
 *    index.php, and every other address goes to the index.php of the document
 *    root, as in the instructions of WordPress for nginx
 *    (try_files $uri $uri/ /index.php?$args);
 *  - htaccess: the same, but the rules WordPress writes into the .htaccess of a
 *    folder hold for what lies below it, the nearest folder first.
 *
 * Each request that runs PHP is noted in the file <$ways>.log: copy or live,
 * by the WordPress it reaches, its method and its address.
 *
 * @var string $root The document root, of bin/router.php.
 * @var string $ways The file that says which server this is.
 *
 * @package AlphaBridge_MCP
 */

// PHP reads no path out of an address that could have a port in it.
$path = rawurldecode( explode( '?', $_SERVER['REQUEST_URI'], 2 )[0] );
$note = static function ( $script ) use ( $ways ) {
	file_put_contents( $ways . '.log', ( 1 === preg_match( '#^(?:/blog)?/staging/#', $script ) ? 'copy ' : 'live ' ) . $_SERVER['REQUEST_METHOD'] . ' ' . $_SERVER['REQUEST_URI'] . "\n", FILE_APPEND | LOCK_EX );
};

if ( false !== strpos( $path, '..' ) ) {
	http_response_code( 400 );
	return true;
}
if ( is_dir( $root . $path ) && is_file( $root . rtrim( $path, '/' ) . '/index.php' ) ) {
	if ( '/' !== substr( $path, -1 ) ) {
		header( 'Location: ' . $path . '/' . ( '' === ( $_SERVER['QUERY_STRING'] ?? '' ) ? '' : '?' . $_SERVER['QUERY_STRING'] ), true, 301 );
		return true;
	}
	$script = $path . 'index.php';
} elseif ( is_file( $root . $path ) ) {
	if ( '.php' !== substr( $path, -4 ) ) {
		return false;
	}
	$script = $path;
} else {
	$script = '/index.php';
	for ( $dir = rtrim( $path, '/' ); 'htaccess' === trim( (string) file_get_contents( $ways ) ) && '' !== $dir; $dir = substr( $dir, 0, (int) strrpos( $dir, '/' ) ) ) {
		if ( is_file( "$root$dir/.htaccess" ) && 1 === preg_match( '#^RewriteRule \. (\S+/index\.php) \[L\]$#m', (string) file_get_contents( "$root$dir/.htaccess" ), $rule ) ) {
			$script = $rule[1];
			break;
		}
	}
}
$note( $script );
$_SERVER['SCRIPT_NAME']     = $script;
$_SERVER['PHP_SELF']        = $script;
$_SERVER['SCRIPT_FILENAME'] = $root . $script;
unset( $_SERVER['PATH_INFO'] );
chdir( dirname( $root . $script ) );
require $root . $script;
return true;
