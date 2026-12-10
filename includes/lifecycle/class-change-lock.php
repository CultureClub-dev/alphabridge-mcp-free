<?php
/**
 * One change of the code this site runs at a time: activations, deploys into
 * active code, updates, and writes and undos of a PHP file the site runs
 * (AB_MCP_Own_Files) or of a PHP snippet (AB_MCP_Tools_Php_Snippets,
 * AB_MCP_Undo_Restore) through AlphaBridge, one after the other.
 *
 * Each of them notes the state before, switches or writes, sends test
 * requests and puts the noted state back where the site does worse. Two of
 * them at the same time get in each other's way: the second notes the first
 * one's change as "before", the test requests of one see the error of the
 * other, and the way back of one undoes the other's change, which its answer
 * had already reported as done (Codex, 06.10.2026: two theme activations).
 * Updates have run one at a time since 4.7.1 under core's lock for its
 * background updates (AB_MCP_Update_Guard); an update takes this lock as
 * well once it holds that one, and an activation or a deploy does not start
 * while the note of an update through AlphaBridge is fresh.
 *
 * The lock is a row of the options table, on the main site of a network as
 * the update lock (its sites share the code). This class takes it in its own
 * commands, aged by core's rule (claim(): an INSERT IGNORE of the seconds
 * and the id of the request, found again by that value), so two requests
 * cannot both take it. A request that ends while holding it tries the
 * release at the shutdown of PHP (release_all()); where that does not run or
 * does not free the row, the row stays behind, and after TIMEOUT seconds the
 * next one takes it over. A holder that runs long can keep its row fresh
 * between its operations (touch(), at most every HEARTBEAT seconds); one
 * that goes longer than TIMEOUT seconds without a refresh can lose its row
 * the same way while it still runs. Taken again in one request, it nests.
 * Writes guarded by proof() succeed only on the own row; they do not prove
 * that no call of Pro worked beside it.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/class-store-inputs.php';

/**
 * Class AB_MCP_Change_Lock
 */
class AB_MCP_Change_Lock {

	/**
	 * The option of the lock's row, named as core names its locks: its name and '.lock'. Written out
	 * whole, as the uninstall routine removes it under this name.
	 */
	const OPTION = 'ab_mcp_pro_code_change.lock';

	/**
	 * Seconds after which a lock left behind is taken over: the STALE of the
	 * update guard. An activation with its test requests stays within the
	 * guards' budget of 45 s; a ZIP deploy may take longer and keeps the lock
	 * fresh while it runs (touch()).
	 */
	const TIMEOUT = 600;

	/**
	 * Seconds between two refreshes of a held lock (touch()): well within
	 * TIMEOUT, rare enough not to write the option at every file.
	 */
	const HEARTBEAT = 60;

	/** @var int How often this request holds the lock. */
	private static $depth = 0;

	/** @var int When this request last tried to write the lock's time (touch() counts every try). */
	private static $touched = 0;

	/** @var array|null The row of this request (claim()): its option_id and value. */
	private static $own = null;

	/** @var array|null The pair of this request's row whose release is not confirmed (release(), drop()): its option_id and value. */
	private static $rest = null;

	/** @var string|null The id of this request in the value of its row (stamp()). */
	private static $id = null;

	/** @var bool */
	private static $shutdown_registered = false;

	/**
	 * Take the lock for an activation or a deploy, or say why not.
	 *
	 * @return true|WP_Error
	 */
	public static function take() {
		if ( self::$depth > 0 ) {
			++self::$depth;
			return true;
		}
		$update = self::update_running();
		if ( null !== $update ) {
			return self::update_busy( $update );
		}
		$taken = self::create();
		if ( true !== $taken ) {
			// An update that took it in between has its note by now.
			$update = self::update_running();
			return null !== $update ? self::update_busy( $update ) : $taken;
		}
		return true;
	}

	/**
	 * Take the lock for an update, which holds core's update lock and has
	 * written its note already: an activation or a deploy that runs keeps it
	 * from starting, as it keeps an activation from starting.
	 *
	 * @return true|WP_Error
	 */
	public static function take_for_update() {
		if ( self::$depth > 0 ) {
			++self::$depth;
			return true;
		}
		return self::create();
	}

