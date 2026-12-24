<?php
/**
 * «Back to» a restore point in one transaction (S1-2, part 2a; G 2 to 5,
 * H2), against MariaDB on site A, the staging copy of site B.
 *
 * Z1 (the normal case): after the first point the assistant and a person
 * change posts, meta, a relation, a builder page, put one in the trash,
 * delete one for good, save an auto-draft from before the point, make a
 * new one, take a change back with wp_undo, and set a second point. «Back
 * to» the first: every recorded post stands row for row as at the point,
 * the new and the saved auto-draft lie in the trash, the deleted one is
 * back under its id, the second point is gone with its marks, the result
 * names the numbers, the log has an entry; again: nothing changes.
 *
 * Z2 (H2, all or nothing): an error after the k-th object, an image that
 * is not that of its sha256, another post under the id, a meta_id of the
 * image taken by another post's row, the time of the run, a process that
 * ends within the transaction, a table that is no longer InnoDB, and a
 * COMMIT whose answer is lost before or after it: each time the tables of
 * the content and the points are as before the click, the answer names
 * the sentence, and where the point is whole «Back to» then works. An
 * ALTER from another connection waits for the transaction to end. A post
 * changed past WordPress without a mark stays as it is and counts with
 * what stays; the rest goes back (B4 after Codex).
 *
 * After Codex at the end of S1-2: the last object ends after the time of
 * the run: nothing changes (B1); a post made since in a category leaves
 * its count as at the point (B2); a scheduled post put back is published
 * at its date again (B3); a category whose old slug another one took
 * changes nothing (A3); the widget areas the next request maps after the
 * assistant switched the theme go back (A2, in Z6).
 *
 * After the confirmation by Codex: two categories that passed a slug on
 * go back both (only the state after writing back counts); a switch
 * between two themes with the same widget areas leaves a widget a person
 * moves after it where the person put it.
 *
 * After GitHub-Codex on #204: a post trashed after the point comes back
 * with its comments as before the trash (as an untrash), a comment changed
 * meanwhile stays, an ALTER of the comments table waits for the end, and
 * a comments table that is not InnoDB changes nothing; a shop before WooCommerce 10.8, or an exception at one product,
 * leaves no product's caches as they were, and the log names the step.
 *
 * Z4 and n3 (part 2b, N2): after a point an image is uploaded, an image is
 * deleted for good and a post is made on a site without trash: the question
 * names 3 with sentence 24, the note is sentence 32 with 3; without the
 * three it is sentence 30. The question says sentences 48, 48b and 54. A
 * field of a page changed through WordPress and then past it by SQL: after
 * «Back to» the page stands wholly as at the point.
 *
 * Z5 (part 2b, F): while «going back» holds, every writing tool gets
 * sentence 37; after it, it runs. A change after «Back to» to a post
 * without a mark gives a mark of the point with the state after it.
 *
 * Z6 (part 2c, H, A7): the assistant changes the name of a category, a
 * widget, a setting of the site and the theme with its own tools, then a
 * person changes the same category and another setting. «Back to»: the
 * four stand as at the point, the category with the change by hand too;
 * the setting only the person changed stays; cron, transients and the
 * active plugins are not touched; a new category and a new option row
 * stay as they are, also after a second change by the assistant.
 *
 * @package AlphaBridge_MCP
 */

namespace AlphaBridge\Tests\Integration;

use AB_MCP_Admin;
use AB_MCP_IT_Child;
use AB_MCP_IT_Process;
use AB_MCP_IT_Sites;
use AB_MCP_REST_Controller;
use AB_MCP_Restore_Points;
use AB_MCP_Restore_Points_Calls;
use AB_MCP_Staging;
use AB_MCP_Test_Seam;
use AB_MCP_Undo_Meta;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use WP_Error;

require_once __DIR__ . '/support/class-it-process.php';
require_once __DIR__ . '/support/class-test-seam.php';

/**
 * Class RestorePointsBackTest
 */
final class RestorePointsBackTest extends TestCase {

	/** Seconds another request may take to reach its lock or its end. */
	private const WAIT = 20;

	/** Sentence 49. */
	private const NOT_FINISHED = 'Going back did not work. Nothing was changed. Try again under AlphaBridge → Staging.';

	/** Sentence 50. */
	private const CANNOT_PUT_BACK = 'Going back did not work: part of this restore point cannot be put back. Nothing was changed. Remove the point with ✕ under AlphaBridge → Staging.';

	/** Sentence 53. */
	private const UNCLEAR = 'It is not clear yet whether going back finished. Wait a minute, then reload this page. The card then shows what happened.';

	protected function setUp(): void {
		global $wpdb;
		AB_MCP_IT_Sites::reset( 'a' );
		wp_set_current_user( self::admin() );
		AB_MCP_Restore_Points::forget();
		self::assertSame( array(), AB_MCP_Restore_Points::install(), 'the two tables are made on site A' );
		$wpdb->query( 'DELETE FROM `' . AB_MCP_Restore_Points::table( 'marks' ) . '`' );
		$wpdb->query( 'DELETE FROM `' . AB_MCP_Restore_Points::table( 'images' ) . '`' );
		$saved = AB_MCP_Staging::save( 'staging', AB_MCP_IT_Sites::url( 'b' ), 'production', self::admin(), 'form' );
		self::assertIsArray( $saved, is_wp_error( $saved ) ? $saved->get_error_message() : '' );
		AB_MCP_Restore_Points::forget();
	}

	protected function tearDown(): void {
		AB_MCP_Test_Seam::restore_all();
		AB_MCP_Restore_Points::forget();
	}

	/* ---------------------------------------------------------------- Z1 */

	public function testBackToTheFirstPointPutsEveryRecordedPostAsItWasAndTheNewOnesInTheTrash(): void {
		global $wpdb;
		\AB_MCP_Settings::set( \AB_MCP_Site_Mode::KEY, \AB_MCP_Site_Mode::FULL );
		$one = wp_insert_term( 'Z1 at the point', 'category' );
		$two = wp_insert_term( 'Z1 after the point', 'category' );
		self::assertIsArray( $one );
		self::assertIsArray( $two );
		$ids            = array();
		$ids['twice']   = self::page( 'Changed twice', array( 'ab_z1' => 'at the point' ), 'post', array( (int) $one['term_id'] ) );
		$ids['builder'] = self::page(
			'A builder page',
			array(
				'_elementor_edit_mode' => 'builder',
				'_elementor_data'      => '[{"id":"z1","elType":"widget","settings":{"title":"At the point"}}]',
			)
		);
		$ids['meta']    = self::page( 'A field', array( 'ab_z1_field' => 'at the point' ) );
		$ids['term']    = self::page( 'A category', array(), 'post', array( (int) $one['term_id'] ) );
		$ids['trash']   = self::page( 'Into the trash', array( 'ab_z1' => 'at the point' ) );
		$ids['gone']    = self::page( 'Deleted for good', array( 'ab_z1' => 'at the point' ), 'post', array( (int) $one['term_id'] ) );
		$ids['undo']    = self::page( 'Undone', array( 'ab_z1_undo' => 'before the change' ) );
		$undo           = AB_MCP_Undo_Meta::take( 'post', $ids['undo'], array( 'ab_z1_undo' ) );
		self::assertIsArray( $undo );
		update_post_meta( $ids['undo'], 'ab_z1_undo', 'at the point' );
		$draft     = (int) wp_insert_post(
			array(
				'post_title'  => 'Auto Draft',
				'post_status' => 'auto-draft',
			)
		);
		$scheduled = self::page( 'Scheduled', array(), 'post', array(), array(
			'post_status' => 'future',
			'post_date'   => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ),
		) );
		self::assertGreaterThan( 0, $draft );

		$first = AB_MCP_Restore_Points::first_point();
		self::assertIsArray( $first, 'the first point is set: ' . ( is_string( $first ) ? $first : '' ) );
		$number = (int) $first['number'];
		self::assertContains( $scheduled, $first['later'], 'the scheduled post changes after the point already' );
		$at = array();
		foreach ( $ids as $name => $id ) {
			$at[ $name ] = self::rows( $id );
		}
		$counts = self::counts( array( (int) $one['term_taxonomy_id'], (int) $two['term_taxonomy_id'] ) );
		sleep( 1 );

