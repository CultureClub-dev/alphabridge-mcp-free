<?php
/**
 * How a staging copy this site made of itself goes (AB_MCP_Own_Copy::remove()):
 * the questions before it, and the work of its steps (AB_MCP_Own_Copy::GOES).
 *
 * may() only reads, before the order is going; where it says no, the copy is
 * as it was:
 *
 *  - unread: the database does not say what is there;
 *  - outside: another WordPress has come to stand under the prefix of the copy
 *    (table names one of its tables);
 *  - not_writable: PHP may not read the folder of the copy, or not write to it;
 *  - not_ours: the folder has the name of the copy and not its badge, and its
 *    wp-config.php leads to the tables of the copy, or does not say where: it
 *    still runs on them;
 *  - at_work: this site takes something over, or fetches it, right now. What
 *    rests, stopped or can be taken back does not need the copy.
 *
 * piece() does one piece of a step. Each asks what is still there and not what
 * a request before it stored, so it can be repeated. What stops it stays in at
 * (table, and error, the number the database gives; names, of the folder):
 *
 *  - file: the wp-config.php of the copy, or of one of its twins, cannot be
 *    replaced, so the copy is not shut and nothing of it goes;
 *  - drop: a table does not go: something else has it locked, or a table of
 *    this site has a foreign key to it;
 *  - stays: all that goes is gone, and something in the folder does not;
 *  - not_ours: as may() says it, also of another folder with the badge;
 *  - outside, unread, lost, not_ours: as AB_MCP_Own_Copy_Db and
 *    AB_MCP_Own_Copy_Dir say.
 *
 * FIRST THE COPY IS SHUT (shut()), and each piece of each step asks that
 * again: its wp-config.php is then the text of closed(), which answers every
 * request with 503 and lets nobody in. Only after that does anything go; and
 * no table goes as long as something in the folder still can, as WordPress
 * offers its setup to whoever comes where it finds no tables.
 *
 * WHAT STAYS has a name in left, and in at.names where the folder stops it:
 * <kind>:<path below the folder of WordPress in percent signs>. The kinds:
 *
 *  - foreign: something has the name of the copy, without its badge;
 *  - twin: another folder that has the badge, shut now;
 *  - site, store, stuck: as AB_MCP_Own_Copy_Dir says; store and stuck also of
 *    the protected store of the copy beside this site
 *    (AB_MCP_Protected_Store::uninstall_copy());
 *  - unknown: whatever is not proved to be one of these.
 *
 * at.names is of the last piece alone. What left says of the folder is stored
 * there only, so nothing is named later that is gone by then.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-own-copy-config.php';
require_once __DIR__ . '/class-own-copy-db.php';
require_once __DIR__ . '/class-own-copy-dir.php';

/**
 * Class AB_MCP_Own_Copy_Remove
 */
final class AB_MCP_Own_Copy_Remove {

	/** How the wp-config.php of a copy that goes begins. */
	const GONE = "<?php\n// This staging copy is being removed: nobody comes in.\n";

	/** A line of a wp-config.php that says the prefix of the tables, and one that says the database: the value is the last part, where it is one. */
	const PREFIX   = '/^[ \t]*\$table_prefix\s*=\s*(?:([\'"])([^\'"\\\\$]*)\1\s*;)?/m';
	const DATABASE = '/^[ \t]*define\s*\(\s*[\'"]DB_NAME[\'"]\s*,\s*(?:([\'"])([^\'"\\\\$]*)\1\s*[,)])?/mi';
	const SERVER   = '/^[ \t]*define\s*\(\s*[\'"]DB_HOST[\'"]\s*,\s*(?:([\'"])([^\'"\\\\$]*)\1\s*[,)])?/mi';

