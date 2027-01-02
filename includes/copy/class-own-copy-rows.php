<?php
/**
 * The rows of a staging copy this site makes of itself (AB_MCP_Own_Copy, step
 * rows): afterwards every table of the copy holds what that of this site
 * holds, byte for byte, but for the address, the folder and the prefix, which
 * are its own (AB_MCP_Own_Copy_Values), and without what belongs to this site
 * alone (AB_MCP_Own_Copy_Left). This site is only read, by plain SELECTs
 * without a lock; what is written, AB_MCP_Own_Copy_Db writes.
 *
 * Table by table in the order of their names, and in each window by window:
 * first the sizes of the next ROWS rows, then as many of them as WINDOW bytes
 * hold, at least one. A piece ends after WINDOW bytes, or with the time. What
 * stays away never stops the copy: its size does not count, of its values only
 * the one that tells is read, and a table of which no row goes is not read.
 *
 * WHERE A WINDOW BEGINS: after the last key of the one before, where the
 * table has a unique key that orders its rows (key()). Else by the number of
 * the rows before it: where this site adds or removes rows in between, one of
 * such a table can be missing or there twice.
 *
 * REPEATED PIECES: a row that is there goes for the same one (REPLACE) where
 * the table has a unique key without NULL. Else the rows of the copy are
 * counted, and where they are not as many as the order says, the table begins
 * anew: it is removed, made and filled again. So does one whose columns or
 * keys are not those of this site (any more). That it will is stored first
 * (again), as a request can end between removing and making.
 *
 * The copy is no single moment of this site: what is written here while it
 * is copied may be in it or not. A table that came to this site after those
 * of the copy were made stays away.
 *
 * at: after (the name in the copy of the last table that is done), table (the
 * one of this site it stands in, where it does), here (where it stands there:
 * as, what the table was like; rows and bytes; key, in hex; count, for a
 * table without a key), rows (read, of all tables) and bytes (of those that
 * went), left (how many of these rows stayed away), changed (how many values
 * say something else in the copy), and, each with count (the values)
 * and table (the first one): kept, where one stayed that has the address or
 * the folder of this site (AB_MCP_Own_Copy_Values), and replaced, where a text
 * had bytes its character set does not know (mended()). Done, it holds the
 * last six.
 *
 * What stops the order; with the first three the whole copy goes at once,
 * before the order is stored, and where it did not, stands is that code: the
 * next request goes on removing it, never with the rows
 * (AB_MCP_Own_Copy_Db::going()):
 *
 *  - write: the database does not take a row (table, and error, its number);
 *  - row_big: a row is larger than what it takes at once (table, size);
 *  - disk: less is free than the reserve of the check;
 *  - create, drop: a table that begins anew does not go or come (table,
 *    error);
 *  - two_addresses: the rows home and siteurl name two by now;
 *  - not_ours, lost, outside: as AB_MCP_Own_Copy_Db says; unread: a table
 *    does not read (table), or those two rows do not.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-own-copy-check.php';
require_once __DIR__ . '/class-own-copy-db.php';
require_once __DIR__ . '/class-own-copy-left.php';
require_once __DIR__ . '/class-own-copy-tables.php';
require_once __DIR__ . '/class-own-copy-values.php';

/**
 * Class AB_MCP_Own_Copy_Rows
 */
final class AB_MCP_Own_Copy_Rows {

	/** Bytes of rows held at once, unless a single one has more. */
	const WINDOW = 4194304;

	/** Rows in a window at most. */
	const ROWS = 2000;

	/** Bytes counted for each value beside those of a text: what holds it takes them. */
	const VALUE = 16;

	/** What is counted of the rows and their values. */
	const COUNTS = array( 'left', 'changed', 'kept', 'replaced' );

	/** Bytes of names of rows that stay away in one statement, in hex; less where the database takes less. */
	const NAMES = 262144;

	/** A column that holds more than this is not read of a row that stays away. */
	const SHORT = 255;

	/** The types of a number. */
	const NUMBERS = array( 'tinyint', 'smallint', 'mediumint', 'int', 'bigint', 'decimal' );

	/** The types of a number that is read with all its digits only as a product. */
	const FLOATS = array( 'float', 'double' );

	/** The types of a time. */
	const TIMES = array( 'date', 'datetime', 'timestamp', 'time', 'year' );

	/** The types of text and bytes that are in the order they compare in; an ENUM, say, is ordered by its numbers. */
	const STRINGS = array( 'char', 'varchar', 'binary', 'varbinary' );

