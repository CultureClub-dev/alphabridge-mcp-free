<?php
/**
 * The five commands of AB_MCP_Change_Lock::claim(), the UPDATE of its
 * keep() (part 2b-1) and the DELETE of its release() (part 2b-2) for the
 * stand-ins of
 * $wpdb of the unit tests (part 2a of the lock): AB_Test_Wpdb
 * (activation-guard-test.php and
 * admin-files-test.php, below), AbTestJournalWpdb (site-address-journal-
 * stubs.php) and AB_Test_Lock_Rows_Wpdb (update-harness.php, for update-flow-
 * test.php), each over its own table of options, one implementation for all.
 *
 * A command is known by its whole text as prepare() makes it: the table,
 * the columns and every condition of its WHERE; each condition (name,
 * option_id, value) is evaluated against the rows. Any other text answers
 * as MariaDB answers one it cannot run: false (null for a reading),
 * last_error set. Otherwise as core and MariaDB: the number of rows
 * changed, an INSERT IGNORE 0 where the row stands and else 1 with a new
 * option_id, last_error '' after each.
 *
 * Not as MariaDB: names and values compare byte for byte (its collation of
 * wp_options ignores case and trailing blanks; the lock writes digits and
 * a point, and every command of the lock compares the value as bytes, CAST
 * AS BINARY, as here); a row gets its option_id when a command first sees it and
 * keeps it while it stands, so a row the option functions of a harness
 * delete and write again between two commands keeps its option_id. What
 * claim() decides on the rows is proved against MariaDB in
 * tests/integration/ChangeLockTest.php.
 *
 * @package AlphaBridge_MCP
 */

/**
 * The commands, over a table of name => value.
 */
final class AB_Test_Lock_Rows {

	/** The seven forms: the table @T@, a quoted value @Q@, an option_id @D@ (each value a group). */
	const FORMS = array(
		'row'    => 'SELECT option_id, option_value FROM `@T@` WHERE option_name = @Q@ LIMIT 1',
		'over'   => 'DELETE FROM `@T@` WHERE option_name = @Q@ AND option_id = @D@ AND CAST(option_value AS BINARY) = CAST(@Q@ AS BINARY)',
		'insert' => 'INSERT IGNORE INTO `@T@` ( `option_name`, `option_value`, `autoload` ) VALUES ( @Q@, @Q@, \'off\' )',
		'id'     => 'SELECT option_id FROM `@T@` WHERE option_name = @Q@ AND CAST(option_value AS BINARY) = CAST(@Q@ AS BINARY) LIMIT 1',
		'clean'  => 'DELETE FROM `@T@` WHERE option_name = @Q@ AND CAST(option_value AS BINARY) = CAST(@Q@ AS BINARY)',
		'keep'   => 'UPDATE `@T@` SET option_value = @Q@ WHERE option_name = @Q@ AND option_id = @D@ AND CAST(option_value AS BINARY) = CAST(@Q@ AS BINARY)',
		'release' => 'DELETE FROM `@T@` WHERE option_name = @Q@ AND option_id = @D@ AND CAST(option_value AS BINARY) = CAST(@Q@ AS BINARY)',
	);

	/** @var array<string,int> The option_id of each row a command saw. */
	private static $ids = array();

	/** @var int The last option_id given. */
	private static $last = 1000;

	/**
	 * The text prepare() makes: %s quoted and escaped, %d a whole number.
	 *
	 * @param string $sql  With placeholders.
	 * @param array  $args Their values, in order.
	 * @return string
	 */
	public static function text( $sql, array $args ) {
		return (string) preg_replace_callback(
			'/%[sd]/',
			static function ( $m ) use ( &$args ) {
				$arg = array_shift( $args );
				return '%d' === $m[0] ? (string) (int) $arg : "'" . addslashes( (string) $arg ) . "'";
			},
			(string) $sql
		);
	}

	/**
	 * Whether a command names the lock's row (AB_MCP_Change_Lock::OPTION).
	 * The UPDATE of a step asked for the own row (Run update_step()) names
	 * it too, but Run sends it through query(), not get_var(): not here.
	 *
	 * @param mixed $q The text, or array( text with placeholders, values ).
	 * @return bool
	 */
	public static function names_lock( $q ) {
		$sql = is_array( $q ) ? self::text( $q[0], $q[1] ) : (string) $q;
		return false !== strpos( $sql, AB_MCP_Change_Lock::OPTION );
	}

