<?php
/**
 * A network of WordPress beside the two integration sites, for the test of
 * the lock for changes on a subsite: in AB_IT_ROOT/e2-netz with a core of
 * its own, under a table prefix of its own, each step in a process of its
 * own (WordPress loads once per process).
 *
 *   php network-site.php <state.json> install
 *       Checks the folders, removes what is left of the network, copies the
 *       core of the state into e2-netz/wp/, links the plugin of the working
 *       tree into it, drops every table of the prefix,
 *       installs WordPress (wp_install()), makes it a network with
 *       subdirectories on http://127.0.0.1 (install_network(),
 *       populate_network()) and adds the subsite /sub/ (wp_insert_site()).
 *   php network-site.php <state.json> activate
 *       Activates the plugin for the network, as its administrator.
 *   php network-site.php <state.json> probe
 *       Loaded as the subsite /sub/: calls the lock for changes (take(),
 *       proof(), keep(), release()) and prints what it sees as JSON.
 *   php network-site.php <state.json> hook
 *       Loaded as the subsite /sub/: release() of the lock for changes, with
 *       a hook at its switch to the main site that calls the lock again;
 *       prints what it sees per case as JSON.
 *   php network-site.php <state.json> drop
 *       Drops the tables of the prefix if the core was copied whole, then
 *       removes e2-netz.
 *
 * It writes no wp-config.php, no file of site A or B and not the state:
 * each WordPress process sets the configuration install-site.php writes for
 * a site, and the constants of the network. Every request through the HTTP
 * API of WordPress gets an error before it is sent (pre_http_request).
 * The one link in e2-netz is the plugin's to the working tree: checked
 * before WordPress loads, removed as a link and never followed.
 *
 * @package AlphaBridge_MCP
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require dirname( __DIR__ ) . '/support/class-it-sites.php';
require dirname( __DIR__ ) . '/support/class-it-process.php';

if ( 3 !== count( $argv ) || ! in_array( $argv[2], array( 'install', 'activate', 'probe', 'hook', 'drop', 'site', 'subsite', 'tables' ), true ) ) {
	fwrite( STDERR, "Usage: php network-site.php <state.json> <install|activate|probe|drop>\n" );
	exit( 2 );
}
putenv( 'AB_IT_STATE=' . $argv[1] );
$ab_it_step   = $argv[2];
$ab_it_state  = AB_MCP_IT_Sites::state();
$ab_it_net    = ab_it_net_dir( $ab_it_state );
$ab_it_prefix = 'itnet_';

if ( 'install' === $ab_it_step ) {
	// The core's way to the plugin, read before anything changes: rsync -a
	// would carry a link there into e2-netz/wp/ and symlink() write through it.
	$ab_it_core = realpath( $ab_it_state['wp_core'] );
	if ( ! is_dir( $ab_it_core . '/wp-content/plugins' ) || is_link( $ab_it_core . '/wp-content' ) || is_link( $ab_it_core . '/wp-content/plugins' ) || file_exists( $ab_it_core . '/wp-content/plugins/alphabridge-mcp' ) || is_link( $ab_it_core . '/wp-content/plugins/alphabridge-mcp' ) ) {
		ab_it_net_fail( "$ab_it_core/wp-content/plugins must be a folder of the core, with no link on its way and no alphabridge-mcp." );
	}
	// The tables of a former copy made whole go first; if that fails,
	// e2-netz stays as it is.
	if ( is_file( $ab_it_net . '/core-copied' ) ) {
		ab_it_net_run( 'tables' );
	}
	AB_MCP_IT_Process::remove_tree( $ab_it_net );
	if ( file_exists( $ab_it_net ) || is_link( $ab_it_net ) || ! mkdir( $ab_it_net . '/wp', 0700, true ) ) {
		ab_it_net_fail( "$ab_it_net could not be made anew." );
	}
	$ab_it_copy = array( 'rsync', '-a', '--exclude=.git', '--exclude=/wp-config.php', realpath( $ab_it_state['wp_core'] ) . '/', $ab_it_net . '/wp/' );
	passthru( implode( ' ', array_map( 'escapeshellarg', $ab_it_copy ) ), $ab_it_code );
	if ( 0 !== $ab_it_code || false === file_put_contents( $ab_it_net . '/core-copied', "\n" ) ) {
		ab_it_net_fail( 'Copying the core failed.' );
	}
	// The copy checked before the link is made in it.
	ab_it_net_guard( $ab_it_net, $ab_it_state['repo'] );
	$ab_it_link = $ab_it_net . '/wp/wp-content/plugins/alphabridge-mcp';
	if ( file_exists( $ab_it_link ) || is_link( $ab_it_link ) || ! symlink( realpath( $ab_it_state['repo'] ), $ab_it_link ) ) {
		ab_it_net_fail( "Could not link the working tree to $ab_it_link." );
	}
	ab_it_net_run( 'site' );
	ab_it_net_run( 'subsite' );
	exit( 0 );
}
if ( 'drop' === $ab_it_step ) {
	// Tables are made only once the core is copied whole (core-copied).
	if ( is_file( $ab_it_net . '/core-copied' ) ) {
		ab_it_net_run( 'tables' );
	}
	AB_MCP_IT_Process::remove_tree( $ab_it_net );
	if ( file_exists( $ab_it_net ) || is_link( $ab_it_net ) ) {
		ab_it_net_fail( "$ab_it_net could not be removed." );
	}
	echo "network: drop done, $ab_it_net is absent\n";
	exit( 0 );
}

// A WordPress process of a step: the folders checked first, then the
// configuration install-site.php writes for a site (:127–:147), here set in
// the process, with the network's constants where it runs as a network.
ab_it_net_guard( $ab_it_net, $ab_it_state['repo'] );
$ab_it_db = $ab_it_state['db'];
foreach ( array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT' ) as $ab_it_salt ) {
	define( $ab_it_salt, bin2hex( random_bytes( 32 ) ) );
}
foreach ( array(
	'DB_NAME'                    => $ab_it_db['name'],
	'DB_USER'                    => $ab_it_db['user'],
	'DB_PASSWORD'                => $ab_it_db['password'],
	'DB_HOST'                    => $ab_it_db['host'],
	'DB_CHARSET'                 => 'utf8mb4',
	'DB_COLLATE'                 => '',
	'WP_HOME'                    => 'http://127.0.0.1',
	'WP_SITEURL'                 => 'http://127.0.0.1',
	'WP_DEBUG'                   => true,
	'WP_DEBUG_LOG'               => $ab_it_net . '/debug.log',
	'WP_DEBUG_DISPLAY'           => false,
	'DISABLE_WP_CRON'            => true,
	'AUTOMATIC_UPDATER_DISABLED' => true,
	'WP_HTTP_BLOCK_EXTERNAL'     => true,
	'WP_USE_THEMES'              => false,
	'ABSPATH'                    => $ab_it_net . '/wp/',
) + ( in_array( $ab_it_step, array( 'subsite', 'activate', 'probe', 'hook' ), true ) ? array(
	'MULTISITE'            => true,
	'SUBDOMAIN_INSTALL'    => false,
	'DOMAIN_CURRENT_SITE'  => '127.0.0.1',
	'PATH_CURRENT_SITE'    => '/',
	'SITE_ID_CURRENT_SITE' => 1,
	'BLOG_ID_CURRENT_SITE' => 1,
) : array( 'WP_INSTALLING' => true ) ) as $ab_it_name => $ab_it_value ) {
	define( $ab_it_name, $ab_it_value );
}
$table_prefix = $ab_it_prefix; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
$GLOBALS['wp_filter']['pre_wp_mail'][10]['ab_it_no_mail']                         = array( 'function' => static function () { return true; }, 'accepted_args' => 1 );
$GLOBALS['wp_filter']['wp_is_application_passwords_available'][10]['ab_it_app_passwords'] = array( 'function' => '__return_true', 'accepted_args' => 1 );
// Not even a request to 127.0.0.1 leaves, which WP_HTTP_BLOCK_EXTERNAL lets pass.
$GLOBALS['wp_filter']['pre_http_request'][10]['ab_it_no_http'] = array(
	'function'      => static function ( $pre, $args, $url ) {
		fwrite( STDERR, "network: request to $url not sent\n" );
		return new WP_Error( 'ab_it_no_http', 'The integration network sends no request.' );
	},
	'accepted_args' => 3,
);
$_SERVER = array_merge(
	$_SERVER,
	array(
		'HTTP_HOST'       => '127.0.0.1',
		'SERVER_NAME'     => '127.0.0.1',
		'SERVER_PORT'     => '80',
		'REQUEST_URI'     => in_array( $ab_it_step, array( 'probe', 'hook' ), true ) ? '/sub/' : '/',
		'REQUEST_METHOD'  => 'GET',
		'SERVER_PROTOCOL' => 'HTTP/1.1',
		'REMOTE_ADDR'     => '127.0.0.1',
		'PHP_SELF'        => '/index.php',
		'SCRIPT_NAME'     => '/index.php',
	)
);
require ABSPATH . 'wp-settings.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';

if ( 'subsite' === $ab_it_step ) {
	$ab_it_admin = get_user_by( 'login', 'admin' );
	$ab_it_site  = false === $ab_it_admin ? null : wp_insert_site(
		array(
			'domain'  => '127.0.0.1',
			'path'    => '/sub/',
			'title'   => 'Integration subsite',
			'user_id' => $ab_it_admin->ID,
		)
	);
	if ( ! is_int( $ab_it_site ) || null === get_site( $ab_it_site ) ) {
		ab_it_net_fail( 'The subsite was not made: ' . ( is_wp_error( $ab_it_site ) ? $ab_it_site->get_error_message() : 'no administrator' ) );
	}
	echo "network: subsite done, site $ab_it_site at http://127.0.0.1/sub/\n";
	exit( 0 );
}
if ( 'activate' === $ab_it_step ) {
	// The administrator of the network, from its own tables (itnet_users).
	$ab_it_admin = get_user_by( 'login', 'admin' );
	wp_set_current_user( false === $ab_it_admin ? 0 : $ab_it_admin->ID );
	$ab_it_on = false === $ab_it_admin ? new WP_Error( 'ab_it_admin', 'no administrator' ) : activate_plugin( AB_MCP_IT_Sites::PLUGIN, '', true );
	if ( is_wp_error( $ab_it_on ) || ! is_plugin_active_for_network( AB_MCP_IT_Sites::PLUGIN ) || ! defined( 'AB_MCP_DIR' ) || realpath( AB_MCP_DIR ) !== realpath( $ab_it_state['repo'] ) ) {
		ab_it_net_fail( 'The network does not run the plugin of the working tree: ' . ( is_wp_error( $ab_it_on ) ? $ab_it_on->get_error_message() : 'not active for it' ) );
	}
	echo 'network: activate done, AlphaBridge MCP ' . AB_MCP_VERSION . ' active for the network from ' . realpath( AB_MCP_DIR ) . "\n";
	exit( 0 );
}
if ( 'probe' === $ab_it_step ) {
	// What a process sees that WordPress loaded as the subsite. Then the lock
	// for changes, called from there in this order; right after each call the
	// site that runs and whether a switch is open, before anything else, and
	// the row of the lock in the options tables of the main site and of the
	// subsite, read by their names (the probe itself switches nowhere).
	$ab_it_seen = array(
		'multisite' => is_multisite(),
		'main_site' => is_main_site(),
		'network'   => is_plugin_active_for_network( AB_MCP_IT_Sites::PLUGIN ),
		'dir'       => defined( 'AB_MCP_DIR' ) ? realpath( AB_MCP_DIR ) : null,
		'site'      => get_current_blog_id(),
		'main'      => $wpdb->get_blog_prefix( get_main_site_id() ) . 'options',
		'sub'       => $wpdb->options,
	);
	// No row is 0 rows; an empty value is a row, an error none of the two.
	$ab_it_row = static function ( $table ) use ( $wpdb ) {
		$rows = $wpdb->query( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $table, AB_MCP_Change_Lock::OPTION ) ); // phpcs:ignore WordPress.DB
		if ( false === $rows ) {
			ab_it_net_fail( "Could not read the row of the lock in $table: " . $wpdb->last_error );
		}
		return 0 === $rows ? null : $wpdb->last_result[0]->option_value;
	};
	foreach ( array( 'take', 'proof', 'keep', 'release' ) as $ab_it_call ) {
		$ab_it_got  = call_user_func( array( 'AB_MCP_Change_Lock', $ab_it_call ) );
		$ab_it_blog = get_current_blog_id();
		$ab_it_open = ms_is_switched();
		$ab_it_seen[ $ab_it_call ] = array(
			'blog'     => $ab_it_blog,
			'switched' => $ab_it_open,
			'result'   => is_wp_error( $ab_it_got ) ? $ab_it_got->get_error_message() : $ab_it_got,
			'holds'    => 'proof' === $ab_it_call && is_string( $ab_it_got ) ? $wpdb->get_var( 'SELECT 1 FROM DUAL WHERE ' . $ab_it_got ) : null, // phpcs:ignore WordPress.DB
			'main'     => $ab_it_row( $ab_it_seen['main'] ),
			'sub'      => $ab_it_row( $ab_it_seen['sub'] ),
		);
	}
	echo 'network: probe done ' . wp_json_encode( $ab_it_seen ) . "\n";
	exit( 0 );
}
if ( 'hook' === $ab_it_step ) {
	// Loaded as the subsite. Per case: take(), then release(), which switches to the main site; at that switch, once, a hook
	// calls the lock again: release_all(), or take(), or take() and a release() whose DELETE and the reading after it are
	// spoilt, so that its pair stays the rest. Noted: what the outer release gives, the commands naming the lock it sends once
	// the hook ended, its warnings of PHP, the state of the lock (by reflection) and its row on the main site, both again after release_all().
	$ab_it_lock = new ReflectionClass( 'AB_MCP_Change_Lock' );
	$ab_it_prop = static fn( string $name ) => $ab_it_lock->getProperty( $name )->getValue();
	$ab_it_row  = static fn() => $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->get_blog_prefix( get_main_site_id() ) . 'options', AB_MCP_Change_Lock::OPTION ) ); // phpcs:ignore WordPress.DB
	$ab_it_seen = array();
	foreach ( array( 'release_all', 'take', 'take and release' ) as $ab_it_case ) {
		$ab_it_sent = null;
		$ab_it_p2   = null;
		$ab_it_warn = array();
		$ab_it_hook = static function ( $ab_it_new ) use ( $ab_it_case, $ab_it_prop, &$ab_it_hook, &$ab_it_sent, &$ab_it_p2 ) {
			if ( get_main_site_id() !== (int) $ab_it_new ) {
				return;
			}
			remove_action( 'switch_blog', $ab_it_hook );
			if ( 'release_all' === $ab_it_case ) {
				AB_MCP_Change_Lock::release_all();
			} else {
				AB_MCP_Change_Lock::take();
			}
			$ab_it_p2 = $ab_it_prop( 'own' );
			if ( 'take and release' === $ab_it_case ) {
				$ab_it_left  = 2;
				$ab_it_spoil = static function ( $sql ) use ( &$ab_it_left ) {
					return str_contains( (string) $sql, AB_MCP_Change_Lock::OPTION ) && $ab_it_left-- > 0 ? 'SPOILT ' . $sql : $sql;
				};
				add_filter( 'query', $ab_it_spoil );
				AB_MCP_Change_Lock::release();
				remove_filter( 'query', $ab_it_spoil );
			}
			$ab_it_sent = array();
		};
		$ab_it_log  = static function ( $sql ) use ( &$ab_it_sent ) {
			if ( is_array( $ab_it_sent ) && str_contains( (string) $sql, AB_MCP_Change_Lock::OPTION ) ) {
				$ab_it_sent[] = (string) $sql;
			}
			return $sql;
		};
		AB_MCP_Change_Lock::take();
		add_action( 'switch_blog', $ab_it_hook );
		add_filter( 'query', $ab_it_log );
		set_error_handler( static function ( $ab_it_no, $ab_it_text ) use ( &$ab_it_warn ) { $ab_it_warn[] = $ab_it_text; return true; }, E_WARNING );
		$ab_it_got = AB_MCP_Change_Lock::release();
		restore_error_handler();
		remove_filter( 'query', $ab_it_log );
		$ab_it_seen[ $ab_it_case ] = array(
			'result'   => $ab_it_got,
			'sent'     => $ab_it_sent,
			'warnings' => $ab_it_warn,
			'depth'    => $ab_it_prop( 'depth' ),
			'own'      => $ab_it_prop( 'own' ),
			'rest'     => $ab_it_prop( 'rest' ),
			'p2'       => $ab_it_p2,
			'row'      => $ab_it_row(),
		);
		AB_MCP_Change_Lock::release_all();
		$ab_it_seen[ $ab_it_case ]['after'] = array( $ab_it_row(), $ab_it_prop( 'rest' ) );
	}
	echo 'network: hook done ' . wp_json_encode( $ab_it_seen ) . "\n";
	exit( 0 );
}
global $wpdb;
$ab_it_like = $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $ab_it_prefix ) . '%' );
// query() tells an error (false) from no table (0); get_col() does not.
if ( false === $wpdb->query( $ab_it_like ) ) {
	ab_it_net_fail( 'Could not list the tables: ' . $wpdb->last_error );
}
foreach ( $wpdb->get_col() as $ab_it_table ) {
	if ( false === $wpdb->query( $wpdb->prepare( 'DROP TABLE %i', $ab_it_table ) ) ) {
		ab_it_net_fail( "Could not drop $ab_it_table: " . $wpdb->last_error );
	}
}
if ( 0 !== $wpdb->query( $ab_it_like ) ) {
	ab_it_net_fail( "Tables of $ab_it_prefix are left, or could not be counted." );
}
if ( 'tables' === $ab_it_step ) {
	echo "network: tables done\n";
	exit( 0 );
}
// wp_install() caches what it reads; nothing of a former install may stay.
wp_cache_flush();
$ab_it_result = wp_install( 'Integration network', 'admin', 'admin@network.test', true, '', wp_generate_password( 32, false ) );
if ( empty( $ab_it_result['user_id'] ) ) {
	ab_it_net_fail( 'wp_install() did not create the administrator of the network.' );
}
// The $wpdb of a single site names no table of a network; these two need them.
foreach ( $wpdb->tables( 'ms_global' ) as $ab_it_table => $ab_it_name ) {
	$wpdb->$ab_it_table = $ab_it_name;
}
install_network();
$ab_it_made = populate_network( 1, '127.0.0.1', 'admin@network.test', 'Integration network', '/', false );
if ( true !== $ab_it_made ) {
	ab_it_net_fail( 'populate_network() failed: ' . ( is_wp_error( $ab_it_made ) ? $ab_it_made->get_error_message() : 'no result' ) );
}
echo 'network: site done, WordPress ' . get_bloginfo( 'version' ) . " under $ab_it_prefix as a network on http://127.0.0.1/\n";
exit( 0 );

/**
 * The folder of the network, R/e2-netz, once R (AB_IT_ROOT, the same
 * directory as the root of the state) and the folder are checked; else the
 * step ends with status 1 before anything is made, copied or removed.
 *
 * @param array $state The state.
 * @return string
 */
