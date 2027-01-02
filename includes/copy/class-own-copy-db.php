<?php
/**
 * The one place that writes to the tables of a staging copy this site makes
 * of itself (AB_MCP_Own_Copy). They stand in the same database as those of
 * this site and maybe of others, so what is made or removed here is always
 * under the prefix of the copy, and that prefix is this order's.
 *
 * THE BADGE. The first table of a copy is <prefix>BADGE, and its comment is
 * the id of the order: one statement makes both, so there is no badge
 * without an id, and CREATE TABLE without IF NOT EXISTS gives it to one order
 * only in the whole database. It is made where nothing has the prefix, so
 * everything under a prefix with this badge is of this copy. It goes last,
 * and before the first table goes it gets a row: from then on there is no copy
 * to go on with, only one to remove (going()).
 *
 * EVERY STATEMENT THAT WRITES goes through write(), which asks each time,
 * without exception: the prefix is one AB_MCP_Own_Copy_Place gives and does
 * not overlap that of this site, and the name of the table begins with it,
 * letter for letter, and is none of this site; this request holds the lock;
 * the badge is there and its comment is this id, no more and no less. It is
 * sent as a prepared statement, made before these questions: that one ends
 * with its connection. Where wpdb connects anew by itself and sends a
 * statement again, the lock went with the old connection, and the server
 * knows nothing it could run.
 *
 * A ROW comes as the bytes its columns hold and goes as ASCII (literal()), so
 * the character set of the connection has no part in it, and under the
 * settings of as_stored().
 *
 * This site never waits: no LOCK TABLES, no transaction, no reading of its
 * rows here. A table of its own that something else has locked is waited
 * for WAIT seconds, no longer.
 *
 * Every answer is a code, '' for done:
 *  - outside: the prefix or the table is not one of a copy of this order;
 *  - lost: the lock is not this request's (any more);
 *  - unread: the database does not say what is there;
 *  - not_ours: the badge is missing or another one;
 *  - taken (take()): the prefix is somebody else's;
 *  - more (drop_all()): the time is up, and something is left;
 *  - create, drop, write: the database refused; refused() says which table,
 *    and the number of its error;
 *  - row_big: a row is larger than what the database takes at once (size in
 *    refused(): the bytes of its values).
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-own-copy-place.php';

/**
 * Class AB_MCP_Own_Copy_Db
 */
final class AB_MCP_Own_Copy_Db {

	/** The name of the badge after the prefix. */
	const BADGE = 'ab_mcp_copy';

	/** Seconds a statement waits for a table something else has locked. */
	const WAIT = 5;

	/** The prepared statement. */
	const STATEMENT = 'ab_mcp_own_copy';

	/** Bytes of a statement with rows; one row alone may take more. */
	const FILL = 1048576;

	/** Bytes that stay free in what the database takes at once: the words around a statement. */
	const AROUND = 256;

	/** The error of a text that is none in its character set. */
	const NO_TEXT = 1300;

	/** The error of a table that is not there. */
	const NO_TABLE = 1146;

	/** The errors of a table another one has a foreign key to. */
	const TIED = array( 1217, 1451, 3730 );

	/** @var string The id of the order. */
	private $id;

	/** @var string The prefix of its copy. */
	private $prefix;

	/** @var array{table:string,error:int,size?:int} */
	private $refused = array(
		'table' => '',
		'error' => 0,
	);

	/**
	 * @param array $order The order as it is stored (AB_MCP_Own_Copy), never
	 *                     anything a request says.
	 */
	public function __construct( array $order ) {
		$this->id     = (string) $order['id'];
		$this->prefix = (string) $order['prefix'];
	}

	/**
	 * Whether the prefix is this order's, and its copy is not going.
	 *
	 * @return bool|null Null where the database does not answer.
	 */
	public function owns() {
		$badge = $this->badge();
		if ( false === $badge ) {
			return null;
		}
		$going = $this->inside( $this->prefix . self::BADGE ) && $this->id === $badge ? $this->going() : true;
		return null === $going ? null : ! $going;
	}

