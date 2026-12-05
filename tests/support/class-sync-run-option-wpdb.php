<?php
/**
 * SyncRunOptionWpdb, the $wpdb of the options a test of the run sets in
 * $ab_test_options, in a file of its own: SyncRunTest uses it, and so does
 * SyncTermWriterTest, which now lies in Pro and loads this file from Free,
 * and a class of tests runs alone by its path only when it finds its
 * helpers there (U1-1). Moved unchanged out of tests/SyncRunTest.php; it
 * needs AbTestSyncWpdb (tests/sync-stubs.php) and AB_MCP_Sync_Guard loaded
 * when it answers.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Sync_Guard;

/**
 * A $wpdb that answers the row of an option from $ab_test_options, as the
 * lock of a boundary reads its record afresh (AB_MCP_Sync_Rows::option():
 * query() and last_result), the three questions of AB_MCP_Sync_Schema::
 * check() and whether the table of the runs has a row ($runs; N3); every
 * other question gives no row.
 */
final class SyncRunOptionWpdb {
	public $prefix      = 'wp_';
	public $options     = 'wp_options';
	public $posts       = 'wp_posts';
	public $last_error  = '';
	public $last_result = array();
	/** @var int Reads of the record. */
	public $record_reads = 0;
	/** @var int|null The run_id the table of the runs answers (null: no run). */
	public $runs = null;
	/** @var int Reads of the table of the runs. */
	public $run_reads = 0;
	/** @var int|null The post in the trash the query for a slug finds (null: none). */
	public $trashed = null;

	public function prepare( $query, ...$args ) {
		return ( new \AbTestSyncWpdb() )->prepare( $query, ...$args );
	}

	public function esc_like( $text ) {
		return addcslashes( (string) $text, '_%\\' );
	}

	public function get_var( $query ) {
		if ( preg_match( "/^SHOW TABLES LIKE '(.*)'$/", (string) $query, $m ) ) {
			return str_replace( array( '\\_', '\\%' ), array( '_', '%' ), stripslashes( $m[1] ) );
		}
		if ( 'SELECT run_id FROM `wp_ab_mcp_staging_runs` LIMIT 1' === (string) $query ) {
			++$this->run_reads;
			return $this->runs;
		}
		if ( false !== strpos( (string) $query, "post_status = 'trash'" ) ) {
			return $this->trashed;
		}
		return null;
	}

	public function get_col( $query, $x = 0 ) {
		$db         = new \AbTestSyncWpdb();
		$db->tables = \AbTestSyncWpdb::all_tables();
		return $db->get_col( $query, $x );
	}

	public function query( $sql ) {
		$this->last_result = array();
		if ( preg_match( "/FROM wp_options WHERE option_name = '([^']*)' LIMIT 1/", (string) $sql, $m ) ) {
			$name = stripslashes( $m[1] );
			if ( AB_MCP_Sync_Guard::OPTION === $name ) {
				++$this->record_reads;
			}
			if ( array_key_exists( $name, $GLOBALS['ab_test_options'] ) ) {
				$value             = $GLOBALS['ab_test_options'][ $name ];
				$this->last_result = array( (object) array( 'option_name' => $name, 'option_value' => is_array( $value ) ? serialize( $value ) : (string) $value, 'autoload' => 'on' ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
				return 1;
			}
		}
		return 0;
	}
}