	/**
	 * The form of a command and its values, or null for any other text.
	 * over and release are one text (claim() byte for byte): where a
	 * command matches both, the method of AB_MCP_Change_Lock that sends it
	 * decides (sender()), so that each reading of one command gives one form.
	 *
	 * @param mixed  $q     The text, or array( text with placeholders, values ) as a prepare() of a harness gives it.
	 * @param string $table The table of the stand-in.
	 * @return array|null array( form, values ).
	 */
	public static function form( $q, $table ) {
		$sql   = is_array( $q ) ? self::text( $q[0], $q[1] ) : (string) $q;
		$found = null;
		foreach ( self::FORMS as $form => $pattern ) {
			$re = '/^' . strtr( preg_quote( $pattern, '/' ), array( '@T@' => preg_quote( $table, '/' ), '@Q@' => "'((?:[^'\\\\]|\\\\.)*)'", '@D@' => '(\d+)' ) ) . '$/D';
			if ( 1 === preg_match( $re, $sql, $m ) ) {
				if ( null !== $found ) {
					return array( self::sender(), $found[1] );
				}
				$found = array( $form, array_map( 'stripslashes', array_slice( $m, 1 ) ) );
			}
		}
		return $found;
	}

	/**
	 * Which of over and release the DELETE both match is: the first frame of
	 * AB_MCP_Change_Lock with claim or release decides, claim over and
	 * release release; release without one.
	 *
	 * @return string
	 */
	private static function sender() {
		foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $frame ) {
			if ( 'AB_MCP_Change_Lock' === ( $frame['class'] ?? '' ) && in_array( $frame['function'], array( 'claim', 'release' ), true ) ) {
				return 'claim' === $frame['function'] ? 'over' : 'release';
			}
		}
		return 'release';
	}

	/**
	 * Answer a command on the rows.
	 *
	 * @param object   $db    The stand-in: its last_error and insert_id are set, its last_result emptied at each command that is not empty (A9) and filled where the lock reads its row (row()) or claim() finds it again (through query(), as core keeps its rows); an empty command through query() leaves last_error and last_result as they were.
	 * @param mixed    $q     The command (form()).
	 * @param string   $how   'query', 'get_row' or 'get_var': how $wpdb was asked.
	 * @param callable $read  function( string $name ): ?string, the stored value or null.
	 * @param callable $write function( string $name, ?string $value ), null deletes.
	 * @return mixed As wpdb answers.
	 */
	public static function answer( $db, $q, $how, callable $read, callable $write ) {
		$found = self::form( $q, (string) $db->options );
		$asked = array(
			'row'    => 'query',
			'id'     => 'query',
			'over'   => 'query',
			'insert' => 'query',
			'clean'  => 'query',
			'keep'   => 'query',
			'release' => 'query',
		);
		if ( 'query' === $how && ! $q ) {
			// An empty command ends in wpdb::query() before flush(): false, and last_error and last_result stay as they were.
			return false;
		}
		$db->last_error = '';
		// Each command it answers ran after flush(), as wpdb::query() runs one that is not empty: the rows of the one before go (A9).
		$db->last_result = array();
		if ( null === $found || $asked[ $found[0] ] !== $how ) {
			$db->last_error = 'You have an error in your SQL syntax';
			return 'query' === $how ? false : null;
		}
		list( $form, $v ) = $found;
		if ( 'keep' === $form ) {
			// The new value last: name, option_id and value as in over.
			$v[] = array_shift( $v );
		}
		$value            = $read( $v[0] );
		$id               = null === $value ? null : ( self::$ids[ $v[0] ] ?? ( self::$ids[ $v[0] ] = ++self::$last ) );
		if ( null === $value ) {
			unset( self::$ids[ $v[0] ] );
		}
		switch ( $form ) {
			case 'row':
				// The row read, in last_result (through query(), as core keeps its rows).
				$db->last_result = null === $value ? array() : array( (object) array(
					'option_id'    => (string) $id,
					'option_value' => $value,
				) );
				return count( $db->last_result );
			case 'id':
				// The count of the rows found, each in last_result.
				$db->last_result = null !== $value && $value === $v[1] ? array( (object) array( 'option_id' => (string) $id ) ) : array();
				return count( $db->last_result );
			case 'insert':
				if ( null !== $value ) {
					$db->insert_id = 0;
					return 0;
				}
				$write( $v[0], $v[1] );
				self::$ids[ $v[0] ] = ++self::$last;
				$db->insert_id      = self::$last;
				return 1;
		}
		// over, keep and release: name, option_id and value; clean: name and value.
		$hit = null !== $value && ( 'clean' === $form ? $value === $v[1] : (string) $id === $v[1] && $value === $v[2] );
		if ( $hit && 'keep' === $form ) {
			// Written in place: the row keeps its option_id.
			$write( $v[0], $v[3] );
		} elseif ( $hit ) {
			$write( $v[0], null );
			unset( self::$ids[ $v[0] ] );
		}
		return $hit ? 1 : 0;
	}
}

