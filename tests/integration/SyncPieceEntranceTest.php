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
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_Admin;
use AB_MCP_Auth;
use AB_MCP_IT_Sites;
use AB_MCP_Protected_Store;
use AB_MCP_Staging_Gate;
use AB_MCP_Sync_Anchor;
use AB_MCP_Sync_Canon;
use AB_MCP_Sync_Pairs;
use AB_MCP_Sync_Push;
use AB_MCP_Sync_Run;
use AB_MCP_Sync_Schema;
use AB_MCP_Transfer;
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
	 * The form of a piece sent to its handler (admin-post.php), as $method:
	 * how it ended, die or redirect, with its text or address.
	 */
	private static function took( array $post, string $method = 'POST' ): array {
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
			( new AB_MCP_Admin() )->handle_transfer_take();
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
	 * person), the piece with its image, and writes nothing yet.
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

		// All of them: the run of the person begins, nothing is written yet.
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
		self::assertMatchesRegularExpression( '/^The run is made with \\d+ steps and nothing is written yet\.$/', $kept['text'] );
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
		// Its pair gone again: the same form begins the run of the person.
		self::assertTrue( AB_MCP_Sync_Pairs::discard( (int) $pair['id'], AB_MCP_Sync_Pairs::snapshot_hash( AB_MCP_Sync_Pairs::snapshot( (int) $pair['id'] ) ) ) );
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
}