	/**
	 * Whether the copy may go now.
	 *
	 * @param array $order Order.
	 * @return array{code:string,table?:string,left?:string[]} '' where it may.
	 */
	public static function may( array $order ) {
		if ( ! self::named( $order ) ) {
			return array( 'code' => 'outside' );
		}
		$db   = new AB_MCP_Own_Copy_Db( $order );
		$code = $db->whose();
		if ( 'outside' === $code ) {
			return array(
				'code'  => $code,
				'table' => $db->refused()['table'],
			);
		}
		if ( 'unread' === $code ) {
			return array( 'code' => $code );
		}
		$whose = self::whose( $order );
		$at    = ABSPATH . $order['name'];
		$works = is_readable( $at ) && is_writable( $at ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- what PHP itself may.
		if ( 'unknown' === $whose || ( 'ours' === $whose && ! $works ) ) {
			return array(
				'code' => $works ? 'not_ours' : 'not_writable',
				'left' => array( 'unknown:' . $order['name'] ),
			);
		}
		// Here and not above: they load the classes of the takeover with them.
		require_once dirname( __DIR__ ) . '/class-transfer-all.php';
		require_once dirname( __DIR__ ) . '/class-put-live.php';
		require_once dirname( __DIR__ ) . '/sync/class-sync-pickup.php';
		$works = AB_MCP_Put_Live::goes_on() || AB_MCP_Sync_Pickup::fetching() || AB_MCP_Sync_Order::held( AB_MCP_Transfer_All::LOCK );
		return array( 'code' => $works ? 'at_work' : '' );
	}

	/**
	 * One piece of the step the order stands at.
	 *
	 * @param array $order Order that is going.
	 * @param float $until When the time of the request is used up.
	 * @return array{done:bool,at:array,code:string,left:string[]}
	 */
	public static function piece( array $order, $until ) {
		if ( ! self::named( $order ) ) {
			return self::said( 'outside' );
		}
		$shut = self::shut( $order );
		if ( '' !== $shut['code'] ) {
			return self::halts( $order, $shut['code'], $shut['names'] );
		}
		if ( in_array( $order['step'], array( 'close', 'connection' ), true ) ) {
			return self::said( '', true );
		}
		// Each of the other steps asks again for what the ones before it had: it may have come back since.
		$left = array();
		$said = self::store( $order, $until, $left );
		if ( null !== $said || 'store' === $order['step'] ) {
			return $said ?? self::said( '', true );
		}
		if ( 'end' === $order['step'] ) {
			return self::ends( $order, $until, $shut['names'] );
		}
		$said = self::folder( $order, $until );
		if ( null !== $said || 'folder' === $order['step'] ) {
			return $said ?? self::said( '', true );
		}
		if ( 'unknown' === self::whose( $order ) ) {
			// Somebody put its open wp-config.php back while this piece was at work.
			return self::halts( $order, 'not_ours', array( 'unknown:' . $order['name'] ) );
		}
		$said = self::tables( new AB_MCP_Own_Copy_Db( $order ), $until );
		// With the tables goes the id by which it is found, so it is said now.
		$said['left'] = array_merge( $left, $said['left'] );
		return $said;
	}

	/* ---------------------------------------------------------- the store */

	/**
	 * Remove what the copy keeps in its protected store: beside this site, by
	 * the id its tables have, and in its own uploads. The order of the steps
	 * puts it before the tables and before the files for that.
	 *
	 * @param array    $order Order.
	 * @param float    $until When the time is used up.
	 * @param string[] $left  Gets the one beside this site where it stays; what
	 *                        stays in the folder of the copy is named with it.
	 * @return array{done:bool,at:array,code:string,left:string[]}|null Null
	 *         where nothing of it goes (any more).
	 */
	private static function store( array $order, $until, array &$left ) {
		$id = ( new AB_MCP_Own_Copy_Db( $order ) )->option( AB_MCP_Protected_Store::OPTION_ID );
		if ( false === $id ) {
			return self::said( 'unread' );
		}
		// It has its uploads where this site has them, which may have none yet.
		$uploads = AB_MCP_Own_Copy_Config::below( (string) wp_upload_dir( null, false )['basedir'] );
		$uploads = null !== $uploads && 'ours' === self::whose( $order ) ? ( new AB_MCP_Own_Copy_Dir( $order ) )->at( $uploads ) : null;
		$said    = AB_MCP_Protected_Store::uninstall_copy( $order['name'], $order['prefix'], $id, $uploads, $until );
		foreach ( $said['left'] as $path => $kind ) {
			if ( null === $uploads || 0 !== strpos( $path, $uploads . '/' ) ) {
				$left[] = $kind . ':' . rawurlencode( AB_MCP_Protected_Store::PARENT . '/' . basename( $path ) );
			}
		}
		return $said['over'] ? self::said( '' ) : null;
	}

	/* --------------------------------------------------------- the folder */

	/**
	 * See that nobody comes into the copy: its wp-config.php is the one of
	 * closed(), and so is that of each of its twins, or the guard it was made
	 * with still stands. A twin that is a site of its own by now, with a
	 * database or a prefix of its own, is left alone.
	 *
	 * @param array $order Order.
	 * @return array{code:string,names:string[]} names: where a code is given,
	 *         the folder it is about; else what is left alone.
	 */
	private static function shut( array $order ) {
		$dir   = new AB_MCP_Own_Copy_Dir( $order );
		$whose = self::whose( $order );
		$twins = $dir->twins();
		$ends  = 'end' === $order['step'];
		$names = array();
		if ( null === $twins ) {
			return array(
				'code'  => 'unread',
				'names' => $names,
			);
		}
		$open = 'ours' === $whose ? array( $order['name'] => (string) $dir->badge() ) : array();
		foreach ( $twins as $name => $text ) {
			$is = self::leads( $order, $text );
			if ( null === $is ) {
				$whose = 'unknown';
			}
			if ( false !== $is ) {
				$names[] = ( $is ? 'twin:' : 'unknown:' ) . rawurlencode( $name );
			}
			if ( $is ) {
				$open[ $name ] = $text;
			}
		}
		if ( 'unknown' === $whose && ! $ends ) {
			// At the end no table is left it could lead to.
			$names = array_values( preg_grep( '/^unknown:/', $names ) );
			return array(
				'code'  => 'not_ours',
				'names' => array() === $names ? array( 'unknown:' . $order['name'] ) : $names,
			);
		}
		foreach ( $open as $name => $text ) {
			if ( 0 === strpos( $text, self::GONE ) || 0 === strpos( $text, AB_MCP_Own_Copy_Config::TOP . AB_MCP_Own_Copy_Config::GUARD ) ) {
				continue;
			}
			$code = $dir->shut( (string) $name, self::closed( $order ) );
			if ( '' !== $code ) {
				return array(
					'code'  => $code,
					'names' => 'lost' === $code ? array() : array( 'unknown:' . rawurlencode( (string) $name ) ),
				);
			}
		}
		return array(
			'code'  => '',
			'names' => $names,
		);
	}

	/**
	 * The wp-config.php of a copy that goes. It answers as the guard does
	 * (AB_MCP_Own_Copy_Config), but to everybody, and leads nowhere: it names
	 * no database and no password. Below stand the badge, and what the rest of
	 * the copy is known by where its order is lost: the prefix, and the site
	 * that made it (of).
	 *
	 * @param array $order Order.
	 * @return string
	 */
	private static function closed( array $order ) {
		return self::GONE . "if ( ! headers_sent() ) {\n\thttp_response_code( 503 );\n\theader( '" . AB_MCP_Own_Copy_Config::HEADER . ': ' . AB_MCP_Own_Copy_Config::CLOSED . "' );\n\theader( 'Retry-After: 300' );\n\theader( 'X-Robots-Tag: noindex' );\n\theader( 'Cache-Control: private, no-store' );\n}\nexit;\n"
			. "\ndefine( '" . AB_MCP_Own_Copy_Dir::MARK . "', '" . $order['id'] . "' );\n// prefix: " . $order['prefix'] . "\n// of: " . $order['of'] . "\n";
	}

	/**
	 * Whose the folder is that has the name of the copy.
	 *
	 * @param array $order Order.
	 * @return string ours; foreign: surely not, and it does not run on the
	 *                tables of the copy; unknown; '' for none.
	 */
	private static function whose( array $order ) {
		$dir = new AB_MCP_Own_Copy_Dir( $order );
		$at  = ABSPATH . $order['name'];
		if ( ! $dir->there() ) {
			return '';
		}
		if ( is_dir( $at ) && false === @lstat( $at . '/.' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a folder PHP may not enter: no is an answer.
			return 'unknown';
		}
		$file = $at . '/' . AB_MCP_Own_Copy_Dir::BADGE;
		if ( ! is_file( $file ) ) {
			return is_dir( $file ) || is_link( $file ) ? 'unknown' : 'foreign';
		}
		// Of a link too: what it leads to may be this copy.
		$text = (string) @file_get_contents( $file, false, null, 0, 65536 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file of this server that may not read.
		if ( $dir->owns() ) {
			// With a prefix or a database of its own it is a site somebody made of the copy.
			$is = 0 === strpos( $text, self::GONE ) ? true : self::leads( $order, $text );
			return $is ? 'ours' : ( false === $is ? 'foreign' : 'unknown' );
		}
		return false === self::leads( $order, $text ) ? 'foreign' : 'unknown';
	}

	/**
	 * Whether a wp-config.php leads to the tables of the copy.
	 *
	 * @param array  $order Order.
	 * @param string $text  Its text. One of closed() leads nowhere, and is
	 *                      this order's with its id.
	 * @return bool|null Null where it does not say.
	 */
	private static function leads( array $order, $text ) {
		if ( 0 === strpos( $text, self::GONE ) ) {
			return self::closed( $order ) === $text;
		}
		// On another server it is a site of its own as well, whatever its database is called there.
		$is = array(
			self::says( $text, self::PREFIX, $order['prefix'], 'table_prefix' ),
			self::says( $text, self::DATABASE, DB_NAME, 'DB_NAME' ),
			self::says( $text, self::SERVER, DB_HOST, 'DB_HOST' ),
		);
		return in_array( false, $is, true ) ? false : ( in_array( null, $is, true ) ? null : true );
	}

	/**
	 * Whether a text gives exactly this value. One server takes upper and lower
	 * case for the same and another does not: the folder stays then.
	 *
	 * @param string $text Text of a wp-config.php.
	 * @param string $line PREFIX, DATABASE or SERVER.
	 * @param string $is   The value.
	 * @param string $name Its name. Where the text has it a second time, in a
	 *                     comment too, nothing here is proof: that one may count.
	 * @return bool|null Null where it gives none, or not as a plain text, or
	 *                   another one too.
	 */
	private static function says( $text, $line, $is, $name ) {
		// The line AB_MCP_Own_Copy_Config writes, whatever signs the value has.
		$ours = self::PREFIX === $line ? "\n\$table_prefix = '$is';\n" : "\ndefine( '$name', " . var_export( $is, true ) . " );\n"; // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- as it writes it.
		$word = '/\b' . $name . '\b/';
		$all  = preg_match_all( $word, $text );
		if ( false !== strpos( $text, $ours ) && preg_match_all( $word, $ours ) === $all ) {
			return true;
		}
		preg_match_all( $line, $text, $found, PREG_PATTERN_ORDER | PREG_UNMATCHED_AS_NULL );
		$same = array_map(
			static function ( $value ) use ( $is ) {
				return null === $value ? null : $is === $value;
			},
			$found[2]
		);
		if ( array() === $same || in_array( null, $same, true ) || count( array_unique( $same ) ) > 1 ) {
			return null;
		}
		return $same[0] && 1 !== $all ? null : $same[0];
	}

	/**
	 * Remove what is in the folder of the copy, but its wp-config.php.
	 *
	 * @param array    $order Order.
	 * @param float    $until When the time is used up.
	 * @param string[] $left  Gets what stays.
	 * @return array{done:bool,at:array,code:string,left:string[]}|null Null
	 *         where nothing of it goes (any more).
	 */
	private static function folder( array $order, $until, array &$left = array() ) {
		if ( 'ours' !== self::whose( $order ) ) {
			return null;
		}
		$dir  = new AB_MCP_Own_Copy_Dir( $order );
		$said = $dir->clear( $until );
		$left = $said['left'];
		if ( '' !== $said['code'] ) {
			// Somebody removed it by hand meanwhile.
			return 'not_ours' === $said['code'] && ! $dir->there() ? self::said( '' ) : self::halts( $order, $said['code'], $left );
		}
		return $said['over'] || ( $said['gone'] > 0 && array() !== $left ) ? self::said( '' ) : null;
	}

	/**
	 * The last of the copy: its folder, once it is empty but for its
	 * wp-config.php, and what is left of others is named.
	 *
	 * @param array    $order Order.
	 * @param float    $until When the time is used up.
	 * @param string[] $names What shut() left alone.
	 * @return array{done:bool,at:array,code:string,left:string[]}
	 */
	private static function ends( array $order, $until, array $names ) {
		$whose = self::whose( $order );
		if ( '' === $whose ) {
			return self::said( '', true, array(), $names );
		}
		$left = array();
		$said = self::folder( $order, $until, $left );
		if ( null !== $said ) {
			return $said;
		}
		$dir  = new AB_MCP_Own_Copy_Dir( $order );
		$may  = 'ours' === $whose || ! $dir->owns();
		$code = array() === $left && $may ? $dir->finish() : 'stays';
		if ( '' === $code ) {
			return self::said( '', true, array(), $names );
		}
		if ( 'ours' !== $whose ) {
			// An empty folder that does not go says of nothing whose it is.
			$whose = $may && 'stays' === $code ? 'unknown' : $whose;
			return 'lost' === $code ? self::said( $code ) : self::said( '', true, array(), array_merge( array( $whose . ':' . $order['name'] ), $names ) );
		}
		return self::halts( $order, $code, array() === $left ? array( 'stuck:' . $order['name'] ) : $left, $names );
	}

	/**
	 * Whether the order has the name of a copy: never the folder of WordPress
	 * itself, nor one above it. Asked before any file is read.
	 *
	 * @param array $order Order.
	 * @return bool
	 */
	private static function named( array $order ) {
		return 1 === preg_match( AB_MCP_Own_Copy_Place::NAME, $order['name'] );
	}

	/* --------------------------------------------------------- the tables */

	/**
	 * Remove the tables of the copy. Those somebody else has under the prefix
	 * by now stay, and are left; so is what still stands there once the badge
	 * went.
	 *
	 * @param AB_MCP_Own_Copy_Db $db    The one place that writes.
	 * @param float              $until When the time is used up.
	 * @return array{done:bool,at:array,code:string,left:string[]}
	 */
	private static function tables( AB_MCP_Own_Copy_Db $db, $until ) {
		$code = $db->whose();
		if ( 'none' === $code || 'not_ours' === $code ) {
			return self::said( '', true, array(), 'none' === $code ? array() : array( 'tables' ) );
		}
		$code = '' === $code ? $db->drop_all( $until ) : $code;
		if ( '' === $code ) {
			$rest = $db->whose();
			return 'unread' === $rest ? self::said( $rest ) : self::said( '', true, array(), 'none' === $rest ? array() : array( 'tables' ) );
		}
		if ( 'more' === $code ) {
			return self::said( '' );
		}
		return self::said( $code, false, in_array( $code, array( 'drop', 'outside' ), true ) ? $db->refused() : array() );
	}

	/**
	 * What stops it at the folder, and where. What was left alone before stays
	 * stored as it was; these names stand in names only.
	 *
	 * @param array    $order Order.
	 * @param string   $code  Code.
	 * @param string[] $names The names, each with its kind.
	 * @param string[] $more  What is left alone besides.
	 * @return array{done:bool,at:array,code:string,left:string[]}
	 */
	private static function halts( array $order, $code, array $names, array $more = array() ) {
		$names = array_slice( $names, 0, AB_MCP_Own_Copy_Dir::NAMES );
		$at    = array(
			'names' => $names,
			'left'  => $order['at']['left'] ?? array(),
		);
		return self::said( $code, false, $at, array_merge( $names, $more ) );
	}

	/**
	 * @param string   $code Why it stops; '' goes on.
	 * @param bool     $done Whether the step is at its end.
	 * @param array    $at   What is said with the code.
	 * @param string[] $left What is left alone, as JSON holds it.
	 * @return array{done:bool,at:array,code:string,left:string[]}
	 */
	public static function said( $code, $done = false, array $at = array(), array $left = array() ) {
		return array(
			'done' => $done,
			'at'   => $at,
			'code' => $code,
			'left' => $left,
		);
	}
}
