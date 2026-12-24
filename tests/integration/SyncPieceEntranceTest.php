<?php
/**
 * The entrance of the person for one piece (the partial takeover, T1 of
 * plan-t1t2.md) on two WordPress sites, as SyncSinglePieceTest (B the
 * staging site, A this process, SyncMediaHelpers). What the entrance in
 * wp-admin makes carries the connection person, with the switch of
 * AB_MCP_Staging_Gate::as_person() open; the helpers here make the report,
 * the packages and the run of the person with that switch open, as the
 * fetching of T5 will.
 *
 * - T1-2 (e) (P1a, E3): the same account without a token over the tool, as
 *   the WordPress adapter calls it, neither runs nor reads what the person
 *   made: next, step, status and abort of the run of the person,
 *   wp_site_diff with the person's report and with the person's packages
 *   are refused, and nothing is written; with the switch open the run takes
 *   its step. The switch opens only without a token and with
 *   manage_options, and it is closed after it, also where its function
 *   throws, and as it was after one opened inside it.
 * - T1-2 (a) to (d) (P1b, E1): only a click with manage_options, as a
 *   POST, with the nonce bound to the report and the entry, and confirmed
 *   true after it, begins the run of the person; else nothing begins.
 * - T1-3 (a) to (d) (P1b, E2): a click on a form whose plan changed since
 *   the page was loaded (the target here, the report, the verdict, a bound
 *   target) begins nothing and writes nothing.
 * - T1-1 (P2, the normal case from the click to this site): the click takes
 *   the piece of T2-1 and a paired page with a new image over in one
 *   request, the run of the person closed through go_on(), its sentence
 *   naming what the piece left out and what this site keeps there; «Back»
 *   without the switch lays the new post into the trash (its image a rest
 *   with the way, its pair residual) and sets the page as it was.
 * - T1-4 (P2, several requests): a request whose time carries one call says
 *   the takeover goes on; the list of the runs shows it with its steps and
 *   the form «Go on with the takeover», whose POST closes it; another piece
 *   meanwhile is refused with the way; a way back keeps its label.
 * - T1-5 (P2, the way of an error, T3 Nos. 1 and 5): while another request
 *   holds the lock, a second click and «Go on» are busy; a request that ends
 *   inside the write step leaves the run interrupted on the page with its
 *   journal, closed as checked there, and its step taken back.
 * - T1-6 (P3): the entrance reads the report of the person, with the switch
 *   open: none, one of another connection (the AI, another account, the
 *   same account over the tool), a stale and an expired one of the person
 *   each give the refusal of find() and never a run; a report of the person
 *   stays its report where one of the tool is younger (the last report of
 *   the page); packages of another connection and none give the same
 *   refusal, an incomplete one and one for another report each their own.
 * - T1-7 (P3): what the entrance names for a piece is what the click checks
 *   and the run does: the piece of T2-1 without the file of its image is
 *   refused as the click refuses it, the page under a new parent page is
 *   held back with its name and the click refuses it so; nothing is
 *   written and wp_staging_status stays as it was; with the file the form
 *   is the state the click takes, its image goes with it and the run
 *   leaves out what the page named.
 * - T1-8 (closing fix of T1): the click whose run closes with findings in
 *   its request goes back to the page with that run, and the page shows
 *   its steps, which the sentence of the outcome points to.
 * - T1-9 (closing fix of T1): while the run of a piece is open, the page
 *   offers no form for that piece but names the run and the way on; the
 *   same form clicked again, after the run wrote, goes on with that run.
 * - T1-10 (F4 a of the review at the end of T1): the form of a piece
 *   clicked again while its run is closed or gone after the plan of the
 *   click named it begins no run and writes nothing.
 * - T1-3 (e) to (g) (1E P2): a writer of terms registered since the report
 *   stops each piece whose category or tag it would now take along, on the
 *   page and at the click; a new report takes it along.
 * - T1-7 (b) (1E P2): the page offers posts, pages and images as pieces,
 *   and what goes with one is what the plan writes.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_Admin;
use AB_MCP_Auth;
use AB_MCP_Change_Lock;
use AB_MCP_IT_Sites;
use AB_MCP_IT_Sync_Steps;
use AB_MCP_Protected_Store;
use AB_MCP_Staging_Gate;
use AB_MCP_Sync_Anchor;
use AB_MCP_Sync_Canon;
use AB_MCP_Sync_Engine;
use AB_MCP_Sync_Import;
use AB_MCP_Sync_Pairs;
use AB_MCP_Sync_Proposal;
use AB_MCP_Sync_Push;
use AB_MCP_Sync_Report;
use AB_MCP_Sync_Resources;
use AB_MCP_Sync_Revert;
use AB_MCP_Sync_Run;
use AB_MCP_Sync_Schema;
use AB_MCP_Sync_Writers;
use AB_MCP_Transfer;
use AB_MCP_Transfer_View;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;

/**
 * A writer of this test in the place of the writers of Pro (term, menu,
 * option, …): a case registers it after or before the report and restores
 * the table of the writers. No case here writes with it.
 */
final class SyncPieceEntranceTestWriter {
}

final class SyncPieceEntranceTest extends TestCase {

	use SyncMediaHelpers;

	/** A function with the switch of the person open: what it returns, asserted as made. */
	private static function as_person( callable $run ) {
		$made = AB_MCP_Staging_Gate::as_person( $run );
		self::assertNotInstanceOf( \WP_Error::class, $made, is_wp_error( $made ) ? $made->get_error_message() : '' );
		return $made;
	}

	/** The states of the steps of a run, by seq. */
	private static function step_states( int $run_id ): array {
		$steps = AB_MCP_Sync_Run::steps( $run_id );
		self::assertIsArray( $steps );
		return array_column( $steps, 'state', 'seq' );
	}