	/** What of information_schema says how a table is made. */
	const COLUMN = array( 'COLUMN_NAME', 'DATA_TYPE', 'COLUMN_TYPE', 'CHARACTER_MAXIMUM_LENGTH', 'CHARACTER_SET_NAME', 'COLLATION_NAME', 'IS_NULLABLE', 'COLUMN_DEFAULT', 'EXTRA', 'GENERATION_EXPRESSION' );
	const KEY    = array( 'INDEX_NAME', 'NON_UNIQUE', 'SEQ_IN_INDEX', 'COLUMN_NAME', 'SUB_PART', 'NULLABLE' );

	/** @var AB_MCP_Own_Copy_Db The one place that writes. */
	private $db;

	/** @var AB_MCP_Own_Copy_Left What stays away. */
	private $left;

	/** @var AB_MCP_Own_Copy_Values What a value says in the copy. */
	private $values;

	/** @var array Where the order stands. */
	private $at;

	/** @var bool Whether this piece knows already what is in the table it stands in. */
	private $sure = false;

	/**
	 * @param array $order Order.
	 */
	private function __construct( array $order ) {
		$this->db = new AB_MCP_Own_Copy_Db( $order );
		$this->at = array_diff_key( $order['at'], array_flip( array( 'error', 'size', 'stands' ) ) ) + array(
			'after'   => '',
			'rows'    => 0,
			'bytes'   => 0,
			'left'    => 0,
			'changed' => 0,
		);
	}

	/**
	 * The worker (AB_MCP_Own_Copy).
	 *
	 * @param array $order Order.
	 * @param float $until When the time of the request is used up.
	 * @return array{done:bool,at:array,code:string}
	 */
	public static function run( array $order, float $until ): array {
		$rows    = new self( $order );
		$owns    = $rows->db->owns();
		$all     = AB_MCP_Own_Copy_Check::all_tables();
		$address = AB_MCP_Own_Copy_Check::address();
		if ( null === $owns || null === $all || null === $address ) {
			return $rows->said( 'unread' );
		}
		if ( ! $owns ) {
			return $rows->db->going()
				? $rows->ends( (string) ( $order['at']['stands'] ?? 'write' ), array_intersect_key( $order['at'], array_flip( array( 'error', 'size' ) ) ) )
				: $rows->said( 'not_ours' );
		}
		if ( '' === $address ) {
			return $rows->said( 'two_addresses' );
		}
		if ( AB_MCP_Own_Copy_Check::low( $order['figures']['check'] ?? array() ) ) {
			return $rows->ends( 'disk', array() );
		}
		$tables = AB_MCP_Own_Copy_Tables::names( AB_MCP_Own_Copy_Check::own_tables( $all ), $order['prefix'] );
		ksort( $tables, SORT_STRING );
		$site         = self::site( $address );
		$rows->left   = new AB_MCP_Own_Copy_Left( $site, $order['name'], $order['prefix'] );
		$rows->values = new AB_MCP_Own_Copy_Values( $site, $order['name'], $order['prefix'] );
		return AB_MCP_Own_Copy_Db::as_stored(
			static function () use ( $rows, $tables, $all, $until ) {
				return $rows->tables( $tables, array_column( $all, 'name' ), $until );
			}
		) ?? $rows->said( 'unread' );
	}

	/**
	 * What this site is called in its values.
	 *
	 * @param string $address The address of this site.
	 * @return array As AB_MCP_Own_Copy_Values and AB_MCP_Own_Copy_Left take it.
	 */
	private static function site( $address ) {
		global $wpdb;
		return array(
			'address'  => $address,
			'folders'  => array_unique( array( untrailingslashit( ABSPATH ), (string) realpath( ABSPATH ) ) ),
			'prefix'   => $wpdb->prefix,
			'options'  => $wpdb->options,
			'usermeta' => $wpdb->usermeta,
			'users'    => $wpdb->users,
			'legacy'   => (bool) AB_MCP_Settings::get( AB_MCP_Settings::KEY_LEGACY_SWITCHES, false ),
		);
	}

