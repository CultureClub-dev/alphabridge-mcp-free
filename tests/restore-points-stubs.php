<?php
/**
 * The stand-in of the calls of the restore points to the database
 * (AB_MCP_Restore_Points_Calls) for the unit suite, whose stand-ins of
 * $wpdb see no SQL: OPTION as a string in memory, the named locks granted
 * unless a test names one busy, the tables there or not, their engines and
 * the version of the server as a test sets them, the facts of a new point
 * and the counts of the card as a test gives them. What the database does
 * itself is shown in tests/integration (RestorePointsPointsTest).
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

/**
 * Class AbTestRestoreCalls
 */
final class AbTestRestoreCalls {

	/** @var string OPTION as stored; '' for no row. */
	public $row = '';

	/** @var bool Whether OPTION cannot be read. */
	public $unreadable = false;

	/** @var bool Whether OPTION cannot be written. */
	public $unwritable = false;

	/** @var int How many of the next reads of OPTION fail (then it reads again). */
	public $unread_once = 0;

	/** @var string|null The role as a request reads it; null: as AB_MCP_Staging::role() gives it. */
	public $role = null;

	/** @var bool Whether the point lock is held by another connection. */
	public $busy = false;

	/** @var int How often this request holds the point lock right now. */
	public $held = 0;

	/** @var string[] Every lock taken and given, in order. */
	public $locks = array();

	/** @var string[] What is missing of the two tables. */
	public $problems = array();

	/** @var array<string,string> Full name => engine. */
	public $engines = array( 'wp_posts' => 'InnoDB' );

	/** @var string|null What SELECT VERSION() answers. */
	public $version = '11.4.2-MariaDB';

	/** @var array{max_id:int,auto_drafts:int[],later:int[]} What a new point notes. */
	public $facts = array(
		'max_id'      => 0,
		'auto_drafts' => array(),
		'later'       => array(),
	);

	/** @var array<int,int> Changes since each point, by number. */
	public $changed = array();

	/** @var bool Whether those changes cannot be read. */
	public $uncounted = false;

	/** @var string[] What the clean-up was asked. */
	public $cleaned = array();

	/** @var int|null Bytes of the images the marks of the live points name; null: unread. */
	public $bytes = 0;

	/** @var int[]|null Points with an open mark; null: the marks cannot be read. */
	public $open = array();

	/** @var array<int,array[]> The marks of each point (kind, object_id, sha), for the question of «Back to». */
	public $marks = array();

	/** @var array[] Posts made since a point (ID, post_type, post_status). */
	public $made = array();

	/** @var array[] Posts there before a point and changed since (ID), with or without a mark. */
	public $since = array();

	/** @var bool Whether the site keeps a trash (EMPTY_TRASH_DAYS not 0). */
	public $trash = true;

	public function lock( $name, $seconds ) {
		$point = 'point' === $name;
		if ( $point && $this->busy ) {
			$this->locks[] = 'refused ' . $name;
			return false;
		}
		if ( $point ) {
			++$this->held;
		}
		$this->locks[] = 'take ' . $name;
		return true;
	}

	public function unlock( $name ) {
		if ( 'point' === $name ) {
			--$this->held;
		}
		$this->locks[] = 'give ' . $name;
	}

	public function point_lock_name() {
		return 'point';
	}

	public function points_row( $current = false ) {
		if ( $this->unread_once > 0 ) {
			--$this->unread_once;
			return null;
		}
		return $this->unreadable ? null : $this->row;
	}

	public function role() {
		return $this->role ?? AB_MCP_Staging::role();
	}

	public function write_points_row( $value ) {
		if ( $this->unwritable ) {
			return false;
		}
		$this->row = (string) $value;
		return true;
	}

	public function option_lock() {
		return true;
	}

	public function option_unlock() {
	}

	public function in_transaction() {
		return false;
	}

	public function problems() {
		return $this->problems;
	}

	public function table_engines() {
		return $this->engines;
	}

	public function server_version() {
		return $this->version;
	}

	public function post_facts( $time ) {
		return $this->facts;
	}

	public function changes( array $points, array $skip ) {
		if ( $this->uncounted ) {
			return null;
		}
		$out = array();
		foreach ( array_keys( $points ) as $number ) {
			$out[ $number ] = $this->changed[ $number ] ?? 0;
		}
		return $out;
	}

	public function clean_marks( array $numbers, $limit ) {
		$this->cleaned[] = 'marks';
		return 0;
	}

	public function clean_images( $before, $limit ) {
		$this->cleaned[] = 'images';
		return 0;
	}

	public function leftovers() {
		return array(
			'marks'    => 0,
			'unmarked' => 0,
		);
	}

	public function image_bytes( array $numbers ) {
		return $this->bytes;
	}

	public function open_points( array $numbers ) {
		return null === $this->open ? null : array_values( array_intersect( $this->open, $numbers ) );
	}

	public function read_post( $id ) {
		return false;
	}

	public function write_pieces( $sha, array $pieces, $form, $now ) {
		return false;
	}

	public function insert_marks( $kind, $id, array $points, $sha ) {
		return false;
	}

	public function marks_of_point( $number ) {
		return $this->marks[ (int) $number ] ?? array();
	}

	public function present( array $ids ) {
		return array_values( array_map( 'intval', $ids ) );
	}

	public function made_since( array $point, array $skip ) {
		return $this->made;
	}

	public function changed_since( array $point, array $skip ) {
		return $this->since;
	}

	public function has_trash() {
		return $this->trash;
	}

	/**
	 * The stored points, decoded.
	 *
	 * @return array
	 */
	public function state(): array {
		$value = '' === $this->row ? array() : unserialize( $this->row, array( 'allowed_classes' => false ) );
		return is_array( $value ) ? $value : array();
	}
}

/**
 * Put a fresh stand-in into the restore points and forget what they read.
 *
 * @return AbTestRestoreCalls
 */
function ab_test_restore_calls(): AbTestRestoreCalls {
	AB_MCP_Restore_Points::forget();
	$calls = new AbTestRestoreCalls();
	( new ReflectionProperty( AB_MCP_Restore_Points::class, 'naht_restore_points' ) )->setValue( null, $calls );
	return $calls;
}