/**
 * The $wpdb of a harness that has none, over $GLOBALS['ab_opts'] of
 * update-harness.php: the seven commands, each with an event wpdb:<form>
 * and the blog it ran on.
 */
class AB_Test_Lock_Rows_Wpdb {
	public $options    = 'wp_options';
	public $last_error = '';
	public $insert_id  = 0;
	/** @var object[] The rows the lock read or claim() found again (AB_Test_Lock_Rows::answer()). */
	public $last_result = array();

	public function prepare( $sql, ...$args ) {
		return AB_Test_Lock_Rows::text( $sql, $args );
	}

	public function query( $q ) {
		return $this->lock_rows( $q, 'query' );
	}

	public function get_row( $q ) {
		return $this->lock_rows( $q, 'get_row' );
	}

	public function get_var( $q ) {
		return $this->lock_rows( $q, 'get_var' );
	}

	/**
	 * @param mixed  $q   Command.
	 * @param string $how How asked.
	 * @return mixed
	 */
	protected function lock_rows( $q, $how ) {
		$found = AB_Test_Lock_Rows::form( $q, $this->options );
		ab_event( 'wpdb:' . ( null === $found ? 'other' : $found[0] ) . ':' . $GLOBALS['ab_blog'] );
		return AB_Test_Lock_Rows::answer(
			$this,
			$q,
			$how,
			static function ( $name ) {
				if ( ! array_key_exists( $name, $GLOBALS['ab_opts'] ) ) {
					return null;
				}
				$v = $GLOBALS['ab_opts'][ $name ];
				return ( is_array( $v ) || is_object( $v ) ) ? serialize( $v ) : (string) $v;
			},
			static function ( $name, $value ) {
				if ( null === $value ) {
					unset( $GLOBALS['ab_opts'][ $name ] );
				} else {
					$GLOBALS['ab_opts'][ $name ] = $value;
				}
			}
		);
	}
}

/**
 * The $wpdb of activation-guard-test.php and of admin-files-test.php (moved
 * here from the first for the second): the table as it is now, as the
 * database answers, over
 * $GLOBALS['ab_opts'] of update-harness.php: the stored text, or null. The
 * harness keeps network options in the same table. The lock's row only
 * through the seven commands of AB_Test_Lock_Rows_Wpdb: any other command that
 * names it answers as one the database cannot run; the answers below hold
 * for other options only.
 */
class AB_Test_Wpdb extends AB_Test_Lock_Rows_Wpdb {
	public $sitemeta = 'wp_sitemeta';
	public function prepare( $sql, ...$args ) { return array( $sql, $args ); }
	public function get_var( $q ) {
		if ( AB_Test_Lock_Rows::names_lock( $q ) ) { return $this->lock_rows( $q, 'get_var' ); }
		$name = (string) $q[1][0];
		if ( ! array_key_exists( $name, $GLOBALS['ab_opts'] ) ) { return null; }
		// The autoload column: as set here, else what add_option() gives a new row.
		if ( 0 === strpos( (string) $q[0], 'SELECT autoload' ) ) {
			return isset( $GLOBALS['ab_autoload'][ $name ] ) ? $GLOBALS['ab_autoload'][ $name ] : 'auto';
		}
		$v = $GLOBALS['ab_opts'][ $name ];
		return ( is_array( $v ) || is_object( $v ) ) ? serialize( $v ) : (string) $v;
	}
	/* A write past the option functions: the table only, this request's copy stays. */
	public function update( $table, $data, $where ) {
		$name = (string) ( $where['option_name'] ?? $where['meta_key'] );
		if ( AB_MCP_Change_Lock::OPTION === $name ) {
			$this->last_error = 'You have an error in your SQL syntax';
			return false;
		}
		if ( array( 'autoload' ) === array_keys( $data ) ) {
			$GLOBALS['ab_autoload'][ $name ] = (string) $data['autoload'];
			ab_event( 'wpdb_autoload:' . $name . ':' . $data['autoload'] );
			return 1;
		}
		$v    = (string) ( $data['option_value'] ?? $data['meta_value'] );
		$GLOBALS['ab_opts'][ $name ] = maybe_unserialize( $v );
		ab_event( 'wpdb_update:' . $table . ':' . $name );
		return 1;
	}
}