	/**
	 * One piece.
	 *
	 * @param array<string,array> $tables The tables of this site by their names in the copy, in order.
	 * @param string[]            $there  The names of all tables.
	 * @param float               $until  When the time is used up.
	 * @return array{done:bool,at:array,code:string}
	 */
	private function tables( array $tables, array $there, $until ) {
		$full = $this->at['bytes'] + self::WINDOW;
		foreach ( $tables as $copy => $table ) {
			if ( strcmp( $copy, $this->at['after'] ) <= 0 || $this->left->whole( $table['name'] ) ) {
				continue;
			}
			if ( ( $this->at['table'] ?? '' ) !== $table['name'] ) {
				if ( ! in_array( $copy, $there, true ) ) {
					continue;
				}
				$this->at['table'] = $table['name'];
				$this->at['here']  = array();
				$this->sure        = false;
			}
			do {
				$code = $this->window( $table['name'], $copy );
				if ( '' !== $code ) {
					return $this->stops( $code );
				}
				$goes_on = isset( $this->at['table'] );
				if ( isset( $this->at['here']['again'] ) || $this->at['bytes'] >= $full || microtime( true ) >= $until ) {
					return $this->said( $goes_on ? $this->counted( $copy ) : '' );
				}
			} while ( $goes_on );
		}
		return array(
			'done' => true,
			'at'   => array_diff_key( $this->at, array_flip( array( 'after', 'table', 'here' ) ) ),
			'code' => '',
		);
	}

	/**
	 * @param string $code Code, '' to go on.
	 * @param array  $more What is said with it.
	 * @return array{done:bool,at:array,code:string}
	 */
	private function said( $code, array $more = array() ) {
		return array(
			'done' => false,
			'at'   => $more + $this->at,
			'code' => $code,
		);
	}

	/**
	 * @param string $code What stopped a window.
	 * @return array{done:bool,at:array,code:string}
	 */
	private function stops( $code ) {
		// The table is the one the order stands in, by its name on this site.
		$more = array_diff_key( $this->db->refused(), array( 'table' => true ) );
		if ( in_array( $code, array( 'write', 'row_big' ), true ) ) {
			return $this->ends( $code, $more );
		}
		return $this->said( $code, in_array( $code, array( 'create', 'drop' ), true ) ? $more : array() );
	}

	/**
	 * There is no copy: everything of it goes, in this request.
	 *
	 * @param string $code Why.
	 * @param array  $more What is said with it.
	 * @return array{done:bool,at:array,code:string}
	 */
	private function ends( $code, array $more ) {
		return $this->said( $code, $more + ( '' === $this->db->drop_all() ? array() : array( 'stands' => $code ) ) );
	}

	/* --------------------------------------------------------- one window */

	/**
	 * Copy the next window of a table, or begin the table, or begin it anew.
	 *
	 * @param string $name The table of this site.
	 * @param string $copy That of the copy.
	 * @return string Code.
	 */
	private function window( $name, $copy ) {
		$form = self::form( $name );
		if ( null === $form ) {
			return 'unread';
		}
		$here = $this->at['here'];
		$as   = md5( (string) wp_json_encode( $form ) );
		// Else a piece that was written and not stored leaves its rows there a second time.
		$keyed = array() !== self::unique( $form['keys'] );
		if ( isset( $here['again'] ) ) {
			$code = $this->db->drop( $copy );
			$code = '' === $code ? $this->db->create( $copy, $name ) : $code;
			if ( '' !== $code ) {
				return $code;
			}
			$here = array();
		} elseif ( ( array() === $here ? self::form( $copy ) !== $form : $here['as'] !== $as )
			|| ( ! $this->sure && ! $keyed && self::rows_in( $copy ) !== ( $here['count'] ?? 0 ) ) ) {
			$this->again();
			return '';
		}
		$this->sure = true;
		$columns    = self::columns( $form );
		$key        = self::key( $form['keys'], $columns );
		$here      += array(
			'as'    => $as,
			'rows'  => 0,
			'bytes' => 0,
		);
		if ( ! $keyed ) {
			$here += array( 'count' => 0 );
		}
		$this->at['here'] = $here;
		return $this->copied( $name, $copy, $columns, $key );
	}