function ab_it_net_dir( array $state ) {
	$env  = (string) getenv( 'AB_IT_ROOT' );
	$root = '' === $env || empty( $state['root'] ) ? false : realpath( $env );
	$repo = realpath( $state['repo'] );
	$core = empty( $state['wp_core'] ) ? false : realpath( $state['wp_core'] );
	if ( false === $root || '/' === $root || ! is_dir( $root ) || realpath( $state['root'] ) !== $root || false === $repo || realpath( dirname( __DIR__, 3 ) ) !== $repo || false === $core || ! is_dir( $core ) || ab_it_net_holds( $repo, $root ) || ab_it_net_holds( $core, $root ) ) {
		ab_it_net_fail( 'AB_IT_ROOT and the root of the state must be one directory, not /, outside the working tree of this script and the core.' );
	}
	// Nor in the folder of site A or B: no network is made or removed there.
	foreach ( array( $state['sites']['a']['docroot'], $state['sites']['b']['docroot'] ) as $docroot ) {
		if ( ab_it_net_holds( $docroot, $root ) ) {
			ab_it_net_fail( "AB_IT_ROOT must lie outside $docroot." );
		}
	}
	$net = $root . '/e2-netz';
	foreach ( array( $repo, (string) getenv( 'HOME' ), $core, $state['sites']['a']['docroot'], $state['sites']['b']['docroot'] ) as $kept ) {
		if ( is_link( $net ) || ( '' !== $kept && ab_it_net_holds( $net, $kept ) ) ) {
			ab_it_net_fail( "$net is a link or holds $kept." );
		}
	}
	return $net;
}

