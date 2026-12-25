<?php
/**
 * A staging copy makes itself private once it is connected with its live
 * site (AB_MCP_Preview_Protection::arrive()).
 *
 * What must hold: visitors and search engines are out, with everything the
 * button «Make this copy private» brings; only a confirmed staging copy does
 * it, a live site never; what a person decided on the copy since it connected
 * stays (private, shared, open), what came along from the live site does not
 * count; what broke off is done again whole.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Preview_Protection as Preview;
use AB_MCP_Settings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/PreparedCopy.php';

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
final class CopyPrivateTest extends TestCase {

	use PreparedCopy;

	protected function setUp(): void {
		self::live_site();
	}

	protected function tearDown(): void {
		self::gone();
	}

	/** Closed for visitors and search engines, with no password, the loader in place. */
	private static function closed( string $what = '' ): void {
		$state = Preview::state();
		self::assertSame( array( true, false, Preview::LOCKED, '0', true ), array( $state['on'], $state['shared'], $state['hash'], (string) $GLOBALS['ab_test_options']['blog_public'], Preview::loader_current() ), $what );
	}

	/**
	 * Prüft: a connected copy is private, by itself, in the name of who made
	 * it, and opening it gives search engines the setting it came with.
	 * Sonst: strangers and search engines see an unfinished copy.
	 */
	public function testAConnectedCopyMakesItselfPrivate(): void {
		self::cloned();
		self::connected();
		self::assertTrue( Preview::arrive( 3 ) );
		self::closed();
		self::assertSame( array( 'user_id' => 3, 'user_login' => 'user3', 'source' => Preview::SOURCE_COPY ), Preview::summary()['set_by'] );
		self::assertSame( 0, Preview::state()['ended'], 'Never shared.' );
		self::assertTrue( Preview::disable( 3, Preview::SOURCE_FORM )['changed'] );
		self::assertSame( '1', $GLOBALS['ab_test_options']['blog_public'] );
	}

	/**
	 * Prüft: the live site, a copy that is not connected and the database of a
	 * copy on the live site are never closed.
	 * Sonst: visitors stand in front of a closed live site.
	 */
	public function testNoOtherSiteIsClosed(): void {
		$nothing = static function ( string $case ): void {
			$before = $GLOBALS['ab_test_options'];
			self::assertFalse( Preview::arrive( 3 ), $case );
			self::assertTrue( $before === $GLOBALS['ab_test_options'], $case . ': nothing written, search engines included.' );
			self::assertFalse( Preview::is_on(), $case );
		};
		$nothing( 'the live site' );
		self::cloned();
		$nothing( 'a copy that is not connected yet' );
		self::connected();
		self::at( self::$live );
		$nothing( 'the database of the copy on the live site' );
	}

	/** @return array<string,array{0:string}> */
	public static function broughtAlong(): array {
		return array(
			'opened there' => array( 'off' ),
			'on there'     => array( 'on' ),
			'shared there' => array( 'shared' ),
		);
	}

	/**
	 * Prüft: a decision that came along with the database is none for this
	 * copy: it is private all the same.
	 * Sonst: a copy stays open, or an old password opens it.
	 */
	#[DataProvider( 'broughtAlong' )]
	public function testWhatCameAlongFromTheLiveSiteIsNoDecisionForTheCopy( string $case ): void {
		$record = array( 'on' => 'off' !== $case, 'since' => time() - 7200, 'user_id' => 3, 'user_login' => 'user3', 'source' => 'form', 'turn' => 'aa' );
		if ( 'on' === $case ) {
			$record += array( 'hash' => Preview::LOCKED, 'blog_public' => '1', AB_MCP_Settings::MARK => AB_MCP_Settings::site_mark( self::$live ) );
		} elseif ( 'shared' === $case ) {
			$mark    = AB_MCP_Settings::site_mark( self::$copy );
			$record += array( 'hash' => Preview::hash_password( 'x' ), 'blog_public' => '1', 'until' => time() + DAY_IN_SECONDS, 'share_of' => $mark, AB_MCP_Settings::MARK => $mark );
		}
		AB_MCP_Settings::set( Preview::KEY, $record );
		$GLOBALS['ab_test_options']['blog_public'] = 'off' === $case ? '1' : '0';
		self::cloned();
		self::connected();
		self::assertTrue( Preview::arrive( 3 ) );
		self::closed( $case );
	}

	/** @return array<string,array{0:string}> */
	public static function decisions(): array {
		return array(
			'private' => array( 'private' ),
			'shared'  => array( 'shared' ),
			'open'    => array( 'open' ),
		);
	}

	/**
	 * Prüft: what a person decided on the connected copy stays.
	 * Sonst: the password a client has stops working, or a copy opened on
	 * purpose closes again.
	 */
	#[DataProvider( 'decisions' )]
	public function testADecisionOnTheCopyStays( string $what ): void {
		self::cloned();
		self::connected();
		self::assertTrue( Preview::make_private( 3, Preview::SOURCE_FORM )['changed'] );
		if ( 'shared' === $what ) {
			self::assertNotSame( '', Preview::share( 3, Preview::SOURCE_FORM )['password'] );
		} elseif ( 'open' === $what ) {
			self::assertTrue( Preview::disable( 3, Preview::SOURCE_FORM )['changed'] );
		}
		$before = $GLOBALS['ab_test_options'];
		self::assertTrue( Preview::arrive( 3 ), 'Nothing is left to do.' );
		self::assertTrue( $before === $GLOBALS['ab_test_options'], $what );
	}

	/**
	 * Prüft: where the request ended between the record and what follows it,
	 * the next call does the rest.
	 * Sonst: search engines may list a private copy, or the few requests
	 * WordPress serves without plugins stay open.
	 */
	public function testAClosingThatBrokeOffIsDoneAgain(): void {
		self::cloned();
		self::connected();
		$stop = true;
		add_filter(
			'pre_update_option_blog_public',
			static function ( $value ) use ( &$stop ) {
				if ( $stop ) {
					throw new \RuntimeException( 'The request ends here.' );
				}
				return $value;
			}
		);
		try {
			Preview::arrive( 3 );
			self::fail( 'It did not break off.' );
		} catch ( \RuntimeException $e ) {
			self::assertSame( array( true, '1', false ), array( Preview::is_on(), $GLOBALS['ab_test_options']['blog_public'], Preview::loader_current() ) );
		}
		$stop = false;
		self::assertTrue( Preview::arrive( 3 ) );
		self::closed();
		self::assertSame( '1', Preview::state()['blog_public'], 'And still remembers what it came with.' );
	}

	/**
	 * Prüft: where the database keeps the copy open, the call says so.
	 * Sonst: the copy counts as private and stays open.
	 */
	public function testAClosingThatIsNotStoredIsNoSuccess(): void {
		self::cloned();
		self::connected();
		add_filter( 'pre_update_option_' . AB_MCP_Settings::OPT_OPTIONS, static fn( $value, $old ) => isset( $value[ Preview::KEY ]['on'] ) ? $old : $value, 10, 2 );
		self::assertFalse( Preview::arrive( 3 ) );
		self::assertSame( array( false, '1' ), array( Preview::is_on(), $GLOBALS['ab_test_options']['blog_public'] ) );
	}
}