	/**
	 * Give the lock back (the outermost holder of this request frees it).
	 * Its own state falls before the command, whatever the database answers
	 * (B1 A2): depth 0, own() empty, and its pair the rest until its row is
	 * known as gone. Then drop() deletes the row by its name and that pair
	 * (option_id and value, the value compared byte for byte), so that a row
	 * another request wrote stays (Z4); where the DELETE is not confirmed,
	 * the row read decides, and a DELETE under a row of its own read there
	 * follows once more.
	 *
	 * @return bool true for a holder within another of this request, and for
	 *              the outermost where no row of this call stays: deleted, or
	 *              read as gone or with another option_id, or without core's
	 *              upgrader (no row taken). false where this request held
	 *              none (no command), where the row read carries its option_id
	 *              with a value that is not its own, and where the rest stays
	 *              (its own row read after the second DELETE, or not readable;
	 *              the next take() that reaches claim() and the shutdown give
	 *              it back first, else G-5-41 in includes/sync/GRENZEN-CODE.md).
	 */
	public static function release() {
		if ( self::$depth > 1 ) {
			--self::$depth;
			return true;
		}
		if ( 1 !== self::$depth ) {
			return false;
		}
		// Its own state falls at once, before the command and any call of the cache (B1 A2).
		self::$rest  = self::own();
		self::$depth = 0;
		self::$own   = null;
		if ( null === self::$rest ) {
			// Without core's upgrader create() took no row.
			return true;
		}
		return self::on_main_site( array( __CLASS__, 'drop' ), self::$rest );
	}

	/**
	 * Give the rest back (release(), release_all(), claim()), on the main
	 * site: a DELETE under its pair, at most twice. One row: gone, the rest
	 * empty, true. Any other answer (false or 0 rows) leaves the cache not
	 * known (X3), and the row read decides (row()): none, or another
	 * option_id: the rest empty, true; its option_id with a value that is not
	 * its own (mine()): the rest empty, false; a row of its own (an UPDATE
	 * whose answer was lost wrote it, G-5-41, or the DELETE was not
	 * confirmed): its pair the rest, and a DELETE under it once more, never a
	 * third; not readable: the rest stays, false. Every command and every
	 * write of the rest runs only while the rest is the pair it works on (as
	 * keep() for its own pair; A11): where a call of this request from a hook
	 * (at the switch of the site, the filter query, the cache) settled or
	 * replaced the rest meanwhile, it ends without a further command.
	 *
	 * @param array  $rest  The pair to give back: the rest as its caller read it, before any switch of the site.
	 * @param string $error Set to the error of its last DELETE, or where the reading after it failed with a
	 *                      text of its own, to that one (claim()); '' without one.
	 * @return bool true where the DELETE deleted the row (also where a hook at its cache call left a rest since, G-5-48 in
	 *              includes/sync/GRENZEN-CODE.md), where the row read is gone or has another option_id, or a call within settled it;
	 *              false where the row read has its option_id with a value not its own, where the rest stays (not readable, or
	 *              its own row after the second DELETE), and where a call within left a rest before a DELETE was confirmed.
	 */
	private static function drop( $rest, &$error = '' ) {
		global $wpdb;
		for ( $try = 1; self::$rest === $rest && $try <= 2; ++$try ) {
			$freed = self::sent( $wpdb->prepare( "DELETE FROM `{$wpdb->options}` WHERE option_name = %s AND option_id = %d AND CAST(option_value AS BINARY) = CAST(%s AS BINARY)", self::OPTION, $rest['option_id'], $rest['value'] ), $error );
			if ( 1 === $freed && self::$rest === $rest ) {
				self::$rest = null;
				self::cached( null );
				return true;
			}
			// Not confirmed (false or 0 rows): not known (X3, X4). No reading once the rest is another pair, and no write of it after the reading.
			self::cached( false );
			if ( self::$rest !== $rest ) {
				break;
			}
			$row = self::row( $read );
			if ( self::$rest !== $rest ) {
				break;
			}
			if ( null === $row ) {
				// The text of the reading where it has one, else that of the DELETE.
				$error = '' !== $read ? $read : $error;
				return false;
			}
			if ( ! self::mine( $rest, $row ) ) {
				self::$rest = null;
				return false === $row || $rest['option_id'] !== $row['option_id'];
			}
			$rest       = $row;
			self::$rest = $row;
		}
		return null === self::$rest;
	}

	/**
	 * Give the lock back however often this request took it: for a request
	 * that ends before the holders' own release ran (an exit or a fatal error
	 * of PHP skips finally), once its check at shutdown is done. Held no
	 * more, the rest of a release not confirmed is given back once (drop()).
	 * A transaction of the runs that the request left open is rolled back
	 * first (AB_MCP_Sync_Run::roll_back_left()): a DELETE sent within it
	 * would be taken back with it at the end of the connection, and the row
	 * would stay.
	 */
	public static function release_all() {
		if ( class_exists( 'AB_MCP_Sync_Run', false ) ) {
			AB_MCP_Sync_Run::roll_back_left();
		}
		if ( self::$depth > 1 ) {
			self::$depth = 1;
		}
		if ( 1 === self::$depth ) {
			self::release();
		} elseif ( null !== self::$rest ) {
			self::on_main_site( array( __CLASS__, 'drop' ), self::$rest );
		}
	}

