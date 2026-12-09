<?php
/**
 * A run of the code without its forward entrances (I4 of the seam, step
 * T4; D5 and D6 of the build sheet): what the core does where the file of
 * AB_MCP_Sync_Code_Plan or of AB_MCP_Sync_Code_Ops did not put its entrance
 * (AB_MCP_Sync_Push::admit_code(), AB_MCP_Sync_Engine::admit_code()), here
 * only (this plugin puts both as its files load). On two WordPress sites as
 * tests/integration/SyncCodeRunTest.php (B the staging site, A this
 * process), a plugin updated on B, its unit paired, its report:
 *
 * - (a) the planning: without its entrance plan() plans no run of the code
 *   and ends where a run of the contents without packages ends, with the
 *   text it has for that; no run is made. With it, the preview of the run
 *   of the code. begin() itself, with a plan of the code made before,
 *   refuses with the same text and closes the run it made at once.
 * - (b) the forward way: a run of the code planned, confirmed and checked
 *   with both entrances, then the one of the engine taken away. Its stage
 *   fails with the text the core has for a kind no step writes («No step of
 *   this version writes the kind code.», as boundary() fails a step of a
 *   kind without a writer), its swap is skipped, the run closes with
 *   findings; nothing is staged or swapped, the files of the unit stay.
 * - (c) the check of the run: as (b), its two steps done as if the entrance
 *   had run them. The check closes the run with that text as the finding of
 *   each step, no error; written() itself gives it without the entrance and
 *   the finding of the code (G3 of #155: its journal) with it.
 * - (d) with the entrance of the planning, as this plugin puts it, begin()
 *   of a run of the code makes no refusal (no ab_mcp_sync_push_packages
 *   through the action wp_error_added, its text never through the filter
 *   gettext), and the run begins as before.
 * - (e) both places empty, a new post of B goes over as with them: plan()
 *   gives the same plan (but for the resources it measures), the run checks,
 *   writes and closes as done, the post is on A (B1 of Fable-P4 after T4).
 * - (f) T8.1-7: a write step failed and the next skipped, then an entrance
 *   of the engine outside its contract given (a class with counts() alone,
 *   or a whole class whose counts() gives no bool): the check closes the
 *   run with findings, never as done (Codex round 8.1, 1).
 * - (g) T8.1-8: without the entrance of the planning, accept with a post
 *   chosen in select is refused with ab_mcp_sync_push_selection, as before
 *   the move (Codex round 8.1, 5).
 * - (h) T8.1-10: a check gone on in the stage probe, where counts() of the
 *   entrance gives no bool for the first time, closes with findings.
 * - (i) T8.1-11: a done check step whose counts() gives no bool counts as
 *   no written step, and the close is not qualified.
 * - (j) T8.1-12: two runs checked one after the other in one request keep
 *   each its own findings (none goes over, none is lost).
 * - (k) T8.1-14: without the entrance of the planning, accept of a plugin
 *   chosen in select is refused with the planning of the code that is not
 *   here as its reason (h to k: confirmation of Codex round 8.1, B1, B3).
 *
 * In (a) and (c) as well: the name of a class that is not loaded leaves the
 * place empty, and the case answers as without the entrance (B4).
 *
 * The way back without the entrance holds SyncCodeRunTest (with the place of
 * AB_MCP_Sync_Revert emptied). After each case both places hold again what
 * they held before it (C2).
 *
 * R1 open (the seam, first step): where a case here asserts that a run
 * is closed or refused because a kind has no writer or the code has no
 * entrance, it describes the state of the first step, not what must hold
 * once the licence of the plugin that registered a kind ends. What
 * follows from R1 is open: once the licence is renewed and the kind is
 * registered again, a run left standing must go on or be taken back, and
 * its backups must not expire until then.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Code;
use AB_MCP_IT_Sites;
use AB_MCP_IT_Sync_Steps;
use AB_MCP_Protected_Store;
use AB_MCP_REST_Controller;
use AB_MCP_Staging;
use AB_MCP_Sync_Anchor;
use AB_MCP_Sync_Engine;
use AB_MCP_Sync_Guard;
use AB_MCP_Sync_Import;
use AB_MCP_Sync_Pairs_Tool;
use AB_MCP_Sync_Push;
use AB_MCP_Sync_Report;
use AB_MCP_Sync_Run;
use AB_MCP_Sync_Schema;
use AB_MCP_Tool_Registry;
use AB_MCP_Tools_Staging;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;
use WP_Error;

require_once AB_MCP_DIR . 'includes/sync/class-sync-import.php';
require_once AB_MCP_DIR . 'includes/sync/class-sync-pairs-tool.php';
require_once AB_MCP_DIR . 'includes/sync/class-sync-report.php';
require_once AB_MCP_DIR . 'includes/sync/class-sync-push.php';
require_once AB_MCP_DIR . 'includes/tools/class-tools-staging.php';

final class SyncCodeWithoutEntranceTest extends TestCase {

	/** The text of the core for a kind no step writes, with the kind code (Engine check_item() and boundary()). */
	private const NONE = 'No step of this version writes the kind code.';

	/** The name of a class that is not loaded (B4). */
	private const NOT_LOADED = 'AB_MCP_Sync_Code_Not_Loaded';

	/** @var string|null DOCUMENT_ROOT before the case. */
	private $docroot_before;

	/** @var array<string,string|null> The place of each entrance before the case, by its class (C2). */
	private $places = array();

	protected function setUp(): void {
		$this->places = array(
			AB_MCP_Sync_Engine::class => self::place( AB_MCP_Sync_Engine::class ),
			AB_MCP_Sync_Push::class   => self::place( AB_MCP_Sync_Push::class ),
		);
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
		AB_MCP_IT_Code::start();
		self::pair();
	}

	protected function tearDown(): void {
		foreach ( $this->places as $class => $value ) {
			( new ReflectionProperty( $class, 'code' ) )->setValue( null, $value );
		}
		if ( null === $this->docroot_before ) {
			unset( $_SERVER['DOCUMENT_ROOT'] );
		} else {
			$_SERVER['DOCUMENT_ROOT'] = $this->docroot_before;
		}
		AB_MCP_IT_Code::clear();
		AB_MCP_Protected_Store::forget();
		AB_MCP_Sync_Guard::disarm();
		delete_option( \AB_MCP_Change_Lock::OPTION );
	}

	public static function tearDownAfterClass(): void {
		AB_MCP_IT_Sites::reset( 'a' );
		AB_MCP_IT_Sites::reset( 'b' );
		self::wipe();
		AB_MCP_Protected_Store::forget();
		AB_MCP_Sync_Schema::forget();
	}

	/* ------------------------------------------------------------ helpers */

	private static function admin(): int {
		return (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'];
	}

	private static function root(): string {
		return (string) getenv( 'AB_IT_ROOT' );
	}

	/** What the place of the entrance in this class holds (Reflection). */
	private static function place( string $class ) {
		return ( new ReflectionProperty( $class, 'code' ) )->getValue();
	}

	private static function wipe(): void {
		foreach ( glob( self::root() . '/ab-mcp-store*' ) ?: array() as $path ) {
			self::remove_tree( $path );
		}
	}

	private static function remove_tree( string $path ): void {
		if ( is_link( $path ) || is_file( $path ) ) {
			unlink( $path );
			return;
		}
		if ( ! is_dir( $path ) || 0 !== strpos( realpath( $path ), realpath( self::root() ) . '/ab-mcp-store' ) ) {
			return;
		}
		foreach ( scandir( $path ) as $entry ) {
			if ( '.' !== $entry && '..' !== $entry ) {
				self::remove_tree( $path . '/' . $entry );
			}
		}
		rmdir( $path );
	}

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

	/** A package B makes with these arguments, taken over by A over the relay (bound to the report where they name its hash): its id. */
	private static function relayed( array $export ): array {
		$package = self::b( array( array( 'op' => 'export', 'as' => 'package' ) + $export ) )['package'];
		self::assertIsArray( $package );
		self::assertArrayHasKey( 'package_id', $package, var_export( $package, true ) );
		$state = AB_MCP_Sync_Import::call(
			array(
				'package_id' => $package['package_id'],
				'manifest'   => $package['manifest'],
				'purpose'    => $export['purpose'],
			) + array_intersect_key( $export, array( 'report_hash' => true ) )
		);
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
		return array( $package['package_id'], $package );
	}

	/** One purpose of B (a series), taken over by A: the package ids. */
	private static function staged( string $purpose ): array {
		$ids    = array();
		$cursor = null;
		do {
			list( $id, $package ) = self::relayed( array( 'purpose' => $purpose ) + ( null === $cursor ? array() : array( 'cursor' => $cursor ) ) );
			$cursor               = $package['cursor'];
			$ids[]                = $id;
		} while ( null !== $cursor && count( $ids ) < 50 );
		return $ids;
	}

	/** The exports of B before removed (an account keeps three open exports at most). */
	private static function clear_b(): void {
		self::b( array( array( 'op' => 'store_cleanup', 'now' => time() + 2 * DAY_IN_SECONDS ) ) );
	}

	/** A tool through the gate of the plugin, in this process. */
	private static function gated( string $name, array $a ) {
		$r = new AB_MCP_Tool_Registry();
		AB_MCP_Tools_Staging::register( $r );
		return AB_MCP_REST_Controller::run_tool( $name, $r->get( $name ), $a );
	}

	private static function refused( $result, string $code ): string {
		self::assertInstanceOf( WP_Error::class, $result, is_array( $result ) ? (string) json_encode( $result ) : gettype( $result ) );
		self::assertSame( $code, $result->get_error_code(), $result->get_error_message() );
		return $result->get_error_message();
	}

	/** Every unit that is equal on both sites paired, the public way: proposal, then confirmation with its token. */
	private static function paired(): void {
		self::clear_b();
		$answer = AB_MCP_Sync_Pairs_Tool::call(
			array(
				'action'      => 'propose',
				'packages'    => self::staged( 'inventory' ),
				'environment' => self::staged( 'env' ),
			)
		);
		$calls  = 0;
		while ( is_array( $answer ) && false === $answer['done'] ) {
			$answer = AB_MCP_Sync_Pairs_Tool::call( array( 'action' => 'propose', 'proposal_id' => $answer['proposal_id'] ) );
			self::assertLessThan( 300, ++$calls );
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

	/** The units paired, the plugin ab-it-inaktiv of B put to 1.1.0, the report of both sites with the environment: the plan arguments for its entry. */
	private static function changed(): array {
		self::paired();
		AB_MCP_IT_Code::put( 'b', 'plugin', 'ab-it-inaktiv', '1.1.0' );
		self::clear_b();
		$answer = AB_MCP_Sync_Report::call(
			array(
				'packages'    => self::staged( 'inventory' ),
				'environment' => self::staged( 'env' ),
			)
		);
		$calls  = 0;
		while ( is_array( $answer ) && false === $answer['done'] ) {
			$answer = AB_MCP_Sync_Report::call( array( 'report_id' => $answer['report_id'] ) );
			self::assertLessThan( 300, ++$calls );
		}
		self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_message() : '' );
		$all  = $answer['entries'];
		$page = $answer;
		while ( null !== $page['cursor'] ) {
			$page = AB_MCP_Sync_Report::call( array( 'report_id' => $answer['report_id'], 'cursor' => $page['cursor'] ) );
			self::assertIsArray( $page );
			$all = array_merge( $all, $page['entries'] );
		}
		foreach ( $all as $entry ) {
			if ( 'environment' === $entry['kind'] && 'plugin' === $entry['subtype'] && 'ab-it-inaktiv' === $entry['ref'] ) {
				return array(
					'action'    => 'plan',
					'report_id' => $answer['report_id'],
					'select'    => array( (int) $entry['n'] ),
				);
			}
		}
		self::fail( 'The report names the plugin ab-it-inaktiv.' );
	}

	/** A post of B, published: its id. */
	private static function post_b( string $name ): int {
		$args = array(
			'post_type'     => 'post',
			'post_status'   => 'publish',
			'post_title'    => ucfirst( $name ),
			'post_name'     => $name,
			'post_content'  => 'Text.',
			'post_author'   => 1,
			'post_date'     => '2026-10-01 10:00:00',
			'post_date_gmt' => '2026-10-01 10:00:00',
		);
		return (int) self::b( array( array( 'op' => 'insert_post', 'args' => $args, 'as' => 'id' ) ) )['id'];
	}

	/** wp_site_diff of the inventory of B in this process, worked out to its end and paged: every entry in all. */
	private static function report(): array {
		self::clear_b();
		$answer = AB_MCP_Sync_Report::call( array( 'packages' => self::staged( 'inventory' ) ) );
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

	/** The entry of a post or page of this subtype in the report by the slug of its staging side. */
	private static function entry( array $report, string $subtype, string $name ): array {
		foreach ( $report['all'] as $entry ) {
			if ( 'post' === $entry['kind'] && $subtype === $entry['subtype'] && $name === ( $entry['staging']['identity']['post_name'] ?? null ) ) {
				return $entry;
			}
		}
		self::fail( "No entry of the post $subtype $name in the report." );
	}

	/** The arguments of a plan of these entries of the report, with the package of their objects bound to it. */
	private static function objects( array $report, array $entries ): array {
		$refs = array();
		foreach ( $entries as $entry ) {
			$refs[] = array(
				'kind' => $entry['kind'],
				'ref'  => (string) $entry['staging']['ref'],
			);
		}
		self::clear_b();
		list( $id ) = self::relayed(
			array(
				'purpose'     => 'objects',
				'report_hash' => $report['report_hash'],
				'refs'        => $refs,
			)
		);
		return array(
			'action'    => 'plan',
			'report_id' => $report['report_id'],
			'select'    => array_map( static fn( $e ) => (int) $e['n'], $entries ),
			'packages'  => array( $id ),
		);
	}

	/** A plan confirmed in this process, its check run with both entrances: the run id. */
	private static function checked( array $args ): int {
		$preview = self::gated( 'wp_site_push', $args );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_code() . ': ' . $preview->get_error_message() : '' );
		$run = self::gated( 'wp_site_push', $args + array( 'confirm_token' => $preview['confirm_token'] ) );
		self::assertIsArray( $run, is_wp_error( $run ) ? $run->get_error_code() . ': ' . $run->get_error_message() : '' );
		self::assertSame( 'open', $run['state'] );
		$run_id = (int) $run['run_id'];
		self::assertSame( 'done', self::next( $run_id )['step']['state'], 'The check of the run.' );
		return $run_id;
	}

	/** wp_site_push action=next, in this process. */
	private static function next( int $run_id ) {
		return self::gated( 'wp_site_push', array( 'action' => 'next', 'run_id' => $run_id ) );
	}

	/** wp_site_push action=next until the run is closed, each answer no error: the last answer. */
	private static function closed( int $run_id ): array {
		for ( $i = 0; $i < 8; $i++ ) {
			$answer = self::next( $run_id );
			self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_code() . ': ' . $answer->get_error_message() : '' );
			if ( in_array( $answer['state'], AB_MCP_Sync_Schema::CLOSED, true ) ) {
				return $answer;
			}
		}
		self::fail( 'The run closes.' );
	}

	/** The step of a run by its number. */
	private static function step( int $run_id, int $seq ): array {
		$step = AB_MCP_Sync_Run::step( $run_id, $seq );
		self::assertIsArray( $step );
		return $step;
	}

	/** The findings of the check of a closed run (its last step) by the number of their step. */
	private static function findings( int $run_id ): array {
		$steps = AB_MCP_Sync_Run::steps( $run_id );
		self::assertIsArray( $steps );
		$out = array();
		foreach ( end( $steps )['result']['findings'] as $finding ) {
			$out[ (int) $finding['seq'] ][] = $finding['message'];
		}
		return $out;
	}

	/** A run of a new post of B with this slug, planned, confirmed and run with both places empty up to its check (step 4, planned): the run id. */
	private static function to_check( string $name ): int {
		self::post_b( $name );
		$report = self::report();
		$args   = self::objects( $report, array( self::entry( $report, 'post', $name ) ) );
		AB_MCP_Sync_Engine::admit_code( null );
		AB_MCP_Sync_Push::admit_code( null );
		$preview = self::gated( 'wp_site_push', $args );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_code() . ': ' . $preview->get_error_message() : '' );
		$run = self::gated( 'wp_site_push', $args + array( 'confirm_token' => $preview['confirm_token'] ) );
		self::assertIsArray( $run, is_wp_error( $run ) ? $run->get_error_code() . ': ' . $run->get_error_message() : '' );
		$run_id = (int) $run['run_id'];
		for ( $i = 0; $i < 8 && 'done' !== self::step( $run_id, 3 )['state']; $i++ ) {
			$answer = self::next( $run_id );
			self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_code() . ': ' . $answer->get_error_message() : '' );
		}
		self::assertSame( array( 'check done', 'write done', 'post done', 'verify planned' ), array_map( static fn( $s ) => $s['op'] . ' ' . $s['state'], AB_MCP_Sync_Run::steps( $run_id ) ), 'The run up to its check.' );
		return $run_id;
	}

	/** The groups of the stage bound to a run. */
	private static function stages_of( int $run_id ): array {
		$groups = AB_MCP_Protected_Store::groups( 'stage' );
		self::assertIsArray( $groups );
		return array_values( array_filter( $groups, static fn( $g ) => (int) $g['run_id'] === $run_id ) );
	}

	/** The files of the plugin ab-it-inaktiv of A by their SHA-256. */
	private static function live_bytes(): array {
		$out  = array();
		$path = AB_MCP_IT_Code::path( 'a', 'plugin', 'ab-it-inaktiv' );
		$it   = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $path, \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $file ) {
			$out[ substr( $file->getPathname(), strlen( $path ) ) ] = hash_file( 'sha256', $file->getPathname() );
		}
		ksort( $out );
		return $out;
	}

	/* -------------------------------------------------------------- cases */

	/**
	 * Prüft: (a) without the entrance of the planning a selection of a unit
	 * is no plan of the code: plan() ends at the text of a run of the
	 * contents without packages, and no run is made; with it, the preview of
	 * the run of the code with its unit. begin(), with a plan of the code
	 * made with the entrance, refuses without it with the same text and
	 * closes the run it made at once, nothing staged. The name of a class
	 * that is not loaded leaves the place empty, and the planning refuses
	 * as without the entrance (B4).
	 * Sonst: the core plans or begins a run of the code past its one
	 * entrance (D5), a run is left open without it, or a name the place
	 * cannot call takes it.
	 */
	public function testWithoutTheEntranceOfThePlanningNoRunOfTheCodeIsPlannedOrBegun(): void {
		$args = self::changed();
		AB_MCP_Sync_Push::admit_code( null );
		try {
			$answer = self::gated( 'wp_site_push', $args );
		} finally {
			AB_MCP_Sync_Push::admit_code( 'AB_MCP_Sync_Code_Plan' );
		}
		$says = self::refused( $answer, 'ab_mcp_sync_push_packages' );
		self::assertStringStartsWith( 'A run writes from packages of objects of the staging site: pass packages', $says, 'The text of a run of the contents without packages.' );
		self::assertNull( AB_MCP_Sync_Run::open_run(), 'No run.' );
		self::assertFalse( class_exists( self::NOT_LOADED ) );
		AB_MCP_Sync_Push::admit_code( self::NOT_LOADED );
		try {
			$place  = self::place( AB_MCP_Sync_Push::class );
			$answer = self::gated( 'wp_site_push', $args );
		} finally {
			AB_MCP_Sync_Push::admit_code( 'AB_MCP_Sync_Code_Plan' );
		}
		self::assertNull( $place, 'A name that is not loaded leaves the place empty (B4).' );
		self::assertSame( $says, self::refused( $answer, 'ab_mcp_sync_push_packages' ), 'The planning refuses as without the entrance.' );
		self::assertNull( AB_MCP_Sync_Run::open_run(), 'No run.' );
		$preview = self::gated( 'wp_site_push', $args );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_code() . ': ' . $preview->get_error_message() : '' );
		self::assertSame( array( 'ab-it-inaktiv' ), array_column( $preview['preview']['units'], 'ref' ), 'With the entrance: the run of the code.' );
		$plan = AB_MCP_Sync_Push::plan( $args );
		self::assertIsArray( $plan, is_wp_error( $plan ) ? $plan->get_error_message() : '' );
		self::assertArrayHasKey( 'code', $plan );
		$begin = new ReflectionMethod( AB_MCP_Sync_Push::class, 'begin' );
		AB_MCP_Sync_Push::admit_code( null );
		try {
			$begun = $begin->invoke( null, $plan );
		} finally {
			AB_MCP_Sync_Push::admit_code( 'AB_MCP_Sync_Code_Plan' );
		}
		$says = self::refused( $begun, 'ab_mcp_sync_push_packages' );
		self::assertStringStartsWith( 'A run writes from packages of objects of the staging site: pass packages', $says );
		self::assertSame( 1, preg_match( '/Run ([1-9][0-9]*) was made for this plan and closed again as aborted at once: nothing was staged or written\./', $says, $made ), $says );
		self::assertSame( 'closed_aborted', AB_MCP_Sync_Run::get( (int) $made[1] )['state'], 'The run made is closed again at once.' );
		self::assertNull( AB_MCP_Sync_Run::open_run(), 'The site is free.' );
		self::assertSame( array(), self::stages_of( (int) $made[1] ), 'Nothing staged.' );
	}

	/**
	 * Prüft: (b) without the forward entrance of the engine the stage of a
	 * run of the code fails with the text the core has for a kind no step
	 * writes, the answer names the way on, its swap is skipped, and the run
	 * closes with that finding; nothing is staged, the files of the unit stay
	 * as they were.
	 * Sonst: the core runs a step of the code past its one entrance (D5), or
	 * a run of the code ends with an error because its class is missing (1a
	 * 2.5 way 4).
	 */
	public function testWithoutTheForwardEntranceAStepOfTheCodeFailsAndNothingIsStagedOrSwapped(): void {
		$run_id = self::checked( self::changed() );
		$before = self::live_bytes();
		AB_MCP_Sync_Engine::admit_code( null );
		try {
			$failed = self::next( $run_id );
			$closed = self::closed( $run_id );
		} finally {
			AB_MCP_Sync_Engine::admit_code( 'AB_MCP_Sync_Code_Ops' );
		}
		self::assertIsArray( $failed, is_wp_error( $failed ) ? $failed->get_error_code() . ': ' . $failed->get_error_message() : '' );
		self::assertSame( array( 2, 'failed', 'Not written: ' . self::NONE ), array( $failed['step']['seq'], $failed['step']['state'], $failed['step']['result']['message'] ) );
		self::assertStringContainsString( 'The run goes on with the next step (action=next).', $failed['next'], 'With the way.' );
		self::assertNull( self::step( $run_id, 2 )['parts'], 'No journal of a stage.' );
		self::assertSame( array( 'skipped', 'Skipped: waits for step 2, which is failed.' ), array( self::step( $run_id, 3 )['state'], self::step( $run_id, 3 )['result']['message'] ), 'The swap never runs.' );
		self::assertSame( 'closed_findings', $closed['state'] );
		self::assertSame( array( 'Step 2 is failed. Not written: ' . self::NONE ), self::findings( $run_id )[2] );
		self::assertSame( array(), self::stages_of( $run_id ), 'Nothing staged.' );
		self::assertSame( $before, self::live_bytes(), 'Nothing swapped.' );
		self::assertSame( '1.0.0', AB_MCP_IT_Code::fassung( 'a', 'plugin', 'ab-it-inaktiv' ) );
	}

	/**
	 * Prüft: (c) the check of a run of the code without the forward entrance
	 * (its two steps done as if the entrance had run them, as
	 * SyncCodeRunTest sets a step): the run closes with the text the core has
	 * for a kind no step writes as the finding of each step, no error.
	 * written() itself (the check closes over it): that finding without the
	 * entrance, the finding of the code (G3) with it. The name of a class
	 * that is not loaded leaves the place empty, and written() answers as
	 * without the entrance (B4).
	 * Sonst: the check of a run asks the code past its one entrance (D5),
	 * ends with an error where it is not loaded, or a name the place cannot
	 * call takes it.
	 */
	public function testWithoutTheForwardEntranceTheCheckNamesTheStepsOfTheCodeAsFindings(): void {
		$run_id = self::checked( self::changed() );
		foreach ( array( 2, 3 ) as $seq ) {
			self::assertTrue( AB_MCP_Sync_Run::update_step( $run_id, $seq, array( 'state' => 'done' ), 'planned' ) );
		}
		$written = new ReflectionMethod( AB_MCP_Sync_Engine::class, 'written' );
		$run     = AB_MCP_Sync_Run::get( $run_id );
		$two     = self::step( $run_id, 2 );
		self::assertStringStartsWith( 'Step 2 swapped the plugin ab-it-inaktiv, but its journal does not read back as the swap wrote it', $written->invoke( null, $run, $two, array(), array(), null )[1]['message'] ?? '', 'With the entrance: the finding of the code for a step done without the journal of a swap (G3 of #155), not the text of the core.' );
		self::assertFalse( class_exists( self::NOT_LOADED ) );
		AB_MCP_Sync_Engine::admit_code( self::NOT_LOADED );
		try {
			$place = self::place( AB_MCP_Sync_Engine::class );
			$wrong = $written->invoke( null, $run, $two, array(), array(), null );
		} finally {
			AB_MCP_Sync_Engine::admit_code( 'AB_MCP_Sync_Code_Ops' );
		}
		self::assertNull( $place, 'A name that is not loaded leaves the place empty (B4).' );
		self::assertSame( array( 0, array( 'seq' => 2, 'message' => self::NONE ) ), $wrong, 'written() answers as without the entrance.' );
		AB_MCP_Sync_Engine::admit_code( null );
		try {
			$direct = $written->invoke( null, $run, $two, array(), array(), null );
			$closed = self::closed( $run_id );
		} finally {
			AB_MCP_Sync_Engine::admit_code( 'AB_MCP_Sync_Code_Ops' );
		}
		self::assertSame( array( 0, array( 'seq' => 2, 'message' => self::NONE ) ), $direct, 'A finding, no error.' );
		self::assertSame( 'closed_findings', $closed['state'] );
		$found = self::findings( $run_id );
		self::assertSame( array( array( self::NONE ), array( self::NONE ) ), array( $found[2] ?? null, $found[3] ?? null ) );
	}

	/**
	 * Prüft: (d) with the entrance of the planning (as this plugin puts it)
	 * begin() of a run of the code makes no refusal: no WP_Error
	 * ab_mcp_sync_push_packages through the action wp_error_added, the text
	 * of packages_refusal() never through the filter gettext; the run
	 * begins and its check runs as before. The refusal is made only without
	 * the entrance (a).
	 * Sonst: every run of the code that begins makes and drops a refusal,
	 * with the hooks of WordPress on it (the lead on 7ae8e08, Nachtrag 2).
	 */
	public function testWithTheEntranceOfThePlanningARunOfTheCodeBeginsWithoutMakingTheRefusal(): void {
		$args    = self::changed();
		$preview = self::gated( 'wp_site_push', $args );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_code() . ': ' . $preview->get_error_message() : '' );
		$made  = array();
		$said  = array();
		$added = static function ( $code ) use ( &$made ) {
			$made[] = (string) $code;
		};
		$text  = static function ( $translation, $text ) use ( &$said ) {
			$said[] = (string) $text;
			return $translation;
		};
		add_action( 'wp_error_added', $added );
		add_filter( 'gettext', $text, 10, 2 );
		try {
			$run = self::gated( 'wp_site_push', $args + array( 'confirm_token' => $preview['confirm_token'] ) );
		} finally {
			remove_action( 'wp_error_added', $added );
			remove_filter( 'gettext', $text, 10 );
		}
		self::assertIsArray( $run, is_wp_error( $run ) ? $run->get_error_code() . ': ' . $run->get_error_message() : '' );
		self::assertSame( 'open', $run['state'], 'The run begins.' );
		self::assertNotContains( 'ab_mcp_sync_push_packages', $made, 'No refusal of the packages is made.' );
		self::assertSame( array(), preg_grep( '/^A run writes from packages of objects of the staging site/', $said ), 'Its text is never asked for.' );
		self::assertSame( 'done', self::next( (int) $run['run_id'] )['step']['state'], 'The check of the run, as before.' );
	}

	/**
	 * Prüft: (e) with both places empty a new post of B goes over as with
	 * them (B1 of Fable-P4 after T4): plan() gives the same plan, but for the
	 * resources it measures at each call; the run checks, writes, empties the
	 * caches and closes as done without a finding, and the post is on A as on
	 * B. Without the entrance a plan without the key code is a run of the
	 * contents (code_item()), which the core runs as before.
	 * Sonst: without the plugin of the code no run of the contents goes,
	 * which after the move is the ordinary case of Free.
	 */
	public function testWithBothPlacesEmptyANewPostGoesOverAsWithThem(): void {
		self::paired();
		self::post_b( 'tips' );
		$report = self::report();
		$args   = self::objects( $report, array( self::entry( $report, 'post', 'tips' ) ) );
		$with   = AB_MCP_Sync_Push::plan( $args );
		self::assertIsArray( $with, is_wp_error( $with ) ? $with->get_error_code() . ': ' . $with->get_error_message() : '' );
		AB_MCP_Sync_Engine::admit_code( null );
		AB_MCP_Sync_Push::admit_code( null );
		try {
			$without = AB_MCP_Sync_Push::plan( $args );
			$preview = self::gated( 'wp_site_push', $args );
			self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_code() . ': ' . $preview->get_error_message() : '' );
			$run = self::gated( 'wp_site_push', $args + array( 'confirm_token' => $preview['confirm_token'] ) );
			self::assertIsArray( $run, is_wp_error( $run ) ? $run->get_error_code() . ': ' . $run->get_error_message() : '' );
			$closed = self::closed( (int) $run['run_id'] );
		} finally {
			AB_MCP_Sync_Engine::admit_code( 'AB_MCP_Sync_Code_Ops' );
			AB_MCP_Sync_Push::admit_code( 'AB_MCP_Sync_Code_Plan' );
		}
		self::assertIsArray( $without, is_wp_error( $without ) ? $without->get_error_code() . ': ' . $without->get_error_message() : '' );
		// The free space and the time of the machine, measured at each call.
		unset( $with['resources'], $without['resources'] );
		self::assertSame( $with, $without, 'The plan as with both places.' );
		self::assertSame( 'closed_done', $closed['state'], (string) json_encode( $closed ) );
		$steps = AB_MCP_Sync_Run::steps( (int) $run['run_id'] );
		self::assertIsArray( $steps );
		self::assertSame( array( 'check done', 'write done', 'post done', 'verify done' ), array_map( static fn( $s ) => $s['op'] . ' ' . $s['state'], $steps ) );
		self::assertSame( array(), self::findings( (int) $run['run_id'] ), 'The check finds nothing.' );
		$on_a = AB_MCP_IT_Sites::rows(
			'a',
			'posts',
			array(
				'post_name' => 'tips',
				'post_type' => 'post',
			)
		);
		self::assertCount( 1, $on_a );
		self::assertSame( array( 'Tips', 'Text.', 'publish' ), array( $on_a[0]['post_title'], $on_a[0]['post_content'], $on_a[0]['post_status'] ), 'The post on A as on B.' );
	}

	/** The entrances of the engine outside its contract that T8.1-7 gives. */
	public static function outside(): array {
		return array(
			'a class with counts() alone'            => array( SyncCodeTrialCountsAlone::class ),
			'a whole class, counts() gives no bool' => array( SyncCodeTrialCountsNoBool::class ),
		);
	}

	/**
	 * Prüft: (f) T8.1-7. A run of two new posts of B, planned and confirmed
	 * with both places empty, its check step done; then its first write step
	 * failed and the second skipped (as a stage and the swap after it), and
	 * admit_code() of the engine given a class outside its contract: one with
	 * counts() alone (no item(), run(), finding()), or a whole class whose
	 * counts() gives no bool. The check closes the run with findings, and both
	 * steps are among them.
	 * Sonst: the engine takes a class its reader cannot call whole, or reads
	 * an answer of counts() that is no bool as no step to check, and a run
	 * with a failed and a skipped step closes as done (Codex round 8.1, 1).
	 */
	#[DataProvider( 'outside' )]
	public function testAFailedAndASkippedStepAreFindingsWithAnEntranceOfTheEngineOutsideItsContract( string $class ): void {
		self::paired();
		self::post_b( 'first' );
		self::post_b( 'second' );
		$report = self::report();
		$args   = self::objects( $report, array( self::entry( $report, 'post', 'first' ), self::entry( $report, 'post', 'second' ) ) );
		AB_MCP_Sync_Engine::admit_code( null );
		AB_MCP_Sync_Push::admit_code( null );
		$preview = self::gated( 'wp_site_push', $args );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_code() . ': ' . $preview->get_error_message() : '' );
		$run = self::gated( 'wp_site_push', $args + array( 'confirm_token' => $preview['confirm_token'] ) );
		self::assertIsArray( $run, is_wp_error( $run ) ? $run->get_error_code() . ': ' . $run->get_error_message() : '' );
		$run_id = (int) $run['run_id'];
		self::assertSame( 'done', self::next( $run_id )['step']['state'], 'The check of the run.' );
		self::assertTrue( AB_MCP_Sync_Run::update_step( $run_id, 2, array( 'state' => 'failed', 'result' => array( 'message' => 'Not written.' ) ), 'planned' ) );
		self::assertTrue( AB_MCP_Sync_Run::update_step( $run_id, 3, array( 'state' => 'skipped', 'result' => array( 'message' => 'Skipped: waits for step 2, which is failed.' ) ), 'planned' ) );
		AB_MCP_Sync_Engine::admit_code( $class );
		$closed = self::closed( $run_id );
		self::assertSame( 'closed_findings', $closed['state'], 'The run with a failed and a skipped step closes with findings.' );
		$found = self::findings( $run_id );
		self::assertTrue( isset( $found[2], $found[3] ), 'The failed and the skipped step are findings: ' . (string) json_encode( $found ) );
	}

	/**
	 * Prüft: (g) T8.1-8. Without the entrance of the planning, a plan of a new
	 * post of B with the same entry in select and in accept is refused with
	 * ab_mcp_sync_push_selection and the text it had before the move (accept
	 * names entries, but the selection names no plugin and no theme); no run
	 * is made.
	 * Sonst: accept, which releases the swap of a unit of code, is dropped
	 * without a word where the planning of the code is not here, and the run
	 * of the contents is planned as if it were not given (Codex round 8.1, 5).
	 */
	public function testWithoutTheEntranceOfThePlanningAcceptIsRefusedAsBeforeTheMove(): void {
		self::paired();
		self::post_b( 'tips' );
		$report = self::report();
		$entry  = self::entry( $report, 'post', 'tips' );
		$args   = self::objects( $report, array( $entry ) );
		AB_MCP_Sync_Engine::admit_code( null );
		AB_MCP_Sync_Push::admit_code( null );
		$refused = AB_MCP_Sync_Push::plan( $args + array( 'accept' => array( (int) $entry['n'] ) ) );
		self::assertStringContainsString( 'accept names entries, but the selection names no plugin and no theme', self::refused( $refused, 'ab_mcp_sync_push_selection' ) );
		self::assertNull( AB_MCP_Sync_Run::open_run(), 'No run is made.' );
	}

	/** The findings each step of a run of one post gets where counts() gives no bool for every step: the text of the core, once. */
	private const EACH = array(
		1 => array( self::NONE ),
		2 => array( self::NONE ),
		3 => array( self::NONE ),
		4 => array( self::NONE ),
	);

	/**
	 * Prüft: (h) T8.1-10. A run of a new post of B, planned, confirmed and
	 * written with both places empty; its check gone on in a later call in
	 * the stage probe (the result as a call that stopped there saves it: the
	 * hashes and the sample checked, no finding), and only then admit_code()
	 * of the engine given a whole class whose counts() gives no bool. The
	 * check closes the run with findings: each step once, with the text of
	 * the core, and nothing else.
	 * Sonst: an answer of counts() that is no bool is a finding only in the
	 * stage hashes, and a check gone on in a later stage closes as done
	 * (confirmation of Codex round 8.1, B1, HOCH).
	 */
	public function testACheckGoneOnInTheStageProbeNamesAnAnswerOfCountsThatIsNoBoolAsFindings(): void {
		self::paired();
		$run_id = self::to_check( 'first' );
		$saved  = array(
			'stage'    => 'probe',
			'cursor'   => 1,
			'findings' => array(),
			'written'  => 1,
			'writes'   => 1,
			'sample'   => null,
			'probe'    => null,
		);
		self::assertTrue( AB_MCP_Sync_Run::update_step( $run_id, 4, array( 'result' => $saved ), 'planned' ) );
		AB_MCP_Sync_Engine::admit_code( SyncCodeTrialCountsNoBool::class );
		$closed = self::closed( $run_id );
		self::assertSame( 'closed_findings', $closed['state'], 'A check gone on in the stage probe names the answer of counts() that is no bool.' );
		self::assertSame( self::EACH, self::findings( $run_id ), 'Each step once, with the text of the core.' );
	}

	/**
	 * Prüft: (i) T8.1-11. A run of a new post of B up to its check with both
	 * places empty, then admit_code() of the engine given a whole class whose
	 * counts() gives no bool for the check step (done) and false for every
	 * other step. The check names the check step as a finding, counts it
	 * neither as a written step nor as written, and the run closes with
	 * findings and not qualified (no forward_closed_at).
	 * Sonst: an answer of counts() that is no bool takes a done check step
	 * as a written step, and a run that wrote nothing counted closes
	 * qualified, which the retention of its backups reads (confirmation of
	 * Codex round 8.1, B1, MITTEL).
	 */
	public function testADoneCheckStepWhoseCountsGivesNoBoolIsNoWrittenStepAndTheCloseIsNotQualified(): void {
		self::paired();
		$run_id = self::to_check( 'first' );
		AB_MCP_Sync_Engine::admit_code( SyncCodeTrialCountsCheck::class );
		$closed = self::closed( $run_id );
		$steps  = AB_MCP_Sync_Run::steps( $run_id );
		self::assertIsArray( $steps );
		$check = end( $steps )['result'];
		self::assertSame( array( 0, 0, 0 ), array( (int) $check['written'], (int) $check['writes'], (int) AB_MCP_Sync_Run::get( $run_id )['forward_closed_at'] ), 'The check step counts as no written step, and the close is not qualified.' );
		self::assertSame( 'closed_findings', $closed['state'] );
		self::assertSame( array( 1 => array( self::NONE ) ), self::findings( $run_id ), 'The check step is the finding.' );
	}

	/**
	 * Prüft: (j) T8.1-12. In one request two runs of a new post of B, one
	 * after the other: the first checked with admit_code() of the engine
	 * given a whole class whose counts() gives no bool, the second with both
	 * places empty. The second closes as done without a finding, the first
	 * with each of its steps as a finding, and its findings stay as its check
	 * closed it.
	 * Sonst: a finding of an answer of counts() kept beyond the check of its
	 * run goes over into the check of the next run, or one is lost (the
	 * Steuerung 09.12. 06:36, lesson (d); confirmation of Codex round 8.1, A).
	 */
	public function testTwoRunsCheckedOneAfterTheOtherInOneRequestKeepEachItsOwnFindings(): void {
		self::paired();
		$first = self::to_check( 'first' );
		AB_MCP_Sync_Engine::admit_code( SyncCodeTrialCountsNoBool::class );
		$closed_first  = self::closed( $first );
		$found_first   = self::findings( $first );
		$second        = self::to_check( 'second' );
		$closed_second = self::closed( $second );
		self::assertSame( array( 'closed_done', array() ), array( $closed_second['state'], self::findings( $second ) ), 'The second run closes as done: no finding of the first goes over.' );
		self::assertSame( array( 'closed_findings', self::EACH ), array( $closed_first['state'], $found_first ), 'The first run closes with each of its steps as a finding.' );
		self::assertSame( $found_first, self::findings( $first ), 'The findings of the first run stay as its check closed it: none is lost.' );
	}

	/**
	 * Prüft: (k) T8.1-14. Without the entrance of the planning, a plan of
	 * the plugin ab-it-inaktiv (changed on B) with its entry in select and in
	 * accept is refused with ab_mcp_sync_push_selection, and the refusal
	 * names the planning of the code that is not here and the way to it,
	 * not a selection without a plugin; no run is made.
	 * Sonst: who chooses a plugin in Free alone and releases its swap reads
	 * that the selection names no plugin and no theme (BA8 G11 (f); the
	 * Steuerung 09.12. 06:36, (a); confirmation of Codex round 8.1, B3).
	 */
	public function testWithoutTheEntranceOfThePlanningAcceptOfAPluginNamesThePlanningOfTheCodeThatIsNotHere(): void {
		$args = self::changed();
		AB_MCP_Sync_Push::admit_code( null );
		$says = self::refused( AB_MCP_Sync_Push::plan( $args + array( 'accept' => $args['select'] ) ), 'ab_mcp_sync_push_selection' );
		self::assertStringStartsWith( 'accept names entries and select names a plugin or a theme, but this installation of AlphaBridge plans no run of plugins or themes (its planning of the code is not loaded)', $says, 'The reason is the planning of the code that is not here.' );
		self::assertStringContainsString( 'Renew the licence or activate AlphaBridge Pro', $says, 'With the way to it.' );
		self::assertNull( AB_MCP_Sync_Run::open_run(), 'No run is made.' );
	}
}

/** T8.1-7: a class with counts() alone, which gives no answer. */
final class SyncCodeTrialCountsAlone {
	public static function counts( array $run, array $step ) {
	}
}

/** T8.1-7: a class with the four methods of the engine, whose counts() gives no bool. */
final class SyncCodeTrialCountsNoBool {
	public static function item( array $plan, $seq ) {
		return null;
	}

	public static function counts( array $run, array $step ) {
		return null;
	}

	public static function run( array $run, array $step, $unit ) {
		return new WP_Error( 'trial', 'trial' );
	}

	public static function finding( array $one, $unit, $until ) {
		return null;
	}
}

/** T8.1-11: a class with the four methods of the engine whose counts() gives no bool for a check step and false for every other step. */
final class SyncCodeTrialCountsCheck {
	public static function item( array $plan, $seq ) {
		return null;
	}

	public static function counts( array $run, array $step ) {
		return 'check' === $step['op'] ? null : false;
	}

	public static function run( array $run, array $step, $unit ) {
		return new WP_Error( 'trial', 'trial' );
	}

	public static function finding( array $one, $unit, $until ) {
		return null;
	}
}
