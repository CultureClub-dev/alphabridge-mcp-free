<?php
/**
 * The database as AB_MCP_Site_Address_Journal reads it: two queries, the
 * value of an option's row by its name and the count of rows of that name, answered from the options of the
 * bootstrap, or from rows set here where the row differs from what
 * get_option() returns (a filter on the option, a row a hook writes back).
 * Any other query is answered as MySQL answers a query it cannot run: no
 * value and last_error set, which the class reads as a failed lookup. So a
 * query that names another column, table or option does not pass here.
 * The lock for changes takes its row in the five commands of
 * AB_MCP_Change_Lock::claim(), answered by tests/standalone-lib/support/
 * lock-rows.php over the same rows; each goes into $GLOBALS['ab_test_lock_log']
 * by its form, and the hooks of a test run at two of them (lock()).
 *
 * @package AlphaBridge_MCP
 */

require_once __DIR__ . '/standalone-lib/support/lock-rows.php';

/**
 * The $wpdb of the journal's tests.
 */
final class AbTestJournalWpdb {
	public $options    = 'wp_options';
	public $last_error = '';
	public $insert_id  = 0;
	/** @var object[] The rows the lock read or claim() found again (AB_Test_Lock_Rows::answer()). */
	public $last_result = array();
	/** @var string[] Every query, in order. */
	public $queries = array();
	/** @var array<string,string|null> Name => the row's value (null: no row), where it differs from get_option(). */
	public $rows = array();
	/** @var string[] Names whose lookup fails as a broken table answers. */
	public $fail = array();
	/** @var string[] Names whose count (only) fails so. */
	public $fail_count = array();
	/** @var bool Whether the row of another request was set before the first reading (ab_test_lock_free false); once only. */
	private $other_set = false;

	public function db_version() {
		return '8.0.36';
	}

	public function prepare( $query, ...$args ) {
		// %s quoted and escaped, %d a whole number (claim() asks with both).
		return AB_Test_Lock_Rows::text( $query, $args );
	}

	public function query( $query ) {
		return $this->lock( $query, 'query' );
	}

	public function get_row( $query ) {
		return $this->lock( $query, 'get_row' );
	}

	/**
	 * A command of claim() on the lock's row, as lock-rows.php answers it.
	 * ab_test_lock_free false: another request takes the lock just before
	 * the first read, once (a fresh row, its value the test set in
	 * ab_test_lock_other); the readings after it find the row as it stands,
	 * this stand-in never sets it again;
	 * ab_test_on_lock: what another request does just before this one is
	 * granted the lock, when claim() finds its row again.
	 *
	 * @param string $query The command.
	 * @param string $how   'query', 'get_row' or 'get_var'.
	 * @return mixed
	 */
	private function lock( $query, $how ) {
		$this->queries[] = (string) $query;
		$found           = AB_Test_Lock_Rows::form( $query, $this->options );
		if ( null !== $found ) {
			$GLOBALS['ab_test_lock_log'][] = $found[0];
			if ( 'row' === $found[0] && false === ( $GLOBALS['ab_test_lock_free'] ?? true ) && ! $this->other_set ) {
				$this->other_set = true;
				$this->put( $found[1][0], (string) $GLOBALS['ab_test_lock_other'] );
			}
			if ( 'id' === $found[0] && is_callable( $GLOBALS['ab_test_on_lock'] ?? null ) ) {
				( $GLOBALS['ab_test_on_lock'] )();
			}
		}
		return AB_Test_Lock_Rows::answer(
			$this,
			$query,
			$how,
			function ( $name ) {
				if ( array_key_exists( $name, $this->rows ) ) {
					return $this->rows[ $name ];
				}
				if ( ! array_key_exists( $name, $GLOBALS['ab_test_options'] ) ) {
					return null;
				}
				$value = $GLOBALS['ab_test_options'][ $name ];
				return is_array( $value ) || is_object( $value ) ? serialize( $value ) : (string) $value;
			},
			function ( $name, $value ) {
				$this->put( $name, $value );
			}
		);
	}

	/** A row written or deleted (null): in rows where the test set it there, else in the options. */
	private function put( $name, $value ) {
		if ( array_key_exists( $name, $this->rows ) ) {
			$this->rows[ $name ] = $value;
		} elseif ( null === $value ) {
			unset( $GLOBALS['ab_test_options'][ $name ] );
		} else {
			$GLOBALS['ab_test_options'][ $name ] = $value;
		}
	}

	public function get_var( $query ) {
		if ( null !== AB_Test_Lock_Rows::form( $query, $this->options ) ) {
			return $this->lock( $query, 'get_var' );
		}
		$this->queries[]  = (string) $query;
		$this->last_error = '';
		$count            = false;
		if ( preg_match( "/^SELECT COUNT\\(\\*\\) FROM wp_options WHERE option_name = '((?:[^'\\\\]|\\\\.)*)'$/", (string) $query, $m ) ) {
			$count = true;
		} elseif ( ! preg_match( "/^SELECT option_value FROM wp_options WHERE option_name = '((?:[^'\\\\]|\\\\.)*)' LIMIT 1$/", (string) $query, $m ) ) {
			$this->last_error = 'You have an error in your SQL syntax';
			return null;
		}
		$name = stripslashes( $m[1] );
		if ( in_array( $name, $this->fail, true ) || ( $count && in_array( $name, $this->fail_count, true ) ) ) {
			$this->last_error = "Table 'wp_options' is marked as crashed and should be repaired";
			return null;
		}
		if ( array_key_exists( $name, $this->rows ) ) {
			$value = $this->rows[ $name ];
		} elseif ( array_key_exists( $name, $GLOBALS['ab_test_options'] ) ) {
			$value = $GLOBALS['ab_test_options'][ $name ];
			$value = is_array( $value ) || is_object( $value ) ? serialize( $value ) : (string) $value;
		} else {
			$value = null;
		}
		if ( $count ) {
			return null === $value ? '0' : '1';
		}
		// As wpdb::get_var() answers: an empty value reads as null, the same
		// as no row (class-wpdb.php, '' !== $values[ $x ]).
		return null === $value || '' === $value ? null : $value;
	}
}