	/**
	 * Does this request hold the lock?
	 *
	 * @return bool
	 */
	public static function held() {
		return self::$depth > 0;
	}

	/**
	 * Keep the lock fresh while this request holds it: its own row written
	 * anew (keep()) where the last try is HEARTBEAT seconds old. Every try
	 * counts, the refused ones too, so a row that is no longer this
	 * request's gets at most one try a HEARTBEAT (X14): its UPDATE and the
	 * reading after 0 rows. A no-op otherwise, so the long loops of a holder
	 * may call it as often as they like.
	 */
	public static function touch() {
		if ( self::$depth < 1 || ( time() - self::$touched ) < self::HEARTBEAT || ! self::upgrader() ) {
			return;
		}
		self::$touched = time();
		self::keep();
	}

	/**
	 * Write this request's own row anew (Z3): an UPDATE under its own pair
	 * (own(): option_id and value, the value compared byte for byte) and the
	 * name of the lock, so that a row that another request wrote is never
	 * written anew for this request. The new value carries the
	 * seconds max( time(), its seconds + 1 ) and the id of this request, so
	 * it always differs from the value it replaces. After 0 rows the row as
	 * it stands decides (row()), never the number: an UPDATE that wpdb sent
	 * again after it ran (error 2006) changes none the second time, and the
	 * new value under its own option_id is its row written anew. An earlier
	 * value of this request there is its row whose answer was lost, and the
	 * reading after it too: that pair is its own, and the new value is
	 * written under it once more, never a third time. Not braked as touch().
	 * The rule holds for its own pair before the call: where the pair taken
	 * over after 0 rows carries later seconds (the clock was set back
	 * meanwhile), the row is written anew with the earlier ones (G-5-37 in
	 * includes/sync/GRENZEN-CODE.md).
	 *
	 * @return bool Whether the row was written anew: false without a row of
	 *              its own (no upgrader, not held; no command), where no row
	 *              is its own (0 rows, and the row read neither its new value
	 *              nor an earlier one of its own, or not readable: it stays
	 *              as it stands), where the try once more is not written,
	 *              where the database refused the command, and where a release
	 *              of this request ended its hold during the command (A9; no
	 *              earlier pair is taken over then). After a false its own
	 *              state (own()) stays as it was, or carries the pair with an
	 *              earlier value of its own it took over, or is empty after
	 *              that release.
	 */
	public static function keep() {
		$own = self::own();
		if ( null === $own ) {
			return false;
		}
		return self::on_main_site(
			static function () use ( $own ) {
				global $wpdb;
				$value = max( time(), (int) self::seconds( $own['value'] ) + 1 ) . '.' . self::$id;
				$kept  = false;
				$row   = $own;
				// Under its own pair, and once more at most under the pair read after 0 rows that carries an earlier value of
				// this request (mine(); X12): an UPDATE whose answer was lost (Z3); only while that pair is still its own (A9).
				for ( $try = 1; $try <= 2 && self::$own === $own && self::mine( $own, $row ); ++$try ) {
					// That pair its own at once, before any call of the cache (as claim(); X2).
					$own       = $row;
					self::$own = $row;
					$kept      = $wpdb->query( $wpdb->prepare( "UPDATE `{$wpdb->options}` SET option_value = %s WHERE option_name = %s AND option_id = %d AND CAST(option_value AS BINARY) = CAST(%s AS BINARY)", $value, self::OPTION, $own['option_id'], $own['value'] ) );
					// 0 rows: sent again after it ran (error 2006), or not its own row; the row as it stands decides (Z3).
					$row = 0 === $kept ? self::row() : null;
					if ( array( 'option_id' => $own['option_id'], 'value' => $value ) === $row ) {
						$kept = 1;
						break;
					}
				}
				if ( 1 !== $kept || self::$own !== $own ) {
					// Not written anew, or no more its own pair after the command (A9): the cache not known (X3).
					self::cached( false );
					return false;
				}
				// Its own at once, before any call of the cache (as claim(); X2).
				self::$own['value'] = $value;
				self::$touched      = time();
				self::cached( $value );
				return true;
			}
		);
	}

