<?php
/**
 * A staging copy arrives: once its report is taken it is connected, private
 * and may be changed by the assistant, with nothing left to set
 * (AB_MCP_Sync_Copy::claim()).
 *
 * What must hold: key and role first, then private, then write access, then
 * the preparation goes; where the request ends in between, a later one does
 * the rest, a minute after the last try at the earliest and until the end of
 * the preparation; at no moment write access without the role staging; what
 * a person connected by hand, and every site the live site did not confirm
 * as its copy, stays as it is.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Admin;
use AB_MCP_Preview_Protection as Preview;
use AB_MCP_Settings;
use AB_MCP_Site_Mode as Mode;
use AB_MCP_Staging;
use AB_MCP_Sync_Copy as Copy;
use AB_MCP_Sync_Key;
use AB_MCP_Tool_Registry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;

require_once __DIR__ . '/PreparedCopy.php';

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
final class CopyArrivesTest extends TestCase {

	use PreparedCopy;

	/** @var bool[] Write access and the role staging at every write of an option: never the first without the second. */
	private array $seen = array();

	protected function setUp(): void {
		self::live_site();
	}

	protected function tearDown(): void {
		self::gone();
	}

	/** The copy reports to its live site, which confirms it; the word. */
	private function report( array $prep, ?object $answers = null ): string {
		return Copy::claim( $answers ?? self::live_answers( $prep ) );
	}

	/** The live site as the copy meets it: it confirms each report with the secret both have. */
	private static function live_answers( array $prep, string $mac = '' ): object {
		return new class( (string) hex2bin( $prep['secret'] ), $mac ) {
			public int $asked = 0;
			public function __construct( private string $key, private string $mac ) {}
			public function get( $url, $args = array() ) {
				unset( $url );
				++$this->asked;
				$sum = hash( 'sha256', $args['headers'][ Copy::HEADER ] );
				return array(
					'response' => array( 'code' => 200 ),
					'body'     => (string) json_encode( array( 'result' => 'ok', 'claim' => $sum, 'mac' => '' !== $this->mac ? $this->mac : hash_hmac( 'sha256', 'ab-copy/1|answer|ok|' . $sum, $this->key ) ) ),
				);
			}
		};
	}

	/** After every write of an option: is write access on, and does this site count as a staging copy? */
	private function watch(): void {
		add_filter(
			'pre_update_option',
			function ( $value ) {
				$this->look();
				return $value;
			}
		);
	}

	private function look(): void {
		$this->seen[] = ! Mode::is_full() || AB_MCP_Staging::ROLE_STAGING === AB_MCP_Staging::role();
	}

	/**
	 * A page cache, and each time it is emptied: was the lock still held?
	 *
	 * @param array         $locked Filled with the answers.
	 * @param callable|null $purge  What happens as it is emptied.
	 */
	private static function watch_the_page_cache( array &$locked, ?callable $purge = null ): void {
		add_filter(
			'ab_mcp_pro_page_cache_purgers',
			static function ( $purgers ) use ( &$locked, $purge ) {
				$purgers['a-cache'] = static function () use ( &$locked, $purge ): void {
					$locked[] = array_key_exists( Copy::OPTION_LOCK, $GLOBALS['ab_test_options'] );
					if ( null !== $purge ) {
						$purge();
					}
				};
				return $purgers;
			}
		);
	}

	/** The preparation is past its end. */
	private static function past_the_end(): void {
		$GLOBALS['ab_test_options'][ Copy::OPTION_SECRET ]['until'] = time() - 1;
		$GLOBALS['ab_test_options'][ Copy::OPTION_MARK ]['until']   = time() - 1;
	}

	/** What a person finds on the copy: role, private, write access, and what is left of the preparation. */
	private static function finds(): array {
		$state = Preview::state();
		return array(
			AB_MCP_Staging::role(),
			$state['on'] && ! $state['shared'],
			Mode::is_full(),
			array_values( array_filter( array( Copy::OPTION_SECRET, Copy::OPTION_MARK, Copy::OPTION_TRY, Copy::OPTION_LOCK ), static fn( string $name ): bool => array_key_exists( $name, $GLOBALS['ab_test_options'] ) ) ),
		);
	}

	/** The next request of the copy, long enough after the last try. */
	private static function later(): void {
		if ( isset( $GLOBALS['ab_test_options'][ Copy::OPTION_TRY ] ) ) {
			$GLOBALS['ab_test_options'][ Copy::OPTION_TRY ] = (string) ( time() - Copy::TRY_GAP );
		}
	}

	/**
	 * Prüft: after its one report the copy is connected, private and may be
	 * changed; nothing of the preparation is left, and the page cache is
	 * emptied once the lock is free.
	 * Sonst: the person has to set up the copy by hand.
	 */
	public function testAConfirmedCopyIsPrivateAndMayBeChangedWithNothingLeftToSet(): void {
		$prep = self::click();
		self::cloned();
		$this->watch();
		$locked = array();
		self::watch_the_page_cache( $locked );
		self::assertSame( 'ok', $this->report( $prep ) );
		self::assertSame( array( 'staging', true, true, array() ), self::finds() );
		self::assertSame( array( self::$live, AB_MCP_Staging::SOURCE_COPY ), array( AB_MCP_Staging::record()['pair']['partner_url'], AB_MCP_Staging::record()['pair']['source'] ) );
		self::assertSame( Mode::SOURCE_COPY, Mode::confirmation()['source'] );
		self::assertNotContains( false, $this->seen, 'Never write access without the role staging.' );
		self::assertSame( array( false ), $locked, 'The page cache, once, after the lock.' );
		self::assertSame( 'none', $this->report( $prep ), 'Nothing left to do.' );
	}

	/**
	 * Prüft: without the agreement of its own preparation the copy is
	 * connected and private, its write access off.
	 * Sonst: an assistant changes a copy nobody agreed to, or a missing
	 * agreement keeps the copy from connecting.
	 */
	public function testWithoutTheAgreementTheCopyIsConnectedAndPrivateOnly(): void {
		$prep = self::click( 'unbound' );
		self::cloned();
		self::assertSame( 'ok', $this->report( $prep ) );
		self::assertSame( array( 'staging', true, false, array() ), self::finds() );
	}

	/**
	 * Where the request of the copy ends: at which write (the option, the
	 * entry of the settings and what it becomes), and what stands then
	 * (private, write access).
	 *
	 * @return array<string,array{0:string,1:string,2:string,3:string,4:array{0:bool,1:bool}}>
	 */
	public static function ends(): array {
		$options = AB_MCP_Settings::OPT_OPTIONS;
		return array(
			'after the role, before private'     => array( $options, Preview::KEY, 'source', Preview::SOURCE_COPY, array( false, false ) ),
			'after private, before write access' => array( $options, Mode::KEY_CONFIRMATION, 'source', Mode::SOURCE_COPY, array( true, false ) ),
			'while write access goes on'         => array( $options, Mode::KEY, '', Mode::FULL, array( true, false ) ),
			'after write access, before the end' => array( Mode::OPT_HISTORY, '', '', '', array( true, true ) ),
		);
	}

	/**
	 * Prüft: wherever the request ends, the preparation stays, and a later
	 * request does the rest without asking the live site again; not within a
	 * minute of the last try.
	 * Sonst: a copy stays open, or without write access, for good.
	 */
	#[DataProvider( 'ends' )]
	public function testWhatBrokeOffALaterRequestDoes( string $option, string $key, string $field, string $becomes, array $stands ): void {
		$prep = self::click();
		self::cloned();
		$this->watch();
		$stop = true;
		add_filter(
			'pre_update_option_' . $option,
			static function ( $value ) use ( &$stop, $key, $field, $becomes ) {
				$entry = '' === $key ? '' : $value[ $key ] ?? null;
				if ( $stop && $becomes === ( '' === $field ? $entry : $entry[ $field ] ?? null ) ) {
					throw new \RuntimeException( 'The request ends here.' );
				}
				return $value;
			}
		);
		$live = self::live_answers( $prep );
		self::assertSame( 'store', $this->report( $prep, $live ) );
		self::assertSame( array( 'staging', $stands[0], $stands[1], array( Copy::OPTION_SECRET, Copy::OPTION_MARK, Copy::OPTION_TRY ) ), self::finds(), 'The preparation stays, the lock is free.' );
		$key  = AB_MCP_Sync_Key::current();
		$stop = false;

		$before = array( $GLOBALS['ab_test_options'], $GLOBALS['ab_test_writes'] );
		self::assertSame( 'wait', $this->report( $prep, $live ) );
		self::assertTrue( array( $GLOBALS['ab_test_options'], $GLOBALS['ab_test_writes'] ) === $before, 'Within a minute nothing is written, no lock either.' );

		self::later();
		self::assertSame( 'ok', $this->report( $prep, $live ) );
		self::assertSame( array( 'staging', true, true, array() ), self::finds() );
		self::assertSame( '0', (string) $GLOBALS['ab_test_options']['blog_public'] );
		self::assertSame( 1, $live->asked, 'The live site took one report.' );
		self::assertSame( $key, AB_MCP_Sync_Key::current(), 'With the key it confirmed.' );
		self::assertNotContains( false, $this->seen, 'Never write access without the role staging.' );
	}

	/**
	 * Prüft: a step that fails again is tried again, each a minute after the
	 * last, and past the end of the preparation only the preparation goes.
	 * Sonst: every request of the copy tries, or one tries for good.
	 */
	public function testItIsTriedUntilTheEndOfThePreparation(): void {
		$prep = self::click();
		self::cloned();
		$never = static fn( $value, $old ) => isset( $value[ Preview::KEY ]['on'] ) ? $old : $value;
		add_filter( 'pre_update_option_' . AB_MCP_Settings::OPT_OPTIONS, $never, 10, 2 );
		self::assertSame( 'store', $this->report( $prep ) );
		self::later();
		self::assertSame( 'store', $this->report( $prep ) );
		self::assertSame( 'wait', $this->report( $prep ), 'The last try counts.' );
		self::assertSame( array( 'staging', false, false, array( Copy::OPTION_SECRET, Copy::OPTION_MARK, Copy::OPTION_TRY ) ), self::finds(), 'Not private, so no write access either.' );

		$GLOBALS['ab_test_filters'][ 'pre_update_option_' . AB_MCP_Settings::OPT_OPTIONS ] = array();
		self::past_the_end();
		self::assertSame( 'none', $this->report( $prep ), 'At once, not a minute after the last try.' );
		self::assertSame( array( 'staging', false, false, array() ), self::finds(), 'Open, with the button of its card.' );
	}

	/**
	 * Prüft: whichever read of the settings the database refuses while the
	 * rest is still to do, the preparation stays, and a later request does it.
	 * Sonst: one refused read, and the copy stays open and without write
	 * access for good.
	 */
	public function testARefusedReadNeverEndsThePreparation(): void {
		for ( $nth = 1, $refused = true; $refused; ++$nth ) {
			self::live_site();
			$prep = self::click();
			self::cloned();
			self::connected();
			$refused = false;
			self::read_from_a_database(
				static function ( string $name, int $read ) use ( $nth, &$refused ): bool {
					$now     = AB_MCP_Settings::OPT_OPTIONS === $name && $read === $nth;
					$refused = $refused || $now;
					return $now;
				}
			);
			$word = $this->report( $prep );
			if ( $refused ) {
				self::assertSame( array( 'wait', $prep ), array( $word, $GLOBALS['ab_test_options'][ Copy::OPTION_SECRET ] ?? null ), 'Read ' . $nth );
				$word = $this->report( $prep );
			}
			self::assertSame( 'ok', $word );
			self::assertSame( array( 'staging', true, true, array() ), self::finds() );
		}
		self::assertGreaterThan( 2, $nth, 'At least one read was refused.' );
	}

	/** The rows of a preparation that still has something to do. */
	private static function waits(): array {
		return array( Copy::OPTION_SECRET, Copy::OPTION_MARK, Copy::OPTION_TRY );
	}

	/**
	 * Prüft: the preparation goes only once the page cache of the private
	 * copy is emptied; where that failed, a later request does it, a minute
	 * after the last try at the earliest.
	 * Sonst: strangers go on seeing pages of a private copy from the cache.
	 */
	public function testThePreparationGoesOnlyOnceThePageCacheIsEmptied(): void {
		$prep = self::click();
		self::cloned();
		$emptied = array();
		$fails   = true;
		self::watch_the_page_cache(
			$emptied,
			static function () use ( &$fails ): void {
				if ( $fails ) {
					throw new \RuntimeException( 'The cache does not answer.' );
				}
			}
		);
		$live = self::live_answers( $prep );
		self::assertSame( 'store', $this->report( $prep, $live ) );
		self::assertSame( array( 'staging', true, true, self::waits() ), self::finds(), 'Arrived, and its cache still to empty.' );
		self::assertSame( 'wait', $this->report( $prep, $live ) );
		self::assertCount( 1, $emptied, 'Not within a minute.' );
		$fails = false;
		self::later();
		self::assertSame( 'ok', $this->report( $prep, $live ) );
		self::assertSame( array( 'staging', true, true, array() ), self::finds() );
		self::assertSame( array( false, false ), $emptied, 'Once more, each time after the lock.' );
		self::assertSame( array( 1, 1 ), array( $live->asked, count( Mode::history() ) ), 'Nothing else is done twice.' );
	}

	/**
	 * Prüft: a cache that never empties is tried until the end of the
	 * preparation and once more by the request that cleans up after it; the
	 * same where the process was killed before it came to that.
	 * Sonst: the copy tries for good, or a killed process leaves its pages
	 * in the cache.
	 */
	public function testAfterTheEndOfThePreparationTheCacheIsEmptiedOnceMore(): void {
		$emptied = array();
		$never   = static function (): void {
			throw new \RuntimeException( 'The cache does not answer.' );
		};
		$prep = self::click();
		self::cloned();
		self::watch_the_page_cache( $emptied, $never );
		self::assertSame( 'store', $this->report( $prep ) );
		self::later();
		self::assertSame( 'store', $this->report( $prep ) );
		self::past_the_end();
		self::assertSame( 'none', $this->report( $prep ), 'At once.' );
		self::assertSame( array( 'staging', true, true, array() ), self::finds() );
		self::assertCount( 3, $emptied );
		self::assertSame( 'none', $this->report( $prep ) );
		self::assertCount( 3, $emptied, 'That was the last time.' );

		self::live_site();
		$prep = self::click();
		self::cloned();
		self::connected();
		self::assertTrue( Preview::arrive( 3 ) );
		$killed = array();
		self::watch_the_page_cache( $killed );
		self::past_the_end();
		self::assertSame( 'none', $this->report( $prep ) );
		self::assertSame( array( 'staging', true, false, array() ), self::finds() );
		self::assertCount( 1, $killed );
	}

	/** The person opens the page «Staging» of the copy: its load- hook as the menu registers it, then how often its card says that the cache is not emptied. */
	private static function opened(): int {
		static $admin = null, $hook = '';
		if ( null === $admin ) {
			require_once __DIR__ . '/support/menu-pages.php';
			$admin = new AB_MCP_Admin( new AB_MCP_Tool_Registry() );
			$admin->menu();
			$hook = 'load-' . ( new ReflectionProperty( AB_MCP_Admin::class, 'hooks' ) )->getValue()['staging'];
		}
		do_action( $hook, '' );
		$card = ( new ReflectionMethod( AB_MCP_Admin::class, 'share_card_html' ) )->invoke( $admin );
		return substr_count( $card, 'This copy is private, but its page cache could not be emptied, so visitors may still see old pages. Empty the cache in the settings of your cache plugin.' );
	}

	/**
	 * Prüft: while the page cache of the private copy is not emptied, its card
	 * says so, each time the page opens and as it stands then: a try is made
	 * right there, whenever the last one was. Once one works the sentence is
	 * gone, and the preparation with it.
	 * Sonst: the person believes strangers see nothing any more, or reads that
	 * the cache is full right after she emptied it.
	 */
	public function testTheCardSaysThatThePageCacheIsNotEmptiedUntilALaterTryWorks(): void {
		$prep = self::click();
		self::cloned();
		$emptied = array();
		$fails   = true;
		self::watch_the_page_cache(
			$emptied,
			static function () use ( &$fails ): void {
				if ( $fails ) {
					throw new \RuntimeException( 'The cache does not answer.' );
				}
			}
		);
		self::assertSame( 'store', $this->report( $prep ) );
		self::assertSame( array( 1, 1 ), array( self::opened(), self::opened() ), 'Once on the card, within the minute too.' );
		self::assertSame( array( 'staging', true, true, self::waits() ), self::finds() );

		self::assertSame( '', Preview::share( 3, Preview::SOURCE_FORM )['error'] );
		self::assertSame( 0, self::opened(), 'Shared: the copy is not private.' );
		self::assertTrue( Preview::disable( 3, Preview::SOURCE_FORM )['changed'] );
		self::assertSame( 0, self::opened(), 'Open to everyone.' );
		self::assertSame( '', Preview::make_private( 3, Preview::SOURCE_FORM )['error'] );
		self::assertSame( 1, self::opened() );

		$fails             = false;
		$_GET['ab_notice'] = 'preview_cache';
		set_transient( AB_MCP_Admin::CACHE_LEFT . '3', 1, 300 );
		self::assertSame( 0, self::opened(), 'Emptied, at once and not a minute later, whatever the click before ran into.' );
		self::assertSame( array( 'staging', true, true, array() ), self::finds() );
		self::assertNotContains( true, $emptied, 'Each time after the lock.' );
	}

	/**
	 * Prüft: with the end of the preparation the sentence about the page cache
	 * ends, whether the last try works or not.
	 * Sonst: it stands on the card for good, as nothing tries again.
	 */
	public function testWithTheEndOfThePreparationTheCardSaysNothingOfThePageCache(): void {
		$prep = self::click();
		self::cloned();
		$emptied = array();
		self::watch_the_page_cache(
			$emptied,
			static function (): void {
				throw new \RuntimeException( 'The cache does not answer.' );
			}
		);
		self::assertSame( 'store', $this->report( $prep ) );
		self::assertSame( 1, self::opened() );
		self::past_the_end();
		self::assertSame( array( 0, 0 ), array( self::opened(), self::opened() ) );
		self::assertSame( array( 'staging', true, true, array() ), self::finds() );
	}

	/**
	 * Prüft: where the cache is emptied and only the write access is still to
	 * go on, the card says nothing of the cache.
	 * Sonst: the person empties a cache that is empty.
	 */
	public function testAnEmptiedCacheIsNotNamedWhileTheWriteAccessIsStillToGoOn(): void {
		$prep = self::click();
		self::cloned();
		add_filter( 'pre_update_option_' . AB_MCP_Settings::OPT_OPTIONS, static fn( $value, $old ) => Mode::FULL === ( $value[ Mode::KEY ] ?? '' ) ? $old : $value, 10, 2 );
		self::assertSame( 'store', $this->report( $prep ) );
		self::assertSame( 0, self::opened() );
		self::assertSame( array( 'staging', true, false, self::waits() ), self::finds() );
	}

	/**
	 * Prüft: a copy whose write access did not go on is private all the same,
	 * so its cache is emptied with every try.
	 * Sonst: its pages stay in the cache until the write access works.
	 */
	public function testThePageCacheIsEmptiedWithoutTheWriteAccessToo(): void {
		$prep = self::click();
		self::cloned();
		$emptied = array();
		self::watch_the_page_cache( $emptied );
		$refused = true;
		add_filter(
			'pre_update_option_' . AB_MCP_Settings::OPT_OPTIONS,
			static function ( $value, $old ) use ( &$refused ) {
				return $refused && Mode::FULL === ( $value[ Mode::KEY ] ?? '' ) ? $old : $value;
			},
			10,
			2
		);
		self::assertSame( 'store', $this->report( $prep ) );
		self::assertSame( array( 'staging', true, false, self::waits() ), self::finds() );
		self::assertSame( array( false ), $emptied, 'After the lock.' );
		$refused = false;
		self::later();
		self::assertSame( 'ok', $this->report( $prep ) );
		self::assertSame( array( 'staging', true, true, array() ), self::finds() );
	}

	/**
	 * Prüft: what happens on the copy while its cache is emptied stays: a
	 * preparation begun meanwhile, and the lock of another request, after
	 * which a later one cleans up.
	 * Sonst: the click of a person at that moment is lost.
	 */
	public function testWhatHappensWhileTheCacheIsEmptiedStays(): void {
		$prep = self::click();
		self::cloned();
		$emptied = array();
		$other   = array( 'secret' => str_repeat( 'a', 64 ) ) + $prep;
		$during  = static function (): void {
			$GLOBALS['ab_test_options'][ Copy::OPTION_LOCK ] = ( time() + 30 ) . ':another';
		};
		self::watch_the_page_cache(
			$emptied,
			static function () use ( &$during ): void {
				$during();
			}
		);
		self::assertSame( 'wait', $this->report( $prep ) );
		self::assertSame( array( 'staging', true, true, array_merge( self::waits(), array( Copy::OPTION_LOCK ) ) ), self::finds() );

		unset( $GLOBALS['ab_test_options'][ Copy::OPTION_LOCK ] );
		$during = static function () use ( $other ): void {
			$GLOBALS['ab_test_options'][ Copy::OPTION_SECRET ] = $other;
		};
		self::later();
		$this->report( $prep );
		self::assertSame( $other, $GLOBALS['ab_test_options'][ Copy::OPTION_SECRET ] ?? null );
		self::assertArrayHasKey( Copy::OPTION_MARK, $GLOBALS['ab_test_options'] );
	}

	/**
	 * Prüft: a site a person connected by hand is neither closed nor opened
	 * for writing by a preparation that is left on it; that goes.
	 * Sonst: a staging site its visitors use is closed without a click.
	 */
	public function testASiteConnectedByHandStaysAsItIs(): void {
		$prep = self::click();
		self::cloned();
		self::assertIsArray( AB_MCP_Staging::save_locked( 'staging', self::$live, 'production', 3, AB_MCP_Staging::SOURCE_FORM ) );
		update_option( Copy::OPTION_TRY, (string) time(), false );
		self::assertSame( 'none', $this->report( $prep ), 'At once, whenever the last try was.' );
		self::assertSame( array( 'staging', false, false, array() ), self::finds() );
		self::assertSame( '1', $GLOBALS['ab_test_options']['blog_public'] );
	}

	/**
	 * Prüft: what a person decided on the copy between two tries stays.
	 * Sonst: the later try closes a copy opened on purpose, or gives the
	 * assistant back what was taken away.
	 */
	public function testADecisionBetweenTwoTriesStays(): void {
		$prep = self::click();
		self::cloned();
		$stop = true;
		add_filter(
			'pre_update_option_' . Mode::OPT_HISTORY,
			static function ( $value ) use ( &$stop ) {
				if ( $stop ) {
					throw new \RuntimeException( 'The request ends here.' );
				}
				return $value;
			}
		);
		self::assertSame( 'store', $this->report( $prep ) );
		$stop = false;
		self::assertTrue( Preview::disable( 3, Preview::SOURCE_FORM )['changed'] );
		Mode::switch_to_read( 3, Mode::SOURCE_FORM );
		self::later();
		self::assertSame( 'ok', $this->report( $prep ) );
		self::assertSame( array( 'staging', false, false, array() ), self::finds(), 'Open and without write access, as the person left it.' );
	}

	/** @return array<string,array{0:string,1:string}> */
	public static function unconfirmed(): array {
		return array(
			'the live site itself'                   => array( 'live', 'none' ),
			'an answer without the proof'            => array( 'forged', 'unreached' ),
			'past the end of the preparation'        => array( 'expired', 'expired' ),
			'an address on the table of the live site' => array( 'table', 'same_db' ),
		);
	}

	/**
	 * Prüft: a site its live site did not confirm as its copy stays open, for
	 * search engines too, and gets no write access.
	 * Sonst: a live site is closed, or open to an assistant, without a click.
	 */
	#[DataProvider( 'unconfirmed' )]
	public function testASiteThatIsNoConfirmedCopyStaysAsItIs( string $case, string $word ): void {
		$prep = self::click();
		if ( 'table' === $case ) {
			$GLOBALS['ab_test_home'] = self::$copy;
		} elseif ( 'live' !== $case ) {
			self::cloned();
		}
		if ( 'expired' === $case ) {
			$GLOBALS['ab_test_options'][ Copy::OPTION_MARK ]['until'] = time() - 1;
		}
		$before = self::stored( AB_MCP_Staging::KEY );
		self::assertSame( $word, $this->report( $prep, self::live_answers( $prep, 'forged' === $case ? str_repeat( '0', 64 ) : '' ) ) );
		self::assertSame( array( false, false, '1' ), array( Preview::is_on(), Mode::is_full(), $GLOBALS['ab_test_options']['blog_public'] ) );
		self::assertSame( array( $before, null ), array( self::stored( AB_MCP_Staging::KEY ), Mode::confirmation() ) );
	}

	/**
	 * Prüft: where a host puts the database of the finished copy over the
	 * live site, write access is off there, its card says so, visitors get
	 * in, and the page says that search engines are still kept away, with
	 * both buttons.
	 * Sonst: an assistant may change the live site without anybody's click
	 * there, or it is missing in search engines and nothing says so.
	 */
	public function testTheDatabaseOfTheCopyOnTheLiveSiteSwitchesNothingOnThere(): void {
		$prep = self::click();
		self::cloned();
		self::assertSame( 'ok', $this->report( $prep ) );
		self::at( self::$live );

		self::assertSame( array( false, true ), array( Mode::is_full(), Mode::carried_over() ) );
		self::assertFalse( Preview::is_on(), 'Visitors get in.' );
		self::assertTrue( Preview::kept_away() );
		self::assertSame( 'none', $this->report( $prep ) );
		$admin = static function ( string $method, ...$args ): string {
			ob_start();
			$out = ( new ReflectionMethod( AB_MCP_Admin::class, $method ) )->invoke( new AB_MCP_Admin( new AB_MCP_Tool_Registry() ), ...$args );
			return ob_get_clean() . ( is_string( $out ) ? $out : '' );
		};
		self::assertStringContainsString( 'Off. Your AI can read this site, but not change it. Switch on to allow changes here.', $admin( 'mode_card_html' ) );
		$said = $admin( 'preview_inherited_html', true );
		foreach ( array( 'Search engines are still blocked on this site, as they were on your staging copy.', 'Allow search engines', 'Keep them blocked' ) as $text ) {
			self::assertStringContainsString( $text, $said );
		}
	}
}
