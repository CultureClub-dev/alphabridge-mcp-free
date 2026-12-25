<?php
/**
 * The way back where the writer of a kind is not registered (I2 and I3 of
 * the seam, step T5): on two WordPress sites as
 * tests/integration/SyncPlanWithoutWriterTest.php (B the staging site, A
 * this process), a way back planned or led on with the registration as the
 * plugin loads it, post by its subtypes post and page (as U1 allows it)
 * and attachment, here only (after the move, a kind this plugin no longer
 * has).
 *
 * The cases whose run writes a term, a menu or a menu item forward with
 * every writer and then takes writers away (I2, I3, T1-1 to T1-4, the
 * beginning of a way back that leaves steps out, T4-9.1 to T4-9.5) are
 * tested in Pro, where the writers of those kinds are. Here a writer of
 * this test that writes nothing stands in the place of each of them in
 * the table of every writer (every_writer()).
 *
 * (P3, step T6; T9.4-1, T9.4-2) A run with the registration as the plugin
 * loads it (checked to be exactly post by its subtypes and attachment, no
 * writer of this test), forward
 * and back: a post (its text, and a category set on B), a page (its text)
 * and a new page. No answer is an error, the run closes as done, the
 * category of the post is written on A, phase 7 empties the caches of its
 * taxonomies, and the pair of the new page is based on its hash here; the
 * token of the way back binds the row of the post and, in a second phase,
 * that of the page (a change after the preview refuses the confirmation,
 * nothing is put back), and the way back, run to its end,
 * leaves the post and the page as before the run. The test of the move with
 * the real registrations of Free and Pro is in Pro.
 *
 * (T2-3, W3) A run of a page with post registered by subtype, post and
 * page each with a class of its own, led step by step: the stored journal
 * of the step of the page names the subtype of the plan, and writer_of()
 * on it gives the writer of page, read before phase 7 runs; the run closes
 * as done.
 *
 * (T7-3 on the way back, Zweig 7, Z2; Codex R3, R3-1) The class of this
 * plugin puts nothing back of a type it does not write, over the way back
 * as it runs (planned, confirmed, led with next): a navigation it is
 * registered for after the run wrote it, and a navigation whose journal
 * names page; phase 7 of the class registered for the navigation, or for
 * a global style, empties the page cache of the whole site. An attachment
 * goes back beside it: its writer puts it back through this class.
 *
 * The registrations made as the engine loads are kept before each case and
 * put back after it (reflection), for the other tests of the process.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Sites;
use AB_MCP_IT_Sync_Steps;
use AB_MCP_Protected_Store;
use AB_MCP_REST_Controller;
use AB_MCP_Staging;
use AB_MCP_Sync_Anchor;
use AB_MCP_Sync_Engine;
use AB_MCP_Sync_Guard;
use AB_MCP_Sync_Import;
use AB_MCP_Sync_Report;
use AB_MCP_Sync_Run;
use AB_MCP_Sync_Schema;
use AB_MCP_Sync_Writers;
use AB_MCP_Tool_Registry;
use AB_MCP_Tools_Staging;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;

require_once AB_MCP_DIR . 'includes/sync/class-sync-import.php';
require_once AB_MCP_DIR . 'includes/sync/class-sync-pairs-tool.php';
require_once AB_MCP_DIR . 'includes/sync/class-sync-report.php';
require_once AB_MCP_DIR . 'includes/sync/class-sync-push.php';
require_once AB_MCP_DIR . 'includes/tools/class-tools-staging.php';
require_once AB_MCP_DIR . 'includes/class-transfer.php';
require_once AB_MCP_DIR . 'includes/class-transfer-view.php';

/**
 * The writer of the subtype post in T2-3 only, a class of its own beside
 * the writer of page: the run of that case has no post, so nothing asks it
 * to write.
 */
final class SyncWayBackWithoutWriterTestPostWriter {
}

/**
 * A writer of term of this test in the place of the term writer, which is
 * in Pro: every_writer() registers it as the plugin that registers the
 * kind at the action ab_mcp_sync_writers. No case here asks it: none
 * plans or takes back a step of a term with it.
 */
final class SyncWayBackWithoutWriterTestTermWriter {
}

/** As SyncWayBackWithoutWriterTestTermWriter, for menu (the menu writer is in Pro). */
final class SyncWayBackWithoutWriterTestMenuWriter {
}

/** As SyncWayBackWithoutWriterTestTermWriter, for menu_item (the menu item writer is in Pro). */
final class SyncWayBackWithoutWriterTestMenuItemWriter {
}

/**
 * The writer of the subtype wp_navigation in the case of the backups that
 * are gone (Zweig 7 of the move): the class of this plugin writes posts and
 * pages, the navigation a subclass in Pro. This subclass of this test adds
 * the type and no rule: the case needs none (a navigation with links of its
 * own, of no theme).
 */
final class SyncWayBackWithoutWriterTestNavigationWriter extends \AB_MCP_Sync_Post_Writer {
	const TYPES = array( 'wp_navigation' );

	/**
	 * The rank of a navigation in the order of the plan, as Pro's writer
	 * gives it (Zweig 7, T5: the core asks the rule plan_rank(), it names
	 * no type): last where nothing orders it otherwise.
	 *
	 * @param array $item An item of the plan.
	 * @return int
	 */
	public static function plan_rank( array $item ) {
		unset( $item );
		return 1;
	}
}

/**
 * The writer of page in the case of the seam «take a new object out» (Z8b
 * limit 15, F6): the class of this plugin, which takes no new object out,
 * with take_out() as a writer of Pro gives it (P5, T2-P4): what the page
 * holds now into the backup of the step of the way back ($keep, read back),
 * then the page removed. It notes each page it is asked for.
 */
final class SyncWayBackWithoutWriterTestTakeOutWriter extends \AB_MCP_Sync_Post_Writer {
	/** @var int[] The pages it was asked to take out. */
	public static $asked = array();

	/**
	 * @param int      $live_id The page.
	 * @param array    $journal The journal of the step that made it.
	 * @param array    $backup  The backup of that step.
	 * @param callable $keep    Keeps data in the backup of the step of the way back.
	 * @return true|string|\WP_Error
	 */
	public static function take_out( $live_id, array $journal, array $backup, callable $keep ) {
		unset( $journal, $backup );
		self::$asked[] = (int) $live_id;
		$now = self::current( $live_id );
		if ( ! is_array( $now ) ) {
			return 'The page could not be read.';
		}
		$kept = $keep( $now );
		if ( is_wp_error( $kept ) ) {
			return $kept->get_error_message();
		}
		return false !== wp_delete_post( (int) $live_id, true ) ? true : new \WP_Error( 'ab_test_take_out', 'wp_delete_post() refused.' );
	}
}

/**
 * The writer of a font family in the case of a font removed on staging
 * (Z8b limit 10, F7): the class of this plugin with take_out() and
 * take_in() as the writer of fonts of Pro gives them (P5): its row and its
 * meta as stored into the backup of the step ($keep, read back), then the
 * post removed; laid in again from what it kept, under its own id.
 */
final class SyncWayBackWithoutWriterTestFontWriter extends \AB_MCP_Sync_Post_Writer {
	/** @var int|null A post its lock names beside the font family, as a family names its faces. */
	public static $beside = null;

	/** @var mixed What the journal of the step held under out when the writer was about to remove the family. */
	public static $noted = null;

	/** @var array<int,mixed> The objects each call of take_out() was given to take out (takes), by the object. */
	public static $takes = array();

	/** @var string[] What missing_files() names: the files of the font not at their place (Prüfstelle 2 Pro, 1). */
	public static $missing = array();

	/** @var string|null Why take_in() lays nothing in, as where its address is another's now; null where it does. */
	public static $refuses = null;

	/**
	 * The files the font laid in again names that are not at their place, as
	 * the writer of fonts of Pro names those a run of the code took.
	 *
	 * @param int   $live_id The font family.
	 * @param array $journal The journal of the step that took it out.
	 * @return string[]
	 */
	public static function missing_files( $live_id, array $journal ) {
		unset( $live_id, $journal );
		return self::$missing;
	}

	/**
	 * The lock of a font family names its faces here, as the writer of fonts
	 * of Pro takes them with it.
	 *
	 * @param int|null $live_id The font family.
	 * @param string   $subtype Its post type.
	 * @return array
	 */
	public static function guard_of( $live_id, $subtype ) {
		$covers = parent::guard_of( $live_id, $subtype );
		if ( null !== self::$beside ) {
			$covers['posts'][ self::$beside ] = 'wp_font_face';
		}
		foreach ( 'wp_font_family' === $subtype && null !== $live_id ? get_children( array( 'post_parent' => (int) $live_id, 'post_type' => 'wp_font_face', 'post_status' => 'any', 'fields' => 'ids' ) ) : array() as $face ) {
			$covers['posts'][ (int) $face ] = 'wp_font_face';
		}
		return $covers;
	}

	/**
	 * @param int      $live_id The font family.
	 * @param array    $journal The journal of the step.
	 * @param array    $backup  What the step read of it.
	 * @param callable $keep    Keeps data in the backup of the step.
	 * @return true|string|\WP_Error
	 */
	public static function take_out( $live_id, array $journal, array $backup, callable $keep ) {
		global $wpdb;
		self::$takes[ (int) $live_id ] = $journal['takes'] ?? null;
		unset( $journal, $backup );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE ID = %d", (int) $live_id ), ARRAY_A );
		if ( ! is_array( $row ) ) {
			return 'The font family could not be read.';
		}
		$kept = $keep(
			array(
				'row'  => $row,
				'meta' => $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key <> '_edit_lock' ORDER BY meta_id", (int) $live_id ), ARRAY_A ),
			)
		);
		if ( is_wp_error( $kept ) ) {
			return $kept->get_error_message();
		}
		// The journal of the step as stored right before the removal.
		$lock        = \AB_MCP_Sync_Guard::record();
		$step        = is_array( $lock ) ? \AB_MCP_Sync_Run::step( (int) $lock['run_id'], (int) $lock['seq'] ) : null;
		self::$noted = is_array( $step ) && is_array( $step['parts'] ) ? ( $step['parts']['out'] ?? null ) : null;
		return false !== wp_delete_post( (int) $live_id, true ) ? true : new \WP_Error( 'ab_test_take_out', 'wp_delete_post() refused.' );
	}

	/**
	 * @param int     $live_id The font family.
	 * @param array   $journal The journal of the step that took it out.
	 * @param array[] $kept    What take_out() kept, in its order.
	 * @return true|string|\WP_Error
	 */
	public static function take_in( $live_id, array $journal, array $kept ) {
		global $wpdb;
		unset( $journal );
		if ( null !== self::$refuses ) {
			return self::$refuses;
		}
		foreach ( $kept as $data ) {
			if ( false === $wpdb->insert( $wpdb->posts, $data['row'] ) ) {
				return new \WP_Error( 'ab_test_take_in', 'The row was not laid in.' );
			}
			foreach ( $data['meta'] as $one ) {
				$wpdb->insert( $wpdb->postmeta, $one );
			}
		}
		clean_post_cache( (int) $live_id );
		return true;
	}
}

final class SyncWayBackWithoutWriterTest extends TestCase {

	/**
	 * The uploads of both sites in I2 (the option upload_path), a root of
	 * this class alone, removed before each case: another class may leave
	 * files in wp-content/uploads, and the image is to have one name on both
	 * sites (as SyncMediaTest has its own).
	 */
	private const UPLOADS = 'wp-content/uploads-rueckweg-ohne-schreiber';