	/**
	 * Is $row a row of this request under the option_id of $own (keep(),
	 * drop())? Its value of the form and with the id of stamp(), as seconds()
	 * reads it, whatever its seconds (X12): its own value, the new one of an
	 * UPDATE whose answer was lost, or an earlier one.
	 *
	 * @param array            $own The pair: option_id and value.
	 * @param array|false|null $row The row read (row()).
	 * @return bool
	 */
	private static function mine( $own, $row ) {
		return is_array( $row ) && array( 'option_id' => $own['option_id'], 'value' => self::seconds( $row['value'] ) . '.' . self::$id ) === $row;
	}

	/**
	 * Is $row this request's own row (Z1)? Its option_id and its value as
	 * row() reads them, compared with === only (X12: == compares two strings
	 * of digits as numbers and loses the last digits of the id).
	 *
	 * @param array|false|null $row The row read: array( 'option_id' => int, 'value' => string ).
	 * @return bool False without a row of its own, and for false or null.
	 */
	public static function owns( $row ) {
		$own = self::own();
		return null !== $own && $own === $row;
	}

	/**
	 * The condition that the lock's row carries this request's own pair now,
	 * for the WHERE of a command of its caller (Z1): an EXISTS over the
	 * options table of the main site, prepared, the value compared byte for
	 * byte. On InnoDB LOCK IN SHARE MODE sets a shared lock on the row: the
	 * command waits for a takeover not done, and a takeover waits behind
	 * it, under READ COMMITTED too (S4). The proof needs the options table of the main
	 * site and the table of the command on one server, and the lock does not check
	 * where a table lies: where they lie on different servers, the command can fail
	 * with the error of the database, or its condition reads a table of that name on
	 * the other server, with no row of the lock (no row changed) or an older copy.
	 *
	 * @return string|null The condition; null without a row of its own, never ''.
	 */
	public static function proof() {
		$own = self::own();
		if ( null === $own ) {
			return null;
		}
		return self::on_main_site(
			static function () use ( $own ) {
				global $wpdb;
				return $wpdb->prepare( "EXISTS ( SELECT 1 FROM `{$wpdb->options}` WHERE option_name = %s AND option_id = %d AND CAST(option_value AS BINARY) = CAST(%s AS BINARY) LOCK IN SHARE MODE )", self::OPTION, $own['option_id'], $own['value'] );
			}
		);
	}

	/**
	 * The lock's row taken in this request's own commands, on the main site
	 * (claim()).
	 *
	 * @return true|WP_Error
	 */
	private static function create() {
		// A request that ends while holding it, past every release of its
		// holders, frees it at the end rather than after TIMEOUT: registered
		// before its row can be this request's (B2), so an end anywhere after
		// that frees it too where its DELETE is confirmed or the reading after
		// it settles it (drop()); for a rest that stays, G-5-41 in
		// includes/sync/GRENZEN-CODE.md. It still runs after the shutdown action,
		// registered when WordPress loaded, where the activation check of a
		// request that ended early runs under the lock. The window this
		// leaves (B1; the limit G1): a request that ends between its own
		// INSERT and $depth = 1 in claim() gives nothing back at its shutdown
		// (release_all() finds no depth), and its row <S>.<K> holds the lock
		// until it is taken over at S + TIMEOUT + 1 (T1 case 3).
		if ( ! self::$shutdown_registered ) {
			register_shutdown_function( array( __CLASS__, 'release_all' ) );
			self::$shutdown_registered = true;
		}
		if ( self::upgrader() ) {
			$claimed = self::on_main_site( array( __CLASS__, 'claim' ) );
			if ( true !== $claimed ) {
				return $claimed;
			}
			self::forget_active();
			return true;
		}
		// Without core's upgrader this request takes no row: the class of core is only the condition under which the lock takes one in its own commands.
		// Counted all the same, so that release() pairs with this; a write asked for the own row then answers the lost lock (G-5-33 in includes/sync/GRENZEN-CODE.md).
		self::$depth   = 1;
		self::$touched = time();
		self::forget_active();
		return true;
	}

