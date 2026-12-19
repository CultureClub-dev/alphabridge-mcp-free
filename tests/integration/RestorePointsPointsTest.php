<?php
/**
 * The points of a staging copy against MariaDB (S1, part 1b): where the role
 * staging is not confirmed any more the first change ends them, with DML
 * only, so that a transaction of the caller takes the end back with its
 * change; an activation ends them too; calls of wp-admin remove what is
 * left in pieces under the point lock; an image that a new mark takes up
 * again while the clean-up runs stays (n2); a point waits for a writing
 * tool that runs, also where the tool began before there were tables (A1
 * rest). On site A, whose role is staging with site B as its pair; the
 * other request is a process of its own (bin/site-call.php).
 *
 * @package AlphaBridge_MCP
 */

namespace AlphaBridge\Tests\Integration;

use AB_MCP_Admin;
use AB_MCP_IT_Child;
use AB_MCP_IT_Process;
use AB_MCP_IT_Sites;
use AB_MCP_Plugin;
use AB_MCP_REST_Controller;
use AB_MCP_Restore_Points;
use AB_MCP_Restore_Points_Calls;
use AB_MCP_Staging;
use AB_MCP_Test_Seam;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

require_once __DIR__ . '/support/class-it-process.php';
require_once __DIR__ . '/support/class-test-seam.php';

/**
 * Class RestorePointsPointsTest
 */
final class RestorePointsPointsTest extends TestCase {

	/** Seconds the other request may take to reach its lock or its end. */
	private const WAIT = 20;

	protected function setUp(): void {
		global $wpdb;
		AB_MCP_IT_Sites::reset( 'a' );
		wp_set_current_user( self::admin() );
		AB_MCP_Restore_Points::forget();
		self::assertSame( array(), AB_MCP_Restore_Points::install(), 'the two tables are made on site A' );
		$wpdb->query( 'DELETE FROM `' . AB_MCP_Restore_Points::table( 'marks' ) . '`' );
		$wpdb->query( 'DELETE FROM `' . AB_MCP_Restore_Points::table( 'images' ) . '`' );
		self::role( 'staging' );
	}

	protected function tearDown(): void {
		AB_MCP_Test_Seam::restore_all();
		AB_MCP_Restore_Points::forget();
	}

	/**
	 * R1 (H1): the copy goes to the live site (a push of the host) or loses
	 * its role. The first change there ends the points, with no DDL, and
	 * makes no mark; calls of wp-admin remove marks and images in pieces of
	 * 1000 rows, then MARK goes to '0'. Back at the copy the card says line
	 * 47.
	 */
	public function testWhereTheRoleIsNotConfirmedTheFirstChangeEndsThePointsAndWpAdminCleansInPieces(): void {
		global $wpdb;
		$id    = self::page();
		$point = AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() );
		self::assertIsArray( $point, 'a point is set: ' . ( is_string( $point ) ? $point : '' ) );
		self::assertSame( $id, (int) wp_update_post( array( 'ID' => $id, 'post_title' => 'After the point' ), true ) );
		self::assertSame( 1, self::rows_in( 'marks' ), 'the page has its mark' );
		$values = array();
		for ( $i = 0; $i < 1500; $i++ ) {
			$values[] = $wpdb->prepare( "( 'post', %s, %d, '' )", 'gone-' . $i, $point['number'] );
		}
		$wpdb->query( 'INSERT INTO `' . AB_MCP_Restore_Points::table( 'marks' ) . '` ( kind, object_id, point, sha ) VALUES ' . implode( ', ', $values ) );

		self::role( 'production' );
		$queries = array();
		$collect = static function ( $query ) use ( &$queries ) {
			$queries[] = (string) $query;
			return $query;
		};
		add_filter( 'query', $collect );
		self::assertSame( $id, (int) wp_update_post( array( 'ID' => $id, 'post_title' => 'On the live site' ), true ) );
		remove_filter( 'query', $collect );
		self::assertSame( array(), preg_grep( '/^\s*(CREATE|ALTER|DROP|TRUNCATE|RENAME)\b/i', $queries ), 'no DDL' );
		$state = AB_MCP_Restore_Points::read_state();
		self::assertSame( array(), $state['points'], 'the points ended' );
		self::assertSame( 1, $state['ended']['count'], 'with the note «ended»' );
		self::assertTrue( $state['clean'] );
		self::assertSame( '2', self::raw( AB_MCP_Restore_Points::MARK ) );
		self::assertSame( 1501, self::rows_in( 'marks' ), 'no new mark' );

		AB_MCP_Restore_Points::clean_on_admin();
		self::assertSame( 501, self::rows_in( 'marks' ), 'a piece of 1000' );
		AB_MCP_Restore_Points::clean_on_admin();
		self::assertSame( 0, self::rows_in( 'marks' ) );
		self::assertGreaterThan( 0, self::rows_in( 'images' ), 'an image younger than an hour stays' );
		self::assertSame( '2', self::raw( AB_MCP_Restore_Points::MARK ) );
		$wpdb->query( 'UPDATE `' . AB_MCP_Restore_Points::table( 'images' ) . '` SET `time` = `time` - 7200' );
		AB_MCP_Restore_Points::clean_on_admin();
		self::assertSame( 0, self::rows_in( 'images' ) );
		self::assertSame( '0', self::raw( AB_MCP_Restore_Points::MARK ), 'nothing left: the recording costs nothing again' );

