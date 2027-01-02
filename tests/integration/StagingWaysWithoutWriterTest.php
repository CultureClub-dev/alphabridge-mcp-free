<?php
/**
 * The ways the texts and the answers of the tools name for a run whose
 * way back goes not for every step (plan ohne-lizenz-wege, part 8.1a):
 * steps of a kind this installation writes none of (a term here, whose
 * writer is in Pro), a run of the code without the entrance of its way
 * back, and a way back of the code that stands still (z2). On site A as
 * tests/integration/SyncCodeWithoutEntranceTest.php, the runs made through
 * create(), the tools through the gate of the plugin.
 * TW-3 none, TW-4 a mixed run fresh and after its step of a kind it writes
 * was taken back, TW-5 interrupted, TW-7 z2, TW-6 the same places for a run
 * of the kinds this installation writes, byte for byte as before.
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
use AB_MCP_Sync_Revert;
use AB_MCP_Sync_Run;
use AB_MCP_Sync_Schema;
use AB_MCP_Tool_Registry;
use AB_MCP_Tools_Staging;
use AB_MCP_Transfer;
use AB_MCP_Transfer_View;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;
use WP_Error;

require_once AB_MCP_DIR . 'includes/sync/class-sync-push.php';
require_once AB_MCP_DIR . 'includes/sync/class-sync-revert.php';
require_once AB_MCP_DIR . 'includes/tools/class-tools-staging.php';
require_once AB_MCP_DIR . 'includes/class-transfer.php';
require_once AB_MCP_DIR . 'includes/class-transfer-view.php';

final class StagingWaysWithoutWriterTest extends TestCase {

	/** A way that needs a writer or the entrance (TW-3): the plan, or a way back pair by pair. */
	private const WAY_B = '/wp_site_revert \(?action=plan|plans one|pair by pair|one by one|leads it on|leads its way back|takes its own parts back|Leading its way back/';

	/** A plain close of a way back of its own: the backups of the run that wrote, no period. */
	private const OWN = 'The backups for its way back belong to the run that wrote: this close sets no period for them.';

	/** The licence named as the way. */
	private const LICENCE = 'Renew the licence or activate AlphaBridge Pro';

	/** @var mixed The entrance of the way back before the case. */
	private $way_back = null;

	/** @var string|null DOCUMENT_ROOT before the case. */
	private $docroot_before;

	protected function setUp(): void {
		$this->way_back = ( new ReflectionProperty( AB_MCP_Sync_Revert::class, 'entrance' ) )->getValue();
		( new ReflectionProperty( AB_MCP_Sync_Revert::class, 'entrance' ) )->setValue( null, null );
		AB_MCP_IT_Sites::reset( 'a' );
		AB_MCP_IT_Sites::reset( 'b' );
		$this->docroot_before     = $_SERVER['DOCUMENT_ROOT'] ?? null;
		$_SERVER['DOCUMENT_ROOT'] = AB_MCP_IT_Sites::docroot( 'a' );
		AB_MCP_Protected_Store::forget();
		AB_MCP_Sync_Schema::forget();
		AB_MCP_Sync_Guard::disarm();
		delete_option( AB_MCP_Sync_Guard::OPTION );
		delete_option( \AB_MCP_Change_Lock::OPTION );
		wp_set_current_user( self::admin() );
		self::assertIsArray( AB_MCP_Sync_Schema::install() );
		self::pair();
		self::assertNotNull( AB_MCP_Sync_Engine::unwritten( array( 'object' => self::write( 'term', 0 )['parts']['object'] ) ), 'This installation writes no term.' );
		self::assertNull( AB_MCP_Sync_Engine::unwritten( array( 'object' => self::write( 'post', 0 )['parts']['object'] ) ), 'It writes a post.' );
	}

	protected function tearDown(): void {
		( new ReflectionProperty( AB_MCP_Sync_Revert::class, 'entrance' ) )->setValue( null, $this->way_back );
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
		AB_MCP_Protected_Store::forget();
		AB_MCP_Sync_Schema::forget();
	}

	/* ------------------------------------------------------------ helpers */

	private static function admin(): int {
		return (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'];
	}

	/** B the staging site of A, A the production site of B with B's key confirmed. */
	private static function pair(): void {
		$b = AB_MCP_IT_Sync_Steps::run(
			'b',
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
		self::assertInstanceOf( WP_Error::class, $result, is_array( $result ) ? (string) wp_json_encode( $result ) : gettype( $result ) );
		self::assertSame( $code, $result->get_error_code(), $result->get_error_message() );
		return $result->get_error_message();
	}

	/** A run made through create(): its number. A plan with code is a run of the code. */
	private static function made( string $type, array $steps, array $reverts = array(), array $plan = array() ): int {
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

	/** A write step that made a new object here: a term (category, no writer here) or a post with its id. */
	private static function write( string $kind, int $ref ): array {
		return array(
			'op'      => 'write',
			'phase'   => 1,
			'depends' => array(),
			'pair_id' => null,
			'parts'   => array(
				'object' => array(
					'kind'     => $kind,
					'op'       => 'create',
					'live_ref' => (string) $ref,
					'identity' => 'term' === $kind ? array( 'taxonomy' => 'category' ) : array( 'post_type' => 'post' ),
					'deviated' => false,
				),
				'backup' => array(),
			),
		);
	}

	/** A step of the code (its plan holds the key code), or the way back of step $seq of run $of. */
	private static function code_step( int $seq = 0, int $of = 0 ): array {
		return array(
			'op'      => 0 === $of ? 'write' : 'revert',
			'phase'   => 1,
			'depends' => array(),
			'pair_id' => null,
			'parts'   => 0 === $of ? array( 'unit' => array( 'kind' => 'plugin', 'ref' => 'ab-it-unit' ) ) : array(
				'forward_run' => $of,
				'forward_seq' => $seq,
			),
		);
	}

	private const CODE = array( 'code' => array( 'units' => array( 'plugin:ab-it-unit' ) ) );

	/** A post on site A, the object of a step of a kind this installation writes. */
	private static function post(): int {
		$id = wp_insert_post(
			array(
				'post_title'  => 'Ways ' . wp_rand(),
				'post_status' => 'publish',
			)
		);
		self::assertIsInt( $id );
		return $id;
	}

	/** Step $seq of run $run moved through begun to $to. */
	private static function moved( int $run, int $seq, string $to ): void {
		self::assertTrue( AB_MCP_Sync_Run::update_step( $run, $seq, array( 'state' => 'begun' ), 'planned' ) );
		if ( 'begun' !== $to ) {
			self::assertTrue( AB_MCP_Sync_Run::update_step( $run, $seq, array( 'state' => $to ), 'begun' ) );
		}
	}

	/** A push run of these write steps, each done, the run left open. */
	private static function wrote( array $steps, array $plan = array() ): int {
		$run = self::made( 'push', $steps, array(), $plan );
		foreach ( array_keys( $steps ) as $i ) {
			self::moved( $run, $i + 1, 'done' );
		}
		return $run;
	}

	/** wrote(), then closed as done. */
	private static function closed( array $steps, array $plan = array() ): int {
		$run = self::wrote( $steps, $plan );
		self::assertTrue( AB_MCP_Sync_Run::set_state( $run, 'open', 'closed_done', true ) );
		return $run;
	}

	private static function get( int $run ): array {
		$got = AB_MCP_Sync_Run::get( $run );
		self::assertIsArray( $got );
		return $got;
	}

	/** A private method of a class, called. */
	private static function call( string $class, string $method, ...$args ) {
		$m = new ReflectionMethod( $class, $method );
		return $m->invoke( null, ...$args );
	}

	/** The page of one run as a person sees it (its pairs below). */
	private static function run_page( int $run ): string {
		return self::call( AB_MCP_Transfer_View::class, 'run_html', AB_MCP_Transfer::run_view( self::get( $run ), true ) );
	}

	/** The list of the runs with $run as the one to act on (pinned), and its note. */
	private static function list_page( int $run ): string {
		return self::call( AB_MCP_Transfer_View::class, 'runs_html', array(), array( AB_MCP_Transfer::run_row( self::get( $run ), null ) ) );
	}

	/** Each text names no way that refuses for the run, and the way that goes. */
	private static function none( array $texts, string $goes ): void {
		foreach ( $texts as $where => $text ) {
			self::assertDoesNotMatchRegularExpression( self::WAY_B, $text, "$where: $text" );
			self::assertStringContainsStringIgnoringCase( $goes, $text, "$where: $text" );
		}
	}

	/** The texts of a closed run whose way back goes for none of its steps (TW-3, TW-4b). */
	private static function closed_texts( int $run ): array {
		$texts = array(
			'way()'            => AB_MCP_Sync_Run::way( self::get( $run ) ),
			'revert next'      => self::refused( self::gated( 'wp_site_revert', array( 'action' => 'next', 'run_id' => $run ) ), 'ab_mcp_sync_run_state' ),
			'its details'      => wp_strip_all_tags( self::run_page( $run ) ),
		);
		// The sentence the end of a check of the run gives (Engine, the
		// close of its check step), through the helper it calls.
		$texts['the end of a check'] = method_exists( AB_MCP_Sync_Revert::class, 'left_text' ) ? (string) AB_MCP_Sync_Revert::left_text( self::get( $run ), AB_MCP_Sync_Revert::reach( self::get( $run ) ) ) : 'The way back for its pairs is wp_site_revert (action=plan with this run_id).';
		return $texts;
	}

	/* -------------------------------------------------------------- cases */

	/**
	 * TW-3.
	 * Prüft: a run only of a kind no writer here writes (term): the abort
	 * of the tool, the abort of the page, way(), action=next of
	 * wp_site_revert, the sentence the end of a check gives and the details
	 * of the run on the page name no plan, no way back pair by pair or one
	 * by one, and name the licence; the details say why its pairs are not
	 * taken back. The licence ended (N7 of «KI nur mit Pro»): action=next
	 * is refused (F2), the abort goes, and action=plan of wp_site_revert is
	 * refused with the way of the person and the words of the page for the
	 * pairs (F3). A run with no step left to take back names no licence.
	 * Sonst: the customer goes in a circle.
	 */
	public function testARunOnlyOfKindsWithoutAWriterNamesTheLicenceNeverThePlan(): void {
		$tool = self::wrote( array( self::write( 'term', 11 ) ) );
		\AB_MCP_IT_Edition::end();
		self::refused( self::gated( 'wp_site_push', array( 'action' => 'next', 'run_id' => $tool ) ), 'ab_mcp_sync_run_edition' );
		$says = self::gated( 'wp_site_push', array( 'action' => 'abort', 'run_id' => $tool ) );
		self::assertIsArray( $says, is_wp_error( $says ) ? $says->get_error_message() : '' );
		$page = self::wrote( array( self::write( 'term', 12 ) ) );
		$done = AB_MCP_Transfer::abort( $page );
		self::assertIsString( $done, is_wp_error( $done ) ? $done->get_error_message() : '' );
		self::none(
			array(
				'push abort' => $says['next'],
				'page abort' => $done,
			) + self::closed_texts( $tool ),
			self::LICENCE
		);
		self::assertStringContainsString( 'term (category) 1', $says['next'] );
		self::assertStringContainsString( 'writes none of their kinds (term (category) 1): no way back is planned', self::run_page( $tool ) );
		self::assertStringContainsString( 'none of them is taken back here', self::refused( self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => $tool ) ), 'ab_mcp_sync_run_edition' ) );
	}

	/**
	 * TW-4.
	 * Prüft: a run of a post and a term, closed: way() and action=next of
	 * wp_site_revert name the plan and the kinds left out; the page names
	 * the way back pair by pair only for the pairs of a kind it writes, and
	 * at each of the others why not. The licence ended (F3): the refusal of action=plan
	 * names the kinds left out as the page does.
	 * Sonst: the way back is promised for every pair, and the plan leaves some out.
	 */
	public function testAMixedRunNamesTheKindsLeftOut(): void {
		$run = self::closed( array( self::write( 'post', self::post() ), self::write( 'term', 13 ) ) );
		// The call of the tool first: it sets the edition Pro for the run of the assistant (N7), and way() names the plan only there (part 3 of «KI nur mit Pro»).
		foreach ( array( self::refused( self::gated( 'wp_site_revert', array( 'action' => 'next', 'run_id' => $run ) ), 'ab_mcp_sync_run_state' ), AB_MCP_Sync_Run::way( self::get( $run ) ) ) as $text ) {
			self::assertStringContainsString( 'wp_site_revert action=plan with run_id ' . $run, $text );
			self::assertStringContainsString( 'term (category) 1', $text );
			self::assertStringContainsString( self::LICENCE, $text );
		}
		$page = self::run_page( $run );
		self::assertSame( 1, substr_count( $page, 'Undo this change' ), 'A button for the post alone.' );
		self::assertSame( 1, substr_count( $page, 'can only be undone with AlphaBridge Pro: renew the licence or activate Pro, then undo it here' ), 'The category says why it has none.' );
		\AB_MCP_IT_Edition::end();
		self::assertStringContainsString( 'those of the kinds term (category) 1 are left out', self::refused( self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => $run ) ), 'ab_mcp_sync_run_edition' ) );
	}

	/**
	 * TW-4b.
	 * Prüft: the mixed run of TW-4 after its step of the post was taken
	 * back by a run of the way back, only the term open: the texts of TW-3,
	 * and the plan is refused with ab_mcp_sync_revert_no_writer.
	 * Sonst: the way back is promised, and the plan refuses it.
	 */
	public function testAMixedRunWhoseWrittenKindWentBackNamesTheLicence(): void {
		$run  = self::closed( array( self::write( 'post', self::post() ), self::write( 'term', 15 ) ) );
		$back = self::made( 'revert', array( self::code_step( 1, $run ) ), array( $run ) );
		self::moved( $back, 1, 'done' );
		self::assertTrue( AB_MCP_Sync_Run::set_state( $back, 'open', 'closed_reverted' ) );
		self::none( self::closed_texts( $run ), self::LICENCE );
		self::refused( self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => $run ) ), 'ab_mcp_sync_revert_no_writer' );
	}

	/**
	 * Prüft: Pro runs with its licence, and only the plugin of what a run wrote is
	 * off on this site: each text of the run and the refused plan name the plugin
	 * and not the licence; beside a step that goes back they say so of the other
	 * steps. Where another step needs the writers of Pro, they name the licence.
	 * Sonst: a person with a licence that runs is told to renew it.
	 */
	public function testARunThatWaitsForItsPluginNamesThePluginAndNotTheLicence(): void {
		$popup = self::write( 'post', 21 );
		$popup['parts']['object']['identity']['post_type'] = 'popup';
		$writers = new ReflectionProperty( \AB_MCP_Sync_Writers::class, 'writers' );
		$before  = $writers->getValue();
		$user    = get_current_user_id();
		wp_set_current_user( (int) get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] );
		// What Pro with its licence registers; nothing here writes with it.
		$writers->setValue( null, array( 'post' => array( 'wp_block' => \AB_MCP_Sync_Post_Writer::class ) + $before['post'] ) + $before );
		try {
			$run   = self::closed( array( $popup ) );
			$texts = self::closed_texts( $run );
			// The details have the sentence of their row (class-transfer-view.php).
			unset( $texts['its details'] );
			$texts['plan'] = self::refused( self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => $run ) ), 'ab_mcp_sync_revert_no_writer' );
			self::none( $texts, 'Activate the plugin, then' );
			self::assertSame( array(), preg_grep( '/licence|other steps/', $texts ) );
			$mixed = self::get( self::closed( array( $popup, self::write( 'post', self::post() ) ) ) );
			self::assertStringEndsWith( 'Activate the plugin, then take them back. Its other steps do not need that plugin.', (string) AB_MCP_Sync_Revert::left_text( $mixed, AB_MCP_Sync_Revert::reach( $mixed ) ) );
			$other = self::get( self::closed( array( $popup, self::write( 'term', 22 ) ) ) );
			self::assertStringContainsString( self::LICENCE, (string) AB_MCP_Sync_Revert::left_text( $other, AB_MCP_Sync_Revert::reach( $other ) ) );
		} finally {
			$writers->setValue( null, $before );
			wp_set_current_user( $user );
		}
	}

	/**
	 * TW-5.
	 * Prüft: an interrupted run whose way back goes for none of its steps,
	 * of a term (none) and of the code without the entrance (z1): its status
	 * and its refusal, the line and the part of the page, the status of the
	 * page before it is settled (with the key) and without the key, the
	 * refusal of a new run, and the abort of the tool name only the close
	 * as checked, the code with «by hand»; the plan refuses.
	 * Sonst: the second answer refuses.
	 */
	public function testAnInterruptedRunWhoseWayBackGoesForNoneNamesOnlyTheCloseAsChecked(): void {
		foreach ( array(
			'term' => array( self::write( 'term', 14 ), array(), self::LICENCE, 'ab_mcp_sync_revert_no_writer' ),
			'code' => array( self::code_step(), self::CODE, 'by hand', 'ab_mcp_sync_revert_code' ),
		) as $case => list( $step, $plan, $goes, $code ) ) {
			$run   = self::made( 'push', array( $step ), array(), $plan );
			self::moved( $run, 1, 'begun' );
			$begun = AB_MCP_Transfer::run_status( self::get( $run ) )['next'];
			self::assertSame( 'interrupted', AB_MCP_Sync_Run::settle( self::get( $run ) )['state'], $case );
			$open  = self::get( $run );
			$view  = AB_MCP_Transfer::view();
			$texts = array(
				'status'       => AB_MCP_Sync_Run::way( $open ),
				'refusal'      => self::refused( self::gated( 'wp_site_push', array( 'action' => 'next', 'run_id' => $run ) ), 'ab_mcp_sync_run_interrupted' ),
				'line'         => wp_strip_all_tags( AB_MCP_Transfer_View::interrupted_line( $open ) ),
				// Without the line under the list, which holds for every run in it and leaves the licence to the details of each.
				'page'         => wp_strip_all_tags( AB_MCP_Transfer_View::html( $view ) ),
				'begun, key'   => $begun,
				'without key'  => AB_MCP_Transfer::way_without_key( $open, true ),
				'another run'  => self::call( AB_MCP_Sync_Run::class, 'another_open', $open )->get_error_message(),
				'tool abort'   => self::refused( self::gated( 'wp_site_push', array( 'action' => 'abort', 'run_id' => $run ) ), 'ab_mcp_sync_run_state' ),
			);
			foreach ( $texts as $where => $text ) {
				self::assertDoesNotMatchRegularExpression( '/' . preg_quote( 'or wp_site_revert', '/' ) . '|' . substr( self::WAY_B, 1 ), $text, "$case, $where: $text" );
				if ( in_array( $where, array( 'line', 'page' ), true ) ) {
					// What the person reads: check, then the one button; why its way back does not go only below it.
					self::assertStringContainsString( 'line' === $where ? 'Nothing more goes live until you have checked it.' : '2. Click Close as checked.', $text, "$case, $where" );
					self::assertSame( 'page' === $where, str_contains( $text, $goes ), "$case, $where: $text" );
					continue;
				}
				self::assertMatchesRegularExpression( '/close[sd]? (it|the run) as checked/', $text, "$case, $where" );
				self::assertStringContainsString( $goes, $text, "$case, $where" );
			}
			self::refused( self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => $run ) ), $code );
			self::assertTrue( AB_MCP_Sync_Run::set_state( $run, 'interrupted', 'closed_checked' ) );
		}
	}

	/**
	 * TW-7.
	 * Prüft: a way back of the code that stands still without the entrance
	 * (z2), in the run that wrote (reverting) and as a run of the type
	 * revert (open): way(), action=plan of wp_site_revert, the status of the
	 * page without the key and the abort of the tool name «Close as
	 * checked», never action=next or that it goes on once the key is here.
	 * Sonst: the tool and the page recommend a way that refuses.
	 */
	public function testAWayBackOfTheCodeThatStandsStillNamesCloseAsChecked(): void {
		$own = self::made( 'push', array( self::code_step(), self::code_step( 1, 1 ) ), array(), self::CODE );
		self::moved( $own, 1, 'done' );
		self::assertTrue( AB_MCP_Sync_Run::update_step( $own, 2, array( 'parts' => self::code_step( 1, $own )['parts'] ) ) );
		self::assertTrue( AB_MCP_Sync_Run::set_state( $own, 'open', 'reverting' ) );
		self::assertSame( 'z2', AB_MCP_Sync_Run::admin_close( self::get( $own ), AB_MCP_Sync_Run::steps( $own ) ) );
		$texts = array(
			'reverting: way()'       => AB_MCP_Sync_Run::way( self::get( $own ) ),
			'reverting: plan'        => self::refused( self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => $own ) ), 'ab_mcp_sync_revert_running' ),
			'reverting: without key' => AB_MCP_Transfer::way_without_key( self::get( $own ), false ),
			'reverting: tool abort'  => self::refused( self::gated( 'wp_site_push', array( 'action' => 'abort', 'run_id' => $own ) ), 'ab_mcp_sync_run_state' ),
		);
		self::assertTrue( AB_MCP_Sync_Run::set_state( $own, 'reverting', 'closed_checked' ) );

		$wrote = self::closed( array( self::code_step() ), self::CODE );
		$way   = self::made( 'revert', array( self::code_step( 1, $wrote ) ), array( $wrote ) );
		self::assertSame( 'z2', AB_MCP_Sync_Run::admin_close( self::get( $way ), AB_MCP_Sync_Run::steps( $way ) ) );
		$texts += array(
			'revert open: way()'       => AB_MCP_Sync_Run::way( self::get( $way ) ),
			'revert open: plan'        => self::refused( self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => $way ) ), 'ab_mcp_sync_revert_type' ),
			'revert open: without key' => AB_MCP_Transfer::way_without_key( self::get( $way ), false ),
		);
		foreach ( $texts as $where => $text ) {
			self::assertStringContainsString( '«Close as checked»', $text, $where );
			self::assertDoesNotMatchRegularExpression( '/action=next|goes on once/', $text, "$where: $text" );
		}
	}

	/**
	 * TW-6.
	 * Prüft: the same places for runs of a kind this installation writes
	 * (a post), and for a way back of the contents, give the words of
	 * before byte for byte; a run with no step left to take back as well
	 * (no licence named).
	 * Sonst: the runs of Free get a limit they do not have.
	 */
	public function testForTheKindsThisInstallationWritesEveryWayStaysAsBefore(): void {
		$tool = self::wrote( array( self::write( 'post', self::post() ) ) );
		$says = self::gated( 'wp_site_push', array( 'action' => 'abort', 'run_id' => $tool ) );
		self::assertIsArray( $says );
		self::assertSame( 'The run is closed as aborted. What its steps wrote stays as written (their pairs have the new bases). wp_site_revert with this run_id takes it back pair by pair.', $says['next'] );
		self::assertSame( 'The run is closed. wp_site_revert action=plan with this run_id plans the way back for its pairs.', AB_MCP_Sync_Run::way( self::get( $tool ) ) );
		self::assertSame( sprintf( 'The run %d is closed_aborted: no way back is running for it. Ask for its status (wp_site_push action=status); action=plan with this run_id plans one.', $tool ), self::refused( self::gated( 'wp_site_revert', array( 'action' => 'next', 'run_id' => $tool ) ), 'ab_mcp_sync_run_state' ) );
		self::assertStringContainsString( 'Under Details you see what you can undo, as long as its backup is kept.', self::list_page( $tool ) );
		self::assertStringContainsString( 'You can undo each change on its own.', self::run_page( $tool ) );
		self::assertStringNotContainsString( 'AlphaBridge Pro', self::run_page( $tool ) );
		$page = self::wrote( array( self::write( 'post', self::post() ) ) );
		self::assertStringStartsWith( sprintf( 'Run %d is closed as aborted. What its steps wrote stays as written; its pairs can be taken back one by one below. ', $page ), AB_MCP_Transfer::abort( $page ) );

		// Nothing left to take back: the words of before, no licence.
		$back = self::made( 'revert', array( self::code_step( 1, $tool ) ), array( $tool ) );
		self::moved( $back, 1, 'done' );
		self::assertTrue( AB_MCP_Sync_Run::set_state( $back, 'open', 'closed_reverted' ) );
		self::assertSame( 'The run is closed. wp_site_revert action=plan with this run_id plans the way back for its pairs.', AB_MCP_Sync_Run::way( self::get( $tool ) ) );

		// Interrupted: both ways, as before.
		$run   = self::made( 'push', array( self::write( 'post', self::post() ) ) );
		self::moved( $run, 1, 'begun' );
		$begun = AB_MCP_Transfer::run_status( self::get( $run ) )['next'];
		self::assertSame( sprintf( 'Step 1 of run %d was begun by a request that ended before it finished (the lock is no longer held): the next call that reads the run with the lock (wp_site_push action=status) marks it interrupted. Then a person closes it as checked on the page AlphaBridge → Staging, or wp_site_revert action=plan with its run_id leads its way back.', $run ), $begun );
		$open = AB_MCP_Sync_Run::settle( self::get( $run ) );
		self::assertStringContainsString( 'or wp_site_revert action=plan with this run_id begins its way back (confirmed with its token), which takes its own parts back', AB_MCP_Sync_Run::way( $open ) );
		self::assertStringContainsString( sprintf( 'Something was interrupted on this site (no. %d). Nothing more goes live until you have checked it.', $run ), wp_strip_all_tags( AB_MCP_Transfer_View::interrupted_line( $open ) ) );
		self::assertSame( sprintf( 'Run %d is interrupted, and no key of the staging site is confirmed here: a person reads its journal and closes it as checked on the page AlphaBridge → Staging (nothing is written). Leading its way back waits until the key is confirmed again there.', $run ), AB_MCP_Transfer::way_without_key( $open, true ) );
		self::assertStringContainsString( 'or wp_site_revert with its run_id takes its own parts back; then a new run can begin.', self::call( AB_MCP_Sync_Run::class, 'another_open', $open )->get_error_message() );
		self::assertStringContainsString( sprintf( 'Only an open run is aborted; this run is interrupted. An interrupted run is closed as checked by a person on the page AlphaBridge → Staging, or wp_site_revert action=plan with its run_id leads its way back on or begins it;' ), self::refused( self::gated( 'wp_site_push', array( 'action' => 'abort', 'run_id' => $run ) ), 'ab_mcp_sync_run_state' ) );
		self::assertTrue( AB_MCP_Sync_Run::set_state( $run, 'interrupted', 'closed_checked' ) );

		// A way back of the contents that stands still: as before.
		$wrote = self::closed( array( self::write( 'post', self::post() ) ) );
		$way   = self::made( 'revert', array( self::code_step( 1, $wrote ) ), array( $wrote ) );
		self::assertSame( 'Go on with wp_site_revert action=next.', AB_MCP_Sync_Run::way( self::get( $way ) ) );
		self::assertSame( sprintf( 'The way back of run %d waits: no key of the staging site is confirmed here. It goes on once a person confirms the key again on the page AlphaBridge → Staging.', $way ), AB_MCP_Transfer::way_without_key( self::get( $way ), false ) );
		self::assertStringEndsWith( 'go on with action=next.', self::refused( self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => $way ) ), 'ab_mcp_sync_revert_type' ) );
	}

	/* ------------------------------------------- part 8.1b: the period */

	/** The keep_until of run $run set to $until, as a row of before (a later period, or 0). */
	private static function kept_until( int $run, int $until ): void {
		global $wpdb;
		self::assertNotFalse( $wpdb->update( AB_MCP_Sync_Schema::table( 'runs' ), array( 'keep_until' => $until ), array( 'run_id' => $run ) ) );
	}

	/** The days of the filter ab_mcp_staging_backup_days for the case: a number, or a value that is none. */
	private static function filter_days( $days ): void {
		remove_all_filters( AB_MCP_Protected_Store::BACKUP_DAYS_FILTER );
		if ( null !== $days ) {
			add_filter( AB_MCP_Protected_Store::BACKUP_DAYS_FILTER, static fn() => $days );
		}
	}

	/** Two code runs whose way back stands still (z2): the run that wrote with keep_until $until, and its way back. */
	private static function standing_way_back( int $until ): array {
		$wrote = self::closed( array( self::code_step() ), self::CODE );
		self::kept_until( $wrote, $until );
		$way = self::made( 'revert', array( self::code_step( 1, $wrote ) ), array( $wrote ) );
		self::assertSame( 'z2', AB_MCP_Sync_Run::admin_close( self::get( $way ), AB_MCP_Sync_Run::steps( $way ) ) );
		return array( $wrote, $way );
	}

	/** The sentence of a stored period: the date of the row. */
	private static function until_of( int $run ): string {
		$until = (int) self::get( $run )['keep_until'];
		self::assertGreaterThan( 0, $until );
		return 'kept until ' . wp_date( 'Y-m-d H:i', $until ) . '.';
	}

	/**
	 * TW-1.
	 * Prüft: before the click, next to «Abort» and «Close as checked»
	 * (interrupted, and a way back of the code that stands still, z2, in
	 * the list and in the refusal of the abort), the period the close will
	 * store: 7 days, 30 with the filter, none stored where the filter gives
	 * no whole number (never «7 days» then); for z2 the later period of
	 * the run that wrote with its date, and its 0 as no period; the
	 * addition that the period ends the way back even with a licence for a
	 * run with kinds without a writer, not for a run only of the code.
	 * Sonst: he clicks without knowing when the way back is gone.
	 */
	public function testBeforeTheClickThePeriodTheCloseStores(): void {
		$open = self::wrote( array( self::write( 'post', self::post() ) ) );
		foreach ( array( 7 => null, 30 => 30 ) as $kept => $days ) {
			self::filter_days( $days );
			self::assertStringContainsString( "Closed now, the backups for its way back are kept $kept days after the close.", wp_strip_all_tags( self::list_page( $open ) ) );
		}
		self::filter_days( 'thirty' );
		$none = wp_strip_all_tags( self::list_page( $open ) );
		self::assertStringContainsString( 'Closed now, no period is stored for the backups for its way back', $none );
		self::assertStringNotContainsString( 'days after the close', $none );
		self::filter_days( null );
		self::assertStringNotContainsString( 'not even once the licence is renewed', self::list_page( $open ) );
		self::assertTrue( AB_MCP_Sync_Run::set_state( $open, 'open', 'closed_aborted' ) );
		$term = self::wrote( array( self::write( 'term', 21 ) ) );
		self::assertStringContainsString( 'not even once the licence is renewed', wp_strip_all_tags( self::list_page( $term ) ) );
		self::assertTrue( AB_MCP_Sync_Run::set_state( $term, 'open', 'closed_aborted' ) );

		$run = self::made( 'push', array( self::write( 'post', self::post() ) ) );
		self::moved( $run, 1, 'begun' );
		AB_MCP_Sync_Run::settle( self::get( $run ) );
		self::assertStringContainsString( 'Closed now, the backups for its way back are kept 7 days after the close.', wp_strip_all_tags( AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() ) ) );
		self::assertTrue( AB_MCP_Sync_Run::set_state( $run, 'interrupted', 'closed_checked' ) );

		$later = time() + 40 * DAY_IN_SECONDS;
		list( , $way ) = self::standing_way_back( $later );
		$texts = array(
			'list'  => wp_strip_all_tags( self::list_page( $way ) ),
			'abort' => AB_MCP_Transfer::abort( $way )->get_error_message(),
		);
		foreach ( $texts as $where => $text ) {
			self::assertStringContainsString( 'Closed now, the backups for its way back are kept until ' . wp_date( 'Y-m-d H:i', $later ) . '.', $text, $where );
			self::assertStringNotContainsString( 'not even once the licence is renewed', $text, $where );
			self::assertStringNotContainsString( 'at least', $text, $where );
		}
		self::assertTrue( AB_MCP_Sync_Run::set_state( $way, 'open', 'closed_checked' ) );
		list( , $way ) = self::standing_way_back( 0 );
		self::assertStringContainsString( 'Closed now, no period is stored for the backups for its way back', AB_MCP_Transfer::abort( $way )->get_error_message() );
		self::assertTrue( AB_MCP_Sync_Run::set_state( $way, 'open', 'closed_checked' ) );
	}

	/**
	 * TW-2.
	 * Prüft: after the close, the answers of the abort, of the close as
	 * checked (plain, z1, z2 as a way back of its own and in the run that
	 * wrote) name the date of the stored row, with the clock of the close
	 * moved, so that the row differs from time() + 7 days; z2 keeps the
	 * later period of the run that wrote, and its 0 is said as no period;
	 * a filter without a whole number stores 0, said as no period.
	 * Sonst: the answer and the page name different periods.
	 */
	public function testAfterTheCloseThePeriodOfTheStoredRow(): void {
		AB_MCP_Sync_Run::$clock = static fn() => time() - 3 * DAY_IN_SECONDS;
		try {
			$abort = self::wrote( array( self::write( 'post', self::post() ) ) );
			$says  = AB_MCP_Transfer::abort( $abort );
			self::assertNotSame( time() + 7 * DAY_IN_SECONDS, (int) self::get( $abort )['keep_until'] );
			self::assertStringEndsWith( 'The backups for its way back are ' . self::until_of( $abort ), $says );

			foreach ( array( 'plain' => array( self::write( 'post', self::post() ), array() ), 'z1' => array( self::code_step(), self::CODE ) ) as $case => list( $step, $plan ) ) {
				$run = self::made( 'push', array( $step ), array(), $plan );
				self::moved( $run, 1, 'begun' );
				$open = AB_MCP_Sync_Run::settle( self::get( $run ) );
				$says = AB_MCP_Transfer::close_checked( $run, AB_MCP_Sync_Run::interruption_print( $open, AB_MCP_Sync_Run::steps( $run ) ), true );
				self::assertIsString( $says, $case );
				self::assertStringEndsWith( 'The backups for its way back are ' . self::until_of( $run ), $says, $case );
			}

			$later = time() + 40 * DAY_IN_SECONDS;
			foreach ( array( 'later' => $later, 'shorter' => time() - 10 * DAY_IN_SECONDS, 'none' => 0 ) as $case => $until ) {
				list( $wrote, $way ) = self::standing_way_back( $until );
				$says = AB_MCP_Transfer::close_checked( $way, AB_MCP_Transfer::run_row( self::get( $way ), null )['checked'], true );
				self::assertIsString( $says, $case );
				self::assertStringContainsString( 'and the key of the staging site is confirmed', $says, $case );
				if ( 0 === $until ) {
					self::assertSame( 0, (int) self::get( $wrote )['keep_until'] );
					self::assertStringEndsWith( 'No period is stored for the backups for its way back: the clean-up keeps them as long as the run that wrote is there.', $says );
					continue;
				}
				self::assertSame( 'later' === $case ? $later : (int) self::get( $way )['keep_until'], (int) self::get( $wrote )['keep_until'], $case );
				self::assertStringEndsWith( 'The backups for its way back are ' . self::until_of( $wrote ), $says, $case );
			}

			$own = self::made( 'push', array( self::code_step(), self::code_step( 1, 1 ) ), array(), self::CODE );
			self::moved( $own, 1, 'done' );
			self::assertTrue( AB_MCP_Sync_Run::update_step( $own, 2, array( 'parts' => self::code_step( 1, $own )['parts'] ) ) );
			self::assertTrue( AB_MCP_Sync_Run::set_state( $own, 'open', 'reverting' ) );
			$says = AB_MCP_Transfer::close_checked( $own, AB_MCP_Transfer::run_row( self::get( $own ), null )['checked'], true );
			self::assertIsString( $says );
			self::assertStringEndsWith( 'The backups for its way back are ' . self::until_of( $own ), $says );

			self::filter_days( 'thirty' );
			$run = self::made( 'push', array( self::write( 'post', self::post() ) ) );
			self::moved( $run, 1, 'begun' );
			$open = AB_MCP_Sync_Run::settle( self::get( $run ) );
			$says = AB_MCP_Transfer::close_checked( $run, AB_MCP_Sync_Run::interruption_print( $open, AB_MCP_Sync_Run::steps( $run ) ), true );
			self::assertSame( 0, (int) self::get( $run )['keep_until'] );
			self::assertStringContainsString( 'This run has no stored period for its backups', $says );
		} finally {
			AB_MCP_Sync_Run::$clock = null;
			self::filter_days( null );
		}
	}
	/* ------------------------------------------------- R3 of the branch */

	/** A write step that changed an object that was there (its way back reads the backup). */
	private static function changed( string $kind, int $ref ): array {
		$step                          = self::write( $kind, $ref );
		$step['parts']['object']['op'] = 'update';
		return $step;
	}

	/**
	 * R3-1.
	 * Prüft: an interrupted way back of the code that had begun, without
	 * the entrance (z1), in the run that wrote and as a run of its own:
	 * its status and refusal, the line and the part of the page, the
	 * status before it is settled, without the key, the refusal of a new
	 * run and the abort of the tool name only the close as checked and
	 * «by hand», never the plan; the plan refuses.
	 * Sonst: the tool sends him to a plan that refuses.
	 */
	public function testAnInterruptedWayBackOfTheCodeNamesOnlyTheCloseAsChecked(): void {
		foreach ( array( 'own', 'revert' ) as $case ) {
			if ( 'own' === $case ) {
				$run = self::made( 'push', array( self::code_step(), self::code_step( 1, 1 ) ), array(), self::CODE );
				self::moved( $run, 1, 'done' );
				self::assertTrue( AB_MCP_Sync_Run::update_step( $run, 2, array( 'parts' => self::code_step( 1, $run )['parts'] ) ) );
				self::assertTrue( AB_MCP_Sync_Run::set_state( $run, 'open', 'reverting' ) );
				self::moved( $run, 2, 'begun' );
			} else {
				$wrote = self::closed( array( self::code_step() ), self::CODE );
				$run   = self::made( 'revert', array( self::code_step( 1, $wrote ) ), array( $wrote ) );
				self::moved( $run, 1, 'begun' );
			}
			$begun  = AB_MCP_Transfer::run_status( self::get( $run ) )['next'];
			$no_key = AB_MCP_Transfer::way_without_key( self::get( $run ), true );
			self::assertSame( 'interrupted', AB_MCP_Sync_Run::settle( self::get( $run ) )['state'], $case );
			$open = self::get( $run );
			self::assertSame( 'z1', AB_MCP_Sync_Run::admin_close( $open, AB_MCP_Sync_Run::steps( $run ) ), $case );
			$texts = array(
				'status'      => AB_MCP_Sync_Run::way( $open ),
				'refusal'     => self::refused( self::gated( 'wp_site_push', array( 'action' => 'next', 'run_id' => $run ) ), 'ab_mcp_sync_run_interrupted' ),
				'line'        => wp_strip_all_tags( AB_MCP_Transfer_View::interrupted_line( $open ) ),
				'page'        => wp_strip_all_tags( self::call( AB_MCP_Transfer_View::class, 'interrupted_html', AB_MCP_Transfer::view()['interrupted'] ) ),
				'begun, key'  => $begun,
				'begun, none' => $no_key,
				'without key' => AB_MCP_Transfer::way_without_key( $open, true ),
				'another run' => self::call( AB_MCP_Sync_Run::class, 'another_open', $open )->get_error_message(),
				'tool abort'  => self::refused( self::gated( 'wp_site_push', array( 'action' => 'abort', 'run_id' => $run ) ), 'ab_mcp_sync_run_state' ),
			);
			foreach ( $texts as $where => $text ) {
				self::assertDoesNotMatchRegularExpression( '/' . preg_quote( 'or wp_site_revert', '/' ) . '|' . substr( self::WAY_B, 1 ), $text, "$case, $where: $text" );
				if ( in_array( $where, array( 'line', 'page' ), true ) ) {
					// What the person reads: check, then the one button; why its way back does not go only below it.
					self::assertStringContainsString( 'line' === $where ? 'Nothing more goes live until you have checked it.' : '2. Click Close as checked.', $text, "$case, $where" );
					self::assertSame( 'page' === $where, str_contains( $text, 'by hand' ), "$case, $where: $text" );
					continue;
				}
				self::assertMatchesRegularExpression( '/close[sd]? (it|the run) as checked/', $text, "$case, $where" );
				self::assertStringContainsString( 'by hand', $text, "$case, $where" );
			}
			self::refused( self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => $run ) ), 'ab_mcp_sync_revert_code' );
			self::assertTrue( AB_MCP_Sync_Run::set_state( $run, 'interrupted', 'closed_checked' ) );
		}
	}

	/**
	 * R3-2.
	 * Prüft: the abort by the tool of a way back of its own (type revert,
	 * open) names the run that wrote, never «this run_id» (the plan refuses
	 * a run of the way back): of the code without the entrance the hand,
	 * of a post the plan of the run that wrote, which goes.
	 * Sonst: the answer names a run number the plan refuses.
	 */
	public function testTheAbortOfAWayBackOfItsOwnNamesTheRunThatWrote(): void {
		foreach ( array( 'code' => 'by hand', 'post' => 'wp_site_revert action=plan with run_id %d, the run that wrote' ) as $case => $goes ) {
			if ( 'code' === $case ) {
				list( $wrote, $way ) = self::standing_way_back( time() + 7 * DAY_IN_SECONDS );
			} else {
				$wrote = self::closed( array( self::write( 'post', self::post() ) ) );
				$way   = self::made( 'revert', array( self::code_step( 1, $wrote ) ), array( $wrote ) );
			}
			$says = self::gated( 'wp_site_push', array( 'action' => 'abort', 'run_id' => $way ) );
			self::assertIsArray( $says, $case . ': ' . ( is_wp_error( $says ) ? $says->get_error_message() : '' ) );
			self::assertStringNotContainsString( 'this run_id', $says['next'], $case );
			self::assertStringContainsString( sprintf( $goes, $wrote ), $says['next'], $case );
			self::assertStringContainsString( "run $wrote", str_replace( 'run_id ', 'run ', $says['next'] ), $case );
			self::refused( self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => $way ) ), 'ab_mcp_sync_revert_type' );
		}
		self::assertIsArray( self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => $wrote ) ) );
	}

	/**
	 * R3-3 (round 2).
	 * Prüft: the status of a closed mixed run (a term no writer here writes
	 * and a post, each an object that was there) on a site without a
	 * protected store (no id, no proof): reach(), the end of a check, way()
	 * and action=next of wp_site_revert make no folder of the store and no
	 * option of it; the plan, which asks the store, refuses with
	 * ab_mcp_sync_revert_backups_gone and the hand.
	 * Sonst: a status sets the store up.
	 */
	public function testTheStatusOfARunWritesNothingIntoTheStore(): void {
		global $wpdb;
		$run     = self::closed( array( self::changed( 'term', 31 ), self::changed( 'post', self::post() ) ) );
		$options = array( AB_MCP_Protected_Store::OPTION_ID, AB_MCP_Protected_Store::OPTION_PROOF );
		$read    = static fn( string $option ) => $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $option ) );
		$kept    = array();
		foreach ( $options as $option ) {
			$kept[ $option ] = $read( $option );
			delete_option( $option );
		}
		AB_MCP_Protected_Store::forget();
		$up      = (string) wp_upload_dir( null, false )['basedir'];
		$folders = static fn(): array => array_merge( glob( dirname( untrailingslashit( ABSPATH ) ) . '/' . AB_MCP_Protected_Store::PARENT . '/*' ) ?: array(), glob( $up . '/' . AB_MCP_Protected_Store::UPLOADS_PREFIX . '*' ) ?: array() );
		$before  = $folders();
		try {
			$reach = AB_MCP_Sync_Revert::reach( self::get( $run ) );
			self::assertSame( 'some', $reach['back'] );
			AB_MCP_Sync_Revert::left_text( self::get( $run ), $reach );
			AB_MCP_Sync_Run::way( self::get( $run ) );
			self::refused( self::gated( 'wp_site_revert', array( 'action' => 'next', 'run_id' => $run ) ), 'ab_mcp_sync_run_state' );
			foreach ( $options as $option ) {
				self::assertNull( $read( $option ), $option );
			}
			self::assertSame( $before, $folders() );
		} finally {
			foreach ( $kept as $option => $value ) {
				delete_option( $option );
				if ( null !== $value ) {
					add_option( $option, maybe_unserialize( $value ), '', false );
				}
			}
			AB_MCP_Protected_Store::forget();
		}
		self::assertStringContainsString( 'put back by hand in wp-admin', self::refused( self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => $run ) ), 'ab_mcp_sync_revert_backups_gone' ) );
	}

	/**
	 * R3-4 (round 2).
	 * Prüft: a plain close as checked of an interrupted way back of its own
	 * (a post) whose run that wrote has the period 0: before the click and
	 * after it, with the clock of the close moved, the backups belong to
	 * the run that wrote, and no period or date is named.
	 * Sonst: the page promises a period of backups the close does not set.
	 */
	public function testAPlainCloseOfAWayBackOfItsOwnNamesNoPeriod(): void {
		AB_MCP_Sync_Run::$clock = static fn() => time() - 3 * DAY_IN_SECONDS;
		try {
			$wrote = self::closed( array( self::write( 'post', self::post() ) ) );
			self::kept_until( $wrote, 0 );
			$way = self::made( 'revert', array( self::code_step( 1, $wrote ) ), array( $wrote ) );
			self::moved( $way, 1, 'begun' );
			$open = AB_MCP_Sync_Run::settle( self::get( $way ) );
			self::assertSame( 'interrupted', $open['state'] );
			self::assertNull( AB_MCP_Sync_Run::admin_close( $open, AB_MCP_Sync_Run::steps( $way ) ) );
			self::assertSame( self::OWN, AB_MCP_Transfer::ahead( $open ) );
			$says = AB_MCP_Transfer::close_checked( $way, AB_MCP_Sync_Run::interruption_print( $open, AB_MCP_Sync_Run::steps( $way ) ), true );
			self::assertIsString( $says, is_wp_error( $says ) ? $says->get_error_message() : '' );
			self::assertStringEndsWith( ' ' . self::OWN, $says );
			self::assertStringNotContainsString( 'kept', $says );
			self::assertSame( 0, (int) self::get( $wrote )['keep_until'] );
		} finally {
			AB_MCP_Sync_Run::$clock = null;
		}
	}

	/**
	 * R3-5.
	 * Prüft: a run of the code without the entrance aborted before its
	 * first step: the abort of the tool, way() and action=next of
	 * wp_site_revert say there is nothing to take back, never the plan;
	 * the plan refuses.
	 * Sonst: the answer names a way back that refuses.
	 */
	public function testACodeRunAbortedBeforeItsFirstStepHasNothingToTakeBack(): void {
		$run  = self::made( 'push', array( self::code_step() ), array(), self::CODE );
		$says = self::gated( 'wp_site_push', array( 'action' => 'abort', 'run_id' => $run ) );
		self::assertIsArray( $says );
		self::none(
			array(
				'tool abort'  => $says['next'],
				'way()'       => AB_MCP_Sync_Run::way( self::get( $run ) ),
				'revert next' => self::refused( self::gated( 'wp_site_revert', array( 'action' => 'next', 'run_id' => $run ) ), 'ab_mcp_sync_run_state' ),
			),
			'nothing to take back'
		);
		self::refused( self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => $run ) ), 'ab_mcp_sync_revert_code' );
	}
}
