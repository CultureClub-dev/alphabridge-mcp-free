<?php
/**
 * SyncRunPostWpdb, the $wpdb of the rows of one post a test of the run sets,
 * in a file of its own: SyncRunTest uses it, and so does SyncPlanLockTest
 * for the hooks of a subclass of the post writer (Zweig 7 of the move).
 * Moved unchanged out of tests/SyncRunTest.php; it needs AbTestSyncWpdb
 * (tests/sync-stubs.php) loaded when it answers.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

/**
 * A $wpdb that answers the rows of one post as the engine of the kind post
 * reads them (AB_MCP_Sync_Rows::select(): query() and last_result): the
 * post, its meta, its terms, each term; any other question gives no row.
 * The post may change after its first reading (edit_after_first: another
 * writer between two readings, A4).
 */
final class SyncRunPostWpdb {
	public $prefix             = 'wp_';
	public $posts              = 'wp_posts';
	public $postmeta           = 'wp_postmeta';
	public $terms              = 'wp_terms';
	public $term_taxonomy      = 'wp_term_taxonomy';
	public $termmeta           = 'wp_termmeta';
	public $term_relationships = 'wp_term_relationships';
	public $options            = 'wp_options';
	public $users              = 'wp_users';
	public $last_error         = '';
	public $last_result        = array();
	/** @var array<int,array> Post rows by id. */
	public $rows = array();
	/** @var array<int,array[]> Meta rows by post id. */
	public $meta = array();
	/** @var array<int,array[]> Relations by object id: term_taxonomy_id, term_order, term_id, taxonomy, slug. */
	public $relations = array();
	/** @var array<int,array> Term rows by term id. */
	public $term_rows = array();
	/** @var array<int,array[]> Revisions by post_parent: ID, post_content, post_excerpt. */
	public $revisions = array();
	/** @var array<int,string>|null A title the post gets once it was read once. */
	public $edit_after_first = null;
	/** @var int[] Meta ids another hand writes at the very moment: an update of them finds no row. */
	public $taken = array();
	/** @var int Readings of the post row. */
	public $post_reads = 0;

	public function prepare( $query, ...$args ) {
		return ( new \AbTestSyncWpdb() )->prepare( $query, ...$args );
	}

	public function get_var( $query ) {
		return null;
	}

	public function get_row( $query, $output = null ) {
		return null;
	}

	public function get_results( $query, $output = null ) {
		return array();
	}

	public function query( $sql ) {
		$this->last_result = array();
		$rows              = array();
		// The way back of a meta row, byte for byte conditional (restore_meta()).
		if ( preg_match( "/^UPDATE wp_postmeta SET meta_value = '((?:[^'\\\\]|\\\\.)*)' WHERE meta_id = (\\d+) AND post_id = (\\d+) AND CAST\\( meta_value AS BINARY \\) = CAST\\( '((?:[^'\\\\]|\\\\.)*)' AS BINARY \\)/s", (string) $sql, $m ) ) {
			foreach ( $this->meta[ (int) $m[3] ] ?? array() as $k => $row ) {
				if ( (int) $row['meta_id'] === (int) $m[2] && ! in_array( (int) $m[2], $this->taken, true ) && (string) $row['meta_value'] === stripslashes( $m[4] ) ) {
					$this->meta[ (int) $m[3] ][ $k ]['meta_value'] = stripslashes( $m[1] );
					return 1;
				}
			}
			return 0;
		}
		if ( preg_match( '/FROM wp_posts WHERE ID = (\d+)$/', (string) $sql, $m ) ) {
			++$this->post_reads;
			if ( isset( $this->rows[ (int) $m[1] ] ) ) {
				$row = $this->rows[ (int) $m[1] ];
				if ( $this->post_reads > 1 && null !== $this->edit_after_first ) {
					$row['post_title'] = $this->edit_after_first;
				}
				$rows[] = $row;
			}
		} elseif ( preg_match( '/^SELECT post_type FROM wp_posts WHERE ID = (\d+)$/', (string) $sql, $m ) ) {
			// The type of a post (AB_MCP_Sync_Rows::post_type_of(); the featured image, branch 9).
			$rows = isset( $this->rows[ (int) $m[1] ] ) ? array( array( 'post_type' => $this->rows[ (int) $m[1] ]['post_type'] ) ) : array();
		} elseif ( preg_match( '/FROM wp_postmeta WHERE post_id = (\d+) ORDER BY meta_id ASC$/', (string) $sql, $m ) ) {
			$rows = $this->meta[ (int) $m[1] ] ?? array();
			} elseif ( preg_match( "/FROM wp_postmeta WHERE post_id = (\\d+) AND meta_key = '([^']*)' ORDER BY meta_id ASC$/", (string) $sql, $m ) ) {
				// The rows of one key as the database matches them: with a
				// collation that compares without regard to letter case.
				$rows = array_values( array_filter( $this->meta[ (int) $m[1] ] ?? array(), static fn( array $r ): bool => 0 === strcasecmp( (string) $r['meta_key'], stripslashes( $m[2] ) ) ) );
		} elseif ( preg_match( '/FROM wp_term_relationships AS tr .* WHERE tr\.object_id = (\d+) ORDER BY/', (string) $sql, $m ) ) {
			$rows = $this->relations[ (int) $m[1] ] ?? array();
		} elseif ( preg_match( "/FROM wp_terms AS t INNER JOIN wp_term_taxonomy AS tt ON tt\.term_id = t\.term_id WHERE t\.term_id = (\d+) AND tt\.taxonomy = BINARY '([^']*)'/", (string) $sql, $m ) ) {
			$rows = isset( $this->term_rows[ (int) $m[1] ] ) && $this->term_rows[ (int) $m[1] ]['taxonomy'] === stripslashes( $m[2] ) ? array( $this->term_rows[ (int) $m[1] ] ) : array();
		} elseif ( preg_match( "/FROM wp_posts WHERE post_parent = (\d+) AND post_type = 'revision' AND CAST\( (post_content|post_excerpt) AS BINARY \) = CAST\( '(.*)' AS BINARY \) AND OCTET_LENGTH/s", (string) $sql, $m ) ) {
			foreach ( array_reverse( $this->revisions[ (int) $m[1] ] ?? array() ) as $revision ) {
				if ( ( $revision[ $m[2] ] ?? null ) === stripslashes( $m[3] ) ) {
					$rows = array( array( 'ID' => $revision['ID'] ) );
					break;
				}
			}
		}
		$this->last_result = array_map( static fn( $r ) => (object) $r, $rows );
		return count( $rows );
	}
}