	/**
	 * Take the lock's row in this request's own commands (Z2), past every
	 * cache and every hook of the option. A row that holds by core's rule
	 * (WP_Upgrader::create_lock(): a value that reads as false never
	 * expires, one younger than TIMEOUT holds, compared as core compares
	 * it, so a value with the id of a call holds one second longer) is
	 * another request's. One that expired goes by its option_id and value
	 * only, so a row written in between stays. Then core's INSERT IGNORE
	 * with this request's value (stamp()), and the row found again under
	 * its name and that value: its option_id and value are this request's
	 * own (own()). That finding alone decides, never the number of rows a
	 * step changed: a DELETE or an INSERT that wpdb sent again after it ran
	 * (error 2006) changes none the second time, and claim() goes on; not
	 * found, held_elsewhere() answers (busy only where a row of the lock is read). A step the database refuses, or a
	 * row that cannot be read or found again (false, with an error text or
	 * without), takes nothing (failed()); the row this request had written
	 * goes again, under its own value only, named as staying only after an
	 * INSERT that changed a row. Its row found again, this request holds the
	 * lock before any further call of the cache or the switch back to its
	 * site (A1). The cache follows each change (cached()); a row not known
	 * is entered there neither as standing nor as missing (A2), and a
	 * refusal for the row of another request leaves it as not known
	 * (held_elsewhere(); the second finding of the class "cache of the
	 * option in claim()", a third means the wrong place). What stays open:
	 * a reader that read before that and enters what it read after it. A
	 * rest of a release not confirmed goes first (drop()); where it stays,
	 * nothing is taken (failed()), never a second holder.
	 *
	 * @return true|WP_Error
	 */
	private static function claim() {
		global $wpdb;
		self::$own = null;
		if ( null !== self::$rest ) {
			self::drop( self::$rest, $error );
			if ( null !== self::$rest ) {
				return self::failed( $error );
			}
		}
		$row = self::row( $error );
		if ( null === $row ) {
			return self::failed( $error );
		}
		if ( false !== $row ) {
			if ( ! $row['value'] || $row['value'] > time() - self::TIMEOUT ) {
				return self::held_elsewhere();
			}
			$gone = self::sent( $wpdb->prepare( "DELETE FROM `{$wpdb->options}` WHERE option_name = %s AND option_id = %d AND CAST(option_value AS BINARY) = CAST(%s AS BINARY)", self::OPTION, $row['option_id'], $row['value'] ), $error );
			// 0 rows: sent again after it ran, or written anew in between; the finding again decides.
			if ( false === $gone ) {
				return self::failed( $error );
			}
			self::cached( false );
		}
		$value = self::stamp();
		$made  = self::sent( $wpdb->prepare( "INSERT IGNORE INTO `{$wpdb->options}` ( `option_name`, `option_value`, `autoload` ) VALUES ( %s, %s, 'off' )", self::OPTION, $value ), $error );
		if ( false === $made ) {
			return self::failed( $error );
		}
		// query() and last_result, not get_var(): false says it could not ask, with an error text or without (N1).
		$found = self::sent( $wpdb->prepare( "SELECT option_id FROM `{$wpdb->options}` WHERE option_name = %s AND CAST(option_value AS BINARY) = CAST(%s AS BINARY) LIMIT 1", self::OPTION, $value ), $error );
		if ( false === $found ) {
			$left = $wpdb->query( $wpdb->prepare( "DELETE FROM `{$wpdb->options}` WHERE option_name = %s AND CAST(option_value AS BINARY) = CAST(%s AS BINARY)", self::OPTION, $value ) );
			self::cached( 1 === $left ? null : false );
			// After 0 rows of its INSERT it is not known whether this call wrote the row.
			return self::failed( $error, false === $left && 1 === $made ? $value : null );
		}
		$id = $wpdb->last_result[0]->option_id ?? null;
		if ( null === $id ) {
			return self::held_elsewhere();
		}
		self::$own = array(
			'option_id' => (int) $id,
			'value'     => $value,
		);
		self::$depth   = 1;
		self::$touched = time();
		self::cached( $value );
		return true;
	}

	/**
	 * The lock's row as the database has it now, past every cache, on the
	 * table of the site this runs on: claim() runs on the main site, and a
	 * caller outside of it switches there itself (lock_row() of the swap of the code in Pro).
	 *
	 * @param string $error Set to the error of this reading, '' without one.
	 * @return array|false|null Its option_id and value; false where there is none; null where it cannot be read (false, with an error text or without; N1), never as none.
	 */
	public static function row( &$error = '' ) {
		global $wpdb;
		// query() and last_result, not get_row(): false says it could not ask, with an error text or without (N1).
		$read = self::sent( $wpdb->prepare( "SELECT option_id, option_value FROM `{$wpdb->options}` WHERE option_name = %s LIMIT 1", self::OPTION ), $error );
		if ( false === $read ) {
			return null;
		}
		$row = $wpdb->last_result[0] ?? null;
		return is_object( $row ) ? array(
			'option_id' => (int) $row->option_id,
			'value'     => (string) $row->option_value,
		) : false;
	}

