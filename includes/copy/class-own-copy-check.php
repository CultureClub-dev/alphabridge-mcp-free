<?php
/**
 * The first step of a staging copy this site makes of itself
 * (AB_MCP_Own_Copy, step check): whether there can be one, before anything
 * is made. It only reads, and it asks this site over HTTP; where it is in
 * doubt, there is no copy, and it never says yes where a later step would
 * stop: what AB_MCP_Sync_Copy asks of a site it prepares and of a copy that
 * reports is asked here the same way. The first reason found stops the order
 * with its code, the cheap questions first:
 *
 *  - multisite: a network;
 *  - is_copy: this site is a staging copy itself;
 *  - same_db: its address is not the one its database has
 *    (AB_MCP_Sync_Copy::own());
 *  - two_addresses: its rows home and siteurl name two, and a copy has one
 *    (address());
 *  - no_https: its address is not https; a local one is no exception;
 *  - content_outside: wp-content, the plugins, the themes, the must-use
 *    plugins or the uploads lie outside the folder of WordPress, by a link
 *    too, or at another place in it than the one they are asked for at;
 *  - not_writable: the folder of WordPress takes no new folder;
 *  - unread: the tables do not read, or the folder of WordPress does not, or
 *    what the copy would not run without (at names it: folder): the content,
 *    the plugins, the themes, the must-use plugins, the uploads, wp-admin,
 *    wp-includes and the files that load WordPress, in percent signs;
 *  - engine: a table of this site is neither InnoDB nor MyISAM nor Aria, or
 *    the one of the pairs of both sites (AB_MCP_Sync_Pairs) is not InnoDB:
 *    without transactions no pair is made there (at names it: table);
 *  - shared_users: the accounts are in the tables of another installation, or
 *    in another database;
 *  - disk: less free space than the files and the tables take and a reserve
 *    (at says need and free);
 *  - self: this site does not reach its own front page the way its copy will
 *    (AB_MCP_Outbound: only under a name whose every address is public);
 *  - processes: this site reaches it, but not while another answer of this
 *    site waits for it, twice (AB_MCP_Own_Copy_Asks);
 *  - name_taken: this site answers to the address of the copy, and to those
 *    of the next names, with something else than 404;
 *  - unread and no_place of AB_MCP_Own_Copy_Place for the next name.
 *
 * The files are counted over as many pieces as it takes (walk()), by the same
 * answer the step files goes by (entry()). Done, at holds the figures: name,
 * url, bytes and files, closed (folders and files that do not read), guarded
 * (folders this site keeps people out of, left out), installations (folders of
 * another WordPress, left out), tables (bytes) and free (null where the server
 * does not say). An order that stopped begins with the first question again.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/class-protected-store.php';
require_once dirname( __DIR__ ) . '/sync/class-sync-copy.php';
require_once dirname( __DIR__ ) . '/sync/class-sync-env.php';
require_once __DIR__ . '/class-own-copy-access.php';
require_once __DIR__ . '/class-own-copy-asks.php';
require_once __DIR__ . '/class-own-copy-dir.php';
require_once __DIR__ . '/class-own-copy-place.php';
require_once __DIR__ . '/class-own-copy-values.php';

/**
 * What the check asks of the disk; a test gives another one.
 */
class AB_MCP_Own_Copy_Disk {

	/**
	 * The names in a folder, always in the same order.
	 *
	 * @param string $dir Folder.
	 * @return string[]|null Null where it does not read.
	 */
	public function names( $dir ) {
		$names = @scandir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a folder that does not read: null.
		return is_array( $names ) ? array_values( array_diff( array_map( 'strval', $names ), array( '.', '..' ) ) ) : null;
	}

