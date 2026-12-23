<?php
/**
 * The points of a staging copy against MariaDB (S1, part 1b): where a role
 * other than staging is stored the points end, with DML only, and a change
 * there records nothing; a request that only reads the role as not staging
 * ends nothing and records nothing, the point is incomplete instead, and a
 * transaction of the caller takes that back with its change (P1, A1 after
 * Codex); an activation ends them too; calls of wp-admin remove what is
 * left in pieces under the point lock; an image that a new mark takes up
 * again while the clean-up runs stays (n2); a point waits for a writing
 * tool that runs, also where the tool began before there were tables (A1
 * rest). Part 1d (R5): with the restore points full no writing tool runs,
 * wp_undo neither, a reading one does, a change by hand is recorded, and
 * after ✕ the tool runs again; where an image cannot be written the point
 * is incomplete since that change and a later point is complete; a request
 * that stops right after its image leaves the page and the point as they
 * were. After GitHub-Codex on #203: a change after a point that another
 * request saved is recorded for it; a point whose time is over falls with
 * its image on the next call of wp-admin or of a writing tool; a note in a
 * transaction of the caller keeps a point saved meanwhile. On site A, whose
 * role is staging with site B as its pair; the other request is a process
 * of its own (bin/site-call.php).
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
use AB_MCP_Settings;
use AB_MCP_Staging;
use AB_MCP_Test_Seam;
use PHPUnit\Framework\Attributes\DataProvider;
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
	 * R1 (H1, P1): the copy loses its role staging by a stored decision (the
	 * form on the live site after a push of the host, or the role taken
	 * back). That ends the points, with no DDL; a change there makes no
	 * mark; calls of wp-admin remove marks and images in pieces of 1000
	 * rows, then MARK goes to '0'. Back at the copy the card says line 47.
	 */
	public function testWhereARoleOtherThanStagingIsStoredThePointsEndAndWpAdminCleansInPieces(): void {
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

		$queries = array();
		$collect = static function ( $query ) use ( &$queries ) {
			$queries[] = (string) $query;
			return $query;
		};
		add_filter( 'query', $collect );
		self::role( 'production' );
		self::assertSame( array(), AB_MCP_Restore_Points::read_state()['points'], 'the stored decision ends the points' );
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
	 * P1 (Steuerung, after Codex): a request that reads the role as not
	 * staging, without a stored decision (here a filter on the stored
	 * record; with the push branch a request under another address), ends
	 * nothing: the recording rests, and the point the change leaves without
	 * an image is incomplete (sentence 46). In a transaction of the caller
	 * that note goes back with the change, and nothing is committed before.
	 */
	public function testARequestThatReadsTheRoleAsNotStagingEndsNothing(): void {
		global $wpdb;
		$id    = self::page();
		$point = AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() );
		self::assertIsArray( $point );
		$before = AB_MCP_Restore_Points::read_state();
		$read   = static function ( $options ) {
			if ( is_array( $options ) && isset( $options[ AB_MCP_Staging::KEY ]['role'] ) ) {
				$options[ AB_MCP_Staging::KEY ]['role']['value'] = 'production';
			}
			return $options;
		};
		add_filter( 'option_' . AB_MCP_Settings::OPT_OPTIONS, $read );
		AB_MCP_Restore_Points::forget();
		$from = time();
		$wpdb->query( 'START TRANSACTION' );
		self::assertSame( $id, (int) wp_update_post( array( 'ID' => $id, 'post_title' => 'In the transaction' ), true ) );
		remove_filter( 'option_' . AB_MCP_Settings::OPT_OPTIONS, $read );
		$inside = AB_MCP_Restore_Points::read_state();
		self::assertSame( array( (int) $point['number'] ), array_keys( $inside['points'] ), 'nothing ended' );
		self::assertNull( $inside['ended'] );
		self::assertGreaterThanOrEqual( $from, $inside['points'][ (int) $point['number'] ]['incomplete'], 'the point is incomplete since the change' );
		self::assertSame( '1', self::raw( AB_MCP_Restore_Points::MARK ) );
		self::assertSame( array(), self::marks_of( $id ), 'no mark' );
		self::assertSame( 0, self::rows_in( 'images' ), 'no image' );
		$wpdb->query( 'ROLLBACK' );
		self::assertSame( $before, AB_MCP_Restore_Points::read_state(), 'the note went back with the change' );
		self::assertSame( 'At the point', $wpdb->get_var( $wpdb->prepare( "SELECT post_title FROM {$wpdb->posts} WHERE ID = %d", $id ) ), 'and so did the change: nothing was committed before' );
		self::assertSame( '', (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", AB_MCP_Restore_Points::OPTION_LOCK ) ), 'no short lock is left' );
	}

	/**
	 * A1 (after Codex): the live site after a push of the host keeps the
	 * stored role staging of the copy. Where AB_MCP_Staging::role() reads it
	 * as not staging (the push branch reads it by the address; here a test
	 * seam), nothing is recorded there, whatever the stored record says:
	 * no lock of the object, no image, no mark, and the points stay.
	 * Depends on the push branch for role() itself (checked at the common
	 * head).
	 */
	public function testOnTheLiveSiteWithTheInheritedRoleNothingIsRecorded(): void {
		global $wpdb;
		$id    = self::page();
		$point = AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() );
		self::assertIsArray( $point );
		self::assertSame( 'staging', AB_MCP_Staging::record()['role']['value'], 'the stored role is staging' );
		$seam = AB_MCP_Test_Seam::install(
			AB_MCP_Restore_Points::class,
			'naht_restore_points',
			new AB_MCP_Restore_Points_Calls(),
			array(
				array(
					'method' => 'role',
					'kind'   => 'return',
					'value'  => 'production',
				),
			)
		);
		self::assertSame( $id, (int) wp_update_post( array( 'ID' => $id, 'post_title' => 'On the live site' ), true ) );
		update_post_meta( $id, 'ab_probe', 'on the live site' );
		$locks = array_filter(
			$seam->calls,
			static function ( $call ) {
				return 'lock' === $call['method'];
			}
		);
		AB_MCP_Test_Seam::restore_all();
		AB_MCP_Restore_Points::forget();
		self::assertSame( array(), $locks, 'no lock of the object' );
		self::assertSame( array(), self::marks_of( $id ), 'no mark' );
		self::assertSame( 0, self::rows_in( 'images' ), 'no image' );
		self::assertSame( array( (int) $point['number'] ), array_keys( AB_MCP_Restore_Points::read_state()['points'] ), 'the points stay' );
		self::assertSame( '1', self::raw( AB_MCP_Restore_Points::MARK ) );
	}

	/**
	 * n1 (after the confirmation by Codex): where a request reads the role
	 * as not staging, an order of the shop (list c), which never needs an
	 * image, changes and the point stays complete; a page that changes
	 * after it makes the point incomplete.
	 */
	public function testOnTheLiveSiteAChangeOfAnOrderLeavesThePointComplete(): void {
		$order = wp_insert_post(
			array(
				'post_type'   => 'shop_order',
				'post_status' => 'wc-pending',
				'post_title'  => 'Order at the point',
			),
			true
		);
		self::assertIsInt( $order );
		$id    = self::page();
		$point = AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() );
		self::assertIsArray( $point );
		$number = (int) $point['number'];
		AB_MCP_Test_Seam::install(
			AB_MCP_Restore_Points::class,
			'naht_restore_points',
			new AB_MCP_Restore_Points_Calls(),
			array(
				array(
					'method' => 'role',
					'kind'   => 'return',
					'value'  => 'production',
				),
			)
		);
		self::assertSame( $order, (int) wp_update_post( array( 'ID' => $order, 'post_status' => 'wc-processing' ), true ) );
		update_post_meta( $order, '_order_total', '12.00' );
		self::assertSame( 0, AB_MCP_Restore_Points::read_state()['points'][ $number ]['incomplete'], 'an order makes no point incomplete' );
		self::assertSame( $id, (int) wp_update_post( array( 'ID' => $id, 'post_title' => 'On the live site' ), true ) );
		AB_MCP_Test_Seam::restore_all();
		AB_MCP_Restore_Points::forget();
		self::assertGreaterThan( 0, AB_MCP_Restore_Points::read_state()['points'][ $number ]['incomplete'], 'a page does' );
		self::assertSame( array(), self::marks_of( $order ), 'no mark of the order' );
	}

	/**
	 * At the common head with the push branch (rule of the Steuerung,
	 * 19.12. 06:37): a request under another host, where WP_HOME follows
	 * the address of the request, reads the role of the copy as
	 * unconfirmed (AB_MCP_Staging::role() by the address), and no place of
	 * S1-1 and S1-2 that reads it deletes anything there: a change by hand
	 * and a writing tool (record(), gate() and with it unmark()), «Save
	 * this state» and the first point, what ✕ asks first (applies()),
	 * «Back to» (back_to()) and the clean-up of wp-admin. The points, their
	 * marks and images and the post made since all stay.
	 */
	public function testARequestUnderAnotherHostDeletesNothing(): void {
		global $wpdb;
		$id   = self::page();
		$tool = static function ( callable $run, array $args = array() ) {
			return AB_MCP_REST_Controller::run_tool(
				'wp_update_post',
				array(
					'capability' => 'edit_posts',
					'callback'   => static function () use ( $run ) {
						$run();
						return array( 'updated' => true );
					},
				),
				$args
			);
		};
		\AB_MCP_Settings::set( \AB_MCP_Site_Mode::KEY, \AB_MCP_Site_Mode::FULL );
		// On the copy: the tool sets the first point and records the widget
		// areas; then a change by hand and a page made since.
		$areas = get_option( 'sidebars_widgets' );
		self::assertIsArray( $areas );
		$done = $tool(
			static function () use ( $areas ) {
				update_option( 'sidebars_widgets', array_merge( $areas, array( 'ab-probe-area' => array() ) ) );
			}
		);
		self::assertSame( array( 'updated' => true ), $done, is_wp_error( $done ) ? $done->get_error_message() : '' );
		AB_MCP_Restore_Points::forget();
		self::assertSame( $id, (int) wp_update_post( array( 'ID' => $id, 'post_title' => 'After the point' ), true ) );
		$new = self::page();
		AB_MCP_Restore_Points::forget();
		$state  = AB_MCP_Restore_Points::read_state();
		$number = (int) array_key_first( $state['points'] );
		$marks  = self::rows_in( 'marks' );
		$images = self::rows_in( 'images' );
		$option = static function () use ( $wpdb ): int {
			return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM `' . AB_MCP_Restore_Points::table( 'marks' ) . "` WHERE kind = 'option' AND object_id = 'sidebars_widgets' AND sha <> ''" );
		};
		self::assertSame( 1, count( $state['points'] ), 'the first point' );
		self::assertSame( 1, $option(), 'the widget areas are recorded' );
		self::assertSame( 1, count( self::marks_of( $id ) ), 'the page is recorded' );

		$other = static function () {
			return 'https://anderer-host.example';
		};
		// After WP_HOME (_config_wp_home(), priority 10), as copy-site.php.
		add_filter( 'option_home', $other, 99 );
		AB_MCP_Restore_Points::forget();
		try {
			self::assertSame( AB_MCP_Staging::ROLE_UNCONFIRMED, AB_MCP_Staging::role(), 'this request reads the role as unconfirmed' );
			self::assertSame(
				array(
					'role'   => 'staging',
					'reason' => AB_MCP_Settings::INHERITED_ADDRESS,
				),
				AB_MCP_Staging::inherited(),
				'the stored role is staging, not confirmed at this address'
			);
			self::assertSame( 'role', AB_MCP_Restore_Points::applies(), 'what ✕ and «Save this state» ask first' );
			self::assertSame( $id, (int) wp_update_post( array( 'ID' => $id, 'post_title' => 'Under another host' ), true ) );
			$ran  = 0;
			$read = false;
			$done = $tool(
				static function () use ( $id, &$ran, &$read ) {
					++$ran;
					$read = AB_MCP_Restore_Points::marked( 'option', 'sidebars_widgets' );
					AB_MCP_Restore_Points::unmark( 'option', 'sidebars_widgets', array() );
					wp_update_post( array( 'ID' => $id, 'post_content' => 'By the tool under another host' ) );
				},
				// The site counts as the production site here: «Staging first»
				// asks once, the person goes ahead.
				array( 'staging_acknowledged' => true )
			);
			self::assertSame( array( 'updated' => true ), $done, is_wp_error( $done ) ? $done->get_error_message() : '' );
			self::assertSame( 1, $ran, 'the tool ran' );
			self::assertSame( 'role', AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() ) );
			// The first point of this confirmation stands (bind() is read as stored).
			self::assertNull( AB_MCP_Restore_Points::first_point() );
			$back = AB_MCP_Restore_Points::back_to( $number, self::admin() );
			self::assertInstanceOf( \WP_Error::class, $back );
			self::assertSame( 'ab_mcp_restore_not_staging', $back->get_error_code() );
			AB_MCP_Restore_Points::clean_on_admin();
		} finally {
			remove_filter( 'option_home', $other, 99 );
			AB_MCP_Restore_Points::forget();
		}

		self::assertSame( AB_MCP_Staging::ROLE_STAGING, AB_MCP_Staging::role(), 'at its own address the copy is the copy again' );
		$after = AB_MCP_Restore_Points::read_state();
		self::assertSame( array_keys( $state['points'] ), array_keys( $after['points'] ), 'the points stay' );
		self::assertNull( $after['ended'] );
		self::assertNull( $after['going'] );
		self::assertSame( '1', self::raw( AB_MCP_Restore_Points::MARK ) );
		self::assertSame( $marks, self::rows_in( 'marks' ), 'the marks stay' );
		self::assertSame( 1, $option(), 'the mark of the widget areas too' );
		self::assertSame( $images, self::rows_in( 'images' ), 'the images stay' );
		self::assertSame( 'publish', get_post_status( $new ), 'the page made since stays where it is' );
		self::assertSame( 'Under another host', $wpdb->get_var( $wpdb->prepare( "SELECT post_title FROM {$wpdb->posts} WHERE ID = %d", $id ) ), 'and nothing went back' );
		self::assertNull( $read, 'the tool under another host recorded nothing and so takes no mark back' );
	}

	/**
	 * P2-B1 (Prüfstelle 2): under a host whose address home follows, the
	 * role of the copy reads as unconfirmed, and the route of the pair lets
	 * the hub store the role production there (route_may_write() reads the
	 * record as this request does). That is no decision of a person: the
	 * points, their marks and images stay. A person who then stores a role
	 * at the own address, where the role reads as unconfirmed too, ends
	 * them (AB_MCP_Staging::save_locked()).
	 */
	public function testTheHubStoringAnotherRoleUnderAnotherHostEndsNoPoint(): void {
		$id    = self::page();
		$point = AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() );
		self::assertIsArray( $point, 'a point is set: ' . ( is_string( $point ) ? $point : '' ) );
		self::assertSame( $id, (int) wp_update_post( array( 'ID' => $id, 'post_title' => 'After the point' ), true ) );
		self::assertCount( 1, self::marks_of( $id ), 'the page is recorded' );
		AB_MCP_Restore_Points::forget();
		$state  = AB_MCP_Restore_Points::read_state();
		$marks  = self::rows_in( 'marks' );
		$images = self::rows_in( 'images' );

		$other = static function () {
			return 'https://anderer-host.example';
		};
		// After WP_HOME (_config_wp_home(), priority 10), as copy-site.php.
		add_filter( 'option_home', $other, 99 );
		AB_MCP_Restore_Points::forget();
		try {
			self::assertSame( AB_MCP_Staging::ROLE_UNCONFIRMED, AB_MCP_Staging::role(), 'this request reads the role as unconfirmed' );
			$request = new \WP_REST_Request( 'POST', '/alphabridge/v1/staging-pair' );
			$request->set_body_params(
				array(
					'role'         => AB_MCP_Staging::ROLE_PRODUCTION,
					'partner_url'  => AB_MCP_IT_Sites::url( 'b' ),
					'partner_role' => AB_MCP_Staging::ROLE_STAGING,
					'source'       => AB_MCP_Staging::SOURCE_HUB,
				)
			);
			$saved = AB_MCP_Staging::rest_write( $request );
			self::assertInstanceOf( \WP_REST_Response::class, $saved, is_wp_error( $saved ) ? $saved->get_error_message() : '' );
			self::assertTrue( $saved->get_data()['role_changed'], 'the hub stored the role production under this host' );
			self::assertSame( AB_MCP_Staging::ROLE_PRODUCTION, AB_MCP_Staging::role() );
			AB_MCP_Restore_Points::clean_on_admin();
		} finally {
			remove_filter( 'option_home', $other, 99 );
			AB_MCP_Restore_Points::forget();
		}

		$after = AB_MCP_Restore_Points::read_state();
		self::assertSame( array_keys( $state['points'] ), array_keys( $after['points'] ), 'the points stay' );
		self::assertNull( $after['ended'] );
		self::assertSame( '1', self::raw( AB_MCP_Restore_Points::MARK ) );
		AB_MCP_Restore_Points::clean_on_admin();
		self::assertSame( $marks, self::rows_in( 'marks' ), 'the marks stay' );
		self::assertSame( $images, self::rows_in( 'images' ), 'the images stay' );

		// At its own address the role stored under the other host reads as
		// unconfirmed; a person stores one there: that ends the points.
		self::assertSame( AB_MCP_Staging::ROLE_UNCONFIRMED, AB_MCP_Staging::role(), 'the role of the other host is not confirmed here' );
		self::role( 'production' );
		$ended = AB_MCP_Restore_Points::read_state();
		self::assertSame( array(), $ended['points'], 'the decision of a person ends the points' );
		self::assertSame( 1, $ended['ended']['count'] );
		self::assertSame( '2', self::raw( AB_MCP_Restore_Points::MARK ) );
	}

	/**
	 * A5 (after Codex): a change in a transaction of the caller writes image
	 * and mark; the caller rolls back. The next change of the same post in
	 * the same request, a change of its meta alone, is recorded all the
	 * same.
	 */
	public function testAfterARollbackOfTheCallerTheNextChangeIsRecorded(): void {
		global $wpdb;
		$id    = self::page();
		$point = AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() );
		self::assertIsArray( $point );
		$wpdb->query( 'START TRANSACTION' );
		self::assertSame( $id, (int) wp_update_post( array( 'ID' => $id, 'post_title' => 'Rolled back' ), true ) );
		self::assertCount( 1, self::marks_of( $id ), 'a mark inside' );
		$wpdb->query( 'ROLLBACK' );
		self::assertSame( array(), self::marks_of( $id ), 'gone with the rollback' );
		update_post_meta( $id, 'ab_probe', 'after the rollback' );
		$marks = self::marks_of( $id );
		self::assertSame( 64, strlen( $marks[ (string) $point['number'] ] ?? '' ), 'the change after the rollback has its closed mark' );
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

	/* --------------------------------------------------- R5 (part 1d) */

	/**
	 * R5 (H4, A1): full means the images that marks of live points name
	 * come to more than the limit less 8 MB (here the limit by its filter
	 * 8 MB and 4 KB: the image of a page with 20 KB of text that does not
	 * pack is full, that of a small page is not). Then no writing tool
	 * runs, wp_undo neither: sentence 36, the point lock given back, the
	 * page unchanged. A reading tool runs; a change by hand is recorded all
	 * the same. After ✕ of the point that holds the big image the writing
	 * tool runs.
	 */
	public function testWhenTheRestorePointsAreFullNoWritingToolRunsUntilOneIsRemoved(): void {
		global $wpdb;
		$id    = self::page();
		$other = self::page();
		$third = self::page();
		self::assertIsInt( add_post_meta( $id, 'ab_big', bin2hex( random_bytes( 10240 ) ) ) );
		\AB_MCP_Settings::set( \AB_MCP_Site_Mode::KEY, \AB_MCP_Site_Mode::FULL );
		$point = AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() );
		self::assertIsArray( $point );
		$limit = static function () {
			return 8 * 1048576 + 4096;
		};
		add_filter( 'ab_mcp_restore_points_bytes', $limit );
		try {
			self::assertIsInt( wp_update_post( array( 'ID' => $id, 'post_title' => 'By hand' ), true ) );
			AB_MCP_Restore_Points::forget();
			$ran  = 0;
			$tool = static function ( string $name ) use ( $other, &$ran ) {
				$def = array(
					'capability' => 'edit_posts',
					'callback'   => static function () use ( $other, &$ran ) {
						++$ran;
						wp_update_post( array( 'ID' => $other, 'post_title' => 'By the tool' ) );
						return array( 'updated' => true );
					},
				);
				return AB_MCP_REST_Controller::run_tool( $name, $def, array() );
			};
			foreach ( array( 'wp_update_post', 'wp_undo' ) as $name ) {
				$answer = $tool( $name );
				self::assertInstanceOf( \WP_Error::class, $answer, $name );
				self::assertSame( 'ab_mcp_restore_full', $answer->get_error_code(), $name . ': ' . $answer->get_error_message() );
				self::assertSame( 'Nothing was changed: the storage space for restore points on this staging copy is full. Ask the person to remove a restore point under AlphaBridge → Staging on this copy. Then call this tool again.', $answer->get_error_message(), $name . ': sentence 36' );
				self::assertSame( '1', (string) $wpdb->get_var( $wpdb->prepare( 'SELECT IS_FREE_LOCK( %s )', AB_MCP_Restore_Points::point_lock_name() ) ), $name . ': the point lock is given back' );
				AB_MCP_Restore_Points::forget();
			}
			self::assertSame( 0, $ran, 'no writing tool ran' );
			self::assertSame( 'At the point', $wpdb->get_var( $wpdb->prepare( "SELECT post_title FROM {$wpdb->posts} WHERE ID = %d", $other ) ) );
			$read = AB_MCP_REST_Controller::run_tool(
				'wp_get_post',
				array(
					'capability' => 'edit_posts',
					'callback'   => static function () {
						return array( 'read' => true );
					},
				),
				array()
			);
			self::assertSame( array( 'read' => true ), $read, 'a reading tool runs' );
			self::assertIsInt( wp_update_post( array( 'ID' => $third, 'post_title' => 'By hand too' ), true ) );
			self::assertSame( 1, (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM `' . AB_MCP_Restore_Points::table( 'marks' ) . "` WHERE kind = 'post' AND object_id = %s AND point = %d AND sha <> ''", (string) $third, (int) $point['number'] ) ), 'a change by hand is recorded also when full' );

			self::assertTrue( AB_MCP_Restore_Points::remove_point( (int) $point['number'] ) );
			AB_MCP_Restore_Points::forget();
			$answer = $tool( 'wp_update_post' );
			self::assertSame( array( 'updated' => true ), $answer, is_wp_error( $answer ) ? $answer->get_error_message() : 'after ✕ the tool runs' );
			self::assertSame( 1, $ran );
		} finally {
			remove_filter( 'ab_mcp_restore_points_bytes', $limit );
		}
	}

	/**
	 * R5 (H3): where the image of a change cannot be written, the change
	 * stands, the mark goes in open and the point notes since when it is
	 * incomplete (the card says sentence 46 with that time); a point set
	 * later is complete and records the next change.
	 */
	public function testWhereAnImageCannotBeWrittenThePointIsIncompleteAndALaterOneIsComplete(): void {
		global $wpdb;
		$id    = self::page();
		$first = AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() );
		self::assertIsArray( $first );
		AB_MCP_Test_Seam::install(
			AB_MCP_Restore_Points::class,
			'naht_restore_points',
			new AB_MCP_Restore_Points_Calls(),
			array(
				array(
					'method' => 'write_pieces',
					'kind'   => 'return',
					'value'  => false,
				),
			)
		);
		$from = time();
		self::assertIsInt( wp_update_post( array( 'ID' => $id, 'post_title' => 'After the point' ), true ) );
		AB_MCP_Test_Seam::restore_all();
		AB_MCP_Restore_Points::forget();
		self::assertSame( 'After the point', $wpdb->get_var( $wpdb->prepare( "SELECT post_title FROM {$wpdb->posts} WHERE ID = %d", $id ) ), 'the change stands' );
		$state = AB_MCP_Restore_Points::read_state();
		self::assertIsArray( $state );
		self::assertGreaterThanOrEqual( $from, $state['points'][ (int) $first['number'] ]['incomplete'], 'the point notes since when it is incomplete' );
		self::assertSame( array( (string) $first['number'] => '' ), self::marks_of( $id ), 'an open mark' );

		$second = AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() );
		self::assertIsArray( $second );
		self::assertIsInt( wp_update_post( array( 'ID' => $id, 'post_title' => 'After the second point' ), true ) );
		AB_MCP_Restore_Points::forget();
		$marks = self::marks_of( $id );
		self::assertSame( 64, strlen( $marks[ (string) $second['number'] ] ?? '' ), 'the later point has a closed mark' );
		$points     = AB_MCP_Restore_Points::read_state()['points'];
		$incomplete = AB_MCP_Restore_Points::incomplete( $points );
		self::assertGreaterThanOrEqual( $from, $incomplete[ (int) $first['number'] ] );
		self::assertSame( 0, $incomplete[ (int) $second['number'] ], 'the later point is complete' );
	}

	/**
	 * R5 (H3): a request that stops right after it wrote the image, before
	 * its mark and its change, leaves the page as it was, no mark, and the
	 * point complete; the image without a mark is the clean-up's.
	 */
	public function testARequestThatStopsAfterTheImageLeavesThePageAndThePointAsTheyWere(): void {
		$id    = self::page();
		$point = AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() );
		self::assertIsArray( $point );
		$before = self::rows( $id );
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
								'method' => 'write_pieces',
								'kind'   => 'abort',
								'when'   => 'after',
								'point'  => 'nach-dem-bild',
								'mode'   => 'no_shutdown',
							),
						),
					),
				),
				'calls' => array(
					array(
						'call' => 'wp_update_post',
						'args' => array(
							array(
								'ID'         => $id,
								'post_title' => 'Never',
							),
						),
					),
				),
			)
		);
		AB_MCP_Restore_Points::forget();
		self::assertSame( $before, self::rows( $id ), 'the change did not happen' );
		self::assertSame( 0, self::rows_in( 'marks' ), 'no mark' );
		self::assertGreaterThan( 0, self::rows_in( 'images' ), 'the image stands without a mark' );
		self::assertSame( 0, AB_MCP_Restore_Points::read_state()['points'][ (int) $point['number'] ]['incomplete'], 'the point stays complete' );
	}

	/* ------------------------------------- after GitHub-Codex on #203 */

	/**
	 * :971: a request that read the points before another request saved a
	 * second one records its next change for the second point too (the
	 * points are read at each change, not kept for five seconds).
	 */
	public function testAChangeAfterAPointSavedInAnotherRequestIsRecordedForIt(): void {
		$one   = self::page();
		$two   = self::page();
		$first = AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() );
		self::assertIsArray( $first );
		AB_MCP_Restore_Points::forget();
		self::assertSame( $one, (int) wp_update_post( array( 'ID' => $one, 'post_title' => 'Before the second point' ), true ) );
		self::assertSame( array( (int) $first['number'] ), array_keys( self::marks_of( $one ) ), 'this request read the first point' );
		$second = AB_MCP_IT_Process::calls(
			'a',
			array(
				'calls' => array(
					array(
						'call' => 'AB_MCP_Restore_Points::set_point',
						'args' => array( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() ),
						'as'   => 'point',
					),
				),
			)
		)['results']['point'];
		self::assertIsArray( $second, 'another request saved a second point' );
		self::assertSame( $two, (int) wp_update_post( array( 'ID' => $two, 'post_title' => 'After the second point' ), true ) );
		$marks = self::marks_of( $two );
		self::assertSame( array( (int) $first['number'], (int) $second['number'] ), array_keys( $marks ), 'the change is recorded for the second point too' );
		self::assertSame( 64, strlen( $marks[ (int) $second['number'] ] ), 'with its image' );
		self::assertSame( 0, AB_MCP_Restore_Points::read_state()['points'][ (int) $second['number'] ]['incomplete'], 'the second point is complete' );
	}

	/**
	 * :1836: a point whose time is over falls on the next call of wp-admin
	 * or of a writing tool, with nobody opening the card: out of OPTION
	 * with the note of line 16, and its mark and image go (images older
	 * than an hour).
	 */
	#[DataProvider( 'ways' )]
	public function testAPointWhoseTimeIsOverFallsWithItsImageWithoutTheCard( string $way ): void {
		global $wpdb;
		$id    = self::page();
		$point = AB_MCP_Restore_Points::first_point();
		self::assertIsArray( $point, 'the first point of this confirmation' );
		self::assertSame( $id, (int) wp_update_post( array( 'ID' => $id, 'post_title' => 'After the point' ), true ) );
		self::assertSame( 1, self::rows_in( 'marks' ) );
		self::assertGreaterThan( 0, self::rows_in( 'images' ) );
		$raw                           = unserialize( self::raw( AB_MCP_Restore_Points::OPTION ) );
		$raw['points'][0]['expires']   = time() - 1;
		$wpdb->update( $wpdb->options, array( 'option_value' => serialize( $raw ) ), array( 'option_name' => AB_MCP_Restore_Points::OPTION ) );
		$wpdb->query( 'UPDATE `' . AB_MCP_Restore_Points::table( 'images' ) . '` SET `time` = `time` - 7200' );
		AB_MCP_Restore_Points::forget();
		if ( 'wp-admin' === $way ) {
			AB_MCP_Restore_Points::clean_on_admin();
		} else {
			\AB_MCP_Settings::set( \AB_MCP_Site_Mode::KEY, \AB_MCP_Site_Mode::FULL );
			$answer = AB_MCP_REST_Controller::run_tool(
				'wp_update_post',
				array(
					'capability' => 'edit_posts',
					'callback'   => static function () {
						return array( 'updated' => true );
					},
				),
				array()
			);
			self::assertSame( array( 'updated' => true ), $answer, is_wp_error( $answer ) ? $answer->get_error_message() : '' );
		}
		AB_MCP_Restore_Points::forget();
		$state = AB_MCP_Restore_Points::read_state();
		self::assertSame( array(), $state['points'], 'the point fell' );
		self::assertSame( 1, $state['expired']['count'] ?? 0, 'with the note of line 16' );
		self::assertSame( 0, self::rows_in( 'marks' ), 'its mark went' );
		self::assertSame( 0, self::rows_in( 'images' ), 'and its image' );
		self::assertSame( '0', self::raw( AB_MCP_Restore_Points::MARK ), 'nothing is left' );
	}

	public static function ways(): array {
		return array(
			'a call of wp-admin'   => array( 'wp-admin' ),
			'a writing tool (MCP)' => array( 'tool' ),
		);
	}

	/**
	 * A point lives until it leaves OPTION: its time is over, a page changes
	 * before anything tidies up, then Pro comes. The change was recorded for
	 * it, so the point stays, without an end, and «Back to» gives the page
	 * as it stood at the point.
	 */
	public function testAChangeAfterTheTimeOfAPointThatStillStandsGoesBackOnceProIsThere(): void {
		global $wpdb;
		$id    = self::page();
		$at    = self::rows( $id );
		$point = AB_MCP_Restore_Points::first_point();
		self::assertIsArray( $point );
		$number                      = (int) $point['number'];
		$raw                         = unserialize( self::raw( AB_MCP_Restore_Points::OPTION ) );
		$raw['points'][0]['expires'] = time() - 1;
		$wpdb->update( $wpdb->options, array( 'option_value' => serialize( $raw ) ), array( 'option_name' => AB_MCP_Restore_Points::OPTION ) );
		AB_MCP_Restore_Points::forget();
		sleep( 1 );
		self::assertSame( $id, (int) wp_update_post( array( 'ID' => $id, 'post_title' => 'After its time' ), true ) );
		self::assertSame( 1, self::rows_in( 'marks' ), 'the change is recorded for the point' );
		self::with_pro(
			static function () use ( $number ) {
				AB_MCP_Restore_Points::clean_on_admin();
				self::assertSame( 0, AB_MCP_Restore_Points::read_state()['points'][ $number ]['expires'] ?? null, 'it stays, without an end' );
				$done = AB_MCP_Restore_Points::back_to( $number, self::admin() );
				self::assertIsArray( $done, is_wp_error( $done ) ? $done->get_error_message() : '' );
				self::assertSame( array( 1, 0, 0 ), array( $done['written'], $done['trash'], $done['kept'] ) );
			}
		);
		self::assertSame( $at, self::rows( $id ), 'the page as it stood at the point' );
	}

	/**
	 * The licence ended: a point set with Pro gets its 7 days with the next
	 * call of wp-admin, and «Back to» goes with it as before.
	 */
	public function testBackToAPointOfProAfterTheLicenceEnded(): void {
		$id    = self::page();
		$at    = self::rows( $id );
		$point = self::with_pro(
			static function () {
				return AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() );
			}
		);
		self::assertIsArray( $point );
		self::assertSame( 0, $point['expires'], 'set without an end' );
		$number = (int) $point['number'];
		sleep( 1 );
		$from = time();
		AB_MCP_Restore_Points::clean_on_admin();
		$expires = AB_MCP_Restore_Points::read_state()['points'][ $number ]['expires'] ?? 0;
		self::assertGreaterThanOrEqual( $from + 7 * DAY_IN_SECONDS, $expires, '7 days from the moment it is noticed' );
		self::assertSame( $id, (int) wp_update_post( array( 'ID' => $id, 'post_title' => 'After the licence' ), true ) );
		$done = AB_MCP_Restore_Points::back_to( $number, self::admin() );
		self::assertIsArray( $done, is_wp_error( $done ) ? $done->get_error_message() : '' );
		self::assertSame( array( 1, 0, 0 ), array( $done['written'], $done['trash'], $done['kept'] ) );
		self::assertSame( $at, self::rows( $id ), 'the page as it stood at the point' );
	}

	/**
	 * :2439: a change in a transaction of the caller notes its point as
	 * incomplete; another request saved a second point after the
	 * transaction began. The note reads OPTION as it stands now, under its
	 * lock (FOR UPDATE), not the snapshot of the transaction: the second
	 * point stays. As MySQL and MariaDB before 11.6.2 read; from 11.6.2 on
	 * (innodb_snapshot_isolation) MariaDB refuses that write and takes the
	 * transaction back, so the session here reads as the older ones.
	 */
	public function testANoteInATransactionOfTheCallerKeepsAPointSavedMeanwhile(): void {
		global $wpdb;
		$id    = self::page();
		$first = AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() );
		self::assertIsArray( $first );
		$isolation = $wpdb->get_row( "SHOW SESSION VARIABLES LIKE 'innodb_snapshot_isolation'", ARRAY_A );
		$read      = static function ( $options ) {
			if ( is_array( $options ) && isset( $options[ AB_MCP_Staging::KEY ]['role'] ) ) {
				$options[ AB_MCP_Staging::KEY ]['role']['value'] = 'production';
			}
			return $options;
		};
		try {
			if ( is_array( $isolation ) ) {
				$wpdb->query( 'SET SESSION innodb_snapshot_isolation = OFF' );
			}
			$wpdb->query( 'START TRANSACTION WITH CONSISTENT SNAPSHOT' );
			$second = AB_MCP_IT_Process::calls(
				'a',
				array(
					'calls' => array(
						array(
							'call' => 'AB_MCP_Restore_Points::set_point',
							'args' => array( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() ),
							'as'   => 'point',
						),
					),
				)
			)['results']['point'];
			self::assertIsArray( $second, 'another request saved a second point' );
			add_filter( 'option_' . AB_MCP_Settings::OPT_OPTIONS, $read );
			AB_MCP_Restore_Points::forget();
			self::assertSame( $id, (int) wp_update_post( array( 'ID' => $id, 'post_title' => 'In the transaction' ), true ) );
			remove_filter( 'option_' . AB_MCP_Settings::OPT_OPTIONS, $read );
			$wpdb->query( 'COMMIT' );
		} finally {
			remove_filter( 'option_' . AB_MCP_Settings::OPT_OPTIONS, $read );
			if ( is_array( $isolation ) ) {
				$wpdb->query( $wpdb->prepare( 'SET SESSION innodb_snapshot_isolation = %s', (string) $isolation['Value'] ) );
			}
		}
		AB_MCP_Restore_Points::forget();
		$points = AB_MCP_Restore_Points::read_state()['points'];
		self::assertSame( array( (int) $first['number'], (int) $second['number'] ), array_keys( $points ), 'the point saved meanwhile stays' );
		self::assertGreaterThan( 0, $points[ (int) $first['number'] ]['incomplete'], 'the first point is noted as incomplete' );
		self::assertSame( 'In the transaction', $wpdb->get_var( $wpdb->prepare( "SELECT post_title FROM {$wpdb->posts} WHERE ID = %d", $id ) ), 'the change is committed' );
	}

	/* ---------------- the shared catch after GitHub-Codex r2 on #203 */

	/**
	 * :585: a request read MARK at its beginning, while no point stood;
	 * another request saves a point; the first then changes a page and
	 * records nothing for it. At its end the point is incomplete.
	 */
	public function testAPointSavedWhileARequestWithAnOldMarkRunsIsIncompleteAfterItsChange(): void {
		$id = self::page();
		AB_MCP_Restore_Points::forget();
		update_option( AB_MCP_Restore_Points::MARK, '0', true );
		$point = self::point_of_another_request();
		self::assertSame( $id, (int) wp_update_post( array( 'ID' => $id, 'post_title' => 'After the point' ), true ) );
		self::assertSame( array(), self::marks_of( $id ), 'with the MARK of its beginning nothing was recorded' );
		self::end_of_request();
		self::assertGreaterThan( 0, self::state_of( $point )['incomplete'], 'the point is incomplete, not silently short of the page' );
	}

	/**
	 * :2463: a transaction of the caller began before another request saved
	 * a second point; a change in it records for the first point only (the
	 * snapshot). At the end of the request the second is incomplete, the
	 * first stays complete.
	 */
	public function testAPointSavedWhileATransactionOfTheCallerRunsIsIncompleteAfterItsChange(): void {
		global $wpdb;
		$id    = self::page();
		$first = AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() );
		self::assertIsArray( $first );
		AB_MCP_Restore_Points::forget();
		$wpdb->query( 'START TRANSACTION WITH CONSISTENT SNAPSHOT' );
		try {
			$second = self::point_of_another_request();
			self::assertSame( $id, (int) wp_update_post( array( 'ID' => $id, 'post_title' => 'In the transaction' ), true ) );
			$wpdb->query( 'COMMIT' );
		} finally {
			$wpdb->query( 'ROLLBACK' );
		}
		self::assertSame( array( (int) $first['number'] ), array_keys( self::marks_of( $id ) ), 'the change was recorded for the point of the snapshot only' );
		self::end_of_request();
		self::assertGreaterThan( 0, self::state_of( $second )['incomplete'], 'the point saved meanwhile is incomplete' );
		self::assertSame( 0, self::state_of( $first )['incomplete'], 'the point saved before stays complete' );
	}

	/**
	 * :320: only term_order changes (wp_set_object_terms() with the same
	 * terms of a taxonomy that sorts, in another order), in a request that
	 * began before the point: no announcement, nothing recorded; at its
	 * end the point is incomplete.
	 */
	public function testAPointSavedWhileARequestRunsIsIncompleteAfterItReordersTerms(): void {
		list( $id, $one, $two ) = self::page_with_sorted_terms();
		try {
			AB_MCP_Restore_Points::forget();
			$point  = self::point_of_another_request();
			$before = self::rows( $id )['terms'];
			wp_set_object_terms( $id, array( $two, $one ), 'ab_sorted' );
			self::assertNotSame( $before, self::rows( $id )['terms'], 'term_order changed' );
			self::assertSame( array_column( $before, 'term_taxonomy_id' ), array_column( self::rows( $id )['terms'], 'term_taxonomy_id' ), 'and only term_order' );
			self::assertSame( array(), self::marks_of( $id ), 'nothing was recorded' );
			self::end_of_request();
			self::assertGreaterThan( 0, self::state_of( $point )['incomplete'], 'the point is incomplete' );
		} finally {
			unregister_taxonomy( 'ab_sorted' );
		}
	}

	/**
	 * Counter-case: a request that writes only what needs no image (the
	 * lock of the editor as the heartbeat writes it, a changeset of the
	 * customizer) while another saves a point leaves it complete.
	 */
	public function testWritesThatNeedNoImageLeaveAPointSavedMeanwhileComplete(): void {
		$id        = self::page();
		$changeset = wp_insert_post(
			array(
				'post_type'    => 'customize_changeset',
				'post_status'  => 'draft',
				'post_content' => '{}',
			),
			true
		);
		self::assertIsInt( $changeset );
		AB_MCP_Restore_Points::forget();
		update_option( AB_MCP_Restore_Points::MARK, '0', true );
		$point = self::point_of_another_request();
		self::assertIsArray( wp_set_post_lock( $id ), 'the lock of the editor' );
		self::assertSame( $changeset, (int) wp_update_post( array( 'ID' => $changeset, 'post_content' => '{"a":1}' ), true ) );
		self::end_of_request();
		self::assertSame( 0, self::state_of( $point )['incomplete'], 'the point stays complete' );
	}

	/**
	 * Counter-case: a point saved before the request began is never the
	 * catch's, also where the request writes what is not recorded
	 * (term_order, named limit B2).
	 */
	public function testAPointSavedBeforeTheRequestBeganStaysComplete(): void {
		global $wpdb;
		list( $id, $one, $two ) = self::page_with_sorted_terms();
		try {
			$point = AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() );
			self::assertIsArray( $point );
			// Saved five seconds before the request begins.
			$raw = unserialize( self::raw( AB_MCP_Restore_Points::OPTION ) );
			foreach ( $raw['points'] as $i => $saved ) {
				if ( (int) $saved['number'] === (int) $point['number'] ) {
					$raw['points'][ $i ]['time'] = (int) $point['time'] - 5;
				}
			}
			$wpdb->update( $wpdb->options, array( 'option_value' => serialize( $raw ) ), array( 'option_name' => AB_MCP_Restore_Points::OPTION ) );
			AB_MCP_Restore_Points::forget();
			wp_set_object_terms( $id, array( $two, $one ), 'ab_sorted' );
			self::assertSame( array(), self::marks_of( $id ), 'nothing was recorded' );
			self::end_of_request();
			self::assertSame( 0, self::state_of( $point )['incomplete'], 'the point stays complete' );
		} finally {
			unregister_taxonomy( 'ab_sorted' );
		}
	}

	/**
	 * E1 of the Steuerung: on a site whose stored role is not staging (the
	 * live site), where no point can stand, a request that wrote asks the
	 * database nothing at its end.
	 */
	public function testWhereTheStoredRoleIsNotStagingTheEndOfARequestThatWroteAsksNothing(): void {
		global $wpdb;
		$id = self::page();
		self::role( 'production' );
		self::assertSame( $id, (int) wp_update_post( array( 'ID' => $id, 'post_title' => 'On the live site' ), true ) );
		$before = (int) $wpdb->num_queries;
		self::end_of_request();
		self::assertSame( $before, (int) $wpdb->num_queries, 'no query at the end of the request' );
	}

	/* ------------------------------------------------------------ helpers */

	/**
	 * The end of this request (the test process is one long request): what
	 * the restore points hooked on shutdown, as WordPress runs it; then a
	 * new request.
	 */
	private static function end_of_request(): void {
		global $wp_filter;
		foreach ( isset( $wp_filter['shutdown'] ) ? $wp_filter['shutdown']->callbacks : array() as $callbacks ) {
			foreach ( $callbacks as $one ) {
				if ( is_array( $one['function'] ) && AB_MCP_Restore_Points::class === $one['function'][0] ) {
					call_user_func( $one['function'] );
				}
			}
		}
		AB_MCP_Restore_Points::forget();
	}

	/** A point another request saves now. */
	private static function point_of_another_request(): array {
		$point = AB_MCP_IT_Process::calls(
			'a',
			array(
				'calls' => array(
					array(
						'call' => 'AB_MCP_Restore_Points::set_point',
						'args' => array( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() ),
						'as'   => 'point',
					),
				),
			)
		)['results']['point'];
		self::assertIsArray( $point, 'another request saved a point' );
		return $point;
	}

	/** A point as OPTION holds it now. */
	private static function state_of( array $point ): array {
		AB_MCP_Restore_Points::forget();
		$points = AB_MCP_Restore_Points::read_state()['points'];
		self::assertArrayHasKey( (int) $point['number'], $points, 'the point stands' );
		return $points[ (int) $point['number'] ];
	}

	/**
	 * A page with two terms of a taxonomy that sorts them (registered for
	 * this test), in the order one, two.
	 *
	 * @return array{0:int,1:int,2:int} Page, term one, term two.
	 */
	private static function page_with_sorted_terms(): array {
		register_taxonomy(
			'ab_sorted',
			'page',
			array(
				'sort'   => true,
				'public' => false,
			)
		);
		$one = wp_insert_term( 'One', 'ab_sorted' );
		$two = wp_insert_term( 'Two', 'ab_sorted' );
		self::assertIsArray( $one );
		self::assertIsArray( $two );
		$id = self::page();
		self::assertIsArray( wp_set_object_terms( $id, array( (int) $one['term_id'], (int) $two['term_id'] ), 'ab_sorted' ) );
		return array( $id, (int) $one['term_id'], (int) $two['term_id'] );
	}

	/** The marks of a post: point => sha ('' for open). */
	private static function marks_of( int $id ): array {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT point, sha FROM `' . AB_MCP_Restore_Points::table( 'marks' ) . "` WHERE kind = 'post' AND object_id = %s ORDER BY point", (string) $id ), ARRAY_A ) as $row ) {
			$out[ (string) $row['point'] ] = (string) $row['sha'];
		}
		return $out;
	}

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

	/**
	 * Run something with the two filters Pro gives (10 points, no end).
	 *
	 * @param callable $run What to run.
	 * @return mixed What it returns.
	 */
	private static function with_pro( callable $run ) {
		$most = static function () {
			return 10;
		};
		$days = static function () {
			return 0;
		};
		add_filter( 'ab_mcp_restore_points_max', $most );
		add_filter( 'ab_mcp_restore_point_days', $days );
		try {
			return $run();
		} finally {
			remove_filter( 'ab_mcp_restore_points_max', $most );
			remove_filter( 'ab_mcp_restore_point_days', $days );
		}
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