	/**
	 * A command of the lock sent, and its own error (A5): wpdb answers false
	 * for a command it does not send (an empty one from the filter query) and
	 * leaves last_error as the command before left it, so that text is
	 * emptied first, and nothing else (no flush()). What stays: a hook that
	 * sends a failing command of its own and then gives an empty one, and a
	 * database drop-in with a query() of its own (G-5-46 and G-5-47 in
	 * includes/sync/GRENZEN-CODE.md).
	 *
	 * @param string $sql   The command, prepared.
	 * @param string $error Set to its error, '' without one.
	 * @return int|bool The answer of wpdb::query().
	 */
	private static function sent( $sql, &$error = '' ) {
		global $wpdb;
		$wpdb->last_error = '';
		$answer           = $wpdb->query( $sql );
		$error            = (string) $wpdb->last_error;
		return $answer;
	}

	/**
	 * The row this request holds as its own (Z1): the option_id of its own INSERT and the value it wrote:
	 * claim() finds its row again by name and value and keeps the option_id read there, and the commands after
	 * it (keep(), drop(), proof()) compare name, option_id and value; null where it holds none. Which row is
	 * this request's is decided here; besides it, mine() alone decides, for keep() and drop(), whether a row
	 * read under that option_id carries the id of this request (an earlier or a newer value of its own).
	 *
	 * @return array|null
	 */
	private static function own() {
		return self::$own;
	}

	/**
	 * The value this request writes: the seconds, a point and the id of the
	 * request, 18 digits drawn once, the first not 0 (2.1), as two numbers of
	 * 9 digits whose bounds 32-bit PHP holds too (A1). Core and Pro's lock
	 * write a whole number, so no other writer makes this value.
	 *
	 * @return string
	 */
	private static function stamp() {
		if ( null === self::$id ) {
			self::$id = random_int( 100000000, 999999999 ) . sprintf( '%09d', random_int( 0, 999999999 ) );
		}
		return time() . '.' . self::$id;
	}

	/**
	 * The seconds of a value of the lock's row: those before the point of
	 * a value with the id of a call (stamp()); any other value as it is (a
	 * whole number as core and Pro's lock write it, or what else stands).
	 * For the readers of its time (held_elsewhere(), taken_over_at()).
	 *
	 * @param mixed $value The value of the row, or false without one.
	 * @return mixed
	 */
	public static function seconds( $value ) {
		return is_string( $value ) && 1 === preg_match( '/^(\d{1,12})\.\d{18}\z/', $value, $m ) ? $m[1] : $value;
	}

	/**
	 * The time a row of the lock with $value is taken over at, rounded up
	 * to the full minute, as the messages name it (failed(),
	 * AB_MCP_Sync_Run): S + TIMEOUT + 1 for a value with the id of a call
	 * (stamp()), S + TIMEOUT for a whole number S as core and Pro's lock
	 * write it: its digits, or a PHP int as a persistent object cache gives
	 * back what core's add_option( ..., time() ) put there (A7). The rule
	 * stands here once; claim() decides (T8a). Null for any other value
	 * (false, '', '0', ' 123', text; seconds, as an int or as digits, not
	 * positive, of more than 12 digits, or whose time PHP cannot hold).
	 *
	 * @param mixed $value The value of the row, or false without one.
	 * @return int|null
	 */
	public static function taken_over_at( $value ) {
		$seconds = self::seconds( $value );
		// One second more where seconds() took the part before the point; never for an int, which is itself (A7).
		$more = (int) ( $seconds !== $value );
		// The last seconds whose time PHP holds, of 12 digits at most: no sum below passes PHP_INT_MAX (32-bit PHP; A3).
		$most = min( 999999999999, intdiv( PHP_INT_MAX, 60 ) * 60 - self::TIMEOUT - $more );
		// Its digits, those of an int too, checked by their length and against that bound digit by digit before they are an int.
		$digits = is_int( $seconds ) ? (string) $seconds : $seconds;
		if ( ! is_string( $digits ) || 1 !== preg_match( '/^[1-9]\d{0,11}\z/', $digits ) || strcmp( str_pad( $digits, 12, '0', STR_PAD_LEFT ), str_pad( (string) $most, 12, '0', STR_PAD_LEFT ) ) > 0 ) {
			return null;
		}
		return intdiv( (int) $digits + $more + self::TIMEOUT - 1, 60 ) * 60 + 60;
	}

