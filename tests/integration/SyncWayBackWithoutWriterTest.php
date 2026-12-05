<?php
/**
 * The way back where the writer of a kind is not registered (I2 and I3 of
 * the seam, step T5): on two WordPress sites as
 * tests/integration/SyncPlanWithoutWriterTest.php (B the staging site, A
 * this process), a way back planned or led on with post alone registered,
 * by its subtypes post and page (as U1 allows it), here only (after the
 * move, a kind this plugin no longer has):
 *
 * - (I2) the journals a run with every writer left of fourteen objects,
 *   each paired and changed on staging: a post, a page and one of each
 *   other kind and type (I1). Taken back (a) as the whole run and (b) over
 *   steps, the step of the post and then that of the page, each alone
 *   (T1-3 holds that a call over steps naming a step without a writer is
 *   refused whole): neither the plan nor the confirmation of a way back is
 *   an internal error, each next answers without a WP_Error, post and page go
 *   back, and nothing of another kind or type is written or put back. The
 *   plans with their previews, the confirmations, the states and texts of
 *   the steps and the ends of the runs are read to go on, not asserted.
 * - (I3) the way back of three categories, interrupted at its first step
 *   and led on with action=plan and its token: no answer from then on is an
 *   internal error, each next answers without a WP_Error, and nothing of a
 *   term is put back, the steps still open as little as the one
 *   interrupted. The plan and the confirmation of the continuation, its
 *   preview, the states and texts of the steps and the end of the run are
 *   read to go on, not asserted.
 *
 * (P3, step T6) A run with post alone registered, by its subtypes, forward
 * and back: a post (its text, and a category set on B), a page (its text)
 * and a new page. No answer is an error, the run closes as done, the
 * category of the post is written on A, phase 7 empties the caches of its
 * taxonomies, and the pair of the new page is based on its hash here; the
 * token of the way back binds the row of the post (a change after the
 * preview refuses the confirmation), and the way back, run to its end,
 * leaves the post and the page as before the run. No stand-in for the test
 * of the move with the real registrations.
 *
 * (T2-3, W3) A run of a page with post registered by subtype, post and
 * page each with a class of its own, led step by step: the stored journal
 * of the step of the page names the subtype of the plan, and writer_of()
 * on it gives the writer of page, read before phase 7 runs; the run closes
 * as done.
 *
 * The steps of a kind or subtype without a writer, on the run of I2:
 * - (T1-1) testAStepOfAKindThisInstallationDoesNotWriteIsLeftOutOfThePlanOfTheWayBack:
 *   the way back plans and takes back the post and the page alone; its
 *   preview and the page of the run name the twelve others as left out.
 * - (T1-2) testStepsLeftOutOfAWayBackArePlannedAndTakenBackOnceTheirWritersAreThere:
 *   once the writers are there again, a second way back plans and takes
 *   back the twelve steps the first left out.
 * - (T1-3) testACallOverStepsThatNamesAStepWithoutAWriterIsRefusedAndNothingIsPlanned:
 *   a call over steps that names a step without a writer is refused whole;
 *   nothing is planned or spent.
 * - (T1-4) testARunWhoseStepsLeftAreAllOfKindsThisInstallationDoesNotWriteIsRefusedWithTheWay:
 *   once the post and the page are back, the plan of the twelve left is
 *   refused with a code of its own, their kinds and the way on.
 * - testAWayBackThatLeavesStepsOutKeepsThemInItsPlanAndSaysSoAsItBegins:
 *   the beginning of such a way back names the steps it leaves out, their
 *   number and kinds, and the plan of its run keeps them (left_out).
 *
 * The end of a way back that left a step out (T4-9, P1 of the steering),
 * on a run with every writer of a changed post and a changed category,
 * then the kind term without a writer (the table as the engine registers
 * it, as in Free without Pro):
 * - (T4-9.1) testAWayBackOfItsOwnThatLeftAStepOutClosesWithFindingsAndNamesTheStepAsOpen:
 *   the way back of the closed run, a run of its own, takes the post back
 *   and closes with findings, not as reverted; the page and the tool name
 *   the step of the category as open.
 * - (T4-9.2) testAWayBackOfTheSameRunThatLeftAStepOutClosesWithFindingsAndNamesTheStepAsOpen:
 *   the same for the way back of the same run, the run still open.
 * - (T4-9.3) testAStepAWayBackLeftOutIsTakenBackByAFurtherWayBackOnceItsWriterIsThere:
 *   after either, once the writer of term is there again, a further way
 *   back takes the category back.
 * - (T4-9.4) testAWayBackOfTheSameRunStillNamesTheStepItLeftOutWhenItsWriterComesBackBeforeItsEnd:
 *   as T4-9.2, the writer of term there again between the beginning and
 *   the end of the way back (the licence renewed): the run still closes
 *   with findings and names the step as open.
 * - (T4-9.5) testAWayBackOfTheSameRunOverStepsNamesNoStepItWasNotAskedForAsLeftOut:
 *   the way back of the same run over the step of the post alone closes
 *   as reverted and names the category, which it was not asked for, as
 *   left out nowhere.
 *
 * As the setup, not as a promise about the plan, one condition in
 * way_back(), which each way back of I2 and the continuation of I3 go
 * through. A way back anew (I2): each step its confirmation names as
 * planned runs under next, at least one, and no more than the steps chosen
 * whose kind and subtype have a writer (the plan leaves a step without one
 * out). The continuation (I3): of the write steps it takes (the journal of
 * the forward run), more run under next than those outside the steps of a
 * subtype without a writer (its kind registered, its subtype not; a step
 * goes back once), so one of those reaches revert_boundary(); where it
 * takes none, at least one step runs. A continuation that left those steps
 * out, or had none, would leave I3 green without it.
 *
 * The registrations made as the engine loads are kept before each case and
 * put back after it (reflection), for the other tests of the process.
 *
 * What holds for such a step (T1-1 to T1-4): a way back anew leaves it
 * out of its plan, neither planned nor counted as taken back, and its
 * preview and the page name it; it is planned once its writer is there
 * again; a call over steps that names it is refused whole; a run whose
 * written steps still to take back are all such answers with a code of
 * its own. R2 (the seam, first step), how a way back led on plans and ends
 * such steps, stays open; a case that reads a plan, preview or end only
 * to go on names it.
 * The end of a way back that left steps out, a run of its own or the way
 * back in the same run, is no longer open (T4-9): it closes with findings,
 * and the page and the tool name the steps left out as open, with the way
 * on (AB_MCP_Sync_Engine::left_out_of(), left_out_note()). The steps left
 * out are those its plan left out as it began, kept in the plan of its run
 * for the same run too (T4-9.4, T4-9.5; H1 of the Codex round on 4.1).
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
use AB_MCP_Transfer;
use AB_MCP_Transfer_View;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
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
	 * Every writer: the table as the engine registered it, and the term
	 * writer and the menu writers as the plugin registers them that
	 * registers the kinds term, menu and menu_item at the action
	 * ab_mcp_sync_writers (this plugin no longer does). The setup writes a
	 * term, a menu and a menu item forward; a case takes writers away
	 * (only_post()) and brings them back here. tearDown() puts the table
	 * back without them.
	 */
	private function every_writer(): void {
		( new ReflectionProperty( AB_MCP_Sync_Writers::class, 'writers' ) )->setValue( null, $this->kept );
		self::assertTrue( AB_MCP_Sync_Writers::register( 'term', AB_MCP_Sync_Writers::WHOLE, 'AB_MCP_Sync_Term_Writer' ) );
		self::assertTrue( AB_MCP_Sync_Writers::register( 'menu', AB_MCP_Sync_Writers::WHOLE, 'AB_MCP_Sync_Menu_Writer' ) );
		self::assertTrue( AB_MCP_Sync_Writers::register( 'menu_item', AB_MCP_Sync_Writers::WHOLE, 'AB_MCP_Sync_Menu_Item_Writer' ) );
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

	/** One step on B that makes an object: its id. */
	private static function on_b( array $step ): int {
		return (int) self::b( array( $step + array( 'as' => 'id' ) ) )['id'];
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

	/** A tool of the staging group through the gate of the plugin, in this process. */
	private static function gated( string $name, array $a ) {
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

	/** Post alone registered, by its subtypes post and page, as U1 allows it (tearDown() puts the table back). */
	private static function only_post(): void {
		AB_MCP_Sync_Writers::reset();
		self::assertTrue( AB_MCP_Sync_Writers::register( 'post', array( 'post', 'page' ), AB_MCP_Sync_Engine::WRITERS['post'] ) );
		self::assertNull( AB_MCP_Sync_Engine::writer( 'post', 'wp_block' ) );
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

	/** The rows of these terms of A in term_taxonomy, by the keys given, and under terms their row in terms (name, slug). */
	private static function terms_a( array $ids ): array {
		return array_map( static fn( int $id ): array => AB_MCP_IT_Sites::rows( 'a', 'term_taxonomy', array( 'term_id' => (string) $id ) ) + array( 'terms' => AB_MCP_IT_Sites::rows( 'a', 'terms', array( 'term_id' => (string) $id ) ) ), $ids );
	}

	/** An answer that is no internal error (ab_mcp_internal), whatever else it is. */
	private static function not_internal( $answer, string $what ): void {
		self::assertNotSame( 'ab_mcp_internal', is_wp_error( $answer ) ? $answer->get_error_code() : null, $what . ( is_wp_error( $answer ) ? ' ' . $answer->get_error_message() : '' ) );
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

	/**
	 * The setup of I2, with every writer: fourteen objects alike on both
	 * sites and paired, then changed on B, each a takeover (update) in one
	 * run led to its close: a post, a page, a category, a menu with a link,
	 * an image, the tagline, a text widget in sidebar-1, the additional CSS,
	 * a reusable block, a navigation, the part header, the template single
	 * and the global styles of the theme (both sites run the same theme;
	 * the three the site editor saves get the date of the others on both).
	 *
	 * @return array{0:int,1:array,2:array,3:array} The run, the ids of A by name, the rows of A before the run and as it wrote them.
	 */
	private static function mixed(): array {
		self::pair();
		self::both( array( array( 'op' => 'update_option', 'name' => 'upload_path', 'value' => self::UPLOADS ) ) );
		$theme                = get_stylesheet();
		$widget               = array(
			2              => array( 'title' => 'Hinweis', 'text' => 'Alt', 'filter' => false, 'visual' => false ),
			'_multiwidget' => 1,
		);
		$areas                = get_option( 'sidebars_widgets' );
		$areas['sidebar-1'][] = 'text-2';
		$link                 = array( 'menu-item-title' => 'Shop', 'menu-item-url' => 'https://example.test/shop/', 'menu-item-type' => 'custom', 'menu-item-status' => 'publish', 'menu-item-position' => 1 );
		$nav                  = static fn( string $label ): string => '<!-- wp:navigation-link {"label":"' . $label . '","url":"https://example.test/","kind":"custom","isTopLevelLink":true} /-->';
		$made                 = self::both(
			array(
				array( 'op' => 'insert_post', 'args' => self::post( 'post', 'notes', self::para( 'Alt' ) ), 'as' => 'post' ),
				array( 'op' => 'insert_post', 'args' => self::post( 'page', 'about', self::para( 'Alt' ) ), 'as' => 'page' ),
				array( 'op' => 'insert_post', 'args' => self::post( 'wp_block', 'hinweis', self::para( 'Alt' ) ), 'as' => 'wp_block' ),
				array( 'op' => 'insert_post', 'args' => self::post( 'wp_navigation', 'hauptmenu', $nav( 'Start' ) ), 'as' => 'wp_navigation' ),
				array( 'op' => 'insert_term', 'name' => 'Topics', 'taxonomy' => 'category', 'as' => 'term' ),
				array( 'op' => 'nav_menu', 'name' => 'Main', 'as' => 'menu' ),
				array( 'op' => 'nav_menu_item', 'menu' => '$menu', 'args' => $link, 'as' => 'menu_item' ),
				array( 'op' => 'upload', 'name' => 'bild.jpg', 'mime' => 'image/jpeg', 'image' => array( 'w' => 8, 'h' => 8, 'rgb' => array( 10, 80, 160 ) ), 'args' => array( 'post_title' => 'Bild' ), 'as' => 'attachment' ),
				array( 'op' => 'update_option', 'name' => 'blogdescription', 'value' => 'Things' ),
				array( 'op' => 'update_option', 'name' => 'widget_text', 'value' => $widget ),
				array( 'op' => 'update_option', 'name' => 'sidebars_widgets', 'value' => $areas ),
				array( 'op' => 'custom_css', 'css' => 'body { color: #111111; }', 'as' => 'custom_css' ),
				array( 'op' => 'rest', 'method' => 'POST', 'route' => '/wp/v2/template-parts/' . $theme . '//header', 'body' => array( 'content' => self::para( 'Kopf' ) ), 'as' => 'wp_template_part' ),
				array( 'op' => 'rest', 'method' => 'POST', 'route' => '/wp/v2/templates/' . $theme . '//single', 'body' => array( 'content' => self::para( 'Einzeln' ) ), 'as' => 'wp_template' ),
				array( 'op' => 'global_styles_id', 'as' => 'wp_global_styles' ),
			)
		);
		$ids = array();
		foreach ( array( 'a', 'b' ) as $site ) {
			foreach ( array( 'post', 'page', 'wp_block', 'wp_navigation', 'term', 'menu', 'menu_item', 'attachment', 'custom_css', 'wp_template_part', 'wp_template', 'wp_global_styles' ) as $name ) {
				$ids[ $site ][ $name ] = (int) ( is_array( $made[ $site ][ $name ] ) ? $made[ $site ][ $name ]['data']['wp_id'] : $made[ $site ][ $name ] );
			}
			$ids[ $site ] += array( 'option' => 'blogdescription', 'widget_area' => 'sidebar-1' );
			$dated         = array();
			foreach ( array( 'wp_template_part', 'wp_template', 'wp_global_styles' ) as $name ) {
				$dated[] = array( 'op' => 'raw_post', 'post' => $ids[ $site ][ $name ], 'set' => array( 'post_date' => self::DATE, 'post_date_gmt' => self::DATE ) );
			}
			AB_MCP_IT_Sync_Steps::run( $site, $dated );
		}
		wp_cache_flush();
		self::paired( self::staged() );
		$b                       = $ids['b'];
		$widget[2]['text']       = 'Neu';
		$link['menu-item-title'] = 'Laden';
		self::b(
			array(
				array( 'op' => 'update_post', 'args' => array( 'ID' => $b['post'], 'post_content' => self::para( 'Neu' ) ) ),
				array( 'op' => 'update_post', 'args' => array( 'ID' => $b['page'], 'post_content' => self::para( 'Neu' ) ) ),
				array( 'op' => 'update_post', 'args' => array( 'ID' => $b['wp_block'], 'post_content' => self::para( 'Neu' ) ) ),
				array( 'op' => 'update_post', 'args' => array( 'ID' => $b['wp_navigation'], 'post_content' => $nav( 'Start' ) . $nav( 'Kontakt' ) ) ),
				array( 'op' => 'update_post', 'args' => array( 'ID' => $b['attachment'], 'post_title' => 'Bild 2026' ) ),
				array( 'op' => 'update_term', 'term' => $b['term'], 'taxonomy' => 'category', 'args' => array( 'description' => 'Fresh topics.' ) ),
				array( 'op' => 'update_term', 'term' => $b['menu'], 'taxonomy' => 'nav_menu', 'args' => array( 'description' => 'Fresh menu.' ) ),
				array( 'op' => 'nav_menu_item', 'menu' => $b['menu'], 'item' => $b['menu_item'], 'args' => $link ),
				array( 'op' => 'update_option', 'name' => 'blogdescription', 'value' => 'Other things' ),
				array( 'op' => 'update_option', 'name' => 'widget_text', 'value' => $widget ),
				array( 'op' => 'custom_css', 'css' => 'body { color: #222222; }' ),
				array( 'op' => 'rest', 'method' => 'POST', 'route' => '/wp/v2/template-parts/' . $theme . '//header', 'body' => array( 'content' => self::para( 'Kopf neu' ) ) ),
				array( 'op' => 'rest', 'method' => 'POST', 'route' => '/wp/v2/templates/' . $theme . '//single', 'body' => array( 'content' => self::para( 'Einzeln neu' ) ) ),
				array( 'op' => 'rest', 'method' => 'POST', 'route' => '/wp/v2/global-styles/' . $b['wp_global_styles'], 'body' => array( 'styles' => array( 'color' => array( 'background' => '#112233' ) ) ) ),
			)
		);
		$report  = self::report( self::staged() );
		$entries = array_values( array_filter( $report['all'], static fn( array $e ): bool => 'take_over' === $e['action'] ) );
		self::assertCount( 14, $entries, 'The fourteen objects, each a takeover (the setup, with every writer).' );
		$before  = self::rows_a( $ids['a'] );
		$push    = self::forward( self::args( $report, $entries ) );
		$written = self::rows_a( $ids['a'] );
		foreach ( $before as $name => $rows ) {
			self::assertNotSame( $rows, $written[ $name ], "The forward run wrote the $name, so a way back would show." );
		}
		return array( $push, $ids['a'], $before, $written );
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
	 * The way back of the run, of these steps or of every one, or the
	 * continuation of its way back $continued (0: a way back anew), planned
	 * and confirmed: neither answer an internal error (their content read to
	 * go on, not asserted, R2), then next as often as the confirmation names
	 * steps planned, each answer an array. As the setup, not the plan: a way
	 * back anew runs each step planned, at least one, and no more than the
	 * steps chosen with a writer (a step without one is left out of the
	 * plan); of the write steps the continuation takes back (the journal of
	 * the forward run), more run than those outside the steps of a subtype
	 * without a writer (its kind registered, its subtype not), so one of
	 * those reached revert_boundary() (a step goes back once); with none
	 * such, at least one.
	 */
	private static function way_back( int $push, ?array $steps, int $continued = 0 ): void {
		$taken   = array();
		$without = array();
		$with    = 0;
		foreach ( AB_MCP_Sync_Run::steps( $push ) as $step ) {
			if ( 'write' === $step['op'] && ( null === $steps || in_array( (int) $step['seq'], $steps, true ) ) ) {
				$taken[] = (int) $step['seq'];
				$with   += (int) ( null !== AB_MCP_Sync_Engine::writer_of( $step['parts'] ) );
				if ( isset( AB_MCP_Sync_Writers::all()[ $step['parts']['object']['kind'] ] ) && null === AB_MCP_Sync_Engine::writer_of( $step['parts'] ) ) {
					$without[] = (int) $step['seq'];
				}
			}
		}
		$name = 0 === $continued ? 'way back' : 'continuation';
		$args = array(
			'action' => 'plan',
			'run_id' => 0 === $continued ? $push : $continued,
		) + ( null === $steps ? array() : array( 'steps' => $steps ) );
		$plan = self::gated( 'wp_site_revert', $args );
		self::not_internal( $plan, "The plan of the $name." );
		$led = self::gated( 'wp_site_revert', $args + array( 'confirm_token' => $plan['confirm_token'] ) );
		self::not_internal( $led, "The confirmation of the $name." );
		$ran = self::next_steps( (int) $led['run_id'], (int) $led['counts']['planned'] );
		if ( 0 === $continued ) {
			self::assertSame( (int) $led['counts']['planned'], $ran, "Each step the confirmation of the $name names as planned ran under next." );
			self::assertTrue( $ran > 0 && $ran <= $with, "At least one step of the $name ran, and no more than the steps chosen with a writer: a step without one is left out of the plan (the setup, not a promise about the plan)." );
			return;
		}
		self::assertGreaterThan( array() === $without ? 0 : count( $taken ) - count( $without ), $ran, "Steps of the $name ran under next, more than it takes back outside the steps of a subtype without a writer (a step goes back once), so revert_boundary() was reached, by one of those where it takes any (the setup, not a promise about the plan)." );
	}

	/** next on a run of the way back as often as given, each answer an array: how many of them ran a step. */
	private static function next_steps( int $run, int $times ): int {
		$ran = 0;
		for ( $i = 0; $i < $times; $i++ ) {
			$answer = self::gated( 'wp_site_revert', array( 'action' => 'next', 'run_id' => $run ) );
			self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_code() . ': ' . $answer->get_error_message() : '' );
			$ran += (int) isset( $answer['step'] );
		}
		return $ran;
	}

	/** The write steps of the run of mixed() by seq: those of the post and the page (post alone registered writes them), then the twelve others. */
	private static function with_and_without( int $push ): array {
		$out = array( array(), array() );
		foreach ( AB_MCP_Sync_Run::steps( $push ) as $step ) {
			if ( 'write' === $step['op'] ) {
				$out[ (int) ! ( 'post' === $step['parts']['object']['kind'] && in_array( $step['parts']['object']['identity']['post_type'] ?? '', array( 'post', 'page' ), true ) ) ][] = (int) $step['seq'];
			}
		}
		return $out;
	}

	/** The steps of a run of the way back by the seq each takes back (forward_seq): its state. */
	private static function ends( int $run ): array {
		$ends = array();
		foreach ( AB_MCP_Sync_Run::steps( $run ) as $step ) {
			if ( 'revert' === $step['op'] ) {
				$ends[ (int) $step['parts']['forward_seq'] ] = $step['state'];
			}
		}
		ksort( $ends );
		return $ends;
	}

	/**
	 * After the ways back with post alone: the post and the page as before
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

	/**
	 * The setup of T4-9, with every writer (the term writer as the plugin
	 * registers it that registers the kind term): a post and a category
	 * alike on both sites and paired, then changed on B, each a takeover in
	 * one run, led to its close ($close) or until both its write steps are
	 * done, the run still open (its steps after the writes planned).
	 *
	 * @return array{0:int,1:array,2:array,3:array,4:array} The run, the ids of A by name (post, term), the rows of A before the run and as it wrote them, the seq of each write step by the kind of its object.
	 */
	private static function post_and_term( bool $close ): array {
		self::pair();
		$made = self::both(
			array(
				array( 'op' => 'insert_post', 'args' => self::post( 'post', 'notes', self::para( 'Alt' ) ), 'as' => 'post' ),
				array( 'op' => 'insert_term', 'name' => 'Topics', 'taxonomy' => 'category', 'as' => 'term' ),
			)
		);
		$ids  = array();
		foreach ( array( 'a', 'b' ) as $site ) {
			foreach ( array( 'post', 'term' ) as $name ) {
				$ids[ $site ][ $name ] = (int) ( is_array( $made[ $site ][ $name ] ) ? $made[ $site ][ $name ]['data']['wp_id'] : $made[ $site ][ $name ] );
			}
		}
		self::paired( self::staged() );
		self::b(
			array(
				array( 'op' => 'update_post', 'args' => array( 'ID' => $ids['b']['post'], 'post_content' => self::para( 'Neu' ) ) ),
				array( 'op' => 'update_term', 'term' => $ids['b']['term'], 'taxonomy' => 'category', 'args' => array( 'description' => 'Fresh topics.' ) ),
			)
		);
		$report  = self::report( self::staged() );
		$entries = array_values( array_filter( $report['all'], static fn( array $e ): bool => 'take_over' === $e['action'] ) );
		self::assertEqualsCanonicalizing( array( 'post', 'term' ), array_column( $entries, 'kind' ), 'The post and the category, each a takeover (the setup, with every writer).' );
		$before = self::rows_a( $ids['a'] );
		$args   = self::args( $report, $entries );
		if ( $close ) {
			$push = self::forward( $args );
		} else {
			$preview = self::gated( 'wp_site_push', $args );
			self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
			$run = self::gated( 'wp_site_push', $args + array( 'confirm_token' => $preview['confirm_token'] ) );
			self::assertIsArray( $run, is_wp_error( $run ) ? $run->get_error_message() : '' );
			$push   = (int) $run['run_id'];
			$undone = static fn(): array => array_filter( AB_MCP_Sync_Run::steps( $push ), static fn( array $s ): bool => 'write' === $s['op'] && 'done' !== $s['state'] );
			for ( $i = 0; $i < 24 && array() !== $undone(); $i++ ) {
				$answer = self::gated( 'wp_site_push', array( 'action' => 'next', 'run_id' => $push ) );
				self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_message() : '' );
			}
			self::assertSame( array(), $undone(), 'Both write steps are done (the setup).' );
			self::assertSame( 'open', AB_MCP_Sync_Run::get( $push )['state'], 'The run is still open: its steps after the writes are planned (the setup).' );
		}
		$written = self::rows_a( $ids['a'] );
		foreach ( $before as $name => $rows ) {
			self::assertNotSame( $rows, $written[ $name ], "The run wrote the $name, so a way back would show." );
		}
		$seq = array();
		foreach ( AB_MCP_Sync_Run::steps( $push ) as $step ) {
			if ( 'write' === $step['op'] ) {
				$seq[ (string) $step['parts']['object']['kind'] ] = (int) $step['seq'];
			}
		}
		ksort( $seq );
		self::assertSame( array( 'post', 'term' ), array_keys( $seq ), 'A write step of the post and one of the category (the setup).' );
		return array( $push, $ids['a'], $before, $written, $seq );
	}

	/**
	 * T4-9: the table of the writers as the engine registers it, without
	 * the kind term, as in Free without the plugin that registers it (Pro);
	 * tearDown() puts it back.
	 */
	private function without_term(): void {
		( new ReflectionProperty( AB_MCP_Sync_Writers::class, 'writers' ) )->setValue( null, $this->kept );
		self::assertNull( AB_MCP_Sync_Engine::writer( 'term', 'category' ), 'No writer of the kind term (the setup).' );
		self::assertNotNull( AB_MCP_Sync_Engine::writer( 'post', 'post' ), 'The writer of posts (the setup).' );
	}

	/**
	 * T4-9: the run of post_and_term(), then the kind term without a writer,
	 * then the way back of the whole run planned and confirmed (a run of its
	 * own for the closed run, the way back of the same run for the open one)
	 * and gone on with on the page (AB_MCP_Transfer::go_on()) until it is
	 * closed: as the setup, it plans the step of the post alone and leaves
	 * the step of the category out. With $renewed, the writer of term is
	 * there again between the beginning and the going on (T4-9.4).
	 *
	 * @param bool $same    The way back of the same run, else a run of its own.
	 * @param bool $renewed The writer of term registered again after the beginning.
	 * @return array{0:int,1:int,2:array,3:array,4:array,5:array,6:string|\WP_Error} The run that wrote, the run of its way back, the seqs of its write steps by kind, the ids of A, the rows of A before the run and as it wrote them, the sentence of the page.
	 */
	private function left_out_way( bool $same, bool $renewed = false ): array {
		list( $push, $ids, $before, $written, $seq ) = self::post_and_term( ! $same );
		$this->without_term();
		$begun = self::revert( $push );
		self::assertSame( array( $same, $same ? $push : 0, 1 ), array( $begun['same_run'], $same ? (int) $begun['run_id'] : 0, (int) $begun['counts']['planned'] ), 'The way back plans the step of the post alone, ' . ( $same ? 'in the same run' : 'in a run of its own' ) . ' (the setup): ' . $begun['next'] );
		if ( $renewed ) {
			$this->every_writer();
			self::assertNotNull( AB_MCP_Sync_Engine::writer( 'term', 'category' ), 'The writer of term is there again before the end of the way back (the setup).' );
		}
		$back = (int) $begun['run_id'];
		$said = AB_MCP_Transfer::go_on( $back );
		return array( $push, $back, $seq, $ids, $before, $written, $said );
	}

	/**
	 * T4-9: after the way back of left_out_way(): the step of the post went
	 * back, no step took the category back; the post is as before the run
	 * but for the time of its change (the way back sets it anew), the
	 * category as the run wrote it. Then the end, as it is checked: the run
	 * of the way back closed with findings, not as reverted; the sentence of
	 * the page and the closing answer of the tool (closed_note()) name the
	 * step left out as open with the way on, and neither says taken back.
	 */
	private static function left_open( int $push, int $back, array $seq, array $ids, array $before, array $written, $said ): void {
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_code() . ': ' . $said->get_error_message() : '' );
		self::assertSame( array( $seq['post'] => 'done' ), self::ends( $back ), 'The step of the post went back; no step took the category back.' );
		$unchanged = static fn( array $rows ): array => array_map( static fn( array $row ): array => array_diff_key( $row, array_flip( array( 'post_modified', 'post_modified_gmt' ) ) ), $rows );
		$rows      = self::rows_a( $ids );
		self::assertSame( $unchanged( $before['post'] ), $unchanged( $rows['post'] ), 'The post is back as before the run.' );
		self::assertSame( $written['term'], $rows['term'], 'The category stays as the run wrote it.' );
		$closed = AB_MCP_Sync_Run::get( $back );
		$note   = ( new ReflectionMethod( AB_MCP_Sync_Engine::class, 'closed_note' ) )->invoke( null, $closed );
		self::assertSame( 'closed_findings', $closed['state'], 'A way back that left a step out closes with findings, not as reverted. The page said: «' . $said . '» The tool said: «' . $note . '»' );
		$open = sprintf( 'The way back left 1 step of run %1$d out (step %2$d: term (category) 1): this installation of AlphaBridge does not write its kind. It is not taken back and stays open; renew the licence or activate AlphaBridge Pro, then plan its way back again.', $push, $seq['term'] );
		self::assertStringNotContainsString( 'Taken back', $said, 'The page does not say taken back.' );
		self::assertSame( sprintf( 'The way back (run %d) is closed with findings. Its steps below say what was left and why. ', $back ) . $open, $said, 'The page names the step left out as open, with the way on.' );
		self::assertStringNotContainsString( 'closed as reverted', $note, 'Nor does the tool say reverted.' );
		self::assertStringContainsString( $open, $note, 'The closing answer of the tool names the step left out as open, with the way on.' );
	}

	/* -------------------------------------------------------------- cases */

	/**
	 * Prüft: (I2 a) the way back of a whole mixed run whose journals name a
	 * post, a page and one object of each other kind and type, planned with
	 * post alone registered, by its subtypes: neither the plan nor the
	 * confirmation is an internal error, each next answers without a
	 * WP_Error, the post and the page go back, and the rows of the twelve
	 * other objects of A stay as the run wrote them, byte for byte. Read to
	 * go on, not asserted (R2): the plan, the preview and the confirmation,
	 * the states and texts of the steps, the end of the run.
	 * Sonst: Free would put an object of a kind or type back over a writer
	 * it no longer has (a template or a navigation through its writer of
	 * posts), or end the way back with an error.
	 */
	public function testTheWayBackOfAWholeMixedRunPutsBackThePostAndThePageAndNothingElse(): void {
		list( $push, $ids, $before, $written ) = self::mixed();
		self::only_post();
		self::way_back( $push, null );
		self::back_and_left( $ids, $before, $written );
	}

	/**
	 * Prüft: (I2 b) the same journals taken back over steps: the two steps
	 * with a writer each alone (the post, then the page), each way back
	 * planned with post alone registered: as in (a), no plan or
	 * confirmation an internal error, each next an array, the post and the
	 * page back, the twelve others as the run wrote them. A call over steps
	 * that names a step without a writer is refused; that is
	 * testACallOverStepsThatNamesAStepWithoutAWriterIsRefusedAndNothingIsPlanned.
	 * Read to go on, not asserted (R2): the plans, previews and
	 * confirmations, the states and texts of the steps, the end of each run
	 * of the way back.
	 * Sonst: a step chosen over steps would put back an object of a kind or
	 * type Free no longer has, leave the post or the page as the run wrote
	 * it, or end with an error.
	 */
	public function testEachStepTakenBackOverStepsPutsBackThePostAndThePageAndNothingElse(): void {
		list( $push, $ids, $before, $written ) = self::mixed();
		$of_post = array();
		$others  = array();
		foreach ( AB_MCP_Sync_Run::steps( $push ) as $step ) {
			if ( 'write' === $step['op'] ) {
				if ( 'post' === $step['parts']['object']['kind'] ) {
					$of_post[] = (int) $step['seq'];
				} else {
					$others[] = (int) $step['seq'];
				}
			}
		}
		self::assertSame( array( 7, 7 ), array( count( $of_post ), count( $others ) ), 'Seven steps of the kind post, seven of the other kinds (the setup).' );
		self::only_post();
		foreach ( self::with_and_without( $push )[0] as $seq ) {
			self::way_back( $push, array( $seq ) );
		}
		self::back_and_left( $ids, $before, $written );
	}

	/**
	 * Prüft: (I3) a way back with open steps of a kind whose writer is gone
	 * (three categories; begun with every writer, interrupted at its first
	 * step, then led on with post alone registered, by its subtypes): no
	 * answer from then on is an internal error, each next answers without a
	 * WP_Error, and nothing of a term is put back, the steps still open as
	 * little as the one interrupted (the terms of A as the forward run left
	 * them). Read to go on, not asserted (R2): the plan and the confirmation
	 * of the continuation with its token, the preview, the counts, the
	 * states and texts of the steps, the end of the run.
	 * Sonst: Free would put a term back over a writer it no longer has, or
	 * end the continuation with an error.
	 */
	public function testAWayBackLedOnWithOpenStepsOfAKindWithoutAWriterPutsNothingBack(): void {
		self::pair();
		$names = array(
			'news'   => 'News',
			'tips'   => 'Tips',
			'events' => 'Events',
		);
		$on_a  = array();
		$on_b  = array();
		foreach ( $names as $slug => $name ) {
			$on_a[ $slug ] = (int) wp_insert_term( $name, 'category' )['term_id'];
			$on_b[ $slug ] = self::on_b( array( 'op' => 'insert_term', 'name' => $name, 'taxonomy' => 'category' ) );
		}
		self::paired( self::staged() );
		foreach ( $on_b as $slug => $id ) {
			self::b( array( array( 'op' => 'update_term', 'term' => $id, 'taxonomy' => 'category', 'args' => array( 'description' => 'Fresh ' . $slug . '.' ) ) ) );
		}
		$report  = self::report( self::staged() );
		$entries = array_map( static fn( string $slug ): array => self::entry( $report, 'term', 'category', $slug ), array_keys( $names ) );
		$push    = self::forward( self::args( $report, $entries ) );
		$written = self::terms_a( $on_a );
		self::assertSame( array( 'Fresh news.', 'Fresh tips.', 'Fresh events.' ), array_column( array_column( $written, 0 ), 'description' ), 'The forward run wrote the terms, so a way back would show.' );
		// The way back with every writer, interrupted at its first step: that
		// step begun, its request gone (as SyncRunTest leaves a step of the
		// way back), the interruption settled by a status call.
		$r    = (int) self::revert( $push )['run_id'];
		$seqs = array();
		foreach ( AB_MCP_Sync_Run::steps( $r ) as $step ) {
			if ( 'revert' === $step['op'] ) {
				$seqs[] = (int) $step['seq'];
			}
		}
		self::assertTrue( AB_MCP_Sync_Run::update_step( $r, min( $seqs ), array( 'state' => 'begun' ), 'planned' ) );
		$status = self::gated( 'wp_site_revert', array( 'action' => 'status', 'run_id' => $r ) );
		self::assertIsArray( $status, is_wp_error( $status ) ? $status->get_error_message() : '' );
		self::assertSame( 'interrupted', $status['state'], 'The way back is interrupted (the setup, still with every writer).' );
		self::only_post();
		self::way_back( $push, null, $r );
		self::assertSame( $written, self::terms_a( $on_a ), 'Nothing of a term put back, the interrupted step as little as the open ones.' );
	}

	/**
	 * Prüft: (P3) a run of a post (its text, and a category set on B), a
	 * page (its text) and a new page, planned and led with post alone
	 * registered, by its subtypes: no answer is an error, the run closes as
	 * done, the category of the post is on A, phase 7 empties the caches of
	 * the taxonomy category, and the pair of the new page has its hash here
	 * as its base. Its way back: the post changed on A after the preview,
	 * the confirmation is refused (ab_mcp_confirm_mismatch); the change
	 * undone, the way back runs to its end without an error, and the post
	 * and the page are as before the run but for the time of the change,
	 * the category of the post as well. Read, not asserted: the end of the
	 * way back (the new page stays as a rest).
	 * Sonst: a writer asked without the subtype ends phase 7 with an
	 * internal error, empties no taxonomy, finds each written post changed,
	 * bases the new pair on 64 zeros, or binds no row in the way back.
	 */
	public function testARunOfAPostAndPagesWithPostAloneGoesOverAndBackAndItsWayBackBindsThePost(): void {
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
		self::only_post();
		add_action( 'clean_term_cache', $spy, 10, 2 );
		try {
			$push = self::forward( $args );
		} finally {
			remove_action( 'clean_term_cache', $spy, 10 );
		}
		$run = AB_MCP_Sync_Run::get( $push );
		self::assertSame( 'closed_done', $run['state'], 'Every written object hashes to its target.' );
		self::assertSame( array( (string) get_term( $a['kat'], 'category' )->term_taxonomy_id ), array_column( $terms(), 'term_taxonomy_id' ), 'The category of the post is written on A.' );
		self::assertContains( 'category', $emptied, 'Phase 7 empties the caches of the taxonomy of the post.' );
		$new = (int) AB_MCP_IT_Sites::rows( 'a', 'posts', array( 'post_name' => 'kontakt' ) )[0]['ID'];
		self::assertSame( \AB_MCP_Sync_Post_Writer::live_hash( $new, AB_MCP_Sync_Engine::context( $run )['source'] ), \AB_MCP_Sync_Pairs::find_live( (string) $run['source_id'], 'post', (string) $new )['base_live'], 'The pair of the new page is based on its hash here, not on 64 zeros.' );
		// The way back: the post changed after its preview refuses the
		// confirmation; that change undone, a way back anew to its end.
		$back    = array(
			'action' => 'plan',
			'run_id' => $push,
		);
		$preview = self::gated( 'wp_site_revert', $back );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		$wrote = (string) AB_MCP_IT_Sites::rows( 'a', 'posts', array( 'ID' => (string) $a['post'] ) )[0]['post_content'];
		AB_MCP_IT_Sync_Steps::run( 'a', array( array( 'op' => 'raw_post', 'post' => $a['post'], 'set' => array( 'post_content' => self::para( 'Fremd' ) ) ) ) );
		wp_cache_flush();
		$refused = self::gated( 'wp_site_revert', $back + array( 'confirm_token' => $preview['confirm_token'] ) );
		self::assertSame( 'ab_mcp_confirm_mismatch', is_wp_error( $refused ) ? $refused->get_error_code() : null, 'The token of the way back binds the row of the post.' );
		AB_MCP_IT_Sync_Steps::run( 'a', array( array( 'op' => 'raw_post', 'post' => $a['post'], 'set' => array( 'post_content' => $wrote ) ) ) );
		wp_cache_flush();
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
	 * Prüft: (T1-1) the way back of the whole run of I2, planned with post
	 * alone registered, by its subtypes: its preview names the fourteen
	 * steps that wrote, the two planned first, then the twelve left out,
	 * each from the last step to the first; a step left out with the keys
	 * of a planned step, its object as the journal names it (the tagline
	 * and the widget area by their names) and left out. The page of the run
	 * shows the fourteen pairs, each as the preview names its step but for
	 * the state of its plan, a form for the two planned only and the label
	 * of the twelve left out. The confirmation plans the two steps of
	 * the post and the page, both run under next and go back; the steps of
	 * the way back (AB_MCP_Sync_Run::steps()) name by forward_seq those two
	 * only, so no step of the way back is made for the twelve whose kind or
	 * subtype has no writer, and their rows stay as the run wrote them.
	 * Holds nothing about the state of the closed run or the page after it.
	 * Sonst: the plan would take a step this installation does not write,
	 * and the step would end failed and count as taken back; or preview and
	 * page would not name a step left out, or each in its own way.
	 */
	public function testAStepOfAKindThisInstallationDoesNotWriteIsLeftOutOfThePlanOfTheWayBack(): void {
		list( $push, $ids, $before, $written ) = self::mixed();
		list( $with, $without )                = self::with_and_without( $push );
		self::assertSame( array( 2, 12 ), array( count( $with ), count( $without ) ), 'The steps of the post and the page, and twelve others (the setup).' );
		self::only_post();
		$preview = self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => $push ) );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		$steps = $preview['preview']['steps'];
		$down  = array( $with, $without );
		rsort( $down[0] );
		rsort( $down[1] );
		self::assertSame( array_merge( ...$down ), array_column( $steps, 'seq' ), 'The preview names each step that wrote: the two planned first, then the twelve left out, each from the last step to the first.' );
		self::assertSame( array( 'back', 'back' ), array_column( array_slice( $steps, 0, 2 ), 'will' ), 'The post and the page go back.' );
		$journals = array_column( AB_MCP_Sync_Run::steps( $push ), 'parts', 'seq' );
		foreach ( array_slice( $steps, 2 ) as $step ) {
			self::assertSame( array( array( 'seq', 'state', 'kind', 'op', 'live_ref', 'pair_id', 'parts', 'will' ), 'left out' ), array( array_keys( $step ), $step['will'] ), 'A step left out: the keys of a planned step, and left out.' );
			self::assertTrue( is_string( $step['live_ref'] ) && '' !== $step['live_ref'] && '0' !== $step['live_ref'], 'Its object as the journal names it: ' . var_export( $step['live_ref'], true ) );
			self::assertSame( (string) $journals[ $step['seq'] ]['object']['live_ref'], $step['live_ref'], 'Step ' . $step['seq'] . ' left out names the object of its journal, no other.' );
		}
		$named = array_column( $steps, 'live_ref', 'kind' );
		self::assertSame( array( 'blogdescription', 'sidebar-1' ), array( $named['option'], $named['widget_area'] ), 'The tagline and the widget area by their names.' );
		$view = AB_MCP_Transfer::view( array( 'run' => $push ) );
		self::assertSame( $steps, array_map( static fn( array $pair ): array => array_diff_key( $pair, array( 'plan_state' => true ) ), $view['run']['pairs'] ), 'The page shows each pair as the preview names its step, but for the state of its plan.' );
		self::assertCount( 14, $view['run']['pairs'], 'The page shows a pair for each step that wrote.' );
		foreach ( $view['run']['pairs'] as $pair ) {
			if ( in_array( $pair['seq'], $without, true ) ) {
				self::assertSame( array( 'left out', null ), array( $pair['will'], $pair['plan_state'] ), 'A pair left out, without a state to take it back with.' );
			} else {
				self::assertMatchesRegularExpression( '/^[0-9a-f]{64}$/', (string) $pair['plan_state'], 'A pair planned, with the state of its own plan.' );
			}
		}
		$html = AB_MCP_Transfer_View::html( $view );
		self::assertSame( 12, substr_count( $html, 'left out (this installation of AlphaBridge does not write its kind): renew the licence or activate AlphaBridge Pro, then take this pair back here' ), 'The label of a pair left out, once for each of the twelve.' );
		self::assertSame( 2, substr_count( $html, 'value="ab_mcp_transfer_back"' ), 'A form for each of the two planned pairs, none for a pair left out.' );
		$begun = self::revert( $push );
		self::assertSame( 2, (int) $begun['counts']['planned'], 'The way back plans the steps of the post and the page, none of the twelve without a writer.' );
		self::assertSame( 2, self::next_steps( (int) $begun['run_id'], 2 ), 'Both steps planned ran under next.' );
		self::assertSame( array_fill_keys( $with, 'done' ), self::ends( (int) $begun['run_id'] ), 'The steps of the way back take back the post and the page, each done; none takes back a step without a writer.' );
		self::back_and_left( $ids, $before, $written );
	}

	/**
	 * Prüft: (T1-2) the steps a way back left out are neither planned nor
	 * spent: after the way back of the whole run of I2 with post alone
	 * registered, run to its end, the writers registered again as the engine
	 * loads them, a second way back of the whole run plans the twelve steps
	 * the first left out, each runs under next and ends done, by forward_seq
	 * exactly those twelve, and the rows of all fourteen objects of A are as
	 * before the run (each row of posts but for the time of its change,
	 * which the way back sets anew; postmeta without the edit lock
	 * _edit_lock, which the boundary of a step sets on its post and no
	 * writer takes back, AB_MCP_Sync_Exclusions::post_meta()). Holds nothing
	 * about the state or the page after the first way back.
	 * Sonst: a step without a writer would count as taken back after the
	 * first way back (the second plan has nothing to take back), and its
	 * object would stay as the run wrote it once the writer is there.
	 */
	public function testStepsLeftOutOfAWayBackArePlannedAndTakenBackOnceTheirWritersAreThere(): void {
		list( $push, $ids, $before, $written ) = self::mixed();
		$without                               = self::with_and_without( $push )[1];
		self::only_post();
		$first = self::revert( $push );
		self::next_steps( (int) $first['run_id'], (int) $first['counts']['planned'] );
		self::back_and_left( $ids, $before, $written );
		$this->every_writer();
		$second = self::revert( $push );
		self::assertSame( 12, (int) $second['counts']['planned'], 'The second way back plans the twelve steps the first left out.' );
		self::assertSame( 12, self::next_steps( (int) $second['run_id'], 12 ), 'Each of the twelve ran under next.' );
		self::assertSame( array_fill_keys( $without, 'done' ), self::ends( (int) $second['run_id'] ), 'The second way back takes back the twelve steps left out, each done, and no other.' );
		$unchanged = static function ( $rows ) use ( &$unchanged ) {
			if ( ! is_array( $rows ) ) {
				return $rows;
			}
			$rows = array_map( $unchanged, array_diff_key( $rows, array_flip( array( 'post_modified', 'post_modified_gmt' ) ) ) );
			return array_is_list( $rows ) ? array_values( array_filter( $rows, static fn( $row ): bool => '_edit_lock' !== ( $row['meta_key'] ?? null ) ) ) : $rows;
		};
		foreach ( self::rows_a( $ids ) as $name => $rows ) {
			self::assertSame( $unchanged( $before[ $name ] ), $unchanged( $rows ), "The $name is back as before the run." );
		}
	}

	/**
	 * Prüft: (T1-3) a call over steps (action=plan with steps) that names a
	 * step without a writer, the step of the reusable block alone and next
	 * to the step of the post, with post alone registered, by its subtypes:
	 * each is refused whole with ab_mcp_sync_revert_steps and the text that
	 * names the step, its kind with its subtype and the way on, and leaves
	 * the steps of the run as they were, each field of each; no run of the
	 * way back and no step of the way back is made, and the step of the
	 * post can be planned after it (nothing spent).
	 * Sonst: a call over steps would plan a step this installation does not
	 * write, or leave it out without a word.
	 */
	public function testACallOverStepsThatNamesAStepWithoutAWriterIsRefusedAndNothingIsPlanned(): void {
		$push = self::mixed()[0];
		$seq  = array();
		foreach ( AB_MCP_Sync_Run::steps( $push ) as $step ) {
			if ( 'write' === $step['op'] && 'post' === $step['parts']['object']['kind'] ) {
				$seq[ (string) ( $step['parts']['object']['identity']['post_type'] ?? '' ) ] = (int) $step['seq'];
			}
		}
		self::only_post();
		$before  = AB_MCP_Sync_Run::steps( $push );
		$refusal = 'Step ' . $seq['wp_block'] . ' is of the kind post (wp_block), and this installation of AlphaBridge does not write that kind: no way back is planned, and the step does not count as taken back. Renew the licence or activate AlphaBridge Pro, then plan the way back again; or choose other steps, or leave steps out.';
		foreach ( array( array( $seq['wp_block'] ), array( $seq['wp_block'], $seq['post'] ) ) as $steps ) {
			$plan = self::gated(
				'wp_site_revert',
				array(
					'action' => 'plan',
					'run_id' => $push,
					'steps'  => $steps,
				)
			);
			self::assertSame( array( 'ab_mcp_sync_revert_steps', $refusal ), is_wp_error( $plan ) ? array( $plan->get_error_code(), $plan->get_error_message() ) : $plan, 'A call over steps ' . implode( ', ', $steps ) . ' is refused whole: the step of the reusable block has no writer.' );
			self::assertSame( $before, AB_MCP_Sync_Run::steps( $push ), 'The refusal of the call over steps ' . implode( ', ', $steps ) . ' leaves every step of the run as it was: nothing spent.' );
		}
		self::assertSame( array(), AB_MCP_Sync_Run::reverts_of( $push ), 'No run of the way back is made.' );
		self::assertNotContains( 'revert', array_column( AB_MCP_Sync_Run::steps( $push ), 'op' ), 'No step of the way back is made.' );
		$post = self::gated(
			'wp_site_revert',
			array(
				'action' => 'plan',
				'run_id' => $push,
				'steps'  => array( $seq['post'] ),
			)
		);
		self::assertIsArray( $post, 'The step of the post can be planned: nothing was spent. ' . ( is_wp_error( $post ) ? $post->get_error_message() : '' ) );
	}

	/**
	 * Prüft: (T1-4) a run whose written steps still to take back are all of
	 * kinds this installation does not write: after the way back of the post
	 * and the page of the run of I2 with post alone registered, by its
	 * subtypes, the plan (action=plan, without a token) is refused with
	 * ab_mcp_sync_revert_no_writer and the text that names the run, the
	 * kinds of the twelve steps left (built here from their journals, the
	 * subtype in brackets, each kind once with its number) and the way on;
	 * no run of the way back and no step of it is made, and the steps of the
	 * run are as before the plan, each field of each. The list counts a
	 * kind met twice, not side by side, once, in the order first met, and
	 * names a kind without a subtype without brackets (four records).
	 * Sonst: the plan would say the run has no written step to take back
	 * (none wrote, or every one was taken back already), though twelve wrote
	 * and none went back; or the list would name a kind twice, or no number.
	 */
	public function testARunWhoseStepsLeftAreAllOfKindsThisInstallationDoesNotWriteIsRefusedWithTheWay(): void {
		$push    = self::mixed()[0];
		$without = self::with_and_without( $push )[1];
		self::only_post();
		self::way_back( $push, null );
		$by_seq = array_column( AB_MCP_Sync_Run::steps( $push ), 'parts', 'seq' );
		rsort( $without );
		$kinds = array();
		foreach ( $without as $seq ) {
			$identity         = $by_seq[ $seq ]['object']['identity'] ?? array();
			$subtype          = $identity['post_type'] ?? $identity['taxonomy'] ?? $identity['name'] ?? '';
			$name             = $by_seq[ $seq ]['object']['kind'] . ( is_string( $subtype ) && '' !== $subtype ? ' (' . $subtype . ')' : '' );
			$kinds[ $name ][] = $seq;
		}
		$said = array_map( static fn( string $name, array $seqs ): string => $name . ' ' . count( $seqs ), array_keys( $kinds ), $kinds );
		$made = static fn(): array => array( array_column( AB_MCP_Sync_Run::reverts_of( $push ), 'run_id' ), AB_MCP_Sync_Run::steps( $push ) );
		$was  = $made();
		$plan = self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => $push ) );
		self::assertSame( array( 'ab_mcp_sync_revert_no_writer', 'Run ' . $push . ' has written steps to take back, and this installation of AlphaBridge writes none of their kinds (' . implode( ', ', $said ) . '): no way back is planned, and no step counts as taken back. Renew the licence or activate AlphaBridge Pro, then plan the way back again.' ), is_wp_error( $plan ) ? array( $plan->get_error_code(), $plan->get_error_message() ) : $plan, 'The plan of the twelve steps left, all without a writer, is refused with its own code, their kinds and the way on.' );
		foreach ( array( 'post (wp_block) 1', 'term (category) 1', 'option (blogdescription) 1' ) as $member ) {
			self::assertStringContainsString( $member, $plan->get_error_message(), 'A member of the list as the tools name it.' );
		}
		$four = array( array( 'seq' => 9, 'kind' => 'post', 'subtype' => 'wp_block' ), array( 'seq' => 7, 'kind' => 'option', 'subtype' => 'blogdescription' ), array( 'seq' => 5, 'kind' => 'post', 'subtype' => 'wp_block' ), array( 'seq' => 2, 'kind' => 'term', 'subtype' => '' ) );
		self::assertSame( 'post (wp_block) 2, option (blogdescription) 1, term 1', ( new ReflectionMethod( \AB_MCP_Sync_Revert::class, 'kinds_left_out' ) )->invoke( null, $four ), 'Each kind once, with its number, in the order first met; without a subtype no brackets.' );
		self::assertSame( $was, $made(), 'No run of the way back and no step of it is made, and every step of the run is as before the plan.' );
	}

	/**
	 * Prüft: the way back of the whole run of mixed(), planned with post
	 * alone registered, by its subtypes: the sentence next of its beginning
	 * names the two steps planned and adds that the plan left the twelve
	 * others out, their number and kinds as the tools name them and the way
	 * on; the plan stored for its run keeps them as left_out, each step with
	 * seq, kind and subtype in the order the preview names them, beside
	 * reverts (the run) and items (two); the text of that plan reads back
	 * through its form (runs.plan) with the same list; its state is the one
	 * action=plan gave before the confirmation. Once that way back ran and
	 * every writer is there again, a second way back leaves no step out: its
	 * plan holds items and reverts alone, its text is the canon of that plan
	 * byte for byte, and next adds nothing.
	 * Sonst: the end, the page and the continuation would not find the steps
	 * left out in the plan, and the beginning would not say that it leaves
	 * twelve steps where they are.
	 * Not asserted here: the state as such a way back closes and the
	 * sentence of the page after it, and the way back in the same run; T4-9
	 * holds them (testAWayBackOfItsOwnThatLeftAStepOut…,
	 * testAWayBackOfTheSameRunThatLeftAStepOut…).
	 */
	public function testAWayBackThatLeavesStepsOutKeepsThemInItsPlanAndSaysSoAsItBegins(): void {
		global $wpdb;
		$push = self::mixed()[0];
		$left = array();
		foreach ( AB_MCP_Sync_Run::steps( $push ) as $step ) {
			$kind     = (string) ( $step['parts']['object']['kind'] ?? 'post' );
			$identity = $step['parts']['object']['identity'] ?? array();
			$subtype  = $identity['post_type'] ?? $identity['taxonomy'] ?? $identity['name'] ?? '';
			$subtype  = is_string( $subtype ) ? $subtype : '';
			if ( 'write' === $step['op'] && ! ( 'post' === $kind && in_array( $subtype, array( 'post', 'page' ), true ) ) ) {
				$left[ (int) $step['seq'] ] = array( 'kind' => $kind, 'seq' => (int) $step['seq'], 'subtype' => $subtype );
			}
		}
		krsort( $left );
		$left  = array_values( $left );
		$kinds = array();
		foreach ( $left as $one ) {
			$name           = $one['kind'] . ( '' === $one['subtype'] ? '' : ' (' . $one['subtype'] . ')' );
			$kinds[ $name ] = ( $kinds[ $name ] ?? 0 ) + 1;
		}
		self::assertCount( 12, $left, 'The twelve write steps of another kind or type than post and page (the setup).' );
		$said = implode( ', ', array_map( static fn( string $name, int $n ): string => $name . ' ' . $n, array_keys( $kinds ), $kinds ) );
		$then = static fn( int $run ): string => sprintf( ' Call wp_site_revert action=next with run_id %d: each call takes one pair back under the lock, byte for byte where the part is still what the run wrote; the last one closes the run.', $run );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name is ours.
		$column = static fn( int $run ): ?array => $wpdb->get_row( $wpdb->prepare( 'SELECT plan_hash, plan FROM `' . AB_MCP_Sync_Schema::table( 'runs' ) . '` WHERE run_id = %d', $run ), ARRAY_A );
		self::only_post();
		$state = \AB_MCP_Sync_Revert::state( array( 'action' => 'plan', 'run_id' => $push ) );
		$begun = self::revert( $push );
		$run   = (int) $begun['run_id'];
		self::assertSame( 'The way back has 2 steps and nothing is written yet.' . $then( $run ) . ' The plan left 12 steps out: this installation of AlphaBridge does not write their kinds (' . $said . '). They are not taken back and do not count as taken back; renew the licence or activate AlphaBridge Pro, and once this run is closed, plan the way back again.', $begun['next'], 'The beginning names the two steps planned, then the twelve left out with their kinds and the way on.' );
		$stored = AB_MCP_Sync_Run::get( $run )['plan'];
		$row    = $column( $run );
		self::assertSame( $left, $stored['left_out'] ?? null, 'The plan of the way back keeps the twelve steps left out, each with seq, kind and subtype, in the order the preview names them.' );
		self::assertSame( array( $push ), $stored['reverts'], 'The plan names the run it takes back.' );
		self::assertCount( 2, $stored['items'], 'The plan takes back the post and the page.' );
		self::assertSame( $state, $row['plan_hash'], 'The state of the plan is the one action=plan gave before the confirmation: the steps left out do not change it.' );
		self::assertSame( $left, \AB_MCP_Store_Inputs::read( 'runs.plan', $row['plan'] )['left_out'] ?? null, 'The text of the plan reads back through its form with the same list (the round trip).' );
		self::next_steps( $run, (int) $begun['counts']['planned'] );
		$this->every_writer();
		$second = self::revert( $push );
		$plan   = AB_MCP_Sync_Run::get( (int) $second['run_id'] )['plan'];
		self::assertSame( array( 'items', 'reverts' ), array_keys( $plan ), 'A plan that leaves no step out holds items and reverts alone.' );
		self::assertSame( \AB_MCP_Sync_Canon::encode( $plan ), $column( (int) $second['run_id'] )['plan'], 'Its text is the canon of that plan, byte for byte: no trace of an empty left_out.' );
		self::assertSame( 'The way back has 12 steps and nothing is written yet.' . $then( (int) $second['run_id'] ), $second['next'], 'Its beginning adds nothing.' );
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
		$report = self::report( self::staged() );
		$run    = self::forward( self::args( $report, array( self::entry( $report, 'post', 'post', 'fresh' ), self::entry( $report, 'post', 'wp_navigation', 'hauptmenu' ) ) ) );
		$plan   = self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => $run ) );
		self::assertFalse( is_wp_error( $plan ), 'While the backups of run ' . $run . ' lie in the store, its way back is planned.' );
		self::assertSame( array( 'create', 'rest' ), array( $plan['preview']['steps'][1]['op'], $plan['preview']['steps'][1]['will'] ), 'The step the way back reaches first made the new post; the preview names it last.' );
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
		self::only_post();
		$plan = self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => $run ) );
		self::assertSame( 'ab_mcp_sync_revert_backups_gone', is_wp_error( $plan ) ? $plan->get_error_code() : $plan, 'With post alone registered the navigation has no writer: the refusal of the backups comes first, the step is not left out.' );
		self::assertSame( $was, $made(), 'No run of the way back and no step of it is made, and the run and its steps are as before the previews.' );
		self::assertFalse( \AB_MCP_Sync_Backup::has( $run ), 'The previews opened no group of run ' . $run . '.' );
	}

	/**
	 * Prüft: a sidecar of another run that cannot be read does not refuse the preview; where the sidecar
	 * of the group of the run itself cannot be read, the error of the reader comes with a sentence before it.
	 * Sonst: what cannot be read would count as gone (a wrong reason), or the sidecar of another run would
	 * refuse the way back.
	 */
	public function testAPreviewThatCannotReadTheBackupsSaysSoBeforeTheErrorOfTheReaderAndNotThatTheyAreGone(): void {
		$run   = self::mixed()[0];
		$other = \AB_MCP_Sync_Backup::group( $run + 100 );
		self::assertIsString( $other );
		$side = AB_MCP_Protected_Store::root() . '/backups/' . \AB_MCP_Payload_File::name( 'group|backups|' . $other, AB_MCP_Protected_Store::install_id(), '' ) . '.json';
		file_put_contents( $side, '{"format":' );
		$stock = AB_MCP_Protected_Store::stock( 'backups' );
		self::assertInstanceOf( \WP_Error::class, $stock, 'The sidecar of the group of run ' . ( $run + 100 ) . ' cannot be read: the area backups cannot be read whole.' );
		$names = array_values( array_diff( (array) scandir( AB_MCP_Protected_Store::root() . '/backups' ), array( '.', '..' ) ) );
		$plan  = self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => $run ) );
		self::assertFalse( is_wp_error( $plan ), 'Only the sidecar of the group of run ' . ( $run + 100 ) . ' cannot be read: the group of run ' . $run . ' is shown and its way back is planned.' );
		self::assertTrue( \AB_MCP_Sync_Backup::has( $run ), 'The sidecar of the group of run ' . ( $run + 100 ) . ' cannot be read: the group of run ' . $run . ' is shown beside it.' );
		$own = AB_MCP_Protected_Store::root() . '/backups/' . \AB_MCP_Payload_File::name( 'group|backups|' . \AB_MCP_Sync_Backup::group( $run ), AB_MCP_Protected_Store::install_id(), '' ) . '.json';
		file_put_contents( $own, '{"format":' );
		$plan = self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => $run ) );
		self::assertInstanceOf( \WP_Error::class, $plan, 'The sidecar of the group of run ' . $run . ' itself cannot be read: the preview of its way back is refused.' );
		self::assertSame( 'ab_mcp_store_stock_unknown', $plan->get_error_code(), 'The sidecar of the group of run ' . $run . ' cannot be read: the code of the reader, never that the backups are gone.' );
		self::assertStringStartsWith( sprintf( 'The way back of run %d is not planned, and no step counts as taken back: whether the backups of the run are still in the protected store could not be read, so nothing is said about them here. Plan the way back again once the store can be read (wp_site_revert action=plan).', $run ) . ' ', $plan->get_error_message(), 'The sidecar of the group of run ' . $run . ' cannot be read: first the sentence of what was not planned.' );
		self::assertStringEndsWith( $stock->get_error_message(), $plan->get_error_message(), 'The sidecar of the group of run ' . $run . ' cannot be read: then the message of the reader as it is.' );
		self::assertSame( $names, array_values( array_diff( (array) scandir( AB_MCP_Protected_Store::root() . '/backups' ), array( '.', '..' ) ) ), 'The sidecars of the groups of runs ' . $run . ' and ' . ( $run + 100 ) . ' cannot be read: the previews opened no group and wrote nothing under backups.' );
	}

	/**
	 * Prüft: no refusal for the backups where it does not belong: a closed run with every step taken back
	 * keeps its own refusal, a closed run only of new objects and an open run are planned.
	 * Sonst: a run that never closed would get a sentence on the keeping after the close, and a run only
	 * of new objects would be refused although its way back does not read the backups.
	 */
	public function testNoRunThatIsOpenOrHasNothingLeftToTakeBackIsRefusedForItsBackups(): void {
		$run = self::mixed()[0];
		self::assertTrue( \AB_MCP_Sync_Backup::has( $run ), 'The backups of run ' . $run . ' lie in the store.' );
		$gid = \AB_MCP_Sync_Backup::group( $run );
		self::way_back( $run, null );
		$gone = AB_MCP_Protected_Store::remove( 'backups', $gid );
		self::assertTrue( $gone, 'The group of run ' . $run . ' is removed whole after its way back.' );
		$plan = self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => $run ) );
		self::assertSame( 'ab_mcp_sync_revert_nothing', is_wp_error( $plan ) ? $plan->get_error_code() : $plan, 'Every step of run ' . $run . ' was taken back: it keeps its own refusal, not the one of the backups.' );
		$new    = self::b( array( array( 'op' => 'insert_post', 'args' => self::post( 'post', 'frisch', self::para( 'Neu' ) ), 'as' => 'post' ) ) )['post'];
		$report = self::report( self::staged() );
		$fresh  = self::forward( self::args( $report, array( self::entry( $report, 'post', 'post', 'frisch' ) ) ) );
		self::assertTrue( \AB_MCP_Sync_Backup::has( $fresh ), 'The backups of run ' . $fresh . ' lie in the store before they are removed.' );
		$gid  = \AB_MCP_Sync_Backup::group( $fresh );
		$gone = AB_MCP_Protected_Store::remove( 'backups', $gid );
		self::assertTrue( $gone, 'The group of run ' . $fresh . ' is removed whole.' );
		$plan = self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => $fresh ) );
		self::assertFalse( is_wp_error( $plan ), 'Run ' . $fresh . ' only made a new post: its way back does not read the backups and is planned.' );
		self::assertSame( array( 'rest' ), array_values( array_unique( array_column( $plan['preview']['steps'], 'will' ) ) ), 'The new post of run ' . $fresh . ' is planned as a rest.' );
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $new, 'post_content' => self::para( 'Neuer' ) ) ) ) );
		$report  = self::report( self::staged() );
		$args    = self::args( $report, array( self::entry( $report, 'post', 'post', 'frisch' ) ) );
		$preview = self::gated( 'wp_site_push', $args );
		$open    = (int) self::gated( 'wp_site_push', $args + array( 'confirm_token' => $preview['confirm_token'] ) )['run_id'];
		$wrote   = static fn(): array => array_filter( AB_MCP_Sync_Run::steps( $open ), static fn( array $s ): bool => 'write' === $s['op'] && 'done' === $s['state'] );
		for ( $i = 0; $i < 24 && array() === $wrote(); $i++ ) {
			self::assertIsArray( self::gated( 'wp_site_push', array( 'action' => 'next', 'run_id' => $open ) ) );
		}
		$seq = (int) current( $wrote() )['seq'];
		self::assertSame( 'open', AB_MCP_Sync_Run::get( $open )['state'], 'Run ' . $open . ' wrote its step and is still open.' );
		self::assertTrue( \AB_MCP_Sync_Backup::has( $open ), 'The backups of run ' . $open . ' lie in the store before they are removed.' );
		$gid  = \AB_MCP_Sync_Backup::group( $open );
		$gone = AB_MCP_Protected_Store::remove( 'backups', $gid );
		self::assertTrue( $gone, 'The group of run ' . $open . ' is removed whole.' );
		$plan = self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => $open ) );
		self::assertIsArray( $plan, is_wp_error( $plan ) ? $plan->get_error_code() : '' );
		self::assertTrue( $plan['preview']['same_run'], 'Run ' . $open . ' is open: its way back is planned in the same run, without asking for its backups.' );
		self::assertContains( $seq, array_column( $plan['preview']['steps'], 'seq' ), 'The written step of run ' . $open . ' is in the preview of its way back.' );
	}

	/**
	 * Prüft: (T4-9.1, P1) a run with every writer writes a changed post and
	 * a changed category and closes; then the kind term has no writer (the
	 * table as the engine registers it, as in Free without Pro), and the
	 * way back of the whole run, a run of its own, takes the post back and
	 * leaves the step of the category out. That run closes with findings,
	 * not as reverted; the sentence of the page after going on with it and
	 * the closing answer of the tool say no «Taken back» and name the step
	 * left out as open, with the way on; the category stays as the run
	 * wrote it.
	 * Sonst: without Pro, Free would report a way back as wholly taken back
	 * («Taken back», closed as reverted) while the category stays on the
	 * site as the run wrote it.
	 */
	public function testAWayBackOfItsOwnThatLeftAStepOutClosesWithFindingsAndNamesTheStepAsOpen(): void {
		list( $push, $back, $seq, $ids, $before, $written, $said ) = $this->left_out_way( false );
		self::assertNotSame( $push, $back, 'A run of its own (the setup).' );
		self::left_open( $push, $back, $seq, $ids, $before, $written, $said );
	}

	/**
	 * Prüft: (T4-9.2, P1) as T4-9.1, the way back of the same run: the run
	 * with every writer writes a changed post and a changed category and is
	 * still open (its steps after the writes planned); then the kind term
	 * has no writer, and its way back in the same run takes the post back
	 * and leaves the step of the category out. The run closes with
	 * findings, not as reverted; the sentence of the page and the closing
	 * answer of the tool say no «Taken back» and name the step left out as
	 * open, with the way on; the category stays as the run wrote it.
	 * Sonst: without Pro, Free would report the run as taken back while the
	 * category stays on the site as the run wrote it.
	 */
	public function testAWayBackOfTheSameRunThatLeftAStepOutClosesWithFindingsAndNamesTheStepAsOpen(): void {
		list( $push, $back, $seq, $ids, $before, $written, $said ) = $this->left_out_way( true );
		self::assertSame( $push, $back, 'The same run (the setup).' );
		self::left_open( $push, $back, $seq, $ids, $before, $written, $said );
	}

	/**
	 * The two ways of T4-9: a run of its own, the way back of the same run.
	 *
	 * @return array<string,array{0:bool}>
	 */
	public static function left_out_ways(): array {
		return array(
			'a way back of its own'        => array( false ),
			'the way back of the same run' => array( true ),
		);
	}

	/**
	 * Prüft: (T4-9.3) the step left out stays to be taken back: after the
	 * way back of T4-9.1 or T4-9.2 has run to its end, the writer of the
	 * kind term registered again (as the plugin registers it that registers
	 * the kind), a further way back of the run plans the step of the
	 * category alone, takes it back (done), and the category and the post
	 * are as before the run; that way back, which left nothing out, closes
	 * as reverted and the page says «Taken back». A guard without a red
	 * proof: Free before the change keeps the step as well (no step of a
	 * way back names it); it holds that the change of the end does not
	 * spend the step.
	 * Sonst: the category would stay as the run wrote it for good once a
	 * way back left it out, even after Pro is active again.
	 */
	#[DataProvider( 'left_out_ways' )]
	public function testAStepAWayBackLeftOutIsTakenBackByAFurtherWayBackOnceItsWriterIsThere( bool $same ): void {
		list( $push, , $seq, $ids, $before ) = $this->left_out_way( $same );
		$this->every_writer();
		$again = self::revert( $push );
		self::assertSame( 1, (int) $again['counts']['planned'], 'The further way back plans the step of the category alone: ' . $again['next'] );
		$said = AB_MCP_Transfer::go_on( (int) $again['run_id'] );
		self::assertSame( array( $seq['term'] => 'done' ), self::ends( (int) $again['run_id'] ), 'The further way back takes the category back, and nothing else.' );
		$unchanged = static fn( array $rows ): array => array_map( static fn( array $row ): array => array_diff_key( $row, array_flip( array( 'post_modified', 'post_modified_gmt' ) ) ), $rows );
		$rows      = self::rows_a( $ids );
		self::assertSame( $before['term'], $rows['term'], 'The category is back as before the run.' );
		self::assertSame( $unchanged( $before['post'] ), $unchanged( $rows['post'] ), 'The post stays as before the run.' );
		self::assertSame( 'closed_reverted', AB_MCP_Sync_Run::get( (int) $again['run_id'] )['state'], 'A way back that left nothing out closes as reverted.' );
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_message() : '' );
		self::assertStringStartsWith( 'Taken back', $said );
	}

	/**
	 * Prüft: (T4-9.4, H1 of the Codex round on 4.1) as T4-9.2, the way back
	 * of the same run leaves the step of the category out as it begins; then
	 * the writer of term is there again before its end (the licence renewed
	 * between the beginning and the end), and the way back is gone on with
	 * on the page until it is closed. The steps left out are those fixed as
	 * it began: the run closes with findings, not as reverted; the page and
	 * the tool say no «Taken back» and name the step of the category as
	 * open, with the way on; the category stays as the run wrote it.
	 * Sonst: a licence renewed during the way back of the same run would
	 * close it as taken back while the category stays on the site as the
	 * run wrote it.
	 */
	public function testAWayBackOfTheSameRunStillNamesTheStepItLeftOutWhenItsWriterComesBackBeforeItsEnd(): void {
		list( $push, $back, $seq, $ids, $before, $written, $said ) = $this->left_out_way( true, true );
		self::assertSame( $push, $back, 'The same run (the setup).' );
		self::left_open( $push, $back, $seq, $ids, $before, $written, $said );
	}

	/**
	 * Prüft: (T4-9.5, H1 of the Codex round on 4.1) the run of T4-9.2,
	 * still open, the kind term without a writer; its way back in the same
	 * run over steps names the step of the post alone, plans that step and
	 * leaves nothing out. Gone on with on the page until it is closed: the
	 * post is back, the category, which the call did not name, stays as the
	 * run wrote it and is named as left out nowhere; the run closes as
	 * reverted, as such a way back over steps does with every writer, and
	 * the page says «Taken back».
	 * Sonst: a way back over steps would name a step it was never asked to
	 * take back as left out, and close with findings.
	 */
	public function testAWayBackOfTheSameRunOverStepsNamesNoStepItWasNotAskedForAsLeftOut(): void {
		list( $push, $ids, $before, $written, $seq ) = self::post_and_term( false );
		$this->without_term();
		$args    = array(
			'action' => 'plan',
			'run_id' => $push,
			'steps'  => array( $seq['post'] ),
		);
		$preview = self::gated( 'wp_site_revert', $args );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_code() . ': ' . $preview->get_error_message() : '' );
		$begun = self::gated( 'wp_site_revert', $args + array( 'confirm_token' => $preview['confirm_token'] ) );
		self::assertIsArray( $begun, is_wp_error( $begun ) ? $begun->get_error_code() . ': ' . $begun->get_error_message() : '' );
		self::assertSame( array( true, $push, 1 ), array( $begun['same_run'], (int) $begun['run_id'], (int) $begun['counts']['planned'] ), 'The way back over the step of the post plans that step alone, in the same run (the setup): ' . $begun['next'] );
		self::assertStringNotContainsString( 'The plan left', $begun['next'], 'The plan leaves no step out: the call names the post alone (the setup).' );
		$said = AB_MCP_Transfer::go_on( $push );
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_code() . ': ' . $said->get_error_message() : '' );
		self::assertSame( array( $seq['post'] => 'done' ), self::ends( $push ), 'The step of the post went back; no step took the category back.' );
		$unchanged = static fn( array $rows ): array => array_map( static fn( array $row ): array => array_diff_key( $row, array_flip( array( 'post_modified', 'post_modified_gmt' ) ) ), $rows );
		$rows      = self::rows_a( $ids );
		self::assertSame( $unchanged( $before['post'] ), $unchanged( $rows['post'] ), 'The post is back as before the run.' );
		self::assertSame( $written['term'], $rows['term'], 'The category stays as the run wrote it: the call did not name it.' );
		$closed = AB_MCP_Sync_Run::get( $push );
		$note   = ( new ReflectionMethod( AB_MCP_Sync_Engine::class, 'closed_note' ) )->invoke( null, $closed );
		self::assertSame( 'closed_reverted', $closed['state'], 'A way back over steps that took back every step it was asked for closes as reverted; the category it was not asked for is not left out of it. The page said: «' . $said . '» The tool said: «' . $note . '»' );
		self::assertSame( sprintf( 'Taken back (run %d of the way back): the pair is as it was before the run.', $push ), $said, 'The page says taken back.' );
		self::assertStringNotContainsString( 'The way back left', $note, 'The tool names no step as left out.' );
	}
}