/**
 * Before WordPress loads: the folder of the network holds no link but the
 * plugin's to the working tree, so ABSPATH (e2-netz/wp/), wp-content, the
 * uploads, the protected store beside the WordPress folder
 * (e2-netz/ab-mcp-store/) and the debug log stay in it.
 *
 * @param string $net  The folder of the network.
 * @param string $repo The working tree of the state.
 */
function ab_it_net_guard( $net, $repo ) {
	if ( ! is_dir( $net ) || is_link( $net ) ) {
		ab_it_net_fail( "$net is no directory." );
	}
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $net, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST ) as $file ) {
		if ( $file->isLink() && ( $net . '/wp/wp-content/plugins/alphabridge-mcp' !== $file->getPathname() || realpath( $file->getPathname() ) !== realpath( $repo ) ) ) {
			ab_it_net_fail( $file->getPathname() . ' is a link.' );
		}
	}
	foreach ( array( '/wp', '/wp/wp-content', '/wp/wp-content/uploads', '/ab-mcp-store', '/debug.log' ) as $part ) {
		$path = $net . $part;
		while ( ! file_exists( $path ) ) {
			$path = dirname( $path );
		}
		if ( ! ab_it_net_holds( $net, $path ) ) {
			ab_it_net_fail( "$net$part lies outside $net." );
		}
	}
}