	/**
	 * The answer where the database refused a command of claim() or the
	 * lock's row could not be read (2.3): not started, the error of the
	 * database in its data; never a holder, as none may be. Where the row
	 * this request had written stays, its removal refused as well, the time
	 * it is taken over at (taken_over_at()).
	 *
	 * @param string      $error The error of the database.
	 * @param string|null $left  The value of this request's row that stays, or null.
	 * @return WP_Error
	 */
	private static function failed( $error, $left = null ) {
		$message = __( 'Not started: the database refused a read or write of AlphaBridge\'s lock for changes of the code this site runs, so whether another request holds it could not be told. Nothing of the site was changed; call again in a moment. If it keeps failing, the database error log names the cause.', 'alphabridge-mcp' );
		if ( null !== $left ) {
			/* translators: %s: time in UTC */
			$message .= ' ' . sprintf( __( 'The row this call wrote for the lock could not be removed either; it holds the lock until it is taken over at %s UTC.', 'alphabridge-mcp' ), gmdate( 'H:i', self::taken_over_at( $left ) ) );
		}
		return new WP_Error( 'ab_mcp_change_failed', $message, array( 'db_error' => (string) $error ) );
	}

	/**
	 * The cache of the option after a command of this class changed its
	 * row, or where a refusal found the row another request's
	 * (held_elsewhere()), as core keeps it (option.php: update_option(),
	 * delete_option()):
	 * not in alloptions (the row is not autoloaded), the value under its
	 * own key and the name out of notoptions; deleted, the key gone and
	 * the name in notoptions. Else get_option() would read what stood
	 * before (core's create_lock(), the readers of its time). Both arrays
	 * are written back whole, as core writes them: alloptions where it holds
	 * the lock's entry, notoptions where its entry of the lock changes. What
	 * another request changed in either for another option in between can be
	 * lost or come back, and a request that writes back its own array later
	 * can do the same to the lock's entry, also for readers after cached()
	 * returned. The checks of the own row in SQL do not depend on the cache.
	 *
	 * @param string|false|null $value The value written, null where deleted, false where the row is not known: neither (get_option() reads the table).
	 */
	private static function cached( $value ) {
		if ( ! function_exists( 'wp_cache_get' ) ) {
			return;
		}
		$all = wp_cache_get( 'alloptions', 'options' );
		if ( is_array( $all ) && isset( $all[ self::OPTION ] ) ) {
			unset( $all[ self::OPTION ] );
			wp_cache_set( 'alloptions', $all, 'options' );
		}
		$not = wp_cache_get( 'notoptions', 'options' );
		$not = is_array( $not ) ? $not : array();
		$was = isset( $not[ self::OPTION ] );
		unset( $not[ self::OPTION ] );
		if ( null === $value ) {
			$not[ self::OPTION ] = true;
			wp_cache_delete( self::OPTION, 'options' );
		} elseif ( false === $value ) {
			wp_cache_delete( self::OPTION, 'options' );
		} else {
			wp_cache_set( self::OPTION, $value, 'options' );
		}
		if ( isset( $not[ self::OPTION ] ) !== $was ) {
			wp_cache_set( 'notoptions', $not, 'options' );
		}
	}

	/**
	 * The answer where claim() takes nothing for a row that is not its own (a row that holds at its first reading, or its own
	 * row not found again), in three exits: where a row of the lock is read then, another request holds it (Leitsatz D; the lead
	 * after the Codex rounds on part 2a of Z8b branch 5): that the lock is
	 * held and who holds it cannot be told, its holders as examples (each a
	 * taker of this lock in the code: AB_MCP_Activation_Guard, the update
	 * guard, AB_MCP_Sync_Run, the swap of the code in Pro, the journal of the site
	 * address), that a request that ended early can have left it, the way and
	 * the rule of TIMEOUT; its time only where its row reads as one (the row
	 * swap.lock of AB_MCP_Store_Inputs::TABLE, of its seconds()). Never which
	 * change holds it, nor that a change of the code or anything else still
	 * runs. The time is that of the row as the table has it now (row()),
	 * read in one call on the main site with the cache of the option left
	 * as not known (cached()): whatever the cache held of the lock before,
	 * at whichever exit of claim(), is gone from there; a reader after this
	 * answer can still meet an entry of the lock that another request writes
	 * back with its whole array, or one it read before (the bound of
	 * cached()). A row that cannot be read then is the refusal of the
	 * database (failed()); where none is read, no row holds the lock now and
	 * this call's try is not confirmed: not started, call again, never busy
	 * (A15; true at both callers in claim(), before stamp() and after its row was not found again). Neither names a time
	 * or enters anything.
	 *
	 * @return WP_Error
	 */
	private static function held_elsewhere() {
		$row = self::on_main_site(
			static function () use ( &$error ) {
				self::cached( false );
				return self::row( $error );
			}
		);
		if ( null === $row ) {
			return self::failed( $error );
		}
		if ( false === $row ) {
			return new WP_Error( 'ab_mcp_change_failed', __( 'Not started: AlphaBridge\'s lock for changes of the code this site runs could not be taken for this call, and no row of another request holds it now. Nothing of the site was changed; call again in a moment.', 'alphabridge-mcp' ), array( 'db_error' => '' ) );
		}
		$since   = AB_MCP_Store_Inputs::read( 'swap.lock', self::seconds( is_array( $row ) ? $row['value'] : false ) );
		$message = sprintf(
			/* translators: %d: minutes */
			__( 'Not started: AlphaBridge\'s lock for changes of the code this site runs is held, and who holds it cannot be told here. Every change through AlphaBridge that takes this lock waits for it, so that the way back of one cannot undo the other. It is taken, for example, by an activation, an update, a deploy, a swap of a plugin or theme from the staging site, a PHP file or snippet written or undone, a call of wp_site_push on its run (a step, an abort, a reading of its state) and the closing of a journal of the site address; a request that ended early can have left it behind. Nothing was changed; call again in a few minutes. Once its time is %d minutes old, the next call takes it over.', 'alphabridge-mcp' ),
			intdiv( self::TIMEOUT, 60 )
		);
		if ( null !== $since ) {
			/* translators: %s: time in UTC */
			$message .= ' ' . sprintf( __( 'Its time was written at %s UTC.', 'alphabridge-mcp' ), gmdate( 'H:i', $since ) );
		}
		return new WP_Error( 'ab_mcp_change_busy', $message );
	}