		self::role( 'staging' );
		$card = (string) ( new ReflectionMethod( AB_MCP_Admin::class, 'restore_points_card_html' ) )->invoke( new AB_MCP_Admin() );
		self::assertMatchesRegularExpression( '/1 restore point ended on [^<]+, because changes were not recorded for a while\./', $card, 'line 47' );
	}

	/**
	 * R1: an activation of the plugin ends the points the same way.
	 */
	public function testAnActivationEndsThePoints(): void {
		$id = self::page();
		self::assertIsArray( AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() ) );
		wp_update_post( array( 'ID' => $id, 'post_title' => 'After the point' ) );
		AB_MCP_Plugin::on_activate( false );
		AB_MCP_Restore_Points::forget();
		$state = AB_MCP_Restore_Points::read_state();
		self::assertSame( array(), $state['points'] );
		self::assertSame( 1, $state['ended']['count'] );
		self::assertSame( '2', self::raw( AB_MCP_Restore_Points::MARK ) );
	}

	/**
	 * R1 (Codex A5): in a transaction of the caller the end goes back with
	 * the change it came with, and nothing is committed before.
	 */
	public function testInATransactionOfTheCallerTheEndGoesBackWithTheChange(): void {
		global $wpdb;
		$id = self::page();
		self::assertIsArray( AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() ) );
		$before = AB_MCP_Restore_Points::read_state();
		self::role( 'production' );
		$wpdb->query( 'START TRANSACTION' );
		wp_update_post( array( 'ID' => $id, 'post_title' => 'In the transaction' ) );
		self::assertSame( array(), AB_MCP_Restore_Points::read_state()['points'], 'ended inside' );
		$wpdb->query( 'ROLLBACK' );
		self::assertSame( $before, AB_MCP_Restore_Points::read_state(), 'the points are back' );
		self::assertSame( '1', self::raw( AB_MCP_Restore_Points::MARK ) );
		self::assertSame( 'At the point', $wpdb->get_var( $wpdb->prepare( "SELECT post_title FROM {$wpdb->posts} WHERE ID = %d", $id ) ), 'and so is the change: nothing was committed before' );
		self::assertSame( '', (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", AB_MCP_Restore_Points::OPTION_LOCK ) ), 'no short lock is left' );
	}

	/**
	 * Rule n2: an image that a new mark takes up again while the clean-up
	 * runs stays. The page goes back to its state at the first point, which
	 * is then removed, and its image is old; a change after the second
	 * point makes the same image again, and a clean-up in another request
	 * runs between its pieces and its mark. The second point stays complete
	 * and writing it back succeeds.
	 */
	public function testAnImageTakenUpAgainWhileTheCleanUpRunsStays(): void {
		global $wpdb;
		$id = self::page();
		self::assertIsArray( AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() ) );
		$at = self::rows( $id );
		wp_update_post( array( 'ID' => $id, 'post_title' => 'First change' ) );
		$sha = (string) $wpdb->get_var( 'SELECT sha FROM `' . AB_MCP_Restore_Points::table( 'marks' ) . '` WHERE point = 1' );
		self::assertSame( 64, strlen( $sha ) );
		self::assertTrue( AB_MCP_Restore_Points::write_back( 1 )['ok'] );
		self::assertSame( $at, self::rows( $id ), 'the page as at the first point' );
		self::assertIsArray( AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() ) );
		self::assertTrue( AB_MCP_Restore_Points::remove_point( 1 ) );
		$wpdb->query( 'UPDATE `' . AB_MCP_Restore_Points::table( 'images' ) . '` SET `time` = `time` - 7200' );
		AB_MCP_Restore_Points::forget();

		$cleaned = null;
		AB_MCP_Test_Seam::install(
			AB_MCP_Restore_Points::class,
			'naht_restore_points',
			new AB_MCP_Restore_Points_Calls(),
			array(
				array(
					'method' => 'insert_marks',
					'nth'    => 1,
					'kind'   => 'before',
					'before' => static function () use ( &$cleaned ) {
						$cleaned = AB_MCP_IT_Process::calls(
							'a',
							array(
								'calls' => array(
									array(
										'call' => 'AB_MCP_Restore_Points::clean_on_admin',
										'args' => array(),
									),
								),
							)
						);
					},
				),
			)
		);
		wp_update_post( array( 'ID' => $id, 'post_title' => 'Second change' ) );
		AB_MCP_Test_Seam::restore_all();
		self::assertNotNull( $cleaned, 'the clean-up ran between the pieces and the mark' );
		self::assertSame( 0, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM `' . AB_MCP_Restore_Points::table( 'marks' ) . '` WHERE point = 1' ), 'it removed the marks of the first point' );
		self::assertSame( $sha, (string) $wpdb->get_var( 'SELECT sha FROM `' . AB_MCP_Restore_Points::table( 'marks' ) . '` WHERE point = 2' ), 'the second point took up the same image' );
		self::assertNotNull( AB_MCP_Restore_Points::image( $sha ), 'and it is whole' );
		$back = AB_MCP_Restore_Points::write_back( 2 );
		self::assertTrue( $back['ok'], 'written back: ' . $back['why'] );
		self::assertSame( $at, self::rows( $id ) );
	}

	/**
	 * A1 rest: a writing tool on the copy holds the point lock, even where
	 * the two tables were not there when it began; the first point, asked
	 * for meanwhile in another request, waits for it and comes after its
	 * change.
	 */
	public function testAPointWaitsForAWritingToolThatBeganBeforeThereWereTables(): void {
		global $wpdb;
		$id = self::page();
		\AB_MCP_Settings::set( \AB_MCP_Site_Mode::KEY, \AB_MCP_Site_Mode::FULL );
		update_option( AB_MCP_Restore_Points::DB_OPTION, 'failed:' . AB_MCP_Restore_Points::VERSION . ':' . time() );
		AB_MCP_Restore_Points::forget();
		$child  = null;
		$waited = null;
		$def    = array(
			'capability' => 'edit_posts',
			'callback'   => static function () use ( $id, &$child, &$waited ) {
				update_option( AB_MCP_Restore_Points::DB_OPTION, (string) AB_MCP_Restore_Points::VERSION );
				$child  = self::start( array( array( 'call' => 'AB_MCP_Restore_Points::first_point', 'args' => array() ) ) );
				$waited = self::until_waiting_or_done( $child );
				wp_update_post( array( 'ID' => $id, 'post_title' => 'By the tool' ) );
				return array( 'updated' => true );
			},
		);
		$answer = AB_MCP_REST_Controller::run_tool( 'wp_update_post', $def, array() );
		self::assertSame( array( 'updated' => true ), $answer, is_wp_error( $answer ) ? $answer->get_error_message() : '' );
		$done = self::finish( $child );
		self::assertSame( 'waiting', $waited, 'the point waited for the tool' );
		self::assertSame( 0, $done['exit'], $done['stderr'] );
		self::assertStringContainsString( AB_MCP_IT_Child::RESULT_LINE, $done['stdout'] );
		AB_MCP_Restore_Points::forget();
		$points = AB_MCP_Restore_Points::read_state()['points'];
		self::assertCount( 1, $points, 'the first point stands' );
		$point = reset( $points );
		self::assertSame( AB_MCP_Restore_Points::ORIGIN_AUTO, $point['origin'] );
		self::assertGreaterThanOrEqual( $id, $point['max_id'] );
		self::assertSame( 0, self::rows_in( 'marks' ), 'the change of the tool lies before it: no mark' );
		self::assertSame( 'By the tool', $wpdb->get_var( $wpdb->prepare( "SELECT post_title FROM {$wpdb->posts} WHERE ID = %d", $id ) ) );
	}

	/* ------------------------------------------------------------ helpers */

	private static function admin(): int {
		return (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'];
	}

	/** Site A as the staging copy of B, or as the live site of B. */
	private static function role( string $role ): void {
		$saved = AB_MCP_Staging::save( $role, AB_MCP_IT_Sites::url( 'b' ), 'staging' === $role ? 'production' : 'staging', self::admin(), 'form' );
		self::assertIsArray( $saved, is_wp_error( $saved ) ? $saved->get_error_message() : '' );
		AB_MCP_Restore_Points::forget();
	}

	private static function page(): int {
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
		return $id;
	}

	private static function rows_in( string $table ): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM `' . AB_MCP_Restore_Points::table( $table ) . '`' );
	}

	/** An option as stored, past every cache. */
	private static function raw( string $name ): string {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
	}

	/**
	 * A post's rows in posts, postmeta and term_relationships as stored,
	 * without those of list (a).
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

	/**
	 * Start another request on site A with a plan of calls.
	 *
	 * @return array{proc:resource,dir:string,out:string,err:string}
	 */
	private static function start( array $calls ): array {
		$dir  = AB_MCP_IT_Process::temp_dir();
		$out  = $dir . '/stdout';
		$err  = $dir . '/stderr';
		$proc = proc_open( AB_MCP_IT_Process::child_command( 'a' ), array( 0 => array( 'pipe', 'r' ), 1 => array( 'file', $out, 'w' ), 2 => array( 'file', $err, 'w' ) ), $pipes );
		self::assertIsResource( $proc, 'the other request started' );
		fwrite( $pipes[0], (string) json_encode( array( 'calls' => $calls ) ) );
		fclose( $pipes[0] );
		return array(
			'proc' => $proc,
			'dir'  => $dir,
			'out'  => $out,
			'err'  => $err,
		);
	}

	/**
	 * Wait until the other request waits for a named lock, or has ended.
	 *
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
	 * Wait for the other request to end.
	 *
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
}