	/**
	 * Read the next window of a table and write it.
	 *
	 * @param string  $name    The table of this site.
	 * @param string  $copy    That of the copy.
	 * @param array[] $columns columns().
	 * @param int[]   $key     key().
	 * @return string Code.
	 */
	private function copied( $name, $copy, array $columns, array $key ) {
		$from = self::from( $name, $columns, $key, $this->at['here'] );
		$tell = $this->left->column( $name );
		$by   = array_search( $tell, array_map( 'strtolower', array_column( $columns, 'name' ) ), true );
		$room = AB_MCP_Own_Copy_Db::room();
		// Without that column nothing would say what stays away.
		if ( null === $room || ( '' !== $tell && false === $by ) ) {
			return 'unread';
		}
		$sizes = self::read( 'SELECT ' . implode( ' + ', array_column( $columns, 'size' ) ) . ' AS size' . ( false === $by ? '' : ', ' . $columns[ $by ]['read'] . ' AS says' ) . $from[0] . self::ROWS . $from[1] );
		if ( null === $sizes ) {
			return 'unread';
		}
		$bytes = 0;
		$count = 0;
		$names = array();
		$long  = 0;
		foreach ( $sizes as $row ) {
			$says = (string) ( $row[1] ?? '' );
			if ( false !== $by && $this->left->stays( $name, $says ) ) {
				if ( ! isset( $names[ $says ] ) ) {
					$names[ $says ] = "X'" . bin2hex( $says ) . "'";
					$long          += strlen( $names[ $says ] ) + 2;
				}
				++$count;
				if ( $long > min( self::NAMES, $room / 4 ) ) {
					break;
				}
				continue;
			}
			$size = (int) $row[0];
			// Longer than this it would come as NULL; in hex it takes twice as much.
			$text = $size - self::VALUE * count( $columns );
			if ( 2 * $text > $room && 0 === $count ) {
				return $this->db->row_big( $copy, $text );
			}
			if ( 2 * $text > $room || ( $bytes > 0 && $bytes + $size > self::WINDOW ) ) {
				break;
			}
			$bytes += $size;
			++$count;
		}
		$rows = 0 === $count ? array() : self::read( 'SELECT ' . self::values_of( $columns, $key, $by, $names ) . $from[0] . $count . $from[1] );
		if ( null === $rows ) {
			return 'unread';
		}
		$got = count( $rows );
		if ( $got > 0 ) {
			$last    = $rows[ $got - 1 ];
			$counted = array_fill_keys( self::COUNTS, 0 );
			foreach ( $rows as $n => $row ) {
				$rows[ $n ] = $this->as_copied( $name, $columns, $row, $counted );
			}
			$rows = array_values( array_filter( $rows ) );
			$code = $this->db->fill( $copy, $columns, $rows );
			if ( 'write' === $code && AB_MCP_Own_Copy_Db::NO_TEXT === $this->db->refused()['error'] ) {
				$counted['replaced'] = self::mended( $columns, $rows );
				$code                = $this->db->fill( $copy, $columns, $rows );
			}
			if ( '' !== $code ) {
				return $code;
			}
			$this->at['here']['key'] = array();
			foreach ( $key as $n ) {
				$this->at['here']['key'][] = bin2hex( $last[ $n ] );
			}
			$this->count_on( compact( 'bytes' ) + array( 'rows' => $got ) + $counted );
		}
		// Fewer than asked for, or none: nothing comes after them. That the sizes were the last ones says nothing, as a row can have come between them since.
		if ( $got < $count || array() === $sizes ) {
			$this->at['after'] = $copy;
			unset( $this->at['table'], $this->at['here'] );
		}
		return '';
	}

	/**
	 * THE ONE PLACE every row goes through between this site and its copy:
	 * whether it goes, without what of it is of this site alone, and what it
	 * says there.
	 *
	 * @param string  $name    Its table, by its name on this site.
	 * @param array[] $columns columns().
	 * @param array   $row     The bytes of each value, or null.
	 * @param array   $count   Counted on (COUNTS).
	 * @return array|null Null where it stays away.
	 */
	private function as_copied( $name, array $columns, array $row, array &$count ) {
		$row = $this->left->row( $name, $columns, $row );
		if ( null !== $row ) {
			$with = $count;
			$row  = $this->values->row( $name, $columns, $row, $with );
			if ( ! $this->left->elsewhere( $name, $columns, $row ) ) {
				$count = $with;
				return $row;
			}
		}
		++$count['left'];
		return null;
	}

	/* ------------------------------------------------------ where it stands */

