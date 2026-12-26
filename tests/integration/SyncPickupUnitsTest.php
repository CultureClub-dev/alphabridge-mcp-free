<?php
/**
 * Integration: the plugins and themes of a staging copy made with the button
 * «Make a staging copy», with no pair set by hand: what was updated or chosen
 * on the copy before its first fetching or after it, what this site changed
 * itself, and what the copy lacks. The report says which site changed a unit,
 * from the state the copy began from (AB_MCP_Sync_Start) or from a fetching
 * both sites were the same at, and names what stays.
 *
 * On both integration sites, with the test plugins and themes of
 * AB_MCP_IT_Code. The click itself, with the swap of the files, is AlphaBridge
 * Pro (ProKlickTest there).
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Code;
use AB_MCP_IT_Process;
use AB_MCP_IT_Sites;
use AB_MCP_Protected_Store;
use AB_MCP_Staging_Gate;
use AB_MCP_Sync_Anchor;
use AB_MCP_Sync_Copy;
use AB_MCP_Sync_Env;
use AB_MCP_Sync_Pairs;
use AB_MCP_Sync_Pickup;
use AB_MCP_Sync_Proposal;
use AB_MCP_Sync_Report;
use AB_MCP_Sync_Start;
use AB_MCP_Transfer;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/trait-sync-media-helpers.php';
require_once __DIR__ . '/PutLiveCopyTest.php';

final class SyncPickupUnitsTest extends TestCase {

	use SyncMediaHelpers {
		setUp as private media_set_up;
		tearDown as private media_tear_down;
	}

	protected function setUp(): void {
		self::of( 'leave_copy' );
		$this->media_set_up();
		AB_MCP_Transfer::load();
		require_once AB_MCP_DIR . 'includes/sync/class-sync-start.php';
		AB_MCP_IT_Code::start();
		wp_cache_flush();
	}

	protected function tearDown(): void {
		AB_MCP_Sync_Start::$clock = null;
		AB_MCP_Sync_Env::$clock   = null;
		AB_MCP_Sync_Pickup::cancel();
		// The copy made itself private: its loader is a file beside the must-use plugins of the tests.
		$loader = AB_MCP_IT_Sites::docroot( 'b' ) . '/wp-content/mu-plugins/' . \AB_MCP_Preview_Protection::LOADER_FILE;
		if ( is_file( $loader ) ) {
			unlink( $loader );
		}
		AB_MCP_IT_Code::clear();
		$this->media_tear_down();
		AB_MCP_IT_Sites::reset( 'a' );
		AB_MCP_IT_Sites::reset( 'b' );
		wp_cache_flush();
	}

	/* ------------------------------------------------------------ helpers */

	/** A helper of PutLiveCopyTest, by its name. */
	private static function of( string $helper, ...$args ) {
		return ( new \ReflectionMethod( PutLiveCopyTest::class, $helper ) )->invoke( null, ...$args );
	}

	/** A version of a unit on a site; '' takes it away. */
	private static function put( string $site, string $kind, string $slug, string $version ): void {
		'' === $version ? AB_MCP_IT_Code::remove( $site, $kind, $slug ) : AB_MCP_IT_Code::put( $site, $kind, $slug, $version );
	}

	/** A function of WordPress on a site, as wp-admin there calls it. */
	private static function on( string $site, string $call, ...$args ): void {
		AB_MCP_IT_Process::calls( $site, array( 'calls' => array( array( 'call' => $call, 'args' => $args, 'as' => 'r', 'expect' => 'result' ) ) ) );
		wp_cache_flush();
	}

	private static function off( string $site, string $slug ): void {
		self::on( $site, 'deactivate_plugins', array( "$slug/$slug.php" ) );
	}

	/** The entries of the newest report for the test units and the theme that runs: «plugin ab-it-aktiv» => the entry. */
	private static function units(): array {
		$source = (string) AB_MCP_Sync_Anchor::active()['source_id'];
		$found  = AB_MCP_Staging_Gate::as_person( static fn() => AB_MCP_Sync_Report::find( (string) AB_MCP_Transfer::entrance( $source )['report']['report_id'], $source ) );
		self::assertIsArray( $found, is_wp_error( $found ) ? $found->get_error_message() : '' );
		$out = array();
		foreach ( $found['index']['parts'] as $part ) {
			foreach ( AB_MCP_Sync_Proposal::read_part( $found['gid'], $part ) as $entry ) {
				if ( 'environment' === $entry['kind'] && ( 'theme_choice' === $entry['subtype'] || ( in_array( $entry['subtype'], array( 'plugin', 'theme' ), true ) && 0 === strpos( (string) $entry['ref'], 'ab-it-' ) ) ) ) {
					$out[ $entry['subtype'] . ' ' . $entry['ref'] ] = $entry;
				}
			}
		}
		return $out;
	}

	/** What the report says of units: result, action, how the click counts it, by their name. */
	private static function said( array $names ): array {
		$units = self::units();
		$out   = array();
		foreach ( $names as $name ) {
			$one          = $units[ $name ] ?? null;
			$out[ $name ] = null === $one ? null : array( $one['result'], $one['action'], AB_MCP_Transfer::stayed( $one ) );
		}
		return $out;
	}

	/** The pair of a unit; null for none. */
	private static function pair_of( string $kind, string $ref ): ?array {
		$pair = AB_MCP_Sync_Pairs::find_live( (string) AB_MCP_Sync_Anchor::active()['source_id'], $kind, $ref );
		self::assertFalse( is_wp_error( $pair ) );
		return $pair;
	}

	/** What the list «Stayed on the copy» of the page names, without the reasons. */
	private static function stays(): array {
		return array_merge( array(), ...array_values( self::of( 'stayed' ) ) );
	}

	/** The units of the state the button noted, by kind and name: the hash of each part; null for no state. */
	private static function noted(): ?array {
		$gid = (string) ( maybe_unserialize( AB_MCP_IT_Sites::option_row( 'a', AB_MCP_Sync_Copy::OPTION_SECRET )['option_value'] ?? '' )['start'] ?? '' );
		if ( '' === $gid ) {
			return null;
		}
		$out = array();
		foreach ( AB_MCP_Protected_Store::files( 'base', $gid ) as $name => $size ) {
			$text = AB_MCP_Protected_Store::get( 'base', $gid, $name, AB_MCP_Sync_Proposal::parse_name( $name )['sha'] );
			self::assertDoesNotMatchRegularExpression( '~/|1\\.0\\.0~', (string) preg_replace( '~"ab-sync-start/1"|"[^"]*/\d+ [^"]*/\d+"~', '', implode( "\n", preg_grep( '/"unit"/', explode( "\n", $text ) ) ) ), 'No path and no version.' );
			foreach ( preg_grep( '/^\["unit"/', explode( "\n", $text ) ) as $line ) {
				$line                              = json_decode( $line, true );
				$out[ $line[1] . ' ' . $line[2] ] = $line[3];
			}
		}
		return $out;
	}

	/* -------------------------------------------------------------- cases */

	/**
	 * Prüft: the button notes of each plugin and theme and of the theme that
	 * runs the hash of its files and of which main files run, and nothing of
	 * AlphaBridge itself.
	 * Sonst: red at 46a3872a, no fetching can say which site changed a unit.
	 */
	public function testTheButtonNotesThePluginsAndThemes(): void {
		self::of( 'button' );
		$units = self::noted();
		self::assertSame( array( 'activation', 'files' ), array_keys( $units['plugin ab-it-aktiv'] ?? array() ) );
		self::assertSame( array( 'files' ), array_keys( $units['theme ab-it-eltern'] ?? array() ) );
		self::assertSame( array( 'activation' ), array_keys( $units['theme_choice theme_choice'] ?? array() ) );
		self::assertSame( array(), preg_grep( '/alphabridge/', array_keys( $units ) ) );
	}

	/**
	 * Prüft, where the plugins and themes cannot be read in time, or the
	 * request that reads them ends in the middle: the page goes on by itself,
	 * the copy is prepared all the same, with what the state knows of the
	 * pages, and without any unit.
	 * Sonst: a site with a slow disk gets no copy, or one with half a state.
	 */
	#[TestWith( array( 'slow' ) )]
	#[TestWith( array( 'ends' ) )]
	public function testUnitsThatCannotBeReadKeepNobodyFromACopy( string $how ): void {
		self::of( 'page_a', 'team' );
		if ( 'ends' === $how ) {
			$ends = static function ( $value, $old ) {
				if ( 1 === ( $value['units']['calls'] ?? null ) && ! empty( $value['units']['open'] ) && empty( $old['units']['open'] ) ) {
					// Kept, as a request that dies right after: then its reading ends.
					AB_MCP_Sync_Env::$clock = static fn() => throw new \RuntimeException( 'The request ends here.' );
				}
				return $value;
			};
			add_filter( 'pre_update_option_' . AB_MCP_Sync_Start::OPTION_TAKING, $ends, 10, 2 );
			try {
				$end = self::of( 'at_https', static fn() => ( new \ReflectionMethod( SyncCopyTest::class, 'clicked' ) )->invoke( null, array( '_wpnonce' => wp_create_nonce( 'ab_mcp_staging_copy' ) ) ) );
			} finally {
				remove_filter( 'pre_update_option_' . AB_MCP_Sync_Start::OPTION_TAKING, $ends, 10 );
				AB_MCP_Sync_Env::$clock = null;
			}
			self::assertNotSame( 'redirect', $end[0] );
			self::assertSame( 'taking', AB_MCP_Sync_Copy::state()['state'] );
		} else {
			$t = 0;
			AB_MCP_Sync_Env::$clock = static function () use ( &$t ): int {
				return $t += 30;
			};
			self::of( 'step' );
		}
		$stands = array();
		for ( $i = 0; $i < 10 && 'taking' === AB_MCP_Sync_Copy::state()['state']; $i++ ) {
			$stands[] = AB_MCP_Sync_Copy::state()['parts'];
			self::of( 'step', array( 'step' => 'go_on' ) );
		}
		self::assertSame( array_unique( $stands ), $stands, 'The page goes on by itself only where its stand moves.' );
		self::assertLessThanOrEqual( AB_MCP_Sync_Start::UNIT_CALLS, $i );
		self::assertSame( 'waiting', AB_MCP_Sync_Copy::state()['state'] );
		self::assertSame( array(), self::noted(), 'A state, and no unit in it.' );
	}
}