	/**
	 * Forget what this request read at its start about what is active: an
	 * activation that held the lock in between may have changed it, and a
	 * holder decides by it what is code the site runs (Codex, 06.10.2026:
	 * active_plugins came from the copy loaded at the start of the request).
	 * The next read comes from the database.
	 */
	private static function forget_active() {
		if ( ! function_exists( 'wp_cache_delete' ) ) {
			return;
		}
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		foreach ( array( 'active_plugins', 'stylesheet', 'template' ) as $name ) {
			wp_cache_delete( $name, 'options' );
		}
		if ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_current_network_id' ) ) {
			wp_cache_delete( get_current_network_id() . ':active_sitewide_plugins', 'site-options' );
		}
	}

	/**
	 * The answer while an update runs.
	 *
	 * @param string $item Plugin or theme being updated.
	 * @return WP_Error
	 */
	private static function update_busy( $item ) {
		return new WP_Error(
			'ab_mcp_change_busy',
			sprintf(
				/* translators: %s: plugin or theme being updated */
				__( 'Not started: an update of %s through AlphaBridge is running on this site. Changes to the code the site runs go one after the other, so that the way back of one cannot undo the other. Nothing was changed; call again when that update has answered.', 'alphabridge-mcp' ),
				$item
			)
		);
	}

	/**
	 * The plugin or theme an update through AlphaBridge is replacing right
	 * now, or null. A note whose last sign of life (its start, the last beat
	 * of a long update, or the end of its lease while WordPress's upgrader
	 * runs, less STALE) is older than the update guard's STALE belongs to a
	 * request that died and does not count.
	 *
	 * @return string|null
	 */
	private static function update_running() {
		if ( ! class_exists( 'AB_MCP_Update_Log' ) ) {
			return null;
		}
		$note = AB_MCP_Update_Log::running();
		if ( ! is_array( $note ) || empty( $note['item'] ) ) {
			return null;
		}
		$stale = class_exists( 'AB_MCP_Update_Guard' ) ? AB_MCP_Update_Guard::STALE : 600;
		$sign  = max( (int) $note['started'], isset( $note['beat'] ) ? (int) $note['beat'] : 0, isset( $note['until'] ) ? (int) $note['until'] - $stale : 0 );
		if ( ( time() - $sign ) >= $stale ) {
			return null;
		}
		return (string) $note['item'];
	}

	/**
	 * Load core's upgrader class for its lock.
	 *
	 * @return bool Whether it is there.
	 */
	private static function upgrader() {
		if ( ! class_exists( 'WP_Upgrader' ) && file_exists( ABSPATH . 'wp-admin/includes/class-wp-upgrader.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		}
		return class_exists( 'WP_Upgrader' ) && method_exists( 'WP_Upgrader', 'create_lock' );
	}

	/**
	 * Call on the main site of a network, like the update lock.
	 *
	 * @param callable $fn      What to call.
	 * @param mixed    ...$args Its arguments.
	 * @return mixed
	 */
	private static function on_main_site( $fn, ...$args ) {
		$switch = function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'is_main_site' ) && ! is_main_site();
		if ( $switch ) {
			switch_to_blog( get_main_site_id() );
		}
		try {
			return call_user_func_array( $fn, $args );
		} finally {
			if ( $switch ) {
				restore_current_blog();
			}
		}
	}
}
