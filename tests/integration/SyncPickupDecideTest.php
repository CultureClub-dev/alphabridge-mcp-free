<?php
/**
 * P2b of «Paaren» (the click, its locks, the rows): a page, post or image on
 * both sites that differs, its pair unclear after fetching, has a row with
 * what a takeover writes on live and the button «Take over the staging
 * version»; its form goes to admin-post.php?action=ab_mcp_transfer_decide
 * (AB_MCP_Admin::handle_transfer_decide(), AB_MCP_Transfer::decide()),
 * which confirms the choice and takes the piece over in one go. Every case
 * goes through AB_MCP_Sync_Pickup::begin() and go_on() with the fetcher of
 * the integration sites, the handler and AB_MCP_Transfer::view().
 *
 * PA-6: the valid POST takes the page over, the pair is active with real
 * bases; refused, each with nothing written and the pair byte for byte as it
 * was: no right, a GET, no nonce or the nonce of another entry, choice or
 * report, the choice live, the state of another entry, the connection of
 * the AI, the report of another account, the page or a field of the effect
 * changed since loading, the fetching held or running or with another
 * report, contents without the piece, the page here gone, an old form after
 * Take back or abort, a second tab after the run closed; the row stands
 * again with its button after abort and Take back, a second tab while the
 * run is open gives the same run; without a button, each with its reason:
 * an image of the contents without its file, the page here in the trash; a
 * conflict of an active pair has its button since «Paaren 2» (W2).
 *
 * PA-7 and PA-8 of «Paaren 2»: the conflict of an active pair, its click,
 * its way back, and the refusals where its plan no longer holds (N3).
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_Admin;
use AB_MCP_Auth;
use AB_MCP_IT_Sites;
use AB_MCP_Staging_Gate;
use AB_MCP_Sync_Anchor;
use AB_MCP_Sync_Order;
use AB_MCP_Sync_Pairs;
use AB_MCP_Sync_Pickup;
use AB_MCP_Sync_Push;
use AB_MCP_Sync_Report;
use AB_MCP_Sync_Resources;
use AB_MCP_Sync_Run;
use AB_MCP_Sync_Schema;
use AB_MCP_Transfer;
use AB_MCP_Transfer_View;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;

require_once __DIR__ . '/support/class-sync-pickup-test-fetcher.php';

final class SyncPickupDecideTest extends TestCase {
	use SyncMediaHelpers {
		tearDown as private media_tear_down;
	}

	/** Sentence R of «Paaren 2» in Free without a filter of the days (backup_days() 0, AB_MCP_Sync_Schema::kept_days() 7 for every close since «alles übernehmen»). */
	const R = 'The click replaces the version on the live site. The old version is kept for at least 7 days. Until then you can bring it back with Undo in this row.';

	protected function tearDown(): void {
		AB_MCP_Sync_Pickup::$clock = null;
		AB_MCP_Sync_Pickup::cancel();
		( new ReflectionProperty( AB_MCP_Auth::class, 'current_token_hash' ) )->setValue( null, '' );
		\AB_MCP_Test_Seam::restore_all();
		$this->media_tear_down();
	}

	/* ------------------------------------------------------------ helpers */

	/**
	 * A whole fetching; with $first, one request only (the fetching then
	 * runs); with $between, step by step, that function once the stage
	 * media is reached, then on to the end; with $accepts false, B gets the
	 * orders without the announcement (as from an older live site).
	 */
	private static function fetch( bool $first = false, ?callable $between = null, bool $accepts = true ): void {
		$fetcher = new SyncPickupTestFetcher( array(), $accepts );
		if ( $first || null !== $between ) {
			$t                         = 0.0;
			AB_MCP_Sync_Pickup::$clock = static function () use ( &$t ) {
				return $t += 30.0;
			};
		}
		$said   = AB_MCP_Sync_Pickup::begin( true, $fetcher );
		$clicks = 0;
		while ( ! $first && is_string( $said ) && 'done' !== ( AB_MCP_Sync_Pickup::state()['stage'] ?? null ) && $clicks < 120 ) {
			if ( null !== $between && 'media' === ( AB_MCP_Sync_Pickup::state()['stage'] ?? null ) ) {
				$between();
				$between = null;
			}
			$said = AB_MCP_Sync_Pickup::go_on( $fetcher );
			++$clicks;
		}
		AB_MCP_Sync_Pickup::$clock = null;
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_code() . ': ' . $said->get_error_message() : '' );
		self::assertSame( ! $first, 'done' === AB_MCP_Sync_Pickup::state()['stage'] );
	}

	/** The report the page reads. */
	private static function report_id(): string {
		$report = AB_MCP_Transfer::view()['entrance']['report'] ?? null;
		self::assertIsArray( $report );
		return (string) $report['report_id'];
	}

	/** The entry of the object $kind with the slug or file $key on either side. */
	private static function entry_of( string $kind, string $key ): array {
		$cursor = null;
		$report = self::report_id();
		do {
			$args = array( 'report_id' => $report ) + ( null === $cursor ? array() : array( 'cursor' => $cursor ) );
			$page = AB_MCP_Staging_Gate::as_person( static fn() => AB_MCP_Sync_Report::call( $args ) );
			self::assertIsArray( $page, is_wp_error( $page ) ? $page->get_error_message() : '' );
			foreach ( $page['entries'] as $entry ) {
				foreach ( array( 'staging', 'live' ) as $side ) {
					$identity = $entry[ $side ]['identity'] ?? array();
					if ( $kind === $entry['kind'] && ( in_array( $key, array( $identity['post_name'] ?? null, $identity['slug'] ?? null ), true ) || ( isset( $identity['file'] ) && false !== strpos( (string) $identity['file'], $key ) ) ) ) {
						return $entry;
					}
				}
			}
			$cursor = $page['cursor'];
		} while ( null !== $cursor );
		self::fail( "No entry $kind:$key" );
	}

	/** The pair of the live object $kind $ref, as stored. */
	private static function pair_of( string $kind, int $ref ): array {
		$pair = AB_MCP_Sync_Pairs::find_live( (string) AB_MCP_Sync_Anchor::active()['source_id'], $kind, (string) $ref );
		self::assertIsArray( $pair, "A pair of $kind $ref." );
		$row = AB_MCP_Sync_Pairs::get( (int) $pair['id'] );
		self::assertIsArray( $row );
		return $row;
	}

	/** The live object of entry $n of the report of the page. */
	private static function live_of( int $n ): int {
		$cursor = null;
		$report = self::report_id();
		do {
			$args = array( 'report_id' => $report ) + ( null === $cursor ? array() : array( 'cursor' => $cursor ) );
			$page = AB_MCP_Staging_Gate::as_person( static fn() => AB_MCP_Sync_Report::call( $args ) );
			self::assertIsArray( $page, is_wp_error( $page ) ? $page->get_error_message() : '' );
			foreach ( $page['entries'] as $entry ) {
				if ( $n === (int) $entry['n'] ) {
					return (int) $entry['live']['ref'];
				}
			}
			$cursor = $page['cursor'];
		} while ( null !== $cursor );
		self::fail( "No entry $n" );
	}

	/** The row of entry $n in the block «Different on the copy and on the live site» of the page. */
	private static function row( int $n ): array {
		$view = AB_MCP_Transfer::view();
		foreach ( $view['entrance']['unpaired']['rows'] ?? array() as $row ) {
			if ( $n === (int) $row['n'] ) {
				return $row;
			}
		}
		self::fail( 'No row for entry ' . $n . ': ' . wp_json_encode( $view['entrance']['unpaired'] ?? null ) );
	}

	/** The HTML of the row of entry $n on the page. */
	private static function row_html( int $n ): string {
		$html = AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() );
		self::assertSame( 1, preg_match( '#<li class="ab-staging-transfer__piece" data-entry="' . $n . '">.*?</li>#s', $html, $m ), 'A row for entry ' . $n . '.' );
		return $m[0];
	}

	/**
	 * Every row of the page with the button «Put the version from the copy live»
	 * says sentence R before it, and the button is never the main button
	 * (M1, M2 of the Fable check 1 of «Paaren 2»); a row without the button
	 * does not say R. The number of rows with the button.
	 */
	private static function every_button_says_r(): int {
		preg_match_all( '#<li class="ab-staging-transfer__piece" data-entry="\d+">.*?</li>#s', AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() ), $rows );
		$with = 0;
		foreach ( $rows[0] as $row ) {
			if ( false === strpos( $row, 'Put the version from the copy live' ) ) {
				self::assertStringNotContainsString( self::R, $row, 'Sentence R only with the button.' );
				continue;
			}
			++$with;
			self::assertMatchesRegularExpression( '#' . preg_quote( self::R, '#' ) . '.*<button class="ab-btn ab-btn--ghost">Put the version from the copy live</button>#s', $row );
			self::assertStringNotContainsString( '<button class="ab-btn">', $row, 'Never the main button: ' . $row );
		}
		return $with;
	}

	/** The state of the form of the row of entry $n, which must have its button. */
	private static function form_of( int $n ): string {
		$row = self::row( $n );
		self::assertSame( 'form', $row['decide']['way'] ?? null, (string) wp_json_encode( $row ) );
		self::assertMatchesRegularExpression( '/^[0-9a-f]{64}$/', (string) $row['decide']['form'] );
		return (string) $row['decide']['form'];
	}

	/** The POST of the button of entry $n, with the nonce of $choice. */
	private static function post_of( int $n, string $state, string $choice = 'staging' ): array {
		$report = self::report_id();
		return array(
			'report_id' => $report,
			'entry'     => (string) $n,
			'choice'    => $choice,
			'state'     => $state,
			'_wpnonce'  => wp_create_nonce( 'ab_mcp_transfer_decide_' . $report . '_' . $n . '_' . $choice ),
		);
	}

	/** The runs of this site, closed ones as well. */
	private static function runs(): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM `' . AB_MCP_Sync_Schema::table( 'runs' ) . '`' ); // phpcs:ignore WordPress.DB
	}

	/**
	 * A form sent to the handler of the button (admin-post.php), as $method:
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
			( new AB_MCP_Admin() )->handle_transfer_decide();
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

	/** The POST went through the handler and was refused: its sentence. */
	private static function refused( array $post ): string {
		$took = self::took( $post );
		self::assertSame( 'redirect', $took[0], $took[1] );
		$kept = get_transient( AB_MCP_Transfer::OUTCOME . get_current_user_id() );
		self::assertIsArray( $kept );
		self::assertFalse( $kept['ok'], (string) $kept['text'] );
		self::assertNotSame( '', (string) $kept['text'] );
		return (string) $kept['text'];
	}

	/** The POST went through the handler and began or gave back a run: its number. */
	private static function decided( array $post ): int {
		$took = self::took( $post );
		self::assertSame( 'redirect', $took[0], $took[1] );
		$kept = get_transient( AB_MCP_Transfer::OUTCOME . get_current_user_id() );
		self::assertTrue( $kept['ok'], (string) $kept['text'] );
		self::assertSame( 1, preg_match( '/[?&]run=(\d+)/', $took[1], $m ), $took[1] );
		self::assertStringContainsString( '#' . AB_MCP_Transfer::ANCHOR, $took[1] );
		return (int) $m[1];
	}

	/** The page kontakt here and changed on staging, fetched: its id and entry. */
	private static function kontakt( array $more = array() ): array {
		self::pair();
		$page = wp_insert_post( wp_slash( self::args( 'page', 'kontakt', 'Schreiben Sie uns.' ) ), true );
		self::assertIsInt( $page );
		$steps = array(
			array(
				'op'   => 'insert_post',
				'args' => self::args( 'page', 'kontakt', 'Rufen Sie uns an.' ),
				'as'   => 'kontakt',
			),
		);
		foreach ( $more as $name ) {
			$here = wp_insert_post( wp_slash( self::args( 'page', $name, 'Hier.' ) ), true );
			self::assertIsInt( $here );
			$steps[] = array(
				'op'   => 'insert_post',
				'args' => self::args( 'page', $name, 'Dort.' ),
				'as'   => $name,
			);
		}
		self::b( $steps );
		AB_MCP_Transfer::load();
		self::fetch();
		return array( $page, (int) self::entry_of( 'post', 'kontakt' )['n'] );
	}

	/**
	 * Pages here and on staging, the same at a first fetching (their pairs
	 * active), then changed on both sites and fetched again: a conflict of
	 * an active pair each («Paaren 2»), by name its id here and its entry.
	 * $titles: by name, the title it gets here and on staging with the change.
	 * $accepts: as fetch().
	 */
	private static function conflicts( array $names, array $titles = array(), bool $accepts = true ): array {
		self::pair();
		$here  = array();
		$steps = array();
		foreach ( $names as $name ) {
			$here[ $name ] = wp_insert_post( wp_slash( self::args( 'page', $name, 'Gleich.' ) ), true );
			self::assertIsInt( $here[ $name ] );
			$steps[] = array(
				'op'   => 'insert_post',
				'args' => self::args( 'page', $name, 'Gleich.' ),
				'as'   => $name,
			);
		}
		$b = self::b( $steps );
		AB_MCP_Transfer::load();
		self::fetch( false, null, $accepts );
		$changes = array();
		foreach ( $names as $name ) {
			self::assertSame( 'active', self::pair_of( 'post', $here[ $name ] )['state'], $name . ': the same on both sites, paired by fetching.' );
			$title = isset( $titles[ $name ] ) ? $titles[ $name ] : null;
			wp_update_post( wp_slash( array( 'ID' => $here[ $name ], 'post_content' => 'Hier anders.' ) + ( null === $title ? array() : array( 'post_title' => $title[0] ) ) ) );
			$changes[] = array(
				'op'   => 'update_post',
				'args' => array(
					'ID'           => (int) $b[ $name ],
					'post_content' => 'Dort anders.',
				) + ( null === $title ? array() : array( 'post_title' => $title[1] ) ),
			);
		}
		self::b( $changes );
		self::fetch( false, null, $accepts );
		$out = array();
		foreach ( $names as $name ) {
			$entry = self::entry_of( 'post', $name );
			self::assertSame( 'conflict', $entry['result'] ?? null, $name . ': ' . wp_json_encode( $entry ) );
			$out[ $name ] = array( $here[ $name ], (int) $entry['n'] );
		}
		return $out;
	}

	/** The hash of the page $id here now, as a takeover binds it. */
	private static function hash_a( int $id ): string {
		$now = \AB_MCP_Sync_Proposal::live_now(
			array(
				array(
					'kind' => 'post',
					'ref'  => (string) $id,
				),
			)
		);
		self::assertIsArray( $now );
		return (string) $now[ 'post' . "\0" . $id ];
	}

	/** The plan of the choice for entry $n, computed fresh. */
	private static function plan_of( int $n ) {
		$report = self::report_id();
		return AB_MCP_Staging_Gate::as_person( static fn() => AB_MCP_Sync_Push::plan_for_person( array( 'report_id' => $report, 'entry' => $n, 'choice' => 'staging' ) ) );
	}

	/** The way back of the one pair of run $run_id, as the button «Undo this change» asks it. */
	private static function way_back( int $run_id ): void {
		$back = null;
		foreach ( AB_MCP_Transfer::view( array( 'run' => $run_id ) )['run']['pairs'] ?? array() as $one ) {
			$back = $one;
		}
		self::assertIsArray( $back, 'A pair to take back in run ' . $run_id . '.' );
		$said = AB_MCP_Transfer::take_back( $run_id, (int) $back['seq'], (string) $back['plan_state'], true );
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_message() : '' );
	}

	/* -------------------------------------------------------------- PA-6 */

	/**
	 * PA-6, the click. Prüft: after fetching, the page changed on both sites
	 * has a row with what the click writes on live and the button «Take over
	 * the staging version»; each of these POSTs is refused and leaves the
	 * page, the runs and the pair byte for byte as they were: no right, a
	 * GET, no nonce, the nonce of another entry, of the choice live or of
	 * another report, the choice live with its own nonce, the state of
	 * another entry, confirmed not true and the connection of the AI, the
	 * report of another account, the page here or a field of the effect
	 * changed since loading, the fetching holding its lock (two clicks at
	 * once), running, or with another report; the valid POST (the same,
	 * with the state of the page loaded again) takes the page over, the
	 * pair is active with real bases and the row shows what the run wrote.
	 * Sonst (red at the head of P2a): no row has a button and no handler
	 * takes the POST.
	 */
	public function testOnlyTheClickOfThePersonDecidesAndEveryOtherPostLeavesThePair(): void {
		list( $page, $n ) = self::kontakt( array( 'impressum' ) );
		$m                = (int) self::entry_of( 'post', 'impressum' )['n'];
		$state            = self::form_of( $n );
		$html             = self::row_html( $n );
		self::assertStringContainsString( 'name="action" value="ab_mcp_transfer_decide"', $html );
		self::assertStringContainsString( 'Put the version from the copy live', $html );
		self::assertStringNotContainsString( 'data-ab-auto', $html, 'The click of the person, no run by itself.' );
		$post    = self::post_of( $n, $state );
		$pair    = self::pair_of( 'post', $page );
		$runs    = self::runs();
		$nothing = static function ( string $case ) use ( $page, $pair, $runs ): void {
			self::assertSame( $runs, self::runs(), $case . ': no run.' );
			self::assertNull( AB_MCP_Sync_Run::open_run(), $case );
			self::assertSame( 'Schreiben Sie uns.', self::row_a( $page )['post_content'], $case );
			self::assertSame( $pair, self::pair_of( 'post', $page ), $case . ': the pair byte for byte.' );
		};
		self::assertSame( 'unclear', $pair['state'] );

		// No right: an editor, with a nonce of their own.
		$admin  = get_current_user_id();
		$editor = wp_insert_user(
			array(
				'user_login' => 'redaktor-entscheid',
				'user_pass'  => wp_generate_password(),
				'role'       => 'editor',
			)
		);
		self::assertIsInt( $editor );
		wp_set_current_user( $editor );
		try {
			$took = self::took( array( '_wpnonce' => wp_create_nonce( 'ab_mcp_transfer_decide_' . $post['report_id'] . '_' . $n . '_staging' ) ) + $post );
		} finally {
			wp_set_current_user( $admin );
		}
		self::assertSame( array( 'die', 'Insufficient permissions.' ), $took );
		$nothing( 'no right' );

		// A GET; no nonce, the nonce of another entry, choice or report.
		$took = self::took( $post, 'GET' );
		self::assertSame( 'die', $took[0] );
		self::assertStringContainsString( 'work only from their buttons', $took[1] );
		$other = array(
			'none'         => array_diff_key( $post, array( '_wpnonce' => true ) ),
			'other entry'  => array( '_wpnonce' => self::post_of( $m, $state )['_wpnonce'] ) + $post,
			'other choice' => array( '_wpnonce' => self::post_of( $n, $state, 'live' )['_wpnonce'] ) + $post,
			'other report' => array( '_wpnonce' => wp_create_nonce( 'ab_mcp_transfer_decide_' . str_repeat( 'a', 32 ) . '_' . $n . '_staging' ) ) + $post,
		);
		foreach ( $other as $case => $sent ) {
			self::assertSame( 'die', self::took( $sent )[0], $case );
			$nothing( $case );
		}

		// The choice live, with its own nonce (W1 is not in this branch).
		$said = self::refused( self::post_of( $n, $state, 'live' ) );
		self::assertStringContainsString( 'staging version', $said );
		$nothing( 'choice live' );

		// The state of another entry.
		self::refused( array( 'state' => self::form_of( $m ) ) + $post );
		$nothing( 'state of another entry' );

		// Not confirmed; the connection of the AI.
		$run_id = 0;
		self::assertInstanceOf( \WP_Error::class, AB_MCP_Transfer::decide( $post['report_id'], $n, 'staging', $state, false, $run_id ) );
		$token = new ReflectionProperty( AB_MCP_Auth::class, 'current_token_hash' );
		$token->setValue( null, str_repeat( 'b', 64 ) );
		try {
			$refused = AB_MCP_Transfer::decide( $post['report_id'], $n, 'staging', $state, true, $run_id );
		} finally {
			$token->setValue( null, '' );
		}
		self::assertInstanceOf( \WP_Error::class, $refused );
		self::assertSame( 0, $run_id );
		$nothing( 'AI' );

		// The report of another account.
		$second = wp_insert_user(
			array(
				'user_login' => 'zweite-verwalterin',
				'user_pass'  => wp_generate_password(),
				'role'       => 'administrator',
			)
		);
		self::assertIsInt( $second );
		wp_set_current_user( $second );
		try {
			$said = self::refused( array( '_wpnonce' => wp_create_nonce( 'ab_mcp_transfer_decide_' . $post['report_id'] . '_' . $n . '_staging' ) ) + $post );
		} finally {
			wp_set_current_user( $admin );
		}
		self::assertStringContainsString( 'Staging', $said );
		$nothing( 'another account' );

		// The page here changed since loading; a featured image set here (a field of the effect).
		wp_update_post( wp_slash( array( 'ID' => $page, 'post_content' => 'Schreiben Sie uns bald.' ) ) );
		self::refused( $post );
		self::assertSame( $runs, self::runs() );
		self::assertSame( $pair, self::pair_of( 'post', $page ), 'The page changed: the pair byte for byte.' );
		wp_update_post( wp_slash( array( 'ID' => $page, 'post_content' => 'Schreiben Sie uns.' ) ) );
		$post['state'] = self::form_of( $n );
		$image         = self::upload_a( 'hier.jpg', 'image/jpeg', self::jpeg( 50, 50, array( 9, 9, 9 ) ), array( 'post_title' => 'Hier' ) );
		update_post_meta( $page, '_thumbnail_id', $image );
		self::refused( $post );
		$nothing( 'featured image' );
		delete_post_meta( $page, '_thumbnail_id' );
		$post['state'] = self::form_of( $n );

		// The fetching holds its lock (a click at the same time); it runs; it has another report.
		$lock = AB_MCP_Sync_Order::lock( AB_MCP_Sync_Pickup::OPTION_LOCK, 300 );
		self::assertIsString( $lock );
		try {
			$said = self::refused( $post );
		} finally {
			AB_MCP_Sync_Order::unlock( AB_MCP_Sync_Pickup::OPTION_LOCK, $lock );
		}
		self::assertStringContainsString( 'fetch', strtolower( $said ) );
		$nothing( 'lock of the fetching' );
		self::fetch( true );
		self::refused( $post );
		$nothing( 'fetching runs' );
		self::fetch();
		self::assertNotSame( $post['report_id'], self::report_id() );
		self::refused( $post );
		$nothing( 'another report' );

		// The same POST with the state of the page loaded again: the click.
		$n      = (int) self::entry_of( 'post', 'kontakt' )['n'];
		$run_id = self::decided( self::post_of( $n, self::form_of( $n ) ) );
		$run    = AB_MCP_Sync_Run::get( $run_id );
		self::assertSame( 'closed_done', $run['state'] ?? null, (string) wp_json_encode( $run ) );
		self::assertSame( 'Rufen Sie uns an.', self::row_a( $page )['post_content'] );
		$after = self::pair_of( 'post', $page );
		self::assertSame( 'active', $after['state'] );
		self::assertNotSame( AB_MCP_Sync_Push::STAGING_COUNTS, $after['base_staging'], 'Real bases after the run.' );
		self::assertSame( 'result', self::row( $n )['decide']['way'] ?? null );
		self::assertStringNotContainsString( 'ab_mcp_transfer_decide', self::row_html( $n ) );
	}

	/**
	 * PA-6, abort, two tabs and Take back. Prüft: after an abort of the run of
	 * the choice before its first write the row stands again with its button,
	 * the form of before is refused with nothing written; a second click on
	 * the same form while the run of the first is open gives that run back
	 * and the row names the run; a form whose run closed is refused; after
	 * Take back the row stands again with its button, the old form is
	 * refused with the pair byte for byte, the new one takes the page over.
	 * Sonst: a second run begins, or the choice has no way back to the click.
	 */
	public function testAnAbortTwoTabsAndTakeBackLeaveOneRunAndTheButtonAgain(): void {
		list( $page, $n ) = self::kontakt();
		$state            = self::form_of( $n );

		// The click begun (the public entrance of the plan), aborted before the first write.
		$report = self::report_id();
		$begun  = AB_MCP_Staging_Gate::as_person( static fn() => AB_MCP_Sync_Push::begin_for_person( array( 'report_id' => $report, 'entry' => $n, 'choice' => 'staging' ), $state, true ) );
		self::assertIsArray( $begun, is_wp_error( $begun ) ? $begun->get_error_message() : '' );
		self::assertIsString( AB_MCP_Transfer::abort( (int) $begun['run_id'] ) );
		$pair = self::pair_of( 'post', $page );
		self::assertSame( array( 'active', AB_MCP_Sync_Push::STAGING_COUNTS ), array( $pair['state'], $pair['base_staging'] ) );
		$fresh = self::form_of( $n );
		$runs  = self::runs();
		self::refused( self::post_of( $n, $state ) );
		self::assertSame( $runs, self::runs() );
		self::assertSame( $pair, self::pair_of( 'post', $page ), 'The form of before the abort: the pair byte for byte.' );
		self::assertSame( 'Schreiben Sie uns.', self::row_a( $page )['post_content'] );

		// Two tabs: one call per click, the run stays open after the first.
		AB_MCP_Sync_Resources::$time = static fn(): array => array(
			'before' => 40,
			'after'  => 40,
		);
		$post   = self::post_of( $n, $fresh );
		$run_id = self::decided( $post );
		self::assertIsArray( AB_MCP_Sync_Run::open_run() );
		self::assertSame( 'run', self::row( $n )['decide']['way'] ?? null );
		$runs = self::runs();
		self::assertSame( $run_id, self::decided( $post ), 'The second tab: the same run.' );
		self::assertSame( $runs, self::runs() );
		AB_MCP_Sync_Resources::$time = null;
		self::assertIsString( AB_MCP_Transfer::go_on( $run_id ) );
		self::assertSame( 'closed_done', AB_MCP_Sync_Run::get( $run_id )['state'] ?? null );
		self::assertSame( 'Rufen Sie uns an.', self::row_a( $page )['post_content'] );
		$runs = self::runs();
		self::refused( $post );
		self::assertSame( $runs, self::runs(), 'The form of a closed run begins none.' );

		// Take back: the row with its button again; the old form refused.
		$view = AB_MCP_Transfer::view( array( 'run' => $run_id ) );
		$back = null;
		foreach ( $view['run']['pairs'] ?? array() as $one ) {
			$back = $one;
		}
		self::assertIsArray( $back, (string) wp_json_encode( $view['run'] ?? null ) );
		self::assertIsString( AB_MCP_Transfer::take_back( $run_id, (int) $back['seq'], (string) $back['plan_state'], true ) );
		self::assertSame( 'Schreiben Sie uns.', self::row_a( $page )['post_content'] );
		$pair  = self::pair_of( 'post', $page );
		$fresh = self::form_of( $n );
		$runs  = self::runs();
		self::refused( $post );
		self::assertSame( $runs, self::runs(), 'The old form after Take back begins no run.' );
		self::assertSame( $pair, self::pair_of( 'post', $page ), 'The old form after Take back: the pair byte for byte.' );
		self::assertSame( 'Schreiben Sie uns.', self::row_a( $page )['post_content'] );
		self::decided( self::post_of( $n, $fresh ) );
		self::assertSame( 'Rufen Sie uns an.', self::row_a( $page )['post_content'] );
	}

	/**
	 * PA-6, the rows without a button and what the click refuses there.
	 * Prüft: an image of the contents without its file, and the page here in
	 * the trash: the row has no button and says why with the way; a POST
	 * with any state writes nothing, the pair byte for byte; a conflict of an
	 * active pair has its button since «Paaren 2» (W2; before, B1: the
	 * sentence of the screen with the way over the AI assistant); the page
	 * here gone since loading refuses the click. Sonst: a button for a click
	 * that cannot go, or a row that names no way.
	 */
	public function testARowWithoutAButtonSaysWhyAndTheClickWritesNothing(): void {
		self::pair();
		$bytes   = self::jpeg( 200, 200, array( 90, 90, 200 ) );
		$inline  = self::upload_b( 'inhalt.jpg', 'image/jpeg', $bytes, array( 'post_title' => 'Inhalt' ) );
		$gallery = wp_insert_post( wp_slash( self::args( 'page', 'galerie', 'Bilder folgen.' ) ), true );
		$trashed = wp_insert_post( wp_slash( self::args( 'page', 'archiv', 'Alt.' ) ), true );
		$gone    = wp_insert_post( wp_slash( self::args( 'page', 'weg', 'Bald weg.' ) ), true );
		$both    = wp_insert_post( wp_slash( self::args( 'page', 'beide', 'Gleich.' ) ), true );
		self::assertIsInt( $gallery );
		self::assertIsInt( $trashed );
		self::assertIsInt( $gone );
		self::assertIsInt( $both );
		$url = AB_MCP_IT_Sites::url( 'b' ) . '/wp-content/uploads/2026/10/inhalt.jpg';
		$b   = self::b(
			array(
				array(
					'op'   => 'insert_post',
					'args' => self::args( 'page', 'galerie', '<!-- wp:image {"id":' . $inline . '} --><figure class="wp-block-image"><img src="' . $url . '" class="wp-image-' . $inline . '"/></figure><!-- /wp:image -->' ),
					'as'   => 'galerie',
				),
				array(
					'op'   => 'insert_post',
					'args' => self::args( 'page', 'archiv', 'Neu.' ),
					'as'   => 'archiv',
				),
				array(
					'op'   => 'insert_post',
					'args' => self::args( 'page', 'weg', 'Noch da.' ),
					'as'   => 'weg',
				),
				array(
					'op'   => 'insert_post',
					'args' => self::args( 'page', 'beide', 'Gleich.' ),
					'as'   => 'beide',
				),
			)
		);
		AB_MCP_Transfer::load();
		self::fetch();
		self::assertSame( 'active', self::pair_of( 'post', $both )['state'], 'The same on both sites: paired by fetching.' );

		// A conflict of the active pair (B1), then a fetching whose files changed on staging.
		wp_update_post( wp_slash( array( 'ID' => $both, 'post_content' => 'Hier anders.' ) ) );
		self::b(
			array(
				array(
					'op'   => 'update_post',
					'args' => array(
						'ID'           => (int) $b['beide'],
						'post_content' => 'Dort anders.',
					),
				),
			)
		);
		wp_update_post( array( 'ID' => $trashed, 'post_status' => 'trash' ) );
		self::fetch(
			false,
			static function () {
				// After the objects came: the file changes on staging, so it does not come.
				self::b( array( array( 'op' => 'put_file', 'path' => '2026/10/inhalt.jpg', 'bytes' => base64_encode( 'anders' ) ) ) );
			}
		);

		// The image of the contents without its file.
		$n    = (int) self::entry_of( 'post', 'galerie' )['n'];
		$pair = self::pair_of( 'post', $gallery );
		$row  = self::row( $n );
		self::assertSame( 'refused', $row['decide']['way'] ?? null, (string) wp_json_encode( $row ) );
		$html = self::row_html( $n );
		self::assertStringNotContainsString( 'ab_mcp_transfer_decide', $html );
		self::assertStringContainsString( 'image', $html );
		self::refused( self::post_of( $n, str_repeat( 'a', 64 ) ) );
		self::assertNull( AB_MCP_Sync_Run::open_run() );
		self::assertSame( $pair, self::pair_of( 'post', $gallery ), 'The pair byte for byte.' );
		self::assertSame( 'Bilder folgen.', self::row_a( $gallery )['post_content'] );

		// The page here in the trash.
		$n    = (int) self::entry_of( 'post', 'archiv' )['n'];
		$pair = self::pair_of( 'post', $trashed );
		$html = self::row_html( $n );
		self::assertStringNotContainsString( 'ab_mcp_transfer_decide', $html );
		self::assertStringContainsString( 'trash', $html );
		self::refused( self::post_of( $n, str_repeat( 'a', 64 ) ) );
		self::assertSame( $pair, self::pair_of( 'post', $trashed ), 'The pair byte for byte.' );
		self::assertSame( 'trash', self::row_a( $trashed )['post_status'] );

		// The conflict of the active pair: its button since «Paaren 2» (W2; B1 before).
		$n    = (int) self::entry_of( 'post', 'beide' )['n'];
		$row  = self::row( $n );
		$html = self::row_html( $n );
		self::assertSame( 'form', $row['decide']['way'] ?? null, (string) wp_json_encode( $row ) );
		self::assertStringContainsString( 'ab_mcp_transfer_decide', $html );
		self::assertStringNotContainsString( 'AI assistant', $html );
		self::assertStringNotContainsString( 'again', $html );

		// The page here gone since the page was loaded.
		$n     = (int) self::entry_of( 'post', 'weg' )['n'];
		$state = self::form_of( $n );
		$pair  = self::pair_of( 'post', $gone );
		wp_delete_post( $gone, true );
		$runs = self::runs();
		self::refused( self::post_of( $n, $state ) );
		self::assertSame( $runs, self::runs() );
		$after = AB_MCP_Sync_Pairs::get( (int) $pair['id'] );
		self::assertSame( $pair, $after, 'The pair byte for byte.' );
	}

	/**
	 * PA-6, packages there but without the chosen piece. Prüft: with one page
	 * more changed on both sites than fetching brings the contents of
	 * (CHOSEN), the first CHOSEN rows have their button and the one after
	 * has none and says that it gets its button once a page above is
	 * decided, taken over or its pair discarded, and fetching again (B2, T1
	 * of the Behebung at the end of «Paaren 2»), never to take them over first; its POST, with
	 * the state of a form of the page, is refused because the packages hold
	 * no contents of it, and leaves the page, the runs and the pair byte for
	 * byte. Gegenprobe: after the click on a page above and fetching again,
	 * its row has the button and the same POST, with the state of the page
	 * loaded again, takes it over. Sonst: a button for a piece whose contents
	 * are not here, or a click that writes without them.
	 */
	public function testThePackagesWithoutThePieceRefuseItsClickUntilFetchingBringsIt(): void {
		$names = array();
		for ( $i = 1; $i <= AB_MCP_Transfer::CHOSEN; $i++ ) {
			$names[] = 'seite-' . $i;
		}
		list( , $first ) = self::kontakt( $names );
		$rows  = array_values( array_filter( (array) AB_MCP_Transfer::view()['entrance']['unpaired']['rows'], static fn( $row ) => is_array( $row['decide'] ?? null ) ) );
		$forms = array_values( array_filter( $rows, static fn( $row ) => 'form' === $row['decide']['way'] ) );
		$late  = array_values( array_filter( $rows, static fn( $row ) => ! empty( $row['decide']['later'] ) ) );
		self::assertCount( AB_MCP_Transfer::CHOSEN, $forms, (string) wp_json_encode( $rows ) );
		self::assertNotEmpty( $late, 'The rows after the first ' . AB_MCP_Transfer::CHOSEN . ' wait: ' . wp_json_encode( $rows ) );
		$n    = (int) $late[0]['n'];
		$html = self::row_html( $n );
		self::assertSame( 'refused', $late[0]['decide']['way'] );
		self::assertStringNotContainsString( 'ab_mcp_transfer_decide', $html );
		self::assertStringContainsString( 'This gets its button once you have decided the ones above and clicked Put this state live again.', $html );

		// Its POST, with the state of a form of the page: the packages hold no contents of it.
		$page   = self::live_of( $n );
		$name   = (string) self::row_a( $page )['post_name'];
		$pair   = self::pair_of( 'post', $page );
		$runs   = self::runs();
		$post   = self::post_of( $n, (string) $forms[0]['decide']['form'] );
		$run_id = 0;
		$said   = AB_MCP_Transfer::decide( $post['report_id'], $n, 'staging', $post['state'], true, $run_id );
		self::assertInstanceOf( \WP_Error::class, $said );
		self::assertContains( $said->get_error_code(), AB_MCP_Sync_Pickup::NO_CONTENTS, $said->get_error_message() );
		self::assertSame( 0, $run_id );
		self::assertStringContainsString( 'Fetch the state from staging', self::refused( $post ) );
		self::assertSame( $runs, self::runs(), 'No run.' );
		self::assertNull( AB_MCP_Sync_Run::open_run() );
		self::assertSame( 'Hier.', self::row_a( $page )['post_content'] );
		self::assertSame( $pair, self::pair_of( 'post', $page ), 'The pair byte for byte.' );

		// Gegenprobe: a page above taken over, fetching again brings its contents.
		self::assertSame( 'closed_done', AB_MCP_Sync_Run::get( self::decided( self::post_of( $first, self::form_of( $first ) ) ) )['state'] ?? null );
		self::fetch();
		$n      = (int) self::entry_of( 'post', $name )['n'];
		$run_id = self::decided( self::post_of( $n, self::form_of( $n ) ) );
		self::assertSame( 'closed_done', AB_MCP_Sync_Run::get( $run_id )['state'] ?? null );
		self::assertSame( 'Dort.', self::row_a( $page )['post_content'] );
		self::assertSame( 'active', self::pair_of( 'post', $page )['state'] );
	}

	/**
	 * PA-6 for an image as a row of its own, and M4. Prüft: an image on both
	 * sites with other bytes, its pair unclear after fetching, has its row
	 * with the button and says its file on the live site is replaced; the
	 * page whose staging version shows it waits for it without a button and
	 * names both steps (decide the image first, it is in this list, then
	 * fetch again); the click takes the image over (the file on the live
	 * site has the bytes of staging, the pair active), the page still waits
	 * (the report stays) until fetching again, then has its button. Sonst:
	 * an image only over the AI assistant, or a page that names one step.
	 */
	public function testAnImageHasItsOwnRowAndThePageThatWaitsNamesBothSteps(): void {
		self::pair();
		$bytes   = self::jpeg( 100, 100, array( 200, 2, 3 ) );
		$photo   = array( self::upload_a( 'foto.jpg', 'image/jpeg', self::jpeg( 100, 100, array( 1, 2, 3 ) ), array( 'post_title' => 'Foto' ) ), self::upload_b( 'foto.jpg', 'image/jpeg', $bytes, array( 'post_title' => 'Foto' ) ) );
		$gallery = wp_insert_post( wp_slash( self::args( 'page', 'galerie', 'Bilder folgen.' ) ), true );
		self::assertIsInt( $gallery );
		$url = AB_MCP_IT_Sites::url( 'b' ) . '/wp-content/uploads/2026/10/foto.jpg';
		self::b(
			array(
				array(
					'op'   => 'insert_post',
					'args' => self::args( 'page', 'galerie', '<!-- wp:image {"id":' . $photo[1] . '} --><figure class="wp-block-image"><img src="' . $url . '" class="wp-image-' . $photo[1] . '"/></figure><!-- /wp:image -->' ),
					'as'   => 'galerie',
				),
			)
		);
		AB_MCP_Transfer::load();
		self::fetch();

		// The image: a row of its own with the button.
		$n    = (int) self::entry_of( 'attachment', 'foto.jpg' )['n'];
		$pair = self::pair_of( 'attachment', $photo[0] );
		self::assertSame( 'unclear', $pair['state'] );
		$state = self::form_of( $n );
		$html  = self::row_html( $n );
		self::assertStringContainsString( 'Put the version from the copy live', $html );
		self::assertStringContainsString( 'It goes live only with the button here.', $html );
		self::assertNotContains( $n, array_map( 'intval', array_column( (array) ( AB_MCP_Transfer::view()['entrance']['all']['goes'] ?? array() ), 'n' ) ), 'As the row says, the click of the card leaves it.' );
		self::assertStringContainsString( 'image file on the live site is replaced', $html );
		self::assertStringContainsString( '<strong>Foto</strong>', $html );

		// The page that shows it: no button, both steps (M4), the image by the name of its row.
		$m    = (int) self::entry_of( 'post', 'galerie' )['n'];
		$html = self::row_html( $m );
		self::assertStringNotContainsString( 'ab_mcp_transfer_decide', $html );
		self::assertStringContainsString( 'First decide about the image “Foto”', $html, $html );
		self::assertStringContainsString( ': its row under “Different on the copy and on the live site” has a button. Then click Put this state live again.', $html );

		// The click takes the image over; the page waits until fetching again.
		$file   = (string) self::meta_a( $photo[0], '_wp_attached_file' )[0];
		$run_id = self::decided( self::post_of( $n, $state ) );
		self::assertSame( 'closed_done', AB_MCP_Sync_Run::get( $run_id )['state'] ?? null, (string) wp_json_encode( AB_MCP_Sync_Run::get( $run_id ) ) );
		self::assertSame( hash( 'sha256', $bytes ), self::uploads_of( 'a' )[ $file ] ?? null, 'The file on the live site has the bytes of staging.' );
		self::assertSame( 'active', self::pair_of( 'attachment', $photo[0] )['state'] );
		self::assertStringContainsString( 'First decide about the image', self::row_html( $m ) );
		self::fetch();
		$m = (int) self::entry_of( 'post', 'galerie' )['n'];
		self::assertStringContainsString( 'name="action" value="ab_mcp_transfer_decide"', self::row_html( $m ) );
		self::form_of( $m );
	}

	/* -------------------------------------------- Behebung at the end */

	/** The files of the attachments of A whose name holds $key. */
	private static function files_a( string $key ): array {
		$files = array_column( AB_MCP_IT_Sites::rows( 'a', 'postmeta', array( 'meta_key' => '_wp_attached_file' ) ), 'meta_value' );
		return array_values( array_filter( $files, static fn( $file ) => false !== strpos( (string) $file, $key ) ) );
	}

	/** The text of the row of entry $n, as the person reads it. */
	private static function row_text( int $n ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( self::row_html( $n ) ), ENT_QUOTES ) ) );
	}

	/**
	 * B1. Prüft: a page on both sites whose staging version shows an image
	 * that is new there: its row names the image the click adds to the live
	 * site, before the click; the state of the form binds it (a form whose
	 * state does not, the state of a row that did not name it, writes
	 * nothing: no run, no image, the page and the pair byte for byte); the
	 * form of the row takes the page over and adds the image. Sonst: the
	 * click makes an image on the live site that the row did not name.
	 */
	public function testTheRowNamesTheImageTheClickAddsAndItsFormBindsIt(): void {
		self::pair();
		$page = wp_insert_post( wp_slash( self::args( 'page', 'kontakt', 'Schreiben Sie uns.' ) ), true );
		self::assertIsInt( $page );
		$photo = self::upload_b( 'anfahrt.jpg', 'image/jpeg', self::jpeg( 100, 100, array( 9, 120, 3 ) ), array( 'post_title' => 'Anfahrt' ) );
		$url   = AB_MCP_IT_Sites::url( 'b' ) . '/wp-content/uploads/2026/10/anfahrt.jpg';
		self::b(
			array(
				array(
					'op'   => 'insert_post',
					'args' => self::args( 'page', 'kontakt', '<!-- wp:image {"id":' . $photo . '} --><figure class="wp-block-image"><img src="' . $url . '" class="wp-image-' . $photo . '"/></figure><!-- /wp:image -->' ),
					'as'   => 'kontakt',
				),
			)
		);
		AB_MCP_Transfer::load();
		self::fetch();
		$n     = (int) self::entry_of( 'post', 'kontakt' )['n'];
		$state = self::form_of( $n );
		self::assertStringContainsString( 'adds the image "Anfahrt" to the live site', self::row_text( $n ), self::row_text( $n ) );

		// A state that does not bind the image: nothing written.
		$report = self::report_id();
		$plan   = AB_MCP_Staging_Gate::as_person( static fn() => AB_MCP_Sync_Push::plan_for_person( array( 'report_id' => $report, 'entry' => $n, 'choice' => 'staging' ) ) );
		self::assertIsArray( $plan, is_wp_error( $plan ) ? $plan->get_error_message() : '' );
		self::assertSame( $state, $plan['form'] );
		self::assertSame( array( 'Anfahrt' ), array_column( (array) ( $plan['effect']['adds'] ?? array() ), 'name' ) );
		$effect = $plan['effect'];
		unset( $effect['adds'] );
		$print = ( new ReflectionMethod( AB_MCP_Sync_Push::class, 'form_state' ) )->invoke( null, $plan, $n );
		$other = ( new ReflectionMethod( AB_MCP_Sync_Push::class, 'chosen_form' ) )->invoke( null, $print, $effect );
		self::assertIsString( $other );
		self::assertNotSame( $state, $other );
		$pair = self::pair_of( 'post', $page );
		$runs = self::runs();
		self::refused( self::post_of( $n, $other ) );
		self::assertSame( $runs, self::runs() );
		self::assertSame( $pair, self::pair_of( 'post', $page ), 'The pair byte for byte.' );
		self::assertSame( 'Schreiben Sie uns.', self::row_a( $page )['post_content'] );
		self::assertSame( array(), self::files_a( 'anfahrt' ), 'No image on the live site.' );

		// The form of the row: the page taken over, the image added.
		$run_id = self::decided( self::post_of( $n, $state ) );
		self::assertSame( 'closed_done', AB_MCP_Sync_Run::get( $run_id )['state'] ?? null, (string) wp_json_encode( AB_MCP_Sync_Run::get( $run_id ) ) );
		self::assertCount( 1, self::files_a( 'anfahrt' ), 'The image on the live site.' );
		self::assertStringContainsString( 'anfahrt.jpg', self::row_a( $page )['post_content'] );
	}

	/**
	 * B2. Prüft: while the run of the click is open, a POST of the same entry
	 * whose state is not the state of the form that began it (empty, or
	 * another) is refused with its sentence and way and writes nothing: no
	 * step goes on, no run begins, the page as it was; the form of the row
	 * from a second tab still gives the same run. Sonst: any POST with the
	 * nonce goes on with the open run.
	 */
	public function testAPostWithoutTheStateOfItsFormDoesNotGoOnWithTheOpenRun(): void {
		list( $page, $n ) = self::kontakt();
		$state            = self::form_of( $n );
		AB_MCP_Sync_Resources::$time = static fn(): array => array(
			'before' => 40,
			'after'  => 40,
		);
		$run_id = self::decided( self::post_of( $n, $state ) );
		self::assertIsArray( AB_MCP_Sync_Run::open_run() );
		$steps   = AB_MCP_Sync_Run::steps( $run_id );
		$runs    = self::runs();
		$content = self::row_a( $page )['post_content'];
		foreach ( array( '', str_repeat( '0', 64 ) ) as $other ) {
			$said = self::refused( self::post_of( $n, $other ) );
			self::assertMatchesRegularExpression( '/Go on with it/', $said );
			self::assertSame( $steps, AB_MCP_Sync_Run::steps( $run_id ), 'No step went on.' );
			self::assertSame( $runs, self::runs() );
			self::assertSame( $content, self::row_a( $page )['post_content'] );
		}
		self::assertSame( $run_id, self::decided( self::post_of( $n, $state ) ), 'The second tab with the state of its form: the same run.' );
		AB_MCP_Sync_Resources::$time = null;
		self::assertIsString( AB_MCP_Transfer::go_on( $run_id ) );
		self::assertSame( 'closed_done', AB_MCP_Sync_Run::get( $run_id )['state'] ?? null );
		self::assertSame( 'Rufen Sie uns an.', self::row_a( $page )['post_content'] );
	}

	/**
	 * B3. Prüft: a page and the image attached to it (post_parent) on both
	 * sites, both changed, the page showing the image: the page waits for
	 * the image, and the row of the image has its button although its parent
	 * page waits; its click takes the image over and leaves its parent on
	 * the live site as it was; after fetching again the page has its button
	 * and its click takes it over. Sonst: each waits for the other and
	 * neither row has a button.
	 */
	public function testAnImageAttachedToThePageThatShowsItHasItsButtonAndItsClickEndsTheWait(): void {
		self::pair();
		$bytes   = self::jpeg( 100, 100, array( 200, 2, 3 ) );
		$gallery = wp_insert_post( wp_slash( self::args( 'page', 'galerie', 'Bilder folgen.' ) ), true );
		self::assertIsInt( $gallery );
		$photo   = self::upload_a( 'foto.jpg', 'image/jpeg', self::jpeg( 100, 100, array( 1, 2, 3 ) ), array( 'post_title' => 'Foto', 'post_parent' => $gallery ) );
		$photo_b = self::upload_b( 'foto.jpg', 'image/jpeg', $bytes, array( 'post_title' => 'Foto' ) );
		$url     = AB_MCP_IT_Sites::url( 'b' ) . '/wp-content/uploads/2026/10/foto.jpg';
		$on_b    = self::b(
			array(
				array(
					'op'   => 'insert_post',
					'args' => self::args( 'page', 'galerie', '<!-- wp:image {"id":' . $photo_b . '} --><figure class="wp-block-image"><img src="' . $url . '" class="wp-image-' . $photo_b . '"/></figure><!-- /wp:image -->' ),
					'as'   => 'galerie',
				),
			)
		);
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $photo_b, 'post_parent' => (int) $on_b['galerie'] ) ) ) );
		self::assertSame( $gallery, (int) self::row_a( $photo )['post_parent'] );
		AB_MCP_Transfer::load();
		self::fetch();
		self::assertSame( 'unclear', self::pair_of( 'attachment', $photo )['state'] );
		self::assertSame( 'unclear', self::pair_of( 'post', $gallery )['state'] );
		$m = (int) self::entry_of( 'post', 'galerie' )['n'];
		self::assertStringContainsString( 'First decide about the image', self::row_html( $m ) );

		// The image: its button although its parent page waits; the click ends the wait.
		$n      = (int) self::entry_of( 'attachment', 'foto.jpg' )['n'];
		$state  = self::form_of( $n );
		$file   = (string) self::meta_a( $photo, '_wp_attached_file' )[0];
		$run_id = self::decided( self::post_of( $n, $state ) );
		self::assertSame( 'closed_done', AB_MCP_Sync_Run::get( $run_id )['state'] ?? null, (string) wp_json_encode( AB_MCP_Sync_Run::get( $run_id ) ) );
		self::assertSame( hash( 'sha256', $bytes ), self::uploads_of( 'a' )[ $file ] ?? null, 'The file on the live site has the bytes of staging.' );
		self::assertSame( 'active', self::pair_of( 'attachment', $photo )['state'] );
		self::assertSame( $gallery, (int) self::row_a( $photo )['post_parent'], 'Its parent on the live site as it was.' );

		// Fetched again: the page has its button and its click takes it over.
		self::fetch();
		$m      = (int) self::entry_of( 'post', 'galerie' )['n'];
		$run_id = self::decided( self::post_of( $m, self::form_of( $m ) ) );
		self::assertSame( 'closed_done', AB_MCP_Sync_Run::get( $run_id )['state'] ?? null, (string) wp_json_encode( AB_MCP_Sync_Run::get( $run_id ) ) );
		self::assertStringContainsString( 'wp-image-' . $photo, self::row_a( $gallery )['post_content'] );
		self::assertSame( 'active', self::pair_of( 'post', $gallery )['state'] );
	}

	/**
	 * B3 after Codex. Prüft: a page on both sites whose pair is unclear and
	 * an image new on the staging site, attached to it (post_parent) and
	 * shown in it: the image has no button of its own, it waits for the
	 * page (case 1 at its parent); the row of the page names the image and
	 * its click takes the page over and adds the image, attached to the page
	 * on the live site, its pair active. Sonst: the image goes by its own
	 * button and is created on the live site without its parent (0), and
	 * the choice of the page never sets it later.
	 */
	public function testANewImageAttachedToAnUnclearPageWaitsAndGoesWithTheChoiceOfThePage(): void {
		self::pair();
		$gallery = wp_insert_post( wp_slash( self::args( 'page', 'galerie', 'Bilder folgen.' ) ), true );
		self::assertIsInt( $gallery );
		$photo_b = self::upload_b( 'neubild.jpg', 'image/jpeg', self::jpeg( 100, 100, array( 3, 200, 9 ) ), array( 'post_title' => 'Neubild' ) );
		$url     = AB_MCP_IT_Sites::url( 'b' ) . '/wp-content/uploads/2026/10/neubild.jpg';
		$on_b    = self::b(
			array(
				array(
					'op'   => 'insert_post',
					'args' => self::args( 'page', 'galerie', '<!-- wp:image {"id":' . $photo_b . '} --><figure class="wp-block-image"><img src="' . $url . '" class="wp-image-' . $photo_b . '"/></figure><!-- /wp:image -->' ),
					'as'   => 'galerie',
				),
			)
		);
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $photo_b, 'post_parent' => (int) $on_b['galerie'] ) ) ) );
		AB_MCP_Transfer::load();
		self::fetch();
		self::assertSame( 'unclear', self::pair_of( 'post', $gallery )['state'] );

		// The image: no button of its own, it waits for its page.
		$n      = (int) self::entry_of( 'attachment', 'neubild.jpg' )['n'];
		$pieces = array_column( AB_MCP_Transfer::view()['entrance']['pieces'] ?? array(), null, 'n' );
		self::assertArrayHasKey( $n, $pieces, (string) wp_json_encode( $pieces ) );
		self::assertSame( array( 'waits', null ), array( $pieces[ $n ]['verdict'], $pieces[ $n ]['form'] ), (string) wp_json_encode( $pieces[ $n ] ) );
		self::assertSame( array( array( 'post_parent', 1 ) ), array_map( static fn( $h ) => array( $h['at'], $h['case'] ), $pieces[ $n ]['held'] ) );
		self::assertSame( array(), self::files_a( 'neubild' ) );

		// The page: its row names the image, its click adds it attached to the page.
		$m = (int) self::entry_of( 'post', 'galerie' )['n'];
		self::assertStringContainsString( 'adds the image "Neubild" to the live site', self::row_text( $m ), self::row_text( $m ) );
		$run_id = self::decided( self::post_of( $m, self::form_of( $m ) ) );
		self::assertSame( 'closed_done', AB_MCP_Sync_Run::get( $run_id )['state'] ?? null, (string) wp_json_encode( AB_MCP_Sync_Run::get( $run_id ) ) );
		$made = array_values( array_filter( AB_MCP_IT_Sites::rows( 'a', 'postmeta', array( 'meta_key' => '_wp_attached_file' ) ), static fn( $row ) => false !== strpos( (string) $row['meta_value'], 'neubild' ) ) );
		self::assertCount( 1, $made, 'The image on the live site.' );
		$image = (int) $made[0]['post_id'];
		self::assertSame( $gallery, (int) self::row_a( $image )['post_parent'], 'Attached to the page on the live site.' );
		self::assertStringContainsString( 'wp-image-' . $image, self::row_a( $gallery )['post_content'] );
		self::assertSame( array( 'active', 'active' ), array( self::pair_of( 'post', $gallery )['state'], self::pair_of( 'attachment', $image )['state'] ) );
	}

	/* ------------------------------------------------- PA-7, PA-8 «Paaren 2» */

	/**
	 * PA-7 of «Paaren 2» (W2). Prüft: a page on both sites whose pair is
	 * active and that changed on both since (a conflict: base_live is not
	 * the hash here) has a row with what the click writes on the live site,
	 * sentence R and the button «Put the version from the copy live», never the
	 * main button (ab-btn ab-btn--ghost); the click closes its
	 * run, the live site has the staging version, the pair new bases, and
	 * the backup of the step holds the changed live version, not the base;
	 * the way back puts the hash here and the snapshot of the pair back as
	 * before the click, the row stands again with its button, and a second
	 * click takes the page over.
	 * Sonst (red at 632919c0): the row has no form but the sentence with the
	 * AI assistant, and the plan with the choice says
	 * ab_mcp_sync_push_undecidable; at f5e3a52f the row has no sentence R
	 * and a bare ab-btn.
	 */
	public function testAConflictOfAnActivePairHasItsButtonAndTheWayBackKeepsTheLiveVersion(): void {
		list( $page, $n ) = self::conflicts( array( 'beide' ) )['beide'];
		$pair             = self::pair_of( 'post', $page );
		$snapshot         = AB_MCP_Sync_Pairs::snapshot( (int) $pair['id'] );
		$hash             = self::hash_a( $page );
		self::assertSame( 'active', $pair['state'] );
		self::assertNotSame( $hash, (string) $pair['base_live'], 'Changed here since the pair was aligned.' );

		// The row: what the click writes, and the button.
		$plan = self::plan_of( $n );
		self::assertIsArray( $plan, is_wp_error( $plan ) ? $plan->get_error_code() . ': ' . $plan->get_error_message() : '' );
		$state = self::form_of( $n );
		$html  = self::row_html( $n );
		self::assertStringContainsString( 'ab_mcp_transfer_decide', $html );
		self::assertStringContainsString( 'This was changed on the copy and on the live site. Put this state live takes the version from the copy. This changes on the live site:', $html );
		self::assertContains( $n, array_map( 'intval', array_column( (array) ( AB_MCP_Transfer::view()['entrance']['all']['goes'] ?? array() ), 'n' ) ), 'As the row says, the click of the card takes it.' );
		self::assertStringContainsString( 'Put the version from the copy live', $html );
		self::assertStringNotContainsString( 'AI assistant', $html );
		self::assertContains( $n, array_map( 'intval', array_column( (array) ( self::row( $n )['decide']['effect']['objects'] ?? array() ), 'n' ) ), 'The effect names the piece.' );
		self::assertStringContainsString( self::R, $html, 'The same title on both sites: sentence R as it is.' );
		self::assertLessThan( strpos( $html, 'Put the version from the copy live' ), strpos( $html, self::R ), 'Sentence R before the button: ' . $html );
		self::assertStringContainsString( '<button class="ab-btn ab-btn--ghost">Put the version from the copy live</button>', $html, 'Without the date of staging never the main button.' );
		self::assertStringNotContainsString( '<button class="ab-btn">', $html );

		// The click: the staging version on the live site, the changed live version in the backup.
		$run_id = self::decided( self::post_of( $n, $state ) );
		self::assertSame( 'closed_done', AB_MCP_Sync_Run::get( $run_id )['state'] ?? null, (string) wp_json_encode( AB_MCP_Sync_Run::get( $run_id ) ) );
		self::assertSame( 'Dort anders.', self::row_a( $page )['post_content'] );
		$after = self::pair_of( 'post', $page );
		self::assertSame( 'active', $after['state'] );
		self::assertSame( self::hash_a( $page ), (string) $after['base_live'], 'New bases: this site as the run wrote it.' );
		self::assertNotSame( (string) $pair['base_staging'], (string) $after['base_staging'] );
		$kept = null;
		foreach ( AB_MCP_Sync_Run::steps( $run_id ) as $step ) {
			if ( 'post' === ( $step['parts']['object']['kind'] ?? null ) && is_array( $step['parts']['backup'] ?? null ) ) {
				$kept = \AB_MCP_Sync_Backup::get( $run_id, $step['parts']['backup'] );
			}
		}
		self::assertIsArray( $kept, is_wp_error( $kept ) ? $kept->get_error_message() : 'A backup of the step.' );
		self::assertSame( 'Hier anders.', $kept['row']['post_content'] ?? null, 'The backup holds the changed live version.' );

		// The way back: the live version and the pair as before the click, the button again.
		self::way_back( $run_id );
		self::assertSame( 'Hier anders.', self::row_a( $page )['post_content'] );
		self::assertSame( $hash, self::hash_a( $page ), 'The hash here as before the click.' );
		self::assertSame( $snapshot, AB_MCP_Sync_Pairs::snapshot( (int) $pair['id'] ), 'The pair as before the click.' );
		$fresh = self::form_of( $n );
		self::assertNotSame( $state, $fresh );
		$second = self::decided( self::post_of( $n, $fresh ) );
		self::assertSame( 'closed_done', AB_MCP_Sync_Run::get( $second )['state'] ?? null );
		self::assertSame( 'Dort anders.', self::row_a( $page )['post_content'], 'The second click takes the page over.' );
	}

	/**
	 * PA-9 (e) of «Datum» on the live site: a conflict whose live version
	 * holds no time in post_modified_gmt (empty, the zero date, 30 February,
	 * 1969; the version as the object cache gives it, since the table does
	 * not hold the first and the third): decision_of() gives live exactly 0,
	 * and the row has no sentence «Last changed on the live site». With the
	 * stored time the row says it.
	 * Sonst (red at 2b05aff9): for none of the four decision_of() gives 0
	 * (the time of now, a negative number, the 2nd of March, -1).
	 */
	public function testAStoredTimeOfTheLiveVersionThatIsNoTimeGivesTheRowNoDate(): void {
		list( $page, $n ) = self::conflicts( array( 'datum' ) )['datum'];
		$stored           = (string) get_post( $page )->post_modified_gmt;
		self::assertGreaterThan( 0, \AB_MCP_Sync_Rows::modified_at( $stored ) );
		self::assertSame( \AB_MCP_Sync_Rows::modified_at( $stored ), self::row( $n )['decide']['live'] ?? null, 'The stored time.' );
		self::assertStringContainsString( 'Last changed on the live site:', self::row_html( $n ) );
		global $wpdb;
		$raw = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE ID = %d", $page ) );
		self::assertIsObject( $raw );
		try {
			foreach ( array( '', '0000-00-00 00:00:00', '2026-02-30 10:00:00', '1969-12-31 23:59:59' ) as $value ) {
				$cached                    = clone $raw;
				$cached->post_modified_gmt = $value;
				$cached->filter            = 'raw';
				wp_cache_set( $page, $cached, 'posts' );
				self::assertSame( $value, get_post( $page )->post_modified_gmt, 'The live version carries the value.' );
				self::assertSame( 0, self::row( $n )['decide']['live'] ?? null, '«' . $value . '»: no date.' );
				$html = self::row_html( $n );
				self::assertStringContainsString( 'Put the version from the copy live', $html, '«' . $value . '»: the row as before.' );
				self::assertStringNotContainsString( 'Last changed on the live site', $html, '«' . $value . '»: no sentence of a date.' );
			}
		} finally {
			wp_cache_delete( $page, 'posts' );
		}
	}

	/**
	 * PA-9 (c2) of «Datum», with D2. Prüft: a conflict fetched without the
	 * announcement (B gets the orders as from an older live site): no date
	 * of staging, decision_of() gives staging exactly 0, the row has the
	 * date of the live site only, no sentence of staging, and its button as
	 * before. Fetched again as this version fetches, with the announcement:
	 * staging is the time B stores for the page (post_modified_gmt there,
	 * set past every hook), and the row says it below the date of the live
	 * site, never which is newer, the button ab-btn ab-btn--ghost after
	 * sentence R; the click with that form takes the page over (the date
	 * is in no state of the form).
	 * Sonst: red with a date of staging where its line has none (staging_at()
	 * with the time of now in place of the field).
	 */
	public function testTheDateOfStagingComesOnlyWithTheAnnouncementAndStandsBelowThatOfLive(): void {
		list( $page, $n ) = self::conflicts( array( 'beide' ), array(), false )['beide'];
		$live             = \AB_MCP_Sync_Rows::modified_at( (string) get_post( $page )->post_modified_gmt );
		self::assertGreaterThan( 0, $live );
		$said = 'Last changed on the live site: ' . wp_date( 'Y-m-d H:i', $live ) . '.';
		$row  = self::row( $n );
		self::assertSame( 'form', $row['decide']['way'] ?? null, (string) wp_json_encode( $row ) );
		self::assertSame( 0, $row['decide']['staging'] ?? null, 'Without the announcement no date of staging.' );
		$html = self::row_html( $n );
		self::assertStringContainsString( $said, $html );
		self::assertStringNotContainsString( 'Last changed on the staging site', $html );
		self::assertGreaterThan( 0, self::every_button_says_r() );

		// Staging stores another time for the page, past every hook; fetched with the announcement.
		self::b(
			array(
				array(
					'op'   => 'raw_post',
					'post' => (int) self::entry_of( 'post', 'beide' )['staging']['ref'],
					'set'  => array( 'post_modified_gmt' => '2025-11-02 08:15:00' ),
				),
			)
		);
		self::fetch();
		$entry = self::entry_of( 'post', 'beide' );
		self::assertSame( 'conflict', $entry['result'] ?? null, (string) wp_json_encode( $entry ) );
		$n       = (int) $entry['n'];
		$staging = gmmktime( 8, 15, 0, 11, 2, 2025 );
		self::assertSame( $staging, self::row( $n )['decide']['staging'] ?? null, 'The time B stores.' );
		self::assertSame( $live, self::row( $n )['decide']['live'] ?? null );
		$html = self::row_html( $n );
		$says = 'Last changed on the copy: ' . wp_date( 'Y-m-d H:i', $staging ) . '.';
		self::assertStringContainsString( $says, $html );
		self::assertLessThan( (int) strpos( $html, $says ), (int) strpos( $html, $said ), 'Below the date of the live site: ' . $html );
		self::assertDoesNotMatchRegularExpression( '/\b(newer|older)\b/i', wp_strip_all_tags( $html ) );
		self::assertGreaterThan( 0, self::every_button_says_r() );
		$run_id = self::decided( self::post_of( $n, self::form_of( $n ) ) );
		self::assertSame( 'closed_done', AB_MCP_Sync_Run::get( $run_id )['state'] ?? null, (string) wp_json_encode( AB_MCP_Sync_Run::get( $run_id ) ) );
		self::assertSame( 'Dort anders.', self::row_a( $page )['post_content'] );
	}

	/**
	 * B1 of the Behebung at the end of «Paaren 2». Prüft: a conflict whose
	 * title changed on both sites, here «Impressum», on staging «Kontakt»:
	 * the row names the staging version «Kontakt» and, in sentence R before
	 * its button, the page on the live site that the click replaces, by its
	 * title «Impressum»; the click writes the title of staging over it. A
	 * row whose titles are the same says sentence R as it is (PA-7).
	 * Sonst (red at e98b0721): the row names only «Kontakt», while the click
	 * writes over the page «Impressum».
	 */
	public function testAConflictWhoseTitlesDifferNamesTheLivePageItReplaces(): void {
		list( $page, $n ) = self::conflicts( array( 'beide' ), array( 'beide' => array( 'Impressum', 'Kontakt' ) ) )['beide'];
		self::assertSame( 'Impressum', self::row_a( $page )['post_title'] );
		$html = self::row_html( $n );
		self::assertStringContainsString( '<strong>Kontakt</strong>', $html, 'The row names the staging version.' );
		self::assertStringContainsString( 'The click replaces the version on the live site, the page “Impressum”. The old version is kept for at least 7 days.', $html );
		self::assertLessThan( strpos( $html, 'Put the version from the copy live' ), (int) strpos( $html, 'Impressum' ), 'Before the button: ' . $html );
		$run_id = self::decided( self::post_of( $n, self::form_of( $n ) ) );
		self::assertSame( 'closed_done', AB_MCP_Sync_Run::get( $run_id )['state'] ?? null, (string) wp_json_encode( AB_MCP_Sync_Run::get( $run_id ) ) );
		self::assertSame( 'Kontakt', self::row_a( $page )['post_title'], 'The click wrote over the page «Impressum».' );
	}

	/**
	 * PA-8 of «Paaren 2», the refusals at the place that writes over a
	 * changed live version. Prüft, each with nothing written, the pair byte
	 * for byte and the hash here as it was: the page here changed after the
	 * page was loaded (Gegenprobe: put back, the same POST takes it over);
	 * an abort after the run began, before its first write (the row stands
	 * again with its button, the click goes); the pair aligned anew since
	 * the report (N3), the plan computed fresh with the choice: unclear,
	 * base_live the hash here, base_staging the hash of the staging line,
	 * each refused as a plan not shown and the row without its button
	 * (Gegenprobe: the bases of before aligned again, the fresh form takes
	 * the page over); the tool plans no run of one piece, with a choice
	 * neither. Every row with the button says sentence R before it, never
	 * the main button; a row without the button does not say it.
	 * Sonst (red with the rule N3 off): the fresh plan gives a form, and the
	 * click with it writes the staging version over the live version; at
	 * f5e3a52f no sentence R and a bare ab-btn.
	 */
	public function testTheClickOnAConflictWritesNothingWhereItsPlanNoLongerHolds(): void {
		$pages = self::conflicts( array( 'erste', 'zweite', 'dritte', 'vierte', 'fuenfte' ) );
		self::assertGreaterThanOrEqual( 5, self::every_button_says_r(), 'Sentence R on every row with the button, the five conflicts among them.' );

		// The page here changed after the page was loaded.
		list( $page, $n ) = $pages['erste'];
		$state            = self::form_of( $n );
		$pair             = self::pair_of( 'post', $page );
		wp_update_post( wp_slash( array( 'ID' => $page, 'post_content' => 'Inzwischen anders.' ) ) );
		$hash = self::hash_a( $page );
		$runs = self::runs();
		self::refused( self::post_of( $n, $state ) );
		self::assertSame( $runs, self::runs() );
		self::assertSame( $pair, self::pair_of( 'post', $page ), 'The pair byte for byte.' );
		self::assertSame( $hash, self::hash_a( $page ) );
		wp_update_post( wp_slash( array( 'ID' => $page, 'post_content' => 'Hier anders.' ) ) );
		self::decided( self::post_of( $n, $state ) );
		self::assertSame( 'Dort anders.', self::row_a( $page )['post_content'], 'Gegenprobe: put back, the same POST takes it over.' );

		// An abort after the run began, before its first write.
		list( $page, $n ) = $pages['zweite'];
		$state            = self::form_of( $n );
		$pair             = self::pair_of( 'post', $page );
		$hash             = self::hash_a( $page );
		$report           = self::report_id();
		$begun            = AB_MCP_Staging_Gate::as_person( static fn() => AB_MCP_Sync_Push::begin_for_person( array( 'report_id' => $report, 'entry' => $n, 'choice' => 'staging' ), $state, true ) );
		self::assertIsArray( $begun, is_wp_error( $begun ) ? $begun->get_error_message() : '' );
		self::assertIsString( AB_MCP_Transfer::abort( (int) $begun['run_id'] ) );
		self::assertSame( $pair, self::pair_of( 'post', $page ), 'No alignment of an active pair: byte for byte.' );
		self::assertSame( $hash, self::hash_a( $page ) );
		self::assertSame( 'Hier anders.', self::row_a( $page )['post_content'] );
		self::decided( self::post_of( $n, self::form_of( $n ) ) );
		self::assertSame( 'Dort anders.', self::row_a( $page )['post_content'], 'The row stands again with its button, and the click goes.' );

		// The pair aligned anew since the report (N3), the plan computed fresh.
		foreach ( array(
			'dritte'  => 'unclear',
			'vierte'  => 'base_live',
			'fuenfte' => 'base_staging',
		) as $name => $case ) {
			list( $page, $n ) = $pages[ $name ];
			$pair             = self::pair_of( 'post', $page );
			$id               = (int) $pair['id'];
			$plan             = self::plan_of( $n );
			self::assertIsArray( $plan, $case . ': ' . ( is_wp_error( $plan ) ? $plan->get_error_message() : '' ) );
			$item = array_values( array_filter( $plan['objects'], static fn( $one ) => (int) $one['n'] === $n ) )[0];
			$read = AB_MCP_Sync_Pairs::snapshot_hash( AB_MCP_Sync_Pairs::snapshot( $id ) );
			$set  = 'unclear' === $case
				? AB_MCP_Sync_Pairs::set_state( $id, 'unclear', $read )
				: AB_MCP_Sync_Pairs::realign(
					$id,
					array(
						'canon'        => (string) $pair['canon'],
						'base_live'    => 'base_live' === $case ? (string) $item['live_hash'] : (string) $pair['base_live'],
						'base_staging' => 'base_staging' === $case ? (string) $item['staging_hash'] : (string) $pair['base_staging'],
					),
					$read,
					true
				);
			self::assertFalse( is_wp_error( $set ), $case . ': ' . ( is_wp_error( $set ) ? $set->get_error_message() : '' ) );
			$changed = self::pair_of( 'post', $page );
			$hash    = self::hash_a( $page );
			$runs    = self::runs();
			$fresh   = self::plan_of( $n );
			if ( is_array( $fresh ) ) {
				// Only with the rule off (the red run): the click with the fresh form writes.
				self::took( self::post_of( $n, (string) $fresh['form'] ) );
			}
			self::assertSame( $hash, self::hash_a( $page ), $case . ': nothing written here.' );
			self::assertSame( $changed, self::pair_of( 'post', $page ), $case . ': the pair byte for byte.' );
			self::assertSame( $runs, self::runs(), $case . ': no run.' );
			self::assertInstanceOf( \WP_Error::class, $fresh, $case );
			self::assertSame( 'ab_mcp_sync_push_shown', $fresh->get_error_code(), $case . ': ' . $fresh->get_error_message() );
			$html = self::row_html( $n );
			self::assertStringNotContainsString( 'ab_mcp_transfer_decide', $html, $case . ': ' . $html );
			self::assertStringContainsString( 'AlphaBridge has to look at the copy again before this can go live. Click Put this state live above.', $html, $case . ': the way.' );
			self::every_button_says_r();

			// Gegenprobe: the bases of before aligned again, the fresh form takes the page over.
			$back = AB_MCP_Sync_Pairs::realign(
				$id,
				array(
					'canon'        => (string) $pair['canon'],
					'base_live'    => (string) $pair['base_live'],
					'base_staging' => (string) $pair['base_staging'],
				),
				AB_MCP_Sync_Pairs::snapshot_hash( AB_MCP_Sync_Pairs::snapshot( $id ) ),
				true
			);
			self::assertFalse( is_wp_error( $back ), $case );
			self::assertStringContainsString( self::R, self::row_html( $n ), $case . ': sentence R with the button again.' );
			self::every_button_says_r();
			self::decided( self::post_of( $n, self::form_of( $n ) ) );
			self::assertSame( 'Dort anders.', self::row_a( $page )['post_content'], $case . ': Gegenprobe.' );
		}

		// The tool plans no run of one piece, with a choice neither (over the
		// connection of the report, so only the mode is refused).
		$args = array(
			'action'                  => 'plan',
			'report_id'               => self::report_id(),
			'select'                  => array( $n ),
			\AB_MCP_Sync_Single::MODE => $n,
			'choices'                 => array(
				array(
					'entry'  => $n,
					'choice' => 'staging_wins',
				),
			),
		);
		$tool = AB_MCP_Staging_Gate::as_person( static fn() => AB_MCP_Sync_Push::call( $args ) );
		self::assertInstanceOf( \WP_Error::class, $tool );
		self::assertStringContainsString( 'single_item', $tool->get_error_message() );
	}
}
