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
use AB_MCP_Sync_Pairs;
use AB_MCP_Sync_Push;
use AB_MCP_Sync_Resources;
use AB_MCP_Sync_Revert;
use AB_MCP_Sync_Run;
use AB_MCP_Sync_Schema;
use AB_MCP_Transfer;
use AB_MCP_Transfer_View;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;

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
			self::assertStringContainsString( sprintf( 'The takeover of entry %d does not begin: the attachment %d of the staging site', $made['n'], $image ), $said->get_error_message(), $where );
			self::assertStringContainsString( sprintf( '(pair %d)', (int) $pair['id'] ), $said->get_error_message(), $where );
			self::assertStringContainsString( 'Nothing was written. Make a new report (wp_site_diff)', $said->get_error_message(), $where );
		}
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
	 * shows, the switch closed) sets the page as it was before the run.
	 * Sonst: the click does nothing or leaves the run open, or «Back»
	 * promises more than it does.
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
		self::assertSame( sprintf( 'The takeover (run %d) is done: the piece is on this site.', $run_id ), $said, 'Nothing left out.' );
		clean_post_cache( $here );
		self::assertStringContainsString( 'Zwei', get_post( $here )->post_content );
		self::assertSame( (string) self::attachment_a( '2026/10/kontakt.jpg' ), (string) get_post_meta( $here, '_thumbnail_id', true ) );

		// «Back» on the step of the page, as its form on the page shows it.
		$seq   = self::seq_of( $run_id, $here );
		$forms = array_column( AB_MCP_Transfer::view( array( 'run' => $run_id ) )['run']['pairs'], 'plan_state', 'seq' );
		self::assertMatchesRegularExpression( '/^[0-9a-f]{64}$/', (string) ( $forms[ $seq ] ?? '' ) );
		$done = AB_MCP_Transfer::take_back( $run_id, $seq, (string) $forms[ $seq ], true );
		self::assertIsString( $done, is_wp_error( $done ) ? $done->get_error_message() : '' );
		self::assertStringStartsWith( 'Taken back', $done );
		clean_post_cache( $here );
		self::assertStringContainsString( 'Eins', get_post( $here )->post_content, $done );
		self::assertSame( '', (string) get_post_meta( $here, '_thumbnail_id', true ), 'The page as it was before the run.' );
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
		self::assertSame( sprintf( 'The takeover (run %1$d) goes on: %2$d of %3$d steps are done. Go on with it in the list of the runs («Go on with the takeover»).', $run_id, 1, count( $steps ) ), $said );

		// The page: the open run with its steps, and the form «Go on».
		$view = AB_MCP_Transfer::view();
		$row  = $view['runs'][0];
		self::assertSame( array( $run_id, 1, count( $steps ), true ), array( $row['run_id'], $row['counts']['done'], $row['steps'], $row['go_on'] ) );
		$html = AB_MCP_Transfer_View::html( $view );
		self::assertStringContainsString( sprintf( '%1$d of %2$d done', 1, count( $steps ) ), $html );
		self::assertStringContainsString( '<input type="hidden" name="action" value="ab_mcp_transfer_go_on"><input type="hidden" name="run_id" value="' . $run_id . '">', $html );
		self::assertStringContainsString( 'Go on with the takeover', $html );
		self::assertStringNotContainsString( 'Go on with the way back', $html );

		// A click on another piece meanwhile.
		$refused = AB_MCP_Transfer::take_over( $report_id, $other, $state_o, true );
		self::assertSame( 'ab_mcp_sync_run_open', is_wp_error( $refused ) ? $refused->get_error_code() : json_encode( $refused ) );
		self::assertStringContainsString( sprintf( '(run %d, push, state open)', $run_id ), $refused->get_error_message() );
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

		// An open way back keeps its label.
		$plan  = AB_MCP_Sync_Revert::plan_for_person( array( 'run_id' => $run_id ) );
		self::assertIsArray( $plan, is_wp_error( $plan ) ? $plan->get_error_message() : '' );
		$begun = AB_MCP_Sync_Revert::begin_for_person( array( 'run_id' => $run_id ), $plan['state'], true );
		self::assertIsArray( $begun, is_wp_error( $begun ) ? $begun->get_error_message() : '' );
		$view = AB_MCP_Transfer::view();
		self::assertSame( array( (int) $begun['run_id'], true ), array( $view['runs'][0]['run_id'], $view['runs'][0]['go_on'] ) );
		$html = AB_MCP_Transfer_View::html( $view );
		self::assertStringContainsString( 'Go on with the way back', $html );
		self::assertStringNotContainsString( 'Go on with the takeover', $html );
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
		self::assertStringContainsString( sprintf( 'Run %d is interrupted', $run_id ), $html );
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
}