/**
 * Run a step in a process of its own, as AB_MCP_IT_Sites::install() runs
 * those of a site; its output goes on. It counts only with status 0 and its
 * last line (wp_die() ends a process with status 0 too).
 *
 * @param string $step Step.
 */
function ab_it_net_run( $step ) {
	global $argv;
	$process = proc_open( array( PHP_BINARY, __FILE__, $argv[1], $step ), array( 1 => array( 'pipe', 'w' ), 2 => array( 'redirect', 1 ) ), $pipes );
	if ( ! is_resource( $process ) ) {
		ab_it_net_fail( "Could not start the step $step." );
	}
	$output = stream_get_contents( $pipes[1] );
	fclose( $pipes[1] );
	echo $output;
	if ( 0 !== proc_close( $process ) || ! preg_match( '/^network: ' . $step . ' done\b[^\n]*\n\z/m', $output ) ) {
		ab_it_net_fail( "The step $step failed." );
	}
}

/**
 * Whether $dir is $path or one of its parents, by identity (device and
 * inode), as ab_it_holds() in setup.php.
 *
 * @param string $dir  Directory that might hold $path.
 * @param string $path Path to look for.
 * @return bool
 */
function ab_it_net_holds( $dir, $path ) {
	$target = @stat( $dir );
	$at     = realpath( $path );
	if ( false === $target || false === $at ) {
		return false;
	}
	while ( true ) {
		$here = @stat( $at );
		if ( false !== $here && $here['dev'] === $target['dev'] && $here['ino'] === $target['ino'] ) {
			return true;
		}
		if ( '/' === $at ) {
			return false;
		}
		$at = dirname( $at );
	}
}

/**
 * Stop with a message and status 1.
 *
 * @param string $message What went wrong.
 */
function ab_it_net_fail( $message ) {
	fwrite( STDERR, "network: $message\n" );
	exit( 1 );
}