	/** The date of every object of I2 on both sites, so that they are paired equal. */
	private const DATE = '2026-10-01 10:00:00';

	/** @var array|null The table of the writers as the engine registered it. */
	private $kept = null;

	/** @var string|null DOCUMENT_ROOT before the case. */
	private $docroot_before;

	protected function setUp(): void {
		AB_MCP_IT_Sites::reset( 'a' );
		AB_MCP_IT_Sites::reset( 'b' );
		self::wipe();
		$this->docroot_before     = $_SERVER['DOCUMENT_ROOT'] ?? null;
		$_SERVER['DOCUMENT_ROOT'] = AB_MCP_IT_Sites::docroot( 'a' );
		AB_MCP_Protected_Store::forget();
		AB_MCP_Sync_Schema::forget();
		AB_MCP_Sync_Guard::disarm();
		delete_option( AB_MCP_Sync_Guard::OPTION );
		delete_option( \AB_MCP_Change_Lock::OPTION );
		wp_set_current_user( self::admin() );
		self::assertIsArray( AB_MCP_Sync_Schema::install() );
		$this->kept = ( new ReflectionProperty( AB_MCP_Sync_Writers::class, 'writers' ) )->getValue();
		$this->every_writer();
	}

	/**
	 * Every writer: the table as the engine registered it, and for the
	 * kinds term, menu and menu_item, which the plugin registers at the
	 * action ab_mcp_sync_writers that has their writers (in Pro; this
	 * plugin no longer does), a writer of this test each. A case takes
	 * them away with loaded(); tearDown() puts the table back without
	 * them.
	 */
	private function every_writer(): void {
		( new ReflectionProperty( AB_MCP_Sync_Writers::class, 'writers' ) )->setValue( null, $this->kept );
		self::assertTrue( AB_MCP_Sync_Writers::register( 'term', AB_MCP_Sync_Writers::WHOLE, SyncWayBackWithoutWriterTestTermWriter::class ) );
		self::assertTrue( AB_MCP_Sync_Writers::register( 'menu', AB_MCP_Sync_Writers::WHOLE, SyncWayBackWithoutWriterTestMenuWriter::class ) );
		self::assertTrue( AB_MCP_Sync_Writers::register( 'menu_item', AB_MCP_Sync_Writers::WHOLE, SyncWayBackWithoutWriterTestMenuItemWriter::class ) );
	}

	protected function tearDown(): void {
		( new ReflectionProperty( AB_MCP_Sync_Writers::class, 'writers' ) )->setValue( null, $this->kept );
		if ( null === $this->docroot_before ) {
			unset( $_SERVER['DOCUMENT_ROOT'] );
		} else {
			$_SERVER['DOCUMENT_ROOT'] = $this->docroot_before;
		}
		AB_MCP_Protected_Store::forget();
		AB_MCP_Sync_Guard::disarm();
		delete_option( \AB_MCP_Change_Lock::OPTION );
	}

	public static function tearDownAfterClass(): void {
		AB_MCP_IT_Sites::reset( 'a' );
		AB_MCP_IT_Sites::reset( 'b' );
		// The uploads as the sites have them again (the option is gone with
		// the reset): the cache of this process forgets this class's root,
		// as SyncMediaTest does.
		wp_upload_dir( null, false, true );
		self::wipe();
		AB_MCP_Protected_Store::forget();
		AB_MCP_Sync_Schema::forget();
	}

	/* ------------------------------------------------------------ helpers */

	private static function admin(): int {
		return (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'];
	}

	/** The protected store of both sites and the uploads of this class on both removed. */
	private static function wipe(): void {
		$root = (string) AB_MCP_IT_Sites::state()['root'];
		self::remove_tree( $root . '/ab-mcp-store', $root );
		foreach ( array( 'a', 'b' ) as $site ) {
			self::remove_tree( AB_MCP_IT_Sites::docroot( $site ) . '/' . self::UPLOADS, $root );
		}
	}

	private static function remove_tree( string $path, string $root ): void {
		if ( 0 !== strpos( $path, $root . '/' ) ) {
			throw new RuntimeException( "Will not remove $path: it is not in AB_IT_ROOT." );
		}
		if ( is_link( $path ) || is_file( $path ) ) {
			unlink( $path );
			return;
		}
		if ( ! is_dir( $path ) ) {
			return;
		}
		foreach ( array_diff( (array) scandir( $path ), array( '.', '..' ) ) as $entry ) {
			self::remove_tree( $path . '/' . $entry, $root );
		}
		rmdir( $path );
	}

	/** Steps on site B. */
	private static function b( array $steps ): array {
		return AB_MCP_IT_Sync_Steps::run( 'b', $steps );
	}

	/** B the staging site of A, A the production site of B with B's key confirmed. */
	private static function pair(): void {
		$b = self::b(
			array(
				array( 'op' => 'write_access' ),
				array(
					'op'          => 'staging_save',
					'role'        => 'staging',
					'partner_url' => AB_MCP_IT_Sites::url( 'a' ),
					'source'      => 'form',
				),
				array(
					'op' => 'pairing_code',
					'as' => 'code',
				),
			)
		);
		\AB_MCP_Settings::set( \AB_MCP_Site_Mode::KEY, \AB_MCP_Site_Mode::FULL );
		$saved = AB_MCP_Staging::save( 'production', AB_MCP_IT_Sites::url( 'b' ), 'staging', self::admin(), 'form' );
		self::assertIsArray( $saved, is_wp_error( $saved ) ? $saved->get_error_message() : '' );
		$prepared = AB_MCP_Sync_Anchor::prepare_from_code( $b['code'], self::admin() );
		self::assertIsArray( $prepared, is_wp_error( $prepared ) ? $prepared->get_error_message() : '' );
		self::assertIsArray( AB_MCP_Sync_Anchor::confirm( $prepared['fingerprint'], self::admin() ) );
	}

	/** B packs its inventory and A takes it over: the package ids. */
	private static function staged(): array {
		self::b( array( array( 'op' => 'store_cleanup', 'now' => time() + 2 * DAY_IN_SECONDS ) ) );
		$ids    = array();
		$cursor = null;
		do {
			$step = array(
				'op'      => 'export',
				'purpose' => 'inventory',
				'as'      => 'package',
			);
			if ( null !== $cursor ) {
				$step['cursor'] = $cursor;
			}
			$package = self::b( array( $step ) )['package'];
			$cursor  = $package['cursor'];
			$ids[]   = self::import_package( $package, 'inventory', null );
		} while ( null !== $cursor && count( $ids ) < 50 );
		return $ids;
	}

	/** A package of B taken over here, chunk by chunk. */
	private static function import_package( array $package, string $purpose, ?string $report_hash ): string {
		$begin = array(
			'package_id' => $package['package_id'],
			'manifest'   => $package['manifest'],
			'purpose'    => $purpose,
		);
		if ( null !== $report_hash ) {
			$begin['report_hash'] = $report_hash;
		}
		$state = AB_MCP_Sync_Import::call( $begin );
		self::assertIsArray( $state, is_wp_error( $state ) ? $state->get_error_message() : '' );
		$steps = array();
		foreach ( range( 0, $package['chunks'] - 1 ) as $i ) {
			$steps[] = array(
				'op'         => 'export_chunk',
				'package_id' => $package['package_id'],
				'chunk'      => $i,
				'as'         => 'c' . $i,
			);
		}
		$data = self::b( $steps );
		foreach ( range( 0, $package['chunks'] - 1 ) as $i ) {
			$state = AB_MCP_Sync_Import::call(
				array(
					'package_id' => $package['package_id'],
					'chunk'      => $i,
					'data'       => $data[ 'c' . $i ]['data'],
				)
			);
			self::assertIsArray( $state, is_wp_error( $state ) ? $state->get_error_message() : '' );
		}
		self::assertTrue( $state['complete'] );
		return (string) $package['package_id'];
	}

	/**
	 * A tool of the staging group through the gate of the plugin, in this process; Pro from the
	 * first call of wp_site_push or wp_site_revert on (AB_MCP_IT_Edition).
	 */
	private static function gated( string $name, array $a ) {
		\AB_MCP_IT_Edition::pro_for( $name );
		$r = new AB_MCP_Tool_Registry();
		AB_MCP_Tools_Staging::register( $r );
		return AB_MCP_REST_Controller::run_tool( $name, $r->get( $name ), $a );
	}

	/** Every equal entry of a fresh proposal paired. */
	private static function paired( array $ids ): void {
		$answer = self::gated( 'wp_site_pairs', array( 'action' => 'propose', 'packages' => $ids ) );
		while ( is_array( $answer ) && false === $answer['done'] ) {
			$answer = self::gated( 'wp_site_pairs', array( 'action' => 'propose', 'proposal_id' => $answer['proposal_id'] ) );
		}
		self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_message() : '' );
		$args    = array(
			'action'      => 'confirm',
			'proposal_id' => $answer['proposal_id'],
			'categories'  => array( 'equal' ),
		);
		$preview = self::gated( 'wp_site_pairs', $args );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		$done = self::gated( 'wp_site_pairs', $args + array( 'confirm_token' => $preview['confirm_token'] ) );
		self::assertIsArray( $done, is_wp_error( $done ) ? $done->get_error_message() : '' );
	}