	/**
	 * @param array<string,int> $more Rows read and bytes copied, and what is
	 *                                counted of them (COUNTS); below zero for
	 *                                a table that begins anew.
	 * @return void
	 */
	private function count_on( array $more ) {
		foreach ( array_filter( $more ) as $what => $count ) {
			$this->at['here'][ $what ] = ( $this->at['here'][ $what ] ?? 0 ) + $count;
			if ( isset( $this->at[ $what ] ) && ! is_array( $this->at[ $what ] ) ) {
				$this->at[ $what ] += $count;
				continue;
			}
			$this->at[ $what ]           = $this->at[ $what ] ?? array(
				'count' => 0,
				'table' => $this->at['table'],
			);
			$this->at[ $what ]['count'] += $count;
			if ( 0 === $this->at[ $what ]['count'] ) {
				unset( $this->at[ $what ] );
			}
		}
	}

	/**
	 * The table begins anew with the next piece; what it had is not counted.
	 *
	 * @return void
	 */
	private function again() {
		$had = array_intersect_key( $this->at['here'], array_flip( array_merge( array( 'rows', 'bytes' ), self::COUNTS ) ) );
		$this->count_on( array_map( static fn( $count ) => -$count, $had ) );
		$this->at['here'] = array( 'again' => true );
	}

	/**
	 * Count the rows of a table without a key, for the next piece.
	 *
	 * @param string $copy The table of the copy.
	 * @return string Code.
	 */
	private function counted( $copy ) {
		if ( ! isset( $this->at['here']['count'] ) ) {
			return '';
		}
		$count = self::rows_in( $copy );
		if ( null === $count ) {
			return 'unread';
		}
		$this->at['here']['count'] = $count;
		return '';
	}

	/* ------------------------------------------------- how a table is made */

