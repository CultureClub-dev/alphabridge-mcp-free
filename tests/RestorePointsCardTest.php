<?php
/**
 * The restore points of a staging copy and their card (S1, part 1b): the
 * points, their number and days, the first point, «Save this state», ✕ with
 * its question, the gate of run_tool() with the point lock, and where the
 * card says why points do not hold. The database stands in through the
 * calls object (tests/restore-points-stubs.php); what MariaDB does itself
 * is shown in tests/integration/RestorePointsPointsTest.php.
 *
 * What must hold:
 *
 * - R1 (H1): on a confirmed staging copy with a pair the card stands, also
 *   with undo switched off; without a pair it says sentence 44. On the live
 *   site and with an open role there is no card, the gate takes no lock,
 *   and both handlers change nothing and say sentence 41.
 * - R2 (H5, A1): the first point stands before the first writing tool runs,
 *   under the point lock, and only once. «Save this state» sets points up
 *   to the most; the next one is not set (sentence 15). Where another
 *   connection holds the point lock longer than 10 s, nothing is set
 *   (sentence 55), and a writing tool gets sentence 37 and does not run.
 *   Each point says how long it stays; after its days it is gone and line
 *   16 says so. ✕ without the field of the question changes nothing and the
 *   page asks; with it only that point falls.
 * - R3 (Naht 1): without filters 3 points and 7 days; with the two filters
 *   (10 and 0) ten points that stay until removed (sentence 7). Without the
 *   filters again all ten stay, «Save this state» is closed, and each gets
 *   an end 7 days from then; it loses it where the filters come back.
 *   Nothing of this while the copy goes back. Sentence 17 only where
 *   pro_offered().
 * - R5 on the card (part 1d): where the images of the live points come to
 *   more than the limit less 8 MB, the card says sentence 35; a point with
 *   a note or an open mark says sentence 46 with the time of the change
 *   instead of its small line (the gate itself against MariaDB:
 *   RestorePointsPointsTest).
 * - PB3 (decision of the lead): on a database server that does not hold
 *   two named locks the card says so before any click, and no point is set.
 * - T6: the anchor in STAGING_ANCHORS; the two forms with their handlers
 *   and nonces; option, mark, the lock row, the version and the two tables
 *   in uninstall.php; on a network no card and no tables; sentence 39 is
 *   gone.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Admin;
use AB_MCP_Auth;
use AB_MCP_Guidance;
use AB_MCP_REST_Controller;
use AB_MCP_Restore_Points;
use AB_MCP_Settings;
use AB_MCP_Staging;
use AbTestExit;
use AbTestRestoreCalls;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;
use WP_Error;

final class RestorePointsCardTest extends TestCase {

	/** The live site of the pair. */
	const LIVE = 'https://www.example.com';

	private AbTestRestoreCalls $db;

	/** @var int Calls that reached the writing tool. */
	private int $runs = 0;

	/** @var array What the tool saw of the points and the lock when it ran. */
	private array $seen = array();

	protected function setUp(): void {
		ab_test_reset();
		ab_test_add_user( 3 );
		$GLOBALS['ab_test_current_user'] = 3;
		$GLOBALS['ab_test_can']          = static fn(): bool => true;
		$_GET                            = array();
		$_POST                           = array();
		$_REQUEST                        = array();
		$this->db                        = ab_test_restore_calls();
		self::hash( '' );
		update_option( AB_MCP_Restore_Points::DB_OPTION, (string) AB_MCP_Restore_Points::VERSION );
		$this->runs = 0;
		$this->seen = array();
	}

	protected function tearDown(): void {
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
		unset( $_SERVER['REQUEST_METHOD'] );
		self::hash( '' );
		( new ReflectionProperty( AB_MCP_Auth::class, 'current_scope' ) )->setValue( null, 'full' );
	}

	/* ------------------------------------------------------------ helpers */

	private static function hash( string $hash ): void {
		( new ReflectionProperty( AB_MCP_Auth::class, 'current_token_hash' ) )->setValue( null, $hash );
	}

	/** This site a staging copy, confirmed on the form; with the live site as its pair unless $pair is false. */
	private function staging( bool $pair = true ): void {
		self::assertIsArray( AB_MCP_Staging::save( AB_MCP_Staging::ROLE_STAGING, $pair ? self::LIVE : '', null, 3, AB_MCP_Staging::SOURCE_FORM ) );
		$this->fresh();
	}

	/** A new request: the restore points forget what they read; the same database stays. */
	private function fresh(): void {
		AB_MCP_Restore_Points::forget();
		( new ReflectionProperty( AB_MCP_Restore_Points::class, 'naht_restore_points' ) )->setValue( null, $this->db );
	}

	/** The card as the page draws it. */
	private function card(): string {
		$m = new ReflectionMethod( AB_MCP_Admin::class, 'restore_points_card_html' );
		return (string) $m->invoke( new AB_MCP_Admin() );
	}

	private static function text( string $html ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES ) ) );
	}

	/**
	 * A form of the card sent to its handler as a POST: the note it lands on.
	 *
	 * @return string The ab_notice, or 'ask:<n>' where the page asks about a point.
	 */
	private function click( string $handler, array $post ): string {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = $post;
		$_REQUEST                  = $post;
		try {
			( new AB_MCP_Admin() )->$handler();
			self::fail( 'The handler ended without a redirect.' );
		} catch ( AbTestExit $exit ) {
			self::assertSame( 'redirect', $exit->kind, $exit->detail );
			self::assertStringEndsWith( '#ab-restore-points', $exit->detail, 'Back at the card.' );
			$query = array();
			parse_str( (string) parse_url( $exit->detail, PHP_URL_QUERY ), $query );
			if ( isset( $query['ab_rp_back'] ) ) {
				return 'back:' . $query['ab_rp_back'];
			}
			return isset( $query['ab_rp_remove'] ) ? 'ask:' . $query['ab_rp_remove'] : (string) ( $query['ab_notice'] ?? '' );
		} finally {
			$_POST    = array();
			$_REQUEST = array();
			$this->fresh();
		}
		return '';
	}

	private function save(): string {
		return $this->click( 'handle_restore_point_save', array( '_wpnonce' => 'nonce-ab_mcp_restore_point_save' ) );
	}

	private function remove( int $number, bool $asked ): string {
		$post = array(
			'_wpnonce' => 'nonce-ab_mcp_restore_point_remove_' . $number,
			'point'    => (string) $number,
		);
		if ( $asked ) {
			$post['confirm'] = '1';
		}
		return $this->click( 'handle_restore_point_remove', $post );
	}

	/** «Back to» sent to its handler, with or without the field of the question. */
	private function back( int $number, bool $asked, string $nonce = '' ): string {
		$post = array(
			'_wpnonce' => '' !== $nonce ? $nonce : 'nonce-ab_mcp_restore_point_back_' . $number,
			'point'    => (string) $number,
		);
		if ( $asked ) {
			$post['confirm'] = '1';
		}
		return $this->click( 'handle_restore_point_back', $post );
	}

	/** The notice the page shows for an ab_notice, as text. */
	private static function notice_of( string $key ): string {
		$_GET['ab_notice'] = $key;
		ob_start();
		( new ReflectionMethod( AB_MCP_Admin::class, 'notice' ) )->invoke( new AB_MCP_Admin() );
		unset( $_GET['ab_notice'] );
		return self::text( (string) ob_get_clean() );
	}

	/** The stored state with a change, as «Back to» or its handler leaves it. */
	private function store( array $change ): void {
		$this->db->row = serialize( array_merge( $this->db->state(), $change ) );
		$this->fresh();
	}

	/** The points as stored, by number. */
	private function points(): array {
		$out = array();
		foreach ( $this->db->state()['points'] ?? array() as $point ) {
			$out[ (int) $point['number'] ] = $point;
		}
		return $out;
	}

	/** Pro on this copy, or its end: the two filters it gives (10 points, no end). */
	private function pro( bool $on ): void {
		unset( $GLOBALS['ab_test_filters']['ab_mcp_restore_points_max'], $GLOBALS['ab_test_filters']['ab_mcp_restore_point_days'] );
		if ( $on ) {
			add_filter( 'ab_mcp_restore_points_max', static fn() => 10 );
			add_filter( 'ab_mcp_restore_point_days', static fn() => 0 );
		}
		$this->fresh();
	}

	/** A copy with that many points, all set with Pro there. */
	private function with_pro_points( int $count ): void {
		$this->staging();
		$this->pro( true );
		$this->card();
		for ( $i = 2; $i <= $count; $i++ ) {
			self::assertSame( 'rp_saved', $this->save() );
		}
		self::assertSame( $count, $this->ends()[0] ?? 0, 'Every point without an end.' );
	}

	/** Time passes: every point as it stands that many seconds later. */
	private function later( int $seconds ): void {
		$points = $this->db->state()['points'];
		foreach ( $points as &$point ) {
			$point['time'] -= $seconds;
			if ( 0 !== $point['expires'] ) {
				$point['expires'] -= $seconds;
			}
		}
		unset( $point );
		$this->store( array( 'points' => $points ) );
	}

	/** How many stored points have which end: seconds => points, 0 for none. */
	private function ends(): array {
		return array_count_values( array_column( $this->points(), 'expires' ) );
	}

	/** A writing tool that notes what it saw of the points and the point lock. */
	private function writer(): array {
		return array(
			'capability'  => 'edit_posts',
			'inputSchema' => array(
				'type'       => 'object',
				'properties' => array( 'title' => array( 'type' => 'string' ) ),
			),
			'callback'    => function ( array $args ) {
				++$this->runs;
				$this->seen = array(
					'points' => count( $this->points() ),
					'held'   => $this->db->held,
				);
				return array( 'updated' => true );
			},
		);
	}

	/** Run a writing tool through run_tool() with a connection, as tools/call does. */
	private function tool() {
		AB_MCP_Settings::set( 'site_mode', 'full' );
		( new ReflectionProperty( AB_MCP_Auth::class, 'current_scope' ) )->setValue( null, 'full' );
		$token = AB_MCP_Settings::add_token( 3, 'Claude' );
		self::assertSame( 3, AB_MCP_Auth::verify_token( $token ) );
		try {
			return AB_MCP_REST_Controller::run_tool( 'wp_update_post', $this->writer(), array( 'title' => 'x' ) );
		} finally {
			self::hash( '' );
			$this->fresh();
		}
	}

	/* --------------------------------------------------- R1: where (H1) */

	public function testOnAConfirmedCopyWithAPairTheCardStandsAlsoWithUndoOff(): void {
		$this->staging();
		AB_MCP_Settings::set_tool_state( array( 'wp_undo' => false ) );
		$html = $this->card();
		self::assertSame( 1, substr_count( $html, 'id="ab-restore-points"' ), 'One card.' );
		$text = self::text( $html );
		self::assertStringContainsString( 'Restore points', $text );
		self::assertStringContainsString( '1 of 3 used. Go back to a restore point to undo changes made on this copy since then.', $text, 'The head: sentences 2 and 3, with the first point.' );
		self::assertStringContainsString( 'when the copy was made · nothing changed since', $text, 'The first point (sentences 8 and 11).' );
		self::assertStringContainsString( 'Save this state', $text );
	}

	public function testWithoutAPairTheCardSaysHowToConnectAndSetsNoPoint(): void {
		$this->staging( false );
		$text = self::text( $this->card() );
		self::assertStringContainsString( 'Restore points work once this copy is connected to your live site. Connect it under More settings → Role of this site on this page.', $text );
		self::assertStringNotContainsString( 'Save this state', $text );
		self::assertSame( array(), $this->points() );
		self::assertSame( 'rp_unavailable', $this->save(), 'Nothing saved: the card says why.' );
		self::assertSame( array(), $this->points() );
	}

	public function testOnTheLiveSiteOrWithAnOpenRoleNoCardNoLockAndEveryHandlerSays41(): void {
		foreach ( array( 'live' => AB_MCP_Staging::ROLE_PRODUCTION, 'open' => AB_MCP_Staging::ROLE_UNCONFIRMED ) as $case => $role ) {
			AB_MCP_Staging::save( $role, AB_MCP_Staging::ROLE_PRODUCTION === $role ? 'https://staging.example.com' : '', null, 3, AB_MCP_Staging::SOURCE_FORM );
			$this->fresh();
			self::assertSame( '', $this->card(), $case . ': no card.' );
			self::assertSame( 'rp_not_staging', $this->save(), $case . ': «Save this state» says sentence 41.' );
			self::assertSame( 'rp_not_staging', $this->remove( 1, true ), $case . ': ✕ says sentence 41.' );
			self::assertSame( array(), $this->points(), $case . ': no point.' );
			self::assertSame( array(), $this->db->locks, $case . ': the handlers took no lock.' );
			if ( AB_MCP_Staging::ROLE_PRODUCTION === $role ) {
				$this->tool();
				self::assertSame( 1, $this->runs, $case . ': the tool ran.' );
				self::assertSame( array(), $this->db->locks, $case . ': the gate took no lock.' );
			}
		}
		$_GET['ab_notice'] = 'rp_not_staging';
		ob_start();
		( new ReflectionMethod( AB_MCP_Admin::class, 'notice' ) )->invoke( new AB_MCP_Admin() );
		self::assertStringContainsString( 'That did not work: restore points exist only on a staging copy. Nothing was changed. On your live site, AlphaBridge → Staging shows how to make one.', (string) ob_get_clean() );
	}

	/* ------------------------------------------- R2: points (H5, A1) */

	public function testTheFirstPointStandsBeforeTheFirstWritingToolRunsAndOnlyOnce(): void {
		$this->staging();
		self::assertSame( array( 'updated' => true ), $this->tool() );
		self::assertSame(
			array(
				'points' => 1,
				'held'   => 1,
			),
			$this->seen,
			'The tool ran after the first point, under the point lock.'
		);
		self::assertSame( 0, $this->db->held, 'The lock is free after the call.' );
		$first = $this->points()[1];
		self::assertSame( AB_MCP_Restore_Points::ORIGIN_AUTO, $first['origin'] );
		self::assertSame( '1', get_option( AB_MCP_Restore_Points::MARK ), 'Points stand.' );

		$this->tool();
		self::assertSame( 1, count( $this->points() ), 'Once per confirmation.' );
		self::assertStringContainsString( 'when the copy was made', self::text( $this->card() ) );
		self::assertSame( 1, count( $this->points() ), 'Opening the page sets none more.' );
	}

	public function testSaveThisStateSetsUpToTheMostAndTheNextOneNot(): void {
		$this->staging();
		$this->card();
		self::assertSame( 'rp_saved', $this->save() );
		self::assertSame( 'rp_saved', $this->save() );
		self::assertSame( array( 1, 2, 3 ), array_keys( $this->points() ) );
		self::assertSame( AB_MCP_Restore_Points::ORIGIN_HAND, $this->points()[3]['origin'] );
		self::assertSame( 'rp_full', $this->save(), 'The fourth: sentence 15.' );
		self::assertSame( array( 1, 2, 3 ), array_keys( $this->points() ) );
		$html = $this->card();
		self::assertMatchesRegularExpression( '/<button type="submit" class="ab-btn" disabled>Save this state</', $html, 'Closed.' );
		self::assertStringContainsString( 'All 3 restore points are used. Remove one with ✕ to save a new one.', self::text( $html ) );
		self::assertStringContainsString( 'saved by you', self::text( $html ) );
	}

	public function testWhileAnotherConnectionHoldsThePointLockNothingIsSetAndNoToolRuns(): void {
		$this->staging();
		$this->db->busy = true;
		self::assertSame( 'rp_busy', $this->save(), 'Sentence 55.' );
		self::assertSame( array(), $this->points() );
		$_GET['ab_notice'] = 'rp_busy';
		ob_start();
		( new ReflectionMethod( AB_MCP_Admin::class, 'notice' ) )->invoke( new AB_MCP_Admin() );
		self::assertStringContainsString( 'That did not work: something else is running on this copy right now. Nothing was changed. Wait a minute, then try again.', (string) ob_get_clean() );

		$answer = $this->tool();
		self::assertInstanceOf( WP_Error::class, $answer );
		self::assertSame( 'ab_mcp_restore_busy', $answer->get_error_code() );
		self::assertSame( 'Nothing was changed: another change is running on this staging copy right now, for example going back to a restore point. Wait a minute, then call this tool again.', $answer->get_error_message(), 'Sentence 37.' );
		self::assertSame( 0, $this->runs, 'Nothing ran.' );
	}

	public function testEachPointSaysHowLongItStaysAndAfterItsDaysItIsGone(): void {
		$this->staging();
		$this->card();
		$point = $this->points()[1];
		self::assertSame( $point['time'] + 7 * DAY_IN_SECONDS, $point['expires'] );
		self::assertStringContainsString( '7 days left', self::text( $this->card() ) );

		$state = $this->db->state();
		$state['points'][0]['time']    = time() - 7 * DAY_IN_SECONDS + 60;
		$state['points'][0]['expires'] = time() + 60;
		$this->db->row                 = serialize( $state );
		$this->fresh();
		self::assertStringContainsString( 'expires today', self::text( $this->card() ) );

		$state['points'][0]['expires'] = time() - 1;
		$this->db->row                 = serialize( $state );
		$this->fresh();
		$text = self::text( $this->card() );
		self::assertSame( array(), $this->points(), 'Gone after its days.' );
		self::assertStringContainsString( '0 of 3 used.', $text );
		self::assertStringContainsString( '1 restore point expired after 7 days.', $text, 'Line 16.' );
		self::assertSame( '2', get_option( AB_MCP_Restore_Points::MARK ), 'Its marks and images are to be removed.' );
		self::assertTrue( $this->db->state()['clean'] );
		self::assertSame( 'rp_saved', $this->save(), 'A new point by hand.' );
		self::assertStringNotContainsString( 'expired', self::text( $this->card() ), 'It closes the note.' );
	}

	public function testRemovingWithoutTheFieldOfTheQuestionChangesNothingWithItOnlyThatPointFalls(): void {
		$this->staging();
		$this->card();
		self::assertSame( 'rp_saved', $this->save() );
		self::assertSame( 'ask:1', $this->remove( 1, false ), 'Without the field: the page asks.' );
		self::assertSame( array( 1, 2 ), array_keys( $this->points() ), 'Nothing changed.' );

		$_GET['ab_rp_remove'] = '1';
		$html                 = $this->card();
		$text                 = self::text( $html );
		self::assertStringContainsString( 'Remove this restore point?', $text );
		self::assertMatchesRegularExpression( '/You can then no longer go back to .+\. The copy itself stays as it is\./', $text );
		self::assertSame( 1, substr_count( $html, '<div class="ab-rp__ask" id="ab-rp-ask-remove-1">' ), 'The question about that point shows.' );
		self::assertSame( 0, preg_match( '/<div class="ab-rp__ask" id="ab-rp-ask-(?!remove-1")[^"]+">/', $html ), 'Every other question waits hidden for a click (T7).' );
		self::assertStringContainsString( 'Yes, remove', $text );
		self::assertStringContainsString( 'Cancel', $text );
		unset( $_GET['ab_rp_remove'] );

		self::assertSame( 'rp_stale', $this->click( 'handle_restore_point_remove', array( '_wpnonce' => 'nonce-ab_mcp_restore_point_remove_2', 'point' => '1', 'confirm' => '1' ) ), 'A nonce of another point: sentence 40.' );
		self::assertSame( array( 1, 2 ), array_keys( $this->points() ) );
		self::assertSame( 'rp_removed', $this->remove( 1, true ), 'Sentence 31.' );
		self::assertSame( array( 2 ), array_keys( $this->points() ), 'Only that point fell.' );
		self::assertSame( '1', get_option( AB_MCP_Restore_Points::MARK ) );
		self::assertTrue( $this->db->state()['clean'], 'Its marks go with the clean-up.' );
		self::assertSame( 'rp_stale', $this->remove( 1, true ), 'Gone already.' );
		self::assertSame( 'rp_saved', $this->save(), 'The numbers are never used twice.' );
		self::assertSame( array( 2, 3 ), array_keys( $this->points() ) );
	}

	public function testOnlyAPostWithItsNonceAndWithoutATokenChangesAnything(): void {
		$this->staging();
		$_SERVER['REQUEST_METHOD'] = 'GET';
		try {
			( new AB_MCP_Admin() )->handle_restore_point_save();
			self::fail( 'A GET went through.' );
		} catch ( AbTestExit $exit ) {
			self::assertSame( 'die', $exit->kind );
			self::assertSame( 405, $GLOBALS['ab_test_die_args']['response'] );
		}
		self::assertSame( 'rp_stale', $this->click( 'handle_restore_point_save', array( '_wpnonce' => 'nonce-ab_mcp_staging' ) ), 'Another nonce.' );
		self::hash( str_repeat( 'a', 64 ) );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array( '_wpnonce' => 'nonce-ab_mcp_restore_point_save' );
		try {
			( new AB_MCP_Admin() )->handle_restore_point_save();
		} catch ( AbTestExit $exit ) {
			self::assertStringContainsString( 'ab_notice=rp_stale', $exit->detail, 'With a token: nothing.' );
		}
		self::assertSame( array(), $this->points() );
	}

	/* ------------------------------------------------ R3: Naht 1 */

	public function testWithoutFiltersThreeForSevenDaysWithThemTenUntilRemoved(): void {
		self::assertSame( 3, AB_MCP_Restore_Points::max_points() );
		self::assertSame( 7, AB_MCP_Restore_Points::days() );
		$this->staging();
		add_filter( 'ab_mcp_restore_points_max', static fn() => 10 );
		add_filter( 'ab_mcp_restore_point_days', static fn() => 0 );
		$this->card();
		for ( $i = 2; $i <= 10; $i++ ) {
			self::assertSame( 'rp_saved', $this->save() );
		}
		self::assertSame( 'rp_full', $this->save() );
		self::assertCount( 10, $this->points() );
		foreach ( $this->points() as $point ) {
			self::assertSame( 0, $point['expires'], 'No end.' );
		}
		self::assertSame( 10, substr_count( self::text( $this->card() ), 'kept until you remove it' ), 'Sentence 7.' );

		$this->pro( false );
		$html = $this->card();
		self::assertCount( 10, $this->points(), 'Without the filters the points stay.' );
		self::assertSame( 10, substr_count( self::text( $html ), '7 days left' ), 'Each with an end from now on.' );
		self::assertStringContainsString( ' disabled>Save this state', $html, 'Only «Save this state» is closed.' );
		self::assertSame( 'rp_full', $this->save() );
		self::assertSame( 'rp_removed', $this->remove( 4, true ), '✕ works.' );
	}

	/** B 1: with Pro a point of the free edition stays until a person removes it, and that is stored. */
	public function testWhereProComesAPointOfTheFreeEditionLosesItsEnd(): void {
		$this->staging();
		$this->card();
		self::assertGreaterThan( time(), $this->points()[1]['expires'] );
		$this->pro( true );
		$text = self::text( $this->card() );
		self::assertStringContainsString( 'kept until you remove it', $text );
		self::assertStringNotContainsString( 'days left', $text );
		self::assertSame( array( 0 => 1 ), $this->ends(), 'Stored too.' );
		$this->later( 30 * DAY_IN_SECONDS );
		$this->card();
		self::assertCount( 1, $this->points(), 'It stays.' );
	}

	/** B 2 and B 4: where Pro ends, all ten stay 7 days from then on, whatever their age; then they fall. */
	public function testWhereProEndsAllTenPointsStaySevenDaysFromThenOn(): void {
		$this->with_pro_points( 10 );
		$this->later( 60 * DAY_IN_SECONDS );
		$this->pro( false );
		$from = time();
		self::assertSame( 'rp_full', $this->save(), 'More than the free edition holds: no new one.' );
		self::assertCount( 10, $this->points() );
		foreach ( $this->points() as $point ) {
			self::assertGreaterThanOrEqual( $from + 7 * DAY_IN_SECONDS, $point['expires'], 'From the moment it is noticed, stored by the refused click too.' );
			self::assertLessThanOrEqual( time() + 7 * DAY_IN_SECONDS, $point['expires'] );
		}
		$html = $this->card();
		self::assertSame( 10, substr_count( self::text( $html ), '7 days left' ), 'Each row says it.' );
		self::assertSame( 10, substr_count( $html, 'value="ab_mcp_restore_point_back"' ), '«Back to» on each.' );

		$this->later( 6 * DAY_IN_SECONDS );
		self::assertSame( 10, substr_count( self::text( $this->card() ), 'expires tomorrow' ), 'After 6 days all ten stand.' );
		$this->later( DAY_IN_SECONDS );
		$text = self::text( $this->card() );
		self::assertSame( array(), $this->points(), 'After 7 days they fall.' );
		self::assertStringContainsString( '10 restore points expired after 7 days.', $text, 'Not «after 67 days».' );
	}

	/** B 3: where Pro comes back, the points lose their end again, also one that is over while they still stand. */
	public function testWhereProComesBackThePointsLoseTheirEndAgain(): void {
		$this->with_pro_points( 4 );
		foreach ( array( 3, 8 ) as $days ) {
			$this->pro( false );
			self::assertSame( 4, substr_count( self::text( $this->card() ), '7 days left' ) );
			$this->later( $days * DAY_IN_SECONDS );
			$this->pro( true );
			self::assertSame( 4, substr_count( self::text( $this->card() ), 'kept until you remove it' ), $days . ' days later.' );
			self::assertSame( array( 0 => 4 ), $this->ends(), 'None fell.' );
			self::assertNull( $this->db->state()['expired'] ?? null );
		}
	}

	/** B: where the changed ends cannot be stored, the click on a full copy says so and not «full»; the next one stores them. */
	public function testAClickOnAFullCopySaysWhereTheEndsCouldNotBeStored(): void {
		$this->with_pro_points( 10 );
		$this->pro( false );
		$this->card();
		$this->later( 6 * DAY_IN_SECONDS );
		$this->pro( true );
		$before               = $this->db->row;
		$this->db->unwritable = true;
		self::assertSame( 'rp_unread', $this->save() );
		self::assertSame( 'Something went wrong. Please reload and try again.', self::notice_of( 'rp_unread' ) );
		self::assertSame( $before, $this->db->row );
		$this->db->unwritable = false;
		self::assertSame( 'rp_full', $this->save() );
		self::assertSame( array( 0 => 10 ), $this->ends(), 'Now stored: none has an end.' );
	}

	/** The note of a refused click stands in the address: opened again it shows only while the copy is full and does not go back. */
	public function testTheNoteOfARefusedClickShowsOnlyWhileTheCopyIsFull(): void {
		$all = 'All 3 restore points are used. Remove one with ✕ to save a new one.';
		$this->with_pro_points( 4 );
		$this->pro( false );
		$this->card();
		$going = array(
			'run'   => 'r1',
			'until' => time() + 120,
			'point' => 1,
			'time'  => $this->points()[1]['time'],
		);
		foreach ( array( 'Without Pro there is room for 3', $all ) as $say ) {
			self::assertStringContainsString( $say, self::notice_of( 'rp_full' ) );
			$this->store( array( 'going' => $going ) );
			self::assertSame( '', self::notice_of( 'rp_full' ), 'Not while the copy goes back: ✕ is closed.' );
			self::assertStringNotContainsString( $say, self::text( $this->card() ), 'Nor on the card.' );
			$this->store( array( 'going' => null ) );
			self::assertStringContainsString( $say, self::text( $this->card() ) );
			self::assertSame( 'rp_removed', $this->remove( count( $this->points() ), true ) );
		}
		self::assertCount( 2, $this->points() );
		self::assertSame( '', self::notice_of( 'rp_full' ), 'There is room again.' );
	}

	/** B 4 on the card: more points than hold without Pro. The card says how many stand and down to how many to remove; so does the refused click. */
	public function testWithMorePointsThanHoldWithoutProTheCardSaysDownToHowManyToRemove(): void {
		$say = 'Without Pro there is room for 3 restore points. To save a new one, remove restore points with ✕ until only 2 are left.';
		$all = 'All 3 restore points are used. Remove one with ✕ to save a new one.';
		$this->with_pro_points( 5 );
		$this->pro( false );
		$html = $this->card();
		$text = self::text( $html );
		self::assertStringContainsString( '5 restore points. Go back to a restore point to undo changes made on this copy since then.', $text );
		self::assertStringNotContainsString( 'of 3 used', $text );
		self::assertStringContainsString( $say, $text );
		self::assertStringNotContainsString( $all, $text );
		self::assertStringContainsString( ' disabled>Save this state', $html );
		self::assertSame( 'rp_full', $this->save(), 'No new one.' );
		self::assertSame( $say, self::notice_of( 'rp_full' ), 'The refused click says the same.' );

		$going = array(
			'run'   => 'r1',
			'until' => time() + 120,
			'point' => 1,
			'time'  => $this->points()[1]['time'],
		);
		$this->store( array( 'going' => $going ) );
		self::assertStringNotContainsString( 'Without Pro', self::text( $this->card() ), 'Not while the copy goes back: ✕ is closed.' );
		$this->store( array( 'going' => null ) );

		self::assertSame( 'rp_removed', $this->remove( 1, true ) );
		self::assertStringContainsString( $say, self::text( $this->card() ), 'Four stand.' );
		self::assertSame( 'rp_removed', $this->remove( 2, true ) );
		$text = self::text( $this->card() );
		self::assertStringContainsString( '3 of 3 used.', $text );
		self::assertStringContainsString( $all, $text );
		self::assertSame( 'rp_full', $this->save(), 'Three are still too many.' );
		self::assertSame( $all, self::notice_of( 'rp_full' ) );
		self::assertSame( 'rp_removed', $this->remove( 3, true ) );
		self::assertSame( 'rp_saved', $this->save(), 'With two left a new one goes.' );
		self::assertSame( array( 4, 5, 6 ), array_keys( $this->points() ) );
	}

	/** B 5: while the copy goes back, no end changes and no point falls; after it both happen. */
	public function testWhileGoingBackNoEndChangesAndNoPointFalls(): void {
		$this->with_pro_points( 2 );
		$points               = array_values( $this->points() );
		$points[0]['expires'] = time() - 1;
		$going                = array(
			'run'   => 'r1',
			'until' => time() + 120,
			'point' => 2,
			'time'  => $points[1]['time'],
		);
		$this->store( array( 'points' => $points, 'going' => $going ) );
		$before = $this->db->row;
		foreach ( array( false, true ) as $pro ) {
			$this->pro( $pro );
			$this->card();
			self::assertSame( 'rp_busy', $this->save() );
			self::assertInstanceOf( WP_Error::class, $this->tool() );
			self::assertSame( $before, $this->db->row, $pro ? 'With Pro.' : 'Without Pro.' );
		}
		$this->pro( false );
		$going['until'] = time() - 1;
		$this->store( array( 'going' => $going ) );
		self::assertStringContainsString( '7 days left', self::text( $this->card() ) );
		self::assertSame( array( 2 ), array_keys( $this->points() ), 'Its time over: the one falls, the other gets its end.' );
	}

	public function testAFilterThatIsNoWholeNumberFallsBack(): void {
		add_filter( 'ab_mcp_restore_points_max', static fn() => 'many' );
		add_filter( 'ab_mcp_restore_point_days', static fn() => -1 );
		self::assertSame( 3, AB_MCP_Restore_Points::max_points() );
		self::assertSame( 7, AB_MCP_Restore_Points::days() );
		unset( $GLOBALS['ab_test_filters']['ab_mcp_restore_points_max'] );
		unset( $GLOBALS['ab_test_filters']['ab_mcp_restore_point_days'] );
	}

	public function testSentence17OnlyWhereProIsOffered(): void {
		$this->staging();
		$line = 'Free keeps 3 restore points for 7 days each. Pro keeps 10, until you remove them.';
		self::assertStringContainsString( $line . ' Get Pro', self::text( $this->card() ) );
		foreach ( array( 'pro', 'agency', 'trial' ) as $edition ) {
			add_filter( 'ab_mcp_site_edition', static fn() => $edition );
			self::assertStringNotContainsString( $line, self::text( $this->card() ), $edition );
			unset( $GLOBALS['ab_test_filters']['ab_mcp_site_edition'] );
		}
	}

	/* ------------------------------------- PB3 and the other states */

	public static function states(): array {
		return array(
			'no tables'      => array( 'problems', array( 'table wp_ab_mcp_rp_marks missing' ), 'Technical detail: the database did not create the two tables of the restore points. The database user needs the right CREATE TABLE.' ),
			'MyISAM'         => array( 'engines', array( 'wp_posts' => 'InnoDB', 'wp_postmeta' => 'MyISAM' ), 'Technical detail: the database table wp_postmeta uses MyISAM. Restore points need InnoDB (ALTER TABLE wp_postmeta ENGINE=InnoDB).' ),
			'MySQL 5.7.4'    => array( 'version', '5.7.4-log', 'Technical detail: restore points need MySQL 5.7.5 or newer, or MariaDB 10.0.2 or newer.' ),
			'MariaDB 10.0.1' => array( 'version', '10.0.1-MariaDB', 'Technical detail: restore points need MySQL 5.7.5 or newer, or MariaDB 10.0.2 or newer.' ),
			'MariaDB 5.5'    => array( 'version', '5.5.5-5.5.68-MariaDB', 'Technical detail: restore points need MySQL 5.7.5 or newer, or MariaDB 10.0.2 or newer.' ),
			'unreadable'     => array( 'version', null, 'Technical detail: restore points need MySQL 5.7.5 or newer, or MariaDB 10.0.2 or newer.' ),
		);
	}

	#[DataProvider( 'states' )]
	public function testWhereSomethingIsMissingTheCardSaysItBeforeAnyClickAndNoPointIsSet( string $field, $value, string $sentence ): void {
		$this->db->$field = $value;
		$this->staging();
		$text = self::text( $this->card() );
		self::assertStringContainsString( 'Restore points do not work on this copy yet: its database lacks something they need. Once it is there, reload this page and try again.', $text, 'The line for the person.' );
		self::assertStringContainsString( $sentence, $text, 'The technical line.' );
		self::assertStringNotContainsString( 'Save this state', $text );
		self::assertSame( 'rp_unavailable', $this->save() );
		$this->tool();
		// Where the version cannot be read, the gate closes (n4 after the
		// confirmation by Codex).
		$closed = 'version' === $field && null === $value;
		self::assertSame( $closed ? 0 : 1, $this->runs, 'The tool runs.' );
		// Under the point lock, but on a server without two named locks
		// without it (B8 after Codex).
		self::assertSame( 'version' === $field ? 0 : 1, $closed ? $this->db->held : $this->seen['held'] );
		self::assertSame( array(), $this->points(), 'No point.' );
	}

	public function testTheServersThatHoldTwoNamedLocks(): void {
		foreach ( array( '5.7.5', '8.0.36', '5.7.44-log', '10.0.2-MariaDB', '11.4.2-MariaDB-ubu2404', '5.5.5-10.6.18-MariaDB' ) as $version ) {
			self::assertTrue( AB_MCP_Restore_Points::two_locks( $version ), $version );
		}
		foreach ( array( '5.5.62', '5.6.51', '5.7.4', '10.0.1-MariaDB', '5.5.68-MariaDB', '', 'unknown' ) as $version ) {
			self::assertFalse( AB_MCP_Restore_Points::two_locks( $version ), $version );
		}
	}

	/* ------------------------------------------ R5 on the card (H4, H3) */

	public function testWhenTheImagesComeToTheLimitTheCardSays35(): void {
		$this->staging();
		$this->card();
		$this->db->bytes = 92 * 1048576;
		self::assertStringNotContainsString( 'Full.', self::text( $this->card() ), 'Up to the limit less 8 MB: not full.' );
		$this->db->bytes = 92 * 1048576 + 1;
		$this->fresh();
		self::assertStringContainsString( 'The storage space for restore points is full. Your AI cannot change this copy until you remove a restore point.', self::text( $this->card() ), 'Sentence 35.' );
	}

	public function testAnIncompletePointSays46WithTheTimeOfTheChangeInsteadOfItsSmallLine(): void {
		$this->staging();
		$this->card();
		self::assertSame( 'rp_saved', $this->save() );
		self::assertSame( 'rp_saved', $this->save() );
		$state                             = $this->db->state();
		$noted                             = (int) $state['points'][0]['time'] + 600;
		$state['points'][0]['incomplete'] = $noted;
		$this->db->row                     = serialize( $state );
		$this->db->open                    = array( 2 );
		$this->fresh();
		$text = self::text( $this->card() );
		$at   = new ReflectionMethod( AB_MCP_Admin::class, 'check_datetime' );
		self::assertStringContainsString( 'incomplete: a change on ' . $at->invoke( null, $noted ) . ' was not recorded. You cannot go back to this point. Remove it with ✕.', $text, 'Sentence 46 with the time of the note.' );
		self::assertSame( 2, substr_count( $text, 'You cannot go back to this point' ), 'The point with an open mark says it too.' );
		self::assertSame( 1, substr_count( $text, 'saved by you' ), 'Only the complete point keeps its small line.' );
	}

	/* --------------------------------------- after Codex (S1-1, beh1) */

	public function testAFirstPointTheGateCannotSetLetsTheToolRunAndSaysSo(): void {
		$this->staging();
		$this->db->facts = null;
		$answer          = $this->tool();
		self::assertSame( 1, $this->runs, 'B5: the tool runs.' );
		self::assertIsArray( $answer );
		self::assertTrue( $answer['updated'] );
		self::assertSame( 'The change was made, but no restore point was saved before it on this staging copy. Tell the person. AlphaBridge → Staging on this copy shows what to do.', $answer['restore_point'] ?? null, 'B5: the answer to the AI says it.' );
		self::assertSame( array(), $this->points() );
		$card = self::text( $this->card() );
		self::assertStringContainsString( 'The first restore point of this copy could not be saved. Reload this page. If this message stays, reload it again later.', $card, 'B5: the card says it, with a way.' );
		self::assertStringContainsString( 'Technical detail: the first restore point could not be written to the database of this site.', $card, 'B5: and the technical line.' );
	}

	public function testAMarkThatCannotBeSetSetsNoPoint(): void {
		$this->staging();
		$refuse = static fn( $value, $old ) => $old;
		add_filter( 'pre_update_option_' . AB_MCP_Restore_Points::MARK, $refuse, 10, 2 );
		self::assertSame( 'rp_unread', $this->save(), 'A4: no success, the sentence with a way.' );
		self::assertSame( array(), $this->points(), 'A4: no point counts as set.' );
		self::assertSame( '', $this->db->state()['first'] ?? '', 'A4: nor as the first one.' );
		remove_filter( 'pre_update_option_' . AB_MCP_Restore_Points::MARK, $refuse, 10 );
		self::assertSame( 'rp_saved', $this->save() );
		self::assertSame( '1', get_option( AB_MCP_Restore_Points::MARK ) );
	}

	public function testReadErrorsCountAsIncomplete(): void {
		$this->staging();
		$this->card();
		$this->db->unread_once = 1;
		$this->fresh();
		AB_MCP_Restore_Points::before_change( 'post', 5 );
		self::assertGreaterThan( 0, (int) $this->points()[1]['incomplete'], 'B4: a change while the points cannot be read leaves them incomplete.' );

		$this->db->row  = serialize( array_merge( $this->db->state(), array( 'points' => array( array_merge( $this->db->state()['points'][0], array( 'incomplete' => 0 ) ) ) ) ) );
		$this->db->open = null;
		$this->fresh();
		self::assertStringContainsString( 'You cannot go back to this point', self::text( $this->card() ), 'B4: marks the card cannot read count as open.' );
	}

	public function testRoomThatCannotBeCountedClosesTheGate(): void {
		$this->staging();
		$this->card();
		$this->db->bytes = null;
		$answer          = $this->tool();
		self::assertInstanceOf( WP_Error::class, $answer );
		self::assertSame( 'ab_mcp_restore_unread', $answer->get_error_code() );
		self::assertSame( 'Nothing was changed: the restore points of this staging copy could not be checked just now. Wait a minute, then call this tool again.', $answer->get_error_message(), 'B6' );
		self::assertSame( 0, $this->runs, 'B6: nothing ran.' );
		self::assertSame( 0, $this->db->held, 'B6: the lock is free.' );
	}

	public function testThePointLockIsFreeAfterAnExceptionInTheGate(): void {
		$this->staging();
		$this->card();
		$throw = static function () {
			throw new \RuntimeException( 'a filter that throws' );
		};
		add_filter( 'ab_mcp_restore_points_bytes', $throw );
		try {
			AB_MCP_Restore_Points::gate( 'wp_update_post', $this->writer() );
			self::fail( 'The exception went on.' );
		} catch ( \RuntimeException $e ) {
			self::assertSame( 'a filter that throws', $e->getMessage() );
		} finally {
			remove_filter( 'ab_mcp_restore_points_bytes', $throw );
		}
		self::assertSame( 0, $this->db->held, 'B7: the point lock is given back.' );
	}

	public function testOnAServerWithoutTwoLocksTheGateTakesNoLock(): void {
		$this->staging();
		$this->db->version = '5.6.51';
		$this->tool();
		self::assertSame( 1, $this->runs, 'B8: the tool runs.' );
		self::assertSame( array(), $this->db->locks, 'B8: and the gate took no lock.' );
	}

	/* ------------------- after the confirmation by Codex (S1-1, n) */

	public function testARoleThatWasNotStoredEndsNoPoint(): void {
		$this->staging();
		$this->card();
		self::assertCount( 1, $this->points() );
		$refuse = static fn( $value, $old ) => $old;
		add_filter( 'pre_update_option_' . AB_MCP_Settings::OPT_OPTIONS, $refuse, 10, 2 );
		AB_MCP_Staging::save( AB_MCP_Staging::ROLE_PRODUCTION, '', null, 3, AB_MCP_Staging::SOURCE_FORM );
		remove_filter( 'pre_update_option_' . AB_MCP_Settings::OPT_OPTIONS, $refuse, 10 );
		$this->fresh();
		self::assertSame( AB_MCP_Staging::ROLE_STAGING, AB_MCP_Staging::record()['role']['value'], 'n2: the role stayed staging.' );
		self::assertCount( 1, $this->points(), 'n2: so the point lives.' );
		AB_MCP_Staging::save( AB_MCP_Staging::ROLE_PRODUCTION, '', null, 3, AB_MCP_Staging::SOURCE_FORM );
		$this->fresh();
		self::assertSame( array(), $this->points(), 'n2: stored, the role ends it.' );
	}

	public function testAMetaKeyThatNeedsNoImageReadsNoPoint(): void {
		$this->staging();
		$this->card();
		$this->db->unread_once = 1;
		$this->fresh();
		AB_MCP_Restore_Points::on_update_meta( 1, 5, '_edit_lock' );
		self::assertSame( 0, (int) $this->points()[1]['incomplete'], 'n3: the edit lock leaves the point complete.' );
		self::assertSame( 1, $this->db->unread_once, 'n3: the points were not even read.' );
	}

	public function testAVersionThatCannotBeReadClosesTheGate(): void {
		$this->staging();
		$this->db->version = null;
		$answer            = $this->tool();
		self::assertInstanceOf( WP_Error::class, $answer );
		self::assertSame( 'ab_mcp_restore_server_unread', $answer->get_error_code() );
		self::assertSame( 'Nothing was changed: the restore points of this staging copy could not be checked just now. Wait a minute, then call this tool again.', $answer->get_error_message(), 'n4' );
		self::assertSame( 0, $this->runs, 'n4: no tool runs without the point lock.' );
		self::assertSame( 0, $this->db->held, 'n4: and no lock is held.' );
	}

	/* -------------------------------------------------- T6: the build */

	/* ------------------------------------- Z3: «Back to» (S1-2, part 2b) */

	public function testGoingBackStartsOnlyFromAPostWithItsNonceByAPersonWithoutAToken(): void {
		$this->staging();
		$this->card();
		self::assertSame( 'rp_saved', $this->save() );
		$before          = $this->db->row;
		$this->db->locks = array();
		$_SERVER['REQUEST_METHOD'] = 'GET';
		try {
			( new AB_MCP_Admin() )->handle_restore_point_back();
			self::fail( 'A GET went through.' );
		} catch ( AbTestExit $exit ) {
			self::assertSame( 'die', $exit->kind );
			self::assertSame( 405, $GLOBALS['ab_test_die_args']['response'] );
		}
		self::assertSame( 'rp_stale', $this->back( 1, true, 'nonce-ab_mcp_restore_point_back_2' ), 'The nonce of another point: sentence 40.' );
		self::assertSame( 'rp_stale', $this->back( 1, true, 'nonce-ab_mcp_restore_point_remove_1' ), 'The nonce of ✕.' );
		self::hash( str_repeat( 'a', 64 ) );
		self::assertSame( 'rp_stale', $this->back( 1, true ), 'With a token: nothing.' );
		self::hash( '' );
		$GLOBALS['ab_test_can'] = static fn(): bool => false;
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array(
			'_wpnonce' => 'nonce-ab_mcp_restore_point_back_1',
			'point'    => '1',
			'confirm'  => '1',
		);
		try {
			( new AB_MCP_Admin() )->handle_restore_point_back();
			self::fail( 'Without manage_options it went through.' );
		} catch ( AbTestExit $exit ) {
			self::assertSame( 'die', $exit->kind, 'Without manage_options: nothing.' );
		}
		$GLOBALS['ab_test_can'] = static fn(): bool => true;
		self::assertSame( $before, $this->db->row, 'Nothing was written: no «going back».' );
		self::assertNotContains( 'take point', $this->db->locks, 'No point lock was taken.' );

		// No route, no tool, no hook starts it: the handler of the card is the one caller.
		$callers = array();
		$files   = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( dirname( __DIR__ ) . '/includes', \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $files as $file ) {
			if ( 'php' !== $file->getExtension() ) {
				continue;
			}
			$code = (string) file_get_contents( (string) $file );
			foreach ( array( '::back_to(', '::go_back(' ) as $call ) {
				if ( substr_count( $code, $call ) > 0 ) {
					$callers[ $call ][ basename( (string) $file ) ] = substr_count( $code, $call );
				}
			}
		}
		self::assertSame( array( 'class-admin.php' => 1 ), $callers['::back_to('] ?? array(), '«Back to» is started by the handler of the card only.' );
		self::assertSame( array( 'class-restore-points.php' ), array_keys( $callers['::go_back('] ?? array( 'class-restore-points.php' => 1 ) ), 'go_back() has no caller outside the restore points.' );
		$admin = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-admin.php' );
		self::assertMatchesRegularExpression( '/function handle_restore_point_back\(\) \{(?:(?!\n\t\}).)*AB_MCP_Restore_Points::back_to\(/s', $admin, 'In handle_restore_point_back().' );
	}

	public function testWithoutTheFieldOfTheQuestionNothingHappensAndThePageAsks(): void {
		$this->staging();
		$this->card();
		$before = $this->db->row;
		self::assertSame( 'back:1', $this->back( 1, false ), 'Without the field: the page asks.' );
		self::assertSame( $before, $this->db->row, 'Nothing was written.' );

		$_GET['ab_rp_back'] = '1';
		$html               = $this->card();
		unset( $_GET['ab_rp_back'] );
		self::assertSame( 1, substr_count( $html, '<div class="ab-rp__ask" id="ab-rp-ask-back-1">' ), 'The question shows, without JavaScript too.' );
		$text = self::text( $html );
		$when = ( new ReflectionMethod( AB_MCP_Admin::class, 'check_datetime' ) )->invoke( null, $this->points()[1]['time'] );
		foreach ( array(
			'Back to ' . $when,
			'Go back to ' . $when . '?',
			'Nothing was changed on the copy after ' . $when . '.',
			'Your live site is not touched.',
			'Pages and posts made since then go to the trash. New images stay in the media library, and deleted ones do not come back.',
			'Restore points saved later are removed. This cannot be undone.',
			'Image files, plugins, themes, users, comments, orders and the sales numbers of products. Settings and categories go back only where the AI changed them.',
			'Orders placed on the copy stay. If you cancel one of them later, its items go back into stock a second time.',
			'Some plugins write changes straight into the database. Those changes stay. If the same page, post or product was also changed in WordPress, it goes back completely. Pages and posts added straight into the database since then also go to the trash. You can restore them from there. If the trash is turned off on this copy, new pages and posts stay.',
			'Do not edit the copy until this is done.',
			'Yes, go back',
		) as $sentence ) {
			self::assertStringContainsString( $sentence, $text );
		}
		self::assertMatchesRegularExpression( '/<button type="submit" form="ab-rp-back-1" name="confirm" value="1" class="ab-btn">Yes, go back<\/button>/', $html, '«Yes, go back» sends the form of that point with the field.' );
		self::assertMatchesRegularExpression( '/<details class="ab-rp__more"><summary>What is not taken back<\/summary><p>Image files, plugins, [^<]+ If the trash is turned off on this copy, new pages and posts stay\.<\/p><\/details><p><strong>Do not edit the copy/', $html, '(a): 48 without «Not taken back:», 48c and 48b folded under «What is not taken back», 54 visible after it.' );
		self::assertStringNotContainsString( 'Not taken back:', $text, '48 has no lead-in.' );
		self::assertStringNotContainsString( 'because the trash is turned off on this copy', $text, 'A site with a trash: 23, not 23b.' );
		self::assertSame( 1, substr_count( $html, '<div class="ab-rp__ask" id="ab-rp-ask-back-1"><p><strong class="ab-rp__title" tabindex="-1">Go back to ' ), 'Codex B: the title of the question takes the focus (admin.js), not «Yes, go back».' );
	}

	public function testWithoutATrashTheQuestionSaysThatNewPagesAndPostsStay(): void {
		$this->staging();
		$this->card();
		$this->db->trash    = false;
		$_GET['ab_rp_back'] = '1';
		$html               = $this->card();
		unset( $_GET['ab_rp_back'] );
		$text = self::text( $html );
		self::assertStringContainsString( 'Your live site is not touched. Pages and posts made since then stay, because the trash is turned off on this copy. New images stay in the media library, and deleted ones do not come back.', $text, 'Codex A: 23b in place of 23, from the test «Back to» makes (has_trash()).' );
		self::assertStringNotContainsString( 'Pages and posts made since then go to the trash.', $text, 'Not 23.' );
		self::assertStringContainsString( 'If the trash is turned off on this copy, new pages and posts stay.', $text, 'The folded part keeps the general 48b.' );
		self::assertStringContainsString( 'Image files, plugins, themes, users, comments, orders and the sales numbers of products. Settings and categories go back only where the AI changed them.', $text, '48 folded as with a trash.' );
	}

	public function testAnIncompletePointGoesNowhereAndSays46(): void {
		$this->staging();
		$this->card();
		self::assertSame( 'rp_saved', $this->save() );
		$this->db->open = array( 2 );
		$this->fresh();
		self::assertSame( 0, substr_count( $this->card(), 'value="nonce-ab_mcp_restore_point_back_2"' ), 'No «Back to» on an incomplete point.' );
		$before = $this->db->row;
		self::assertSame( 'rp_said', $this->back( 2, true ) );
		self::assertStringContainsString( 'Going back did not work: a change on', self::notice_of( 'rp_said' ), 'Sentence 46.' );
		self::assertSame( $before, $this->db->row, 'Nothing was written.' );
		self::assertSame( 0, $this->db->held, 'The point lock is free again.' );
	}

	public function testWhereRestorePointsDoNotHoldItSays41(): void {
		AB_MCP_Staging::save( AB_MCP_Staging::ROLE_PRODUCTION, 'https://staging.example.com', null, 3, AB_MCP_Staging::SOURCE_FORM );
		$this->fresh();
		self::assertSame( 'rp_not_staging', $this->back( 1, true ), 'Sentence 41.' );
		self::assertSame( array(), $this->db->locks, 'No lock.' );
		self::assertSame( '', $this->db->row );
	}

	public function testWhileThePointLockIsHeldNothingHappensAndItSays55(): void {
		$this->staging();
		$this->card();
		$before         = $this->db->row;
		$this->db->busy = true;
		self::assertSame( 'rp_said', $this->back( 1, true ) );
		self::assertSame( 'That did not work: something else is running on this copy right now. Nothing was changed. Wait a minute, then try again.', self::notice_of( 'rp_said' ), 'Sentence 55.' );
		self::assertSame( '', self::notice_of( 'rp_said' ), 'Said once.' );
		self::assertSame( $before, $this->db->row, 'Nothing was written.' );
	}

	/* ------------------------- G 6: what the card says while and after */

	public function testWhileGoingBackTheCardSays33AndLocksItsButtonsAndTheAiWaits(): void {
		$this->staging();
		$this->card();
		self::assertSame( 'rp_saved', $this->save() );
		$time = $this->points()[1]['time'];
		$when = ( new ReflectionMethod( AB_MCP_Admin::class, 'check_datetime' ) )->invoke( null, $time );
		$this->store(
			array(
				'going' => array(
					'run'   => 'r1',
					'until' => time() + 120,
					'point' => 1,
					'time'  => $time,
				),
			)
		);
		$html = $this->card();
		self::assertStringContainsString( 'Going back to ' . $when . ' …', self::text( $html ), 'Sentence 33.' );
		self::assertSame( 0, preg_match( '/<button(?![^>]*disabled)[^>]*>/', $html ), 'Every button is locked: «Save this state», ✕ and «Back to».' );
		self::assertSame( 'rp_busy', $this->save(), 'A point is not saved meanwhile (sentence 55).' );
		self::assertSame( 'rp_stale', $this->remove( 2, true ), '✕ does nothing meanwhile.' );
		self::assertSame( 'rp_said', $this->back( 2, true ) );
		self::assertSame( 'That did not work: something else is running on this copy right now. Nothing was changed. Wait a minute, then try again.', self::notice_of( 'rp_said' ), 'Nor a second «Back to».' );
		$answer = $this->tool();
		self::assertInstanceOf( WP_Error::class, $answer );
		self::assertSame( 'Nothing was changed: another change is running on this staging copy right now, for example going back to a restore point. Wait a minute, then call this tool again.', $answer->get_error_message(), 'The AI waits: sentence 37.' );
		self::assertSame( 0, $this->runs );
		self::assertSame( 0, $this->db->held );
		self::assertSame( array( 1, 2 ), array_keys( $this->points() ) );

		// Its time over without a result: sentence 49, and the AI runs again.
		$this->store( array( 'going' => array( 'run' => 'r1', 'until' => time() - 1, 'point' => 1, 'time' => $time ) ) );
		self::assertStringContainsString( 'Going back did not work. Nothing was changed. Try again under AlphaBridge → Staging.', self::text( $this->card() ), 'Sentence 49.' );
		self::assertSame( array( 'updated' => true ), $this->tool() );
	}

	public function testAfterGoingBackTheCardSaysWhatWasPutBackFromTheStoredResult(): void {
		$this->staging();
		$this->card();
		$time   = $this->points()[1]['time'];
		$when   = ( new ReflectionMethod( AB_MCP_Admin::class, 'check_datetime' ) )->invoke( null, $time );
		$result = array(
			'run'     => 'r2',
			'point'   => 1,
			'time'    => $time,
			'user'    => 3,
			'at'      => time(),
			'written' => 4,
			'trash'   => 1,
			'kept'    => 0,
		);
		$this->store( array( 'result' => $result ) );
		self::assertStringContainsString( 'Done: the copy is back at ' . $when . '. Put back: 4. Moved to the trash: 1.', self::text( $this->card() ), 'Sentence 30.' );
		$result['kept'] = 3;
		$this->store( array( 'result' => $result ) );
		self::assertStringContainsString( 'Done: the copy is back at ' . $when . '. Put back: 4. Moved to the trash: 1. Stayed as they are: 3. These can be new or deleted images, new pages and posts if the trash is turned off, or pages and posts changed straight in the database.', self::text( $this->card() ), 'Sentence 32.' );
		self::assertSame( 'rp_saved', $this->save() );
		self::assertStringNotContainsString( 'Done: the copy is back at', self::text( $this->card() ), 'A point saved by hand closes the note.' );
	}

	public function testTheBuild(): void {
		self::assertContains( 'ab-restore-points', AB_MCP_Guidance::STAGING_ANCHORS );

		$admin = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-admin.php' );
		foreach ( array( 'ab_mcp_restore_point_save', 'ab_mcp_restore_point_remove', 'ab_mcp_restore_point_back' ) as $action ) {
			self::assertSame( 1, substr_count( $admin, "add_action( 'admin_post_" . $action . "'" ), $action . ': one handler.' );
		}
		// Its place (PB11): drawn once on «Staging», right before the card
		// «AlphaBridge Pro» (the whole page on a staging copy needs the
		// takeover's stand-ins; StagingPageTest draws it on the live site).
		$render = new ReflectionMethod( AB_MCP_Admin::class, 'render_staging' );
		$body   = implode( '', array_slice( (array) file( (string) $render->getFileName() ), $render->getStartLine() - 1, $render->getEndLine() - $render->getStartLine() + 1 ) );
		self::assertSame( 1, substr_count( $admin, '$this->restore_points_card_html()' ), 'Drawn in one place.' );
		self::assertMatchesRegularExpression( '/echo \$this->restore_points_card_html\(\);[^\n]*\n\s*echo \$this->share_card_html\(\);[^\n]*\n\s*echo \$this->pro_card_html\(\);/', $body, 'In render_staging(), with «Show the copy to someone» right before the card «AlphaBridge Pro».' );

		$this->staging();
		$html = $this->card();
		self::assertSame( 1, substr_count( $html, 'value="ab_mcp_restore_point_save"' ), 'One form «Save this state».' );
		self::assertSame( 1, substr_count( $html, 'value="nonce-ab_mcp_restore_point_save"' ), 'With its nonce.' );
		self::assertSame( 1, substr_count( $html, 'value="ab_mcp_restore_point_remove"' ), 'One ✕ for the one point.' );
		self::assertSame( 1, substr_count( $html, 'value="nonce-ab_mcp_restore_point_remove_1"' ), 'Its nonce is bound to it.' );
		self::assertSame( 1, substr_count( $html, 'value="ab_mcp_restore_point_back"' ), 'One «Back to» for the one point (S1-2).' );
		self::assertSame( 1, substr_count( $html, 'value="nonce-ab_mcp_restore_point_back_1"' ), 'Its nonce is bound to it.' );

		$uninstall = (string) file_get_contents( dirname( __DIR__ ) . '/uninstall.php' );
		foreach ( array( AB_MCP_Restore_Points::OPTION, AB_MCP_Restore_Points::MARK, AB_MCP_Restore_Points::OPTION_LOCK ) as $option ) {
			self::assertStringContainsString( "'" . $option . "'", $uninstall, $option );
		}
		self::assertStringContainsString( 'AB_MCP_Restore_Points::uninstall();', $uninstall, 'The version and the two tables.' );

		$GLOBALS['ab_test_multisite'] = true;
		$this->fresh();
		self::assertSame( '', $this->card(), 'On a network no card.' );
		self::assertSame( array( 'multisite' ), AB_MCP_Restore_Points::install(), 'And no tables.' );
		self::assertSame( 'network', AB_MCP_Restore_Points::applies() );
		$GLOBALS['ab_test_multisite'] = false;

		foreach ( glob( dirname( __DIR__ ) . '/includes/*.php' ) as $file ) {
			self::assertStringNotContainsString( 'Restore points need undo', (string) file_get_contents( $file ), 'Sentence 39 is gone: ' . basename( $file ) );
		}
	}
}
