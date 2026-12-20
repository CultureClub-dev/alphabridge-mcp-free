<?php
/**
 * The image of an object before its first change after a restore point
 * (S1, part 1a, build rule n1): it is read and written before the mark of
 * the object becomes visible, under a lock of the database for that object,
 * so a second request on the same object waits for the first instead of
 * skipping the recording. On site A, against MariaDB; the second request
 * is a process of its own (bin/site-call.php).
 *
 * R4 (part 1c, H3, the promise): after a point, every way of changing a
 * post through WordPress that the core announces, the undo's own writes,
 * the writer of SeedProd and WooCommerce's announcements keep each post
 * once per point, its image the rows before the change (NULL as NULL, the
 * same meta_id); nothing for list (a) alone, a post made after the point
 * or an auto-draft from before it; two points, two images, and the
 * younger stays when the older falls. Where not even an open mark can be
 * written, the point notes it is incomplete (C 4; the part of R5 that
 * part 1c builds).
 *
 * @package AlphaBridge_MCP
 */

namespace AlphaBridge\Tests\Integration;

use AB_MCP_Builder_Writers;
use AB_MCP_IT_Child;
use AB_MCP_IT_Process;
use AB_MCP_IT_Sites;
use AB_MCP_Restore_Points;
use AB_MCP_Restore_Points_Calls;
use AB_MCP_Staging;
use AB_MCP_Sync_Canon;
use AB_MCP_Test_Seam;
use AB_MCP_Undo_Builder;
use AB_MCP_Undo_Meta;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

require_once __DIR__ . '/support/class-it-process.php';
require_once __DIR__ . '/support/class-test-seam.php';

/**
 * Class RestorePointsRecordTest
 */
final class RestorePointsRecordTest extends TestCase {

	/** Seconds the second request may take to reach its lock or its end. */
	private const WAIT = 20;

