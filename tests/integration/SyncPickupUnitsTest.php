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

	/** The reason of a plugin of which only the switch differs. */
	private const SWITCH = 'This plugin is active on one site and not on the other. The click leaves that as it is, because a tool that copies a site turns some plugins off by itself. If you changed it yourself, do the same on the live site.';

	/** The reasons of a plugin or theme both sites changed, and of one that differs and nothing says where it was changed. */
	private const BOTH = 'Both sites changed this since you made the copy, so the click keeps the version of the live site. If you still want your change from the copy, make it on the live site as well.';
	private const DIFFERS = 'This differs on the two sites, and nothing shows which site changed it, so the click leaves it as it is. If you changed it on the copy, do the same on the live site.';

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

	/**
	 * Prüft, on a copy made with the button and changed before its first
	 * fetching: a plugin, a plugin of one file and a theme updated there are
	 * changed on the copy and go live; a plugin only this site updated is
	 * kept; one both sites updated to the same version is the same; one both
	 * changed differently stays, named, and offers no choice; a plugin
	 * turned off on the copy is counted, and nothing turns it off here.
	 * Sonst: red at 46a3872a, each of them «differs», and no plugin or theme
	 * that was there as the copy was made ever goes live.
	 */
	public function testWhatTheCopyUpdatedBeforeTheFirstFetchingGoesLive(): void {
		self::of( 'a_copy' );
		self::put( 'b', 'plugin', 'ab-it-aktiv', '2.0.0' );
		self::put( 'b', 'plugin', 'ab-it-einzeln', '1.1.0' );
		self::put( 'b', 'theme', 'ab-it-eltern', '1.1.0' );
		self::put( 'a', 'plugin', 'ab-it-basis', '1.1.0' );
		self::put( 'a', 'plugin', 'ab-it-zwei', '1.1.0' );
		self::put( 'b', 'plugin', 'ab-it-zwei', '1.1.0' );
		self::put( 'a', 'plugin', 'ab-it-routinen', '1.1.0' );
		self::put( 'b', 'plugin', 'ab-it-routinen', '' );
		self::put( 'b', 'plugin', 'ab-it-routinen', '1.0.0' );
		file_put_contents( AB_MCP_IT_Code::path( 'b', 'plugin', 'ab-it-routinen' ) . '/ab-it-routinen.php', "\n// Auf der Kopie bearbeitet.\n", FILE_APPEND );
		self::off( 'b', 'ab-it-braucht' );
		self::of( 'fetched' );
		self::assertSame(
			array(
				'plugin ab-it-aktiv'       => array( 'changed_on_staging', 'take_over', 2 ),
				'plugin ab-it-einzeln.php' => array( 'changed_on_staging', 'take_over', 2 ),
				'theme ab-it-eltern'       => array( 'changed_on_staging', 'take_over', 2 ),
				'plugin ab-it-basis'       => array( 'changed_live', 'keep', 0 ),
				'plugin ab-it-zwei'        => array( 'equal', 'none', 0 ),
				'plugin ab-it-routinen'    => array( 'conflict', 'locked', 1 ),
				'plugin ab-it-braucht'     => array( 'open', 'none', 1 ),
				'theme ab-it-kind'         => array( 'equal', 'none', 0 ),
				'theme_choice theme_choice' => array( 'equal', 'none', 0 ),
			),
			self::said( array( 'plugin ab-it-aktiv', 'plugin ab-it-einzeln.php', 'theme ab-it-eltern', 'plugin ab-it-basis', 'plugin ab-it-zwei', 'plugin ab-it-routinen', 'plugin ab-it-braucht', 'theme ab-it-kind', 'theme_choice theme_choice' ) )
		);
		$stays = self::of( 'stayed' );
		self::assertSame( array( 'plugin “AB IT Braucht”' ), $stays[ self::SWITCH ] ?? null, 'Turned off before it.' );
		self::assertSame( array( 'plugin “AB IT Routinen”', 'plugin “AB IT Schreiber”' ), $stays[ self::BOTH ] ?? null, 'Changed on both; the second writes into its own folder.' );
	}

	/**
	 * Prüft: a plugin whose folder has a name no pair can hold gets none, and
	 * every other one gets its pair all the same.
	 * Sonst: one long name, and no plugin or theme of the copy goes live.
	 */
	public function testAPluginWhoseNameNoPairCanHoldKeepsTheOthersFromNothing(): void {
		$long = 'ab-it-' . str_repeat( 'lang', 50 );
		try {
			foreach ( array( 'a', 'b' ) as $site ) {
				$dir = AB_MCP_IT_Sites::docroot( $site ) . "/wp-content/plugins/$long";
				self::assertTrue( wp_mkdir_p( $dir ) );
				file_put_contents( "$dir/lang.php", "<?php\n/* Plugin Name: Lang\nVersion: 1.0.0 */\n" );
			}
			self::of( 'a_copy' );
			self::put( 'b', 'plugin', 'ab-it-aktiv', '2.0.0' );
			self::of( 'fetched' );
			self::assertSame( array( 'plugin ab-it-aktiv' => array( 'changed_on_staging', 'take_over', 2 ), "plugin $long" => array( 'equal', 'none', 0 ) ), self::said( array( 'plugin ab-it-aktiv', "plugin $long" ) ) );
		} finally {
			foreach ( array( 'a', 'b' ) as $site ) {
				@unlink( AB_MCP_IT_Sites::docroot( $site ) . "/wp-content/plugins/$long/lang.php" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a case that failed early has none.
				@rmdir( AB_MCP_IT_Sites::docroot( $site ) . "/wp-content/plugins/$long" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- as above.
			}
		}
	}

	/** Every pair of a unit as it is stored. */
	private static function rows(): array {
		global $wpdb;
		return $wpdb->get_results( 'SELECT * FROM ' . \AB_MCP_Sync_Schema::table( 'pairs' ) . " WHERE kind IN ( 'plugin', 'theme', 'theme_choice' ) ORDER BY id", ARRAY_A ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Prüft, on a copy fetched once while it was the same: what is updated
	 * there after it goes live as well. Where both sites updated a plugin by
	 * themselves to the same version, the next fetching takes that as the
	 * base, so a further update on the copy is one of the copy alone. One a
	 * person confirmed keeps its base. A plugin turned off there stays on
	 * here, and one deleted there stays here, each named; one deleted here is
	 * not brought back; one whose pair an «Undo» made unclear is named. A fetching with nothing new writes no pair.
	 * Sonst: red at 46a3872a; the plugin updated on both sites is «changed on
	 * both» for good, and a pair would remove the plugin deleted there.
	 */
	public function testWhatChangesAfterTheFirstFetchingIsToldFromIt(): void {
		self::of( 'a_copy' );
		self::of( 'fetched' );
		$first = self::rows();
		self::of( 'fetched' );
		self::assertSame( $first, self::rows(), 'Nothing new, nothing written.' );
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . \AB_MCP_Sync_Schema::table( 'pairs' ) . ' SET base_extra = %s WHERE kind = %s AND live_ref = %s', '{"modes":{"files":"equal"}}', 'plugin', 'ab-it-zwei' ) ); // phpcs:ignore WordPress.DB
		$before = self::pair_of( 'plugin', 'ab-it-zwei' );
		foreach ( array( 'a', 'b' ) as $site ) {
			self::put( $site, 'plugin', 'ab-it-aktiv', '2.0.0' );
			self::put( $site, 'plugin', 'ab-it-zwei', '1.1.0' );
		}
		self::of( 'fetched' );
		self::assertSame( $before, self::pair_of( 'plugin', 'ab-it-zwei' ), 'The pair of a person.' );
		// As «Undo» of the swap leaves it.
		$undone = self::pair_of( 'theme', 'ab-it-anderes-eltern' );
		self::assertIsArray( AB_MCP_Sync_Pairs::set_state( (int) $undone['id'], 'unclear', AB_MCP_Sync_Pairs::snapshot_hash( AB_MCP_Sync_Pairs::snapshot( (int) $undone['id'] ) ) ) );
		file_put_contents( AB_MCP_IT_Code::path( 'b', 'theme', 'ab-it-anderes-eltern' ) . '/style.css', "\n/* Kopie */\n", FILE_APPEND );

		self::put( 'b', 'plugin', 'ab-it-aktiv', 'startseite' );
		self::put( 'b', 'theme', 'ab-it-eltern', '1.1.0' );
		self::off( 'b', 'ab-it-braucht' );
		self::put( 'b', 'plugin', 'ab-it-inaktiv', '' );
		self::put( 'b', 'theme', 'ab-it-inaktiv', '' );
		self::put( 'a', 'plugin', 'ab-it-allein', '' );
		self::of( 'fetched' );
		self::assertSame(
			array(
				'plugin ab-it-aktiv'   => array( 'changed_on_staging', 'take_over', 2 ),
				'theme ab-it-eltern'   => array( 'changed_on_staging', 'take_over', 2 ),
				'plugin ab-it-zwei'    => array( 'changed_alike', 'none', 0 ),
				'plugin ab-it-braucht' => array( 'open', 'none', 1 ),
				'plugin ab-it-inaktiv' => array( 'deleted_on_staging', 'keep', 1 ),
				'theme ab-it-inaktiv'  => array( 'deleted_on_staging', 'keep', 1 ),
				'plugin ab-it-allein'  => array( 'deleted_live', 'none', 0 ),
				'theme ab-it-anderes-eltern' => array( 'differs', 'none', 1 ),
			),
			self::said( array( 'plugin ab-it-aktiv', 'theme ab-it-eltern', 'plugin ab-it-zwei', 'plugin ab-it-braucht', 'plugin ab-it-inaktiv', 'theme ab-it-inaktiv', 'plugin ab-it-allein', 'theme ab-it-anderes-eltern' ) )
		);
		$stays = self::of( 'stayed' );
		self::assertCount( 2, $stays['This was removed on the copy. The click leaves it on the live site. If you no longer need it, remove it there yourself.'] ?? array(), (string) wp_json_encode( $stays ) );
		self::assertSame( array( 'plugin “AB IT Braucht”' ), $stays[ self::SWITCH ] ?? null, 'Turned off after the first fetching.' );
		copy( AB_MCP_IT_Code::path( 'a', 'theme', 'ab-it-anderes-eltern' ) . '/style.css', AB_MCP_IT_Code::path( 'b', 'theme', 'ab-it-anderes-eltern' ) . '/style.css' );
		self::of( 'fetched' );
		self::assertSame( 'active', self::pair_of( 'theme', 'ab-it-anderes-eltern' )['state'], 'The same again: its pair holds again.' );
	}

	/**
	 * Prüft: a must-use plugin, a language file and a file of the uploads
	 * changed on the copy stay there, each named by its kind and a name a
	 * person finds it by, the language file by the number of such files.
	 * Sonst: red at 524d83cd, «3 other items».
	 */
	public function testAFileOfTheSiteChangedOnTheCopyIsNamed(): void {
		$files = array( '/wp-content/mu-plugins/ab-it-haus.php', '/wp-content/languages/plugins/ab-it-de_CH.mo', '/wp-content/uploads-medien/2026/11/ab-it-preisliste.pdf' );
		$put   = static function ( string $site, string $more ) use ( $files ): void {
			foreach ( $files as $file ) {
				wp_mkdir_p( dirname( AB_MCP_IT_Sites::docroot( $site ) . $file ) );
				file_put_contents( AB_MCP_IT_Sites::docroot( $site ) . $file, "<?php\n/* Plugin Name: Haus-Regeln */\n// $more" );
			}
		};
		try {
			$put( 'a', 'Anfang' );
			$put( 'b', 'Anfang' );
			self::of( 'a_copy' );
			$put( 'b', 'Auf der Kopie geändert.' );
			self::of( 'fetched' );
			$stays = self::of( 'stayed' );
			self::assertSame( array( 'must-use plugin “Haus-Regeln”' ), array_values( array_diff( $stays['This must-use plugin stays on the copy, because WordPress runs such a plugin at once, without turning it on first. A tool that copies a site may have put it there. If you added or changed it yourself, do the same on the live site.'] ?? array(), array( 'must-use plugin “ab-it-copy.php”' ) ) ) );
			self::assertEqualsCanonicalizing( array( 'file “2026/11/ab-it-preisliste.pdf” in the uploads folder' ), array_values( $stays['Please make this change directly on the live site.'] ?? array() ) );
			self::assertSame( array( '1 translation file' ), array_values( $stays['AlphaBridge Pro takes these live with the same click. Without Pro, make these changes directly on the live site.'] ?? array() ) );
		} finally {
			foreach ( array( 'a', 'b' ) as $site ) {
				foreach ( $files as $file ) {
					@unlink( AB_MCP_IT_Sites::docroot( $site ) . $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a case that failed early has none.
				}
			}
		}
	}

	/** The translations of the case below on a site, each with its text; null deletes one. */
	private static function translations( string $site, array $texts ): void {
		$dir = AB_MCP_IT_Sites::docroot( $site ) . '/wp-content/languages/plugins';
		wp_mkdir_p( $dir );
		foreach ( $texts as $name => $text ) {
			if ( null === $text ) {
				unlink( "$dir/ab-it-$name" );
				continue;
			}
			file_put_contents( "$dir/ab-it-$name", $text );
		}
	}

	/** What the report says of the translations: result and action, by their name. */
	private static function translated(): array {
		$source = (string) AB_MCP_Sync_Anchor::active()['source_id'];
		$found  = AB_MCP_Staging_Gate::as_person( static fn() => AB_MCP_Sync_Report::find( (string) AB_MCP_Transfer::entrance( $source )['report']['report_id'], $source ) );
		$out    = array();
		foreach ( $found['index']['parts'] as $part ) {
			foreach ( AB_MCP_Sync_Proposal::read_part( $found['gid'], $part ) as $entry ) {
				if ( 'environment' === $entry['kind'] && 'language' === $entry['subtype'] ) {
					$out[ substr( (string) $entry['ref'], strlen( 'plugins/ab-it-' ) ) ] = $entry['result'] . ' ' . $entry['action'];
				}
			}
		}
		ksort( $out );
		return $out;
	}

	/**
	 * Translations (rules N1a to N1c of «Ablage»). Prüft, without AlphaBridge
	 * Pro, with files changed before the first fetching and again after it:
	 * one only the copy changed is one a takeover writes, by the state the
	 * copy began from; one both sites changed is locked, and the live site
	 * keeps its own, also of one the copy deleted; one only the live site
	 * changed is not said at all, nor one deleted on the copy alone, which
	 * stays here; whatever stays is one line
	 * with its number and counts as one change, and no file is named.
	 * Sonst: a plugin updated on the copy goes live with its old
	 * translations, and the list names hundreds of files.
	 */
	public function testTranslationsOnlyTheCopyChangedGoAndTheOthersAreOneChange(): void {
		$words = 'These translations are not the same on both sites, and the click keeps those of the live site. WordPress updates translations by itself. If you translated something yourself on the copy, do the same on the live site.';
		$pro   = 'AlphaBridge Pro takes these live with the same click. Without Pro, make these changes directly on the live site.';
		$all   = array( 'eins.mo', 'eins.po', 'zwei.mo', 'zwei.po', 'zwei.json', 'drei.mo', 'vier.mo', 'fuenf.mo', 'sechs.mo' );
		$is    = array(
			'drei.mo'   => 'changed_live keep',
			'eins.mo'   => 'changed_on_staging take_over',
			'eins.po'   => 'changed_on_staging take_over',
			'fuenf.mo'  => 'changed_live keep',
			'sechs.mo'  => 'equal none',
			'vier.mo'   => 'only_live keep',
			'zwei.json' => 'conflict locked',
			'zwei.mo'   => 'conflict locked',
			'zwei.po'   => 'conflict locked',
		);
		$rest  = new \ReflectionMethod( \AB_MCP_Put_Live::class, 'remains' );
		$count = static fn(): array => array_intersect_key( $rest->invoke( null, AB_MCP_Transfer::entrance( (string) AB_MCP_Sync_Anchor::active()['source_id'] ), array() ), array( 'n' => 0, 'stay' => 0 ) );
		try {
			foreach ( array( 'a', 'b' ) as $site ) {
				self::translations( $site, array_fill_keys( $all, 'At the start.' ) );
			}
			self::of( 'a_copy' );
			foreach ( array( 'first', 'second' ) as $round ) {
				self::translations( 'b', array_fill_keys( array( 'eins.mo', 'eins.po', 'zwei.mo', 'zwei.po', 'zwei.json' ), "On the copy, $round." ) );
				self::translations( 'a', array_fill_keys( array( 'zwei.mo', 'zwei.po', 'zwei.json', 'drei.mo', 'fuenf.mo' ), "On the live site, $round." ) );
				if ( 'first' === $round ) {
					self::translations( 'b', array( 'vier.mo' => null ) );
				} else {
					self::translations( 'b', array( 'fuenf.mo' => null, 'sechs.mo' => null ) );
					$is = array( 'fuenf.mo' => 'deleted_against_changed_live keep', 'sechs.mo' => 'deleted_on_staging keep' ) + $is;
					ksort( $is );
				}
				$files = 'first' === $round ? 3 : 4;
				self::of( 'fetched' );
				self::assertSame( $is, self::translated(), $round );
				$stays = self::of( 'stayed' );
				self::assertSame( array( "$files translation files" ), array_values( $stays[ $words ] ?? array() ), $round . ' ' . wp_json_encode( $stays ) );
				self::assertSame( array( '2 translation files' ), array_values( preg_grep( '/translation|language/', $stays[ $pro ] ?? array() ) ), $round );
				self::assertStringNotContainsString( 'language file', (string) wp_json_encode( $stays ) );
				$others = count( array_merge( array(), ...array_values( $stays ) ) ) - 2;
				self::assertSame( array( 'n' => $others + 2, 'stay' => $others + 2 ), $count(), "Two changes for the files. " . wp_json_encode( $stays ) );
			}
		} finally {
			foreach ( array( 'a', 'b' ) as $site ) {
				array_map( 'unlink', (array) glob( AB_MCP_IT_Sites::docroot( $site ) . '/wp-content/languages/plugins/ab-it-*' ) );
			}
		}
	}

	/** A plugin (its file) or a theme (its folder) deleted on the copy as «Delete» in wp-admin does it. */
	private static function deleted_there( string $call, $what ): void {
		$result = AB_MCP_IT_Process::calls(
			'b',
			array(
				'calls'   => array(
					array( 'call' => 'wp_set_current_user', 'args' => array( (int) AB_MCP_IT_Sites::site( 'b' )['admin']['user_id'] ), 'as' => 'who' ),
					array( 'call' => $call, 'args' => array( $what ), 'as' => 'r' ),
				),
				'require' => array( AB_MCP_IT_Sites::docroot( 'b' ) . '/wp-admin/includes/admin.php' ),
			)
		)['results']['r'];
		self::assertTrue( $result, (string) wp_json_encode( $result ) );
	}

	/**
	 * Prüft, before the first fetching and after a second one: a plugin and a
	 * theme deleted on the copy stay here and are named; one the copy only
	 * lacks, as a tool leaves it out, is not. One this site deleted since comes
	 * back with no click: unchanged on the copy nobody hears of it, as of a
	 * page; updated there it is named, with the way.
	 * Sonst: red at b35cf928, no word of what was deleted there, and a plugin
	 * someone took off the live site is made there again and turned on.
	 */
	public function testWhatOneSiteDeletedBeforeTheFirstFetchingStaysAsEachSiteHasIt(): void {
		self::of( 'a_copy' );
		self::deleted_there( 'delete_plugins', array( 'ab-it-inaktiv/ab-it-inaktiv.php' ) );
		self::deleted_there( 'delete_theme', 'ab-it-inaktiv' );
		self::put( 'b', 'plugin', 'ab-it-allein', '' );
		self::put( 'a', 'plugin', 'ab-it-routinen', '' );
		self::put( 'a', 'plugin', 'ab-it-zwei', '' );
		self::put( 'b', 'plugin', 'ab-it-zwei', '1.1.0' );
		$want = array(
			'plugin ab-it-inaktiv'  => array( 'deleted_on_staging', 'keep', 1 ),
			'theme ab-it-inaktiv'   => array( 'deleted_on_staging', 'keep', 1 ),
			'plugin ab-it-allein'   => array( 'only_live', 'keep', 0 ),
			'plugin ab-it-routinen' => array( 'deleted_live', 'none', 0 ),
			'plugin ab-it-zwei'     => array( 'deleted_live_changed_staging', 'keep', 1 ),
		);
		foreach ( array( 'first', 'second' ) as $fetching ) {
			self::of( 'fetched' );
			self::assertSame( $want, self::said( array_keys( $want ) ), $fetching );
			$stays = self::of( 'stayed' );
			self::assertCount( 2, $stays['This was removed on the copy. The click leaves it on the live site. If you no longer need it, remove it there yourself.'] ?? array(), (string) wp_json_encode( $stays ) );
			self::assertCount( 1, $stays['This was deleted on the live site, so the click does not bring it back. If you want it there again, install it there yourself.'] ?? array(), (string) wp_json_encode( $stays ) );
		}
		self::put( 'b', 'plugin', 'ab-it-inaktiv', '1.0.0' );
		self::of( 'fetched' );
		self::assertSame( array( 'plugin ab-it-inaktiv' => array( 'equal', 'none', 0 ) ), self::said( array( 'plugin ab-it-inaktiv' ) ), 'Back on the copy: its note says nothing any more.' );
	}

	/** A plugin (its file) or a theme (its folder) deleted on this site as «Delete» in wp-admin does it. */
	private static function deleted_here( string $call, $what ): void {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		self::assertTrue( $call( $what ) );
	}

	/**
	 * Prüft: a plugin or theme this site deleted since the copy was made comes
	 * back with no click where nothing else says so: before the first fetching
	 * of a copy connected with its pairing code, and after that of one made
	 * with the button while the plugins could not be read. It is named, with the way. One
	 * deleted while the button waits for its copy is noted for that copy. One
	 * deleted here before the copy was made and there now is new on the copy.
	 * Sonst: red at a13ee8e1, the click installs a plugin again someone took
	 * off the live site, and turns it on.
	 */
	#[TestWith( array( 'code' ) )]
	#[TestWith( array( 'button' ) )]
	public function testWhatThisSiteDeletedSinceTheCopyWasMadeComesBackWithNoClick( string $how ): void {
		$fetched = static fn() => 'code' === $how ? self::of( 'fetched', new SyncPickupTestFetcher( array(), true ) ) : self::of( 'fetched' );
		if ( 'code' === $how ) {
			self::of( 'button' );
			self::of( 'copied', AB_MCP_IT_Sites::url( 'b' ) );
			self::b( array_map( static fn( string $name ): array => array( 'op' => 'delete_option', 'name' => $name ), array( AB_MCP_Sync_Copy::OPTION_SECRET, AB_MCP_Sync_Copy::OPTION_MARK ) ) );
			self::pair();
		} else {
			file_put_contents( AB_MCP_IT_Code::path( 'a', 'plugin', 'ab-it-zwei' ) . '/gross.txt', 'Zu gross' );
			file_put_contents( AB_MCP_IT_Code::path( 'a', 'theme', 'ab-it-inaktiv' ) . '/gross.txt', 'Zu gross' );
			$t = 0;
			AB_MCP_Sync_Env::$clock = static function () use ( &$t ): int {
				return $t += 30;
			};
			self::of( 'button' );
			AB_MCP_Sync_Env::$clock = null;
			self::deleted_here( 'delete_plugins', array( 'ab-it-allein/ab-it-allein.php' ) );
			self::of( 'copied' );
			self::of( 'first_visit' );
			$fetched();
			self::assertSame( array( \AB_MCP_Sync_Gone::unit_key( 'plugin', 'ab-it-allein' ) ), \AB_MCP_Sync_Gone::units_here( (string) AB_MCP_Sync_Anchor::active()['source_id'] ) );
		}
		self::deleted_here( 'delete_plugins', array( 'ab-it-zwei/ab-it-zwei.php' ) );
		self::deleted_here( 'delete_theme', 'ab-it-inaktiv' );
		$want = array(
			'plugin ab-it-zwei'   => array( 'deleted_live_changed_staging', 'keep', 1 ),
			'theme ab-it-inaktiv' => array( 'deleted_live_changed_staging', 'keep', 1 ),
		);
		$fetched();
		self::assertSame( $want, self::said( array_keys( $want ) ) );
		self::assertSame( 'Deleted on this site since the copy was made: the removal holds here, nothing of staging is brought back.', self::units()['plugin ab-it-zwei']['words'] ?? null );
		self::assertCount( 'code' === $how ? 2 : 3, self::of( 'stayed' )['This was deleted on the live site, so the click does not bring it back. If you want it there again, install it there yourself.'] ?? array(), 'With the one deleted while the button waited.' );
		$row = json_decode( (string) \AB_MCP_Sync_Order::row_read( \AB_MCP_Sync_Gone::OPTION ), true );
		$key = \AB_MCP_Sync_Gone::unit_key( 'plugin', 'ab-it-zwei' );
		$row['gone'][ $key ] = array( 'unit', '', 1, '' );
		update_option( \AB_MCP_Sync_Gone::OPTION, wp_json_encode( $row ), false );
		$fetched();
		self::assertSame( array( 'plugin ab-it-zwei' => array( 'only_staging', 'create', 2 ) ) + $want, self::said( array_keys( $want ) ), 'Deleted here before the copy was made.' );
	}

	/**
	 * Prüft: another theme chosen on the copy before its first fetching is a
	 * change of the copy, which the click takes with its menus and widgets. An
	 * area of widgets the theme there does not have is no change of a person,
	 * and has its pair.
	 * Sonst: red at 46a3872a, «differs» and locked: the theme never goes live,
	 * and the card names the widgets of the old theme.
	 */
	public function testAThemeChosenBeforeTheFirstFetchingGoesLive(): void {
		self::on( 'a', 'switch_theme', 'twentyseventeen' );
		update_option( 'widget_block', array( 2 => array( 'content' => '<p>Seite.</p>' ), 3 => array( 'content' => '<p>Fuss.</p>' ), '_multiwidget' => 1 ) );
		update_option( 'sidebars_widgets', array( 'wp_inactive_widgets' => array(), 'sidebar-1' => array( 'block-2' ), 'sidebar-2' => array( 'block-3' ), 'array_version' => 3 ) );
		self::of( 'a_copy' );
		self::on( 'b', 'switch_theme', 'twentytwentyone' );
		wp_remote_get( AB_MCP_IT_Sites::url( 'b' ) . '/', array( 'timeout' => 30 ) );
		self::of( 'fetched' );
		self::assertSame( 'active', self::pair_of( 'widget_area', 'sidebar-2' )['state'] ?? null );
		self::assertSame( array(), preg_grep( '/Footer/', self::stays() ) );
		self::assertSame( array( 'theme_choice theme_choice' => array( 'changed_on_staging', 'switch_theme', 2 ) ), self::said( array( 'theme_choice theme_choice' ) ) );
	}

	/**
	 * Prüft, on a copy connected with its pairing code, which has no state it
	 * began from: a plugin that differs stays as before, named; one the same
	 * on both sites has its base, so its later update goes live.
	 * Sonst: a difference of unknown origin goes live, or nothing ever does.
	 */
	public function testACopyConnectedWithACodeTellsOnlyWhatWasTheSame(): void {
		self::of( 'button' );
		self::of( 'copied', AB_MCP_IT_Sites::url( 'b' ) );
		self::b( array_map( static fn( string $name ): array => array( 'op' => 'delete_option', 'name' => $name ), array( AB_MCP_Sync_Copy::OPTION_SECRET, AB_MCP_Sync_Copy::OPTION_MARK ) ) );
		self::pair();
		self::put( 'b', 'plugin', 'ab-it-aktiv', '2.0.0' );
		self::of( 'fetched', new SyncPickupTestFetcher( array(), true ) );
		self::put( 'b', 'plugin', 'ab-it-basis', '1.1.0' );
		self::of( 'fetched', new SyncPickupTestFetcher( array(), true ) );
		self::assertSame(
			array(
				'plugin ab-it-aktiv' => array( 'differs', 'none', 1 ),
				'plugin ab-it-basis' => array( 'changed_on_staging', 'take_over', 2 ),
			),
			self::said( array( 'plugin ab-it-aktiv', 'plugin ab-it-basis' ) )
		);
		self::assertNull( self::pair_of( 'plugin', 'ab-it-aktiv' ) );
	}

	/**
	 * Prüft: a plugin whose main file that runs here is gone from its files on
	 * the copy stays, and so does one of the same version of which the copy only
	 * lacks a file, as a tool that copies a site leaves it out; both are named.
	 * Sonst: the click stops a plugin on the live site, or takes files from it.
	 */
	public function testAPluginThatWouldBreakHereStays(): void {
		foreach ( array( 'a', 'b' ) as $site ) {
			file_put_contents( AB_MCP_IT_Code::path( $site, 'plugin', 'ab-it-aktiv' ) . '/cache.txt', 'Zwischenstand' );
		}
		self::of( 'a_copy' );
		self::put( 'b', 'plugin', 'ab-it-routinen', '1.1.0' );
		$plugin = AB_MCP_IT_Code::path( 'b', 'plugin', 'ab-it-routinen' );
		self::assertTrue( rename( "$plugin/ab-it-routinen.php", "$plugin/neu.php" ) );
		self::assertTrue( unlink( AB_MCP_IT_Code::path( 'b', 'plugin', 'ab-it-aktiv' ) . '/cache.txt' ) );
		self::of( 'fetched' );
		self::assertSame(
			array(
				'plugin ab-it-routinen' => array( 'changed_on_staging', 'locked', 1 ),
				'plugin ab-it-aktiv' => array( 'open', 'none', 1 ),
			),
			self::said( array( 'plugin ab-it-routinen', 'plugin ab-it-aktiv' ) )
		);
		self::assertSame( array( 'code:main_gone' ), array_column( self::units()['plugin ab-it-routinen']['locks'], 'key' ), 'And says so.' );
	}

	/**
	 * Prüft: a plugin and a theme of the same version, of which the copy lacks
	 * a file and a person there changed another one, stay, named, at the first
	 * fetching and at every later one: the copying tool may have left that file
	 * out, and nothing says otherwise. A new version goes live all the same,
	 * and so does a plugin of one file, which lacks none. One that was the same
	 * on both sites at a fetching had it, so a file deleted there after that
	 * goes with the change.
	 * Sonst: the click takes a file from the live site nobody deleted; or, red
	 * at a3fef85f, such a plugin stays on the copy for good, whatever is
	 * updated there.
	 */
	public function testAPluginOrThemeTheCopyLacksAFileOfStaysWhereAnotherFileWasChanged(): void {
		foreach ( array( 'plugin' => 'ab-it-aktiv', 'theme' => 'ab-it-eltern' ) as $kind => $slug ) {
			file_put_contents( AB_MCP_IT_Code::path( 'a', $kind, $slug ) . '/gross.txt', 'Zu gross' );
		}
		foreach ( array( 'a', 'b' ) as $site ) {
			file_put_contents( AB_MCP_IT_Code::path( $site, 'plugin', 'ab-it-basis' ) . '/alt.txt', 'Alt' );
		}
		$change = static fn( string $kind, string $slug, string $file ) => file_put_contents( AB_MCP_IT_Code::path( 'b', $kind, $slug ) . '/' . $file, "\n/* Auf der Kopie bearbeitet. */\n", FILE_APPEND );
		self::of( 'a_copy' );
		$change( 'plugin', 'ab-it-aktiv', 'ab-it-aktiv.php' );
		$change( 'theme', 'ab-it-eltern', 'style.css' );
		file_put_contents( AB_MCP_IT_Code::path( 'b', 'plugin', 'ab-it-einzeln' ), "\n// Auf der Kopie bearbeitet.\n", FILE_APPEND );
		$want = array(
			'plugin ab-it-aktiv' => array( 'open', 'none', 1 ),
			'theme ab-it-eltern' => array( 'open', 'none', 1 ),
			'plugin ab-it-basis' => array( 'equal', 'none', 0 ),
			'plugin ab-it-einzeln.php' => array( 'changed_on_staging', 'take_over', 2 ),
		);
		self::of( 'fetched' );
		self::assertSame( $want, self::said( array_keys( $want ) ), 'first' );
		self::assertSame( array( 'plugin “AB IT Aktiv”', 'theme “AB IT Eltern”' ), self::of( 'stayed' )[ self::DIFFERS ] ?? null );
		self::assertTrue( unlink( AB_MCP_IT_Code::path( 'b', 'plugin', 'ab-it-basis' ) . '/alt.txt' ) );
		$change( 'plugin', 'ab-it-basis', 'ab-it-basis.php' );
		self::of( 'fetched' );
		$basis = array( 'plugin ab-it-basis' => array( 'changed_on_staging', 'take_over', 2 ) );
		self::assertSame( $basis + $want, self::said( array_keys( $basis + $want ) ), 'second' );
		self::put( 'b', 'plugin', 'ab-it-aktiv', '2.0.0' );
		self::of( 'fetched' );
		self::assertSame( array( 'plugin ab-it-aktiv' => array( 'changed_on_staging', 'take_over', 2 ) ), self::said( array( 'plugin ab-it-aktiv' ) ), 'Updated there since.' );
	}
}
