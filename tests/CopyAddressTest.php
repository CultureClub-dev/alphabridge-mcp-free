<?php
/**
 * One website, its address stored with http:// or with https://: what
 * «Make a staging copy» takes for this site and what for another one
 * (AB_MCP_Sync_Copy::own() and every question whether this is the origin of
 * a preparation).
 *
 * What must hold: http:// against https:// of one address is one website,
 * and nothing else is; the live site stays the live site in a request that
 * does not come over https (cron, the command line); a copy reports over
 * https only. Between two WordPress sites with a database the same is shown
 * in tests/integration (SyncCopyTest).
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Preview_Protection as Preview;
use AB_MCP_Site_Mode as Mode;
use AB_MCP_Sync_Copy as Copy;
use AB_MCP_Sync_Start as Start;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/PreparedCopy.php';

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
final class CopyAddressTest extends TestCase {

	use PreparedCopy;

	protected function setUp(): void {
		self::live_site();
	}

	protected function tearDown(): void {
		self::gone();
	}

	/** The other site, whose answer proves nothing: the addresses asked. */
	private static function nobody(): object {
		return new class() {
			/** @var string[] */
			public array $asked = array();
			public function get( $url, $args = array() ) {
				unset( $args );
				$this->asked[] = (string) $url;
				return array( 'response' => array( 'code' => 200 ), 'body' => '' );
			}
		};
	}

	/** What is left of the preparation: the secret, the mark as stored. */
	private static function kept(): array {
		return array( array_key_exists( Copy::OPTION_SECRET, $GLOBALS['ab_test_options'] ), $GLOBALS['ab_test_options'][ Copy::OPTION_MARK ] ?? null );
	}

	/** The noting of the state of the live site, begun by a click over https and not whole yet. */
	private static function noting(): void {
		require_once __DIR__ . '/../includes/class-protected-store.php';
		require_once __DIR__ . '/../includes/sync/class-sync-start.php';
		self::assertIsArray( Mode::record_copy_consent( 3 ) );
		update_option(
			Start::OPTION_TAKING,
			array( 'gid' => 'g', 'user_id' => 3, 'origin' => bin2hex( self::$live ), 'at' => time(), 'objects' => 20, 'parts' => 1, 'base' => '', 'from' => 0, 'tries' => 1, 'code' => '' ),
			false
		);
	}

	/** The preparation past its end. */
	private static function past(): void {
		foreach ( array( Copy::OPTION_SECRET, Copy::OPTION_MARK ) as $name ) {
			$GLOBALS['ab_test_options'][ $name ]['until'] = time() - 1;
		}
	}

	/**
	 * Prüft: the live site prepared over https; a request of the same site
	 * without https (cron, the command line, the row home says http://) is
	 * the live site: it does not report, does not show the place of a copy
	 * and leaves its preparation, also past its end and where a role or pair
	 * is saved.
	 * Sonst: the live site takes itself for the copy, removes the
	 * preparation the copy needs, and calls itself an expired copy.
	 */
	public function testTheLiveSiteIsTheLiveSiteInARequestWithoutHttps(): void {
		self::click();
		$mark = self::kept()[1];
		self::at( 'http://www.example.test' );

		self::assertSame( 'none', Copy::claim( self::nobody() ) );
		self::assertSame( '', Copy::copy_line() );
		Copy::settled();
		self::assertSame( array( true, $mark ), self::kept(), 'The preparation stays as it was.' );

		self::past();
		$mark = self::kept()[1];
		self::assertSame( 'none', Copy::claim( self::nobody() ) );
		self::assertSame( array( true, $mark ), self::kept(), 'Past its end too: no word of a copy.' );
		self::assertSame( 'expired', Copy::state()['state'], 'The place of the live site.' );
		self::assertSame( array( false, null ), self::kept(), 'Its own rows are tidied as on every live site.' );
	}

	/**
	 * Prüft: a change of role or pair in such a request withdraws the
	 * preparation of this site.
	 * Sonst: a copy made before still connects over the decision.
	 */
	public function testADecisionInARequestWithoutHttpsWithdrawsThePreparation(): void {
		self::click();
		self::at( 'http://www.example.test' );
		self::assertTrue( Copy::withdraw() );
		self::assertSame( array( false, null ), self::kept() );
	}

	/**
	 * Addresses beside the live site https://www.example.test that are
	 * another website.
	 *
	 * @return array<string,array{0:string}>
	 */
	public static function others(): array {
		return array(
			'another host'             => array( 'https://copy.example.test' ),
			'a folder of the address'  => array( 'https://www.example.test/copy' ),
			'a port of its own'        => array( 'https://www.example.test:8443' ),
		);
	}

	/**
	 * Prüft: every other difference is another website: with the rows of the
	 * preparation it is the copy, and it reports.
	 * Sonst: a copy takes itself for the live site and never connects.
	 */
	#[DataProvider( 'others' )]
	public function testAnotherAddressIsTheCopy( string $address ): void {
		self::click();
		self::at( $address );
		$live = self::nobody();
		self::assertSame( 'unreached', Copy::claim( $live ) );
		self::assertSame( self::$live . '/?rest_route=/alphabridge/v1/staging-copy', $live->asked[0] ?? null );
	}

	/**
	 * What the row home says, what WordPress gives as the address of the
	 * request, and what this site is then: '' where that is unclear.
	 *
	 * @return array<string,array{0:string,1:string,2:string}>
	 */
	public static function addresses(): array {
		return array(
			'both the same'                        => array( 'https://www.example.test', 'https://www.example.test', 'https://www.example.test' ),
			'http stored, a request over https'    => array( 'http://www.example.test', 'https://www.example.test', 'https://www.example.test' ),
			'the same in a folder'                 => array( 'http://www.example.test/shop/', 'https://www.example.test/shop', 'https://www.example.test/shop' ),
			'http stored, a request without https' => array( 'http://www.example.test', 'http://www.example.test', 'http://www.example.test' ),
			'https stored, http outside'           => array( 'https://www.example.test', 'http://www.example.test', 'https://www.example.test' ),
			'another host'                         => array( 'http://www.example.test', 'https://copy.example.test', '' ),
			'another host, the scheme the same'    => array( 'https://www.example.test', 'https://copy.example.test', '' ),
			'with and without www'                 => array( 'http://www.example.test', 'https://example.test', '' ),
			'another folder'                       => array( 'http://www.example.test', 'https://www.example.test/copy', '' ),
			'another folder, the scheme the same'  => array( 'https://www.example.test', 'https://www.example.test/copy', '' ),
			'a port of its own'                    => array( 'http://www.example.test:8080', 'https://www.example.test:8080', '' ),
			'a port on one side'                   => array( 'http://www.example.test', 'https://www.example.test:8443', '' ),
			'no address stored'                    => array( '', 'https://www.example.test', '' ),
		);
	}

	/**
	 * Prüft: a site whose stored address differs from the one of the request
	 * only in http:// against https:// is this site, by its https address;
	 * every other difference stays unclear, as on a second website that
	 * works on the table of the live site.
	 * Sonst: «Make a staging copy» refuses a site that runs over https, or a
	 * second website writes into the table of the live site.
	 */
	#[DataProvider( 'addresses' )]
	public function testOnlyHttpAgainstHttpsIsTheSameWebsite( string $stored, string $request, string $own ): void {
		$GLOBALS['ab_test_options']['home'] = $stored;
		$GLOBALS['ab_test_home']            = $request;
		self::assertSame( $own, Copy::own() );
	}

	/**
	 * Prüft: a private copy whose stored address says http:// is hidden from
	 * search engines.
	 * Sonst: search engines list the copy beside the live site.
	 */
	public function testAPrivateCopyStoredWithHttpIsHiddenFromSearchEngines(): void {
		self::at( self::$copy );
		self::connected();
		$GLOBALS['ab_test_options']['home'] = 'http://copy.example.test';
		self::assertSame( '', Preview::make_private( 3, 'form' )['error'] );
		self::assertTrue( Preview::is_on() );
		self::assertSame( '0', (string) $GLOBALS['ab_test_options']['blog_public'] );
	}

	/**
	 * Prüft: a copy asks nobody in a request without https; the preparation
	 * stays for the next one over https.
	 * Sonst: the report goes out without https, or the copy never connects.
	 */
	public function testACopyReportsOverHttpsOnly(): void {
		self::click();
		self::at( 'http://copy.example.test' );
		$live = self::nobody();
		$kept = self::kept();
		self::assertSame( 'address', Copy::claim( $live ) );
		self::assertSame( array( array(), $kept ), array( $live->asked, self::kept() ) );
		self::assertSame( 'This copy cannot reach https://www.example.test by itself: it needs a public https address. Use Other ways to connect it with a key.', Copy::copy_line(), 'What is missing is missing here.' );
	}

	/**
	 * Prüft: «Make a staging copy» on a site that runs over http only: the
	 * click says so with the way, and nothing is prepared; «Go on» of a
	 * noting begun over https does the same, and the noting stays.
	 * Sonst: the person makes a copy that cannot connect by itself, and
	 * reads why only there.
	 */
	public function testWithoutAnHttpsAddressTheButtonSaysSoAndPreparesNothing(): void {
		$said = static function ( bool $anew ): string {
			$end = Copy::outcome( Copy::prepare( 3, $anew ) );
			return is_wp_error( $end ) ? $end->get_error_code() . ': ' . $end->get_error_message() : 'prepared: ' . $end;
		};
		$text = 'ab_mcp_sync_copy_https: This site has no https address, and a staging copy connects over https only. Switch on https first, then make the copy.';
		self::at( 'http://www.example.test' );
		$rows = $GLOBALS['ab_test_options'];
		self::assertSame( $text, $said( true ) );
		self::assertSame( $rows, $GLOBALS['ab_test_options'], 'Nothing is written.' );

		self::noting();
		$rows = $GLOBALS['ab_test_options'];
		self::assertSame( $text, $said( false ) );
		self::assertSame( $rows, $GLOBALS['ab_test_options'], 'The noting stays as it is.' );
	}

	/**
	 * Where a click over https://www.example.test began to note the state of
	 * the site, and the page is open at another address: is it the noting of
	 * this site?
	 *
	 * @return array<string,array{0:string,1:string}> The address, and the state of its place.
	 */
	public static function open_at(): array {
		return array(
			'the same address'          => array( 'https://www.example.test', 'taking' ),
			'the same without https'    => array( 'http://www.example.test', 'taking' ),
			'another host'              => array( 'https://copy.example.test', 'none' ),
			'a folder of the address'   => array( 'https://www.example.test/copy', 'none' ),
		);
	}

	/**
	 * Prüft: a noting begun over https goes on where the page is opened
	 * without https; at the address of a copy, which has the row too, it
	 * does not.
	 * Sonst: the page offers the button anew while the noting stands still,
	 * and «Go on» does nothing.
	 */
	#[DataProvider( 'open_at' )]
	public function testTheNotingGoesOnAtTheAddressItBeganAt( string $address, string $state ): void {
		self::noting();
		self::at( $address );
		self::assertSame( $state, Copy::state()['state'] );
	}

	/** @return array<string,array{0:string}> What the row home of a copy at https://copy.example.test says. */
	public static function rows(): array {
		return array(
			'https stored' => array( 'https://copy.example.test' ),
			'http stored'  => array( 'http://copy.example.test' ),
		);
	}

	/**
	 * Prüft: the live site runs over http only, its copy over https: the
	 * copy sends nothing, writes nothing, and its place says that the live
	 * site has no https address, with the way.
	 * Sonst: the report, and the proof that it is the copy, goes to the live
	 * site in clear text.
	 */
	#[DataProvider( 'rows' )]
	public function testACopyReportsToAnHttpsAddressOnly( string $stored ): void {
		self::$live = 'http://www.example.test';
		self::click();
		self::at( self::$copy );
		$GLOBALS['ab_test_options']['home'] = $stored;
		$live = self::nobody();
		$rows = $GLOBALS['ab_test_options'];
		self::assertSame( 'address', Copy::claim( $live ) );
		self::assertSame( array( array(), $rows ), array( $live->asked, $GLOBALS['ab_test_options'] ) );
		self::assertSame( 'The live site http://www.example.test has no https address, and the two sites connect over https only. Switch on https there, then use Other ways to connect this copy with a key.', Copy::copy_line() );
	}
}