	protected function setUp(): void {
		global $wpdb;
		AB_MCP_IT_Sites::reset( 'a' );
		wp_set_current_user( (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'] );
		AB_MCP_Restore_Points::forget();
		self::assertSame( array(), AB_MCP_Restore_Points::install(), 'the two tables are made on site A' );
		$wpdb->query( 'DELETE FROM `' . AB_MCP_Restore_Points::table( 'marks' ) . '`' );
		$wpdb->query( 'DELETE FROM `' . AB_MCP_Restore_Points::table( 'images' ) . '`' );
		// Site A is the staging copy of B: only there a point records (C 1, part 1b).
		self::assertIsArray( AB_MCP_Staging::save( 'staging', AB_MCP_IT_Sites::url( 'b' ), 'production', (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'], 'form' ) );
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
	 * Option O2 of the probe (decision of 19.12.2026): WooCommerce writes
	 * the stock by SQL (an order books it), post_modified with $wpdb->update
	 * (a save without a change of the row), and the sales count by SQL
	 * before either, none of them at an announcement of the core. Its own
	 * announcements before the stock and before a save, for products and
	 * variations, record the object; each of the four goes here with a
	 * post of its own and the writes WooCommerce makes after it. After
	 * writing back every post stands as at the point but total_sales,
	 * which list (a) keeps: it counts the orders, and those stay on the
	 * copy (list c). The suite has no WooCommerce: the posts are its kinds
	 * and the stand-in gives get_id() as WC_Product does.
	 */
	public function testWhatTheShopWritesPastTheCoreGoesBackAtItsOwnAnnouncements(): void {
		global $wpdb;
		$hooks = array(
			'woocommerce_product_before_set_stock'             => 'product',
			'woocommerce_before_product_object_save'           => 'product',
			'woocommerce_variation_before_set_stock'           => 'product_variation',
			'woocommerce_before_product_variation_object_save' => 'product_variation',
		);
		$ids    = array();
		$before = array();
		foreach ( $hooks as $hook => $type ) {
			$id = wp_insert_post(
				array(
					'post_type'   => $type,
					'post_status' => 'publish',
					'post_title'  => 'At the point',
					'meta_input'  => array(
						'_stock'      => '40',
						'total_sales' => '0',
					),
				),
				true
			);
			self::assertIsInt( $id );
			$ids[ $hook ]    = $id;
			$before[ $hook ] = self::rows( $id );
		}
		self::point( 1 );
		sleep( 1 );

		foreach ( $ids as $hook => $id ) {
			$item = new class( $id ) {
				/** @var int */
				private $id;

				public function __construct( int $id ) {
					$this->id = $id;
				}

				public function get_id(): int {
					return $this->id;
				}
			};
			// wc_update_total_sales_counts(): by SQL, before any announcement.
			$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} SET meta_value = meta_value + 2 WHERE post_id = %d AND meta_key = 'total_sales'", $id ) );
			do_action( $hook, $item, null );
			// WC_Product_Data_Store_CPT::update_product_stock() and update().
			$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} SET meta_value = meta_value - 2 WHERE post_id = %d AND meta_key = '_stock'", $id ) );
			$wpdb->update(
				$wpdb->posts,
				array(
					'post_modified'     => current_time( 'mysql' ),
					'post_modified_gmt' => current_time( 'mysql', true ),
				),
				array( 'ID' => $id )
			);
		}

		$back = AB_MCP_Restore_Points::write_back( 1 );
		self::assertTrue( $back['ok'], 'written back: ' . $back['why'] );
		self::assertSame( array_values( $ids ), $back['ids'], 'each announcement recorded its post' );
		foreach ( $ids as $hook => $id ) {
			$now  = self::rows( $id );
			$sold = $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = 'total_sales'", $id ) );
			self::assertSame( '2', (string) $sold, $hook . ': total_sales stays as the orders booked it (list a)' );
			self::assertSame( $before[ $hook ], $now, $hook . ': the post stands as at the point, stock and post_modified too' );
		}
	}

	/**
	 * R4: after a point, each way of changing a post through WordPress keeps
	 * the post once, as it stood before: the title; meta added, updated,
	 * deleted, by its meta_id, with delete_all, next to a row holding NULL;
	 * a relation to a term; the trash; a deletion for good with a child the
	 * core hangs elsewhere by SQL; an image deleted (and with it, by
	 * delete_all, the featured image of a post); a scheduled post published
	 * by wp_publish_post(); the undo's own writes of builder data and of
	 * meta; the writer of SeedProd, which writes its two columns by SQL.
	 * The image is compared with a copy of the rows taken before. A second
	 * change changes neither mark nor image; list (a) alone, a post made
	 * after the point and an auto-draft from before it saved for the first
	 * time get no mark (Codex A2).
	 */
	public function testEveryWayThroughWordPressKeepsEachPostAsItStoodBeforeItsFirstChange(): void {
		global $wpdb;
		require_once AB_MCP_DIR . 'includes/builders/write/load.php';
		$cat_a = wp_insert_term( 'R4 at the point', 'category' );
		$cat_b = wp_insert_term( 'R4 after the point', 'category' );
		self::assertIsArray( $cat_a );
		self::assertIsArray( $cat_b );

		$ids                = array();
		$ids['title']       = self::post( array( 'post_title' => 'Title at the point' ) );
		$ids['added']       = self::post( array() );
		$ids['updated']     = self::post( array( 'meta_input' => array( 'ab_r4' => 'at the point' ) ) );
		$ids['deleted']     = self::post( array( 'meta_input' => array( 'ab_r4' => 'at the point' ) ) );
		$ids['by_meta_id']  = self::post( array( 'meta_input' => array( 'ab_r4' => 'at the point' ) ) );
		$ids['all_one']     = self::post( array( 'meta_input' => array( 'ab_r4_all' => 'on two posts' ) ) );
		$ids['all_two']     = self::post( array( 'meta_input' => array( 'ab_r4_all' => 'on two posts' ) ) );
		$ids['null']        = self::post( array() );
		$ids['term']        = self::post(
			array(
				'post_type'     => 'post',
				'post_category' => array( (int) $cat_a['term_id'] ),
			)
		);
		$ids['trash']       = self::post( array() );
		$ids['parent']      = self::post( array() );
		$ids['child']       = self::post( array( 'post_parent' => $ids['parent'] ) );
		$ids['image']       = (int) wp_insert_attachment(
			array(
				'post_title'     => 'An image at the point',
				'post_mime_type' => 'image/png',
				'post_status'    => 'inherit',
			)
		);
		$ids['shows_image'] = self::post( array( 'meta_input' => array( '_thumbnail_id' => $ids['image'] ) ) );
		$ids['scheduled']   = self::post(
			array(
				'post_type'   => 'post',
				'post_status' => 'future',
				'post_date'   => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ),
			)
		);
		$ids['undo_data']   = self::post( array( 'post_content' => 'Builder text before the change.' ) );
		$ids['undo_meta']   = self::post( array( 'meta_input' => array( 'ab_r4_undo' => 'before the change' ) ) );
		$ids['seedprod']    = self::post( array() );
		self::assertGreaterThan( 0, $ids['image'] );
		$wpdb->insert(
			$wpdb->postmeta,
			array(
				'post_id'    => $ids['null'],
				'meta_key'   => 'ab_r4_null',
				'meta_value' => null,
			)
		);
		self::assertNull( $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = 'ab_r4_null'", $ids['null'] ) ), 'the row holds NULL' );
		$sp_json = '{"document":{"sections":[{"id":"s1r4","rows":[{"id":"r1r4","cols":[{"id":"c1r4","blocks":[{"id":"b1r4","type":"header","settings":{"headerTxt":"SeedProd heading at the point"}}]}]}]}]}}';
		$sp_html = '<div id="sp-s1r4"><div id="sp-b1r4"><h1>SeedProd heading at the point</h1></div></div>';
		$wpdb->update(
			$wpdb->posts,
			array(
				'post_content'          => $sp_html,
				'post_content_filtered' => $sp_json,
			),
			array( 'ID' => $ids['seedprod'] )
		);
		clean_post_cache( $ids['seedprod'] );
		// Changes the undo will take back later, made before the point.
		$undo_data = AB_MCP_Undo_Builder::snapshot_of( $ids['undo_data'], array( 'post_content' ), '' );
		self::assertIsInt( wp_update_post( array( 'ID' => $ids['undo_data'], 'post_content' => 'Builder text at the point.' ), true ) );
		$undo_meta = AB_MCP_Undo_Meta::take( 'post', $ids['undo_meta'], array( 'ab_r4_undo' ) );
		self::assertIsArray( $undo_meta );
		update_post_meta( $ids['undo_meta'], 'ab_r4_undo', 'at the point' );
		// Not recorded: list (a) alone, and an auto-draft from before the point.
		$locked = self::post( array() );
		$draft  = (int) wp_insert_post(
			array(
				'post_title'  => 'Auto Draft',
				'post_status' => 'auto-draft',
			)
		);
		self::assertGreaterThan( 0, $draft );

		$point = AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() );
		self::assertIsArray( $point, 'the point is set: ' . ( is_string( $point ) ? $point : '' ) );
		self::assertContains( $draft, $point['auto_drafts'], 'the point names the auto-draft' );
		$number = (int) $point['number'];
		$before = array();
		foreach ( $ids as $name => $id ) {
			$before[ $name ] = self::expected( $id );
		}

		self::assertIsInt( wp_update_post( array( 'ID' => $ids['title'], 'post_title' => 'Title after the point' ), true ) );
		self::assertIsInt( add_post_meta( $ids['added'], 'ab_r4', 'added after the point' ) );
		self::assertTrue( (bool) update_post_meta( $ids['updated'], 'ab_r4', 'updated after the point' ) );
		self::assertTrue( delete_post_meta( $ids['deleted'], 'ab_r4' ) );
		$mid = (int) $wpdb->get_var( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = 'ab_r4'", $ids['by_meta_id'] ) );
		self::assertTrue( update_metadata_by_mid( 'post', $mid, 'by its meta_id' ) );
		self::assertTrue( delete_metadata( 'post', 0, 'ab_r4_all', '', true ) );
		self::assertIsInt( add_post_meta( $ids['null'], 'ab_r4', 'next to NULL' ) );
		self::assertIsArray( wp_set_post_categories( $ids['term'], array( (int) $cat_b['term_id'] ) ) );
		self::assertNotEmpty( wp_trash_post( $ids['trash'] ) );
		self::assertNotEmpty( wp_delete_post( $ids['parent'], true ) );
		self::assertSame( '0', (string) $wpdb->get_var( $wpdb->prepare( "SELECT post_parent FROM {$wpdb->posts} WHERE ID = %d", $ids['child'] ) ), 'the core hung the child elsewhere' );
		self::assertNotEmpty( wp_delete_attachment( $ids['image'], true ) );
		self::assertSame( '', (string) get_post_meta( $ids['shows_image'], '_thumbnail_id', true ), 'the featured image went with it' );
		wp_publish_post( $ids['scheduled'] );
		self::assertSame( 'publish', get_post_status( $ids['scheduled'] ) );
		self::assertIsArray( AB_MCP_Undo_Builder::write_back( $undo_data ) );
		self::assertTrue( AB_MCP_Undo_Meta::write_back( $undo_meta, array( 'ab_r4_undo' ) ) );
		$writer = AB_MCP_Builder_Writers::for_adapter( 'seedprod' );
		self::assertNotNull( $writer );
		$write = new ReflectionMethod( $writer, 'write' );
		$wrote = $write->invoke(
			$writer,
			get_post( $ids['seedprod'] ),
			array(
				'changes' => array(
					array(
						'element' => 'b1r4',
						'field'   => 'headerTxt',
						'kind'    => 'heading',
						'before'  => 'SeedProd heading at the point',
						'after'   => 'SeedProd heading by the assistant',
					),
				),
			),
			array()
		);
		self::assertTrue( $wrote, 'the writer of SeedProd wrote' );
		self::assertStringContainsString( 'by the assistant', (string) $wpdb->get_var( $wpdb->prepare( "SELECT post_content FROM {$wpdb->posts} WHERE ID = %d", $ids['seedprod'] ) ) );
		update_post_meta( $locked, '_edit_lock', time() . ':' . self::admin() );
		self::assertIsInt( wp_update_post( array( 'ID' => $draft, 'post_title' => 'Saved after the point', 'post_status' => 'draft' ), true ) );
		$made = self::post( array( 'post_title' => 'Made after the point' ) );
		self::assertIsInt( wp_update_post( array( 'ID' => $made, 'post_title' => 'Changed after the point' ), true ) );

		$shas = array();
		foreach ( $ids as $name => $id ) {
			$marks = self::marks( $id );
			self::assertCount( 1, $marks, $name . ': one mark for the one point' );
			self::assertSame( (string) $number, (string) $marks[0]['point'], $name );
			self::assertSame( 64, strlen( (string) $marks[0]['sha'] ), $name . ': the mark is closed' );
			self::assertSame( $before[ $name ], self::image_of( $id, $number ), $name . ': the image is the post as it stood before its first change' );
			$shas[ $name ] = (string) $marks[0]['sha'];
		}
		self::assertSame( array(), self::marks( $locked ), 'list (a) alone gives no mark' );
		self::assertSame( array(), self::marks( $draft ), 'an auto-draft from before the point, saved after it, gives no mark' );
		self::assertSame( array(), self::marks( $made ), 'a post made after the point gives no mark' );

		// A second change of the same posts, in a request of its own.
		AB_MCP_Restore_Points::forget();
		self::assertIsInt( wp_update_post( array( 'ID' => $ids['title'], 'post_title' => 'Title changed again' ), true ) );
		update_post_meta( $ids['updated'], 'ab_r4', 'updated again' );
		foreach ( array( 'title', 'updated' ) as $name ) {
			$marks = self::marks( $ids[ $name ] );
			self::assertCount( 1, $marks, $name . ': still one mark' );
			self::assertSame( $shas[ $name ], (string) $marks[0]['sha'], $name . ': the second change leaves mark and image as they were' );
		}
	}

	/**
	 * R4: two points, the post changed after each: two marks, each with the
	 * image of its point. When the older point falls and wp-admin cleans,
	 * the mark and the image of the younger stay.
	 */
	public function testTwoPointsKeepTwoImagesAndTheYoungerStaysWhenTheOlderFalls(): void {
		$id    = self::post( array( 'post_title' => 'At the first point' ) );
		$first = AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() );
		self::assertIsArray( $first );
		$at_first = self::expected( $id );
		self::assertIsInt( wp_update_post( array( 'ID' => $id, 'post_title' => 'At the second point' ), true ) );
		AB_MCP_Restore_Points::forget();
		$second = AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() );
		self::assertIsArray( $second );
		$at_second = self::expected( $id );
		self::assertIsInt( wp_update_post( array( 'ID' => $id, 'post_title' => 'After both points' ), true ) );

		$marks = self::marks( $id );
		self::assertCount( 2, $marks, 'one mark per point' );
		self::assertSame( $at_first, self::image_of( $id, (int) $first['number'] ), 'the image of the first point' );
		self::assertSame( $at_second, self::image_of( $id, (int) $second['number'] ), 'the image of the second point' );

		self::assertTrue( AB_MCP_Restore_Points::remove_point( (int) $first['number'] ) );
		AB_MCP_Restore_Points::forget();
		AB_MCP_Restore_Points::clean_on_admin();
		$marks = self::marks( $id );
		self::assertCount( 1, $marks, 'the mark of the fallen point is gone' );
		self::assertSame( (string) $second['number'], (string) $marks[0]['point'] );
		self::assertSame( $at_second, self::image_of( $id, (int) $second['number'] ), 'mark and image of the younger point stay' );
	}

	/**
	 * C 4 (the part of R5 that part 1c builds): where neither the marks nor
	 * open marks can be written, the point notes in OPTION that it is
	 * incomplete since that time; the change itself goes through as asked,
	 * and the point records nothing further.
	 */
	public function testWhereNotEvenAnOpenMarkCanBeWrittenThePointNotesItIsIncomplete(): void {
		$id    = self::post( array( 'post_title' => 'At the point' ) );
		$other = self::post( array( 'post_title' => 'At the point too' ) );
		$point = AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() );
		self::assertIsArray( $point );
		$number = (int) $point['number'];
		AB_MCP_Test_Seam::install(
			AB_MCP_Restore_Points::class,
			'naht_restore_points',
			new AB_MCP_Restore_Points_Calls(),
			array(
				array(
					'method' => 'insert_marks',
					'kind'   => 'return',
					'value'  => false,
				),
			)
		);
		$from = time();
		self::assertIsInt( wp_update_post( array( 'ID' => $id, 'post_title' => 'After the point' ), true ) );
		AB_MCP_Test_Seam::restore_all();
		self::assertSame( 'After the point', get_post_field( 'post_title', $id, 'raw' ), 'the change went through as asked' );
		self::assertSame( array(), self::marks( $id ), 'no mark could be written' );
		$state = AB_MCP_Restore_Points::read_state();
		self::assertIsArray( $state );
		self::assertGreaterThanOrEqual( $from, $state['points'][ $number ]['incomplete'], 'the point notes it is incomplete since the change' );

		AB_MCP_Restore_Points::forget();
		self::assertIsInt( wp_update_post( array( 'ID' => $other, 'post_title' => 'After the point too' ), true ) );
		self::assertSame( array(), self::marks( $other ), 'an incomplete point records nothing further' );
	}

	/**
	 * A2 (after Codex): «Detach» and «Attach» in the media library. On
	 * upload.php, wp_media_attach_action() writes post_parent by SQL with no
	 * announcement before (wp-admin/includes/media.php:3875 and :3877 of
	 * WordPress 7.1.3); load-upload.php fires before it (wp-admin/admin.php
	 * :390, upload.php :283 and :287). Each image keeps its row as it stood,
	 * with the page it hung on.
	 */
	public function testDetachingAndAttachingInTheMediaLibraryKeepsEachImageAsItStood(): void {
		global $wpdb;
		$page   = self::post( array() );
		$other  = self::post( array( 'post_title' => 'Another page' ) );
		$hung   = (int) wp_insert_attachment( array( 'post_title' => 'An image on the page', 'post_mime_type' => 'image/png', 'post_status' => 'inherit' ), false, $page );
		$loose  = (int) wp_insert_attachment( array( 'post_title' => 'An image on no page', 'post_mime_type' => 'image/png', 'post_status' => 'inherit' ), false, 0 );
		$point  = AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() );
		self::assertIsArray( $point );
		$before = array(
			'detached' => array( $hung, self::expected( $hung ) ),
			'attached' => array( $loose, self::expected( $loose ) ),
		);
		self::media( array( 'parent_post_id' => (string) $page, 'media' => array( (string) $hung ) ), "UPDATE {$wpdb->posts} SET post_parent = 0 WHERE post_type = 'attachment' AND ID IN ( $hung )" );
		self::media( array( 'found_post_id' => (string) $other, 'media' => array( (string) $loose ) ), $wpdb->prepare( "UPDATE {$wpdb->posts} SET post_parent = %d WHERE post_type = 'attachment' AND ID IN ( $loose )", $other ) );
		self::assertSame( '0', (string) $wpdb->get_var( $wpdb->prepare( "SELECT post_parent FROM {$wpdb->posts} WHERE ID = %d", $hung ) ) );
		foreach ( $before as $name => list( $id, $rows ) ) {
			self::assertSame( $rows, self::image_of( $id, (int) $point['number'] ), $name . ': the image is the row as it stood, with its page' );
		}
	}