	/**
	 * The columns and keys of a table as the database describes them, past
	 * every cache.
	 *
	 * @param string $table Table.
	 * @return array{columns:array[],keys:array[]}|null Null where it does not say.
	 */
	private static function form( $table ) {
		global $wpdb;
		$form = array();
		foreach ( array(
			'columns' => array( 'COLUMNS', self::COLUMN, 'ORDINAL_POSITION' ),
			'keys'    => array( 'STATISTICS', self::KEY, 'INDEX_NAME, SEQ_IN_INDEX' ),
		) as $part => list( $from, $names, $by ) ) {
			// All of its columns: an old server has no GENERATION_EXPRESSION.
			if ( false === $wpdb->query( $wpdb->prepare( "SELECT * FROM information_schema.$from WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s ORDER BY $by", $table ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- what is there now; the names stand above.
				return null;
			}
			$form[ $part ] = array();
			foreach ( $wpdb->last_result as $row ) {
				$row = get_object_vars( $row );
				if ( $table === $row['TABLE_NAME'] ) {
					$form[ $part ][] = array_replace( array_fill_keys( $names, null ), array_intersect_key( $row, array_flip( $names ) ) );
				}
			}
		}
		return array() === $form['columns'] ? null : $form;
	}

	/**
	 * The columns a row is copied with; a generated one makes its value
	 * itself. Where a unique key has the beginning of a column only, that is
	 * the most a value may grow to: two that differ behind it would be one.
	 *
	 * @param array{columns:array[],keys:array[]} $form form().
	 * @return array<int,array{name:string,type:string,charset:string,number:bool,max:string|int|null,size:string,read:string}>
	 *         Each with what AB_MCP_Own_Copy_Db::literal() and
	 *         AB_MCP_Own_Copy_Values::row() ask, and how its size and its
	 *         bytes are read.
	 */
	private static function columns( array $form ) {
		$columns = array();
		$begins  = array();
		foreach ( $form['keys'] as $part ) {
			if ( '0' === (string) $part['NON_UNIQUE'] && null !== $part['SUB_PART'] ) {
				$begins[ $part['COLUMN_NAME'] ] = min( (int) $part['SUB_PART'], $begins[ $part['COLUMN_NAME'] ] ?? PHP_INT_MAX );
			}
		}
		foreach ( $form['columns'] as $column ) {
			if ( '' !== (string) $column['GENERATION_EXPRESSION'] ) {
				continue;
			}
			$type    = strtolower( $column['DATA_TYPE'] );
			$name    = AB_MCP_Own_Copy_Db::quoted( $column['COLUMN_NAME'] );
			$number  = in_array( $type, self::NUMBERS, true );
			$float   = in_array( $type, self::FLOATS, true );
			$short   = $number || $float || in_array( $type, self::TIMES, true );
			$charset = (string) $column['CHARACTER_SET_NAME'];
			// Of a text only this gives the bytes as they are: CAST changes one that is none in its character set.
			$read = '' === $charset ? 'CAST( ' . $name . ( $float ? ' * 1e0' : '' ) . ' AS BINARY )' : "CONVERT( $name USING binary )";
			if ( '' === $charset && ( $short || 'json' === $type ) ) {
				$charset = $short ? 'latin1' : 'utf8mb4';
			}
			$columns[] = array(
				'name'    => $column['COLUMN_NAME'],
				'type'    => $type,
				'charset' => $charset,
				'number'  => $number,
				'max'     => $begins[ $column['COLUMN_NAME'] ] ?? $column['CHARACTER_MAXIMUM_LENGTH'],
				'size'    => self::VALUE . ( $short ? '' : " + IFNULL( LENGTH( $name ), 0 )" ),
				'read'    => $read,
			);
		}
		return $columns;
	}

	/**
	 * The unique keys of a table without a part that can be NULL.
	 *
	 * @param array[] $form The keys of form().
	 * @return array<string,array[]> Their parts by their names, the primary key first.
	 */
	private static function unique( array $form ) {
		$keys = array();
		$null = array();
		foreach ( $form as $part ) {
			if ( '0' === (string) $part['NON_UNIQUE'] ) {
				$keys[ $part['INDEX_NAME'] ][] = $part;
				if ( 'YES' === $part['NULLABLE'] ) {
					$null[ $part['INDEX_NAME'] ] = true;
				}
			}
		}
		$keys = array_diff_key( $keys, $null );
		return array_intersect_key( $keys, array( 'PRIMARY' => true ) ) + $keys;
	}

	/**
	 * The key a table is read by: unique, without NULL, of numbers, times,
	 * text or bytes, and each part the whole column, as the beginnings of two
	 * texts can differ where the texts compare as equal.
	 *
	 * @param array[] $form    The keys of form().
	 * @param array[] $columns columns().
	 * @return int[] The places of its columns; none where no key is so.
	 */
	private static function key( array $form, array $columns ) {
		$places = array_flip( array_column( $columns, 'name' ) );
		foreach ( self::unique( $form ) as $parts ) {
			$key = array();
			foreach ( $parts as $part ) {
				$n = $places[ (string) $part['COLUMN_NAME'] ] ?? null;
				if ( null === $n || null !== $part['SUB_PART'] || ! in_array( $columns[ $n ]['type'], array_merge( self::NUMBERS, self::TIMES, self::STRINGS ), true ) ) {
					continue 2;
				}
				$key[] = $n;
			}
			return $key;
		}
		return array();
	}

	/* ------------------------------------------------------------ reading */

	/**
	 * Where the next window of a table begins, as the end of a SELECT: after
	 * the last key, or after the rows before it.
	 *
	 * @param string  $name    Table.
	 * @param array[] $columns columns().
	 * @param int[]   $key     key().
	 * @param array   $here    Where the order stands in it.
	 * @return string[] What stands before the number of rows, and what after it.
	 */
	private static function from( $name, array $columns, array $key, array $here ) {
		$from = ' FROM ' . AB_MCP_Own_Copy_Db::quoted( $name );
		if ( array() === $key ) {
			// Past every index, so each window has the rows in the same order.
			return array( $from . ' USE INDEX () LIMIT ', ' OFFSET ' . (int) $here['rows'] );
		}
		$names = array();
		$after = '';
		foreach ( array_reverse( $key, true ) as $part => $n ) {
			$is = AB_MCP_Own_Copy_Db::quoted( $columns[ $n ]['name'] );
			array_unshift( $names, $is );
			if ( isset( $here['key'] ) ) {
				$last  = AB_MCP_Own_Copy_Db::literal( $columns[ $n ], (string) hex2bin( $here['key'][ $part ] ) );
				$after = "$is > $last" . ( '' === $after ? '' : " OR ( $is = $last AND ( $after ) )" );
			}
		}
		return array( $from . ( '' === $after ? '' : " WHERE $after" ) . ' ORDER BY ' . implode( ', ', $names ) . ' LIMIT ', '' );
	}

	/**
	 * What is read of each row: its values, and of one that stays away only
	 * the short ones. Which one that is, the statement asks itself, as rows
	 * can come or go on this site since their sizes were read.
	 *
	 * @param array[]   $columns columns().
	 * @param int[]     $key     key().
	 * @param int|false $by      The place of the column that tells.
	 * @param string[]  $names   What it says of those that stay away, as it stands in a statement.
	 * @return string
	 */
	private static function values_of( array $columns, array $key, $by, array $names ) {
		$values = array();
		foreach ( $columns as $n => $column ) {
			$long     = array() !== $names && $n !== $by && ! in_array( $n, $key, true ) && (int) $column['max'] > self::SHORT;
			$values[] = ( $long ? "IF( {$columns[ $by ]['read']} IN ( " . implode( ', ', $names ) . " ), NULL, {$column['read']} )" : $column['read'] ) . " AS v$n";
		}
		return implode( ', ', $values );
	}

	/**
	 * @param string $sql A SELECT.
	 * @return array[]|null Its rows by the places of their values; null where
	 *                      the database does not answer.
	 */
	private static function read( $sql ) {
		global $wpdb;
		$done = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- names are quoted, values are hex (AB_MCP_Own_Copy_Db::literal()).
		$rows = false === $done ? null : array_map( static fn( $row ) => array_values( get_object_vars( $row ) ), $wpdb->last_result );
		$wpdb->flush();
		return $rows;
	}

	/**
	 * @param string $table Table.
	 * @return int|null Null where the database does not answer.
	 */
	private static function rows_in( $table ) {
		$rows = self::read( 'SELECT COUNT(*) FROM ' . AB_MCP_Own_Copy_Db::quoted( $table ) );
		return null === $rows ? null : (int) $rows[0][0];
	}

	/* ------------------------------------------- text that is none any more */

	/**
	 * Change what the database takes for no text, and nothing else: an old
	 * site can have bytes in a column its character set does not know. Each
	 * of them becomes one question mark, so a serialized value keeps its
	 * lengths.
	 *
	 * @param array[] $columns columns().
	 * @param array[] $rows    Rows.
	 * @return int How many values are changed.
	 */
	private static function mended( array $columns, array &$rows ) {
		global $wpdb;
		$changed = 0;
		foreach ( $rows as $r => $row ) {
			foreach ( $columns as $n => $column ) {
				if ( null === $row[ $n ] || '' === $column['charset'] || 1 === preg_match( '/^[\x00-\x7f]*\z/', $row[ $n ] )
					|| ( 'utf8mb4' === $column['charset'] && 1 === preg_match( '//u', $row[ $n ] ) )
					|| false !== $wpdb->query( 'SELECT ' . AB_MCP_Own_Copy_Db::literal( $column, $row[ $n ] ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- a value in hex.
					continue;
				}
				$text = $wpdb->get_var( "SELECT CAST( CONVERT( X'" . bin2hex( $row[ $n ] ) . "' USING {$column['charset']} ) AS BINARY )" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- a value in hex; the character set is the database's own word.
				$text = null !== $text && strlen( $text ) === strlen( $row[ $n ] ) && $text !== $row[ $n ] ? $text : self::marked( $row[ $n ], $column['charset'] );
				if ( false === $wpdb->query( 'SELECT ' . AB_MCP_Own_Copy_Db::literal( $column, $text ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- as above.
					$text = self::marked( $text, $column['charset'], true );
				}
				$rows[ $r ][ $n ] = $text;
				++$changed;
			}
		}
		return $changed;
	}

	/**
	 * The same by hand, for a server that says it another way: every byte
	 * that is in no sign of UTF-8 is a question mark.
	 *
	 * @param string $text    Bytes.
	 * @param string $charset Character set; another than UTF-8 stays.
	 * @param bool   $halves  Whether half a pair of UTF-16 is no sign either:
	 *                        MySQL 8 says so, older ones and MariaDB took it.
	 * @return string
	 */
	public static function marked( $text, $charset, $halves = false ) {
		if ( 0 !== strpos( $charset, 'utf8' ) ) {
			return $text;
		}
		$four = 'utf8mb4' === $charset ? '|\xf0[\x90-\xbf][\x80-\xbf]{2}|[\xf1-\xf3][\x80-\xbf]{3}|\xf4[\x80-\x8f][\x80-\xbf]{2}' : '';
		$three = $halves ? '[\xe1-\xec\xee\xef][\x80-\xbf]{2}|\xed[\x80-\x9f][\x80-\xbf]' : '[\xe1-\xef][\x80-\xbf]{2}';
		return (string) preg_replace( '/(?:[\xc2-\xdf][\x80-\xbf]|\xe0[\xa0-\xbf][\x80-\xbf]|' . $three . $four . ')(*SKIP)(*FAIL)|[\x80-\xff]/', '?', $text );
	}
}
