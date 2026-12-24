<?php
/**
 * The entrances of the engine and of the planning without the code or
 * outside their contract, in Free alone (Behebung 8.1): what the core does
 * where no class of the code took the place of AB_MCP_Sync_Engine::admit_code()
 * or AB_MCP_Sync_Push::admit_code(), or a class outside the contract did. On
 * two WordPress sites (B the staging site, A this process), a new post or a
 * plugin updated on B, its report. The cases of a run of the code with its
 * entrances (a) to (e) went with the classes of the code.
 *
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
 * - (l) T10-P4-1 (Z8b branch 10, P4): with no entrance of the open swaps,
 *   wp_staging_status and the block of the page «Staging» name each open
 *   swap Free reads itself, where its versions are and the way by hand, and
 *   read only.
 * - (m) T10-P4-3 and T10-P4-4 (the fix after the Codex round at the end of
 *   branch 10): a mark left open in an earlier own store is still named,
 *   once; a target in a folder that does not read is never named empty.
 *
 * After each case both places hold again what they held before it (C2).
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

use AB_MCP_Confirm_Token;
use AB_MCP_IT_Code;
use AB_MCP_IT_Sites;
use AB_MCP_IT_Sync_Steps;
use AB_MCP_Protected_Store;
use AB_MCP_REST_Controller;
use AB_MCP_Staging;
use AB_MCP_Sync_Anchor;
use AB_MCP_Sync_Canon;
use AB_MCP_Sync_Engine;
use AB_MCP_Sync_Guard;
use AB_MCP_Sync_Import;
use AB_MCP_Sync_Pairs;
use AB_MCP_Sync_Pairs_Tool;
use AB_MCP_Sync_Push;
use AB_MCP_Sync_Report;
use AB_MCP_Sync_Revert;
use AB_MCP_Sync_Run;
use AB_MCP_Sync_Schema;
use AB_MCP_Tool_Registry;
use AB_MCP_Tools_Staging;
use AB_MCP_Transfer;
use AB_MCP_Transfer_View;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;
use WP_Error;

require_once AB_MCP_DIR . 'includes/sync/class-sync-import.php';
require_once AB_MCP_DIR . 'includes/sync/class-sync-pairs-tool.php';
require_once AB_MCP_DIR . 'includes/sync/class-sync-report.php';
require_once AB_MCP_DIR . 'includes/sync/class-sync-push.php';
require_once AB_MCP_DIR . 'includes/sync/class-sync-revert.php';
require_once AB_MCP_DIR . 'includes/tools/class-tools-staging.php';
require_once AB_MCP_DIR . 'includes/class-transfer.php';
require_once AB_MCP_DIR . 'includes/class-transfer-view.php';

final class SyncCodeWithoutEntranceTest extends TestCase {

	/** The text of the core for a kind no step writes, with the kind code (Engine check_item() and boundary()). */
	private const NONE = 'No step of this version writes the kind code.';

	/** @var string|null DOCUMENT_ROOT before the case. */
	private $docroot_before;

	/** @var array<string,string|null> The place of each entrance before the case, by its class (C2). */
	private $places = array();

	/** @var array|null The place of the entrance of the way back before the case (C2). */
	private $way_back = null;

	protected function setUp(): void {
		$this->places   = array(
			AB_MCP_Sync_Engine::class => self::place( AB_MCP_Sync_Engine::class ),
			AB_MCP_Sync_Push::class   => self::place( AB_MCP_Sync_Push::class ),
		);
		$this->way_back = ( new ReflectionProperty( AB_MCP_Sync_Revert::class, 'entrance' ) )->getValue();
		( new ReflectionProperty( AB_MCP_Sync_Revert::class, 'entrance' ) )->setValue( null, null );
		AB_MCP_Sync_Run::$clock = static function () {
			return self::$at ?? time();
		};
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
		( new ReflectionProperty( AB_MCP_Sync_Revert::class, 'entrance' ) )->setValue( null, $this->way_back );
		AB_MCP_Sync_Run::$clock         = null;
		self::$at                       = null;
		SyncCodeTrialWayBack::$checked = null;
		SyncCodeTrialWayBack::$backup  = null;
		SyncCodeTrialWayBack::$asked   = array();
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

	/**
	 * A tool through the gate of the plugin, in this process; Pro from the
	 * first call of wp_site_push or wp_site_revert on (AB_MCP_IT_Edition).
	 */
	private static function gated( string $name, array $a ) {
		\AB_MCP_IT_Edition::pro_for( $name );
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

	/**
	 * The units paired, the plugin ab-it-inaktiv of B put to 1.1.0 (and, with
	 * $here, what it does on A after the pairing), the report of both sites
	 * with the environment: the plan arguments for its entry, the entry in
	 * $entry.
	 */
	private static function changed( ?callable $here = null, ?array &$entry = null ): array {
		self::paired();
		if ( null !== $here ) {
			$here();
		}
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
		foreach ( $all as $one ) {
			if ( 'environment' === $one['kind'] && 'plugin' === $one['subtype'] && 'ab-it-inaktiv' === $one['ref'] ) {
				$entry = $one;
				return array(
					'action'    => 'plan',
					'report_id' => $answer['report_id'],
					'select'    => array( (int) $one['n'] ),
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
			self::assertSame( 'wrong', $finding['class'] ?? null, 'None of these is only not checked: ' . $finding['message'] );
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

	/* -------------------------------------------------------------- cases */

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
		\AB_MCP_IT_Edition::pro();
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
		\AB_MCP_IT_Edition::pro();
		$says = self::refused( AB_MCP_Sync_Push::plan( $args + array( 'accept' => $args['select'] ) ), 'ab_mcp_sync_push_selection' );
		self::assertStringStartsWith( 'accept names entries and select names a plugin, a theme or a file of the site, but this installation of AlphaBridge plans no run of the code (its planning of the code is not loaded, or it plans no files of the site)', $says, 'The reason is the planning of the code that is not here.' );
		self::assertStringContainsString( 'Renew the licence or activate AlphaBridge Pro', $says, 'With the way to it.' );
		self::assertNull( AB_MCP_Sync_Run::open_run(), 'No run is made.' );
	}

	/**
	 * Prüft: Z8b limit 13 (Free). A plugin that writes into its own folder
	 * here (a log) and is updated on staging is in conflict: the report
	 * offers the choice (choose). Chosen with staging_wins, the plan of the
	 * code holds the hash of its files here as read when the plan is made
	 * (code_chosen; never a step of the contents: SyncRunTest), given to of() as
	 * chosen, and the token binds it: once the plugin wrote its log again,
	 * the state of the plan is another, so the token of the preview does not
	 * confirm it.
	 * Sonst: staging_wins stands for files of this site the person never saw
	 * in a preview, and what a plugin wrote since goes over without a new
	 * choice (C3 of R4 on the order of the Free bundle).
	 */
	public function testAPluginInConflictChosenWithStagingWinsIsPlannedWithTheHashOfItsFilesHere(): void {
		$dir   = AB_MCP_IT_Code::path( 'a', 'plugin', 'ab-it-inaktiv' );
		$entry = null;
		// The report offers the choice only with the entrance of the code.
		AB_MCP_Sync_Push::admit_code( SyncCodeTrialPlan::class );
		$args  = self::changed(
			static function () use ( $dir ): void {
				file_put_contents( $dir . '/log.txt', "1\n" );
			},
			$entry
		);
		self::assertSame( array( 'conflict', 'choose', array( 'staging_wins', 'keep_live', 'leave_open' ) ), array( $entry['result'], $entry['action'], $entry['choices'] ?? null ), 'Changed on both sides since the base of its pair: a person chooses.' );
		$n     = (int) $entry['n'];
		$args += array( 'choices' => array( array( 'entry' => $n, 'choice' => 'staging_wins' ) ) );
		SyncCodeTrialPlan::$chosen = null;
		\AB_MCP_IT_Edition::pro();
		$plan = AB_MCP_Sync_Push::plan( $args );
		self::assertIsArray( $plan, is_wp_error( $plan ) ? $plan->get_error_message() : '' );
		$here = \AB_MCP_Sync_File_Manifest::unit( dirname( $dir ), 'ab-it-inaktiv', 'live', INF, true, 'plugin' )['hash'];
		self::assertIsString( $here );
		self::assertSame( array( $n => array( 'kind' => 'plugin', 'ref' => 'ab-it-inaktiv', 'hash' => $here ) ), $plan['code_chosen'] ?? null, 'The plan holds the hash of its files here.' );
		self::assertSame( $plan['code_chosen'], SyncCodeTrialPlan::$chosen, 'of() is given the same.' );
		$before = AB_MCP_Sync_Push::state( $args );
		self::assertIsString( $before );
		self::assertSame( $before, AB_MCP_Sync_Push::state( $args ), 'Nothing written here since: the same state.' );
		file_put_contents( $dir . '/log.txt', "2\n", FILE_APPEND );
		self::assertNotSame( $before, AB_MCP_Sync_Push::state( $args ), 'The plugin wrote its log again: the token of the preview no longer confirms the plan.' );
		unset( $args['choices'] );
		self::assertArrayNotHasKey( 'code_chosen', AB_MCP_Sync_Push::plan( $args ), 'Without the choice nothing is bound.' );
	}

	/**
	 * Prüft: Z8b limit 13 (Free, after Codex on F2). A call that plans
	 * anew after the gate checked the token (no plan of the gate bound in
	 * this request): where the plugin wrote into its folder between that
	 * check and the plan of the call, the plan holds a hash of its files the
	 * token did not confirm, and no run is made (ab_mcp_confirm_mismatch,
	 * with its way). The call of the gate takes the plan it bound (one
	 * planning, Prüfstelle 2 at the end of the Free bundle, 1): the run is
	 * made with the hash of the files the token confirmed, and a write
	 * after it is left to the check at the swap (P3).
	 * Sonst: staging_wins replaces files written after the preview, which
	 * no person saw nor confirmed.
	 */
	public function testAChoiceOfStagingWinsBeginsOnlyWithTheHashOfItsFilesTheTokenConfirmed(): void {
		$dir   = AB_MCP_IT_Code::path( 'a', 'plugin', 'ab-it-inaktiv' );
		$entry = null;
		// The report offers the choice only with the entrance of the code.
		AB_MCP_Sync_Push::admit_code( SyncCodeTrialPlan::class );
		$args  = self::changed(
			static function () use ( $dir ): void {
				file_put_contents( $dir . '/log.txt', "1\n" );
			},
			$entry
		);
		$args   += array( 'choices' => array( array( 'entry' => (int) $entry['n'], 'choice' => 'staging_wins' ) ) );
		$confirm = static function () use ( $args ): void {
			\AB_MCP_IT_Edition::pro();
			$state = AB_MCP_Sync_Push::state( $args );
			self::assertIsString( $state, is_wp_error( $state ) ? $state->get_error_message() : '' );
			self::assertTrue( AB_MCP_Confirm_Token::check( 'wp_site_push', $args, $state, AB_MCP_Confirm_Token::issue( 'wp_site_push', $args, $state, time() ), time() ) );
		};
		$bound = new \ReflectionProperty( AB_MCP_Sync_Push::class, 'bound' );
		$confirm();
		file_put_contents( $dir . '/log.txt', "2\n", FILE_APPEND );
		$bound->setValue( null, null );
		$answer = AB_MCP_Sync_Push::call( $args );
		self::assertSame( 'ab_mcp_confirm_mismatch', is_wp_error( $answer ) ? $answer->get_error_code() : null, 'The plugin wrote between the check of the token and the plan of the call: no run.' );
		self::assertStringContainsString( 'Leave out confirm_token in the next call for a fresh preview', $answer->get_error_message(), 'With the way: a new preview, confirmed anew.' );
		self::assertNull( AB_MCP_Sync_Run::open_run(), 'No run is made.' );
		$confirm();
		$confirmed = \AB_MCP_Sync_File_Manifest::unit( dirname( $dir ), 'ab-it-inaktiv', 'live', INF, true, 'plugin' )['hash'];
		file_put_contents( $dir . '/log.txt', "3\n", FILE_APPEND );
		$answer = AB_MCP_Sync_Push::call( $args );
		self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_message() : '' );
		self::assertTrue( $answer['created_now'] ?? null, 'The plan the gate bound: the run is made.' );
		$chosen = AB_MCP_Sync_Run::get( (int) $answer['run_id'] )['plan']['code_chosen'] ?? array();
		self::assertSame( array( $confirmed ), array_column( $chosen, 'hash' ), 'With the hash of its files the token confirmed, not the one written after.' );
	}

	/**
	 * Prüft: Z8b limit 13 (Free part of Behebung P5, 7). A plugin chosen
	 * with staging_wins that writes into its folder between the preview and
	 * the confirmation: the gate refuses the token with its own refusal
	 * (ab_mcp_sync_push_chosen_changed), the plugin and its entry by name and
	 * the way by hand (wp-admin, or plan without it), no run made; where
	 * nothing wrote, the same token makes the run.
	 * Sonst: the general refusal of a token that does not match sends the
	 * person to a fresh preview, which the plugin outruns again and again.
	 */
	public function testATokenOfAPluginThatWroteIntoItsFolderSinceThePreviewIsRefusedWithThePluginByName(): void {
		$dir   = AB_MCP_IT_Code::path( 'a', 'plugin', 'ab-it-inaktiv' );
		$entry = null;
		// The report offers the choice only with the entrance of the code.
		AB_MCP_Sync_Push::admit_code( SyncCodeTrialPlan::class );
		$args  = self::changed(
			static function () use ( $dir ): void {
				file_put_contents( $dir . '/log.txt', "1\n" );
			},
			$entry
		);
		$n     = (int) $entry['n'];
		$args += array( 'choices' => array( array( 'entry' => $n, 'choice' => 'staging_wins' ) ) );
		$preview = self::gated( 'wp_site_push', $args );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_code() . ': ' . $preview->get_error_message() : '' );
		file_put_contents( $dir . '/log.txt', "2\n", FILE_APPEND );
		$says = self::refused( self::gated( 'wp_site_push', $args + array( 'confirm_token' => $preview['confirm_token'] ) ), 'ab_mcp_sync_push_chosen_changed' );
		self::assertStringContainsString( "plugin ab-it-inaktiv (entry {$n})", $says, 'The plugin and its entry by name.' );
		self::assertStringContainsString( 'Update it in wp-admin by hand', $says, 'With the way by hand.' );
		self::assertStringContainsString( 'keep_live or leave_open for its entry', $says, 'Or without it.' );
		self::assertNull( AB_MCP_Sync_Run::open_run(), 'No run is made.' );
		$preview = self::gated( 'wp_site_push', $args );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		$run = self::gated( 'wp_site_push', $args + array( 'confirm_token' => $preview['confirm_token'] ) );
		self::assertIsArray( $run, is_wp_error( $run ) ? $run->get_error_code() . ': ' . $run->get_error_message() : '' );
		self::assertTrue( $run['created_now'] ?? null, 'Nothing wrote since the preview: the run is made.' );
	}

	/**
	 * Prüft: Z8b limit 13 (Free, after Codex on F2). Where the files here of
	 * a plugin chosen with staging_wins are not read whole when the plan is
	 * made (a folder .git came in after the report: its hash is null), the
	 * plan locks it before of(): no plan, so no token, with the entry and
	 * the way (a new report, then plan again).
	 * Sonst: a token confirms a choice for files no one saw whole, and only
	 * the swap in Pro would stop it.
	 */
	public function testAPluginChosenWithStagingWinsWhoseFilesHereAreNotReadWholeIsLockedByThePlan(): void {
		$dir   = AB_MCP_IT_Code::path( 'a', 'plugin', 'ab-it-inaktiv' );
		$entry = null;
		// The report offers the choice only with the entrance of the code.
		AB_MCP_Sync_Push::admit_code( SyncCodeTrialPlan::class );
		$args  = self::changed(
			static function () use ( $dir ): void {
				file_put_contents( $dir . '/log.txt', "1\n" );
			},
			$entry
		);
		$n     = (int) $entry['n'];
		$args += array( 'choices' => array( array( 'entry' => $n, 'choice' => 'staging_wins' ) ) );
		SyncCodeTrialPlan::$chosen = null;
		self::assertTrue( mkdir( $dir . '/.git' ) );
		try {
			\AB_MCP_IT_Edition::pro();
			$plan = AB_MCP_Sync_Push::plan( $args );
			self::assertSame( 'ab_mcp_sync_push_unread', is_wp_error( $plan ) ? $plan->get_error_code() : null, 'Not read whole now: the plan locks the entry.' );
			self::assertStringContainsString( '(entry ' . $n . ')', $plan->get_error_message(), 'It names the entry.' );
			self::assertStringContainsString( 'make a new report (wp_site_diff) and plan again', $plan->get_error_message(), 'With the way.' );
			self::assertNull( SyncCodeTrialPlan::$chosen, 'Before of(): the planning of the code is not asked.' );
			self::assertInstanceOf( \WP_Error::class, AB_MCP_Sync_Push::state( $args ), 'No state, so no token.' );
		} finally {
			rmdir( $dir . '/.git' );
		}
	}

	/* ------------- 5.2: closed as checked without the entrance of the code */

	/** The unit the swaps of the cases of 5.2 put on site A (AB_MCP_IT_Code). */
	private const UNIT = 'ab-it-inaktiv';

	/** @var int|null The time the clock of the runs gives in a case of 5.2 (null: time()). */
	private static $at = null;

	/** A run made through create(), of the code where its plan holds the key code: its number. */
	private static function made( string $type, array $steps, array $reverts = array(), array $plan = array( 'code' => array( 'units' => array( 'plugin:' . self::UNIT ) ) ) ): int {
		$anchor = AB_MCP_Sync_Anchor::active();
		$made   = AB_MCP_Sync_Run::create(
			array(
				'type'        => $type,
				'source_id'   => (string) $anchor['source_id'],
				'key_id'      => (string) $anchor['key_id'],
				'pair_print'  => (string) AB_MCP_Sync_Anchor::pair_print(),
				'report_hash' => str_repeat( 'a', 64 ),
				'plan_hash'   => hash( 'sha256', $type . microtime() . wp_rand() ),
				'user_id'     => self::admin(),
				'connection'  => AB_MCP_Sync_Run::connection(),
				'expires'     => time() + 3600,
				'budget'      => array( 'bytes' => 0 ),
				'plan'        => $plan + array(
					'reverts' => $reverts,
					'items'   => array(),
				),
			),
			$steps
		);
		self::assertIsArray( $made, is_wp_error( $made ) ? $made->get_error_message() : '' );
		return (int) $made['run_id'];
	}

	/** A step: a write of the unit with its pair, or (with $of) the way back of step $seq of run $of. */
	private static function step_of( int $pair_or_seq, int $of = 0 ): array {
		return array(
			'op'      => 0 === $of ? 'write' : 'revert',
			'phase'   => 1,
			'depends' => array(),
			'pair_id' => 0 === $of ? $pair_or_seq : null,
			'parts'   => 0 === $of ? array( 'unit' => array( 'kind' => 'plugin', 'ref' => self::UNIT ) ) : array(
				'forward_run' => $of,
				'forward_seq' => $pair_or_seq,
			),
		);
	}

	/** Step $seq of run $run moved through begun to $to. */
	private static function moved( int $run, int $seq, string $to ): void {
		self::assertTrue( AB_MCP_Sync_Run::update_step( $run, $seq, array( 'state' => 'begun' ), 'planned' ) );
		if ( 'begun' !== $to ) {
			self::assertTrue( AB_MCP_Sync_Run::update_step( $run, $seq, array( 'state' => $to ), 'begun' ) );
		}
	}

	/** Each file and folder below a path by its name: folder, or the sha256 of its bytes. */
	private static function snap( string $path ): array {
		if ( is_file( $path ) ) {
			return array( '' => hash_file( 'sha256', $path ) );
		}
		$out = array();
		if ( is_dir( $path ) ) {
			foreach ( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $path, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::SELF_FIRST ) as $file ) {
				$out[ substr( $file->getPathname(), strlen( $path ) ) ] = $file->isDir() ? 'folder' : hash_file( 'sha256', $file->getPathname() );
			}
		}
		ksort( $out );
		return $out;
	}

	/** The steps of a run by their number. */
	private static function steps_of( int $run_id ): array {
		$steps = AB_MCP_Sync_Run::steps( $run_id );
		self::assertIsArray( $steps );
		return array_column( $steps, null, 'seq' );
	}

	/**
	 * A run of the code on site A with $writes write steps of one pair, the
	 * first swapping the unit as Pro's swap does: a backup place, the new
	 * version in stage and the mark, put before the renames. Where $swapped,
	 * the two renames, the mark closed and every write step done; else the
	 * first step begun, its mark open. The run stays open.
	 */
	private static function forward( bool $swapped, int $writes = 1, array $more = array() ): array {
		$pair = AB_MCP_Sync_Pairs::create(
			array(
				'source_id'    => (string) AB_MCP_Sync_Anchor::active()['source_id'],
				'kind'         => 'post',
				'live_ref'     => (string) wp_rand( 1000, 999999 ),
				'staging_ref'  => (string) wp_rand( 1000, 999999 ),
				'canon'        => AB_MCP_Sync_Canon::VERSION,
				'base_live'    => hash( 'sha256', 'live' ),
				'base_staging' => hash( 'sha256', 'staging' ),
				'base_origin'  => 'proposal',
			)
		);
		self::assertIsArray( $pair, is_wp_error( $pair ) ? $pair->get_error_message() : '' );
		$run    = self::made( 'push', array_merge( array_fill( 0, $writes, self::step_of( (int) $pair['id'] ) ), $more ) );
		$target = AB_MCP_IT_Code::path( 'a', 'plugin', self::UNIT );
		$stat   = stat( $target );
		$old    = self::snap( $target );
		$bgid   = AB_MCP_Protected_Store::open( 'backups', array( 'run_id' => $run ) );
		$sgid   = AB_MCP_Protected_Store::open( 'stage', array( 'run_id' => $run ) );
		$new    = AB_MCP_Protected_Store::put_tree( 'stage', (string) $sgid, self::UNIT, $target, AB_MCP_IT_Code::source( 'plugin', self::UNIT, '1.1.0' ) );
		$place  = AB_MCP_Protected_Store::put_tree( 'backups', (string) $bgid, self::UNIT, $target );
		self::assertIsArray( $new );
		self::assertIsArray( $place );
		$trees = array();
		foreach ( array( 'backup' => array( $place, $stat ), 'stage' => array( $new, stat( $new['path'] ) ) ) as $role => list( $tree, $at ) ) {
			$trees[] = array(
				'role' => $role,
				'path' => $tree['path'],
				'form' => 'folder',
				'dev'  => (int) $at['dev'],
				'ino'  => (int) $at['ino'],
				'hash' => $tree['hash'],
			);
		}
		$unit = array(
			'kind' => 'plugin',
			'ref'  => self::UNIT,
		);
		$mark = AB_MCP_Protected_Store::put_mark( array( 'run_id' => $run, 'seq' => 1, 'op' => 'swap', 'unit' => $unit, 'target' => $target, 'trees' => $trees, 'active' => array() ) );
		self::assertIsArray( $mark, is_wp_error( $mark ) ? $mark->get_error_message() : '' );
		self::moved( $run, 1, 'begun' );
		$out = array(
			'run'    => $run,
			'pair'   => (int) $pair['id'],
			'target' => $target,
			'gid'    => (string) $bgid,
			'hash'   => $place['hash'],
			'place'  => $place['path'],
			'stage'  => array( (string) $sgid, $new['hash'], $new['path'], self::snap( $new['path'] ) ),
			'mark'   => $mark,
			'old'    => $old,
			'new'    => self::snap( $new['path'] ),
		);
		if ( $swapped ) {
			self::assertTrue( rename( $target, $place['path'] ) && rename( $new['path'], $target ) );
			self::assertTrue( AB_MCP_Protected_Store::close_mark( $mark['mid'] ) );
			self::assertTrue( AB_MCP_Sync_Run::update_step( $run, 1, array( 'state' => 'done' ), 'begun' ) );
			for ( $seq = 2; $seq <= $writes; $seq++ ) {
				self::moved( $run, $seq, 'done' );
			}
		}
		return $out;
	}

	/** The row of a run in the list of the page. */
	private static function row( array $view, int $run_id ): array {
		foreach ( $view['runs'] as $row ) {
			if ( $run_id === $row['run_id'] ) {
				return $row;
			}
		}
		self::fail( "Run $run_id is listed." );
	}

	/**
	 * «Close as checked» of the page with the print it shows (the form of
	 * the interruption, else of the row), and what every administrative
	 * close holds: closed_checked, not qualified, keep_until the period of a
	 * close that does not qualify at the time of the clock, each step as it
	 * was but one begun (unclear, closed_checked_by), each pair as it was
	 * but that of a begun step (unclear), each run a way back takes back
	 * kept at least as long.
	 */
	private static function closed_on_page( int $run_id, array $pair_ids ): array {
		$steps = self::steps_of( $run_id );
		$pairs = array_map( array( AB_MCP_Sync_Pairs::class, 'get' ), $pair_ids );
		$view  = AB_MCP_Transfer::view();
		$print = null !== $view['interrupted'] && $run_id === (int) $view['interrupted']['run']['run_id'] ? $view['interrupted']['print'] : self::row( $view, $run_id )['checked'];
		$says  = AB_MCP_Transfer::close_checked( $run_id, (string) $print, true );
		self::assertIsString( $says, is_wp_error( $says ) ? $says->get_error_code() . ': ' . $says->get_error_message() : '' );
		self::assertStringContainsString( 'closed as checked without the way back for code (its entrance is not loaded): nothing was swapped or put back', $says );
		$run = AB_MCP_Sync_Run::get( $run_id );
		self::assertSame( 'closed_checked', $run['state'] );
		self::assertSame( 0, (int) $run['forward_closed_at'], 'Never qualified.' );
		self::assertSame( AB_MCP_Sync_Schema::keep_until( self::$at, false, AB_MCP_Protected_Store::backup_days() ), (int) $run['keep_until'] );
		$begun = array();
		foreach ( self::steps_of( $run_id ) as $seq => $step ) {
			if ( 'begun' === $steps[ $seq ]['state'] ) {
				self::assertSame( array( 'unclear', self::admin() ), array( $step['state'], $step['result']['closed_checked_by'] ?? null ), "Step $seq: unclear, by the person." );
				$begun[] = 'revert' === $step['op'] ? (int) self::steps_of( (int) $step['parts']['forward_run'] )[ (int) $step['parts']['forward_seq'] ]['pair_id'] : (int) $step['pair_id'];
				continue;
			}
			self::assertSame( $steps[ $seq ], $step, "Step $seq stays as it was." );
		}
		foreach ( $pair_ids as $i => $id ) {
			$now = AB_MCP_Sync_Pairs::get( $id );
			self::assertSame( in_array( $id, $begun, true ) ? 'unclear' : $pairs[ $i ]['state'], $now['state'], "The pair $id." );
		}
		foreach ( 'revert' === $run['type'] ? $run['plan']['reverts'] : array() as $of ) {
			self::assertSame( (int) $run['keep_until'], (int) AB_MCP_Sync_Run::get( $of )['keep_until'], "Run $of, which it takes back, is kept as long." );
		}
		return $run;
	}

	/** wp_site_revert action=plan for a run. */
	private static function revert_plan( int $run_id ) {
		return self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => $run_id ) );
	}

	/** The place of the entrance of the way back: the trial admitted (true) or empty. */
	private static function trial( bool $in ): void {
		( new ReflectionProperty( AB_MCP_Sync_Revert::class, 'entrance' ) )->setValue( null, null );
		if ( $in ) {
			AB_MCP_Sync_Revert::admit( array( SyncCodeTrialWayBack::class, 'back' ) );
		}
	}

	/**
	 * OLW-H1 (plan-olw 5.2, Z1).
	 * Prüft: the place of the entrance empty, «Close as checked» of the page
	 * closes a way back of the type revert interrupted on its step after a
	 * swap that ended, and a run of the code interrupted on its write step
	 * with the mark of its swap open (closed_on_page()); nothing swapped or
	 * put back: the target, the backup, the stage, the mark and its
	 * instruction byte for byte, the mark open also after the clean-up
	 * eight days later; then a run is made. A plan of the run that does not
	 * read back is refused (ab_mcp_sync_run_unread), nothing written. The
	 * refusal of the way back names the close before it, not for the closed
	 * run and not for a run of the code open. The licence ended before the
	 * close (T8 d of «KI nur mit Pro»): the person closes the interrupted run
	 * of the assistant in Free, and the refusal of a new way back of the
	 * assistant names the way of the code by hand (N4).
	 * Sonst: Free stays locked until the licence is renewed.
	 */
	public function testWithoutTheEntranceAnInterruptedRunOfTheCodeIsClosedAsCheckedAndNothingIsSwapped(): void {
		global $wpdb;
		$t        = time();
		self::$at = $t - 2 * DAY_IN_SECONDS;
		$one      = self::forward( true );
		self::assertTrue( AB_MCP_Sync_Run::set_state( $one['run'], 'open', 'closed_done', true ) );
		self::$at = $t;
		$back     = self::made( 'revert', array( self::step_of( 1, $one['run'] ) ), array( $one['run'] ), array() );
		self::moved( $back, 1, 'begun' );
		self::closed_on_page( $back, array( $one['pair'] ) );
		self::assertSame( $one['new'], self::snap( $one['target'] ), 'Nothing put back: the new version stays at the target.' );
		self::assertIsArray( AB_MCP_Protected_Store::tree( 'backups', $one['gid'], self::UNIT, $one['hash'] ), 'The backup byte for byte.' );

		$three = self::forward( false );
		$mark  = array( file_get_contents( $three['mark']['mark'] ), file_get_contents( $three['mark']['guide'] ) );
		self::assertSame( 'interrupted', AB_MCP_Transfer::view()['open']['state'] );
		$says = self::refused( self::revert_plan( $three['run'] ), 'ab_mcp_sync_revert_code' );
		self::assertStringContainsString( 'A person can close run ' . $three['run'] . ' as checked on the page AlphaBridge → Staging', $says, 'Before the close the refusal names it.' );
		$table = AB_MCP_Sync_Schema::table( 'runs' );
		$plan  = $wpdb->get_var( $wpdb->prepare( "SELECT plan FROM `$table` WHERE run_id = %d", $three['run'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$steps = self::steps_of( $three['run'] );
		$wpdb->update( $table, array( 'plan' => '{"code":' ), array( 'run_id' => $three['run'] ) );
		self::refused( AB_MCP_Sync_Run::close_checked( $three['run'], self::admin(), true ), 'ab_mcp_sync_run_unread' );
		self::assertSame( array( 'interrupted', $steps, 'active' ), array( AB_MCP_Sync_Run::get( $three['run'] )['state'], self::steps_of( $three['run'] ), AB_MCP_Sync_Pairs::get( $three['pair'] )['state'] ), 'A plan that does not read back: nothing written.' );
		$wpdb->update( $table, array( 'plan' => $plan ), array( 'run_id' => $three['run'] ) );
		\AB_MCP_IT_Edition::end();
		self::closed_on_page( $three['run'], array( $three['pair'] ) );
		AB_MCP_Protected_Store::cleanup( $t + 8 * DAY_IN_SECONDS );
		self::assertSame( $three['old'], self::snap( $three['target'] ), 'Nothing swapped: the old version stays at the target.' );
		self::assertSame( array(), self::snap( $three['place'] ), 'Nothing moved into the place of the backup.' );
		self::assertSame( $three['stage'][3], self::snap( $three['stage'][2] ), 'The new version in stage byte for byte.' );
		self::assertSame( $mark, array( file_get_contents( $three['mark']['mark'] ), file_get_contents( $three['mark']['guide'] ) ), 'The mark, open, and its instruction byte for byte after the clean-up eight days later.' );
		$closed = self::refused( self::revert_plan( $three['run'] ), 'ab_mcp_sync_run_edition' );
		self::assertStringNotContainsString( 'as checked on the page', $closed, 'Not for the closed run.' );
		self::assertStringContainsString( 'by hand in wp-admin', $closed, 'The way of the code without the entrance (N4).' );
		// With Pro the tool reaches the refusal of the code without the entrance (no_code()): «Close as checked» is named there only where the one decision says z1 or z2.
		\AB_MCP_IT_Edition::reset();
		\AB_MCP_IT_Edition::pro();
		self::assertStringNotContainsString( 'as checked on the page', self::refused( self::revert_plan( $three['run'] ), 'ab_mcp_sync_revert_code' ), 'With Pro: not for the closed run.' );
		$five = self::made( 'push', array( self::step_of( $three['pair'] ) ) );
		self::assertStringNotContainsString( 'as checked on the page', self::refused( self::revert_plan( $five ), 'ab_mcp_sync_revert_code' ), 'With Pro: not for a run of the code open.' );
		\AB_MCP_IT_Edition::end();
		self::assertStringNotContainsString( 'as checked on the page', self::refused( self::revert_plan( $five ), 'ab_mcp_sync_run_edition' ), 'Not for a run of the code open: a run is made again.' );
	}

	/**
	 * OLW-H2 (plan-olw 5.2, Z2).
	 * Prüft: the place of the entrance empty, a way back of the code that
	 * stands still (the type revert open with every step planned or one
	 * done; a push run reverting with one done; the type revert reverting
	 * after a continuation with one unclear), begun by another connection:
	 * its row on the page has the form, the abort names «Close as checked»,
	 * the close writes no step and no pair (closed_on_page()); after it the
	 * plan of the run that wrote is refused without the close named, and
	 * with the trial only the steps still planned come again. With the
	 * trial admitted, and for a way back of the contents, the close is
	 * refused (ab_mcp_sync_run_not_interrupted) and the row has no form. A
	 * step of the way back done since the page was loaded changes the print
	 * (ab_mcp_sync_run_changed); with none planned the close is refused.
	 * Sonst: the way back stands still and locks Free, or the close uses it up.
	 */
	public function testWithoutTheEntranceAWayBackOfTheCodeThatStandsStillIsClosedAsCheckedWithEachStepAsItWas(): void {
		global $wpdb;
		self::$at = time();
		$table    = AB_MCP_Sync_Schema::table( 'runs' );
		$cases    = array(
			'revert open, all planned' => array( 'revert', 'open', null, array( 1 => 2, 2 => 1 ) ),
			'revert open, one done'    => array( 'revert', 'open', 'done', array( 2 => 1 ) ),
			'push reverting, one done' => array( 'push', 'reverting', 'done', array( 2 => 1 ) ),
			'revert reverting, unclear' => array( 'revert', 'reverting', 'unclear', array( 2 => 1 ) ),
		);
		foreach ( $cases as $case => list( $type, $state, $first, $planned ) ) {
			if ( 'push' === $type ) {
				// Way (b): the way back in the run itself, its steps after the writes.
				$one = self::forward( true, 2, array( self::step_of( 2, 1 ), self::step_of( 1, 1 ) ) );
				$way = $one['run'];
				foreach ( array( 3 => 2, 4 => 1 ) as $seq => $of ) {
					self::assertTrue( AB_MCP_Sync_Run::update_step( $way, $seq, array( 'parts' => self::step_of( $of, $way )['parts'] ) ) );
				}
				$at = 3;
			} else {
				$one = self::forward( true, 2 );
				self::assertTrue( AB_MCP_Sync_Run::set_state( $one['run'], 'open', 'closed_done', true ) );
				$way = self::made( 'revert', array( self::step_of( 2, $one['run'] ), self::step_of( 1, $one['run'] ) ), array( $one['run'] ), array() );
				$at  = 1;
			}
			if ( 'open' !== $state ) {
				self::assertTrue( AB_MCP_Sync_Run::set_state( $way, 'open', $state ) );
			}
			if ( null !== $first ) {
				self::moved( $way, $at, $first );
			}
			$wpdb->update( $table, array( 'connection' => 'another-connection' ), array( 'run_id' => $way ) );
			$view = AB_MCP_Transfer::view();
			self::assertIsString( self::row( $view, $way )['checked'], "$case: the row has the form." );
			self::assertStringContainsString( 'value="ab_mcp_transfer_checked"><input type="hidden" name="run_id" value="' . $way . '"', AB_MCP_Transfer_View::html( $view ), $case );
			self::assertStringContainsString( '«Close as checked»', self::refused( AB_MCP_Transfer::abort( $way ), 'ab_mcp_sync_run_state' ), "$case: the abort names the close." );
			$steps = self::steps_of( $way );
			self::trial( true );
			self::refused( AB_MCP_Transfer::close_checked( $way, (string) self::row( $view, $way )['checked'], true ), 'ab_mcp_sync_run_not_interrupted' );
			self::assertSame( array( $state, $steps, null ), array( AB_MCP_Sync_Run::get( $way )['state'], self::steps_of( $way ), self::row( AB_MCP_Transfer::view(), $way )['checked'] ), "$case: with the entrance loaded nothing is closed, no form." );
			self::trial( false );
			self::closed_on_page( $way, array( $one['pair'] ) );
			self::assertSame( $one['new'], self::snap( $one['target'] ), "$case: nothing put back." );
			// The run that wrote planned by the connection that made it (way (b): the same run).
			$wpdb->update( $table, array( 'connection' => AB_MCP_Sync_Run::connection() ), array( 'run_id' => $way ) );
			self::assertStringNotContainsString( 'as checked on the page', self::refused( self::revert_plan( $one['run'] ), 'ab_mcp_sync_revert_code' ), $case );
			self::trial( true );
			$preview = self::revert_plan( $one['run'] );
			self::trial( false );
			self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : $case );
			self::assertSame( array_values( $planned ), array_column( $preview['preview']['steps'], 'seq' ), "$case: only the steps still planned come again." );
		}

		// A way back of the contents: no form, refused.
		$contents = self::made( 'push', array( self::step_of( $one['pair'] ) ), array(), array() );
		self::moved( $contents, 1, 'done' );
		self::assertTrue( AB_MCP_Sync_Run::set_state( $contents, 'open', 'closed_done', true ) );
		$way = self::made( 'revert', array( self::step_of( 1, $contents ) ), array( $contents ), array() );
		self::assertNull( self::row( AB_MCP_Transfer::view(), $way )['checked'], 'A way back of the contents has no form.' );
		self::refused( AB_MCP_Sync_Run::close_checked( $way, self::admin(), true ), 'ab_mcp_sync_run_not_interrupted' );
		self::assertTrue( AB_MCP_Sync_Run::set_state( $way, 'open', 'closed_reverted' ) );

		// The print holds the state of each step of the way back.
		$one   = self::forward( true, 2 );
		self::assertTrue( AB_MCP_Sync_Run::set_state( $one['run'], 'open', 'closed_done', true ) );
		$way   = self::made( 'revert', array( self::step_of( 2, $one['run'] ), self::step_of( 1, $one['run'] ) ), array( $one['run'] ), array() );
		$print = (string) self::row( AB_MCP_Transfer::view(), $way )['checked'];
		self::moved( $way, 1, 'done' );
		self::refused( AB_MCP_Transfer::close_checked( $way, $print, true ), 'ab_mcp_sync_run_changed' );
		self::moved( $way, 2, 'done' );
		self::refused( AB_MCP_Transfer::close_checked( $way, $print, true ), 'ab_mcp_sync_run_not_interrupted' );
		self::assertSame( 'open', AB_MCP_Sync_Run::get( $way )['state'], 'Nothing closed.' );
	}

	/**
	 * OLW-H3.
	 * Prüft: the place of the entrance taken (the trial, as Pro admits its
	 * entrance) and its answer for checked exactly ab_mcp_sync_revert_code:
	 * «Close as checked» of an interrupted run of the code gives that
	 * refusal back; the run stays interrupted, its steps, its pair, the
	 * target and the mark as they were.
	 * Sonst: Free closes what Pro holds open on purpose.
	 */
	public function testWithTheEntranceLoadedItsRefusalOfCheckedKeepsTheRunInterrupted(): void {
		self::$at = time();
		$run      = self::forward( false );
		$refusal  = new WP_Error( 'ab_mcp_sync_revert_code', 'The trial holds run ' . $run['run'] . ' open.' );
		SyncCodeTrialWayBack::$checked = $refusal;
		self::trial( true );
		$steps = self::steps_of( $run['run'] );
		$mark  = file_get_contents( $run['mark']['mark'] );
		$view  = AB_MCP_Transfer::view();
		self::assertSame( $refusal, AB_MCP_Transfer::close_checked( $run['run'], (string) $view['interrupted']['print'], true ), 'The refusal of the entrance, as it gave it.' );
		self::assertSame( array( 'interrupted', $steps, 'active', $run['old'], $mark ), array( AB_MCP_Sync_Run::get( $run['run'] )['state'], self::steps_of( $run['run'] ), AB_MCP_Sync_Pairs::get( $run['pair'] )['state'], self::snap( $run['target'] ), file_get_contents( $run['mark']['mark'] ) ) );
		self::assertContains( 'checked 1', SyncCodeTrialWayBack::$asked, 'The entrance was asked.' );
	}

	/**
	 * OLW-H4 (the backup over the close).
	 * Prüft: run 1 swapped (its mark closed), closed 40 days ago, its period
	 * over and not one of the last three; its way back of the type revert
	 * open with its step planned, closed as checked at T without the
	 * entrance: run 1 keeps its backups until the period of that close, the
	 * clean-up a day later leaves its group, and with the entrance back (the
	 * licence renewed) the way back of run 1 is planned and run, and the
	 * target holds the old version byte for byte.
	 * Sonst: the next clean-up takes the old version, and after the renewal
	 * nothing is left to put back.
	 */
	public function testAfterTheCloseWithoutTheEntranceTheBackupStaysUntilTheEntranceIsBack(): void {
		$t        = time();
		self::$at = $t - 40 * DAY_IN_SECONDS;
		$one      = self::forward( true );
		self::assertTrue( AB_MCP_Sync_Run::set_state( $one['run'], 'open', 'closed_done', true ) );
		for ( $i = 1; $i <= 3; $i++ ) {
			self::$at = $t - ( 40 - $i ) * DAY_IN_SECONDS;
			$newer    = self::made(
				'push',
				array(
					array(
						'op'      => 'check',
						'phase'   => 0,
						'depends' => array(),
					),
				),
				array(),
				array()
			);
			self::assertTrue( AB_MCP_Sync_Run::set_state( $newer, 'open', 'closed_done', true ) );
		}
		self::$at = $t;
		$way      = self::made( 'revert', array( self::step_of( 1, $one['run'] ) ), array( $one['run'] ), array() );
		self::assertLessThan( $t, (int) AB_MCP_Sync_Run::get( $one['run'] )['keep_until'], 'The period of run 1 is over.' );
		self::closed_on_page( $way, array( $one['pair'] ) );
		AB_MCP_Protected_Store::cleanup( $t + DAY_IN_SECONDS );
		self::assertIsArray( AB_MCP_Protected_Store::tree( 'backups', $one['gid'], self::UNIT, $one['hash'] ), 'The clean-up a day later leaves the backup of run 1.' );
		SyncCodeTrialWayBack::$backup = array(
			'target' => $one['target'],
			'gid'    => $one['gid'],
			'name'   => self::UNIT,
			'hash'   => $one['hash'],
			'slot'   => self::root() . '/ab-mcp-store-olw-slot',
		);
		self::trial( true );
		$begun = self::revert( $one['run'] );
		$next  = self::gated(
			'wp_site_revert',
			array(
				'action' => 'next',
				'run_id' => (int) $begun['run_id'],
			)
		);
		self::assertIsArray( $next, is_wp_error( $next ) ? $next->get_error_message() : '' );
		self::assertSame( $one['old'], self::snap( $one['target'] ), 'The old version is back at the target, byte for byte.' );
	}

	/**
	 * What $fn gives while the database refuses each command that begins
	 * with $start (sent to a table that is not there, its error not shown);
	 * at least one such command was sent.
	 */
	private static function refusing( string $start, callable $fn ) {
		global $wpdb;
		$hits   = 0;
		$refuse = static function ( $query ) use ( $start, &$hits ) {
			if ( 0 !== strpos( (string) $query, $start ) ) {
				return $query;
			}
			++$hits;
			return 'UPDATE `ab_it_refused` SET refused = 1';
		};
		$quiet = $wpdb->suppress_errors( true );
		add_filter( 'query', $refuse );
		try {
			$out = $fn();
		} finally {
			remove_filter( 'query', $refuse );
			$wpdb->suppress_errors( $quiet );
		}
		self::assertGreaterThan( 0, $hits, 'The database was asked: ' . $start );
		return $out;
	}

	/**
	 * OLW-H5 (Codex on 5.2, HOCH: the backups kept longer before the close).
	 * Prüft: run 1 swapped, closed 40 days ago, its period over; its way back
	 * of the type revert open with its step planned (z2). The database
	 * refuses the close of the way back (its UPDATE to closed_checked): the
	 * page gets the error, the way back stays open with its step planned,
	 * and run 1 is kept until the period of that close already, written
	 * before the close and on its own. Its row offers «Close as checked»
	 * only, not «Go on with the way back» (with the entrance loaded it
	 * offers going on). Then the close goes through (closed_on_page()).
	 * Sonst: a close seen before the raise, alone after a lost connection,
	 * lets the clean-up take the backup of run 1.
	 */
	public function testWithoutTheEntranceTheRunsAWayBackTakesBackAreKeptLongerBeforeItIsClosed(): void {
		$t        = time();
		self::$at = $t - 40 * DAY_IN_SECONDS;
		$one      = self::forward( true );
		self::assertTrue( AB_MCP_Sync_Run::set_state( $one['run'], 'open', 'closed_done', true ) );
		self::$at = $t;
		$way      = self::made( 'revert', array( self::step_of( 1, $one['run'] ) ), array( $one['run'] ), array() );
		self::assertLessThan( $t, (int) AB_MCP_Sync_Run::get( $one['run'] )['keep_until'], 'The period of run 1 is over.' );
		$row   = self::row( AB_MCP_Transfer::view(), $way );
		$steps = self::steps_of( $way );
		$close = 'UPDATE `' . AB_MCP_Sync_Schema::table( 'runs' ) . "` SET `state` = 'closed_checked'";
		self::refused(
			self::refusing(
				$close,
				static function () use ( $way, $row ) {
					return AB_MCP_Transfer::close_checked( $way, (string) $row['checked'], true );
				}
			),
			'ab_mcp_sync_run_db'
		);
		self::assertSame( array( 'open', $steps ), array( AB_MCP_Sync_Run::get( $way )['state'], self::steps_of( $way ) ), 'The way back stays open, its step planned.' );
		self::assertSame( AB_MCP_Sync_Schema::keep_until( $t, false, AB_MCP_Protected_Store::backup_days() ), (int) AB_MCP_Sync_Run::get( $one['run'] )['keep_until'], 'Run 1 is kept until the period of the close before the close is written.' );
		self::assertSame( array( false, true ), array( $row['go_on'], is_string( $row['checked'] ) ), '«Close as checked» only.' );
		self::trial( true );
		self::assertSame( array( true, null ), array( self::row( AB_MCP_Transfer::view(), $way )['go_on'], self::row( AB_MCP_Transfer::view(), $way )['checked'] ), 'With the entrance going on.' );
		self::trial( false );
		self::closed_on_page( $way, array( $one['pair'] ) );
	}

	/**
	 * OLW-H6 (Codex on 5.2, MITTEL: a write of the close that fails).
	 * Prüft: the place of the entrance empty, a run of the code interrupted
	 * on its write step (z1). The database refuses in turn the write of the
	 * step to unclear, the write of its pair and the close of the run: each
	 * time the page gets that error, the run stays interrupted, its step
	 * begun and its pair active (what was written before the refused write
	 * taken back with it). Then the close goes through (closed_on_page()).
	 * Sonst: the run is reported closed as checked with a step left begun.
	 */
	public function testWithoutTheEntranceAWriteOfTheCloseTheDatabaseRefusesLeavesTheRunAsItWas(): void {
		self::$at = time();
		$run      = self::forward( false );
		$print    = (string) AB_MCP_Transfer::view()['interrupted']['print'];
		$steps    = self::steps_of( $run['run'] );
		$writes   = array(
			'UPDATE `' . AB_MCP_Sync_Schema::table( 'steps' ) . '` SET' => 'ab_mcp_sync_run_db',
			'UPDATE ' . AB_MCP_Sync_Schema::table( 'pairs' ) . ' SET'   => 'ab_mcp_staging_db_error',
			'UPDATE `' . AB_MCP_Sync_Schema::table( 'runs' ) . "` SET `state` = 'closed_checked'" => 'ab_mcp_sync_run_db',
		);
		foreach ( $writes as $start => $code ) {
			self::refused(
				self::refusing(
					$start,
					static function () use ( $run, $print ) {
						return AB_MCP_Transfer::close_checked( $run['run'], $print, true );
					}
				),
				$code
			);
			self::assertSame( array( 'interrupted', $steps, 'active' ), array( AB_MCP_Sync_Run::get( $run['run'] )['state'], self::steps_of( $run['run'] ), AB_MCP_Sync_Pairs::get( $run['pair'] )['state'] ), "Refused at $start: nothing written." );
		}
		self::closed_on_page( $run['run'], array( $run['pair'] ) );
	}

	/** Where the connection of the close is lost: as it sends the UPDATE of the run, or its COMMIT. */
	public static function cuts(): array {
		return array(
			'the UPDATE of the run to closed_checked' => array( "` SET `state` = 'closed_checked'" ),
			'the COMMIT'                               => array( 'COMMIT' ),
		);
	}

	/**
	 * 52d (Codex r3 on 5.2c, HOCH: a connection lost within the close).
	 * Prüft: the place of the entrance empty, a run of the code interrupted
	 * on its write step (z1). The connection of the call is closed as the
	 * close sends $cut (after its step and pair were written); WordPress
	 * connects again and sends the command again on the new connection. The
	 * run stays interrupted, its step begun, its pair active, and the page
	 * gets the refusal that the close is not surely written. Then the close
	 * goes through (closed_on_page()).
	 * Sonst: the run closed_checked alone, its step begun and its pair active
	 * (the UPDATE sent again commits alone), or the close reported although
	 * all of it was taken back (the COMMIT sent again on the new connection).
	 */
	#[DataProvider( 'cuts' )]
	public function testWithoutTheEntranceAConnectionLostWithinTheCloseWritesNoCloseAlone( string $cut ): void {
		global $wpdb;
		self::$at = time();
		$run      = self::forward( false );
		$print    = (string) AB_MCP_Transfer::view()['interrupted']['print'];
		$steps    = self::steps_of( $run['run'] );
		$hits     = 0;
		$close    = static function ( $query ) use ( $cut, &$hits, $wpdb ) {
			if ( 0 === $hits && ( 'COMMIT' === $cut ? 'COMMIT' === $query : false !== strpos( (string) $query, $cut ) ) ) {
				++$hits;
				$wpdb->close();
			}
			return $query;
		};
		add_filter( 'query', $close );
		try {
			$says = AB_MCP_Transfer::close_checked( $run['run'], $print, true );
		} finally {
			remove_filter( 'query', $close );
		}
		self::assertSame( 1, $hits, 'The connection was closed at ' . $cut );
		self::assertSame( array( 'interrupted', $steps, 'active' ), array( AB_MCP_Sync_Run::get( $run['run'] )['state'], self::steps_of( $run['run'] ), AB_MCP_Sync_Pairs::get( $run['pair'] )['state'] ), 'Nothing of the close is written.' );
		self::assertStringContainsString( 'is not surely written', self::refused( $says, 'ab_mcp_sync_run_close_unsure' ) );
		self::closed_on_page( $run['run'], array( $run['pair'] ) );
	}

	/** wp_site_revert action=plan, then its confirmation: the answer of the begin. */
	private static function revert( int $run_id ): array {
		$preview = self::revert_plan( $run_id );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		$begun = self::gated(
			'wp_site_revert',
			array(
				'action'        => 'plan',
				'run_id'        => $run_id,
				'confirm_token' => $preview['confirm_token'],
			)
		);
		self::assertIsArray( $begun, is_wp_error( $begun ) ? $begun->get_error_message() : '' );
		return $begun;
	}

	/* ------------- Z8b branch 10, P4: Free names the open swaps itself (decision 5b) */

	/** What the tool and the block leave as it is: every option ab_mcp% and active_plugins, the store and the target. */
	private static function kept( string $store, string $target ): array {
		global $wpdb;
		clearstatcache();
		return array(
			$wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE 'ab\\_mcp%' OR option_name = 'active_plugins' ORDER BY option_name", ARRAY_A ),
			self::snap( $store ),
			self::snap( $target ),
		);
	}

	/** transfer.code of wp_staging_status and the block of the page, measured around the two alone (T10-P4-1). */
	private static function read_only( array $one ): array {
		$store  = dirname( (string) $one['mark']['mark'], 3 );
		$before = self::kept( $store, $one['target'] );
		$tool   = AB_MCP_Tools_Staging::staging_status( array() )['transfer'];
		$html   = AB_MCP_Transfer_View::swaps_html( AB_MCP_Transfer::swaps_shown() );
		self::assertSame( $before, self::kept( $store, $one['target'] ), 'Tool and block leave every option ab_mcp% and active_plugins, the store and the target as they were.' );
		self::assertSame( AB_MCP_Transfer::status()['next'], $tool['next'], 'transfer.next word for word as status() gives it.' );
		self::assertDoesNotMatchRegularExpression( '/<(form|button|input|select|textarea)\b/i', $html, 'No form, no button.' );
		return array( $tool['code'], $html );
	}

	/** The block names what the tool names. */
	private static function shown_as( string $html, array $code ): void {
		self::assertStringContainsString( '<div class="ab-staging ab-staging-transfer__swaps">', $html, 'The block shows.' );
		foreach ( $code['open'] as $swap ) {
			$lines = array(
				sprintf( 'Unit: %1$s %2$s', $swap['kind'], $swap['ref'] ),
				sprintf( 'Run %1$d, step %2$d, begun %3$s UTC.', $swap['run_id'], $swap['seq'], gmdate( 'Y-m-d H:i:s', $swap['begun'] ) ),
				$swap['says'],
				'Target (the folder of the unit in the site): ' . $swap['target'],
			);
			if ( isset( $swap['old'] ) || isset( $swap['old_planned'] ) ) {
				$lines[] = 'Place of the backup: ' . ( $swap['old'] ?? $swap['old_planned'] );
			}
			$lines[] = 'Instruction: ' . $swap['guide'];
			$lines[] = $swap['way'];
			foreach ( $lines as $line ) {
				self::assertStringContainsString( esc_html( $line ), $html );
			}
		}
		if ( isset( $code['message'] ) ) {
			self::assertStringContainsString( esc_html( $code['message'] ), $html );
		}
	}

	/**
	 * T10-P4-1 (Z8b branch 10, P4; Thomas' decision 5b).
	 * Prüft: kein Eingang besetzt, vier Zustände. (D) Tausch gelungen, Marke geschlossen:
	 *        transfer.code read, open leer, kein Block. (A) Marke offen, nichts bewegt: read mit
	 *        einem Eintrag (Einheit, Lauf, Schritt, Ziel, section vor-den-umbenennungen,
	 *        old_planned und kein old, guide liegt dort, says wortgleich mit der Zeile dieses Falls
	 *        in der Datei, way mit dem Pfad der Datei und ohne wp_site_revert); (B) danach das Ziel
	 *        an den Ort der Ablage umbenannt: zwischen-den-umbenennungen, old (dort liegt sie); (B2)
	 *        die Sicherung von Hand weggenommen, das Ziel leer: Lage unbestimmt, weder old noch
	 *        old_planned (Behebung nach der Codex-Runde am Zweigende, MITTEL); (C)
	 *        mark.json gekürzt: unreadable 1 und der Satz dazu, nie eine leere Antwort. In (A) bis
	 *        (C) nennt der Block dieselben Werte wie das Werkzeug; in jedem Zustand lassen Werkzeug
	 *        und Block jede Option ab_mcp%, active_plugins, die Ablage und das Ziel, wie sie waren,
	 *        und transfer.next ist wortgleich mit status().
	 * Sonst: nach dem Entfernen von Pro findet der Kunde seine alte Fassung nicht, Free nennt einen
	 *        Ort, an dem nichts liegt, sagt «nichts offen», wo nur nicht gelesen wurde, oder das
	 *        Nachsehen schreibt.
	 */
	public function testT10P4WithoutAnEntranceFreeNamesEachOpenSwapInTheToolAndOnThePage(): void {
		self::assertNull( ( new ReflectionProperty( AB_MCP_Transfer::class, 'entrance' ) )->getValue(), 'No entrance is here.' );
		// (D) A swap done: its mark closed.
		$done                = self::forward( true );
		list( $code, $html ) = self::read_only( $done );
		self::assertSame( array( 'read', array(), 0 ), array( $code['state'], $code['open'], $code['unreadable'] ), 'A swap done: nothing open.' );
		self::assertSame( '', $html, 'No block.' );
		self::assertTrue( AB_MCP_Sync_Run::set_state( $done['run'], 'open', 'closed_done', true ) );
		// (A) The mark open, nothing moved.
		$one                 = self::forward( false );
		list( $code, $html ) = self::read_only( $one );
		self::assertSame( array( 'read', 0 ), array( $code['state'], $code['unreadable'] ), (string) wp_json_encode( $code ) );
		self::assertCount( 1, $code['open'] );
		$entry = $code['open'][0];
		self::assertSame( array( 'plugin', self::UNIT, 'swap', $one['run'], 1, $one['target'], 'vor-den-umbenennungen' ), array( $entry['kind'], $entry['ref'], $entry['op'], $entry['run_id'], $entry['seq'], $entry['target'], $entry['section'] ) );
		self::assertGreaterThan( 0, $entry['begun'], 'When the swap began.' );
		self::assertArrayNotHasKey( 'old', $entry, 'Nothing named as lying in the backup.' );
		self::assertSame( $one['place'], $entry['old_planned'] );
		self::assertSame( array(), self::snap( $entry['old_planned'] ), 'Its place in the backup is only planned: nothing lies there.' );
		self::assertSame( $one['old'], self::snap( $one['target'] ), 'The old version at the target.' );
		self::assertSame( $one['mark']['guide'], $entry['guide'] );
		self::assertFileExists( $entry['guide'], 'The instruction lies where the entry names it.' );
		self::assertStringContainsString( 'section [vor-den-umbenennungen]', $entry['says'] );
		self::assertContains( '- ' . $entry['says'], explode( "\n", (string) file_get_contents( $entry['guide'] ) ), 'says word for word the line of this case in the instruction.' );
		self::assertStringContainsString( $entry['guide'], $entry['way'], 'The way names the instruction.' );
		self::assertStringNotContainsString( 'wp_site_revert', $entry['way'], 'No way back through AlphaBridge without its entrance.' );
		self::shown_as( $html, $code );
		// (B) The target renamed to the place of the backup.
		self::assertTrue( rename( $one['target'], $one['place'] ) );
		list( $code, $html ) = self::read_only( $one );
		$entry               = $code['open'][0];
		self::assertSame( array( 'read', 0, 'zwischen-den-umbenennungen' ), array( $code['state'], $code['unreadable'], $entry['section'] ) );
		self::assertArrayNotHasKey( 'old_planned', $entry );
		self::assertSame( $one['place'], $entry['old'] );
		self::assertSame( $one['old'], self::snap( $entry['old'] ), 'The old version lies where old names it.' );
		self::assertContains( '- ' . $entry['says'], explode( "\n", (string) file_get_contents( $entry['guide'] ) ), 'says word for word the line of this case.' );
		self::shown_as( $html, $code );
		// (B2) The backup taken away by hand, nothing at the target: where the
		// versions are is not determined, and no place is named as the backup.
		self::assertTrue( rename( $one['place'], $one['place'] . '-by-hand' ) );
		list( $code, $html ) = self::read_only( $one );
		$entry               = $code['open'][0];
		self::assertSame( array( 'read', 0, '' ), array( $code['state'], $code['unreadable'], $entry['section'] ) );
		self::assertSame( array(), array_values( array_intersect( array( 'old', 'old_planned' ), array_keys( $entry ) ) ), 'No place named where nothing is proved to lie.' );
		self::assertSame( 'None of the cases its instruction names is true of what is on the disk now: run no command of it. Use the way of this entry instead.', $entry['says'] );
		self::shown_as( $html, $code );
		// (C) The file of the mark cut short.
		$file = (string) $one['mark']['mark'];
		self::assertNotFalse( file_put_contents( $file, substr( (string) file_get_contents( $file ), 0, 20 ) ) );
		list( $code, $html ) = self::read_only( $one );
		self::assertSame( array( 'read', array(), 1 ), array( $code['state'], $code['open'], $code['unreadable'] ), 'The mark that does not read is counted, never nothing open.' );
		self::assertSame( '1 mark of a swap does not read: whether its swap is open is not known. What you can do: in the file manager of your hosting, give the folder marks in the protected folder (ab-mcp-store) and everything in it read and write permission. Then try again.', $code['message'] ?? null );
		self::shown_as( $html, $code );
	}

	/**
	 * T10-P4-3 (Behebung nach der Codex-Runde am Ende von Zweig 10, HOCH).
	 * Prüft: eine Marke offen in der verzeichneten Ablage; dann verzeichnet der Nachweis die
	 *        andere eigene Ablage dieser Installation (wie nach einem Wechsel in decide(); die
	 *        frühere bleibt da): transfer.code und der Block nennen die Marke weiter, genau einmal,
	 *        mit ihrer Anleitung in der früheren Ablage; Werkzeug und Block schreiben nichts.
	 * Sonst: nach einem Wechsel der Ablage meldet Free «kein Tausch offen», während die alte
	 *        Fassung in der früheren Ablage liegt.
	 */
	public function testT10P4AMarkLeftOpenInAnEarlierOwnStoreIsStillNamedOnce(): void {
		$one   = self::forward( false );
		$id    = AB_MCP_Protected_Store::install_id( false );
		wp_cache_flush();
		$was = get_option( AB_MCP_Protected_Store::OPTION_PROOF );
		self::assertIsArray( $was );
		$other = 'outside' === $was['bound'] ? 'uploads' : 'outside';
		$dir   = ( new ReflectionMethod( AB_MCP_Protected_Store::class, 'candidates' ) )->invoke( null, $id )[ $other ];
		$made  = ! is_dir( dirname( $dir ) );
		$proof = $was;
		$proof['bound']                  = $other;
		$proof['seen'][ $other ]['ok']   = array(
			'start'  => time() - 2,
			'end'    => time() - 1,
			'detail' => array( 'php' => true ),
		);
		$proof['seen'][ $other ]['fail'] = null;
		self::assertTrue( mkdir( $dir, 0700, true ) );
		try {
			self::assertNotFalse( file_put_contents( $dir . '/owner.json', (string) wp_json_encode( AB_MCP_Protected_Store::identity( $id ) ) ) );
			self::assertTrue( update_option( AB_MCP_Protected_Store::OPTION_PROOF, $proof, false ) );
			self::assertSame( $other, AB_MCP_Protected_Store::recorded()['where'], 'The other own store is the one recorded now.' );
			list( $code, $html ) = self::read_only( $one );
			self::assertSame( array( 'read', 0 ), array( $code['state'], $code['unreadable'] ), (string) wp_json_encode( $code ) );
			self::assertCount( 1, $code['open'], 'The mark of the earlier store, once.' );
			self::assertSame( array( $one['run'], $one['mark']['guide'] ), array( $code['open'][0]['run_id'], $code['open'][0]['guide'] ) );
			self::shown_as( $html, $code );
		} finally {
			wp_cache_flush();
			update_option( AB_MCP_Protected_Store::OPTION_PROOF, $was, false );
			unlink( $dir . '/owner.json' );
			rmdir( $dir );
			if ( $made ) {
				rmdir( dirname( $dir ) );
			}
		}
	}

	/**
	 * T10-P4-4 (Behebung nach der Codex-Runde am Ende von Zweig 10, MITTEL).
	 * Prüft: eine Marke offen, die alte Fassung in der Ablage, am Ziel ein anderer Eintrag
	 *        (zwischen-den-umbenennungen-ziel-belegt); liest dann der Ordner über dem Ziel nicht
	 *        (ohne Rechte), heisst das Ziel nie leer: section leer, kein old, der Satz der
	 *        unbestimmten Lage.
	 * Sonst: ein Lesefehler gälte als «Ziel leer», und der Kunde folgte dem Abschnitt für ein
	 *        leeres Ziel, wo ein anderer Eintrag liegt.
	 */
	public function testT10P4ATargetInAFolderThatDoesNotReadIsNeverNamedEmpty(): void {
		$one = self::forward( false );
		self::assertTrue( rename( $one['target'], $one['place'] ) && mkdir( $one['target'] ) );
		$swaps = AB_MCP_Transfer::swaps();
		self::assertSame( 'zwischen-den-umbenennungen-ziel-belegt', $swaps['open'][0]['section'] ?? null, 'Readable: another entry at the target.' );
		$up   = dirname( $one['target'] );
		$mode = fileperms( $up ) & 0777;
		self::assertTrue( chmod( $up, 0 ) );
		try {
			clearstatcache();
			self::assertFalse( @scandir( $up ), 'The folder above the target does not read.' );
			$swaps = AB_MCP_Transfer::swaps();
		} finally {
			chmod( $up, $mode );
			clearstatcache();
		}
		self::assertSame( array( 'read', 0 ), array( $swaps['state'], $swaps['unreadable'] ), (string) wp_json_encode( $swaps ) );
		self::assertCount( 1, $swaps['open'] );
		$entry = $swaps['open'][0];
		self::assertSame( '', $entry['section'], 'A target that does not read is no empty target.' );
		self::assertArrayNotHasKey( 'old', $entry );
		self::assertSame( 'None of the cases its instruction names is true of what is on the disk now: run no command of it. Use the way of this entry instead.', $entry['says'] );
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

/**
 * OLW-H: the entrance of the way back of the code as Pro admits it (a static
 * method of a class, admit()): checked as the case sets it; plan a step of
 * the code to take back; revert puts the old version back as Pro's swap does
 * (moved_back(): the backup tree, intact, renamed to the target, what is
 * there to a slot), the step through begun to done.
 */
final class SyncCodeTrialWayBack {

	/** @var WP_Error|null The answer for checked (null: true, the close goes on). */
	public static $checked = null;

	/** @var array{target:string,gid:string,name:string,hash:string,slot:string}|null The backup revert puts back. */
	public static $backup = null;

	/** @var string[] Each question: its $at and the number of its step. */
	public static $asked = array();

	public static function back( $at, array $run, array $step, $forward, $accept ) {
		unset( $accept );
		self::$asked[] = $at . ' ' . (int) $step['seq'];
		if ( 'checked' === $at ) {
			return null === self::$checked ? true : self::$checked;
		}
		if ( 'plan' === $at ) {
			return array(
				'object' => null,
				'shown'  => array(
					'seq'      => (int) $step['seq'],
					'state'    => (string) $step['state'],
					'kind'     => 'plugin',
					'op'       => 'update',
					'live_ref' => null,
					'pair_id'  => $step['pair_id'],
					'parts'    => array(),
					'will'     => 'back',
				),
				'live'   => array(),
				'item'   => array(
					'forward_run' => (int) $forward['run_id'],
					'forward_seq' => (int) $step['seq'],
				),
			);
		}
		if ( 'revert' !== $at || null === self::$backup ) {
			return new WP_Error( 'ab_mcp_sync_revert_code', 'The trial has no way for ' . $at . '.' );
		}
		$id    = (int) $run['run_id'];
		$seq   = (int) $step['seq'];
		$begun = AB_MCP_Sync_Run::update_step( $id, $seq, array( 'state' => 'begun' ), 'planned' );
		if ( true !== $begun ) {
			return $begun;
		}
		$b    = self::$backup;
		$tree = AB_MCP_Protected_Store::tree( 'backups', $b['gid'], $b['name'], $b['hash'] );
		$back = is_array( $tree ) && rename( $b['target'], $b['slot'] ) && rename( $tree['path'], $b['target'] );
		$done = AB_MCP_Sync_Run::update_step( $id, $seq, array( 'state' => $back ? 'done' : 'failed', 'result' => array( 'message' => $back ? 'The old version is back.' : 'The backup could not be put back.' ) ), 'begun' );
		return true === $done ? array( 'next' => 'The trial put the old version back.' ) : $done;
	}
}

/**
 * A planning of the code for limit 13: it plans one step of nothing and keeps what
 * plan() gives it as chosen.
 */
final class SyncCodeTrialPlan {

	/** @var array|null What of() was given as chosen. */
	public static $chosen = null;

	public static function of( array $found, array $entries, array $selection, array $with ) {
		self::$chosen = $with['chosen'] ?? null;
		return array(
			'state'       => hash( 'sha256', 'trial' ),
			'objects'     => array(),
			'bytes'       => 0,
			'code'        => array(),
			// What begin() makes a run of: one step, nothing staged.
			'source_id'   => (string) $with['source'],
			'key_id'      => (string) $with['anchor']['key_id'],
			'pair_print'  => (string) $with['print'],
			'report_hash' => (string) $with['report_hash'],
			'plan_hash'   => (string) $with['plan_hash'],
			'steps'       => array(
				array(
					'op'      => 'write',
					'phase'   => 1,
					'depends' => array(),
					'pair_id' => null,
					'parts'   => array(),
				),
			),
			'packages'    => array(),
			'locked'      => array(),
			'resources'   => array( 'level' => 'ok' ),
			// What the preview of the gate shows besides (shown()).
			'report_id'   => '',
			'skipped'     => array(),
			'environment' => true,
		);
	}

	public static function step() {
		return null;
	}

	public static function shown() {
		return array();
	}

	public static function bind() {
		return true;
	}
}