	/**
	 * A3 (after Codex): an account is deleted and its posts go to another
	 * one. wp_delete_user() fires delete_user, then writes post_author of
	 * all of them at once (wp-admin/includes/user.php:386 and :425 of
	 * WordPress 7.1.3). Each post keeps its author as it stood.
	 */
	public function testDeletingAnAccountWhosePostsGoToAnotherKeepsTheirAuthor(): void {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		$author = wp_insert_user(
			array(
				'user_login' => 'r-a3-author',
				'user_pass'  => wp_generate_password( 24 ),
				'user_email' => 'r-a3-author@example.test',
				'role'       => 'editor',
			)
		);
		self::assertIsInt( $author );
		$ids   = array(
			self::post( array( 'post_author' => $author ) ),
			self::post( array( 'post_author' => $author, 'post_type' => 'post' ) ),
		);
		$point = AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() );
		self::assertIsArray( $point );
		$before = array();
		foreach ( $ids as $id ) {
			$before[ $id ] = self::expected( $id );
		}
		self::assertTrue( wp_delete_user( $author, self::admin() ) );
		foreach ( $ids as $id ) {
			self::assertSame( (string) self::admin(), get_post_field( 'post_author', $id, 'raw' ), 'the post went to the other account' );
			self::assertSame( $before[ $id ], self::image_of( $id, (int) $point['number'] ), $id . ': the image keeps the author as it stood' );
		}
	}

	/**
	 * GitHub-Codex :566 on #203 (r4): the last point goes between the check
	 * whether a point lives and the second reading of the points (another
	 * request removed it, or it expired): deleting an account whose posts
	 * go to another one still ends, its posts with the other account.
	 */
	public function testDeletingAnAccountEndsWhenTheLastPointGoesWhileItsPostsAreRead(): void {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		$author = wp_insert_user(
			array(
				'user_login' => 'r-566-author',
				'user_pass'  => wp_generate_password( 24 ),
				'user_email' => 'r-566-author@example.test',
				'role'       => 'editor',
			)
		);
		self::assertIsInt( $author );
		$id = self::post( array( 'post_author' => $author ) );
		self::assertIsArray( AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() ) );
		AB_MCP_Restore_Points::forget();
		// The first reading (active()) sees the point, the second no row any more.
		AB_MCP_Test_Seam::install(
			AB_MCP_Restore_Points::class,
			'naht_restore_points',
			new AB_MCP_Restore_Points_Calls(),
			array(
				array(
					'method' => 'points_row',
					'nth'    => 2,
					'kind'   => 'return',
					'value'  => '',
				),
			)
		);
		self::assertTrue( wp_delete_user( $author, self::admin() ) );
		AB_MCP_Test_Seam::restore_all();
		self::assertSame( (string) self::admin(), get_post_field( 'post_author', $id, 'raw' ), 'the post went to the other account' );
	}

	/**
	 * B3 (after Codex): the wait for the lock of an object ends without the
	 * lock, and its marks go in open. A point that has its closed mark of
	 * the object already keeps it and stays complete; only the point
	 * without one is incomplete.
	 */
	public function testAWaitThatEndsInOpenMarksNotesOnlyThePointWithoutAClosedOne(): void {
		$id    = self::post( array( 'post_title' => 'At the first point' ) );
		$first = AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() );
		self::assertIsArray( $first );
		self::assertIsInt( wp_update_post( array( 'ID' => $id, 'post_title' => 'At the second point' ), true ) );
		AB_MCP_Restore_Points::forget();
		$second = AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, self::admin() );
		self::assertIsArray( $second );
		AB_MCP_Test_Seam::install(
			AB_MCP_Restore_Points::class,
			'naht_restore_points',
			new AB_MCP_Restore_Points_Calls(),
			array(
				array(
					'method' => 'lock',
					'kind'   => 'return',
					'value'  => false,
				),
			)
		);
		self::assertIsInt( wp_update_post( array( 'ID' => $id, 'post_title' => 'After both points' ), true ) );
		AB_MCP_Test_Seam::restore_all();
		AB_MCP_Restore_Points::forget();
		$marks = array();
		foreach ( self::marks( $id ) as $mark ) {
			$marks[ (int) $mark['point'] ] = strlen( (string) $mark['sha'] );
		}
		self::assertSame( array( (int) $first['number'] => 64, (int) $second['number'] => 0 ), $marks, 'the closed mark stays, the other goes in open' );
		$points = AB_MCP_Restore_Points::read_state()['points'];
		self::assertSame( 0, $points[ (int) $first['number'] ]['incomplete'], 'the first point stays complete' );
		self::assertGreaterThan( 0, $points[ (int) $second['number'] ]['incomplete'], 'the second one is incomplete' );
	}

	/**
	 * A request of the media library: load-upload.php with these fields and
	 * the nonce of the list, then the core's SQL.
	 *
	 * @param array  $request Fields.
	 * @param string $sql     What wp_media_attach_action() runs.
	 */
	private static function media( array $request, string $sql ): void {
		global $wpdb;
		$_REQUEST = array_merge( $request, array( '_wpnonce' => wp_create_nonce( 'bulk-media' ) ) );
		try {
			do_action( 'load-upload.php' );
		} finally {
			$_REQUEST = array();
		}
		$wpdb->query( $sql );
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

	private static function admin(): int {
		return (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'];
	}

	/**
	 * A published page with what $args adds.
	 *
	 * @param array $args Arguments of wp_insert_post().
	 * @return int Its id.
	 */
	private static function post( array $args ): int {
		$id = wp_insert_post(
			array_merge(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => 'At the point',
					'post_content' => 'The text at the point.',
				),
				$args
			),
			true
		);
		self::assertIsInt( $id );
		return $id;
	}

	/**
	 * A copy of a post's rows in the three tables, in the shape of its image:
	 * the row without the columns of list (a), each meta row with its
	 * meta_id and NULL as NULL but those of lists (a) and (b), its relations
	 * to terms.
	 *
	 * @param int $id Post.
	 * @return array{row:array,meta:array,terms:array}
	 */
	private static function expected( int $id ): array {
		global $wpdb;
		$row = (array) $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE ID = %d", $id ), ARRAY_A );
		self::assertNotSame( array(), $row, 'post ' . $id . ' is there' );
		foreach ( AB_MCP_Restore_Points::KEEP_COLUMNS as $column ) {
			unset( $row[ $column ] );
		}
		$meta = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d ORDER BY meta_id", $id ), ARRAY_A ) as $one ) {
			if ( ! AB_MCP_Restore_Points::kept( (string) $one['meta_key'] ) && ! AB_MCP_Restore_Points::cache_key( (string) $one['meta_key'] ) ) {
				$meta[] = array( $one['meta_id'], $one['meta_key'], $one['meta_value'] );
			}
		}
		$terms = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT term_taxonomy_id, term_order FROM {$wpdb->term_relationships} WHERE object_id = %d ORDER BY term_taxonomy_id", $id ), ARRAY_A ) as $one ) {
			$terms[] = array( $one['term_taxonomy_id'], $one['term_order'] );
		}
		return self::same_shape( $row, $meta, $terms );
	}

	/**
	 * The image of a post's mark for a point, in the shape of expected().
	 *
	 * @param int $id    Post.
	 * @param int $point Number of the point.
	 * @return array|null Null where there is no closed mark or no image.
	 */
	private static function image_of( int $id, int $point ): ?array {
		foreach ( self::marks( $id ) as $mark ) {
			if ( (int) $mark['point'] !== $point || 64 !== strlen( (string) $mark['sha'] ) ) {
				continue;
			}
			$text = AB_MCP_Restore_Points::image( (string) $mark['sha'] );
			if ( null === $text ) {
				return null;
			}
			$form = AB_MCP_Sync_Canon::decode( $text );
			return self::same_shape( (array) $form['row'], (array) $form['meta'], (array) $form['terms'] );
		}
		return null;
	}

	/**
	 * Rows, meta and relations with one type per place, the row by column.
	 *
	 * @param array $row   Row.
	 * @param array $meta  List of [meta_id, key, value].
	 * @param array $terms List of [term_taxonomy_id, term_order].
	 * @return array{row:array,meta:array,terms:array}
	 */
	private static function same_shape( array $row, array $meta, array $terms ): array {
		$out = array();
		foreach ( $row as $column => $value ) {
			$out[ (string) $column ] = null === $value ? null : (string) $value;
		}
		ksort( $out );
		return array(
			'row'   => $out,
			'meta'  => array_map(
				static function ( $one ) {
					$one = array_values( (array) $one );
					return array( (int) $one[0], (string) $one[1], null === $one[2] ? null : (string) $one[2] );
				},
				$meta
			),
			'terms' => array_map(
				static function ( $one ) {
					$one = array_values( (array) $one );
					return array( (int) $one[0], (int) $one[1] );
				},
				$terms
			),
		);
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