	/** The runs of this site, closed ones as well. */
	private static function runs(): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM `' . AB_MCP_Sync_Schema::table( 'runs' ) . '`' ); // phpcs:ignore WordPress.DB
	}

	/** The state of the form of a piece, as the page computes it with the switch open. */
	private static function shown( string $report_id, int $n ): string {
		$plan = self::as_person( static fn() => AB_MCP_Sync_Push::plan_for_person( array( 'report_id' => $report_id, 'entry' => $n ) ) );
		self::assertMatchesRegularExpression( '/^[0-9a-f]{64}$/', (string) $plan['form'] );
		return (string) $plan['form'];
	}

	/** The report and the packages of these entries, made by the person (the switch open), with the number of the piece. */
	private static function fetched( array $names ): array {
		$made      = self::as_person( static fn(): array => self::planned( $names ) );
		$made['n'] = (int) self::entry( $made['report']['all'], $names[0] )['n'];
		return $made;
	}

	/**
	 * A form sent to its handler (admin-post.php; the piece's by default), as
	 * $method: how it ended, die or redirect, with its text or address.
	 */
	private static function took( array $post, string $method = 'POST', string $handler = 'handle_transfer_take' ): array {
		$die      = static fn() => static function ( $message ) {
			throw new RuntimeException( 'die:' . ( is_wp_error( $message ) ? $message->get_error_message() : (string) $message ) );
		};
		$redirect = static function ( $location ) {
			throw new RuntimeException( 'redirect:' . (string) $location );
		};
		$before = $_SERVER['REQUEST_METHOD'] ?? null;
		add_filter( 'wp_die_handler', $die );
		add_filter( 'wp_redirect', $redirect );
		$_SERVER['REQUEST_METHOD'] = $method;
		$_POST                     = $post;
		$_REQUEST                  = $post;
		try {
			( new AB_MCP_Admin() )->$handler();
		} catch ( RuntimeException $e ) {
			return explode( ':', $e->getMessage(), 2 );
		} finally {
			remove_filter( 'wp_die_handler', $die );
			remove_filter( 'wp_redirect', $redirect );
			$_POST    = array();
			$_REQUEST = array();
			if ( null === $before ) {
				unset( $_SERVER['REQUEST_METHOD'] );
			} else {
				$_SERVER['REQUEST_METHOD'] = $before;
			}
		}
		self::fail( 'The handler ended without dying or a redirect.' );
	}

	/* -------------------------------------------------------- T1-2 (e) */

	/**
	 * T1-2 (e). Prüft: the run of a piece, its report and its packages made
	 * by a person through the entrance (the switch open) are foreign to the
	 * same account without a token over the tool, as the WordPress adapter
	 * calls it: wp_site_push next, step, status and abort of the run, and
	 * wp_site_diff with its report and with its packages, are each refused
	 * with the way; the run, its steps, the reports and this site stay as
	 * they were; with the switch open the run takes its step. The switch
	 * opens only without a token and with manage_options, and is closed
	 * after it, also where its function throws, and as it was after one
	 * opened inside it.
	 * Sonst: an AI with the account of the person runs the takeover of the
	 * person on to this site, or reads what the page showed the person.
	 */
	public function testTheSameAccountOverTheToolNeitherRunsNorReadsWhatThePersonMade(): void {
		self::pair();
		self::paired( self::staged() );
		self::herbstfest();
		$made   = self::as_person(
			static function (): array {
				return array(
					'inventory' => self::staged(),
					'run'       => self::piece( 'herbstfest', array( 'attachment:2026/10/herbst.jpg' ) ),
				);
			}
		);
		$run_id = (int) $made['run']['run_id'];
		$run    = AB_MCP_Sync_Run::get( $run_id );
		self::assertIsArray( $run );
		$steps   = self::step_states( $run_id );
		$reports = AB_MCP_Protected_Store::groups( 'reports' );
		self::assertIsArray( $reports );
		$files = self::uploads_of( 'a' );

		foreach ( array( 'next', 'step', 'status', 'abort' ) as $action ) {
			$answer = self::gated( 'wp_site_push', array( 'action' => $action, 'run_id' => $run_id ) + ( 'step' === $action ? array( 'seq' => 1 ) : array() ) );
			self::assertInstanceOf( \WP_Error::class, $answer, $action . ': ' . json_encode( $answer ) );
			self::assertSame( 'ab_mcp_sync_run_foreign', $answer->get_error_code(), $action . ': ' . $answer->get_error_message() );
		}
		$read = self::gated( 'wp_site_diff', array( 'report_id' => (string) $run['plan']['report_id'] ) );
		self::assertInstanceOf( \WP_Error::class, $read, (string) json_encode( $read ) );
		self::assertSame( 'ab_mcp_sync_report_foreign', $read->get_error_code(), $read->get_error_message() );
		$read = self::gated( 'wp_site_diff', array( 'packages' => $made['inventory'] ) );
		self::assertInstanceOf( \WP_Error::class, $read, (string) json_encode( $read ) );
		self::assertSame( 'ab_mcp_sync_import_unknown', $read->get_error_code(), $read->get_error_message() );

		self::assertSame( 'open', AB_MCP_Sync_Run::get( $run_id )['state'], 'The run as it was.' );
		self::assertSame( $steps, self::step_states( $run_id ), 'No step taken.' );
		self::assertSame( $reports, AB_MCP_Protected_Store::groups( 'reports' ), 'No report made.' );
		self::assertNull( get_page_by_path( 'herbstfest', OBJECT, 'post' ), 'Nothing of the piece on this site.' );
		self::assertSame( $files, self::uploads_of( 'a' ) );

		$step = self::as_person( static fn() => AB_MCP_Sync_Push::call( array( 'action' => 'next', 'run_id' => $run_id ) ) );
		self::assertIsArray( $step );
		self::assertNotSame( $steps, self::step_states( $run_id ), 'With the switch open the run of the person takes its step.' );

		// The switch: open only for its function, as it was after one inside it.
		self::assertSame( 'user', AB_MCP_Staging_Gate::connection()['kind'] );
		$kinds = self::as_person(
			static function (): array {
				$inner = self::as_person( static fn() => AB_MCP_Staging_Gate::connection() );
				return array( $inner, AB_MCP_Staging_Gate::connection() );
			}
		);
		$person = array(
			'kind' => 'person',
			'id'   => (string) get_current_user_id(),
		);
		self::assertSame( array( $person, $person ), $kinds );
		try {
			AB_MCP_Staging_Gate::as_person(
				static function () {
					throw new RuntimeException( 'within' );
				}
			);
			self::fail( 'The exception goes through.' );
		} catch ( RuntimeException $e ) {
			self::assertSame( 'within', $e->getMessage() );
		}
		self::assertSame( 'user', AB_MCP_Staging_Gate::connection()['kind'], 'Closed after its function threw.' );

		// It opens only without a token and with manage_options.
		$ran    = false;
		$mark   = static function () use ( &$ran ) {
			$ran = true;
		};
		$admin  = get_current_user_id();
		$editor = wp_insert_user(
			array(
				'user_login' => 'redaktor-eingang',
				'user_pass'  => wp_generate_password(),
				'role'       => 'editor',
			)
		);
		self::assertIsInt( $editor );
		wp_set_current_user( $editor );
		try {
			$refused = AB_MCP_Staging_Gate::as_person( $mark );
		} finally {
			wp_set_current_user( $admin );
		}
		self::assertSame( 'ab_mcp_staging_person', is_wp_error( $refused ) ? $refused->get_error_code() : null );
		$token = new ReflectionProperty( AB_MCP_Auth::class, 'current_token_hash' );
		$token->setValue( null, str_repeat( 'a', 64 ) );
		try {
			$refused = AB_MCP_Staging_Gate::as_person( $mark );
		} finally {
			$token->setValue( null, '' );
		}
		self::assertSame( 'ab_mcp_staging_person', is_wp_error( $refused ) ? $refused->get_error_code() : null );
		self::assertFalse( $ran, 'Its function does not run.' );
	}

	/* ---------------------------------------------------- T1-2 (a)-(d) */

	/**
	 * T1-2 (a) to (d). Prüft: the form of the piece of T2-1 (a post with a
	 * new image, its report and packages fetched by the person) sent to its
	 * handler begins the run of the person only with manage_options, as a
	 * POST, with the nonce bound to the report and the entry, and with
	 * confirmed true after it: (a) an editor with a nonce of their own,
	 * (b) a GET with the nonce, (c) no nonce, the nonce of another entry or
	 * of another report, (d) confirmed not true, or the switch of the person
	 * not open: each begins no run and writes nothing. The click with all of
	 * them begins one run, of the person (their account, the connection
	 * person), the piece with its image; with a time of the request that
	 * carries one call (T1-4) it runs the check, writes nothing yet and
	 * goes on.
	 * Sonst: an editor, a link from elsewhere or an AI with the account of
	 * the person begins a takeover to this site.
	 */
	public function testOnlyAClickWithTheRightAPostAndItsNonceBeginsTheRunOfThePerson(): void {
		self::pair();
		self::paired( self::staged() );
		self::herbstfest();
		$made      = self::fetched( array( 'post:herbstfest', 'attachment:2026/10/herbst.jpg' ) );
		$report_id = (string) $made['report']['report_id'];
		$n         = $made['n'];
		$image     = (int) self::entry( $made['report']['all'], 'attachment:2026/10/herbst.jpg' )['n'];
		$state     = self::shown( $report_id, $n );
		$files     = self::uploads_of( 'a' );
		$action    = 'ab_mcp_transfer_take_' . $report_id . '_' . $n;
		$post      = array(
			'report_id' => $report_id,
			'entry'     => (string) $n,
			'state'     => $state,
			'_wpnonce'  => wp_create_nonce( $action ),
		);
		$nothing   = static function ( string $case ) use ( $files ): void {
			self::assertSame( 0, self::runs(), $case . ': no run.' );
			self::assertNull( get_page_by_path( 'herbstfest', OBJECT, 'post' ), $case . ': nothing of the piece here.' );
			self::assertSame( $files, self::uploads_of( 'a' ), $case );
		};

		// (a) An editor, with a nonce of their own.
		$admin  = get_current_user_id();
		$editor = wp_insert_user(
			array(
				'user_login' => 'redaktor-klick',
				'user_pass'  => wp_generate_password(),
				'role'       => 'editor',
			)
		);
		self::assertIsInt( $editor );
		wp_set_current_user( $editor );
		try {
			$took = self::took( array( '_wpnonce' => wp_create_nonce( $action ) ) + $post );
		} finally {
			wp_set_current_user( $admin );
		}
		self::assertSame( array( 'die', 'Insufficient permissions.' ), $took );
		$nothing( '(a)' );

		// (b) A GET with the nonce in its address.
		$took = self::took( $post, 'GET' );
		self::assertSame( 'die', $took[0] );
		self::assertStringContainsString( 'work only from their buttons', $took[1] );
		$nothing( '(b)' );

		// (c) No nonce, the nonce of another entry, of another report.
		$other = array(
			'none'         => array_diff_key( $post, array( '_wpnonce' => true ) ),
			'other entry'  => array( '_wpnonce' => wp_create_nonce( 'ab_mcp_transfer_take_' . $report_id . '_' . $image ) ) + $post,
			'other report' => array( '_wpnonce' => wp_create_nonce( 'ab_mcp_transfer_take_' . str_repeat( 'a', 32 ) . '_' . $n ) ) + $post,
		);
		foreach ( $other as $case => $sent ) {
			self::assertSame( 'die', self::took( $sent )[0], $case );
		}
		$nothing( '(c)' );

		// (d) Confirmed not true; the switch of the person not open.
		$refused = AB_MCP_Transfer::take_over( $report_id, $n, $state, false );
		self::assertSame( 'ab_mcp_sync_push_person', is_wp_error( $refused ) ? $refused->get_error_code() : null );
		$refused = AB_MCP_Staging_Gate::as_person( static fn() => AB_MCP_Sync_Push::begin_for_person( array( 'report_id' => $report_id, 'entry' => $n ), $state, 'true' ) );
		self::assertSame( 'ab_mcp_sync_push_person', is_wp_error( $refused ) ? $refused->get_error_code() : null );
		$refused = AB_MCP_Sync_Push::begin_for_person( array( 'report_id' => $report_id, 'entry' => $n ), $state, true );
		self::assertSame( 'ab_mcp_sync_push_person', is_wp_error( $refused ) ? $refused->get_error_code() : null, 'The switch closed: the account as user plans nothing of the person.' );
		$nothing( '(d)' );

		// All of them: the run of the person begins and goes on, nothing is
		// written yet (one call, T1-4).
		AB_MCP_Sync_Resources::$time = static fn(): array => array( 'before' => 40, 'after' => 40 );
		$took = self::took( $post );
		self::assertSame( 'redirect', $took[0], $took[1] );
		self::assertStringContainsString( 'ab_notice=transfer', $took[1] );
		self::assertSame( 1, self::runs() );
		$run = AB_MCP_Sync_Run::open_run();
		self::assertIsArray( $run );
		self::assertSame( array( 'push', 'open', $admin ), array( $run['type'], $run['state'], (int) $run['user_id'] ) );
		self::assertSame( self::as_person( static fn() => AB_MCP_Sync_Run::connection() ), $run['connection'], 'The run of the person.' );
		self::assertNotSame( AB_MCP_Sync_Run::connection(), $run['connection'] );
		$selection = $run['plan']['selection'];
		$pieces    = array( $n, $image );
		sort( $pieces );
		self::assertSame( array( $pieces, $n ), array( $selection['select'], $selection['single_item'] ), 'The piece with its image, in the mode of one piece.' );
		$kept = get_transient( AB_MCP_Transfer::OUTCOME . $admin );
		self::assertTrue( $kept['ok'], (string) $kept['text'] );
		self::assertMatchesRegularExpression( '/^The takeover \\(run \\d+\\) goes on: 1 of \\d+ steps are done\./', $kept['text'] );
		self::assertNull( get_page_by_path( 'herbstfest', OBJECT, 'post' ), 'Nothing written yet.' );
		self::assertSame( $files, self::uploads_of( 'a' ) );
	}

	/* ---------------------------------------------------- T1-3 (a)-(d) */

	/**
	 * T1-3 (a) to (d). Prüft: a post paired on both sites in a paired
	 * category, changed on the staging site with a new image as its
	 * featured image (the image goes with it, the category is a bound
	 * target), its report and packages fetched by the person; between the
	 * page and the click (c) the image gets a pair here, (b) the person
	 * fetches the report anew, (d) the pair of the category is set anew to
	 * another category here, (a) the post here changes: each click begins
	 * no run and writes nothing; with the pair of (c) the page loaded again
	 * shows no form either, only the refusal naming the piece and the way.
	 * The click on the form of (c) once the pair of the image is gone again
	 * begins the run of the person.
	 * Sonst: the click writes over a change the person did not see, or
	 * writes a reference the page did not show.
	 */
	public function testAClickOnAPlanThatChangedSinceThePageWasLoadedBeginsNothing(): void {
		self::pair();
		$a_term = wp_insert_term( 'Gepaart', 'category' );
		$other  = wp_insert_term( 'Andere', 'category' );
		self::assertIsArray( $a_term );
		self::assertIsArray( $other );
		$b_term = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'Gepaart', 'taxonomy' => 'category', 'as' => 't' ) ) )['t'];
		$args   = self::args( 'post', 'zustand', '<!-- wp:paragraph --><p>Eins</p><!-- /wp:paragraph -->' );
		$a_post = wp_insert_post( wp_slash( $args ), true );
		self::assertIsInt( $a_post );
		self::assertIsArray( wp_set_object_terms( $a_post, array( (int) $a_term['term_id'] ), 'category' ) );
		$b_post = self::on_b( $args );
		self::b( array( array( 'op' => 'set_terms', 'post' => $b_post, 'terms' => array( $b_term ), 'taxonomy' => 'category' ) ) );
		self::paired( self::staged() );
		$image = self::upload_b( 'zustand.jpg', 'image/jpeg', self::jpeg( 800, 600, array( 40, 120, 200 ) ), array( 'post_title' => 'Zustand' ), 'Ein Bild' );
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $b_post, 'post_content' => '<!-- wp:paragraph --><p>Zwei</p><!-- /wp:paragraph -->', 'meta_input' => array( '_thumbnail_id' => $image ) ) ) ) );
		$names  = array( 'post:zustand', 'attachment:2026/10/zustand.jpg' );
		$source = (string) AB_MCP_Sync_Anchor::active()['source_id'];
		$files  = self::uploads_of( 'a' );
		$runs   = 0;
		$nothing = static function ( string $case ) use ( $files, $a_post, &$runs ): void {
			self::assertSame( $runs, self::runs(), $case . ': no run.' );
			self::assertNull( AB_MCP_Sync_Run::open_run(), $case );
			self::assertStringContainsString( 'Eins', get_post( $a_post )->post_content, $case . ': the post here as it was.' );
			self::assertSame( $files, self::uploads_of( 'a' ), $case . ': no image here.' );
		};
		$made = self::fetched( $names );

		// (c) The image that goes with the post gets a pair here.
		$state = self::shown( (string) $made['report']['report_id'], $made['n'] );
		$pair  = AB_MCP_Sync_Pairs::create(
			array(
				'source_id'    => $source,
				'kind'         => 'attachment',
				'live_ref'     => '999999',
				'staging_ref'  => (string) $image,
				'canon'        => AB_MCP_Sync_Canon::VERSION,
				'base_live'    => hash( 'sha256', 'live' ),
				'base_staging' => hash( 'sha256', 'staging' ),
				'base_origin'  => 'proposal',
			)
		);
		self::assertIsArray( $pair, is_wp_error( $pair ) ? $pair->get_error_message() : '' );
		// The page loaded again shows no form for it, and the click on the
		// form it showed before begins nothing: the same refusal, naming the
		// piece and the way (Codex T1-P1, MITTEL).
		$page    = AB_MCP_Staging_Gate::as_person( static fn() => AB_MCP_Sync_Push::plan_for_person( array( 'report_id' => (string) $made['report']['report_id'], 'entry' => $made['n'] ) ) );
		$refused = AB_MCP_Transfer::take_over( (string) $made['report']['report_id'], $made['n'], $state, true );
		foreach ( array( 'page' => $page, 'click' => $refused ) as $where => $said ) {
			self::assertSame( 'ab_mcp_sync_push_pair', is_wp_error( $said ) ? $said->get_error_code() : json_encode( $said ), $where );
		}
		self::assertStringContainsString( sprintf( 'The takeover of entry %d does not begin: the attachment %d of the staging site', $made['n'], $image ), $page->get_error_message() );
		self::assertStringContainsString( sprintf( '(pair %d)', (int) $pair['id'] ), $page->get_error_message() );
		self::assertStringContainsString( 'Nothing was written. Make a new report (wp_site_diff)', $page->get_error_message() );
		// The click says it to a person, with the way, no tool (Behebung L5).
		self::assertStringContainsString( 'nothing was written', $refused->get_error_message() );
		self::assertStringContainsString( 'Use Fetch the state from staging above', $refused->get_error_message() );
		self::assertDoesNotMatchRegularExpression( '/\bwp_[a-z_]+|\bentry \d|\bab_mcp_/', $refused->get_error_message() );
		$nothing( '(c)' );
		// Its pair gone again: the same form begins the run of the person
		// (one call, T1-4: the check, nothing written).
		self::assertTrue( AB_MCP_Sync_Pairs::discard( (int) $pair['id'], AB_MCP_Sync_Pairs::snapshot_hash( AB_MCP_Sync_Pairs::snapshot( (int) $pair['id'] ) ) ) );
		AB_MCP_Sync_Resources::$time = static fn(): array => array( 'before' => 40, 'after' => 40 );
		$begun = AB_MCP_Transfer::take_over( (string) $made['report']['report_id'], $made['n'], $state, true );
		self::assertIsString( $begun, is_wp_error( $begun ) ? $begun->get_error_message() : '' );
		$run = AB_MCP_Sync_Run::open_run();
		self::assertIsArray( $run );
		$closed = self::as_person( static fn() => AB_MCP_Sync_Push::call( array( 'action' => 'abort', 'run_id' => (int) $run['run_id'] ) ) );
		self::assertSame( 'closed_aborted', $closed['state'] );
		$runs = 1;

		// (b) The person fetches the report anew.
		$state = self::shown( (string) $made['report']['report_id'], $made['n'] );
		$anew  = self::fetched( $names );
		$refused = AB_MCP_Transfer::take_over( (string) $made['report']['report_id'], $made['n'], $state, true );
		self::assertSame( 'ab_mcp_sync_report_unknown', is_wp_error( $refused ) ? $refused->get_error_code() : json_encode( $refused ) );
		$nothing( '(b)' );

		// (d) The pair of the category is set anew, to another category here.
		$state = self::shown( (string) $anew['report']['report_id'], $anew['n'] );
		$cat   = AB_MCP_Sync_Pairs::find_staging( $source, 'term', (string) $b_term );
		self::assertIsArray( $cat );
		self::assertTrue( AB_MCP_Sync_Pairs::discard( (int) $cat['id'], AB_MCP_Sync_Pairs::snapshot_hash( AB_MCP_Sync_Pairs::snapshot( (int) $cat['id'] ) ) ) );
		$cat = AB_MCP_Sync_Pairs::create( array( 'live_ref' => (string) $other['term_id'] ) + array_intersect_key( $cat, array_flip( array( 'source_id', 'kind', 'staging_ref', 'canon', 'base_live', 'base_staging', 'base_origin' ) ) ) );
		self::assertIsArray( $cat, is_wp_error( $cat ) ? $cat->get_error_message() : '' );
		$refused = AB_MCP_Transfer::take_over( (string) $anew['report']['report_id'], $anew['n'], $state, true );
		self::assertSame( 'ab_mcp_sync_push_pair', is_wp_error( $refused ) ? $refused->get_error_code() : json_encode( $refused ) );
		$nothing( '(d)' );

		// (a) The post here changes.
		$anew  = self::fetched( $names );
		$state = self::shown( (string) $anew['report']['report_id'], $anew['n'] );
		self::assertIsInt( wp_update_post( wp_slash( array( 'ID' => $a_post, 'post_content' => '<!-- wp:paragraph --><p>Eins, hier geändert</p><!-- /wp:paragraph -->' ) ), true ) );
		$refused = AB_MCP_Transfer::take_over( (string) $anew['report']['report_id'], $anew['n'], $state, true );
		self::assertSame( 'ab_mcp_sync_push_changed', is_wp_error( $refused ) ? $refused->get_error_code() : json_encode( $refused ) );
		$nothing( '(a)' );
		self::assertStringContainsString( 'hier geändert', get_post( $a_post )->post_content, 'The change here stays.' );
	}

	/* ------------------------------------------------------------ T1-1 */

	/** The newest run of this site. */
	private static function last_run(): array {
		global $wpdb;
		$run = AB_MCP_Sync_Run::get( (int) $wpdb->get_var( 'SELECT MAX(run_id) FROM `' . AB_MCP_Sync_Schema::table( 'runs' ) . '`' ) ); // phpcs:ignore WordPress.DB
		self::assertIsArray( $run );
		return $run;
	}

	/** The write step of run $run_id for the object $id of this site. */
	private static function seq_of( int $run_id, int $id ): int {
		foreach ( AB_MCP_Sync_Run::steps( $run_id ) as $step ) {
			if ( 'write' === $step['op'] && (string) $id === (string) ( $step['parts']['object']['live_ref'] ?? '' ) ) {
				return (int) $step['seq'];
			}
		}
		self::fail( "No write step for $id." );
	}

	/** A page the same on both sites, paired; its ids here and on the staging site. */
	private static function paired_page( string $name ): array {
		self::pair();
		$args = self::args( 'page', $name, '<!-- wp:paragraph --><p>Eins</p><!-- /wp:paragraph -->' );
		$here = wp_insert_post( wp_slash( $args ), true );
		self::assertIsInt( $here );
		$there = self::on_b( $args );
		self::paired( self::staged() );
		return array( $here, $there );
	}

	/**
	 * T1-1 (a). Prüft: the click on the piece of T2-1 (a new post with a new
	 * image in its contents and as featured image, and a new category), its
	 * report and packages fetched by the person, takes it over in the one
	 * request: the run of the person (the connection person) closes done
	 * through go_on(), the post is here with its image and files, in the
	 * default category, and the sentence names the category as left out
	 * with its case and the default category this site keeps there. «Back»
	 * (the way back of the run as the page plans it, the switch closed): the
	 * post lies in the trash of this site, the image stays as a rest with
	 * the way, its pair residual, the pair of the post gone.
	 * Sonst: the click does nothing, a run stays open and blocks every other,
	 * or «Back» leaves the new post public.
	 */
	public function testAClickTakesANewPostWithItsImageOverAndBackLaysThePostIntoTheTrash(): void {
		self::pair();
		self::paired( self::staged() );
		$b         = self::herbstfest();
		$made      = self::fetched( array( 'post:herbstfest', 'attachment:2026/10/herbst.jpg' ) );
		$report_id = (string) $made['report']['report_id'];
		$said      = AB_MCP_Transfer::take_over( $report_id, $made['n'], self::shown( $report_id, $made['n'] ), true );
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_message() : '' );
		self::assertNull( AB_MCP_Sync_Run::open_run(), $said );
		self::assertSame( 1, self::runs() );
		$run = self::last_run();
		self::assertSame( array( 'push', 'closed_done' ), array( $run['type'], $run['state'] ), $said );
		self::assertSame( self::as_person( static fn() => AB_MCP_Sync_Run::connection() ), $run['connection'], 'The run of the person.' );
		$live = get_page_by_path( 'herbstfest', OBJECT, 'post' );
		self::assertIsObject( $live, $said );
		$image = self::attachment_a( '2026/10/herbst.jpg' );
		self::assertSame( (string) $image, (string) get_post_meta( (int) $live->ID, '_thumbnail_id', true ) );
		self::assertStringContainsString( 'wp-image-' . $image, $live->post_content );
		self::assertArrayHasKey( '2026/10/herbst.jpg', self::uploads_of( 'a' ) );
		$default = (int) get_option( 'default_category' );
		self::assertSame( array( $default ), array_map( 'intval', wp_get_post_categories( (int) $live->ID ) ) );
		self::assertStringStartsWith( sprintf( 'The takeover (run %d) is done: the piece is on this site.', (int) $run['run_id'] ), $said );
		self::assertStringContainsString( sprintf( 'term %1$d of the staging site at term:category (case 11), this site keeps term %2$d there', $b['term'], $default ), $said );

		// «Back»: the way back of the run as the page plans it, the switch closed.
		$plan = AB_MCP_Sync_Revert::plan_for_person( array( 'run_id' => (int) $run['run_id'] ) );
		self::assertIsArray( $plan, is_wp_error( $plan ) ? $plan->get_error_message() : '' );
		$begun = AB_MCP_Sync_Revert::begin_for_person( array( 'run_id' => (int) $run['run_id'] ), $plan['state'], true );
		self::assertIsArray( $begun, is_wp_error( $begun ) ? $begun->get_error_message() : '' );
		$back = AB_MCP_Transfer::go_on( (int) $begun['run_id'] );
		self::assertIsString( $back, is_wp_error( $back ) ? $back->get_error_message() : '' );
		self::assertSame( 'closed_findings', AB_MCP_Sync_Run::get( (int) $begun['run_id'] )['state'], $back );
		self::assertSame( 'trash', get_post_status( (int) $live->ID ), $back );
		self::assertSame( 'inherit', get_post( $image )->post_status ?? null, 'The image stays on this site.' );
		self::assertArrayHasKey( '2026/10/herbst.jpg', self::uploads_of( 'a' ) );
		$source = (string) AB_MCP_Sync_Anchor::active()['source_id'];
		self::assertNull( AB_MCP_Sync_Pairs::find_staging( $source, 'post', (string) $b['post'] ), 'The pair of the post is gone.' );
		self::assertSame( 'residual', AB_MCP_Sync_Pairs::find_staging( $source, 'attachment', (string) $b['image'] )['state'] ?? null );
		self::assertStringContainsString( 'remove it by hand in wp-admin', $back, 'The image is a rest, with the way.' );
	}

	/**
	 * T1-1 (b). Prüft: the click on a page paired on both sites, changed on
	 * the staging site with a new image as its featured image, writes the
	 * page over and creates the image in the one request, the run of the
	 * person closed done, its sentence without a part left out. «Back» on
	 * the step of the page (take_back() with the state its form on the page
	 * shows, the switch closed) sets the page as it was before the run. The
	 * new image, which stays either way, has no form: its way back changes
	 * nothing on this site. The list names the page and its image in the run,
	 * and the page alone in its way back, read in one reading with the rows
	 * where that run is on another page of the list. Among the runs to act
	 * on (pinned()) is the run until the page went back, not for the image
	 * that stays alone (A10).
	 * Sonst: the click does nothing or leaves the run open, or «Back»
	 * promises more than it does; a button does nothing the person sees; the
	 * list says no name, or that the image went back; the run stands on top
	 * as one that can be undone, and nothing in it can.
	 */
	public function testAClickWritesAPairedPageWithANewImageOverAndBackSetsThePageAsItWas(): void {
		list( $here, $there ) = self::paired_page( 'kontakt' );
		$image = self::upload_b( 'kontakt.jpg', 'image/jpeg', self::jpeg( 800, 600, array( 40, 120, 200 ) ), array( 'post_title' => 'Kontakt' ), 'Ein Bild' );
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $there, 'post_content' => '<!-- wp:paragraph --><p>Zwei</p><!-- /wp:paragraph -->', 'meta_input' => array( '_thumbnail_id' => $image ) ) ) ) );
		$made      = self::fetched( array( 'post:kontakt', 'attachment:2026/10/kontakt.jpg' ) );
		$report_id = (string) $made['report']['report_id'];
		$said      = AB_MCP_Transfer::take_over( $report_id, $made['n'], self::shown( $report_id, $made['n'] ), true );
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_message() : '' );
		$run    = self::last_run();
		$run_id = (int) $run['run_id'];
		self::assertSame( array( 'push', 'closed_done' ), array( $run['type'], $run['state'] ), $said );
		self::assertSame( self::as_person( static fn() => AB_MCP_Sync_Run::connection() ), $run['connection'], 'The run of the person.' );
		self::assertSame( sprintf( 'The takeover (run %d) is done: the piece is on this site. Taken over with it, new on this site: attachment 2026/10/kontakt.jpg.', $run_id ), $said, 'Nothing left out; the image named.' );
		clean_post_cache( $here );
		self::assertStringContainsString( 'Zwei', get_post( $here )->post_content );
		self::assertSame( (string) self::attachment_a( '2026/10/kontakt.jpg' ), (string) get_post_meta( $here, '_thumbnail_id', true ) );

		// «Back» on the step of the page, as its form on the page shows it.
		$seq   = self::seq_of( $run_id, $here );
		$forms = array_column( AB_MCP_Transfer::view( array( 'run' => $run_id ) )['run']['pairs'], 'plan_state', 'seq' );
		self::assertMatchesRegularExpression( '/^[0-9a-f]{64}$/', (string) ( $forms[ $seq ] ?? '' ) );
		self::assertCount( 2, $forms, 'The page and the image.' );
		self::assertSame( array( $seq ), array_keys( array_filter( $forms ) ), 'The image that stays has no form.' );
		$rows = static function ( array $view ): array {
			preg_match_all( '#ab-staging-transfer__went">(.*?)</p>#', \AB_MCP_Transfer_View::html( $view ), $m );
			return $m[1];
		};
		$page = 'page “' . esc_html( get_post_field( 'post_title', $here, 'raw' ) ) . '”';
		self::assertSame( array( $page . ', image “Kontakt”' ), $rows( AB_MCP_Transfer::view() ) );
		$act  = static fn(): array => array_column( AB_MCP_Transfer::pinned( AB_MCP_Sync_Schema::backup_rows(), array() )['runs'], 'run_id' );
		self::assertSame( array( $run_id ), $act() );
		$done = AB_MCP_Transfer::take_back( $run_id, $seq, (string) $forms[ $seq ], true );
		self::assertIsString( $done, is_wp_error( $done ) ? $done->get_error_message() : '' );
		self::assertStringStartsWith( 'Taken back', $done );
		self::assertTrue( AB_MCP_Sync_Schema::backup_rows()[ $run_id ] ?? null, 'Its backups are kept.' );
		self::assertSame( array(), $act(), 'Only the image that stays is left of it.' );
		clean_post_cache( $here );
		self::assertStringContainsString( 'Eins', get_post( $here )->post_content, $done );
		self::assertSame( '', (string) get_post_meta( $here, '_thumbnail_id', true ), 'The page as it was before the run.' );
		$page = 'page “' . esc_html( get_post_field( 'post_title', $here, 'raw' ) ) . '”';
		self::assertSame( array( $page, $page . ', image “Kontakt”' ), $rows( AB_MCP_Transfer::view() ), 'The way back first: the page went back, the image stayed.' );
		$way  = (int) AB_MCP_Transfer::view()['runs'][0]['run_id'];
		$asks = array();
		$hear = static function ( $query ) use ( &$asks ) {
			$asks[] = false !== strpos( (string) $query, ' AND seq IN ( ' ) ? $query : null;
			return $query;
		};
		$row  = AB_MCP_Transfer::run_row( AB_MCP_Sync_Run::get( $way ), null );
		add_filter( 'query', $hear );
		$read = ( new \ReflectionMethod( AB_MCP_Transfer::class, 'rows_named' ) )->invoke( null, array( $row, $row ) );
		remove_filter( 'query', $hear );
		self::assertCount( 1, array_filter( $asks ), 'One reading for both rows.' );
		self::assertSame( array( (string) $here ), array_column( $read[1]['went'], 'live_ref' ) );
	}

	/* ------------------------------------------------------------ T1-4 */

	/**
	 * T1-4. Prüft: with a time of the request that carries one call (40 s:
	 * one more only where 40 s less the time used still hold MIN_TIME and
	 * FILE_RESERVE, the measure of AB_MCP_Sync_Engine), the click on the
	 * piece of T2-1 runs its first step and says the takeover goes on, with
	 * its steps done and all of them; the page shows the open run so, with
	 * the form «Go on with the takeover» in the list of the runs; a click on
	 * another piece meanwhile is refused with the way and begins no run; the
	 * POST of that form through its handler, the time of the request not
	 * limited, closes the run, the post here. An open way back keeps «Go on
	 * with the way back».
	 * Sonst: a page with many images ends in the time limit, half taken over
	 * and without a way.
	 */
	public function testATakeoverTheTimeOfARequestDoesNotCarryGoesOnWithTheFormInTheList(): void {
		self::pair();
		self::paired( self::staged() );
		self::herbstfest();
		self::on_b( self::args( 'post', 'zweites', '<!-- wp:paragraph --><p>Zwei</p><!-- /wp:paragraph -->' ) );
		$made      = self::fetched( array( 'post:herbstfest', 'attachment:2026/10/herbst.jpg', 'post:zweites' ) );
		$report_id = (string) $made['report']['report_id'];
		$other     = (int) self::entry( $made['report']['all'], 'post:zweites' )['n'];
		$state     = self::shown( $report_id, $made['n'] );
		$state_o   = self::shown( $report_id, $other );

		AB_MCP_Sync_Resources::$time = static fn(): array => array( 'before' => 40, 'after' => 40 );
		$said = AB_MCP_Transfer::take_over( $report_id, $made['n'], $state, true );
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_message() : '' );
		$run = AB_MCP_Sync_Run::open_run();
		self::assertIsArray( $run, $said );
		$run_id = (int) $run['run_id'];
		$steps  = self::step_states( $run_id );
		self::assertSame( array( 1 => 'done' ), array_filter( $steps, static fn( $s ) => 'planned' !== $s ), 'One call: the check.' );
		self::assertSame( sprintf( 'The takeover (run %1$d) goes on: %2$d of %3$d steps are done. Go on with it in the list below («Go on»).', $run_id, 1, count( $steps ) ), $said );

		// The page: the open run with its steps, and the form «Go on».
		$view = AB_MCP_Transfer::view();
		$row  = $view['runs'][0];
		self::assertSame( array( $run_id, 1, count( $steps ), true ), array( $row['run_id'], $row['counts']['done'], $row['steps'], $row['go_on'] ) );
		$html = AB_MCP_Transfer_View::html( $view );
		self::assertStringContainsString( sprintf( '%1$d of %2$d done', 1, count( $steps ) ), $html );
		self::assertStringContainsString( '<input type="hidden" name="action" value="ab_mcp_transfer_go_on"><input type="hidden" name="run_id" value="' . $run_id . '">', $html );
		self::assertStringContainsString( '>Go on</button>', $html );

		// A click on another piece meanwhile.
		$refused = AB_MCP_Transfer::take_over( $report_id, $other, $state_o, true );
		self::assertSame( 'ab_mcp_sync_run_open', is_wp_error( $refused ) ? $refused->get_error_code() : json_encode( $refused ) );
		self::assertStringContainsString( 'Another takeover is still open', $refused->get_error_message(), 'In words for a person (Behebung L5).' );
		self::assertSame( 1, self::runs() );
		self::assertSame( $steps, self::step_states( $run_id ) );

		// The form «Go on» through its handler, the time not limited.
		AB_MCP_Sync_Resources::$time = null;
		$took = self::took( array( 'run_id' => (string) $run_id, '_wpnonce' => wp_create_nonce( 'ab_mcp_transfer_go_on_' . $run_id ) ), 'POST', 'handle_transfer_go_on' );
		self::assertSame( 'redirect', $took[0], $took[1] );
		$kept = get_transient( AB_MCP_Transfer::OUTCOME . get_current_user_id() );
		self::assertSame( 'closed_done', AB_MCP_Sync_Run::get( $run_id )['state'], (string) ( $kept['text'] ?? '' ) );
		self::assertTrue( $kept['ok'], (string) $kept['text'] );
		self::assertStringStartsWith( sprintf( 'The takeover (run %d) is done', $run_id ), $kept['text'] );
		self::assertIsObject( get_page_by_path( 'herbstfest', OBJECT, 'post' ) );

		// An open way back has the same button.
		$plan  = AB_MCP_Sync_Revert::plan_for_person( array( 'run_id' => $run_id ) );
		self::assertIsArray( $plan, is_wp_error( $plan ) ? $plan->get_error_message() : '' );
		$begun = AB_MCP_Sync_Revert::begin_for_person( array( 'run_id' => $run_id ), $plan['state'], true );
		self::assertIsArray( $begun, is_wp_error( $begun ) ? $begun->get_error_message() : '' );
		$view = AB_MCP_Transfer::view();
		self::assertSame( array( (int) $begun['run_id'], true ), array( $view['runs'][0]['run_id'], $view['runs'][0]['go_on'] ) );
		$html = AB_MCP_Transfer_View::html( $view );
		self::assertSame( 1, substr_count( $html, '>Go on</button>' ) );
	}

	/* ------------------------------------------------------------ T1-5 */

	/**
	 * T1-5. Prüft: a paired page changed on the staging site (one write
	 * step), its takeover begun by the click and its first call run (40 s);
	 * while another request holds the lock of the write boundary, «Go on»
	 * and a second click on the same form each get «busy», and nothing runs
	 * twice (its steps, the runs, the page here as they were); «Go on» in a
	 * request that ends inside the write step (the process exits once the
	 * row is written) leaves the run interrupted: the page shows it with its
	 * journal and the form «Close as checked»; closed as checked through it,
	 * the run is closed_checked, and the way back of its step from the page
	 * goes to its end (with the finding that the row never read back stays,
	 * named with the way).
	 * Sonst: a page half written without a way back, or one run twice.
	 */
	public function testARequestThatEndsInTheWriteStepLeavesTheRunInterruptedOnThePageAndASecondClickIsBusy(): void {
		list( $here, $there ) = self::paired_page( 'kontakt' );
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $there, 'post_content' => '<!-- wp:paragraph --><p>Zwei</p><!-- /wp:paragraph -->' ) ) ) );
		$made      = self::fetched( array( 'post:kontakt' ) );
		$report_id = (string) $made['report']['report_id'];
		$state     = self::shown( $report_id, $made['n'] );
		AB_MCP_Sync_Resources::$time = static fn(): array => array( 'before' => 40, 'after' => 40 );
		$said = AB_MCP_Transfer::take_over( $report_id, $made['n'], $state, true );
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_message() : '' );
		$run = AB_MCP_Sync_Run::open_run();
		self::assertIsArray( $run, $said );
		$run_id = (int) $run['run_id'];
		$steps  = self::step_states( $run_id );
		self::assertSame( 'done', $steps[1], $said );

		// Another request holds the lock: «Go on» and a second click are busy.
		update_option( AB_MCP_Change_Lock::OPTION, time(), false );
		try {
			$busy = array(
				'go on'        => AB_MCP_Transfer::go_on( $run_id ),
				'second click' => AB_MCP_Transfer::take_over( $report_id, $made['n'], $state, true ),
			);
		} finally {
			delete_option( AB_MCP_Change_Lock::OPTION );
		}
		foreach ( $busy as $case => $answer ) {
			self::assertSame( 'ab_mcp_sync_run_busy', is_wp_error( $answer ) ? $answer->get_error_code() : json_encode( $answer ), $case );
		}
		self::assertSame( $steps, self::step_states( $run_id ), 'Nothing ran twice.' );
		self::assertSame( 1, self::runs() );
		clean_post_cache( $here );
		self::assertStringContainsString( 'Eins', get_post( $here )->post_content );

		// «Go on» in a request that ends inside the write step.
		AB_MCP_Sync_Resources::$time = null;
		try {
			AB_MCP_IT_Sync_Steps::run( 'a', array( array( 'op' => 'go_on', 'run_id' => $run_id, 'exit_at' => 'wp_insert_post' ) ) );
			self::fail( 'The process exits inside the write step.' );
		} catch ( RuntimeException $e ) {
			self::assertStringContainsString( 'gave no JSON', $e->getMessage() );
		}
		AB_MCP_Protected_Store::forget();
		clean_post_cache( $here );
		self::assertStringContainsString( 'Zwei', get_post( $here )->post_content, 'The row was written before the end.' );
		$seq  = self::seq_of( $run_id, $here );
		$view = AB_MCP_Transfer::view();
		self::assertSame( 'interrupted', $view['open']['state'] ?? null );
		self::assertSame( $run_id, (int) $view['interrupted']['run']['run_id'] );
		$journal = array_column( $view['interrupted']['shown']['steps'], 'state', 'seq' );
		self::assertSame( 'begun', $journal[ $seq ] ?? null, (string) json_encode( $journal ) );
		self::assertMatchesRegularExpression( '/^[0-9a-f]{64}$/', (string) $view['interrupted']['print'] );
		$html = AB_MCP_Transfer_View::html( $view );
		self::assertStringContainsString( sprintf( 'No. %d was interrupted', $run_id ), $html );
		self::assertStringContainsString( 'value="ab_mcp_transfer_checked"', $html );

		// Closed as checked on the page, then the way back of its step.
		$closed = AB_MCP_Transfer::close_checked( $run_id, (string) $view['interrupted']['print'], true );
		self::assertIsString( $closed, is_wp_error( $closed ) ? $closed->get_error_message() : '' );
		self::assertSame( 'closed_checked', AB_MCP_Sync_Run::get( $run_id )['state'], $closed );
		$forms = array_column( AB_MCP_Transfer::view( array( 'run' => $run_id ) )['run']['pairs'], 'plan_state', 'seq' );
		self::assertMatchesRegularExpression( '/^[0-9a-f]{64}$/', (string) ( $forms[ $seq ] ?? '' ), (string) json_encode( $forms ) );
		$back = AB_MCP_Transfer::take_back( $run_id, $seq, (string) $forms[ $seq ], true );
		self::assertIsString( $back, is_wp_error( $back ) ? $back->get_error_message() : '' );
		self::assertNull( AB_MCP_Sync_Run::open_run(), $back );
		// The row the ended request wrote was never read back, which proves
		// no ownership (decision 18 (b), as SyncRunTest): it stays, named
		// with the way, and the way back closes with that finding.
		self::assertSame( 'closed_findings', AB_MCP_Sync_Run::reverts_of( $run_id )[0]['state'] ?? null, $back );
		self::assertStringContainsString( 'was left with its value before. Its steps below say what was left and why.', $back );
	}

	/* ------------------------------------------------------- T1-6, T1-7 */

	/** What the entrance of the person reads on the page. */
	private static function entrance(): array {
		$entrance = AB_MCP_Transfer::view()['entrance'] ?? null;
		self::assertIsArray( $entrance, 'The page reads the entrance of the person.' );
		return $entrance;
	}

	/** The piece of entry $n the entrance names. */
	private static function piece_of( array $entrance, int $n ): array {
		foreach ( $entrance['pieces'] as $piece ) {
			if ( $n === $piece['n'] ) {
				return $piece;
			}
		}
		self::fail( "No piece $n: " . json_encode( $entrance ) );
	}

	/** A report of the area reports with a head of its own (as SyncReportTest), not worked out: its id. */
	private static function head( array $over ): string {
		$gid = AB_MCP_Protected_Store::open( 'reports', array( 'label' => 'report' ) );
		self::assertIsString( $gid );
		$text = AB_MCP_Sync_Canon::encode(
			array_merge(
				array(
					'canon'      => AB_MCP_Sync_Canon::VERSION,
					'connection' => AB_MCP_Sync_Proposal::connection(),
					'created'    => time(),
					'expires'    => time() + 3600,
					'format'     => AB_MCP_Sync_Report::FORMAT,
					'packages'   => array( str_repeat( 'a', 32 ) ),
					'print'      => (string) AB_MCP_Sync_Anchor::pair_print(),
					'source_id'  => AB_MCP_Sync_Anchor::active()['source_id'],
					'wordpress'  => array( 'live' => '7.1.3', 'staging' => '7.1.3' ),
				),
				$over
			)
		);
		$put = AB_MCP_Protected_Store::put( 'reports', $gid, AB_MCP_Sync_Proposal::name( 'h', null, hash( 'sha256', $text ) ), $text );
		self::assertIsArray( $put, is_wp_error( $put ) ? $put->get_error_message() : '' );
		return $gid;
	}

	/** A package of objects of B for a report, begun here and no chunk handed over: its id. */
	private static function begun_package( string $report_hash, array $refs ): string {
		$package = self::b( array( array( 'op' => 'export', 'purpose' => 'objects', 'report_hash' => $report_hash, 'refs' => $refs, 'as' => 'package' ) ) )['package'];
		$state   = AB_MCP_Sync_Import::call( array( 'package_id' => $package['package_id'], 'manifest' => $package['manifest'], 'purpose' => 'objects', 'report_hash' => $report_hash ) );
		self::assertIsArray( $state, is_wp_error( $state ) ? $state->get_error_message() : '' );
		self::assertFalse( $state['complete'] );
		return (string) $package['package_id'];
	}

	/**
	 * T1-6. Prüft: with the switch open the entrance reads the report of the
	 * person: none, one of another connection (the AI, another account, the
	 * same account over the tool), a stale and an expired one of the person
	 * each give the refusal of find() with its code and the way, no report
	 * and no piece, and never a run. For a report of the person, packages of
	 * the same account over the tool and none give the same refusal (none),
	 * a package of the person not complete its own (incomplete), packages of
	 * the person for another report their own (other). A report of the
	 * person with its packages stays its report where a report of the tool
	 * is younger and the last report of the page (latest()): its pieces with
	 * their forms.
	 * Sonst: a button without effect and without a reason, or a person
	 * learns of the contents of another connection.
	 */
	public function testTheEntranceReadsTheReportOfThePersonAndNamesWhyThereIsNone(): void {
		self::pair();
		self::paired( self::staged() );
		self::herbstfest();
		$never = static function ( string $case, string $code ): void {
			$entrance = self::entrance();
			self::assertSame( $code, $entrance['said']['code'] ?? null, $case . ': ' . json_encode( $entrance['said'] ) );
			self::assertStringContainsString( 'wp_site_diff', $entrance['said']['text'], $case . ': the way.' );
			self::assertSame( array( null, array() ), array( $entrance['report'], $entrance['pieces'] ), $case );
			self::assertSame( 0, self::runs(), $case . ': never a run.' );
		};
		$never( 'none', 'ab_mcp_sync_report_unknown' );

		// Of another connection: the AI, another account, the same account over the tool.
		$token = new ReflectionProperty( AB_MCP_Auth::class, 'current_token_hash' );
		$token->setValue( null, str_repeat( 'b', 64 ) );
		try {
			$ai = AB_MCP_Sync_Proposal::connection();
		} finally {
			$token->setValue( null, '' );
		}
		$admin = get_current_user_id();
		$other = wp_insert_user(
			array(
				'user_login' => 'zweite-admin',
				'user_pass'  => wp_generate_password(),
				'role'       => 'administrator',
			)
		);
		self::assertIsInt( $other );
		wp_set_current_user( $other );
		try {
			$another = self::as_person( static fn() => AB_MCP_Sync_Proposal::connection() );
		} finally {
			wp_set_current_user( $admin );
		}
		$person = self::as_person( static fn() => AB_MCP_Sync_Proposal::connection() );
		$heads  = array(
			'the AI'                 => array( 'ab_mcp_sync_report_foreign', array( 'connection' => $ai ) ),
			'another account'        => array( 'ab_mcp_sync_report_foreign', array( 'connection' => $another ) ),
			'the account as user'    => array( 'ab_mcp_sync_report_foreign', array() ),
			'stale, of the person'   => array( 'ab_mcp_sync_report_stale', array( 'connection' => $person, 'print' => hash( 'sha256', 'another pair' ) ) ),
			'expired, of the person' => array( 'ab_mcp_sync_report_expired', array( 'connection' => $person, 'expires' => time() - 1 ) ),
		);
		foreach ( $heads as $case => list( $code, $over ) ) {
			$gid = self::head( $over );
			$never( $case, $code );
			AB_MCP_Protected_Store::remove( 'reports', $gid );
		}

		// The packages of a report of the person.
		$first = self::as_person( static fn(): array => self::report( self::staged() ) );
		$entry = self::entry( $first['all'], 'post:herbstfest' );
		$refs  = array( array( 'kind' => 'post', 'ref' => (string) $entry['staging']['ref'] ) );
		$none  = self::entrance()['packages'];
		self::assertSame( array( 'none', null, 'ab_mcp_sync_push_packages' ), array( $none['state'] ?? null, $none['package_id'], $none['code'] ?? null ), (string) json_encode( $none ) );
		self::clear_b();
		self::packed( 'objects', $first['report_hash'], $refs );
		self::assertSame( $none, self::entrance()['packages'], 'Packages of the account over the tool: the same as none.' );
		$begun = self::as_person( static fn(): string => self::begun_package( $first['report_hash'], $refs ) );
		$said  = self::entrance()['packages'];
		self::assertSame( array( 'incomplete', $begun, 'ab_mcp_sync_import_incomplete' ), array( $said['state'], $said['package_id'], $said['code'] ), (string) json_encode( $said ) );
		self::clear_b();
		self::as_person( static fn(): string => self::packed( 'objects', $first['report_hash'], $refs ) );
		self::as_person( static fn(): array => self::report( self::staged() ) );
		$said = self::entrance()['packages'];
		self::assertSame( array( 'other', 'ab_mcp_sync_objects_report' ), array( $said['state'], $said['code'] ), (string) json_encode( $said ) );
		self::assertStringContainsString( 'was made for another report than the one of this run', $said['text'] );

		// A report of the person with its packages, one of the tool younger.
		$made    = self::fetched( array( 'post:herbstfest', 'attachment:2026/10/herbst.jpg' ) );
		$younger = self::head( array( 'created' => time() + 60 ) );
		$view    = AB_MCP_Transfer::view();
		self::assertSame( $younger, $view['report']['report_id'] ?? null, 'The last report of the page: the younger one of the tool.' );
		$entrance = $view['entrance'];
		self::assertSame( (string) $made['report']['report_id'], $entrance['report']['report_id'] ?? null, (string) json_encode( $entrance['said'] ) );
		self::assertSame( array( null, null, true ), array( $entrance['said'], $entrance['packages'], $entrance['report']['done'] ) );
		self::assertSame( self::shown( (string) $made['report']['report_id'], $made['n'] ), self::piece_of( $entrance, $made['n'] )['form'] );
		self::assertSame( 0, self::runs() );
	}

	/**
	 * T1-7. Prüft: what the entrance names for a piece is what the click
	 * checks (begin_for_person()) and the run does. The report of the person
	 * with the post of T2-1 and a page under a new parent page (T2-3), the
	 * package of objects without the media of the image (T2-4): the post
	 * goes in the report, but the entrance names no form and the refusal the
	 * click gives, naming the file; the page is held back with the name of
	 * its parent page, no form, and the click refuses it with that name;
	 * nothing is written, and wp_staging_status stays as it was. With the
	 * media of the image, the form of the post is the state the click is
	 * compared with, the image goes with it (with, the selection of the
	 * plan), and the run closes done, leaving out what the entrance named
	 * (place, target, case).
	 * Sonst: the page says «goes» and the run locks (the finding of T0).
	 */
	public function testWhatTheEntranceNamesForAPieceIsWhatTheClickChecksAndTheRunDoes(): void {
		self::pair();
		self::paired( self::staged() );
		$b      = self::herbstfest();
		$parent = self::on_b( self::args( 'page', 'eltern', '' ) );
		self::on_b( self::args( 'page', 'kind', '', array( 'post_parent' => $parent ) ) );
		$report    = self::as_person( static fn(): array => self::report( self::staged() ) );
		$report_id = (string) $report['report_id'];
		$post      = self::entry( $report['all'], 'post:herbstfest' );
		$image     = self::entry( $report['all'], 'attachment:2026/10/herbst.jpg' );
		$page      = self::entry( $report['all'], 'post:kind' );
		$refs      = array_map( static fn( array $e ): array => array( 'kind' => $e['kind'], 'ref' => (string) $e['staging']['ref'] ), array( $post, $image, $page ) );
		self::clear_b();
		self::as_person( static fn(): string => self::packed( 'objects', $report['report_hash'], $refs ) );
		$status = AB_MCP_Transfer::status();
		$stores = array( AB_MCP_Protected_Store::groups( 'reports' ), AB_MCP_Protected_Store::groups( 'in' ) );
		$files  = self::uploads_of( 'a' );
		$entrance = self::entrance();

		// The post, without the file of its image.
		$row = self::piece_of( $entrance, (int) $post['n'] );
		self::assertSame( array( 'goes', 'create', null ), array( $row['verdict'], $row['action'], $row['form'] ), (string) json_encode( $row ) );
		self::assertSame( 'ab_mcp_sync_push_piece', $row['refused']['code'] ?? null, (string) json_encode( $row ) );
		self::assertStringContainsString( 'hold no file 2026/10/herbst', $row['refused']['text'] );
		$click = AB_MCP_Transfer::take_over( $report_id, (int) $post['n'], '', true );
		self::assertInstanceOf( \WP_Error::class, $click );
		self::assertSame( array( $row['refused']['code'], AB_MCP_Transfer::refusal_for_person( new \WP_Error( $row['refused']['code'], $row['refused']['text'] ) )->get_error_message() ), array( $click->get_error_code(), $click->get_error_message() ), 'The click refuses it with the same code, in words for a person (Behebung L5).' );

		// The page under a new parent page.
		$row = self::piece_of( $entrance, (int) $page['n'] );
		self::assertSame( array( 'locked', null, null ), array( $row['verdict'], $row['form'], $row['refused'] ), (string) json_encode( $row ) );
		self::assertSame( 'page eltern', $row['held'][0]['name'] ?? null );
		$click = AB_MCP_Transfer::take_over( $report_id, (int) $page['n'], '', true );
		self::assertSame( 'ab_mcp_sync_push_nothing', is_wp_error( $click ) ? $click->get_error_code() : json_encode( $click ) );
		$locked = array_column( $click->get_error_data()['locked'], 'reason', 'n' );
		self::assertStringContainsString( 'page eltern, named at ' . $row['held'][0]['at'], (string) ( $locked[ (int) $page['n'] ] ?? '' ) );

		// Nothing written, wp_staging_status as it was.
		self::assertSame( 0, self::runs() );
		self::assertSame( $status, AB_MCP_Transfer::status() );
		self::assertArrayNotHasKey( 'entrance', $status );
		self::assertSame( $stores, array( AB_MCP_Protected_Store::groups( 'reports' ), AB_MCP_Protected_Store::groups( 'in' ) ) );
		self::assertSame( $files, self::uploads_of( 'a' ) );
		self::assertNull( get_page_by_path( 'herbstfest', OBJECT, 'post' ) );

		// With the file of its image: the form, and the run does what the page named.
		self::clear_b();
		self::as_person( static fn(): string => self::packed( 'media', $report['report_hash'], array( array( 'kind' => 'attachment', 'ref' => (string) $image['staging']['ref'] ) ) ) );
		$row = self::piece_of( self::entrance(), (int) $post['n'] );
		self::assertSame( self::shown( $report_id, (int) $post['n'] ), $row['form'], (string) json_encode( $row ) );
		self::assertNull( $row['refused'] );
		self::assertSame( array( array( 'kind' => 'attachment', 'name' => 'attachment 2026/10/herbst.jpg', 'ref' => (string) $b['image'], 'subtype' => 'attachment' ) ), $row['with'] );
		$marked = array_map( static fn( array $o ): array => $o + ( 11 === $o['case'] && 'term' === $o['kind'] && 'category' === $o['subtype'] ? array( 'goes_with_writer' => true ) : array() ), $post['single']['out'] );
		self::assertContains( true, array_column( $marked, 'goes_with_writer' ), 'The category waits for a writer.' );
		self::assertSame( $marked, $row['out'] );
		$plan    = self::as_person( static fn() => AB_MCP_Sync_Push::plan_for_person( array( 'report_id' => $report_id, 'entry' => (int) $post['n'] ) ) );
		$pieces  = array( (int) $post['n'], (int) $image['n'] );
		sort( $pieces );
		self::assertSame( $pieces, $plan['selection']['select'], 'The image goes with it.' );
		$said = AB_MCP_Transfer::take_over( $report_id, (int) $post['n'], $row['form'], true );
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_message() : '' );
		$run = self::last_run();
		self::assertSame( 'closed_done', $run['state'], $said );
		$steps = self::as_person( static fn() => AB_MCP_Sync_Push::call( array( 'action' => 'status', 'run_id' => (int) $run['run_id'] ) ) );
		$left  = array();
		foreach ( self::writes( $steps ) as $step ) {
			foreach ( $step['result']['left_out'] ?? array() as $one ) {
				$left[] = array( $one['at'], $one['id'], $one['case'] );
			}
		}
		self::assertSame( array_map( static fn( array $o ): array => array( $o['at'], $o['id'], $o['case'] ), $row['out'] ), $left, 'The run leaves out what the page named.' );
	}

	/* ------------------------------------------------------- T1-8, T1-9 */

	/** The POST of the form of piece $n, as the page sends it with the state $state. */
	private static function form_of( string $report_id, int $n, string $state ): array {
		return array(
			'report_id' => $report_id,
			'entry'     => (string) $n,
			'state'     => $state,
			'_wpnonce'  => wp_create_nonce( 'ab_mcp_transfer_take_' . $report_id . '_' . $n ),
		);
	}

	/**
	 * T1-8. Prüft: the click on the piece of T2-1 through its handler, the
	 * sample of the check showing an old page from a cache, closes the run
	 * of the person with findings in the one request, and its sentence says
	 * its steps below say what was done; the address the handler goes back
	 * to names that run, and the page loaded from it shows its steps.
	 * Sonst: the sentence points to steps the page does not show.
	 */
	#[TestWith( array( 500 ) )]
	#[TestWith( array( 200 ) )]
	public function testAClickWhoseRunClosesWithFindingsGoesBackToThePageWithItsSteps( int $status ): void {
		self::pair();
		self::paired( self::staged() );
		self::herbstfest();
		$made      = self::fetched( array( 'post:herbstfest', 'attachment:2026/10/herbst.jpg' ) );
		$report_id = (string) $made['report']['report_id'];
		// An error of the page, or an old page from a cache: that alone says nothing against the piece («klick-pruefung-unklar», 5).
		AB_MCP_Sync_Engine::$probe = static fn( string $url ): array => array( 'status' => $status, 'body' => '<title>An old page from a cache</title>' );
		$took = self::took( self::form_of( $report_id, $made['n'], self::shown( $report_id, $made['n'] ) ) );
		self::assertSame( 'redirect', $took[0], $took[1] );
		$run    = self::last_run();
		$run_id = (int) $run['run_id'];
		$kept   = get_transient( AB_MCP_Transfer::OUTCOME . get_current_user_id() );
		self::assertSame( 'closed_findings', $run['state'], (string) ( $kept['text'] ?? '' ) );
		self::assertStringStartsWith( sprintf( 500 === $status ? 'The takeover (run %d) is closed (closed_findings): what its steps wrote stays as written. Its steps below say what was done and why.' : 'The takeover (run %d) is done: the piece is on this site.', $run_id ), (string) $kept['text'] );
		// The image went with it before the run closed: named, with the way.
		self::attachment_a( '2026/10/herbst.jpg' );
		self::assertStringContainsString( 500 === $status ? ' Made on this site with the piece before the run closed: attachment 2026/10/herbst.jpg; they stay there with their pairs. Make a new report (wp_site_diff) and take the piece over again.' : ' Taken over with it, new on this site: attachment 2026/10/herbst.jpg.', (string) $kept['text'] );
		parse_str( (string) wp_parse_url( $took[1], PHP_URL_QUERY ), $query );
		self::assertSame( (string) $run_id, $query['run'] ?? null, 'The address names the run: ' . $took[1] );
		$view = AB_MCP_Transfer::view( array( 'run' => (int) $query['run'] ) );
		self::assertSame( $run_id, (int) ( $view['run']['run']['run_id'] ?? 0 ) );
		self::assertStringContainsString( sprintf( 'No. %d (finished, please check)', $run_id ), AB_MCP_Transfer_View::html( $view ) );
	}

	/**
	 * T1-9. Prüft: while the run of the piece of T2-1 is open (the click
	 * with a time of the request that carries one call, T1-4), the page
	 * offers no form for that piece: it names the run with the sentence of
	 * a plan whose run exists, its steps done and the way «Go on with the
	 * takeover», after the check and after its first write step alike; the
	 * same form clicked again from the page loaded before, once that step
	 * wrote, goes on with that run to its end and begins none.
	 * Sonst: the page offers the form of a piece whose run is open, and its
	 * click is refused for a pair here or a change since the page was
	 * loaded, not for the open run.
	 */
	public function testWhileItsRunIsOpenThePageNamesTheRunAndTheSameFormGoesOnWithIt(): void {
		self::pair();
		self::paired( self::staged() );
		$b         = self::herbstfest();
		$made      = self::fetched( array( 'post:herbstfest', 'attachment:2026/10/herbst.jpg' ) );
		$report_id = (string) $made['report']['report_id'];
		$n         = $made['n'];
		$state     = self::shown( $report_id, $n );
		AB_MCP_Sync_Resources::$time = static fn(): array => array( 'before' => 40, 'after' => 40 );
		$said = AB_MCP_Transfer::take_over( $report_id, $n, $state, true );
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_message() : '' );
		$run = AB_MCP_Sync_Run::open_run();
		self::assertIsArray( $run, $said );
		$run_id = (int) $run['run_id'];
		$steps  = count( self::step_states( $run_id ) );
		$named  = static function ( int $done ) use ( $n, $run_id, $steps ): void {
			$piece = self::piece_of( self::entrance(), $n );
			self::assertNull( $piece['form'], 'No form while its run is open: ' . json_encode( $piece ) );
			self::assertSame( 'ab_mcp_sync_run_open', $piece['refused']['code'] ?? null, (string) json_encode( $piece ) );
			self::assertSame( 'This plan has its run already (the same report, selection, account and connection). ' . sprintf( 'The takeover (run %1$d) goes on: %2$d of %3$d steps are done. Go on with it in the list below («Go on»).', $run_id, $done, $steps ), $piece['refused']['text'] );
		};
		$named( 1 );

		// Its first write step: the image, made here with its pair.
		$said = AB_MCP_Transfer::go_on( $run_id );
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_message() : '' );
		self::assertSame( 'done', self::step_states( $run_id )[2] ?? null, $said );
		$source = (string) AB_MCP_Sync_Anchor::active()['source_id'];
		self::assertIsArray( AB_MCP_Sync_Pairs::find_staging( $source, 'attachment', (string) $b['image'] ), 'The step wrote: the image has its pair here.' );
		$named( 2 );

		// The same form clicked again, from the page loaded before.
		AB_MCP_Sync_Resources::$time = null;
		$took = self::took( self::form_of( $report_id, $n, $state ) );
		self::assertSame( 'redirect', $took[0], $took[1] );
		$kept = get_transient( AB_MCP_Transfer::OUTCOME . get_current_user_id() );
		self::assertTrue( $kept['ok'], (string) $kept['text'] );
		self::assertStringStartsWith( sprintf( 'The takeover (run %d) is done', $run_id ), $kept['text'] );
		self::assertSame( array( 1, 'closed_done' ), array( self::runs(), AB_MCP_Sync_Run::get( $run_id )['state'] ), 'No run begun beside it.' );
		self::assertIsObject( get_page_by_path( 'herbstfest', OBJECT, 'post' ) );
	}

	/**
	 * T1-10. Prüft: the form of a changed paired page clicked again while
	 * its run is open (after the check, as in T1-9), that run closed as
	 * aborted or gone once the plan of the click named it (the seam of the
	 * pairs, before the pair of the page that plan reads), is refused as a
	 * plan that changed since the page was loaded: no run begins, nothing
	 * is written.
	 * Sonst: a run gone there gives way to a new run begun without the
	 * comparison with the form; a closed one is given back as if open.
	 */
	public function testTheSameFormWhoseRunClosedOrWentAfterItsPlanNamedItBeginsNoRun(): void {
		list( $here, $there ) = self::paired_page( 'kontakt' );
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $there, 'post_content' => '<!-- wp:paragraph --><p>Zwei</p><!-- /wp:paragraph -->' ) ) ) );
		$made      = self::fetched( array( 'post:kontakt' ) );
		$report_id = (string) $made['report']['report_id'];
		$n         = $made['n'];
		$state     = self::shown( $report_id, $n );
		AB_MCP_Sync_Resources::$time = static fn(): array => array( 'before' => 40, 'after' => 40 );
		$meanwhile = array(
			'closed' => static fn( int $run_id ) => self::assertSame( 'closed_aborted', AB_MCP_Sync_Engine::abort( AB_MCP_Sync_Run::get( $run_id ) )['state'] ),
			'gone'   => static fn( int $run_id ) => self::assertSame( 1, $GLOBALS['wpdb']->delete( AB_MCP_Sync_Schema::table( 'runs' ), array( 'run_id' => $run_id ) ) ),
		);
		foreach ( $meanwhile as $case => $then ) {
			$said = AB_MCP_Transfer::take_over( $report_id, $n, $state, true );
			self::assertIsString( $said, $case . ': ' . ( is_wp_error( $said ) ? $said->get_error_message() : '' ) );
			$run_id = (int) AB_MCP_Sync_Run::open_run()['run_id'];
			\AB_MCP_Test_Seam::install( AB_MCP_Sync_Pairs::class, 'naht_sync_pairs', \AB_MCP_Sync_Pairs_Calls::class, array( array( 'method' => 'row', 'nth' => 1, 'kind' => 'before', 'before' => static fn() => $then( $run_id ) ) ) );
			try {
				$again = AB_MCP_Transfer::take_over( $report_id, $n, $state, true );
			} finally {
				\AB_MCP_Test_Seam::restore_all();
			}
			self::assertInstanceOf( \WP_Error::class, $again, $case . ': ' . (string) json_encode( $again ) );
			self::assertSame( 'ab_mcp_sync_push_shown', $again->get_error_code(), $case . ': ' . $again->get_error_message() );
			self::assertNull( AB_MCP_Sync_Run::open_run(), $case . ': no run open.' );
			self::assertLessThanOrEqual( $run_id, (int) self::last_run()['run_id'], $case . ': no run begun.' );
		}
		clean_post_cache( $here );
		self::assertStringContainsString( 'Eins', get_post( $here )->post_content, 'Nothing was written.' );
	}

	/* -------------------------------------------------- 1E P2: T1-3, T1-7 */

	/** The entry of a term by its slug on the staging site. */
	private static function term_entry( array $entries, string $slug ): array {
		foreach ( $entries as $entry ) {
			if ( 'term' === $entry['kind'] && $slug === ( $entry['staging']['identity']['slug'] ?? null ) ) {
				return $entry;
			}
		}
		self::fail( "No entry for the term $slug." );
	}

	/** Place, number and case of each place of a list (out, held). */
	private static function places( array $sites ): array {
		return array_map( static fn( array $o ): array => array( $o['at'], $o['id'], $o['case'] ), $sites );
	}

	/**
	 * T1-3 (e) to (g) (1E P2, the writer since the report). Prüft: three
	 * posts of B, f1 in a new category, f2 with a block core/query on it
	 * alone, f3 with a new image as featured image whose new tag is set on
	 * the image; the report without a writer of terms leaves the category of
	 * f1 out (case 11), holds f2 back by it, and the entry of the image
	 * leaves its tag out (case 11). (f) A writer of terms registered since
	 * the report: the page offers none of the three a form but the refusal
	 * naming the term and the way, the click (f2 without a form) refuses it
	 * in the same words, and no run begins. (g) A new report of the person
	 * with the writer takes the category along; a pair here for it since
	 * refuses the page and the click. (e) The writer gone again after the
	 * page showed the form: the click refuses the piece with the way.
	 * Sonst: the click takes along a term the page showed as left out, or
	 * begins a run that a writer of Pro would make write more than it
	 * showed.
	 */
	public function testAWriterOfTermsSinceTheReportStopsEachPieceItWouldNowTakeAlong(): void {
		self::pair();
		self::paired( self::staged() );
		$cat   = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'Neu', 'taxonomy' => 'category', 'as' => 't' ) ) )['t'];
		$tag   = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'Blatt', 'taxonomy' => 'post_tag', 'as' => 't' ) ) )['t'];
		$f1    = self::on_b( self::args( 'post', 'kategorie', '<!-- wp:paragraph --><p>Eins.</p><!-- /wp:paragraph -->' ) );
		self::on_b( self::args( 'post', 'abfrage', '<!-- wp:query {"query":{"perPage":3,"taxQuery":{"category":[' . $cat . ']}}} --><div class="wp-block-query"></div><!-- /wp:query -->' ) );
		$image = self::upload_b( 'blatt.jpg', 'image/jpeg', self::jpeg( 800, 600, array( 40, 160, 80 ) ), array( 'post_title' => 'Blatt' ), 'Ein Blatt' );
		self::on_b( self::args( 'post', 'bebildert', '<!-- wp:paragraph --><p>Bild.</p><!-- /wp:paragraph -->', array( 'meta_input' => array( '_thumbnail_id' => $image ) ) ) );
		self::b(
			array(
				array( 'op' => 'set_terms', 'post' => $f1, 'terms' => array( $cat ), 'taxonomy' => 'category' ),
				array( 'op' => 'set_terms', 'post' => $image, 'terms' => array( $tag ), 'taxonomy' => 'post_tag' ),
			)
		);
		$source = (string) AB_MCP_Sync_Anchor::active()['source_id'];
		$files  = self::uploads_of( 'a' );
		AB_MCP_Transfer::load();
		$writers = new ReflectionProperty( AB_MCP_Sync_Writers::class, 'writers' );
		$kept    = $writers->getValue();
		try {
			$made      = self::fetched( array( 'post:kategorie', 'post:abfrage', 'post:bebildert', 'attachment:2026/10/blatt.jpg' ) );
			$report_id = (string) $made['report']['report_id'];
			$one       = self::entry( $made['report']['all'], 'post:kategorie' );
			$two       = self::entry( $made['report']['all'], 'post:abfrage' );
			$three     = self::entry( $made['report']['all'], 'post:bebildert' );
			$leaf      = self::entry( $made['report']['all'], 'attachment:2026/10/blatt.jpg' );
			self::assertSame( array( array( 'term:category', $cat, 11 ) ), self::places( $one['single']['out'] ?? array() ), (string) json_encode( $one['single'] ) );
			self::assertSame( 'locked', $two['single']['verdict'] ?? null, (string) json_encode( $two['single'] ) );
			self::assertSame( array( array( $cat, 11 ) ), array_map( static fn( array $h ): array => array( $h['id'], $h['case'] ), $two['single']['held'] ?? array() ) );
			self::assertContains( array( 'term:post_tag', $tag, 11 ), self::places( $leaf['single']['out'] ?? array() ), 'The tag of the image left out (f3): ' . json_encode( $leaf['single'] ?? null ) );
			$states = array(
				(int) $one['n']   => array( self::shown( $report_id, (int) $one['n'] ), sprintf( 'the term %d of the staging site (category)', $cat ) ),
				(int) $two['n']   => array( '', sprintf( 'the term %d of the staging site (category)', $cat ) ),
				(int) $three['n'] => array( self::shown( $report_id, (int) $three['n'] ), sprintf( 'the term %d of the staging site (post_tag)', $tag ) ),
			);

			// (f) A writer of terms since the report.
			self::assertTrue( AB_MCP_Sync_Writers::register( 'term', AB_MCP_Sync_Writers::WHOLE, SyncPieceEntranceTestWriter::class ) );
			$entrance = self::entrance();
			foreach ( $states as $n => list( $state, $term ) ) {
				$row = self::piece_of( $entrance, $n );
				self::assertNull( $row['form'], (string) json_encode( $row ) );
				self::assertSame( 'ab_mcp_sync_push_writer', $row['refused']['code'] ?? null, (string) json_encode( $row ) );
				self::assertStringContainsString( sprintf( 'The takeover of entry %d does not begin: %s, which the report keeps apart from the piece, is written by this site since the report', $n, $term ), $row['refused']['text'] );
				self::assertStringContainsString( 'Nothing was written. Make a new report (wp_site_diff)', $row['refused']['text'] );
				$click = AB_MCP_Transfer::take_over( $report_id, $n, $state, true );
				self::assertInstanceOf( \WP_Error::class, $click, (string) json_encode( $click ) );
				self::assertSame( array( $row['refused']['code'], AB_MCP_Transfer::refusal_for_person( new \WP_Error( $row['refused']['code'], $row['refused']['text'] ) )->get_error_message() ), array( $click->get_error_code(), $click->get_error_message() ), 'The click refuses it with the same code, in words for a person (Behebung L5).' );
			}
			self::assertSame( 0, self::runs() );

			// (g) A new report of the person with the writer takes the category along.
			$report = self::as_person( static fn(): array => self::report( self::staged() ) );
			$post   = self::entry( $report['all'], 'post:kategorie' );
			self::assertSame( 'goes', $post['single']['verdict'] ?? null, (string) json_encode( $post['single'] ) );
			self::assertSame( array( array( 'term', (string) $cat ) ), array_map( static fn( array $w ): array => array( $w['kind'], $w['ref'] ), $post['single']['with'] ?? array() ) );
			$refs = array_map( static fn( array $e ): array => array( 'kind' => $e['kind'], 'ref' => (string) $e['staging']['ref'] ), array( $post, self::term_entry( $report['all'], 'neu' ) ) );
			self::clear_b();
			self::as_person( static fn(): string => self::packed( 'objects', $report['report_hash'], $refs ) );
			$report_id = (string) $report['report_id'];
			$state     = self::shown( $report_id, (int) $post['n'] );
			$pair      = AB_MCP_Sync_Pairs::create(
				array(
					'source_id'    => $source,
					'kind'         => 'term',
					'live_ref'     => '999999',
					'staging_ref'  => (string) $cat,
					'canon'        => AB_MCP_Sync_Canon::VERSION,
					'base_live'    => hash( 'sha256', 'live' ),
					'base_staging' => hash( 'sha256', 'staging' ),
					'base_origin'  => 'proposal',
				)
			);
			self::assertIsArray( $pair, is_wp_error( $pair ) ? $pair->get_error_message() : '' );
			$row   = self::piece_of( self::entrance(), (int) $post['n'] );
			$click = AB_MCP_Transfer::take_over( $report_id, (int) $post['n'], $state, true );
			self::assertSame( 'ab_mcp_sync_push_pair', $row['refused']['code'] ?? null, (string) json_encode( $row ) );
			self::assertSame( 'ab_mcp_sync_push_pair', is_wp_error( $click ) ? $click->get_error_code() : json_encode( $click ) );
			self::assertTrue( AB_MCP_Sync_Pairs::discard( (int) $pair['id'], AB_MCP_Sync_Pairs::snapshot_hash( AB_MCP_Sync_Pairs::snapshot( (int) $pair['id'] ) ) ) );

			// (e) The writer gone again after the page showed the form.
			$state = self::shown( $report_id, (int) $post['n'] );
			$writers->setValue( null, $kept );
			$click = AB_MCP_Transfer::take_over( $report_id, (int) $post['n'], $state, true );
			self::assertSame( 'ab_mcp_sync_push_piece', is_wp_error( $click ) ? $click->get_error_code() : json_encode( $click ) );
			self::assertStringContainsString( 'Use Fetch the state from staging above', $click->get_error_message(), 'The way, in words for a person (Behebung L5).' );
			self::assertSame( 0, self::runs() );
			self::assertNull( AB_MCP_Sync_Run::open_run() );
			self::assertSame( $files, self::uploads_of( 'a' ), 'No image here.' );
			self::assertNull( get_page_by_path( 'kategorie', OBJECT, 'post' ) );
			self::assertFalse( get_term_by( 'slug', 'neu', 'category' ), 'No category here.' );
		} finally {
			$writers->setValue( null, $kept );
		}
	}

	/**
	 * Codex F6 of 1E. Prüft: an image of B whose parent (post_parent, a weak
	 * reference) is a new pattern; the report without a writer of patterns
	 * leaves the pattern out (case 11), and the page does not mark it as
	 * going with the image. A writer of patterns registered since the
	 * report: the page still offers the image its form and no refusal, the
	 * pattern is not under with, and the plan of the person selects the
	 * image alone.
	 * Sonst: a weak parent, which never goes with the piece, stops the
	 * takeover of the image with «make a new report», and the new report
	 * changes nothing.
	 */
	public function testANewPatternAsParentOfAnImageStopsNothingWhenAWriterComesSinceTheReport(): void {
		self::pair();
		self::paired( self::staged() );
		$pattern = self::on_b( self::args( 'wp_block', 'muster', '<!-- wp:paragraph --><p>Muster.</p><!-- /wp:paragraph -->' ) );
		$image   = self::upload_b( 'muster.jpg', 'image/jpeg', self::jpeg( 640, 480, array( 160, 40, 80 ) ), array( 'post_title' => 'Muster' ) );
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $image, 'post_parent' => $pattern ) ) ) );
		AB_MCP_Transfer::load();
		$writers = new ReflectionProperty( AB_MCP_Sync_Writers::class, 'writers' );
		$kept    = $writers->getValue();
		try {
			$made      = self::fetched( array( 'attachment:2026/10/muster.jpg' ) );
			$report_id = (string) $made['report']['report_id'];
			$n         = (int) $made['n'];
			$leaf      = self::entry( $made['report']['all'], 'attachment:2026/10/muster.jpg' );
			self::assertSame( 'goes', $leaf['single']['verdict'] ?? null, (string) json_encode( $leaf['single'] ?? null ) );
			self::assertContains( array( 'post_parent', $pattern, 11 ), self::places( $leaf['single']['out'] ?? array() ), 'The pattern left out: ' . json_encode( $leaf['single'] ) );
			$state = self::shown( $report_id, $n );
			self::assertNotContains( true, array_column( self::piece_of( self::entrance(), $n )['out'], 'goes_with_writer' ), 'A weak parent waits for no writer.' );

			self::assertTrue( AB_MCP_Sync_Writers::register( 'post', array( 'wp_block' ), SyncPieceEntranceTestWriter::class ) );
			$row = self::piece_of( self::entrance(), $n );
			self::assertNull( $row['refused'], (string) json_encode( $row ) );
			self::assertSame( $state, $row['form'], (string) json_encode( $row ) );
			self::assertSame( array(), $row['with'], 'The pattern is not under with.' );
			self::assertNotContains( true, array_column( $row['out'], 'goes_with_writer' ) );
			$plan = self::as_person( static fn() => AB_MCP_Sync_Push::plan_for_person( array( 'report_id' => $report_id, 'entry' => $n ) ) );
			self::assertIsArray( $plan, is_wp_error( $plan ) ? $plan->get_error_code() . ': ' . $plan->get_error_message() : '' );
			self::assertSame( array( $n ), $plan['selection']['select'], 'The image alone.' );
			self::assertSame( 0, self::runs() );
		} finally {
			$writers->setValue( null, $kept );
		}
	}

	/** The post of 1E-R2 on B (as SyncSinglePieceTest): in a new category under a new parent category, with a new tag and a block core/query on the category. Their ids. */
	private static function neuigkeit(): array {
		$parent = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'Verein', 'taxonomy' => 'category', 'as' => 't' ) ) )['t'];
		$child  = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'Feste', 'taxonomy' => 'category', 'args' => array( 'parent' => $parent ), 'as' => 't' ) ) )['t'];
		$tag    = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'Laub', 'taxonomy' => 'post_tag', 'as' => 't' ) ) )['t'];
		$post   = self::on_b( self::args( 'post', 'neuigkeit', '<!-- wp:paragraph --><p>Neu.</p><!-- /wp:paragraph -->' . "\n\n" . '<!-- wp:query {"query":{"perPage":3,"taxQuery":{"category":[' . $child . ']}}} --><div class="wp-block-query"></div><!-- /wp:query -->' ) );
		self::b(
			array(
				array( 'op' => 'set_terms', 'post' => $post, 'terms' => array( $child ), 'taxonomy' => 'category' ),
				array( 'op' => 'set_terms', 'post' => $post, 'terms' => array( $tag ), 'taxonomy' => 'post_tag' ),
			)
		);
		return compact( 'parent', 'child', 'tag', 'post' );
	}

	/**
	 * T1-7 (b) (1E P2, the pieces of the page). Prüft: with writers of Pro
	 * registered (terms, patterns and templates, menus, options, the
	 * additional CSS), the post of 1E-R2, a new pattern, a menu with a link,
	 * the template single, a changed description and additional CSS on B:
	 * the page offers the post with the three terms going with it, by name,
	 * and those are the objects its plan writes besides it; its form is the
	 * state the click checks, and the click begins its run. The terms, the
	 * pattern, the option, the CSS, the menu item and the template are no
	 * pieces of the page; the pattern clicked with the state of its own plan
	 * is refused as no piece of its own, and no run begins.
	 * Sonst: a click takes over a term or a pattern alone, which the way of
	 * one piece does not check.
	 */
	public function testThePageOffersPostsPagesAndImagesAsPiecesWithWhatTheirPlanWrites(): void {
		self::pair();
		update_option( 'blogdescription', 'Things' );
		wp_update_custom_css_post( 'body { color: #111111; }' );
		self::b(
			array(
				array( 'op' => 'update_option', 'name' => 'blogdescription', 'value' => 'Things' ),
				array( 'op' => 'custom_css', 'css' => 'body { color: #111111; }' ),
			)
		);
		self::paired( self::staged() );
		AB_MCP_Transfer::load();
		$writers = new ReflectionProperty( AB_MCP_Sync_Writers::class, 'writers' );
		$kept    = $writers->getValue();
		try {
			foreach ( array( 'term' => AB_MCP_Sync_Writers::WHOLE, 'post' => array( 'wp_block', 'wp_template' ), 'menu' => AB_MCP_Sync_Writers::WHOLE, 'menu_item' => AB_MCP_Sync_Writers::WHOLE, 'option' => AB_MCP_Sync_Writers::WHOLE, 'custom_css' => AB_MCP_Sync_Writers::WHOLE ) as $kind => $subtypes ) {
				self::assertTrue( AB_MCP_Sync_Writers::register( $kind, $subtypes, SyncPieceEntranceTestWriter::class ), $kind );
			}
			$b    = self::neuigkeit();
			$menu = (int) self::b( array( array( 'op' => 'nav_menu', 'name' => 'Main', 'as' => 'id' ) ) )['id'];
			self::b(
				array(
					array( 'op' => 'update_option', 'name' => 'blogdescription', 'value' => 'Other things' ),
					array( 'op' => 'custom_css', 'css' => 'body { color: #222222; }' ),
					array( 'op' => 'nav_menu_item', 'menu' => $menu, 'args' => array( 'menu-item-title' => 'Shop', 'menu-item-url' => 'https://example.test/shop/', 'menu-item-type' => 'custom', 'menu-item-status' => 'publish', 'menu-item-position' => 1 ) ),
					array( 'op' => 'rest', 'method' => 'POST', 'route' => '/wp/v2/templates/' . get_stylesheet() . '//single', 'body' => array( 'content' => '<!-- wp:paragraph --><p>Neu</p><!-- /wp:paragraph -->' ) ),
				)
			);
			self::on_b( self::args( 'wp_block', 'hinweis', '<!-- wp:paragraph --><p>Hinweis.</p><!-- /wp:paragraph -->' ) );
			$report    = self::as_person( static fn(): array => self::report( self::staged() ) );
			$report_id = (string) $report['report_id'];
			$post      = self::entry( $report['all'], 'post:neuigkeit' );
			$block     = self::entry( $report['all'], 'post:hinweis' );
			$terms     = array( self::term_entry( $report['all'], 'verein' ), self::term_entry( $report['all'], 'feste' ), self::term_entry( $report['all'], 'laub' ) );
			$refs      = array_map( static fn( array $e ): array => array( 'kind' => $e['kind'], 'ref' => (string) $e['staging']['ref'] ), array_merge( array( $post, $block ), $terms ) );
			self::clear_b();
			self::as_person( static fn(): string => self::packed( 'objects', $report['report_hash'], $refs ) );
			$entrance = self::entrance();

			// The post, with the three terms by name: what its plan writes besides it.
			$row  = self::piece_of( $entrance, (int) $post['n'] );
			$with = $row['with'];
			usort( $with, static fn( array $x, array $y ): int => strcmp( (string) $x['name'], (string) $y['name'] ) );
			self::assertEquals(
				array(
					array( 'kind' => 'term', 'ref' => (string) $b['child'], 'subtype' => 'category', 'name' => 'category feste' ),
					array( 'kind' => 'term', 'ref' => (string) $b['parent'], 'subtype' => 'category', 'name' => 'category verein' ),
					array( 'kind' => 'term', 'ref' => (string) $b['tag'], 'subtype' => 'post_tag', 'name' => 'post_tag laub' ),
				),
				$with,
				(string) json_encode( $row )
			);
			$plan    = self::as_person( static fn() => AB_MCP_Sync_Push::plan_for_person( array( 'report_id' => $report_id, 'entry' => (int) $post['n'] ) ) );
			$objects = array();
			foreach ( $plan['objects'] as $o ) {
				if ( (int) $o['n'] !== (int) $post['n'] ) {
					$objects[] = array( (string) $o['kind'], (string) $o['staging_ref'], (string) $o['subtype'] );
				}
			}
			$named = array_map( static fn( array $w ): array => array( $w['kind'], (string) $w['ref'], (string) $w['subtype'] ), $with );
			sort( $objects );
			sort( $named );
			self::assertSame( $named, $objects, 'What goes with it is what the plan writes besides it.' );
			self::assertSame( self::shown( $report_id, (int) $post['n'] ), $row['form'] );
			$run = self::as_person( static fn() => AB_MCP_Sync_Push::begin_for_person( array( 'report_id' => $report_id, 'entry' => (int) $post['n'] ), (string) $row['form'], true ) );
			self::assertSame( 'open', $run['state'] ?? null, (string) json_encode( $run ) );
			$closed = self::as_person( static fn() => AB_MCP_Sync_Push::call( array( 'action' => 'abort', 'run_id' => (int) $run['run_id'] ) ) );
			self::assertSame( 'closed_aborted', $closed['state'] );

			// No piece of the page but posts, pages and images.
			$shown  = array_column( $entrance['pieces'], 'n' );
			$others = array_merge( $terms, array( $block ) );
			foreach ( $report['all'] as $e ) {
				if ( in_array( $e['kind'], array( 'option', 'custom_css', 'menu_item' ), true ) || ( 'post' === $e['kind'] && 'wp_template' === $e['subtype'] ) ) {
					$others[] = $e;
				}
			}
			$template = array_values( array_filter( $others, static fn( array $e ): bool => 'wp_template' === ( $e['subtype'] ?? null ) ) );
			self::assertNotSame( array(), $template, 'The template single in the report.' );
			foreach ( array_merge( $terms, array( $block ), $template ) as $e ) {
				self::assertContains( $e['single']['action'] ?? null, AB_MCP_Transfer::TAKEABLE, 'A piece by its action: ' . json_encode( array( $e['kind'], $e['subtype'], $e['single'] ?? null ) ) );
			}
			foreach ( $others as $e ) {
				self::assertNotContains( (int) $e['n'], $shown, 'No piece of the page: ' . $e['kind'] . ' ' . $e['subtype'] );
			}
			foreach ( $entrance['pieces'] as $piece ) {
				self::assertTrue( 'attachment' === $piece['kind'] || ( 'post' === $piece['kind'] && in_array( $piece['subtype'], array( 'post', 'page' ), true ) ), (string) json_encode( $piece ) );
			}

			// The pattern clicked with the state of its own plan.
			$runs  = self::runs();
			$state = self::as_person(
				static function () use ( $report, $block ) {
					$packages = AB_MCP_Sync_Import::own_for( (string) $report['report_hash'] );
					if ( is_wp_error( $packages ) ) {
						return $packages;
					}
					$plan = AB_MCP_Sync_Push::plan(
						array(
							'action'    => 'plan',
							'report_id' => $report['report_id'],
							'select'    => array( (int) $block['n'] ),
							'packages'  => $packages,
						),
						(int) $block['n']
					);
					return is_wp_error( $plan ) ? $plan : ( new \ReflectionMethod( AB_MCP_Sync_Push::class, 'form_state' ) )->invoke( null, $plan, (int) $block['n'] );
				}
			);
			self::assertMatchesRegularExpression( '/^[0-9a-f]{64}$/', (string) $state );
			$click = AB_MCP_Transfer::take_over( $report_id, (int) $block['n'], (string) $state, true );
			self::assertSame( 'ab_mcp_sync_push_kind', is_wp_error( $click ) ? $click->get_error_code() : json_encode( $click ) );
			// In words for a person, with the way, no tool (Behebung L5).
			self::assertStringContainsString( 'Use Fetch the state from staging above', $click->get_error_message() );
			self::assertDoesNotMatchRegularExpression( '/\bwp_[a-z_]+|\bentry \d|\bab_mcp_/', $click->get_error_message() );
			self::assertSame( $runs, self::runs(), 'No run begins.' );
		} finally {
			$writers->setValue( null, $kept );
		}
	}
}
