<?php
/**
 * The image of an object before its first change after a restore point
 * (S1, part 1a, build rule n1): it is read and written before the mark of
 * the object becomes visible, under a lock of the database for that object,
 * so a second request on the same object waits for the first instead of
 * skipping the recording. On site A, against MariaDB; the second request
 * is a process of its own (bin/site-call.php).
 *
 * @package AlphaBridge_MCP
 */

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Child;
use AB_MCP_IT_Process;
use AB_MCP_IT_Sites;
use AB_MCP_Restore_Points;
use AB_MCP_Restore_Points_Calls;
use AB_MCP_Sync_Canon;
use AB_MCP_Test_Seam;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/class-it-process.php';
require_once __DIR__ . '/support/class-test-seam.php';

/**
 * Class RestorePointsRecordTest
 */
final class RestorePointsRecordTest extends TestCase {

	/** Seconds the second request may take to reach its lock or its end. */
	private const WAIT = 20;

	protected function setUp(): void {
		AB_MCP_IT_Sites::reset( 'a' );
		wp_set_current_user( (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'] );
		AB_MCP_Restore_Points::forget();
		self::assertSame( array(), AB_MCP_Restore_Points::install(), 'the two tables are made on site A' );
	}

	protected function tearDown(): void {
		AB_MCP_Test_Seam::restore_all();
		AB_MCP_Restore_Points::forget();
	}

	/**
	 * Rule n1: two requests on the same page after a point; the second one
	 * saves while the first one holds the object between its check of the
	 * marks and its image. The image is the page as it stood at the point,
	 * and writing it back gives that page again. Without the lock the
	 * second save lands before the first reads, the image holds it, and the
	 * page after writing back is the second request's.
	 */
	public function testASecondRequestOnTheSameObjectWaitsForTheImageOfTheFirst(): void {
		$id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'At the point',
				'post_content' => 'The text at the point.',
				'meta_input'   => array( 'ab_probe' => 'at the point' ),
			),
			true
		);
		self::assertIsInt( $id );
		$before = self::rows( $id );
		self::point( 1 );

		$child  = null;
		$waited = null;
		AB_MCP_Test_Seam::install(
			AB_MCP_Restore_Points::class,
			'naht_restore_points',
			new AB_MCP_Restore_Points_Calls(),
			array(
				array(
					'method' => 'read_post',
					'nth'    => 1,
					'kind'   => 'before',
					'before' => static function () use ( $id, &$child, &$waited ) {
						$child  = self::start_second( $id );
						$waited = self::until_waiting_or_done( $child );
					},
				),
			)
		);
		$saved = wp_update_post(
			array(
				'ID'         => $id,
				'post_title' => 'First request',
			),
			true
		);
		self::assertSame( $id, $saved );
		self::assertNotNull( $child, 'the first request read the page through the seam' );
		$second = self::finish( $child );
		self::assertSame( 0, $second['exit'], 'the second request ran to its end: ' . $second['stderr'] );
		self::assertStringContainsString( AB_MCP_IT_Child::RESULT_LINE, $second['stdout'], 'the second request printed its result' );
		self::assertSame( 'waiting', $waited, 'the second request waited for the lock of the page' );
		self::assertSame( 'second request', $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( "SELECT meta_value FROM {$GLOBALS['wpdb']->postmeta} WHERE post_id = %d AND meta_key = 'ab_probe'", $id ) ), 'the second save went through' );

		$marks = self::marks( $id );
		self::assertCount( 1, $marks, 'one mark of the page for the point' );
		self::assertSame( '1', (string) $marks[0]['point'] );
		self::assertSame( 64, strlen( (string) $marks[0]['sha'] ), 'the mark is closed' );
		$form = AB_MCP_Sync_Canon::decode( (string) AB_MCP_Restore_Points::image( (string) $marks[0]['sha'] ) );
		self::assertSame( 'At the point', $form['row']['post_title'], 'the image is the page at the point' );

