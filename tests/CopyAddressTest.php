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

use AB_MCP_Sync_Copy as Copy;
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
	}
}
