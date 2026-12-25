<?php
/**
 * Write access of a staging copy goes on by itself, with the agreement the
 * person gave before the copy was made (AB_MCP_Site_Mode::arrive()).
 *
 * What must hold: only the agreement bound to this very copy switches it on;
 * the record holds the wording that stood beside the box on the live site,
 * with its hash, and keeps apart when it was agreed to and when it went on;
 * a copy that has write access keeps everything as it is, and so does one
 * where a person switched it off; what broke off is done again whole.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Audit_Log;
use AB_MCP_Settings;
use AB_MCP_Site_Mode as Mode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/PreparedCopy.php';

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
final class CopyWriteAccessTest extends TestCase {

	use PreparedCopy;

	protected function setUp(): void {
		self::live_site();
	}

	protected function tearDown(): void {
		self::gone();
	}

	/** The last entry of the log about write access. */
	private static function logged(): string {
		$log = array_values( array_filter( (array) get_option( AB_MCP_Audit_Log::OPTION, array() ), static fn( $entry ): bool => 'site_mode' === ( $entry['tool'] ?? '' ) ) );
		return array() === $log ? '' : (string) end( $log )['message'];
	}

	/**
	 * Prüft: a connected copy with the agreement of its own preparation has
	 * write access with every tool on; the record holds the wording shown on
	 * the live site and both times, and the card names who agreed.
	 * Sonst: the person has to switch it on again on the copy, or the record
	 * claims a text nobody saw.
	 */
	public function testTheAgreementBeforeTheCopySwitchesItsWriteAccessOn(): void {
		update_option( AB_MCP_Settings::OPT_TOOLSTATE, array( 'wp_create_post' => false ) );
		$prep    = self::click();
		$agreed  = Mode::copy_consent( $prep['until'], $prep['secret'] );
		$wording = array_intersect_key( $agreed, array_flip( array( 'user_id', 'user_login', 'notice_version', 'plugin_version', 'locale', 'edition', 'terms_agreed', 'terms_version', 'notice_hash', 'notice_text', 'checkbox_text', 'terms_text', 'terms_url' ) ) );
		self::cloned();
		self::connected();
		$before = time();
		self::assertTrue( Mode::arrive( $prep ) );

		self::assertTrue( Mode::is_full() );
		self::assertSame( array(), get_option( AB_MCP_Settings::OPT_TOOLSTATE ), 'As every switching on: every tool on.' );
		$record = Mode::confirmation();
		self::assertSame( $wording, array_intersect_key( $record, $wording ), 'The wording of the box on the live site, with its hash.' );
		self::assertSame( hash( 'sha256', $record['notice_text'] . "\n" . $record['checkbox_text'] . "\n" . $record['terms_text'] ), $record['notice_hash'] );
		self::assertNotSame( Mode::notice_hash(), $record['notice_hash'], 'Not the wording this copy would show now.' );
		self::assertSame( array( Mode::SOURCE_COPY, $prep['at'] ), array( $record['source'], $record['agreed'] ), 'When it was agreed to …' );
		self::assertGreaterThanOrEqual( $before, $record['time'], '… and when it went on.' );
		self::assertSame( array(), array_intersect_key( $record, array( 'until' => 1, 'preparation' => 1 ) ), 'Nothing of the preparation.' );
		self::assertTrue( Mode::terms_agreed() );
		self::assertSame( 'Write access on since ' . wp_date( 'Y-m-d H:i', $record['time'] ) . ' · agreed by user3 before the copy was made · every connection keeps its access level', Mode::full_since_text() );
		self::assertSame( array( array( 'mode' => 'full' ) + $record ), Mode::history() );
		self::assertStringContainsString( 'as agreed by user3 (user 3) before it was made', self::logged() );
		self::assertStringContainsString( 'wording sha256 ' . $record['notice_hash'], self::logged() );
		self::assertStringEndsWith( 'every switch on.', self::logged(), 'Not cut.' );
		self::assertSame( array( 'ab_mcp_reset_switches', array( 3, Mode::SOURCE_COPY ) ), array_values( array_filter( $GLOBALS['ab_test_actions'], static fn( array $call ): bool => 'ab_mcp_reset_switches' === $call[0] ) )[0], 'Add-ons switch their items on.' );
	}

	/** @return array<string,array{0:string}> */
	public static function noAgreement(): array {
		return array(
			'nobody ticked the box'       => array( 'none' ),
			'bound to no copy'            => array( 'unbound' ),
			'bound to another preparation' => array( 'other' ),
		);
	}

	/**
	 * Prüft: without the agreement of this very copy write access stays off,
	 * and that is no failure.
	 * Sonst: an assistant changes a copy nobody agreed to.
	 */
	#[DataProvider( 'noAgreement' )]
	public function testWithoutTheAgreementOfThisCopyItStaysOff( string $agreed ): void {
		$prep = self::click( $agreed );
		self::cloned();
		self::connected();
		$before = $GLOBALS['ab_test_options'];
		self::assertTrue( Mode::arrive( $prep ) );
		self::assertFalse( Mode::is_full() );
		self::assertTrue( $before === $GLOBALS['ab_test_options'], 'Nothing written.' );
	}

	/**
	 * Prüft: an agreement that does not read now is not taken for none: the
	 * call says that something is left to do, and the next one does it.
	 * Sonst: one refused read, and the copy stays without the write access
	 * agreed to for good.
	 */
	public function testAnAgreementThatDoesNotReadIsReadAgain(): void {
		$prep = self::click();
		self::cloned();
		self::connected();
		self::read_from_a_database( static fn( string $name, int $nth ): bool => Mode::OPT_COPY_CONSENT === $name && 1 === $nth );
		$before = $GLOBALS['ab_test_options'];
		self::assertFalse( Mode::arrive( $prep ) );
		self::assertTrue( $before === $GLOBALS['ab_test_options'], 'Nothing written.' );
		self::assertTrue( Mode::arrive( $prep ) );
		self::assertTrue( Mode::is_full() );
	}

	/**
	 * Prüft: only a site confirmed as a staging copy at its own address
	 * switches write access on.
	 * Sonst: a live site gets it without anybody's click there.
	 */
	public function testALiveSiteNeverSwitchesItOnByItself(): void {
		$prep   = self::click();
		$before = $GLOBALS['ab_test_options'];
		self::assertFalse( Mode::arrive( $prep ), 'The live site.' );
		self::assertTrue( $before === $GLOBALS['ab_test_options'] );
		self::cloned();
		self::assertFalse( Mode::arrive( $prep ), 'A copy that is not connected yet.' );
		self::connected();
		self::at( self::$live );
		self::assertFalse( Mode::arrive( $prep ), 'The database of the copy on the live site.' );
		self::assertFalse( Mode::is_full() );
	}

	/**
	 * Prüft: a copy whose live site has write access on keeps it as it is, the
	 * choice of single tools included.
	 * Sonst: tools the owner switched off are on again on the copy.
	 */
	public function testWriteAccessThatIsOnStaysWithTheChoiceOfTools(): void {
		Mode::switch_to_full( 3, Mode::SOURCE_FORM, true );
		update_option( AB_MCP_Settings::OPT_TOOLSTATE, array( 'wp_create_post' => false ) );
		$prep = self::click();
		self::cloned();
		self::connected();
		self::assertTrue( Mode::is_full() );
		$before = $GLOBALS['ab_test_options'];
		self::assertTrue( Mode::arrive( $prep ) );
		self::assertTrue( $before === $GLOBALS['ab_test_options'], 'Nothing written.' );
	}

	/**
	 * Prüft: write access a person switched off on the copy stays off; one
	 * switched off on the live site, before or after the click, goes on here.
	 * Sonst: the copy overrides its own person, or comes without the write
	 * access they agreed to.
	 */
	public function testOnlyADecisionOnTheCopyItselfKeepsItOff(): void {
		Mode::switch_to_full( 3, Mode::SOURCE_FORM, true );
		$prep = self::click();
		Mode::switch_to_read( 3, Mode::SOURCE_FORM );
		self::cloned();
		self::connected();
		self::assertTrue( Mode::arrive( $prep ) );
		self::assertTrue( Mode::is_full(), 'Switched off on the live site after the click: agreed for the copy.' );
		AB_MCP_Settings::set( Mode::KEY, Mode::READ );
		self::assertTrue( Mode::arrive( $prep ) );
		self::assertTrue( Mode::is_full(), 'An entry that it was switched on here keeps nothing off.' );
		Mode::switch_to_read( 3, Mode::SOURCE_FORM );
		self::assertTrue( Mode::arrive( $prep ) );
		self::assertFalse( Mode::is_full(), 'Switched off here.' );
	}

	/** @return array<string,array{0:string}> */
	public static function breaks(): array {
		return array(
			'before the tools are on'    => array( AB_MCP_Settings::OPT_TOOLSTATE ),
			'as an add-on switches on'   => array( 'ab_mcp_reset_switches' ),
			'before the history'         => array( Mode::OPT_HISTORY ),
		);
	}

	/**
	 * Prüft: a switching on that broke off anywhere is whole after the next
	 * call: on, with every tool on.
	 * Sonst: write access reads as on while tools stay off, and nothing says why.
	 */
	#[DataProvider( 'breaks' )]
	public function testASwitchingOnThatBrokeOffIsDoneAgain( string $at ): void {
		update_option( AB_MCP_Settings::OPT_TOOLSTATE, array( 'wp_create_post' => false ) );
		$prep = self::click();
		self::cloned();
		self::connected();
		$stop = true;
		$hook = 0 === strpos( $at, 'ab_mcp_reset' ) ? $at : 'pre_update_option_' . $at;
		add_filter(
			$hook,
			static function ( $value ) use ( &$stop ) {
				if ( $stop ) {
					throw new \RuntimeException( 'The request ends here.' );
				}
				return $value;
			}
		);
		try {
			Mode::arrive( $prep );
			self::fail( 'It did not break off.' );
		} catch ( \RuntimeException $e ) {
			self::assertSame( 'The request ends here.', $e->getMessage() );
		}
		$stop = false;
		self::assertTrue( Mode::arrive( $prep ) );
		self::assertSame( array( true, array() ), array( Mode::is_full(), get_option( AB_MCP_Settings::OPT_TOOLSTATE ) ) );
	}

	/**
	 * Prüft: where the database keeps write access off, the call says so and
	 * neither history, log nor add-ons hear of a switching on; the next call
	 * switches it on, and then they do, once.
	 * Sonst: the copy counts as ready, or the next try takes the entry for a
	 * decision made here, and write access stays off for good.
	 */
	public function testAWriteThatIsNotStoredIsNoSuccessAndIsTriedAgain(): void {
		$prep = self::click();
		self::cloned();
		self::connected();
		$refused = true;
		add_filter(
			'pre_update_option_' . AB_MCP_Settings::OPT_OPTIONS,
			static function ( $value, $old ) use ( &$refused ) {
				return $refused && Mode::FULL === ( $value[ Mode::KEY ] ?? '' ) ? $old : $value;
			},
			10,
			2
		);
		$told = static fn(): int => count( array_filter( $GLOBALS['ab_test_actions'], static fn( array $call ): bool => 'ab_mcp_site_mode_changed' === $call[0] ) );
		self::assertFalse( Mode::arrive( $prep ) );
		self::assertSame( array( false, array(), '', 0 ), array( Mode::is_full(), Mode::history(), self::logged(), $told() ) );
		$refused = false;
		self::assertTrue( Mode::arrive( $prep ) );
		self::assertSame( array( true, 1, 1 ), array( Mode::is_full(), count( Mode::history() ), $told() ) );
		self::assertStringContainsString( 'as agreed by user3', self::logged() );
	}

	/**
	 * Prüft: write access of a copy goes on only with every tool on, as the
	 * rows read back; where the database refused one of them, or its read,
	 * the next call does it.
	 * Sonst: write access reads as on while tools stay off, and nothing
	 * tries again.
	 */
	#[DataProvider( 'toolsThatStayOff' )]
	public function testItNeverGoesOnWhileToolsAreOff( string $case ): void {
		update_option( AB_MCP_Settings::OPT_TOOLSTATE, array( 'wp_create_post' => false ) );
		if ( 'the rule of old switches' === $case ) {
			AB_MCP_Settings::set( AB_MCP_Settings::KEY_LEGACY_SWITCHES, true );
		}
		$prep = self::click();
		self::cloned();
		self::connected();
		$refused = true;
		if ( 'the read' === $case ) {
			self::read_from_a_database( static fn( string $name, int $nth ): bool => AB_MCP_Settings::OPT_TOOLSTATE === $name && 1 === $nth );
		} elseif ( 'the switches' === $case ) {
			add_filter(
				'pre_update_option_' . AB_MCP_Settings::OPT_TOOLSTATE,
				static function ( $value, $old ) use ( &$refused ) {
					return $refused ? $old : $value;
				},
				10,
				2
			);
		} else {
			add_filter(
				'pre_update_option_' . AB_MCP_Settings::OPT_OPTIONS,
				static function ( $value, $old ) use ( &$refused ) {
					return $refused && empty( $value[ AB_MCP_Settings::KEY_LEGACY_SWITCHES ] ) ? $old : $value;
				},
				10,
				2
			);
		}
		self::assertFalse( Mode::arrive( $prep ) );
		self::assertSame( array( false, array(), '' ), array( Mode::is_full(), Mode::history(), self::logged() ) );
		$refused = false;
		self::assertTrue( Mode::arrive( $prep ) );
		self::assertSame( array( true, array(), false ), array( Mode::is_full(), get_option( AB_MCP_Settings::OPT_TOOLSTATE ), AB_MCP_Settings::get( AB_MCP_Settings::KEY_LEGACY_SWITCHES, false ) ) );
	}

	/** @return array<string,array{0:string}> */
	public static function toolsThatStayOff(): array {
		return array(
			'the switches'             => array( 'the switches' ),
			'the rule of old switches' => array( 'the rule of old switches' ),
			'the read'                 => array( 'the read' ),
		);
	}

	/** @return array<string,array{0:bool}> */
	public static function earlierRecords(): array {
		return array(
			'none before'                     => array( false ),
			'one of the live site from before' => array( true ),
		);
	}

	/**
	 * Prüft: write access goes on only beside the stored record of what was
	 * agreed to for this copy; where the database refuses that record, the
	 * next call tries again.
	 * Sonst: write access is on and nothing, or a text of another day, says
	 * who agreed to what.
	 */
	#[DataProvider( 'earlierRecords' )]
	public function testItNeverGoesOnWithoutTheRecordOfTheAgreement( bool $earlier ): void {
		if ( $earlier ) {
			Mode::switch_to_full( 3, Mode::SOURCE_FORM, true );
			Mode::switch_to_read( 3, Mode::SOURCE_FORM );
		}
		$prep = self::click();
		self::cloned();
		self::connected();
		$refused = true;
		$before  = array( Mode::confirmation(), Mode::history(), self::logged() );
		add_filter(
			'pre_update_option_' . AB_MCP_Settings::OPT_OPTIONS,
			static function ( $value, $old ) use ( &$refused ) {
				return $refused && Mode::SOURCE_COPY === ( $value[ Mode::KEY_CONFIRMATION ]['source'] ?? '' ) ? $old : $value;
			},
			10,
			2
		);
		self::assertFalse( Mode::arrive( $prep ) );
		self::assertFalse( Mode::is_full() );
		self::assertSame( $before, array( Mode::confirmation(), Mode::history(), self::logged() ) );
		$refused = false;
		self::assertTrue( Mode::arrive( $prep ) );
		self::assertSame( array( true, Mode::SOURCE_COPY, $prep['at'] ), array( Mode::is_full(), Mode::confirmation()['source'], Mode::confirmation()['agreed'] ) );
	}
}