		$back = AB_MCP_Restore_Points::write_back( 1 );
		self::assertTrue( $back['ok'], 'written back: ' . $back['why'] );
		self::assertSame( array( $id ), $back['ids'] );
		self::assertSame( $before, self::rows( $id ), 'after writing back the page stands as at the point' );
	}

	/**
	 * A point as part 1b will set it, for this test: its number, the highest
	 * post id and the auto-drafts now, seven days; MARK '1'.
	 *
	 * @param int $number Number.
	 */
	private static function point( int $number ): void {
		global $wpdb;
		update_option(
			AB_MCP_Restore_Points::OPTION,
			array(
				'points' => array(
					array(
						'number'      => $number,
						'time'        => time(),
						'expires'     => time() + 7 * DAY_IN_SECONDS,
						'max_id'      => (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->posts}" ),
						'auto_drafts' => array_map( 'intval', (array) $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'auto-draft'" ) ),
						'incomplete'  => 0,
					),
				),
			),
			false
		);
		update_option( AB_MCP_Restore_Points::MARK, '1', true );
		AB_MCP_Restore_Points::forget();
	}

	/**
	 * Start the second request: a process of its own on site A that saves
	 * the page with another title and another value of its meta.
	 *
	 * @param int $id Page.
	 * @return array{proc:resource,dir:string,out:string,err:string}
	 */
	private static function start_second( int $id ): array {
		$plan = array(
			'calls' => array(
				array(
					'call'   => 'wp_update_post',
					'args'   => array(
						array(
							'ID'         => $id,
							'post_title' => 'Second request',
						),
						true,
					),
					'expect' => 'result',
				),
				array(
					'call'   => 'update_post_meta',
					'args'   => array( $id, 'ab_probe', 'second request' ),
					'expect' => 'result',
				),
			),
		);
		$dir  = AB_MCP_IT_Process::temp_dir();
		$out  = $dir . '/stdout';
		$err  = $dir . '/stderr';
		$proc = proc_open( AB_MCP_IT_Process::child_command( 'a' ), array( 0 => array( 'pipe', 'r' ), 1 => array( 'file', $out, 'w' ), 2 => array( 'file', $err, 'w' ) ), $pipes );
		self::assertIsResource( $proc, 'the second request started' );
		fwrite( $pipes[0], (string) json_encode( $plan ) );
		fclose( $pipes[0] );
		return array(
			'proc' => $proc,
			'dir'  => $dir,
			'out'  => $out,
			'err'  => $err,
		);
	}

	/**
	 * Wait until the second request waits for a named lock of the database,
	 * or has ended.
	 *
	 * @param array $child Child.
	 * @return string 'waiting', 'done' or 'timeout'.
	 */
	private static function until_waiting_or_done( array $child ): string {
		global $wpdb;
		$until = microtime( true ) + self::WAIT;
		while ( microtime( true ) < $until ) {
			$waiting = (int) $wpdb->get_var( "SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE ID <> CONNECTION_ID() AND INFO LIKE 'SELECT GET_LOCK(%'" );
			if ( $waiting > 0 ) {
				return 'waiting';
			}
			if ( ! proc_get_status( $child['proc'] )['running'] ) {
				return 'done';
			}
			usleep( 50000 );
		}
		return 'timeout';
	}

	/**
	 * Wait for the second request to end.
	 *
	 * @param array $child Child.
	 * @return array{exit:int,stdout:string,stderr:string}
	 */
	private static function finish( array $child ): array {
		$until = microtime( true ) + self::WAIT;
		$exit  = -1;
		while ( microtime( true ) < $until ) {
			$status = proc_get_status( $child['proc'] );
			if ( ! $status['running'] ) {
				$exit = (int) $status['exitcode'];
				break;
			}
			usleep( 50000 );
		}
		proc_close( $child['proc'] );
		$out = array(
			'exit'   => $exit,
			'stdout' => (string) @file_get_contents( $child['out'] ),
			'stderr' => (string) @file_get_contents( $child['err'] ),
		);
		AB_MCP_IT_Process::remove_tree( $child['dir'] );
		return $out;
	}

	/**
	 * The marks of a post.
	 *
	 * @param int $id Post.
	 * @return array[]
	 */
	private static function marks( int $id ): array {
		global $wpdb;
		$table = AB_MCP_Restore_Points::table( 'marks' );
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT kind, object_id, point, sha FROM `$table` WHERE kind = 'post' AND object_id = %s ORDER BY point", (string) $id ), ARRAY_A );
	}

	/**
	 * A post's rows in posts, postmeta and term_relationships as stored,
	 * without those of list (a).
	 *
	 * @param int $id Post.
	 * @return array
	 */
	private static function rows( int $id ): array {
		global $wpdb;
		$meta = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d ORDER BY meta_id", $id ), ARRAY_A ) as $row ) {
			if ( ! AB_MCP_Restore_Points::kept( (string) $row['meta_key'] ) ) {
				$meta[] = $row;
			}
		}
		return array(
			'post'  => $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE ID = %d", $id ), ARRAY_A ),
			'meta'  => $meta,
			'terms' => $wpdb->get_results( $wpdb->prepare( "SELECT term_taxonomy_id, term_order FROM {$wpdb->term_relationships} WHERE object_id = %d ORDER BY term_taxonomy_id", $id ), ARRAY_A ),
		);
	}
}