		// The assistant, through the gate.
		$answer = AB_MCP_REST_Controller::run_tool(
			'wp_update_post',
			array(
				'capability' => 'edit_posts',
				'callback'   => static function () use ( $ids ) {
					wp_update_post( array( 'ID' => $ids['twice'], 'post_title' => 'By the assistant' ) );
					update_post_meta( $ids['builder'], '_elementor_data', '[{"id":"z1","elType":"widget","settings":{"title":"By the assistant"}}]' );
					return array( 'updated' => true );
				},
			),
			array()
		);
		self::assertSame( array( 'updated' => true ), $answer, is_wp_error( $answer ) ? $answer->get_error_message() : '' );
		// A person.
		self::assertIsInt( wp_update_post( array( 'ID' => $ids['twice'], 'post_title' => 'By hand after it' ), true ) );
		self::assertTrue( (bool) update_post_meta( $ids['meta'], 'ab_z1_field', 'changed by hand' ) );
		self::assertIsArray( wp_set_post_categories( $ids['term'], array( (int) $two['term_id'] ) ) );
		self::assertNotEmpty( wp_trash_post( $ids['trash'] ) );
		self::assertNotEmpty( wp_delete_post( $ids['gone'], true ) );
		self::assertTrue( AB_MCP_Undo_Meta::write_back( $undo, array( 'ab_z1_undo' ) ) );
		$new = self::page( 'Made after the point' );
		// A1 after Codex, a named limit (sentence 48b): a post an importer adds past WordPress goes to the trash too.
		$now = gmdate( 'Y-m-d H:i:s' );
		self::assertSame(
			1,
			$wpdb->insert(
				$wpdb->posts,
				array(
					'post_title'            => 'Imported past WordPress',
					'post_content'          => '',
					'post_excerpt'          => '',
					'to_ping'               => '',
					'pinged'                => '',
					'post_content_filtered' => '',
					'post_type'             => 'post',
					'post_status'           => 'publish',
					'post_date'             => $now,
					'post_date_gmt'         => $now,
					'post_modified'         => $now,
					'post_modified_gmt'     => $now,
				)
			)
		);
		$direct = (int) $wpdb->insert_id;
		self::assertGreaterThan( 0, $direct );
		self::assertIsInt( wp_update_post( array( 'ID' => $draft, 'post_title' => 'Saved after the point', 'post_status' => 'draft' ), true ) );
		AB_MCP_Restore_Points::forget();
		$second = AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() );
		self::assertIsArray( $second );
		self::assertIsInt( wp_update_post( array( 'ID' => $ids['twice'], 'post_title' => 'After the second point' ), true ) );
		self::assertGreaterThan( 0, self::marks_of_point( (int) $second['number'] ), 'the second point has a mark' );
		$log = count( (array) get_option( 'ab_mcp_audit', array() ) );

		$run    = self::a_run();
		$result = AB_MCP_Restore_Points::go_back( $number, $run );
		self::assertIsArray( $result, $result instanceof WP_Error ? $result->get_error_message() : '' );
		self::assertSame( $run['id'], $result['run'] );
		self::assertSame( $number, $result['point'] );
		self::assertSame( array( 7, 3, 0 ), array( $result['written'], $result['trash'], $result['kept'] ), 'the numbers of the note: put back, trash, left' );
		foreach ( $ids as $name => $id ) {
			self::assertSame( $at[ $name ], self::rows( $id ), $name . ': row for row as at the point' );
		}
		foreach ( array( $new => 'publish', $draft => 'draft', $direct => 'publish' ) as $id => $was ) {
			self::assertSame( 'trash', get_post_status( $id ), $id . ' lies in the trash' );
			self::assertSame( $was, get_post_meta( $id, '_wp_trash_meta_status', true ) );
			self::assertNotSame( '', get_post_meta( $id, '_wp_trash_meta_time', true ) );
		}
		self::assertSame( $counts, self::counts( array( (int) $one['term_taxonomy_id'], (int) $two['term_taxonomy_id'] ) ), 'the counts of the categories as at the point' );
		AB_MCP_Restore_Points::forget();
		$state = AB_MCP_Restore_Points::read_state();
		self::assertSame( array( $number ), array_keys( $state['points'] ), 'the second point is gone, the first stays' );
		self::assertSame( 0, $state['points'][ $number ]['incomplete'], 'no sentence 46' );
		self::assertSame( 0, self::marks_of_point( (int) $second['number'] ), 'its marks with it' );
		self::assertSame( $result, $state['result'], 'the result of this run is kept' );
		self::assertNull( $state['going'] );
		$audit = (array) get_option( 'ab_mcp_audit', array() );
		self::assertCount( $log + 1, $audit, 'one entry in the log' );
		self::assertSame( 'restore_point_back', end( $audit )['tool'] );

		// Again: nothing changes.
		$before = self::content();
		$again  = AB_MCP_Restore_Points::go_back( $number, self::a_run() );
		self::assertIsArray( $again, $again instanceof WP_Error ? $again->get_error_message() : '' );
		self::assertSame( array( 7, 0, 0 ), array( $again['written'], $again['trash'], $again['kept'] ), 'what lies in the trash already counts nowhere (B8 after Codex)' );
		self::assertSame( $before, self::content(), 'a second «Back to» changes nothing' );
		// A1, the limit of sentence 48b: the imported post lies in the trash, not deleted, and comes back from there.
		self::assertSame( 'trash', $wpdb->get_var( $wpdb->prepare( "SELECT post_status FROM {$wpdb->posts} WHERE ID = %d", $direct ) ), 'A1: in the trash, not deleted' );
		clean_post_cache( $direct );
		self::assertInstanceOf( \WP_Post::class, wp_untrash_post( $direct ), 'A1: it can be restored from the trash' );
		self::assertNotSame( 'trash', $wpdb->get_var( $wpdb->prepare( "SELECT post_status FROM {$wpdb->posts} WHERE ID = %d", $direct ) ) );
	}

	/* ---------------------------------------------------------------- Z2 */

	public function testAnErrorAfterTheKthObjectLeavesEverythingAsBefore(): void {
		$ids    = self::three_changed();
		$before = self::everything();
		self::seam(
			array(
				array(
					'method' => 'put_back',
					'nth'    => 2,
					'kind'   => 'return',
					'value'  => 'database',
				),
			)
		);
		self::refused( 'ab_mcp_restore_not_finished', self::NOT_FINISHED, AB_MCP_Restore_Points::go_back( $ids['point'], self::a_run() ) );
		self::assertSame( $before, self::everything(), 'the first object written goes back with the rollback' );
		self::whole_again( $ids );
	}

	public function testAnImageThatIsNotThatOfItsShaChangesNothing(): void {
		global $wpdb;
		$ids = self::three_changed();
		$sha = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT sha FROM `' . AB_MCP_Restore_Points::table( 'marks' ) . "` WHERE object_id = %s AND point = %d", (string) $ids['pages'][1], $ids['point'] ) );
		self::assertSame( 64, strlen( $sha ) );
		$wpdb->query( $wpdb->prepare( 'UPDATE `' . AB_MCP_Restore_Points::table( 'images' ) . "` SET data = 'AAAA' WHERE sha = %s", $sha ) );
		$before = self::everything();
		self::refused( 'ab_mcp_restore_image', self::CANNOT_PUT_BACK, AB_MCP_Restore_Points::go_back( $ids['point'], self::a_run() ) );
		self::assertSame( $before, self::everything() );
	}

	public function testAnotherPostUnderTheIdChangesNothing(): void {
		global $wpdb;
		$ids = self::three_changed();
		$id  = $ids['pages'][1];
		self::assertNotEmpty( wp_delete_post( $id, true ) );
		$now = gmdate( 'Y-m-d H:i:s' );
		self::assertSame(
			1,
			$wpdb->insert(
				$wpdb->posts,
				array(
					'ID'                    => $id,
					'post_title'            => 'Another post under the id',
					'post_content'          => '',
					'post_excerpt'          => '',
					'to_ping'               => '',
					'pinged'                => '',
					'post_content_filtered' => '',
					'post_type'             => 'page',
					'post_status'           => 'publish',
					'post_date'             => $now,
					'post_date_gmt'         => $now,
					'post_modified'         => $now,
					'post_modified_gmt'     => $now,
					'guid'                  => 'https://other.example/?page_id=' . $id,
				)
			)
		);
		$before = self::everything();
		self::refused( 'ab_mcp_restore_image', self::CANNOT_PUT_BACK, AB_MCP_Restore_Points::go_back( $ids['point'], self::a_run() ) );
		self::assertSame( $before, self::everything() );
	}

	public function testAMetaIdOfTheImageTakenByAnotherPostChangesNothing(): void {
		global $wpdb;
		$ids   = self::three_changed();
		$id    = $ids['pages'][1];
		$other = self::page( 'Not changed through WordPress' );
		$mid   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = 'ab_z2'", $id ) );
		self::assertGreaterThan( 0, $mid );
		self::assertTrue( delete_post_meta( $id, 'ab_z2' ) );
		self::assertSame( 1, $wpdb->insert( $wpdb->postmeta, array( 'meta_id' => $mid, 'post_id' => $other, 'meta_key' => 'ab_z2_other', 'meta_value' => 'past WordPress' ) ) );
		$before = self::everything();
		self::refused( 'ab_mcp_restore_image', self::CANNOT_PUT_BACK, AB_MCP_Restore_Points::go_back( $ids['point'], self::a_run() ) );
		self::assertSame( $before, self::everything() );
	}

	public function testTheTimeOfTheRunEndsItWithTheNumberOfObjects(): void {
		$max = ini_get( 'max_execution_time' );
		try {
			foreach ( array( '0' => 300, '30' => 25, '3' => 1, '1000' => 300 ) as $limit => $seconds ) {
				ini_set( 'max_execution_time', (string) $limit );
				self::assertSame( $seconds, AB_MCP_Restore_Points::time_limit(), 'max_execution_time ' . $limit );
			}
		} finally {
			ini_set( 'max_execution_time', (string) $max );
		}
		$ids    = self::three_changed();
		$before = self::everything();
		self::seam(
			array(
				array(
					'method' => 'put_back',
					'nth'    => 1,
					'kind'   => 'before',
					'before' => static function () {
						sleep( 2 );
					},
				),
			)
		);
		$run          = self::a_run();
		$run['until'] = time() + 1;
		self::refused(
			'ab_mcp_restore_too_big',
			'Going back did not work: it covers 3 changes, more than this server can manage in one go. Nothing was changed. Use your host\'s staging function to make a new staging copy of your live site, and work on that one.',
			AB_MCP_Restore_Points::go_back( $ids['point'], $run )
		);
		self::assertSame( $before, self::everything() );
		self::whole_again( $ids );
	}

	public function testAProcessThatEndsWithinTheTransactionChangesNothing(): void {
		$ids    = self::three_changed();
		$before = self::everything();
		AB_MCP_IT_Process::abort(
			'a',
			array(
				'seams' => array(
					array(
						'owner'    => AB_MCP_Restore_Points::class,
						'property' => 'naht_restore_points',
						'real'     => 'AB_MCP_Restore_Points_Calls',
						'faults'   => array(
							array(
								'method' => 'put_back',
								'nth'    => 2,
								'kind'   => 'abort',
								'when'   => 'after',
								'point'  => 'mitten-im-zurueckgehen',
								'mode'   => 'shutdown',
							),
						),
					),
				),
				'calls' => array(
					array(
						'call' => 'AB_MCP_Restore_Points::go_back',
						'args' => array( $ids['point'], self::a_run() ),
					),
				),
			)
		);
		AB_MCP_Restore_Points::forget();
		self::assertSame( $before, self::everything(), 'the rollback took the two objects back' );
		self::whole_again( $ids );
	}

	public function testATableThatIsNoLongerInnoDbChangesNothingAndAnAlterWaitsForTheEnd(): void {
		global $wpdb;
		$ids = self::three_changed();
		self::assertNotFalse( $wpdb->query( "ALTER TABLE {$wpdb->termmeta} ENGINE=MyISAM" ) );
		try {
			AB_MCP_Restore_Points::forget();
			self::assertSame( 'engine', AB_MCP_Restore_Points::obstacle()['why'], 'the card says sentence 45 before the click' );
			$before = self::everything();
			self::refused(
				'ab_mcp_restore_engine',
				sprintf( 'Restore points do not work on this copy yet: its database lacks something they need. Once it is there, reload this page and try again. Technical detail: the database table %1$s uses %2$s. Restore points need InnoDB (ALTER TABLE %1$s ENGINE=InnoDB).', $wpdb->termmeta, 'MyISAM' ),
				AB_MCP_Restore_Points::go_back( $ids['point'], self::a_run() )
			);
			self::assertSame( $before, self::everything() );
		} finally {
			$wpdb->query( "ALTER TABLE {$wpdb->termmeta} ENGINE=InnoDB" );
			AB_MCP_Restore_Points::forget();
		}

		// An ALTER from another connection waits until the transaction ends.
		$child  = null;
		$waited = null;
		self::seam(
			array(
				array(
					'method' => 'put_back',
					'nth'    => 1,
					'kind'   => 'before',
					'before' => static function () use ( &$child, &$waited ) {
						global $wpdb;
						$child  = self::start( array( array( 'call' => 'AB_MCP_Restore_Points_Calls::select', 'args' => array( "ALTER TABLE `{$wpdb->postmeta}` COMMENT = 'ab z2'" ) ) ) );
						$waited = self::until_altering( $child );
					},
				),
			)
		);
		try {
			$result = AB_MCP_Restore_Points::go_back( $ids['point'], self::a_run() );
			self::assertIsArray( $result, $result instanceof WP_Error ? $result->get_error_message() : '' );
			self::assertNotNull( $child );
			$done = self::finish( $child );
			self::assertSame( 'waiting', $waited, 'the ALTER waited for the metadata lock of the transaction' );
			self::assertSame( 0, $done['exit'], $done['stderr'] );
			self::assertSame( 'ab z2', (string) $wpdb->get_var( $wpdb->prepare( 'SELECT TABLE_COMMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $wpdb->postmeta ) ), 'and ran after its end' );
			foreach ( $ids['pages'] as $i => $id ) {
				self::assertSame( $ids['at'][ $i ], self::rows( $id ) );
			}
		} finally {
			$wpdb->query( "ALTER TABLE `{$wpdb->postmeta}` COMMENT = ''" );
		}
	}

	public function testAPostChangedPastWordPressStaysAndTheRestGoesBack(): void {
		global $wpdb;
		$ids  = self::three_changed();
		$time = (int) $ids['time'] + 5;
		$wpdb->update(
			$wpdb->posts,
			array(
				'post_title'        => 'Past WordPress',
				'post_modified'     => get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $time ) ),
				'post_modified_gmt' => gmdate( 'Y-m-d H:i:s', $time ),
			),
			array( 'ID' => $ids['unmarked'] )
		);
		wp_cache_flush();
		$past = self::rows( $ids['unmarked'] );
		AB_MCP_Restore_Points::forget();
		self::assertStringContainsString( '3 changes made on the copy after', self::question( $ids['point'] ) );
		self::assertStringContainsString( '1 change cannot be taken back and stays.', self::question( $ids['point'] ), 'the question counts it with sentence 24 (B4 after Codex)' );
		$result = AB_MCP_Restore_Points::go_back( $ids['point'], self::a_run() );
		self::assertIsArray( $result, $result instanceof WP_Error ? $result->get_error_message() : '' );
		self::assertSame( array( 3, 0, 1 ), array( $result['written'], $result['trash'], $result['kept'] ), 'the three go back, the one changed past WordPress stays' );
		self::assertSame( $past, self::rows( $ids['unmarked'] ), 'sentence 48b: it stays as it is' );
		foreach ( $ids['pages'] as $i => $id ) {
			self::assertSame( $ids['at'][ $i ], self::rows( $id ) );
		}
		AB_MCP_Restore_Points::forget();
		self::assertSame( 0, AB_MCP_Restore_Points::read_state()['points'][ $ids['point'] ]['incomplete'], 'the point stays whole: no sentence 46' );
	}

	public function testTheConnectionLostBeforeTheCommitIsNotClearAndChangesNothing(): void {
		$ids    = self::three_changed();
		$before = self::everything();
		self::seam(
			array(
				array(
					'method' => 'commit',
					'kind'   => 'return',
					'value'  => '',
				),
			)
		);
		self::refused( 'ab_mcp_restore_unclear', self::UNCLEAR, AB_MCP_Restore_Points::go_back( $ids['point'], self::a_run() ) );
		AB_MCP_Test_Seam::restore_all();
		AB_MCP_Restore_Points::forget();
		self::assertSame( $before, self::everything(), 'the new connection took the transaction back' );
		self::whole_again( $ids );
	}

	public function testTheConnectionLostAfterTheCommitGivesTheResultFromReadingAgain(): void {
		$ids = self::three_changed();
		self::seam(
			array(
				array(
					'method' => 'commit',
					'kind'   => 'half',
					'keep'   => 0,
				),
			)
		);
		$run    = self::a_run();
		$result = AB_MCP_Restore_Points::go_back( $ids['point'], $run );
		self::assertIsArray( $result, $result instanceof WP_Error ? $result->get_error_message() : '' );
		self::assertSame( array( $run['id'], 3, 0, 0 ), array( $result['run'], $result['written'], $result['trash'], $result['kept'] ) );
		foreach ( $ids['pages'] as $i => $id ) {
			self::assertSame( $ids['at'][ $i ], self::rows( $id ) );
		}
	}

	public function testWhereReadingAgainFailsItIsNotClearAndTheResultStandsForTheCard(): void {
		$ids = self::three_changed();
		self::seam(
			array(
				array(
					'method' => 'commit',
					'kind'   => 'half',
					'keep'   => 0,
				),
				array(
					'method' => 'reconnect_row',
					'kind'   => 'return',
					'value'  => null,
				),
			)
		);
		$run = self::a_run();
		self::refused( 'ab_mcp_restore_unclear', self::UNCLEAR, AB_MCP_Restore_Points::go_back( $ids['point'], $run ) );
		AB_MCP_Test_Seam::restore_all();
		AB_MCP_Restore_Points::forget();
		$result = AB_MCP_Restore_Points::read_state()['result'];
		self::assertSame( array( $run['id'], 3 ), array( $result['run'], $result['written'] ), 'the card finds the result of this run' );
		foreach ( $ids['pages'] as $i => $id ) {
			self::assertSame( $ids['at'][ $i ], self::rows( $id ) );
		}
	}

	/* ------------------------------------------ after Codex (S1-2 end) */

	public function testAnObjectThatEndsAfterTheTimeOfTheRunChangesNothing(): void {
		$ids    = self::three_changed();
		$before = self::everything();
		self::seam(
			array(
				array(
					'method' => 'put_back',
					'nth'    => 3,
					'kind'   => 'before',
					'before' => static function () {
						sleep( 3 );
					},
				),
			)
		);
		$run          = self::a_run();
		$run['until'] = time() + 2;
		$answer       = AB_MCP_Restore_Points::go_back( $ids['point'], $run );
		self::assertInstanceOf( WP_Error::class, $answer, 'the last object ended after the time of the run: no result, no COMMIT (B1 after Codex)' );
		self::assertSame( 'ab_mcp_restore_too_big', $answer->get_error_code(), $answer->get_error_message() );
		self::assertSame( $before, self::everything(), 'the card says sentence 49 only for a run that changed nothing' );
		self::whole_again( $ids );
	}

	public function testAPostMadeSinceInACategoryLeavesItsCountAsAtThePoint(): void {
		$made = wp_insert_term( 'B2 alone', 'category' );
		self::assertIsArray( $made );
		$tt    = (int) $made['term_taxonomy_id'];
		$point = AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() );
		self::assertIsArray( $point );
		$at  = self::counts( array( $tt ) );
		$new = self::page( 'B2 made after the point', array(), 'post', array( (int) $made['term_id'] ) );
		self::assertSame( $at[ $tt ] + 1, self::counts( array( $tt ) )[ $tt ] );
		AB_MCP_Restore_Points::forget();
		$result = AB_MCP_Restore_Points::go_back( (int) $point['number'], self::a_run() );
		self::assertIsArray( $result, $result instanceof WP_Error ? $result->get_error_message() : '' );
		self::assertSame( 'trash', get_post_status( $new ) );
		self::assertSame( $at, self::counts( array( $tt ) ), 'the count of the category as at the point (B2 after Codex)' );
	}

	public function testAScheduledPostPutBackIsPublishedAtItsDateAgain(): void {
		$at = time() + 2 * DAY_IN_SECONDS;
		$id = self::page( 'B3 scheduled', array(), 'post', array(), self::scheduled( $at ) );
		self::assertSame( $at, wp_next_scheduled( 'publish_future_post', array( $id ) ) );
		$point = AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() );
		self::assertIsArray( $point );
		self::assertIsInt( wp_update_post( array_merge( array( 'ID' => $id ), self::scheduled( $at + DAY_IN_SECONDS ) ), true ) );
		self::assertSame( $at + DAY_IN_SECONDS, wp_next_scheduled( 'publish_future_post', array( $id ) ), 'WordPress moved it' );
		AB_MCP_Restore_Points::forget();
		$result = AB_MCP_Restore_Points::go_back( (int) $point['number'], self::a_run() );
		self::assertIsArray( $result, $result instanceof WP_Error ? $result->get_error_message() : '' );
		self::assertSame( array( 'future', gmdate( 'Y-m-d H:i:s', $at ) ), array( get_post_status( $id ), get_post( $id )->post_date_gmt ) );
		self::assertSame( $at, wp_next_scheduled( 'publish_future_post', array( $id ) ), 'published at the date it has again (B3 after Codex)' );
	}

	public function testACategoryWhoseOldSlugAnotherOneTookChangesNothing(): void {
		global $wpdb;
		\AB_MCP_Settings::set( \AB_MCP_Site_Mode::KEY, \AB_MCP_Site_Mode::FULL );
		$made = wp_insert_term( 'A3 news', 'category', array( 'slug' => 'ab-a3-news' ) );
		self::assertIsArray( $made );
		$first = AB_MCP_Restore_Points::first_point();
		self::assertIsArray( $first, 'the first point is set: ' . ( is_string( $first ) ? $first : '' ) );
		self::tool( 'wp_update_term', array( 'term_id' => (int) $made['term_id'], 'taxonomy' => 'category', 'slug' => 'ab-a3-updates' ) );
		$other = wp_insert_term( 'A3 news by hand', 'category', array( 'slug' => 'ab-a3-news' ) );
		self::assertIsArray( $other, 'a person takes the slug that became free' );
		AB_MCP_Restore_Points::forget();
		$before = self::everything();
		$terms  = $wpdb->get_results( "SELECT term_id, slug FROM {$wpdb->terms} WHERE slug LIKE 'ab-a3-%' ORDER BY term_id", ARRAY_A );
		self::refused( 'ab_mcp_restore_image', self::CANNOT_PUT_BACK, AB_MCP_Restore_Points::go_back( (int) $first['number'], self::a_run() ) );
		self::assertSame( $before, self::everything() );
		self::assertSame( $terms, $wpdb->get_results( "SELECT term_id, slug FROM {$wpdb->terms} WHERE slug LIKE 'ab-a3-%' ORDER BY term_id", ARRAY_A ), 'no two categories with one archive path (A3 after Codex)' );
	}

	public function testTwoCategoriesThatPassedASlugOnGoBackBoth(): void {
		global $wpdb;
		\AB_MCP_Settings::set( \AB_MCP_Site_Mode::KEY, \AB_MCP_Site_Mode::FULL );
		$news    = wp_insert_term( 'AS news', 'category', array( 'slug' => 'ab-as-news' ) );
		$archive = wp_insert_term( 'AS archive', 'category', array( 'slug' => 'ab-as-archiv' ) );
		self::assertIsArray( $news );
		self::assertIsArray( $archive );
		$news    = (int) $news['term_id'];
		$archive = (int) $archive['term_id'];
		self::assertLessThan( $archive, $news, 'the category that frees its slug comes first' );
		$first = AB_MCP_Restore_Points::first_point();
		self::assertIsArray( $first, 'the first point is set: ' . ( is_string( $first ) ? $first : '' ) );
		// The assistant frees the slug of the first and gives it to the second.
		self::tool( 'wp_update_term', array( 'term_id' => $news, 'taxonomy' => 'category', 'slug' => 'ab-as-aktuell' ) );
		self::tool( 'wp_update_term', array( 'term_id' => $archive, 'taxonomy' => 'category', 'slug' => 'ab-as-news' ) );
		AB_MCP_Restore_Points::forget();
		$result = AB_MCP_Restore_Points::go_back( (int) $first['number'], self::a_run() );
		self::assertIsArray( $result, $result instanceof WP_Error ? $result->get_error_message() : '' );
		self::assertSame( 2, $result['written'] );
		self::assertSame(
			array(
				array(
					'term_id' => (string) $news,
					'slug'    => 'ab-as-news',
				),
				array(
					'term_id' => (string) $archive,
					'slug'    => 'ab-as-archiv',
				),
			),
			$wpdb->get_results( "SELECT term_id, slug FROM {$wpdb->terms} WHERE slug LIKE 'ab-as-%' ORDER BY term_id", ARRAY_A ),
			'both slugs as at the point: only the state after writing back counts (A after the confirmation by Codex)'
		);
	}

	public function testAThemeSwitchThatMapsNoWidgetLeavesAWidgetMovedByHandAfterIt(): void {
		\AB_MCP_Settings::set( \AB_MCP_Site_Mode::KEY, \AB_MCP_Site_Mode::FULL );
		update_option(
			'widget_text',
			array(
				2              => array(
					'title'  => 'AW',
					'text'   => 'A widget a person moves.',
					'filter' => false,
					'visual' => false,
				),
				'_multiwidget' => 1,
			)
		);
		// This process's copy of the widget areas is that of its start, maybe
		// of an earlier test: switch_theme() would keep it with the theme.
		$GLOBALS['sidebars_widgets'] = null;
		switch_theme( 'twentytwentyfive' );
		// The next request of the site settles the switch before the point,
		// with the widget areas of the theme (none, as twentytwentyfour).
		self::assertSame( 200, AB_MCP_IT_Sites::request( 'a', 'GET', '/', array(), null, 'none' )['status'] );
		wp_cache_flush();
		self::assertSame( '', (string) ( self::option_row( 'theme_switched' )['option_value'] ?? '' ), 'the switch settled before the point' );
		$first = AB_MCP_Restore_Points::first_point();
		self::assertIsArray( $first, 'the first point is set: ' . ( is_string( $first ) ? $first : '' ) );
		$at = self::option_row( 'sidebars_widgets' );
		self::assertIsArray( $at );
		// Two themes with the same widget areas: the switch, settled by its
		// test requests, maps no widget.
		self::tool( 'wp_activate_theme', array( 'theme' => 'twentytwentyfour' ) );
		self::assertSame( 'twentytwentyfour', self::option_row( 'stylesheet' )['option_value'], 'the theme was switched' );
		self::assertSame( '', (string) ( self::option_row( 'theme_switched' )['option_value'] ?? '' ), 'the test requests settled the switch' );
		self::assertSame( $at, self::option_row( 'sidebars_widgets' ), 'the switch mapped no widget' );
		// A person moves a widget afterwards.
		$areas                        = (array) maybe_unserialize( $at['option_value'] );
		$areas['wp_inactive_widgets'] = array_values( array_diff( (array) $areas['wp_inactive_widgets'], array( 'text-2' ) ) );
		$areas['ab-aw-area']          = array( 'text-2' );
		self::assertTrue( update_option( 'sidebars_widgets', $areas ) );
		$moved = self::option_row( 'sidebars_widgets' );
		AB_MCP_Restore_Points::forget();
		$result = AB_MCP_Restore_Points::go_back( (int) $first['number'], self::a_run() );
		self::assertIsArray( $result, $result instanceof WP_Error ? $result->get_error_message() : '' );
		self::assertSame( 'twentytwentyfive', self::option_row( 'stylesheet' )['option_value'], 'the theme as at the point' );
		self::assertSame( $moved, self::option_row( 'sidebars_widgets' ), 'the widget a person moved stays: the switch did not change the areas (A after the confirmation by Codex)' );
	}

	/* ------------------------------------------ after GitHub-Codex on #204 */

	public function testAPostTrashedAfterThePointComesBackWithItsCommentsAsTheyWere(): void {
		global $wpdb;
		$ids = self::trashed_with_comments();
		// A comment changed while the post lies in the trash stays as it is.
		self::assertSame( 1, (int) $wpdb->update( $wpdb->comments, array( 'comment_approved' => 'spam' ), array( 'comment_ID' => $ids['later'] ) ) );
		AB_MCP_Restore_Points::forget();
		// The comments table is under the metadata lock of the transaction
		// from its beginning, as the others: an ALTER from another connection
		// before the first object waits for its end.
		$child  = null;
		$waited = null;
		self::seam(
			array(
				array(
					'method' => 'put_back',
					'nth'    => 1,
					'kind'   => 'before',
					'before' => static function () use ( &$child, &$waited ) {
						global $wpdb;
						$child  = self::start( array( array( 'call' => 'AB_MCP_Restore_Points_Calls::select', 'args' => array( "ALTER TABLE `{$wpdb->comments}` COMMENT = 'ab gh204'" ) ) ) );
						$waited = self::until_altering( $child );
					},
				),
			)
		);
		try {
			$result = AB_MCP_Restore_Points::go_back( $ids['point'], self::a_run() );
			self::assertIsArray( $result, $result instanceof WP_Error ? $result->get_error_message() : '' );
			self::assertNotNull( $child );
			$done = self::finish( $child );
			self::assertSame( 'waiting', $waited, 'the ALTER of the comments table waited for the metadata lock of the transaction' );
			self::assertSame( 0, $done['exit'], $done['stderr'] );
		} finally {
			$wpdb->query( "ALTER TABLE `{$wpdb->comments}` COMMENT = ''" );
		}
		self::assertSame( 'publish', get_post_status( $ids['post'] ) );
		self::assertSame( array( '1', '0', 'spam', '1' ), self::approval( array( $ids['approved'], $ids['pending'], $ids['later'], $ids['other'] ) ), 'each comment as before the trash, as an untrash puts it back; the one changed since stays' );
		self::assertSame( array(), get_post_meta( $ids['post'], '_wp_trash_meta_comments_status' ), 'the map is gone, as after an untrash' );
	}

	public function testAPublishedPostWithAnApprovedAndAPendingCommentTrashedAfterThePointComesBackWithBoth(): void {
		$post     = self::page( 'GH204 F1 normal case', array(), 'post' );
		$approved = self::comment( $post, '1' );
		$pending  = self::comment( $post, '0' );
		$point    = AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() );
		self::assertIsArray( $point );
		self::assertInstanceOf( \WP_Post::class, wp_trash_post( $post ) );
		self::assertSame( array( 'post-trashed', 'post-trashed' ), self::approval( array( $approved, $pending ) ) );
		AB_MCP_Restore_Points::forget();
		$result = AB_MCP_Restore_Points::go_back( (int) $point['number'], self::a_run() );
		self::assertIsArray( $result, $result instanceof WP_Error ? $result->get_error_message() : '' );
		self::assertSame( 'publish', get_post_status( $post ) );
		self::assertSame( array( '1', '0' ), self::approval( array( $approved, $pending ) ), 'approved and pending again, not post-trashed (GitHub-Codex F1 on #204)' );
		self::assertSame( array(), get_post_meta( $post, '_wp_trash_meta_comments_status' ), 'the map is gone, as after an untrash' );
	}

	public function testBackToAPointBeforeANewPermalinkStructureDropsTheRulesOfTheNewOne(): void {
		global $wp_rewrite;
		\AB_MCP_Settings::set( \AB_MCP_Site_Mode::KEY, \AB_MCP_Site_Mode::FULL );
		$old = (string) get_option( 'permalink_structure' );
		$new = '/ab-f3/%post_id%/';
		self::assertNotSame( $new, $old );
		$point = AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() );
		self::assertIsArray( $point );
		try {
			// The assistant changes the structure and has the rules made anew.
			$answer = AB_MCP_REST_Controller::run_tool(
				'wp_update_option',
				array(
					'capability' => 'manage_options',
					'callback'   => static function () use ( $wp_rewrite, $new ) {
						$wp_rewrite->set_permalink_structure( $new );
						flush_rewrite_rules( false );
						return array( 'updated' => true );
					},
				),
				array()
			);
			self::assertSame( array( 'updated' => true ), $answer, is_wp_error( $answer ) ? $answer->get_error_message() : '' );
			self::assertStringContainsString( 'ab-f3/', (string) ( self::option_row( 'rewrite_rules' )['option_value'] ?? '' ), 'the rules of the new structure are stored' );
			AB_MCP_Restore_Points::forget();
			$result = AB_MCP_Restore_Points::go_back( (int) $point['number'], self::a_run() );
			self::assertIsArray( $result, $result instanceof WP_Error ? $result->get_error_message() : '' );
			self::assertSame( $old, (string) ( self::option_row( 'permalink_structure' )['option_value'] ?? '' ), 'the structure as at the point' );
			self::assertSame( '', (string) ( self::option_row( 'rewrite_rules' )['option_value'] ?? '' ), 'the rules of the newer structure are gone: the next request makes them from the one put back (GitHub-Codex F3 on #204)' );
		} finally {
			wp_cache_flush();
			$wp_rewrite->init();
		}
	}

	public function testBackToAPointBeforeAThemeSwitchDropsTheRulesOfTheNewTheme(): void {
		global $wp_rewrite;
		\AB_MCP_Settings::set( \AB_MCP_Site_Mode::KEY, \AB_MCP_Site_Mode::FULL );
		$structure = (string) get_option( 'permalink_structure' );
		// Each theme brings a route of its own, as a theme with its own
		// content types does (rules exist with pretty permalinks only).
		$route = static function ( $rules ) {
			return array( 'ab-rw-' . get_stylesheet() . '/?$' => 'index.php?pagename=ab-rw' ) + (array) $rules;
		};
		add_filter( 'rewrite_rules_array', $route );
		try {
			$wp_rewrite->set_permalink_structure( '/%postname%/' );
			$GLOBALS['sidebars_widgets'] = null;
			switch_theme( 'twentytwentyfive' );
			self::assertSame( 200, AB_MCP_IT_Sites::request( 'a', 'GET', '/', array(), null, 'none' )['status'] );
			wp_cache_flush();
			flush_rewrite_rules( false );
			self::assertStringContainsString( 'ab-rw-twentytwentyfive', (string) ( self::option_row( 'rewrite_rules' )['option_value'] ?? '' ) );
			$first = AB_MCP_Restore_Points::first_point();
			self::assertIsArray( $first, 'the first point is set: ' . ( is_string( $first ) ? $first : '' ) );
			// The assistant switches the theme; the request that settles the
			// switch makes the rules anew with it (check_theme_switched()).
			self::tool( 'wp_activate_theme', array( 'theme' => 'twentytwentyfour' ) );
			self::assertSame( 'twentytwentyfour', self::option_row( 'stylesheet' )['option_value'], 'the theme was switched' );
			wp_cache_flush();
			flush_rewrite_rules( false );
			$rules = (string) ( self::option_row( 'rewrite_rules' )['option_value'] ?? '' );
			self::assertStringContainsString( 'ab-rw-twentytwentyfour', $rules, 'the rules of the new theme are stored' );
			self::assertStringNotContainsString( 'ab-rw-twentytwentyfive', $rules );
			AB_MCP_Restore_Points::forget();
			$result = AB_MCP_Restore_Points::go_back( (int) $first['number'], self::a_run() );
			self::assertIsArray( $result, $result instanceof WP_Error ? $result->get_error_message() : '' );
			self::assertSame( 'twentytwentyfive', self::option_row( 'stylesheet' )['option_value'], 'the theme as at the point' );
			self::assertSame( '', (string) ( self::option_row( 'theme_switched' )['option_value'] ?? '' ), 'no switch is left to settle: WordPress would not make the rules anew' );
			self::assertSame( '', (string) ( self::option_row( 'rewrite_rules' )['option_value'] ?? '' ), 'the rules of the newer theme are gone (GitHub-Codex on 215d7f1a)' );
			// The next request makes them with the theme put back: its route
			// resolves again.
			wp_cache_flush();
			self::assertArrayHasKey( 'ab-rw-twentytwentyfive/?$', (array) $wp_rewrite->wp_rewrite_rules() );
		} finally {
			remove_filter( 'rewrite_rules_array', $route );
			$wp_rewrite->set_permalink_structure( $structure );
			wp_cache_flush();
			$wp_rewrite->init();
		}
	}

	public function testACommentsTableThatIsNotInnoDbChangesNothing(): void {
		global $wpdb;
		$ids = self::trashed_with_comments();
		self::assertNotFalse( $wpdb->query( "ALTER TABLE {$wpdb->comments} ENGINE=MyISAM" ) );
		try {
			AB_MCP_Restore_Points::forget();
			$before = self::everything();
			self::refused(
				'ab_mcp_restore_engine',
				sprintf( 'Restore points do not work on this copy yet: its database lacks something they need. Once it is there, reload this page and try again. Technical detail: the database table %1$s uses %2$s. Restore points need InnoDB (ALTER TABLE %1$s ENGINE=InnoDB).', $wpdb->comments, 'MyISAM' ),
				AB_MCP_Restore_Points::go_back( $ids['point'], self::a_run() )
			);
			self::assertSame( $before, self::everything() );
			self::assertSame( 'trash', get_post_status( $ids['post'] ) );
			self::assertSame( array( 'post-trashed', 'post-trashed', 'post-trashed' ), self::approval( array( $ids['approved'], $ids['pending'], $ids['later'] ) ) );
		} finally {
			$wpdb->query( "ALTER TABLE {$wpdb->comments} ENGINE=InnoDB" );
			AB_MCP_Restore_Points::forget();
		}
	}

	public function testWithAShopBeforeWooCommerce108EveryProductGetsItsCachesEmptiedAndTheLogSaysSo(): void {
		$ids = self::products();
		try {
			\WC_Data_Store::$lookup = false;
			$entry                  = self::back_with_products( $ids['point'], $ids['products'] );
			self::assertSame( array(), \WC_Data_Store::$refreshed );
			self::assertSame( $ids['products'], $GLOBALS['ab_it_wc_transients'], 'every product its caches emptied' );
			self::assertStringContainsString( 'The run after it failed at shop', $entry['message'], 'the log says the lookup rows were not written again' );
		} finally {
			\WC_Data_Store::$lookup = true;
		}
	}

	public function testAnExceptionAtOneProductLeavesTheOthersAndTheLogSaysSo(): void {
		$ids = self::products();
		try {
			\WC_Data_Store::$throws = array( $ids['products'][0] );
			$entry                  = self::back_with_products( $ids['point'], $ids['products'] );
			self::assertSame( array( $ids['products'][1] ), \WC_Data_Store::$refreshed, 'the second gets its lookup row' );
			self::assertSame( $ids['products'], $GLOBALS['ab_it_wc_transients'], 'both their caches emptied' );
			self::assertStringContainsString( 'The run after it failed at shop', $entry['message'] );
		} finally {
			\WC_Data_Store::$throws = array();
		}
	}

	/* -------------------------------------------- Z4, n3 (part 2b) */

	public function testTheQuestionNamesWhatStaysAndTheNoteCountsIt(): void {
		global $wpdb;
		// Without what stays, with n3: a field changed through WordPress, then past it.
		$page  = self::page( 'n3 at the point', array( 'ab_n3' => 'at the point' ) );
		$image = (int) wp_insert_attachment( array( 'post_title' => 'An image at the point', 'post_mime_type' => 'image/png', 'post_status' => 'inherit' ), false, 0 );
		self::assertGreaterThan( 0, $image );
		$point = AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() );
		self::assertIsArray( $point );
		$number = (int) $point['number'];
		$at     = self::rows( $page );
		self::assertTrue( (bool) update_post_meta( $page, 'ab_n3', 'through WordPress' ) );
		self::assertSame( 1, $wpdb->update( $wpdb->postmeta, array( 'meta_value' => 'past WordPress by a plugin' ), array( 'post_id' => $page, 'meta_key' => 'ab_n3' ) ) );
		wp_cache_flush();
		AB_MCP_Restore_Points::forget();
		$when     = self::when( (int) $point['time'] );
		$question = self::question( $number );
		self::assertStringContainsString( 'Go back to ' . $when . '? 1 change made on the copy after ' . $when . ' will be taken back.', $question );
		self::assertStringNotContainsString( 'cannot be taken back', $question, 'nothing stays: no sentence 24' );
		self::assertStringContainsString( 'Pages and posts made since then go to the trash. New images stay in the media library, and deleted ones do not come back.', $question, 'a site with a trash: sentence 23' );
		self::assertStringNotContainsString( 'Pages and posts made since then stay, because the trash is turned off on this copy. New images stay in the media library, and deleted ones do not come back.', $question, 'not 23b' );
		foreach ( array(
			'Image files, plugins, themes, users, comments, orders and the sales numbers of products. Settings and categories go back only where the AI changed them.',
			'Some plugins write changes straight into the database. Those changes stay. If the same page, post or product was also changed in WordPress, it goes back completely. Pages and posts added straight into the database since then also go to the trash. You can restore them from there. If the trash is turned off on this copy, new pages and posts stay.',
			'Do not edit the copy until this is done.',
		) as $sentence ) {
			self::assertStringContainsString( $sentence, $question, 'sentences 48, 48b and 54' );
		}
		$result = AB_MCP_Restore_Points::back_to( $number, self::admin() );
		self::assertIsArray( $result, $result instanceof WP_Error ? $result->get_error_message() : '' );
		self::assertSame( $at, self::rows( $page ), 'n3: the page stands wholly as at the point, its field written past WordPress too' );
		$card = self::card_text();
		self::assertStringContainsString( 'Done: the copy is back at ' . $when . '. Put back: 1. Moved to the trash: 0.', $card, 'sentence 30' );
		self::assertStringNotContainsString( 'Stayed as they are', $card );

		// The three that stay: an image uploaded, an image deleted for good, a post on a site without trash.
		$point  = AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() );
		self::assertIsArray( $point );
		$number = (int) $point['number'];
		$when   = self::when( (int) $point['time'] );
		self::assertGreaterThan( 0, (int) wp_insert_attachment( array( 'post_title' => 'An image after the point', 'post_mime_type' => 'image/png', 'post_status' => 'inherit' ), false, 0 ) );
		self::assertNotEmpty( wp_delete_attachment( $image, true ) );
		$new = self::page( 'Made on a site without trash' );
		AB_MCP_Restore_Points::forget();
		self::seam(
			array(
				array(
					'method' => 'has_trash',
					'kind'   => 'return',
					'value'  => false,
				),
			)
		);
		$question = self::question( $number );
		self::assertStringContainsString( '3 changes cannot be taken back and stay.', $question, 'sentence 24 with 3' );
		self::assertStringContainsString( 'Pages and posts made since then stay, because the trash is turned off on this copy. New images stay in the media library, and deleted ones do not come back.', $question, 'Codex A: without a trash the question says, from the test «Back to» makes, that new pages and posts stay (23b)' );
		self::assertStringNotContainsString( 'Pages and posts made since then go to the trash. New images stay in the media library, and deleted ones do not come back.', $question, 'and not that they go to the trash (23)' );
		self::assertStringNotContainsString( 'will be taken back.', $question, 'nothing else goes back' );
		$result = AB_MCP_Restore_Points::back_to( $number, self::admin() );
		self::assertIsArray( $result, $result instanceof WP_Error ? $result->get_error_message() : '' );
		self::assertSame( array( 0, 0, 3 ), array( $result['written'], $result['trash'], $result['kept'] ) );
		self::assertSame( 'publish', get_post_status( $new ), 'the new post stays' );
		self::assertStringContainsString( 'Done: the copy is back at ' . $when . '. Put back: 0. Moved to the trash: 0. Stayed as they are: 3. These can be new or deleted images, new pages and posts if the trash is turned off, or pages and posts changed straight in the database.', self::card_text(), 'sentence 32 with 3' );
	}

	/* ------------------------------------------------- Z5 (part 2b) */

	public function testWhileGoingBackEveryWritingToolWaitsAndAfterItItRuns(): void {
		global $wpdb;
		\AB_MCP_Settings::set( \AB_MCP_Site_Mode::KEY, \AB_MCP_Site_Mode::FULL );
		$ids   = self::three_changed();
		$quiet = $ids['unmarked'];
		$ran   = 0;
		$tool  = array(
			'capability' => 'edit_posts',
			'callback'   => static function () use ( &$ran ) {
				++$ran;
				return array( 'updated' => true );
			},
		);
		// «Going back» as the handler writes it, its time not over.
		$raw   = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", AB_MCP_Restore_Points::OPTION ) );
		$value = unserialize( $raw );
		$value['going'] = array(
			'run'   => 'z5',
			'until' => time() + 120,
			'point' => $ids['point'],
			'time'  => $ids['time'],
		);
		$wpdb->update( $wpdb->options, array( 'option_value' => serialize( $value ) ), array( 'option_name' => AB_MCP_Restore_Points::OPTION ) );
		AB_MCP_Restore_Points::forget();
		$answer = AB_MCP_REST_Controller::run_tool( 'wp_update_post', $tool, array() );
		self::assertInstanceOf( WP_Error::class, $answer );
		self::assertSame( 'Nothing was changed: another change is running on this staging copy right now, for example going back to a restore point. Wait a minute, then call this tool again.', $answer->get_error_message(), 'sentence 37' );
		self::assertSame( 0, $ran );

		// Its time over: the tool runs.
		$value['going']['until'] = time() - 1;
		$wpdb->update( $wpdb->options, array( 'option_value' => serialize( $value ) ), array( 'option_name' => AB_MCP_Restore_Points::OPTION ) );
		AB_MCP_Restore_Points::forget();
		self::assertSame( array( 'updated' => true ), AB_MCP_REST_Controller::run_tool( 'wp_update_post', $tool, array() ) );
		self::assertSame( 1, $ran );

		// «Back to», then a change to the post without a mark: a mark of the point with the state after it.
		$result = AB_MCP_Restore_Points::back_to( $ids['point'], self::admin() );
		self::assertIsArray( $result, $result instanceof WP_Error ? $result->get_error_message() : '' );
		self::assertNull( AB_MCP_Restore_Points::read_state()['going'], '«going back» ended with the run' );
		self::assertSame( 3, self::marks_of_point( $ids['point'] ) );
		$after = self::rows( $quiet );
		AB_MCP_Restore_Points::forget();
		self::assertIsInt( wp_update_post( array( 'ID' => $quiet, 'post_title' => 'Changed after going back' ), true ) );
		self::assertSame( 4, self::marks_of_point( $ids['point'] ), 'the post without a mark has one now' );
		AB_MCP_Restore_Points::forget();
		$again = AB_MCP_Restore_Points::back_to( $ids['point'], self::admin() );
		self::assertIsArray( $again, $again instanceof WP_Error ? $again->get_error_message() : '' );
		self::assertSame( $after, self::rows( $quiet ), 'its image is the state after «Back to»' );
	}

	/* ------------------------------------------------- Z6 (part 2c) */

	public function testWhatOnlyTheAssistantChangesGoesBackAlsoAfterAChangeByHand(): void {
		\AB_MCP_Settings::set( \AB_MCP_Site_Mode::KEY, \AB_MCP_Site_Mode::FULL );
		switch_theme( 'twentytwentyfive' );
		// The switch settles before the point, as the next request would
		// settle it (widget areas, menus): else the first test request of
		// the theme tool settles it after the point, past the assistant.
		check_theme_switched();
		$made = wp_insert_term( 'Z6 at the point', 'category', array( 'description' => 'As at the point.' ) );
		self::assertIsArray( $made );
		$term = (int) $made['term_id'];
		self::assertIsInt( add_term_meta( $term, 'ab_z6', 'at the point' ) );
		update_option(
			'widget_text',
			array(
				2              => array(
					'title'  => 'At the point',
					'text'   => 'The text at the point.',
					'filter' => false,
					'visual' => false,
				),
				'_multiwidget' => 1,
			)
		);
		update_option( 'blogname', 'Z6 at the point' );
		update_option( 'blogdescription', 'Z6 at the point' );
		// A widget in an area the theme switched to has not: its switch maps
		// the areas anew (A2 after Codex).
		$areas               = (array) get_option( 'sidebars_widgets', array() );
		$areas['ab-a2-area'] = array( 'text-2' );
		update_option( 'sidebars_widgets', $areas );
		$ai_options = array( 'widget_text', 'blogname', 'template', 'stylesheet', 'sidebars_widgets' );
		$first      = AB_MCP_Restore_Points::first_point();
		self::assertIsArray( $first, 'the first point is set: ' . ( is_string( $first ) ? $first : '' ) );
		$number = (int) $first['number'];
		$at     = array( 'term' => self::term_rows( $term ) );
		foreach ( $ai_options as $name ) {
			$at[ $name ] = self::option_row( $name );
		}
		$plugins = (array) get_option( 'active_plugins', array() );

		// The assistant, with its own tools through the gate: the name of a
		// category, a widget, a setting of the site, the theme; a new
		// category; and in a call of its own cron, a transient and the list
		// of active plugins, which never go back.
		self::tool( 'wp_update_term', array( 'term_id' => $term, 'taxonomy' => 'category', 'name' => 'Z6 by the assistant' ) );
		self::tool( 'wp_update_widget', array( 'id' => 'text-2', 'settings' => array( 'title' => 'By the assistant' ) ) );
		self::tool( 'wp_update_site_settings', array( 'title' => 'Z6 by the assistant' ) );
		self::tool( 'wp_activate_theme', array( 'theme' => 'twentytwentyfour' ) );
		$new = (int) self::tool( 'wp_create_term', array( 'taxonomy' => 'category', 'name' => 'Z6 made by the assistant' ) )['term_id'];
		self::assertGreaterThan( 0, $new );
		self::tool( 'wp_update_term', array( 'term_id' => $new, 'taxonomy' => 'category', 'name' => 'Z6 made, then renamed by the assistant' ) );
		$answer = AB_MCP_REST_Controller::run_tool(
			'wp_update_option',
			array(
				'capability' => 'manage_options',
				'callback'   => static function () use ( $plugins ) {
					wp_schedule_single_event( time() + HOUR_IN_SECONDS, 'ab_z6_event' );
					set_transient( 'ab_z6', 'by the assistant', HOUR_IN_SECONDS );
					update_option( 'active_plugins', array_merge( $plugins, array( 'ab-z6/none.php' ) ) );
					add_option( 'ab_z6_new', 'made by the assistant' );
					update_option( 'ab_z6_new', 'then changed by the assistant' );
					return array( 'updated' => true );
				},
			),
			array()
		);
		self::assertSame( array( 'updated' => true ), $answer, is_wp_error( $answer ) ? $answer->get_error_message() : '' );
		self::assertSame( 'twentytwentyfour', self::option_row( 'stylesheet' )['option_value'], 'the theme was switched' );
		// A request after the switch maps the widget areas onto the new
		// theme (check_theme_switched()), past the call of the assistant (A2
		// after Codex): a test request of the switch as a rule, else the
		// next request of the site, here.
		self::assertSame( 200, AB_MCP_IT_Sites::request( 'a', 'GET', '/', array(), null, 'none' )['status'] );
		wp_cache_flush();
		self::assertNotSame( $at['sidebars_widgets'], self::option_row( 'sidebars_widgets' ), 'the switch mapped the widget areas' );
		// A person: the same category, and a setting the assistant did not touch.
		self::assertIsArray( wp_update_term( $term, 'category', array( 'name' => 'Z6 by hand after it' ) ) );
		self::assertTrue( (bool) update_term_meta( $term, 'ab_z6', 'by hand after it' ) );
		self::assertTrue( update_option( 'blogdescription', 'Z6 by hand' ) );
		$untouched = self::untouched();
		$made_new  = self::term_rows( $new );

		AB_MCP_Restore_Points::forget();
		$result = AB_MCP_Restore_Points::go_back( $number, self::a_run() );
		self::assertIsArray( $result, $result instanceof WP_Error ? $result->get_error_message() : '' );
		self::assertSame( 0, $result['kept'] );
		self::assertSame( $at['term'], self::term_rows( $term ), 'the category as at the point, with the change by hand after it' );
		foreach ( $ai_options as $name ) {
			self::assertSame( $at[ $name ], self::option_row( $name ), $name . ' as at the point' );
		}
		self::assertSame( 'Z6 by hand', self::option_row( 'blogdescription' )['option_value'], 'a setting only a person changed stays' );
		self::assertSame( $untouched, self::untouched(), 'cron, the transients and the active plugins are not touched' );
		self::assertSame( $made_new, self::term_rows( $new ), 'a new category stays as it is' );
		self::assertSame( 'then changed by the assistant', self::option_row( 'ab_z6_new' )['option_value'], 'a new option row stays as it is' );
	}

	/* ------------------------------------------------------------ helpers */

	/**
	 * A tool of the plugin through the gate, as the assistant calls it.
	 *
	 * @return array Its answer.
	 */
	private static function tool( string $name, array $args ): array {
		$registry = new \AB_MCP_Tool_Registry();
		foreach ( array( 'taxonomy-comments' => 'Taxonomy_Comments', 'widgets' => 'Widgets', 'options-settings' => 'Options_Settings', 'plugins-themes-manage' => 'Plugins_Themes_Manage' ) as $file => $class ) {
			require_once AB_MCP_DIR . 'includes/tools/class-tools-' . $file . '.php';
			( '\\AB_MCP_Tools_' . $class )::register( $registry );
		}
		// A request of its own: the switch of a theme counts its time from
		// the start of the request, and the process of the suite began long
		// before.
		$began                         = $_SERVER['REQUEST_TIME_FLOAT'] ?? null;
		$_SERVER['REQUEST_TIME_FLOAT'] = microtime( true );
		try {
			$answer = AB_MCP_REST_Controller::run_tool( $name, $registry->get( $name ), $args );
		} finally {
			$_SERVER['REQUEST_TIME_FLOAT'] = $began;
		}
		self::assertIsArray( $answer, $name . ': ' . ( is_wp_error( $answer ) ? $answer->get_error_message() : '' ) );
		return $answer;
	}

	/** A term as stored: its row, its rows in term_taxonomy without the count, its meta rows. */
	private static function term_rows( int $id ): array {
		global $wpdb;
		return array(
			'term' => $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->terms} WHERE term_id = %d", $id ), ARRAY_A ),
			'tt'   => $wpdb->get_results( $wpdb->prepare( "SELECT term_taxonomy_id, term_id, taxonomy, description, parent FROM {$wpdb->term_taxonomy} WHERE term_id = %d ORDER BY term_taxonomy_id", $id ), ARRAY_A ),
			'meta' => $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->termmeta} WHERE term_id = %d ORDER BY meta_id", $id ), ARRAY_A ),
		);
	}

	/** An option row as stored: its value and its autoload flag. */
	private static function option_row( string $name ): ?array {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( "SELECT option_value, autoload FROM {$wpdb->options} WHERE option_name = %s", $name ), ARRAY_A );
	}

	/** cron, the transients and the active plugins as stored. */
	private static function untouched(): array {
		global $wpdb;
		return array(
			'cron'           => self::option_row( 'cron' ),
			'active_plugins' => self::option_row( 'active_plugins' ),
			'transients'     => $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_%' ORDER BY option_name", ARRAY_A ),
		);
	}

	/**
	 * Three pages, a point, each changed by hand after it (title and meta);
	 * a fourth page that stays.
	 *
	 * @return array{point:int,time:int,pages:int[],at:array,unmarked:int}
	 */
	private static function three_changed(): array {
		$pages = array();
		foreach ( array( 'One', 'Two', 'Three' ) as $name ) {
			$pages[] = self::page( $name . ' at the point', array( 'ab_z2' => $name . ' at the point' ) );
		}
		$unmarked = self::page( 'Stays' );
		$point    = AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() );
		self::assertIsArray( $point );
		$at = array();
		foreach ( $pages as $i => $id ) {
			$at[ $i ] = self::rows( $id );
		}
		foreach ( $pages as $id ) {
			self::assertIsInt( wp_update_post( array( 'ID' => $id, 'post_title' => 'Changed after the point' ), true ) );
			update_post_meta( $id, 'ab_z2', 'changed after the point' );
		}
		AB_MCP_Restore_Points::forget();
		return array(
			'point'    => (int) $point['number'],
			'time'     => (int) $point['time'],
			'pages'    => $pages,
			'at'       => $at,
			'unmarked' => $unmarked,
		);
	}

	/**
	 * After a refusal at a whole point: «Back to» works, each page as at
	 * the point.
	 *
	 * @param array $ids What three_changed() gave.
	 */
	private static function whole_again( array $ids ): void {
		AB_MCP_Test_Seam::restore_all();
		AB_MCP_Restore_Points::forget();
		$result = AB_MCP_Restore_Points::go_back( $ids['point'], self::a_run() );
		self::assertIsArray( $result, $result instanceof WP_Error ? $result->get_error_message() : '' );
		self::assertSame( 3, $result['written'] );
		foreach ( $ids['pages'] as $i => $id ) {
			self::assertSame( $ids['at'][ $i ], self::rows( $id ), 'page ' . $i . ' as at the point' );
		}
	}

	/**
	 * A refusal with its code and its sentence.
	 *
	 * @param string $code     Code.
	 * @param string $sentence Message.
	 * @param mixed  $answer   What go_back() gave.
	 */
	private static function refused( string $code, string $sentence, $answer ): void {
		self::assertInstanceOf( WP_Error::class, $answer, 'refused' );
		self::assertSame( $code, $answer->get_error_code(), $answer->get_error_message() );
		self::assertSame( $sentence, $answer->get_error_message() );
	}

	/** The fields of a post scheduled for a time. */
	private static function scheduled( int $at ): array {
		return array(
			'post_status'   => 'future',
			'post_date'     => get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $at ) ),
			'post_date_gmt' => gmdate( 'Y-m-d H:i:s', $at ),
		);
	}

	/**
	 * A post with two approved and a pending comment and a comment on
	 * another post, a point, then the post in the trash.
	 *
	 * @return array{point:int,post:int,approved:int,pending:int,later:int,other:int}
	 */
	private static function trashed_with_comments(): array {
		$ids             = array( 'post' => self::page( 'GH204 with comments', array(), 'post' ) );
		$ids['approved'] = self::comment( $ids['post'], '1' );
		$ids['pending']  = self::comment( $ids['post'], '0' );
		$ids['later']    = self::comment( $ids['post'], '1' );
		$ids['other']    = self::comment( self::page( 'GH204 another post', array(), 'post' ), '1' );
		$point           = AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() );
		self::assertIsArray( $point );
		$ids['point'] = (int) $point['number'];
		self::assertInstanceOf( \WP_Post::class, wp_trash_post( $ids['post'] ) );
		self::assertSame( array( 'post-trashed', 'post-trashed', 'post-trashed', '1' ), self::approval( array( $ids['approved'], $ids['pending'], $ids['later'], $ids['other'] ) ), 'the trash set them aside' );
		self::assertSame( array( $ids['approved'] => '1', $ids['pending'] => '0', $ids['later'] => '1' ), get_post_meta( $ids['post'], '_wp_trash_meta_comments_status', true ) );
		return $ids;
	}

	/**
	 * Two products, the stand-in of the shop and a point.
	 *
	 * @return array{point:int,products:int[]}
	 */
	private static function products(): array {
		require_once __DIR__ . '/support/wc-store-stand-in.php';
		self::assertTrue( property_exists( \WC_Data_Store::class, 'lookup' ), 'the stand-in, not WooCommerce' );
		$products = array( self::page( 'GH204 first product', array(), 'product' ), self::page( 'GH204 second product', array(), 'product' ) );
		$point    = AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() );
		self::assertIsArray( $point );
		return array(
			'point'    => (int) $point['number'],
			'products' => $products,
		);
	}

	/** A comment on a post with its status; its id. */
	private static function comment( int $post, string $approved ): int {
		$id = wp_insert_comment(
			array(
				'comment_post_ID'  => $post,
				'comment_author'   => 'A reader',
				'comment_content'  => 'A comment on ' . $post . '.',
				'comment_approved' => $approved,
			)
		);
		self::assertIsInt( $id );
		return $id;
	}

	/** comment_approved of comments as stored. */
	private static function approval( array $ids ): array {
		global $wpdb;
		$out = array();
		foreach ( $ids as $id ) {
			$out[] = (string) $wpdb->get_var( $wpdb->prepare( "SELECT comment_approved FROM {$wpdb->comments} WHERE comment_ID = %d", $id ) );
		}
		return $out;
	}

	/**
	 * The products changed after the point, then «Back to» it, with what
	 * the stand-in of the shop saw emptied first.
	 *
	 * @param int   $number   Point.
	 * @param int[] $products Products.
	 * @return array The entry «Back to» wrote into the log.
	 */
	private static function back_with_products( int $number, array $products ): array {
		foreach ( $products as $id ) {
			self::assertIsInt( wp_update_post( array( 'ID' => $id, 'post_title' => 'Changed after the point ' . wp_rand() ), true ) );
		}
		\WC_Data_Store::$refreshed      = array();
		$GLOBALS['ab_it_wc_transients'] = array();
		AB_MCP_Restore_Points::forget();
		$log    = count( (array) get_option( 'ab_mcp_audit', array() ) );
		$result = AB_MCP_Restore_Points::go_back( $number, self::a_run() );
		self::assertIsArray( $result, $result instanceof WP_Error ? $result->get_error_message() : '' );
		self::assertSame( 2, $result['written'] );
		self::assertSame( array( 'publish', 'publish' ), array_map( 'get_post_status', $products ) );
		$audit = (array) get_option( 'ab_mcp_audit', array() );
		self::assertCount( $log + 1, $audit, 'one entry in the log' );
		$entry = end( $audit );
		self::assertSame( array( 'restore_point_back', 'ok' ), array( $entry['tool'], $entry['status'] ) );
		return $entry;
	}

	/** A run of «Back to» as the handler of part 2b will start it. */
	private static function a_run(): array {
		return array(
			'id'    => 'z' . bin2hex( random_bytes( 6 ) ),
			'until' => time() + 60,
			'user'  => self::admin(),
		);
	}

	/** A date and time as the card writes it. */
	private static function when( int $ts ): string {
		return (string) ( new ReflectionMethod( AB_MCP_Admin::class, 'check_datetime' ) )->invoke( null, $ts );
	}

	/** The card «Restore points» as text. */
	private static function card_text(): string {
		AB_MCP_Restore_Points::forget();
		$html = (string) ( new ReflectionMethod( AB_MCP_Admin::class, 'restore_points_card_html' ) )->invoke( new AB_MCP_Admin() );
		return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES ) ) );
	}

	/** The question before «Back to» a point as the page shows it, as text. */
	private static function question( int $number ): string {
		$_GET['ab_rp_back'] = (string) $number;
		try {
			$html = (string) ( new ReflectionMethod( AB_MCP_Admin::class, 'restore_points_card_html' ) )->invoke( new AB_MCP_Admin() );
		} finally {
			unset( $_GET['ab_rp_back'] );
		}
		self::assertSame( 1, preg_match( '/<div class="ab-rp__ask" id="ab-rp-ask-back-' . $number . '">(.*?)<\/div>/s', $html, $m ), 'the question shows' );
		return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $m[1] ), ENT_QUOTES ) ) );
	}

	/** Put the fault plan into the seam of the restore points. */
	private static function seam( array $faults ): void {
		AB_MCP_Test_Seam::install( AB_MCP_Restore_Points::class, 'naht_restore_points', new AB_MCP_Restore_Points_Calls(), $faults );
	}

	private static function admin(): int {
		return (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'];
	}

	/**
	 * A post with meta and categories.
	 *
	 * @return int Its id.
	 */
	private static function page( string $title, array $meta = array(), string $type = 'page', array $categories = array(), array $more = array() ): int {
		$args = array_merge(
			array(
				'post_type'    => $type,
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_content' => 'The text of ' . $title . '.',
				'meta_input'   => $meta,
			),
			array() === $categories ? array() : array( 'post_category' => $categories ),
			$more
		);
		$id   = wp_insert_post( $args, true );
		self::assertIsInt( $id );
		return $id;
	}

	/**
	 * A post's rows in posts, postmeta and term_relationships as stored,
	 * without the meta of list (a).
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

	/** The tables of the content as stored, each as the sha256 of its rows in order. */
	private static function content(): array {
		global $wpdb;
		$out = array();
		foreach ( array( $wpdb->posts => 'ID', $wpdb->postmeta => 'meta_id', $wpdb->term_relationships => 'object_id, term_taxonomy_id', $wpdb->term_taxonomy => 'term_taxonomy_id' ) as $table => $order ) {
			$out[ $table ] = hash( 'sha256', (string) json_encode( $wpdb->get_results( "SELECT * FROM `$table` ORDER BY $order", ARRAY_A ) ) );
		}
		return $out;
	}

	/** The content and the points: OPTION as stored, the marks, the images. */
	private static function everything(): array {
		global $wpdb;
		$out                               = self::content();
		$out[ AB_MCP_Restore_Points::OPTION ] = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", AB_MCP_Restore_Points::OPTION ) );
		foreach ( array( 'marks' => 'kind, object_id, point', 'images' => 'sha, seq' ) as $table => $order ) {
			$out[ $table ] = hash( 'sha256', (string) json_encode( $wpdb->get_results( 'SELECT * FROM `' . AB_MCP_Restore_Points::table( $table ) . "` ORDER BY $order", ARRAY_A ) ) );
		}
		return $out;
	}

	/** How many marks a point has. */
	private static function marks_of_point( int $number ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM `' . AB_MCP_Restore_Points::table( 'marks' ) . '` WHERE point = %d', $number ) );
	}

	/** The counts of terms, by term_taxonomy_id. */
	private static function counts( array $tt_ids ): array {
		global $wpdb;
		$out = array();
		foreach ( $tt_ids as $tt ) {
			$out[ $tt ] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT count FROM {$wpdb->term_taxonomy} WHERE term_taxonomy_id = %d", $tt ) );
		}
		return $out;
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
	 * Wait until the other request's ALTER waits for a metadata lock, or it
	 * has ended.
	 *
	 * @return string 'waiting', 'done' or 'timeout'.
	 */
	private static function until_altering( array $child ): string {
		global $wpdb;
		$until = microtime( true ) + self::WAIT;
		while ( microtime( true ) < $until ) {
			$waiting = (int) $wpdb->get_var( "SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE ID <> CONNECTION_ID() AND INFO LIKE 'ALTER TABLE%' AND STATE LIKE '%metadata lock%'" );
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