	/** wp_site_diff in this process, worked out to its end and paged: every entry in all. */
	private static function report( array $ids ): array {
		$answer = AB_MCP_Sync_Report::call( array( 'packages' => $ids ) );
		for ( $calls = 1; is_array( $answer ) && false === $answer['done'] && $calls < 300; $calls++ ) {
			$answer = AB_MCP_Sync_Report::call( array( 'report_id' => $answer['report_id'] ) );
		}
		self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_message() : '' );
		self::assertTrue( $answer['done'] );
		$all  = $answer['entries'];
		$page = $answer;
		for ( $pages = 0; null !== $page['cursor'] && $pages < 300; $pages++ ) {
			$page = AB_MCP_Sync_Report::call( array( 'report_id' => $answer['report_id'], 'cursor' => $page['cursor'] ) );
			self::assertIsArray( $page );
			$all = array_merge( $all, $page['entries'] );
		}
		$answer['all'] = $all;
		return $answer;
	}

	/** The entry of an object of this kind and subtype by the name of its staging side (slug, or the file of an attachment). */
	private static function entry( array $report, string $kind, string $subtype, string $name ): array {
		foreach ( $report['all'] as $entry ) {
			$identity = $entry['staging']['identity'] ?? array();
			if ( $kind === $entry['kind'] && $subtype === $entry['subtype'] && in_array( $name, array( $identity['post_name'] ?? null, $identity['slug'] ?? null, $identity['file'] ?? null ), true ) ) {
				return $entry;
			}
		}
		self::fail( "No entry of the $kind $subtype $name in the report." );
	}

	/** The arguments of a plan of these entries of the report, with the package of their objects. */
	private static function args( array $report, array $entries ): array {
		$refs = array();
		foreach ( $entries as $entry ) {
			$refs[] = array(
				'kind' => $entry['kind'],
				'ref'  => (string) $entry['staging']['ref'],
			);
		}
		self::b( array( array( 'op' => 'store_cleanup', 'now' => time() + 2 * DAY_IN_SECONDS ) ) );
		$package = self::b(
			array(
				array(
					'op'          => 'export',
					'purpose'     => 'objects',
					'report_hash' => $report['report_hash'],
					'refs'        => $refs,
					'as'          => 'package',
				),
			)
		)['package'];
		return array(
			'action'    => 'plan',
			'report_id' => $report['report_id'],
			'select'    => array_map( static fn( $e ) => (int) $e['n'], $entries ),
			'packages'  => array( self::import_package( $package, 'objects', $report['report_hash'] ) ),
		);
	}

	/**
	 * The registration as the plugin loads it: the table kept before the
	 * case, without the writers of this test (every_writer(), and those a
	 * case registers itself); tearDown() puts the same table back.
	 */
	private function loaded(): void {
		( new ReflectionProperty( AB_MCP_Sync_Writers::class, 'writers' ) )->setValue( null, $this->kept );
	}

	/** The way back of a run planned and confirmed in this process. */
	private static function revert( int $run_id ): array {
		$args    = array(
			'action' => 'plan',
			'run_id' => $run_id,
		);
		$preview = self::gated( 'wp_site_revert', $args );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		$begun = self::gated( 'wp_site_revert', $args + array( 'confirm_token' => $preview['confirm_token'] ) );
		self::assertIsArray( $begun, is_wp_error( $begun ) ? $begun->get_error_message() : '' );
		return $begun;
	}

	/** A run of these plan arguments, confirmed and led to its close, each answer no error: its id. */
	private static function forward( array $args ): int {
		$preview = self::gated( 'wp_site_push', $args );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		$run = self::gated( 'wp_site_push', $args + array( 'confirm_token' => $preview['confirm_token'] ) );
		self::assertIsArray( $run, is_wp_error( $run ) ? $run->get_error_message() : '' );
		for ( $i = 0; $i < 24; $i++ ) {
			$answer = self::gated( 'wp_site_push', array( 'action' => 'next', 'run_id' => (int) $run['run_id'] ) );
			self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_message() : '' );
			if ( in_array( $answer['state'], AB_MCP_Sync_Schema::CLOSED, true ) ) {
				return (int) $run['run_id'];
			}
		}
		self::fail( 'The run closes.' );
	}

	/** The same steps on both sites, each in a process of its own, then the caches of this process forgotten: the results by site. */
	private static function both( array $steps ): array {
		$out = array(
			'a' => AB_MCP_IT_Sync_Steps::run( 'a', $steps ),
			'b' => AB_MCP_IT_Sync_Steps::run( 'b', $steps ),
		);
		wp_cache_flush();
		wp_upload_dir( null, false, true );
		return $out;
	}

	/** The block of a paragraph. */
	private static function para( string $text ): string {
		return '<!-- wp:paragraph --><p>' . $text . '</p><!-- /wp:paragraph -->';
	}

	/** The arguments of a published post of a type, of the date of I2. */
	private static function post( string $type, string $name, string $content ): array {
		return array(
			'post_type'     => $type,
			'post_status'   => 'publish',
			'post_title'    => ucfirst( $name ),
			'post_name'     => $name,
			'post_content'  => $content,
			'post_author'   => 1,
			'post_date'     => self::DATE,
			'post_date_gmt' => self::DATE,
		);
	}

	/** The rows of A of the objects of I2 by name: the post and the page in posts, every other post in posts, postmeta and term_relationships (a menu item, an attachment and a template keep data there), the category and the menu in terms and term_taxonomy, the tagline and the widget area as options. */
	private static function rows_a( array $ids ): array {
		$out = array();
		foreach ( $ids as $name => $id ) {
			if ( in_array( $name, array( 'term', 'menu' ), true ) ) {
				$out[ $name ] = array( AB_MCP_IT_Sites::rows( 'a', 'terms', array( 'term_id' => (string) $id ) ), AB_MCP_IT_Sites::rows( 'a', 'term_taxonomy', array( 'term_id' => (string) $id ) ) );
			} elseif ( 'option' === $name ) {
				$out[ $name ] = AB_MCP_IT_Sites::rows( 'a', 'options', array( 'option_name' => 'blogdescription' ) );
			} elseif ( 'widget_area' === $name ) {
				$out[ $name ] = array( AB_MCP_IT_Sites::rows( 'a', 'options', array( 'option_name' => 'widget_text' ) ), AB_MCP_IT_Sites::rows( 'a', 'options', array( 'option_name' => 'sidebars_widgets' ) ) );
			} elseif ( in_array( $name, array( 'post', 'page' ), true ) ) {
				$out[ $name ] = AB_MCP_IT_Sites::rows( 'a', 'posts', array( 'ID' => (string) $id ) );
			} else {
				$out[ $name ] = array( AB_MCP_IT_Sites::rows( 'a', 'posts', array( 'ID' => (string) $id ) ), AB_MCP_IT_Sites::rows( 'a', 'postmeta', array( 'post_id' => (string) $id ) ), AB_MCP_IT_Sites::rows( 'a', 'term_relationships', array( 'object_id' => (string) $id ) ) );
			}
		}
		return $out;
	}

	/**
	 * After the way back with the registration as the plugin loads it: the
	 * post and the page as before
	 * the run but for the time of the change (the way back sets it anew),
	 * every other object of A as the run wrote it.
	 */
	private static function back_and_left( array $ids, array $before, array $written ): void {
		$unchanged = static fn( array $rows ): array => array_map( static fn( array $row ): array => array_diff_key( $row, array_flip( array( 'post_modified', 'post_modified_gmt' ) ) ), $rows );
		foreach ( self::rows_a( $ids ) as $name => $rows ) {
			if ( in_array( $name, array( 'post', 'page' ), true ) ) {
				self::assertSame( $unchanged( $before[ $name ] ), $unchanged( $rows ), "The $name went back: post and page are registered." );
			} else {
				self::assertSame( $written[ $name ], $rows, "Nothing of the $name written or put back: its rows as the run wrote them." );
			}
		}
	}

	/* -------------------------------------------------------------- cases */

	/**
	 * Prüft: (P3, T9.4-1) with the registration as the plugin loads it, no
	 * writer of this test and none taken away: the table before the run is
	 * exactly post by its subtypes post and page and attachment whole, else
	 * red, not skipped. A run of a post (its text, and a category set on B),
	 * a page (its text) and a new page, planned and led with it: no answer
	 * is an error, the run closes as
	 * done, the category of the post is on A, phase 7 empties the caches of
	 * each written object by the writer of its journal and skips none (its
	 * result: skipped empty, the post and both pages in objects; P-T5-7;
	 * post_write() called once for each, by id, through the purgers of the
	 * page cache; Codex R3, R3-2)
	 * and the caches of the taxonomy category, and the pair of the new page
	 * has its hash here as its base. Its way back (P2, T9.4-2): the post
	 * changed on A after the preview, the confirmation is refused
	 * (ab_mcp_confirm_mismatch) and nothing is put back; the change undone,
	 * in a second phase the page changed on A after a preview anew, refused
	 * the same way, nothing put back; that change undone, the way back runs
	 * to its end without an error, and the post
	 * and the page are as before the run but for the time of the change,
	 * the category of the post as well. Read, not asserted: the end of the
	 * way back (the new page goes into the trash, Thomas' word «a» of
	 * 15.12.2026; before, a rest).
	 * Sonst: in Free alone the simplest run breaks with an error (P3), or a
	 * way back overwrites a change that came after its preview (P2); a
	 * writer asked without the subtype skips each written object
	 * in phase 7 without an error (Zweig 7, Z3), empties no taxonomy, finds
	 * each written post changed, bases the new pair on 64 zeros, or binds no
	 * row in the way back.
	 */
	public function testARunOfAPostAndPagesWithPostAloneGoesOverAndBackAndItsWayBackBindsThePost(): void {
		// (T9.4-1) The table as the plugin loads it, without the writers of
		// this test setUp() registers.
		$this->loaded();
		self::assertSame(
			array(
				'post'       => array(
					'post' => \AB_MCP_Sync_Post_Writer::class,
					'page' => \AB_MCP_Sync_Post_Writer::class,
				),
				'attachment' => array( AB_MCP_Sync_Writers::WHOLE => \AB_MCP_Sync_Attachment_Writer::class ),
			),
			AB_MCP_Sync_Writers::all(),
			'The table before the run is the one the plugin loads: post by its subtypes post and page, attachment whole, no other kind.'
		);
		self::pair();
		$made = self::both(
			array(
				array( 'op' => 'insert_term', 'name' => 'Themen', 'taxonomy' => 'category', 'as' => 'kat' ),
				array( 'op' => 'insert_post', 'args' => self::post( 'post', 'notiz', self::para( 'Alt' ) ), 'as' => 'post' ),
				array( 'op' => 'insert_post', 'args' => self::post( 'page', 'ueber', self::para( 'Alt' ) ), 'as' => 'page' ),
			)
		);
		$a = array_map( 'intval', $made['a'] );
		$b = array_map( 'intval', $made['b'] );
		self::paired( self::staged() );
		self::b(
			array(
				array( 'op' => 'set_terms', 'post' => $b['post'], 'terms' => array( $b['kat'] ), 'taxonomy' => 'category' ),
				array( 'op' => 'update_post', 'args' => array( 'ID' => $b['post'], 'post_content' => self::para( 'Neu' ) ) ),
				array( 'op' => 'update_post', 'args' => array( 'ID' => $b['page'], 'post_content' => self::para( 'Neu' ) ) ),
				array( 'op' => 'insert_post', 'args' => self::post( 'page', 'kontakt', self::para( 'Neu' ) ) ),
			)
		);
		$report  = self::report( self::staged() );
		$args    = self::args( $report, array( self::entry( $report, 'post', 'post', 'notiz' ), self::entry( $report, 'post', 'page', 'ueber' ), self::entry( $report, 'post', 'page', 'kontakt' ) ) );
		$ids     = array( 'post' => $a['post'], 'page' => $a['page'] );
		$terms   = static fn(): array => AB_MCP_IT_Sites::rows( 'a', 'term_relationships', array( 'object_id' => (string) $a['post'] ) );
		$before  = array( self::rows_a( $ids ), $terms() );
		$emptied = array();
		$spy     = static function ( $term_ids, $taxonomy ) use ( &$emptied ): void {
			if ( in_array( 'run_post', array_column( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ), 'function' ), true ) ) {
				$emptied[] = (string) $taxonomy;
			}
		};
		// The emptying itself in phase 7 (Codex R3, R3-2): a purger of the
		// page cache notes each call of run_post() with its scope and id.
		$purged = array();
		$purger = static function ( $all, $scope ) use ( &$purged ) {
			$all['ab_test_purger'] = static function ( ...$args ) use ( &$purged, $scope ): void {
				if ( in_array( 'run_post', array_column( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ), 'function' ), true ) ) {
					$purged[] = (string) $scope . ':' . implode( ',', array_map( 'intval', $args ) );
				}
			};
			return $all;
		};
		add_action( 'clean_term_cache', $spy, 10, 2 );
		add_filter( 'ab_mcp_pro_page_cache_purgers', $purger, 10, 2 );
		try {
			$push = self::forward( $args );
		} finally {
			remove_action( 'clean_term_cache', $spy, 10 );
			remove_filter( 'ab_mcp_pro_page_cache_purgers', $purger, 10 );
		}
		$run = AB_MCP_Sync_Run::get( $push );
		self::assertSame( 'closed_done', $run['state'], 'Every written object hashes to its target.' );
		self::assertSame( array( (string) get_term( $a['kat'], 'category' )->term_taxonomy_id ), array_column( $terms(), 'term_taxonomy_id' ), 'The category of the post is written on A.' );
		self::assertContains( 'category', $emptied, 'Phase 7 empties the caches of the taxonomy of the post.' );
		self::assertContains( 'post_format', $emptied, 'Phase 7 empties the taxonomies of the post writer asked by its subtype (post_format, which only that writer names).' );
		$new = (int) AB_MCP_IT_Sites::rows( 'a', 'posts', array( 'post_name' => 'kontakt' ) )[0]['ID'];
		// The result of phase 7 (P-T5-7): each written object emptied by the
		// writer of its journal, none skipped.
		$steps = AB_MCP_Sync_Run::steps( $push );
		self::assertIsArray( $steps, is_wp_error( $steps ) ? $steps->get_error_message() : '' );
		$seven = array_values( array_filter( $steps, static fn( $s ) => 'post' === $s['op'] ) );
		self::assertCount( 1, $seven, 'One step of phase 7.' );
		$result = is_array( $seven[0]['result'] ) ? $seven[0]['result'] : array();
		$zeig   = ' ' . json_encode( $result );
		self::assertSame( array(), $result['skipped'] ?? null, 'Phase 7 skipped no written object: each has the writer of its journal.' . $zeig );
		$emptied_ids = array_map( 'strval', array_keys( $result['objects'] ?? array() ) );
		$written_ids = array( (string) $a['post'], (string) $a['page'], (string) $new );
		sort( $emptied_ids );
		sort( $written_ids );
		self::assertSame( $written_ids, $emptied_ids, 'Phase 7 emptied the post and both pages by their writer, each once.' . $zeig );
		$want = array();
		foreach ( $written_ids as $id ) {
			$want[ 'post:' . $id ] = 1;
		}
		$calls = array_count_values( $purged );
		ksort( $want );
		ksort( $calls );
		self::assertSame( $want, $calls, 'Phase 7 calls post_write() of the post and both pages once each (the page cache of each post): ' . json_encode( $purged ) );
		self::assertSame( \AB_MCP_Sync_Post_Writer::live_hash( $new, AB_MCP_Sync_Engine::context( $run )['source'] ), \AB_MCP_Sync_Pairs::find_live( (string) $run['source_id'], 'post', (string) $new )['base_live'], 'The pair of the new page is based on its hash here, not on 64 zeros.' );
		// The way back (P2): after its preview the row of the post changes, in
		// a second phase after a preview anew that of the page; each time the
		// confirmation is refused, nothing is put back and the change is
		// undone. Then a way back anew to its end.
		$back = array(
			'action' => 'plan',
			'run_id' => $push,
		);
		foreach ( $ids as $name => $id ) {
			$preview = self::gated( 'wp_site_revert', $back );
			self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
			$wrote = (string) AB_MCP_IT_Sites::rows( 'a', 'posts', array( 'ID' => (string) $id ) )[0]['post_content'];
			AB_MCP_IT_Sync_Steps::run( 'a', array( array( 'op' => 'raw_post', 'post' => $id, 'set' => array( 'post_content' => self::para( 'Fremd' ) ) ) ) );
			wp_cache_flush();
			$changed = array( self::rows_a( $ids ), $terms() );
			$refused = self::gated( 'wp_site_revert', $back + array( 'confirm_token' => $preview['confirm_token'] ) );
			self::assertSame( 'ab_mcp_confirm_mismatch', is_wp_error( $refused ) ? $refused->get_error_code() : null, "The token of the way back binds the row of the $name." );
			wp_cache_flush();
			self::assertSame( $changed, array( self::rows_a( $ids ), $terms() ), "The confirmation refused for the $name: nothing is put back." );
			AB_MCP_IT_Sync_Steps::run( 'a', array( array( 'op' => 'raw_post', 'post' => $id, 'set' => array( 'post_content' => $wrote ) ) ) );
			wp_cache_flush();
		}
		$answer = self::revert( $push );
		for ( $i = 0; $i < 12 && ! in_array( $answer['state'], AB_MCP_Sync_Schema::CLOSED, true ); $i++ ) {
			$answer = self::gated( 'wp_site_revert', array( 'action' => 'next', 'run_id' => (int) $answer['run_id'] ) );
			self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_code() . ': ' . $answer->get_error_message() : '' );
		}
		self::assertContains( $answer['state'], AB_MCP_Sync_Schema::CLOSED, 'The way back runs to its end.' );
		self::back_and_left( $ids, $before[0], array() );
		self::assertSame( $before[1], $terms(), 'The category of the post is back as before the run.' );
	}

	/**
	 * Prüft: (T2-3, W3) the kind post registered by subtype, post and page
	 * each with a class of its own (page AB_MCP_Sync_Post_Writer, post a
	 * class of this test that writes nothing here): a page, paired and its
	 * text changed on B, goes over in a run led step by step with next. Read
	 * from the step of the page as it is stored, once it is done and while
	 * the step of phase 7 is still planned: the identity of the object of its
	 * journal names the subtype of the plan (post_type page), and
	 * AB_MCP_Sync_Engine::writer_of() on that journal gives the class
	 * writer( 'post', 'page' ) gives, not the one of post. Then the run
	 * closes as done.
	 * Sonst: after the move the way back of an object would not find its
	 * writer.
	 */
	public function testAForwardRunOfAKindBySubtypeJournalsTheSubtypeOfThePlanAndWriterOfFindsItsWriter(): void {
		self::pair();
		$made = self::both(
			array(
				array( 'op' => 'insert_post', 'args' => self::post( 'page', 'ueber', self::para( 'Alt' ) ), 'as' => 'page' ),
			)
		);
		$b = array_map( 'intval', $made['b'] );
		self::paired( self::staged() );
		self::b(
			array(
				array( 'op' => 'update_post', 'args' => array( 'ID' => $b['page'], 'post_content' => self::para( 'Neu' ) ) ),
			)
		);
		$report = self::report( self::staged() );
		$args   = self::args( $report, array( self::entry( $report, 'post', 'page', 'ueber' ) ) );
		AB_MCP_Sync_Writers::reset();
		self::assertTrue( AB_MCP_Sync_Writers::register( 'post', array( 'post' ), SyncWayBackWithoutWriterTestPostWriter::class ) );
		self::assertTrue( AB_MCP_Sync_Writers::register( 'post', array( 'page' ), AB_MCP_Sync_Engine::WRITERS['post'] ) );
		self::assertSame( SyncWayBackWithoutWriterTestPostWriter::class, AB_MCP_Sync_Engine::writer( 'post', 'post' ) );
		self::assertSame( AB_MCP_Sync_Engine::WRITERS['post'], AB_MCP_Sync_Engine::writer( 'post', 'page' ) );
		$preview = self::gated( 'wp_site_push', $args );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		$begun = self::gated( 'wp_site_push', $args + array( 'confirm_token' => $preview['confirm_token'] ) );
		self::assertIsArray( $begun, is_wp_error( $begun ) ? $begun->get_error_message() : '' );
		$run = (int) $begun['run_id'];
		$of  = static function ( string $op ) use ( $run ): array {
			$steps = AB_MCP_Sync_Run::steps( $run );
			self::assertIsArray( $steps, is_wp_error( $steps ) ? $steps->get_error_message() : '' );
			return array_values( array_filter( $steps, static fn( array $step ): bool => $op === $step['op'] ) );
		};
		self::assertCount( 1, $of( 'write' ), 'One write step, the page.' );
		self::assertCount( 1, $of( 'post' ), 'One step of phase 7.' );
		for ( $i = 0; $i < 24 && in_array( $of( 'write' )[0]['state'], array( 'planned', 'begun' ), true ); $i++ ) {
			$answer = self::gated( 'wp_site_push', array( 'action' => 'next', 'run_id' => $run ) );
			self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_code() . ': ' . $answer->get_error_message() : '' );
		}
		$page = $of( 'write' )[0];
		self::assertSame( 'done', $page['state'], 'The step of the page is written.' );
		self::assertSame( 'planned', $of( 'post' )[0]['state'], 'Phase 7 has not run: what follows is read from the stored step.' );
		self::assertSame( 'page', $page['parts']['object']['identity']['post_type'] ?? null, 'The stored journal of the step names the subtype of the plan.' );
		self::assertSame( AB_MCP_Sync_Engine::writer( 'post', 'page' ), AB_MCP_Sync_Engine::writer_of( $page['parts'] ), 'writer_of() on the stored journal gives the writer of page.' );
		self::assertNotSame( AB_MCP_Sync_Engine::writer( 'post', 'post' ), AB_MCP_Sync_Engine::writer_of( $page['parts'] ), 'writer_of() on the stored journal does not give the writer of post.' );
		for ( $i = 0; $i < 24 && ! in_array( AB_MCP_Sync_Run::get( $run )['state'], AB_MCP_Sync_Schema::CLOSED, true ); $i++ ) {
			$answer = self::gated( 'wp_site_push', array( 'action' => 'next', 'run_id' => $run ) );
			self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_code() . ': ' . $answer->get_error_message() : '' );
		}
		self::assertSame( 'closed_done', AB_MCP_Sync_Run::get( $run )['state'], 'The run closes as done.' );
	}

	/**
	 * Prüft: the preview of the way back of a closed run whose backups are gone is refused with its
	 * code before the writer is asked, over steps too; a first step that made a new object asks nothing.
	 * Sonst: the plan would go on and the way back fail in a step, or the answer would say to renew the
	 * licence; or a run whose first step made a new object would never be asked.
	 */
	public function testAWayBackOfARunWhoseBackupsAreGoneIsRefusedInThePreviewBeforeTheWriterIsAsked(): void {
		self::pair();
		$link = static fn( string $label ): string => '<!-- wp:navigation-link {"label":"' . $label . '","url":"https://example.test/","kind":"custom","isTopLevelLink":true} /-->';
		$nav  = self::both( array( array( 'op' => 'insert_post', 'args' => self::post( 'wp_navigation', 'hauptmenu', $link( 'Start' ) ), 'as' => 'wp_navigation' ) ) )['b']['wp_navigation'];
		self::paired( self::staged() );
		self::b( array( array( 'op' => 'insert_post', 'args' => self::post( 'post', 'fresh', self::para( 'Neu' ) ) ), array( 'op' => 'update_post', 'args' => array( 'ID' => $nav, 'post_content' => $link( 'Start' ) . $link( 'Kontakt' ) ) ) ) );
		// The navigation by a writer of this test (its writer is in Pro).
		self::assertTrue( AB_MCP_Sync_Writers::register( 'post', array( 'wp_navigation' ), SyncWayBackWithoutWriterTestNavigationWriter::class ) );
		$report = self::report( self::staged() );
		$run    = self::forward( self::args( $report, array( self::entry( $report, 'post', 'post', 'fresh' ), self::entry( $report, 'post', 'wp_navigation', 'hauptmenu' ) ) ) );
		$plan   = self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => $run ) );
		self::assertFalse( is_wp_error( $plan ), 'While the backups of run ' . $run . ' lie in the store, its way back is planned.' );
		self::assertSame( array( 'create', 'trash where unchanged' ), array( $plan['preview']['steps'][1]['op'], $plan['preview']['steps'][1]['will'] ), 'The step the way back reaches first made the new post; the preview names it last, into the trash (Thomas\' word «a», 15.12.2026; before, a rest).' );
		self::assertNotSame( 'create', $plan['preview']['steps'][0]['op'], 'The step the way back reaches later changed the navigation that was there.' );
		$seqs = array_column( $plan['preview']['steps'], 'seq' );
		self::assertTrue( \AB_MCP_Sync_Backup::has( $run ), 'The backups of run ' . $run . ' lie in the store before they are removed.' );
		$gid  = \AB_MCP_Sync_Backup::group( $run );
		$gone = AB_MCP_Protected_Store::remove( 'backups', $gid );
		self::assertTrue( $gone, 'The group of run ' . $run . ' is removed whole.' );
		$made = static fn(): array => array( AB_MCP_Sync_Run::get( $run )['state'], array_column( AB_MCP_Sync_Run::reverts_of( $run ), 'run_id' ), AB_MCP_Sync_Run::steps( $run ) );
		$was  = $made();
		$plan = self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => $run ) );
		self::assertInstanceOf( \WP_Error::class, $plan, 'The backups of run ' . $run . ' are gone: the preview of its way back is refused.' );
		self::assertSame( 'ab_mcp_sync_revert_backups_gone', $plan->get_error_code(), 'The refusal of backups that are gone has a code of its own.' );
		self::assertStringContainsString( 'The backups of run ' . $run . ' are no longer in the protected store', $plan->get_error_message(), 'The refusal names the run and that its backups are gone.' );
		foreach ( array( 'expired', 'deadline' ) as $word ) {
			self::assertStringNotContainsString( $word, $plan->get_error_message(), 'The refusal names the rule, not a time that ran out.' );
		}
		$some = self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => $run, 'steps' => $seqs ) );
		self::assertSame( 'ab_mcp_sync_revert_backups_gone', is_wp_error( $some ) ? $some->get_error_code() : $some, 'Over steps the preview is refused the same way.' );
		$this->loaded();
		$plan = self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => $run ) );
		self::assertSame( 'ab_mcp_sync_revert_backups_gone', is_wp_error( $plan ) ? $plan->get_error_code() : $plan, 'With the registration as the plugin loads it the navigation has no writer: the refusal of the backups comes first, the step is not left out.' );
		self::assertSame( $was, $made(), 'No run of the way back and no step of it is made, and the run and its steps are as before the previews.' );
		self::assertFalse( \AB_MCP_Sync_Backup::has( $run ), 'The previews opened no group of run ' . $run . '.' );
	}

	/**
	 * Prüft: (Z8b limit 15, the seam «take a new object out», F6) a run makes
	 * three new objects here: the pages neu-a and neu-b, written by a writer
	 * of this test that takes a new object out (take_out()), and the post
	 * neu-c, written by the class of this plugin, which has no such method.
	 * neu-b changes here after the run. The preview of the way back names
	 * both pages with will «out where unchanged» (take_out() before the
	 * trash), the post «trash where unchanged» (Thomas' word «a», 15.12.2026:
	 * the way back of every run; before, a rest). The way
	 * back, run to its end: neu-a (unchanged) is gone, its row and its meta
	 * in the backup of its step of the way back (read from the store by the
	 * reference of the result), its pair discarded; neu-b stays as a rest
	 * with the reason, checked under the lock (no longer hashes to the target
	 * of its step), the writer never asked for it, its pair residual; the
	 * post goes into the trash of this site, its pair discarded (before, a
	 * rest with the sentence of decision 23).
	 * Sonst: every new object stays as a rest though its writer can take it
	 * out, or nothing of it is kept; one changed since its step, or one whose
	 * writer has no such method, is taken out.
	 */
	public function testAWayBackTakesOutANewObjectItsWriterTakesOutWhereItIsUnchangedAndLeavesEveryOtherAsARest(): void {
		$table                 = AB_MCP_Sync_Writers::all();
		$table['post']['page'] = SyncWayBackWithoutWriterTestTakeOutWriter::class;
		( new ReflectionProperty( AB_MCP_Sync_Writers::class, 'writers' ) )->setValue( null, $table );
		SyncWayBackWithoutWriterTestTakeOutWriter::$asked = array();
		self::pair();
		self::paired( self::staged() );
		$page = static fn( string $name ): array => self::post( 'page', $name, self::para( 'Neu' ) ) + array( 'meta_input' => array( 'farbe' => 'blau' ) );
		self::b(
			array(
				array( 'op' => 'insert_post', 'args' => $page( 'neu-a' ) ),
				array( 'op' => 'insert_post', 'args' => $page( 'neu-b' ) ),
				array( 'op' => 'insert_post', 'args' => self::post( 'post', 'neu-c', self::para( 'Neu' ) ) ),
				array( 'op' => 'insert_post', 'args' => $page( 'neu-d' ) ),
			)
		);
		$report = self::report( self::staged() );
		$push   = self::forward( self::args( $report, array( self::entry( $report, 'post', 'page', 'neu-a' ), self::entry( $report, 'post', 'page', 'neu-b' ), self::entry( $report, 'post', 'post', 'neu-c' ), self::entry( $report, 'post', 'page', 'neu-d' ) ) ) );
		self::assertSame( 'closed_done', AB_MCP_Sync_Run::get( $push )['state'], 'The run made the four objects.' );
		$id = array();
		foreach ( array( 'neu-a', 'neu-b', 'neu-c', 'neu-d' ) as $name ) {
			$id[ $name ] = (int) AB_MCP_IT_Sites::rows( 'a', 'posts', array( 'post_name' => $name ) )[0]['ID'];
		}
		self::assertSame( array( 'blau' ), get_post_meta( $id['neu-a'], 'farbe' ), 'The run wrote the meta of the page.' );
		AB_MCP_IT_Sync_Steps::run( 'a', array( array( 'op' => 'raw_post', 'post' => $id['neu-b'], 'set' => array( 'post_content' => self::para( 'Fremd' ) ) ) ) );
		// neu-d gets meta the comparison does not see (a name of a credential), its hash unchanged.
		add_post_meta( $id['neu-d'], 'api_key', 'geheim-123' );
		wp_cache_flush();
		$plan = self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => $push ) );
		self::assertIsArray( $plan, is_wp_error( $plan ) ? $plan->get_error_message() : '' );
		$will = array_column( $plan['preview']['steps'], 'will', 'live_ref' );
		self::assertSame( array( 'out where unchanged', 'out where unchanged', 'trash where unchanged' ), array( $will[ (string) $id['neu-a'] ] ?? null, $will[ (string) $id['neu-b'] ] ?? null, $will[ (string) $id['neu-c'] ] ?? null ), 'The preview names the pages as taken out where unchanged, the post into the trash (Thomas\' word «a»): ' . json_encode( $will ) );
		// Without a token that passed for this very plan, nothing begins (Codex on F6/F7, 4).
		$unconfirmed = \AB_MCP_Sync_Revert::call( array( 'action' => 'plan', 'run_id' => $push ) );
		self::assertInstanceOf( \WP_Error::class, $unconfirmed, 'A plan that takes a new object out begins only with the token checked for it.' );
		self::assertSame( 'ab_mcp_confirm_mismatch', $unconfirmed->get_error_code() );
		$back   = self::back( $push );
		$result = array();
		foreach ( self::steps_of( $back, 'revert' ) as $step ) {
			$result[ (int) ( $step['result']['live_ref'] ?? 0 ) ] = $step['result'];
		}
		$source = (string) AB_MCP_Sync_Run::get( $push )['source_id'];
		$pair   = static fn( int $live ) => \AB_MCP_Sync_Pairs::find_live( $source, 'post', (string) $live );
		wp_cache_flush();
		// neu-a: taken out, its rows and meta in the backup of the step.
		$zeig = ' ' . json_encode( $result[ $id['neu-a'] ] ?? null );
		self::assertSame( array(), AB_MCP_IT_Sites::rows( 'a', 'posts', array( 'ID' => (string) $id['neu-a'] ) ), 'The unchanged page is gone.' . $zeig );
		self::assertSame( array(), AB_MCP_IT_Sites::rows( 'a', 'postmeta', array( 'post_id' => (string) $id['neu-a'] ) ), 'Its meta is gone.' );
		self::assertSame( array( $id['neu-a'] ), SyncWayBackWithoutWriterTestTakeOutWriter::$asked, 'The writer was asked for the unchanged page only.' );
		self::assertArrayNotHasKey( 'rest', $result[ $id['neu-a'] ], 'No rest.' . $zeig );
		self::assertCount( 1, $result[ $id['neu-a'] ]['backup'] ?? array(), 'One file of the backup of the step, as the writer kept once.' . $zeig );
		$kept = \AB_MCP_Sync_Backup::get( $back, (array) $result[ $id['neu-a'] ]['backup'][0] );
		self::assertIsArray( $kept, is_wp_error( $kept ) ? $kept->get_error_message() : '' );
		self::assertSame( 'neu-a', $kept['row']['post_name'] ?? null, 'The row of the page is in the backup of the step of the way back.' );
		self::assertContains( 'farbe', array_column( $kept['meta'] ?? array(), 'key' ), 'Its meta is in the backup.' );
		self::assertNull( $pair( $id['neu-a'] ), 'Its pair is discarded, as before the run.' );
		// neu-b: changed since its step, a rest with the reason.
		$zeig = ' ' . json_encode( $result[ $id['neu-b'] ] ?? null );
		self::assertCount( 1, AB_MCP_IT_Sites::rows( 'a', 'posts', array( 'ID' => (string) $id['neu-b'] ) ), 'The page changed since its step stays.' . $zeig );
		self::assertStringContainsString( 'no longer hashes to the target of step', (string) ( $result[ $id['neu-b'] ]['message'] ?? '' ), 'The rest names why.' . $zeig );
		self::assertArrayHasKey( 'rest', $result[ $id['neu-b'] ], 'A rest.' . $zeig );
		self::assertSame( 'residual', $pair( $id['neu-b'] )['state'] ?? null, 'Its pair is residual.' );
		// neu-c: its writer has no take_out(); into the trash (Thomas' word «a», 15.12.2026; before, a rest).
		$zeig = ' ' . json_encode( $result[ $id['neu-c'] ] ?? null );
		self::assertSame( 'trash', AB_MCP_IT_Sites::rows( 'a', 'posts', array( 'ID' => (string) $id['neu-c'] ) )[0]['post_status'] ?? null, 'The post is in the trash.' . $zeig );
		self::assertStringContainsString( 'is laid into the trash of this site by the way back', (string) ( $result[ $id['neu-c'] ]['message'] ?? '' ), 'The trash, not a rest.' . $zeig );
		self::assertNull( $pair( $id['neu-c'] ), 'Its pair is discarded.' );
		// neu-d: meta the comparison does not see, a rest with the reason, its writer not asked (Codex on F6/F7, 5).
		$zeig = ' ' . json_encode( $result[ $id['neu-d'] ] ?? null );
		self::assertCount( 1, AB_MCP_IT_Sites::rows( 'a', 'posts', array( 'ID' => (string) $id['neu-d'] ) ), 'The page with meta the comparison does not see stays.' . $zeig );
		self::assertSame( array( 'geheim-123' ), get_post_meta( $id['neu-d'], 'api_key' ), 'Its meta stays.' );
		self::assertStringContainsString( 'meta the comparison does not see', (string) ( $result[ $id['neu-d'] ]['message'] ?? '' ), 'The rest names why.' . $zeig );
		self::assertArrayHasKey( 'rest', $result[ $id['neu-d'] ], 'A rest.' . $zeig );
	}

	/**
	 * Z8b limit 10 (Option A, F7): a font family removed on staging and
	 * unchanged here, whose writer takes it out and lays it in again (a
	 * writer of this test with take_out() and take_in()). With all=true,
	 * beside a page changed on staging, the run writes the page and leaves
	 * the font family as it is, named in not_written. Chosen by its number
	 * in select, without a package, the preview names its step remove with
	 * takes_out; the run takes it out (its row and meta into the backup of
	 * the step, read back), and its answer says that the font file goes
	 * with the next run of the code. The way back, whose preview names it
	 * with will «back in where gone», lays it in again under its id, its
	 * row and meta as before the run.
	 * Prüft: a font removed on staging is taken out only by its number,
	 * into the backup, and its way back lays it in again.
	 * Sonst: all=true takes it out or leaves it out unnamed; chosen by its
	 * number it stays, needs a package, goes without a backup, or does not
	 * come back on the way back.
	 */
	public function testAFontRemovedOnStagingIsTakenOutOnlyByItsNumberAndItsWayBackLaysItInAgain(): void {
		$table                           = AB_MCP_Sync_Writers::all();
		$table['post']['wp_font_family'] = SyncWayBackWithoutWriterTestFontWriter::class;
		( new ReflectionProperty( AB_MCP_Sync_Writers::class, 'writers' ) )->setValue( null, $table );
		self::pair();
		$made = self::both(
			array(
				array( 'op' => 'insert_post', 'args' => self::post( 'wp_font_family', 'inter', '{"fontFamily":"Inter, sans-serif","name":"Inter","slug":"inter"}' ) + array( 'meta_input' => array( 'farbe' => 'blau' ) ), 'as' => 'font' ),
				array( 'op' => 'insert_post', 'args' => self::post( 'page', 'seite', self::para( 'Alt' ) ), 'as' => 'page' ),
			)
		);
		$a = array_map( 'intval', $made['a'] );
		$b = array_map( 'intval', $made['b'] );
		self::paired( self::staged() );
		self::b(
			array(
				array( 'op' => 'update_post', 'args' => array( 'ID' => $b['page'], 'post_content' => self::para( 'Neu' ) ) ),
				array( 'op' => 'delete_post', 'post' => $b['font'] ),
			)
		);
		$report = self::report( self::staged() );
		$entry  = array();
		foreach ( $report['all'] as $one ) {
			$entry = 'wp_font_family' === $one['subtype'] ? $one : $entry;
		}
		self::assertSame( array( 'deleted_on_staging', 'remove' ), array( $entry['result'] ?? null, $entry['action'] ?? null ), 'The report offers the font family for removal: ' . json_encode( $entry ) );
		// Its row and meta, without the edit lock the lock of every step sets.
		$rows = static fn(): array => array( AB_MCP_IT_Sites::rows( 'a', 'posts', array( 'ID' => (string) $a['font'] ) ), array_values( array_filter( AB_MCP_IT_Sites::rows( 'a', 'postmeta', array( 'post_id' => (string) $a['font'] ) ), static fn( array $m ): bool => '_edit_lock' !== $m['meta_key'] ) ) );
		$before = $rows();
		self::assertCount( 1, $before[0], 'The font family is here.' );
		// Its number beside all=true is no choice of its own (Codex on F6/F7, 1): locked.
		$both           = array( 'all' => true ) + self::args( $report, array( self::entry( $report, 'post', 'page', 'seite' ) ) );
		$both['select'] = array( (int) $entry['n'] );
		$preview        = self::gated( 'wp_site_push', $both );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		self::assertNotContains( 'remove', array_column( array_values( array_filter( array_column( $preview['preview']['steps'], 'object' ) ) ), 'op' ), 'Beside all=true no step remove.' );
		self::assertContains( (int) $entry['n'], array_column( $preview['preview']['locked'], 'n' ), 'It is named as locked: ' . json_encode( $preview['preview']['locked'] ) );
		// all=true: the page goes over, the font family stays and is named.
		$all = array( 'all' => true ) + self::args( $report, array( self::entry( $report, 'post', 'page', 'seite' ) ) );
		unset( $all['select'] );
		$preview = self::gated( 'wp_site_push', $all );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		self::assertContains( (int) $entry['n'], array_column( $preview['preview']['not_written'], 'n' ), 'all=true leaves the font family out and names it: ' . json_encode( $preview['preview']['not_written'] ) );
		self::assertSame( array( 'update' ), array_column( array_values( array_filter( array_column( $preview['preview']['steps'], 'object' ) ) ), 'op' ), 'all=true writes the page alone.' );
		self::assertSame( 'closed_done', AB_MCP_Sync_Run::get( self::forward( $all ) )['state'], 'The run of all=true closes done.' );
		wp_cache_flush();
		self::assertSame( $before, $rows(), 'The font family stays with all=true.' );
		// By its number, without a package: taken out into the backup.
		$args = array(
			'action'    => 'plan',
			'report_id' => $report['report_id'],
			'select'    => array( (int) $entry['n'] ),
		);
		// Not where the object is not as the base of its pair (Codex on F6/F7, 3).
		global $wpdb;
		$pairs = \AB_MCP_Sync_Schema::table( 'pairs' );
		$base  = (string) $wpdb->get_var( $wpdb->prepare( "SELECT base_live FROM `{$pairs}` WHERE id = %d", (int) $entry['pair']['id'] ) );
		$wpdb->update( $pairs, array( 'base_live' => str_repeat( 'f', 64 ) ), array( 'id' => (int) $entry['pair']['id'] ) );
		$refused = self::gated( 'wp_site_push', $args );
		$wpdb->update( $pairs, array( 'base_live' => $base ), array( 'id' => (int) $entry['pair']['id'] ) );
		self::assertInstanceOf( \WP_Error::class, $refused, 'Not as the base of its pair: refused.' );
		self::assertStringContainsString( 'is not as the base of its pair', $refused->get_error_message() );
		// Not where its writer would take a post with it that was not chosen (Codex on F6/F7, 2).
		SyncWayBackWithoutWriterTestFontWriter::$beside = (int) $a['page'];
		$beside = self::forward( $args );
		SyncWayBackWithoutWriterTestFontWriter::$beside = null;
		wp_cache_flush();
		$step = self::steps_of( $beside, 'write' )[0];
		self::assertSame( 'failed', $step['state'], json_encode( $step ) );
		self::assertStringContainsString( 'were not chosen one by one', (string) ( $step['result']['message'] ?? '' ) );
		self::assertSame( $before, $rows(), 'The font family stays.' );
		$preview = self::gated( 'wp_site_push', $args );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		$object = array_values( array_filter( array_column( $preview['preview']['steps'], 'object' ) ) );
		self::assertSame( array( 'remove' ), array_column( $object, 'op' ), 'The preview names the step remove: ' . json_encode( $object ) );
		self::assertNotEmpty( $object[0]['takes_out'] ?? null, 'The preview says what the step takes out.' );
		$push  = self::forward( $args );
		$steps = self::steps_of( $push, 'write' );
		self::assertSame( 'closed_done', AB_MCP_Sync_Run::get( $push )['state'], 'The run closes done: ' . json_encode( $steps ) );
		wp_cache_flush();
		self::assertSame( array( array(), array() ), array( AB_MCP_IT_Sites::rows( 'a', 'posts', array( 'ID' => (string) $a['font'] ) ), AB_MCP_IT_Sites::rows( 'a', 'postmeta', array( 'post_id' => (string) $a['font'] ) ) ), 'The font family is taken out, its meta with it.' );
		$result = $steps[0]['result'];
		self::assertStringContainsString( 'later run of the code once no font face', (string) ( $result['message'] ?? '' ), 'The answer names the font file and when it goes.' );
		self::assertCount( 1, $result['backup'] ?? array(), 'One file of the backup, as the writer kept once: ' . json_encode( $result ) );
		self::assertSame( $result['backup'], SyncWayBackWithoutWriterTestFontWriter::$noted, 'Its reference was in the journal of the step before the removal (Codex on F6/F7, 6).' );
		$kept = \AB_MCP_Sync_Backup::get( $push, (array) $result['backup'][0] );
		self::assertIsArray( $kept, is_wp_error( $kept ) ? $kept->get_error_message() : '' );
		self::assertSame( array( 'inter', array( 'farbe' ) ), array( $kept['row']['post_name'] ?? null, array_values( array_intersect( array( 'farbe' ), array_column( $kept['meta'] ?? array(), 'meta_key' ) ) ) ), 'Its row and meta are in the backup of the step.' );
		// A way back without a writer that lays it in lays nothing in and
		// leaves its step open for a later one (Codex on F6/F7, 7).
		$table['post']['wp_font_family'] = SyncWayBackWithoutWriterTestTakeOutWriter::class;
		( new ReflectionProperty( AB_MCP_Sync_Writers::class, 'writers' ) )->setValue( null, $table );
		$none = self::back( $push );
		$table['post']['wp_font_family'] = SyncWayBackWithoutWriterTestFontWriter::class;
		( new ReflectionProperty( AB_MCP_Sync_Writers::class, 'writers' ) )->setValue( null, $table );
		self::assertSame( 'failed', self::steps_of( $none, 'revert' )[0]['state'] ?? null, json_encode( self::steps_of( $none, 'revert' ) ) );
		self::assertSame( array( array(), array() ), array( AB_MCP_IT_Sites::rows( 'a', 'posts', array( 'ID' => (string) $a['font'] ) ), AB_MCP_IT_Sites::rows( 'a', 'postmeta', array( 'post_id' => (string) $a['font'] ) ) ), 'Nothing laid in, not even an edit lock (Codex on F6/F7, 9).' );
		// The way back lays it in again.
		$plan = self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => $push ) );
		self::assertIsArray( $plan, is_wp_error( $plan ) ? $plan->get_error_message() : '' );
		self::assertSame( array( 'back in where gone' ), array_column( $plan['preview']['steps'], 'will' ), 'The preview of the way back names it.' );
		$back = self::back( $push );
		wp_cache_flush();
		self::assertSame( 'done', self::steps_of( $back, 'revert' )[0]['state'] ?? null, json_encode( self::steps_of( $back, 'revert' ) ) );
		self::assertSame( $before, $rows(), 'The way back lays the font family in again, its row and meta as before the run.' );
		self::assertSame( array(), AB_MCP_IT_Sites::rows( 'a', 'postmeta', array( 'post_id' => (string) $a['font'], 'meta_key' => '_edit_lock' ) ), 'Its lock wrote no edit lock (Codex on F6/F7, 9).' );
	}

	/**
	 * Prüft: Prüfstelle 2 Pro, 1. The way back of a font taken out by its
	 * number lays it in again; where its writer names files of it that are
	 * not at their place (missing_files(): a run of the code took them into
	 * its backup after this run), the step names them in files_missing and
	 * its answer the way back of that run, not «as it was before the run».
	 * Sonst: the answer says as before the run while the font loads into
	 * nothing on the site, and no sentence names where its file is.
	 */
	public function testTheWayBackOfAFontWhoseFilesAreNotThereNamesThemAndTheWayBackOfTheRunOfTheCode(): void {
		$table                           = AB_MCP_Sync_Writers::all();
		$table['post']['wp_font_family'] = SyncWayBackWithoutWriterTestFontWriter::class;
		( new ReflectionProperty( AB_MCP_Sync_Writers::class, 'writers' ) )->setValue( null, $table );
		self::pair();
		$made = self::both( array( array( 'op' => 'insert_post', 'args' => self::post( 'wp_font_family', 'inter', '{"fontFamily":"Inter, sans-serif","name":"Inter","slug":"inter"}' ), 'as' => 'font' ) ) );
		self::paired( self::staged() );
		self::b( array( array( 'op' => 'delete_post', 'post' => (int) $made['b']['font'] ) ) );
		$report = self::report( self::staged() );
		$entry  = array_values( array_filter( $report['all'], static fn( array $one ): bool => 'wp_font_family' === $one['subtype'] ) );
		self::assertSame( 'remove', $entry[0]['action'] ?? null, json_encode( $entry ) );
		$push = self::forward(
			array(
				'action'    => 'plan',
				'report_id' => $report['report_id'],
				'select'    => array( (int) $entry[0]['n'] ),
			)
		);
		self::assertSame( 'closed_done', AB_MCP_Sync_Run::get( $push )['state'] );
		SyncWayBackWithoutWriterTestFontWriter::$missing = array( 'fonts/inter-normal-400.woff2' );
		try {
			$back = self::back( $push );
		} finally {
			SyncWayBackWithoutWriterTestFontWriter::$missing = array();
		}
		$step = self::steps_of( $back, 'revert' )[0] ?? array();
		self::assertSame( 'done', $step['state'] ?? null, 'Laid in again: ' . json_encode( $step ) );
		self::assertSame( array( 'fonts/inter-normal-400.woff2' ), $step['result']['files_missing'] ?? null, 'The files not at their place are named.' );
		$says = (string) ( $step['result']['message'] ?? '' );
		self::assertStringContainsString( 'its way back lays them back: wp_site_revert action=plan with the run_id of that run', $says, 'With the way back of the run of the code.' );
		self::assertStringNotContainsString( 'as it was before the run', $says );
	}

	/**
	 * Prüft: L1-3. The writer lays nothing in, as the place of the font is
	 * another's here now: the step says why and what it kept, and stays open,
	 * so that the next way back lays the font in once its place is free.
	 * Sonst: the step counts as taken back, and the font never comes back.
	 */
	public function testAWayBackWhoseWriterLaysNothingInStaysOpenUntilItCan(): void {
		$table                           = AB_MCP_Sync_Writers::all();
		$table['post']['wp_font_family'] = SyncWayBackWithoutWriterTestFontWriter::class;
		( new ReflectionProperty( AB_MCP_Sync_Writers::class, 'writers' ) )->setValue( null, $table );
		self::pair();
		$made = self::both( array( array( 'op' => 'insert_post', 'args' => self::post( 'wp_font_family', 'inter', '{"fontFamily":"Inter, sans-serif","name":"Inter","slug":"inter"}' ), 'as' => 'font' ) ) );
		self::paired( self::staged() );
		self::b( array( array( 'op' => 'delete_post', 'post' => (int) $made['b']['font'] ) ) );
		$report = self::report( self::staged() );
		$entry  = array_values( array_filter( $report['all'], static fn( array $one ): bool => 'wp_font_family' === $one['subtype'] ) );
		$push   = self::forward( array( 'action' => 'plan', 'report_id' => $report['report_id'], 'select' => array( (int) $entry[0]['n'] ) ) );
		self::assertNull( get_post( (int) $made['a']['font'] ), 'The case.' );
		SyncWayBackWithoutWriterTestFontWriter::$refuses = 'Its address is taken here now.';
		try {
			$step = self::steps_of( self::back( $push ), 'revert' )[0];
		} finally {
			SyncWayBackWithoutWriterTestFontWriter::$refuses = null;
		}
		self::assertSame( array( 'failed', true ), array( $step['state'], $step['result']['again'] ?? null ) );
		self::assertStringContainsString( 'Its address is taken here now.', $step['result']['message'] );
		self::assertSame( 'done', self::steps_of( self::back( $push ), 'revert' )[0]['state'] );
		self::assertInstanceOf( \WP_Post::class, get_post( (int) $made['a']['font'] ) );
	}

	/**
	 * Z8b limit 10 (Codex at the end of the Free bundle, MITTEL): a font
	 * family and its face removed on staging, both chosen by their numbers;
	 * the lock of the family names its face (as in Pro).
	 * Prüft: the plan puts the step of the face first and the step of the
	 * family after it, depending on it; each step takes out its own object
	 * only (takes names it alone), and both are gone after the run.
	 * Sonst: the step of the family takes the face with it, and the step of
	 * the face finds its object gone afterwards (rot: the family first, its
	 * takes with the face).
	 */
	public function testAFontFamilyIsTakenOutAfterItsFacesEachInAStepOfItsOwn(): void {
		$table                           = AB_MCP_Sync_Writers::all();
		$table['post']['wp_font_family'] = SyncWayBackWithoutWriterTestFontWriter::class;
		$table['post']['wp_font_face']   = SyncWayBackWithoutWriterTestFontWriter::class;
		( new ReflectionProperty( AB_MCP_Sync_Writers::class, 'writers' ) )->setValue( null, $table );
		self::pair();
		$made = self::both(
			array(
				array( 'op' => 'insert_post', 'args' => self::post( 'wp_font_family', 'inter', '{"fontFamily":"Inter, sans-serif","name":"Inter","slug":"inter"}' ), 'as' => 'font' ),
				array( 'op' => 'insert_post', 'args' => array( 'post_parent' => '$font' ) + self::post( 'wp_font_face', 'inter-400', '{"fontFamily":"Inter","fontWeight":"400"}' ), 'as' => 'face' ),
			)
		);
		$a = array_map( 'intval', $made['a'] );
		$b = array_map( 'intval', $made['b'] );
		self::paired( self::staged() );
		self::b(
			array(
				array( 'op' => 'delete_post', 'post' => $b['face'] ),
				array( 'op' => 'delete_post', 'post' => $b['font'] ),
			)
		);
		$report = self::report( self::staged() );
		$n      = array();
		foreach ( $report['all'] as $one ) {
			if ( in_array( $one['subtype'], array( 'wp_font_family', 'wp_font_face' ), true ) && 'remove' === $one['action'] ) {
				$n[ $one['subtype'] ] = (int) $one['n'];
			}
		}
		self::assertCount( 2, $n, 'The report offers the family and its face for removal: ' . json_encode( $report['all'] ) );
		SyncWayBackWithoutWriterTestFontWriter::$takes = array();
		$push  = self::forward(
			array(
				'action'    => 'plan',
				'report_id' => $report['report_id'],
				'select'    => array_values( $n ),
			)
		);
		$seq   = array_column( AB_MCP_Sync_Run::get( $push )['plan']['objects'], 'seq', 'subtype' );
		$steps = array_column( self::steps_of( $push, 'write' ), null, 'seq' );
		self::assertGreaterThan( $seq['wp_font_face'], $seq['wp_font_family'], 'The step of the family comes after the step of its face.' );
		self::assertContains( $seq['wp_font_face'], $steps[ $seq['wp_font_family'] ]['depends'], 'The step of the family depends on the step of its face: ' . json_encode( $steps ) );
		self::assertSame( array( $a['face'] => array( (string) $a['face'] ), $a['font'] => array( (string) $a['font'] ) ), SyncWayBackWithoutWriterTestFontWriter::$takes, 'Each step takes out its own object only, the face first.' );
		self::assertSame( array( 'done', 'done' ), array( $steps[ $seq['wp_font_face'] ]['state'], $steps[ $seq['wp_font_family'] ]['state'] ), json_encode( $steps ) );
		wp_cache_flush();
		self::assertSame( array( array(), array() ), array( AB_MCP_IT_Sites::rows( 'a', 'posts', array( 'ID' => (string) $a['font'] ) ), AB_MCP_IT_Sites::rows( 'a', 'posts', array( 'ID' => (string) $a['face'] ) ) ), 'Both are taken out.' );
	}

	/* ----------------------------------------- the types on the way back */

	/** The steps of a run of one operation. */
	private static function steps_of( int $run, string $op ): array {
		$steps = AB_MCP_Sync_Run::steps( $run );
		self::assertIsArray( $steps, is_wp_error( $steps ) ? $steps->get_error_message() : '' );
		return array_values( array_filter( $steps, static fn( array $step ): bool => $op === $step['op'] ) );
	}

	/** A run of these plan arguments, confirmed and led with next until each write step is done and phase 7 still planned: its id. */
	private static function written( array $args ): int {
		$preview = self::gated( 'wp_site_push', $args );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		$begun = self::gated( 'wp_site_push', $args + array( 'confirm_token' => $preview['confirm_token'] ) );
		self::assertIsArray( $begun, is_wp_error( $begun ) ? $begun->get_error_message() : '' );
		$run  = (int) $begun['run_id'];
		$open = static fn(): array => array_filter( self::steps_of( $run, 'write' ), static fn( array $step ): bool => in_array( $step['state'], array( 'planned', 'begun' ), true ) );
		for ( $i = 0; $i < 24 && array() !== $open(); $i++ ) {
			$answer = self::gated( 'wp_site_push', array( 'action' => 'next', 'run_id' => $run ) );
			self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_code() . ': ' . $answer->get_error_message() : '' );
		}
		self::assertSame( array( 'done' ), array_values( array_unique( array_column( self::steps_of( $run, 'write' ), 'state' ) ) ), 'Each write step is done.' );
		self::assertSame( 'planned', self::steps_of( $run, 'post' )[0]['state'], 'Phase 7 has not run.' );
		return $run;
	}

	/** A run led with next to its close: its state. */
	private static function closed( int $run ): string {
		for ( $i = 0; $i < 24 && ! in_array( AB_MCP_Sync_Run::get( $run )['state'], AB_MCP_Sync_Schema::CLOSED, true ); $i++ ) {
			$answer = self::gated( 'wp_site_push', array( 'action' => 'next', 'run_id' => $run ) );
			self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_code() . ': ' . $answer->get_error_message() : '' );
		}
		self::assertContains( AB_MCP_Sync_Run::get( $run )['state'], AB_MCP_Sync_Schema::CLOSED, 'The run closes.' );
		return (string) AB_MCP_Sync_Run::get( $run )['state'];
	}

	/** The way back of a run, planned, confirmed and led with next to its end: the id of the run of the way back. */
	private static function back( int $run ): int {
		$answer = self::revert( $run );
		for ( $i = 0; $i < 24 && ! in_array( $answer['state'], AB_MCP_Sync_Schema::CLOSED, true ); $i++ ) {
			$answer = self::gated( 'wp_site_revert', array( 'action' => 'next', 'run_id' => (int) $answer['run_id'] ) );
			self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_code() . ': ' . $answer->get_error_message() : '' );
		}
		self::assertContains( $answer['state'], AB_MCP_Sync_Schema::CLOSED, 'The way back runs to its end.' );
		return (int) $answer['run_id'];
	}

	/** Every note in the results of the steps of a run. */
	private static function notes( int $run ): array {
		$steps = AB_MCP_Sync_Run::steps( $run );
		self::assertIsArray( $steps, is_wp_error( $steps ) ? $steps->get_error_message() : '' );
		$notes = array();
		array_walk_recursive(
			$steps,
			static function ( $value, $key ) use ( &$notes ): void {
				if ( 'note' === $key && is_string( $value ) ) {
					$notes[] = $value;
				}
			}
		);
		return $notes;
	}

	/** The note of the way back for a part the class of this plugin does not put back, a navigation being of a type it does not write. */
	private static function not_put_back( string $part ): string {
		return 'Not put back: The engine of the kind post writes the types post, page; the type wp_navigation waits for its field schema. So the part ' . $part . ' is left as it is; its value before stands beside it (value_before). Set it by hand in wp-admin with an account that may.';
	}

	/** A navigation with the links of these labels. */
	private static function navigation( string ...$labels ): string {
		$out = '';
		foreach ( $labels as $label ) {
			$out .= '<!-- wp:navigation-link {"label":"' . $label . '","url":"https://example.test/","kind":"custom","isTopLevelLink":true} /-->';
		}
		return $out;
	}

	/** The rows of a post of A: its row, its meta rows but _edit_lock (the guard of a step marks the post it takes over with it). */
	private static function post_rows_a( int $id ): array {
		return array( AB_MCP_IT_Sites::rows( 'a', 'posts', array( 'ID' => (string) $id ) ), array_values( array_filter( AB_MCP_IT_Sites::rows( 'a', 'postmeta', array( 'post_id' => (string) $id ) ), static fn( array $row ): bool => '_edit_lock' !== $row['meta_key'] ) ) );
	}

	/**
	 * Prüft: (T7-3 on the way back and in phase 7, Zweig 7, Z2; Codex R3,
	 * R3-1, case a) a navigation, its links and a key of its own changed on
	 * B, and an attachment, its title and alternative text changed on B, go
	 * over in a run with a writer of this test for the navigation; before
	 * phase 7 the class of this plugin is registered for the navigation (and
	 * the writer of the attachment as the engine registers it). Phase 7: the
	 * class of this plugin empties the page cache of the whole site after
	 * the navigation, of the post after the attachment. The way back, run to
	 * its end: each part of the navigation is left, by restore_right() with
	 * the sentence of the types (Not put back: …), and its rows are as the
	 * run wrote them; the attachment goes back (title and alternative text
	 * as before the run), the page cache of the whole site goes for the
	 * navigation, that of the post for the attachment (the type attachment
	 * passes the check: its writer puts it back through this class).
	 * Sonst: the class of this plugin, registered for a type of Pro, would
	 * put a navigation back by the rules of a post, or the way back of every
	 * attachment would be left.
	 */
	public function testTheClassOfThisPluginRegisteredForANavigationPutsNothingOfItBackAndTheAttachmentGoesBack(): void {
		self::pair();
		$made = self::both(
			array(
				array( 'op' => 'update_option', 'name' => 'upload_path', 'value' => self::UPLOADS ),
				array( 'op' => 'insert_post', 'args' => self::post( 'wp_navigation', 'hauptmenu', self::navigation( 'Start' ) ), 'as' => 'nav' ),
				array( 'op' => 'upload', 'name' => 'bild.jpg', 'mime' => 'image/jpeg', 'image' => array( 'w' => 8, 'h' => 8, 'rgb' => array( 10, 80, 160 ) ), 'args' => array( 'post_title' => 'Bild' ), 'alt' => 'Alt', 'as' => 'img' ),
			)
		);
		$a = array_map( 'intval', $made['a'] );
		$b = array_map( 'intval', $made['b'] );
		self::paired( self::staged() );
		self::b(
			array(
				array( 'op' => 'update_post', 'args' => array( 'ID' => $b['nav'], 'post_content' => self::navigation( 'Start', 'Kontakt' ) ) ),
				array( 'op' => 'add_meta', 'post' => $b['nav'], 'key' => 'ab_note', 'value' => 'Neu' ),
				array( 'op' => 'update_post', 'args' => array( 'ID' => $b['img'], 'post_title' => 'Bild neu' ) ),
				array( 'op' => 'update_meta', 'post' => $b['img'], 'key' => '_wp_attachment_image_alt', 'value' => 'Neu' ),
			)
		);
		// The navigation by a writer of this test (its writer is in Pro).
		self::assertTrue( AB_MCP_Sync_Writers::register( 'post', array( 'wp_navigation' ), SyncWayBackWithoutWriterTestNavigationWriter::class ) );
		$report = self::report( self::staged() );
		$img    = self::post_rows_a( $a['img'] );
		$run    = self::written( self::args( $report, array( self::entry( $report, 'post', 'wp_navigation', 'hauptmenu' ), self::entry( $report, 'attachment', 'attachment', '2026/10/bild.jpg' ) ) ) );
		self::assertSame( 'Bild neu', AB_MCP_IT_Sites::rows( 'a', 'posts', array( 'ID' => (string) $a['img'] ) )[0]['post_title'], 'The run wrote the attachment.' );
		AB_MCP_Sync_Writers::reset();
		self::assertTrue( AB_MCP_Sync_Writers::register( 'post', array( 'post', 'page', 'wp_navigation' ), AB_MCP_Sync_Engine::WRITERS['post'] ) );
		self::assertTrue( AB_MCP_Sync_Writers::register( 'attachment', AB_MCP_Sync_Writers::WHOLE, AB_MCP_Sync_Engine::WRITERS['attachment'] ) );
		self::assertSame( AB_MCP_Sync_Engine::WRITERS['post'], AB_MCP_Sync_Engine::writer( 'post', 'wp_navigation' ), 'The class of this plugin answers for wp_navigation here.' );
		self::closed( $run );
		$seven = self::steps_of( $run, 'post' )[0]['result']['objects'] ?? array();
		$zeig  = ' ' . json_encode( $seven );
		self::assertContains( 'page_cache_site', $seven[ (string) $a['nav'] ] ?? array(), 'Phase 7 of the navigation by the class of this plugin empties the whole site.' . $zeig );
		self::assertSame( array( false, true ), array( in_array( 'page_cache_site', $seven[ 'attachment:' . $a['img'] ] ?? array(), true ), in_array( 'page_cache', $seven[ 'attachment:' . $a['img'] ] ?? array(), true ) ), 'Phase 7 of the attachment empties the page cache of the post.' . $zeig );
		$wrote  = self::post_rows_a( $a['nav'] );
		$purged = array();
		$spy    = static function ( $all, $scope ) use ( &$purged ) {
			$all['ab_test_purger'] = static function ( ...$args ) use ( &$purged, $scope ): void {
				$purged[] = array( (string) $scope, array_map( 'intval', $args ) );
			};
			return $all;
		};
		add_filter( 'ab_mcp_pro_page_cache_purgers', $spy, 10, 2 );
		try {
			$back = self::back( $run );
		} finally {
			remove_filter( 'ab_mcp_pro_page_cache_purgers', $spy, 10 );
		}
		$notes = self::notes( $back );
		foreach ( array( 'row', 'meta:ab_note' ) as $part ) {
			self::assertContains( self::not_put_back( $part ), $notes, "The part $part of the navigation is left by restore_right() with the sentence of the types: " . json_encode( $notes ) );
		}
		wp_cache_flush();
		self::assertSame( $wrote, self::post_rows_a( $a['nav'] ), 'The rows of the navigation as the run wrote them.' );
		$unchanged = static fn( array $rows ): array => array( array_map( static fn( array $row ): array => array_diff_key( $row, array_flip( array( 'post_modified', 'post_modified_gmt' ) ) ), $rows[0] ), $rows[1] );
		self::assertSame( $unchanged( $img ), $unchanged( self::post_rows_a( $a['img'] ) ), 'The attachment is back as before the run: its title and alternative text.' );
		self::assertContains( array( 'site', array() ), $purged, 'The way back empties the page cache of the whole site after the navigation: ' . json_encode( $purged ) );
		self::assertContains( array( 'post', array( $a['img'] ) ), $purged, 'And that of the post after the attachment: ' . json_encode( $purged ) );
	}

	/**
	 * Prüft: (T7-3 on the way back and in phase 7, Zweig 7, Z2; Codex R3,
	 * R3-1, case b) a navigation, its links changed on B, goes over in a run
	 * with a writer of this test, led until its write step is done. Phase 7
	 * with the journal of that step filled as that of the global style of
	 * A, and the class of this plugin registered for wp_global_styles: it
	 * empties the page cache of the whole site after the global style. Then
	 * the journal names page (the backup and the row are a navigation), and
	 * the registration is the one the plugin loads (post by its subtypes post
	 * and page, attachment): the way back,
	 * run to its end, leaves the row of the navigation by restore_right()
	 * with the sentence of the types, and its rows are as the run wrote them.
	 * Sonst: a journal that names a type the class of this plugin writes
	 * would have it put back a navigation, and the class registered for the
	 * global styles would empty the page cache of their post alone.
	 */
	public function testAJournalThatNamesAPageWhereBackupAndRowAreANavigationPutsNothingBackAndAGlobalStyleEmptiesTheWholeSite(): void {
		self::pair();
		$a  = array_map( 'intval', self::both( array( array( 'op' => 'insert_post', 'args' => self::post( 'wp_navigation', 'hauptmenu', self::navigation( 'Start' ) ), 'as' => 'nav' ) ) )['a'] );
		$gs = (int) AB_MCP_IT_Sync_Steps::run( 'a', array( array( 'op' => 'global_styles_id', 'as' => 'gs' ) ) )['gs'];
		wp_cache_flush();
		self::assertGreaterThan( 0, $gs, 'The global style of A.' );
		self::paired( self::staged() );
		$nav_b = (int) AB_MCP_IT_Sites::rows( 'b', 'posts', array( 'post_name' => 'hauptmenu' ) )[0]['ID'];
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $nav_b, 'post_content' => self::navigation( 'Start', 'Kontakt' ) ) ) ) );
		// The navigation by a writer of this test (its writer is in Pro).
		self::assertTrue( AB_MCP_Sync_Writers::register( 'post', array( 'wp_navigation' ), SyncWayBackWithoutWriterTestNavigationWriter::class ) );
		$report = self::report( self::staged() );
		$run    = self::written( self::args( $report, array( self::entry( $report, 'post', 'wp_navigation', 'hauptmenu' ) ) ) );
		$step   = self::steps_of( $run, 'write' )[0];
		self::assertSame( (string) $a['nav'], (string) $step['result']['live_ref'], 'The step wrote the navigation of A.' );
		// Phase 7: the journal as that of the global style of A, the class of
		// this plugin registered for wp_global_styles.
		$styles                                    = $step['parts'];
		$styles['object']['identity']['post_type'] = 'wp_global_styles';
		$styles['object']['live_ref']              = (string) $gs;
		self::assertTrue( AB_MCP_Sync_Run::update_step( $run, (int) $step['seq'], array( 'parts' => $styles, 'result' => array( 'live_ref' => (string) $gs ) ), 'done' ) );
		self::assertTrue( AB_MCP_Sync_Writers::register( 'post', array( 'wp_global_styles' ), AB_MCP_Sync_Engine::WRITERS['post'] ) );
		self::closed( $run );
		$seven = self::steps_of( $run, 'post' )[0]['result']['objects'] ?? array();
		self::assertContains( 'page_cache_site', $seven[ (string) $gs ] ?? array(), 'Phase 7 of the global style by the class of this plugin empties the whole site: ' . json_encode( $seven ) );
		// The way back: the journal names page, the backup and the row are a
		// navigation; the registration as the plugin loads it.
		$page                                    = $step['parts'];
		$page['object']['identity']['post_type'] = 'page';
		self::assertTrue( AB_MCP_Sync_Run::update_step( $run, (int) $step['seq'], array( 'parts' => $page, 'result' => $step['result'] ), 'done' ) );
		$this->loaded();
		$wrote = self::post_rows_a( $a['nav'] );
		$back  = self::back( $run );
		$notes = self::notes( $back );
		self::assertContains( self::not_put_back( 'row' ), $notes, 'The row of the navigation is left by restore_right() with the sentence of the types: ' . json_encode( $notes ) );
		wp_cache_flush();
		self::assertSame( $wrote, self::post_rows_a( $a['nav'] ), 'The rows of the navigation as the run wrote them.' );
	}

}