	/**
	 * Whether the copy of this order is being removed: drop_all() began, and
	 * the badge is still there.
	 *
	 * @return bool|null Null where the database does not answer.
	 */
	public function going() {
		global $wpdb;
		$badge = $this->badge();
		if ( false === $badge || $this->id !== $badge ) {
			return false === $badge ? null : false;
		}
		$quiet = $wpdb->suppress_errors( true );
		$rows  = $wpdb->query( 'SELECT id FROM ' . self::quoted( $this->prefix . self::BADGE ) . ' LIMIT 1' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- what is there now; the name is quoted.
		$wpdb->suppress_errors( $quiet );
		return false === $rows ? null : $rows > 0;
	}

	/**
	 * Whether the values in the wp-config.php of this site lead to the badge
	 * of this order: over a connection of its own, made as WordPress makes one
	 * (wpdb::db_connect()), that asks this and nothing else. A db.php of this
	 * site may use other values.
	 *
	 * @return bool
	 */
	public function reached() {
		global $wpdb;
		try {
			list( $host, $port, $socket, $ipv6 ) = $wpdb->parse_db_host( DB_HOST ) ?: array( DB_HOST, null, null, false );
			$link = new mysqli(); // phpcs:ignore WordPress.DB.RestrictedClasses.mysql__mysqli -- wpdb ends the request where it does not connect.
			$link->options( MYSQLI_OPT_CONNECT_TIMEOUT, 10 );
			if ( ! @$link->real_connect( $ipv6 && extension_loaded( 'mysqlnd' ) ? "[$host]" : $host, DB_USER, DB_PASSWORD, DB_NAME, $port, $socket, defined( 'MYSQL_CLIENT_FLAGS' ) ? MYSQL_CLIENT_FLAGS : 0 ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- no is an answer.
				return false;
			}
			$rows  = $link->query( "SELECT TABLE_COMMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $link->real_escape_string( $this->prefix . self::BADGE ) . "'" );
			$badge = $rows ? $rows->fetch_row() : null;
			$link->close();
			return $this->id === ( $badge[0] ?? null );
		} catch ( Throwable $e ) {
			// A constant that is not there, or mysqli where it throws.
			return false;
		}
	}

	/**
	 * Take the prefix for this order, or know again that it is taken for it.
	 *
	 * @return string Code; taken also where something without a badge stands
	 *                under the prefix, in upper or lower case.
	 */
	public function take() {
		$owns  = $this->owns();
		$names = $this->names();
		if ( null === $owns || null === $names ) {
			return 'unread';
		}
		if ( $owns ) {
			return '';
		}
		if ( array() !== $names ) {
			return 'taken';
		}
		$name = $this->prefix . self::BADGE;
		$code = $this->write( 'CREATE TABLE ' . self::quoted( $name ) . " ( id TINYINT NOT NULL PRIMARY KEY ) COMMENT='" . $this->id . "'", $name, 'create', null );
		// 1050: a table of this name came in between.
		return 'create' === $code && 1050 === $this->refused['error'] ? 'taken' : $code;
	}

	/**
	 * Make a table of the copy, empty, with the columns and keys of another:
	 * LIKE takes neither its foreign keys nor its triggers nor the folders it
	 * lies in. One that is there stays: under the badge only this order makes
	 * any.
	 *
	 * @param string $table The new table.
	 * @param string $like  The table of this site.
	 * @return string Code.
	 */
	public function create( $table, $like ) {
		if ( $this->is_badge( $table ) ) {
			return 'outside';
		}
		return $this->write( 'CREATE TABLE IF NOT EXISTS ' . self::quoted( $table ) . ' LIKE ' . self::quoted( $like ), $table, 'create', $this->id );
	}

	/**
	 * Remove a table of the copy; one that is gone is no error. Not the
	 * badge, that goes with drop_all().
	 *
	 * @param string $table Table.
	 * @return string Code.
	 */
	public function drop( $table ) {
		return $this->is_badge( $table ) ? 'outside' : $this->remove( $table );
	}

	/**
	 * Whose what has the prefix is, before anything of it goes.
	 *
	 * @return string Code: '' of this order, also where drop_all() began;
	 *                none: nothing has the prefix; not_ours; outside as
	 *                drop_all() says it; unread.
	 */
	public function whose() {
		$badge = $this->badge();
		$names = $this->names();
		if ( false === $badge || null === $names ) {
			return 'unread';
		}
		if ( array() === $names ) {
			return 'none';
		}
		if ( $this->id !== $badge || ! $this->inside( $this->prefix . self::BADGE ) ) {
			return 'not_ours';
		}
		return $this->shared( $names ) ? 'outside' : '';
	}

	/**
	 * Remove every table and every view of the copy, the badge last, and only
	 * once nothing else is left: what stands under the prefix without it would
	 * be nobody's. Nothing goes where another WordPress has come to stand
	 * under the prefix (abs1_shop_options beside abs1_options): outside, and
	 * refused() names a table of it.
	 *
	 * A table another one has a foreign key to comes once more after the
	 * others, as long as a round removes any. Foreign keys are never switched
	 * off: a table of this site may have one to a table of the copy, and that
	 * one stays (drop). What comes under the prefix after the first round
	 * began stays as well, and stops it (drop): a later call sees whose it is.
	 *
	 * @param float $until When the time is used up (microtime( true )): more,
	 *                     after one table at least.
	 * @return string Code.
	 */
	public function drop_all( $until = INF ) {
		$todo = null;
		do {
			$names = $this->names();
			if ( null === $names ) {
				return 'unread';
			}
			if ( $this->shared( $names ) ) {
				return 'outside';
			}
			if ( null === $todo ) {
				$todo  = $names;
				$badge = $this->prefix . self::BADGE;
				$code  = $this->write( 'REPLACE INTO ' . self::quoted( $badge ) . ' ( id ) VALUES ( 1 )', $badge, 'drop', $this->id );
				// A database that is full takes no row, but removes tables.
				if ( ! in_array( $code, array( '', 'drop' ), true ) ) {
					return $code;
				}
			}
			$tied = null;
			$had  = count( $todo );
			foreach ( $names as $name => $kind ) {
				if ( ! $this->inside( $name ) || $this->is_badge( $name ) ) {
					continue;
				}
				if ( ! isset( $todo[ $name ] ) ) {
					// It went and is there again, or it is new.
					$this->refused = array(
						'table' => $name,
						'error' => 0,
					);
					return 'drop';
				}
				$code = $this->remove( $name, $kind );
				if ( 'drop' === $code && in_array( $this->refused['error'], self::TIED, true ) ) {
					$tied = $tied ?? $this->refused;
					continue;
				}
				if ( '' !== $code ) {
					return $code;
				}
				unset( $todo[ $name ] );
				if ( microtime( true ) >= $until ) {
					return 'more';
				}
			}
		} while ( count( $todo ) < $had );
		if ( null !== $tied ) {
			$this->refused = $tied;
			return 'drop';
		}
		return $this->remove( $this->prefix . self::BADGE );
	}

	/**
	 * Put rows into a table of the copy, in as many statements as they take;
	 * one that is there with the same key goes for it, so this can be
	 * repeated where the table has a key.
	 *
	 * @param string  $table   Table.
	 * @param array[] $columns Its columns: name, and what literal() asks.
	 * @param array[] $rows    Each row by the places of the columns, the bytes
	 *                         of a value or null; those written leave it.
	 * @return string Code.
	 */
	public function fill( $table, array $columns, array &$rows ) {
		if ( $this->is_badge( $table ) || ! $this->inside( $table ) ) {
			return 'outside';
		}
		$said = self::as_stored(
			function () use ( $table, $columns, &$rows ) {
				$head = 'REPLACE INTO ' . self::quoted( $table ) . ' ( ' . implode( ', ', array_map( array( self::class, 'quoted' ), array_column( $columns, 'name' ) ) ) . ' ) VALUES ';
				$room = self::room();
				if ( null === $room ) {
					return 'unread';
				}
				$room -= strlen( addslashes( $head ) );
				while ( array() !== $rows ) {
					$sql  = '';
					$size = 0;
					$some = 0;
					foreach ( $rows as $row ) {
						$one = ( 0 === $some ? '( ' : ', ( ' ) . implode( ', ', array_map( array( self::class, 'literal' ), $columns, $row ) ) . ' )';
						// Each quote is sent with a stroke before it, inside PREPARE.
						$takes = strlen( $one ) + substr_count( $one, "'" );
						if ( $takes > $room ) {
							return $this->row_big( $table, strlen( implode( '', $row ) ) );
						}
						if ( $some > 0 && $size + $takes > min( $room, self::FILL ) ) {
							break;
						}
						$sql  .= $one;
						$size += $takes;
						++$some;
					}
					$code = $this->write( $head . $sql, $table, 'write', $this->id );
					if ( '' !== $code ) {
						return $code;
					}
					$rows = array_slice( $rows, $some );
				}
				return '';
			}
		);
		return $said ?? 'unread';
	}

	/**
	 * Put a secret into the options of the copy, where it has no row of that
	 * name; one that is there stays. Afterwards nothing wpdb keeps of its
	 * queries and errors has it, as with AB_MCP_Sync_Key::store_secret(): not
	 * what it says of the last one, not its list under SAVEQUERIES, and not
	 * what print_error() adds to $EZSQL_ERROR, with errors suppressed too.
	 *
	 * @param string $name  Name.
	 * @param string $value The bytes of the row.
	 * @return string Code.
	 */
	public function put_secret( $name, $value ) {
		global $wpdb;
		$table  = $this->prefix . 'options';
		$values = array_map(
			static function ( $one ) {
				return self::literal(
					array(
						'charset' => 'utf8mb4',
						'number'  => false,
					),
					$one
				);
			},
			array( $name, $value, function_exists( 'wp_autoload_values_to_autoload' ) ? 'off' : 'no' )
		);
		$errors = count( (array) ( $GLOBALS['EZSQL_ERROR'] ?? array() ) );
		$logged = count( (array) $wpdb->queries );
		try {
			return $this->write( 'INSERT IGNORE INTO ' . self::quoted( $table ) . ' ( option_name, option_value, autoload ) VALUES ( ' . implode( ', ', $values ) . ' )', $table, 'write', $this->id );
		} finally {
			$wpdb->last_query  = null;
			$wpdb->func_call   = null;
			$wpdb->last_error  = '';
			$wpdb->last_result = array();
			if ( is_array( $wpdb->queries ) ) {
				array_splice( $wpdb->queries, $logged );
			}
			if ( is_array( $GLOBALS['EZSQL_ERROR'] ?? null ) ) {
				array_splice( $GLOBALS['EZSQL_ERROR'], $errors );
			}
		}
	}

	/**
	 * Say that a row is too large, here or by who has read its size only.
	 *
	 * @param string $table Table.
	 * @param int    $size  The bytes of its values.
	 * @return string Code.
	 */
	public function row_big( $table, $size ) {
		$this->refused = array(
			'table' => $table,
			'error' => 0,
			'size'  => $size,
		);
		return 'row_big';
	}

	/**
	 * What the database refused last.
	 *
	 * @return array{table:string,error:int,size?:int} The table, and the
	 *         number of the error, 0 where there is none.
	 */
	public function refused() {
		return $this->refused;
	}

	/* ------------------------------------------------------------ values */

	/**
	 * Run with a connection that gives and takes values as they are stored,
	 * and that is as before afterwards, whatever happened: an id of 0 is no
	 * next number, a date of an old site no calendar knows stays, and a
	 * TIMESTAMP is the same in the hour that comes twice in autumn. What a
	 * strict server refuses, as an ENUM without a value, is taken.
	 *
	 * @param callable $run What is run.
	 * @return mixed What it gives; null where the database does not answer.
	 */
	public static function as_stored( callable $run ) {
		global $wpdb;
		$quiet = $wpdb->suppress_errors( true );
		$was   = $wpdb->get_row( 'SELECT @@SESSION.sql_mode AS mode, @@SESSION.time_zone AS zone' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- settings of this connection.
		try {
			if ( null === $was || false === $wpdb->query( "SET SESSION sql_mode = 'NO_AUTO_VALUE_ON_ZERO,ALLOW_INVALID_DATES', time_zone = '+00:00'" ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- settings of this connection.
				return null;
			}
			return $run();
		} finally {
			if ( null !== $was ) {
				$wpdb->query( $wpdb->prepare( 'SET SESSION sql_mode = %s, time_zone = %s', $was->mode, $was->zone ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- as they were.
			}
			$wpdb->suppress_errors( $quiet );
		}
	}

	/**
	 * A value as it stands in a statement: a number as it is, everything else
	 * as hex, with the character set of its column before it.
	 *
	 * @param array{charset:string,number:bool} $column Its column; no
	 *                                                  charset for bytes.
	 * @param string|null                       $value  Its bytes.
	 * @return string
	 */
	public static function literal( array $column, $value ) {
		if ( null === $value ) {
			return 'NULL';
		}
		if ( $column['number'] && 1 === preg_match( '/^-?[0-9]+(?:\.[0-9]+)?\z/', $value ) ) {
			return $value;
		}
		return ( '' === $column['charset'] ? '' : '_' . $column['charset'] . ' ' ) . "X'" . bin2hex( $value ) . "'";
	}

	/**
	 * The bytes the database takes at once, without the words around them. A
	 * value that is longer than this does not come out of it either.
	 *
	 * @return int|null Null where it does not say.
	 */
	public static function room() {
		global $wpdb;
		$takes = $wpdb->get_var( 'SELECT @@SESSION.max_allowed_packet' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a setting of this connection.
		return null === $takes ? null : (int) $takes - self::AROUND;
	}

	/* -------------------------------------------- what is there, read only */

	/**
	 * The value of an option of the copy, also while it goes.
	 *
	 * @param string $name Name.
	 * @return string|null|false Null where there is none, or the prefix is not
	 *                           this order's; false where the database does not
	 *                           answer.
	 */
	public function option( $name ) {
		global $wpdb;
		$badge = $this->badge();
		$table = $this->prefix . 'options';
		if ( $this->id !== $badge || ! $this->inside( $table ) ) {
			return false === $badge ? false : null;
		}
		$quiet = $wpdb->suppress_errors( true );
		$rows  = $wpdb->query( $wpdb->prepare( 'SELECT option_value FROM ' . self::quoted( $table ) . ' WHERE option_name = %s', $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- what is there now; the name is quoted.
		$error = self::error( $rows );
		$value = $rows ? (string) $wpdb->get_var( null ) : null;
		$wpdb->suppress_errors( $quiet );
		return false === $rows && self::NO_TABLE !== $error ? false : $value;
	}

	/**
	 * Whether another WordPress stands under the prefix; refused() then names
	 * a table of it.
	 *
	 * @param array<string,string> $names names().
	 * @return bool
	 */
	private function shared( array $names ) {
		// Here and not above: it loads the classes of the takeover with it, which an order does without until then.
		require_once __DIR__ . '/class-own-copy-check.php';
		$others = AB_MCP_Own_Copy_Check::other_installations( array_keys( $names ), $this->prefix );
		if ( array() === $others ) {
			return false;
		}
		$this->refused = array(
			'table' => $others[0] . 'options',
			'error' => 0,
		);
		return true;
	}

	/**
	 * Whether a table may be one of this copy at all, by the names alone.
	 *
	 * @param string $table Table.
	 * @return bool
	 */
	private function inside( $table ) {
		global $wpdb;
		return 1 === preg_match( '/^[0-9a-f]{32}\z/', $this->id )
			&& 1 === preg_match( AB_MCP_Own_Copy_Place::PREFIX, $this->prefix )
			&& ! AB_MCP_Own_Copy_Place::overlaps( $this->prefix, (string) $wpdb->prefix )
			&& ! AB_MCP_Own_Copy_Place::overlaps( $this->prefix, (string) $wpdb->base_prefix )
			&& 0 === strpos( $table, $this->prefix )
			&& ! in_array( strtolower( $table ), array( strtolower( $wpdb->users ), strtolower( $wpdb->usermeta ) ), true );
	}

	/**
	 * Whether this is the name of the badge, in upper or lower case: a server
	 * may take both for the same table.
	 *
	 * @param string $table Table.
	 * @return bool
	 */
	private function is_badge( $table ) {
		return 0 === strcasecmp( $this->prefix . self::BADGE, $table );
	}

	/**
	 * The comment of the badge, past every cache.
	 *
	 * @return string|null|false Null for no badge, false where the database
	 *                           does not answer.
	 */
	private function badge() {
		global $wpdb;
		$quiet = $wpdb->suppress_errors( true );
		$rows  = $wpdb->query( $wpdb->prepare( 'SELECT TABLE_COMMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $this->prefix . self::BADGE ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- what is there now.
		$value = $rows ? (string) $wpdb->get_var( null ) : null;
		$wpdb->suppress_errors( $quiet );
		return false === $rows ? false : $value;
	}

	/**
	 * What stands under the prefix, in upper or lower case. All names are read
	 * and compared here: in a pattern of the database the underscore of the
	 * prefix would stand for any letter.
	 *
	 * @return array<string,string>|null The kind of each (BASE TABLE, VIEW) by
	 *                                   its name; null where the database does
	 *                                   not answer.
	 */
	private function names() {
		global $wpdb;
		$quiet = $wpdb->suppress_errors( true );
		$names = $wpdb->query( 'SHOW FULL TABLES' ) ? $wpdb->get_col( null ) : array(); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- what is there now.
		$kinds = array() === $names ? array() : $wpdb->get_col( null, 1 );
		$wpdb->suppress_errors( $quiet );
		// No table at all is no answer either: this site has some.
		if ( array() === $names ) {
			return null;
		}
		$own = array();
		foreach ( $names as $n => $name ) {
			if ( 0 === strncasecmp( $name, $this->prefix, strlen( $this->prefix ) ) ) {
				$own[ $name ] = (string) $kinds[ $n ];
			}
		}
		return $own;
	}

	/* ------------------------------------------------------------ writing */

	/**
	 * @param string $table Table of the copy, the badge too, or a view.
	 * @param string $kind  Its kind, as names() says.
	 * @return string Code.
	 */
	private function remove( $table, $kind = '' ) {
		return $this->write( ( 'VIEW' === $kind ? 'DROP VIEW IF EXISTS ' : 'DROP TABLE IF EXISTS ' ) . self::quoted( $table ), $table, 'drop', $this->id );
	}

	/**
	 * The one way a statement that writes is sent; what it asks first stands
	 * above. The connection waits as long as before afterwards, whatever
	 * happened.
	 *
	 * @param string      $sql   Statement.
	 * @param string      $table The table it makes or removes.
	 * @param string      $code  The code where the database refuses.
	 * @param string|null $badge The badge that has to be there; null: none,
	 *                           as this makes it.
	 * @return string Code.
	 */
	private function write( $sql, $table, $code, $badge ) {
		global $wpdb;
		$this->refused = array(
			'table' => $table,
			'error' => 0,
		);
		if ( ! $this->inside( $table ) ) {
			return 'outside';
		}
		$quiet = $wpdb->suppress_errors( true );
		$wait  = $wpdb->get_var( 'SELECT @@SESSION.lock_wait_timeout' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a setting of this connection.
		try {
			$wpdb->query( $wpdb->prepare( 'SET SESSION lock_wait_timeout = %d', self::WAIT ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a setting of this connection.
			$ready = $wpdb->query( $wpdb->prepare( 'PREPARE ' . self::STATEMENT . ' FROM %s', $sql ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- nothing runs yet; the name is a constant.
			$error = self::error( $ready );
			if ( ! AB_MCP_Own_Copy::holds() ) {
				return 'lost';
			}
			$there = $this->badge();
			if ( false === $there ) {
				return 'unread';
			}
			if ( $badge !== $there ) {
				return null === $badge ? 'taken' : 'not_ours';
			}
			if ( false !== $ready ) {
				$ready = $wpdb->query( 'EXECUTE ' . self::STATEMENT ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- the name is a constant.
				$error = self::error( $ready );
			}
			if ( false !== $ready ) {
				return '';
			}
			$this->refused['error'] = $error;
			return AB_MCP_Own_Copy::holds() ? $code : 'lost';
		} finally {
			$wpdb->query( 'DEALLOCATE PREPARE ' . self::STATEMENT ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- the name is a constant.
			if ( null !== $wait ) {
				$wpdb->query( $wpdb->prepare( 'SET SESSION lock_wait_timeout = %d', $wait ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- as it was.
			}
			$wpdb->suppress_errors( $quiet );
		}
	}

	/**
	 * @param int|bool $done What wpdb says of the statement sent last.
	 * @return int The number of its error, 0 for none.
	 */
	private static function error( $done ) {
		global $wpdb;
		return false === $done && $wpdb->dbh instanceof mysqli ? mysqli_errno( $wpdb->dbh ) : 0; // phpcs:ignore WordPress.DB.RestrictedFunctions.mysql_mysqli_errno -- wpdb gives the text only.
	}

	/**
	 * @param string $name Name of a table.
	 * @return string As it stands in a statement.
	 */
	public static function quoted( $name ) {
		return '`' . str_replace( '`', '``', $name ) . '`';
	}
}