	/**
	 * What lstat() says of a path: a link is not followed.
	 *
	 * @param string $path Path.
	 * @return array|null Null where it is gone.
	 */
	public function stat( $path ) {
		$stat = @lstat( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- gone since the folder was read: null.
		return is_array( $stat ) ? $stat : null;
	}

	/**
	 * Whether PHP may read a file, or read and enter a folder.
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	public function readable( $path ) {
		return is_readable( $path ) && ( '\\' === DIRECTORY_SEPARATOR || ! is_dir( $path ) || is_executable( $path ) );
	}

	/**
	 * Where a link leads in the end.
	 *
	 * @param string $path Path.
	 * @return string|null Null where it leads nowhere, or PHP may not know.
	 */
	public function real( $path ) {
		$real = @realpath( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a place the server does not let PHP look at: null.
		return false === $real ? null : $real;
	}

	/**
	 * The text of a small file.
	 *
	 * @param string $path  Path.
	 * @param int    $bytes Its size, as stat() says.
	 * @return string|null Null where less or more than that comes.
	 */
	public function text( $path, $bytes ) {
		$text = @file_get_contents( $path, false, null, 0, $bytes + 1 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file of this server that may not read: null.
		return is_string( $text ) && strlen( $text ) === $bytes ? $text : null;
	}

	/**
	 * The free bytes of the disk of a folder.
	 *
	 * @param string $dir Folder.
	 * @return int|null Null where the server does not say.
	 */
	public function free( $dir ) {
		$free = function_exists( 'disk_free_space' ) ? @disk_free_space( $dir ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- not allowed or not known: null.
		return is_int( $free ) || is_float( $free ) ? (int) $free : null;
	}
}

/**
 * Class AB_MCP_Own_Copy_Check
 */
final class AB_MCP_Own_Copy_Check {

	/** The kinds of table a copy takes, in lower case. */
	const ENGINES = array( 'innodb', 'myisam', 'aria' );

	/** The reserve of free space: this part of what the copy takes, and at least RESERVE_MIN bytes. */
	const RESERVE     = 0.2;
	const RESERVE_MIN = 524288000;

	/** Names asked for at most. */
	const NAMES = 5;

	/** Seconds one request to this site may take. */
	const TIMEOUT = 10;

	/** Entries of a folder counted before the clock is asked, so each piece gets on. */
	const TICK = 64;

	/** Folders right in wp-content that are caches or backups; those in the uploads: AB_MCP_Sync_Env. */
	const CONTENT_LEFT = '#^(?:cache|upgrade|ai1wm-backups|updraft|backups[^/]*|wpvividbackups)\z#i';

	/** What stays away right in the folder of WordPress: what tells this server how to serve this site, and its backups. */
	const ROOT_LEFT = '#^(?:\.htaccess|web\.config|\.user\.ini|php\.ini|wordfence-waf\.php|.*\.(?:wpress|jpa))\z#is';

	/** What stays away in every folder but a plugin, a theme and the must-use plugins: passwords, the data of a database and a history; beside them each wp-config.php (left_out()). */
	const SECRETS = '#^(?:\.env.*|\.git|\.svn|\.hg|.*\.sql(?:\.gz|\.zip)?)\z#is';

	/** A file of these kinds only speaks of a wp-config.php, whatever its name; every other one with that in its name may be what is left of one. */
	const SPEAKS = '#\.(?:jpe?g|png|gif|webp|avif|svg|pdf|docx?|html?|mp4|webm)\z#';

	/** Logs, right in the folder of WordPress and right in wp-content. */
	const LOGS = '#(?:\.log|^error_log|^php_errorlog)\z#i';

	/** The folders WordPress itself is made of. */
	const CORE = array( 'wp-admin', 'wp-includes' );

	/** The files of WordPress right in its folder, and those of them each page loads. */
	const CORE_FILES = '#^(?:index|xmlrpc|wp-(?:activate|blog-header|comments-post|cron|links-opml|load|login|mail|settings|signup|trackback))\.php\z#';
	const LOADS      = array( 'index.php', 'wp-blog-header.php', 'wp-load.php', 'wp-settings.php' );

	/** What protects a folder; where it does not read, the folder would be open in the copy. */
	const GUARDS = array( '.htaccess', 'web.config' );

	/** @var AB_MCP_Own_Copy_Disk|null Set by tests only. */
	public static $disk = null;

	/**
	 * The worker (AB_MCP_Own_Copy).
	 *
	 * @param array $order Order.
	 * @param float $until When the time of the request is used up.
	 * @return array{done:bool,at:array,code:string,name?:string}
	 */
	public static function run( array $order, $until ) {
		$at = $order['at'];
		if ( ! isset( $at['walk'] ) ) {
			return self::first();
		}
		if ( array() !== $at['walk']['stack'] ) {
			$at['walk'] = self::walk( $at['walk'], $until );
			return self::goes_on( $at );
		}
		if ( ! array_key_exists( 'free', $at ) ) {
			return self::room( $at );
		}
		return isset( $at['asked'] ) ? self::name( $order['name'], $at ) : self::at_once( $at );
	}

	/**
	 * @param array $at Where it stands.
	 * @return array{done:bool,at:array,code:string}
	 */
	private static function goes_on( array $at ) {
		return array(
			'done' => false,
			'at'   => $at,
			'code' => '',
		);
	}

	/**
	 * @param string $code Why there is no copy.
	 * @param array  $at   What is said with it.
	 * @return array{done:bool,at:array,code:string}
	 */
	private static function stop( $code, array $at = array() ) {
		return array(
			'done' => false,
			'at'   => $at,
			'code' => $code,
		);
	}

	/* ------------------------------------------- the questions, in order */

	/**
	 * What needs no count: up to the tables.
	 *
	 * @return array{done:bool,at:array,code:string}
	 */
	private static function first() {
		if ( is_multisite() ) {
			return self::stop( 'multisite' );
		}
		if ( self::is_copy() ) {
			return self::stop( 'is_copy' );
		}
		$own = AB_MCP_Sync_Copy::own();
		if ( '' === $own ) {
			return self::stop( 'same_db' );
		}
		$address = self::address();
		if ( null === $address ) {
			return self::stop( 'unread' );
		}
		// The copy gets its address from the siteurl WordPress uses, which wp-config.php can name too.
		if ( '' === $address || AB_MCP_Own_Copy_Values::address( (string) get_option( 'siteurl' ) ) !== $address ) {
			return self::stop( 'two_addresses' );
		}
		// The copy is prepared for the address of the site and lies below that of WordPress.
		if ( 0 !== strpos( $own, 'https://' ) || 0 !== stripos( (string) get_option( 'siteurl' ), 'https://' ) ) {
			return self::stop( 'no_https' );
		}
		if ( self::content_outside() ) {
			return self::stop( 'content_outside' );
		}
		if ( ! is_writable( ABSPATH ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- asked only.
			return self::stop( 'not_writable' );
		}
		$shut = self::shut();
		if ( null !== $shut ) {
			return self::stop( 'unread', array( 'folder' => rawurlencode( $shut ) ) );
		}
		$all = self::all_tables();
		if ( null === $all ) {
			return self::stop( 'unread' );
		}
		$bytes = 0;
		foreach ( self::own_tables( $all ) as $table ) {
			$pairs = 0 === strcasecmp( $table['name'], AB_MCP_Sync_Schema::table( 'pairs' ) );
			if ( ! in_array( strtolower( $table['engine'] ), $pairs ? array( 'innodb' ) : self::ENGINES, true ) ) {
				return self::stop( 'engine', array( 'table' => $table['name'] ) );
			}
			$bytes += $table['bytes'];
		}
		if ( self::shared_users( $all ) ) {
			return self::stop( 'shared_users' );
		}
		return self::goes_on(
			array(
				'tables' => $bytes,
				'walk'   => array(
					'stack'         => array( array( '', 0 ) ),
					'bytes'         => 0,
					'files'         => 0,
					'closed'        => 0,
					'guarded'       => 0,
					'installations' => 0,
				),
			)
		);
	}

	/**
	 * Whether this site is a staging copy: a person confirmed it as one, or
	 * it carries the mark of a copy «Make a staging copy» prepared elsewhere.
	 *
	 * @return bool
	 */
	public static function is_copy() {
		return AB_MCP_Staging::ROLE_STAGING === AB_MCP_Staging::role() || '' !== AB_MCP_Sync_Copy::copy_line();
	}

	/**
	 * The one address the rows home and siteurl name, past every cache and
	 * filter; the scheme and a slash at the end make no other one.
	 *
	 * @return string|null As AB_MCP_Own_Copy_Values::address() gives it; ''
	 *                     where they name two or none, null where they do not
	 *                     read.
	 */
	public static function address() {
		$rows = array_map( array( 'AB_MCP_Sync_Order', 'row_read' ), array( 'home', 'siteurl' ) );
		if ( in_array( false, $rows, true ) ) {
			return null;
		}
		$rows = array_unique( array_map( array( 'AB_MCP_Own_Copy_Values', 'address' ), array_map( 'strval', $rows ) ) );
		return 1 === count( $rows ) ? $rows[0] : '';
	}

	/**
	 * Whether one of the folders of the content lies outside that of
	 * WordPress, links followed. One that is not there yet lies where the
	 * nearest folder above it does.
	 *
	 * @return bool
	 */
	private static function content_outside() {
		$root = realpath( ABSPATH );
		$here = wp_normalize_path( ABSPATH );
		foreach ( array( WP_CONTENT_DIR, WP_PLUGIN_DIR, self::themes(), WPMU_PLUGIN_DIR, self::uploads() ) as $dir ) {
			$real = realpath( $dir );
			while ( false === $real && dirname( $dir ) !== $dir ) {
				$dir  = dirname( $dir );
				$real = realpath( $dir );
			}
			if ( false === $root || false === $real || 0 !== strpos( $real . DIRECTORY_SEPARATOR, $root . DIRECTORY_SEPARATOR ) ) {
				return true;
			}
			// A link to another place in it: that place comes, the link does not, and the copy looks for it here.
			$dir = wp_normalize_path( $dir ) . '/';
			if ( 0 === strpos( $dir, $here ) && 0 !== strcasecmp( trim( substr( $dir, strlen( $here ) ), '/' ), self::below( $root, $real ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * What the copy would not run without and does not read: a folder, or a
	 * file that loads WordPress. A folder that is not there yet is as open as
	 * the nearest one above it.
	 *
	 * @return string|null Its path below the folder of WordPress; null for none.
	 */
	private static function shut() {
		$disk   = self::disk();
		$places = self::places();
		foreach ( array( WP_CONTENT_DIR, WP_PLUGIN_DIR, self::themes(), WPMU_PLUGIN_DIR, self::uploads(), ABSPATH . 'wp-admin', ABSPATH . 'wp-includes' ) as $dir ) {
			while ( null === $disk->stat( $dir ) && dirname( $dir ) !== $dir ) {
				$dir = dirname( $dir );
			}
			if ( ! $disk->readable( $dir ) ) {
				return 0 === strpos( $dir, ABSPATH ) ? substr( $dir, strlen( ABSPATH ) ) : basename( $dir );
			}
		}
		foreach ( array_merge( self::CORE, self::LOADS ) as $name ) {
			// Also a link that leads to a place no copy takes.
			if ( null !== $disk->stat( $places['root'] . '/' . $name ) && ! in_array( self::entry( $name, $places )[0], array( 'folder', 'file' ), true ) ) {
				return $name;
			}
		}
		return null;
	}

	/**
	 * Whether the accounts of this site are in the tables of another
	 * installation or not in this database at all (CUSTOM_USER_TABLE,
	 * CUSTOM_USER_META_TABLE).
	 *
	 * @param array[] $all all_tables().
	 * @return bool
	 */
	private static function shared_users( array $all ) {
		global $wpdb;
		$names  = array_column( $all, 'name' );
		$others = self::other_installations( $names, $wpdb->prefix );
		foreach ( array( $wpdb->users, $wpdb->usermeta ) as $table ) {
			if ( ! in_array( strtolower( $table ), array_map( 'strtolower', $names ), true ) || '' !== self::installation_of( $table, $others, $wpdb->prefix ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * After the count: whether the copy has room, and whether this site
	 * reaches itself.
	 *
	 * @param array $at Where it stands.
	 * @return array{done:bool,at:array,code:string}
	 */
	private static function room( array $at ) {
		// No file at all: the folder of WordPress did not read.
		if ( 0 === $at['walk']['files'] ) {
			return self::stop( 'unread' );
		}
		$takes = $at['walk']['bytes'] + $at['tables'];
		$need  = $takes + self::reserve( $takes );
		$free  = self::disk()->free( ABSPATH );
		if ( null !== $free && $free < $need ) {
			return self::stop(
				'disk',
				array(
					'need' => $need,
					'free' => $free,
				)
			);
		}
		$status = self::ask( home_url( '/' ) );
		if ( null === $status || $status < 200 || $status >= 400 ) {
			return self::stop( 'self' );
		}
		$at['free'] = $free;
		return self::goes_on( $at );
	}

	/**
	 * Whether this site answers as many requests at a time as the copy takes;
	 * each of the two tries is a piece, as it may wait.
	 *
	 * @param array $at Where it stands.
	 * @return array{done:bool,at:array,code:string}
	 */
	private static function at_once( array $at ) {
		if ( AB_MCP_Own_Copy_Asks::at_once() ) {
			$at['asked'] = 0;
			return self::goes_on( $at );
		}
		if ( isset( $at['once'] ) ) {
			return self::stop( 'processes' );
		}
		$at['once'] = true;
		return self::goes_on( $at );
	}

	/**
	 * The bytes that stay free beside a copy.
	 *
	 * @param int $takes The bytes it takes.
	 * @return int
	 */
	private static function reserve( $takes ) {
		return max( self::RESERVE_MIN, (int) ceil( $takes * self::RESERVE ) );
	}

	/**
	 * Whether less is free by now than that reserve, where the server says.
	 *
	 * @param array $figures What this check counted (bytes, tables).
	 * @return bool
	 */
	public static function low( array $figures ) {
		$free = self::disk()->free( ABSPATH );
		return null !== $free && $free < self::reserve( (int) ( $figures['bytes'] ?? 0 ) + (int) ( $figures['tables'] ?? 0 ) );
	}

	/**
	 * Whether nobody answers to the address of the copy: also no plugin that
	 * serves a page no post or folder stands for. One name a piece, so each
	 * request to this site has time.
	 *
	 * @param string $name The name of the order.
	 * @param array  $at   Where it stands.
	 * @return array{done:bool,at:array,code:string,name?:string}
	 */
	private static function name( $name, array $at ) {
		$free = AB_MCP_Own_Copy_Place::free_name( $name );
		if ( null === $free ) {
			return self::stop( AB_MCP_Own_Copy_Place::UNREAD );
		}
		$url    = AB_MCP_Own_Copy_Place::url( $name );
		$status = $free ? self::ask( $url . '/' ) : 0;
		if ( null === $status ) {
			return self::stop( 'self' );
		}
		if ( 404 === $status ) {
			return array(
				'done' => true,
				'at'   => array(
					'name'          => $name,
					'url'           => $url,
					'bytes'         => $at['walk']['bytes'],
					'files'         => $at['walk']['files'],
					'closed'        => $at['walk']['closed'],
					'guarded'       => $at['walk']['guarded'],
					'installations' => $at['walk']['installations'],
					'tables'        => $at['tables'],
					'free'          => $at['free'],
				),
				'code' => '',
			);
		}
		++$at['asked'];
		if ( $at['asked'] >= self::NAMES ) {
			return self::stop( 'name_taken' );
		}
		$next = AB_MCP_Own_Copy_Place::name( $name );
		if ( AB_MCP_Own_Copy_Place::UNREAD === $next || AB_MCP_Own_Copy_Place::NO_PLACE === $next ) {
			return self::stop( $next );
		}
		return array( 'name' => $next ) + self::goes_on( $at );
	}

	/**
	 * What this site answers to one of its own addresses, no redirect
	 * followed: as the copy will ask it when it reports
	 * (AB_MCP_Sync_Copy::claim()), and as this site will ask the copy.
	 *
	 * @param string $url Address.
	 * @return int|null The status, null for no answer.
	 */
	private static function ask( $url ) {
		$said = AB_MCP_Outbound::get(
			$url,
			array(
				'timeout'             => self::TIMEOUT,
				'redirection'         => 0,
				'headers'             => array( 'Cache-Control' => 'no-cache' ),
				'limit_response_size' => 1024,
			)
		);
		return is_wp_error( $said ) ? null : (int) wp_remote_retrieve_response_code( $said );
	}

	/* --------------------------------------------------------- the tables */

	/**
	 * Every table of the database, past every cache.
	 *
	 * @return array<int,array{name:string,engine:string,bytes:int}>|null Null
	 *         where the database does not answer; no table at all is no answer
	 *         either. A view has no engine ('').
	 */
	public static function all_tables() {
		global $wpdb;
		$quiet = $wpdb->suppress_errors( true );
		$rows  = $wpdb->query( 'SELECT TABLE_NAME AS name, ENGINE AS engine, DATA_LENGTH + INDEX_LENGTH AS bytes FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- what is there now.
		$wpdb->suppress_errors( $quiet );
		if ( ! $rows ) {
			return null;
		}
		$all = array();
		foreach ( $wpdb->last_result as $row ) {
			$all[] = array(
				'name'   => (string) $row->name,
				'engine' => (string) $row->engine,
				'bytes'  => (int) $row->bytes,
			);
		}
		return $all;
	}

	/**
	 * The tables of this site: those of its prefix that are not another
	 * installation's, and its users and usermeta, whatever they are called.
	 *
	 * @param array[] $all all_tables().
	 * @return array[] Those of them.
	 */
	public static function own_tables( array $all ) {
		global $wpdb;
		$others = self::other_installations( array_column( $all, 'name' ), $wpdb->prefix );
		$users  = array( strtolower( $wpdb->users ), strtolower( $wpdb->usermeta ) );
		return array_filter(
			$all,
			static function ( $table ) use ( $wpdb, $others, $users ) {
				return in_array( strtolower( $table['name'] ), $users, true )
					|| ( 0 === strncasecmp( $table['name'], $wpdb->prefix, strlen( $wpdb->prefix ) ) && '' === self::installation_of( $table['name'], $others, $wpdb->prefix ) );
			}
		);
	}

	/**
	 * The prefixes of the other WordPress installations in this database: one
	 * is known by three tables that start alike, "…options", "…posts" and
	 * "…term_taxonomy"; a plugin may have the first two (a forum with
	 * "wp_sfoptions" and "wp_sfposts"). Without regard to case, as a server
	 * may store names either way. As AB_MCP_Pro_SQL_Guard of the Pro add-on
	 * knows them.
	 *
	 * @param string[] $tables The names of all tables of the database.
	 * @param string   $own    The prefix of this installation.
	 * @return string[] In lower case, without this installation's own.
	 */
	public static function other_installations( array $tables, $own ) {
		$tables = array_map( 'strtolower', $tables );
		$own    = strtolower( $own );
		$out    = array();
		foreach ( $tables as $table ) {
			$prefix = 'options' === substr( $table, -7 ) ? substr( $table, 0, -7 ) : '';
			if ( '' !== $prefix && $prefix !== $own && in_array( $prefix . 'posts', $tables, true ) && in_array( $prefix . 'term_taxonomy', $tables, true ) ) {
				$out[] = $prefix;
			}
		}
		return $out;
	}

	/**
	 * Which of the other installations a table belongs to. The longest prefix
	 * decides: beside "wp_shop_", "wp_shop_orders" is not "wp_"'s.
	 *
	 * @param string   $table  The name of a table.
	 * @param string[] $others other_installations().
	 * @param string   $own    The prefix of this installation.
	 * @return string That prefix; '' for a table of this installation or of none.
	 */
	public static function installation_of( $table, array $others, $own ) {
		$table = strtolower( $table );
		$own   = strtolower( $own );
		$found = '';
		foreach ( array_merge( array( $own ), $others ) as $prefix ) {
			if ( strlen( $prefix ) > strlen( $found ) && 0 === strpos( $table, $prefix ) ) {
				$found = $prefix;
			}
		}
		return $found === $own ? '' : $found;
	}

	/* ---------------------------------------------------------- the files */

	/**
	 * Count on, folder by folder, until the time is used up: bytes and files
	 * below the folder of WordPress, as far as a copy takes them (entry()).
	 *
	 * stack holds the folders on the way to where it stands, each with the
	 * place in it that comes next, so it is as long as the folders are deep.
	 * A folder is written in percent signs: its name need not be UTF-8, and
	 * JSON holds nothing else.
	 *
	 * @param array{stack:array,bytes:int,files:int,closed:int,guarded:int,installations:int} $walk  Where it stands.
	 * @param float                                                                           $until When the time is used up.
	 * @return array{stack:array,bytes:int,files:int,closed:int,guarded:int,installations:int}
	 */
	private static function walk( array $walk, $until ) {
		$disk   = self::disk();
		$places = self::places();
		$lists  = array();
		$seen   = 0;
		while ( array() !== $walk['stack'] ) {
			$top                  = count( $walk['stack'] ) - 1;
			list( $code, $next )  = $walk['stack'][ $top ];
			$dir                  = rawurldecode( $code );
			$lists[ $top ]        = $lists[ $top ] ?? $disk->names( rtrim( $places['root'] . '/' . $dir, '/' ) );
			$walk['closed']      += null === $lists[ $top ] ? 1 : 0;
			$names                = (array) $lists[ $top ];
			for ( $count = count( $names ); $next < $count; $next++ ) {
				$walk['stack'][ $top ][1] = $next;
				if ( ++$seen > self::TICK && microtime( true ) >= $until ) {
					return $walk;
				}
				$path                 = ltrim( $dir . '/' . $names[ $next ], '/' );
				list( $kind, $bytes ) = self::entry( $path, $places );
				if ( 'folder' === $kind ) {
					$walk['stack'][ $top ][1] = $next + 1;
					$walk['stack'][]          = array( rawurlencode( $path ), 0 );
					continue 2;
				}
				if ( in_array( $kind, array( 'closed', 'guarded', 'installations' ), true ) ) {
					++$walk[ $kind ];
				} elseif ( 'file' === $kind ) {
					$walk['bytes'] += $bytes;
					++$walk['files'];
				}
			}
			unset( $lists[ $top ] );
			array_pop( $walk['stack'] );
		}
		return $walk;
	}

	/**
	 * The folder of WordPress and, below it, those a copy asks for by name.
	 *
	 * @return array{root:string,content:string,uploads:string,plugins:string,themes:string,mu:string}
	 */
	public static function places() {
		$root = (string) realpath( ABSPATH );
		return array( 'root' => $root ) + array_map(
			static function ( $dir ) use ( $root ) {
				return self::below( $root, $dir );
			},
			array(
				'content' => WP_CONTENT_DIR,
				'uploads' => self::uploads(),
				'plugins' => WP_PLUGIN_DIR,
				'themes'  => self::themes(),
				'mu'      => WPMU_PLUGIN_DIR,
			)
		);
	}

	/**
	 * What a copy does with what lies at a path: the one answer, for the count
	 * here and for the files that go (AB_MCP_Own_Copy_Files).
	 *
	 * @param string $path   Path below the folder of WordPress.
	 * @param array  $places places().
	 * @param string $copy   The name of the folder of the copy; '' while there is none.
	 * @return array{0:string,1:int,2?:string} file and folder go along; links,
	 *         installations (another WordPress as a whole), guarded (a folder
	 *         this site keeps people out of) and closed (it does not read, or
	 *         what protects the folder does not) stay away and are counted; ''
	 *         stays away, or is gone. Then the bytes of a file, and of both
	 *         that go along the place they are read from: that of a link which
	 *         comes as what it leads to (behind()) is where it leads.
	 */
	public static function entry( $path, array $places, $copy = '' ) {
		$disk = self::disk();
		$at   = $places['root'] . '/' . $path;
		$stat = $disk->stat( $at );
		$kind = self::kind( $stat );
		if ( $copy === $path || ! in_array( $kind, array( 0040000, 0100000, 0120000 ), true ) ) {
			return array( '', 0 );
		}
		$to = 0120000 === $kind ? self::behind( $path, $places ) : null;
		if ( null !== $to ) {
			$at   = $to;
			$stat = $disk->stat( $to );
			$kind = self::kind( $stat );
		}
		$folder = 0040000 === $kind;
		if ( $folder && self::other_installation( $at ) ) {
			return array( 'installations', 0 );
		}
		// A link has the name of either.
		if ( self::left_out( $path, $folder, $places ) || ( 0120000 === $kind && self::left_out( $path, true, $places ) ) ) {
			return array( '', 0 );
		}
		if ( 0120000 === $kind ) {
			return array( 'links', 0 );
		}
		if ( ! $disk->readable( $at ) ) {
			return array( 'closed', 0 );
		}
		if ( ! $folder ) {
			return array( 'file', $stat['size'], $at );
		}
		// Another copy this site made of itself, or began to.
		if ( false === strpos( $path, '/' ) && null !== $disk->stat( $at . '/' . AB_MCP_Own_Copy_Dir::BADGE ) && AB_MCP_Own_Copy_Dir::marked( $at ) ) {
			return array( '', 0 );
		}
		$why = self::protected_by_itself( $path, $at, $places );
		return '' === $why ? array( 'folder', 0, $at ) : array( $why, 0 );
	}

	/**
	 * @param array|null $stat What stat() of the disk says.
	 * @return int What it is; 0 where it is gone.
	 */
	private static function kind( ?array $stat ) {
		return null === $stat ? 0 : $stat['mode'] & 0170000;
	}

	/**
	 * Whether a folder is one the copy would not run without, or leads to one:
	 * the content, the plugins, the themes, the must-use plugins, the uploads
	 * and those WordPress is made of.
	 *
	 * @param string $path   Path below the folder of WordPress.
	 * @param array  $places places().
	 * @return bool
	 */
	public static function main( $path, array $places ) {
		foreach ( array_merge( array_diff_key( $places, array( 'root' => '' ) ), self::CORE ) as $main ) {
			if ( 0 === strpos( $main . '/', $path . '/' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a folder stays away for what its own .htaccess or web.config
	 * says. The server may heed neither in the copy, so a folder that has a
	 * rule of its own does not go (AB_MCP_Own_Copy_Access::restricts()): in the
	 * uploads, and wherever files are that are not WordPress's. In the rest of
	 * the content lies what the plugins keep there: a folder goes with its
	 * rule, and stays away where that does not read. The main folders, and what
	 * leads to them, never do: a copy would not run without them.
	 *
	 * @param string $path   Path below the folder of WordPress.
	 * @param string $at     The place it is read from.
	 * @param array  $places places().
	 * @return string guarded or closed; '' where it goes.
	 */
	private static function protected_by_itself( $path, $at, array $places ) {
		$disk  = self::disk();
		$below = static function ( array $folders ) use ( $path, $places ) {
			foreach ( $folders as $folder ) {
				if ( 0 === strpos( $path, ( $places[ $folder ] ?? $folder ) . '/' ) ) {
					return true;
				}
			}
			return false;
		};
		if ( self::main( $path, $places ) ) {
			return '';
		}
		$asked = ! $below( array_merge( array( 'plugins', 'themes', 'mu' ), self::CORE ) ) && ( $below( array( 'uploads' ) ) || ! $below( array( 'content' ) ) );
		foreach ( self::GUARDS as $guard ) {
			$stat = $disk->stat( $at . '/' . $guard );
			if ( null === $stat ) {
				continue;
			}
			$reads = 0120000 !== self::kind( $stat ) && $disk->readable( $at . '/' . $guard );
			if ( ! $asked ) {
				if ( ! $reads ) {
					return 'closed';
				}
				continue;
			}
			$text = $reads && 0100000 === self::kind( $stat ) && $stat['size'] <= AB_MCP_Own_Copy_Access::LONGEST ? $disk->text( $at . '/' . $guard, $stat['size'] ) : null;
			if ( null === $text || AB_MCP_Own_Copy_Access::restricts( $guard, $text ) ) {
				return 'guarded';
			}
		}
		return '';
	}

	/**
	 * Where a link leads that comes as what it leads to: some hosts keep
	 * plugins, themes and WordPress itself in one place for all their sites.
	 * Only one right in the folder of the plugins, the themes or the must-use
	 * plugins, and wp-admin, wp-includes and the files of WordPress beside
	 * them, so no link in it is followed, and it has an end; what protects
	 * such a folder is no plugin. Never to what is part of the folder of WordPress, which
	 * comes by itself, or holds it: then the copy would go into itself.
	 *
	 * @param string $path   Path below the folder of WordPress.
	 * @param array  $places places().
	 * @return string|null Null for every other link, and where no file and no
	 *                     folder is that reads.
	 */
	private static function behind( $path, array $places ) {
		$disk  = self::disk();
		$above = (string) substr( $path, 0, (int) strrpos( $path, '/' ) );
		if ( in_array( strtolower( basename( $path ) ), self::GUARDS, true ) ) {
			return null;
		}
		if ( ! in_array( $path, self::CORE, true ) && 1 !== preg_match( self::CORE_FILES, $path ) && ( '' === $above || ! in_array( $above, array( $places['plugins'], $places['themes'], $places['mu'] ), true ) ) ) {
			return null;
		}
		$to = $disk->real( $places['root'] . '/' . $path );
		if ( null === $to || ! in_array( self::kind( $disk->stat( $to ) ), array( 0040000, 0100000 ), true ) || ! $disk->readable( $to ) ) {
			return null;
		}
		return self::holds( $to, $places['root'] ) || self::holds( $places['root'], $to ) ? null : $to;
	}

	/**
	 * Whether a folder is another one or lies above it: by their paths, and by
	 * what the disk says they are, as one folder can have two paths.
	 *
	 * @param string $above Path, no link in it.
	 * @param string $path  Another one.
	 * @return bool
	 */
	private static function holds( $above, $path ) {
		$disk = self::disk();
		$it   = $disk->stat( $above );
		for ( $last = ''; $last !== $path; $path = dirname( $path ) ) {
			$stat = $disk->stat( $path );
			if ( $above === $path || ( null !== $it && null !== $stat && 0 !== ( $it['ino'] ?? 0 ) && $it['ino'] === ( $stat['ino'] ?? 0 ) && ( $it['dev'] ?? 0 ) === ( $stat['dev'] ?? 0 ) ) ) {
				return true;
			}
			$last = $path;
		}
		return false;
	}

	/**
	 * Whether a folder is that of another WordPress installation, as a shop
	 * beside the site has one: it has a core of its own. The copy does not
	 * need it, and its wp-config.php would lead to its own live database. Never
	 * the folder of this WordPress.
	 *
	 * @param string $dir Folder, its whole path.
	 * @return bool
	 */
	public static function other_installation( $dir ) {
		$disk = self::disk();
		$dir  = rtrim( $dir, '/' );
		return null !== $disk->stat( $dir . '/wp-load.php' ) && null !== $disk->stat( $dir . '/wp-includes/version.php' ) && realpath( $dir ) !== realpath( ABSPATH );
	}

	/**
	 * Whether a copy leaves a file or folder out by its name, in any spelling:
	 * a cache, a backup, a log, what people sent this site (the lists of the
	 * takeover for the uploads), the folders of this plugin, each
	 * wp-config.php and what is left of one (the password of the database is
	 * in it) and the other SECRETS, the setup of WordPress, which loads past
	 * the wp-config.php, and what belongs to this site or its server alone:
	 * the drop-ins and ROOT_LEFT. Nothing in a plugin, a theme or the must-use
	 * plugins: the takeover compares those as a whole. What lies beside the
	 * plugins or the themes is in none of them.
	 *
	 * @param string $path   Path below the folder of WordPress.
	 * @param bool   $folder Whether it is a folder.
	 * @param array  $places places().
	 * @return bool
	 */
	public static function left_out( $path, $folder, array $places ) {
		if ( 0 === strpos( $path, $places['mu'] . '/' ) ) {
			return false;
		}
		foreach ( array( $places['plugins'], $places['themes'] ) as $units ) {
			if ( 0 === strpos( $path, $units . '/' ) && false !== strpos( $path, '/', strlen( $units ) + 1 ) ) {
				return false;
			}
		}
		$in_content = 0 === strpos( $path, $places['content'] . '/' );
		$name       = strtolower( substr( $path, (int) strrpos( '/' . $path, '/' ) ) );
		if ( 1 === preg_match( self::SECRETS, $name ) ) {
			return true;
		}
		if ( ! $folder && ( 'wp-admin/setup-config.php' === strtolower( $path ) || ( 'wp-config-sample.php' !== $name && false !== strpos( $name, 'wp-config' ) && 1 !== preg_match( self::SPEAKS, $name ) ) ) ) {
			return true;
		}
		if ( 0 === strpos( $path, $places['uploads'] . '/' ) ) {
			$in = substr( $path, strlen( $places['uploads'] ) + 1 );
			return AB_MCP_Sync_Env::private_upload( $in, $folder )
				|| ( $folder ? isset( AB_MCP_Sync_Env::UPLOAD_CACHES[ strtolower( $in ) ] ) : AB_MCP_Sync_Env::cache_way( $in, false ) )
				|| in_array( $in, AB_MCP_Sync_Env::OWN_UPLOADS, true )
				|| ( false === strpos( $in, '/' ) && 0 === strpos( $in, AB_MCP_Sync_Env::OWN_UPLOADS_PREFIX ) );
		}
		if ( $in_content ) {
			$in = substr( $path, strlen( $places['content'] ) + 1 );
			return 1 === preg_match( self::CONTENT_LEFT, $in )
				|| ( false === strpos( $in, '/' ) && ( in_array( $name, AB_MCP_Sync_Env::DROPINS, true ) || 1 === preg_match( self::LOGS, $name ) ) );
		}
		return AB_MCP_Protected_Store::PARENT === $path
			|| ( false === strpos( $path, '/' ) && ( 1 === preg_match( self::ROOT_LEFT, $path ) || 1 === preg_match( self::LOGS, $path ) ) );
	}

	/**
	 * A folder below another, links followed.
	 *
	 * @param string $root The folder above, as realpath() gives it.
	 * @param string $dir  A folder in it (content_outside()).
	 * @return string The way from the one to the other; for one that is not there, a name no path has.
	 */
	private static function below( $root, $dir ) {
		$real = realpath( $dir );
		return false === $real ? "\0" : str_replace( '\\', '/', ltrim( substr( $real, strlen( $root ) ), '/\\' ) );
	}

	/**
	 * @return string The folder of the themes, as the takeover reads them (AB_MCP_Sync_File_Manifest).
	 */
	private static function themes() {
		return WP_CONTENT_DIR . '/themes';
	}

	/**
	 * @return string The folder of the uploads; it is not made.
	 */
	private static function uploads() {
		return (string) wp_upload_dir( null, false )['basedir'];
	}

	/**
	 * @return AB_MCP_Own_Copy_Disk
	 */
	public static function disk() {
		return self::$disk ?? new AB_MCP_Own_Copy_Disk();
	}
}
